<?php
namespace preaccounting;

/**
 * La frise de l'exercice et le filtre par mode de règlement à l'engagement (bout 16 de l'étude),
 * derrière la porte `FinancialYear::isAccrualEnabled()`.
 *
 * La frise de l'accueil de la précomptabilité dit, mois par mois, ce qui reste à contrôler avant
 * l'export et si le mois a une activité. En trésorerie, un document sans mode de règlement est un
 * point à contrôler : l'export ne sait pas quel compte financier lui donner. À l'engagement, c'est une
 * créance, que l'export écrit telle quelle sur le tiers (bout 11) : il ne compte plus, ni sur la frise
 * ni sur l'étape « Modes de règlement ». L'activité suit la date que l'export donne à la pièce : une
 * vente facturée compte au mois de sa facture, plus à celui de sa livraison.
 *
 * Le filtre par mode de règlement de l'export, lui, garde sa règle : ce qui n'a pas de règlement ne
 * correspond à aucun mode. À l'engagement la pièce du document n'en a aucun par construction, seules
 * les pièces des règlements du mode demandé restent.
 *
 * La facture est datée du premier jour de l'exercice et la vente livrée du jour : deux mois, comme
 * dans ImportScreenAccrual.
 *
 * Lancement : dev/test package=preaccounting file=MonthSummaryAccrual
 */
class MonthSummaryAccrualTest extends FecFixtureTest {

	private const ITEMS_VAT = [[120.00, 20.0]];
	private const ITEMS_NO_VAT = [[120.00, 0.0]];

