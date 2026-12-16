<?php
namespace design;

/**
 * Test-sentinelle : un bouton qui n'a qu'une icône porte `btn-only-icon`, et lui seul, et un nom
 * qu'un lecteur d'écran lit à la place de l'icône.
 *
 * Un `.btn` à libellé prend une marge latérale de 0,75em (`component.css`, règle `.btn`), qui
 * élargirait une icône seule en ovale : `btn-only-icon` lui rend la marge carrée. La classe
 * s'oublie dans les deux sens, une icône seule qui devient ovale, un libellé qui se serre sur une
 * marge d'icône, et rien à l'écran ne le signale ailleurs que sur le bouton fautif.
 *
 * Le relevé lit les jetons des fichiers PHP suivis par git. Un bouton est une balise `<a` ou
 * `<button` ouverte dans une chaîne, dont l'attribut `class` porte le mot `btn`. Il n'a qu'une
 * icône quand rien d'autre qu'un seul appel `Asset::icon(…)` ne sépare la balise de sa fermeture,
 * hormis les `.`, les `;` et les `$h .=` d'une écriture en plusieurs instructions. Un seul
 * `<span class="util-icon-name">…</span>` après l'icône, son nom lu par un lecteur d'écran et masqué à l'œil,
 * la laisse icône seule ; tout autre élément, un second `span` compris, en fait un bouton à libellé. Un bouton de menu
 * (`dropdown-toggle`) porte une flèche après son icône : il n'est pas une icône seule.
 *
 * Trois règles :
 * - `iconOnlyUnmarked` : une icône seule sans `btn-only-icon`. Les nombres déclarés sont ceux des
 *   fichiers qu'une autre session tenait au moment de la pose, relevés sur `origin/main` par
 *   `git show origin/main:<chemin>` (31f9e3a9b), et ne peuvent que baisser.
 * - `iconOnlyMisplaced` : `btn-only-icon` dans un attribut de classe que la lecture ne reconnaît
 *   pas comme une icône seule. Un bouton rendu par `FormUi::button()` ou `submit()` reçoit sa
 *   classe dans un tableau d'attributs que la lecture ne suit pas : il se déclare par cas, sous le
 *   nom de son icône, avec sa raison. De même un `span` ou un `div` qui prend la forme d'un bouton dans un
 *   lien plus large que lui, la lecture ne lisant que `<a` et `<button`.
 * - `iconOnlyUnnamed` : une icône seule, menu compris, sans `<span class="util-icon-name">` après
 *   elle. Une icône ne dit rien à qui ne la voit pas, et le bouton n'a pas d'autre texte : le nom
 *   reprend un libellé que le dépôt donne déjà au geste. Les nombres déclarés sont ceux de
 *   `origin/main` à la pose (289d8e2a15), hors de `community/`, nommée par le même lot, et ne
 *   peuvent que baisser.
 *
 * Ce qu'elle ne voit pas, et qui reste à la relecture : un bouton écrit en JavaScript, une icône
 * seule rendue par `FormUi::button()` ou `submit()` sans la classe, un contenu passé par une
 * variable ou choisi par un ternaire, une balise écrite entre guillemets doubles, une classe
 * recomposée par concaténation avant d'être posée.
 *
 * Lancement : dev/test package=design file=IconOnlyButtonSentinel
 */
class IconOnlyButtonSentinelTest extends \dev\SentinelTest {

	const CLASS_NAME = 'btn-only-icon';

	/** L'ouverture du nom d'une icône seule, le seul élément admis après elle. */
	const NAME_OPENING = '<span class="util-icon-name">';

	/**
	 * Les icônes seules que la pose n'a pas marquées, dans des fichiers qu'une autre session tenait.
	 */
	const UNMARKED = [
		'commercialisation/selling/ui/Merchant.u.php' => 1,
		'production/planning/ui/TaskWeek.u.php' => 1,
	];

