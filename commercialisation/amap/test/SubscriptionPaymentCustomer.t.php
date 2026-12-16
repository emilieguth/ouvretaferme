<?php
namespace amap;

/**
 * D3 : ce que l'adhérent lit de son règlement sur sa souscription (arbitré le 04/10,
 * option A).
 *
 * Ce qui s'y prouve :
 * 1. pour chaque mode et chaque rythme, la souscription sans dérogation suit son contrat, et sa
 *    fiche se rend chez l'adhérent comme chez le producteur (`subscriptionRecord()`) ; une
 *    dérogation donne à la souscription son propre mode ;
 * 2. réglé par cagnotte, l'adhérent n'a aucune échéance ;
 * 3. réglé sous l'échéancier, l'adhérent garde les échéances qu'il a signées ;
 * 4. les moyens acceptés sont le chèque puis les espèces, dans l'ordre réglé par le producteur.
 *
 * Le document d'engagement est éprouvé dans `SubscriptionEngagement.t.php`, le réglage dans
 * `ContractSettingsForm.t.php`.
 *
 * Décor : `SubscriptionFixtureTest`, un contrat à deux échéances et une souscription signée.
 *
 * Lancement : dev/test package=amap file=SubscriptionPaymentCustomer
 */
class SubscriptionPaymentCustomerTest extends SubscriptionFixtureTest {

	public function testTheSubscriptionFollowsTheModeOfItsContract(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription] = $this->paymentScene();

		// Chaque cas donne le mode et le rythme.
		$cases = [
			Contract::SALE => [Contract::SALE, NULL],
			Contract::WALLET => [Contract::WALLET, NULL],
			Contract::MONTHLY => [Contract::INVOICE, Contract::MONTHLY],
			Contract::BY_DELIVERY => [Contract::INVOICE, Contract::BY_DELIVERY],
			Contract::SCHEDULE => [Contract::SCHEDULE, NULL]
		];

		foreach($cases as $case => [$paymentMode, $invoicing]) {

			// Sans `build()`, qui ne vérifierait que l'appartenance des deux valeurs à leur enum : le décor
			// veut un état du contrat, que `PaymentModeTest` éprouve par la route des réglages. Par le
			// Lib, qui refait les échéances de la souscription quand le mode change.
			$eContract['paymentMode'] = $paymentMode;
			$eContract['invoicing'] = $invoicing ?? Contract::MONTHLY;
			ContractLib::update($eContract, ['paymentMode', 'invoicing']);

			$eSubscriptionRead = $this->read($eSubscription);

			$this->assertEquals(NULL, $eSubscriptionRead['paymentMode'], 'la souscription en '.$case.' déroge au contrat');
			$this->assertEquals([$paymentMode, $invoicing], SubscriptionLib::getPaymentMode($eSubscriptionRead), 'la souscription en '.$case.' ne suit pas le mode du contrat');

			$this->assertTrue($this->subscriptionRecord($this->read($eSubscription), FALSE) !== '', 'la fiche de l\'adhérent en '.$case.' ne se rend pas');
			$this->assertTrue($this->subscriptionRecord($this->read($eSubscription), TRUE) !== '', 'la fiche du producteur en '.$case.' ne se rend pas');

		}

		// Par dérogation, la souscription prend le mode de l'adhérent.
		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/subscription:doUpdatePayment', ['id' => $eSubscription['id'], 'paymentMode' => Subscription::WALLET, 'invoicing' => '']),
			'la dérogation est refusée'
		);

		$eSubscriptionRead = $this->read($eSubscription);

		$this->assertEquals(Subscription::WALLET, $eSubscriptionRead['paymentMode'], 'la dérogation n\'est pas posée sur la souscription');
		$this->assertEquals([Contract::WALLET, NULL], SubscriptionLib::getPaymentMode($eSubscriptionRead), 'la souscription ne suit pas sa dérogation');
		$this->assertTrue($this->subscriptionRecord($eSubscriptionRead, TRUE) !== '', 'la fiche du producteur ne se rend pas sous la dérogation');

	}

	public function testTheWalletHasNoSchedule(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSubscription] = $this->paymentScene(Contract::WALLET);

		$this->assertTrue(SubscriptionPaymentLib::getBySubscription($eSubscription)->empty(), 'la signature d\'une souscription en cagnotte pose des échéances');

	}

	/**
	 * Sous l'échéancier, l'adhérent garde ses échéances, qui sont ce qu'il a signé.
	 */
	public function testTheScheduleKeepsItsDates(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSubscription] = $this->paymentScene(Contract::SCHEDULE);

		$this->assertEquals([$this->day(10), $this->day(40)], array_values(SubscriptionPaymentLib::getBySubscription($eSubscription)->getColumn('dueAt')), 'la souscription sous l\'échéancier ne garde pas ses deux échéances');

	}

	public function testTheAcceptedMethodsKeepTheirOrder(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription] = $this->paymentScene(Contract::SALE);

		$eStructure = $this->getStructure($this->structureFirst);

		$eMethodCheck = \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::CHECK);
		$eMethodCash = \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::CASH);

		// Sans `build()`, dont l'étape `available` ne refuserait aucun de ces deux moyens, que la
		// structure productrice encaisse : le réglage est éprouvé par sa route dans
		// `ContractSettingsForm.t.php`.
		$this->tune($eContract, [
			'paymentMethods' => [$eMethodCheck['id'], $eMethodCash['id']]
		]);

		$cMethodAccepted = ContractLib::getPaymentMethods($this->read($eSubscription)['contract']);

		$this->assertEquals([$eMethodCheck['id'], $eMethodCash['id']], $cMethodAccepted->getIds(), 'les moyens acceptés ne sont plus le chèque puis les espèces');

	}

	/**
	 * Un contrat au mode voulu, deux dates d'échéance à venir, et la souscription signée d'Agathe.
	 */
	private function paymentScene(string $paymentMode = Contract::SALE): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->connect($this->userProducer);

		// Sans `build()`, qui ne vérifierait que l'appartenance de la valeur à son enum : le décor veut
		// un état du contrat, que `PaymentModeTest` éprouve par la route des réglages.
		$this->tune($eContract, ['paymentMode' => $paymentMode]);

		$this->tune($eContract, ['paymentDates' => [$this->day(10), $this->day(40)]]);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution);

		return [ContractLib::getById($eContract['id'], Contract::getSelection()), $eSubscription];

	}

	private function read(Subscription $eSubscription): Subscription {
		return SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());
	}

}
?>
