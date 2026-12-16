<?php
namespace amap;

class PaymentObserverLib {

	/**
	 * Un crédit de cagnotte rattrape les ventes de distribution livrées qu'elle n'avait pas pu régler
	 * (`SaleLib::debitWalletByCustomer()`), quel qu'en soit le chemin : la recharge en ligne, le chèque
	 * crédité par le producteur ou le bureau, le cadeau.
	 *
	 * Une recharge en ligne règle d'abord les échéances arrivées de la fiche
	 * (`SubscriptionPaymentLib::payByRefill()`) : le débit lit l'enveloppe de l'échéancier, que ces
	 * notes ouvrent, et les ventes de l'échéancier qui les attendaient se règlent avec elles.
	 *
	 * Seul un crédit compte, les débits passant aussi par `\payment\WalletLib::create()`, montant déjà
	 * signé. Le débit du rattrapage n'y repasse pas : il écrit par `createFromPayment()`, qui ne
	 * notifie pas, donc aucune boucle.
	 */
	public static function walletCreated(\payment\Wallet $eWallet): void {

		if($eWallet['amount'] > 0.0) {
			SubscriptionPaymentLib::payByRefill($eWallet);
			SaleLib::debitWalletByCustomer($eWallet['customer']);
		}

	}

	/**
	 * L'enveloppe des échéances notées réglées de la fiche (`WalletLib::getEnvelopesByCustomers()`), que le débit d'une
	 * part d'abonnement laisse dans la cagnotte (`\payment\WalletLib::getReserved()`) : elle attend les ventes de
	 * l'échéancier, que seul le rattrapage de l'AMAP règle.
	 */
	public static function getWalletReserved(\selling\Customer $eCustomer): float {

		return WalletLib::getEnvelopesByCustomers(new \Collection([$eCustomer['id'] => $eCustomer]))[$eCustomer['id']];

	}

}
?>
