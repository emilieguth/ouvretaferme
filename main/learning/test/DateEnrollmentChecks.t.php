<?php
namespace learning;

require_once __DIR__.'/LearningDateFixture.t.php';

/**
 * L'inscription à une formation qui pose des critères (lot L3 des inscriptions, étendu à tous les
 * réseaux le 2026-11-06) : les critères de la formation relus pour chaque structure de la personne,
 * tous ceux qui manquent nommés, et la personne déjà inscrite ou qui a déjà suivi. Chacun s'inscrit
 * pour lui-même : un second membre de la même structure n'est pas refusé (décidé le 2026-11-01).
 * Une formation sans critère garde l'inscription à titre personnel et la réinscription.
 *
 * Le réseau G3 du décor n'est pas celui des tutoriels : `$structureTutorial` est vidé le temps de
 * chaque méthode, pour que rien ne tienne à ce réseau. La ferme F3 n'a pas de comptabilité : ses
 * critères comptables manquent tous sans que l'observateur ouvre de base.
 *
 * Lancement : dev/test package=learning file=DateEnrollmentChecks
 */
class DateEnrollmentChecksTest extends LearningDateFixtureTest {

	private ?int $structureTutorialInitial;

	public function setUp(): void {

		parent::setUp();

		$this->structureTutorialInitial = LearningSetting::$structureTutorial;

		LearningSetting::$structureTutorial = NULL;

	}

	public function tearDown(): void {

		LearningSetting::$structureTutorial = $this->structureTutorialInitial;

		parent::tearDown();

	}

	/**
	 * La formation du décor retenue au catalogue, ses critères posés sans `build()` ni la route
	 * `doUpdateChecks`, que `CourseChecks.t.php` éprouve : le test pose l'état et ne vérifie que ce
	 * que l'inscription en fait.
	 */
	private function seedChecked(int $checks, bool $first = TRUE): Course {

		[$eCourse] = $this->seedCourse(quiz: FALSE, first: $first);

		$eCourse = $this->getCourse($eCourse['id']);

		// La place au catalogue posée sans la demande du réseau, qui exige une date à venir que le
		// décor n'a pas encore semée : la lecture de la fiche est ce qui compte ici.
		$eCourse['catalog'] = Course::ACCEPTED;
		$eCourse['checks'] = new \Set($checks);
		CourseLib::update($eCourse, ['catalog', 'checks']);

		return $this->getCourse($eCourse['id']);

	}

	/**
	 * L'envoi du formulaire, toutes les cases cochées.
	 */
	private function send(\user\User $eUser, Date $eDate, string $structure): array {

		$this->actAs($eUser);

		$result = $this->executePage('learning/dateEnrollment:doCreate', [
			'date' => (string)$eDate['id'],
			'commitment' => ['presence', 'cancel', 'conditions'],
			'structure' => $structure,
			'trainee' => DateEnrollment::FARMER,
		] + self::PERSONAL);

		$this->actAs($this->eUserAdmin);

		return $result;

	}

	/**
	 * Tous les critères qui manquent à une structure, dans la lecture complète comme dans celle de
	 * la base commune ; une structure admise n'y figure pas.
	 */
	public function testStructureRefusals(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourse = $this->seedChecked(Course::HAS_ACCOUNTING | Course::HAS_FINANCIAL_YEAR);
		$cStructure = new \Collection([$this->eStructureFarm['id'] => $this->eStructureFarm]);

		$refusals = DateEnrollmentLib::getStructureRefusals($eCourse, $cStructure);

		$this->assertEquals([$this->eStructureFarm['id']], array_keys($refusals), 'la ferme sans comptabilité est refusée');
		$this->assertEquals(Course::HAS_ACCOUNTING | Course::HAS_FINANCIAL_YEAR, $refusals[$this->eStructureFarm['id']]->get(), 'avec ses deux critères manquants');

		$refusalsCommon = DateEnrollmentLib::getStructureRefusalsCommon($eCourse, $cStructure);

		$this->assertEquals(Course::HAS_ACCOUNTING | Course::HAS_FINANCIAL_YEAR, $refusalsCommon[$this->eStructureFarm['id']]->get(), 'la base commune les sait aussi, sans comptabilité');

		$eCourseOpen = $this->seedChecked(0, first: FALSE);

		$this->assertEquals([], DateEnrollmentLib::getStructureRefusals($eCourseOpen, $cStructure), 'sans critère, la ferme est admise');
		$this->assertEquals([], DateEnrollmentLib::getStructureRefusals($eCourse, new \Collection()), 'sans structure, aucun refus');

	}

