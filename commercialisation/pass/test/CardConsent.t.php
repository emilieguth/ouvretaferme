<?php
namespace pass;

require_once __DIR__.'/CardProviderFixture.php';

/**
 * L'enregistrement et le retrait de la carte d'un abonnement, par les routes du client (`page/card.p.php`) et par le
 * prestataire de test (`CardProviderFixture`) :
 * - seul le client connecté de l'abonnement ouvre la page et ses quatre gestes, ni un autre client ni le membre de la
 *   structure, l'abonnement se lisant depuis la vente de l'adresse ;
 * - une carte que le prestataire ne relit pas pour cet abonnement n'est pas posée ;
 * - la carte posée date l'accord et l'écrit dans l'historique de la vente ;
 * - changer de carte retire l'ancienne chez le prestataire avant de poser la nouvelle, et un retrait qui échoue refuse
 *   la nouvelle en laissant l'ancienne retirée ;
 * - retirer la carte la retire chez le prestataire, puis une autre carte peut se poser ;
 * - le producteur demande sa carte au client depuis la fiche : l'historique le dit, une demande par jour, aucune à un
 *   client sans compte ou sans adresse, ni sur un abonnement qui a déjà sa carte ;
 * - une structure dont la connexion ne débite pas une carte enregistrée, une offre réglée par la cagnotte ou un
 *   abonnement sans échéance à venir ferment l'enregistrement.
 *
 * Lancement : dev/test package=pass file=CardConsent
 */
class CardConsentTest extends PassFixtureTest {

	private \user\User $eUserOnline;

	public function setUp(): void {

		parent::setUp();

		CardProviderFixture::install();

		$this->eUserOnline = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline($this->getUser());

	}

	public function tearDown(): void {

		\user\ConnectionLib::setOnline($this->eUserOnline);

		CardProviderFixture::uninstall();

		parent::tearDown();

	}

	public function testCustomer(): void {

		$ePass = $this->subscribeBefore($this->getCustomer());

		$this->assertTrue($this->runCard($ePass, '/commande/{id}/carte', 'GET') instanceof \ViewAction, 'le client ouvre la page de la carte');

		$ePassOther = $this->subscribeBefore($this->getCustomerOther());

		$this->assertFalse($this->runCard($ePassOther, '/commande/{id}/carte', 'GET') instanceof \ViewAction, 'un autre utilisateur n\'ouvre pas la page');
		$this->assertFalse($this->runCard($ePassOther, '/commande/{id}/carte/:doSaveCard', 'POST', ['setupIntent' => 'seti_autre']) instanceof \ReloadAction);
		$this->assertEquals(NULL, $this->getPass($ePassOther)['cardExternalId'], 'ni n\'y pose une carte');
		$this->assertFalse($this->runCard($ePassOther, '/commande/{id}/carte/:doCreateSetup', 'POST') instanceof \JsonAction, 'ni n\'en ouvre l\'enregistrement');

		// Écrit sans build() : la carte du client de l'autre abonnement se pose par le formulaire du prestataire, que le test ne joue pas
		Pass::model()->update($ePassOther, ['cardExternalId' => 'seti_autre', 'cardConsentAt' => \Clock::datetime()]);

		$this->assertFalse($this->runCard($ePassOther, '/commande/{id}/carte/:doStopCard', 'POST') instanceof \ReloadAction);
		$this->assertEquals('seti_autre', $this->getPass($ePassOther)['cardExternalId'], 'ni ne retire la sienne');

		// Le membre de la structure qui gère l'abonnement n'est pas son client : il retire la carte depuis la fiche seulement
		\user\ConnectionLib::setOnline(\user\User::model()->select('id')->whereEmail(\structure\FixtureLib::AUTHOR)->get());

		$this->assertFalse($this->runCard($ePassOther, '/commande/{id}/carte', 'GET') instanceof \ViewAction, 'le membre n\'ouvre pas la page du client');
		$this->assertFalse($this->runCard($ePassOther, '/commande/{id}/carte/:doCreateSetup', 'POST') instanceof \JsonAction);
		$this->assertFalse($this->runCard($ePassOther, '/commande/{id}/carte/:doSaveCard', 'POST', ['setupIntent' => 'seti_membre']) instanceof \ReloadAction);
		$this->assertFalse($this->runCard($ePassOther, '/commande/{id}/carte/:doStopCard', 'POST') instanceof \ReloadAction);
		$this->assertEquals('seti_autre', $this->getPass($ePassOther)['cardExternalId']);
		$this->assertEquals([], CardProviderFixture::$forgets);

	}