	/** Les quatre régimes : une facture et une vente sans mode de règlement. */
	public function testTimelineAcrossRegimes(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');
			$items = $hasVat ? self::ITEMS_VAT : self::ITEMS_NO_VAT;

			$this->setRegime($accountingMode);

			$before = $this->getMonths();

			$this->createInvoiceWithoutPayment($items);

			$invoiced = $this->getMonths();

			$this->createSaleWithItems($items, withPayment: FALSE);

			$sold = $this->getMonths();

			$documentMonth = $this->getDocumentMonth();
			$currentMonth = substr(\Clock::date(), 0, 7);

			if($accountingMode === \financialYear\FinancialYear::ACCOUNTING) {

				$this->assertFalse(PreaccountingLib::hasPaymentCheck($this->getFinancialYear()), $label.' : pas de mode de règlement à contrôler à l\'engagement');

				$this->assertEquals(0, $invoiced[$documentMonth]['todo'] - $before[$documentMonth]['todo'], $label.' : une facture sans règlement n\'est pas un point à contrôler');
				$this->assertEquals(1, $invoiced[$documentMonth]['total'] - $before[$documentMonth]['total'], $label.' : la facture compte dans l\'activité du mois de sa date');
				$this->assertEquals(0, $invoiced[$currentMonth]['total'] - $before[$currentMonth]['total'], $label.' : la vente facturée ne compte pas au mois de sa livraison');
				$this->assertTrue($invoiced[$documentMonth]['state'] !== ResumeLib::MONTH_NONE, $label.' : le mois de la facture s\'ouvre sur l\'export');

				$this->assertEquals(0, $sold[$currentMonth]['todo'] - $invoiced[$currentMonth]['todo'], $label.' : une vente sans règlement n\'est pas un point à contrôler');
				$this->assertEquals(1, $sold[$currentMonth]['total'] - $invoiced[$currentMonth]['total'], $label.' : la vente sans facture compte au mois de sa livraison');

			} else {

				$this->assertTrue(PreaccountingLib::hasPaymentCheck($this->getFinancialYear()), $label.' : le mode de règlement se contrôle en trésorerie');

				$this->assertEquals(1, $invoiced[$documentMonth]['todo'] - $before[$documentMonth]['todo'], $label.' : la facture sans mode de règlement reste à contrôler');
				$this->assertEquals(ResumeLib::MONTH_TODO, $invoiced[$documentMonth]['state'], $label.' : son mois est à contrôler');
				$this->assertEquals(0, $invoiced[$documentMonth]['total'] - $before[$documentMonth]['total'], $label.' : l\'activité ne compte pas les factures');
				$this->assertEquals(1, $invoiced[$currentMonth]['total'] - $before[$currentMonth]['total'], $label.' : la vente facturée compte au mois de sa livraison');

				$this->assertEquals(1, $sold[$currentMonth]['todo'] - $invoiced[$currentMonth]['todo'], $label.' : la vente sans mode de règlement reste à contrôler');
				$this->assertEquals(1, $sold[$currentMonth]['total'] - $invoiced[$currentMonth]['total'], $label.' : et compte au mois de sa livraison');

			}

		});

	}

	/** Un exercice resté en trésorerie, même en comptabilité complète, garde la frise d'aujourd'hui. */
	public function testCashTypeKeepsTodayTimeline(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
		$this->setAccountingType(\financialYear\FinancialYear::CASH);

		$before = $this->getMonths();

		$this->createInvoiceWithoutPayment(self::ITEMS_VAT);

		$after = $this->getMonths();

		$documentMonth = $this->getDocumentMonth();

		$this->assertTrue(PreaccountingLib::hasPaymentCheck($this->getFinancialYear()), 'trésorerie : le mode de règlement se contrôle');
		$this->assertEquals(1, $after[$documentMonth]['todo'] - $before[$documentMonth]['todo'], 'trésorerie : la facture sans mode de règlement reste à contrôler');
		$this->assertEquals(0, $after[$documentMonth]['total'] - $before[$documentMonth]['total'], 'trésorerie : l\'activité ne compte pas les factures');

	}

	/** Sans exercice, la précomptabilité sert l'export seul : rien ne passe la porte. */
	public function testNoFinancialYear(): void {

		$this->assertTrue(PreaccountingLib::hasPaymentCheck(new \financialYear\FinancialYear()), 'sans exercice : le mode de règlement se contrôle');

	}

	/**
	 * Le filtre par mode de règlement de l'export, sur une facture réglée par virement : la pièce du
	 * document n'a aucun règlement, elle ne correspond à aucun mode ; la pièce du règlement suit le sien.
	 */
	// Une étape qui affiche toujours sa coche et dont l'onglet ne s'ouvre pas n'a pas à être rendue :
	// le rang ne porte l'étape des modes de règlement que si la page dit qu'il y a un contrôle à faire.
	public function testPaymentStepFollowsPaymentCheck(): void {

		$search = new \Search(['from' => '2026-01-01', 'to' => '2026-01-31']);

		$withCheck = new \preaccounting\PreaccountingUi()->getCheckSteps($this->getFinancialYear(), 0, 3, 0, 'product', 'fec', '/preaccounting/?structure=1', $search, TRUE);

		$this->assertTrue(str_contains($withCheck, 'tab=payment'), 'contrôle à faire : l\'étape des modes de règlement est rendue');

		$withoutCheck = new \preaccounting\PreaccountingUi()->getCheckSteps($this->getFinancialYear(), 0, 0, 0, 'product', 'fec', '/preaccounting/?structure=1', $search, FALSE);

		$this->assertFalse(str_contains($withoutCheck, 'tab=payment'), 'aucun contrôle : l\'étape des modes de règlement n\'est pas rendue');

	}

	public function testMethodFilterKeepsPaymentPieces(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		[$eInvoice, $ePayment] = $this->createInvoiceReconciled(self::ITEMS_VAT, 120.00);

		$fec = $this->generateInvoiceByMethod($eInvoice, new \payment\Method());

		$this->assertTrue(count($this->linesOf($fec, $eInvoice['id'])) > 0, 'sans filtre : la pièce du document est là');
		$this->assertTrue(count($this->linesOf($fec, $ePayment['id'])) > 0, 'sans filtre : la pièce du règlement aussi');

		$fecTransfer = $this->generateInvoiceByMethod($eInvoice, $this->getMethodTransfer());

		$this->assertEquals(0, count($this->linesOf($fecTransfer, $eInvoice['id'])), 'virement : la pièce du document ne correspond à aucun mode');
		// Seul change ce que l'écran additionne : avec un mode choisi, le règlement porte le montant
		$withoutSummed = fn(array $lines) => array_map(fn(array $line) => array_diff_key($line, [FecLib::EXTRA_FEC_COLUMN_IS_SUMMED => TRUE]), $lines);

		$this->assertEquals($withoutSummed($this->linesOf($fec, $ePayment['id'])), $withoutSummed($this->linesOf($fecTransfer, $ePayment['id'])), 'virement : la pièce du règlement est celle de l\'export complet');
		$this->assertEquals($this->summedAmount($fec), $this->summedAmount($fecTransfer), 'virement : le montant de l\'écran est celui de l\'export complet');
		$this->assertEquals(120.0, $this->summedAmount($fecTransfer), 'virement : le montant de l\'écran est le TTC réglé');

		$totals = $this->totals($fecTransfer);
		$this->assertEquals($totals['debit'], $totals['credit'], 'virement : l\'export filtré reste équilibré');

		$fecCheck = $this->generateInvoiceByMethod($eInvoice, $this->getMethodCheck());

		$this->assertEquals([], $fecCheck, 'chèque : rien de cette facture');

	}

	/** Une facture du premier jour de l'exercice, sans aucun règlement, sur une vente livrée du jour. */
	private function createInvoiceWithoutPayment(array $items): \selling\Invoice {

		$eSale = $this->createSaleWithItems($items, withPayment: FALSE);
		$eInvoice = $this->createInvoice($eSale);

		\selling\Invoice::model()->update($eInvoice, ['date' => $this->getFinancialYear()['startDate']]);

		return $eInvoice;

	}

	/** La frise de l'exercice du jour, indexée par mois. Sans cahier de caisse : il ne dépend pas de la tenue. */
	private function getMonths(): array {

		$months = PreaccountingLib::getMonthSummary($this->getStructureAccounting(), $this->getFinancialYear(), new \Search(), hasCash: FALSE);

		return array_column($months, NULL, 'date');

	}

	/** Le mois du document : le premier de l'exercice. */
	private function getDocumentMonth(): string {

		return substr($this->getFinancialYear()['startDate'], 0, 7);

	}

	private function generateInvoiceByMethod(\selling\Invoice $eInvoice, \payment\Method $eMethod): array {

		[$fec, ] = new FecInvoiceLib(
			$this->getAccounts(),
			eStructure: $this->getStructureAccounting(),
			search: $this->getSearch(),
			eInvoice: $eInvoice,
		)->generate(eMethod: $eMethod);

		return $fec;

	}

	/** Les lignes qui portent cet élément : le document ou le règlement. */
	private function linesOf(array $fec, int $elementId): array {

		return array_values(array_filter($fec, fn($line) => $line[FecLib::EXTRA_FEC_COLUMN_ELEMENT_ID] === $elementId));

	}

	/** Le montant que l'écran d'export affiche : crédit moins débit des lignes qu'il additionne (PreaccountingUi::export()). */
	private function summedAmount(array $fec): float {

		$lines = array_filter($fec, fn($line) => $line[FecLib::EXTRA_FEC_COLUMN_IS_SUMMED] === 1);

		return round(array_sum(array_column($lines, FecLib::FEC_COLUMN_CREDIT)) - array_sum(array_column($lines, FecLib::FEC_COLUMN_DEBIT)), 2);

	}

}
