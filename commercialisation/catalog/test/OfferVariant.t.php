<?php
namespace catalog;

/**
 * Les catalogues et les offres par variante, direction B du lot 4 : le contenant a une offre dans
 * le catalogue, elle n'est jamais vendue, et les offres des variantes s'y rattachent par une seule
 * colonne, `Offer.variantOf`.
 *
 * Chaque cas refait ce que la page fait, dans le même ordre que \ModulePage
 * (getPropertiesCreate() / getPropertiesUpdate() + build() + XxxLib::create() / update()), et relit
 * la base pour asserter. Un décor posé à la main ne prouve rien du geste qui le pose en vrai : la
 * famille naît par VariantLib::enable(), les offres par OfferLib::prepareCollection() +
 * createCollection(), comme offer.p.php.
 *
 * Une exception assumée, et elle porte sur des décors seulement, jamais sur ce qui est asserté :
 * sept réglages intermédiaires, quatre écritures sur une tête (promotion, limitMin, limitMax) et
 * trois prix de produit, sont posés sur l'élément puis écrits par leur Lib, sans repasser par
 * build(). Ils n'écrivent que des constantes d'enum et des décimales déjà dans les bornes du schéma,
 * par le même Lib et sur une liste restreinte à ce que le décor écrit : l'état résultant est
 * identique, seule la validation est sautée. Tout le reste passe par build(), y compris les deux
 * sorties d'un produit hors de sa famille.
 *
 * Isolation : \dev\ApiTest ouvre une transaction par méthode et l'annule en tearDown().
 *
 * Lancement : dev/test package=product file=OfferVariant
 */
class OfferVariantTest extends CatalogFixtureTest {

	/** Taux de TVA 5,5 % */
	const VAT = 2;

	protected function getTransactionModel(): \ModuleModel {
		return new OfferModel();
	}

	private function reload(\product\Product $eProduct): \product\Product {
		return \product\ProductLib::getById($eProduct['id']);
	}

	private function createProductPro(string $name, string $proPackaging = '', bool $pro = TRUE): \product\Product {

		$eProduct = new \product\Product([
			'structure' => $this->eStructure,
			'status' => \product\Product::ACTIVE,
			'profile' => \product\Product::PLANT,
			'organic' => $this->eStructure['organic'],
			'qualities' => $this->eStructure['qualities'],
			'vat' => self::VAT,
			'private' => TRUE,
			'pro' => $pro,
			'unit' => new \product\Unit(),
			'duplicateOf' => new \product\Product()
		]);

		$fw = new \FailWatch();

		$eProduct->build(\product\ProductLib::getPropertiesCreate()($eProduct), [
			'unit' => $this->getUnitKg()['id'], 'name' => $name, 'category' => '', 'profile' => \product\Product::PLANT,
			'reference' => '', 'compositionVisibility' => '', 'plant' => '', 'variety' => '', 'packaging' => '',
			'ingredients' => '', 'frozen' => '', 'allergens' => '', 'distribution' => \product\Product::PRODUCTION, 'origin' => '',
			'additional' => '', 'description' => '', 'organic' => \product\Product::NO, 'qualities' => [], 'duplicateOf' => '',
			'pro' => $pro ? 1 : '', 'private' => 1, 'proOrPrivate' => '',
			'proPrice' => $pro ? 15.0 : '', 'proPriceDiscount' => '', 'proPackaging' => $proPackaging, 'privatePrice' => 20.0,
			'privatePriceDiscount' => '', 'vat' => self::VAT, 'proOrPrivatePrice' => '',
			'proAccountNumber' => '', 'privateAccountNumber' => '', 'discountable' => 1
		], new \PropertyList('create'));

		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		\product\ProductLib::create($eProduct);

		return $this->reload($eProduct);

	}

	/**
	 * Une famille de deux variantes, par les gestes du produit : le produit devient sa première
	 * variante et un contenant naît au-dessus, puis une seconde variante est créée.
	 *
	 * Le régime de prix du contenant décide de ce que la tête d'offre porte : en Product::SHARED elle
	 * tient le prix de sa famille, en Product::VARIANT elle n'en porte aucun (décidé le 2026-09-07).
	 * Les deux régimes sont donc éprouvés, chacun là où sa règle vit.
	 *
	 * @return array [contenant, variante 1, variante 2]
	 */
	private function createFamily(string $name = 'Courge test', string $proPackaging = '', string $priceMode = \product\Product::VARIANT): array {

		$eProduct = $this->createProductPro($name, $proPackaging);

		$eProductPrincipal = \product\VariantLib::enable($this->reload($eProduct), $priceMode);

		$this->assertTrue($eProductPrincipal->notEmpty(), 'activation des variantes refusée');

		$eProductVariantSecond = $this->createVariant($eProductPrincipal, $name, 'Grosse');

		return [
			$this->reload($eProductPrincipal),
			$this->reload($eProduct),
			$this->reload($eProductVariantSecond)
		];

	}

	/** Une variante de plus dans une famille, par le geste de la fiche produit. */
	private function createVariant(\product\Product $eProductPrincipal, string $name, string $variety): \product\Product {

		$eProductVariant = new \product\Product([
			'structure' => $this->eStructure,
			'status' => \product\Product::ACTIVE,
			'variantOf' => $this->reload($eProductPrincipal),
			'unit' => new \product\Unit(),
			'duplicateOf' => new \product\Product(),
			'cProductVariant' => new \Collection()
		]);

		$fw = new \FailWatch();

		$eProductVariant->build(\product\ProductLib::getPropertiesCreate()($eProductVariant), [
			'variantOf' => $eProductPrincipal['id'],
			'profile' => \product\Product::PLANT,
			'name' => $name, 'reference' => '', 'unit' => $this->getUnitKg()['id'],
			'compositionVisibility' => '', 'variety' => $variety, 'packaging' => '',
			'ingredients' => '', 'frozen' => '', 'allergens' => '',
			'additional' => '', 'description' => '', 'duplicateOf' => '',
			'pro' => 1, 'private' => 1, 'proOrPrivate' => '',
			'proPrice' => 18.0, 'proPriceDiscount' => '', 'proPackaging' => '', 'privatePrice' => 25.0,
			'privatePriceDiscount' => '', 'proOrPrivatePrice' => '', 'discountable' => 1
		], new \PropertyList('create'));

		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		\product\ProductLib::create($eProductVariant);

		return $eProductVariant;

	}

	/** Rejoue catalog.p.php doCreate. */
	private function createCatalog(string $name, string $type = Catalog::PRIVATE): Catalog {

		$eCatalog = new Catalog(['structure' => $this->eStructure]);

		$fw = new \FailWatch();
		$eCatalog->build(CatalogLib::getPropertiesCreate(), ['name' => $name, 'type' => $type, 'availability' => Catalog::CUSTOM], new \PropertyList('create'));

		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		CatalogLib::create($eCatalog);

		// Offer::getSelection() résout le catalogue par CatalogLib::ask(), mémoïsé par structure :
		// un catalogue créé après la première lecture y serait invisible.
		new \ReflectionProperty(CatalogCrud::class, 'cache')->setValue(NULL, []);

		return $eCatalog;

	}

	/** Rejoue offer.p.php doCreateCollection sur un catalogue. */
	private function createOffers(Catalog $eCatalog, array $products, array $input = []): \FailWatch {

		$fw = new \FailWatch();

		$cProduct = \product\ProductLib::getForType($this->eStructure, $eCatalog['type']);
		$cOffer = OfferLib::prepareCollection($eCatalog, $cProduct, $products, $input);

		if($fw->ok()) {
			OfferLib::createCollection($eCatalog, $cOffer);
		}

		// Le refus est contrôlé ici plutôt que chez les vingt-cinq appelants : une ligne refusée par
		// buildIndex() ne produit pas d'offre, et « pas d'offre » se lit exactement comme « pas de
		// tête » dans les assertions qui suivent — le vert pour la mauvaise raison.
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		return $fw;

	}

	private function getOffer(Catalog $eCatalog, \product\Product $eProduct): Offer {

		return Offer::model()
			->select(Offer::getSelection())
			->whereCatalog($eCatalog)
			->whereProduct($eProduct)
			->get();

	}

	/**
	 * Le contenant entre au catalogue avec ses variantes, sans que personne l'ait choisi, et les
	 * sous-lignes s'y rattachent.
	 */
	public function testFamilyHeadIsBornWithItsVariants(): void {

		[$eProductPrincipal, $eProductVariantFirst, $eProductVariantSecond] = $this->createFamily();
		$eCatalog = $this->createCatalog('Catalogue famille');

		$this->assertFalse(
			\product\ProductLib::getForType($this->eStructure, Catalog::PRIVATE)->offsetExists($eProductPrincipal['id']),
			'le panneau d\'ajout ne propose jamais le contenant'
		);

		$fw = $this->createOffers($eCatalog, [0 => $eProductVariantFirst['id'], 1 => $eProductVariantSecond['id']], [
			'available' => [0 => '', 1 => ''], 'price' => [0 => 20.0, 1 => 20.0], 'priceDiscount' => [0 => '', 1 => '']
		]);

		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		$eOfferFamily = $this->getOffer($eCatalog, $eProductPrincipal);

		$this->assertTrue($eOfferFamily->notEmpty(), 'la tête de famille est née');
		$this->assertTrue($eOfferFamily->isFamily(), 'et elle se reconnaît comme telle');
		$this->assertTrue($eOfferFamily['variantOf']->empty(), 'une tête ne porte aucun rattachement');

		$this->assertEquals($eOfferFamily['id'], $this->getOffer($eCatalog, $eProductVariantFirst)['variantOf']['id']);
		$this->assertEquals($eOfferFamily['id'], $this->getOffer($eCatalog, $eProductVariantSecond)['variantOf']['id']);

		// Régime « prix propre à chaque variante » : la tête ne porte aucun prix, et le rattachement ne
		// porte que le reste. Le contrôle sait trouver — le même décor en prix commun est plus bas,
		// et la tête y porte 20,00 en déclarant sa source.
		$this->assertEquals(NULL, $eOfferFamily['priceSource'], 'la tête ne déclare aucune source de prix');
		$this->assertEquals(0.0, (float)$eOfferFamily['price'], 'et ne porte aucun prix');
		$this->assertEquals(20.0, (float)$this->getOffer($eCatalog, $eProductVariantSecond)['price'], 'la sous-ligne garde le prix tapé pour elle');

		// Une seconde entrée dans le même catalogue ne fabrique pas une seconde tête.
		$this->assertEquals(
			1,
			Offer::model()->whereCatalog($eCatalog)->whereProduct($eProductPrincipal)->count(),
			'une famille n\'a qu\'une tête par catalogue'
		);

	}

	/**
	 * La tête n'apparaît dans aucune liste de produits à vendre.
	 *
	 * Le contrôle sait trouver : la même lecture en `withFamily: TRUE`, celle des deux écrans du
	 * catalogue, la rend.
	 */
	public function testFamilyHeadIsNeverOfferedToSell(): void {

		[$eProductPrincipal, $eProductVariantFirst, $eProductVariantSecond] = $this->createFamily();
		$eCatalog = $this->createCatalog('Catalogue vente');

		$this->createOffers($eCatalog, [0 => $eProductVariantFirst['id'], 1 => $eProductVariantSecond['id']], [
			'available' => [0 => '', 1 => ''], 'price' => [0 => 20.0, 1 => 20.0], 'priceDiscount' => [0 => '', 1 => '']
		]);

		$cOfferSelling = OfferLib::getByCatalog($eCatalog, onlyActive: FALSE);
		$cOfferCatalog = OfferLib::getByCatalog($eCatalog, onlyActive: FALSE, reorderVariants: TRUE, withFamily: TRUE);

		$this->assertFalse(
			$cOfferSelling->contains(fn($eOffer) => $eOffer['product']->is($eProductPrincipal)),
			'la tête est absente de la liste par défaut'
		);
		$this->assertEquals(2, $cOfferSelling->count(), 'les deux variantes y sont, elles');

		$this->assertTrue(
			$cOfferCatalog->contains(fn($eOffer) => $eOffer['product']->is($eProductPrincipal)),
			'le contrôle sait trouver : l\'écran du catalogue la reçoit'
		);
		$this->assertEquals(1, $cOfferCatalog->count(), 'et ses variantes sont rangées sous elle');
		$this->assertEquals(2, $cOfferCatalog->first()['cOfferVariant']->count());

		$products = array_column(OfferLib::getForApi(new \Collection([$eCatalog])), 'product');

		$this->assertFalse(in_array($eProductPrincipal['id'], $products), 'l\'API du catalogue ne la donne pas non plus');
		$this->assertEquals(2, count($products));

	}

	/**
	 * Personne ne peut fabriquer une tête à la main : le refus de `product.check` reste entier, et
	 * c'est lui qui garantit qu'aucune autre tête ne naît que celles de OfferLib.
	 */
	public function testAContainerIsStillRefusedFromAPost(): void {

		[$eProductPrincipal] = $this->createFamily();
		$eCatalog = $this->createCatalog('Catalogue refus');

		$eOffer = new Offer([
			'structure' => $this->eStructure,
			'type' => Catalog::PRIVATE,
			'catalog' => $eCatalog,
			'date' => new \shop\Date(),
			'shop' => new \shop\Shop()
		]);

		$fw = new \FailWatch();

		$eOffer->build(['catalog', 'product', 'price'], [
			'catalog' => $eCatalog['id'],
			'product' => $eProductPrincipal['id'],
			'price' => 12.0
		], new \PropertyList('create'));

		$this->assertTrue($fw->ko(), 'un contenant posté est refusé');
		$this->assertTrue($fw->has('Offer::product.check'), json_encode($fw->get()));

	}

	/** Ce que la tête écrit descend sur ses sous-lignes rattachées, et sur elles seulement. */
	public function testWritingTheHeadPropagatesToLockedVariants(): void {

		[$eProductPrincipal, $eProductVariantFirst, $eProductVariantSecond] = $this->createFamily();
		$eCatalog = $this->createCatalog('Catalogue propagation');

		$this->createOffers($eCatalog, [0 => $eProductVariantFirst['id'], 1 => $eProductVariantSecond['id']], [
			'available' => [0 => '', 1 => ''], 'price' => [0 => 20.0, 1 => 20.0], 'priceDiscount' => [0 => '', 1 => '']
		]);

		$eOfferFamily = $this->getOffer($eCatalog, $eProductPrincipal);

		$eOfferFamily['promotion'] = Offer::NEW;
		$eOfferFamily['limitMax'] = 4.0;

		OfferLib::update($eOfferFamily, ['promotion', 'limitMax']);

		$eOfferVariantFirst = $this->getOffer($eCatalog, $eProductVariantFirst);

		$this->assertEquals(Offer::NEW, $eOfferVariantFirst['promotion'], 'la promotion descend');

		// Depuis l'arbitrage du 2026-09-08, la limitation de commande ne descend plus : elle
		// appartient à la ligne qui se vend. L'écriture sur la tête ne la touche donc pas, et
		// `limitMax` n'est même plus construite sur un contenant.
		$this->assertEquals(NULL, $eOfferVariantFirst['limitMax'], 'la limitation de commande, elle, ne descend pas');

		// `status` reste par variante : c'est ce qui laisse en éteindre une seule après l'ajout.
		$this->assertFalse(in_array('status', OfferLib::FAMILY_PROPERTIES));

	}

