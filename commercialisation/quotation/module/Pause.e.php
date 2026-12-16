<?php
namespace quotation;

class Pause extends PauseElement {

	public function canRead(): bool {
		return TRUE;
	}

	/**
	 * La mise en pause d'une cotation par une structure.
	 *
	 * ⚠️ La cotation est relue en base ici, et pas seulement castée. `build()` ne
	 * vérifie pas qu'un élément délégué existe : `Filter::check()` ne valide qu'un
	 * format d'id, et `ModuleModel::cast()` fabrique un élément sans lire la base. Sans
	 * ce garde, un POST forgé écrivait une ligne sur une cotation inexistante, que
	 * `PauseLib::getPairs()` rechargeait ensuite à chaque arrêté. Même motif que
	 * `Tracking.e.php` et `Product.e.php`, qui posent le garde pour la même raison.
	 *
	 * Elle est relue dans ce que l'écran de saisie propose à la structure (`SuggestionLib::getProposedById()`) :
	 * la cotation propre à un groupe qu'elle n'alimente pas, ou d'une filière qu'elle ne suit pas, se
	 * refuse comme une cotation inexistante, et une cotation retirée du référentiel ne se met pas en
	 * pause, il n'y a plus rien à ne pas transmettre.
	 */
	public static function properties(\PropertyList $l): void {

		$l->property('quotation')
			->replaceCheck(function(Quotation $eQuotation): bool {

				// Un POST sans `quotation` n'a pas d'identifiant à relire
				if($eQuotation->empty()) {
					return FALSE;
				}

				$eQuotationActive = SuggestionLib::getProposedById($this['structure'], $eQuotation['id']);

				if($eQuotationActive->empty()) {
					return FALSE;
				}

				$eQuotation->merge($eQuotationActive);

				return TRUE;

			});

	}

}
?>
