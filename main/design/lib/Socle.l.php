<?php
namespace design;

/**
 * La carte de component.css par famille, lue à chaque appel (`php framework/lime.php -e dev design/socle`) : ses
 * numéros de ligne changent à chaque commit de la feuille, qu'un fichier généré ne suivrait pas.
 *
 * Une règle appartient à la famille de son conteneur, la classe de composant la plus à gauche de son premier
 * sélecteur : `.util-block .btn` est une règle de util-block, posée à côté d'elle. Compté par le sujet, le même
 * fichier se découpe en plus du double de blocs, parce que chaque bouton posé dans le contexte d'une autre famille
 * y compterait comme un bouton égaré.
 */
class SocleLib {

	const FILE = 'main/main/static/css/component.css';

	/**
	 * Les familles des classes d'état, qui qualifient un composant sans en être un.
	 */
	const STATES = ['is', 'selected', 'disabled', 'active', 'open', 'hide', 'asset'];

	/**
	 * Une famille plus petite ne s'inscrit pas sur la carte : ses règles se cherchent dans la feuille.
	 */
	const MAP_RULES = 5;

	const ELEMENT = '(élément)';

	/**
	 * Les propriétés qu'un raccourci et ses longues partagent sous une même racine, pour juger si deux règles
	 * posent la même chose. La table rassemble large (`border-radius` va avec `border`) : une paire de trop se
	 * juge à la lecture, une paire manquée laisserait passer un rendu changé.
	 */
	const ROOTS = ['margin', 'padding', 'border', 'background', 'font', 'flex', 'grid', 'overflow', 'text-decoration', 'list-style', 'outline', 'transition', 'animation', 'gap', 'place', 'columns', 'mask', 'inset'];

	public static function read(): string {
		return file_get_contents(LIME_DIRECTORY.'/'.self::FILE);
	}

	/**
	 * Les règles de la feuille dans l'ordre de la cascade, chacune avec sa famille. Une règle se repère par la ligne
	 * de sa première déclaration, la seule que `\dev\CssLib::parseRules()` rend ; une règle vide prend celle de la
	 * règle qui la précède.
	 *
	 * @return array<int, array{line: int, end: int, selectors: string[], media: string, roots: string[], family: string}>
	 */
	public static function getRules(string $css): array {

		$rules = [];
		$line = 1;

		foreach(\dev\CssLib::parseRules($css) as $rule) {

			$lines = array_column($rule['declarations'], 2);

			if($lines !== []) {
				$line = min($lines);
			}

			$rules[] = [
				'line' => $line,
				'end' => $lines === [] ? $line : max($lines),
				'selectors' => $rule['selectors'],
				'media' => $rule['media'],
				'roots' => self::getRoots(array_column($rule['declarations'], 0)),
				'family' => self::getFamily($rule['selectors']),
			];

		}

		// Singulier et pluriel forment une famille : util-tile et util-tiles s'entrelacent par construction, la
		// grille et sa tuile se réglant l'une par l'autre
		$families = array_flip(array_column($rules, 'family'));

		foreach($rules as $position => $rule) {
			$rules[$position]['family'] = self::getUnited($rule['family'], $families);
		}

		return $rules;

	}

	/**
	 * Rend la famille sous laquelle la carte range $family : son singulier pour un util-* en s dont le
	 * singulier est une famille de $families, elle-même sinon.
	 */
	public static function getUnited(string $family, array $families): string {

		$singular = substr($family, 0, -1);

		if(str_starts_with($family, 'util-') and str_ends_with($family, 's') and array_key_exists($singular, $families)) {
			return $singular;
		}

		return $family;

	}

