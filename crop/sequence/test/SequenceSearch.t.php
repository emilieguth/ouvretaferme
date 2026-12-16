<?php
namespace sequence;

/**
 * La recherche de la liste des itinéraires (`SequenceUi::getOmnibox()`), une recherche à route : l'espèce et le
 * matériel se cherchent à la frappe par `/sequence/:query`, qui rebâtit le `\Search` de la page depuis son corps et
 * répond par `OmniboxUi::getSearchResults()`. Le nom est un critère libre, dont la route écrit la ligne sur le texte
 * reçu ; l'utilisation du sol se pose en puces. L'onglet des itinéraires archivés reste dans le chemin.
 *
 * Décor : une espèce et un matériel de F1 posés dans la transaction, une espèce de F2 posée dans la base de F2, migrée
 * dans `init()` comme dans `plant/test/PlantByStructures.t.php`. La route se joue sous le compte de décor Alice
 * Décor, membre de F1 et pas de F2.
 *
 * Lancement : dev/test package=sequence file=SequenceSearch
 */
class SequenceSearchTest extends \dev\ApiTest {

	private const USER_EMAIL = 'decor.f1.admin@example.org';

	protected function getTransactionModel(): \ModuleModel {
		return new \plant\PlantModel();
	}

	public function init(): void {

		parent::init();

		\structure\StructureLib::keepConnection(fn() => \structure\StructureLib::connectDatabase(\structure\StructureLib::getById(\structure\FixtureLib::F2)));

	}

	private function createPlantIn(\structure\Structure $eStructure, string $name): \plant\Plant {

		$ePlant = new \plant\Plant([
			'name' => $name,
			'structure' => $eStructure,
			'cycle' => \plant\Plant::ANNUAL,
		]);

		\structure\StructureLib::runByStructures(new \Collection([$eStructure]), fn() => \plant\PlantLib::create($ePlant));

		return $ePlant;

	}

	private function createTool(string $name, ?string $routineName = NULL): \work\Tool {

		$fw = new \FailWatch();

		$eTool = new \work\Tool(['structure' => $this->eStructure]);
		$eTool->build(\work\ToolLib::getPropertiesCreate(), ['name' => $name]);

		$fw->validate();

		// Un produit se pose ici sans son formulaire : build() y vérifierait la composition de l'engrais, que la
		// recherche ne lit pas, seul `routineName` décidant qu'un matériel est un produit.
		$eTool['routineName'] = $routineName;
		$eTool['routineValue'] = [];

		\work\ToolLib::create($eTool);

		return $eTool;

	}

	private function getQuery(string $url): array {

		parse_str((string)parse_url($url, PHP_URL_QUERY), $query);

		return $query;

	}

	private function getUser(): \user\User {
		return \user\User::model()->select('id')->whereEmail(self::USER_EMAIL)->get();
	}

