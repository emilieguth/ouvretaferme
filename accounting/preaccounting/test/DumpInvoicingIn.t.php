<?php
namespace preaccounting;

/**
 * Dump de contrôle de l'import en compta des factures électroniques (invoicing) :
 *   - OUT (vente) : produit 70x + TVA collectée 44571 au CRÉDIT, banque au DÉBIT, journal VEN
 *   - IN (achat)  : sens inversé (charge 60x + TVA déductible 44566 au DÉBIT, banque au CRÉDIT), journal ACH
 * Vérifie que chaque écriture est équilibrée (D = C).
 *
 * ⚠️ La moitié achat n'est pas atteinte par ce chemin : `getPayments()` sert l'écran « Importer les
 * ventes », qui ne rend que les factures de rôle vente. Elle le redeviendra par l'écran des achats,
 * qui aura son propre point d'entrée. C'est la raison d'être de la facture d'achat que le cas pose :
 * elle n'est pas là pour être comptabilisée, elle est là pour être écartée, et c'est ce qui prouve
 * que la borne de rôle mord vraiment.
 *
 * Le cas lisait la facture électronique 1, le mouvement bancaire 1969, la facture 18470, le client
 * 28832 et le mode 77 de la structure 7, sur une fenêtre de juillet 2026 : cinq lignes de la copie de
 * production, un mode de règlement désigné par son identifiant, une période qui sortirait du dernier
 * exercice avec le temps, et un compte de « une seule facture sur la fenêtre » qui dépendait de ce que
 * le parc y avait laissé. Il pose désormais ses deux factures électroniques, leurs règlements et leurs
 * mouvements bancaires dans la transaction de la méthode, et n'affirme plus que sur elles.
 *
 * Lancement : dev/test package=preaccounting file=DumpInvoicingIn
 */
class DumpInvoicingInTest extends FecFixtureTest {

	const ACCOUNTING_TYPE = \financialYear\FinancialYear::CASH;

	/** Le montant et le taux de la facture de vente du cas, et ceux de la facture d'achat. */
	private const SALE_ITEMS = [[418.90, 5.5]];
	private const PURCHASE_AMOUNT = 240.00;
	private const PURCHASE_VAT_RATE = 20.0;

	/**
	 * Le règlement encaissé d'une facture électronique de vente, rapproché d'un crédit bancaire : c'est
	 * la ligne que l'écran « Importer les ventes » doit servir.
	 */
	private function createPaymentOut(): \payment\Payment {

		$eInvoice = $this->createInvoice($this->createSaleWithItems(self::SALE_ITEMS, withPayment: FALSE));
		$eInvoicing = $this->createInvoicing($eInvoice);

		$eCashflow = $this->createCashflowOnBankAccount(\bank\Cashflow::CREDIT, $eInvoice['priceIncludingVat'], 'Virement reçu du cas invoicing');

		return $this->createPaymentOnInvoicing($eInvoicing, $eInvoice['priceIncludingVat'], $eCashflow);

	}

	/**
	 * Le règlement décaissé d'une facture électronique reçue, rapproché d'un débit bancaire : l'écran des
	 * ventes ne doit jamais le servir.
	 */
	private function createPaymentIn(): \payment\Payment {

		$eInvoicing = $this->createInvoicingIn(self::PURCHASE_AMOUNT, self::PURCHASE_VAT_RATE);

		$eCashflow = $this->createCashflowOnBankAccount(\bank\Cashflow::DEBIT, -self::PURCHASE_AMOUNT, 'Virement émis du cas invoicing');

		return $this->createPaymentOnInvoicing($eInvoicing, self::PURCHASE_AMOUNT, $eCashflow);

	}

	/** Les règlements de factures électroniques de vente du jour, tels que l'écran d'import les liste. */
	private function getPaymentsOut(): \Collection {

		return ResumeLib::getPayments(
			$this->getStructureAccounting(),
			'invoicing',
			\Clock::date(),
			\Clock::date(),
			\invoicing\Invoicing::OUT
		);

	}

	private function dump(\payment\Payment $ePayment): array {

		$eInvoicing = $ePayment['invoicing'];
		$external = $eInvoicing['invoice']->empty() ? ' [EXTERNE]' : ' [OTF]';

		echo "\n=== [IMPORT] Payment #".$ePayment['id'].' / '.$eInvoicing['number'].' ('.$eInvoicing['direction'].')'.$external.' payé '.$ePayment['amountIncludingVat']." ===\n";

		$totalDebit = 0.0;
		$totalCredit = 0.0;

		foreach($ePayment['operations'] as $operation) {

			$debit = (float)$operation[FecLib::FEC_COLUMN_DEBIT];
			$credit = (float)$operation[FecLib::FEC_COLUMN_CREDIT];

			$totalDebit += $debit;
			$totalCredit += $credit;

			echo sprintf("  %-4s %-10s  D %8.2f  C %8.2f  tva=%s  %s\n",
				$operation[FecLib::FEC_COLUMN_JOURNAL_CODE],
				$operation[FecLib::FEC_COLUMN_ACCOUNT_LABEL] ?: '(vide)',
				$debit, $credit,
				$operation[FecLib::EXTRA_FEC_COLUMN_VAT_RATE],
				$operation[FecLib::FEC_COLUMN_PAYMENT_METHOD] ?? '');

		}

		echo sprintf("  %-15s  D %8.2f  C %8.2f\n", 'TOTAL', $totalDebit, $totalCredit);

		return [round($totalDebit, 2), round($totalCredit, 2)];

	}

	public function testDump(): void {

		if($this->requireFinancialYear() === FALSE or $this->requirePartner() === FALSE) {
			return;
		}

		$ePaymentOut = $this->createPaymentOut();
		$ePaymentIn = $this->createPaymentIn();

		$cPayment = $this->getPaymentsOut();
		$ids = array_map(intval(...), $cPayment->getIds());

		$this->assertTrue(in_array($ePaymentOut['id'], $ids), 'le règlement de la facture électronique de vente est servi à l\'écran d\'import');
		$this->assertFalse(in_array($ePaymentIn['id'], $ids), 'celui de la facture reçue ne l\'est pas : l\'écran des ventes ne montre que son rôle');

		$ePayment = $cPayment->offsetGet(array_search($ePaymentOut['id'], $ids));

		[$totalDebit, $totalCredit] = $this->dump($ePayment);

		$this->assertEquals($totalDebit, $totalCredit, 'écriture invoicing équilibrée (D = C)');
		$this->assertEquals(round($ePaymentOut['amountIncludingVat'], 2), $totalDebit, 'et portant le montant réglé');

		// Lire ne comptabilise pas : `getPayments()` génère les lignes FEC en mémoire et ne les écrit
		// nulle part. Le contrôle est ici plutôt que dans le `tearDown()`, qui ne peut plus rien assérer.
		$this->assertTrue($ePayment['accountingHash'] === NULL, 'le règlement posé ressort non importé');

	}

}
?>
