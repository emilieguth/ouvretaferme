<?php
/**
 * Expire chaque lien de paiement actif dont la date de validité est passée, chez nous et chez Stripe
 * (`LinkLib::expireAll()`).
 *
 * Un lien de paiement Stripe n'a pas d'échéance : la date que le producteur choisit n'existait que chez
 * nous, qui masquait le lien sur la fiche de la vente une fois la date passée, et le client pouvait encore
 * payer. Relevé le 08/10 sur une vente payée ce jour-là par un lien échu le 31/08 (demande : « il faut faire
 * une tâche planifiée qui désactive des liens expirés »).
 *
 * Passe peu après minuit : un lien vaut jusqu'à la fin de sa date.
 */
new Page()
	->cron('index', function($data) {

		\payment\LinkLib::expireAll();

	}, interval: '5 0 * * *');
?>
