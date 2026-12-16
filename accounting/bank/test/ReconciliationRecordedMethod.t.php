<?php
namespace bank;

/**
 * Une facture émise réglée par un règlement enregistré se rapproche avec le mode de ce règlement, même quand la
 * structure ne le propose plus.
 *
 * Le panneau poste le mode du règlement coché. L'étape `known` ne le reconnaît que parmi les modes actifs
 * (`MethodLib::getByStructure()`) ; désactivé, elle se rabat sur le règlement, et à défaut sur le mode que l'opération
 * bancaire a appris. La lecture du règlement lisait une variable absente de la fermeture et une propriété que
 * `\payment\Payment` n'a pas : le mode appris remplaçait celui du règlement.
 *
 * Lancement : dev/test package=bank file=ReconciliationRecordedMethod
 */
class ReconciliationRecordedMethodTest extends ReconciliationFixtureTest {

	/** La carte, désactivée : la structure ne la propose plus à ses clients. */
	private function getMethodCardInactive(): \payment\Method {

		return $this->once('methodCard', function() {

			$eMethod = self::createMethodByFqn($this->eStructure, \payment\MethodLib::CARD, 'Carte bancaire');
			$eMethod['status'] = \payment\Method::INACTIVE;

			\payment\MethodLib::update($eMethod, ['status']);

			return $eMethod;

		});

	}

	public function testIssuedInvoicingKeepsItsPaymentMethod(): void {

		if($this->requirePartner() === FALSE) {
			return;
		}

		$eInvoicing = $this->createInvoicing(\invoicing\Invoicing::OUT, 380, self::AMOUNT);

		$ePayment = $this->createPayment($eInvoicing);

		// Sans build() : le formulaire des règlements ne propose plus un mode désactivé, et c'est un règlement saisi
		// avant la désactivation que le cas rapproche
		\payment\Payment::model()->update($ePayment, ['method' => $this->getMethodCardInactive(), 'methodName' => $this->getMethodCardInactive()['name']]);

		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, self::AMOUNT, 'Opération du règlement enregistré');

		// Sans build() : le mode que l'opération a appris de son libellé
		Cashflow::model()->update($eCashflow, ['suggestedMethod' => $this->getMethod()]);

		$fw = new \FailWatch();

		// Comme le panneau au premier document coché : le règlement posé, son mode posté
		$eReconciliation = new Reconciliation(['source' => Reconciliation::INVOICING, 'payment' => \payment\PaymentLib::getById($ePayment['id'])]);
		$eReconciliation->build(ReconciliationLib::getPropertiesCreate(), [
			'source' => Reconciliation::INVOICING,
			'cashflow' => $eCashflow['id'],
			'payment' => $ePayment['id'],
			'paymentMethod' => $this->getMethodCardInactive()['id'],
			'amount' => self::AMOUNT,
		]);

		$this->assertTrue($fw->ok(), 'le règlement enregistré est refusé : '.$fw);
		$this->assertEquals($this->getMethodCardInactive()['id'], $eReconciliation['paymentMethod']['id'], 'le rapprochement prend le mode appris par l\'opération au lieu de celui du règlement');

	}

	/**
	 * Le panneau pose le règlement coché sur le rapprochement avant `build()`, sur le seul droit de l'utilisateur
	 * (`reconciliation.p.php`) : c'est `reconcilable` qui le relit dans la structure ouverte. Refusé, son mode n'est pas
	 * repris, et `known` le dit sur une opération qui n'a rien appris.
	 */
	public function testRefusedPaymentLendsNoMethod(): void {

		if($this->requirePartner() === FALSE) {
			return;
		}

		$eInvoicing = $this->createInvoicing(\invoicing\Invoicing::OUT, 380, self::AMOUNT);

		$ePayment = $this->createPayment($eInvoicing);

		// Sans build() : le formulaire des règlements ne propose plus un mode désactivé
		\payment\Payment::model()->update($ePayment, ['method' => $this->getMethodCardInactive(), 'methodName' => $this->getMethodCardInactive()['name']]);

		// Moitié du règlement : `reconcilable` le refuse pour son montant (`Cashflow::getReconciliationPaymentMax()`)
		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, round(self::AMOUNT / 2, 2), 'Opération du règlement refusé');

		$fw = new \FailWatch();

		$eReconciliation = new Reconciliation(['source' => Reconciliation::INVOICING, 'payment' => \payment\PaymentLib::getById($ePayment['id'])]);
		$eReconciliation->build(ReconciliationLib::getPropertiesCreate(), [
			'source' => Reconciliation::INVOICING,
			'cashflow' => $eCashflow['id'],
			'payment' => $ePayment['id'],
			'paymentMethod' => $this->getMethodCardInactive()['id'],
			'amount' => round(self::AMOUNT / 2, 2),
		]);

		$fails = array_column($fw->get(), 1);

		$this->assertTrue(in_array('Reconciliation::payment.reconcilable', $fails, TRUE), 'le règlement trop gros est refusé : '.$fw);
		$this->assertTrue(in_array('Reconciliation::paymentMethod.known', $fails, TRUE), 'le mode du règlement refusé est repris par le rapprochement : '.$fw);

	}

}
?>
