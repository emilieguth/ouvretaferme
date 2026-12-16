<?php
namespace taxReturn;

/**
 * La provision pour dépréciation d'un titre au cadre E du 2139-Bis (bout W, plan du 20/10/2026, go).
 *
 * Elle suit le régime des moins-values à long terme, et sa reprise celui des plus-values à long terme (article 39
 * du CGI, 1, 5°). Chaque mouvement d'une fiche de titre devient une ligne du cadre E, sous la fiche : la dotation
 * en colonne 15, la reprise de l'exercice et celle de la sortie en colonne 13. Le net à long terme les compte, et
 * le résultat comptable, qui les porte en 6866 et 7866, n'a rien d'autre à réintégrer.
 *
 * Cas chiffré (g) : un titre de 1 000 €, déprécié de 300 € en 2025, vendu 800 € le 30/06/2026. La cession rend
 * une moins-value de 200 €, à long terme après deux ans de détention et à court terme avant, et la reprise de la
 * sortie une plus-value à long terme de 300 €.
 *
 * Décor : F1, exercices 2026 et 2027 ouverts, 2025 clos (`\asset\SaleFixtureTest`).
 *
 * Lancement : dev/test package=taxReturn file=TitleProvision
 */
class TitleProvisionTest extends \asset\SaleFixtureTest {

	private const VALUE = 1000.0;
	private const PRICE = 800.0;
	private const DEPRECIATION = 300.0;

	private const ACQUISITION_LONG = '2023-03-01';
	private const ACQUISITION_SHORT = '2025-03-01';

	// ----- La cession -----

