<?php
namespace amap;

/**
 * Accepter et refuser plusieurs demandes d'adhésion depuis la barre de sélection de la liste du bureau
 * (lot L3 de la simplification des demandes).
 *
 * Ce qui s'y prouve :
 * 1. la sélection ne s'ouvre que sous l'onglet des demandes en attente ;
 * 2. le panneau d'acceptation ne prend que les demandes dont le tarif est connu, et n'écrit rien ;
 *    l'écriture fait entrer chacune comme une seule, avec son adhésion et son courriel, et refuse une
 *    demande dont le tarif reste à choisir avant toute écriture ;
 * 3. le panneau de refus laisse de côté une demande déjà tranchée ; l'écriture refuse chacune avec le
 *    même message, que porte chaque courriel ;
 * 4. une demande tranchée par un autre membre du bureau depuis l'ouverture du panneau arrête le lot
 *    avant toute écriture, en acceptation comme en refus : `status.answered` la nomme, son nom tapé par
 *    un visiteur passé par `encode()`, et la barre rend cette alerte et non une erreur de développement ;
 * 5. une demande non confirmée, une AMAP fermée et deux AMAP refusent le lot entier sans rien écrire ;
 * 6. qui n'administre pas l'AMAP est refusé sur les quatre routes, avant que la sélection soit jugée,
 *    et le formulaire éteint ferme les deux panneaux.
 *
 * Décor : `MembershipRequestFixtureTest`, le formulaire allumé sans champ facultatif, et l'AMAP sans
 * adhérent (`seedAmapBlank()`) pour la seconde AMAP, administrée par le même compte.
 *
 * Lancement : dev/test package=amap file=MembershipRequestCollection
 */
class MembershipRequestCollectionTest extends MembershipRequestFixtureTest {

	private array $devSendOnly = [];

	public function init(): void {

		parent::init();

		$this->seedAmapBlank();

	}

	public function setUp(): void {

		parent::setUp();

		// En dev, un e-mail ne s'enregistre que si son adresse est dans `MailSetting::$devSendOnly`, puis il
		// part chez le fournisseur : les adresses du cas y sont mises et les requêtes HTTP fermées, comme
		// dans `SaleDueTest::notified()`. L'e-mail s'enregistre, le fournisseur n'est jamais appelé.
		$this->devSendOnly = \mail\MailSetting::$devSendOnly;
		\mail\MailSetting::$devSendOnly = array_map(fn(string $name) => $this->email($name), ['agathe', 'basile', 'unpriced', 'answered', 'unconfirmed']);
		\util\CurlLib::setLocked(TRUE);

		// Le refus que l'envoi signale alors est tu, et lui seul.
		set_error_handler(fn(int $code, string $message): bool => str_contains($message, 'HTTP requests are locked'));

	}

	public function tearDown(): void {

		restore_error_handler();
		\util\CurlLib::setLocked(FALSE);
		\mail\MailSetting::$devSendOnly = $this->devSendOnly;

		parent::tearDown();

	}

	public function testTheSelectionOpensOnlyOnTheWaitingTab(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure, fields: []);
		$this->request($eStructure, 'select');

