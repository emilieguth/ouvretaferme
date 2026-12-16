<?php
return new class extends \data\UpgradeLib {

	/*
	 * Un réseau exclut une ferme, ou une réponse sans compte, des relevés d'une collecte : la ligne qui les
	 * rattache à la collecte, `quotationCollectStructure` ou `quotationCollectResponse`, prend une colonne
	 * `excluded`. Le défaut (0) dit pour chaque ligne existante qu'elle est retenue, sans `UPDATE`.
	 */
	private const TABLES = ['quotationCollectStructure', 'quotationCollectResponse'];

	public function check(): bool {

		foreach($this->getBases() as $base) {

			foreach(self::TABLES as $table) {

				if(\data\SchemaLib::hasColumn($base, $table, 'excluded') === FALSE) {
					return FALSE;
				}

			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'quotationCollectStructure', 'excluded') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`quotationCollectStructure` ADD COLUMN excluded TINYINT(1) NOT NULL DEFAULT 0 AFTER automatic, ALGORITHM=INSTANT');
			}

			if(\data\SchemaLib::hasColumn($base, 'quotationCollectResponse', 'excluded') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`quotationCollectResponse` ADD COLUMN excluded TINYINT(1) NOT NULL DEFAULT 0 AFTER answeredAt, ALGORITHM=INSTANT');
			}

		}

	}

};
?>