	public function testSave(): void {

		$ePass = $this->subscribeBefore($this->getCustomer());

		CardProviderFixture::$setupRead = FALSE;

		$this->assertTrue($this->runCard($ePass, '/commande/{id}/carte/:doSaveCard', 'POST', ['setupIntent' => 'seti_1']) instanceof \FailAction);
		$this->assertEquals(NULL, $this->getPass($ePass)['cardExternalId'], 'une carte que le prestataire ne relit pas n\'est pas posée');

		CardProviderFixture::$setupRead = TRUE;

		$this->assertTrue($this->runCard($ePass, '/commande/{id}/carte/:doSaveCard', 'POST', ['setupIntent' => 'seti_1']) instanceof \ReloadAction);

		$ePassRead = $this->getPass($ePass);

		$this->assertEquals('seti_1', $ePassRead['cardExternalId']);
		$this->assertEquals(\Clock::datetime(), $ePassRead['cardConsentAt'], 'l\'accord est daté de l\'enregistrement');
		$this->assertEquals(1, $this->countHistory($ePass, 'pass-card-saved'));

		// Une autre carte remplace la première, retirée chez le prestataire avant
		$this->assertTrue($this->runCard($ePass, '/commande/{id}/carte/:doSaveCard', 'POST', ['setupIntent' => 'seti_2']) instanceof \ReloadAction);

		$this->assertEquals(['seti_1'], CardProviderFixture::$forgets);
		$this->assertEquals('seti_2', $this->getPass($ePass)['cardExternalId']);
		$this->assertEquals(NULL, $this->getPass($ePass)['cardStoppedAt']);
		$this->assertEquals(1, $this->countHistory($ePass, 'pass-card-removed'));

		// Un retrait qui échoue refuse la nouvelle carte et laisse l'ancienne retirée
		CardProviderFixture::$forgotten = FALSE;

		$this->assertTrue($this->runCard($ePass, '/commande/{id}/carte/:doSaveCard', 'POST', ['setupIntent' => 'seti_3']) instanceof \FailAction);

		$ePassRead = $this->getPass($ePass);

		$this->assertEquals('seti_2', $ePassRead['cardExternalId']);
		$this->assertDiffer(NULL, $ePassRead['cardStoppedAt'], 'l\'ancienne carte ne débite plus');
		$this->assertFalse($ePassRead->hasCard());

		// Tant que le retrait attend, aucune carte ne se pose ; la passe de nuit le reprend
		$this->assertFalse($this->runCard($ePass, '/commande/{id}/carte/:doSaveCard', 'POST', ['setupIntent' => 'seti_3']) instanceof \ReloadAction);
		$this->assertEquals('seti_2', $this->getPass($ePass)['cardExternalId']);

		CardProviderFixture::$forgotten = TRUE;

		$this->runOpen(fn() => PassLib::forgetCards());

		$this->assertEquals(NULL, $this->getPass($ePass)['cardExternalId']);
		$action = $this->runCard($ePass, '/commande/{id}/carte/:doSaveCard', 'POST', ['setupIntent' => 'seti_3']);
		$this->assertTrue($action instanceof \ReloadAction, get_class($action));
		$this->assertEquals('seti_3', $this->getPass($ePass)['cardExternalId']);

	}

	public function testStop(): void {

		$ePass = $this->subscribeBefore($this->getCustomer());

		$this->runCard($ePass, '/commande/{id}/carte/:doSaveCard', 'POST', ['setupIntent' => 'seti_1']);

		$this->assertTrue($this->runCard($ePass, '/commande/{id}/carte/:doStopCard', 'POST') instanceof \ReloadAction);

		$ePassRead = $this->getPass($ePass);

		$this->assertEquals(['seti_1'], CardProviderFixture::$forgets, 'la carte est retirée chez le prestataire');
		$this->assertEquals(NULL, $ePassRead['cardExternalId']);
		$this->assertEquals(NULL, $ePassRead['cardConsentAt']);

		$this->assertFalse($this->runCard($ePass, '/commande/{id}/carte/:doStopCard', 'POST') instanceof \ReloadAction, 'une carte retirée ne se retire pas deux fois');

		// Le producteur retire aussi la carte, depuis la fiche
		$this->runCard($ePass, '/commande/{id}/carte/:doSaveCard', 'POST', ['setupIntent' => 'seti_2']);

		// Par le membre de la structure qui la gère
		\user\ConnectionLib::setOnline(\user\User::model()->select('id')->whereEmail(\structure\FixtureLib::AUTHOR)->get());

		$action = $this->runOpen(fn() => $this->runPage('pass/pass', 'doStopCard', 'POST', ['id' => (string)$ePass['id']]));

		$this->assertTrue($action instanceof \ReloadAction, get_class($action));
		$this->assertEquals(NULL, $this->getPass($ePass)['cardExternalId']);
		$this->assertEquals(2, $this->countHistory($ePass, 'pass-card-saved'), 'chaque carte posée est dans l\'historique');

	}

