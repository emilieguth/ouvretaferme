<?php
return new class extends \data\UpgradeLib {

	/*
	 * Les deux énumérations se gardent chacune : une base où l'une est déjà passée reçoit l'autre seule. Les
	 * valeurs s'ajoutent en fin d'énumération, ce qui laisse les lignes en place et se fait sans copie.
	 */

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if($this->hasModeSubscription($base) === FALSE) {
				return FALSE;
			}

			if($this->hasFeatureProofApi($base) === FALSE) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if($this->hasModeSubscription($base) === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.userTos MODIFY COLUMN mode enum(\'signup\',\'tacit\',\'historic\',\'explicit\',\'feature\',\'subscription\') CHARACTER SET ascii COLLATE ascii_bin NOT NULL, ALGORITHM=INSTANT');
			}

			if($this->hasFeatureProofApi($base) === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.userTos MODIFY COLUMN feature enum(\'proof\',\'accounting-help\',\'bank-statement\',\'sales-import\',\'loan\',\'proof-email\',\'proof-api\') CHARACTER SET ascii COLLATE ascii_bin NULL, ALGORITHM=INSTANT');
			}

		}

	}

	private function hasModeSubscription(string $base): bool {

		return str_contains(\data\SchemaLib::getColumnType($base, 'userTos', 'mode'), "'subscription'");

	}

	private function hasFeatureProofApi(string $base): bool {

		return str_contains(\data\SchemaLib::getColumnType($base, 'userTos', 'feature'), "'proof-api'");

	}

};
?>
