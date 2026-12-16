<?php
namespace asset;

/**
 * Le reversement de la TVA déduite sur un immeuble vendu exonéré, au livre des recettes (chantier
 * cession-immo, lot L-reversement-recettes).
 *
 * Il dépend de l'assujettissement et de la déduction opérée, jamais de la tenue
 * (article 207 de l'annexe II au CGI, III-1-1° et III-4 ; article 298 bis du CGI, I-4°). Sans bilan, la
 * sortie n'écrit pas l'OD 6352 / 44552 : le montant se garde sur la fiche (`Asset.vatReversal`), et la case
 * 0600 l'y lit. En comptabilité, la fiche le porte aussi, mais c'est l'OD qui fait foi, et la déclaration ne
 * lit la fiche que pour une sortie dont l'exercice est au livre des recettes.
 *
 * Décor : F1, exercice 2026 ouvert, assujetti (`SaleFixtureTest`). La fiche est un bâtiment au 2131 mis en
 * service en 2020, saisi en comptabilité complète, l'exercice passant ensuite au livre des recettes : son
 * compte 21 n'y passe pas le contrôle de cohérence de la saisie. Vendu en 2026, il reverse 13 vingtièmes de
 * sa taxe initiale, 20 000 € sans pièce liée.
 *
 * Lancement : dev/test package=asset file=VatReversalCashReceipts
 */
class VatReversalCashReceiptsTest extends SaleFixtureTest {

	private const NEXT_DATE = '2027-03-31';
	private const VALUE = 100000.0;
	private const START_DATE = '2020-03-01';

	/** 13 vingtièmes de 20 000 €, vendu en 2026. */
	private const REVERSAL = 13000.0;

	/** 12 vingtièmes, vendu en 2027. */
	private const REVERSAL_NEXT = 12000.0;

	// ----- La sortie -----

	public function testCashReceiptsKeepsTheReversalOnTheSheet(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createBuilding();
		$this->setCashReceipts();

		$this->assertEquals(self::REVERSAL, $this->getProposed(AssetLib::getById($eAsset['id']), $this->saleInput()), 'le panneau propose 13 vingtièmes, sans OD à lire');

		AssetLib::disposeFromInput(AssetLib::getById($eAsset['id']), $this->saleInput(), sale: FALSE);

		$this->assertEquals(self::REVERSAL, AssetLib::getById($eAsset['id'])['vatReversal'], 'la fiche garde le reversement');
		$this->assertEquals(0, \journal\OperationAsset::model()->whereAsset($eAsset)->count(), 'et la sortie n\'écrit aucune écriture');

	}

	public function testCashReceiptsKeepsTheEnteredAmount(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createBuilding();
		$this->setCashReceipts();

		AssetLib::disposeFromInput(AssetLib::getById($eAsset['id']), $this->saleInput(['vatReversal' => '12345.67']), sale: FALSE);

		$this->assertEquals(12345.67, AssetLib::getById($eAsset['id'])['vatReversal'], 'le montant corrigé remplace le défaut');

	}

	public function testCashReceiptsRefusesANegativeAmount(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createBuilding();
		$this->setCashReceipts();

		$refusal = $this->getRefusal(fn() => AssetLib::dispose(AssetLib::getById($eAsset['id']), $this->saleInput(['vatReversal' => '-10']), simulate: TRUE));

		$this->assertEquals('asset\\Asset::vatReversal.check', $refusal, 'un montant négatif est refusé sous le champ');

	}

