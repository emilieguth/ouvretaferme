<?php
namespace user;

/**
 * Le défi d'un administrateur (`ChallengeLib`) : ce que le mot de passe ouvre, ce que le code et
 * le lien ferment, ce que cinq refus et l'expiration font, et ce que la connexion en fait.
 *
 * Tout se joue en transaction annulée par `tearDown()`, la dev étant partagée. Le compte semé est
 * poussé dans `UserSetting::$admin` le temps du cas, l'adresse est une adresse de test (TEST-NET-3),
 * le porteur des salons de l'équipe est retiré pour que rien ne parte, et le cookie de confiance se lit et s'écrit
 * dans `$_COOKIE`, qu'un cas nettoie. Le mail ne part pas : en dev, `SendLib::send()` n'envoie qu'aux
 * adresses de `MailSetting::$devSendOnly`, et l'adresse semée n'en est pas.
 *
 * Les compteurs d'essais vivent dans Redis : les cas qui comptent les refus se passent quand le
 * cache est désactivé, et le disent.
 *
 * Lancement : dev/test package=user file=Challenge
 */
class ChallengeTest extends \Test {

	const IP = '203.0.113.77';
	const PASSWORD = 'zzTestMotDePasseJuste42';

	private array $serverInitial;
	private array $cookieInitial;
	private array $adminInitial;
	private bool $challengeInitial;
	private ?\Closure $senderInitial;
	private ?\Closure $teamChannelSender;

	private User $eUser;

	public function setUp(): void {

		$this->serverInitial = $_SERVER;
		$_SERVER['REMOTE_ADDR'] = self::IP;

		$this->cookieInitial = $_COOKIE;
		unset($_COOKIE[ChallengeLib::COOKIE]);

		$this->teamChannelSender = \communication\TeamChannelLib::getSender();
		\communication\TeamChannelLib::setSender(NULL);

		Challenge::model()->beginTransaction();

		$this->eUser = $this->createUser();

		$this->adminInitial = UserSetting::$admin;
		UserSetting::$admin[] = $this->eUser['id'];

		$this->challengeInitial = UserSetting::$challenge;
		UserSetting::$challenge = TRUE;

		$this->senderInitial = SmsLib::getSender();

		\session\SessionLib::clean();
		ThrottleLib::clear('login', hash('sha256', $this->eUser['email']));
		ThrottleLib::clear('login-ip', self::IP);

	}

	public function tearDown(): void {

		foreach(Challenge::model()->whereUser($this->eUser)->getColumn('id') as $id) {
			ThrottleLib::clear('challenge-code', (string)$id);
		}

		ThrottleLib::clear('challenge-mail', (string)$this->eUser['id']);
		ThrottleLib::clear('login', hash('sha256', $this->eUser['email']));
		ThrottleLib::clear('login-ip', self::IP);

		\session\SessionLib::clean();
		ConnectionLib::setOnline(new User());

		Challenge::model()->rollBack();

		UserSetting::$admin = $this->adminInitial;
		UserSetting::$challenge = $this->challengeInitial;
		SmsLib::setSender($this->senderInitial);
		\communication\TeamChannelLib::setSender($this->teamChannelSender);
		$_COOKIE = $this->cookieInitial;
		$_SERVER = $this->serverInitial;

	}

	private function createUser(): User {

		$eUser = new User([
			'firstName' => 'zzTest',
			'lastName' => 'Défi',
			'email' => 'zztest.challenge.'.uniqid().'@example.org',
			'visibility' => User::PRIVATE,
			'roleCustomer' => TRUE,
			'roleProducer' => FALSE,
			'roleConsultant' => FALSE,
			'roleTeacher' => FALSE
		]);

		UserLib::create($eUser);

		$eUser['auth'] = new UserAuth([
			'user' => $eUser,
			'type' => UserAuth::BASIC,
			'login' => $eUser['email'],
			'password' => password_hash(self::PASSWORD, PASSWORD_DEFAULT)
		]);

		SignUpLib::updatePassword($eUser);

		return $eUser;

	}

