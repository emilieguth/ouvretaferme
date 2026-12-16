<?php
namespace learning;

require_once __DIR__.'/LearningNetworkFixture.t.php';

/**
 * L'onglet « Formations » d'un membre du réseau (choix 1 A du lot glacons-parcours) : il y lit les
 * formations que le réseau lui montre, publiées, sans annonce (lot G202), les cartes de « Mes
 * formations ». L'équipe garde
 * son tableau, et le reste de l'onglet (avis, encadrants) lui reste réservé.
 *
 * Le décor est celui de `LearningNetworkFixture.t.php` : le lecteur fictif, membre de la ferme
 * rattachée, entre aussi dans le réseau sous le rôle `member`, qui n'est pas de l'équipe.
 */
class CommunityMemberTest extends LearningDateFixtureTest {

	/**
	 * Le drapeau de l'onglet se lève dès que le réseau publie une formation, sans partage, et ne se
	 * lève pas sur un brouillon.
	 */
	public function testHasShared(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$this->join($this->eUserReader, $this->eStructureNetwork, 'member');
		$this->createCourse($this->eStructureNetwork, Course::DRAFT, Course::PRIVATE);

		$this->assertFalse(ShareLib::hasNetworkByUser($this->eUserReader, $this->eStructureNetwork), 'un brouillon, pas d\'onglet');

		$this->createCourse($this->eStructureNetwork, Course::PUBLISHED, Course::PRIVATE);
		ShareLib::forgetNetworkCourses();

		$this->assertTrue(ShareLib::hasNetworkByUser($this->eUserReader, $this->eStructureNetwork), 'publiée sans partage, l\'onglet paraît');
		$this->assertFalse(ShareLib::hasNetworkByUser($this->eUserReader, $this->getCommunity(self::COMMUNITY_EDUCATION)), 'pas dans un autre groupe');

	}

	/**
	 * L'onglet du membre suit le drapeau que pose `Lime.s.php` par `ShareLib::hasNetworkByUser()`.
	 */
	public function testTab(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->seedMember();

		$this->actAs($this->eUserReader);

		$eStructure = \structure\StructureLib::getById($this->eStructureNetwork['id']);
		$this->assertFalse(array_key_exists('learning', new \structure\StructureNetworkUi()->getNavItems($eStructure, FALSE)), 'rien de partagé, pas de rubrique');
		$this->assertTrue(array_key_exists('learning', new \structure\StructureNetworkUi()->getNavItems($eStructure, TRUE)), 'une formation partagée, la rubrique');

		$this->actAs($this->eUserAdmin);

	}

	/**
	 * Le membre lit les cartes des formations publiées du réseau, filtrables par type, sans
	 * qu'aucune lui soit annoncée ; sans formation publiée, l'onglet n'existe pas pour lui.
	 */
	public function testPage(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);
		$this->join($this->eUserReader, $this->eStructureNetwork, 'member');
		$this->actAs($this->eUserReader);

		$this->assertEquals(\NotAllowedAction::class, $this->executeView('groupe/'.$this->eStructureNetwork['id'].'/formations', []), 'rien de publié, refusé');

		$this->actAs($this->eUserAdmin);
		$eCourse = $this->createCourse($this->eStructureNetwork, Course::PUBLISHED, Course::PRIVATE);
		ShareLib::forgetNetworkCourses();
		$this->actAs($this->eUserReader);

		$data = $this->executeView('groupe/'.$this->eStructureNetwork['id'].'/formations', []);

		$this->assertTrue($data instanceof \stdClass, 'le membre entre : '.(is_string($data) ? $data : 'vue'));
		$this->assertEquals([$eCourse['id']], $data->cCourseShown->getIds(), 'sa formation publiée, jamais annoncée');
		$this->assertTrue($data->cCourse->empty(), 'et non le tableau de l\'équipe');

		$html = new CatalogUi()->getCommunityMember($data->eStructure, $data->cCourseShown, $data->types, $data->type);

		$this->assertTrue($html !== '', 'les cartes de Mes formations se rendent');

		$data = $this->executeView('groupe/'.$this->eStructureNetwork['id'].'/formations', ['type' => Course::ONSITE]);

		$this->assertTrue($data->cCourseShown->empty(), 'le filtre par type réduit les cartes');