	public function testRequest(): void {

		$ePass = $this->subscribeBefore($this->getCustomer());

		\user\ConnectionLib::setOnline(\user\User::model()->select('id')->whereEmail(\structure\FixtureLib::AUTHOR)->get());

		$request = fn() => $this->runOpen(fn() => $this->runPage('pass/pass', 'doRequestCard', 'POST', ['id' => (string)$ePass['id']]));

		$action = $request();

		$this->assertTrue($action instanceof \ReloadAction, get_class($action));
		$this->assertEquals(1, $this->countHistory($ePass, 'pass-card-requested'), 'la demande est dans l\'historique');

		$this->assertFalse($request() instanceof \ReloadAction, 'une seule demande par jour');
		$this->assertEquals(1, $this->countHistory($ePass, 'pass-card-requested'));

		$this->setClock(date('Y-m-d H:i:s', strtotime(\Clock::datetime().' + 1 day')));

		$this->assertTrue($request() instanceof \ReloadAction, 'le lendemain, une nouvelle demande part');
		$this->assertEquals(2, $this->countHistory($ePass, 'pass-card-requested'));

		// Sans compte, la page de la carte refuserait le client : aucune demande ne part
		$eUserCustomer = \selling\Customer::model()->whereId($ePass['customer'])->getValue('user');
		\selling\Customer::model()->update($ePass['customer'], ['user' => NULL]);

		$this->setClock(date('Y-m-d H:i:s', strtotime(\Clock::datetime().' + 1 day')));

		$this->assertFalse($request() instanceof \ReloadAction, 'un client sans compte ne reçoit pas de demande');
		$this->assertEquals(2, $this->countHistory($ePass, 'pass-card-requested'));

		\selling\Customer::model()->update($ePass['customer'], ['user' => $eUserCustomer]);

		// Sans adresse, aucune demande ne part
		\selling\Customer::model()->update($ePass['customer'], ['email' => NULL, 'invoiceEmail' => NULL]);

		$this->setClock(date('Y-m-d H:i:s', strtotime(\Clock::datetime().' + 1 day')));

		$this->assertFalse($request() instanceof \ReloadAction, 'un client sans adresse ne reçoit pas de demande');
		$this->assertEquals(2, $this->countHistory($ePass, 'pass-card-requested'));

		// Un abonnement qui a sa carte ne la demande pas
		\user\ConnectionLib::setOnline($this->getUser());
		$this->runCard($ePass, '/commande/{id}/carte/:doSaveCard', 'POST', ['setupIntent' => 'seti_1']);

		\user\ConnectionLib::setOnline(\user\User::model()->select('id')->whereEmail(\structure\FixtureLib::AUTHOR)->get());

		$this->assertFalse($request() instanceof \ReloadAction, 'une carte enregistrée ne se demande pas');

	}

	public function testClosed(): void {

		$ePass = $this->subscribeBefore($this->getCustomer());

		CardProviderFixture::$unlinked = TRUE;

		$this->assertFalse($this->runCard($ePass, '/commande/{id}/carte/:doCreateSetup', 'POST') instanceof \JsonAction, 'une connexion qui ne débite pas de carte ferme l\'enregistrement');

		CardProviderFixture::$unlinked = FALSE;

		$this->assertTrue($this->runCard($ePass, '/commande/{id}/carte/:doCreateSetup', 'POST') instanceof \JsonAction);

		// Après la dernière échéance, plus rien n'est à régler par carte
		$this->setClock(date('Y-m-d', strtotime(PaymentLib::getByPass($ePass)->last()['dueAt'].' + 1 day')).' 10:00:00');

		$this->assertFalse($this->runCard($ePass, '/commande/{id}/carte/:doCreateSetup', 'POST') instanceof \JsonAction, 'un abonnement sans échéance à venir n\'enregistre pas de carte');

	}

	// Un abonnement en trois échéances, la veille de la première
	private function subscribeBefore(\selling\Customer $eCustomer): Pass {

		$ePass = $this->subscribe($this->createOffer(), ['payments' => 3], $eCustomer);

		$this->setClock(date('Y-m-d', strtotime(PaymentLib::getByPass($ePass)->first()['dueAt'].' - 1 day')).' 18:00:00');

		return PassLib::getById($ePass['id'], Pass::getSelection());

	}

	private function runCard(Pass $ePass, string $action, string $method, array $input = []): \Action {
		return $this->runOpen(fn() => $this->runPage('pass/card', $action, $method, $input + ['id' => (string)$ePass['sale']['id']]));
	}

	private function getPass(Pass $ePass): Pass {
		return PassLib::getById($ePass['id'], Pass::getSelection());
	}

	private function countHistory(Pass $ePass, string $fqn): int {

		return \selling\History::model()
			->whereSale($ePass['sale'])
			->whereEvent(\selling\Event::model()->select('id')->whereFqn($fqn)->get())
			->count();

	}

}
?>
