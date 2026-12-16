<?php
namespace user;

/**
 * Le bac à sable et la démo ferment Mon compte, les informations personnelles et l'avatar (décidé le 2026-11-21) :
 * leurs comptes portent une identité fictive, qui ne se remplace pas par la vraie. Le réglage se pose dans leur bloc
 * de main/Lime.s.php, le test le ferme lui-même.
 *
 * Chaque route est jouée fermée puis ouverte : sans le témoin ouvert, une route qui refuserait tout passerait pour
 * fermée. Les écrans se refusent comme une page absente, les actions par le message du refus.
 *
 * Non joué ici : le démarrage sous l'environnement du bac à sable et de la démo, où le réglage vaut faux sans qu'un
 * test le pose, l'entrée du menu du compte et le bouton de l'avatar sur les scènes, qui se voient dans Chrome.
 *
 * Lancement : dev/test package=user file=AccountClosed
 */
class AccountClosedTest extends \dev\TransactionTest {

	const FAIL = 'user\User::account.closed';

	private bool $accountOpenInitial;

	private User $eUserInitial;

	protected function getTransactionModel(): \ModuleModel {
		return User::model();
	}

	public function setUp(): void {

		$this->accountOpenInitial = UserSetting::$accountOpen;
		$this->eUserInitial = ConnectionLib::getOnline();

		parent::setUp();

		$eUser = new User([
			'firstName' => 'zzTest',
			'lastName' => 'Compte fermé',
			'email' => 'zztest.account.'.uniqid().'@example.org',
			'visibility' => User::PRIVATE,
			'roleCustomer' => TRUE,
			'roleProducer' => FALSE,
			'roleConsultant' => FALSE,
			'roleTeacher' => FALSE
		]);

		// Sans `build()` : le décor pose un compte comme le canal en pose un, sans formulaire à valider
		UserLib::create($eUser);

		ConnectionLib::setOnline(UserLib::getById($eUser['id']));

	}

	public function tearDown(): void {

		parent::tearDown();

		ConnectionLib::setOnline($this->eUserInitial);

		UserSetting::$accountOpen = $this->accountOpenInitial;

	}

	public function testDevKeepsTheAccountOpen(): void {

		$this->assertEquals(ENV_DEV, LIME_ENV, 'le test tourne en dev');
		$this->assertEquals(TRUE, UserSetting::$accountOpen, 'hors du bac à sable et de la démo, le compte se règle sur place');

	}

	/** Les écrans se refusent comme une page absente. */
	public function testScreensAreAbsent(): void {

		$screens = [
			['GET', 'main/account', 'index'],
			['GET', 'user/settings', 'updateUser'],
			['GET', 'user/avatar', 'index'],
		];

		foreach($screens as [$method, $page, $action]) {

			UserSetting::$accountOpen = FALSE;

			$this->assertEquals([\NotExistsAction::class, NULL], $this->callRoute($method, $page, $action), $page.':'.$action.' fermée est absente');

			UserSetting::$accountOpen = TRUE;

			$this->assertTrue($this->callRoute($method, $page, $action)[0] !== \NotExistsAction::class, 'témoin : '.$page.':'.$action.' ouverte est servie');

		}

	}

	/** Les actions se refusent avant de lire l'envoi : le compte reste tel qu'il était. */
	public function testActionsRefuse(): void {

		$actions = [
			['POST', 'user/update', 'doUpdate', []],
			['POST', 'user/avatar', 'doReleasePhoto', []],
			['POST', 'user/avatarUpload', 'doClear', []],
			['POST', 'user/avatarUpload', 'doPhoto', []],
			// Les quatre gestes de la page des médias passent par `UserVignetteLib::buildElement()` : un suffit
			['POST', 'media/index', 'delete', ['type' => 'user-vignette']],
		];

		foreach($actions as [$method, $page, $action, $input]) {

			UserSetting::$accountOpen = FALSE;

			$this->assertEquals([\FailAction::class, self::FAIL], $this->callRoute($method, $page, $action, $input), $page.':'.$action.' fermée refuse');

			UserSetting::$accountOpen = TRUE;

			$this->assertTrue($this->callRoute($method, $page, $action, $input) !== [\FailAction::class, self::FAIL], 'témoin : '.$page.':'.$action.' ouverte ne lève pas ce refus');

		}

	}

	/** L'envoi d'un modèle d'avatar se ferme avec l'éditeur. */
	public function testAvatarUploadIsClosed(): void {

		UserSetting::$accountOpen = FALSE;

		$this->assertEquals([\NotExpectedAction::class, NULL], $this->callRoute('GET', 'user/avatarUpload', 'skill'), 'fermé, le skill de l\'envoi est refusé');

	}

