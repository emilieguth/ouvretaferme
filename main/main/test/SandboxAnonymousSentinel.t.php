<?php
namespace main;

require_once __DIR__.'/DemoUploadSentinel.t.php';

/**
 * Sur le bac à sable, aucune page ne sert un visiteur sans session hors de `MainSetting::ANONYMOUS_SERVED`, de
 * `MainSetting::ANONYMOUS_SERVED_CLOSED`, de `MainSetting::ANONYMOUS_SERVED_MOBILE`, par où l'appli de la caisse se
 * connecte (décidé le 2026-12-07), et des routes distantes (`MainSetting::$anonymousOpen`, décidé le 2026-11-20).
 *
 * La garde est posée dans `PageLib::common()`, que toute page traverse, une fois par chemin de la méthode : sans cookie
 * juste après le retour de la ligne de commande, dans la branche qui sert sans ouvrir de session, et après la lecture
 * de `isLogged` pour un cookie mort. Elle ne tient que si ces choses restent vraies, qu'aucune ne rappelle à celui qui
 * les défera, en dev, où la garde ne joue pas :
 * - `PageLib::common()` est le premier geste du seul constructeur de page du produit, ce que tient
 *   `DemoUploadSentinel::testCommonOpensTheOnlyConstructor()` ;
 * - la première garde suit le retour de la ligne de commande, la troisième suit la lecture de `isLogged` ;
 * - tout autre retour de `common()` est dans un bloc qui commence par la garde ;
 * - chaque garde garde sa forme, mot pour mot, suivie de son refus ;
 * - chaque entrée de `ANONYMOUS_SERVED`, de `ANONYMOUS_SERVED_CLOSED`, vide dans la copie publique, et de
 *   `ANONYMOUS_SERVED_MOBILE` que le bac à sable seul y ajoute, désigne une page qui déclare ce nom, et porte sa raison ;
 * - la branche sans session lit `PageLib::isWithoutApiSession()` sur la page résolue, derrière la garde : sans cette
 *   lecture, chaque appel de l'API du bac à sable laisse une session.
 *
 * Une page publique neuve ne rouvre rien : la liste est d'admission.
 *
 * Ce que l'inventaire ne voit pas :
 * - une garde intacte mais jamais jouée : un `try/catch` qui avale son refus, un `if(FALSE)` autour du bloc ;
 * - une levée avant la première garde qui servirait une vue au lieu de refuser ;
 * - une levée entre la première et la troisième garde, qui répond à une requête portant un cookie, même forgé ou
 *   mort, avant qu'on sache s'il ouvre une session : le refus de dépôt (`FailAction`, rendu en 200 avec son message)
 *   en est une ;
 * - une page admise qui servirait davantage qu'aujourd'hui : la raison de son entrée se relit à chaque changement.
 *
 * Lancement : dev/test package=main file=SandboxAnonymousSentinel
 */
class SandboxAnonymousSentinelTest extends \dev\SentinelTest {

	const GUARD_FILE = 'main/main/lib/Page.l.php';
	const GUARD_METHOD = 'common';

	/** Les gardes et ce qui les précède, jeton après jeton, sans les espaces. */
	const CLI_FORM = 'if(\Route::getRequestedWith()===\'cli\'){return;}';
	const GUARD_COOKIE_FORM = 'if(self::acceptAnonymous(\Page::getRequest(),\Page::getName(),$data->__page[\'type\'])===FALSEandself::hasSessionCookie($_COOKIE)===FALSE){throwself::refuseAnonymous($data,\Route::getRequestedWith());}';
	const GUARD_FORM = 'if(self::acceptAnonymous(\Page::getRequest(),\Page::getName(),$data->__page[\'type\'])===FALSE){throwself::refuseAnonymous($data,\Route::getRequestedWith());}';
	const LOGGED_FORM = '$data->isLogged=\user\ConnectionLib::isLogged();';
	const API_FORM = 'self::isWithoutApiSession(\Page::getRequest(),\Page::getName())){'.self::GUARD_FORM;
	const GUARD_LOGGED_FORM = 'if($data->isLogged===FALSEandself::acceptAnonymous(\Page::getRequest(),\Page::getName(),$data->__page[\'type\'])===FALSE){throwself::refuseAnonymous($data,\Route::getRequestedWith());}';

	public function testConstructorIsHeldByDemoUpload(): void {

		$this->assertTrue(method_exists(DemoUploadSentinelTest::class, 'testCommonOpensTheOnlyConstructor'), 'DemoUploadSentinel ne vérifie plus que \main\PageLib::common() est le premier geste du seul constructeur de page, dont dépend la garde des visiteurs du bac à sable : remettre cette vérification ici avant de la retirer de là-bas');

	}

