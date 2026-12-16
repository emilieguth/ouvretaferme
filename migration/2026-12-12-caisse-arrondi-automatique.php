<?php
return new class extends \data\UpgradeLib {

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(
				\data\SchemaLib::hasColumn($base, 'sellingConfiguration', 'marketRoundAuto') === FALSE or
				\data\SchemaLib::hasColumn($base, 'sellingSale', 'discountRound') === FALSE
			) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			// Deux colonnes à zéro par défaut, posées à leur place du .yml : aucune ligne ne se réécrit
			if(\data\SchemaLib::hasColumn($base, 'sellingConfiguration', 'marketRoundAuto') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.sellingConfiguration ADD COLUMN marketRoundAuto TINYINT(1) NOT NULL DEFAULT 0 AFTER marketRound, ALGORITHM=INSTANT');
			}

			if(\data\SchemaLib::hasColumn($base, 'sellingSale', 'discountRound') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.sellingSale ADD COLUMN discountRound DECIMAL(8,2) NOT NULL DEFAULT 0.00 AFTER discountValue, ALGORITHM=INSTANT');
			}

		}

	}

};
?>
