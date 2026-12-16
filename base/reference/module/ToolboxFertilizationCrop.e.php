<?php
namespace reference;

/**
 * Une espèce du référentiel des besoins en fertilisation : ce que sa récolte emporte par tonne, et ses
 * rendements de référence (`ToolboxFertilizationYield`). Le référentiel est commun à toutes les structures et
 * ne s'écrit que par `toolbox\FertilizationLib::seedReference()`, il se lit donc sans condition.
 */
class ToolboxFertilizationCrop extends ToolboxFertilizationCropElement {

	// La valeur du champ de l'espèce quand on saisit soi-même ce que la culture mobilise, et l'index
	// de ces trois champs (`nitrogen[manual]`).
	const MANUAL = 'manual';

	public function canRead(): bool {
		return TRUE;
	}

	public function canWrite(): bool {
		return FALSE;
	}

}
?>
