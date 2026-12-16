<?php
namespace preaccounting;

/**
 * Une vente réglée au cahier, puis vidée de tous ses articles : elle vaut 0 € et garde son règlement. Son statut de
 * paiement passe en trop-perçu (`SaleLib::recalculate()`), et la ligne du cahier attend sous un motif qui nomme la
 * vente à corriger (`ImportLib::IGNORED_ZERO_DOCUMENT`). Avant, le statut restait « payé » et la répartition du
 * règlement divisait par le total nul, ce qui faisait tomber tout l'écran d'import du mois.
 *
 * Lancement : dev/test package=preaccounting file=FecCashZeroSale
 */
class FecCashZeroSaleTest extends FecFixtureTest {

	const ACCOUNTING_TYPE = \financialYear\FinancialYear::CASH;

	public function testEmptiedSaleBecomesOverpaid(): void {

		$eSale = \selling\SaleLib::getById($this->createEmptiedSale()['sale']['id']);

		$this->assertEquals(0, $eSale['items'], 'la vente n\'a plus d\'article');
		$this->assertEquals(15.83, (float)$eSale['paymentAmount'], 'la vente garde son règlement');
		$this->assertEquals(\selling\Sale::OVERPAID, $eSale['paymentStatus'], 'une vente réglée puis vidée est en trop-perçu');

	}

	public function testEmptiedSaleCashWaitsWithItsReason(): void {

		$eCash = $this->createEmptiedSale();

		$fecCashLib = new FecCashLib(
			$this->getAccounts(),
			eStructure: $this->eStructure,
			search: $this->getSearch(),
			cCash: new \Collection([$eCash]),
		);

		[$fec, ] = $fecCashLib->generate();

		$this->assertEquals(0, count($fec), 'la ligne de la vente à 0 € ne produit aucune écriture');

		$eCash['operations'] = $fec;
		$eCash['missing'] = $fecCashLib->getMissingByCash()[$eCash['id']] ?? ['reasons' => [], 'cItem' => new \Collection()];

		$this->assertEquals(ImportLib::IGNORED_ZERO_DOCUMENT, ImportLib::getIgnoredReason($eCash), 'la ligne attend que la vente soit corrigée');

	}

	/** Le cas constaté en production le 07/12 : la ligne du cahier est validée avant que la vente perde ses articles. */
	private function createEmptiedSale(): \cash\Cash {

		$eSale = $this->createSaleWithItems([[15.83, 5.5]]);
		$ePayment = \payment\PaymentLib::getById($eSale['cPayment']->first()['id']);

		$eCash = $this->createCashSelling($eSale, $ePayment, 15.83, 5.5);

		$cItem = \selling\Item::model()
			->select(\selling\Item::getSelection())
			->whereSale($eSale)
			->getCollection();

		foreach($cItem as $eItem) {
			\selling\ItemLib::delete($eItem);
		}

		return $this->getCashForFec($eCash['id']);

	}

}
?>
