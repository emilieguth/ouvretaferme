<?php
namespace financialYear;

/**
 * Ce que le journal garde en produit d'une souscription d'abonnement une fois la clôture écrite, avoirs compris : la
 * part des livraisons faites au dernier jour, au centime, quels que soient les livraisons annulées, la résiliation et
 * le règlement partiel.
 *
 * - à l'engagement, une livraison annulée par son avoir remboursé, sur un prix que 6 ne divise pas : la facture moins
 *   l'avoir moins le report font le livré ;
 * - résiliée après des livraisons faites, la finale et l'avoir des livraisons annulées : le livré reste en produit, et
 *   rien n'est reporté ;
 * - résiliée sans rien de pris, la vente annulée : la clôture ne propose rien ;
 * - en trésorerie, à deux taux et réglée en partie : le reporté et le gardé font le produit entré, le gardé est le
 *   livré, et aucun compte de produit n'est débité de plus que ce que la souscription y a fait entrer ;
 * - une livraison annulée sans avoir, l'écart d'un avoir ancien ayant déjà rendu sa part : le report reste plafonné
 *   par le produit net, et l'exercice garde le livré.
 *
 * L'abonnement est posé par `createPassSale()` du décor FEC, ses factures par `createInvoice()`, et l'import du mois les
 * porte au journal. Les avoirs, la résiliation et les annulations sont posés comme `pass\PassLib::cancel()` et
 * `pass\PassLib::refund()` les écrivent, une structure ouverte aux abonnements que le décor de la comptabilité n'a pas
 * étant nécessaire au geste lui-même.
 *
 * Lancement : dev/test package=financialYear file=ClosingDeferralPassJournal
 */
