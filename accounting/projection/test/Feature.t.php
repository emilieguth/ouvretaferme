<?php
namespace projection;

/**
 * Le prévisionnel déclaré aux leçons des tutoriels (`StructureObserverLib::getFeatures()`) : en bêta pour
 * une structure de sa liste, pas encore pour les autres, lancé pour toutes. Le dev le lance toujours, la
 * bêta se lit donc en passant le drapeau. La copie publique du dépôt reçoit la liste de la bêta vide
 * (`#[\ClosedSource]`) : aucune structure n'y est en bêta, et le cas le vérifie sur une structure quelconque.
 *
 * Lancement : dev/test package=projection file=Feature
 */
class FeatureTest extends \Test {

	const KEY = 'projection-projection';

	public function testDeclaration(): void {

		$this->assertTrue(in_array(self::KEY, \structure\FeatureLib::getKeys(), TRUE), 'la clé est déclarée');
		$this->assertEquals(ProjectionSetting::IS_ACTIVE, StructureObserverLib::getFeatures()[self::KEY]['launched'], 'le lancement suit le drapeau du package');

		$eStructureOther = new \structure\Structure(['id' => max([0, ...ProjectionSetting::PROJECTION_STRUCTURE_BETA]) + 1]);

		$declaration = StructureObserverLib::getFeatures(FALSE)[self::KEY];

		if(ProjectionSetting::PROJECTION_STRUCTURE_BETA !== []) {
			$eStructureBeta = new \structure\Structure(['id' => ProjectionSetting::PROJECTION_STRUCTURE_BETA[0]]);
			$this->assertEquals(\structure\FeatureLib::BETA, \structure\FeatureLib::getStatusByDeclaration($declaration, new \Collection([$eStructureBeta])), 'une structure de la bêta');
		}

		$this->assertEquals(\structure\FeatureLib::NOT_YET, \structure\FeatureLib::getStatusByDeclaration($declaration, new \Collection([$eStructureOther])), 'une structure hors de la bêta');
		$this->assertEquals(\structure\FeatureLib::LAUNCHED, \structure\FeatureLib::getStatusByDeclaration(StructureObserverLib::getFeatures(TRUE)[self::KEY], new \Collection([$eStructureOther])), 'lancé, pour toutes');

	}

}
?>
