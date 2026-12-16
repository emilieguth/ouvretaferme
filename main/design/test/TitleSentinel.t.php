<?php
namespace design;

/**
 * Test-sentinelle : le titre d'une section et ce qui le suit sur sa rangée s'écrivent par
 * `\main\DesignUi::getTitle()`, jamais par un `util-title` écrit à la main dans un attribut class. La fonction pose la
 * rangée, le niveau du titre, `util-title-nowrap` sous `$nowrap`, ses classes en plus et ses attributs.
 *
 * La page du design system est lue aussi, ses démonstrations devant passer par la fonction, et ses textes citent la
 * classe (« util-title · util-action », « util-title > h2, h3 ») : le motif ne relève que la classe d'une valeur de
 * class, en tête de chaîne ou juste après `class="`, que seules d'autres classes précèdent et suivent, comme celui
 * d'`ActionBarSentinel`. Une classe qui prolonge util-title par un tiret (util-title-main, util-title-nowrap seule) est
 * un autre composant et passe. Une classe passée comme valeur (`'util-title'` seule dans sa chaîne) est relevée aussi,
 * et se déclare.
 *
 * Les rangées « titre et gestes » ne comptent pas : elles portent util-action et passent par `getActionBar()`, que garde
 * `ActionBarSentinel` (décidé le 2026-12-13, sur la mesure de leurs boîtes). Une rangée dont le titre est un h1 se déclare
 * ici et dans `PageHeaderSentinel`, qui garde le h1.
 *
 * Une seconde règle relève, en cliquet à part, les appels dont `$tag` peut valoir NULL, en premier argument ou nommé,
 * seul ou dans une condition : le premier enfant s'y pose tel quel, et ce chemin ne doit pas devenir la porte de sortie
 * ordinaire (décidé le 2026-12-13). Elle ne lit que le premier niveau de la valeur de `$tag` : un NULL passé par une
 * variable, dans une condition entre parenthèses ou dans un `match` lui échappe, et une comparaison à NULL dans la
 * condition (`$x === NULL ? 'h2' : 'h3'`) se relève à tort, et se déclare.
 *
 * La forme du relevé et ce qu'il ne voit pas sont dans `ComponentHandWrittenSentinelTest`. Le relevé ne lit que le
 * PHP : la légende du zoom de l'éditeur, écrite dans une chaîne de `framework/editor/static/js/zoom.js`, reste à la
 * relecture, comme une classe que plus de 59 caractères de classes précèdent dans sa valeur.
 *
 * Lancement : dev/test package=design file=TitleSentinel
 */
class TitleSentinelTest extends ComponentHandWrittenSentinelTest {

	const RULE = 'titleHandWritten';

	const WORD = 'util-title';

	const PATTERN = '/(?:^[\'"]?|class=\\\\?["\'])(?:[\w\s-]{0,59}\s)?\Kutil-title(?![\w-])(?=[\w\s-]*(?:\\\\?"|\\\\?\'(?=[\s>]|$)|$))/';

	const EXCLUDED = [
		'main/main/ui/Design.u.php',
	];

	const MESSAGE = 'titre de section écrit à la main : passer par \\main\\DesignUi::getTitle(), ou déclarer dans HAND_WRITTEN, avec sa raison, une forme qu\'elle ne rend pas';

	const HAND_WRITTEN = [
		// La rangée du titre de la grille de prix, un h1 que PageHeaderSentinel déclare
		'commercialisation/quotation/ui/Response.u.php' => 1,
		// La tête d'une rubrique du moteur de formulaire : framework/util n'importe rien de main/, et form.js lit sa
		// structure ([data-form-fold] > .util-title > .util-fold-head)
		'framework/util/ui/Form.u.php' => 1,
		// Les deux rangées de titre de l'administration des notifications, des h1 que PageHeaderSentinel déclare
		'internal/communication/ui/Note.u.php' => 2,
		// La classe citée comme sélecteur du jeton --heading-justify, dans le tableau des jetons du thème
		'main/design/ui/ThemeToken.u.php' => 1,
	];

	const NULL_RULE = 'titleNullTag';

	const NULL_MESSAGE = 'titre posé sans balise (getTitle(NULL, …)) : donner à $tag le niveau du titre, de h1 à h6, ou déclarer dans NULL_TAG le premier enfant que la balise ne rend pas';

