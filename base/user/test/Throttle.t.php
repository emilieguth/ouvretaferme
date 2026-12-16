<?php
namespace user;

/**
 * La limitation des tentatives sur les entrées anonymes (`ThrottleLib`).
 *
 * Rien ne bornait le nombre d'essais sur la connexion, le mot de passe oublié, l'inscription ni
 * les formulaires publics d'un site de structure : un mot de passe se devinait à volonté, une
 * adresse recevait autant de liens qu'on en demandait.
 *
 * Chaque limite se prouve dans les deux sens : la tentative sous la limite passe, celle qui la
 * dépasse est refusée, et le refus porte le bon nom. La connexion se joue par la vraie
 * `ConnectionLib::logIn()` sur un compte semé dans la transaction, parce que c'est elle qui
 * décide ce qui compte comme un échec et ce qui remet à zéro.
 *
 * Les compteurs vivent dans Redis, hors transaction : chaque cas part de compteurs vides et les
 * efface en sortant. L'adresse IP de la ligne de commande est remplacée par une adresse de test
 * (TEST-NET-3) pour ne pas peser sur `127.0.0.1`.
 *
 * Lancement : dev/test package=user file=Throttle
 */
class ThrottleTest extends \Test {

	const IP = '203.0.113.42';
	const IP_OTHER = '203.0.113.43';

	// Un abonné IPv6 reçoit un /64 : deux adresses du même préfixe, et une d'un préfixe voisin (RFC 3849)
	const IPV6 = '2001:db8:1:2::1';
	const IPV6_SAME = '2001:db8:1:2:ffff:ffff:ffff:ffff';
	const IPV6_OTHER = '2001:db8:1:3::1';
	const IPV6_SUBJECTS = ['20010db800010002::/64', '20010db800010003::/64'];
	const IPV4_MAPPED = '::ffff:203.0.113.42';
	const IPV4_MAPPED_OTHER = '::ffff:203.0.113.43';

	// Une date que la dev ne vit jamais : le plafond de la carte s'y compte sans user celui du jour.
	const MAP_DATE = '2001-01-01';
	const PASSWORD = 'zzTestMotDePasseJuste42';

	private array $serverInitial;

	private User $eUser;

	public function init(): void {

		if(\Cache::isDisabled()) {
			throw new \Exception('Le cache est désactivé, la limitation ne peut pas se mesurer');
		}

	}

	public function setUp(): void {

		$this->serverInitial = $_SERVER;
		$_SERVER['REMOTE_ADDR'] = self::IP;

		User::model()->beginTransaction();

		$this->eUser = $this->createUser();

		$this->clearCounters();

	}

	/**
	 * Une connexion réussie met le compte en ligne pour tout le processus, et les fichiers suivants
	 * du paquet croiraient un utilisateur connecté (`EmailHash`, qui refuse de vérifier l'adresse
	 * d'un autre compte que celui en ligne).
	 */
	public function tearDown(): void {

		$this->clearCounters();

		\session\SessionLib::clean();
		ConnectionLib::setOnline(new User());

		User::model()->rollBack();

		$_SERVER = $this->serverInitial;

	}

