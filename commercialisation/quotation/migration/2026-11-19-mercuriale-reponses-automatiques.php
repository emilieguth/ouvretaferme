<?php
return new class extends \data\UpgradeLib {

	/*
	 * Une ferme arrêtée a répondu automatiquement quand aucune de ses confirmations de la fenêtre de
	 * la collecte n'a d'auteur : seul le suivi automatique les a écrites (`SubmissionLib::confirmQuotation()`).
	 * La reprise relit ses confirmations jusqu'à la date arrêtée, et non jusqu'à la fin de la
	 * fenêtre, au jour près : `confirmedAt` n'a pas d'heure, et une saisie faite le jour de la clôture
	 * après l'arrêt compte quand le suivi avait déjà confirmé ce jour-là.
	 *
	 * Une collecte gelée sans fermes arrêtées garde `answeredAutomatic` à NULL : rien ne dit plus
	 * quelles fermes son décompte comptait.
	 */
	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(
				\data\SchemaLib::hasColumn($base, 'quotationCollect', 'answeredAutomatic') === FALSE or
				\data\SchemaLib::hasColumn($base, 'quotationCollectStructure', 'automatic') === FALSE
			) {
				return FALSE;
			}

			if(self::countStructuresWaiting($base) > 0 or self::countCollectsWaiting($base) > 0) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'quotationCollect', 'answeredAutomatic') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.quotationCollect
					ADD COLUMN answeredAutomatic INT UNSIGNED DEFAULT NULL AFTER answered,
					ALGORITHM=INSTANT');
			}

			if(\data\SchemaLib::hasColumn($base, 'quotationCollectStructure', 'automatic') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.quotationCollectStructure
					ADD COLUMN automatic TINYINT(1) NOT NULL DEFAULT 0 AFTER answeredAt,
					ALGORITHM=INSTANT');
			}

			// Les deux affectations lisent la dernière saisie bornée par `answeredAt`, et leur ordre
			// n'y change rien : une fois `answeredAt` ramenée à cette saisie, elle reste la dernière.
			\data\SchemaLib::exec('UPDATE '.$base.'.quotationCollectStructure cs
				JOIN '.$base.'.quotationCollect c ON c.id = cs.collect
				SET
					cs.automatic = ('.self::getManualAt($base).') IS NULL,
					cs.answeredAt = COALESCE(('.self::getManualAt($base).'), cs.answeredAt)
				WHERE cs.answeredAt IS NOT NULL');

			\data\SchemaLib::exec('UPDATE '.$base.'.quotationCollect c
				SET c.answeredAutomatic = (
					SELECT COUNT(*) FROM '.$base.'.quotationCollectStructure cs
					WHERE cs.collect = c.id AND cs.answeredAt IS NOT NULL AND cs.automatic = 1
				)
				WHERE c.answered IS NOT NULL AND c.arrestedAt IS NOT NULL AND c.answeredAutomatic IS NULL');

		}

	}

	/**
	 * La dernière confirmation saisie de la ferme d'une ligne `cs` de la collecte `c`, de l'ouverture
	 * à la date arrêtée, NULL quand toutes viennent du suivi automatique.
	 */
	private static function getManualAt(string $base): string {

		return 'SELECT MAX(s.confirmedAt) FROM '.$base.'.quotationSubmission s
			WHERE s.structure = cs.structure
				AND s.confirmedBy IS NOT NULL
				AND s.confirmedAt >= DATE(c.createdAt)
				AND s.confirmedAt <= cs.answeredAt';

	}

	/**
	 * Les fermes arrêtées qui ont répondu et dont la marque ou la date ne suit pas leurs confirmations.
	 */
	private static function countStructuresWaiting(string $base): int {

		$database = \structure\Structure::model()->pdo();
		$base = $database->api->field($base);

		return (int)$database->selectUnique('SELECT COUNT(*) FROM (
				SELECT cs.automatic, cs.answeredAt, ('.self::getManualAt($base).') AS manualAt
				FROM '.$base.'.quotationCollectStructure cs
				JOIN '.$base.'.quotationCollect c ON c.id = cs.collect
				WHERE cs.answeredAt IS NOT NULL
			) x
			WHERE x.automatic != (x.manualAt IS NULL) OR x.manualAt != x.answeredAt');

	}

	/**
	 * Les collectes gelées sur des fermes arrêtées qui n'ont pas encore leur nombre de réponses automatiques.
	 */
	private static function countCollectsWaiting(string $base): int {

		$database = \structure\Structure::model()->pdo();
		$base = $database->api->field($base);

		return (int)$database->selectUnique('SELECT COUNT(*) FROM '.$base.'.quotationCollect c
			WHERE c.answered IS NOT NULL AND c.arrestedAt IS NOT NULL AND c.answeredAutomatic IS NULL');

	}

};
?>