		foreach(['groupe/'.$this->eStructureNetwork['id'].'/formations/encadrants', 'groupe/'.$this->eStructureNetwork['id'].'/formations/avis'] as $path) {
			$this->assertEquals(\NotAllowedAction::class, $this->executeView($path, []), $path.' reste à l\'équipe');
		}

	}

	/**
	 * Une carte par formation publiée : celle où il est inscrit porte son avancement, les autres
	 * l'inscription, ou la demande quand elle attend ; un brouillon n'y paraît pas.
	 */
	public function testCards(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourseEnrolled = $this->seedMember();
		$eLesson = $this->createLesson($this->createChapter($eCourseEnrolled, 'zzTest module'), 'zzTest leçon', 10);
		$this->createLesson($this->createChapter($eCourseEnrolled, 'zzTest module 2'), 'zzTest leçon 2', 10);

		$eCourseProposed = $this->createCourse($this->eStructureNetwork, Course::PUBLISHED, Course::PRIVATE);
		$eCourseRequested = $this->createCourse($this->eStructureNetwork, Course::PUBLISHED, Course::PRIVATE);
		// En brouillon : elle ne doit pas paraître.
		$this->createCourse($this->eStructureNetwork, Course::DRAFT, Course::PRIVATE);

		$eEnrollment = $this->enrollReader($eCourseEnrolled);
		ProgressLib::done($eEnrollment, $eLesson);

		// Une demande écrite telle que la pose l'inscription d'un réseau qui confirme : `build()` n'y
		// jugerait que la structure du compte, que le test laisse vide, et `EnrollmentLib::create()`
		// n'écrit qu'une inscription confirmée.
		$eEnrollmentRequested = new Enrollment([
			'user' => $this->eUserReader,
			'course' => $eCourseRequested,
			'structure' => new \structure\Structure(),
			'status' => Enrollment::REQUESTED,
			'fundingRequested' => TRUE,
			'confirmedAt' => NULL
		]);

		Enrollment::model()->insert($eEnrollmentRequested);

		$this->actAs($this->eUserReader);

		$data = $this->executeView('groupe/'.$this->eStructureNetwork['id'].'/formations', []);

		$this->assertTrue($data instanceof \stdClass, 'le membre entre : '.(is_string($data) ? $data : 'vue'));

		$courses = $data->cCourseShown->getIds();
		sort($courses);

		$this->assertEquals([$eCourseEnrolled['id'], $eCourseProposed['id'], $eCourseRequested['id']], $courses, 'les trois formations publiées, pas le brouillon');

		$cards = [];
		$cCourse = $data->cCourseShown;

		foreach($cCourse as $eCourse) {
			$cards[$eCourse['id']] = new CourseUi()->getCard($eCourse, TRUE, FALSE, withAuthor: FALSE, proposed: $eCourse['proposed']);
		}

		$this->assertFalse($cCourse[$eCourseEnrolled['id']]['proposed'], 'inscrit, son avancement plutôt que l\'inscription');
		$this->assertTrue($cCourse[$eCourseProposed['id']]['proposed'] and $cCourse[$eCourseProposed['id']]['eEnrollmentRequest']->empty(), 'non inscrit, l\'inscription');
		$this->assertTrue($cCourse[$eCourseRequested['id']]['proposed'] and $cCourse[$eCourseRequested['id']]['eEnrollmentRequest']->notEmpty(), 'demande en attente, la demande plutôt que l\'inscription');
		$this->assertTrue(str_contains($cards[$eCourseProposed['id']], 'href="'.CourseUi::url($eCourseProposed, ['enroll' => 1]).'"'), 'non inscrit, la carte ouvre le panneau d\'inscription sur la fiche');
		$this->assertTrue(str_contains($cards[$eCourseRequested['id']], 'href="'.CourseUi::url($eCourseRequested).'"'), 'demande en attente, la fiche sans panneau');

	}

	/**
	 * Une formation datée se dit par la place du membre à l'une de ses dates : confirmée, la carte
	 * porte son avancement comme une inscription ; demandée, la demande.
	 */
	public function testCardsDated(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourseConfirmed] = $this->seedCourse(quiz: FALSE);
		[$eCourseRequested] = $this->seedCourse(quiz: FALSE, first: FALSE);

		$this->join($this->eUserReader, $this->eStructureNetwork, 'member');

		$this->enrollConfirmed($this->createDate($eCourseConfirmed, 5), $this->eUserReader);
		$this->enrollRequested($this->createDate($eCourseRequested, 5), $this->eUserReader);

		$this->actAs($this->eUserReader);

		$data = $this->executeView('groupe/'.$this->eStructureNetwork['id'].'/formations', []);

		$this->assertTrue($data instanceof \stdClass, 'le membre entre : '.(is_string($data) ? $data : 'vue'));

		$cCourse = $data->cCourseShown;

		$courses = $cCourse->getIds();
		sort($courses);

		$this->assertEquals([$eCourseConfirmed['id'], $eCourseRequested['id']], $courses, 'les deux formations datées');

		$this->assertFalse($cCourse[$eCourseConfirmed['id']]['proposed'], 'place confirmée, son avancement plutôt que l\'inscription');
		$this->assertTrue($cCourse[$eCourseRequested['id']]['proposed'] and $cCourse[$eCourseRequested['id']]['eDateEnrollmentRequest']->notEmpty(), 'place demandée, la demande plutôt que l\'inscription');

	}

	/**
	 * L'équipe garde son tableau.
	 */
	public function testStaff(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourse = $this->seedMember();

		$data = $this->executeView('groupe/'.$this->eStructureNetwork['id'].'/formations', []);

		$this->assertTrue($data instanceof \stdClass, 'l\'équipe entre');
		$this->assertTrue($data->cCourse->offsetExists($eCourse['id']), 'et lit le tableau des formations du réseau');
		$this->assertTrue($data->cCourseMember->empty(), 'sans les cartes du membre');

	}

	private function seedMember(): Course {

		$eCourse = $this->seed();

		$this->join($this->eUserReader, $this->eStructureNetwork, 'member');

		return $eCourse;

	}

}
?>
