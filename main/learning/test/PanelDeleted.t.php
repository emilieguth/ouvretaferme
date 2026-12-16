<?php
namespace learning;

require_once __DIR__.'/LearningReviewFixture.t.php';

/**
 * Où mène la suppression faite depuis un panneau ouvert par son adresse : un module, un encadrant
 * d'une formation, la fiche d'un encadrant, un avis et une question d'inscription.
 *
 * Ouvert par son adresse, un panneau est la page : un `ReloadAction` le redemande à son adresse
 * (`renderRedirect()`, `framework/util/static/js/ajax.js`), celle d'un élément qui n'existe plus,
 * et la page d'erreur remplaçait l'écran. Ce qui s'y prouve, pour chaque panneau :
 * 1. la lecture ne pose l'origine qu'en page entière, le panneau ouvert par-dessus un écran n'en
 *    poste aucune ;
 * 2. la suppression qui poste l'origine mène à l'écran d'où le panneau s'ouvre, avec son succès,
 *    celle qui n'en poste pas recharge l'écran dessous comme avant, et une origine qui n'est pas
 *    celle du panneau ne mène nulle part ;
 * 3. l'adresse du panneau supprimé, celle que le rechargement redemandait, garde son refus ;
 * 4. l'enregistrement qui poste l'origine rouvre l'adresse du panneau, dont la lecture la repose pour
 *    la suppression qui suit, celui qui n'en poste pas recharge l'écran dessous comme avant.
 *
 * Les adresses attendues s'écrivent à la main : un test qui reprend la fonction qu'il juge reste vert
 * quand elle change.
 *
 * Décor : `LearningReviewFixtureTest`, le réseau G3 dont le compte `USER_ADMIN` est conseiller, des
 * personnes fictives en `example.org`, tout écrit dans la transaction du test.
 *
 * Lancement : dev/test package=learning file=PanelDeleted
 */
class PanelDeletedTest extends LearningReviewFixtureTest {

	public function testChapter(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$eCourse = $this->createCourse($this->eStructureNetwork, Course::PUBLISHED, Course::PRIVATE);
		$eChapterPage = $this->createChapter($eCourse, 'zzTest module page');
		$eChapterPanel = $this->createChapter($eCourse, 'zzTest module panneau');

		$path = 'learning/chapter:update';

		$this->assertEquals('lessons', $this->readOrigin($path, ['id' => $eChapterPage['id']], 'http'), 'la page entière ne nomme pas les leçons de l\'éditeur');
		$this->assertEquals('', $this->readOrigin($path, ['id' => $eChapterPage['id']], 'ajax'), 'le panneau poste une origine');

		$this->assertUpdateKeepsOrigin('chapter', ['id' => (string)$eChapterPage['id'], 'name' => 'zzTest module page', 'summary' => ''], 'lessons', 'staff', 'learning\Chapter::updated');

		$this->assertEquals([\ReloadAction::class, NULL], $this->writeOutcome('learning/chapter:doDelete', ['id' => (string)$eChapterPanel['id'], 'origin' => 'staff']), 'l\'origine d\'un autre panneau mène quelque part');
		$this->assertTrue($this->getChapter($eChapterPanel['id'])->empty(), 'la suppression en panneau n\'est pas écrite');

		$this->assertEquals(
			[\RedirectAction::class, '/formation/'.$eCourse['id'].'/edition?tab=lessons&success=learning\Chapter::deleted'],
			$this->writeOutcome('learning/chapter:doDelete', ['id' => (string)$eChapterPage['id'], 'origin' => 'lessons']),
			'la suppression en page entière ne mène pas aux leçons de l\'éditeur avec le succès'
		);

		$this->assertTrue($this->getChapter($eChapterPage['id'])->empty(), 'la suppression en page entière n\'est pas écrite');
		$this->assertEquals([\NotExistsAction::class, NULL], $this->readOutcome($path, ['id' => $eChapterPage['id']], 'ajax'), 'l\'adresse du module supprimé s\'ouvre');

	}

