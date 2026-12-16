<?php
namespace shop;

/**
 * Le compteur de ventes d'une date, `Date.sales`, porte les mêmes clés avec ou sans vente.
 *
 * Cinq lectures le posent : `DateLib::applySales()`, `getUpcomingByShop()`, `getPastByMonths()`,
 * `getRecentByShop()` et `getMostRelevantByShops()`.
 * Sans vente, elles écrivaient à la main un tableau de repli qui ne portait pas les montants de
 * `countSales()` (`amountIncludingVat`, `amountValidIncludingVat`, `amountValidExcludingVat`) mais
 * une clé `amount` que personne ne lisait : chaque lecteur d'un montant devait garder sa lecture.
 *
 * « Les mêmes clés » vaut pour les sept clés de `countSales()`, et pour leur type : les montants sont
 * des flottants des deux côtés. La délégation de `getUpcomingByShop()`, `getPastByMonths()`, `getRecentByShop()` et `getMostRelevantByShops()` ajoute
 * en plus la clé de regroupement `shopDate` quand il y a des ventes, que le repli ne porte pas et que
 * personne ne lit.
 *
 * Isolation : une transaction par méthode, annulée en tearDown().
 *
 * Lancement : dev/test package=shop file=DateSales
 */
class DateSalesTest extends ShopPageFixtureTest {

	/** Les clés que `countSales()` rend sur une date qui a des ventes : la référence, une date du décor et sa vente. */
	private function getKeysWithSales(): array {

		$eShop = $this->createShop();
		$eDateSold = $this->createDate($eShop, 3);
		$this->createSale($eShop, $eDateSold);

		$eDate = DateLib::getById($eDateSold['id']);
		DateLib::applySales($eDate);

		$this->assertTrue($eDate['sales']['count'] > 0, 'la date de référence n\'a pas de vente : le cas ne prouve rien');

		foreach(['amountIncludingVat', 'amountValidIncludingVat', 'amountValidExcludingVat'] as $key) {
			$this->assertTrue(is_float($eDate['sales'][$key]), $key.' n\'est pas un flottant sur une date qui a des ventes : '.var_export($eDate['sales'][$key], TRUE));
		}

		$keys = array_keys($eDate['sales']);
		sort($keys);

		return $keys;

	}

	private function createDateWithoutSales(int $days = 3): Date {
		return $this->createDate($this->createShop(), $days);
	}

	private function assertEmptySales(array $keysExpected, array $sales, string $reader): void {

		$keys = array_keys($sales);
		sort($keys);

		$this->assertEquals($keysExpected, $keys, $reader.' : une date sans vente ne porte pas les clés de countSales()');

		foreach(['amountIncludingVat', 'amountValidIncludingVat', 'amountValidExcludingVat'] as $key) {
			$this->assertTrue($sales[$key] === 0.0, $reader.' : '.$key.' ne vaut pas 0.0 : '.var_export($sales[$key], TRUE));
		}

	}

