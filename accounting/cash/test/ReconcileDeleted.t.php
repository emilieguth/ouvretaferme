<?php
namespace cash;

/**
 * Une ligne de caisse supprimée ne se rapproche pas d'une opération bancaire : elle reste en base, et le
 * rapprochement laisserait l'opération liée à une ligne qu'aucun cahier ne montre, la ligne restée en
 * place n'ayant plus d'opération à recevoir.
 *
 * Lancement : dev/test package=cash file=ReconcileDeleted
 */
class ReconcileDeletedTest extends RegisterFixtureTest {

	protected function getMethod(): \payment\Method {
		return $this->once('method', fn() => $this->createMethod());
	}

	public function testADeletedLineIsNotProposed(): void {

		$eRegister = $this->createRegisterOpen(100.0);

		$eCashDeleted = $this->createDeposit($eRegister, 30.0);
		CashLib::delete($eCashDeleted);

		$eCashKept = $this->createDeposit($eRegister, 30.0);

		$eCashflow = \bank\CashflowLib::getById($this->createCashflow(\bank\Cashflow::CREDIT, 30.0, 'Versement d\'espèces')['id']);

		$this->assertEquals(
			[$eCashKept['id']],
			SuggestionLib::getCashForCashflow($eCashflow)->getIds(),
			'seule la ligne restée au cahier est proposée'
		);

	}

	public function testADeletedLineIsRefused(): void {

		$eRegister = $this->createRegisterOpen(100.0);

		$eCash = $this->createDeposit($eRegister, 30.0);
		CashLib::delete($eCash);

		$eCash = CashLib::getById($eCash['id']);

		$this->assertEquals(Cash::DELETED, $eCash['status'], 'le décor porte une ligne supprimée');
		$this->assertFalse($eCash->acceptReconcile(), 'une ligne supprimée ne se rapproche pas');

	}

	/** Un versement à la banque saisi à la main, encore au brouillard. */
	private function createDeposit(Register $eRegister, float $amount): Cash {

		$eCash = new Cash([
			'register' => $eRegister,
			'date' => CashUi::getFirstDate(),
			'type' => Cash::DEBIT,
			'source' => Cash::BANK_MANUAL,
			'description' => 'Versement du décor',
			'amountIncludingVat' => $amount,
			'amountExcludingVat' => NULL,
			'hasVat' => FALSE,
			'vat' => NULL,
			'vatRate' => NULL,
		]);

		CashLib::create($eCash); // Sans build() : le décor veut une ligne précise, que le formulaire n'a pas à juger ici.

		return CashLib::getById($eCash['id']);

	}

}
?>
