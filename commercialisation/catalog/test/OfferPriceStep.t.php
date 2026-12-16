<?php
namespace catalog;

/**
 * Le lot L3 du chantier 0.2 : le prix d'un produit baisse quand la quantité monte.
 *
 * Trois colonnes json — `product.privatePriceSteps`, `product.proPriceSteps` et
 * `productOffer.priceSteps` — portent une liste de `{from, price}` triée par seuil croissant.
 *
 * Ce qui est éprouvé ici : la forme d'une table et ce qu'elle refuse, le choix du palier, la
 * matérialisation sur l'offre et sa propagation depuis le produit, la grille de prix qui l'emporte,
 * et le prix figé sur la ligne de vente.
 *
 * Décor : une boutique, deux produits, un catalogue et des offres, tous créés dans la transaction
 * par `CatalogFixtureTest`. Isolation par transaction, annulée en tearDown().
 *
 * Lancement : dev/test package=product file=OfferPriceStep
 */
class OfferPriceStepTest extends CatalogFixtureTest {

	/**
	 * Le barème que la fiche produit annonce est celui qui s'applique, pas celui qui est écrit.
	 *
	 * Demande R2-7 du 2026-09-07 : la fiche ne montrait pas ses paliers du tout. Le piège de cette
	 * lecture est le prix de base qui **baisse après coup** sous un palier posé plus tôt : annoncer
	 * ce palier promettrait au producteur un tarif que son client n'obtiendra jamais.
	 *
	 * Les trois états sont éprouvés sur la même table : tous applicables, une partie seulement, aucun.
	 */
	public function testCardShowsOnlyTheStepsThatApply(): void {

		$eProduct = $this->getProduct();
		$eProduct['privatePriceSteps'] = self::STEPS;

		$eProduct['privatePrice'] = 1.5;
		$this->assertEquals(self::STEPS, $eProduct->getEffectivePriceSteps(\selling\Customer::PRIVATE), 'les deux paliers descendent sous 1,50');

		// Le prix de base passe sous le premier palier : lui seul tombe, le second reste avantageux.
		$eProduct['privatePrice'] = 1.3;
		$this->assertEquals([self::STEPS[1]], $eProduct->getEffectivePriceSteps(\selling\Customer::PRIVATE));

		$eProduct['privatePrice'] = 1.0;
		$this->assertEquals([], $eProduct->getEffectivePriceSteps(\selling\Customer::PRIVATE), 'sous les deux, plus rien ne s\'applique');

		// Un canal sans prix n'a rien à comparer : ses paliers dorment.
		$eProduct['privatePrice'] = NULL;
		$this->assertEquals([], $eProduct->getEffectivePriceSteps(\selling\Customer::PRIVATE));

		// Et ce que la fiche écrit suit exactement, la paire disparaissant quand rien ne s'applique.
		$eProduct['privatePrice'] = 1.5;
		$h = \product\ProductUi::getPriceStepsPresentation($eProduct, \selling\Customer::PRIVATE, 'TTC');

		$this->assertTrue($h !== '', 'des paliers applicables, une ligne');

		$eProduct['privatePrice'] = 1.0;
		$this->assertEquals('', \product\ProductUi::getPriceStepsPresentation($eProduct, \selling\Customer::PRIVATE, 'TTC'), 'aucun palier applicable, aucune ligne');

	}

	/**
	 * La table des paliers ne s'ouvre jamais au-dessus de zéro ligne.
	 *
	 * Demande R2-6 : le `<thead>` « À partir de · Prix unitaire · Écart » se rendait en permanence,
	 * vide. La table **et** l'état vide sont maintenant tous deux dans le DOM, et c'est
	 * `ProductPriceStep.refreshContainer()` qui montre l'un ou l'autre — ce test garde la moitié
	 * PHP du contrat, celle que le javascript trouve à l'arrivée.
	 */
	public function testStepsTableCarriesItsEmptyState(): void {

		$form = new \util\FormUi();

		$h = \product\ProductUi::getPriceStepsTable($form, 'privatePriceSteps', [], 'privatePrice', 'privatePriceDiscount', 'kg', '€ / kg');

		$this->assertTrue(str_contains($h, 'data-ref="table"'), 'la table est dans le DOM');
		$this->assertTrue(str_contains($h, 'data-ref="empty"'), 'et l\'état vide aussi');
		$this->assertTrue(str_contains($h, 'data-ref="addEmpty"'), 'avec son propre geste');
		$this->assertTrue(str_contains($h, 'data-ref="template"'), 'et le patron d\'une ligne neuve');

		// Le bouton dit ce qui est réglé : enfoncé quand des paliers existent, relevé sinon.
		$this->assertTrue(str_contains(\product\ProductUi::getPriceStepsLink('1-private-steps', TRUE), 'data-visible="1"'));
		$this->assertTrue(str_contains(\product\ProductUi::getPriceStepsLink('1-private-steps', FALSE), 'data-visible="0"'));

	}

