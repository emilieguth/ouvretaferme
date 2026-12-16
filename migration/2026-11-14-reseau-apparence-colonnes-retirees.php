<?php
return new class extends \data\UpgradeLib {

	const IRREVERSIBLE = 'Le fond, les polices et le gabarit que chaque réseau avait choisis pour ses pages publiques, sur la base commune et la démonstration';

	const COLUMNS = ['customBackground', 'customTitleFont', 'customFont', 'customDesign'];

	public function check(): bool {

		foreach($this->getBases() as $base) {

			foreach(self::COLUMNS as $column) {

				if(\data\SchemaLib::hasColumn($base, 'structureCommunity', $column)) {
					return FALSE;
				}

			}

		}

		return TRUE;

	}

	public function run(): void {

		// Un modèle qui déclare encore une colonne la lit à chaque lecture d'un groupe.
		foreach(self::COLUMNS as $column) {

			if(\structure\Community::model()->hasProperty($column)) {
				throw new \Exception('structure\Community still declares '.$column.', nothing is dropped');
			}

		}

		foreach($this->getBases() as $base) {

			$drops = [];

			foreach(self::COLUMNS as $column) {

				if(\data\SchemaLib::hasColumn($base, 'structureCommunity', $column)) {
					$drops[] = 'DROP COLUMN `'.$column.'`';
				}

			}

			if($drops !== []) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`structureCommunity` '.implode(', ', $drops).', ALGORITHM=INSTANT');
			}

		}

	}

};
?>
