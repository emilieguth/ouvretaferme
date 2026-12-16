<?php
namespace amap;

/**
 * L'invitation à partager une souscription, ouverte par l'invité après que la souscription a cessé
 * de pouvoir se partager depuis l'envoi.
 *
 * Ce qui s'y prouve, l'AMAP fermée étant éprouvée par `SubscriptionAmapClosedTest` :
 * 1. la souscription arrêtée par son titulaire, l'arrêt accepté par le producteur : l'invitation ne
 *    s'accepte plus, la page ne propose pas de l'accepter, et l'invité la refuse encore ;
 * 2. le producteur retiré de l'AMAP, la souscription gardée : de même ;
 * 3. la souscription arrivée à sa fin avant l'échéance du lien : de même.
 *
 * Décor : `SubscriptionFixtureTest`, la souscription d'Agathe reliée au compte salarié du décor ;
 * l'invité est le compte producteur, déjà adhérent par sa fiche Basile, pour que seule la
 * souscription décide.
 *
 * Lancement : dev/test package=amap file=SubscriptionInvitationStopped
 */
class SubscriptionInvitationStoppedTest extends SubscriptionFixtureTest {

	private array $devSendOnly = [];

	public function setUp(): void {

		parent::setUp();

		// Aucun courriel réel : l'invitation et l'arrêt passent par `SendLib`.
		$this->devSendOnly = \mail\MailSetting::$devSendOnly;
		\mail\MailSetting::$devSendOnly = [];

	}

	public function tearDown(): void {

		\mail\MailSetting::$devSendOnly = $this->devSendOnly;

		parent::tearDown();

	}

	public function testAStoppedSubscriptionNoLongerShares(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eSubscription, $eSubscriptionInvitation] = $this->invitationScene();

		$this->connect($this->userEmployee);