		$this->assertTrue($this->screenData(NULL, TRUE)->select, 'la sélection ne s\'ouvre pas sous l\'onglet des demandes en attente');
		$this->assertFalse($this->screenData(NULL)->select, 'la sélection s\'ouvre sans être demandée');
		$this->assertFalse($this->screenData(MembershipRequest::ACCEPTED, TRUE)->select, 'la sélection s\'ouvre sous l\'onglet des acceptées');
		$this->assertFalse($this->screenData(MembershipRequest::REFUSED, TRUE)->select, 'la sélection s\'ouvre sous l\'onglet des refusées');

	}

	public function testTheBarAcceptsTheRequestsWhosePriceIsKnown(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);

		// Reçue avant que l'AMAP ait un tarif : le bureau le choisit en acceptant, sur sa ligne.
		$this->configure($eStructure, fields: []);
		$eMembershipRequestUnpriced = $this->request($eStructure, 'unpriced');

		$this->configure($eStructure, fields: [], amount: 25.0);
		$eMembershipRequestAgathe = $this->request($eStructure, 'agathe');
		$eMembershipRequestBasile = $this->request($eStructure, 'basile');

		$ids = [$eMembershipRequestBasile['id'], $eMembershipRequestUnpriced['id'], $eMembershipRequestAgathe['id']];

		$data = $this->panelData('acceptCollection', $ids);

		$this->assertEquals([$eMembershipRequestAgathe['id'], $eMembershipRequestBasile['id']], $data->c->getIds(), 'le panneau accepte une demande dont le tarif reste à choisir, ou ne suit pas l\'ordre d\'arrivée');
		$this->assertEquals(3, $data->cMembershipRequest->count(), 'le panneau perd une demande de la sélection');
		$this->assertEquals([MembershipRequest::WAITING, MembershipRequest::WAITING, MembershipRequest::WAITING], array_map(fn(int $id) => $this->status($id), $ids), 'l\'ouverture du panneau a écrit');

		$emailLast = $this->emailLast();

		$this->assertEquals([\NotExpectedAction::class, 'Membership request without price'], $this->refusal('amap/membershipRequest:doAcceptCollection', ['ids' => $ids]), 'l\'écriture accepte une demande dont le tarif reste à choisir');
		$this->assertEquals([MembershipRequest::WAITING, MembershipRequest::WAITING, MembershipRequest::WAITING], array_map(fn(int $id) => $this->status($id), $ids), 'le refus d\'une demande sans tarif a écrit les autres');
		$this->assertEquals([], $this->emailsTo($emailLast), 'le refus d\'une demande sans tarif a envoyé un courriel');

		$this->assertEquals(
			[\ReloadAction::class, 'MembershipRequest::acceptedCollection', NULL],
			$this->actionOutcome('amap/membershipRequest:doAcceptCollection', ['ids' => [$eMembershipRequestAgathe['id'], $eMembershipRequestBasile['id']]]),
			'le bureau n\'accepte pas les deux demandes'
		);

		foreach([$eMembershipRequestAgathe, $eMembershipRequestBasile] as $eMembershipRequest) {

			$eMembershipRequest = MembershipRequestLib::getById($eMembershipRequest['id']);

			$this->assertEquals(MembershipRequest::ACCEPTED, $eMembershipRequest['status'], $eMembershipRequest['email'].' n\'est pas acceptée');
			$this->assertTrue($eMembershipRequest['customer']->notEmpty(), $eMembershipRequest['email'].' n\'a pas de fiche');
			$this->assertEquals([Membership::VALID, 25.0], array_values(MembershipLib::getById($eMembershipRequest['membership']['id'])->extracts(['status', 'amount'])), $eMembershipRequest['email'].' n\'a pas son adhésion valide au montant annoncé');

		}

		$this->assertEquals(MembershipRequest::WAITING, $this->status($eMembershipRequestUnpriced['id']), 'la demande sans tarif a été tranchée');

		$emails = $this->emailsTo($emailLast);

		$this->assertTrue(isset($emails[$this->email('agathe')]) and isset($emails[$this->email('basile')]), 'une personne acceptée n\'a reçu aucun courriel');
		$this->assertFalse(isset($emails[$this->email('unpriced')]), 'la demande sans tarif a reçu un courriel');

	}

	public function testTheBarRefusesWithTheSameMessage(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);

		$this->configure($eStructure, fields: []);
		$eMembershipRequestUnpriced = $this->request($eStructure, 'unpriced');

		$this->configure($eStructure, fields: [], amount: 25.0);
		$eMembershipRequestAgathe = $this->request($eStructure, 'agathe');
		$eMembershipRequestAnswered = $this->request($eStructure, 'answered');

		// Un autre membre du bureau l'a acceptée depuis l'affichage de la liste.
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/membershipRequest:doAccept', ['id' => $eMembershipRequestAnswered['id']]), 'témoin : l\'acceptation d\'une seule demande est refusée');

		$ids = [$eMembershipRequestAgathe['id'], $eMembershipRequestUnpriced['id'], $eMembershipRequestAnswered['id']];

		$data = $this->panelData('refuseCollection', $ids);

		$this->assertEquals([$eMembershipRequestUnpriced['id'], $eMembershipRequestAgathe['id']], $data->c->getIds(), 'le panneau de refus reprend une demande tranchée, laisse une demande sans tarif, ou ne suit pas l\'ordre d\'arrivée');

		$emailLast = $this->emailLast();

		$this->assertEquals(
			[\ReloadAction::class, 'MembershipRequest::refusedCollection', NULL],
			$this->actionOutcome('amap/membershipRequest:doRefuseCollection', ['ids' => $data->c->getIds(), 'refusedReason' => 'Plus de place zzLot']),
			'le bureau ne refuse pas les deux demandes'
		);

		foreach([$eMembershipRequestAgathe, $eMembershipRequestUnpriced] as $eMembershipRequest) {

			$eMembershipRequest = MembershipRequestLib::getById($eMembershipRequest['id']);

			$this->assertEquals([MembershipRequest::REFUSED, 'Plus de place zzLot'], [$eMembershipRequest['status'], $eMembershipRequest['refusedReason']], $eMembershipRequest['email'].' n\'est pas refusée avec le message du bureau');

		}

		$htmls = \mail\Email::model()
			->select(['to', 'html'])
			->where('id', '>', $emailLast)
			->getCollection()
			->getColumn('html', 'to');

		$this->assertTrue(isset($htmls[$this->email('agathe')]) and isset($htmls[$this->email('unpriced')]), 'une personne refusée n\'a reçu aucun courriel');
		$this->assertTrue(str_contains($htmls[$this->email('agathe')], 'Plus de place zzLot') and str_contains($htmls[$this->email('unpriced')], 'Plus de place zzLot'), 'un courriel de refus ne porte pas le message du bureau');
		$this->assertFalse(isset($htmls[$this->email('answered')]), 'la demande déjà acceptée a reçu un courriel de refus');
		$this->assertEquals(MembershipRequest::ACCEPTED, $this->status($eMembershipRequestAnswered['id']), 'la demande déjà acceptée a changé');

	}

	public function testAnAcceptanceAfterAnAnswerElsewhereWritesNothingAndNamesIt(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure, fields: [], amount: 25.0);

		$eMembershipRequestAgathe = $this->request($eStructure, 'agathe');
		// Le nom est tapé par un visiteur sur le formulaire public.
		$eMembershipRequestTagged = $this->request($eStructure, 'tagged', ['firstName' => '<i>Zoé</i>']);
		$eMembershipRequestCamille = $this->request($eStructure, 'camille');

		$this->assertEquals('<i>Zoé</i>', $eMembershipRequestTagged['firstName'], 'témoin : le formulaire public ne garde plus le nom tel que tapé');

		$ids = [$eMembershipRequestAgathe['id'], $eMembershipRequestTagged['id'], $eMembershipRequestCamille['id']];

		// La sélection lue et préparée comme par `doAcceptCollection`, puis la deuxième demande refusée
		// par un autre membre du bureau, le panneau resté ouvert.
		$c = MembershipRequestLib::getByIds($ids);
		MembershipRequestLib::prepareCollection($c, ConfigurationLib::readByStructure($eStructure));

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/membershipRequest:doRefuse', ['id' => $eMembershipRequestTagged['id']]), 'témoin : le refus d\'une seule demande est refusé');

		$emailLast = $this->emailLast();
		$states = \ModuleModel::getTransactionStates();

		$fails = NULL;

		try {
			MembershipRequestLib::acceptCollection($c);
		} catch(\FailAction $e) {
			$fails = new \ReflectionProperty(\FailAction::class, 'fail')->getValue($e)->format();
		}

		$this->assertEquals($states, \ModuleModel::getTransactionStates(), 'le refus du lot laisse la transaction à un autre étage');
		$this->assertEquals('MembershipRequest::status.answered', $fails[0][0] ?? NULL, 'la demande tranchée ailleurs n\'arrête pas le lot sur status.answered');
		$this->assertTrue(str_contains((string)($fails[0][1] ?? ''), encode('<i>Zoé</i> zzTest D3')), 'le refus ne nomme pas la demande tranchée');
		$this->assertFalse(str_contains((string)($fails[0][1] ?? ''), '<i>'), 'le nom tapé par un visiteur part sans encode()');

		$this->assertEquals(
			[MembershipRequest::WAITING, MembershipRequest::REFUSED, MembershipRequest::WAITING],
			array_map(fn(int $id) => $this->status($id), $ids),
			'le lot accepte une demande avant celle qu\'un autre membre du bureau a tranchée, ou la demande tranchée a changé'
		);
		$this->assertEquals(0, \selling\Customer::model()->whereEmail($this->email('agathe'))->count(), 'le lot refusé a créé une fiche');
		$this->assertEquals([], $this->emailsTo($emailLast), 'le lot refusé a envoyé un courriel');

		// La même réponse par la barre : la route rend l'alerte du Lib, et non une erreur de développement.
		$this->assertEquals(
			[\FailAction::class, 'MembershipRequest::status.answered', NULL],
			$this->actionOutcome('amap/membershipRequest:doAcceptCollection', ['ids' => $ids]),
			'la barre rend une erreur de développement sur une demande tranchée ailleurs'
		);

		$this->assertEquals([MembershipRequest::WAITING, MembershipRequest::REFUSED, MembershipRequest::WAITING], array_map(fn(int $id) => $this->status($id), $ids), 'la barre a écrit malgré la demande tranchée ailleurs');

	}

	public function testARefusalAfterAnAnswerElsewhereWritesNothingAndNamesIt(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure, fields: [], amount: 25.0);

		$eMembershipRequestAgathe = $this->request($eStructure, 'agathe');
		$eMembershipRequestAnswered = $this->request($eStructure, 'answered');
		$eMembershipRequestBasile = $this->request($eStructure, 'basile');

		$ids = [$eMembershipRequestAgathe['id'], $eMembershipRequestAnswered['id'], $eMembershipRequestBasile['id']];

		// Le panneau de refus ouvert sur les trois, puis la deuxième acceptée par un autre membre du bureau.
		$this->assertEquals($ids, $this->panelData('refuseCollection', $ids)->c->getIds(), 'témoin : le panneau ne s\'ouvre pas sur les trois demandes');

		$c = MembershipRequestLib::getByIds($ids);
		MembershipRequestLib::prepareCollection($c, ConfigurationLib::readByStructure($eStructure));

		foreach($c as $eMembershipRequest) {
			$eMembershipRequest['refusedReason'] = 'Plus de place zzLot';
		}

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/membershipRequest:doAccept', ['id' => $eMembershipRequestAnswered['id']]), 'témoin : l\'acceptation d\'une seule demande est refusée');

		$emailLast = $this->emailLast();
		$states = \ModuleModel::getTransactionStates();

		$fails = NULL;

		try {
			MembershipRequestLib::refuseCollection($c);
		} catch(\FailAction $e) {
			$fails = new \ReflectionProperty(\FailAction::class, 'fail')->getValue($e)->format();
		}

		$this->assertEquals($states, \ModuleModel::getTransactionStates(), 'le refus du lot laisse la transaction à un autre étage');
		$this->assertEquals('MembershipRequest::status.answered', $fails[0][0] ?? NULL, 'la demande tranchée ailleurs n\'arrête pas le lot sur status.answered');
		$this->assertTrue(str_contains((string)($fails[0][1] ?? ''), encode($eMembershipRequestAnswered['firstName'].' '.$eMembershipRequestAnswered['lastName'])), 'le refus ne nomme pas la demande tranchée');

		$this->assertEquals(
			[MembershipRequest::WAITING, MembershipRequest::ACCEPTED, MembershipRequest::WAITING],
			array_map(fn(int $id) => $this->status($id), $ids),
			'le lot refuse une demande avant celle qu\'un autre membre du bureau a tranchée, ou la demande tranchée a changé'
		);
		$this->assertEquals([], $this->emailsTo($emailLast), 'le lot refusé a envoyé un courriel');

		// La même réponse par la barre : la route rend l'alerte du Lib, et non une erreur de développement.
		$this->assertEquals(
			[\FailAction::class, 'MembershipRequest::status.answered', NULL],
			$this->actionOutcome('amap/membershipRequest:doRefuseCollection', ['ids' => $ids, 'refusedReason' => 'Plus de place zzLot']),
			'la barre rend une erreur de développement sur une demande tranchée ailleurs'
		);

		$this->assertEquals([MembershipRequest::WAITING, MembershipRequest::ACCEPTED, MembershipRequest::WAITING], array_map(fn(int $id) => $this->status($id), $ids), 'la barre a écrit malgré la demande tranchée ailleurs');
		$this->assertEquals([], $this->emailsTo($emailLast), 'la barre a envoyé un courriel malgré la demande tranchée ailleurs');

	}

	public function testAnUnconfirmedRequestAClosedAmapAndTwoAmapsWriteNothing(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure, fields: [], amount: 25.0);

		$eMembershipRequestAgathe = $this->request($eStructure, 'agathe');

		// Déposée sans que son lien soit suivi : le bureau ne la voit pas.
		$this->assertEquals([\ViewAction::class, NULL], $this->executePage($this->pathCreate(), $this->input(['email' => $this->email('unconfirmed')])), 'témoin : la demande non confirmée n\'est pas reçue');
		$eMembershipRequestUnconfirmed = $this->lastRequest($eStructure);
		\user\ConnectionLib::setOnline($this->getUser(self::USER));

		$this->assertEquals(NULL, $eMembershipRequestUnconfirmed['confirmedAt'], 'témoin : la demande est confirmée');

		$ids = [$eMembershipRequestAgathe['id'], $eMembershipRequestUnconfirmed['id']];

		$emailLast = $this->emailLast();

		$this->assertEquals([\NotExpectedAction::class, 'Unconfirmed membership request'], $this->refusal('amap/membershipRequest:acceptCollection', ['ids' => $ids], 'GET'), 'le panneau d\'acceptation s\'ouvre sur une demande non confirmée');
		$this->assertEquals([\NotExpectedAction::class, 'Unconfirmed membership request'], $this->refusal('amap/membershipRequest:refuseCollection', ['ids' => $ids], 'GET'), 'le panneau de refus s\'ouvre sur une demande non confirmée');
		$this->assertEquals([\NotExpectedAction::class, 'acceptAccept'], $this->executePage('amap/membershipRequest:doAcceptCollection', ['ids' => $ids]), 'l\'écriture accepte une demande non confirmée');
		$this->assertEquals([\NotExpectedAction::class, 'acceptRefuse'], $this->executePage('amap/membershipRequest:doRefuseCollection', ['ids' => $ids]), 'l\'écriture refuse une demande non confirmée');

		// La seconde AMAP, administrée par le même compte : sans la porte, la demande de l'une serait
		// acceptée au tarif de l'autre.
		$eStructureBlank = $this->getStructure($this->amapBlank);
		$this->configure($eStructureBlank, fields: []);
		$eMembershipRequestBlank = $this->requestIn($eStructureBlank, 'blank');

		$ids = [$eMembershipRequestAgathe['id'], $eMembershipRequestBlank['id']];

		foreach(['acceptCollection' => 'GET', 'refuseCollection' => 'GET', 'doAcceptCollection' => 'POST', 'doRefuseCollection' => 'POST'] as $route => $method) {
			$this->assertEquals([\NotExpectedAction::class, 'Membership requests of more than one AMAP'], $this->refusal('amap/membershipRequest:'.$route, ['ids' => $ids], $method), $route.' prend les demandes de deux AMAP');
		}

		// Sans `build()` : le décor veut une AMAP fermée, pas la fermeture qui la fait.
		\structure\Structure::model()->update($eStructure, ['status' => \structure\Structure::CLOSED]);
		$this->forgetSeed();

		$this->assertEquals([\NotExpectedAction::class, 'acceptAccept'], $this->executePage('amap/membershipRequest:doAcceptCollection', ['ids' => [$eMembershipRequestAgathe['id']]]), 'une AMAP fermée accepte un lot');

		$this->assertEquals(
			[MembershipRequest::WAITING, MembershipRequest::WAITING, MembershipRequest::WAITING],
			[$this->status($eMembershipRequestAgathe['id']), $this->status($eMembershipRequestUnconfirmed['id']), $this->status($eMembershipRequestBlank['id'])],
			'un lot refusé a tranché une demande'
		);
		$this->assertEquals(0, \selling\Customer::model()->whereEmail($this->email('agathe'))->count(), 'un lot refusé a créé une fiche');
		$this->assertEquals([], $this->emailsTo($emailLast), 'un lot refusé a envoyé un courriel');

	}

	public function testTheDoorsOfTheFourRoutes(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure, fields: []);
		$eMembershipRequest = $this->request($eStructure, 'agathe');

		$eStructureBlank = $this->getStructure($this->amapBlank);
		$this->configure($eStructureBlank, fields: []);
		$eMembershipRequestBlank = $this->requestIn($eStructureBlank, 'blank');

		$routes = [
			'acceptCollection' => ['GET', 'canAccept'],
			'refuseCollection' => ['GET', 'canRefuse'],
			'doAcceptCollection' => ['POST', 'canAccept'],
			'doRefuseCollection' => ['POST', 'canRefuse']
		];

		\user\ConnectionLib::setOnline($this->getUser($this->userProducer));

		// Mêlée à une seconde AMAP, la demande d'autrui reçoit le même refus : le droit est jugé avant la sélection.
		foreach($routes as $route => [$method, $right]) {
			$this->assertEquals([\NotAllowedAction::class, $right], $this->executePage('amap/membershipRequest:'.$route, ['ids' => [$eMembershipRequest['id']]], $method), $route.' s\'ouvre à qui n\'administre pas l\'AMAP');
			$this->assertEquals([\NotAllowedAction::class, $right], $this->executePage('amap/membershipRequest:'.$route, ['ids' => [$eMembershipRequest['id'], $eMembershipRequestBlank['id']]], $method), $route.' juge la sélection avant le droit');
		}

		// Le même compte, devenu administrateur de la première AMAP seule : sa demande, mêlée à celle d'une
		// AMAP qu'il n'administre pas, reçoit le refus du droit et non celui de la seconde AMAP. Sans `build()` :
		// son étape `status.can` n'admet un statut posé à la main que pour un fantôme, l'équipe se rejoignant
		// par invitation ; le test pèse ce que les routes ouvrent à un administrateur, pas son entrée.
		\structure\MemberLib::create(new \structure\Member([
			'user' => $this->getUser($this->userProducer),
			'structure' => $eStructure,
			'role' => \structure\RoleLib::getOne($eStructure, 'admin'),
			'status' => \structure\Member::IN
		]));

		$this->forgetSeed();
		\user\ConnectionLib::setOnline($this->getUser($this->userProducer));

		$this->assertEquals(\ViewAction::class, $this->executePage('amap/membershipRequest:refuseCollection', ['ids' => [$eMembershipRequest['id']]], 'GET')[0], 'témoin : l\'administrateur de la première AMAP n\'ouvre pas le refus de sa demande');

		foreach($routes as $route => [$method, $right]) {
			$this->assertEquals([\NotAllowedAction::class, $right], $this->executePage('amap/membershipRequest:'.$route, ['ids' => [$eMembershipRequest['id'], $eMembershipRequestBlank['id']]], $method), $route.' prend la demande d\'une AMAP que le compte n\'administre pas');
		}

		$this->assertEquals(MembershipRequest::WAITING, $this->status($eMembershipRequest['id']), 'la demande de l\'AMAP administrée ne reste pas en attente');
		$this->assertEquals(MembershipRequest::WAITING, $this->status($eMembershipRequestBlank['id']), 'la demande de l\'AMAP d\'autrui ne reste pas en attente');

		\user\ConnectionLib::setOnline($this->getUser(self::USER));

		$this->assertEquals(\NotExistsAction::class, $this->executePage('amap/membershipRequest:acceptCollection', ['ids' => []], 'GET')[0], 'une sélection vide ouvre le panneau');

		$this->configure($eStructure, features: []);

		$this->assertEquals(\NotExistsAction::class, $this->executePage('amap/membershipRequest:acceptCollection', ['ids' => [$eMembershipRequest['id']]], 'GET')[0], 'le formulaire éteint laisse ouvert le panneau d\'acceptation');
		$this->assertEquals(\NotExistsAction::class, $this->executePage('amap/membershipRequest:refuseCollection', ['ids' => [$eMembershipRequest['id']]], 'GET')[0], 'le formulaire éteint laisse ouvert le panneau de refus');
		$this->assertEquals([\NotExpectedAction::class, 'acceptAccept'], $this->executePage('amap/membershipRequest:doAcceptCollection', ['ids' => [$eMembershipRequest['id']]]), 'le formulaire éteint laisse accepter un lot');
		$this->assertEquals([\NotExpectedAction::class, 'acceptRefuse'], $this->executePage('amap/membershipRequest:doRefuseCollection', ['ids' => [$eMembershipRequest['id']]]), 'le formulaire éteint laisse refuser un lot');
		$this->assertEquals(MembershipRequest::WAITING, $this->status($eMembershipRequest['id']), 'la demande ne reste pas en attente');

	}

	/**
	 * La classe du refus et son motif : `executePage()` rend le cadre entier d'une `NotExpectedAction`
	 * levée par le code de la page, dont seule la première ligne nomme la porte.
	 */
	private function refusal(string $path, array $input, string $method = 'POST'): array {

		[$class, $wrong] = $this->executePage($path, $input, $method);

		if(is_string($wrong) and preg_match('/\[01mData is unexpected: (.+?)\x1b?\[00m/', $wrong, $match)) {
			$wrong = $match[1];
		}

		return [$class, $wrong];

	}

	/** Ce que prépare un des deux panneaux, sans le rendre. */
	private function panelData(string $route, array $ids): \stdClass {

		$action = $this->executePageAction('amap/membershipRequest:'.$route, ['ids' => $ids], 'GET');

		$this->assertTrue($action instanceof \ViewAction, $route.' ne s\'ouvre pas');

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	/** Une demande déposée et confirmée, une adresse par demande : une adresse déjà en attente n'en crée pas d'autre. */
	private function request(\structure\Structure $eStructure, string $name, array $fields = []): MembershipRequest {

		$eMembershipRequest = $this->receive($eStructure, $fields + ['email' => $this->email($name)]);

		\user\ConnectionLib::setOnline($this->getUser(self::USER));

		return $eMembershipRequest;

	}

	/** Comme `request()`, dans une autre AMAP que celle du décor. */
	private function requestIn(\structure\Structure $eStructure, string $name): MembershipRequest {

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('amap/'.$eStructure['id'].'/adherer/:doCreate', $this->input(['email' => $this->email($name)])), 'témoin : la demande de la seconde AMAP n\'est pas reçue');

		$eMembershipRequest = $this->lastRequest($eStructure);

		$this->assertEquals([\AmapBaseAction::class, NULL], $this->executePage('amap/'.$eStructure['id'].'/adherer/confirmer', ['token' => $eMembershipRequest['token']], 'GET'), 'témoin : le lien de la seconde AMAP ne se suit pas');

		\user\ConnectionLib::setOnline($this->getUser(self::USER));

		return $this->lastRequest($eStructure);

	}

	private function email(string $name): string {
		return 'zztest.collection-'.$name.'@example.org';
	}

	private function status(int $id): string {
		return MembershipRequest::model()->whereId($id)->getValue('status');
	}

	private function emailLast(): int {
		return (int)\mail\Email::model()->select(['id' => new \Sql('MAX(id)', 'int')])->get()['id'];
	}

	/**
	 * Les e-mails enregistrés depuis `$emailLast`, comptés par adresse.
	 *
	 * @return array<string, int>
	 */
	private function emailsTo(int $emailLast): array {

		return array_count_values(\mail\Email::model()
			->select('to')
			->where('id', '>', $emailLast)
			->getColumn('to'));

	}

}
?>
