<?php
namespace main;

/**
 * Une valeur lue du DOM par `textContent`, `innerText`, `dataset` ou `getAttribute()` est du texte décodé : le PHP
 * a encodé le nom d'une série dans `data-name`, le navigateur rend `<img onerror=…>` en clair. Remise dans du HTML
 * (`innerHTML`, `outerHTML`, `insertAdjacentHTML()`) sans `encode()` (`framework/util/static/js/lime.js`), elle
 * s'exécute : deux XSS stockées relevées par audit le 2026-12-11 dans `production/series/static/js/place.js`.
 *
 * L'inventaire lit chaque `.js` suivi sous `static/js/`, fonction par fonction, la plus externe (une méthode de
 * classe, un rappel posé au premier niveau), chaînes, commentaires et expressions régulières masqués. Une variable
 * est marquée quand on lui affecte une expression qui porte une lecture du DOM ou une variable marquée, une méthode
 * du même fichier quand elle en rend une. Une occurrence marquée est relevée quand elle entre dans le HTML comme un
 * morceau : concaténée, posée dans un `${}`, ou argument d'un remplacement (`bed.replace('{series}', name)`). Elle
 * ne l'est pas quand ce qui la suit en fait autre chose qu'un texte : `encode()`, un appel qui la consomme (`attr()`,
 * `parseInt()`, `qs()`), une comparaison, une condition de ternaire, un index, `.length`.
 *
 * Un attribut posé seul dans le HTML, ou la chaîne d'un remplacement (`label.replace('{day}', day)`), n'est pas
 * relevé : c'est le gabarit d'un libellé que le serveur a écrit en HTML puis encodé dans l'attribut, et le décoder
 * rend ce HTML. Le relever donnait 91 occurrences le 2026-12-11, dont 61 de cette forme ; les 30 qui restent sont
 * déclarées dans `REINJECTIONS`.
 *
 * Ce qu'il ne voit pas : un attribut seul qui porterait une saisie et non un libellé, la valeur qui passe d'une
 * fonction à une autre par paramètre ou par propriété (`this.label`), une méthode d'un autre fichier, le code hors de
 * toute fonction, et le HTML posé par un composant du cadriciel (`Lime.Alert`, `itemHtml`). Il ne juge pas non plus
 * une valeur reçue en JSON, qui n'est pas décodée par le DOM.
 *
 * Lancement : dev/test package=main file=JsHtmlReinjectionSentinel
 */
class JsHtmlReinjectionSentinelTest extends \dev\SentinelTest {

	/**
	 * Relevé le 2026-12-11 et relu ligne à ligne : chaque occurrence déclarée joint au HTML un texte que l'utilisateur
	 * n'écrit pas, les trois failles de `place.js` étant corrigées le même jour. Elles restent déclarées tant
	 * qu'elles gardent cette forme, que la sentinelle ne sépare pas d'une saisie : la ligne qui les réécrit les sort
	 * en posant la valeur par `textContent` ou en l'encodant.
	 */
	const REINJECTIONS = [
		// Libellé que le serveur écrit en HTML dans l'attribut, joint à du HTML, à un nombre ou à un autre libellé
		'accounting/account/static/js/account.js' => 1,
		'accounting/company/static/js/onboarding.js' => 1,
		'accounting/journal/static/js/amount.js' => 2,
		'accounting/journal/static/js/operation.js' => 2,
		'base/block/static/js/block.js' => 1,
		'base/media/static/js/upload.js' => 3,
		'base/product/static/js/product.js' => 1,
		'commercialisation/amap/static/js/contract.js' => 1,
		'commercialisation/shop/static/js/start.js' => 1,
		'framework/editor/static/js/editor.js' => 1,
		'framework/util/static/js/form.js' => 2,
		'production/map/static/js/drawing.js' => 2,
		'production/map/static/js/onboarding.js' => 1,
		// Unité encodée par `UnitUi::getSingular()` avant d'être encodée dans l'attribut
		'commercialisation/shop/static/js/basket.js' => 1,
		'production/plant/static/js/forecast.js' => 3,
		// Identifiant ou valeur d'une liste fermée : rang d'une ligne, point de distribution, bout tiré, devise
		'accounting/company/static/js/accountingHelp.js' => 1,
		'accounting/proof/static/js/proof.js' => 1,
		'commercialisation/amap/static/js/duty.js' => 1,
		'production/sequence/static/js/flow.js' => 1,
	];

