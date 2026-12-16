<?php
namespace asset;

/**
 * La TVA du retrait d'un bien dans le patrimoine privé se déclare en livraison à soi-même : ligne 12
 * (0980) de la CA12, ligne 11 (0980) de la CA12A, ligne A2 (0981) de la CA3 avec sa taxe sur la ligne du
 * taux (décision 9). En comptabilité, son 757 et son 44571 sortent des cessions et de la ligne du taux de
 * la CA12 ; au livre des recettes, la fiche seule la porte (décision 12), et aucune écriture.
 *
 * Le décor est celui des ventes (`SaleFixtureTest`) : F1, une EARL, devient un exploitant individuel
 * sur les exercices 2026 et 2027, le retrait étant refusé à une société.
 *
 * Lancement : dev/test package=asset file=WithdrawalDeclaration
 */
class WithdrawalDeclarationTest extends SaleFixtureTest {

	const NEXT_DATE = '2027-03-31';

	public function testAccountingDeclaresTheJournal(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->setIndividual($this->eFinancialYear());

		$eAsset = $this->createAsset();
		AssetLib::disposeFromInput($eAsset, $this->input(['disposalReason' => Asset::WITHDRAWAL]), sale: FALSE);

		$context = $this->getContext(self::ENDED_DATE, self::ENDED_DATE);

		$ca12 = \vat\Ca12_2024Lib::compute($context, [], 2);

		$this->assertEquals([2000.0, 400.0], [$ca12['0980-base'], $ca12['0980']], 'la CA12 porte le retrait en livraison à soi-même');
		$this->assertEquals([0.0, 0.0], [$ca12['0970-base'], $ca12['0970']], 'et non en cession d\'immobilisation');
		$this->assertEquals([0.0, 0.0], [$ca12['0207-base'], $ca12['0207']], 'ni sur la ligne du taux, où il compterait deux fois');

		$ca12a = \vat\Ca12a_2025Lib::compute($context, [], 2);

		$this->assertEquals([2000.0, 400.0], [$ca12a['0980-base'], $ca12a['0980']], 'la CA12A aussi, ligne 11');
		$this->assertEquals([0.0, 0.0], [$ca12a['0207-base'], $ca12a['0207']], 'hors de la ligne du taux');

		$ca3 = \vat\Ca3_2025Lib::compute($context, [], 2);

		$this->assertEquals(2000.0, $ca3['0981'], 'la CA3 porte la base en A2');
		$this->assertEquals(0.0, $ca3['0979'], 'et non en ventes');
		$this->assertEquals([2000.0, 400.0], [$ca3['0207-base'], $ca3['0207']], 'avec sa taxe sur la ligne de son taux');

	}

	/** Un bien qui n'a jamais ouvert droit à déduction sort sans taxe (décision 5) : ce n'est pas une livraison à soi-même. */
	public function testUntaxedWithdrawalIsNotASelfSupply(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->setIndividual($this->eFinancialYear());

		$eAsset = $this->createAsset(FALSE);
		AssetLib::disposeFromInput($eAsset, $this->input(['disposalReason' => Asset::WITHDRAWAL, 'vatRate' => '0']), sale: FALSE);

		// Sans build() : le 757 tient sa règle de son compte, hors champ au plan du décor, et le cas éprouvé est
		// celui d'un compte à la règle normale, où la sortie non taxée entre dans les déclarations.
		\journal\Operation::model()
			->whereAccountLabel('LIKE', \account\AccountSetting::PRODUCT_ASSET_VALUE_CLASS.'%')
			->whereDate(self::ENDED_DATE)
			->update(['vatRule' => \journal\Operation::VAT_STD]);

		$ca12 = \vat\Ca12_2024Lib::compute($this->getContext(self::ENDED_DATE, self::ENDED_DATE), [], 2);

		$this->assertEquals([0.0, 0.0], [$ca12['0980-base'], $ca12['0980']], 'la CA12 ne le déclare pas en livraison à soi-même');
		$this->assertEquals(2000.0, $ca12['0970-base'], 'il reste parmi les sorties d\'immobilisation non taxées');

	}

	public function testCashReceiptsDeclaresTheSheet(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset();

		$this->setRegime($this->eFinancialYear(), \financialYear\FinancialYear::CASH_RECEIPTS, TRUE);
		$this->setIndividual($this->eFinancialYear());

		AssetLib::disposeFromInput(AssetLib::getById($eAsset['id']), $this->input(['disposalReason' => Asset::WITHDRAWAL]), sale: FALSE);

		$context = $this->getContext(self::ENDED_DATE, self::ENDED_DATE);

		$ca12 = \vat\Ca12_2024Lib::compute($context, [], 2);

		$this->assertEquals([2000.0, 400.0], [$ca12['0980-base'], $ca12['0980']], 'au livre des recettes, la CA12 lit le retrait sur la fiche');
		$this->assertEquals([0.0, 0.0], [$ca12['0207-base'], $ca12['0207']], 'aucune écriture ne le porte sur la ligne du taux');

		$ca3 = \vat\Ca3_2025Lib::compute($context, [], 2);

		$this->assertEquals(2000.0, $ca3['0981'], 'la CA3 porte la base de la fiche en A2');
		$this->assertEquals(0.0, $ca3['0979'], 'et rien en ventes');
		$this->assertEquals([2000.0, 400.0], [$ca3['0207-base'], $ca3['0207']], 'et sa taxe sur la ligne du taux, qu\'aucune écriture n\'y met');

	}