	/**
	 * Ce que la tête tient atteint aussi la ligne qui entre au catalogue APRÈS elle, une par une.
	 *
	 * `createCollection()` propage à l'entrée en lot (`createFamilies()`) et la duplication d'un
	 * catalogue recopie des clones déjà justes ; l'entrée **unitaire** par `OfferLib::create()` —
	 * l'API, un appelant qui construit son offre — n'avait ni l'une ni l'autre, et la sous-ligne
	 * naissait avec les valeurs de son appelant. Témoin réel en base de dev le 2026-09-09 :
	 * l'offre 318818, rattachée à la tête 317723 promue « Nouveauté » une heure plus tôt, portait
	 * `promotion = none` et s'affichait sans la mention.
	 */
	public function testALineEnteringAloneUnderAHeadTakesWhatTheFamilyHolds(): void {

		[$eProductPrincipal, $eProductVariantFirst, $eProductVariantSecond] = $this->createFamily('Courge entree tardive');
		$eCatalog = $this->createCatalog('Catalogue entree tardive');

		// La première variante entre seule : la tête naît avec elle.
		$this->createOffers($eCatalog, [0 => $eProductVariantFirst['id']], [
			'available' => [0 => ''], 'price' => [0 => 20.0], 'priceDiscount' => [0 => '']
		]);

		$eOfferFamily = $this->getOffer($eCatalog, $eProductPrincipal);

		$eOfferFamily['promotion'] = Offer::NEW;
		OfferLib::update($eOfferFamily, ['promotion']);

		// La seconde entre ensuite, une par une, sous une tête déjà promue.
		$eOfferSecond = new Offer([
			'structure' => $this->eStructure,
			'type' => $eCatalog['type'],
			'catalog' => $eCatalog,
			'date' => new \shop\Date(),
			'shop' => new \shop\Shop(),
			'product' => $eProductVariantSecond,
			'variantOf' => $eOfferFamily,
			'packaging' => NULL,
			'available' => NULL,
			'price' => 20.0,
			'priceInitial' => NULL,
			'promotion' => Offer::NONE,
			'status' => Offer::ACTIVE
		]);

		OfferLib::create($eOfferSecond);

		$this->assertEquals(
			Offer::NEW,
			$this->getOffer($eCatalog, $eProductVariantSecond)['promotion'],
			'la ligne entrée seule prend la promotion de sa famille'
		);

	}

	/**
	 * Ce que la tête écrit ne descend que sur les sous-lignes rattachées à elle.
	 *
	 * Le pendant de testWritingTheHeadPropagatesToLockedVariants, du côté de la ligne détachée : en
	 * prix commun, celle qui entre à un autre prix garde le sien, et une écriture de la tête ne doit
	 * pas la rattraper par la bande.
	 */
	public function testWritingTheHeadLeavesADetachedLineAlone(): void {

		[$eProductPrincipal, $eProductVariantFirst, $eProductVariantSecond] = $this->createFamily('Courge detachee', '', \product\Product::SHARED);
		$eCatalog = $this->createCatalog('Catalogue detache');

		$this->createOffers($eCatalog, [0 => $eProductVariantFirst['id'], 1 => $eProductVariantSecond['id']], [
			'available' => [0 => '', 1 => ''], 'price' => [0 => 20.0, 1 => 25.0], 'priceDiscount' => [0 => '', 1 => '']
		]);

		$eOfferFamily = $this->getOffer($eCatalog, $eProductPrincipal);

		$this->assertTrue($this->getOffer($eCatalog, $eProductVariantSecond)['variantOf']->empty(), 'le contrôle sait trouver : la seconde est bien entrée détachée');
		$this->assertTrue($this->getOffer($eCatalog, $eProductVariantFirst)['variantOf']->notEmpty(), 'et la première rattachée');

		$eOfferFamily['limitMin'] = 3.0;
		OfferLib::update($eOfferFamily, ['limitMin']);

		// Le minimum de commande ne descend plus sur personne : ni la détachée, ni la rattachée.
		// Le contrôle reste utile dans les deux sens — c'est le rattachement qui est éprouvé ici,
		// et il l'est désormais par la promotion, seule propriété de famille encore propagée.
		$this->assertEquals(NULL, $this->getOffer($eCatalog, $eProductVariantSecond)['limitMin'], 'une ligne détachée ne suit pas');
		$this->assertEquals(NULL, $this->getOffer($eCatalog, $eProductVariantFirst)['limitMin'], 'sa sœur rattachée non plus : la limitation est propre à chaque ligne');

		$eOfferFamily['promotion'] = Offer::WEEK;
		OfferLib::update($eOfferFamily, ['promotion']);

		$this->assertEquals(Offer::NONE, $this->getOffer($eCatalog, $eProductVariantSecond)['promotion'], 'une ligne détachée ne suit plus');
		$this->assertEquals(Offer::WEEK, $this->getOffer($eCatalog, $eProductVariantFirst)['promotion'], 'sa sœur rattachée, si');

	}

	/** La tête part avec sa dernière sous-ligne, et emporte les autres si c'est elle qu'on retire. */
	public function testTheHeadLivesExactlyAsLongAsItsFamily(): void {

		[$eProductPrincipal, $eProductVariantFirst, $eProductVariantSecond] = $this->createFamily();
		$eCatalog = $this->createCatalog('Catalogue cycle');

		$this->createOffers($eCatalog, [0 => $eProductVariantFirst['id'], 1 => $eProductVariantSecond['id']], [
			'available' => [0 => '', 1 => ''], 'price' => [0 => 20.0, 1 => 20.0], 'priceDiscount' => [0 => '', 1 => '']
		]);

		OfferLib::delete($this->getOffer($eCatalog, $eProductVariantFirst));

		$this->assertTrue($this->getOffer($eCatalog, $eProductPrincipal)->notEmpty(), 'une sœur reste, la tête aussi');

		OfferLib::delete($this->getOffer($eCatalog, $eProductVariantSecond));

		$this->assertTrue($this->getOffer($eCatalog, $eProductPrincipal)->empty(), 'la dernière sœur emporte la tête');

		// Et dans l'autre sens : retirer la famille est une seule suppression.
		$this->createOffers($eCatalog, [0 => $eProductVariantFirst['id'], 1 => $eProductVariantSecond['id']], [
			'available' => [0 => '', 1 => ''], 'price' => [0 => 20.0, 1 => 20.0], 'priceDiscount' => [0 => '', 1 => '']
		]);

		OfferLib::delete($this->getOffer($eCatalog, $eProductPrincipal));

		$this->assertEquals(0, Offer::model()->whereCatalog($eCatalog)->count(), 'la tête a emporté ses sous-lignes');

	}

	/** Un catalogue dupliqué garde ses familles, rattachées à leur propre tête. */
	public function testDuplicatingACatalogRepointsTheLock(): void {

		[$eProductPrincipal, $eProductVariantFirst, $eProductVariantSecond] = $this->createFamily();
		$eCatalog = $this->createCatalog('Catalogue source');

		$this->createOffers($eCatalog, [0 => $eProductVariantFirst['id'], 1 => $eProductVariantSecond['id']], [
			'available' => [0 => '', 1 => ''], 'price' => [0 => 20.0, 1 => 20.0], 'priceDiscount' => [0 => '', 1 => '']
		]);

		$eCatalogNew = CatalogLib::buildDuplicate(CatalogLib::getById($eCatalog['id']), ['name' => 'Catalogue copie']);
		CatalogLib::duplicate($eCatalogNew);

		new \ReflectionProperty(CatalogCrud::class, 'cache')->setValue(NULL, []);

		$eOfferFamilyNew = $this->getOffer($eCatalogNew, $eProductPrincipal);
		$eOfferVariantNew = $this->getOffer($eCatalogNew, $eProductVariantFirst);

		$this->assertTrue($eOfferFamilyNew->notEmpty(), 'la tête est copiée');
		$this->assertEquals($eOfferFamilyNew['id'], $eOfferVariantNew['variantOf']['id'], 'et la sous-ligne pointe la nouvelle');
		$this->assertFalse(
			$eOfferVariantNew['variantOf']['id'] === $this->getOffer($eCatalog, $eProductPrincipal)['id'],
			'jamais celle du catalogue d\'origine'
		);

	}

	/** Une variante née après coup rejoint les catalogues de sa famille, dans l'état demandé. */
	public function testANewVariantJoinsTheCatalogsOfItsFamily(): void {

		[$eProductPrincipal, $eProductVariantFirst] = $this->createFamily();
		$eCatalog = $this->createCatalog('Catalogue nouvelle variante');

		$this->createOffers($eCatalog, [0 => $eProductVariantFirst['id']], [
			'available' => [0 => ''], 'price' => [0 => 20.0], 'priceDiscount' => [0 => '']
		]);

		$eOfferFamily = $this->getOffer($eCatalog, $eProductPrincipal);
		$eOfferFamily['limitMax'] = 6.0;
		OfferLib::update($eOfferFamily, ['limitMax']);

		$eProductVariantNew = new \product\Product([
			'structure' => $this->eStructure,
			'status' => \product\Product::ACTIVE,
			'variantOf' => $this->reload($eProductPrincipal),
			'unit' => new \product\Unit(),
			'duplicateOf' => new \product\Product(),
			'cProductVariant' => new \Collection(),
			'offerStatus' => Offer::ACTIVE
		]);

		$fw = new \FailWatch();

		$eProductVariantNew->build(\product\ProductLib::getPropertiesCreate()($eProductVariantNew), [
			'variantOf' => $eProductPrincipal['id'],
			'profile' => \product\Product::PLANT,
			'name' => 'Courge test', 'reference' => '', 'unit' => $this->getUnitKg()['id'],
			'compositionVisibility' => '', 'variety' => 'Toute petite', 'packaging' => '',
			'ingredients' => '', 'frozen' => '', 'allergens' => '',
			'additional' => '', 'description' => '', 'duplicateOf' => '',
			'pro' => 1, 'private' => 1, 'proOrPrivate' => '',
			'proPrice' => 12.0, 'proPriceDiscount' => '', 'proPackaging' => '', 'privatePrice' => 14.0,
			'privatePriceDiscount' => '', 'proOrPrivatePrice' => '', 'discountable' => 1
		], new \PropertyList('create'));

		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		\product\ProductLib::create($eProductVariantNew);

		$eOfferNew = $this->getOffer($eCatalog, $eProductVariantNew);

		$this->assertTrue($eOfferNew->notEmpty(), 'la variante a rejoint le catalogue de sa famille');
		$this->assertEquals($eOfferFamily['id'], $eOfferNew['variantOf']['id'], 'rattachée à sa famille');
		$this->assertEquals(Offer::ACTIVE, $eOfferNew['status'], 'et en vente, comme demandé à sa création');
		$this->assertEquals(NULL, $eOfferNew['limitMax'], 'sans limitation de commande : elle est propre à chaque variante et ne se recopie pas');

	}

	/**
	 * Sans réponse à la question posée à la création, une variante entre éteinte : une mise en
	 * vente ne se décide pas toute seule.
	 */
	public function testANewVariantJoinsInactiveWhenNobodyWasAsked(): void {

		[$eProductPrincipal, $eProductVariantFirst] = $this->createFamily();
		$eCatalog = $this->createCatalog('Catalogue defaut');

		$this->createOffers($eCatalog, [0 => $eProductVariantFirst['id']], [
			'available' => [0 => ''], 'price' => [0 => 20.0], 'priceDiscount' => [0 => '']
		]);

		$eProductVariantNew = new \product\Product([
			'structure' => $this->eStructure,
			'status' => \product\Product::ACTIVE,
			'variantOf' => $this->reload($eProductPrincipal),
			'unit' => new \product\Unit(),
			'duplicateOf' => new \product\Product(),
			'cProductVariant' => new \Collection()
		]);

		$fw = new \FailWatch();

		$eProductVariantNew->build(\product\ProductLib::getPropertiesCreate()($eProductVariantNew), [
			'variantOf' => $eProductPrincipal['id'],
			'profile' => \product\Product::PLANT,
			'name' => 'Courge test', 'reference' => '', 'unit' => $this->getUnitKg()['id'],
			'compositionVisibility' => '', 'variety' => 'Moyenne', 'packaging' => '',
			'ingredients' => '', 'frozen' => '', 'allergens' => '',
			'additional' => '', 'description' => '', 'duplicateOf' => '',
			'pro' => 1, 'private' => 1, 'proOrPrivate' => '',
			'proPrice' => 12.0, 'proPriceDiscount' => '', 'proPackaging' => '', 'privatePrice' => 14.0,
			'privatePriceDiscount' => '', 'proOrPrivatePrice' => '', 'discountable' => 1
		], new \PropertyList('create'));

		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		\product\ProductLib::create($eProductVariantNew);

		$this->assertEquals(Offer::INACTIVE, $this->getOffer($eCatalog, $eProductVariantNew)['status']);

	}

	/**
	 * Le rattachement ne se pose qu'à valeur égale : « = » est un constat, jamais une promesse.
	 *
	 * Le producteur tape un prix par variante dans le panneau d'ajout. Celle qui en tape un autre que
	 * la famille entre détachée et le garde ; sans ce partage, quatre lignes à quatre prix
	 * s'affichaient toutes « = » sous un cinquième.
	 *
	 * En prix commun : c'est le seul régime où la tête tient le prix, donc le seul où un désaccord de
	 * prix avec elle veut dire quelque chose.
	 */
	public function testAVariantEnteringAtAnotherPriceStaysDetached(): void {

		[$eProductPrincipal, $eProductVariantFirst, $eProductVariantSecond] = $this->createFamily('Courge constat', '', \product\Product::SHARED);
		$eCatalog = $this->createCatalog('Catalogue constat');

		$this->createOffers($eCatalog, [0 => $eProductVariantFirst['id'], 1 => $eProductVariantSecond['id']], [
			'available' => [0 => '', 1 => ''], 'price' => [0 => 20.0, 1 => 25.0], 'priceDiscount' => [0 => '', 1 => '']
		]);

		$eOfferFamily = $this->getOffer($eCatalog, $eProductPrincipal);
		$eOfferSame = $this->getOffer($eCatalog, $eProductVariantFirst);
		$eOfferOther = $this->getOffer($eCatalog, $eProductVariantSecond);

		$this->assertEquals($eOfferFamily['price'], $eOfferSame['price']);
		$this->assertEquals($eOfferFamily['id'], $eOfferSame['variantOf']['id'], 'la ligne au prix de la famille se rattache');

		$this->assertTrue($eOfferOther['variantOf']->empty(), 'celle qui porte un autre prix entre détachée');
		$this->assertEquals(25.0, (float)$eOfferOther['price'], 'et garde le prix que le producteur a tapé');

	}

