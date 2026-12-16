<?php
namespace selling;

/**
 * Reconstruit la table anonymisée des prix au détail depuis les lignes de vente.
 *
 * Lancée chaque nuit par le cron de la bibliothèque de cultures, à côté des projections des
 * cultures et des compositions, et sur la même assiette de structures qu'elles : active,
 * consentante, productrice réelle.
 *
 * Le relevé est celui qu'une composition de panier valorise. Une ligne de vente y entre quand elle
 * décrit un légume vendu au détail — un circuit particulier, un nombre et un prix, une espèce du
 * référentiel, une unité qui a son équivalent de référence — et elle y entre par son prix ramené à
 * l'unité de référence, colisage compris.
 *
 * Ne sont cuites ici que les règles qui ne sont pas des boutons :
 * - l'assiette, et la fenêtre glissante de douze mois ;
 * - la semaine ISO de livraison, sans l'année : un prix est saisonnier, pas millésimé ;
 * - le passage au référentiel, pour l'espèce comme pour l'unité ;
 * - le seuil d'anonymat, porté par `online`.
 *
 * Ce qui reste à la lecture : le rapport `high / low`, qui dit si le prix d'une ligne est
 * employable (une tomate à la pièce peut être une cerise ou une cœur-de-bœuf), et tout ce qui
 * relève d'un réglage. Les trois centiles sont bruts.
 *
 * Aucune écriture dans `selling`, `product` ni `plant`.
 */
class PriceProjectionLib {

	/**
	 * La fenêtre glissante lue, en mois.
	 *
	 * Douze mois rendent 1 455 des 1 566 paires (semaine, espèce) que vingt-quatre mois donnent,
	 * soit 93 % du résultat, et couvrent les 52 semaines de l'année. C'est le seul garde-fou de
	 * volume de la passe : elle lit la table de lignes de vente, qui est le gros gisement du
	 * dépôt.
	 */
	private const MONTHS = 12;

	/**
	 * Le nombre de structures distinctes au-dessous duquel une ligne n'est pas servie.
	 *
	 * Le même seuil que les autres tables de l'agrégé. Il protège l'anonymat, il ne garantit pas
	 * l'homogénéité de l'unité : c'est le rapport `high / low` qui s'en charge, à la lecture.
	 */
	private const CONTRIBUTORS = 10;

	/**
	 * Lignes de vente lues par requête.
	 *
	 * La fenêtre en compte plus de sept cent mille, et les charger d'une traite tiendrait la table
	 * entière en mémoire — mesuré à 2,9 Go — alors que seules quatre valeurs par ligne survivent au
	 * relevé. Le recordset, qui rendrait les lignes une à une, ne convient pas : il ne sait pas
	 * remplir une sous-sélection (`Module::callback()` le dit), et l'espèce comme l'unité s'y
	 * lisent.
	 */
	private const CHUNK = 20000;

	public static function project(): array {

		$structureIds = self::getStructureIds();
		$cUnitReference = self::getUnitReference();

		$samples = self::getSamples($structureIds, $cUnitReference);
		$cPrice = self::getPrices($samples);

		self::publish($cPrice);

		return [
			'prices' => $cPrice->count(),
			'online' => $cPrice->find(fn(\aggregate\Price $ePrice) => $ePrice['online'])->count(),
		];

	}

	/**
	 * Réécrit la table en place, sous transaction : les lecteurs passent d'une version complète à
	 * l'autre sans jamais voir une table vide.
	 *
	 * Les deux autres projections écrivent la version neuve hors ligne à côté de l'ancienne, puis
	 * basculent `online`. L'UNIQUE (week, plant, unit) l'interdit ici : les deux versions
	 * porteraient les mêmes triplets et la seconde ne s'insérerait pas.
	 */
	protected static function publish(\Collection $cPrice): void {

		\aggregate\Price::model()->beginTransaction();

			\aggregate\PriceLib::deleteOffline();
			\aggregate\PriceLib::deleteOnline();
			\aggregate\PriceLib::createCollection($cPrice);

		\aggregate\Price::model()->commit();

	}

	/**
	 * Les identifiants des structures qui contribuent.
	 *
	 * Même assiette que CompositionProjectionLib::getAltitudeByStructure() : une structure
	 * fermée décrit une pratique qui n'a plus cours, et une structure qui n'a pas consenti au
	 * partage de ses données ne contribue pas.
	 *
	 * Publique parce que SaleProjectionLib lit la même assiette : les saisons de vente et les prix
	 * au détail que croise la composition des paniers doivent décrire les mêmes structures.
	 */
	public static function getStructureIds(): array {

		return \structure\Structure::model()
			->select(['id'])
			->whereStatus(\structure\Structure::ACTIVE)
			->whereConsentData(TRUE)
			->whereId('IN', \structure\StructureLib::getInstalledSql())
			->getCollection()
			->getIds();

	}