	public function testEmptySalesCarryTheKeysOfCountSales(): void {

		$keysExpected = $this->getKeysWithSales();

		$this->assertTrue(in_array('amountValidIncludingVat', $keysExpected), 'countSales() ne rend plus les montants : le test est à revoir');
		$this->assertFalse(in_array('amount', $keysExpected));

		$eDate = $this->createDateWithoutSales();

		$eDateApplied = DateLib::getById($eDate['id']);
		DateLib::applySales($eDateApplied);
		$this->assertEmptySales($keysExpected, $eDateApplied['sales'], 'applySales()');

		$cDate = DateLib::getUpcomingByShop($eDate['shop']);
		if($cDate->offsetExists($eDate['id']) === FALSE) {
			$this->assertFail('getUpcomingByShop() ne rend pas la date à venir du décor');
			return;
		}
		$this->assertEmptySales($keysExpected, $cDate[$eDate['id']]['sales'], 'getUpcomingByShop()');

		$eDatePast = $this->createDateWithoutSales(-3);

		$month = substr($eDatePast['deliveryDate'], 0, 7);
		$ccDate = DateLib::getPastByMonths($eDatePast['shop'], [$month]);
		if($ccDate->offsetExists($month) === FALSE or $ccDate[$month]->offsetExists($eDatePast['id']) === FALSE) {
			$this->assertFail('getPastByMonths() ne rend pas la date passée du décor');
			return;
		}
		$this->assertEmptySales($keysExpected, $ccDate[$month][$eDatePast['id']]['sales'], 'getPastByMonths()');

		$eDatePastLast = DateLib::getRecentByShop($eDatePast['shop'], 1)[1]->first();
		$this->assertEquals($eDatePast['id'], $eDatePastLast['id'], 'getRecentByShop() ne rend pas la date passée du décor');
		$this->assertEmptySales($keysExpected, $eDatePastLast['sales'], 'getRecentByShop()');

		$cDate = DateLib::getMostRelevantByShop($eDate['shop'], withSales: TRUE);
		$this->assertEmptySales($keysExpected, $cDate->first()['sales'], 'getMostRelevantByShops()');

	}

	/**
	 * Une vente vidée de ses articles reste valide avec un prix nul (`SaleLib::recalculate()`) : une date dont c'est la
	 * seule vente valide compte une vente pour un montant de 0.0, et non NULL, que `Date::getAmountValid()` ne peut
	 * pas rendre (boutique 1953, 15/10).
	 */
	public function testEmptiedSaleCountsForZero(): void {

		$eDate = $this->createDateWithoutSales();

		$eCustomer = new \selling\Customer([
			'structure' => $this->eStructure,
			'type' => \selling\Customer::PRIVATE,
			'destination' => \selling\Customer::INDIVIDUAL,
			'firstName' => 'Client',
			'lastName' => 'Vidé '.uniqid(),
			'invoiceCountry' => new \user\Country(['id' => 75]),
			'deliveryCountry' => new \user\Country(['id' => 75])
		]);

		\selling\CustomerLib::create($eCustomer);

		$eSale = new \selling\Sale([
			'structure' => \structure\StructureLib::getById($this->eStructure['id']),
			'profile' => \selling\Sale::SALE,
			'customer' => $eCustomer,
			'type' => \selling\Customer::PRIVATE,
			'taxes' => \selling\Sale::INCLUDING,
			'hasVat' => TRUE,
			'vatApplication' => \selling\Sale::NORMAL,
			'preparationStatus' => \selling\Sale::CONFIRMED,
			'deliveredAt' => $eDate['deliveryDate'],
			'shop' => $eDate['shop'],
			'shopDate' => $eDate,
			'shopShared' => FALSE
		]);

		\selling\SaleLib::create($eSale);
		\selling\SaleLib::recalculate($eSale);

		$this->assertEquals(NULL, \selling\Sale::model()->select('priceIncludingVat')->whereId($eSale['id'])->getValue('priceIncludingVat'), 'la vente sans article n\'a pas un prix nul : le cas ne prouve rien');

		$eDateApplied = DateLib::getById($eDate['id']);
		DateLib::applySalesFigures($eDateApplied, new \structure\Structure(), [Date::SALES_ALL]);

		$this->assertEquals(1, $eDateApplied['salesAll']['countValid'], 'la vente vidée compte parmi les ventes valides');

		foreach(['amountIncludingVat', 'amountValidIncludingVat', 'amountValidExcludingVat'] as $key) {
			$this->assertTrue($eDateApplied['salesAll'][$key] === 0.0, $key.' ne vaut pas 0.0 : '.var_export($eDateApplied['salesAll'][$key], TRUE));
		}

		$this->assertEquals(0.0, $eDateApplied->getAmountValid(TRUE, 'salesAll'));

	}

}
?>
