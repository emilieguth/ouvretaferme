<?php
namespace api;

/**
 * Une demande d'accès à l'API se dépose depuis un compte dont l'adresse est vérifiée, se valide par `build()`
 * comme le client qu'elle deviendra, et ne se relit que par son demandeur ou par l'équipe, qui s'écrivent
 * ensuite sur son fil. Les e-mails et le salon Discord sont remplacés par des enregistreurs : le test lit ce
 * qui serait parti, rien ne part.
 *
 * Les deux comptes sont des utilisateurs réels hors de l'équipe de la base, dont l'adresse et sa vérification sont remplacées
 * en mémoire : rien ne les écrit, la demande ne retient que leur id. Un troisième est fait membre de l'équipe
 * (`UserSetting::$admin`) jusqu'au `tearDown()`, la liste de l'équipe pouvant être vide sur une installation.
 *
 * Lancement : dev/test package=api file=ClientRequest
 */
class ClientRequestTest extends \dev\TransactionTest {

	private array $mails = [];
	private array $teamMails = [];
	private array $discords = [];

	private ?\Closure $mailerPrevious = NULL;
	private ?\Closure $teamMailerPrevious = NULL;
	private ?\Closure $discordNotifierPrevious = NULL;

	private \user\User $eUser;
	private \user\User $eUserOther;
	private \user\User $eUserAdmin;

	private array $adminInitial = [];

	protected function getTransactionModel(): \ModuleModel {
		return new ClientRequestModel();
	}

	public function setUp(): void {

		parent::setUp();

		$this->mails = [];
		$this->teamMails = [];
		$this->discords = [];

		$this->mailerPrevious = ApiSetting::setMailer(function(string $to, array $format): void {
			$this->mails[] = [$to, $format];
		});

		$this->teamMailerPrevious = ApiSetting::setTeamMailer(function(array $format): void {
			$this->teamMails[] = $format;
		});

		$this->discordNotifierPrevious = ApiSetting::setDiscordNotifier(function(string $discord): void {
			$this->discords[] = $discord;
		});

		// Deux comptes hors de l'équipe, et un troisième qui y entre : un admin lit et décide toutes les demandes.
		// Un `NOT IN` vide écarterait tous les comptes (`whereBuild()`), d'où sa condition.
		$this->adminInitial = \user\UserSetting::$admin;

		$cUser = \user\User::model()
			->select(\user\User::getSelection())
			->whereId('NOT IN', $this->adminInitial, if: $this->adminInitial !== [])
			->sort(['id' => SORT_ASC])
			->getCollection(0, 3);

		$this->eUser = $cUser[0] ?? new \user\User();
		$this->eUserOther = $cUser[1] ?? new \user\User();
		$this->eUserAdmin = $cUser[2] ?? new \user\User();

		\user\UserSetting::$admin = [...$this->adminInitial, $this->eUserAdmin['id']];

		$this->eUser['firstName'] = 'Lou';
		$this->eUser['lastName'] = 'Bernard';
		$this->eUser['email'] = 'lou.bernard@example.org';
		$this->eUser['verified'] = TRUE;

		$this->eUserOther['email'] = 'autre@example.org';
		$this->eUserOther['verified'] = TRUE;

		// Le plafond compte dans Redis, hors de la transaction du test : chaque test repart de zéro.
		foreach([$this->eUser, $this->eUserOther] as $eUser) {
			\user\ThrottleLib::clear('api-request-user', (string)$eUser['id']);
			\user\ThrottleLib::clear('api-request-message-user', (string)$eUser['id']);
		}

		\user\ConnectionLib::setOnline($this->eUser);

	}

	public function tearDown(): void {

		ApiSetting::setMailer($this->mailerPrevious);
		ApiSetting::setTeamMailer($this->teamMailerPrevious);
		ApiSetting::setDiscordNotifier($this->discordNotifierPrevious);

		foreach([$this->eUser, $this->eUserOther] as $eUser) {
			\user\ThrottleLib::clear('api-request-user', (string)$eUser['id']);
			\user\ThrottleLib::clear('api-request-message-user', (string)$eUser['id']);
		}

		\user\ConnectionLib::setOnline(new \user\User());

		\user\UserSetting::$admin = $this->adminInitial;

		parent::tearDown();

	}

	private function getInput(array $input = []): array {

		return $input + [
			'organization' => 'Atelier Sillon',
			'appName' => 'Carnet de maraîchage',
			'description' => 'Noter les interventions au champ, hors connexion.',
			'website' => 'https://carnet.example.org',
			'privacyUrl' => 'https://carnet.example.org/confidentialite',
			'redirectUris' => "https://carnet.example.org/oauth/retour\nhttp://127.0.0.1:5173/oauth/retour",
			'cClientRequestScope' => ['production.tasks:read', 'production.tasks:write', 'production.parcel:read'],
			'reason' => [
				'production.tasks' => 'Créer les interventions depuis le champ.',
				'production.parcel' => 'Situer chaque intervention sur sa planche.',
			],
		];

	}

	/**
	 * L'élément que pose `getCreateElement()` dans `request.p.php` : le compte connecté, avant `build()`.
	 */
	private function build(array $input = []): ClientRequest {

		$e = new ClientRequest(['user' => \user\ConnectionLib::getOnline()]);
		$e->build(ClientRequestLib::getPropertiesCreate(), $this->getInput($input), new \PropertyList('create'));

		return $e;

	}

	/**
	 * Le parcours de `ClientRequestPage::doCreate()` : le droit, `build()`, puis le Lib, chacun suivi de sa vérification.
	 */
	private function create(array $input = []): ClientRequest {

		$fw = new \FailWatch();

		$e = $this->build($input);

		$this->assertTrue($e->canCreate(), 'le compte connecté peut demander');

		if($fw->ok()) {
			ClientRequestLib::create($e);
		}

		$this->assertTrue($fw->ok(), 'la demande passe : '.$fw);

		return $e;

	}

