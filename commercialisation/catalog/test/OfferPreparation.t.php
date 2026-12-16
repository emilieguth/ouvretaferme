<?php
namespace catalog;

/**
 * Le lot L2 du chantier 0.2 : un produit qui demande de la fabrication ferme sa commande avant d'être
 * livré. `product.preparationDays` et `product.preparationTime`, un nombre de jours avant
 * `shop\Date.deliveryDate` et l'heure de ce jour-là. Ils remplacent le 2026-09-23 un délai en heures,
 * `preparationDelay` : les délais éprouvés ici sont ceux de l'époque, convertis à l'identique.
 *
 * Le catalogue pouvait redéfinir ce délai jusqu'au 2026-09-07 au soir : un arbitrage a retiré la
 * redéfinition et la colonne `productOffer.preparationDelay` avec elle. Le produit est la seule
 * source, et `Offer::getPreparationDelay()` n'est plus qu'une délégation.
 *
 * Le point de référence a été retourné le 2026-09-07 (demande R2-1) : il partait de `orderEndAt`, il
 * part de la livraison. Une reprise qui l'y ramènerait doit faire rougir ce fichier.
 *
 * Ce qui est éprouvé ici : l'héritage du délai entre le produit et l'offre, la borne calculée sur la
 * date de livraison, la règle « la limite ferme l'ajout, elle ne retire rien », et le choix de la
 * livraison qui accueille le produit ensuite.
 *
 * Décor : une boutique, deux produits, un catalogue et des offres, tous créés dans la transaction
 * par `CatalogFixtureTest`. Isolation par transaction, annulée en tearDown().
 *
 * Lancement : dev/test package=product file=OfferPreparation
 */
class OfferPreparationTest extends CatalogFixtureTest {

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
		$eCatalog->build(CatalogLib::getPropertiesCreate(), ['name' => 'Délai test '.uniqid(), 'type' => Catalog::PRIVATE, 'availability' => Catalog::CUSTOM], new \PropertyList('create'));
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		CatalogLib::create($eCatalog);

		// Offer::getSelection() résout le catalogue par un cache par structure.
		new \ReflectionProperty(CatalogCrud::class, 'cache')->setValue(NULL, []);

