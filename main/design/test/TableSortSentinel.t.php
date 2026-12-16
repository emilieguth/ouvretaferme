<?php
namespace design;

/**
 * Test-sentinelle : une util-table-stack dont l'en-tête trie garde ses tris au téléphone. Sous 768 px, l'en-tête d'une
 * `util-table-stack` part avec les colonnes qu'il nomme ; `util-table-stack-sort` le garde, en rangée de liens de tri
 * derrière son `data-label` (« Trier par »), et n'y laisse que les cellules qui trient. Une cellule d'en-tête qui ne
 * trie pas s'y lirait comme un lien mort : elle se cache en cartes, par `util-table-stack-table-only` ou
 * `hide-sm-down` (la bande sous 768 px, celle de la pile).
 *
 * La règle vient d'un relevé du 27/11 sur la rangée de tri de `sort-voile-tete`, qu'une sentinelle tient depuis le
 * 2026-12-16. Le skill `ui` la porte sous « Une liste qu'on parcourt au téléphone ». Trois relevés,
 * chacun par `chemin:fonction` :
 * - `sortClass` : un en-tête `util-table-head` qui trie, dans un fichier qui n'écrit nulle part
 *   `util-table-stack-sort`. Il trie quand l'instruction qui l'ouvre dit « Trier par », ou quand ses cellules posent
 *   un lien de tri (`linkSort`, `getSortLink`, `$sort(`) dans un fichier qui écrit une `util-table-stack` ;
 * - `sortCell` : dans cet en-tête, et dans les fonctions du même fichier dont le nom finit par « head » et qui
 *   appellent `linkSort` (celles qui rendent les cellules d'un en-tête par un `match`), une cellule `<div` fille de
 *   l'en-tête qui n'appelle ni un lien de tri ni ne pose un lien, et qui ne se cache pas en cartes ;
 * - `sortTable` : une fonction qui écrit un `<thead` dont une cellule trie, sous une `<table class="… util-table-stack
 *   …">` : la sienne quand elle écrit sa table, sinon celle d'une fonction que la même fonction appelante rend avec
 *   elle (`getListTable()` et `getListTableHead()`). `util-table-stack-sort` ne vise que l'en-tête en div
 *   (`.util-table-stack-sort > .util-table-head`) : le tri d'un `thead` disparaît au téléphone.
 *
 * La clé `chemin:fonction` garde la dernière ligne relevée de sa fonction : une fonction à deux cellules muettes ne
 * s'y compte qu'une fois, comme dans `ListCardsSentinel`.
 *
 * Ce qu'elle ne voit pas, et qui reste à la relecture :
 * - une classe ou un en-tête assemblés dans une autre instruction ou passés par un argument (`getStack()`), une
 *   classe `util-table-stack` posée par un ternaire dans une chaîne qui ne la nomme pas seule, et un en-tête dont ni
 *   l'ouverture ni les cellules ne posent de lien de tri ;
 * - la jonction entre la classe et l'en-tête : `sortClass` lit le fichier, pas la liste qui porte l'en-tête ;
 * - une cellule dont le tri vit dans une fonction appelée hors des fonctions nommées « head », que la sentinelle
 *   compte muette, et deux cellules écrites dans une même chaîne (`'</div><div>'`), qu'elle compte pour une ;
 * - les cellules d'un en-tête que sa propre instruction referme : seul `sortClass` le relève.
 *
 * Lancement : dev/test package=design file=TableSortSentinel
 */
class TableSortSentinelTest extends \dev\SentinelTest {

	// Les appels qui posent un lien de tri : `Search::linkSort()` et le lien de `Nursery`.
	const SORT_CALLS = ['linkSort', 'getSortLink'];

	const RULE_CLASS = 'sortClass';
	const RULE_CELL = 'sortCell';
	const RULE_TABLE = 'sortTable';

	const DEBT_LIST = 'dette relevée le 2026-12-16 sur origin/main : le tri au téléphone de cette liste util-table-stack serait une modification au téléphone, et les lots 360 sont arrêtés depuis le 2026-12-16 (une liste en div dont l\'en-tête trie sans util-table-stack-sort)';

