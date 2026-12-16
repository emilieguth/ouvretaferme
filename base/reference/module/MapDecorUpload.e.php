<?php
namespace reference;

class MapDecorUpload extends MapDecorUploadElement {

	/**
	 * La file est celle de l'équipe de Ouvretaferme, qui n'est membre d'aucune structure : le droit ne passe pas par
	 * celle de la ligne.
	 */
	public function canRead(): bool {
		return \user\ConnectionLib::isSuper();
	}

}
?>
