<?php
namespace learning;

require_once __DIR__.'/LearningDateFixture.t.php';

/**
 * Un encadrant lit la fiche de sa formation (lot G74 du chantier groupe, élargi par G201 le
 * 2026-12-10) : membre du réseau, fiche active liée à son compte, rattachée à la formation, brouillon
 * compris. Il y lit toutes les dates. Il ne lit que la fiche : ni les leçons ni l'inscription, que
 * `canRead()` garde.
 *
 * La formation du décor est privée, ouverte aux seuls membres sans fenêtre : un simple membre ne la
 * lit pas, et rien d'autre que la ligne d'encadrant n'ouvre la fiche au formateur.
 *
 * Lancement : dev/test package=learning file=CourseSupervisorRead
 */
class CourseSupervisorReadTest extends LearningDateFixtureTest {

	const EMAIL_TRAINER = 'zztest.formateur-g74@example.org';

	private \user\User $eUserTrainer;

	/**
	 * L'encadrant lit la fiche et toutes ses dates, sans gagner les leçons ni l'inscription. Un autre
	 * membre du réseau ne la lit pas.
	 */
	public function testReads(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eDate] = $this->seedTrainer();
		$eDateOther = $this->createDate($eCourse, 8);

		$eUserMember = $this->createUser('zztest.membre-g74@example.org');
		$this->actAs($this->eUserAdmin);
		$this->join($eUserMember, $this->eStructureNetwork, 'member');

		$this->actAs($eUserMember);
		$eCourseMember = $this->getCourse($eCourse['id']);
		$this->assertFalse($eCourseMember->assertTraineeRead(), 'un simple membre ne lit pas la formation privée');
		$this->assertFalse($this->executeView('formation/'.$eCourse['id'], []) instanceof \stdClass, 'et sa fiche ne s\'ouvre pas');
		$canCreateMember = $this->newDateEnrollment($eDate, $eUserMember)->canCreate();

		$this->actAs($this->eUserTrainer);
		$eCourseTrainer = $this->getCourse($eCourse['id']);
		$this->assertTrue($eCourseTrainer->assertTraineeRead(), 'l\'encadrant lit la fiche');
		$this->assertFalse($eCourseTrainer->canRead(), 'sans lire la formation');
		$this->assertFalse($eCourseTrainer->canReadLessons(), 'ni ses leçons');
		$this->assertEquals($canCreateMember, $this->newDateEnrollment($eDate, $this->eUserTrainer)->canCreate(), 'et sans autre droit d\'inscription qu\'un membre');

		$data = $this->executeView('formation/'.$eCourse['id'], []);

		if($this->assertTrue($data instanceof \stdClass, 'la fiche s\'ouvre') === FALSE) {
			return;
		}

