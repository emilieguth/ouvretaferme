<?php
namespace selling;

class GridLib extends GridCrud {

	/**
	 * ⚠️ `priceSteps` reste hors API : `ModuleApi::convertProperties()` exige que le corps porte
	 * toute la liste, et une propriété de plus refuserait tous les appelants existants.
	 */
	public static function getPropertiesCreate(?string $origin = NULL): array {

		$properties = ['customer', 'group', 'product', 'price', ($origin === 'api') ? 'priceInitial' : 'priceDiscount'];

		if($origin !== 'api') {
			array_splice($properties, 3, 0, ['priceInput']);
			$properties[] = 'priceSteps';
		}

		return $properties;

	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {

		$properties = ['price', ($origin === 'api') ? 'priceInitial' : 'priceDiscount'];

		if($origin !== 'api') {
			array_unshift($properties, 'priceInput');
			$properties[] = 'priceSteps';
		}

		return $properties;

	}

	public static function getByProduct(\product\Product $eProduct): \Collection {

		$eProduct->expects(['id']);

		$cGrid = Grid::model()
			->select(Grid::getSelection())
			->whereProduct($eProduct)
			->getCollection();

		$cGrid->sort(['customer' => ['name']]);

		return $cGrid;

	}

	public static function getByProducts(\Collection $cProduct): \Collection {

		$cGrid = Grid::model()
			->select(Grid::getSelection())
			->whereProduct('IN', $cProduct)
			->getCollection();

		$cGrid->sort(['customer' => ['name']]);

		return $cGrid;

	}

	public static function getByGroup(CustomerGroup $eCustomerGroup, mixed $index = NULL): \Collection {

		$eCustomerGroup->expects(['id']);

		$cGrid = Grid::model()
			->select(Grid::getSelection())
			->whereGroup($eCustomerGroup)
			->getCollection(index: $index);

		$cGrid->sort(['product' => ['name']]);

		return $cGrid;

	}

	public static function getByGroups(\Collection|array $cCustomerGroup): \Collection {

		return Grid::model()
			->select(Grid::getSelection())
			->whereGroup('IN', $cCustomerGroup)
			->sort(['price' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection()
			->sort([
				'product' => ['name']
			]);

	}

	public static function getByCustomer(Customer $eCustomer, mixed $index = NULL): \Collection {

		$eCustomer->expects(['id']);

		$cGrid = Grid::model()
			->select(Grid::getSelection())
			->whereCustomer($eCustomer)
			->getCollection(index: $index);

		$cGrid->sort(['product' => ['name']]);

		return $cGrid;

	}

	/**
	 * Les articles d'un marché tels que ce client les achète : le prix de sa grille, puis les paliers
	 * qui s'y appliquent. Chaque article porte `grid`, vide quand le client n'en a pas pour ce produit.
	 */
	public static function applyMarketItemsByCustomer(\Collection $cItemMarket, Customer $eCustomer, string $type): void {

		$cGrid = $eCustomer->notEmpty() ? self::calculateByCustomer($eCustomer) : new \Collection();

		foreach($cItemMarket as $eItemMarket) {

			$eProduct = $eItemMarket['product'];
			$eGrid = ($eProduct->notEmpty() and $cGrid->offsetExists($eProduct['id'])) ? $cGrid[$eProduct['id']] : new \selling\Grid();

			self::applyToItem($eItemMarket, $eGrid);
			self::applyPriceStepsToItem($eItemMarket, $eGrid, $type);

		}

	}

	/**
	 * Range sur chaque ligne le barème qui s'y applique, **sans toucher au prix**.
	 *
	 * Jumelle en lecture seule de `applyMarketItemsByCustomer()`, qui passe par `applyToItem()` et réécrit
	 * `unitPrice` : sur une vente déjà enregistrée le prix est figé, et le réécrire au rendu serait
	 * une modification silencieuse.
	 *
	 * ⚠️ Ce sont les paliers **d'aujourd'hui**, pas ceux du jour de la vente : rien ne les fige avec
	 * le prix. C'est déjà le comportement du barème du produit, cette méthode ne l'introduit pas. Le
	 * jour où il faudra les geler, il faudra une colonne sur la ligne, et ce sera une décision à
	 * prendre — pas un défaut d'ici.
	 */
	public static function applyPriceStepsByCustomer(\Collection $cItem, Customer $eCustomer, string $type): void {

		$cGrid = $eCustomer->notEmpty() ? self::calculateByCustomer($eCustomer) : new \Collection();

		foreach($cItem as $eItem) {

			$eProduct = $eItem['product'];
			$eGrid = $eProduct->empty() ? new \selling\Grid() : ($cGrid[$eProduct['id']] ?? new \selling\Grid());

			self::applyPriceStepsToItem($eItem, $eGrid, $type);

		}

	}

	/**
	 * Le barème d'une ligne, et d'où vient sa baisse.
	 *
	 * Écrite pour une ligne et non pour une collection parce que `ItemLib::getNew()` la construit
	 * une par une dans une boucle sur les produits : lui faire appeler la version collection
	 * relancerait le calcul de la grille à chaque tour.
	 *
	 * Tout écran qui rend le champ de prix d'une ligne doit passer par ici, directement ou par la
	 * boucle ci-dessus, duplication et avoir compris : les UI lisent les deux propriétés sans garde.
	 */
	public static function applyPriceStepsToItem(Item $eItem, \selling\Grid $eGrid, string $type): void {

		$eProduct = $eItem['product'];

		// Une composition n'affiche que de l'existant : la recette dit ce qu'elle contient, pas ce
		// que la quantité ferait gagner (arbitrage, 2026-09-09).
		if(
			$eProduct->empty() or
			$eItem['sale']->isComposition()
		) {
			$eItem['priceSteps'] = [];
		} else {
			// Une grille porte toute la politique de prix de ce client : si elle a des paliers ce
			// sont les siens, sinon il n'y en a pas, et ceux du produit ne reviennent jamais.
			$eItem['priceSteps'] = $eGrid->notEmpty() ?
				$eGrid['priceSteps'] :
				$eProduct[$type.'PriceSteps'];
		}

		// D'où vient la baisse, pour que le bouton la nomme dès le premier affichage : les deux
		// moteurs javascript ne le savent qu'après une saisie.
		$eItem['priceStepApplied'] = $eItem->isPriceStepApplied();

	}

	public static function applyToItem(Item $eItem, \selling\Grid $eGrid): void {

		if($eGrid->notEmpty()) {
			$eItem['unitPrice'] = $eGrid['price'];
			$eItem['unitPriceInitial'] = $eGrid['priceInitial'];
		}

		$eItem['grid'] = $eGrid;

	}

	public static function applyToProduct(\product\Product|\catalog\Offer $eProduct, \selling\Grid $eGrid): void {

		if($eGrid->notEmpty()) {
			$eProduct['price'] = $eGrid['price'];
			$eProduct['priceInitial'] = $eGrid['priceInitial'];
		}

		$eProduct['grid'] = $eGrid;

	}

	public static function calculateByGroup(CustomerGroup $eCustomerGroup, \product\Product $eProduct = new \product\Product()): \Collection|Grid {

		$eCustomerGroup->expects(['id']);

		Grid::model()->whereGroup($eCustomerGroup);

		return self::calculate($eProduct);

	}

	public static function calculateByCustomer(Customer $eCustomer, \product\Product $eProduct = new \product\Product()): \Collection|Grid {

		$eCustomer->expects(['id', 'groups']);

		if($eCustomer['groups']) {
			Grid::model()
				->or(
					fn() => $this->whereCustomer($eCustomer),
					fn() => $this->whereGroup('IN', $eCustomer['groups']),
				);
		} else {
			Grid::model()->whereCustomer($eCustomer);
		}

		return self::calculate($eProduct);

	}

	public static function calculateByCustomers(\Collection $cCustomer): \Collection|Grid {

		$cCustomer->expects(['id', 'groups']);

		$customersIds = $cCustomer->getIds();
		$customersGroups = array_merge(...$cCustomer->getColumn('groups'));

		if($customersGroups) {
			Grid::model()
				->or(
					fn() => $this->whereCustomer('IN', $customersIds),
					fn() => $this->whereGroup('IN', $customersGroups),
				);
		} else {
			Grid::model()->whereCustomer('IN', $customersIds);
		}

		return self::calculate();

	}

	protected static function calculate(\product\Product $eProduct = new \product\Product()): \Collection|Grid {

		$cGrid = Grid::model()
			->select(Grid::getSelection())
			->whereProduct($eProduct, if: $eProduct->notEmpty())
			// Attention, le tri est inversé par getCollection() écrase les valeurs !
			// 1. La grille du client
			// 2. Sinon, le meilleur prix pour les grilles de groupe
			// 3. Sinon, par id ASC
			->sort(new \Sql('customer IS NOT NULL, price DESC, id DESC'))
			->getCollection(index: 'product');

		if($eProduct->notEmpty()) {
			return $cGrid->notEmpty() ? $cGrid->first() : new Grid();
		} else {
			return $cGrid;
		}

	}

	public static function create(Grid $e): void {

		try {
			parent::create($e);
		}
		catch(\Exception $exception) {

			// getInfo() ne vit que sur ModuleException : ne rien enfermer d'autre ici
			$duplicate = $exception->getInfo()['duplicate'];

			if($duplicate === ['customer', 'product']) {
				Grid::fail('customer.duplicate');
			} else if($duplicate === ['group', 'product']) {
				Grid::fail('group.duplicate');
			}

			return;

		}

		self::synchronizeFamily($e);

	}

	public static function update(Grid $e, array $properties): void {

		$properties[] = 'updatedAt';
		$e['updatedAt'] = new \Sql('NOW()');

		if(array_delete($properties, 'priceDiscount')) {
			$properties[] = 'priceInitial';
		}

		array_delete($properties, 'priceInput');

		parent::update($e, $properties);

		self::synchronizeFamily($e);

	}

	public static function updateGrid(\Collection $cGrid) {

		// priceInitial est exigé ici pour la même raison que dans synchronizeFamily(), à qui
		// cette méthode passe ses éléments : il est écrit, donc il ne se lit pas en `??`
		$cGrid->expects(['structure', 'customer', 'group', 'product', 'price', 'priceInitial']);

		// Résolues une fois pour tout le lot : l'appel unitaire coûtait jusqu'à trois
		// requêtes par ligne, sur les deux branches de la boucle
		$families = self::getPriceFamilies($cGrid->getColumnCollection('product'));

		Grid::model()->beginTransaction();

		foreach($cGrid as $eGrid) {

			$cProductFamily = $families[$eGrid['product']['id']];

			if($eGrid['price'] === NULL) {

				foreach($cProductFamily as $eProductSister) {

					Grid::model()
						->whereCustomer($eGrid['customer'], if: $eGrid['customer']->notEmpty())
						->whereGroup($eGrid['group'], if: $eGrid['group']->notEmpty())
						->whereProduct($eProductSister)
						->delete();

				}

				Grid::model()
					->whereCustomer($eGrid['customer'], if: $eGrid['customer']->notEmpty())
					->whereGroup($eGrid['group'], if: $eGrid['group']->notEmpty())
					->whereProduct($eGrid['product'])
					->delete();

			} else {

				try {

					Grid::model()->insert($eGrid);

				} catch(\DuplicateException) {

					Grid::model()
						->whereCustomer($eGrid['customer'], if: $eGrid['customer']->notEmpty())
						->whereGroup($eGrid['group'], if: $eGrid['group']->notEmpty())
						->whereProduct($eGrid['product'])
						->update([
							'price' => $eGrid['price'],
							'priceInitial' => $eGrid['priceInitial'],
							'updatedAt' => new \Sql('NOW()')
						]);

				}

				self::synchronizeProducts($eGrid, $cProductFamily);

			}

		}

		Grid::model()->commit();

	}

	public static function updateCustomer(Customer $eCustomerFrom, Customer $eCustomerTo): void {

		$products = Grid::model()
			->select('product')
			->whereCustomer($eCustomerTo)
			->getColumn('product')
			->getIds();

		$cGrid = self::getByCustomer($eCustomerFrom);

		Grid::model()->beginTransaction();

			foreach($cGrid as $eGrid) {

				if(in_array($eGrid['product']['id'], $products)) {
					self::delete($eGrid);
				} else {
					$eGrid['customer'] = $eCustomerTo;
					self::update($eGrid, ['customer']);
				}

			}

		Grid::model()->commit();

	}

	public static function deleteByGroup(CustomerGroup $eCustomerGroup) {

		Grid::model()
			->whereGroup($eCustomerGroup)
			->delete();

	}

	public static function deleteByCustomer(Customer $eCustomer) {

		Grid::model()
			->whereCustomer($eCustomer)
			->delete();

	}

	// À la suppression du produit, seule sa ligne perd ses prix : en prix commun, les sœurs gardent
	// ceux de la famille, qui continue sans lui.
	public static function detachProduct(\product\Product $eProduct): void {

		Grid::model()
			->whereProduct($eProduct)
			->delete();

	}

	public static function deleteByProduct(\product\Product $eProduct) {

		// En prix commun, une grille vaut pour la famille : la vider d'une ligne sans ses
		// sœurs désynchroniserait ce que create() et delete() tiennent aligné (relecteur
		// du 2026-09-02, n° 6)
		foreach(self::getPriceFamily($eProduct) as $eProductSister) {

			Grid::model()
				->whereProduct($eProductSister)
				->delete();

		}

		Grid::model()
			->whereProduct($eProduct)
			->delete();

	}

	/**
	 * Prix de famille (2026-09-01) : en priceMode SHARED, un prix personnalisé vaut pour
	 * toute la famille — posé sur une ligne, il s'écrit sur chacune de ses sœurs. Les
	 * chemins de lecture ne bougent pas, la grille reste cherchée sur la ligne vendue.
	 * Rend les sœurs de la ligne, ou une collection vide hors famille en prix commun.
	 */
	private static function getPriceFamily(\product\Product $eProduct): \Collection {

		// `id` reste dans les sélections de premier niveau : sans lui l'élément n'a pas
		// d'identité et whereVariantOf() ne filtrerait plus rien (leçon de L0, mesurée ici
		// à 75 106 « sœurs »)
		$eProductVariant = \product\ProductLib::getById($eProduct['id'], ['id', 'variantOf']);

		if($eProductVariant['variantOf']->empty()) {
			return new \Collection();
		}

		$eProductPrincipal = \product\ProductLib::getById($eProductVariant['variantOf']['id'], ['id', 'priceMode']);

		if($eProductPrincipal['priceMode'] !== \product\Product::SHARED) {
			return new \Collection();
		}

		$cProductFamily = \product\VariantLib::getByVariantOf($eProductPrincipal, ['id']);
		$cProductFamily->offsetUnset($eProduct['id']);

		return $cProductFamily;

	}

	/**
	 * La même règle que getPriceFamily(), résolue pour tout un lot : trois requêtes quel
	 * que soit le nombre de lignes, là où l'appel unitaire en coûte une à trois par ligne.
	 *
	 * Rend un tableau indexé par id de produit, une entrée par produit du lot — vide pour
	 * une ligne hors famille, ou dont la famille n'est pas en prix commun.
	 */
	private static function getPriceFamilies(\Collection $cProduct): array {

		$families = [];

		foreach($cProduct as $eProduct) {
			$families[$eProduct['id']] = new \Collection();
		}

		$cProductLine = \product\Product::model()
			->select(['id', 'variantOf'])
			->whereId('IN', $cProduct)
			->getCollection();

		$productPrincipalIds = [];

		foreach($cProductLine as $eProductLine) {

			if($eProductLine['variantOf']->notEmpty()) {
				$productPrincipalIds[$eProductLine['variantOf']['id']] = TRUE;
			}

		}

		if($productPrincipalIds === []) {
			return $families;
		}

		$cProductPrincipal = \product\Product::model()
			->select(['id'])
			->whereId('IN', array_keys($productPrincipalIds))
			->wherePriceMode(\product\Product::SHARED)
			->getCollection();

		if($cProductPrincipal->empty()) {
			return $families;
		}

		// Semé sur les seuls principaux en prix commun : la présence d'une clé répond
		// ensuite à la question métier, « cette ligne a-t-elle une famille de prix »
		$productSistersByPrincipal = array_fill_keys($cProductPrincipal->getIds(), []);

		// Mêmes bornes que \product\VariantLib::getByVariantOf(), qui dit la même règle à
		// l'unité : les deux écritures se tiennent alignées.
		$cProductSister = \product\Product::model()
			->select(['id', 'variantOf'])
			->whereVariantOf('IN', $cProductPrincipal)
			->whereStatus('IN', \product\Product::getManipulable())
			->getCollection();

		foreach($cProductSister as $eProductSister) {
			$productSistersByPrincipal[$eProductSister['variantOf']['id']][] = $eProductSister;
		}

		foreach($cProductLine as $eProductLine) {

			$eProductPrincipal = $eProductLine['variantOf'];

			if(
				$eProductPrincipal->empty() or
				isset($productSistersByPrincipal[$eProductPrincipal['id']]) === FALSE
			) {
				continue;
			}

			foreach($productSistersByPrincipal[$eProductPrincipal['id']] as $eProductSister) {

				if($eProductSister->is($eProductLine) === FALSE) {
					$families[$eProductLine['id']][$eProductSister['id']] = $eProductSister;
				}

			}

		}

		return $families;

	}

	/**
	 * Ce que l'unification des prix d'une famille laisse à trancher, destinataire par
	 * destinataire (client ou groupe) : les prix personnalisés en présence sur les lignes
	 * de la famille, quand elles ne portent pas toutes le même. Un destinataire dont
	 * chaque ligne porte déjà le même couple (prix, prix barré) n'y figure pas, il n'y a
	 * rien à aligner sur lui.
	 *
	 * Rend un tableau indexé par destinataire (`customer-<id>` ou `group-<id>`), chaque
	 * entrée portant `eCustomer`, `eCustomerGroup` et `cGrid`, une collection de grilles
	 * représentatives — une par couple de prix distinct, la plus portée en tête, chacune
	 * portant `cProduct`, les lignes qui la portent. Une entrée dont `cGrid` ne compte
	 * qu'une grille ne demande rien : le prix est unique et manque seulement sur des
	 * sœurs, l'unification l'étend. Deux grilles ou plus demandent un choix.
	 *
	 * Lecture seule ; rend [] pour une famille déjà homogène.
	 */
	public static function getDivergentByPrincipal(\product\Product $eProductPrincipal): array {

		$cProductFamily = \product\VariantLib::getByVariantOf($eProductPrincipal, ['id', 'name']);

		if($cProductFamily->count() < 2) {
			return [];
		}

		// Sélection minimale : ni les produits ni les unités hydratés par
		// Grid::getSelection(), seulement de quoi nommer le destinataire et la ligne
		$cGrid = Grid::model()
			->select([
				'id', 'structure', 'price', 'priceInitial',
				'product' => ['id', 'name'],
				'customer' => ['name', 'type', 'destination'],
				'group' => ['name', 'type', 'structure', 'color']
			])
			->whereProduct('IN', $cProductFamily)
			->getCollection();

		$divergences = [];

		foreach($cGrid as $eGrid) {

			$target = $eGrid['customer']->notEmpty() ? 'customer-'.$eGrid['customer']['id'] : 'group-'.$eGrid['group']['id'];
			$value = $eGrid['price'].'/'.$eGrid['priceInitial'];

			if(isset($divergences[$target]) === FALSE) {

				$divergences[$target] = [
					'eCustomer' => $eGrid['customer'],
					'eCustomerGroup' => $eGrid['group'],
					'cGrid' => new \Collection(),
					'values' => [],
					'lines' => 0
				];

			}

			$divergences[$target]['lines']++;

			if(isset($divergences[$target]['values'][$value])) {

				$divergences[$target]['cGrid'][$divergences[$target]['values'][$value]]['cProduct'][] = $eGrid['product'];

			} else {

				$divergences[$target]['values'][$value] = $eGrid['id'];
				$eGrid['cProduct'] = new \Collection([$eGrid['product']]);
				$divergences[$target]['cGrid'][$eGrid['id']] = $eGrid;

			}

		}

		foreach($divergences as $target => $divergence) {

			if(
				$divergence['lines'] === $cProductFamily->count() and
				$divergence['cGrid']->count() === 1
			) {
				unset($divergences[$target]);
				continue;
			}

			// Le prix majoritaire en tête : ce n'est pas un choix par défaut, c'est le
			// nombre de lignes qui le porte, et l'écran le dit
			$divergences[$target]['cGrid']->sort(fn(Grid $eGridFirst, Grid $eGridSecond) => $eGridSecond['cProduct']->count() <=> $eGridFirst['cProduct']->count());

			unset($divergences[$target]['values'], $divergences[$target]['lines']);

		}

		return $divergences;

	}

	/**
	 * Publique depuis le lot d'écran de l'unification (2026-09-02) : unifyPrices() aligne
	 * la famille sur la ligne retenue, et l'alignement d'une grille sur ses sœurs est
	 * exactement ce que cette méthode fait déjà à chaque écriture.
	 */
	public static function synchronizeFamily(Grid $eGrid): void {

		self::synchronizeProducts($eGrid, self::getPriceFamily($eGrid['product']));

	}

	private static function synchronizeProducts(Grid $eGrid, \Collection $cProductFamily): void {

		// priceInitial est EXIGÉ parce qu'il est ÉCRIT : lu en `?? NULL`, une sélection qui
		// l'oublie effacerait le prix barré de toutes les sœurs sans lever (relecteur du
		// 2026-09-02, n° 6)
		$eGrid->expects(['structure', 'customer', 'group', 'product', 'price', 'priceInitial']);

		foreach($cProductFamily as $eProductSister) {

			// Module::insert() prend son argument par référence : une expression lève une
			// Notice qui casse le JSON des réponses ajax (relecteur du 2026-09-02, n° 2)
			$eGridSister = new Grid([
				'structure' => $eGrid['structure'],
				'customer' => $eGrid['customer'],
				'group' => $eGrid['group'],
				'product' => $eProductSister,
				'price' => $eGrid['price'],
				'priceInitial' => $eGrid['priceInitial']
			]);

			try {

				Grid::model()->insert($eGridSister);

			} catch(\DuplicateException) {

				Grid::model()
					->whereCustomer($eGrid['customer'], if: $eGrid['customer']->notEmpty())
					->whereGroup($eGrid['group'], if: $eGrid['group']->notEmpty())
					->whereProduct($eProductSister)
					->update([
						'price' => $eGrid['price'],
						'priceInitial' => $eGrid['priceInitial'],
						'updatedAt' => new \Sql('NOW()')
					]);

			}

		}

	}

	public static function delete(Grid $e): void {

		foreach(self::getPriceFamily($e['product']) as $eProductSister) {

			Grid::model()
				->whereCustomer($e['customer'], if: $e['customer']->notEmpty())
				->whereGroup($e['group'], if: $e['group']->notEmpty())
				->whereProduct($eProductSister)
				->delete();

		}

		parent::delete($e);

	}

	// Une ligne qui vient de naître dans une famille en prix commun reçoit les grilles de
	// ses sœurs : celles d'une seule suffisent, l'écriture les tient toutes identiques.
	// extendTo* et non moveTo* : rien ne quitte personne, la famille s'étend à la ligne.
	public static function extendToProduct(\product\Product $eProduct): void {

		$eProductSister = \product\Product::model()
			->select(['id'])
			->whereVariantOf($eProduct['variantOf'])
			->whereId('!=', $eProduct)
			->whereStatus('IN', \product\Product::getManipulable())
			->sort(['variantPosition' => SORT_ASC, 'id' => SORT_ASC])
			->get();

		if($eProductSister->empty()) {
			return;
		}

		$cGrid = self::getByProduct($eProductSister);

		foreach($cGrid as $eGrid) {

			$eGridNew = new Grid([
				'structure' => $eGrid['structure'],
				'customer' => $eGrid['customer'],
				'group' => $eGrid['group'],
				'product' => $eProduct,
				'price' => $eGrid['price'],
				'priceInitial' => $eGrid['priceInitial']
			]);

			Grid::model()->insert($eGridNew);

		}

	}

}
?>
