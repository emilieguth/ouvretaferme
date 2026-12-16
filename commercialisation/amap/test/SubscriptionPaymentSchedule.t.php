<?php
namespace amap;

/**
 * La table des échéances ne paraît que pour une souscription dont le contrat pose des dates
 * d'échéance, à l'échéancier ; des dates gardées en base sous « À chaque
 * distribution » n'en font pas (`Contract::hasPaymentSchedule()`). Sinon, l'unique échéance tombe au jour de la signature et porte le montant
 * de la saison : une table d'une seule ligne ne dirait rien de plus que la phrase du mode et le
 * montant déjà en tête, et la fiche n'en garde que la phrase. Sous l'échéancier, la fiche
 * la liste pourtant : la ligne dit si le producteur l'a notée réglée, et le document d'engagement,
 * signé avant tout règlement, garde la phrase seule.
 *
 * Ce qui s'y prouve, sur chacun des trois côtés, par sa route :
 * 1. la fiche de l'adhérent ;
 * 2. la fiche du producteur ;
 * 3. la fiche du bureau de l'AMAP, sur le même rendu que celle du producteur ;
 * 4. le document d'engagement, par sa route distante, sur lequel l'adhérent s'engage comme il lit sa
 *    fiche ;
 * et sur le document, le montant de la saison reste lisible là où la table disparaît.
 * 5. une souscription en cagnotte n'a pas d'échéancier, même sur un contrat qui pose des dates :
 *    aucune échéance ne s'écrit, et le producteur ne lit pas de table.
 * 6. sa résiliation n'en écrit pas non plus pour les distributions prises : la cagnotte les débite
 *    à la livraison.
 * 7. une dérogation vers la cagnotte efface l'échéancier de la souscription, et une dérogation qui
 *    en sort ne pose que l'échéance unique : les dates de recharge ne sont pas des échéances ;
 * 8. un enregistrement du règlement qui ne change pas le mode ne repose rien, même après une
 *    échéance passée.
 *
 * Décor : `SubscriptionFixtureTest`, un contrat signé par Agathe, dont le compte est celui du
 * salarié du décor, et dont le règlement change d'un cas à l'autre.
 *
 * Lancement : dev/test package=amap file=SubscriptionPaymentSchedule
 */
class SubscriptionPaymentScheduleTest extends SubscriptionFixtureTest {

	public function testTheCustomerReadsTheScheduleOnlyWhenThereIsOne(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription] = $this->scheduleScene();

