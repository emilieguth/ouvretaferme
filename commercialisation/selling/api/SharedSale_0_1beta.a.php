<?php
namespace selling;

/**
 * Les commandes passées sur une boutique partagée, du côté de la structure qui la tient. Une boutique
 * partagée (shop\Shop.shared) réunit les produits de plusieurs producteurs : une commande client y
 * produit deux niveaux (shop\SaleLib::createSharedByShop()) — cette vente-ci, qui agrège la commande
 * entière chez l'animateur, et une vente ordinaire chez chaque producteur concerné, rattachée par
 * sharedParent.
 *
 * Elle n'a donc pas de lignes à elle : tout le contenu appartient aux ventes des producteurs, et ses
 * totaux sont leur somme, recalculée par recalculateShared(). C'est le même partage des rôles qu'entre
 * un marché et ses ventes encaissées.
 *
 * Lecture seule, et ce n'est pas une restriction : rien dans le produit ne modifie une vente partagée
 * à la main. Elle naît de la commande, se recalcule quand une vente fille bouge, et SaleLib::fillVat()
 * lui refuse la TVA, que portent les ventes des producteurs.
 */
class SharedSale_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'commercialisation';
	public string $scopeUsage = 'shops';

	public function __construct() {

		$this->list(
			'sharedSaleList',
			[
				'?customer' => Sale::getValidator('customer'),
				'?preparationStatus' => Sale::getValidator('preparationStatus'),
				'?paymentStatus' => Sale::getValidator('paymentStatus'),
				'?deliveredAtFrom' => new \FilterValidator('date'),
				'?deliveredAtTo' => new \FilterValidator('date'),
			]
		);

		$this->read('sharedSale/{id}');

		/**
		 * Les ventes des producteurs, celles qui portent le contenu. Elles appartiennent à d'autres
		 * structures que celle du jeton, et c'est assumé : l'animateur prépare la distribution, le web
		 * les lui montre déjà toutes (SaleLib::getByDate(), dont le filtre de structure est facultatif).
		 *
		 * Le cadrage tient à la vente parente, pas à un filtre : sharedSale/{id} n'est atteignable que par
		 * le propriétaire de la commande groupée, et createSharedByShop() la pose sur la structure de la
		 * boutique. Ce n'est donc pas ShareLib::match() qu'il faut ici — il répond à la question inverse,
		 * celle d'une structure participante qui lit une vente qui n'est pas à elle (Sale::canRead()), et
		 * l'animateur ne figure justement pas parmi les partages de sa propre boutique.
		 */
		$this->requestGet('sharedSale/{id}/salesList', $this->getPageArguments(), function(\ApiData $data) {

			[$count, $cSale] = SaleLib::getPageBySharedParent($data->e, ...$this->getPage($data));

			$data->push('count', $count);
			$data->pushCollection('list', $cSale);

		});

		/**
		 * Les articles de ces mêmes ventes, toutes structures confondues : salesList, comme toute liste,
		 * ne porte pas les lignes, et sale/{id}/itemsList ne répond qu'à la structure qui tient la vente.
		 * L'animateur, qui lit déjà les produits de chaque producteur sur la page de la date, n'avait donc
		 * aucun moyen de compter ce qu'il distribue. Même cadrage que salesList, par la commande parente.
		 */
		$this->requestGet('sharedSale/{id}/itemsList', $this->getPageArguments(), function(\ApiData $data) {

			[$count, $cItem] = ItemLib::getPageBySharedParent($data->e, ...$this->getPage($data));

			$data->push('count', $count);
			$data->pushCollection('list', $cItem);

		});

		/**
		 * Ni remise, ni facture, ni document, ni TVA : une commande groupée n'est pas facturée, elle est
		 * répartie. 'salesCount' porte le nombre de producteurs concernés — le nom de la colonne,
		 * sharedSales, dit mal ce qu'il compte une fois la ressource nommée.
		 *
		 * Pas de champ 'items' : mesuré, une vente partagée n'en porte aucun. Un tableau vide se lirait
		 * comme une commande sans contenu, alors que le contenu est ailleurs — sous salesList.
		 */
		$this->element(
			'selling\Sale',
			fn(\ApiData $data) => [
				'id', 'customer', 'deliveredAt',
				'shop', 'shopDate', 'shopPoint', 'shopComment',
				'type', 'taxes', 'hasVat',
				'priceExcludingVat', 'priceIncludingVat',
				'salesCount',
				'preparationStatus', 'paymentStatus', 'paymentAmount', 'paidAt',
				'comment'
			],
			[
				'salesCount' => fn(\ApiData $data, Sale $e) => $e['sharedSales'],
			],
			fn(Sale $e) => $e['profile'] === Sale::SHARED
		);

	}

	/**
	 * Les arguments d'une page des ventes ou des articles d'une commande collective, ceux de `listBy()` : la route
	 * s'écrit à la main, sa lecture bornée à la commande, et reste rangée parmi les listes par la doc, qui les
	 * reconnaît à `?start`.
	 */
	private function getPageArguments(): array {

		return [
			'?start' => new \FilterValidator(['int32', 'min' => 1]),
			'?limit' => new \FilterValidator(['int32', 'min' => 0, 'max' => 500]),
			'?preparationStatus' => Sale::getValidator('preparationStatus'),
		];

	}

	/**
	 * L'état demandé, puis la position et le nombre de la page, comme `listBy()` les lit.
	 */
	private function getPage(\ApiData $data): array {

		return [
			$data->exists('preparationStatus') ? $data->get('preparationStatus') : NULL,
			$data->get('?start', 1) - 1,
			$data->get('?limit', 100),
		];

	}

	public function getList(\ApiData $data): SaleModel {

		return $this->getNewModel($data)
			->whereCustomer(fn() => $data->get('customer'), if: $data->exists('customer'))
			->wherePreparationStatus(fn() => $data->get('preparationStatus'), if: $data->exists('preparationStatus'))
			->wherePaymentStatus(fn() => $data->get('paymentStatus'), if: $data->exists('paymentStatus'))
			->whereDeliveredAt('>=', fn() => $data->get('deliveredAtFrom'), if: $data->exists('deliveredAtFrom'))
			->whereDeliveredAt('<=', fn() => $data->get('deliveredAtTo'), if: $data->exists('deliveredAtTo'));

	}

	public function getNewModel(\ApiData $data): SaleModel {

		return new SaleModel()
			->whereStructure($data->eStructure)
			->whereProfile(Sale::SHARED);

	}

	/**
	 * Aucune route ne crée de vente partagée : cet élément ne sert qu'à ModuleApi::load(), qui en a
	 * besoin pour les routes sans id — ici la seule liste.
	 */
	public function getNewElement(\ApiData $data): Sale {

		return new Sale([
			'structure' => $data->eStructure,
			'profile' => Sale::SHARED,
			'shop' => new \shop\Shop(),
			'shopDate' => new \shop\Date()
		]);

	}

}
?>