	/**
	 * Le nom d'une personne qui a un compte ne se règle pas non plus depuis l'équipe de sa structure : sur le bac à
	 * sable, un compte du canal est privé et membre de sa structure de test. Une personne sans compte s'y renomme
	 * encore. Joué sous l'administrateur de la ferme F4 du décor, sur son membre privé et sur sa personne sans compte,
	 * renommée à son propre nom pour ne rien changer au décor.
	 */
	public function testPrivateRenameIsClosed(): void {

		$eUserAdmin = UserLib::getByEmail('decor.f4.admin@example.org');
		$eUserMember = UserLib::getByEmail('decor.f4.membre@example.org', ['id']);
		$eUserGhost = UserLib::getByEmail('decor.f4.sorti@example.org', ['id', 'firstName', 'lastName']);

		if($eUserAdmin->empty() or $eUserMember->empty() or $eUserGhost->empty()) {
			$this->assertFail('les comptes decor.f4.admin, decor.f4.membre et decor.f4.sorti du décor manquent à la base de dev');
			return;
		}

		ConnectionLib::setOnline($eUserAdmin);

		$inputMember = ['structure' => \structure\FixtureLib::F4, 'user' => $eUserMember['id']];
		$inputGhost = ['structure' => \structure\FixtureLib::F4, 'user' => $eUserGhost['id']];

		UserSetting::$accountOpen = FALSE;

		$this->assertEquals([\NotExistsAction::class, NULL], $this->callRoute('GET', 'structure/member', 'updatePrivate', $inputMember), 'fermé, l\'écran du renommage d\'un compte est absent');
		$this->assertEquals([\FailAction::class, self::FAIL], $this->callRoute('POST', 'structure/member', 'doUpdatePrivate', $inputMember), 'fermé, le renommage d\'un compte refuse');

		$this->assertEquals([\ViewAction::class, NULL], $this->callRoute('GET', 'structure/member', 'updatePrivate', $inputGhost), 'fermé, l\'écran du renommage d\'une personne sans compte s\'ouvre');
		$this->assertEquals([\BackAction::class, NULL], $this->callRoute('POST', 'structure/member', 'doUpdatePrivate', $inputGhost + ['firstName' => $eUserGhost['firstName'], 'lastName' => $eUserGhost['lastName']]), 'fermé, une personne sans compte se renomme');

		UserSetting::$accountOpen = TRUE;

		$this->assertEquals([\ViewAction::class, NULL], $this->callRoute('GET', 'structure/member', 'updatePrivate', $inputMember), 'témoin : ouvert, l\'écran du renommage d\'un compte s\'ouvre');
		$this->assertTrue($this->callRoute('POST', 'structure/member', 'doUpdatePrivate', $inputMember) !== [\FailAction::class, self::FAIL], 'témoin : ouvert, le renommage d\'un compte ne lève pas ce refus');

	}

	/**
	 * Le téléphone et l'adresse de livraison s'écrivent sur le compte depuis le panier d'une boutique, une adresse que
	 * le www de la démo et du bac à sable mène à PHP. Hors circuitscourts.fr, l'hôte n'en refuse aucune : la boutique
	 * n'a pas besoin d'exister. Le témoin poste un téléphone vide sur un compte qui n'en a pas.
	 */
	public function testShopBasketIsClosed(): void {

		$eUser = UserLib::getByEmail('decor.f1.admin@example.org');

		if($eUser->empty() or $eUser['phone'] !== NULL) {
			$this->assertFail('le compte decor.f1.admin du décor manque à la base de dev, ou porte un téléphone');
			return;
		}

		ConnectionLib::setOnline($eUser);

		$input = ['fqn' => 'compte-ferme', 'date' => 1];

		UserSetting::$accountOpen = FALSE;

		$this->assertEquals([\FailAction::class, self::FAIL], $this->callRoute('POST', 'shop/public', '/shop/public/{fqn}/{date}/:doUpdatePhone', $input), 'fermé, le téléphone ne s\'écrit pas depuis le panier');
		$this->assertEquals([\FailAction::class, self::FAIL], $this->callRoute('POST', 'shop/public', '/shop/public/{fqn}/{date}/:doUpdateAddress', $input), 'fermé, l\'adresse ne s\'écrit pas depuis le panier');

		UserSetting::$accountOpen = TRUE;

		$this->assertTrue($this->callRoute('POST', 'shop/public', '/shop/public/{fqn}/{date}/:doUpdatePhone', $input + ['phone' => '']) !== [\FailAction::class, self::FAIL], 'témoin : ouvert, le téléphone ne lève pas ce refus');

	}