	public function testGuardsHoldEveryPath(): void {

		$defects = self::getDefects(file_get_contents(\dev\SentinelLib::getRoot().'/'.self::GUARD_FILE));

		$this->assertEquals([], $defects, 'la garde des visiteurs de \main\PageLib::'.self::GUARD_METHOD.'() ne couvre plus chaque chemin, donc le bac à sable sert peut-être une page sans session : remettre la garde à sa place et dans sa forme, ou, si le changement est voulu, relire ce qu\'il laisse passer puis corriger les formes de ce test : '.implode(' · ', $defects));

	}

	public function testApiRuleRead(): void {

		$this->assertEquals(TRUE, self::readsApiRule(file_get_contents(\dev\SentinelLib::getRoot().'/'.self::GUARD_FILE)), 'la branche sans session de \\main\\PageLib::'.self::GUARD_METHOD.'() ne lit plus PageLib::isWithoutApiSession(), donc chaque appel de l\'API du bac à sable ouvre une session : remettre `self::isWithoutApiSession(\\Page::getRequest(), \\Page::getName())` en dernière condition de la branche, juste avant la garde des visiteurs');

	}

	public function testServedPagesExist(): void {

		$wrong = [];

		foreach(MainSetting::ANONYMOUS_SERVED + MainSetting::ANONYMOUS_SERVED_CLOSED + MainSetting::ANONYMOUS_SERVED_MOBILE as $served => $reason) {

			if(is_string($reason) === FALSE or $reason === '') {
				$wrong[] = $served.' (sans raison)';
				continue;
			}

			if(substr_count($served, ':') === 0) {
				$wrong[] = $served.' (sans nom de page)';
				continue;
			}

			[$request, $name] = explode(':', $served, 2);

			$path = \Package::getFileFromUri($request, 'page');

			if($path === NULL or self::declares(file_get_contents($path), $name) === FALSE) {
				$wrong[] = $served;
			} else if(self::isMisplaced($served, substr($path, strlen(\dev\SentinelLib::getRoot()) + 1))) {
				$wrong[] = $served.' (page d\'un chemin '.(array_key_exists($served, MainSetting::ANONYMOUS_SERVED_CLOSED) ? 'publié dans ANONYMOUS_SERVED_CLOSED' : 'privé hors de ANONYMOUS_SERVED_CLOSED').')';
			}

		}

		$this->assertEquals([], $wrong, 'MainSetting::ANONYMOUS_SERVED, ANONYMOUS_SERVED_CLOSED ou ANONYMOUS_SERVED_MOBILE admet une page qui n\'existe pas sous ce nom, ou sans dire pourquoi : la clé est `<request>:<name>` de la page résolue, et le nom d\'une route de main/route.c.php est sa clé (`selling/market:/caisse/coquille`), corriger la clé ou retirer l\'entrée : '.implode(', ', $wrong));

	}

	/**
	 * Une page d'un chemin privé s'inscrit dans `ANONYMOUS_SERVED_CLOSED`, que l'export vide, une page publiée hors
	 * d'elle : sinon la copie publique nomme une page qu'elle n'a pas, ou perd une page qu'elle sert.
	 */
	private static function isMisplaced(string $served, string $file, array $closed = MainSetting::ANONYMOUS_SERVED_CLOSED): bool {
		return (array_key_exists($served, $closed) !== MainSetting::isExportPrivate($file));
	}

