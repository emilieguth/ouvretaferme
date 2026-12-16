<?php
namespace plant;

/**
 * La recherche de la liste des espèces (`PlantUi::getOmnibox()`), une recherche à route : l'espèce se cherche à la frappe
 * par `/plant/plant:query`, qui rebâtit le `\Search` de la page depuis son corps et répond par
 * `OmniboxUi::getSearchResults()`. Les critères gardent les noms que la page lit (`plantId`, `family`), et l'onglet des
 * espèces désactivées reste dans le chemin.
 *
 * Décor : une famille et des espèces de F1 posées dans la transaction, une espèce de F2 posée dans la base de F2, migrée
 * dans `init()` comme dans `PlantByStructures.t.php`. La route se joue sous le compte de décor Alice Décor, membre
 * de F1 et pas de F2.
 *
 * Lancement : dev/test package=plant file=PlantSearch
 */
class PlantSearchTest extends PlantFixtureTest {

	private const USER_EMAIL = 'decor.f1.admin@example.org';

	public function init(): void {

		parent::init();

		\structure\StructureLib::keepConnection(fn() => \structure\StructureLib::connectDatabase(\structure\StructureLib::getById(\structure\FixtureLib::F2)));

	}

	private function createPlantIn(\structure\Structure $eStructure, string $name, \reference\PlantFamily $ePlantFamily = new \reference\PlantFamily()): Plant {

		$ePlant = new Plant([
			'name' => $name,
			'structure' => $eStructure,
			'cycle' => Plant::ANNUAL,
			'family' => $ePlantFamily,
		]);

		\structure\StructureLib::runByStructures(new \Collection([$eStructure]), fn() => PlantLib::create($ePlant));

		return $ePlant;

	}

	private function getUser(): \user\User {
		return \user\User::model()->select('id')->whereEmail(self::USER_EMAIL)->get();
	}

	/** Joue la route comme le JS de la boîte la poste, et rend ce qu'elle lève avec les données qu'elle a posées. */
	private function runQuery(\user\User $eUser, array $post): array {

		\user\ConnectionLib::setOnline($eUser);
		new \ReflectionProperty(\structure\MemberLib::class, 'cMemberOnline')->setValue(NULL, []);

		$method = new \ReflectionProperty(\Route::class, 'requestMethod');
		$methodBefore = $method->getValue();
		$method->setValue(NULL, 'POST');

		$getPages = new \ReflectionMethod(\Page::class, 'getPages');

		$_POST = array_map(strval(...), $post);
		$_REQUEST = $_POST;

		$data = new \stdClass();

		try {
			\Page::execute($getPages->invoke(NULL, 'plant/plant:query'), $data);
			$thrown = new \LogicException('la route n\'a rien levé');
		} catch(\Throwable $e) {
			$thrown = $e;
		} finally {
			$_POST = [];
			$_REQUEST = [];
			$method->setValue(NULL, $methodBefore);
			\structure\StructureLib::connectDatabase($this->eStructure, migrate: FALSE);
			\structure\Structure::setConnected($this->eStructure);
		}

		return [$thrown, $data];

	}

	// Ce que répond la vue JSON `query` de `plant.v.php`.
	private function getResults(\stdClass $data): array {

		return \main\OmniboxUi::getSearchResults(
			PlantUi::getSearchQuery($data->search),
			PlantUi::getSearchFields($data->search, $data->searchPlant),
			PlantUi::urlSearch($data->e, $data->search->get('status')),
			$data->query
		);

	}

	public function testQueryCarriesIds(): void {

		$ePlantFamily = $this->getFamily();
		$ePlant = $this->createPlantIn($this->eStructure, 'zzRecherche '.uniqid(), $ePlantFamily);

		$search = new \Search(['id' => $ePlant, 'family' => $ePlantFamily, 'status' => Plant::ACTIVE]);

		$this->assertEquals(['plantId' => $ePlant['id'], 'family' => $ePlantFamily['id']], PlantUi::getSearchQuery($search)->toArray(), 'l\'espèce et la famille voyagent par leur id, sous les noms que la page lit');

		$empty = new \Search(['id' => NULL, 'family' => new \reference\PlantFamily(), 'status' => Plant::ACTIVE]);

		$this->assertEquals([], PlantUi::getSearchQuery($empty)->toArray(), 'rien de posé, rien dans l\'adresse');

	}