	const DECLARED_CLASS = [
		'crop/plant/ui/Community.u.php:getVarieties' => self::DEBT_LIST,
		'crop/plant/ui/CommunityHome.u.php:getTable' => self::DEBT_LIST,
	];

	const DECLARED_CELL = [
		'crop/plant/ui/Community.u.php:getVarieties' => self::DEBT_LIST,
		'crop/plant/ui/CommunityHome.u.php:getTable' => self::DEBT_LIST,
	];

	const DEBT = 'dette relevée le 2026-12-16 sur origin/main : le tri au téléphone de cette liste util-table-stack serait une modification au téléphone, et les lots 360 sont arrêtés depuis le 2026-12-16 (un thead que util-table-stack-sort ne vise pas)';

	const DECLARED_TABLE = [
		'accounting/proof/ui/Proof.u.php:getListTableHead' => self::DEBT,
		'commercialisation/selling/ui/Analyze.u.php:getBestCategoriesTable' => self::DEBT,
		'commercialisation/selling/ui/Customer.u.php:getList' => self::DEBT,
		'crop/plant/ui/Forecast.u.php:getList' => self::DEBT,
		'crop/plant/ui/ForecastSold.u.php:getList' => self::DEBT,
		'crop/series/ui/Nursery.u.php:getList' => self::DEBT,
	];

	public function init() {

		foreach($this->getPhpTokens(['Trier par', 'util-table-stack', 'linkSort']) as $file => $tokens) {

			if(str_ends_with($file, '.t.php')) {
				continue;
			}

			foreach(self::findHeads($tokens) as [$function, $line, $hasSortClass, $cells]) {

				if($hasSortClass === FALSE) {
					$this->addFoundKey(self::RULE_CLASS, $file, $function, $line);
				}

				foreach($cells as [$cellFunction, $cellLine]) {
					$this->addFoundKey(self::RULE_CELL, $file, $cellFunction, $cellLine);
				}

			}

			foreach(self::findSortingTables($tokens) as [$function, $line]) {
				$this->addFoundKey(self::RULE_TABLE, $file, $function, $line);
			}

		}

	}

	/**
	 * Le jeton à `$position` appelle-t-il un lien de tri : `linkSort`, `getSortLink` ou la closure `$sort(` ?
	 */
	private static function isSortCall(array $tokens, int $position): bool {

		$token = $tokens[$position];

		return (
			($token[0] === T_STRING and in_array($token[1], self::SORT_CALLS, TRUE)) or
			($token[0] === T_VARIABLE and $token[1] === '$sort' and ($tokens[$position + 1][0] ?? NULL) === '(')
		);

	}

	private static function isString(array $token): bool {
		return in_array($token[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML], TRUE);
	}

	private static function getFunctionAt(array $tokens, array $functions, int $position): string {

		$name = '{fichier}';

		foreach($functions as [$start, $end]) {
			if($position > $start and $position < $end) {
				$name = self::getFunctionName($tokens, $start);
			}
		}

		return $name;

	}

	private static function hasStack(array $tokens): bool {

		foreach($tokens as $token) {
			if(self::isString($token) and preg_match('/(?<![\w-])util-table-stack(?![\w-])/', $token[1]) === 1) {
				return TRUE;
			}
		}

		return FALSE;

	}

	/**
	 * Les cellules de l'en-tête qui s'ouvre avant `$after` posent-elles un lien de tri ? La région s'arrête quand les
	 * `<div` se referment.
	 */
	private static function regionSorts(array $tokens, int $after, int $balance): bool {

		for($position = $after; $position < count($tokens); $position++) {

			$token = $tokens[$position];

			if(self::isSortCall($tokens, $position)) {
				return TRUE;
			}

			if(self::isString($token)) {

				$balance += preg_match_all('/<div(?![\w-])/', $token[1]) - substr_count($token[1], '</div>');

				if($balance <= 0) {
					return FALSE;
				}

			}

		}

		return FALSE;

	}

