<?php
return new class extends \data\UpgradeLib {

	/*
	 * Le référentiel n'a aucun écrivain à part les scripts de révision, et ses lignes gardent leurs ids, que les copies
	 * et les graphies citent : elles se recopient donc en SQL. Les variétés 1 et 2 restent dans `plantVariety`, où les
	 * tranches les citent. Une base dont `plantVariety` est déjà partie dans les bases de structure n'a que le
	 * référentiel à recevoir.
	 */
	private const COLUMNS = 'name, fqn, plant, tags, createdAt';
	private const MODELS = 'structure IS NULL AND id NOT IN ('.\plant\PlantSetting::VARIETY_MIX.', '.\plant\PlantSetting::VARIETY_UNKNOWN.')';

	/*
	 * Un id de modèle ne doit jamais coïncider avec celui d'une copie : `SliceLib::getVarietyById()` lit les deux tables
	 * sur la même valeur postée, et prendrait le modèle pour la copie. Les modèles déplacés gardent leurs ids, uniques
	 * puisqu'ils viennent de la table des copies ; les suivants partent de ce plancher, loin devant elle. `serial32` et
	 * les trois colonnes qui les citent sont en `int unsigned`.
	 */
	private const ID_FLOOR = 1000000000;

	/*
	 * Ce que `referencePlantVariety` ne porte pas : une valeur posée sur un modèle se perdrait au DELETE.
	 */
	private const LOST = [
		'reference' => 'reference IS NOT NULL',
		'supplierSeed' => 'supplierSeed IS NOT NULL',
		'supplierPlant' => 'supplierPlant IS NOT NULL',
		'weightSeed1000' => 'weightSeed1000 IS NOT NULL',
		'numberPlantKilogram' => 'numberPlantKilogram IS NOT NULL',
		'stock' => 'stock IS NOT NULL',
		'ratingStatus' => 'ratingStatus != \'waiting\'',
		'ratingOverall' => 'ratingOverall IS NOT NULL',
		'ratingComment' => 'ratingComment IS NOT NULL',
	];

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(
				\data\SchemaLib::hasTable($base, 'referencePlantVariety') === FALSE or
				$this->getNextId($base) < self::ID_FLOOR
			) {
				return FALSE;
			}

			if(\data\SchemaLib::hasTable($base, 'plantVariety') and $this->countModels($base) > 0) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			$this->createTable($base);

			if(\data\SchemaLib::hasTable($base, 'plantVariety')) {
				$this->moveModels($base);
			}

			if($this->getNextId($base) < self::ID_FLOOR) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`referencePlantVariety` AUTO_INCREMENT = '.self::ID_FLOOR.', ALGORITHM=INPLACE, LOCK=NONE');
			}

		}

	}

	private function createTable(string $base): void {

		if(\data\SchemaLib::hasTable($base, 'referencePlantVariety')) {
			return;
		}

		// `init()` crée la table dans la base de son modèle, toujours la base commune : la redirection la
		// fait créer dans chacune des bases de `getBases()`, démonstration comprise.
		$redirected = \ModuleModel::getRedirectedModules();
		\ModuleModel::redirectModules(['reference\\PlantVariety' => $base] + $redirected);

		try {
			new \ModuleAdministration('reference\\PlantVariety')->init();
		} finally {
			\ModuleModel::redirectModules($redirected);
		}

	}

	private function moveModels(string $base): void {

		$models = $this->countModels($base);

		if($models === 0) {
			return;
		}

		$from = '`'.$base.'`.`plantVariety`';
		$to = '`'.$base.'`.`referencePlantVariety`';

		foreach(self::LOST as $column => $condition) {

			$lost = (int)\structure\Structure::model()->pdo()->selectUnique('SELECT COUNT(*) FROM '.$from.' WHERE '.self::MODELS.' AND '.$condition);

			if($lost > 0) {
				throw new \Exception($from.'.'.$column.' is filled on '.$lost.' models, which '.$to.' does not hold, nothing is deleted');
			}

		}

		if(\data\SchemaLib::countRows($base, 'referencePlantVariety') === 0) {
			\data\SchemaLib::exec('INSERT INTO '.$to.' (id, '.self::COLUMNS.') SELECT id, '.self::COLUMNS.' FROM '.$from.' WHERE '.self::MODELS);
		}

		if(\data\SchemaLib::countRows($base, 'referencePlantVariety') !== $models) {
			throw new \Exception($to.' does not hold the '.$models.' models of '.$from.', nothing is deleted');
		}

		\data\SchemaLib::exec('DELETE FROM '.$from.' WHERE '.self::MODELS);

	}

	// `SHOW CREATE TABLE` rend la valeur à jour, là où `information_schema.TABLES` rend celle de son cache.
	private function getNextId(string $base): int {

		$create = \structure\Structure::model()->pdo()->select('SHOW CREATE TABLE `'.$base.'`.`referencePlantVariety`')->fetch()['Create Table'];

		return preg_match('/AUTO_INCREMENT=([0-9]+)/', $create, $match) ? (int)$match[1] : 1;

	}

	private function countModels(string $base): int {

		return (int)\structure\Structure::model()->pdo()->selectUnique('SELECT COUNT(*) FROM `'.$base.'`.`plantVariety` WHERE '.self::MODELS);

	}

};
?>