	/**
	 * En prix commun, le prix du produit ne descend pas sur une sous-ligne rattachée : sa famille le
	 * détient.
	 *
	 * C'est le second moteur du même défaut. ProductLib::synchronizeDependencies() écrit en masse les
	 * offres en `priceSource = PRODUCT`, soit 83,7 % des offres de catalogue, et VariantLib::propagate()
	 * la rappelle pour chaque variante que le prix commun vient de toucher : sans exclusion, le prix
	 * du produit passait par-dessus celui de la famille et « = » mentait.
	 *
	 * La tête entre au catalogue à un prix qui n'est celui d'aucun produit : sans cet écart, les deux
	 * chemins écriraient la même valeur et le cas serait vert quoi qu'il arrive.
	 */
	public function testTheProductPriceDoesNotOverrideTheFamily(): void {

		[$eProductPrincipal, $eProductVariantFirst] = $this->createFamily('Courge deux proprietaires', '', \product\Product::SHARED);
		$eCatalog = $this->createCatalog('Catalogue deux proprietaires');

		$this->createOffers($eCatalog, [0 => $eProductVariantFirst['id']], [
			'available' => [0 => ''], 'price' => [0 => 7.5], 'priceDiscount' => [0 => '']
		]);

		$eOfferFamily = $this->getOffer($eCatalog, $eProductPrincipal);

		$this->assertEquals($eOfferFamily['id'], $this->getOffer($eCatalog, $eProductVariantFirst)['variantOf']['id']);
		$this->assertEquals(Offer::OFFER, $eOfferFamily['priceSource'], 'la tête tient le prix de sa famille, et il n\'est celui d\'aucun produit');

		// Le producteur change le prix commun de la famille, sur la fiche du contenant.
		$eProductPrincipalUpdated = $this->reload($eProductPrincipal);
		$eProductPrincipalUpdated['privatePrice'] = 9.0;
		\product\ProductLib::update($eProductPrincipalUpdated, ['privatePrice']);

		$this->assertEquals(9.0, (float)$this->reload($eProductVariantFirst)['privatePrice'], 'le contrôle sait trouver : le prix commun est bien descendu sur la variante');

		$this->assertEquals(
			7.5,
			(float)$this->getOffer($eCatalog, $eProductVariantFirst)['price'],
			'la sous-ligne reste au prix de sa famille'
		);

	}

	/**
	 * Se détacher recalcule le drapeau de prix contre le produit de la ligne.
	 *
	 * Le témoin du défaut de classe : `priceSource` n'était calculé qu'à la naissance, et toute
	 * ligne qui changeait ensuite de propriétaire de prix gardait le drapeau de l'ancien. Ici la
	 * sous-ligne porte en OFFER le prix de sa famille, qui se trouve être exactement celui de son
	 * propre produit : détachée, elle suit désormais son produit et doit le dire.
	 *
	 * Le geste est celui de la fiche produit — la variante quitte sa famille — le seul qui détache
	 * une offre à la demande du producteur.
	 */
	public function testDetachingRecomputesThePriceSource(): void {

		[$eProductPrincipal, $eProductVariantFirst, $eProductVariantSecond] = $this->createFamily('Courge drapeau', '', \product\Product::SHARED);
		$eCatalog = $this->createCatalog('Catalogue drapeau');

		// La première ligne entre à un prix qui n'est celui d'aucun produit : la tête naît en OFFER.
		// La seconde entre au même prix et se rattache, donc en OFFER elle aussi.
		$this->createOffers($eCatalog, [0 => $eProductVariantFirst['id'], 1 => $eProductVariantSecond['id']], [
			'available' => [0 => '', 1 => ''], 'price' => [0 => 7.5, 1 => 7.5], 'priceDiscount' => [0 => '', 1 => '']
		]);

		// Le producteur aligne ensuite le prix commun de la famille sur celui du catalogue.
		$eProductPrincipalUpdated = $this->reload($eProductPrincipal);
		$eProductPrincipalUpdated['privatePrice'] = 7.5;
		\product\ProductLib::update($eProductPrincipalUpdated, ['privatePrice']);

		$eOffer = $this->getOffer($eCatalog, $eProductVariantSecond);

		$this->assertEquals(Offer::OFFER, $eOffer['priceSource'], 'le contrôle sait trouver : la sous-ligne porte encore le drapeau hérité de sa famille');
		$this->assertEquals(7.5, (float)$this->reload($eProductVariantSecond)['privatePrice'], 'alors que son produit vaut désormais exactement ce prix');

		$eProductVariant = $this->reload($eProductVariantSecond);

		$fw = new \FailWatch();
		$eProductVariant->build(['variantOf'], ['variantOf' => ''], new \PropertyList('update'));

		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		\product\ProductLib::update($eProductVariant, ['variantOf']);

		$this->assertEquals(Offer::PRODUCT, $this->getOffer($eCatalog, $eProductVariantSecond)['priceSource'], 'détachée, elle dit suivre le prix de son produit');
		$this->assertEquals(7.5, (float)$this->getOffer($eCatalog, $eProductVariantSecond)['price'], 'sans que sa valeur bouge');

	}

	/**
	 * En « prix propre à chaque variante », le prix du produit descend au contraire sur sa
	 * sous-ligne, rattachée ou non : le rattachement ne porte pas le prix dans ce régime.
	 */
	public function testTheProductPriceReachesALockedLineWhenPricesAreOwn(): void {

		[, $eProductVariantFirst] = $this->createFamily('Courge prix propre');
		$eCatalog = $this->createCatalog('Catalogue prix propre');

		$this->createOffers($eCatalog, [0 => $eProductVariantFirst['id']], [
			'available' => [0 => ''], 'price' => [0 => 20.0], 'priceDiscount' => [0 => '']
		]);

		$eOffer = $this->getOffer($eCatalog, $eProductVariantFirst);

		$this->assertTrue($eOffer['variantOf']->notEmpty(), 'la ligne est bien rattachée à sa famille');
		$this->assertEquals(Offer::PRODUCT, $eOffer['priceSource'], 'et elle suit le prix de son propre produit');

		$eProductVariant = $this->reload($eProductVariantFirst);
		$eProductVariant['privatePrice'] = 9.0;
		\product\ProductLib::update($eProductVariant, ['privatePrice']);

		$this->assertEquals(9.0, (float)$this->getOffer($eCatalog, $eProductVariantFirst)['price'], 'le prix du produit atteint la sous-ligne');

	}

	/**
	 * Aucune ligne ne survit à sa tête en la nommant encore.
	 *
	 * VariantLib::disable() retire le contenant par ProductLib::delete() alors que `variants` vaut
	 * déjà 0 : isFamily() ne reconnaît plus la tête, elle partait sans emporter ses sous-lignes, et
	 * la corbeille de la sous-ligne rendait ensuite un 500.
	 */
	public function testNoSubLineOutlivesItsHead(): void {

		// Une famille d'une seule variante : c'est la seule que « Désactiver les variantes » accepte
		// de remettre à plat (Product::acceptDisableVariants()).
		$eProductVariantFirst = $this->createProductPro('Courge test');
		$eProductPrincipal = \product\VariantLib::enable($this->reload($eProductVariantFirst), \product\Product::VARIANT);

		$this->assertTrue($eProductPrincipal->notEmpty(), 'activation des variantes refusée');

		$eCatalog = $this->createCatalog('Catalogue pointeur pendant');

		$this->createOffers($eCatalog, [0 => $eProductVariantFirst['id']], [
			'available' => [0 => ''], 'price' => [0 => 20.0], 'priceDiscount' => [0 => '']
		]);

		$eOfferFamily = $this->getOffer($eCatalog, $eProductPrincipal);
		$eOfferVariant = $this->getOffer($eCatalog, $eProductVariantFirst);

		$this->assertEquals($eOfferFamily['id'], $eOfferVariant['variantOf']['id']);

		// Le geste réel, et non un décor : « Désactiver les variantes » remet la dernière variante à
		// plat puis supprime le contenant, dont `variants` vaut déjà 0 — isFamily() ne reconnaît
		// alors plus la tête, et la branche « famille » de delete() ne joue pas.
		$this->assertTrue(\product\VariantLib::disable($this->reload($eProductPrincipal))->notEmpty(), 'le geste a bien eu lieu');

		$eOfferVariantAfter = $this->getOffer($eCatalog, $eProductVariantFirst);

		$this->assertTrue($eOfferVariantAfter->notEmpty(), 'la sous-ligne est toujours là');
		$this->assertTrue(
			$eOfferVariantAfter['variantOf']->empty() or
			Offer::model()->whereId($eOfferVariantAfter['variantOf'])->exists(),
			'aucun pointeur pendant : la tête nommée existe, ou plus personne ne la nomme'
		);

		// Elle se supprime encore, ce qui n'était plus le cas avec un pointeur pendant.
		OfferLib::delete($eOfferVariantAfter);

		$this->assertTrue($this->getOffer($eCatalog, $eProductVariantFirst)->empty());

	}

	/**
	 * « Désactiver les variantes » supprime le contenant pour de bon (décidé le 2026-09-08).
	 *
	 * Le statut DELETED reste réservé à la famille indissoluble, celle dont des variantes ont déjà
	 * été supprimées (2026-09-06). Depuis que le contenant porte une tête d'offre au catalogue,
	 * ProductLib::delete() la trouvait avant de la retirer et prenait la branche DELETED : la base
	 * gardait un contenant fantôme, sans variante, sans offre et sans vente.
	 */
	public function testDisablingVariantsRemovesTheContainerForGood(): void {

		$eProductVariantFirst = $this->createProductPro('Courge fantome');
		$eProductPrincipal = \product\VariantLib::enable($this->reload($eProductVariantFirst), \product\Product::VARIANT);
		$eCatalog = $this->createCatalog('Catalogue fantome');

		$this->createOffers($eCatalog, [0 => $eProductVariantFirst['id']], [
			'available' => [0 => ''], 'price' => [0 => 20.0], 'priceDiscount' => [0 => '']
		]);

		$this->assertTrue($this->getOffer($eCatalog, $eProductPrincipal)->notEmpty(), 'le contrôle sait trouver : le contenant porte bien une tête au catalogue');

		$this->assertTrue(\product\VariantLib::disable($this->reload($eProductPrincipal))->notEmpty(), 'le geste a bien eu lieu');

		$this->assertTrue(
			\product\Product::model()->whereId($eProductPrincipal)->exists() === FALSE,
			'le contenant a disparu de la base, et non pas seulement des écrans'
		);

		$this->assertTrue($this->getOffer($eCatalog, $eProductPrincipal)->empty(), 'sa tête est partie avec lui');

		$eOffer = $this->getOffer($eCatalog, $eProductVariantFirst);

		$this->assertTrue($eOffer->notEmpty(), 'et le produit redevenu autonome garde sa ligne au catalogue');
		$this->assertEquals(20.0, (float)$eOffer['price'], 'avec le prix qu\'elle portait');
		$this->assertTrue($eOffer['variantOf']->empty(), 'sans rattachement');

	}

	/**
	 * Un produit qui quitte sa famille emmène son offre : elle se détache, garde tout, et ne sort pas
	 * du catalogue (décidé le 2026-09-08).
	 *
	 * Sans ce passage, le rattachement continuait de pointer la tête d'une famille qui n'était plus
	 * la sienne : la ligne s'éteignait avec elle et prenait son prix à la synchronisation, sur un
	 * produit qui n'était plus une variante.
	 */
	public function testAProductLeavingItsFamilyTakesItsOfferWithIt(): void {

		[$eProductPrincipal, $eProductVariantFirst, $eProductVariantSecond] = $this->createFamily('Courge sortie', '', \product\Product::SHARED);
		$eCatalog = $this->createCatalog('Catalogue sortie');

		$this->createOffers($eCatalog, [0 => $eProductVariantFirst['id'], 1 => $eProductVariantSecond['id']], [
			'available' => [0 => '', 1 => ''], 'price' => [0 => 7.5, 1 => 7.5], 'priceDiscount' => [0 => '', 1 => '']
		]);

		$eOfferFamily = $this->getOffer($eCatalog, $eProductPrincipal);

		$this->assertEquals($eOfferFamily['id'], $this->getOffer($eCatalog, $eProductVariantSecond)['variantOf']['id'], 'le contrôle sait trouver : la ligne est bien rattachée avant le geste');

		// Le geste de la fiche produit : la variante se détache de sa famille.
		$eProductVariant = $this->reload($eProductVariantSecond);

		$fw = new \FailWatch();
		$eProductVariant->build(['variantOf'], ['variantOf' => ''], new \PropertyList('update'));

		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		\product\ProductLib::update($eProductVariant, ['variantOf']);

		$eOffer = $this->getOffer($eCatalog, $eProductVariantSecond);

		$this->assertTrue($eOffer->notEmpty(), 'l\'offre reste au catalogue');
		$this->assertTrue($eOffer['variantOf']->empty(), 'la ligne s\'est détachée');
		$this->assertEquals(7.5, (float)$eOffer['price'], 'elle garde son prix');
		$this->assertEquals(Offer::ACTIVE, $eOffer['status'], 'et son statut');
		$this->assertEquals(Offer::OFFER, $eOffer['priceSource'], 'et dit que ce prix est le sien');

		$this->assertTrue($this->getOffer($eCatalog, $eProductPrincipal)->notEmpty(), 'la famille garde sa tête, une variante lui restant');

	}

	/**
	 * La tête part avec la dernière ligne de sa famille, même quand cette ligne s'était détachée.
	 *
	 * La branche d'origine ne regardait que le rattachement de la ligne retirée : une sous-ligne détachée
	 * puis supprimée laissait derrière elle une tête seule, que l'écran du catalogue annonçait
	 * « 0 variante sur 1 » avec son interrupteur En vente, et que rien ne savait plus retirer.
	 */
	public function testTheHeadLeavesWithTheLastLineEvenWhenItWasDetached(): void {

		[$eProductPrincipal, $eProductVariantFirst, $eProductVariantSecond] = $this->createFamily('Courge orpheline', '', \product\Product::SHARED);
		$eCatalog = $this->createCatalog('Catalogue orphelin');

		// En prix commun, la ligne qui entre à un autre prix que sa famille entre détachée : c'est
		// la seule naissance d'une sous-ligne détachée, et donc le seul décor qui vaut ici. La tête
		// naît de la première, qui se rattache par construction.
		$this->createOffers($eCatalog, [0 => $eProductVariantFirst['id'], 1 => $eProductVariantSecond['id']], [
			'available' => [0 => '', 1 => ''], 'price' => [0 => 20.0, 1 => 25.0], 'priceDiscount' => [0 => '', 1 => '']
		]);

		$this->assertTrue($this->getOffer($eCatalog, $eProductVariantSecond)['variantOf']->empty(), 'le contrôle sait trouver : la seconde ligne est bien détachée');

		OfferLib::delete($this->getOffer($eCatalog, $eProductVariantFirst));

		$this->assertTrue($this->getOffer($eCatalog, $eProductPrincipal)->notEmpty(), 'la tête reste tant que la ligne détachée est là');

		OfferLib::delete($this->getOffer($eCatalog, $eProductVariantSecond));

		$this->assertTrue($this->getOffer($eCatalog, $eProductPrincipal)->empty(), 'la tête part avec la dernière ligne de sa famille');

	}

