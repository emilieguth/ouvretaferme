<?php
namespace payment;

/**
 * Le contrôle de cohérence entre le total d'un marché et la somme de ses ventes livrées.
 *
 * Signalé en production le 19/09 (« Incohérence de prix à l'agrégation d'un MARKET », marchés 392809
 * et 389275) : la page des ventes d'un marché ouvert lit le marché au début de la requête, puis ses
 * ventes un peu plus tard. Un encaissement fait entre les deux par un autre caissier sépare les deux
 * lectures, et le contrôle levait sur des données justes.
 *
 * Ce qui s'y prouve :
 * 1. `calculateAggregation()`, qui sert à l'affichage, ne lève plus sur un total lu en retard ;
 * 2. `updateAggregation()`, qui écrit à la clôture, lit le total et les ventes dans la même
 *    transaction et lève toujours sur une incohérence réelle en base ;
 * 3. et ne lève pas sur un marché cohérent.
 *
 * Décor : un marché clos de la copie de production, dont le total est faussé dans une transaction
 * annulée à la fin de chaque méthode. L'alerte d'intégrité s'imprime en CLI (`ErrorPhpLib::handleIntegrity()`),
 * c'est cette sortie qui est lue.
 *
 * Lancement : dev/test package=payment file=MarketAggregation
 */
class MarketAggregationTest extends \Test {

	const MESSAGE = "Incohérence de prix à l'agrégation d'un MARKET";

	public function setUp(): void {
		\selling\Sale::model()->beginTransaction();
	}

	public function tearDown(): void {

		if(\selling\Sale::model()->pdo()->inTransaction()) {
			\selling\Sale::model()->rollBack();
		}

	}

	private function capture(\Closure $callback): string {

		ob_start();

		try {
			$callback();
		} finally {
			$output = ob_get_clean();
		}

		return $output;

	}

	/**
	 * Un marché clos dont le total tombe juste sur ses ventes livrées, pris dans une structure dont la
	 * base existe en dev : la clôture recalcule les règlements groupés, qui y signent la vente.
	 */
	private function getMarket(): \selling\Sale {

		$structures = array_map(
			fn($database) => (int)substr($database, strlen('dev_structure_')),
			\selling\Sale::model()->pdo()->query('SHOW DATABASES LIKE "dev_structure_%"')->fetchAll(\PDO::FETCH_COLUMN)
		);

		$cSale = \selling\Sale::model()
			->select(\selling\Sale::getSelection())
			->whereProfile(\selling\Sale::MARKET)
			->whereClosed(TRUE)
			->whereStructure('IN', $structures)
			->where('priceIncludingVat > 0')
			->sort(['id' => SORT_DESC])
			->getCollection(0, 50);

		foreach($cSale as $eSale) {

			$sum = \selling\Sale::model()
				->select(['sum' => new \Sql('ROUND(SUM(priceIncludingVat), 2)', 'float')])
				->whereMarketParent($eSale)
				->wherePreparationStatus(\selling\Sale::DELIVERED)
				->get()['sum'];

			if($sum === round($eSale['priceIncludingVat'], 2)) {
				return $eSale;
			}

		}

		return new \selling\Sale();

	}

	public function testStaleTotalOnDisplayRaisesNothing(): void {

		$eSaleMarket = new \selling\Sale([
			'id' => 1,
			'priceIncludingVat' => 78.63,
			'deliveredAt' => \Clock::date(),
		]);

		$ccSale = new \Collection([
			\selling\Sale::DELIVERED => new \Collection([
				2 => new \selling\Sale([
					'id' => 2,
					'priceIncludingVat' => 78.3,
					'priceExcludingVat' => 74.22,
					'cPayment' => new \Collection(),
					'vatByRate' => [],
				]),
			]),
		]);
		$ccSale->setDepth(2);

		$aggregate = [];

		// Une fonction fléchée capture par valeur : le tableau rempli par référence ne reviendrait pas.
		$output = $this->capture(function() use($eSaleMarket, $ccSale, &$aggregate) {
			PaymentMarketLib::calculateAggregation($eSaleMarket, $ccSale, $aggregate);
		});

		$this->assertEquals(78.3, $aggregate['priceIncludingVat']);
		$this->assertTrue(str_contains($output, self::MESSAGE) === FALSE, 'un total lu avant un encaissement concurrent lève encore à l\'affichage');

	}

	public function testCloseRaisesOnRealInconsistency(): void {

		$eSaleMarket = $this->getMarket();

		$this->assertTrue($eSaleMarket->notEmpty(), 'aucun marché clos cohérent en base pour porter le cas');

		if($eSaleMarket->empty()) {
			return;
		}

		\selling\Sale::model()->update($eSaleMarket, [
			'priceIncludingVat' => new \Sql('priceIncludingVat + 1')
		]);

		$output = $this->capture(fn() => PaymentMarketLib::updateAggregation($eSaleMarket));

		$this->assertTrue(str_contains($output, self::MESSAGE), 'un total faussé en base n\'est plus signalé à la clôture (marché '.$eSaleMarket['id'].')');

	}

	public function testCloseOnConsistentMarketRaisesNothing(): void {

		$eSaleMarket = $this->getMarket();

		if($eSaleMarket->empty()) {
			return;
		}

		// Le total en mémoire est volontairement faux : seul celui de la base doit compter.
		$eSaleMarket['priceIncludingVat'] += 1;

		$output = $this->capture(fn() => PaymentMarketLib::updateAggregation($eSaleMarket));

		$this->assertTrue(str_contains($output, self::MESSAGE) === FALSE, 'un marché cohérent en base est signalé (marché '.$eSaleMarket['id'].')');

	}

}
?>