	/**
	 * Les appels en NULL posés par la série qui a fait passer les titres par getTitle() : un titre qui porte une classe
	 * ou un identifiant, un titre dans un div, un texte qui n'est pas un titre, et deux titres dont la balise tombe
	 * sous condition (la grille de prix sans titre, la boutique partagée). Le bloc de la communauté de l'accueil en pose
	 * trois le 2026-12-14 : son titre de tuile, qui porte la classe util-tile-title, et deux intitulés util-label, qui ne
	 * sont pas des titres, chacun avec son geste à droite.
	 */
	const NULL_TAG = [
		'accounting/cash/ui/Cash.u.php' => 2,
		'accounting/preaccounting/ui/Purchase.u.php' => 1,
		'base/dashboard/ui/Dashboard.u.php' => 3,
		'base/hr/ui/Absence.u.php' => 1,
		'base/hr/ui/Recap.u.php' => 2,
		'base/hr/ui/Teammate.u.php' => 1,
		'base/note/ui/Note.u.php' => 1,
		'base/product/ui/Stock.u.php' => 1,
		'base/structure/ui/Production.u.php' => 1,
		'commercialisation/amap/ui/Balance.u.php' => 1,
		'commercialisation/amap/ui/Contract.u.php' => 2,
		'commercialisation/amap/ui/Distribution.u.php' => 2,
		'commercialisation/amap/ui/MembershipRequest.u.php' => 1,
		'commercialisation/amap/ui/Producer.u.php' => 1,
		'commercialisation/amap/ui/Volunteer.u.php' => 2,
		'commercialisation/catalog/ui/Catalog.u.php' => 1,
		'commercialisation/local/ui/Search.u.php' => 1,
		'commercialisation/local/view/LocalAmap.php' => 1,
		'commercialisation/pass/ui/Offer.u.php' => 3,
		'commercialisation/quotation/ui/Collect.u.php' => 3,
		'commercialisation/selling/ui/Composition.u.php' => 1,
		'commercialisation/selling/ui/Configuration.u.php' => 2,
		'commercialisation/selling/ui/Dashboard.u.php' => 1,
		'commercialisation/selling/ui/Grid.u.php' => 3,
		'commercialisation/selling/ui/Market.u.php' => 2,
		'commercialisation/selling/ui/MarketDevice.u.php' => 1,
		'commercialisation/selling/ui/MarketDeviceDraft.u.php' => 1,
		'commercialisation/shop/ui/Date.u.php' => 3,
		'commercialisation/shop/ui/ShopManage.u.php' => 2,
		'community/forum/ui/Forum.u.php' => 3,
		'community/forum/ui/Guidelines.u.php' => 1,
		'community/forum/ui/MemberGroup.u.php' => 1,
		'connector/pdp/view/index.v.php' => 1,
		'main/design/ui/Design.u.php' => 4,
		'main/learning/ui/Catalog.u.php' => 1,
		'main/main/ui/Home.u.php' => 1,
		'main/website/ui/Webpage.u.php' => 1,
		'production/planning/ui/Reminder.u.php' => 1,
		'production/planning/ui/TaskDay.u.php' => 2,
		'production/planning/ui/TaskWeek.u.php' => 3,
		'production/planning/ui/TaskYear.u.php' => 1,
		'production/series/ui/Nursery.u.php' => 1,
		'production/series/ui/Series.u.php' => 1,
		'production/series/ui/Task.u.php' => 1,
		'production/toolbox/ui/Fertilization.u.php' => 1,
	];

	public function init() {

		parent::init();

		foreach($this->getPhpTokens(['DesignUi::getTitle']) as $file => $tokens) {

			if(self::isRead($file) === FALSE) {
				continue;
			}

			$this->addFound(static::NULL_RULE, $file, self::findNullTags($tokens));

		}

	}

