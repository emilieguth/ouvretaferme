<?php
namespace user;

/**
 * Le passage du compte connecté de l'hôte déclaré vers www (`PassageLib`), joué route par route
 * comme le navigateur les suit : l'émission sous l'hôte, l'arrivée sur www, la confirmation sur
 * l'hôte, le retour sur www.
 *
 * Un navigateur est ici une adresse, un agent et une session par hôte. La ligne de commande n'a
 * qu'une session : chaque requête y charge celle du navigateur et de l'hôte qu'elle vise, clé par
 * clé (`SESSION_KEYS`), pose le compte qu'elle porte comme compte en ligne, et la reprend après la
 * route. `regenerate()` ne fait rien sans session active, donc ce qu'il change se constate dans
 * Chrome, pas ici.
 *
 * Tout ce qui s'écrit en base se joue dans la transaction de `TransactionTest`, annulée après chaque
 * cas. Les jetons vivent dans Redis le temps de leur échéance, trente secondes.
 *
 * Lancement : dev/test package=user file=Passage
 */
class PassageTest extends \dev\TransactionTest {

	const IP = '203.0.113.41';
	const IP_OTHER = '198.51.100.17';
	const AGENT = 'Mozilla/5.0 zzTest passage';
	const AGENT_OTHER = 'Mozilla/5.0 zzTest autre';

	const TARGET = '/structure/zz-passage';

	/** Ce que la connexion et le passage écrivent en session, que chaque navigateur garde par hôte. */
	const SESSION_KEYS = ['user', 'userLoggedAt', 'userDeletedAt', 'userOld', 'activeBanForUser', PassageLib::SESSION, PassageLib::SESSION_SECRET];

	private array $serverInitial;
	private array $getInitial;
	private array $adminInitial;
	private ?\Closure $teamChannelSender;

	private ?string $host = NULL;

	/** Par navigateur : `ip`, `agent` et `sessions`, une par hôte. */
	private array $browsers = [];

	private User $eUser;

	public function setUp(): void {

		$this->serverInitial = $_SERVER;
		$this->getInitial = $_GET;
		$this->adminInitial = UserSetting::$admin;

		$this->teamChannelSender = \communication\TeamChannelLib::getSender();
		\communication\TeamChannelLib::setSender(NULL);

		parent::setUp();

		$this->host = \Lime::getSessionHosts()[0] ?? NULL;

		$this->browsers = [
			'titulaire' => ['ip' => self::IP, 'agent' => self::AGENT, 'sessions' => []],
			'voisin' => ['ip' => self::IP, 'agent' => self::AGENT, 'sessions' => []],
			'ailleurs' => ['ip' => self::IP_OTHER, 'agent' => self::AGENT, 'sessions' => []],
			'autreAgent' => ['ip' => self::IP, 'agent' => self::AGENT_OTHER, 'sessions' => []],
		];

		$this->eUser = $this->createUser('titulaire');

	}

	public function tearDown(): void {

		\session\SessionLib::clean();
		ConnectionLib::setOnline(new User());

		parent::tearDown();

		UserSetting::$admin = $this->adminInitial;
		\communication\TeamChannelLib::setSender($this->teamChannelSender);
		$_SERVER = $this->serverInitial;
		$_GET = $this->getInitial;

	}

	protected function getTransactionModel(): \ModuleModel {
		return User::model();
	}

