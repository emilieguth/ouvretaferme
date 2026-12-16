<?php
namespace preaccounting;

/**
 * Le compte de tiers d'une facture électronique reçue à l'engagement (lot 4 bis de l'étude, D12).
 *
 * Le plan distingue les dettes envers les fournisseurs d'immobilisations (404) de celles envers les
 * fournisseurs d'exploitation (401), et le bilan les lit séparément. La règle : ce que les lignes de
 * classe 2 portent, TVA comprise, va au 404, le reste au 401. Une facture qui mêle des immobilisations
 * et des charges crédite donc les deux comptes, et chacun de ses règlements débite les deux, pour la
 * part de chaque ligne qu'il couvre.
 *
 * Le partage se calcule deux fois, dans la pièce du document et dans celle du règlement, et les deux
 * doivent s'accorder au centime : le lettrage se fait compte par compte, et un centime d'écart entre
 * ce que la facture porte au 404 et ce que ses règlements y soldent laisserait deux comptes ouverts à
 * jamais. Le dernier règlement d'une facture couverte reçoit donc le reste de chaque compte. Ce qui
 * lit les lignes de tiers doit connaître le 404 comme le 401 : le règlement qui attend la pièce de
 * son document à l'import, le lettrage, et les comptes de tiers.
 *
 * En trésorerie, une pièce n'a pas de ligne de tiers : rien ne change.
 *
 * Lancement : dev/test package=preaccounting file=AssetSupplierAccount
 */
class AssetSupplierAccountTest extends AssetPurchaseFixtureTest {

	private const ACCOUNT_ASSET = '2154';
	private const ACCOUNT_ASSET_OTHER = '2182';

	private const SUPPLIER = '401';
	private const ASSET_SUPPLIER = '404';

	/** Une facture tout entière en immobilisations crédite le 404, et son règlement le solde. */
	public function testAssetInvoiceUsesAssetSupplierAccount(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		[$document, $payment] = $this->generatePieces([[self::ACCOUNT_ASSET, 1200.00], [self::ACCOUNT_ASSET_OTHER, 600.00]], 1800.00);

		$this->assertEquals([-1800.00, 0.0], [$this->sumFromClass($document, self::ASSET_SUPPLIER), $this->sumFromClass($document, self::SUPPLIER)], 'la facture crédite le 404 de son montant TTC, et rien au 401');
		$this->assertEquals(1500.00, $this->sumFromClass($document, (string)\account\AccountSetting::ASSET_GENERAL_CLASS), 'les immobilisations sont débitées hors taxe');
		$this->assertEquals([1800.00, 0.0], [$this->sumFromClass($payment, self::ASSET_SUPPLIER), $this->sumFromClass($payment, self::SUPPLIER)], 'le règlement débite le 404, le compte que sa facture a crédité');
		$this->assertEquals(-1800.00, $this->sumFromClass($payment, \account\AccountSetting::BANK_ACCOUNT_CLASS), 'contre la banque');

	}

	/** Une facture mixte crédite les deux comptes, chacun pour ses lignes, et son règlement les débite de même. */
	public function testMixedInvoiceSplitsBetweenBothAccounts(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		[$document, $payment] = $this->generatePieces([[self::ACCOUNT_ASSET, 1200.00], [self::ACCOUNT_PURCHASE, 120.00]], 1320.00);

		$this->assertEquals([-1200.00, -120.00], [$this->sumFromClass($document, self::ASSET_SUPPLIER), $this->sumFromClass($document, self::SUPPLIER)], 'la facture crédite le 404 du TTC de son immobilisation et le 401 du TTC de sa charge');
		$this->assertEquals(0.0, round(array_sum($document), 2), 'la pièce de la facture est équilibrée');
		$this->assertEquals([1200.00, 120.00], [$this->sumFromClass($payment, self::ASSET_SUPPLIER), $this->sumFromClass($payment, self::SUPPLIER)], 'son règlement débite les deux comptes des mêmes montants');
		$this->assertEquals(-1320.00, $this->sumFromClass($payment, \account\AccountSetting::BANK_ACCOUNT_CLASS), 'contre la banque, pour le montant payé');
		$this->assertEquals(0.0, round(array_sum($payment), 2), 'la pièce du règlement est équilibrée');

	}

