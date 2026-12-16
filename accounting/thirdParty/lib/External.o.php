<?php
namespace thirdParty;

class ExternalObserverLib {

	/**
	 * Le client confirmé sur un ticket reçoit son tiers. Le membre qui confirme peut n'avoir que le rôle des
	 * ventes, quand un tiers s'écrit d'ordinaire avec le rôle comptable : le passage est celui d'une facture
	 * de vente qui écrit son rapprochement bancaire (`bank\SellingObserverLib::invoiceCreated()`), et le
	 * tiers ne porte que ce que la fiche client, qu'il a le droit d'écrire, porte déjà, son nom, son SIRET
	 * et son SIREN. Le ticket vit dans la base de la structure, déjà ouverte.
	 */
	public static function customerConfirmed(\selling\Customer $eCustomer): void {
		ThirdPartyLib::getOrCreateByCustomer($eCustomer);
	}

}
?>
