<?php
namespace external;

/**
 * Ce que montre le panneau d'import à une structure qui n'a pas l'offre (offre-verrou, tours 5 et 6,
 * décidé le 14/10/2026) : sa dernière vente de marché saisie à la main, sinon sa plus longue vente
 * saisie à la main, sinon un exemple. Seules comptent les ventes qu'un import aurait évité de taper :
 * ni boutique, ni import, ni partage, ni composition, ni annulation.
 */
class PreviewLib {

	const MARKET = 'market';
	const SALE = 'sale';
	const EXAMPLE = 'example';

	// Une vente plus courte ne fait pas un ticket, et un marché saisi en une ligne (« CA F/L Marché de Gan ») non plus.
	const ITEMS_MIN = 5;

	// Les lignes montrées du ticket et de la vente, les autres se comptent.
	const ITEMS_SHOWN = 5;

	public static function get(\structure\Structure $eStructure): array {

		// Depuis le 1er du mois précédent : un mois entier à compter, et la dernière vente même quand elle est de ce mois-ci.
		$from = date('Y-m-d', \Clock::shift('first day of last month'));

		// Rendue une fois : getSql() consomme sa requête. Le préfixe t laisse le s à la requête des ventes qui la cite dans celle des lignes.
		$sqlCustomerMarket = new \selling\CustomerModel()
			->select('id')
			->whereStructure($eStructure)
			->whereName('LIKE', '%march%')
			->getSql('t');

		$eSale = self::getSaleModel($eStructure, $from)
			->select(self::getSaleSelection())
			->whereCustomer('IN', $sqlCustomerMarket)
			->whereItems('>=', self::ITEMS_MIN)
			->sort(['deliveredAt' => SORT_DESC, 'id' => SORT_DESC])
			->get();

		if($eSale->notEmpty()) {

			$eSaleFigures = self::getSaleModel($eStructure, $from)
				->select(self::getFiguresSelection())
				->whereCustomer('IN', $sqlCustomerMarket)
				->get();

			$eItemProducts = \selling\Item::model()
				->select([
					'products' => new \Sql('COUNT(DISTINCT product)', 'int'),
					'productsMissing' => new \Sql('SUM(product IS NULL)', 'int'),
				])
				->whereSale('IN', self::getSaleModel($eStructure, $from)->select('id')->whereCustomer('IN', $sqlCustomerMarket)->getSql())
				->whereIngredientOf(NULL)
				->get();

			return [
				'type' => self::MARKET,
				'from' => $from,
				'eSale' => self::fillItems($eSale),
				// « Marché d'Ingrandes » se dit « votre marché d'Ingrandes », « Halle du marché » se nomme tel quel
				'customerMarket' => (mb_stripos($eSale['customer']['name'], 'march') === 0),
				'sales' => $eSaleFigures['sales'],
				'items' => $eSaleFigures['items'],
				'products' => $eItemProducts['products'],
				'productsMissing' => $eItemProducts['productsMissing'],
			];

		}

		$eSale = self::getSaleModel($eStructure, $from)
			->select(self::getSaleSelection())
			->whereItems('>=', self::ITEMS_MIN)
			->sort(['items' => SORT_DESC, 'deliveredAt' => SORT_DESC, 'id' => SORT_DESC])
			->get();

		if($eSale->notEmpty()) {

			$eSaleFigures = self::getSaleModel($eStructure, $from)
				->select(self::getFiguresSelection())
				->get();

			return [
				'type' => self::SALE,
				'from' => $from,
				'eSale' => self::fillItems($eSale),
				'sales' => $eSaleFigures['sales'],
				'items' => $eSaleFigures['items'],
			];

		}

		return [
			'type' => self::EXAMPLE,
		];

	}

	// Chaque requête part d'un modèle neuf : les conditions posées sur l'une ne passent pas à la suivante.
	private static function getSaleModel(\structure\Structure $eStructure, string $from): \selling\SaleModel {

		return new \selling\SaleModel()
			->whereStructure($eStructure)
			->whereProfile(\selling\Sale::SALE)
			->whereShop(NULL)
			->whereImported(FALSE)
			->whereSharedParent(NULL)
			->whereCompositionOf(NULL)
			->wherePreparationStatus('!=', \selling\Sale::CANCELED)
			->whereDeliveredAt('BETWEEN', new \Sql(\selling\Sale::model()->format($from).' AND '.\selling\Sale::model()->format(\Clock::date())));

	}

	private static function getSaleSelection(): array {

		return [
			'id', 'deliveredAt', 'items', 'taxes', 'hasVat', 'priceExcludingVat', 'priceIncludingVat',
			'customer' => ['name', 'type'],
		];

	}

	private static function getFiguresSelection(): array {

		return [
			'sales' => new \Sql('COUNT(*)', 'int'),
			'items' => new \Sql('SUM(items)', 'int'),
		];

	}

	private static function fillItems(\selling\Sale $eSale): \selling\Sale {

		$eSale['cItem'] = \selling\Item::model()
			->select([
				'name', 'number', 'price',
				'unit' => ['singular', 'plural', 'short'],
			])
			->whereSale($eSale)
			->whereIngredientOf(NULL)
			->sort(['price' => SORT_DESC, 'id' => SORT_ASC])
			->getCollection(0, self::ITEMS_SHOWN);

		$eSale['itemsRemaining'] = $eSale['items'] - $eSale['cItem']->count();

		// Le ticket imprime le total dans les taxes de la vente, sans le dire
		$eSale['receiptTotal'] = match($eSale['taxes']) {
			\selling\Sale::INCLUDING => $eSale['priceIncludingVat'],
			\selling\Sale::EXCLUDING => $eSale['priceExcludingVat'],
		};

		return $eSale;

	}

}
?>
