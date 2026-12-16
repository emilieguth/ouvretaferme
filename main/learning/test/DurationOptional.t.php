<?php
namespace learning;

require_once __DIR__.'/LearningNetworkFixture.t.php';

/**
 * La durée d'une leçon est facultative partout (décision du 11/12) : là où elle manque, les totaux
 * restent nuls au lieu de zéro et ne comptent que les leçons qui en ont une. Les règles de
 * publication et d'enregistrement sont éprouvées dans `Classified.t.php`.
 *
 * Le conseil de l'étape « La formation » du parcours de création reçoit l'inventaire que
 * « Avant de publier » réclamera.
 */
class DurationOptionalTest extends LearningNetworkFixtureTest {

	/**
	 * L'inventaire que la page prépare pour le conseil de l'étape « La formation ». À la création,
	 * rien n'est écrit : la présentation, la thématique et le prix manquent, et une leçon pour une
	 * formation en ligne. Une formation rouverte à cette étape reçoit l'inventaire du panneau
	 * « Avant de publier », où une leçon sans durée ne manque pas ; rien ne manque une fois le prix posé.
	 */
	public function testStartTip(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$this->assertEquals([['summary', 'theme', 'price'], [], TRUE], $this->getStartMissing('learning/course:create', ['community' => (string)self::COMMUNITY_NETWORK, 'type' => Course::ONLINE]), 'en ligne, à la création, tout manque, une leçon et le prix compris');
		$this->assertEquals([['summary', 'theme', 'price'], [], FALSE], $this->getStartMissing('learning/course:create', ['community' => (string)self::COMMUNITY_NETWORK, 'type' => Course::ONSITE]), 'en présentiel, aucune leçon n\'est réclamée');

		$eCourse = $this->createCourse($this->eStructureNetwork, Course::DRAFT, Course::PRIVATE, type: Course::ONLINE);
		$eLesson = $this->createLessonUntimed($this->createChapter($eCourse, 'zzTest module'), 'zzTest leçon sans durée');

		$this->assertEquals(NULL, $eLesson['minutes'], 'décor : la leçon n\'a pas de durée');

		$data = $this->executeView('learning/course:publish', ['id' => (string)$eCourse['id']]);

		$this->assertEquals([['price'], [], FALSE], [$data->propertiesMissing, $data->cLessonMissing->getIds(), $data->programEmpty], 'le panneau ne réclame que le prix, pas la durée');
		$this->assertEquals([['price'], [], FALSE], $this->getStartMissing('formation/'.$eCourse['id'].'/demarrer', ['etape' => 'formation']), 'rouverte, le conseil reçoit l\'inventaire du panneau');

		$this->setFree($eCourse);

		$this->assertEquals([[], [], FALSE], $this->getStartMissing('formation/'.$eCourse['id'].'/demarrer', ['etape' => 'formation']), 'rien ne manque, le conseil se tait');

	}

	/**
	 * « Mes formations » : les leçons restantes sans durée ne font pas « il reste 0 min ».
	 */
	public function testMineRemaining(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$this->join($this->eUserReader, $this->eStructureNetwork, 'member');

		$eCourse = $this->createCourse($this->eStructureNetwork, Course::PUBLISHED, Course::ACCEPTED);
		$eChapter = $this->createChapter($eCourse, 'zzTest module');
		$eLessonTimed = $this->createLessonWritten($eChapter, 'zzTest leçon estimée', 10);
		$this->createLessonUntimed($eChapter, 'zzTest leçon sans durée');

		$this->actAs($this->eUserReader);

		ProgressLib::done($this->enrollReader($eCourse), $eLessonTimed);

		$data = $this->executeView('mes-formations', []);

		if($this->assertDecorPresent($data instanceof \stdClass and $data->cCourseRunning->offsetExists($eCourse['id']), '/mes-formations range la formation commencée dans « À suivre »') === FALSE) {
			return;
		}

		$eCourseRunning = $data->cCourseRunning[$eCourse['id']];

		$this->assertEquals([1, NULL], [$eCourseRunning['remaining'], $eCourseRunning['remainingMinutes']], 'une leçon reste, sans durée à annoncer');

	}

	/**
	 * Un stagiaire qui n'a validé que la leçon sans durée : la leçon compte, mais ni la durée de
	 * leçons ni la durée retenue, qui restent nulles au lieu de zéro, et le total de la formation ne
	 * compte que la leçon estimée.
	 */
	public function testTrackUntimed(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$this->join($this->eUserReader, $this->eStructureNetwork, 'member');

		$eCourse = $this->createCourse($this->eStructureNetwork, Course::PUBLISHED, Course::ACCEPTED);
		$eChapter = $this->createChapter($eCourse, 'zzTest module');
		$this->createLessonWritten($eChapter, 'zzTest leçon estimée', 10);
		$eLessonUntimed = $this->createLessonUntimed($eChapter, 'zzTest leçon sans durée');

		$this->actAs($this->eUserReader);

		ProgressLib::done($this->enrollReader($eCourse), $eLessonUntimed);

		$eCourse = $this->getCourse($eCourse['id']);
		$cChapter = ChapterLib::getByCourse($eCourse);
		LessonLib::fillChapterFormat($cChapter);
		$eCourse['lessons'] = ChapterLib::countLessons($cChapter);

		$eUser = $this->getUser($this->eUserReader['id']);
		$cUser = new \Collection([$eUser['id'] => $eUser]);

		ProgressLib::fillTrack($eCourse, $cChapter, $cUser);
		ProgressLib::fillDetail($eCourse, $cChapter, $cUser);
		ProgressLib::fillSummary($cChapter, $cUser);
		DateEnrollmentLib::fillAttended($eCourse, $cUser);

		$this->assertEquals([1, NULL, 10, NULL], [$eUser['validated'], $eUser['minutesValidated'], $eUser['minutesAll'], $eUser['minutesRetained']], 'la leçon validée compte, pas sa durée absente');

	}

	/**
	 * L'inventaire de ce qui manque pour publier, tel que la page du parcours de création le pose
	 * sur la formation : les propriétés, les identifiants des leçons incomplètes, le programme vide.
	 */
	private function getStartMissing(string $path, array $get): array {

		$data = $this->executeView($path, $get);

		[$properties, $cLesson, $programEmpty] = $data->eCourse['missingForPublication'];

		return [$properties, $cLesson->getIds(), $programEmpty];

	}

	/** Une leçon écrite, dont la durée est retirée par le chemin de l'écran. */
	private function createLessonUntimed(Chapter $eChapter, string $name): Lesson {

		$eLesson = $this->getLesson($this->createLessonWritten($eChapter, $name, 1)['id']);

		$fw = new \FailWatch();

		$eLesson->build(['minutes'], ['minutes' => '']);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('durée retirée refusée : '.json_encode($fw->get())));

		LessonLib::update($eLesson, ['minutes']);

		return $this->getLesson($eLesson['id']);

	}

}
?>
