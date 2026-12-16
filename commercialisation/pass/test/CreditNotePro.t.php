<?php
namespace pass;

/**
 * Les avoirs d'abonnement d'un client professionnel, dont la vente est hors taxes. Chaque avoir a pour base son montant et
 * pour taxe celle de son cumul (`PassLib::getCreditNoteVat()`), et sa facture prend les totaux de sa vente
 * (`\selling\InvoiceLib`) : ensemble, les avoirs rendent la base et la taxe de la finale (CGI, art. 272 et 283).
 *
 * Le contrat vaut 3,00 € hors taxes, trois livraisons d'un seul produit à 1,00 €, à 5,5 %. La finale porte 3,00 € et
 * 0,17 € de taxe, arrondie de 16,5 c. Annulées une à une, les livraisons donnent des cumuls de 5,5 c, 11 c et la finale :
 * 0,06 €, 0,05 € puis 0,06 €. Chaque pièce prise seule dirait 0,06 € (5,5 c arrondis), et les trois 0,18 €, un centime de
 * plus que la finale.
 *
 * Le jour du test est le dernier jour facturé de la structure, ou aujourd'hui, et jamais un mardi, jour des livraisons
 * de l'offre du décor.
 *
 * Lancement : dev/test package=pass file=CreditNotePro
 */
class CreditNoteProTest extends InvoiceContentFixtureTest {

	public function testCanceledOneByOne(): void {

		$this->setToday();

		$eProduct = $this->createProduct('Poireau du mois', ['privatePrice' => 1.0, 'vat' => $this->getVat(5.5)]);
		$eOffer = $this->createOffer(['type' => Offer::COUNT, 'deliveries' => 3, 'price' => 3.0], [$eProduct['id'] => 1]);

		$ePass = $this->subscribePro($eOffer, ['startAt' => NULL] + $this->getPaid(\Clock::date()));

		$eSaleSubscription = \selling\SaleLib::getById($ePass['sale']['id']);
		$eInvoiceSubscription = \selling\InvoiceLib::getById($eSaleSubscription['invoice']['id']);

		$this->assertEquals(\selling\Sale::EXCLUDING, $eSaleSubscription['taxes'], 'témoin : la souscription est hors taxes');
		$this->assertEquals([3.0, 0.17, 3.17], [$eSaleSubscription['priceExcludingVat'], $eSaleSubscription['vat'], $eSaleSubscription['priceIncludingVat']], 'témoin : la vente de la finale');
		$this->assertEquals([3.0, 0.17, 3.17], [$eInvoiceSubscription['priceExcludingVat'], $eInvoiceSubscription['vat'], $eInvoiceSubscription['priceIncludingVat']], 'la finale, celle de sa vente');

		$sums = ['sale' => [0.0, 0.0, 0.0], 'invoice' => [0.0, 0.0, 0.0]];

		foreach([
			1 => [-1.0, -0.06, -1.06],
			2 => [-1.0, -0.05, -1.05],
			3 => [-1.0, -0.06, -1.06],
		] as $position => $expected) {

			$this->assertTrue(DeliveryLib::cancel($this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === $position)->first()), 'livraison '.$position.' annulée');

			$eDelivery = Delivery::model()
				->select(['creditNote'])
				->wherePass($ePass)
				->wherePosition($position)
				->get();

			$eSale = \selling\SaleLib::getById($eDelivery['creditNote']['id']);
			$eInvoice = \selling\InvoiceLib::getById($eSale['invoice']['id']);

			$sale = [$eSale['priceExcludingVat'], $eSale['vat'], $eSale['priceIncludingVat']];
			$invoice = [$eInvoice['priceExcludingVat'], $eInvoice['vat'], $eInvoice['priceIncludingVat']];

			$this->assertEquals(\selling\Customer::PRO, $eInvoice['customer']['type'], 'avoir '.$position.' : un professionnel');
			$this->assertEquals($expected, $sale, 'avoir '.$position.' : la vente, la taxe de son cumul');
			$this->assertEquals($sale, $invoice, 'avoir '.$position.' : la facture, celle de sa vente');
			$this->assertTrue(abs(-1 * $eSale['priceIncludingVat'] - 1.06) <= 0.01 + 1e-9, 'avoir '.$position.' : le TTC à un centime de 1,00 × 1,055 arrondi');

			foreach([0, 1, 2] as $key) {
				$sums['sale'][$key] = round($sums['sale'][$key] + $sale[$key], 2);
				$sums['invoice'][$key] = round($sums['invoice'][$key] + $invoice[$key], 2);
			}

		}

		$this->assertEquals([-3.0, -0.17, -3.17], $sums['sale'], 'les trois ventes rendent la finale');
		$this->assertEquals([-3.0, -0.17, -3.17], $sums['invoice'], 'les trois factures rendent la finale');

	}

}
?>
