<?php
new Page()
	/**
	 * Ce qui reste à régler part dans ce passage, juste avant le rappel de permanence, et non dans un
	 * passage à lui : l'e-mail des règlements prévient de sa permanence celui qui en tient une, et le
	 * rappel de permanence ne peut le sauter que s'il reçoit, dans le même processus, la liste de ceux
	 * qui viennent d'être prévenus (G9-31, H10 et H13). Le rappel de permanence part même si la passe
	 * des règlements lève (`RemindLib::remindMorning()`).
	 */
	->cron('remind', function($data) {

		\amap\RemindLib::remindMorning(\amap\RemindLib::remindPayment(...), \amap\DutyLib::remind(...));

	}, interval: '30 7 * * *')
	->cron('alert', function($data) {

		\amap\DutyLib::alert();

	}, interval: '30 8 * * *');
?>