	/**
	 * Les icônes seules sans nom à la pose de `iconOnlyUnnamed`.
	 */
	const UNNAMED = [
		'accounting/asset/ui/Register.u.php' => 1,
		'accounting/bank/ui/Annotation.u.php' => 2,
		'accounting/company/ui/AccountingHelp.u.php' => 1,
		'accounting/financialYear/ui/Inventory.u.php' => 2,
		'accounting/financialYear/ui/ResultAllocation.u.php' => 2,
		'accounting/invoicing/ui/Admin.u.php' => 1,
		'accounting/journal/ui/JournalCode.u.php' => 1,
		'accounting/journal/ui/OperationWrite.u.php' => 5,
		'accounting/journal/ui/Pattern.u.php' => 1,
		'accounting/overview/ui/Common.u.php' => 1,
		'accounting/preaccounting/ui/Preaccounting.u.php' => 3,
		'accounting/thirdParty/ui/ThirdParty.u.php' => 2,
		'accounting/town/ui/Town.u.php' => 1,
		'base/block/ui/Block.u.php' => 8,
		'base/block/ui/BlockType.u.php' => 3,
		'base/hr/ui/Absence.u.php' => 3,
		'base/hr/ui/Recap.u.php' => 3,
		'base/hr/ui/Teammate.u.php' => 3,
		'base/mail/ui/Contact.u.php' => 1,
		'base/mail/ui/Header.u.php' => 1,
		'base/product/ui/Category.u.php' => 6,
		'base/product/ui/Header.u.php' => 1,
		'base/product/ui/Product.u.php' => 1,
		'base/product/ui/Stock.u.php' => 1,
		'base/product/ui/Unit.u.php' => 2,
		'base/scene/ui/Scene.u.php' => 2,
		'base/structure/ui/CommunityStart.u.php' => 1,
		'base/structure/ui/Configuration.u.php' => 1,
		'base/structure/ui/Member.u.php' => 1,
		'base/structure/view/community.v.php' => 1,
		'base/user/ui/User.u.php' => 1,
		'commercialisation/amap/ui/Configuration.u.php' => 2,
		'commercialisation/amap/ui/Customer.u.php' => 1,
		'commercialisation/catalog/ui/Offer.u.php' => 4,
		'commercialisation/external/ui/Document.u.php' => 1,
		'commercialisation/payment/ui/Method.u.php' => 2,
		'commercialisation/payment/ui/PaymentTransaction.u.php' => 2,
		'commercialisation/payment/ui/Wallet.u.php' => 1,
		'commercialisation/quotation/ui/Community.u.php' => 1,
		'commercialisation/quotation/ui/Sector.u.php' => 1,
		'commercialisation/quotation/ui/Suggestion.u.php' => 1,
		'commercialisation/selling/ui/Analyze.u.php' => 3,
		'commercialisation/selling/ui/Campaign.u.php' => 1,
		'commercialisation/selling/ui/Grid.u.php' => 2,
		'commercialisation/selling/ui/Header.u.php' => 2,
		'commercialisation/selling/ui/Invoice.u.php' => 1,
		'commercialisation/selling/ui/Item.u.php' => 3,
		'commercialisation/selling/ui/Market.u.php' => 5,
		'commercialisation/selling/ui/Merchant.u.php' => 1,
		'commercialisation/selling/ui/Sale.u.php' => 1,
		'commercialisation/selling/ui/Stall.u.php' => 3,
		'commercialisation/shop/ui/Date.u.php' => 1,
		'commercialisation/shop/ui/Department.u.php' => 6,
		'commercialisation/shop/ui/Share.u.php' => 2,
		'connector/pdp/ui/Address.u.php' => 1,
		'framework/editor/ui/Editor.u.php' => 1,
		'framework/util/ui/Form.u.php' => 4,
		'main/analyze/ui/Report.u.php' => 1,
		'main/design/ui/Design.u.php' => 36,
		'main/learning/ui/Catalog.u.php' => 3,
		'main/learning/ui/Course.u.php' => 1,
		'main/learning/ui/CourseStart.u.php' => 1,
		'main/learning/ui/DateSequence.u.php' => 1,
		'main/learning/ui/EnrollmentQuestion.u.php' => 3,
		'main/learning/ui/Lesson.u.php' => 2,
		'main/learning/ui/Objective.u.php' => 1,
		'main/learning/ui/Question.u.php' => 1,
		'main/main/ui/Chart.u.php' => 2,
		'main/main/ui/Design.u.php' => 4,
		'main/main/ui/Omnibox.u.php' => 1,
		'main/main/ui/QuickInline.u.php' => 1,
		'main/main/view/Website.php' => 2,
		'main/website/ui/Manage.u.php' => 1,
		'production/map/ui/Plan.u.php' => 4,
		'production/map/ui/Scene.u.php' => 3,
		'production/map/ui/Zone.u.php' => 3,
		'production/planning/ui/Calendar.u.php' => 2,
		'production/planning/ui/Duration.u.php' => 1,
		'production/planning/ui/HarvestKeypad.u.php' => 1,
		'production/planning/ui/HarvestWeek.u.php' => 2,
		'production/planning/ui/Reminder.u.php' => 2,
		'production/planning/ui/TaskDay.u.php' => 3,
		'production/planning/ui/TaskDetail.u.php' => 2,
		'production/planning/ui/TaskWeek.u.php' => 1,
		'production/planning/ui/TaskYear.u.php' => 1,
		'production/plant/ui/Community.u.php' => 1,
		'production/plant/ui/Size.u.php' => 2,
		'production/plant/ui/Variety.u.php' => 2,
		'production/sequence/ui/Sequence.u.php' => 1,
		'production/sequence/ui/Slice.u.php' => 2,
		'production/series/ui/Analyze.u.php' => 9,
		'production/series/ui/Comment.u.php' => 2,
		'production/series/ui/Cultivation.u.php' => 14,
		'production/series/ui/Header.u.php' => 4,
		'production/series/ui/Nursery.u.php' => 1,
		'production/series/ui/PlaceSheet.u.php' => 1,
		'production/series/ui/Series.u.php' => 5,
		'production/toolbox/ui/Composition.u.php' => 9,
		'production/toolbox/ui/CompositionStart.u.php' => 2,
		'production/toolbox/ui/Fertilization.u.php' => 1,
		'production/toolbox/ui/Rain.u.php' => 1,
		'production/toolbox/ui/Tool.u.php' => 3,
		'production/toolbox/ui/Treatment.u.php' => 1,
		'production/toolbox/ui/WaterReading.u.php' => 1,
		'production/work/ui/Action.u.php' => 1,
		'production/work/ui/Analyze.u.php' => 2,
		'production/work/ui/Category.u.php' => 7,
		'production/work/ui/Supplier.u.php' => 2,
		'production/work/ui/Tool.u.php' => 1,
	];

