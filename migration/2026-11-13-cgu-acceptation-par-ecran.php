<?php
return new class extends \data\UpgradeLib {

	/*
	 * Les deux changements se gardent chacun : une base où l'un est déjà passé reçoit l'autre seul. La valeur
	 * `feature` s'ajoute en fin d'énumération, ce qui laisse les lignes en place et se fait sans copie.
	 */

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if($this->hasModeFeature($base) === FALSE) {
				return FALSE;
			}

			if(\data\SchemaLib::hasColumn($base, 'userTos', 'feature') === FALSE) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if($this->hasModeFeature($base) === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.userTos MODIFY COLUMN mode enum(\'signup\',\'tacit\',\'historic\',\'explicit\',\'feature\') CHARACTER SET ascii COLLATE ascii_bin NOT NULL, ALGORITHM=INSTANT');
			}

			// Les acceptations déjà en base ne viennent d'aucun écran : elles restent nulles.
			if(\data\SchemaLib::hasColumn($base, 'userTos', 'feature') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.userTos ADD COLUMN feature enum(\'proof\',\'accounting-help\',\'bank-statement\',\'sales-import\',\'loan\') CHARACTER SET ascii COLLATE ascii_bin NULL AFTER mode, ALGORITHM=INSTANT');
			}

		}

	}

	private function hasModeFeature(string $base): bool {

		return str_contains(\data\SchemaLib::getColumnType($base, 'userTos', 'mode'), "'feature'");

	}

};
?>
