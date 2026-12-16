<?php
return new class extends \data\UpgradeLib {

	/*
	 * L'index se reconnaît à ses colonnes et non à son nom : le cadriciel nomme un index par son rang dans le .yml,
	 * comme le fait la démonstration recréée depuis le module, et les noms installés sur seriesTask ne suivent plus
	 * ces rangs. Posé ici, il porte le nom de ses colonnes, comme ceux que 2026-11-09-plant-travail-index-base-commune
	 * a posés sur la même table. Il se construit en place, sans bloquer les écritures.
	 */
	const TABLE = 'seriesTask';
	const INDEX = 'seriesTask_index_structure_updatedAt_createdAt';
	const COLUMNS = ['structure', 'updatedAt', 'createdAt'];

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasTable($base, self::TABLE) === FALSE) {
				continue;
			}

			if(in_array(self::COLUMNS, $this->getIndexes($base), TRUE) === FALSE) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasTable($base, self::TABLE) === FALSE) {
				continue;
			}

			$indexes = $this->getIndexes($base);

			if(in_array(self::COLUMNS, $indexes, TRUE)) {
				continue;
			}

			// Un index qui porterait déjà ce nom sur d'autres colonnes ferait refuser l'ajout par MySQL : le refus se dit ici avec ses colonnes.
			if(array_key_exists(self::INDEX, $indexes)) {
				throw new \Exception(self::INDEX.' existe déjà dans '.$base.' sur ('.implode(', ', $indexes[self::INDEX]).')');
			}

			\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`'.self::TABLE.'` ADD INDEX `'.self::INDEX.'` (`'.implode('`, `', self::COLUMNS).'`), ALGORITHM=INPLACE, LOCK=NONE');

		}

	}

	/** Les colonnes de chaque index de la table, dans leur ordre, par nom d'index. */
	private function getIndexes(string $base): array {

		$database = \structure\Structure::model()->pdo();

		$indexes = [];

		foreach($database->select('SHOW INDEX FROM '.$database->api->field($base).'.'.$database->api->field(self::TABLE))->fetchAll(\PDO::FETCH_ASSOC) as $row) {
			$indexes[$row['Key_name']][(int)$row['Seq_in_index'] - 1] = $row['Column_name'];
		}

		return array_map(function(array $columns) {
			ksort($columns);
			return array_values($columns);
		}, $indexes);

	}

};
?>
