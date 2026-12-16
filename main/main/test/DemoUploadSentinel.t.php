<?php
namespace main;

/**
 * Sur la démo, aucun envoi de fichier n'atteint le code qui le lit sans passer par la garde de `PageLib::common()`.
 *
 * La garde est posée une fois, dans ce que toute page traverse, plutôt que sur chaque page qui lit un envoi. Elle
 * ne tient que si quatre choses restent vraies, qu'aucune ne rappelle à celui qui les défera, en dev, où la garde
 * ne joue pas :
 * - un envoi ne se lit que dans une page ou dans un Lib, que seule une page appelle sur une requête ;
 * - `PageLib::common()` est le premier geste du seul constructeur de page du produit ;
 * - dans `PageLib::common()`, rien ne rend la main avant la garde, hors la ligne de commande, qui ne reçoit pas d'envoi ;
 * - la garde garde sa forme : sa condition, mot pour mot, suivie de son refus.
 *
 * Ce que l'inventaire ne voit pas :
 * - un envoi lu autrement que par `$_FILES` : le corps d'une requête (`php://input`), que lit l'API, qui ne traverse
 *   pas les constructeurs de page et que son hôte ferme sur la démo ;
 * - un Lib qui lirait `$_FILES` et serait appelé avant la garde, par un observateur de `PageLib::acceptPage()` ou au
 *   chargement d'un fichier, et un `$_FILES` lu au premier niveau d'une page, hors de ses fonctions ;
 * - une levée avant la garde qui servirait une vue au lieu de refuser, et la classe `Page` sous un autre nom ;
 * - la garde intacte mais jamais jouée : enfermée dans un `if(FALSE)`, dans une closure que rien n'appelle, ou dans
 *   un `try/catch` qui avale son refus ;
 * - le fichier lui-même, que PHP reçoit et écrit sur le disque avant le refus : sa taille se borne au serveur web.
 * `vendor` n'est pas lu.
 *
 * Lancement : dev/test package=main file=DemoUploadSentinel
 */
class DemoUploadSentinelTest extends \dev\SentinelTest {

	/** Ce qui lit `$_FILES` hors d'une page et d'un Lib, et pourquoi la garde ne lui manque pas. */
	const READERS = [
		'framework/core/Page.php:$_FILES' => 'le corps signé d\'une route distante, que le serveur s\'adresse à lui-même : la garde l\'admet aussi',
		'framework/core/Upload.php:$_FILES' => 'le lecteur des fichiers reçus, que seuls une page et un Lib appellent, donc après la garde de PageLib::common()',
	];

	/** Le fichier qui pose le constructeur de page du produit, et ce qu'il appelle en premier. */
	const CONSTRUCTOR = 'main/Lime.s.php';
	const COMMON = ['\main\PageLib', 'common'];

	/** Le fichier de la garde, sa méthode, et ce qu'elle appelle pour reconnaitre un envoi. */
	const GUARD = 'main/main/lib/Page.l.php';
	const GUARD_METHOD = 'common';
	const GUARD_CALL = 'hasUpload';

	/** La garde et le seul retour admis avant elle, jeton après jeton, sans les espaces. */
	const GUARD_FORM = 'if(OTF_DEMOandself::hasUpload($_FILES)and$data->__page[\'type\']!==\'remote\'){thrownew\FailAction(\'user\User::demo.write\');}';
	const RETURN_FORM = 'if(\Route::getRequestedWith()===\'cli\'){return;}';

	/** Les fichiers qui posent un constructeur de page, hors tests. */
	private array $constructors = [];

	public function init(): void {

		foreach(\dev\SentinelLib::getFiles('.php') as $file => $path) {

			if(str_ends_with($file, '.t.php') or str_contains($file, '/vendor/')) {
				continue;
			}

			$code = file_get_contents($path);

			if(str_contains($code, 'Page::construct')) {
				$this->constructors[] = $file;
			}

			if(str_contains($code, '$_FILES') === FALSE or str_ends_with($file, '.p.php') or str_ends_with($file, '.l.php')) {
				continue;
			}

			foreach(\dev\SentinelLib::getTokens($code) as [$type, $text, $line]) {

				if($type === T_VARIABLE and $text === '$_FILES') {
					$this->addFoundKey('reader', $file, '$_FILES', $line);
				}

			}

		}

	}

