<?php
namespace amap;

/**
 * Ce que l'aperçu de « Poser les dates » refuse : une période commencée, comme l'envoi, au lieu de
 * compter des dates que l'envoi ne créera pas.
 *
 * Décor : celui de `DistributionFixtureTest`. L'heure est figée au 1er septembre 2026.
 *
 * Lancement : dev/test package=amap file=DistributionCalendarStarted
 */
class DistributionCalendarStartedTest extends DistributionFixtureTest {

	const CLOCK = '2026-09-01 10:00:00';

	public function testThePreviewRefusesAStartedPeriod(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setClock(self::CLOCK);
		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure);

		$eShop = $this->shop($eStructure);
		$this->solePoint($eStructure);
		$this->catalog($eStructure, $eShop);

		$preview = fn(string $periodStart) => $this->executePage('amap/distribution:getCollectionCalendar', ['amap' => $eStructure['id'], 'periodStart' => $periodStart, 'periodEnd' => '2027-03-25'], 'GET');

		$this->assertEquals([\ViewAction::class, NULL], $preview('2026-10-01'), 'témoin : l\'aperçu d\'une période à venir est refusé');
		$this->assertEquals([\FailAction::class, 'Date::periodStart.expired'], $preview('2026-08-01'), 'l\'aperçu compte les dates d\'une période commencée, que l\'envoi refuse');

		// L'envoi refuse la même période par la même étape.
		$fw = new \FailWatch();

		\shop\DateLib::prepareCollection($eShop, DistributionLib::prepareCollection(ConfigurationLib::readByStructure($eStructure), $eShop, DistributionLib::getCollectionPoints($eStructure), ['periodStart' => '2026-08-01', 'periodEnd' => '2027-03-25', 'dates' => ['2026-10-01']]), 'amap');

		$this->assertEquals(['Date::periodStart.expired'], array_column($fw->get(), 1), 'témoin : l\'envoi accepte une période commencée');

	}

}
?>
