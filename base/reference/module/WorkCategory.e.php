<?php
namespace reference;

class WorkCategory extends WorkCategoryElement {

	// Les catégories que chaque structure neuve recopie : aucun écran ni aucune API ne les écrit.
	public function canRead(): bool {
		return TRUE;
	}

	public function canWrite(): bool {
		return FALSE;
	}

}
?>
