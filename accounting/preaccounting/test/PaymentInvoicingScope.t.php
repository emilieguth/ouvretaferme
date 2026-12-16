<?php
namespace preaccounting;

/**
 * Le sens et le statut d'une facture électronique appliqués aux règlements de la précomptabilité,
 * quand la facture et le règlement ne vivent pas dans la même base.
 *
 * `ResumeLib::filterPendingPayments()` et `filterPayments()` joignaient `payment` (base commune) à
 * `invoicing` (base de la structure) pour ne garder que les ventes, ou que les achats, et écarter
 * les factures approuvées partiellement. Une jointure entre les deux bases est interdite
 * (.claude/rules/code.md, Sécurité multi-tenant) : `InvoicingLib::getExcludedIds()` lit d'abord les factures à
 * écarter, et le règlement les écarte par liste.
 *
 * Chaque cas mesure un compteur avant et après avoir posé ses règlements : les données de la
 * structure de référence bougent, seule la différence est à nous.
 *
 * Lancement : dev/test package=preaccounting file=PaymentInvoicingScope
 */
class PaymentInvoicingScopeTest extends \bank\BankFixtureTest {

	private string $month;

	public function init(): void {

		parent::init();

		$this->month = date('Y-m', strtotime('first day of last month'));

	}

	private function createInvoicing(string $direction, string $pdpStatus = \invoicing\InvoicingSetting::STATUS_SENT): \invoicing\Invoicing {

		$partnerId = 990000000 + mt_rand(0, 9999999);

		$eInvoicing = new \invoicing\Invoicing([
			'partnerId' => $partnerId,
			'partner' => $this->getPartner(),
			'direction' => $direction,
			'profile' => \invoicing\Invoicing::FINAL,
			'number' => 'AI-'.$partnerId,
			'type' => 380,
			'date' => $this->month.'-10',
			'status' => \invoicing\Invoicing::SYNCHRONIZED,
			'invoice' => new \selling\Invoice(),
			'priceExcludingVat' => 100.0,
			'priceIncludingVat' => 120.0,
			'netPriceIncludingVat' => 120.0,
			'hasVat' => TRUE,
			'vat' => 20.0,
			'pdpStatus' => $pdpStatus,
			'createdAt' => date('Y-m-d H:i:s'),
		]);

		\invoicing\InvoicingLib::create($eInvoicing);

		return $eInvoicing;

	}

	/** Un règlement encaissé dans le mois, sans trace de caisse ni de cagnotte, relié ou non à un mouvement bancaire. */
	private function createPayment(\invoicing\Invoicing $eInvoicing, \bank\Cashflow $eCashflow = new \bank\Cashflow()): \payment\Payment {

		$ePayment = new \payment\Payment([
			'source' => $eInvoicing->empty() ? \payment\Payment::SALE : \payment\Payment::INVOICING,
			'sale' => new \selling\Sale(),
			'invoicing' => $eInvoicing,
			'structure' => $this->eStructure,
			'amountIncludingVat' => 120.0,
			'method' => $this->getMethod(),
			'methodName' => $this->getMethod()['name'],
			'status' => \payment\Payment::PAID,
			'paidAt' => $this->month.'-15',
			'cashflow' => $eCashflow,
		]);

		\payment\Payment::model()->insert($ePayment);

		return $ePayment;

	}

	private function createCashflowInMonth(): \bank\Cashflow {

		$eImport = $this->getImport();

		$eCashflow = new \bank\Cashflow([
			'date' => $this->month.'-15',
			'bookingDate' => $this->month.'-15',
			'type' => \bank\Cashflow::CREDIT,
			'amount' => 120.0,
			'fitid' => 'TEST-'.uniqid(),
			'name' => '',
			'memo' => 'Test sens des factures électroniques',
			'account' => $eImport['account'],
			'import' => $eImport,
			'status' => \bank\Cashflow::WAITING,
			'apiOrder' => 0,
		]);

		\bank\Cashflow::model()->insert($eCashflow);

		return $eCashflow;

	}

	private function countPending(): int {

		$cCount = ResumeLib::countPendingPayments($this->eStructure, [$this->month]);

		return $cCount->offsetExists($this->month) ? $cCount[$this->month]['count'] : 0;

	}

	private function countNotImported(string $type, ?string $direction): int {

		$cCount = ResumeLib::countNotImportedPayments($this->eStructure, [$this->month], $type, $direction);

		return $cCount->offsetExists($this->month) ? $cCount[$this->month]['count'] : 0;

	}

	private function isPending(\payment\Payment $ePayment): bool {

		return ResumeLib::getPendingPayments($this->eStructure, $this->month.'-01', date('Y-m-t', strtotime($this->month.'-01')))
			->find(fn($e) => $e->is($ePayment))
			->notEmpty();

	}

