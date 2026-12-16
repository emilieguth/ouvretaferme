<?php
namespace design;

/**
 * Test-sentinelle : deux rangs d'une liste se séparent. Une table `util-table-stack` ou `util-list-cards`
 * porte au bureau, sur ses rangs, soit le filet de rang du socle, soit des bandes que rien n'annule.
 *
 * La règle vient du lot bordures-de-rang du 2026-12-01 : la liste des clients portait `tr-even` et
 * `util-list-cards-surface`, la variante pose les deux bandes sur la même couleur, et rien ne posait de
 * filet à leur place. Ses rangs ne se séparaient plus, dans aucun navigateur, alors que les factures, de
 * la même forme, gardaient un trait par leurs groupes `tbody-group-sub`.
 *
 * Les deux moyens se lisent dans les feuilles du socle, pas dans ce test, chacun avec les classes qu'il
 * exclut (`:not()`) :
 * - le filet, les classes de table que vise la règle de `reboot.css` qui pose `border-top:
 *   var(--table-row-rule)` hors de toute media query (`tr-bordered`, `util-list-cards-surface`, hors
 *   `util-table-stack`) ;
 * - les bandes, les classes de table que vise la règle de bande paire de `reboot.css` (`tr-even`,
 *   `tbody-even`, et toute `util-table-stack` qui ne porte pas `tbody-even`), annulées par une règle de
 *   `component.css`, hors de toute media query, dont le sélecteur n'est qu'une suite de classes et de
 *   `:not()` et qui pose `--background-odd` et `--background-even` sur la même valeur
 *   (`.util-list-cards.util-list-cards-surface:not(.util-table-stack)`).
 * Une variante qui annule les bandes sans recevoir le filet rend donc rouge toute liste qui la porte.
 *
 * Le relevé lit les fichiers PHP suivis par git, hors tests, page du design system comprise, et prend
 * chaque `<table class="…">` écrit dans une chaîne dont la classe nomme `util-table-stack` ou
 * `util-list-cards`. Chaque cas se nomme par `chemin:fonction`.
 *
 * Une seconde règle tient en cliquet les classes de séparation qu'une util-table-stack porte sans
 * effet depuis le lot tableaux-alternance du 2026-12-01 : elle alterne sans classe, donc `tr-even` et
 * `util-table-even` n'y changent rien, et prend au bureau son propre filet, plus clair que celui de rang,
 * et en cartes celui de la carte, donc `tr-bordered` et `util-table-bordered` n'y servent plus. Chaque liste de classes écrite dans une
 * chaîne (un attribut `class="…"`, ou une chaîne entière sans attribut, comme `$class = '…'`) qui nomme
 * `util-table-stack` sans `tbody-even` et l'une de ces quatre classes compte, par fichier, hors page du
 * design system et hors tests.
 *
 * Ce qu'elle ne voit pas, et qui reste à la relecture :
 * - une classe passée par une variable ou par un argument (`getStack()`), et la part calculée d'une
 *   classe en partie littérale, dont seuls les mots écrits se lisent ; pour le cliquet, une classe de
 *   séparation ajoutée par une concaténation (`$class .= ' tr-even'`) ;
 * - le trait d'un groupe `tbody-group-sub`, exprès : un groupe dépend des données, et une liste sans
 *   groupe, triée ou filtrée autrement, retombe sans séparation ;
 * - le téléphone, où le bloc des listes empilées trace son propre trait entre les cartes ;
 * - un second cas dans une fonction déjà déclarée, que sa clé couvre.
 * - un filet posé sur la tête seule d'une table (`table.x > thead`) compte comme un filet de rang, le lecteur
 *   ne regardant que la classe de table qui porte le jeton ;
 * - une annulation des bandes écrite ailleurs que dans component.css, ou sous la forme
 *   `--background-even: var(--background-odd)`, qui ne vaut aujourd'hui que sous une media query.
 *
 * Lancement : dev/test package=design file=RowSeparationSentinel
 */
class RowSeparationSentinelTest extends \dev\SentinelTest {

	const RULE = 'rowSeparation';
	const RULE_IDLE = 'idleSeparationClass';

	const RULE_SHEET = 'main/main/static/css/reboot.css';
	const BAND_SHEET = 'main/main/static/css/component.css';

