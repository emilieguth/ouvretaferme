<?php
namespace amap;

class ProductObserverLib {

	public static function isUsed(\product\Product $eProduct): bool {

		return (
			// `amapContractProduct.product` n'est pas nullable et ne passe par aucune offre : une ligne
			// de contrat dont le prix est celui du produit ne porte pas de `catalog`, donc l'offre ne la
			// voit pas. Sans ce terme, le produit part vraiment et la ligne désigne une ligne absente.
			ContractProduct::model()
				->whereProduct($eProduct)
				->exists() or
			// Et l'engagement, qui survit au retrait de la ligne de contrat dont il est né : la
			// souscription porte le produit à elle, par sa formule ou par chaque case de sa grille, sans
			// passer par la ligne au-dessus. Sans ces deux termes, la dernière ligne de contrat retirée
			// laisse partir le produit et l'engagement désigne une ligne absente.
			Subscription::model()
				->whereProduct($eProduct)
				->exists() or
			SubscriptionDistributionProduct::model()
				->whereProduct($eProduct)
				->exists()
		);

	}

}
?>
