<?php
namespace amap;

/**
 * Le bureau annule une distribution et prévient (G9-19 T4).
 *
 * Ce qui s'y prouve :
 * 1. le panneau compte les permanences que l'annulation retire, avec les places prises et les
 *    inscrits qu'elle prévient, et prévient par e-mail les adhérents qui ont une adresse et le
 *    producteur, oui par défaut ;
 * 2. une distribution sans permanence n'en compte aucune, et un adhérent sans adresse n'est pas
 *    compté parmi les prévenus : le panneau le nomme à part ;
 * 3. la déduction prévenue écrit à l'inscrit, à l'adhérent et au producteur ; sans le oui, seul
 *    l'inscrit reçoit son e-mail ;
 * 4. l'e-mail de l'adhérent et celui du producteur disent la déduction, et celui de l'inscrit la
 *    permanence qui n'a plus lieu ;
 * 5. la page passe le oui jusqu'à l'annulation, d'une date comme d'une sélection, et le succès compte
 *    les e-mails partis (G11-05) ;
 * 6. G11-05 : la sélection ouvre un panneau, seule confirmation du geste (décidé le 2026-11-21),
 *    qui nomme les paniers des dates choisies, rangés par date puis par adhérent, et leur total, et
 *    qui, sans adhérent engagé, compte les permanences retirées de chaque date comme son panneau ;
 * 7. un adhérent sorti de l'AMAP est prévenu, puisque son panier est déduit, sa souscription signée
 *    perdant la date (prevenus-annulation, qui remplace E4 de la relecture) ;
 * 8. E3 : sans souscription signée, la confirmation de « Annuler » compte les inscrits des
 *    permanences qu'elle prévient, et reste nue sans inscrit ;
 * 9. sur l'écran des distributions, chaque fiche des onglets compte ses permanences comme son
 *    panneau, et non celles d'une autre date, toutes lues ensemble.
 *
 * `SendLib::send()` n'écrit aucune ligne pour une adresse hors de `MailSetting::$devSendOnly`, vidé
 * le temps de chaque méthode : ce qui s'observe est le nombre d'e-mails remis, que l'annulation rend.
 *
 * Décor : `SubscriptionFixtureTest`, une saison de huit semaines réglée par la cagnotte en déduction.
 *
 * Lancement : dev/test package=amap file=DistributionCancelNotify
 */
class DistributionCancelNotifyTest extends SubscriptionFixtureTest {

	private array $devSendOnly = [];

	private \structure\Structure $sceneAmap;
	private Contract $sceneContract;
	private \product\Product $sceneProduct;
	private \shop\Point $scenePoint;

	public function setUp(): void {

		parent::setUp();

		$this->devSendOnly = \mail\MailSetting::$devSendOnly;
		\mail\MailSetting::$devSendOnly = [];

	}

	public function tearDown(): void {

		\mail\MailSetting::$devSendOnly = $this->devSendOnly;

		parent::tearDown();

	}

	public function testThePanelSaysTheDutiesAndWhomItNotifies(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, , $cDistribution, $eCustomer] = $this->walletScene('Camille');

		$eSubscriptionUnreachable = $this->engageOther($cDistribution, 'Anatole', '');

		// Sans `CustomerLib`, qui retire un adhérent avec ses souscriptions : le décor veut un adhérent
		// sorti de l'AMAP qui garde son panier engagé, un état que seul le temps produit.
		$eSubscriptionRetired = $this->engageOther($cDistribution, 'Ines', 'zztest.ines@example.org');
		\selling\Customer::model()->update($eSubscriptionRetired['customer'], ['status' => \selling\Customer::INACTIVE]);

		$eDistribution = $this->nth($cDistribution, 4);

		$this->signup($this->duty($eDistribution, 'Accueil', 2), $eCustomer);
		$this->duty($eDistribution, 'Rangement', 1);

		$data = $this->panelData($eDistribution);