	const IDLE_CLASSES = ['tr-even', 'util-table-even', 'tr-bordered', 'util-table-bordered'];

	const DECLARED = [];

	// Relevé du 2026-12-01, repris sur origin/main le 2026-12-02 : 100 listes dans 64 fichiers, que leur package retire
	// quand il retouche le tableau.
	const DECLARED_IDLE = [
		'accounting/bank/ui/Cashflow.u.php' => 2,
		'accounting/cash/ui/Cash.u.php' => 1,
		'accounting/fees/ui/Fees.u.php' => 4,
		'accounting/financialYear/ui/ClosingSelection.u.php' => 1,
		'accounting/financialYear/ui/ClosingSelfConsumption.u.php' => 1,
		'accounting/financialYear/ui/FinancialYear.u.php' => 2,
		'accounting/financialYear/ui/Import.u.php' => 1,
		'accounting/invoicing/ui/Invoicing.u.php' => 1,
		'accounting/invoicing/ui/Line.u.php' => 1,
		'accounting/preaccounting/ui/Reconciliate.u.php' => 1,
		'accounting/proof/ui/Proof.u.php' => 3,
		'accounting/vat/ui/DeclarationPurchase.u.php' => 3,
		'base/hr/ui/Absence.u.php' => 1,
		'base/hr/ui/Recap.u.php' => 1,
		'base/hr/ui/Teammate.u.php' => 2,
		'base/network/ui/Person.u.php' => 1,
		'base/network/ui/Producer.u.php' => 1,
		'base/structure/ui/Invite.u.php' => 1,
		'base/structure/ui/StructureCommunity.u.php' => 2,
		'base/user/ui/UserSession.u.php' => 2,
		'commercialisation/amap/ui/Contract.u.php' => 4,
		'commercialisation/amap/ui/Customer.u.php' => 3,
		'commercialisation/amap/ui/CustomerLink.u.php' => 1,
		'commercialisation/amap/ui/Duty.u.php' => 1,
		'commercialisation/amap/ui/Membership.u.php' => 1,
		'commercialisation/amap/ui/MembershipRequest.u.php' => 1,
		'commercialisation/amap/ui/Referent.u.php' => 2,
		'commercialisation/amap/ui/Sheet.u.php' => 1,
		'commercialisation/amap/ui/SubscriptionPayment.u.php' => 3,
		'commercialisation/amap/ui/Volunteer.u.php' => 3,
		'commercialisation/amap/ui/Wallet.u.php' => 2,
		'commercialisation/external/ui/Document.u.php' => 3,
		'commercialisation/external/ui/Line.u.php' => 2,
		'commercialisation/pass/ui/Delivery.u.php' => 1,
		'commercialisation/pass/ui/Offer.u.php' => 2,
		'commercialisation/quotation/ui/Collect.u.php' => 3,
		'commercialisation/quotation/ui/Community.u.php' => 3,
		'commercialisation/quotation/ui/Contribute.u.php' => 1,
		'commercialisation/quotation/ui/Public.u.php' => 1,
		'commercialisation/selling/ui/Campaign.u.php' => 1,
		'commercialisation/selling/ui/Csv.u.php' => 1,
		'commercialisation/selling/ui/Customer.u.php' => 1,
		'commercialisation/selling/ui/Invoice.u.php' => 2,
		'commercialisation/selling/ui/Stall.u.php' => 1,
		'community/moderation/ui/Moderation.u.php' => 1,
		'community/forum/ui/Topic.u.php' => 1,
		'framework/api/ui/Admin.u.php' => 2,
		'framework/api/ui/ClientRequest.u.php' => 1,
		'main/learning/ui/Course.u.php' => 1,
		'main/learning/ui/DateEnrollment.u.php' => 1,
		'main/learning/ui/DateUpcoming.u.php' => 1,
		'main/learning/ui/Enrollment.u.php' => 1,
		'main/learning/ui/EnrollmentQuestion.u.php' => 1,
		'main/learning/ui/Progress.u.php' => 2,
		'main/main/ui/Csv.u.php' => 1,
		'main/presentation/ui/Disclosure.u.php' => 1,
		'main/website/ui/Manage.u.php' => 2,
		'production/aid/ui/Aid.u.php' => 1,
		'production/plant/ui/CommunityHome.u.php' => 1,
		'production/plant/ui/Forecast.u.php' => 1,
		'production/series/ui/Nursery.u.php' => 1,
	];

