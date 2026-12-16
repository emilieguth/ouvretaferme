<?php
namespace amap;

/**
 * Une souscription résiliée court jusqu'à sa dernière distribution prise (glaçon AMAP n° 2, G10-07).
 *
 * La résiliation sort les dates d'après la borne et garde les autres (R-22) : ce qui reste est dû, et
 * l'adhérent doit le lire où il lit le reste. Le défaut tenait au statut, que l'accueil et « Mes
 * contrats » lisaient comme une fin : les pains encore dus quittaient l'accueil, et le contrat passait
 * dans « Terminés » avec des distributions dites livrées avant qu'aucune ne le soit.
 *
 * Ce qui s'y prouve :
 * 1. avant sa dernière date prise, la souscription résiliée court partout : « Mes contrats », ce que
 *    l'accueil règle et ses dates, la liste du bureau ;
 * 2. après elle, elle est terminée, et sa carte compte ses paniers livrés par la règle de la fiche du
 *    producteur (`SubscriptionDistributionLib::countKeptByDeliveryDate()`), les deux côtés disant le
 *    même nombre ;
 * 3. résiliée avant sa première date, elle ne garde rien et ne court nulle part, même si sa fin reste
 *    sur un début à venir ;
 * 4. résiliée, qu'elle coure ou non, elle retire son contrat des contrats ouverts de l'accueil : l'adhérent
 *    qui l'a quitté ne se le voit pas proposer de nouveau, ni sa liste d'attente (F6, point 1) ;
 * 5. la tête du tableau de bord du bureau la compte tant qu'elle garde une date, comme la liste du
 *    bureau, et plus du tout quand elle n'en garde aucune (F6, point 2).
 *
 * Décor : `SubscriptionFixtureTest`, la saison de huit semaines, l'adhérent relié au compte salarié du
 * décor pour lire ses propres écrans.
 *
 * Lancement : dev/test package=amap file=SubscriptionCanceledRunning
 */
class SubscriptionCanceledRunningTest extends SubscriptionFixtureTest {

	public function testACanceledSubscriptionRunsUntilItsLastDateTaken(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eSubscription, $cDistribution] = $this->canceledScene(2);

		$this->connect($this->userEmployee);

		$contracts = $this->viewData('amap/'.$this->amap);

		$this->assertEquals([$eSubscription['id']], $contracts->cSubscriptionRunning->getIds(), '« Mes contrats » ne range pas parmi celles en cours la souscription résiliée qui a encore des dates dues');
		$this->assertEquals([], $contracts->cSubscriptionOver->getIds(), '« Mes contrats » range dans « Terminés » une souscription résiliée qui a encore des dates dues');

		$this->assertEquals([$eSubscription['id']], $contracts->cSubscriptionHome->getIds(), 'l\'accueil ne règle pas la souscription résiliée qui a encore des dates dues');
		$this->assertTrue($contracts->eDistributionHome->notEmpty(), 'l\'accueil n\'a plus aucune date alors que trois restent dues');
		$this->assertEquals($this->getDeliveryDate($this->nth($cDistribution, 0)), $contracts->eDistributionHome['shopDate']['deliveryDate'], 'l\'accueil ne s\'ouvre pas sur la première date encore due');

		$cSubscriptionBureau = SubscriptionLib::getRunningByAmapAndCustomers($eStructureAmap, new \Collection([$eSubscription['customer']['id'] => $eSubscription['customer']]));

