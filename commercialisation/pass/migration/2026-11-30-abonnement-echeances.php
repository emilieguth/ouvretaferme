<?php
return new class extends \data\UpgradeLib {

	/** Chaque colonne neuve, avec sa table, sa définition et la colonne qu'elle suit. */
	private const COLUMNS = [
		['passDelivery', 'creditNote', 'int unsigned DEFAULT NULL', 'sale'],
		['pass', 'canceledAt', 'datetime DEFAULT NULL', 'status'],
		['pass', 'canceledReason', 'text CHARACTER SET utf8mb4 COLLATE utf8mb4_bin', 'canceledAt'],
		['pass', 'canceledBy', 'int unsigned DEFAULT NULL', 'canceledReason'],
	];

	/*
	 * Les échéances d'un abonnement réglé en plusieurs fois, une table neuve, l'avoir d'une livraison annulée et la
	 * résiliation d'un abonnement, quatre colonnes nulles. Aucune ligne existante ne change : aucun abonnement n'est
	 * réglé en plusieurs fois, aucune livraison n'est annulée, aucun abonnement n'est résilié.
	 */
	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasTable($base, 'passPayment') === FALSE) {
				return FALSE;
			}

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

			if(\data\SchemaLib::hasTable($base, 'passPayment') === FALSE) {

				// `init()` crée la table dans la base de son modèle : la redirection la fait créer dans chacune des
				// bases de `getBases()`.
				$redirected = \ModuleModel::getRedirectedModules();
				\ModuleModel::redirectModules(['pass\\Payment' => $base] + $redirected);

				try {
					new \ModuleAdministration('pass\\Payment')->init();
				} finally {
					\ModuleModel::redirectModules($redirected);
				}

			}

			foreach(self::COLUMNS as [$table, $column, $definition, $after]) {

				if(\data\SchemaLib::hasColumn($base, $table, $column) === FALSE) {
					\data\SchemaLib::exec('ALTER TABLE '.$base.'.'.$table.' ADD COLUMN '.$column.' '.$definition.' AFTER '.$after.', ALGORITHM=INSTANT');
				}

			}

		}

	}

};
?>
