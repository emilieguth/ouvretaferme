<?php
/**
 * Rejoue les cotations dont le producteur a demandé le suivi automatique.
 *
 * Passe avant l'arrêté du jour : les prix réécrits cette nuit doivent être vus
 * par l'agrégation de la même nuit, et non attendre la suivante.
 */
new Page()
	->cron('index', function($data) {

		\quotation\SuggestionLib::updateTracked();

	}, interval: '20 3 * * *');
?>