	/**
	 * La suppression du compte ne se demande plus (`SignUpLib::canUpdate()`, `drop`) : ni son panneau, ni la page où
	 * mène le refus des conditions, ni l'action. Un compte dont la suppression court encore l'annule toujours, la
	 * bannière du gabarit y menant. Sur la démo, `main\UserObserverLib::canUpdate()` ferme les deux, comme avant.
	 *
	 * Ouvert, la demande passe la garde et s'arrête faute de code reçu, sans rien écrire ni envoyer.
	 */
	public function testDropIsClosed(): void {

		$deletedAt = \session\SessionLib::exists('userDeletedAt') ? [\session\SessionLib::get('userDeletedAt')] : [];

		try {
			$this->playDrop();
		} finally {

			if($deletedAt !== []) {
				\session\SessionLib::set('userDeletedAt', $deletedAt[0]);
			} else if(\session\SessionLib::exists('userDeletedAt')) {
				\session\SessionLib::delete('userDeletedAt');
			}

		}

	}

	/**
	 * Sous un compte emprunté (`userOld` en session), aucun des trois gestes de la suppression ne se joue : ni
	 * l'envoi du code, ni la demande, ni l'annulation, même quand une suppression court.
	 */
	public function testDropRefusedUnderImpersonation(): void {

		\session\SessionLib::set('userOld', $this->eUserInitial['id'] ?? 0);

		try {

			foreach(['doSendCode', 'doClose'] as $action) {
				$this->assertEquals([\FailAction::class, 'user\User::closeExternal'], $this->callRoute('POST', 'user/close', $action), $action.' refuse sous un compte emprunté');
			}

			// Hors Lib : une suppression en cours, que seul `requestClose()` pose autrement, sur un code
			User::model()->update(ConnectionLib::getOnline(), ['deletedAt' => User::model()->now('datetime', UserSetting::CLOSE_TIMEOUT.' DAY')]);
			ConnectionLib::setOnline(UserLib::getById(ConnectionLib::getOnline()));

			$this->assertEquals([\FailAction::class, 'user\User::closeExternal'], $this->callRoute('POST', 'user/close', 'doCancel'), 'doCancel refuse sous un compte emprunté');
			$this->assertTrue(UserLib::getById(ConnectionLib::getOnline(), ['deletedAt'])['deletedAt'] !== NULL, 'la suppression en cours reste posée');

		} finally {
			\session\SessionLib::delete('userOld');
		}

	}

	private function playDrop(): void {

		UserSetting::$accountOpen = FALSE;

		$this->assertEquals([\NotExpectedAction::class, NULL], $this->callRoute('GET', 'user/settings', 'dropAccount'), 'fermé, le panneau de suppression est absent');
		$this->assertEquals([\NotExpectedAction::class, NULL], $this->callRoute('GET', 'user/close', 'index'), 'fermé, la page de suppression est absente');
		$this->assertEquals([\NotExpectedAction::class, NULL], $this->callRoute('POST', 'user/close', 'doClose', withAlternate: TRUE), 'fermé, la suppression refuse');
		$this->assertEquals(NULL, UserLib::getById(ConnectionLib::getOnline(), ['deletedAt'])['deletedAt'], 'fermé, aucune suppression n\'est posée');

		UserSetting::$accountOpen = TRUE;

		$this->assertEquals([\ViewAction::class, NULL], $this->callRoute('GET', 'user/settings', 'dropAccount'), 'témoin : ouvert, le panneau de suppression s\'ouvre');
		$this->assertEquals([\ViewAction::class, NULL], $this->callRoute('GET', 'user/close', 'index'), 'témoin : ouvert, la page de suppression s\'ouvre');
		$this->assertEquals([\FailAction::class, 'MailCode::expired'], $this->callRoute('POST', 'user/close', 'doClose'), 'témoin : ouvert, la suppression passe la garde et s\'arrête faute de code');

		// Hors Lib : une suppression demandée avant que le compte ne se ferme, que seul `requestClose()` pose autrement, sur un code
		User::model()->update(ConnectionLib::getOnline(), ['deletedAt' => User::model()->now('datetime', UserSetting::CLOSE_TIMEOUT.' DAY')]);
		ConnectionLib::setOnline(UserLib::getById(ConnectionLib::getOnline()));

		UserSetting::$accountOpen = FALSE;

		$this->assertEquals([\ViewAction::class, NULL], $this->callRoute('GET', 'user/settings', 'dropAccount'), 'fermé, le panneau d\'une suppression en cours s\'ouvre');
		$this->assertEquals([\ReloadAction::class, NULL], $this->callRoute('POST', 'user/close', 'doCancel'), 'fermé, une suppression en cours s\'annule');
		$this->assertEquals(NULL, UserLib::getById(ConnectionLib::getOnline(), ['deletedAt'])['deletedAt'], 'fermé, la suppression en cours est annulée');

	}

