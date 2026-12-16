<?php
namespace structure;

/**
 * Une structure redevable de la TVA sans numéro enverrait son SIREN à la place (BT-32), que la plateforme agréée
 * refuse : l'envoi demande d'abord le numéro.
 */
class VatNumberMissingTest extends \Test {

	/** Le numéro est exigé dès que la structure se déclare redevable, pour que ses factures le portent. */
	public function testLiableRequiresNumber(): void {

		$this->assertTrue($this->isRequired(['hasVat' => '1', 'vatNumber' => '']), 'redevable sans numéro');
		$this->assertFalse($this->isRequired(['hasVat' => '1', 'vatNumber' => 'FR12345678901']), 'redevable avec son numéro');
		$this->assertFalse($this->isRequired(['hasVat' => '0', 'vatNumber' => '']), 'non redevable sans numéro');

	}

	private function isRequired(array $input): bool {

		$eConfiguration = new Configuration([
			'structure' => new Structure([
				'legalCountry' => new \user\Country(['id' => \user\UserSetting::COUNTRY_FRANCE[0]])
			])
		]);

		$fw = new \FailWatch();

		// Le formulaire qui ne pose que la redevabilité construit aussi le numéro (`ConfigurationLib::getPropertiesHasVat()`)
		$eConfiguration->build(['hasVat', 'vatNumber'], $input);

		return $fw->has('Configuration::vatNumber.required');

	}

	public function testOnlyALiableStructureWithoutNumberMisses(): void {

		$this->assertTrue(new Configuration(['hasVat' => TRUE, 'vatNumber' => NULL])->isVatNumberMissing());
		$this->assertFalse(new Configuration(['hasVat' => TRUE, 'vatNumber' => 'FR12345678901'])->isVatNumberMissing());
		$this->assertFalse(new Configuration(['hasVat' => FALSE, 'vatNumber' => NULL])->isVatNumberMissing());

	}

}
?>
