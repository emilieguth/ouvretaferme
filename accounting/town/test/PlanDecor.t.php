<?php
namespace town;

/**
 * Le décor du plan ne part pas au bourg (`TownLib::getPlans()`, décidé le 2026-10-29) : le champ s'y range en étagères, où le
 * décor n'a pas de colonne. Ni ses poses, tracées ou non, ni les éléments importés. Les zones, les parcelles et les
 * planches partent telles que le plan 3D les rend. L'équipe du planning ne se lit que pour en tirer la table des salaires,
 * que la charge porte seule (`TeamTest`). Le décor par défaut, que la scène tire elle-même, est éprouvé avec le champ
 * (`FieldTest`).
 *
 * Un plan est posé dans la transaction de la méthode sur `FixtureLib::F1`, qui n'a aucun décor enregistré : une parcelle
 * tracée, et un décor enregistré par le chemin d'écriture du produit (`build()` sur `DecorLib::getPropertiesCreate()`, puis
 * `DecorLib::create()`), pour que l'écart vaille sur ce que la base rend vraiment et que `getPlans()` y passe.
 *
 * Lancement : dev/test package=town file=PlanDecor
 */
class PlanDecorTest extends \dev\ApiTest {

	protected function getTransactionModel(): \ModuleModel {
		return new \map\DecorModel();
	}

	public function setUp(): void {

		parent::setUp();

		// Une parcelle et un décor portent leur auteur (SPECIAL(user)), qu'aucune session ne pose en ligne de commande
		\user\ConnectionLib::setOnline($this->getAdmin());

	}

	private function createZone(): \map\Zone {

		$eZone = new \map\Zone([
			'name' => 'Parcelle du bourg '.uniqid(),
			'structure' => $this->eStructure,
			'area' => 10000,
			'coordinates' => [[3.0994, 45.5996], [3.1006, 45.5996], [3.1006, 45.6004], [3.0994, 45.6004], [3.0994, 45.5996]],
			'seasonFirst' => NULL,
			'seasonLast' => NULL,
		]);

		// Sans build(), qui vérifierait que le polygone posté est fermé et sans croisement : ce carré fermé l'est, et le cas
		// ne lit que le centre qu'il donne au plan
		\map\ZoneLib::create($eZone);

		return $eZone;

	}

	/**
	 * Le décor tel que l'onglet 3D le poste, construit et enregistré comme le fait `doCreate` de `production/map` : `point`
	 * et `json` arrivent en chaîne JSON, que la conversion du schéma décode.
	 */
	private function createDecor(array $input): \map\Decor {

		$eDecor = new \map\Decor([
			'structure' => $this->eStructure,
			'center' => \map\DecorLib::getCenter($this->eStructure)
		]);

		if(isset($input['trace'])) {
			$input['trace'] = json_encode($input['trace']);
		}

		$fw = new \FailWatch();

		$eDecor->build(\map\DecorLib::getPropertiesCreate(), $input + [
			'angle' => 0,
			'size' => 1,
			'coordinates' => json_encode($eDecor['center'])
		], new \PropertyList('create'));

		$this->assertTrue($fw->ok(), $input['kit'].' : '.json_encode($fw->get()));

		if($fw->ok()) {
			\map\DecorLib::create($eDecor);
		}

		return $eDecor;

	}

	public function testPlansCarryNoDecor(): void {

		if($this->assertDecorPresent(\map\Decor::model()->whereStructure($this->eStructure)->exists() === FALSE, 'la structure F1 sans aucune ligne de décor') === FALSE) {
			return;
		}

		$eZone = $this->createZone();

		$center = \map\DecorLib::getCenter($this->eStructure);
		$trace = [$center, [$center[0] + 0.0001, $center[1] + 0.0001]];

		$this->createDecor(['kit' => 'hangar']);
		$this->createDecor(['kit' => 'chemin', 'trace' => $trace, 'width' => 2]);
		$this->createDecor(['kit' => 'enclos', 'zone' => $eZone['id'], 'model' => \map\Decor::SHEEP]);
		$this->createDecor(['kit' => 'mare']);

		$season = \Clock::year();
		$plan = \map\SceneLib::getByStructure($this->eStructure, $season);

		$this->assertEquals(4, count($plan['decor']), 'le plan 3D garde tout le décor posé');

		$plans = TownLib::getPlans($this->eStructure, [$season.'-06']);

		$this->assertEquals(1, count($plans), 'une saison, un plan');
		$this->assertEquals([], $plans[0]['decor'], 'la charge du bourg part sans décor, hangar et mare compris');
		$this->assertEquals($plan['zones'], $plans[0]['zones'], 'les zones partent telles que le plan les rend');
		$this->assertEquals($plan['plots'], $plans[0]['plots'], 'les parcelles de même');
		$this->assertEquals($plan['beds'], $plans[0]['beds'], 'les planches de même');
		$this->assertTrue(count($plan['crew']) > 0, 'le plan 3D porte l\'équipe du planning');
		$this->assertEquals(count($plan['crew']), count($plans[0]['crew']), 'les présences de la saison de l\'équipe se lisent pour compter la table des salaires, et la charge ne les fait pas partir (`TeamTest::testPayloadCarriesNoOneElse()`)');

	}

	/**
	 * Un élément importé par la structure, posé au décor : le plan 3D le garde, le bourg ni ne le pose ni ne le cite. L'élément
	 * est créé sans modèle, comme après un retrait (`upload` NULL) : sa pose se monterait alors en cube gris, au bourg comme au
	 * plan, et c'est la charge du bourg qui est éprouvée ici, pas le binaire.
	 */
	public function testPlansCarryNoImportedElement(): void {

		if($this->assertDecorPresent(\map\Decor::model()->whereStructure($this->eStructure)->exists() === FALSE, 'la structure F1 sans aucune ligne de décor') === FALSE) {
			return;
		}

		$this->createZone();

		$eDecorObject = new \map\DecorObject([
			'structure' => $this->eStructure,
		]);

		$fw = new \FailWatch();

		$eDecorObject->build(\map\DecorObjectLib::getPropertiesCreate(), ['family' => \map\DecorObject::OTHER, 'name' => 'Broyeur'], new \PropertyList('create'));

		$this->assertTrue($fw->ok(), 'l\'élément importé : '.json_encode($fw->get()));

		if($fw->ok()) {
			\map\DecorObjectLib::create($eDecorObject);
		}

		$eDecorObjectPosed = $this->createDecor(['kit' => \map\DecorObject::KITS[\map\DecorObject::OTHER], 'object' => $eDecorObject['id']]);

		$season = \Clock::year();
		$plan = \map\SceneLib::getByStructure($this->eStructure, $season);

		$this->assertEquals([$eDecorObjectPosed['id']], array_column($plan['decor'], 'id'), 'le plan 3D garde la pose de l\'élément importé');
		$this->assertEquals([$eDecorObject['id']], array_column($plan['objects'], 'id'), 'et l\'élément qu\'elle cite');

		$plans = TownLib::getPlans($this->eStructure, [$season.'-06']);

		$this->assertEquals([], $plans[0]['decor'], 'la charge du bourg ne garde pas la pose de l\'élément importé');
		$this->assertEquals([], $plans[0]['objects'], 'ni l\'élément lui-même, son nom et l\'adresse de son modèle');

	}

}
?>