	/** Deux paliers, le second plus avantageux que le premier. */
	const STEPS = [
		['from' => 5.0, 'price' => 1.35],
		['from' => 10.0, 'price' => 1.2]
	];

	private \shop\Shop $eShop;

	protected function getTransactionModel(): \ModuleModel {
		return new \shop\DateModel();
	}

	public function setUp(): void {

		parent::setUp();

		$this->eShop = $this->getShop();

	}

	private function createCatalog(): Catalog {

		$eCatalog = new Catalog(['structure' => $this->eStructure]);

		$fw = new \FailWatch();
		$eCatalog->build(CatalogLib::getPropertiesCreate(), ['name' => 'Paliers test '.uniqid(), 'type' => Catalog::PRIVATE, 'availability' => Catalog::CUSTOM], new \PropertyList('create'));
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		CatalogLib::create($eCatalog);

		// Offer::getSelection() résout le catalogue par un cache par structure.
		new \ReflectionProperty(CatalogCrud::class, 'cache')->setValue(NULL, []);

		return $eCatalog;

	}

	private function createOffer(Catalog $eCatalog, array $more = [], \product\Product $eProduct = new \product\Product()): Offer {

		if($eProduct->empty()) {
			$eProduct = $this->getProduct();
		}

		$eOffer = new Offer($more + [
			'structure' => $this->eStructure,
			'type' => Offer::PRIVATE,
			'catalog' => $eCatalog,
			'product' => $eProduct,
			'price' => 1.5,
			'priceInitial' => NULL,
			'priceSteps' => []
		]);

		OfferLib::create($eOffer);

		return $eOffer;

	}

	private function reload(Offer $eOffer): Offer {
		return Offer::model()->select(Offer::getSelection())->whereId($eOffer)->get();
	}

	/** Applique une table à une offre chargée, sans passer par le formulaire. */
	private function withSteps(Offer $eOffer, array $steps): Offer {

		$eOffer = $this->reload($eOffer);
		$eOffer['priceSteps'] = $steps;

		return $eOffer;

	}

	/** Une table vide ne change rien : le prix unique d'aujourd'hui est le cas sans palier. */
	public function testEmptyTableChangesNothing(): void {

		$eOffer = $this->withSteps($this->createOffer($this->createCatalog()), []);

		$this->assertEquals(1.5, $eOffer->getPriceForNumber(0));
		$this->assertEquals(1.5, $eOffer->getPriceForNumber(1));
		$this->assertEquals(1.5, $eOffer->getPriceForNumber(1000));

	}

	/**
	 * Le palier retenu est le **dernier** dont le seuil est atteint.
	 *
	 * Et son prix vaut pour toute la quantité, pas seulement au-delà du seuil : c'est ce que le
	 * total du test suivant vérifie.
	 */
	public function testLastReachedStepWins(): void {

		$eOffer = $this->withSteps($this->createOffer($this->createCatalog()), self::STEPS);

		$this->assertEquals(1.5, $eOffer->getPriceForNumber(0), 'sous le premier seuil, le prix de base');
		$this->assertEquals(1.5, $eOffer->getPriceForNumber(4.99));
		$this->assertEquals(1.35, $eOffer->getPriceForNumber(5), 'le seuil est atteint, pas dépassé');
		$this->assertEquals(1.35, $eOffer->getPriceForNumber(9.99));
		$this->assertEquals(1.2, $eOffer->getPriceForNumber(10));
		$this->assertEquals(1.2, $eOffer->getPriceForNumber(500), 'au-delà du dernier seuil, le dernier palier');

	}