	public function testStaff(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$eCourse = $this->createCourse($this->eStructureNetwork, Course::DRAFT, Course::PRIVATE);
		$eStaffPage = $this->createStaff($eCourse, 'zzTest Ada Martin', 'ada@example.org');
		$eStaffPanel = $this->createStaff($eCourse, 'zzTest Bob Martin', 'bob@example.org');

		$path = 'learning/staff:update';

		$this->assertEquals('staff', $this->readOrigin($path, ['id' => $eStaffPage['id']], 'http'), 'la page entière ne nomme pas les encadrants de l\'éditeur');
		$this->assertEquals('', $this->readOrigin($path, ['id' => $eStaffPage['id']], 'ajax'), 'le panneau poste une origine');

		$this->assertUpdateKeepsOrigin('staff', ['id' => (string)$eStaffPage['id'], 'role' => 'formatrice', 'contact' => '0'], 'staff', 'lessons', 'learning\Staff::updated');

		$this->assertEquals([\ReloadAction::class, NULL], $this->writeOutcome('learning/staff:doDelete', ['id' => (string)$eStaffPanel['id'], 'origin' => 'lessons']), 'l\'origine d\'un autre panneau mène quelque part');
		$this->assertTrue(StaffLib::getById($eStaffPanel['id'])->empty(), 'le retrait en panneau n\'est pas écrit');

		$this->assertEquals(
			[\RedirectAction::class, '/formation/'.$eCourse['id'].'/edition?tab=staff&success=learning\Staff::deleted'],
			$this->writeOutcome('learning/staff:doDelete', ['id' => (string)$eStaffPage['id'], 'origin' => 'staff']),
			'le retrait en page entière ne mène pas aux encadrants de l\'éditeur avec le succès'
		);

		$this->assertTrue(StaffLib::getById($eStaffPage['id'])->empty(), 'le retrait en page entière n\'est pas écrit');
		$this->assertEquals([\NotExistsAction::class, NULL], $this->readOutcome($path, ['id' => $eStaffPage['id']], 'ajax'), 'l\'adresse de l\'encadrant retiré s\'ouvre');

	}

	/**
	 * La fiche d'une personne du réseau mène à la liste du réseau, celle d'une personne de l'équipe
	 * Ouvretaferme à la liste de son administration.
	 */
	public function testSupervisor(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$path = 'learning/supervisor:update';

		$eSupervisorPage = $this->createSupervisor($this->eStructureNetwork, 'zzTest Ada Martin', 'ada@example.org');
		$eSupervisorPanel = $this->createSupervisor($this->eStructureNetwork, 'zzTest Bob Martin', 'bob@example.org');
		$eSupervisorTeam = $this->createSupervisor(new \structure\Structure(), 'zzTest Chloé Martin', 'chloe@example.org');

		$this->assertEquals('list', $this->readOrigin($path, ['id' => $eSupervisorPage['id']], 'http'), 'la page entière ne nomme pas la liste des encadrants');
		$this->assertEquals('', $this->readOrigin($path, ['id' => $eSupervisorPage['id']], 'ajax'), 'le panneau poste une origine');

		$this->assertUpdateKeepsOrigin('supervisor', [
			'id' => (string)$eSupervisorPage['id'],
			'name' => 'zzTest Ada Martin',
			'role' => '',
			'description' => '',
			'email' => $eSupervisorPage['email'],
			'handicap' => '0',
			'contact' => '0'
		], 'list', 'staff', 'learning\Supervisor::updated');

		$this->assertEquals([\ReloadAction::class, NULL], $this->writeOutcome('learning/supervisor:doDelete', ['id' => (string)$eSupervisorPanel['id'], 'origin' => 'staff']), 'l\'origine d\'un autre panneau mène quelque part');
		$this->assertTrue(SupervisorLib::getById($eSupervisorPanel['id'])->empty(), 'la suppression en panneau n\'est pas écrite');

		$this->assertEquals(
			[\RedirectAction::class, '/groupe/'.$this->eStructureNetwork['id'].'/formations/encadrants?success=learning\Supervisor::deleted'],
			$this->writeOutcome('learning/supervisor:doDelete', ['id' => (string)$eSupervisorPage['id'], 'origin' => 'list']),
			'la suppression en page entière ne mène pas à la liste du réseau avec le succès'
		);

		$this->assertTrue(SupervisorLib::getById($eSupervisorPage['id'])->empty(), 'la suppression en page entière n\'est pas écrite');
		$this->assertEquals([\NotExistsAction::class, NULL], $this->readOutcome($path, ['id' => $eSupervisorPage['id']], 'ajax'), 'l\'adresse de l\'encadrant supprimé s\'ouvre');

		$this->assertEquals(
			[\RedirectAction::class, '/learning/admin/encadrants?success=learning\Supervisor::deleted'],
			$this->writeOutcome('learning/supervisor:doDelete', ['id' => (string)$eSupervisorTeam['id'], 'origin' => 'list']),
			'la suppression d\'une personne de l\'équipe ne mène pas à la liste de son administration'
		);

	}

