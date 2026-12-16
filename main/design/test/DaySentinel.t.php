<?php
namespace design;

/**
 * Test-sentinelle : une rangée de jours (`util-days`) et chacun de ses jours (`util-day`, sa `util-day-value`, sa
 * `util-day-column`, `util-day-worked` et `util-day-done`) s'écrivent par `\main\DesignUi::getDays()`, `getDay()` et
 * `getDayNone()`, jamais à la main.
 *
 * Ce qui accompagne un jour sans en être, `util-day-absents` sous la pastille, les `util-days-entry-*` autour d'une
 * grille de saisie, s'écrit à l'écran : le motif ne relève qu'une classe suivie d'une espace, d'une autre classe ou
 * de la fin de l'attribut.
 *
 * La frise de la scène (`production/map/static/js/scene.js`) construit ses jours en JS, que le relevé ne lit pas :
 * ses boutons portent la charte de la scène (`scene.css`), et sa rangée vide sort de `getDays()`.
 *
 * La forme du relevé et ce qu'il ne voit pas sont dans `ComponentHandWrittenSentinelTest`.
 *
 * Lancement : dev/test package=design file=DaySentinel
 */
class DaySentinelTest extends ComponentHandWrittenSentinelTest {

	const RULE = 'dayHandWritten';

	const WORD = 'util-day';

	const PATTERN = '/(?<![\w.-])util-day(?:s|-value|-column|-worked|-done)?(?![\w-])[\w\s-]*(?:\\\\?"|\\\\?\'(?=[\s>]|$)|$)/';

	const MESSAGE = 'jour ou rangée de jours écrits à la main (le code fait foi : les écrire par \\main\\DesignUi::getDays(), getDay() et getDayNone())';

	const HAND_WRITTEN = [];

	public function testDetector(): void {

		$this->assertEquals([3, 4, 5, 6, 7, 8, 9, 10], self::findLines(\dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			$h = \main\DesignUi::getDays($days, 'month');
			$h .= '<div class="util-days">';
			$h .= '<div class="util-week-picker-days util-days planning-reminder-days">';
			$h .= '<a class="util-day '.implode(' ', $states).'" data-planning-duration-open>';
			$h .= '<a href="#design-calendars" class="'.implode(' ', ['util-day', ...$states]).'">';
			$h .= '<b class="util-day-value">'.$value.'</b>';
			$h .= '<span class="util-day-column">'.$column.'</span>';
			$h .= "<span class=\"util-day-done\" style=\"height: {$part}%\"></span>";
			$h .= '<span class="util-day-worked" style="height: '.$worked.'%">';
			$h .= '<div class="util-day-absents">';
			$h .= '<div class="util-days-entry-total" id="planning-time-week-total">';
			$h .= '<a href="'.$url.'" class="util-days-entry-date">';
			$t->qs('.util-days .util-day');
			$h .= s("util-days range les sept jours d'une semaine, chacun un util-day : sa journée en util-day-value.");
			// <div class="util-day">
			PHP), self::PATTERN));

	}

}
?>