	/** Les appels qui rendent le texte qu'ils reçoivent, encore à encoder. */
	const PASS_THROUGH = ['replace', 'replaceAll', 'trim', 'trimStart', 'trimEnd', 'toLowerCase', 'toUpperCase', 'toLocaleLowerCase', 'toLocaleUpperCase', 'substring', 'substr', 'slice', 'concat', 'join', 'padStart', 'padEnd', 'String', 'at', 'charAt', 'normalize', 'repeat'];

	/** Ce qui, enchaîné à une valeur, en fait autre chose qu'un texte. */
	const SAFE_METHODS = ['encode', 'length', 'includes', 'startsWith', 'endsWith', 'indexOf', 'lastIndexOf', 'has', 'test', 'localeCompare'];

	/** Les mots qui précèdent une parenthèse sans l'appeler. */
	const KEYWORDS = ['return', 'typeof', 'case', 'in', 'of', 'else', 'await', 'yield', 'void', 'delete', 'new', 'throw', 'do'];

	const CONTROLS = ['if', 'for', 'while', 'switch', 'catch', 'with'];

	public function init(): void {

		foreach(\dev\SentinelLib::getFiles('.js') as $file => $path) {

			if(str_contains($file, '/static/js/') === FALSE or str_ends_with($file, '.min.js')) {
				continue;
			}

			$this->addFound('reinjection', $file, self::findReinjections(file_get_contents($path)));

		}

	}

	public function testReinjection(): void {
		$this->assertRatchet('reinjection', self::REINJECTIONS, 'valeur lue du DOM (textContent, innerText, dataset, getAttribute), donc décodée, remise dans du HTML : l\'encoder par .encode(), ou la poser par textContent');
	}

