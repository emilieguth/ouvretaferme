<?php
namespace amap;

/**
 * La grille d'une commande par date (K2a) : une souscription `ORDER_BY_DATE` écrit ses cases date ×
 * produit par `SubscriptionLib::create()`, seul écrivain, et rien d'autre ne change pour une saison
 * de paniers.
 *
 * Ce qui s'y prouve :
 * 1. une grille de 2 produits × 3 dates s'écrit en six cases, au prix figé de chaque produit, sous
 *    les trois dates retenues ; la souscription ne porte ni formule ni prix, et une case vide ou à
 *    zéro n'a pas de ligne ;
 * 2. une case d'un produit hors contrat, ou d'une date hors de la période, est refusée sous son
 *    champ `number[<distribution>_<product>]` ; une quantité négative l'est par le schéma ;
 * 3. une grille vide est refusée par le minimum commun, `dates.minimum` ;
 * 4. une formule postée sur ce profil est refusée (`product.unexpected`), et la case d'un produit sans
 *    prix l'est sous son champ (`number.priced`) ;
 * 5. l'absence est refusée par `acceptAbsent()` sur ce profil, la souscription comme chacune de ses
 *    dates, et la route le dit ;
 * 6. une saison de paniers exige toujours sa formule (`product.missing`), refuse une formule sans prix
 *    (`product.priced`) et fige toujours son prix ;
 * 7. la suppression d'un brouillon emporte ses cases.
 *
 * Le décor passe lui-même le contrat à `prepareCreateCollection()` comme seul contrat souscriptible : la liste
 * des contrats souscriptibles n'est pas ce que la grille éprouve, `SubscriptionOrder` la tient.
 *
 * Décor : `SubscriptionFixtureTest`, le contrat de la scène passé en commande par date, une seconde
 * ligne de produit à un autre prix.
 *
 * Lancement : dev/test package=amap file=SubscriptionGrid
 */
class SubscriptionGridTest extends SubscriptionFixtureTest {

	public function testTheGridWritesOneLinePerFilledCell(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4);
		[$eProductSecond, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		$number = [];

		foreach([0, 1, 2] as $position) {
			$number[$this->nth($cDistribution, $position)['id'].'_'.$eProduct['id']] = '2';
			$number[$this->nth($cDistribution, $position)['id'].'_'.$eProductSecond['id']] = '1.5';
		}

		// La quatrième date de la saison reste dans la grille, à zéro et vide : elle n'écrit rien, et
		// n'est pas retenue.
		$eDistributionEmpty = $this->nth($cDistribution, 3);
		$number[$eDistributionEmpty['id'].'_'.$eProduct['id']] = '0';
		$number[$eDistributionEmpty['id'].'_'.$eProductSecond['id']] = '';

		[$eSubscription, $fails] = $this->subscribeGrid($eStructureAmap, $eContract, $this->postGrid($eContract, $eCustomer, $ePoint, $number));

		$this->assertEquals([], $fails, 'la grille est refusée');

		$this->assertTrue($eSubscription->exists(), 'la souscription n\'est pas écrite');

		$eSubscriptionRead = Subscription::model()
			->select(['product', 'unitPrice'])
			->whereId($eSubscription)
			->get();

		$this->assertTrue($eSubscriptionRead['product']->empty(), 'la commande par date porte une formule');
		$this->assertEquals(NULL, $eSubscriptionRead['unitPrice'], 'la commande par date porte un prix de formule');

		$cSubscriptionDistribution = SubscriptionDistribution::model()
			->select(['id', 'distribution', 'status'])
			->whereSubscription($eSubscription)
			->getCollection(NULL, NULL, 'id');

		$this->assertEquals(3, $cSubscriptionDistribution->count(), 'les trois dates ne sont pas retenues');

		$cSubscriptionDistributionProduct = SubscriptionDistributionProduct::model()
			->select(['subscriptionDistribution', 'product', 'unitPrice', 'number'])
			->whereSubscriptionDistribution('IN', $cSubscriptionDistribution)
			->getCollection();

		$this->assertEquals(6, $cSubscriptionDistributionProduct->count(), 'la grille n\'écrit pas une case par date et par produit');

		foreach($cSubscriptionDistributionProduct as $eSubscriptionDistributionProduct) {

			$isFirst = ($eSubscriptionDistributionProduct['product']->is($eProduct));

			$this->assertEquals($isFirst ? 3.5 : 5.0, $eSubscriptionDistributionProduct['unitPrice'], 'le prix figé n\'est pas celui de la ligne du contrat');
			$this->assertEquals($isFirst ? 2.0 : 1.5, $eSubscriptionDistributionProduct['number'], 'la quantité de la case n\'est pas celle postée');

		}

		// Un brouillon supprimé emporte ses cases, sans quoi elles resteraient rattachées à des dates
		// qui n'existent plus.
		SubscriptionLib::delete($eSubscription);

		$this->assertEquals(0, SubscriptionDistributionProduct::model()->whereSubscriptionDistribution('IN', $cSubscriptionDistribution)->count(), 'la suppression laisse des cases derrière elle');

	}

