<?php
namespace preaccounting;

/**
 * Non-régression du DOUBLE IMPORT : une facture réglée par virement et rapprochée d'un mouvement
 * bancaire, importée, désimportée puis réimportée, ne doit jamais compter son produit deux fois.
 *
 * Cause racine : ni `deleteByHash()` ni `unlinkCashflow()` ne réinitialisaient
 * `bankReconciliation.accountingHash`, alors qu'ils le font pour le règlement et la ligne de caisse.
 *
 * Séquence vécue par l'utilisateur (« à chaque fois que je réimporte je me retrouve avec un double ») :
 *  0. État importé : écritures de hash X, rapprochement.accountingHash = X, règlement.accountingHash = X.
 *  1. Suppression par les ÉCRITURES (`deleteByHash(X)`) : écritures supprimées, règlement remis à NULL,
 *     MAIS le rapprochement gardait X, périmé.
 *  2. Ré-import : écritures de hash Y. Désormais hash des écritures (Y) ≠ hash du rapprochement (X).
 *  3. Suppression par l'OPÉRATION BANCAIRE (`unlinkCashflow`, 'dissociate') : comme Y ≠ X,
 *     `extractNotReconciliatedCashflowOperations()` rendait enfin les écritures, la ligne de banque
 *     sautait, mais le produit et la TVA étaient RE-HASHÉS et conservés, orphelins, pendant que
 *     `cancelAccounting()` rendait le règlement ré-importable.
 *  4. Ré-import : un groupe complet recréé, produit et TVA comptés en double.
 *
 * Le cas lisait la facture FA013 d'une structure, son règlement 114452 et son mouvement bancaire
 * 904, et remettait à la main `payment.accountingHash` en `tearDown()` parce qu'il l'écrivait dans la
 * base commune. Il pose désormais sa vente, sa facture, son virement et son rapprochement dans la
 * transaction de la méthode, et n'a donc plus rien à restaurer.
 *
 * Lancement : dev/test package=preaccounting file=DoubleImport
 */
class DoubleImportTest extends FecFixtureTest {

	/**
	 * Les deux taux de la facture du cas.
	 *
	 * Deux taux et non un : l'import écrit une ligne de produit par taux, et un double-comptage qui
	 * n'atteindrait qu'un des deux passerait inaperçu sur une facture à taux unique.
	 */
	private const ITEMS = [[60.00, 5.5], [40.00, 20.0]];

	/** Les lignes de produit qu'un import de cette facture écrit : une par taux. */
	private const INCOME_LINES = 2;

	/**
	 * Une facture de vente réglée par virement et rapprochée d'un mouvement bancaire, par les chemins du
	 * produit : la vente porte les articles, la facture prend la vente, le règlement solde la facture et
	 * le rapprochement pose le mouvement sur le règlement.
	 *
	 * Le rapprochement est ce que le cas mesure : c'est lui qui gardait un `accountingHash` périmé.
	 */
	private function createInvoiceReconciliation(): \bank\Reconciliation {

		$eSale = $this->createSaleWithItems(self::ITEMS, withPayment: FALSE);
		$eInvoice = $this->createInvoice($eSale);

		$this->createPayment($eInvoice, $eInvoice['priceIncludingVat'], $this->getMethodTransfer());

		// `ReconciliationLib::create()` fait recalculer le document par `PaymentTransactionLib::recalculate()`,
		// qui exige `profile` et `sales` sur une facture : la sélection par défaut du règlement ne charge
		// la sienne que par son identifiant.
		$ePayment = \payment\PaymentTransactionLib::getAll(
			$eInvoice,
			\payment\Payment::getSelection() + ['invoice' => \selling\Invoice::getSelection()]
		)->first();

		$eCashflow = $this->createCashflowOnBankAccount(\bank\Cashflow::CREDIT, $eInvoice['priceIncludingVat'], 'Virement du cas de double import');

		$eReconciliation = new \bank\Reconciliation([
			'cashflow' => $eCashflow,
			'source' => \bank\Reconciliation::INVOICE,
			'payment' => $ePayment,
			'invoice' => \selling\InvoiceLib::getById($eInvoice['id']),
			'amount' => $eInvoice['priceIncludingVat'],
		]);

		\bank\ReconciliationLib::create($eReconciliation);

		return \bank\ReconciliationLib::getById($eReconciliation['id']);

	}

	/**
	 * L'import au livre journal des règlements de factures du mois du jour, par le chemin de l'écran de
	 * précomptabilité. Il ne reprend que les règlements non encore importés, ce qui est exactement le
	 * dédoublonnage que le cas éprouve.
	 */
	private function import(): void {

		$this->setAdminOnline();

		ImportLib::do($this->getStructureAccounting(), 'invoice', substr(\Clock::date(), 0, 7).'-01', $this->getRegister());

	}