	public function testDetector(): void {

		$code = <<<'JS'
			class SeriesWitness {
				static drag(node) {
					const name = node.qs('.name');
					node.insertAdjacentHTML('beforeend', '<span class="name">'+ (name?.textContent ?? '').trim() +'</span>');
					node.insertAdjacentHTML('beforeend', '<span>'+ (name?.textContent ?? '').trim().encode() +'</span>');
				}
				static label() {
					return qs('#context').dataset.name ?? '';
				}
				static jump(box) {
					const etiquette = this.label();
					box.innerHTML = '<span>'+ etiquette +'</span>';
					box.title = etiquette;
				}
				static size(box) {
					const name = box.getAttribute('data-name');
					const bed = '{series} sur la planche'.replace('{series}', name);
					box.innerHTML = '<div>'+ bed +'</div>';
					box.innerHTML = '<div '+ 'title'.attr(name) +'>'+ SeriesWitness.encode(name) + parseInt(box.dataset.id) +'</div>';
					box.innerHTML += (box.dataset.on === '1' ? '<b>'+ labels[box.dataset.key] +'</b>' : '') + name.length;
					box.textContent = name;
					// box.innerHTML = name;
					box.innerHTML = '<i>'+ "name".replace(/'/g, '') +'</i>';
				}
				static list(box) {
					box.innerHTML = `<p>${box.dataset.title}</p>`;
					box.innerHTML = box.dataset.labelEmpty;
					box.innerHTML = (box.dataset.count > 1 ? box.dataset.labelPlural : box.dataset.labelSingular).replace('{value}', 2);
				}
			}
			JS;

		$this->assertEquals([4, 12, 18, 26], self::findReinjections($code), 'le texte du DOM remis dans le HTML, directement, par une variable, par une méthode qui le rend, par un remplacement et par un gabarit ; ni encodé, ni consommé, ni comparé, ni en commentaire, ni en chaîne, ni libellé posé seul');

	}

	/**
	 * @return int[] La ligne de chaque occurrence fautive
	 */
	public static function findReinjections(string $code): array {

		$masked = self::mask($code);
		$scopes = self::getScopes($masked);

		// Une méthode qui rend une valeur lue du DOM la transmet à ses appelants du même fichier
		$methods = [];

		do {

			$before = $methods;

			foreach($scopes as [$start, $end, $name]) {

				if($name === '') {
					continue;
				}

				$tainted = self::getTainted($masked, $start, $end, $methods);

				foreach(self::findAll('/(?<![\w$.])return\b/', $masked, $start, $end) as [$offset, $length]) {

					$from = $offset + $length;

					foreach(self::findUnsafe($masked, $from, self::getStatementEnd($masked, $from, $end, FALSE), $tainted, $methods) as $piece) {
						$methods[$name] = ($methods[$name] ?? FALSE) || $piece;
					}

				}

			}

		} while($methods !== $before);

		$lines = [];

		foreach($scopes as [$start, $end]) {

			$tainted = self::getTainted($masked, $start, $end, $methods);

			foreach(self::findAll('/\.(?:innerHTML|outerHTML)\s*\+?=(?!=)|\.insertAdjacentHTML\s*\(/', $masked, $start, $end) as [$offset, $length]) {

				$from = $offset + $length;
				$to = str_ends_with(rtrim(substr($masked, $offset, $length)), '(') ?
					self::getClosingParenthesis($masked, $from - 1) :
					self::getStatementEnd($masked, $from, $end, FALSE);

				foreach(self::findUnsafe($masked, $from, $to, $tainted, $methods) as $occurrence => $piece) {

					if($piece) {
						$lines[] = 1 + substr_count($masked, "\n", 0, $occurrence);
					}

				}

			}

		}

		$lines = array_values(array_unique($lines));
		sort($lines);

		return $lines;

	}

	/**
	 * Les variables d'une fonction qui portent une valeur lue du DOM, jusqu'à ce que plus rien ne change, chacune
	 * marquée TRUE dès qu'elle la porte jointe à autre chose (`'<b>'+ name`, `html +=`).
	 *
	 * @return array<string, bool>
	 */
	private static function getTainted(string $masked, int $start, int $end, array $methods): array {

		$assignments = [];

		foreach(self::findAll('/(?<![\w$.])([A-Za-z_$][\w$]*)\s*(\+?)=(?![=>])/', $masked, $start, $end) as [$offset, $length, $name, $add]) {
			$assignments[] = [$name, $offset + $length, $add === '+'];
		}

		$tainted = [];

		do {

			$before = $tainted;

			foreach($assignments as [$name, $from, $add]) {

				foreach(self::findUnsafe($masked, $from, self::getStatementEnd($masked, $from, $end, TRUE), $tainted, $methods) as $piece) {
					$tainted[$name] = ($tainted[$name] ?? FALSE) || $piece || $add;
				}

			}

		} while($tainted !== $before);

		return $tainted;

	}

	/**
	 * Les lectures du DOM, variables et appels marqués de `[$from, $to[` qui restent du texte, par position, chacune
	 * marquée TRUE quand elle n'est qu'un morceau du HTML.
	 *
	 * @return array<int, bool>
	 */
	private static function findUnsafe(string $masked, int $from, int $to, array $tainted, array $methods): array {

		$patterns = ['(?<source>\.(?:textContent|innerText)\b(?!\s*\+?=(?!=))|\.dataset\b|\.getAttribute\s*\()'];

		if($tainted !== []) {
			$patterns[] = '(?<![\w$.])(?<variable>'.self::getAlternative($tainted).')(?![\w$])';
		}

		if($methods !== []) {
			$patterns[] = '\.(?<method>'.self::getAlternative($methods).')\s*\(';
		}

		preg_match_all('/'.implode('|', $patterns).'/', substr($masked, $from, $to - $from), $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL);

		$unsafe = [];

		foreach($matches as $match) {

			$offset = $from + $match[0][1];
			$after = $offset + strlen($match[0][0]);

			if(str_ends_with($match[0][0], '(')) {
				$after = self::getClosingParenthesis($masked, $after - 1) + 1;
			}

			$joined = self::getJoined($masked, $after, $to);

			if($joined !== NULL) {
				$unsafe[$offset] = $joined || self::isAppended($masked, $offset) || ($tainted[$match['variable'][0] ?? ''] ?? FALSE) || ($methods[$match['method'][0] ?? ''] ?? FALSE);
			}

		}

		return $unsafe;

	}

	/**
	 * Si la valeur qui commence la chaîne d'appels où se trouve `$offset` est ajoutée à ce qui la précède.
	 */
	private static function isAppended(string $masked, int $offset): bool {

		$position = $offset - 1;

		while($position >= 0) {

			$char = $masked[$position];

			if($char === ')' or $char === ']') {
				$position = self::getOpening($masked, $position) - 1;
			} else if(preg_match('/[\w$.\s]/', $char) === 1 or ($char === '?' and ($masked[$position + 1] ?? '') === '.')) {
				$position--;
			} else {
				return ($char === '+' and ($masked[$position - 1] ?? '') !== '+');
			}

		}

		return FALSE;

	}

	private static function getAlternative(array $names): string {
		return implode('|', array_map(fn(string $name) => preg_quote($name, '/'), array_keys($names)));
	}

	/**
	 * Lit ce qui suit une valeur jusqu'à savoir ce qu'elle devient : NULL quand elle cesse d'être un texte, sinon si
	 * elle est jointe à autre chose. `??`, `||`, `&&`, une branche de ternaire et un remplacement dont elle est la
	 * chaîne la laissent entière : c'est alors l'attribut qui porte le HTML, que le serveur a écrit. Une
	 * concaténation, une virgule, un `${}` ou l'argument d'un remplacement en font un morceau ; seul l'appel qui
	 * reçoit le tout peut encore la consommer, pas une méthode ni une comparaison qui suit une autre valeur.
	 */
	private static function getJoined(string $masked, int $position, int $to): ?bool {

		$depth = 0;
		$joined = FALSE;
		$argument = FALSE;

		while($position < $to) {

			$char = $masked[$position];

			if(str_contains('([{', $char)) {
				$depth++;
			} else if(str_contains(')]}', $char)) {

				if($depth > 0) {
					$depth--;
				} else if($char === ']') {
					return NULL;
				} else if($char === '}') {
					return TRUE;
				} else {

					$opening = self::getOpening($masked, $position);
					$callee = self::getCallee($masked, $opening);

					if($callee !== '' and in_array($callee, self::PASS_THROUGH, TRUE) === FALSE and in_array($callee, self::KEYWORDS, TRUE) === FALSE) {
						return NULL;
					}

					// L'argument d'un remplacement entre dans la chaîne d'un autre
					$argument = $argument || ($callee !== '' and in_array($callee, self::KEYWORDS, TRUE) === FALSE);
					$joined = FALSE;

				}

			} else if($depth === 0) {

				if($char === ';') {
					break;
				}

				if($char === '+' or $char === ',') {
					$joined = TRUE;
					$argument = TRUE;
				} else if($joined === FALSE) {

					if(preg_match('/\G\??\.\s*([\w$]+)/', $masked, $match, 0, $position) === 1) {

						if(in_array($match[1], self::SAFE_METHODS, TRUE)) {
							return NULL;
						}

						$position += strlen($match[0]);
						continue;

					}

					if(preg_match('/\G(?:\?\?|\|\||&&)/', $masked, $match, 0, $position) === 1) {
						$position += 2;
						continue;
					}

					if(preg_match('/\G(?:[=!<>?*\/%-]|instanceof\b|in\b)/', $masked, $match, 0, $position) === 1) {
						return NULL;
					}

				}

			}

			$position++;

		}

		return $argument;

	}

	/**
	 * La fin d'une expression : son `;`, la parenthèse qui la ferme, ou une virgule pour une affectation.
	 */
	private static function getStatementEnd(string $masked, int $position, int $limit, bool $comma): int {

		$depth = 0;

		while($position < $limit) {

			$char = $masked[$position];

			if(str_contains('([{', $char)) {
				$depth++;
			} else if(str_contains(')]}', $char)) {

				if($depth === 0) {
					return $position;
				}

				$depth--;

			} else if($depth === 0 and ($char === ';' or ($comma and $char === ','))) {
				return $position;
			}

			$position++;

		}

		return $limit;

	}

	/**
	 * Les fonctions les plus externes, `[début, fin, nom]`, le nom vide pour une fonction anonyme ou fléchée.
	 *
	 * @return array<int, array{int, int, string}>
	 */
	private static function getScopes(string $masked): array {

		$scopes = [];
		$stack = [];
		$outer = NULL;

		preg_match_all('/[{}]/', $masked, $matches, PREG_OFFSET_CAPTURE);

		foreach($matches[0] as [$brace, $offset]) {

			if($brace === '{') {

				$name = self::getOpenedFunction($masked, $offset);
				$stack[] = $name;

				if($name !== NULL and $outer === NULL) {
					$outer = [count($stack), $offset, $name];
				}

			} else {

				if($outer !== NULL and count($stack) === $outer[0]) {
					$scopes[] = [$outer[1], $offset, $outer[2]];
					$outer = NULL;
				}

				array_pop($stack);

			}

		}

		return $scopes;

	}

	/**
	 * Le nom de la fonction qu'ouvre une accolade, vide pour une fonction anonyme, NULL pour un autre bloc.
	 */
	private static function getOpenedFunction(string $masked, int $brace): ?string {

		$position = $brace - 1;

		while($position >= 0 and ctype_space($masked[$position])) {
			$position--;
		}

		if($position >= 1 and substr($masked, $position - 1, 2) === '=>') {
			return '';
		}

		if($position < 0 or $masked[$position] !== ')') {
			return NULL;
		}

		$callee = self::getCallee($masked, self::getOpening($masked, $position));

		return match(TRUE) {
			in_array($callee, self::CONTROLS, TRUE) => NULL,
			$callee === 'function' => '',
			default => $callee
		};

	}

	private static function getCallee(string $masked, int $opening): string {

		$position = $opening - 1;

		while($position >= 0 and ctype_space($masked[$position])) {
			$position--;
		}

		$end = $position + 1;

		while($position >= 0 and preg_match('/[\w$]/', $masked[$position]) === 1) {
			$position--;
		}

		return substr($masked, $position + 1, $end - $position - 1);

	}

	private static function getOpening(string $masked, int $closing): int {

		$depth = 0;
		$close = $masked[$closing];
		$open = ($close === ']') ? '[' : '(';

		for($position = $closing; $position >= 0; $position--) {

			if($masked[$position] === $close) {
				$depth++;
			} else if($masked[$position] === $open and --$depth === 0) {
				return $position;
			}

		}

		return 0;

	}

	private static function getClosingParenthesis(string $masked, int $opening): int {

		$depth = 0;
		$length = strlen($masked);

		for($position = $opening; $position < $length; $position++) {

			if($masked[$position] === '(') {
				$depth++;
			} else if($masked[$position] === ')' and --$depth === 0) {
				return $position;
			}

		}

		return $length;

	}

	/**
	 * @return array<int, array> Position et longueur de chaque correspondance, suivies de ses groupes
	 */
	private static function findAll(string $pattern, string $masked, int $from, int $to): array {

		preg_match_all($pattern, substr($masked, $from, $to - $from), $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

		return array_map(fn(array $match) => [$from + $match[0][1], strlen($match[0][0]), ...array_column(array_slice($match, 1), 0)], $matches);

	}

	/**
	 * Le code, de même longueur et aux mêmes lignes, où le contenu des chaînes, des gabarits hors `${}`, des
	 * commentaires et des expressions régulières est blanchi : un `name` ou une accolade écrits dans le HTML d'une
	 * chaîne ne se lisent pas pour du code.
	 */
	public static function mask(string $code): string {

		$masked = $code;
		$length = strlen($code);
		$templates = [];
		$depth = 0;
		$previous = '';
		$word = '';
		$position = 0;

		while($position < $length) {

			$char = $code[$position];
			$next = $code[$position + 1] ?? '';

			if($char === '/' and ($next === '/' or $next === '*')) {

				$end = ($next === '/') ? strpos($code, "\n", $position) : strpos($code, '*/', $position + 2);
				$end = ($end === FALSE) ? $length : $end + (($next === '*') ? 2 : 0);

				self::blank($masked, $position, $end);
				$position = $end;
				continue;

			}

			if($char === '\'' or $char === '"') {

				$end = $position + 1;

				while($end < $length and $code[$end] !== $char and $code[$end] !== "\n") {
					$end += ($code[$end] === '\\') ? 2 : 1;
				}

				self::blank($masked, $position + 1, min($end, $length));
				$position = $end + 1;
				$previous = $char;
				continue;

			}

			if($char === '`' or ($char === '}' and $templates !== [] and end($templates) === $depth)) {

				if($char === '}') {
					array_pop($templates);
				}

				$end = $position + 1;

				while($end < $length and $code[$end] !== '`' and ($code[$end] !== '$' or ($code[$end + 1] ?? '') !== '{')) {
					$end += ($code[$end] === '\\') ? 2 : 1;
				}

				self::blank($masked, $position + 1, min($end, $length));

				if($end < $length and $code[$end] === '$') {
					$templates[] = $depth;
					$position = $end + 2;
				} else {
					$position = $end + 1;
					$previous = '`';
				}

				continue;

			}

			if($char === '/' and ($previous === '' or str_contains('(,=:[!&|?{};+-*%<>~^}', $previous) or ($previous === 'a' and in_array($word, self::KEYWORDS, TRUE)))) {

				$end = self::getRegexEnd($code, $position + 1);

				if($end !== NULL) {
					self::blank($masked, $position + 1, $end);
					$position = $end + 1;
					$previous = ')';
					continue;
				}

			}

			if($char === '{') {
				$depth++;
			} else if($char === '}') {
				$depth--;
			}

			if(preg_match('/\G[\w$]+/', $code, $match, 0, $position) === 1) {
				$word = $match[0];
				$previous = 'a';
				$position += strlen($match[0]);
				continue;
			}

			if(ctype_space($char) === FALSE) {
				$previous = $char;
			}

			$position++;

		}

		return $masked;

	}

	/**
	 * La position qui suit une expression régulière ouverte juste avant `$position`, ou NULL quand la ligne finit
	 * avant : la barre était une division.
	 */
	private static function getRegexEnd(string $code, int $position): ?int {

		$length = strlen($code);
		$class = FALSE;

		while($position < $length and $code[$position] !== "\n") {

			$char = $code[$position];

			if($char === '\\') {
				$position += 2;
				continue;
			}

			if($class) {
				$class = ($char !== ']');
			} else if($char === '[') {
				$class = TRUE;
			} else if($char === '/') {
				return $position;
			}

			$position++;

		}

		return NULL;

	}

	private static function blank(string &$masked, int $from, int $to): void {

		for($position = $from; $position < $to; $position++) {

			if($masked[$position] !== "\n") {
				$masked[$position] = ' ';
			}

		}

	}

}
?>
