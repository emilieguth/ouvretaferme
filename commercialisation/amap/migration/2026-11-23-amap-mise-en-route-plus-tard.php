<?php
return new class extends \data\UpgradeLib {

	// Le défaut ne se juge pas ici : `run()` le pose, et son retrait suit le déploiement
	// (`migration/2026-11-23-amap-mise-en-route-plus-tard.md`).
	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'amapConfiguration', 'startPostponed') === FALSE) {
				return FALSE;
			}

			if($this->countNull($base) > 0) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			// Un défaut d'expression : l'ancien code insère une AMAP sans connaître la colonne. MySQL
			// refuse INSTANT et INPLACE pour lui.
			if(\data\SchemaLib::hasColumn($base, 'amapConfiguration', 'startPostponed') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.amapConfiguration
					ADD COLUMN startPostponed json NOT NULL DEFAULT (JSON_ARRAY()) AFTER features,
					ALGORITHM=COPY');
			}

			// Borné aux lignes nulles : rejoué après le déploiement, il n'efface aucun « Plus tard ».
			\data\SchemaLib::exec('UPDATE '.$base.'.amapConfiguration SET startPostponed = JSON_ARRAY() WHERE JSON_TYPE(startPostponed) = \'NULL\'');

		}

	}

	private function countNull(string $base): int {

		return (int)\amap\Configuration::model()->pdo()->selectUnique('SELECT COUNT(*) FROM '.$base.'.amapConfiguration WHERE JSON_TYPE(startPostponed) = \'NULL\'');

	}

};
?>
