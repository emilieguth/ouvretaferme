<?php
namespace asset;

/**
 * Le reversement de la TVA antérieurement déduite, écrit dans la pièce de sortie d'une immobilisation :
 * 6352 au débit, 44552 au crédit (chantier cession-immo, lot L4, plan v3 du 13/10/2026).
 *
 * Le socle reçoit un montant et ne décide pas s'il est dû : c'est l'appelant qui le sait, le déclencheur
 * de l'immeuble vendu exonéré (lot L5). Les cas partent donc d'un montant donné, et d'un hash de sortie
 * tiré comme `dispose()` le tire.
 *
 * La taxe initiale, qui préremplit le champ du panneau Céder, se lit sur la pièce d'achat liée à la fiche :
 * les seules lignes de TVA déductible qui désignent une ligne rattachée à la fiche, jamais tout le groupe,
 * qui porte aussi la TVA des autres lignes de la facture.
 *
 * Décor : F1, exercice 2026 ouvert, plan agricole, qui porte le 44552 et le 6352 (`SaleFixtureTest`).
 *
 * Lancement : dev/test package=asset file=VatReversalWrite
 */
class VatReversalWriteTest extends SaleFixtureTest {

	private const REVERSAL = 123.45;

	public function testReversalIsWrittenInTheDisposalPiece(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset();
		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_ASSETS);

		AssetLib::writeVatReversal($eAsset, $this->eFinancialYear(), $hash, self::ENDED_DATE, self::REVERSAL, simulate: FALSE);

		$cOperation = $this->getByHash($hash);

		$this->assertEquals([
			['6352', \journal\Operation::DEBIT, self::REVERSAL],
			['44552', \journal\Operation::CREDIT, self::REVERSAL],
		], $this->flatten($cOperation), 'la charge contre la TVA à reverser, du montant reçu');

		$this->assertEquals([self::ENDED_DATE], array_values(array_unique($cOperation->getColumn('date'))), 'à la date de la sortie');
		$this->assertEquals([NULL, NULL], array_values($cOperation->makeArray(fn($eOperation) => $eOperation['paymentDate'])), 'sans règlement');
		$this->assertEquals([\journal\JournalSetting::JOURNAL_CODE_OD], array_values(array_unique($cOperation->getColumnCollection('journalCode')->getColumn('code'))), 'en opérations diverses, comme la sortie');

		$cOperationAsset = \journal\OperationAsset::model()
			->select(['operation', 'mode', 'amount'])
			->whereAsset($eAsset)
			->whereOperation('IN', $cOperation->getIds())
			->getCollection();

