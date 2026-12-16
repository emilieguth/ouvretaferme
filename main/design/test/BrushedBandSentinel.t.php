<?php
namespace design;

/**
 * Test-sentinelle : une bande fermée au pinceau s'écrit par `\main\DesignUi::getBrushedBand()`, jamais par un
 * `util-brushed` écrit à la main, dans un attribut `class` comme dans la classe libre d'une autre fonction
 * (`getBand($h, 'util-brushed …')`).
 *
 * La fonction pose la section `util-band util-brushed`, ses pinceaux et son conteneur ; une bande qui finit la page
 * ne garde que le pinceau du haut (`bottom: FALSE`), et le conteneur prend la classe d'une grille (`container`).
 * Une feuille qui pose `--util-brushed-color` reste légitime, et le motif ne la lit pas.
 *
 * La forme du relevé et ce qu'il ne voit pas sont dans `ComponentHandWrittenSentinelTest`.
 *
 * Lancement : dev/test package=design file=BrushedBandSentinel
 */
class BrushedBandSentinelTest extends ComponentHandWrittenSentinelTest {

	const RULE = 'brushedBandHandWritten';

	const WORD = 'util-brushed';

	const PATTERN = '/(?<![\w.-])util-brushed(?![\w-])/';

	const MESSAGE = 'bande au pinceau écrite à la main (le code fait foi : l\'écrire par \\main\\DesignUi::getBrushedBand($content, $class, $bottom, $container))';

	const HAND_WRITTEN = [];

	public function testDetector(): void {

		$this->assertEquals([3, 4, 5], self::findLines(\dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			$h = \main\DesignUi::getBrushedBand($h, 'landing-cta', bottom: FALSE);
			$h .= '<section class="dashboard-univers is-colored util-brushed">';
			$h .= \main\DesignUi::getBand($h, 'util-brushed landing-cta');
			$h .= "<section class=\"util-brushed {$class}\">";
			$h .= '<div style="--util-brushed-color: white">';
			$h .= '<div class="util-brushed-demo">';
			// <section class="util-brushed">
			PHP), self::PATTERN));

	}

}
?>