	/**
	 * Les poses que la lecture ne suit pas, par `chemin:icône`, avec leur raison.
	 */
	const MISPLACED = [
		'commercialisation/selling/ui/Invoice.u.php:search' => 'FormUi::button(), la classe passe par le tableau d\'attributs',
		'framework/dev/ui/ErrorMonitoring.u.php:check' => 'FormUi::submit(), la classe passe par le tableau d\'attributs',
		'main/design/ui/Design.u.php:plus-lg' => 'un span, le « + » d\'un jour sans journée, le jour entier étant le lien qui l\'ouvre (TimeWeekUi::getUnfilled())',
		'main/main/ui/QuickInline.u.php:check-lg' => 'FormUi::submit(), la classe passe par le tableau d\'attributs',
		'production/planning/ui/HarvestKeypad.u.php:plus-lg' => 'le « + » du pavé porte après son icône le modèle de la saisie détaillée d\'une sélection (`$inline`, un template), que la lecture prend pour un libellé',
	];

	public function init() {

		foreach($this->getPhpTokens(['<a', '<button']) as $file => $tokens) {

			// Un test monte le markup qu'il éprouve, il ne le rend à personne.
			if(str_ends_with($file, '.t.php')) {
				continue;
			}

			$this->addFound('iconOnlyUnmarked', $file, self::findUnmarked($tokens));
			$this->addFound('iconOnlyUnnamed', $file, self::findUnnamed($tokens));

			foreach(self::findMisplaced($tokens) as [$key, $line]) {
				$this->addFoundKey('iconOnlyMisplaced', $file, $key, $line);
			}

		}

	}

	/**
	 * Les lignes des boutons à icône seule, hors menu, qui ne portent pas la classe.
	 *
	 * @return int[]
	 */
	private static function findUnmarked(array $tokens): array {

		$lines = [];

		foreach(self::findButtons($tokens) as $button) {

			if($button['iconOnly'] and $button['menu'] === FALSE and $button['marked'] === FALSE) {
				$lines[] = $button['line'];
			}

		}

		return $lines;

	}