	public function testSilentPassage(): void {

		if($this->assertDecorPresent($this->host !== NULL, 'un hôte déclaré pour ce mode') === FALSE) {
			return;
		}

		$this->logIn('titulaire', $this->host, $this->eUser);

		$urlEnter = $this->emit('titulaire');

		[$action, $urlConfirm] = $this->go('titulaire', $urlEnter);

		$this->assertEquals(\TemporaryRedirectAction::class, $action, 'même adresse et même agent : l\'arrivée renvoie aussitôt à la confirmation, sans écran');
		$this->assertEquals($this->host, parse_url($urlConfirm, PHP_URL_HOST), 'la confirmation se fait sur l\'hôte émetteur');
		$this->assertFalse($this->isLogged('titulaire', \Lime::getHost()), 'aucune connexion sur www avant la confirmation');

		[$action, $urlEnterConfirmed] = $this->go('titulaire', $urlConfirm);

		$this->assertEquals(\Lime::getHost(), parse_url($urlEnterConfirmed, PHP_URL_HOST), 'la confirmation renvoie sur www');

		[$action, $url] = $this->go('titulaire', $urlEnterConfirmed);

		$this->assertEquals([\TemporaryRedirectAction::class, self::TARGET], [$action, $url], 'le passage confirmé arrive sur la cible');
		$this->assertEquals($this->eUser['id'], $this->getSessionUser('titulaire', \Lime::getHost()), 'www porte le compte de l\'hôte');
		$this->assertFalse(array_key_exists(PassageLib::SESSION, $this->browsers['titulaire']['sessions'][\Lime::getHost()]), 'les nonces sont retirés à la connexion');

		[$action, $url] = $this->go('titulaire', $urlEnterConfirmed);

		$this->assertEquals([\TemporaryRedirectAction::class, '/'], [$action, $url], 'le jeton confirmé ne sert qu\'une fois');

		[$action, $url] = $this->go('titulaire', $urlEnter);

		$this->assertEquals([\TemporaryRedirectAction::class, '/'], [$action, $url], 'le jeton d\'émission consommé ne sert plus');

	}

	public function testOtherIpOrAgentShowsTheScreen(): void {

		if($this->assertDecorPresent($this->host !== NULL, 'un hôte déclaré pour ce mode') === FALSE) {
			return;
		}

		$this->logIn('titulaire', $this->host, $this->eUser);

		foreach(['ailleurs' => 'une autre adresse', 'autreAgent' => 'un autre agent'] as $browser => $case) {

			$urlEnter = $this->emit('titulaire');

			[$action, $data] = $this->go($browser, $urlEnter);

			$this->assertEquals(\ViewAction::class, $action, $case.' : l\'écran qui nomme le compte');
			$this->assertEquals($this->eUser['id'], $data->eUserPassage['id'], $case.' : l\'écran nomme le compte de l\'hôte');

			[$action, $url] = $this->go($browser, $data->url);

			$this->assertEquals(\Lime::getUrl().self::TARGET, $url, $case.' : la session de l\'hôte de ce navigateur n\'a pas émis, la confirmation la renvoie sans compte');
			$this->assertFalse($this->isLogged($browser, \Lime::getHost()), $case.' : aucun compte ouvert sur www');

			$this->assertEquals(self::TARGET, $this->pass('titulaire', $urlEnter), $case.' : le clic du tiers n\'a pas brûlé le jeton du titulaire');

		}

	}

	/** Le lien d'arrivée suivi par un autre navigateur sous la même adresse et le même agent : le chemin silencieux, refusé sur l'hôte. */
	public function testAnonymousVictimIsRefused(): void {

		if($this->assertDecorPresent($this->host !== NULL, 'un hôte déclaré pour ce mode') === FALSE) {
			return;
		}

		$this->logIn('titulaire', $this->host, $this->eUser);

		$urlEnter = $this->emit('titulaire');
		$logs = $this->countLogs($this->eUser);

		[$action, $urlConfirm] = $this->go('voisin', $urlEnter);

		$this->assertEquals(\TemporaryRedirectAction::class, $action, 'même adresse et même agent : le chemin silencieux');

		[$action, $url] = $this->go('voisin', $urlConfirm);

		$this->assertEquals(\Lime::getUrl().self::TARGET, $url, 'la session de l\'hôte du voisin n\'a pas émis : la cible sans compte');
		$this->assertFalse($this->isLogged('voisin', \Lime::getHost()), 'aucun compte ouvert sur www');
		$this->assertEquals($logs, $this->countLogs($this->eUser), 'aucune ligne de journal sur un refus');

	}