	/**
	 * Trois règlements partiels d'une facture mixte : chacun solde sa part de chaque compte, et le
	 * dernier prend le reste, au centime. Les montants sont choisis pour que la ventilation règlement
	 * par règlement s'écarte d'un centime de ce que la facture a porté au 404.
	 */
	public function testPartialPaymentsSettleBothAccountsToTheCent(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		[$eInvoicing, $ePaymentFirst] = $this->createPurchase([[self::ACCOUNT_ASSET, 1000.01], [self::ACCOUNT_PURCHASE, 333.33]], 444.44);
		[$eInvoicing, $ePaymentSecond] = $this->addPayment($eInvoicing, 444.45);
		[$eInvoicing, $ePaymentLast] = $this->addPayment($eInvoicing, 444.45);

		$fec = $this->generate($eInvoicing);
		$document = $this->aggregateFec($this->linesOf($fec, $eInvoicing['id']));

		$this->assertEquals([-1000.01, -333.33], [$this->sumFromClass($document, self::ASSET_SUPPLIER), $this->sumFromClass($document, self::SUPPLIER)], 'la facture porte chaque ligne à son compte de tiers');

		$settledAsset = 0.0;
		$settledSupplier = 0.0;

		foreach([[$ePaymentFirst, 444.44], [$ePaymentSecond, 444.45], [$ePaymentLast, 444.45]] as $position => [$ePayment, $paid]) {

			$payment = $this->aggregateFec($this->linesOf($fec, $ePayment['id']));

			$asset = $this->sumFromClass($payment, self::ASSET_SUPPLIER);
			$supplier = $this->sumFromClass($payment, self::SUPPLIER);

			$this->assertEquals($paid, round($asset + $supplier, 2), 'règlement '.($position + 1).' : les deux comptes de tiers reçoivent ensemble ce qu\'il paie');
			$this->assertEquals(0.0, round(array_sum($payment), 2), 'règlement '.($position + 1).' : pièce équilibrée');
			$this->assertEquals(TRUE, ($asset > 300.00 and $supplier > 100.00), 'règlement '.($position + 1).' : il solde une part de chaque compte');

			$settledAsset = round($settledAsset + $asset, 2);
			$settledSupplier = round($settledSupplier + $supplier, 2);

		}

		$this->assertEquals([1000.01, 333.33], [$settledAsset, $settledSupplier], 'les trois règlements soldent chaque compte au centime');

	}

	/** Un règlement partiel laisse les deux comptes ouverts, chacun pour sa part. */
	public function testPartialPaymentLeavesBothAccountsOpen(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		[, $payment] = $this->generatePieces([[self::ACCOUNT_ASSET, 1200.00], [self::ACCOUNT_PURCHASE, 120.00]], 660.00);

		$this->assertEquals([600.00, 60.00], [$this->sumFromClass($payment, self::ASSET_SUPPLIER), $this->sumFromClass($payment, self::SUPPLIER)], 'la moitié payée solde la moitié de chaque compte');

	}

	/** Un écart sous le seuil est soldé dans la pièce : les deux comptes de tiers le sont en entier. */
	public function testSettledGapSettlesBothAccounts(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		[, $payment] = $this->generatePieces([[self::ACCOUNT_ASSET, 1200.00], [self::ACCOUNT_PURCHASE, 120.00]], 1319.50);

		$this->assertEquals([1200.00, 120.00], [$this->sumFromClass($payment, self::ASSET_SUPPLIER), $this->sumFromClass($payment, self::SUPPLIER)], 'les deux comptes sont soldés du dû entier');
		$this->assertEquals(-1319.50, $this->sumFromClass($payment, \account\AccountSetting::BANK_ACCOUNT_CLASS), 'la banque ne sort que ce qui est payé');
		$this->assertEquals(0.0, round(array_sum($payment), 2), 'et la pièce loge l\'écart, elle reste équilibrée');

	}

