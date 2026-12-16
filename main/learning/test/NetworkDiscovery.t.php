<?php
namespace learning;

require_once __DIR__.'/LearningDateFixture.t.php';

/**
 * Une formation publiée d'un réseau se montre à ses membres sans annonce (lot G202, maquette
 * « groupe-g202-decouverte » validée le 10/12/2026) : `ShareLib::getNetworkCoursesByUser()` la
 * donne à chaque membre hors de l'équipe, que lisent son onglet « Formations », « Mes formations »
 * et la tuile de l'accueil (`ShareLib::getHomeByUser()`). L'e-mail d'annonce n'ouvre ni ne cache
 * plus rien, et voir la formation ne donne pas sa lecture.
 *
 * Le décor est celui de `LearningDateFixture.t.php` : le lecteur fictif, membre de la ferme
 * rattachée, entre dans le réseau sous le rôle `member`, qui n'est pas de l'équipe.
 */
class NetworkDiscoveryTest extends LearningDateFixtureTest {

	/**
	 * Un membre voit la formation publiée sans aucun partage ; un compte hors du réseau, un ancien
	 * membre et l'équipe du réseau ne la voient pas parmi les formations proposées.
	 */
	public function testWho(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourse = $this->seed();

		$this->assertTrue(ShareLib::getMembersByCourse($eCourse)->empty(), 'décor : aucun partage');

		$this->assertFalse($this->sees($this->eUserReader, $eCourse), 'membre de la ferme rattachée, hors du réseau : rien');
		$this->assertFalse($this->sees($this->eUserAdmin, $eCourse), 'l\'équipe du réseau : rien à proposer');

		$this->join($this->eUserReader, $this->eStructureNetwork, 'member');

		$this->assertTrue($this->sees($this->eUserReader, $eCourse), 'membre du réseau : il la voit, sans annonce');

		$this->leave($this->eUserReader, $this->eStructureNetwork);

		$this->assertFalse($this->sees($this->eUserReader, $eCourse), 'sorti du réseau : plus rien');

	}

	/**
	 * Un brouillon ne se voit pas, une formation dépubliée non plus, et la formation du réseau du
	 * tutoriel jamais.
	 */
	public function testWhat(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourse = $this->seedMember();
		$eCourseDraft = $this->createCourse($this->eStructureNetwork, Course::DRAFT, Course::PRIVATE);

		$this->assertTrue($this->sees($this->eUserReader, $eCourse), 'publiée : il la voit');
		$this->assertFalse($this->sees($this->eUserReader, $eCourseDraft), 'brouillon : rien');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/course:doUpdateStatus', ['id' => $eCourse['id'], 'status' => Course::DRAFT]), 'décor : l\'équipe la dépublie');

		$this->assertFalse($this->sees($this->eUserReader, $eCourse), 'dépubliée : plus rien');

		// Republiée sans `build()` : il y vérifierait le programme et le prix, que le décor ne pose pas
		// et que la visibilité ne lit pas.
		$eCourse = $this->getCourse($eCourse['id']);
		$eCourse['status'] = Course::PUBLISHED;
		CourseLib::update($eCourse, ['status']);

		$tutorial = LearningSetting::$structureTutorial;
		LearningSetting::$structureTutorial = $this->eStructureNetwork['id'];

		try {
			$this->assertFalse($this->sees($this->eUserReader, $eCourse), 'le réseau du tutoriel : rien');
		} finally {
			LearningSetting::$structureTutorial = $tutorial;
		}

