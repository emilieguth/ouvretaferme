<?php
namespace structure;

/**
 * Les rubriques « Profil » et « Administrer » d'un groupe et leurs pages : tout membre ouvre son profil
 * et y trouve sa participation, seul l'administrateur administre le groupe, et les écritures restent
 * à l'administrateur. Ce que les pages montrent se regarde dans Chrome.
 *
 * Sur le décor de `FixtureLib` : G3 compte deux producteurs sans administration (`decor.f1.admin`,
 * `decor.f2.admin`), G4 est administré par `decor.c.admin`, qui administre aussi la ferme F6, et
 * `decor.c.lecteur` n'est pas membre de G3. `decor.f1.planning` est membre de la ferme F1 sans l'administrer.
 *
 * Lancement : dev/test package=structure file=CommunityMenu
 */
class CommunityMenuTest extends \dev\TransactionTest {

	const EMAIL_MEMBER = 'decor.f1.admin@example.org';
	const EMAIL_ADMIN = 'decor.c.admin@example.org';
	const EMAIL_OTHER = 'decor.c.lecteur@example.org';
	const EMAIL_PLANNING = 'decor.f1.planning@example.org';

	private \user\User $eUserInitial;

	public function init(): void {
		$this->eUserInitial = \user\ConnectionLib::getOnline();
	}

	protected function getTransactionModel(): \ModuleModel {
		return Structure::model();
	}

	public function setUp(): void {
		parent::setUp();
		$this->forgetMemoized();
	}

	public function tearDown(): void {
		parent::tearDown();
		\user\ConnectionLib::setOnline($this->eUserInitial);
		$this->forgetMemoized();
	}

	public function testNavItems(): void {

		if($this->assertDecor() === FALSE) {
			return;
		}

		$this->connect(self::EMAIL_MEMBER);
		$eStructure = $this->getStructure(FixtureLib::G3);
		$items = new StructureNetworkUi()->getNavItems($eStructure, FALSE);

		$this->assertFalse($eStructure->canManage(), 'un producteur de G3 ne l\'administre pas');
		$this->assertTrue(array_key_exists('profile', $items), 'la rubrique Profil est posée pour un membre qui n\'administre pas');
		$this->assertEquals(StructureUi::urlCommunityProfile($eStructure), $items['profile']['href'], 'la rubrique mène à la page du profil');
		$this->assertFalse(array_key_exists('settings', $items), 'un membre qui n\'administre pas n\'a pas la rubrique Administrer');

		$this->connect(self::EMAIL_ADMIN);
		$eStructure = $this->getStructure(FixtureLib::G4);
		$items = new StructureNetworkUi()->getNavItems($eStructure, FALSE);

		$this->assertTrue(array_key_exists('profile', $items), 'l\'administrateur a son profil');
		$this->assertTrue(array_key_exists('settings', $items), 'l\'administrateur a la rubrique Administrer');
		$this->assertEquals(StructureUi::urlStructureGeneral($eStructure), $items['settings']['href'], 'la rubrique mène à la page d\'administration');
		$this->assertFalse(array_key_exists('structures', $items), 'les fermes des membres n\'ont plus de rubrique');

		$this->connect(self::EMAIL_OTHER);
		$items = new StructureNetworkUi()->getNavItems($this->getStructure(FixtureLib::G3), FALSE);

		$this->assertFalse(array_key_exists('profile', $items), 'qui n\'est pas membre n\'a pas le profil');
		$this->assertFalse(array_key_exists('settings', $items), 'ni la rubrique Administrer');

	}