class ClosingDeferralPassJournalTest extends \preaccounting\FecFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	/**
	 * 10,00 € en 6 livraisons, cinq parts de 1,66 € et une dernière de 1,70 €, 2 faites et la sixième annulée par son
	 * avoir de 1,70 €, remboursé : la facture fait entrer 9,48 € HT, l'avoir en retire 1,61 €, le report prend les trois
	 * parts de 1,66 € qui restent, 4,72 €, et l'exercice garde 3,15 €, le hors taxe des deux parts livrées. Sans TVA,
	 * 10,00 €, 1,70 €, 4,98 € et 3,32 €.
	 */
	public function testAccrualCanceledRefunded(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		foreach([TRUE, FALSE] as $hasVat) {

			$label = $hasVat ? 'TVA' : 'sans TVA';

			$this->setRegime(FinancialYear::ACCOUNTING);
			$this->setHasVat($hasVat);

			$operationLast = $this->getOperationLast();

			$eSale = $this->createPassSale(6, 2, $hasVat, [[10.00, 5.5]]);
			$this->createInvoice($eSale);

			$eInvoiceCredit = $this->createCreditNote($eSale, 1.70, $hasVat, [6]);
			$this->refund($eInvoiceCredit, 1.70);

			$this->import();

			$product = -$this->getBalance($operationLast, (string)\account\AccountSetting::PRODUCT_ACCOUNT_CLASS);

			$this->assertEquals($hasVat ? 7.87 : 8.30, $product, $label.' : la facture moins l\'avoir au produit');

			$deferral = $this->findDeferral($eSale);

			if($this->assertEquals([$hasVat ? 4.72 : 4.98, 3, 6], [$deferral['amountExcludingVat'] ?? NULL, $deferral['deliveriesRemaining'] ?? NULL, $deferral['deliveriesTotal'] ?? NULL], $label.' : les trois parts qui restent au 487') === FALSE) {
				continue;
			}

			$this->writeDeferral([['isChecked' => TRUE] + $deferral]);

			$this->assertEquals(
				$hasVat ? 3.15 : 3.32,
				-$this->getBalance($operationLast, (string)\account\AccountSetting::PRODUCT_ACCOUNT_CLASS),
				$label.' : l\'exercice garde au produit le hors taxe des deux parts livrées'
			);

		}

	}

	/**
	 * Résiliée après 2 livraisons faites sur 6, à 10,00 € : la finale fait entrer les 10,00 € et l'avoir des quatre
	 * livraisons annulées rend 6,68 €, ce que la vente porte moins les deux parts livrées (`pass\PassLib::getRefundRates()`).
	 * Le produit est la part livrée, 3,15 € HT ou 3,32 € sans TVA, et rien n'est reporté ni constaté.
	 */
	public function testAccrualCanceledAfterDeliveries(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		foreach([TRUE, FALSE] as $hasVat) {

			$label = $hasVat ? 'TVA' : 'sans TVA';

			$this->setRegime(FinancialYear::ACCOUNTING);
			$this->setHasVat($hasVat);

			$operationLast = $this->getOperationLast();

			$eSale = $this->createPassSale(6, 2, $hasVat, [[10.00, 5.5]]);
			$this->createInvoice($eSale);
			$this->createCreditNote($eSale, 6.68, $hasVat, [3, 4, 5, 6]);

			$this->import();

			$this->assertEquals(
				$hasVat ? [9.48, -6.33] : [10.0, -6.68],
				[$this->getProductOfDocument($operationLast, TRUE), $this->getProductOfDocument($operationLast, FALSE)],
				$label.' : la finale au crédit du produit, l\'avoir au débit'
			);
			$this->assertEquals($hasVat ? 3.15 : 3.32, -$this->getBalance($operationLast, (string)\account\AccountSetting::PRODUCT_ACCOUNT_CLASS), $label.' : la part livrée reste en produit');
			$this->assertEquals([NULL, NULL], [$this->findDeferral($eSale), $this->findAccrual($eSale)], $label.' : ni report ni constatation');

		}

	}

	/** Résiliée sans règlement ni livraison prise : la vente est annulée, ses livraisons le sont sans avoir, rien n'est proposé. */
	public function testCanceledNothingTaken(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			$eSale = $this->createPassSale(6, 0, $hasVat, [[10.00, 5.5]]);

			// Sans SaleLib : `pass\PassLib::cancel()` annule la vente d'un abonnement dont rien n'est pris, sans facture ni livraison faite
			\selling\Sale::model()->update($eSale, ['preparationStatus' => \selling\Sale::CANCELED]);

			// Sans DeliveryLib::cancel() : la résiliation annule les livraisons d'une vente annulée sans leur faire d'avoir
			\pass\Delivery::model()
				->wherePass($eSale['pass'])
				->update(['status' => \pass\Delivery::CANCELED]);

			$this->assertEquals([NULL, NULL], [$this->findDeferral($eSale), $this->findAccrual($eSale)], $label.' : ni report ni constatation');

		});

	}

	/**
	 * En trésorerie, 17,00 € en 6 livraisons à deux taux, 10,00 € à 5,5 % et 7,00 € à 20 %, 2 faites, réglée 12,00 € :
	 * une livraison vaut 2,83 €, partagés 1,66 € et 1,17 € à la première, 1,67 € et 1,16 € à la deuxième, au plus fort
	 * reste. Le report et ce que l'exercice garde font le produit entré, l'exercice garde le hors taxe des deux livraisons,
	 * 3,16 € et 1,94 €, 5,10 €, ou leurs 5,66 € sans TVA, et chaque compte de produit reste au crédit. Sans TVA, la
	 * structure vend à un seul taux, nul.
	 */
	public function testCashTwoRatesPartlyPaid(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		foreach([TRUE, FALSE] as $hasVat) {

			$label = $hasVat ? 'TVA' : 'sans TVA';

			$this->setAccountingMode(FinancialYear::ACCOUNTING);
			$this->setAccountingType(FinancialYear::CASH);
			$this->setHasVat($hasVat);

			$operationLast = $this->getOperationLast();

			$eSale = $this->createPassSale(6, 2, $hasVat, [[10.00, 5.5], [7.00, 20.0]]);
			$eInvoice = $this->createInvoice($eSale);

			$this->addPaymentReconciled($eInvoice, 12.00);
			$this->import();

			$this->assertEquals(
				$hasVat ? ['5.5' => 3.16, '20' => 1.94] : ['0' => 5.66],
				\pass\DeliveryLib::getSharesAt($this->eStructure, [$eSale['pass']['id']], \Clock::date())[$eSale['pass']['id']]['delivered'] ?? [],
				$label.' : décor, le hors taxe livré de chaque taux'
			);

			$entered = $this->getProductByAccount($operationLast, (string)\account\AccountSetting::PRODUCT_ACCOUNT_CLASS);
			$product = round(array_sum($entered), 2);

			$deferral = $this->findDeferral($eSale);

			if($this->assertTrue($deferral !== NULL, $label.' : un report') === FALSE) {
				continue;
			}

			$this->writeDeferral([['isChecked' => TRUE] + $deferral]);

			$kept = $this->getProductByAccount($operationLast, (string)\account\AccountSetting::PRODUCT_ACCOUNT_CLASS);

			$this->assertEquals($product, round($deferral['amountExcludingVat'] + array_sum($kept), 2), $label.' : le reporté et le gardé font le produit entré');
			$this->assertEquals($hasVat ? 5.10 : 5.66, round(array_sum($kept), 2), $label.' : l\'exercice garde le hors taxe livré');
			$this->assertEquals([], array_filter($kept, fn(float $amount) => $amount < 0.0), $label.' : aucun compte de produit débité de plus que ce qui y est entré');

		}

	}

	/**
	 * 0,18 € en 6 livraisons de 0,03 €, deux produits au même taux, 0,10 € et 0,08 €, 2 livraisons faites, réglée et
	 * remboursée de ses avoirs. L'avoir de la sixième, émis sous le partage d'avant `2bc0af7bb3` (chaque produit au
	 * centime inférieur par livraison, la dernière prenant le reste : 0,05 € et 0,03 €), a rendu 0,08 €, 5 centimes de
	 * plus que sa part d'aujourd'hui : la cinquième, annulée ensuite, n'a pas d'avoir (`pass\PassLib::getRefundRates()`),
	 * et sa part reste parmi celles qui restent. Le produit net des avoirs, 0,09 € HT ou 0,10 € sans TVA, moins le livré,
	 * 0,06 €, plafonne le report sous les parts qui restent, 0,09 € : 0,03 € ou 0,04 € au 487, et l'exercice garde le
	 * livré, en trésorerie comme à l'engagement.
	 */
	public function testCanceledWithoutCreditNoteAfterOldShare(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		foreach([FinancialYear::CASH, FinancialYear::ACCRUAL] as $accountingType) {

			foreach([TRUE, FALSE] as $hasVat) {

				$label = $accountingType.' / '.($hasVat ? 'TVA' : 'sans TVA');

				$this->setAccountingMode(FinancialYear::ACCOUNTING);
				$this->setAccountingType($accountingType);
				$this->setHasVat($hasVat);

				$operationLast = $this->getOperationLast();

				$eSale = $this->createPassSale(6, 2, $hasVat, [[0.10, 5.5], [0.08, 5.5]]);
				$eInvoice = $this->createInvoice($eSale);

				$this->addPaymentReconciled($eInvoice, 0.18);

				// L'avoir de la sixième à 0,08 € pour une part de 0,03 € : `PassLib::refund()` ne rend plus que la part, au plus
				// l'écart, et seul le partage d'avant `2bc0af7bb3` a émis cet avoir, d'une ligne par taux comme celle-ci
				$eInvoiceCredit = $this->createCreditNote($eSale, 0.08, $hasVat, [6]);
				$this->refund($eInvoiceCredit, 0.08);

				$eDelivery = \pass\Delivery::model()
					->select(\pass\Delivery::getSelection())
					->wherePass($eSale['pass'])
					->wherePosition(5)
					->get();

				$this->assertTrue(\pass\DeliveryLib::cancel($eDelivery), $label.' : décor, la cinquième annulée');

				$eDelivery = \pass\Delivery::model()
					->select(['status', 'creditNote'])
					->whereId($eDelivery['id'])
					->get();

				if($this->assertEquals([\pass\Delivery::CANCELED, TRUE], [$eDelivery['status'], $eDelivery['creditNote']->empty()], $label.' : décor, la cinquième annulée sans avoir') === FALSE) {
					continue;
				}

				$this->import();

				$product = -$this->getBalance($operationLast, (string)\account\AccountSetting::PRODUCT_ACCOUNT_CLASS);

				// TVA : 0,10 / 1,055 = 0,0948 et 0,08 / 1,055 = 0,0758, 0,17 HT, moins l'avoir 0,08 / 1,055 = 0,0758, 0,08 ; sans TVA : 0,18 − 0,08
				$this->assertEquals($hasVat ? 0.09 : 0.10, $product, $label.' : la souscription moins l\'avoir au produit');

				$delivered = round(array_sum(\pass\DeliveryLib::getSharesAt($this->eStructure, [$eSale['pass']['id']], \Clock::date())[$eSale['pass']['id']]['delivered'] ?? []), 2);

				// Deux parts de 0,03 € TTC, 0,06 € : avec TVA 0,06 / 1,055 = 0,0569, 0,06 ; sans TVA 0,06
				$this->assertEquals(0.06, $delivered, $label.' : décor, le hors taxe des deux livraisons faites');

				$deferral = $this->findDeferral($eSale);

				if($this->assertTrue($deferral !== NULL, $label.' : un report') === FALSE) {
					continue;
				}

				// Troisième à cinquième, 0,09 € TTC, 0,09 / 1,055 = 0,0853, 0,09 HT : min(0,09 ; 0,09 − 0,06) = 0,03, sans TVA min(0,09 ; 0,10 − 0,06) = 0,04
				$this->assertEquals([$hasVat ? 0.03 : 0.04, 3], [$deferral['amountExcludingVat'], $deferral['deliveriesRemaining']], $label.' : le produit net moins le livré au 487, les trois livraisons sans avoir');

				$this->writeDeferral([['isChecked' => TRUE] + $deferral]);

				$kept = -$this->getBalance($operationLast, (string)\account\AccountSetting::PRODUCT_ACCOUNT_CLASS);

				// 0,09 − 0,03 = 0,06 avec TVA, 0,10 − 0,04 = 0,06 sans TVA : le livré
				$this->assertEquals($delivered, $kept, $label.' : l\'exercice garde le livré');
				$this->assertEquals($product, round($deferral['amountExcludingVat'] + $kept, 2), $label.' : le reporté et le gardé font le produit comptabilisé');

			}

		}

	}

	/**
	 * L'avoir de livraisons annulées de la souscription, de `$amount` TTC à 5,5 %, facturé du jour, et ces livraisons
	 * annulées par lui.
	 */
	private function createCreditNote(\selling\Sale $eSale, float $amount, bool $hasVat, array $positions): \selling\Invoice {

		$eSaleCredit = $this->createSaleWithItems([[-$amount, $hasVat ? 5.5 : 0.0]], ['deliveredAt' => \Clock::date(), 'hasVat' => $hasVat], withPayment: FALSE);
		$eInvoiceCredit = $this->createInvoice($eSaleCredit);

		// Sans build() : l'avoir d'une livraison annulée naît de `PassLib::refund()`, qui exige une structure ouverte aux
		// abonnements ; la comptabilité n'en lit que l'origine et l'abonnement, en plus de ses lignes et de sa facture
		\selling\Sale::model()->update($eSaleCredit, [
			'duplicateOf' => $eSale,
			'pass' => $eSale['pass'],
		]);

		// Sans DeliveryLib::cancel() : le cas pose des livraisons annulées par un avoir facturé dans l'exercice
		\pass\Delivery::model()
			->wherePass($eSale['pass'])
			->wherePosition('IN', $positions)
			->update(['status' => \pass\Delivery::CANCELED, 'creditNote' => $eSaleCredit]);

		return $eInvoiceCredit;

	}

	/** Le remboursement de l'avoir par virement, rapproché d'un débit du jour, comme `ImportAccrualTest::testCreditNoteRefunded()`. */
	private function refund(\selling\Invoice $eInvoiceCredit, float $amount): void {

		$this->createPayment($eInvoiceCredit, -$amount, $this->getMethodTransfer());

		$ePayment = \payment\PaymentTransactionLib::getAll($eInvoiceCredit, \payment\Payment::getSelection() + ['invoice' => \selling\Invoice::getSelection()])->first();

		\bank\ReconciliationLib::create(new \bank\Reconciliation([
			'cashflow' => $this->createCashflowOnBankAccount(\bank\Cashflow::DEBIT, $amount, 'Remboursement du décor FEC'),
			'source' => \bank\Reconciliation::INVOICE,
			'payment' => $ePayment,
			'invoice' => \selling\InvoiceLib::getById($eInvoiceCredit['id']),
			'amount' => -$amount,
		]));

	}

	/** L'import du mois, documents et règlements. */
	private function import(): void {

		$this->setAdminOnline();

		\preaccounting\ImportLib::do($this->getStructureAccounting(), 'invoice', substr(\Clock::date(), 0, 7).'-01', $this->getRegister(), \invoicing\Invoicing::OUT);

	}

	/** Le geste de la page des reports : le groupe des seules candidates données. */
	private function writeDeferral(array $selected): void {

		$eFinancialYear = $this->getFinancialYear();
		$cAccount = $this->getAccountPlan();

		ClosingDeferralLib::writeEntry(
			$eFinancialYear,
			ReconciliationLib::getEntryHolder($eFinancialYear, ReconciliationLib::CHECK_DEFERRAL, ReconciliationLib::CHECK_DEFERRAL),
			$selected,
			ClosingDeferralLib::getEntryLines($selected, $cAccount, $eFinancialYear),
			FinancialYearUi::getReconciliationDescription(ReconciliationLib::CHECK_DEFERRAL, $eFinancialYear)
		);

	}

	private function findDeferral(\selling\Sale $eSale): ?array {

		FinancialYearLib::deleteCache($this->eStructure);

		foreach(ClosingDeferralLib::getCandidates($this->getStructureAccounting(), $this->getFinancialYear(), $this->getAccountPlan()) as $candidate) {
			if($candidate['source'] === ClosingDeferralLib::SOURCE_PASS and $candidate['id'] === $eSale['id']) {
				return $candidate;
			}
		}

		return NULL;

	}

	private function findAccrual(\selling\Sale $eSale): ?array {

		FinancialYearLib::deleteCache($this->eStructure);

		foreach(ClosingAccrualLib::getCandidates($this->getStructureAccounting(), $this->getFinancialYear(), $this->getAccountPlan()) as $candidate) {
			if(in_array($candidate['source'], [ClosingAccrualLib::SOURCE_PASS, ClosingAccrualLib::SOURCE_PASS_DEPOSIT], TRUE) and $candidate['id'] === $eSale['id']) {
				return $candidate;
			}
		}

		return NULL;

	}

	private function getOperationLast(): int {

		return \journal\Operation::model()
			->select(['last' => new \Sql('MAX(id)', 'int')])
			->get()['last'] ?? 0;

	}

	/** Le solde des écritures écrites depuis `$operationLast` sur une classe de comptes, débit moins crédit. */
	private function getBalance(int $operationLast, string $class): float {

		return round(array_sum(array_map(fn(float $amount) => -$amount, $this->getProductByAccount($operationLast, $class))), 2);

	}

	/**
	 * Le solde créditeur des écritures écrites depuis `$operationLast` sur une classe de comptes, crédit moins débit,
	 * sous chaque compte.
	 *
	 * @return array<string, float>
	 */
	private function getProductByAccount(int $operationLast, string $class): array {

		$balances = [];

		foreach(\journal\Operation::model()
			->select(['type', 'amount', 'accountLabel'])
			->whereId('>', $operationLast)
			->whereAccountLabel('LIKE', $class.'%')
			->getCollection() as $eOperation) {

			$credit = ($eOperation['type'] === \journal\Operation::CREDIT) ? $eOperation['amount'] : -$eOperation['amount'];
			$balances[$eOperation['accountLabel']] = round(($balances[$eOperation['accountLabel']] ?? 0.0) + $credit, 2);

		}

		return $balances;

	}

	/** Le produit des écritures de produit écrites depuis `$operationLast`, au crédit (la facture) ou au débit (l'avoir). */
	private function getProductOfDocument(int $operationLast, bool $isCredit): float {

		$amount = \journal\Operation::model()
			->whereId('>', $operationLast)
			->whereAccountLabel('LIKE', \account\AccountSetting::PRODUCT_ACCOUNT_CLASS.'%')
			->whereType($isCredit ? \journal\Operation::CREDIT : \journal\Operation::DEBIT)
			->getValue(new \Sql('SUM(amount)', 'float')) ?? 0.0;

		return round($isCredit ? $amount : -$amount, 2);

	}

	private function getAccountPlan(): \Collection {

		return \account\AccountLib::deferred($this->getStructureAccounting(), $this->getFinancialYear());

	}

	/** L'assujettissement de la structure, écrit en base et relu par la structure connectée, qui le mémoïse. */
	private function setHasVat(bool $hasVat): void {

		// Sans build() : il vérifierait que l'assujettissement est posé et, pour un changement daté, la confirmation de
		// l'historique remplacé ; le décor l'écrit d'emblée, sans date d'effet ni historique à remplacer
		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

	}

}
?>
