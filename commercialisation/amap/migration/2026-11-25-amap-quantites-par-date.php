<?php
return new class extends \data\UpgradeLib {

	/*
	 * Le producteur choisit, date par date, si ses adhérents lisent les quantités des compositions de
	 * ses formules (`amapDistributionHolder.contentQuantities`). Le défaut de la colonne met chaque
	 * date existante sur Oui, comme chaque date neuve : rien n'est caché tant qu'il ne le décide pas.
	 */
	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'amapDistributionHolder', 'contentQuantities') === FALSE) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'amapDistributionHolder', 'contentQuantities') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.amapDistributionHolder ADD COLUMN contentQuantities TINYINT(1) NOT NULL DEFAULT 1 AFTER message, ALGORITHM=INSTANT');
			}

		}

	}

};
?>
