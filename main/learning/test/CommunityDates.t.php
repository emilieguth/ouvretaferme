<?php
namespace learning;

require_once __DIR__.'/LearningDateFixture.t.php';

/**
 * Les prochaines dates d'un réseau (`/groupe/{id}/formations/dates`, lot G8), toutes formations
 * confondues. L'équipe y lit toutes les dates à venir de ses formations, brouillons compris ; le
 * membre qui n'est pas de l'équipe n'y lit que celles des formations que le réseau lui ouvre, et
 * n'entre pas sans aucune. Le compteur du bouton de la page Formations dit le nombre de lignes de
 * la page qu'il ouvre.
 *
 * Le décor est celui de `LearningDateFixture.t.php` : le compte `USER_ADMIN`, conseiller du réseau G3, et
 * le lecteur fictif, membre de la ferme rattachée, qui entre dans le réseau sous le rôle `member`.
 *
 * Lancement : dev/test package=learning file=CommunityDates
 */
class CommunityDatesTest extends LearningDateFixtureTest {

	/**
	 * La page liste toutes les dates du réseau : chaque méthode part d'un réseau sans date à venir ni
	 * formation ouverte, quoi qu'un décor de recette y ait posé. Ce qui l'en retire s'écrit dans la
	 * transaction du test, que `tearDown()` annule.
	 */
	protected function assertFixtures(): bool {

		if(parent::assertFixtures() === FALSE) {
			return FALSE;
		}

		$cCourse = Course::model()
			->select('id')
			->whereCommunity($this->eStructureNetwork)
			->getCollection();

		if($cCourse->empty()) {
			return TRUE;
		}

		// Hors des Lib et sans build(), qui n'aurait rien à vérifier : rien n'est posté, l'état visé est
		// fixé ici. Une annulation et un retrait de partage par la Lib préviendraient en plus les inscrits
		// d'un décor que la transaction rend tel quel.
		Date::model()
			->whereCourse('IN', $cCourse)
			->whereStatus(Date::PLANNED)
			->update(['status' => Date::CANCELED]);

		Share::model()
			->whereCourse('IN', $cCourse)
			->delete();

		return TRUE;

	}

	/**
	 * L'équipe lit les dates planifiées à venir, celles d'un brouillon comprises, dans l'ordre du
	 * calendrier ; une date annulée ou finie n'y est pas, et une formation en ligne n'en a pas.
	 */
	public function testTeam(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		$eDateLater = $this->createDate($eCourse, 20);
		$eDateSooner = $this->createDate($eCourse, 5);

		$eDateCanceled = $this->createDate($eCourse, 8);
		DateLib::cancel(DateLib::getById($eDateCanceled['id']));

		$this->createDate($eCourse, -3);

		$eCourseDraft = $this->createCourse($this->eStructureNetwork, Course::DRAFT, Course::PRIVATE, type: Course::REMOTE);
		$eDateDraft = $this->createDate($eCourseDraft, 12);

		$this->createCourse($this->eStructureNetwork, Course::PUBLISHED, Course::PRIVATE);

		$data = $this->executeView($this->getPath(), []);

		$this->assertTrue($data instanceof \stdClass, 'l\'équipe entre : '.(is_string($data) ? $data : 'vue'));
		$this->assertTrue($data->isTeam, 'avec le tableau de l\'équipe');
		$this->assertEquals([$eDateSooner['id'], $eDateDraft['id'], $eDateLater['id']], $data->cDate->getIds(), 'les dates à venir, brouillon compris, dans l\'ordre du calendrier');

		foreach($data->cDate as $eDate) {
			$this->assertTrue($eDate->offsetExists('confirmed'), 'la date '.$eDate['id'].' porte ses comptes');
		}

		$this->assertEquals($data->cDate->count(), DateLib::countUpcomingByCommunity($this->eStructureNetwork), 'le compteur dit le nombre de lignes');

		$data = $this->executeView('groupe/'.$this->eStructureNetwork['id'].'/formations', []);

		$this->assertEquals(3, $data->datesUpcoming, 'le bouton de la page Formations porte le même compte');

	}

	/**
	 * Le membre ne lit que les dates des formations publiées du réseau, pas celles d'un brouillon,
	 * sans compte des autres inscrits rendu ; son compteur est celui de ses formations datées.
	 */
	public function testMember(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourseShared] = $this->seedCourse(quiz: FALSE);
		$eDateShared = $this->createDate($eCourseShared, 10);

		$eCourseOther = $this->createCourse($this->eStructureNetwork, Course::DRAFT, Course::PRIVATE, type: Course::ONSITE);
		$this->createDate($eCourseOther, 6);

		$this->join($this->eUserReader, $this->eStructureNetwork, 'member');

		$this->actAs($this->eUserReader);

		$data = $this->executeView($this->getPath(), []);

		$this->assertTrue($data instanceof \stdClass, 'le membre entre : '.(is_string($data) ? $data : 'vue'));
		$this->assertFalse($data->isTeam, 'avec le tableau du membre');
		$this->assertEquals([$eDateShared['id']], $data->cDate->getIds(), 'la seule date de la formation publiée');
		$this->assertFalse($data->cDate->first()['eDateEnrollment']->isOpen(), 'sans ligne ouverte à lui');
		$this->assertFalse($data->cDate->first()['course']['readable'], 'sans lire la formation datée avant d\'y être confirmé');