	public function testRedirectUrisSharedWithClient(): void {

		foreach([
			'http://carnet.example.org/oauth/retour' => 'http hors de la boucle locale',
			'https://carnet.example.org/oauth/retour#fragment' => 'un fragment',
			'carnet.example.org/oauth/retour' => 'une adresse relative',
		] as $redirectUris => $reason) {

			$fw = new \FailWatch();
			new Client()->build(ClientLib::getPropertiesCreate(), ['name' => 'Carnet', 'redirectUris' => $redirectUris, 'cScope' => ['production:read']]);
			$this->assertTrue($fw->has('Client::redirectUris.url'), 'le client refuse : '.$reason);

			$fw = new \FailWatch();
			$this->build(['redirectUris' => $redirectUris]);
			$this->assertTrue($fw->has('ClientRequest::redirectUris.url'), 'la demande refuse aussi : '.$reason);

		}

		$fw = new \FailWatch();
		$this->build(['redirectUris' => '']);
		$this->assertTrue($fw->has('ClientRequest::redirectUris.empty'), 'aucune adresse est refusé');

	}

	public function testLocalhostRefusedOnRequestOnly(): void {

		foreach(['http://localhost:5173/oauth/retour', 'https://LocalHost:8443/oauth/retour'] as $redirectUri) {

			$fw = new \FailWatch();
			$this->build(['redirectUris' => $redirectUri]);
			$this->assertTrue($fw->has('ClientRequest::redirectUris.localhost'), 'la demande refuse localhost : '.$redirectUri);

			$fw = new \FailWatch();
			new Client()->build(ClientLib::getPropertiesCreate(), ['name' => 'Carnet', 'redirectUris' => $redirectUri, 'cScope' => ['production:read']]);
			$this->assertTrue($fw->ok(), 'l\'équipe garde localhost pour un client : '.$redirectUri.' '.$fw);

		}

		$fw = new \FailWatch();
		$this->build(['redirectUris' => "http://127.0.0.1:5173/oauth/retour\nhttp://[::1]:5173/oauth/retour"]);
		$this->assertTrue($fw->ok(), 'la demande accepte 127.0.0.1 et [::1] : '.$fw);

	}

	public function testScopesAreUsagesAndKeepTheHighest(): void {

		$e = $this->build();

		$this->assertEquals(['production.parcel', 'production.tasks'], $e['cClientRequestScope']->getKeys(), 'une ligne par usage, dans l\'ordre de la liste');
		$this->assertEquals('production.tasks:write', $e['cClientRequestScope']['production.tasks']['scope']['name'], 'l\'écriture couvre la lecture du même usage');
		$this->assertEquals('Créer les interventions depuis le champ.', $e['cClientRequestScope']['production.tasks']['reason'], 'la raison est lue sous son usage');

		foreach([
			'production:read' => 'un domaine entier, que seule une clé personnelle porte',
			'inconnu.usage:read' => 'un nom inconnu',
			'production.reference:write' => 'une écriture que l\'usage n\'a pas',
		] as $name => $reason) {

			$fw = new \FailWatch();
			$this->build(['cClientRequestScope' => [$name], 'reason' => [strtok($name, ':') => 'Une raison.']]);
			$this->assertTrue($fw->has('ClientRequest::cClientRequestScope.cast'), 'refusé : '.$reason);

		}

		$fw = new \FailWatch();
		$this->build(['cClientRequestScope' => []]);
		$this->assertTrue($fw->has('ClientRequest::cClientRequestScope.empty'), 'aucun droit est refusé');

	}

	public function testAdminDomainIsRefusedOutsideTheTeam(): void {

		$input = ['cClientRequestScope' => ['learning.course:read'], 'reason' => ['learning.course' => 'Lister les formations.']];

		$this->assertFalse(array_key_exists('learning', ClientRequestLib::getUsagesByDomain($this->eUser)), 'le formulaire ne propose pas les formations hors de l\'équipe');

		$fw = new \FailWatch();
		$this->build($input);
		$this->assertTrue($fw->has('ClientRequest::cClientRequestScope.admin'), 'le POST qui les porte quand même est refusé');

		$eUserAdmin = $this->getAdmin();

		\user\ConnectionLib::setOnline($eUserAdmin);

		$this->assertTrue(array_key_exists('learning', ClientRequestLib::getUsagesByDomain($eUserAdmin)), 'l\'équipe les voit');

		$fw = new \FailWatch();
		$this->build($input);
		$this->assertTrue($fw->ok(), 'et peut les demander : '.$fw);

	}

	public function testEachScopeNeedsItsReason(): void {

		$fw = new \FailWatch();
		$this->build(['reason' => ['production.tasks' => 'Créer les interventions depuis le champ.']]);

		$this->assertTrue($fw->has('ClientRequestScope::reason.check'), 'la raison manquante est refusée');
		$this->assertEquals(1, $fw->count(), 'sous son seul champ, sans second message');

	}

	/**
	 * Le schéma borne la raison à 500 caractères : une colonne plus étroite que la borne laisserait passer
	 * `build()` puis refuserait l'écriture.
	 */
	public function testLongReasonIsWritten(): void {

		$reason = str_repeat('é', 500);

		$e = $this->create(['reason' => ['production.tasks' => $reason, 'production.parcel' => 'Situer chaque intervention.']]);

		$this->assertEquals($reason, ClientRequestScope::model()->whereRequest($e)->whereScope($e['cClientRequestScope']['production.tasks']['scope'])->getValue('reason'), 'la raison de 500 caractères est écrite entière');

		$fw = new \FailWatch();
		$this->build(['reason' => ['production.tasks' => $reason.'é', 'production.parcel' => 'Situer chaque intervention.']]);
		$this->assertTrue($fw->has('ClientRequestScope::reason.check'), 'au-delà, build() la refuse');

	}