	public function testConfirmedTokenNeedsTheNonceOfTheSession(): void {

		if($this->assertDecorPresent($this->host !== NULL, 'un hôte déclaré pour ce mode') === FALSE) {
			return;
		}

		$this->logIn('titulaire', $this->host, $this->eUser);

		// Le jeton confirmé présenté par une autre session de www, qui n'a pas de nonce
		$urlEnterConfirmed = $this->confirm('titulaire');

		[$action, $url] = $this->go('voisin', $urlEnterConfirmed);

		$this->assertEquals('/', $url, 'sans nonce dans la session, le jeton confirmé ne connecte personne');
		$this->assertFalse($this->isLogged('voisin', \Lime::getHost()), 'aucun compte ouvert');

		// Le nonce passé dans l'adresse ne remplace pas celui de la session
		$nonce = $this->browsers['titulaire']['sessions'][\Lime::getHost()][PassageLib::SESSION];
		$nonce = reset($nonce)['nonce'];

		[$action, $url] = $this->go('voisin', $urlEnterConfirmed.'&nonce='.$nonce);

		$this->assertEquals('/', $url, 'le nonce de l\'adresse est ignoré');

		// Un autre nonce dans la session du titulaire
		$urlEnterConfirmed = $this->confirm('titulaire');

		foreach($this->browsers['titulaire']['sessions'][\Lime::getHost()][PassageLib::SESSION] as $token => $entry) {
			$this->browsers['titulaire']['sessions'][\Lime::getHost()][PassageLib::SESSION][$token]['nonce'] = str_repeat('a', 32);
		}

		[$action, $url] = $this->go('titulaire', $urlEnterConfirmed);

		$this->assertEquals('/', $url, 'un autre nonce ne connecte pas');
		$this->assertFalse($this->isLogged('titulaire', \Lime::getHost()), 'aucun compte ouvert');

	}

	public function testConfirmRefusesWithoutEnter(): void {

		if($this->assertDecorPresent($this->host !== NULL, 'un hôte déclaré pour ce mode') === FALSE) {
			return;
		}

		$this->logIn('titulaire', $this->host, $this->eUser);

		$token = $this->getToken($this->emit('titulaire'));

		foreach([
			'absent' => [],
			'vide' => ['nonce' => ''],
			'malformé' => ['nonce' => 'zz'],
			'en majuscules' => ['nonce' => str_repeat('A', 32)],
		] as $case => $nonce) {

			$get = ['token' => $token] + $nonce;

			[$action, $url] = $this->request('titulaire', $this->host, 'user/passage:confirm', $get);

			$this->assertEquals(\Lime::getUrl().self::TARGET, $url, 'nonce '.$case.' : refusé, vers la cible sans compte');

		}

		// Un nonce bien formé, mais qu'aucune arrivée n'a posé : la confirmation passe, www refuse
		[$action, $url] = $this->request('titulaire', $this->host, 'user/passage:confirm', ['token' => $token, 'nonce' => str_repeat('b', 32)]);

		$this->assertEquals(\Lime::getHost(), parse_url($url, PHP_URL_HOST), 'les refus précédents n\'ont pas consommé le jeton');

		[$action, $urlTarget] = $this->go('titulaire', $url);

		$this->assertEquals('/', $urlTarget, 'www refuse un jeton confirmé dont la session ne porte aucun nonce');

		// Le jeton confirmé renvoyé à la confirmation
		[$action, $urlRefused] = $this->request('titulaire', $this->host, 'user/passage:confirm', ['token' => $this->getToken($url), 'nonce' => str_repeat('b', 32)]);

		$this->assertEquals(\Lime::getUrl().'/', $urlRefused, 'un jeton confirmé n\'est pas un jeton d\'émission');

	}

	/** Le préfixe de la clé sépare les deux étapes : un jeton d'émission ne connecte jamais. */
	public function testIssuedTokenNeverLogsIn(): void {

		if($this->assertDecorPresent($this->host !== NULL, 'un hôte déclaré pour ce mode') === FALSE) {
			return;
		}

		$this->logIn('titulaire', $this->host, $this->eUser);

		$urlEnter = $this->emit('titulaire');

		$this->go('titulaire', $urlEnter);
		[$action, $url] = $this->go('titulaire', $urlEnter);

		$this->assertEquals(\TemporaryRedirectAction::class, $action, 'un second passage par l\'arrivée renvoie encore à la confirmation');
		$this->assertEquals($this->host, parse_url($url, PHP_URL_HOST), 'et ne connecte rien');
		$this->assertFalse($this->isLogged('titulaire', \Lime::getHost()), 'aucun compte ouvert par un jeton d\'émission, même avec un nonce posé');
		$this->assertEquals(1, count($this->browsers['titulaire']['sessions'][\Lime::getHost()][PassageLib::SESSION]), 'le nonce d\'un jeton ne se tire qu\'une fois');

	}