	/**
	 * Un groupe de formation garde la rubrique des fermes de ses étudiants, nommée selon qui regarde,
	 * Membres n'y porte pas de carte, et un seul onglet Paramétrage mène l'administrateur à
	 * l'administration et l'étudiant à son profil (décidé le 2026-11-15).
	 */
	public function testNavItemsEducation(): void {

		$gaps = FixtureLib::check([FixtureLib::G2]);

		if($this->assertDecorPresent($gaps === [], 'le groupe de formation G2 du décor ('.implode(' ; ', $gaps).')') === FALSE) {
			return;
		}

		$this->connect('decor.g2.enseignant@example.org');
		$eStructure = $this->getStructure(FixtureLib::G2);

		if($this->assertDecorPresent($eStructure->acceptCommunityFeature('hasCommunitySections'), 'G2 a ses promotions allumées') === FALSE) {
			return;
		}

		$items = new StructureEducationUi()->getNavItems($eStructure, FALSE);

		$this->assertEquals(['home', 'members', 'structures', 'schools'], array_slice(array_keys($items), 0, 4), 'les fermes des étudiants suivent Membres, avant les fermes école');
		$this->assertEquals(StructureUi::urlCommunityFarms($eStructure), $items['structures']['href'], 'la rubrique mène à l\'écran des fermes');
		$this->assertEquals(StructureEducationUi::getText($eStructure, 'farms'), $items['structures']['label'], 'l\'équipe lit les fermes des étudiants');
		$this->assertEquals('', new StructureEducationUi()->getMembersTabs($eStructure, 'list'), 'Membres n\'a pas d\'onglet Carte');
		$this->assertFalse(array_key_exists('profile', $items), 'le profil n\'a pas de rubrique à lui');
		$this->assertEquals(StructureUi::urlStructureGeneral($eStructure), $items['settings']['href'], 'Paramétrage mène l\'administrateur à l\'administration');
		$this->assertEquals('settings', array_key_last($items), 'Paramétrage vient en dernier');
		$this->assertEquals(\ViewAction::class, $this->execute('GET', '/groupe/'.FixtureLib::G2.'/profil', [], 'decor.g2.enseignant@example.org'), 'l\'administrateur garde sa participation, que la bande d\'Administrer ouvre');

		$this->connect('decor.g2.eleve@example.org');
		$eStructure = $this->getStructure(FixtureLib::G2);
		$items = new StructureEducationUi()->getNavItems($eStructure, FALSE);

		$this->assertEquals(StructureEducationUi::getText($eStructure, 'farmsMember'), $items['structures']['label'], 'un étudiant lit les fermes du groupe');
		$this->assertFalse($eStructure->canManage(), 'un étudiant n\'administre pas le groupe');
		$this->assertFalse(array_key_exists('profile', $items), 'ni profil à part pour l\'étudiant');
		$this->assertEquals(StructureUi::urlCommunityProfile($eStructure), $items['settings']['href'], 'Paramétrage mène l\'étudiant à son profil');

	}

	public function testRoute(): void {

		if($this->assertDecor() === FALSE) {
			return;
		}

		$this->assertEquals(\ViewAction::class, $this->execute('GET', '/groupe/'.FixtureLib::G3.'/profil', [], self::EMAIL_MEMBER), 'un membre qui n\'administre pas ouvre son profil');
		$this->assertEquals(\NotAllowedAction::class, $this->execute('GET', '/groupe/'.FixtureLib::G3.'/profil', [], self::EMAIL_OTHER), 'qui n\'est pas membre n\'a pas de profil');

		$this->assertEquals(\NotAllowedAction::class, $this->execute('GET', 'structure/structure:update', ['id' => FixtureLib::G3], self::EMAIL_MEMBER), 'un membre qui n\'administre pas n\'ouvre pas l\'administration');

		$dataView = new \stdClass();
		$this->assertEquals(\ViewAction::class, $this->execute('GET', 'structure/structure:update', ['id' => FixtureLib::G4], self::EMAIL_ADMIN, $dataView), 'l\'administrateur reçoit la page');
		$this->assertTrue($dataView->e->offsetExists('shareCounts'), 'le compte des partages se prépare pour l\'administrateur');

		$this->assertEquals(\NotAllowedAction::class, $this->execute('GET', 'structure/structure:update', ['id' => FixtureLib::G3], self::EMAIL_OTHER), 'qui n\'est pas membre est refusé');
		$this->assertEquals(\NotAllowedAction::class, $this->execute('GET', 'structure/structure:update', ['id' => FixtureLib::F1], self::EMAIL_PLANNING), 'le paramétrage d\'une ferme reste refusé à son membre qui ne l\'administre pas');

		$this->assertEquals(\NotAllowedAction::class, $this->execute('POST', 'structure/structure:doUpdate', ['id' => FixtureLib::G3, 'name' => 'Nom forgé'], self::EMAIL_MEMBER), 'un membre qui n\'administre pas ne modifie pas le profil');
		$this->assertEquals(\NotAllowedAction::class, $this->execute('POST', 'structure/community:doUpdateRules', ['id' => FixtureLib::G3, 'rules' => 'Règles forgées'], self::EMAIL_MEMBER), 'ni les règles');
		$this->assertEquals(\NotAllowedAction::class, $this->execute('POST', 'structure/community:doUpdateFeature', ['id' => FixtureLib::G3, 'feature' => 'hasCommunitySections', 'value' => 1], self::EMAIL_MEMBER), 'ni les fonctionnalités');

	}