	public function testUploadIsReadBehindPageConstructors(): void {

		$this->assertDeclared('reader', self::READERS, 'lecture de $_FILES hors d\'une page (.p.php) et d\'un Lib (.l.php), donc peut-être avant la garde de \main\PageLib::common(), qui refuse tout envoi sur la démo : la déplacer dans une page ou un Lib, ou la déclarer avec ce qui la ferme sur la démo');

	}

	public function testCommonOpensTheOnlyConstructor(): void {

		$this->assertEquals([self::CONSTRUCTOR], $this->constructors, 'constructeur de page posé hors de '.self::CONSTRUCTOR.', qui peut passer avant \main\PageLib::common() et sa garde d\'envoi : le poser dans la fonction de '.self::CONSTRUCTOR.', après common() : '.implode(' · ', $this->constructors));

		$first = self::getFirstCalls(\dev\SentinelLib::getTokens(file_get_contents(\dev\SentinelLib::getRoot().'/'.self::CONSTRUCTOR)));

		$this->assertEquals([self::COMMON], $first, self::CONSTRUCTOR.' ne pose plus un seul constructeur de page qui commence par \main\PageLib::common() : ce qui passe avant lui passe avant la garde d\'envoi de la démo, le remettre en premier');

	}

	public function testNothingReturnsBeforeGuard(): void {

		$forms = self::getExitsBefore(\dev\SentinelLib::getTokens(file_get_contents(\dev\SentinelLib::getRoot().'/'.self::GUARD)), self::GUARD_METHOD, self::GUARD_CALL);

		$this->assertTrue($forms !== NULL, '\main\PageLib::'.self::GUARD_METHOD.'() n\'appelle plus '.self::GUARD_CALL.'() dans la condition d\'un if : la garde d\'envoi de la démo a disparu, la remettre, ou corriger GUARD_METHOD et GUARD_CALL si elle a été renommée');

		$guard = array_pop($forms);

		$this->assertEquals(self::GUARD_FORM, $guard, 'la garde d\'envoi de \main\PageLib::'.self::GUARD_METHOD.'() n\'a plus sa forme, donc refuse peut-être moins sur la démo : si le changement est voulu, relire ce qu\'il laisse passer puis corriger GUARD_FORM dans ce test');

		$this->assertEquals([self::RETURN_FORM], $forms, '\main\PageLib::'.self::GUARD_METHOD.'() rend la main ou s\'arrête avant sa garde d\'envoi pour autre chose que la ligne de commande : une page servie sans la garde reçoit des fichiers sur la démo, remonter la garde avant cette sortie : '.implode(' · ', $forms));

	}

	public function testDetectors(): void {

		$exits = fn(string $body) => self::getExitsBefore(\dev\SentinelLib::getTokens('<?php class DemoLib { public static function other() { return; } public static function common($data) { '.$body.' } }'), 'common', 'hasUpload');

		$cli = 'if(\Route::getRequestedWith() === \'cli\') { return; }';
		$guard = 'if(OTF_DEMO and self::hasUpload($_FILES) and $data->__page[\'type\'] !== \'remote\') { throw new \FailAction(\'user\User::demo.write\'); }';

		$this->assertEquals([self::RETURN_FORM, self::GUARD_FORM], $exits($cli.' '.$guard.' return;'), 'le retour de la ligne de commande et la garde, pas les retours d\'après ni d\'une autre méthode');
		$this->assertEquals(3, count($exits($cli.' if($data->isPublic) { return; } '.$guard)), 'un retour de plus avant la garde');
		$this->assertTrue($exits('if(\Route::getRequestedWith() === \'cli\' or $data->isPublic) { return; } '.$guard)[0] !== self::RETURN_FORM, 'un retour élargi');
		$this->assertEquals('return;', $exits('if($a === \'cli\') { $b = 1; } return; '.$guard)[0], 'un retour nu, hors de toute condition');
		$this->assertEquals('exit;', $exits('exit; '.$guard)[0], 'un arrêt');
		$this->assertTrue(last($exits($cli.' if(OTF_DEMO and FALSE and self::hasUpload($_FILES)) { throw new \Exception(); }')) !== self::GUARD_FORM, 'une garde neutralisée');
		$this->assertTrue(last($exits($cli.' if(OTF_DEMO and self::hasUpload($_FILES) and $data->__page[\'type\'] !== \'remote\') { }')) !== self::GUARD_FORM, 'une garde qui ne refuse plus');
		$this->assertEquals(NULL, $exits($cli.' self::hasUpload($_FILES);'), 'un appel hors de toute condition');
		$this->assertEquals(NULL, $exits($cli), 'une garde disparue');

		$first = fn(string $code) => self::getFirstCalls(\dev\SentinelLib::getTokens('<?php '.$code));

		$this->assertEquals([['\main\PageLib', 'common']], $first('Page::construct(function($data) { \main\PageLib::common($data); other(); });'), 'common() en premier');
		$this->assertTrue($first('Page::construct(function($data) { other(); \main\PageLib::common($data); });') !== [self::COMMON], 'un geste avant common()');
		$this->assertEquals(2, count($first('Page::construct(function($data) { \main\PageLib::common($data); }); Page::construct(fn($data) => 1, 10);')), 'un second constructeur');

	}

