<?php
namespace payment;

/**
 * cancelAccounting() délie de la comptabilité les règlements d'un hash de groupe d'écritures. Le règlement
 * vit dans la base commune, où un hash n'est unique que borné par sa structure : la coupure faite dans une
 * structure ne doit pas atteindre le règlement d'une autre qui porterait le même hash.
 *
 * Tout se joue dans la transaction de `TransactionTest`, sur deux structures du décor.
 *
 * Lancement : dev/test package=payment file=CancelAccountingStructureBound
 */
class CancelAccountingStructureBoundTest extends \dev\TransactionTest {

	protected function getTransactionModel(): \ModuleModel {
		return new PaymentModel();
	}

	public function testCancelStaysInItsStructure(): void {

		$hash = bin2hex(random_bytes(10));

		$ePayment = $this->createPayment(\structure\FixtureLib::F1, $hash);
		$ePaymentOther = $this->createPayment(\structure\FixtureLib::F2, $hash);

		PaymentAccountingLib::cancelAccounting($ePayment['structure'], $hash);

		$this->assertEquals(NULL, Payment::model()->whereId($ePayment)->getValue('accountingHash'), 'le règlement de la structure est délié');
		$this->assertEquals($hash, Payment::model()->whereId($ePaymentOther)->getValue('accountingHash'), 'celui de l\'autre structure garde son hash');

	}

	private function createPayment(int $structureId, string $hash): Payment {

		// Sans PaymentLib ni build() : le cas pose le même hash dans deux structures, ce que le produit ne
		// fait pas, pour éprouver la borne de structure de la coupure. Le règlement n'a ni vente ni facture,
		// cancelAccounting() ne lisant que sa structure et son hash.
		$eStructure = new \structure\Structure(['id' => $structureId]);

		$ePayment = new Payment([
			'source' => Payment::INVOICING,
			'structure' => $eStructure,
			'method' => MethodLib::getByFqn($eStructure, MethodLib::TRANSFER),
			'methodName' => 'Virement',
			'status' => Payment::PAID,
			'accountingHash' => $hash,
			'accountingDifference' => Payment::AUTOMATIC,
		]);

		Payment::model()->insert($ePayment);

		return $ePayment;

	}

}
?>
