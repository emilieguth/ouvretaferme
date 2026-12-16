<?php
namespace structure;

/**
 * Chaque `$t->nav` qu'une vue pose sous le gabarit d'une structure a-t-il son entrée de menu ?
 *
 * **De quoi c'est l'inventaire.** Les valeurs que les vues donnent à `$t->nav` quand le gabarit est celui
 * d'une structure (`StructureTemplate`, ou `DynamicTemplate` hors d'une branche `$t instanceof` qui en
 * écarte la structure). Elles se comparent aux sections que `MenuUi::getMenu()` sait dessiner (les bras de
 * son `match`) et aux fils d'Ariane des écrans de la comptabilité sans entrée de menu (les clés que rend
 * `MenuUi::getAccountingBreadcrumbs()`, que `MenuUi::getBreadcrumbs()` consulte en premier). Les deux côtés
 * se lisent dans le code : il n'y a rien à déclarer.
 *
 * **Pourquoi une sentinelle.** Le `match` de `getMenu()` n'a pas de bras par défaut, pour qu'une section
 * inconnue lève au lieu de s'afficher sans icône ni libellé. Une valeur qu'il ne connaît pas fait donc une 500
 * à la navigation ajax, où `StructureTemplate::buildAjaxHeader()` rend le fil d'Ariane, et nulle part
 * ailleurs : la page rechargée s'affiche, et seul l'usage le révèle (`6058feba9`, la page des rôles).
 *
 * **Le geste.** Une valeur inconnue se corrige dans la vue, vers une section existante ou vers `homeNav` pour
 * un écran du Bureau ; une section nouvelle s'ajoute au `match` de `getMenu()`, avec son icône et son
 * libellé. Un `$t->nav` se lit en littéral, ou en `match` qui ne rend que des littéraux : toute autre
 * expression échoue, faute de pouvoir être lue.
 *
 * Ce qu'elle ne voit pas : une valeur posée hors d'une vue `.v.php`, ou passée par une variable.
 *
 * Lecture seule, rien n'est écrit en base.
 *
 * Lancement : dev/test package=structure file=StructureNavSentinel
 */
class StructureNavSentinelTest extends \dev\SentinelTest {

	/** Les gabarits sous lesquels la vue peut être rendue pour une structure. */
	const TEMPLATES_STRUCTURE = ['StructureTemplate', 'DynamicTemplate'];

	public function testEveryNavHasAMenuEntry(): void {

		$sections = $this->getSections();
		$this->assertTrue(count($sections) > 10, 'aucune section lue dans le match de MenuUi::getMenu() : le détecteur ne sait plus le trouver');

		$breadcrumbs = $this->getBreadcrumbs();
		$this->assertTrue(count($breadcrumbs) > 0, 'aucun fil d\'Ariane lu dans MenuUi::getAccountingBreadcrumbs() : le détecteur ne sait plus le trouver');

		$known = array_merge($sections, $breadcrumbs);

		$unknown = [];
		$computed = [];
		$count = 0;

		foreach($this->getPhpTokens(['->nav'], '.v.php') as $file => $tokens) {

			foreach(self::findNavs($tokens) as [$line, $values]) {

				$count++;

				if($values === NULL) {
					$computed[] = $file.':'.$line;
					continue;
				}

				foreach(array_diff($values, $known) as $value) {
					$unknown[] = $file.':'.$line.' ('.$value.')';
				}

			}

		}

		$this->assertTrue($count > 50, 'trop peu de $t->nav relevés ('.$count.') : le détecteur ne sait plus lire les vues');
		$this->assertEquals([], $unknown, 'section inconnue de MenuUi::getMenu(), qui fait une 500 en navigation ajax : corriger la vue, ou ajouter la section au match de getMenu() avec son icône et son libellé : '.implode(' · ', $unknown));
		$this->assertEquals([], $computed, 'valeur de $t->nav calculée sous le gabarit d\'une structure, que la sentinelle ne peut pas lire : l\'écrire en littéraux, une branche par valeur : '.implode(' · ', $computed));

	}