	private function reload(Challenge $e): Challenge {

		return Challenge::model()
			->select(ChallengeLib::getSelectionWithUser())
			->whereId($e['id'])
			->get();

	}

	public function testIsRequiredForAdminOnly(): void {

		$this->assertTrue(ChallengeLib::isRequired($this->eUser), 'un administrateur sans cookie doit répondre');

		UserSetting::$admin = $this->adminInitial;

		$this->assertFalse(ChallengeLib::isRequired($this->eUser), 'un compte ordinaire ne répond jamais');

	}

	public function testOpenHashesSecretsAndRemembersTheSession(): void {

		$e = ChallengeLib::open($this->eUser, TRUE, '/ferme/1/');

		$this->assertTrue($e->notEmpty());
		$this->assertEquals(1, preg_match('/^[0-9]{6}$/', $e['clearCode']), 'six chiffres');
		$this->assertEquals(1, preg_match('/^[0-9a-f]{64}$/', $e['clearToken']), '32 octets en hexadécimal');

		$eChallengeStored = $this->reload($e);

		$this->assertDiffer($e['clearCode'], $eChallengeStored['code'], 'le code ne s\'écrit pas en clair');
		$this->assertTrue(password_verify($e['clearCode'], $eChallengeStored['code']));
		$this->assertEquals(hash('sha256', $e['clearToken']), $eChallengeStored['token']);
		$this->assertEquals(Challenge::WEB, $eChallengeStored['device']);
		$this->assertEquals(self::IP, $eChallengeStored['ip']);
		$this->assertEquals(NULL, $eChallengeStored['closedAt']);
		$this->assertEquals(NULL, $eChallengeStored['trustedUntil']);
		$this->assertTrue(strtotime($eChallengeStored['expiresAt']) > time() + ChallengeLib::LIFETIME - 60);

		$eChallengePending = ChallengeLib::getPending();

		$this->assertEquals($e['id'], $eChallengePending['id']);
		$this->assertEquals(TRUE, $eChallengePending['remember']);
		$this->assertEquals('/ferme/1/', $eChallengePending['redirect']);
		$this->assertEquals($this->eUser['id'], $eChallengePending['user']['id']);

	}

	public function testRightCodeSucceedsAndTrustsTheBrowser(): void {

		$e = ChallengeLib::open($this->eUser);

		$fw = new \FailWatch();

		$this->assertTrue(ChallengeLib::verifyCode(ChallengeLib::getPending(), ChallengeUi::formatCode($e['clearCode'])), 'le code se saisit avec l\'espace du mail');
		$this->assertTrue($fw->ok());

		$eChallengeStored = $this->reload($e);

		$this->assertEquals(Challenge::CODE, $eChallengeStored['closedBy']);
		$this->assertDiffer(NULL, $eChallengeStored['closedAt']);
		$this->assertTrue(strtotime($eChallengeStored['trustedUntil']) > time() + 3600 * 24 * (ChallengeLib::TRUST_DAYS - 1));

		$this->assertTrue(isset($_COOKIE[ChallengeLib::COOKIE]), 'le cookie est posé');
		$this->assertTrue(ChallengeLib::isTrusted($this->eUser));
		$this->assertFalse(ChallengeLib::isRequired($this->eUser));
		$this->assertTrue(ChallengeLib::getPending()->empty(), 'la session n\'attend plus rien');

		$eUserOther = new User(['id' => $this->eUser['id'] + 1]);
		$this->assertFalse(ChallengeLib::isTrusted($eUserOther), 'le cookie ne vaut que pour son compte');

		$_COOKIE[ChallengeLib::COOKIE] = 'trusted:'.$e['id'].':'.$this->eUser['id'].':falsifie';
		$this->assertFalse(ChallengeLib::isTrusted($this->eUser), 'un cookie sans signature valable ne vaut rien');

	}

