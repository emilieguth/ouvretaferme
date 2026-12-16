<?php
namespace invoicing;

/**
 * La fiche d'une facture électronique reçue montre les opérations bancaires qu'elle a rapprochées, et
 * propose le rapprochement manuel tant qu'elle en attend un (demandé le 2026-12-12).
 *
 * Avant, la fiche d'une facture réglée par prélèvement ne nommait aucune opération, et rien n'y
 * rapprochait une opération. La page lit ses rapprochements par `\bank\ReconciliationLib::getByInvoicing()`
 * et n'ouvre le rapprochement manuel que si `Invoicing::acceptReconciliateCashflow()` l'accepte : ce sont
 * ces deux lectures que les cas éprouvent, l'écran se jugeant dans Chrome.
 *
 * Lancement : dev/test package=invoicing file=ReconciliationView
 */
class ReconciliationViewTest extends \bank\ReconciliationFixtureTest {

	private function read(Invoicing $eInvoicing): Invoicing {

		return Invoicing::model()
			->select(Invoicing::getSelection())
			->whereId($eInvoicing)
			->get();

	}

	/**
	 * Les valeurs que la plateforme ou la synchronisation posent en production, et qu'aucun geste du produit
	 * n'écrit : `build()` n'a rien à vérifier sur un état que seul un tiers fabrique.
	 */
	private function setValues(Invoicing $eInvoicing, array $values): Invoicing {

		Invoicing::model()->update($eInvoicing, $values);

		return $this->read($eInvoicing);

	}

	public function testAcceptReconciliateCashflow(): void {

		if($this->requirePartner() === FALSE) {
			return;
		}

		$eInvoicing = $this->read($this->createInvoicing(Invoicing::IN, 380, self::AMOUNT));
		$this->assertTrue($eInvoicing->acceptReconciliateCashflow(), 'une facture reçue sans règlement attend une opération');

		// Le cas relevé le 2026-12-12 : le prélèvement transmis réglé par la plateforme, qu'aucune opération ne porte
		$eInvoicingDebit = $this->createInvoicing(Invoicing::IN, 380, self::AMOUNT);
		$this->createPayment($eInvoicingDebit);
		$eInvoicingDebit = $this->setValues($eInvoicingDebit, ['paymentAmount' => self::AMOUNT, 'paymentStatus' => Invoicing::PAID]);
		$this->assertTrue($eInvoicingDebit->acceptReconciliateCashflow(), 'une facture réglée sans opération attend encore la sienne');
		$this->assertTrue($eInvoicingDebit->getPaymentPending()->notEmpty(), 'son règlement est celui qu\'une opération rapprochera');

		$eReconciliation = $this->createInvoicingReconciled(self::AMOUNT, self::AMOUNT, self::AMOUNT);
		$this->assertFalse($this->read($eReconciliation['invoicing'])->acceptReconciliateCashflow(), 'une facture soldée par une opération rapprochée n\'en attend plus');

		$this->assertTrue($this->read($this->createInvoicing(Invoicing::OUT, 380, self::AMOUNT))->acceptReconciliateCashflow(), 'une facture émise sans règlement n\'attend pas d\'opération');

		$eInvoicingSelfBilled = $this->setValues($this->createInvoicing(Invoicing::OUT, 380, self::AMOUNT), ['type' => 389]);
		$this->assertFalse($eInvoicingSelfBilled->acceptReconciliateCashflow(), 'une auto-facture ne se rapproche pas depuis cette fiche');

		$eInvoicingDead = $this->setValues($this->createInvoicing(Invoicing::IN, 380, self::AMOUNT), ['pdpStatus' => InvoicingSetting::STATUS_REFUSED]);
		$this->assertFalse($eInvoicingDead->acceptReconciliateCashflow(), 'une facture refusée ne se rapproche plus');

		$eInvoicingUnread = $this->setValues($this->createInvoicing(Invoicing::IN, 380, self::AMOUNT), ['status' => Invoicing::ERROR]);
		$this->assertFalse($eInvoicingUnread->acceptReconciliateCashflow(), 'une facture non lue ne se rapproche pas');

		$eInvoicingZero = $this->read($this->createInvoicing(Invoicing::IN, 380, 0.0));
		$this->assertFalse($eInvoicingZero->acceptReconciliateCashflow(), 'une facture à zéro n\'attend aucun règlement');

		$eInvoicingOverpaid = $this->setValues($this->createInvoicing(Invoicing::IN, 380, self::AMOUNT), ['paymentAmount' => round(self::AMOUNT + 1, 2)]);
		$this->assertFalse($eInvoicingOverpaid->acceptReconciliateCashflow(), 'une facture trop payée ne se rapproche plus');

	}

	public function testGetByInvoicing(): void {

		if($this->requirePartner() === FALSE) {
			return;
		}

		$eReconciliation = $this->createInvoicingReconciled(self::AMOUNT, self::AMOUNT, self::AMOUNT);
		$eInvoicing = $this->read($eReconciliation['invoicing']);

		$cReconciliation = \bank\ReconciliationLib::getByInvoicing($eInvoicing);

		if($this->assertEquals([$eReconciliation['id']], $cReconciliation->getIds(), 'la facture ne retrouve pas son rapprochement')) {

			$eReconciliationRead = $cReconciliation->first();

			$this->assertTrue($eReconciliationRead['cashflow']->is($eReconciliation['cashflow']), 'le rapprochement ne nomme pas son opération');
			$this->assertEquals(self::AMOUNT, round(abs((float)$eReconciliationRead['cashflow']['amount']), 2), 'l\'opération arrive sans son montant');

			// La roue suit la règle de la banque : une facture vivante ne se détache pas, une facture morte si
			$this->assertFalse($eReconciliationRead->acceptDelete(), 'le rapprochement d\'une facture vivante s\'annule');

			$this->setValues($eInvoicing, ['pdpStatus' => InvoicingSetting::STATUS_REFUSED]);
			$this->assertTrue(\bank\ReconciliationLib::getByInvoicing($eInvoicing)->first()->acceptDelete(), 'le rapprochement d\'une facture morte ne s\'annule pas');

		}

		$this->assertTrue(\bank\ReconciliationLib::getByInvoicing($this->createInvoicing(Invoicing::IN, 380, self::AMOUNT))->empty(), 'une facture sans rapprochement en lit un');

	}

}
?>