	/** Le prix du palier s'applique à toute la quantité commandée. */
	public function testStepPriceAppliesToTheWholeQuantity(): void {

		$eOffer = $this->withSteps($this->createOffer($this->createCatalog()), self::STEPS);

		// Six unités à 1,35 et non cinq à 1,50 plus une à 1,35.
		$this->assertEquals(8.1, round(6 * $eOffer->getPriceForNumber(6), 2));

	}

	/** Une table postée se trie, et les lignes ajoutées puis abandonnées en sortent. */
	public function testTableIsSortedAndCleaned(): void {

		$steps = [
			['from' => '10', 'price' => '1.20'],
			['from' => '', 'price' => ''],
			['from' => '5', 'price' => '1.35']
		];

		$this->assertTrue(\product\ProductLib::checkPriceSteps($steps));
		$this->assertEquals(self::STEPS, $steps);

	}

	/** Ce qu'une table refuse. */
	public function testTableRefusals(): void {

		$tooMany = [
			['from' => 2, 'price' => 1.4],
			['from' => 4, 'price' => 1.3],
			['from' => 6, 'price' => 1.2],
			['from' => 8, 'price' => 1.1]
		];
		$this->assertFalse(\product\ProductLib::checkPriceSteps($tooMany), 'quatre paliers pour un plafond de trois');

		$duplicate = [
			['from' => 5, 'price' => 1.4],
			['from' => 5, 'price' => 1.3]
		];
		$this->assertFalse(\product\ProductLib::checkPriceSteps($duplicate), 'deux paliers au même seuil ne se départagent pas');

		$zero = [['from' => 0, 'price' => 1.4]];
		$this->assertFalse(\product\ProductLib::checkPriceSteps($zero), 'un palier à partir de zéro est le prix de base');

		$negative = [['from' => 5, 'price' => -1]];
		$this->assertFalse(\product\ProductLib::checkPriceSteps($negative));

		$text = [['from' => 'cinq', 'price' => 1.4]];
		$this->assertFalse(\product\ProductLib::checkPriceSteps($text));

		$three = [
			['from' => 2, 'price' => 1.4],
			['from' => 4, 'price' => 1.3],
			['from' => 6, 'price' => 1.2]
		];
		$this->assertTrue(\product\ProductLib::checkPriceSteps($three), 'trois, c\'est le plafond et il est atteignable');

	}

	/**
	 * Un barème qui monte est refusé à la saisie, avec un message.
	 *
	 * Remarque R2 de la recette du 2026-09-07 : « 1,80 € dès 4 » sur un prix de base de 1,50 €
	 * s'enregistrait sans rien dire, la carte barrait le prix le moins cher pour appliquer le plus
	 * cher, et le client payait plus **parce qu'il achetait plus**.
	 */
	public function testRisingStepsAreRefused(): void {

		$eProduct = $this->getProduct();
		$base = $eProduct['privatePrice'];

		$fw = new \FailWatch();
		$eProduct->build(['privatePriceSteps'], ['privatePriceSteps' => [['from' => 4, 'price' => $base + 0.3]]], new \PropertyList('update'));
		$this->assertTrue($fw->has('Product::privatePriceSteps.consistency'), 'un palier au-dessus du prix de base : '.json_encode($fw->get()));

		// Un barème non monotone : le second palier remonte au-dessus du premier.
		$fw = new \FailWatch();
		$eProduct->build(['privatePriceSteps'], ['privatePriceSteps' => [
			['from' => 4, 'price' => $base - 0.3],
			['from' => 10, 'price' => $base - 0.1]
		]], new \PropertyList('update'));
		$this->assertTrue($fw->has('Product::privatePriceSteps.consistency'), 'un barème qui remonte : '.json_encode($fw->get()));

		// Un palier exactement au prix de base ne réduit rien.
		$fw = new \FailWatch();
		$eProduct->build(['privatePriceSteps'], ['privatePriceSteps' => [['from' => 4, 'price' => $base]]], new \PropertyList('update'));
		$this->assertTrue($fw->has('Product::privatePriceSteps.consistency'), 'un palier égal au prix de base : '.json_encode($fw->get()));

		// Et un barème qui descend passe.
		$fw = new \FailWatch();
		$eProduct->build(['privatePriceSteps'], ['privatePriceSteps' => [
			['from' => 4, 'price' => $base - 0.1],
			['from' => 10, 'price' => $base - 0.3]
		]], new \PropertyList('update'));
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

	}

