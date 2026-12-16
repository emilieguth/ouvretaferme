<?php
namespace asset;

/**
 * Les refus de l'écriture de vente qui tombent après une première écriture : `disposeFromInput()` et
 * `sell()` annulent alors par `rollBack()`, qui remet la pile du serveur à 0 quel que soit l'étage
 * (`framework/core/Module.php:2044`). La transaction du test et son décor sont défaits avec lui :
 * chaque cas lève en dernier, et ne lit plus ensuite que ce qui aurait dû ne pas survivre. D'où
 * `CLOSED_BY_TEST`, et la classe à part (précédent : `commercialisation/external/test/ImportRollBack.t.php`).
 *
 * Lancement : dev/test package=asset file=SaleRollBack
 */
class SaleRollBackTest extends SaleFixtureTest {

	const CLOSED_BY_TEST = TRUE;

	private const FAIL_MISSING = 'asset\\Asset::vatRate.missing';

	/** L'affectation de subvention, écrite avant la sortie, est la seule écriture qui précède le refus. */
	public function testUnknownDeductionRefusesAnEmptyRateAndKeepsNoAllocation(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAssetGrant = new Asset([
			'accountNumber' => '131',
			'accountLabel' => \account\AccountLabelLib::pad('131'),
			'value' => 10000.0,
			'residualValue' => 0.0,
			'description' => 'Subvention du tracteur',
			'economicMode' => Asset::LINEAR,
			'economicDuration' => 60,
			'fiscalMode' => Asset::LINEAR,
			'fiscalDuration' => 60,
			'isExcess' => FALSE,
			'excessAmortization' => 0.0,
			'excessRecovery' => 0.0,
			'economicAmortization' => 0.0,
			'isGrant' => TRUE,
			'acquisitionVat' => FALSE,
			'acquisitionDate' => $this->eFinancialYear()['startDate'],
			'startDate' => $this->eFinancialYear()['startDate'],
			'status' => Asset::ONGOING,
			'createdBy' => $this->getUser(),
		]);

		// Sans build() : le formulaire de création ne saisit pas de subvention, le test la pose entière.
		AssetLib::create($eAssetGrant);

		$eAsset = $this->createAsset(acquisitionVat: NULL);

		$this->assertEquals(self::FAIL_MISSING, $this->getRefusal(fn() => AssetLib::disposeFromInput($eAsset, $this->input([
			'vatRate' => '',
			'grant' => (string)$eAssetGrant['id'],
			'grantAmount' => '500',
		]), sale: TRUE)), 'TVA de l\'achat inconnue : le taux vide est refusé');

		$this->assertEquals(0, Allocation::model()->whereAsset($eAsset)->count(), 'aucune affectation ne survit au refus');
		$this->assertTrue(AssetLib::getDisposalProducts($eAsset)->empty(), 'ni écriture de vente');

	}

	public function testSaleFromTheRecordRefusesAnEmptyRate(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset(acquisitionVat: NULL);

		AssetLib::disposeFromInput($eAsset, $this->input(), sale: FALSE);

		$this->assertEquals(self::FAIL_MISSING, $this->getRefusal(fn() => AssetLib::sell(AssetLib::getById($eAsset['id']), ['vatRate' => ''])), 'depuis la fiche aussi, le taux vide est refusé');
		$this->assertTrue(AssetLib::getDisposalProducts($eAsset)->empty(), 'rien n\'est écrit');

	}

	/**
	 * Un incorporel dont la TVA d'achat n'a pas été déduite ne reçoit plus 0 d'office : sa cession est
	 * une prestation de services, taxable dès que le cédant est assujetti (articles L211-33 et L211-47 du CIBS), et le taux
	 * vide est refusé comme pour toute vente d'une structure assujettie (décision du 08/10).
	 */
	public function testIntangibleNotDeductedRefusesAnEmptyRate(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset(acquisitionVat: FALSE, input: [
			'accountNumber' => '205',
			'accountLabel' => '20500000',
			'description' => 'Licence vendue',
		]);

		AssetLib::disposeFromInput($eAsset, $this->input(), sale: FALSE);

		$this->assertEquals(self::FAIL_MISSING, $this->getRefusal(fn() => AssetLib::sell(AssetLib::getById($eAsset['id']), ['vatRate' => ''])), 'incorporel sans TVA déduite : le taux vide est refusé');
		$this->assertTrue(AssetLib::getDisposalProducts($eAsset)->empty(), 'rien n\'est écrit');

	}

	/** Le seul refus de `sell()` qui tombe après l'écriture du taux : celui de `writeSale()`. */
	public function testSaleFromTheRecordRefusedByWriteSaleKeepsNoRate(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eFinancialYearClosed = $this->findFinancialYearByYear('2025');

		if($this->assertDecorPresent($eFinancialYearClosed->notEmpty() and $eFinancialYearClosed->isClosed(), 'l\'exercice 2025 clos sur la structure '.static::STRUCTURE) === FALSE) {
			return;
		}

		$eAsset = $this->createAsset();

		AssetLib::disposeFromInput($eAsset, $this->input(), sale: FALSE);

		// Une cession sur un exercice déjà clos ne se saisit plus par le panneau, dont la date est bornée
		// à l'exercice ouvert : la date se pose donc en base, sur une fiche déjà sortie.
		Asset::model()->update($eAsset, ['endedDate' => '2025-06-30']);

		$this->assertEquals(\NotExpectedAction::class, $this->getRefusal(fn() => AssetLib::sell(AssetLib::getById($eAsset['id']), ['vatRate' => (string)self::VAT_RATE])), 'exercice clos : writeSale() refuse après l\'écriture du taux');
		$this->assertEquals(0, Asset::model()->whereId($eAsset['id'])->whereVatRate('!=', NULL)->count(), 'le taux ne survit pas au refus');

	}

}
?>
