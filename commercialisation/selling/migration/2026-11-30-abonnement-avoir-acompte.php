<?php
return new class extends \data\UpgradeLib {

	/*
	 * La colonne et son index s'ajoutent séparément, chacun derrière sa garde : un passage interrompu entre les deux se
	 * reprend sans lever « Duplicate column ». L'index se reconnaît à sa colonne, et non à son nom, que le cadriciel tire
	 * du rang dans la liste du `.yml`. Aucune reprise : aucune facture d'avoir d'acompte n'existe avant ce script.
	 */
	public function check(): bool {

		foreach($this->getBases() as $base) {
			if(
				\data\SchemaLib::hasColumn($base, 'sellingInvoice', 'creditNoteOf') === FALSE or
				$this->hasIndex($base) === FALSE
			) {
				return FALSE;
			}
		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'sellingInvoice', 'creditNoteOf') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`sellingInvoice` ADD COLUMN `creditNoteOf` int unsigned NULL DEFAULT NULL AFTER `depositPayment`, ALGORITHM=INSTANT');
			}

			if($this->hasIndex($base) === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`sellingInvoice` ADD KEY `sellingInvoice_index_6` (`creditNoteOf`), ALGORITHM=INPLACE, LOCK=NONE');
			}

		}

	}

	private function hasIndex(string $base): bool {
		return in_array(['creditNoteOf'], \data\SchemaLib::getIndexes($base, 'sellingInvoice'), TRUE);
	}

};
?>
