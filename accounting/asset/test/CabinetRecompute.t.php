<?php
namespace asset;

/**
 * `CabinetLib::recompute()` refait le plan d'une ligne du tableau d'un cabinet depuis l'origine, sans reprise, pour
 * comparer sa dotation à celle imprimée. Sur une structure reprise depuis ses FEC, les exercices repris sont clos :
 * une ligne mise en service dans l'un d'eux se refait quand même, la création seule exigeant la reprise
 * (`Asset::startDate.closed`), et l'import de la même ligne sans reprise reste refusé.
 *
 * Sur F5, exercice 2025 clos, 2026 ouvert. 1 200 sur 60 mois en service le 01/03/2025 : 1 200 / 5 × 300 / 360 = 200
 * au 01/01/2026, puis 240 dotés en 2026.
 *
 * Lancement : dev/test package=asset file=CabinetRecompute
 */
class CabinetRecomputeTest extends AssetFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	public function testLineStartedInClosedYearIsRecomputed(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');
		$eFinancialYearClosed = $this->findFinancialYearByYear('2025');

		if($this->assertDecorPresent(
			$eFinancialYear->notEmpty() and $eFinancialYear['accountingMode'] === \financialYear\FinancialYear::ACCOUNTING and
			$eFinancialYearClosed->notEmpty() and $eFinancialYearClosed['status'] === \financialYear\FinancialYear::CLOSE,
			'l\'exercice 2025 clos et 2026 en comptabilité complète sur la structure '.static::STRUCTURE
		) === FALSE) {
			return;
		}

		\structure\Structure::getConnected()['eFinancialYear'] = $eFinancialYear;

		$cAccountPlan = \account\AccountLib::deferred($this->eStructure, $eFinancialYear);

		$line = [
			'account' => '21540000',
			'accountLabel' => '21540000',
			'description' => 'Tracteur',
			'value' => 1200.0,
			'date' => '2025-03-01',
			'startDate' => '2025-03-01',
			'economicMode' => 'linear',
			'fiscalMode' => 'linear',
			'duration' => 60,
		];

		$this->assertEquals(
			['status' => CabinetLib::RECOMPUTED, 'amortization' => 240.0, 'start' => 200.0],
			CabinetLib::recompute($line, $cAccountPlan, $eFinancialYear['startDate'], $eFinancialYear['endDate']),
			'la ligne mise en service dans l\'exercice clos se refait depuis l\'origine'
		);

		[$eAsset, $fails] = CabinetLib::buildAsset($line, $cAccountPlan);

		$this->assertEquals([NULL, ['asset\\Asset::startDate.closed']], [$eAsset, $fails], 'témoin, son import sans reprise reste refusé');

	}

}
?>
