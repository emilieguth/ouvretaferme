<?php
namespace amap;

/**
 * L'échéancier passe par la cagnotte de la fiche : chaque échéance que le producteur note réglée la
 * crédite du même montant, au moyen qu'il a reçu, et chaque livraison d'une souscription de
 * l'échéancier s'en débite, dans la limite de ce que ses échéances notées ont versé (l'enveloppe,
 * `WalletLib::getEnvelopesByCustomers()`). Le reste du solde est libre, et seul il règle la cagnotte.
 *
 * Ce qui s'y prouve :
 * 1. une échéance notée réglée crédite la cagnotte de son montant, au moyen choisi, et la référence ;
 *    l'enveloppe vaut ce crédit, et une livraison s'y débite ;
 * 2. un moyen que le contrat n'accepte pas, ou aucun moyen, est refusé, et rien ne s'écrit, y
 *    compris dans un lot qui mêle deux contrats dont un seul accepte le moyen ;
 * 3. l'échéance remise à régler rend à la cagnotte ce que sa note a versé, au même moyen, par une
 *    ligne inverse, et une échéance réglée par une recharge en ligne ne se remet pas à régler ;
 * 4. une vente de l'échéancier qui dépasse l'enveloppe attend, sans toucher au solde libre, et ne
 *    compte pas dans « À recharger » de l'onglet Règlements ;
 * 5. une échéance notée réglée interdit de sortir de l'échéancier, au contrat comme à la
 *    souscription, et l'ancien mode `outside` est refusé au contrat comme à la souscription.
 *
 * Décor : `SubscriptionFixtureTest`, le contrat de huit jeudis à 3,50 €, soit 28,00 €,
 * passé à l'échéancier en deux échéances, le jour de la 1re et de la 5e distribution.
 *
 * Lancement : dev/test package=amap file=ScheduleWallet
 */
class ScheduleWalletTest extends SubscriptionFixtureTest {

	/** Même raison que `SheetTest::tearDown()` : les moyens se mémoïsent par processus. */
	public function tearDown(): void {

		parent::tearDown();

		\payment\MethodLib::deleteCache(new \structure\Structure(['id' => $this->structureFirst]));

	}

	public function testANotedPaymentCreditsTheWalletThatPaysTheDeliveries(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription, $cDistribution] = $this->scheduleScene();

		$eSubscriptionPayment = $this->payments($eSubscription)->first();

		$this->assertEquals(14.0, $eSubscriptionPayment['amount'], 'témoin : la première échéance ne vaut pas la moitié du contrat');
		$this->assertEquals(0.0, $this->envelope($eSubscription), 'l\'enveloppe compte une échéance à régler');

