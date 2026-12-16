<?php
return new class extends \data\UpgradeLib {

	const IRREVERSIBLE = 'La marque « contrat d\'essai » de chaque contrat d\'AMAP, que plus rien ne lit depuis 2026-11-25-amap-contrat-essai-plus-lu';

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'amapContract', 'trial')) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		// Un modèle qui déclare encore la colonne la lit à chaque lecture d'un contrat.
		if(\amap\Contract::model()->hasProperty('trial')) {
			throw new \Exception('amap\Contract still declares trial, nothing is dropped');
		}

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'amapContract', 'trial')) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`amapContract` DROP COLUMN `trial`, ALGORITHM=INSTANT');
			}

		}

	}

};
?>
