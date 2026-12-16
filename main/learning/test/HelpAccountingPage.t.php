<?php
namespace learning;

require_once __DIR__.'/LearningTutorialFixture.t.php';

/**
 * La formation pour tenir sa comptabilité dans Ouvretaferme, `/aide/formations-comptabilite` : ce
 * que la page prépare pour le visiteur, quand elle n'existe pas, sa recherche et le retour de ses
 * leçons.
 *
 * Le réseau des tutoriels est celui du décor (`LearningTutorialFixtureTest`), et chaque méthode y pose
 * sa formation dans `LearningSetting::$courseAccounting`, que `tearDown()` rend.
 *
 * Lancement : dev/test package=learning file=HelpAccountingPage
 */
class HelpAccountingPageTest extends LearningTutorialFixtureTest {

	private ?int $courseAccountingInitial;

	public function setUp(): void {

		parent::setUp();

		$this->courseAccountingInitial = LearningSetting::$courseAccounting;

	}

	public function tearDown(): void {

		LearningSetting::$courseAccounting = $this->courseAccountingInitial;

		parent::tearDown();

	}

	/**
	 * Seule la formation réglée paraît, avec ses modules et ses leçons, et le visiteur sans compte la
	 * lit. Ni l'aide ni un autre tutoriel n'y sont, et elle reste au sommaire des tutoriels.
	 */
	public function testSummary(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$eCourseTutorial = $this->createCourse($this->eStructureTutorial, Course::PUBLISHED, Course::PRIVATE);
		$eCourseAccounting = $this->createCourse($this->eStructureTutorial, Course::PUBLISHED, Course::PRIVATE);
		$eChapter = $this->createChapter($eCourseAccounting, 'zzTest module de comptabilité');
		$eLesson = $this->createLessonWritten($eChapter, 'zzTest leçon de comptabilité', 3);

		LearningSetting::$courseAccounting = $eCourseAccounting['id'];

		$this->actAs(new \user\User());

		$data = $this->executeView('aide/formations-comptabilite', []);

		$this->assertTrue($data instanceof \stdClass, 'la page répond au visiteur sans compte');
		$this->assertEquals([$eCourseAccounting['id']], $data->cCourse->getIds(), 'seule la formation réglée paraît, pas le tutoriel '.$eCourseTutorial['id']);

		$eChapterRead = $data->cCourse->first()['cChapter'][$eChapter['id']];

		$this->assertEquals([$eLesson['id']], $eChapterRead['cLesson']->getIds(), 'sa leçon, dans son module');
		$this->assertEquals($eLesson['id'], $eChapterRead['eLessonFirst']['id'], 'le module mène à sa leçon');
		$this->assertEquals([], $data->faqsByChapter, 'aucune question de la FAQ');

		$this->assertTrue(in_array($eCourseAccounting['id'], CourseLib::getTutorial($this->eStructureTutorial)->getIds(), TRUE), 'elle reste au sommaire des tutoriels');

	}

	/**
	 * Sans réglage, sur une formation en brouillon, hors du réseau des tutoriels ou sans réseau,
	 * l'adresse et sa recherche n'existent pas.
	 */
	public function testNotExists(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$eCourseDraft = $this->createCourse($this->eStructureTutorial, Course::DRAFT, Course::PRIVATE);
		$eCourseOther = $this->createCourse($this->getCommunity(self::COMMUNITY_EDUCATION), Course::PUBLISHED, Course::PRIVATE);
		$eCoursePublished = $this->createCourse($this->eStructureTutorial, Course::PUBLISHED, Course::PRIVATE);

		$this->actAs(new \user\User());

		$cases = [
			'sans réglage' => NULL,
			'en brouillon' => $eCourseDraft['id'],
			'hors du réseau des tutoriels' => $eCourseOther['id'],
		];

		foreach($cases as $label => $courseId) {

			LearningSetting::$courseAccounting = $courseId;

			$this->assertEquals(\NotExistsAction::class, $this->executeView('aide/formations-comptabilite', []), $label.', la page n\'existe pas');
			$this->assertEquals(\NotExistsAction::class, $this->executeView('learning/help:accountingQuery', ['query' => 'zzTest'], 'POST'), $label.', sa recherche non plus');

		}

		LearningSetting::$courseAccounting = $eCoursePublished['id'];
		LearningSetting::$structureTutorial = NULL;

		$this->assertEquals(\NotExistsAction::class, $this->executeView('aide/formations-comptabilite', []), 'sans réseau des tutoriels, la page n\'existe pas');
		$this->assertEquals(\NotExistsAction::class, $this->executeView('learning/help:accountingQuery', ['query' => 'zzTest'], 'POST'), 'ni sa recherche');

	}

