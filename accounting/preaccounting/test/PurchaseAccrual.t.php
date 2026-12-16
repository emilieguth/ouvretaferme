<?php
namespace preaccounting;

/**
 * Les achats à l'engagement (bout 23 de l'étude, lot 3) : le filet des factures électroniques reçues.
 *
 * Une facture reçue entre à sa date, charge et TVA contre le 401 du fournisseur, et son règlement
 * rapproché solde le 401 à la date du mouvement (bouts 11 à 13). `FecAccrual` n'éprouvait ce sens
 * que sur un cas, assujetti et réglé en entier. Ce fichier parcourt le reste :
 * - les quatre régimes, l'assujettissement étant celui de la structure qui reçoit la facture et non
 *   celui de la facture : un fournisseur facture sa TVA à une structure qui ne la déduit pas ;
 * - le règlement partiel, qui ne solde du 401 et de la TVA en attente que sa part ;
 * - la facture dont la ligne porte un compte d'immobilisation, datée de la facture et non du
 *   règlement : c'est de cette date que la fiche de l'immobilisation tire son acquisition.
 *
 * Lancement : dev/test package=preaccounting file=PurchaseAccrual
 */
class PurchaseAccrualTest extends FecFixtureTest {

	private const ACCOUNT_ASSET = '2154';
	private const ACCOUNT_SUPPLY = '606';