	/**
	 * Le relevé, par triplet (semaine, espèce de référence, unité de référence).
	 *
	 * La clé porte le triplet, ce qui évite de le recopier sur chaque ligne du relevé : une
	 * demi-million de lignes n'y laissent qu'un prix, une quantité et un identifiant de structure.
	 */
	protected static function getSamples(array $structureIds, \Collection $cUnitReference): array {

		if($structureIds === []) {
			return [];
		}

		$samples = [];
		$lastId = 0;

		do {

			$cItem = self::getItems($structureIds, $lastId);

			foreach($cItem as $eItem) {

				$lastId = $eItem['id'];

				$ePlant = self::getPlant($eItem);
				$eUnit = self::getUnit($eItem, $cUnitReference);
				$quantity = self::getQuantity($eItem);

				if($ePlant->empty() or $eUnit->empty() or $quantity <= 0) {
					continue;
				}

				$key = self::getWeek($eItem['deliveredAt']).'-'.$ePlant['id'].'-'.$eUnit['id'];

				$samples[$key]['prices'][] = self::getUnitPrice($eItem, $quantity);
				$samples[$key]['quantities'][] = $quantity;
				$samples[$key]['structureIds'][$eItem['structure']['id']] = TRUE;

			}

		} while($cItem->count() === self::CHUNK);

		return $samples;

	}