	/**
	 * Un prix refusé ne laisse pas son barème lire un prix qui n'existe pas.
	 *
	 * Remonté de la production le 2026-09-17 sur `doCreateFirstVariant` : le prix professionnel
	 * d'une composition laissé vide est refusé par `proPrice.empty`, donc jamais posé sur
	 * l'élément, et l'étape `consistency` de `proPriceSteps`, qui tourne après lui, lisait
	 * ensuite `$this['proPrice']`.
	 */
	public function testStepsSkipARefusedPrice(): void {

		$eProduct = new \product\Product([
			'structure' => $this->eStructure,
			'variantOf' => new \product\Product(),
			'pro' => TRUE,
			'private' => FALSE
		]);

		$errors = [];

		set_error_handler(function(int $code, string $message) use (&$errors): bool {
			$errors[] = $message;
			return TRUE;
		});

		$fw = new \FailWatch();

		$eProduct->build(['profile', 'proPrice', 'proPriceSteps'], [
			'profile' => \product\Product::COMPOSITION,
			'proPrice' => '',
			'proPriceSteps' => [['from' => 4, 'price' => 1.2]]
		], new \PropertyList('create'));

		restore_error_handler();

		$this->assertEquals([], $errors, 'aucune erreur PHP pendant le build : '.implode(', ', $errors));
		$this->assertTrue($fw->has('Product::proPrice.empty'), 'le prix vide est refusé : '.json_encode($fw->get()));
		$this->assertFalse($fw->has('Product::proPriceSteps.consistency'), 'et le barème n\'ajoute pas un second refus sur un prix absent');

		// Le canal particulier porte la même paire, et le même piège.
		$eProduct = new \product\Product([
			'structure' => $this->eStructure,
			'variantOf' => new \product\Product(),
			'pro' => FALSE,
			'private' => TRUE
		]);

		$errors = [];

		set_error_handler(function(int $code, string $message) use (&$errors): bool {
			$errors[] = $message;
			return TRUE;
		});

		$fw = new \FailWatch();

		$eProduct->build(['profile', 'privatePrice', 'privatePriceSteps'], [
			'profile' => \product\Product::COMPOSITION,
			'privatePrice' => '',
			'privatePriceSteps' => [['from' => 4, 'price' => 1.2]]
		], new \PropertyList('create'));

		restore_error_handler();

		$this->assertEquals([], $errors, 'aucune erreur PHP pendant le build : '.implode(', ', $errors));
		$this->assertTrue($fw->has('Product::privatePrice.empty'), 'le prix vide est refusé : '.json_encode($fw->get()));
		$this->assertFalse($fw->has('Product::privatePriceSteps.consistency'), 'et le barème n\'ajoute pas un second refus sur un prix absent');

	}

	/**
	 * Un palier devenu inutile après une baisse du prix de base est ignoré, jamais appliqué.
	 *
	 * La saisie ne peut rien contre ce cas : le barème était bon le jour où il a été écrit, et c'est
	 * le prix de base qui est passé dessous depuis.
	 */
	public function testStepAboveTheCurrentPriceIsIgnored(): void {

		// Barème écrit quand le prix de base était à 1,50 €, puis prix descendu à 1,25 €.
		$eOffer = $this->withSteps($this->createOffer($this->createCatalog(), ['price' => 1.25]), self::STEPS);

		$this->assertEquals([['from' => 10.0, 'price' => 1.2]], $eOffer->getEffectivePriceSteps(), 'le palier à 1,35 est passé au-dessus du prix courant');
		$this->assertEquals(1.25, $eOffer->getPriceForNumber(6), 'et ne s\'applique plus');
		$this->assertEquals(1.2, $eOffer->getPriceForNumber(12), 'celui qui reste avantageux s\'applique toujours');
		$this->assertEquals(NULL, $eOffer->getPriceInitialForNumber(6), 'rien à barrer quand rien ne réduit');

	}

	/** La carte n'annonce pas un palier qu'elle n'appliquerait pas. */
	public function testCardHidesAnIneffectiveStep(): void {

		$eCatalog = $this->createCatalog();
		$eOffer = $this->createOffer($eCatalog, ['price' => 1.25]);

		Offer::model()->whereId($eOffer)->update(['priceSteps' => self::STEPS]);

		$eDate = $this->createDate($eCatalog);
		$eDate['productsIndex'] = 'product';

		$cOffer = OfferLib::findAvailable(
			$this->eShop,
			OfferLib::getByDate($eDate, public: TRUE),
			new \Collection(),
			$eDate
		);

		$eOfferFound = $cOffer->find(fn(Offer $e) => $e->is($eOffer), limit: 1);

		$this->assertEquals([self::STEPS[1]], $eOfferFound->getEffectivePriceSteps(), 'seul le palier qui reste avantageux est annoncé');

	}

