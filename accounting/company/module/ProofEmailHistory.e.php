<?php
namespace company;

class ProofEmailHistory extends ProofEmailHistoryElement {

	// Le journal porte l'adresse d'expéditeurs tiers : il ne se lit que depuis l'administration de Ouvretaferme, et ne
	// s'écrit que par la réception des e-mails.
	public function canRead(): bool {

		return \user\ConnectionLib::isSuper();

	}

}
?>
