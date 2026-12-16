<?php
namespace network;

/**
 * Le lien entre une personne et une ferme d'un même réseau.
 */
class ProducerPersonLib extends ProducerPersonCrud {

	// La personne vient de l'adresse, relue avec son réseau : seule la ferme se poste.
	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['producer'];
	}

}
?>
