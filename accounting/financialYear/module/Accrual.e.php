<?php
namespace financialYear;

class Accrual extends AccrualElement {

	// Seule la clôture l'écrit et seul le règlement d'une pièce la lit, par AccrualLib : aucune page ni
	// API ne la sert.
	public function canRead(): bool {
		return FALSE;
	}

	// Une vente ou une facture vit dans la base commune, où son id n'est unique que borné par la
	// structure : la trace n'en garde qu'une de la structure connectée.
	public static function properties(\PropertyList $l): void {

		$l->property('invoice')
			->addAfterCheck('structure', fn(\selling\Invoice $eInvoice): bool => (
				$eInvoice->empty() or
				\selling\Invoice::model()
					->whereStructure(\structure\Structure::getConnected())
					->exists($eInvoice)
			));

		$l->property('sale')
			->addAfterCheck('structure', fn(\selling\Sale $eSale): bool => (
				$eSale->empty() or
				\selling\Sale::model()
					->whereStructure(\structure\Structure::getConnected())
					->exists($eSale)
			));

	}

}
?>
