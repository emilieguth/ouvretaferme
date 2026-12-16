<?php
namespace reference;

class PlantVariety extends PlantVarietyElement {

	// Les variétés de référence que les copies citent : aucun écran ni aucune API ne les écrit.
	public function canRead(): bool {
		return TRUE;
	}

	public function canWrite(): bool {
		return FALSE;
	}

}
?>
