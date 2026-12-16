<?php
return new class extends \data\UpgradeLib {

	const TABLES = ['gameFood', 'gameFriend', 'gameGrowing', 'gameHistory', 'gamePlayer', 'gameTile'];

	const IRREVERSIBLE = 'Les six tables du jeu de Noël, avec les joueurs, leurs plateaux, leurs amitiés et leur historique, sur la base commune et la démonstration';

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
