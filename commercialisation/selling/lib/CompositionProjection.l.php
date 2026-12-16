<?php
namespace selling;

/**
 * Reconstruit les tables anonymisées des compositions de panier depuis les ventes.
 *
 * Lancée chaque nuit par le cron de la bibliothèque de cultures, après la projection des
 * cultures. Même bascule que CultivationProjectionLib : la nouvelle version s'écrit hors
 * ligne à côté de l'ancienne et ne prend sa place qu'une fois complète, sous transaction.
 *
 * Ne sont cuites ici que les règles qui ne sont pas des boutons :
 * - l'assiette, structures actives et consentantes, compositions déjà livrées et non vides ;
 *   une composition future est un projet, pas une pratique ;
 * - la semaine ISO de livraison ;
 * - le passage au référentiel, pour l'espèce comme pour l'unité ;
 * - le tirage des rangs.
 *
 * Aucune écriture dans `selling`, `product` ni `plant`.
 */
class CompositionProjectionLib {

	public static function project(): array {

		// Reliquat d'un passage interrompu : une version que personne n'a jamais servie.
		\aggregate\CompositionItemLib::deleteOffline();
		\aggregate\CompositionLib::deleteOffline();

		$altitudes = self::getAltitudeByStructure();
		$cSale = self::getSales($altitudes);
		$cItem = self::getItems($cSale);
		$cUnitReference = self::getUnitReference();

		$contributors = self::getRanks($cSale->getColumnCollection('structure')->getIds());
		$composedProducts = self::getRanks($cSale->getColumnCollection('compositionOf')->getIds());

		$itemsBySale = [];

		foreach($cItem as $eItem) {
			$itemsBySale[$eItem['sale']['id']][] = $eItem;
		}

		// L'ordre d'écriture est mélangé lui aussi : dans l'ordre des ventes, l'`id` de la
		// composition suivrait celui de la vente, et regrouperait les paniers d'une structure
		// saisis le même jour.
		$sales = new \Random\Randomizer()->shuffleArray($cSale->getArrayCopy());

		$cCompositionItem = new \Collection();

		foreach($sales as $eSale) {

			$week = self::getWeek($eSale['deliveredAt']);

			$eComposition = new \aggregate\Composition([
				'contributor' => $contributors[$eSale['structure']['id']],
				'composedProduct' => $composedProducts[$eSale['compositionOf']['id']],
				'year' => $week['year'],
				'week' => $week['week'],
				'altitude' => $altitudes[$eSale['structure']['id']],
				'value' => $eSale['priceIncludingVat'],
				'lines' => $eSale['items'],
				'online' => FALSE,
			]);

			// Une par une : la ligne d'espèce désigne sa composition par l'identifiant, que seul
			// un INSERT unitaire rend (Module::insert() ne le pose pas sur une collection).
			\aggregate\CompositionLib::create($eComposition);

			foreach($itemsBySale[$eSale['id']] ?? [] as $eItem) {

				$ePlantReference = self::getPlant($eItem);

				if($ePlantReference->empty()) {
					continue;
				}

				$cCompositionItem[] = new \aggregate\CompositionItem([
					'composition' => $eComposition,
					'plant' => $ePlantReference,
					'quantity' => self::getQuantity($eItem),
					'unit' => self::getUnit($eItem, $cUnitReference),
					'online' => FALSE,
				]);

			}

		}

		\aggregate\CompositionItemLib::createCollection($cCompositionItem);

		self::publish();

		return [
			'compositions' => count($sales),
			'items' => $cCompositionItem->count(),
		];

	}

	/**
	 * Sous transaction, comme pour les cultures : les lecteurs passent d'une version complète à
	 * l'autre sans jamais voir une table vide.
	 */
	protected static function publish(): void {

		\aggregate\Composition::model()->beginTransaction();

			\aggregate\CompositionItemLib::deleteOnline();
			\aggregate\CompositionLib::deleteOnline();

			\aggregate\CompositionLib::publish();
			\aggregate\CompositionItemLib::publish();

		\aggregate\Composition::model()->commit();

	}

	/**
	 * Les structures qui contribuent, avec leur altitude brute (NULL si elle n'est pas
	 * renseignée).
	 *
	 * Une structure fermée décrit une pratique qui n'a plus cours, et une structure qui n'a pas
	 * consenti au partage de ses données ne contribue pas : aucune ligne n'a donc à porter ce
	 * consentement.
	 */
	protected static function getAltitudeByStructure(): array {

		$cStructure = \structure\Structure::model()
			->select(['id'])
			->whereStatus(\structure\Structure::ACTIVE)
			->whereConsentData(TRUE)
			->whereId('IN', \structure\StructureLib::getInstalledSql())
			->getCollection(index: 'id');

		$altitudes = array_fill_keys($cStructure->getIds(), NULL);

		if($altitudes === []) {
			return [];
		}

		$cSystem = \structure\System::model()
			->select(['structure', 'altitude'])
			->whereStructure('IN', $cStructure)
			->whereAltitude('!=', NULL)
			->getCollection();

		foreach($cSystem as $eSystem) {
			$altitudes[$eSystem['structure']['id']] = $eSystem['altitude'];
		}

		return $altitudes;

	}

