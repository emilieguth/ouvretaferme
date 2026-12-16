<?php
return new class extends \data\UpgradeLib {

	/*
	 * En base commune, seriesTask porte (series) et (cultivation) là où series.yml déclare (series, action) et
	 * (cultivation, action) : une base de structure recopiée depuis la commune par `CREATE TABLE … LIKE` hériterait de
	 * l'écart, quand une base neuve suit le .yml. Les index se reconnaissent à leurs colonnes et non à leur nom : le
	 * cadriciel nomme un index par son rang dans le .yml, et les noms installés sur seriesTask ne suivent plus ces rangs.
	 * Un index posé ici porte le nom de ses colonnes, comme ceux de 2026-11-20-api-taches-modifiees. L'index d'une
	 * colonne seule part dans le même ALTER que celui qui le prolonge, qui sert toute lecture qu'il servait. Le tout se
	 * construit en place, sans bloquer les écritures.
	 */
	const TABLE = 'seriesTask';

	const REPLACED = [
		'series' => ['series', 'action'],
		'cultivation' => ['cultivation', 'action'],
	];

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasTable($base, self::TABLE) === FALSE) {
				continue;
			}

			$indexes = $this->getIndexes($base);

			foreach(self::REPLACED as $column => $columns) {

				if(
					in_array($columns, $indexes, TRUE) === FALSE or
					in_array([$column], $indexes, TRUE)
				) {
					return FALSE;
				}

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

			$clauses = [];

			foreach(self::REPLACED as $column => $columns) {

				if(in_array($columns, $indexes, TRUE) === FALSE) {

					$name = self::TABLE.'_index_'.implode('_', $columns);

					// Un index qui porterait déjà ce nom sur d'autres colonnes ferait refuser l'ajout par MySQL : le refus se dit ici avec ses colonnes.
					if(array_key_exists($name, $indexes)) {
						throw new \Exception($name.' existe déjà dans '.$base.' sur ('.implode(', ', $indexes[$name]).')');
					}

					$clauses[] = 'ADD INDEX `'.$name.'` (`'.implode('`, `', $columns).'`)';

				}

				foreach(array_keys($indexes, [$column], TRUE) as $name) {
					$clauses[] = 'DROP INDEX `'.$name.'`';
				}

			}

			if($clauses !== []) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`'.self::TABLE.'` '.implode(', ', $clauses).', ALGORITHM=INPLACE, LOCK=NONE');
			}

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
