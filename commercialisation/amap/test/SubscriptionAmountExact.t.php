<?php
namespace amap;

/**
 * G10-15c : un montant affiché est celui qui est facturé, et les deux viennent d'un seul calcul
 * juste, en entiers aux échelles du schéma (`SubscriptionLib::getAmountDistribution()`,
 * `getAmountByDistributions()`, `getAmountSum()`).
 *
 * Trois distributions à 3,335 € réglées sur facture valent 10,005 €, donc 10,01 €. En flottants,
 * le produit valait 10,004999… et s'arrondissait à 10,00 € sur la fiche comme dans les échéances.
 *
 * Ce qui s'y prouve :
 * 1. la fiche, le document d'engagement, les conditions du contrat et la carte d'annulation disent
 *    10,01 € ; un report de changement de formule se somme exactement ;
 * 2. ce que deux dates annulées retirent d'une commande par date est l'écart de deux montants
 *    arrondis, et non chaque date arrondie à part ;
 * 3. le total des cagnottes se prépare dans le Lib, l'UI le reçoit ;
 * 4. l'annonce d'un changement de formule chiffre la nouvelle au prix exact, comme sa signature ;
 * 5. le bilan d'une période, celui du producteur et l'export des adhérents somment ce qui est facturé.
 *
 * Lancement : dev/test package=amap file=SubscriptionAmountExact
 */
class SubscriptionAmountExactTest extends SubscriptionFixtureTest {

	const PRICE = 3.335;

	public function testThreeDistributionsAt3335AreTenOneOnScreenAndOnInvoice(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3, self::PRICE);