	/**
	 * Les paliers du produit descendent sur les offres qui prennent son prix, et seulement sur
	 * celles-là.
	 */
	public function testProductStepsPropagateOnPriceSource(): void {

		$eCatalog = $this->createCatalog();

		$eProduct = $this->getProduct();
		$eOfferInherits = $this->createOffer($eCatalog, ['price' => $eProduct['privatePrice']]);
		$eOfferOwn = $this->createOffer($eCatalog, ['price' => 9.99], $this->getProductOther());

		$this->assertEquals(Offer::PRODUCT, $this->reload($eOfferInherits)['priceSource'], 'le prix est celui du produit');
		$this->assertEquals(Offer::OFFER, $this->reload($eOfferOwn)['priceSource'], 'celle-là a son prix propre');

		$fw = new \FailWatch();
		$eProduct->build(['privatePriceSteps'], ['privatePriceSteps' => self::STEPS], new \PropertyList('update'));
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		\product\ProductLib::update($eProduct, ['privatePrice', 'privatePriceSteps']);

		$this->assertEquals(self::STEPS, $this->reload($eOfferInherits)['priceSteps'], 'la table descend sur l\'offre qui prend le prix du produit');
		$this->assertEquals([], $this->reload($eOfferOwn)['priceSteps'], 'et pas sur celle qui a son prix propre');

	}

	/**
	 * Un produit ajouté à un catalogue au prix du produit y entre avec ses paliers.
	 *
	 * Signalé le 2026-11-30 : « Ajouter des produits » posait le prix du produit sans ses paliers,
	 * et l'offre, marquée au prix du produit, n'affichait la remise qu'une fois le prix du produit
	 * réenregistré. Celle qui a son prix propre garde une table vide, la sienne.
	 */
	public function testAddedOfferTakesProductSteps(): void {

		$eCatalog = $this->createCatalog();

		$eProduct = $this->getProduct();

		$fw = new \FailWatch();
		$eProduct->build(['privatePriceSteps'], ['privatePriceSteps' => self::STEPS], new \PropertyList('update'));
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		\product\ProductLib::update($eProduct, ['privatePrice', 'privatePriceSteps']);

		$cProduct = \product\Product::model()
			->select(\product\Product::getSelection())
			->whereId($eProduct)
			->getCollection(index: 'id');

		$input = [
			'priceInput' => [0 => 'including'],
			'available' => [0 => ''],
			'price' => [0 => (string)$eProduct['privatePrice']],
			'priceDiscount' => [0 => '']
		];

		$cOffer = OfferLib::prepareCollection($eCatalog, $cProduct, [0 => $eProduct['id']], $input);
		OfferLib::createCollection($eCatalog, $cOffer);

		$eOffer = $this->reload($cOffer->first());

		$this->assertEquals(Offer::PRODUCT, $eOffer['priceSource'], 'le prix posté est celui du produit');
		$this->assertEquals(self::STEPS, $eOffer['priceSteps'], 'ses paliers entrent avec lui');

		$eOfferOwn = $this->createOffer($eCatalog, ['price' => 9.99, 'priceSteps' => []], $this->getProductOther());
		$this->assertEquals([], $this->reload($eOfferOwn)['priceSteps'], 'un prix propre garde sa table');

	}