		foreach($this->cases() as $case => [$paymentMode, $paymentDates, $scheduled, $listed]) {

			$this->settle($eContract, $paymentMode, $paymentDates);

			$this->connect($this->userEmployee);

			[$data, $html] = $this->render('amap/'.$this->amap.'/souscriptions/'.$eSubscription['id']);

			$this->assertTrue($data->cSubscriptionPayment->notEmpty(), 'témoin : la souscription n\'a aucune échéance en '.$case.', ce test ne prouve donc rien');
			$this->assertFalse($data->forProducer, 'témoin : la route de l\'adhérent rend la fiche du producteur');

			$this->assertEquals($listed, $data->eSubscription['listed'], 'l\'adhérent en '.$case.' '.($listed ? 'ne lit pas ses échéances' : 'lit un échéancier à une ligne'));

			$this->assertTrue(str_contains($html, SubscriptionUi::getPaymentModeForCustomer($paymentMode, $data->eSubscription['invoicingEffective'], FALSE)), 'l\'adhérent en '.$case.' ne lit plus la phrase de son mode');

		}

	}

	public function testTheProducerReadsTheScheduleOnlyWhenThereIsOne(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription] = $this->scheduleScene();

		foreach($this->cases() as $case => [$paymentMode, $paymentDates, $scheduled, $listed]) {

			$this->settle($eContract, $paymentMode, $paymentDates);

			$this->connect($this->userProducer);

			$this->assertProducerRecord('ferme/'.$this->structureFirst.'/amap/'.$eContract['producer']['id'].'/souscriptions/'.$eSubscription['id'], 'le producteur', $case, $listed);

		}

	}

	public function testTheCollectiveReadsTheScheduleOnlyWhenThereIsOne(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription] = $this->scheduleScene();

		foreach($this->cases() as $case => [$paymentMode, $paymentDates, $scheduled, $listed]) {

			$this->settle($eContract, $paymentMode, $paymentDates);

			$this->connect(self::USER);

			$this->assertProducerRecord('ferme/'.$this->amap.'/producteurs/'.$eContract['producer']['id'].'/souscriptions/'.$eSubscription['id'], 'le bureau', $case, $listed);

		}

	}

	public function testTheEngagementListsTheScheduleOnlyWhenThereIsOne(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription] = $this->scheduleScene();

		foreach($this->cases() as $case => [$paymentMode, $paymentDates, $scheduled]) {

			$this->settle($eContract, $paymentMode, $paymentDates);

			$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());

			$html = $this->engagement($eSubscriptionRead);

			// Le montant que le document doit dire, compté comme la page le compte (`$prepareFigures`).
			SubscriptionDistributionLib::fillInContract($eSubscriptionRead, SubscriptionDistributionLib::getBySubscription($eSubscriptionRead));
			SubscriptionLib::fillAmounts($eSubscriptionRead, $eSubscriptionRead['keptInContract'], $eSubscriptionRead['absentInContract']);

			$this->assertTrue(SubscriptionPaymentLib::getBySubscription($eSubscriptionRead)->notEmpty(), 'témoin : la souscription n\'a aucune échéance en '.$case.', ce test ne prouve donc rien');

			$this->assertEquals($scheduled, str_contains($html, 'amap-engagement-payments'), 'le document en '.$case.' '.($scheduled ? 'ne liste pas l\'échéancier' : 'liste un échéancier à une ligne'));
			$this->assertTrue(str_contains($html, \util\TextUi::money($eSubscriptionRead['amount'])), 'le document en '.$case.' ne dit plus le montant de la saison');

			$this->assertTrue(str_contains($html, SubscriptionUi::getPaymentModeForCustomer($paymentMode, Contract::MONTHLY, FALSE)), 'le document en '.$case.' ne dit plus la phrase du mode');

		}

	}

	public function testAWalletSubscriptionHasNoSchedule(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription] = $this->scheduleScene();

		$this->settle($eContract, Contract::WALLET, [$this->day(10), $this->day(40)]);

		$eSubscriptionScheduled = SubscriptionLib::getById($eSubscription['id'], ['id', 'paymentMode', 'invoicing', 'contract' => ['paymentMode', 'invoicing', 'paymentDates']]);

		$this->assertFalse(SubscriptionPaymentLib::isScheduled($eSubscriptionScheduled), 'une souscription en cagnotte a un échéancier sur un contrat qui pose des dates');

		$url = 'ferme/'.$this->structureFirst.'/amap/'.$eContract['producer']['id'].'/souscriptions/'.$eSubscription['id'];

		[$data] = $this->render($url);

		$this->assertTrue(SubscriptionPaymentLib::getBySubscription($eSubscription)->empty(), 'le passage du contrat à la cagnotte laisse des échéances à la souscription');
		$this->assertTrue($data->cSubscriptionPayment->empty(), 'la fiche du producteur lit des échéances sur une souscription en cagnotte');
		$this->assertFalse($data->eSubscription['scheduled'], 'le producteur lit un échéancier sur une souscription en cagnotte');

	}

	public function testAWalletSubscriptionCanceledHasNoSchedule(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription, $cDistribution] = $this->scheduleScene();

		$this->settle($eContract, Contract::WALLET, NULL);

		$this->assertTrue(SubscriptionPaymentLib::getBySubscription($eSubscription)->empty(), 'témoin : la souscription en cagnotte a des échéances avant sa résiliation');

		SubscriptionLib::cancel(SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection()), [
			'endAt' => $this->getDeliveryDate($this->nth($cDistribution, 1)),
			'canceledReason' => 'zzTest déménagement'
		]);

		$this->assertTrue(SubscriptionDistributionLib::getBySubscription($eSubscription)->notEmpty(), 'témoin : la résiliation ne garde aucune distribution prise, ce test ne prouve donc rien');
		$this->assertTrue(SubscriptionPaymentLib::getBySubscription($eSubscription)->empty(), 'la résiliation pose une échéance sur une souscription en cagnotte');

	}

	public function testADerogationToTheWalletErasesTheSchedule(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription] = $this->scheduleScene();

		$this->settle($eContract, Contract::SCHEDULE, [$this->day(10), $this->day(40)]);

		$this->assertEquals(2, SubscriptionPaymentLib::getBySubscription($eSubscription)->count(), 'témoin : la souscription sous l\'échéancier n\'a pas les deux échéances du contrat');

		$this->derogate($eSubscription, Contract::WALLET);

		$this->assertTrue(SubscriptionPaymentLib::getBySubscription($eSubscription)->empty(), 'la dérogation vers la cagnotte laisse des échéances à la souscription');

	}

	public function testADerogationOutOfTheWalletSetsTheSingleDue(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription] = $this->scheduleScene();

		$this->settle($eContract, Contract::WALLET, [$this->day(10), $this->day(40)]);

		$this->assertTrue(SubscriptionPaymentLib::getBySubscription($eSubscription)->empty(), 'témoin : la souscription en cagnotte a des échéances');

		$this->derogate($eSubscription, Contract::SCHEDULE);

		$dueDates = array_values(SubscriptionPaymentLib::getBySubscription($eSubscription)->getColumn('dueAt'));

		$this->assertEquals(1, count($dueDates), 'la dérogation qui sort de la cagnotte ne pose pas l\'échéance unique');
		$this->assertEquals([], array_intersect($dueDates, [$this->day(10), $this->day(40)]), 'la dérogation qui sort de la cagnotte fait des dates de recharge des échéances');

	}

	/**
	 * Le panneau poste le mode à chaque enregistrement : passé la première échéance, une repose
	 * l'écarterait (`getDueDates()`) et en reporterait le montant sur la suivante.
	 */
	public function testASaveWithoutChangeKeepsTheSchedule(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription] = $this->scheduleScene();

		$this->settle($eContract, Contract::SCHEDULE, [$this->day(10), $this->day(40)]);

		$read = fn() => SubscriptionPaymentLib::getBySubscription($eSubscription)->makeArray(fn(SubscriptionPayment $eSubscriptionPayment) => [$eSubscriptionPayment['id'], $eSubscriptionPayment['dueAt'], $eSubscriptionPayment['amount']]);

		$scheduleBefore = $read();

		$this->assertEquals(2, count($scheduleBefore), 'témoin : la souscription n\'a pas les deux échéances du contrat');

		$this->setClock($this->day(15).' 12:00:00');

		$this->derogate($eSubscription, Contract::SCHEDULE);

		$this->assertEquals($scheduleBefore, $read(), 'un enregistrement sans changement de mode repose l\'échéancier');

	}

	/** La dérogation au règlement du contrat, par la route du producteur. */
	private function derogate(Subscription $eSubscription, string $paymentMode): void {

		$this->connect($this->userProducer);

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/subscription:doUpdatePayment', ['id' => $eSubscription['id'], 'paymentMode' => $paymentMode, 'invoicing' => '']),
			'la dérogation en '.$paymentMode.' est refusée'
		);

	}

	/** Le producteur et le bureau lisent la même fiche : la table des échéances, ou rien. */
	private function assertProducerRecord(string $url, string $reader, string $case, bool $listed): void {

		[$data] = $this->render($url);

		$this->assertTrue($data->cSubscriptionPayment->notEmpty(), 'témoin : la souscription n\'a aucune échéance en '.$case.', ce test ne prouve donc rien');
		$this->assertTrue($data->forProducer, 'témoin : la route de '.$reader.' rend la fiche de l\'adhérent');

		$this->assertEquals($listed, $data->eSubscription['listed'], $reader.' en '.$case.' '.($listed ? 'ne lit pas les échéances' : 'lit un échéancier à une ligne'));

	}

	/**
	 * Le mode, les dates d'échéance, s'il y a un échéancier, et si la fiche liste les échéances : sous
	 * l'échéancier, même l'unique échéance dit si elle est réglée. À la distribution, les
	 * dates qu'un changement de mode a laissées en base ne font pas d'échéancier. Les dates sont celles d'un contrat
	 * qui en pose deux, à venir. La facture ne pose aucune échéance (`Contract::createsPayments()`) et
	 * n'a pas de cas ici.
	 */
	private function cases(): array {

		$paymentDates = [$this->day(10), $this->day(40)];

		return [
			'distribution sans date' => [Contract::SALE, NULL, FALSE, FALSE],
			'échéancier sans date' => [Contract::SCHEDULE, NULL, FALSE, TRUE],
			'distribution, dates gardées en base' => [Contract::SALE, $paymentDates, FALSE, FALSE],
			'échéancier avec dates' => [Contract::SCHEDULE, $paymentDates, TRUE, TRUE]
		];

	}

	/**
	 * Le règlement du contrat, écrit par son Lib, qui repose les échéances de la souscription.
	 *
	 * Sans `build()`, qui ne vérifierait que l'appartenance du mode à son enum et des dates à la
	 * période du contrat, que ces deux dates respectent : le décor veut un état du contrat, que
	 * `PaymentModeTest` et `ContractSettingsForm.t.php` éprouvent par la route des réglages.
	 */
	private function settle(Contract $eContract, string $paymentMode, ?array $paymentDates): void {

		$this->connect($this->userProducer);

		$eContract['paymentMode'] = $paymentMode;
		$eContract['invoicing'] = Contract::MONTHLY;
		$eContract['paymentDates'] = $paymentDates;

		ContractLib::update($eContract, ['paymentMode', 'invoicing', 'paymentDates']);

	}

	/**
	 * La fiche comme sa vue la rend, sur ce que sa route a préparé. Pas par `renderView()` : la vue
	 * des souscriptions et celle des contrats déclarent toutes deux `updateProduct`, et le second
	 * chargement lève dans le même processus.
	 */
	private function render(string $url): array {

		$action = $this->executePageAction($url, [], 'GET');

		$this->assertTrue($action instanceof \ViewAction, 'la fiche '.$url.' ne s\'ouvre pas');

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$html = new SubscriptionUi()->get($data->eSubscription, $data->cSubscriptionDistribution, $data->counts, $data->countsInContractByDeliveryDate, $data->absencesAllowed, $data->cSubscriptionPayment, $data->forProducer);

		return [$data, $html];

	}

	/**
	 * Un contrat à la distribution sans date d'échéance, et la souscription signée d'Agathe, reliée
	 * au compte du salarié du décor pour que sa fiche s'ouvre par la route de l'adhérent, avec les
	 * distributions du contrat.
	 */
	private function scheduleScene(): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->connect($this->userProducer);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe', $this->getUser($this->userEmployee)), $eProduct, $ePoint, $cDistribution);

		return [ContractLib::getById($eContract['id'], Contract::getSelection()), $eSubscription, $cDistribution];

	}

}
?>
