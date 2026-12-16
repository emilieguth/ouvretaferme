<?php
namespace quotation;

class Response extends ResponseElement {

	public function canRead(): bool {
		return TRUE;
	}

	/**
	 * Le jeton du lien de retour. Quinze octets rendent trente caractères, la
	 * longueur exacte que la colonne fixe.
	 */
	public function getNewToken(): string {
		return bin2hex(random_bytes(15));
	}

}
?>
