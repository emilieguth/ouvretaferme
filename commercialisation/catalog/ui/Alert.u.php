<?php
namespace catalog;

class AlertUi {

	public static function getError(string $fqn, array $options): mixed {

		return match($fqn) {

			'Catalog::name.comma' => s("Le nom du catalogue ne peut pas contenir de virgule."),
			'Catalog::name.duplicate' => s("Il y a déjà un catalogue avec ce nom."),

			'Offer::available.check' => s("Vous devez indiquer des limites supérieures à zéro ou laisser ce champ vide."),
			'Offer::price.source' => s("Le prix doit être déverrouillé d'abord"),
			'Offer::price.check' => s("Vous devez indiquer un prix valable."),
			'Offer::limitEndAt.consistency' => s("La fin de la prise des commandes doit avoir lieu après le début de prise des commandes."),
			'Offer::limitMax.consistency' => s("La quantité maximale autorisée par commande ne peut pas être inférieur au minimum de commande."),
			'Offer::excludeCustomers.consistency' => s("Vous ne pouvez pas à la fois autoriser et interdire les commandes d'un produit à certains clients."),
			'Offer::excludeShops.consistency' => s("Vous ne pouvez pas à la fois autoriser et interdire un produit sur certaines boutiques."),
			'Offer::empty' => s("Vous n'avez sélectionné aucun produit."),
			'Offer::createCollectionError' => s("Il y a des erreurs à vérifier sur un ou plusieurs produits que vous souhaitez ajouter."),
			'Offer::priceDiscount.value' => s("Le prix remisé doit être plus avantageux que le prix de base."),
			'Offer::priceSteps.format' => s("Vos paliers de prix doivent porter une quantité et un prix, trois au maximum, et deux paliers ne peuvent pas démarrer à la même quantité."),
			'Offer::priceSteps.consistency' => s("Une remise sur volume descend : chaque palier doit être moins cher que le prix de base, et moins cher que le palier qui le précède."),

			'Offer::variantsList.check' => s("Une des variantes choisies ne peut pas être vendue dans ce catalogue."),

			'Offer::product.check' => s("Une offre se pose sur un produit vendable. Un produit principal à variantes n'a de ligne que dans un catalogue, comme tête de sa famille."),
			'Offer::product.empty' => s("Indiquez le produit de l'offre."),
			'Offer::product.offerable' => s("Ce produit ne peut pas être vendu dans ce catalogue, qui ne prend que des produits actifs et proposés à sa clientèle, particuliers ou professionnels."),
			'Offer::catalog.check' => s("Ce catalogue n'existe pas dans votre structure."),
			'Offer::catalog.empty' => s("Indiquez le catalogue de l'offre."),

			default => NULL

		};

	}

	public static function getSuccess(string $fqn, array $options = []): ?string {

		return match($fqn) {

			'Catalog::synchronizedPrices' => s("Les prix du catalogue ont bien été synchronisés avec les prix de base des produits !"),
			'Catalog::duplicated' => s("Le catalogue a bien été dupliqué ici !"),
			'Catalog::created' => s("Le catalogue a bien été créé !"),
			'Catalog::updated' => s("Le catalogue a bien été mis à jour !"),

			'Offers::created' => s("Les produits ont bien été ajoutés."),
			'Offer::updated' => s("Le produit a bien été mis à jour."),
			'Offer::offerPriceUpdated' => s("Vous pouvez désormais personnaliser le prix de ce produit dans le catalogue."),
			'Offer::productPriceUpdated' => s("Le prix de base du produit s'applique désormais dans le catalogue"),
			'Offer::deleted' => s("Le produit a bien été supprimé."),

			default => NULL

		};

	}

}
?>
