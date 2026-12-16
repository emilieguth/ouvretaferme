<?php
namespace preaccounting;

/**
 * Un versement du cahier saisi sur le compte de virements internes (58) s'écrit 58 / 53 en comptabilité
 * d'engagement, et reste au 512 au livre des recettes.
 *
 * Cas réel d'une structure : ses versements SumUp sont partis de juillet à septembre 2026 sur un compte
 * SumUp Business que la comptabilité ne tient pas, puis ce compte a été viré vers sa banque en une fois. Le
 * versement passe 58 / 53, le virement reçu 512 / 58, et le 58 se solde.
 *
 * Au livre des recettes, `FecCashLib::generateBankLines()` écrit toute opération de banque au 512, quel que soit
 * le compte porté par la ligne : le livre ne tient pas de compte de virements internes. Le test le fixe, pour
 * qu'un changement de cette règle soit une décision et non un effet de bord.
 *
 * L'assujettissement à la TVA ne change rien à un mouvement entre trésoreries, qui ne porte pas de taxe : la
 * boucle le parcourt pour le prouver, pas parce qu'il est attendu qu'il change quelque chose.
 *
 * Ce test fixe les écritures, il ne prouve pas la validation : le décor crée la ligne par `CashLib::create()`,
 * qui ne passe pas par `build()`, et il reste donc vert quand le 58 est retiré de `CashSetting::BANK_CLASSES`.
 * Ce qui refuse ou accepte le 58 à la saisie est éprouvé par `cash/test/BankTransferAccount.t.php`.
 *
 * Lancement : dev/test package=preaccounting file=FecCashTransferAccount
 */
class FecCashTransferAccountTest extends FecFixtureTest {

	public function testTransferAccountAcrossRegimes(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$transfer = \account\AccountLabelLib::pad(\account\AccountSetting::FINANCIAL_INTERNAL_TRANSFER_CLASS);
		$bank = \account\AccountLabelLib::pad(\account\AccountSetting::BANK_ACCOUNT_CLASS);

		// Le rollback annule l'écriture en base, pas la configuration que la structure connectée garde en mémoire :
		// sans la remettre, les tests suivants du même processus liraient la dernière valeur du parcours
		$hasVatBefore = \structure\Structure::getConnected()->conf()['hasVat'];

		try {
			$this->eachRegime(function(string $accountingMode, bool $hasVat) use($transfer, $bank) {

				$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

				$this->setRegime($accountingMode);
				$this->setHasVat($hasVat);

				$eCash = $this->createCash(\cash\Cash::BANK_MANUAL, \cash\Cash::DEBIT, 83.01, [
					'accountNumber' => (string)\account\AccountSetting::FINANCIAL_INTERNAL_TRANSFER_CLASS,
				]);

				$fec = $this->generateCash($eCash);
				$aggregated = $this->aggregateFec($fec);

				$this->assertEquals(['debit' => 83.01, 'credit' => 83.01], $this->totals($fec), $label.' : l\'écriture est équilibrée au montant du versement');
				$this->assertEquals(0.0, $this->vatTotal($fec), $label.' : sans TVA');

				// Le cahier écrit son compte dans les deux tenues, le livre des recettes ne changeant que la banque
				$expectedRegister = \account\AccountLabelLib::pad($this->getRegister()['accountNumber']);
				$expectedBank = match($accountingMode) {
					\financialYear\FinancialYear::ACCOUNTING => $transfer,
					\financialYear\FinancialYear::CASH_RECEIPTS => $bank,
				};

				$this->assertEquals([$expectedBank => 83.01, $expectedRegister => -83.01], $aggregated, $label.' : le versement est débité au '.$expectedBank.' et crédité au '.$expectedRegister);

			});
		} finally {
			\structure\Structure::getConnected()->conf()['hasVat'] = $hasVatBefore;
		}

	}

	/** L'assujettissement de la structure, écrit en base et relu par la structure connectée, qui le mémoïse. */
	private function setHasVat(bool $hasVat): void {

		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

	}

}
?>