	public function testWrongCodeCountsAndFiveCloseTheChallenge(): void {

		if($this->assertDecorPresent(\Cache::isDisabled() === FALSE, 'le cache actif sur ce poste, qui compte les essais') === FALSE) {
			return;
		}

		$e = ChallengeLib::open($this->eUser);
		$wrong = ($e['clearCode'] === '000000') ? '000001' : '000000';

		$fw = new \FailWatch();

		$this->assertFalse(ChallengeLib::verifyCode(ChallengeLib::getPending(), $wrong));
		$this->assertTrue($fw->has('Challenge::code.invalid'));
		$this->assertEquals(1, ThrottleLib::count('challenge-code', (string)$e['id']));
		$this->assertTrue(ChallengeLib::getPending()->notEmpty(), 'un refus ne ferme pas le défi');

		for($i = 2; $i < ChallengeLib::MAX_FAILURES; $i++) {
			ChallengeLib::verifyCode(ChallengeLib::getPending(), $wrong);
		}

		$this->assertFalse($fw->has('Challenge::exceeded'));

		$fw = new \FailWatch();

		$this->assertFalse(ChallengeLib::verifyCode(ChallengeLib::getPending(), $wrong));
		$this->assertTrue($fw->has('Challenge::exceeded'), 'le cinquième refus ferme');

		$eChallengeStored = $this->reload($e);

		$this->assertEquals(Challenge::FAILURES, $eChallengeStored['closedBy']);
		$this->assertEquals(NULL, $eChallengeStored['trustedUntil']);
		$this->assertTrue(ChallengeLib::getPending()->empty());
		$this->assertTrue(ChallengeLib::getFromSession()->empty(), 'la session oublie le défi fermé');
		$this->assertFalse(isset($_COOKIE[ChallengeLib::COOKIE]));

		$this->assertEquals(0, ThrottleLib::count('challenge-code', (string)$e['id']), 'le compteur ne survit pas au défi');

	}

	public function testLinkSucceedsInTheSameBrowserOnly(): void {

		$e = ChallengeLib::open($this->eUser, FALSE, '/ferme/1/');

		$this->assertTrue(ChallengeLib::getByToken('pas-un-jeton')->empty());
		$this->assertTrue(ChallengeLib::getByToken(strrev($e['clearToken']))->empty(), 'un jeton de la bonne forme mais inconnu');

		$eChallengeByToken = ChallengeLib::getByToken($e['clearToken']);

		$this->assertEquals($e['id'], $eChallengeByToken['id']);
		$this->assertTrue($eChallengeByToken['isSameBrowser']);
		$this->assertEquals('/ferme/1/', $eChallengeByToken['redirect']);

		\session\SessionLib::clean();

		$eChallengeElsewhere = ChallengeLib::getByToken($e['clearToken']);

		$this->assertFalse($eChallengeElsewhere['isSameBrowser'], 'sans la session du mot de passe, le lien ne connecte pas');
		$this->assertEquals(NULL, $eChallengeElsewhere['redirect']);

		ChallengeLib::succeed($eChallengeByToken, Challenge::LINK);

		$eChallengeStored = $this->reload($e);

		$this->assertEquals(Challenge::LINK, $eChallengeStored['closedBy']);
		$this->assertTrue(ChallengeLib::isTrusted($this->eUser));
		$this->assertTrue(ChallengeLib::getByToken($e['clearToken'])->empty(), 'un lien qui a servi ne se retrouve plus');

	}