	private static function hasSortClass(array $tokens): bool {

		foreach($tokens as $token) {
			if(self::isString($token) and preg_match('/(?<![\w-])util-table-stack-sort(?![\w-])/', $token[1]) === 1) {
				return TRUE;
			}
		}

		return FALSE;

	}

	/**
	 * Les en-têtes qui trient : pour chacun, la fonction, la ligne, si le fichier écrit `util-table-stack-sort`, et ses
	 * cellules muettes (fonction et ligne).
	 *
	 * @return array<array{string, int, bool, array}>
	 */
	private static function findHeads(array $tokens): array {

		$functions = self::getFunctions($tokens);
		$hasSortClass = self::hasSortClass($tokens);
		$hasStack = self::hasStack($tokens);
		$found = [];
		$headFunctions = [];

		foreach($tokens as $position => $token) {

			if(self::isString($token) === FALSE or preg_match('/util-table-head(?![\w-])/', $token[1]) !== 1) {
				continue;
			}

			// L'instruction qui ouvre l'en-tête dit « Trier par » : seul cet en-tête est une rangée de tris.
			$end = $position;
			$sorts = FALSE;
			$open = 0;

			for($next = $position; $next < count($tokens) and $tokens[$next][0] !== ';'; $next++) {
				$end = $next;
				if(self::isString($tokens[$next])) {
					$open += preg_match_all('/<div(?![\w-])/', $tokens[$next][1]) - substr_count($tokens[$next][1], '</div>');
					$sorts = ($sorts or str_contains($tokens[$next][1], 'Trier par'));
				}
			}

			// Un en-tête que la même instruction referme n'a pas de cellules à lire.
			if($open <= 0) {

				for($next = $position; $next <= $end and $sorts === FALSE and $hasStack; $next++) {
					$sorts = self::isSortCall($tokens, $next);
				}

				if($sorts) {
					$found[] = [self::getFunctionAt($tokens, $functions, $position), $token[2], $hasSortClass, []];
				}

				continue;

			}

			// Ou ses cellules posent des liens de tri, dans un fichier qui écrit une util-table-stack : une liste en div
			// qui trie sans le dire à la rangée de tris.
			if($sorts === FALSE and $hasStack and self::regionSorts($tokens, $end + 1, $open)) {
				$sorts = TRUE;
			}

			if($sorts === FALSE) {
				continue;
			}

			$function = self::getFunctionAt($tokens, $functions, $position);
			$headFunctions[$function] = TRUE;
			$cells = self::getMuteCells($tokens, $functions, $position, $end + 1, TRUE);

			$found[] = [$function, $token[2], $hasSortClass, $cells];

		}

		if($found === []) {
			return [];
		}

		// Les fonctions qui rendent les cellules d'un en-tête (`getTableHead()`), hors de celle qui l'ouvre.
		foreach($functions as [$start, $end]) {

			$name = self::getFunctionName($tokens, $start);

			if(isset($headFunctions[$name]) or preg_match('/head$/i', $name) !== 1) {
				continue;
			}

			$sorts = FALSE;

			for($position = $start; $position < $end; $position++) {
				if(self::isSortCall($tokens, $position)) {
					$sorts = TRUE;
					break;
				}
			}

			if($sorts === FALSE) {
				continue;
			}

			$cells = self::getMuteCells($tokens, $functions, $start, $start + 1, FALSE, $end);

			if($cells !== []) {
				$found[] = [$name, $tokens[$start][2], TRUE, $cells];
			}

		}

		return $found;

	}

