<?php
namespace invoicing;

/**
 * Le moyen de paiement d'une facture reçue, que la colonne Règlement de la liste des achats nomme sous l'état
 * (InvoicingLib::fillPaymentMeans(), InvoicingUi::getListPaymentMeans()).
 *
 * La liste ne disait pas comment une facture se règle : une facture prélevée, qui n'attend rien de la structure,
 * se lisait comme une facture à virer. Le nom est celui du mode de règlement de la structure, celui que la fiche
 * donne à un règlement (MethodUi::getName()), et le règlement que porte la facture prime sur ce qu'annonce
 * l'émetteur (BT-81).
 *
 * Les factures sont montées en mémoire ; les modes de règlement sont ceux de la structure du décor, lus et jamais
 * écrits.
 *
 * Lancement : dev/test package=invoicing file=ListPaymentMeans
 */
class ListPaymentMeansTest extends \Test {

	const STRUCTURE = \structure\FixtureLib::F7;

	private \structure\Structure $eStructure;

	public function init(): void {

		$this->eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(self::STRUCTURE)
			->get();

		\structure\Structure::setConnected($this->eStructure);

	}

	private function build(?string $code, string $direction = Invoicing::IN, \Collection $cPayment = new \Collection()): Invoicing {

		$raw = ($code === NULL) ? ['payment_instructions' => []] : ['payment_instructions' => ['payment_means_type_code' => $code]];

		return new Invoicing([
			'direction' => $direction,
			'raw' => $raw,
			'cPayment' => $cPayment,
			'invoice' => new \selling\Invoice(),
		]);

	}

	private function fill(Invoicing $eInvoicing): \Collection {

		InvoicingLib::fillPaymentMeans(new \Collection([$eInvoicing]));

		return $eInvoicing['cMethodKnown'];

	}

	/** Le nom que la structure donne au mode, tel que la fiche l'écrit. */
	private function getName(string $fqn): ?string {

		$eMethod = \payment\Method::model()
			->select(['fqn', 'name'])
			->whereStructure($this->eStructure)
			->whereFqn($fqn)
			->get();

		return $eMethod->empty() ? NULL : \payment\MethodUi::getName($eMethod);

	}

	private function getNames(\Collection $cMethod): array {

		return $cMethod->makeArray(fn(\payment\Method $eMethod) => \payment\MethodUi::getName($eMethod));

	}

	public function testAnnouncedMeansIsNamed(): void {

		$expected = [
			'59' => \payment\MethodLib::DIRECT_DEBIT,
			'30' => \payment\MethodLib::TRANSFER,
			'20' => \payment\MethodLib::CHECK,
		];

		foreach($expected as $code => $fqn) {

			$name = $this->getName($fqn);

			if($this->assertDecorPresent($name !== NULL, 'la structure '.self::STRUCTURE.' porte le mode '.$fqn) === FALSE) {
				return;
			}

			$cMethod = $this->fill($this->build((string)$code));

			$this->assertEquals([$name], $this->getNames($cMethod), 'BT-81 '.$code.' : la liste nomme '.$name);

		}

	}

	public function testInvoiceWithoutCodeNamesNothing(): void {

		$this->assertEquals([], $this->getNames($this->fill($this->build(NULL))), 'sans BT-81, aucun moyen');
		$this->assertEquals([], $this->getNames($this->fill($this->build('1'))), 'BT-81 1, instrument non défini, aucun moyen');

	}

	/** Le rapprochement a remplacé le prélèvement annoncé par un virement : la liste dit le virement, comme la fiche. */
	public function testPaymentPrevailsOverAnnouncedMeans(): void {

		$eMethodTransfer = \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::TRANSFER);

		if($this->assertDecorPresent($eMethodTransfer->notEmpty(), 'la structure '.self::STRUCTURE.' porte le virement') === FALSE) {
			return;
		}

		$cPayment = new \Collection([new \payment\Payment(['id' => 1, 'method' => $eMethodTransfer])]);

		$cMethod = $this->fill($this->build('59', cPayment: $cPayment));

		$this->assertEquals([$this->getName(\payment\MethodLib::TRANSFER)], $this->getNames($cMethod), 'le règlement prime sur le BT-81');

	}

}
?>
