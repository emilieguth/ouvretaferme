<?php
namespace invoicing;

/**
 * Le récapitulatif des montants d'une facture électronique (InvoicingUi::getAmountRows()).
 *
 * Il se lisait de haut en bas sans jamais tomber juste : le sous-total des articles était suivi
 * de la remise et des frais, puis du TTC, puis de « dont TVA » et « dont montant HT ». Aucune
 * addition des lignes affichées ne donnait la ligne en dessous, et « Montant HT » nommait deux
 * valeurs différentes à quatre lignes d'écart. Relevé le 12/09/2026 sur des factures Amazon et
 * PUM de deux structures.
 *
 * Le contrat tenu ici : les montants que le récapitulatif affiche s'additionnent sur la facture
 * (articles - remises + frais = HT, TTC - déjà réglé = net à régler), et le récapitulatif ne montre
 * une ligne de règlement, de HT ou de TVA que lorsqu'elle dit quelque chose.
 *
 * Lancement : dev/test package=invoicing file=AmountSummary
 */
class AmountSummaryTest extends \Test {

	public function testTheTotalsAddUpWithAllowancesAndCharges(): void {

		$eInvoicing = new Invoicing([
			'hasVat' => TRUE,
			'priceExcludingVat' => 13973.45, 'vat' => 2794.69, 'priceIncludingVat' => 16768.14,
			'netPriceIncludingVat' => 16768.14, 'amountDueForPayment' => 0.0, 'paymentDepositAmount' => 16768.14,
			'direction' => Invoicing::IN, 'pdpPaymentAmount' => NULL,
			'paymentAmount' => NULL, 'depositsReference' => [],
			'allowances' => [], 'charges' => [
				['amount' => 8.0, 'reason' => 'Frais fixe'],
				['amount' => 66.0, 'reason' => 'Frais port'],
				['amount' => 15.87, 'reason' => 'Surcharge énergie'],
				['amount' => 28.80, 'reason' => 'Eco contribution'],
			],
		]);

		$this->assertEquals(13973.45, $this->sumDetails($eInvoicing), 'les « dont » du bloc HT totalisent le HT');
		$this->assertEquals(0.0, $eInvoicing->getRemainingAmount(), 'TTC - déjà réglé = net à régler');

		// La casse de l'émetteur, qui écrit son libellé en tête de ligne, ne se lit pas derrière « dont »
		$html = new InvoicingUi()->getAmountRows($eInvoicing);

		$this->assertTrue(str_contains($html, 'frais port') and str_contains($html, 'Frais port') === FALSE, 'le libellé de l\'émetteur est repris tel quel, initiale abaissée');

	}

	/** Une remise se déduit : elle doit s'afficher négative, sinon l'addition ne tombe plus. */
	public function testAnAllowanceIsShownNegative(): void {

		$eInvoicing = new Invoicing([
			'hasVat' => TRUE,
			'priceExcludingVat' => 47.79, 'vat' => 9.56, 'priceIncludingVat' => 57.35,
			'netPriceIncludingVat' => 57.35, 'amountDueForPayment' => 0.0, 'paymentDepositAmount' => 57.35,
			'direction' => Invoicing::IN, 'pdpPaymentAmount' => NULL,
			'paymentAmount' => NULL, 'depositsReference' => [],
			'allowances' => [['amount' => 1.11, 'reason' => 'Remise']],
			'charges' => [['amount' => 1.11, 'reason' => 'Frais d\'expédition']],
		]);

		$this->assertTrue(str_contains(new InvoicingUi()->getAmountRows($eInvoicing), \util\TextUi::money(-1.11)), 'la remise est retranchée');
		$this->assertEquals(47.79, $this->sumDetails($eInvoicing), 'remise et frais se compensent sur ce cas');

	}