	/** Ce qui est payé au-delà du dû, hors seuil, reste au 401 ; sur une facture sans part au 401, au 404. */
	public function testOverpaymentStaysOnSupplierAccount(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		[, $payment] = $this->generatePieces([[self::ACCOUNT_ASSET, 1200.00], [self::ACCOUNT_PURCHASE, 120.00]], 1820.00);

		$this->assertEquals([1200.00, 620.00], [$this->sumFromClass($payment, self::ASSET_SUPPLIER), $this->sumFromClass($payment, self::SUPPLIER)], 'le 404 est soldé de son dû, le 401 porte les 500 payés en trop');

		[, $paymentAsset] = $this->generatePieces([[self::ACCOUNT_ASSET, 1200.00]], 1700.00);

		$this->assertEquals([1700.00, 0.0], [$this->sumFromClass($paymentAsset, self::ASSET_SUPPLIER), $this->sumFromClass($paymentAsset, self::SUPPLIER)], 'une facture tout en immobilisations n\'ouvre pas de 401 pour son excédent');

	}

	/** Un avoir mixte suit le même partage, dans l'autre sens. */
	public function testMixedCreditNoteDebitsBothAccounts(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		[$document, $payment] = $this->generatePieces([[self::ACCOUNT_ASSET, 1200.00], [self::ACCOUNT_PURCHASE, 120.00]], 1320.00, ['type' => 381]);

		$this->assertEquals([1200.00, 120.00], [$this->sumFromClass($document, self::ASSET_SUPPLIER), $this->sumFromClass($document, self::SUPPLIER)], 'l\'avoir débite chaque compte de sa part');
		$this->assertEquals(0.0, round(array_sum($document), 2), 'et reste équilibré');
		$this->assertEquals([-1200.00, -120.00], [$this->sumFromClass($payment, self::ASSET_SUPPLIER), $this->sumFromClass($payment, self::SUPPLIER)], 'son remboursement crédite chaque compte de la même part');
		$this->assertEquals(1320.00, $this->sumFromClass($payment, \account\AccountSetting::BANK_ACCOUNT_CLASS), 'contre la banque, qui reçoit le remboursement');
		$this->assertEquals(0.0, round(array_sum($payment), 2), 'et la pièce du remboursement est équilibrée');

		// Le même avoir émis en montants négatifs : son règlement est négatif lui aussi
		[$documentNegative, $paymentNegative] = $this->generatePieces([[self::ACCOUNT_ASSET, -1200.00], [self::ACCOUNT_PURCHASE, -120.00]], -1320.00);

		$this->assertEquals([1200.00, 120.00], [$this->sumFromClass($documentNegative, self::ASSET_SUPPLIER), $this->sumFromClass($documentNegative, self::SUPPLIER)], 'en montants négatifs, l\'avoir débite chaque compte de sa part');
		$this->assertEquals([-1200.00, -120.00], [$this->sumFromClass($paymentNegative, self::ASSET_SUPPLIER), $this->sumFromClass($paymentNegative, self::SUPPLIER)], 'et son remboursement les crédite de même');
		$this->assertEquals(0.0, round(array_sum($paymentNegative), 2), 'dans une pièce équilibrée');

	}

	/** Une facture de charges ne change pas. */
	public function testChargeInvoiceIsUnchanged(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		[$document, $payment] = $this->generatePieces([[self::ACCOUNT_PURCHASE, 120.00]], 120.00);

		$this->assertEquals([0.0, -120.00], [$this->sumFromClass($document, self::ASSET_SUPPLIER), $this->sumFromClass($document, self::SUPPLIER)], 'la facture de charges crédite le 401');
		$this->assertEquals([0.0, 120.00], [$this->sumFromClass($payment, self::ASSET_SUPPLIER), $this->sumFromClass($payment, self::SUPPLIER)], 'et son règlement débite le 401');

	}

