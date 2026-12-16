<?php
namespace asset;

/**
 * Ce qu'une cession partielle laisse voir des exercices antérieurs.
 *
 * La cession partielle réduisait la fiche d'origine à ce qui était sorti et proratisait ses
 * amortissements enregistrés : le registre d'un exercice clos montrait alors un bien qui n'y avait
 * jamais existé. Mesuré sur la structure 7 avant correction, un bien de 31 935,42 € cédé pour
 * 4 000 € en 2026 creusait un écart de 27 935,32 € sur le registre 2025.
 *
 * La valeur d'acquisition ne bouge plus ; ce qui sort vit dans disposedValue, et c'est la lecture
 * par exercice qui tranche selon la date.
 *
 * Lancement : dev/test package=asset file=PartialDisposalHistory
 */
class PartialDisposalHistoryTest extends \account\AccountingTest {

	private const VALUE = 30000.0;

	public function setUp(): void {
		parent::setUp();
		$_POST = [];
	}

	public function tearDown(): void {
		$_POST = [];
		parent::tearDown();
	}

	private function eFinancialYear(): \financialYear\FinancialYear {

		return \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();

	}

	/**
	 * Une fiche mise en service avant l'ouverture de l'exercice courant.
	 *
	 * C'est le cas qui compte : tant que la mise en service tombe dans l'exercice, le fenêtrage
	 * écarte la part conservée par accident, et le défaut de bornage reste invisible.
	 */
	private function createAsset(): Asset {

		$eFinancialYear = $this->eFinancialYear();
		$startDate = date('Y-m-d', strtotime($eFinancialYear['startDate'].' - 2 year'));

		$e = new Asset([
			'accountNumber' => '215',
			'accountLabel' => '21540000',
			'value' => self::VALUE,
			'residualValue' => 0.0,
			'description' => 'TEST cession partielle '.uniqid(),
			'economicMode' => Asset::LINEAR,
			'economicDuration' => 120,
			'fiscalMode' => Asset::LINEAR,
			'fiscalDuration' => 120,
			'isExcess' => FALSE,
			'excessAmortization' => 0.0,
			'excessRecovery' => 0.0,
			'economicAmortization' => 0.0,
			'isGrant' => FALSE,
			'acquisitionVat' => TRUE,
			'acquisitionDate' => $startDate,
			'startDate' => $startDate,
			'endDate' => date('Y-m-d', strtotime($startDate.' + 120 month - 1 day')),
			'status' => Asset::ONGOING,
			'createdBy' => \user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get(),
		]);

		Asset::model()->insert($e);

		return $e;

	}

	/** Cède une part de la valeur d'acquisition, au milieu de l'exercice courant. */
	private function disposePart(Asset $eAsset, float $disposedValue, float $amountSold): void {

		$eFinancialYear = $this->eFinancialYear();

		AssetLib::disposePartially(AssetLib::getById($eAsset['id']), $disposedValue, [
			'disposalReason' => Asset::SALE,
			'endedDate' => date('Y-m-d', strtotime($eFinancialYear['startDate'].' + 6 month')),
			'amountSold' => $amountSold,
		], simulate: FALSE);

	}

	/** La part conservée que la cession vient de créer. */
	private function eAssetKept(Asset $eAsset): Asset {

		return Asset::model()
			->select(Asset::getSelection())
			->whereSplitFrom($eAsset)
			->get();

	}

	/** Le brut que le registre d'un exercice retient pour une fiche donnée, 0 si elle en est absente. */
	private function registerValue(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear): float {

		$eAssetRead = AssetLib::getAssetsByFinancialYear($eFinancialYear)->findById($eAsset['id']);

		return $eAssetRead->empty() ? 0.0 : (float)$eAssetRead['value'];

	}

	/** La valeur d'acquisition reste celle du bien entier : c'est elle qui vaut pour le passé. */
	public function testOriginalValueSurvivesTheDisposal(): void {

		$eAsset = $this->createAsset();
		$this->disposePart($eAsset, 10000.0, 8000.0);

		$eAssetRelu = AssetLib::getById($eAsset['id']);

		$this->assertEquals(self::VALUE, (float)$eAssetRelu['value'], "la valeur d'acquisition n'est pas réécrite par la cession");
		$this->assertEquals(10000.0, (float)$eAssetRelu['disposedValue'], 'ce qui sort du bilan est enregistré à part');

	}

