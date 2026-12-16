<?php
return new class extends \data\UpgradeLib {

	/*
	 * Deux index que lit la fusion d'un fait dans l'envoi qui attend encore : les événements d'un élément par
	 * (reference, resource, element), puis leurs envois par event. Aucune reprise : un index se construit sur les
	 * lignes déjà là, et se pose en place sans bloquer les écritures.
	 *
	 * Un index se reconnait à ses colonnes et non à son nom : le cadriciel nomme un index par son rang dans le .yml,
	 * et les noms installés ne suivent plus ces rangs sur une base qui portait l'index de `host` que retire
	 * 2026-11-22-api-webhooks-index-hote. Posé ici, il porte le nom de ses colonnes, comme
	 * 2026-11-20-api-taches-modifiees sur seriesTask.
	 */
	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(
				in_array(['reference', 'resource', 'element'], $this->getIndexes($base, 'apiWebhookEvent'), TRUE) === FALSE or
				in_array(['event'], $this->getIndexes($base, 'apiWebhookDelivery'), TRUE) === FALSE
			) {
				return FALSE;
			}

		}

		return TRUE;

	}

	// Un index qui porterait déjà le même nom sur d'autres colonnes ferait refuser l'ajout par MySQL : la levée le dit avec ses colonnes.
	public function run(): void {

		foreach($this->getBases() as $base) {

			$indexes = $this->getIndexes($base, 'apiWebhookEvent');

			if(in_array(['reference', 'resource', 'element'], $indexes, TRUE) === FALSE) {
				$this->assertFree($base, $indexes, 'apiWebhookEvent_index_reference_resource_element');
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`apiWebhookEvent` ADD INDEX `apiWebhookEvent_index_reference_resource_element` (`reference`, `resource`, `element`), ALGORITHM=INPLACE, LOCK=NONE');
			}

			$indexes = $this->getIndexes($base, 'apiWebhookDelivery');

			if(in_array(['event'], $indexes, TRUE) === FALSE) {
				$this->assertFree($base, $indexes, 'apiWebhookDelivery_index_event');
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`apiWebhookDelivery` ADD INDEX `apiWebhookDelivery_index_event` (`event`), ALGORITHM=INPLACE, LOCK=NONE');
			}

		}

	}

	private function assertFree(string $base, array $indexes, string $index): void {

		if(array_key_exists($index, $indexes)) {
			throw new \Exception($index.' existe déjà dans '.$base.' sur ('.implode(', ', $indexes[$index]).')');
		}

	}

	/** Les colonnes de chaque index de la table, dans leur ordre, par nom d'index. */
	private function getIndexes(string $base, string $table): array {

		$database = \structure\Structure::model()->pdo();

		$indexes = [];

		foreach($database->select('SHOW INDEX FROM '.$database->api->field($base).'.'.$database->api->field($table))->fetchAll(\PDO::FETCH_ASSOC) as $row) {
			$indexes[$row['Key_name']][(int)$row['Seq_in_index'] - 1] = $row['Column_name'];
		}

		return array_map(function(array $columns) {
			ksort($columns);
			return array_values($columns);
		}, $indexes);

	}

};
?>
