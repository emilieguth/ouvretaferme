<?php
namespace structure;

/**
 * Les informations légales qui manquent à une structure (`Structure::getLegalMissing()`), la règle que
 * `isLegalInfo()` lit pour refuser de livrer une vente.
 *
 * Ce qui s'y prouve :
 * 1. le nom, la ville et le SIRET manquent chacun seul ;
 * 2. hors de France, le SIRET ne manque jamais, et il n'est pas lu ;
 * 3. plusieurs champs manquent ensemble, dans l'ordre nom, ville, SIRET ;
 * 4. une structure sans existence juridique n'a rien à donner.
 *
 * Décor : aucun. Les structures sont des éléments en mémoire, que la règle lit sans aller en base.
 *
 * Lancement : dev/test package=structure file=LegalMissing
 */
class LegalMissingTest extends \Test {

	public function testEachFieldMissesAlone(): void {

		foreach(['legalName', 'legalCity', 'siret'] as $property) {

			$eStructure = $this->getStructure(\user\UserSetting::FR, [$property => NULL]);

			$this->assertEquals([$property], $eStructure->getLegalMissing(), 'une structure française sans '.$property.' n\'a pas que lui à donner');
			$this->assertFalse($eStructure->isLegalInfo(), 'une structure française sans '.$property.' a ses informations légales');

		}

		$this->assertEquals([], $this->getStructure(\user\UserSetting::FR)->getLegalMissing(), 'une structure française complète a quelque chose à donner');
		$this->assertTrue($this->getStructure(\user\UserSetting::FR)->isLegalInfo(), 'une structure française complète n\'a pas ses informations légales');

	}

	/**
	 * La structure belge est construite sans clé `siret` : la règle ne la lit qu'en France, et la lirait
	 * ici en levant sur la clé absente.
	 */
	public function testOutsideFranceNoSiret(): void {

		$eStructure = $this->getStructure(\user\UserSetting::BE);
		$eStructure->offsetUnset('siret');

		$this->assertEquals([], $eStructure->getLegalMissing(), 'une structure belge sans SIRET a un SIRET à donner');
		$this->assertTrue($eStructure->isLegalInfo(), 'une structure belge sans SIRET n\'a pas ses informations légales');

		$eStructure['legalName'] = NULL;

		$this->assertEquals(['legalName'], $eStructure->getLegalMissing(), 'une structure belge sans nom n\'a pas que lui à donner');

	}

	public function testSeveralFieldsMissTogether(): void {

		$eStructure = $this->getStructure(\user\UserSetting::FR, ['legalName' => NULL, 'legalCity' => NULL, 'siret' => NULL]);

		$this->assertEquals(['legalName', 'legalCity', 'siret'], $eStructure->getLegalMissing(), 'une structure française sans rien n\'a pas les trois à donner, dans l\'ordre nom, ville, SIRET');

		$eStructure = $this->getStructure(\user\UserSetting::FR, ['legalCity' => NULL, 'siret' => NULL]);

		$this->assertEquals(['legalCity', 'siret'], $eStructure->getLegalMissing(), 'une structure française sans ville ni SIRET n\'a pas les deux à donner');

		$eStructure = $this->getStructure(\user\UserSetting::BE, ['legalName' => NULL, 'legalCity' => NULL, 'siret' => NULL]);

		$this->assertEquals(['legalName', 'legalCity'], $eStructure->getLegalMissing(), 'une structure belge sans rien n\'a pas le nom et la ville seuls à donner');

	}

	public function testNotLegalHasNothingToGive(): void {

		$eStructure = $this->getStructure(\user\UserSetting::FR, ['isLegal' => FALSE, 'legalName' => NULL, 'legalCity' => NULL, 'siret' => NULL]);

		$this->assertEquals([], $eStructure->getLegalMissing(), 'une structure sans existence juridique a des informations légales à donner');
		$this->assertTrue($eStructure->isLegalInfo(), 'une structure sans existence juridique est tenue de donner ses informations légales');

	}

	/** Une structure juridique complète du pays `$country`, que `$values` écorne. */
	private function getStructure(int $country, array $values = []): Structure {

		return new Structure($values + [
			'isLegal' => TRUE,
			'legalCountry' => new \user\Country(['id' => $country]),
			'legalName' => 'zzTest raison sociale',
			'legalCity' => 'Auch',
			'siret' => '00000000000000',
		]);

	}

}
?>
