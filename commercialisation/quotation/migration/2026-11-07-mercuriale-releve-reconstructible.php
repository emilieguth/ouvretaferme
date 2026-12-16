<?php
return new class extends \data\UpgradeLib {

	/*
	 * Une collecte gelée avant ce script reçoit la date de son gel, celle de ses prix figés, et garde ses
	 * réglages à NULL : ses réponses n'ont pas été conservées, son relevé ne se reconstruit pas.
	 */
	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(
				\data\SchemaLib::hasColumn($base, 'quotationCollect', 'rebuilt') === FALSE or
				\data\SchemaLib::hasTable($base, 'quotationCollectDaily') === FALSE
			) {
				return FALSE;
			}

			if(self::countUnbuilt($base) > 0) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'quotationCollect', 'rebuilt') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.quotationCollect
					ADD COLUMN minimum TINYINT UNSIGNED DEFAULT NULL AFTER outsideStructures,
					ADD COLUMN trimLow TINYINT UNSIGNED DEFAULT NULL AFTER minimum,
					ADD COLUMN trimHigh TINYINT UNSIGNED DEFAULT NULL AFTER trimLow,
					ADD COLUMN ratioHigh DECIMAL(4,2) DEFAULT NULL AFTER trimHigh,
					ADD COLUMN ratioLow DECIMAL(4,2) DEFAULT NULL AFTER ratioHigh,
					ADD COLUMN builtAt DATETIME DEFAULT NULL AFTER ratioLow,
					ADD COLUMN rebuilt TINYINT(1) NOT NULL DEFAULT 0 AFTER builtAt,
					ALGORITHM=INSTANT');
			}

			if(\data\SchemaLib::hasTable($base, 'quotationCollectDaily') === FALSE) {

				// `init()` crée la table dans la base de son modèle, toujours la base commune : la
				// redirection la fait créer dans chacune des bases de `getBases()`, démonstration comprise.
				$redirected = \ModuleModel::getRedirectedModules();
				\ModuleModel::redirectModules(['quotation\\CollectDaily' => $base] + $redirected);

				try {
					new \ModuleAdministration('quotation\\CollectDaily')->init();
				} finally {
					\ModuleModel::redirectModules($redirected);
				}

			}

			\data\SchemaLib::exec('UPDATE '.$base.'.quotationCollect c
				SET c.builtAt = (SELECT MIN(p.createdAt) FROM '.$base.'.quotationCollectPrice p WHERE p.collect = c.id)
				WHERE c.answered IS NOT NULL AND c.builtAt IS NULL');

		}

	}

	/**
	 * Les collectes gelées qui ont des prix figés et pas encore de date de construction.
	 */
	private static function countUnbuilt(string $base): int {

		$database = \structure\Structure::model()->pdo();
		$base = $database->api->field($base);

		return (int)$database->selectUnique('SELECT COUNT(*) FROM '.$base.'.quotationCollect c WHERE c.answered IS NOT NULL AND c.builtAt IS NULL AND EXISTS (SELECT 1 FROM '.$base.'.quotationCollectPrice p WHERE p.collect = c.id)');

	}

};
?>