	/** Un retrait ne reverse rien (décision 5 de L7), ni un meuble vendu à 0 %, qui n'entre pas dans la règle. */
	public function testNothingIsKeptWhenNothingIsDue(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAssetWithdrawn = $this->createBuilding();
		$eAssetMovable = $this->createBuilding(['accountNumber' => '2154', 'accountLabel' => '21540000']);

		$this->setCashReceipts();
		$this->setIndividual($this->eFinancialYear());

		$this->assertEquals(NULL, $this->getProposed(AssetLib::getById($eAssetMovable['id']), $this->saleInput()), 'le panneau n\'affiche pas le champ pour le meuble');

		AssetLib::disposeFromInput(AssetLib::getById($eAssetWithdrawn['id']), $this->input(['disposalReason' => Asset::WITHDRAWAL, 'vatRate' => '20']), sale: FALSE);
		AssetLib::disposeFromInput(AssetLib::getById($eAssetMovable['id']), $this->saleInput(), sale: FALSE);

		$this->assertEquals(NULL, AssetLib::getById($eAssetWithdrawn['id'])['vatReversal'], 'le retrait laisse la fiche à NULL');
		$this->assertEquals(NULL, AssetLib::getById($eAssetMovable['id'])['vatReversal'], 'le meuble aussi');

	}

	/** Le quart cédé garde le quart, au panneau comme sur la fiche : seule la cession partielle fait jouer la part. */
	public function testCashReceiptsPartialDisposalKeepsItsShare(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createBuilding();
		$this->setCashReceipts();

		$input = $this->saleInput(['disposedValue' => (string)(self::VALUE / 4)]);

		$this->assertEquals(round(self::REVERSAL / 4, 2), $this->getProposed(AssetLib::getById($eAsset['id']), $input), 'le panneau propose le quart');

		AssetLib::disposeFromInput(AssetLib::getById($eAsset['id']), $input, sale: FALSE);

		$this->assertEquals(round(self::REVERSAL / 4, 2), AssetLib::getById($eAsset['id'])['vatReversal'], 'la fiche cédée garde le quart');

	}

	/** Le livre des recettes ne décide plus rien : c'est l'assujettissement qui écarte le reversement. */
	public function testCashReceiptsWithoutVatKeepsNothing(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createBuilding();
		$this->setCashReceipts(hasVat: FALSE);

		$this->assertEquals(NULL, $this->getProposed(AssetLib::getById($eAsset['id']), $this->saleInput()), 'le panneau n\'affiche pas le champ');

		AssetLib::disposeFromInput(AssetLib::getById($eAsset['id']), $this->saleInput(), sale: FALSE);

		$this->assertEquals(NULL, AssetLib::getById($eAsset['id'])['vatReversal'], 'la fiche reste à NULL');
		$this->assertEquals(0.0, \vat\Ca12_2024Lib::compute($this->getContext(self::ENDED_DATE, self::ENDED_DATE), [], 2)['0600'], 'et la 0600 à 0');

	}

	// ----- La déclaration -----

	public function testCashReceiptsDeclaresTheSheet(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createBuilding();
		$this->setCashReceipts();

		AssetLib::disposeFromInput(AssetLib::getById($eAsset['id']), $this->saleInput(), sale: FALSE);

		$context = $this->getContext(self::ENDED_DATE, self::ENDED_DATE);

		$this->assertEquals(self::REVERSAL, \vat\Ca12_2024Lib::compute($context, [], 2)['0600'], 'la CA12 lit le reversement sur la fiche, ligne 18');
		$this->assertEquals(self::REVERSAL, \vat\Ca12a_2025Lib::compute($context, [], 2)['0600'], 'la CA12A, ligne 14');
		$this->assertEquals(self::REVERSAL, \vat\Ca3_2025Lib::compute($context, [], 2)['0600'], 'la CA3, ligne 15');

	}

	/** En comptabilité, la fiche porte le montant, mais la 0600 ne compte que l'OD : le filtre d'exercice l'écarte. */
	public function testAccountingDeclaresTheEntryOnly(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createBuilding();

		AssetLib::disposeFromInput($eAsset, $this->saleInput(), sale: TRUE);

		$this->assertEquals(self::REVERSAL, AssetLib::getById($eAsset['id'])['vatReversal'], 'la fiche porte le reversement');

		$ca12 = \vat\Ca12_2024Lib::compute($this->getContext(self::ENDED_DATE, self::ENDED_DATE), [], 2);

		$this->assertEquals(self::REVERSAL, $ca12['0600'], 'la CA12 le compte une fois, par l\'OD');

	}

