<?php
/**
 * L'archive des bases de structure et son envoi au serveur de sauvegarde, chaque nuit à 3 h. Leurs
 * dumps sont ceux du dump unique de 2 h 17 (`\main\BackupLib::dumpDatabase()`), et sont refaits ici
 * base par base quand il n'a pas fini ou a échoué (`\main\BackupLib::isDumpedTogether()`). Le compte
 * MySQL est celui de l'application (`\main\BackupLib::dump()`), la ligne de crontab n'en porte aucun.
 *
 * `structure=<id>` ne refait que le dump de cette structure, sans archive ni envoi, pour en
 * disposer avant un geste risqué sur sa base.
 */
new Page()
	->cron('index', function($data) {

		// Un numéro illisible ne trouve aucune structure : il ne doit pas valoir « toutes », qui
		// relancerait la nuit entière et remplacerait l'archive du jour.
		$isSingle = get_exists('structure');

		// Un échec est levé une fois toutes les structures tentées et l'archive envoyée : une base
		// qu'on ne sait pas sauvegarder ne doit pas priver les suivantes de leur sauvegarde.
		$messages = [];

		if($isSingle) {

			$cStructure = \structure\Structure::model()
				->select('id')
				->whereId(GET('structure', '?int'))
				->getCollection();

			foreach($cStructure as $eStructure) {
				$messages = [...$messages, ...\main\BackupLib::dumpStructure(\structure\StructureSetting::getDatabaseName($eStructure))];
			}

			if($cStructure->empty()) {
				$messages[] = 'Aucune structure ne porte le numéro demandé.';
			}

		} else {

			$isDumpedTogether = \main\BackupLib::isDumpedTogether();

			// Les bases que le dump unique aurait prises : une structure sans base n'a rien à sauvegarder
			if($isDumpedTogether === FALSE) {

				foreach(\main\BackupLib::getStructureDatabases() as $base) {
					$messages = [...$messages, ...\main\BackupLib::dumpStructure($base)];
				}

			}

			$bases = [];

			foreach(\structure\StructureSetting::FIXTURE_STRUCTURES as $fixtureStructureId) {

				$database = \structure\StructureSetting::getDatabaseName(new \structure\Structure(['id' => $fixtureStructureId]));

				if(\structure\Structure::model()->pdo()->select('SHOW DATABASES LIKE \''.$database.'\'')->fetch() !== FALSE) {
					$bases[] = $database;
				}

			}

			$messages = [
				...$messages,
				...\main\BackupLib::archiveStructures($isDumpedTogether),
				...\main\BackupLib::backupDecor($bases),
				...\main\BackupLib::backupStructures(),
			];

		}

		if($messages !== []) {
			throw new \Exception('company/cron/backup: '.implode(' ', $messages));
		}

	}, interval: '0 3 * * *');
?>
