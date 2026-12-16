<?php
return new class extends \data\UpgradeLib {

	const IRREVERSIBLE = 'Les signalements de bugs, leurs fils et leurs captures (bugReport, bugMessage, bugFile), sur la base commune et la démonstration';

	// Les captures et les messages avant le signalement dont ils dépendent.
	const TABLES = ['bugFile', 'bugMessage', 'bugReport'];

	public function check(): bool {

		foreach($this->getBases() as $base) {

			foreach(self::TABLES as $table) {

				if(\data\SchemaLib::hasTable($base, $table)) {
					return FALSE;
				}

			}

		}

		return TRUE;

	}

	public function run(): void {

		// La démonstration ne porte pas le package : `hasTable()` y saute chaque table.
		foreach($this->getBases() as $base) {

			foreach(self::TABLES as $table) {

				if(\data\SchemaLib::hasTable($base, $table)) {
					\data\SchemaLib::exec('DROP TABLE `'.$base.'`.`'.$table.'`');
				}

			}

		}

	}

};
?>