	public function testResendClosesTheOldAndOpensANew(): void {

		$e = ChallengeLib::open($this->eUser, TRUE, '/ferme/1/');

		$this->assertTrue(ChallengeLib::acceptResend(ChallengeLib::getFromSession()));

		$eChallengeNew = ChallengeLib::resend(ChallengeLib::getFromSession());

		$this->assertDiffer($e['id'], $eChallengeNew['id']);
		$this->assertEquals(Challenge::RESENT, $this->reload($e)['closedBy']);

		$eChallengePending = ChallengeLib::getPending();

		$this->assertEquals($eChallengeNew['id'], $eChallengePending['id'], 'la session suit le nouveau défi');
		$this->assertEquals(TRUE, $eChallengePending['remember']);
		$this->assertEquals('/ferme/1/', $eChallengePending['redirect']);

		$this->assertFalse(password_verify($e['clearCode'], $this->reload($eChallengeNew)['code']), 'l\'ancien code ne vaut pas pour le nouveau');

	}

	public function testExpiredChallengeAcceptsAResendForAnHour(): void {

		// La base de dev peut porter un défi abandonné pendant une recette : le cron le fermerait aussi et
		// fausserait le compte. La transaction du test défait cette fermeture.
		ChallengeLib::notifyExpired();

		$e = ChallengeLib::open($this->eUser);

		Challenge::model()->whereId($e['id'])->update(['expiresAt' => new \Sql('NOW() - INTERVAL 1 MINUTE')]);

		$this->assertTrue(ChallengeLib::getPending()->empty(), 'expiré, le défi n\'attend plus');
		$this->assertTrue(ChallengeLib::acceptResend(ChallengeLib::getFromSession()), 'mais un nouveau code se redemande');

		$this->assertEquals(1, ChallengeLib::notifyExpired(), 'le cron le ferme');
		$this->assertEquals(Challenge::EXPIRED, $this->reload($e)['closedBy']);
		$this->assertEquals(0, ChallengeLib::notifyExpired(), 'et ne le redit pas');

		$this->assertTrue(ChallengeLib::acceptResend(ChallengeLib::getFromSession()), 'fermé par le cron, il se redemande encore');

		Challenge::model()->whereId($e['id'])->update(['createdAt' => new \Sql('NOW() - INTERVAL 2 HOUR')]);

		$this->assertFalse(ChallengeLib::acceptResend(ChallengeLib::getFromSession()), 'au-delà d\'une heure, le mot de passe se ressaisit');

		$fw = new \FailWatch();

		$this->assertTrue(ChallengeLib::resend(ChallengeLib::getFromSession())->empty());
		$this->assertTrue($fw->has('Challenge::expired'));

	}

	public function testRevokeForgetsTheBrowsers(): void {

		$e = ChallengeLib::open($this->eUser);

		ChallengeLib::succeed(ChallengeLib::getPending(), Challenge::CODE);

		$this->assertTrue(ChallengeLib::isTrusted($this->eUser));

		ChallengeLib::revoke($this->eUser);

		$this->assertFalse(ChallengeLib::isTrusted($this->eUser), 'le cookie reste, la base ne le reconnaît plus');
		$this->assertEquals(NULL, $this->reload($e)['trustedUntil']);
		$this->assertEquals(Challenge::CODE, $this->reload($e)['closedBy'], 'le journal ne change pas');

	}

	public function testNewPasswordRevokes(): void {

		ChallengeLib::open($this->eUser);
		ChallengeLib::succeed(ChallengeLib::getPending(), Challenge::CODE);

		$this->eUser['auth'] = new UserAuth([
			'user' => $this->eUser,
			'type' => UserAuth::BASIC,
			'login' => $this->eUser['email'],
			'password' => password_hash(self::PASSWORD.'2', PASSWORD_DEFAULT)
		]);

		SignUpLib::updatePassword($this->eUser);

		$this->assertFalse(ChallengeLib::isTrusted($this->eUser));

	}

