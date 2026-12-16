<?php
namespace amap;

/**
 * Ce qui change le calendrier d'une souscription (`SubscriptionPaymentLib::getSchedule()`) repose ses
 * échéances, et rien d'autre :
 * 1. le contrat qui passe de l'échéancier à la facture retire les échéances à venir, et celui qui y
 *    revient les remet : sur facture, la pose n'écrit aucune échéance ;
 * 2. une dérogation de la souscription fait de même, sur elle seule, et la garde quand les dates du
 *    contrat changent ;
 * 3. la fin du contrat qui bouge ne repose rien : elle ne fait plus le calendrier ;
 * 4. des dates servies qui bougent après la pose, reportées ou retirées, ne reposent rien ;
 * 5. une échéance passée et non réglée reste à sa date et à son montant quand une repose a lieu
 *    (arbitrage du 19/10), sauf à dépasser le dû, où les échéances passées y sont ramenées
 *    en partant de la plus récente.
 *
 * Décor : `SubscriptionFixtureTest`, huit distributions à 3,50 €, des échéances le jour de la 3e et
 * de la 6e, la fin du contrat le jour de la 8e.
 *
 * Lancement : dev/test package=amap file=SubscriptionPaymentScheduleChange
 */
class SubscriptionPaymentScheduleChangeTest extends SubscriptionFixtureTest {

	public function testAModeOutOfTheScheduleTakesThePaymentsAwayAndBack(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription, $dueDates] = $this->scheduleScene('Bruno');

		$this->assertEquals($dueDates, $this->dueDates($eSubscription), 'témoin : la souscription n\'a pas les échéances du contrat');

		$this->updateContract($eContract, ['paymentMode' => Contract::INVOICE, 'invoicing' => Contract::MONTHLY]);

		$this->assertEquals([], $this->dueDates($eSubscription), 'un contrat passé sur facture garde des échéances');

		$this->updateContract($eContract, ['paymentMode' => Contract::SCHEDULE]);

