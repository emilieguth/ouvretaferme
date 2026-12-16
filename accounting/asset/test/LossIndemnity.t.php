<?php
namespace asset;

/**
 * L'indemnité d'assurance d'un bien détruit ou volé (chantier cession-immo, lot L6, plan v3 du 14/10/2026).
 *
 * Elle s'enregistre comme un prix de cession, au 757 et sans TVA, l'indemnité étant hors du champ de la taxe
 * (BOI-TVA-BASE-10-10-50 § 310). La plus-value se réalise à la date où l'assureur accorde l'indemnité
 * (BOI-BIC-PVMV-20-30-10 § 380), que la fiche garde dans `indemnityDate`, distincte de la date du sinistre où
 * l'amortissement s'arrête (`endedDate`). À l'engagement, le panneau Céder écrit le 462 / 757 à cette date ;
 * ailleurs, le 757 vient de l'opération bancaire et son rattachement demande la date, préremplie à celle de
 * l'écriture (décision 17). Au livre des recettes, la date de l'écriture se pose sans champ.
 *
 * Décor : F1, à l'engagement, assujettie, exercices 2026 et 2027 ouverts (`SaleFixtureTest::setUp()`). Une
 * fiche de 1 200 € au 21540000, en service au 01/01/2026, sinistrée le 30/06/2026.
 *
 * Lancement : dev/test package=asset file=LossIndemnity
 */
class LossIndemnityTest extends SaleFixtureTest {

	private const INDEMNITY_DATE = '2026-11-05';
	private const ENTRY_DATE = '2026-11-20';
	private const INDEMNITY = 500.0;

	private Asset $eAssetCashReceipts;

	// ----- À l'engagement, le panneau écrit l'indemnité -----

	public function testAccrualIndemnityIsWrittenAtTheAgreementDate(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset(input: ['description' => 'Tracteur sinistré']);

		AssetLib::disposeFromInput($eAsset, $this->lossInput(['indemnityDate' => self::INDEMNITY_DATE]), sale: FALSE);

		$cOperation = $this->getSaleOperations($eAsset);

		$this->assertEquals([
			['462', \journal\Operation::DEBIT, self::INDEMNITY],
			['757', \journal\Operation::CREDIT, self::INDEMNITY],
		], $this->flatten($cOperation), 'la créance sur l\'assureur contre l\'indemnité, sans TVA');

		$eOperationProduct = $this->findByClass($cOperation, '757');

		$this->assertEquals([self::INDEMNITY_DATE], array_values(array_unique($cOperation->getColumn('date'))), 'la pièce est datée de l\'accord de l\'assureur');
		$this->assertEquals([\journal\JournalSetting::JOURNAL_CODE_SELL], array_values(array_unique($cOperation->getColumnCollection('journalCode')->getColumn('code'))), 'au journal des ventes');
		$this->assertEquals(\journal\Operation::VAT_HC, $eOperationProduct['vatRule'], 'le 757 est hors du champ de la TVA');
		$this->assertEquals(0.0, (float)$eOperationProduct['vatRate'], 'à taux nul');

		$this->assertEquals([self::ENDED_DATE], $this->getDisposalDates($eAsset, '657'), 'la valeur nette comptable sort à la date du sinistre');

		$eAssetReloaded = AssetLib::getById($eAsset['id']);

		$this->assertEquals(Asset::SCRAPPED, $eAssetReloaded['status'], 'la fiche sort en rebut, comme aujourd\'hui (décision 4)');
		$this->assertEquals(self::ENDED_DATE, $eAssetReloaded['endedDate'], 'et garde la date du sinistre');
		$this->assertEquals(self::INDEMNITY_DATE, $eAssetReloaded['indemnityDate'], 'avec la date d\'accord');
		$this->assertEquals(self::INDEMNITY, (float)$eAssetReloaded['amountSold'], 'et l\'indemnité');

	}