	/** Joue la route comme le JS de la boîte la poste, et rend ce qu'elle lève avec les données qu'elle a posées. */
	private function runQuery(\user\User $eUser, array $post): array {

		\user\ConnectionLib::setOnline($eUser);

		// `StructureLib::load()` passe par `checkLogged()`, qui lit l'adresse du site.
		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		new \ReflectionProperty(\structure\MemberLib::class, 'cMemberOnline')->setValue(NULL, []);

		$method = new \ReflectionProperty(\Route::class, 'requestMethod');
		$methodBefore = $method->getValue();
		$method->setValue(NULL, 'POST');

		$getPages = new \ReflectionMethod(\Page::class, 'getPages');

		$_POST = array_map(strval(...), $post);
		$_REQUEST = $_POST;

		$data = new \stdClass();

		try {
			\Page::execute($getPages->invoke(NULL, 'sequence/:query'), $data);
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

	// Ce que répond la vue JSON `query` de `index.v.php`.
	private function getResults(\stdClass $data): array {

		return \main\OmniboxUi::getSearchResults(
			SequenceUi::getSearchQuery($data->search),
			SequenceUi::getSearchFields($data->search, $data->searchPlant, $data->searchTool),
			SequenceUi::urlSearch($data->eStructure, $data->search->get('status')),
			$data->query
		);

	}

	private function getSearch(array $values): \Search {

		return new \Search($values + [
			'plant' => new \plant\Plant(),
			'name' => '',
			'use' => NULL,
			'status' => Sequence::ACTIVE,
			'tool' => new \work\Tool(),
		]);

	}

	public function testQueryCarriesIds(): void {

		$ePlant = $this->createPlantIn($this->eStructure, 'zzRecherche '.uniqid());
		$eTool = $this->createTool('zzOutil '.uniqid());

		$search = $this->getSearch(['plant' => $ePlant, 'tool' => $eTool, 'name' => 'Été', 'use' => Sequence::BED]);

		$this->assertEquals(['name' => 'Été', 'plant' => $ePlant['id'], 'use' => Sequence::BED, 'tool' => $eTool['id']], SequenceUi::getSearchQuery($search)->toArray(), 'l\'espèce et le matériel voyagent par leur id, sous les noms que la page lit');

	}

	public function testTokensAndChips(): void {

		$eTool = $this->createTool('zzOutil '.uniqid());

		$search = $this->getSearch(['tool' => $eTool, 'use' => Sequence::BED, 'status' => Sequence::CLOSED]);
		$url = SequenceUi::urlSearch($this->eStructure, Sequence::CLOSED);
		$base = \structure\StructureUi::urlCultivationSequences($this->eStructure).'/'.Sequence::CLOSED;

		$tokens = array_column(\main\OmniboxUi::getSearchTokens(SequenceUi::getSearchQuery($search), SequenceUi::getSearchFields($search), $url), NULL, 'group');

		$this->assertEquals($eTool['name'], $tokens[s("Matériel")]['label'], 'le matériel retenu se nomme par l\'élément que la page a chargé');
		$this->assertEquals($base.'?use='.Sequence::BED, $tokens[s("Matériel")]['url'], 'la croix du matériel garde l\'utilisation du sol et l\'onglet');

		$results = \main\OmniboxUi::getSearchResults(SequenceUi::getSearchQuery($search), SequenceUi::getSearchFields($search), $url, '');

		$this->assertEquals([s("Utilisation du sol")], array_values(array_unique(array_column($results, 'group'))), 'sans texte tapé, la route ne rend que les puces');

		$bed = array_find($results, fn(array $result) => $result['value'] === Sequence::BED);
		$block = array_find($results, fn(array $result) => $result['value'] === Sequence::BLOCK);

		$this->assertTrue($bed['selected'] ?? FALSE, 'la puce retenue reste à sa place, cernée');
		$this->assertEquals($base.'?tool='.$eTool['id'], $bed['url'], 'la puce retenue mène à la liste sans elle');
		$this->assertEquals(['use' => Sequence::BLOCK, 'tool' => (string)$eTool['id']], $this->getQuery($block['url']), 'une autre puce remplace la retenue');

	}

	public function testNameIsWrittenByTheRoute(): void {

		$search = $this->getSearch(['use' => Sequence::BLOCK]);

		$results = \main\OmniboxUi::getSearchResults(SequenceUi::getSearchQuery($search), SequenceUi::getSearchFields($search), SequenceUi::urlSearch($this->eStructure, Sequence::ACTIVE), 'Été & co');
		$name = array_find($results, fn(array $result) => $result['group'] === s("Nom"));

		$this->assertEquals(s("Itinéraires nommés {value}", 'Été & co'), $name['label'], 'la ligne du nom reprend le texte reçu');
		$this->assertFalse(isset($name['typed']), 'la ligne est écrite par la route, le JS distant ne fabrique pas de ligne typed');
		$this->assertEquals(['use' => Sequence::BLOCK, 'name' => 'Été & co'], $this->getQuery($name['url']), 'le texte va encodé dans l\'adresse, avec les autres critères');

	}

	public function testRoute(): void {

		$eUser = $this->getUser();

		if($this->assertDecorPresent($eUser->notEmpty(), 'le compte de décor '.self::USER_EMAIL) === FALSE) {
			return;
		}

		$prefix = 'zzRoute'.uniqid();
		$ePlant = $this->createPlantIn($this->eStructure, $prefix.' Carotte');
		$eTool = $this->createTool($prefix.' Semoir');
		$eProduct = $this->createTool($prefix.' Engrais', 'fertilizer');

		[$thrown, $data] = $this->runQuery($eUser, ['id' => $this->eStructure['id'], 'status' => Sequence::CLOSED, 'use' => Sequence::BED, 'query' => $prefix]);

		$this->assertTrue($thrown instanceof \ViewAction, 'la route répond au membre de la structure : '.$thrown::class.' '.$thrown->getMessage());

		$results = $this->getResults($data);
		$plant = array_find($results, fn(array $result) => $result['group'] === s("Espèce") and $result['value'] === (string)$ePlant['id']);
		$tool = array_find($results, fn(array $result) => $result['group'] === s("Matériel") and $result['value'] === (string)$eTool['id']);

		$this->assertTrue($plant !== NULL, 'l\'espèce tapée est rendue');
		$this->assertTrue($tool !== NULL, 'le matériel tapé est rendu');
		$this->assertEquals([], array_filter($results, fn(array $result) => $result['group'] === s("Matériel") and $result['value'] === (string)$eProduct['id']), 'un produit, que la page ne retient pas comme matériel, n\'est pas proposé');
		$this->assertEquals(['group', 'value', 'label', 'url'], array_keys($tool), 'un matériel ne rend que sa famille, sa valeur, son libellé et son adresse');
		$this->assertEquals(\structure\StructureUi::urlCultivationSequences($this->eStructure).'/'.Sequence::CLOSED.'?plant='.$ePlant['id'].'&use='.Sequence::BED, $plant['url'], 'le choix garde l\'utilisation du sol du corps et l\'onglet');

		[, $wrong] = $this->runQuery($eUser, ['id' => $this->eStructure['id'], 'status' => 'all', 'use' => 'nowhere', 'query' => '']);

		$this->assertEquals(Sequence::ACTIVE, $wrong->search->get('status'), 'un onglet inconnu retombe sur les itinéraires actifs');
		$this->assertEquals(NULL, $wrong->search->get('use'), 'une utilisation du sol inconnue ne pose rien');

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

		$isAbsent = (\plant\Plant::model()->whereId($ePlantOther['id'])->exists() === FALSE);

		if($this->assertDecorPresent($isAbsent, 'un numéro d\'espèce de F2 que la base de F1 ne porte pas') === FALSE) {
			return;
		}

		[$thrown, $data] = $this->runQuery($eUser, ['id' => $this->eStructure['id'], 'plant' => $ePlantOther['id'], 'query' => $prefix]);

		$this->assertTrue($thrown instanceof \ViewAction, 'la route répond');
		$this->assertTrue($data->search->get('plant')->empty(), 'l\'id d\'une espèce d\'une autre structure ne pose rien');
		$this->assertEquals([], array_filter($this->getResults($data), fn(array $result) => $result['group'] === s("Espèce")), 'le nom d\'une espèce d\'une autre structure n\'est pas rendu');

	}

}
?>
