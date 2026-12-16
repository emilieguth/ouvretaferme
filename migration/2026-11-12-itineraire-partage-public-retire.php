<?php
return new class extends \data\UpgradeLib {

	const IRREVERSIBLE = 'Le réglage « Privé » ou « Partagé » de chaque itinéraire technique, sur la base commune et la démonstration';

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'sequence', 'visibility')) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		// Un modèle qui déclare encore la colonne l'écrit à chaque création d'itinéraire.
		if(\sequence\Sequence::model()->hasProperty('visibility')) {
			throw new \Exception('sequence\Sequence still declares visibility, nothing is dropped');
		}

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'sequence', 'visibility')) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`sequence` DROP COLUMN `visibility`, ALGORITHM=INSTANT');
			}

		}

	}

};
?>
