<?php
return new class extends \data\UpgradeLib {

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::isNullable($base, 'learningDateEnrollment', 'trainee') === FALSE) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::isNullable($base, 'learningDateEnrollment', 'trainee') === FALSE) {
				// Le type de la colonne se relit sur la base : seul NULL change, et le script ne recopie pas les valeurs de l'enum.
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.learningDateEnrollment MODIFY COLUMN trainee '.\data\SchemaLib::getColumnType($base, 'learningDateEnrollment', 'trainee').' CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL, ALGORITHM=INPLACE, LOCK=NONE');
			}

		}

	}

};
?>
