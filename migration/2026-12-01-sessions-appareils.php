<?php
return new class extends \data\UpgradeLib {

	// Les colonnes que l'écran « Mes sessions » montre pour un appareil qui se reconnecte seul, toutes nulles pour une
	// chaîne de reconnexion posée avant le code du lot. Les types sont ceux de `userLog`, dont l'adresse et l'appareil
	// sont les mêmes.
	private const COLUMNS = [
		'createdAt' => 'datetime NULL',
		'ip' => 'int NULL',
		'device' => 'enum(\'web\',\'app\',\'mobile-web\',\'tablet-web\',\'crawler\') CHARACTER SET ascii COLLATE ascii_bin NULL',
	];

	public function check(): bool {

		foreach($this->getBases() as $base) {
			foreach(array_keys(self::COLUMNS) as $column) {
				if(\data\SchemaLib::hasColumn($base, 'userUserAuto', $column) === FALSE) {
					return FALSE;
				}
			}
		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {
			foreach(self::COLUMNS as $column => $definition) {
				if(\data\SchemaLib::hasColumn($base, 'userUserAuto', $column) === FALSE) {
					\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`userUserAuto` ADD COLUMN `'.$column.'` '.$definition.', ALGORITHM=INSTANT');
				}
			}

			// Le défaut que pose `dev/module` pour une adresse (127.0.0.1, comme `userLog.ip`) ne vient qu'après l'ajout :
			// posé avec lui, il remplirait les lignes déjà là, qui doivent rester sans adresse
			\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`userUserAuto` ALTER COLUMN `ip` SET DEFAULT 2130706433, ALGORITHM=INSTANT');
		}

	}

};
?>
