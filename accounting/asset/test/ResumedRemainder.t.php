<?php
namespace asset;

/**
 * Le contrôle des cumuls repris, étendu aux plans encore en cours.
 *
 * Il ne portait que sur les plans achevés à la date de reprise, où le reliquat ne s'amortira jamais.
 * C'était le cas le plus grave, pas le plus fréquent : sur la structure qui a motivé l'extension,
 * deux fiches sur cent trois avaient un plan achevé — les cent une autres portaient un cumul faux
 * d'un exercice entier sans que rien ne le signale.
 *
 * Lancement : dev/test package=asset file=ResumedRemainder
 */
class ResumedRemainderTest extends \account\AccountingTest {

	private function eFinancialYear(): \financialYear\FinancialYear {

		return \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();

	}

	/**
	 * Une fiche de 6 000 € sur 60 mois, mise en service deux ans avant la reprise : son plan a donc
	 * produit 2 400 € à cette date, et il lui reste trois ans à courir.
	 */
	private function createResumed(float $amortization, int $duration = 60): Asset {

		$eFinancialYear = $this->eFinancialYear();
		$resumeDate = $eFinancialYear['startDate'];
		$startDate = date('Y-m-d', strtotime($resumeDate.' - 2 YEAR'));

		$e = new Asset([
			'accountNumber' => '215',
			'accountLabel' => '21540000',
			'value' => 6000.0,
			'residualValue' => 0.0,
			'description' => 'TEST reprise '.uniqid(),
			'economicMode' => Asset::LINEAR,
			'economicDuration' => $duration,
			'economicDurationScale' => 'month',
			'fiscalMode' => Asset::LINEAR,
			'fiscalDuration' => $duration,
			'fiscalDurationScale' => 'month',
			'isExcess' => FALSE,
			'excessAmortization' => 0.0,
			'excessRecovery' => 0.0,
			'economicAmortization' => $amortization,
			'isGrant' => FALSE,
			'acquisitionVat' => TRUE,
			'acquisitionDate' => $startDate,
			'startDate' => $startDate,
			'endDate' => date('Y-m-d', strtotime($startDate.' + '.$duration.' month - 1 day')),
			'resumeDate' => $resumeDate,
			'status' => Asset::ONGOING,
			'createdBy' => \user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get(),
		]);

		Asset::model()->insert($e);

		return $e;

	}

	private function isReported(Asset $eAsset): bool {

		return AssetLib::getResumedWithRemainder()->find(fn($e) => $e->is($eAsset))->notEmpty();

	}

	/** Le cas réel : un cumul en retard d'un exercice, sur un plan qui court encore. */
	public function testRunningPlanWithTooLowAmortizationIsReported(): void {

		$eAsset = $this->createResumed(1200.00);

		$this->assertEquals(TRUE, $this->isReported($eAsset), 'un cumul trop faible est signalé même si le plan court');

	}

	/** L'écart se lit dans les deux sens : un cumul trop fort ampute les dotations restantes. */
	public function testRunningPlanWithTooHighAmortizationIsReported(): void {

		$eAsset = $this->createResumed(3600.00);

		$this->assertEquals(TRUE, $this->isReported($eAsset), 'un cumul trop fort est signalé aussi');

	}

	/** Le témoin : un cumul conforme au plan ne remonte pas. */
	public function testRunningPlanOnPlanIsSilent(): void {

		$eAsset = $this->createResumed(2400.00);

		$this->assertEquals(FALSE, $this->isReported($eAsset), 'un cumul conforme ne remonte pas');

	}

	/** La tolérance de 2 % absorbe une méthode antérieure un peu différente. */
	public function testSmallGapIsTolerated(): void {

		$eAsset = $this->createResumed(2440.00);

		$this->assertEquals(FALSE, $this->isReported($eAsset), 'quarante euros sur deux mille quatre cents restent dans la tolérance');

	}

	/** Le montant attendu voyage sur la fiche, pour que l'écran l'affiche sans le recalculer. */
	public function testExpectedAmountIsCarried(): void {

		$eAsset = $this->createResumed(1200.00);

		$eAssetReported = AssetLib::getResumedWithRemainder()->find(fn($e) => $e->is($eAsset))->first();

		$this->assertEquals(2400.00, round((float)$eAssetReported['expectedAmortization'], 2), 'le montant attendu est porté sur la fiche');
		$this->assertEquals(1200.00, round((float)$eAssetReported['amortizationGap'], 2), 'et l\'écart avec lui');

	}

	/** Un plan achevé avant la reprise reste jugé sur sa base, comme avant l'extension. */
	public function testEndedPlanKeepsItsRule(): void {

		$eAsset = $this->createResumed(4000.00, duration: 12);

		$this->assertEquals(TRUE, $this->isReported($eAsset), 'un plan soldé au cumul incomplet reste signalé');

	}

}
?>
