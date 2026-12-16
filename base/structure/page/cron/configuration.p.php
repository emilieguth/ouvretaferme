<?php
/**
 * Le passage de TVA du jour : la redevabilité et l'exigibilité de chaque structure prennent le choix de l'historique
 * en vigueur aujourd'hui. Un changement programmé ne s'écrit que dans l'historique, et le réglage le suit le jour dit
 * (`ConfigurationLib::synchronizeHistory()`). Une nuit manquée se rattrape la suivante.
 *
 *   php framework/lime.php -e dev structure/cron/configuration:vat
 */
new Page()
	->cron('vat', function($data) {

		$changed = \structure\ConfigurationLib::synchronizeHistory();

		echo count($changed).' structure(s) alignée(s) sur l\'historique'.($changed === [] ? '' : ' : #'.implode(', #', $changed))."\n";

	}, interval: '5 0 * * *');
?>