	public function testCreateNotifiesTheTeam(): void {

		$e = $this->create();

		$this->assertEquals(ClientRequest::WAITING, $e['status'], 'la demande attend l\'équipe');
		$this->assertTrue(ClientRequest::model()->select(['user'])->whereId($e)->get()['user']->is($this->eUser), 'elle retient le demandeur');
		$this->assertEquals(2, ClientRequestScope::model()->whereRequest($e)->count(), 'les droits sont écrits avec leur raison');

		$this->assertEquals(1, count($this->teamMails), 'l\'équipe reçoit un e-mail');
		$this->assertEquals(1, count($this->discords), 'et une ligne sur le salon');
		$this->assertEquals([], $this->mails, 'le demandeur ne reçoit rien');

		$format = $this->teamMails[0];

		$this->assertEquals('lou.bernard@example.org', $format['facts']['Adresse e-mail'], 'l\'e-mail donne l\'adresse du compte');
		$this->assertTrue(str_contains($format['facts']['Demandé par'], 'Lou Bernard'), 'sous le nom du compte');
		$this->assertEquals(\Lime::getUrl().'/api/admin/request/'.$e['id'], $format['buttonUrl'], 'il mène à la page de la demande, où l\'équipe répond');
		foreach($this->getInput()['reason'] as $reason) {
			$this->assertTrue(str_contains($format['content'], encode($reason)), 'l\'e-mail porte la raison de chaque droit');
		}
		$this->assertTrue(str_contains($this->discords[0], '`Carnet de maraîchage`'), 'le salon nomme l\'application');

	}

	public function testOnlyAVerifiedAccountCreates(): void {

		\user\ConnectionLib::setOnline(new \user\User());
		$this->assertFalse(new ClientRequest(['user' => \user\ConnectionLib::getOnline()])->canCreate(), 'un visiteur ne demande pas');

		$this->eUser['verified'] = FALSE;
		\user\ConnectionLib::setOnline($this->eUser);
		$this->assertFalse(new ClientRequest(['user' => \user\ConnectionLib::getOnline()])->canCreate(), 'un compte à l\'adresse non vérifiée non plus');

		$this->eUser['verified'] = TRUE;

		$e = $this->build(['user' => $this->eUserOther['id']]);
		$this->assertTrue($e['user']->is($this->eUser), 'un demandeur posté est ignoré');

	}

	public function testOnlyTheRequesterReads(): void {

		$e = $this->create();
		$eClientRequest = ClientRequestLib::getById($e['id']);

		$this->assertTrue($eClientRequest->canRead(), 'le demandeur relit sa demande');
		$this->assertFalse($eClientRequest->canUpdate(), 'sans pouvoir la modifier');
		$this->assertFalse($eClientRequest->canDelete(), 'ni la supprimer');

		\user\ConnectionLib::setOnline($this->eUserOther);
		$this->assertFalse($eClientRequest->canRead(), 'un autre compte ne la lit pas');

		\user\ConnectionLib::setOnline(new \user\User());
		$this->assertFalse($eClientRequest->canRead(), 'un visiteur non plus');

	}

	public function testGetByUserIsBoundedToTheAccount(): void {

		$eClientRequestFirst = $this->create(['appName' => 'Carnet un']);
		$eClientRequestSecond = $this->create(['appName' => 'Carnet deux']);

		\user\ConnectionLib::setOnline($this->eUserOther);
		$eClientRequestOther = $this->create(['appName' => 'Carnet d\'autrui']);

		$this->assertEquals([$eClientRequestSecond['id'], $eClientRequestFirst['id']], ClientRequestLib::getByUser($this->eUser)->getIds(), 'les demandes du compte, la plus récente en tête');
		$this->assertEquals([$eClientRequestOther['id']], ClientRequestLib::getByUser($this->eUserOther)->getIds(), 'et rien de celles d\'un autre');

		$this->assertEquals(
			['production' => ['production.parcel' => 'read', 'production.tasks' => 'write']],
			array_map(fn(array $rights) => $rights['usages'], ClientRequestLib::getByUser($this->eUser)[$eClientRequestFirst['id']]['rightsByDomain']),
			'une demande en attente porte les droits demandés'
		);

	}

	public function testThrottleByAccount(): void {

		if($this->assertDecorPresent(\Cache::isDisabled() === FALSE, 'le cache actif sur ce poste, qui compte les demandes') === FALSE) {
			return;
		}

		for($request = 0; $request < ClientRequestLib::LIMIT_THROTTLE_USER; $request++) {
			$this->create();
		}

		$count = ClientRequest::model()->whereUser($this->eUser)->count();

		$fw = new \FailWatch();
		ClientRequestLib::create($this->build());

		$this->assertTrue($fw->has('ClientRequest::throttled'), 'la demande de trop est refusée');
		$this->assertEquals($count, ClientRequest::model()->whereUser($this->eUser)->count(), 'sans rien écrire');
		$this->assertEquals(ClientRequestLib::LIMIT_THROTTLE_USER, count($this->teamMails), 'ni rien envoyer');

		\user\ConnectionLib::setOnline($this->eUserOther);
		$this->create();

		$this->assertEquals(ClientRequestLib::LIMIT_THROTTLE_USER + 1, count($this->teamMails), 'un autre compte garde son propre plafond');

	}

	public function testDiscordNeutralizesAppName(): void {

		$e = new ClientRequest([
			'id' => 12,
			'appName' => "Carnet `@everyone`\nhttps://piege.example.org",
		]);

		$this->assertEquals(
			'🔌 Nouvelle demande d\'accès à l\'API pour `Carnet @everyone https://piege.example.org`. '.\Lime::getUrl().'/api/admin/request/12',
			new ClientRequestUi()->getTeamDiscord($e),
			'le nom saisi reste du texte entre accents graves'
		);

	}

	public function testCountByUserIsBoundedToTheAccount(): void {

		$this->create(['appName' => 'Carnet un']);
		$this->create(['appName' => 'Carnet deux']);

		\user\ConnectionLib::setOnline($this->eUserOther);
		$this->create(['appName' => 'Carnet d\'autrui']);

		$this->assertEquals([ClientRequest::WAITING => 2], ClientRequestLib::countByUser($this->eUser), 'le coin de Mon compte compte les demandes du compte');
		$this->assertEquals([ClientRequest::WAITING => 1], ClientRequestLib::countByUser($this->eUserOther), 'et pas celles d\'un autre');

	}

	private function getAdmin(): \user\User {

		$this->assertTrue($this->eUserAdmin->notEmpty(), 'la base porte un troisième compte, fait membre de l\'équipe');

		return $this->eUserAdmin;

	}

	private function getRead(ClientRequest $e): ClientRequest {
		return ClientRequestLib::getById($e['id'], ClientRequestLib::getSelectionRead());
	}

