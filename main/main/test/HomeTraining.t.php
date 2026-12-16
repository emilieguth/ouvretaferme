<?php
namespace main;

require_once \Package::getPath('learning').'/test/LearningDateFixture.t.php';

/**
 * Les formations de l'accueil connecté : quelle date la tuile de la prochaine formation annonce à quelle
 * personne, et quelles formations l'encart du réseau montre, avec leurs objectifs et l'annonce de leur
 * gratuité avec VIVEA. Le réseau G3 du décor tient le rôle de `TrainingLib::COMMUNITY`, tout s'écrit
 * dans la transaction.
 *
 * Lancement : dev/test package=main file=HomeTraining
 */
class HomeTrainingTest extends \learning\LearningDateFixtureTest {

	public function testNearestDateOfAllCourses(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);
		[$eCourseOther] = $this->seedCourse(quiz: FALSE, first: FALSE);

		$this->createDate($eCourse, 20);
		$eDate = $this->createDate($eCourseOther, 10);

		$this->assertEquals($eDate['id'], $this->getDate($this->createPerson())['id'], 'la plus proche, d\'où qu\'elle vienne');

	}

	public function testTooCloseDateIsNotAnnounced(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		$this->createDate($eCourse, 0);

		$this->assertTrue($this->getDate($this->createPerson())->empty(), 'une date du jour ne s\'annonce pas');

	}

	public function testPausedDateIsSkipped(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		$eDatePaused = $this->createDate($eCourse, 10);
		$eDate = $this->createDate($eCourse, 20);

		// Sans `build()`, qui ne vérifierait qu'un booléen : le décor veut l'état, pas le geste de pause.
		$eDatePaused['enrollmentPaused'] = TRUE;
		\learning\DateLib::update($eDatePaused, ['enrollmentPaused']);

		$this->assertEquals($eDate['id'], $this->getDate($this->createPerson())['id'], 'une date en pause passe son tour');

	}

	public function testFullDateIsSkipped(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		$eDateFull = $this->createDate($eCourse, 10);
		$eDate = $this->createDate($eCourse, 20);

		// Sans `build()`, qui ne vérifierait qu'un entier positif : le décor veut une date pleine.
		$eDateFull['seats'] = 1;
		\learning\DateLib::update($eDateFull, ['seats']);

		$eUser = $this->createPerson();

		$this->assertEquals($eDateFull['id'], $this->getDate($eUser)['id'], 'il reste une place');

		$this->enrollRequested($eDateFull, $this->createPerson());

		$this->assertEquals($eDate['id'], $this->getDate($eUser)['id'], 'une date complète passe son tour');

	}

	public function testOpenEnrollmentClosesTheCourse(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);
		[$eCourseOther] = $this->seedCourse(quiz: FALSE, first: FALSE);

		$eDate = $this->createDate($eCourse, 10);
		$this->createDate($eCourse, 12);
		$eDateOther = $this->createDate($eCourseOther, 20);

		$eUser = $this->createPerson();
		$this->enrollRequested($eDate, $eUser);

		$this->assertEquals($eDateOther['id'], $this->getDate($eUser)['id'], 'inscrite au 10, la personne ne se voit pas proposer le 12');
		$this->assertEquals($eDate['id'], $this->getDate($this->createPerson())['id'], 'une autre personne garde la date');

	}

	public function testOpenEnrollmentOutsideTheProposedDatesClosesTheCourse(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		$eDateToday = $this->createDate($eCourse, 0);
		$this->createDate($eCourse, 10);

		$eUser = $this->createPerson();
		$this->enrollRequested($eDateToday, $eUser);

		$this->assertTrue($this->getDate($eUser)->empty(), 'inscrite à aujourd\'hui, date qui ne s\'annonce pas, la personne ne se voit pas proposer le 10');

		$eDatePaused = $this->createDate($eCourse, 20);

		$eUserPaused = $this->createPerson();
		$this->enrollRequested($eDatePaused, $eUserPaused);

		// Sans `build()`, qui ne vérifierait qu'un booléen : le décor veut l'état, pas le geste de pause.
		$eDatePaused['enrollmentPaused'] = TRUE;
		\learning\DateLib::update($eDatePaused, ['enrollmentPaused']);

		$this->assertTrue($this->getDate($eUserPaused)->empty(), 'inscrite à une date passée en pause, de même');

		$eDateFar = $this->createDate($eCourse, 30);
		$this->createDate($eCourse, 40);
		$this->createDate($eCourse, 50);
		$eDateFourth = $this->createDate($eCourse, 60);

		$eUserFar = $this->createPerson();
		$this->enrollRequested($eDateFourth, $eUserFar);

		$this->assertTrue($this->getDate($eUserFar)->empty(), 'inscrite à une date lointaine, de même');
		$this->assertEquals($eDateFar['course']['id'], $this->getDate($this->createPerson())['course']['id'], 'une autre personne garde la formation');

	}

	public function testFreeDateAfterThreeFullDates(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		foreach([10, 11, 12] as $offset) {

			$eDateFull = $this->createDate($eCourse, $offset);

			// Sans `build()`, qui ne vérifierait qu'un entier positif : le décor veut une date pleine.
			$eDateFull['seats'] = 1;
			\learning\DateLib::update($eDateFull, ['seats']);

			$this->enrollRequested($eDateFull, $this->createPerson());

		}

		$eDate = $this->createDate($eCourse, 40);

		$this->assertEquals($eDate['id'], $this->getDate($this->createPerson())['id'], 'la première date libre se propose, si loin soit-elle');

	}

	/**
	 * La veille, une date s'annonce encore sous le délai d'un jour, le défaut d'une formation, qui
	 * inscrit jusqu'à la veille, et plus sous un délai de deux jours (lot G153).
	 */
	public function testFirstAnnouncedDay(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		$eDate = $this->createDate($eCourse, 1);

		$this->assertEquals($eDate['id'], $this->getDate($this->createPerson())['id'], 'la veille, la date qui inscrit jusqu\'à la veille s\'annonce encore');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/course:doUpdateExternal', [
			'id' => (string)$eCourse['id'],
			'externalOnly' => '0',
			'externalUrl' => '',
			'enrollmentEndDays' => '2',
		]), 'décor : les inscriptions closes deux jours avant');

		$this->assertTrue($this->getDate($this->createPerson())->empty(), 'la veille, la date close deux jours avant ne s\'annonce plus');

	}

	public function testCanceledEnrollmentKeepsTheCourse(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		$eDate = $this->createDate($eCourse, 10);

		$eUser = $this->createPerson();
		\learning\DateEnrollmentLib::cancel($this->enrollRequested($eDate, $eUser), \learning\DateEnrollment::USER);

		$this->assertEquals($eDate['id'], $this->getDate($eUser)['id'], 'une inscription annulée ne ferme pas la formation');

	}

	public function testPausedCourseIsSkipped(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		$this->createDate($eCourse, 10);

		// Sans `build()`, qui ne vérifierait qu'un booléen : le décor veut l'état, pas le geste de pause.
		$eCourse['enrollmentPaused'] = TRUE;
		\learning\CourseLib::update($eCourse, ['enrollmentPaused']);

		$this->assertTrue($this->getDate($this->createPerson())->empty(), 'la pause de la formation vaut pour ses dates');

	}

	public function testFollowedCourseIsSkipped(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		$eDatePast = $this->createDate($eCourse, -20);
		$this->createDate($eCourse, 10);

		$eUser = $this->createPerson();
		$this->enrollConfirmed($eDatePast, $eUser);

		$this->assertTrue($this->getDate($eUser)->empty(), 'la formation déjà suivie ne se propose plus');

	}

	public function testHomeCoursesCarryTheirGoals(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);
		[$eCourseBare] = $this->seedCourse(quiz: FALSE, first: FALSE);

		// Sans `build()`, qui passerait le texte par l'éditeur : le décor veut cinq points tels quels,
		// pour éprouver le plafond de quatre.
		$eCourse['objectives'] = '<main><ul><li>Un</li><li>Deux</li><li>Trois</li><li>Quatre</li><li>Cinq</li></ul></main>';
		\learning\CourseLib::update($eCourse, ['objectives']);

		$this->createDate($eCourse, 10);
		$this->createDate($eCourseBare, 10);

		$cCourse = $this->getHomeCourses();

		$goals = function(\learning\Course $eCourseSearched) use($cCourse): array {

			$cCourseFound = $cCourse->find(fn(\learning\Course $eCourseHome) => $eCourseHome->is($eCourseSearched));
			$this->assertEquals(1, $cCourseFound->count(), 'la formation à venir est sur l\'accueil');

			return $cCourseFound->empty() ? [] : $cCourseFound->first()['goals'];

		};

		$this->assertEquals(['Un', 'Deux', 'Trois', 'Quatre'], $goals($eCourse), 'quatre objectifs au plus, comme le catalogue');
		$this->assertEquals([], $goals($eCourseBare), 'une formation sans objectifs n\'en porte aucun');

	}

	public function testHomeCoursesStopAtFour(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourseFirst] = $this->seedCourse(quiz: FALSE);
		[$eCourseSecond] = $this->seedCourse(quiz: FALSE, first: FALSE);
		[$eCourseThird] = $this->seedCourse(quiz: FALSE, first: FALSE);
		[$eCourseFourth] = $this->seedCourse(quiz: FALSE, first: FALSE);
		[$eCourseFifth] = $this->seedCourse(quiz: FALSE, first: FALSE);

		$this->createDate($eCourseThird, 12);
		$this->createDate($eCourseFifth, 14);
		$eDateFirst = $this->createDate($eCourseFirst, 10);
		$this->createDate($eCourseFourth, 13);
		$this->createDate($eCourseSecond, 11);

		$cCourse = $this->getHomeCourses();

		$this->assertEquals(
			[$eCourseFirst['id'], $eCourseSecond['id'], $eCourseThird['id'], $eCourseFourth['id']],
			array_values($cCourse->getIds()),
			'les quatre plus proches, dans l\'ordre de leur date'
		);

		// La prochaine date que l'accueil public annonce est la plus proche de ces cartes : celle de la
		// première, quel que soit leur nombre.
		$this->assertEquals($eDateFirst['id'], $cCourse->first()['cDate']->first()['id'], 'la première carte porte la date la plus proche');

	}

	public function testHomeViveaFree(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);
		[$eCourseOther] = $this->seedCourse(quiz: FALSE, first: FALSE);

		$eDate = $this->createDate($eCourse, 10);
		$this->createDate($eCourseOther, 11);

		// Sans `build()`, qui demanderait de poster aussi le choix du paiement, dont dépendent le prix et
		// les financeurs : le décor veut seulement deux formations que VIVEA finance et que le public
		// financé suit sans rien payer.
		$eCourse['funding'] = new \Set(\learning\Course::VIVEA);
		$eCourse['priceFunded'] = 0.0;
		\learning\CourseLib::update($eCourse, ['funding', 'priceFunded']);

		$eCourseOther['funding'] = new \Set(\learning\Course::VIVEA);
		$eCourseOther['priceFunded'] = 0.0;
		\learning\CourseLib::update($eCourseOther, ['funding', 'priceFunded']);

		$this->assertTrue(TrainingLib::isViveaFree($this->getHomeCourses()), 'toutes les dates sont gratuites avec VIVEA');

		// Sans `build()`, qui ne vérifierait que les bornes du montant : le décor veut une date payante pour
		// le public financé dans une formation qui ne l'est pas.
		$eDate = $this->customizeDate($eDate, ['priceFunded' => 30.0]);

		$this->assertFalse(TrainingLib::isViveaFree($this->getHomeCourses()), 'une date payante pour le public financé suffit à taire la gratuité');

		$this->assertFalse(TrainingLib::isViveaFree(new \Collection()), 'sans formation, rien à annoncer');

	}

	/**
	 * Une place que VIVEA finance quelque part, et seules les dates qui en ont une restent sur les
	 * cartes : une formation que VIVEA ne finance pas, ou dont les places financées sont prises, sort.
	 */
	public function testHomeCoursesKeepViveaFundable(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourseFunded] = $this->seedCourse(quiz: FALSE);
		[$eCoursePublic] = $this->seedCourse(quiz: FALSE, first: FALSE);
		[$eCourseTaken] = $this->seedCourse(quiz: FALSE, first: FALSE);

		$this->fundByVivea($eCourseFunded);
		$this->fundByVivea($eCourseTaken);

		$eDateFirst = $this->createDate($eCourseFunded, 10);
		$eDateComplete = $this->createDate($eCourseFunded, 15);
		$eDateTaken = $this->createDate($eCourseFunded, 20);
		$eDateSecond = $this->createDate($eCourseFunded, 30);
		$this->createDate($eCourseFunded, 40);
		$this->createDate($eCoursePublic, 5);
		$eDateTakenOther = $this->createDate($eCourseTaken, 12);

		$this->complete($eDateComplete);
		$this->takeViveaSeats($eDateTaken);
		$this->takeViveaSeats($eDateTakenOther);

		$cCourse = $this->getHomeCourses();

		$this->assertEquals([$eCourseFunded['id']], array_values(array_intersect($cCourse->getIds(), [$eCourseFunded['id'], $eCoursePublic['id'], $eCourseTaken['id']])), 'seule la formation qui a une place finançable reste');

		$eCourseHome = $cCourse->find(fn(\learning\Course $e) => $e->is($eCourseFunded))->first();

		if($this->assertDecorPresent($eCourseHome !== NULL, 'la formation financée est sur l\'accueil') === FALSE) {
			return;
		}

		$this->assertEquals([$eDateFirst['id'], $eDateSecond['id']], array_values($eCourseHome['cDate']->getIds()), 'ses deux premières dates finançables, ni la complète ni celle aux places financées prises');
		$this->assertEquals(1, $eCourseHome['datesMore'], 'une seule date finançable de plus s\'annonce');

	}

	/**
	 * Plus aucune place que VIVEA finance dans le réseau : toutes les formations reviennent, avec
	 * toutes leurs dates proposées.
	 */
	public function testHomeCoursesWithoutViveaFundable(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCoursePublic] = $this->seedCourse(quiz: FALSE);
		[$eCourseTaken] = $this->seedCourse(quiz: FALSE, first: FALSE);

		$this->fundByVivea($eCourseTaken);

		$this->createDate($eCoursePublic, 10);
		$this->createDate($eCoursePublic, 20);
		$eDateTaken = $this->createDate($eCourseTaken, 5);

		$this->takeViveaSeats($eDateTaken);

		if($this->assertNoOtherViveaFundable([$eCoursePublic, $eCourseTaken]) === FALSE) {
			return;
		}

		$cCourse = $this->getHomeCourses();

		$this->assertEquals([$eCourseTaken['id'], $eCoursePublic['id']], array_values(array_intersect($cCourse->getIds(), [$eCoursePublic['id'], $eCourseTaken['id']])), 'les deux formations reviennent, dans l\'ordre de leur date');
		$this->assertEquals(2, $cCourse->find(fn(\learning\Course $e) => $e->is($eCoursePublic))->first()['cDate']->count(), 'avec toutes leurs dates');

	}

	public function testHomeDatePrefersViveaFundable(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCoursePublic] = $this->seedCourse(quiz: FALSE);
		[$eCourseFunded] = $this->seedCourse(quiz: FALSE, first: FALSE);

		$this->fundByVivea($eCourseFunded);

		$eDatePublic = $this->createDate($eCoursePublic, 10);
		$eDateFunded = $this->createDate($eCourseFunded, 20);

		$eUser = $this->createPerson();

		if($this->assertNoOtherViveaFundable([$eCoursePublic, $eCourseFunded]) === FALSE) {
			return;
		}

		$this->assertEquals($eDateFunded['id'], $this->getDate($eUser)['id'], 'la date finançable passe avant une plus proche qui ne l\'est pas');

		$this->takeViveaSeats($eDateFunded);

		$this->assertEquals($eDatePublic['id'], $this->getDate($eUser)['id'], 'sans place finançable, la plus proche revient');

	}

	public function testEmptyCommunityGivesNoDate(): void {

		$this->assertTrue(TrainingLib::getHomeDate(new \structure\Structure(), new \user\User())->empty());

	}

	/**
	 * Les formations de l'encart, bornées aux formations que le test sème plutôt qu'à `TrainingLib::COURSES`,
	 * dont les identifiants sont ceux de la production.
	 */
	private function getHomeCourses(): \Collection {
		return TrainingLib::getHomeCourses($this->eStructureNetwork, \learning\CourseLib::getPublicByCommunity($this->eStructureNetwork)->getIds());
	}

	private function getDate(\user\User $eUser): \learning\Date {
		return TrainingLib::getHomeDate($this->eStructureNetwork, $eUser);
	}

}
?>