	/** Le total du registre est conservé sur l'exercice de la cession : rien n'apparaît ni ne disparaît. */
	public function testRegisterTotalIsUnchangedOnTheDisposalYear(): void {

		$eAsset = $this->createAsset();
		$this->disposePart($eAsset, 10000.0, 8000.0);

		$eFinancialYear = $this->eFinancialYear();
		$eAssetKept = $this->eAssetKept($eAsset);

		$this->assertEquals(10000.0, $this->registerValue($eAsset, $eFinancialYear), 'la fiche cédée ne pèse plus que ce qui est sorti');
		$this->assertEquals(20000.0, $this->registerValue($eAssetKept, $eFinancialYear), 'la part conservée porte le reste');

		$total = $this->registerValue($eAsset, $eFinancialYear) + $this->registerValue($eAssetKept, $eFinancialYear);
		$this->assertEquals(self::VALUE, $total, 'les deux fiches réunies valent le bien entier');

	}

	/**
	 * Le cas qui a motivé le chantier : un exercice antérieur ne doit rien voir de la scission.
	 *
	 * Le test ne s'exécute que s'il existe un exercice antérieur à celui de la cession, la structure
	 * de référence pouvant n'en avoir qu'un.
	 */
	public function testPreviousYearShowsTheWholeAsset(): void {

		$eFinancialYearPrevious = \financialYear\FinancialYearLib::getPreviousFinancialYear($this->eFinancialYear());

		if($this->assertDecorPresent($eFinancialYearPrevious->notEmpty(), 'un exercice antérieur à celui de la cession sur la structure '.static::STRUCTURE) === FALSE) {
			return;
		}

		$eAsset = $this->createAsset();
		$this->disposePart($eAsset, 10000.0, 8000.0);

		$eAssetKept = $this->eAssetKept($eAsset);

		$this->assertEquals(self::VALUE, $this->registerValue($eAsset, $eFinancialYearPrevious), "l'exercice antérieur montre le bien entier");
		$this->assertEquals(0.0, $this->registerValue($eAssetKept, $eFinancialYearPrevious), "la part conservée n'existait pas encore");

	}

	/**
	 * Une cession en plusieurs fois : c'est la part conservée qu'on cède ensuite, jamais la fiche
	 * déjà sortie. Chaque maillon porte donc sa propre date et sa propre part cédée, et le total du
	 * registre reste celui du bien entier.
	 */
	public function testChainedDisposalsKeepTheTotal(): void {

		$eAsset = $this->createAsset();

		$this->disposePart($eAsset, 10000.0, 8000.0);
		$eAssetKept = $this->eAssetKept($eAsset);

		$this->disposePart($eAssetKept, 5000.0, 4000.0);
		$eAssetKeptSecond = $this->eAssetKept($eAssetKept);

		$eFinancialYear = $this->eFinancialYear();

		$this->assertEquals(10000.0, $this->registerValue($eAsset, $eFinancialYear), 'la première cession pèse sa part');
		$this->assertEquals(5000.0, $this->registerValue($eAssetKept, $eFinancialYear), 'la seconde aussi');
		$this->assertEquals(15000.0, $this->registerValue($eAssetKeptSecond, $eFinancialYear), 'le solde reste au bilan');

		$total = $this->registerValue($eAsset, $eFinancialYear)
			+ $this->registerValue($eAssetKept, $eFinancialYear)
			+ $this->registerValue($eAssetKeptSecond, $eFinancialYear);

		$this->assertEquals(self::VALUE, $total, 'trois fiches réunies valent toujours le bien entier');

	}

	/** Une fiche déjà sortie ne se cède pas une seconde fois : la chaîne ne peut pas boucler. */
	public function testADisposedAssetIsNotDisposableAgain(): void {

		$eAsset = $this->createAsset();
		$this->disposePart($eAsset, 10000.0, 8000.0);

		$this->assertEquals(FALSE, AssetLib::getById($eAsset['id'])->acceptDispose(), 'la fiche sortie refuse une nouvelle cession');

	}

}
?>
