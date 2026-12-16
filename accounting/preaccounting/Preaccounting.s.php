<?php
namespace preaccounting;

class PreaccountingSetting extends \Settings {

	/**
	 * Date à partir de laquelle on passe sur une ventilation agrégée par vente
	 * des paiements des market
	 * (au lieu de la répartition par moyen de paiement parmi l'ensemble des moyens de paiement)
	 */
	const NEW_MARKET_CASH_VENTILATION_FROM = '2026-06-29';

}
