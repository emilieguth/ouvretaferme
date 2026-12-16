<?php
namespace preaccounting;

/**
 * Une vente remboursée en partie : un règlement plus grand que la vente, et un règlement négatif qui
 * rend la différence, chacun dans sa ligne de caisse.
 *
 * Chaque ligne entre en comptabilité seule (`FecCashLib::generateSellingLines()` ne passe à la
 * ventilation que son propre règlement), pour la part de la vente qu'elle porte, HT et TVA au prorata de
 * son montant. Le 05/10/2026, une vente de 14,81 TTC réglée 19,64 puis remboursée de 4,83 a écrit sa
 * ligne de 19,64 avec toute la TVA de la vente, 0,77 au lieu de 1,02 : la ventilation donnait au seul
 * règlement passé la TVA « restant à affecter », comme s'il était le dernier de la vente, et la TVA du
 * second compte de vente devenait négative, puis s'écrivait au crédit. La pièce sortait déséquilibrée
 * de 0,22.
 *
 * Les montants attendus sont posés à la main : 19,64 TTC à 5,5 % font 18,62 HT et 1,02 de TVA, 4,83
 * font 4,58 et 0,25, et les deux pièces ensemble rendent la vente, 14,04 HT et 0,77 de TVA.
 *
 * Lancement : dev/test package=preaccounting file=RefundedSaleCash
 */
class RefundedSaleCashTest extends FecFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F2;

	/** Deux comptes de vente : la TVA du dernier est ce qui reste, et c'est elle qui devenait négative. */
	private const ACCOUNT_SALE_OTHER = '7011';

	public function testEachLineWritesItsShare(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat): void {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			$vatRate = $hasVat ? 5.5 : 0.0;

			$eSale = $this->createSaleWithItems([
				[12.56, $vatRate, new \product\Product(), self::ACCOUNT_SALE_OTHER],
				[2.25, $vatRate, new \product\Product(), self::ACCOUNT_SALE],
			], withPayment: FALSE);

			$ePaymentPaid = $this->createPayment($eSale, 19.64);
			$ePaymentRefund = $this->createPayment($eSale, -4.83);

			$eSale = \selling\SaleLib::getById($eSale['id']);

			$this->assertEquals(14.81, $eSale['priceIncludingVat'], $label.' : la vente du décor vaut 14,81 TTC');
			$this->assertEquals(14.81, $eSale['paymentAmount'], $label.' : ses deux règlements la soldent');

			$eCashPaid = $this->createCashSelling($eSale, $ePaymentPaid, 19.64, $vatRate);
			$eCashRefund = $this->createCashSelling($eSale, $ePaymentRefund, 4.83, $vatRate, ['type' => \cash\Cash::DEBIT]);

			$this->importCash();

			$paid = $this->getPiece($eCashPaid, $label.', règlement');
			$refund = $this->getPiece($eCashRefund, $label.', remboursement');

			if($paid === NULL or $refund === NULL) {
				return;
			}

			[$paidProduct, $paidVat, $refundProduct, $refundVat] = $hasVat ? [-18.62, -1.02, 4.58, 0.25] : [-19.64, 0.0, 4.83, 0.0];

			$this->assertEquals($paidProduct, $this->sumFromClass($paid, (string)\account\AccountSetting::PRODUCT_ACCOUNT_CLASS), $label.' : le règlement porte sa part du HT');
			$this->assertEquals($paidVat, $this->sumFromClass($paid, \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT), $label.' : le règlement porte sa part de la TVA');
			$this->assertEquals($refundProduct, $this->sumFromClass($refund, (string)\account\AccountSetting::PRODUCT_ACCOUNT_CLASS), $label.' : le remboursement rend sa part du HT');
			$this->assertEquals($refundVat, $this->sumFromClass($refund, \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT), $label.' : le remboursement rend sa part de la TVA');

			// Au livre des recettes la pièce ne porte que la recette, sans contrepartie de caisse : l'équilibre
			// ne se lit qu'en comptabilité complète
			if($accountingMode === \financialYear\FinancialYear::ACCOUNTING) {
				$this->assertEquals(0.0, round(array_sum($paid), 2), $label.' : la pièce du règlement est équilibrée');
				$this->assertEquals(0.0, round(array_sum($refund), 2), $label.' : la pièce du remboursement est équilibrée');
			}

		});

	}

	/** Les écritures de la ligne, agrégées par compte, une fois l'import passé. */
	private function getPiece(\cash\Cash $eCash, string $label): ?array {

		$hash = $this->getCashForFec($eCash['id'])['accountingHash'];

		if($this->assertDiffer(NULL, $hash, $label.' : la ligne de caisse est importée') === FALSE) {
			return NULL;
		}

		return $this->aggregateOperations($hash);

	}

	/** L'assujettissement de la structure, écrit en base et relu par la structure connectée, qui le mémoïse. */
	private function setHasVat(bool $hasVat): void {

		// Sans build() : le décor pose un booléen déjà typé, il n'y a ni saisie ni borne à valider
		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

	}

}
?>
