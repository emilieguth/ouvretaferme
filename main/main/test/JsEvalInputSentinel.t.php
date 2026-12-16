<?php
namespace main;

/**
 * Une valeur lue dans la requête ne se colle pas, sans conversion, dans le script qu'une réponse fait
 * exécuter au navigateur.
 *
 * `->js()->eval($code)` (`framework/core/Instruction.php`) envoie `$code` au navigateur, qui le passe à
 * `eval()` (`evalScope()`, `framework/util/static/js/lime.js`, appelé par le cas `eval` de
 * `framework/util/static/js/ajax.js`). `POST('index')` rend une chaîne (`POST()`,
 * `framework/core/Function.php`) : posée sur `$data`, puis concaténée dans `'Cashflow.f('.$data->index.')'`,
 * elle fait exécuter `1);alert(document.cookie);//` à qui la poste. La valeur se lit sous une conversion qui
 * ne laisse passer qu'un nombre, un booléen ou une valeur d'une liste fermée (`POST('index', 'int')`), ou
 * elle passe dans le script par `json_encode()`.
 *
 * **De quoi c'est l'inventaire.** Dans chaque page (`.p.php`) et la vue du même nom (`.v.php` sous `view/`
 * à la place de `page/`), les opérandes de concaténation de l'argument d'un `->eval(` qui sont :
 * - une propriété `$data->x` que la page affecte depuis `GET()`, `POST()`, `INPUT()` ou `REQUEST()` sans
 *   conversion sûre ;
 * - une variable locale du fichier affectée de la même façon, ou recopiée d'une telle propriété
 *   (`$index = $data->index`).
 * Une conversion est sûre quand le deuxième argument n'est pas une chaîne parmi UNSAFE_CASTS : `int`,
 * `float`, `bool`, une liste fermée, une closure (`Filter::check()`), une classe d'élément. Un opérande est
 * concaténé quand un `.` le touche ou qu'il est interpolé dans une chaîne entre guillemets doubles, hors
 * d'un appel de fonction (`json_encode()`, `intval()`) et sans transtypage devant lui.
 *
 * Ce que la lecture ne voit pas, et qui reste à la charge de la relecture : un script assemblé dans une
 * variable avant `eval()`, une valeur qui passe par une méthode, un Lib ou un élément avant d'arriver à la
 * vue, une propriété affectée dans une autre page que celle de la vue, une lecture suivie d'autre chose
 * qu'un `;` ou un `??`, la même propriété lue sûre dans une action et non sûre dans une autre (comptée
 * dans les deux), un opérande pris dans une opération arithmétique, et `Module::POST()`, qui contrôle la
 * valeur par le type de la propriété. Une valeur collée dans un sélecteur ou du HTML relève d'une autre
 * règle.
 *
 * Lancement : dev/test package=main file=JsEvalInputSentinel
 */
class JsEvalInputSentinelTest extends \dev\SentinelTest {

	const RULE = 'jsEvalInput';

	const READERS = ['GET', 'POST', 'INPUT', 'REQUEST'];

	/**
	 * Les conversions de `var_filter()` qui rendent la valeur postée telle quelle ou presque.
	 */
	const UNSAFE_CASTS = ['string', 'binary', 'array', 'json', 'string[]'];

	/**
	 * Opérandes relevés par fichier, chacun avec sa raison. Une ligne de plus échoue en nommant ses
	 * lignes, une de moins demande de baisser.
	 */
	const JS_EVAL_INPUTS = [
		// `$data->index = POST('index')` dans l'action `addAllocate` de cashflow.p.php, collé dans
		// `Cashflow.updateNewOperationLine()`. Exploitable par la personne connectée seule : le POST
		// forgé d'un autre site part sans cookie (`SameSite=Lax`) ou se refuse sur son origine
		// (`SessionLib::checkOrigin()`). À lire en `'int'`, comme l'action `assetField` d'operation.p.php.
		'accounting/bank/view/cashflow.v.php' => 1,
		// `$data->index = POST('index')` dans l'action `addOperation` d'operation.p.php, collé dans
		// `Operation.preFillNewOperation()` et `OperationAmount.fillRemainder()`. Même exposition, même
		// correction.
		'accounting/journal/view/operation.v.php' => 2,
	];

	public function init() {

		$files = \dev\SentinelLib::getFiles('.php');

		foreach($files as $file => $path) {

			if(str_ends_with($file, '.p.php') === FALSE) {
				continue;
			}

			$pageTokens = \dev\SentinelLib::getTokens(file_get_contents($path));
			$props = self::getTaintedProperties($pageTokens);

			$this->addFound(self::RULE, $file, self::findConcatenated($pageTokens, $props));

			$view = self::getViewFile($file);

			if(isset($files[$view])) {
				$this->addFound(self::RULE, $view, self::findConcatenated(\dev\SentinelLib::getTokens(file_get_contents($files[$view])), $props));
			}

		}

		// Une vue sans page du même nom garde ses variables locales.
		foreach($files as $file => $path) {

			if(str_ends_with($file, '.v.php') and isset($files[self::getPageFile($file)]) === FALSE) {
				$this->addFound(self::RULE, $file, self::findConcatenated(\dev\SentinelLib::getTokens(file_get_contents($path)), []));
			}

		}

	}

