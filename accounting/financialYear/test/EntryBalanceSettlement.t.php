<?php
namespace financialYear;

/**
 * L'effet nul sur le résultat du premier exercice au réel d'une créance ou d'une dette du bilan d'entrée
 * une fois réglée (BOI-BA-DECLA-30 § 110, article 74 du CGI), éprouvé par le chemin du produit : une
 * facture ou une facture électronique d'achat datée du micro-BA, entrée à l'engagement par l'import ou
 * constatée par la clôture en trésorerie, l'exercice suivant ouvert par OpeningLib::open() avec ses
 * corrections, puis son règlement importé par ImportLib::do(), qui choisit le compte par
 * \preaccounting\FecLib::acceptSettlement().
 *
 * Deux chemins, jamais les deux : l'ouverture contre-passe la constatation et le règlement entre au
 * produit ou à la charge, chemin (a) ; ou elle ne la contre-passe pas et le règlement solde le tiers,
 * chemin (b), par isAccrualImported() pour une pièce entrée à l'engagement, par isAccruedAtClosing()
 * pour une constatation quand le nouvel exercice est à l'engagement.
 *
 * Décor à des années lointaines sur F5, de 1972 à 2019, l'horloge posée dans chacune (Clock refuse une
 * date avant 1970) : la pièce, son règlement et la clôture se datent du jour, et la transaction du harnais
 * est annulée après chaque méthode.
 *
 * Lancement : dev/test package=financialYear file=EntryBalanceSettlement
 */