		// Sur facture, où le prix de la saison n'est arrondi qu'une fois
		// (`SubscriptionPaymentLib::getAmountDistributionPaid()`) : la saison vaut 10,01 €, le centime
		// que le produit en flottants perdait. Réglée date par date, elle sommerait trois fois 3,34 €.
		$this->tune($eContract, ['paymentMode' => Contract::INVOICE, 'invoicing' => Contract::MONTHLY]);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProduct, $ePoint, $cDistribution);

		$this->assertEquals(self::PRICE, SubscriptionLib::getById($eSubscription['id'], ['unitPrice'])['unitPrice'], 'témoin : le prix figé n\'est pas 3,335 €, ce test ne prouve donc rien');

		$record = $this->subscriptionRecord(SubscriptionLib::getById($eSubscription['id']), TRUE);

		$this->assertTrue(str_contains($record, \util\TextUi::money(10.01)), 'la fiche ne dit pas 10,01 € pour trois distributions à 3,335 €');
		$this->assertFalse(str_contains($record, \util\TextUi::money(10.0)), 'la fiche dit 10,00 €');
		$this->assertTrue(str_contains($this->engagement($eSubscription), \util\TextUi::money(10.01)), 'le document d\'engagement ne dit pas 10,01 €');

		$eContractRead = ContractLib::getById($eContract['id']);
		$eContractRead['cDistribution'] = ContractLib::getDistributionsByContract($eContractRead);
		$eContractRead['cContractProduct'] = ContractProductLib::getByContract($eContractRead);
		ContractProductLib::applyPrices($eContractRead['cContractProduct']);
		ContractProductLib::fillAmounts($eContractRead);

		$this->assertEquals(10.01, $eContractRead['cContractProduct']->first()['amountByPeriodShown'], 'les conditions du contrat ne disent pas 10,01 € pour la saison');

		$cDistributionCanceled = Distribution::model()
			->select(['id', 'shopDate' => ['deliveryDate']])
			->whereId($this->nth($cDistribution, 2))
			->getCollection(NULL, NULL, 'id');

		$deducted = [];

		foreach(SubscriptionDistributionLib::prepareDeductedByDistributions($cDistributionCanceled) as $eSubscriptionDistribution) {
			if($eSubscriptionDistribution['subscription']->is($eSubscription)) {
				$deducted[] = $eSubscriptionDistribution['amountDeducted'];
			}
		}

		$this->assertEquals([3.34], $deducted, 'l\'annulation d\'une date ne retire pas ce que la saison perd, de 10,01 € à 6,67 €');

	}

	/**
	 * Une souscription née d'un changement de formule règle son montant et le report de l'ancienne :
	 * 3 × 1,005 € plus 2,05 € reportés valent 5,065 €, donc 5,07 €. En flottants, 5,06.
	 */
	public function testACarriedAmountIsSummedExactly(): void {

		// L'échéance est à venir : c'est sur elle que le partage pose le montant et le report.
		$this->setClock('2026-10-30 10:00:00');

		$eSubscription = new Subscription([
			'amount' => SubscriptionLib::getAmountByDistributions(SubscriptionLib::getAmountDistribution(1.005, 1.0), 3),
			'paymentMode' => NULL,
			'invoicing' => NULL,
			'contract' => new Contract(['paymentDates' => [], 'paymentMode' => Contract::SALE, 'invoicing' => NULL, 'paymentMin' => NULL])
		]);

		$cSubscriptionPayment = new \Collection([
			1 => new SubscriptionPayment(['id' => 1, 'dueAt' => '2026-11-01', 'postponedFrom' => NULL, 'amountCalled' => NULL, 'paidAt' => NULL, 'checkReceivedAt' => NULL])
		]);

		SubscriptionPaymentLib::fillAmounts($eSubscription, $cSubscriptionPayment, 2.05);

		$this->assertEquals(5.07, $cSubscriptionPayment[1]['amount'], 'le report d\'un changement de formule ne se somme pas exactement');

	}

	/**
	 * Une commande par date de trois dates à 3,335 € vaut 10,01 €. Deux dates annulées ensemble lui
	 * retirent 3,34 € puis 3,33 €, et il reste 3,34 € dus : chaque date arrondie à part retirait deux
	 * fois 3,34 €, un centime de trop.
	 */
	public function testTwoCanceledDatesOfAnOrderDeductWhatTheOrderLoses(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3, self::PRICE);
		[, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		$number = [];

		foreach($cDistribution as $eDistribution) {
			$number[$eDistribution['id'].'_'.$eProduct['id']] = '1';
		}

		$eSubscription = $this->engageGrid($eStructureAmap, $eContract, $eCustomer, $ePoint, $number);

		$cDistributionCanceled = Distribution::model()
			->select(['id', 'shopDate' => ['deliveryDate']])
			->whereId('IN', [$this->nth($cDistribution, 1)['id'], $this->nth($cDistribution, 2)['id']])
			->getCollection(NULL, NULL, 'id');

		$deducted = [];

		foreach(SubscriptionDistributionLib::prepareDeductedByDistributions($cDistributionCanceled) as $eSubscriptionDistribution) {
			if($eSubscriptionDistribution['subscription']->is($eSubscription)) {
				$deducted[] = $eSubscriptionDistribution['amountDeducted'];
			}
		}

		sort($deducted);

		$this->assertEquals([3.33, 3.34], $deducted, 'les deux dates annulées ne retirent pas ce que la commande perd, de 10,01 € à 3,34 €');

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());

		$amounts = SubscriptionDistributionLib::prepareDeductedBySubscriptions(
			new \Collection([$eSubscriptionRead['id'] => $eSubscriptionRead]),
			new \Collection([$eSubscriptionRead['id'] => $cDistributionCanceled[$this->nth($cDistribution, 1)['id']]])
		)[$eSubscriptionRead['id']];

		$this->assertEquals(['deducted' => 6.67, 'due' => 3.34], $amounts, 'l\'arrêt d\'une commande par date ne dit pas ce qu\'elle doit encore');

	}

	/** Le total d'un groupe de l'onglet Règlements se lit tel que le Lib le pose. */
	public function testThePaymentTotalsArePreparedByTheLib(): void {

		$title = SubscriptionPaymentUi::getGroupTitle(['alert' => FALSE, 'lateDays' => 0, 'quiet' => FALSE, 'contract' => NULL, 'total' => 7.77], s("À créditer"));

		$this->assertTrue(str_contains($title, \util\TextUi::money(7.77)), 'le groupe ne dit pas le total que le Lib pose');

	}

	/**
	 * La saison annoncée par une demande de changement vers une formule à 3,335 € : les paniers d'avant
	 * au prix d'aujourd'hui, au centime comme l'ancienne souscription les reporte, puis ceux d'après
	 * au prix exact de la nouvelle. Arrondi au centime avant d'être multiplié, le prix annonçait
	 * 3,34 € par panier.
	 */
	public function testTheFormulaChangeSaysTheSeasonAtTheExactPrice(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(6, 12.5);

		// Sans `build()`, qui ne vérifierait ici que l'appartenance des valeurs à leur enum : le décor
		// veut un état du contrat, pas le formulaire des réglages. Réglée sur facture, la saison se
		// chiffre d'un bloc au prix exact ; réglée date par date, elle somme des dates arrondies
		// (G11-03b, `SubscriptionSeasonByDate`).
		$eContract['paymentMode'] = Contract::INVOICE;
		$eContract['invoicing'] = Contract::MONTHLY;
		ContractLib::update($eContract, ['paymentMode', 'invoicing']);

		$eProductOther = $this->formula($eContract, self::PRICE);

		$eCustomer = $this->customer($eStructureAmap, 'Agathe', $this->getUser($this->userEmployee));

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$this->connect($this->userEmployee);

		$eSubscriptionRequest = SubscriptionRequestLib::getNewChange(SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection()));

		if($this->assertDecorPresent($eSubscriptionRequest['eDistributionFirst']->notEmpty() and isset($eSubscriptionRequest['changes'][$eProductOther['id']]), 'une demande de changement ouverte vers la formule à 3,335 €') === FALSE) {
			return;
		}

		$dateFirst = $eSubscriptionRequest['eDistributionFirst']['shopDate']['deliveryDate'];

		$before = $cDistribution->find(fn(Distribution $eDistribution) => $this->getDeliveryDate($eDistribution) < $dateFirst)->count();
		$after = $cDistribution->count() - $before;

		$this->assertTrue($after >= 2, 'témoin : moins de deux paniers changent de formule, l\'arrondi du prix ne s\'y verrait pas');

		// En millièmes d'euro, pour que l'attendu ne passe pas par le calcul qu'il éprouve.
		$expected = round((12500 * $before + 3335 * $after) / 1000, 2);

		$this->assertEquals(3.34, $eSubscriptionRequest['changes'][$eProductOther['id']]['amountDistribution'], 'le prix de la nouvelle formule ne se dit pas au centime');
		$this->assertEquals($expected, $eSubscriptionRequest['changes'][$eProductOther['id']]['amountSeason'], 'la saison annoncée n\'est pas celle que la nouvelle souscription facturera');
		$this->assertEquals(round(12.5 * $cDistribution->count(), 2), $eSubscriptionRequest['amountSeasonCurrent'], 'la saison d\'aujourd\'hui n\'est pas celle de la fiche');

	}

	/**
	 * Le bilan d'une période, celui du producteur et l'export des adhérents comptent chaque souscription
	 * au centime de ses échéances : 10,005 € y valent les 10,01 € facturés. Sommés en flottants avec le
	 * montant brut, ils perdaient le demi-centime (13,34 € engagés pour 13,35 € facturés), et Ada signe
	 * les 10,01 € qu'elle règle.
	 *
	 * Le bilan d'une période range les souscriptions par nom : Ada, à 10,005 €, se lit avant Zoé, à
	 * 3,335 €, seul ordre où l'ancien arrondi à chaque pas perdait le demi-centime.
	 *
	 * Réglées sur facture, les deux saisons se chiffrent d'un bloc au prix exact.
	 */
	public function testTheBalancesAndTheExportSumWhatIsBilled(): void {
		$this->assertBalances(Contract::INVOICE, 13.35, 10.01);
	}

	/**
	 * Réglées à la distribution, chaque date vaut 3,34 € (G11-03b, `SubscriptionSeasonByDate`). Ada
	 * doit et signe 3 × 3,34 € = 10,02 €, et Zoé 3,34 €.
	 */
	public function testTheBalancesAndTheExportSumTheDatesPaidAtTheDistribution(): void {
		$this->assertBalances(Contract::SALE, 13.36, 10.02);
	}

	private function assertBalances(string $paymentMode, float $engaged, float $signed): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$values = match($paymentMode) {
			Contract::SALE => ['paymentMode' => Contract::SALE],
			Contract::INVOICE => ['paymentMode' => Contract::INVOICE, 'invoicing' => Contract::MONTHLY]
		};

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3, self::PRICE);

		$this->tune($eContract, $values);

		$eCustomerAda = $this->customer($eStructureAmap, 'Ada');

		$eSubscriptionAda = $this->engage($eStructureAmap, $eContract, $eCustomerAda, $eProduct, $ePoint, $cDistribution);
		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Zoé'), $eProduct, $ePoint, $cDistribution, [$this->nth($cDistribution, 0)['id']]);

		[$eContractOther, $eProductOther] = $this->contractAt($eStructureAmap, $eContract, self::PRICE);

		$this->tune($eContractOther, $values);

		$this->engage($eStructureAmap, $eContractOther, $eCustomerAda, $eProductOther, $ePoint, $cDistribution, [$this->nth($cDistribution, 0)['id']]);

		$this->assertEquals(self::PRICE, SubscriptionLib::getById($eSubscriptionAda['id'], ['unitPrice'])['unitPrice'], 'témoin : le prix figé n\'est pas 3,335 €, ce test ne prouve donc rien');

		$cContractPeriod = BalanceLib::getByPeriod($eStructureAmap, $this->getDeliveryDate($this->nth($cDistribution, 0)), $this->getDeliveryDate($this->nth($cDistribution, $cDistribution->count() - 1)));

		$this->assertEquals($engaged, $cContractPeriod[$eContract['id']]['engaged'], 'en '.$paymentMode.', le bilan d\'une période n\'engage pas ce que les deux souscriptions doivent');

		$balanceProducer = BalanceLib::getByContract(ContractLib::getById($eContract['id'], Contract::getSelection()), wallets: FALSE);

		$this->assertEquals($signed, $balanceProducer['cSubscription'][$eSubscriptionAda['id']]['signed'], 'en '.$paymentMode.', le bilan du producteur ne dit pas ce qu\'Ada doit');

		// Sans adhésion, l'export compte les souscriptions qui courent aujourd'hui.
		$this->setClock($this->getDeliveryDate($this->nth($cDistribution, 0)).' 10:00:00');

		$cCustomer = CsvLib::getExportBalance($eStructureAmap, FALSE);

		$this->assertEquals($engaged, $cCustomer[$eCustomerAda['id']]['contractsAmount'], 'en '.$paymentMode.', l\'export ne dit pas ce qu\'Ada doit sur ses deux contrats');

	}

	/**
	 * Un second contrat du même producteur sur la même période, avec sa formule à ce prix, comme
	 * `BalanceFixtureTest::secondContract()` le pose à 12,50 €.
	 */
	private function contractAt(\structure\Structure $eStructureAmap, Contract $eContract, float $price): array {

		$eContractOther = $this->contract($this->producer($eContract), $eContract['startAt'], $eContract['endAt']);

		$eCatalog = $this->ownCatalog($this->shop($eStructureAmap));
		$eProductOther = $this->product($price);

		$this->offer($eCatalog, $eProductOther);
		$this->line($eContractOther, $eProductOther, $eCatalog);

		$this->open($eContractOther);

		return [ContractLib::getById($eContractOther['id'], Contract::getSelection()), $eProductOther];

	}

}
?>