	/**
	 * Les lignes des boutons à icône seule, menus compris, qui ne portent pas de nom `util-icon-name`.
	 *
	 * @return int[]
	 */
	private static function findUnnamed(array $tokens): array {

		$lines = [];

		foreach(self::findButtons($tokens) as $button) {

			if($button['iconOnly'] and $button['named'] === FALSE) {
				$lines[] = $button['line'];
			}

		}

		return $lines;

	}

	/**
	 * Les attributs de classe qui portent `btn-only-icon` hors d'une icône seule, sous la forme
	 * `[icône, ligne]`, l'icône étant celle de l'appel `Asset::icon()` le plus proche dans
	 * l'instruction.
	 *
	 * @return array<int, array{string, int}>
	 */
	private static function findMisplaced(array $tokens): array {

		$legitimate = [];

		foreach(self::findButtons($tokens) as $button) {

			if($button['iconOnly'] and $button['menu'] === FALSE and $button['marked']) {
				$legitimate[$button['classToken']] = TRUE;
			}

		}

		$found = [];

		foreach($tokens as $position => [$type, $text, $line]) {

			if(
				$type !== T_CONSTANT_ENCAPSED_STRING or
				self::hasClassWord(self::unquote($text), self::CLASS_NAME) === FALSE or
				isset($legitimate[$position]) or
				self::isClassValue($tokens, $position) === FALSE
			) {
				continue;
			}

			$found[] = [self::findNearestIcon($tokens, $position), $line];

		}

		return $found;

	}

	/**
	 * Une chaîne est une valeur de classe quand elle ouvre un attribut `class="…"` ou qu'elle suit
	 * la clé `'class' =>` d'un tableau d'attributs.
	 */
	private static function isClassValue(array $tokens, int $position): bool {

		if(preg_match('/class="[^"]*\b'.self::CLASS_NAME.'\b/', self::unquote($tokens[$position][1])) === 1) {
			return TRUE;
		}

		return (
			($tokens[$position - 1][0] ?? NULL) === T_DOUBLE_ARROW and
			($tokens[$position - 2][0] ?? NULL) === T_CONSTANT_ENCAPSED_STRING and
			self::unquote($tokens[$position - 2][1]) === 'class'
		);

	}

	/**
	 * Le nom de l'icône de l'appel `Asset::icon()` le plus proche dans la même instruction.
	 */
	private static function findNearestIcon(array $tokens, int $position): string {

		$start = $position;

		while($start > 0 and $tokens[$start - 1][0] !== ';') {
			$start--;
		}

		$count = count($tokens);
		$end = $position;

		while($end < $count - 1 and $tokens[$end + 1][0] !== ';') {
			$end++;
		}

		$nearest = NULL;

		for($i = $start; $i <= $end; $i++) {

			if(
				self::isIconCall($tokens, $i) and
				($tokens[$i + 4][0] ?? NULL) === T_CONSTANT_ENCAPSED_STRING and
				($nearest === NULL or abs($i - $position) < abs($nearest - $position))
			) {
				$nearest = $i;
			}

		}

		return ($nearest === NULL) ? 'sans-icône' : self::unquote($tokens[$nearest + 4][1]);

	}

