<?php
namespace quotation;

class CollectDaily extends CollectDailyElement {

	/**
	 * Le prix de chaque ferme, hors réseau comprises, gardé sans limite : seul le calcul du relevé le lit,
	 * aucun écran ni aucune route ne doit le montrer.
	 */
	public function canRead(): bool {
		return FALSE;
	}

}
?>