	/** Les quatre régimes sur une facture reçue de 120,00 dont 20,00 de TVA, réglée par virement rapproché. */
	public function testPurchaseAcrossRegimes(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			[$eInvoicing, $ePayment] = $this->createPurchaseReconciled(120.00, 20.0, 120.00);

			$fec = $this->generate($eInvoicing);

			$document = $this->aggregateFec($this->linesOf($fec, $eInvoicing['id']));
			$payment = $this->aggregateFec($this->linesOf($fec, $ePayment['id']));
			$all = $this->aggregateFec($fec);

			$vat = $hasVat ? 20.00 : 0.0;

			// Le livre des recettes range tout achat au compte 60, la comptabilité complète au compte de la ligne : la classe 60 lit les deux
			$this->assertEquals(120.00 - $vat, $this->sumFromClass($all, (string)\account\AccountSetting::CHARGE_BUY_ACCOUNT_CLASS), $label.' : la charge vaut le HT pour qui déduit la TVA, le TTC sinon');
			$this->assertEquals($vat, round($this->sumFromClass($all, \account\AccountSetting::VAT_BUY_CLASS_ACCOUNT) + $this->sumFromClass($all, \account\AccountSetting::VAT_BUY_PENDING_CLASS), 2), $label.' : la TVA déductible n\'existe que pour une structure assujettie');

			if($accountingMode === \financialYear\FinancialYear::ACCOUNTING) {

				$this->assertEquals(-120.00, $this->sumFromClass($document, \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS), $label.' : le fournisseur au crédit du TTC, à la date de la facture');
				$this->assertEquals(0.0, $this->sumFromClass($document, \account\AccountSetting::BANK_ACCOUNT_CLASS), $label.' : pas de banque dans la pièce de la facture');
				$this->assertEquals(120.00, $this->sumFromClass($payment, \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS), $label.' : le fournisseur soldé par le règlement');
				$this->assertEquals(0.0, $this->sumFromClass($payment, self::ACCOUNT_PURCHASE), $label.' : aucune charge dans la pièce du règlement');
				$this->assertEquals(-120.00, $this->sumFromClass($payment, \account\AccountSetting::BANK_ACCOUNT_CLASS), $label.' : la banque au crédit du réglé, dans la pièce du règlement');
				$this->assertEquals([0.0, 0.0], [round(array_sum($document), 2), round(array_sum($payment), 2)], $label.' : chaque pièce est équilibrée');

			} else {

				$this->assertEquals(0.0, $this->sumFromClass($all, \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS), $label.' : pas de fournisseur au livre des recettes');
				$this->assertEquals(0.0, $this->sumFromClass($all, \account\AccountSetting::VAT_BUY_PENDING_CLASS), $label.' : ni de TVA en attente');
				$this->assertEquals(0.0, $this->sumFromClass($all, \account\AccountSetting::BANK_ACCOUNT_CLASS), $label.' : ni de banque, le registre des achats ne porte que la charge et sa TVA');

			}

		});

	}

	/**
	 * Une structure non assujettie reçoit une facture à deux taux sur deux comptes : chaque compte de
	 * charge prend son TTC, quelle que soit la tenue, et aucun compte de TVA n'est écrit.
	 */
	public function testUnregisteredStructureChargesEveryRateIncludingVat(): void {

		if(
			$this->requireFinancialYear() === FALSE or
			$this->assertTrue($this->getAccounts()->find(fn($eAccount) => $eAccount['class'] === self::ACCOUNT_SUPPLY)->notEmpty(), 'le plan du décor porte le compte '.self::ACCOUNT_SUPPLY) === FALSE
		) {
			return;
		}

		$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
		$this->setHasVat(FALSE);

		foreach([\financialYear\FinancialYear::ACCRUAL, \financialYear\FinancialYear::CASH] as $accountingType) {

			$this->setAccountingType($accountingType);

			$eInvoicing = $this->createInvoicingIn(225.50, 20.0, [
				'date' => $this->getFinancialYear()['startDate'],
				'priceExcludingVat' => 200.00,
				'vat' => 25.50,
				'vatByRate' => [
					['vatRate' => 20.0, 'amount' => 100.00, 'vat' => 20.00],
					['vatRate' => 5.5, 'amount' => 100.00, 'vat' => 5.50],
				],
			]);

			\invoicing\Line::model()
				->whereInvoicing($eInvoicing)
				->whereVatRate(5.5)
				->update(['accountNumber' => self::ACCOUNT_SUPPLY]);

			$this->createPaymentOnInvoicing($eInvoicing, 225.50, $this->createCashflowOnBankAccount(\bank\Cashflow::DEBIT, 225.50, 'Virement fournisseur du décor'));

			$all = $this->aggregateFec($this->generate(InvoicingLib::getByIds([$eInvoicing['id']])->first()));

			$this->assertEquals(
				[120.00, 105.50, 0.0, -225.50, 0.0],
				[
					$this->sumFromClass($all, self::ACCOUNT_PURCHASE),
					$this->sumFromClass($all, self::ACCOUNT_SUPPLY),
					$this->sumFromClass($all, \account\AccountSetting::VAT_CLASS),
					$this->sumFromClass($all, \account\AccountSetting::BANK_ACCOUNT_CLASS),
					round(array_sum($all), 2),
				],
				$accountingType.' : chaque compte de charge prend son TTC, sans aucun compte de TVA, et l\'écriture est équilibrée'
			);

		}

	}

	/**
	 * Une structure devenue redevable en cours d'exercice : la facture reçue avant le changement se
	 * charge TTC, celle reçue après déduit sa TVA. L'assujettissement se lit à la date de la facture
	 * dans l'historique, et non dans la réponse du jour, qui vaut pour les deux.
	 */
	public function testPurchaseFollowsTheRegimeAtTheInvoiceDate(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$before = $this->getFinancialYear()['startDate'];
		$effectiveAt = date('Y-m-d', strtotime($before.' + 1 day'));
		$after = \Clock::date();

		if($this->assertTrue($after > $effectiveAt, 'prémisse : le jour tombe au moins deux jours après le début de l\'exercice') === FALSE) {
			return;
		}

		$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
		$this->setAccountingType(\financialYear\FinancialYear::ACCRUAL);
		$this->setHasVat(TRUE);

		$eConfigurationHistory = new \structure\ConfigurationHistory([
			'structure' => $this->eStructure,
			'field' => 'hasVat',
			'value' => ['hasVat' => TRUE],
			'effectiveAt' => $effectiveAt,
		]);

		\structure\ConfigurationHistory::model()->insert($eConfigurationHistory);

		foreach([
			'avant le changement' => [$before, 120.00, 0.0],
			'après le changement' => [$after, 100.00, 20.00],
		] as $label => [$date, $charge, $vat]) {

			$eInvoicing = $this->createInvoicingIn(120.00, 20.0, ['date' => $date]);

			$all = $this->aggregateFec($this->generate(InvoicingLib::getByIds([$eInvoicing['id']])->first()));

			$this->assertEquals(
				[$charge, $vat],
				[
					$this->sumFromClass($all, (string)\account\AccountSetting::CHARGE_BUY_ACCOUNT_CLASS),
					round($this->sumFromClass($all, \account\AccountSetting::VAT_BUY_CLASS_ACCOUNT) + $this->sumFromClass($all, \account\AccountSetting::VAT_BUY_PENDING_CLASS), 2),
				],
				$label.' : la charge et la TVA déductible suivent l\'assujettissement à la date de la facture'
			);

		}

	}

	/** Un règlement de la moitié d'une facture à la TVA exigible à l'encaissement : le 401 et la TVA en attente ne bougent que de leur moitié. */
	public function testPartialPaymentSettlesItsShareOfThePurchase(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);
		$this->setHasVat(TRUE);

		[$eInvoicing, $ePayment] = $this->createPurchaseReconciled(120.00, 20.0, 60.00, properties: self::VAT_DUE_ON_PAYMENT);

		$fec = $this->generate($eInvoicing);

		$document = $this->aggregateFec($this->linesOf($fec, $eInvoicing['id']));
		$payment = $this->aggregateFec($this->linesOf($fec, $ePayment['id']));
		$all = $this->aggregateFec($fec);

		$this->assertEquals(-120.00, $this->sumFromClass($document, \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS), 'la facture porte le TTC entier au crédit du fournisseur');
		$this->assertEquals(60.00, $this->sumFromClass($payment, \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS), 'le règlement n\'en solde que la moitié');
		$this->assertEquals(-60.00, $this->sumFromClass($all, \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS), 'il reste 60,00 dus au fournisseur');
		$this->assertEquals(10.00, $this->sumFromClass($all, \account\AccountSetting::VAT_BUY_PENDING_CLASS), 'et 10,00 de TVA en attente');
		$this->assertEquals(10.00, $this->sumFromClass($all, \account\AccountSetting::VAT_BUY_CLASS_ACCOUNT), 'pour 10,00 devenus déductibles');

	}

	/** Une facture d'immobilisation est datée de la facture : le règlement, plus tard, n'y change rien. */
	public function testAssetPurchaseIsDatedFromTheInvoice(): void {

		if(
			$this->requireFinancialYear() === FALSE or
			$this->assertTrue($this->getAccounts()->find(fn($eAccount) => $eAccount['class'] === self::ACCOUNT_ASSET)->notEmpty(), 'le plan du décor porte le compte '.self::ACCOUNT_ASSET) === FALSE
		) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);
		$this->setHasVat(TRUE);

		[$eInvoicing, $ePayment] = $this->createPurchaseReconciled(1200.00, 20.0, 1200.00, self::ACCOUNT_ASSET);

		$fec = $this->generate($eInvoicing);

		$linesAsset = array_values(array_filter($fec, fn($line) => \account\AccountLabelLib::isFromClass($line[FecLib::FEC_COLUMN_ACCOUNT_LABEL], self::ACCOUNT_ASSET)));

		$this->assertEquals(1, count($linesAsset), 'l\'immobilisation entre par une seule ligne');
		$this->assertEquals([1000.00, date('Ymd', strtotime($this->getFinancialYear()['startDate'])), $eInvoicing['id']], [$linesAsset[0][FecLib::FEC_COLUMN_DEBIT], $linesAsset[0][FecLib::FEC_COLUMN_DATE], $linesAsset[0][FecLib::EXTRA_FEC_COLUMN_ELEMENT_ID]], 'au débit du HT, à la date de la facture, dans la pièce de la facture');
		$this->assertEquals(0.0, $this->sumFromClass($this->aggregateFec($this->linesOf($fec, $ePayment['id'])), self::ACCOUNT_ASSET), 'et pas dans celle du règlement');

	}

	/**
	 * Une facture reçue datée du premier jour de l'exercice, réglée par un virement du jour rapproché,
	 * relue telle que `FecInvoicingLib` la ventile.
	 *
	 * @return array{0: \invoicing\Invoicing, 1: \payment\Payment}
	 */
	private function createPurchaseReconciled(float $amountIncludingVat, float $vatRate, float $paid, string $accountNumber = self::ACCOUNT_PURCHASE, array $properties = []): array {

		$eInvoicing = $this->createInvoicingIn($amountIncludingVat, $vatRate, $properties + ['date' => $this->getFinancialYear()['startDate']]);

		if($accountNumber !== self::ACCOUNT_PURCHASE) {
			\invoicing\Line::model()->whereInvoicing($eInvoicing)->update(['accountNumber' => $accountNumber]);
		}

		$ePayment = $this->createPaymentOnInvoicing($eInvoicing, $paid, $this->createCashflowOnBankAccount(\bank\Cashflow::DEBIT, $paid, 'Virement fournisseur du décor'));

		return [InvoicingLib::getByIds([$eInvoicing['id']])->first(), $ePayment];

	}

	private function generate(\invoicing\Invoicing $eInvoicing): array {

		[$fec, ] = new FecInvoicingLib($this->getAccounts(), search: $this->getSearch(), cInvoicing: new \Collection([$eInvoicing]))->generate();

		return $fec;

	}

	private function linesOf(array $fec, int $elementId): array {

		return array_values(array_filter($fec, fn($line) => $line[FecLib::EXTRA_FEC_COLUMN_ELEMENT_ID] === $elementId));

	}

	/** L'assujettissement de la structure, écrit en base et relu par la structure connectée, qui le mémoïse. */
	private function setHasVat(bool $hasVat): void {

		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

	}

}
?>