	public function testLogInOpensAChallengeInsteadOfASession(): void {

		$fw = new \FailWatch();

		$this->assertFalse(ConnectionLib::logIn($this->eUser['email'], self::PASSWORD), 'le mot de passe seul n\'ouvre pas la session');
		$this->assertTrue($fw->ok(), 'et ce n\'est pas un échec');

		$e = ChallengeLib::getPending();

		$this->assertTrue($e->notEmpty(), 'un défi attend');
		$this->assertEquals($this->eUser['id'], $e['user']['id']);
		$this->assertTrue(ConnectionLib::getOnline()->empty(), 'personne n\'est connecté');

		ChallengeLib::succeed($e, Challenge::CODE);

		$this->assertTrue(ConnectionLib::logIn($this->eUser['email'], self::PASSWORD), 'le navigateur de confiance se connecte au mot de passe');
		$this->assertEquals($this->eUser['id'], ConnectionLib::getOnline()['id']);

	}

	public function testLogInWithAWrongPasswordStillFails(): void {

		$fw = new \FailWatch();

		$this->assertFalse(ConnectionLib::logIn($this->eUser['email'], 'zzTestFaux'));
		$this->assertTrue($fw->has('User::connectionInvalid'));
		$this->assertTrue(ChallengeLib::getPending()->empty(), 'aucun défi sans le bon mot de passe');

	}

	public function testMailThrottled(): void {

		if($this->assertDecorPresent(\Cache::isDisabled() === FALSE, 'le cache actif sur ce poste, qui compte les envois') === FALSE) {
			return;
		}

		for($i = 0; $i < ChallengeLib::LIMIT_MAIL; $i++) {
			$this->assertTrue(ChallengeLib::open($this->eUser)->notEmpty());
		}

		$fw = new \FailWatch();

		$this->assertTrue(ChallengeLib::open($this->eUser)->empty());
		$this->assertTrue($fw->has('Challenge::mailThrottled'));

	}

	/**
	 * Pose un expéditeur qui retient les SMS au lieu de les envoyer, et le numéro du compte semé.
	 */
	private function setPhone(?string $phone, \Closure $sender): void {

		// Écrit hors de build() : son étape `empty` lit la visibilité du compte, sans objet pour un
		// numéro que le test veut tel quel.
		User::model()->update($this->eUser, ['phone' => $phone]);

		SmsLib::setSender($sender);

	}

	public function testAnAdministratorWithAMobileReceivesTheCodeBySms(): void {

		$sent = [];

		$this->setPhone('06 12 34 56 78', function(string $phone, string $message) use(&$sent): void {
			$sent[] = [$phone, $message];
		});

		$e = ChallengeLib::open($this->eUser);

		$this->assertTrue($e->notEmpty());
		$this->assertEquals(1, count($sent), 'un SMS');
		$this->assertEquals('+33612345678', $sent[0][0], 'au numéro du compte, avec son indicatif');
		$this->assertTrue(str_contains($sent[0][1], ChallengeUi::formatCode($e['clearCode'])), 'qui porte le code');
		$this->assertFalse(str_contains($sent[0][1], $e['clearToken']), 'et jamais le jeton du lien');
		$this->assertEquals('78', SmsLib::getEnd(ChallengeLib::getPhone($this->eUser)), 'l\'écran ne montre que la fin du numéro');

		$this->assertTrue(ChallengeLib::verifyCode($this->reload($e), $e['clearCode']), 'le code du SMS ferme le défi');

	}

	public function testANumberThatCannotReceiveASmsKeepsTheMail(): void {

		$sent = [];

		$this->setPhone('04 12 34 56 78', function(string $phone, string $message) use(&$sent): void {
			$sent[] = [$phone, $message];
		});

		// L'e-mail lui-même ne se constate pas ici : en dev, MailLib ne retient que les adresses de
		// l'équipe, et celle du compte semé n'en est pas une
		$this->assertTrue(ChallengeLib::open($this->eUser)->notEmpty(), 'le défi s\'ouvre');
		$this->assertEquals([], $sent, 'un fixe ne reçoit rien');
		$this->assertEquals(NULL, SmsLib::getEnd(ChallengeLib::getPhone($this->eUser)));

	}

