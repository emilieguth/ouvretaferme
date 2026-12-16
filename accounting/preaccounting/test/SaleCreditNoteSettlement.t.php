<?php
namespace preaccounting;

/**
 * Le rapprochement compensé côté vente (bout 20 de l'étude de l'engagement, deuxième commit) : le
 * miroir de `PurchaseCreditNoteSettlement`. Une facture de commercialisation F de 120, un avoir A de
 * 60 sur le même client, et un seul virement reçu de 60 : le client a déduit son avoir.
 *
 * Le geste est celui de l'écran de rapprochement. L'avoir d'abord, de sens contraire au virement, qui
 * porte ce qu'il reste à rapprocher de 60 à 120, puis la facture pour ces 120. Chaque règlement naît
 * au signe de son document.
 *
 * À l'engagement, chaque document entre contre le 411 et chaque règlement solde le sien : une ligne de
 * 411 par document, un groupe lettré par document (décision D4 de l'étude), et la TVA collectée passe
 * de l'attente au collecté pour le net. Au livre des recettes, rien n'entre avant l'argent, et les deux
 * règlements écrivent le produit net du virement, sans tiers ni lettre.
 *
 * Les factures électroniques émises, dans leurs deux écritures d'avoir, et la vente seule sont
 * éprouvées par `bank/ReconciliationCreditNote`, au niveau du geste.
 *
 * Lancement : dev/test package=preaccounting file=SaleCreditNoteSettlement
 */
class SaleCreditNoteSettlementTest extends FecFixtureTest {

