<?php
namespace amap;

/**
 * Le pointage imprimé d'une échéance (`subscriptionPayment:pdf` et sa route distante `getPdf`).
 *
 * Ce qui s'y prouve :
 * 1. la route distante, appelée sur l'adresse signée, lit les échéances de la seule date de l'adresse,
 *    réglées puis à régler, avec leurs sommes et le retard d'une date passée, et le document écrit les
 *    noms échappés ;
 * 2. elle ne s'ouvre pas sans signature, ni sur une date sans échéance du rattachement ;
 * 3. le document reste à l'équipe commerciale du producteur : ni le bureau, que `canReadPayments`
 *    ouvre à l'historique, ni l'adhérent ne l'ouvrent, et une date illisible ou sans échéance rend 404
 *    avant toute fabrication ;
 * 4. un rattachement que sa ferme ne garde plus, retiré et tout réglé, n'a plus de document, comme il
 *    n'a plus de page ;
 * 5. l'onglet imprime la dernière date arrivée, à défaut la première à venir.
 *
 * Aucun cas ne fabrique le PDF : `PdfLib::build()` lance le navigateur sans tête, et ce que le
 * document contient se lit sur la route distante qu'il appellerait.
 *
 * Décor : `SubscriptionFixtureTest`, la saison de huit jeudis et sa formule à 3,50 €, soit 28,00 € la
 * saison, le contrat réglé par l'échéancier sur deux dates.
 *
 * Lancement : dev/test package=amap file=SubscriptionPaymentPdf
 */
class SubscriptionPaymentPdfTest extends SubscriptionFixtureTest {

	/** Même raison que `SheetTest::tearDown()` : les moyens se mémoïsent par processus. */
	public function tearDown(): void {

		parent::tearDown();

		\payment\MethodLib::deleteCache(new \structure\Structure(['id' => $this->structureFirst]));

	}

	public function testThePointageReadsTheDateOfItsAddress(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scheduleScene();

		// `day()` part de l'horloge : les dates se lisent avant de la déplacer.
		[$dueAtFirst, $dueAtSecond, $received, $today] = [$this->day(10), $this->day(40), $this->day(8), $this->day(13)];

		$this->tune($eContract, ['paymentDates' => [$dueAtFirst, $dueAtSecond]]);

		$eSubscriptionPaid = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Zoé & Léa'), $eProduct, $ePoint, $cDistribution);
		$eSubscriptionDue = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Bastien'), $eProduct, $ePoint, $cDistribution);

		$idPaid = $this->paymentAt($eSubscriptionPaid, $dueAtFirst);
		$idDue = $this->paymentAt($eSubscriptionDue, $dueAtFirst);

		$this->setClock($today.' 08:00:00');

		$this->connect($this->userProducer);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscriptionPayment:doPayCollection', ['method' => $this->methodCash(), 'ids' => [$idPaid], 'dueAt' => $dueAtFirst, 'paidAt' => $received]), 'témoin : l\'échéance n\'est pas notée réglée');

		$eProducer = $this->producer($eContract);

		$data = $this->pointage($eProducer, $dueAtFirst);

		$this->assertEquals([[$idPaid], [$idDue]], [$data->cSubscriptionPaymentPaid->getIds(), $data->cSubscriptionPaymentDue->getIds()], 'le pointage ne sépare pas l\'échéance réglée de celle à régler, ou lit une autre date');
		$this->assertEquals([14.0, 1, 14.0, 1, 3], [$data->figures['paid'], $data->figures['paidCount'], $data->figures['due'], $data->figures['dueCount'], $data->figures['late']], 'le pointage ne compte pas les deux échéances de la date et ses trois jours de retard');
		$this->assertEquals($received, $data->cSubscriptionPaymentPaid[$idPaid]['wallet']['payment']['paidAt'], 'le pointage ne lit pas la date de réception');

		$html = new PdfUi()->getPointage($data->eProducer, $data->date, $data->withYear, $data->cSubscriptionPaymentPaid, $data->cSubscriptionPaymentDue, $data->figures, $data->today);

		// Un document remis à un tiers : le nom saisi par l'AMAP s'y écrit échappé.
		$this->assertTrue(str_contains($html, 'Zoé &amp; Léa'), 'le document n\'écrit pas l\'adhérent réglé, ou ne l\'échappe pas');
		$this->assertFalse(str_contains($html, 'Zoé & Léa'), 'le document écrit le nom de l\'adhérent sans l\'échapper');

		$data = $this->pointage($eProducer, $dueAtSecond);

