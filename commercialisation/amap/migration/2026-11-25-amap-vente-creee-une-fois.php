<?php
return new class extends \data\UpgradeLib {

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'amapSubscriptionDistribution', 'saleCreatedAt') === FALSE) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			// Nullable sans défaut : l'ancien code insère une ligne sans connaître la colonne, et une ligne
			// sans marque reste à servir, comme avant la colonne.
			if(\data\SchemaLib::hasColumn($base, 'amapSubscriptionDistribution', 'saleCreatedAt') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.amapSubscriptionDistribution
					ADD COLUMN saleCreatedAt datetime NULL AFTER postponedTo,
					ALGORITHM=INSTANT');
			}

		}

	}

};
?>
