<?php
return new class extends \data\UpgradeLib {

	/*
	 * L'index se reconnaît à ses colonnes et non à son nom : le cadriciel nomme un index par son rang dans le .yml,
	 * et seulement quand il crée la table. Posé ici, il porte le nom de ses colonnes ; une table recréée depuis le
	 * module le nomme par son rang, et le contrôle le reconnaît tout autant. Il se construit en place, sans bloquer
	 * les écritures.
	 */
	const TABLE = 'payment';
	const INDEX = 'payment_index_structure_source';
	const COLUMNS = ['structure', 'source'];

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

			// La table, l'index et ses colonnes s'écrivent en clair et non par les constantes : la porte du push ne reconnaît pas un nom qui vient d'une variable.
			\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`payment` ADD INDEX `payment_index_structure_source` (`structure`, `source`), ALGORITHM=INPLACE, LOCK=NONE');

		}

	}

	/** Les colonnes de chaque index de la table, dans leur ordre, par nom d'index. */
	private function getIndexes(string $base): array {

		$database = \payment\Payment::model()->pdo();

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
