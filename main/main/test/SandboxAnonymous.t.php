<?php
namespace main;

/**
 * Sur le bac à sable, une page demandée sans session répond 403, inscription, connexion et pages publiques
 * comprises (`MainSetting::$anonymousOpen`, décidé le 2026-11-20). Seules les pages de `MainSetting::ANONYMOUS_SERVED`
 * et de `MainSetting::ANONYMOUS_SERVED_CLOSED` et les routes distantes passent, et, sur le bac à sable seul, celles de
 * `MainSetting::ANONYMOUS_SERVED_MOBILE`, par où l'appli de la caisse se connecte (`MainSetting::$anonymousMobileOpen`,
 * décidé le 2026-12-07).
 *
 * Le réglage est fermé par l'installation (main/Lime.s.php), que la dev n'est pas : le test le ferme lui-même. Les
 * pages ne se jouent pas par `Page::execute()` : la requête d'un test est en ligne de commande, et `PageLib::common()`
 * rend la main avant ses gardes. Le test joue la règle qu'elles lisent (`PageLib::acceptAnonymous()`), la présence
 * d'un cookie que lit la première (`PageLib::hasSessionCookie()`), le refus qu'elles lèvent (`PageLib::refuseAnonymous()`),
 * la bande, posée sur une page du bac à sable vue connecté (`MainSetting::$sandboxBand`), la déconnexion, qui
 * renvoie à la production, et l'API, servie sans session (`PageLib::isWithoutApiSession()`), dont SandboxApiSession
 * joue les appels. Les trois gardes de `common()` et la lecture de cette règle sont tenues par
 * `SandboxAnonymousSentinel`.
 *
 * Non joué ici : le 403 rendu par le serveur web du bac à sable, le démarrage sous son environnement, et le rendu de
 * la page du refus et de la bande, vus dans Chrome.
 *
 * Lancement : dev/test package=main file=SandboxAnonymous
 */
class SandboxAnonymousTest extends \Test {

	/** Des pages qu'un visiteur atteint ailleurs, sous les noms que rend la page résolue. */
	const REFUSED = [
		['index', 'index', 'l\'accueil'],
		['user/log', 'form', 'la connexion'],
		['user/signUp', '/inscription', 'l\'inscription'],
		['user/forgotten', 'index', 'le mot de passe oublié'],
		['shop/public', '/shop/public/{fqn}', 'une boutique'],
		['website/public', '/public/{domain}/', 'un site de structure'],
		['error', '404', 'la page d\'une adresse inconnue'],
		['error', '403', 'la page d\'un refus'],
		['maintenance', 'index', 'la maintenance'],
	];

	const USER = 'decor.sans.structure@example.org';

	/** Ce que l'appli de la caisse et son système demandent sans cookie : l'adresse, sa méthode, la page résolue. */
	const MOBILE = [
		['.well-known/assetlinks.json', 'GET', 'selling/wellKnown:/.well-known/assetlinks.json'],
		['.well-known/apple-app-site-association', 'GET', 'selling/wellKnown:/.well-known/apple-app-site-association'],
		['api/oauth/token', 'POST', 'api/token:/api/oauth/token'],
		['api/oauth/revoke', 'POST', 'api/token:/api/oauth/revoke'],
	];

	/** Des adresses voisines, qui gardent la session : l'autorisation, où le compte consent, d'abord. */
	const MOBILE_REFUSED = [
		['api/oauth/authorize', 'GET', 'api/authorize:/api/oauth/authorize'],
		['api/oauth/authorize', 'POST', 'api/authorize:/api/oauth/authorize'],
		['api/oauth/demo', 'GET', 'api/demo:/api/oauth/demo'],
		['.well-known/security.txt', 'GET', 'presentation/disclosure:/.well-known/security.txt'],
		['caisse-mobile/oauth', 'GET', 'selling/mobile:/caisse-mobile/oauth'],
	];

	private bool $anonymousOpenInitial;
	private bool $anonymousMobileOpenInitial;
	private \user\User $eUserInitial;