	/**
	 * L'élément que pose `getCreateElement()` dans `request.p.php` ou `admin/request.p.php` : la demande relue,
	 * et le côté de l'action, jamais celui du POST.
	 */
	private function buildMessage(ClientRequest $e, string $side, array $input): ClientRequestMessage {

		$eClientRequestMessage = new ClientRequestMessage([
			'request' => $this->getRead($e),
			'side' => $side,
		]);

		$eClientRequestMessage->build(ClientRequestMessageLib::getPropertiesCreate(), $input, new \PropertyList('create'));

		return $eClientRequestMessage;

	}

	/**
	 * Le parcours de `ClientRequestMessagePage::doCreate()`, depuis le compte connecté.
	 */
	private function createMessage(ClientRequest $e, string $side, string $content = 'Où en est ma demande ?'): ClientRequestMessage {

		$fw = new \FailWatch();

		$eClientRequestMessage = $this->buildMessage($e, $side, ['content' => $content]);

		$this->assertTrue($eClientRequestMessage->canCreate(), 'le compte connecté écrit de ce côté');

		if($fw->ok()) {
			ClientRequestMessageLib::create($eClientRequestMessage);
		}

		$this->assertTrue($fw->ok(), 'le message passe : '.$fw);

		return $eClientRequestMessage;

	}

	public function testOnlyTheRequesterAndTheTeamWrite(): void {

		$e = $this->create();

		$this->assertTrue(new ClientRequestMessage(['request' => $this->getRead($e), 'side' => ClientRequestMessage::REQUESTER])->canCreate(), 'le demandeur écrit sur sa demande');
		$this->assertFalse(new ClientRequestMessage(['request' => $this->getRead($e), 'side' => ClientRequestMessage::TEAM])->canCreate(), 'pas du côté de l\'équipe');

		\user\ConnectionLib::setOnline($this->eUserOther);
		$this->assertFalse(new ClientRequestMessage(['request' => $this->getRead($e), 'side' => ClientRequestMessage::REQUESTER])->canCreate(), 'un autre compte n\'écrit pas sur la demande d\'autrui');

		\user\ConnectionLib::setOnline(new \user\User());
		$this->assertFalse(new ClientRequestMessage(['request' => $this->getRead($e), 'side' => ClientRequestMessage::REQUESTER])->canCreate(), 'un visiteur non plus');

		\user\ConnectionLib::setOnline($this->getAdmin());
		$this->assertTrue(new ClientRequestMessage(['request' => $this->getRead($e), 'side' => ClientRequestMessage::TEAM])->canCreate(), 'l\'équipe écrit de son côté');

		$eClientRequestMessage = new ClientRequestMessage(['request' => $this->getRead($e), 'side' => ClientRequestMessage::REQUESTER]);
		$this->assertFalse($eClientRequestMessage->canUpdate(), 'un message ne se modifie pas');
		$this->assertFalse($eClientRequestMessage->canDelete(), 'ni ne s\'efface');

	}

	public function testMessageKeepsTheSideOfTheAction(): void {

		$e = $this->create();

		\user\ConnectionLib::setOnline($this->eUserOther);
		$eClientRequestOther = $this->create(['appName' => 'Carnet d\'autrui']);
		\user\ConnectionLib::setOnline($this->eUser);

		$eClientRequestMessage = $this->buildMessage($e, ClientRequestMessage::REQUESTER, [
			'content' => 'Bonjour',
			'side' => ClientRequestMessage::TEAM,
			'user' => $this->eUserOther['id'],
			'request' => $eClientRequestOther['id'],
		]);

		$this->assertEquals(ClientRequestMessage::REQUESTER, $eClientRequestMessage['side'], 'un côté posté est ignoré');
		$this->assertTrue($eClientRequestMessage['request']->is($e), 'comme une demande postée dans le corps');
		$this->assertFalse($eClientRequestMessage->offsetExists('user'), 'et un auteur posté');

		$fw = new \FailWatch();
		$this->buildMessage($e, ClientRequestMessage::REQUESTER, ['content' => '']);
		$this->assertTrue($fw->has('ClientRequestMessage::content.check'), 'un message vide est refusé');

	}

	public function testMessageMailsTheOtherSide(): void {

		$e = $this->create();

		$this->createMessage($e, ClientRequestMessage::REQUESTER, "Une précision <b>utile</b>\nsur deux lignes.");

		$this->assertEquals(2, count($this->teamMails), 'le message du demandeur part à l\'équipe');
		$this->assertEquals(1, count($this->discords), 'sans rien poster sur le salon, qui ne signale que la demande');
		$this->assertEquals([], $this->mails, 'ni rien au demandeur');

		// L'e-mail relit le compte en base, où il garde ses vrais nom et adresse.
		$eUserRequester = \user\User::model()
			->select(['firstName', 'lastName', 'email'])
			->whereId($this->eUser)
			->get();

		$format = $this->teamMails[1];

		$this->assertEquals('Message de '.(($eUserRequester['firstName'] === NULL) ? $eUserRequester['lastName'] : $eUserRequester['firstName'].' '.$eUserRequester['lastName']).' sur sa demande d\'accès à l\'API pour Carnet de maraîchage', $format['title'], 'l\'objet est du texte et nomme le demandeur');
		$this->assertTrue(str_contains($format['quote'], encode('<b>utile</b>')), 'le message est cité échappé');
		$this->assertEquals(\Lime::getUrl().'/api/admin/request/'.$e['id'], $format['buttonUrl'], 'l\'e-mail mène à la page de la demande');

		$eUserAdmin = $this->getAdmin();
		\user\ConnectionLib::setOnline($eUserAdmin);

		$this->createMessage($e, ClientRequestMessage::TEAM, 'Nous regardons votre demande.');

		$this->assertEquals(2, count($this->teamMails), 'le message de l\'équipe ne lui revient pas');
		$this->assertEquals(1, count($this->discords), 'ni sur le salon');
		$this->assertEquals(1, count($this->mails), 'il part au demandeur');

		[$to, $format] = $this->mails[0];

		$this->assertEquals($eUserRequester['email'], $to, 'à l\'adresse de son compte');
		$this->assertEquals(\Lime::getUrl().'/api/demandes?request='.$e['id'], $format['buttonUrl'], 'qui le mène au fil de sa demande');
		$this->assertFalse(str_contains($format['title'].$format['heroTitle'].$format['content'], (string)$eUserAdmin['lastName']), 'sans nommer celui de l\'équipe qui écrit');

		$this->assertEquals(2, ClientRequestMessage::model()->whereRequest($e)->count(), 'les deux messages sont écrits');

	}