	/**
	 * Le verrou de prix ne se bascule pas sur une ligne dont le prix appartient à sa famille, ni sur
	 * une tête qui n'en porte aucun.
	 *
	 * ⚠️ La garde est antérieure aux lots : `acceptUpdatePriceSource()` déclarait un retour `string`,
	 * si bien que son FALSE arrivait à Element::validate() converti en `""`, que le cadriciel ne
	 * refuse pas (il ne refuse que sur `=== FALSE`). L'accept ne pouvait donc rien refuser, et un
	 * POST forgé sur /catalog/offer:doUpdatePriceSource passait sur n'importe quelle ligne.
	 */
	public function testThePriceSourceLockIsRefusedWhenTheLineDoesNotOwnItsPrice(): void {

		[$eProductPrincipal, $eProductVariantFirst] = $this->createFamily('Courge verrou', '', \product\Product::SHARED);
		$eCatalog = $this->createCatalog('Catalogue verrou');

		$this->createOffers($eCatalog, [0 => $eProductVariantFirst['id']], [
			'available' => [0 => ''], 'price' => [0 => 7.5], 'priceDiscount' => [0 => '']
		]);

		$eOfferFamily = $this->getOffer($eCatalog, $eProductPrincipal);
		$eOfferVariant = $this->getOffer($eCatalog, $eProductVariantFirst);

		// Le type de retour d'abord : c'est lui qui rendait la garde inopérante, et une garde juste
		// sous un mauvais type le resterait.
		$this->assertEquals(
			'bool',
			(string)new \ReflectionMethod(Offer::class, 'acceptUpdatePriceSource')->getReturnType(),
			'acceptUpdatePriceSource() doit rendre un booléen : Element::validate() ne refuse que sur === FALSE, et un FALSE typé string arrive en "" — donc vrai'
		);

		$this->assertFalse($eOfferVariant->acceptUpdatePriceSource(), 'une sous-ligne dont la famille tient le prix ne bascule pas son verrou');
		$this->assertTrue($eOfferFamily->acceptUpdatePriceSource(), 'le contrôle sait trouver : la tête qui tient le prix, elle, le bascule');

		// Et la garde est bien celle que la route pose (offer.p.php, addValidate).
		$refused = FALSE;

		try {
			$eOfferVariant->validate('acceptUpdatePriceSource');
		} catch(\NotExpectedAction) {
			$refused = TRUE;
		}

		$this->assertTrue($refused, 'et Element::validate() la refuse pour de bon');

		// L'autre moitié de la règle : une tête sans prix n'a pas de source à basculer.
		[$eProductPrincipalOwn, $eProductVariantOwn] = $this->createFamily('Courge verrou propre');
		$eCatalogOwn = $this->createCatalog('Catalogue verrou propre');

		$this->createOffers($eCatalogOwn, [0 => $eProductVariantOwn['id']], [
			'available' => [0 => ''], 'price' => [0 => 20.0], 'priceDiscount' => [0 => '']
		]);

		$this->assertFalse($this->getOffer($eCatalogOwn, $eProductPrincipalOwn)->acceptUpdatePriceSource(), 'une tête qui ne porte aucun prix ne bascule aucune source');
		$this->assertTrue($this->getOffer($eCatalogOwn, $eProductVariantOwn)->acceptUpdatePriceSource(), 'mais sa sous-ligne, qui porte le sien, le bascule');

	}

	/**
	 * « N produits » compte ce que le producteur peut vendre depuis ce catalogue.
	 *
	 * Pas les têtes de famille : elles portent un contenant, et ne se vendent pas. Le catalogue
	 * 1405 annonçait 43 pour 38.
	 */
	public function testTheCatalogueCounterCountsOnlySellableLines(): void {

		[, $eProductVariantFirst, $eProductVariantSecond] = $this->createFamily('Courge compteur');
		$eProductPlain = $this->createProductPro('Navet compteur');
		$eCatalog = $this->createCatalog('Catalogue compteur');

		$this->createOffers($eCatalog, [0 => $eProductVariantFirst['id'], 1 => $eProductVariantSecond['id'], 2 => $eProductPlain['id']], [
			'available' => [0 => '', 1 => '', 2 => ''], 'price' => [0 => 20.0, 1 => 20.0, 2 => 20.0], 'priceDiscount' => [0 => '', 1 => '', 2 => '']
		]);

		$this->assertEquals(
			4,
			Offer::model()->whereCatalog($eCatalog)->count(),
			'le contrôle sait trouver : le catalogue porte bien quatre lignes, dont la tête'
		);

		$this->assertEquals(3, OfferLib::countByCatalog($eCatalog), 'trois lignes vendables : les deux variantes et le produit ordinaire');

		$this->assertEquals(
			3,
			CatalogLib::getById($eCatalog['id'])['offers'],
			'et c\'est ce que le catalogue annonce, recalculé par CatalogLib::recalculate()'
		);

	}

	/**
	 * « Synchroniser les prix » ne descend rien sur une famille qui n'a pas de prix commun.
	 *
	 * Le geste alignait la tête sur le prix de son contenant — celui d'avant l'activation des
	 * variantes, qu'aucun écran n'édite dans ce régime — puis le descendait sur toutes les
	 * sous-lignes rattachées, en annonçant les avoir alignées sur les prix de base des produits.
	 * C'est l'étalon du catalogue 1405 : 2,70 € posés sur des variantes qui valent 4,44 €.
	 */
	public function testSynchronizingPricesLeavesAFamilyWithoutCommonPrice(): void {

		[$eProductPrincipal, $eProductVariantFirst] = $this->createFamily('Courge synchro');
		$eCatalog = $this->createCatalog('Catalogue synchro');

		// Le producteur tape un prix qui n'est celui d'aucun produit : la sous-ligne entre en OFFER.
		$this->createOffers($eCatalog, [0 => $eProductVariantFirst['id']], [
			'available' => [0 => ''], 'price' => [0 => 7.5], 'priceDiscount' => [0 => '']
		]);

		$this->assertEquals(Offer::OFFER, $this->getOffer($eCatalog, $eProductVariantFirst)['priceSource'], 'le contrôle sait trouver : la ligne a bien un prix propre à aligner');

		CatalogLib::synchronizePrices($eCatalog);

		$eOfferFamily = $this->getOffer($eCatalog, $eProductPrincipal);

		$this->assertEquals(NULL, $eOfferFamily['priceSource'], 'la tête ne prend aucune source de prix');
		$this->assertEquals(0.0, (float)$eOfferFamily['price'], 'ni le prix mort de son contenant');

		$this->assertEquals(
			20.0,
			(float)$this->getOffer($eCatalog, $eProductVariantFirst)['price'],
			'et la sous-ligne est revenue au prix de son propre produit'
		);

	}

	/**
	 * Changer le régime de prix d'une famille réaligne sa tête d'offre.
	 *
	 * Le régime décide de ce que la tête porte : sans ce réalignement, une famille passée en prix
	 * commun gardait une tête sans prix — et son `priceSource` vide faisait lever le panneau de
	 * l'offre, dont le match n'a que deux branches.
	 */
	public function testSwitchingThePriceModeRealignsTheFamilyHead(): void {

		[$eProductPrincipal, $eProductVariantFirst] = $this->createFamily('Courge regime');
		$eCatalog = $this->createCatalog('Catalogue regime');

		$this->createOffers($eCatalog, [0 => $eProductVariantFirst['id']], [
			'available' => [0 => ''], 'price' => [0 => 20.0], 'priceDiscount' => [0 => '']
		]);

		$this->assertEquals(NULL, $this->getOffer($eCatalog, $eProductPrincipal)['priceSource'], 'le contrôle sait trouver : en prix propre, la tête ne porte aucun prix');

		\product\VariantLib::unifyPrices($this->reload($eProductPrincipal));

		$eOfferFamily = $this->getOffer($eCatalog, $eProductPrincipal);

		$this->assertEquals(Offer::PRODUCT, $eOfferFamily['priceSource'], 'passée en prix commun, la tête déclare suivre le prix de son contenant');
		$this->assertEquals(20.0, (float)$eOfferFamily['price'], 'et le porte');
		$this->assertEquals(20.0, (float)$this->getOffer($eCatalog, $eProductVariantFirst)['price'], 'et sa sous-ligne rattachée le reprend');

		\product\VariantLib::separatePrices($this->reload($eProductPrincipal));

		$this->assertEquals(NULL, $this->getOffer($eCatalog, $eProductPrincipal)['priceSource'], 'revenue en prix propre, la tête n\'en porte plus');
		$this->assertEquals(20.0, (float)$this->getOffer($eCatalog, $eProductVariantFirst)['price'], 'et la sous-ligne garde la valeur qu\'elle portait');
		$this->assertEquals(Offer::PRODUCT, $this->getOffer($eCatalog, $eProductVariantFirst)['priceSource'], 'en disant désormais que ce prix est le sien');

	}

	/**
	 * Écrire le prix d'une variante depuis une sélection restreinte ne lève aucun avertissement.
	 *
	 * `ProductLib::synchronizeDependencies()` doit savoir si le prix de la ligne appartient à sa
	 * famille pour décider si l'écriture de masse l'atteint. Lire ce régime sur `$e['variantOf']`
	 * suppose une sous-sélection que ses appelants n'ont pas tous : `product/lib/Csv.l.php:167`
	 * charge `['id', 'variantOf', 'variants', 'priceMode']`, où `variantOf` n'est qu'un id. `Element`
	 * n'a pas d'`offsetGet` propre : la lecture rend NULL en émettant un avertissement, donc « prix
	 * par variante » en silence — et en dev une notice casse le JSON d'un formulaire ajax, l'import
	 * CSV en étant un.
	 */
	public function testUpdatingAVariantPriceFromARestrictedSelectionRaisesNoNotice(): void {

		[, $eProductVariantFirst] = $this->createFamily('Courge selection');
		$eCatalog = $this->createCatalog('Catalogue selection');

		$this->createOffers($eCatalog, [0 => $eProductVariantFirst['id']], [
			'available' => [0 => ''], 'price' => [0 => 20.0], 'priceDiscount' => [0 => '']
		]);

		// Le geste de l'import, dans son ordre : l'élément porte les valeurs de la ligne du fichier,
		// puis la relecture restreinte l'hydrate sur place et y réécrit `variantOf` en simple id
		// (product/lib/Csv.l.php:161-176). L'import n'appelle pas build() sur ce chemin.
		$eProduct = $this->reload($eProductVariantFirst);
		$eProduct['privatePrice'] = 9.0;

		\product\Product::model()
			->select(['id', 'variantOf', 'variants', 'priceMode'])
			->whereId($eProduct)
			->get($eProduct);

		$this->assertTrue($eProduct['variantOf']->notEmpty(), 'le contrôle sait trouver : le contenant est bien là, sous forme d\'id seul');

		$notices = [];

		set_error_handler(function(int $number, string $message) use(&$notices): bool {
			$notices[] = $message;
			return TRUE;
		});

		try {
			\product\ProductLib::update($eProduct, ['privatePrice']);
		} finally {
			restore_error_handler();
		}

		$this->assertEquals([], $notices, 'aucun avertissement PHP à l\'écriture : '.implode(' · ', $notices));
		$this->assertEquals(9.0, (float)$this->getOffer($eCatalog, $eProductVariantFirst)['price'], 'et le prix atteint bien la ligne du catalogue');

	}

	/**
	 * Passer en prix commun une famille dont le contenant n'a pas de prix sur le canal du catalogue
	 * ne touche pas les prix de ses lignes.
	 *
	 * Le régime seul ne dit pas qu'un prix commun existe : un contenant sans prix sur ce canal n'en a
	 * aucun à donner, et aucun écran ne lui en écrit un — `ProductLib::getPropertiesUpdate()` retire
	 * VARIANT_PRICE d'un contenant hors SHARED, et la bascule y descend un NULL. Répondre « la tête
	 * tient le prix de sa famille » dans cet état écrivait 0,00 € sur toutes les lignes du catalogue,
	 * en vente, et fermait les quatre portes qui auraient permis de les corriger : le panneau de la
	 * sous-ligne, celui de la tête, l'édition en ligne et « Synchroniser les prix ».
	 *
	 * Le décor est celui du geste réel : un produit vendu aux particuliers seulement, variantes
	 * activées, puis le canal professionnel ouvert sur chaque variante — un droit qu'elles ont en
	 * « prix propre à chaque variante ».
	 */
	public function testSwitchingToSharedPricesKeepsTheLinesOfAChannelTheContainerHasNoPriceOn(): void {

		[$eProductPrincipal, $eProductFirst, $eProductSecond, $eCatalog] = $this->createFamilyOnAClosedChannel('canal');

		\product\VariantLib::unifyPrices($this->reload($eProductPrincipal));

		$eOfferFamily = $this->getOffer($eCatalog, $eProductPrincipal);

		$this->assertFalse($eOfferFamily->holdsFamilyPrice(), 'la tête ne prétend pas tenir un prix que son contenant n\'a pas');
		$this->assertEquals(NULL, $eOfferFamily['priceSource'], 'et ne déclare aucune source');

		foreach([[$eProductFirst, 18.0], [$eProductSecond, 19.0]] as [$eProductVariant, $price]) {

			$eOffer = $this->getOffer($eCatalog, $eProductVariant);

			$this->assertEquals($price, (float)$eOffer['price'], 'la ligne garde le prix qu\'elle portait');
			$this->assertEquals(Offer::ACTIVE, $eOffer['status'], 'et reste en vente');
			$this->assertFalse($eOffer->followsFamilyPrice(), 'son prix ne suit aucune famille : il n\'y en a pas sur ce canal');
			$this->assertTrue($eOffer->acceptUpdatePrice(), 'et le producteur peut encore le corriger');

		}

	}

	/**
	 * Ouvrir sur le contenant un canal qu'il n'avait pas donne enfin un prix commun à sa famille, et
	 * la tête le prend au lieu de descendre celui qu'elle ne portait pas.
	 *
	 * Ce que la tête tient dépend de **deux** choses, et elles changent en deux endroits : le régime,
	 * par `VariantLib::unifyPrices()`, et le prix du contenant sur le canal, par la fiche produit.
	 * Réaligner la tête au seul changement de régime laissait le second geste descendre sur toute la
	 * famille le zéro périmé de la tête — et refermer, au passage, les quatre portes qui auraient
	 * permis de corriger les lignes.
	 */
	public function testOpeningAChannelOnTheContainerGivesItsFamilyItsCommonPrice(): void {

		[$eProductPrincipal, $eProductFirst, $eProductSecond, $eCatalog] = $this->createFamilyOnAClosedChannel('ouverture');

		\product\VariantLib::unifyPrices($this->reload($eProductPrincipal));

		$this->assertEquals(NULL, $this->getOffer($eCatalog, $eProductPrincipal)['priceSource'], 'le contrôle sait trouver : sans prix sur ce canal, la tête n\'en tient aucun');

		// Le producteur ouvre le canal professionnel sur le contenant, avec un prix : la famille a
		// désormais un prix commun.
		$eProduct = $this->reload($eProductPrincipal);

		$fw = new \FailWatch();
		$eProduct->build(['pro', 'proPrice'], ['pro' => 1, 'proPrice' => 30.0], new \PropertyList('update'));

		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		\product\ProductLib::update($eProduct, ['pro', 'proPrice']);

		$eOfferFamily = $this->getOffer($eCatalog, $eProductPrincipal);

		$this->assertTrue($eOfferFamily->holdsFamilyPrice(), 'la tête tient désormais le prix commun de sa famille');
		$this->assertEquals(30.0, (float)$eOfferFamily['price'], 'et c\'est celui du contenant, jamais le zéro qu\'elle portait');
		$this->assertEquals(Offer::PRODUCT, $eOfferFamily['priceSource'], 'en disant d\'où il vient');

		foreach([$eProductFirst, $eProductSecond] as $eProductVariant) {

			$eOffer = $this->getOffer($eCatalog, $eProductVariant);

			$this->assertEquals(30.0, (float)$eOffer['price'], 'la sous-ligne reprend le prix commun');
			$this->assertEquals(Offer::PRODUCT, $eOffer['priceSource'], 'et la source avec : deux sœurs d\'une même famille n\'en déclarent jamais deux différentes');
			$this->assertTrue($eOffer->followsFamilyPrice(), 'elle suit désormais sa famille');

		}

	}

