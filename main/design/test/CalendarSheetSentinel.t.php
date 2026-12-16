<?php
namespace design;

/**
 * Test-sentinelle : des pages de mois s'écrivent par `\main\DesignUi::getCalendarSheets()`, dont la fermeture rend
 * l'état de chaque jour, et la marque d'un état dans une légende par `\main\DesignUi::getCalendarSheetMark()`, jamais
 * par une classe `util-calendar-sheet*` écrite à la main. Le jour garde ainsi la seule combinaison d'états que la
 * feuille dessine : `plain`, `out` et `postponed` ne s'entendent qu'avec `held`, que la fonction pose avec eux.
 *
 * La pastille d'une date, `util-calendar` sans `-sheet`, est celle de `\util\DateUi::calendar()` : le motif ne la
 * compte pas.
 *
 * La forme du relevé et ce qu'il ne voit pas sont dans `ComponentHandWrittenSentinelTest`.
 *
 * Lancement : dev/test package=design file=CalendarSheetSentinel
 */
class CalendarSheetSentinelTest extends ComponentHandWrittenSentinelTest {

	const RULE = 'calendarSheetHandWritten';

	const WORD = 'util-calendar-sheet';

	const PATTERN = '/(?<![\w.-])util-calendar-sheet(s|s-spaced|-[a-z]+)?(?![\w-])/';

	const MESSAGE = 'jour ou page de mois écrits à la main (le code fait foi : l\'écrire par \\main\\DesignUi::getCalendarSheets($calendar, $day, $spaced), dont la fermeture rend NULL ou l\'état du jour, et la marque de légende par \\main\\DesignUi::getCalendarSheetMark($state, $elsewhere))';

	const HAND_WRITTEN = [];

	public function testDetector(): void {

		$this->assertEquals([3, 4, 5, 6, 7], self::findLines(\dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			$h = \main\DesignUi::getCalendarSheets($calendar, fn(int $day, ?string $state) => self::getDay($state), spaced: TRUE);
			$h .= '<span class="util-calendar-sheet-day">'.$day.'</span>';
			$h .= '<i class="util-legend-mark util-calendar-sheet-held util-calendar-sheet-out"></i>';
			$state = ' util-calendar-sheet-muted';
			$h .= "<div class=\"util-calendar-sheets {$class}\">";
			$h .= '<div class="util-calendar-sheets util-calendar-sheets-spaced">';
			$h .= '<div class="util-calendar"><span class="util-calendar-day">–</span></div>';
			$h .= '<style>.util-calendar-sheet-day { }</style>';
			$h .= '<span style="--util-calendar-sheet-size: 1rem">';
			// <span class="util-calendar-sheet-day">
			PHP), self::PATTERN));

	}

}
?>