	public function testEachRegimeDisposalRecoversTheProvisionAtLongTerm(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			// La fiche se saisit en comptabilité complète : au livre des recettes, son compte 27 ne passe pas le
			// contrôle de cohérence de la saisie.
			$this->setRegime($this->eFinancialYear(), \financialYear\FinancialYear::ACCOUNTING, TRUE);
			$eAsset = $this->createTitle('271', self::ACQUISITION_LONG);
			$this->createDepreciation($eAsset, $this->eFinancialYearClosed(), \asset\Depreciation::DOTATION);

			$this->setRegime($this->eFinancialYear(), $accountingMode, $hasVat);

			\asset\AssetLib::disposeFromInput(\asset\AssetLib::getById($eAsset['id']), $this->titleInput(), sale: $this->eFinancialYear()->isCashReceipts() === FALSE);

			$this->assertEquals([
				['asset', NULL, $this->amounts(longLoss: 200.0)],
				['provision', FixedAssetLib::PROVISION_DISPOSAL, $this->amounts(longGain: 300.0)],
			], $this->describe($eAsset, $this->eFinancialYear()), $regime.' : la cession à sa valeur d\'entrée, la reprise de la sortie à part');

			$this->assertEquals(self::ENDED_DATE, $this->getLines($eAsset, $this->eFinancialYear())[1]['date'], $regime.' : la reprise à la date de la sortie');

		});

	}

	public function testShortTermDisposalStillRecoversAtLongTerm(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createTitle('261', self::ACQUISITION_SHORT);
		$this->createDepreciation($eAsset, $this->eFinancialYearClosed(), \asset\Depreciation::DOTATION);

		\asset\AssetLib::disposeFromInput($eAsset, $this->titleInput(), sale: TRUE);

		$this->assertEquals([
			['asset', NULL, $this->amounts(shortLoss: 200.0)],
			['provision', FixedAssetLib::PROVISION_DISPOSAL, $this->amounts(longGain: 300.0)],
		], $this->describe($eAsset, $this->eFinancialYear()), 'moins de deux ans : la cession à court terme, la reprise toujours à long terme');

	}

	/**
	 * La sortie de la moitié d'un titre reprend la moitié de la provision : la fiche cédée porte la cession et la
	 * reprise, la part conservée garde le reste de la provision sans rien déclarer, et la dotation de 2025 reste une
	 * seule ligne, sur la fiche d'origine.
	 */
	public function testPartialDisposalRecoversItsShareOnly(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createTitle('271', self::ACQUISITION_LONG);
		$this->createDepreciation($eAsset, $this->eFinancialYearClosed(), \asset\Depreciation::DOTATION);

		\asset\AssetLib::disposeFromInput(\asset\AssetLib::getById($eAsset['id']), $this->input([
			'disposedValue' => (string)(self::VALUE / 2),
			'amountSold' => (string)(self::PRICE / 2),
			'thirdParty' => (string)$this->eThirdParty()['id'],
		]), sale: TRUE);

		$eAssetKept = \asset\Asset::model()
			->select('id')
			->whereSplitFrom($eAsset['id'])
			->get();

		$this->assertEquals([
			['asset', NULL, $this->amounts(longLoss: 100.0)],
			['provision', FixedAssetLib::PROVISION_DISPOSAL, $this->amounts(longGain: 150.0)],
		], $this->describe($eAsset, $this->eFinancialYear()), '400 € pour 500 € de valeur, et la moitié des 300 € repris');

		$this->assertEquals(TRUE, $eAssetKept->notEmpty(), 'la part conservée a sa fiche');
		$this->assertEquals([], $this->describe($eAssetKept, $this->eFinancialYear()), 'elle garde sa provision sans rien déclarer');

		$this->assertEquals([
			['provision', FixedAssetLib::PROVISION_DOTATION, $this->amounts(longLoss: 300.0)],
		], $this->describe($eAsset, $this->eFinancialYearClosed()), '2025 : une seule dotation, sur la fiche d\'origine');

		$this->assertEquals([], $this->describe($eAssetKept, $this->eFinancialYearClosed()), '2025 : rien sur la part conservée');

	}

	/**
	 * La part conservée d'une cession partielle reste à l'actif et se déprécie encore à la clôture de l'exercice de la
	 * cession : sa dotation entre au cadre E sous sa nouvelle fiche, et au net exonérable du 151 septies, que la
	 * reprise de la part cédée ne rejoint pas. La fiche cédée, elle, ne reçoit plus rien après sa sortie (L14).
	 */
	public function testKeptShareDotationAfterAPartialDisposal(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createTitle('271', self::ACQUISITION_LONG);
		$this->createDepreciation($eAsset, $this->eFinancialYearClosed(), \asset\Depreciation::DOTATION);

		\asset\AssetLib::disposeFromInput(\asset\AssetLib::getById($eAsset['id']), $this->input([
			'disposedValue' => (string)(self::VALUE / 2),
			'amountSold' => (string)(self::PRICE / 2),
			'thirdParty' => (string)$this->eThirdParty()['id'],
		]), sale: TRUE);

		$eAssetKept = \asset\Asset::model()
			->select('id')
			->whereSplitFrom($eAsset['id'])
			->get();

		$this->assertEquals(TRUE, $eAssetKept->notEmpty(), 'la part conservée a sa fiche');

		$this->createDepreciation($eAssetKept, $this->eFinancialYear(), \asset\Depreciation::DOTATION, 100.0);

		$this->assertEquals([
			['asset', NULL, $this->amounts(longLoss: 100.0)],
			['provision', FixedAssetLib::PROVISION_DISPOSAL, $this->amounts(longGain: 150.0)],
		], $this->describe($eAsset, $this->eFinancialYear()), 'la part cédée : sa cession, et la reprise de sa moitié de provision en colonne 13');

		$this->assertEquals([
			['provision', FixedAssetLib::PROVISION_DOTATION, $this->amounts(longLoss: 100.0)],
		], $this->describe($eAssetKept, $this->eFinancialYear()), 'la part conservée : sa dotation en colonne 15, sous sa fiche');

		$amounts = ExemptionLib::applyAmounts(
			ExemptionLib::getSmallBusiness($this->getStructure(), $this->eFinancialYear()),
			array_merge($this->getLines($eAsset, $this->eFinancialYear()), $this->getLines($eAssetKept, $this->eFinancialYear()))
		);

		$this->assertEquals([-200, 150], [$amounts['long'], $amounts['recovery']], 'le net exonérable compte la dotation de la part conservée, pas la reprise de la part cédée');

	}

	public function testTitleWithoutDepreciationHasNoProvisionLine(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createTitle('271', self::ACQUISITION_LONG);

		\asset\AssetLib::disposeFromInput($eAsset, $this->titleInput(), sale: TRUE);

		$this->assertEquals([
			['asset', NULL, $this->amounts(longLoss: 200.0)],
		], $this->describe($eAsset, $this->eFinancialYear()), 'la cession seule');

	}

	// ----- Sans cession -----

	public function testDotationAloneIsALongTermLoss(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		// Aucune écriture au journal : la dotation se lit sur la fiche, comme au registre, avant que la clôture
		// l'écrive en 6866 ou qu'un exercice d'avant L10 l'ait écrite en 6816
		$eAsset = $this->createTitle('271', self::ACQUISITION_LONG);
		$this->createDepreciation($eAsset, $this->eFinancialYear(), \asset\Depreciation::DOTATION);

		$this->assertEquals([
			['provision', FixedAssetLib::PROVISION_DOTATION, $this->amounts(longLoss: 300.0)],
		], $this->describe($eAsset, $this->eFinancialYear()), 'la dotation en moins-value à long terme');

		$this->assertEquals($this->eFinancialYear()['endDate'], $this->getLines($eAsset, $this->eFinancialYear())[0]['date'], 'à la clôture, comme le mouvement');

	}

	public function testDotationThenRecoveryWithoutDisposalNetsToZero(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createTitle('271', self::ACQUISITION_LONG);
		$this->createDepreciation($eAsset, $this->eFinancialYearClosed(), \asset\Depreciation::DOTATION);
		$this->createDepreciation($eAsset, $this->eFinancialYear(), \asset\Depreciation::RECOVERY);

		$this->assertEquals([
			['provision', FixedAssetLib::PROVISION_DOTATION, $this->amounts(longLoss: 300.0)],
		], $this->describe($eAsset, $this->eFinancialYearClosed()), '2025 : la dotation');

		$this->assertEquals([
			['provision', FixedAssetLib::PROVISION_RECOVERY, $this->amounts(longGain: 300.0)],
		], $this->describe($eAsset, $this->eFinancialYear()), '2026 : la reprise, sans cession');

		$this->assertEquals(0, $this->getLong($eAsset, $this->eFinancialYearClosed()) + $this->getLong($eAsset, $this->eFinancialYear()), 'sur les deux exercices, le net est nul');

	}

	public function testLoanDepreciationStaysInTheCurrentResult(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createTitle('274', self::ACQUISITION_LONG);
		$this->createDepreciation($eAsset, $this->eFinancialYear(), \asset\Depreciation::DOTATION);

		$this->assertEquals([], $this->describe($eAsset, $this->eFinancialYear()), 'un prêt n\'est pas un titre');

	}

	// ----- L'alerte du 6866 -----

	/**
	 * Le cadre E lit la dotation sur la fiche, FG au 6866 : l'alerte dit l'écart tant que la clôture ne l'a pas écrite,
	 * et tombe quand elle l'écrit.
	 */
	public function testUnwrittenTitleDotationAlertsUntilWritten(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->assertEquals([], $this->getProvisionGap(), 'le décor ne porte aucun écart au départ');

		$eAsset = $this->createTitle('271', self::ACQUISITION_LONG);
		$this->createDepreciation($eAsset, $this->eFinancialYear(), \asset\Depreciation::DOTATION);

		$this->assertEquals([FixedAssetLib::PROVISION_DOTATION => ['register' => 300, 'account' => 0, 'difference' => 300]], $this->getProvisionGap(), 'la dotation de la fiche, pas encore au 6866');

		$eJournalCode = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD);
		\asset\DepreciationLib::write($this->eFinancialYear(), \asset\AssetLib::getById($eAsset['id']), $eJournalCode, simulate: FALSE);

		$this->assertEquals([], $this->getProvisionGap(), 'la clôture écrit le 6866, l\'écart tombe');

	}

	/** La reprise de l'exercice fausse FR en sens inverse tant que la clôture ne l'a pas écrite au 7866. */
	public function testUnwrittenTitleRecoveryAlertsUntilWritten(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createTitle('271', self::ACQUISITION_LONG);
		$this->createDepreciation($eAsset, $this->eFinancialYearClosed(), \asset\Depreciation::DOTATION);
		$this->createDepreciation($eAsset, $this->eFinancialYear(), \asset\Depreciation::RECOVERY);

		$this->assertEquals([FixedAssetLib::PROVISION_RECOVERY => ['register' => 300, 'account' => 0, 'difference' => 300]], $this->getProvisionGap(), 'la reprise seule, pas encore au 7866');

		$eJournalCode = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD);
		\asset\DepreciationLib::write($this->eFinancialYear(), \asset\AssetLib::getById($eAsset['id']), $eJournalCode, simulate: FALSE);

		$this->assertEquals([], $this->getProvisionGap(), 'la clôture écrit le 7866, l\'écart tombe');

	}

	/** La sortie écrit sa reprise au 7866 en même temps que la cession : rien n'attend la clôture. */
	public function testDisposalRecoveryDoesNotAlert(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createTitle('271', self::ACQUISITION_LONG);
		$this->createDepreciation($eAsset, $this->eFinancialYearClosed(), \asset\Depreciation::DOTATION);

		\asset\AssetLib::disposeFromInput(\asset\AssetLib::getById($eAsset['id']), $this->titleInput(), sale: TRUE);

		$this->assertEquals([], $this->getProvisionGap(), 'la reprise de la sortie, déjà au 7866');

	}

	/** Un exercice clos n'attend plus d'écriture : une dotation de la fiche absente du 6866, écrite au 6816 avant L10, ne lève rien. */
	public function testClosedFinancialYearDoesNotAlert(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createTitle('271', self::ACQUISITION_LONG);
		$this->createDepreciation($eAsset, $this->eFinancialYearClosed(), \asset\Depreciation::DOTATION);

		$this->assertEquals([], $this->getProvisionGap($this->eFinancialYearClosed()), 'l\'exercice 2025 est clos');

	}

	/** Un prêt n'a pas de ligne au cadre E : sa dotation pas encore écrite n'a rien à expliquer à FP. */
	public function testUnwrittenLoanDotationDoesNotAlert(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createTitle('274', self::ACQUISITION_LONG);
		$this->createDepreciation($eAsset, $this->eFinancialYear(), \asset\Depreciation::DOTATION);

		$this->assertEquals([], $this->getProvisionGap(), 'aucun titre ne porte de dotation');

	}

	// ----- La liasse et la fiche -----

	/**
	 * La sortie écrit la reprise au 7866, que le résultat comptable compte en FE, et la ligne de provision la range
	 * au net à long terme, que FR déduit : elle ne se compte qu'une fois, aucune cession sans fiche ne la relit.
	 */
	public function testDisposalRecoveryIsCountedOnce(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createTitle('271', self::ACQUISITION_LONG);
		$this->createDepreciation($eAsset, $this->eFinancialYearClosed(), \asset\Depreciation::DOTATION);

		$before = $this->getTaxReturn();

		\asset\AssetLib::disposeFromInput(\asset\AssetLib::getById($eAsset['id']), $this->titleInput(), sale: TRUE);

		$after = $this->getTaxReturn();

		$this->assertEquals(self::DEPRECIATION, round($after['recovery'] - $before['recovery'], 2), 'la sortie reprend 300 € au 7866');
		$this->assertEquals(100, $after['long'] - $before['long'], 'le net à long terme gagne −200 + 300');
		$this->assertEquals($before['disposals'] + 2, $after['disposals'], 'la cession et sa reprise, aucune cession sans fiche de plus');

	}

	public function testTileOfADisposedTitleShowsTheRecovery(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createTitle('271', self::ACQUISITION_LONG);
		$this->createDepreciation($eAsset, $this->eFinancialYearClosed(), \asset\Depreciation::DOTATION);

		\asset\AssetLib::disposeFromInput(\asset\AssetLib::getById($eAsset['id']), $this->titleInput(), sale: TRUE);

		$disposal = FixedAssetLib::getAssetDisposal(\asset\AssetLib::getById($eAsset['id']), $this->eFinancialYear());

		$this->assertEquals(self::DEPRECIATION, $disposal['provisionRecovery'], 'la reprise de la sortie, comme au cadre E');
		$this->assertEquals(-200.0, $disposal['result'], 'la moins-value de cession reste la sienne');
		$this->assertEquals(100.0, $disposal['resultWithRecovery'], 'la tuile se titre d\'après la cession et sa reprise');

		$eAssetUntouched = $this->createTitle('272', self::ACQUISITION_LONG);
		\asset\AssetLib::disposeFromInput($eAssetUntouched, $this->titleInput(), sale: TRUE);

		$this->assertEquals(0.0, FixedAssetLib::getAssetDisposal(\asset\AssetLib::getById($eAssetUntouched['id']), $this->eFinancialYear())['provisionRecovery'], 'sans dépréciation, rien à reprendre');

		// Vendu à sa valeur d'origine, le titre ne rend aucun résultat de cession
		$eAssetEven = $this->createTitle('271', self::ACQUISITION_LONG);
		$this->createDepreciation($eAssetEven, $this->eFinancialYearClosed(), \asset\Depreciation::DOTATION);
		\asset\AssetLib::disposeFromInput(\asset\AssetLib::getById($eAssetEven['id']), $this->input(['amountSold' => (string)self::VALUE, 'thirdParty' => (string)$this->eThirdParty()['id']]), sale: TRUE);

		$disposalEven = FixedAssetLib::getAssetDisposal(\asset\AssetLib::getById($eAssetEven['id']), $this->eFinancialYear());

		$this->assertEquals([0.0, TRUE], [$disposalEven['result'], $disposalEven['hasToDeclare']], 'à résultat nul, la reprise reste à déclarer');

		$eAssetEvenUntouched = $this->createTitle('272', self::ACQUISITION_LONG);
		\asset\AssetLib::disposeFromInput($eAssetEvenUntouched, $this->input(['amountSold' => (string)self::VALUE, 'thirdParty' => (string)$this->eThirdParty()['id']]), sale: TRUE);

		$this->assertEquals(FALSE, FixedAssetLib::getAssetDisposal(\asset\AssetLib::getById($eAssetEvenUntouched['id']), $this->eFinancialYear())['hasToDeclare'], 'à résultat nul sans dépréciation, rien à déclarer');

	}

	// ----- Le décor -----

	private function eFinancialYearClosed(): \financialYear\FinancialYear {

		return \financialYear\FinancialYearLib::getByDate('2025-06-30');

	}

	private function createTitle(string $class, string $acquisitionDate): \asset\Asset {

		return $this->createAsset(acquisitionVat: NULL, input: [
			'accountNumber' => $class,
			'accountLabel' => \account\AccountLabelLib::pad($class),
			'description' => 'Titres '.$class,
			'value' => self::VALUE,
			'acquisitionDate' => $acquisitionDate,
			'startDate' => $acquisitionDate,
			'economicMode' => \asset\Asset::WITHOUT,
			'fiscalMode' => \asset\Asset::WITHOUT,
			'economicDuration' => NULL,
			'fiscalDuration' => NULL,
			'resumeDate' => $this->eFinancialYear()['startDate'],
		]);

	}

	private function titleInput(): array {

		return $this->input([
			'amountSold' => (string)self::PRICE,
			'thirdParty' => (string)$this->eThirdParty()['id'],
		]);

	}

	private function createDepreciation(\asset\Asset $eAsset, \financialYear\FinancialYear $eFinancialYear, string $way, float $amount = self::DEPRECIATION): void {

		// Sans build() : le formulaire de dépréciation borne le montant par la valeur à la clôture, que le décor
		// pose lui-même, et refuse un exercice clos, que la plupart des décors visent.
		\asset\DepreciationLib::create(new \asset\Depreciation([
			'asset' => \asset\AssetLib::getById($eAsset['id']),
			'financialYear' => $eFinancialYear,
			'amount' => $amount,
			'type' => \asset\Depreciation::NORMAL,
			'way' => $way,
			'reason' => 'Décor',
		]));

	}

	/** Les lignes du cadre E de l'exercice qui viennent de la fiche, cession ou provision. */
	private function getLines(\asset\Asset $eAsset, \financialYear\FinancialYear $eFinancialYear): array {

		return array_values(array_filter(
			FixedAssetLib::getDisposals($eFinancialYear, \asset\AmortizationLib::getByFinancialYear($eFinancialYear, 'asset')),
			fn(array $disposal) => in_array($disposal['type'], ['asset', 'provision'], TRUE) and $disposal['asset'] === $eAsset['id']
		));

	}

	private function describe(\asset\Asset $eAsset, \financialYear\FinancialYear $eFinancialYear): array {

		return array_map(
			fn(array $disposal) => [$disposal['type'], ($disposal['type'] === 'provision') ? $disposal['way'] : NULL, $disposal['amounts']],
			$this->getLines($eAsset, $eFinancialYear)
		);

	}

	private function getLong(\asset\Asset $eAsset, \financialYear\FinancialYear $eFinancialYear): int {

		return FixedAssetLib::getDisposalTotals($this->getLines($eAsset, $eFinancialYear))['long'];

	}

	/** Le net à long terme du cadre E, le solde créditeur des 786 de la balance et le nombre de lignes du cadre E. */
	private function getTaxReturn(): array {

		$eFinancialYear = $this->eFinancialYear();

		$data = TaxReturnLib::getData($this->getStructure(), $eFinancialYear, TRUE, TaxReturnLib::getAncillary($eFinancialYear, \overview\ThresholdLib::getArticle75($this->getStructure(), $eFinancialYear)));

		return [
			'long' => $data['disposalTotals']['long'],
			// La balance rend un solde créditeur en négatif
			'recovery' => -round(array_sum(array_filter($data['balances'], fn($accountLabel) => str_starts_with((string)$accountLabel, '786'), ARRAY_FILTER_USE_KEY)), 2),
			'disposals' => count($data['disposals']),
		];

	}

	private function getProvisionGap(\financialYear\FinancialYear $eFinancialYear = new \financialYear\FinancialYear()): array {

		if($eFinancialYear->empty()) {
			$eFinancialYear = $this->eFinancialYear();
		}

		return TaxReturnLib::getData($this->getStructure(), $eFinancialYear, TRUE, TaxReturnLib::getAncillary($eFinancialYear, \overview\ThresholdLib::getArticle75($this->getStructure(), $eFinancialYear)))['gaps']['titleProvisions'];

	}

	private function amounts(float $shortGain = 0.0, float $longGain = 0.0, float $shortLoss = 0.0, float $longLoss = 0.0): array {

		return [
			FixedAssetLib::SHORT_GAIN => $shortGain,
			FixedAssetLib::LONG_GAIN => $longGain,
			FixedAssetLib::SHORT_LOSS => $shortLoss,
			FixedAssetLib::LONG_LOSS => $longLoss,
		];

	}

}
?>