	public function setUp(): void {

		$this->anonymousOpenInitial = MainSetting::$anonymousOpen;
		$this->anonymousMobileOpenInitial = MainSetting::$anonymousMobileOpen;
		$this->eUserInitial = \user\ConnectionLib::getOnline();

		parent::setUp();

	}

	public function tearDown(): void {

		parent::tearDown();

		MainSetting::$anonymousOpen = $this->anonymousOpenInitial;
		MainSetting::$anonymousMobileOpen = $this->anonymousMobileOpenInitial;
		\user\ConnectionLib::setOnline($this->eUserInitial);

	}

	public function testDevServesEveryone(): void {

		$this->assertEquals(ENV_DEV, LIME_ENV, 'le test tourne en dev');
		$this->assertEquals(TRUE, MainSetting::$anonymousOpen, 'hors du bac à sable, une page sert sans session');

		foreach(self::REFUSED as [$request, $name, $label]) {
			$this->assertEquals(TRUE, PageLib::acceptAnonymous($request, $name, 'http'), 'ouvert, '.$label.' sert sans session');
		}

	}

	public function testClosedRefusesEveryOtherPage(): void {

		MainSetting::$anonymousOpen = FALSE;

		foreach(self::REFUSED as [$request, $name, $label]) {
			$this->assertEquals(FALSE, PageLib::acceptAnonymous($request, $name, 'http'), 'fermé, '.$label.' est refusée');
		}

		foreach(array_keys(MainSetting::ANONYMOUS_SERVED + MainSetting::ANONYMOUS_SERVED_CLOSED) as $served) {

			[$request, $name] = explode(':', $served, 2);

			$this->assertEquals(TRUE, PageLib::acceptAnonymous($request, $name, 'http'), 'fermé, '.$served.' sert encore');

		}

		$this->assertEquals(TRUE, PageLib::acceptAnonymous('sandbox/remote/origin', 'login', 'remote'), 'une route distante, signée par la production');
		$this->assertEquals(TRUE, PageLib::acceptAnonymous('index', 'index', 'remote'), 'admise par son type, quelle que soit la page');

		$this->assertEquals(FALSE, PageLib::acceptAnonymous('sandbox/origin', 'dologin', 'http'), 'un nom dans une autre casse');
		$this->assertEquals(FALSE, PageLib::acceptAnonymous('sandbox', 'origin:doLogIn', 'http'), 'la même clé coupée ailleurs');
		$this->assertEquals(FALSE, PageLib::acceptAnonymous('selling/market', 'caisse/coquille', 'http'), 'l\'adresse au lieu du nom de la route');
		$this->assertEquals(FALSE, PageLib::acceptAnonymous('selling/market', '/caisse/{id@int}/', 'http'), 'une autre page de la caisse');

	}

	/**
	 * Le serveur web sert lui-même une feuille de style ou un script construits (`Asset::importHtml()`), et passe à PHP
	 * celui qui n'est pas encore écrit : après chaque mise en production, la première demande arrive à la page de la
	 * minification, souvent sans session, depuis la page du refus ou depuis le service worker de la caisse. Refusée,
	 * elle rend la page du refus à la place de la feuille, et la page s'affiche sans style.
	 */
	public function testBuiltFilesServedWhenClosed(): void {

		MainSetting::$anonymousOpen = FALSE;

		foreach(['css', 'js'] as $type) {

			// L'adresse que la page écrit, sans la liste des fichiers, qui ne compte pas dans la page résolue
			$address = 'minify/'.\Asset::getVersion().'/'.\dev\MinifyLib::buildFilename(['main:'.$type.'/x'], $type);

			[$request, $name] = \Page::resolve($address, 'GET');

			$this->assertEquals(['dev/minify', '/minify/{version}/{filename}'], [$request, $name], 'l\'adresse d\'un fichier '.$type.' construit mène à la page de la minification');
			$this->assertEquals(TRUE, PageLib::acceptAnonymous($request, $name, 'http'), 'fermé, un fichier '.$type.' construit sert sans session');

		}

		$this->assertEquals(FALSE, PageLib::acceptAnonymous('dev/asset', 'index', 'http'), 'une autre page du même package');

	}