	/**
	 * Chaque bouton ouvert dans une chaîne : la ligne de son attribut `class`, la position du jeton
	 * qui le porte, et ce que la lecture en dit.
	 *
	 * @return array<int, array{line: int, classToken: int, iconOnly: bool, named: bool, menu: bool, marked: bool}>
	 */
	private static function findButtons(array $tokens): array {

		$count = count($tokens);
		$buttons = [];

		foreach($tokens as $position => [$type, $text]) {

			if($type !== T_CONSTANT_ENCAPSED_STRING) {
				continue;
			}

			$string = self::unquote($text);

			if(preg_match_all('/<(a|button)(?=[\s>])/', $string, $matches, PREG_OFFSET_CAPTURE) === 0) {
				continue;
			}

			$tag = end($matches[1])[0];
			$opening = substr($string, end($matches[0])[1]);

			// La balise se ferme au premier `>` d'une chaîne de la concaténation, les arguments
			// d'un appel (attr(), une URL) étant lus comme une valeur dynamique.
			$classToken = str_contains($opening, 'class="') ? $position : NULL;
			$end = $position;
			$after = NULL;

			if(str_contains($opening, '>')) {
				$after = substr($opening, strpos($opening, '>') + 1);
				$opening = substr($opening, 0, strpos($opening, '>'));
			} else {

				$depth = 0;

				for($i = $position + 1; $i < $count; $i++) {

					[$typeNext, $textNext] = $tokens[$i];

					if($typeNext === '(' or $typeNext === '[') {
						$depth++;
					} else if($typeNext === ')' or $typeNext === ']') {
						$depth--;
					} else if($typeNext === ';' and $depth === 0) {
						break;
					} else if($typeNext === T_CONSTANT_ENCAPSED_STRING and $depth === 0) {

						$stringNext = self::unquote($textNext);

						if($classToken === NULL and str_contains($opening.$stringNext, 'class="')) {
							$classToken = $i;
						}

						if(str_contains($stringNext, '>')) {
							$opening .= substr($stringNext, 0, strpos($stringNext, '>'));
							$after = substr($stringNext, strpos($stringNext, '>') + 1);
							$end = $i;
							break;
						}

						$opening .= $stringNext;
						continue;

					}

					if($depth === 0 and $typeNext !== '.') {
						$opening .= '§';
					}

				}

			}

			if(
				$after === NULL or
				$classToken === NULL or
				preg_match('/class="([^"]*)"?/', $opening, $classMatch) === 0 or
				self::hasClassWord($classMatch[1], 'btn') === FALSE
			) {
				continue;
			}

			$buttons[] = [
				'line' => $tokens[$classToken][2],
				'classToken' => $classToken,
				...self::readContent($tokens, $end + 1, $tag, $after),
				'menu' => self::hasClassWord($classMatch[1], 'dropdown-toggle'),
				'marked' => self::hasClassWord($classMatch[1], self::CLASS_NAME),
			];

		}

		return $buttons;

	}

	/**
	 * Ce que porte un bouton entre sa balise ouverte et sa fermeture. Une icône seule : rien après
	 * le `>` dans la chaîne qui ouvre, un seul appel `Asset::icon()`, au plus un nom `util-icon-name`
	 * après lui, et sinon que des `.`, des `;` et des `$h .=`. Nommée quand ce nom y est.
	 *
	 * @return array{iconOnly: bool, named: bool}
	 */
	private static function readContent(array $tokens, int $start, string $tag, string $after): array {

		$other = ['iconOnly' => FALSE, 'named' => FALSE];

		if($after !== '') {
			return $other;
		}

		$count = count($tokens);
		$icons = 0;
		$named = FALSE;

		for($i = $start; $i < $count; $i++) {

			[$type, $text] = $tokens[$i];

			if($type === T_CONSTANT_ENCAPSED_STRING) {

				$string = self::unquote($text);

				if($icons === 1 and $named === FALSE and str_starts_with($string, self::NAME_OPENING)) {

					$named = TRUE;
					[$i, $string] = self::skipName($tokens, $i, substr($string, strlen(self::NAME_OPENING)));

					if($string === NULL) {
						return $other;
					}

				}

				if($string === '') {
					continue;
				}

				if($icons === 1 and str_starts_with($string, '</'.$tag.'>')) {
					return ['iconOnly' => TRUE, 'named' => $named];
				}

				return $other;

			}

			if(self::isIconCall($tokens, $i)) {
				$icons++;
				$i = \dev\SentinelLib::getClosing($tokens, $i + 3);
				continue;
			}

			if($type === '.' or $type === ';' or $type === T_CONCAT_EQUAL) {
				continue;
			}

			if($type === T_VARIABLE and ($tokens[$i + 1][0] ?? NULL) === T_CONCAT_EQUAL) {
				continue;
			}

			return $other;

		}

		return $other;

	}

	/**
	 * Passe le nom d'une icône jusqu'à son `</span>`, et rend la position et le reste de la chaîne qui
	 * le ferme, ou `NULL` quand le nom porte une balise ou ne se ferme pas. Le texte du nom peut être
	 * dynamique : seules les chaînes hors des parenthèses d'un appel sont lues.
	 *
	 * @return array{int, ?string}
	 */
	private static function skipName(array $tokens, int $i, string $rest): array {

		$count = count($tokens);
		$depth = 0;

		while(TRUE) {

			$closing = strpos($rest, '</span>');
			$text = ($closing === FALSE) ? $rest : substr($rest, 0, $closing);

			if(str_contains($text, '<')) {
				return [$i, NULL];
			}

			if($closing !== FALSE) {
				return [$i, substr($rest, $closing + strlen('</span>'))];
			}

			for($i++; $i < $count; $i++) {

				$type = $tokens[$i][0];

				if($type === '(' or $type === '[') {
					$depth++;
				} else if($type === ')' or $type === ']') {
					$depth--;
				} else if($type === T_CONSTANT_ENCAPSED_STRING and $depth === 0) {
					break;
				}

			}

			if($i >= $count) {
				return [$i, NULL];
			}

			$rest = self::unquote($tokens[$i][1]);

		}

	}

