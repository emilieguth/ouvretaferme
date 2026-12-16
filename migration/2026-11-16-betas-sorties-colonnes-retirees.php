<?php
return new class extends \data\UpgradeLib {

	const IRREVERSIBLE = 'Les interrupteurs des justificatifs, de l\'import de ventes et de l\'envoi au TPE SumUp que chaque structure avait allumés ou éteints, sur la base commune et la démonstration';

	const COLUMNS = ['betaProof', 'betaSalesImport', 'betaSumupReader'];

	public function check(): bool {

		foreach($this->getBases() as $base) {

			foreach(self::COLUMNS as $column) {

				if(\data\SchemaLib::hasColumn($base, 'structureFeature', $column)) {
					return FALSE;
				}

			}

		}

		return TRUE;

	}

	public function run(): void {

		// Un modèle qui déclare encore une colonne la lit à chaque lecture des fonctionnalités d'une structure.
		foreach(self::COLUMNS as $column) {

			if(\structure\Feature::model()->hasProperty($column)) {
				throw new \Exception('structure\Feature still declares '.$column.', nothing is dropped');
			}

		}

		foreach($this->getBases() as $base) {

			$drops = [];

			foreach(self::COLUMNS as $column) {

				if(\data\SchemaLib::hasColumn($base, 'structureFeature', $column)) {
					$drops[] = 'DROP COLUMN `'.$column.'`';
				}

			}

			if($drops !== []) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`structureFeature` '.implode(', ', $drops).', ALGORITHM=INSTANT');
			}

		}

	}

};
?>
