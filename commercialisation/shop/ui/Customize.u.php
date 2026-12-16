<?php
namespace shop;

/**
 * Barre de personnalisation, posée sur la boutique elle-même.
 *
 * Le producteur habille sa boutique en la regardant, et non dans une vignette
 * au fond d'un formulaire. Tout se joue dans l'URL — la boutique est rendue par
 * le serveur avec les réglages qu'on lui passe — jusqu'à l'enregistrement.
 *
 * La barre prend la place du résumé de panier, qui n'a rien à faire là quand on
 * ne fait pas ses courses : c'est le seul emplacement dont la page réserve déjà
 * la hauteur, donc rien ne se décale et l'on juge la mise en page telle qu'elle
 * sera.
 *
 * Elle n'emprunte aucun style au thème. Les douze thèmes redéfinissent --radius,
 * --secondary, l'encre des menus et le dessin des boutons : une barre qui s'y
 * raccrocherait changerait d'allure à chaque essai, et deviendrait illisible sur
 * les thèmes sombres.
 */
class CustomizeUi extends \main\CustomizeUi {

	public function __construct() {

		parent::__construct();

		\Asset::css('shop', 'customize.css');
		\Asset::js('shop', 'customize.js');

	}

	protected function getJs(): string {
		return 'ShopCustomize';
	}

	public function get(Shop $eShop, \Collection $cDesign, array $reglages): string {

		// L'enregistrement rejoue l'état complet et non les seuls réglages présents
		// dans l'URL : un réglage qu'on n'a pas touché ne doit pas être effacé au
		// passage.
		// « Quitter » ramène à la gestion de la boutique, d'où l'on vient : rester
		// sur la boutique publique laisserait le producteur à l'endroit qu'il vient
		// justement de finir de régler. L'adresse est calculée ici, le domaine de
		// l'application n'étant pas celui des boutiques.
		$manage = \Lime::getUrl().ShopUi::adminUrl($eShop['structure'], $eShop);

		$h = '<div id="shop-customize-bar" class="customize-bar customize-bar-bottom" data-shop="'.$eShop['id'].'" data-manage="'.encode($manage).'" data-settings="'.encode(json_encode($reglages)).'">';

			// Repliée, la barre ne montre plus que cette poignée : sans elle, il ne
			// resterait rien à cliquer pour la rouvrir.
			$h .= '<a class="customize-unfold" onclick="ShopCustomize.toggle()">'.\Asset::icon('sliders').'</a>';

			$h .= '<div class="customize-panel">';

				$h .= '<div class="customize-options">';

					$h .= $this->getDesigns(s("Thème"), $cDesign, $reglages['customDesign']);
					$h .= $this->getColors($reglages);
					$h .= $this->getFonts($reglages);
					$h .= $this->getDisplay($reglages['customDisplay']);

				$h .= '</div>';

				$h .= $this->getActions($eShop['structure'], $eShop['customizable']);

				$h .= '<a class="customize-close" onclick="ShopCustomize.cancel()">'.\Asset::icon('x-circle').'</a>';

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * La couleur contrastante reste libre — c'est celle de la marque — tandis que
	 * l'arrière plan se choisit dans une palette fermée : les thèmes le diluent
	 * en nappes, en dégradés et en voiles, où une teinte soutenue devient
	 * illisible.
	 *
	 * Sous 768px, les deux réglages tiennent la moitié de la barre : ils passent
	 * derrière un bouton qui rappelle les couleurs en cours, et le CSS décide
	 * lequel des deux affichages s'applique.
	 */
	protected function getColors(array $reglages): string {

		$h = '<div class="customize-colors">';

			$h .= '<a class="customize-colors-toggle" onclick="Customize.toggleColors(this)">';
				$h .= '<span class="customize-colors-preview">';
					$h .= '<span style="background-color: '.encode($reglages['customColor'] ?? '').'" '.($reglages['customColor'] === NULL ? 'data-customize-default="--secondary"' : '').'></span>';
					$h .= '<span style="background-color: '.encode($reglages['customBackground'] ?? '').'" '.($reglages['customBackground'] === NULL ? 'data-customize-default="--background"' : '').'></span>';
				$h .= '</span>';
				$h .= s("Couleurs");
				$h .= \Asset::icon('chevron-up');
			$h .= '</a>';

			$h .= '<div class="customize-popover">';

				$h .= '<div class="customize-group">';
					$h .= '<span class="customize-label">'.s("Couleur").'</span>';
					$h .= '<div class="customize-choices">';
						$h .= '<label class="customize-color">';
							// Le changement se déclenche au relâchement et non à chaque
							// mouvement : la boutique est rendue par le serveur, un
							// rechargement par pixel parcouru serait intenable.
							$h .= '<input type="color" value="'.encode($reglages['customColor'] ?? '#000000').'" '.($reglages['customColor'] === NULL ? 'data-customize-default="--secondary"' : '').' onchange="ShopCustomize.set(\'customColor\', this.value)"/>';
						$h .= '</label>';
					$h .= '</div>';
				$h .= '</div>';

				$h .= '<div class="customize-group">';
					$h .= '<span class="customize-label">'.s("Arrière plan").'</span>';
					// Deux rangées alignées teinte par teinte : la même couleur se retrouve
					// au même rang, à peine posée en haut, plus franche en bas.
					$h .= $this->getBackgrounds(['customBackground' => $reglages['customBackground'] ?? ShopSetting::BACKGROUND_DEFAULT]);
				$h .= '</div>';

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	protected function getDisplay(string $actuel): string {

		return $this->getChoices(s("Produits"), 'customDisplay', [
			Shop::GRID => s("En grille"),
			Shop::LINE => s("Une ligne par produit")
		], $actuel);

	}

}
?>
