<?php
return new class extends \data\UpgradeLib {

	/**
	 * Une AMAP peut demander à gérer les contrats d'un producteur en son nom, et le producteur accorde,
	 * refuse ou retire (`Producer.manage`). Le script pose les cinq colonnes, l'état à `none` et les
	 * quatre autres vides : le code qui les lit part après lui, et la reprise de l'ancien accord des
	 * référents le suit (`2026-11-29-amap-gestion-par-l-amap-reprise`). Les types sont ceux que le
	 * cadriciel donne aux colonnes voisines, `status` pour l'enum, `createdAt` et `user` pour la date et
	 * la personne.
	 *
	 * Rien ne se perd : le script ajoute des colonnes et n'écrit aucune ligne.
	 */
	const COLUMNS = ['manage', 'manageRequestedAt', 'manageRequestedBy', 'manageAnsweredAt', 'manageAnsweredBy'];

	public function check(): bool {

		foreach($this->getBases() as $base) {

			foreach(self::COLUMNS as $column) {

				if(\data\SchemaLib::hasColumn($base, 'amapProducer', $column) === FALSE) {
					return FALSE;
				}

			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			$adds = [];

			if(\data\SchemaLib::hasColumn($base, 'amapProducer', 'manage') === FALSE) {
				$adds[] = 'ADD COLUMN manage enum(\'none\',\'requested\',\'granted\',\'refused\') CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT \'none\' AFTER absenceBy';
			}

			if(\data\SchemaLib::hasColumn($base, 'amapProducer', 'manageRequestedAt') === FALSE) {
				$adds[] = 'ADD COLUMN manageRequestedAt datetime NULL DEFAULT NULL AFTER manage';
			}

			if(\data\SchemaLib::hasColumn($base, 'amapProducer', 'manageRequestedBy') === FALSE) {
				$adds[] = 'ADD COLUMN manageRequestedBy int unsigned NULL DEFAULT NULL AFTER manageRequestedAt';
			}

			if(\data\SchemaLib::hasColumn($base, 'amapProducer', 'manageAnsweredAt') === FALSE) {
				$adds[] = 'ADD COLUMN manageAnsweredAt datetime NULL DEFAULT NULL AFTER manageRequestedBy';
			}

			if(\data\SchemaLib::hasColumn($base, 'amapProducer', 'manageAnsweredBy') === FALSE) {
				$adds[] = 'ADD COLUMN manageAnsweredBy int unsigned NULL DEFAULT NULL AFTER manageAnsweredAt';
			}

			// Une seule instruction : la table ne se reconstruit pas, et les colonnes arrivent ensemble.
			if($adds !== []) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.amapProducer '.implode(', ', $adds).', ALGORITHM=INSTANT');
			}

		}

	}

};
?>
