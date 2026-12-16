<?php
namespace design;

/**
 * Test-sentinelle : un carrousel s'écrit par `\main\DesignUi::getCarousel()`, jamais par un `util-carousel`, sa piste,
 * ses diapositives, ses points, ses chevrons, son nom ou ses variantes écrits à la main. La fonction tient seule le
 * balisage que `MainCarousel` (`carousel.js`) lit, et le script qu'elle charge.
 *
 * Un sélecteur écrit en PHP (`closest(".util-carousel")`) ne compte pas : le motif refuse un point devant la classe.
 *
 * La page du design system est lue aussi, ses démonstrations passant par la fonction, et ses textes citent la classe :
 * le motif ne relève que celle qui finit un attribut ou une chaîne, seule ou suivie d'autres classes.
 *
 * La forme du relevé et ce qu'il ne voit pas sont dans `ComponentHandWrittenSentinelTest`.
 *
 * Lancement : dev/test package=design file=CarouselSentinel
 */
class CarouselSentinelTest extends ComponentHandWrittenSentinelTest {

	const RULE = 'carouselHandWritten';

	const WORD = 'util-carousel';

	const PATTERN = '/(?<![\w.-])util-carousel(?:-(?:track|slide|dots|nav|label|cards|spread))?(?![\w-])[\w\s-]*(?:\\\\?"|\\\\?\'(?=[\s>]|$)|$)/';

	const EXCLUDED = [
		'main/main/ui/Design.u.php',
	];

	const MESSAGE = 'carrousel écrit à la main (le code fait foi : l\'écrire par \\main\\DesignUi::getCarousel($slides, $nav, $layout, $key, $class), ou déclarer dans HAND_WRITTEN, avec sa raison, une forme qu\'il ne rend pas)';

	const HAND_WRITTEN = [
		// Les points des captures du site public, sans carrousel ni piste : MainPublic (public.js) les fait tourner au
		// minuteur et fond les images, un autre geste que celui de MainCarousel
		'main/main/ui/Public.u.php' => 1,
		// La fiche du carrousel nomme la classe de son composant ('class' => 'util-carousel'), sans rendre de carrousel
		'main/design/ui/Design.u.php' => 1,
	];

	public function testDetector(): void {

		$this->assertEquals([3, 4, 5, 6, 7, 8, 9], self::findLines(\dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			$h = \main\DesignUi::getCarousel($slides, nav: TRUE, layout: 'spread');
			$h .= '<div class="util-carousel util-carousel-cards" onrender="MainCarousel.start(this)">';
			$h .= '<div class="util-carousel-track">';
			$h .= '<div class="util-carousel-slide structure-weather-moment'.$classNext.'">';
			$h .= "<div class=\"util-carousel-dots {$class}\">";
			$h .= '<span class="util-carousel-label">';
			$classes = ' util-carousel-spread';
			$h .= '<div class="util-carousel-nav">';
			$h .= '<button '.attr('onclick', 'this.closest(".util-carousel").remove()').'>';
			$h .= '<style>.util-carousel-track { }</style>';
			$h .= '<div class="util-carousel-shadow">';
			$h .= s("util-carousel montre une diapositive à la fois, util-carousel-nav la nomme ; getCarousel() le rend.");
			$index = ['util-carousel · DesignUi::getCarousel()'];
			// <div class="util-carousel">
			PHP), self::PATTERN));

	}

}
?>