		$this->assertTrue($this->sees($this->eUserReader, $eCourse), 'republiée : il la revoit');

	}

	/**
	 * Une formation datée ne se voit qu'avec une date à venir, ou quand le membre a une place à
	 * l'une de ses dates passées.
	 */
	public function testDated(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);
		$this->join($this->eUserReader, $this->eStructureFarm);
		$this->affiliate($this->eStructureFarm);
		$this->join($this->eUserReader, $this->eStructureNetwork, 'member');

		$eCourse = $this->createCourse($this->eStructureNetwork, Course::PUBLISHED, Course::PRIVATE, type: Course::ONSITE);

		$this->assertFalse($this->sees($this->eUserReader, $eCourse), 'sans date : rien');

		$this->createDate($eCourse, -5);

		$this->assertFalse($this->sees($this->eUserReader, $eCourse), 'une date passée : rien');

		$this->createDate($eCourse, 10);

		$this->assertTrue($this->sees($this->eUserReader, $eCourse), 'une date à venir : il la voit');

		$eCourseOld = $this->createCourse($this->eStructureNetwork, Course::PUBLISHED, Course::PRIVATE, type: Course::ONSITE);
		$eDateOld = $this->createDate($eCourseOld, 10);

		$this->enrollConfirmed($eDateOld, $this->eUserReader);
		$this->moveDate($eDateOld, -5);

		$this->assertTrue($this->sees($this->eUserReader, $eCourseOld), 'sa place à une date passée : il la garde');

	}

	/**
	 * Voir la formation ne donne pas sa lecture : le membre la lit après son inscription seulement.
	 */
	public function testNoReading(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourse = $this->seedMember();

		$this->assertTrue($this->sees($this->eUserReader, $eCourse), 'il la voit');

		$this->actAs($this->eUserReader);

		$this->assertFalse($this->getCourse($eCourse['id'])->canRead(), 'et ne la lit pas');

		$this->actAs($this->eUserAdmin);

		$this->enrollReader($eCourse);

		$this->actAs($this->eUserReader);

		$this->assertTrue($this->getCourse($eCourse['id'])->canRead(), 'inscrit, il la lit');

		$this->actAs($this->eUserAdmin);

	}

	/**
	 * L'e-mail d'une formation datée attend une date à venir, et un envoi sans audience est refusé,
	 * même écrit à la main : il ne retire plus rien.
	 */
	public function testDoShareRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->seedMember();

		$eCourse = $this->createCourse($this->eStructureNetwork, Course::PUBLISHED, Course::PRIVATE, type: Course::ONSITE);

		$this->assertEquals(\NotExpectedAction::class, $this->executeView('learning/course:doShare', ['id' => (string)$eCourse['id'], 'audience' => Share::MEMBERS], 'POST'), 'datée sans date à venir : refusé');
		$this->assertTrue(ShareLib::getMembersByCourse($eCourse)->empty(), 'et rien n\'est écrit');

		$this->createDate($eCourse, 10);

		$this->assertEquals(\FailAction::class, $this->executeView('learning/course:doShare', ['id' => (string)$eCourse['id']], 'POST'), 'sans audience : refusé');
		$this->assertTrue(ShareLib::getMembersByCourse($eCourse)->empty(), 'toujours rien');

		$this->assertEquals(\ReloadAction::class, $this->executeView('learning/course:doShare', ['id' => (string)$eCourse['id'], 'audience' => Share::MEMBERS], 'POST'), 'une date à venir : l\'e-mail part');
		$this->assertTrue(ShareLib::getMembersByCourse($eCourse)->notEmpty(), 'et sa ligne s\'écrit');

	}

	/**
	 * Le cron n'envoie rien pour une formation que personne n'a annoncée : voir n'envoie pas d'e-mail.
	 */
	public function testCronSilent(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourse = $this->seedMember();

		$this->assertFalse(ShareLib::getCoursesToAnnounce()->offsetExists($eCourse['id']), 'publiée sans e-mail : le cron ne la prend pas');
		$this->assertEquals([], ShareLib::claimAnnounce($eCourse), 'et rien ne part');

	}

	/**
	 * L'accueil propose au membre les formations où il peut s'inscrire maintenant, trois au plus, la
	 * date la plus proche d'abord : ni celle où il est inscrit, ni une datée sans date ouverte, ni
	 * celle que « Se former » montre déjà, dont les voisines du même réseau restent.
	 */
	public function testHome(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourseOnline = $this->seedMember();

		$eCourseEnrolled = $this->createCourse($this->eStructureNetwork, Course::PUBLISHED, Course::PRIVATE, type: Course::ONSITE);
		$eDateEnrolled = $this->createDate($eCourseEnrolled, 2);

		$eCourseLater = $this->createCourse($this->eStructureNetwork, Course::PUBLISHED, Course::PRIVATE, type: Course::ONSITE);
		$this->createDate($eCourseLater, 20);

		$eCourseSooner = $this->createCourse($this->eStructureNetwork, Course::PUBLISHED, Course::PRIVATE, type: Course::ONSITE);
		$this->createDate($eCourseSooner, 5);

		$eCourseLatest = $this->createCourse($this->eStructureNetwork, Course::PUBLISHED, Course::PRIVATE, type: Course::ONSITE);
		$this->createDate($eCourseLatest, 30);

		$this->enrollConfirmed($eDateEnrolled, $this->eUserReader);

		$this->assertEquals([$eCourseSooner['id'], $eCourseLater['id'], $eCourseLatest['id']], $this->home($this->eUserReader)->getIds(), 'trois au plus, la date la plus proche d\'abord, l\'en ligne ensuite');

		$this->assertEquals([$eCourseLater['id'], $eCourseLatest['id'], $eCourseOnline['id']], $this->home($this->eUserReader, new \Collection([$eCourseSooner]))->getIds(), 'celle de « Se former » : pas deux fois, ses voisines restent');

		$this->executePage('learning/course:doUpdateStatus', ['id' => $eCourseLatest['id'], 'status' => Course::DRAFT]);

		$this->assertEquals([$eCourseSooner['id'], $eCourseLater['id'], $eCourseOnline['id']], $this->home($this->eUserReader)->getIds(), 'une place libérée : l\'en ligne, pas celle où il est inscrit');

	}

	/**
	 * Un compte sans réseau qui accepte les formations ne paie aucune requête sur l'accueil, et un
	 * membre ne paie la lecture de ses réseaux qu'une fois par processus.
	 */
	public function testQueries(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->seedMember();

		$ccStructureAdmin = $this->getStructures($this->eUserAdmin);
		$ccStructureFarm = $ccStructureAdmin;
		$ccStructureFarm->offsetUnset(\structure\Structure::COMMUNITY);

		$this->assertEquals(0, $this->countQueries(fn() => ShareLib::getHomeByUser($this->eUserAdmin, $ccStructureFarm, new \Collection())), 'sans réseau : aucune requête');

		ShareLib::getNetworkCoursesByUser($this->eUserReader);

		$this->assertEquals(0, $this->countQueries(fn() => ShareLib::getNetworkCoursesByUser($this->eUserReader)), 'relue : aucune requête');

	}

	private function sees(\user\User $eUser, Course $eCourse): bool {

		ShareLib::forgetNetworkCourses();
		$this->forgetMemoization();

		return ShareLib::getNetworkCoursesByUser($eUser)->offsetExists($eCourse['id']);

	}

	private function home(\user\User $eUser, \Collection $cCourseExcluded = new \Collection()): \Collection {

		ShareLib::forgetNetworkCourses();
		$this->forgetMemoization();

		return ShareLib::getHomeByUser($eUser, $this->getStructures($eUser), $cCourseExcluded);

	}

	/**
	 * Les structures du compte comme l'accueil les reçoit (`StructureLib::getOnline()`), par type,
	 * avec leurs fonctionnalités.
	 */
	private function getStructures(\user\User $eUser): \Collection {

		return \structure\StructureLib::getByUser(
			$eUser,
			withFeature: TRUE,
			index: ['type', 'id'],
			structures: \structure\MemberLib::getStructureIdsByUser($eUser)
		);

	}

	private function seedMember(): Course {

		$eCourse = $this->seed();

		$this->join($this->eUserReader, $this->eStructureNetwork, 'member');

		return $eCourse;

	}

}
?>
