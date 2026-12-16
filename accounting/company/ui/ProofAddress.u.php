<?php
namespace company;

class ProofAddressUi {

	/**
	 * L'adresse de dépôt dans la fiche de la page des justificatifs, masquée en partie comme le numéro d'un compte
	 * bancaire : une capture de la page partagée la donnerait à qui la voit, et toute pièce jointe qu'on y envoie
	 * devient un justificatif de la structure (décidé le 2026-10-30). « Copier » la prend entière dans un nœud caché,
	 * que `doCopy()` lit par son `textContent` comme le bouton de « Mes justificatifs » (`getCopyButton()`).
	 * L'adresse reçue est celle de `ProofAddressLib::getCurrent()` : pendant les 48 h où la suivante est
	 * née, c'est elle (E-1c), l'ancienne restant valable jusqu'à son expiration sans plus avoir à être
	 * donnée à personne.
	 */
	public function getRecordItem(ProofAddress $eProofAddress): string {

		if($eProofAddress->empty()) {
			return '';
		}

		// Trop longue pour la rangée au téléphone, l'adresse se coupe avant l'arobase et nulle part dans le domaine : le
		// début masqué sur une ligne, @domaine sur la suivante (proof.css). « Copier » la suit dans la valeur, comme le
		// bouton d'une adresse (`.util-record-value > .btn`, component.css) : en colonne de geste, il lui prendrait la
		// largeur du domaine au téléphone
		[$local, $domain] = explode('@', self::getEmailMasked($eProofAddress), 2);
		$value = encode($local).'<wbr><span class="proof-address-domain">@'.encode($domain).'</span> '.$this->getRecordCopy($eProofAddress);

		return \main\DesignUi::getRecordItem(s("Adresse de dépôt"), $value);

	}

	/**
	 * Le geste de la fiche, que l'acceptation des CGU remplace (`doAccept`). Tant qu'elles attendent, il ouvre le
	 * panneau qui les fait lire, et la page ne porte pas l'adresse entière.
	 */
	public function getRecordCopy(ProofAddress $eProofAddress): string {

		if($eProofAddress['tosFeature']) {
			return '<a href="'.self::urlAccept().'" class="btn btn-sm btn-outline-primary proof-address-copy" id="proof-address-item">'.\Asset::icon('clipboard').' '.s("Copier").'</a>';
		}

		$h = '<span id="proof-address-item">';
			$h .= '<span class="hide" id="proof-address">'.encode($eProofAddress->getEmail()).'</span>';
			$h .= \util\TextUi::copy('#proof-address', s("Adresse copiée"), s("Copier"), 'btn btn-sm btn-outline-primary proof-address-copy');
		$h .= '</span>';

		return $h;

	}

	/** Le nom lisible et le domaine gardés, le code tiré au hasard, qui seul ouvre le dépôt, en •••• (E-1b). */
	public static function getEmailMasked(ProofAddress $eProofAddress): string {

		$eProofAddress->expects(['name']);

		return ($eProofAddress['name'] === NULL ? '' : $eProofAddress['name'].'-').'••••@'.\proof\ProofSetting::EMAIL_DOMAIN;

	}

	/**
	 * `doCopy()` lit le `textContent` du porteur, qui n'a donc pas besoin d'être rendu, comme le lien d'une
	 * invitation (`structure\InviteUi::getActions()`).
	 */
	public function getCopyButton(ProofAddress $eProofAddress): string {

		if($eProofAddress->empty()) {
			return '';
		}

		if($eProofAddress['tosFeature']) {
			return '<a href="'.self::urlAccept().'" class="btn btn-outline-secondary" id="proof-address-button">'.s("Copier l'adresse de dépôt").'</a>';
		}

		$h = '<div class="hide" id="proof-address">'.encode($eProofAddress->getEmail()).'</div>';
		$h .= \util\TextUi::copy('#proof-address', s("Adresse copiée"), s("Copier l'adresse de dépôt"), 'btn btn-outline-secondary', icon: FALSE);

		return $h;

	}

	/**
	 * Un e-mail envoyé à l'adresse part à la lecture sans passer par aucun écran : tant que la personne n'a pas
	 * accepté les dernières CGU et CGV, l'adresse ne se copie qu'ici, après les avoir lues. « J'accepte » copie
	 * l'adresse dans le même geste, que le presse-papiers n'autorise qu'au clic, et poste l'acceptation.
	 */
	public function accept(\structure\Structure $eStructure, ProofAddress $eProofAddress): \Panel {

		// L'adresse copiée par `doCopy()` se lit dans un nœud caché, posé à côté du bouton
		$action = '<div class="hide" id="proof-address-accept">'.encode($eProofAddress->getEmail()).'</div>';
		$action .= \util\TextUi::copy('#proof-address-accept', s("Adresse copiée"), s("J'accepte"), 'btn btn-primary', FALSE, attributes: ['data-ajax' => self::urlDoAccept()]);

		return \main\DesignUi::getConfirmPanel(
			'panel-proof-address-accept',
			s("Avant d'utiliser l'adresse de dépôt"),
			encode($eStructure['name']),
			new \user\TosUi()->getFeatureText(\user\Tos::PROOF_EMAIL),
			$action
		);

	}

	public static function urlAccept(): string {
		return \structure\StructureUi::urlConnected('/company/proofAddress:accept');
	}

	public static function urlDoAccept(): string {
		return \structure\StructureUi::urlConnected('/company/proofAddress:doAccept');
	}

}
?>