	/**
	 * Une facture que personne n'a encore réglée affichait « Dont montant déjà réglé 0,00 € » puis
	 * un net à régler qui recopiait le TTC de la ligne au-dessus. Deux lignes pour ne rien dire.
	 */
	public function testNothingPaidShowsNoPaymentRow(): void {

		$properties = [
			'hasVat' => TRUE,
			'priceExcludingVat' => 30.82, 'vat' => 6.16, 'priceIncludingVat' => 36.99,
			'netPriceIncludingVat' => 36.99, 'amountDueForPayment' => 36.99, 'paymentDepositAmount' => NULL,
			'direction' => Invoicing::IN, 'pdpPaymentAmount' => NULL,
			'paymentAmount' => NULL, 'depositsReference' => [],
			'allowances' => [], 'charges' => [],
		];

		$eInvoicing = new Invoicing($properties);

		$this->assertEquals(0.0, $eInvoicing->getPaidAmount(), 'rien de réglé');

		$html = new InvoicingUi()->getAmountRows($eInvoicing);
		$htmlPaid = new InvoicingUi()->getAmountRows(new Invoicing(['paymentAmount' => 10.0] + $properties));

		$this->assertTrue(str_starts_with($htmlPaid, $html) and $htmlPaid !== $html, 'le règlement ajoute ses lignes sous le TTC, et seulement quand il existe');

	}

	/** Sans TVA, un seul total : le HT et le TTC diraient deux fois la même chose. */
	public function testWithoutVatASingleTotal(): void {

		$properties = [
			'hasVat' => FALSE,
			'priceExcludingVat' => 200.0, 'vat' => 0.0, 'priceIncludingVat' => 200.0,
			'netPriceIncludingVat' => 200.0, 'amountDueForPayment' => 200.0, 'paymentDepositAmount' => NULL,
			'direction' => Invoicing::IN, 'pdpPaymentAmount' => NULL,
			'paymentAmount' => 50.0, 'depositsReference' => [],
			'allowances' => [], 'charges' => [],
		];

		$eInvoicing = new Invoicing($properties);

		$this->assertEquals(1, substr_count(new InvoicingUi()->getAmountRows($eInvoicing), \util\TextUi::money(200.0)), 'aucune ligne de TVA ni de HT');
		$this->assertEquals(2, substr_count(new InvoicingUi()->getAmountRows(new Invoicing(['hasVat' => TRUE] + $properties)), \util\TextUi::money(200.0)), 'avec TVA, le HT et le TTC');

		$this->assertEquals(150.0, $eInvoicing->getRemainingAmount(), 'le règlement partiel se déduit du total');

	}

	/** Un acompte déclaré (BT-113) et le reste dû (BT-115) réglé dans Ouvretaferme : plus rien à régler. */
	public function testDepositAndRemainingPaid(): void {

		$eInvoicing = new Invoicing([
			'direction' => Invoicing::IN, 'pdpPaymentAmount' => NULL,
			'hasVat' => TRUE,
			'priceExcludingVat' => 11700.0, 'vat' => 2340.0, 'priceIncludingVat' => 14040.0,
			'netPriceIncludingVat' => 14040.0, 'amountDueForPayment' => 9828.0, 'paymentDepositAmount' => 4212.0,
			'paymentAmount' => 9828.0, 'depositsReference' => [],
			'allowances' => [], 'charges' => [],
		]);

		$this->assertEquals(14040.0, $eInvoicing->getPaidAmount(), 'l\'acompte et le règlement du reste');
		$this->assertEquals(0.0, $eInvoicing->getRemainingAmount(), 'net à régler nul');

	}