	/**
	 * Les lignes des appels de `DesignUi::getTitle()` dont `$tag` peut valoir NULL : un NULL au premier niveau de la
	 * valeur de `$tag`, premier argument ou argument nommé `tag`, seul ou dans une condition (`$title ? 'h3' : NULL`).
	 * Un NULL plus profond, passé à une autre fonction, dans un tableau, entre parenthèses ou dans un `match`, ne compte
	 * pas, et une comparaison à NULL au premier niveau compte à tort.
	 *
	 * @return int[]
	 */
	protected static function findNullTags(array $tokens): array {

		$lines = [];

		foreach($tokens as $position => [$type, $text]) {

			if(
				$type !== T_STRING or $text !== 'getTitle' or
				($tokens[$position - 1][0] ?? NULL) !== T_DOUBLE_COLON or
				preg_match('/(^|\\\\)DesignUi$/', $tokens[$position - 2][1] ?? '') !== 1 or
				($tokens[$position + 1][0] ?? NULL) !== '('
			) {
				continue;
			}

			$depth = 0;
			$argument = 0;
			$start = TRUE;
			$isTag = FALSE;

			for($next = $position + 1; isset($tokens[$next]); $next++) {

				[$token, $value, $line] = $tokens[$next];

				if(in_array($token, ['(', '[', '{', T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], TRUE)) {
					$depth++;
					if($depth === 1) {
						continue;
					}
				} else if(in_array($token, [')', ']', '}'], TRUE)) {
					if(--$depth === 0) {
						break;
					}
				} else if($depth === 1 and $token === ',') {
					$argument++;
					$start = TRUE;
					continue;
				}

				if($depth !== 1) {
					continue;
				}

				// Le premier jeton d'un argument dit s'il porte $tag : le premier sans nom, ou celui qui se nomme tag
				if($start) {
					$named = ($token === T_STRING and ($tokens[$next + 1][0] ?? NULL) === ':');
					$isTag = $named ? ($value === 'tag') : ($argument === 0);
					$start = FALSE;
					if($named) {
						$next++;
						continue;
					}
				}

				if($isTag and $token === T_STRING and strcasecmp($value, 'NULL') === 0) {
					$lines[] = $line;
					break;
				}

			}

		}

		return $lines;

	}

	/**
	 * Le motif entre par la valeur de class : la classe qu'il relève commence après `\K`, et c'est là que le mot que le
	 * relevé cherche dans les fichiers doit commencer, comme le socle le veut d'une garde arrière.
	 */
	public function testWordFiltersForThePattern(): void {

		$class = strstr(static::PATTERN, '\K');

		$this->assertTrue($class !== FALSE and str_starts_with(substr($class, 2), static::WORD), 'accorder WORD ('.static::WORD.') au début de la classe que PATTERN relève après \K ('.static::PATTERN.'), sans quoi le relevé écarte les fichiers qui l\'écrivent');

	}

	public function testDetector(): void {

		$this->assertEquals([2, 3, 4, 5, 6, 7], self::findLines(\dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			$h = '<div class="util-title">';
			$h .= '<div id="titre" class="util-title util-title-nowrap mb-2">';
			$attributes = ['class' => 'util-title'];
			$h .= "<div class=\"util-title {$class}\">";
			$h .= '<div class="'.$class.' util-title">';
			$h .= '<div class="util-title"><h3>'.s("Commandes").'</h3></div>';
			$h .= '<div class="util-title-main">';
			$h .= \main\DesignUi::getTitle('h3', s("Contrats"));
			$t->qs('#aid-admin-pieces > .util-title');
			$index = ['util-title · util-action'];
			$token = ['util-title > h2, h3', 'inherit'];
			$h .= s("Le titre de la section reste sur le fond de la page, dans un util-title, et le contenu va dans un util-block.");
			// <div class="util-title">
			PHP), self::PATTERN));

	}

	public function testNullTagDetector(): void {

		$this->assertEquals([2, 3, 5, 8, 9, 11], self::findNullTags(\dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			$h = \main\DesignUi::getTitle(NULL, '<h3 class="mb-0">'.s("Nom").'</h3>');
			$h .= DesignUi::getTitle(null, $title, $end);
			$h .= \main\DesignUi::getTitle(
				NULL,
				$title
			);
			$h .= \main\DesignUi::getTitle(title: $title, tag: NULL);
			$h .= \main\DesignUi::getTitle(tag: NULL, title: $title);
			$h .= \main\DesignUi::getTitle('h3', $title, attributes: ['data-tag' => NULL]);
			$h .= \main\DesignUi::getTitle($eItem->empty() ? NULL : 'h3', $title);
			$h .= \main\DesignUi::getTitle('h2', self::get(NULL, $title));
			$h .= $this->getTitle(NULL, $title);
			$h .= \main\DesignUi::getActionBar(NULL, $title);
			$h .= \main\DesignUi::getTitle('h2', NULL, $end);
			PHP)));

	}

	public function testNullTag(): void {

		$this->assertRatchet(static::NULL_RULE, static::NULL_TAG, static::NULL_MESSAGE);

	}

}
?>