	/** Le hash porté par le règlement après import : c'est celui de toutes les écritures du groupe. */
	private function getPaymentHash(\bank\Reconciliation $eReconciliation): ?string {

		return \payment\Payment::model()
			->select(['id', 'accountingHash'])
			->whereId($eReconciliation['payment']['id'])
			->get()['accountingHash'];

	}

	private function getReconciliationHash(\bank\Reconciliation $eReconciliation): ?string {

		return \bank\Reconciliation::model()
			->select(['id', 'accountingHash'])
			->whereId($eReconciliation['id'])
			->get()['accountingHash'];

	}

	/** Les lignes de produit (classe 70) écrites pour cette facture, tous hash confondus. */
	private function countIncomeOperations(\bank\Reconciliation $eReconciliation): int {

		return \journal\Operation::model()
			->whereAccountLabel('LIKE', \account\AccountSetting::PRODUCT_SOLD_ACCOUNT_CLASS.'%')
			->whereDocument($eReconciliation['invoice']['number'])
			->count();

	}

	private function getCashflow(\bank\Reconciliation $eReconciliation): \bank\Cashflow {

		return \bank\Cashflow::model()
			->select(\bank\Cashflow::getSelection())
			->whereId($eReconciliation['cashflow']['id'])
			->get();

	}

	/**
	 * CAUSE RACINE : `deleteByHash()` réinitialise le `accountingHash` du rapprochement, comme il le fait
	 * déjà pour le règlement et la ligne de caisse. Sans quoi le hash reste périmé et le double s'ensuit.
	 */
	public function testDeleteByHashResetsReconciliationHash(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eReconciliation = $this->createInvoiceReconciliation();

		$this->import();

		$hash = $this->getPaymentHash($eReconciliation);

		$this->assertTrue($hash !== NULL, 'l\'import donne un hash au règlement');
		$this->assertEquals($hash, $this->getReconciliationHash($eReconciliation), 'le rapprochement porte le hash de l\'import');

		\journal\OperationLib::deleteByHash($hash);

		$this->assertEquals(NULL, $this->getReconciliationHash($eReconciliation), 'deleteByHash réinitialise bankReconciliation.accountingHash');

	}

	/**
	 * Non-régression du double-import : la séquence vécue par l'utilisateur, jouée en entier. Le produit
	 * ne doit jamais être compté deux fois.
	 */
	public function testUserSequenceDoesNotDuplicate(): void {

		$this->runUserSequence(\financialYear\FinancialYear::CASH, 0);

	}

	/**
	 * La même séquence à l'engagement : le produit est porté par la pièce de la facture, qui a son propre
	 * hash, et supprimer les écritures du règlement ne l'emporte donc pas.
	 */
	public function testUserSequenceDoesNotDuplicateAccrual(): void {

		$this->runUserSequence(\financialYear\FinancialYear::ACCRUAL, self::INCOME_LINES);

	}

	private function runUserSequence(string $accountingType, int $incomeLinesWithoutSettlement): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setAccountingType($accountingType);

		$eReconciliation = $this->createInvoiceReconciliation();

		// État 0
		$this->import();

		$this->assertEquals(self::INCOME_LINES, $this->countIncomeOperations($eReconciliation), 'l\'import écrit une ligne de produit par taux');

		// 1. Suppression par les écritures : le rapprochement est nettoyé lui aussi
		\journal\OperationLib::deleteByHash($this->getPaymentHash($eReconciliation));

		$this->assertEquals(NULL, $this->getReconciliationHash($eReconciliation), 'rapprochement nettoyé');
		$this->assertEquals($incomeLinesWithoutSettlement, $this->countIncomeOperations($eReconciliation), 'il ne reste que le produit de la pièce de la facture');

		// 2. Ré-import : le rapprochement se recouple au nouveau hash
		$this->import();

		$this->assertEquals(self::INCOME_LINES, $this->countIncomeOperations($eReconciliation), 'ré-import : toujours une ligne de produit par taux');

		// 3. Dissociation par l'opération bancaire : hash des écritures et du rapprochement étant les
		// mêmes, aucune écriture n'est laissée orpheline
		\journal\OperationLib::unlinkCashflow($this->getCashflow($eReconciliation), 'dissociate');

		// 4. Ré-import éventuel
		$this->import();

		$this->assertEquals(self::INCOME_LINES, $this->countIncomeOperations($eReconciliation), 'pas de double : une ligne de produit par taux au final');

	}

}
?>