	/**
	 * Fermer le canal sur le contenant retire à la tête le prix commun qu'elle affichait.
	 *
	 * Le pendant du cas précédent, et le même mécanisme : sans réalignement, la tête gardait son prix
	 * et sa source, et l'écran montrait trois fois « 20,00 € » pour une famille dont plus aucun
	 * produit n'avait de prix sur ce canal.
	 */
	public function testClosingAChannelOnTheContainerTakesTheCommonPriceBack(): void {

		[$eProductPrincipal, $eProductVariantFirst] = $this->createFamily('Courge fermeture', '', \product\Product::SHARED);
		$eCatalog = $this->createCatalog('Catalogue fermeture');

		$this->createOffers($eCatalog, [0 => $eProductVariantFirst['id']], [
			'available' => [0 => ''], 'price' => [0 => 20.0], 'priceDiscount' => [0 => '']
		]);

		$this->assertTrue($this->getOffer($eCatalog, $eProductPrincipal)->holdsFamilyPrice(), 'le contrôle sait trouver : la tête tient bien le prix commun avant le geste');

		// Le producteur ferme le canal particuliers sur le contenant.
		$eProduct = $this->reload($eProductPrincipal);

		$fw = new \FailWatch();
		$eProduct->build(['private', 'privatePrice'], ['private' => '', 'privatePrice' => ''], new \PropertyList('update'));

		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		\product\ProductLib::update($eProduct, ['private', 'privatePrice']);

		$eOfferFamily = $this->getOffer($eCatalog, $eProductPrincipal);

		$this->assertFalse($eOfferFamily->holdsFamilyPrice(), 'la famille n\'a plus de prix commun sur ce canal');
		$this->assertEquals(NULL, $eOfferFamily['priceSource'], 'la tête n\'en déclare plus la source');
		$this->assertEquals(0.0, (float)$eOfferFamily['price'], 'ni n\'en affiche un');

		$eOffer = $this->getOffer($eCatalog, $eProductVariantFirst);

		$this->assertEquals(20.0, (float)$eOffer['price'], 'la sous-ligne garde la valeur qu\'elle portait');
		$this->assertTrue($eOffer->acceptUpdatePrice(), 'et redevient éditable');

	}

	/**
	 * Ce que le panneau montre et ce que la liste de propriétés construit sont la **même** question.
	 *
	 * Deux gardes écrites séparément ont divergé : le panneau d'une tête sans prix rendait le champ
	 * de prix, le prix remisé et la table de paliers, que `getPropertiesUpdate()` jetait ensuite sans
	 * un mot. `Offer::hasOwnPrice()` est l'endroit unique où l'on répond, et les trois lecteurs — le
	 * panneau, la liste de propriétés et le verrou de prix — y passent tous.
	 */
	public function testTheEditPanelOffersAPriceOnlyWhenTheLineHoldsOne(): void {

		[$eProductPrincipal, $eProductFirst, , $eCatalog] = $this->createFamilyOnAClosedChannel('panneau');

		\product\VariantLib::unifyPrices($this->reload($eProductPrincipal));

		$eOfferFamily = $this->getOffer($eCatalog, $eProductPrincipal);
		$eOffer = $this->getOffer($eCatalog, $eProductFirst);

		$this->assertFalse($eOfferFamily->hasOwnPrice(), 'une tête sans prix commun n\'en détient aucun');
		$this->assertTrue($eOffer->hasOwnPrice(), 'le contrôle sait trouver : sa sous-ligne, elle, détient le sien');

		foreach(OfferLib::PRICE_PROPERTIES as $property) {
			$this->assertFalse(in_array($property, OfferLib::getPropertiesUpdate()($eOfferFamily)), $property.' est construite sur une tête qui ne détient aucun prix : le panneau l\'offrirait pour rien');
		}

		$this->assertTrue(in_array('price', OfferLib::getPropertiesUpdate()($eOffer)), 'et la sous-ligne construit bien le sien');

		// Le verrou de prix pose la même question, et il la pose par hasOwnPrice() : une garde de
		// plus, écrite ailleurs, est exactement ce qui a divergé.
		$this->assertFalse($eOfferFamily->acceptUpdatePriceSource(), 'et le verrou de prix ne se bascule pas sur une ligne sans prix');
		$this->assertTrue($eOffer->acceptUpdatePriceSource(), 'mais bien sur celle qui en détient un');

		// Les deux lecteurs d'écran posent la même question, et c'est lu dans leur source : rendre le
		// panneau ici demanderait 900 lignes de markup et tout le décor que la page prépare, alors
		// que l'invariant tient en un appel — le même argument que pour getPriceSourceWording().
		foreach(['getPriceGroup', 'getFamilyPrice', 'getVariantPrice'] as $method) {

			$this->assertTrue(
				$this->hasCall($this->readMethod(OfferUi::class, $method), 'hasOwnPrice'),
				'OfferUi::'.$method.'() ne pose plus la question de Offer::hasOwnPrice() : deux gardes écrites séparément divergent, et c\'est ainsi que le panneau d\'une tête a rendu sept champs de prix que getPropertiesUpdate() jetait ensuite sans un mot'
			);

		}

	}

	/**
	 * Une famille dont le contenant n'a pas de prix sur le canal de son catalogue, par les gestes du
	 * produit : un produit vendu aux particuliers seulement, variantes activées, puis le canal
	 * professionnel ouvert sur chaque variante — un droit qu'elles ont en « prix propre à chaque
	 * variante » (`ProductLib::getPropertiesUpdate()`), et que le contenant n'a pas.
	 *
	 * @return array [contenant, variante 1, variante 2, catalogue PRO]
	 */
	private function createFamilyOnAClosedChannel(string $suffix): array {

		$eProductFirst = $this->createProductPro('Courge '.$suffix, '', pro: FALSE);
		$eProductPrincipal = \product\VariantLib::enable($this->reload($eProductFirst), \product\Product::VARIANT);

		$this->assertTrue($eProductPrincipal->notEmpty(), 'activation des variantes refusée');
		$this->assertEquals(NULL, $this->reload($eProductPrincipal)['proPrice'], 'le contrôle sait trouver : le contenant n\'a pas de prix professionnel');

		$eProductSecond = $this->createVariant($eProductPrincipal, 'Courge '.$suffix, 'Grosse');

		foreach([$eProductFirst, $eProductSecond] as $eProductVariant) {

			$eProduct = $this->reload($eProductVariant);

			$fw = new \FailWatch();
			$eProduct->build(['pro', 'proPrice'], ['pro' => 1, 'proPrice' => 15.0], new \PropertyList('update'));

			$this->assertTrue($fw->ok(), json_encode($fw->get()));

			\product\ProductLib::update($eProduct, ['pro', 'proPrice']);

		}

		$eCatalog = $this->createCatalog('Catalogue '.$suffix, Catalog::PRO);

		$this->createOffers($eCatalog, [0 => $eProductFirst['id'], 1 => $eProductSecond['id']], [
			'available' => [0 => '', 1 => ''], 'price' => [0 => 18.0, 1 => 19.0], 'priceDiscount' => [0 => '', 1 => '']
		]);

		$this->assertEquals(18.0, (float)$this->getOffer($eCatalog, $eProductFirst)['price'], 'le contrôle sait trouver : les deux lignes portent bien le prix tapé');
		$this->assertEquals(19.0, (float)$this->getOffer($eCatalog, $eProductSecond)['price']);

		return [$eProductPrincipal, $eProductFirst, $eProductSecond, $eCatalog];

	}

	/**
	 * Activer les variantes sur un produit déjà au catalogue lui donne sa tête, et l'offre existante
	 * devient celle de la première variante.
	 *
	 * Le geste réel, et non un décor : `VariantLib::enable()` garde l'id du produit et fait naître un
	 * contenant au-dessus, si bien que l'offre du catalogue reste attachée à ce qui est devenu la
	 * première variante. Sans tête, la famille n'existait pas au catalogue, et la variante suivante
	 * n'y serait jamais entrée (décidé le 2026-09-07 — « créer la tête et descendre l'offre »).
	 */
	public function testEnablingVariantsOnAProductAlreadyAtCatalogueCreatesItsHead(): void {

		$eProduct = $this->createProductPro('Courge deja au catalogue');
		$eCatalog = $this->createCatalog('Catalogue avant activation');

		$this->createOffers($eCatalog, [0 => $eProduct['id']], [
			'available' => [0 => ''], 'price' => [0 => 20.0], 'priceDiscount' => [0 => '']
		]);

		// Le producteur a réglé sa ligne avant d'activer les variantes : c'est ce que le geste ne doit
		// pas lui reprendre. Réglée par le panneau (offer.p.php doUpdate), donc par la liste de
		// propriétés puis build(), et non posée à la main.
		$eOfferSet = $this->getOffer($eCatalog, $eProduct);

		$fw = new \FailWatch();
		$eOfferSet->build(OfferLib::getPropertiesUpdate()($eOfferSet), [
			'promotion' => Offer::NEW, 'limitMin' => 2.0, 'limitMax' => 6.0
		], new \PropertyList('update'));

		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		OfferLib::update($eOfferSet, ['promotion', 'limitMin', 'limitMax']);

		$eOfferBefore = $this->getOffer($eCatalog, $eProduct);

		$this->assertTrue($eOfferBefore->notEmpty(), 'le produit est bien au catalogue avant le geste');
		$this->assertTrue($eOfferBefore['variantOf']->empty(), 'et n\'a évidemment pas de famille');

		$eProductPrincipal = \product\VariantLib::enable($this->reload($eProduct), \product\Product::VARIANT);

		$this->assertTrue($eProductPrincipal->notEmpty(), 'activation refusée');

		$eOfferFamily = $this->getOffer($eCatalog, $eProductPrincipal);

		// Une offre posée sur un contenant ne peut être qu'une tête : l'existence suffit à le dire, et
		// s'arrêter ici laisse l'échec se lire comme un échec plutôt que comme une exception.
		$this->assertTrue($eOfferFamily->notEmpty(), 'la tête est née dans le catalogue où le produit était');

		$eOfferAfter = $this->getOffer($eCatalog, $eProduct);

		$this->assertEquals($eOfferBefore['id'], $eOfferAfter['id'], 'c\'est la même offre, descendue sur la variante');
		$this->assertEquals($eOfferFamily['id'], $eOfferAfter['variantOf']['id'], 'rattachée à sa nouvelle famille');

		// La tête hérite de ce que la famille porte, et de cela seulement. Les limitations de
		// commande restent sur la ligne qui se vend : le producteur les avait posées sur un produit
		// qui devient une variante, elles y restent, et le contenant n'en prend aucune.
		$this->assertEquals(Offer::NEW, $eOfferFamily['promotion'], 'la promotion a suivi sur la tête');
		$this->assertEquals(NULL, $eOfferFamily['limitMin'], 'le minimum de commande, non : une tête ne borne aucune quantité');
		$this->assertEquals(NULL, $eOfferFamily['limitMax'], 'le maximum non plus');
		$this->assertEquals(2.0, (float)$eOfferAfter['limitMin'], 'et la sous-ligne le porte toujours, sans rien perdre');
		$this->assertEquals(6.0, (float)$eOfferAfter['limitMax'], 'son maximum aussi');

		// Et la conséquence qui motivait la décision : la variante suivante entre bien au catalogue.
		$eProductVariantNew = new \product\Product([
			'structure' => $this->eStructure,
			'status' => \product\Product::ACTIVE,
			'variantOf' => $this->reload($eProductPrincipal),
			'unit' => new \product\Unit(),
			'duplicateOf' => new \product\Product(),
			'cProductVariant' => new \Collection(),
			'offerStatus' => Offer::ACTIVE
		]);

		$fw = new \FailWatch();

		$eProductVariantNew->build(\product\ProductLib::getPropertiesCreate()($eProductVariantNew), [
			'variantOf' => $eProductPrincipal['id'],
			'profile' => \product\Product::PLANT,
			'name' => 'Courge deja au catalogue', 'reference' => '', 'unit' => $this->getUnitKg()['id'],
			'compositionVisibility' => '', 'variety' => 'Grosse', 'packaging' => '',
			'ingredients' => '', 'frozen' => '', 'allergens' => '',
			'additional' => '', 'description' => '', 'duplicateOf' => '',
			'pro' => 1, 'private' => 1, 'proOrPrivate' => '',
			'proPrice' => 15.0, 'proPriceDiscount' => '', 'proPackaging' => '', 'privatePrice' => 20.0,
			'privatePriceDiscount' => '', 'proOrPrivatePrice' => '', 'discountable' => 1
		], new \PropertyList('create'));

		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		\product\ProductLib::create($eProductVariantNew);

		$this->assertTrue(
			$this->getOffer($eCatalog, $eProductVariantNew)->notEmpty(),
			'la variante suivante rejoint le catalogue, ce que l\'absence de tête empêchait'
		);

	}

	/**
	 * La tête naît de la ligne qui entre, et non du contenant — sur le chemin quotidien aussi.
	 *
	 * L'inversion avait été posée sur « Activer les variantes » et pas sur le panneau d'ajout, qui est
	 * pourtant le chemin de tous les jours : la tête y annonçait le prix du contenant, que ses propres
	 * sous-lignes ne portaient pas, et aucune ne se rattachait.
	 */
	public function testTheHeadIsBornFromTheEnteringLineAndNotFromTheContainer(): void {

		[$eProductPrincipal, $eProductVariantFirst, $eProductVariantSecond] = $this->createFamily('Courge prix du panneau', '', \product\Product::SHARED);
		$eCatalog = $this->createCatalog('Catalogue prix du panneau');

		// Le producteur tape un prix qui n'est celui d'aucun des deux produits.
		$this->createOffers($eCatalog, [0 => $eProductVariantFirst['id'], 1 => $eProductVariantSecond['id']], [
			'available' => [0 => '', 1 => ''], 'price' => [0 => 7.5, 1 => 7.5], 'priceDiscount' => [0 => '', 1 => '']
		]);

		$eOfferFamily = $this->getOffer($eCatalog, $eProductPrincipal);

		$this->assertEquals(7.5, (float)$eOfferFamily['price'], 'la tête porte le prix tapé dans le panneau');
		$this->assertTrue(
			(float)$this->reload($eProductPrincipal)['privatePrice'] !== 7.5,
			'le contrôle sait trouver : ce prix n\'est pas celui du contenant'
		);

		$this->assertEquals($eOfferFamily['id'], $this->getOffer($eCatalog, $eProductVariantFirst)['variantOf']['id'], 'la première sous-ligne se rattache à elle');
		$this->assertEquals($eOfferFamily['id'], $this->getOffer($eCatalog, $eProductVariantSecond)['variantOf']['id'], 'la seconde aussi');

	}

