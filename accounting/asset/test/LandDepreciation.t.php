<?php
namespace asset;

/**
 * Déprécier une immobilisation qui n'a pas de plan d'amortissement.
 *
 * Un terrain, un fonds, un droit au bail ne s'amortissent pas : aucune dotation ne réduira jamais
 * leur valeur au bilan. La dépréciation est donc le seul instrument qui le puisse, et c'est le cas
 * d'école de la dépréciation, pas l'exception. OTF la refusait pourtant sur ces fiches, en
 * déléguant à `acceptRevise()`, dont le motif — « il faut un plan à faire repartir » — ne vaut que
 * pour un bien amortissable.
 *
 * Conséquence sur le moteur : pas de révision compagne. Une révision de plan sur une fiche sans
 * plan ne segmente rien et mentirait dans l'historique de la fiche.
 *
 * Lancement : dev/test package=asset file=LandDepreciation
 */
class LandDepreciationTest extends AssetFixtureTest {

	public function setUp(): void {

		parent::setUp();

		\user\ConnectionLib::setOnline(
			\user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get()
		);

	}

	private function eLandCreated(float $value = 50000.0, string $status = Asset::ONGOING): Asset {


		$eAsset = new Asset([
			'createdBy' => $this->getUser(),
			'isGrant' => FALSE,
			'isExcess' => FALSE,
			'economicAmortization' => 0.0,
			'excessAmortization' => 0.0,
			'excessRecovery' => 0.0,
			// 211 : terrains, l'une des quatre classes non amortissables.
			'accountLabel' => '21100000',
			'accountNumber' => '211',
			'description' => 'Parcelle test dépréciation',
			'value' => $value,
			'residualValue' => 0.0,
			'acquisitionDate' => '2024-01-01',
			'startDate' => '2024-01-01',
			'acquisitionVat' => FALSE,
			'economicMode' => Asset::WITHOUT,
			'economicDuration' => NULL,
			'economicDurationScale' => 'month',
			'fiscalMode' => Asset::WITHOUT,
			'fiscalDuration' => NULL,
			'fiscalDurationScale' => 'month',
			'status' => $status,
		]);

		Asset::model()->insert($eAsset);

		return AssetLib::getById($eAsset['id']);

	}

	private function eDepreciationCreated(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear, float $amount): Depreciation {

		$eDepreciation = new Depreciation([
			'asset' => $eAsset,
			'financialYear' => $eFinancialYear,
			'amount' => $amount,
			'way' => Depreciation::DOTATION,
			'type' => Depreciation::NORMAL,
			'reason' => 'Parcelle enclavée, perte de valeur constatée',
		]);

		DepreciationLib::create($eDepreciation);

		return $eDepreciation;

	}

	public function testLandAcceptsDepreciation(): void {

		$eAsset = $this->eLandCreated();

		$this->assertEquals(FALSE, $eAsset->isAmortizable(), 'un terrain n\'a pas de plan');
		$this->assertEquals(FALSE, $eAsset->acceptRevise(), 'et rien à réviser');
		$this->assertEquals(TRUE, $eAsset->acceptDepreciate(), 'mais de la valeur au bilan à réduire');

	}

	/**
	 * Les deux portes qui doivent rester fermées : une fiche sortie n'a plus de valeur à réduire, et
	 * une immobilisation en cours n'est pas encore au bilan à sa valeur définitive.
	 */
	public function testClosedDoorsStayClosed(): void {

		$eAssetEnded = $this->eLandCreated(50000.0, Asset::ENDED);

		$this->assertEquals(FALSE, $eAssetEnded->acceptDepreciate(), 'une fiche sortie ne se déprécie pas');

		$eAssetInProgress = $this->eLandCreated();
		$eAssetInProgress['accountLabel'] = '23100000';

		$this->assertEquals(TRUE, $eAssetInProgress->isInProgress(), 'le décor : une immobilisation en cours');
		$this->assertEquals(FALSE, $eAssetInProgress->acceptDepreciate(), 'elle ne se déprécie pas non plus');

		$eAssetEmpty = $this->eLandCreated(0.0);

		$this->assertEquals(FALSE, $eAssetEmpty->acceptDepreciate(), 'ni une fiche sans valeur');

	}