	public function testDetectors(): void {

		$cli = 'if(\Route::getRequestedWith() === \'cli\') { return; }';
		$cookie = 'if(self::acceptAnonymous(\Page::getRequest(), \Page::getName(), $data->__page[\'type\']) === FALSE and self::hasSessionCookie($_COOKIE) === FALSE) { throw self::refuseAnonymous($data, \Route::getRequestedWith()); }';
		$guard = 'if(self::acceptAnonymous(\Page::getRequest(), \Page::getName(), $data->__page[\'type\']) === FALSE) { throw self::refuseAnonymous($data, \Route::getRequestedWith()); }';
		$logged = '$data->isLogged = \user\ConnectionLib::isLogged(); if($data->isLogged === FALSE and self::acceptAnonymous(\Page::getRequest(), \Page::getName(), $data->__page[\'type\']) === FALSE) { throw self::refuseAnonymous($data, \Route::getRequestedWith()); }';
		$branch = 'if($public) { '.$guard.' $data->isLogged = FALSE; return; }';

		$defects = fn(string $body) => self::getDefects('<?php class PageLib { public static function other() { return; } public static function common($data) { $data->tos = NULL; '.$body.' } }');

		$this->assertEquals([], $defects($cli.' '.$cookie.' $a = 1; '.$branch.' '.$logged), 'les trois gardes à leur place, pas les retours d\'une autre méthode');
		$this->assertEquals(1, count($defects($cli.' $a = 1; '.$cookie.' '.$branch.' '.$logged)), 'la première garde éloignée du retour de la ligne de commande');
		$this->assertEquals(1, count($defects($cli.' '.$branch.' '.$logged)), 'la première garde retirée');
		$this->assertEquals(1, count($defects($cli.' '.str_replace('refuseAnonymous', 'refuseOther', $cookie).' '.$branch.' '.$logged)), 'la première garde qui refuse autrement');
		$this->assertEquals(1, count($defects($cli.' '.$cookie.' if($public) { $data->isLogged = FALSE; return; } '.$logged)), 'la garde de la branche anonyme retirée');
		$this->assertEquals(1, count($defects($cli.' '.$cookie.' if($public) { $data->isLogged = FALSE; '.$guard.' return; } '.$logged)), 'la garde de la branche anonyme après un autre geste');
		$this->assertEquals(1, count($defects($cli.' '.$cookie.' '.$branch.' if($other) { return; } '.$logged)), 'un retour de plus');
		$this->assertEquals(1, count($defects($cli.' '.$cookie.' '.$branch.' '.$logged.' return;')), 'un retour nu');
		$this->assertEquals(1, count($defects($cli.' '.$cookie.' '.$branch.' '.$logged.' exit;')), 'un arrêt');
		$this->assertEquals(1, count($defects($cli.' '.$cookie.' '.$branch.' $data->isLogged = \user\ConnectionLib::isLogged();')), 'la troisième garde retirée');
		$this->assertEquals(1, count($defects($cli.' '.$cookie.' '.$branch.' $data->isLogged = \user\ConnectionLib::isLogged(); $b = 1; if($data->isLogged === FALSE and self::acceptAnonymous(\Page::getRequest(), \Page::getName(), $data->__page[\'type\']) === FALSE) { throw self::refuseAnonymous($data, \Route::getRequestedWith()); }')), 'la troisième garde éloignée de la lecture de isLogged');
		$this->assertEquals(2, count($defects(str_replace('\'cli\'', '\'http\'', $cli).' '.$cookie.' '.$branch.' '.$logged)), 'un retour de la ligne de commande changé, qui éloigne aussi la première garde');

		$api = 'if($public or self::isWithoutApiSession(\Page::getRequest(), \Page::getName())) { // Sans session
 '.$guard.' return; }';

		$this->assertEquals(TRUE, self::readsApiRule('<?php class PageLib { public static function common($data) { '.$api.' } }'), 'la règle lue, un commentaire entre la condition et la garde');
		$this->assertEquals(FALSE, self::readsApiRule('<?php class PageLib { public static function common($data) { '.str_replace(' or self::isWithoutApiSession(\Page::getRequest(), \Page::getName())', '', $api).' } }'), 'la règle retirée');
		$this->assertEquals(FALSE, self::readsApiRule('<?php class PageLib { public static function common($data) { '.str_replace('\Page::getName()', 'LIME_PAGE_REQUESTED', $api).' } }'), 'la règle lue sur l\'adresse');
		$this->assertEquals(FALSE, self::readsApiRule('<?php class PageLib { public static function other() { '.$api.' } public static function common($data) { return; } }'), 'la règle lue hors de common()');

		$this->assertEquals(TRUE, self::declares('<?php new Page()->post(\'doLogIn\', function($data) {});', 'doLogIn'), 'une page postée');
		$this->assertEquals(TRUE, self::declares('<?php new Page()->match([\'GET\', \'POST\'], \'index\', function($data) {});', 'index'), 'une page à plusieurs méthodes');
		$this->assertEquals(TRUE, self::declares('<?php new Page()->get(\'/caisse/coquille\', function($data) {});', '/caisse/coquille'), 'une route');
		$this->assertEquals(FALSE, self::declares('<?php new Page()->get(\'/caisse/coquille\', function($data) {});', 'caisse/coquille'), 'une route sous un autre nom');
		$this->assertEquals(FALSE, self::declares('<?php $a = \'doLogIn\';', 'doLogIn'), 'le nom hors d\'une déclaration de page');

		// La liste est passée : la copie publique vide celle de MainSetting
		$closed = ['sandbox/origin:doLogIn' => 'une raison'];

