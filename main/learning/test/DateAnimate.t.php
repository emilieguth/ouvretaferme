<?php
namespace learning;

require_once __DIR__.'/LearningDateFixture.t.php';

/**
 * La vue croisée des formateurs (lot G72 du chantier groupe). Le formateur membre du réseau prend,
 * depuis Mes formations, une date sans formateur d'une formation qu'il encadre (`doAnimate`) : la
 * fiche écrite est toujours la sienne, jamais une valeur postée, et la date se relit sous verrou.
 *
 * Le décor reprend celui de `DateSupervise.t.php` (lot G71) : la fiche est saisie par le conseiller
 * du réseau à l'adresse vérifiée d'un compte fictif, qui la lie à ce compte, puis rattachée à la
 * formation. La date, elle, reste sans formateur.
 *
 * Lancement : dev/test package=learning file=DateAnimate
 */
class DateAnimateTest extends LearningDateFixtureTest {

	const EMAIL_TRAINER = 'zztest.formateur-g72@example.org';
	const EMAIL_COLLEAGUE = 'zztest.collegue-g72@example.org';

	private \user\User $eUserTrainer;

	/**
	 * Le formateur prend la date : elle passe des dates sans formateur aux siennes. Un second clic de
	 * la même fiche réussit sans rien changer.
	 */
	public function testAnimate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eDate, $eSupervisor] = $this->seedTrainer();

		$this->actAs($this->eUserTrainer);

		$data = $this->getMine();
		$this->assertEquals([$eDate['id']], $data->cDateAnimable->getIds(), 'la date sans formateur est proposée');
		$this->assertEquals([], $data->cDateSupervised->getIds(), 'et il n\'en anime aucune');

		$this->assertEquals([\ReloadAction::class, NULL], $this->animate($eDate), 'il la prend');
		$this->assertEquals($eSupervisor['id'], $this->readSupervisor($eDate), 'sa fiche anime la date');

		$data = $this->getMine();
		$this->assertEquals([], $data->cDateAnimable->getIds(), 'la date n\'est plus proposée');
		$this->assertEquals([$eDate['id']], $data->cDateSupervised->getIds(), 'elle est parmi celles qu\'il anime');

		$this->assertEquals([\ReloadAction::class, NULL], $this->animate($eDate), 'un second clic réussit');
		$this->assertEquals($eSupervisor['id'], $this->readSupervisor($eDate), 'sans rien changer');

	}

	/**
	 * Le droit tient à la fiche active liée au compte, à son rattachement à la formation et à
	 * l'adhésion : sans l'un d'eux, la date n'est pas proposée et le geste est refusé sans rien écrire.
	 */
	public function testNotAllowed(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eDate, $eSupervisor] = $this->seedTrainer();

		// Une formation datée du même réseau, que la fiche n'encadre pas.
		$eCourseOther = $this->createCourse($this->eStructureNetwork, Course::PUBLISHED, Course::PRIVATE, type: Course::REMOTE);
		$eDateOther = $this->createDate($eCourseOther, 7);

		$this->actAs($this->eUserTrainer);
		$this->assertEquals([$eDate['id']], $this->getMine()->cDateAnimable->getIds(), 'seule la date de la formation qu\'il encadre est proposée');
		$this->assertEquals([\NotAllowedAction::class, NULL], $this->animate($eDateOther), 'la date d\'une formation qu\'il n\'encadre pas est refusée');
		$this->assertEquals(NULL, $this->readSupervisor($eDateOther), 'et reste sans formateur');

		$eUserOther = $this->createUser('zztest.membre-g72@example.org');
		$this->join($eUserOther, $this->eStructureNetwork, 'member');
		$this->actAs($eUserOther);
		$this->assertEquals([], $this->getMine()->cDateAnimable->getIds(), 'un membre sans fiche ne se voit rien proposer');
		$this->assertEquals([\NotAllowedAction::class, NULL], $this->animate($eDate), 'et le geste lui est refusé');

		$this->actAs($this->eUserAdmin);
		$this->leave($this->eUserTrainer, $this->eStructureNetwork);

		$this->actAs($this->eUserTrainer);
		$this->assertEquals([], $this->getMine()->cDateAnimable->getIds(), 'sorti du réseau, rien n\'est proposé');
		$this->assertEquals([\NotAllowedAction::class, NULL], $this->animate($eDate), 'et le geste est refusé');

		$this->actAs($this->eUserAdmin);
		$this->join($this->eUserTrainer, $this->eStructureNetwork, 'member');

		$data = $this->executeView('learning/supervisor:doUpdateStatus', ['id' => (string)$eSupervisor['id'], 'status' => Supervisor::INACTIVE], 'POST');
		$this->assertTrue($data instanceof \stdClass, 'la fiche est désactivée');

		$this->actAs($this->eUserTrainer);
		$this->assertEquals([], $this->getMine()->cDateAnimable->getIds(), 'fiche désactivée, rien n\'est proposé');
		$this->assertEquals([\NotAllowedAction::class, NULL], $this->animate($eDate), 'et le geste est refusé');

		$this->assertEquals(NULL, $this->readSupervisor($eDate), 'aucun refus n\'a écrit de formateur');

	}

	/**
	 * Un compte sans adhésion ne se voit rien proposer, sans requête de dates, et le geste lui est
	 * refusé même avec une fiche liée qui encadre la formation.
	 */
	public function testNoMembership(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eDate] = $this->seedTrainer(join: FALSE);

		$this->actAs($this->eUserTrainer);

		$this->assertEquals(0, \structure\MemberLib::getOnline()->count(), 'le formateur n\'a aucune adhésion');
		$this->assertEquals([], DateLib::getAnimableOnline()->getIds(), 'aucune date proposée');
		$this->assertEquals([\NotAllowedAction::class, NULL], $this->animate($eDate), 'le geste est refusé');
		$this->assertEquals(NULL, $this->readSupervisor($eDate), 'sans rien écrire');

	}

	/**
	 * Une fiche d'un autre réseau que celui de la formation, ou de l'équipe Ouvretaferme, ne prend pas
	 * la date : le produit ne les rattache pas à la formation, la porte les refuse quand même.
	 */
	public function testOtherNetworkSupervisor(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eDate] = $this->seedTrainer();

		$this->actAs($this->eUserTrainer);

		$eDate = $this->getDateAsPage($eDate);
		$this->assertTrue($eDate->canAnimate(), 'la fiche du réseau de la formation ouvre le geste');

		$eDate['eSupervisorOnline']['community'] = $this->getCommunity(self::COMMUNITY_EDUCATION);
		$this->assertFalse($eDate->canAnimate(), 'une fiche du groupe de formation ne l\'ouvre pas');

		$eDate['eSupervisorOnline']['community'] = new \structure\Structure();
		$this->assertFalse($eDate->canAnimate(), 'une fiche de l\'équipe Ouvretaferme non plus');

		$eDateTeam = new Date([
			'course' => new Course(['community' => new \structure\Structure()]),
			'eSupervisorOnline' => $eDate['eSupervisorOnline'],
		]);
		$this->assertFalse($eDateTeam->canAnimate(), 'ni une formation sans réseau');

	}

	/**
	 * Une date annulée, une date passée, un réseau fermé aux formations : le geste est refusé par
	 * l'état, et la date n'est pas proposée.
	 */
	public function testClosed(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eDate] = $this->seedTrainer();
		$eDatePast = $this->moveDate($this->createDate($eCourse, 6), -2);

		$this->actAs($this->eUserTrainer);
		$this->assertEquals([$eDate['id']], $this->getMine()->cDateAnimable->getIds(), 'la date passée n\'est pas proposée');
		$this->assertEquals([\NotExpectedAction::class, NULL], $this->animate($eDatePast), 'et le geste la refuse');

		$this->setLearning(FALSE);
		$this->actAs($this->eUserTrainer);
		$this->assertEquals([], $this->getMine()->cDateAnimable->getIds(), 'réseau fermé aux formations, rien n\'est proposé');
		$this->assertEquals([\NotExpectedAction::class, NULL], $this->animate($eDate), 'et le geste est refusé');
		$this->setLearning(TRUE);

		$this->actAs($this->eUserAdmin);
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/date:doCancel', ['id' => (string)$eDate['id']]), 'la date est annulée');

		$this->actAs($this->eUserTrainer);
		$this->assertEquals([], $this->getMine()->cDateAnimable->getIds(), 'la date annulée n\'est plus proposée');
		$this->assertEquals([\NotExpectedAction::class, NULL], $this->animate($eDate), 'et le geste la refuse');

		$this->assertEquals(NULL, $this->readSupervisor($eDate), 'sans rien écrire');
		$this->assertEquals(NULL, $this->readSupervisor($eDatePast), 'ni sur la date passée');

	}

	/**
	 * Une fiche postée est ignorée : la date reçoit celle du compte, jamais celle d'un collègue de la
	 * formation qu'on ferait animer sans son accord.
	 */
	public function testPostedSupervisorIgnored(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eDate, $eSupervisor] = $this->seedTrainer();
		$eSupervisorColleague = $this->createColleague($eCourse);

		$this->actAs($this->eUserTrainer);
		$this->assertEquals([\ReloadAction::class, NULL], $this->animate($eDate, ['supervisor' => (string)$eSupervisorColleague['id']]), 'le geste réussit');
		$this->assertEquals($eSupervisor['id'], $this->readSupervisor($eDate), 'avec la fiche du compte, pas celle postée');

	}

	/**
	 * Deux fiches du même compte dans le réseau, toutes deux rattachées à la formation : la plus
	 * ancienne est retenue, pour qu'un même geste écrive toujours la même.
	 */
	public function testTwoSupervisors(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eDate, $eSupervisor] = $this->seedTrainer();

		$this->actAs($this->eUserAdmin);

		$eSupervisorSecond = new Supervisor([
			'community' => $this->eStructureNetwork,
			'name' => 'zzTest Formateur bis',
			'email' => self::EMAIL_TRAINER,
		]);

		// Hors build() : la seconde fiche n'est saisie que pour être liée au même compte, ce que `create()`
		// fait par l'adresse vérifiée. build() aurait vérifié le nom et l'adresse, fixés ici.
		SupervisorLib::create($eSupervisorSecond);

		$this->assertEquals($this->eUserTrainer['id'], $eSupervisorSecond['user']['id'], 'la seconde fiche est liée au même compte');
		$this->addStaff($eCourse, $eSupervisorSecond);

		$this->actAs($this->eUserTrainer);
		$this->assertEquals([\ReloadAction::class, NULL], $this->animate($eDate), 'le geste réussit');
		$this->assertEquals(min($eSupervisor['id'], $eSupervisorSecond['id']), $this->readSupervisor($eDate), 'avec la fiche la plus ancienne');

	}

	/**
	 * Une personne retirée de la formation entre l'écran et l'écriture : `update()` la refuse sous le
	 * verrou de la formation, le refus remonte par le `FailWatch` et rien n'est écrit.
	 */
	public function testOwnedUnderLock(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eDate, $eSupervisor] = $this->seedTrainer();

		$this->actAs($this->eUserTrainer);
		$eDate = $this->getDateAsPage($eDate);

		$eStaff = Staff::model()
			->select(['id', 'course', 'supervisor'])
			->whereCourse($eCourse)
			->whereSupervisor($eSupervisor)
			->get();

		StaffLib::delete($eStaff);

		$fw = new \FailWatch();

		$eDate->build(['supervisor'], ['supervisor' => $eDate['eSupervisorOnline']['id']]);
		$this->assertEquals([], $this->getFails($fw), 'la fiche passe la construction, la liste lue avant le retrait la contient');

		DateLib::animate($eDate);

		$this->assertEquals([['Date::supervisor.owned', 'supervisor']], $this->getFails($fw), 'l\'écriture la refuse sous verrou');
		$this->assertEquals(NULL, $this->readSupervisor($eDate), 'et n\'écrit rien');

	}

	/**
	 * Deux formateurs sur la même date : l'élément est lu sans formateur, un collègue la prend avant
	 * l'écriture. La relecture sous verrou le voit, le geste dit qu'un autre l'anime et ne change rien.
	 */
	public function testTaken(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eDate] = $this->seedTrainer();
		$eSupervisorColleague = $this->createColleague($eCourse);

		$this->actAs($this->eUserTrainer);
		$eDateShown = $this->getDateAsPage($eDate);

		$this->actAs($this->eUserAdmin);
		$this->setSupervisor($eDate, $eSupervisorColleague);

		$this->actAs($this->eUserTrainer);

		$fw = new \FailWatch();

		$eDateShown->build(['supervisor'], ['supervisor' => $eDateShown['eSupervisorOnline']['id']]);
		DateLib::animate($eDateShown);

		$this->assertEquals([['Date::supervisor.taken', 'supervisor']], $this->getFails($fw), 'un autre l\'anime');
		$this->assertEquals($eSupervisorColleague['id'], $this->readSupervisor($eDate), 'la date garde le collègue');

		$result = $this->executePage('learning/date:doAnimate', ['id' => (string)$eDate['id']], data: $data);
		$this->assertEquals([\ViewAction::class, NULL], $result, 'par la route, le refus répond par la vue qui affiche l\'erreur');
		$this->assertEquals([], $data->cDateAnimable->getIds(), 'avec les dates qu\'il peut prendre, sans celle-ci');
		$this->assertEquals($eSupervisorColleague['id'], $this->readSupervisor($eDate), 'toujours sans rien changer');

	}

	/**
	 * Le décor : un compte formateur, membre du réseau (sauf `$join` à faux), une fiche du réseau
	 * liée à son adresse, rattachée à la formation, et une date à venir sans formateur.
	 *
	 * @return array{0: Course, 1: Date, 2: Supervisor}
	 */
	private function seedTrainer(bool $join = TRUE): array {

		[$eCourse] = $this->seedCourse(quiz: FALSE);
		$eDate = $this->createDate($eCourse, 5);

		$this->eUserTrainer = $this->createUser(self::EMAIL_TRAINER);

		$this->actAs($this->eUserAdmin);

		if($join) {
			$this->join($this->eUserTrainer, $this->eStructureNetwork, 'member');
		}

		$eSupervisor = $this->createSupervisor('zzTest Formateur', self::EMAIL_TRAINER);
		$this->assertEquals($this->eUserTrainer['id'], $eSupervisor['user']['id'], 'la fiche est liée au compte par son adresse vérifiée');

		$this->addStaff($eCourse, $eSupervisor);

		return [$eCourse, $eDate, $eSupervisor];

	}

	/**
	 * Un collègue rattaché à la même formation, fiche sans compte.
	 */
	private function createColleague(Course $eCourse): Supervisor {

		$this->actAs($this->eUserAdmin);

		$eSupervisor = $this->createSupervisor('zzTest Collègue', self::EMAIL_COLLEAGUE);
		$this->addStaff($eCourse, $eSupervisor);

		return $eSupervisor;

	}

	private function createSupervisor(string $name, string $email): Supervisor {

		$result = $this->executePage('learning/supervisor:doCreate', [
			'community' => (string)$this->eStructureNetwork['id'],
			'name' => $name,
			'role' => 'formateur',
			'description' => '',
			'email' => $email,
			'handicap' => '0',
			'contact' => '0'
		]);
		$this->assertEquals([\ReloadAction::class, NULL], $result, 'la fiche '.$name.' est saisie');

		return Supervisor::model()
			->select(Supervisor::getSelection())
			->whereCommunity($this->eStructureNetwork)
			->whereEmail($email)
			->sort(['id' => SORT_ASC])
			->get();

	}

	private function addStaff(Course $eCourse, Supervisor $eSupervisor): void {

		$result = $this->executePage('learning/staff:doCreate', [
			'course' => (string)$eCourse['id'],
			'source' => 'pick',
			'supervisor' => (string)$eSupervisor['id'],
			'role' => 'formateur',
			'contact' => '0'
		]);
		$this->assertEquals([\ReloadAction::class, NULL], $result, 'la fiche '.$eSupervisor['id'].' est rattachée à la formation');

	}

	private function setSupervisor(Date $eDate, Supervisor $eSupervisor): void {

		$result = $this->executePage('learning/date:doUpdateSupervisor', [
			'id' => (string)$eDate['id'],
			'supervisor' => (string)$eSupervisor['id']
		]);

		$this->assertEquals([\ReloadAction::class, NULL], $result, 'la fiche '.$eSupervisor['id'].' anime la date '.$eDate['id']);

	}

	/**
	 * « Je l'anime », comme le bouton le poste, avec ce que `$input` y ajoute.
	 */
	private function animate(Date $eDate, array $input = []): array {
		return $this->executePage('learning/date:doAnimate', ['id' => (string)$eDate['id']] + $input);
	}

	private function readSupervisor(Date $eDate): ?int {

		$eSupervisor = Date::model()
			->select('supervisor')
			->whereId($eDate['id'])
			->get()['supervisor'];

		return $eSupervisor->empty() ? NULL : $eSupervisor['id'];

	}

	/**
	 * La date telle que l'action la lit, avec la fiche du compte connecté et les personnes de la
	 * formation.
	 */
	private function getDateAsPage(Date $eDate): Date {

		$eDate = DateLib::getById($eDate['id']);

		DateLib::fillSupervisorOnline(new \Collection([$eDate]));
		$eDate['cStaff'] = StaffLib::getByCourse($eDate['course']);

		return $eDate;

	}

	private function getMine(): \stdClass {

		$data = $this->executeView('mes-formations', []);

		if($data instanceof \stdClass) {
			return $data;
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
