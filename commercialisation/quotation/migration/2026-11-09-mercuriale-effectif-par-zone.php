<?php
return new class extends \data\UpgradeLib {

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasTable($base, 'quotationCollectArea') === FALSE) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasTable($base, 'quotationCollectArea') === FALSE) {
				\data\SchemaLib::exec('CREATE TABLE '.$base.'.quotationCollectArea (
					id INT UNSIGNED NOT NULL AUTO_INCREMENT,
					collect INT UNSIGNED NOT NULL,
					outside TINYINT(1) NOT NULL DEFAULT 0,
					area VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
					respondents SMALLINT UNSIGNED NOT NULL DEFAULT 0,
					respondentsPrivate SMALLINT UNSIGNED NOT NULL DEFAULT 0,
					respondentsPro SMALLINT UNSIGNED NOT NULL DEFAULT 0,
					createdAt DATETIME NOT NULL,
					PRIMARY KEY (id),
					UNIQUE KEY quotationCollectArea_unique_0 (collect, outside, area(12))
				) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin');
			}

		}

	}

};
?>
