<?php
namespace selling;

class PreparationLib {

	public static function start(\structure\Structure $eStructure, string $input) {

		$testIds = explode(',', $input);
		array_walk($testIds, fn(&$value) => $value = (int)$value);

		$ids = Sale::model()
			->whereStructure($eStructure)
			->whereId('IN', $testIds)
			->wherePreparationStatus(Sale::CONFIRMED)
			->getColumn('id');

		$orderedIds = array_intersect($testIds, $ids);

		\structure\MemberLib::setView('viewSellingPreparing', $eStructure, $orderedIds ?: NULL);

	}

	public static function getRemaining(Sale $eSale): int {

		return Item::model()
			->whereSale($eSale)
			->whereIngredientOf(NULL)
			->wherePrepared(FALSE)
			->count();

	}

	public static function getPreparing(\structure\Structure $eStructure, \selling\Sale $eSaleSelected): ?array {

		$ids = $eStructure->getView('viewSellingPreparing');

		// La vente n'est pas concernée par une préparation de commande
		if(
			 $ids === NULL or
			 in_array($eSaleSelected['id'], $ids) === FALSE
		) {
			return NULL;
		}

		$cSale = self::getSales($ids, $eSaleSelected);

		$eSaleBefore = new \selling\Sale();
		$position = 0;

		foreach($cSale as $eSale) {

			$position++;

			if($eSale->is($eSaleSelected)) {

				$cSale->next();
				$eSaleAfter = $cSale->current() ?? new \selling\Sale();

				return [
					'count' => $cSale->count(),
					'position' => $position,
					'before' => $eSaleBefore,
					'after' => $eSaleAfter
				];

			}

			$eSaleBefore = $eSale;

		}

		return NULL;

	}

	public static function getSales(array $ids, Sale $eSaleSelected): \Collection {

		return Sale::model()
			->join(Customer::model(), 'm1.customer = m2.id')
			->select($select ?? Sale::getSelection())
			->where('m1.id', 'IN', $ids)
			->or(
				fn() => $this->where('m1.id', $eSaleSelected),
				fn() => $this->wherePreparationStatus(Sale::CONFIRMED)
			)
			->sort(new \Sql('FIELD(m1.id, '.implode(', ', $ids).')'))
			->getCollection(NULL, NULL, 'id');

	}

}
?>
