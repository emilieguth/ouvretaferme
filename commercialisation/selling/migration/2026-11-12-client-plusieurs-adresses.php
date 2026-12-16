<?php
return new class extends \data\UpgradeLib {

	const COLUMNS = ['orderFormEmail', 'deliveryNoteEmail', 'invoiceEmail'];

	/*
	 * Le jeu de caractères et la collation changent avec la longueur, dans le même `ALTER` : la longueur suffit
	 * donc à reconnaître une colonne passée.
	 */
	public function check(): bool {

		foreach($this->getBases() as $base) {
			if($this->isPlayed($base) === FALSE) {
				return FALSE;
			}
		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if($this->isPlayed($base)) {
				continue;
			}

			// utf8mb4_bin est ce que `?text8` reconstruit, comme pour `invoiceStreet1` de la même table
			\data\SchemaLib::exec('ALTER TABLE '.$base.'.sellingCustomer
				MODIFY orderFormEmail varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL,
				MODIFY deliveryNoteEmail varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL,
				MODIFY invoiceEmail varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL,
				ALGORITHM=INPLACE, LOCK=NONE');

		}

	}

	private function isPlayed(string $base): bool {

		foreach(self::COLUMNS as $column) {
			if(\data\SchemaLib::getColumnType($base, 'sellingCustomer', $column) !== 'varchar(255)') {
				return FALSE;
			}
		}

		return TRUE;

	}

};
?>
