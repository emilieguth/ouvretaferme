<?php
/**
 * Les factures qu'une souscription réglée n'a pas reçues (`\pass\PassLib::invoiceMissing()`). Toutes les heures, et non
 * dans la passe des factures, qui tourne toutes les deux secondes : une facture qui échoue toujours n'y laisse qu'un
 * warning par heure.
 */
new Page()
	->cron('index', function($data) {

		\pass\PassLib::invoiceMissing();

	}, interval: '0 * * * *');
?>