		$this->assertEquals([[], 2, 0], [$data->cSubscriptionPaymentPaid->getIds(), $data->cSubscriptionPaymentDue->count(), $data->figures['late']], 'l\'échéance à venir se pointe réglée ou en retard');

	}

	/**
	 * Le moyen du filtre s'écrit sous le titre comme au fil d'une phrase (`MethodUi::getNameInSentence()`) :
	 * Wero garde sa capitale, et le nom qu'une structure donne à son moyen s'y échappe une seule fois.
	 */
	public function testThePointageNamesItsMethodInASentence(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scheduleScene();

		$dueAt = $this->day(10);

		$this->tune($eContract, ['paymentDates' => [$dueAt]]);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution);

		$this->connect($this->userProducer);

		$data = $this->pointage($this->producer($eContract), $dueAt);

		$pointage = fn(\payment\Method $eMethod) => new PdfUi()->getPointage($data->eProducer, $data->date, $data->withYear, $data->cSubscriptionPaymentPaid, $data->cSubscriptionPaymentDue, $data->figures, $data->today, $eMethod);

		$html = $pointage(new \payment\Method(['id' => 1, 'fqn' => \payment\MethodLib::WERO, 'name' => 'Wero']));

		$this->assertTrue(str_contains($html, 'règlements par Wero seuls'), 'le document n\'écrit pas Wero avec sa capitale sous son titre');

		$html = $pointage(new \payment\Method(['id' => 2, 'fqn' => NULL, 'name' => 'B&B']));

		$this->assertTrue(str_contains($html, 'règlements par B&amp;B seuls'), 'le document n\'écrit pas le moyen de la structure échappé sous son titre');
		$this->assertFalse(str_contains($html, 'B&amp;amp;B'), 'le document échappe deux fois le nom du moyen');

	}

	public function testTheRemoteRouteOpensOnlyToASignedAddressOfADate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scheduleScene();

		[$dueAt, $dueAtNone] = [$this->day(10), $this->day(11)];

		$this->tune($eContract, ['paymentDates' => [$dueAt]]);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution);

		$eProducer = $this->producer($eContract);

		$this->connect($this->userProducer);

		$action = $this->executePageAction('amap/subscriptionPayment:getPdf', ['id' => $eProducer['id'], 'date' => $dueAt], 'GET');

		$this->assertTrue($action instanceof \NotAllowedAction, 'la route distante s\'ouvre sans signature : '.($action === NULL ? 'aucune action' : get_class($action)));
		$this->assertTrue($this->pointageAction($eProducer, $dueAt) instanceof \ViewAction, 'témoin : la route distante signée ne rend pas le document');
		$this->assertTrue($this->pointageAction($eProducer, $dueAtNone) instanceof \NotExistsAction, 'la route distante rend le document d\'une date sans échéance');

	}

	public function testOnlyTheProducerTeamPrintsThePointage(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scheduleScene();

		[$dueAt, $dueAtNone] = [$this->day(10), $this->day(11)];

		$this->tune($eContract, ['paymentDates' => [$dueAt]]);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe', $this->getUser($this->userEmployee)), $eProduct, $ePoint, $cDistribution);

		$eProducer = $this->producer($eContract);

		$this->connect($this->userEmployee);
		$this->assertEquals([\NotAllowedAction::class, 'canReadPayments'], $this->executePage('amap/subscriptionPayment:pdf', ['id' => $eProducer['id'], 'date' => $dueAt], 'GET'), 'l\'adhérent ouvre le pointage du producteur');

		$this->connect(self::USER);
		$this->assertTrue((ProducerLib::getById($eProducer['id']))->canReadPayments(), 'témoin : le bureau ne lit pas les règlements du rattachement');
		$this->assertEquals(\NotAllowedAction::class, $this->executePage('amap/subscriptionPayment:pdf', ['id' => $eProducer['id'], 'date' => $dueAt], 'GET')[0], 'le bureau ouvre le pointage des échéances');

		// Les refus qui tombent avant `PdfLib::build()` : le cas qui passe fabriquerait le document.
		$this->connect($this->userProducer);
		$this->assertEquals(\NotExistsAction::class, $this->executePage('amap/subscriptionPayment:pdf', ['id' => $eProducer['id'], 'date' => $dueAtNone], 'GET')[0], 'une date sans échéance a son pointage');
		$this->assertEquals(\NotExistsAction::class, $this->executePage('amap/subscriptionPayment:pdf', ['id' => $eProducer['id'], 'date' => 'abc'], 'GET')[0], 'une date illisible a son pointage');

	}

	public function testARetiredProducerWithNothingDueHasNoPointage(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scheduleScene();

		$dueAt = $this->day(10);

		$this->tune($eContract, ['paymentDates' => [$dueAt]]);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution);

		$eProducer = $this->producer($eContract);

		// Le raccourci de `SubscriptionPaymentDueTest::testARetiredProducerKeepsTheTabWhileAPaymentIsUnpaid()` :
		// seul le rattachement retiré compte ici, pas le geste qui le retire.
		$eProducer['status'] = Producer::ARCHIVED;
		Producer::model()->select(['status'])->update($eProducer);

		$this->setClock($this->day(120).' 08:00:00');

		$this->connect($this->userProducer);

		$this->assertTrue($this->pointageAction($eProducer, $dueAt) instanceof \ViewAction, 'témoin : le rattachement retiré qui attend un règlement n\'a pas son pointage');

		$idPayment = $this->paymentAt($eSubscription, $dueAt);

		SubscriptionPaymentLib::pay(SubscriptionPaymentLib::getForPay($idPayment), $this->methodCash());

		// La mémoïsation de `getMemorizedByProducer()` garde le rattachement lu avant le règlement.
		new \ReflectionProperty(ProducerLib::class, 'cProducerByProducer')->setValue(NULL, []);

		$this->assertTrue(SubscriptionPaymentLib::getByDate($eProducer, $dueAt)->offsetExists($idPayment), 'témoin : l\'échéance réglée n\'est plus lue à sa date');
		$this->assertTrue($this->pointageAction($eProducer, $dueAt) instanceof \NotExistsAction, 'le rattachement que sa ferme ne garde plus a encore son pointage');

	}

	public function testTheTabPrintsTheLastArrivedDate(): void {

		$dates = ['2026-11-10' => [], '2026-12-10' => [], '2027-01-10' => []];

		$this->setClock('2026-11-01 08:00:00');
		$this->assertEquals('2026-11-10', SubscriptionPaymentLib::getPdfDate($dates), 'avant la première date, l\'onglet n\'imprime pas la première à venir');

		$this->setClock('2026-12-10 08:00:00');
		$this->assertEquals('2026-12-10', SubscriptionPaymentLib::getPdfDate($dates), 'le jour d\'une échéance, l\'onglet n\'imprime pas cette date');

		$this->setClock('2026-12-20 08:00:00');
		$this->assertEquals('2026-12-10', SubscriptionPaymentLib::getPdfDate($dates), 'entre deux dates, l\'onglet n\'imprime pas la dernière arrivée');

		$this->assertEquals(NULL, SubscriptionPaymentLib::getPdfDate([]), 'sans échéance, l\'onglet imprime une date');

	}

	/** La scène, le contrat réglé par l'échéancier. */
	private function scheduleScene(): array {

		$this->connect(self::USER);

		$scene = $this->scene();

		// Sans `build()`, qui ne vérifierait que l'appartenance de la valeur à son enum : le décor veut
		// un état du contrat, que `PaymentModeTest` éprouve par la route des réglages.
		$this->tune($scene[1], ['paymentMode' => Contract::SCHEDULE]);

		return $scene;

	}

	/** L'échéance de la souscription à cette date. */
	private function paymentAt(Subscription $eSubscription, string $dueAt): int {

		return SubscriptionPayment::model()
			->select('id')
			->whereSubscription($eSubscription)
			->whereDueAt($dueAt)
			->get()['id'];

	}

	/** Ce que la route distante prépare pour le document. */
	private function pointage(Producer $eProducer, string $date): \stdClass {

		$action = $this->pointageAction($eProducer, $date);

		if(($action instanceof \ViewAction) === FALSE) {
			throw new \Exception('la route distante ne rend pas de vue : '.($action === NULL ? 'aucune action' : get_class($action)));
		}

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	/**
	 * La route distante, appelée sur l'adresse que `PdfLib::build()` signe. `verifyRemote()` lit le
	 * chemin dans `REQUEST_URI` et la signature dans `$_GET`, que la requête simulée pose tous les deux.
	 */
	private function pointageAction(Producer $eProducer, string $date): ?\Action {

		$url = \Lime::signRemote('selling', '/amap/subscriptionPayment:getPdf?id='.$eProducer['id'].'&date='.$date);

		$get = [];
		parse_str(parse_url($url, PHP_URL_QUERY), $get);

		$requestUri = $_SERVER['REQUEST_URI'] ?? NULL;
		$_SERVER['REQUEST_URI'] = $url;

		try {
			return $this->executePageAction('amap/subscriptionPayment:getPdf', $get, 'GET');
		} finally {
			$_SERVER['REQUEST_URI'] = $requestUri;
		}

	}

}
?>
