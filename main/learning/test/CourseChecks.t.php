<?php
namespace learning;

require_once __DIR__.'/LearningTutorialFixture.t.php';

/**
 * Qui peut s'inscrire à une formation datée d'un réseau (lot L1 des inscriptions, étendu à tous les
 * réseaux le 2026-11-06) : ce que Ouvretaferme vérifie sur la structure (`Course::checks`), réglé par
 * `course:doUpdateChecks`. Les cases que la personne coche elle-même sont des questions
 * d'inscription, que la copie d'une formation emporte.
 *
 * La lecture des conditions se joue ici sur la ferme F3 du décor, sans comptabilité : les conditions
 * de la comptabilité y manquent toutes sans que la comptabilité soit lue. Ce qu'elle lit dans la base
 * d'une structure se vérifie par `company/test/LearningChecksMet.t.php`, hors transaction : ouvrir la
 * base d'une structure peut la migrer, et un DDL validerait la transaction du test.
 *
 * Lancement : dev/test package=learning file=CourseChecks
 */
class CourseChecksTest extends LearningTutorialFixtureTest {

	private ?int $structureSubscriptionInitial;

	public function setUp(): void {

		parent::setUp();

		$this->structureSubscriptionInitial = LearningSetting::$structureSubscription;

	}

	public function tearDown(): void {

		LearningSetting::$structureSubscription = $this->structureSubscriptionInitial;

		parent::tearDown();

	}

	private function createCourseDated(): Course {

		$this->actAs($this->eUserAdmin);

		return $this->createCourse($this->eStructureTutorial, Course::DRAFT, Course::PRIVATE, type: Course::ONSITE);

	}

	private function updateChecks(Course $eCourse, array $input): array {
		return $this->executePage('learning/course:doUpdateChecks', $input + ['id' => (string)$eCourse['id']]);
	}

	/**
	 * La section existe sur une formation datée de tout réseau, pas sur une formation en ligne ; le
	 * régime d'inscription ne s'applique qu'avec un critère posé.
	 */
	public function testAcceptChecks(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		// Le réseau du décor n'est plus celui des tutoriels : rien ne doit tenir à son nom.
		LearningSetting::$structureTutorial = NULL;

		$eCourse = $this->createCourseDated();
		$eCourseOnline = $this->createCourse($this->eStructureTutorial, Course::DRAFT, Course::PRIVATE);

		$this->assertTrue($eCourse->acceptChecks(), 'une formation datée d\'un réseau quelconque');
		$this->assertFalse($eCourseOnline->acceptChecks(), 'une formation en ligne du même réseau');

		$this->assertFalse($eCourse->hasChecks(), 'sans critère, pas de régime');

		$this->assertEquals([\ReloadAction::class, NULL], $this->updateChecks($eCourse, ['checks' => [Course::HAS_ACCOUNTING]]), 'la route écrit sur ce réseau');
		$this->assertTrue($this->getCourse($eCourse['id'])->hasChecks(), 'avec un critère, le régime s\'applique');

		$this->assertTrue($this->updateChecks($eCourseOnline, ['checks' => [Course::HAS_ACCOUNTING]])[0] !== \ReloadAction::class, 'la route refuse une formation en ligne');
		$this->assertEquals(0, $this->getCourse($eCourseOnline['id'])['checks']->get(), 'et n\'écrit rien');

	}

	public function testUpdateChecks(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourse = $this->createCourseDated();

		$this->assertEquals(0, $eCourse['checks']->get(), 'une formation naît sans critère');

		$this->assertEquals([\ReloadAction::class, NULL], $this->updateChecks($eCourse, ['checks' => [Course::HAS_ACCOUNTING, Course::HAS_FINANCIAL_YEAR]]), 'deux critères');
		$this->assertEquals(Course::HAS_ACCOUNTING | Course::HAS_FINANCIAL_YEAR, $this->getCourse($eCourse['id'])['checks']->get(), 'écrits');

		$this->assertEquals(['Comptabilité activée', 'Un exercice ouvert'], CourseUi::getChecksLabels($this->getCourse($eCourse['id'])['checks']), 'lus dans l\'ordre du schéma');

	}