	/**
	 * L'appli de la caisse se connecte sur le bac à sable (décidé le 2026-12-07) : Android et iOS lisent sans cookie
	 * les deux fichiers du domaine, l'appli échange son code et révoque son jeton sans cookie. L'autorisation, où le
	 * compte consent, garde la session. Hier, fermé aux visiteurs lui aussi, ne sert rien de cela.
	 */
	public function testMobileLoginServedOnSandboxOnly(): void {

		$this->assertEquals(array_column(self::MOBILE, 2), array_keys(MainSetting::ANONYMOUS_SERVED_MOBILE), 'la liste de l\'appli de la caisse est celle que ce test joue');
		$this->assertEquals([], array_intersect_key(MainSetting::ANONYMOUS_SERVED_MOBILE, MainSetting::ANONYMOUS_SERVED + MainSetting::ANONYMOUS_SERVED_CLOSED), 'aucune de ses pages n\'est admise partout');
		$this->assertEquals(FALSE, new \ReflectionProperty(MainSetting::class, 'anonymousMobileOpen')->getDefaultValue(), 'fermé par défaut');

		// Chaque adresse mène à la page que la liste nomme
		foreach(array_merge(self::MOBILE, $this->getMobileRefused()) as [$address, $method, $served]) {
			$this->assertEquals($served, implode(':', \Page::resolve($address, $method)), $method.' /'.$address.' mène à '.$served);
		}

		// Le réglage du bac à sable
		MainSetting::$anonymousOpen = FALSE;
		MainSetting::$anonymousMobileOpen = TRUE;

		foreach(self::MOBILE as [$address, $method]) {

			[$request, $name] = \Page::resolve($address, $method);

			$this->assertEquals(TRUE, PageLib::acceptAnonymous($request, $name, 'http'), 'sur le bac à sable, '.$method.' /'.$address.' sert sans session');

		}

		foreach($this->getMobileRefused() as [$address, $method]) {

			[$request, $name] = \Page::resolve($address, $method);

			$this->assertEquals(FALSE, PageLib::acceptAnonymous($request, $name, 'http'), 'sur le bac à sable, '.$method.' /'.$address.' reste refusée sans session');

		}

		$this->assertEquals(FALSE, PageLib::acceptAnonymous('api/token', 'index', 'http'), 'une autre page du même fichier');
		$this->assertEquals(FALSE, PageLib::acceptAnonymous('index', 'index', 'http'), 'l\'accueil reste refusé');

		// Le réglage de hier, dont le bloc ferme aux visiteurs sans ouvrir l'appli
		MainSetting::$anonymousMobileOpen = FALSE;

		foreach(array_merge(self::MOBILE, $this->getMobileRefused()) as [$address, $method]) {

			[$request, $name] = \Page::resolve($address, $method);

			$this->assertEquals(FALSE, PageLib::acceptAnonymous($request, $name, 'http'), 'sur hier, '.$method.' /'.$address.' est refusée sans session');

		}

		// Ouvert aux visiteurs, le réglage de l'appli ne ferme rien
		MainSetting::$anonymousOpen = TRUE;

		foreach(self::MOBILE as [$address, $method]) {

			[$request, $name] = \Page::resolve($address, $method);

			$this->assertEquals(TRUE, PageLib::acceptAnonymous($request, $name, 'http'), 'ailleurs, '.$method.' /'.$address.' sert comme toute page');

		}

	}

	/** Le bloc du bac à sable de main/Lime.s.php ouvre la connexion de l'appli, celui de hier non. */
	public function testMobileLoginOpenedBySandboxBlockOnly(): void {

		$lime = file_get_contents(LIME_DIRECTORY.'/main/Lime.s.php');

		$this->assertEquals(1, substr_count($lime, '$anonymousMobileOpen'), 'un seul bloc pose le réglage');

		$block = substr($lime, strpos($lime, 'if(LIME_ENV === ENV_SANDBOX) {'));
		$block = substr($block, 0, strpos($block, "\n}\n"));

		$this->assertEquals(1, preg_match('/^\t\\\\main\\\\MainSetting::\$anonymousMobileOpen = TRUE;$/m', $block), 'celui du bac à sable');

	}

