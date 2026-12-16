<?php
namespace amap;

/**
 * Le chèque d'une échéance et son report, depuis l'onglet Règlements du producteur et la page d'une
 * échéance (`SubscriptionPaymentLib::receiveChecks()`, `postpone()`).
 *
 * Ce qui s'y prouve, sur 600 € en 12 échéances de 50 €, au chèque par défaut :
 * 1. « Chèque reçu » note le jour et le compte, une fois, jamais sur une échéance réglée, et
 *    « Chèque non reçu » l'efface ;
 * 2. « Chèques reçus » note d'un geste toutes les échéances à remettre de la souscription, et le groupe
 *    « Chèques à remettre » compte ce qui reste ;
 * 3. « Reporter » pose la date de l'échéance suivante à régler et garde la sienne, refuse la dernière,
 *    une réglée et une dont le chèque est reçu, et « Annuler le report » la rend à sa date ;
 * 4. le montant d'une échéance dont le chèque est reçu, ou reportée depuis une date passée, ne bouge
 *    plus quand le producteur change le nombre d'échéances ;
 * 5. la page d'une date garde l'échéance reportée depuis elle à part, et son filtre compte par moyen ;
 * 6. « Relancer » écrit à chaque adhérent du groupe qui a une adresse, et à lui seul.
 *
 * Décor : `SubscriptionFixtureTest`, douze distributions à 50 €, une échéance le jour de chacune, aux
 * espèces et au chèque, le chèque par défaut, la date du jour posée à la première.
 *
 * Lancement : dev/test package=amap file=SubscriptionPaymentCheck
 */
class SubscriptionPaymentCheckTest extends SubscriptionFixtureTest {

	/** Même raison que `SheetTest::tearDown()` : les moyens se mémoïsent par processus. */
	public function tearDown(): void {

		parent::tearDown();

		\payment\MethodLib::deleteCache(new \structure\Structure(['id' => $this->structureFirst]));

	}

	public function testACheckIsReceivedOnceAndUnreceived(): void {

		[$eSubscription, $dueDates] = $this->checkScene('Aurore');

		if($eSubscription === NULL) {
			return;
		}

		$id = $this->payment($eSubscription, $dueDates[2])['id'];

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscriptionPayment:doReceiveCheck', ['id' => $id]), 'le chèque n\'est pas noté reçu');

		$eSubscriptionPayment = $this->payment($eSubscription, $dueDates[2]);
		$this->assertEquals([$dueDates[0], $this->getUser($this->userProducer)['id']], [$eSubscriptionPayment['checkReceivedAt'], $eSubscriptionPayment['checkReceivedBy']['id']], 'le chèque n\'est pas reçu aujourd\'hui par le producteur');

		$this->assertEquals([\FailAction::class, 'amap\SubscriptionPayment::receiveCheck'], $this->executePage('amap/subscriptionPayment:doReceiveCheck', ['id' => $id]), 'un chèque reçu se note reçu une seconde fois');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscriptionPayment:doUnreceiveCheck', ['id' => $id]), 'le chèque ne revient pas à remettre');
		$this->assertEquals(NULL, $this->payment($eSubscription, $dueDates[2])['checkReceivedAt'], 'le chèque reste reçu');
		$this->assertEquals([\FailAction::class, 'amap\SubscriptionPayment::unreceiveCheck'], $this->executePage('amap/subscriptionPayment:doUnreceiveCheck', ['id' => $id]), 'un chèque à remettre s\'annule');

		// Une échéance réglée ne dit plus que son règlement.
		$idPaid = $this->payment($eSubscription, $dueDates[0])['id'];
		SubscriptionPaymentLib::pay($this->payment($eSubscription, $dueDates[0]), $this->methodCheck());

