<?php
namespace amap;

/**
 * Le producteur annule sa livraison d'une date (G9-21 T1, arbitrages H2, H3, H4 et H9). Le
 * report de livraison est retiré (décidé le 2026-11-22) : le geste déduit toujours.
 *
 * Ce qui s'y prouve :
 * 1. le panneau compte les adhérents de la date, et nomme qui reçoit l'e-mail et l'adhérent sans
 *    adresse qu'il n'atteint pas ;
 * 2. une date d'accueil encore postée, par un panneau ouvert avant le retrait, ne reporte rien : la
 *    livraison est annulée et le panier déduit ;
 * 3. la déduction sort le panier du montant, retire le producteur de la feuille de la date et
 *    l'accueil de l'adhérent le dit ;
 * 4. le producteur qui annule sa livraison et le bureau qui annule la distribution déduisent de
 *    même, par la même suite (`DistributionLib::deductCollection()`) ;
 * 5. un second geste lu avant le premier se refuse sans rien écrire ;
 * 6. deux processus qui verrouillent la même livraison s'attendent, et le geste du producteur attend
 *    celui du bureau sur la distribution, puis sur une autre date de la même AMAP, dans les deux
 *    ordres ;
 * 7. un geste du producteur lu avant que le bureau annule la distribution se refuse en le disant ;
 * 8. un e-mail part par adhérent engagé et un au bureau, au nom du collectif, et dit la déduction
 *    sans aucune somme ;
 * 9. le panneau montre le tableau des déductions du bureau, ses rangs par adhérent et leur total, et
 *    compte les prévenus quand ce sont les adhérents du tableau, les nomme sinon, et ne répète pas
 *    sur chaque rang le seul contrat que nomme déjà le sous-titre ;
 * 10. le panneau rouvert sur une livraison close, par ce geste ou par le bureau, mène à la fiche de
 *    l'AMAP du producteur, et une adresse sans livraison reste introuvable ;
 * 11. les routes de la date proposée au producteur, de ses réponses et de sa déduction par le bureau
 *     ne mènent plus nulle part.
 *
 * Aucun courriel ne part : `MailSetting::$devSendOnly` est vidé, et `SendLib::send()` rend la main
 * en dev pour toute adresse qui n'y est pas.
 *
 * Décor : `SubscriptionFixtureTest`, une saison réglée par la cagnotte en déduction. Les courses de
 * verrou jouent sur le décor semé pour elles (`seedRace()`).
 *
 * Lancement : dev/test package=amap file=DistributionHolderCancel
 */
class DistributionHolderCancelTest extends SubscriptionFixtureTest {

	private \structure\Structure $sceneAmap;
	private \product\Product $sceneProduct;
	private \shop\Point $scenePoint;

	public function init(): void {

		parent::init();

		$this->seedRace();

		\mail\MailSetting::$devSendOnly = [];

	}

	public function testThePanelCountsTheCustomersAndWhoIsNotified(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, , $cDistribution, $eCustomer] = $this->walletScene('Camille');

		$eSubscriptionUnreachable = $this->engageOther($eContract, $cDistribution, 'Anatole');

		$eDistributionHolder = $this->read($eContract, $this->nth($cDistribution, 3));