	/**
	 * Les cellules `<div` filles de l'en-tête que la rangée de tris ne sait pas lire : ni triées, ni cachées en cartes.
	 * Dans l'en-tête ouvert par l'instruction (`$bounded`), la région s'arrête quand les `<div` se referment ; dans une
	 * fonction de cellules, elle court jusqu'à la fin du corps.
	 *
	 * @return array<array{string, int}>
	 */
	private static function getMuteCells(array $tokens, array $functions, int $from, int $after, bool $bounded, ?int $until = NULL): array {

		$until ??= count($tokens);
		// L'instruction d'ouverture a déjà ouvert l'en-tête : ses propres `<div` ne sont pas des cellules.
		$balance = 1;
		$cells = [];
		$cell = NULL;

		for($position = $after; $position < $until; $position++) {

			$token = $tokens[$position];

			if(self::isString($token) === FALSE) {
				if($cell !== NULL and $token[0] !== T_WHITESPACE) {
					$cell['text'] .= ' '.$token[1];
				}
				continue;
			}

			$opens = preg_match_all('/<div(?![\w-])/', $token[1]);
			$closes = substr_count($token[1], '</div>');

			if($opens > 0 and $balance === 1) {
				$cells[] = $cell;
				$cell = ['text' => '', 'line' => $token[2], 'position' => $position];
			}

			if($cell !== NULL) {
				$cell['text'] .= ' '.$token[1];
			}

			$balance += $opens - $closes;

			if($bounded and $balance <= 0) {
				break;
			}

			if($balance < 1) {
				$balance = 1;
			}

		}

		$cells[] = $cell;
		$found = [];

		foreach($cells as $cell) {

			if($cell === NULL) {
				continue;
			}

			$sorts = preg_match('/linkSort|getSortLink|\$sort\s*\(|<a\s/', $cell['text']) === 1;
			$hidden = preg_match('/util-table-stack-table-only|hide-sm-down/', $cell['text']) === 1;

			if($sorts === FALSE and $hidden === FALSE) {
				$found[] = [self::getFunctionAt($tokens, $functions, $cell['position']), $cell['line']];
			}

		}

		return $found;

	}

	/**
	 * Les fonctions qui écrivent un `<thead` dont une cellule trie, quand la table qui le porte est une util-table-stack :
	 * la fonction écrit elle-même la `<table class="… util-table-stack …">`, ou une autre fonction du fichier l'écrit
	 * et la même fonction appelante les rend toutes deux (`getListTable()` et `getListTableHead()`).
	 *
	 * @return array<array{string, int}>
	 */
	private static function findSortingTables(array $tokens): array {

		$heads = [];
		$tables = [];
		$own = [];
		$calls = [];

		foreach(self::getFunctions($tokens) as [$start, $end]) {

			$name = self::getFunctionName($tokens, $start);
			$thead = NULL;
			$sorts = FALSE;

			for($position = $start; $position < $end; $position++) {

				$token = $tokens[$position];

				if(self::isString($token) and str_contains($token[1], '<thead')) {
					$thead ??= $token[2];
				}

				if(self::isString($token) and str_contains($token[1], '<table')) {
					$own[$name] = TRUE;
				}

				if(self::isString($token) and str_contains($token[1], '<table') and preg_match('/(?<![\w-])util-table-stack(?![\w-])/', $token[1]) === 1) {
					$tables[$name] = TRUE;
				}

				if(self::isSortCall($tokens, $position)) {
					$sorts = TRUE;
				}

				if($token[0] === T_STRING and ($tokens[$position + 1][0] ?? NULL) === '(' and in_array(($tokens[$position - 1][0] ?? NULL), [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON], TRUE)) {
					$calls[$name][$token[1]] = TRUE;
				}

			}

			if($thead !== NULL and $sorts) {
				$heads[$name] = $thead;
			}

		}

		$found = [];

		foreach($heads as $head => $line) {

			// Une fonction qui écrit sa table la juge seule, sans chercher celle d'une fonction voisine.
			if(isset($own[$head])) {

				if(isset($tables[$head])) {
					$found[] = [$head, $line];
				}

				continue;

			}

			foreach($calls as $caller => $called) {

				if(isset($called[$head]) and array_intersect_key($called, $tables) !== []) {
					$found[] = [$head, $line];
					break;
				}

			}

		}

		return $found;

	}