	/**
	 * La fiche lit la base commune : sans structure admise, aucune date ne propose « S'inscrire ».
	 */
	public function testFiche(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourse = $this->seedChecked(Course::HAS_ACCOUNTING);
		$this->createDate($eCourse, 10);
		$eUser = $this->createPerson();

		$this->actAs($eUser);

		$cDate = DateLib::getUpcomingByCourse($eCourse);
		DateEnrollmentLib::fillForCourse($cDate, $eUser);

		$eDateEnrollment = $cDate->first()['eDateEnrollment'];

		$this->assertEquals([], $eCourse['cStructureEligible']->getIds(), 'aucune structure admise');
		$this->assertEquals([$this->eStructureFarm['id']], $eCourse['cStructureRefused']->getIds(), 'la ferme refusée');
		$this->assertEquals(NULL, $eDateEnrollment['userRefusal'], 'rien ne ferme la formation à la personne');
		$this->assertTrue($eDateEnrollment->assertCreate(), 'la ligne elle-même reste ouverte : c\'est la structure qui manque');

		$eCourseOpen = $this->seedChecked(0, first: FALSE);
		$this->createDate($eCourseOpen, 10);

		$cDateOpen = DateLib::getUpcomingByCourse($eCourseOpen);
		DateEnrollmentLib::fillForCourse($cDateOpen, $eUser);

		$this->assertFalse($eCourseOpen->offsetExists('cStructureEligible'), 'sans critère, rien ne se juge sur la structure');
		$this->assertTrue($cDateOpen->first()['eDateEnrollment']->assertCreate(), 'et la date s\'ouvre');

		// Une liste de réseau lit plusieurs formations ensemble : chacune reçoit sa répartition.
		$eCourseFinancialYear = $this->seedChecked(Course::HAS_ACCOUNTING | Course::HAS_FINANCIAL_YEAR, first: FALSE);
		$this->createDate($eCourseFinancialYear, 10);

		$eDateAccounting = DateLib::getUpcomingByCourse($eCourse)->first();
		$eDateFinancialYear = DateLib::getUpcomingByCourse($eCourseFinancialYear)->first();

		DateEnrollmentLib::fillForCourse(new \Collection([
			$eDateAccounting['id'] => $eDateAccounting,
			$eDateFinancialYear['id'] => $eDateFinancialYear
		]), $eUser);

		$this->assertEquals([$this->eStructureFarm['id']], $eDateAccounting['course']['cStructureRefused']->getIds(), 'la première formation refuse la ferme');
		$this->assertEquals([$this->eStructureFarm['id']], $eDateFinancialYear['course']['cStructureRefused']->getIds(), 'la seconde aussi');
		$this->assertEquals([], $eDateFinancialYear['course']['cStructureEligible']->getIds(), 'sans en admettre aucune');

		$this->actAs($this->eUserAdmin);

	}

	/**
	 * Le formulaire sépare les structures admises des refusées, et l'envoi relit les critères de la
	 * structure choisie : refusée, ou à titre personnel, l'inscription n'est pas écrite.
	 */
	public function testSendRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourse = $this->seedChecked(Course::HAS_ACCOUNTING);
		$eDate = $this->createDate($eCourse, 10);
		$eUser = $this->createPerson();

		$this->actAs($eUser);

		$this->executePage('learning/dateEnrollment:create', [
			'date' => (string)$eDate['id'],
		], 'GET', data: $data);

		$this->assertEquals([], $data->e['cStructure']->getIds(), 'le formulaire n\'admet aucune structure');
		$this->assertEquals([$this->eStructureFarm['id']], $data->e['cStructureRefused']->getIds(), 'et nomme la ferme refusée');

		$this->actAs($this->eUserAdmin);

		$this->send($eUser, $eDate, (string)$this->eStructureFarm['id']);
		$this->assertTrue(DateEnrollmentLib::getByDateAndUser($eDate, $eUser)->empty(), 'la ferme refusée n\'inscrit pas');

		$this->send($eUser, $eDate, '');
		$this->assertTrue(DateEnrollmentLib::getByDateAndUser($eDate, $eUser)->empty(), 'à titre personnel non plus');

		$eDateEnrollment = DateEnrollmentLib::getCreateElement($eDate, $eUser);

		$this->actAs($eUser);

		$fw = new \FailWatch();
		$eDateEnrollment->build(['structure'], ['structure' => (string)$this->eStructureFarm['id']]);
		$this->assertEquals([['DateEnrollment::structure.eligible', 'structure']], $this->getFails($fw), 'le refus porte son message');

