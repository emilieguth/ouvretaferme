<?php
/**
 * Les offres échues de la liste d'attente (`ContractWaitingLib::expire()`). Le matin et non à minuit :
 * l'offre se lit déjà échue dès minuit, et l'e-mail qui dit au producteur qu'une place revient part à
 * une heure où il le lit.
 */
new Page()
	->cron('expire', function($data) {

		\amap\ContractWaitingLib::expire();

	}, interval: '0 8 * * *');
?>
