<?php
namespace asset;

/**
 * La vente d'une immobilisation en trésorerie (chantier cession-immo, lot L2, plan du 09/10/2026).
 *
 * L'exploitant agricole est taxé à l'encaissement (article 298 bis du CGI, puis article L. 255-8 du CIBS) :
 * sa vente se saisit depuis l'opération bancaire, et le choix de la fiche sur la ligne 757 en préremplit la
 * TVA. Il en sort par l'option pour les débits ou par un bien affecté à l'activité non agricole : la TVA est
 * alors due à la livraison (article L. 214-2 du CIBS), et la vente s'écrit depuis le panneau Céder, à la date
 * de cession, comme à l'engagement. L'option vaut pour toute cession datée d'avant le 1er janvier 2027
 * (article 77 de l'annexe III au CGI), et ensuite pour celle d'un incorporel seulement, une prestation de
 * services (L. 255-8, troisième alinéa).
 *
 * Décor : F1, exercice 2026 ouvert et assujetti, passé en trésorerie dans la transaction de chaque cas
 * (`setCashAccounting()`), TVA exigible sur les débits sauf quand le cas la repose.
 *
 * Lancement : dev/test package=asset file=SaleOnDelivery
 */
class SaleOnDeliveryTest extends SaleFixtureTest {

	private const SETTLEMENT_DATE = '2026-07-15';
	private const RECEIPT_DATE = '2026-07-10';

	private Asset $eAssetCashReceipts;

	// ----- La TVA due à la livraison : le panneau Céder écrit la vente -----

