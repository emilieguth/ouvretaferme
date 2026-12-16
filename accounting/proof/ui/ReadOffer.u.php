<?php
namespace proof;

/**
 * Le panneau qu'ouvre le cachet d'un justificatif non lu à une structure sans l'offre qui donne la
 * lecture (AP-5, motif offre-verrou) : l'affiche de l'écran fermé de la lecture, avec ses mots
 * (StructureUi::getObserverEntries('getClosedTextEntries')), un ticket en exemple et le justificatif tel que la lecture l'aurait rempli
 * sous sa phrase, puis le pied de l'offre (planche validée le 2026-11-17). L'exemple est figé : lire un
 * justificatif de la structure pour le montrer serait l'appel facturé que la porte ferme.
 */
class ReadOfferUi {

	public static function url(): string {
		return \structure\StructureUi::urlConnected('/proof/readOffer');
	}

	public function get(\structure\Structure $eStructure, array $page): \Panel {

		[$title, $word, $content] = first(\structure\StructureUi::getObserverEntries('getClosedTextEntries', $eStructure, $page));

		$offer = first(\structure\StructureUi::getObserverEntries('getClosedOfferEntries', $eStructure, $page));
		$offer['text'] = '<a href="'.encode(first(\structure\StructureUi::getObserverEntries('getOfferUrlEntries', $eStructure, NULL))['url']).'">'.s("Comparer les offres").'</a>';

		$h = \main\DesignUi::getStartPoster(
			title: $title,
			word: $word,
			content: $content,
			// L'exemple a deux moitiés, le ticket et le justificatif rempli, qui s'écrasent côte à côte dans l'emplacement de l'illustration
			below: $this->getComparison(),
			offer: $offer,
			offerLast: TRUE,
			offerFriendBesideName: TRUE,
			bounded: TRUE
		);

		return new \Panel(
			id: 'panel-proof-read-offer',
			title: s("Un justificatif lu à son dépôt"),
			documentTitle: s("Lecture automatique des justificatifs"),
			body: $h
		);

	}

	protected function getComparison(): string {

		$example = $this->getExample();

		$h = '<div class="util-offer-preview">';

			$h .= '<div>';
				$h .= '<div class="util-offer-preview-label">'.s("Un ticket déposé, en exemple").'</div>';
				$h .= $this->getReceipt($example);
			$h .= '</div>';

			$h .= '<div class="util-offer-preview-arrow">'.\Asset::icon('arrow-right').'</div>';

			$h .= '<div>';
				$h .= '<div class="util-offer-preview-label">'.s("Le justificatif, rempli par la lecture").'</div>';
				$h .= $this->getValues($example);
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	// Le ticket figuré tel qu'un magasin l'imprime.
	public function getReceipt(array $example): string {

		$h = '<div class="util-offer-receipt">';

			$h .= '<div><b>'.mb_strtoupper($example['thirdParty']).'</b></div>';
			$h .= '<div><span>'.\util\DateUi::numeric($example['date'], \util\DateUi::DATE).'</span><span>'.$example['number'].'</span></div>';

			$h .= '<hr/>';

			foreach($example['lines'] as [$name, $price]) {
				$h .= '<div><span><span class="util-offer-receipt-name">'.$name.'</span></span><span>'.\util\TextUi::number($price, 2).'</span></div>';
			}

			$h .= '<hr/>';

			$h .= '<div><span><b>'.s("Total TTC").'</b></span><span><b>'.\util\TextUi::number($example['amount'], 2).'</b></span></div>';
			$h .= '<div><span>'.s("dont TVA {rate} %", ['rate' => \util\TextUi::number($example['vatRate'], NULL)]).'</span><span>'.\util\TextUi::number($example['vat'], 2).'</span></div>';

		$h .= '</div>';

		return $h;

	}

	// Les lignes de la présentation d'un justificatif que la lecture renseigne (`ProofUi::getPresentation()`).
	protected function getValues(array $example): string {

		$h = '<dl class="util-presentation util-presentation-1">';

			$h .= '<dt>'.s("Tiers").'</dt>';
			$h .= '<dd>'.$example['thirdParty'].'</dd>';

			$h .= '<dt>'.s("Type").'</dt>';
			$h .= '<dd>'.ProofUi::p('nature')->values[Proof::RECEIPT].'</dd>';

			$h .= '<dt>'.s("Date").'</dt>';
			$h .= '<dd>'.\util\DateUi::numeric($example['date'], \util\DateUi::DATE).'</dd>';

			$h .= '<dt>'.s("Montant").'</dt>';
			$h .= '<dd>';
				$h .= \util\TextUi::money($example['amount']).' <span class="util-annotation">'.s("TTC").'</span>';
				$h .= '<div class="util-annotation">'.s("dont TVA {value}", ['value' => \util\TextUi::money($example['vat'])]).'</div>';
			$h .= '</dd>';

			$h .= '<dt>'.s("Référence").'</dt>';
			$h .= '<dd>'.$example['number'].'</dd>';

		$h .= '</dl>';

		return $h;

	}

	// Repris par la présentation des justificatifs (`PreviewUi`), qui ne lit non plus aucun justificatif de la structure.
	public function getExample(): array {

		return [
			'thirdParty' => s("Quincaillerie des Exemples"),
			'date' => '2026-10-08',
			'number' => 'T-0458',
			'lines' => [
				[s("Vis inox 4x40 x100"), 12.90],
				[s("Collier serrage x50"), 8.50],
				[s("Tuyau arrosage 25 m"), 37.00],
			],
			'amount' => 58.40,
			'vatRate' => 20,
			'vat' => 9.73,
		];

	}

}
?>