		$this->actAs($this->eUserAdmin);

	}

	/**
	 * Une formation datée d'un réseau quelconque, sans critère : le formulaire propose toutes les
	 * structures et « à titre personnel », l'envoi à titre personnel s'écrit, et rien ne ferme la
	 * formation à qui y est déjà inscrit.
	 */
	public function testWithoutChecks(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourse = $this->seedChecked(0);
		$eDateFirst = $this->createDate($eCourse, 10);
		$eDateSecond = $this->createDate($eCourse, 20);
		$eUser = $this->createPerson();

		$this->assertTrue($eCourse->acceptChecks(), 'les critères se règlent sur une formation datée de tout réseau');
		$this->assertFalse($eCourse->hasChecks(), 'mais aucun n\'est posé');

		$this->actAs($eUser);

		$this->executePage('learning/dateEnrollment:create', [
			'date' => (string)$eDateFirst['id'],
		], 'GET', data: $data);

		$this->assertEquals([$this->eStructureFarm['id']], $data->e['cStructure']->getIds(), 'le formulaire propose la ferme');
		$this->assertEquals([], $data->e['cStructureRefused']->getIds(), 'sans en refuser aucune');

		$this->actAs($this->eUserAdmin);

		$this->send($eUser, $eDateFirst, '');

		$eDateEnrollment = DateEnrollmentLib::getByDateAndUser($eDateFirst, $eUser);

		$this->assertTrue($eDateEnrollment->isOpen(), 'l\'inscription à titre personnel est écrite');
		$this->assertTrue($eDateEnrollment['structure']->empty(), 'sans structure');

		$this->assertEquals(NULL, DateEnrollmentLib::getCreateElement($eDateSecond, $eUser)['userRefusal'], 'une autre date reste ouverte à la personne inscrite');

	}

	/**
	 * La personne inscrite à une date ne s'inscrit pas à une autre, celle qui a suivi la formation non
	 * plus ; un autre membre de la même ferme s'inscrit.
	 */
	public function testPerson(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		// Un critère que la ferme F3 ne remplit pas : les inscriptions du décor s'écrivent par le Lib,
		// sans l'étape `eligible` de `build()`, que `testSendRefused()` éprouve. Seul compte ici que la
		// formation pose un critère.
		$eCourse = $this->seedChecked(Course::HAS_SALE);
		$eDateFirst = $this->createDate($eCourse, 10);
		$eDateSecond = $this->createDate($eCourse, 20);
		$eDatePast = $this->createDate($eCourse, -20);

		$eUser = $this->createPerson();
		$eUserOther = $this->createPerson();

		$this->enrollRequested($eDateFirst, $eUser);

		$eDateEnrollmentSecond = DateEnrollmentLib::getCreateElement($eDateSecond, $eUser);

		$this->assertEquals('enrolled', $eDateEnrollmentSecond['userRefusal'], 'inscrite à une autre date');
		$this->assertFalse($eDateEnrollmentSecond->acceptCreate(), 'la seconde date ne s\'ouvre pas');

		$this->actAs($eUser);
		$this->assertEquals([\FailAction::class, 'learning\DateEnrollment::enrolled'], $this->executePage('learning/dateEnrollment:create', ['date' => (string)$eDateSecond['id']], 'GET'), 'le panneau le dit');
		$this->actAs($this->eUserAdmin);

		// Le Lib relit sous le verrou : un panneau ouvert avant la première inscription n'y échappe pas.
		$eDateEnrollmentStale = DateEnrollmentLib::getCreateElement($eDateSecond, $eUser);
		$eDateEnrollmentStale['structure'] = $this->eStructureFarm;
		$eDateEnrollmentStale['trainee'] = DateEnrollment::FARMER;
		$eDateEnrollmentStale['committedAt'] = \Clock::datetime();

		$fw = new \FailWatch();
		DateEnrollmentLib::create($eDateEnrollmentStale);
		$this->assertEquals([['DateEnrollment::enrolled', NULL]], $this->getFails($fw), 'l\'écriture refuse sous le verrou');

		// L'écriture de la page publique relit de même un compte connecté, par le Lib seul.
		$eDateEnrollmentPublic = DateEnrollmentLib::getPublicCreateElement($eDateSecond, $this->eStructureNetwork, $eUser);
		$eDateEnrollmentPublic['structure'] = $this->eStructureFarm;
		$eDateEnrollmentPublic['trainee'] = DateEnrollment::FARMER;
		$eDateEnrollmentPublic['committedAt'] = \Clock::datetime();

		$fw = new \FailWatch();
		DateEnrollmentLib::createPublic($eDateEnrollmentPublic);
		$this->assertEquals([['DateEnrollment::enrolled', NULL]], $this->getFails($fw), 'la page publique refuse aussi sous le verrou');
		$this->assertTrue(DateEnrollmentLib::getByDateAndUser($eDateSecond, $eUser)->empty(), 'aucune ligne sur la seconde date');

		$this->assertEquals(NULL, DateEnrollmentLib::getCreateElement($eDateFirst, $eUserOther)['userRefusal'], 'un autre membre de la ferme n\'est pas refusé');


		$eUserFollowed = $this->createPerson();
		$this->enrollConfirmed($eDatePast, $eUserFollowed);

		$this->assertEquals('followed', DateEnrollmentLib::getCreateElement($eDateFirst, $eUserFollowed)['userRefusal'], 'la personne a suivi la formation');

		$this->actAs($eUserFollowed);
		$this->assertEquals([\FailAction::class, 'learning\DateEnrollment::followed'], $this->executePage('learning/dateEnrollment:create', ['date' => (string)$eDateFirst['id']], 'GET'), 'le panneau le dit');
		$this->actAs($this->eUserAdmin);

	}

}
?>