	/** Un acompte qui dépasse le total laisse BT-115 négatif : ce n'est pas un reste à payer. */
	public function testAnOverpaymentIsNotAmountDue(): void {

		$eInvoicing = new Invoicing([
			'hasVat' => TRUE,
			'priceExcludingVat' => 100.0, 'vat' => 20.0, 'priceIncludingVat' => 120.0,
			'netPriceIncludingVat' => 120.0, 'amountDueForPayment' => -30.0, 'paymentDepositAmount' => 150.0,
			'direction' => Invoicing::IN, 'pdpPaymentAmount' => NULL,
			'paymentAmount' => NULL, 'depositsReference' => [],
			'allowances' => [], 'charges' => [],
		]);

		$this->assertEquals(-30.0, $eInvoicing->getRemainingAmount(), 'le trop-perçu');

		$html = new InvoicingUi()->getAmountRows($eInvoicing);

		$this->assertTrue(str_contains($html, \util\TextUi::money(30.0)) and str_contains($html, \util\TextUi::money(-30.0)) === FALSE, 'le trop-perçu s\'annonce comme tel, jamais en négatif');

	}

	/** Le numéro de l'acompte (BT-25), quand la plateforme le transmet, dit d'où vient le déjà réglé. */
	public function testDepositReferencesAreNamed(): void {

		$eInvoicing = new Invoicing([
			'hasVat' => TRUE,
			'priceExcludingVat' => 49.92, 'vat' => 9.98, 'priceIncludingVat' => 59.90,
			'netPriceIncludingVat' => 59.90, 'amountDueForPayment' => 0.0, 'paymentDepositAmount' => 59.90,
			'direction' => Invoicing::IN, 'pdpPaymentAmount' => NULL,
			'paymentAmount' => NULL, 'depositsReference' => ['1427747922'],
			'allowances' => [], 'charges' => [],
		]);

		$this->assertTrue(str_contains(new InvoicingUi()->getAmountRows($eInvoicing), '1427747922'), 'le numéro d\'acompte accompagne le montant');

	}

	/**
	 * La fiche de la page tire ses montants de la même source que le tableau des panneaux
	 * (`InvoicingUi::getAmounts()`) : la remise y est retranchée, le trop-perçu dit comme tel, le
	 * numéro d'acompte nommé, et rien de réglé n'ajoute aucune rangée.
	 */
	public function testTheRecordReadsTheSameAmounts(): void {

		$properties = [
			'hasVat' => TRUE,
			'priceExcludingVat' => 100.0, 'vat' => 20.0, 'priceIncludingVat' => 120.0,
			'netPriceIncludingVat' => 120.0, 'amountDueForPayment' => -30.0, 'paymentDepositAmount' => 150.0,
			'direction' => Invoicing::IN, 'pdpPaymentAmount' => NULL,
			'paymentAmount' => NULL, 'depositsReference' => ['1427747922'],
			'allowances' => [['amount' => 1.11, 'reason' => 'Remise']], 'charges' => [['amount' => 1.11, 'reason' => 'Frais port']],
		];

		$html = new InvoicingUi()->getRecordAmounts(new Invoicing($properties));

		$this->assertTrue(str_contains($html, \util\TextUi::money(-1.11)), 'la remise est retranchée');
		$this->assertTrue(str_contains($html, 'frais port'), 'le libellé de l\'émetteur suit « dont »');
		$this->assertTrue(str_contains($html, \util\TextUi::money(30.0)) and str_contains($html, \util\TextUi::money(-30.0)) === FALSE, 'le trop-perçu, jamais en négatif');
		$this->assertTrue(str_contains($html, '1427747922'), 'le numéro d\'acompte');

		$htmlUnpaid = new InvoicingUi()->getRecordAmounts(new Invoicing(['paymentDepositAmount' => NULL, 'amountDueForPayment' => 120.0] + $properties));

		$this->assertEquals(1, substr_count($htmlUnpaid, 'util-record-item'), 'rien de réglé, une seule rangée');

	}

	/** Somme des sous-lignes « dont » du bloc HT : les articles, moins les remises, plus les frais. */
	private function sumDetails(Invoicing $eInvoicing): float {

		return round($eInvoicing->getLinesAmount() - $eInvoicing->getAllowancesAmount() + $eInvoicing->getChargesAmount(), 2);

	}

}
?>
