<?php
return new class extends \data\UpgradeLib {

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::getColumnType($base, 'learningCourse', 'name') !== 'varchar(255)') {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			// Le cadriciel pose tout text8 en VARCHAR(255) : la borne de 150 signes est celle du module, et la
			// colonne garde sa définition, que l'ALTER réécrit à l'identique sans recopier la table
			if(\data\SchemaLib::getColumnType($base, 'learningCourse', 'name') !== 'varchar(255)') {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.learningCourse MODIFY name VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL');
			}

		}

	}

};
?>