	/** Un avoir sur une immobilisation suit la même règle, dans l'autre sens. */
	public function testAssetCreditNoteDebitsAssetSupplierAccount(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		[$document, ] = $this->generatePieces([[self::ACCOUNT_ASSET, 1200.00]], NULL, ['type' => 381]);

		$this->assertEquals([1200.00, 0.0], [$this->sumFromClass($document, self::ASSET_SUPPLIER), $this->sumFromClass($document, self::SUPPLIER)], 'l\'avoir débite le 404');

	}

	/** Les quatre régimes : le 404 à l'engagement quel que soit l'assujettissement, aucune ligne de tiers au livre des recettes. */
	public function testEachRegime(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat): void {

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			[$document, $payment] = $this->generatePieces([[self::ACCOUNT_ASSET, 1200.00]], 1200.00);

			$label = $accountingMode.' '.($hasVat ? 'assujettie' : 'non assujettie');

			$thirdParty = [
				$this->sumFromClass($document, self::ASSET_SUPPLIER), $this->sumFromClass($document, self::SUPPLIER),
				$this->sumFromClass($payment, self::ASSET_SUPPLIER), $this->sumFromClass($payment, self::SUPPLIER),
			];

			$expected = match($accountingMode) {
				\financialYear\FinancialYear::ACCOUNTING => [-1200.00, 0.0, 1200.00, 0.0],
				\financialYear\FinancialYear::CASH_RECEIPTS => [0.0, 0.0, 0.0, 0.0],
			};

			$this->assertEquals($expected, $thirdParty, $label.' : les lignes de tiers de la facture puis du règlement');

			[$documentMixed, $paymentMixed] = $this->generatePieces([[self::ACCOUNT_ASSET, 1200.00], [self::ACCOUNT_PURCHASE, 120.00]], 1320.00);

			$thirdPartyMixed = [
				$this->sumFromClass($documentMixed, self::ASSET_SUPPLIER), $this->sumFromClass($documentMixed, self::SUPPLIER),
				$this->sumFromClass($paymentMixed, self::ASSET_SUPPLIER), $this->sumFromClass($paymentMixed, self::SUPPLIER),
			];

			$expectedMixed = match($accountingMode) {
				\financialYear\FinancialYear::ACCOUNTING => [-1200.00, -120.00, 1200.00, 120.00],
				\financialYear\FinancialYear::CASH_RECEIPTS => [0.0, 0.0, 0.0, 0.0],
			};

			$this->assertEquals($expectedMixed, $thirdPartyMixed, $label.' : la facture mixte partage son TTC entre les deux comptes, que la TVA soit déduite ou non');
			// Le livre des recettes n'écrit qu'un côté : sa pièce unique porte la dépense, sans contrepartie
			$expectedBalances = match($accountingMode) {
				\financialYear\FinancialYear::ACCOUNTING => [0.0, 0.0],
				\financialYear\FinancialYear::CASH_RECEIPTS => [1320.00, 0.0],
			};

			$this->assertEquals($expectedBalances, [round(array_sum($documentMixed), 2), round(array_sum($paymentMixed), 2)], $label.' : le solde de chacune de ses deux pièces');

		});

		// La structure connectée mémoïse son assujettissement au-delà de la transaction du test
		$this->setHasVat(TRUE);

	}

	/** En trésorerie, l'exercice n'étant pas à l'engagement, la pièce unique n'a pas de tiers. */
	public function testCashTenueHasNoThirdPartyLine(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
		$this->setAccountingType(\financialYear\FinancialYear::CASH);
		$this->setHasVat(TRUE);

		[$eInvoicing, ] = $this->createPurchase([[self::ACCOUNT_ASSET, 1200.00]], 1200.00);

		$fec = $this->aggregateFec($this->generate($eInvoicing));

		$this->assertEquals([0.0, 0.0], [$this->sumFromClass($fec, self::ASSET_SUPPLIER), $this->sumFromClass($fec, self::SUPPLIER)], 'aucune ligne de tiers en trésorerie');
		$this->assertEquals(1000.00, $this->sumFromClass($fec, (string)\account\AccountSetting::ASSET_GENERAL_CLASS), 'l\'immobilisation reste débitée hors taxe');

	}

	/** Le règlement d'une facture au 404 attend la pièce de sa facture, comme celui d'une facture au 401. */
	public function testPaymentWaitsForItsAssetInvoice(): void {

		if($this->requireFinancialYear() === FALSE or $this->getDocumentMonth() === $this->getPaymentMonth()) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		[$eInvoicing, $ePayment] = $this->createPurchase([[self::ACCOUNT_ASSET, 1200.00]], 1200.00);

		$this->import($this->getPaymentMonth());

		$this->assertEquals(NULL, \payment\PaymentLib::getById($ePayment['id'])['accountingHash'], 'le règlement n\'entre pas tant que sa facture n\'est pas écrite');
		$this->assertEquals(NULL, \invoicing\Invoicing::model()->select(['accountingHash'])->whereId($eInvoicing['id'])->get()['accountingHash'], 'la facture n\'est pas de ce mois');

	}

	/** À l'import, les deux 404 se lettrent ensemble, et le tiers se lit dans l'onglet des fournisseurs sur ses deux comptes. */
	public function testImportLettersAndShowsAssetSupplier(): void {

		if($this->requireFinancialYear() === FALSE or $this->getDocumentMonth() === $this->getPaymentMonth()) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		[$eInvoicing, $ePayment] = $this->createPurchase([[self::ACCOUNT_ASSET, 1200.00]], 1200.00);
		[$eInvoicingCharge, ] = $this->createPurchase([[self::ACCOUNT_PURCHASE, 120.00]], NULL);

		$this->import($this->getDocumentMonth());

		$documentHash = \invoicing\Invoicing::model()->select(['accountingHash'])->whereId($eInvoicing['id'])->get()['accountingHash'];

		if($this->assertDiffer(NULL, $documentHash, 'la facture entre avec son mois') === FALSE) {
			return;
		}

		$this->assertEquals(-1200.00, $this->sumFromClass($this->aggregateOperations($documentHash), self::ASSET_SUPPLIER), 'la pièce importée crédite le 404');

		$eFinancialYear = $this->getFinancialYear();

		$rows = \journal\ThirdPartyBalanceLib::getByFinancialYear($eFinancialYear, \journal\ThirdPartyBalanceLib::SUPPLIER, \Clock::date(), FALSE);
		$row = $this->rowOf($rows, $eInvoicing['seller']['id']);

		if($this->assertDiffer(NULL, $row, 'le fournisseur figure dans les comptes de tiers') === FALSE) {
			return;
		}

		$accounts = array_map(fn(string $accountLabel) => substr($accountLabel, 0, 3), $row['accounts']);
		sort($accounts);

		$this->assertEquals([self::SUPPLIER, self::ASSET_SUPPLIER], $accounts, 'sur ses deux comptes, le 401 de la facture de charges et le 404');
		$this->assertEquals(1320.00, round($row['credit'] - $row['debit'], 2), 'et la structure lui doit les deux factures');

		$this->import($this->getPaymentMonth());

		$paymentHash = \payment\PaymentLib::getById($ePayment['id'])['accountingHash'];

		if($this->assertDiffer(NULL, $paymentHash, 'le règlement entre avec son mois') === FALSE) {
			return;
		}

		$cOperation = \journal\Operation::model()
			->select(['id', 'lettering'])
			->whereHash('IN', [$documentHash, $paymentHash])
			->whereAccountLabel('LIKE', self::ASSET_SUPPLIER.'%')
			->getCollection();

		$letterings = array_values(array_unique($cOperation->getColumn('lettering')));

		$this->assertEquals(2, $cOperation->count(), 'deux lignes de 404, celle de la facture et celle du règlement');
		$this->assertEquals(1, count($letterings), 'portent la même lettre');
		$this->assertDiffer(NULL, $letterings[0], 'qui est bien posée');

		$chargeHash = \invoicing\Invoicing::model()->select(['accountingHash'])->whereId($eInvoicingCharge['id'])->get()['accountingHash'];
		$eOperationCharge = \journal\Operation::model()
			->select(['id', 'lettering'])
			->whereHash($chargeHash)
			->whereAccountLabel('LIKE', self::SUPPLIER.'%')
			->get();

		$this->assertEquals(NULL, $eOperationCharge['lettering'], 'le 401 de la facture impayée reste ouvert');

	}

	/**
	 * À l'import, une facture mixte réglée en deux fois : chaque compte se lettre seul, la facture et
	 * les deux règlements ensemble, avec les montants dont la ventilation s'écarte d'un centime.
	 */
	public function testImportLettersBothAccountsOfMixedInvoice(): void {

		if($this->requireFinancialYear() === FALSE or $this->getDocumentMonth() === $this->getPaymentMonth()) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		[$eInvoicing, $ePaymentFirst] = $this->createPurchase([[self::ACCOUNT_ASSET, 1000.01], [self::ACCOUNT_PURCHASE, 333.33]], 444.44);
		[$eInvoicing, $ePaymentLast] = $this->addPayment($eInvoicing, 888.90);

		$this->import($this->getDocumentMonth());
		$this->import($this->getPaymentMonth());

		$hashes = [
			\invoicing\Invoicing::model()->select(['accountingHash'])->whereId($eInvoicing['id'])->get()['accountingHash'],
			\payment\PaymentLib::getById($ePaymentFirst['id'])['accountingHash'],
			\payment\PaymentLib::getById($ePaymentLast['id'])['accountingHash'],
		];

		if($this->assertEquals(FALSE, in_array(NULL, $hashes, TRUE), 'la facture et ses deux règlements sont importés') === FALSE) {
			return;
		}

		$letterings = [];

		foreach([self::ASSET_SUPPLIER => 1000.01, self::SUPPLIER => 333.33] as $class => $due) {

			$cOperation = \journal\Operation::model()
				->select(['id', 'type', 'amount', 'lettering'])
				->whereHash('IN', $hashes)
				->whereAccountLabel('LIKE', $class.'%')
				->getCollection();

			$debit = round(array_sum($cOperation->find(fn(\journal\Operation $eOperation) => $eOperation['type'] === \journal\Operation::DEBIT)->getColumn('amount')), 2);
			$credit = round(array_sum($cOperation->find(fn(\journal\Operation $eOperation) => $eOperation['type'] === \journal\Operation::CREDIT)->getColumn('amount')), 2);

			$this->assertEquals(3, $cOperation->count(), $class.' : trois lignes, celle de la facture et celle de chaque règlement');
			$this->assertEquals([$due, $due], [$debit, $credit], $class.' : les règlements soldent ce que la facture a porté, au centime');

			$letteringsClass = array_values(array_unique($cOperation->getColumn('lettering')));

			$this->assertEquals(1, count($letteringsClass), $class.' : les trois lignes portent la même lettre');
			$this->assertDiffer(NULL, $letteringsClass[0], $class.' : qui est bien posée');

			$letterings[] = $letteringsClass[0];

		}

		$this->assertDiffer($letterings[0], $letterings[1], 'chaque compte a sa propre lettre');

	}

	private function rowOf(array $rows, int $thirdPartyId): ?array {

		foreach($rows as $row) {
			if($row['eThirdParty']->notEmpty() and $row['eThirdParty']['id'] === $thirdPartyId) {
				return $row;
			}
		}

		return NULL;

	}

}
?>