	/**
	 * Aucune tête ne naît dans un catalogue supprimé.
	 *
	 * Un catalogue supprimé garde ses offres ; y faire naître une tête peuplerait une tombe que
	 * l'écran ne montre jamais.
	 */
	public function testNoHeadIsBornInADeletedCatalogue(): void {

		$eProduct = $this->createProductPro('Courge deux catalogues');

		$eCatalogLive = $this->createCatalog('Catalogue vivant');
		$eCatalogDead = $this->createCatalog('Catalogue supprime');

		$this->createOffers($eCatalogLive, [0 => $eProduct['id']], [
			'available' => [0 => ''], 'price' => [0 => 20.0], 'priceDiscount' => [0 => '']
		]);
		$this->createOffers($eCatalogDead, [0 => $eProduct['id']], [
			'available' => [0 => ''], 'price' => [0 => 20.0], 'priceDiscount' => [0 => '']
		]);

		CatalogLib::delete(CatalogLib::getById($eCatalogDead['id']));

		$eProductPrincipal = \product\VariantLib::enable($this->reload($eProduct), \product\Product::VARIANT);

		$this->assertTrue($eProductPrincipal->notEmpty(), 'activation refusée');

		$this->assertTrue(
			$this->getOffer($eCatalogLive, $eProductPrincipal)->notEmpty(),
			'le contrôle sait trouver : le catalogue vivant, lui, reçoit sa tête'
		);
		$this->assertTrue(
			$this->getOffer($eCatalogDead, $eProductPrincipal)->empty(),
			'le catalogue supprimé n\'en reçoit aucune'
		);
		$this->assertTrue(
			$this->getOffer($eCatalogDead, $eProduct)['variantOf']->empty(),
			'et son offre n\'est rattachée à rien'
		);

	}

	/**
	 * La tête naît dans l'état de la ligne qu'elle coiffe : une offre hors vente ne fait pas une
	 * famille en vente.
	 */
	public function testAHeadBornOverAnInactiveLineIsInactive(): void {

		$eProduct = $this->createProductPro('Courge hors vente');
		$eCatalog = $this->createCatalog('Catalogue hors vente');

		$this->createOffers($eCatalog, [0 => $eProduct['id']], [
			'available' => [0 => ''], 'price' => [0 => 20.0], 'priceDiscount' => [0 => '']
		]);

		// Rejoue offer.p.php doUpdateStatus, qui construit `status` plutôt que de le poser.
		$eOffer = $this->getOffer($eCatalog, $eProduct);

		$fw = new \FailWatch();
		$eOffer->build(['status'], ['status' => Offer::INACTIVE], new \PropertyList('update'));

		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		OfferLib::update($eOffer, ['status']);

		$eProductPrincipal = \product\VariantLib::enable($this->reload($eProduct), \product\Product::VARIANT);

		$this->assertEquals(
			Offer::INACTIVE,
			$this->getOffer($eCatalog, $eProductPrincipal)['status'],
			'la tête reprend l\'état de sa ligne'
		);

	}

	/**
	 * Une tête de famille ne porte pas de colisage : elle ne vend rien.
	 *
	 * Le champ était offert par le panneau et enregistré en base, sans être affiché ni propagé nulle
	 * part.
	 */
	public function testAFamilyHeadCarriesNoPackaging(): void {

		[$eProductPrincipal, $eProductVariantFirst] = $this->createFamily();
		$eCatalog = $this->createCatalog('Catalogue colisage', Catalog::PRO);

		$this->createOffers($eCatalog, [0 => $eProductVariantFirst['id']], [
			'available' => [0 => ''], 'price' => [0 => 15.0], 'priceDiscount' => [0 => '']
		]);

		$eOfferFamily = $this->getOffer($eCatalog, $eProductPrincipal);
		$eOfferVariant = $this->getOffer($eCatalog, $eProductVariantFirst);

		$this->assertFalse(
			in_array('packaging', OfferLib::getPropertiesUpdate()($eOfferFamily)),
			'la tête ne construit pas de colisage'
		);
		$this->assertTrue(
			in_array('packaging', OfferLib::getPropertiesUpdate()($eOfferVariant)),
			'le contrôle sait trouver : une ligne qui se vend en porte un'
		);

		// Et la naissance elle-même, pas seulement la liste de propriétés : une ligne qui entre avec
		// son colisage ne doit pas le passer à sa tête. Sans ce volet, rendre `packaging` à
		// createFamilyFrom() laissait la suite entièrement verte, aucune ligne de la suite n'en
		// portant jamais à sa naissance.
		[$eProductPrincipalOther, $eProductVariantOther] = $this->createFamily('Courge colisage', '4');
		$eCatalogOther = $this->createCatalog('Catalogue colisage naissance', Catalog::PRO);

		$this->createOffers($eCatalogOther, [0 => $eProductVariantOther['id']], [
			'available' => [0 => ''], 'price' => [0 => 15.0], 'priceDiscount' => [0 => '']
		]);

		$this->assertEquals(
			4.0,
			(float)$this->getOffer($eCatalogOther, $eProductVariantOther)['packaging'],
			'la ligne qui entre porte son colisage'
		);
		$this->assertEquals(
			NULL,
			$this->getOffer($eCatalogOther, $eProductPrincipalOther)['packaging'],
			'et la tête née au-dessus n\'en a repris aucun'
		);

	}

	/**
	 * Une variante née après coup n'entre pas non plus dans un catalogue supprimé.
	 *
	 * Le filtre existait sur le chemin de « Activer les variantes » et pas sur celui-ci : monter une
	 * famille, supprimer le catalogue, ajouter une variante, et l'offre neuve était écrite dans la
	 * tombe.
	 */
	public function testANewVariantDoesNotEnterADeletedCatalogue(): void {

		[$eProductPrincipal, $eProductVariantFirst] = $this->createFamily();

		$eCatalogLive = $this->createCatalog('Catalogue vivant variante');
		$eCatalogDead = $this->createCatalog('Catalogue supprime variante');

		$this->createOffers($eCatalogLive, [0 => $eProductVariantFirst['id']], [
			'available' => [0 => ''], 'price' => [0 => 20.0], 'priceDiscount' => [0 => '']
		]);
		$this->createOffers($eCatalogDead, [0 => $eProductVariantFirst['id']], [
			'available' => [0 => ''], 'price' => [0 => 20.0], 'priceDiscount' => [0 => '']
		]);

		// Sans ce témoin, l'assertion finale est satisfaite par l'absence de sujet : un catalogue qui
		// n'a jamais reçu de tête ne peut de toute façon pas en donner une à la variante suivante.
		$this->assertTrue(
			$this->getOffer($eCatalogDead, $eProductPrincipal)->notEmpty(),
			'le contrôle sait trouver : le catalogue portait bien une tête avant d\'être supprimé'
		);

		CatalogLib::delete(CatalogLib::getById($eCatalogDead['id']));

		$eProductVariantNew = new \product\Product([
			'structure' => $this->eStructure,
			'status' => \product\Product::ACTIVE,
			'variantOf' => $this->reload($eProductPrincipal),
			'unit' => new \product\Unit(),
			'duplicateOf' => new \product\Product(),
			'cProductVariant' => new \Collection(),
			'offerStatus' => Offer::ACTIVE
		]);

		$fw = new \FailWatch();

		$eProductVariantNew->build(\product\ProductLib::getPropertiesCreate()($eProductVariantNew), [
			'variantOf' => $eProductPrincipal['id'],
			'profile' => \product\Product::PLANT,
			'name' => 'Courge test', 'reference' => '', 'unit' => $this->getUnitKg()['id'],
			'compositionVisibility' => '', 'variety' => 'Nouvelle', 'packaging' => '',
			'ingredients' => '', 'frozen' => '', 'allergens' => '',
			'additional' => '', 'description' => '', 'duplicateOf' => '',
			'pro' => 1, 'private' => 1, 'proOrPrivate' => '',
			'proPrice' => 15.0, 'proPriceDiscount' => '', 'proPackaging' => '', 'privatePrice' => 20.0,
			'privatePriceDiscount' => '', 'proOrPrivatePrice' => '', 'discountable' => 1
		], new \PropertyList('create'));

		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		\product\ProductLib::create($eProductVariantNew);

		$this->assertTrue(
			$this->getOffer($eCatalogLive, $eProductVariantNew)->notEmpty(),
			'le contrôle sait trouver : elle entre bien dans le catalogue vivant'
		);
		$this->assertTrue(
			$this->getOffer($eCatalogDead, $eProductVariantNew)->empty(),
			'et pas dans le catalogue supprimé'
		);

	}

	/** Le panneau d'ajout range les variantes sous leur famille et dit où chacune commence. */
	public function testTheAddPanelGroupsVariantsUnderTheirFamily(): void {

		[$eProductPrincipal, $eProductVariantFirst, $eProductVariantSecond] = $this->createFamily();

		$cProduct = \product\ProductLib::orderByFamily(\product\ProductLib::getForType($this->eStructure, Catalog::PRIVATE));

		$this->assertFalse($cProduct->offsetExists($eProductPrincipal['id']), 'le contenant reste hors de la liste');

		$positions = [];

		foreach($cProduct as $eProduct) {
			$positions[] = $eProduct['id'];
		}

		$first = array_search($eProductVariantFirst['id'], $positions);
		$second = array_search($eProductVariantSecond['id'], $positions);

		$this->assertEquals(1, abs($first - $second), 'les deux variantes se suivent');
		$this->assertEquals($eProductPrincipal['id'], $cProduct[$eProductVariantFirst['id']]['eProductFamily']['id']);
		$this->assertEquals($eProductPrincipal['id'], $cProduct[$eProductVariantSecond['id']]['eProductFamily']['id']);
		$this->assertTrue($cProduct[$eProductVariantFirst['id']]['variantPosition'] < $cProduct[$eProductVariantSecond['id']]['variantPosition'], 'rangées dans l\'ordre de la fiche produit');

	}

	/**
	 * Ce qu'une tête de famille fait de chaque colonne de `Offer` : elle la tient pour toute la
	 * famille, la laisse à chaque ligne, ou ne la porte pas du tout.
	 *
	 * Le risque de cette fonctionnalité n'est pas d'oublier une règle, c'est qu'une autre session
	 * ajoute une colonne à `Offer` des semaines plus tard sans savoir que les familles existent :
	 * quatre l'ont été le 2026-09-07 (variantOf, priceSteps, limitShops, excludeShops), et une
	 * cinquième, preparationDelay, y est née et repartie le même jour. La
	 * colonne naîtrait alors sur son défaut au-dessus d'une ligne qui en porte une autre, sans
	 * erreur nulle part. Une consigne écrite ne l'attraperait pas — celui qui ajoute la colonne ne
	 * lit pas ce fichier ; ce contrôle, lui, si.
	 *
	 * Quatre endroits décident du sort d'une même colonne sans qu'aucun appel ne les relie :
	 * OfferLib::FAMILY_PROPERTIES, qui dit ce que la tête recopie sur ses sous-lignes ;
	 * OfferLib::getPropertiesUpdate(), qui dit ce qu'une sous-ligne rattachée peut encore
	 * construire ; et les deux fabriques jumelles OfferLib::createFamilyFrom() et
	 * OfferLib::createByVariant(), qui disent ce qu'une offre emporte à sa naissance. Le colisage
	 * l'a montré le 2026-09-07 : fermé côté panneau, ouvert côté naissance, et les 165 cas de la
	 * suite sont restés verts.
	 *
	 * La valeur d'une entrée n'est lue par personne, elle est là pour le lecteur : seule la
	 * présence de la clé est comparée au modèle et aux deux méthodes.
	 */
	const REGIME_FAMILY = [

		// Les quatre colonnes du prix ne descendent que si le régime du contenant rend le prix commun
		// (décidé le 2026-09-07) : OfferLib::getFamilyProperties() les retire sinon, et la tête n'en
		// porte aucune. Elles restent déclarées ici parce que c'est le seul régime qu'elles peuvent
		// avoir quand elles descendent — une colonne du prix ne reste jamais à la ligne sous un prix
		// commun. Le contrôle de leur conditionnement est dans assertRegimesAgainstUpdateProperties(),
		// qui rejoue les deux régimes.
		'price' => 'le prix commun de la famille, celui que le producteur a tapé dans le panneau',
		'priceInitial' => 'le prix barré va avec le prix',
		'priceSource' => 'd\'où vient le prix commun, quand la famille en tient un ; une tête qui n\'en tient aucun ne déclare aucune source, et une sous-ligne qui garde le sien déclare le sien — une ligne ne peut pas désigner une source de prix qu\'elle ne suit pas',
		'priceSteps' => 'les paliers suivent le prix',
		'promotion' => 'une promotion vaut pour tous les formats',
		'promotionCustom' => 'le libellé de la promotion va avec elle',
		'limitCustomers' => 'le ciblage clients vaut pour tous les formats',
		'limitGroups' => 'idem, par groupe de clients',
		'excludeCustomers' => 'idem, en exclusion',
		'excludeGroups' => 'idem',
		'limitShops' => 'les boutiques où la famille se montre',
		'excludeShops' => 'idem, en exclusion',

	];

	/** Ce que chaque ligne garde en propre, la tête comprise. */
	const REGIME_LINE = [

		// Descendues du régime famille le 2026-09-08 sur arbitrage : ce qui borne une
		// quantité commandée appartient à la ligne qui se vend, et une tête ne se vend pas. Deux
		// variantes d'une même famille n'ont pas le même seuil, un colis de 500 g et un de 250 g ne
		// se commandant pas par les mêmes multiples. Le ciblage clients et le choix des boutiques
		// sont restés à la famille : ils disent à qui et où elle se montre, pas combien on en prend.
		'limitMin' => 'le minimum de commande est propre à chaque variante',
		'limitMax' => 'idem pour le maximum',
		'limitStartAt' => 'la période de disponibilité est propre à chaque variante',
		'limitEndAt' => 'idem',

		'id' => 'la clé',
		'createdAt' => 'posé par le moteur',
		'structure' => 'la tête naît dans la structure de sa ligne',
		'type' => 'le type du catalogue : le même pour toute la famille, mais porté ligne par ligne',
		'catalog' => 'une tête par catalogue, dans celui de sa ligne',
		'date' => 'une tête vit dans le même conteneur que sa ligne, et une famille ne naît que sous un catalogue : la garde qui le dit est contrôlée par assertRegimesAgainstFamilyBirth(), pour que ce régime soit rejugé le jour où une tête naîtra sous un créneau de boutique',
		'shop' => 'idem',
		'product' => 'la seule colonne qui distingue la tête de sa ligne, le contenant contre la variante',
		'status' => 'hors FAMILY_PROPERTIES par décision du 2026-09-07 : éteindre une variante seule doit rester possible. La tête naît dans l\'état de sa ligne, puis l\'interrupteur cascade par un geste explicite (offer.p.php)'

	];

	/** Ce qu'une tête ne porte jamais : elle ne se vend pas, et rien ne pend d'elle vers le haut. */
	const REGIME_NONE = [

		'packaging' => 'un colisage de 500 g n\'est pas celui d\'un 250 g, et une tête ne se vend pas',
		'available' => 'le stock personnalisé du catalogue se compte par format',
		'variantOf' => 'le rattachement pend d\'une tête, une tête n\'en porte pas'

	];

	/** Les colonnes que le moteur pose lui-même : createFamilyFrom() ne les nomme donc pas. */
	const PROPERTIES_ENGINE = ['id', 'createdAt'];