	/**
	 * Pour chaque `Page::construct(`, les deux jetons qui nomment le premier appel de sa fonction : la classe et la
	 * méthode d'un appel statique.
	 * @return array<array{string, string}>
	 */
	private static function getFirstCalls(array $tokens): array {

		$calls = [];

		foreach($tokens as $position => [$type, $text]) {

			if(
				$type !== T_STRING or $text !== 'construct' or
				($tokens[$position - 1][0] ?? NULL) !== T_DOUBLE_COLON or
				in_array($tokens[$position - 2][1] ?? NULL, ['Page', '\Page'], TRUE) === FALSE
			) {
				continue;
			}

			$closing = \dev\SentinelLib::getClosing($tokens, $position + 1);
			$call = ['', ''];

			for($i = $position + 2; $i < $closing; $i++) {

				if($tokens[$i][0] === '{') {
					$call = [$tokens[$i + 1][1] ?? '', $tokens[$i + 3][1] ?? ''];
					break;
				}

			}

			$calls[] = $call;

		}

		return $calls;

	}

	/**
	 * Dans `$method`, la forme de chaque sortie (`return`, `exit`) placée avant la garde, puis celle de la garde,
	 * dernière de la liste : le `if` entier qui les porte, jetons collés, ou l'instruction seule hors de tout `if`.
	 * La garde est le premier `if` dont la condition appelle `$call`. NULL si la méthode n'en a pas.
	 * @return ?array<string>
	 */
	private static function getExitsBefore(array $tokens, string $method, string $call): ?array {

		foreach($tokens as $position => [$type, $text]) {

			if($type !== T_STRING or $text !== $method or ($tokens[$position - 1][0] ?? NULL) !== T_FUNCTION) {
				continue;
			}

			$open = $position;

			while(isset($tokens[$open]) and $tokens[$open][0] !== '{') {
				$open++;
			}

			$close = \dev\SentinelLib::getClosing($tokens, $open);

			// Chaque `if` de la méthode : où finit sa condition, où finit son bloc
			$conditions = [];

			for($i = $open; $i < $close; $i++) {

				if($tokens[$i][0] === T_IF) {

					$conditionEnd = \dev\SentinelLib::getClosing($tokens, $i + 1);
					$blockEnd = (($tokens[$conditionEnd + 1][0] ?? NULL) === '{') ? \dev\SentinelLib::getClosing($tokens, $conditionEnd + 1) : $conditionEnd;

					$conditions[] = [$i, $conditionEnd, $blockEnd];

				}

			}

			$forms = [];

			for($i = $open; $i < $close; $i++) {

				[$type, $text] = $tokens[$i];

				if($type === T_RETURN or $type === T_EXIT) {

					$form = $text.';';

					foreach($conditions as [$start, $conditionEnd, $blockEnd]) {
						if($i > $conditionEnd and $i < $blockEnd) {
							$form = self::getText($tokens, $start, $blockEnd);
						}
					}

					$forms[] = $form;

				}

				if($type === T_STRING and $text === $call and ($tokens[$i - 1][0] ?? NULL) === T_DOUBLE_COLON) {

					foreach($conditions as [$start, $conditionEnd, $blockEnd]) {

						if($i > $start and $i < $conditionEnd) {

							$forms[] = self::getText($tokens, $start, $blockEnd);

							return $forms;

						}

					}

					return NULL;

				}

			}

			return NULL;

		}

		return NULL;

	}

	private static function getText(array $tokens, int $start, int $end): string {
		return implode('', array_column(array_slice($tokens, $start, $end - $start + 1), 1));
	}

}
?>