class EntryBalanceSettlementTest extends \preaccounting\FecFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	const INDIVIDUAL = \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL;

	const AMOUNT = 100.00;

	/**
	 * Une créance de 100 au nominal, puis retenue à 60 et encaissée 100, par les quatre couples de tenue.
	 * Au chemin (a), l'extourne retire 100 du résultat, le règlement l'y remet et la reprise de la
	 * dépréciation y met l'écart : 0 au nominal, 40 retenue à 60. Au chemin (b), le règlement solde le 411
	 * et rien n'entre au résultat, la reprise du 491 restant au geste de l'exploitant.
	 */
	public function testReceivable(): void {

		$this->setAdminOnline();

		$year = 1972;

		foreach($this->getCouples() as [$typePrevious, $typeNext, $path]) {

			foreach([NULL, 60.00] as $retained) {

				$label = 'créance, '.$typePrevious.' puis '.$typeNext.($retained === NULL ? ', au nominal' : ', retenue à '.$retained);

				[$eFinancialYearPrevious, $eFinancialYearNext] = $this->createYears($year, $typePrevious, $typeNext);

				$this->setClock($year.'-12-10 12:00:00');
				$eInvoice = $this->createInvoice($this->createSaleWithItems([[self::AMOUNT, 0.0]], withPayment: FALSE));

				$this->enterPreviousYear($eFinancialYearPrevious, $typePrevious, 'invoice', \invoicing\Invoicing::OUT);

				$this->setClock(($year + 1).'-02-01 12:00:00');
				$this->payInvoice($eInvoice);

				$this->closePreviousYear($eFinancialYearPrevious, $typePrevious, \financialYear\ClosingAccrualLib::SOURCE_INVOICE, $eInvoice['id']);

				$eInvoiceRead = $this->getInvoiceForFec($eInvoice['id']);
				$this->assertEquals($path === 'b', \preaccounting\FecLib::acceptSettlement($eInvoiceRead, $eFinancialYearNext, FinancialYearLib::getAll()), $label.' : FecLib::acceptSettlement() choisit le chemin '.$path);

				$cOperationProposal = EntryBalanceLib::getProposal($eFinancialYearPrevious, $eFinancialYearNext);
				$eOperationReceivable = $cOperationProposal->find(fn($eOperation) => $eOperation['entryRule'] === EntryBalanceLib::RULE_RECEIVABLE and $eOperation['entryKey'] !== NULL)->first() ?? new \journal\Operation();

				if($this->assertTrue($eOperationReceivable->notEmpty(), $label.' : la créance de la facture se corrige') === FALSE) {
					return;
				}

				$this->assertEquals($path === 'a', $eOperationReceivable['entryReversed'], $label.' : contre-passée au chemin (a) seulement');

				$corrections = ($retained === NULL) ? [] : EntryBalanceLib::buildCorrections($eFinancialYearPrevious, $eFinancialYearNext, ['amount' => [$eOperationReceivable['entryKey'] => (string)$retained]]);

				OpeningLib::open($eFinancialYearPrevious, $eFinancialYearNext, [], $corrections);

				$this->assertTrue(FinancialYearLib::isBalanced($eFinancialYearNext), $label.' : l\'exercice ouvert est équilibré');

				$this->import('invoice', ($year + 1).'-02-01', \invoicing\Invoicing::OUT);

				$paymentHash = \payment\Payment::model()->select(['accountingHash'])->whereInvoice($eInvoice)->get()['accountingHash'] ?? NULL;

				if($this->assertDiffer(NULL, $paymentHash, $label.' : le règlement entre par l\'import') === FALSE) {
					return;
				}

				$aggregate = $this->aggregateOperations($paymentHash);

				$expectedPayment = match($path) {
					'a' => ['51200000' => self::AMOUNT, \account\AccountLabelLib::pad(self::ACCOUNT_SALE) => -self::AMOUNT],
					'b' => ['51200000' => self::AMOUNT, '41100000' => -self::AMOUNT],
				};

				ksort($aggregate);
				ksort($expectedPayment);

				$this->assertEquals($expectedPayment, $aggregate, $label.' : la pièce de règlement écrite par l\'import');

				$resultExpected = ($path === 'a' and $retained !== NULL) ? round(self::AMOUNT - $retained, 2) : 0.0;

				$this->assertEquals($resultExpected, \overview\IncomeStatementLib::computeResult($eFinancialYearNext), $label.' : le résultat du premier exercice au réel');
				$this->assertEquals(0.0, $this->getBalance($eFinancialYearNext, '411'), $label.' : le 411 soldé');
				$this->assertEquals(($path === 'b' and $retained !== NULL) ? -round(self::AMOUNT - $retained, 2) : 0.0, $this->getBalance($eFinancialYearNext, '491'), $label.' : le 491 soldé au chemin (a), gardé pour le geste de l\'exploitant au chemin (b)');

				$year += 4;

			}

		}

	}

	/**
	 * Une dette de 100, reportée sans correction, réglée 100 : au chemin (a) l'extourne retire la charge
	 * et le règlement la remet, au chemin (b) le règlement solde le 401. Rien au résultat.
	 */
	public function testDebt(): void {

		if($this->requirePartner() === FALSE) {
			return;
		}

		$this->setAdminOnline();

		$year = 2004;

		foreach($this->getCouples() as [$typePrevious, $typeNext, $path]) {

			$label = 'dette, '.$typePrevious.' puis '.$typeNext;

			[$eFinancialYearPrevious, $eFinancialYearNext] = $this->createYears($year, $typePrevious, $typeNext);

			$this->setClock($year.'-12-10 12:00:00');
			$eInvoicing = $this->createInvoicingIn(self::AMOUNT, 0.0, ['hasVat' => FALSE, 'vat' => 0.0, 'vatByRate' => [['vatRate' => 0.0, 'amount' => self::AMOUNT, 'vat' => 0.0]]]);

			$this->enterPreviousYear($eFinancialYearPrevious, $typePrevious, 'invoicing', \invoicing\Invoicing::IN);

			$this->setClock(($year + 1).'-02-01 12:00:00');
			$ePayment = $this->createPaymentOnInvoicing($eInvoicing, self::AMOUNT, $this->createCashflowOnBankAccount(\bank\Cashflow::DEBIT, self::AMOUNT, 'Virement fournisseur du décor', ($year + 1).'-02-01'), ['paidAt' => ($year + 1).'-02-01']);

			$this->closePreviousYear($eFinancialYearPrevious, $typePrevious, \financialYear\ClosingAccrualLib::SOURCE_INVOICING, $eInvoicing['id']);

			$eInvoicingRead = \invoicing\Invoicing::model()->select(['id', 'accountingHash', 'date', 'status', 'pdpStatus', 'cPayment' => \payment\Payment::model()->select(['id', 'accountingHash'])->delegateCollection('invoicing')])->whereId($eInvoicing['id'])->get();
			$this->assertEquals($path === 'b', \preaccounting\FecLib::acceptSettlement($eInvoicingRead, $eFinancialYearNext, FinancialYearLib::getAll()), $label.' : FecLib::acceptSettlement() choisit le chemin '.$path);

			OpeningLib::open($eFinancialYearPrevious, $eFinancialYearNext, [], []);

			$this->assertTrue(FinancialYearLib::isBalanced($eFinancialYearNext), $label.' : l\'exercice ouvert est équilibré');
			// Au chemin (a), l'extourne solde l'à-nouveau du 401 dès l'ouverture.
			$this->assertEquals($path === 'a' ? 0.0 : -self::AMOUNT, $this->getBalance($eFinancialYearNext, '401'), $label.' : la dette au 401 après l\'ouverture');

			$this->import('invoicing', ($year + 1).'-02-01', \invoicing\Invoicing::IN);

			$paymentHash = \payment\PaymentLib::getById($ePayment['id'])['accountingHash'];

			if($this->assertDiffer(NULL, $paymentHash, $label.' : le règlement entre par l\'import') === FALSE) {
				return;
			}

			$expectedPayment = match($path) {
				'a' => ['51200000' => -self::AMOUNT, \account\AccountLabelLib::pad(self::ACCOUNT_PURCHASE) => self::AMOUNT],
				'b' => ['51200000' => -self::AMOUNT, '40100000' => self::AMOUNT],
			};

			$aggregate = $this->aggregateOperations($paymentHash);
			ksort($aggregate);
			ksort($expectedPayment);

			$this->assertEquals($expectedPayment, $aggregate, $label.' : la pièce de règlement écrite par l\'import');
			$this->assertEquals(0.0, \overview\IncomeStatementLib::computeResult($eFinancialYearNext), $label.' : le résultat du premier exercice au réel');
			$this->assertEquals(0.0, $this->getBalance($eFinancialYearNext, '401'), $label.' : le 401 soldé');

			$year += 4;

		}

	}

	/**
	 * Les quatre couples de tenue, micro-BA puis réel, et le chemin que suit le règlement : la seule
	 * constatation de clôture contre-passée est celle d'une trésorerie suivie d'une trésorerie.
	 */
	private function getCouples(): array {

		return [
			[FinancialYear::CASH, FinancialYear::CASH, 'a'],
			[FinancialYear::CASH, FinancialYear::ACCRUAL, 'b'],
			[FinancialYear::ACCRUAL, FinancialYear::CASH, 'b'],
			[FinancialYear::ACCRUAL, FinancialYear::ACCRUAL, 'b'],
		];

	}

	private function createYears(int $year, string $typePrevious, string $typeNext): array {

		$financialYears = [];

		foreach([[$year, FinancialYear::MICRO_BA, $typePrevious], [$year + 1, FinancialYear::BA_REEL_SIMPLIFIE, $typeNext]] as [$yearCreated, $taxSystem, $accountingType]) {

			$eFinancialYear = FinancialYearLib::initializeFirst($this->eStructure, [
				'startDate' => $yearCreated.'-01-01',
				'endDate' => $yearCreated.'-12-31',
				'taxSystem' => $taxSystem,
				'accountingMode' => FinancialYear::ACCOUNTING,
				'accountingType' => $accountingType,
				'plan' => FinancialYear::AGRICULTURAL,
				'legalCategory' => self::INDIVIDUAL,
			], origin: 'onboarding');

			$financialYears[] = FinancialYear::model()->select(FinancialYear::getSelection())->whereId($eFinancialYear['id'])->get();

		}

		FinancialYearLib::deleteCache($this->eStructure);

		return $financialYears;

	}

	/** À l'engagement, la pièce entre dans le micro-BA par l'import du mois, avec le hash qui la désigne. */
	private function enterPreviousYear(FinancialYear $eFinancialYearPrevious, string $typePrevious, string $type, string $direction): void {

		if($typePrevious === FinancialYear::ACCRUAL) {
			$this->import($type, substr($eFinancialYearPrevious['endDate'], 0, 4).'-12-01', $direction);
		}

	}

	/**
	 * En trésorerie, la clôture constate la pièce restée due au dernier jour, cochée comme l'utilisateur la
	 * coche, par ClosingAccrualLib::writeEntry(). Puis l'exercice est clos et ses écritures numérotées.
	 */
	private function closePreviousYear(FinancialYear $eFinancialYearPrevious, string $typePrevious, string $source, int $id): void {

		if($typePrevious === FinancialYear::CASH) {

			$eStructure = $this->getStructureAccounting();
			$cAccount = \account\AccountLib::deferred($eStructure, $eFinancialYearPrevious);

			$candidates = array_values(array_filter(
				ClosingAccrualLib::getCandidates($eStructure, $eFinancialYearPrevious, $cAccount),
				fn(array $candidate) => $candidate['source'] === $source and $candidate['id'] === $id
			));

			if($this->assertEquals(1, count($candidates), 'la clôture en trésorerie propose la pièce restée due') === FALSE) {
				return;
			}

			$candidates[0]['isChecked'] = TRUE;

			$eReconciliation = ReconciliationLib::getEntryHolder($eFinancialYearPrevious, ReconciliationLib::CHECK_ACCRUAL, ReconciliationLib::CHECK_ACCRUAL);

			ClosingAccrualLib::writeEntry($eFinancialYearPrevious, $eReconciliation, $candidates, ClosingAccrualLib::getEntryLines($candidates, $cAccount, $eFinancialYearPrevious), 'Créances et dettes du décor');

		}

		\journal\OperationLib::setNumbers($eFinancialYearPrevious);

		// La clôture passe les refus de `ClosingLib::CLOSE_REFUSALS`, que ce décor n'a pas à rejouer : seul
		// compte l'état clos, que l'ouverture et FecLib lisent.
		FinancialYear::model()->update($eFinancialYearPrevious, ['status' => FinancialYear::CLOSE, 'closeDate' => \Clock::date()]);
		$eFinancialYearPrevious['status'] = FinancialYear::CLOSE;
		$eFinancialYearPrevious['closeDate'] = \Clock::date();

		FinancialYearLib::deleteCache($this->eStructure);

	}

	/** Le règlement de la facture, du jour, par un virement rapproché d'un mouvement bancaire du jour. */
	private function payInvoice(\selling\Invoice $eInvoice): void {

		$this->createPayment($eInvoice, self::AMOUNT, $this->getMethodTransfer());

		$eInvoice = \selling\InvoiceLib::getById($eInvoice['id']);

		$ePayment = \payment\PaymentTransactionLib::getAll($eInvoice, \payment\Payment::getSelection() + ['invoice' => \selling\Invoice::getSelection()])
			->find(fn($ePayment) => $ePayment['cashflow']->empty(), limit: 1, default: new \payment\Payment());

		\bank\ReconciliationLib::create(new \bank\Reconciliation([
			'cashflow' => $this->createCashflowOnBankAccount(\bank\Cashflow::CREDIT, self::AMOUNT, 'Virement du décor', \Clock::date()),
			'source' => \bank\Reconciliation::INVOICE,
			'payment' => $ePayment,
			'invoice' => $eInvoice,
			'amount' => self::AMOUNT,
		]));

	}

	private function import(string $type, string $from, string $direction): void {

		$this->setAdminOnline();

		\preaccounting\ImportLib::do($this->getStructureAccounting(), $type, $from, $this->getRegister(), $direction);

	}

	/** Le solde d'une classe de comptes sur un exercice, débit positif. */
	private function getBalance(FinancialYear $eFinancialYear, string $class): float {

		$cOperation = \journal\Operation::model()
			->select(['type', 'amount'])
			->whereFinancialYear($eFinancialYear)
			->whereAccountLabel('LIKE', $class.'%')
			->getCollection();

		$balance = 0.0;

		foreach($cOperation as $eOperation) {
			$balance += ($eOperation['type'] === \journal\Operation::DEBIT) ? $eOperation['amount'] : -$eOperation['amount'];
		}

		return round($balance, 2);

	}

}
?>
