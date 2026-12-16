<?php
namespace design;

/**
 * Test-sentinelle : des vignettes s'écrivent par `\main\DesignUi::getPreviews()`, `getPreviewsItem()`,
 * `getPreviewsAdd()` et `getPreviewsRemove()`, et la croix d'une ligne de dépôt par `\main\DropUi::getRemove()`, jamais
 * par une `util-previews`, une `util-previews-item` ou une croix `util-previews-remove` écrites à la main. Les scripts
 * qui ajoutent ou retirent une page (proof.js, forum-photo.js, mention.js, attachment.js) lisent la balise de la vignette
 * qui ajoute et la croix en enfant direct de sa vignette : une vignette recopiée diverge de celle qu'ils attendent.
 *
 * `util-preview`, le cadre d'un seul aperçu, reste libre : la page lue en grand à côté de sa fiche n'est pas une vignette.
 *
 * La forme du relevé et ce qu'il ne voit pas sont dans `ComponentHandWrittenSentinelTest`.
 *
 * Lancement : dev/test package=design file=PreviewsSentinel
 */
class PreviewsSentinelTest extends ComponentHandWrittenSentinelTest {

	const RULE = 'previewsHandWritten';

	const WORD = 'util-previews';

	const PATTERN = '/(?<![\w.-])util-previews(-item|-add|-remove|-remove-name|-selected|-large)?(?![\w-])/';

	const MESSAGE = 'vignettes écrites à la main (le code fait foi : les écrire par \\main\\DesignUi::getPreviews(), getPreviewsItem(), getPreviewsAdd() et getPreviewsRemove(), la croix d\'une ligne de dépôt par \\main\\DropUi::getRemove(), ou déclarer dans HAND_WRITTEN, avec sa raison, une forme qu\'elles ne rendent pas)';

	const HAND_WRITTEN = [
		// La croix d'un PDF joint et son nom, deux chaînes d'une ligne de la liste des pièces du message, qui n'est ni une
		// vignette ni une liste de util-drop : forum-photo.js la lit par data-forum-pdf-remove
		'community/forum/ui/Post.u.php' => 2,
		// « Retirer la photo » écrit en toutes lettres sous la photo d'une vitrine, un lien et non une croix
		'community/forum/ui/Showcase.u.php' => 1,
	];

	public function testDetector(): void {

		$this->assertEquals([3, 4, 5, 6, 7, 8], self::findLines(\dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			$h = \main\DesignUi::getPreviews($items, class: 'mt-1');
			$h .= '<div class="util-previews mt-1">';
			$h .= '<a href="'.$url.'" class="util-previews-item">';
			$h .= '<label class="util-previews-item util-previews-add proof-deposit-next">';
			$h .= '<a class="util-previews-remove">'.\Asset::icon('x-lg').'</a>';
			$h .= "<div class=\"util-previews util-previews-large {$class}\">";
			$h .= '<span class="util-previews-remove-name">';
			$h .= '<div class="util-preview util-preview-photo">';
			$h .= '<style>.util-previews-item { }</style>';
			$h .= '<span class="util-previews-count">';
			// <div class="util-previews">
			PHP), self::PATTERN));

	}

}
?>
