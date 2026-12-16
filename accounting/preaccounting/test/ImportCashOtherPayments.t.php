<?php
namespace preaccounting;

/**
 * L'import d'une ligne du cahier qui règle une vente garde à chaque autre règlement de la vente l'empreinte de sa
 * propre pièce : un règlement déjà importé reste lié aux écritures qui l'ont fait entrer. La ligne marque le sien
 * (`PaymentAccountingLib::setImported()`), et `PaymentAccountingLib::setImportedByExternal()` ne pose l'empreinte sur
 * aucun autre règlement de la vente. Une écriture qui la poserait sans écarter ceux qu'une pièce porte déjà fait rougir
 * les cas ci-dessous.
 *
 * - deux lignes du cahier sur une même vente : chaque règlement garde l'empreinte de sa ligne ;
 * - une souscription réglée par deux acomptes importés par la banque, le reste encaissé au cahier : les acomptes
 *   gardent l'empreinte de leur pièce, et la clôture d'un exercice en trésorerie reprend en produit la part livrée
 *   qu'ils ont réglée, au débit du 4191 que leur import a crédité ;
 * - les écritures de la ligne supprimées, les acomptes restent liés aux leurs.
 *
 * Le reste d'une souscription arrive au cahier sur la vente, sans facture d'acompte, quand l'abonnement est résilié
 * (`pass\PassLib::invoiceOnPayment()` ne facture plus rien) ou qu'un acompte attend encore sa génération : le décor
 * l'encaisse comme `ClosingAccrualPassDepositTest`, la vente détachée de son abonnement le temps du règlement.
 *
 * Lancement : dev/test package=preaccounting file=ImportCashOtherPayments
 */
