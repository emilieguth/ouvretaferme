<?php
namespace design;

/**
 * Test-sentinelle : un rail gradué s'écrit par `\main\DesignUi::getRail()`, qui place ses plages et son repère en
 * pour cent de l'axe, jamais par un `util-rail`, un `util-rail-range` ni un `util-rail-marker` écrits à la main, dont
 * chaque écran calculait les positions à sa façon. La tête d'une frise, un rail sans axe, s'écrit par
 * `getGraduation()` seule (`$alone`).
 *
 * Ce que l'écran pose lui-même dans l'axe d'un éditeur passe par l'argument `$track` de la fonction et reste à lui :
 * le motif ne compte pas `util-rail-track`, ni les variantes que la fonction ou l'écran posent par leur nom
 * (`util-rail-ruler`, `util-rail-marks`).
 *
 * La forme du relevé et ce qu'il ne voit pas sont dans `ComponentHandWrittenSentinelTest`. Les plages que dessine un
 * script (compositionStart.js, seriesWrite.js) restent à la relecture.
 *
 * Lancement : dev/test package=design file=RailHandWrittenSentinel
 */
class RailHandWrittenSentinelTest extends ComponentHandWrittenSentinelTest {

	const RULE = 'railHandWritten';

	const WORD = 'util-rail';

	const PATTERN = '/(?<![\w.-])util-rail(?:-range|-marker)?(?![\w-])/';

	const MESSAGE = 'rail écrit à la main (le code fait foi : l\'écrire par \\main\\DesignUi::getRail(), ou déclarer dans HAND_WRITTEN, avec sa raison, une plage que la fonction ne rend pas)';

	const HAND_WRITTEN = [
		// La récolte d'une variété, repliée sur l'année par getRailSegments() et peinte de la couleur de la récolte, qui
		// n'est pas un jeton du socle
		'production/plant/ui/Community.u.php' => 1,
		// La plage médiane de la frise de saisie, que seriesWrite.js place sur son axe
		'production/series/ui/Cultivation.u.php' => 1,
	];

	public function testDetector(): void {

		$this->assertEquals([2, 3, 4, 5, 6], self::findLines(\dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			$h = '<div class="util-rail color-secondary">';
			$h .= '<i class="util-rail-range" style="left: '.$left.'%"></i>';
			$h .= '<i class="util-rail-marker" style="left: 50%"></i>';
			$h .= '<div class="util-rail util-rail-trackless">';
			$h .= "<i class=\"util-rail-range util-rail-range-light {$class}\"></i>";
			$h .= \main\DesignUi::getRail(52, $ranges, marker: $today, color: 'secondary');
			$h .= '<div class="util-rail-track">';
			$h .= '<i class="util-rail-range-light"></i>';
			$h .= '<div class="util-rail-marks"></div>';
			$t->qs('.util-rail > .util-rail-track');
			// <div class="util-rail">
			PHP), self::PATTERN));

	}

}
?>
