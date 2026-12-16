<?php
namespace proof;

/**
 * La page des justificatifs d'une structure sans l'offre (décidée le 2026-12-12, sur le modèle de l'import de ventes,
 * `external\PreviewUi`) : l'affiche posée sur la forme de la liste, un ticket figuré, les documents qui se déposent, puis
 * l'offre Gestion. Le ticket est l'exemple figé de la lecture (`ReadOfferUi::getExample()`) : la page ne lit aucun
 * justificatif de la structure.
 */
class PreviewUi {

	public function __construct() {
		\Asset::css('proof', 'proof.css');
	}

	public function getLocked(\structure\Structure $eStructure, array $page): string {

		$uiReadOffer = new ReadOfferUi();

		$poster = \main\DesignUi::getStartPoster(
			title: s("La fonctionnalité des justificatifs est accessible aux abonnés."),
			word: s("des justificatifs"),
			art: $uiReadOffer->getReceipt($uiReadOffer->getExample()),
			pills: [
				['receipt', ProofUi::p('nature')->values[Proof::INVOICE], '', 'accounting'],
				['printer', ProofUi::p('nature')->values[Proof::RECEIPT], '', 'accounting'],
				['arrow-counterclockwise', ProofUi::p('nature')->values[Proof::CREDIT_NOTE], '', 'accounting'],
				['person-vcard', ProofUi::p('nature')->values[Proof::PAYSLIP], '', 'accounting'],
			],
			offer: first(\structure\StructureUi::getObserverEntries('getClosedOfferEntries', $eStructure, $page)),
			offerLast: TRUE,
			offerFriendBesideName: TRUE
		);

		return '<div class="proof-locked">'.\main\DesignUi::getLockedPoster($this->getLockedShapes(), $poster).'</div>';

	}

	// Des rangées de barres comme les lignes de la liste : le dépôt, le nom, l'état, la date, le montant, le dossier.
	protected function getLockedShapes(): string {

		$h = '';

		foreach(array_merge(...array_fill(0, 4, [[7, 14, 8, 6, 10, 6], [7, 11, 6, 9, 6], [7, 15, 9, 6, 8, 6], [7, 12, 6, 8]])) as $widths) {
			$h .= \main\DesignUi::getLockedLegend($widths);
		}

		return $h;

	}

}
?>
