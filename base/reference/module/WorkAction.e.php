<?php
namespace reference;

class WorkAction extends WorkActionElement {

	// Les interventions que chaque structure neuve recopie : aucun écran ni aucune API ne les écrit.
	public function canRead(): bool {
		return TRUE;
	}

	public function canWrite(): bool {
		return FALSE;
	}

}
?>