	/**
	 * Un catalogue dupliqué garde la politique de prix de chaque offre.
	 *
	 * Une offre peut tenir ses propres paliers, ou n'en tenir aucun, au prix exact du produit : la
	 * copie qui déduirait sa source du seul prix lui rendrait les paliers du produit.
	 */
	public function testDuplicatedCatalogKeepsOwnSteps(): void {

		$eCatalog = $this->createCatalog();

		$eProduct = $this->getProduct();
		$eProductOther = $this->getProductOther();

		$eProductOther['privatePriceSteps'] = self::STEPS;
		\product\ProductLib::update($eProductOther, ['privatePriceSteps']);

		$this->createOffer($eCatalog, ['price' => $eProduct['privatePrice'], 'priceSource' => Offer::OFFER, 'priceSteps' => self::STEPS], $eProduct);
		$this->createOffer($eCatalog, ['price' => $eProductOther['privatePrice'], 'priceSource' => Offer::OFFER], $eProductOther);

		$eCatalogNew = CatalogLib::duplicate(CatalogLib::buildDuplicate(CatalogLib::getById($eCatalog['id']), ['name' => 'Copie']));

		$cOffer = Offer::model()
			->select(Offer::getSelection())
			->whereCatalog($eCatalogNew)
			->getCollection(index: 'product');

		$this->assertEquals(2, $cOffer->count());
		$this->assertEquals(self::STEPS, $cOffer[$eProduct['id']]['priceSteps'], 'la copie garde les paliers de l\'offre');
		$this->assertEquals(Offer::OFFER, $cOffer[$eProduct['id']]['priceSource'], 'la copie tient son prix comme l\'original');
		$this->assertEquals([], $cOffer[$eProductOther['id']]['priceSteps'], 'une offre sans palier n\'en reçoit pas du produit');

	}

	/**
	 * Une mise à jour qui ne construit pas les paliers ne les efface pas.
	 *
	 * C'est le chemin de l'import CSV, qui écrit un prix sans jamais toucher aux paliers.
	 * `Csv::testImportKeepsPriceSteps()` l'éprouve de bout en bout ; ici on tient la règle au
	 * niveau du Lib.
	 */
	public function testUpdateWithoutStepsKeepsThem(): void {

		$eCatalog = $this->createCatalog();
		$eProduct = $this->getProduct();

		// Une offre au prix du produit naît avec les paliers du produit : ils se posent donc là.
		$eProduct['privatePriceSteps'] = self::STEPS;
		\product\ProductLib::update($eProduct, ['privatePriceSteps']);

		$eOffer = $this->createOffer($eCatalog, ['price' => $eProduct['privatePrice']]);

		\product\ProductLib::update($eProduct, ['privatePrice']);

		$this->assertEquals(self::STEPS, $this->reload($eOffer)['priceSteps'], 'un prix mis à jour seul laisse les paliers en place');

	}

	/**
	 * Une grille de prix personnalisée porte **toute** la politique de prix de ce client.
	 *
	 * Arbitrage du 2026-09-07 : « une grille qui pose un prix sans palier, est-ce que les
	 * paliers du produit reviennent ? Non ». Le comportement d'avant, où la grille vidait la table,
	 * devient donc le cas d'une grille sans paliers — les 4 830 grilles existantes ne changent pas de
	 * comportement, et c'est ce que le premier cas ci-dessous éprouve.
	 *
	 * La règle s'écrit une fois, dans `applyGrid()` : tout ce qui la lit ensuite, du prix figé aux
	 * pastilles de la carte, n'a plus la question à se poser.
	 */
	public function testGridCarriesTheWholePricePolicy(): void {

		// Une grille sans paliers : ceux du produit ne reviennent pas.
		$cOffer = new \Collection([$this->withSteps($this->createOffer($this->createCatalog()), self::STEPS)]);

		$eGrid = new \selling\Grid(['price' => 1.1, 'priceInitial' => NULL, 'priceSteps' => []]);
		OfferLib::applyGrid($cOffer, new \Collection([$this->getProduct()['id'] => $eGrid]));

		$this->assertEquals([], $cOffer->first()['priceSteps'], 'sans paliers, la grille en laisse aucun');
		$this->assertEquals(1.1, $cOffer->first()->getPriceForNumber(50), 'le client garde son prix quelle que soit la quantité');

		// Une grille avec paliers : ce sont les siens, jamais ceux du produit.
		$cOffer = new \Collection([$this->withSteps($this->createOffer($this->createCatalog()), self::STEPS)]);

		$gridSteps = [['from' => 20.0, 'price' => 0.9]];
		$eGrid = new \selling\Grid(['price' => 1.1, 'priceInitial' => NULL, 'priceSteps' => $gridSteps]);
		OfferLib::applyGrid($cOffer, new \Collection([$this->getProduct()['id'] => $eGrid]));

		$this->assertEquals($gridSteps, $cOffer->first()['priceSteps'], 'les paliers de la grille remplacent ceux du produit');
		$this->assertEquals(1.1, $cOffer->first()->getPriceForNumber(10), 'sous le seuil de la grille, son prix nu');
		$this->assertEquals(0.9, $cOffer->first()->getPriceForNumber(20), 'au-dessus, son palier');
		$this->assertEquals(1.35, \product\ProductLib::getEffectivePriceSteps(self::STEPS, 1.5)[0]['price'], 'et ceux du produit n\'ont pas bougé, ils ne s\'appliquent simplement plus ici');

	}