		$this->assertEquals([\FailAction::class, 'amap\SubscriptionPayment::receiveCheck'], $this->executePage('amap/subscriptionPayment:doReceiveCheck', ['id' => $idPaid]), 'le chèque d\'une échéance réglée se note reçu');

	}

	public function testChecksReceivedTogetherLeaveTheGroup(): void {

		[$eSubscription, $dueDates, $eProducer] = $this->checkScene('Bertille');

		if($eSubscription === NULL) {
			return;
		}

		SubscriptionPaymentLib::pay($this->payment($eSubscription, $dueDates[0]), $this->methodCheck());
		SubscriptionPaymentLib::receiveChecks(new \Collection([$this->payment($eSubscription, $dueDates[1])]));

		$this->assertEquals([10, 1, 500.0], $this->checksRow($eProducer, $eSubscription), 'le groupe ne compte pas dix chèques à remettre pour 500 € et un reçu');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscriptionPayment:doReceiveChecks', ['subscription' => $eSubscription['id']]), '« Chèques reçus » ne note rien');

		$received = SubscriptionPayment::model()
			->whereSubscription($eSubscription)
			->whereCheckReceivedAt('!=', NULL)
			->count();

		$this->assertEquals(11, $received, '« Chèques reçus » ne note pas les dix chèques à remettre');
		$this->assertEquals(NULL, $this->checksRow($eProducer, $eSubscription), 'la souscription reste au groupe');

		$this->assertEquals([\FailAction::class, 'amap\SubscriptionPayment::receiveCheck'], $this->executePage('amap/subscriptionPayment:doReceiveChecks', ['subscription' => $eSubscription['id']]), '« Chèques reçus » sans chèque à remettre ne refuse pas');

	}

	public function testAPaymentIsPostponedToTheNextAndBack(): void {

		[$eSubscription, $dueDates] = $this->checkScene('Clément');

		if($eSubscription === NULL) {
			return;
		}

		SubscriptionPaymentLib::pay($this->payment($eSubscription, $dueDates[1]), $this->methodCheck());

		$id = $this->payment($eSubscription, $dueDates[0])['id'];

		// La deuxième est réglée : le report va à la troisième.
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscriptionPayment:doPostpone', ['id' => $id]), 'l\'échéance ne se reporte pas');

		$eSubscriptionPayment = SubscriptionPaymentLib::getById($id, ['dueAt', 'postponedFrom', 'amount']);
		$this->assertEquals([$dueDates[2], $dueDates[0], 50.0], [$eSubscriptionPayment['dueAt'], $eSubscriptionPayment['postponedFrom'], $eSubscriptionPayment['amount']], 'l\'échéance ne passe pas à la date suivante à régler, à son montant');

		$this->assertEquals([\FailAction::class, 'amap\SubscriptionPayment::postpone'], $this->executePage('amap/subscriptionPayment:doPostpone', ['id' => $id]), 'une échéance reportée se reporte de nouveau');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscriptionPayment:doUnpostpone', ['id' => $id]), 'le report ne s\'annule pas');

		$eSubscriptionPayment = SubscriptionPaymentLib::getById($id, ['dueAt', 'postponedFrom']);
		$this->assertEquals([$dueDates[0], NULL], [$eSubscriptionPayment['dueAt'], $eSubscriptionPayment['postponedFrom']], 'l\'échéance ne revient pas à sa date');

		$this->assertEquals([\FailAction::class, 'amap\SubscriptionPayment::unpostpone'], $this->executePage('amap/subscriptionPayment:doUnpostpone', ['id' => $id]), 'une échéance à sa date annule un report');

		// La dernière, une réglée, une dont le chèque est reçu.
		$this->assertEquals([\FailAction::class, 'amap\SubscriptionPayment::postpone'], $this->executePage('amap/subscriptionPayment:doPostpone', ['id' => $this->payment($eSubscription, $dueDates[11])['id']]), 'la dernière échéance se reporte');
		$this->assertEquals([\FailAction::class, 'amap\SubscriptionPayment::postpone'], $this->executePage('amap/subscriptionPayment:doPostpone', ['id' => $this->payment($eSubscription, $dueDates[1])['id']]), 'une échéance réglée se reporte');

		SubscriptionPaymentLib::receiveChecks(new \Collection([$this->payment($eSubscription, $dueDates[3])]));
		$this->assertEquals([\FailAction::class, 'amap\SubscriptionPayment::postpone'], $this->executePage('amap/subscriptionPayment:doPostpone', ['id' => $this->payment($eSubscription, $dueDates[3])['id']]), 'une échéance dont le chèque est reçu se reporte');

	}

	/** La demande du lot nombre-echeances : un chèque reçu d'avance garde son échéance et son montant. */
	public function testAReceivedCheckKeepsItsPaymentWhenTheCountChanges(): void {

		[$eSubscription, $dueDates] = $this->checkScene('Delphine');

		if($eSubscription === NULL) {
			return;
		}

		SubscriptionPaymentLib::pay($this->payment($eSubscription, $dueDates[0]), $this->methodCheck());
		SubscriptionPaymentLib::receiveChecks(new \Collection([$this->payment($eSubscription, $dueDates[5])]));

		$this->changeCount($eSubscription, 6);

		$eSubscriptionPayment = $this->payment($eSubscription, $dueDates[5]);

		$this->assertTrue($eSubscriptionPayment->notEmpty(), 'l\'échéance dont le chèque est reçu sort au changement de nombre');
		$this->assertEquals([50.0, $dueDates[0]], [$eSubscriptionPayment['amount'], $eSubscriptionPayment['checkReceivedAt']], 'l\'échéance dont le chèque est reçu change de montant ou perd son chèque');
		$this->assertEquals(600.0, round(array_sum($this->amounts($eSubscription)), 2), 'l\'échéancier ne fait plus 600 €');

	}

	public function testAPaymentPostponedFromAPastDateKeepsItsAmount(): void {

		[$eSubscription, $dueDates] = $this->checkScene('Étienne');

		if($eSubscription === NULL) {
			return;
		}

		SubscriptionPaymentLib::postpone($this->payment($eSubscription, $dueDates[0]));

		$this->setClock(new \DateTimeImmutable($dueDates[0])->modify('+1 day')->format('Y-m-d').' 12:00:00');

		$this->changeCount($eSubscription, 6);

		$amounts = SubscriptionPayment::model()
			->select(['amount'])
			->whereSubscription($eSubscription)
			->wherePostponedFrom($dueDates[0])
			->getColumn('amount');

		$this->assertEquals([50.0], $amounts, 'l\'échéance reportée depuis une date passée sort ou change de montant au changement de nombre');

	}

	public function testTheDatePageKeepsThePostponedApartAndFiltersByMethod(): void {

		[$eSubscription, $dueDates, $eProducer, $eSubscriptionOther] = $this->checkScene('Fanny', others: ['Gilles' => '']);

		if($eSubscription === NULL) {
			return;
		}

		SubscriptionPaymentLib::pay($this->payment($eSubscriptionOther, $dueDates[0]), $this->methodCash());
		SubscriptionPaymentLib::postpone($this->payment($eSubscription, $dueDates[0]));

		$path = 'ferme/'.$this->structureFirst.'/amap/'.$eProducer['id'].'/reglements/echeances/'.$dueDates[0];

		$data = $this->viewData($path, ['id' => $this->structureFirst, 'amap' => $eProducer['id'], 'date' => $dueDates[0]]);

		$this->assertEquals(2, $data->count, 'la page ne compte pas l\'échéance réglée et la reportée');
		$this->assertEquals([1, 50.0, $dueDates[1], 1, 0], [$data->figures['postponedCount'], $data->figures['postponed'], $data->figures['postponedAt'], $data->figures['paidCount'], $data->figures['dueCount']], 'la reportée compte à régler, ou sans sa date de report');
		$counts = [];

		foreach($data->cMethod as $eMethod) {
			$counts[$eMethod['id']] = $eMethod['count'];
		}

		ksort($counts);

		$this->assertEquals([min($this->methodCash(), $this->methodCheck()) => 1, max($this->methodCash(), $this->methodCheck()) => 1], $counts, 'le filtre ne compte pas une échéance par moyen');

		$data = $this->viewData($path, ['id' => $this->structureFirst, 'amap' => $eProducer['id'], 'date' => $dueDates[0], 'method' => $this->methodCheck()]);

		$this->assertEquals([$eSubscription['id']], array_values(array_unique($data->cSubscriptionPayment->getColumnCollection('subscription')->getIds())), 'le filtre du chèque garde l\'échéance aux espèces');

		// La page de la date d'arrivée porte l'échéance reportée parmi celles à régler.
		$data = $this->viewData('ferme/'.$this->structureFirst.'/amap/'.$eProducer['id'].'/reglements/echeances/'.$dueDates[1], ['id' => $this->structureFirst, 'amap' => $eProducer['id'], 'date' => $dueDates[1]]);
		$this->assertEquals([3, 0], [$data->figures['dueCount'], $data->figures['postponedCount']], 'la date du report ne porte pas l\'échéance reportée à régler');

	}

	public function testTheReminderWritesToEachCustomerWithAnAddress(): void {

		[$eSubscription, $dueDates, $eProducer, , $eSubscriptionReceived] = $this->checkScene('Hector', 'hector@example.org', ['Inès' => '', 'Jules' => 'jules@example.org']);

		if($eSubscription === NULL) {
			return;
		}

		// Un second adhérent sans adresse, et un troisième dont tous les chèques sont reçus.
		SubscriptionPaymentLib::receiveChecks(SubscriptionPaymentLib::getChecksToReceive($eSubscriptionReceived));

		$to = $this->remind($eProducer, ['hector@example.org', 'jules@example.org']);

		$this->assertEquals(['hector@example.org'], $to, 'la relance n\'écrit pas au seul adhérent du groupe qui a une adresse');

	}

	/**
	 * Un second clic le même jour ne relance personne, et le compte rendu le dit ; le lendemain, la
	 * relance repart.
	 */
	public function testTheReminderLeavesOutWhoWasRemindedToday(): void {

		[$eSubscription, $dueDates, $eProducer] = $this->checkScene('Kenza', 'kenza@example.org');

		if($eSubscription === NULL) {
			return;
		}

		$this->assertEquals(['kenza@example.org'], $this->remind($eProducer, ['kenza@example.org']), 'la première relance ne part pas');
		$this->assertEquals(\Clock::date(), substr(SubscriptionLib::getById($eSubscription['id'], ['checksRemindedAt'])['checksRemindedAt'], 0, 10), 'la relance n\'écrit pas sa date');

		$this->assertEquals([], $this->remind($eProducer, ['kenza@example.org']), 'un second clic le même jour relance encore');
		$this->assertEquals([0, 1], SubscriptionPaymentLib::remindChecks($this->producerForRemind($eProducer)), 'le compte rendu ne dit pas l\'adhérent sauté');

		$this->setClock(date('Y-m-d', strtotime(\Clock::date().' +1 day')));

		$this->assertEquals(['kenza@example.org'], $this->remind($eProducer, ['kenza@example.org']), 'la relance du lendemain ne part pas');

	}

	/**
	 * Le calendrier du contrat qui change garde l'échéance dont le chèque est reçu et celle reportée
	 * depuis une date passée, à leur date, à leur montant et avec leur marque, même quand leur date
	 * sort du calendrier : le producteur tient le chèque, et l'adhérent a été appelé pour ce montant.
	 */
	public function testACalendarChangeKeepsTheReceivedAndThePostponed(): void {

		[$eSubscription, $dueDates] = $this->checkScene('Maël');

		if($eSubscription === NULL) {
			return;
		}

		// Reportée du 1er rang sur le 2e, puis le jour du 2e venu : reportée depuis une date passée.
		SubscriptionPaymentLib::postpone($this->payment($eSubscription, $dueDates[0]));
		$this->setClock($dueDates[1].' 12:00:00');

		SubscriptionPaymentLib::receiveChecks(new \Collection([$this->payment($eSubscription, $dueDates[4])]));

		$marked = fn() => SubscriptionPayment::model()
			->select(['id', 'dueAt', 'postponedFrom', 'amount', 'checkReceivedAt'])
			->whereSubscription($eSubscription)
			->where('postponedFrom IS NOT NULL OR checkReceivedAt IS NOT NULL')
			->sort('id')
			->getCollection()
			->makeArray(fn(SubscriptionPayment $e) => [$e['id'], $e['dueAt'], $e['postponedFrom'], round((float)$e['amount'], 2), $e['checkReceivedAt']]);

		$before = $marked();

		$this->assertEquals(2, count($before), 'témoin : le décor n\'a pas une échéance reportée et une au chèque reçu');

		$eContract = ContractLib::getById(SubscriptionLib::getById($eSubscription['id'], ['contract'])['contract']['id'], Contract::getSelection());
		$eContract['paymentDates'] = array_values(array_diff($dueDates, [$dueDates[4], $dueDates[6]]));

		ContractLib::update($eContract, ['paymentDates']);

		$this->assertEquals($before, $marked(), 'le calendrier changé perd le chèque reçu ou le report');
		$this->assertEquals(1, SubscriptionPayment::model()->whereSubscription($eSubscription)->whereDueAt($dueDates[4])->count(), 'le calendrier changé pose une seconde échéance à la date du chèque reçu');

	}

	/**
	 * La résiliation à vide retire toutes les échéances non réglées, même celle d'avant le début dont le
	 * chèque est reçu : la souscription ne doit plus rien, et une échéance gardée à son montant ferait
	 * encore devoir ce chèque à l'adhérent. Le producteur le lui rend.
	 */
	public function testAnEmptyCancelTakesTheReceivedCheckAway(): void {

		[$eSubscription, $dueDates] = $this->checkScene('Nadia', dueBefore: TRUE);

		if($eSubscription === NULL) {
			return;
		}

		$dueBefore = self::dueBefore($dueDates);

		$this->setClock($dueBefore.' 12:00:00');

		SubscriptionPaymentLib::receiveChecks(new \Collection([$this->payment($eSubscription, $dueBefore)]));

		$this->assertEquals(1, SubscriptionPayment::model()->whereSubscription($eSubscription)->whereCheckReceivedAt('!=', NULL)->count(), 'témoin : le chèque de l\'échéance d\'avant le début n\'est pas reçu');

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());

		SubscriptionLib::cancel($eSubscriptionRead, ['endAt' => $eSubscriptionRead->getEndAtEmpty(), 'canceledReason' => 'zzTest à vide', 'canceledBy' => Subscription::PRODUCER, 'notify' => '0']);

		$this->assertEquals(0, SubscriptionPayment::model()->whereSubscription($eSubscription)->wherePaidAt(NULL)->count(), 'la résiliation à vide garde l\'échéance au chèque reçu');

	}

	/**
	 * Le pointage imprimé suit le filtre de la page : sur le chèque, il ne liste pas l'échéance réglée
	 * à un autre moyen. Sans filtre, ou sur un moyen que la date ne connait pas, il liste toute l'échéance.
	 */
	public function testThePointageFollowsTheMethodFilter(): void {

		[$eSubscription, $dueDates, $eProducer, $eSubscriptionOther] = $this->checkScene('Pauline', '', ['Quentin' => '']);

		if($eSubscription === NULL) {
			return;
		}

		$eSubscriptionPayment = $this->payment($eSubscription, $dueDates[0]);
		$eSubscriptionPaymentOther = $this->payment($eSubscriptionOther, $dueDates[0]);

		SubscriptionPaymentLib::pay($eSubscriptionPaymentOther, $this->methodCash());

		$all = [$eSubscriptionPayment['id'], $eSubscriptionPaymentOther['id']];
		sort($all);

		$this->assertEquals($all, $this->pointageIds($eProducer, $dueDates[0], NULL), 'témoin : le pointage sans filtre ne liste pas toute l\'échéance');
		$this->assertEquals([$eSubscriptionPayment['id']], $this->pointageIds($eProducer, $dueDates[0], $this->methodCheck()), 'le pointage filtré sur le chèque liste l\'échéance réglée en espèces');
		$this->assertEquals([$eSubscriptionPaymentOther['id']], $this->pointageIds($eProducer, $dueDates[0], $this->methodCash()), 'le pointage filtré sur les espèces liste l\'échéance au chèque');
		$this->assertEquals($all, $this->pointageIds($eProducer, $dueDates[0], 999999999), 'un moyen étranger à la date filtre le pointage');

		// Le moyen retenu, que le document dit sous son titre : aucun sans filtre ni pour un moyen étranger.
		$this->assertEquals($this->methodCheck(), $this->pointageData($eProducer, $dueDates[0], $this->methodCheck())->eMethod['id'] ?? NULL, 'le pointage filtré ne reçoit pas le moyen retenu');
		$this->assertTrue($this->pointageData($eProducer, $dueDates[0], NULL)->eMethod->empty(), 'le pointage sans filtre reçoit un moyen');
		$this->assertTrue($this->pointageData($eProducer, $dueDates[0], 999999999)->eMethod->empty(), 'le pointage reçoit un moyen étranger à la date');

	}

	/** Mon espace dit l'état du chèque de chaque échéance, et une échéance reportée à ses deux dates. */
	public function testTheSpaceShowsTheCheckStateAndThePostponedTwice(): void {

		[$eSubscription, $dueDates] = $this->checkScene('Léna');

		if($eSubscription === NULL) {
			return;
		}

		SubscriptionPaymentLib::pay($this->payment($eSubscription, $dueDates[0]), $this->methodCash());
		SubscriptionPaymentLib::postpone($this->payment($eSubscription, $dueDates[1]));
		SubscriptionPaymentLib::receiveChecks(new \Collection([$this->payment($eSubscription, $dueDates[3])]));

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());

		$cSubscriptionPayment = SubscriptionPaymentLib::getSpaceRows(SubscriptionPaymentLib::getDueBySubscriptions(new \Collection([$eSubscriptionRead['id'] => $eSubscriptionRead])));

		$rows = [];

		foreach($cSubscriptionPayment as $eSubscriptionPayment) {
			$rows[] = [$eSubscriptionPayment['dueAt'], $eSubscriptionPayment['postponedTo'], $eSubscriptionPayment['checkExpected'], $eSubscriptionPayment['checkReceivedAt']];
		}

		$this->assertEquals(13, count($rows), 'l\'échéance reportée n\'a pas ses deux rangs');
		$this->assertEquals([$dueDates[0], NULL, FALSE, NULL], $rows[0], 'l\'échéance réglée aux espèces attend un chèque');
		$this->assertEquals([$dueDates[2], $dueDates[2], TRUE, NULL], $rows[1], 'le rang de la date d\'origine ne dit pas la date du report');
		$this->assertEquals([[$dueDates[2], NULL], [$dueDates[2], NULL]], [array_slice($rows[2], 0, 2), array_slice($rows[3], 0, 2)], 'la date du report ne porte pas l\'échéance reportée et la sienne');
		$this->assertEquals([$dueDates[3], NULL, TRUE, $dueDates[0]], $rows[4], 'le chèque reçu ne se lit pas');

	}

	/** Le compte du bureau ne relance pas : la relance part du producteur, qui note les règlements. */
	public function testOnlyTheProducerReminds(): void {

		[$eSubscription, $dueDates, $eProducer] = $this->checkScene('Karim', 'karim@example.org');

		if($eSubscription === NULL) {
			return;
		}

		$this->connect(self::USER);

		$this->assertTrue(in_array($this->executePage('amap/subscriptionPayment:doRemindChecks', ['producer' => $eProducer['id']])[0], [\NotAllowedAction::class, \NotExistsAction::class], TRUE), 'le bureau relance les adhérents du producteur');
		$this->assertTrue(in_array($this->executePage('amap/subscriptionPayment:doReceiveChecks', ['subscription' => $eSubscription['id']])[0], [\NotAllowedAction::class, \NotExistsAction::class], TRUE), 'le bureau note les chèques reçus du producteur');

	}

	/**
	 * La souscription signée d'un adhérent, 600 € en 12 échéances de 50 €, au chèque par défaut, le
	 * producteur connecté, puis celles des adhérents de `$others` (prénom => adresse), signées avant
	 * que la date du jour passe à la première échéance, que le contrat n'accepte plus de souscription.
	 *
	 * @return array{?Subscription, string[], ?Producer, ...Subscription}
	 */
	private function checkScene(string $firstName, string $email = '', array $others = [], bool $dueBefore = FALSE): array {

		if(
			$this->assertFixtures() === FALSE or
			$this->assertDecorPresent($this->methodCheck() !== NULL, 'le chèque actif de la structure productrice') === FALSE
		) {
			return [NULL, [], NULL];
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(12, 50.0);

		$dueDates = [];

		foreach($cDistribution as $eDistribution) {
			$dueDates[] = $this->getDeliveryDate($eDistribution);
		}

		sort($dueDates);

		// Sans `build()` : le décor veut un état du contrat, que `ContractPaymentScheduleTest` éprouve
		// par la marche du règlement.
		$this->tune($eContract, [
			'paymentMode' => Contract::SCHEDULE,
			'paymentDates' => $dueBefore ? [self::dueBefore($dueDates), ...$dueDates] : $dueDates,
			'paymentCounts' => [1, 6, 12],
			'paymentMethods' => [$this->methodCash(), $this->methodCheck()],
			'paymentMethodDefault' => new \payment\Method(['id' => $this->methodCheck()])
		]);

		$this->connect($this->userProducer);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, $firstName, email: $email), $eProduct, $ePoint, $cDistribution);

		$cSubscriptionOther = [];

		foreach($others as $firstNameOther => $emailOther) {
			$cSubscriptionOther[] = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, $firstNameOther, email: $emailOther), $eProduct, $ePoint, $cDistribution);
		}

		$this->setClock($dueDates[0].' 12:00:00');

		return [$eSubscription, $dueDates, $this->producer($eContract), ...$cSubscriptionOther];

	}

	/** Le chèque de la structure productrice, `NULL` s'il n'est pas actif. */
	private function methodCheck(): ?int {

		$eMethod = $this->inStructure($this->getStructure($this->structureFirst), fn() => \payment\MethodLib::getByFqn($this->getStructure($this->structureFirst), \payment\MethodLib::CHECK));

		return ($eMethod->notEmpty() and $eMethod['status'] === \payment\Method::ACTIVE) ? $eMethod['id'] : NULL;

	}

	/**
	 * Les échéances que la route distante du pointage (`subscriptionPayment:getPdf`) prépare, appelée sur
	 * l'adresse que `PdfLib::build()` signe, comme `pdfAction()` pour la feuille de distribution.
	 */
	private function pointageIds(Producer $eProducer, string $date, ?int $method): array {

		$ids = $this->pointageData($eProducer, $date, $method)->cSubscriptionPayment->getIds();
		sort($ids);

		return $ids;

	}

	/** Ce que la route distante du pointage passe à sa vue. */
	private function pointageData(Producer $eProducer, string $date, ?int $method): \stdClass {

		$url = \Lime::signRemote('selling', '/amap/subscriptionPayment:getPdf?id='.$eProducer['id'].'&date='.$date.($method === NULL ? '' : '&method='.$method));

		$get = [];
		parse_str(parse_url($url, PHP_URL_QUERY), $get);

		$requestUri = $_SERVER['REQUEST_URI'] ?? NULL;
		$_SERVER['REQUEST_URI'] = $url;

		try {
			$action = $this->executePageAction('amap/subscriptionPayment:getPdf', $get, 'GET');
		} finally {
			$_SERVER['REQUEST_URI'] = $requestUri;
		}

		$this->assertTrue($action instanceof \ViewAction, 'la route distante ne rend pas le pointage');

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	/** L'échéance d'avant le début du décor, une semaine avant la première distribution. */
	private static function dueBefore(array $dueDates): string {
		return date('Y-m-d', strtotime($dueDates[0].' -7 days'));
	}

	/** L'échéance de la souscription à cette date, lue comme la note la lit, vide si elle n'en a pas. */
	private function payment(Subscription $eSubscription, string $dueAt): SubscriptionPayment {

		$id = SubscriptionPayment::model()
			->whereSubscription($eSubscription)
			->whereDueAt($dueAt)
			->getValue('id');

		return ($id === NULL) ? new SubscriptionPayment() : SubscriptionPaymentLib::getForPay($id);

	}

	/** Le rang de la souscription dans le groupe « Chèques à remettre » : à remettre, reçus, montant ; `NULL` hors du groupe. */
	private function checksRow(Producer $eProducer, Subscription $eSubscription): ?array {

		WalletLib::fillByProducer($eProducer);

		foreach(SubscriptionPaymentLib::getChecksByProducer($eProducer)['rows'] as $row) {
			if($row['eSubscription']->is($eSubscription)) {
				return [$row['remaining'], $row['received'], $row['amount']];
			}
		}

		return NULL;

	}

	/** Le geste du panneau « Changer de règlement », posté par le producteur comme le navigateur le poste. */
	private function changeCount(Subscription $eSubscription, int $paymentCount): array {

		return $this->executePage('amap/subscription:doUpdatePayment', [
			'id' => $eSubscription['id'],
			'paymentMode' => '',
			'invoicing' => '',
			'paymentCount' => (string)$paymentCount,
			'side' => Subscription::PRODUCER
		]);

	}

	/** Le montant de chaque échéance qui en demande un. */
	private function amounts(Subscription $eSubscription): array {
		return array_values(SubscriptionPaymentLib::findDue(SubscriptionPaymentLib::getBySubscription($eSubscription))->getColumn('amount'));
	}

	/**
	 * « Relancer » par la page, et les adresses qui ont reçu un e-mail. En dev, un e-mail ne
	 * s'enregistre que si son adresse est dans `MailSetting::$devSendOnly`, puis il part chez le
	 * fournisseur : les adresses du cas y sont mises et les requêtes HTTP fermées, comme dans
	 * `MembershipRequestCollectionTest::setUp()`. L'e-mail s'enregistre, le fournisseur n'est jamais appelé.
	 */
	private function remind(Producer $eProducer, array $addresses): array {

		$emailBefore = $this->lastEmail();

		$devSendOnly = \mail\MailSetting::$devSendOnly;
		\mail\MailSetting::$devSendOnly = $addresses;
		\util\CurlLib::setLocked(TRUE);
		set_error_handler(fn(int $code, string $message): bool => str_contains($message, 'HTTP requests are locked'));

		try {
			$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscriptionPayment:doRemindChecks', ['producer' => $eProducer['id']]), 'la relance ne part pas');
		} finally {
			restore_error_handler();
			\util\CurlLib::setLocked(FALSE);
			\mail\MailSetting::$devSendOnly = $devSendOnly;
		}

		return \mail\Email::model()
			->select(['to'])
			->whereId('>', $emailBefore)
			->getColumn('to');

	}

	/** Le rattachement tel que la page de la relance le passe à la Lib. */
	private function producerForRemind(Producer $eProducer): Producer {

		$eProducerRead = ProducerLib::getMemorizedByProducer(\structure\StructureLib::getById($eProducer['producer']['id']))->get($eProducer['id']);

		WalletLib::fillByProducer($eProducerRead);

		return $eProducerRead;

	}

	private function lastEmail(): int {
		return (int)\mail\Email::model()->select(['id' => new \Sql('MAX(id)', 'int')])->get()['id'];
	}

}
?>
