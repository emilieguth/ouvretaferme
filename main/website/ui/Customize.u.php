<?php
namespace website;

class CustomizeUi extends \main\CustomizeUi {

	public function __construct() {

		parent::__construct();

		\Asset::css('website', 'customize.css');
		\Asset::js('website', 'customize.js');

	}

	protected function getJs(): string {
		return 'WebsiteCustomize';
	}

	public function get(Website $eWebsite, \Collection $cWebsiteDesign, array $settings): string {

		$exit = \Lime::getUrl().'/website/manage?id='.$eWebsite['structure']['id'];

		$h = '<div id="website-customize-bar" class="customize-bar customize-bar-bottom" data-url="'.encode(WebsiteUi::url($eWebsite['eWebsiteDomain'], '/customize', internalDomain: TRUE)).'" data-exit="'.encode($exit).'" data-settings="'.encode(json_encode($settings)).'">';

			// Repliée, la barre ne montre plus que cette poignée : sans elle, il ne
			// resterait rien à cliquer pour la rouvrir.
			$h .= '<a class="customize-unfold" onclick="WebsiteCustomize.toggle()">'.\Asset::icon('sliders').'</a>';

			$h .= '<div class="customize-panel">';

				$h .= '<div class="customize-options">';

					$h .= $this->getDesigns(s("Template"), $cWebsiteDesign, $settings['customDesign']);
					$h .= $this->getColors($settings);
					$h .= $this->getFonts($settings);
					$h .= $this->getText($settings['customText']);
					$h .= $this->getPosition($settings['customDesignPosition']);
					$h .= $this->getWidth($settings['customWidth']);

				$h .= '</div>';

				$h .= $this->getActions($eWebsite['structure'], $eWebsite['customizable']);

				$h .= '<a class="customize-close" onclick="WebsiteCustomize.cancel()">'.\Asset::icon('x-circle').'</a>';

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Sous 768px, les trois sélecteurs tiennent une bonne part de la barre : ils
	 * passent derrière un bouton qui rappelle les couleurs en cours, et le CSS
	 * décide lequel des deux affichages s'applique.
	 */
	protected function getColors(array $settings): string {

		$h = '<div class="customize-colors">';

		$h .= '<a class="customize-colors-toggle" onclick="Customize.toggleColors(this)">';
			$h .= '<span class="customize-colors-preview">';
				$h .= '<span style="background-color: '.encode($settings['customColor'] ?? '').'" '.($settings['customColor'] === NULL ? 'data-customize-default="--secondary"' : '').'></span>';
				$h .= '<span style="background-color: '.encode($settings['customBackground'] ?? '').'" '.($settings['customBackground'] === NULL ? 'data-customize-default="--background"' : '').'></span>';
				$h .= '<span style="background-color: '.encode($settings['customLinkColor'] ?? '').'" '.($settings['customLinkColor'] === NULL ? 'data-customize-default="--link"' : '').'></span>';
			$h .= '</span>';
			$h .= s("Couleurs");
			$h .= \Asset::icon('chevron-up');
		$h .= '</a>';

		$h .= '<div class="customize-popover">';

		$h .= '<div class="customize-group">';
			$h .= '<span class="customize-label">'.s("Couleurs").'</span>';
			$h .= '<div class="customize-choices">';

				$h .= '<label class="customize-color">';
					$h .= '<input type="color" value="'.encode($settings['customColor'] ?? '#000000').'" '.($settings['customColor'] === NULL ? 'data-customize-default="--secondary"' : '').' onchange="WebsiteCustomize.set(\'customColor\', this.value)"/>';
					$h .= '<span>'.s("contraste").'</span>';
				$h .= '</label>';

				$h .= '<label class="customize-color">';
					$h .= '<input type="color" value="'.encode($settings['customBackground'] ?? '#ffffff').'" '.($settings['customBackground'] === NULL ? 'data-customize-default="--background"' : '').' onchange="WebsiteCustomize.set(\'customBackground\', this.value)"/>';
					$h .= '<span>'.s("fond").'</span>';
				$h .= '</label>';

				$h .= '<label class="customize-color '.($settings['customLinkColor'] === NULL ? 'customize-color-unset' : '').'">';
					$h .= '<input type="color" value="'.encode($settings['customLinkColor'] ?? '#000000').'" '.($settings['customLinkColor'] === NULL ? 'data-customize-default="--link"' : '').' onchange="WebsiteCustomize.set(\'customLinkColor\', this.value)"/>';
					$h .= '<span>'.s("liens").'</span>';
				$h .= '</label>';

				if($settings['customLinkColor'] !== NULL) {
					$h .= '<a class="customize-reset" onclick="WebsiteCustomize.set(\'customLinkColor\', \'\')">'.\Asset::icon('arrow-counterclockwise').'</a>';
				}

				$h .= '<a class="customize-wand" onclick="WebsiteCustomize.magic()">'.\Asset::icon('magic').'</a>';

			$h .= '</div>';
		$h .= '</div>';

		$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	protected function getText(string $current): string {

		return $this->getChoices(s("Texte"), 'customText', [
			Website::BLACK => s("Noir"),
			Website::WHITE => s("Blanc")
		], $current);

	}

	protected function getPosition(string $current): string {

		return $this->getChoices(s("Menu"), 'customDesignPosition', [
			Website::TOP => s("En haut"),
			Website::LEFT => s("À gauche")
		], $current);

	}

	protected function getWidth(int $current): string {

		return $this->getChoices(s("Largeur"), 'customWidth', [
			800 => s("Étroit"),
			1000 => s("Moyen"),
			1200 => s("Large")
		], (string)$current);

	}

}
?>