	/**
	 * La recherche ne lit que les leçons de la formation réglée, et celle de l'aide jamais elles.
	 */
	public function testSearch(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$eLessonTutorial = $this->createLessonWritten($this->createChapter($this->createCourse($this->eStructureTutorial, Course::PUBLISHED, Course::PRIVATE), 'zzTest module du tutoriel'), 'zzTest zzcherche du tutoriel', 3);

		$eCourseAccounting = $this->createCourse($this->eStructureTutorial, Course::PUBLISHED, Course::PRIVATE);
		$eLessonAccounting = $this->createLessonWritten($this->createChapter($eCourseAccounting, 'zzTest module de comptabilité'), 'zzTest zzcherche de comptabilité', 3);

		$eCourseHelp = $this->createCourse($this->eStructureTutorial, Course::PUBLISHED, Course::PRIVATE);
		$this->updateHelp($eCourseHelp);
		$eLessonHelp = $this->createLessonWritten($this->createChapter($eCourseHelp, 'zzTest module de l\'aide'), 'zzTest zzcherche de l\'aide', 3);

		LearningSetting::$courseAccounting = $eCourseAccounting['id'];

		$this->actAs(new \user\User());

		$this->assertEquals([$eLessonAccounting['id']], $this->getFound($this->search('learning/help:accountingQuery', 'zzcherche')), 'la formation ne trouve que sa leçon, ni '.$eLessonTutorial['id'].' ni '.$eLessonHelp['id']);
		$this->assertEquals([$eLessonHelp['id']], $this->getFound($this->search('learning/help:query', 'zzcherche')), 'l\'aide ne trouve que la sienne');

	}

	/**
	 * Une leçon de la formation réglée ramène à sa page, même quand elle est seule dans sa formation ;
	 * un autre tutoriel ne le fait pas (`LessonUi::getBack()`).
	 */
	public function testLessonBack(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$eCourseAccounting = $this->createCourse($this->eStructureTutorial, Course::PUBLISHED, Course::PRIVATE);
		$eLessonAccounting = $this->createLessonWritten($this->createChapter($eCourseAccounting, 'zzTest module de comptabilité'), 'zzTest leçon de comptabilité', 3);

		$eLessonTutorial = $this->createLessonWritten($this->createChapter($this->createCourse($this->eStructureTutorial, Course::PUBLISHED, Course::PRIVATE), 'zzTest module du tutoriel'), 'zzTest leçon du tutoriel', 3);

		LearningSetting::$courseAccounting = $eCourseAccounting['id'];

		$this->actAs(new \user\User());

		$data = $this->executeView('formation/lecon/'.$eLessonAccounting['id'], ['id' => $eLessonAccounting['id']]);

		$this->assertTrue($data instanceof \stdClass, 'la leçon se lit sans compte');
		$this->assertEquals([FALSE, TRUE], [$data->eCourse['isHelp'], $data->eCourse['isAccountingHelp']], 'elle est de la formation de comptabilité, pas de l\'aide');

		$data = $this->executeView('formation/lecon/'.$eLessonTutorial['id'], ['id' => $eLessonTutorial['id']]);

		$this->assertFalse($data->eCourse['isAccountingHelp'], 'un autre tutoriel n\'en est pas');

		$this->assertFalse(new Course()->isAccountingHelp(), 'une formation vide n\'en est pas, même sans réglage');

		LearningSetting::$courseAccounting = NULL;

		$this->assertFalse(new Course()->isAccountingHelp(), 'ni sur un réglage nul');

	}

	private function updateHelp(Course $eCourse): void {

		$fw = new \FailWatch();

		$eCourse->build(['help'], ['help' => TRUE]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('aide refusée : '.json_encode($fw->get())));

		CourseLib::update($eCourse, ['help']);

	}

	private function search(string $route, string $query): \stdClass {

		$data = $this->executeView($route, ['query' => $query], 'POST');

		if(is_string($data)) {
			throw new \Exception('la recherche lève '.$data);
		}

		return $data;

	}

	/**
	 * @return int[] les leçons trouvées par leur nom
	 */
	private function getFound(\stdClass $data): array {

		$found = [];

		foreach($data->cCourse as $eCourse) {
			foreach($eCourse['cChapter'] as $eChapter) {
				foreach($eChapter['cLesson'] as $eLesson) {
					if($eLesson['found']) {
						$found[] = $eLesson['id'];
					}
				}
			}
		}

		return $found;

	}

}
?>
