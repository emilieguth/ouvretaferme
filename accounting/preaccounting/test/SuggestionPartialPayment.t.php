<?php
namespace preaccounting;

/**
 * Quand un règlement attend son rapprochement, le montant que la suggestion cherche est celui du
 * règlement, et non le reste du document.
 *
 * `calculateForElement()` sélectionne les règlements par `whereCashflow(NULL)`, donc ceux qui
 * attendent, puis retranchait du total ceux qui portent déjà un mouvement : la condition ne pouvait
 * être vraie sur aucun d'eux, la somme valait toujours zéro, et le montant cherché était le total du
 * document. Une facture dont une partie est déjà rapprochée cherchait donc un mouvement de son
 * montant entier, que personne n'émettra.
 *
 * `calculateForCashflow()`, qui part du mouvement, pose déjà `amountLeft` au montant du règlement en
 * attente (`$e['amountLeft'] = $ePayment['amountIncludingVat']`) : les deux chemins doivent proposer
 * la même paire, sans quoi une suggestion dépend de l'ordre d'arrivée du mouvement et du document.
 *
 * Le décor : une facture reçue de 100 €, 40 € déjà rapprochés, 60 € déclarés payés en attente.
 *
 * Lancement : dev/test package=preaccounting file=SuggestionPartialPayment
 */
class SuggestionPartialPaymentTest extends \bank\BankFixtureTest {

	const INVOICED = 100.0;
	const RECONCILED = 40.0;
	const WAITING = 60.0;

	public function init(): void {

		parent::init();

		// Les suggestions lisent la structure connectée, dont la base de test ne charge que id et version
		$this->eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(static::STRUCTURE)
			->get();

		\structure\Structure::setConnected($this->eStructure);

	}

	/** Le règlement que le mouvement viendra solder : déclaré payé, sans mouvement bancaire. */
	private function createWaitingPayment(\invoicing\Invoicing $eInvoicing): \payment\Payment {

		$eMethod = $this->getMethod();

		$ePayment = new \payment\Payment([
			'amountIncludingVat' => self::WAITING,
			'method' => $eMethod,
			'methodName' => $eMethod['name'],
			'status' => \payment\Payment::PAID,
			'paidAt' => \Clock::date(),
		]);

		\payment\PaymentTransactionLib::createForTransaction($eInvoicing, $ePayment);

		return $ePayment;

	}

	private function isSuggested(\invoicing\Invoicing $eInvoicing, \bank\Cashflow $eCashflow): bool {

		return Suggestion::model()
			->whereCashflow($eCashflow)
			->whereInvoicing($eInvoicing)
			->exists();

	}

	public function testTheSuggestionLooksForTheWaitingPaymentAndNotTheWholeDocument(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eInvoicing = $this->createInvoicingReconciled(self::INVOICED, self::RECONCILED, -1 * self::RECONCILED)['invoicing'];

		$this->createWaitingPayment($eInvoicing);

		$eCashflowWaiting = $this->createBankCashflow(\bank\Cashflow::DEBIT, -1 * self::WAITING, 'PRLV '.$eInvoicing['number']);
		$eCashflowWhole = $this->createBankCashflow(\bank\Cashflow::DEBIT, -1 * self::INVOICED, 'PRLV '.$eInvoicing['number']);

		SuggestionLib::calculateForElement($this->eStructure, \invoicing\InvoicingLib::getById($eInvoicing['id']));

		$this->assertTrue($this->isSuggested($eInvoicing, $eCashflowWaiting), 'le mouvement du montant du règlement en attente est suggéré');
		$this->assertFalse($this->isSuggested($eInvoicing, $eCashflowWhole), 'le mouvement du montant entier du document ne l\'est pas : 40 € sont déjà rapprochés');

	}

	/**
	 * Le témoin : sans règlement en attente, le montant cherché reste le reste du document, et c'est
	 * la branche que la correction ne touche pas.
	 */
	public function testWithoutAWaitingPaymentTheRemainderOfTheDocumentIsLookedFor(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eInvoicing = $this->createInvoicingReconciled(self::INVOICED, self::RECONCILED, -1 * self::RECONCILED)['invoicing'];

		$eCashflowRemainder = $this->createBankCashflow(\bank\Cashflow::DEBIT, -1 * self::WAITING, 'PRLV '.$eInvoicing['number']);

		SuggestionLib::calculateForElement($this->eStructure, \invoicing\InvoicingLib::getById($eInvoicing['id']));

		$this->assertTrue($this->isSuggested($eInvoicing, $eCashflowRemainder), 'le mouvement du reste dû est suggéré, le document ne portant aucun règlement en attente');

	}

	/**
	 * Cas du 19/09/2026 (une structure, doUpdatePaymentCollection) : un règlement non payé ne porte
	 * pas de montant, PaymentTransactionLib::prepare() le vide. Il était pris pour le règlement en
	 * attente, le montant cherché valait NULL et weightCashflow() levait sur abs(NULL). Comme dans
	 * calculateForCashflow(), seul un règlement payé fixe le montant : sinon c'est le reste dû.
	 */
	public function testANotPaidPaymentLooksForTheRemainderOfTheDocument(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eInvoicing = $this->createInvoicingReconciled(self::INVOICED, self::RECONCILED, -1 * self::RECONCILED)['invoicing'];

		$eMethod = $this->getMethod();

		\payment\PaymentTransactionLib::createForTransaction($eInvoicing, new \payment\Payment([
			'amountIncludingVat' => NULL,
			'method' => $eMethod,
			'methodName' => $eMethod['name'],
			'status' => \payment\Payment::NOT_PAID,
			'paidAt' => NULL,
		]));

		$eCashflowRemainder = $this->createBankCashflow(\bank\Cashflow::DEBIT, -1 * self::WAITING, 'PRLV '.$eInvoicing['number']);

		SuggestionLib::calculateForElement($this->eStructure, \invoicing\InvoicingLib::getById($eInvoicing['id']));

		$this->assertTrue($this->isSuggested($eInvoicing, $eCashflowRemainder), 'le mouvement du reste dû est suggéré, le règlement non payé n\'ayant pas de montant');

	}

}
?>