	public function testReview(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCatalog();

		$eUserPage = $this->createPerson();
		$this->followDate($eCourse, $eUserPage);
		$this->assertEquals([\ReloadAction::class, NULL], $this->writeReview($eCourse, $eUserPage, 4, 'zzTest avis page'), 'avis publié');
		$eReviewPage = $this->getReview($eCourse, $eUserPage);

		$eUserPanel = $this->createPerson();
		$this->followDate($eCourse, $eUserPanel);
		$this->assertEquals([\ReloadAction::class, NULL], $this->writeReview($eCourse, $eUserPanel, 4, 'zzTest avis panneau'), 'avis publié');
		$eReviewPanel = $this->getReview($eCourse, $eUserPanel);

		$path = 'learning/review:update';

		$this->actAs($eUserPage);

		$this->assertEquals('course', $this->readOrigin($path, ['id' => $eReviewPage['id']], 'http'), 'la page entière ne nomme pas la fiche de la formation');
		$this->assertEquals('', $this->readOrigin($path, ['id' => $eReviewPage['id']], 'ajax'), 'le panneau poste une origine');

		$this->assertUpdateKeepsOrigin('review', ['id' => (string)$eReviewPage['id'], 'rating' => '5', 'text' => 'zzTest avis page'], 'course', 'list', 'learning\Review::updated');

		$this->assertEquals(
			[\RedirectAction::class, '/formation/'.$eCourse['id'].'?success=learning\Review::deleted'],
			$this->writeOutcome('learning/review:doDelete', ['id' => (string)$eReviewPage['id'], 'origin' => 'course']),
			'le retrait en page entière ne mène pas à la fiche de la formation avec le succès'
		);

		$this->assertTrue($this->getReviewById($eReviewPage['id'])->empty(), 'le retrait en page entière n\'est pas écrit');
		$this->assertEquals([\NotExistsAction::class, NULL], $this->readOutcome($path, ['id' => $eReviewPage['id']], 'ajax'), 'l\'adresse de l\'avis retiré s\'ouvre');

		$this->actAs($eUserPanel);

		$this->assertEquals([\ReloadAction::class, NULL], $this->writeOutcome('learning/review:doDelete', ['id' => (string)$eReviewPanel['id'], 'origin' => 'list']), 'l\'origine d\'un autre panneau mène quelque part');
		$this->assertTrue($this->getReviewById($eReviewPanel['id'])->empty(), 'le retrait en panneau n\'est pas écrit');

		$this->actAs($this->eUserAdmin);

	}