		$this->assertEquals(2, $cOperationAsset->count(), 'les deux lignes sont rattachées à la fiche');
		$this->assertEquals([\journal\OperationAsset::DISPOSAL], array_values(array_unique($cOperationAsset->getColumn('mode'))), 'en sortie, que la ligne 0600 lit');

	}

	public function testSimulationReturnsWhatTheWriteWrites(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset();
		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_ASSETS);

		$cOperationSimulated = AssetLib::writeVatReversal($eAsset, $this->eFinancialYear(), $hash, self::ENDED_DATE, self::REVERSAL, simulate: TRUE);

		$this->assertTrue($this->getByHash($hash)->empty(), 'la simulation n\'écrit rien');

		AssetLib::writeVatReversal($eAsset, $this->eFinancialYear(), $hash, self::ENDED_DATE, self::REVERSAL, simulate: FALSE);

		$this->assertEquals($this->flatten($this->getByHash($hash)), $this->flatten($cOperationSimulated), 'l\'aperçu montre les lignes que l\'écriture pose');

	}

	public function testNothingIsWrittenForZero(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset();
		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_ASSETS);

		$this->assertTrue(AssetLib::writeVatReversal($eAsset, $this->eFinancialYear(), $hash, self::ENDED_DATE, 0.0, simulate: TRUE)->empty(), 'rien à reverser, rien à montrer');

		AssetLib::writeVatReversal($eAsset, $this->eFinancialYear(), $hash, self::ENDED_DATE, 0.0, simulate: FALSE);

		$this->assertTrue($this->getByHash($hash)->empty(), 'ni à écrire');

	}

	public function testMissingAccountIsRefused(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eFinancialYear = $this->eFinancialYear();
		$eAsset = $this->createAsset();
		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_ASSETS);

		// Sans le Lib : le décor retire du plan de l'exercice un compte que la reprise y a posé
		// (migration/2026-10-13-comptabilite-comptes-44552-6352.md), pour éprouver un plan qui ne l'a pas reçu.
		// La transaction de la méthode le rend.
		\account\Account::model()
			->whereFinancialYear($eFinancialYear)
			->whereClass(\account\AccountSetting::VAT_DEDUCTED_TO_REVERSE_CLASS)
			->delete();
		\account\AccountLib::emptyCache($this->eStructure, $eFinancialYear);

		$refused = FALSE;

		try {
			AssetLib::writeVatReversal($eAsset, $eFinancialYear, $hash, self::ENDED_DATE, self::REVERSAL, simulate: FALSE);
		} catch(\NotExpectedAction) {
			$refused = TRUE;
		}

		\account\AccountLib::emptyCache($this->eStructure, $eFinancialYear);

		$this->assertTrue($refused, 'un plan sans 44552 refuse l\'écriture plutôt que d\'écrire une ligne sans compte');
		$this->assertTrue($this->getByHash($hash)->empty(), 'et rien n\'est écrit');

	}

	// ----- La taxe initiale -----

	public function testAcquisitionTaxReadsOnlyTheLinesOfTheAsset(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset(input: ['value' => 1200.0]);

		// Une facture de deux lignes : le bien (1 200 € HT, 240 € de TVA) et une fourniture (100 € HT, 20 € de TVA).
		$hash = \journal\OperationLib::generateHash();
		$eOperationAsset = $this->insertPurchaseLine('215', '21540000', 1200.0, $hash);
		$this->insertPurchaseLine('44562', '44562000', 240.0, $hash, $eOperationAsset);
		$eOperationCharge = $this->insertPurchaseLine('6063', '60630000', 100.0, $hash);
		$this->insertPurchaseLine('44566', '44566000', 20.0, $hash, $eOperationCharge);

		$this->attach($eOperationAsset, $eAsset, 1200.0);

		$this->assertEquals(240.0, AssetLib::getAcquisitionTax($this->getStructureComplete(), $eAsset), 'la TVA de la ligne du bien, sans celle de la fourniture du même groupe');

	}

	public function testAcquisitionTaxOfAKeptPartFollowsItsValue(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAssetOrigin = $this->createAsset(input: ['value' => 1200.0]);

		$hash = \journal\OperationLib::generateHash();
		$eOperationAsset = $this->insertPurchaseLine('215', '21540000', 1200.0, $hash);
		$this->insertPurchaseLine('44562', '44562000', 240.0, $hash, $eOperationAsset);

		$this->attach($eOperationAsset, $eAssetOrigin, 1200.0);

		$eAssetKept = $this->createAsset(input: ['value' => 300.0]);

		// Sans build() : `splitFrom` n'est posé que par la cession partielle (`disposePartially()`), qui n'est pas ce que le cas éprouve.
		Asset::model()->update($eAssetKept, ['splitFrom' => $eAssetOrigin]);

		$this->assertEquals(60.0, AssetLib::getAcquisitionTax($this->getStructureComplete(), AssetLib::getById($eAssetKept['id'])), 'la part conservée porte la taxe de sa valeur : 240 × 300 / 1 200');

	}

	public function testAcquisitionTaxOfALineSharedBetweenAssets(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAssetLand = $this->createAsset(input: ['value' => 25000.0]);
		$eAssetBuilding = $this->createAsset(input: ['value' => 10000.0]);

		// Une seule ligne de 35 000 € HT et 7 000 € de TVA, répartie entre le terrain et le bâtiment.
		$hash = \journal\OperationLib::generateHash();
		$eOperationLine = $this->insertPurchaseLine('213', '21310000', 35000.0, $hash);
		$this->insertPurchaseLine('44562', '44562000', 7000.0, $hash, $eOperationLine);

		$this->attach($eOperationLine, $eAssetLand, 25000.0);
		$this->attach($eOperationLine, $eAssetBuilding, 10000.0);

		$eStructure = $this->getStructureComplete();

		$this->assertEquals(2000.0, AssetLib::getAcquisitionTax($eStructure, $eAssetBuilding), 'le bâtiment ne porte que la TVA de sa part : 7 000 × 10 000 / 35 000');
		$this->assertEquals(5000.0, AssetLib::getAcquisitionTax($eStructure, $eAssetLand), 'le terrain, le reste : 7 000 × 25 000 / 35 000');

		$eAssetKept = $this->createAsset(input: ['value' => 4000.0]);

		// Sans build() : `splitFrom` n'est posé que par la cession partielle (`disposePartially()`), qui n'est pas ce que le cas éprouve.
		Asset::model()->update($eAssetKept, ['splitFrom' => $eAssetBuilding]);

		$this->assertEquals(800.0, AssetLib::getAcquisitionTax($eStructure, AssetLib::getById($eAssetKept['id'])), 'une part conservée du bâtiment se ramène à sa part de la ligne : 2 000 × 4 000 / 10 000');

	}

	public function testAcquisitionTaxWithoutLinkedPiece(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eStructure = $this->getStructureComplete();
		$standard = \product\ProductSetting::getVatRate($eStructure, \product\ProductSetting::getStandardVat($eStructure));

		$this->assertEquals(round(1200.0 * $standard / 100, 2), AssetLib::getAcquisitionTax($eStructure, $this->createAsset(TRUE, ['value' => 1200.0])), 'déduite sans pièce : la valeur au taux normal');
		$this->assertEquals(0.0, AssetLib::getAcquisitionTax($eStructure, $this->createAsset(NULL, ['value' => 1200.0])), 'inconnue sans pièce : 0');
		$this->assertEquals(0.0, AssetLib::getAcquisitionTax($eStructure, $this->createAsset(FALSE, ['value' => 1200.0])), 'non déduite : 0');

	}

	// ----- Outils -----

	/** La structure telle que la page la charge : le taux normal lit son pays. */
	private function getStructureComplete(): \structure\Structure {

		return \structure\Structure::model()->select(\structure\Structure::getSelection())->whereId(static::STRUCTURE)->get();

	}

	private function getByHash(string $hash): \Collection {

		return \journal\Operation::model()
			->select(['id', 'accountLabel', 'type', 'amount', 'date', 'paymentDate', 'journalCode' => ['code']])
			->whereHash($hash)
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

	private function insertPurchaseLine(string $accountNumber, string $accountLabel, float $amount, string $hash, \journal\Operation $eOperationLinked = new \journal\Operation()): \journal\Operation {

		$values = [
			'financialYear' => $this->eFinancialYear()['id'],
			'accountNumber' => $accountNumber,
			'accountLabel' => $accountLabel,
			'date' => '2026-02-15',
			'description' => 'Facture d\'achat du décor',
			'amount' => $amount,
			'type' => \journal\Operation::DEBIT,
			'hash' => $hash,
		];

		if($eOperationLinked->notEmpty()) {
			$values['operation'] = $eOperationLinked['id'];
		}

		return \journal\OperationLib::createFromValues($values);

	}

	private function attach(\journal\Operation $eOperation, Asset $eAsset, float $amount): void {

		// Sans AssetLib::attach() : il ajouterait le montant à la valeur de la fiche, que le décor pose lui-même.
		\journal\OperationAssetLib::create(new \journal\OperationAsset([
			'operation' => $eOperation,
			'asset' => $eAsset,
			'amount' => $amount,
			'mode' => \journal\OperationAsset::ADD,
		]));

	}

}
?>
