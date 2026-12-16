<?php
namespace design;

/**
 * Test-sentinelle : une graduation en cases égales s'écrit par `\main\DesignUi::getGraduation()`, sous un rail ou
 * seule en tête d'une frise, jamais par un `util-graduation` écrit à la main. Ses repères s'y passent en texte, en clé
 * ou avec la classe de densité que rend `getGraduationClass()`.
 *
 * Le motif ne relève que la racine : un repère (`util-graduation-mark`) et ses variantes ne s'écrivent que dans elle,
 * et une graduation placée repère par repère hors des cases égales reste déclarée.
 *
 * La forme du relevé et ce qu'il ne voit pas sont dans `ComponentHandWrittenSentinelTest`. Les repères qu'écrit un
 * script (seriesWrite.js) restent à la relecture.
 *
 * Lancement : dev/test package=design file=GraduationHandWrittenSentinel
 */
class GraduationHandWrittenSentinelTest extends ComponentHandWrittenSentinelTest {

	const RULE = 'graduationHandWritten';

	const WORD = 'util-graduation';

	const PATTERN = '/(?<![\w.-])util-graduation(?![\w-])/';

	const MESSAGE = 'graduation écrite à la main (le code fait foi : l\'écrire par \\main\\DesignUi::getGraduation(), ou déclarer dans HAND_WRITTEN, avec sa raison, une graduation qu\'elle ne rend pas)';

	const HAND_WRITTEN = [
		// Les semaines de la barre de saison, placées une à une en pour cent : une semaine à cheval sur une borne de la
		// saison n'y garde que ses jours, ce que des cases égales ne savent pas dire
		'production/series/ui/Cultivation.u.php' => 1,
	];

	public function testDetector(): void {

		$this->assertEquals([2, 3, 4], self::findLines(\dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			$h = '<div class="util-graduation">';
			$h .= '<div class="series-season-weeks util-graduation '.($sparse ? 'util-graduation-sparse' : '').'">';
			$h .= "<div class=\"util-graduation {$class}\">";
			$h .= '<span class="util-graduation-mark util-graduation-mark-key">'.$year.'</span>';
			$h .= \main\DesignUi::getGraduation($marks, alone: TRUE);
			$class = ' util-graduation-mark-decade';
			$t->qs('.util-rail > .util-graduation');
			// <div class="util-graduation">
			PHP), self::PATTERN));

	}

}
?>
