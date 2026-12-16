<?php
namespace selling;

class MarketDeviceNotPaid extends MarketDeviceNotPaidElement {

	/** Comme la vente qu'elle nomme, envoyée par une personne qui vend pour la structure. */
	public function canRead(): bool {

		$this->expects(['structure']);
		return $this['structure']->canSelling();

	}

	/** Seule la clé d'envoi passe par build(), le reste est posé par MarketLib::createNotPaidFromMarketDevice(). */
	public static function properties(\PropertyList $l): void {

		// Tirée par l'appareil pour cet envoi seul, de la même forme que la clé d'une vente déclarée
		$l->property('key')
			->required()
			->addBeforeCast('string', fn(mixed $key): bool => ($key === NULL or is_string($key)))
			->addAfterCheck('hex', fn(string $key): bool => preg_match('/^[0-9a-f]{32}\z/', $key) === 1);

	}

}
?>
