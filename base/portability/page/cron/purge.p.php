<?php
/**
 * La tâche de nuit de l'archive : elle efface les archives échues, les demandes restées sans archive et les
 * dossiers d'essai abandonnés. Elle ne lit pas le drapeau, qui ne garde que ce que voit le propriétaire.
 */
new Page()
	->cron('index', function($data) {

		$purged = \portability\RequestLib::purge();

		echo $purged['requests'].' demandes d\'archive effacées, '.$purged['directories'].' dossiers d\'essai effacés'."\n";

	}, interval: '15 5 * * *');
?>
