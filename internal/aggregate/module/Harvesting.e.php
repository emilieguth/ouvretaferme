<?php
namespace aggregate;

class Harvesting extends HarvestingElement {

	// Aucune page ne sert la table : la carte ne lit que les disques de PlantingLib::getDiscs().
	public function canRead(): bool {
		return FALSE;
	}

}
?>