	/** Les listes à écarter, lues d'un côté seulement et bornées aux ids reçus : elles portent l'autre sens, et le statut partiel si demandé. */
	public function testExcludedIds(): void {

		$eInvoicingOut = $this->createInvoicing(\invoicing\Invoicing::OUT);
		$eInvoicingIn = $this->createInvoicing(\invoicing\Invoicing::IN);
		$eInvoicingPartial = $this->createInvoicing(\invoicing\Invoicing::OUT, \invoicing\InvoicingSetting::STATUS_APPROVED_PARTIALLY);
		$eInvoicingInElsewhere = $this->createInvoicing(\invoicing\Invoicing::IN);

		$ids = [$eInvoicingOut['id'], $eInvoicingIn['id'], $eInvoicingPartial['id']];

		$excludedFromSales = InvoicingLib::getExcludedIds($ids, \invoicing\Invoicing::OUT, FALSE);
		$this->assertFalse(in_array($eInvoicingInElsewhere['id'], $excludedFromSales, TRUE), 'un achat hors de la liste reçue n\'est pas lu : la liste est bornée par les règlements, pas par l\'historique');
		$this->assertTrue(in_array($eInvoicingIn['id'], $excludedFromSales, TRUE), 'un achat est écarté des ventes');
		$this->assertFalse(in_array($eInvoicingOut['id'], $excludedFromSales, TRUE), 'une vente n\'en est pas écartée');
		$this->assertFalse(in_array($eInvoicingPartial['id'], $excludedFromSales, TRUE), 'sans demande sur le statut, la vente partielle reste');

		$excludedFromPurchases = InvoicingLib::getExcludedIds($ids, \invoicing\Invoicing::IN, TRUE);
		$this->assertTrue(in_array($eInvoicingOut['id'], $excludedFromPurchases, TRUE), 'une vente est écartée des achats');
		$this->assertTrue(in_array($eInvoicingPartial['id'], $excludedFromPurchases, TRUE), 'la partielle aussi');
		$this->assertFalse(in_array($eInvoicingIn['id'], $excludedFromPurchases, TRUE), 'un achat n\'en est pas écarté');

		$excludedPartial = InvoicingLib::getExcludedIds($ids, NULL, TRUE);
		$this->assertTrue(in_array($eInvoicingPartial['id'], $excludedPartial, TRUE), 'sans sens, seule la partielle est écartée');
		$this->assertFalse(in_array($eInvoicingOut['id'], $excludedPartial, TRUE), 'la vente reste');
		$this->assertFalse(in_array($eInvoicingIn['id'], $excludedPartial, TRUE), 'l\'achat reste');

		$this->assertEquals([], InvoicingLib::getExcludedIds($ids, NULL, FALSE), 'sans sens ni statut, rien n\'est écarté, sans requête');
		$this->assertEquals([], InvoicingLib::getExcludedIds([], \invoicing\Invoicing::OUT, TRUE), 'sans facture à examiner, rien n\'est écarté, sans requête');

	}

	/** Les règlements sans trace ne listent que les ventes : l'achat sort, la vente et le règlement sans facture restent. */
	public function testPendingPaymentsKeepSalesOnly(): void {

		$before = $this->countPending();

		$ePaymentOut = $this->createPayment($this->createInvoicing(\invoicing\Invoicing::OUT));
		$ePaymentIn = $this->createPayment($this->createInvoicing(\invoicing\Invoicing::IN));
		$ePaymentWithout = $this->createPayment(new \invoicing\Invoicing());

		$this->assertEquals($before + 2, $this->countPending(), 'deux règlements de plus sur le mois : la vente et celui sans facture');
		$this->assertTrue($this->isPending($ePaymentOut), 'le règlement de la vente est listé');
		$this->assertTrue($this->isPending($ePaymentWithout), 'le règlement sans facture électronique est listé');
		$this->assertFalse($this->isPending($ePaymentIn), 'le règlement de l\'achat ne l\'est pas');

	}

	/** L'import des ventes : les achats et les approbations partielles sortent, la vente entre. */
	public function testImportSalesKeepOutInvoicings(): void {

		$before = $this->countNotImported('invoicing', \invoicing\Invoicing::OUT);

		$this->createPayment($this->createInvoicing(\invoicing\Invoicing::OUT), $this->createCashflowInMonth());
		$this->createPayment($this->createInvoicing(\invoicing\Invoicing::IN), $this->createCashflowInMonth());
		$this->createPayment($this->createInvoicing(\invoicing\Invoicing::OUT, \invoicing\InvoicingSetting::STATUS_APPROVED_PARTIALLY), $this->createCashflowInMonth());

		$this->assertEquals($before + 1, $this->countNotImported('invoicing', \invoicing\Invoicing::OUT), 'seule la vente compte dans l\'import des ventes');

	}

	/** L'import des achats : la vente sort, et un règlement sans facture électronique n'est pas un achat. */
	public function testImportPurchasesKeepInInvoicings(): void {

		$before = $this->countNotImported('invoicing', \invoicing\Invoicing::IN);

		$this->createPayment($this->createInvoicing(\invoicing\Invoicing::OUT), $this->createCashflowInMonth());
		$this->createPayment($this->createInvoicing(\invoicing\Invoicing::IN), $this->createCashflowInMonth());
		$this->createPayment($this->createInvoicing(\invoicing\Invoicing::IN, \invoicing\InvoicingSetting::STATUS_APPROVED_PARTIALLY), $this->createCashflowInMonth());

		$this->assertEquals($before + 1, $this->countNotImported('invoicing', \invoicing\Invoicing::IN), 'seul l\'achat compte dans l\'import des achats');

	}

	/** Le bandeau bancaire demande les deux sens : tout entre, sauf l'approbation partielle. */
	public function testImportWithoutDirectionKeepsBoth(): void {

		$before = $this->countNotImported('cashflow', NULL);

		$this->createPayment($this->createInvoicing(\invoicing\Invoicing::OUT), $this->createCashflowInMonth());
		$this->createPayment($this->createInvoicing(\invoicing\Invoicing::IN), $this->createCashflowInMonth());
		$this->createPayment($this->createInvoicing(\invoicing\Invoicing::OUT, \invoicing\InvoicingSetting::STATUS_APPROVED_PARTIALLY), $this->createCashflowInMonth());
		$this->createPayment(new \invoicing\Invoicing(), $this->createCashflowInMonth());

		$this->assertEquals($before + 3, $this->countNotImported('cashflow', NULL), 'la vente, l\'achat et le règlement sans facture comptent, pas la partielle');

	}

}
?>
