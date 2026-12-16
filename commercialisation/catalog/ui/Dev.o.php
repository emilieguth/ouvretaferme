<?php
namespace catalog;

class DevObserverUi {

	public static function apiLabels(): array {

		return [
			'catalog' => [
				// Un titre de groupe distinct de celui de catalog\Catalog : le même nom déclare deux
				// fois le tag, et GitBook n'affiche alors plus aucune catégorie de la référence.
				'title' => s('Catalogues de vente'),
				'description' => s('Les catalogues de vente de votre structure et les prix qu\'ils donnent à vos produits.')
			],
			'catalog\Catalog' => [
				'title' => s('Catalogues'),
				'plural' => s('catalogues'),
				'singular' => s('catalogue'),
				'gender' => 'm',
				'description' => s('Les catalogues de vente (marché privé ou marché professionnel) de votre structure, regroupant des offres sur vos produits.')
			],
			'catalog\Offer' => [
				'title' => s('Offres de catalogue'),
				'menu' => s('Offres'),
				'plural' => s('offres de catalogue'),
				'singular' => s('offre de catalogue'),
				'gender' => 'f',
				'description' => s("Le rattachement d'un produit à un catalogue (prix, limites de vente, promotion). Les offres composées (plusieurs produits assemblés) ne sont pas exposées par cette API.")
			],
		];

	}

}
?>
