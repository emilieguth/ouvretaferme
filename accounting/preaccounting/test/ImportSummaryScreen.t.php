<?php
namespace preaccounting;

/**
 * La synthèse de l'import annonce, mois par mois et source par source, ce que l'écran du mois montre et
 * ce que son import écrit : l'écran lit ce que lit `ImportLib::do()` (`ImportLib::getSourceOperations()`).
 *
 * Deux écarts relevés sur la dev le 2026-12-10, chacun sur une règle que la synthèse lisait autrement que
 * l'import :
 * - à l'engagement, un règlement antérieur au mois de son document comptait au mois du règlement, où il
 *   attend, et non à celui du document, dont le lot le reprend (`ResumeLib::getMonthPayments()`) ;
 * - une cagnotte rapprochée comptait au mois de sa création, et l'écran la prend au mois de son
 *   rapprochement ; une cagnotte créée le dernier jour d'un mois après minuit n'était prise par aucun.
 *
 * Chaque cas compare ce que le décor ajoute à la synthèse et à l'écran, et non leurs totaux : la
 * structure hôte porte ses propres opérations.
 *
 * Lancement : dev/test package=preaccounting file=ImportSummaryScreen
 */
class ImportSummaryScreenTest extends FecFixtureTest {

	private const ITEMS_VAT = [[120.00, 20.0]];
	private const ITEMS_NO_VAT = [[120.00, 0.0]];

