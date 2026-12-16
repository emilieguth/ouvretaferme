<?php
namespace dev;

/**
 * Le lecteur de feuilles de style des sentinelles : `CssSentinel` y lit ses règles, les autres
 * sentinelles qui inventorient ce qu'une feuille pose et où y lisent ses déclarations.
 *
 * `MotionLib::parse()` lit les mêmes feuilles mais n'en garde que le mouvement.
 */
class CssLib {

	/**
	 * Les règles de style d'une feuille, une entrée par bloc de déclarations : ses sélecteurs, ce
	 * qui l'enveloppe (`@media`, `@supports`, `@container`, `@layer`) et ses déclarations, chacune
	 * avec sa ligne, sans `!important`. Une règle imbriquée reçoit les sélecteurs résolus de son
	 * parent, `&` compris. Une déclaration posée directement dans un `@media` imbriqué
	 * (`.x { @media (…) { font-size: … } }`) revient à son parent, enveloppé de ce `@media`. Le contenu
	 * des autres at-rules (`@keyframes`, `@font-face`, `@page`, `@property`, `@starting-style`,
	 * `@scope`…) n'est pas lu. Les commentaires sont blanchis sans toucher aux retours à la ligne, pour
	 * que les numéros restent ceux du fichier.
	 *
	 * @return array<int, array{selectors: string[], media: string, declarations: array<int, array{0: string, 1: string, 2: int}>}>
	 */
	public static function parseRules(string $css): array {

		$css = preg_replace_callback('#/\*.*?\*/#s', fn(array $comment) => preg_replace('/[^\n]/', ' ', $comment[0]), $css);

		$rules = [];
		// Une règle de style par sa position dans $rules, un enrobage par son prélude et, dans une règle,
		// par la position de la règle qui reçoit ses déclarations, un bloc ignoré par FALSE
		$stack = [];
		$buffer = '';
		$bufferLine = 1;
		$line = 1;
		$depth = 0;
		$quote = NULL;

		$length = strlen($css);

		for($i = 0; $i < $length; $i++) {

			$character = $css[$i];

			if($character === "\n") {
				$line++;
			}

			if($quote !== NULL) {

				if($character === '\\') {
					$buffer .= $character.($css[$i + 1] ?? '');
					$i++;
					continue;
				}

				if($character === $quote) {
					$quote = NULL;
				}

				$buffer .= $character;
				continue;

			}

			if($character === '"' or $character === "'") {
				$quote = $character;
			} else if($character === '(' or $character === '[') {
				$depth++;
			} else if($character === ')' or $character === ']') {
				$depth = max(0, $depth - 1);
			} else if($depth === 0 and $character === '{') {

				$prelude = trim(preg_replace('/\s+/', ' ', $buffer));
				$buffer = '';

				if(in_array(FALSE, $stack, TRUE)) {
					$stack[] = FALSE;
				} else if(str_starts_with($prelude, '@')) {

					if(preg_match('/^@(media|supports|container|layer)\b/i', $prelude) === 0) {
						$stack[] = FALSE;
						continue;
					}

					$parents = array_filter($stack, is_int(...));

					if($parents === []) {
						$stack[] = [$prelude];
						continue;
					}

					$rules[] = [
						'selectors' => $rules[end($parents)]['selectors'],
						'media' => implode(' ', [...array_column(array_filter($stack, is_array(...)), 0), $prelude]),
						'declarations' => [],
					];
					$stack[] = [$prelude, array_key_last($rules)];

				} else {

					$selectors = self::split($prelude);
					$parents = array_filter($stack, is_int(...));

					if($parents !== []) {

						$resolved = [];

						foreach($rules[end($parents)]['selectors'] as $parent) {
							foreach($selectors as $selector) {
								$resolved[] = str_contains($selector, '&') ? str_replace('&', $parent, $selector) : $parent.' '.$selector;
							}
						}

						$selectors = $resolved;

					}

					$rules[] = [
						'selectors' => $selectors,
						'media' => implode(' ', array_column(array_filter($stack, is_array(...)), 0)),
						'declarations' => [],
					];
					$stack[] = array_key_last($rules);

				}

				continue;

			} else if($depth === 0 and ($character === ';' or $character === '}')) {

				$current = end($stack);

				if(is_array($current)) {
					$current = $current[1] ?? NULL;
				}

				if(is_int($current) and preg_match('/^\s*(-?-?[a-zA-Z][\w-]*)\s*:(.*)$/s', $buffer, $match) === 1) {
					$value = trim(preg_replace('/\s+/', ' ', $match[2]));
					$rules[$current]['declarations'][] = [strtolower($match[1]), trim(preg_replace('/\s*!\s*important$/i', '', $value)), $bufferLine];
				}

				$buffer = '';

				if($character === '}') {
					array_pop($stack);
				}

				continue;

			}

			if($buffer === '' and ctype_space($character)) {
				continue;
			}

			if($buffer === '') {
				$bufferLine = $line;
			}

			$buffer .= $character;

		}

		return $rules;

	}

	/**
	 * Les déclarations d'une feuille, une ligne par déclaration, lues par `parseRules()` : chacune
	 * porte la liste des sélecteurs de sa règle, dépliés, et la suite des règles @ qui l'enveloppent.
	 * Deux déclarations au même sélecteur, l'une sous un `@media`, l'autre non, ne se confondent pas.
	 *
	 * @return array<int, array{line: int, media: string, selector: string, property: string, value: string}>
	 */
	public static function parse(string $css): array {

		$rows = [];

		foreach(self::parseRules($css) as $rule) {

			foreach($rule['declarations'] as [$property, $value, $line]) {

				$rows[] = [
					'line' => $line,
					'media' => $rule['media'],
					'selector' => implode(', ', $rule['selectors']),
					'property' => $property,
					'value' => $value,
				];

			}

		}

		usort($rows, fn(array $first, array $second) => $first['line'] <=> $second['line']);

		return $rows;

	}

	/**
	 * Les éléments d'une liste séparée par des virgules de premier niveau : celles d'un `:is()`, d'un
	 * `:not()` ou d'un attribut restent dans leur élément.
	 *
	 * @return string[]
	 */
	public static function split(string $list): array {

		$parts = [];
		$current = '';
		$depth = 0;

		foreach(str_split($list) as $character) {

			if($character === '(' or $character === '[') {
				$depth++;
			} else if($character === ')' or $character === ']') {
				$depth--;
			} else if($character === ',' and $depth === 0) {
				$parts[] = trim($current);
				$current = '';
				continue;
			}

			$current .= $character;

		}

		$parts[] = trim($current);

		return array_values(array_filter($parts, fn(string $part) => $part !== ''));

	}

}
?>
