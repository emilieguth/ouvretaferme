<?php
namespace pass;

/**
 * L'avoir des livraisons d'un abonnement part sans échéance ni conditions de paiement (`PassLib::refund()`, décidé le
 * 2026-12-10) : il ne demande aucun règlement au client. La facture finale garde les deux, y compris celle que la
 * résiliation émet dans le même geste. L'avoir d'acompte, qui n'imprime ni l'une ni les autres, suit la règle du bas de
 * page (`\selling\PdfUi::getDocumentBottom()`).
 *
 * Lancement : dev/test package=pass file=CreditNoteTerms
 */
class CreditNoteTermsTest extends PassFixtureTest {

	const COLLECTION = 'Indemnité du décor';

	public function setUp(): void {

		parent::setUp();

		\selling\ConfigurationLib::updateProperty($this->eStructure, 'invoicePaymentCondition', '<p>Paiement du décor</p>');
		\selling\ConfigurationLib::updateProperty($this->eStructure, 'invoiceCollection', self::COLLECTION);

	}

	public function tearDown(): void {

		parent::tearDown();

		\selling\ConfigurationLib::forget($this->eStructure);

	}

	public function testDeliveryCanceled(): void {

		$ePass = $this->subscribe($this->createCountOffer(), ['startAt' => NULL] + $this->getPaid(\Clock::date()));

		$this->assertTrue(DeliveryLib::cancel($this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === 3)->first()), 'une livraison annulée');

		$this->assertTerms($ePass);

	}

	public function testCanceled(): void {

		foreach([
			'finale déjà émise' => 1,
			'finale émise par la résiliation' => 3,
		] as $case => $payments) {

			$ePass = $this->subscribe($this->createCountOffer(), ['startAt' => NULL, 'payments' => $payments] + $this->getPaid(\Clock::date()));

			$this->assertEquals($payments === 1, \selling\SaleLib::getById($ePass['sale']['id'])['invoice']->notEmpty(), 'témoin : '.$case);

			$eDelivery = $this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === 1)->first();

			$this->assertTrue(DeliveryLib::done($eDelivery), 'une livraison faite');
			$this->assertTrue(PassLib::cancel(new Pass([
				'id' => $ePass['id'],
				'canceledReason' => 'Déménagement',
				'cancelEnd' => $eDelivery['id'],
			])), 'résilié');

			$this->assertTerms($ePass);

		}

	}

	public function testDeposit(): void {

		$ePass = $this->subscribe($this->createCountOffer(), ['startAt' => NULL, 'payments' => 2] + $this->getPaid(\Clock::date()));

		$eInvoiceDeposit = \selling\Invoice::model()
			->select(\selling\Invoice::getSelection())
			->whereDepositSale($ePass['sale'])
			->get();

		if($this->assertDecorPresent($eInvoiceDeposit->notEmpty(), 'la facture d\'acompte de la première échéance') === FALSE) {
			return;
		}

		$this->assertTrue(str_contains($this->render($eInvoiceDeposit), self::COLLECTION), 'la facture d\'acompte garde l\'indemnité');
		$this->assertTrue(PassLib::cancelPayment($ePass, $eInvoiceDeposit['depositPayment'], NULL), 'le règlement annulé');

		$eInvoiceCredit = \selling\Invoice::model()
			->select(\selling\Invoice::getSelection())
			->whereCreditNoteOf($eInvoiceDeposit)
			->get();

		$html = $this->render($eInvoiceCredit);

		$this->assertFalse(str_contains($html, self::COLLECTION), 'l\'avoir d\'acompte d\'un particulier ne l\'imprime plus');
		$this->assertFalse(str_contains($html, 'Paiement du décor'), 'ni les conditions, comme avant');

	}

	private function assertTerms(Pass $ePass): void {

		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);
		$eInvoice = \selling\InvoiceLib::getById($eSale['invoice']['id']);

		$eInvoiceCredit = \selling\InvoiceLib::getById(\selling\Sale::model()
			->select(['invoice'])
			->whereDuplicateOf($eSale)
			->get()['invoice']['id']);

		$this->assertTrue($eInvoiceCredit->isCreditNote(), 'témoin : un avoir');
		$this->assertEquals([NULL, NULL], [$eInvoiceCredit['dueDate'], $eInvoiceCredit['paymentCondition']], 'l\'avoir n\'a ni échéance ni conditions');
		$this->assertEquals([$eInvoice['date'], '<p>Paiement du décor</p>'], [$eInvoice['dueDate'], $eInvoice['paymentCondition']], 'la finale garde les deux');

	}

	private function createCountOffer(): Offer {
		return $this->createOffer(['type' => Offer::COUNT, 'deliveries' => 6]);
	}

	private function render(\selling\Invoice $eInvoice): string {

		$eInvoice = \selling\InvoiceLib::getById($eInvoice['id']);

		\selling\SaleLib::fillForInvoice($eInvoice);

		return new \selling\PdfUi()->getInvoice($eInvoice, \structure\StructureLib::getById($this->eStructure['id']));

	}

}
?>
