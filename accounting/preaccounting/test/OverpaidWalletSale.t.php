<?php
namespace preaccounting;

/**
 * Une vente réglée par cagnotte au-delà de son prix, la cagnotte tenue sur le 411.
 *
 * Le 25/08/2026, une vente de 28,50 réglée 50,00 par cagnotte s'est écrite 411 au débit de 50,00 contre
 * 707 au crédit de 28,50 : le générateur des règlements ne logeait un écart que pour un règlement
 * rapproché d'un mouvement bancaire, et un règlement par cagnotte n'en a pas. Le trop-perçu se loge
 * depuis le 13/09/2026 (`Payment::getAccountingGap()`) et le 18/09/2026 (`generateOverpaymentLine()`).
 * Ce fichier fige la règle sur le cas qui l'a fait voir.
 *
 * Attendu, posé à la main : le produit est le prix de la vente, 28,50 sans TVA, 23,75 HT et 4,75 de TVA
 * à 20 %, et le reste du règlement, 21,50, s'écrit ailleurs qu'en produit.
 *
 * Lancement : dev/test package=preaccounting file=OverpaidWalletSale
 */
class OverpaidWalletSaleTest extends FecFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F2;

	public function testOverpaymentIsLogged(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat): void {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			// La tenue de la structure du signalement en août : la trésorerie, où le règlement porte le produit
			$this->setAccountingMode($accountingMode);
			$this->setAccountingType(\financialYear\FinancialYear::CASH);
			$this->setHasVat($hasVat);
			$this->setWalletCustomerAccountNumber(\account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS);

			$eSale = $this->createSaleWithItems([[28.50, $hasVat ? 20.0 : 0.0]], withPayment: FALSE);

			\payment\WalletLib::enable(\selling\CustomerLib::getById($eSale['customer']['id']), 200.00);

			$eSale = \selling\SaleLib::getById($eSale['id']);
			$eSale['customer'] = \selling\CustomerLib::getById($eSale['customer']['id']);

			$ePayment = $this->createPayment($eSale, 50.00, $this->getMethodWallet());

			$this->assertTrue($ePayment['methodWallet']->notEmpty(), $label.' : le règlement a débité la cagnotte du client');
			$this->assertEquals(50.00, \selling\SaleLib::getById($eSale['id'])['paymentAmount'], $label.' : la vente est réglée 50,00');

			$this->setAdminOnline();
			ImportLib::do($this->getStructureAccounting(), 'wallet', substr(\Clock::date(), 0, 7).'-01', $this->getRegister());

			$hash = \payment\PaymentLib::getById($ePayment['id'])['accountingHash'];

			if($this->assertDiffer(NULL, $hash, $label.' : le règlement est importé') === FALSE) {
				return;
			}

			$piece = $this->aggregateOperations($hash);

			$this->assertEquals($hasVat ? -23.75 : -28.50, $this->sumFromClass($piece, (string)\account\AccountSetting::PRODUCT_SOLD_ACCOUNT_CLASS), $label.' : le produit est le prix de la vente');
			$this->assertEquals($hasVat ? -4.75 : 0.0, $this->sumFromClass($piece, \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT), $label.' : la TVA est celle de la vente');

			// Au livre des recettes la pièce ne porte que la recette, sans contrepartie : l'équilibre ne se
			// lit qu'en comptabilité complète
			if($accountingMode === \financialYear\FinancialYear::ACCOUNTING) {
				$this->assertEquals(50.00, $this->sumFromClass($piece, \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS), $label.' : la cagnotte au débit du règlement');
				$this->assertEquals(0.0, round(array_sum($piece), 2), $label.' : la pièce est équilibrée, le trop-perçu logé');
			}

		});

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
