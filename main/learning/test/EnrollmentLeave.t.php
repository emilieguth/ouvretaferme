<?php
namespace learning;

require_once __DIR__.'/LearningNetworkFixture.t.php';

/**
 * La personne quitte une formation en ligne qu'elle suit (`enrollment:doLeave`, décidé le 2026-12-11) :
 * l'inscription passe à `CANCELED` avec le jour du départ, la progression reste, et l'inscription
 * suivante la lui rend sur la même ligne. L'équipe lit le départ dans le suivi, sous la grille
 * (`EnrollmentLib::getLeftLearners()`).
 *
 * Le décor est celui de `LearningNetworkFixture.t.php` : le réseau G3, dont le compte `USER_ADMIN` est
 * conseiller, et le lecteur fictif, membre d'une ferme rattachée. Tout s'écrit dans la transaction du
 * test.
 *
 * Lancement : dev/test package=learning file=EnrollmentLeave
 */
class EnrollmentLeaveTest extends LearningNetworkFixtureTest {

	/**
	 * Le lecteur quitte la formation : la ligne se ferme et se date, la lecture se perd, la
	 * progression reste. Ni un autre compte ni un second clic ne quittent pour lui.
	 */
	public function testLeave(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eLesson] = $this->seedOnline();

		$eEnrollment = $this->enroll($eCourse);
		ProgressLib::done($eEnrollment, $eLesson);

		$this->assertEquals([\NotAllowedAction::class, NULL], $this->executePage('learning/enrollment:doLeave', ['id' => (string)$eEnrollment['id']]), 'l\'équipe ne quitte pas pour le lecteur');

		$this->actAs($this->eUserReader);

		$this->assertTrue($this->getEnrollment($eEnrollment['id'])->assertLeave(), 'la fiche propose de quitter');
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/enrollment:doLeave', ['id' => (string)$eEnrollment['id']]), 'le lecteur quitte la formation');

		$eEnrollmentLeft = $this->getEnrollment($eEnrollment['id']);

		$this->assertEquals(Enrollment::CANCELED, $eEnrollmentLeft['status'], 'l\'inscription est fermée');
		$this->assertEquals(\Clock::date(), substr((string)$eEnrollmentLeft['canceledAt'], 0, 10), 'datée du jour');
		$this->assertTrue($eEnrollmentLeft['confirmedAt'] !== NULL, 'le jour de l\'inscription reste');
		$this->assertFalse(EnrollmentLib::isEnrolled($this->eUserReader, $eCourse), 'la lecture se perd');
		$this->assertEquals(1, $this->countProgress($eCourse), 'la progression reste');

		$this->assertEquals([\NotExpectedAction::class, NULL], $this->executePage('learning/enrollment:doLeave', ['id' => (string)$eEnrollment['id']]), 'une formation quittée ne se quitte pas deux fois');

