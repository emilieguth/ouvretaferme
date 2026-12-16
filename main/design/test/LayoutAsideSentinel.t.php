<?php
namespace design;

/**
 * Test-sentinelle : un contenu et sa colonne de côté s'écrivent par `\main\DesignUi::getLayoutAside()`, ou
 * `getLayoutAsideStart()` quand la colonne est à gauche, jamais par une racine util-layout-aside ou
 * util-layout-aside-start, une variante de fusion, util-layout-aside-optional ou une colonne util-layout-aside-side
 * écrites à la main. Une bande dont la colonne est à gauche prend son conteneur de `getLayoutAsideContainer()` et
 * sa colonne de `getLayoutAsideSide()`, comme une colonne qu'une vue remplace seule.
 *
 * La fonction tient l'ordre des deux colonnes, que la fusion sous 992 ou 768 px lit (`> :first-child`), et oblige
 * chaque appel à dire son palier de fusion : écrite à la main, une racine fondait ou non selon la classe que la page
 * pensait à poser.
 *
 * Elle relève aussi le rang qu'une page pose sur un bloc de la colonne fondue sans le nommer : un rang se pose par
 * l'un des huit noms que component.css déclare sur util-layout-aside, `style="order: var(--util-layout-aside-rank-content)"`.
 * Un rang chiffré, `style="order: 5"`, ou un nom que le socle ne déclare pas se relèvent, et aucun n'est déclaré.
 *
 * La forme du relevé et ce qu'il ne voit pas sont dans `ComponentHandWrittenSentinelTest`. util-layout-aside-hidden
 * n'est pas relevé : la fonction ne le pose pas, la colonne retirée se décidant dans le navigateur (learning.js).
 *
 * Lancement : dev/test package=design file=LayoutAsideSentinel
 */
class LayoutAsideSentinelTest extends ComponentHandWrittenSentinelTest {

	const RULE = 'layoutAsideHandWritten';

	const WORD = 'util-layout-aside';

	const PATTERN = '/(?<![\w.-])util-layout-aside(-start|-side|-merge-md-down|-merge-sm-down|-optional)?(?![\w-])/';

	const MESSAGE = 'colonne de côté écrite à la main (le code fait foi : l\'écrire par \\main\\DesignUi::getLayoutAside($content, $side, $merge), getLayoutAsideStart($side, $content, $width) pour une colonne à gauche, getLayoutAsideContainer() et getLayoutAsideSide() dans une bande)';

	const HAND_WRITTEN = [
		// Le formulaire d'une demande de clé d'API, dans le cadriciel, qui ne dépend pas de main : la racine est la
		// classe passée à openAjax(), la colonne est écrite dans le formulaire
		'framework/api/ui/ClientRequest.u.php' => 2,
	];

	// Un rang dans un style qui n'est pas l'un des noms du socle, quelle que soit sa place dans la déclaration et qu'il
	// soit écrit dans la balise ou passé en valeur d'un tableau d'attributs ('style' => 'order: 5')
	const ORDER_PATTERN = '/(?<![\\w-])order:\\s*(?!var\\(--util-layout-aside-rank-(?:head|record|alert|actions|note|content|next|history)\\))\\S/';

	public function init() {

		parent::init();

		foreach($this->getPhpTokens(['order:']) as $file => $tokens) {

			if(in_array($file, self::EXCLUDED, TRUE) or str_ends_with($file, '.t.php')) {
				continue;
			}

			$this->addFound('layoutAsideOrder', $file, self::findLines($tokens, self::ORDER_PATTERN));

		}

	}

	public function testDetector(): void {

		$this->assertEquals([3, 4, 5, 6, 7, 8, 9], self::findLines(\dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			$h = \main\DesignUi::getLayoutAside($content, $side, 'md');
			$h .= '<div class="util-layout-aside util-layout-aside-merge-md-down mb-2">';
			$h .= '<div class="util-layout-aside-side">'.$actions.'</div>';
			$h .= "<div class=\"util-layout-aside-start {$class}\" style=\"--aside-width: 17rem\">";
			$h .= '<nav id="learning-lesson-side" class="util-layout-aside-side">';
			$container = ['class' => 'container util-layout-aside-start'];
			$h .= '<div class="proof-pages'.($read ? ' util-layout-aside util-layout-aside-optional' : '').'">';
			$h .= '<div class="forum-map-layout util-layout-aside-merge-sm-down">';
			$h .= '<div class="util-layout-aside-hidden">';
			$h .= '<style>.util-layout-aside > .util-layout-aside-side { }</style>';
			// <div class="util-layout-aside">
			PHP), self::PATTERN));

		$this->assertEquals([3, 4, 5, 6, 9, 10], self::findLines(\dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			$h = '<div class="util-block">';
			$h .= '<div style="order: 5">'.$items.'</div>';
			$h .= "<div class=\"util-note\" style=\"order: 4\">";
			$h .= '<div style="margin: 0; order:5">';
			$h .= \main\DesignUi::getLayoutAside($content, $side, 'md', sideAttributes: ['style' => 'order: 3']);
			$h .= '<div style="--aside-width: 16rem" data-border-order="2">';
			$h .= '<div class="util-block" style="order: var(--util-layout-aside-rank-history)">'.$history.'</div>';
			$h .= '<div style="order: var(--util-layout-aside-rank-footer)">';
			$h .= '<div style="order: var(--rank)">';
			$h .= \main\DesignUi::getLayoutAside($content, $side, 'md', sideAttributes: ['style' => 'margin: 0; order: var(--util-layout-aside-rank-next)']);
			// <div style="order: 2">
			PHP), self::ORDER_PATTERN));

	}

	public function testOrder(): void {
		$this->assertRatchet('layoutAsideOrder', [], 'rang de la colonne fondue qui n\'est pas l\'un des noms du socle (le code fait foi : style="order: var(--util-layout-aside-rank-content)", et les huit noms, de head à history, dans le commentaire de util-layout-aside, component.css)');
	}

}
?>