		$this->assertEquals($dueDates, $this->dueDates($eSubscription), 'un contrat revenu à l\'échéancier ne remet pas ses échéances');

	}

	public function testADerogationChangesItsOwnSchedule(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription, $dueDates, , $cDistribution] = $this->scheduleScene('Céline');

		$this->derogate($eSubscription, Contract::INVOICE, Contract::MONTHLY);

		$this->assertEquals([], $this->dueDates($eSubscription), 'une dérogation sur facture garde des échéances');

		// Des dates du contrat qui changent ne reposent pas une souscription que sa dérogation tient sur facture.
		$dueDatesNew = [$this->getDeliveryDate($this->nth($cDistribution, 3)), $this->getDeliveryDate($this->nth($cDistribution, 6))];

		$this->updateContract($eContract, ['paymentDates' => $dueDatesNew]);

		$this->assertEquals([], $this->dueDates($eSubscription), 'des dates du contrat qui changent posent des échéances sur une dérogation sur facture');

		$this->derogate($eSubscription, NULL, NULL);

		$this->assertEquals($dueDatesNew, $this->dueDates($eSubscription), 'une dérogation retirée ne pose pas les échéances du contrat');

	}

	public function testTheEndOfTheContractKeepsThePayments(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription, $dueDates, $endAt] = $this->scheduleScene('Agathe');

		$unpaid = $this->pastUnpaid($eSubscription, $dueDates[0]);
		$ids = SubscriptionPaymentLib::getBySubscription($eSubscription)->getIds();

		$this->updateContract($eContract, ['endAt' => new \DateTimeImmutable($endAt)->modify('+3 days')->format('Y-m-d')]);

		$this->assertEquals($ids, SubscriptionPaymentLib::getBySubscription($eSubscription)->getIds(), 'une fin qui bouge repose les échéances');
		$this->assertEquals($unpaid, $this->payment($eSubscription, $dueDates[0]), 'une fin qui bouge déplace une échéance passée et non réglée, ou change son montant');

	}

	public function testAServedDateMovedKeepsThePayments(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSubscription, $dueDates, , $cDistribution] = $this->scheduleScene('Denis');

		$unpaid = $this->pastUnpaid($eSubscription, $dueDates[0]);
		$ids = SubscriptionPaymentLib::getBySubscription($eSubscription)->getIds();

		// Le panier de la 4e reporté à la 8e, après la dernière échéance, puis la 7e retirée.
		$this->moveServed($eSubscription, $this->nth($cDistribution, 3), $this->nth($cDistribution, 7));
		$this->moveServed($eSubscription, $this->nth($cDistribution, 6), new Distribution());

		$this->assertEquals($ids, SubscriptionPaymentLib::getBySubscription($eSubscription)->getIds(), 'des dates servies qui bougent reposent les échéances');
		$this->assertEquals($unpaid, $this->payment($eSubscription, $dueDates[0]), 'des dates servies qui bougent déplacent une échéance passée et non réglée, ou changent son montant');

	}

	public function testACancellationBringsThePastPaymentsBackToTheDue(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSubscription, $dueDates, $cDistribution] = $this->earlyDatesScene('Karim');

		[$idFirst, $amountFirst] = $this->pastUnpaid($eSubscription, $dueDates[0]);
		[$idSecond] = $this->pastUnpaid($eSubscription, $dueDates[1]);

		SubscriptionLib::cancel(SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection()), [
			'endAt' => $this->getDeliveryDate($this->nth($cDistribution, 2)),
			'canceledReason' => 'zzTest échéances passées',
			'canceledBy' => Subscription::PRODUCER
		]);

		$this->assertEquals(
			[$dueDates[0] => [$idFirst, $amountFirst], $dueDates[1] => [$idSecond, round(3 * 3.5 - $amountFirst, 2)]],
			[$dueDates[0] => $this->payment($eSubscription, $dueDates[0]), $dueDates[1] => $this->payment($eSubscription, $dueDates[1])],
			'une résiliation laisse des échéances passées au-dessus du dû, ou ne les ramène pas en partant de la plus récente'
		);

	}

	public function testADueBelowThePastPaymentsEmptiesTheLatestFirst(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSubscription, $dueDates, $cDistribution] = $this->earlyDatesScene('Mathis');

		[$idFirst] = $this->pastUnpaid($eSubscription, $dueDates[0]);
		[$idSecond] = $this->pastUnpaid($eSubscription, $dueDates[1]);

		$this->deduct($eSubscription, $cDistribution, 2);

		$this->assertEquals(
			[[$idFirst, 2 * 3.5], [$idSecond, 0.0]],
			[$this->payment($eSubscription, $dueDates[0]), $this->payment($eSubscription, $dueDates[1])],
			'un dû sous la plus ancienne échéance passée ne vide pas d\'abord la plus récente'
		);

	}

	public function testAPaidPaymentAboveTheDueEmptiesThePastUnpaidPayment(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSubscription, $dueDates, $cDistribution] = $this->earlyDatesScene('Nadia');

		$this->pastUnpaid($eSubscription, $dueDates[0]);
		[$idSecond] = $this->pastUnpaid($eSubscription, $dueDates[1]);

		SubscriptionPaymentLib::pay(SubscriptionPaymentLib::getBySubscription($eSubscription)->find(fn(SubscriptionPayment $eSubscriptionPayment) => $eSubscriptionPayment['dueAt'] === $dueDates[0])->first(), $this->methodCash());

		$this->deduct($eSubscription, $cDistribution, 2);

		$this->assertEquals([$idSecond, 0.0], $this->payment($eSubscription, $dueDates[1]), 'un réglé au-dessus du dû laisse un montant à l\'échéance passée et non réglée');

	}

	public function testAPaymentDateAddedOnTheScreenKeepsThePastAmounts(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription, $dueDates, $cDistribution] = $this->earlyDatesScene('Louise');

		$first = $this->pastUnpaid($eSubscription, $dueDates[0]);
		$second = $this->pastUnpaid($eSubscription, $dueDates[1]);

		$dueAdded = $this->getDeliveryDate($this->nth($cDistribution, 4));

		// Le panneau Règlement de la fiche du contrat, posté comme le navigateur le poste. Une date ajoutée
		// repartage le montant à parts égales sans changer le dû, donc les passées bougeraient sans le gel.
		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/contract:doUpdateRule', [
				'id' => $eContract['id'],
				'rule' => ContractLib::RULE_PAYMENT,
				'paymentMode' => Contract::SCHEDULE,
				'invoicing' => Contract::MONTHLY,
				'paymentDates' => [$dueDates[0], $dueDates[1], $dueAdded, $dueDates[2]],
				'paymentMethods' => [\payment\MethodLib::getByFqn($eContract['producer']['producer'], \payment\MethodLib::CASH)['id']],
				'paymentIban' => '',
				'paymentTransferLabel' => '',
				'paymentCheckOrder' => ''
			]),
			'témoin : la route du panneau Règlement refuse les échéances postées'
		);

		$this->assertEquals([$dueDates[0], $dueDates[1], $dueAdded, $dueDates[2]], $this->dueDates($eSubscription), 'l\'échéance ajoutée sur l\'écran n\'est pas posée');
		$this->assertEquals(
			[$first, $second],
			[$this->payment($eSubscription, $dueDates[0]), $this->payment($eSubscription, $dueDates[1])],
			'une échéance ajoutée sur l\'écran change le montant des échéances passées et non réglées'
		);

	}

	public function testARoundTripOfThePaymentModeKeepsThePastUnpaidPayment(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSubscription, $dueDates] = $this->scheduleScene('Inès');

		$unpaid = $this->pastUnpaid($eSubscription, $dueDates[0]);

		// Sur facture, l'échéance à venir sort et la passée reste ; revenue à l'échéancier, la
		// souscription reçoit de nouveau la suivante.
		$this->derogate($eSubscription, Contract::INVOICE, Contract::MONTHLY);
		$this->derogate($eSubscription, NULL, NULL);

		$this->assertEquals($dueDates, $this->dueDates($eSubscription), 'témoin : l\'aller-retour de règlement ne rend pas les échéances du contrat');
		$this->assertEquals($unpaid, $this->payment($eSubscription, $dueDates[0]), 'un aller-retour de règlement déplace une échéance passée et non réglée');

	}

	/**
	 * Une souscription réglée par l'échéancier, sur des échéances le jour de la 3e et de la 6e
	 * distribution.
	 *
	 * @return array{Contract, Subscription, string[], string, \Collection} le contrat, la souscription, les échéances du contrat, le jour de la 8e distribution et les distributions
	 */
	private function scheduleScene(string $firstName): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$dueDates = [$this->getDeliveryDate($this->nth($cDistribution, 2)), $this->getDeliveryDate($this->nth($cDistribution, 5))];
		$endAt = $this->getDeliveryDate($this->nth($cDistribution, 7));

		$this->tune($eContract, ['paymentMode' => Contract::SCHEDULE, 'paymentDates' => $dueDates]);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, $firstName), $eProduct, $ePoint, $cDistribution);

		return [$eContract, $eSubscription, $dueDates, $endAt, $cDistribution];

	}

	/**
	 * Une souscription réglée par l'échéancier, à parts égales, sur des échéances le jour de
	 * la 1re, de la 2e et de la 7e distribution : les deux premières portent un montant dès qu'elles
	 * passent, sans dépendre de ce qui est servi avant elles.
	 *
	 * @return array{Contract, Subscription, string[], \Collection} le contrat, la souscription, ses échéances et les distributions
	 */
	private function earlyDatesScene(string $firstName): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$dueDates = [$this->getDeliveryDate($this->nth($cDistribution, 0)), $this->getDeliveryDate($this->nth($cDistribution, 1)), $this->getDeliveryDate($this->nth($cDistribution, 6))];

		$this->tune($eContract, ['paymentMode' => Contract::SCHEDULE, 'paymentDates' => $dueDates]);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, $firstName), $eProduct, $ePoint, $cDistribution);

		return [$eContract, $eSubscription, $dueDates, $cDistribution];

	}

	/**
	 * Sans `build()`, qui jugerait la fin, le mode et les dates comme l'onglet Paramètres : le cas
	 * éprouvé est ce que `ContractLib::update()` fait des échéances une fois ces valeurs admises.
	 */
	private function updateContract(Contract $eContract, array $values): void {

		$eContract = ContractLib::getById($eContract['id'], Contract::getSelection());

		foreach($values as $property => $value) {
			$eContract[$property] = $value;
		}

		ContractLib::update($eContract, array_keys($values));

	}

	/**
	 * Sans `build()`, qui ne vérifierait que l'appartenance au mode : le décor veut une dérogation
	 * posée après la signature, que le formulaire refuse.
	 */
	private function derogate(Subscription $eSubscription, ?string $paymentMode, ?string $invoicing): void {

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());
		$eSubscriptionRead['paymentMode'] = $paymentMode;
		$eSubscriptionRead['invoicing'] = $invoicing;

		SubscriptionLib::update($eSubscriptionRead, ['paymentMode', 'invoicing']);

	}

	/**
	 * Les dates de la souscription à partir de la `$from`-ième distribution déduites, comme une
	 * annulation de distribution qui les retire, puis le recalcul. Sans
	 * `DistributionLib::cancelCollection()`, qui passerait par les ventes et prévient les adhérents :
	 * le cas éprouvé est ce que le recalcul fait des échéances quand le dû baisse.
	 */
	private function deduct(Subscription $eSubscription, \Collection $cDistribution, int $from): void {

		$cSubscriptionDistribution = SubscriptionDistribution::model()
			->select(SubscriptionDistribution::getSelection())
			->whereSubscription($eSubscription)
			->whereDistribution('IN', array_slice($cDistribution->getIds(), $from))
			->getCollection();

		foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {
			$eSubscriptionDistribution['status'] = SubscriptionDistribution::DEDUCTED;
			SubscriptionDistributionLib::update($eSubscriptionDistribution, ['status']);
		}

		SubscriptionPaymentLib::recalculateBySubscriptions(new \Collection([$eSubscription]));

	}

	/**
	 * La date de la souscription posée absente, reportée sur `$eDistributionHost` ou sans report, puis
	 * le recalcul qui suit chaque geste sur ses dates. Sans `SubscriptionDistributionLib::absent()`, qui
	 * déplacerait aussi le panier entre les ventes et compterait les absences permises : le cas éprouvé
	 * est ce que le recalcul fait des échéances quand les dates servies bougent.
	 */
	private function moveServed(Subscription $eSubscription, Distribution $eDistribution, Distribution $eDistributionHost): void {

		$eSubscriptionDistribution = SubscriptionDistribution::model()
			->select(SubscriptionDistribution::getSelection())
			->whereSubscription($eSubscription)
			->whereDistribution($eDistribution)
			->get();

		$eSubscriptionDistribution['status'] = SubscriptionDistribution::ABSENT;
		$eSubscriptionDistribution['postponedTo'] = $eDistributionHost;

		SubscriptionDistributionLib::update($eSubscriptionDistribution, ['status', 'postponedTo']);

		SubscriptionPaymentLib::recalculateBySubscriptions(new \Collection([$eSubscription]));

	}

	/**
	 * Le lendemain de l'échéance `$dueAt`, qui n'est pas réglée : rend son identifiant et son montant.
	 */
	private function pastUnpaid(Subscription $eSubscription, string $dueAt): array {

		$this->setClock(new \DateTimeImmutable($dueAt)->modify('+1 day')->format('Y-m-d').' 12:00:00');

		$payment = $this->payment($eSubscription, $dueAt);

		$this->assertTrue($payment !== NULL, 'témoin : la souscription n\'a pas d\'échéance au '.$dueAt);

		return $payment;

	}

	/**
	 * L'échéance non réglée de cette date, par son identifiant et son montant, `NULL` sans elle.
	 */
	private function payment(Subscription $eSubscription, string $dueAt): ?array {

		$eSubscriptionPayment = SubscriptionPaymentLib::getBySubscription($eSubscription)->find(fn(SubscriptionPayment $eSubscriptionPayment) => ($eSubscriptionPayment['dueAt'] === $dueAt and $eSubscriptionPayment['paidAt'] === NULL))->first();

		return ($eSubscriptionPayment === NULL) ? NULL : [$eSubscriptionPayment['id'], $eSubscriptionPayment['amount']];

	}

	private function dueDates(Subscription $eSubscription): array {
		return array_values(SubscriptionPaymentLib::getBySubscription($eSubscription)->getColumn('dueAt'));
	}

}
?>