	/**
	 * « Qui peut s'inscrire » s'écrit aussi avec la fiche technique sur une formation datée de réseau
	 * (`CourseLib::getPropertiesSheet()`), et ne s'écrit pas sur une formation en ligne, comme
	 * `doUpdateChecks`.
	 */
	public function testSheetChecks(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourse = $this->createCourseDated();

		// La liste des objectifs, vide, comme le panneau la poste quand on en a retiré toutes les lignes.
		$details = array_fill_keys(CourseLib::getPropertiesDetails(), '') + ['objectiveList' => ['posted' => '1']];

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/course:doUpdateDetails', $details + [
			'id' => (string)$eCourse['id'],
			'checks' => [(string)Course::HAS_ACCOUNTING],
		]), 'la fiche technique passe');

		$this->assertEquals(Course::HAS_ACCOUNTING, $this->getCourse($eCourse['id'])['checks']->get(), 'avec ce qui est vérifié');

		$eCourseOnline = $this->createCourse($this->eStructureTutorial, Course::DRAFT, Course::PRIVATE, type: Course::ONLINE);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/course:doUpdateDetails', $details + [
			'id' => (string)$eCourseOnline['id'],
			'checks' => [(string)Course::HAS_ACCOUNTING],
		]), 'en ligne, la fiche technique passe');

		$this->assertEquals(0, $this->getCourse($eCourseOnline['id'])['checks']->get(), 'sans rien vérifier');

	}

	/**
	 * L'inscription soumise à abonnement se règle dans « Prix et financement » (`Course::reserved`,
	 * `CourseReserved.t.php`) : « Qui peut s'inscrire » ne la propose plus, et ne l'efface ni ne la
	 * pose à l'enregistrement, quoi que poste le panneau. Sans le package subscription, comme dans la
	 * copie publique du dépôt, la réservation se refuse, et il n'y a rien à garder.
	 */
	public function testSubscriptionCheck(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		LearningSetting::$structureSubscription = $this->eStructureTutorial['id'];

		$eCourse = $this->createCourseDated();

		$reserve = $this->executePage('learning/course:doUpdatePrice', [
			'id' => (string)$eCourse['id'],
			'reserved' => (string)Course::HAS_SUBSCRIPTION,
			'paid' => '0',
		]);

		if(\structure\StructureSetting::hasSubscriptionPackage() === FALSE) {
			$this->assertEquals([\FailAction::class, 'Course::reserved.network'], $reserve, 'sans le package subscription, la réservation se refuse');
			return;
		}

		$this->assertEquals([\ReloadAction::class, NULL], $reserve, 'décor : réservée aux abonnés Pilotage');
		$this->assertTrue($this->getCourse($eCourse['id'])->hasSubscriptionCheck(), 'décor : la formation est réservée');

		$this->assertFalse(array_key_exists(Course::HAS_SUBSCRIPTION, CourseUi::p('checks')->values), 'le panneau ne propose plus la case');

		$this->assertEquals([\ReloadAction::class, NULL], $this->updateChecks($eCourse, ['checks' => [Course::HAS_ACCOUNTING]]), 'un critère, sans le bit');
		$this->assertEquals(Course::HAS_SUBSCRIPTION | Course::HAS_ACCOUNTING, $this->getCourse($eCourse['id'])['checks']->get(), 'la réservation reste');

		$this->assertEquals([\ReloadAction::class, NULL], $this->updateChecks($eCourse, []), 'tout décoché');
		$this->assertEquals(Course::HAS_SUBSCRIPTION, $this->getCourse($eCourse['id'])['checks']->get(), 'la réservation reste encore');

		$eCourseOther = $this->createCourseDated();

		$this->assertEquals([\ReloadAction::class, NULL], $this->updateChecks($eCourseOther, ['checks' => [Course::HAS_SUBSCRIPTION, Course::HAS_ACCOUNTING]]), 'un POST forgé qui porte le bit');
		$this->assertEquals(Course::HAS_ACCOUNTING, $this->getCourse($eCourseOther['id'])['checks']->get(), 'ne réserve pas la formation');

		$this->assertEquals([\ReloadAction::class, NULL], $this->updateChecks($eCourseOther, ['checks' => [Course::HAS_SUBSCRIPTION_MANAGEMENT, Course::HAS_ACCOUNTING]]), 'un POST forgé qui porte le bit de Gestion ou Pilotage');
		$this->assertEquals(Course::HAS_ACCOUNTING, $this->getCourse($eCourseOther['id'])['checks']->get(), 'ne réserve pas non plus la formation');

	}

	/**
	 * La fiche ne lit plus l'abonnement dans « Qui peut s'inscrire », que la section
	 * « Prix et financement » porte ; les conditions lues à l'inscription le gardent en tête.
	 */
	public function testSubscriptionCheckFirst(): void {

		$checks = new \Set(Course::HAS_ACCOUNTING | Course::HAS_SUBSCRIPTION);

		$this->assertEquals(['Comptabilité activée'], CourseUi::getChecksLabels($checks), 'les libellés');
		$this->assertEquals([], CourseUi::getChecksLabels(new \Set(Course::HAS_SUBSCRIPTION)), 'réservée sans autre critère, aucun libellé');
		$this->assertEquals('avoir un abonnement Pilotage et avoir activé la comptabilité', CourseUi::getChecksConditions($checks), 'les conditions');
		$this->assertEquals([], CourseUi::getChecksLabels(new \Set(Course::HAS_SUBSCRIPTION_MANAGEMENT)), 'réservée à Gestion ou Pilotage, aucun libellé');
		$this->assertEquals('avoir un abonnement et avoir activé la comptabilité', CourseUi::getChecksConditions(new \Set(Course::HAS_ACCOUNTING | Course::HAS_SUBSCRIPTION_MANAGEMENT)), 'les conditions, Gestion ou Pilotage');

	}

	/**
	 * Le groupe de cases ne pose pas de champ caché (`CheckboxesEmpty`) : tout décocher ne poste rien,
	 * et l'étape `checks.default` en fait l'ensemble vide que la colonne non nulle accepte.
	 */
	public function testChecksEmptied(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourse = $this->createCourseDated();

		$this->updateChecks($eCourse, ['checks' => [Course::HAS_VAT]]);
		$this->assertEquals(Course::HAS_VAT, $this->getCourse($eCourse['id'])['checks']->get(), 'un critère coché');

		$this->assertEquals([\ReloadAction::class, NULL], $this->updateChecks($eCourse, []), 'tout décoché, rien n\'est posté');
		$this->assertEquals(0, $this->getCourse($eCourse['id'])['checks']->get(), 'et la colonne se vide');

	}

	/**
	 * La copie garde « Qui peut s'inscrire » et les questions propres à la formation, cases à cocher
	 * comprises, avec leurs choix ; les questions du réseau ne sont pas dupliquées, la copie les pose
	 * déjà.
	 */
	public function testDuplicate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		LearningSetting::$structureTutorial = NULL;

		$eCourse = $this->createCourseDated();

		$this->updateChecks($eCourse, ['checks' => [Course::HAS_ACCOUNTING, Course::HAS_FINANCIAL_YEAR]]);

		$this->postQuestion(['community' => (string)$this->eStructureTutorial['id']], 'zzTest Question du réseau', EnrollmentQuestion::TEXT);
		$this->postQuestion(['course' => (string)$eCourse['id']], 'zzTest J\'ai les relevés de l\'exercice', EnrollmentQuestion::CHECK);
		$this->postQuestion(['course' => (string)$eCourse['id']], 'zzTest Votre logiciel', EnrollmentQuestion::SINGLE, ['Tableur', 'Autre']);

		$this->assertEquals(\RedirectAction::class, $this->executePage('learning/course:doDuplicate', ['id' => (string)$eCourse['id'], 'community' => (string)$this->eStructureTutorial['id'], 'name' => 'zzTest copie L1'])[0], 'la duplication aboutit');

		$eCourseCopy = Course::model()
			->select(Course::getSelection())
			->whereCommunity($this->eStructureTutorial)
			->whereName('zzTest copie L1')
			->get();

		$this->assertTrue($eCourseCopy->notEmpty(), 'la copie existe');
		$this->assertEquals(Course::HAS_ACCOUNTING | Course::HAS_FINANCIAL_YEAR, $eCourseCopy['checks']->get(), 'la copie garde les critères');

		$cEnrollmentQuestionCopy = EnrollmentQuestionLib::getByCourseOnly($eCourseCopy, EnrollmentQuestion::ENROLLMENT);

		$this->assertEquals(['zzTest J\'ai les relevés de l\'exercice', 'zzTest Votre logiciel'], array_values($cEnrollmentQuestionCopy->getColumn('label')), 'la copie garde ses questions, dans leur ordre');
		$this->assertEquals([EnrollmentQuestion::CHECK, EnrollmentQuestion::SINGLE], array_values($cEnrollmentQuestionCopy->getColumn('type')), 'avec leur type');
		$this->assertEquals(['Tableur', 'Autre'], array_values($cEnrollmentQuestionCopy->last()['cEnrollmentChoice']->getColumn('label')), 'et leurs choix');
		$this->assertEquals(2, EnrollmentQuestionLib::getByCourseOnly($eCourse, EnrollmentQuestion::ENROLLMENT)->count(), 'l\'original garde les siennes');
		$this->assertEquals(1, EnrollmentQuestionLib::getByCommunity($this->eStructureTutorial, EnrollmentQuestion::ENROLLMENT)->count(), 'la question du réseau n\'est pas dupliquée');

	}

	private function postQuestion(array $scope, string $label, string $type, array $choices = []): void {

		$result = $this->executePage('learning/enrollmentQuestion:doCreate', $scope + [
			'label' => $label,
			'type' => $type,
			'required' => '1',
			'choices' => [
				'id' => array_fill(0, count($choices), ''),
				'label' => $choices,
			],
		]);

		$this->assertEquals([\ReloadAction::class, NULL], $result, 'décor : '.$label);

	}

	/**
	 * Ce qui manque à une structure sans comptabilité : les critères de la comptabilité, et les ventes
	 * qu'elle n'enregistre pas. Le rôle de la personne qui s'inscrit se lit sur elle, ici administrateur.
	 */
	public function testChecksMissing(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourse = $this->createCourseDated();
		$eCourseFree = $this->createCourseDated();

		$this->updateChecks($eCourse, ['checks' => [Course::HAS_ACCOUNTING, Course::ACCOUNTANT, Course::HAS_FINANCIAL_YEAR, Course::HAS_SALE, Course::HAS_VAT]]);

		$eStructureFarm = $this->getFarm();

		$cCourse = new \Collection([
			$eCourse['id'] => $this->getCourse($eCourse['id']),
			$eCourseFree['id'] => $this->getCourse($eCourseFree['id']),
		]);

		CourseLib::fillChecksMissing($cCourse, new \Collection([$eStructureFarm['id'] => $eStructureFarm]));

		$this->assertEquals(
			Course::HAS_ACCOUNTING | Course::HAS_FINANCIAL_YEAR | Course::HAS_SALE | Course::HAS_VAT,
			$cCourse[$eCourse['id']]['checksMissing'][$eStructureFarm['id']]->get(),
			'il manque la comptabilité et ce qu\'elle lit, et les ventes ; l\'administrateur a le rôle'
		);

		$this->assertEquals(0, $cCourse[$eCourseFree['id']]['checksMissing'][$eStructureFarm['id']]->get(), 'une formation sans critère ne refuse personne');

	}

}
?>