	/**
	 * Les dates du non-lu sont à la seconde : un message écrit à la seconde de la lecture reste non lu.
	 */
	/**
	 * Le nom d'un membre de l'équipe est une donnée personnelle que le demandeur n'a pas à lire : un contrat que l'œil
	 * ne vérifie pas sur un compte qui est aussi de l'équipe.
	 */
	public function testRequesterThreadSignsAsTheTeam(): void {

		$e = $this->create();

		$eUserAdmin = $this->getAdmin();
		\user\ConnectionLib::setOnline($eUserAdmin);

		$this->createMessage($e, ClientRequestMessage::TEAM, 'Nous regardons votre demande.');

		$eClientRequest = $this->getRead($e);
		$cClientRequestMessage = ClientRequestMessageLib::getByRequest($eClientRequest);
		ClientRequestMessageLib::fillRead($cClientRequestMessage);

		$requester = new ClientRequestMessageUi()->getThread($eClientRequest, $cClientRequestMessage, 0, ClientRequestMessage::REQUESTER);
		$team = new ClientRequestMessageUi()->getThread($eClientRequest, $cClientRequestMessage, 0, ClientRequestMessage::TEAM);

		$this->assertFalse(str_contains($requester, encode($eUserAdmin['lastName'])), 'le demandeur ne lit pas le nom de qui a écrit');
		$this->assertFalse(str_contains($requester, '/user/admin/?id='.$eUserAdmin['id']), 'ni le lien vers son compte');
		$this->assertFalse(str_contains($requester, 'media-circle-view'), 'ni sa vignette');
		$this->assertTrue(str_contains($team, 'media-circle-view'), 'que l\'équipe voit');
		$this->assertTrue(str_contains($team, encode($eUserAdmin['lastName'])), 'l\'équipe le lit');

	}

	public function testUnreadToTheSecond(): void {

		$this->setClock('2026-11-09 10:00:00');

		$e = $this->create();

		$this->assertTrue($this->getRead($e)['teamUnread'], 'une demande que l\'équipe n\'a jamais ouverte est non lue');

		$this->setClock('2026-11-09 10:00:05');
		ClientRequestMessageLib::markRead($e, ClientRequestMessage::TEAM);
		$this->assertFalse($this->getRead($e)['teamUnread'], 'ouverte, elle est lue');

		$this->setClock('2026-11-09 10:01:00');
		$this->createMessage($e, ClientRequestMessage::REQUESTER);
		ClientRequestMessageLib::markRead($e, ClientRequestMessage::TEAM);

		$eClientRequest = $this->getRead($e);
		$this->assertTrue($eClientRequest['teamUnread'], 'un message de la seconde de la lecture reste non lu');

		$cClientRequestMessage = ClientRequestMessageLib::getByRequest($eClientRequest);
		ClientRequestMessageLib::fillUnread($eClientRequest, $cClientRequestMessage, ClientRequestMessage::TEAM);
		$this->assertTrue($cClientRequestMessage->first()['unread'], 'le fil le marque aussi');

		$this->setClock('2026-11-09 10:01:01');
		ClientRequestMessageLib::markRead($e, ClientRequestMessage::TEAM);
		$this->assertFalse($this->getRead($e)['teamUnread'], 'la lecture suivante l\'éteint');

		\user\ConnectionLib::setOnline($this->getAdmin());

		$this->setClock('2026-11-09 11:00:00');
		$this->createMessage($e, ClientRequestMessage::TEAM, 'Nous regardons votre demande.');

		$this->assertEquals(1, ClientRequestLib::countUnreadByUser($this->eUser), 'Mon compte signale la réponse au demandeur');
		$this->assertEquals(0, ClientRequestLib::countUnreadByUser($this->eUserOther), 'et rien à un autre compte');
		$this->assertTrue($this->getRead($e)->isRequesterUnread(), 'la demande la porte en non lu');

		$cClientRequest = ClientRequestLib::getByUser($this->eUser);
		$this->assertEquals([FALSE, TRUE], array_values($cClientRequest[$e['id']]['cClientRequestMessage']->getColumn('unread')), 'le demandeur ne voit en non lu que le message de l\'équipe');
		$this->assertEquals(1, $cClientRequest[$e['id']]['unread'], 'et l\'onglet de la demande le compte');

		$this->setClock('2026-11-09 11:00:01');
		ClientRequestMessageLib::markRead($e, ClientRequestMessage::REQUESTER);
		$this->assertEquals(0, ClientRequestLib::countUnreadByUser($this->eUser), 'lue, elle ne se signale plus');
		$this->assertFalse($this->getRead($e)['teamUnread'], 'la lecture du demandeur ne touche pas celle de l\'équipe');

	}

	public function testAdminListsUnreadFirst(): void {

		$this->setClock('2026-11-09 10:00:00');

		$eClientRequestUnread = $this->create(['appName' => 'Carnet non lu']);
		$eClientRequestRead = $this->create(['appName' => 'Carnet lu']);

		$this->setClock('2026-11-09 10:00:05');
		ClientRequestMessageLib::markRead($eClientRequestUnread, ClientRequestMessage::TEAM);
		ClientRequestMessageLib::markRead($eClientRequestRead, ClientRequestMessage::TEAM);

		$this->setClock('2026-11-09 10:01:00');
		$this->createMessage($eClientRequestUnread, ClientRequestMessage::REQUESTER);

		$cClientRequest = ClientRequestLib::getForAdmin(TRUE);

		$ids = array_values(array_intersect($cClientRequest->getIds(), [$eClientRequestRead['id'], $eClientRequestUnread['id']]));

		$this->assertEquals([$eClientRequestUnread['id'], $eClientRequestRead['id']], $ids, 'la demande au message non lu passe devant, bien que plus ancienne');
		$this->assertEquals(ClientRequestMessage::REQUESTER, $cClientRequest[$eClientRequestUnread['id']]['lastSide'], 'son dernier échange est celui du demandeur');
		$this->assertEquals('2026-11-09 10:01:00', $cClientRequest[$eClientRequestUnread['id']]['lastAt'], 'à la date de son message');
		$this->assertEquals(NULL, $cClientRequest[$eClientRequestRead['id']]['lastSide'], 'une demande sans échange n\'en porte pas');

	}