		$this->assertEquals(['duties' => 2, 'places' => 3, 'taken' => 1, 'notified' => 1], $data->e['dutiesWithdrawn'], 'les permanences retirées ne sont pas comptées');
		$this->assertEquals([$eCustomer['id'], $eSubscriptionRetired['customer']['id']], $data->e['cCustomerNotified']->getIds(), 'les adhérents prévenus ne sont pas ceux qui ont une adresse, sorti de l\'AMAP compris');
		$this->assertTrue($data->cSubscriptionDistributionDeducted->find(fn(SubscriptionDistribution $e) => $e['subscription']->is($eSubscriptionRetired))->notEmpty(), 'le panier de l\'adhérent sorti de l\'AMAP n\'est pas déduit, alors que sa souscription signée perd la date');
		$this->assertEquals([$eSubscriptionUnreachable['customer']['id']], $data->e['cCustomerUnreachable']->getIds(), 'le panneau ne nomme pas l\'adhérent sans adresse, ou nomme un adhérent qui en a une');
		$this->assertEquals(1, $data->e['cProducerNotified']->count(), 'le producteur n\'est pas prévenu');

		$body = new DistributionUi()->cancel($data->e, $data->cSubscriptionDistributionDeducted, $data->amountDeducted, $data->cSubscriptionDistributionFollowing)->body;

		$this->assertEquals(1, preg_match('/<input(?=[^>]*name="notify")(?=[^>]*value="1")(?=[^>]*checked="checked")[^>]*>/', $body), 'prévenir n\'est pas le choix par défaut');