		$data = $this->executeView('groupe/'.$this->eStructureNetwork['id'].'/formations', []);

		$this->assertEquals(1, $data->datesUpcoming, 'le bouton de sa page Formations compte ses seules dates');

		$this->actAs($this->eUserAdmin);

	}

	/**
	 * Une ligne ouverte du membre se lit sur sa date, avec ce que son annulation lui ferait perdre.
	 */
	public function testMemberLine(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);
		$eDate = $this->createDate($eCourse, 10);

		$this->join($this->eUserReader, $this->eStructureNetwork, 'member');

		$eDateEnrollment = $this->enrollConfirmed($eDate, $this->eUserReader);

		$this->actAs($this->eUserReader);

		$data = $this->executeView($this->getPath(), []);

		$eDateEnrollmentRead = $data->cDate->first()['eDateEnrollment'];

		$this->assertEquals($eDateEnrollment['id'], $eDateEnrollmentRead['id'], 'sa ligne est posée sur la date');
		$this->assertTrue($eDateEnrollmentRead->offsetExists('losesLessons'), 'avec ce que l\'annulation lui ferait perdre');
		$this->assertTrue($data->cDate->first()['course']['readable'], 'et, confirmé, il lit la formation');

		$this->actAs($this->eUserAdmin);

	}

	/**
	 * Les portes : un membre dont la formation datée n'a pas de date à venir, un membre d'un autre
	 * réseau et un compte hors du réseau n'entrent pas ; un groupe de formation n'a pas la page.
	 */
	public function testRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourse = $this->seed(Course::ONSITE);

		$this->join($this->eUserReader, $this->eStructureNetwork, 'member');

		$this->actAs($this->eUserReader);
		$this->assertEquals(\NotAllowedAction::class, $this->executeView($this->getPath(), []), 'membre sans date à venir, refusé');
		$this->actAs($this->eUserAdmin);

		$this->createDate($eCourse, 10);
		ShareLib::forgetNetworkCourses();

		$eStructureOther = $this->getCommunity(\structure\FixtureLib::G7);

		$this->actAs($this->eUserReader);
		$this->assertEquals(\NotAllowedAction::class, $this->executeView('groupe/'.$eStructureOther['id'].'/formations/dates', []), 'membre d\'un autre réseau, refusé');
		$this->actAs($this->eUserAdmin);

		$this->assertEquals(\NotAllowedAction::class, $this->executeView('groupe/'.$eStructureOther['id'].'/formations/dates', []), 'administrateur de Ouvretaferme hors du réseau, refusé');

		$this->assertEquals(\NotExpectedAction::class, $this->executeView('groupe/'.self::COMMUNITY_EDUCATION.'/formations/dates', []), 'un groupe de formation n\'a pas la page');

	}

	/**
	 * L'onglet des dernières inscriptions, pour l'équipe seule : il lit trente lignes, plus que le
	 * tableau de bord, et le nombre de dates à venir de l'onglet voisin. Les prochaines dates de
	 * l'équipe portent la tête des formations, commune aux trois onglets.
	 */
	public function testLastTab(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourse = $this->seed(Course::ONSITE);
		$eDate = $this->createDate($eCourse, 10);

		$ids = [];

		for($person = 0; $person < DateEnrollmentLib::LAST_MAX + 1; $person++) {
			$ids[] = $this->enrollRequested($eDate, $this->createPerson())['id'];
		}

		$path = 'groupe/'.$this->eStructureNetwork['id'].'/formations/inscriptions';

		$data = $this->executeView($path, []);

		$this->assertEquals([], array_diff($ids, $data->cEnrollmentLast->find(fn(DateEnrollment|Enrollment $e) => $e instanceof DateEnrollment)->getIds()), 'l\'équipe lit ses six lignes, au-delà des cinq du tableau de bord');
		$this->assertEquals(DateLib::countUpcomingByCommunity($this->eStructureNetwork), $data->datesUpcoming, 'avec le compte de l\'onglet des dates');

		$dataDates = $this->executeView($this->getPath(), []);

		$this->assertEquals(ReviewLib::countNewByStructure($this->eStructureNetwork), $dataDates->reviewsNew, 'les dates de l\'équipe lisent les avis de la tête');

		$this->assertEquals([], $this->shareNetwork($eCourse), 'formation ouverte aux membres');
		$this->join($this->eUserReader, $this->eStructureNetwork, 'member');

		$this->actAs($this->eUserReader);
		$this->assertEquals(\NotAllowedAction::class, $this->executeView($path, []), 'un membre qui n\'est pas de l\'équipe, refusé même avec une formation ouverte');
		$this->actAs($this->eUserAdmin);

		$this->assertEquals(\NotExpectedAction::class, $this->executeView('groupe/'.self::COMMUNITY_EDUCATION.'/formations/inscriptions', []), 'un groupe de formation n\'a pas l\'onglet');

	}

	private function getPath(): string {
		return 'groupe/'.$this->eStructureNetwork['id'].'/formations/dates';
	}

}
?>
