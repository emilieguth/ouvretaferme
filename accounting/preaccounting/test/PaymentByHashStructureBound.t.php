<?php
namespace preaccounting;

/**
 * getByHash() rend le règlement que porte un groupe d'écritures. Le règlement vit dans la base commune, où un hash
 * n'est unique que borné par sa structure : l'écran d'une structure ne doit pas recevoir le règlement d'une autre
 * qui porterait le même hash.
 *
 * Tout se joue dans la transaction de `TransactionTest`, sur deux structures du décor.
 *
 * Lancement : dev/test package=preaccounting file=PaymentByHashStructureBound
 */
class PaymentByHashStructureBoundTest extends \dev\TransactionTest {

	protected function getTransactionModel(): \ModuleModel {
		return new \payment\PaymentModel();
	}

	public function testReadStaysInItsStructure(): void {

		$hash = bin2hex(random_bytes(10));

		$ePaymentOther = $this->createPayment(\structure\FixtureLib::F2, $hash);

		$eStructure = new \structure\Structure(['id' => \structure\FixtureLib::F1]);

		$this->assertTrue(PaymentLib::getByHash($eStructure, $hash)->empty(), 'le règlement de l\'autre structure n\'est pas rendu');

		$ePayment = $this->createPayment(\structure\FixtureLib::F1, $hash);

		$this->assertEquals($ePayment['id'], PaymentLib::getByHash($eStructure, $hash)['id'], 'celui de la structure est rendu');
		$this->assertEquals($ePaymentOther['id'], PaymentLib::getByHash($ePaymentOther['structure'], $hash)['id'], 'chacune retrouve le sien');

	}

	private function createPayment(int $structureId, string $hash): \payment\Payment {

		// Sans PaymentLib ni build() : le cas pose le même hash dans deux structures, ce que le produit ne
		// fait pas, pour éprouver la borne de structure de la lecture. Le règlement n'a ni vente ni facture,
		// getByHash() ne filtrant que sur sa structure et son hash.
		$eStructure = new \structure\Structure(['id' => $structureId]);

		$ePayment = new \payment\Payment([
			'source' => \payment\Payment::INVOICING,
			'structure' => $eStructure,
			'method' => \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::TRANSFER),
			'methodName' => 'Virement',
			'status' => \payment\Payment::PAID,
			'accountingHash' => $hash,
			'accountingDifference' => \payment\Payment::AUTOMATIC,
		]);

		\payment\Payment::model()->insert($ePayment);

		return $ePayment;

	}

}
?>
