<?php
return new class extends \data\UpgradeLib {

	/*
	 * Les événements d'accès gagnent six types (zone grise, injection, route sensible, chemin balayé par plusieurs
	 * adresses, outil d'attaque nommé, requêtage de l'API) et quatre colonnes nulles qui les décrivent. Les valeurs
	 * s'ajoutent en fin de liste de `type`, et les colonnes après `paths`, écrites sur place : aucune ligne existante
	 * ne change, et le code d'avant écrit encore toutes les siennes sans les connaître.
	 */

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if($this->lacks($base)) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasTable($base, 'securityAccessEvent') === FALSE) {
				continue;
			}

			if(str_contains(\data\SchemaLib::getColumnType($base, 'securityAccessEvent', 'type'), "'api'") === FALSE) {
				\data\SchemaLib::exec("ALTER TABLE `".$base."`.`securityAccessEvent` MODIFY COLUMN type ENUM('scan','flood','error','grey','injection','sensitive','spread','scanner','api') CHARACTER SET ascii COLLATE ascii_bin NOT NULL, ALGORITHM=INSTANT");
			}

			if(\data\SchemaLib::hasColumn($base, 'securityAccessEvent', 'tool') === FALSE) {
				\data\SchemaLib::exec("ALTER TABLE `".$base."`.`securityAccessEvent` ADD refused int unsigned NULL AFTER paths, ADD ips int unsigned NULL AFTER refused, ADD successes int unsigned NULL AFTER ips, ADD tool varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL AFTER successes, ALGORITHM=INSTANT");
			}

		}

	}

	private function lacks(string $base): bool {

		return (
			\data\SchemaLib::hasTable($base, 'securityAccessEvent') and (
				str_contains(\data\SchemaLib::getColumnType($base, 'securityAccessEvent', 'type'), "'api'") === FALSE or
				\data\SchemaLib::hasColumn($base, 'securityAccessEvent', 'tool') === FALSE
			)
		);

	}

};
?>
