<?php
namespace bank;

/**
 * Le règlement qu'un écran de précomptabilité désigne (`?payment=`) ne se lit que dans la structure ouverte.
 *
 * `ReconciliationLib::getPendingPayment()` le bornait par `canRead()` seul, qui tient au compte : un compte qui vend
 * dans A et dans B, B ouverte, voyait le règlement de A dans le panneau qui le répartit sur des opérations, dans celui
 * qui rapproche une opération de B, et dans la liste des opérations de B, avec son client, ses ventes et ses factures.
 * Relevé le 08/12/2026 par le banc d'attaque du paquet, rejoué sous un compte membre des deux structures.
 *
 * Le compte qui ouvre F2 garde le droit de lire le règlement de F1 : c'est ce que le cas vérifie d'abord, la borne
 * attendue étant la structure ouverte, pas le droit.
 *
 * Rougit quand le `whereStructure()` de `getPendingPayment()` est retiré.
 *
 * Lancement : dev/test package=bank file=ReconciliationPendingForeign
 */
class ReconciliationPendingForeignTest extends ReconciliationFixtureTest {

	public function testPaymentOfAnotherStructure(): void {

		$this->setAdminOnline();

		$ePayment = $this->getPaymentForReconciliation($this->createSale(50.0, \Clock::date()));

		$this->assertEquals($ePayment['id'], ReconciliationLib::getPendingPayment($ePayment['id'])['id'], 'F1 ouverte, le règlement de F1 se propose');

		$eStructureOther = \structure\StructureLib::getById(\structure\FixtureLib::F2);

		if($this->assertDecorPresent($eStructureOther->notEmpty(), 'la structure F2 du décor') === FALSE) {
			return;
		}

		$eStructureConnected = \structure\Structure::getConnected();

		try {

			\structure\Structure::setConnected($eStructureOther);

			$this->assertTrue(\payment\PaymentLib::getById($ePayment['id'])->canRead(), 'le compte a le droit de lire le règlement de F1');
			$this->assertTrue(ReconciliationLib::getPendingPayment($ePayment['id'])->empty(), 'F2 ouverte, le règlement de F1 ne se propose pas');

		} finally {
			\structure\Structure::setConnected($eStructureConnected);
		}

	}

}
