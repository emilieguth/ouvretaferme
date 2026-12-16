<?php
return new class extends \data\UpgradeLib {

	/**
	 * L'ancien accord des référents (`amapProducer.referentCompose`) est repris dans `manage` par
	 * `2026-11-29-amap-gestion-par-l-amap-reprise`, et le modèle ne le déclare plus depuis le déploiement qui a
	 * cessé de le lire. Le script retire la colonne.
	 *
	 * Rien ne se perd : le script refuse tant que le modèle déployé déclare la colonne, ou qu'une ligne y porte
	 * encore 1, c'est-à-dire tant que la reprise n'a pas tout reporté.
	 */
	const IRREVERSIBLE = 'la colonne referentCompose de amapProducer, déjà reprise dans manage par 2026-11-29-amap-gestion-par-l-amap-reprise';

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'amapProducer', 'referentCompose')) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		if(\amap\Producer::model()->hasProperty('referentCompose')) {
			throw new \Exception('Le modèle amap\Producer déclare encore referentCompose : déployer d\'abord le code qui ne la lit plus.');
		}

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'amapProducer', 'referentCompose') === FALSE) {
				continue;
			}

			if((int)\amap\Producer::model()->pdo()->selectUnique('SELECT COUNT(*) FROM '.$base.'.amapProducer WHERE referentCompose = 1') > 0) {
				throw new \Exception('Dans '.$base.', une ligne de amapProducer porte encore referentCompose = 1 : jouer d\'abord 2026-11-29-amap-gestion-par-l-amap-reprise.');
			}

			\data\SchemaLib::exec('ALTER TABLE '.$base.'.amapProducer DROP COLUMN referentCompose, ALGORITHM=INSTANT');

		}

	}

};
?>
