<?php
namespace note;

require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';

/**
 * Test bout-en-bout de l'API publique note\Notebook (base/note/api/Notebook_0_1beta.a.php) : un carnet
 * se crée en dernier, sa suppression range ses notes dans « Non classé », et le carnet d'une autre
 * structure reste hors d'atteinte. La fermeture se joue avec les notes, dans `NoteApi.t.php`.
 *
 * Lancement : dev/test package=note file=NotebookApi
 */
class NotebookApiTest extends \dev\ApiTest {

	use \structure\StructureConnectionFixture;

	private \Closure $enabledInitial;

	protected function getTransactionModel(): \ModuleModel {
		return new NotebookModel();
	}

	public function init(): void {

		parent::init();

		$this->enabledInitial = \dashboard\DashboardSetting::$enabled;

		// La ressource se garde par `NoteLib::isOpen()`, qui suit ce drapeau : fermé dans
		// l'environnement, il ferait refuser chaque appel de ce fichier.
		\dashboard\DashboardSetting::$enabled = fn(\structure\Structure $eStructure): bool => TRUE;

	}

	public function setUp(): void {

		parent::setUp();

		// Avant l'ouverture des offres, comme dans `NoteApi.t.php`.
		$this->setClock('2026-11-12 10:00:00');

	}

	public function finalize(): void {

		\dashboard\DashboardSetting::$enabled = $this->enabledInitial;

	}

	public function testANotebookIsCreatedLastRenamedAndDeleted(): void {

		$first = $this->callApi('POST', 'notebook', body: ['name' => 'Serres']);
		$second = $this->callApi('POST', 'notebook', body: ['name' => 'Plein champ']);

		$this->assertEquals(201, $first['status']);
		$this->assertEquals(['id', 'name', 'position'], array_keys($first['body']));
		$this->assertEquals($first['body']['position'] + 1, $second['body']['position'], 'un carnet se crée en dernier');

		$list = $this->callApi('GET', 'notebookList', get: ['limit' => 500]);

		$this->assertEquals(200, $list['status']);
		$this->assertTrue(in_array($second['body']['id'], array_column($list['body']['list'], 'id')));

		$update = $this->callApi('PUT', 'notebook/{id}', body: ['name' => 'Serres froides'], get: ['id' => $first['body']['id']]);

		$this->assertEquals(200, $update['status']);
		$this->assertEquals('Serres froides', $update['body']['name']);
		$this->assertEquals($first['body']['position'], $update['body']['position'], 'renommer ne déplace pas le carnet');

		$response = $this->callApi('PUT', 'notebook/{id}', body: ['name' => 'Ailleurs', 'position' => 1], get: ['id' => $first['body']['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals('Ailleurs', $response['body']['name']);
		$this->assertEquals($first['body']['position'], $response['body']['position'], 'l\'ordre ne se change qu\'à l\'écran');

		$this->assertEquals(200, $this->callApi('DELETE', 'notebook/{id}', get: ['id' => $first['body']['id']])['status']);
		$this->assertEquals(404, $this->callApi('GET', 'notebook/{id}', get: ['id' => $first['body']['id']])['status']);

	}

	public function testAnEmptyNameIsRefused(): void {

		$response = $this->callApi('POST', 'notebook', body: ['name' => '']);

		$this->assertEquals(400, $response['status']);
		$this->assertTrue(str_starts_with($response['body'][0]['code'] ?? '', 'Notebook::name.'), 'sur le nom : '.($response['body'][0]['code'] ?? 'rien'));

		$this->assertEquals(400, $this->callApi('POST', 'notebook', body: [])['status'], 'un corps vide aussi');

	}

	public function testDeletingANotebookUnclassifiesItsNotes(): void {

		$notebookId = $this->callApi('POST', 'notebook', body: ['name' => 'Semis'])['body']['id'];

		$note = $this->callApi('POST', 'note', body: ['title' => 'Tomates', 'notebook' => $notebookId, 'content' => '', 'readers' => Note::TEAM]);

		$this->assertEquals(201, $note['status']);

		$this->assertEquals(200, $this->callApi('DELETE', 'notebook/{id}', get: ['id' => $notebookId])['status']);

		$read = $this->callApi('GET', 'note/{id}', get: ['id' => $note['body']['id']]);

		$this->assertEquals(200, $read['status'], 'la note reste');
		$this->assertTrue($read['body']['notebook'] === NULL, 'dans « Non classé »');

	}

	/**
	 * Comme pour les notes (`NoteApi.t.php`), ce qui sépare deux structures est le `whereStructure()` de
	 * `getNewModel()`. Le carnet est posé par le Lib sur une autre structure, l'état qu'un jeton d'un autre
	 * parc rencontrerait.
	 */
	public function testANotebookOfAnotherStructureIsNotReachable(): void {

		$eStructureOther = new \structure\Structure(['id' => \structure\FixtureLib::F2]);

		// Par le Lib, sans `build()` : aucun formulaire ne pose un carnet sur une autre structure que la sienne,
		// et c'est le carnet qu'un jeton d'un autre parc désignerait.
		$eNotebook = new Notebook(['structure' => $eStructureOther, 'name' => 'Ailleurs']);
		NotebookLib::create($eNotebook);

		$this->assertEquals(404, $this->callApi('GET', 'notebook/{id}', get: ['id' => $eNotebook['id']])['status'], 'il ne se lit pas');
		$this->assertEquals(404, $this->callApi('PUT', 'notebook/{id}', body: ['name' => 'Intrusion'], get: ['id' => $eNotebook['id']])['status'], 'ni ne s\'écrit');
		$this->assertEquals(404, $this->callApi('DELETE', 'notebook/{id}', get: ['id' => $eNotebook['id']])['status'], 'ni ne se supprime');
		$this->assertFalse(in_array($eNotebook['id'], array_column($this->callApi('GET', 'notebookList', get: ['limit' => 500])['body']['list'], 'id')), 'ni ne se liste');

		$this->assertEquals('Ailleurs', Notebook::model()->select('name')->whereId($eNotebook['id'])->get()['name'], 'alors qu\'il est bien en base, intact');

	}

}
?>