	private function createUser(): User {

		$eUser = new User([
			'firstName' => 'zzTest',
			'lastName' => 'Limitation',
			'email' => 'zztest.throttle.'.uniqid().'@example.org',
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

	private function clearCounters(): void {

		foreach(['login', 'forgotten'] as $scope) {
			ThrottleLib::clear($scope, hash('sha256', $this->eUser['email']));
		}

		foreach(['login-ip', 'forgotten-ip', 'sign-up-ip', 'contact-ip', 'map-ip', 'chrome-ip', 'demo-session-ip', 'invite-ip'] as $scope) {
			ThrottleLib::clear($scope, self::IP);
		}

		ThrottleLib::clear('map-ip', self::IP_OTHER);
		ThrottleLib::clear('chrome-ip', self::IP_OTHER);
		ThrottleLib::clear('demo-session-ip', self::IP_OTHER);
		ThrottleLib::clear('map-site', self::MAP_DATE);

		foreach(array_merge([self::IP, self::IP_OTHER], self::IPV6_SUBJECTS) as $subject) {
			ThrottleLib::clear('client-registration-ip', $subject);
			ThrottleLib::clear('client-registration-ip-day', $subject.' '.self::MAP_DATE);
			ThrottleLib::clear('mcp-ip', $subject);
		}

		ThrottleLib::clear('client-registration-site', self::MAP_DATE);

	}

	private function logIn(string $password): \FailWatch {

		$fw = new \FailWatch();

		ConnectionLib::logIn($this->eUser['email'], $password);

		return $fw;

	}

	public function testWrongPasswordsAreCountedUntilTheLimit(): void {

		for($i = 1; $i < ThrottleLib::LIMIT_LOGIN; $i++) {

			$fw = $this->logIn('zzTestFaux'.$i);

			$this->assertTrue($fw->has('User::connectionInvalid'), 'tentative '.$i.' : le refus est celui du mot de passe');
			$this->assertFalse($fw->has('User::connectionThrottled'), 'tentative '.$i.' : pas encore limitée');

		}

		$this->logIn('zzTestFauxDernier');

		$fw = $this->logIn(self::PASSWORD);

		$this->assertTrue($fw->has('User::connectionThrottled'), 'au-delà de la limite, même le bon mot de passe est refusé');
		$this->assertFalse($fw->has('User::connectionInvalid'), 'et il n\'est pas vérifié');

	}

	public function testASuccessfulLoginResetsTheCounter(): void {

		for($i = 1; $i < ThrottleLib::LIMIT_LOGIN; $i++) {
			$this->logIn('zzTestFaux'.$i);
		}

		$fw = $this->logIn(self::PASSWORD);

		$this->assertTrue($fw->ok(), 'sous la limite, le bon mot de passe ouvre le compte : '.$fw);

		for($i = 1; $i < ThrottleLib::LIMIT_LOGIN; $i++) {
			$this->logIn('zzTestFaux'.$i);
		}

		$fw = $this->logIn(self::PASSWORD);

		$this->assertTrue($fw->ok(), 'les échecs d\'avant la connexion ne comptent plus : '.$fw);

	}

	/** La casse de l'identifiant ne rouvre pas un compteur. */
	public function testTheLoginIsCountedWithoutCase(): void {

		for($i = 0; $i < ThrottleLib::LIMIT_LOGIN; $i++) {
			ThrottleLib::failLogin($this->eUser['email']);
		}

		$fw = new \FailWatch();

		ConnectionLib::logIn(mb_strtoupper($this->eUser['email']), self::PASSWORD);

		$this->assertTrue($fw->has('User::connectionThrottled'));

	}

	public function testTheAddressIsLimitedAcrossLogins(): void {

		for($i = 0; $i < ThrottleLib::LIMIT_LOGIN_IP; $i++) {
			ThrottleLib::hit('login-ip', self::IP, ThrottleLib::WINDOW_LOGIN);
		}

		$fw = $this->logIn(self::PASSWORD);

		$this->assertTrue($fw->has('User::connectionThrottled'), 'un poste qui a épuisé sa limite ne se connecte plus, quel que soit l\'identifiant');

	}

	public function testTheForgottenPasswordIsLimitedByAddress(): void {

		for($i = 1; $i <= ThrottleLib::LIMIT_FORGOTTEN; $i++) {

			$fw = new \FailWatch();
			ThrottleLib::checkForgotten($this->eUser['email']);

			$this->assertTrue($fw->ok(), 'demande '.$i.' acceptée : '.$fw);

		}

		$fw = new \FailWatch();
		ThrottleLib::checkForgotten(mb_strtoupper($this->eUser['email']));

		$this->assertTrue($fw->has('User::forgottenThrottled'), 'la demande de trop est refusée, quelle que soit la casse');

	}

	private function getMessage(\FailWatch $fw): string {
		return implode(' ', array_map(fn($fail) => $fail[1], $fw->format()));
	}

	/**
	 * Le refus propose de choisir un nouveau mot de passe à partir du cinquième échec, avec
	 * l'identifiant tenté déjà rempli, et le refus de la limitation aussi.
	 */
	public function testTheRefusalOffersANewPasswordFromTheFifthFailure(): void {

		$url = '/user/log:forgottenPassword?email='.urlencode($this->eUser['email']);

		for($i = 1; $i < ThrottleLib::FORGOTTEN_LOGIN; $i++) {

			$fw = $this->logIn('zzTestFaux'.$i);

			$this->assertFalse(str_contains($this->getMessage($fw), 'log:forgottenPassword'), 'échec '.$i.' : le refus ne propose rien');

		}

		$fw = $this->logIn('zzTestFaux'.ThrottleLib::FORGOTTEN_LOGIN);

		$this->assertTrue($fw->has('User::connectionInvalid'), 'le cinquième échec reste un refus du mot de passe');
		$this->assertTrue(str_contains($this->getMessage($fw), 'href="'.$url.'"'), 'qui propose un nouveau mot de passe pour l\'adresse tentée : '.$this->getMessage($fw));

		for($i = ThrottleLib::FORGOTTEN_LOGIN + 1; $i <= ThrottleLib::LIMIT_LOGIN; $i++) {
			$this->logIn('zzTestFaux'.$i);
		}

		$fw = $this->logIn(self::PASSWORD);

		$this->assertTrue($fw->has('User::connectionThrottled'), 'la limite atteinte refuse la connexion');
		$this->assertTrue(str_contains($this->getMessage($fw), 'href="'.$url.'"'), 'et son refus propose aussi un nouveau mot de passe : '.$this->getMessage($fw));

	}

	/** Un identifiant qui n'est pas une adresse ne se reporte pas dans le formulaire. */
	public function testTheForgottenLinkKeepsOnlyAnAddress(): void {

		$this->assertEquals('/user/log:forgottenPassword', UserUi::urlForgottenPassword('zztest-pas-une-adresse'));
		$this->assertEquals('/user/log:forgottenPassword', UserUi::urlForgottenPassword(NULL));

	}

	/**
	 * Une adresse inconnue ne se signale pas au mot de passe oublié : la réponse serait un moyen de
	 * savoir quelles adresses portent un compte.
	 */
	public function testAnUnknownAddressIsNotRevealed(): void {

		$fw = new \FailWatch();

		$eUserAuth = UserLib::checkForgottenPasswordLink('zztest.inconnu.'.uniqid().'@example.org');

		$this->assertTrue($eUserAuth === NULL, 'aucun lien ne part vers une adresse inconnue');
		$this->assertTrue($fw->ok(), 'et rien ne le dit : '.$fw);

		$this->assertTrue(UserLib::checkForgottenPasswordLink($this->eUser['email']) instanceof UserAuth, 'une adresse connue reçoit son lien');

	}

	public function testTheSignUpIsLimitedByIp(): void {

		for($i = 1; $i <= ThrottleLib::LIMIT_SIGN_UP_IP; $i++) {

			$fw = new \FailWatch();
			ThrottleLib::checkSignUp();

			$this->assertTrue($fw->ok(), 'inscription '.$i.' acceptée : '.$fw);

		}

		$fw = new \FailWatch();
		ThrottleLib::checkSignUp();

		$this->assertTrue($fw->has('User::signUpThrottled'));

	}

	public function testThePublicContactIsLimitedByIp(): void {

		for($i = 1; $i <= ThrottleLib::LIMIT_CONTACT_IP; $i++) {
			$this->assertTrue(ThrottleLib::acceptContact(), 'message '.$i.' accepté');
		}

		$this->assertFalse(ThrottleLib::acceptContact(), 'le message de trop est refusé');

	}

	/**
	 * La carte se borne par poste, puis pour tout le site. Le plafond du site se compte sur une date figée, que la
	 * dev ne charge jamais, pour ne pas user celui du jour.
	 */
	public function testTheMapIsLimitedByIpThenBySite(): void {

		$this->setClock(self::MAP_DATE.' 12:00:00');

		for($i = 1; $i <= ThrottleLib::LIMIT_MAP_IP; $i++) {
			$this->assertTrue(ThrottleLib::acceptMap(), 'carte '.$i.' acceptée');
		}

		$this->assertFalse(ThrottleLib::acceptMap(), 'la carte de trop est refusée au poste');
		$this->assertEquals(ThrottleLib::LIMIT_MAP_IP, ThrottleLib::count('map-site', self::MAP_DATE), 'un poste refusé n\'use pas le plafond du site');

		// Le plafond du site atteint par d'autres postes, à une carte près.
		for($i = ThrottleLib::LIMIT_MAP_IP; $i < ThrottleLib::LIMIT_MAP_SITE - 1; $i++) {
			ThrottleLib::hit('map-site', self::MAP_DATE, ThrottleLib::WINDOW_MAP_SITE);
		}

		$_SERVER['REMOTE_ADDR'] = self::IP_OTHER;

		$this->assertTrue(ThrottleLib::acceptMap(), 'un second poste charge la dernière carte du jour');
		$this->assertFalse(ThrottleLib::acceptMap(), 'puis le plafond du site le refuse');

	}

	/**
	 * L'enregistrement d'un client OAuth se borne par adresse IPv4, par /64 en IPv6, puis pour tout le site. Le
	 * plafond du site se compte sur la date figée de la carte.
	 */
	public function testClientRegistrationIsLimitedBySubscriberThenBySite(): void {

		$this->setClock(self::MAP_DATE.' 12:00:00');

		ThrottleLib::increment('client-registration-ip', self::IP, ThrottleLib::WINDOW_CLIENT_REGISTRATION_IP, ThrottleLib::LIMIT_CLIENT_REGISTRATION_IP - 1);
		$this->assertTrue(ThrottleLib::acceptClientRegistration(), 'le dernier enregistrement de l\'adresse passe');
		$this->assertFalse(ThrottleLib::acceptClientRegistration(), 'le suivant est refusé');
		$this->assertEquals(ThrottleLib::WINDOW_CLIENT_REGISTRATION_IP, ThrottleLib::getClientRegistrationRetryAfter(), 'le plafond de l\'heure fait réessayer après l\'heure');

		$_SERVER['REMOTE_ADDR'] = self::IP_OTHER;
		$this->assertTrue(ThrottleLib::acceptClientRegistration(), 'une autre adresse IPv4 a son propre compte');

		$_SERVER['REMOTE_ADDR'] = self::IPV6;
		ThrottleLib::increment('client-registration-ip', self::IPV6_SUBJECTS[0], ThrottleLib::WINDOW_CLIENT_REGISTRATION_IP, ThrottleLib::LIMIT_CLIENT_REGISTRATION_IP - 1);
		$this->assertTrue(ThrottleLib::acceptClientRegistration());

		$_SERVER['REMOTE_ADDR'] = self::IPV6_SAME;
		$this->assertFalse(ThrottleLib::acceptClientRegistration(), 'une autre adresse du même /64 compte avec la première');

		$_SERVER['REMOTE_ADDR'] = self::IPV6_OTHER;
		$this->assertTrue(ThrottleLib::acceptClientRegistration(), 'le /64 voisin a son propre compte');

		$count = ThrottleLib::count('client-registration-site', self::MAP_DATE);
		ThrottleLib::increment('client-registration-site', self::MAP_DATE, ThrottleLib::WINDOW_CLIENT_REGISTRATION_SITE, ThrottleLib::LIMIT_CLIENT_REGISTRATION_SITE - $count - 1);

		$this->assertTrue(ThrottleLib::acceptClientRegistration(), 'le dernier enregistrement du jour passe');
		$this->assertFalse(ThrottleLib::acceptClientRegistration(), 'puis le plafond du site refuse, quelle que soit l\'adresse');
		$this->assertEquals(12 * 3600, ThrottleLib::getClientRegistrationRetryAfter(), 'le plafond du site fait réessayer à minuit');

	}

	/**
	 * D2 de la fiche sécurité du diff mcp : une adresse qui enregistre à son plafond horaire heure après heure bute sur
	 * son plafond du jour, sous celui du site, qu'elle ne vide donc jamais seule.
	 */
	public function testClientRegistrationDayCapKeepsTheSiteOpen(): void {

		$this->assertTrue(ThrottleLib::LIMIT_CLIENT_REGISTRATION_IP_DAY < ThrottleLib::LIMIT_CLIENT_REGISTRATION_SITE, 'le plafond du jour d\'une adresse reste sous celui du site');

		$this->setClock(self::MAP_DATE.' 12:00:00');

		ThrottleLib::increment('client-registration-ip-day', ThrottleLib::getClientRegistrationDaySubject(self::IP), ThrottleLib::WINDOW_CLIENT_REGISTRATION_IP_DAY, ThrottleLib::LIMIT_CLIENT_REGISTRATION_IP_DAY - 1);
		$this->assertTrue(ThrottleLib::acceptClientRegistration(), 'le dernier enregistrement du jour de l\'adresse passe');

		ThrottleLib::clear('client-registration-ip', self::IP);
		$this->assertFalse(ThrottleLib::acceptClientRegistration(), 'l\'heure suivante, le plafond du jour refuse l\'adresse');
		$this->assertEquals(12 * 3600, ThrottleLib::getClientRegistrationRetryAfter(), 'à midi, réessayer à minuit');

		$this->assertTrue(ThrottleLib::count('client-registration-site', self::MAP_DATE) < ThrottleLib::LIMIT_CLIENT_REGISTRATION_SITE, 'le site reste ouvert');

		$_SERVER['REMOTE_ADDR'] = self::IP_OTHER;
		$this->assertTrue(ThrottleLib::acceptClientRegistration(), 'une autre adresse enregistre encore');

	}

	/**
	 * Chaque enregistrement écrit une ligne : sans Redis pour le compter, il se refuse, comme la carte.
	 */
	public function testClientRegistrationIsRefusedWithoutCache(): void {

		\Cache::disable();

		try {
			$this->assertFalse(ThrottleLib::acceptClientRegistration());
		} finally {
			\Cache::enable();
		}

	}

	/**
	 * `/mcp` a son seau, par abonné comme l'enregistrement : le même /64, et une adresse IPv4 écrite en IPv6 comptée
	 * comme elle-même, jamais dans un /64 commun à toutes.
	 */
	public function testMcpIsCountedBySubscriber(): void {

		for($i = 1; $i < ThrottleLib::LIMIT_MCP_IP; $i++) {
			ThrottleLib::failMcp();
		}

		$this->assertTrue(ThrottleLib::acceptMcp(), 'sous la limite');
		ThrottleLib::failMcp();
		$this->assertFalse(ThrottleLib::acceptMcp(), 'à la limite');
		$this->assertTrue(ThrottleLib::acceptApi(), 'le seau de l\'API n\'est pas touché');

		$_SERVER['REMOTE_ADDR'] = self::IPV4_MAPPED;
		$this->assertFalse(ThrottleLib::acceptMcp(), 'la même adresse IPv4, écrite en IPv6');

		$_SERVER['REMOTE_ADDR'] = self::IPV4_MAPPED_OTHER;
		$this->assertTrue(ThrottleLib::acceptMcp(), 'une autre adresse IPv4 écrite en IPv6 a son propre compte');

		$_SERVER['REMOTE_ADDR'] = self::IPV6;
		ThrottleLib::increment('mcp-ip', self::IPV6_SUBJECTS[0], ThrottleLib::WINDOW_MCP, ThrottleLib::LIMIT_MCP_IP);
		$_SERVER['REMOTE_ADDR'] = self::IPV6_SAME;
		$this->assertFalse(ThrottleLib::acceptMcp(), 'le même /64');
		$_SERVER['REMOTE_ADDR'] = self::IPV6_OTHER;
		$this->assertTrue(ThrottleLib::acceptMcp(), 'le /64 voisin');

	}

	/**
	 * Le rendu par Chrome d'une instance coupée ne compte qu'une fois lancé (`hitChrome()`) : la question seule
	 * n'use rien, pour qu'un refus faute de place n'entame pas le quota du poste.
	 */
	public function testChromeIsCountedWhenLaunchedOnly(): void {

		for($i = 1; $i <= ThrottleLib::LIMIT_CHROME_IP; $i++) {
			$this->assertTrue(ThrottleLib::acceptChrome(), 'rendu '.$i.' accepté');
			$this->assertTrue(ThrottleLib::acceptChrome(), 'la question reposée n\'use rien');
			ThrottleLib::hitChrome();
		}

		$this->assertFalse(ThrottleLib::acceptChrome(), 'le rendu de trop est refusé au poste');

		$_SERVER['REMOTE_ADDR'] = self::IP_OTHER;

		$this->assertTrue(ThrottleLib::acceptChrome(), 'un autre poste n\'est pas refusé');

	}

	/**
	 * Sur la démo, une session connectée d'office s'ouvre pour chaque requête sans cookie : le poste en ouvre un
	 * nombre borné par heure.
	 */
	public function testDemoSessionsAreLimitedForOneIp(): void {

		for($i = 1; $i <= ThrottleLib::LIMIT_DEMO_SESSION_IP; $i++) {
			$this->assertTrue(ThrottleLib::acceptDemoSession(), 'session '.$i.' ouverte');
		}

		$this->assertFalse(ThrottleLib::acceptDemoSession(), 'la session de trop est refusée au poste');

		$_SERVER['REMOTE_ADDR'] = self::IP_OTHER;

		$this->assertTrue(ThrottleLib::acceptDemoSession(), 'un autre poste n\'est pas refusé');

	}

	/**
	 * Une clé d'invitation vaut preuve à elle seule : seules les clés inconnues comptent, et le poste
	 * qui en a trop essayé ne lit plus une clé juste.
	 */
	public function testUnknownInviteKeysAreCountedUntilTheLimit(): void {

		// Le lien d'invitation du réseau du décor, comme son écran le crée, et que la transaction du cas emporte s'il est neuf.
		$eInvite = \structure\InviteLib::createLinkByStructure(\structure\StructureLib::getById(\structure\FixtureLib::G3));

		$this->assertTrue($eInvite->notEmpty(), 'contrôle du décor : le réseau '.\structure\FixtureLib::G3.' porte un lien d\'invitation en cours');

		$this->assertTrue(\structure\InviteLib::getByKey($eInvite['key'])->notEmpty(), 'une clé juste se lit');
		$this->assertTrue(\structure\InviteLib::getByKey('')->empty(), 'une clé vide ne trouve rien');
		$this->assertEquals(0, ThrottleLib::count('invite-ip', self::IP), 'ni la clé juste ni la clé vide ne comptent');

		for($i = 1; $i <= ThrottleLib::LIMIT_INVITE_IP; $i++) {
			$this->assertTrue(\structure\InviteLib::getByKey('zztest-inconnue-'.$i)->empty());
		}

		$this->assertEquals(ThrottleLib::LIMIT_INVITE_IP, ThrottleLib::count('invite-ip', self::IP), 'chaque clé inconnue compte');
		$this->assertTrue(\structure\InviteLib::getByKey($eInvite['key'])->empty(), 'au seuil, le poste ne lit plus la clé juste');

		$_SERVER['REMOTE_ADDR'] = self::IP_OTHER;

		$this->assertTrue(\structure\InviteLib::getByKey($eInvite['key'])->notEmpty(), 'un autre poste la lit toujours');

	}

	/**
	 * La fenêtre part de la première tentative : les suivantes ne la prolongent pas, sinon un flux
	 * régulier maintiendrait le refus sans fin.
	 */
	public function testTheWindowStartsAtTheFirstAttempt(): void {

		ThrottleLib::hit('login-ip', self::IP, 60);

		$client = \Cache::redis()->getClient();
		$ttlFirst = $client->ttl(ThrottleLib::PREFIX.'login-ip-'.self::IP);

		$this->assertTrue($ttlFirst > 0 and $ttlFirst <= 60, 'la première tentative pose la fenêtre');

		ThrottleLib::hit('login-ip', self::IP, 3600);

		$ttlSecond = $client->ttl(ThrottleLib::PREFIX.'login-ip-'.self::IP);

		$this->assertTrue($ttlSecond <= 60, 'la seconde ne la prolonge pas');

	}

}
?>
