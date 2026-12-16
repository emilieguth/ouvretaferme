<?php
return new class extends \data\UpgradeLib {

	const IRREVERSIBLE = 'Les saisons que le bureau de chaque AMAP avait closes, rouvertes comprises (bornes, engagement de permanences figé, envoi du bilan aux producteurs, auteur de la clôture), et l\'ancienne colonne de la date d\'envoi de l\'e-mail qui annonce la copie d\'un contrat, déjà recopiée, sur la base commune et la démonstration';

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(
				\data\SchemaLib::hasTable($base, 'amapSeason') or
				\data\SchemaLib::hasColumn($base, 'amapContract', 'seasonEmailedAt')
			) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		// Un code qui déclare encore l'entité ou la colonne les lit à chaque lecture : elles partent après lui.
		if(class_exists('amap\SeasonModel')) {
			throw new \Exception('amap still declares Season, nothing is dropped');
		}

		if(\amap\Contract::model()->hasProperty('seasonEmailedAt')) {
			throw new \Exception('amap\Contract still declares seasonEmailedAt, nothing is dropped');
		}

		// Une date d'envoi que `2026-11-22-amap-continuation-envoi` n'a pas recopiée partirait avec la colonne, et
		// l'écran de la copie dirait qu'aucun adhérent n'a été prévenu. Toutes les bases sont lues avant le premier
		// DROP, qui ne se reprendrait pas.
		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'amapContract', 'seasonEmailedAt') === FALSE) {
				continue;
			}

			if(\data\SchemaLib::hasColumn($base, 'amapContract', 'continuationEmailedAt') === FALSE) {
				throw new \Exception('amapContract.continuationEmailedAt is missing in '.$base.', play 2026-11-22-amap-continuation-envoi first, nothing is dropped');
			}

			if((int)\structure\Structure::model()->pdo()->selectUnique('SELECT COUNT(*) FROM `'.$base.'`.`amapContract` WHERE seasonEmailedAt IS NOT NULL AND continuationEmailedAt IS NULL') > 0) {
				throw new \Exception('amapContract.seasonEmailedAt is not copied to continuationEmailedAt in '.$base.', play 2026-11-22-amap-continuation-envoi first, nothing is dropped');
			}

		}

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'amapContract', 'seasonEmailedAt')) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`amapContract` DROP COLUMN `seasonEmailedAt`, ALGORITHM=INSTANT');
			}

			// Les saisons partent sans archive : la sortie de la commande garde ce qui a été effacé, base par base.
			if(\data\SchemaLib::hasTable($base, 'amapSeason')) {
				echo 'Dans '.$base.', '.\data\SchemaLib::countRows($base, 'amapSeason').' saison(s) effacée(s), dont '.(int)\structure\Structure::model()->pdo()->selectUnique('SELECT COUNT(*) FROM `'.$base.'`.`amapSeason` WHERE closedAt IS NOT NULL').' close(s)'."\n";
				\data\SchemaLib::exec('DROP TABLE `'.$base.'`.`amapSeason`');
			}

		}

	}

};
?>
