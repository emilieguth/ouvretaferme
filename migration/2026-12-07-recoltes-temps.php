<?php
return new class extends \data\UpgradeLib {

	// La colonne viewPlanningHarvestTime de structureMember, posée ici à l'origine, n'est plus lue :
	// 2026-12-12-recoltes-temps-colonne-retiree la retire, et un script qui la reposerait la rendrait à chaque data/upgrade.
	public function check(): bool {
		return TRUE;
	}

	public function run(): void {
	}

};
?>
