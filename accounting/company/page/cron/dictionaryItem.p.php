<?php
/**
 * Le filet de la file du dictionnaire des articles : une poussée faite pendant que la tâche tourne est
 * perdue, et une tâche reportée trente jours passe en échec. Toutes les heures, s'il reste un article en
 * attente, la tâche est poussée de nouveau, ce qui la recrée ou la ravive.
 *
 * À la minute 20, loin de l'heure pile, où la file démarre, et des passes des registres aux minutes 5,
 * 35 et 45.
 */
new Page()
	->cron('index', function($data) {

		\company\DictionaryItemLib::pushPending();

	}, interval: '20 * * * *');
?>
