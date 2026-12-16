<?php
return new class extends \data\UpgradeLib {

	const IRREVERSIBLE = 'La valeur producer de structure.communityType, et la couleur que chaque groupe avait enregistrée dans structureCommunity.color, sur la base commune';

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(
				$this->hasProducer($base) or
				\data\SchemaLib::hasColumn($base, 'structureCommunity', 'color')
			) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		// Un modèle qui déclare encore la colonne la lit à chaque lecture d'un groupe.
		if(\structure\Community::model()->hasProperty('color')) {
			throw new \Exception('structure\Community still declares color, nothing is changed');
		}

		foreach($this->getBases() as $base) {

			// Une ligne qui porte encore la valeur arrête la copie en mode strict, et la perd sinon : le
			// refus le dit avant, avec le nombre de lignes.
			if($this->hasProducer($base)) {

				$producers = (int)\structure\Structure::model()->pdo()->select('SELECT COUNT(*) FROM `'.$base.'`.`structure` WHERE communityType = \'producer\'')->fetchColumn();

				if($producers > 0) {
					throw new \Exception($producers.' structure(s) of '.$base.' still have communityType producer, nothing is changed');
				}

				// Retirer une valeur d'énumération recopie la table, MySQL n'ayant pas d'algorithme sur place
				// pour ce changement : `LOCK=SHARED` y laisse les lectures et bloque les écritures le temps de la copie.
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`structure` MODIFY COLUMN communityType enum(\'education\',\'network\',\'accounting\') CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL, ALGORITHM=COPY, LOCK=SHARED');

			}

			if(\data\SchemaLib::hasColumn($base, 'structureCommunity', 'color')) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`structureCommunity` DROP COLUMN `color`, ALGORITHM=INSTANT');
			}

		}

	}

	private function hasProducer(string $base): bool {

		return str_contains(\data\SchemaLib::getColumnType($base, 'structure', 'communityType'), "'producer'");

	}

};
?>
