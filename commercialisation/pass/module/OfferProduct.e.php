<?php
namespace pass;

class OfferProduct extends OfferProductElement {

	public static function getSelection(): array {

		return parent::getSelection() + [
			// Le nom du principal, que la souscription fige dans le nom d'une variante (`PassLib::buildProducts()`)
			'product' => \product\ProductElement::getSelection() + ['variantOf' => ['name']]
		];

	}

	public function canRead(): bool {

		$this->expects(['structure']);
		return $this['structure']->canSelling();

	}

	/**
	 * Un produit du contenu est un produit vendable de la structure (`Product::acceptSell()`), avec un prix
	 * particulier, dont la souscription fige la valeur : jamais le produit abonnement d'une autre offre. Un produit
	 * déjà dans le contenu de l'offre y reste quand il ne l'est plus, sans quoi l'offre ne s'enregistrerait plus.
	 */
	public static function properties(\PropertyList $l): void {

		$l->property('product')
			->addAfterCheck('owned', function(\product\Product $eProduct): bool {

				$this->expects(['structure', 'offer']);

				if(
					$this['offer']->notEmpty() and
					OfferProduct::model()
						->whereOffer($this['offer'])
						->whereProduct($eProduct)
						->exists()
				) {
					return TRUE;
				}

				$eProductOwned = OfferLib::filterProducts(\product\Product::model(), $this['structure'])
					->select(\product\Product::getSelection())
					->whereId($eProduct['id'])
					->get();

				return (
					$eProductOwned->notEmpty() and
					$eProductOwned->acceptSell()
				);

			});

	}

}
?>
