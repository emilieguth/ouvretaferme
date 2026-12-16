<?php
namespace selling;

class MarketDeviceAlert extends MarketDeviceAlertElement {

	// Comme les mises de côté : une vente manquante ou une chaîne rompue se lit par le gérant
	public function canRead(): bool {

		$this->expects(['structure']);
		return $this['structure']->canManage();

	}

}
?>