	/**
	 * Une question du réseau mène à la liste du réseau, une question de formation à l'onglet de
	 * l'éditeur qui la montre : l'organisation d'une formation à dates, le détail d'une formation en
	 * ligne. Une origine postée que la page ne connaît pas est ignorée, en page entière comme en
	 * panneau.
	 */
	public function testEnrollmentQuestion(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$eCourseDated = $this->createCourse($this->eStructureNetwork, Course::PUBLISHED, Course::PRIVATE, type: Course::ONSITE);
		$eCourseOnline = $this->createCourse($this->eStructureNetwork, Course::PUBLISHED, Course::PRIVATE, type: Course::ONLINE);

		$eEnrollmentQuestionNetwork = $this->createEnrollmentQuestion(['community' => $this->eStructureNetwork['id']], 'zzTest question du réseau');
		$eEnrollmentQuestionPanel = $this->createEnrollmentQuestion(['community' => $this->eStructureNetwork['id']], 'zzTest question en panneau');
		$eEnrollmentQuestionDated = $this->createEnrollmentQuestion(['course' => $eCourseDated['id']], 'zzTest question à dates');
		$eEnrollmentQuestionOnline = $this->createEnrollmentQuestion(['course' => $eCourseOnline['id']], 'zzTest question en ligne');
		$eEnrollmentQuestionForged = $this->createEnrollmentQuestion(['course' => $eCourseDated['id']], 'zzTest question à l\'origine forgée');

		$path = 'learning/enrollmentQuestion:update';

		$this->assertEquals('list', $this->readOrigin($path, ['id' => $eEnrollmentQuestionNetwork['id']], 'http'), 'la page entière ne nomme pas la liste du réseau');
		$this->assertEquals('course', $this->readOrigin($path, ['id' => $eEnrollmentQuestionDated['id']], 'http'), 'la page entière ne nomme pas l\'éditeur de la formation');
		$this->assertEquals('course', $this->readOrigin($path, ['id' => $eEnrollmentQuestionDated['id'], 'origin' => 'parameters'], 'http'), 'en page entière, une origine inconnue est ignorée');
		$this->assertEquals('', $this->readOrigin($path, ['id' => $eEnrollmentQuestionNetwork['id']], 'ajax'), 'le panneau poste une origine');
		$this->assertEquals('', $this->readOrigin($path, ['id' => $eEnrollmentQuestionDated['id'], 'origin' => 'parameters'], 'ajax'), 'en panneau, une origine inconnue est ignorée');

		$input = ['type' => EnrollmentQuestion::TEXT, 'required' => '1', 'choices' => ['id' => [], 'label' => []]];

		$this->assertUpdateKeepsOrigin('enrollmentQuestion', ['id' => (string)$eEnrollmentQuestionNetwork['id'], 'label' => 'zzTest question du réseau'] + $input, 'list', 'course', 'learning\EnrollmentQuestion::updated');
		$this->assertUpdateKeepsOrigin('enrollmentQuestion', ['id' => (string)$eEnrollmentQuestionDated['id'], 'label' => 'zzTest question à dates'] + $input, 'course', 'list', 'learning\EnrollmentQuestion::updated');

		$this->assertEquals([\ReloadAction::class, NULL], $this->writeOutcome('learning/enrollmentQuestion:doDelete', ['id' => (string)$eEnrollmentQuestionPanel['id'], 'origin' => 'course']), 'une question du réseau mène à un éditeur de formation');
		$this->assertEquals([\ReloadAction::class, NULL], $this->writeOutcome('learning/enrollmentQuestion:doDelete', ['id' => (string)$eEnrollmentQuestionForged['id'], 'origin' => 'list']), 'une question de formation mène à la liste du réseau');
		$this->assertEquals(EnrollmentQuestion::DELETED, EnrollmentQuestionLib::getById($eEnrollmentQuestionForged['id'])['status'], 'la suppression à l\'origine forgée n\'est pas écrite');
		$this->assertEquals(EnrollmentQuestion::DELETED, EnrollmentQuestionLib::getById($eEnrollmentQuestionPanel['id'])['status'], 'la suppression en panneau n\'est pas écrite');

		$this->assertEquals(
			[\RedirectAction::class, '/groupe/'.$this->eStructureNetwork['id'].'/formations/questions?success=learning\EnrollmentQuestion::deleted'],
			$this->writeOutcome('learning/enrollmentQuestion:doDelete', ['id' => (string)$eEnrollmentQuestionNetwork['id'], 'origin' => 'list']),
			'la suppression en page entière ne mène pas à la liste du réseau avec le succès'
		);

		$this->assertEquals(EnrollmentQuestion::DELETED, EnrollmentQuestionLib::getById($eEnrollmentQuestionNetwork['id'])['status'], 'la suppression en page entière n\'est pas écrite');
		$this->assertEquals([\NotExpectedAction::class, NULL], $this->readOutcome($path, ['id' => $eEnrollmentQuestionNetwork['id']], 'ajax'), 'l\'adresse de la question supprimée s\'ouvre');

		$this->assertEquals(
			[\RedirectAction::class, '/formation/'.$eCourseDated['id'].'/edition?tab=organisation&success=learning\EnrollmentQuestion::deleted'],
			$this->writeOutcome('learning/enrollmentQuestion:doDelete', ['id' => (string)$eEnrollmentQuestionDated['id'], 'origin' => 'course']),
			'la suppression d\'une question d\'une formation à dates ne mène pas à son organisation'
		);

		$this->assertEquals(
			[\RedirectAction::class, '/formation/'.$eCourseOnline['id'].'/edition?tab=details&success=learning\EnrollmentQuestion::deleted'],
			$this->writeOutcome('learning/enrollmentQuestion:doDelete', ['id' => (string)$eEnrollmentQuestionOnline['id'], 'origin' => 'course']),
			'la suppression d\'une question d\'une formation en ligne ne mène pas à son détail'
		);

	}

