<?php
namespace selling;

class ExternalRegister extends ExternalRegisterElement {

	// Le registre ne se lit que depuis l'administration de Ouvretaferme, et ne s'écrit que par les gestes
	// sur un document ou sa vente, jamais par un geste sur la ligne elle-même.
	public function canRead(): bool {

		return \user\ConnectionLib::isSuper();

	}

}
?>