	private static function getViewFile(string $page): string {
		return preg_replace('#/page/(.*)\.p\.php$#', '/view/$1.v.php', $page);
	}

	private static function getPageFile(string $view): string {
		return preg_replace('#/view/(.*)\.v\.php$#', '/page/$1.p.php', $view);
	}

	/**
	 * Les propriétés de `$data` qu'un fichier affecte depuis la requête sans conversion sûre.
	 *
	 * @return string[]
	 */
	private static function getTaintedProperties(array $tokens): array {

		$properties = [];

		foreach($tokens as $i => [$type, $text]) {

			if(
				$type === T_VARIABLE and $text === '$data' and
				($tokens[$i + 1][0] ?? NULL) === T_OBJECT_OPERATOR and
				($tokens[$i + 2][0] ?? NULL) === T_STRING and
				($tokens[$i + 3][0] ?? NULL) === '=' and
				self::isUnsafeRead($tokens, $i + 4)
			) {
				$properties[] = $tokens[$i + 2][1];
			}

		}

		return array_values(array_unique($properties));

	}

	/**
	 * Les variables locales d'un fichier affectées depuis la requête sans conversion sûre, ou recopiées
	 * d'une propriété de `$properties`.
	 *
	 * @param string[] $properties
	 * @return string[]
	 */
	private static function getTaintedVariables(array $tokens, array $properties): array {

		$variables = [];

		foreach($tokens as $i => [$type, $text]) {

			if($type !== T_VARIABLE or $text === '$data' or $text === '$this' or ($tokens[$i + 1][0] ?? NULL) !== '=') {
				continue;
			}

			if(self::isUnsafeRead($tokens, $i + 2)) {
				$variables[] = $text;
			} else if(
				($tokens[$i + 2][1] ?? NULL) === '$data' and
				($tokens[$i + 3][0] ?? NULL) === T_OBJECT_OPERATOR and
				in_array($tokens[$i + 4][1] ?? NULL, $properties, TRUE) and
				($tokens[$i + 5][0] ?? NULL) === ';'
			) {
				$variables[] = $text;
			}

		}

		return array_values(array_unique($variables));

	}

	/**
	 * Un appel de lecteur de la requête en `$position`, sans conversion sûre, qui forme toute la valeur
	 * affectée ou son terme de gauche devant `??`.
	 */
	private static function isUnsafeRead(array $tokens, int $position): bool {

		$token = $tokens[$position] ?? NULL;

		if(
			$token === NULL or
			in_array($token[0], [T_STRING, T_NAME_FULLY_QUALIFIED], TRUE) === FALSE or
			in_array(strtoupper(ltrim($token[1], '\\')), self::READERS, TRUE) === FALSE or
			($tokens[$position + 1][0] ?? NULL) !== '('
		) {
			return FALSE;
		}

		$close = \dev\SentinelLib::getClosing($tokens, $position + 1);

		if(in_array($tokens[$close + 1][0] ?? NULL, [';', T_COALESCE], TRUE) === FALSE) {
			return FALSE;
		}

		// Le deuxième argument, borné par la virgule de premier niveau qui le précède et celle qui le suit.
		$cast = [];
		$argument = 0;
		$depth = 0;

		for($i = $position + 2; $i < $close; $i++) {

			$type = $tokens[$i][0];

			if(in_array($type, ['(', '[', '{'], TRUE)) {
				$depth++;
			} else if(in_array($type, [')', ']', '}'], TRUE)) {
				$depth--;
			}

			if($depth === 0 and $type === ',') {
				$argument++;
				continue;
			}

			if($argument === 1) {
				$cast[] = $tokens[$i];
			}

		}

		if($cast === []) {
			return TRUE;
		}

		return (
			count($cast) === 1 and
			$cast[0][0] === T_CONSTANT_ENCAPSED_STRING and
			in_array(ltrim(substr($cast[0][1], 1, -1), '?'), self::UNSAFE_CASTS, TRUE)
		);

	}