	public function testThrottleMessagesByAccount(): void {

		if($this->assertDecorPresent(\Cache::isDisabled() === FALSE, 'le cache actif sur ce poste, qui compte les messages') === FALSE) {
			return;
		}

		$e = $this->create();

		for($message = 0; $message < ClientRequestMessageLib::LIMIT_THROTTLE_USER; $message++) {
			$this->createMessage($e, ClientRequestMessage::REQUESTER);
		}

		$fw = new \FailWatch();
		ClientRequestMessageLib::create($this->buildMessage($e, ClientRequestMessage::REQUESTER, ['content' => 'Encore un']));

		$this->assertTrue($fw->has('ClientRequestMessage::throttled'), 'le message de trop est refusé');
		$this->assertEquals(ClientRequestMessageLib::LIMIT_THROTTLE_USER, ClientRequestMessage::model()->whereRequest($e)->count(), 'sans rien écrire');
		$this->assertEquals(ClientRequestMessageLib::LIMIT_THROTTLE_USER + 1, count($this->teamMails), 'ni rien envoyer');

		\user\ConnectionLib::setOnline($this->getAdmin());
		$this->createMessage($e, ClientRequestMessage::TEAM, 'Nous regardons votre demande.');

		$this->assertEquals(1, count($this->mails), 'l\'équipe n\'a pas de plafond');

	}

	/**
	 * Le parcours de `doDecide` sur un accord, depuis le compte connecté : la demande lue par la page, le message
	 * facultatif, le client construit d'après la demande, l'application remplacée relue, puis le Lib.
	 */
	private function accept(ClientRequest $e, ?array $scopes = NULL, ?int $clientPrevious = NULL, string $content = ''): \FailWatch {

		$fw = new \FailWatch();

		$eClientRequest = $this->getRead($e);

		$eClientRequestMessage = new ClientRequestMessage();

		if($content !== '') {
			$eClientRequestMessage['request'] = $eClientRequest;
			$eClientRequestMessage['side'] = ClientRequestMessage::TEAM;
			$eClientRequestMessage->build(ClientRequestMessageLib::getPropertiesCreate(), ['content' => $content], new \PropertyList('create'));
		}

		$eClient = new Client();
		$eClient->build(ClientLib::getPropertiesCreate(), [
			'name' => $eClientRequest['appName'],
			'redirectUris' => implode("\n", $eClientRequest['redirectUris']),
			'cScope' => $scopes ?? ClientRequestLib::getNamesRequested($eClientRequest),
		], new \PropertyList('create'));

		$eClientPrevious = ClientRequestLib::getClientPrevious($eClientRequest, $clientPrevious);

		if($fw->ok()) {
			ClientRequestLib::accept($eClientRequest, $eClient, $eClientPrevious, $eClientRequestMessage);
		}

		return $fw;

	}

	private function refuse(ClientRequest $e, string $content): \FailWatch {

		$fw = new \FailWatch();

		$eClientRequest = $this->getRead($e);

		$eClientRequestMessage = new ClientRequestMessage([
			'request' => $eClientRequest,
			'side' => ClientRequestMessage::TEAM,
		]);
		$eClientRequestMessage->build(ClientRequestMessageLib::getPropertiesCreate(), ['content' => $content], new \PropertyList('create'));

		if($fw->ok()) {
			ClientRequestLib::refuse($eClientRequest, $eClientRequestMessage);
		}

		return $fw;

	}

	private function getScopeNames(Client $eClient): array {

		$names = ClientScope::model()
			->select(['scope' => ['name']])
			->whereClient($eClient)
			->getCollection()
			->getColumnCollection('scope')
			->getColumn('name');

		sort($names);

		return $names;

	}

	public function testAcceptCreatesOneClient(): void {

		$e = $this->create();

		$eUserAdmin = $this->getAdmin();
		\user\ConnectionLib::setOnline($eUserAdmin);

		$this->assertTrue($this->getRead($e)->canUpdate() and $this->getRead($e)->acceptDecide(), 'l\'équipe décide d\'une demande en attente');

		$fw = $this->accept($e, content: "Bienvenue <b>parmi</b> nous.");
		$this->assertTrue($fw->ok(), 'l\'accord passe : '.$fw);

		$eClientRequest = $this->getRead($e);

		$this->assertEquals(ClientRequest::ACCEPTED, $eClientRequest['status'], 'la demande est accordée');
		$this->assertTrue($eClientRequest['statusBy']->is($eUserAdmin), 'par le membre de l\'équipe connecté');
		$this->assertTrue($eClientRequest['statusAt'] !== NULL, 'à une date');
		$this->assertTrue($eClientRequest['client']->notEmpty(), 'avec son application');

		$eClient = ClientLib::getById($eClientRequest['client']['id']);

		$this->assertEquals('Carnet de maraîchage', $eClient['name'], 'l\'application porte le nom de la demande');
		$this->assertEquals(['https://carnet.example.org/oauth/retour', 'http://127.0.0.1:5173/oauth/retour'], $eClient['redirectUris'], 'et ses adresses de retour');
		$this->assertEquals(Client::ACTIVE, $eClient['status'], 'elle est active');
		$this->assertFalse($eClient['isConfidential'], 'publique, sans secret, comme tout client PKCE');
		$this->assertEquals(['production.parcel:read', 'production.tasks:read', 'production.tasks:write'], $this->getScopeNames($eClient), 'les droits demandés, avec la lecture de chaque écriture');

		$cClientRequestMessage = ClientRequestMessageLib::getByRequest($eClientRequest);
		$this->assertEquals(1, $cClientRequestMessage->count(), 'le message de l\'équipe entre dans les échanges');
		$this->assertEquals(ClientRequestMessage::TEAM, $cClientRequestMessage->first()['side'], 'de son côté');

		$this->assertEquals(1, count($this->mails), 'un seul e-mail part au demandeur, celui de l\'accord');

		[, $format] = $this->mails[0];

		$this->assertEquals($eClient['clientId'], $format['value'], 'il porte le client_id');
		$this->assertTrue(str_contains($format['quote'], encode('<b>parmi</b>')), 'et cite le message échappé');
		$this->assertFalse(isset($format['facts']['Non accordé']), 'sans droit retiré, il n\'en liste aucun');

		$fw = $this->accept($e);
		$this->assertTrue($fw->has('ClientRequest::decided'), 'un second accord, qui a lu la demande en attente, est refusé sous verrou');
		$this->assertEquals(1, ClientRequest::model()->whereId($e['id'])->whereClient($eClient)->count(), 'la demande garde sa première application');
		$this->assertEquals(1, count($this->mails), 'et rien ne repart');
		$this->assertFalse($this->getRead($e)->acceptDecide(), 'la page ne propose plus de décider');

	}

