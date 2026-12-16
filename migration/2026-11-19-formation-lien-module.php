<?php
return new class extends \data\UpgradeLib {

	/*
	 * La colonne et son index s'ajoutent séparément, chacun derrière sa garde : un passage interrompu entre les deux
	 * se reprend sans lever « Duplicate column ». Aucune reprise : un module sans lien garde NULL, que l'index UNIQUE
	 * admet autant de fois qu'il le faut.
	 */
	public function check(): bool {

		foreach($this->getBases() as $base) {
			if(
				\data\SchemaLib::hasColumn($base, 'learningChapter', 'token') === FALSE or
				\data\SchemaLib::hasIndex($base, 'learningChapter', 'learningChapter_unique_0') === FALSE
			) {
				return FALSE;
			}
		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'learningChapter', 'token') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.learningChapter ADD COLUMN token CHAR(30) CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL AFTER position, ALGORITHM=INSTANT');
			}

			if(\data\SchemaLib::hasIndex($base, 'learningChapter', 'learningChapter_unique_0') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.learningChapter ADD UNIQUE KEY learningChapter_unique_0 (token), ALGORITHM=INPLACE, LOCK=NONE');
			}

		}

	}

};
?>
