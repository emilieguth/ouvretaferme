<?php
namespace account;

/**
 * La référence de l'obligation de TVA que porte chaque envoi aux impôts : TVA suivi d'un numéro de 1 à 999 (R-44).
 *
 * Lancement : dev/test package=account file=ConfigurationVatRof
 */
class ConfigurationVatRofTest extends \Test {

	public function testAReferenceIsAccepted(): void {

		foreach(['TVA1', 'TVA2', 'TVA10', 'TVA999'] as $vatRof) {
			$this->assertTrue($this->build($vatRof)->ok(), $vatRof.' est acceptée');
		}

	}

	public function testAMalformedReferenceIsRefused(): void {

		foreach(['TVA 2', 'tva2', 'TVA0', 'TVA02', 'TVA1000', 'TVA', '2'] as $vatRof) {
			$this->assertTrue($this->build($vatRof)->has('Configuration::vatRof.check'), $vatRof.' est refusée');
		}

	}

	private function build(string $vatRof): \FailWatch {

		$fw = new \FailWatch();

		new Configuration()->build(['vatRof'], ['vatRof' => $vatRof]);

		return $fw;

	}

}
?>