	public function testRefusedNoncesAreClearedAtLogin(): void {

		if($this->assertDecorPresent($this->host !== NULL, 'un hôte déclaré pour ce mode') === FALSE) {
			return;
		}

		$this->logIn('titulaire', $this->host, $this->eUser);

		// Un passage abandonné après l'arrivée laisse son nonce
		$this->go('titulaire', $this->emit('titulaire'));

		$this->assertEquals(self::TARGET, $this->pass('titulaire', $this->emit('titulaire')), 'le second passage aboutit');
		$this->assertFalse(array_key_exists(PassageLib::SESSION, $this->browsers['titulaire']['sessions'][\Lime::getHost()]), 'le nonce abandonné est retiré avec les autres');

	}

	public function testNoncesAreBounded(): void {

		if($this->assertDecorPresent($this->host !== NULL, 'un hôte déclaré pour ce mode') === FALSE) {
			return;
		}

		$this->logIn('titulaire', $this->host, $this->eUser);

		$tokens = [];

		for($position = 0; $position < PassageLib::NONCES_MAX + 2; $position++) {
			$urlEnter = $this->emit('titulaire');
			$tokens[] = $this->getToken($urlEnter);
			$this->go('titulaire', $urlEnter);
		}

		$nonces = $this->browsers['titulaire']['sessions'][\Lime::getHost()][PassageLib::SESSION];

		$this->assertEquals(array_slice($tokens, -PassageLib::NONCES_MAX), array_keys($nonces), 'la session ne garde que les derniers nonces, indexés par leur jeton');

	}

	public function testExpiry(): void {

		if($this->assertDecorPresent($this->host !== NULL, 'un hôte déclaré pour ce mode') === FALSE) {
			return;
		}

		$this->logIn('titulaire', $this->host, $this->eUser);

		$now = \Clock::timestamp();

		// L'échéance relue, la clé encore présente dans Redis
		$this->setClock(date('Y-m-d H:i:s', $now));

		$urlEnter = $this->emit('titulaire');

		$this->setClock(date('Y-m-d H:i:s', $now + PassageLib::TIMEOUT + 1));

		[$action, $url] = $this->go('titulaire', $urlEnter);

		$this->assertEquals('/', $url, 'un jeton d\'émission échu ne sert plus, même si sa clé reste');

		// Le nonce échu, le jeton confirmé encore valable
		$this->setClock(date('Y-m-d H:i:s', $now));

		$urlEnterConfirmed = $this->confirm('titulaire');

		foreach($this->browsers['titulaire']['sessions'][\Lime::getHost()][PassageLib::SESSION] as $token => $entry) {
			$this->browsers['titulaire']['sessions'][\Lime::getHost()][PassageLib::SESSION][$token]['expiresAt'] = $now - 1;
		}

		[$action, $url] = $this->go('titulaire', $urlEnterConfirmed);

		$this->assertEquals('/', $url, 'un nonce échu ne connecte plus');
		$this->assertFalse($this->isLogged('titulaire', \Lime::getHost()), 'aucun compte ouvert');

	}

	public function testMalformedTokens(): void {

		if($this->assertDecorPresent($this->host !== NULL, 'un hôte déclaré pour ce mode') === FALSE) {
			return;
		}

		$this->logIn('titulaire', $this->host, $this->eUser);

		$token = $this->getToken($this->emit('titulaire'));

		foreach(['', 'zz', strtoupper($token), '../'.substr($token, 3), str_repeat('a', 32)] as $tokenForged) {

			[$action, $url] = $this->request('titulaire', \Lime::getHost(), 'user/passage:enter', ['token' => $tokenForged]);

			$this->assertEquals('/', $url, var_export($tokenForged, TRUE).' : aucun passage');

		}

		// GET() retire les blancs de bord : la forme en \z se prouve sous la page
		$_SERVER['SERVER_NAME'] = \Lime::getHost();

		$this->assertEquals(PassageLib::REFUSED, PassageLib::enter(new User(), $token."\n")['result'], 'un jeton suivi d\'un saut de ligne ne forme aucune clé');

		$_SERVER['SERVER_NAME'] = $this->host;

		$this->assertEquals(PassageLib::REFUSED, PassageLib::confirm($this->eUser, $token, str_repeat('a', 32)."\n")['result'], 'un nonce suivi d\'un saut de ligne est refusé');

		$this->assertEquals(self::TARGET, $this->pass('titulaire', \user\PassageUi::urlEnter($token)), 'le vrai jeton reste valable');

	}

