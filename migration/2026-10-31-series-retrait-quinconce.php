<?php
return new class extends \data\UpgradeLib {

	const IRREVERSIBLE = 'La colonne seriesCultivation.stagger est supprimée avec ses valeurs.';

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(
				\data\SchemaLib::hasTable($base, 'seriesCultivation') and
				\data\SchemaLib::hasColumn($base, 'seriesCultivation', 'stagger')
			) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(
				\data\SchemaLib::hasTable($base, 'seriesCultivation') and
				\data\SchemaLib::hasColumn($base, 'seriesCultivation', 'stagger')
			) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`seriesCultivation` DROP COLUMN `stagger`, ALGORITHM=INSTANT');
			}

		}

	}

};
?>