	private array $rules = [];
	private array $bands = [];
	private array $cancels = [];

	public function init() {

		$sheet = file_get_contents(\dev\SentinelLib::getRoot().'/'.self::RULE_SHEET);

		$this->rules = self::readRuleClasses($sheet);
		$this->bands = self::readBandClasses($sheet);
		$this->cancels = self::readBandCancels(file_get_contents(\dev\SentinelLib::getRoot().'/'.self::BAND_SHEET));

		foreach($this->getPhpTokens(['util-table-stack', 'util-list-cards']) as $file => $tokens) {

			if(str_ends_with($file, '.t.php')) {
				continue;
			}

			foreach(self::findTables($tokens) as [$function, $line, $classes]) {

				if(self::isSeparated($classes, $this->rules, $this->bands, $this->cancels) === FALSE) {
					$this->addFoundKey(self::RULE, $file, $function, $line);
				}

			}

			if(str_starts_with($file, 'main/design/') === FALSE) {
				$this->addFound(self::RULE_IDLE, $file, self::findIdleClasses($tokens));
			}

		}

	}

	/**
	 * Les classes de table que vise le filet de rang : chaque table écrite `table.x`, `table:is(.x, .y)` ou
	 * `table.x:not(.z)` dans le sélecteur d'une règle hors media query qui pose `border-top:
	 * var(--table-row-rule)`, avec les classes qu'elle exclut.
	 *
	 * @return array<array{string[], string[]}>
	 */
	private static function readRuleClasses(string $css): array {

		$classes = [];

		foreach(\dev\CssLib::parse($css) as $row) {

			if($row['media'] !== '' or $row['property'] !== 'border-top' or str_contains($row['value'], 'var(--table-row-rule') === FALSE) {
				continue;
			}

			$classes = array_merge($classes, self::readTables($row['selector']));

		}

		return array_values(array_unique($classes, SORT_REGULAR));

	}

	/**
	 * Les classes de table que vise la bande paire : chaque table du sélecteur d'une règle hors media query
	 * qui pose `background-color: var(--background-even)` sur un rang compté par `nth-child(even …)`, avec
	 * les classes qu'elle exclut.
	 *
	 * @return array<array{string[], string[]}>
	 */
	private static function readBandClasses(string $css): array {

		$classes = [];

		foreach(\dev\CssLib::parse($css) as $row) {

			if($row['media'] !== '' or $row['property'] !== 'background-color' or $row['value'] !== 'var(--background-even)') {
				continue;
			}

			foreach(\dev\CssLib::split($row['selector']) as $selector) {
				if(str_contains($selector, 'nth-child(even')) {
					$classes = array_merge($classes, self::readTables($selector));
				}
			}

		}

		return array_values(array_unique($classes, SORT_REGULAR));

	}

	/**
	 * Chaque table d'un sélecteur, en autant de cas que ses `:is()` et ses `:where()` en ouvrent :
	 * `table:is(.a, :where(.b:not(.c)))` donne `[['a'], []]` et `[['b'], ['c']]`.
	 *
	 * @return array<array{string[], string[]}>
	 */
	private static function readTables(string $selector): array {

		$tables = [];

		preg_match_all('/(?<![\w-])table(?=[.:])/', $selector, $matches, PREG_OFFSET_CAPTURE);

		foreach($matches[0] as [, $offset]) {

			$depth = 0;
			$end = $offset;

			while($end < strlen($selector)) {

				$character = $selector[$end];

				if($character === '(') {
					$depth++;
				} else if($character === ')') {
					if($depth === 0) {
						break;
					}
					$depth--;
				} else if($depth === 0 and (ctype_space($character) or in_array($character, ['>', '+', '~', ','], TRUE))) {
					break;
				}

				$end++;

			}

			$tables = array_merge($tables, self::readCompound(substr($selector, $offset, $end - $offset)));

		}

		return $tables;

	}