	/** L'apport au livre des recettes se déclare depuis sa fiche, comme une cession (décision 14). */
	public function testCashReceiptsContributionDeclaresTheSheet(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset();

		$this->setRegime($this->eFinancialYear(), \financialYear\FinancialYear::CASH_RECEIPTS, TRUE);

		AssetLib::disposeFromInput(AssetLib::getById($eAsset['id']), $this->contributionInput(), sale: FALSE);

		$context = $this->getContext(self::ENDED_DATE, self::ENDED_DATE);

		$ca12 = \vat\Ca12_2024Lib::compute($context, [], 2);

		$this->assertEquals([2000.0, 400.0], [$ca12['0970-base'], $ca12['0970']], 'la CA12 lit l\'apport sur la fiche, en cession d\'immobilisation');
		$this->assertEquals([0.0, 0.0], [$ca12['0980-base'], $ca12['0980']], 'et non en livraison à soi-même');
		$this->assertEquals([0.0, 0.0], [$ca12['0207-base'], $ca12['0207']], 'aucune écriture ne le porte sur la ligne du taux');

		$ca12a = \vat\Ca12a_2025Lib::compute($context, [], 2);

		$this->assertEquals([2000.0, 400.0], [$ca12a['0970-base'], $ca12a['0970']], 'la CA12A aussi');

		$ca3 = \vat\Ca3_2025Lib::compute($context, [], 2);

		$this->assertEquals(2000.0, $ca3['0981'], 'la CA3 porte la base en A2');
		$this->assertEquals(0.0, $ca3['0979'], 'et rien en ventes');
		$this->assertEquals([2000.0, 400.0], [$ca3['0207-base'], $ca3['0207']], 'avec sa taxe sur la ligne du taux');

	}

	/**
	 * Une CA12 annuelle d'un exercice décalé couvre deux exercices : la tenue se lit sur celui de chaque
	 * sortie, jamais sur celui de la déclaration. Le retrait au livre des recettes compte par sa fiche, celui
	 * en comptabilité par son 757, chacun une fois.
	 */
	public function testDeclarationAcrossAChangeOfAccountingMode(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eFinancialYearNext = \financialYear\FinancialYearLib::getOpenFinancialYearByDate(self::NEXT_DATE);

		if($this->assertDecorPresent($eFinancialYearNext->notEmpty(), 'un exercice ouvert au '.self::NEXT_DATE.' sur la structure '.static::STRUCTURE) === FALSE) {
			return;
		}

		$eAssetBefore = $this->createAsset();
		$eAssetAfter = $this->createAsset();

		$this->setRegime($this->eFinancialYear(), \financialYear\FinancialYear::CASH_RECEIPTS, TRUE);
		$this->setIndividual($this->eFinancialYear());
		$this->setIndividual($eFinancialYearNext);

		AssetLib::disposeFromInput(AssetLib::getById($eAssetBefore['id']), $this->input(['disposalReason' => Asset::WITHDRAWAL]), sale: FALSE);

		AssetLib::disposeFromInput(AssetLib::getById($eAssetAfter['id']), $this->input(['disposalReason' => Asset::WITHDRAWAL, 'endedDate' => self::NEXT_DATE, 'amountSold' => '1000']), sale: FALSE);

		$ca12 = \vat\Ca12_2024Lib::compute($this->getContext(self::ENDED_DATE, self::NEXT_DATE), [], 2);

		$this->assertEquals([3000.0, 600.0], [$ca12['0980-base'], $ca12['0980']], 'les deux retraits, chacun une fois');
		$this->assertEquals([0.0, 0.0], [$ca12['0207-base'], $ca12['0207']], 'et aucun sur la ligne du taux');

	}

	/** La même bascule, un apport de chaque côté : la fiche au livre des recettes, le 757 en comptabilité, chacun une fois en 0970. */
	public function testContributionAcrossAChangeOfAccountingMode(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eFinancialYearNext = \financialYear\FinancialYearLib::getOpenFinancialYearByDate(self::NEXT_DATE);

		if($this->assertDecorPresent($eFinancialYearNext->notEmpty(), 'un exercice ouvert au '.self::NEXT_DATE.' sur la structure '.static::STRUCTURE) === FALSE) {
			return;
		}

		$eAssetBefore = $this->createAsset();
		$eAssetAfter = $this->createAsset();

		$this->setRegime($this->eFinancialYear(), \financialYear\FinancialYear::CASH_RECEIPTS, TRUE);

		AssetLib::disposeFromInput(AssetLib::getById($eAssetBefore['id']), $this->contributionInput(), sale: FALSE);

		// Les titres reçus entrent à l'actif à la date de l'apport, et une acquisition ne se date pas après le jour (`Asset::acquisitionDate`)
		$this->setClock('2027-04-01 12:00:00');
		AssetLib::disposeFromInput(AssetLib::getById($eAssetAfter['id']), $this->contributionInput(['endedDate' => self::NEXT_DATE, 'amountSold' => '1000']), sale: FALSE);

		$ca12 = \vat\Ca12_2024Lib::compute($this->getContext(self::ENDED_DATE, self::NEXT_DATE), [], 2);

		$this->assertEquals([3000.0, 600.0], [$ca12['0970-base'], $ca12['0970']], 'les deux apports, chacun une fois');
		$this->assertEquals([0.0, 0.0], [$ca12['0207-base'], $ca12['0207']], 'et aucun sur la ligne du taux');

	}

	private function contributionInput(array $values = []): array {

		return $this->input($values + [
			'disposalReason' => Asset::CONTRIBUTION,
			'titlesAccount' => \account\AccountSetting::PARTICIPATING_INTERESTS_CLASS,
		]);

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