	public function testApiWithoutSessionWhenClosed(): void {

		$this->assertEquals(FALSE, PageLib::isWithoutApiSession('api/index', 'index'), 'ouvert, l\'API garde sa session');

		MainSetting::$anonymousOpen = FALSE;

		$this->assertEquals(TRUE, PageLib::isWithoutApiSession('api/index', 'index'), 'fermé, l\'API n\'ouvre pas de session');
		$this->assertEquals(FALSE, PageLib::isWithoutApiSession('api/demo', 'index'), 'la démonstration de l\'autorisation, qui garde son vérificateur en session');
		$this->assertEquals(FALSE, PageLib::isWithoutApiSession('api/index', 'other'), 'une autre page du même fichier');
		$this->assertEquals(FALSE, PageLib::isWithoutApiSession('index', 'index'), 'l\'accueil');

	}

	public function testSessionCookie(): void {

		$session = \session\SessionLib::getCookieName('session'.LIME_ENV);
		$autologin = \session\SessionLib::getCookieName('autologin');

		$this->assertEquals(FALSE, PageLib::hasSessionCookie([]), 'sans cookie');
		$this->assertEquals(FALSE, PageLib::hasSessionCookie(['other' => 'x', 'session' => 'x']), 'un autre cookie');
		$this->assertEquals(TRUE, PageLib::hasSessionCookie([$session => 'x']), 'le cookie de la session');
		$this->assertEquals(TRUE, PageLib::hasSessionCookie([$autologin => 'x']), 'le cookie de la reconnexion');

	}

	public function testRefusalSaysWhereToEnter(): void {

		foreach(['ajax', 'remote'] as $requestedWith) {

			$action = PageLib::refuseAnonymous(new \stdClass(), $requestedWith);

			$this->assertEquals(\StatusAction::class, get_class($action), 'une requête '.$requestedWith.' garde le code nu');

		}

		$data = new \stdClass();
		$action = PageLib::refuseAnonymous($data, 'http');

		$this->assertEquals(\ViewAction::class, get_class($action), 'le navigateur reçoit la page qui dit où l\'on entre');
		$this->assertEquals('/error:403Sandbox', new \ReflectionProperty($action, 'path')->getValue($action), 'la page du bac à sable, et non error:403, qui renverrait vers la connexion fermée');
		$this->assertEquals(FALSE, $data->isLogged, 'rendue sans session');
		$this->assertEquals(TRUE, $data->eUserOnline->empty(), 'rendue sans utilisateur, donc sans bande');

	}

	public function testBandOnlyOnSandbox(): void {

		$this->assertEquals(ENV_DEV, LIME_ENV, 'le test tourne en dev');
		$this->assertEquals(FALSE, MainSetting::$sandboxBand, 'hors du bac à sable, aucune page ne porte la bande');

		// Le bloc du bac à sable de main/Lime.s.php la pose, avec la fermeture aux visiteurs
		$lime = file_get_contents(LIME_DIRECTORY.'/main/Lime.s.php');
		$block = substr($lime, strpos($lime, 'if(LIME_ENV === ENV_SANDBOX) {'));
		$block = substr($block, 0, strpos($block, "\n}\n"));

		// Une ligne entière, qu'un commentaire posé devant ne laisse pas passer
		$this->assertEquals(1, preg_match('/^\t\\\\main\\\\MainSetting::\$sandboxBand = TRUE;$/m', $block), 'le bac à sable porte la bande');

	}

