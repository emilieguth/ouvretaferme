<?php
return new class extends \data\UpgradeLib {

	/**
	 * Sous l'échéancier, le producteur fixe le montant minimum d'une échéance (`Contract.paymentMin`) :
	 * quand le montant d'une souscription ne le permet pas, l'adhérent règle en moins de fois. La
	 * colonne naît vide, et vide vaut « aucun minimum », le partage de tous les contrats existants.
	 */
	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'amapContract', 'paymentMin') === FALSE) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'amapContract', 'paymentMin') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.amapContract
					ADD COLUMN paymentMin SMALLINT UNSIGNED NULL AFTER paymentCounts,
					ALGORITHM=INSTANT');
			}

		}

	}

};
?>