	/**
	 * @return array<array{string[], string[]}>
	 */
	private static function readCompound(string $compound): array {

		$required = [];
		$excluded = [];
		$cases = [[[], []]];
		$position = 0;

		while($position < strlen($compound)) {

			if(preg_match('/\G\.([\w-]+)/', $compound, $match, 0, $position) === 1) {
				$required[] = $match[1];
				$position += strlen($match[0]);
				continue;
			}

			if(preg_match('/\G:(is|where|not)\(/', $compound, $match, 0, $position) === 1) {

				$start = $position + strlen($match[0]);
				$depth = 1;
				$end = $start;

				while($end < strlen($compound) and $depth > 0) {
					$depth += match($compound[$end]) {
						'(' => 1,
						')' => -1,
						default => 0,
					};
					$end++;
				}

				$inner = substr($compound, $start, $end - $start - 1);
				$position = $end;

				if($match[1] === 'not') {
					preg_match_all('/\.([\w-]+)/', $inner, $names);
					$excluded = array_merge($excluded, $names[1]);
					continue;
				}

				$combined = [];

				foreach($cases as [$caseRequired, $caseExcluded]) {
					foreach(\dev\CssLib::split($inner) as $part) {
						foreach(self::readCompound($part) as [$partRequired, $partExcluded]) {
							$combined[] = [array_merge($caseRequired, $partRequired), array_merge($caseExcluded, $partExcluded)];
						}
					}
				}

				$cases = $combined;
				continue;

			}

			$position++;

		}

		return array_map(fn(array $case) => [
			array_values(array_unique(array_merge($required, $case[0]))),
			array_values(array_unique(array_merge($excluded, $case[1]))),
		], $cases);

	}

	/**
	 * Les suites de classes qui annulent les bandes : une règle hors media query, dont le sélecteur n'est
	 * qu'une suite de classes et de `:not()`, qui pose les deux jetons de bande sur la même valeur, avec les
	 * classes qu'elle exclut.
	 *
	 * @return array<array{string[], string[]}>
	 */
	private static function readBandCancels(string $css): array {

		$cancels = [];

		foreach(\dev\CssLib::parseRules($css) as $rule) {

			if($rule['media'] !== '') {
				continue;
			}

			$values = [];

			foreach($rule['declarations'] as [$property, $value]) {
				$values[$property] = $value;
			}

			if(isset($values['--background-odd'], $values['--background-even']) === FALSE or $values['--background-odd'] !== $values['--background-even']) {
				continue;
			}

			foreach($rule['selectors'] as $selector) {
				if(preg_match('/^(\.[\w-]+)+(:not\(\.[\w-]+(,\s*\.[\w-]+)*\))*$/', $selector) === 1) {
					$cancels = array_merge($cancels, self::readCompound($selector));
				}
			}

		}

		return $cancels;

	}