	public function testASmsThatDoesNotLeaveOpensNoChallenge(): void {

		$this->setPhone('+33612345678', fn(string $phone, string $message) => throw new \Exception('Brevo SMS answered 500'));

		$fw = new \FailWatch();
		$warnings = [];

		set_error_handler(function(int $level, string $message) use(&$warnings): bool {
			$warnings[] = $message;
			return TRUE;
		});

		try {
			$eChallenge = ChallengeLib::open($this->eUser);
		} finally {
			restore_error_handler();
		}

		$this->assertTrue($eChallenge->empty());
		$this->assertTrue($fw->has('Challenge::smsFailed'));
		$this->assertEquals(['Challenge SMS not sent: Brevo SMS answered 500'], $warnings, 'l\'échec se signale, sans le numéro ni le code');
		$this->assertTrue(ChallengeLib::getPending()->empty(), 'aucun défi sans code reçu');
		$this->assertEquals(0, Challenge::model()->whereUser($this->eUser)->count());

	}

	public function testASmsThatDoesNotLeaveKeepsTheCurrentCode(): void {

		$this->setPhone('+33612345678', fn() => NULL);

		$e = ChallengeLib::open($this->eUser);

		SmsLib::setSender(fn() => throw new \Exception('Brevo SMS answered 500'));

		$fw = new \FailWatch();

		set_error_handler(fn() => TRUE);

		try {
			$eChallengeNew = ChallengeLib::resend(ChallengeLib::getFromSession());
		} finally {
			restore_error_handler();
		}

		$this->assertTrue($eChallengeNew->empty());
		$this->assertTrue($fw->has('Challenge::smsFailed'));
		$this->assertEquals(NULL, $this->reload($e)['closedBy'], 'le code en cours reste ouvert');
		$this->assertEquals($e['id'], ChallengeLib::getPending()['id'], 'et la session le suit toujours');
		$this->assertEquals(1, ThrottleLib::count('challenge-mail', (string)$this->eUser['id']), 'un envoi refusé ne compte pas');

	}

	public function testWithoutASenderTheMailCarriesTheCode(): void {

		$this->setPhone('06 12 34 56 78', fn() => NULL);
		SmsLib::setSender(NULL);

		$this->assertTrue(ChallengeLib::open($this->eUser)->notEmpty(), 'le défi s\'ouvre sans SMS');

	}

	public function testSmsAreCountedInTheDatabaseToo(): void {

		$sent = 0;

		$this->setPhone('06 12 34 56 78', function() use(&$sent): void {
			$sent++;
		});

		// Les compteurs de ThrottleLib sont remis à zéro avant chaque envoi : seul le compte des
		// défis en base peut refuser le dernier
		for($i = 0; $i < ChallengeLib::LIMIT_MAIL; $i++) {
			ThrottleLib::clear('challenge-mail', (string)$this->eUser['id']);
			$this->assertTrue(ChallengeLib::open($this->eUser)->notEmpty());
		}

		ThrottleLib::clear('challenge-mail', (string)$this->eUser['id']);

		$fw = new \FailWatch();

		$this->assertTrue(ChallengeLib::open($this->eUser)->empty());
		$this->assertTrue($fw->has('Challenge::mailThrottled'));
		$this->assertEquals(ChallengeLib::LIMIT_MAIL, $sent, 'aucun SMS de plus');

	}

