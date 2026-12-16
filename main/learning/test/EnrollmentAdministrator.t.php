<?php
namespace learning;

require_once __DIR__.'/LearningDateFixture.t.php';

/**
 * S'inscrire à une formation ne change pas le téléphone du compte d'un administrateur de la plateforme,
 * qui reçoit son code de connexion et que le panneau du compte refuse de changer depuis une session
 * ouverte (`User::phone.administrator`). L'inscription garde le numéro saisi, et le compte reçoit le
 * reste. Les voies qui écrivent sur un compte sont celles de `DateEnrollmentLib::updateUser()` : la date
 * depuis la fiche, la date depuis la page publique, la formation en ligne, et chacune sur une ligne
 * annulée qui se rouvre.
 *
 * Aucun compte existant n'est touché : deux comptes fictifs en `example.org`, dont l'un entre dans
 * `UserSetting::$admin` en mémoire, le temps du test.
 *
 * Lancement : dev/test package=learning file=EnrollmentAdministrator
 */
class EnrollmentAdministratorTest extends LearningDateFixtureTest {

	const PHONE = '0611111111';

	private array $adminInitial;

	public function setUp(): void {

		parent::setUp();

		$this->adminInitial = \user\UserSetting::$admin;

	}

	public function tearDown(): void {

		\user\UserSetting::$admin = $this->adminInitial;

		parent::tearDown();

	}

	public function testPhone(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eDate] = $this->seedDate();
		$eDatePublic = $this->createDate($eCourse, 12);
		$eCourseOnline = $this->createOnline();

		foreach(['administrateur' => TRUE, 'autre compte' => FALSE] as $account => $super) {

			$eUser = $this->createAccount($super);

			$ways = [
				'date, depuis la fiche' => [
					fn(array $personal) => $this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/dateEnrollment:doCreate', ['date' => (string)$eDate['id']] + $this->getInput($personal)), 'l\'inscription s\'écrit'),
					fn() => DateEnrollmentLib::getByDateAndUser($eDate, $eUser),
				],
				'date, depuis la page publique' => [
					fn(array $personal) => $this->assertTrue($this->executeView($this->getPublicPath($eDatePublic).'/:doCreate', $this->getInput($personal), 'POST') instanceof \stdClass, 'l\'inscription s\'écrit'),
					fn() => DateEnrollmentLib::getByDateAndUser($eDatePublic, $eUser),
				],
				'formation en ligne' => [
					fn(array $personal) => $this->assertEquals(\RedirectAction::class, $this->executePage('learning/enrollment:doCreate', ['course' => (string)$eCourseOnline['id'], 'structure' => ''] + $personal)[0], 'l\'inscription s\'écrit'),
					fn() => $this->getOnline($eCourseOnline, $eUser),
				],
			];

			$day = 10;

