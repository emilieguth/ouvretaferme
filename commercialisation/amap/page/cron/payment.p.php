<?php
/**
 * La relance de ce qui reste impayé une semaine après une distribution (`RemindLib::remindUnpaid()`).
 * Un passage à lui, après le rappel du matin (`page/cron/duty.p.php`) : la relance ne prévient
 * d'aucune permanence, et rien ne la lie au rappel de permanence.
 */
new Page()
	->cron('unpaid', function($data) {

		\amap\RemindLib::remindUnpaid();

	}, interval: '0 9 * * *');
?>