	/** Sans grille, la table reste et le prix suit la quantité. */
	public function testNoGridKeepsSteps(): void {

		$cOffer = new \Collection([$this->withSteps($this->createOffer($this->createCatalog()), self::STEPS)]);

		OfferLib::applyGrid($cOffer, new \Collection());

		$this->assertEquals(self::STEPS, $cOffer->first()['priceSteps']);
		$this->assertEquals(1.2, $cOffer->first()->getPriceForNumber(50));

	}

	/** Le prix figé sur la ligne de vente est celui du palier, et le total suit. */
	public function testSaleLineFreezesTheStepPrice(): void {

		$eOffer = $this->withSteps($this->createOffer($this->createCatalog()), self::STEPS);
		$eOffer['product'] = $this->getProduct();

		$total = 0.0;
		$ccItem = \shop\SaleLib::buildItems(
			new \Collection([$this->eStructure['id'] => $this->eStructure]),
			[['offer' => $eOffer, 'number' => 6.0]],
			$total
		);

		$eItem = $ccItem[$this->eStructure['id']]->first();

		$this->assertEquals(1.35, $eItem['unitPrice'], 'six unités franchissent le premier palier');
		$this->assertEquals(1.5, $eItem['unitPriceInitial'], 'et le prix barré voyage jusqu\'à la confirmation');
		$this->assertEquals(8.1, $total);

	}

	/**
	 * Le prix barré du palier ne se pose que lorsqu'un palier s'applique, et cède à une promotion.
	 *
	 * Remarque R1 de la recette du 2026-09-07 : la page de confirmation, celle que le client garde et
	 * que le courriel reprend, perdait le prix barré au moment exact où le client s'engage, parce que
	 * `unitPriceInitial` restait nul sur la ligne.
	 */
	public function testStruckPriceOnlyWhenAStepApplies(): void {

		$eOffer = $this->withSteps($this->createOffer($this->createCatalog()), self::STEPS);

		$this->assertEquals(NULL, $eOffer->getPriceInitialForNumber(1), 'sous le premier seuil, rien à barrer');
		$this->assertEquals(1.5, $eOffer->getPriceInitialForNumber(6));
		$this->assertEquals(1.5, $eOffer->getPriceInitialForNumber(12));

		// Une promotion posée par le producteur l'emporte comme prix d'origine.
		$eOfferPromoted = $this->withSteps($this->createOffer($this->createCatalog(), ['priceInitial' => 2.0]), self::STEPS);

		$this->assertEquals(2.0, $eOfferPromoted->getPriceInitialForNumber(1), 'la promotion se barre déjà sans palier');
		$this->assertEquals(2.0, $eOfferPromoted->getPriceInitialForNumber(12), 'et reste le prix d\'origine quand un palier s\'ajoute');

	}

	/** Le total du panier par structure emploie le même palier que la ligne de vente. */
	public function testBasketTotalUsesTheStep(): void {

		$eOffer = $this->withSteps($this->createOffer($this->createCatalog()), self::STEPS);
		$eOffer['product'] = $this->getProduct();

		[, $price] = \shop\BasketLib::reorganizeByStructure(
			$this->eShop,
			[['offer' => $eOffer, 'number' => 12.0, 'warning' => NULL]],
			[]
		);

		$this->assertEquals(14.4, $price, 'douze unités au second palier');

	}