		$this->assertEquals(0, $this->panelData($this->nth($cDistribution, 5))->e['dutiesWithdrawn']['duties'], 'une distribution sans permanence compte des permanences retirées');

	}

	/**
	 * Les fiches des onglets de l'écran des distributions lisent leurs postes et leurs inscrits ensemble
	 * (`DutyLib::fillWithdrawnByDistributions()`) : chacune compte les siens, comme son panneau
	 * d'annulation, et pas ceux de l'autre date. Les deux dates n'ont pas le même nombre d'inscrits.
	 */
	public function testEachDateOfTheScreenCountsItsOwnDuties(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, , $cDistribution, $eCustomer] = $this->walletScene('Camille');

		$eCustomerOther = $this->engageOther($cDistribution, 'Anatole', 'zztest.anatole@example.org')['customer'];

		$data = $this->screenData();

		if($this->assertDecorPresent($data->cDistributionComing->notEmpty(), 'une date après la fiche sur l\'écran des distributions') === FALSE) {
			return;
		}

		$eDistributionUnfolded = $data->eDistributionUnfolded;
		$eDistributionNext = $data->cDistributionComing->first();

		$eDuty = $this->duty($eDistributionUnfolded, 'Accueil', 2);
		$this->signup($eDuty, $eCustomer);
		$this->signup($eDuty, $eCustomerOther);

		$this->signup($this->duty($eDistributionNext, 'Accueil', 1), $eCustomer);
		$this->duty($eDistributionNext, 'Rangement', 1);

		$data = $this->screenData();
		$withdrawnUnfolded = $data->eDistributionUnfolded['dutiesWithdrawn'];
		$withdrawnNext = $data->cDistributionComing[$eDistributionNext['id']]['dutiesWithdrawn'];

		$this->assertEquals([1, 2], [$withdrawnUnfolded['duties'], $withdrawnUnfolded['taken']], 'la fiche dépliée compte les postes ou les inscrits d\'une autre date');
		$this->assertEquals([2, 1], [$withdrawnNext['duties'], $withdrawnNext['taken']], 'la date suivante compte les postes ou les inscrits d\'une autre date');
		$this->assertEquals($this->panelData($eDistributionUnfolded)->e['dutiesWithdrawn'], $withdrawnUnfolded, 'la fiche dépliée ne compte pas comme son panneau d\'annulation');
		$this->assertEquals($this->panelData($eDistributionNext)->e['dutiesWithdrawn'], $withdrawnNext, 'la date suivante ne compte pas comme son panneau d\'annulation');

	}

	public function testTheDeductionNotifiesWhenTheBureauSaysSo(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, , $cDistribution, $eCustomer] = $this->walletScene('Lea');

		$eDistribution = $this->nth($cDistribution, 4);
		$eDistributionQuiet = $this->nth($cDistribution, 5);

		$this->signup($this->duty($eDistribution, 'Accueil', 2), $eCustomer);
		$this->signup($this->duty($eDistributionQuiet, 'Accueil', 2), $eCustomer);

		$this->assertEquals(3, $this->cancel($eDistribution, TRUE), 'la déduction prévenue n\'écrit pas à l\'inscrit, à l\'adhérent et au producteur');
		$this->assertEquals(1, $this->cancel($eDistributionQuiet, FALSE), 'sans le oui, la déduction écrit à d\'autres que l\'inscrit');

	}

	public function testTheMailNamesTheDuty(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, , $cDistribution, $eCustomer] = $this->walletScene('Agathe');

		$eStructureAmap = $this->sceneAmap;

		$eDistribution = $this->withYear($this->nth($cDistribution, 4));

		$eDuty = $this->duty($eDistribution, 'Accueil', 2);
		$eDuty['distribution'] = $eDistribution;
		DistributionLib::fillPoints(new \Collection([$eDistribution]));
		DutyLib::fillPoint(new \Collection([$eDuty]));

		[, $text] = MailUi::getDutyCanceledMail($eStructureAmap, $eDuty, $eCustomer);

		$this->assertTrue(str_contains($text, 'Accueil'), 'l\'inscrit ne lit pas son poste');

	}

	public function testThePageCarriesTheChoice(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription, $cDistribution] = $this->walletScene('Sacha');

		$this->connect(self::USER);

		$this->assertEquals(['Distribution::canceledNotified', 2], $this->cancelSuccess([$this->nth($cDistribution, 4)], ['notify' => '1']), 'l\'annulation prévenue ne compte pas l\'e-mail de l\'adhérent et celui du producteur');
		$this->assertEquals(['Distribution::canceledCollectionNotified', 4], $this->cancelSuccess([$this->nth($cDistribution, 5), $this->nth($cDistribution, 6)], ['notify' => '1']), 'l\'annulation prévenue de plusieurs dates n\'écrit pas pour chacune à l\'adhérent et au producteur');
		$this->assertEquals(['Distribution::canceledCollection', 0], $this->cancelSuccess([$this->nth($cDistribution, 7)], ['notify' => '0']), 'sans le oui, l\'annulation écrit à l\'adhérent ou au producteur');

		$this->assertEquals(Distribution::CANCELED, DistributionLib::getById($this->nth($cDistribution, 4)['id'])['status'], 'la distribution prévenue n\'est pas annulée');
		$this->assertEquals(Distribution::CANCELED, DistributionLib::getById($this->nth($cDistribution, 6)['id'])['status'], 'les distributions sélectionnées ne sont pas annulées');

	}

	public function testTheSelectionOpensThePanelThatNotifies(): void {

		$batch = new DistributionUi()->getBatch();

		if($this->assertEquals(1, preg_match('/<a data-ajax="\/amap\/distribution:cancelCollection" data-ajax-method="get"[^>]*>/', $batch, $match), 'l\'annulation d\'une sélection n\'ouvre pas son panneau') === FALSE) {
			return;
		}

		$this->assertFalse(str_contains($match[0], 'data-confirm'), 'l\'annulation d\'une sélection se confirme avant d\'ouvrir son panneau');

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, , $cDistribution] = $this->walletScene('Romy');

		$this->engageOther($cDistribution, 'Gaspard', 'zztest.gaspard@example.org');

		$cDistributionSelected = new \Collection([$this->nth($cDistribution, 4), $this->nth($cDistribution, 5)]);

		$this->connect(self::USER);

		$action = $this->executePageAction('amap/distribution:cancelCollection', ['ids' => $cDistributionSelected->getIds()], 'GET');

		if($this->assertTrue($action instanceof \ViewAction, 'le panneau de la sélection ne s\'ouvre pas') === FALSE) {
			return;
		}

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$this->assertEquals(4, $data->cSubscriptionDistributionDeducted->count(), 'le panneau ne nomme pas les paniers des deux dates');

		$rows = [];

		foreach($data->cSubscriptionDistributionDeducted as $eSubscriptionDistribution) {
			$rows[] = [$eSubscriptionDistribution['eDistributionCanceled']['id'], $eSubscriptionDistribution['subscription']['customer']['firstName']];
		}

		$this->assertEquals([
			[$this->nth($cDistribution, 4)['id'], 'Gaspard'],
			[$this->nth($cDistribution, 4)['id'], 'Romy'],
			[$this->nth($cDistribution, 5)['id'], 'Gaspard'],
			[$this->nth($cDistribution, 5)['id'], 'Romy']
		], $rows, 'les rangs du panneau ne sont pas rangés par date, puis par adhérent');

		$this->assertEquals(50.0, $data->amountDeducted, 'la ligne « Total » du panneau n\'est pas la somme de ses quatre paniers à 12,50 €');

		$body = new DistributionUi()->cancelCollection($data->c, $data->cSubscriptionDistributionDeducted, $data->amountDeducted, $data->cSubscriptionDistributionFollowing, $data->cCustomerNotified, $data->cProducerNotified, $data->cCustomerUnreachable, $data->origin)->body;

		$this->assertTrue(str_contains($body, 'data-ajax-form="/amap/distribution:doCancelCollection"'), 'témoin : le panneau ne poste plus l\'annulation');
		$this->assertFalse(str_contains($body, 'data-confirm'), 'le bouton du panneau redemande une confirmation');

	}

	/**
	 * Le panneau d'une sélection sans souscription compte les permanences de chaque date, lues ensemble
	 * pour toute la sélection (`DutyLib::fillWithdrawnByDistributions()`), comme le panneau de cette
	 * date seule. Une date a deux postes et un inscrit, l'autre aucun poste.
	 */
	public function testTheSelectionWithoutSubscriptionSaysTheDutiesOfEachDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, , , , $cDistribution] = $this->scene();

		$eDistributionDuties = $this->nth($cDistribution, 4);
		$eDistributionFree = $this->nth($cDistribution, 5);

		$this->signup($this->duty($eDistributionDuties, 'Accueil', 2), $this->customer($eStructureAmap, 'Rose', email: 'zztest.rose@example.org'));
		$this->duty($eDistributionDuties, 'Rangement', 1);

		// `scene()` rend la main au producteur, et l'annulation d'une sélection est un geste du bureau.
		$this->connect(self::USER);

		$action = $this->executePageAction('amap/distribution:cancelCollection', ['ids' => [$eDistributionDuties['id'], $eDistributionFree['id']]], 'GET');

		if($this->assertTrue($action instanceof \ViewAction, 'le panneau de la sélection ne s\'ouvre pas') === FALSE) {
			return;
		}

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$this->assertEquals([0, 0], [$data->cSubscriptionDistributionDeducted->count(), $data->cSubscriptionDistributionFollowing->count()], 'une sélection sans souscription perd ou reporte des paniers');

		// Rendu sur la donnée de la route, comme la vue : `expects()` y refuse une date sans ses
		// permanences retirées.
		new DistributionUi()->cancelCollection($data->c, $data->cSubscriptionDistributionDeducted, $data->amountDeducted, $data->cSubscriptionDistributionFollowing, $data->cCustomerNotified, $data->cProducerNotified, $data->cCustomerUnreachable, $data->origin);

		$withdrawnDuties = $data->c[$eDistributionDuties['id']]['dutiesWithdrawn'];
		$withdrawnFree = $data->c[$eDistributionFree['id']]['dutiesWithdrawn'];

		$this->assertEquals(['duties' => 2, 'places' => 3, 'taken' => 1, 'notified' => 1], $withdrawnDuties, 'la date aux deux postes ne compte pas ses permanences retirées');
		$this->assertEquals(['duties' => 0, 'places' => 0, 'taken' => 0, 'notified' => 0], $withdrawnFree, 'la date sans poste compte les permanences d\'une autre date');
		$this->assertEquals($this->panelData($eDistributionDuties)->e['dutiesWithdrawn'], $withdrawnDuties, 'la date aux deux postes ne compte pas comme son panneau d\'annulation');
		$this->assertEquals($this->panelData($eDistributionFree)->e['dutiesWithdrawn'], $withdrawnFree, 'la date sans poste ne compte pas comme son panneau d\'annulation');

	}

	public function testTheConfirmationCountsTheVolunteers(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, , , , $cDistribution] = $this->scene();

		$eDistributionFree = $this->nth($cDistribution, 0);
		$eDuty = $this->duty($eDistributionFree, 'Accueil', 3);

		$this->signup($eDuty, $this->customer($eStructureAmap, 'Rose', email: 'zztest.rose@example.org'));

		$this->assertEquals(1, $this->cancelNotified($eDistributionFree), 'la confirmation ne compte pas la personne inscrite qui sera prévenue');

		$this->signup($eDuty, $this->customer($eStructureAmap, 'Hugo', email: 'zztest.hugo@example.org'));

		$this->assertEquals(2, $this->cancelNotified($eDistributionFree), 'la confirmation ne compte pas les personnes inscrites');

	}

	public function testTheConfirmationStaysBareWithoutVolunteer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[, , , , $cDistribution] = $this->scene();

		$eDistributionFree = $this->nth($cDistribution, 0);

		$this->duty($eDistributionFree, 'Accueil', 2);

		$this->assertEquals(0, $this->cancelNotified($eDistributionFree), 'la confirmation d\'une date sans inscrit compte quelqu\'un à prévenir');

	}

	/**
	 * Les personnes que la confirmation du « Annuler » de la date dépliée du calendrier du collectif
	 * compte à prévenir (`DistributionUi::getCancelConfirm()`), sur ce que sa page prépare. `NULL`
	 * quand la date ouvre le panneau ou n'offre pas le geste confirmé. Le décor ne pose aucune
	 * souscription : sans elle, aucun panneau ne s'ouvre.
	 */
	private function cancelNotified(Distribution $eDistribution): ?int {

		$this->connect(self::USER);

		$path = 'ferme/'.$eDistribution['amap']['id'].'/distributions';

		$html = $this->renderView($path, 'amap/distribution', '/ferme/{id}/distributions');

		if(preg_match('/data-ajax="\/amap\/distribution:doCancelCollection" post-ids="'.$eDistribution['id'].'" data-confirm="/', $html) === 0) {
			return NULL;
		}

		$data = $this->viewData($path);

		$eDistributionRecord = $data->eDistributionUnfolded->is($eDistribution)
			? $data->eDistributionUnfolded
			: $data->cDistributionComing[$eDistribution['id']];

		return $eDistributionRecord['dutiesWithdrawn']['notified'];

	}

	/**
	 * L'annulation par le Lib, dans l'ordre de la page, qui rend le nombre d'e-mails remis. Le panneau
	 * ne sert qu'une distribution à la fois.
	 */
	private function cancel(Distribution $eDistribution, bool $notify): int {

		$eDistributionRead = DistributionLib::getById($eDistribution['id']);
		$c = new \Collection([$eDistributionRead['id'] => $eDistributionRead]);

		DistributionLib::prepareCancelCollection($c);

		return DistributionLib::cancelCollection($c, $notify);

	}

	private function walletScene(string $firstName): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(weeks: 8, privatePrice: 12.5);

		// Sans `build()`, qui ne vérifierait ici que l'appartenance de la valeur à son enum : le décor
		// veut un état du contrat, pas le formulaire des réglages, comme `DistributionCancelDeductedTest`.
		$eContract['paymentMode'] = Contract::WALLET;
		$eContract['paymentDates'] = array_map(fn(int $days) => $this->day($days), [10, 40]);
		ContractLib::update($eContract, ['paymentMode', 'paymentDates']);

		$this->tune($eContract, ['absence' => Contract::DEDUCT]);

		$eCustomer = $this->customer($eStructureAmap, $firstName, email: 'zztest.'.strtolower($firstName).'@example.org');

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$eContract = ContractLib::getById($eContract['id'], Contract::getSelection());

		$this->sceneAmap = $eStructureAmap;
		$this->sceneContract = $eContract;
		$this->sceneProduct = $eProduct;
		$this->scenePoint = $ePoint;

		return [$eContract, $eSubscription, $cDistribution, \selling\CustomerLib::getById($eCustomer['id'])];

	}

	private function engageOther(\Collection $cDistribution, string $firstName, string $email): Subscription {
		return $this->engage($this->sceneAmap, $this->sceneContract, $this->customer($this->sceneAmap, $firstName, email: $email), $this->sceneProduct, $this->scenePoint, $cDistribution);
	}

	/**
	 * Le succès de l'annulation par sa page et le nombre d'e-mails qu'il dit, `0` quand il ne les compte
	 * pas.
	 *
	 * @return array{string, int}
	 */
	private function cancelSuccess(array $distributions, array $post): array {

		$this->connect(self::USER);

		$action = $this->executePageAction('amap/distribution:doCancelCollection', ['ids' => array_map(fn(Distribution $eDistribution) => $eDistribution['id'], $distributions)] + $post);

		if(($action instanceof \ReloadAction) === FALSE) {
			throw new \Exception('l\'annulation est refusée ('.($action === NULL ? 'aucune action' : get_class($action)).')');
		}

		$fqn = new \ReflectionProperty(\ReloadAction::class, 'fqn')->getValue($action);

		return [$fqn, str_ends_with($fqn, 'Notified') ? new \ReflectionProperty(\ReloadAction::class, 'options')->getValue($action)['sent'] : 0];

	}

	/** Ce que l'écran des distributions du bureau lit, par sa page. */
	private function screenData(): \stdClass {

		$this->connect(self::USER);

		$action = $this->executePageAction('ferme/'.$this->sceneAmap['id'].'/distributions', [], 'GET');

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	/** Ce que le panneau d'annulation du bureau lit, par sa page. */
	private function panelData(Distribution $eDistribution): \stdClass {

		$this->connect(self::USER);

		$action = $this->executePageAction('amap/distribution:cancel', ['id' => $eDistribution['id']], 'GET');

		if(($action instanceof \ViewAction) === FALSE) {
			throw new \Exception('le panneau ne s\'ouvre pas ('.($action === NULL ? 'aucune action' : get_class($action)).')');
		}

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	private function duty(Distribution $eDistribution, string $name, int $places): Duty {

		$eDuty = new Duty([
			'distribution' => $eDistribution,
			'name' => $name,
			'places' => $places
		]);

		DutyLib::create($eDuty);

		return DutyLib::getById($eDuty['id']);

	}

	private function signup(Duty $eDuty, \selling\Customer $eCustomer): void {

		$eVolunteer = VolunteerLib::getNew($eDuty);
		$eVolunteer['customer'] = $eCustomer;

		VolunteerLib::create($eVolunteer);

	}

	private function withYear(Distribution $eDistribution): Distribution {

		$eDistributionRead = DistributionLib::getById($eDistribution['id']);
		DistributionLib::fillWithYear(new \Collection([$eDistributionRead]));

		return $eDistributionRead;

	}

}
?>