	public function testDetectorReadsTheTemplateBranches(): void {

		$code = '<?php
new AdaptativeView(\'a\', function($data, StructureTemplate $t) {
	$t->nav = \'selling\';
});
new AdaptativeView(\'b\', function($data, AmapTemplate $t) {
	$t->nav = \'amap-space\';
});
new AdaptativeView(\'c\', function($data, DynamicTemplate $t) {
	if($t instanceof AmapTemplate) {
		$t->nav = \'settings\';
	} else {
		$t->nav = \'structure\';
	}
	if($t instanceof StructureTemplate) {
		$t->homeNav = \'team\';
	} else {
		$t->nav = \'amap-producer\';
	}
	$t->nav = $data->bureau ? \'a\' : \'b\';
	$t->nav = match($data->origin) {
		\'bank\' => \'bank\',
		\'\' => \'preaccounting\',
	};
	$t->nav = match($data->origin) {
		\'bank\' => \'bank\',
		default => $data->nav,
	};
});
?>';

		$this->assertEquals([[3, ['selling']], [12, ['structure']], [19, NULL], [20, ['bank', 'preaccounting']], [24, NULL]], self::findNavs(\dev\SentinelLib::getTokens($code)));

	}

	/**
	 * Les bras du `match` de `MenuUi::getMenu()` : les chaînes au premier niveau de ses accolades, les valeurs
	 * étant des tableaux.
	 */
	private function getSections(): array {

		$tokens = \dev\SentinelLib::getTokens(file_get_contents(\dev\SentinelLib::getRoot().'/base/structure/ui/Menu.u.php'));

		foreach($tokens as $position => [$type, $text]) {

			if($type === T_STRING and $text === 'getMenu' and $tokens[$position - 1][0] === T_FUNCTION) {

				for($match = $position; $tokens[$match][0] !== T_MATCH; $match++);

				$open = \dev\SentinelLib::getClosing($tokens, $match + 1) + 1;

				return self::getFirstLevelStrings($tokens, $open);

			}

		}

		return [];

	}

	/**
	 * Les clés du tableau que rend `MenuUi::getAccountingBreadcrumbs()`.
	 */
	private function getBreadcrumbs(): array {

		$tokens = \dev\SentinelLib::getTokens(file_get_contents(\dev\SentinelLib::getRoot().'/base/structure/ui/Menu.u.php'));

		foreach($tokens as $position => [$type, $text]) {

			if($type === T_STRING and $text === 'getAccountingBreadcrumbs' and $tokens[$position - 1][0] === T_FUNCTION) {

				for($return = $position; $tokens[$return][0] !== T_RETURN; $return++);

				return self::getFirstLevelStrings($tokens, $return + 1);

			}

		}

		return [];

	}

	private static function getFirstLevelStrings(array $tokens, int $open): array {

		$close = \dev\SentinelLib::getClosing($tokens, $open);
		$strings = [];
		$depth = 0;

		for($i = $open + 1; $i < $close; $i++) {

			$type = $tokens[$i][0];

			if($type === '(' or $type === '[' or $type === '{') {
				$depth++;
			} else if($type === ')' or $type === ']' or $type === '}') {
				$depth--;
			} else if($depth === 0 and $type === T_CONSTANT_ENCAPSED_STRING) {
				$strings[] = self::getString($tokens[$i]);
			}

		}

		return $strings;

	}

	/**
	 * Les `$t->nav = …;` des vues rendues sous le gabarit d'une structure, `[ligne, valeurs]` : un littéral, ou
	 * les bras d'un `match` qui ne rend que des littéraux, et NULL pour toute autre expression.
	 *
	 * Le gabarit d'une affectation est celui de la branche `if($t instanceof X)` la plus proche, et à défaut
	 * le type du paramètre `$t` de la vue. Le `else` d'une branche `StructureTemplate` en écarte la structure ;
	 * celui d'une autre branche ne dit rien de plus que la vue.
	 *
	 * @return list<array{int, ?list<string>}>
	 */
	private static function findNavs(array $tokens): array {

		$navs = [];
		$count = count($tokens);

		for($i = 0; $i < $count; $i++) {

			if($tokens[$i][0] !== T_FUNCTION) {
				continue;
			}

			$parametersOpen = $i + 1;

			if($tokens[$parametersOpen][0] !== '(') {
				continue;
			}

			$parametersClose = \dev\SentinelLib::getClosing($tokens, $parametersOpen);
			$template = NULL;

			for($j = $parametersOpen; $j < $parametersClose; $j++) {

				if($tokens[$j][0] === T_VARIABLE and $tokens[$j][1] === '$t' and in_array($tokens[$j - 1][0], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], TRUE)) {
					$template = ltrim($tokens[$j - 1][1], '\\');
				}

			}

			for($open = $parametersClose; $tokens[$open][0] !== '{'; $open++);

			$close = \dev\SentinelLib::getClosing($tokens, $open);

			if($template !== NULL) {
				$navs = array_merge($navs, self::findNavsInBody($tokens, $open, $close, $template));
			}

			$i = $close;

		}

		return $navs;

	}

	private static function findNavsInBody(array $tokens, int $open, int $close, string $template): array {

		$navs = [];
		// Les gabarits des accolades ouvertes, NULL pour une accolade qui n'en dit rien
		$stack = [];
		$closedTemplate = NULL;

		for($i = $open + 1; $i < $close; $i++) {

			$type = $tokens[$i][0];

			if($type === '{' or $type === T_CURLY_OPEN or $type === T_DOLLAR_OPEN_CURLY_BRACES) {
				$stack[] = self::getBranchTemplate($tokens, $i, $closedTemplate);
				continue;
			}

			if($type === '}') {
				$closedTemplate = array_pop($stack);
				continue;
			}

			if(
				$type === T_VARIABLE and $tokens[$i][1] === '$t' and
				$tokens[$i + 1][0] === T_OBJECT_OPERATOR and
				$tokens[$i + 2][1] === 'nav' and
				$tokens[$i + 3][0] === '='
			) {

				$effective = $template;

				foreach($stack as $branch) {
					if($branch !== NULL) {
						$effective = $branch;
					}
				}

				if(in_array($effective, self::TEMPLATES_STRUCTURE, TRUE)) {
					$navs[] = [$tokens[$i][2], self::getValues($tokens, $i + 4)];
				}

			}

		}

		return $navs;

	}

	/**
	 * Les valeurs de l'expression qui commence en `$start` et finit au `;`.
	 */
	private static function getValues(array $tokens, int $start): ?array {

		if($tokens[$start][0] === T_CONSTANT_ENCAPSED_STRING and $tokens[$start + 1][0] === ';') {
			return [self::getString($tokens[$start])];
		}

		if($tokens[$start][0] !== T_MATCH) {
			return NULL;
		}

		$open = \dev\SentinelLib::getClosing($tokens, $start + 1) + 1;
		$close = \dev\SentinelLib::getClosing($tokens, $open);

		if($tokens[$open][0] !== '{' or $tokens[$close + 1][0] !== ';') {
			return NULL;
		}

		$values = [];

		for($i = $open + 1; $i < $close; $i++) {

			if($tokens[$i][0] !== T_DOUBLE_ARROW) {
				continue;
			}

			if($tokens[$i + 1][0] !== T_CONSTANT_ENCAPSED_STRING or in_array($tokens[$i + 2][0], [',', '}'], TRUE) === FALSE) {
				return NULL;
			}

			$values[] = self::getString($tokens[$i + 1]);

		}

		return $values;

	}

	/**
	 * Le gabarit d'une accolade qui ouvre `if($t instanceof X)`, ou le `else` d'une branche `StructureTemplate`.
	 */
	private static function getBranchTemplate(array $tokens, int $brace, ?string $closedTemplate): ?string {

		$previous = $tokens[$brace - 1][0];

		if($previous === T_ELSE) {
			return ($closedTemplate === 'StructureTemplate') ? 'ailleurs que sous une structure' : NULL;
		}

		if($previous !== ')') {
			return NULL;
		}

		// Remonter à la parenthèse ouvrante de la condition
		$depth = 0;

		for($open = $brace - 1; $open > 0; $open--) {

			if($tokens[$open][0] === ')') {
				$depth++;
			} else if($tokens[$open][0] === '(') {
				$depth--;
				if($depth === 0) {
					break;
				}
			}

		}

		if(
			in_array($tokens[$open - 1][0], [T_IF, T_ELSEIF], TRUE) and
			$brace - 1 - $open === 4 and
			$tokens[$open + 1][1] === '$t' and
			$tokens[$open + 2][0] === T_INSTANCEOF
		) {
			return ltrim($tokens[$open + 3][1], '\\');
		}

		return NULL;

	}

}
?>