	public function testHomeExtrasClosedOnlyOnSandbox(): void {

		$this->assertEquals(TRUE, MainSetting::$homeExtrasOpen, 'hors du bac à sable, l\'accueil garde ce qui suit les structures');

		$lime = file_get_contents(LIME_DIRECTORY.'/main/Lime.s.php');
		$block = substr($lime, strpos($lime, 'if(LIME_ENV === ENV_SANDBOX) {'));
		$block = substr($block, 0, strpos($block, "\n}\n"));

		$this->assertEquals(1, preg_match('/^\t\\\\main\\\\MainSetting::\$homeExtrasOpen = FALSE;$/m', $block), 'le bac à sable arrête l\'accueil aux structures');

	}

	public function testBandOnlyWhenLogged(): void {

		$eUser = \user\User::model()
			->select(\user\User::getSelection())
			->whereEmail(self::USER)
			->get();

		if($this->assertDecorPresent($eUser->notEmpty(), 'le compte '.self::USER.' du décor') === FALSE) {
			return;
		}

		$hasBand = new \ReflectionMethod(\RootTemplate::class, 'hasSandboxBand');
		$template = new \RootTemplate();

		$sandboxBandInitial = MainSetting::$sandboxBand;

		try {

			MainSetting::$sandboxBand = TRUE;

			$template->setData((object)['eUserOnline' => new \user\User()]);
			$this->assertEquals(FALSE, $hasBand->invoke($template), 'le refus, vu sans session, ne porte pas la bande');

			$template->setData((object)['eUserOnline' => $eUser]);
			$this->assertEquals(TRUE, $hasBand->invoke($template), 'une page vue connecté la porte');

			MainSetting::$sandboxBand = FALSE;
			$this->assertEquals(FALSE, $hasBand->invoke($template), 'hors du bac à sable, même connecté, aucune bande');

		} finally {
			MainSetting::$sandboxBand = $sandboxBandInitial;
		}

	}

	public function testLogOutLeadsToProduction(): void {

		$eUser = \user\User::model()
			->select(\user\User::getSelection())
			->whereEmail(self::USER)
			->get();

		if($this->assertDecorPresent($eUser->notEmpty(), 'le compte '.self::USER.' du décor') === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($eUser);
		$this->assertEquals('/?success=user\\User::bye', $this->playLogOut(NULL), 'ouvert, la déconnexion mène à l\'accueil');

		MainSetting::$anonymousOpen = FALSE;

		\user\ConnectionLib::setOnline($eUser);
		$this->assertEquals(MainSetting::$productionOrigin, $this->playLogOut(NULL), 'fermé, à la production');

		\user\ConnectionLib::setOnline($eUser);
		$this->assertEquals(MainSetting::$productionOrigin, $this->playLogOut('/ferme/1'), 'fermé, le retour posté ne compte pas');

	}

	/**
	 * Joue la déconnexion, avec le retour que le formulaire poste.
	 *
	 * @return string L'adresse où la page redirige
	 */
	private function playLogOut(?string $redirect): string {

		// Posée par HttpRoute, que la ligne de commande ne joue pas, et lue par ConnectionLib::checkLogged()
		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$page = LIME_DIRECTORY.'/base/user/page/log.p.php';

		\Page::includeFile($page);

		$route = array_column(\Page::all()[$page], NULL, 'name')['out'];

		$create = new \ReflectionFunction($route['create'])->getStaticVariables()['create'];

		$postBefore = $_POST;
		$_POST = ($redirect === NULL) ? [] : ['redirect' => $redirect];

		try {
			$create(new \stdClass());
			return 'nothing';
		} catch(\RedirectAction $action) {
			return new \ReflectionProperty($action, 'url')->getValue($action);
		} finally {
			$_POST = $postBefore;
		}

	}

	/**
	 * Les adresses voisines que l'installation sert : la copie publique du dépôt n'a pas le package presentation, qui
	 * sert `security.txt`.
	 */
	private function getMobileRefused(): array {

		return array_values(array_filter(
			self::MOBILE_REFUSED,
			fn(array $route) => str_starts_with($route[2], 'presentation/') === FALSE or \structure\StructureSetting::hasPresentationPackage()
		));

	}

}
?>
