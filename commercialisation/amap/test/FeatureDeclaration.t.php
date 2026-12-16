<?php
namespace amap;

/**
 * L'AMAP déclarée aux leçons des tutoriels (`StructureObserverLib::getFeatures()`), sous les structures du
 * drapeau (`AmapSetting::getStructures()`) : lancée en dev, en bêta en production et en démo pour une
 * structure de `AmapSetting::BETA_STRUCTURES`, pas encore pour les autres, ni sur le bac à sable pour aucune. Le dev la lance, les autres environnements se lisent donc en les passant.
 * La copie publique vide la liste : le cas de la bêta y prouve qu'aucune structure n'y entre.
 *
 * Lancement : dev/test package=amap file=FeatureDeclaration
 */
class FeatureDeclarationTest extends \Test {

	const KEY = 'amap-amap';

	public function testDeclaration(): void {

		$this->assertTrue(in_array(self::KEY, \structure\FeatureLib::getKeys(), TRUE), 'la clé est déclarée');
		$this->assertEquals((AmapSetting::getStructures() === TRUE), StructureObserverLib::getFeatures()[self::KEY]['launched'], 'le lancement suit le drapeau');

		$eStructureOther = new \structure\Structure(['id' => \structure\FixtureLib::F2]);

		$this->assertFalse(in_array($eStructureOther['id'], AmapSetting::BETA_STRUCTURES, TRUE), 'témoin : la structure F2 du décor est hors de la bêta, sinon ce cas ne prouve rien');

		// La liste est fermée (`#[\ClosedSource]`) et la copie publique la vide : la bêta n'y ouvre alors aucune
		// structure, ce que le cas prouve à la place de la structure de la bêta, sur une autre structure du décor.
		$betaEmpty = (AmapSetting::BETA_STRUCTURES === []);
		$eStructureBeta = new \structure\Structure(['id' => $betaEmpty ? \structure\FixtureLib::F1 : AmapSetting::BETA_STRUCTURES[0]]);
		$statusBeta = $betaEmpty ? \structure\FeatureLib::NOT_YET : \structure\FeatureLib::BETA;
		$caseBeta = $betaEmpty ? 'une structure, la liste de la bêta étant vide' : 'une structure de la bêta';

		foreach([ENV_PROD, ENV_DEMO, ENV_YESTERDAY] as $environment) {

			$declaration = StructureObserverLib::getFeatures($environment)[self::KEY];

			$this->assertEquals($statusBeta, \structure\FeatureLib::getStatusByDeclaration($declaration, new \Collection([$eStructureBeta])), $environment.', '.$caseBeta);
			$this->assertEquals(\structure\FeatureLib::NOT_YET, \structure\FeatureLib::getStatusByDeclaration($declaration, new \Collection([$eStructureOther])), $environment.', une structure hors de la bêta');

		}

		// Les identifiants du bac à sable ne sont pas ceux de la production : la structure de la bêta n'y ouvre rien.
		$declarationSandbox = StructureObserverLib::getFeatures(ENV_SANDBOX)[self::KEY];

		$this->assertEquals(\structure\FeatureLib::NOT_YET, \structure\FeatureLib::getStatusByDeclaration($declarationSandbox, new \Collection([$this->getStructure(\structure\Structure::TEST)])), 'le bac à sable, une structure de test');
		$this->assertEquals(\structure\FeatureLib::NOT_YET, \structure\FeatureLib::getStatusByDeclaration($declarationSandbox, new \Collection([$this->getStructure(\structure\Structure::REAL, $eStructureBeta['id'])])), 'le bac à sable, '.$caseBeta);
		$this->assertEquals(\structure\FeatureLib::NOT_YET, \structure\FeatureLib::getStatusByDeclaration(StructureObserverLib::getFeatures(ENV_PROD)[self::KEY], new \Collection([$this->getStructure(\structure\Structure::TEST)])), 'la production, une structure de test hors de la bêta');

		$this->assertEquals(\structure\FeatureLib::LAUNCHED, \structure\FeatureLib::getStatusByDeclaration(StructureObserverLib::getFeatures(ENV_DEV)[self::KEY], new \Collection([$eStructureOther])), 'le dev, lancée pour toutes');

	}

	/** Une structure du décor sous la catégorie donnée, posée sur l'élément : la déclaration ne lit que lui. */
	private function getStructure(string $producerType, int $id = \structure\FixtureLib::F2): \structure\Structure {
		return new \structure\Structure(['id' => $id, 'producerType' => $producerType]);
	}

}
?>
