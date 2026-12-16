<?php
namespace structure;

/**
 * Un numéro de TVA français que la vérification admet doit aussi passer la plateforme agréée, qui refuse
 * la facture électronique dont le vendeur (BT-31) ne suit pas `^FR[0-9A-HJ-NP-Z]{2}[0-9]{9}$` : la clé
 * ne prend ni I ni O, que la saisie confond avec 1 et 0.
 *
 * Lancement : dev/test package=structure file=VatNumberFormat
 */
class VatNumberFormatTest extends \Test {

	private function isRefused(string $vatNumber): bool {

		$eStructure = new Structure([
			'legalCountry' => new \user\Country(['id' => \user\UserSetting::COUNTRY_FRANCE[0]])
		]);

		$fw = new \FailWatch();

		Structure::checkVatNumber('structure\Configuration', $eStructure, $vatNumber, TRUE);

		return $fw->has('Configuration::vatNumber.check');

	}

	public function testKeyWithoutIOrO(): void {

		$this->assertFalse($this->isRefused('FR12345678901'), 'clé en chiffres');
		$this->assertFalse($this->isRefused('FRAB345678901'), 'clé en lettres admises');
		$this->assertFalse($this->isRefused('fr 12 345 678 901'), 'espaces et minuscules');

		$this->assertTrue($this->isRefused('FROK345678901'), 'O dans la clé');
		$this->assertTrue($this->isRefused('FR1I345678901'), 'I dans la clé');
		$this->assertTrue($this->isRefused('FR1234567890'), 'un chiffre de moins');

	}

}
?>