	public function testTokensKeepTheTab(): void {

		$ePlantFamily = $this->getFamily();
		$ePlant = $this->createPlantIn($this->eStructure, 'zzRecherche '.uniqid(), $ePlantFamily);

		$search = new \Search(['cPlantFamily' => new \Collection([$ePlantFamily['id'] => $ePlantFamily]), 'id' => $ePlant, 'family' => $ePlantFamily, 'status' => Plant::INACTIVE]);
		$url = PlantUi::urlSearch($this->eStructure, Plant::INACTIVE);

		$tokens = \main\OmniboxUi::getSearchTokens(PlantUi::getSearchQuery($search), PlantUi::getSearchFields($search), $url);
		$byGroup = array_column($tokens, NULL, 'group');

		$this->assertEquals($ePlant['name'], $byGroup[s("Espèce")]['label'], 'l\'espèce retenue se nomme par l\'élément que la page a chargé');
		$this->assertEquals(s("Famille {value}", $ePlantFamily['name']), $byGroup[s("Famille")]['label'], 'la famille dit sa famille');
		$this->assertEquals(PlantUi::urlManage($this->eStructure).'/'.Plant::INACTIVE.'?family='.$ePlantFamily['id'], $byGroup[s("Espèce")]['url'], 'la croix de l\'espèce garde la famille et l\'onglet');
		$this->assertEquals(PlantUi::urlManage($this->eStructure), PlantUi::urlSearch($this->eStructure, Plant::ACTIVE), 'l\'onglet des espèces actives est l\'adresse de la liste');

		$suggestions = \main\OmniboxUi::getSearchSuggestions(PlantUi::getSearchQuery($search), PlantUi::getSearchFields($search), $url);

		$this->assertEquals([s("Famille")], array_values(array_unique(array_column($suggestions, 'group'))), 'l\'espèce retenue n\'est pas proposée en liste : ses choix viennent de la route');

	}

	public function testRoute(): void {

		$eUser = $this->getUser();

		if($this->assertDecorPresent($eUser->notEmpty(), 'le compte de décor '.self::USER_EMAIL) === FALSE) {
			return;
		}

		$ePlantFamily = $this->getFamily();
		$prefix = 'zzRoute'.uniqid();
		$ePlant = $this->createPlantIn($this->eStructure, $prefix.' Carotte', $ePlantFamily);

		[$thrown, $data] = $this->runQuery($eUser, ['id' => $this->eStructure['id'], 'status' => Plant::INACTIVE, 'family' => $ePlantFamily['id'], 'query' => $prefix]);

		$this->assertTrue($thrown instanceof \ViewAction, 'la route répond au membre qui écrit dans sa structure : '.$thrown::class);

		$results = $this->getResults($data);
		$found = array_find($results, fn(array $result) => $result['group'] === s("Espèce") and $result['value'] === (string)$ePlant['id']);

		$this->assertTrue($found !== NULL, 'l\'espèce tapée est rendue');
		$this->assertEquals(['group', 'value', 'label', 'url'], array_keys($found), 'une espèce ne rend que sa famille, sa valeur, son libellé et son adresse');
		$this->assertEquals(PlantUi::urlManage($this->eStructure).'/'.Plant::INACTIVE.'?plantId='.$ePlant['id'].'&family='.$ePlantFamily['id'], $found['url'], 'le choix garde la famille du corps et l\'onglet');

		[, $idle] = $this->runQuery($eUser, ['id' => $this->eStructure['id'], 'query' => '']);

		$this->assertFalse(in_array(s("Espèce"), array_column($this->getResults($idle), 'group'), TRUE), 'sans texte tapé, la route ne cherche pas d\'espèce');

	}

	public function testRouteRefusesAnotherStructure(): void {

		$eUser = $this->getUser();

		if($this->assertDecorPresent($eUser->notEmpty(), 'le compte de décor '.self::USER_EMAIL) === FALSE) {
			return;
		}

		$isMember = \structure\Member::model()
			->whereUser($eUser)
			->whereStructure(\structure\FixtureLib::F2)
			->exists();

		if($this->assertDecorPresent($isMember === FALSE, 'le compte de décor '.self::USER_EMAIL.' hors de F2') === FALSE) {
			return;
		}

		[$thrown] = $this->runQuery($eUser, ['id' => \structure\FixtureLib::F2, 'query' => 'a']);

		$this->assertTrue($thrown instanceof \NotAllowedAction, 'la structure d\'un autre compte est refusée : '.$thrown::class);

	}

	public function testAnotherStructureIsAbsent(): void {

		$eUser = $this->getUser();

		if($this->assertDecorPresent($eUser->notEmpty(), 'le compte de décor '.self::USER_EMAIL) === FALSE) {
			return;
		}

		$prefix = 'zzAutre'.uniqid();
		$ePlantOther = $this->createPlantIn(new \structure\Structure(['id' => \structure\FixtureLib::F2]), $prefix.' Panais');

		$isAbsent = (Plant::model()->whereId($ePlantOther['id'])->exists() === FALSE);

		if($this->assertDecorPresent($isAbsent, 'un numéro d\'espèce de F2 que la base de F1 ne porte pas') === FALSE) {
			return;
		}

		[$thrown, $data] = $this->runQuery($eUser, ['id' => $this->eStructure['id'], 'plantId' => $ePlantOther['id'], 'query' => $prefix]);

		$this->assertTrue($thrown instanceof \ViewAction, 'la route répond');
		$this->assertEquals(NULL, $data->search->get('id'), 'l\'id d\'une espèce d\'une autre structure ne pose rien');
		$this->assertEquals([], array_filter($this->getResults($data), fn(array $result) => $result['group'] === s("Espèce")), 'le nom d\'une espèce d\'une autre structure n\'est pas rendu');

	}

}
?>
