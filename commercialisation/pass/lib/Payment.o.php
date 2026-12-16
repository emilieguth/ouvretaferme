<?php
namespace pass;

class PaymentObserverLib {

	/**
	 * Un crédit de cagnotte rattrape les parts des livraisons faites que le solde n'avait pas couvertes, sur chaque
	 * abonnement du client réglé par la cagnotte (`PassLib::debitWallet()`). Inscrit après l'AMAP
	 * (`main/package.c.php`) : l'AMAP règle d'abord ses ventes, et les parts se débitent sur ce qui reste, moins ce que
	 * l'échéancier de l'AMAP y retient (`\payment\WalletLib::getReserved()`).
	 *
	 * Seul un crédit compte. Le débit d'une part n'y repasse pas : il écrit par `\payment\WalletLib::createFromPayment()`,
	 * qui ne notifie pas. Un refus métier rend faux sans rien écrire, et le crédit reste acquis ; une erreur de base
	 * remonte, la transaction du crédit étant déjà défaite.
	 */
	public static function walletCreated(\payment\Wallet $eWallet): void {

		if(
			$eWallet['amount'] <= 0.0 or
			PassSetting::isActive($eWallet['structure']) === FALSE
		) {
			return;
		}

		// Clos ou résilié, un abonnement peut encore devoir les parts de livraisons faites : seules celles-là se débitent
		// (`PassLib::debitWallet()`), une livraison annulée n'en ayant pas
		$cPass = Pass::model()
			->select(['id', 'customer'])
			->join(Offer::model(), 'm1.offer = m2.id')
			->where('m1.customer', $eWallet['customer'])
			->where('m2.paymentMode', Offer::WALLET)
			->sort(['m1.id' => SORT_ASC])
			->getCollection();

		foreach($cPass as $ePass) {
			PassLib::debitWallet($ePass);
		}

	}

}
?>
