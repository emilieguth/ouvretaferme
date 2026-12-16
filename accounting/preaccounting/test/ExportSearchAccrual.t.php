<?php
namespace preaccounting;

/**
 * Les champs de recherche de l'export de la précomptabilité à l'engagement (lot 6 de l'étude).
 *
 * - La période : un règlement sort le mois de sa date, comme à l'import (ResumeLib::getMonthPayments()),
 *   et non avec son document. Une facture du premier jour de l'exercice réglée aujourd'hui sort au
 *   premier mois, son règlement au mois du jour.
 * - La contrepartie : à l'engagement, le reste d'un document hors pièce de tiers suit le compte client,
 *   le champ ne se propose plus (PreaccountingLib::hasCounterpartChoice()).
 * - Le client : il borne aussi les factures électroniques, par le tiers acheteur.
 *
 * Le décor demande deux mois distincts, le premier de l'exercice et celui du jour, comme
 * MonthSummaryAccrual.
 *
 * Lancement : dev/test package=preaccounting file=ExportSearchAccrual
 */
class ExportSearchAccrualTest extends FecFixtureTest {

	private const ITEMS_VAT = [[120.00, 20.0]];
	private const ITEMS_NO_VAT = [[120.00, 0.0]];

	public function testPeriodFollowsPaymentDate(): void {

		if($this->requireTwoMonths() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);

			[$eInvoice, $ePayment] = $this->createInvoiceReconciled($hasVat ? self::ITEMS_VAT : self::ITEMS_NO_VAT, 120.00);

			$fecDocumentMonth = $this->export($eInvoice['customer'], $this->getFinancialYear()['startDate']);
			$fecCurrentMonth = $this->export($eInvoice['customer'], \Clock::date());

			$this->assertTrue(count($this->linesOf($fecDocumentMonth, $eInvoice['id'])) > 0, $label.' : la pièce du document sort le mois de sa date');
			$this->assertEquals(0, count($this->linesOf($fecCurrentMonth, $eInvoice['id'])), $label.' : la pièce du document ne sort pas au mois de son règlement');

			if($accountingMode === \financialYear\FinancialYear::ACCOUNTING) {

				$this->assertEquals(0, count($this->linesOf($fecDocumentMonth, $ePayment['id'])), $label.' : le règlement ne sort pas avec son document');
				$this->assertTrue(count($this->linesOf($fecCurrentMonth, $ePayment['id'])) > 0, $label.' : le règlement sort le mois de sa date');

				$fecYear = $this->export($eInvoice['customer'], $this->getFinancialYear()['startDate'], \Clock::date());

				// Le numéro d'écriture suit ce qui sort avant le règlement, il n'est pas le même d'une période à l'autre
				$withoutNumber = fn(array $lines) => array_map(fn(array $line) => array_diff_key($line, [FecLib::FEC_COLUMN_NUMBER => TRUE]), $lines);

				$this->assertEquals($withoutNumber($this->linesOf($fecCurrentMonth, $ePayment['id'])), $withoutNumber($this->linesOf($fecYear, $ePayment['id'])), $label.' : sur l\'exercice, le règlement sort une seule fois');

				$totals = $this->totals($fecCurrentMonth);
				$this->assertEquals($totals['debit'], $totals['credit'], $label.' : le mois du règlement reste équilibré');

			} else {

				$this->assertEquals(0, count($this->linesOf($fecCurrentMonth, $ePayment['id'])), $label.' : en trésorerie, rien de la facture ne sort au mois du règlement');

			}

		});

	}

	public function testCounterpartFrozenAtAccrual(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);

			$search = $this->getExportSearch($this->getCustomer(), \Clock::date(), \Clock::date());
			$search->set('counterpart', (string)\account\AccountSetting::WAITING_ACCOUNT_SUBCLASS);

			FecLib::getExport($this->getStructureAccounting(), $search, NULL, 0);

			if($accountingMode === \financialYear\FinancialYear::ACCOUNTING) {
				$this->assertFalse($search->get('hasCounterpartChoice'), $label.' : la contrepartie ne se choisit pas');
				$this->assertEquals((string)\account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS, $search->get('counterpart'), $label.' : elle suit le compte client');
			} else {
				$this->assertTrue($search->get('hasCounterpartChoice'), $label.' : la contrepartie se choisit');
				$this->assertEquals((string)\account\AccountSetting::WAITING_ACCOUNT_SUBCLASS, $search->get('counterpart'), $label.' : le choix est gardé');
			}

		});

	}

	/** Le client borne les factures électroniques par son tiers, et seulement comme acheteur. */
	public function testCustomerFiltersElectronicInvoices(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eCustomer = $this->createCustomerWithThirdParty();

		$eSale = $this->createSaleWithItems(self::ITEMS_VAT, ['customer' => $eCustomer], withPayment: FALSE);
		$eInvoicing = $this->createInvoicing($this->createInvoice($eSale));
		$eInvoicingOther = $this->createInvoicing($this->createInvoice($this->createSaleWithItems(self::ITEMS_VAT, withPayment: FALSE)));

		// Le décor pose l'acheteur que la synchronisation lit dans le document reçu : aucun formulaire
		// ne l'écrit, build() n'a rien à vérifier ici
		\invoicing\Invoicing::model()->update($eInvoicing, ['buyer' => $eCustomer['thirdParty']]);

		$ids = fn(\selling\Customer $eCustomer) => InvoicingLib::getForExport($this->getExportSearch($eCustomer, \Clock::date(), \Clock::date()))->getIds();

		$this->assertTrue(in_array($eInvoicing['id'], $ids($eCustomer)), 'client avec tiers : sa facture électronique sort');
		$this->assertFalse(in_array($eInvoicingOther['id'], $ids($eCustomer)), 'client avec tiers : celle d\'un autre ne sort pas');

		$this->assertEquals([], $ids($this->getCustomer()), 'client sans tiers : aucune facture électronique');

		$idsAll = $ids(new \selling\Customer());

		$this->assertTrue(in_array($eInvoicing['id'], $idsAll) and in_array($eInvoicingOther['id'], $idsAll), 'sans client : toutes sortent');

	}

	/** Le décor écrit la facture au premier mois de l'exercice et le règlement au mois du jour. */
	private function requireTwoMonths(): bool {

		if($this->requireFinancialYear() === FALSE) {
			return FALSE;
		}

		return $this->assertTrue(substr($this->getFinancialYear()['startDate'], 0, 7) !== substr(\Clock::date(), 0, 7), 'l\'exercice du jour a commencé avant le mois du jour');

	}

	/** L'export de l'écran, sur les mois de ces deux dates, borné au client. */
	private function export(\selling\Customer $eCustomer, string $from, ?string $to = NULL): array {

		$search = $this->getExportSearch($eCustomer, $from, $to ?? $from);

		return FecLib::getExport($this->getStructureAccounting(), $search, NULL, 0)['operations'];

	}

	private function getExportSearch(\selling\Customer $eCustomer, string $from, string $to): \Search {

		return new \Search([
			'from' => substr($from, 0, 7).'-01',
			'to' => date('Y-m-t', strtotime($to)),
			'customer' => $eCustomer,
			'accountNumber' => NULL,
		]);

	}

	/** Les lignes qui portent cet élément : le document ou le règlement. */
	private function linesOf(array $fec, int $elementId): array {

		return array_values(array_filter($fec, fn($line) => $line[FecLib::EXTRA_FEC_COLUMN_ELEMENT_ID] === $elementId));

	}

}