	/**
	 * La famille du conteneur d'une règle, avant la réunion du singulier et du pluriel.
	 */
	public static function getFamily(array $selectors): string {

		// Un attribut ou un argument de pseudo-classe ne porte pas de classe du conteneur, et un `~=` d'attribut
		// se lirait comme un combinateur
		// Un prélude vide, une règle `{}` sans sélecteur, rend une liste vide
		$selector = preg_replace('/\[[^\]]*\]/', '', $selectors[0] ?? '');
		$outside = $selector;

		do {
			$outside = preg_replace('/\([^()]*\)/', '', $outside, -1, $count);
		} while($count > 0);

		// Un sélecteur dont les classes sont toutes dans un `:where()` ou un `:is()`, comme
		// `:where(.util-annotation) button`, appartient quand même à la famille qu'il nomme. Celles d'un `:not()`
		// nomment ce que la règle exclut, jamais son conteneur.
		foreach([$outside, self::removeNot($selector)] as $part) {

			preg_match_all('/\.((?:\\\\.|[\w-])+)/', $part, $matches);

			$families = array_map(self::getClassFamily(...), $matches[1]);
			$components = array_values(array_diff($families, self::STATES));

			if($families !== []) {
				return $components[0] ?? $families[0];
			}

		}

		return self::ELEMENT;

	}

	/**
	 * Les familles par ordre de première règle, chacune avec ses blocs, une suite de règles qu'aucune règle d'une
	 * autre famille n'interrompt. Un bloc est la liste des positions de ses règles dans `getRules()`.
	 *
	 * @return array<string, array<int, int[]>>
	 */
	public static function getFamilies(array $rules): array {

		$families = [];
		$previous = NULL;

		foreach($rules as $position => $rule) {

			if($rule['family'] !== $previous) {
				$families[$rule['family']][] = [];
			}

			$families[$rule['family']][array_key_last($families[$rule['family']])][] = $position;
			$previous = $rule['family'];

		}

		return $families;

	}

	/**
	 * Chaque bloc d'une famille hors de son bloc principal, le plus long, avec les paires strictes qu'il franchirait
	 * pour le rejoindre : une règle d'une autre famille, entre lui et le bloc principal, de même spécificité et qui
	 * pose une propriété de même racine. Seules ces paires peuvent changer le rendu quand le fragment se déplace ;
	 * le compte est un sur-ensemble, qui ignore les `@media` et ne regarde pas si les deux règles touchent un même
	 * élément.
	 *
	 * @return array<int, array{block: int[], main: int[], pairs: array<int, array{0: int, 1: string, 2: int, 3: string}>}>
	 */
	public static function getFragments(array $rules, array $blocks): array {

		$main = $blocks[0];

		foreach($blocks as $block) {
			if(count($block) > count($main)) {
				$main = $block;
			}
		}

		$fragments = [];
		$specificities = [];

		foreach($blocks as $block) {

			if($block === $main) {
				continue;
			}

			$crossed = $block[0] < $main[0] ?
				range(end($block) + 1, $main[0] - 1) :
				range(end($main) + 1, $block[0] - 1);

			$pairs = [];

			foreach($block as $position) {
				foreach($rules[$position]['selectors'] as $selector) {

					$specificity = self::getSpecificity($selector);

					foreach($crossed as $other) {

						if(
							$rules[$other]['family'] === $rules[$position]['family'] or
							self::shareRoot($rules[$position]['roots'], $rules[$other]['roots']) === FALSE
						) {
							continue;
						}

						$specificities[$other] ??= array_map(self::getSpecificity(...), $rules[$other]['selectors']);

						foreach($rules[$other]['selectors'] as $index => $otherSelector) {
							if($specificities[$other][$index] === $specificity) {
								$pairs[] = [$position, $selector, $other, $otherSelector];
							}
						}

					}

				}
			}

			$fragments[] = [
				'block' => $block,
				'main' => $main,
				'pairs' => $pairs,
			];

		}

		return $fragments;

	}

	private static function removeNot(string $selector): string {

		while(($start = stripos($selector, ':not(')) !== FALSE) {
			$selector = substr($selector, 0, $start).substr($selector, self::getClosing($selector, $start + 4) + 1);
		}

		return $selector;

	}

	private static function getClassFamily(string $class): string {

		$parts = explode('-', $class);

		return ($parts[0] === 'util' and count($parts) > 1) ? 'util-'.$parts[1] : $parts[0];

	}

