<?php
namespace shop;

/**
 * Banc de contrôle des thèmes de boutique.
 *
 * L'interface se contente de poser les commandes et un tableau vide : toutes
 * les mesures se font dans le navigateur, sur des cadres chargés à la volée.
 */
class AuditUi {

	public function __construct() {
		\Asset::css('shop', 'audit.css');
		\Asset::js('shop', 'audit.js');
	}

	public function get(\Collection $cShop, string $fqn, \Collection $cDesign): string {

		$h = '<div class="audit-intro">';
			$h .= '<p>';
				$h .= s("Chaque combinaison est chargée dans un cadre, puis mesurée. Une combinaison sans anomalie n'apparaît pas dans le tableau : seul ce qui cloche est listé.");
			$h .= '</p>';
			$h .= '<p class="audit-warning">';
				$h .= s("La boutique auditée doit avoir une vente ouverte et des produits : sans carte à mesurer, l'audit ne conclut rien.");
			$h .= '</p>';
		$h .= '</div>';

		$h .= '<div class="audit-controls">';

			$h .= '<label>';
				$h .= '<span>'.s("Boutique").'</span>';
				$h .= '<select id="audit-shop">';
					foreach($cShop as $eShop) {
						$h .= '<option value="'.encode($eShop['fqn']).'" '.($eShop['fqn'] === $fqn ? 'selected' : '').'>';
							$h .= encode($eShop['name']).' — '.encode($eShop['customDisplay']).' / '.encode($eShop['productInput']);
						$h .= '</option>';
					}
				$h .= '</select>';
			$h .= '</label>';

			$h .= '<label>';
				$h .= '<span>'.s("Largeurs").'</span>';
				$h .= '<input type="text" id="audit-widths" value="1600, 1024, 768, 360" />';
			$h .= '</label>';

			$h .= '<label>';
				$h .= '<span>'.s("Étape").'</span>';
				$h .= '<select id="audit-steps">';
					$h .= '<option value="all">'.s("Les quatre étapes").'</option>';
					$h .= '<option value="produits">'.s("Choix des produits").'</option>';
					$h .= '<option value="panier">'.s("Panier").'</option>';
					$h .= '<option value="paiement">'.s("Paiement").'</option>';
					$h .= '<option value="confirmation">'.s("Confirmation").'</option>';
				$h .= '</select>';
			$h .= '</label>';


			$h .= '<label>';
				$h .= '<span>'.s("Affichage").'</span>';
				$h .= '<select id="audit-display">';
					$h .= '<option value="all">'.s("Grille et ligne").'</option>';
					$h .= '<option value="grid">'.s("En grille").'</option>';
					$h .= '<option value="line">'.s("Une ligne par produit").'</option>';
				$h .= '</select>';
			$h .= '</label>';

			$h .= '<a class="btn btn-primary" onclick="ShopAudit.run(this)">'.s("Lancer l'audit").'</a>';

		$h .= '</div>';

		$h .= '<div id="audit-templates" data-templates="'.encode(implode(',', $cDesign->getIds())).'"></div>';

		$h .= '<div id="audit-progress" class="audit-progress"></div>';
		$h .= '<div id="audit-results"></div>';

		return $h;

	}

}
?>