	private static function isIconCall(array $tokens, int $i): bool {

		return (
			in_array($tokens[$i][0], [T_NAME_FULLY_QUALIFIED, T_STRING], TRUE) and
			ltrim($tokens[$i][1], '\\') === 'Asset' and
			($tokens[$i + 1][0] ?? NULL) === T_DOUBLE_COLON and
			($tokens[$i + 2][1] ?? NULL) === 'icon' and
			($tokens[$i + 3][0] ?? NULL) === '('
		);

	}

	private static function hasClassWord(string $classes, string $word): bool {
		return preg_match('/(^|[\s"§])'.preg_quote($word, '/').'([\s"§]|$)/', $classes) === 1;
	}

	private static function unquote(string $text): string {
		return substr($text, 1, -1);
	}

	public function testDetectors(): void {

		$tokens = \dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			$h .= '<a href="'.$url.'" class="btn btn-outline-primary">'.\Asset::icon('x-lg').'</a>';
			$h .= '<a class="btn btn-only-icon btn-sm">'.Asset::icon('pencil').'</a>';
			$h .= '<a class="btn btn-sm" data-ajax="'.conf()['id'].'">';
				$h .= \Asset::icon('trash');
			$h .= '</a>';
			$h .= '<a class="btn btn-outline-primary dropdown-toggle">'.\Asset::icon('gear').'</a>';
			$h .= '<a class="btn btn-primary">'.\Asset::icon('plus').' '.s("Ajouter").'</a>';
			$h .= '<a class="btn btn-only-icon btn-primary">'.s("Ajouter").'</a>';
			$h .= $form->submit(\Asset::icon('check'), ['class' => 'btn btn-only-icon btn-primary']);
			$h .= '<a class="btn">'.\Asset::icon('a').\Asset::icon('b').'</a>';
			$h .= '<a class="util-link">'.\Asset::icon('x').'</a>';
			$h .= '<button class="btn btn-only-icon">'.\Asset::icon('search').'<span class="util-icon-name">'.encode($name ?? s("Chercher...")).'</span></button>';
			$h .= '<button class="btn btn-only-icon">'.\Asset::icon('bell').'<span class="util-icon-name">'.s("Notifications").'</span><span>2</span></button>';
			PHP);

		$this->assertEquals([2, 4], self::findUnmarked($tokens));
		$this->assertEquals([2, 3, 4, 7], self::findUnnamed($tokens), "une icône seule, menu compris, sans util-icon-name n'a pas de nom ; un bouton à libellé, à deux icônes ou nommé n'en demande pas");
		$this->assertEquals([['sans-icône', 9], ['check', 10], ['bell', 14]], self::findMisplaced($tokens), "un nom util-icon-name après l'icône la laisse seule, un second span non");

	}

	public function testIconOnlyButton(): void {

		$this->assertRatchet('iconOnlyUnmarked', self::UNMARKED, 'bouton à icône seule sans btn-only-icon (le code fait foi : ajouter btn-only-icon après le mot btn de sa classe)');
		$this->assertRatchet('iconOnlyUnnamed', self::UNNAMED, 'bouton à icône seule sans nom pour un lecteur d\'écran (le code fait foi : poser après l\'icône <span class="util-icon-name">, dont le texte reprend un libellé que le dépôt donne déjà au geste, son data-confirm, un bouton voisin, la même action ailleurs)');
		$this->assertDeclared('iconOnlyMisplaced', self::MISPLACED, 'btn-only-icon sur un bouton que la lecture ne reconnaît pas comme une icône seule (le code fait foi : retirer la classe d\'un bouton à libellé, ou déclarer dans MISPLACED, avec sa raison, un bouton à icône seule dont la classe passe par un tableau d\'attributs)');

	}

}
?>
