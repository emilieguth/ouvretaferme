<?php
return new class extends \data\UpgradeLib {

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'amapDistributionHolder', 'orderEndEmailedAt') === FALSE) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			// Nullable sans défaut : l'ancien code insère une désignation sans connaître la colonne, et une
			// désignation sans marque reste à annoncer.
			if(\data\SchemaLib::hasColumn($base, 'amapDistributionHolder', 'orderEndEmailedAt') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.amapDistributionHolder
					ADD COLUMN orderEndEmailedAt datetime NULL AFTER contentQuantities,
					ALGORITHM=INSTANT');
			}

		}

	}

};
?>