	/**
	 * Les liens vers l'éditeur d'avatar (l'accueil, la partie, le bourg) suivent `$data->hasAvatar`, que `Page.l.php`
	 * tire de `UserAvatarLib::isOpenByStructures()` : il se ferme avec le compte, même au membre d'une structure de
	 * production.
	 */
	public function testAvatarEditorFollowsTheAccount(): void {

		$ccStructure = new \Collection([
			\structure\Structure::PRODUCER => new \Collection([
				4000000003 => new \structure\Structure(['id' => 4000000003, 'type' => \structure\Structure::PRODUCER]),
			]),
		]);

		UserSetting::$accountOpen = FALSE;

		$this->assertFalse(UserAvatarLib::isOpenByStructures($ccStructure), 'fermé, l\'éditeur d\'avatar est fermé au membre d\'une structure de production');

		UserSetting::$accountOpen = TRUE;

		$this->assertTrue(UserAvatarLib::isOpenByStructures($ccStructure), 'témoin : ouvert, l\'éditeur d\'avatar s\'ouvre au membre d\'une structure de production');
		$this->assertFalse(UserAvatarLib::isOpenByStructures(new \Collection()), 'témoin : ouvert, l\'éditeur d\'avatar reste fermé sans structure de production');

	}

	/**
	 * Refuser les conditions mène à la suppression du compte, qui ne se demande plus : la fenêtre ne l'offre plus, et
	 * l'envoi qui la demande refuse. Le lien se cherche par son attribut `post-close`, dont dépend le refus, et non par
	 * son libellé.
	 */
	public function testTosRefusalIsClosed(): void {

		UserSetting::$accountOpen = FALSE;

		$this->assertEquals([\FailAction::class, self::FAIL], $this->callRoute('POST', 'user/tos', 'doLater', ['close' => '1']), 'fermé, le refus des conditions refuse');
		$this->assertEquals([\ViewAction::class, NULL], $this->callRoute('POST', 'user/tos', 'doLater'), 'fermé, « Plus tard » reste permis');
		$this->assertEquals([FALSE, FALSE], $this->getTosRefusal(), 'fermé, la fenêtre n\'offre plus la suppression');

		UserSetting::$accountOpen = TRUE;

		$this->assertEquals([\RedirectAction::class, NULL], $this->callRoute('POST', 'user/tos', 'doLater', ['close' => '1']), 'témoin : ouvert, le refus mène à la suppression');
		$this->assertEquals([TRUE, TRUE], $this->getTosRefusal(), 'témoin : ouvert, la fenêtre offre la suppression');

	}

	/** Le lien du refus est-il dans le pied de la fenêtre, pour une version annoncée et pour une version en vigueur ? */
	private function getTosRefusal(): array {

		return array_map(
			fn(string $state) => str_contains(new TosUi()->getPanel(\Clock::date(), $state, '/cgu.pdf')->footer, 'post-close="1"'),
			[TosLib::ANNOUNCED, TosLib::EFFECTIVE]
		);

	}

	public function testRefusalHasItsMessage(): void {
		$this->assertTrue(AlertUi::getError('User::account.closed') !== NULL);
	}

	/**
	 * La page jouée sous le compte en ligne, avec l'avatar ouvert, et l'envoi donné. `Page.l.php` ferme l'avatar avec le
	 * compte (`UserAvatarLib::isOpenByStructures()`) : ouvert ici, il laisse se lire la garde propre à chaque route.
	 * Rend la classe de l'action levée et, pour une `FailAction`, son refus. `$withAlternate` rend, pour une page
	 * refusée, l'action qu'elle sert hors de la dev : elle dit quelle garde a refusé quand deux gardes lèvent la même
	 * classe.
	 *
	 * @return array{0: string, 1: ?string}
	 */
	private function callRoute(string $method, string $page, string $action, array $input = [], bool $withAlternate = FALSE): array {

		// checkLogged() lit l'adresse de retour par défaut, que seule une requête HTTP définit
		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, $method);

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = ($method === 'GET') ? [$input, [], $input] : [[], $input, $input];

		$data = new \stdClass();
		$data->eUserOnline = ConnectionLib::getOnline();
		$data->eUserOnline['eUserAvatar'] = new UserAvatar();
		$data->hasAvatar = TRUE;
		$data->ccStructureUser = new \Collection();

		try {
			\Page::execute([[$page, $action, [], NULL]], $data);
			return ['aucune action', NULL];
		} catch(\FailAction $action) {

			$fail = new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action);

			return [\FailAction::class, is_string($fail) ? $fail : implode(', ', array_column($fail->format(), 0))];

		} catch(\NotAction $action) {

			$alternate = $withAlternate ? new \ReflectionProperty(\NotAction::class, 'alternateAction')->getValue($action) : NULL;

			return [get_class($action), ($alternate === NULL) ? NULL : get_class($alternate)];

		} catch(\Action $action) {
			return [get_class($action), NULL];
		} finally {
			$requestMethod->setValue(NULL, $requestMethodInitial);
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
		}

	}

}
?>
