<?php
namespace structure;

/**
 * Sur le bac à sable, une structure ne nait que par le canal de la production : un compte connecté n'en crée pas
 * sur place (`StructureSetting::$createOpen`, décidé le 2026-11-17).
 *
 * `Structure::acceptCreate()` porte la règle, et `ModulePage` l'interroge pour chaque formulaire et chaque envoi de
 * création (`create()` et `doCreate()`, framework/core/Module.php). Le réglage est posé par main/Lime.s.php au
 * démarrage du bac à sable : le test le ferme lui-même, puis joue l'envoi d'une création par un compte connecté.
 *
 * La duplication d'une structure dans un groupe en crée une aussi : `Structure::acceptDuplicate()` lit le même
 * réglage, et la page du groupe valide la paire pour son panneau comme pour son envoi. Les deux autres créations
 * par Lib se ferment dans leur package, et y sont éprouvées (`training/CreateClosed`, `quotation/CreateClosed`).
 *
 * Non joué ici : l'envoi ouvert, qui créerait une structure et sa base, et le démarrage sous l'environnement du
 * bac à sable. `StructureLib::create()` reste ouverte : c'est elle que le canal de la production appellera.
 *
 * Lancement : dev/test package=structure file=CreateClosed
 */
class CreateClosedTest extends \dev\ApiTest {

	private bool $createOpenInitial;

	protected function getTransactionModel(): \ModuleModel {
		return Structure::model();
	}

	public function setUp(): void {

		$this->createOpenInitial = StructureSetting::$createOpen;

		parent::setUp();

	}

	public function tearDown(): void {

		\user\ConnectionLib::setOnline(new \user\User());

		parent::tearDown();

		StructureSetting::$createOpen = $this->createOpenInitial;

	}

	public function testDevKeepsCreationOpen(): void {

		$this->assertEquals(ENV_DEV, LIME_ENV, 'le test tourne en dev');
		$this->assertEquals(TRUE, StructureSetting::$createOpen, 'hors du bac à sable, un compte crée sa structure');

	}

	public function testAcceptCreateFollowsTheSetting(): void {

		$eStructure = new Structure(['type' => Structure::PRODUCER, 'owner' => $this->getAdmin()]);

		$this->assertEquals(TRUE, $eStructure->acceptCreate(), 'témoin : ouvert, la création est acceptée');

		StructureSetting::$createOpen = FALSE;

		$this->assertEquals(FALSE, $eStructure->acceptCreate(), 'fermé, elle est refusée');
		$this->assertEquals(FALSE, $eStructure->assertCreate(), 'et l\'accueil, qui lit assertCreate(), ne la propose plus');

	}

	public function testClosedRouteCreatesNothing(): void {

		$eUser = $this->getAdmin();
		\user\ConnectionLib::setOnline($eUser);

		$count = Structure::model()->count();

		StructureSetting::$createOpen = FALSE;

		$action = $this->callCreate(['type' => Structure::PRODUCER, 'name' => 'zzTest structure sur place']);

		$this->assertEquals(\NotExpectedAction::class, $action, 'l\'envoi de la création est refusé avant de construire la structure');
		$this->assertEquals($count, Structure::model()->count(), 'aucune structure n\'est écrite');

	}

	public function testAcceptDuplicateFollowsTheSetting(): void {

		$eStructureCommunity = new Structure(['type' => Structure::COMMUNITY]);
		$eStructureProducer = new Structure(['type' => Structure::PRODUCER]);

		$this->assertEquals(TRUE, $eStructureCommunity->acceptDuplicate(), 'témoin : ouvert, un groupe duplique');
		$this->assertEquals(FALSE, $eStructureProducer->acceptDuplicate(), 'témoin : ouvert, un producteur ne duplique pas');

		StructureSetting::$createOpen = FALSE;

		$this->assertEquals(FALSE, $eStructureCommunity->acceptDuplicate(), 'fermé, un groupe ne duplique plus');

	}

	/**
	 * L'administrateur du groupe G7 du décor a le droit de dupliquer : seul l'état du réglage départage les deux envois.
	 * La structure postée n'existe pas, donc l'envoi ouvert s'arrête à sa lecture, sans rien créer.
	 */
	public function testClosedDuplicateRouteCreatesNothing(): void {

		$eUser = \user\UserLib::getByEmail('decor.g7.admin@example.org');

		if($this->assertDecorPresent($eUser->notEmpty(), 'le compte administrateur du groupe G7 du décor') === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($eUser);

		$count = Structure::model()->count();
		$post = ['structure' => 0, 'name' => 'zzTest duplication sur place', 'copyProduction' => 1];

		foreach(['duplicateStructure', 'doDuplicateStructure'] as $page) {

			StructureSetting::$createOpen = TRUE;

			$this->assertEquals(\NotExistsAction::class, $this->callPage('structure/community:'.$page, ['id' => FixtureLib::G7, 'structure' => 0], $post), 'témoin '.$page.' : ouvert, la porte est passée et l\'envoi s\'arrête à la structure à copier, introuvable');

			StructureSetting::$createOpen = FALSE;

			$this->assertEquals(\NotExpectedAction::class, $this->callPage('structure/community:'.$page, ['id' => FixtureLib::G7, 'structure' => 0], $post), $page.' : fermé, refusé avant de lire la structure à copier');

		}

		$this->assertEquals($count, Structure::model()->count(), 'aucune structure n\'est écrite');

	}

	/** L'envoi de `structure/structure:doCreate`, joué comme `HttpRoute` le résout. Rend la classe de l'action levée. */
	private function callCreate(array $post): string {
		return $this->callPage('structure/structure:doCreate', [], $post);
	}

	/**
	 * Une page jouée comme `HttpRoute` la résout, en GET quand son nom ne commence pas par `do`. Rend la classe de
	 * l'action levée.
	 */
	private function callPage(string $page, array $get, array $post): string {

		$method = str_starts_with(substr($page, strpos($page, ':') + 1), 'do') ? 'POST' : 'GET';

		if($method === 'GET') {
			$post = [];
		}

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, $method);

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = [$get, $post, $get + $post];

		try {
			// Le compte connecté, que `PageLib::common()` pose pour toute page
			$data = new \stdClass();
			$data->eUserOnline = \user\ConnectionLib::getOnline();

			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, $page), $data);
			return 'aucune action';
		} catch(\Action $action) {
			return get_class($action);
		} finally {
			$requestMethod->setValue(NULL, $requestMethodInitial);
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
		}

	}

}
?>
