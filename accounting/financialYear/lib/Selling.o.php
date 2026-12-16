<?php
namespace financialYear;

class SellingObserverLib {

	/**
	 * La fusion a déjà ouvert la base de la structure avant sa transaction, l'ouverture migrant la base par du
	 * DDL qui la validerait : la rappeler ici ressort aussitôt.
	 */
	public static function customerMerged(\selling\Customer $eCustomerMerged, \selling\Customer $eCustomerKept): void {

		if($eCustomerKept['structure']->hasAccounting()) {
			\structure\StructureLib::connectDatabase($eCustomerKept['structure']);
			SelfConsumptionLib::updateCustomer($eCustomerMerged, $eCustomerKept);
		}

	}

}
?>