	private static function getRoots(array $properties): array {

		$roots = [];

		foreach($properties as $property) {

			if(str_starts_with($property, '--')) {
				$roots[] = $property;
			} else if(in_array($property, ['top', 'right', 'bottom', 'left'], TRUE) or str_starts_with($property, 'inset')) {
				$roots[] = 'inset';
			} else if(in_array($property, ['row-gap', 'column-gap'], TRUE)) {
				$roots[] = 'gap';
			} else if($property === 'all') {
				$roots[] = '*';
			} else {

				$root = $property;

				foreach(self::ROOTS as $candidate) {
					if($property === $candidate or str_starts_with($property, $candidate.'-')) {
						$root = $candidate;
						break;
					}
				}

				$roots[] = $root;

			}

		}

		return array_values(array_unique($roots));

	}

	private static function shareRoot(array $roots, array $otherRoots): bool {
		return (in_array('*', $roots, TRUE) or in_array('*', $otherRoots, TRUE) or array_intersect($roots, $otherRoots) !== []);
	}

	/**
	 * La spécificité d'un sélecteur seul, en [identifiants, classes, éléments] : `:where()` pèse zéro, `:is()`,
	 * `:not()` et `:has()` le plus lourd de leurs arguments.
	 */
	public static function getSpecificity(string $selector): array {

		$specificity = [0, 0, 0];
		$length = strlen($selector);
		$name = '/\G(?:\\\\.|[\w-])+/';

		for($i = 0; $i < $length;) {

			$character = $selector[$i];

			if($character === '#' or $character === '.') {

				$specificity[$character === '#' ? 0 : 1]++;
				preg_match($name, $selector, $match, 0, $i + 1);
				$i += 1 + strlen($match[0] ?? '');

			} else if($character === '[') {

				$specificity[1]++;
				$i = (strpos($selector, ']', $i) ?: $length) + 1;

			} else if($character === ':') {

				$element = (($selector[$i + 1] ?? '') === ':');
				$i += $element ? 2 : 1;

				preg_match($name, $selector, $match, 0, $i);
				$pseudo = strtolower($match[0] ?? '');
				$i += strlen($pseudo);

				$arguments = NULL;

				if(($selector[$i] ?? '') === '(') {
					$end = self::getClosing($selector, $i);
					$arguments = substr($selector, $i + 1, $end - $i - 1);
					$i = $end + 1;
				}

				if($element or in_array($pseudo, ['before', 'after', 'first-line', 'first-letter'], TRUE)) {
					$specificity[2]++;
				} else if(in_array($pseudo, ['is', 'not', 'has', 'matches'], TRUE)) {
					$specificity = self::addHeaviest($specificity, $arguments ?? '');
				} else if($pseudo !== 'where') {

					$specificity[1]++;

					// `:nth-child(2n of .x)` pèse aussi le plus lourd des sélecteurs qui suivent `of`
					if(in_array($pseudo, ['nth-child', 'nth-last-child'], TRUE) and preg_match('/\sof\s(.+)$/is', $arguments ?? '', $of) === 1) {
						$specificity = self::addHeaviest($specificity, $of[1]);
					}

				}

			} else if(ctype_alpha($character)) {

				$specificity[2]++;
				preg_match($name, $selector, $match, 0, $i);
				$i += strlen($match[0]);

			} else {
				$i++;
			}

		}

		return $specificity;

	}

	private static function addHeaviest(array $specificity, string $list): array {

		$heaviest = [0, 0, 0];

		foreach(\dev\CssLib::split($list) as $selector) {
			$heaviest = max($heaviest, self::getSpecificity($selector));
		}

		return array_map(fn(int $own, int $added) => $own + $added, $specificity, $heaviest);

	}

	private static function getClosing(string $selector, int $opening): int {

		$depth = 0;
		$length = strlen($selector);

		for($i = $opening; $i < $length; $i++) {

			if($selector[$i] === '(') {
				$depth++;
			} else if($selector[$i] === ')') {

				$depth--;

				if($depth === 0) {
					return $i;
				}

			}

		}

		return $length;

	}

}
?>
