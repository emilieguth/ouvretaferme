<?php
namespace quotation;

/**
 * Ce que la réciprocité ferme, dit à l'endroit où le manque se voit.
 *
 * La carte rouge disparaît : elle annonçait au-dessus du tableau ce que le
 * tableau ne montrait pas, et le lecteur devait faire le rapprochement seul. Les
 * colonnes réservées se voilent désormais dans la grille, et le déverrouillage se
 * pose **une fois**, en tête de tableau.
 *
 * ⚠️ **La trame ne recouvre aucune valeur.** Elle remplace le tiret dans le
 * `return` anticipé des cellules, là où rien n'est calculé : `addOwnPrices()` ne
 * tourne pas pour un non-contributeur (`page/result.p.php`), donc `deviation` vaut
 * NULL et le prix propre n'existe pas. Un voile CSS posé sur le vrai chiffre le
 * laisserait dans le DOM, lisible à l'inspecteur, et transformerait une réserve en
 * illusion de réserve.
 */
class PanelUi {

	public function __construct() {
		\Asset::css('quotation', 'quotation.css');
		\Asset::css('quotation', 'panel.css');
	}

	/**
	 * Le déverrouillage, posé une fois en tête de tableau.
	 *
	 * Il porte le texte que la carte rouge portait : c'est désormais le seul endroit
	 * où le lecteur peut apprendre ce qui est ouvert et ce qui se gagne.
	 */
	public function getUnlock(\structure\Structure $eStructure): string {

		$h = '<div class="util-cards util-cards-1 mb-1">';

			$h .= '<a href="'.QuotationUi::url($eStructure).'" class="util-deck panel-unlock">';

				// Le bouton en `span` et non en `a` : le deck entier est déjà le lien, et
				// un <a> dans un <a> ne se pose pas. Il porte l'allure du geste, le deck
				// porte le clic, et c'est ce bouton qui tient lieu de chevron.
				$action = '<span class="btn btn-secondary panel-unlock-action">'.s("Transmettre mes prix").'</span>';

				// L'écran promis, montré plutôt que décrit : la synthèse d'un contributeur,
				// inclinée et coupée par le bord du deck, qui se redresse au survol.
				// Une image et non le vrai bloc — le lecteur n'a pas les données qui le
				// remplissent, et un bloc vide ne promet rien.
				$preview = '<div class="panel-unlock-preview">';
					$preview .= \Asset::image('quotation', 'synthesis.png', ['alt' => s("La synthèse de vos réponses"), 'width' => 1400, 'height' => 636]);
				$preview .= '</div>';

				$h .= \main\DesignUi::getDeckHead(
					'lock-fill',
					'commercialisation',
					s("Renseignez vos prix pour accéder aux données complètes !"),
					s("Les prix ci-dessous sont ouverts à tous. Votre position, votre écart à la moyenne et les données régionales sont réservés aux producteurs qui transmettent les leurs."),
					more: $action,
					after: $preview,
					large: TRUE
				);

			$h .= '</a>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * La trame d'une cellule réservée.
	 *
	 * Un `<span>` vide : il n'y a rien à cacher puisqu'il n'y a rien dedans.
	 */
	public function getVeil(): string {

		return '<span class="panel-veil"></span>';

	}

}
?>
