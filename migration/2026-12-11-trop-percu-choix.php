<?php
return new class extends \data\UpgradeLib {

	public function check(): bool {

		foreach($this->getBases() as $base) {

			foreach(['sellingSale', 'sellingInvoice'] as $table) {
				if(
					\data\SchemaLib::hasColumn($base, $table, 'overpaidAllocation') === FALSE or
					\data\SchemaLib::hasColumn($base, $table, 'overpaidAllocationAmount') === FALSE
				) {
					return FALSE;
				}
			}

			if(str_contains(\data\SchemaLib::getColumnType($base, 'paymentWallet', 'source'), "'out-overpaid'") === FALSE) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			// Deux colonnes vides par défaut, posées après celles du règlement comme dans le .yml : aucune ligne ne se réécrit
			foreach(['sellingSale', 'sellingInvoice'] as $table) {

				if(\data\SchemaLib::hasColumn($base, $table, 'overpaidAllocation') === FALSE) {
					\data\SchemaLib::exec('ALTER TABLE '.$base.'.'.$table.' ADD COLUMN overpaidAllocation ENUM(\'tip\',\'wallet\',\'refund\',\'gap\') CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL AFTER paymentDepositAmount, ALGORITHM=INSTANT');
				}

				if(\data\SchemaLib::hasColumn($base, $table, 'overpaidAllocationAmount') === FALSE) {
					\data\SchemaLib::exec('ALTER TABLE '.$base.'.'.$table.' ADD COLUMN overpaidAllocationAmount DECIMAL(8,2) NULL DEFAULT NULL AFTER overpaidAllocation, ALGORITHM=INSTANT');
				}

			}

			// Les deux valeurs neuves s'ajoutent sans retirer ni déplacer les anciennes : l'ordre est celui du .yml
			if(str_contains(\data\SchemaLib::getColumnType($base, 'paymentWallet', 'source'), "'out-overpaid'") === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.paymentWallet MODIFY COLUMN source ENUM(\'initial\',\'in-manual\',\'in-gift-voucher\',\'in-payment\',\'in-overpaid\',\'out-sale\',\'out-invoice\',\'out-manual\',\'out-payment\',\'out-overpaid\') CHARACTER SET ascii COLLATE ascii_bin NOT NULL');
			}

		}

	}

};
?>
