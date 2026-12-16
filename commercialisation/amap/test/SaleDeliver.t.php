<?php
namespace amap;

/**
 * La livraison des ventes d'AMAP par la tâche, le lendemain de leur distribution
 * (`SaleLib::deliverDueByAmap()`, que le cron `amap/cron/sale:deliver` joue sur tout le parc).
 *
 * Ce qui s'y prouve, l'horloge figée par `setClock()` :
 * 1. le lendemain, la vente passe livrée, signée et débitée de la cagnotte, une seule fois, et un
 *    second passage n'écrit rien ;
 * 2. le jour même de la distribution, et pour une date à venir, rien ne passe ;
 * 3. deux structures sur une même distribution sont livrées chacune sous sa propre garde, et une
 *    structure qui doit des informations légales sans les avoir données est écartée et tracée, sans
 *    arrêter l'autre ;
 * 4. une vente clôturée reste confirmée, comme le bouton « Livrer » la refuserait, et se trace ; la
 *    vente mère d'une commande passée sur la boutique collective de l'AMAP n'entre pas dans la
 *    tâche, ni dans sa notice, et sa vente fille passe livrée ;
 * 5. une distribution annulée ne livre pas ses ventes ;
 * 6. une vente hors AMAP dont la date de boutique porte le numéro d'une distribution reste confirmée :
 *    la borne lit `amapDistribution.shopDate`, jamais l'identifiant de la distribution ;
 * 7. une vente préparée passe livrée comme une vente confirmée.
 *
 * Décor : `SubscriptionFixtureTest`, un contrat réglé par la cagnotte quand le test le demande.
 *
 * Lancement : dev/test package=amap file=SaleDeliver
 */
class SaleDeliverTest extends SubscriptionFixtureTest {

	public function testTheDayAfterDeliversSignsAndDebitsOnce(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$cDistribution, $eContract] = $this->deliveryScene();

		$eContract['paymentMode'] = Contract::WALLET;

		// Sans `build()`, qui ne vérifierait ici que l'appartenance de la valeur à son enum : le décor
		// veut un contrat réglé par la cagnotte, que `PaymentModeTest` éprouve par sa route.
		ContractLib::update($eContract, ['paymentMode']);

		$eDistribution = $this->nth($cDistribution, 0);

		$this->createSales($this->producer($eContract), $cDistribution);

		$eSale = $this->saleOf($eDistribution, 'Agathe');
		$eSaleNext = $this->saleOf($this->nth($cDistribution, 1), 'Agathe');

		$this->credit($eSale['customer'], $eSale['priceIncludingVat'] + 10.0);

		$this->setClock($this->getDeliveryDate($eDistribution).' 20:00:00');
		$this->deliver();

		$this->assertEquals(\selling\Sale::CONFIRMED, $this->readSale($eSale)['preparationStatus'], 'la vente passe livrée le jour même de la distribution');

		$this->setClock($this->dayAfter($eDistribution).' 01:30:00');
		$this->deliver();

		$eSaleRead = $this->readSale($eSale);

		$this->assertEquals(
			[\selling\Sale::DELIVERED, TRUE, \selling\Sale::PAID],
			[$eSaleRead['preparationStatus'], $eSaleRead['secured'], $eSaleRead['paymentStatus']],
			'le lendemain, la vente n\'est pas livrée, signée et réglée par la cagnotte'
		);
		$this->assertEquals(\selling\Sale::CONFIRMED, $this->readSale($eSaleNext)['preparationStatus'], 'la vente d\'une date à venir est livrée');
		$this->assertEquals(10.0, $this->balance($eSale['customer']), 'la cagnotte n\'a pas perdu le montant de la vente');

		$debits = $this->countDebits($eSale['customer']);
		$history = $this->countHistory($eSale);

		$this->assertEquals(1, $debits, 'la cagnotte ne porte pas un seul débit');

		$this->setClock($this->dayAfter($eDistribution).' 02:00:00');
		$this->deliver();

