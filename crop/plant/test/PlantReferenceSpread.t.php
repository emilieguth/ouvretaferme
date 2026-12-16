<?php
namespace plant;

/**
 * Une fournée d'espèces entre au référentiel puis dans les structures (`PlantReferenceLib`), comme les fruits de
 * `migration/2026-11-30-bibliotheque-fruits.php` :
 *
 * - un nom saisi se rattache à l'espèce qu'il nomme, et un nom qui porte un autre mot reste tel quel ;
 * - les familles et les espèces ne se créent qu'une fois ;
 * - une structure reçoit le rattachement et la copie une fois, et rejouer n'y change rien.
 *
 * Le décor vit dans la transaction : une fournée à fqn aléatoires, et une structure du décor, servie par une
 * carotte posée au besoin.
 *
 * Lancement : dev/test package=plant file=PlantReferenceSpread
 */
class PlantReferenceSpreadTest extends PlantFixtureTest {

	public function testFruitsMatchTheirNamesOnly(): void {

		$plants = PlantReferenceLib::getFruits();

		$expected = [
			'Orange' => 'orange',
			'oranges' => 'orange',
			'Citronnier' => 'citron',
			'Clémentine' => 'clementine',
			'Pamplemousse' => 'pomelo',
			'Pomelos' => 'pomelo',
			'Kaki' => 'kaki',
			'Amandier' => 'amande',
			'Grenadier' => 'grenade',
		];

		foreach($expected as $name => $fqn) {
			$this->assertEquals(['fqn' => $fqn, 'blocked' => NULL], PlantReferenceLib::match($name, $plants), '« '.$name.' » se rattache à '.$fqn);
		}

		$falseFriends = [
			'carotte orange' => 'carotte',
			'Thym citron' => 'thym',
			'Basilic citron' => 'basilic',
			'Oranger du Mexique' => 'du, mexique',
			'Orange citron' => 'citron + orange',
		];

		foreach($falseFriends as $name => $blocked) {
			$this->assertEquals(['fqn' => NULL, 'blocked' => $blocked], PlantReferenceLib::match($name, $plants), '« '.$name.' » ne se rattache pas');
		}

		$this->assertEquals(['fqn' => NULL, 'blocked' => NULL], PlantReferenceLib::match('Carotte', $plants), 'un nom sans fruit n\'est pas un candidat');

	}

	public function testFamiliesAndPlantsAreCreatedOnce(): void {

		[$families, $plants] = $this->getBatch();

		$this->assertEquals(array_fill_keys(array_keys($families), 'missing'), PlantReferenceLib::createFamilies($families, FALSE), 'la simulation n\'écrit rien');
		$this->assertEquals(array_fill_keys(array_keys($families), 'created'), PlantReferenceLib::createFamilies($families, TRUE), 'les familles sont créées');
		$this->assertEquals(array_fill_keys(array_keys($families), 'existing'), PlantReferenceLib::createFamilies($families, TRUE), 'puis retrouvées');

		$this->assertEquals(['created'], array_values(array_unique(array_column(PlantReferenceLib::createPlants($plants, TRUE), 'state'))), 'les espèces sont créées');

		$plantsAgain = PlantReferenceLib::createPlants($plants, TRUE);

		$this->assertEquals(['existing'], array_values(array_unique(array_column($plantsAgain, 'state'))), 'puis retrouvées');
		$this->assertEquals(count($plants), \reference\Plant::model()->whereFqn('IN', array_keys($plants))->count(), 'une ligne par espèce');

		$ePlantReference = \reference\Plant::model()
			->select(['organ', 'storage', 'cycle', 'usageFruit', 'family' => ['fqn']])
			->whereFqn(array_key_first($plants))
			->get();

		$this->assertEquals([\reference\Plant::FRUIT, 0, \reference\Plant::PERENNIAL, TRUE, array_key_first($families)], [$ePlantReference['organ'], $ePlantReference['storage'], $ePlantReference['cycle'], $ePlantReference['usageFruit'], $ePlantReference['family']['fqn']], 'le modèle porte les valeurs de la fournée');

	}

