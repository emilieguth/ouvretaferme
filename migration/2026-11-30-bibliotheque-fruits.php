<?php
return new class extends \data\UpgradeLib {

	/*
	 * Onze fruits entrent au référentiel des espèces, avec les cinq familles botaniques qui lui manquaient, puis dans
	 * chaque structure : les relevés de prix d'un réseau les cotent, et ne pouvaient pas les rattacher à une espèce.
	 *
	 * Le référentiel seul dit si le script est joué : relire les espèces de chaque structure demanderait d'ouvrir
	 * plusieurs milliers de bases. Le rattachement et la copie se rejouent sans dommage (`\plant\PlantReferenceLib`).
	 */

	const FAMILIES = [
		'anacardiaceae' => ['name' => 'Anacardiacées'],
		'ebenaceae' => ['name' => 'Ébénacées'],
		'lythraceae' => ['name' => 'Lythracées'],
		'rhamnaceae' => ['name' => 'Rhamnacées'],
		'rutaceae' => ['name' => 'Rutacées'],
	];

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(
				\data\SchemaLib::hasColumn($base, 'referencePlantFamily', 'fqn') === FALSE or
				\data\SchemaLib::hasColumn($base, 'referencePlant', 'fqn') === FALSE
			) {
				return FALSE;
			}

		}

		return (
			\reference\PlantFamily::model()->whereFqn('IN', array_keys(self::FAMILIES))->count() === count(self::FAMILIES) and
			\reference\Plant::model()->whereFqn('IN', array_keys(\plant\PlantReferenceLib::FRUITS))->count() === count(\plant\PlantReferenceLib::FRUITS)
		);

	}

	public function run(): void {

		// Les structures se lisent avant la première écriture : le contrôle ne lit que le référentiel, et un arrêt entre
		// les deux le tiendrait pour joué sans qu'aucune structure ait rien reçu.
		$cStructure = \plant\PlantReferenceLib::getStructures();

		foreach($this->getBases() as $base) {
			$this->lowerNextId($base);
		}

		\plant\PlantReferenceLib::createFamilies(self::FAMILIES, TRUE);

		$plants = \plant\PlantReferenceLib::createPlants(\plant\PlantReferenceLib::getFruits(), TRUE);

		$report = \plant\PlantReferenceLib::spread($plants, $cStructure, TRUE);

		echo implode("\n", \plant\PlantReferenceLib::getReport($plants, $report))."\n";

	}

	/**
	 * Un modèle neuf prend son id entre `ID_FLOOR` et `ID_FLOOR_OWNED` : au-dessus, il pourrait coïncider avec une
	 * espèce créée dans une structure, que les lecteurs qui prennent un même id dans l'une ou l'autre table
	 * (`\reference\PlantLib::getMixedByIds()`) confondraient avec lui. Une séquence montée au-delà par une insertion
	 * qui a fixé son id redescend, quand aucune ligne n'y est restée : InnoDB ne pose jamais la séquence sous le plus
	 * grand id de la table, et l'écriture se vérifie donc après coup.
	 */
	private function lowerNextId(string $base): void {

		if($this->getNextId($base) < \reference\PlantLib::ID_FLOOR_OWNED) {
			return;
		}

		$maxId = (int)\structure\Structure::model()->pdo()->select('SELECT MAX(id) FROM `'.$base.'`.`referencePlant`')->fetchColumn();

		if($maxId >= \reference\PlantLib::ID_FLOOR_OWNED) {
			throw new \Exception($base.'.referencePlant porte l\'id '.$maxId.', au-dessus de '.\reference\PlantLib::ID_FLOOR_OWNED.' : un modèle neuf y coïnciderait avec une espèce de structure');
		}

		\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`referencePlant` AUTO_INCREMENT = '.\reference\PlantLib::ID_FLOOR.', ALGORITHM=INPLACE, LOCK=NONE');

		if($this->getNextId($base) >= \reference\PlantLib::ID_FLOOR_OWNED) {
			throw new \Exception($base.'.referencePlant garde sa séquence au-dessus de '.\reference\PlantLib::ID_FLOOR_OWNED);
		}

	}

	private function getNextId(string $base): int {

		$create = \structure\Structure::model()->pdo()->select('SHOW CREATE TABLE `'.$base.'`.`referencePlant`')->fetch()['Create Table'];

		return preg_match('/AUTO_INCREMENT=([0-9]+)/', $create, $match) ? (int)$match[1] : 1;

	}

};
?>
