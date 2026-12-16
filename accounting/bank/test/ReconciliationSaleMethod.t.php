<?php
namespace bank;

/**
 * Une vente se rapproche d'une opération bancaire avec un mode dont l'argent arrive sur le relevé.
 *
 * La page Rapprocher et le panneau proposaient tous les modes de la structure : la cagnotte, la carte par SumUp
 * et les espèces, qui n'arrivent jamais sur un relevé tels quels, et les modes créés par la structure, qui ne
 * disent pas d'où vient l'argent (décidé le 2026-12-12). Restent le virement, le prélèvement, l'effet de commerce,
 * Wero, le chèque et la carte du terminal de la banque. Un règlement déjà enregistré garde son propre mode.
 *
 * Lancement : dev/test package=bank file=ReconciliationSaleMethod
 */
class ReconciliationSaleMethodTest extends BankFixtureTest {

	const AMOUNT = 13.0;

	const ACCEPTED = [
		\payment\MethodLib::TRANSFER, \payment\MethodLib::DIRECT_DEBIT, \payment\MethodLib::BILL_EXCHANGE,
		\payment\MethodLib::WERO, \payment\MethodLib::CHECK, \payment\MethodLib::CARD,
	];

	public function init(): void {

		parent::init();

		$this->eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(static::STRUCTURE)
			->get();

		\structure\Structure::setConnected($this->eStructure);

	}

	public function testOnlyBankStatementMethodsAreOffered(): void {

		$cMethodAll = \payment\MethodLib::getByStructure($this->eStructure, FALSE);
		$cMethod = ReconciliationLib::getMethodsForSale($this->eStructure);

		$this->assertTrue(\payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::CASH)->notEmpty(), 'témoin : la structure du décor a « Espèces »');
		$this->assertTrue(\payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::CHECK)->notEmpty(), 'témoin : et « Chèque »');

		foreach($cMethodAll as $eMethod) {
			$this->assertEquals(
				in_array($eMethod['fqn'], self::ACCEPTED, TRUE),
				$cMethod->offsetExists($eMethod['id']),
				'mode '.($eMethod['fqn'] ?? 'créé par la structure').' #'.$eMethod['id']
			);
		}

	}

	public function testBuildRefusesCashForANewPayment(): void {

		$eSale = $this->createSaleForExport(self::AMOUNT, \Clock::date(), withPayment: FALSE);
		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, self::AMOUNT, 'Virement du décor', \Clock::date());

		foreach([\payment\MethodLib::CASH => FALSE, \payment\MethodLib::CHECK => TRUE] as $fqn => $accepted) {

			$fw = new \FailWatch();

			$eReconciliation = new Reconciliation(['source' => Reconciliation::SALE]);
			$eReconciliation->build(ReconciliationLib::getPropertiesCreate(), [
				'source' => Reconciliation::SALE,
				'cashflow' => $eCashflow['id'],
				'sale' => $eSale['id'],
				'paymentMethod' => \payment\MethodLib::getByFqn($this->eStructure, $fqn)['id'],
				'amount' => self::AMOUNT,
			]);

			$this->assertEquals($accepted, $fw->has('Reconciliation::paymentMethod.known') === FALSE, $fqn.', lu : '.json_encode($fw->get()));

		}

	}

}
?>
