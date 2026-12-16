<?php
namespace payment;

/**
 * La vente d'une inscription à une date de formation payée en ligne. Elle se lit par l'équipe qui
 * vend pour la structure, comme le lien de paiement qu'elle porte.
 */
class DateEnrollmentSale extends DateEnrollmentSaleElement {

	public function canRead(): bool {

		$this->expects(['structure']);
		return $this['structure']->canSelling();

	}

}
?>
