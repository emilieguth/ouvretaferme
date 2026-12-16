<?php
new Page()
	/**
	 * Toutes les heures et non chaque nuit : une vente attend la date limite de ses adhérents
	 * (`SaleLib::getDueAt()`), qui tombe à toute heure, et elle doit naître dans l'heure qui suit la
	 * fermeture des commandes.
	 */
	->cron('create', function($data) {

		\amap\SaleLib::createDue();

	}, interval: '0 * * * *')
	/**
	 * Toutes les heures aussi, bien que la livraison ne change qu'à minuit : un passage manqué se
	 * rattrape à l'heure suivante et non le lendemain.
	 */
	->cron('deliver', function($data) {

		\amap\SaleLib::deliverDue();

	}, interval: '0 * * * *');
?>
