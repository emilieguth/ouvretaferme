<?php
/**
 * Backup
 *
 */
(new Page())
	->cron('index', function($data) {

		// Le nettoyage passe avant l'envoi : ce qu'il retire sort déjà de la fenêtre une fois l'archive de la nuit
		// arrivée, et le serveur de sauvegarde ne porte jamais une archive du stockage de trop, même le temps de
		// l'envoi. Un envoi raté laisse donc une nuit de moins, jamais une sauvegarde gardée hors de la fenêtre.
		\main\BackupLib::cleanDatabase();
		\main\BackupLib::cleanStorage();

		// Prise après le nettoyage, pour que `checkDiskSpace()` mesure ce que l'envoi seul a consommé.
		$free = \main\BackupLib::getFreeSpace();

		$messages = [
			...\main\BackupLib::backupDatabase(),
			...\main\BackupLib::backupStorage(),
		];

		\main\BackupLib::checkDiskSpace($free);
		\main\BackupLib::checkPreviousBackups();

		// Un envoi raté lève une exception, comme les autres crons, une fois les contrôles joués : aucun ne
		// dépend de l'envoi de la nuit, et l'exception porte l'échec jusqu'au journal des erreurs, là où une
		// sauvegarde manquée se voit.
		if($messages !== []) {
			throw new \Exception('main/cron/backup: '.implode(' ', $messages));
		}

	}, interval: '15 3 * * *')
	->cron('database', function($data) {

		$messages = \main\BackupLib::dumpDatabase();

		if($messages !== []) {
			throw new \Exception('main/cron/backup:database: '.implode(' ', $messages));
		}

	}, interval: '17 2 * * *');
?>