	public function testACellOutsideTheContractIsRefusedUnderItsField(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);
		[, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		$eDistribution = $this->nth($cDistribution, 0);

		// Un produit de la même structure, que le contrat ne retient pas.
		$eProductOutside = $this->product(4.0);

		$indexOutside = $eDistribution['id'].'_'.$eProductOutside['id'];

		[$eSubscription, $fails] = $this->subscribeGrid($eStructureAmap, $eContract, $this->postGrid($eContract, $eCustomer, $ePoint, [
			$eDistribution['id'].'_'.$eProduct['id'] => '1',
			$indexOutside => '1'
		]));

		$this->assertTrue($this->hasFail($fails, 'SubscriptionDistributionProduct::number.selectable', 'number['.$indexOutside.']'), 'une case hors contrat n\'est pas refusée sous son champ');
		$this->assertFalse($eSubscription->exists(), 'une grille refusée écrit une souscription');

		// Une distribution de la saison que la période de la souscription ne couvre pas.
		$this->movePeriod($eContract, $this->getDeliveryDate($this->nth($cDistribution, 1)), $this->getDeliveryDate($this->nth($cDistribution, 2)));

		$indexBefore = $eDistribution['id'].'_'.$eProduct['id'];

		[, $fails] = $this->subscribeGrid($eStructureAmap, $eContract, $this->postGrid($eContract, $eCustomer, $ePoint, [
			$this->nth($cDistribution, 1)['id'].'_'.$eProduct['id'] => '1',
			$indexBefore => '1'
		]));

		$this->assertTrue($this->hasFail($fails, 'SubscriptionDistributionProduct::number.selectable', 'number['.$indexBefore.']'), 'une case hors période n\'est pas refusée sous son champ');

		$indexNegative = $this->nth($cDistribution, 1)['id'].'_'.$eProduct['id'];

		[, $fails] = $this->subscribeGrid($eStructureAmap, $eContract, $this->postGrid($eContract, $eCustomer, $ePoint, [
			$indexNegative => '-1'
		]));

		$this->assertTrue($this->hasFail($fails, 'SubscriptionDistributionProduct::number.check', 'number['.$indexNegative.']'), 'une quantité négative n\'est pas refusée sous son champ');

		[, $fails] = $this->subscribeGrid($eStructureAmap, $eContract, $this->postGrid($eContract, $eCustomer, $ePoint, [
			$indexNegative => ['1']
		]));

		$this->assertTrue($this->hasFail($fails, 'SubscriptionDistributionProduct::number.check', 'number['.$indexNegative.']'), 'une quantité postée en tableau n\'est pas refusée sous son champ');

		[, $fails] = $this->subscribeGrid($eStructureAmap, $eContract, $this->postGrid($eContract, $eCustomer, $ePoint, [
			'forged' => '1'
		]));

		$this->assertTrue($this->hasFail($fails, 'SubscriptionDistributionProduct::number.selectable', 'number[forged]'), 'un index qui ne nomme ni date ni produit n\'est pas refusé');

	}

	public function testAnEmptyGridFallsOnTheMinimum(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);
		[, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		foreach([[], [$this->nth($cDistribution, 0)['id'].'_'.$eProduct['id'] => '']] as $number) {

			[$eSubscription, $fails] = $this->subscribeGrid($eStructureAmap, $eContract, $this->postGrid($eContract, $eCustomer, $ePoint, $number));

			$this->assertTrue($this->hasFail($fails, 'Subscription::dates.minimum', 'kept'), 'une grille vide n\'est pas refusée par le minimum ('.count($number).' case postée)');
			$this->assertFalse($eSubscription->exists(), 'une grille vide écrit une souscription');

		}

	}

