<?php
namespace selling;

/**
 * Les articles d'une vente de caisse se remplacent sans verrouiller l'intervalle de l'index `sale` de `sellingItem`
 * (`ItemLib::updateSaleCollection()`).
 *
 * Un effacement filtré sur `sale` pose un verrou d'intervalle sur l'index après les lignes de la vente. Les ventes
 * sans ligne qui se rangent dans le même intervalle le partagent, toutes structures confondues. Deux caisses qui
 * saisissent chacune le premier article d'une vente neuve prenaient donc le même intervalle, puis voulaient chacune
 * y insérer, et l'une des deux levait « Deadlock found » sur /selling/market:doUpdateSale. Le verrou de la vente
 * ne les sépare pas, puisque ce sont deux ventes.
 *
 * Un deadlock demande deux connexions, et les verrous de la transaction du test ne départagent rien : le décor y
 * tient déjà l'intervalle de fin de l'index, dont l'insertion hérite avec ou sans correctif. Le test lit donc la
 * trace des requêtes (`\Database::setDebug()`) : aucun effacement de `sellingItem` ne se filtre sur `sale`.
 *
 * Lancement : dev/test package=selling file=MarketSaleItemGap
 */
class MarketSaleItemGapTest extends MarketDeviceFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	public function testItemsOfASaleAreNotDeletedBySale(): void {

		$eSaleMarket = $this->createMarket();

		$open = $this->callApi('PATCH', 'market/{id}/open', get: ['id' => $eSaleMarket['id']]);
		$this->assertEquals(200, $open['status'], json_encode($open['body']));

		$fw = new \FailWatch();

		$eSale = MarketLib::createFromMarket(SaleLib::getById($eSaleMarket['id']));
		$this->assertTrue($fw->ok(), 'vente du décor refusée : '.json_encode($fw->get()));

		$this->assertEquals(0, Item::model()->whereSale($eSale)->count(), 'la vente neuve n\'a aucune ligne');

		$itemMarket = Item::model()
			->select(['id'])
			->whereSale($eSaleMarket)
			->get()['id'];

		$eSale = SaleLib::getById($eSale['id']);

		// Ce que la caisse poste pour un article, forme de la trace de production : le premier geste écrit la première
		// ligne de la vente, le second la remplace
		$input = [
			'type' => [$itemMarket => 'parent'],
			'locked' => [$itemMarket => Item::PRICE],
			'number' => [$itemMarket => 0.15],
			'unitPrice' => [$itemMarket => 13.0],
			'unitPriceDiscount' => [$itemMarket => ''],
			'price' => [$itemMarket => ''],
			'packaging' => [$itemMarket => ''],
		];

		ob_start();
		\Database::setDebug(TRUE);

		try {
			MarketLib::updateSaleItems($eSale, $input);
			MarketLib::updateSaleItems(SaleLib::getById($eSale['id']), $input);
		} finally {
			\Database::setDebug(FALSE);
			$trace = ob_get_clean();
		}

		$this->assertTrue($fw->ok(), (string)$fw);
		$this->assertEquals(1, Item::model()->whereSale($eSale)->count(), 'la ligne remplacée cède la place');

		$table = '`'.Item::model()->getTable().'`';

		$deletes = array_values(array_filter(
			explode("\n", $trace),
			fn(string $line) => preg_match('/DELETE\s+FROM\s+(`[^`]+`\.)?'.preg_quote($table, '/').'/i', $line)
		));

		$this->assertTrue($deletes !== [], 'le remplacement efface la ligne précédente : '.$trace);

		foreach($deletes as $delete) {
			$this->assertEquals(0, preg_match('/[\s.(`]sale`?\s*(=|IN)/i', $delete), 'un effacement filtré sur sale verrouille l\'intervalle qui suit la vente : '.$delete);
		}

	}

}
?>