			foreach($ways as $way => [$enroll, $getLine]) {

				foreach(['ligne neuve', 'ligne rouverte'] as $state) {

					// Un numéro et une date de naissance par passage : celle-ci dit que le passage a écrit sur le compte
					$day++;
					$personal = ['phone' => '06000000'.$day, 'birthDate' => '1980-05-'.$day] + self::PERSONAL;
					$message = $account.', '.$way.', '.$state;

					$this->actAs($eUser);
					$enroll($personal);
					$this->actAs($this->eUserAdmin);

					$eUserWritten = \user\UserLib::getById($eUser['id']);

					$this->assertEquals($super ? self::PHONE : $personal['phone'], $eUserWritten['phone'], $message.' : le téléphone du compte');
					$this->assertEquals($personal['birthDate'], $eUserWritten['birthDate'], $message.' : le compte reçoit le reste');

					$eLine = $getLine();
					$this->assertEquals($personal['phone'], $eLine['phone'], $message.' : l\'inscription garde le numéro saisi');

					if($state === 'ligne neuve') {

						if($eLine instanceof DateEnrollment) {
							DateEnrollmentLib::cancel($eLine, DateEnrollment::USER);
						} else {
							EnrollmentLib::cancel($eLine);
						}

						$eLineCanceled = $getLine();
						$this->assertEquals([$eLine['id'], 'canceled'], [$eLineCanceled['id'], $eLineCanceled['status']], $message.', décor : la ligne s\'annule');

					} else {
						$this->assertEquals($eLineCanceled['id'], $eLine['id'], $message.', décor : la même ligne se rouvre');
					}

				}

			}

		}

	}

	/**
	 * L'équipe du réseau qui ajoute une personne sous l'adresse e-mail d'un compte n'écrit pas sur lui.
	 */
	public function testByCommunity(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eDate] = $this->seedDate();
		$eUser = $this->createAccount(TRUE);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/dateEnrollment:doCreateByCommunity', [
			'date' => (string)$eDate['id'],
			'lastName' => 'Zztest',
			'firstName' => 'Ajout',
			'email' => $eUser['email'],
			'trainee' => DateEnrollment::EMPLOYEE,
		] + self::PERSONAL), 'l\'équipe ajoute la personne');

		$eUserWritten = \user\UserLib::getById($eUser['id']);
		$this->assertEquals([self::PHONE, NULL], [$eUserWritten['phone'], $eUserWritten['birthDate']], 'le compte ne reçoit rien');

	}

	/**
	 * La phrase qui annonce ce que le compte reçoit excepte le téléphone pour un administrateur, sur les
	 * trois formulaires.
	 */
	public function testNotice(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eDate] = $this->seedDate();
		$eCourseOnline = $this->createOnline();

		foreach(['administrateur' => TRUE, 'autre compte' => FALSE] as $account => $super) {

			$eUser = $this->createAccount($super);

			$this->actAs($eUser);

			$forms = [
				'date, depuis la fiche' => $this->renderPersonal('learning/dateEnrollment:create', ['date' => (string)$eDate['id']]),
				'date, depuis la page publique' => $this->renderRoute($this->getPublicPath($eDate), ['step' => '2']),
				'formation en ligne' => $this->renderPersonal('learning/enrollment:create', ['course' => (string)$eCourseOnline['id']]),
			];

			$this->actAs($this->eUserAdmin);

			foreach($forms as $way => $html) {

				$this->assertEquals(
					[$super, $super === FALSE],
					[str_contains($html, 'pour vos prochaines inscriptions, sauf le téléphone.'), str_contains($html, 'pour vos prochaines inscriptions.')],
					$account.', '.$way
				);

			}

		}

	}

	/**
	 * Une formation du réseau et sa date, retenue au catalogue public pour se lire sans date confirmée.
	 *
	 * @return array{0: Course, 1: Date}
	 */
	private function seedDate(): array {

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		$eCourse['catalog'] = Course::ACCEPTED;
		CourseLib::updateCatalog($eCourse);

		return [$eCourse, $this->createDate($eCourse, 10)];

	}

	/**
	 * Une formation en ligne dont le réseau confirme chaque inscription : seule une demande s'annule.
	 */
	private function createOnline(): Course {

		$this->setOnlineConfirm(\structure\Community::ALWAYS);

		$eCourse = $this->createCourse($this->eStructureNetwork, Course::PUBLISHED, Course::PRIVATE, type: Course::ONLINE);
		$this->createLesson($this->createChapter($eCourse, 'zzTest module'), 'zzTest leçon', 10);

		return $this->getCourse($eCourse['id']);

	}

	private function createAccount(bool $super): \user\User {

		$eUser = $this->createPerson();
		$eUser['phone'] = self::PHONE;
		\user\UserLib::update($eUser, ['phone']);

		if($super) {
			\user\UserSetting::$admin[] = $eUser['id'];
		}

		return $eUser;

	}

	private function getInput(array $personal): array {

		return [
			'commitment' => ['presence', 'cancel', 'conditions'],
			'structure' => '',
			'trainee' => DateEnrollment::FARMER,
		] + $personal;

	}

	/**
	 * Les champs personnels d'un panneau, sur l'élément que sa route prépare.
	 */
	private function renderPersonal(string $path, array $input): string {

		$data = $this->executeView($path, $input);

		if($this->assertTrue($data instanceof \stdClass, $path.' s\'ouvre : '.(is_string($data) ? $data : 'vue')) === FALSE) {
			return '';
		}

		return DateEnrollmentUi::getPersonalFields(new \util\FormUi(), $data->e);

	}

	private function getPublicPath(Date $eDate): string {
		return 'reseau/'.\structure\CommunityLib::getByStructure($this->eStructureNetwork)['fqn'].'/formations/'.$eDate['id'];
	}

	private function getOnline(Course $eCourse, \user\User $eUser): Enrollment {

		return Enrollment::model()
			->select(Enrollment::getSelection())
			->whereCourse($eCourse)
			->whereUser($eUser)
			->get();

	}

}
