<?php
return new class extends \data\UpgradeLib {

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(
				\data\SchemaLib::hasColumn($base, 'catalogOffer', 'parent') and
				(int)\catalog\Offer::model()->pdo()->selectUnique('SELECT COUNT(*) FROM `'.$base.'`.`catalogOffer` WHERE `parent` = 1') > 0
			) {
				return FALSE;
			}

		}

		return TRUE;

	}

	// L'aplatissement passait par le modèle et le Lib des groupes d'offres, qui ont quitté le code : une base qui porte
	// encore une offre parente se met au niveau par le code du commit b34436fb34, qui les porte avec ce script.
	public function run(): void {
		throw new \Exception('Parent offers remain and the code that flattens them is gone: run data/upgrade on a checkout of commit b34436fb34, or reload a development base, then upgrade again');
	}

};
?>
