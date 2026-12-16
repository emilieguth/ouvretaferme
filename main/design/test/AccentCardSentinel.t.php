<?php
namespace design;

/**
 * Test-sentinelle : une carte à accent s'écrit par `\main\DesignUi::getAccentCard()`, jamais par une
 * `util-card-accent` ou l'une de ses couleurs écrites à la main.
 *
 * Le motif compte aussi la couleur seule assemblée en morceaux (`'util-card-accent-'.$color`), qui ne sert qu'à
 * composer la carte à la main.
 *
 * Le tableau des jetons du thème (`main/design/ui/ThemeToken.u.php`) cite la classe dans les libellés qui disent quel
 * composant chaque jeton règle : des noms de classe affichés, pas du balisage. Il est écarté du relevé.
 *
 * La forme du relevé et ce qu'il ne voit pas sont dans `ComponentHandWrittenSentinelTest`.
 *
 * Lancement : dev/test package=design file=AccentCardSentinel
 */
class AccentCardSentinelTest extends ComponentHandWrittenSentinelTest {

	const RULE = 'accentCardHandWritten';

	const WORD = 'util-card-accent';

	const PATTERN = '/(?<![\w.-])util-card-accent(?:-(?:success|warning|danger|info|todo|definition))?(?:(?![\w-])|-(?=[\'"]?$))/';

	const MESSAGE = 'carte à accent écrite à la main (le code fait foi : l\'écrire par \\main\\DesignUi::getAccentCard($color, $id, $title, $content, $class, $margin))';

	const EXCLUDED_COMPONENT = [
		'main/design/ui/ThemeToken.u.php',
	];

	const HAND_WRITTEN = [];

	public function testDetector(): void {

		$this->assertEquals([3, 4, 5, 6, 7, 8], self::findLines(\dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			$h = \main\DesignUi::getAccentCard('info', NULL, $title, $content);
			$h .= '<div class="util-card util-card-accent util-card-accent-info mb-2">';
			$h .= '<div class="util-card util-card-accent util-card-accent-'.$accent.' mb-1">';
			$h .= "<div class=\"util-card util-card-accent {$class}\">";
			$class = 'util-card-accent-success';
			$class = 'util-card-accent-'.$variant;
			$class = ' util-card-accent util-card-accent-todo';
			$h .= '<div class="util-card util-card-action">';
			$h .= '<style>.util-card-accent > .util-card-title { }</style>';
			$h .= '<div class="util-card-accented">';
			// <div class="util-card-accent">
			PHP), self::PATTERN));

	}

}
?>