	public function testAcceptKeepsOnlyRequestedRights(): void {

		$e = $this->create();

		\user\ConnectionLib::setOnline($this->getAdmin());

		$fw = $this->accept($e, ['production.tasks:write', 'production.parcel:read', 'commercialisation.sales:read']);
		$this->assertTrue($fw->has('Client::cScope.requested'), 'un droit que la demande ne porte pas est refusé');
		$this->assertEquals(ClientRequest::WAITING, $this->getRead($e)['status'], 'sans rien écrire');
		$this->assertEquals([], $this->mails, 'ni rien envoyer');

		$fw = $this->accept($e, ['production.tasks:read', 'production.parcel:read']);
		$this->assertTrue($fw->ok(), 'l\'équipe retire l\'écriture des interventions : '.$fw);

		$eClient = ClientLib::getById($this->getRead($e)['client']['id']);
		$this->assertEquals(['production.parcel:read', 'production.tasks:read'], $this->getScopeNames($eClient), 'l\'application garde leur lecture');

		[, $format] = $this->mails[0];
		$this->assertEquals(['Droits accordés', 'Non accordé'], array_keys($format['facts']), 'l\'e-mail liste les droits accordés, puis ceux qui ne le sont pas');
		$this->assertTrue(str_contains($format['facts']['Non accordé'], 'écriture'), 'ici l\'écriture des interventions');
		$this->assertTrue($format['quote'] === NULL, 'sans message, il ne cite rien');

	}

	public function testAcceptDisablesThePreviousClient(): void {

		$eClientRequestFirst = $this->create(['appName' => 'Carnet, première version']);

		\user\ConnectionLib::setOnline($this->eUserOther);
		$eClientRequestOther = $this->create(['appName' => 'Carnet d\'autrui']);

		$eUserAdmin = $this->getAdmin();
		\user\ConnectionLib::setOnline($eUserAdmin);

		$this->assertTrue($this->accept($eClientRequestFirst)->ok(), 'la première demande est accordée');
		$this->assertTrue($this->accept($eClientRequestOther)->ok(), 'celle d\'un autre compte aussi');

		$eClientFirst = $this->getRead($eClientRequestFirst)['client'];
		$eClientOther = $this->getRead($eClientRequestOther)['client'];

		\user\ConnectionLib::setOnline($this->eUser);
		$eClientRequestSecond = $this->create(['appName' => 'Carnet, seconde version']);
		\user\ConnectionLib::setOnline($eUserAdmin);

		$this->assertEquals([$eClientFirst['id']], ClientRequestLib::getClientsByUser($this->eUser)->getIds(), 'l\'équipe choisit parmi les applications accordées au compte');

		$fw = $this->accept($eClientRequestSecond, clientPrevious: $eClientOther['id']);
		$this->assertTrue($fw->has('ClientRequest::clientPrevious.check'), 'l\'application d\'un autre compte ne se remplace pas');

		$fw = $this->accept($eClientRequestSecond, clientPrevious: ClientLib::getPersonalClient()['id']);
		$this->assertTrue($fw->has('ClientRequest::clientPrevious.check'), 'ni le client des clés personnelles');

		$this->assertEquals(ClientRequest::WAITING, $this->getRead($eClientRequestSecond)['status'], 'la demande attend toujours');

		$this->assertTrue($this->accept($eClientRequestSecond, clientPrevious: $eClientFirst['id'])->ok(), 'l\'accord remplace la première application');

		$this->assertEquals(Client::DISABLED, ClientLib::getById($eClientFirst['id'])['status'], 'elle est désactivée');
		$this->assertEquals(Client::ACTIVE, ClientLib::getById($this->getRead($eClientRequestSecond)['client']['id'])['status'], 'la nouvelle est active');
		$this->assertEquals(Client::ACTIVE, ClientLib::getById($eClientOther['id'])['status'], 'celle d\'autrui n\'a pas bougé');
		$this->assertEquals(0, AccessToken::model()->whereClient($eClientFirst)->whereRevoked(FALSE)->count(), 'l\'ancienne n\'a plus de jeton ouvert');
		$this->assertEquals([$this->getRead($eClientRequestSecond)['client']['id']], ClientRequestLib::getClientsByUser($this->eUser)->getIds(), 'une application désactivée ne se propose plus');

	}

	public function testRefuseNeedsReason(): void {

		$e = $this->create();

		\user\ConnectionLib::setOnline($this->getAdmin());

		$fw = $this->refuse($e, '');
		$this->assertTrue($fw->has('ClientRequestMessage::content.check'), 'un refus sans motif est refusé');
		$this->assertEquals(ClientRequest::WAITING, $this->getRead($e)['status'], 'la demande attend toujours');

		$fw = $this->refuse($e, "Le site ne dit pas <b>qui</b> édite l'application.");
		$this->assertTrue($fw->ok(), 'le refus passe : '.$fw);

		$eClientRequest = $this->getRead($e);
		$this->assertEquals(ClientRequest::REFUSED, $eClientRequest['status'], 'la demande est refusée');
		$this->assertTrue($eClientRequest['client']->empty(), 'sans application');
		$this->assertEquals(1, ClientRequestMessage::model()->whereRequest($e)->count(), 'le motif entre dans les échanges');

		$this->assertEquals(1, count($this->mails), 'un seul e-mail part, celui du refus');
		[, $format] = $this->mails[0];
		$this->assertTrue(str_contains($format['quote'], encode('<b>qui</b>')), 'il cite le motif échappé');

		$this->assertTrue($this->refuse($e, 'Encore')->has('ClientRequest::decided'), 'une demande refusée ne se décide plus');
		$this->assertEquals([], ClientRequestLib::getForAdmin(FALSE)->find(fn(ClientRequest $eClientRequest) => $eClientRequest->is($e))->getIds(), 'la liste de l\'équipe ne la montre qu\'avec les refusées');
		$this->assertEquals([$e['id']], ClientRequestLib::getForAdmin(TRUE)->find(fn(ClientRequest $eClientRequest) => $eClientRequest->is($e))->getIds(), 'où elle figure');

	}