		return $eCatalog;

	}

	/**
	 * Le délai du produit s'écrit en direct : le poser par `ProductLib::update()` ferait construire
	 * tout le formulaire du produit, dont ce test ne dit rien.
	 */
	private function setProductPreparation(\product\Product $eProduct, ?int $days, string $time = '00:00:00'): \product\Product {

		$eProduct['preparationDays'] = $days;
		$eProduct['preparationTime'] = ($days === NULL) ? NULL : $time;

		\product\Product::model()->select(['preparationDays', 'preparationTime'])->update($eProduct);

		return \product\ProductLib::getById($eProduct['id']);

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
			'price' => 3.0,
			'priceInitial' => NULL
		]);

		OfferLib::create($eOffer);

		return $eOffer;

	}

	/**
	 * Une livraison dans `$daysBeforeDelivery` jours, dont les commandes ferment douze heures avant.
	 *
	 * ⚠️ `deliveryDate` est une date sans heure : la borne tombe à 00:00 du jour de livraison, donc
	 * entre `($daysBeforeDelivery - 1) * 24` et `$daysBeforeDelivery * 24` heures d'ici selon l'heure
	 * qu'il est. Les délais éprouvés ci-dessous tombent tous **hors** de cet intervalle, sans quoi le
	 * même test passerait le matin et échouerait le soir.
	 */
	private function createDate(Catalog $eCatalog, int $daysBeforeDelivery = 3): \shop\Date {

		$deliveryDate = date('Y-m-d', strtotime('+'.$daysBeforeDelivery.' day'));

		$eDate = new \shop\Date([
			'shop' => $this->eShop,
			'type' => \shop\Date::PRIVATE,
			'structure' => $this->eStructure,
			'status' => \shop\Date::ACTIVE,
			'orderStartAt' => date('Y-m-d H:i:s', strtotime('-1 hour')),
			'orderEndAt' => date('Y-m-d H:i:s', strtotime($deliveryDate) - 12 * 3600),
			'deliveryDate' => $deliveryDate,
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

	private function getOffer(\shop\Date $eDate, Offer $eOffer, \Collection $cDateNext = new \Collection()): Offer {

		return OfferLib::getByDate($eDate, public: TRUE, cDateNext: $cDateNext)[$eOffer['id']];

	}

	private function getItems(float $number, \product\Product $eProduct = new \product\Product()): \Collection {

		if($eProduct->empty()) {
			$eProduct = $this->getProduct();
		}

		return new \Collection([
			new \selling\Item(['product' => $eProduct, 'number' => $number])
		]);

	}

	/** Sans délai nulle part, la limite reste celle de la livraison et rien ne change. */
	public function testNoDelayNeverCloses(): void {

		$this->setProductPreparation($this->getProduct(), NULL);

		$eCatalog = $this->createCatalog();
		$eOffer = $this->createOffer($eCatalog);
		$eDate = $this->createDate($eCatalog, daysBeforeDelivery: 2);

		$eOfferLoaded = $this->getOffer($eDate, $eOffer);

		$this->assertEquals(NULL, $eOfferLoaded->getPreparationDelay());
		$this->assertEquals(NULL, $eOfferLoaded->getPreparationEndAt($eDate));
		$this->assertFalse($eOfferLoaded->isPreparationClosed($eDate), 'la veille de la livraison, sans délai, le produit reste commandable');

	}

	/** Le délai du produit s'applique aux offres qui n'en portent pas. */
	public function testProductDelayAppliesToTheOffer(): void {

		$this->setProductPreparation($this->getProduct(), 3);

		$eCatalog = $this->createCatalog();
		$eOffer = $this->createOffer($eCatalog);
		$eDate = $this->createDate($eCatalog, daysBeforeDelivery: 2);

		$eOfferLoaded = $this->getOffer($eDate, $eOffer);

		$this->assertEquals(['days' => 3, 'time' => '00:00:00'], $eOfferLoaded->getPreparationDelay());
		$this->assertTrue($eOfferLoaded->isPreparationClosed($eDate), '72 heures de délai sur une livraison à moins de 48 heures : c\'est trop tard');

	}

	/**
	 * Deux offres du même catalogue portant deux produits suivent chacune le délai de leur produit.
	 *
	 * C'est ce que la redéfinition par catalogue permettait de contredire, et que son retrait rend
	 * inatteignable : le catalogue n'a plus rien à dire sur le sujet.
	 */
	public function testDelayFollowsTheProductAndOnlyIt(): void {

		$this->setProductPreparation($this->getProduct(), 1);
		$this->setProductPreparation($this->getProductOther(), 4);

		$eCatalog = $this->createCatalog();
		$eDate = $this->createDate($eCatalog, daysBeforeDelivery: 3);

		$eOfferShorter = $this->createOffer($eCatalog);
		$eOfferLonger = $this->createOffer($eCatalog, [], $this->getProductOther());

		$this->assertEquals(['days' => 1, 'time' => '00:00:00'], $this->getOffer($eDate, $eOfferShorter)->getPreparationDelay());
		$this->assertFalse($this->getOffer($eDate, $eOfferShorter)->isPreparationClosed($eDate), 'ce produit demande moins que la livraison ne laisse');

		$this->assertEquals(['days' => 4, 'time' => '00:00:00'], $this->getOffer($eDate, $eOfferLonger)->getPreparationDelay());
		$this->assertTrue($this->getOffer($eDate, $eOfferLonger)->isPreparationClosed($eDate), 'et celui-là en demande plus');

		// Le sort de la colonne retirée : rien sur l'offre ne peut plus contredire le produit.
		$this->assertFalse(Offer::model()->hasProperty('preparationDays'), 'la redéfinition par catalogue est retirée du schéma');
		$this->assertFalse(in_array('preparationDays', OfferLib::getPropertiesUpdate()($eOfferShorter)));

	}

	/**
	 * La borne se compte sur `deliveryDate`.
	 *
	 * C'est la moitié de la demande R2-1 : le champ dit « jours avant la livraison », et une borne
	 * restée sur `orderEndAt` ferait mentir l'écran sans rien casser d'autre.
	 */
	public function testLimitIsDeliveryMinusDelay(): void {

		$this->setProductPreparation($this->getProduct(), 1);

		$eCatalog = $this->createCatalog();
		$eOffer = $this->createOffer($eCatalog);
		$eDate = $this->createDate($eCatalog, daysBeforeDelivery: 3);

		$eOfferLoaded = $this->getOffer($eDate, $eOffer);

		$this->assertEquals(
			date('Y-m-d', strtotime($eDate['deliveryDate'].' - 1 day')).' 00:00:00',
			$eOfferLoaded->getPreparationEndAt($eDate)
		);

		// La fermeture des commandes tombe douze heures avant la livraison : la borne du délai est
		// donc bien avant elle, et un calcul resté sur `orderEndAt` ne rendrait pas cette valeur.
		$this->assertTrue($eOfferLoaded->getPreparationEndAt($eDate) < $eDate['orderEndAt']);

		$this->assertFalse($eOfferLoaded->isPreparationClosed($eDate), 'la livraison est dans plus de 48 heures, un jour de blocage en laisse encore');

	}

	/**
	 * L'heure choisie tombe sur le jour du blocage, et zéro jour bloque le jour même de la livraison.
	 */
	public function testLimitFallsOnTheChosenHour(): void {

		$eCatalog = $this->createCatalog();
		$eOffer = $this->createOffer($eCatalog);
		$eDate = $this->createDate($eCatalog, daysBeforeDelivery: 3);

		$this->setProductPreparation($this->getProduct(), 2, '16:00:00');

		$this->assertEquals(
			date('Y-m-d', strtotime($eDate['deliveryDate'].' - 2 days')).' 16:00:00',
			$this->getOffer($eDate, $eOffer)->getPreparationEndAt($eDate)
		);

		$this->setProductPreparation($this->getProduct(), 0, '09:00:00');

		$this->assertEquals(
			$eDate['deliveryDate'].' 09:00:00',
			$this->getOffer($eDate, $eOffer)->getPreparationEndAt($eDate)
		);

		$this->setProductPreparation($this->getProduct(), 1, '23:59:00');

		$this->assertEquals(
			date('Y-m-d', strtotime($eDate['deliveryDate'].' - 1 day')).' 23:59:00',
			$this->getOffer($eDate, $eOffer)->getPreparationEndAt($eDate)
		);

	}

	/**
	 * Une livraison qui ne dit pas quand elle livre ne ferme jamais.
	 *
	 * 46 dates sur 19 066 sont dans ce cas en base de dev (2026-09-07) : elles ferment leurs
	 * commandes sans annoncer de livraison, et le délai n'a alors rien d'où partir.
	 */
	public function testNoDeliveryDateNeverCloses(): void {

		$this->setProductPreparation($this->getProduct(), 30);

		$eCatalog = $this->createCatalog();
		$eOffer = $this->createOffer($eCatalog);
		$eDate = $this->createDate($eCatalog);

		\shop\Date::model()->select(['deliveryDate'])->update($eDate->merge(['deliveryDate' => NULL]));
		$eDateOpen = \shop\DateLib::getById($eDate['id']);
		$eDateOpen['shop'] = $this->eShop;

		$this->assertEquals(NULL, $eOffer->merge(['product' => $this->getProduct()])->getPreparationEndAt($eDateOpen));
		$this->assertFalse($eOffer->isPreparationClosed($eDateOpen), 'trente jours de délai sur une livraison sans date');

	}

	/**
	 * Rien de commandé : le compteur tombe à zéro et la carte s'éteint.
	 *
	 * C'est `order` à 0 qui retire le sélecteur (`OfferUi::getOffer()`), et `ordered` à 0 qui
	 * distingue la fermeture par délai d'une rupture de stock.
	 */
	public function testClosedOfferWithNothingOrderedGivesZero(): void {

		$this->setProductPreparation($this->getProduct(), 3);

		$eCatalog = $this->createCatalog();
		$eOffer = $this->createOffer($eCatalog);
		$eDate = $this->createDate($eCatalog, daysBeforeDelivery: 2);

		[
			'order' => $order,
			'ordered' => $ordered
		] = OfferLib::getReallyAvailable($this->getOffer($eDate, $eOffer), $this->getProduct(), new \Collection(), $eDate);

		$this->assertEquals(0, $order);
		$this->assertEquals(0, $ordered);

	}

	/** Ce qui est déjà commandé reste commandable : la limite ferme l'ajout, elle ne retire rien. */
	public function testClosedOfferKeepsWhatIsAlreadyOrdered(): void {

		$this->setProductPreparation($this->getProduct(), 3);

		$eCatalog = $this->createCatalog();
		$eOffer = $this->createOffer($eCatalog);
		$eDate = $this->createDate($eCatalog, daysBeforeDelivery: 2);

		[
			'order' => $order,
			'ordered' => $ordered
		] = OfferLib::getReallyAvailable($this->getOffer($eDate, $eOffer), $this->getProduct(), $this->getItems(3.0), $eDate);

		$this->assertEquals(3.0, $order, 'le compteur est borné à ce qui est déjà en commande');
		$this->assertEquals(3.0, $ordered);

	}

	/** Sans livraison, aucune fermeture ne s'applique : une offre lue par catalogue n'en a pas. */
	public function testWithoutDateNothingCloses(): void {

		$this->setProductPreparation($this->getProduct(), 30);

		$eCatalog = $this->createCatalog();
		$eOffer = $this->createOffer($eCatalog);
		$eDate = $this->createDate($eCatalog, daysBeforeDelivery: 2);

		[
			'order' => $order
		] = OfferLib::getReallyAvailable($this->getOffer($eDate, $eOffer), $this->getProduct(), new \Collection());

		$this->assertEquals(NULL, $order, 'sans livraison, la disponibilité reste celle de l\'offre');

	}

	/** La collection porte l'état de chaque offre après `getByDate()`. */
	public function testApplyPreparationFillsThePack(): void {

		$this->setProductPreparation($this->getProduct(), 3);

		$eCatalog = $this->createCatalog();
		$eOffer = $this->createOffer($eCatalog);
		$eDate = $this->createDate($eCatalog, daysBeforeDelivery: 2);

		$preparation = $this->getOffer($eDate, $eOffer)['preparation'];

		$this->assertEquals(['days' => 3, 'time' => '00:00:00'], $preparation['delay']);
		$this->assertTrue($preparation['closed']);
		$this->assertTrue($preparation['eDateNext']->empty(), 'aucune autre livraison n\'a été donnée');

	}

	/**
	 * La livraison de retour est la première dont la date laisse le délai tenable.
	 *
	 * Trois livraisons, à 2, 3 et 5 jours. Avec un blocage 4 jours avant à 16:00, les deux premières
	 * ferment avant-hier et hier, la troisième demain : seule elle tient, quelle que soit l'heure à
	 * laquelle le test tourne.
	 */
	public function testNextDeliveryIsTheFirstThatFitsTheDelay(): void {

		$this->setProductPreparation($this->getProduct(), 4, '16:00:00');

		$eCatalog = $this->createCatalog();
		$eOffer = $this->createOffer($eCatalog);

		$eDate = $this->createDate($eCatalog, daysBeforeDelivery: 2);
		$eDateTooSoon = $this->createDate($eCatalog, daysBeforeDelivery: 3);
		$eDateFits = $this->createDate($eCatalog, daysBeforeDelivery: 5);

		$cDateNext = new \Collection([
			$eDateFits['id'] => $eDateFits,
			$eDate['id'] => $eDate,
			$eDateTooSoon['id'] => $eDateTooSoon
		]);

		$preparation = $this->getOffer($eDate, $eOffer, $cDateNext)['preparation'];

		$this->assertEquals($eDateFits['id'], $preparation['eDateNext']['id'], 'la première qui tient, pas la première tout court');

	}

	/** Aucune livraison ne tient le délai : la carte se tait sur le retour. */
	public function testNoFittingDeliveryLeavesTheDateEmpty(): void {

		$this->setProductPreparation($this->getProduct(), 4, '16:00:00');

		$eCatalog = $this->createCatalog();
		$eOffer = $this->createOffer($eCatalog);

		$eDate = $this->createDate($eCatalog, daysBeforeDelivery: 2);
		$eDateTooSoon = $this->createDate($eCatalog, daysBeforeDelivery: 3);

		$cDateNext = new \Collection([
			$eDate['id'] => $eDate,
			$eDateTooSoon['id'] => $eDateTooSoon
		]);

		$preparation = $this->getOffer($eDate, $eOffer, $cDateNext)['preparation'];

		$this->assertTrue($preparation['eDateNext']->empty());

	}

	/**
	 * Le panier envoyé après la limite est traité comme un produit devenu indisponible, et le
	 * client lit lequel des deux motifs l'a raboté.
	 */
	public function testBasketNamesThePreparationDelay(): void {

		$this->setProductPreparation($this->getProduct(), 3);
		$this->setProductPreparation($this->getProductOther(), NULL);

		$eCatalog = $this->createCatalog();
		$eOfferClosed = $this->createOffer($eCatalog);
		$eOfferOpen = $this->createOffer($eCatalog, ['limitMax' => 2.0], $this->getProductOther());

		$eDate = $this->createDate($eCatalog, daysBeforeDelivery: 2);
		$cOffer = OfferLib::getByDate($eDate, public: TRUE);

		$warning = FALSE;
		$basket = \shop\BasketLib::checkAvailableProducts([
			$this->getProduct()['id'] => ['number' => 4],
			$this->getProductOther()['id'] => ['number' => 4]
		], $cOffer, new \Collection(), $eDate, $warning);

		$this->assertTrue($warning);
		$this->assertEquals('preparation', $basket[$this->getProduct()['id']]['warning'], 'fermé par le délai');
		$this->assertEquals(0.0, $basket[$this->getProduct()['id']]['number'], 'en float, comme toute quantité du panier, que l\'écran lit à zéro strict');
		$this->assertEquals('number', $basket[$this->getProductOther()['id']]['warning'], 'raboté par le maximum par commande');
		$this->assertEquals(2.0, $basket[$this->getProductOther()['id']]['number']);

	}

	/**
	 * La carte éteinte, telle qu'elle est rendue.
	 *
	 * Le test appelle l'UI plutôt que de croire la règle : neuf assertions de Lib ne disent rien de
	 * ce que le client lit.
	 */
	public function testCardIsOffWhenNothingIsOrdered(): void {

		$this->setProductPreparation($this->getProduct(), 3);

		$eCatalog = $this->createCatalog();
		$eOffer = $this->createOffer($eCatalog);
		$eDate = $this->createDate($eCatalog, daysBeforeDelivery: 2);

		$h = $this->render($eDate, $eOffer, new \Collection());

		$this->assertTrue($this->isOff($h), 'la carte porte la classe éteinte');
		$this->assertFalse(str_contains($h, 'shop-product-number'), 'sans sélecteur de quantité');

	}

	/**
	 * Ce qui est déjà commandé laisse la carte allumée, et la carte dit pourquoi le « + » s'arrête.
	 *
	 * Remarque R2 de la recette du 2026-09-07 : la borne était appliquée mais muette, et la carte
	 * prenait la branche ordinaire, qui ne parle que du colisage, du minimum, du maximum et du stock.
	 * Une borne qui refuse en silence est pire qu'une carte éteinte, qui au moins s'explique.
	 */
	public function testCardExplainsTheCapWhenSomethingIsOrdered(): void {

		$this->setProductPreparation($this->getProduct(), 3);

		$eCatalog = $this->createCatalog();
		$eOffer = $this->createOffer($eCatalog);
		$eDate = $this->createDate($eCatalog, daysBeforeDelivery: 2);

		$h = $this->render($eDate, $eOffer, $this->getItems(3.0));

		$this->assertFalse($this->isOff($h), 'la carte reste allumée');
		$this->assertTrue(str_contains($h, 'shop-product-number'), 'le sélecteur reste, pour pouvoir réduire');

		$this->setProductPreparation($this->getProduct(), NULL);

		$this->assertTrue(strip_tags($h) !== strip_tags($this->render($eDate, $eOffer, $this->getItems(3.0))), 'et dit pourquoi le compteur est borné');

	}

	/** Sans délai, la carte ne dit rien de plus qu\'avant ce lot. */
	public function testCardSaysNothingWithoutDelay(): void {

		$this->setProductPreparation($this->getProduct(), NULL);

		$eCatalog = $this->createCatalog();
		$eOffer = $this->createOffer($eCatalog);
		$eDate = $this->createDate($eCatalog, daysBeforeDelivery: 2);

		$h = $this->render($eDate, $eOffer, new \Collection());

		$this->assertFalse($this->isOff($h));
		$this->assertTrue(str_contains($h, 'shop-product-number'));

	}

	/**
	 * La classe éteinte, sur la carte et non ailleurs.
	 *
	 * Un `str_contains('shop-product-off')` nu répond vrai sur `shop-product-off-info`, l'annotation
	 * que la carte éteinte porte de toute façon : le contrôle passait au vert après avoir retiré la
	 * classe, mesuré le 2026-09-07.
	 */
	private function isOff(string $h): bool {

		return (bool)preg_match('/class="shop-product[^"]*\bshop-product-off\b[^-]/', $h);

	}

	/**
	 * Rend la carte publique de cette offre.
	 *
	 * `findAvailable()` pose `reallyAvailable`, que la carte exige : c\'est le chemin de la page
	 * publique, et le reprendre ici plutôt que de poser la propriété à la main est ce qui fait que le
	 * test voit ce que le client voit.
	 */
	private function render(\shop\Date $eDate, Offer $eOffer, \Collection $cItem): string {

		$eDate['productsIndex'] = 'product';

		// `findAvailable()` empile par position et non par identifiant : la carte se retrouve par son
		// offre, pas par sa clé.
		$cOffer = OfferLib::findAvailable(
			$this->eShop,
			OfferLib::getByDate($eDate, public: TRUE),
			$cItem,
			$eDate
		);

		$eOfferFound = $cOffer->find(fn(Offer $e) => $e->is($eOffer), limit: 1);
		$this->assertTrue($eOfferFound->notEmpty(), 'l\'offre doit être proposée sur cette livraison');

		return new OfferUi()->getOffer($this->eShop, $eDate, $eOfferFound, TRUE, NULL);

	}

	/**
	 * Le blocage se lit comme il se règle, en jours avant la livraison et à une heure.
	 */
	public function testDelayLabelReadsDaysAndHour(): void {

		$this->assertEquals('le jour de la livraison, à 09:00', OfferUi::getPreparationDelayLabel(['days' => 0, 'time' => '09:00:00']));
		$this->assertEquals('1 jour avant la livraison, à 23:59', OfferUi::getPreparationDelayLabel(['days' => 1, 'time' => '23:59:00']));
		$this->assertEquals('3 jours avant la livraison, à 16:00', OfferUi::getPreparationDelayLabel(['days' => 3, 'time' => '16:00:00']));

	}

	/**
	 * Le délai se règle à la modification, jamais à la création.
	 *
	 * Arbitrage du 2026-09-07 : à la création, le producteur nomme son produit, il ne pèse
	 * pas encore ses contraintes de fabrication. Le champ a donc quitté le formulaire de création
	 * **et** `getPropertiesCreate()` — retirer l'un sans l'autre laisse une propriété que rien ne
	 * poste, ou un champ que `build()` ignore en silence.
	 *
	 * Il reste hors de l'API des deux côtés : `ModuleApi::convertProperties()` exige que le corps
	 * porte toute la liste, et une propriété de plus refuserait tous les appelants existants.
	 */
	public function testPropertyIsBuiltOnUpdateOnly(): void {

		$eCatalog = $this->createCatalog();
		$eOffer = $this->createOffer($eCatalog);
		$eProduct = $this->getProduct();

		$this->assertFalse(in_array('preparationDays', OfferLib::getPropertiesUpdate()($eOffer)), 'l\'offre ne construit plus le délai');

		foreach(['preparationDays', 'preparationTime'] as $property) {

			$this->assertTrue(in_array($property, \product\ProductLib::getPropertiesUpdate()($eProduct)), $property);
			$this->assertFalse(in_array($property, \product\ProductLib::getPropertiesUpdate('api')($eProduct)), $property);

			$this->assertFalse(in_array($property, \product\ProductLib::getPropertiesCreate()($eProduct)), 'la création ne construit pas '.$property);
			$this->assertFalse(in_array($property, \product\ProductLib::getPropertiesCreate('api')($eProduct)), $property);

		}

		// L'heure se construit après le jour, dont elle lit la valeur construite.
		$properties = \product\ProductLib::getPropertiesUpdate()($eProduct);
		$this->assertTrue(array_search('preparationDays', $properties) < array_search('preparationTime', $properties));

		// Et l'écran suit la liste : une liste et un formulaire qui divergent se découvrent en
		// production, l'un refusant en silence ce que l'autre propose. `getFieldProfile()` est la
		// méthode que la création et la modification partagent, c'est donc là que le `$for` se prouve.
		$render = new \ReflectionMethod(\product\ProductUi::class, 'getFieldProfile');

		$onCreate = $render->invoke(new \product\ProductUi(), new \util\FormUi(), $eProduct, 'create');
		$onUpdate = $render->invoke(new \product\ProductUi(), new \util\FormUi(), $eProduct, 'update');

		$this->assertFalse(str_contains($onCreate, 'name="preparationDays"'), 'le champ ne se rend pas à la création');
		$this->assertTrue(str_contains($onUpdate, 'name="preparationDays"'), 'mais il se rend à la modification');
		$this->assertTrue(str_contains($onUpdate, 'name="preparationTime"'), 'avec son heure');

	}

	/**
	 * Test-sentinelle : chaque appel de `checkAvailableProducts()` passe bien une livraison.
	 *
	 * `checkAvailableProducts()` a pris un `Date $eDate` requis **en quatrième position** pour ce
	 * lot. Un appelant oublié n'y perd pas la règle, il tombe en `ArgumentCountError` : c'est arrivé
	 * le 2026-09-07 sur `shop/page/public.p.php:515`, la route `:getBasket`, et la page qui suit le
	 * panier a cessé de répondre sur toutes les boutiques. Les neuf suites étaient au vert : un test
	 * qui appelle une fonction ne dit rien des pages qui l'appellent.
	 *
	 * Une première version de ce test inventoriait les **fichiers** appelants et aurait été verte
	 * sur le défaut qu'elle commémore, `public.p.php` étant déjà dans la liste — c'était l'appel
	 * fautif lui-même. La propriété à dériver est le nombre d'arguments, pas le nom du fichier.
	 */
	public function testEveryBasketCallPassesTheDate(): void {

		// Contrôle du contrôle : le compteur doit savoir lire un appel réel, virgules imbriquées
		// dans des crochets, des parenthèses et des chaînes comprises. Sans ces quatre mesures, un
		// compteur faux rendrait le test vert sur n'importe quoi.
		$this->assertEquals(3, self::countArguments("f(POST('a', 'array', []), \$b['c'], \$d);"), 'appels et crochets imbriqués');
		$this->assertEquals(5, self::countArguments("f([1 => ['n' => 4], 2 => ['n' => 1]], \$c, \$i, \$d, \$w);"), 'tableau littéral en premier argument');
		$this->assertEquals(2, self::countArguments("f('une, chaîne', \$b);"), 'virgule dans une chaîne');
		$this->assertEquals(0, self::countArguments("f();"), 'appel sans argument');

		// Et la preuve qu'il sait échouer se fait sur le défaut d'origine, pas sur un défaut
		// inventé : voici la ligne 515 de `shop/page/public.p.php` telle qu'elle était à 08:24 le
		// 2026-09-07, quand la page du panier de toutes les boutiques rendait une erreur fatale.
		// Le nom est coupé en deux pour que le balayage ci-dessous ne prenne pas cet exemple pour un
		// appel réel — il l'a fait, et il avait raison.
		$faulty = "\$basket = \shop\BasketLib::checkAvailable"."Products(POST('products', 'array', []), \$data->eDate['cOffer'], \$data->cItemWrite);";

		$this->assertEquals(3, self::countArguments($faulty), 'la ligne fautive du 07/09 doit se compter à trois arguments');

		$calls = 0;

		// Le balayage descend dans tout l'arbre des packages : borné aux répertoires connus, il
		// manquait `page/configure/`, où le dépôt porte 46 fichiers (remarque du maquetteur, 07/09).
		// `.claude/` porte des copies du dépôt, dont les appels comptés masqueraient la disparition
		// de ceux du produit.
		$files = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator(LIME_DIRECTORY, \FilesystemIterator::SKIP_DOTS)
		);

		foreach($files as $file) {

			if(
				$file->getExtension() !== 'php' or
				str_starts_with($file->getPathname(), LIME_DIRECTORY.'/framework/') or
				str_starts_with($file->getPathname(), LIME_DIRECTORY.'/.claude/')
			) {
				continue;
			}

			$source = file_get_contents($file->getPathname());
			$offset = 0;

			while(($position = strpos($source, 'checkAvailableProducts(', $offset)) !== FALSE) {

				$offset = $position + 1;

				// Ni la déclaration ni une mention en commentaire : seul un appel porte `::` ou `->`
				// juste devant.
				if(in_array(substr($source, $position - 2, 2), ['::', '->'], TRUE) === FALSE) {
					continue;
				}

				// Seuls les appels du produit se comptent : les tests qui appellent la fonction ne partent
				// pas tous dans la copie publiée, et un appel de test ne dit rien d'une page
				if(str_contains($file->getPathname(), '/test/') === FALSE) {
					$calls++;
				}

				$this->assertTrue(
					self::countArguments(substr($source, $position)) >= 4,
					'appel sans livraison : '.ltrim(str_replace(LIME_DIRECTORY, '', $file->getPathname()), '/').', caractère '.$position
				);

			}

		}

		// Sans cette borne, un jour où plus personne n'appelle la fonction, le test resterait vert
		// en ne mesurant rien.
		$this->assertTrue($calls >= 2, 'deux appels du produit au moins sont attendus, la boutique et la vente, trouvé '.$calls);

	}

	/**
	 * Le nombre d'arguments de l'appel qui ouvre `$source`, parenthèses, crochets et chaînes
	 * imbriqués compris.
	 */
	private static function countArguments(string $source): int {

		$position = strpos($source, '(');
		$depth = 0;
		$quote = NULL;
		$commas = 0;
		$hasContent = FALSE;

		for($i = $position + 1; $i < strlen($source); $i++) {

			$char = $source[$i];

			if($quote !== NULL) {

				if($char === '\\') {
					$i++;
				} else if($char === $quote) {
					$quote = NULL;
				}

				continue;

			}

			if($char === ')' and $depth === 0) {
				break;
			}

			$hasContent = ($hasContent or trim($char) !== '');

			if($char === '"' or $char === "'") {
				$quote = $char;
			} else if($char === '(' or $char === '[' or $char === '{') {
				$depth++;
			} else if($char === ')' or $char === ']' or $char === '}') {
				$depth--;
			} else if($char === ',' and $depth === 0) {
				$commas++;
			}

		}

		return $hasContent ? $commas + 1 : 0;

	}

	/**
	 * Zéro jour est un blocage, le jour même de la livraison. Sans jour, l'heure que le menu poste
	 * toujours retombe à NULL ; avec un jour, elle est exigée.
	 */
	public function testSchemaPairsDaysAndHour(): void {

		$build = function(array $input): array {

			$eProduct = $this->getProduct();

			$fw = new \FailWatch();
			$eProduct->build(['preparationDays', 'preparationTime'], $input, new \PropertyList('update'));

			return [$fw, $eProduct];

		};

		[$fw, $eProduct] = $build(['preparationDays' => 0, 'preparationTime' => '23:59:00']);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertEquals([0, '23:59:00'], [$eProduct['preparationDays'], $eProduct['preparationTime']]);

		[$fw, $eProduct] = $build(['preparationDays' => '', 'preparationTime' => '18:00:00']);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertEquals([NULL, NULL], [$eProduct['preparationDays'], $eProduct['preparationTime']]);

		[$fw] = $build(['preparationDays' => 2, 'preparationTime' => '']);
		$this->assertTrue($fw->has('Product::preparationTime.missing'), json_encode($fw->get()));

		[$fw] = $build(['preparationDays' => 2, 'preparationTime' => '24:00']);
		$this->assertTrue($fw->has('Product::preparationTime.check'), json_encode($fw->get()));

		[$fw] = $build(['preparationDays' => -1, 'preparationTime' => '08:00:00']);
		$this->assertTrue($fw->has('Product::preparationDays.check'), json_encode($fw->get()));
		$this->assertFalse($fw->has('Product::preparationTime.missing'), 'un jour refusé ne fait pas croire à une heure manquante');

	}

}
?>