	public function testSpreadAttachesThenCopiesOnce(): void {

		[$families, $plants] = $this->getBatch();
		[$fqnTyped, $fqnCopied] = array_keys($plants);

		$this->serve();

		$ePlantTyped = $this->createOwned(ucfirst($plants[$fqnTyped]['names'][0]));
		$ePlantFalseFriend = $this->createOwned('Carotte '.$plants[$fqnTyped]['names'][0]);

		PlantReferenceLib::createFamilies($families, TRUE);
		$plants = PlantReferenceLib::createPlants($plants, TRUE);

		$cStructure = new \Collection([$this->eStructure]);

		$report = PlantReferenceLib::spread($plants, $cStructure, TRUE);

		$this->assertEquals([$ePlantTyped['name'] => 1], $report['attached'][$fqnTyped], 'le nom saisi est rattaché');
		$this->assertEquals('carotte', $report['blocked'][$ePlantFalseFriend['name']], 'le faux ami est écarté');
		$this->assertEquals([$fqnTyped => 0, $fqnCopied => 1], $report['created'], 'seule l\'espèce absente est copiée');

		$ePlantTypedAfter = Plant::model()
			->select(['fqn', 'reference', 'family', 'usageFruit'])
			->whereId($ePlantTyped)
			->get();

		$this->assertEquals($fqnTyped, $ePlantTypedAfter['fqn']);
		$this->assertTrue($ePlantTypedAfter['reference']->is($plants[$fqnTyped]['ePlant']), 'rattachée au modèle');
		$this->assertTrue($ePlantTypedAfter['family']->is($plants[$fqnTyped]['ePlant']['family']), 'la famille manquante vient du modèle');
		$this->assertTrue($ePlantTypedAfter['usageFruit'], 'l\'usage manquant vient de la fournée');

		$this->assertEquals(NULL, Plant::model()->select(['fqn'])->whereId($ePlantFalseFriend)->get()['fqn'], 'le faux ami reste tel quel');

		$ePlantCopy = Plant::model()
			->select(['name', 'reference', 'organ'])
			->whereStructure($this->eStructure)
			->whereFqn($fqnCopied)
			->get();

		$this->assertEquals([$plants[$fqnCopied]['name'], Plant::FRUIT], [$ePlantCopy['name'], $ePlantCopy['organ']]);
		$this->assertTrue($ePlantCopy['reference']->is($plants[$fqnCopied]['ePlant']), 'la copie pend du modèle');

		$countBefore = Plant::model()->whereStructure($this->eStructure)->count();

		$reportAgain = PlantReferenceLib::spread($plants, $cStructure, TRUE);

		$this->assertEquals(array_fill_keys(array_keys($plants), []), $reportAgain['attached'], 'rejouer ne rattache rien');
		$this->assertEquals(array_fill_keys(array_keys($plants), 0), $reportAgain['created'], 'rejouer ne copie rien');
		$this->assertEquals($countBefore, Plant::model()->whereStructure($this->eStructure)->count(), 'rejouer n\'ajoute aucune espèce');
		$this->assertEquals([], $reportAgain['doubles'], 'aucune espèce en double');

	}

	/**
	 * Deux familles et deux espèces de fqn aléatoires, au format de la migration : le référentiel de la dev porte
	 * peut-être déjà les fruits.
	 */
	private function getBatch(): array {

		$suffix = uniqid();

		$families = [
			'famille-a-'.$suffix => ['name' => 'Famille A '.$suffix],
			'famille-b-'.$suffix => ['name' => 'Famille B '.$suffix],
		];

		$plants = [];

		foreach(['a', 'b'] as $index => $letter) {

			$word = 'zzfruit'.$letter.$suffix;

			$plants['zz-fruit-'.$letter.'-'.$suffix] = [
				'name' => ucfirst($word),
				'family' => array_keys($families)[$index],
				'color' => '#d9a766',
				'cycle' => Plant::PERENNIAL,
				'organ' => Plant::FRUIT,
				'usage' => 'usageFruit',
				'names' => [$word, $word.'s'],
				'accepted' => [],
			];

		}

		return [$families, $plants];

	}

	/** La copie ne va qu'aux structures qui ont reçu le référentiel, reconnues à leur carotte. */
	private function serve(): void {

		if(Plant::model()->whereStructure($this->eStructure)->whereFqn('carotte')->exists()) {
			return;
		}

		PlantLib::create(new Plant([
			'name' => 'Carotte du décor '.uniqid(),
			'fqn' => 'carotte',
			'structure' => $this->eStructure,
			'cycle' => Plant::ANNUAL,
		]));

	}

	private function createOwned(string $name): Plant {

		$ePlant = new Plant([
			'name' => $name,
			'structure' => $this->eStructure,
			'cycle' => Plant::PERENNIAL,
		]);

		PlantLib::create($ePlant);

		return $ePlant;

	}

}
?>