		$this->assertEquals([$eSubscription['id']], $cSubscriptionBureau->getIds(), 'la liste du bureau ne compte pas la souscription résiliée qui a encore des dates dues');

	}

	public function testACanceledSubscriptionIsOverAfterItsLastDateAndCountsWhatWasDelivered(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSubscription, $cDistribution] = $this->canceledScene(2);

		$this->setClock(new \DateTimeImmutable($this->getDeliveryDate($this->nth($cDistribution, 2)))->modify('+1 day')->format('Y-m-d').' 08:00:00');

		$this->connect($this->userEmployee);

		$contracts = $this->viewData('amap/'.$this->amap.'/contrats');

		$this->assertEquals([], $contracts->cSubscriptionRunning->getIds(), '« Mes contrats » range encore parmi celles en cours une souscription résiliée dont la dernière date est passée');
		$this->assertEquals([$eSubscription['id']], $contracts->cSubscriptionOver->getIds(), '« Mes contrats » ne range pas dans « Terminés » une souscription résiliée dont la dernière date est passée');

		$eSubscriptionOver = $contracts->cSubscriptionOver[$eSubscription['id']];

		$eSubscriptionProducer = SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());
		$cSubscriptionDistribution = SubscriptionDistributionLib::getBySubscription($eSubscriptionProducer);
		SubscriptionDistributionLib::fillInContract($eSubscriptionProducer, $cSubscriptionDistribution);

		$countsProducer = SubscriptionDistributionLib::countKeptByDeliveryDate($eSubscriptionProducer, $cSubscriptionDistribution->find(fn(SubscriptionDistribution $eSubscriptionDistribution) => $eSubscriptionDistribution['inContract']));

		$this->assertEquals(3, $countsProducer['deliveredBaskets'], 'témoin : la fiche du producteur ne compte pas les trois paniers livrés');
		$this->assertEquals($countsProducer['deliveredBaskets'], $eSubscriptionOver['delivered'], 'la carte de l\'adhérent ne compte pas les paniers livrés que compte la fiche du producteur');

	}

	public function testACanceledSubscriptionWithoutDatesRunsNowhere(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eSubscription] = $this->canceledScene(NULL);

		if($this->assertDecorPresent(SubscriptionDistribution::model()->whereSubscription($eSubscription)->count() === 0, 'une souscription résiliée sur son début, sans aucune date gardée') === FALSE) {
			return;
		}

		$this->connect($this->userEmployee);

		$contracts = $this->viewData('amap/'.$this->amap);

		$this->assertEquals([], $contracts->cSubscriptionRunning->getIds(), '« Mes contrats » range parmi celles en cours une souscription résiliée qui ne garde aucune date');

		$this->assertEquals([], $contracts->cSubscriptionHome->getIds(), 'l\'accueil règle une souscription résiliée qui ne garde aucune date');

		$cSubscriptionBureau = SubscriptionLib::getRunningByAmapAndCustomers($eStructureAmap, new \Collection([$eSubscription['customer']['id'] => $eSubscription['customer']]));

		$this->assertEquals([], $cSubscriptionBureau->getIds(), 'la liste du bureau compte une souscription résiliée qui ne garde aucune date');

	}

	public function testACanceledSubscriptionStillRunningTakesItsContractOutOfTheOpenOnes(): void {
		$this->assertContractNotOpen(2, 'qui court encore');
	}

	public function testACanceledSubscriptionWithoutDatesTakesItsContractOutOfTheOpenOnes(): void {
		$this->assertContractNotOpen(NULL, 'qui ne garde aucune date');
	}

	public function testTheBureauFiguresCountACanceledSubscriptionKeepingADate(): void {
		$this->assertFiguresDropped(2, 0, 'le tableau de bord ne compte plus la résiliée qui garde des dates');
	}

	public function testTheBureauFiguresDropACanceledSubscriptionWithoutDates(): void {
		$this->assertFiguresDropped(NULL, 1, 'le tableau de bord compte la résiliée qui ne garde aucune date');
	}

	/**
	 * La tête du tableau de bord, sans saison depuis le 2026-11-21, compte les contrats qui finissent
	 * aujourd'hui ou après : le lendemain de la fin du contrat de la scène, sa souscription n'y est plus.
	 */
	public function testTheBureauFiguresLeaveAFinishedContract(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eSubscription] = $this->engagedScene(2);

		$endAt = Contract::model()->select('endAt')->whereId($eSubscription['contract']['id'])->get()['endAt'];

		$figuresLastDay = DashboardLib::getFigures($eStructureAmap, $endAt);
		$figuresAfter = DashboardLib::getFigures($eStructureAmap, date('Y-m-d', strtotime($endAt.' + 1 day')));

		$this->assertTrue($figuresLastDay['subscriptions'] > $figuresAfter['subscriptions'], 'le tableau de bord compte encore un contrat fini');

	}

	private function assertContractNotOpen(?int $lastTaken, string $case): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSubscription] = $this->canceledScene($lastTaken);

		$this->connect($this->userEmployee);

		$contracts = $this->viewData('amap/'.$this->amap);

		$this->assertFalse($contracts->cContractOpen->offsetExists($eSubscription['contract']['id']), 'l\'accueil propose de nouveau le contrat que l\'adhérent a quitté, sur une souscription résiliée '.$case);

	}

	/**
	 * La tête du tableau de bord avant et après la résiliation, sur les contrats qui finissent aujourd'hui
	 * ou après : la différence ne tient qu'à cette souscription, quelles que soient les autres de l'AMAP
	 * du décor.
	 */
	private function assertFiguresDropped(?int $lastTaken, int $dropped, string $message): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eSubscription, $cDistribution] = $this->engagedScene($lastTaken);

		$figuresSigned = DashboardLib::getFigures($eStructureAmap, \Clock::date());

		$this->cancelScene($eSubscription, $lastTaken, $cDistribution);

		$figuresCanceled = DashboardLib::getFigures($eStructureAmap, \Clock::date());

		$this->assertEquals($figuresSigned['subscriptions'] - $dropped, $figuresCanceled['subscriptions'], $message.', en souscriptions');
		$this->assertEquals($figuresSigned['customers'] - $dropped, $figuresCanceled['customers'], $message.', en adhérents');

	}

	/**
	 * Une souscription signée sur toute la saison par un adhérent relié au compte salarié du décor,
	 * puis résiliée par le producteur : sur la date de rang `$lastTaken`, ou sur son début quand il est
	 * nul, la première date n'étant alors pas retenue pour que la résiliation n'en garde aucune.
	 */
	private function canceledScene(?int $lastTaken): array {

		[$eStructureAmap, $eSubscription, $cDistribution] = $this->engagedScene($lastTaken);

		return [$eStructureAmap, $this->cancelScene($eSubscription, $lastTaken, $cDistribution), $cDistribution];

	}

	/** La souscription signée de `canceledScene()`, avant sa résiliation. */
	private function engagedScene(?int $lastTaken): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eCustomer = $this->customer($eStructureAmap, 'Julien', $this->getUser($this->userEmployee));

		$kept = ($lastTaken === NULL) ? array_values(array_diff($cDistribution->getIds(), [$this->nth($cDistribution, 0)['id']])) : NULL;

		return [$eStructureAmap, $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution, $kept), $cDistribution];

	}

	/** La résiliation de `canceledScene()`, qui rend la souscription relue. */
	private function cancelScene(Subscription $eSubscription, ?int $lastTaken, \Collection $cDistribution): Subscription {

		// La résiliation part d'une souscription relue, comme la page la lit : l'étape `endAt.within`
		// pèse la date contre la période du contrat, que seule la sélection fait descendre.
		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());

		SubscriptionLib::cancel($eSubscriptionRead, [
			'endAt' => ($lastTaken === NULL) ? $eSubscriptionRead['startAt'] : $this->getDeliveryDate($this->nth($cDistribution, $lastTaken)),
			'canceledReason' => 'zzTest déménagement'
		]);

		return SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());

	}

}
?>
