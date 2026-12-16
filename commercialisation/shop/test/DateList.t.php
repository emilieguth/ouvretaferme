<?php
namespace shop;

/**
 * Ce que la page de la boutique lit de ses livraisons, côté Lib (lot 14 du chantier commercialisation) :
 *
 * 1. `DateLib::getUpcomingByShop()` rend la ligne En continu puis les livraisons à venir par date, closes
 *    et hors ligne comprises, jamais une passée ;
 * 2. les livraisons qui décident du rythme (`cDateDelivery`) ne sont que les datées actives ;
 * 3. les trois dernières datées, pour le menu de copie, ne ramassent jamais la ligne En continu ;
 * 4. `DateLib::getPastMonthsByShop()` compte, par mois passé, ses livraisons et ses ventes validées hors vente
 *    partagée, comme un comptage direct ; `getPastByMonths()` range les lignes des mois demandés ;
 * 5. `DateLib::getByIdAndShop()` ignore une livraison d'une autre boutique ;
 * 6. sur une boutique fermée, « Boutique fermée » remplace les étapes de chaque livraison (planche du lot 14,
 *    précision 1), le titre de la boutique portant la marque Fermée (retour 6 A, prouvé dans `ShopDeckList`).
 *
 * Ce que la page en rend est dans `ShopDeckList`.
 *
 * Le décor est celui de `ShopPageFixture`, monté dans la transaction de chaque méthode.
 *
 * Lancement : dev/test package=shop file=DateList
 */
class DateListTest extends ShopPageFixtureTest {

	public function testUpcoming(): void {

		$eShop = $this->createShop();

		$eDateContinuous = $this->createDate($eShop, NULL);
		$eDateFuture = $this->createDate($eShop, 5);
		$eDateOffline = $this->createDate($eShop, 6, Date::INACTIVE);
		$eDateClosedFuture = $this->createDate($eShop, 7, Date::CLOSED);
		$this->createDate($eShop, -2);

		$this->assertEquals([$eDateContinuous['id'], $eDateFuture['id'], $eDateOffline['id'], $eDateClosedFuture['id']], DateLib::getUpcomingByShop($eShop)->getIds(), 'la ligne En continu d\'abord, puis les datées par date, close et hors ligne comprises, sans la passée');

		$this->assertTrue($this->runShopPage($eShop)['hasDate']);

		// Une boutique aux seules passées a des livraisons
		$eShopPast = $this->createShop();
		$this->createDate($eShopPast, -9, Date::CLOSED);

		$eShopPage = $this->runShopPage($eShopPast);

		$this->assertTrue($eShopPage['cDateUpcoming']->empty());
		$this->assertTrue($eShopPage['hasDate'], 'une boutique aux seules passées n\'a pas de livraison');

	}

	public function testDeliveriesAreActiveDatedOnly(): void {

		$eShop = $this->createShop();

		$this->createDate($eShop, NULL);
		$eDateNext = $this->createDate($eShop, 5);
		$this->createDate($eShop, 6, Date::CLOSED);
		$this->createDate($eShop, 7, Date::INACTIVE);
		$eDateLast = $this->createDate($eShop, 8);

		$eShopPage = $this->runShopPage($eShop);

		$this->assertEquals([$eDateNext['id'], $eDateLast['id']], $eShopPage['cDateDelivery']->getIds(), 'les livraisons du rythme ramassent la ligne En continu, une date close ou une date hors ligne');

	}

	public function testLastDatesSkipContinuous(): void {

		$eShop = $this->createShop();

		$this->createDate($eShop, NULL);
		$eDateFuture = $this->createDate($eShop, 4);
		$eDatePast = $this->createDate($eShop, -3, Date::CLOSED);

		$eShopPage = $this->runShopPage($eShop);

		$this->assertEquals([$eDateFuture['id'], $eDatePast['id']], $eShopPage['cDateLast']->getIds(), 'les dernières datées, de la plus lointaine à la plus ancienne, sans la ligne En continu');
		$this->assertEquals($eDatePast['id'], $eShopPage['eDatePastLast']['id'], 'la dernière livraison passée');

	}

	/**
	 * Les dernières datées se prennent dans les à venir quand elles suffisent, et la dernière passée reste
	 * celle qui précède.
	 */
	public function testLastDatesAllUpcoming(): void {

		$eShop = $this->createShop();

		$eDatePast = $this->createDate($eShop, -3, Date::CLOSED);
		$eDate2 = $this->createDate($eShop, 2);
		$eDate4 = $this->createDate($eShop, 4);
		$eDate6 = $this->createDate($eShop, 6);

		$eShopPage = $this->runShopPage($eShop);

		$this->assertEquals([$eDate6['id'], $eDate4['id'], $eDate2['id']], $eShopPage['cDateLast']->getIds(), 'les trois dernières datées sont les trois à venir');
		$this->assertEquals($eDatePast['id'], $eShopPage['eDatePastLast']['id'], 'la dernière livraison passée');

	}

	/**
	 * La lecture commune borne les passées par la date de la troisième : deux livraisons ce jour-là en
	 * font lire une de trop, que le découpage écarte dans l'ordre de l'identifiant.
	 */
	public function testRecentDatesKeepThreePast(): void {

		$eShop = $this->createShop();

		$eDateContinuous = $this->createDate($eShop, NULL);
		$this->createDate($eShop, -10, Date::CLOSED);
		$eDateTwinFirst = $this->createDate($eShop, -3, Date::CLOSED);
		$eDateTwinSecond = $this->createDate($eShop, -3, Date::CLOSED);
		$eDateYesterday = $this->createDate($eShop, -1, Date::CLOSED);
		$eDateFuture = $this->createDate($eShop, 2);

		[$cDateUpcoming, $cDatePast] = DateLib::getRecentByShop($eShop, 3);

		$this->assertEquals([$eDateContinuous['id'], $eDateFuture['id']], $cDateUpcoming->getIds(), 'les à venir, la ligne En continu d\'abord');
		$this->assertEquals([$eDateYesterday['id'], $eDateTwinSecond['id'], $eDateTwinFirst['id']], $cDatePast->getIds(), 'les trois dernières passées, la plus récente d\'abord');

	}

