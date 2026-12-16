<?php
namespace quotation;

class Tracking extends TrackingElement {

	public function canRead(): bool {
		return TRUE;
	}

	/**
	 * Le suivi automatique d'une cotation.
	 *
	 * La cotation est relue et hydratée ici plutôt que dans la page : l'unité qu'on
	 * en tire sert ensuite à décider si le suivi peut tenir, et une page qui la
	 * charge à sa façon fait diverger le web de l'API.
	 *
	 * Seule une cotation que l'écran de saisie propose à la structure se suit, jamais celle d'un
	 * groupe qu'elle n'alimente pas ni d'une filière qu'elle ne suit pas (`SuggestionLib::getProposedById()`).
	 */
	public static function properties(\PropertyList $l): void {

		$l->property('quotation')
			->addAfterCheck('active', function(Quotation $eQuotation): bool {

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
