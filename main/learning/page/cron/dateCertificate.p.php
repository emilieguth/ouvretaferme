<?php
/**
 * La nuit, les certificats VIVEA déposés sur une date (lot G194) qui ne se gardent plus : le PDF entier
 * et les pages que personne n'a reçues, un mois après le dépôt, et les pages envoyées, trois ans après la
 * date (`DateCertificateLib::purge()`).
 */
new Page()
	->cron('purge', function($data) {

		\learning\DateCertificateLib::purge();

	}, interval: '45 4 * * *');
?>