		$this->connect($this->userProducer);
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscriptionPayment:doPay', ['id' => $eSubscriptionPayment['id'], 'method' => $this->methodCash()]), 'le producteur ne note pas l\'échéance réglée');

		$eSubscriptionPaymentPaid = $this->payments($eSubscription)->first();
		$cWallet = $this->walletLines($eSubscription);

		$this->assertTrue($eSubscriptionPaymentPaid['paidAt'] !== NULL, 'l\'échéance n\'est pas notée réglée');
		$this->assertEquals(1, $cWallet->count(), 'la note n\'écrit pas une ligne de cagnotte, et une seule');
		$this->assertEquals([\payment\Wallet::IN_PAYMENT, 14.0, $this->methodCash()], [$cWallet->first()['source'], $cWallet->first()['amount'], $cWallet->first()['payment']['method']['id']], 'la cagnotte n\'est pas créditée du montant de l\'échéance, au moyen reçu');
		$this->assertTrue($cWallet->first()->is($eSubscriptionPaymentPaid['wallet']), 'l\'échéance ne référence pas le crédit que sa note a écrit');
		$this->assertEquals(14.0, $this->balance($eSubscription), 'le solde n\'est pas le crédit de la note');
		$this->assertEquals(14.0, $this->envelope($eSubscription), 'l\'enveloppe ne vaut pas l\'échéance notée');

		$this->connect(self::USER);
		$eSale = $this->deliver($eContract, $this->nth($cDistribution, 0), $eSubscription);

		$this->assertEquals(\selling\Sale::PAID, $eSale['paymentStatus'], 'la livraison n\'est pas réglée par l\'enveloppe');
		$this->assertEquals(10.5, $this->balance($eSubscription), 'la cagnotte n\'a pas perdu le prix de la livraison');
		$this->assertEquals(10.5, $this->envelope($eSubscription), 'l\'enveloppe n\'a pas perdu le prix de la livraison');

	}

	public function testAMethodTheContractRefusesWritesNothing(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSubscription] = $this->scheduleScene();

		// Le moyen est une ligne du producteur, qui le lit
		$eMethodCheck = $this->inStructure($this->getStructure($this->structureFirst), fn() => \payment\MethodLib::getByFqn($this->getStructure($this->structureFirst), \payment\MethodLib::CHECK));

		if($this->assertDecorPresent($eMethodCheck->notEmpty() and $eMethodCheck['status'] === \payment\Method::ACTIVE, 'le chèque actif de la structure productrice, hors des moyens du contrat') === FALSE) {
			return;
		}

		$id = $this->payments($eSubscription)->first()['id'];

		$this->connect($this->userProducer);

		// Sans moyen posté, l'interrupteur note au moyen par défaut du contrat (SubscriptionPaymentSwitch) : seul un moyen
		// posté que le contrat n'accepte pas se refuse.
		$this->assertEquals([\FailAction::class, 'SubscriptionPayment::method.check'], $this->executePage('amap/subscriptionPayment:doPay', ['id' => $id, 'method' => $eMethodCheck['id']]), 'un moyen que le contrat n\'accepte pas note l\'échéance réglée');

		$this->assertEquals(NULL, $this->payments($eSubscription)->first()['paidAt'], 'un moyen refusé laisse l\'échéance notée réglée');
		$this->assertTrue($this->walletLines($eSubscription)->empty(), 'un moyen refusé crédite la cagnotte');

	}

	/**
	 * « Marquer réglées » sur deux échéances de deux contrats, dont le second n'accepte que le chèque :
	 * les espèces que le premier accepte ne notent ni l'une ni l'autre.
	 */
	public function testALotOverTwoContractsIsRefusedWhole(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		// Le moyen est une ligne du producteur, qui le lit
		$eMethodCheck = $this->inStructure($this->getStructure($this->structureFirst), fn() => \payment\MethodLib::getByFqn($this->getStructure($this->structureFirst), \payment\MethodLib::CHECK));

		if($this->assertDecorPresent($eMethodCheck->notEmpty() and $eMethodCheck['status'] === \payment\Method::ACTIVE, 'le chèque actif de la structure productrice, seul moyen du second contrat') === FALSE) {
			return;
		}

		[$eContract, $eSubscription, $cDistribution] = $this->scheduleScene();

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);

		$eContractSecond = $this->contract($this->producer($eContract), $eContract['startAt'], $eContract['endAt']);
		$eProductSecond = $this->product(5.0);
		$eCatalog = $this->ownCatalog($this->shop($eStructureAmap));

		$this->offer($eCatalog, $eProductSecond);
		$this->line($eContractSecond, $eProductSecond, $eCatalog);
		$this->open($eContractSecond);

		// Sans `build()`, pour la raison de `scheduleScene()`.
		$this->tune($eContractSecond, [
			'paymentMode' => Contract::SCHEDULE,
			'paymentMethods' => [$eMethodCheck['id']],
			'paymentDates' => [$this->getDeliveryDate($this->nth($cDistribution, 0))]
		]);

		$this->connect($this->userProducer);

		$eSubscriptionSecond = $this->engage($eStructureAmap, ContractLib::getById($eContractSecond['id'], Contract::getSelection()), $this->customer($eStructureAmap, 'Agathe'), $eProductSecond, $this->point($eStructureAmap), $cDistribution);

		$ids = [$this->payments($eSubscription)->first()['id'], $this->payments($eSubscriptionSecond)->first()['id']];

		$this->setClock($this->getDeliveryDate($this->nth($cDistribution, 0)).' 12:00:00');

		$this->assertEquals([\FailAction::class, 'SubscriptionPayment::method.check'], $this->executePage('amap/subscriptionPayment:doPayCollection', ['ids' => $ids, 'method' => $this->methodCash()]), 'les espèces notent un lot dont le second contrat ne les accepte pas');

		$this->assertEquals([NULL, NULL], [$this->payments($eSubscription)->first()['paidAt'], $this->payments($eSubscriptionSecond)->first()['paidAt']], 'le refus laisse une échéance du lot notée réglée');
		$this->assertTrue($this->walletLines($eSubscription)->empty(), 'le refus crédite la cagnotte');

	}

	public function testUnpayGivesBackWhatTheNotePaidIn(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSubscription] = $this->scheduleScene();

		$id = $this->payments($eSubscription)->first()['id'];

		$this->connect($this->userProducer);

		SubscriptionPaymentLib::pay(SubscriptionPaymentLib::getForPay($id), $this->methodCash());

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscriptionPayment:doUnpay', ['id' => $id]), 'le producteur ne remet pas l\'échéance à régler');

		$eSubscriptionPayment = $this->payments($eSubscription)->first();
		$cWallet = $this->walletLines($eSubscription);

		$this->assertEquals([NULL, TRUE], [$eSubscriptionPayment['paidAt'], $eSubscriptionPayment['wallet']->empty()], 'l\'échéance remise à régler garde sa note ou sa référence');
		$this->assertEquals([\payment\Wallet::IN_PAYMENT, \payment\Wallet::OUT_PAYMENT], $cWallet->getColumn('source'), 'la cagnotte n\'a pas une ligne inverse, sans rien supprimer');
		$this->assertEquals([-14.0, $this->methodCash()], [$cWallet->last()['amount'], $cWallet->last()['payment']['method']['id']], 'la ligne inverse ne rend pas le crédit, au même moyen');
		$this->assertEquals(0.0, $this->balance($eSubscription), 'la cagnotte garde le crédit d\'une échéance remise à régler');

		// Une note qu'une recharge en ligne a écrite reste réglée : la marque est la session du
		// prestataire sur le règlement de la ligne.
		SubscriptionPaymentLib::pay(SubscriptionPaymentLib::getForPay($id), $this->methodCash());

		// Écrit en direct : la recharge en ligne qui imputerait l'échéance est L1b, et le décor ne veut
		// que la marque que lit `acceptUnpay()`.
		\payment\Payment::model()
			->whereId(SubscriptionPaymentLib::getForPay($id)['wallet']['payment'])
			->update(['onlineCheckoutId' => 'zzTest-checkout']);

		$this->assertEquals([\FailAction::class, 'amap\\SubscriptionPayment::unpay'], $this->executePage('amap/subscriptionPayment:doUnpay', ['id' => $id]), 'une échéance réglée en ligne se remet à régler');
		$this->assertEquals(14.0, $this->balance($eSubscription), 'le refus a touché la cagnotte');

	}

	public function testTheFreeBalanceDoesNotPayTheSchedule(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription, $cDistribution] = $this->scheduleScene();

		$this->creditFree($eSubscription, 50.0);

		$eSale = $this->deliver($eContract, $this->nth($cDistribution, 0), $eSubscription);

		$this->assertTrue($eSale['paymentStatus'] !== \selling\Sale::PAID, 'le solde libre règle une livraison de l\'échéancier');
		$this->assertEquals(50.0, $this->balance($eSubscription), 'le solde libre est débité pour l\'échéancier');

		$this->setClock($this->getDeliveryDate($this->nth($cDistribution, 0)).' 10:00:00');
		$this->connect($this->userProducer);

		$eProducer = $this->producer($eContract);

		WalletLib::fillByProducer($eProducer);

		$eCustomer = SubscriptionPaymentLib::getCustomersByProducer($eProducer, FALSE)->first();

		// La livraison attend l'échéance du même jour, seule à régler : rien à recharger sur la cagnotte.
		$this->assertEquals(0.0, $eCustomer['walletOwed'], 'la livraison de l\'échéancier se compte à recharger');
		$this->assertEquals([$this->payments($eSubscription)->first()['id']], $eCustomer['cSubscriptionPayment']->getIds(), 'l\'échéance arrivée n\'est pas à régler');

	}

	public function testANotedPaymentKeepsTheModeInTheSchedule(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription] = $this->scheduleScene();

		$this->connect($this->userProducer);

		// L'ancien mode, que le modèle ne déclare plus, en clair : sa constante n'existe plus.
		$this->assertEquals(['Subscription::paymentMode.check'], $this->derogationRefused($eSubscription, 'outside'), 'une dérogation pose l\'ancien mode outside');
		$this->assertEquals(['Contract::paymentMode.check'], $this->contractRefused($eContract, 'outside'), 'le contrat pose l\'ancien mode outside');

		// Sans échéance notée, le mode sort de l'échéancier.
		$this->assertEquals([], $this->contractRefused($eContract, Contract::SALE), 'témoin : sans échéance notée, le contrat ne sort pas de l\'échéancier');

		SubscriptionPaymentLib::pay(SubscriptionPaymentLib::getForPay($this->payments($eSubscription)->first()['id']), $this->methodCash());

		$this->assertEquals(['Subscription::paymentMode.paid'], $this->derogationRefused($eSubscription, Subscription::SALE), 'la souscription sort de l\'échéancier avec une échéance notée');
		$this->assertEquals(['Contract::paymentMode.paid'], $this->contractRefused($eContract, Contract::WALLET), 'le contrat sort de l\'échéancier avec une échéance notée');
		$this->assertEquals([], $this->derogationRefused($eSubscription, NULL), 'une souscription qui suit son contrat, resté à l\'échéancier, est refusée');

		// Le rejugement sous verrou de l'écriture : l'étape a jugé, une note est arrivée depuis.
		$eContractRead = ContractLib::getById($eContract['id'], Contract::getSelection());
		$eContractRead['paymentMode'] = Contract::WALLET;

		$fw = new \FailWatch();
		ContractLib::update($eContractRead, ['paymentMode']);

		$this->assertTrue($fw->has('Contract::paymentMode.paid'), 'l\'écriture du mode ne rejuge pas la note sous verrou');
		$this->assertEquals(Contract::SCHEDULE, ContractLib::getById($eContract['id'], ['paymentMode'])['paymentMode'], 'le refus a écrit le mode');

	}

	/**
	 * Un contrat à l'échéancier, en deux échéances, et la souscription signée d'Agathe, sur toutes
	 * les distributions. Rend le contrat relu, la souscription et les distributions.
	 */
	private function scheduleScene(): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		// Sans `build()` : le décor veut un état du contrat, que `ContractPaymentScheduleTest` éprouve
		// par la marche du règlement.
		$this->tune($eContract, [
			'paymentMode' => Contract::SCHEDULE,
			'paymentDates' => [$this->getDeliveryDate($this->nth($cDistribution, 0)), $this->getDeliveryDate($this->nth($cDistribution, 4))]
		]);

		$this->connect($this->userProducer);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution);

		return [ContractLib::getById($eContract['id'], Contract::getSelection()), $eSubscription, $cDistribution];

	}

	/** Les ventes de la distribution créées comme la tâche de nuit, puis celle d'Agathe livrée et relue. */
	private function deliver(Contract $eContract, Distribution $eDistribution, Subscription $eSubscription): \selling\Sale {

		SaleLib::createByDistribution($this->producer($eContract), DistributionLib::getById($eDistribution['id']));

		$eCustomer = $this->customerProducer($eSubscription);

		$eSale = \selling\Sale::model()
			->select(\selling\Sale::getSelection())
			->whereShopDate($eDistribution['shopDate'])
			->whereCustomer($eCustomer)
			->get();

		$this->updatePreparationStatus($eSale, \selling\Sale::DELIVERED);

		return \selling\Sale::model()
			->select(\selling\Sale::getSelection())
			->whereId($eSale)
			->get();

	}

	private function payments(Subscription $eSubscription): \Collection {

		return SubscriptionPayment::model()
			->select(['id', 'dueAt', 'amount', 'paidAt', 'wallet'])
			->whereSubscription($eSubscription)
			->sort(['dueAt' => SORT_ASC])
			->getCollection(index: 'id');

	}

	/** La fiche de l'adhérent chez le producteur, une ligne du producteur, qui la lit. */
	private function customerProducer(Subscription $eSubscription): \selling\Customer {

		$customer = Subscription::model()->select(['customerProducer'])->whereId($eSubscription)->get()['customerProducer']['id'];

		return $this->inStructure($this->structureProducerOf($eSubscription), fn() => \selling\CustomerLib::getById($customer));

	}

	/** Les lignes de la cagnotte que les notes écrivent et défont, dans l'ordre. */
	private function walletLines(Subscription $eSubscription): \Collection {

		$eCustomer = $this->customerProducer($eSubscription);

		return \payment\Wallet::model()
			->select(['id', 'source', 'amount', 'payment' => ['method']])
			->whereCustomer($eCustomer)
			->whereSource('IN', [\payment\Wallet::IN_PAYMENT, \payment\Wallet::OUT_PAYMENT])
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

	/** Le solde de la cagnotte. La fiche se lit d'abord : sa lecture passe par le même model. */
	private function balance(Subscription $eSubscription): float {

		$eCustomer = $this->customerProducer($eSubscription);

		return round(\selling\Customer::model()->select('wallet')->whereId($eCustomer)->get()['wallet'], 2);

	}

	private function envelope(Subscription $eSubscription): float {

		$eCustomer = $this->customerProducer($eSubscription);

		return WalletLib::getEnvelopesByCustomers(new \Collection([$eCustomer['id'] => $eCustomer]))[$eCustomer['id']];

	}

	/** Un crédit libre de la cagnotte, comme le producteur le note à la main. */
	private function creditFree(Subscription $eSubscription, float $amount): void {

		$eCustomer = $this->customerProducer($eSubscription);

		// Sans `build()`, qui vérifierait le montant positif et le libellé du formulaire de crédit : le
		// décor veut un solde exact, et le crédit n'est pas ce que ce test éprouve (`WalletCreditTest`). La
		// cagnotte est une ligne du producteur, qui l'écrit.
		$this->inStructure($eCustomer['structure'], fn() => \payment\WalletLib::create(new \payment\Wallet([
			'customer' => $eCustomer,
			'structure' => $eCustomer['structure'],
			'source' => \payment\Wallet::IN_MANUAL,
			'amount' => round($amount, 2),
			'description' => 'zzTest échéancier',
			'createdAt' => \Clock::datetime()
		])));

	}

	/** Les refus de la dérogation `$paymentMode` posée par le panneau, rien n'étant écrit. */
	private function derogationRefused(Subscription $eSubscription, ?string $paymentMode): array {

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());

		$fw = new \FailWatch();
		$eSubscriptionRead->build(['paymentMode'], ['paymentMode' => $paymentMode], new \PropertyList('update'));

		return array_values(array_filter(array_column($fw->get(), 1), fn(string $fail) => str_starts_with($fail, 'Subscription::paymentMode')));

	}

	/** Les refus du mode `$paymentMode` posé sur le contrat, rien n'étant écrit. */
	private function contractRefused(Contract $eContract, string $paymentMode): array {

		$eContractRead = ContractLib::getById($eContract['id'], Contract::getSelection());

		$fw = new \FailWatch();
		$eContractRead->build(['paymentMode'], ['paymentMode' => $paymentMode], new \PropertyList('update'));

		return array_values(array_filter(array_column($fw->get(), 1), fn(string $fail) => str_starts_with($fail, 'Contract::paymentMode')));

	}

}
?>