	/**
	 * Chaque `<table class="…">` d'une chaîne dont la classe nomme `util-table-stack` ou `util-list-cards`,
	 * par la fonction de premier niveau qui le porte, sa ligne et les mots écrits de sa classe. Une classe
	 * coupée par une concaténation ne donne que ses mots écrits.
	 *
	 * @return array<array{string, int, string[]}>
	 */
	private static function findTables(array $tokens): array {

		$functions = self::getFunctions($tokens);
		$found = [];

		foreach($tokens as $position => $token) {

			if(in_array($token[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML], TRUE) === FALSE) {
				continue;
			}

			preg_match_all('/<table\b[^>]*?\bclass=\\\\?"([^"\\\\]*)/', $token[1], $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

			foreach($matches as $match) {

				preg_match_all('/(?<![\w-])[a-z][a-z0-9-]*(?![\w-])/', $match[1][0], $words);
				$classes = $words[0];

				if(array_intersect($classes, ['util-table-stack', 'util-list-cards']) === []) {
					continue;
				}

				$function = '{fichier}';

				foreach($functions as [$start, $end]) {
					if($position > $start and $position < $end) {
						$function = self::getFunctionName($tokens, $start);
					}
				}

				$found[] = [$function, $token[2] + substr_count($token[1], "\n", 0, $match[0][1]), $classes];

			}

		}

		return $found;

	}

	/**
	 * Les lignes des listes de classes d'une util-table-stack sans tbody-even qui portent une classe de
	 * séparation sans effet : un attribut `class="…"` d'une chaîne, ou une chaîne entière sans attribut.
	 *
	 * @return int[]
	 */
	private static function findIdleClasses(array $tokens): array {

		$lines = [];

		foreach($tokens as $token) {

			if(in_array($token[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML], TRUE) === FALSE) {
				continue;
			}

			if(preg_match_all('/\bclass=\\\\?"([^"\\\\]*)/', $token[1], $matches, PREG_OFFSET_CAPTURE) > 0) {
				$lists = array_map(fn(array $match) => [$match[0], substr_count($token[1], "\n", 0, $match[1])], $matches[1]);
			} else if($token[0] === T_CONSTANT_ENCAPSED_STRING) {
				$lists = [[$token[1], 0]];
			} else {
				continue;
			}

			foreach($lists as [$list, $offset]) {

				preg_match_all('/(?<![\w-])[a-z][a-z0-9-]*(?![\w-])/', $list, $words);

				if(
					in_array('util-table-stack', $words[0], TRUE) and
					in_array('tbody-even', $words[0], TRUE) === FALSE and
					array_intersect($words[0], self::IDLE_CLASSES) !== []
				) {
					$lines[] = $token[2] + $offset;
				}

			}

		}

		return $lines;

	}

	/**
	 * @param array<array{string[], string[]}> $rules
	 * @param array<array{string[], string[]}> $bands
	 * @param array<array{string[], string[]}> $cancels
	 */
	private static function isSeparated(array $classes, array $rules, array $bands, array $cancels): bool {

		$applies = fn(array $case) => (array_diff($case[0], $classes) === [] and array_intersect($case[1], $classes) === []);

		if(array_filter($rules, $applies) !== []) {
			return TRUE;
		}

		if(array_filter($bands, $applies) === []) {
			return FALSE;
		}

		return (array_filter($cancels, $applies) === []);

	}

	public function testReaders(): void {

		$css = <<<'CSS'
			:where(
				table:is(.tr-bordered, .list-surface):not(.stack) > tbody > tr ~ tr > *,
				table.tr-ruled > tbody > tr ~ tr > *,
				tbody.tbody-group-sub > tr ~ tr > *
			) {
				border-top: var(--table-row-rule);
			}
			@media (max-width: 767px) {
				table.tr-phone > tbody > tr ~ tr > * { border-top: var(--table-row-rule); }
			}
			table.tr-dashed > tbody > tr ~ tr > * { border-bottom: var(--table-row-rule); }
			table:is(.tr-even, :where(.stack:not(.tbody-even))) tbody tr:nth-child(even of tr:not(.tr-title)) > *,
			table.tbody-even > tbody:nth-child(even of tbody) > tr > * {
				background-color: var(--background-even);
			}
			table.tr-odd tbody tr:nth-child(odd) > * { background-color: var(--background-even); }
			.list.list-surface:not(.stack) { --background-odd: var(--surface); --background-even: var(--surface); }
			.list.list-tinted { --background-odd: var(--surface); --background-even: var(--tint); }
			.list.list-half { --background-even: var(--background-odd); }
			table.list-table { --background-odd: red; --background-even: red; }
			@media (max-width: 767px) {
				.list-phone { --background-odd: red; --background-even: red; }
			}
			CSS;

		$this->assertEquals([[['tr-bordered'], ['stack']], [['list-surface'], ['stack']], [['tr-ruled'], []]], self::readRuleClasses($css));
		$this->assertEquals([[['tr-even'], []], [['stack'], ['tbody-even']], [['tbody-even'], []]], self::readBandClasses($css));
		$this->assertEquals([[['list', 'list-surface'], ['stack']]], self::readBandCancels($css));

		// Sur les feuilles du socle, un lecteur qui ne trouve rien rendrait toute liste rouge ou toute bande verte
		$this->assertTrue(in_array([['tr-bordered'], ['util-table-stack']], $this->rules, TRUE), 'le filet de rang de '.self::RULE_SHEET.' ne se lit plus (règle border-top: var(--table-row-rule) sur table.tr-bordered:not(.util-table-stack) introuvable) : la sentinelle ne sait plus quelles listes il sépare');
		$this->assertTrue(in_array([['util-table-stack'], ['tbody-even']], $this->bands, TRUE), 'la bande d\'une util-table-stack ne se lit plus dans '.self::RULE_SHEET.' (règle background-color: var(--background-even) sur nth-child(even …) introuvable) : la sentinelle ne sait plus quelles listes alternent');
		$this->assertTrue($this->cancels !== [], 'aucune annulation des bandes lue dans '.self::BAND_SHEET.' : si util-list-cards-surface ne pose plus les deux jetons de bande sur la même valeur, retirer ce contrôle, sinon réparer le lecteur');

	}

	public function testDetector(): void {

		$tokens = \dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			class A {
				public function getBare() {
					$h = '<table class="util-list-cards">';
				}
				public function getCancelled() {
					$h = '<table class="tr-even util-list-cards list list-surface" data-batch="#b">';
				}
				public function getPartial() {
					$h = '<table class="tr-even util-list-cards list list-surface'.($x ? ' y' : '').'">';
				}
				public function getBordered() {
					$h = '<table class="tr-bordered util-list-cards list list-surface">';
				}
				public function getBand() {
					$h = '<table class="tbody-even util-list-cards list">';
					$h = "<table class=\"tr-even util-list-cards {$class}\">";
				}
				public function getStack() {
					$h = '<table class="util-table-stack util-list-cards list list-surface">';
				}
				public function getOther() {
					$h = '<table class="tr-hover">';
					$h = '<div class="util-table util-table-stack">';
					$h = '<table class="util-table-stack-line">';
				}
			}
			?>
			<table class="util-list-cards"></table>
			PHP);

		$rules = [[['tr-bordered'], ['util-table-stack']]];
		$bands = [[['tr-even'], []], [['util-table-stack'], ['tbody-even']], [['tbody-even'], []]];
		$cancels = [[['list', 'list-surface'], ['util-table-stack']]];

		$refused = [];

		foreach(self::findTables($tokens) as [$function, $line, $classes]) {
			if(self::isSeparated($classes, $rules, $bands, $cancels) === FALSE) {
				$refused[] = [$function, $line];
			}
		}

		$this->assertEquals([['getBare', 4], ['getCancelled', 7], ['getPartial', 10], ['{fichier}', 29]], $refused);

		// La même liste, la variante de surface recevant le filet, n'est plus refusée
		$this->assertTrue(self::isSeparated(['tr-even', 'util-list-cards', 'list', 'list-surface'], [[['tr-bordered'], []], [['list-surface'], []]], $bands, $cancels));

		// Une util-table-stack qui porte tr-bordered ne reçoit pas le filet, mais ses bandes la séparent
		$this->assertTrue(self::isSeparated(['tr-bordered', 'util-table-stack'], $rules, $bands, $cancels));
		$this->assertFalse(self::isSeparated(['tr-bordered', 'util-table-stack'], $rules, [], $cancels));

	}

