<?php
/**
 * Met en file la notification des factures arrivées à échéance sans être réglées.
 *
 * Le matin, pour que la notification arrive avec la journée de travail. Le cron relit une fenêtre
 * de plusieurs jours (`NotificationLib::INVOICE_DUE_DAYS`) : une nuit manquée ne perd rien, et la
 * déduplication du moteur empêche une facture d'être annoncée deux fois.
 */
new Page()
	->cron('index', function($data) {

		\selling\NotificationLib::emitInvoicesDue();

	}, interval: '0 7 * * *');
?>
