<?php
namespace amap;

/**
 * Le règlement du contrat d'un producteur retiré de l'AMAP qui a gardé ses contrats (lot
 * contrat-retire, décision du 19/10).
 *
 * Ce qui s'y prouve :
 * 1. chez un producteur actif, le règlement du contrat se change ;
 * 2. une fois le producteur retiré, aucune des trois routes qui l'écrivent ne le change, la marche du
 *    parcours, le panneau « Le règlement » et l'onglet Paramètres, et rien n'est écrit, ni sur le
 *    contrat ni sur les échéances de la souscription qu'il a gardée ;
 * 3. le reste des réglages s'enregistre toujours, et les nombres de règlements, que l'onglet
 *    Paramètres et le panneau écrivent chez un producteur actif, ne changent plus après le retrait ;
 * 4. un brouillon du producteur retiré, qui ne porte aucune souscription, garde un règlement libre,
 *    mais ne se publie plus ;
 * 5. son retrait passe avant tout autre refus de publication : un brouillon sans produit rend le
 *    refus du retrait, et la publication lève ce seul fail.
 *
 * Décor : `SubscriptionFixtureTest`, une saison de 8 semaines, un contrat réglé à l'échéancier sur
 * une date, et la souscription d'un adhérent, gardée au retrait. Le brouillon, prêt à publier,
 * se pose avant le retrait, comme un producteur l'aurait laissé.
 *
 * Lancement : dev/test package=amap file=ContractRetiredPayment
 */
class ContractRetiredPaymentTest extends SubscriptionFixtureTest {

	public function testTheRetiredProducerKeepsThePaymentOfTheContract(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription] = $this->retiredScene();

		$before = $this->paymentState($eContract, $eSubscription);

		$this->assertTrue($before['payments'] !== [], 'la souscription n\'a aucune échéance que le changement reposerait');

		$eContractRead = ContractLib::getById($eContract['id'], Contract::getSelection());

		$this->assertEquals(Producer::ARCHIVED, $eContractRead['producer']['status'], 'le producteur n\'est pas retiré');
		$this->assertFalse($eContractRead->acceptUpdatePayment(), 'le règlement se change sur le contrat d\'un producteur retiré');

		$this->connect($this->userProducer);

		$input = $this->posted($eContract);

		$this->assertEquals(
			[\NotExpectedAction::class, 'acceptUpdatePayment'],
			$this->executePage('amap/contract:doUpdatePayment', $input),
			'le producteur retiré change le règlement par la marche du parcours'
		);

		$this->assertEquals(
			[\NotExpectedAction::class, 'acceptUpdatePayment'],
			$this->executePage('amap/contract:updateRule', ['id' => $eContract['id'], 'rule' => ContractLib::RULE_PAYMENT], 'GET'),
			'le panneau « Le règlement » s\'ouvre sur le contrat d\'un producteur retiré'
		);

		$this->assertEquals(
			[\NotExpectedAction::class, 'acceptUpdatePayment'],
			$this->executePage('amap/contract:doUpdateRule', $input + ['rule' => ContractLib::RULE_PAYMENT]),
			'le producteur retiré change le règlement par son panneau'
		);

