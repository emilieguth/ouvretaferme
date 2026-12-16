<?php
return new class extends \data\UpgradeLib {

	const IRREVERSIBLE = 'La case « Gratuite avec un abonnement Pilotage » de chaque formation, reprise dans son prix abonné par 2026-11-25-formation-prix-abonne';

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'learningCourse', 'subscriptionFree')) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		// Un modèle qui déclare encore la colonne la lit à chaque lecture d'une formation.
		if(\learning\Course::model()->hasProperty('subscriptionFree')) {
			throw new \Exception('learning\Course still declares subscriptionFree, nothing is dropped');
		}

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'learningCourse', 'subscriptionFree')) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`learningCourse` DROP COLUMN `subscriptionFree`, ALGORITHM=INSTANT');
			}

		}

	}

};
?>
