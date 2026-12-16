<?php
return new class extends \data\UpgradeLib {

	/*
	 * L'index de `apiWebhookDelivery` sur la seule colonne `host` n'a aucun lecteur : l'hôte d'un envoi se
	 * compare à celui de son abonnement, envoi par envoi, et ne filtre aucune requête. Il se reconnait à
	 * ses colonnes et non à son nom, le cadriciel nommant un index par son rang dans le .yml. Retiré en
	 * place, sans bloquer les écritures.
	 */
	const TABLE = 'apiWebhookDelivery';
	const COLUMNS = ['host'];

	public function check(): bool {

		foreach($this->getBases() as $base) {
			if($this->getIndex($base) !== NULL) {
				return FALSE;
			}
		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			$index = $this->getIndex($base);

			if($index !== NULL) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`'.self::TABLE.'` DROP INDEX `'.$index.'`, ALGORITHM=INPLACE, LOCK=NONE');
			}

		}

	}

	/** Le nom de l'index qui porte exactement `COLUMNS`, ou NULL. */
	private function getIndex(string $base): ?string {

		$database = \structure\Structure::model()->pdo();

		$indexes = [];

		foreach($database->select('SHOW INDEX FROM '.$database->api->field($base).'.'.$database->api->field(self::TABLE))->fetchAll(\PDO::FETCH_ASSOC) as $row) {
			$indexes[$row['Key_name']][(int)$row['Seq_in_index'] - 1] = $row['Column_name'];
		}

		foreach($indexes as $name => $columns) {

			ksort($columns);

			if(array_values($columns) === self::COLUMNS) {
				return $name;
			}

		}

		return NULL;

	}

};
?>
