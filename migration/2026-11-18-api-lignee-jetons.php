<?php
return new class extends \data\UpgradeLib {

	/*
	 * Aucune reprise : un jeton né avant les colonnes les garde vides et se lit comme le premier de sa connexion. Une
	 * connexion déjà ouverte reçoit son origine et son parent au renouvellement suivant.
	 */
	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(
				\data\SchemaLib::hasColumn($base, 'apiAccessToken', 'origin') === FALSE or
				\data\SchemaLib::hasIndex($base, 'apiAccessToken', 'apiAccessToken_index_3') === FALSE or
				\data\SchemaLib::hasColumn($base, 'apiAccessToken', 'parent') === FALSE or
				\data\SchemaLib::hasIndex($base, 'apiAccessToken', 'apiAccessToken_index_4') === FALSE
			) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'apiAccessToken', 'origin') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.apiAccessToken ADD COLUMN origin int unsigned NULL AFTER name, ALGORITHM=INSTANT');
			}

			if(\data\SchemaLib::hasIndex($base, 'apiAccessToken', 'apiAccessToken_index_3') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.apiAccessToken ADD INDEX apiAccessToken_index_3 (origin), ALGORITHM=INPLACE, LOCK=NONE');
			}

			if(\data\SchemaLib::hasColumn($base, 'apiAccessToken', 'parent') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.apiAccessToken ADD COLUMN parent int unsigned NULL AFTER origin, ALGORITHM=INSTANT');
			}

			if(\data\SchemaLib::hasIndex($base, 'apiAccessToken', 'apiAccessToken_index_4') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.apiAccessToken ADD INDEX apiAccessToken_index_4 (parent), ALGORITHM=INPLACE, LOCK=NONE');
			}

		}

	}

};
?>
