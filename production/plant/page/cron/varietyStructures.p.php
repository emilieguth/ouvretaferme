<?php
/**
 * Recompte sur chaque variété de référence les structures installées qui tiennent une variété
 * rattachée, que l'autocomplétion d'une variété lit pour proposer les plus cultivées
 * (`reference\PlantVarietyLib::synchronizeStructures()`).
 *
 * De nuit, parce que le compte ouvre la base de chaque structure installée : une variété ajoutée
 * dans la journée entre dans le classement le lendemain.
 *
 *   php framework/lime.php -e dev plant/cron/varietyStructures
 */
new Page()
	->cron('index', function($data) {

		\reference\PlantVarietyLib::synchronizeStructures();

	}, interval: '20 3 * * *');
?>
