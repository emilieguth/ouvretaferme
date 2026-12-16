<?php
return new class extends \data\UpgradeLib {

	/*
	 * Le script vit dans son package, que `data/upgrade` ne lit que là où il est installé
	 * (`UpgradeLib::getDirectories()`) ; la garde de `check()` le redit.
	 */

	public function check(): bool {

		if(\structure\StructureSetting::hasAccountingApp() === FALSE) {
			return TRUE;
		}

		foreach($this->getBases() as $base) {

			if(str_contains(\data\SchemaLib::getColumnType($base, 'companyProofRegister', 'nature'), "'bank-statement'") === FALSE) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		if(\structure\StructureSetting::hasAccountingApp() === FALSE) {
			return;
		}

		foreach($this->getBases() as $base) {

			// Une valeur ajoutée en fin de liste ne recopie pas la table
			if(str_contains(\data\SchemaLib::getColumnType($base, 'companyProofRegister', 'nature'), "'bank-statement'") === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.companyProofRegister MODIFY COLUMN nature enum(\'invoice\',\'credit-note\',\'receipt\',\'other\',\'cash-withdrawal\',\'cash-deposit\',\'payment-notice\',\'social-contribution\',\'payment-schedule\',\'tax-payment\',\'cheque-deposit\',\'reminder\',\'payout-statement\',\'payslip\',\'bank-statement\') CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL, ALGORITHM=INSTANT');
			}

		}

	}

};
?>