	public function testStatusOfClosedShopReplacesSteps(): void {

		$eShop = $this->createShop();

		$this->createDate($eShop, NULL);
		$this->createDate($eShop, 5);
		$this->createDate($eShop, 6, Date::INACTIVE);

		$eShopPage = $this->runShopPage($eShop);
		$uiDate = new DateUi();

		foreach($eShopPage['cDateUpcoming'] as $eDate) {
			$this->assertEquals($uiDate->getDateStatus($eDate), $uiDate->getStatus($eShopPage, $eDate), 'getStatus() et getDateStatus() diffèrent sur une boutique ouverte');
			$this->assertEquals($uiDate->getDateStatus($eDate, FALSE), $uiDate->getStatus($eShopPage, $eDate, FALSE));
		}

		$eShopPage['status'] = Shop::CLOSED;

		$this->assertTrue($uiDate->getDateStatus($eShopPage['cDateUpcoming']->first()) !== $uiDate->getStatus($eShopPage, $eShopPage['cDateUpcoming']->first()), 'getStatus() ne remplace pas les étapes sur une boutique fermée');

	}

	public function testPastMonths(): void {

		$eShop = $this->createShop();
		$this->createDate($eShop, 4);

		$cDate = new \Collection();

		foreach(['first day of -2 month', 'first day of -2 month', 'first day of -4 month'] as $position => $shift) {

			$deliveryDate = date('Y-m-d', strtotime(date('Y-m-01', strtotime($shift)).' +'.$position.' day'));
			$eDate = $this->createDate($eShop, (int)round((strtotime($deliveryDate) - strtotime(\Clock::date())) / 86400), Date::CLOSED);
			$cDate[$eDate['id']] = $eDate;

			foreach([\selling\Sale::DELIVERED, \selling\Sale::CONFIRMED, \selling\Sale::DRAFT, \selling\Sale::CANCELED] as $status) {
				$this->createSale($eShop, $eDate, $status);
			}

		}

		$eSaleShared = $this->createSale($eShop, $cDate->first(), \selling\Sale::DELIVERED);
		\selling\Sale::model()->update($eSaleShared, ['profile' => \selling\Sale::SHARED]);

		$hasVat = $this->eStructure->conf()['hasVat'];
		$months = DateLib::getPastMonthsByShop($eShop, $hasVat);

		$expected = [];

		foreach($cDate as $eDate) {

			$month = substr($eDate['deliveryDate'], 0, 7);

			$cSale = \selling\Sale::model()
				->select(['priceIncludingVat', 'priceExcludingVat'])
				->whereShopDate($eDate)
				->whereProfile(\selling\Sale::SALE)
				->wherePreparationStatus('IN', [\selling\Sale::CONFIRMED, \selling\Sale::PREPARED, \selling\Sale::DELIVERED])
				->getCollection();

			$expected[$month] ??= ['dates' => 0, 'type' => Date::PRIVATE, 'countValid' => 0, 'amountValid' => 0.0];
			$expected[$month]['dates']++;
			$expected[$month]['countValid'] += $cSale->count();
			$expected[$month]['amountValid'] += array_sum($cSale->getColumn($hasVat ? 'priceIncludingVat' : 'priceExcludingVat'));

		}

		krsort($expected);

		$this->assertEquals($expected, $months, 'les totaux des mois ne sont pas ceux d\'un comptage direct');

		$ccDate = DateLib::getPastByMonths($eShop, array_keys($expected));

		$this->assertEquals(array_keys($expected), array_keys($ccDate->getArrayCopy()), 'les lignes des mois demandés ne sont pas rangées par mois, du plus récent au plus ancien');
		$this->assertTrue(DateLib::getPastByMonths($eShop, [])->empty(), 'aucun mois demandé rend des lignes');

		$monthOld = array_key_last($expected);

		$this->assertEquals([$monthOld], array_keys(DateLib::getPastByMonths($eShop, [$monthOld])->getArrayCopy()), 'un mois demandé rend les lignes d\'un autre');

	}

	public function testByIdAndShop(): void {

		$eShop = $this->createShop();
		$eDate = $this->createDate($eShop, 5);
		$eDateOther = $this->createDate($this->createShop(), 5);

		$this->assertEquals($eDate['id'], DateLib::getByIdAndShop($eDate['id'], $eShop)['id']);
		$this->assertTrue(DateLib::getByIdAndShop($eDateOther['id'], $eShop)->empty(), 'la livraison d\'une autre boutique est lue');
		$this->assertTrue(DateLib::getByIdAndShop(0, $eShop)->empty());

	}

	public function testContinuousOnly(): void {

		$eShop = $this->createShop();
		$eDate = $this->createDate($eShop, NULL);

		$eShopPage = $this->runShopPage($eShop);
		$h = new ShopManageUi()->getDates($this->eStructure, $eShopPage);

		$this->assertTrue(str_contains($h, '<div id="date-'.$eDate['id'].'"'), 'une boutique En continu seule ne montre pas sa seule ligne');
		$this->assertFalse(str_contains($h, 'id="dates-'), 'une boutique En continu seule montre un groupe');

	}

}
?>
