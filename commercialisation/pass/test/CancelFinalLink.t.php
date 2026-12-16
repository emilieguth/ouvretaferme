<?php
namespace pass;

require_once __DIR__.'/../../payment/test/PartnerProviderFixture.php';

/**
 * La résiliation retire les liens de paiement de la finale, à côté de ceux de la vente (`PassLib::cancel()`). L'avoir
 * des livraisons annulées réduit ce que doit la finale : un lien créé avant lui, qui vit des jours dans une boite
 * e-mail, ferait payer ce que les avoirs couvrent.
 *
 * Le prestataire des liens est celui des tests (`payment\PartnerProviderFixture`), posé sous la valeur Stripe : il
 * retire un lien sans parler à personne, et la copie publique, qui ne déclare aucun prestataire, s'éprouve comme la
 * dev. Les requêtes HTTP restent verrouillées pendant la résiliation.
 *
 * Lancement : dev/test package=pass file=CancelFinalLink
 */
class CancelFinalLinkTest extends PassFixtureTest {

	public function setUp(): void {

		parent::setUp();

		\payment\PartnerProviderFixture::install(\payment\Link::STRIPE);

	}

	public function tearDown(): void {

		\payment\PartnerProviderFixture::uninstall();

		parent::tearDown();

	}

	// Le lien actif de la vente de la souscription, ou de sa finale quand `$eInvoice` est posée
	private function createLink(\selling\Sale $eSale, \selling\Invoice $eInvoice, float $amount): \payment\Link {

		$eLink = new \payment\Link([
			'source' => $eInvoice->empty() ? \payment\Link::SALE : \payment\Link::INVOICE,
			'invoice' => $eInvoice,
			'sale' => $eInvoice->empty() ? $eSale : new \selling\Sale(),
			'partner' => \payment\Link::STRIPE,
			'customer' => $eSale['customer'],
			'structure' => $eSale['structure'],
			'amountIncludingVat' => $amount,
			'paymentLinkId' => 'plink_zzCancelFinalLink_'.($eInvoice->empty() ? 'sale_'.$eSale['id'] : 'invoice_'.$eInvoice['id']),
			'validUntil' => date('Y-m-d', \Clock::shift('+ 5 days')),
			'status' => \payment\Link::ACTIVE,
		]);

		// Posé par le modèle : LinkLib::create() crée le lien chez Stripe, et refuse une finale déjà réglée, alors que
		// seul compte ici qu'un lien actif porte la finale au moment de la résiliation
		\payment\Link::model()->insert($eLink);

		return $eLink;

	}

	private function getStatus(\payment\Link $eLink): string {

		return \payment\Link::model()
			->select('status')
			->whereId($eLink)
			->getValue('status');

	}

	/**
	 * Réglé en une fois, la finale émise au règlement, deux livraisons faites. Résilié après la deuxième, l'abonnement
	 * fait l'avoir des quatre autres, et la résiliation retire le lien de la finale, comme celui de la vente. Résilié
	 * après la cinquième, il fait l'avoir de la sixième et retire aussi le lien. La résiliation retire le lien de la
	 * finale qu'elle fasse un avoir ou non : le vendeur en crée un autre sur ce qui reste dû.
	 */
	public function testCancelRemovesFinalLinks(): void {

		foreach([2, 5] as $end) {

			$ePass = $this->subscribe($this->createOffer(['type' => Offer::COUNT, 'deliveries' => 6]), ['startAt' => NULL] + $this->getPaid(\Clock::date()));

			foreach($this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] <= 2) as $eDelivery) {
				$this->assertTrue(DeliveryLib::done($eDelivery), 'décor : livraison faite');
			}

			$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

			if($this->assertDecorPresent($eSale['invoice']->notEmpty(), 'la finale émise au règlement') === FALSE) {
				return;
			}

			$eInvoice = \selling\InvoiceLib::getById($eSale['invoice']['id']);

			$eLinkInvoice = $this->createLink($eSale, $eInvoice, 30.0);
			$eLinkSale = $this->createLink($eSale, new \selling\Invoice(), 30.0);

			\util\CurlLib::setLocked(TRUE);

			try {

				$canceled = PassLib::cancel(new Pass([
					'id' => $ePass['id'],
					'canceledReason' => 'Déménagement',
					'cancelEnd' => DeliveryLib::getByPass($ePass)->find(fn(Delivery $e) => $e['position'] === $end)->first()['id']
				]));

			} finally {
				\util\CurlLib::setLocked(FALSE);
			}

			$this->assertTrue($canceled, 'témoin : l\'abonnement est résilié après la livraison '.$end);

			$this->assertEquals(
				['finale' => \payment\Link::INACTIVE, 'vente' => \payment\Link::INACTIVE],
				['finale' => $this->getStatus($eLinkInvoice), 'vente' => $this->getStatus($eLinkSale)],
				'résilié après la livraison '.$end
			);

		}

		$this->assertEquals([], \payment\PartnerProviderFixture::getRefused(), 'la résiliation ne demande au prestataire que le retrait des liens');

	}

}
?>