	/**
	 * Quatrième endroit qui décide : la porteuse d'affichage d'une famille en boutique.
	 *
	 * OfferLib::getFamilyCarrier() assemble une Offer sans jamais l'écrire, pour tenir la carte de
	 * famille dans une liste de boutique. Ce n'est pas une naissance et elle n'a donc pas à décider
	 * du sort des 28 colonnes — mais elle décide de ce qu'elle **porte**, et c'est là qu'est le
	 * risque : une colonne qu'elle ne porte pas ne se voit nulle part dans OfferLib, elle se voit
	 * chez son lecteur. Collection::reindex() lève sur une clé absente (framework/core/Data.php),
	 * si bien qu'une porteuse incomplète ne rend pas une page fausse, elle jette une exception —
	 * `catalog`, lu par OfferLib::applyIndexing() sur une boutique partagée par rayon, l'a montré
	 * avant même d'être écrite.
	 *
	 * Ce volet-ci ne peut pas attraper cela seul : aucune déclaration ne sait ce qu'un appelant
	 * lira demain. Il tient l'autre moitié — que ce qui est déclaré soit posé et que ce qui est posé
	 * soit déclaré — et c'est shop\PublicTest qui tient la première, en faisant passer une
	 * boutique réelle par applyIndexing() dans ses deux régimes.
	 *
	 * `cOfferVariant` n'y figure pas : ce n'est pas une colonne de `Offer` mais la collection que le
	 * rangement accroche, et le contrôle en sens inverse ne balaie que les colonnes du modèle.
	 *
	 * ⚠️ **Ce volet ne voit que la fabrique, et deux autres endroits écrivent sur la porteuse depuis
	 * le 2026-09-10** : la passe qui suit le tri dans `OfferLib::reorderVariants()`, qui arrête
	 * `catalog`, `promotion` et `promotionCustom` sur la tête du catalogue que la carte occupe, et
	 * `OfferLib::findAvailable()`, qui déplace la mise en avant sur la variante restée seule quand la
	 * famille se rend en carte ordinaire. Une colonne ajoutée là serait invisible à cet inventaire :
	 * `countPropertiesPosed()` compte des littéraux dans un tableau, et une écriture de la forme
	 * `$eOfferCarrier['colonne'] = …` se lit comme un accès, qu'il soustrait. L'étendre demande un
	 * second compteur, celui des colonnes **assignées** ; c'est un chantier, pas une ligne.
	 */
	const CARRIER_PROPERTIES = [

		'product' => 'le contenant, seule raison d\'être de la porteuse : c\'est lui qui donne à la carte son nom, sa photo et sa catégorie',
		'structure' => 'celle de ses variantes, que la boutique partagée lit pour filtrer par producteur',
		'type' => 'le canal du catalogue, que OfferUi::getTaxes() lit sur la carte pour savoir si le prix s\'affiche TTC : il est le même pour toute la famille, et la porteuse le prend sur ses variantes',
		'catalog' => 'celui de ses variantes, pris sur la première d\'entre elles : applyIndexing() en tire le rayon de la carte sur une boutique partagée par rayon, et un catalogue vide y rangerait la famille dans « Autres », loin des variantes qu\'elle regroupe. Un élément vide ne lève pas, il rend NULL, et c\'est bien ce qui rend le défaut silencieux',
		'promotion' => 'celle de la tête, et d\'elle seule : la mise en avant est une FAMILY_PROPERTIES, elle vaut pour la famille entière, et la carte doit la montrer même quand la recopie descendante n\'a jamais atteint les variantes — 23 offres de variante n\'ont aucun lien vers la leur. Prise sur une variante, elle ferait remonter sur toute la famille une mise en avant posée sur un seul format ; laissée à NONE, elle rendait la carte incapable d\'en montrer aucune. Le tri de getByDate() lit cette colonne sur chaque entrée de premier niveau, une porteuse sans tête la porte donc à NONE plutôt que de l\'omettre',
		'promotionCustom' => 'le libellé va avec la promotion : OfferUi::getPromotion() le déréférence dès que la tête porte CUSTOM, et une porteuse qui ne l\'aurait pas ferait lever le rendu de la carte au lieu de l\'afficher',

	];

	/**
	 * `variantOf` ne se construit pas, et le jour où elle se construira il lui faudra un `.check`.
	 *
	 * Le geste qui la postait est parti le 2026-09-08 (arbitrage : « cette option de détachement de la
	 * famille ne devrait jamais exister »), et son `variantOf.check` avec lui, parce qu'un
	 * `setCallback()` sur une propriété absente des deux listes est du code mort. La branche qui
	 * **écrit**, elle, est restée (`OfferLib::update()`), et elle recopie sur la ligne tout ce que la
	 * tête désignée tient. Remettre `variantOf` dans une liste sans rendre le `.check` ferait donc
	 * accepter n'importe quel id d'offre : plus de contrôle de structure ni de catalogue, et les
	 * valeurs d'une famille étrangère écrites sur la ligne, sans erreur nulle part.
	 *
	 * Ce contrôle est un inventaire et non un comportement : celui qui remettra la colonne dans la
	 * liste ne lira pas ce fichier, mais il le fera rougir.
	 */
	public function testTheAttachmentColumnIsNeverBuiltWithoutItsCheck(): void {

		// Un témoin par méthode gardée, et un littéral que chacune contient à coup sûr : sans lui, une
		// méthode renommée ou vidée laisserait le contrôle au vert sans rien avoir gardé.
		$guarded = [
			'getPropertiesCreate' => 'catalog',
			'getPropertiesUpdate' => 'packaging'
		];

		foreach($guarded as $method => $witness) {

			$source = $this->readMethod(OfferLib::class, $method);

			$this->assertTrue(
				str_contains($source, '\''.$witness.'\''),
				'OfferLib::'.$method.'() ne contient plus le littéral \''.$witness.'\' : la méthode a été renommée, vidée ou remaniée, et le contrôle ci-dessous ne garde plus rien'
			);

			$this->assertEquals(
				0,
				$this->countPropertiesPosed($source, 'variantOf'),
				'OfferLib::'.$method.'() construit de nouveau `variantOf` : rendez à Offer::build() son callback `variantOf.check` (tête de sa propre famille, dans son propre catalogue) et son message dans product/ui/Alert.u.php, sans quoi un id d\'offre quelconque est accepté'
			);

		}

		// Le compteur sait trouver, sur une méthode qui pose bien la colonne dans un littéral.
		$this->assertEquals(
			1,
			$this->countPropertiesPosed($this->readMethod(OfferLib::class, 'createFamilyFrom'), 'variantOf'),
			'le témoin ne compte plus `variantOf` comme posée dans OfferLib::createFamilyFrom() : le compteur ou la méthode a changé, et le contrôle ci-dessus ne prouve plus rien'
		);

	}

	/**
	 * Combien de fois cette source **pose** cette propriété, par opposition à la lire.
	 *
	 * Total des occurrences du littéral, moins les accès tableau. Un accès est précédé d'une variable
	 * ou du crochet fermant du maillon précédent (`$e['product']['variantOf']`), un littéral de
	 * tableau ne l'est pas. Compter les deux et soustraire est le seul discriminant qui n'ait pas de
	 * position aveugle : une garde `(?<!\[)` écarte aussi `['variantOf', 'packaging']`, où la
	 * propriété est en tête de liste, c'est-à-dire la forme la plus probable.
	 *
	 * ⚠️ Limite qu'aucune sentinelle textuelle ne franchit : une propriété ajoutée par une constante
	 * ou par une variable n'apparaît pas sous forme de littéral et ne se compte pas ici.
	 */
	private function countPropertiesPosed(string $source, string $property): int {

		$literal = '\''.preg_quote($property, '/').'\'';

		return (
			preg_match_all('/'.$literal.'/', $source)
			- preg_match_all('/(?:\$\w+|\])\s*\[\s*'.$literal.'\s*\]/', $source)
		);

	}

	/**
	 * Toute colonne de `Offer` déclare-t-elle son régime de famille, et les quatre endroits qui en
	 * décident disent-ils la même chose qu'elle ?
	 *
	 * Le test échoue en nommant la colonne, dans les deux sens : une colonne apparue depuis, et une
	 * déclaration devenue fausse parce que la colonne a disparu.
	 */
	public function testEveryOfferPropertyDeclaresItsFamilyRegime(): void {

		$regimes = self::REGIME_FAMILY + self::REGIME_LINE + self::REGIME_NONE;

		$this->assertEquals(
			count(self::REGIME_FAMILY) + count(self::REGIME_LINE) + count(self::REGIME_NONE),
			count($regimes),
			'une colonne est rangée dans deux régimes'
		);

		$properties = Offer::model()->getProperties();

		$this->assertTrue(count($properties) > 20, 'le modèle a bien été lu ('.count($properties).' colonnes trouvées)');

		foreach($properties as $property) {
			$this->assertTrue(array_key_exists($property, $regimes), $property.' ne dit pas ce qu\'une tête de famille en fait : la ranger dans REGIME_FAMILY (la tête la tient pour toute la famille), REGIME_LINE (chaque ligne garde la sienne) ou REGIME_NONE (une tête n\'en porte pas), puis la porter dans OfferLib::FAMILY_PROPERTIES et OfferLib::createFamilyFrom() selon le régime choisi');
		}

		foreach(array_keys($regimes) as $property) {
			$this->assertTrue(in_array($property, $properties), $property.' est rangée dans un régime mais n\'existe plus sur Offer');
		}

		foreach(self::PROPERTIES_ENGINE as $property) {
			$this->assertTrue(array_key_exists($property, self::REGIME_LINE), $property.' est posée par le moteur : son régime ne peut être que « reste sur la ligne »');
		}

		$this->assertRegimesAgainstFamilyProperties();
		$this->assertRegimesAgainstFamilyBirth();
		$this->assertRegimesAgainstUpdateProperties();
		$this->assertRegimesAgainstDisplayCarrier();

	}

	/**
	 * Quatrième endroit qui décide : ce que la porteuse d'affichage porte, confronté à son source.
	 *
	 * Dans les deux sens, sans quoi le contrôle ne peut pas se contredire : une colonne déclarée que
	 * la méthode ne pose pas, et une colonne posée que rien ne déclare.
	 */
	private function assertRegimesAgainstDisplayCarrier(): void {

		$source = $this->readMethod(OfferLib::class, 'getFamilyCarrier');

		if($source === '') {
			return;
		}

		// Elle ne naît pas, et c'est ce qui la sépare des deux fabriques de tête. Privée pour que
		// l'inventaire de ses appelants soit exhaustif, comme celui de createFamilyFrom().
		$this->assertFalse(
			new \ReflectionMethod(OfferLib::class, 'getFamilyCarrier')->isPublic(),
			'OfferLib::getFamilyCarrier() doit rester privée : c\'est ce qui borne ses appelants à OfferLib et rend l\'inventaire ci-dessous exhaustif'
		);

		$this->assertEquals(
			['reorderVariants'],
			$this->readCallers(OfferLib::class, 'getFamilyCarrier'),
			'les appelants de OfferLib::getFamilyCarrier() ont changé : la porteuse est un objet d\'affichage, jamais écrit, et un appelant de plus demande de vérifier qu\'il ne la fait pas naître'
		);

		foreach(['create', 'update', 'insert'] as $write) {
			$this->assertFalse(
				$this->hasCall($source, $write),
				'OfferLib::getFamilyCarrier() appelle '.$write.'() : la porteuse d\'affichage ne s\'écrit pas, et une tête qui naîtrait ici échapperait au régime que createFamilyFrom() applique'
			);
		}

		$this->assertEquals(
			0,
			$this->countPropertiesPosed($source, 'id'),
			'OfferLib::getFamilyCarrier() pose `id` : une porteuse sans identifiant est ce qui garantit qu\'aucune écriture ne la prendra pour une offre réelle'
		);

		$properties = Offer::model()->getProperties();

		foreach(self::CARRIER_PROPERTIES as $property => $reason) {

			$this->assertTrue(
				in_array($property, $properties),
				$property.' est déclarée portée par la porteuse d\'affichage mais n\'existe plus sur Offer'
			);

			$this->assertEquals(
				1,
				$this->countPropertiesPosed($source, $property),
				$property.' est déclarée dans CARRIER_PROPERTIES mais OfferLib::getFamilyCarrier() ne la pose pas : la porteuse arriverait sans elle chez ses lecteurs, et Collection::reindex() lève sur une clé absente'
			);

		}

		foreach($properties as $property) {

			if(array_key_exists($property, self::CARRIER_PROPERTIES)) {
				continue;
			}

			$this->assertEquals(
				0,
				$this->countPropertiesPosed($source, $property),
				$property.' est posée par OfferLib::getFamilyCarrier() sans figurer dans CARRIER_PROPERTIES : dire pourquoi la porteuse en a besoin, ou la retirer'
			);

		}

	}

	/** Premier endroit qui décide : ce que la tête recopie sur ses sous-lignes à chaque écriture. */
	private function assertRegimesAgainstFamilyProperties(): void {

		foreach(array_keys(self::REGIME_FAMILY) as $property) {
			$this->assertTrue(in_array($property, OfferLib::FAMILY_PROPERTIES), $property.' est déclarée descendre sur la famille mais est absente de OfferLib::FAMILY_PROPERTIES : la tête ne la recopierait sur aucune sous-ligne');
		}

		foreach(OfferLib::FAMILY_PROPERTIES as $property) {
			$this->assertTrue(array_key_exists($property, self::REGIME_FAMILY), $property.' est dans OfferLib::FAMILY_PROPERTIES sans être déclarée descendre sur la famille');
		}

		foreach([...array_keys(self::REGIME_LINE), ...array_keys(self::REGIME_NONE)] as $property) {
			$this->assertFalse(in_array($property, OfferLib::FAMILY_PROPERTIES), $property.' ne descend pas sur la famille mais figure dans OfferLib::FAMILY_PROPERTIES : la tête l\'écraserait sur chaque sous-ligne rattachée');
		}

		// Les colonnes que le régime du contenant retire sont un sous-ensemble de ce que la tête
		// tient : getFamilyProperties() les soustrait par array_diff, et une colonne qui n'y serait
		// pas se soustrairait de rien — la règle « aucun prix sur la tête » perdrait un porteur sans
		// que rien ne rougisse.
		foreach(OfferLib::PRICE_PROPERTIES as $property) {
			$this->assertTrue(in_array($property, OfferLib::FAMILY_PROPERTIES), $property.' est déclarée colonne de prix mais ne figure pas dans OfferLib::FAMILY_PROPERTIES : le régime du contenant n\'aurait rien à lui retirer');
		}

	}

	/**
	 * Deuxième endroit qui décide : la naissance.
	 *
	 * Deux fabriques jumelles portent chacune leur littéral de colonnes et aucun appel ne les relie —
	 * createFamilyFrom() pour la tête qui naît au-dessus d'une ligne déjà au catalogue,
	 * createByVariant() pour la sous-ligne d'une variante créée après coup. Elles ont exactement la
	 * même couverture, aux mêmes exclusions près, et le lot a déjà payé deux fois qu'une règle soit
	 * posée sur l'une et pas sur l'autre : le colisage, puis les catalogues supprimés. Les deux sont
	 * donc tenues ici.
	 *
	 * Lu dans le source parce qu'aucun décor ne peut porter une colonne qui n'existe pas encore.
	 * C'est le volet qui manquait au colisage : la garde était posée sur la liste de propriétés, la
	 * naissance rendait la valeur, et la suite entière restait verte.
	 */
	private function assertRegimesAgainstFamilyBirth(): void {

		// `date` et `shop` ne restent sur la ligne que parce qu'une tête vit dans le même conteneur
		// que sa ligne et qu'une famille ne naît que sous un catalogue. L'invariant tombe de deux
		// façons, et il faut les deux gardes : la signature de createFamilies() peut s'élargir au
		// créneau, ou une seconde fabrique peut naître à côté d'elle. Dans l'un et l'autre cas la
		// tête naîtrait avec le shop\Date vide que createFamilyFrom() lui pose, détachée de son
		// créneau, et le régime serait faux sans que rien ne rougisse.
		$this->assertTrue(
			method_exists(OfferLib::class, 'createFamilies'),
			'OfferLib::createFamilies() a disparu : c\'est elle qui borne la naissance d\'une tête aux catalogues'
		);

		$this->assertEquals(
			Catalog::class,
			(string)new \ReflectionMethod(OfferLib::class, 'createFamilies')->getParameters()[0]->getType(),
			'createFamilies() n\'est plus réservée aux catalogues : rejuger le régime de `date` et `shop`, qu\'une tête née sous un créneau de boutique ne pourrait plus laisser vides'
		);

		$this->assertFalse(
			new \ReflectionMethod(OfferLib::class, 'createFamilyFrom')->isPublic(),
			'createFamilyFrom() doit rester privée : c\'est ce qui borne ses appelants à OfferLib, et donc ce qui rend l\'inventaire ci-dessous exhaustif'
		);

		$this->assertEquals(
			['createByPrincipal', 'createFamilies'],
			$this->readCallers(OfferLib::class, 'createFamilyFrom'),
			'les appelants de createFamilyFrom() ont changé : les deux d\'origine sont bornés au catalogue, et c\'est ce qui laisse `date` et `shop` vides sur une tête. Une fabrique de plus demande de rejuger leur régime'
		);

		foreach(['createFamilyFrom', 'createByVariant'] as $method) {
			$this->assertBirthDecidesEveryProperty($method);
		}

	}