		$this->assertEquals(2, $eDistributionHolder['customers'], 'le panneau ne compte pas les adhérents de la date');
		$this->assertEquals([$eCustomer['id']], $eDistributionHolder['cCustomerNotified']->getIds(), 'le panneau ne nomme pas l\'adhérent qui reçoit l\'e-mail');
		$this->assertEquals([$eSubscriptionUnreachable['customer']['id']], $eDistributionHolder['cCustomerUnreachable']->getIds(), 'le panneau ne nomme pas l\'adhérent sans adresse, que l\'e-mail n\'atteint pas');

	}

	/**
	 * Le panneau compte les adhérents, pas leurs souscriptions : l'adhérent qui a une seconde
	 * souscription au contrat, ici d'une formule à quantité libre, compte une fois.
	 */
	public function testThePanelCountsTheCustomersNotTheSubscriptions(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, , $cDistribution, $eCustomer] = $this->walletScene('Camille');

		$eCatalog = ContractProductLib::getByContract($eContract)->first()['catalog'];
		$eProductFree = $this->product(2.0);

		$this->offer($eCatalog, $eProductFree);
		$this->line($eContract, $eProductFree, $eCatalog, NULL);

		$input = $this->post($eContract, $eCustomer, $eProductFree, $this->scenePoint, $cDistribution->getIds());
		$input['number'] = '3';

		SubscriptionLib::sign($this->subscribe($this->sceneAmap, $eContract, $input), $this->consent());

		$eDistribution = $this->nth($cDistribution, 3);

		$eDistributionHolder = $this->read(ContractLib::getById($eContract['id'], Contract::getSelection()), $eDistribution);

		$this->assertEquals(2, $eDistributionHolder['cSubscriptionDistributionEngaged']->count(), 'témoin : l\'annulation ne retire pas les deux souscriptions de l\'adhérente');
		$this->assertEquals(1, $eDistributionHolder['customers'], 'le panneau compte deux fois l\'adhérente qui a deux souscriptions ce jour-là');

	}

	public function testAPostedHostIsIgnored(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription, $cDistribution] = $this->walletScene('Lea');

		$eDistribution = $this->nth($cDistribution, 3);

		$due = $this->due($eSubscription);

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/index:doCancelDelivery', $this->input($eContract, $eDistribution) + ['postponedTo' => $this->nth($cDistribution, 4)['id'], 'message' => 'Grêle sur les serres.']),
			'l\'annulation est refusée'
		);

		$eDistributionHolder = $this->holder($eContract, $eDistribution);

		$this->assertEquals([DistributionHolder::CANCELED, 'Grêle sur les serres.'], [$eDistributionHolder['status'], $eDistributionHolder['message']], 'la livraison n\'est pas annulée avec son mot');
		$this->assertTrue($this->lineOf($eSubscription, $eDistribution)['postponedTo']->empty(), 'le panier part à la date postée');
		$this->assertEquals(round($due - 12.5, 2), $this->due($eSubscription), 'le panier n\'est pas déduit');

	}

	/**
	 * Le producteur qui annule sa livraison et le bureau qui annule la distribution passent par la même
	 * suite (`DistributionLib::deductCollection()`). Deux adhérents ont chacun reporté sur une date le
	 * panier de la précédente par leur absence : le producteur annule sa livraison de la première date,
	 * le bureau la seconde distribution, et chaque souscription perd le même montant, son panier de la
	 * date prend le même état, et son panier reporté part à la date d'après.
	 */
	public function testTheProducerAndTheBureauDeductTheSame(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscriptionProducer, $cDistribution] = $this->walletScene('Pierre');

		$eSubscriptionBureau = $this->engageOther($eContract, $cDistribution, 'Pia');

		$this->tune($eContract, ['absence' => Contract::POSTPONE]);

		$distributions = array_values($cDistribution->getIds());
		$results = [];

		foreach(['producer' => [$eSubscriptionProducer, 3], 'bureau' => [$eSubscriptionBureau, 6]] as $by => [$eSubscription, $position]) {

			$eDistributionOrigin = $this->nth($cDistribution, $position);
			$eDistribution = $this->nth($cDistribution, $position + 1);

			$this->connect($this->userProducer);

			SubscriptionDistributionLib::absent($this->fullLineOf($eSubscription, $eDistributionOrigin), ['postponedTo' => (string)$eDistribution['id']]);

			$due = $this->due($eSubscription);

			if($by === 'producer') {
				$this->cancel($eContract, $eDistribution, ['message' => '']);
			} else {
				$this->connect(self::USER);
				$this->cancelByBureau($eDistribution);
			}

			$eSubscriptionDistribution = $this->lineOf($eSubscription, $eDistribution);
			$eSubscriptionDistributionHosted = $this->lineOf($eSubscription, $eDistributionOrigin);

			$results[$by] = [
				round($due - $this->due($eSubscription), 2),
				$eSubscriptionDistribution['status'],
				$eSubscriptionDistributionHosted['status'],
				array_search($eSubscriptionDistributionHosted['postponedTo']['id'], $distributions, TRUE) - $position
			];

		}

		$this->assertEquals([12.5, SubscriptionDistribution::KEPT, SubscriptionDistribution::ABSENT, 2], $results['bureau'], 'témoin : l\'annulation du bureau ne déduit pas le panier de la date, ou ne fait pas suivre le panier reporté à la date d\'après');
		$this->assertEquals($results['bureau'], $results['producer'], 'le producteur et le bureau ne déduisent pas de même');

	}

	/**
	 * Le producteur lit ce que chaque souscription perd avant de cliquer, dans le tableau du panneau
	 * du bureau (contre-recette de G9-21, O5) : les deux écrans d'un même mécanisme disent les mêmes
	 * chiffres.
	 */
	public function testThePanelSaysWhatTheDeductionRemoves(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription, $cDistribution] = $this->walletScene('Rose');

		$eSubscriptionOther = $this->engageOther($eContract, $cDistribution, 'Anatole');

		$eDistribution = $this->nth($cDistribution, 5);

		$eDistributionHolder = $this->read($eContract, $eDistribution);
		$cSubscriptionDistributionDeducted = $eDistributionHolder['cSubscriptionDistributionDeducted'];

		$amounts = [];

		foreach($cSubscriptionDistributionDeducted as $eSubscriptionDistribution) {
			$amounts[$eSubscriptionDistribution['subscription']['id']] = $eSubscriptionDistribution['amountDeducted'];
		}

		// Anatole s'engage après Rose et passe devant elle : les rangs suivent l'ordre des noms.
		$this->assertEquals([$eSubscriptionOther['id'] => 12.5, $eSubscription['id'] => 12.5], $amounts, 'le panneau ne dit pas le panier que chaque souscription perd, ou ne range pas ses rangs par adhérent');
		$this->assertEquals(25.0, $eDistributionHolder['amountDeducted'], 'la ligne « Total » du panneau n\'est pas la somme de ses rangs');
		$this->assertTrue($eDistributionHolder['notifiedAreDeducted'], 'les adhérents prévenus, avec celui qu\'aucun e-mail n\'atteint, sont ceux du tableau, et le panneau ne le voit pas');
		$this->assertFalse($eDistributionHolder['withContract'], 'le seul contrat de la date, déjà au sous-titre, se répète sur chaque rang');

	}

	/** Deux contrats à la date : chaque rang du tableau garde le sien, que le sous-titre ne rattache à personne. */
	public function testTheRowsNameTheirContractWhenThereAreTwo(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, , $cDistribution] = $this->walletScene('Rose');

		$eContractOther = $this->contractOther($this->sceneAmap, $eContract, $cDistribution, $this->sceneProduct);

		// Sans `build()`, pour la même raison que `walletScene()` : le décor veut l'état du premier
		// contrat sur le second, pas le formulaire des réglages.
		$this->tune($eContractOther, [
			'paymentMode' => Contract::WALLET,
			'paymentDates' => $eContract['paymentDates'],
			'absence' => Contract::DEDUCT
		]);

		$this->engageOther($eContractOther, $cDistribution, 'Anatole');

		$eDistributionHolder = $this->read($eContract, $this->nth($cDistribution, 5));

		$this->assertEquals(2, $eDistributionHolder['cSubscriptionDistributionDeducted']->count(), 'le décor ne déduit pas un panier de chaque contrat');
		$this->assertTrue($eDistributionHolder['withContract'], 'deux contrats à la date, et les rangs ne disent plus lequel chaque panier perd');

	}

	/**
	 * Un tableau et des prévenus qui ne nomment pas les mêmes adhérents font nommer les prévenus :
	 * compter cacherait lequel manque. L'écart se fabrique ici en retirant l'une des listes.
	 */
	public function testThePanelNamesTheNotifiedWhenTheTableDiffers(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, , $cDistribution] = $this->walletScene('Rose');

		$this->engageOther($eContract, $cDistribution, 'Anatole');

		$eDistributionHolder = $this->read($eContract, $this->nth($cDistribution, 5));

		$cSubscriptionDistributionDeducted = $eDistributionHolder['cSubscriptionDistributionDeducted'];
		$cCustomerNotified = $eDistributionHolder['cCustomerNotified'];
		$cCustomerUnreachable = $eDistributionHolder['cCustomerUnreachable'];

		$this->assertTrue(DistributionHolderLib::isNotifiedAsDeducted($cSubscriptionDistributionDeducted, $cCustomerNotified, $cCustomerUnreachable), 'les mêmes adhérents des deux côtés ne se reconnaissent pas');
		$this->assertFalse(DistributionHolderLib::isNotifiedAsDeducted($cSubscriptionDistributionDeducted, $cCustomerNotified, new \Collection()), 'un panier déduit dont l\'adhérent n\'est pas prévenu passe pour prévenu');
		$this->assertFalse(DistributionHolderLib::isNotifiedAsDeducted(new \Collection(), $cCustomerNotified, $cCustomerUnreachable), 'un adhérent prévenu sans panier déduit passe pour nommé au tableau');

	}

	public function testCancelDeductsTheBasket(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription, $cDistribution, $eCustomer] = $this->walletScene('Hugo');

		$eDistribution = $this->nth($cDistribution, 5);

		$due = $this->due($eSubscription);

		$sent = $this->cancel($eContract, $eDistribution, ['message' => '']);

		$this->assertEquals(2, $sent, 'un e-mail ne part pas à l\'adhérent qui a une adresse et un au bureau');

		$this->assertEquals(DistributionHolder::CANCELED, $this->holder($eContract, $eDistribution)['status'], 'la livraison n\'est pas annulée');

		$this->assertEquals(round($due - 12.5, 2), $this->due($eSubscription), 'le panier déduit reste dans ce que la souscription doit');
		$this->assertTrue($this->sheetProducers($eDistribution)->find(fn(Producer $e) => $e->is($eContract['producer']))->empty(), 'la feuille nomme encore le producteur qui ne livre pas');

		$this->setClock($this->getDeliveryDate($eDistribution).' 08:00:00');

		// La date sort du contrat : l'accueil passe à la suivante, comme pour une distribution annulée.
		$this->assertEquals($this->nth($cDistribution, 6)['id'], $this->home($eCustomer)['id'], 'l\'accueil annonce encore la date que le producteur ne livre pas');

	}

	public function testASecondGestureReadBeforeTheFirstIsRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription, $cDistribution] = $this->walletScene('Noe');

		$eDistribution = $this->nth($cDistribution, 5);

		$eDistributionHolderFirst = $this->read($eContract, $eDistribution);
		$eDistributionHolderSecond = $this->read($eContract, $eDistribution);

		DistributionHolderLib::cancelDelivery($eDistributionHolderFirst, ['message' => '']);

		$states = \ModuleModel::getTransactionStates();

		$fail = $this->failOf(fn() => DistributionHolderLib::cancelDelivery($eDistributionHolderSecond, ['message' => '']));

		$this->assertEquals('DistributionHolder::status.changed', $fail, 'le second geste n\'est pas refusé');
		$this->assertEquals($states, \ModuleModel::getTransactionStates(), 'le refus du second geste laisse une transaction ouverte');
		$this->assertEquals(DistributionHolder::CANCELED, $this->holder($eContract, $eDistribution)['status'], 'le premier geste n\'est pas écrit');

	}

	/**
	 * Le verrou que le geste prend avant d'écrire, éprouvé par une course réelle
	 * (`assertWaitsForTheLock()`) : une livraison du décor des courses, que le processus à part voit validée,
	 * le second geste se verrouillant dans la transaction du test, qui le défait.
	 */
	public function testTwoProcessesWaitForTheLock(): void {

		if($this->assertRace() === FALSE) {
			return;
		}

		$eDistributionHolder = $this->raceHolder();

		if($eDistributionHolder->empty()) {
			return;
		}

		$this->assertWaitsForTheLock($this->lockProducer($eDistributionHolder), $this->lockProducerHere($eDistributionHolder), 'deux gestes du producteur, le second n\'attend pas le verrou du premier');

	}

	/**
	 * Le geste du producteur contre celui du bureau, qui ne verrouille que la distribution
	 * (`DistributionLib::cancelCollection()`, `restoreCollection()`) : chacun attend l'autre, quel
	 * que soit celui qui verrouille le premier. Une méthode par ordre, la transaction du test gardant
	 * le verrou qu'elle a pris jusqu'à sa fin.
	 */
	public function testTheProducerWaitsForTheBureau(): void {

		if($this->assertRace() === FALSE) {
			return;
		}

		$eDistributionHolder = $this->raceHolder();

		if($eDistributionHolder->empty()) {
			return;
		}

		$this->assertWaitsForTheLock(
			'\\amap\\Distribution::model()->select("id")->whereId('.$eDistributionHolder['distribution']['id'].')->getForUpdate();',
			$this->lockProducerHere($eDistributionHolder),
			'le producteur après le bureau, le second n\'attend pas le verrou du premier'
		);

	}

	public function testTheBureauWaitsForTheProducer(): void {

		if($this->assertRace() === FALSE) {
			return;
		}

		$eDistributionHolder = $this->raceHolder();

		if($eDistributionHolder->empty()) {
			return;
		}

		$this->assertWaitsForTheLock(
			$this->lockProducer($eDistributionHolder),
			fn() => Distribution::model()->select('id')->whereId($eDistributionHolder['distribution']['id'])->getForUpdate(),
			'le bureau après le producteur, le second n\'attend pas le verrou du premier'
		);

	}

	/**
	 * Le geste du producteur sur une date contre celui du bureau sur une autre date de la même AMAP :
	 * chacun peut déplacer les sommes vers le jour que l'autre annule, et le verrou de l'AMAP les fait
	 * s'attendre, dans les deux ordres (relecture de G9-21, E3).
	 */
	public function testTheProducerWaitsForTheBureauOnAnotherDate(): void {

		if($this->assertRace() === FALSE) {
			return;
		}

		$eDistributionHolder = $this->raceHolder();
		$eDistributionOther = $this->otherDate($eDistributionHolder);

		if($eDistributionOther->empty()) {
			return;
		}

		$this->assertWaitsForTheLock(
			'\\amap\\DistributionLib::lockForCancelCollection(\\amap\\DistributionLib::getByIds(['.$eDistributionOther['id'].']));',
			$this->lockProducerHere($eDistributionHolder),
			'le producteur après le bureau sur une autre date, le second n\'attend pas le verrou du premier'
		);

	}

	public function testTheBureauWaitsForTheProducerOnAnotherDate(): void {

		if($this->assertRace() === FALSE) {
			return;
		}

		$eDistributionHolder = $this->raceHolder();
		$eDistributionOther = $this->otherDate($eDistributionHolder);

		if($eDistributionOther->empty()) {
			return;
		}

		$this->assertWaitsForTheLock(
			$this->lockProducer($eDistributionHolder),
			fn() => DistributionLib::lockForCancelCollection(DistributionLib::getByIds([$eDistributionOther['id']])),
			'le bureau après le producteur sur une autre date, le second n\'attend pas le verrou du premier'
		);

	}

	public function testADistributionCanceledByTheBureauIsSaid(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, , $cDistribution] = $this->walletScene('Lou');

		$eDistribution = $this->nth($cDistribution, 5);

		$eDistributionHolder = $this->read($eContract, $eDistribution);

		$cDistributionCanceled = DistributionLib::getByIds([$eDistribution['id']]);

		DistributionLib::prepareCancelCollection($cDistributionCanceled);
		DistributionLib::cancelCollection($cDistributionCanceled);

		$states = \ModuleModel::getTransactionStates();

		$fail = $this->failOf(fn() => DistributionHolderLib::cancelDelivery($eDistributionHolder, ['message' => '']));

		$this->assertEquals('DistributionHolder::status.distributionCanceled', $fail, 'le refus ne dit pas que le bureau a annulé la distribution');
		$this->assertEquals($states, \ModuleModel::getTransactionStates(), 'le refus sur une distribution annulée laisse une transaction ouverte');
		$this->assertEquals(DistributionHolder::ACTIVE, $this->holder($eContract, $eDistribution)['status'], 'le refus a écrit la livraison');

	}

	/**
	 * Le panneau ouvert seul se recharge sur sa propre adresse après le geste, et se rouvre par F5, un
	 * lien gardé ou un second onglet. Chaque façon de clore la livraison y passe : l'annulation du
	 * producteur et celle de la distribution par le bureau.
	 */
	public function testAClosedDeliveryLeadsThePanelToTheAmap(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, , $cDistribution] = $this->walletScene('Noe');

		$urlAmap = ListUi::urlAmap($eContract['producer']['producer'], $eContract['producer']);
		$panel = fn(Distribution $eDistribution) => $this->redirection('amap/index:cancelDelivery', $this->input($eContract, $eDistribution), 'GET');

		$eDistributionCanceled = $this->nth($cDistribution, 6);
		$this->executePage('amap/index:doCancelDelivery', $this->input($eContract, $eDistributionCanceled) + ['message' => '']);

		$this->assertEquals(DistributionHolder::CANCELED, $this->holder($eContract, $eDistributionCanceled)['status'], 'le décor n\'annule pas la livraison');
		$this->assertEquals($urlAmap, $panel($eDistributionCanceled), 'le panneau d\'une livraison annulée ne mène pas à la fiche');

		$eDistributionBureauCanceled = $this->nth($cDistribution, 8);
		$this->cancelByBureau($eDistributionBureauCanceled);

		$this->assertEquals($urlAmap, $panel($eDistributionBureauCanceled), 'le panneau d\'une distribution annulée par le bureau ne mène pas à la fiche');

		$this->assertEquals(
			\NotExistsAction::class,
			$this->redirection('amap/index:cancelDelivery', ['distribution' => ''] + $this->input($eContract, $eDistributionCanceled), 'GET')[0],
			'une adresse sans livraison n\'est plus introuvable'
		);

	}

	/**
	 * Les gestes de la date proposée au producteur (l'accord, le refus, une autre date) et sa déduction
	 * par le bureau sont retirés avec leur page : un lien gardé ou un formulaire ouvert avant le retrait
	 * ne trouve rien.
	 */
	public function testTheRoutesOfTheProposalAreGone(): void {

		$routes = ['refuse' => 'GET', 'propose' => 'GET', 'doAccept' => 'POST', 'doRefuse' => 'POST', 'doPropose' => 'POST', 'doDeduct' => 'POST'];
		$resolved = [];

		foreach($routes as $route => $method) {
			$resolved[$route] = \Page::resolve('amap/distributionHolder:'.$route, $method);
		}

		$this->assertEquals(array_fill_keys(array_keys($routes), ['error', '404']), $resolved, 'une route de la date proposée répond encore');

	}

	public function testTheMailsSayTheGesture(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, , $cDistribution, $eCustomer] = $this->walletScene('Rose');

		$eDistributionHolder = $this->read($eContract, $this->nth($cDistribution, 3));
		$eDistributionHolder['message'] = 'Grêle sur les serres.';
		$eDistributionHolder['status'] = DistributionHolder::CANCELED;

		$eStructureProducer = $this->getStructure($eContract['producer']['producer']['id']);

		[$title, $text] = MailUi::getDeliveryCanceledMail($this->sceneAmap, $eStructureProducer, $eDistributionHolder, TRUE, new \Collection(), $eCustomer);

		$this->assertTrue(str_contains($title, $eStructureProducer['name']), 'l\'objet ne nomme pas le producteur : '.$title);
		$this->assertTrue(str_contains($text, 'Grêle sur les serres.'), 'l\'e-mail ne porte pas le mot du producteur');
		$this->assertTrue(str_contains($text, \Lime::getUrl().HomeUi::urlDistribution($this->sceneAmap).'?date='), 'l\'e-mail de l\'adhérent ne mène pas à sa distribution');

		[, $textBureau] = MailUi::getDeliveryCanceledMail($this->sceneAmap, $eStructureProducer, $eDistributionHolder, TRUE, new \Collection());

		$this->assertFalse(str_contains($textBureau, \Lime::getUrl().HomeUi::urlDistribution($this->sceneAmap).'?date='), 'la copie du bureau mène à une distribution d\'adhérent');

	}

	/**
	 * Une saison réglée par la cagnotte en déduction, et une souscription signée par un adhérent qui a une
	 * adresse.
	 */
	private function walletScene(string $firstName): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(weeks: 12, privatePrice: 12.5);

		// Sans `build()`, qui ne vérifierait ici que l'appartenance de la valeur à son enum : le décor
		// veut un état du contrat, pas le formulaire des réglages, comme `DistributionCancelDeductedTest`.
		$eContract['paymentMode'] = Contract::WALLET;
		$eContract['paymentDates'] = array_map(fn(int $days) => $this->day($days), [10, 40]);
		ContractLib::update($eContract, ['paymentMode', 'paymentDates']);

		$this->tune($eContract, ['absence' => Contract::DEDUCT]);

		$eCustomer = $this->customer($eStructureAmap, $firstName);

		// Seul un adhérent qui a une adresse est prévenu du geste. Écrite sans `build()` (dispense des
		// tests, CLAUDE.md) : `build()` ne vérifierait que la forme d'une adresse que le décor choisit, et
		// ce test éprouve l'envoi, pas la saisie. `oldEmail` est posé parce que `CustomerLib::update()`
		// le lit pour synchroniser les contacts (`ContactLib::synchronizeCustomerEmail()`).
		$eCustomer = \selling\CustomerLib::getById($eCustomer['id']);
		$eCustomer['oldEmail'] = $eCustomer['email'];
		$eCustomer['email'] = 'zztest.'.strtolower($firstName).'@example.org';
		\selling\CustomerLib::update($eCustomer, ['email']);
		$eCustomer = \selling\CustomerLib::getById($eCustomer['id']);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$this->sceneAmap = $eStructureAmap;
		$this->sceneProduct = $eProduct;
		$this->scenePoint = $ePoint;

		return [ContractLib::getById($eContract['id'], Contract::getSelection()), $eSubscription, $cDistribution, $eCustomer];

	}

	private function engageOther(Contract $eContract, \Collection $cDistribution, string $firstName): Subscription {
		return $this->engage($this->sceneAmap, $eContract, $this->customer($this->sceneAmap, $firstName), $this->sceneProduct, $this->scenePoint, $cDistribution);
	}

	private function input(Contract $eContract, Distribution $eDistribution): array {

		return [
			'id' => $eContract['producer']['producer']['id'],
			'producer' => $eContract['producer']['id'],
			'distribution' => $eDistribution['id']
		];

	}

	/** La livraison telle que le panneau la lit, par sa page. */
	private function read(Contract $eContract, Distribution $eDistribution): DistributionHolder {

		$action = $this->executePageAction('amap/index:cancelDelivery', $this->input($eContract, $eDistribution), 'GET');

		if(($action instanceof \ViewAction) === FALSE) {
			throw new \Exception('le panneau ne s\'ouvre pas ('.($action === NULL ? 'aucune action' : get_class($action)).')');
		}

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)->eDistributionHolder;

	}

	private function cancel(Contract $eContract, Distribution $eDistribution, array $input): int {
		return DistributionHolderLib::cancelDelivery($this->read($eContract, $eDistribution), $input);
	}

	/** L'annulation de toute la distribution par le bureau, avec la garde de ses ventes. */
	private function cancelByBureau(Distribution $eDistribution): void {

		$cDistributionRead = DistributionLib::getByIds([$eDistribution['id']]);

		$fw = new \FailWatch();
		DistributionLib::prepareCancelCollection($cDistributionRead);
		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('annulation refusée : '.json_encode($fw->get())));

		DistributionLib::cancelCollection($cDistributionRead);

	}

	/** La ligne avec tout ce que la pose d'une absence lit. */
	private function fullLineOf(Subscription $eSubscription, Distribution $eDistribution): SubscriptionDistribution {

		return SubscriptionDistribution::model()
			->select(SubscriptionDistribution::getSelection())
			->whereSubscription($eSubscription)
			->whereDistribution($eDistribution)
			->get();

	}

	private function holder(Contract $eContract, Distribution $eDistribution): DistributionHolder {

		return DistributionHolder::model()
			->select(['status', 'message'])
			->whereProducer($eContract['producer'])
			->whereDistribution($eDistribution)
			->get();

	}

	private function lineOf(Subscription $eSubscription, Distribution $eDistribution): SubscriptionDistribution {

		return SubscriptionDistribution::model()
			->select(['status', 'postponedTo'])
			->whereSubscription($eSubscription)
			->whereDistribution($eDistribution)
			->get();

	}

	private function sheetProducers(Distribution $eDistribution): \Collection {
		return SheetLib::getProducers($this->sceneAmap, DistributionLib::getById($eDistribution['id']));
	}

	/** La distribution en tête de l'accueil de l'adhérent, préparée comme la route `/amap/{id}` la prépare. */
	private function home(\selling\Customer $eCustomer): Distribution {
		return SubscriptionDistributionLib::getHome(SubscriptionLib::getRunningByAmapAndCustomer($this->sceneAmap, $eCustomer), NULL);
	}

	/** Ce que la souscription doit sur les dates encore au contrat, comme la cagnotte le lui débite. */
	private function due(Subscription $eSubscription): float {

		$cSubscription = Subscription::model()
			->select(['id', 'unitPrice', 'number', 'paymentMode', 'invoicing', 'contract' => ['profile', 'absence', 'paymentMode', 'invoicing']])
			->whereId($eSubscription['id'])
			->getCollection(index: 'id');

		SubscriptionDistributionLib::fillAmountsBySubscriptions($cSubscription);

		return round($cSubscription[$eSubscription['id']]['amount'], 2);

	}

	/** Le nom du refus qu'un appel lève, ou NULL quand il passe. */
	private function failOf(\Closure $callback): ?string {

		try {
			$callback();
		} catch(\FailAction $e) {
			$fail = new \ReflectionProperty(\FailAction::class, 'fail')->getValue($e);
			// Le nom levé porte son paquet (`amap\…`), que les noms du test ne répètent pas.
			return is_string($fail) ? substr($fail, strpos($fail, '\\') + 1) : implode(', ', array_column($fail->format(), 0));
		}

		return NULL;

	}

	/**
	 * Une livraison du décor des courses, la plus ancienne : les processus lancés ne voient que des
	 * lignes validées, et celles que les décors du test écrivent ne le sont jamais.
	 */
	private function raceHolder(): DistributionHolder {

		$eDistributionHolder = DistributionHolder::model()
			->select(['id', 'distribution' => ['amap']])
			->whereProducer($this->raceProducer)
			->sort(['id' => SORT_ASC])
			->get();

		$this->assertDecorPresent($eDistributionHolder->notEmpty(), 'une livraison du décor des courses');

		return $eDistributionHolder;

	}

	/** Une autre distribution de l'AMAP de cette livraison, vide quand la livraison l'est. */
	private function otherDate(DistributionHolder $eDistributionHolder): Distribution {

		if($eDistributionHolder->empty()) {
			return new Distribution();
		}

		$eDistributionOther = Distribution::model()
			->select(['id'])
			->whereAmap($eDistributionHolder['distribution']['amap'])
			->whereId('!=', $eDistributionHolder['distribution'])
			->sort(['id' => SORT_ASC])
			->get();

		if($eDistributionOther->empty()) {
			$this->assertTrue(FALSE, 'l\'AMAP de la course n\'a qu\'une distribution');
		}

		return $eDistributionOther;

	}

	/** Le verrou du geste du producteur, pour le processus à part. */
	private function lockProducer(DistributionHolder $eDistributionHolder): string {
		return '\\amap\\DistributionHolderLib::lockForCancel(new \\amap\\DistributionHolder(["id" => '.$eDistributionHolder['id'].', "distribution" => new \\amap\\Distribution(["id" => '.$eDistributionHolder['distribution']['id'].', "amap" => new \\structure\\Structure(["id" => '.$eDistributionHolder['distribution']['amap']['id'].'])])]));';
	}

	/** Le même verrou, pris dans la transaction du test. */
	private function lockProducerHere(DistributionHolder $eDistributionHolder): \Closure {

		return fn() => DistributionHolderLib::lockForCancel(new DistributionHolder([
			'id' => $eDistributionHolder['id'],
			'distribution' => new Distribution([
				'id' => $eDistributionHolder['distribution']['id'],
				'amap' => $eDistributionHolder['distribution']['amap']
			])
		]));

	}

}
?>