	public function testCompensatedSettlementAcrossRegimes(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');
			$vatRate = $hasVat ? 20.0 : 0.0;
			$vatNet = $hasVat ? 10.00 : 0.0;

			$this->setRegime($accountingMode);

			$eInvoiceF = $this->createDatedInvoice(120.00, $vatRate);
			$eInvoiceA = $this->createDatedInvoice(-60.00, $vatRate);
			$eCashflow = $this->createCashflowOnBankAccount(\bank\Cashflow::CREDIT, 60.00, 'Virement client compensé du décor');

			$this->assertTrue(\selling\InvoiceLib::getById($eInvoiceA['id'])->isCreditNote(), $label.' : la facture négative est un avoir');

			// Le geste, dans l'ordre de l'écran

			$this->assertTrue($this->reconcile($eInvoiceF, $eCashflow, 120.00)->has('Reconciliation::amount.tooHigh'), $label.' : 120 ne tiennent pas dans un virement de 60');
			$this->assertEquals(60.00, $this->getMissing($eCashflow), $label.' : et rien n\'est rapproché');

			$this->assertTrue($this->reconcile($eInvoiceA, $eCashflow, 90.00)->has('Reconciliation::amount.tooHigh'), $label.' : un avoir de 60 ne compense pas 90');

			$this->assertTrue($this->reconcile($eInvoiceA, $eCashflow, 60.00)->ok(), $label.' : l\'avoir de vente est accepté sur le virement qui le déduit');
			$this->assertEquals(120.00, $this->getMissing($eCashflow), $label.' : il porte le reste à rapprocher à 120');
			$this->assertEquals(\bank\Cashflow::PARTIAL, \bank\CashflowLib::getById($eCashflow['id'])['reconciliationStatus'], $label.' : le virement est rapproché en partie');

			$this->assertTrue($this->reconcile($eInvoiceF, $eCashflow, 120.00)->ok(), $label.' : la facture de 120 entre alors');
			$this->assertEquals(0.0, $this->getMissing($eCashflow), $label.' : il ne reste rien à rapprocher');
			$this->assertEquals(\bank\Cashflow::TOTAL, \bank\CashflowLib::getById($eCashflow['id'])['reconciliationStatus'], $label.' : le virement est rapproché en entier');

			$ePaymentA = $this->getPaymentOnCashflow($eInvoiceA, $eCashflow);
			$ePaymentF = $this->getPaymentOnCashflow($eInvoiceF, $eCashflow);

			$this->assertEquals(-60.00, $ePaymentA['amountIncludingVat'], $label.' : le règlement de l\'avoir suit le signe de son document');
			$this->assertEquals(120.00, $ePaymentF['amountIncludingVat'], $label.' : le règlement de la facture vaut 120');

			$amounts = \bank\Reconciliation::model()
				->select(['id', 'amount'])
				->whereCashflow($eCashflow)
				->sort(['id' => SORT_ASC])
				->getCollection()
				->getColumn('amount');

			$this->assertEquals([-60.00, 120.00], $amounts, $label.' : deux rapprochements, au sens de l\'argent de chacun : '.implode(', ', $amounts));

			foreach(['A' => $eInvoiceA, 'F' => $eInvoiceF] as $name => $eInvoice) {
				$this->assertEquals(\selling\Invoice::PAID, \selling\InvoiceLib::getById($eInvoice['id'])['paymentStatus'], $label.' : '.$name.' est réglée');
			}

			// Un avoir plus grand que le virement : ce que le virement apporte ne borne pas ce qui le
			// compense, seul ce que l'avoir vaut le borne.
			$eInvoiceSmall = $this->createDatedInvoice(90.00, $vatRate);
			$eInvoiceLarge = $this->createDatedInvoice(-60.00, $vatRate);
			$eCashflowSmall = $this->createCashflowOnBankAccount(\bank\Cashflow::CREDIT, 30.00, 'Petit virement client compensé du décor');

			$this->assertTrue($this->reconcile($eInvoiceLarge, $eCashflowSmall, 60.00)->ok(), $label.' : un avoir de 60 compense un virement de 30');
			$this->assertTrue($this->reconcile($eInvoiceSmall, $eCashflowSmall, 90.00)->ok(), $label.' : dont la facture de 90 fait le reste');
			$this->assertEquals(0.0, $this->getMissing($eCashflowSmall), $label.' : 90 moins 60, le virement de 30 est rapproché en entier');

			// L'import en comptabilité, mois des documents puis mois du virement

			$this->import($this->getDocumentMonth());
			$this->import($this->getPaymentMonth());

			$hashes = [
				'A' => \selling\InvoiceLib::getById($eInvoiceA['id'])['accountingHash'],
				'F' => \selling\InvoiceLib::getById($eInvoiceF['id'])['accountingHash'],
				'règlement de A' => \payment\PaymentLib::getById($ePaymentA['id'])['accountingHash'],
				'règlement de F' => \payment\PaymentLib::getById($ePaymentF['id'])['accountingHash'],
			];

			$settlement = [$hashes['règlement de A'], $hashes['règlement de F']];

			foreach($settlement as $hash) {
				$this->assertDiffer(NULL, $hash, $label.' : les deux parts du virement sont importées');
			}

			if($accountingMode === \financialYear\FinancialYear::ACCOUNTING) {

				$this->assertEquals(-60.00, $this->sumClass([$hashes['A']], \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS), $label.' : A au crédit du client');
				$this->assertEquals(120.00, $this->sumClass([$hashes['F']], \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS), $label.' : F au débit du client');

				$this->assertEquals(
					[[\journal\Operation::CREDIT, 120.00], [\journal\Operation::DEBIT, 60.00]],
					$this->getCustomerLines($settlement),
					$label.' : une ligne de 411 par document, 120 et 60 en sens inverse'
				);

				$this->assertEquals(60.00, $this->sumClass($settlement, \account\AccountSetting::BANK_ACCOUNT_CLASS), $label.' : la banque au débit du virement, 60');
				$this->assertEquals($vatNet, $this->sumClass($settlement, \account\AccountSetting::VAT_SELL_PENDING_CLASS), $label.' : l\'attente soldée pour la TVA nette');
				$this->assertEquals(-$vatNet, $this->sumClass($settlement, \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT), $label.' : la TVA nette de 60 TTC devient collectée');
				$this->assertEquals(0.0, $this->sumClass($settlement, self::ACCOUNT_SALE), $label.' : aucun produit au règlement');

				$everything = array_values($hashes);

				$this->assertEquals(0.0, $this->sumClass($everything, \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS), $label.' : le client est soldé');
				$this->assertEquals(0.0, $this->sumClass($everything, \account\AccountSetting::VAT_SELL_PENDING_CLASS), $label.' : plus de TVA en attente');
				$this->assertEquals(-(60.00 - $vatNet), $this->sumClass($everything, self::ACCOUNT_SALE), $label.' : le produit de F moins A');

				$letterA = $this->getLetters([$hashes['A'], $hashes['règlement de A']]);
				$letterF = $this->getLetters([$hashes['F'], $hashes['règlement de F']]);

				foreach(['A' => $letterA, 'F' => $letterF] as $name => $letters) {
					$this->assertEquals(2, count($letters), $label.' : '.$name.' et son règlement sont lettrés, 2 lignes');
					$this->assertEquals(1, count(array_unique($letters)), $label.' : '.$name.' et son règlement partagent une lettre : '.implode(', ', $letters));
				}

				$this->assertEquals(2, count(array_unique(array_merge($letterA, $letterF))), $label.' : un groupe lettré par document, le virement en solde deux');

			} else {

				$this->assertEquals(NULL, $hashes['A'], $label.' : l\'avoir n\'a pas d\'empreinte, son règlement porte tout');
				$this->assertEquals(NULL, $hashes['F'], $label.' : la facture non plus');

				// Le livre des recettes n'écrit que le côté des produits, sur son compte unique
				$this->assertEquals(0.0, $this->sumClass($settlement, \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS), $label.' : pas de client');
				$this->assertEquals(-(60.00 - $vatNet), $this->sumClass($settlement, \account\AccountSetting::PRODUCT_SOLD_ACCOUNT_CLASS), $label.' : le produit net du virement');
				$this->assertEquals([], $this->getLetters($settlement), $label.' : rien à lettrer');

			}

		});

	}

	/** Une facture de commercialisation au premier jour de l'exercice, dont le mois est donc échu. */
	private function createDatedInvoice(float $amount, float $vatRate): \selling\Invoice {

		$eInvoice = $this->createInvoice($this->createSaleWithItems([[$amount, $vatRate]], withPayment: FALSE));

		\selling\Invoice::model()->update($eInvoice, ['date' => $this->getFinancialYear()['startDate']]);

		return \selling\InvoiceLib::getById($eInvoice['id']);

	}

	/**
	 * Le geste de l'écran : le formulaire poste un montant positif, `build()` lui rend son sens, et
	 * `ReconciliationLib::create()` fait naître le règlement. Le refus est rendu, pas levé : le cas le lit.
	 */
	private function reconcile(\selling\Invoice $eInvoice, \bank\Cashflow $eCashflow, float $amount): \FailWatch {

		$this->setAdminOnline();

		\structure\Structure::setConnected($this->getStructureFull());

		$fw = new \FailWatch();

		$eReconciliation = new \bank\Reconciliation(['source' => \bank\Reconciliation::INVOICE]);

		$eReconciliation->build(\bank\ReconciliationLib::getPropertiesCreate(), [
			'source' => \bank\Reconciliation::INVOICE,
			'cashflow' => $eCashflow['id'],
			'invoice' => $eInvoice['id'],
			'paymentMethod' => $this->getMethodTransfer()['id'],
			'amount' => $amount,
		]);

		if($fw->ok()) {
			\bank\ReconciliationLib::create($eReconciliation);
		}

		return $fw;

	}

	private function getMissing(\bank\Cashflow $eCashflow): float {

		return round(\bank\CashflowLib::getById($eCashflow['id'])->getReconciliationMissing(), 2);

	}

	private function getPaymentOnCashflow(\selling\Invoice $eInvoice, \bank\Cashflow $eCashflow): \payment\Payment {

		return \payment\PaymentTransactionLib::getAll(\selling\InvoiceLib::getById($eInvoice['id']))
			->find(fn(\payment\Payment $ePayment) => $ePayment['cashflow']->notEmpty() and $ePayment['cashflow']->is($eCashflow), limit: 1, default: new \payment\Payment());

	}

	/** Le mois des documents : le premier de l'exercice, échu par construction. */
	private function getDocumentMonth(): string {

		return substr($this->getFinancialYear()['startDate'], 0, 7).'-01';

	}

	/** Le mois du virement : celui du jour. */
	private function getPaymentMonth(): string {

		return substr(\Clock::date(), 0, 7).'-01';

	}

	private function import(string $from): void {

		$this->setAdminOnline();

		ImportLib::do($this->getStructureAccounting(), 'invoice', $from, $this->getRegister(), \invoicing\Invoicing::OUT);

	}

	/** Le solde signé d'une classe sur plusieurs pièces. */
	private function sumClass(array $hashes, string $class): float {

		$sum = 0.0;

		foreach($hashes as $hash) {
			$sum += $this->sumFromClass($this->aggregateOperations($hash), $class);
		}

		return round($sum, 2);

	}

	/** Les lignes de 411 de ces pièces, sens et montant, triées pour ne pas dépendre de l'ordre d'import. */
	private function getCustomerLines(array $hashes): array {

		$cOperation = \journal\Operation::model()
			->select(['id', 'accountLabel', 'type', 'amount'])
			->whereHash('IN', $hashes)
			->getCollection();

		$lines = [];

		foreach($cOperation as $eOperation) {
			if(\account\AccountLabelLib::isFromClass($eOperation['accountLabel'], \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS)) {
				$lines[] = [$eOperation['type'], (float)$eOperation['amount']];
			}
		}

		sort($lines);

		return $lines;

	}

	/** Les lettres des lignes de tiers de ces pièces. */
	private function getLetters(array $hashes): array {

		return \journal\Operation::model()
			->select(['id', 'lettering'])
			->whereHash('IN', $hashes)
			->whereLettering('!=', NULL)
			->getCollection()
			->getColumn('lettering');

	}

}
?>