	/** Une fabrique décide-t-elle du sort de chaque colonne, et le fait-elle là où le régime l'attend ? */
	private function assertBirthDecidesEveryProperty(string $method): void {

		$source = $this->readMethod(OfferLib::class, $method);

		if($source === '') {
			return;
		}

		// Les deux formes : la liste entière, ou celle que le régime du contenant en laisse
		// (OfferLib::getFamilyProperties(), qui retire les quatre colonnes du prix en « prix propre à
		// chaque variante »). Toute autre écriture prive le régime « descend sur la famille » de son
		// porteur à la naissance.
		$this->assertTrue(
			str_contains($source, 'extracts(self::FAMILY_PROPERTIES)') or
			str_contains($source, 'extracts(self::getFamilyProperties('),
			$method.'() ne complète plus l\'offre par les propriétés de famille : le régime « descend sur la famille » n\'a plus de porteur à la naissance'
		);

		$propertiesBorn = $this->readArrayKeys($source);

		$this->assertTrue(in_array('product', $propertiesBorn), 'le contrôle sait lire : '.$method.'() pose bien `product` ('.count($propertiesBorn).' clés lues)');

		foreach($propertiesBorn as $property) {
			$this->assertTrue(array_key_exists($property, self::REGIME_FAMILY + self::REGIME_LINE + self::REGIME_NONE), $method.'() pose `'.$property.'`, qui n\'est pas une colonne de Offer');
		}

		foreach(array_keys(self::REGIME_FAMILY) as $property) {
			$this->assertFalse(in_array($property, $propertiesBorn), $property.' descend sur la famille mais '.$method.'() la pose en propre : « + » garde la valeur de gauche, l\'extraction de FAMILY_PROPERTIES ne l\'atteindrait plus');
		}

		foreach(array_keys(self::REGIME_NONE) as $property) {
			$this->assertTrue(in_array($property, $propertiesBorn), $property.' est rangée dans REGIME_NONE (une tête n\'en porte pas), mais '.$method.'() ne décide pas de sa valeur : l\'offre naîtrait sur le défaut de colonne');
		}

		foreach(array_keys(self::REGIME_LINE) as $property) {

			if(in_array($property, self::PROPERTIES_ENGINE)) {
				continue;
			}

			$this->assertTrue(in_array($property, $propertiesBorn), $property.' est rangée dans REGIME_LINE (chaque ligne garde la sienne), mais '.$method.'() ne décide pas de sa valeur : l\'offre naîtrait sur le défaut de colonne');

		}

		foreach(self::PROPERTIES_ENGINE as $property) {
			$this->assertFalse(in_array($property, $propertiesBorn), $property.' est posée par le moteur : '.$method.'() n\'a pas à la nommer');
		}

	}

	/**
	 * Troisième endroit qui décide : ce que les panneaux construisent, sur une vraie tête née du
	 * geste du produit et sur la sous-ligne qu'elle rattache.
	 *
	 * Rejoué sur les **deux** régimes de prix du contenant, parce qu'ils ne donnent pas la même
	 * réponse pour les quatre colonnes du prix (décidé le 2026-09-07) : en prix commun la tête les
	 * tient et la sous-ligne n'en construit aucune, en prix propre la tête n'en porte aucune et c'est
	 * la sous-ligne qui les construit. Un seul régime éprouvé laissait la moitié de la règle sans
	 * témoin — et c'est la moitié qui a produit le prix mort du catalogue 1405.
	 */
	private function assertRegimesAgainstUpdateProperties(): void {

		$this->assertRegimesAgainstUpdatePropertiesFor(\product\Product::SHARED);
		$this->assertRegimesAgainstUpdatePropertiesFor(\product\Product::VARIANT);

	}

	/**
	 * Le décor est PRO et la ligne qui entre porte un colisage et un stock propres au catalogue :
	 * sans cela, la tête hériterait de NULL quoi qu'il arrive et les assertions passeraient au vert
	 * pour la mauvaise raison.
	 */
	private function assertRegimesAgainstUpdatePropertiesFor(string $priceMode): void {

		$shared = ($priceMode === \product\Product::SHARED);
		$label = $shared ? 'en prix commun' : 'en prix propre à chaque variante';

		[$eProductPrincipal, $eProductVariant] = $this->createFamily('Courge regimes '.$priceMode, '4', $priceMode);
		$eCatalog = $this->createCatalog('Catalogue regimes '.$priceMode, Catalog::PRO);

		// Un prix qui n'est celui d'aucun des deux produits : la ligne qui entre est alors en
		// priceSource OFFER, et `price` figure bien dans ce que son porteur construit — les témoins
		// plus bas en dépendent.
		$this->createOffers($eCatalog, [0 => $eProductVariant['id']], [
			'available' => [0 => 12.0], 'price' => [0 => 7.5], 'priceDiscount' => [0 => '']
		]);

		$eOfferFamily = $this->getOffer($eCatalog, $eProductPrincipal);
		$eOfferVariant = $this->getOffer($eCatalog, $eProductVariant);

		$this->assertTrue($eOfferFamily->notEmpty(), 'la tête est bien née, '.$label);
		$this->assertTrue($eOfferFamily->isFamily(), 'et le code la reconnaît comme telle, '.$label);
		$this->assertEquals($shared, $eOfferFamily->holdsFamilyPrice(), 'et elle tient le prix de sa famille si et seulement si le régime le rend commun, '.$label);

		$this->assertEquals(4.0, (float)$eOfferVariant['packaging'], 'le contrôle sait trouver : la ligne qui entre porte bien un colisage, '.$label);
		$this->assertEquals(12.0, (float)$eOfferVariant['available'], 'et un stock propre au catalogue, '.$label);
		$this->assertEquals($eOfferFamily['id'], $eOfferVariant['variantOf']['id'], 'et elle est rattachée à sa tête, '.$label);

		$this->assertEquals(NULL, $eOfferFamily['packaging'], 'la tête n\'a repris aucun colisage, '.$label);
		$this->assertEquals(NULL, $eOfferFamily['available'], 'ni aucun stock, '.$label);
		$this->assertTrue($eOfferFamily['variantOf']->empty(), 'et elle ne se rattache à personne, '.$label);

		$propertiesFamily = OfferLib::getPropertiesUpdate()($eOfferFamily);
		$propertiesVariant = OfferLib::getPropertiesUpdate()($eOfferVariant);

		// L'API construit sur une liste qu'elle n'écrit pas, et c'est la seule branche qui rende
		// `priceInitial` : sans elle, l'assertion de ce régime ne pourrait jamais rougir.
		$propertiesVariantApi = OfferLib::getPropertiesUpdate('api')($eOfferVariant);

		foreach(array_keys(self::REGIME_NONE) as $property) {
			$this->assertFalse(in_array($property, $propertiesFamily), $property.' n\'existe pas sur une tête, mais le panneau de la tête la construit encore, '.$label);
		}

		// Les colonnes du prix ne descendent que sous un prix commun : dans l'autre régime la tête
		// n'en porte aucune et la sous-ligne les garde, ce sont les deux assertions suivantes qui les
		// tiennent.
		$propertiesShared = $shared ?
			array_keys(self::REGIME_FAMILY) :
			array_values(array_diff(array_keys(self::REGIME_FAMILY), OfferLib::PRICE_PROPERTIES));

		foreach($propertiesShared as $property) {
			$this->assertFalse(in_array($property, $propertiesVariant), $property.' descend sur la famille, mais une sous-ligne rattachée la construit encore : le « = » de l\'écran serait faux jusqu\'à la prochaine écriture de la tête, '.$label);
			$this->assertFalse(in_array($property, $propertiesVariantApi), $property.' descend sur la famille, mais l\'API la construit encore sur une sous-ligne rattachée, '.$label);
		}

		if($shared) {

			$this->assertTrue(in_array('price', $propertiesFamily), 'le contrôle sait trouver : la tête, elle, construit le prix de sa famille');
			$this->assertTrue(in_array('priceInitial', OfferLib::getPropertiesUpdate('api')($eOfferFamily)), 'et l\'API construit bien le prix barré de la tête');
			$this->assertFalse(in_array('price', $propertiesVariant), 'et la sous-ligne rattachée ne le construit pas');

		} else {

			$this->assertEquals(NULL, $eOfferFamily['priceSource'], 'la tête ne déclare aucune source de prix quand elle n\'en tient aucun');
			$this->assertEquals(0.0, (float)$eOfferFamily['price'], 'et n\'en porte aucun');

			foreach(OfferLib::PRICE_PROPERTIES as $property) {
				$this->assertFalse(in_array($property, $propertiesFamily), $property.' ne se règle pas sur une tête qui ne tient aucun prix, mais son panneau la construit encore');
			}

			$this->assertTrue(in_array('price', $propertiesVariant), 'le contrôle sait trouver : c\'est la sous-ligne qui construit son prix');
			$this->assertTrue(in_array('priceSteps', $propertiesVariant), 'et ses paliers');
			$this->assertTrue(in_array('priceInitial', $propertiesVariantApi), 'et l\'API son prix barré');

		}

		$this->assertTrue(in_array('packaging', $propertiesVariant), 'et la sous-ligne PRO construit bien son colisage, '.$label);

	}

	/**
	 * Le corps d'une méthode, lu dans son fichier, et une chaîne vide si elle n'existe plus.
	 *
	 * La ReflectionException n'est rattrapée par personne en amont : \dev\TestLib écrit
	 * `catch(Exception $e)` dans le namespace `dev`, où la classe n'existe pas, si bien qu'un
	 * renommage ferait remonter la fatale jusqu'à la page et priverait de verdict les vingt et un
	 * autres cas du fichier, déjà passés.
	 */
	private function readMethod(string $class, string $method): string {

		try {
			$reflection = new \ReflectionMethod($class, $method);
		} catch(\ReflectionException) {

			$this->assertTrue(FALSE, $class.'::'.$method.'() a été renommée ou déplacée : la sentinelle lit son littéral de colonnes pour savoir ce que chaque régime devient à la naissance, et ne peut plus rien garder');

			return '';

		}

		return implode('', array_slice(
			file($reflection->getFileName()),
			$reflection->getStartLine() - 1,
			$reflection->getEndLine() - $reflection->getStartLine() + 1
		));

	}

	/**
	 * Les méthodes d'une classe qui en appellent une autre, triées, la méthode elle-même exclue.
	 *
	 * Par les jetons pour la même raison que readArrayKeys() : une phrase de commentaire qui cite la
	 * méthode — « jumelle de createFamilyFrom() », que le docblock d'à côté emploie déjà — passerait
	 * pour un appel, et le lecteur du rouge ouvrirait une méthode où il n'y en a aucun.
	 */
	private function readCallers(string $class, string $method): array {

		$callers = [];

		foreach(new \ReflectionClass($class)->getMethods() as $reflection) {

			if(
				$reflection->getDeclaringClass()->getName() !== $class or
				$reflection->getName() === $method
			) {
				continue;
			}

			if($this->hasCall($this->readMethod($class, $reflection->getName()), $method)) {
				$callers[] = $reflection->getName();
			}

		}

		sort($callers);

		return $callers;

	}

	/**
	 * Un appel à `$method` dans ce source, commentaires écartés et nom pris en entier.
	 *
	 * Ce qu'il ne voit pas, et pourquoi c'est assumé : un callable qui ne pose pas la parenthèse
	 * derrière le nom (`[self::class, '…']`, `'self::…'`, `self::$m()`). Les accepter demanderait de
	 * retenir aussi une chaîne littérale valant le nom, et rendrait à une phrase entre guillemets le
	 * statut d'appelant que la lecture par jetons vient justement de lui retirer.
	 *
	 * ⚠️ La **définition** d'une méthode se lit ici comme un appel — `function createFamilyFrom(`
	 * est un T_STRING suivi d'une parenthèse comme un autre. C'est readCallers() qui l'écarte, en
	 * sautant la méthode par son nom avant d'appeler cette lecture : la garde vit chez l'appelant.
	 */
	private function hasCall(string $source, string $method): bool {

		$called = FALSE;

		foreach(token_get_all('<?php '.$source) as $token) {

			if(is_array($token) === FALSE) {

				if($called and $token === '(') {
					return TRUE;
				}

				$called = FALSE;

				continue;

			}

			if($token[0] === T_WHITESPACE or $token[0] === T_COMMENT or $token[0] === T_DOC_COMMENT) {
				continue;
			}

			$called = ($token[0] === T_STRING and $token[1] === $method);

		}

		return FALSE;

	}

	/**
	 * Les clés d'un littéral de tableau, au premier niveau seulement.
	 *
	 * Par les jetons et non par une expression régulière : un motif sur le texte prend une clé
	 * laissée en commentaire pour une colonne encore posée — faux vert prouvé sur `date` — et prend
	 * la clé d'un tableau imbriqué pour une colonne du module — faux rouge qui accuse le code d'une
	 * faute qu'il n'a pas commise.
	 *
	 * Ce que la lecture ne sait pas faire, éprouvé sur douze sources : une clé constante
	 * (`Offer::X =>`) ou interpolée est perdue ; les accolades ne comptant pas dans la profondeur,
	 * une clé de `match` au premier niveau et un tableau local écrit avant le littéral sont pris
	 * pour des colonnes ; un attribut `#[…]` dans le corps désynchronise le compteur et fait perdre
	 * toutes les clés. Les cinq sont du côté bruyant — ils accusent ou ils font tomber le témoin
	 * `product`, jamais ils ne laissent passer.
	 */
	private function readArrayKeys(string $source): array {

		$keys = [];
		$depth = 0;
		$key = NULL;

		foreach(token_get_all('<?php '.$source) as $token) {

			if(is_array($token) === FALSE) {

				$depth += match($token) {
					'[' => 1,
					']' => -1,
					default => 0
				};

				$key = NULL;

				continue;

			}

			if($token[0] === T_WHITESPACE or $token[0] === T_COMMENT or $token[0] === T_DOC_COMMENT) {
				continue;
			}

			if($token[0] === T_DOUBLE_ARROW and $key !== NULL) {
				$keys[] = $key;
			}

			$key = ($token[0] === T_CONSTANT_ENCAPSED_STRING and $depth === 1) ? trim($token[1], '\'"') : NULL;

		}

		return $keys;

	}

}
?>
