<?php
namespace reference;

/**
 * La liste des organismes contre lesquels une variété se déclare résistante. Le relevé des résistances
 * est abandonné et la table gardée sans usage dans le produit (décidé le 2026-10-31) : personne n'a de
 * droit de lecture ni d'écriture sur elle.
 */
class PlantPathogen extends PlantPathogenElement {

	public function canRead(): bool {
		return FALSE;
	}

}
?>
