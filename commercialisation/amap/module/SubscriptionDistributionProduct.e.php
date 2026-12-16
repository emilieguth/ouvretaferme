<?php
namespace amap;

/**
 * Une case de la grille d'une commande par date (`Contract::ORDER_BY_DATE`) : la quantité d'un
 * produit commandée pour une date engagée, au prix figé à la souscription.
 *
 * Une ligne par case non nulle, sous la `SubscriptionDistribution` de la date : une case à zéro n'a
 * pas de ligne, comme une date décochée n'en a pas. Le `UNIQUE(subscriptionDistribution, product)`
 * garantit qu'une date ne commande jamais deux fois le même produit.
 *
 * Le prix est figé par case et non par souscription, celle-ci ne portant plus de produit sur ce
 * profil : c'est le pendant de `Subscription.unitPrice` (R-13), pour chaque produit de la grille.
 */
class SubscriptionDistributionProduct extends SubscriptionDistributionProductElement {

	public static function getSelection(): array {

		return parent::getSelection() + [
			'product' => ['name', 'profile', 'vat', 'unit', 'variantOf']
		];

	}

	/**
	 * Une case se lit et s'écrit comme la date qui la porte, et donc comme la souscription : la
	 * déléguer laisse une seule règle à un seul endroit.
	 */
	public function canRead(): bool {

		$this->expects(['subscriptionDistribution']);

		return $this['subscriptionDistribution']->canRead();

	}

	public function canWrite(): bool {

		$this->expects(['subscriptionDistribution']);

		return $this['subscriptionDistribution']->canWrite();

	}

	/**
	 * Seule `number` se poste, sous `number[<distribution>_<product>]` : la date et le produit
	 * viennent de l'index, que `SubscriptionDistributionProductLib::prepareBySubscription()` légitime
	 * avant `buildIndex()`, et le prix de la ligne du contrat.
	 *
	 * La quantité garde la borne du schéma (au moins 0,01) : une case vide ou à zéro est écartée
	 * avant l'appel, parce que « rien à cette date » est un choix légitime de la grille et non une
	 * quantité refusée.
	 */
	public static function properties(\PropertyList $l): void {

		// La colonne arrondit à son échelle ce qu'on lui écrit, et `build()` ne juge que la plage.
		// Arrondie ici comme la colonne le fera, la quantité que `build()` rend est celle que la base
		// stockera, et le montant annoncé avant l'écriture
		// (`SubscriptionDistributionProductLib::getAmount()`) additionne les nombres que la signature
		// écrira. Devant le contrôle de la plage, qui refuse ce que l'arrondi ramène à zéro.
		$l->property('number')
			->addAfterCast('scale', function(?float &$number): bool {

				if($number !== NULL) {
					$number = round($number, SubscriptionDistributionProduct::model()->getPropertyDecimal('number'));
				}

				return TRUE;

			});

	}

}
?>