	/**
	 * Les compositions datées retenues.
	 *
	 * Lues par `compositionOf`, qui passe par l'index unique `(compositionOf, deliveredAt)` :
	 * `profile = composition` parcourrait toutes les ventes. Une composition vide n'a pas de
	 * contenu à décrire, et c'est aussi la seule dont la valeur est inconnue.
	 */
	protected static function getSales(array $altitudes): \Collection {

		if($altitudes === []) {
			return new \Collection();
		}

		return \selling\Sale::model()
			->select(['id', 'structure', 'compositionOf', 'deliveredAt', 'priceIncludingVat', 'items'])
			->where('compositionOf IS NOT NULL')
			->whereStructure('IN', array_keys($altitudes))
			->whereDeliveredAt('<=', \Clock::date())
			->whereItems('>', 0)
			->sort('id')
			->getCollection(index: 'id');

	}

	protected static function getItems(\Collection $cSale): \Collection {

		if($cSale->empty()) {
			return new \Collection();
		}

		$cItem = \selling\Item::model()
			->select([
				'sale', 'number', 'packaging',
				'unit' => ['fqn'],
				'product' => ['structure', 'plant'],
			])
			->whereSale('IN', $cSale)
			->sort('id')
			->getCollection();

		// L'espèce vit dans la base de la structure du produit
		\product\ProductLib::fillPlants($cItem->getColumnCollection('product'), ['reference']);

		return $cItem;

	}

	/**
	 * Les unités du référentiel, par `fqn`.
	 *
	 * Chaque structure possède sa copie des unités de référence : l'identifiant d'une unité de
	 * ligne désigne donc la structure, et seul le `fqn` est commun à toutes.
	 */
	protected static function getUnitReference(): \Collection {

		return \product\Unit::model()
			->select(['id', 'fqn'])
			->where('structure IS NULL')
			->where('fqn IS NOT NULL')
			->getCollection(index: 'fqn');

	}

	/**
	 * Un rang par identifiant, dans un ordre tiré à chaque appel.
	 *
	 * Le générateur par défaut de Randomizer est cryptographique : un ordre qui suivrait les
	 * identifiants, ou un tirage prévisible, rendrait le rang réversible.
	 */
	protected static function getRanks(array $ids): array {

		$ids = new \Random\Randomizer()->shuffleArray(array_values(array_unique($ids)));

		$ranks = [];

		foreach($ids as $position => $id) {
			$ranks[$id] = $position + 1;
		}

		return $ranks;

	}

	/**
	 * La semaine ISO d'une date, avec l'année ISO et non l'année civile : un 30 décembre en
	 * semaine 1 compte pour l'année suivante. Une semaine 53, qui n'existe qu'une année sur cinq
	 * ou six, est rangée en 52 comme dans la bibliothèque de cultures.
	 */
	protected static function getWeek(string $date): array {

		$week = toWeek($date);

		return [
			'year' => week_year($week),
			'week' => min(52, week_number($week)),
		];

	}

	/**
	 * L'espèce de référence d'une ligne, vide quand le produit n'a pas d'espèce ou que l'espèce
	 * de la structure n'est rattachée à aucune référence.
	 */
	protected static function getPlant(\selling\Item $eItem): \reference\Plant {

		if($eItem['product']->empty() or $eItem['product']['plant']->empty()) {
			return new \reference\Plant();
		}

		return $eItem['product']['plant']['reference'];

	}

	/**
	 * La quantité dans l'unité de la ligne, colisage compris : la formule de
	 * `selling/lib/Analyze.l.php`.
	 */
	protected static function getQuantity(\selling\Item $eItem): ?float {

		if($eItem['number'] === NULL) {
			return NULL;
		}

		return round($eItem['number'] * ($eItem['packaging'] ?? 1), 2);

	}

	/**
	 * L'unité de référence de même `fqn`. Une unité que la structure s'est créée n'en a pas, et
	 * ne dit rien qui se compare d'une structure à l'autre : la ligne reste sans unité.
	 */
	protected static function getUnit(\selling\Item $eItem, \Collection $cUnitReference): \product\Unit {

		if($eItem['unit']->empty() or $eItem['unit']['fqn'] === NULL or $cUnitReference->offsetExists($eItem['unit']['fqn']) === FALSE) {
			return new \product\Unit();
		}

		return $cUnitReference[$eItem['unit']['fqn']];

	}

}
?>
