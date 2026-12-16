<?php
namespace design;

/**
 * Test-sentinelle : une tuile dont la date est l'objet s'écrit par `\main\DesignUi::getTileCalendar()`, jamais par
 * une `util-tile-calendar`, sa feuille `util-tile-calendar-date` ou son corps `util-tile-calendar-body` écrits à la
 * main.
 *
 * Le mot, le jour et le mois de la feuille valent hors de la tuile, sur une carte qui en reprend les tailles (la carte
 * des formations de l'accueil public), et le logo blanc se passe à la tuile par son argument `more` : le motif ne
 * compte donc ni `util-tile-calendar-banner`, ni `util-tile-calendar-logo`. Le jour et le mois restent à
 * `DesignSystemSentinel`.
 *
 * La forme du relevé et ce qu'il ne voit pas sont dans `ComponentHandWrittenSentinelTest`.
 *
 * Lancement : dev/test package=design file=TileCalendarSentinel
 */
class TileCalendarSentinelTest extends ComponentHandWrittenSentinelTest {

	const RULE = 'tileCalendarHandWritten';

	const WORD = 'util-tile-calendar';

	const PATTERN = '/(?<![\w.-])util-tile-calendar(-date|-body)?(?![\w-])/';

	const MESSAGE = 'tuile calendrier écrite à la main (le code fait foi : l\'écrire par \\main\\DesignUi::getTileCalendar($banner, $date, $body, $more, $class))';

	const HAND_WRITTEN = [];

	public function testDetector(): void {

		$this->assertEquals([3, 4, 5, 6], self::findLines(\dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			$h = \main\DesignUi::getTileCalendar(s("Formation"), $date, $body, class: 'mt-1');
			$h .= '<div class="util-tile-calendar mt-1 mb-2">';
			$h .= '<div class="util-tile-calendar-date">';
			$h .= '<div class="util-tile-calendar-body">';
			$h .= "<div class=\"util-tile-calendar {$class}\">";
			$h .= '<span class="landing-object-banner util-tile-calendar-banner">';
			$h .= '<span class="util-tile-calendar-logo">';
			$h .= '<span class="util-tile-calendar-day">';
			$h .= '<style>.util-tile-calendar { }</style>';
			// <div class="util-tile-calendar">
			PHP), self::PATTERN));

	}

}
?>
