<?php
namespace design;

/**
 * Test-sentinelle : une pastille de calendrier s'écrit par `\util\DateUi::calendar()` ou `calendarWeekday()`, jamais par
 * un `util-calendar-day` écrit à la main. Une date absente passe aussi par `calendar(NULL)`, qui garde la place de la
 * pastille et y met un tiret.
 *
 * Le motif ne compte que le jour, que porte toute pastille qui montre une date. La pastille « Non défini » du planning
 * (`util-calendar-none`) n'a pas de jour, et ce relevé ne la voit pas.
 *
 * La fonction elle-même (`framework/util/ui/Date.u.php`) est écartée du relevé, comme la page du design system. Le
 * tableau des jetons du thème (`main/design/ui/ThemeToken.u.php`) cite la classe dans les libellés qui disent quel
 * composant chaque jeton règle : des noms de classe affichés, pas du balisage. Il est écarté du relevé.
 *
 * La forme du relevé et ce qu'il ne voit pas sont dans `ComponentHandWrittenSentinelTest`. Elle ne voit donc pas les
 * deux pastilles construites en JS, dans `main/main/static/js/omnibox.js` et `production/map/static/js/scene.js`.
 *
 * Lancement : dev/test package=design file=CalendarDaySentinel
 */
class CalendarDaySentinelTest extends ComponentHandWrittenSentinelTest {

	const RULE = 'calendarDayHandWritten';

	const WORD = 'util-calendar-day';

	const PATTERN = '/(?<![\w.-])util-calendar-day(?![\w-])/';

	const MESSAGE = 'pastille de calendrier écrite à la main (le code fait foi : l\'écrire par \\util\\DateUi::calendar($date, $selected), NULL pour une date absente)';

	const EXCLUDED = [
		'main/main/ui/Design.u.php',
		'main/design/ui/Design.u.php',
		'framework/util/ui/Date.u.php',
	];

	const EXCLUDED_COMPONENT = [
		'main/design/ui/ThemeToken.u.php',
	];

	const HAND_WRITTEN = [];

	public function testDetector(): void {

		$this->assertEquals([3, 4, 5], self::findLines(\dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			$h = \util\DateUi::calendar($date);
			$h .= '<div class="util-calendar"><span class="util-calendar-day">–</span></div>';
			$h .= ($date === NULL) ? '<span class="util-calendar-day">–</span>' : \util\DateUi::calendar($date);
			$h .= "<span class=\"util-calendar-day {$class}\">{$day}</span>";
			$h .= '<span class="util-calendar-days">';
			$h .= '<span class="util-calendar-month">'.s("Non défini").'</span>';
			$h .= '<style>.util-calendar-day { }</style>';
			// <span class="util-calendar-day">
			PHP), self::PATTERN));

	}

}
?>