		// L'onglet Paramètres enregistre le reste et laisse le règlement posté de côté : l'action passe,
		// et le règlement n'a pas bougé.
		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/contract:doUpdateSettings', $this->settings($eContractRead) + $input),
			'l\'onglet Paramètres ne s\'enregistre plus chez un producteur retiré'
		);

		$this->assertEquals($before, $this->paymentState($eContract, $eSubscription), 'un refus a pourtant écrit le règlement du contrat ou les échéances');

	}

	public function testTheRetiredProducerKeepsTheCountsOfTheContract(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription] = $this->keptScene();

		$paymentDates = [date('Y-m-d', strtotime($eContract['startAt'].' + 5 day')), date('Y-m-d', strtotime($eContract['startAt'].' + 20 day'))];

		$this->connect(self::USER);
		// Sans `build()` : le décor part d'un contrat déjà réglé par l'échéancier, en 1 ou 2 fois,
		// réglage que les deux routes éprouvées ci-dessous écrivent elles-mêmes chez le producteur actif.
		$this->tune($eContract, ['paymentMode' => Contract::SCHEDULE, 'paymentDates' => $paymentDates, 'paymentCounts' => [1, 2]]);

		$input = fn(array $paymentCounts) => ['paymentMode' => Contract::SCHEDULE, 'paymentDates' => $paymentDates, 'paymentCounts' => $paymentCounts] + $this->posted($eContract);
		$counts = fn() => ContractLib::getById($eContract['id'], ['paymentCounts'])['paymentCounts'];

		$this->connect($this->userProducer);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/contract:doUpdateSettings', $this->settings(ContractLib::getById($eContract['id'], Contract::getSelection())) + $input(['1'])), 'témoin : l\'onglet Paramètres ne s\'enregistre pas chez un producteur actif');
		$this->assertEquals([1], $counts(), 'l\'onglet Paramètres n\'écrit pas les nombres chez un producteur actif');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/contract:doUpdateRule', $input(['2']) + ['rule' => ContractLib::RULE_PAYMENT]), 'témoin : le panneau « Le règlement » ne s\'enregistre pas chez un producteur actif');
		$this->assertEquals([2], $counts(), 'le panneau « Le règlement » n\'écrit pas les nombres chez un producteur actif');

		$this->retire($eContract, $eSubscription);

		$this->connect($this->userProducer);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/contract:doUpdateSettings', $this->settings(ContractLib::getById($eContract['id'], Contract::getSelection())) + $input(['1', '2'])), 'l\'onglet Paramètres ne s\'enregistre plus chez un producteur retiré');
		$this->assertEquals([2], $counts(), 'l\'onglet Paramètres change les nombres chez un producteur retiré');

	}

	public function testTheActiveProducerChangesThePaymentOfTheContract(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription] = $this->keptScene();

		$this->assertTrue(ContractLib::getById($eContract['id'], Contract::getSelection())->acceptUpdatePayment(), 'le règlement ne se change pas chez un producteur actif');

		$before = $this->paymentState($eContract, $eSubscription);

		$this->connect($this->userProducer);

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/contract:doUpdateRule', $this->posted($eContract) + ['rule' => ContractLib::RULE_PAYMENT]),
			'le producteur actif ne change pas le règlement par son panneau'
		);

		$this->assertTrue($before !== $this->paymentState($eContract, $eSubscription), 'témoin : le changement de règlement n\'écrit rien, le cas retiré ne prouve donc rien');

	}

	public function testADraftOfTheRetiredProducerKeepsAFreePayment(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eContractDraft = $this->retiredDraft();

		$this->assertTrue(ContractLib::getById($eContractDraft['id'], Contract::getSelection())->acceptUpdatePayment(), 'le règlement d\'un brouillon se ferme chez un producteur retiré');

		$this->connect($this->userProducer);

		$input = $this->posted($eContractDraft);

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/contract:doUpdateRule', $input + ['rule' => ContractLib::RULE_PAYMENT]),
			'le producteur retiré ne change plus le règlement de son brouillon'
		);

		$this->assertEquals(
			array_values(array_filter($input['paymentDates'])),
			ContractLib::getById($eContractDraft['id'], ['paymentDates'])['paymentDates'],
			'le règlement du brouillon n\'est pas écrit'
		);

	}

	public function testTheRetiredProducerDoesNotPublish(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eContractDraft = $this->retiredDraft();

		$this->assertFalse(ContractLib::getById($eContractDraft['id'], Contract::getSelection())->acceptPublish(), 'un producteur retiré publie son brouillon');

		$this->connect($this->userProducer);

		$this->assertEquals(
			[\NotExpectedAction::class, 'acceptPublish'],
			$this->executePage('amap/contract:doPublish', ['id' => $eContractDraft['id']]),
			'le producteur retiré publie son brouillon par l\'action'
		);

		$this->assertEquals(Contract::DRAFT, ContractLib::getById($eContractDraft['id'], ['status'])['status'], 'le refus a pourtant publié le brouillon');

	}

	public function testTheRetiredProducerRefusalComesFirst(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eContractDraft = ContractLib::getById($this->retiredDraft(line: FALSE)['id'], Contract::getSelection());
		$eContractDraft['cDistribution'] = ContractLib::getDistributionsByContract($eContractDraft);
		$eContractDraft['cContractProduct'] = ContractProductLib::getByContract($eContractDraft);

		$this->assertTrue($eContractDraft['cContractProduct']->empty(), 'témoin : le brouillon porte un produit');
		$this->assertEquals([Contract::PUBLISH_REFUSED_PRODUCER], $eContractDraft->getPublishRefusals(), 'le brouillon sans produit du producteur retiré ne rend pas le seul refus du retrait');

		$this->connect($this->userProducer);

		$failed = NULL;

		try {
			ContractLib::publish(ContractLib::getById($eContractDraft['id'], Contract::getSelection()));
		} catch(\FailAction $action) {
			$failed = implode(', ', array_column(new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action)->format(), 0));
		}

		$this->assertEquals('Contract::producer.archived', $failed, 'la publication ne lève pas le seul refus du retrait');
		$this->assertDiffer(NULL, AlertUi::getError('Contract::producer.archived', [$eContractDraft]), 'le refus du retrait part sans un mot');
		$this->assertEquals(Contract::DRAFT, ContractLib::getById($eContractDraft['id'], ['status'])['status'], 'le refus a pourtant publié le brouillon');

	}

	/**
	 * Le contrat de la scène réglé à l'échéancier, sur une date au milieu de la saison, et la
	 * souscription d'un adhérent sur toutes ses dates, qui en reçoit l'échéancier à la signature.
	 */
	private function keptScene(): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->tune($eContract, [
			'paymentMode' => Contract::SCHEDULE,
			'paymentDates' => [date('Y-m-d', strtotime($eContract['startAt'].' + 20 day'))]
		]);

		$eContract = ContractLib::getById($eContract['id'], Contract::getSelection());

		$eCustomer = $this->customer($eStructureAmap, 'Ondine', email: 'zzondine-retire@example.org');

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		return [$eContract, $eSubscription, $eStructureAmap, $eProduct, $cDistribution];

	}

	/** La même scène, le producteur retiré par le bureau, qui garde la souscription. */
	private function retiredScene(): array {

		[$eContract, $eSubscription] = $this->keptScene();

		$this->retire($eContract, $eSubscription);

		return [$eContract, $eSubscription];

	}

	/**
	 * Un brouillon du même producteur sur la même saison, qui ne manque de rien pour se publier, puis
	 * le retrait.
	 */
	private function retiredDraft(bool $line = TRUE): Contract {

		[$eContract, $eSubscription, $eStructureAmap, $eProduct, $cDistribution] = $this->keptScene();

		$eContractDraft = $this->contract(
			$this->producer($eContract),
			$this->getDeliveryDate($this->nth($cDistribution, 0)),
			$this->getDeliveryDate($this->nth($cDistribution, $cDistribution->count() - 1))
		);

		if($line) {
			$this->line($eContractDraft, $eProduct, $this->ownCatalog($this->shop($eStructureAmap)));
		}

		$this->assertTrue(ContractLib::getById($eContractDraft['id'], Contract::getSelection())->acceptPublish(), 'témoin : le brouillon ne se publie pas chez un producteur actif');

		$this->retire($eContract, $eSubscription);

		return $eContractDraft;

	}

	private function retire(Contract $eContract, Subscription $eSubscription): void {

		$this->connect(self::USER);

		$action = $this->executePageAction('amap/producer:doArchive', ['id' => $eContract['producer']['id'], 'origin' => 'producer', 'leave' => [$eSubscription['id'] => CustomerLib::LEAVE_KEEP]]);

		$this->assertEquals(\RedirectAction::class, $action === NULL ? NULL : get_class($action), 'le retrait est refusé');

	}

	/**
	 * Le règlement posté : toujours à l'échéancier, sur deux autres dates, ce qui reposerait
	 * l'échéancier de la souscription.
	 */
	private function posted(Contract $eContract): array {

		return [
			'id' => $eContract['id'],
			'paymentMode' => Contract::SCHEDULE,
			'invoicing' => Contract::MONTHLY,
			'paymentDates' => ['', date('Y-m-d', strtotime($eContract['startAt'].' + 5 day')), date('Y-m-d', strtotime($eContract['startAt'].' + 30 day'))],
			'paymentMethods' => [\payment\MethodLib::getByFqn($this->getStructure($this->structureFirst), \payment\MethodLib::CASH)['id']],
			'paymentIban' => '',
			'paymentTransferLabel' => '',
			'paymentCheckOrder' => 'Pierre Maraicher'
		];

	}

	/**
	 * Les réglages hors règlement que l'onglet Paramètres poste, tels qu'ils sont en base. Une colonne
	 * vide se poste en chaîne vide, comme le champ vide d'un navigateur.
	 */
	private function settings(Contract $eContract): array {

		$values = $eContract->extracts(['places', 'subscriptionEndAt', 'subscriptionDelay', 'subscriptionLate', 'absencesMin', 'absencesMax', 'absence', 'absenceDelay', 'saleDelay', 'conditions']);

		return array_map(fn($value) => (string)$value, $values);

	}

	/** Ce qu'un changement de règlement écrirait : le règlement du contrat et l'échéancier de la souscription. */
	private function paymentState(Contract $eContract, Subscription $eSubscription): array {

		$eContractRead = ContractLib::getById($eContract['id'], ['paymentMode', 'invoicing', 'paymentDates', 'paymentCheckOrder']);

		$payments = SubscriptionPayment::model()
			->select(['position', 'dueAt', 'amount'])
			->whereSubscription($eSubscription)
			->sort('position')
			->getCollection()
			->makeArray(fn(SubscriptionPayment $eSubscriptionPayment) => $eSubscriptionPayment->extracts(['position', 'dueAt', 'amount']));

		return [
			'contract' => $eContractRead->extracts(['paymentMode', 'invoicing', 'paymentDates', 'paymentCheckOrder']),
			'payments' => $payments
		];

	}

}
?>