		$eDistribution = $this->nth(SubscriptionRequestLib::getNewStop($this->read($eSubscription))['cDistributionOpen'], 1);

		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/subscriptionRequest:doCreate', ['subscription' => $eSubscription['id'], 'type' => SubscriptionRequest::STOP, 'distribution' => $eDistribution['id']]), 'témoin : l\'arrêt du titulaire est refusé');

		$eSubscriptionRequest = SubscriptionRequestLib::getWaitingBySubscription($eSubscription);

		$this->connect($this->userProducer);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscriptionRequest:doAccept', ['id' => $eSubscriptionRequest['id']]), 'témoin : l\'accord du producteur est refusé');
		$this->assertEquals(Subscription::CANCELED, $this->read($eSubscription)['status'], 'témoin : l\'arrêt accepté ne résilie pas');

		$this->assertOnlyDeclinable($eStructureAmap, $eSubscription, $eSubscriptionInvitation, 'la souscription arrêtée');

	}

	public function testARetiredProducerNoLongerShares(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eSubscription, $eSubscriptionInvitation] = $this->invitationScene();

		// Le bureau retire le producteur en gardant la souscription, qu'il livre jusqu'à sa fin.
		$this->connect(self::USER);

		$action = $this->executePageAction('amap/producer:doArchive', ['id' => $eSubscription['contract']['producer']['id'], 'origin' => 'producer', 'leave' => [$eSubscription['id'] => CustomerLib::LEAVE_KEEP]]);

		$this->assertEquals(\RedirectAction::class, $action === NULL ? NULL : get_class($action), 'témoin : le retrait du producteur est refusé');
		$this->assertEquals(Subscription::SIGNED, $this->read($eSubscription)['status'], 'témoin : la souscription gardée n\'est plus signée');

		$this->assertOnlyDeclinable($eStructureAmap, $eSubscription, $eSubscriptionInvitation, 'le producteur retiré');

	}

	public function testAnEndedSubscriptionNoLongerShares(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		// Invitée le jour de sa dernière distribution, la souscription est finie le lendemain, quand le
		// lien vaut encore.
		[$eStructureAmap, $eSubscription, $eSubscriptionInvitation] = $this->invitationScene(weeks: 1, onLastDay: TRUE);

		$this->setClock(new \DateTimeImmutable($eSubscription['endAt'])->modify('+1 day')->format('Y-m-d').' 10:00:00');

		$this->assertTrue(SubscriptionInvitationLib::getById($eSubscriptionInvitation['id'], ['status', 'expiresAt'])->isSent(), 'témoin : le lien a expiré avec la souscription');

		$this->assertOnlyDeclinable($eStructureAmap, $eSubscription, $eSubscriptionInvitation, 'la souscription terminée');

	}

	/**
	 * La page du lien ne propose plus d'accepter, et l'acceptation postée depuis une page restée
	 * ouverte est refusée sans faire entrer l'invité dans le partage. Le refus de l'invité, lui,
	 * aboutit : il ne prend aucun engagement, et l'invitation quitte ses invitations en attente.
	 */
	private function assertOnlyDeclinable(\structure\Structure $eStructureAmap, Subscription $eSubscription, SubscriptionInvitation $eSubscriptionInvitation, string $case): void {

		$path = 'amap/'.$eStructureAmap['id'].'/partager';
		$token = $eSubscriptionInvitation['token'];

		$this->connect($this->userProducer);

		$eSubscriptionInvitationRead = SubscriptionInvitationLib::getByToken($eStructureAmap, $token);

		$this->assertFalse($eSubscriptionInvitationRead->acceptAnswer(), 'avec '.$case.', l\'invitation s\'accepte encore');
		$this->assertFalse($this->viewData($path, ['token' => $token])->answerable, 'avec '.$case.', la page propose encore d\'accepter');

		[$result] = $this->executePage($path.'/:doAccept', ['token' => $token]);

		$this->assertEquals(\FailAction::class, $result, 'avec '.$case.', l\'acceptation n\'est pas refusée');
		$this->assertTrue(SubscriptionLib::getById($eSubscription['id'], ['customerSecond'])['customerSecond']->empty(), 'avec '.$case.', l\'invité est devenu second adhérent');
		$this->assertEquals(SubscriptionInvitation::SENT, SubscriptionInvitationLib::getById($eSubscriptionInvitation['id'], ['status'])['status'], 'avec '.$case.', l\'invitation a changé d\'état');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage($path.'/:doDecline', ['token' => $token]), 'avec '.$case.', l\'invité ne peut plus refuser');
		$this->assertEquals(SubscriptionInvitation::DECLINED, SubscriptionInvitationLib::getById($eSubscriptionInvitation['id'], ['status'])['status'], 'avec '.$case.', l\'invitation refusée n\'est pas refusée');

	}

	/**
	 * La souscription signée d'Agathe, et l'invitation qu'elle envoie au compte producteur, adhérent
	 * par sa fiche Basile. `$onLastDay` l'envoie le jour où la souscription finit.
	 */
	private function invitationScene(int $weeks = 20, bool $onLastDay = FALSE): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(weeks: $weeks);

		$eCustomer = $this->customer($eStructureAmap, 'Agathe', $this->getUser($this->userEmployee));
		$this->customer($eStructureAmap, 'Basile', $this->getUser($this->userProducer));

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		if($onLastDay) {
			$this->setClock($this->read($eSubscription)['endAt'].' 10:00:00');
		}

		$this->connect($this->userEmployee);

		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/subscriptionInvitation:doCreate', [
			'subscription' => $eSubscription['id'],
			'email' => self::EMAIL_PRODUCER,
			'pickup' => SubscriptionInvitation::ALTERNATE
		]), 'témoin : l\'invitation du titulaire est refusée');

		$eSubscriptionInvitation = SubscriptionInvitationLib::getRunningBySubscription($eSubscription);

		$this->connect($this->userProducer);

		$this->assertTrue($this->viewData('amap/'.$eStructureAmap['id'].'/partager', ['token' => $eSubscriptionInvitation['token']])->answerable, 'témoin : l\'invité ne peut pas répondre avant l\'arrêt');

		return [$eStructureAmap, $this->read($eSubscription), $eSubscriptionInvitation];

	}

	private function read(Subscription $eSubscription): Subscription {
		return SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());
	}

}
?>
