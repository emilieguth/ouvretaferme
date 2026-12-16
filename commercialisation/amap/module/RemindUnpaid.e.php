<?php
namespace amap;

class RemindUnpaid extends RemindUnpaidElement {

	/**
	 * Une ligne dit qu'une vente a été rappelée : elle se lit partout où se lit la vente qu'elle
	 * nomme, et la déléguer laisse la règle à un seul endroit.
	 */
	public function canRead(): bool {

		$this->expects(['sale']);

		return $this['sale']->canRead();

	}

}
?>