	public function testRoutesAreRefusedOnTheWrongHost(): void {

		if($this->assertDecorPresent($this->host !== NULL, 'un hôte déclaré pour ce mode') === FALSE) {
			return;
		}

		foreach([
			[\Lime::getHost(), 'user/passage'],
			[\Lime::getHost(), 'user/passage:confirm'],
			[$this->host, 'user/passage:enter'],
		] as [$host, $route]) {

			[$action] = $this->request('titulaire', $host, $route, ['token' => str_repeat('a', 32), 'nonce' => str_repeat('a', 32), 'target' => '/']);

			$this->assertEquals(\NotExistsAction::class, $action, $route.' se refuse sous '.$host);

		}

		// Le contrôle de la page tombé, la bibliothèque relit l'hôte de destination du jeton
		$this->logIn('titulaire', $this->host, $this->eUser);

		$token = $this->getToken($this->emit('titulaire'));

		$_SERVER['SERVER_NAME'] = 'zz-autre.example.org';

		$this->assertEquals(PassageLib::REFUSED, PassageLib::enter(new User(), $token)['result'], 'un jeton émis pour www ne s\'entre pas ailleurs');

		// Le jeton d'émission confirmé sous un autre hôte que celui qui l'a émis
		$token = $this->getToken($this->emit('titulaire'));

		$this->open('titulaire', $this->host);
		$_SERVER['SERVER_NAME'] = 'zz-autre.example.org';

		$entry = PassageLib::confirm($this->eUser, $token, str_repeat('a', 32));

		$this->close('titulaire', $this->host);

		$this->assertEquals([PassageLib::REFUSED, '/'], [$entry['result'], $entry['target']], 'un jeton émis sous l\'hôte ne se confirme pas ailleurs');

		// Le jeton confirmé, présenté par la session de www qui porte son nonce, sous un autre hôte
		$token = $this->getToken($this->confirm('titulaire'));

		$this->open('titulaire', \Lime::getHost());
		$_SERVER['SERVER_NAME'] = 'zz-autre.example.org';

		$entry = PassageLib::enter(new User(), $token);

		$this->close('titulaire', \Lime::getHost());

		$this->assertEquals(PassageLib::REFUSED, $entry['result'], 'un jeton confirmé pour www ne connecte pas ailleurs');
		$this->assertEquals(self::TARGET, $this->pass('titulaire', \user\PassageUi::urlEnter($token)), 'le refus n\'a rien consommé : le même jeton connecte sur www');

	}

	public function testRefusedAccounts(): void {

		if($this->assertDecorPresent($this->host !== NULL, 'un hôte déclaré pour ce mode') === FALSE) {
			return;
		}

		$this->logIn('titulaire', $this->host, $this->eUser);

		// Sans compte sur l'hôte : la cible, sans jeton
		[$action, $url] = $this->request('voisin', $this->host, 'user/passage', ['target' => self::TARGET]);

		$this->assertEquals(\Lime::getUrl().self::TARGET, $url, 'sans compte, aucun jeton');

		// Administrateur à l'émission
		UserSetting::$admin = [$this->eUser['id']];

		[$action, $url] = $this->request('titulaire', $this->host, 'user/passage', ['target' => self::TARGET]);

		$this->assertEquals(\Lime::getUrl().self::TARGET, $url, 'un administrateur ne passe pas');

		// Devenu administrateur avant l'arrivée
		UserSetting::$admin = [];

		$urlEnter = $this->emit('titulaire');

		UserSetting::$admin = [$this->eUser['id']];

		[$action, $url] = $this->go('titulaire', $urlEnter);

		$this->assertEquals('/', $url, 'un compte devenu administrateur n\'entre plus');

		UserSetting::$admin = [];

		// Banni par l'adresse d'arrivée
		$urlEnter = $this->emit('titulaire');

		$fw = new \FailWatch();
		BanLib::createBan(new User(), $this->createUser('banisseur'), ['ip'], 'recette', 1, $fw, self::IP);

		[$action, $url] = $this->go('titulaire', $urlEnter);

		$this->assertEquals('/', $url, 'un compte banni depuis cette adresse n\'entre pas');

	}