	/**
	 * Pas de révision compagne : elle ne segmenterait rien et figurerait dans l'historique de la
	 * fiche comme une révision de plan, sur une fiche qui n'a pas de plan.
	 */
	public function testNoCompanionRevisionWithoutAPlan(): void {

		$eFinancialYear2025 = $this->findFinancialYearByYear('2025');

		$eAsset = $this->eLandCreated();
		$this->eDepreciationCreated($eAsset, $eFinancialYear2025, 8000.0);

		$this->assertEquals(TRUE, RevisionLib::getByAsset($eAsset)->empty(), 'aucune révision posée');
		$this->assertEquals(1, DepreciationLib::countByAsset($eAsset), 'la dépréciation, elle, est bien là');

	}

	/**
	 * La valeur nette que l'écran de saisie affiche et sur laquelle il plafonne le montant. Sans
	 * plan, elle vaut la valeur brute moins le solde du 29 : `getAmortizableBaseAt()` retombe sur la
	 * base parce que `computeTable()` ne rend aucune période.
	 *
	 * ⚠️ `getBalance()` exclut l'exercice courant à dessein — l'écran propose justement d'enregistrer
	 * son mouvement, et affiche donc le montant d'avant. La dépréciation de 2025 n'apparaît donc
	 * qu'à partir de 2026.
	 */
	public function testNetValueAtClosingWithoutAPlan(): void {

		$eFinancialYear2025 = $this->findFinancialYearByYear('2025');
		$eFinancialYear2026 = $this->findFinancialYearByYear('2026');

		$eAsset = $this->eLandCreated();

		$this->assertEquals(50000.0, DepreciationLib::getNetValueAtClosing($eAsset, $eFinancialYear2025), 'avant toute dépréciation, la valeur brute');

		$this->eDepreciationCreated($eAsset, $eFinancialYear2025, 8000.0);
		$eAsset = AssetLib::getById($eAsset['id']);

		$this->assertEquals(50000.0, DepreciationLib::getNetValueAtClosing($eAsset, $eFinancialYear2025), 'sur son propre exercice, la valeur d\'avant le mouvement');
		$this->assertEquals(42000.0, DepreciationLib::getNetValueAtClosing($eAsset, $eFinancialYear2026), 'à l\'exercice suivant, diminuée du solde du 29');

		$this->assertEquals(FALSE, \asset\AmortizationLib::isAmortizable($eAsset), 'le témoin que les deux écrans props-drillent');

	}

	/**
	 * Le témoin dérogatoire ne bascule pas : sans plan fiscal, il n'y a rien à faire diverger, et un
	 * bloc dérogatoire vide s'afficherait sur la fiche.
	 */
	public function testLandDoesNotEnterExcess(): void {

		$eFinancialYear2025 = $this->findFinancialYearByYear('2025');

		$eAsset = $this->eLandCreated();
		$this->eDepreciationCreated($eAsset, $eFinancialYear2025, 8000.0);

		$this->assertEquals(FALSE, AssetLib::getById($eAsset['id'])['isExcess'], 'le terrain reste hors dérogatoire');

	}

	/**
	 * Le registre porte la dépréciation et la retranche des deux valeurs nettes. Sur une fiche sans
	 * plan il n'y a pas de dérogatoire pour l'absorber : la déduction est la dépréciation elle-même,
	 * donc VNC et VNF se valent, contrairement à une fiche amortissable.
	 */
	public function testRegisterCarriesTheDepreciationOnALand(): void {

		$eFinancialYear2025 = $this->findFinancialYearByYear('2025');

		$eAsset = $this->eLandCreated();
		$this->eDepreciationCreated($eAsset, $eFinancialYear2025, 8000.0);

		$amortizations = AmortizationLib::getByFinancialYear($eFinancialYear2025, 'asset');
		$line = array_find($amortizations, fn($a) => $a['id'] === $eAsset['id']);

		$this->assertDiffer(NULL, $line, 'le terrain figure au registre');
		$this->assertEquals(8000.0, round($line['depreciation']['endFinancialYearValue'], 2), 'la dépréciation y est');
		$this->assertEquals(0.0, round($line['economic']['endFinancialYearValue'], 2), 'aucun amortissement');
		$this->assertEquals(42000.0, round($line['netFinancialValue'], 2), 'la valeur nette est réduite d\'autant');
		$this->assertEquals(42000.0, round($line['fiscalNetValue'], 2), 'et la valeur nette fiscale la suit, faute de dérogatoire');

	}

}
?>
