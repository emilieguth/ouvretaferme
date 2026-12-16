<?php
namespace account;

/**
 * Les activités annexes déclarées aux leçons des tutoriels (`StructureObserverLib::getFeatures()`) : en
 * bêta pour une structure de leur liste, pas encore pour les autres, lancées pour toutes. Aucune base ne
 * les lance encore, le lancement se lit donc en passant le drapeau.
 *
 * Lancement : dev/test package=account file=Feature
 */
class FeatureTest extends \Test {

	const KEY = 'account-ancillary';

	public function testDeclaration(): void {

		$this->assertTrue(in_array(self::KEY, \structure\FeatureLib::getKeys(), TRUE), 'la clé est déclarée');
		$this->assertEquals(AccountSetting::IS_ANCILLARY_ACTIVE, StructureObserverLib::getFeatures()[self::KEY]['launched'], 'le lancement suit le drapeau du package');

		if(AccountSetting::ANCILLARY_STRUCTURE_BETA === []) {
			$this->assertFail('la liste de la bêta est vide : le test n\'a plus de structure à y lire');
			return;
		}

		$eStructureBeta = new \structure\Structure(['id' => AccountSetting::ANCILLARY_STRUCTURE_BETA[0]]);
		$eStructureOther = new \structure\Structure(['id' => max(AccountSetting::ANCILLARY_STRUCTURE_BETA) + 1]);

		$declaration = StructureObserverLib::getFeatures(FALSE)[self::KEY];

		$this->assertEquals(\structure\FeatureLib::BETA, \structure\FeatureLib::getStatusByDeclaration($declaration, new \Collection([$eStructureBeta])), 'une structure de la bêta');
		$this->assertEquals(\structure\FeatureLib::NOT_YET, \structure\FeatureLib::getStatusByDeclaration($declaration, new \Collection([$eStructureOther])), 'une structure hors de la bêta');
		$this->assertEquals(\structure\FeatureLib::LAUNCHED, \structure\FeatureLib::getStatusByDeclaration(StructureObserverLib::getFeatures(TRUE)[self::KEY], new \Collection([$eStructureOther])), 'lancées, pour toutes');

	}

}
?>