	public function testCountWaitingLeavesDecided(): void {

		$nClientRequestWaiting = ClientRequestLib::countWaiting();

		$eClientRequestAccepted = $this->create(['appName' => 'Carnet accordé']);
		$eClientRequestRefused = $this->create(['appName' => 'Carnet refusé']);
		$this->create(['appName' => 'Carnet en attente']);

		$this->assertEquals($nClientRequestWaiting + 3, ClientRequestLib::countWaiting(), 'chaque demande déposée attend une décision');

		\user\ConnectionLib::setOnline($this->getAdmin());

		$this->assertTrue($this->accept($eClientRequestAccepted)->ok(), 'l\'accord passe');
		$this->assertTrue($this->refuse($eClientRequestRefused, 'Le site ne dit pas qui édite l\'application.')->ok(), 'le refus passe');

		$this->assertEquals($nClientRequestWaiting + 1, ClientRequestLib::countWaiting(), 'une demande accordée ou refusée n\'attend plus');

	}

	public function testThreadClosesAfterDecision(): void {

		$e = $this->create();

		$this->eUser['verified'] = FALSE;
		$this->assertFalse(new ClientRequestMessage(['request' => $this->getRead($e), 'side' => ClientRequestMessage::REQUESTER])->canCreate(), 'un compte passé à une adresse non vérifiée n\'écrit plus');
		$this->eUser['verified'] = TRUE;

		$this->assertTrue(new ClientRequestMessage(['request' => $this->getRead($e)])->acceptCreate(), 'une demande en attente reçoit des messages');

		\user\ConnectionLib::setOnline($this->getAdmin());
		$this->assertTrue($this->accept($e)->ok(), 'la demande est accordée');

		$this->assertFalse(new ClientRequestMessage(['request' => $this->getRead($e), 'side' => ClientRequestMessage::TEAM])->acceptCreate(), 'les échanges sont fermés, pour l\'équipe');
		\user\ConnectionLib::setOnline($this->eUser);
		$this->assertFalse(new ClientRequestMessage(['request' => $this->getRead($e), 'side' => ClientRequestMessage::REQUESTER])->acceptCreate(), 'comme pour le demandeur');

	}

	public function testWebsiteIsHttp(): void {

		$fw = new \FailWatch();
		$this->build(['website' => 'ftp://carnet.example.org', 'privacyUrl' => 'ftp://carnet.example.org/confidentialite']);

		$this->assertTrue($fw->has('ClientRequest::website.scheme'), 'un site en ftp est refusé');
		$this->assertTrue($fw->has('ClientRequest::privacyUrl.scheme'), 'une politique en ftp aussi');

	}

	public function testRedirectUrisForeign(): void {

		$foreign = fn(string $website, array $redirectUris) => ClientRequestLib::getRedirectUrisForeign(new ClientRequest(['website' => $website, 'redirectUris' => $redirectUris]));

		$this->assertEquals([], $foreign('https://site.fr', ['https://site.fr/retour', 'https://APP.Site.fr:8443/retour', 'http://127.0.0.1:3000/', 'http://[::1]:3000/']), 'le même domaine, un sous-domaine en majuscules sur un autre port et la boucle locale ne sont pas signalés');
		$this->assertEquals([], $foreign('https://www.site.fr', ['https://app.site.fr/retour']), 'www. se retire du site');
		$this->assertEquals(['https://autre-site.fr/retour'], $foreign('https://site.fr', ['https://autre-site.fr/retour']), 'un domaine qui finit comme le site n\'en est pas un sous-domaine');
		$this->assertEquals(['https://site.fr/retour'], $foreign('https://app.site.fr', ['https://site.fr/retour']), 'le domaine parent d\'un site n\'est pas le sien');

	}

	public function testAuthorizeReadsTheRequest(): void {

		$e = $this->create(['organization' => NULL]);

		\user\ConnectionLib::setOnline($this->getAdmin());
		$this->accept($e);

		$eClient = ClientLib::getById($this->getRead($e)['client']['id']);
		$eClientRequest = ClientRequestLib::getByClientId($eClient['clientId']);

		$this->assertEquals('https://carnet.example.org', $eClientRequest['website'], 'l\'écran d\'autorisation lit le site de la demande');
		$this->assertEquals(NULL, $eClientRequest['organization'], 'et une organisation absente');
		$this->assertFalse($eClientRequest->offsetExists('user'), 'jamais le demandeur');
		$this->assertTrue(ClientRequestLib::getByClientId('inconnu')->empty(), 'une application sans demande n\'a rien à montrer');

	}

	public function testRightsByDomainKeepTheHighest(): void {

		$cScope = new \Collection();

		// Dans le désordre, et la lecture d'un usage dont l'écriture est aussi accordée
		foreach(['production.tasks:write', 'general.structure:read', 'production.tasks:read', 'production.crops:read'] as $name) {
			$cScope[] = new Scope(['name' => $name]);
		}

		$rightsByDomain = ClientRequestLib::getRightsByDomain($cScope);

		$this->assertEquals(['general', 'production'], array_keys($rightsByDomain), 'les domaines dans l\'ordre de l\'écran de consentement');
		$this->assertEquals(['production.crops' => 'read', 'production.tasks' => 'write'], $rightsByDomain['production']['usages'], 'un usage garde son niveau le plus haut, dans l\'ordre de OAUTH_SCOPE_NAMES');
		$this->assertEquals(1, $rightsByDomain['production']['writes'], 'la tête du pli compte les usages en écriture');
		$this->assertEquals(0, $rightsByDomain['general']['writes'], 'et zéro pour un domaine en lecture');

	}

}
?>
