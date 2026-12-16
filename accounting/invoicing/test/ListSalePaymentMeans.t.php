<?php
namespace invoicing;

/**
 * La liste des factures de vente nomme aussi le moyen de paiement sous l'état (`InvoicingLib::fillPaymentMeans()`) :
 * les règlements de la facture électronique, sinon ceux de sa facture de vente, sinon le moyen que dit le fichier
 * (BT-81). La facture de vente passe avant le BT-81, qu'Ouvretaferme écrit d'après ses règlements à l'émission et
 * omet pour un virement ou des modes mêlés. Un règlement échoué n'y entre pas.
 *
 * Les règlements de la facture de vente sont posés dans la transaction du test, sur un identifiant de facture
 * qu'aucune facture de la structure ne porte.
 *
 * Lancement : dev/test package=invoicing file=ListSalePaymentMeans
 */
class ListSalePaymentMeansTest extends \account\AccountingTest {

	const INVOICE_ID = 999999871;

	private function getMethod(string $fqn): \payment\Method {
		return \payment\MethodLib::getByFqn($this->eStructure, $fqn);
	}

	private function hasMethods(array $fqns): bool {

		foreach($fqns as $fqn) {
			if($this->assertDecorPresent($this->getMethod($fqn)->notEmpty(), 'la structure '.static::STRUCTURE.' porte le mode '.$fqn) === FALSE) {
				return FALSE;
			}
		}

		return TRUE;

	}

	/** Un règlement de la facture de vente, sans PaymentLib, qui demanderait la facture entière. */
	private function addInvoicePayment(string $fqn, string $status = \payment\Payment::PAID): void {

		$eMethod = $this->getMethod($fqn);

		$ePayment = new \payment\Payment([
			'source' => \payment\Payment::INVOICE,
			'invoice' => new \selling\Invoice(['id' => self::INVOICE_ID]),
			'structure' => $this->eStructure,
			'amountIncludingVat' => 60.0,
			'method' => $eMethod,
			'methodName' => $eMethod['name'],
			'status' => $status,
			'updatable' => TRUE,
		]);

		\payment\Payment::model()->insert($ePayment);

	}

	private function getNames(?string $code, bool $withInvoice, \Collection $cPayment = new \Collection()): array {

		$eInvoicing = new Invoicing([
			'direction' => Invoicing::OUT,
			'raw' => ($code === NULL) ? [] : ['payment_instructions' => ['payment_means_type_code' => $code]],
			'cPayment' => $cPayment,
			'invoice' => $withInvoice ? new \selling\Invoice(['id' => self::INVOICE_ID]) : new \selling\Invoice(),
		]);

		InvoicingLib::fillPaymentMeans(new \Collection([$eInvoicing]));

		return $eInvoicing['cMethodKnown']->makeArray(fn(\payment\Method $eMethod) => $eMethod['fqn']);

	}

	public function testFileMeansIsNamed(): void {

		if($this->hasMethods([\payment\MethodLib::CHECK]) === FALSE) {
			return;
		}

		$this->assertEquals([\payment\MethodLib::CHECK], $this->getNames('20', FALSE), 'vente sans facture de vente : le BT-81');
		$this->assertEquals([], $this->getNames(NULL, FALSE), 'vente sans BT-81 ni règlement : aucun moyen');

	}

	public function testSaleInvoicePrevailsOverFile(): void {

		if($this->hasMethods([\payment\MethodLib::CASH, \payment\MethodLib::TRANSFER, \payment\MethodLib::CARD]) === FALSE) {
			return;
		}

		$this->addInvoicePayment(\payment\MethodLib::CARD, \payment\Payment::FAILED);
		$this->addInvoicePayment(\payment\MethodLib::TRANSFER);
		$this->addInvoicePayment(\payment\MethodLib::CASH);

		$this->assertEquals([\payment\MethodLib::TRANSFER, \payment\MethodLib::CASH], $this->getNames('20', TRUE), 'les règlements de la facture de vente, sans le règlement échoué, avant le BT-81');

	}

	public function testOwnPaymentPrevails(): void {

		if($this->hasMethods([\payment\MethodLib::CASH, \payment\MethodLib::CHECK]) === FALSE) {
			return;
		}

		$this->addInvoicePayment(\payment\MethodLib::CASH);

		$cPayment = new \Collection([new \payment\Payment(['id' => 1, 'method' => $this->getMethod(\payment\MethodLib::CHECK)])]);

		$this->assertEquals([\payment\MethodLib::CHECK], $this->getNames(NULL, TRUE, $cPayment), 'le règlement de la facture électronique prime');

	}

}
?>
