<?php
namespace amap;

/**
 * Les lignes d'un contrat : un produit du catalogue de la ferme et la quantité par distribution.
 *
 * Une ligne ne copie ni le libellé, ni le prix, ni la composition du produit : elle porte le couple
 * `product` + `catalog`, qui désigne au plus une offre (`catalog\Offer` porte
 * `UNIQUE(catalog, product)`), et c'est l'offre qui tient le prix. Pointer l'offre directement aurait
 * été le mauvais choix, `OfferLib::delete()` effaçant la ligne dès que le produit sort du catalogue.
 */
class ContractProductLib extends ContractProductCrud {

	/**
	 * ⚠️ L'ordre compte : l'étape `attached` de `catalog` lit `product`, qui doit donc être construit
	 * avant elle.
	 */
	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['product', 'catalog', 'number', 'orderMin', 'orderMax'];
	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return self::getPropertiesCreate($origin);
	}

	/**
	 * Une ligne retient les quantités de son profil (`getPropertiesQuantity()`), et seulement elles.
	 */
	public static function getPropertiesCreateByContract(Contract $eContract): array {

		return ['product', 'catalog', ...self::getPropertiesQuantity($eContract)];

	}

	/**
	 * Une formule de panier de saison fixe la quantité de chaque distribution. Une commande par date
	 * ne retient aucune quantité sur sa ligne, l'adhérent posant la sienne date par date dans sa
	 * grille : elle en retient les bornes.
	 *
	 * ⚠️ L'ordre compte : l'étape `belowMinimum` de `orderMax` lit `orderMin`.
	 */
	public static function getPropertiesQuantity(Contract $eContract): array {

		$eContract->expects(['profile']);

		return match($eContract['profile']) {
			Contract::SEASON_BASKET => ['number'],
			Contract::ORDER_BY_DATE => ['orderMin', 'orderMax']
		};

	}

	/**
	 * Une ligne existante se retrouve par son produit, qui ne se réécrit donc jamais.
	 */
	public static function getPropertiesUpdateByContract(Contract $eContract): array {
		return array_values(array_diff(self::getPropertiesCreateByContract($eContract), ['product']));
	}

	public static function getByContract(Contract $eContract): \Collection {

		return self::getByContracts(new \Collection([$eContract['id'] => $eContract]))[$eContract['id']];

	}

	/**
	 * Les lignes de chacun de ces contrats, en une lecture pour tous.
	 *
	 * @return array<int, \Collection> par identifiant de contrat, vide pour celui qui n'en porte aucune
	 */
	public static function getByContracts(\Collection $cContract): array {

		$ccContractProduct = [];

		foreach($cContract as $eContract) {
			$ccContractProduct[$eContract['id']] = new \Collection();
		}

		if($cContract->empty()) {
			return $ccContractProduct;
		}

		// Le produit et l'unité de chaque ligne sont ceux du producteur du contrat, lus sous l'AMAP ouverte
		$cContractProduct = ContractProduct::model()
			->select(ContractProduct::getSelection())
			->whereContract('IN', $cContract)
			// Les lignes d'un contrat se lisent dans l'ordre de leur ajout, celui que `fillContracts()` rend
			// aux adhérents : la marche pose la ligne ajoutée sous les autres (`$viewTunnelLine`), et le
			// rechargement la rend au même rang.
			->sort('id')
			->getCollection(NULL, NULL, 'id');

		foreach($cContractProduct as $eContractProduct) {
			$ccContractProduct[$eContractProduct['contract']['id']][$eContractProduct['id']] = $eContractProduct;
		}

		return $ccContractProduct;

	}

	/**
	 * Les produits de chacun de ces contrats, en identifiants, en une lecture pour tous : ce que
	 * `ContractLib::fillRenewable()` compare pour trouver la suite d'un terminé.
	 *
	 * @return array<int, int[]> par identifiant de contrat, vide pour celui qui n'en porte aucun
	 */
	public static function getProductIdsByContracts(\Collection $cContract): array {

		$products = array_fill_keys($cContract->getIds(), []);

		if($cContract->empty()) {
			return $products;
		}

		$cContractProduct = ContractProduct::model()
			->select(['contract', 'product'])
			->whereContract('IN', $cContract)
			->getCollection();

		foreach($cContractProduct as $eContractProduct) {
			$products[$eContractProduct['contract']['id']][] = $eContractProduct['product']['id'];
		}

		return $products;

	}

	/**
	 * Les lignes de chaque contrat, prix courant compris, posées en `cContractProduct` : ce que la
	 * carte d'un contrat ouvert montre à l'adhérent avant qu'il souscrive (K1).
	 *
	 * Une requête et un `applyPrices()` pour toute la liste, et non un `getByContract()` par contrat.
	 * La vignette et l'unité descendent avec le produit, la carte les dessine. La quantité de la ligne
	 * descend aussi : la carte annonce le prix d'une part, que `applyPrices()` en tire.
	 *
	 * Comme le formulaire de souscription, la carte ne montre que les formules dont le produit a un
	 * taux de TVA (`SubscriptionLib::getProductsOffered()`).
	 */
	public static function fillContracts(\Collection $cContract): void {

		if($cContract->empty()) {
			return;
		}

		// Les produits des formules appartiennent aux producteurs des contrats, lus sous l'AMAP ouverte
		$cContractProduct = ContractProduct::model()
			->select([
				'id', 'contract',
				'product' => ['name', 'vignette', 'profile', 'vat', 'structure', 'unit' => \product\Unit::getSelection(), 'privatePrice', 'privatePriceSteps'],
				'catalog', 'number'
			])
			->whereContract('IN', $cContract)
			->sort('id')
			->getCollection(NULL, NULL, 'id');

		self::applyPrices($cContractProduct);
		self::fillIngredients($cContractProduct->getColumnCollection('product'), \Clock::date(), onlyPublic: TRUE);

		foreach($cContract as $eContract) {

			$cContractProductContract = $cContractProduct->find(fn(ContractProduct $eContractProduct) => $eContractProduct['contract']->is($eContract));
			SubscriptionLib::fillProductStructure($eContract, $cContractProductContract);

			$eContract['cContractProduct'] = SubscriptionLib::getProductsOffered($cContractProductContract);

		}

	}

	/**
	 * Sur chaque produit composé, les lignes de la composition en vigueur à la date passée
	 * (`cItemIngredient`) et sa visibilité (`compositionVisibility`), en une requête pour toute la
	 * collection. Tout autre produit reçoit une liste vide. Le contrat lit la composition du jour, son
	 * exemple de panier ; le contenu d'une distribution lit celle de sa date.
	 *
	 * `$onlyPublic` est vrai sur les écrans des adhérents : une composition que le producteur a cachée
	 * à ses clients ne s'y montre pas, comme dans sa boutique, alors qu'il la lit toujours chez lui.
	 *
	 * Un même produit peut revenir sous plusieurs formules, chacune avec son propre élément : le délégué
	 * les remplit tous.
	 */
	public static function fillIngredients(\Collection $cProduct, string $date, bool $onlyPublic): void {

		$cProductComposition = new \Collection();

		foreach($cProduct as $eProduct) {

			$eProduct['cItemIngredient'] = new \Collection();

			if($eProduct->isComposed()) {
				$cProductComposition[] = $eProduct;
			}

		}

		if($cProductComposition->empty()) {
			return;
		}

		\product\Product::model()
			->select([
				'compositionVisibility',
				'cItemIngredient' => \selling\SaleLib::delegateIngredients($date, 'id')
			])
			->get($cProductComposition);

		if($onlyPublic) {

			foreach($cProductComposition as $eProduct) {

				if($eProduct['compositionVisibility'] !== \product\Product::PUBLIC) {
					$eProduct['cItemIngredient'] = new \Collection();
				}

			}

		}

	}

	/**
	 * Les produits du contrat qu'une souscription engagée désigne, posés sur le contrat.
	 *
	 * Une lecture pour tout ce qui en dépend sur un même geste : le refus du retrait
	 * (`checkEngaged()`) et la roue de chaque ligne.
	 */
	public static function fillEngaged(Contract $eContract): void {

		$eContract['productsEngaged'] = SubscriptionLib::getEngagedProductIdsByContract($eContract);

	}

	/**
	 * Le prix courant de chaque ligne, posé sur elle, en une requête pour toute la collection.
	 *
	 * ⚠️ Un prix **courant** et jamais figé : à la signature, G2 copie `Offer.price` sur
	 * `Subscription.unitPrice` et plus rien ne relit l'offre pour le montant (R-13). Ce que cette
	 * méthode rend est ce que l'écran montre aujourd'hui, pas ce qu'un adhérent doit.
	 *
	 * ⚠️ La résolution se fait par le **couple**, jamais par le produit seul :
	 * `OfferLib::getCatalogByProduct()` choisit sans `ORDER BY` quand deux catalogues ouverts portent
	 * le même produit, et c'est précisément l'ambiguïté que la colonne `catalog` existe pour éviter.
	 *
	 * Chaque ligne reçoit aussi `pricePart`, le prix d'une part de la formule, quantité de la ligne
	 * comprise : c'est le prix de la distribution qu'une part engage. Les écrans de la souscription
	 * l'annoncent au centime (`pricePartShown`), comme la souscription signée dit le sien
	 * (`SubscriptionLib::fillAmounts()`) : 2,35 € le kilo et 1,5 kg font 3,525 €, et la carte de la
	 * formule dirait 3,525 € à côté de la tuile qui dit 3,53 €.
	 *
	 * Et `priceFromProduct`, qui dit d'où vient le montant : une ligne qui porte
	 * un catalogue et rend `TRUE` est un catalogue dont l'offre ne répond plus, ce que l'écran nomme
	 * dans sa cellule. L'origine se sait ici et nulle part ailleurs, la retrouver depuis la
	 * présentation demanderait de relire les offres.
	 */
	public static function applyPrices(\Collection $cContractProduct): void {

		if($cContractProduct->empty()) {
			return;
		}

		$cCatalog = new \Collection();
		$cProduct = new \Collection();

		foreach($cContractProduct as $eContractProduct) {

			$eContractProduct->expects(['catalog', 'product']);

			if($eContractProduct['catalog']->notEmpty()) {
				$cCatalog[$eContractProduct['catalog']['id']] = $eContractProduct['catalog'];
			}

			$cProduct[$eContractProduct['product']['id']] = $eContractProduct['product'];

		}

		$ccOffer = new \Collection();

		if($cCatalog->notEmpty()) {

			$ccOffer = \catalog\Offer::model()
				->select(['id', 'catalog', 'product', 'price', 'priceSteps'])
				->whereCatalog('IN', $cCatalog)
				->whereProduct('IN', $cProduct)
				->whereStatus(\catalog\Offer::ACTIVE)
				->getCollection(index: ['catalog', 'product']);

		}

		foreach($cContractProduct as $eContractProduct) {

			$eOffer = new \catalog\Offer();

			if($eContractProduct['catalog']->notEmpty()) {
				$eOffer = $ccOffer[$eContractProduct['catalog']['id']][$eContractProduct['product']['id']] ?? new \catalog\Offer();
			}

			if($eOffer->notEmpty()) {
				$eContractProduct['price'] = $eOffer['price'];
				$eContractProduct['priceSteps'] = $eOffer['priceSteps'];
				$eContractProduct['priceFromProduct'] = FALSE;
			} else {
				// Sans catalogue, ou sur un couple dont l'offre a disparu du catalogue : le prix de base du
				// produit, sans grille. Un adhérent d'AMAP est un client particulier, donc le tarif privé,
				// exactement comme une offre sans famille (`OfferLib::getPriceFromProduct()`).
				$eContractProduct['price'] = $eContractProduct['product']['privatePrice'];
				$eContractProduct['priceSteps'] = $eContractProduct['product']['privatePriceSteps'];
				$eContractProduct['priceFromProduct'] = TRUE;
			}

			$eContractProduct['pricePart'] = ($eContractProduct['price'] === NULL) ? NULL : SubscriptionLib::getAmountDistribution($eContractProduct['price'], self::getPartNumber($eContractProduct));
			$eContractProduct['pricePartShown'] = SubscriptionPaymentLib::getAmountPlanned($eContractProduct['pricePart']);

		}

	}

	/**
	 * La quantité de produit d'une part de la formule, celle que la ligne porte (« POMME × 2 »). Une
	 * ligne sans quantité la laisse à l'adhérent, qui saisit alors une quantité de produit et non un
	 * nombre de parts : une part y vaut une unité du produit.
	 */
	public static function getPartNumber(ContractProduct $e): float {

		$e->expects(['number']);

		return ($e['number'] === NULL) ? 1.0 : (float)$e['number'];

	}

	/**
	 * Le montant de chaque formule, posé sur sa ligne : `amountByDistribution`, prix par quantité, et
	 * `amountByPeriod`, ce montant par le nombre de distributions qu'une souscription retient au plus,
	 * que le minimum d'absences borne (`SubscriptionLib::getDistributionsKeptMax()`) : une souscription
	 * ne retient jamais plus de dates, et la saison qu'on annonce est la plus haute qu'elle puisse signer.
	 * Chacun a sa valeur au centime, celle que les écrans affichent (`amountByDistributionShown`,
	 * `amountByPeriodShown`). Le prix d'une distribution est celui que le mode de règlement du contrat
	 * fait payer (`SubscriptionPaymentLib::getAmountDistributionPaid()`), comme sur la fiche d'une
	 * souscription : réglée date par date, la saison est la somme des dates au centime ; réglée d'un
	 * bloc, elle s'arrondit sur le montant entier, comme les échéances l'arrondiront.
	 *
	 * ⚠️ À appeler **après** `applyPrices()`, qui pose le prix courant de chaque ligne : la colonne
	 * `price` n'existe pas sur `ContractProduct`, elle est portée par la ligne et non par la table.
	 *
	 * Une ligne sans prix, ou qui laisse sa quantité à l'adhérent, n'a aucun montant. Celui de la
	 * saison est nul aussi tant que le contrat n'a aucune distribution : la multiplication rendrait
	 * 0,00 €, un montant qui se lirait comme un prix. Une commande par date n'en a jamais, l'adhérent
	 * ne s'y engageant sur aucune date.
	 */
	public static function fillAmounts(Contract $eContract): void {

		$eContract->expects(['profile', 'paymentMode', 'absencesMin', 'absencesMax', 'cDistribution', 'cContractProduct']);

		// Côté contrat, aucune distribution n'est passée avant une entrée. Le plancher d'une date de
		// `getDistributionsKeptMax()` ne vaut pas sans distribution.
		$distributions = match($eContract['profile']) {
			Contract::SEASON_BASKET => $eContract['cDistribution']->empty() ? 0 : SubscriptionLib::getDistributionsKeptMax($eContract, $eContract['cDistribution'], 0),
			Contract::ORDER_BY_DATE => 0
		};

		foreach($eContract['cContractProduct'] as $eContractProduct) {

			if($eContractProduct['price'] === NULL or $eContractProduct['number'] === NULL) {
				$eContractProduct['amountByDistribution'] = NULL;
				$eContractProduct['amountByPeriod'] = NULL;
				$eContractProduct['amountByDistributionShown'] = NULL;
				$eContractProduct['amountByPeriodShown'] = NULL;
				continue;
			}

			$eContractProduct['amountByDistribution'] = SubscriptionPaymentLib::getAmountDistributionPaid($eContract['paymentMode'], $eContractProduct['price'], $eContractProduct['number']);
			$eContractProduct['amountByPeriod'] = ($distributions === 0) ? NULL : SubscriptionLib::getAmountByDistributions($eContractProduct['amountByDistribution'], $distributions);
			$eContractProduct['amountByDistributionShown'] = SubscriptionPaymentLib::getAmountPlanned($eContractProduct['amountByDistribution']);
			$eContractProduct['amountByPeriodShown'] = SubscriptionPaymentLib::getAmountPlanned($eContractProduct['amountByPeriod']);

		}

	}

	/**
	 * Les produits que ce contrat peut porter : ceux de la structure productrice, variantes
	 * comprises, indexés par identifiant. L'étape `sellable` les relit pour refuser ce qu'un POST
	 * forgé y ajouterait. Le panneau d'ajout, lui, ne les propose pas : il propose
	 * `getAddableProductsByContract()`, qui réduit cette liste-ci.
	 *
	 * Le bureau ou le référent qui compose (`Contract::canCompose()`) ne voit que les produits que la
	 * ferme vend aux particuliers, comme il ne voit que leurs grilles (`getOffersByContract()`) : un
	 * produit réservé aux professionnels est un choix commercial du producteur, que lui seul peut porter
	 * jusqu'aux adhérents. La même règle lui ferme la reprise d'une ligne déjà posée
	 * (`ContractProduct::canWrite()`), à garder d'accord avec celle-ci.
	 */
	public static function getSellableProductsByContract(Contract $eContract, array $properties = ['id', 'name', 'profile', 'unit', 'vat', 'privatePrice', 'privatePriceSteps']): \Collection {

		$eContract->expects(['producer' => ['producer']]);

		return \product\Product::model()
			->select($properties)
			->whereStructure($eContract['producer']['producer'])
			->whereStatus('IN', \product\Product::getManipulable())
			->wherePrivate(TRUE, if: $eContract->canWrite() === FALSE)
			->sort(['name' => SORT_ASC])
			->getCollection(NULL, NULL, 'id');

	}

	/**
	 * Les produits déjà au contrat, en identifiants. Même forme que
	 * `ReferentLib::getUserIdsByProducer()`, qui sert la même exclusion.
	 */
	private static function getProductIdsByContract(Contract $eContract): array {

		return ContractProduct::model()
			->select(['product'])
			->whereContract($eContract)
			->getCollection()
			->getColumnCollection('product')
			->getIds();

	}

	/**
	 * Les produits que le panneau d'ajout propose : les vendables, moins ceux que le contrat porte
	 * déjà.
	 *
	 * ⚠️ L'exclusion ne peut pas vivre dans `getSellableProductsByContract()`, dont l'étape
	 * `sellable` doit accepter ce que le contrat porte déjà, puisque la marche 3 du tunnel reposte
	 * ses lignes existantes. Posée là, elle ferait refuser chaque rang que la marche renvoie.
	 *
	 * ⚠️ `find()` et jamais `filter()` : la collection appartient à l'appelant, et `filter()` la
	 * muterait en place, un `clone` n'en protégeant pas.
	 */
	public static function getAddableProductsByContract(Contract $eContract, \Collection $cProductSellable): \Collection {

		$productIds = self::getProductIdsByContract($eContract);

		return $cProductSellable
			->find(fn(\product\Product $eProduct) => in_array($eProduct['id'], $productIds, TRUE) === FALSE);

	}

	/**
	 * La recherche du champ Produit, au panneau d'ajout comme sur la marche des produits du tunnel : la
	 * recherche des produits, bornée à ceux que le contrat peut encore recevoir. Elle ne propose que
	 * des produits actifs (décidé le 2026-11-20) ; un produit désactivé déjà au contrat y reste, la
	 * règle `sellable` l'acceptant toujours.
	 *
	 * La borne porte aussi la règle du produit réservé aux professionnels, que
	 * `getSellableProductsByContract()` cache au référent qui compose.
	 */
	public static function getAddableProductsFromQuery(Contract $eContract, string $query, array $properties = []): \Collection {

		$productIds = self::getAddableProductsByContract($eContract, self::getSellableProductsByContract($eContract, ['id']))->getIds();

		// `onlyIds` vide ne borne rien (`ProductLib::getQueryCollection()`) : la recherche rendrait toute
		// la gamme de la ferme.
		if($productIds === []) {
			return new \Collection();
		}

		// Les produits sont ceux du producteur, dont la base n'est pas ouverte : l'espèce, qui y vit, se
		// complète par `ProductLib::fillPlants()` si un rang vient à la lire.
		return \product\ProductLib::getFromQuery($query, $eContract['producer']['producer'], onlyIds: $productIds, properties: $properties ?: \product\Product::getSelectionWithoutPlant());

	}

	/**
	 * Les rangs de la marche des produits du tunnel, posés sur le contrat en
	 * `cContractProductCandidate`, indexés par l'identifiant du produit : les lignes du contrat et,
	 * quand le compte reste sous `ContractProduct::LIST_MAX`, chaque produit qu'il peut encore
	 * recevoir, rangés ensemble par nom. `productsListed` dit lequel des deux cas la marche montre ; au
	 * seuil et au-delà, elle ne montre que les lignes et cherche les autres produits.
	 *
	 * Un produit à cocher est une ligne qui n'est pas écrite, sans catalogue ni quantité, prix posés
	 * comme ceux des lignes : cochée puis postée, c'est `synchronize()` qui l'écrit. Le compte se lit
	 * sur les seuls identifiants, et la sélection entière seulement sous le seuil.
	 *
	 * ⚠️ Un produit désactivé déjà au contrat compte dans le seuil, alors que la recherche ne le
	 * proposerait pas : il a son rang, que la marche lui doit pour qu'on le décoche.
	 */
	public static function fillCandidates(Contract $eContract, \Collection $ccOffer): void {

		$eContract->expects(['cContractProduct']);

		$productIds = self::getAddableProductsFromQuery($eContract, '', ['id'])->getIds();

		$eContract['productsListed'] = (count($productIds) + $eContract['cContractProduct']->count() < ContractProduct::LIST_MAX);

		$cContractProductCandidate = new \Collection();

		foreach($eContract['cContractProduct'] as $eContractProduct) {
			$cContractProductCandidate[$eContractProduct['product']['id']] = $eContractProduct;
		}

		if($eContract['productsListed'] and $productIds !== []) {

			$cProduct = \product\Product::model()
				->select(array_merge(['id'], ContractProduct::getSelection()['product']))
				->whereId('IN', $productIds)
				->getCollection(NULL, NULL, 'id');

			$cContractProductAddable = new \Collection();

			foreach($cProduct as $eProduct) {

				$cContractProductAddable[$eProduct['id']] = new ContractProduct([
					'contract' => $eContract,
					'product' => $eProduct,
					'catalog' => new \catalog\Catalog(),
					'number' => NULL,
					'orderMin' => NULL,
					'orderMax' => NULL
				]);

			}

			self::applyPrices($cContractProductAddable);
			self::fillIngredients($cContractProductAddable->getColumnCollection('product'), \Clock::date(), onlyPublic: FALSE);

			$cContractProductCandidate->mergeCollection($cContractProductAddable, reindex: FALSE);

		}

		// Les lignes restent dans l'ordre de leur ajout quand la marche ne montre qu'elles, comme la
		// recherche les pose (`getByContracts()`) ; listées avec les produits à cocher, elles prennent
		// leur rang parmi eux.
		if($eContract['productsListed']) {
			$cContractProductCandidate->sort(['product' => ['name']], natural: TRUE);
		}

		self::fillOffered($cContractProductCandidate->getColumnCollection('product'), $ccOffer);

		$eContract['cContractProductCandidate'] = $cContractProductCandidate;

	}

	/**
	 * Vrai sur chaque produit qu'une grille propose, posé en `offered` : la recherche de la marche
	 * ouvre sur lui le panneau d'ajout, où le prix se choisit, et son rang en fait un choix
	 * (`ContractProductUi::getTunnelPrice()`).
	 */
	public static function fillOffered(\Collection $cProduct, \Collection $ccOffer): void {

		foreach($cProduct as $eProduct) {
			$eProduct['offered'] = $ccOffer->match(fn(\Collection $cOffer) => $cOffer->offsetExists($eProduct['id']));
		}

	}

	/**
	 * Les offres ouvertes de la structure productrice, rangées par catalogue puis par produit :
	 * c'est le couple que l'étape `attached` vérifie, et c'est lui qui résout un prix.
	 *
	 * Le bureau ou le référent qui compose (`Contract::canCompose()`) ne voit que les grilles aux
	 * particuliers : les prix que la ferme fait aux professionnels ne regardent pas l'AMAP.
	 * Le filtre vaut aussi pour l'étape `attached`, qui lit cette liste, donc une ligne qu'il
	 * posterait sur une grille professionnelle est refusée et pas seulement absente de l'écran. La
	 * reprise d'une ligne déjà posée suit la même règle (`ContractProduct::canWrite()`), sur le type
	 * du catalogue et non de l'offre.
	 */
	public static function getOffersByContract(Contract $eContract): \Collection {

		$eContract->expects(['producer' => ['producer']]);

		return \catalog\Offer::model()
			->select(['id', 'catalog' => ['name'], 'product', 'price', 'priceSteps'])
			->whereStructure($eContract['producer']['producer'])
			->whereCatalog('!=', NULL)
			->whereType(\catalog\Offer::PRIVATE, if: $eContract->canWrite() === FALSE)
			->whereStatus(\catalog\Offer::ACTIVE)
			->getCollection(index: ['catalog', 'product']);

	}

	/**
	 * ⚠️ Le filet de `UNIQUE(contract, product)`. Une `DuplicateException` non attrapée sort de la
	 * chaîne d'erreur : elle rend un `500` dont le corps n'est pas du JSON, ce qui casse le
	 * `JSON.parse` du client et laisse l'écran muet. Le panneau n'offre plus les produits déjà au
	 * contrat, mais un POST rejoué et la course entre deux onglets atteignent encore l'unique.
	 *
	 * ⚠️ Le nom n'est pas `product.duplicate`, qui est pris par une étape de `properties()` disant
	 * autre chose : cette étape compte les occurrences du produit dans **ce qui est posté**, et le
	 * refus ci-dessous vise ce que **la table porte déjà**. Les deux phrases divergent, donc les deux
	 * noms aussi. `ReferentLib::create()` partage au contraire le nom de son étape, et le peut parce
	 * que son étape lit la même chose que son unique, les désignés en base.
	 *
	 * `existing` est le mot du cadriciel lui-même : c'est `DuplicateException::EXISTING` que
	 * `Module.php` pose en construisant l'exception. Même clé et même sens que
	 * `Sale::shopDate.existing`.
	 *
	 * Toute ligne naît `LOCKED`, et aucun écran ne demande plus ce contrôle (Au-choix) : la boutique
	 * ne laisse ni retirer ni modifier une part due, quel que soit son réglage
	 * (`shop\SaleLib::updateForShop()`), et le retrait d'une date passe par l'absence, que le contrat
	 * règle. La colonne garde le défaut `FREE` du schéma, que seule cette écriture recouvre.
	 */
	public static function create(ContractProduct $e): void {

		$e->expects(['contract', 'product']);

		$e['customerControl'] = ContractProduct::LOCKED;

		try {
			parent::create($e);
		} catch(\DuplicateException) {
			ContractProduct::fail('product.existing');
		}

	}

	/**
	 * Une ligne modifiée prend `LOCKED`, pour la raison écrite sur `create()` : les lignes réglées
	 * autrement avant Au-choix s'alignent ainsi au premier geste qui les touche.
	 */
	public static function update(ContractProduct $e, array $properties): void {

		$e['customerControl'] = ContractProduct::LOCKED;

		parent::update($e, [...$properties, 'customerControl']);

	}

	/**
	 * Ajoute la ligne que le panneau a postée, à plat.
	 *
	 * Le geste vit ici et non dans la page pour la raison que `ContractLib::publish()` porte écrite
	 * sur elle-même : les règles d'un module vivent dans son Lib, seul endroit que tous ses appelants
	 * traversent. Tant que le plafond était appelé depuis la page, il ne gardait qu'un trajet, et le
	 * test de l'ajout devait refaire à la main ce que la page assemblait.
	 */
	public static function createFromInput(Contract $eContract, array $input): ContractProduct {

		$fw = new \FailWatch();

		self::checkLimit($eContract);

		// L'étape `duplicate` compte les occurrences du produit dans ce qui est posté, et sa
		// comparaison est stricte : la valeur doit donc être l'entier que `build()` rendra. Le cast ne
		// s'applique qu'à un scalaire, pour la raison écrite dans `synchronize()` : c'est l'étape
		// `array` qui refuse un rang en tableau, avant que `duplicate` ne soit atteinte.
		//
		// ⚠️ Sur un rang seul, `duplicate` compte toujours une occurrence, et ne dit donc rien du produit
		// que le contrat porte déjà : c'est l'unique de la table qui le refuse, et `create()` qui le
		// traduit en refus.
		$productPosted = $input['product'] ?? NULL;

		$eContractProduct = new ContractProduct([
			'contract' => $eContract,
			'cProductSellable' => self::getSellableProductsByContract($eContract),
			'ccOfferAvailable' => self::getOffersByContract($eContract),
			'productsPosted' => [is_scalar($productPosted) ? (int)$productPosted : NULL]
		]);

		$eContractProduct->build(self::getPropertiesCreateByContract($eContract), $input);

		$fw->validate();

		self::create($eContractProduct);

		$fw->validate();

		return $eContractProduct;

	}

	/**
	 * Ajoute une ligne sur un produit que la structure n'a pas encore : le producteur le crée depuis
	 * le panneau, sans quitter le contrat.
	 *
	 * Le prix créé est le **prix de base** du produit, et la ligne ne retient donc aucun catalogue.
	 * Une offre demanderait un catalogue à désigner, qu'un producteur sans aucun produit n'a pas
	 * forcément non plus : l'écran mènerait alors à un choix vide. Le catalogue se pose ensuite sur
	 * l'onglet Produits, qui propose toutes les grilles de la structure.
	 *
	 * ⚠️ L'ordre est celui de `synchronize()` : les deux `build()`, puis `$fw->validate()`, puis la
	 * transaction.
	 *
	 * ⚠️ `reference` n'est pas construite, bien qu'elle soit de `ProductLib::getPropertiesCreate()` :
	 * la liste réduite passée à `build()` est le contrat de ce chemin, et le panneau ne la demande
	 * pas.
	 *
	 * ⚠️ Le produit et sa ligne s'écrivent ensemble ou pas du tout, et c'est le second `validate()`
	 * qui le tient : les deux `create()` refusent par `fail()` **sans lever**, donc rien n'arrête la
	 * transaction d'elle-même. Il est **dans** la transaction, et son `onKo` la défait avant de
	 * lever ; posé après le `commit()`, il laisserait au catalogue un produit sans ligne, un
	 * `FailAction` n'étant pas une exception non rattrapée et `ModuleModel::rollBackEverything()` ne
	 * se jouant que sur le gestionnaire d'exception (`framework/core/Route.php`). `rollBack()` sur
	 * une pile déjà remise à zéro rend TRUE sans rien faire (`framework/core/Module.php`), donc un
	 * refus que `ProductLib::create()` a lui-même défait passe par le même chemin.
	 *
	 * Les trois étapes de `ContractProduct` qui pèsent `product` et `catalog` ne tournent pas sur ce
	 * chemin : un `addAfterCheck` ne s'exécute que sur une propriété construite, et ces deux-là se
	 * posent depuis les éléments créés ici, hors de la liste passée à `build()`. Même forme que
	 * `producer`, que `ContractLib::getNew()` pose avant tout `build()`.
	 *
	 * Un panier composé reçoit aussi l'exemple de panier saisi dans le panneau (`getNewExample()`),
	 * dans la même transaction : la formule, sa ligne et son exemple s'écrivent ensemble ou pas du
	 * tout. L'exemple est montré aux adhérents, c'est pour eux qu'il s'écrit, alors que le défaut du
	 * produit cache la composition aux clients.
	 */
	public static function createFromNewProduct(Contract $eContract, array $input): ContractProduct {

		$eContract->expects(['profile', 'producer' => ['producer']]);

		$fw = new \FailWatch();

		self::checkLimit($eContract);

		$eProduct = self::getNewProduct($eContract);
		$eProduct->build(array_merge(['name', 'profile', 'unit', 'privatePrice'], $eProduct['structure']->hasVat() ? ['vat'] : []), $input);

		// L'unicité `contract, product` du schéma ne tient que le produit existant : un produit neuf
		// naît à chaque envoi, et le même formulaire envoyé deux fois en ferait deux lignes. Le nom ne
		// se compare qu'une fois le produit construit sans refus.
		if($fw->ok() and self::hasProductNamed($eContract, $eProduct['name'])) {
			ContractProduct::fail('product.homonym', wrapper: 'name');
		}

		// Le catalogue accepte un prix négatif, celui d'une consigne ou d'une remise, qu'un contrat
		// reprend d'un produit existant (`createFromInput()`), et le total d'une souscription se juge
		// sur elle (`Subscription::properties()`, `product.negative`). Le prix saisi ici est le prix de
		// base d'un produit qui naît pour le contrat : négatif, il ne serait jamais que ce total refusé.
		if($fw->ok() and $eProduct['privatePrice'] !== NULL and $eProduct['privatePrice'] < 0) {
			ContractProduct::fail('product.price', wrapper: 'privatePrice');
		}

		$eContractProduct = new ContractProduct([
			'contract' => $eContract,
			'product' => $eProduct,
			'catalog' => new \catalog\Catalog()
		]);

		// Les quantités de la ligne seules, le produit et le catalogue venant des éléments créés ici.
		$eContractProduct->build(self::getPropertiesQuantity($eContract), $input);

		$ingredients = self::getIngredientsInput($input);

		// Une ligne d'exemple sans quantité se refuse ici, avec les autres champs du formulaire et
		// sous son propre champ. Laissée au `build()` de la composition, elle ne serait jugée qu'une
		// fois le produit écrit, donc au second envoi, et sous le message de la vente.
		if($eProduct->isComposed()) {

			foreach($ingredients as $productId => $number) {

				if($number === '') {
					ContractProduct::fail('ingredients.empty', wrapper: 'number['.$productId.']');
				}

			}

		}

		$fw->validate();

		$example = ($eProduct->isComposed() and $ingredients !== []);

		if($eProduct->isComposed()) {
			$eProduct['compositionVisibility'] = \product\Product::PUBLIC;
		}

		ContractProduct::model()->beginTransaction();

			\product\ProductLib::create($eProduct);

			self::create($eContractProduct);

			$fw->validate(onKo: fn(\FailWatch $fw) => ContractProduct::model()->rollBack());

			// L'exemple se construit après l'écriture du produit : l'étape `deliveredAt.composition`
			// cherche une composition du même produit à la même date, et un produit sans identifiant
			// la ferait chercher parmi toutes les ventes du jour qui n'en composent aucun.
			if($example) {

				$eSale = self::getNewExample($eContract['producer']['producer'], $eProduct, $ingredients);

				$fw->validate(onKo: fn(\FailWatch $fw) => ContractProduct::model()->rollBack());

				\selling\SaleLib::create($eSale);

				$fw->validate(onKo: fn(\FailWatch $fw) => ContractProduct::model()->rollBack());

			}

		ContractProduct::model()->commit();

		return $eContractProduct;

	}

	/**
	 * Les quantités de l'exemple de panier, postées en `ingredients[<produit>]`. Le champ est
	 * facultatif, donc son absence est une liste vide ; une forme qui n'est pas une liste de
	 * quantités est refusée, comme le sont les champs de ligne de la marche.
	 */
	private static function getIngredientsInput(array $input): array {

		$ingredients = $input['ingredients'] ?? [];

		if(is_array($ingredients) === FALSE) {
			ContractProduct::fail('malformed');
			return [];
		}

		foreach($ingredients as $number) {

			if(is_scalar($number) === FALSE) {
				ContractProduct::fail('malformed');
				return [];
			}

		}

		return $ingredients;

	}

	/**
	 * L'exemple de panier d'une formule neuve, construit et pas encore écrit : une composition du produit (`selling\Sale` de profil
	 * `COMPOSITION`), en vigueur dès aujourd'hui, dont chaque ligne est un produit de la structure et
	 * sa quantité.
	 *
	 * La composition passe par `build()` en deux temps, comme le formulaire de composition du
	 * cadriciel : le type de vente et la TVA naissent du premier (`customer.required`), et chaque
	 * ligne en dépend. Le panneau ne demande que le produit et sa quantité ; le reste de la ligne est
	 * celui qu'`ItemLib::getNew()` propose pour ce produit, son prix de base compris.
	 *
	 * Un produit sans aucun prix entre dans l'exemple à 0 € : la colonne ne prend pas de nul, et un
	 * exemple dit ce qu'il y a dans le panier, pas ce qu'il vaut.
	 */
	private static function getNewExample(\structure\Structure $eStructure, \product\Product $eProduct, array $ingredients): \selling\Sale {

		$eSale = new \selling\Sale([
			'structure' => $eStructure,
			'profile' => \selling\Sale::COMPOSITION,
			'compositionOf' => $eProduct,
			'shop' => new \shop\Shop(),
			'shopDate' => new \shop\Date()
		]);

		$eSale->build(['customer', 'deliveredAt', 'source'], [
			'customer' => NULL,
			'deliveredAt' => \Clock::date(),
			'source' => 'sale-direct'
		], new \PropertyList('create'));

		// Sans l'espèce : aucune ligne de l'exemple ne la lit, et la lire demanderait la base de la
		// structure productrice.
		$cProduct = \product\ProductLib::getByIds(array_keys($ingredients), \product\Product::getSelectionWithoutPlant(), index: 'id');

		$input = [];

		foreach($ingredients as $productId => $number) {

			// Un identifiant posté qui ne désigne aucun produit garde sa ligne, sur les valeurs d'une ligne
			// sans produit : c'est l'étape `product.loaded` qui le refuse, avec son message, et elle juge
			// aussi un produit d'une autre structure, que cette lecture ne borne pas.
			$eProductIngredient = $cProduct->offsetExists($productId) ? $cProduct[$productId] : new \product\Product();

			$eItem = \selling\ItemLib::getNew($eSale, $eProductIngredient, new \selling\Grid());

			$input['product'][$productId] = $productId;
			$input['nature'][$productId] = NULL;
			$input['organic'][$productId] = $eItem['organic'];
			$input['qualities'][$productId] = $eItem['qualities'];
			$input['name'][$productId] = NULL;
			$input['packaging'][$productId] = $eItem['packaging'];
			$input['locked'][$productId] = \selling\Item::PRICE;
			$input['unit'][$productId] = $eItem['unit']->empty() ? NULL : $eItem['unit']['id'];
			$input['unitPrice'][$productId] = $eItem['unitPrice'] ?? 0.0;
			$input['unitPriceDiscount'][$productId] = NULL;
			$input['number'][$productId] = $number;
			$input['price'][$productId] = NULL;
			$input['vatRate'][$productId] = $eItem['vatRate'];

		}

		$eSale->build(['productsList'], $input, new \PropertyList('create'));

		return $eSale;

	}

	/**
	 * Le produit neuf avant son `build()`, que le panneau lit aussi pour préremplir ses champs. Ne
	 * s'y pose que ce que ni le schéma ni `ProductLib::create()` ne poseront : `organic` et
	 * `qualities` n'ont pas de défaut de colonne et ne veulent rien dire à qui ajoute une ligne de
	 * contrat. Le reste, la photo, la description, le stock, se règle ensuite sur la fiche du produit.
	 *
	 * Le taux de TVA part de celui de la structure, comme à la création d'un produit, et le panneau le
	 * demande à un assujetti : un produit sans taux ne se vend pas (`Product::acceptVatRate()`). Sans
	 * taux par défaut, il part « À paramétrer », que la liste du panneau ne propose pas : le champ,
	 * obligatoire, reste vide jusqu'au choix d'un taux.
	 *
	 * ⚠️ `private` et `pro` ont bien un défaut de colonne, et il ne suffit pas : il ne s'applique
	 * qu'à l'insertion, alors que l'étape `privatePrice.channel` les lit sur l'élément **pendant**
	 * le `build()`. Le panneau ne demande qu'un prix, et ce prix est celui d'un contrat AMAP, qui
	 * vend à des particuliers : ouvrir en plus le canal professionnel poserait au catalogue un
	 * produit sans prix professionnel.
	 */
	public static function getNewProduct(Contract $eContract): \product\Product {

		// Le taux par défaut se lit dans les réglages de vente du producteur, l'assujettissement dans ses réglages
		ProducerLib::memorizeConfiguration($eContract['producer']['producer']);
		ProducerLib::memorizeSellingConfiguration($eContract['producer']['producer']);

		return new \product\Product([
			'structure' => $eContract['producer']['producer'],
			// Le champ du nom le lit : vide, ou celui que la recherche de la marche passe au panneau.
			'name' => NULL,
			// `createFromNewProduct()` lit le profil avant `validate()` pour juger l'exemple de panier,
			// et `build()` ne pose pas une valeur qu'il refuse.
			'profile' => NULL,
			// Le champ du prix le lit comme celui du nom : vide, ou celui que la ligne de saisie de la marche
			// passe au panneau.
			'privatePrice' => NULL,
			'private' => TRUE,
			'pro' => FALSE,
			'vat' => \product\ProductLib::getDefaultVat($eContract['producer']['producer']) ?? \product\ProductSetting::VAT_UNKNOWN,
			'organic' => \product\Product::NO,
			'qualities' => new \Set()
		]);

	}

	/** Vrai quand une ligne du contrat porte déjà un produit de ce nom. */
	private static function hasProductNamed(Contract $eContract, string $name): bool {

		return \product\Product::model()
			->whereId('IN', ContractProduct::model()->select('product')->whereContract($eContract)->getSql())
			->whereName($name)
			->exists();

	}

	/**
	 * Refuse la ligne de trop, comptée sur ce que la table porte déjà.
	 *
	 * Le panneau d'ajout n'ajoute qu'une ligne et ne voit pas les autres, d'où cette lecture en base
	 * là où `synchronize()` compte ce qu'il a reçu. La raison du plafond est sur
	 * `ContractProduct::LIMIT`.
	 */
	private static function checkLimit(Contract $eContract): void {

		if(ContractProduct::model()->whereContract($eContract)->count() >= ContractProduct::LIMIT) {
			ContractProduct::fail('tooMany', ['limit' => ContractProduct::LIMIT]);
		}

	}

	/**
	 * R-13 et B-10 : une formule qu'un engagement désigne ne se retire plus du contrat.
	 * `amapSubscription.product` n'est pas nullable et aucune ligne ne relie la souscription à la
	 * ligne de contrat : la retirer laisserait l'engagement signé sur une formule que le contrat ne
	 * porte plus, sans que rien ne le signale.
	 *
	 * ⚠️ Le refus est ici et non dans `ProductLib::delete()`, qui garde déjà le produit vivant tant
	 * qu'une ligne le désigne. Les deux chemins qui retirent une ligne d'un contrat le traversent :
	 * `delete()`, depuis la roue d'une ligne, et `synchronize()`, depuis la marche 3 du tunnel.
	 * `ContractLib::delete()` ne s'ouvre qu'au brouillon, où l'étape `contract.subscribable` n'a
	 * laissé souscrire personne.
	 *
	 * `$contractProductsRemoved` est indexé par identifiant de produit. Les noms et non le seul
	 * compte : le refus porte la liste entière, et le producteur qui en a retiré trois ne saurait pas
	 * lesquelles remettre. Ils sont là sans requête, `ContractProduct::getSelection()` chargeant
	 * `product.name`.
	 */
	private static function checkEngaged(Contract $eContract, array $contractProductsRemoved): void {

		$eContract->expects(['productsEngaged']);

		$productsEngaged = array_intersect(
			array_keys($contractProductsRemoved),
			$eContract['productsEngaged']
		);

		if($productsEngaged === []) {
			return;
		}

		$productNames = [];

		foreach($productsEngaged as $productId) {
			$productNames[] = $contractProductsRemoved[$productId]['product']['name'];
		}

		ContractProduct::fail('engaged', ['names' => $productNames]);

	}

	/**
	 * Le retrait d'une ligne depuis sa roue, sur l'onglet Produits.
	 *
	 * Le `validate()` arrête avant l'écriture : `ModulePage::doDelete()` n'en relit le `FailWatch`
	 * qu'après l'appel, quand la ligne serait déjà partie.
	 *
	 * L'appelant pose `fillEngaged()` sur le contrat de la ligne : la lecture sert à d'autres que
	 * cette méthode, le panneau de la ligne pour la roue, toutes les lignes d'un même contrat pour
	 * `ContractLib::delete()`, et la refaire ici la doublerait.
	 */
	public static function delete(ContractProduct $e): void {

		$e->expects(['contract' => ['status', 'productsEngaged'], 'product' => ['name']]);

		$fw = new \FailWatch();

		self::checkEngaged($e['contract'], [$e['product']['id'] => $e]);

		if($e['contract']->acceptProductsLeft(ContractProduct::model()->whereContract($e['contract'])->count() - 1) === FALSE) {
			ContractProduct::fail('empty');
		}

		$fw->validate();

		ContractProduct::model()->beginTransaction();

			DistributionContentLib::deleteByContractProduct($e);

			parent::delete($e);

		ContractProduct::model()->commit();

	}

	/**
	 * Aligne les lignes du contrat sur ce que la marche 3 du tunnel a posté : ajout, correction et
	 * retrait, dans une seule transaction.
	 *
	 * Le plafond se juge ici, sur la liste entière et avant toute écriture ; sa raison est sur
	 * `ContractProduct::LIMIT`.
	 *
	 * ⚠️ Une ligne entièrement vide est un emplacement que le formulaire propose et que le producteur
	 * n'a pas rempli : `build()` la refuserait sur `product`, alors qu'elle ne demande rien.
	 *
	 * ⚠️ Un refus laisse la liste incomplète, et c'est le `FailWatch` qui arrête avant toute
	 * écriture : une liste vide est un choix légitime, une liste amputée par un refus ne l'est pas.
	 *
	 * ⚠️ Un seul refus échappe à cette règle et ne peut pas y rentrer : la course de deux onglets,
	 * que `create()` n'apprend que de l'unique, au milieu de la transaction. Le `validate()` posé
	 * après le `commit()` est là pour lui. Sans lui, le fail resterait sur la pile, que rien ne relit
	 * en fin de requête, et l'écran annoncerait un enregistrement réussi sur une liste qui ne l'est
	 * pas. Avec lui, l'envoi reste écrit et le refus s'affiche par-dessus : les quantités et les
	 * retraits du même geste sont valides, et les jeter pour une ligne née chez le
	 * voisin coûterait plus que de la signaler.
	 */
	public static function synchronize(Contract $eContract, array $input): void {

		$eContract->expects(['id', 'status', 'profile', 'producer' => ['producer']]);

		$fw = new \FailWatch();

		$productsInput = $input['product'] ?? [];

		// ⚠️ `$input` est le POST brut : `product` y est le tableau des rangs, ou absent quand la table
		// n'en porte plus aucun. Une chaîne est un POST forgé, et les deux issues sans ce refus sont
		// mauvaises : `(array)` en faisait un rang `0` dont la lecture rendait un offset de chaîne,
		// c'est-à-dire le premier chiffre de l'identifiant, sans un mot ; et la prendre pour une liste
		// vide serait pire, la méthode effaçant alors toutes les lignes du contrat.
		if(is_array($productsInput) === FALSE) {

			// Le nom n'a pas de point, et c'est ce qui le range dans le bandeau global : ce refus ne
			// vise aucun rang et aucun champ, c'est la table entière qui n'a pas été postée comme une
			// table. Réemployer `product.check` aurait posé sur un rang le refus d'une liste qui n'a pas
			// de rang. Même régime que `tooMany`, qui juge lui aussi la liste et non une ligne.
			ContractProduct::fail('malformed');

			$fw->validate();

		}

		$indexes = array_keys($productsInput);

		$productsPosted = [];

		foreach($indexes as $index) {

			$productPosted = $input['product'][$index];

			// ⚠️ Un tableau posté à la place d'un identifiant entre dans la liste sans être casté, et
			// c'est le cast du cadriciel qui le refuse au build, sous `product.check`.
			// L'écarter d'ici ferait disparaître la ligne sans que rien ne la refuse, et le caster
			// poserait un identifiant fantôme : `(int)['x']` rend 1 sans un mot, que l'étape
			// `duplicate` compterait ensuite comme un produit posté.
			if(is_scalar($productPosted) === FALSE) {
				$productsPosted[$index] = NULL;
				continue;
			}

			if($productPosted === '') {
				continue;
			}

			$productsPosted[$index] = (int)$productPosted;

		}

		if(count($productsPosted) > ContractProduct::LIMIT) {
			ContractProduct::fail('tooMany', ['limit' => ContractProduct::LIMIT]);
		}

		if($eContract->acceptProductsLeft(count($productsPosted)) === FALSE) {
			ContractProduct::fail('empty');
		}

		$fw->validate();

		$contractProductShared = [
			'contract' => $eContract,
			'cProductSellable' => self::getSellableProductsByContract($eContract),
			'ccOfferAvailable' => self::getOffersByContract($eContract),
			'productsPosted' => $productsPosted
		];

		$cContractProductPosted = new \Collection();

		foreach(array_keys($productsPosted) as $index) {

			$eContractProduct = new ContractProduct($contractProductShared);
			$eContractProduct->buildIndex(self::getPropertiesCreateByContract($eContract), $input, $index);

			$cContractProductPosted[] = $eContractProduct;

		}

		$fw->validate();

		$contractProductsExisting = [];

		foreach(self::getByContract($eContract) as $eContractProductExisting) {
			$contractProductsExisting[$eContractProductExisting['product']['id']] = $eContractProductExisting;
		}

		$productsKept = [];

		foreach($cContractProductPosted as $eContractProduct) {
			$productsKept[] = $eContractProduct['product']['id'];
		}

		// Le refus est **avant** la transaction : un `FailAction` levé sous une transaction ouverte
		// laisse le compteur à 1, et le COMMIT ne part jamais.
		$contractProductsRemoved = array_diff_key($contractProductsExisting, array_flip($productsKept));

		self::fillEngaged($eContract);

		self::checkEngaged($eContract, $contractProductsRemoved);

		$fw->validate();

		$properties = self::getPropertiesUpdateByContract($eContract);

		ContractProduct::model()->beginTransaction();

			foreach($cContractProductPosted as $eContractProduct) {

				$productId = $eContractProduct['product']['id'];

				if(array_key_exists($productId, $contractProductsExisting) === FALSE) {
					self::create($eContractProduct);
					continue;
				}

				$eContractProductExisting = $contractProductsExisting[$productId];

				foreach($properties as $property) {
					$eContractProductExisting[$property] = $eContractProduct[$property];
				}

				self::update($eContractProductExisting, $properties);

			}

			// `parent::delete()` et non `self::delete()` : le refus des formules engagées vient d'être
			// jugé sur la liste entière, et le rejouer ligne par ligne relirait les engagements sous la
			// transaction, là où un refus ne doit plus pouvoir tomber.
			foreach($contractProductsRemoved as $eContractProductRemoved) {
				DistributionContentLib::deleteByContractProduct($eContractProductRemoved);
				parent::delete($eContractProductRemoved);
			}

		ContractProduct::model()->commit();

		$fw->validate();

	}

}
?>
