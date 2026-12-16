<?php
/**
 * L'e-mail de la distribution, une passe par jour à 7 h 15 : chaque AMAP règle son délai en jours, et
 * une passe manquée se rattrape le lendemain tant que la distribution n'est pas passée
 * (`RemindLib::getDistributionDue()`).
 */
new Page()
	->cron('distribution', function($data) {

		\amap\RemindLib::remindDistribution();

	}, interval: '15 7 * * *');
?>
