<?php
return new class extends \data\UpgradeLib {

	/** Chaque colonne neuve, avec sa table, sa définition et la colonne qu'elle suit. */
	private const COLUMNS = [
		['passOffer', 'closedDates', 'json DEFAULT NULL', 'dates'],
		['passDelivery', 'dateClosed', 'date DEFAULT NULL', 'dateInitial'],
	];

	/*
	 * Les dates fermées d'une offre d'abonnement, et sur chaque livraison la date fermée qu'elle a quittée, deux colonnes
	 * nulles. Aucune ligne existante ne change : aucune date n'est fermée. Sur une base où les tables n'existent pas
	 * encore, le script de 2026-11-28 les crée avec elles.
	 */
	public function check(): bool {

		foreach($this->getBases() as $base) {

			foreach(self::COLUMNS as [$table, $column]) {
				if(\data\SchemaLib::hasColumn($base, $table, $column) === FALSE) {
					return FALSE;
				}
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			foreach(self::COLUMNS as [$table, $column, $definition, $after]) {

				if(\data\SchemaLib::hasColumn($base, $table, $column) === FALSE) {
					\data\SchemaLib::exec('ALTER TABLE '.$base.'.'.$table.' ADD COLUMN '.$column.' '.$definition.' AFTER '.$after.', ALGORITHM=INSTANT');
				}

			}

		}

	}

};
?>
