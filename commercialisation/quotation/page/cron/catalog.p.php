<?php
/**
 * Reconstitue le prix catalogue de chaque rattachement accepté.
 *
 * Passe avant l'arrêté du jour : la valeur écrite cette nuit doit être vue par
 * l'agrégation de la même nuit, sans quoi l'arrêté travaille sur les tarifs de
 * la veille.
 */
new Page()
	->cron('index', function($data) {

		$stats = \quotation\ProductLib::updateCatalogPrices();

		echo $stats['lines']." rattachements, ".$stats['priced']." avec un prix, ".$stats['written']." réécrits\n";

	}, interval: '20 2 * * *');
?>