		$this->assertEquals(
			[1, $history, 10.0],
			[$this->countDebits($eSale['customer']), $this->countHistory($eSale), $this->balance($eSale['customer'])],
			'un second passage écrit un débit ou un historique de plus'
		);

	}

	public function testAPreparedSaleIsDeliveredToo(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$cDistribution, $eContract] = $this->deliveryScene();

		$eDistribution = $this->nth($cDistribution, 0);

		$this->createSales($this->producer($eContract), $cDistribution);

		$eSale = $this->saleOf($eDistribution, 'Agathe');

		// Par le geste du producteur qui marque la vente préparée, celui de la liste des ventes.
		\selling\SaleLib::updatePreparationStatusCollection(new \Collection([$eSale['id'] => $eSale]), \selling\Sale::PREPARED);

		$this->assertEquals(\selling\Sale::PREPARED, $this->readSale($eSale)['preparationStatus'], 'la vente n\'est pas préparée avant la tâche');

		$this->setClock($this->dayAfter($eDistribution).' 01:30:00');
		$this->deliver();

		$eSaleRead = $this->readSale($eSale);

		$this->assertEquals(
			[\selling\Sale::DELIVERED, TRUE],
			[$eSaleRead['preparationStatus'], $eSaleRead['secured']],
			'le lendemain, la vente préparée n\'est pas livrée et signée'
		);

	}

	public function testTwoStructuresAreDeliveredEachUnderItsOwnGuard(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$cDistribution, $eContract, $eContractSecond] = $this->deliveryScene(TRUE);

		$eDistribution = $this->nth($cDistribution, 0);

		$this->createSales($this->producer($eContract), $cDistribution);
		$this->createSales($this->producer($eContractSecond), $cDistribution);

		$eSale = $this->saleOf($eDistribution, 'Agathe');
		$eSaleSecond = $this->saleOf($eDistribution, 'Chloé');

		$this->legalize($this->structureSecond);

		$this->assertEquals(
			[$this->structureFirst, $this->structureSecond],
			[$eSale['structure']['id'], $eSaleSecond['structure']['id']],
			'les deux ventes de la date ne sont pas des deux structures productrices'
		);

		$this->setClock($this->dayAfter($eDistribution).' 01:30:00');
		$this->deliver();

		$this->assertEquals(
			[\selling\Sale::DELIVERED, \selling\Sale::DELIVERED],
			[$this->readSale($eSale)['preparationStatus'], $this->readSale($eSaleSecond)['preparationStatus']],
			'les ventes des deux structures ne sont pas livrées toutes les deux'
		);

	}

	public function testAStructureWithoutLegalInfoIsSetAsideAndTraced(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$cDistribution, $eContract, $eContractSecond] = $this->deliveryScene(TRUE);

		$eDistribution = $this->nth($cDistribution, 0);

		$this->createSales($this->producer($eContract), $cDistribution);
		$this->createSales($this->producer($eContractSecond), $cDistribution);

		$eSale = $this->saleOf($eDistribution, 'Agathe');
		$eSaleSecond = $this->saleOf($eDistribution, 'Chloé');

		// Écrite en direct et non par `build()` : la fiche légale n'est pas ce que ce test éprouve, il
		// veut l'état qu'elle laisse quand elle est commencée, une structure qui se déclare
		// juridique sans nom ni ville, que `isLegalInfo()` refuse. La transaction de la méthode le défait.
		\structure\Structure::model()->update($this->getStructure($this->structureSecond), [
			'isLegal' => TRUE,
			'legalName' => NULL,
			'legalCity' => NULL
		]);

		$this->assertFalse(\structure\StructureLib::getById($this->structureSecond)->isLegalInfo(), 'la seconde structure a les informations légales que le test lui retire');

		// Au passage de minuit, la date de la veille se trace, une fois pour la structure.
		$this->setClock($this->dayAfter($eDistribution).' 00:00:00');

		$this->assertError(
			fn() => $this->deliver(),
			FALSE,
			'Ventes d\'AMAP non livrées pour la structure #'.$this->structureSecond.' sur la date #'.$eDistribution['shopDate']['id'].', refusées par structure\\Structure::notLegal'
		);

		$this->assertEquals(
			[\selling\Sale::DELIVERED, \selling\Sale::CONFIRMED],
			[$this->readSale($eSale)['preparationStatus'], $this->readSale($eSaleSecond)['preparationStatus']],
			'la structure sans informations légales arrête l\'autre, ou voit ses ventes livrées'
		);

		// À une autre heure, le même refus se tait.
		$this->setClock($this->dayAfter($eDistribution).' 05:00:00');

		$this->assertNoError(fn() => $this->deliver(), 'le refus se trace à chaque passage');

		$this->assertEquals(\selling\Sale::CONFIRMED, $this->readSale($eSaleSecond)['preparationStatus'], 'la vente de la structure sans informations légales est livrée');

	}

	public function testAClosedSaleStaysConfirmedAndIsTraced(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$cDistribution, $eContract] = $this->deliveryScene();

		$eDistribution = $this->nth($cDistribution, 0);

		$this->createSales($this->producer($eContract), $cDistribution);

		$eSaleClosed = $this->saleOf($eDistribution, 'Agathe');

		// Écrite en direct : aucun geste de l'AMAP ne clôture sa vente, et ce test éprouve seulement que
		// la tâche la refuse comme le bouton.
		\selling\Sale::model()->update($eSaleClosed, ['closed' => TRUE]);

		$this->setClock($this->dayAfter($eDistribution).' 00:00:00');

		$this->assertError(
			fn() => $this->deliver(),
			FALSE,
			'Ventes d\'AMAP #'.$eSaleClosed['id'].' non livrées sur la date #'.$eDistribution['shopDate']['id'].', refusées par leur état'
		);

		$eSaleRead = $this->readSale($eSaleClosed);

		$this->assertEquals(
			[\selling\Sale::CONFIRMED, FALSE],
			[$eSaleRead['preparationStatus'], $eSaleRead['secured']],
			'une vente clôturée est livrée par la tâche'
		);

	}

	/**
	 * Une commande passée sur la boutique collective de l'AMAP, pour une date de distribution, porte une
	 * vente mère chez l'AMAP et une vente fille chez le producteur. La mère ne change jamais d'état :
	 * elle n'entre ni dans la population de la tâche ni dans sa notice, et la fille passe livrée.
	 */
	public function testASharedParentSaleIsLeftOutAndNotTraced(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$cDistribution, $eContract] = $this->deliveryScene();

		$eDistribution = $this->nth($cDistribution, 0);

		$this->createSales($this->producer($eContract), $cDistribution);

		[$eSaleShared, $eSaleChild] = $this->orderOnShop($eDistribution);

		$this->assertEquals(
			[\selling\Sale::SHARED, \selling\Sale::CONFIRMED, $this->amap, \selling\Sale::CONFIRMED, $this->structureFirst],
			[$eSaleShared['profile'], $eSaleShared['preparationStatus'], $eSaleShared['structure']['id'], $eSaleChild['preparationStatus'], $eSaleChild['structure']['id']],
			'la commande sur la boutique de l\'AMAP ne porte pas une vente mère confirmée chez l\'AMAP et une vente fille chez le producteur'
		);

		$mDistribution = new DistributionModel()->whereId($eDistribution);

		$sales = SaleLib::applyAmapDue(\selling\Sale::model(), $mDistribution, $this->dayAfter($eDistribution))
			->select('id')
			->whereId('IN', [$eSaleShared['id'], $eSaleChild['id']])
			->getCollection()
			->getIds();

		$this->assertEquals([$eSaleChild['id']], $sales, 'la population de la tâche ne porte pas la seule vente fille');

		$this->setClock($this->dayAfter($eDistribution).' 00:00:00');

		$this->assertNoError(fn() => $this->deliver(), 'la tâche trace la vente mère comme refusée par son état');

		$this->assertEquals(
			[\selling\Sale::CONFIRMED, \selling\Sale::DELIVERED],
			[$this->readSale($eSaleShared)['preparationStatus'], $this->readSale($eSaleChild)['preparationStatus']],
			'la vente mère change d\'état, ou la vente fille n\'est pas livrée'
		);

	}

	public function testACanceledDistributionIsNotDelivered(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$cDistribution, $eContract] = $this->deliveryScene();

		$eDistribution = $this->nth($cDistribution, 0);

		$this->createSales($this->producer($eContract), $cDistribution);

		$eSale = $this->saleOf($eDistribution, 'Agathe');

		// Écrite en direct et non par `DistributionLib::updateStatusCollection()`, qui annulerait aussi
		// les ventes de la date : le test veut une vente encore confirmée sur une distribution annulée,
		// pour éprouver la borne de la tâche et non celle de l'annulation.
		Distribution::model()->update($eDistribution, ['status' => Distribution::CANCELED]);

		$this->setClock($this->dayAfter($eDistribution).' 01:30:00');
		$this->deliver();

		$this->assertEquals(\selling\Sale::CONFIRMED, $this->readSale($eSale)['preparationStatus'], 'la vente d\'une distribution annulée est livrée');

	}

	public function testASaleOutsideTheAmapOnTheSameNumberStaysConfirmed(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eShopDateReserved = $this->reserveShopDate();

		[$cDistribution, $eContract] = $this->deliveryScene();

		$eDistribution = $this->nth($cDistribution, 0);

		$this->createSales($this->producer($eContract), $cDistribution);

		$eSale = $this->saleOf($this->nth($cDistribution, 1), 'Agathe');

		$eShopDateOther = $this->shopDateNumbered($eDistribution['id'], $this->nth($cDistribution, 1), $eShopDateReserved);

		if($this->assertDecorPresent(
			Distribution::model()->whereShopDate($eShopDateOther)->exists() === FALSE,
			'une date de boutique hors AMAP qui porte le numéro #'.$eDistribution['id'].' de la distribution'
		) === FALSE) {
			return;
		}

		// Écrite en direct : aucun geste ne déplace une vente d'une date de boutique à une autre, et le
		// test veut une vente confirmée sur une date hors AMAP dont le numéro coïncide avec celui d'une
		// distribution passée.
		\selling\Sale::model()->update($eSale, ['shopDate' => $eShopDateOther]);

		$this->setClock(new \DateTimeImmutable(max($eShopDateOther['deliveryDate'], $this->getDeliveryDate($eDistribution)))->modify('+1 day')->format('Y-m-d').' 01:30:00');

		$this->assertTrue($this->readSale($eSale)->acceptStatusDelivered(), 'la vente déplacée refuserait la livraison pour une autre raison que sa date');

		$this->deliver();

		$this->assertEquals(\selling\Sale::CONFIRMED, $this->readSale($eSale)['preparationStatus'], 'une vente hors AMAP est livrée parce que sa date porte le numéro d\'une distribution');

	}

	private function deliveryScene(bool $second = FALSE): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->legalize($this->structureFirst);

		foreach(['Agathe', 'Basile'] as $firstName) {
			$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, $firstName), $eProduct, $ePoint, $cDistribution);
		}

		if($second === FALSE) {
			return [$cDistribution, $eContract];
		}

		$this->connect(self::USER);

		$eStructureSecond = $this->getStructure($this->structureSecond);
		$eProducerSecond = $this->link($this->structureSecond);

		$distributions = [];

		foreach($cDistribution as $eDistribution) {
			$distributions[] = $eDistribution;
		}

		$this->hold($eProducerSecond, $cDistribution, ...$distributions);

		$eContractSecond = $this->contract(
			$eProducerSecond,
			$this->getDeliveryDate($this->nth($cDistribution, 0)),
			$this->getDeliveryDate($this->nth($cDistribution, $cDistribution->count() - 1))
		);

		$eCatalog = $this->ownCatalog($this->shop($eStructureAmap), $eStructureSecond);
		$eProductSecond = $this->product(4.5, $eStructureSecond);

		$this->offer($eCatalog, $eProductSecond, $eStructureSecond);
		$this->line($eContractSecond, $eProductSecond, $eCatalog);
		$this->open($eContractSecond);

		$this->connect($this->userProducer);

		$this->engage($eStructureAmap, $eContractSecond, $this->customer($eStructureAmap, 'Chloé'), $eProductSecond, $ePoint, $cDistribution);

		return [$cDistribution, $eContract, $eContractSecond];

	}

	/**
	 * Les informations légales d'une structure productrice du décor, qui se déclare juridique sans les
	 * avoir données.
	 *
	 * Écrites en direct et non par `build()` : la fiche légale n'est pas ce que ce test éprouve, il veut
	 * seulement les trois colonnes que lit `isLegalInfo()`, que la transaction de la méthode défait.
	 */
	private function legalize(int $structure): void {

		\structure\Structure::model()->update($this->getStructure($structure), [
			'legalName' => 'zzTest '.$structure,
			'legalCity' => 'Auch',
			'siret' => '00000000000000'
		]);

	}

	/**
	 * Une date de boutique sans distribution, posée avant la scène. Sur une base où les dates de boutique et les
	 * distributions avancent du même pas, comme une installation neuve où chaque date naît avec sa distribution,
	 * le numéro de chaque distribution est déjà celui de sa propre date : réservé avant la scène, ce numéro est
	 * celui de la première distribution, et sa date à lui reste hors AMAP.
	 *
	 * Écrite en direct pour la même raison que la copie de `shopDateNumbered()`, qui lui donne ensuite ses valeurs.
	 */
	private function reserveShopDate(): \shop\Date {

		$eStructureAmap = $this->getStructure($this->amap);
		$eShop = $this->shop($eStructureAmap);

		$eShopDate = new \shop\Date([
			'shop' => $eShop,
			'type' => $eShop['type'],
			'structure' => $eStructureAmap
		]);

		\shop\Date::model()->insert($eShopDate);

		return $eShopDate;

	}

	/**
	 * La date de boutique qui porte ce numéro, ou, quand la dev n'en a pas, la copie sous ce numéro de
	 * la date de `$eDistributionModel`, qu'aucune distribution ne porte alors. La date réservée avant la
	 * scène (`reserveShopDate()`), quand elle porte ce numéro, reçoit les valeurs de cette date.
	 *
	 * La copie s'écrit en direct et non par `shop\DateLib::create()`, qui ne laisse pas choisir le
	 * numéro : c'est lui que le test éprouve. Elle vit dans la transaction de la méthode.
	 */
	private function shopDateNumbered(int $id, Distribution $eDistributionModel, \shop\Date $eShopDateReserved): \shop\Date {

		if($eShopDateReserved['id'] === $id) {

			$eShopDate = \shop\Date::model()
				->select(\shop\Date::model()->getProperties())
				->whereId($eDistributionModel['shopDate'])
				->get();

			$values = array_diff_key($eShopDate->getArrayCopy(), ['id' => TRUE, 'createdAt' => TRUE]);

			\shop\Date::model()->update($eShopDateReserved, $values);

			$eShopDate['id'] = $id;

			return $eShopDate;

		}

		$eShopDate = \shop\Date::model()
			->select(\shop\Date::model()->getProperties())
			->whereId($id)
			->get();

		if($eShopDate->notEmpty()) {
			return $eShopDate;
		}

		$eShopDate = \shop\Date::model()
			->select(\shop\Date::model()->getProperties())
			->whereId($eDistributionModel['shopDate'])
			->get();

		$eShopDate['id'] = $id;

		\shop\Date::model()->insert($eShopDate);

		return $eShopDate;

	}

	/** Les ventes des deux premières dates, créées par le geste du producteur. */
	private function createSales(Producer $eProducer, \Collection $cDistribution): void {

		foreach([$this->nth($cDistribution, 0), $this->nth($cDistribution, 1)] as $eDistribution) {
			SaleLib::createByDistribution($eProducer, DistributionLib::getById($eDistribution['id']));
		}

	}

	/**
	 * Une commande passée comme un client la passe sur la boutique collective de l'AMAP, du panier validé à
	 * `shop\SaleLib::createForShop()`, d'un produit du producteur sur la date de la distribution : la vente mère
	 * chez l'AMAP, et la vente fille chez le producteur.
	 */
	private function orderOnShop(Distribution $eDistribution): array {

		$eStructureAmap = \structure\StructureLib::getById($this->amap);
		$eStructureFirst = \structure\StructureLib::getById($this->structureFirst);

		$eShop = $this->shop($eStructureAmap);
		$eShop = \shop\ShopLib::getById($eShop['id']);
		$eShop['structure'] = $eStructureAmap;
		$eShop['cShare'] = \shop\ShareLib::getByShop($eShop);
		$eShop['cStructure'] = new \Collection([
			$eStructureAmap['id'] => $eStructureAmap,
			$eStructureFirst['id'] => $eStructureFirst
		]);

		$eDate = \shop\DateLib::getById($eDistribution['shopDate']['id']);

		$eProduct = $this->product(6.0);
		$eOffer = $this->offer($this->ownCatalog($eShop), $eProduct);
		$eOffer['product'] = $eProduct;

		$eSaleCreate = new \selling\Sale([
			'shop' => $eShop,
			'shopDate' => $eDate,
			'shopShared' => $eShop['shared'],
			'shopPoint' => new \shop\Point(),
			'type' => $eDate['type'],
			'basket' => [$eProduct['id'] => ['offer' => $eOffer, 'number' => 1.0]]
		]);
		$eSaleCreate['taxes'] = $eSaleCreate->getTaxesFromType();

		\shop\SaleLib::createForShop($eSaleCreate, $this->getUser($this->userEmployee), []);

		$eSaleChild = \selling\Sale::model()
			->select(\selling\Sale::getSelection())
			->join(\selling\Item::model(), 'm1.id = m2.sale')
			->where('m2.product', $eProduct['id'])
			->get();

		return [$this->readSale($eSaleChild['sharedParent']), $eSaleChild];

	}

	/** La tâche, bornée à l'AMAP du décor : sur tout le parc, elle livrerait aussi les ventes de la dev. */
	private function deliver(): void {
		SaleLib::deliverDueByAmap($this->getStructure($this->amap));
	}

	private function assertNoError(\Closure $callback, string $message): void {

		$errors = [];

		set_error_handler(function(int $code, string $error) use (&$errors) {
			$errors[] = $error;
			return TRUE;
		});

		try {
			$callback();
		} finally {
			restore_error_handler();
		}

		$this->assertEquals([], $errors, $message);

	}

	private function dayAfter(Distribution $eDistribution): string {
		return new \DateTimeImmutable($this->getDeliveryDate($eDistribution))->modify('+1 day')->format('Y-m-d');
	}

	/** La vente de l'adhérent de ce prénom sur cette date, quel que soit le producteur qui la porte. */
	private function saleOf(Distribution $eDistribution, string $firstName): \selling\Sale {

		return \selling\Sale::model()
			->select(\selling\Sale::getSelection())
			->join(\selling\Customer::model(), 'm1.customer = m2.id')
			->where('m1.shopDate', $eDistribution['shopDate']['id'])
			->where('m2.firstName', $firstName)
			->get();

	}

	private function readSale(\selling\Sale $eSale): \selling\Sale {

		return \selling\Sale::model()
			->select(\selling\Sale::getSelection())
			->whereId($eSale)
			->get();

	}

	private function credit(\selling\Customer $eCustomer, float $amount): void {

		$eCustomer = \selling\CustomerLib::getById($eCustomer['id']);

		// Sans `build()`, qui vérifierait le montant et le libellé du formulaire de crédit : le crédit
		// n'est pas ce que ce test éprouve, il veut seulement une cagnotte qui couvre la vente.
		\payment\WalletLib::create(new \payment\Wallet([
			'customer' => $eCustomer,
			'structure' => $eCustomer['structure'],
			'source' => \payment\Wallet::IN_MANUAL,
			'amount' => round($amount, 2),
			'description' => 'zzTest livraison',
			'createdAt' => \Clock::datetime()
		]));

	}

	private function balance(\selling\Customer $eCustomer): float {

		$wallet = \selling\Customer::model()
			->select('wallet')
			->whereId($eCustomer)
			->get()['wallet'];

		return round($wallet ?? 0.0, 2);

	}

	/** Les débits d'une vente sur la cagnotte : les lignes `out-sale` négatives. */
	private function countDebits(\selling\Customer $eCustomer): int {

		return \payment\Wallet::model()
			->whereCustomer($eCustomer)
			->whereSource(\payment\Wallet::OUT_SALE)
			->whereAmount('<', 0)
			->count();

	}

	private function countHistory(\selling\Sale $eSale): int {

		return \selling\History::model()
			->whereSale($eSale)
			->count();

	}

}
?>
