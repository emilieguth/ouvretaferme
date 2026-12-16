<?php
namespace preaccounting;

/**
 * Un mouvement bancaire entièrement rapproché ne se propose plus pour un autre document.
 *
 * Le cas d'origine, en production le 02/11/2026 : un prélèvement de 9,06 € du 06/10, rapproché en
 * entier d'une facture du fournisseur, était suggéré contre la facture suivante du même fournisseur,
 * 2,41 € au 01/11. `calculateForElement()` parcourait tous les mouvements sans écritures, rapprochés
 * ou non, et `weightCashflow()` comparait le document au reste du mouvement, nul : l'écart tenait
 * dans la tolérance (`SuggestionLib::AMOUNT_DIFFERENCE_MAX`), un reste nul n'a pas de signe à
 * opposer, et le nom du fournisseur avec la date suffisaient à l'indice 2.
 *
 * Le témoin est le même prélèvement rapproché en partie, dont il reste exactement le montant de la
 * facture : il doit rester suggéré, sans quoi l'absence du premier cas ne prouverait rien.
 *
 * Lancement : dev/test package=preaccounting file=SuggestionReconciledCashflow
 */
class SuggestionReconciledCashflowTest extends \bank\BankFixtureTest {

	const CASHFLOW_AMOUNT = -9.06;
	const INVOICING_AMOUNT = 2.41;

	public function init(): void {

		parent::init();

		// Les suggestions lisent la structure connectée, dont la base de test ne charge que id et version
		$this->eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(static::STRUCTURE)
			->get();

		\structure\Structure::setConnected($this->eStructure);

	}

	protected function getThirdParty(): \thirdParty\ThirdParty {

		return $this->once('thirdPartyReconciledCashflow', function() {

			$eThirdParty = new \thirdParty\ThirdParty([
				'name' => 'Hebergeur mensuel '.uniqid(),
			]);

			\thirdParty\ThirdPartyLib::create($eThirdParty);

			return \thirdParty\ThirdPartyLib::getById($eThirdParty['id']);

		});

	}

	/** Le prélèvement, rapproché de `$reconciled` par une première facture du fournisseur. */
	private function createDebitReconciled(float $reconciled): \bank\Cashflow {

		$eCashflow = $this->createInvoicingReconciled($reconciled, $reconciled, self::CASHFLOW_AMOUNT)['cashflow'];

		// Le libellé d'un relevé porte le nom du fournisseur, que le décor commun n'y met pas. Écrit
		// sans build() : le libellé vient de l'import bancaire, aucun formulaire ne le saisit.
		\bank\Cashflow::model()->update($eCashflow, ['memo' => 'PRLV SEPA '.$this->getThirdParty()['name']]);

		\bank\ReconciliationLib::recalculateCashflowReconciliationStatus($eCashflow);

		return \bank\CashflowLib::getById($eCashflow['id']);

	}

	private function createInvoicing(): \invoicing\Invoicing {

		$partnerId = 990000000 + mt_rand(0, 9999999);

		$eInvoicing = new \invoicing\Invoicing([
			'partnerId' => $partnerId,
			'partner' => $this->getPartner(),
			'direction' => \invoicing\Invoicing::IN,
			'profile' => \invoicing\Invoicing::FINAL,
			'number' => 'AI-'.$partnerId,
			'type' => 380,
			'date' => \Clock::date(),
			'status' => \invoicing\Invoicing::SYNCHRONIZED,
			'seller' => $this->getThirdParty(),
			'buyer' => new \thirdParty\ThirdParty(),
			'invoice' => new \selling\Invoice(),
			'priceExcludingVat' => self::INVOICING_AMOUNT,
			'priceIncludingVat' => self::INVOICING_AMOUNT,
			'netPriceIncludingVat' => self::INVOICING_AMOUNT,
			'paymentAmount' => NULL,
			'paymentStatus' => NULL,
			'hasVat' => FALSE,
			'vat' => 0.0,
			'pdpStatus' => \invoicing\InvoicingSetting::STATUS_APPROVED,
			'createdAt' => date('Y-m-d H:i:s'),
		]);

		\invoicing\InvoicingLib::create($eInvoicing);

		return $eInvoicing;

	}

	private function isSuggested(\bank\Cashflow $eCashflow): bool {

		$eInvoicing = $this->createInvoicing();

		SuggestionLib::calculateForElement($this->eStructure, \invoicing\InvoicingLib::getById($eInvoicing['id']));

		return Suggestion::model()
			->whereCashflow($eCashflow)
			->whereInvoicing($eInvoicing)
			->exists();

	}

	public function testAFullyReconciledCashflowIsNotSuggested(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eCashflow = $this->createDebitReconciled(abs(self::CASHFLOW_AMOUNT));

		$this->assertEquals(0.0, $eCashflow->getReconciliationMissing(), 'le prélèvement est rapproché en entier');
		$this->assertFalse($this->isSuggested($eCashflow), 'il n\'est pas suggéré pour la facture suivante du fournisseur');

	}

	public function testAPartiallyReconciledCashflowIsStillSuggested(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eCashflow = $this->createDebitReconciled(round(abs(self::CASHFLOW_AMOUNT) - self::INVOICING_AMOUNT, 2));

		$this->assertEquals(-1 * self::INVOICING_AMOUNT, $eCashflow->getReconciliationMissing(), 'il reste au prélèvement le montant de la facture');
		$this->assertTrue($this->isSuggested($eCashflow), 'il est suggéré pour la facture qui solde son reste');

	}

}
?>