	/** Une connexion externe ferait sur www une connexion ordinaire du compte emprunté. */
	public function testExternalLoginDoesNotPass(): void {

		if($this->assertDecorPresent($this->host !== NULL, 'un hôte déclaré pour ce mode') === FALSE) {
			return;
		}

		$this->logIn('titulaire', $this->host, $this->eUser);

		$this->browsers['titulaire']['sessions'][$this->host]['userOld'] = $this->createUser('administrateur')['id'];

		[$action, $url] = $this->request('titulaire', $this->host, 'user/passage', ['target' => self::TARGET]);

		$this->assertEquals(\Lime::getUrl().self::TARGET, $url, 'aucun jeton sous une connexion externe');

	}

	public function testOtherAccountOnWwwShowsTheScreen(): void {

		if($this->assertDecorPresent($this->host !== NULL, 'un hôte déclaré pour ce mode') === FALSE) {
			return;
		}

		$this->logIn('titulaire', $this->host, $this->eUser);
		$this->logIn('titulaire', \Lime::getHost(), $this->createUser('autre'));

		[$action] = $this->go('titulaire', $this->emit('titulaire'));

		$this->assertEquals(\ViewAction::class, $action, 'www connecté à un autre compte : l\'écran, jamais le chemin silencieux');

		$this->logIn('titulaire', \Lime::getHost(), $this->eUser);

		[$action, $url] = $this->go('titulaire', $this->emit('titulaire'));

		$this->assertEquals($this->host, parse_url($url, PHP_URL_HOST), 'www déjà sur ce compte : le chemin silencieux');

	}

	/**
	 * Un jeton émis sous A : la confirmation réussit sans autre geste, échoue après la déconnexion de
	 * A, échoue après la connexion de B dans le même navigateur.
	 */
	public function testSecretFollowsTheAccount(): void {

		if($this->assertDecorPresent($this->host !== NULL, 'un hôte déclaré pour ce mode') === FALSE) {
			return;
		}

		$eUserOther = $this->createUser('autre');

		$this->logIn('titulaire', $this->host, $this->eUser);

		$this->assertEquals(self::TARGET, $this->pass('titulaire', $this->emit('titulaire')), 'sans autre geste, le passage aboutit');

		foreach([
			'déconnexion de A' => fn() => $this->logOut('titulaire', $this->host),
			'connexion de B' => fn() => $this->logIn('titulaire', $this->host, $eUserOther),
		] as $case => $gesture) {

			$this->logIn('titulaire', $this->host, $this->eUser);

			[$action, $urlConfirm] = $this->go('titulaire', $this->emit('titulaire'));

			$gesture();

			[$action, $url] = $this->go('titulaire', $urlConfirm);

			$this->assertEquals(\Lime::getUrl().self::TARGET, $url, $case.' : la confirmation refuse le jeton émis sous A');

		}

	}

	public function testSecret(): void {

		if($this->assertDecorPresent($this->host !== NULL, 'un hôte déclaré pour ce mode') === FALSE) {
			return;
		}

		$this->logIn('titulaire', $this->host, $this->eUser);

		$this->emit('titulaire');
		$secret = $this->browsers['titulaire']['sessions'][$this->host][PassageLib::SESSION_SECRET];

		$this->emit('titulaire');

		$this->assertEquals($secret, $this->browsers['titulaire']['sessions'][$this->host][PassageLib::SESSION_SECRET], 'une seconde émission de la même session reprend le secret');
		$this->assertEquals($this->eUser['id'], $secret['user'], 'le secret est tiré pour le compte en ligne');

		foreach([
			'session sans secret' => NULL,
			'secret malformé' => ['user' => $this->eUser['id'], 'secret' => 'zz'],
			'secret d\'un autre compte' => ['user' => $this->createUser('autre')['id'], 'secret' => $secret['secret']],
		] as $case => $entry) {

			[$action, $urlConfirm] = $this->go('titulaire', $this->emit('titulaire'));

			if($entry === NULL) {
				unset($this->browsers['titulaire']['sessions'][$this->host][PassageLib::SESSION_SECRET]);
			} else {
				$this->browsers['titulaire']['sessions'][$this->host][PassageLib::SESSION_SECRET] = $entry;
			}

			[$action, $url] = $this->go('titulaire', $urlConfirm);

			$this->assertEquals(\Lime::getUrl().self::TARGET, $url, $case.' : refusé');
			$this->assertFalse(array_key_exists(PassageLib::SESSION_SECRET, $this->browsers['titulaire']['sessions'][$this->host]), $case.' : la confirmation ne tire aucun secret, et retire celui qui ne vaut pas');

		}

		$this->emit('titulaire');

		$this->assertTrue($secret['secret'] !== $this->browsers['titulaire']['sessions'][$this->host][PassageLib::SESSION_SECRET]['secret'], 'l\'émission suivante tire un secret neuf');

	}