	public function testUrlSharing(): void {

		if($this->assertDecor() === FALSE) {
			return;
		}

		$this->assertEquals(StructureUi::urlStructureGeneral($this->getStructure(FixtureLib::G4)).'&tab=structure-sharing', StructureUi::urlSharing($this->getStructure(FixtureLib::G4)), 'le partage d\'un groupe se vise par son onglet');

	}

	/**
	 * Aucun `match` de `getText()` n'a de défaut : une clé absente d'un type de groupe lèverait sur sa page.
	 */
	public function testTexts(): void {

		foreach([Structure::NETWORK, Structure::EDUCATION, Structure::ACCOUNTING] as $communityType) {

			$eStructure = new Structure(['type' => Structure::COMMUNITY, 'communityType' => $communityType]);
			$class = StructureUi::getClass($eStructure);

			foreach(['leave', 'leaveLastAdmin', 'leaveFarms', 'leaveMine', 'leaveAccess', 'profile', 'rules'] as $text) {
				$this->assertTrue($class::getText($eStructure, $text) !== '', $communityType.' nomme '.$text);
			}

		}

	}

	private function assertDecor(): bool {

		$gaps = FixtureLib::check([FixtureLib::G3, FixtureLib::G4, FixtureLib::F1, FixtureLib::F6]);

		return $this->assertDecorPresent($gaps === [], 'les structures G3, G4, F1 et F6 du décor ('.implode(' ; ', $gaps).')');

	}

	private function connect(string $email): void {
		\user\ConnectionLib::setOnline(\user\User::model()->select(\user\User::getSelection())->whereEmail($email)->get());
		$this->forgetMemoized();
	}

	private function getStructure(int $id): Structure {

		return Structure::model()
			->select(Structure::getSelection())
			->whereId($id)
			->get();

	}

	/** Le membre en ligne et la configuration sont mémoïsés par processus : un changement de lecteur doit les relire. */
	private function forgetMemoized(): void {

		foreach([Structure::class, ConfigurationLib::class, FeatureLib::class, MemberLib::class, AffiliationLib::class] as $class) {

			foreach(new \ReflectionClass($class)->getProperties(\ReflectionProperty::IS_STATIC) as $property) {

				if($property->getDeclaringClass()->getName() === $class and $property->hasDefaultValue()) {
					$property->setValue(NULL, $property->getDefaultValue());
				}

			}

		}

	}

	private function execute(string $method, string $path, array $input, string $email, \stdClass &$dataView = new \stdClass()): string {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$this->connect($email);

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, $method);

		$input = array_map(fn($value) => (string)$value, $input);

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];

		if($method === 'GET') {
			[$_GET, $_POST] = [$input, []];
		} else {
			[$_GET, $_POST] = [[], $input];
		}
		$_REQUEST = $input;

		$data = new \stdClass();
		$data->eUserOnline = \user\ConnectionLib::getOnline();

		// Une adresse se résout par le routeur, comme la sert le navigateur ; une page se cite par son nom.
		$pages = str_starts_with($path, '/') ?
			\Route::getCompatiblePages(ltrim($path, '/')) :
			new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, $path);

		try {
			\Page::execute($pages, $data);
			return 'aucune action';
		} catch(\ViewAction $action) {
			$dataView = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);
			return \ViewAction::class;
		} catch(\Action $action) {
			return get_class($action);
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
		}

	}

}
?>