	/**
	 * Une CA12 annuelle d'un exercice décalé couvre deux exercices : la sortie au livre des recettes compte
	 * par sa fiche, celle en comptabilité par son OD, chacune une fois.
	 */
	public function testDeclarationAcrossAChangeOfAccountingMode(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eFinancialYearNext = \financialYear\FinancialYearLib::getOpenFinancialYearByDate(self::NEXT_DATE);

		if($this->assertDecorPresent($eFinancialYearNext->notEmpty(), 'un exercice ouvert au '.self::NEXT_DATE.' sur la structure '.static::STRUCTURE) === FALSE) {
			return;
		}

		$eAssetBefore = $this->createBuilding();
		$eAssetAfter = $this->createBuilding();

		$this->setCashReceipts();

		AssetLib::disposeFromInput(AssetLib::getById($eAssetBefore['id']), $this->saleInput(), sale: FALSE);

		AssetLib::disposeFromInput(AssetLib::getById($eAssetAfter['id']), $this->saleInput(['endedDate' => self::NEXT_DATE]), sale: TRUE);

		$this->assertEquals(self::REVERSAL_NEXT, AssetLib::getById($eAssetAfter['id'])['vatReversal'], 'la sortie en comptabilité porte aussi le montant sur sa fiche');

		$ca12 = \vat\Ca12_2024Lib::compute($this->getContext(self::ENDED_DATE, self::NEXT_DATE), [], 2);

		$this->assertEquals(self::REVERSAL + self::REVERSAL_NEXT, $ca12['0600'], 'les deux reversements, chacun une fois');

	}

	// ----- Outils -----

	/**
	 * Le livre des recettes, la TVA exigible à l'encaissement : le panneau demande alors le taux d'un immeuble
	 * sans écrire la vente (`isSaleVatRateAsked()`).
	 */
	private function setCashReceipts(bool $hasVat = TRUE): void {

		$this->setRegime($this->eFinancialYear(), \financialYear\FinancialYear::CASH_RECEIPTS, $hasVat);
		$this->setVatChargeability(\structure\Configuration::CASH);

	}

	private function createBuilding(array $input = []): Asset {

		return $this->createAsset(TRUE, $input + [
			'accountNumber' => '2131',
			'accountLabel' => '21310000',
			'description' => 'Bâtiment vendu',
			'value' => self::VALUE,
			'acquisitionDate' => self::START_DATE,
			'startDate' => self::START_DATE,
			'economicMode' => Asset::WITHOUT,
			'fiscalMode' => Asset::WITHOUT,
			'resumeDate' => $this->eFinancialYear()['startDate'],
		]);

	}

	private function saleInput(array $values = []): array {

		return $values + $this->input([
			'vatRate' => '0',
			'thirdParty' => (string)$this->eThirdParty()['id'],
		]);

	}

	/** Le montant que la page proposerait, lu comme `calculateDispose` le lit, part cédée comprise. */
	private function getProposed(Asset $eAsset, array $input): ?float {

		$disposedValue = AssetLib::getDisposedValue($eAsset, $input);

		$cOperation = ($disposedValue === NULL)
			? AssetLib::dispose($eAsset, $input, simulate: TRUE)
			: AssetLib::disposePartially($eAsset, $disposedValue, $input, simulate: TRUE, sale: FALSE);

		return AssetLib::getVatReversalProposed($eAsset, $input, FALSE, $cOperation, AssetLib::getDisposedRatio($eAsset, $disposedValue));

	}

	/** Le contexte d'une déclaration sur la période, sur tous les exercices qu'elle couvre. */
	private function getContext(string $minDate, string $maxDate): array {

		$search = new \Search(['minDate' => $minDate, 'maxDate' => $maxDate, 'financialYear' => new \financialYear\FinancialYear()]);

		return \vat\VatLib::getContext($this->eStructure, $this->eFinancialYear(), $search, 2) + [
			'refundMinimum' => \vat\VatSetting::REFUND_MINIMUM_ANNUAL,
		];

	}

}
?>