	/**
	 * Le secret de A recopié dans la session où B est en ligne, ce qu'aucun geste ne produit puisque
	 * la connexion de B vide la session : seule la comparaison du compte du jeton au compte en ligne
	 * le refuse.
	 */
	public function testConfirmComparesTheAccount(): void {

		if($this->assertDecorPresent($this->host !== NULL, 'un hôte déclaré pour ce mode') === FALSE) {
			return;
		}

		$eUserOther = $this->createUser('autre');

		$this->logIn('titulaire', $this->host, $this->eUser);

		[$action, $urlConfirm] = $this->go('titulaire', $this->emit('titulaire'));

		$secret = $this->browsers['titulaire']['sessions'][$this->host][PassageLib::SESSION_SECRET]['secret'];

		$this->logIn('titulaire', $this->host, $eUserOther);
		$this->browsers['titulaire']['sessions'][$this->host][PassageLib::SESSION_SECRET] = ['user' => $eUserOther['id'], 'secret' => $secret];

		[$action, $url] = $this->go('titulaire', $urlConfirm);

		$this->assertEquals(\Lime::getUrl().self::TARGET, $url, 'le jeton émis sous A ne se confirme pas sous B, même avec le secret de A');

	}

	public function testLinks(): void {

		if($this->assertDecorPresent($this->host !== NULL, 'un hôte déclaré pour ce mode') === FALSE) {
			return;
		}

		$_SERVER['SERVER_NAME'] = $this->host;

		$this->assertEquals(['/user/passage?target='.urlencode(self::TARGET), ' data-ajax-navigation="never"'], [PassageUi::url(self::TARGET), PassageUi::getNavigation()], 'sous l\'hôte, le lien passe par l\'émission et quitte la navigation ajax');

		$_SERVER['SERVER_NAME'] = \Lime::getHost();

		$this->assertEquals([\Lime::getUrl().self::TARGET, ''], [PassageUi::url(self::TARGET), PassageUi::getNavigation()], 'sous www, le lien reste sur son origine et garde la navigation ajax');

	}

	public function testTarget(): void {

		foreach(['/', self::TARGET, '/structure/7?tab=1#ancre'] as $target) {
			$this->assertEquals($target, PassageLib::getTarget($target), $target.' reste sur www');
		}

		foreach(['', '//x.example.org', 'https://x.example.org/', \Lime::getUrl().'/', 'http://'.($this->host ?? 'zz.example.org').'/', '/\\x.example.org', "/\t/x.example.org", 'javascript:alert(1)'] as $target) {
			$this->assertEquals('/', PassageLib::getTarget($target), var_export($target, TRUE).' se ramène à /');
		}

	}

	/** L'adresse de l'émission, qui porte le jeton d'émission vers www. */
	private function emit(string $browser): string {

		[$action, $url] = $this->request($browser, $this->host, 'user/passage', ['target' => self::TARGET]);

		$this->assertEquals(\Lime::getHost(), parse_url($url, PHP_URL_HOST), 'l\'émission renvoie sur www');

		return $url;

	}

	/** Le jeton confirmé du titulaire, émis, posé et confirmé, sans le suivre. */
	private function confirm(string $browser): string {

		[$action, $urlConfirm] = $this->go($browser, $this->emit($browser));
		[$action, $url] = $this->go($browser, $urlConfirm);

		return $url;

	}

	/** Suit l'adresse d'arrivée jusqu'au bout, et rend la dernière redirection. */
	private function pass(string $browser, string $url): string {

		for($step = 0; $step < 3; $step++) {

			[$action, $url] = $this->go($browser, $url);

			if(str_contains($url, '/user/passage') === FALSE) {
				return $url;
			}

		}

		return $url;

	}