		$this->actAs($this->eUserAdmin);

	}

	/**
	 * Le compte d'une autre structure, inscrit lui aussi, poste l'identifiant de la ligne du lecteur :
	 * la route le refuse, et la ligne reste confirmée.
	 */
	public function testLeaveOther(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedOnline();

		$eEnrollment = $this->enroll($eCourse);

		$eUserOther = $this->seedOther();
		$this->join($eUserOther, $this->getOtherFarm());

		$eEnrollmentOther = $this->enrollReader($eCourse, $eUserOther);

		$this->actAs($eUserOther);

		$this->assertTrue($this->getEnrollment($eEnrollmentOther['id'])->assertLeave(), 'le compte tiers quitterait sa propre ligne');
		$this->assertEquals([\NotAllowedAction::class, NULL], $this->executePage('learning/enrollment:doLeave', ['id' => (string)$eEnrollment['id']]), 'pas celle du lecteur');

		$this->actAs($this->eUserAdmin);

		$this->assertEquals([Enrollment::CONFIRMED, NULL], [$this->getEnrollment($eEnrollment['id'])['status'], $this->getEnrollment($eEnrollment['id'])['canceledAt']], 'la ligne du lecteur reste confirmée');

	}

	/**
	 * L'équipe lit le départ sous la grille, sous la même ferme : le jour et ce que le lecteur a
	 * suivi. Une demande annulée n'y entre pas, n'ayant jamais été confirmée.
	 */
	public function testTrack(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eLesson] = $this->seedOnline();

		$eEnrollment = $this->enroll($eCourse);
		ProgressLib::done($eEnrollment, $eLesson);

		EnrollmentLib::leave($this->getEnrollment($eEnrollment['id']));

		// Une demande annulée, celle du conseiller, écrite en direct : aucun geste n'annule une demande
		// d'un autre compte que le sien sans passer par l'équipe.
		$eEnrollmentRequest = new Enrollment([
			'user' => $this->eUserAdmin,
			'course' => $eCourse,
			'structure' => new \structure\Structure(),
			'status' => Enrollment::CANCELED,
			'fundingRequested' => FALSE,
			'confirmedAt' => NULL,
		]);

		Enrollment::model()->insert($eEnrollmentRequest);

		$data = $this->executeView('formation/'.$eCourse['id'].'/suivi', ['id' => (string)$eCourse['id']]);

		if($this->assertTrue($data instanceof \stdClass, 'le conseiller lit le suivi ('.(is_string($data) ? $data : 'vue').')') === FALSE) {
			return;
		}

		$this->assertFalse($data->cUser->offsetExists($this->eUserReader['id']), 'le lecteur sort de la grille');
		$this->assertEquals([$this->eUserReader['id']], array_keys($data->cUserLeft->getArrayCopy()), 'il est seul parmi ceux qui ont quitté la formation');

		$eUserLeft = $data->cUserLeft[$this->eUserReader['id']];

		$this->assertEquals(\Clock::date(), substr((string)$eUserLeft['leftAt'], 0, 10), 'avec le jour du départ');
		$this->assertEquals(1, $eUserLeft['followed'], 'et sa leçon suivie');

		$this->assertEquals([$this->eUserReader['id']], array_keys(EnrollmentLib::getLeftLearners($eCourse, $this->eStructureFarm)->getArrayCopy()), 'sous sa ferme, il y est');
		$this->assertTrue(EnrollmentLib::getLeftLearners($eCourse, $this->getOtherFarm())->empty(), 'sous une autre ferme, non');

	}

	/**
	 * Le lecteur s'inscrit de nouveau : la même ligne se rouvre, sans jour de départ, et sa
	 * progression lui revient.
	 */
	public function testEnrollAgain(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eLesson] = $this->seedOnline();

		$eEnrollment = $this->enroll($eCourse);
		ProgressLib::done($eEnrollment, $eLesson);

		EnrollmentLib::leave($this->getEnrollment($eEnrollment['id']));

		$eEnrollmentAgain = $this->enroll($eCourse);

		$this->assertEquals($eEnrollment['id'], $eEnrollmentAgain['id'], 'la même ligne se rouvre');
		$this->assertEquals([Enrollment::CONFIRMED, NULL], [$eEnrollmentAgain['status'], $eEnrollmentAgain['canceledAt']], 'confirmée, sans jour de départ');
		$this->assertTrue(EnrollmentLib::getLeftLearners($eCourse)->empty(), 'il ne figure plus parmi ceux qui ont quitté la formation');

		$cUser = EnrollmentLib::getLearners($eCourse);
		ProgressLib::fillTrack($eCourse, ChapterLib::getByCourse($eCourse), $cUser);

		$this->assertEquals(1, $cUser[$this->eUserReader['id']]['followed'], 'sa leçon suivie lui revient');

	}

	/**
	 * Le Bilan compte une inscription quittée au mois de sa confirmation (décidé le 2026-12-11) : le
	 * départ ne réécrit pas les mois passés, et la réinscription rouvre la même ligne sans la compter
	 * deux fois ni la déplacer.
	 */
	public function testUsage(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedOnline();

		$eEnrollment = $this->enroll($eCourse);

		// Hors de `build()` : le cas veut une confirmation d'un mois passé, qu'aucun geste ne date.
		Enrollment::model()->update($eEnrollment, ['confirmedAt' => '2026-11-05 10:00:00']);

		EnrollmentLib::leave($this->getEnrollment($eEnrollment['id']));

		$this->assertEquals(['2026-11-01' => 1], EnrollmentLib::countBySteps($eCourse, '2026-11-01', '2026-12-31', UsageLib::MONTH), 'quittée, l\'inscription reste comptée en novembre');
		$this->assertEquals('2026-11-05', EnrollmentLib::getFirstConfirmedAt($eCourse), 'et ouvre toujours la période du Bilan');

		$this->enroll($eCourse);

		$this->assertEquals(['2026-11-01' => 1], EnrollmentLib::countBySteps($eCourse, '2026-11-01', '2026-12-31', UsageLib::MONTH), 'réinscrit, une seule inscription, toujours en novembre');

		// Le réseau confirme chaque inscription : la réinscription rouvre la ligne en demande.
		EnrollmentLib::leave($this->getEnrollment($eEnrollment['id']));

		$onlineConfirm = \structure\CommunityLib::getByStructure($this->eStructureNetwork)['learningOnlineConfirm'];
		$this->setOnlineConfirm(\structure\Community::ALWAYS);

		// Sous le lecteur : l'équipe, qui écrit la formation, n'est jamais mise en demande.
		$this->actAs($this->eUserReader);
		EnrollmentLib::create(new Enrollment(['user' => $this->eUserReader, 'course' => $this->getCourse($eCourse['id']), 'structure' => $this->eStructureFarm]));
		$this->actAs($this->eUserAdmin);

		$this->setOnlineConfirm($onlineConfirm);

		$eEnrollmentRequested = $this->getEnrollment($eEnrollment['id']);

		$this->assertEquals([Enrollment::REQUESTED, '2026-11-05 10:00:00'], [$eEnrollmentRequested['status'], $eEnrollmentRequested['confirmedAt']], 'rouverte en demande, la ligne garde le jour de sa confirmation');

		EnrollmentLib::confirm($eEnrollmentRequested);

		$this->assertEquals(['2026-11-01' => 1], EnrollmentLib::countBySteps($eCourse, '2026-11-01', '2026-12-31', UsageLib::MONTH), 'demande confirmée après un départ, toujours en novembre');

	}

	/**
	 * Une formation que tous ses inscrits ont quittée garde son Bilan, et le taux d'achèvement compte
	 * les partis (décidé le 2026-12-11) sans dépasser 100 %.
	 */
	public function testUsageLeft(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eLesson] = $this->seedOnline();

		$eEnrollment = $this->enroll($eCourse);
		ProgressLib::done($eEnrollment, $eLesson);

		EnrollmentLib::leave($this->getEnrollment($eEnrollment['id']));

		$usage = $this->getUsage($eCourse);

		$this->assertEquals([0, 1, 1, 100], [$usage['readers'], $usage['readersEver'], $usage['readersCompleted'], $usage['completionRate']], 'le seul inscrit parti, qui avait tout suivi');
		$this->assertTrue(new UsageUi()->getSeason($eCourse, $usage, 'enrolled') !== '', 'le Bilan s\'affiche, sa période se choisit');

		// Hors de `build()` : la réinscription d'une formation sur demande rouvre la ligne en demande.
		Enrollment::model()->update($eEnrollment, ['status' => Enrollment::REQUESTED, 'canceledAt' => NULL]);

		$usage = $this->getUsage($eCourse);

		$this->assertEquals([0, 1, 100], [$usage['readers'], $usage['readersEver'], $usage['completionRate']], 'rouverte en demande, elle reste comptée');

		// Hors de `build()` : une demande annulée jamais confirmée, que seule l'équipe produit.
		$eEnrollmentRequest = new Enrollment([
			'user' => $this->eUserAdmin,
			'course' => $eCourse,
			'structure' => new \structure\Structure(),
			'status' => Enrollment::CANCELED,
			'fundingRequested' => FALSE,
			'confirmedAt' => NULL,
		]);

		Enrollment::model()->insert($eEnrollmentRequest);

		$this->assertEquals(1, $this->getUsage($eCourse)['readersEver'], 'une demande annulée jamais confirmée n\'entre pas au compte');

		// Hors de `build()` : la même personne confirmée, inscrite sans avoir rien suivi.
		Enrollment::model()->update($eEnrollmentRequest, ['status' => Enrollment::CONFIRMED, 'confirmedAt' => new \Sql('NOW()')]);

		$usage = $this->getUsage($eCourse);

		$this->assertEquals([1, 2, 1, 50], [$usage['readers'], $usage['readersEver'], $usage['readersCompleted'], $usage['completionRate']], 'un inscrit et une partie qui avait tout suivi : la moitié');

	}

	private function getUsage(Course $eCourse): array {

		EnrollmentLib::fillReaders(new \Collection([$eCourse]));

		return UsageLib::get($eCourse, ChapterLib::getByCourse($eCourse), 'all', UsageLib::MONTH);

	}

	/**
	 * Une personne partie ne reçoit plus l'annonce d'une ouverture (décidé le 2026-12-11) ; une
	 * demande annulée, qui n'est pas un départ, la reçoit comme avant.
	 */
	public function testAnnounce(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedOnline();

		$this->join($this->eUserReader, $this->eStructureNetwork, 'member');
		\structure\MemberLib::clearCache();

		$cShare = new \Collection([ShareLib::getMembersByCourse($eCourse)]);

		$this->assertTrue(ShareLib::getAnnounceTargets($eCourse, $cShare)->offsetExists($this->eUserReader['id']), 'membre non inscrit, le lecteur reçoit l\'annonce');

		$eEnrollment = $this->enroll($eCourse);

		EnrollmentLib::leave($this->getEnrollment($eEnrollment['id']));

		$this->assertFalse(ShareLib::getAnnounceTargets($eCourse, $cShare)->offsetExists($this->eUserReader['id']), 'parti, il ne la reçoit plus');

		// Hors de `build()` : après le départ, une demande rouverte puis annulée garde le jour de la
		// confirmation (`create()`), sans jour de départ.
		Enrollment::model()->update($eEnrollment, ['canceledAt' => NULL]);

		$this->assertFalse(ShareLib::getAnnounceTargets($eCourse, $cShare)->offsetExists($this->eUserReader['id']), 'sa demande d\'après le départ annulée, il reste parti');
		$this->assertTrue(EnrollmentLib::getLeftLearners($eCourse)->offsetExists($this->eUserReader['id']), 'comme dans le suivi');

		// Hors de `build()` : la même ligne en demande annulée, que seule l'équipe produit.
		Enrollment::model()->update($eEnrollment, ['confirmedAt' => NULL, 'canceledAt' => NULL]);

		$this->assertTrue(ShareLib::getAnnounceTargets($eCourse, $cShare)->offsetExists($this->eUserReader['id']), 'une demande annulée la reçoit comme avant');

	}

	/**
	 * Quitter une formation ne retire pas l'attestation (décidé le 2026-12-11) : la fiche et la route
	 * lisent l'inscription quittée, et la route juge encore les leçons suivies.
	 */
	public function testAttestation(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eLesson] = $this->seedOnline();
		$this->createLessonWritten($this->createChapter($eCourse, 'zzTest module 2'), 'zzTest leçon 2', 10);

		$eEnrollment = $this->enroll($eCourse);
		ProgressLib::done($eEnrollment, $eLesson);

		EnrollmentLib::leave($this->getEnrollment($eEnrollment['id']));

		$this->actAs($this->eUserReader);

		$this->assertEquals(\NotAllowedAction::class, $this->executeView('formation/'.$eCourse['id'].'/attestation', []), 'partie, la personne passe la garde de l\'inscription ; une leçon sur deux, la formation n\'est pas finie');

		$data = $this->executeView('formation/'.$eCourse['id'], ['id' => (string)$eCourse['id']]);

		if($this->assertTrue($data instanceof \stdClass, 'la fiche se prépare ('.(is_string($data) ? $data : 'vue').')')) {

			$eEnrollmentLeft = $data->eCourse['eEnrollmentLeft'];

			$this->assertEquals($eEnrollment['id'], $eEnrollmentLeft['id'], 'la fiche lit l\'inscription quittée');

			$eCourse['lessons'] = 2;
			$eCourse['done'] = 2;

			$this->assertTrue($eCourse->acceptAttestation($eEnrollmentLeft), 'deux leçons sur deux : l\'attestation reste');

		}

		// Hors de `build()` : la formation retirée après le départ ne se lit plus, même pour l'attestation.
		Course::model()->update($eCourse, ['status' => Course::DRAFT]);

		$this->assertEquals(\NotExpectedAction::class, $this->executeView('formation/'.$eCourse['id'].'/attestation', []), 'formation dépubliée : la personne partie n\'a plus d\'attestation');

		$this->actAs($this->eUserAdmin);

	}

	/**
	 * Une formation à dates se quitte par sa date : la route la refuse.
	 */
	public function testDated(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourse = $this->seed(Course::REMOTE);

		// Hors de `create()`, qui refuse une formation à dates : l'inscription y suit une date confirmée.
		$eEnrollment = new Enrollment([
			'user' => $this->eUserReader,
			'course' => $eCourse,
			'structure' => new \structure\Structure(),
			'status' => Enrollment::CONFIRMED,
			'fundingRequested' => NULL,
			'confirmedAt' => \Clock::datetime(),
		]);

		Enrollment::model()->insert($eEnrollment);

		$this->actAs($this->eUserReader);

		$this->assertFalse($this->getEnrollment($eEnrollment['id'])->assertLeave(), 'la fiche ne propose pas de quitter');
		$this->assertEquals([\NotExpectedAction::class, NULL], $this->executePage('learning/enrollment:doLeave', ['id' => (string)$eEnrollment['id']]), 'la route refuse');
		$this->assertEquals(Enrollment::CONFIRMED, $this->getEnrollment($eEnrollment['id'])['status'], 'l\'inscription reste');

		$this->actAs($this->eUserAdmin);

	}

	/**
	 * La formation d'un groupe reste lisible sans inscription : rien ne s'y quitte.
	 */
	public function testGroup(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$eCourse = $this->createCourse($this->getCommunity(self::COMMUNITY_EDUCATION), Course::PUBLISHED, Course::PRIVATE);

		// Hors de `create()` : le cas veut une inscription confirmée, quelle que soit la voie qui l'a ouverte.
		$eEnrollment = new Enrollment([
			'user' => $this->eUserAdmin,
			'course' => $eCourse,
			'structure' => new \structure\Structure(),
			'status' => Enrollment::CONFIRMED,
			'fundingRequested' => NULL,
			'confirmedAt' => \Clock::datetime(),
		]);

		Enrollment::model()->insert($eEnrollment);

		$this->assertFalse($this->getEnrollment($eEnrollment['id'])->assertLeave(), 'la fiche ne propose pas de quitter');
		$this->assertEquals([\NotExpectedAction::class, NULL], $this->executePage('learning/enrollment:doLeave', ['id' => (string)$eEnrollment['id']]), 'la route refuse');
		$this->assertEquals(Enrollment::CONFIRMED, $this->getEnrollment($eEnrollment['id'])['status'], 'l\'inscription reste');

	}

	/**
	 * Une formation en ligne du réseau ouverte aux membres, avec une leçon écrite.
	 *
	 * @return array{0: Course, 1: Lesson}
	 */
	private function seedOnline(): array {

		$eCourse = $this->seed();
		$this->assertEquals([], $this->shareNetwork($eCourse), 'décor : formation ouverte aux membres du réseau');

		$eChapter = $this->createChapter($eCourse, 'zzTest module');
		$eLesson = $this->createLessonWritten($eChapter, 'zzTest leçon', 10);

		return [$eCourse, $eLesson];

	}

	private function enroll(Course $eCourse): Enrollment {

		EnrollmentLib::create(new Enrollment(['user' => $this->eUserReader, 'course' => $eCourse, 'structure' => $this->eStructureFarm]));

		return $this->getEnrollment(EnrollmentLib::getByUserAndCourse($this->eUserReader, $eCourse)['id']);

	}

	/**
	 * Un compte d'une autre ferme du réseau, créé une fois et repris ensuite, comme le lecteur du décor.
	 */
	private function seedOther(): \user\User {

		$eUser = \user\User::model()
			->select(\user\User::getSelection())
			->whereEmail('zztest.lecteur-tiers@example.org')
			->get();

		if($eUser->notEmpty()) {
			return $eUser;
		}

		$eUser = new \user\User([
			'firstName' => 'zzTest',
			'lastName' => 'Tiers',
			'email' => 'zztest.lecteur-tiers@example.org',
			'visibility' => \user\User::PRIVATE,
			'roleCustomer' => FALSE,
			'roleProducer' => TRUE,
			'roleConsultant' => FALSE,
			'roleTeacher' => FALSE
		]);

		$fw = new \FailWatch();

		\user\UserLib::create($eUser);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('création du compte tiers refusée : '.json_encode($fw->get())));

		return $this->getUser($eUser['id']);

	}

	private function getEnrollment(int $id): Enrollment {

		return Enrollment::model()
			->select(Enrollment::getSelection())
			->whereId($id)
			->get();

	}

	private function countProgress(Course $eCourse): int {

		return Progress::model()
			->whereCourse($eCourse)
			->whereUser($this->eUserReader)
			->count();

	}

}
?>