	public function testAccrualIndemnityDateRefusals(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		// `dispose()` seul : le refus tombe avant sa transaction, alors que le rollBack() de `disposeFromInput()`
		// fermerait celle du test.
		$this->assertEquals(
			'asset\\Asset::indemnityDate.required',
			$this->getRefusal(fn() => AssetLib::dispose($this->createAsset(), $this->lossInput(), simulate: FALSE)),
			'une indemnité saisie demande sa date d\'accord'
		);

		$this->assertEquals(
			'asset\\Asset::indemnityDate.beforeEnded',
			$this->getRefusal(fn() => AssetLib::dispose($this->createAsset(), $this->lossInput(['indemnityDate' => '2026-06-01']), simulate: FALSE)),
			'l\'assureur n\'accorde pas une indemnité avant le sinistre'
		);

		$this->assertEquals(
			'asset\\Asset::indemnityDate.financialYear',
			$this->getRefusal(fn() => AssetLib::dispose($this->createAsset(), $this->lossInput(['indemnityDate' => '2028-02-10']), simulate: FALSE)),
			'la pièce ne s\'écrit que dans un exercice ouvert'
		);

	}

	public function testLossWithoutIndemnityWritesOnlyTheDisposal(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset();

		AssetLib::disposeFromInput($eAsset, $this->lossInput(['amountSold' => '', 'indemnityDate' => self::INDEMNITY_DATE]), sale: FALSE);

		$eAssetReloaded = AssetLib::getById($eAsset['id']);

		$this->assertTrue(AssetLib::getDisposalProducts($eAsset)->empty(), 'sans indemnité, aucun 757');
		$this->assertEquals([self::ENDED_DATE], $this->getDisposalDates($eAsset, '657'), 'la sortie seule est écrite');
		$this->assertEquals(NULL, $eAssetReloaded['indemnityDate'], 'et la date postée est écartée');

	}

	// ----- Hors engagement, le 757 vient de la banque -----