class ImportCashOtherPaymentsTest extends FecFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	/** Une vente de 30,00 € réglée 20,00 € puis 10,00 €, chaque règlement par sa ligne du cahier, importées ensemble. */
	public function testTwoCashLinesKeepTheirHash(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat): void {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setAccountingMode($accountingMode);
			$this->setAccountingType(\financialYear\FinancialYear::CASH);
			$this->setHasVat($hasVat);

			$vatRate = $hasVat ? 5.5 : 0.0;

			$eSale = $this->createSaleWithItems([[30.00, $vatRate]], withPayment: FALSE);

			$ePaymentFirst = $this->createPayment($eSale, 20.00);
			$ePaymentSecond = $this->createPayment($eSale, 10.00);

			$eSale = \selling\SaleLib::getById($eSale['id']);

			$eCashFirst = $this->createCashSelling($eSale, $ePaymentFirst, 20.00, $vatRate);
			$eCashSecond = $this->createCashSelling($eSale, $ePaymentSecond, 10.00, $vatRate);

			$this->importCash();

			$hashFirst = $this->getCashForFec($eCashFirst['id'])['accountingHash'];
			$hashSecond = $this->getCashForFec($eCashSecond['id'])['accountingHash'];

			if($this->assertDecorPresent($hashFirst !== NULL and $hashSecond !== NULL and $hashFirst !== $hashSecond, $label.' : les deux lignes importées, chacune sous sa pièce') === FALSE) {
				return;
			}

			$this->assertEquals(
				[$hashFirst, $hashSecond],
				[$this->getPaymentHash($ePaymentFirst), $this->getPaymentHash($ePaymentSecond)],
				$label.' : chaque règlement garde l\'empreinte de sa ligne'
			);

		});

	}

	/**
	 * Une souscription de 30,00 € en 6 livraisons, 5 faites, soit 25,00 € livrés : deux acomptes de 10,00 € importés par
	 * la banque, puis 10,00 € encaissés au cahier sur la vente. Les acomptes gardent leur empreinte dans les quatre
	 * régimes.
	 *
	 * En comptabilité tenue en trésorerie, la clôture lit les acomptes au 4191 par leur empreinte
	 * (`financialYear\ClosingAccrualLib::getDepositsBySale()`). Calcul posé à la main sur la règle de l'avis du
	 * 01/12/2026 (CGI, art. 38, 2 bis) : A = 20,00 € d'acomptes au 4191, S = 10,00 € de règlement entré en produit,
	 * L = 25,00 € livrés. La créance L - (S + A) = -5,00 € ne se constate pas ; la reprise min(A, L - S) = 15,00 €
	 * passe du 4191 en produit. Au livre des recettes, rien n'attend au 4191 et la clôture ne propose rien.
	 */
	public function testDepositsKeepTheirHash(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat): void {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setAccountingMode($accountingMode);
			$this->setAccountingType(\financialYear\FinancialYear::CASH);
			$this->setHasVat($hasVat);

			$eSale = $this->createPassSale(6, 5, $hasVat, [[30.00, 5.5]]);

			$paymentsDeposit = [
				$this->createDepositImported($eSale, 10.00),
				$this->createDepositImported($eSale, 10.00),
			];

			$hashesDeposit = array_map(fn(\payment\Payment $ePayment) => $this->getPaymentHash($ePayment), $paymentsDeposit);

			if($this->assertDecorPresent(in_array(NULL, $hashesDeposit, TRUE) === FALSE, $label.' : les deux acomptes importés par la banque') === FALSE) {
				return;
			}

			$ePaymentCash = $this->createPaymentOnSubscription($eSale, 10.00, $this->getMethod());
			$eCash = $this->createCashSelling(\selling\SaleLib::getById($eSale['id']), $ePaymentCash, 10.00, $hasVat ? 5.5 : 0.0);

			$this->importCash();

			$hashCash = $this->getCashForFec($eCash['id'])['accountingHash'];

			if($this->assertDecorPresent($hashCash !== NULL, $label.' : la ligne du cahier importée') === FALSE) {
				return;
			}

			$this->assertEquals($hashCash, $this->getPaymentHash($ePaymentCash), $label.' : le règlement de la ligne porte son empreinte');

			$this->assertEquals(
				$hashesDeposit,
				array_map(fn(\payment\Payment $ePayment) => $this->getPaymentHash($ePayment), $paymentsDeposit),
				$label.' : les acomptes gardent l\'empreinte de leur pièce'
			);

			$candidates = $this->getPassCandidates($eSale);

			if($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS) {
				$this->assertEquals([], $candidates, $label.' : rien au livre des recettes');
			} else {

				$this->assertEquals(
					[[\financialYear\ClosingAccrualLib::SOURCE_PASS_DEPOSIT, \account\AccountLabelLib::pad(\account\AccountSetting::THIRD_ACCOUNT_RECEIVED_DEPOSIT_CLASS), 15.0]],
					array_map(fn(array $candidate) => [$candidate['source'], $candidate['counterpartLabel'], $candidate['amountIncludingVat']], $candidates),
					$label.' : la part livrée que les acomptes ont réglée reprise du 4191, aucune créance au 4181'
				);

			}

			// Supprimer les écritures de la ligne ne délie que les règlements qu'elle porte
			\payment\PaymentAccountingLib::cancelAccounting($this->eStructure, $hashCash);

			$this->assertEquals(
				[NULL, $hashesDeposit[0], $hashesDeposit[1]],
				[$this->getPaymentHash($ePaymentCash), $this->getPaymentHash($paymentsDeposit[0]), $this->getPaymentHash($paymentsDeposit[1])],
				$label.' : les écritures de la ligne supprimées, les acomptes restent liés aux leurs'
			);

		});

	}

	private function getPaymentHash(\payment\Payment $ePayment): ?string {

		return \payment\PaymentLib::getById($ePayment['id'])['accountingHash'];

	}

	/**
	 * Un acompte réglé par virement sur la vente, sa facture d'acompte, le règlement rapproché d'un mouvement du jour
	 * puis importé : c'est l'import qui le porte au 4191 (`preaccounting\FecLib`, branche `$isDeposit`).
	 */
	private function createDepositImported(\selling\Sale $eSale, float $amount): \payment\Payment {

		$ePayment = $this->createPaymentOnSubscription($eSale, $amount, $this->getMethodTransfer());
		$eInvoice = $this->setInvoiceGenerated($this->createInvoiceDeposit($eSale, $ePayment));

		$this->reconcileInvoicePayment($eInvoice, $amount);

		$this->setAdminOnline();

		ImportLib::do($this->getStructureAccounting(), 'invoice', substr(\Clock::date(), 0, 7).'-01', $this->getRegister(), \invoicing\Invoicing::OUT);

		return $ePayment;

	}

	/**
	 * Un règlement encaissé sur la vente de souscription. La vente quitte son abonnement le temps du règlement, que
	 * `pass\PassLib::invoiceOnPayment()` facturerait en générant un PDF qu'un test ne rend pas.
	 */
	private function createPaymentOnSubscription(\selling\Sale $eSale, float $amount, \payment\Method $eMethod): \payment\Payment {

		// Sans build() : la vente quitte son abonnement le temps du règlement, que `SaleLib::update()` lit pour facturer
		\selling\Sale::model()->update($eSale, ['pass' => new \pass\Pass()]);

		$ePayment = $this->createPayment(\selling\SaleLib::getById($eSale['id']), $amount, $eMethod);

		// Sans build() : la vente retrouve son abonnement, que la clôture lit
		\selling\Sale::model()->update($eSale, ['pass' => $eSale['pass']]);

		return $ePayment;

	}

	/** Les candidates de créances et dettes d'une souscription, sa créance au 4181 puis ses acomptes repris. */
	private function getPassCandidates(\selling\Sale $eSale): array {

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$cAccount = \account\AccountLib::deferred($this->getStructureAccounting(), $this->getFinancialYear());

		return array_values(array_filter(
			\financialYear\ClosingAccrualLib::getCandidates($this->getStructureAccounting(), $this->getFinancialYear(), $cAccount),
			fn(array $candidate) => $candidate['id'] === $eSale['id'] and in_array($candidate['source'], [\financialYear\ClosingAccrualLib::SOURCE_PASS, \financialYear\ClosingAccrualLib::SOURCE_PASS_DEPOSIT], TRUE)
		));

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
