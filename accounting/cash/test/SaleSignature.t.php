<?php
namespace cash;

/**
 * Une vente sécurisée est signée, quel que soit le chemin qui la sécurise (CGI, art. 286, I, 3° bis), et une
 * vente de caisse annulée à la clôture du marché l'est comme les autres : son annulation est une donnée
 * d'encaissement enregistrée, dont l'inaltérabilité doit être garantie (BOI-TVA-DECLA-30-10-30, § 90).
 *
 * Le contrôle est celui de `SaleLib::controlSignatures()` : le dernier maillon de la vente existe, signe
 * la vente telle qu'en base, et son HMAC se recalcule. Une vente sécurisée ne se supprime plus.
 *
 * Le décor est celui du cahier de caisse et non celui de `selling` : la signature vit dans la base de la
 * structure, que seul le décor comptable porte.
 */
class SaleSignatureTest extends RegisterFixtureTest {

	protected function getMethod(): \payment\Method {
		return $this->once('method', fn() => $this->createMethod());
	}

	public function testClosingTheMarketSignsItsSales(): void {

		$eSaleMarket = $this->createMarketOpen([5.0], \Clock::date());

		// Une vente ouverte sans article : la clôture l'annule et la sécurise
		\selling\MarketLib::createFromMarket(\selling\SaleLib::getById($eSaleMarket['id']));

		\selling\MarketLib::close(\selling\SaleLib::getById($eSaleMarket['id']));

		$cSale = \selling\SaleLib::getByParent(\selling\SaleLib::getById($eSaleMarket['id']), FALSE);

		$this->assertEquals(2, $cSale->count(), 'le marché a ses deux ventes de caisse');
		$this->assertEquals(1, $cSale->find(fn($eSale) => $eSale['preparationStatus'] === \selling\Sale::CANCELED)->count(), 'dont celle que la clôture annule');

		foreach($cSale as $eSale) {
			$this->assertSigned($eSale);
		}

		$this->assertSigned($eSaleMarket);

	}

	public function testInvoiceSignsTheSale(): void {

		$eSale = $this->createSale(12.0, \Clock::date(), withPayment: FALSE);

		$this->assertFalse($eSale['secured'], 'la vente n\'est pas encore sécurisée');

		$eInvoice = \selling\InvoiceLib::getNew($this->getStructureFull(), \selling\Invoice::FINAL);

		$eInvoice->merge([
			'customer' => $eSale['customer'],
			'status' => \selling\Invoice::CONFIRMED,
			'cSale' => new \Collection([$eSale]),
			'sales' => [$eSale['id']],
		]);

		\selling\InvoiceLib::create($eInvoice);

		$this->assertSigned($eSale);

	}

	public function testSecureSignsTheSale(): void {

		$eSale = $this->createSale(8.0, \Clock::date(), withPayment: FALSE);

		\selling\SaleLib::secure($eSale);

		$this->assertSigned($eSale);

	}

	public function testCloseSignsTheSale(): void {

		$this->setAdminOnline();

		$eSale = $this->createSale(9.0, \Clock::date(), withPayment: FALSE);

		\selling\SaleLib::close($eSale);

		$this->assertSigned($eSale);

	}

	public function testPaymentStatusSignsTheSale(): void {

		$eSale = $this->createSale(7.0, \Clock::date(), properties: ['preparationStatus' => \selling\Sale::CONFIRMED], withPayment: FALSE);

		$eSale['paymentStatus'] = \selling\Sale::PAID;

		\selling\SaleLib::update($eSale, ['paymentStatus']);

		$this->assertSigned($eSale);

	}

