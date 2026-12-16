<?php
return new class extends \data\UpgradeLib {

	/*
	 * Les index se reconnaissent à leurs colonnes et non à leur nom : le cadriciel nomme un index par son
	 * rang dans le .yml, et les noms installés sur sellingItem ne suivent plus ces rangs. Le nouvel index
	 * prend donc un nom qu'aucun autre ne porte, et le doublon ne se retire que s'il porte bien
	 * (structure, deliveredAt) et qu'un autre index les porte aussi. Les deux gestes se font en place,
	 * sans bloquer les écritures.
	 */
	const TABLE = 'sellingItem';
	const INDEX = 'sellingItem_index_10';
	const COLUMNS = ['structure', 'status', 'deliveredAt', 'profile', 'customer', 'product', 'productVariantOf', 'unit', 'type', 'composition', 'ingredientOf', 'number', 'packaging', 'netPriceExcludingVat'];
	const DUPLICATE = 'sellingItem_index_8';
	const DUPLICATE_COLUMNS = ['structure', 'deliveredAt'];

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasTable($base, self::TABLE) === FALSE) {
				continue;
			}

			$indexes = $this->getIndexes($base);

			if(in_array(self::COLUMNS, $indexes, TRUE) === FALSE or $this->isDuplicate($indexes)) {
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

			if(in_array(self::COLUMNS, $indexes, TRUE) === FALSE) {

				// Un index qui porterait déjà ce nom sur d'autres colonnes ferait refuser l'ajout par MySQL : le refus se dit ici avec ses colonnes.
				if(array_key_exists(self::INDEX, $indexes)) {
					throw new \Exception(self::INDEX.' existe déjà dans '.$base.' sur ('.implode(', ', $indexes[self::INDEX]).')');
				}

				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`'.self::TABLE.'` ADD INDEX `'.self::INDEX.'` (`'.implode('`, `', self::COLUMNS).'`), ALGORITHM=INPLACE, LOCK=NONE');

			}

			if($this->isDuplicate($this->getIndexes($base))) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`'.self::TABLE.'` DROP INDEX `'.self::DUPLICATE.'`, ALGORITHM=INPLACE, LOCK=NONE');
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

	private function isDuplicate(array $indexes): bool {

		if(($indexes[self::DUPLICATE] ?? NULL) !== self::DUPLICATE_COLUMNS) {
			return FALSE;
		}

		unset($indexes[self::DUPLICATE]);

		return in_array(self::DUPLICATE_COLUMNS, $indexes, TRUE);

	}

};
?>
