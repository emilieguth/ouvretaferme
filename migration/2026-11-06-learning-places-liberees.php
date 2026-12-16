<?php
return new class extends \data\UpgradeLib {

	/*
	 * La colonne seule dit si le script est joué : un réseau des tutoriels qui éteint ensuite le réglage depuis son
	 * panneau ne doit pas le retrouver allumé au prochain `data/upgrade`. Le réglage de ce réseau ne s'allume donc
	 * qu'avec l'ajout de la colonne, dans la base commune, la démonstration n'ayant pas ce réseau.
	 */
	public function check(): bool {

		foreach($this->getBases() as $base) {
			if(\data\SchemaLib::hasColumn($base, 'structureCommunity', 'learningAdvanceWaiting') === FALSE) {
				return FALSE;
			}
		}

		return TRUE;

	}

	public function run(): void {

		$baseCommon = \structure\Community::model()->getDatabase();

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'structureCommunity', 'learningAdvanceWaiting')) {
				continue;
			}

			\data\SchemaLib::exec('ALTER TABLE '.$base.'.structureCommunity ADD COLUMN learningAdvanceWaiting TINYINT(1) NOT NULL DEFAULT 0 AFTER learningVat, ALGORITHM=INSTANT');

			if(
				$base === $baseCommon and
				\learning\LearningSetting::$structureTutorial !== NULL
			) {
				\data\SchemaLib::exec('UPDATE '.$base.'.structureCommunity SET learningAdvanceWaiting = 1 WHERE structure = '.(int)\learning\LearningSetting::$structureTutorial);
			}

		}

	}

};