	/**
	 * Les modes de règlement font partie des données signées : un règlement ajouté, modifié ou retiré sur une vente
	 * déjà sécurisée la re-signe, sans quoi `checkSales` la trouve en écart (796 ventes de la structure 7 en
	 * production le 24/10/2026).
	 */
	public function testPaymentAddedSignsTheSale(): void {

		$eSale = $this->createSale(10.0, \Clock::date());

		$this->assertSigned($eSale);

		\payment\PaymentTransactionLib::addCollection($eSale, new \Collection([
			new \payment\Payment([
				'method' => $this->getMethod(),
				'status' => \payment\Payment::PAID,
				'amountIncludingVat' => 2.0,
				'paidAt' => \Clock::date(),
			])
		]));

		$this->assertEquals(2, \payment\PaymentTransactionLib::getAll($eSale)->count(), 'la vente a ses deux règlements');
		$this->assertSigned($eSale);

	}

	public function testPaymentUpdatedSignsTheSale(): void {

		$eSale = $this->createSale(11.0, \Clock::date());

		$ePayment = \payment\PaymentTransactionLib::getAll($eSale)->first();
		// Le règlement porte sa vente telle que le recalcul la lit, comme le pose `deleteAll()`
		$ePayment['sale'] = $eSale;
		$ePayment['amountIncludingVat'] = 4.0;

		\payment\PaymentLib::update($ePayment, ['amountIncludingVat']);

		$this->assertEquals(\selling\Sale::PARTIAL_PAID, \selling\SaleLib::getById($eSale['id'])['paymentStatus'], 'la vente est payée en partie');
		$this->assertSigned($eSale);

	}

	public function testPaymentDeletedSignsTheSale(): void {

		$eSale = $this->createSale(12.0, \Clock::date());

		\payment\PaymentLib::delete(\payment\PaymentTransactionLib::getAll($eSale)->first());

		$this->assertTrue(\payment\PaymentTransactionLib::getAll($eSale)->empty(), 'la vente n\'a plus de règlement');
		$this->assertSigned($eSale);

	}

	public function testPaymentsRemovedSignTheSale(): void {

		$eSale = $this->createSale(13.0, \Clock::date());

		\payment\PaymentTransactionLib::deleteAll($eSale);

		$this->assertSigned($eSale);

	}

	public function testNeverPaidSignsTheSale(): void {

		$eSale = $this->createSale(14.0, \Clock::date());

		\payment\PaymentTransactionLib::updateNeverPaid($eSale);

		$this->assertEquals(\selling\Sale::NEVER_PAID, \selling\SaleLib::getById($eSale['id'])['paymentStatus'], 'la vente ne sera jamais payée');
		$this->assertSigned($eSale);

	}

	/** La vente se supprime avant sa sécurisation : c'est la sécurisation seule qui l'en empêche ensuite. */
	public function testSecuredSaleIsNotDeleted(): void {

		$eSale = $this->createSale(6.0, \Clock::date(), properties: ['preparationStatus' => \selling\Sale::CONFIRMED], withPayment: FALSE);

		$this->assertTrue($eSale->acceptDelete(), 'la vente se supprime tant qu\'elle n\'est pas sécurisée');

		\selling\SaleLib::secure($eSale);

		$this->assertFalse(\selling\SaleLib::getById($eSale['id'])->acceptDelete(), 'la vente sécurisée ne se supprime plus');

	}

	private function assertSigned(\selling\Sale $eSale): void {

		$eSaleStored = \selling\SaleLib::getById($eSale['id']);

		$this->assertTrue($eSaleStored['secured'], 'la vente #'.$eSale['id'].' est sécurisée');

		$eSignature = \securing\Signature::model()
			->select(\securing\Signature::getSelection())
			->whereSource(\securing\Signature::SALE)
			->whereReference($eSale['id'])
			->sort(['id' => SORT_DESC])
			->get();

		$this->assertTrue($eSignature->notEmpty(), 'la vente #'.$eSale['id'].' a un maillon');

		if($eSignature->notEmpty()) {
			$this->assertEquals(serialize(\selling\SaleLib::getSignatureData($eSaleStored)), $eSignature['data'], 'le dernier maillon signe la vente #'.$eSale['id'].' telle qu\'en base');
			$this->assertEquals(\securing\SignatureLib::getHmac($eSignature), $eSignature['hmac'], 'et son HMAC se recalcule');
		}

	}

}