	/**
	 * Un paquet de lignes de vente, à partir de l'identifiant rendu par le paquet précédent.
	 *
	 * La fenêtre de douze mois retient à elle seule 81 % des 1 713 951 lignes de la table, et les
	 * conditions qui la suivent ramènent le tout à 45 % : aucun index ne sert une sélectivité
	 * pareille, et le moteur a raison de parcourir. `EXPLAIN` rend `type: range key: PRIMARY
	 * rows: 863673 filtered: 0.34` aux trois positions de pagination mesurées, c'est-à-dire un
	 * parcours ordonné par la borne d'identifiant ; la même requête privée de cette borne rend
	 * `type: ALL`, et le parcours forcé sur l'index (structure, deliveredAt) met 7,0 s contre 1,9 s.
	 *
	 * La date lue est celle de la ligne, et non celle de sa vente : elle en est la copie
	 * (ItemLib::prepareCreate()), elle diverge sur 117 des 1 713 950 lignes qui portent une vente.
	 * Elle sert deux fois : la fenêtre retient le même nombre de lignes des deux côtés (512 897), et
	 * la semaine ISO change pour 5 lignes de l'assiette. La lire sur la vente demanderait de joindre
	 * toutes les ventes de la période pour cet écart-là.
	 */
	protected static function getItems(array $structureIds, int $lastId): \Collection {

		$mItem = \selling\Item::model();

		$cItem = $mItem
			->select([
				'id', 'structure', 'deliveredAt', 'number', 'packaging', 'price',
				'unit' => ['fqn'],
				'product' => ['structure', 'plant'],
			])
			->whereId('>', $lastId)
			->whereStructure('IN', $structureIds)
			->whereDeliveredAt('BETWEEN', new \Sql($mItem->format(toDate(\Clock::shift('-'.self::MONTHS.' months'))).' AND '.$mItem->format(\Clock::date())))
			->whereType(\selling\Item::PRIVATE)
			->whereNumber('>', 0)
			->wherePrice('>', 0)
			->sort(['id' => SORT_ASC])
			->getCollection(0, self::CHUNK);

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
	 * Une ligne de prix par triplet relevé, dans un ordre qui ne dépend que du triplet.
	 *
	 * L'ordre d'écriture est celui des clés, et non celui du parcours des ventes : les lignes d'une
	 * même structure se suivraient sinon, ce qui rapprocherait par leurs identifiants les lignes
	 * hors ligne d'un même relevé.
	 *
	 * Toutes les lignes sont rendues, y compris sous le seuil, et `online` porte la différence : ce
	 * que cela dépose et pourquoi est écrit sur `\aggregate\PriceLib`.
	 */
	protected static function getPrices(array $samples): \Collection {

		ksort($samples);

		$cPrice = new \Collection();

		foreach($samples as $key => $sample) {

			[$week, $plantId, $unitId] = array_map(intval(...), explode('-', $key));

			$prices = $sample['prices'];
			$quantities = $sample['quantities'];

			sort($prices);
			sort($quantities);

			$contributors = count($sample['structureIds']);

			$cPrice[] = new \aggregate\Price([
				'week' => $week,
				'plant' => new \reference\Plant(['id' => $plantId]),
				'unit' => new \product\Unit(['id' => $unitId]),
				'contributors' => $contributors,
				'median' => self::getPercentile($prices, 0.5),
				'low' => self::getPercentile($prices, 0.1),
				'high' => self::getPercentile($prices, 0.9),
				'quantityMedian' => self::getPercentile($quantities, 0.5),
				'online' => ($contributors >= self::CONTRIBUTORS),
			]);

		}

		return $cPrice;

	}

	/**
	 * Le centile d'un relevé trié, au rang `floor(part × n)` en base 0.
	 *
	 * Ce n'est pas le rang le plus proche, et c'est voulu : dès que `part × n` tombe juste, le rang
	 * rendu est celui du dessus (sur dix valeurs, le dixième centile est la deuxième et le
	 * quatre-vingt-dixième la dixième). La formule est celle du relevé qui a calibré le seuil de
	 * `high / low` du cadrage ; en changer déplacerait le seuil sans que rien ne le signale.
	 * Conséquence à connaître du côté lecture : pour dix valeurs ou moins, `high` est le maximum du
	 * relevé.
	 *
	 * Le relevé compte une valeur par ligne de vente et non par structure : une structure qui vend
	 * la tomate toutes les semaines pèse plus lourd qu'une structure qui en vend un cageot, ce qui
	 * est le prix pratiqué et non le prix moyen des structures.
	 */
	protected static function getPercentile(array $values, float $part): float {

		return round($values[(int)($part * count($values))], 4);

	}

	/**
	 * La semaine ISO d'une date, la 53 rangée en 52 comme dans la bibliothèque de cultures.
	 *
	 * Sans l'année, à la différence d'une composition : une ligne de prix couvre la même semaine de
	 * toutes les années de la fenêtre.
	 */
	protected static function getWeek(string $date): int {

		return min(52, week_number(toWeek($date)));

	}

	/**
	 * L'espèce de référence d'une ligne, vide quand le produit n'a pas d'espèce ou que l'espèce de
	 * la structure n'est rattachée à aucune référence.
	 */
	protected static function getPlant(\selling\Item $eItem): \reference\Plant {

		if($eItem['product']->empty() or $eItem['product']['plant']->empty()) {
			return new \reference\Plant();
		}

		return $eItem['product']['plant']['reference'];

	}

	/**
	 * L'unité de référence de même `fqn`. Une unité que la structure s'est créée n'en a pas, et ne
	 * dit rien qui se compare d'une structure à l'autre : la ligne n'entre pas dans le relevé.
	 */
	protected static function getUnit(\selling\Item $eItem, \Collection $cUnitReference): \product\Unit {

		if($eItem['unit']->empty() or $eItem['unit']['fqn'] === NULL or $cUnitReference->offsetExists($eItem['unit']['fqn']) === FALSE) {
			return new \product\Unit();
		}

		return $cUnitReference[$eItem['unit']['fqn']];

	}

	/**
	 * La quantité dans l'unité de la ligne, colisage compris : la formule de
	 * `selling/lib/Analyze.l.php`, celle que la projection des compositions emploie déjà.
	 *
	 * Elle peut rendre zéro : `number` n'a pas de borne basse dans le schéma, et l'arrondi au
	 * centième écrase tout produit sous 0,005. Aucune ligne de la base de dev n'est dans ce cas, mais
	 * rien ne l'interdit, et c'est getSamples() qui écarte la ligne — une ligne sans quantité ne
	 * décrit pas un légume vendu au détail.
	 */
	protected static function getQuantity(\selling\Item $eItem): float {

		return round($eItem['number'] * ($eItem['packaging'] ?? 1), 2);

	}

	/**
	 * Le prix d'une unité de référence : le total de la ligne divisé par la quantité livrée.
	 *
	 * La quantité est passée par l'appelant, qui l'a déjà calculée et a écarté la ligne quand elle
	 * est nulle : la recalculer ici rouvrirait la division par zéro que ce tri ferme.
	 *
	 * `unitPrice` ne vaut pas ce rapport — il porte le prix du colis quand la ligne en vend un — et
	 * il est faux sur 23 % des lignes de la base de dev.
	 */
	protected static function getUnitPrice(\selling\Item $eItem, float $quantity): float {

		return round($eItem['price'] / $quantity, 4);

	}

}
?>
