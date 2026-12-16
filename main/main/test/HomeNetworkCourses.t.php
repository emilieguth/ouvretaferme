<?php
namespace main;

require_once \Package::getPath('learning').'/test/LearningDateFixture.t.php';

/**
 * La tuile des formations de ses réseaux sur l'accueil connecté (lot G202) : la page prépare pour un membre
 * hors de l'équipe les formations publiées de son réseau, trois au plus, la date la plus proche d'abord, et
 * rien pour l'équipe du réseau, pour un compte hors du réseau ni pour une formation en brouillon. La vue se
 * rend ensuite sur ce que la page a préparé, sans que le test lise son markup.
 *
 * Le décor est celui de `LearningDateFixture.t.php` : le lecteur fictif, membre de la ferme rattachée, entre
 * dans le réseau G3 sous le rôle `member`, qui n'est pas de l'équipe ; l'administrateur du décor y est
 * conseiller, donc de l'équipe.
 *
 * Lancement : dev/test package=main file=HomeNetworkCourses
 */
class HomeNetworkCoursesTest extends \learning\LearningDateFixtureTest {

	private \user\User $eUserInitial;

	public function init(): void {
		parent::init();
		$this->eUserInitial = \user\ConnectionLib::getOnline();
	}

	public function finalize(): void {
		\user\ConnectionLib::setOnline($this->eUserInitial);
		parent::finalize();
	}

	public function testMember(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourseOnline, $eCourseSooner, $eCourseLater, $eCourseLatest] = $this->seedCourses();

		$data = $this->execute($this->eUserReader);

		$this->assertEquals([$eCourseSooner['id'], $eCourseLater['id'], $eCourseLatest['id']], $data->cCourseNetwork->getIds(), 'trois au plus, la date la plus proche d\'abord, l\'en ligne laissée de côté');
		$this->assertEquals(1, $data->networksHome, 'un seul réseau : la tuile prend son nom');

		$this->assertFalse(in_array($eCourseOnline['id'], $data->cCourseNetwork->getIds(), TRUE));

	}

	public function testDraft(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eCourseSooner, $eCourseLater, $eCourseLatest] = $this->seedCourses();

		$eCourseDraft = $this->createCourse($this->eStructureNetwork, \learning\Course::DRAFT, \learning\Course::PRIVATE, type: \learning\Course::ONSITE);
		$this->createDate($eCourseDraft, 1);

		$this->assertEquals([$eCourseSooner['id'], $eCourseLater['id'], $eCourseLatest['id']], $this->execute($this->eUserReader)->cCourseNetwork->getIds(), 'la formation en brouillon ne prend pas la première place');

	}

	public function testNobody(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->seedCourses();

		$dataTeam = $this->execute($this->eUserAdmin);

		$this->assertEquals([], $dataTeam->cCourseNetwork->getIds(), 'l\'équipe du réseau écrit ses formations, l\'accueil ne les lui propose pas');
		$this->assertEquals(0, $dataTeam->networksHome);

		$eUserOutside = $this->createUser('zztest.g202.hors-reseau@example.org');

		$this->assertEquals([], $this->execute($eUserOutside)->cCourseNetwork->getIds(), 'un compte hors du réseau : rien');

	}

	/**
	 * Le lecteur membre du réseau, une formation en ligne et trois datées de dates différentes.
	 */
	private function seedCourses(): array {

		$eCourseOnline = $this->seed();

		$this->join($this->eUserReader, $this->eStructureNetwork, 'member');

		$cCourse = [$eCourseOnline];

		foreach([5, 20, 30] as $offset) {
			$eCourse = $this->createCourse($this->eStructureNetwork, \learning\Course::PUBLISHED, \learning\Course::PRIVATE, type: \learning\Course::ONSITE);
			$this->createDate($eCourse, $offset);
			$cCourse[] = $eCourse;
		}

		return $cCourse;

	}

	/** L'accueil du compte, exécuté puis rendu : ce que la page a préparé */
	private function execute(\user\User $eUser): \stdClass {

		\learning\ShareLib::forgetNetworkCourses();
		$this->forgetMemoization();

		$eUser = \user\UserLib::getById($eUser['id']);
		\user\ConnectionLib::setOnline($eUser);

		$data = new \stdClass();
		$data->eUserOnline = $eUser;
		$data->isLogged = TRUE;
		$data->userDeletedAt = NULL;
		$data->ccStructureUser = \structure\StructureLib::getByUser($eUser, withFeature: TRUE, index: ['type', 'id'], structures: \structure\MemberLib::getStructureIdsByUser($eUser));
		$data->nStructureUser = $data->ccStructureUser->countByDepth();
		// La communauté reste fermée : l'encart des formations de Ouvretaferme garde sa forme de cartes.
		$data->hasCommunityHome = FALSE;
		$data->eUserOnline['eUserAvatar'] = \user\UserAvatarLib::getByUser($data->eUserOnline);

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'GET');

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, 'index'), $data);
			throw new \Exception('l\'accueil n\'a levé aucune vue');
		} catch(\ViewAction $action) {
			// La vue que la page lève, rendue plus bas.
		} finally {
			$requestMethod->setValue(NULL, $requestMethodInitial);
		}

		require_once \Package::getFileFromUri('main/index', 'view');

		$view = \View::get('logged', $action);
		$template = new \ReflectionMethod(\View::class, 'getTemplate')->invoke($view);
		$template->setData($data);

		ob_start();
		new \ReflectionProperty(\View::class, 'callback')->getValue($view)->call($view, $data, $template);
		ob_end_clean();

		return $data;

	}

}
?>
