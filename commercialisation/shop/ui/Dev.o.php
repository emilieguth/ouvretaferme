<?php
namespace shop;

class DevObserverUi {

	public static function apiLabels(): array {

		return [
			// Deux sujets plutôt qu'un : la boutique et ce qui la fait tourner d'un côté, ce qui ne vaut
			// que pour une boutique collective de l'autre. Les rayons et les producteurs n'ont aucun
			// sens sur une boutique personnelle, et les regrouper évite de les proposer à tout le monde.
			'shop' => [
				'title' => s('Boutique en ligne'),
				'menu' => s('Boutiques'),
				'description' => s("Votre boutique en ligne : ce qu'elle propose, quand vos clients commandent et où ils retirent.")
			],
			'shop:shared' => [
				'title' => s('Boutique collective'),
				'description' => s("Ce qui ne concerne qu'une boutique tenue pour plusieurs producteurs : ceux qui y vendent et les rayons sous lesquels leurs produits apparaissent.")
			],
			'shop\Shop' => [
				'title' => s('Boutiques'),
				'plural' => s('boutiques'),
				'singular' => s('boutique'),
				'gender' => 'f',
				'description' => s("Vos boutiques en ligne, celles que vous tenez comme celles que vous avez rejointes. Le champ role dit de quel côté vous êtes : propriétaire, vous la paramétrez ; participant, vous y vendez sans la modifier. Une boutique collective (shared) réunit les produits de plusieurs producteurs sur un même étal. Les e-mails de suivi et les clients autorisés (emailNewSale, emailEndDate, limitCustomers, limitGroups) ne sont rendus qu'au propriétaire, comme, sur une boutique collective, le groupage des produits et les étiquettes (sharedGroup, sharedExport).")
			],
			// Le module s'appelle Date, le produit dit "vente" : c'est le vocabulaire de l'écran qui est
			// repris, en le qualifiant pour ne pas le confondre avec une vente de selling\Sale.
			'shop\Date' => [
				'title' => s('Ventes de boutique'),
				'menu' => s('Ventes'),
				'plural' => s('ventes de boutique'),
				'singular' => s('vente de boutique'),
				'gender' => 'f',
				'description' => s("Les périodes pendant lesquelles vos clients commandent, et la date à laquelle ils sont livrés. Une boutique ouverte en permanence n'en a qu'une ; une boutique à fréquence en a autant que d'ouvertures. Sur une boutique collective, elles appartiennent à qui la tient.")
			],
			'shop\Point' => [
				'title' => s('Points de retrait'),
				'menu' => s('Points de retrait'),
				'plural' => s('points de retrait'),
				'singular' => s('point de retrait'),
				'gender' => 'm',
				'description' => s("Où vos clients récupèrent leur commande : un lieu de retrait, une tournée de livraison ou une expédition. Ils appartiennent à votre structure et se réutilisent d'une boutique à l'autre, chaque vente choisissant ceux qu'elle propose.")
			],
			'shop\Range' => [
				'title' => s('Catalogues en boutique'),
				'menu' => s('Catalogues'),
				'plural' => s('catalogues en boutique'),
				'singular' => s('catalogue en boutique'),
				'gender' => 'm',
				'description' => s("Le rattachement d'un de vos catalogues à une boutique collective : c'est par là que vos produits arrivent sur l'étal commun. Un rattachement automatique suit les ventes à venir, un rattachement manuel ne vaut que pour celles que vous désignez.")
			],
			'shop\Department' => [
				'title' => s('Rayons'),
				'group' => 'shop:shared',
				'plural' => s('rayons'),
				'singular' => s('rayon'),
				'gender' => 'm',
				'description' => s("Les rayons d'une boutique collective, qui regroupent les catalogues de plusieurs producteurs sous un même intitulé. Réservés à qui tient la boutique.")
			],
			'shop\Share' => [
				'title' => s('Producteurs'),
				'group' => 'shop:shared',
				'plural' => s('producteurs'),
				'singular' => s('producteur'),
				'gender' => 'm',
				'description' => s("Les producteurs qui vendent sur une boutique collective. Celui qui la tient les voit tous et choisit sous quel libellé chacun apparaît ; un producteur ne voit que la sienne et y choisit son mode de règlement (paymentMethod), que lui seul reçoit. Rejoindre une boutique se fait avec un code d'invitation, hors API.")
			]
		];

	}

	public static function apiRoutes(): array {

		return [
			'GET shop/{id}/datesList' => ['resource' => 'shop\Date', 'label' => s("Lister les ventes d'une boutique")],
			'GET shop/{id}/rangesList' => ['resource' => 'shop\Range', 'label' => s("Lister les catalogues rattachés à une boutique")],
			'GET shop/{id}/departmentsList' => ['resource' => 'shop\Department', 'label' => s("Lister les rayons d'une boutique collective")],
			'GET shop/{id}/sharesList' => ['resource' => 'shop\Share', 'label' => s("Lister les producteurs d'une boutique collective")],
		];

	}

	public static function apiFields(): array {

		// Lue dans le corps à la création (Department_0_1betaApi::load(), Range_0_1betaApi::load())
		$shop = [
			'type' => 'integer',
			'format' => 'int64',
			'gestures' => ['create'],
			'required' => TRUE,
			'example' => 1,
			'description' => s("Référence de la boutique, qui ne change plus ensuite. Identifiant d'un élément `Shop` que vous tenez."),
		];

		return [
			'shop\Department' => [
				'shop' => $shop
			],
			'shop\Range' => [
				'shop' => $shop
			],
			'shop\Shop' => [
				'role' => [
					'type' => 'string',
					'enum' => ['owner', 'participant'],
					'description' => s("Votre position sur cette boutique : owner si elle vous appartient, participant si vous l'avez rejointe")
				],
				'logo' => [
					'type' => 'string',
					'format' => 'uri',
					'nullable' => TRUE,
					'description' => s("Adresse du logo, ou null si la boutique n'en a pas")
				],
				'banner' => [
					'type' => 'string',
					'format' => 'uri',
					'nullable' => TRUE,
					'description' => s("Adresse de la bannière, ou null si la boutique n'en a pas")
				]
			],
			'shop\Date' => [
				'isOrderable' => [
					'type' => 'boolean',
					'description' => s('Indique si les commandes sont ouvertes en ce moment')
				]
			],
			'shop\Share' => [
				'structureName' => [
					'type' => 'string',
					'description' => s("Nom du producteur, tel que la boutique l'affiche")
				]
			]
		];

	}

}
?>
