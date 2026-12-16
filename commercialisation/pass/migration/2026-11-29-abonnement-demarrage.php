<?php
return new class extends \data\UpgradeLib {

	/** Les colonnes de `passOffer`, chacune avec sa définition, dans l'ordre où elles suivent `weekday`. */
	private const COLUMNS = [
		'startsStartAt' => 'date DEFAULT NULL',
		'startsEndAt' => 'date DEFAULT NULL',
		'startsDelay' => 'tinyint unsigned DEFAULT NULL',
	];

	/*
	 * Les bornes de la première livraison d'une offre à rythme et le délai qui la sépare de l'ajout de l'abonné, trois
	 * colonnes nulles de `passOffer`. Aucune ligne existante ne change : une offre sans bornes propose ses premières
	 * livraisons comme avant. Sur une base où `passOffer` n'existe pas encore, le script de 2026-11-28 la crée avec elles.
	 */
	public function check(): bool {

		foreach($this->getBases() as $base) {

			foreach(array_keys(self::COLUMNS) as $column) {
				if(\data\SchemaLib::hasColumn($base, 'passOffer', $column) === FALSE) {
					return FALSE;
				}
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			$after = 'weekday';

			foreach(self::COLUMNS as $column => $definition) {

				if(\data\SchemaLib::hasColumn($base, 'passOffer', $column) === FALSE) {
					\data\SchemaLib::exec('ALTER TABLE '.$base.'.passOffer ADD COLUMN '.$column.' '.$definition.' AFTER '.$after.', ALGORITHM=INSTANT');
				}

				$after = $column;

			}

		}

	}

};
?>
