<?php
return new class extends \data\UpgradeLib {

	/**
	 * Le type Panier : la valeur `basket` de l'enum `profile` de `product`, et le drapeau `hasBaskets` de
	 * `structureFeature` qui ouvre l'entrée Paniers du menu.
	 *
	 * La valeur s'ajoute en fin de liste, ce qui ne recopie pas la table. La liste se reprend de la base
	 * plutôt que du `.yml` : une base copiée de la production porte encore les valeurs d'avant le
	 * renommage des profils, qu'un `MODIFY` écrit d'après le `.yml` retirerait en recopiant la table.
	 */

	public function check(): bool {
		foreach($this->getBases() as $base) {
			if(str_contains(\data\SchemaLib::getColumnType($base, 'product', 'profile'), "'basket'") === FALSE) {
				return FALSE;
			}
			if(\data\SchemaLib::hasColumn($base, 'structureFeature', 'hasBaskets') === FALSE) {
				return FALSE;
			}
		}
		return TRUE;
	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			$type = \data\SchemaLib::getColumnType($base, 'product', 'profile');

			if(str_contains($type, "'basket'") === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.product MODIFY COLUMN profile '.substr($type, 0, -1).',\'basket\') CHARACTER SET ascii COLLATE ascii_bin NOT NULL, ALGORITHM=INSTANT');
			}

			if(\data\SchemaLib::hasColumn($base, 'structureFeature', 'hasBaskets') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.structureFeature ADD COLUMN hasBaskets tinyint(1) NOT NULL DEFAULT 0 AFTER hasStock, ALGORITHM=INSTANT');
			}

		}

	}

};
?>
