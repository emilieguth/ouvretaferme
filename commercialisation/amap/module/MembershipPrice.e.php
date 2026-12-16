<?php
namespace amap;

class MembershipPrice extends MembershipPriceElement {

	/** Le nombre de tarifs qu'une AMAP propose au plus : au delà, le formulaire public deviendrait une grille à lire. */
	const LIMIT = 10;

	public static function properties(\PropertyList $l): void {

		// Un montant au delà de la colonne a son propre refus : celui du schéma dit « positif ou nul »,
		// et le schéma refuserait de toute façon ce que cette étape laisse passer.
		$l->property('amount')
			->addAfterCast('max', fn(?float $amount): bool => (
				$amount === NULL or
				$amount <= MembershipPrice::model()->getPropertyRange('amount')[1]
			));

	}

	public function canRead(): bool {

		$this->expects(['amap']);
		return $this['amap']->canManage();

	}

}
?>
