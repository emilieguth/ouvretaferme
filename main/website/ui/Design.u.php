<?php
namespace website;

class DesignUi {

	public function __construct() {

	}

	public static function getCSSFile(Website $eWebsite): string {

		$eDesign = $eWebsite['customDesign'];

		$fqn = ($eDesign->notEmpty() and $eDesign->offsetExists('fqn')) ? $eDesign['fqn'] : NULL;

		return 'design-'.($fqn ?? WebsiteSetting::DESIGN_DEFAULT_FQN).'.css';

	}

	public static function getStyles(Website $eWebsite, string $context = ':root'): string {

		// L'aperçu passe les réglages en cours dans l'adresse, qu'un lien envoyé à l'auteur du site peut
		// garnir de n'importe quoi. Chacun finit écrit dans un <style> : il n'est retenu que s'il est
		// valide pour son type au schéma, ou que la liste des polices le connaît, sinon la valeur en
		// base reste.
		$preview = $eWebsite->canWrite();

		$getFont = fn(string $property, \Closure $find) => ($preview ? $find(GET($property)) : NULL) ?? $find($eWebsite[$property]);

		$font = $getFont('customFont', \main\CustomizeUi::getFont(...));
		$titleFont = $getFont('customTitleFont', \main\CustomizeUi::getTitleFont(...));

		$families = [];

		if($font !== NULL) {
			$families[] = 'family='.($font['link'] ?? $font['label']);
		}

		if($titleFont !== NULL) {
			$families[] = 'family='.($titleFont['link'] ?? $titleFont['label']);
		}

		$get = fn(string $property) => $preview ? Website::GET($property, $property, $eWebsite[$property]) : $eWebsite[$property];

		$containerMaxWidth = $get('customWidth');
		$text = $get('customText');

		$h = '';

		if($families) {
			$h = '<link rel="preconnect" href="https://fonts.googleapis.com">';
			$h .= '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>';
			$h .= '<link href="https://fonts.googleapis.com/css2?'.implode('&', $families).'" rel="stylesheet">';
		}

		$color = $get('customColor');
		$background = $get('customBackground');

		// Une couleur de lien vide dans l'adresse dit « pas de couleur de lien », d'où le NULL admis.
		$linkColor = ($preview and get_exists('customLinkColor')) ? Website::GET('customLinkColor', '?customLinkColor', $eWebsite['customLinkColor']) : $eWebsite['customLinkColor'];

		$h .= '<style>';
			$h .= $context.' {
				--background: '.$background.';
				--primary: '.$color.';
				--primaryText: '.\util\ColorUi::getTextOnColor($color).';
				--primaryInk: '.\util\ColorUi::getInkOnBackground($color, $background).';
				--primaryDark: '.\util\ColorUi::getInkOnLight($color).';
				--containerMaxWidth: '.$containerMaxWidth.'px;
				--customFont: '.($font ? $font['value'] : "'Open Sans', sans-serif").';
				--customTitleFont: '.($titleFont ? $titleFont['value'] : "'Open Sans', sans-serif").';
				--customFontAdjust: '.($font['adjust'] ?? 'none').';
				--customTitleFontAdjust: '.($titleFont['adjust'] ?? 'none').';
				--border: '.($text === Website::BLACK ? '#8883' : '#8883').';
				--textColor: '.($text === Website::BLACK ? 'var(--text)' : 'white').';
				--defaultLinkColor: '.($text === Website::BLACK ? 'black' : 'white').';
				--linkColor: '.($linkColor ?: 'var(--defaultLinkColor)').';
				--muted: '.\util\ColorUi::getMutedOnBackground($background, $text === Website::BLACK).';
				--transparent: '.($text === Website::BLACK ? '#FFF8' : '#0002').';
			}';
		$h .= '</style>';

		return $h;
	}

}
?>