	/**
	 * Le champ des paliers suit le prix, des deux côtés, et reste hors de la création par l'API.
	 *
	 * `ModuleApi::convertProperties()` (`framework/core/Api.php:405`) échoue sur toute propriété de la
	 * liste absente du corps, **à la modification comme à la création** : une propriété de plus y
	 * refuserait tous les appelants existants. Les paliers sont donc en lecture seule côté API, et
	 * `product:ProductApi` l'a prouvé en passant à 42/3 le jour où la garde manquait.
	 */
	public function testPropertiesFollowThePrice(): void {

		$eCatalog = $this->createCatalog();
		$eProduct = $this->getProduct();

		$eOfferOwn = $this->reload($this->createOffer($eCatalog, ['price' => 9.99]));
		$eProductOther = $this->getProductOther();
		$eOfferInherits = $this->reload($this->createOffer($eCatalog, ['price' => $eProductOther['privatePrice']], $this->getProductOther()));

		$this->assertTrue(in_array('priceSteps', OfferLib::getPropertiesUpdate()($eOfferOwn)), 'une offre à prix propre règle ses paliers');
		$this->assertFalse(in_array('priceSteps', OfferLib::getPropertiesUpdate()($eOfferInherits)), 'une offre au prix du produit n\'a pas de table à elle');

		$this->assertFalse(in_array('priceSteps', OfferLib::getPropertiesUpdate('api')($eOfferOwn)), 'l\'API garde son contrat sur l\'offre');

		foreach(['privatePriceSteps', 'proPriceSteps'] as $property) {
			$this->assertTrue(in_array($property, \product\ProductLib::getPropertiesUpdate()($eProduct)), $property.' se construit par le formulaire');
			$this->assertTrue(in_array($property, \product\ProductLib::getPropertiesCreate()($eProduct)));
			$this->assertFalse(in_array($property, \product\ProductLib::getPropertiesUpdate('api')($eProduct)), 'la modification par l\'API garde son contrat');
			$this->assertFalse(in_array($property, \product\ProductLib::getPropertiesCreate('api')($eProduct)), 'la création par l\'API garde son contrat');
		}

	}

	/** La carte porte la table des paliers pour le javascript. */
	public function testCardCarriesTheSteps(): void {

		$eCatalog = $this->createCatalog();
		$eOffer = $this->createOffer($eCatalog);

		Offer::model()->whereId($eOffer)->update(['priceSteps' => self::STEPS]);

		$eDate = $this->createDate($eCatalog);
		$eDate['productsIndex'] = 'product';

		$cOffer = OfferLib::findAvailable(
			$this->eShop,
			OfferLib::getByDate($eDate, public: TRUE),
			new \Collection(),
			$eDate
		);

		$eOfferFound = $cOffer->find(fn(Offer $e) => $e->is($eOffer), limit: 1);
		$h = new OfferUi()->getOffer($this->eShop, $eDate, $eOfferFound, TRUE, NULL);

		$this->assertTrue(str_contains($h, 'data-price-steps='), 'la carte porte la table pour le javascript');

	}

	/** Sans palier, la carte ne porte pas de table. */
	public function testCardWithoutStepsIsUnchanged(): void {

		$eCatalog = $this->createCatalog();
		$eOffer = $this->createOffer($eCatalog);

		$eDate = $this->createDate($eCatalog);
		$eDate['productsIndex'] = 'product';

		$cOffer = OfferLib::findAvailable(
			$this->eShop,
			OfferLib::getByDate($eDate, public: TRUE),
			new \Collection(),
			$eDate
		);

		$eOfferFound = $cOffer->find(fn(Offer $e) => $e->is($eOffer), limit: 1);
		$h = new OfferUi()->getOffer($this->eShop, $eDate, $eOfferFound, TRUE, NULL);

		$this->assertFalse(str_contains($h, 'data-price-steps='));

	}

	private function createDate(Catalog $eCatalog): \shop\Date {

		$eDate = new \shop\Date([
			'shop' => $this->eShop,
			'type' => \shop\Date::PRIVATE,
			'structure' => $this->eStructure,
			'status' => \shop\Date::ACTIVE,
			'orderStartAt' => date('Y-m-d H:i:s', strtotime('-1 hour')),
			'orderEndAt' => date('Y-m-d H:i:s', strtotime('+3 day')),
			'deliveryDate' => date('Y-m-d', strtotime('+4 day')),
			'points' => [],
			'catalogs' => [$eCatalog['id']],
			'source' => 'date-catalog'
		]);

		\shop\DateLib::create($eDate);

		$eDate = \shop\DateLib::getById($eDate['id']);
		$eDate['shop'] = $this->eShop;
		$eDate['structure'] = $this->eStructure;
		$eDate['ccPoint'] = new \Collection();

		return $eDate;

	}

}
?>