	public function testAnAdministratorDoesNotChangeItsMobileFromTheSite(): void {

		$this->setPhone('06 12 34 56 78', fn() => NULL);

		$eUser = User::model()
			->select(User::getSelection())
			->whereId($this->eUser['id'])
			->get();

		$fw = new \FailWatch();
		$eUser->build(['phone'], ['phone' => '06 99 99 99 99']);
		$this->assertTrue($fw->has('User::phone.administrator'), 'un autre numéro est refusé');

		$fw = new \FailWatch();
		$eUser->build(['phone'], ['phone' => '']);
		$this->assertTrue($fw->has('User::phone.administrator'), 'le numéro ne se vide pas');

		$fw = new \FailWatch();
		$eUser->build(['phone'], ['phone' => '06 12 34 56 78']);
		$this->assertTrue($fw->ok(), 'le même numéro passe');

		$this->assertFalse(in_array('phone', UserLib::getPropertiesUpdate()($eUser)), 'le formulaire du compte ne construit pas le numéro, son champ désactivé n\'étant pas posté');

		UserSetting::$admin = $this->adminInitial;

		$this->assertTrue(in_array('phone', UserLib::getPropertiesUpdate()($eUser)));

		$fw = new \FailWatch();
		$eUser->build(['phone'], ['phone' => '06 99 99 99 99']);
		$this->assertTrue($fw->ok(), 'un compte ordinaire change son numéro');

	}

	public function testMessages(): void {

		$e = ChallengeLib::open($this->eUser);
		$eChallengeStored = $this->reload($e);

		$failures = ChallengeLib::getMessage($eChallengeStored, ChallengeLib::NOTIFY_FAILURES);
		$expired = ChallengeLib::getMessage($eChallengeStored, ChallengeLib::NOTIFY_EXPIRED);

		$this->assertTrue(str_contains($failures, Challenge::WEB), 'le type d\'appareil reste, il ne désigne personne');
		$this->assertTrue(str_contains($expired, '/user/admin/connection?challenge='.$eChallengeStored['id']), 'le lien ouvre les connexions par l\'identifiant du challenge, qui seul résout l\'adresse');

		// Discord est un tiers dont le salon ne purge rien, là où le challenge se purge au bout de
		// KEEP_DAYS, et qui n'est déclaré destinataire dans aucun des deux documents que l'article 13
		// du RGPD oblige à tenir : aucune des quatre données qui désignent une personne ne traverse.
		foreach(['refus' => $failures, 'expiration' => $expired] as $which => $message) {

			$this->assertFalse(str_contains($message, $this->eUser['email']), $which.' : l\'adresse e-mail ne part pas dans Discord');
			$this->assertFalse(str_contains($message, $this->eUser['firstName']), $which.' : le prénom non plus');
			$this->assertFalse(str_contains($message, $this->eUser['lastName']), $which.' : le nom non plus');
			$this->assertFalse(str_contains($message, self::IP), $which.' : l\'adresse IP non plus');

		}

		$this->assertEquals(self::IP, ChallengeLib::getIpById($eChallengeStored['id']), 'le lien de l\'alerte retrouve l\'adresse derrière l\'authentification');
		$this->assertEquals(NULL, ChallengeLib::getIpById(NULL), 'un écran ouvert sans identifiant ne filtre rien');
		$this->assertEquals(NULL, ChallengeLib::getIpById($eChallengeStored['id'] + 1000), 'un challenge purgé non plus');

		[$subject, $text, $html] = ChallengeUi::getMail($eChallengeStored, $e['clearCode'], $e['clearToken']);

		$this->assertTrue(str_contains($html, ChallengeUi::formatCode($e['clearCode'])), 'le code est dans le mail');
		$this->assertTrue(str_contains($html, ChallengeUi::getLink($e['clearToken'])), 'le lien aussi');
		$this->assertTrue(str_contains($text, $e['clearToken']), 'la version texte porte le lien');

	}

	public function testNormalizeCode(): void {

		$this->assertEquals('482913', ChallengeLib::normalizeCode('482 913'));
		$this->assertEquals('482913', ChallengeLib::normalizeCode(' 482-913 '));
		$this->assertEquals('', ChallengeLib::normalizeCode(NULL));
		$this->assertEquals('482 913', ChallengeUi::formatCode('482913'));

	}

}
?>