	public function testAFormulaIsRefusedOnAnOrderByDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);
		[, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		$input = $this->postGrid($eContract, $eCustomer, $ePoint, [$this->nth($cDistribution, 0)['id'].'_'.$eProduct['id'] => '1']);
		$input['product'] = $eProduct['id'];

		[$eSubscription, $fails] = $this->subscribeGrid($eStructureAmap, $eContract, $input);

		$this->assertTrue($this->hasFail($fails, 'Subscription::product.unexpected', 'product'), 'une formule postée sur une commande par date n\'est pas refusée');
		$this->assertFalse($eSubscription->exists(), 'une formule refusée écrit une souscription');

	}

	public function testAProductWithoutPriceIsRefusedUnderItsCell(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, , $ePoint, $cDistribution] = $this->scene(3);
		[, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		$eProductUnpriced = $this->unpriced($eContract);

		$index = $this->nth($cDistribution, 0)['id'].'_'.$eProductUnpriced['id'];

		[$eSubscription, $fails] = $this->subscribeGrid($eStructureAmap, $eContract, $this->postGrid($eContract, $eCustomer, $ePoint, [$index => '1']));

		$this->assertTrue($this->hasFail($fails, 'SubscriptionDistributionProduct::number.priced', 'number['.$index.']'), 'une case d\'un produit sans prix n\'est pas refusée sous son champ');
		$this->assertFalse($eSubscription->exists(), 'une case sans prix écrit une souscription');

	}

	/**
	 * Chez un producteur assujetti, une case d'un produit sans taux de TVA deviendrait une ligne de
	 * vente sans taux : elle est refusée sous son champ, et la grille ne propose pas le produit.
	 */
	public function testAProductWithoutVatRateIsRefusedUnderItsCell(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, , $ePoint, $cDistribution] = $this->scene(3);
		[$eProductSecond, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		$eStructureProducer = \structure\StructureLib::getById($eProductSecond['structure']['id']);

		$this->inStructure($eProductSecond['structure'], fn() => \product\Product::model()->update($eProductSecond, ['vat' => \product\ProductSetting::VAT_UNKNOWN]));

		// `conf()` rend l'instance partagée du processus : elle se remet en place pour les cas suivants
		$hasVat = $this->inStructure($eStructureProducer, fn() => $eStructureProducer->conf()['hasVat']);
		$this->inStructure($eStructureProducer, fn() => $eStructureProducer->conf()['hasVat'] = TRUE);

		try {

			$index = $this->nth($cDistribution, 0)['id'].'_'.$eProductSecond['id'];

			[$eSubscription, $fails] = $this->subscribeGrid($eStructureAmap, $eContract, $this->postGrid($eContract, $eCustomer, $ePoint, [$index => '1']));

			$this->assertTrue($this->hasFail($fails, 'SubscriptionDistributionProduct::number.vat', 'number['.$index.']'), 'une case d\'un produit sans taux n\'est pas refusée sous son champ');
			$this->assertFalse($eSubscription->exists(), 'une case sans taux écrit une souscription');
			$this->assertFalse($eSubscription['cContractProductOffered']->offsetExists($eProductSecond['id']), 'la grille propose le produit sans taux');

		} finally {
			$this->inStructure($eStructureProducer, fn() => $eStructureProducer->conf()['hasVat'] = $hasVat);
		}

	}

	public function testTheAbsenceIsRefusedOnAnOrderByDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);
		[, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		$number = [];

		foreach($cDistribution as $eDistribution) {
			$number[$eDistribution['id'].'_'.$eProduct['id']] = '1';
		}

		[$eSubscription, $fails] = $this->subscribeGrid($eStructureAmap, $eContract, $this->postGrid($eContract, $eCustomer, $ePoint, $number));

		if($this->assertDecorPresent($fails === [], 'une commande par date écrite pour peser son absence') === FALSE) {
			return;
		}

		SubscriptionLib::sign($eSubscription, $this->consent());

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id']);

		$this->assertEquals(Subscription::SIGNED, $eSubscriptionRead['status'], 'la commande par date n\'est pas signée');
		$this->assertFalse($eSubscriptionRead->acceptAbsent(), 'une commande par date accepte une absence');

		$eSubscriptionDistribution = SubscriptionDistribution::model()
			->select(SubscriptionDistribution::getSelection())
			->whereSubscription($eSubscription)
			->whereDistribution($this->nth($cDistribution, 1))
			->get();

		$this->assertFalse($eSubscriptionDistribution->acceptAbsent(), 'une date d\'une commande par date accepte une absence');

		// Le producteur pose toujours une absence ailleurs : c'est donc l'état qui refuse ici, pas le droit.
		$states = \ModuleModel::getTransactionStates();

		$this->assertEquals([\FailAction::class, 'SubscriptionDistribution::absent.refused'], $this->executePage('amap/subscriptionDistribution:doAbsent', ['id' => $eSubscriptionDistribution['id']]), 'la route pose une absence sur une commande par date');
		$this->assertEquals($states, \ModuleModel::getTransactionStates(), 'le refus d\'une absence sur une commande par date laisse une transaction ouverte');

	}

	public function testTheSeasonBasketStillRequiresItsFormula(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);

		$eCustomer = $this->customer($eStructureAmap, 'Élise');

		$input = $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds());
		$input['product'] = '';

		$eSubscription = SubscriptionLib::getNew($eContract);

		$fw = new \FailWatch();

		SubscriptionLib::prepareCreate($eSubscription, $eStructureAmap);
		SubscriptionLib::prepareKept($eSubscription, $input);

		$eSubscription->build(SubscriptionLib::getPropertiesCreateByContract($eContract), $input);

		$this->assertTrue($this->hasFail($fw->format(), 'Subscription::product.missing', 'product'), 'une saison de paniers se souscrit sans formule');

		$eProductUnpriced = $this->unpriced($eContract);

		$input = $this->post($eContract, $eCustomer, $eProductUnpriced, $ePoint, $cDistribution->getIds());

		$eSubscriptionUnpriced = SubscriptionLib::getNew($eContract);

		$fw = new \FailWatch();

		SubscriptionLib::prepareCreate($eSubscriptionUnpriced, $eStructureAmap);
		SubscriptionLib::prepareKept($eSubscriptionUnpriced, $input);

		$eSubscriptionUnpriced->build(SubscriptionLib::getPropertiesCreateByContract($eContract), $input);

		$this->assertTrue($this->hasFail($fw->format(), 'Subscription::product.priced', 'product'), 'une saison de paniers se souscrit sur une formule sans prix');

		// Chez un producteur assujetti, une formule sans taux de TVA ferait des lignes de vente sans taux
		$eStructureProducer = \structure\StructureLib::getById($eProduct['structure']['id']);

		$this->inStructure($eProduct['structure'], fn() => \product\Product::model()->update($eProduct, ['vat' => \product\ProductSetting::VAT_UNKNOWN]));

		// `conf()` rend l'instance partagée du processus : elle se remet en place pour les cas suivants
		$hasVat = $this->inStructure($eStructureProducer, fn() => $eStructureProducer->conf()['hasVat']);
		$this->inStructure($eStructureProducer, fn() => $eStructureProducer->conf()['hasVat'] = TRUE);

		try {

			$input = $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds());

			$eSubscriptionUntaxed = SubscriptionLib::getNew($eContract);

			$fw = new \FailWatch();

			SubscriptionLib::prepareCreate($eSubscriptionUntaxed, $eStructureAmap);
			SubscriptionLib::prepareKept($eSubscriptionUntaxed, $input);

			$this->assertEquals([], $eSubscriptionUntaxed['cContractProductOffered']->find(fn(ContractProduct $eContractProduct) => $eContractProduct['product']->is($eProduct))->getIds(), 'le formulaire propose la formule sans taux');

			$eSubscriptionUntaxed->build(SubscriptionLib::getPropertiesCreateByContract($eContract), $input);

			$this->assertTrue($this->hasFail($fw->format(), 'Subscription::product.vat', 'product'), 'une saison de paniers se souscrit sur une formule sans taux de TVA');

		} finally {
			$this->inStructure($eStructureProducer, fn() => $eStructureProducer->conf()['hasVat'] = $hasVat);
		}

		$this->inStructure($eProduct['structure'], fn() => \product\Product::model()->update($eProduct, ['vat' => array_search(0.0, \product\ProductSetting::getVatRates($eStructureProducer), TRUE)]));

		$eSubscription = $this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds()));

		$eSubscriptionRead = Subscription::model()
			->select(['product', 'unitPrice'])
			->whereId($eSubscription)
			->get();

		$this->assertEquals($eProduct['id'], $eSubscriptionRead['product']['id'], 'la saison de paniers perd sa formule');
		$this->assertEquals(3.5, $eSubscriptionRead['unitPrice'], 'la saison de paniers ne fige plus son prix');

		$this->assertEquals(0, SubscriptionDistributionProduct::model()->whereSubscriptionDistribution('IN', SubscriptionDistributionLib::getBySubscription($eSubscription))->count(), 'une saison de paniers écrit des cases de grille');

	}

	private function hasFail(array $fails, string $name, string $wrapper): bool {

		foreach($fails as [$failName, , $failWrapper]) {

			if($failName === $name and $failWrapper === $wrapper) {
				return TRUE;
			}

		}

		return FALSE;

	}

}
?>