		$this->assertEquals([$eDate['id'], $eDateOther['id']], $data->cDate->getIds(), 'avec la date qu\'il anime et l\'autre date, sans formateur');

	}

	/**
	 * Sur Mes formations, le titre d'une date animée mène à la fiche quand la fiche s'ouvre, et
	 * seulement alors, sans place confirmée, pour que la porte réponde par la date animée seule.
	 */
	public function testMineReadable(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eDate] = $this->seedTrainer();
		$eDateDraft = $this->seedDraft();

		$this->actAs($this->eUserTrainer);

		$cDate = $this->getSupervised();
		$this->assertEquals([$eDate['id'], $eDateDraft['id']], $cDate->getIds(), 'les deux dates animées se lisent');

		foreach($cDate as $eDateRead) {
			$this->assertEquals(
				$this->getCourse($eDateRead['course']['id'])->assertTraineeRead(),
				$eDateRead['course']['isReadable'],
				'le titre de la date '.$eDateRead['id'].' mène à la fiche si et seulement si elle s\'ouvre'
			);
		}

		$this->assertTrue($cDate->find(fn(Date $e) => $e->is($eDate))->first()['course']['isReadable'], 'formation publiée, le titre mène à la fiche');
		$this->assertTrue($cDate->find(fn(Date $e) => $e->is($eDateDraft))->first()['course']['isReadable'], 'brouillon aussi, qu\'il encadre');

	}

	/**
	 * Mes formations ne coûte pas une requête de plus par date animée.
	 */
	public function testMineQueries(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eDate, $eSupervisor] = $this->seedTrainer();

		$this->actAs($this->eUserTrainer);
		$this->getSupervised();
		$queriesOne = $this->countQueries(fn() => $this->getSupervised());

		$this->actAs($this->eUserAdmin);

		foreach([6, 7, 9] as $offset) {
			$this->setSupervisor($this->createDate($eCourse, $offset), $eSupervisor);
		}

		$this->actAs($this->eUserTrainer);
		$this->assertEquals(4, $this->getSupervised()->count(), 'quatre dates animées');
		$queriesFour = $this->countQueries(fn() => $this->getSupervised());

		$this->assertEquals($queriesOne, $queriesFour, 'autant de requêtes avec quatre dates qu\'avec une ('.$queriesOne.')');

	}

	/**
	 * La date passée garde la fiche au formateur, comme une place confirmée (décidé le 2026-11-07) ;
	 * la fiche ne montre plus de date.
	 */
	public function testPast(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eDate] = $this->seedTrainer();
		$this->moveDate($eDate, -3);

		$this->actAs($this->eUserTrainer);
		$this->assertTrue($this->getCourse($eCourse['id'])->assertTraineeRead(), 'date passée, la fiche reste ouverte');

		$data = $this->executeView('formation/'.$eCourse['id'], []);

		if($this->assertTrue($data instanceof \stdClass, 'la fiche s\'ouvre') === FALSE) {
			return;
		}

		$this->assertEquals([], $data->cDate->getIds(), 'sans date à montrer');

	}

	/**
	 * Retirée de la date, ou la date annulée, la personne encadre toujours et lit la fiche. Retirée
	 * de la formation, sa fiche désactivée, son compte sorti du réseau : la fiche se referme.
	 */
	public function testClosed(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eDate, $eSupervisor] = $this->seedTrainer();

		$this->actAs($this->eUserAdmin);
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/date:doUpdateSupervisor', ['id' => (string)$eDate['id'], 'supervisor' => '']), 'la fiche est retirée de la date');
		$this->actAs($this->eUserTrainer);
		$this->assertTrue($this->getCourse($eCourse['id'])->assertTraineeRead(), 'encadrant de la formation sans date, il lit la fiche');

		$this->actAs($this->eUserAdmin);
		$eStaff = StaffLib::getByCourse($eCourse)->find(fn(Staff $e) => $e['supervisor']->is($eSupervisor))->first();
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/staff:doDelete', ['id' => (string)$eStaff['id']]), 'il est retiré de la formation');
		$this->assertRefused($eCourse, 'retiré de la formation');

		$this->actAs($this->eUserAdmin);
		$this->attachStaff($eCourse, $eSupervisor);
		$this->setSupervisor($eDate, $eSupervisor);

		$this->actAs($this->eUserAdmin);
		$data = $this->executeView('learning/supervisor:doUpdateStatus', ['id' => (string)$eSupervisor['id'], 'status' => Supervisor::INACTIVE], 'POST');
		$this->assertTrue($data instanceof \stdClass, 'la fiche est désactivée');
		$this->assertRefused($eCourse, 'fiche désactivée');

		$this->actAs($this->eUserAdmin);
		$data = $this->executeView('learning/supervisor:doUpdateStatus', ['id' => (string)$eSupervisor['id'], 'status' => Supervisor::ACTIVE], 'POST');
		$this->assertTrue($data instanceof \stdClass, 'la fiche est réactivée');
		$this->leave($this->eUserTrainer, $this->eStructureNetwork);
		$this->assertRefused($eCourse, 'sorti du réseau');

		$this->actAs($this->eUserAdmin);
		$this->join($this->eUserTrainer, $this->eStructureNetwork, 'member');
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/date:doCancel', ['id' => (string)$eDate['id']]), 'la date est annulée');
		$this->actAs($this->eUserTrainer);
		$this->assertTrue($this->getCourse($eCourse['id'])->assertTraineeRead(), 'date annulée, il encadre toujours et lit la fiche');

	}

	/**
	 * Le réseau fermé aux formations referme la fiche ; le brouillon la laisse à qui l'encadre
	 * (décidé le 2026-12-10).
	 */
	public function testState(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedTrainer();

		$this->setLearning(FALSE);
		$this->assertRefused($eCourse, 'réseau fermé aux formations');
		$this->setLearning(TRUE);

		$this->actAs($this->eUserAdmin);
		$this->setDraft($eCourse);
		$this->actAs($this->eUserTrainer);
		$this->assertTrue($this->getCourse($eCourse['id'])->assertTraineeRead(), 'brouillon, l\'encadrant lit la fiche');

	}

	/**
	 * Une fiche du groupe de formation, liée au compte membre des deux réseaux, posée sur la date, que
	 * le produit refuse (`Date::supervisor.owned`), n'ouvre pas la fiche de la formation du réseau.
	 */
	public function testOtherNetworkSupervisor(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eDate] = $this->seedTrainer();

		$eStructureOther = $this->getCommunity(self::COMMUNITY_EDUCATION);

		$this->actAs($this->eUserAdmin);
		$this->join($this->eUserTrainer, $eStructureOther, 'student');

		$eSupervisorOther = new Supervisor([
			'community' => $eStructureOther,
			'name' => 'zzTest Formateur B',
			'email' => self::EMAIL_TRAINER,
		]);

		// Hors build() : la fiche de B n'est saisie que pour être liée au compte, ce que `create()` fait
		// par l'adresse vérifiée. build() aurait vérifié le nom et l'adresse, fixés ici.
		SupervisorLib::create($eSupervisorOther);

		// Hors build() et hors Lib : l'étape `Date::supervisor.owned` refuse une fiche qui n'est pas une
		// personne de la formation, et c'est précisément ce cas que la requête doit écarter.
		Date::model()->update($eDate, ['supervisor' => $eSupervisorOther]);

		// Sa fiche du réseau, sur la formation, se retire : seule reste celle de l'autre réseau.
		$this->actAs($this->eUserAdmin);
		$eStaff = StaffLib::getByCourse($eCourse)->first();
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/staff:doDelete', ['id' => (string)$eStaff['id']]), 'sa fiche du réseau est retirée de la formation');

		$this->assertRefused($eCourse, 'fiche d\'un autre réseau que la formation');

	}

	private function assertRefused(Course $eCourse, string $message): void {

		$this->actAs($this->eUserTrainer);

		$this->assertFalse($this->getCourse($eCourse['id'])->assertTraineeRead(), $message.', la fiche ne s\'ouvre pas');
		$this->assertFalse($this->executeView('formation/'.$eCourse['id'], []) instanceof \stdClass, $message.', la page refuse la fiche');

	}

	private function newDateEnrollment(Date $eDate, \user\User $eUser): DateEnrollment {

		return new DateEnrollment([
			'user' => $eUser,
			'date' => $this->getDateWithCourse($eDate),
		]);

	}

	private function getDateWithCourse(Date $eDate): Date {

		return Date::model()
			->select(Date::getSelection())
			->whereId($eDate['id'])
			->get();

	}

	/**
	 * Une seconde formation du réseau, au brouillon, dont le formateur anime une date.
	 */
	private function seedDraft(): Date {

		[$eCourse] = $this->seedCourse(quiz: FALSE, first: FALSE);
		$eDate = $this->createDate($eCourse, 7);

		$this->actAs($this->eUserAdmin);

		$eSupervisor = $this->getSupervisorByEmail();
		$this->attachStaff($eCourse, $eSupervisor);
		$this->setSupervisor($eDate, $eSupervisor);
		$this->setDraft($eCourse);

		return $eDate;

	}

	private function setDraft(Course $eCourse): void {

		$eCourse = $this->getCourse($eCourse['id']);

		$fw = new \FailWatch();

		$eCourse->build(['status'], ['status' => Course::DRAFT]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('dépublication refusée : '.json_encode($this->getFails($fw))));

		CourseLib::update($eCourse, ['status']);

	}

	/**
	 * Le décor : un compte formateur membre du réseau, une fiche du réseau liée à son adresse,
	 * rattachée à la formation privée publiée et posée sur une date à venir.
	 *
	 * @return array{0: Course, 1: Date, 2: Supervisor}
	 */
	private function seedTrainer(): array {

		[$eCourse] = $this->seedCourse(quiz: FALSE);
		$eDate = $this->createDate($eCourse, 5);

		$this->eUserTrainer = $this->createUser(self::EMAIL_TRAINER);

		$this->actAs($this->eUserAdmin);
		$this->join($this->eUserTrainer, $this->eStructureNetwork, 'member');

		$result = $this->executePage('learning/supervisor:doCreate', [
			'community' => (string)$this->eStructureNetwork['id'],
			'name' => 'zzTest Formateur',
			'role' => 'formateur',
			'description' => '',
			'email' => self::EMAIL_TRAINER,
			'handicap' => '0',
			'contact' => '0'
		]);
		$this->assertEquals([\ReloadAction::class, NULL], $result, 'la fiche du formateur est saisie');

		$eSupervisor = $this->getSupervisorByEmail();
		$this->assertEquals($this->eUserTrainer['id'], $eSupervisor['user']['id'], 'la fiche est liée au compte par son adresse vérifiée');

		$this->attachStaff($eCourse, $eSupervisor);
		$this->setSupervisor($eDate, $eSupervisor);

		return [$eCourse, $eDate, $eSupervisor];

	}

	private function attachStaff(Course $eCourse, Supervisor $eSupervisor): void {

		$result = $this->executePage('learning/staff:doCreate', [
			'course' => (string)$eCourse['id'],
			'source' => 'pick',
			'supervisor' => (string)$eSupervisor['id'],
			'role' => 'formateur',
			'contact' => '0'
		]);

		$this->assertEquals([\ReloadAction::class, NULL], $result, 'le formateur est rattaché à la formation '.$eCourse['id']);

	}

	private function setSupervisor(Date $eDate, Supervisor $eSupervisor): void {

		$result = $this->executePage('learning/date:doUpdateSupervisor', [
			'id' => (string)$eDate['id'],
			'supervisor' => (string)$eSupervisor['id']
		]);

		$this->assertEquals([\ReloadAction::class, NULL], $result, 'le formateur anime la date '.$eDate['id']);

	}

	private function getSupervisorByEmail(): Supervisor {

		return Supervisor::model()
			->select(Supervisor::getSelection())
			->whereCommunity($this->eStructureNetwork)
			->whereEmail(self::EMAIL_TRAINER)
			->get();

	}

	/**
	 * Les dates de la section « Dates à animer », par la route de Mes formations.
	 */
	private function getSupervised(): \Collection {

		$data = $this->executeView('mes-formations', []);

		if($data instanceof \stdClass) {
			return $data->cDateSupervised;
		}

		throw new \Exception('/mes-formations ne s\'ouvre pas : '.$data);

	}

	/**
	 * Le décor bascule la fonctionnalité du réseau par le Lib, sans `build()` : la valeur est celle que
	 * le test veut, le refus d'éteindre se juge dans `CommunityFeature.t.php`.
	 */
	private function setLearning(bool $value): void {

		$eFeature = \structure\FeatureLib::readByStructure($this->eStructureNetwork);
		$eFeature['hasCommunityLearning'] = $value;

		\structure\FeatureLib::update($eFeature, ['hasCommunityLearning']);

		\structure\FeatureLib::forgetAll();

	}

}
?>