	/** Les quatre régimes : à l'engagement le règlement d'avance compte au mois de son document, ailleurs au sien. */
	public function testAdvancePaymentCountsWhereTheImportTakesIt(): void {

		if($this->requireEarlierMonth() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat): void {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);

			$documentMonth = $this->getCurrentMonth();
			$paymentMonth = $this->getStartMonth();

			$before = $this->countBoth([$documentMonth, $paymentMonth], 'invoice');

			$this->createInvoiceWithAdvancePayment($hasVat ? self::ITEMS_VAT : self::ITEMS_NO_VAT, $this->getFinancialYear()['startDate']);

			$after = $this->countBoth([$documentMonth, $paymentMonth], 'invoice');

			if($accountingMode === \financialYear\FinancialYear::ACCOUNTING) {
				$this->assertDelta($before, $after, $documentMonth, 2, $label.' : la facture et son règlement d\'avance au mois de la facture');
				$this->assertDelta($before, $after, $paymentMonth, 0, $label.' : rien au mois du règlement, où il attend');
			} else {
				$this->assertDelta($before, $after, $documentMonth, 0, $label.' : aucun document en trésorerie');
				$this->assertDelta($before, $after, $paymentMonth, 1, $label.' : le règlement à son mois');
			}

		});

	}

	/** Une cagnotte rapprochée compte au mois de son rapprochement, celui où l'écran la prend. */
	public function testWalletCountsAtItsReconciliationMonth(): void {

		if($this->requireEarlierMonth() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$reconciliationMonth = $this->getStartMonth();
		$creationMonth = $this->getCurrentMonth();

		$this->createWallet(\Clock::date().' 12:00:00');

		$before = $this->countBoth([$reconciliationMonth, $creationMonth], 'wallet');

		$eCashflow = $this->createCashflowOnBankAccount(\bank\Cashflow::CREDIT, 25.00, 'Versement sur la cagnotte du décor', $this->getFinancialYear()['startDate']);
		$eWallet = $this->createWallet(\Clock::date().' 12:00:00', $eCashflow);
		$this->createReconciliation($eWallet, $eCashflow);

		$after = $this->countBoth([$reconciliationMonth, $creationMonth], 'wallet');

		$this->assertDelta($before, $after, $reconciliationMonth, 1, 'au mois du rapprochement');
		$this->assertDelta($before, $after, $creationMonth, 0, 'rien au mois de sa création');

	}

	/** Une cagnotte créée le dernier jour d'un mois, en fin de journée, compte dans ce mois. */
	public function testWalletOfTheLastDayCounts(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$month = $this->getStartMonth();

		// Une première cagnotte du mois : la source n'existe dans la synthèse qu'une fois une cagnotte posée
		$this->createWallet($month.'-01 12:00:00');

		$before = $this->countBoth([$month], 'wallet');

		$this->createWallet(date('Y-m-t', strtotime($month.'-01')).' 18:00:00');

		$after = $this->countBoth([$month], 'wallet');

		$this->assertDelta($before, $after, $month, 1, 'dernier jour du mois, 18 h');

	}

	/**
	 * Pour chaque mois, ce que la synthèse compte à importer sur la source et ce que l'écran du mois montre
	 * prêt ou à compléter : tout sauf ce qui attend une autre étape, comme la synthèse.
	 *
	 * @return array<string, array{summary: int, screen: int}>
	 */
	private function countBoth(array $months, string $type): array {

		$eStructure = $this->getStructureAccounting();
		$summary = ResumeLib::getImportSummary($eStructure, $this->getFinancialYear());

		$counts = [];

		foreach(array_unique($months) as $month) {

			$source = array_find($summary['months'][$month]['sources'], fn($source) => $source['type'] === $type);

			if($source === NULL) {
				$counts[$month] = ['summary' => 0, 'screen' => 0];
				continue;
			}

			[$cDocument, $cOperation] = ImportLib::getSourceOperations($eStructure, $month, $source);

			$counts[$month] = [
				'summary' => $source['todo'],
				'screen' => $cDocument->count() + $cOperation->find(fn($eOperation) => in_array($eOperation['ignoredReason'], ImportLib::IGNORED_AWAITING_STEP, TRUE) === FALSE)->count(),
			];

		}

		return $counts;

	}

	private function assertDelta(array $before, array $after, string $month, int $expected, string $label): void {

		$this->assertEquals($expected, $after[$month]['screen'] - $before[$month]['screen'], $label.' : l\'écran du mois');
		$this->assertEquals($expected, $after[$month]['summary'] - $before[$month]['summary'], $label.' : la synthèse, comme l\'écran');

	}

	/**
	 * Une facture du jour réglée par un virement antérieur, rapproché de son mouvement bancaire : c'est le
	 * rapprochement qui date le règlement (`ReconciliationLib::create()` pose `paidAt` au jour du mouvement).
	 */
	private function createInvoiceWithAdvancePayment(array $items, string $paidAt): void {

		$eInvoice = $this->createInvoice($this->createSaleWithItems($items, withPayment: FALSE));

		// Décor écrit directement : seule la date compte, sans ce que la mise à jour d'une facture recalcule
		\selling\Invoice::model()->update($eInvoice, ['date' => \Clock::date()]);

		$this->createPayment($eInvoice, 120.00, $this->getMethodTransfer());

		$eInvoice = \selling\InvoiceLib::getById($eInvoice['id']);

		$ePayment = \payment\PaymentTransactionLib::getAll($eInvoice, \payment\Payment::getSelection() + ['invoice' => \selling\Invoice::getSelection()])
			->find(fn($ePayment) => $ePayment['cashflow']->empty(), limit: 1, default: new \payment\Payment());

		\bank\ReconciliationLib::create(new \bank\Reconciliation([
			'cashflow' => $this->createCashflowOnBankAccount(\bank\Cashflow::CREDIT, 120.00, 'Virement d\'avance du décor', $paidAt),
			'source' => \bank\Reconciliation::INVOICE,
			'payment' => $ePayment,
			'invoice' => $eInvoice,
			'amount' => 120.00,
		]));

	}

	/** Une cagnotte versée à la main, écrite directement : `WalletLib::create()` la date de l'instant. */
	private function createWallet(string $createdAt, \bank\Cashflow $eCashflow = new \bank\Cashflow()): \payment\Wallet {

		$eWallet = new \payment\Wallet([
			'customer' => $this->getCustomer(),
			'structure' => $this->getStructureFull(),
			'balance' => 25.0,
			'amount' => 25.0,
			'source' => \payment\Wallet::IN_MANUAL,
			'cashflow' => $eCashflow,
			'createdAt' => $createdAt,
		]);

		\payment\Wallet::model()->insert($eWallet);

		return $eWallet;

	}

	/** Le rapprochement d'une cagnotte, écrit directement : la création du Lib exige un mouvement rapprochable et n'ajoute rien à ce que le test lit. */
	private function createReconciliation(\payment\Wallet $eWallet, \bank\Cashflow $eCashflow): void {

		$eReconciliation = new \bank\Reconciliation([
			'cashflow' => $eCashflow,
			'wallet' => $eWallet,
			'amount' => 25.0,
			'source' => \bank\Reconciliation::WALLET,
			'paidAt' => $eCashflow['date'],
			'paymentMethod' => $this->getMethodWallet(),
		]);

		\bank\Reconciliation::model()->insert($eReconciliation);

	}

	/**
	 * Un jour de l'exercice qui n'est pas dans son premier mois : quand l'exercice du jour commence dans le
	 * mois du jour, l'horloge passe au dernier jour de l'exercice, pour qu'il y ait deux mois à distinguer.
	 */
	private function requireEarlierMonth(): bool {

		if($this->requireFinancialYear() === FALSE) {
			return FALSE;
		}

		if($this->getStartMonth() === $this->getCurrentMonth()) {
			$this->setClock($this->getFinancialYear()['endDate'].' 12:00:00');
		}

		return $this->assertTrue($this->getStartMonth() < $this->getCurrentMonth(), 'l\'exercice du jour s\'étend sur deux mois au moins');

	}

	private function getStartMonth(): string {

		return substr($this->getFinancialYear()['startDate'], 0, 7);

	}

	private function getCurrentMonth(): string {

		return substr(\Clock::date(), 0, 7);

	}

}
?>