	/**
	 * Les lignes des opérandes concaténés dans l'argument d'un `->eval(` qui portent une valeur de la
	 * requête : une propriété de `$properties`, ou une variable locale de même forme.
	 *
	 * @param string[] $properties
	 * @return int[]
	 */
	private static function findConcatenated(array $tokens, array $properties): array {

		if(self::hasEval($tokens) === FALSE) {
			return [];
		}

		$variables = self::getTaintedVariables($tokens, $properties);

		if($properties === [] and $variables === []) {
			return [];
		}

		$lines = [];
		$count = count($tokens);

		for($i = 0; $i < $count - 2; $i++) {

			if(
				$tokens[$i][0] !== T_OBJECT_OPERATOR or
				$tokens[$i + 1][0] !== T_STRING or
				strtolower($tokens[$i + 1][1]) !== 'eval' or
				$tokens[$i + 2][0] !== '('
			) {
				continue;
			}

			$close = \dev\SentinelLib::getClosing($tokens, $i + 2);

			// Une parenthèse d'appel rend son contenu opaque : `json_encode()` ou `intval()` le
			// convertissent, et ce qu'ils rendent n'est plus la valeur postée.
			$calls = [];
			$quoted = FALSE;

			for($j = $i + 3; $j < $close; $j++) {

				$type = $tokens[$j][0];

				if($type === '(') {
					$calls[] = in_array($tokens[$j - 1][0], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_VARIABLE, ')', ']'], TRUE);
					continue;
				} else if($type === ')') {
					array_pop($calls);
					continue;
				} else if($type === '"' or $type === T_START_HEREDOC or $type === T_END_HEREDOC) {
					$quoted = ($quoted === FALSE);
					continue;
				}

				if(in_array(TRUE, $calls, TRUE)) {
					continue;
				}

				$end = self::getOperandEnd($tokens, $j, $properties, $variables);

				if($end === NULL) {
					continue;
				}

				$before = $tokens[$j - 1][0];
				$after = $tokens[$end + 1][0] ?? NULL;

				if(
					in_array($before, [T_INT_CAST, T_DOUBLE_CAST, T_BOOL_CAST], TRUE) === FALSE and
					($quoted or $before === '.' or $after === '.')
				) {
					$lines[] = $tokens[$j][2];
				}

				$j = $end;

			}

			$i = $close;

		}

		return $lines;

	}

	private static function hasEval(array $tokens): bool {

		foreach($tokens as $i => [$type, $text]) {

			if($type === T_STRING and strtolower($text) === 'eval' and ($tokens[$i - 1][0] ?? NULL) === T_OBJECT_OPERATOR) {
				return TRUE;
			}

		}

		return FALSE;

	}

	/**
	 * La position du dernier jeton de l'opérande qui commence en `$position`, s'il porte une valeur de la
	 * requête telle quelle : ni indexé, ni appelé, ni suivi d'une autre propriété.
	 *
	 * @param string[] $properties
	 * @param string[] $variables
	 */
	private static function getOperandEnd(array $tokens, int $position, array $properties, array $variables): ?int {

		[$type, $text] = $tokens[$position];

		if($type !== T_VARIABLE) {
			return NULL;
		}

		if(
			$text === '$data' and
			($tokens[$position + 1][0] ?? NULL) === T_OBJECT_OPERATOR and
			in_array($tokens[$position + 2][1] ?? NULL, $properties, TRUE)
		) {
			$end = $position + 2;
		} else if(in_array($text, $variables, TRUE)) {
			$end = $position;
		} else {
			return NULL;
		}

		$next = $tokens[$end + 1][0] ?? NULL;

		if(in_array($next, ['[', '(', T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR], TRUE)) {
			return NULL;
		}

		return $end;

	}

	public function testDetector(): void {

		$page = \dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			$data->index = POST('index');
			$data->position = POST('position', 'int');
			$data->name = GET('name', '?string');
			$data->mode = POST('mode', ['a', 'b']);
			$data->week = INPUT('week', fn($value) => \Filter::check('week', $value));
			$data->label = REQUEST('label') ?? '';
			PHP);

		$this->assertEquals(['index', 'name', 'label'], self::getTaintedProperties($page), 'lecture sans conversion, en chaîne, ou devant ??, sans l\'entier, la liste fermée ni la closure');

		$view = \dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			new JsonView('a', function($data, AjaxTemplate $t) {
				$t->js()->eval('A.f('.$data->index.')');
				$t->js()->eval('A.f('.$data->position.')');
				$t->js()->eval('A.f('.json_encode($data->name).')');
				$t->js()->eval('A.f('.(int)$data->index.')');
				$t->js()->eval('A.f('.($data->index - 1).')');
				$t->js()->eval("A.f({$data->label})");
				$t->js()->eval('A.f('.$data->index['id'].')');
				$t->qs('#a')->setAttribute('data-x', 'A.f('.$data->index.')');
				$index = $data->index;
				$t->js()->eval('A.g('.$index.')');
				$raw = GET('raw');
				$t->js()
					->eval('A.h("'.$raw.'")');
				$safe = GET('safe', 'int');
				$t->js()->eval('A.h('.$safe.')');
			});
			PHP);

		$this->assertEquals([3, 8, 12, 15], self::findConcatenated($view, self::getTaintedProperties($page)), 'propriété, interpolation, recopie locale et lecture locale concaténées, sans la conversion, json_encode(), le transtypage, l\'arithmétique, l\'index ni un autre appel que eval');

	}

	public function testJsEvalInputs(): void {
		$this->assertRatchet(self::RULE, self::JS_EVAL_INPUTS, 'valeur de GET(), POST(), INPUT() ou REQUEST() lue sans conversion et concaténée dans ->eval() : la lire en \'int\', \'float\', \'bool\' ou en liste fermée, ou la passer par json_encode()');
	}

}
?>