	public function testCashAccountingWritesNothingAtDisposal(): void {

		if($this->requireCashDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset();

		AssetLib::disposeFromInput($eAsset, $this->lossInput(['indemnityDate' => self::INDEMNITY_DATE]), sale: FALSE);

		$eAssetReloaded = AssetLib::getById($eAsset['id']);

		$this->assertTrue(AssetLib::getDisposalProducts($eAsset)->empty(), 'en trésorerie, la sortie n\'écrit pas l\'indemnité');
		$this->assertEquals(NULL, $eAssetReloaded['indemnityDate'], 'et ne garde pas de date d\'accord');
		$this->assertEquals(self::INDEMNITY, (float)$eAssetReloaded['amountSold'], 'mais l\'indemnité attendue');

		$this->attachFromPanel($eAssetReloaded, $this->insertProduct(800.0, self::ENTRY_DATE), ['indemnityDate' => self::INDEMNITY_DATE]);

		$eAssetAttached = AssetLib::getById($eAsset['id']);

		$this->assertEquals(self::INDEMNITY_DATE, $eAssetAttached['indemnityDate'], 'le rattachement du 757 pose la date d\'accord saisie');
		$this->assertEquals(800.0, (float)$eAssetAttached['amountSold'], 'et le montant du 757, qui fait foi');

	}

	public function testCashReceiptsTakesTheEntryDate(): void {

		if($this->requireCashReceiptsDecor() === FALSE) {
			return;
		}

		$eAsset = $this->eAssetCashReceipts;

		AssetLib::disposeFromInput($eAsset, $this->lossInput(), sale: FALSE);

		$this->assertTrue(AssetLib::getDisposalProducts($eAsset)->empty(), 'au livre des recettes, rien n\'est écrit à la sortie');

		$this->attachFromPanel(AssetLib::getById($eAsset['id']), $this->insertProduct(2500.0, self::ENTRY_DATE), ['indemnityDate' => self::INDEMNITY_DATE]);

		$eAssetAttached = AssetLib::getById($eAsset['id']);

		$this->assertEquals(self::ENTRY_DATE, $eAssetAttached['indemnityDate'], 'la date de l\'écriture se pose sans champ, aucune 2139 n\'y étant produite');
		$this->assertEquals(2500.0, (float)$eAssetAttached['amountSold'], 'avec le montant du 757');
		$this->assertFalse(AssetLib::isIndemnityDateAsked($eAssetAttached, self::ENTRY_DATE), 'et le rattachement ne montre pas le champ');

	}

	public function testNextYearIndemnityAttachesToTheDisposedSheet(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset();

		AssetLib::disposeFromInput($eAsset, $this->lossInput(['amountSold' => '']), sale: FALSE);

		$eFinancialYearNext = \financialYear\FinancialYearLib::getOpenFinancialYearByDate('2027-02-10');

		if($this->assertDecorPresent($eFinancialYearNext->notEmpty(), 'un exercice ouvert au 10/02/2027 sur la structure '.static::STRUCTURE) === FALSE) {
			return;
		}

		$this->attachFromPanel(AssetLib::getById($eAsset['id']), $this->insertProduct(700.0, '2027-02-10', $eFinancialYearNext), []);

		$eAssetAttached = AssetLib::getById($eAsset['id']);

		$this->assertEquals('2027-02-10', $eAssetAttached['indemnityDate'], 'la fiche sortie en 2026 reçoit l\'indemnité de 2027, à la date de l\'écriture faute d\'autre saisie');
		$this->assertEquals(700.0, (float)$eAssetAttached['amountSold'], 'et son montant');
		$this->assertEquals(self::ENDED_DATE, $eAssetAttached['endedDate'], 'sans changer la date du sinistre');

	}

	// ----- La ligne 757 de l'opération bancaire -----

	public function testLossSheetIsOfferedOutOfVatScope(): void {

		if($this->requireCashDecor() === FALSE) {
			return;
		}

		$eAssetLost = $this->createAsset(input: ['description' => 'Tracteur volé']);
		AssetLib::disposeFromInput($eAssetLost, $this->lossInput(), sale: FALSE);

		$eAssetOngoing = $this->createAsset(input: ['description' => 'Tracteur en service']);

		$cAsset = AssetLib::getForDisposalProduct($this->getStructure(), new \Search(['accountLabel' => '75700000', 'date' => self::ENTRY_DATE]));

		$eAssetLostOffered = $cAsset->find(fn($e) => $e->is($eAssetLost), limit: 1);
		$eAssetOngoingOffered = $cAsset->find(fn($e) => $e->is($eAssetOngoing), limit: 1);

		$this->assertTrue($eAssetLostOffered->notEmpty(), 'la fiche sinistrée est proposée sur le 757');
		$this->assertEquals(0.0, $eAssetLostOffered['saleVatRate'], 'à taux nul');
		$this->assertEquals(\journal\Operation::VAT_HC, $eAssetLostOffered['saleVatRule'], 'hors du champ de la TVA');
		$this->assertEquals(\journal\Operation::VAT_STD_COLLECTED, $eAssetOngoingOffered['saleVatRule'], 'une fiche en service garde la TVA collectée');

	}

	public function testBankGridAsksTheAgreementDate(): void {

		if($this->requireCashDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset();
		AssetLib::disposeFromInput($eAsset, $this->lossInput(['amountSold' => '1000']), sale: FALSE);

		$eOperation = $this->insertProduct(1200.0, self::ENTRY_DATE);

		$this->assertEquals([], $this->selectFromGrid($eOperation, $eAsset, ['indemnityDate' => [0 => self::INDEMNITY_DATE]]), 'la date d\'accord saisie passe');

		$eAssetAttached = AssetLib::getById($eAsset['id']);

		$this->assertEquals(self::INDEMNITY_DATE, $eAssetAttached['indemnityDate'], 'la fiche porte la date d\'accord saisie, et non celle de l\'écriture');
		$this->assertEquals(1200.0, (float)$eAssetAttached['amountSold'], 'et le montant du 757, au lieu de l\'indemnité estimée');

		$eAssetEmpty = $this->createAsset();
		AssetLib::disposeFromInput($eAssetEmpty, $this->lossInput(['amountSold' => '1000']), sale: FALSE);

		$this->assertEquals([], $this->selectFromGrid($this->insertProduct(1200.0, self::ENTRY_DATE), $eAssetEmpty, ['indemnityDate' => [0 => '']]), 'un champ vidé passe');
		$this->assertEquals(self::ENTRY_DATE, AssetLib::getById($eAssetEmpty['id'])['indemnityDate'], 'et reprend la date de l\'écriture, dont il se préremplit');

		$eAssetBefore = $this->createAsset();
		AssetLib::disposeFromInput($eAssetBefore, $this->lossInput(['amountSold' => '1000']), sale: FALSE);

		$this->assertEquals(
			[['asset\\Asset::indemnityDate.beforeEnded', 'indemnityDate[0]']],
			$this->selectFromGrid($this->insertProduct(1200.0, self::ENTRY_DATE), $eAssetBefore, ['indemnityDate' => [0 => '2026-06-01']]),
			'une date antérieure au sinistre est refusée sous le champ de la ligne'
		);
		$this->assertTrue(AssetLib::getDisposalProducts($eAssetBefore)->empty(), 'et le 757 ne se rattache pas');

	}

	/** La date ne se demande que pour une fiche sinistrée, et la pièce sous la grille se nomme alors d'après l'indemnité. */
	public function testBankGridNamesTheIndemnity(): void {

		if($this->requireCashDecor() === FALSE) {
			return;
		}

		$eAssetLost = $this->createAsset(input: ['description' => 'Tracteur volé']);
		AssetLib::disposeFromInput($eAssetLost, $this->lossInput(), sale: FALSE);

		$eAssetSold = $this->createAsset(input: ['description' => 'Tracteur vendu']);
		AssetLib::disposeFromInput($eAssetSold, $this->input(), sale: FALSE);

		$this->assertTrue(AssetLib::isIndemnityDateAsked(AssetLib::getById($eAssetLost['id']), self::ENTRY_DATE), 'la fiche sinistrée demande la date d\'accord');
		$this->assertFalse(AssetLib::isIndemnityDateAsked(AssetLib::getById($eAssetSold['id']), self::ENTRY_DATE), 'une fiche vendue ne la demande pas');

		$line = fn(Asset $eAsset) => ['accountLabel' => '75700000', 'asset' => (string)$eAsset['id'], 'type' => \journal\Operation::CREDIT, 'amount' => '1200'];
		$input = fn(array ...$lines) => [
			'accountLabel' => array_column($lines, 'accountLabel'),
			'asset' => array_column($lines, 'asset'),
			'type' => array_column($lines, 'type'),
			'amount' => array_column($lines, 'amount'),
		];

		$this->assertTrue(AssetLib::isIndemnityFromCashflowInput($this->eFinancialYear(), $input($line($eAssetLost))), 'le 757 d\'une fiche sinistrée est une indemnité');
		$this->assertFalse(AssetLib::isIndemnityFromCashflowInput($this->eFinancialYear(), $input($line($eAssetSold))), 'celui d\'une fiche vendue est une vente');
		$this->assertFalse(AssetLib::isIndemnityFromCashflowInput($this->eFinancialYear(), $input($line($eAssetLost), $line($eAssetSold))), 'une pièce qui mêle les deux reste une vente');
		$this->assertFalse(AssetLib::isIndemnityFromCashflowInput($this->eFinancialYear(), []), 'une grille sans 757 n\'est pas une indemnité');

		$operations = AssetLib::getSaleOperations($this->eFinancialYear(), self::INDEMNITY, NULL, 'Indemnité', FALSE, Asset::LOSS);

		$this->assertEquals([['512', \journal\Operation::DEBIT, self::INDEMNITY], ['757', \journal\Operation::CREDIT, self::INDEMNITY]], $this->flatten($operations['sale']), 'en trésorerie, le panneau montre la pièce à saisir depuis la banque, sans TVA');
		$this->assertTrue($operations['settlement']->empty(), 'sans règlement à suivre');

	}

	public function testAccrualPanelShowsTheIndemnityPiece(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$operations = AssetLib::getSaleOperations($this->eFinancialYear(), self::INDEMNITY, NULL, 'Indemnité', FALSE, Asset::LOSS);

		$this->assertEquals([['462', \journal\Operation::DEBIT, self::INDEMNITY], ['757', \journal\Operation::CREDIT, self::INDEMNITY]], $this->flatten($operations['sale']), 'à l\'engagement, la créance sur l\'assureur, sans TVA');
		$this->assertEquals([['512', \journal\Operation::DEBIT, self::INDEMNITY], ['462', \journal\Operation::CREDIT, self::INDEMNITY]], $this->flatten($operations['settlement']), 'puis son règlement depuis la banque');

	}

	// ----- Défaire le lien -----

	public function testUnlinkingKeepsTheDateAndTheAmount(): void {

		if($this->requireCashDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset();
		AssetLib::disposeFromInput($eAsset, $this->lossInput(['amountSold' => '1000']), sale: FALSE);

		$eOperation = $this->insertProduct(1200.0, self::ENTRY_DATE);
		$this->attachFromPanel(AssetLib::getById($eAsset['id']), $eOperation, ['indemnityDate' => self::INDEMNITY_DATE]);

		AssetLib::unattach($eOperation, AssetLib::getById($eAsset['id']));

		$eAssetUnattached = AssetLib::getById($eAsset['id']);

		$this->assertTrue(AssetLib::getDisposalProducts($eAsset)->empty(), 'le 757 est détaché');
		$this->assertEquals(self::INDEMNITY_DATE, $eAssetUnattached['indemnityDate'], 'la date d\'accord reste, saisie par l\'utilisateur');
		$this->assertEquals(1200.0, (float)$eAssetUnattached['amountSold'], 'comme le montant');

		$eOperationRewritten = $this->insertProduct(1200.0, self::ENTRY_DATE);
		$this->attachFromPanel(AssetLib::getById($eAsset['id']), $eOperationRewritten, ['indemnityDate' => self::INDEMNITY_DATE]);

		$eOperationRewritten['financialYear'] = $this->eFinancialYear();
		\journal\OperationAssetLib::deleteFormDriven($eOperationRewritten);

		$eAssetRewritten = AssetLib::getById($eAsset['id']);

		$this->assertEquals(self::INDEMNITY_DATE, $eAssetRewritten['indemnityDate'], 'la réécriture de la ligne garde la date');
		$this->assertEquals(1200.0, (float)$eAssetRewritten['amountSold'], 'et le montant');

		// La saisie au journal recrée le lien sans champ de date (`OperationLib`, `deleteFormDriven()` puis
		// `createFromSelection()`)
		$this->assertEquals([], $this->selectFromGrid($eOperationRewritten, $eAssetRewritten, []), 'la ligne réécrite au journal se rattache de nouveau');
		$this->assertEquals(self::INDEMNITY_DATE, AssetLib::getById($eAsset['id'])['indemnityDate'], 'sans remplacer la date d\'accord par celle de l\'écriture');

		$eOperationRewritten['financialYear'] = $this->eFinancialYear();
		\journal\OperationAssetLib::deleteFormDriven($eOperationRewritten);

		$this->attachFromPanel($eAssetRewritten, $this->insertProduct(900.0, self::ENTRY_DATE), ['indemnityDate' => self::INDEMNITY_DATE]);

		$this->assertEquals(900.0, (float)AssetLib::getById($eAsset['id'])['amountSold'], 'un nouveau 757 fixe le prix de nouveau');

	}

	// ----- Le contrôle de clôture -----

	public function testReconciliationRanksLossAtTheAgreementDate(): void {

		if($this->requireCashDecor() === FALSE) {
			return;
		}

		$eFinancialYearNext = \financialYear\FinancialYearLib::getOpenFinancialYearByDate('2027-02-10');

		if($this->assertDecorPresent($eFinancialYearNext->notEmpty(), 'un exercice ouvert au 10/02/2027 sur la structure '.static::STRUCTURE) === FALSE) {
			return;
		}

		$eAssetLost = $this->createAsset(input: ['description' => 'Tracteur sinistré']);
		AssetLib::disposeFromInput($eAssetLost, $this->lossInput(['amountSold' => '1000']), sale: FALSE);

		$eOperation = $this->insertProduct(1000.0, '2027-02-10', $eFinancialYearNext);
		$this->attachFromPanel(AssetLib::getById($eAssetLost['id']), $eOperation, ['indemnityDate' => '2027-01-15']);
		AssetLib::unattach($eOperation, AssetLib::getById($eAssetLost['id']));

		$eAssetSold = $this->createAsset(input: ['description' => 'Tracteur vendu']);
		AssetLib::disposeFromInput($eAssetSold, $this->input(), sale: FALSE);

		$orphans = fn(\financialYear\FinancialYear $eFinancialYear) => AssetLib::getDisposalReconciliation($eFinancialYear)['orphanAssets']->getIds();

		$this->assertTrue(in_array($eAssetLost['id'], $orphans($eFinancialYearNext)), 'le sinistre indemnisé en 2027 et sans 757 est relevé en 2027');
		$this->assertFalse(in_array($eAssetLost['id'], $orphans($this->eFinancialYear())), 'et non en 2026, année du sinistre');
		$this->assertTrue(in_array($eAssetSold['id'], $orphans($this->eFinancialYear())), 'une vente reste rangée à sa date de cession');
		$this->assertFalse(in_array($eAssetSold['id'], $orphans($eFinancialYearNext)), 'et n\'apparaît pas l\'année suivante');

	}

	// ----- Le décor -----

	private function lossInput(array $values = []): array {

		return $values + [
			'disposalReason' => Asset::LOSS,
			'endedDate' => self::ENDED_DATE,
			'amountSold' => (string)self::INDEMNITY,
		];

	}

	private function requireCashDecor(): bool {

		if($this->requireDecor() === FALSE) {
			return FALSE;
		}

		// Sans build() : le décor pose la tenue que le cas éprouve, sans passer par l'écran de l'exercice,
		// qui refuserait de la changer sur un exercice qui porte des écritures.
		\financialYear\FinancialYear::model()->update($this->eFinancialYear(), ['accountingType' => \financialYear\FinancialYear::CASH]);
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		return $this->assertTrue($this->eFinancialYear()->isCashAccounting(), 'l\'exercice du décor est passé en trésorerie');

	}

	/**
	 * La fiche se saisit avant, en comptabilité complète : au livre des recettes, son compte 21 ne passe pas le
	 * contrôle de cohérence de la saisie.
	 */
	private function requireCashReceiptsDecor(): bool {

		if($this->requireDecor() === FALSE) {
			return FALSE;
		}

		$this->eAssetCashReceipts = $this->createAsset();

		$this->setRegime($this->eFinancialYear(), \financialYear\FinancialYear::CASH_RECEIPTS, TRUE);

		return $this->assertTrue($this->eFinancialYear()->isCashReceipts(), 'l\'exercice du décor est passé au livre des recettes');

	}

	private function insertProduct(float $amount, string $date, \financialYear\FinancialYear $eFinancialYear = new \financialYear\FinancialYear()): \journal\Operation {

		$eOperation = new \journal\Operation([
			'financialYear' => $eFinancialYear->empty() ? $this->eFinancialYear() : $eFinancialYear,
			'accountNumber' => '757',
			'accountLabel' => \account\AccountLabelLib::pad('757'),
			'date' => $date,
			'description' => 'Indemnité d\'assurance du décor',
			'amount' => $amount,
			'type' => \journal\Operation::CREDIT,
			'vatRate' => 0.0,
			'vatRule' => \journal\Operation::VAT_HC,
			'hash' => \journal\OperationLib::generateHash(),
		]);

		// Hors build() : seule la saisie construit `vatRule`, et le cas pose la ligne qu'il éprouve sans passer
		// par la grille d'affectation. La transaction de la méthode emporte la ligne.
		$eOperation['occurredAt'] ??= $eOperation['date'];
		\journal\Operation::model()->insert($eOperation);

		return $eOperation;

	}

	/** Le rattachement du panneau, construit comme `doAttach` le construit. */
	private function attachFromPanel(Asset $eAsset, \journal\Operation $eOperation, array $input): void {

		$fw = new \FailWatch();

		$eOperationAsset = new \journal\OperationAsset();
		$eOperationAsset->build(['mode', 'asset', 'operation', 'amount'], [
			'mode' => \journal\OperationAsset::DISPOSAL,
			'asset' => $eAsset['id'],
			'operation' => $eOperation['id'],
			'amount' => (string)$eOperation['amount'],
		]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('rattachement du décor refusé : '.json_encode($fw->get())));

		AssetLib::attach($eOperationAsset, $input);

	}

	/**
	 * Le choix de la fiche dans la grille de l'opération bancaire, sur la ligne 0, comme `OperationLib` le fait.
	 *
	 * @return array<array{string, ?string}> les refus, avec le champ qui les porte
	 */
	private function selectFromGrid(\journal\Operation $eOperation, Asset $eAsset, array $input): array {

		$eOperation['financialYear'] = $this->eFinancialYear();

		$fw = new \FailWatch();

		\journal\OperationAssetLib::createFromSelection($eOperation, (string)$eAsset['id'], input: $input, index: 0);

		return array_map(fn(array $fail) => [$fail[0].'\\'.$fail[1], $fail[3]], $fw->get());

	}

	/** Les dates des écritures de sortie de la fiche sur une classe de compte. */
	private function getDisposalDates(Asset $eAsset, string $class): array {

		return array_values(array_unique(\journal\OperationAsset::model()
			->select(['operation' => ['date', 'accountLabel']])
			->whereAsset($eAsset)
			->whereMode(\journal\OperationAsset::DISPOSAL)
			->getCollection()
			->getColumnCollection('operation')
			->find(fn($e) => \account\AccountLabelLib::isFromClass($e['accountLabel'], $class))
			->getColumn('date')));

	}

}
?>
