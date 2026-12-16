<?php
namespace structure;

require_once __DIR__.'/FeatureFixture.php';

/**
 * Le moteur des fonctionnalités déclarées (`FeatureLib::getStatus()`), éprouvé sur les deux déclarations de
 * `FeatureFixture.php`, que `setUp()` inscrit seules à l'événement `getFeatures`, à la place de celles des
 * packages, et que `tearDown()` retire. Les structures sont construites en mémoire : une déclaration ne lit
 * que l'identifiant et la `Feature` d'une structure.
 *
 * Lancement : dev/test package=structure file=Feature
 */
class FeatureTest extends \Test {

	private array $observersInitial = [];

	public function setUp(): void {

		$this->observersInitial = \Package::getObservers();

		$this->observe(['featureFixture']);

	}

	public function tearDown(): void {
		\Package::setObservers($this->observersInitial);
	}

	public function testStatus(): void {

		$eStructureBeta = new Structure(['id' => FixtureLib::F1]);
		$eStructureOther = new Structure(['id' => FixtureLib::F2]);

		$this->assertEquals(FeatureLib::LAUNCHED, FeatureLib::getStatus(\featureFixture\StructureObserverLib::LAUNCHED, new \Collection()), 'lancée, elle l\'est sans structure');
		$this->assertEquals(FeatureLib::LAUNCHED, FeatureLib::getStatus(\featureFixture\StructureObserverLib::LAUNCHED, new \Collection([$eStructureOther])), 'et pour une structure hors de toute bêta');

		$this->assertEquals(FeatureLib::BETA, FeatureLib::getStatus(\featureFixture\StructureObserverLib::BETA, new \Collection([$eStructureOther, $eStructureBeta])), 'une seule structure de la bêta parmi celles du lecteur suffit');
		$this->assertEquals(FeatureLib::NOT_YET, FeatureLib::getStatus(\featureFixture\StructureObserverLib::BETA, new \Collection([$eStructureOther])), 'aucune structure de la bêta');
		$this->assertEquals(FeatureLib::NOT_YET, FeatureLib::getStatus(\featureFixture\StructureObserverLib::BETA, new \Collection()), 'aucune structure du tout, comme un visiteur sans compte');

		$this->assertEquals(FeatureLib::LAUNCHED, FeatureLib::getStatus('featureFixture-removed', new \Collection()), 'une clé que plus rien ne déclare est lancée');

	}

	public function testKeys(): void {

		$this->assertEquals([\featureFixture\StructureObserverLib::LAUNCHED, \featureFixture\StructureObserverLib::BETA], FeatureLib::getKeys(), 'les clés déclarées, et elles seules');

		$this->observe(['featureFixture', 'featureFixture']);

		try {
			FeatureLib::getKeys();
			$this->assertFail('une clé déclarée deux fois doit lever');
		} catch(\Exception $e) {
			$this->assertTrue(str_contains($e->getMessage(), \featureFixture\StructureObserverLib::LAUNCHED), 'l\'exception nomme la clé : '.$e->getMessage());
		}

	}

	/**
	 * Chaque fonctionnalité que déclarent les packages porte un libellé, que l'éditeur d'une leçon montre à la
	 * place de la clé, et aucun libellé ne nomme une clé que rien ne déclare. Les observateurs sont ceux du
	 * dépôt, et non ceux du décor : c'est leur accord que le test juge.
	 */
	public function testLabels(): void {

		\Package::setObservers($this->observersInitial);

		$keys = FeatureLib::getKeys();
		$labels = FeatureUi::getLabels();

		sort($keys);

		$keysLabelled = array_keys($labels);
		sort($keysLabelled);

		$this->assertEquals($keys, $keysLabelled, 'une clé déclarée, un libellé');

		foreach($labels as $key => $label) {
			$this->assertTrue(is_string($label) and $label !== '' and $label !== $key, $key.' : un libellé lisible, et non la clé');
		}

	}

	private function observe(array $packages): void {

		$observers = $this->observersInitial;
		$observers['lib']['structure']['getFeatures'] = $packages;

		\Package::setObservers($observers);

	}

}
?>