	private function getToken(string $url): string {

		parse_str(parse_url($url, PHP_URL_QUERY), $query);

		return $query['token'];

	}

	/** Une adresse absolue, suivie par ce navigateur sur l'hôte qu'elle nomme. */
	private function go(string $browser, string $url): array {

		$parts = parse_url($url);
		parse_str($parts['query'] ?? '', $get);

		return $this->request($browser, $parts['host'], ltrim($parts['path'], '/'), $get);

	}

	private function request(string $browser, string $host, string $route, array $get): array {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'GET');

		$this->open($browser, $host);

		$_SERVER['REMOTE_ADDR'] = $this->browsers[$browser]['ip'];
		$_SERVER['HTTP_USER_AGENT'] = $this->browsers[$browser]['agent'];
		$_GET = $get;

		$data = new \stdClass();
		$data->eUserOnline = ConnectionLib::getOnline();

		try {
			// Les routes de la page n'ont pas d'adresse déclarée : la page et son nom, comme les résout Page::getIndexPages()
			[$request, $name] = explode(':', $route.(str_contains($route, ':') ? '' : ':index'), 2);

			\Page::execute([[$request, $name, [], NULL]], $data);
			return ['aucune action', NULL];
		} catch(\ViewAction $action) {
			return [\ViewAction::class, new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)];
		} catch(\PermanentRedirectAction|\RedirectAction $action) {
			return [get_class($action), new \ReflectionProperty($action, 'url')->getValue($action)];
		} catch(\Action $action) {
			return [get_class($action), NULL];
		} finally {
			$this->close($browser, $host);
			$requestMethod->setValue(NULL, $requestMethodInitial);
		}

	}

	private function logIn(string $browser, string $host, User $eUser): void {

		$this->open($browser, $host);
		ConnectionLib::logInUser($eUser);
		$this->close($browser, $host);

	}

	private function logOut(string $browser, string $host): void {

		$this->open($browser, $host);
		ConnectionLib::logOut(ConnectionLib::getOnline());
		$this->close($browser, $host);

	}

	/**
	 * Charge la session de ce navigateur pour cet hôte, et le compte qu'elle porte comme compte en
	 * ligne : `getOnline()` rendrait sinon celui de la requête précédente.
	 */
	private function open(string $browser, string $host): void {

		$_SERVER['SERVER_NAME'] = $host;
		\session\SessionLib::clean();

		foreach($this->browsers[$browser]['sessions'][$host] ?? [] as $key => $value) {
			\session\SessionLib::set($key, $value);
		}

		ConnectionLib::setOnline($this->getSessionUser($browser, $host) === NULL ? new User() : UserLib::getById($this->getSessionUser($browser, $host)));

	}

	private function close(string $browser, string $host): void {

		$this->browsers[$browser]['sessions'][$host] = [];

		foreach(self::SESSION_KEYS as $key) {
			if(\session\SessionLib::exists($key)) {
				$this->browsers[$browser]['sessions'][$host][$key] = \session\SessionLib::get($key);
			}
		}
		ConnectionLib::setOnline(new User());

	}

	private function getSessionUser(string $browser, string $host): ?int {
		return $this->browsers[$browser]['sessions'][$host]['user'] ?? NULL;
	}

	private function isLogged(string $browser, string $host): bool {
		return ($this->getSessionUser($browser, $host) !== NULL);
	}

	private function countLogs(User $eUser): int {

		return Log::model()
			->whereUser($eUser)
			->count();

	}

	private function createUser(string $name): User {

		// Sans build(), qui contrôlerait la forme et l'unicité de l'adresse : le test la pose lui-même, neuve et dans un domaine réservé, et rien ne vient d'une saisie
		$eUser = new User([
			'firstName' => 'zzTest',
			'lastName' => $name,
			'email' => 'zztest.passage.'.$name.'.'.uniqid().'@example.org',
			'visibility' => User::PRIVATE,
			'roleCustomer' => TRUE,
			'roleProducer' => FALSE,
			'roleConsultant' => FALSE,
			'roleTeacher' => FALSE,
			'status' => User::ACTIVE
		]);

		UserLib::create($eUser);

		return $eUser;

	}

}
?>
