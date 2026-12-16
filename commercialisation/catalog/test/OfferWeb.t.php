<?php
namespace catalog;

/**
 * Photographie du comportement actuel des catalogues, des offres et des groupes
 * de produits, tels que les pages commercialisation/catalog/page/catalog.p.php,
 * offer.p.php et relation.p.php les manipulent.
 *
 * Écrit sur l'existant avant le chantier variantes-de-produits, à rejouer avant
 * chaque lot. Les groupes
 * de produits disparaissent au lot L4 : leurs cas sont réunis dans testGroups(),
 * à retirer d'un bloc.
 *
 * Décor : deux produits vendus aux particuliers, sans catégorie (2,70 € et 4,00 €), un client
 * particulier et un groupe de clients, posés dans la transaction par `CatalogFixtureTest`.
 *
 * Isolation : une transaction par méthode, annulée en tearDown(). CatalogLib::update()
 * appelle rollBack() sur un nom déjà pris (Catalog.l.php:34) : ce cas est seul
 * dans sa méthode, en dernier geste.
 *
 * Lancement : dev/test package=product file=OfferWeb
 */
class OfferWebTest extends CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new OfferModel();
	}

	/** Rejoue catalog.p.php doCreate. */
	private function createCatalog(string $name, string $type = Catalog::PRIVATE, string $availability = Catalog::CUSTOM): array {

		$eCatalog = new Catalog(['structure' => $this->eStructure]);

		$fw = new \FailWatch();
		$eCatalog->build(CatalogLib::getPropertiesCreate(), ['name' => $name, 'type' => $type, 'availability' => $availability], new \PropertyList('create'));

		if($fw->ok()) {
			CatalogLib::create($eCatalog);
			$this->purgeCatalogCache();
		}

		return [$eCatalog, $fw];

	}

	/** Rejoue offer.p.php doCreateCollection sur un catalogue. */
	private function createOffers(Catalog $eCatalog, array $products, array $input = []): \FailWatch {

		$fw = new \FailWatch();

		$cProduct = \product\ProductLib::getForType($this->eStructure, $eCatalog['type']);
		$cOffer = OfferLib::prepareCollection($eCatalog, $cProduct, $products, $input);

		if($fw->ok()) {
			OfferLib::createCollection($eCatalog, $cOffer);
		}

		return $fw;

	}

	/**
	 * Offer::getSelection() résout le catalogue par CatalogLib::ask(), mémoïsé par
	 * structure (CatalogCrud::$cache) : un catalogue créé après la première lecture
	 * y est invisible tant que le cache n'est pas vidé, ce qu'une requête web n'a
	 * jamais à faire (le catalogue existe avant la page qui le lit).
	 */
	private function purgeCatalogCache(): void {

		$reflection = new \ReflectionProperty(CatalogCrud::class, 'cache');
		$reflection->setValue(NULL, []);

	}

	private function getOffer(Catalog $eCatalog, int $product): Offer {

		return Offer::model()
			->select(Offer::getSelection())
			->whereCatalog($eCatalog)
			->whereProduct($product)
			->get();

	}

	/** Rejoue doUpdate / doUpdateProperties / doQuick d'offer.p.php. */
	private function updateOffer(Offer $eOffer, array $properties, array $input): \FailWatch {

		$fw = new \FailWatch();

		$l = new \PropertyList('update');
		$eOffer->build($properties, $input, $l);

		if($fw->ok()) {
			OfferLib::update($eOffer, $l->getBuilt());
		}

		return $fw;

	}

	private function reloadCatalog(Catalog $eCatalog): Catalog {
		return CatalogLib::getById($eCatalog['id']);
	}

	public function testCatalogCreateAndUpdate(): void {

		[$eCatalog, $fw] = $this->createCatalog('Catalogue web');

		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		$eCatalogSaved = $this->reloadCatalog($eCatalog);

		$this->assertEquals('Catalogue web', $eCatalogSaved['name']);
		$this->assertEquals(Catalog::ACTIVE, $eCatalogSaved['status']);
		$this->assertEquals(Catalog::CUSTOM, $eCatalogSaved['availability']);
		$this->assertEquals(0, $eCatalogSaved['offers']);
		$this->assertTrue($eCatalogSaved->acceptDuplicate());

		$this->assertTrue(in_array(CatalogLib::getDefaultAvailability($this->eStructure), [Catalog::CUSTOM, Catalog::STOCK]));

		// Nom unique par structure à la création
		[, $fw] = $this->createCatalog('Catalogue web');
		$this->assertTrue($fw->has('Catalog::name.duplicate'), json_encode($fw->get()));

		// Modification : nom, commentaire, disponibilité
		$fw = new \FailWatch();
		$eCatalogSaved->build(CatalogLib::getPropertiesUpdate(), ['name' => 'Catalogue web 2', 'comment' => 'Un commentaire', 'availability' => Catalog::STOCK], new \PropertyList('update'));
		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		CatalogLib::update($eCatalogSaved, CatalogLib::getPropertiesUpdate());

		$eCatalogSaved = $this->reloadCatalog($eCatalog);
		$this->assertEquals('Catalogue web 2', $eCatalogSaved['name']);
		$this->assertEquals('Un commentaire', $eCatalogSaved['comment']);
		$this->assertEquals(Catalog::STOCK, $eCatalogSaved['availability']);

		$this->assertTrue(CatalogLib::getByStructure($this->eStructure, Catalog::PRIVATE)->offsetExists($eCatalog['id']));
		$this->assertFalse(CatalogLib::getByStructure($this->eStructure, Catalog::PRO)->offsetExists($eCatalog['id']));

	}

	/** Ajout d'offres : sélection multiple, prix source produit ou offre, exclusion des produits déjà présents, unicité. */
	public function testCreateCollectionAndExcludeExisting(): void {

		[$eCatalog] = $this->createCatalog('Catalogue offres');

		// Les deux produits existent avant la lecture qui les liste.
		$this->getProductOther();

		$cProduct = \product\ProductLib::getForType($this->eStructure, Catalog::PRIVATE);
		$this->assertTrue($cProduct->offsetExists($this->getProduct()['id']));
		OfferLib::excludeExisting($eCatalog, $cProduct);
		$this->assertTrue($cProduct->offsetExists($this->getProduct()['id']), 'catalogue vide : rien à exclure');

		$fw = $this->createOffers($eCatalog, [0 => $this->getProduct()['id'], 1 => $this->getProductOther()['id']], [
			'available' => [0 => '', 1 => 12],
			'price' => [0 => 2.7, 1 => 5.0],
			'priceDiscount' => [0 => '', 1 => 4.5],
		]);

		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		$this->assertEquals(2, OfferLib::countByCatalog($eCatalog));
		$this->assertEquals(2, $this->reloadCatalog($eCatalog)['offers']);

		$eOffer1 = $this->getOffer($eCatalog, $this->getProduct()['id']);
		$eOffer2 = $this->getOffer($eCatalog, $this->getProductOther()['id']);

		// Le prix posté est celui du produit : la source reste le produit
		$this->assertEquals(Offer::PRODUCT, $eOffer1['priceSource']);
		$this->assertEquals(2.7, $eOffer1['price']);
		$this->assertEquals(NULL, $eOffer1['available']);
		$this->assertEquals(Offer::PRIVATE, $eOffer1['type']);

		// Le prix posté diffère : l'offre porte son prix, remisé
		$this->assertEquals(Offer::OFFER, $eOffer2['priceSource']);
		$this->assertEquals(4.5, $eOffer2['price']);
		$this->assertEquals(5.0, $eOffer2['priceInitial']);
		$this->assertEquals(12.0, $eOffer2['available']);

		$cProduct = \product\ProductLib::getForType($this->eStructure, Catalog::PRIVATE);
		OfferLib::excludeExisting($eCatalog, $cProduct);
		$this->assertFalse($cProduct->offsetExists($this->getProduct()['id']));
		$this->assertFalse($cProduct->offsetExists($this->getProductOther()['id']));

		// UNIQUE (catalog, product) : un second ajout du même produit est ignoré (add-ignore)
		$fw = $this->createOffers($eCatalog, [0 => $this->getProduct()['id']], ['available' => [0 => ''], 'price' => [0 => 2.7], 'priceDiscount' => [0 => '']]);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertEquals(2, OfferLib::countByCatalog($eCatalog));

		// Aucun produit valide : Offer::empty
		$fw = $this->createOffers($eCatalog, [0 => 999999999], ['available' => [0 => ''], 'price' => [0 => 1], 'priceDiscount' => [0 => '']]);
		$this->assertTrue($fw->has('Offer::empty'), json_encode($fw->get()));

		// Un produit non vendu aux particuliers n'est pas proposé pour un catalogue particulier
		$eProductProOnly = $this->createProduct('Poireau réservé aux professionnels', ['private' => FALSE, 'privatePrice' => NULL]);
		$this->assertTrue(\product\ProductLib::getForType($this->eStructure, Catalog::PRO)->offsetExists($eProductProOnly['id']), 'le produit est proposé aux professionnels');
		$this->assertFalse(\product\ProductLib::getForType($this->eStructure, Catalog::PRIVATE)->offsetExists($eProductProOnly['id']));

	}

	/** Modification d'une offre : promotion, limites, clients, période, prix et remise. */
	public function testOfferUpdate(): void {

		[$eCatalog] = $this->createCatalog('Catalogue modification');
		$this->createOffers($eCatalog, [0 => $this->getProduct()['id']], ['available' => [0 => ''], 'price' => [0 => 3.0], 'priceDiscount' => [0 => '']]);

		$eOffer = $this->getOffer($eCatalog, $this->getProduct()['id']);
		$this->assertEquals(Offer::OFFER, $eOffer['priceSource']);

		$properties = OfferLib::getPropertiesUpdate()($eOffer);

		$this->assertEquals(['promotion', 'promotionCustom', 'limitMin', 'limitMax', 'limitGroups', 'excludeGroups', 'limitCustomers', 'excludeCustomers', 'limitShops', 'excludeShops', 'priceInput', 'price', 'priceDiscount', 'priceSteps', 'limitStartAt', 'limitEndAt'], $properties);

		$input = [
			'promotion' => Offer::CUSTOM, 'promotionCustom' => 'Fin de saison',
			'limitMin' => 1, 'limitMax' => 5,
			'limitGroups' => [], 'excludeGroups' => [], 'limitCustomers' => [$this->getCustomer()['id']], 'excludeCustomers' => [],
			'price' => 3.5, 'priceDiscount' => 3.0,
			'limitStartAt' => '2026-09-01', 'limitEndAt' => '2026-09-30'
		];

		$fw = $this->updateOffer($eOffer, $properties, $input);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		$eOfferSaved = OfferLib::getById($eOffer['id']);

		$this->assertEquals(Offer::CUSTOM, $eOfferSaved['promotion']);
		$this->assertEquals('Fin de saison', $eOfferSaved['promotionCustom']);
		$this->assertEquals(1.0, $eOfferSaved['limitMin']);
		$this->assertEquals(5.0, $eOfferSaved['limitMax']);
		$this->assertEquals([$this->getCustomer()['id']], $eOfferSaved['limitCustomers']);
		$this->assertEquals(3.0, $eOfferSaved['price']);
		$this->assertEquals(3.5, $eOfferSaved['priceInitial']);
		$this->assertEquals('2026-09-01', $eOfferSaved['limitStartAt']);
		$this->assertEquals('2026-09-30', $eOfferSaved['limitEndAt']);

		// Une promotion sans libellé personnalisé retombe à NULL
		$fw = $this->updateOffer($eOfferSaved, $properties, ['promotion' => Offer::WEEK, 'promotionCustom' => 'Ignoré'] + $input);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertEquals(NULL, OfferLib::getById($eOffer['id'])['promotionCustom']);

		// Les refus : max < min, fin avant début, promotion personnalisée sans texte, remise ≥ prix, clients limités et exclus à la fois
		$fw = $this->updateOffer($eOfferSaved, $properties, ['limitMin' => 5, 'limitMax' => 2] + $input);
		$this->assertTrue($fw->has('Offer::limitMax.consistency'), json_encode($fw->get()));

		$fw = $this->updateOffer($eOfferSaved, $properties, ['limitStartAt' => '2026-09-30', 'limitEndAt' => '2026-09-01'] + $input);
		$this->assertTrue($fw->has('Offer::limitEndAt.consistency'), json_encode($fw->get()));

		$fw = $this->updateOffer($eOfferSaved, $properties, ['promotion' => Offer::CUSTOM, 'promotionCustom' => ''] + $input);
		$this->assertTrue($fw->has('Offer::promotionCustom.custom'), json_encode($fw->get()));

		$fw = $this->updateOffer($eOfferSaved, $properties, ['price' => 3.0, 'priceDiscount' => 3.0] + $input);
		$this->assertTrue($fw->has('Offer::priceDiscount.value'), json_encode($fw->get()));

		$fw = $this->updateOffer($eOfferSaved, $properties, ['limitCustomers' => [$this->getCustomer()['id']], 'excludeGroups' => [$this->getCustomerGroup()['id']]] + $input);
		$this->assertTrue($fw->has('Offer::excludeCustomers.consistency'), json_encode($fw->get()));

		// Un client d'une autre structure est écarté silencieusement
		$fw = $this->updateOffer($eOfferSaved, $properties, ['limitCustomers' => [999999999]] + $input);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertEquals([], OfferLib::getById($eOffer['id'])['limitCustomers']);

	}

	/** Statut (doUpdateStatus), disponibilité et remise rapides (quick), source de prix (doUpdatePriceSource). */
	public function testOfferStatusQuickAndPriceSource(): void {

		[$eCatalog] = $this->createCatalog('Catalogue statut');
		$this->createOffers($eCatalog, [0 => $this->getProduct()['id'], 1 => $this->getProductOther()['id']], ['available' => [0 => '', 1 => ''], 'price' => [0 => 2.7, 1 => 6.0], 'priceDiscount' => [0 => '', 1 => '']]);

		$eOffer = $this->getOffer($eCatalog, $this->getProduct()['id']);

		$fw = $this->updateOffer($eOffer, ['status'], ['status' => Offer::INACTIVE]);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		$this->assertEquals([$this->getProductOther()['id']], array_values(OfferLib::getByCatalog($eCatalog)->getColumnCollection('product')->getIds()));
		$this->assertEquals(2, OfferLib::getByCatalog($eCatalog, onlyActive: FALSE)->count());
		$this->assertEquals(2, $this->reloadCatalog($eCatalog)['offers'], 'le compteur du catalogue compte aussi les offres inactives');

		// Quick : disponibilité
		$eOffer->setQuick(TRUE);
		$fw = $this->updateOffer($eOffer, ['available'], ['available' => 8, 'property' => 'available']);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertEquals(8.0, OfferLib::getById($eOffer['id'])['available']);
		$this->assertEquals(8.0, OfferLib::getById($eOffer['id'])->getAvailable());

		// Source de prix : offre → produit copie le prix du produit ; produit → offre le laisse
		$eOffer2 = $this->getOffer($eCatalog, $this->getProductOther()['id']);
		$this->assertEquals(Offer::OFFER, $eOffer2['priceSource']);
		// Typée `: bool` depuis le 2026-09-08 : sous `: string`, son FALSE arrivait à
		// Element::validate() converti en '', que le cadriciel ne refuse pas.
		$this->assertEquals(TRUE, $eOffer2->acceptUpdatePriceSource());

		// Une offre posée sur une livraison hors catalogue porte la même source de prix et reçoit le
		// même cadenas : la garde ne regarde pas le catalogue (refusée à tort du 08/09 au 11/09/2026).
		$eOfferDate = clone $eOffer2;
		$eOfferDate['catalog'] = new Catalog();
		$this->assertTrue($eOfferDate->acceptUpdatePriceSource(), 'une offre de livraison hors catalogue bascule sa source de prix');

		$fw = $this->updateOffer($eOffer2, ['priceSource'], ['priceSource' => Offer::PRODUCT]);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		$eOffer2 = OfferLib::getById($eOffer2['id']);
		$this->assertEquals(Offer::PRODUCT, $eOffer2['priceSource']);
		$this->assertEquals($this->getProductOther()['privatePrice'], $eOffer2['price']);

		// Tant que la source est le produit, le prix n'est pas dans les propriétés modifiables
		$this->assertFalse(in_array('price', OfferLib::getPropertiesUpdate()($eOffer2)));

		$fw = $this->updateOffer($eOffer2, ['priceSource'], ['priceSource' => Offer::OFFER]);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertEquals(Offer::OFFER, OfferLib::getById($eOffer2['id'])['priceSource']);

		// Quick : remise sur une offre qui porte son prix (priceDiscount en quick agit sur price, priceInitial reste)
		$eOffer2 = OfferLib::getById($eOffer2['id']);
		$eOffer2['priceInitial'] = $eOffer2['price'];
		OfferLib::update($eOffer2, ['priceInitial']);
		$eOffer2 = OfferLib::getById($eOffer2['id']);
		$eOffer2['priceDiscount'] = $eOffer2['price'];

		$fw = $this->updateOffer($eOffer2, ['priceDiscount'], ['priceDiscount' => 3.0, 'property' => 'priceDiscount']);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$eOffer2 = OfferLib::getById($eOffer2['id']);
		$this->assertEquals(3.0, $eOffer2['price']);
		$this->assertEquals(4.0, $eOffer2['priceInitial']);

		// Synchronisation des prix du catalogue : toutes les offres repassent sur le produit
		CatalogLib::synchronizePrices($eCatalog);
		$this->assertEquals([Offer::PRODUCT, Offer::PRODUCT], array_values(OfferLib::getByCatalog($eCatalog, onlyActive: FALSE)->getColumn('priceSource')));

	}

	public function testOfferDeleteRecalculatesCatalog(): void {

		[$eCatalog] = $this->createCatalog('Catalogue suppression');
		$this->createOffers($eCatalog, [0 => $this->getProduct()['id'], 1 => $this->getProductOther()['id']], ['available' => [0 => '', 1 => ''], 'price' => [0 => 2.7, 1 => 4.0], 'priceDiscount' => [0 => '', 1 => '']]);

		OfferLib::delete($this->getOffer($eCatalog, $this->getProduct()['id']));

		$this->assertEquals(1, $this->reloadCatalog($eCatalog)['offers']);
		$this->assertTrue($this->getOffer($eCatalog, $this->getProduct()['id'])->empty());

		OfferLib::deleteCollection(OfferLib::getByCatalog($eCatalog));
		$this->assertEquals(0, $this->reloadCatalog($eCatalog)['offers']);

	}

	/** Duplication d'un catalogue : les offres sont recopiées sur le nouveau, l'original est intact. */
	public function testCatalogDuplicate(): void {

		[$eCatalog] = $this->createCatalog('Catalogue source');
		$this->createOffers($eCatalog, [0 => $this->getProduct()['id'], 1 => $this->getProductOther()['id']], ['available' => [0 => 3, 1 => ''], 'price' => [0 => 2.7, 1 => 6.0], 'priceDiscount' => [0 => '', 1 => '']]);

		$fw = new \FailWatch();
		$eCatalogNew = CatalogLib::buildDuplicate($this->reloadCatalog($eCatalog), ['name' => 'Catalogue copie']);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		CatalogLib::duplicate($eCatalogNew);

		$eCatalogNewSaved = $this->reloadCatalog($eCatalogNew);

		$this->assertEquals('Catalogue copie', $eCatalogNewSaved['name']);
		$this->assertEquals(Catalog::PRIVATE, $eCatalogNewSaved['type']);
		$this->assertEquals(2, $eCatalogNewSaved['offers']);
		$this->assertEquals(2, $this->reloadCatalog($eCatalog)['offers']);

		$eOfferCopy = $this->getOffer($eCatalogNew, $this->getProductOther()['id']);
		$this->assertEquals(6.0, $eOfferCopy['price']);
		$this->assertEquals(Offer::OFFER, $eOfferCopy['priceSource']);
		$this->assertEquals(3.0, $this->getOffer($eCatalogNew, $this->getProduct()['id'])['available']);

		// Un nom déjà pris est refusé à la duplication
		$fw = new \FailWatch();
		$eCatalogAgain = CatalogLib::buildDuplicate($this->reloadCatalog($eCatalog), ['name' => 'Catalogue copie']);
		CatalogLib::duplicate($eCatalogAgain);
		$this->assertTrue($fw->has('Catalog::name.duplicate'), json_encode($fw->get()));

	}

	/** Suppression : vraie suppression sans offre, bascule DELETED avec un nom libéré sinon. */
	public function testCatalogDelete(): void {

		[$eCatalogEmpty] = $this->createCatalog('Catalogue vide');
		CatalogLib::delete($eCatalogEmpty);
		$this->assertTrue(CatalogLib::getById($eCatalogEmpty['id'])->empty());

		[$eCatalog] = $this->createCatalog('Catalogue rempli');
		$this->createOffers($eCatalog, [0 => $this->getProduct()['id']], ['available' => [0 => ''], 'price' => [0 => 2.7], 'priceDiscount' => [0 => '']]);

		CatalogLib::delete($this->reloadCatalog($eCatalog));

		$eCatalogSaved = $this->reloadCatalog($eCatalog);
		$this->assertEquals(Catalog::DELETED, $eCatalogSaved['status']);
		$this->assertEquals(NULL, $eCatalogSaved['name']);
		$this->assertEquals(1, OfferLib::countByCatalog($eCatalog), 'les offres du catalogue supprimé restent en base');
		$this->assertFalse(CatalogLib::getByStructure($this->eStructure)->offsetExists($eCatalog['id']));

		// Le nom est libéré
		[, $fw] = $this->createCatalog('Catalogue rempli');
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

	}

	/**
	 * Le lot L4, repris après recette : une pile s'ouvre à l'arrivée si et seulement si elle porte un
	 * réglage.
	 *
	 * Les résumés en en-tête ont été retirés le 2026-09-07 : la pile ouverte montrait déjà dessous ce
	 * qu'ils répétaient. Reste ce qui décide de l'ouverture, et c'est cela qu'on éprouve, chaque
	 * champ un par un — un prédicat qui oublierait une colonne laisserait la pile fermée sur un
	 * réglage posé, sans que rien ne le signale.
	 *
	 * Les boutiques et les clients ont depuis leur pile chacun (demande du 2026-09-07 au
	 * soir), donc leur prédicat chacun : chaque champ est éprouvé dans les deux sens, celui qui doit
	 * ouvrir sa pile et celui qui ne doit pas ouvrir l'autre.
	 */
	public function testPanelStacksOpenOnWhatIsSet(): void {

		[$eCatalog] = $this->createCatalog('Catalogue piles');
		$this->createOffers($eCatalog, [0 => $this->getProduct()['id']], ['available' => [0 => ''], 'price' => [0 => 2.7], 'priceDiscount' => [0 => '']]);

		$eOffer = $this->getOffer($eCatalog, $this->getProduct()['id']);

		$this->assertFalse(OfferUi::hasOrderLimits($eOffer), 'une offre neuve ne limite rien');
		$this->assertFalse(OfferUi::hasShopRestrictions($eOffer), 'et ne restreint aucune boutique');
		$this->assertFalse(OfferUi::hasCustomerRestrictions($eOffer), 'ni personne');

		$limits = [
			'limitStartAt' => '2026-06-01',
			'limitEndAt' => '2026-09-30',
			'limitMin' => 1.0,
			'limitMax' => 12.0
		];

		foreach($limits as $property => $value) {

			$this->assertTrue(
				OfferUi::hasOrderLimits($eOffer->merge([$property => $value])),
				$property.' seul doit ouvrir la pile des limitations'
			);

			$eOffer->merge([$property => NULL]);

		}

		$this->assertFalse(OfferUi::hasOrderLimits($eOffer), 'et tout retiré, elle se referme');

		// Les deux piles se replient séparément : chaque prédicat ne lit que les champs de la sienne,
		// et une restriction posée sur l'une ne doit pas ouvrir l'autre.
		$shops = ['limitShops' => [1, 2], 'excludeShops' => [3]];
		$customers = ['limitCustomers' => [$this->getCustomer()['id']], 'excludeCustomers' => [$this->getCustomer()['id']], 'limitGroups' => [1], 'excludeGroups' => [1]];

		foreach($shops as $property => $value) {

			$eOffer->merge([$property => $value]);

			$this->assertTrue(OfferUi::hasShopRestrictions($eOffer), $property.' seul doit ouvrir la pile des boutiques');
			$this->assertFalse(OfferUi::hasCustomerRestrictions($eOffer), $property.' ne doit pas ouvrir celle des clients');

			$eOffer->merge([$property => []]);

		}

		foreach($customers as $property => $value) {

			$eOffer->merge([$property => $value]);

			$this->assertTrue(OfferUi::hasCustomerRestrictions($eOffer), $property.' seul doit ouvrir la pile des clients');
			$this->assertFalse(OfferUi::hasShopRestrictions($eOffer), $property.' ne doit pas ouvrir celle des boutiques');

			$eOffer->merge([$property => []]);

		}

		$this->assertFalse(OfferUi::hasShopRestrictions($eOffer), 'et tout retiré, les deux se referment');
		$this->assertFalse(OfferUi::hasCustomerRestrictions($eOffer));

	}

	/** /api/catalog/offers : une ligne par offre active. */
	public function testGetForApi(): void {

		[$eCatalog] = $this->createCatalog('Catalogue api');
		$this->createOffers($eCatalog, [0 => $this->getProduct()['id'], 1 => $this->getProductOther()['id']], ['available' => [0 => '', 1 => ''], 'price' => [0 => 2.7, 1 => 5.0], 'priceDiscount' => [0 => '', 1 => 4.5]]);

		$offers = OfferLib::getForApi(new \Collection([$eCatalog]));

		$this->assertEquals(2, count($offers));
		$this->assertEquals(['catalog' => $eCatalog['id'], 'product' => $this->getProduct()['id'], 'price' => 2.7, 'priceInitial' => NULL, 'priceSteps' => []], $offers[0]);
		$this->assertEquals(['catalog' => $eCatalog['id'], 'product' => $this->getProductOther()['id'], 'price' => 4.5, 'priceInitial' => 5.0, 'priceSteps' => []], $offers[1]);

	}

	/**
	 * L'ajout de produits à une vente ne propose plus ceux qu'elle porte déjà, qu'ils y soient posés en propre ou
	 * qu'ils viennent d'un catalogue qu'elle lit. La lecture filtrait jusqu'au 2026-12-07 sur `parent IS NULL`, que
	 * la colonne, non nullable, ne remplit jamais : rien n'était écarté, et le formulaire reproposait tout.
	 */
	public function testExcludeExistingOnASale(): void {

		[$eCatalog] = $this->createCatalog('Catalogue vente');
		$this->createOffers($eCatalog, [0 => $this->getProduct()['id']], ['available' => [0 => ''], 'price' => [0 => 2.7], 'priceDiscount' => [0 => '']]);

		$eShop = $this->createShop('Boutique vente');

		$eDate = new \shop\Date([
			'shop' => $eShop,
			'type' => \shop\Date::PRIVATE,
			'structure' => $this->eStructure,
			'status' => \shop\Date::ACTIVE,
			'orderStartAt' => date('Y-m-d H:i:s', strtotime('-1 hour')),
			'orderEndAt' => date('Y-m-d H:i:s', strtotime('+2 day')),
			'deliveryDate' => date('Y-m-d', strtotime('+3 day')),
			'points' => [],
			'catalogs' => [$eCatalog['id']],
			'source' => 'date-catalog'
		]);

		// Sans build() : il jugerait les dates et les points saisis, que le test fixe à des valeurs valides
		\shop\DateLib::create($eDate);

		$eDate = \shop\DateLib::getById($eDate['id']);

		// Une offre posée sur la vente elle-même, à côté de celles que lui prête le catalogue
		$eOfferDate = new Offer([
			'structure' => $this->eStructure,
			'type' => Offer::PRIVATE,
			'date' => $eDate,
			'catalog' => new Catalog(),
			'product' => $this->getProductOther(),
			'price' => 4.0,
			'priceInitial' => NULL,
		]);

		// Sans build() : il jugerait le prix saisi, que le test fixe à une valeur valide
		OfferLib::create($eOfferDate);

		$eProductFree = $this->createProduct('Radis hors de la vente');

		$cProduct = \product\ProductLib::getForType($this->eStructure, Catalog::PRIVATE);
		$this->assertTrue($cProduct->offsetExists($this->getProduct()['id']), 'le contrôle sait trouver : le produit du catalogue est vendable');

		OfferLib::excludeExisting($eDate, $cProduct);

		$this->assertFalse($cProduct->offsetExists($this->getProduct()['id']), 'le produit que prête le catalogue n\'est plus proposé');
		$this->assertFalse($cProduct->offsetExists($this->getProductOther()['id']), 'ni celui que la vente porte en propre');
		$this->assertTrue($cProduct->offsetExists($eProductFree['id']), 'mais un produit absent de la vente l\'est toujours');

	}

	/** Liste des catalogues : le nombre d'offres par catalogue (OfferLib::countCatalogsByStructure()). */
	public function testCountCatalogsByStructure(): void {

		[$eCatalog] = $this->createCatalog('Catalogue compte');
		$this->createOffers($eCatalog, [0 => $this->getProduct()['id'], 1 => $this->getProductOther()['id']], ['available' => [0 => '', 1 => ''], 'price' => [0 => 2.7, 1 => 4.0], 'priceDiscount' => [0 => '', 1 => '']]);

		// Les formes que la boucle doit traverser sont posées ici : un catalogue de professionnels, un
		// catalogue supprimé qui garde ses offres, et une tête de famille, que l'activation des
		// variantes ajoute à chaque catalogue actif où le produit est offert, ici le catalogue compté
		// et celui des professionnels.
		[$eCatalogPro] = $this->createCatalog('Catalogue compte pro', Catalog::PRO);
		$this->createOffers($eCatalogPro, [0 => $this->getProductOther()['id']], ['available' => [0 => ''], 'price' => [0 => 2.5], 'priceDiscount' => [0 => '']]);

		[$eCatalogDeleted] = $this->createCatalog('Catalogue compte supprimé');
		$this->createOffers($eCatalogDeleted, [0 => $this->getProduct()['id'], 1 => $this->getProductOther()['id']], ['available' => [0 => '', 1 => ''], 'price' => [0 => 2.7, 1 => 4.0], 'priceDiscount' => [0 => '', 1 => '']]);
		CatalogLib::delete($this->reloadCatalog($eCatalogDeleted));

		$eProductPrincipal = \product\VariantLib::enable($this->getProductOther());
		$this->assertTrue($eProductPrincipal->notEmpty(), 'les variantes s\'activent sur le second produit du décor');

		$counts = OfferLib::countCatalogsByStructure($this->eStructure);

		$this->assertEquals(2, $counts[$eCatalog['id']], 'la tête de famille ne compte pas');
		$this->assertEquals(1, $counts[$eCatalogPro['id']], 'un catalogue de professionnels compte ses offres');
		$this->assertEquals(2, $counts[$eCatalogDeleted['id']], 'un catalogue supprimé compte encore ses offres');

		// Le compteur annonce ce qui se vend, pas les têtes de famille (2026-09-08). La référence
		// porte donc la même exclusion, et countByCatalog() dit la même chose catalogue par
		// catalogue — les deux compteurs de l'écran des catalogues ont divergé jusqu'à ce jour, 43
		// contre 38 sur le catalogue 1405.
		$difference = 0;

		foreach($counts as $catalog => $count) {

			$eCatalogCounted = new Catalog(['id' => $catalog]);

			$this->assertEquals(OfferLib::countByCatalog($eCatalogCounted), $count, 'catalogue '.$catalog);

			$difference += Offer::model()->whereStructure($this->eStructure)->whereCatalog($catalog)->count() - $count;

		}

		// Le contrôle sait trouver : les têtes de famille posées plus haut ne se vendent pas, et c'est
		// exactement ce que les deux compteurs écartent.
		$this->assertTrue($difference >= 2, 'le contrôle sait trouver : '.$difference.' lignes non vendables écartées');

		// Un catalogue vide n'y figure pas
		[$eCatalogEmpty] = $this->createCatalog('Catalogue compte vide');
		$this->assertFalse(array_key_exists($eCatalogEmpty['id'], OfferLib::countCatalogsByStructure($this->eStructure)));

	}

	/**
	 * Dernier geste : CatalogLib::update() sur un nom déjà pris appelle rollBack()
	 * (Catalog.l.php:34), ce qui annule aussi la transaction du test. Rien ne
	 * s'écrit après.
	 */
	public function testCatalogUpdateDuplicateNameIsRefused(): void {

		$this->createCatalog('Catalogue A');
		[$eCatalogB] = $this->createCatalog('Catalogue B');

		$fw = new \FailWatch();
		$eCatalogB->build(CatalogLib::getPropertiesUpdate(), ['name' => 'Catalogue A', 'comment' => '', 'availability' => Catalog::CUSTOM], new \PropertyList('update'));
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		CatalogLib::update($eCatalogB, CatalogLib::getPropertiesUpdate());

		$this->assertTrue($fw->has('Catalog::name.duplicate'), json_encode($fw->get()));

	}

	/**
	 * La phrase du prix dit la règle quand il est de base, et le lieu quand il est personnalisé.
	 *
	 * **Verrouillée, elle est la même partout, et c'est l'invariant qui compte.** Le prix de base
	 * d'un produit s'applique à ses catalogues comme à ses livraisons : en nommer un seul laisse
	 * conclure que l'autre aurait le sien. Une variante ajoutée par branche est exactement ce qui
	 * s'est produit le 07/09 et ce que ce test attrape (arbitrage du maquetteur).
	 *
	 * **Déverrouillée, la portée est locale**, donc la nommer apprend quelque chose : le contrôle
	 * exige alors le bon lieu, dans les deux sens.
	 *
	 * Une offre de livraison est le cas majoritaire, 179 581 contre 26 308 de catalogue au 07/09.
	 *
	 * Ce qui n'est plus exigé, et pourquoi : la phrase verrouillée devait employer « personnalisé »,
	 * le mot du geste que le cadenas exécute. Elle a été réécrite le 07/09 au soir en « Le prix de
	 * base du produit est utilisé. ». Le contrôle sur ce mot est tombé avec, l'invariance et le
	 * silence sur la portée restent.
	 */
	public function testPriceSourceWording(): void {

		[$eCatalog] = $this->createCatalog('Catalogue formulation');
		$this->createOffers($eCatalog, [0 => $this->getProduct()['id']], ['available' => [0 => ''], 'price' => [0 => 2.7], 'priceDiscount' => [0 => '']]);

		$eOfferCatalog = $this->getOffer($eCatalog, $this->getProduct()['id']);

		$eOfferDate = new \catalog\Offer([
			'catalog' => new \catalog\Catalog(),
			'priceSource' => \catalog\Offer::PRODUCT
		]);

		$eOfferCatalog['priceSource'] = \catalog\Offer::PRODUCT;
		$eOfferDate['priceSource'] = \catalog\Offer::PRODUCT;

		$locked = \catalog\OfferUi::getPriceSourceWording($eOfferCatalog);
		$lockedDate = \catalog\OfferUi::getPriceSourceWording($eOfferDate);

		$this->assertEquals($locked['info'], $lockedDate['info'], 'le prix de base dit la même chose partout, sans variante de portée');
		$this->assertFalse(str_contains($locked['info'], 'catalogue'), 'la phrase du prix de base ne nomme aucune portée');
		$this->assertFalse(str_contains($locked['info'], 'livraison'), 'la phrase du prix de base ne nomme aucune portée');

		$eOfferCatalog['priceSource'] = \catalog\Offer::OFFER;
		$eOfferDate['priceSource'] = \catalog\Offer::OFFER;

		$unlocked = \catalog\OfferUi::getPriceSourceWording($eOfferCatalog);
		$unlockedDate = \catalog\OfferUi::getPriceSourceWording($eOfferDate);

		$this->assertTrue(str_contains($unlocked['info'], 'catalogue'), 'un prix propre à un catalogue le nomme');
		$this->assertFalse(str_contains($unlocked['info'], 'livraison'), 'un prix propre à un catalogue ne parle pas de livraison');
		$this->assertTrue(str_contains($unlockedDate['info'], 'livraison'), 'un prix propre à une livraison la nomme');
		$this->assertFalse(str_contains($unlockedDate['info'], 'catalogue'), 'un prix propre à une livraison ne parle pas de catalogue');

		// Aucun des quatre textes ne dit « boutique » : l'offre est attachée à une livraison
		foreach([$locked, $lockedDate, $unlocked, $unlockedDate] as $wording) {
			$this->assertFalse(str_contains($wording['confirm'], 'boutique'), 'la confirmation nomme la livraison, pas la boutique');
		}

		// Le cadenas demande toujours l'autre source que celle qui s'applique
		$this->assertEquals(\catalog\Offer::OFFER, $locked['target']);
		$this->assertTrue($locked['locked']);
		$this->assertEquals(\catalog\Offer::PRODUCT, $unlocked['target']);
		$this->assertFalse($unlocked['locked']);

	}

}
?>
