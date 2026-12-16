<?php
return new class extends \data\UpgradeLib {

	/*
	 * La colonne et son index s'ajoutent séparément, chacun derrière sa garde : un passage interrompu entre les deux
	 * se reprend sans lever « Duplicate column ». Aucune reprise : une section sans ancre garde NULL, que l'index
	 * UNIQUE admet autant de fois qu'il le faut.
	 */
	public function check(): bool {

		foreach($this->getBases() as $base) {
			if(
				\data\SchemaLib::hasColumn($base, 'block', 'anchor') === FALSE or
				\data\SchemaLib::hasIndex($base, 'block', 'block_unique_0') === FALSE
			) {
				return FALSE;
			}
		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'block', 'anchor') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.block ADD COLUMN anchor VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL AFTER settings, ALGORITHM=INSTANT');
			}

			if(\data\SchemaLib::hasIndex($base, 'block', 'block_unique_0') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.block ADD UNIQUE KEY block_unique_0 (owner(50), reference, anchor(60)), ALGORITHM=INPLACE, LOCK=NONE');
			}

		}

	}

};
?>