	public function testIdleDetector(): void {

		$tokens = \dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			$h = '<table class="tr-even util-table-stack">';
			$h = '<div class="util-table util-table-stack util-table-even util-table-bordered">';
			$h = '<table class="tbody-even util-table-stack tr-bordered">';
			$h = '<table class="tr-even util-table-stack-line">';
			$class = 'util-table util-table-stack util-table-even';
			$class = 'util-table util-table-stack';
			$h = "<table class=\"tr-bordered util-table-stack {$class}\">";
			$h = '<div><table class="util-table-stack">
				<table class="util-table-stack tr-even">';
			PHP);

		$this->assertEquals([2, 3, 6, 8, 10], self::findIdleClasses($tokens));

	}

	public function testIdleSeparationClass(): void {

		$this->assertRatchet(self::RULE_IDLE, self::DECLARED_IDLE, 'classe de séparation sans effet sur une util-table-stack (le code fait foi : une util-table-stack alterne au bureau sans classe, y prend son propre filet et celui de la carte au téléphone ; retirer tr-even, util-table-even, tr-bordered ou util-table-bordered de la liste, sauf tbody-even qui compte les tbody ; un fichier neuf ne se déclare pas, et un fichier déjà déclaré ne monte pas)');

	}

	public function testRowSeparation(): void {

		$this->assertDeclared(self::RULE, self::DECLARED, 'liste util-table-stack ou util-list-cards dont deux rangs ne se séparent pas (le code fait foi : poser sur la table tr-even, ou tr-bordered quand une variante retire les bandes, ou faire recevoir le filet de rang de '.self::RULE_SHEET.' à la variante qui les retire ; déclarer dans DECLARED, avec sa raison, une table qu\'une feuille sépare autrement ou dont le séparateur attend une décision nommée)');

	}

}
?>