	public function testDebitsWriteTheSaleAtTheDisposalDate(): void {

		if($this->requireCashDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset();

		$this->assertTrue($this->acceptSaleOnDisposal($eAsset, self::ENDED_DATE), 'aux débits, le panneau Céder propose la vente en trésorerie');

		AssetLib::disposeFromInput($eAsset, $this->input(), sale: TRUE);

		$cOperation = $this->getSaleOperations($eAsset);

		$this->assertEquals([
			['462', \journal\Operation::DEBIT, 2400.0],
			['757', \journal\Operation::CREDIT, 2000.0],
			['44571', \journal\Operation::CREDIT, 400.0],
		], $this->flatten($cOperation), 'la créance TTC contre le prix HT et la TVA collectée, jamais au 44588');

		$this->assertEquals([self::ENDED_DATE], array_values(array_unique($cOperation->getColumn('date'))), 'la pièce est datée de la cession');
		$this->assertEquals([\journal\JournalSetting::JOURNAL_CODE_SELL], array_values(array_unique($cOperation->getColumnCollection('journalCode')->getColumn('code'))), 'au journal des ventes');
		$this->assertEquals($this->findByClass($cOperation, '757')['id'], $this->findByClass($cOperation, '44571')['operation']['id'], 'le 44571 désigne le 757, que la CA12 lit pour l\'isoler');

		// Le règlement que la banque écrira : 512 contre 462, sans produit ni TVA
		$this->insertOperation('512', 2400.0, \journal\Operation::DEBIT, self::SETTLEMENT_DATE);
		$this->insertOperation('462', 2400.0, \journal\Operation::CREDIT, self::SETTLEMENT_DATE);

		$this->assertEquals([2000.0, 400.0], $this->getCa12Disposal(self::ENDED_DATE), 'la CA12 porte la cession dans le mois de la livraison');
		$this->assertEquals([0.0, 0.0], $this->getCa12Disposal(self::SETTLEMENT_DATE), 'et rien dans celui du règlement');

	}

	public function testAncillaryAssetWritesTheSaleAtTheDisposalDate(): void {

		if($this->requireCashDecor() === FALSE) {
			return;
		}

		$this->setVatChargeability(\structure\Configuration::CASH);

		$eAsset = $this->createAsset();

		$this->assertFalse($this->acceptSaleOnDisposal($eAsset, self::ENDED_DATE), 'sans affectation, aux encaissements, la vente attend l\'opération bancaire');

		$this->affectToAncillary($eAsset, $this->eFinancialYear());

		$this->assertTrue($this->acceptSaleOnDisposal($eAsset, self::ENDED_DATE), 'affecté au non agricole, même pour une part, le bien se vend depuis le panneau Céder');

		AssetLib::disposeFromInput($eAsset, $this->input(), sale: TRUE);

		$this->assertEquals([
			['462', \journal\Operation::DEBIT, 2400.0],
			['757', \journal\Operation::CREDIT, 2000.0],
			['44571', \journal\Operation::CREDIT, 400.0],
		], $this->flatten($this->getSaleOperations($eAsset)), 'la même pièce qu\'aux débits');

	}

	// ----- La TVA due à l'encaissement : la vente se saisit depuis l'opération bancaire -----

	public function testCashChargeabilityLeavesTheSaleToTheBank(): void {

		if($this->requireCashDecor() === FALSE) {
			return;
		}

		$this->setVatChargeability(\structure\Configuration::CASH);

		$eAsset = $this->createAsset();

		AssetLib::disposeFromInput($eAsset, $this->input(), sale: FALSE);

		$eAssetSold = AssetLib::getById($eAsset['id']);

		$this->assertEquals(\NotExpectedAction::class, $this->getRefusal(fn() => AssetLib::writeSale($eAssetSold)), 'la fiche n\'écrit pas la vente');

		$cAsset = AssetLib::getForDisposalProduct($this->getStructure(), new \Search(['accountLabel' => '75700000']));

		$eAssetProposed = $cAsset->find(fn($e) => $e->is($eAsset), limit: 1, default: new Asset());

		if($this->assertTrue($eAssetProposed->notEmpty(), 'la fiche sortie se propose sur la ligne 757') === FALSE) {
			return;
		}

		$this->assertEquals(self::VAT_RATE, $eAssetProposed['saleVatRate'], 'avec le taux dont la ligne se préremplit');

		$eCashflow = new \bank\Cashflow(['account' => new \bank\BankAccount(['accountNumber' => '5121'])]);

		$cOperation = AssetLib::getSaleFromCashflowInput($eCashflow, $this->eFinancialYear(), [
			'accountLabel' => [0 => '75700000', 1 => '62600000'],
			'asset' => [0 => (string)$eAsset['id'], 1 => ''],
			'type' => [0 => \journal\Operation::CREDIT, 1 => \journal\Operation::DEBIT],
			'amount' => [0 => '2000', 1 => '12'],
			'vatValue' => [0 => '399.99', 1 => '0'],
			'vatRule' => [0 => \journal\Operation::VAT_STD_COLLECTED, 1 => \journal\Operation::VAT_STD],
			'date' => [0 => self::SETTLEMENT_DATE, 1 => self::SETTLEMENT_DATE],
			'description' => [0 => 'Vente tracteur', 1 => 'Frais'],
		]);

		$this->assertEquals([
			['5121', \journal\Operation::DEBIT, 2399.99],
			['757', \journal\Operation::CREDIT, 2000.0],
			['44571', \journal\Operation::CREDIT, 399.99],
		], $this->flatten($cOperation), 'la pièce montrée sous la grille reprend les montants saisis, sur le compte de la banque, et ignore les autres lignes');

	}

	/** La fiche prend le taux du 757 qui la vend, que la cession suive l'encaissement ou le précède. */
	public function testCashSaleTakesItsRateFromTheProduct(): void {

		if($this->requireCashDecor() === FALSE) {
			return;
		}

		$this->setVatChargeability(\structure\Configuration::CASH);

		$eAssetBefore = $this->createAsset(input: ['description' => 'Vendu puis sorti']);
		$this->attachProduct($eAssetBefore, $this->insertOperation('757', 2000.0, \journal\Operation::CREDIT, self::RECEIPT_DATE, 10.0));

		AssetLib::disposeFromInput($eAssetBefore, $this->input(['endedDate' => self::SETTLEMENT_DATE]), sale: FALSE);

		$this->assertEquals(10.0, AssetLib::getById($eAssetBefore['id'])['vatRate'], 'encaissée d\'abord, la cession reprend le taux du 757');

		$eAssetAfter = $this->createAsset(input: ['description' => 'Sorti puis vendu']);

		AssetLib::disposeFromInput($eAssetAfter, $this->input(), sale: FALSE);

		$this->assertEquals(NULL, AssetLib::getById($eAssetAfter['id'])['vatRate'], 'sortie d\'abord, la fiche n\'a pas encore de taux');

		$this->attachProduct(AssetLib::getById($eAssetAfter['id']), $this->insertOperation('757', 2000.0, \journal\Operation::CREDIT, self::SETTLEMENT_DATE, 10.0));

		$this->assertEquals(10.0, AssetLib::getById($eAssetAfter['id'])['vatRate'], 'le rattachement du 757 lui donne le sien');

	}

	public function testUnregisteredStructureHasNoSaleRate(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAssetRegistered = $this->createAsset();
		$this->attachProduct($eAssetRegistered, $this->insertOperation('757', 2000.0, \journal\Operation::CREDIT, self::ENDED_DATE, 10.0));

		AssetLib::disposeFromInput(AssetLib::getById($eAssetRegistered['id']), $this->input(), sale: FALSE);

		$this->assertEquals(10.0, AssetLib::getById($eAssetRegistered['id'])['vatRate'], 'à l\'engagement, la vente déjà au journal donne son taux à la fiche, même sans écrire la vente');

		$eStructure = \structure\Structure::getConnected();
		$hasVatDecor = $eStructure->conf()['hasVat'];

		try {

			// Sans build() : le décor pose l'assujettissement que le cas éprouve, sans passer par l'écran des
			// réglages. L'historique de `hasVat` est effacé par `AccountingTest::setUp()`.
			\structure\Configuration::model()
				->whereStructure($this->eStructure)
				->update(['hasVat' => FALSE]);

			$eStructure->conf()['hasVat'] = FALSE;

			$eAsset = $this->createAsset();
			$this->attachProduct($eAsset, $this->insertOperation('757', 2000.0, \journal\Operation::CREDIT, self::ENDED_DATE));

			AssetLib::disposeFromInput(AssetLib::getById($eAsset['id']), $this->input(), sale: FALSE);

			$this->assertEquals(NULL, AssetLib::getById($eAsset['id'])['vatRate'], 'non assujettie, la fiche n\'a pas de taux de vente, pas même zéro');

		} finally {
			$eStructure->conf()['hasVat'] = $hasVatDecor;
		}

	}

	// ----- Un seul produit par fiche -----

	public function testASecondProductIsRefused(): void {

		if($this->requireCashDecor() === FALSE) {
			return;
		}

		$this->setVatChargeability(\structure\Configuration::CASH);

		$eAsset = $this->createAsset();
		$this->attachProduct($eAsset, $this->insertOperation('757', 2000.0, \journal\Operation::CREDIT, self::RECEIPT_DATE));

		$cAsset = AssetLib::getForDisposalProduct($this->getStructure(), new \Search(['accountLabel' => '75700000']));

		$this->assertFalse(in_array($eAsset['id'], $cAsset->getIds()), 'la fiche déjà vendue au journal sort de la liste');

		$eOperationSecond = $this->insertOperation('757', 500.0, \journal\Operation::CREDIT, self::SETTLEMENT_DATE);

		$this->assertEquals(['OperationAsset::operation.alreadySold'], $this->getAttachErrors($eAsset, $eOperationSecond), 'et le panneau de rattachement la refuse au POST');

		// Le mode se poste : un produit sur un autre compte de la classe 7 compterait comme le second
		$eOperationOther = $this->insertOperation('775', 500.0, \journal\Operation::CREDIT, self::SETTLEMENT_DATE);

		$this->assertEquals(['OperationAsset::operation.alreadySold'], $this->getAttachErrors($eAsset, $eOperationOther), 'y compris hors du 757');

	}

	/** Le POST forgé de la revue de sécurité du lot (réserve R1), composé comme `doAttach` le compose. */
	public function testAForgedAttachPostKeepsItsOperationAndItsAccount(): void {

		if($this->requireCashDecor() === FALSE) {
			return;
		}

		$this->setVatChargeability(\structure\Configuration::CASH);

		$eAsset = $this->createAsset();
		$this->attachProduct($eAsset, $this->insertOperation('757', 2000.0, \journal\Operation::CREDIT, self::RECEIPT_DATE));

		$eOperationValidated = $this->insertOperation('2154', 500.0, \journal\Operation::DEBIT, self::SETTLEMENT_DATE);
		$eOperationForged = $this->insertOperation('701', 500.0, \journal\Operation::CREDIT, self::SETTLEMENT_DATE);

		$input = \journal\OperationAssetLib::getAttachInput($eOperationValidated, [
			'operation' => $eOperationForged['id'],
			'mode' => \journal\OperationAsset::DISPOSAL,
			'asset' => $eAsset['id'],
			'amount' => '500',
		]);

		$this->assertEquals($eOperationValidated['id'], $input['operation'], 'le lien porte sur l\'écriture que la page a validée, pas sur celle du POST');
		$this->assertEquals(NULL, $input['mode'], 'et le mode d\'une immobilisation ne devient pas une cession');

		$fw = new \FailWatch();

		new \journal\OperationAsset()->build(['mode', 'asset', 'operation', 'amount'], $input);

		$this->assertEquals(['OperationAsset::mode.check'], array_map(fn(array $fail) => $fail[1], $fw->get()), 'le rattachement est refusé');

		$eOperationProduct = $this->insertOperation('757', 500.0, \journal\Operation::CREDIT, self::SETTLEMENT_DATE);

		$this->assertEquals(\journal\OperationAsset::DISPOSAL, \journal\OperationAssetLib::getAttachInput($eOperationProduct, ['mode' => \journal\OperationAsset::ADD])['mode'], 'sur un produit de cession, le compte décide du mode');
		$this->assertEquals(\journal\OperationAsset::MATCH, \journal\OperationAssetLib::getAttachInput($eOperationValidated, ['mode' => \journal\OperationAsset::MATCH])['mode'], 'ailleurs, le formulaire choisit la justification');

	}

	public function testDeliveryChargeableSoldAssetIsWrittenFromItsSheet(): void {

		if($this->requireCashDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset();

		AssetLib::disposeFromInput($eAsset, $this->input(), sale: FALSE);

		$cAsset = AssetLib::getForDisposalProduct($this->getStructure(), new \Search(['accountLabel' => '75700000']));

		$this->assertFalse(in_array($eAsset['id'], $cAsset->getIds()), 'aux débits, la fiche sortie sans vente ne se vend pas depuis la banque');

		$eOperation = $this->insertOperation('757', 2000.0, \journal\Operation::CREDIT, self::SETTLEMENT_DATE);

		$this->assertEquals(['OperationAsset::operation.saleOnDelivery'], $this->getAttachErrors(AssetLib::getById($eAsset['id']), $eOperation), 'ni par le panneau de rattachement');

		$eAssetSold = AssetLib::getById($eAsset['id']);
		AssetLib::prepareSale($eAssetSold, AssetLib::getDisposalFinancialYear($eAssetSold));

		$this->assertTrue($eAssetSold->acceptSale(), 'la fiche propose d\'écrire sa vente, à la date de cession');

	}

	/** La vente d'un 27x est exonérée, sa TVA n'est donc pas due à la livraison, même aux débits : elle se saisit depuis la banque, au 7671. */
	public function testFinancialAssetSoldOnDeliveryKeepsItsProductPath(): void {

		if($this->requireCashDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset(acquisitionVat: NULL, input: [
			'accountNumber' => '271',
			'accountLabel' => '27100000',
			'description' => 'Parts sociales vendues',
			'economicMode' => Asset::WITHOUT,
			'fiscalMode' => Asset::WITHOUT,
			'economicDuration' => NULL,
			'fiscalDuration' => NULL,
		]);

		AssetLib::disposeFromInput($eAsset, $this->input(), sale: FALSE);

		$eAssetSold = AssetLib::getById($eAsset['id']);
		AssetLib::prepareSale($eAssetSold, AssetLib::getDisposalFinancialYear($eAssetSold));

		$this->assertFalse($eAssetSold->acceptSale(), 'le décor est une fiche sortie sans bouton de vente');

		$cAsset = AssetLib::getForDisposalProduct($this->getStructure(), new \Search(['accountLabel' => '76710000']));

		$this->assertTrue(in_array($eAsset['id'], $cAsset->getIds()), 'aux débits, elle reste dans la liste du produit de cession');

		$eOperation = $this->insertOperation('7671', 2000.0, \journal\Operation::CREDIT, self::SETTLEMENT_DATE);

		$this->assertEquals([], $this->getAttachErrors(AssetLib::getById($eAsset['id']), $eOperation), 'et le panneau de rattachement l\'accepte');

		$fw = new \FailWatch();

		\journal\OperationAssetLib::createFromSelection($eOperation, (string)$eAsset['id']);

		$this->assertEquals([], $fw->get(), 'comme la saisie de l\'écriture');

	}

	public function testClosedDisposalYearLeavesTheSaleToTheBank(): void {

		if($this->requireCashDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset();

		AssetLib::disposeFromInput($eAsset, $this->input(), sale: FALSE);

		$eOperation = $this->insertOperation('757', 2000.0, \journal\Operation::CREDIT, self::SETTLEMENT_DATE);

		// Sans build() : le décor clôt l'exercice de la cession sans dérouler la clôture, que le cas ne lit
		// pas, et que ses contrôles refuseraient sur un exercice en cours.
		\financialYear\FinancialYear::model()->update($this->eFinancialYear(), ['status' => \financialYear\FinancialYear::CLOSE, 'closeDate' => '2026-12-31']);

		$cAsset = AssetLib::getForDisposalProduct($this->getStructure(), new \Search(['accountLabel' => '75700000']));

		$this->assertTrue(in_array($eAsset['id'], $cAsset->getIds()), 'aux débits, l\'exercice de la cession clos, la fiche se vend de nouveau depuis la banque');
		$this->assertEquals([], $this->getAttachErrors(AssetLib::getById($eAsset['id']), $eOperation), 'et le panneau de rattachement l\'accepte');

	}

	public function testRewritingTheSaleProductKeepsItsAsset(): void {

		if($this->requireCashDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset();

		AssetLib::disposeFromInput($eAsset, $this->input(), sale: TRUE);

		$eOperation = $this->findByClass($this->getSaleOperations($eAsset), '757');

		// Ce que fait la modification de l'écriture quand le formulaire reposte son champ Immobilisation,
		// sur la ligne que `prepareOperations()` porte avec son exercice
		$eOperation['financialYear'] = $this->eFinancialYear();
		$fw = new \FailWatch();

		$cOperationAssetReplaced = \journal\OperationAssetLib::deleteFormDriven($eOperation);
		\journal\OperationAssetLib::createFromSelection($eOperation, (string)$eAsset['id'], $cOperationAssetReplaced);

		$this->assertEquals([], $fw->get(), 'la vente écrite à la cession reste modifiable');
		$this->assertEquals([$eOperation['id']], AssetLib::getDisposalProducts($eAsset)->getIds(), 'et garde sa fiche');

	}

	// ----- La date de cession bornée par l'encaissement -----

	public function testDisposalCannotPrecedeTheReceiptOnDelivery(): void {

		if($this->requireCashDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset();
		$this->attachProduct($eAsset, $this->insertOperation('757', 2000.0, \journal\Operation::CREDIT, self::RECEIPT_DATE));

		// Par build() seul : le refus de disposeFromInput() passe par un rollBack() qui refermerait la
		// transaction de la méthode (`SaleRollBackTest`)
		$this->assertEquals(['Asset::endedDate.beforeSale'], $this->getDisposalErrors($eAsset, self::ENDED_DATE), 'aux débits, la cession datée avant l\'encaissement est refusée');
		$this->assertEquals([], $this->getDisposalErrors($eAsset, self::RECEIPT_DATE), 'datée de l\'encaissement, elle passe');

		$fw = new \FailWatch();

		AssetLib::getById($eAsset['id'])->build(['disposalReason', 'endedDate'], $this->input(['endedDate' => self::ENDED_DATE]));

		$this->assertTrue(str_contains($fw->format()[0][1], \util\DateUi::numeric(self::RECEIPT_DATE)), 'le refus nomme le jour de l\'encaissement');

	}

	/** Les bornes que le panneau Céder pose sur la date, quand l'encaissement la borne. */
	public function testEndedDateRangeFollowsTheReceiptYear(): void {

		$eFinancialYearConsulted = new \financialYear\FinancialYear(['startDate' => '2025-09-01', 'endDate' => '2026-08-31']);
		$eFinancialYearSold = new \financialYear\FinancialYear(['startDate' => '2026-09-01', 'endDate' => '2027-08-31']);

		$this->assertEquals(['2026-03-10', '2026-08-31'], AssetLib::getEndedDateRange($eFinancialYearConsulted, $eFinancialYearConsulted, '2026-03-10'), 'encaissée sur l\'exercice consulté, la cession va de l\'encaissement à sa clôture');
		$this->assertEquals(['2026-09-15', '2027-08-31'], AssetLib::getEndedDateRange($eFinancialYearConsulted, $eFinancialYearSold, '2026-09-15'), 'encaissée sur l\'exercice suivant, elle se borne sur lui, sans plage vide');
		$this->assertEquals(['2025-09-01', '2026-08-31'], AssetLib::getEndedDateRange($eFinancialYearConsulted, new \financialYear\FinancialYear(['startDate' => '2024-09-01', 'endDate' => '2025-08-31']), '2025-06-01'), 'encaissée avant l\'exercice consulté, l\'ouverture de celui-ci reste le minimum');

	}

	/**
	 * Le produit déjà au journal, le panneau Céder s'ouvre sur la vente. Son état se rend côté serveur :
	 * un rappel au rendu qui le poserait lit le bouton, que le pied du panneau ne porte pas encore, le
	 * corps se peignant avant lui (`Lime.Panel.paint()`). L'exception arrêtait alors la peinture du pied,
	 * et le panneau s'ouvrait sans bouton.
	 */
	public function testDisposePanelOpensOnTheSaleAlreadyBooked(): void {

		if($this->requireCashDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset();
		$this->attachProduct($eAsset, $this->insertOperation('757', 2000.0, \journal\Operation::CREDIT, self::RECEIPT_DATE));

		$eAsset = AssetLib::getById($eAsset['id']);
		$this->setDisposalReasons($eAsset);
		AssetLib::prepareSummary($eAsset, AssetLib::getDisposalFinancialYear($eAsset));

		$panel = new RegisterUi()->dispose(
			$this->getStructure(),
			$eAsset,
			FALSE,
			self::RECEIPT_DATE,
			AssetLib::getDisposalProducts($eAsset),
			dateSoldMin: self::RECEIPT_DATE,
			endedDateRange: [self::RECEIPT_DATE, $this->eFinancialYear()['endDate']]
		);

		$this->assertEquals(0, preg_match('/onrender="[^"]*onchangeStatus/', $panel->body), 'aucun rappel au rendu ne lit le pied du panneau');
		$this->assertTrue(str_contains($panel->footer, 'id="submit-dispose-asset"'), 'le pied porte son bouton');
		$this->assertEquals(1, preg_match('/<option[^>]*value="'.Asset::SALE.'"[^>]*selected/', $panel->body), 'le motif part sur la vente');
		$this->assertEquals(0, preg_match('/data-wrapper="amountSold" class="[^"]*\bhide\b/', $panel->body), 'et le champ du prix est affiché');

	}

	/**
	 * La pesée du panneau Céder suit le régime de l'exercice : le livre des recettes n'a pas de bilan. La vente
	 * ne s'y inscrit que sur le oui de l'écriture de vente.
	 */
	public function testDisposePanelFollowsTheRegime(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		// La fiche se saisit à l'engagement, comme dans les autres cas : au livre des recettes, la saisie refuse le compte du décor (Asset::accountLabel.consistency)
		$eAsset = $this->createAsset();
		$this->setDisposalReasons($eAsset);
		AssetLib::prepareSummary($eAsset, AssetLib::getDisposalFinancialYear($eAsset));
		// Comme la page du panneau (`asset/page/index.p.php`), dont le résumé lit la TVA de l'acquisition
		AssetLib::prepareValueVat($this->getStructure(), $eAsset);

		$panel = new RegisterUi()->dispose($this->getStructure(), $eAsset, TRUE, self::ENDED_DATE);

		$this->assertTrue(str_contains($panel->body, 'name="saleOperation"'), 'l\'écriture de vente est proposée');
		$this->assertFalse(str_contains($panel->body, 'class="form-info field-toggle"'), 'à l\'engagement, la vente va au journal');

		$bodyAccrual = $this->getDisposeBodyComparable($eAsset);

		$this->assertEquals($bodyAccrual, $this->getDisposeBodyComparable($eAsset), 'deux rendus au même régime sont identiques');

		$this->setRegime($this->eFinancialYear(), \financialYear\FinancialYear::CASH_RECEIPTS, FALSE);
		$this->setDisposalReasons($eAsset);

		$this->assertTrue($this->getStructure()['eFinancialYear']->isCashReceipts(), 'le panneau se rend au livre des recettes');
		$this->assertDiffer($bodyAccrual, $this->getDisposeBodyComparable($eAsset), 'et sa pesée n\'est plus celle de l\'engagement');

		$panel = new RegisterUi()->dispose($this->getStructure(), $eAsset, FALSE, self::ENDED_DATE);

		$this->assertFalse(str_contains($panel->body, 'class="form-info field-toggle"'), 'sans écriture de vente proposée, rien ne s\'inscrit');

		// Une vente dont la TVA est due à la livraison s'écrit à la cession, au livre des recettes comme ailleurs
		$panel = new RegisterUi()->dispose($this->getStructure(), $eAsset, TRUE, self::ENDED_DATE);

		$this->assertTrue(str_contains($panel->body, 'class="form-info field-toggle"'), 'la vente s\'inscrit au livre, sur oui seulement');

	}

	/** Le corps du panneau Céder sans écriture de vente, sans les identifiants que chaque rendu tire au hasard (`uniqid()`). */
	private function getDisposeBodyComparable(Asset $eAsset): string {

		return preg_replace('/[0-9a-f]{13,}/', '', new RegisterUi()->dispose($this->getStructure(), $eAsset, FALSE, self::ENDED_DATE)->body);

	}

	/** Au livre des recettes, la fiche d'un bien vendu ne dit ni sa valeur nette ni sa plus- ou moins-value, que le livre ne tient pas. */
	public function testSummaryAtCashReceiptsWithoutNetValue(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset();

		AssetLib::disposeFromInput($eAsset, $this->input(), sale: FALSE);

		$eAssetSold = AssetLib::getById($eAsset['id']);
		AssetLib::prepareSummary($eAssetSold, AssetLib::getDisposalFinancialYear($eAssetSold));

		$this->assertFalse($eAssetSold['isDisposedAtCashReceipts'], 'à l\'engagement, la fiche dit sa valeur nette');
		$this->assertTrue($eAssetSold['disposalResult'] !== NULL, 'et son résultat de cession');

		$hAccrual = AssetUi::getSummary($this->getStructure(), $eAssetSold);

		$this->setRegime($this->eFinancialYear(), \financialYear\FinancialYear::CASH_RECEIPTS, FALSE);

		// La tenue se lit sur l'exercice de sortie, que la page relit à chaque affichage
		AssetLib::prepareSummary($eAssetSold, AssetLib::getDisposalFinancialYear($eAssetSold));

		$this->assertTrue($eAssetSold['isDisposedAtCashReceipts'], 'au livre des recettes, la fiche se lit sans valeur nette ni résultat de cession');

		// La fiche au livre lit aussi ce que la page pose pour la TVA de l'acquisition (`asset/page/index.p.php`)
		AssetLib::prepareValueVat($this->getStructure(), $eAssetSold);

		$h = AssetUi::getSummary($this->getStructure(), $eAssetSold);

		$this->assertTrue(str_contains($h, \util\TextUi::money($eAssetSold['amountSold'])), 'le prix reste');
		$this->assertDiffer($hAccrual, $h, 'et la fiche n\'est plus celle de l\'engagement');

	}

	/** La date de la ligne bancaire vidée le temps de la saisie : la pièce se rend encore, sans colonne Date. */
	public function testSaleFromCashflowRendersWhileTheDateIsEmpty(): void {

		$cOperation = new \Collection([
			new \journal\Operation(['date' => NULL, 'accountLabel' => '75700000', 'description' => 'Vente', 'type' => \journal\Operation::CREDIT, 'amount' => 2000.0]),
			new \journal\Operation(['date' => NULL, 'accountLabel' => '44571000', 'description' => 'Vente', 'type' => \journal\Operation::CREDIT, 'amount' => 400.0]),
		]);

		$h = new RegisterUi()->getSaleFromCashflow($cOperation);

		$this->assertTrue(str_contains($h, '75700000'), 'la pièce se rend');

		$cOperationDated = new \Collection([
			new \journal\Operation(['date' => '2026-03-10', 'accountLabel' => '75700000', 'description' => 'Vente', 'type' => \journal\Operation::CREDIT, 'amount' => 2000.0]),
			new \journal\Operation(['date' => '2026-03-10', 'accountLabel' => '44571000', 'description' => 'Vente', 'type' => \journal\Operation::CREDIT, 'amount' => 400.0]),
		]);

		$this->assertEquals(mb_substr_count(new RegisterUi()->getSaleFromCashflow($cOperationDated), '<th') - 1, mb_substr_count($h, '<th'), 'sans colonne Date');

	}

	public function testDisposalMayPrecedeTheReceiptOnCash(): void {

		if($this->requireCashDecor() === FALSE) {
			return;
		}

		$this->setVatChargeability(\structure\Configuration::CASH);

		$eAsset = $this->createAsset();
		$this->attachProduct($eAsset, $this->insertOperation('757', 2000.0, \journal\Operation::CREDIT, self::RECEIPT_DATE));

		$this->assertEquals(NULL, $this->getRefusal(fn() => AssetLib::disposeFromInput(AssetLib::getById($eAsset['id']), $this->input(), sale: FALSE)), 'aux encaissements, une cession datée avant l\'encaissement est le cas normal');

	}

	// ----- Le livre des recettes : l'achat du bien et le produit de cession au 757, seuls comptes qui se rattachent (L3, L29) -----

	public function testCashReceiptsAttachesOnlyThePurchaseAndTheDisposalProduct(): void {

		if($this->requireCashReceiptsDecor() === FALSE) {
			return;
		}

		$eFinancialYear = $this->eFinancialYear();

		$eFinancialYearAccrual = clone $eFinancialYear;
		$eFinancialYearAccrual['accountingMode'] = \financialYear\FinancialYear::ACCOUNTING;

		$this->assertTrue(new \journal\Operation(['accountLabel' => '75700000'])->acceptAssetSelection($eFinancialYear), 'au livre des recettes, la ligne 757 propose la fiche qu\'elle vend');
		$this->assertTrue(new \journal\Operation(['accountLabel' => '21540000'])->acceptAssetSelection($eFinancialYear), 'au livre des recettes, la ligne 21 propose la fiche dont elle est l\'achat');

		foreach(['23130000', '29100000', '13100000', '70110000', '60630000'] as $accountLabel) {
			$this->assertFalse(new \journal\Operation(['accountLabel' => $accountLabel])->acceptAssetSelection($eFinancialYear), 'au livre des recettes, la ligne '.$accountLabel.' n\'a pas de champ Immobilisation');
		}

		$this->assertTrue(new \journal\Operation(['accountLabel' => '21540000'])->acceptAssetSelection($eFinancialYearAccrual), 'en comptabilité complète, la ligne 21 garde le sien');

		$eOperationProduct = \journal\OperationLib::getById($this->insertOperation('757', 2000.0, \journal\Operation::CREDIT, self::SETTLEMENT_DATE)['id']);
		$eOperationAsset = \journal\OperationLib::getById($this->insertOperation('2154', 2000.0, \journal\Operation::DEBIT, self::SETTLEMENT_DATE)['id']);
		$eOperationCharge = \journal\OperationLib::getById($this->insertOperation('6063', 200.0, \journal\Operation::DEBIT, self::SETTLEMENT_DATE)['id']);

		$this->assertTrue($eOperationProduct->acceptAttachAsset(), 'l\'écriture 757 se rattache à une fiche');
		$this->assertTrue($eOperationAsset->acceptAttachAsset(), 'l\'écriture 21 aussi');
		$this->assertFalse($eOperationCharge->acceptAttachAsset(), 'l\'écriture 60 non');
		$this->assertTrue($eOperationAsset->acceptCreateAsset(), 'et l\'écriture 21 crée sa fiche');

	}

	/** Le POST forgé sur un 23 et sur un 70 au livre des recettes, par le panneau de rattachement et par la saisie. */
	public function testCashReceiptsRefusesAForgedLink(): void {

		if($this->requireCashReceiptsDecor() === FALSE) {
			return;
		}

		$eAsset = AssetLib::getById($this->eAssetCashReceipts['id']);

		foreach(['2313' => \journal\Operation::DEBIT, '701' => \journal\Operation::CREDIT] as $class => $type) {

			$eOperation = \journal\OperationLib::getById($this->insertOperation($class, 500.0, $type, self::SETTLEMENT_DATE)['id']);

			$this->assertTrue(in_array('OperationAsset::operation.cashReceipts', $this->getAttachErrors($eAsset, $eOperation)), 'le panneau de rattachement refuse l\'écriture '.$class);

			$fw = new \FailWatch();

			\journal\OperationAssetLib::createFromSelection($eOperation, (string)$eAsset['id']);

			$this->assertEquals(['Operation::asset.cashReceipts'], array_map(fn(array $fail) => $fail[1], $fw->get()), 'la saisie refuse l\'écriture '.$class);

		}

	}

	public function testCashReceiptsSellsFromTheBank(): void {

		if($this->requireCashReceiptsDecor() === FALSE) {
			return;
		}

		$this->setVatChargeability(\structure\Configuration::CASH);

		$eAsset = AssetLib::getById($this->eAssetCashReceipts['id']);

		$this->assertFalse($this->acceptSaleOnDisposal($eAsset, self::ENDED_DATE), 'aux encaissements, le panneau Céder ne propose pas la vente');

		AssetLib::disposeFromInput($eAsset, $this->input(), sale: FALSE);

		$cAsset = AssetLib::getForDisposalProduct($this->getStructure(), new \Search(['accountLabel' => '75700000']));
		$eAssetProposed = $cAsset->find(fn($e) => $e->is($eAsset), limit: 1, default: new Asset());

		if($this->assertTrue($eAssetProposed->notEmpty(), 'la fiche sortie se propose sur la ligne 757') === FALSE) {
			return;
		}

		$this->assertEquals(self::VAT_RATE, $eAssetProposed['saleVatRate'], 'avec son taux de vente');

		$eCashflow = new \bank\Cashflow(['account' => new \bank\BankAccount(['accountNumber' => '5121'])]);

		// La grille du livre des recettes ne poste que le numéro de compte
		$cOperation = AssetLib::getSaleFromCashflowInput($eCashflow, $this->eFinancialYear(), [
			'accountNumber' => [0 => '757', 1 => '626'],
			'asset' => [0 => (string)$eAsset['id'], 1 => ''],
			'type' => [0 => \journal\Operation::CREDIT, 1 => \journal\Operation::DEBIT],
			'amount' => [0 => '2000', 1 => '12'],
			'vatValue' => [0 => '400', 1 => '0'],
			'vatRule' => [0 => \journal\Operation::VAT_STD_COLLECTED, 1 => \journal\Operation::VAT_STD],
			'date' => [0 => self::SETTLEMENT_DATE, 1 => self::SETTLEMENT_DATE],
			'description' => [0 => 'Vente tracteur', 1 => 'Frais'],
		]);

		$this->assertEquals([
			['5121', \journal\Operation::DEBIT, 2400.0],
			['757', \journal\Operation::CREDIT, 2000.0],
			['44571', \journal\Operation::CREDIT, 400.0],
		], $this->flatten($cOperation), 'la pièce montrée sous la grille se lit du numéro de compte');

		$eOperationProduct = $this->insertOperation('757', 2000.0, \journal\Operation::CREDIT, self::SETTLEMENT_DATE, self::VAT_RATE);
		$this->insertVatOperation($eOperationProduct, 400.0);
		$this->attachProduct(AssetLib::getById($eAsset['id']), $eOperationProduct);

		$this->assertEquals([2000.0, 400.0], $this->getCa12Disposal(self::SETTLEMENT_DATE), 'la CA12 porte la cession dans le mois de l\'encaissement');
		$this->assertEquals(1, AssetLib::getDisposalReconciliation($this->eFinancialYear())['complete'], 'le contrôle de clôture compte la fiche soldée');

		$sections = \journal\IncomeBookLib::getSections(\journal\IncomeBookLib::getStartDate(2026), \journal\IncomeBookLib::getEndDate(2026), \journal\IncomeBookLib::getFinancialYears(2026));

		foreach($sections as $category => $section) {
			$this->assertFalse($section['cOperation']->offsetExists($eOperationProduct['id']), 'le prix de cession est exclu des recettes, section '.$category);
		}

	}

	public function testCashReceiptsOnDebitsWritesTheSaleFromTheSheet(): void {

		if($this->requireCashReceiptsDecor() === FALSE) {
			return;
		}

		$eAsset = AssetLib::getById($this->eAssetCashReceipts['id']);

		$this->assertTrue($this->acceptSaleOnDisposal($eAsset, self::ENDED_DATE), 'aux débits, le panneau Céder propose la vente au livre des recettes aussi');

		AssetLib::disposeFromInput($eAsset, $this->input(), sale: TRUE);

		$cOperation = $this->getSaleOperations($eAsset);

		$this->assertEquals([
			['462', \journal\Operation::DEBIT, 2400.0],
			['757', \journal\Operation::CREDIT, 2000.0],
			['44571', \journal\Operation::CREDIT, 400.0],
		], $this->flatten($cOperation), 'la créance TTC contre le prix HT et la TVA collectée');

		$this->assertEquals([self::ENDED_DATE], array_values(array_unique($cOperation->getColumn('date'))), 'la pièce est datée de la cession');
		$this->assertEquals([\journal\JournalSetting::JOURNAL_CODE_SELL], array_values(array_unique($cOperation->getColumnCollection('journalCode')->getColumn('code'))), 'au journal des ventes');
		$this->assertEquals([8], array_values(array_unique(array_map(strlen(...), $cOperation->getColumn('accountLabel')))), 'chaque compte complété sur huit caractères');

		$this->insertOperation('512', 2400.0, \journal\Operation::DEBIT, self::SETTLEMENT_DATE);
		$this->insertOperation('462', 2400.0, \journal\Operation::CREDIT, self::SETTLEMENT_DATE);

		$this->assertEquals([2000.0, 400.0], $this->getCa12Disposal(self::ENDED_DATE), 'la CA12 porte la cession dans le mois de la livraison');
		$this->assertEquals([0.0, 0.0], $this->getCa12Disposal(self::SETTLEMENT_DATE), 'et rien dans celui du règlement');

	}

	/**
	 * Sur les débits, la vente écrite depuis la fiche laisse le prix au 462 : l'encaissement doit pouvoir le
	 * solder depuis l'opération bancaire, sans quoi il partirait au 757 et compterait la cession deux fois.
	 */
	public function testCashReceiptsProposesTheReceivableOnDebits(): void {

		if($this->requireCashReceiptsDecor() === FALSE) {
			return;
		}

		$eStructure = \structure\Structure::getConnected();
		$receivable = \account\AccountSetting::RECEIVABLES_ON_ASSET_DISPOSAL_CLASS;

		// La liste que propose le champ de compte au livre des recettes (`account/:query`) avant toute frappe :
		// un numéro tapé en entier se retrouve toujours, c'est la liste d'office qui doit porter le 462
		$proposes = function() use($eStructure, $receivable): bool {

			$search = new \Search([
				'forReceiptAccounting' => TRUE,
				'vatOnDebits' => \structure\ConfigurationLib::getVatOnDebitsByDate($eStructure, self::SETTLEMENT_DATE),
				'financialYear' => $this->eFinancialYear(),
				'visible' => TRUE,
				'status' => \account\Account::ACTIVE,
			]);

			return \account\AccountLib::getAll($search, '')->find(fn($eAccount) => $eAccount['class'] === $receivable)->notEmpty();

		};

		$this->assertTrue($proposes(), 'aux débits, le 462 est proposé');

		$this->setVatChargeability(\structure\Configuration::CASH);
		$this->assertFalse($proposes(), 'aux encaissements, il ne l\'est pas');

		$this->setVatChargeability(\structure\Configuration::DEBIT);
		$this->setRegime($this->eFinancialYear(), \financialYear\FinancialYear::CASH_RECEIPTS, FALSE);
		$this->assertFalse($proposes(), 'sans TVA non plus, même avec l\'option pour les débits restée en base');

	}

	public function testCashReceiptsUnregisteredSellsWithoutVat(): void {

		if($this->requireCashReceiptsDecor(hasVat: FALSE) === FALSE) {
			return;
		}

		$eAsset = AssetLib::getById($this->eAssetCashReceipts['id']);

		$this->assertFalse($this->acceptSaleOnDisposal($eAsset, self::ENDED_DATE), 'sans TVA, le panneau Céder ne propose pas la vente');

		$eCashflow = new \bank\Cashflow(['account' => new \bank\BankAccount(['accountNumber' => '5121'])]);

		$cOperation = AssetLib::getSaleFromCashflowInput($eCashflow, $this->eFinancialYear(), [
			'accountNumber' => [0 => '757'],
			'asset' => [0 => (string)$eAsset['id']],
			'type' => [0 => \journal\Operation::CREDIT],
			'amount' => [0 => '2000'],
			'vatValue' => [0 => '0'],
			'vatRule' => [0 => \journal\Operation::VAT_0],
			'date' => [0 => self::SETTLEMENT_DATE],
			'description' => [0 => 'Vente tracteur'],
		]);

		$this->assertEquals([
			['5121', \journal\Operation::DEBIT, 2000.0],
			['757', \journal\Operation::CREDIT, 2000.0],
		], $this->flatten($cOperation), 'la pièce n\'a pas de TVA');

		$this->attachProduct($eAsset, $this->insertOperation('757', 2000.0, \journal\Operation::CREDIT, self::SETTLEMENT_DATE));

		AssetLib::disposeFromInput(AssetLib::getById($eAsset['id']), $this->input(['endedDate' => self::SETTLEMENT_DATE]), sale: FALSE);

		$this->assertEquals(NULL, AssetLib::getById($eAsset['id'])['vatRate'], 'la fiche n\'a pas de taux de vente');

	}

	// ----- Le CIBS au 1er janvier 2027 : les débits ne valent plus que pour un incorporel -----

	/**
	 * La date de cession tranche, pas le jour où on la lit : le même bien, lu en 2026 puis en 2027, rend la
	 * même réponse de part et d'autre de la borne.
	 */
	public function testDebitsOptionClosesForATangibleAssetSoldFrom2027(): void {

		if($this->requireCibsDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset();

		foreach(['2026-10-13 12:00:00', '2027-03-01 12:00:00'] as $now) {

			$this->setClock($now);

			$this->assertTrue($this->isChargeableOnDelivery($eAsset, '2026-12-31'), 'lu le '.$now.', aux débits, un bien corporel cédé le 31/12/2026 l\'est à la livraison');
			$this->assertFalse($this->isChargeableOnDelivery($eAsset, '2027-01-01'), 'lu le '.$now.', aux débits, un bien corporel cédé le 01/01/2027 l\'est à l\'encaissement');
			$this->assertFalse(AssetLib::isSaleOnDebits($eAsset, '2027-01-01'), 'lu le '.$now.', l\'option pour les débits ne le couvre plus');

		}

	}

	/** La cession d'un incorporel est une prestation de services : l'option pour les débits la couvre encore. */
	public function testDebitsOptionStaysForAnIntangibleAssetSoldFrom2027(): void {

		if($this->requireCibsDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset(input: [
			'accountNumber' => '205',
			'accountLabel' => '20500000',
			'description' => 'Logiciel vendu',
		]);

		$this->assertTrue($eAsset->isIntangible(), 'le décor est une immobilisation incorporelle');
		$this->assertTrue(AssetLib::isSaleOnDebits($eAsset, '2027-01-01'), 'aux débits, la cession d\'un incorporel le 01/01/2027 reste sous l\'option');
		$this->assertTrue($this->isChargeableOnDelivery($eAsset, '2027-01-01'), 'et sa TVA reste due à la cession');

	}

	/**
	 * Un bien affecté au non agricole reste exigible à la livraison en 2027, mais plus au titre des débits :
	 * le bandeau du panneau Céder dit l'affectation, pas l'option (`calculateDispose`).
	 */
	public function testAncillaryAssetStaysOnDeliveryFrom2027(): void {

		if($this->requireCibsDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset();

		$this->affectToAncillary($eAsset, $this->eFinancialYear2027());

		$this->assertTrue($this->isChargeableOnDelivery($eAsset, '2027-01-01'), 'aux débits, affecté au non agricole, le bien cédé le 01/01/2027 l\'est à la livraison');
		$this->assertFalse(AssetLib::isSaleOnDebits($eAsset, '2027-01-01'), 'au titre de son affectation, pas de l\'option pour les débits');

		$this->setVatChargeability(\structure\Configuration::CASH);

		$this->assertTrue($this->isChargeableOnDelivery($eAsset, '2027-01-01'), 'aux encaissements aussi');

	}

	/**
	 * À l'engagement, un bien corporel cédé en 2027 par une structure aux débits a sa TVA en attente au 44588,
	 * comme chez une structure aux encaissements : elle devient exigible à l'encaissement du prix.
	 */
	public function testAccrualTangibleSaleFrom2027WaitsOnPendingVat(): void {

		if($this->requireCibsDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset();
		$eAsset['endedDate'] = '2027-03-01';
		$eAsset['disposalReason'] = Asset::SALE;
		$eAsset['amountSold'] = self::AMOUNT;

		AssetLib::prepareSale($eAsset, AssetLib::getDisposalFinancialYear($eAsset));

		if($this->assertDecorPresent($eAsset['eFinancialYearSale']->isAccrualEnabled(), 'l\'exercice 2027 de la structure '.static::STRUCTURE.' à l\'engagement, porte ouverte') === FALSE) {
			return;
		}

		$this->assertFalse($eAsset['isSaleChargeableOnDelivery'], 'la cession n\'est pas exigible à la livraison');
		$this->assertEquals(\account\AccountSetting::VAT_SELL_PENDING_CLASS, $eAsset['saleVatAccount'], 'sa TVA attend au 44588');

		$operations = AssetLib::getSaleOperationsForAsset($eAsset, self::VAT_RATE);

		$this->assertEquals([
			['462', \journal\Operation::DEBIT, 2400.0],
			['757', \journal\Operation::CREDIT, 2000.0],
			['44588', \journal\Operation::CREDIT, 400.0],
		], $this->flatten($operations['sale']), 'la créance TTC contre le prix HT et la TVA en attente');

	}

	/**
	 * La ligne 757 saisie depuis l'opération bancaire préremplit son taux d'après la date de cession : celle
	 * de la fiche vendue, sinon celle de la ligne, que la requête porte. Un meuble sans TVA déduite garde 0
	 * jusqu'au 31/12/2026, puis part du taux normal (articles L213-79 et L213-80 du CIBS), quel que soit le
	 * jour où on le lit.
	 */
	public function testDisposalProductRateFollowsTheDisposalDateFrom2027(): void {

		if($this->requireCashDecor() === FALSE) {
			return;
		}

		$this->setVatChargeability(\structure\Configuration::CASH);

		$eAsset = $this->createAsset(acquisitionVat: FALSE);

		$proposed = fn(?string $date) => AssetLib::getForDisposalProduct($this->getStructure(), new \Search(['accountLabel' => '75700000', 'date' => $date]))
			->find(fn($e) => $e->is($eAsset), limit: 1, default: new Asset());

		if($this->assertTrue($proposed('2026-12-31')->notEmpty(), 'la fiche en cours se propose sur la ligne 757') === FALSE) {
			return;
		}

		foreach(['2026-10-14 12:00:00', '2027-03-01 12:00:00'] as $now) {

			$this->setClock($now);

			$this->assertEquals(0.0, $proposed('2026-12-31')['saleVatRate'], 'lu le '.$now.', une ligne du 31/12/2026 se préremplit à 0');
			$this->assertEquals(self::VAT_RATE, $proposed('2027-01-01')['saleVatRate'], 'lu le '.$now.', une ligne du 01/01/2027 au taux normal');
			$this->assertEquals(NULL, $proposed(NULL)['saleVatRate'], 'lu le '.$now.', sans date, aucun taux ne se propose');

		}

		$this->setClock('2026-10-14 12:00:00');

		AssetLib::disposeFromInput($eAsset, $this->input(), sale: FALSE);

		$this->assertEquals(0.0, $proposed('2027-01-15')['saleVatRate'], 'cédée le '.self::ENDED_DATE.' et encaissée en 2027, la fiche garde le taux de sa date de cession');

	}

	// ----- Décor -----

	/** F1 aux débits, assujettie en 2027, avec son exercice 2027 créé : la règle se lit à la date de cession. */
	private function requireCibsDecor(): bool {

		return (
			$this->requireDecor() and
			$this->assertDecorPresent($this->eFinancialYear2027()->notEmpty(), 'un exercice ouvert au 01/01/2027 sur la structure '.static::STRUCTURE) and
			$this->assertDecorPresent(\structure\ConfigurationLib::getHasVatByDate($this->eStructure, '2027-01-01'), 'la structure '.static::STRUCTURE.' assujettie au 01/01/2027')
		);

	}

	private function eFinancialYear2027(): \financialYear\FinancialYear {
		return \financialYear\FinancialYearLib::getOpenFinancialYearByDate('2027-01-01');
	}

	private function isChargeableOnDelivery(Asset $eAsset, string $date): bool {
		return AssetLib::isSaleChargeableOnDelivery($eAsset, \financialYear\FinancialYearLib::getOpenFinancialYearByDate($date), $date);
	}

	private function requireCashDecor(): bool {

		if($this->requireDecor() === FALSE) {
			return FALSE;
		}

		// Sans build() : le décor pose la tenue que le cas éprouve, sans passer par l'écran de l'exercice,
		// qui refuserait de la changer sur un exercice qui porte des écritures.
		\financialYear\FinancialYear::model()->update($this->eFinancialYear(), ['accountingType' => \financialYear\FinancialYear::CASH]);

		return $this->assertTrue($this->eFinancialYear()->isCashAccounting(), 'l\'exercice du décor est passé en trésorerie');

	}

	/**
	 * L'exercice au livre des recettes, en trésorerie. La fiche se saisit avant, en comptabilité complète :
	 * au livre des recettes, son compte 21 ne passe pas le contrôle de cohérence de la saisie.
	 */
	private function requireCashReceiptsDecor(bool $hasVat = TRUE): bool {

		if($this->requireDecor() === FALSE) {
			return FALSE;
		}

		$this->eAssetCashReceipts = $this->createAsset();

		$this->setRegime($this->eFinancialYear(), \financialYear\FinancialYear::CASH_RECEIPTS, $hasVat);

		return $this->assertTrue($this->eFinancialYear()->isCashReceipts(), 'l\'exercice du décor est passé au livre des recettes');

	}

	/** La TVA collectée d'un produit, liée à lui comme la saisie la lie : c'est par ce lien que la CA12 isole la cession. */
	private function insertVatOperation(\journal\Operation $eOperationProduct, float $amount): void {

		$eOperationVat = new \journal\Operation([
			'financialYear' => $eOperationProduct['financialYear'],
			'operation' => $eOperationProduct,
			'accountNumber' => '44571',
			'accountLabel' => \account\AccountLabelLib::pad('44571'),
			'date' => $eOperationProduct['date'],
			'description' => $eOperationProduct['description'],
			'amount' => $amount,
			'type' => \journal\Operation::CREDIT,
			'vatRate' => 0.0,
			'vatRule' => \journal\Operation::VAT_STD_COLLECTED,
			'hash' => $eOperationProduct['hash'],
		]);

		// Hors build() : la grille construit la ligne de TVA depuis celle du produit, que le cas pose sans elle
		$eOperationVat['occurredAt'] ??= $eOperationVat['date'];
		\journal\Operation::model()->insert($eOperationVat);

	}

	/** La porte du panneau Céder, posée comme `calculateDispose` la pose. */
	private function acceptSaleOnDisposal(Asset $eAsset, string $date): bool {

		$eFinancialYear = \financialYear\FinancialYearLib::getOpenFinancialYearByDate($date);

		$eAsset['cOperationSold'] = AssetLib::getDisposalProducts($eAsset);
		$eAsset['eFinancialYearSale'] = $eFinancialYear;
		$eAsset['isSaleChargeableOnDelivery'] = AssetLib::isSaleChargeableOnDelivery($eAsset, $eFinancialYear, $date);

		return $eAsset->acceptSaleOnDisposal(Asset::SALE);

	}

	private function affectToAncillary(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear): void {

		// Sans build() : il refuserait une catégorie sans compte rangé, que le plan de F1 n'a pas, et le critère
		// ne lit que l'existence de la ligne sur l'exercice de cession, à toute part.
		AncillaryLib::create(new Ancillary([
			'asset' => $eAsset,
			'financialYear' => $eFinancialYear,
			'incomeCategory' => \account\Account::COMMERCIAL_SALES,
			'partPercent' => 30.0,
			'createdBy' => $this->getUser(),
		]));

	}

	private function insertOperation(string $class, float $amount, string $type, string $date, float $vatRate = 0.0): \journal\Operation {

		$eOperation = new \journal\Operation([
			'financialYear' => $this->eFinancialYear(),
			'accountNumber' => $class,
			'accountLabel' => \account\AccountLabelLib::pad($class),
			'date' => $date,
			'description' => 'Décor de la vente en trésorerie',
			'amount' => $amount,
			'type' => $type,
			'vatRate' => $vatRate,
			'vatRule' => \journal\Operation::VAT_STD_COLLECTED,
			'hash' => \journal\OperationLib::generateHash(),
		]);

		// Hors build() : seule la saisie construit `vatRule`, et le cas pose la ligne qu'il éprouve sans passer
		// par la grille d'affectation. La transaction de la méthode emporte la ligne.
		$eOperation['occurredAt'] ??= $eOperation['date'];
		\journal\Operation::model()->insert($eOperation);

		return $eOperation;

	}

	/** Le rattachement du panneau, construit comme `doAttach` le construit. */
	private function attachProduct(Asset $eAsset, \journal\Operation $eOperation): void {

		$fw = new \FailWatch();

		$eOperationAsset = new \journal\OperationAsset();
		$eOperationAsset->build(['mode', 'asset', 'operation', 'amount'], [
			'mode' => \journal\OperationAsset::DISPOSAL,
			'asset' => $eAsset['id'],
			'operation' => $eOperation['id'],
			'amount' => (string)$eOperation['amount'],
		]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('rattachement du décor refusé : '.json_encode($fw->get())));

		AssetLib::attach($eOperationAsset);

	}

	private function getDisposalErrors(Asset $eAsset, string $endedDate): array {

		$fw = new \FailWatch();

		AssetLib::getById($eAsset['id'])->build(['disposalReason', 'endedDate'], $this->input(['endedDate' => $endedDate]));

		return array_map(fn(array $fail) => $fail[1], $fw->get());

	}

	private function getAttachErrors(Asset $eAsset, \journal\Operation $eOperation): array {

		$fw = new \FailWatch();

		new \journal\OperationAsset()->build(['mode', 'asset', 'operation', 'amount'], [
			'mode' => \journal\OperationAsset::DISPOSAL,
			'asset' => $eAsset['id'],
			'operation' => $eOperation['id'],
			'amount' => (string)$eOperation['amount'],
		]);

		return array_map(fn(array $fail) => $fail[1], $fw->get());

	}

	/**
	 * La base et la taxe de la ligne 10 de la CA12 (0970) sur le seul jour donné.
	 *
	 * @return array{float, float}
	 */
	private function getCa12Disposal(string $date): array {

		$eFinancialYear = clone $this->eFinancialYear();
		$eFinancialYear['vatSystem'] = \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE;
		$eFinancialYear['vatFrequency'] = \financialYear\FinancialYear::ANNUALLY;

		$search = new \Search(['minDate' => $date, 'maxDate' => $date, 'financialYear' => new \financialYear\FinancialYear()]);

		$data = \vat\VatLib::getVatDataDeclaration($this->getStructure(), $eFinancialYear, $search, precision: 2);

		return [round($data['0970-base'] ?? 0, 2), round($data['0970'] ?? 0, 2)];

	}

}
?>