	public function testDetector(): void {

		$tokens = \dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			class A {
				public function getList() {
					$h = '<div class="util-table util-table-stack util-table-stack-sort">';
					$h .= '<div class="util-table-head" data-label="'.s("Trier par").'">';
						$h .= '<div>'.$search->linkSort('name', 'Nom').'</div>';
						$h .= '<div class="util-table-stack-table-only"></div>';
						$h .= '<div class="hide-sm-down">Niveau</div>';
						$h .= '<div class="text-end">Gestes</div>';
						$h .= '<div>';
							$h .= $search->linkSort('date', 'Date');
						$h .= '</div>';
					$h .= '</div>';
					$h .= '<div class="util-table-row"><div>Ligne</div></div>';
				}
				public function getPlain() {
					$h = '<div class="util-table-head"><div>Nom</div></div>';
				}
				public function getHead() {
					return match($column) {
						'a' => '<div>'.$search->linkSort('a', 'A').'</div>',
						'b' => '<div>'.s("Projets").'</div>',
						'c' => '<div class="hide-sm-down">'.s("Niveau").'</div>',
					};
				}
				public function getTable() {
					$h = '<table class="tr-even util-table-stack util-list-cards">';
					$h .= '<thead><tr><th>'.$search->linkSort('name', 'Nom').'</th></tr></thead>';
				}
				public function getBare() {
					$h = '<div class="util-table util-table-stack">';
					$h .= '<div class="util-table-head">';
						$h .= '<div>'.$search->linkSort('name', 'Nom').'</div>';
					$h .= '</div>';
				}
				public function getClosed() {
					$h = '<div class="util-table-head" data-label="'.s("Trier par").'"><div>Nom</div></div>';
					$h = '<div class="util-table-head"><div>'.$search->linkSort('name', 'Nom').'</div></div>';
					$h = '<div class="util-table-head"><div>Nom</div></div>';
				}
				public function getOwn() {
					$h = '<table class="tr-even">';
					$h .= '<thead><tr><th>'.$search->linkSort('name', 'Nom').'</th></tr></thead>';
				}
			}
			PHP);

		$this->assertEquals(FALSE, self::hasSortClass(\dev\SentinelLib::getTokens('<?php $h = \'<div class="util-table-stack util-table-stack-line">\';')));
		$this->assertEquals(TRUE, self::hasSortClass($tokens));

		$heads = self::findHeads($tokens);

		$this->assertEquals([['getList', 5, TRUE, [['getList', 9]]], ['getBare', 32, TRUE, []], ['getClosed', 37, TRUE, []], ['getClosed', 38, TRUE, []], ['getHead', 19, TRUE, [['getHead', 22]]]], array_map(fn($head) => array_slice($head, 0, 4), $heads));
		$this->assertEquals([['getTable', 28]], self::findSortingTables($tokens));

	}

	public function testSortClass(): void {

		$this->assertDeclared(self::RULE_CLASS, self::DECLARED_CLASS, 'en-tête qui trie dans un fichier sans util-table-stack-sort (le code fait foi : poser util-table-stack-sort et le data-label « Trier par » sur la liste, qui garde l\'en-tête en rangée de liens de tri au téléphone)');

	}

	public function testSortCell(): void {

		$this->assertDeclared(self::RULE_CELL, self::DECLARED_CELL, 'cellule d\'un en-tête qui trie, ni triée ni cachée en cartes (le code fait foi : poser util-table-stack-table-only ou hide-sm-down sur la cellule qui ne trie pas, ou y poser son lien de tri)');

	}

	public function testSortTable(): void {

		$this->assertDeclared(self::RULE_TABLE, self::DECLARED_TABLE, 'thead qui trie dans une table util-table-stack, dont le tri disparaît au téléphone (le code fait foi : un en-tête en div util-table-head qui porte util-table-stack-sort, ou déclarer dans DECLARED_TABLE, avec sa raison, la liste qui garde son tri au bureau)');

	}

}
?>
