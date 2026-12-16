<?php
namespace payment;

class PaymentSetting extends \Settings {

	const WALLET_SOURCE_ACCOUNTS = [Wallet::OUT_MANUAL, Wallet::IN_MANUAL];
	const WALLET_SOURCE_PAYMENTS = [Wallet::OUT_PAYMENT, Wallet::IN_PAYMENT];

	const WALLET_DEBIT = [Wallet::OUT_MANUAL, Wallet::OUT_INVOICE, Wallet::OUT_PAYMENT, Wallet::OUT_SALE, Wallet::OUT_OVERPAID];
	const WALLET_CREDIT = [Wallet::INITIAL, Wallet::IN_GIFT_VOUCHER, Wallet::IN_PAYMENT, Wallet::IN_MANUAL, Wallet::IN_OVERPAID];

	const OAUTH_STATE_LIFETIME = 3600;

	// Ses clés manuelles sont celles du compte plateforme, et Stripe refuse qu'une plateforme se connecte à elle-même par OAuth
	const PLATFORM_STRUCTURE = \main\MainSetting::SAS_STRUCTURE;

	// Les pages qui relient une structure à Stripe ou à SumUp, ou qui encaissent par eux. Fermées sur hier par son bloc
	// de main/Lime.s.php (décidé le 2026-11-26) : l'instance coupée ne laisse partir aucun appel, la connexion ou
	// l'encaissement échouerait sans dire pourquoi, et ce qui en resterait disparait à la restauration de la nuit.
	// Une propriété et non une constante : un test la ferme pour jouer le refus.
	public static bool $providerOpen = TRUE;

	/**
	 * Stripe refuse un paiement par carte d'un montant inférieur, en euros, par `amount_too_small`
	 * (docs.stripe.com/currencies#minimum-and-maximum-charge-amounts) : une boutique ne propose pas la carte sous ce
	 * montant, à la commande comme à chaque part d'une commande collective, plutôt que de mener le client à une
	 * erreur de Stripe.
	 */
	const STRIPE_CARD_AMOUNT_MIN = 0.5;

}

?>