		$this->assertEquals(FALSE, self::isMisplaced('sandbox/origin:doLogIn', 'base/sandbox/page/origin.p.php', $closed), 'une page privée dans la liste vidée');
		$this->assertEquals(TRUE, self::isMisplaced('api/index:index', 'base/sandbox/page/origin.p.php', $closed), 'une page privée hors de la liste vidée');
		$this->assertEquals(TRUE, self::isMisplaced('sandbox/origin:doLogIn', 'main/api/page/index.p.php', $closed), 'une page publiée dans la liste vidée');
		$this->assertEquals(FALSE, self::isMisplaced('api/index:index', 'main/api/page/index.p.php', $closed), 'une page publiée hors de la liste vidée');

	}

	/**
	 * La branche sans session de `common()` du code donné lit-elle `isWithoutApiSession()` sur la page résolue, en
	 * dernière condition, juste avant la garde ?
	 */
	private static function readsApiRule(string $code): bool {

		$body = self::getMethodTokens(\dev\SentinelLib::getTokens($code), self::GUARD_METHOD);

		return ($body !== NULL and str_contains(self::getText($body, 0, count($body) - 1), self::API_FORM));

	}

	/**
	 * Ce qui manque à la garde dans `common()` du code donné, une phrase par défaut.
	 * @return array<string>
	 */
	private static function getDefects(string $code): array {

		$tokens = \dev\SentinelLib::getTokens($code);
		$body = self::getMethodTokens($tokens, self::GUARD_METHOD);

		if($body === NULL) {
			return ['méthode '.self::GUARD_METHOD.'() introuvable'];
		}

		$text = self::getText($body, 0, count($body) - 1);
		$defects = [];

		if(str_contains($text, self::CLI_FORM.self::GUARD_COOKIE_FORM) === FALSE) {
			$defects[] = 'la garde sans cookie ne suit plus le retour de la ligne de commande, ou a changé de forme';
		}

		if(str_contains($text, self::LOGGED_FORM.self::GUARD_LOGGED_FORM) === FALSE) {
			$defects[] = 'la garde d\'un cookie mort ne suit plus la lecture de isLogged, ou a changé de forme';
		}

		// Chaque retour ou arrêt, hors celui de la ligne de commande, dans un bloc qui commence par la garde
		$opens = [];

		foreach($body as $position => [$type, $tokenText, $line]) {

			if($type === '{' or $type === T_CURLY_OPEN or $type === T_DOLLAR_OPEN_CURLY_BRACES) {
				$opens[] = $position;
			} else if($type === '}') {
				array_pop($opens);
			} else if($type === T_RETURN or $type === T_EXIT) {

				$open = end($opens);
				$before = self::getText($body, 0, $position - 1);
				$block = self::getText($body, $open + 1, count($body) - 1);

				$isCli = (str_ends_with($before.'return;}', self::CLI_FORM) and str_starts_with(self::getText($body, $position, count($body) - 1), 'return;}'));

				if($isCli === FALSE and str_starts_with($block, self::GUARD_FORM) === FALSE) {
					$defects[] = $tokenText.' ligne '.$line.' hors d\'un bloc qui commence par la garde';
				}

			}

		}

		return $defects;

	}

	/**
	 * Les jetons du corps de la méthode `$method`, accolades comprises, NULL si elle manque.
	 */
	private static function getMethodTokens(array $tokens, string $method): ?array {

		foreach($tokens as $position => [$type, $text]) {

			if($type !== T_STRING or $text !== $method or ($tokens[$position - 1][0] ?? NULL) !== T_FUNCTION) {
				continue;
			}

			$open = $position;

			while(isset($tokens[$open]) and $tokens[$open][0] !== '{') {
				$open++;
			}

			$close = \dev\SentinelLib::getClosing($tokens, $open);

			return array_values(array_slice($tokens, $open, $close - $open + 1));

		}

		return NULL;

	}

	/** Le code déclare-t-il une page de ce nom : `->get('<nom>'`, `->post(`…, `->match([…], '<nom>'`. */
	private static function declares(string $code, string $name): bool {

		$tokens = \dev\SentinelLib::getTokens($code);
		$text = self::getText($tokens, 0, count($tokens) - 1);

		return preg_match('/->[a-zA-Z]+\((\[[^\]]*\],)?'.preg_quote(var_export($name, TRUE), '/').',/', $text) === 1;

	}

	private static function getText(array $tokens, int $start, int $end): string {
		return implode('', array_column(array_slice($tokens, $start, max(0, $end - $start + 1)), 1));
	}

}
?>