	/**
	 * L'enregistrement d'un panneau ouvert par son adresse : sans origine, ou avec celle d'un autre
	 * panneau, il recharge l'écran dessous. Avec la sienne, il rouvre l'adresse du panneau, chargée en
	 * page entière (`location.assign()`, `framework/util/static/js/ajax.js`), dont la lecture repose
	 * l'origine que la suppression postera.
	 */
	private function assertUpdateKeepsOrigin(string $page, array $input, string $origin, string $otherOrigin, string $success): void {

		$path = 'learning/'.$page.':doUpdate';

		$this->assertEquals([\ReloadAction::class, NULL], $this->writeOutcome($path, $input), $page.' enregistré en panneau ne recharge pas l\'écran dessous');
		$this->assertEquals([\ReloadAction::class, NULL], $this->writeOutcome($path, $input + ['origin' => $otherOrigin]), $page.' enregistré avec l\'origine d\'un autre panneau mène quelque part');

		$this->assertEquals(
			[\RedirectAction::class, '/learning/'.$page.':update?id='.$input['id'].'&success='.$success],
			$this->writeOutcome($path, $input + ['origin' => $origin]),
			$page.' enregistré en page entière ne rouvre pas l\'adresse de son panneau avec le succès'
		);

		$this->assertEquals($origin, $this->readOrigin('learning/'.$page.':update', ['id' => $input['id'], 'success' => $success], 'http'), $page.' rouvert après l\'enregistrement perd son origine');

	}

	/**
	 * Une personne du réseau, ou de l'équipe Ouvretaferme sans groupe, ajoutée par sa liste.
	 */
	private function createSupervisor(\structure\Structure $eStructure, string $name, string $email): Supervisor {

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/supervisor:doCreate', ($eStructure->empty() ? [] : ['community' => (string)$eStructure['id']]) + [
			'name' => $name,
			'role' => '',
			'description' => '',
			'email' => $email,
			'handicap' => '0',
			'contact' => '0'
		]), $name.' ajoutée');

		return Supervisor::model()
			->select(Supervisor::getSelection())
			->whereCommunity($eStructure->empty() ? NULL : $eStructure)
			->whereName($name)
			->get();

	}

	/**
	 * L'encadrant d'une formation, une personne neuve du réseau rattachée par le panneau d'ajout.
	 */
	private function createStaff(Course $eCourse, string $name, string $email): Staff {

		$eSupervisor = $this->createSupervisor($this->eStructureNetwork, $name, $email);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/staff:doCreate', [
			'course' => (string)$eCourse['id'],
			'source' => 'pick',
			'supervisor' => (string)$eSupervisor['id'],
			'role' => 'formatrice',
			'contact' => '0'
		]), $name.' rattachée à la formation');

		return StaffLib::getByCourse($eCourse)->find(fn(Staff $eStaff) => $eStaff['supervisor']->is($eSupervisor))->first();

	}

	/**
	 * Une question à réponse libre, du réseau ou d'une formation selon `$scope`, posée par le panneau
	 * d'ajout.
	 */
	private function createEnrollmentQuestion(array $scope, string $label): EnrollmentQuestion {

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/enrollmentQuestion:doCreate', array_map(strval(...), $scope) + [
			'label' => $label,
			'type' => EnrollmentQuestion::TEXT,
			'required' => '1',
			'choices' => ['id' => [], 'label' => []],
		]), $label.' ajoutée');

		return EnrollmentQuestion::model()
			->select(EnrollmentQuestion::getSelection())
			->whereCommunity($this->eStructureNetwork)
			->whereLabel($label)
			->get();

	}

}
?>
