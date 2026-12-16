<?php
namespace learning;

require_once __DIR__.'/LearningTutorialFixture.t.php';
require_once __DIR__.'/../../../base/structure/test/FeatureFixture.php';

/**
 * La fonctionnalité d'une leçon de tutoriel (lot G62) : la clé qu'elle porte, et ce que la fonctionnalité
 * est pour le lecteur, lancée, en bêta pour une de ses structures ou pas encore. La leçon ne se cache
 * jamais : elle se marque.
 *
 * Les fonctionnalités sont celles de `base/structure/test/FeatureFixture.php`, l'une lancée, l'autre en
 * bêta pour la seule ferme F1 du décor, que `setUp()` inscrit seules aux événements `getFeatures` et
 * `getFeatureLabels` à la place de celles des packages, et que `tearDown()` retire. Le membre de F1 est
 * celui que le décor y pose, et le visiteur sans compte n'a aucune structure.
 *
 * Lancement : dev/test package=learning file=TutorialFeature
 */
class TutorialFeatureTest extends LearningTutorialFixtureTest {

	private array $observersInitial = [];

	public function setUp(): void {

		parent::setUp();

		$this->observersInitial = \Package::getObservers();

		$observers = $this->observersInitial;
		$observers['lib']['structure']['getFeatures'] = ['featureFixture'];
		$observers['ui']['structure']['getFeatureLabels'] = ['featureFixture'];

		\Package::setObservers($observers);

	}

	public function tearDown(): void {

		\Package::setObservers($this->observersInitial);

		parent::tearDown();

	}

	/**
	 * La clé se pose par `build()` : sur un tutoriel seulement, puis parmi les clés déclarées. Une clé
	 * inconnue posée hors des tutoriels se refuse pour la formation, sans rien dire des clés.
	 */
	public function testWrite(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$eLesson = $this->getLesson($this->createLessonWritten($this->createChapter($this->createCourse($this->eStructureTutorial, Course::PUBLISHED, Course::PRIVATE), 'zzTest module'), 'zzTest leçon', 3)['id']);

		$this->assertEquals([], $this->buildFeature($eLesson, \featureFixture\StructureObserverLib::BETA), 'une clé déclarée, sur un tutoriel');

		LessonLib::update($eLesson, ['feature']);

		$this->assertEquals(\featureFixture\StructureObserverLib::BETA, $this->getLesson($eLesson['id'])['feature'], 'la clé est écrite');

		$this->assertEquals(['Lesson::feature.declared'], $this->buildFeature($this->getLesson($eLesson['id']), 'featureFixture-unknown'), 'une clé que rien ne déclare');

		$eLessonEmpty = $this->getLesson($eLesson['id']);

		$this->assertEquals([], $this->buildFeature($eLessonEmpty, ''), 'une clé vide');
		$this->assertEquals(NULL, $eLessonEmpty['feature'], 'une clé vide retire la clé');

		$eLessonOther = $this->getLesson($this->createLessonWritten($this->createChapter($this->createCourse($this->getCommunity(self::COMMUNITY_EDUCATION), Course::PUBLISHED, Course::PRIVATE), 'zzTest module d\'un autre réseau'), 'zzTest leçon d\'un autre réseau', 3)['id']);

		$this->assertEquals(['Lesson::feature.tutorial'], $this->buildFeature($eLessonOther, \featureFixture\StructureObserverLib::BETA), 'hors des tutoriels, même une clé déclarée');
		$this->assertEquals(['Lesson::feature.tutorial'], $this->buildFeature($this->getLesson($eLessonOther['id']), 'featureFixture-unknown'), 'hors des tutoriels, une clé inconnue est refusée pour la formation');
		$this->assertEquals([], $this->buildFeature($this->getLesson($eLessonOther['id']), ''), 'hors des tutoriels, une leçon reste sans clé');

	}

	/**
	 * Le choix de l'éditeur d'une leçon de tutoriel propose chaque fonctionnalité déclarée sous son libellé,
	 * rangée par libellé, et c'est la clé qu'il poste.
	 */
	public function testEditor(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$eLesson = $this->createLessonWritten($this->createChapter($this->createCourse($this->eStructureTutorial, Course::PUBLISHED, Course::PRIVATE), 'zzTest module'), 'zzTest leçon', 3);

		$data = $this->executeView('learning/lesson:updateSettings', ['id' => $eLesson['id']]);

		$this->assertTrue($data instanceof \stdClass, 'le réglage s\'ouvre');

		$labels = \featureFixture\StructureObserverUi::getFeatureLabels();

		$this->assertEquals([
			\featureFixture\StructureObserverLib::BETA => $labels[\featureFixture\StructureObserverLib::BETA],
			\featureFixture\StructureObserverLib::LAUNCHED => $labels[\featureFixture\StructureObserverLib::LAUNCHED],
		], (LessonUi::p('feature')->values)($data->e), 'la clé en valeur, le libellé à lire, rangés par libellé');

	}

	/**
	 * Le sommaire, sa recherche et la page de la leçon disent la même chose au même lecteur. Une bêta
	 * se lit « bêta » par un membre de F1 et « pas encore » par un visiteur sans compte, la leçon restant
	 * dans le sommaire, la recherche et sa page pour l'un comme pour l'autre.
	 */
	public function testStatus(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$eChapter = $this->createChapter($this->createCourse($this->eStructureTutorial, Course::PUBLISHED, Course::PRIVATE), 'zzTest module des fonctionnalités');

		$eLessonBeta = $this->createFeature($eChapter, 'zzTest leçon en bêta', \featureFixture\StructureObserverLib::BETA);
		$eLessonLaunched = $this->createFeature($eChapter, 'zzTest leçon lancée', \featureFixture\StructureObserverLib::LAUNCHED);
		$eLessonRemoved = $this->createFeature($eChapter, 'zzTest leçon retirée', \featureFixture\StructureObserverLib::BETA);
		$eLessonWithout = $this->createLessonWritten($eChapter, 'zzTest leçon sans clé', 3);

		// La clé d'une fonctionnalité qui sort de bêta n'est plus déclarée : posée comme la base la garde, sans build()
		Lesson::model()->update($eLessonRemoved, ['feature' => 'featureFixture-removed']);

		// Un membre que le décor pose, et non un lecteur rattaché ici : StructureLib::getOnline() garde pour le processus les structures d'un compte, lues par un test précédent
		$eUserMember = \user\User::model()
			->select(\user\User::getSelection())
			->whereEmail('decor.f1.admin@example.org')
			->get();

		$expected = [
			'membre de F1' => [$eUserMember, \structure\FeatureLib::BETA],
			'visiteur sans compte' => [new \user\User(), \structure\FeatureLib::NOT_YET],
		];

		foreach($expected as $reader => [$eUser, $statusBeta]) {

			$this->actAs($eUser);

			$statuses = [
				$eLessonBeta['id'] => $statusBeta,
				$eLessonLaunched['id'] => \structure\FeatureLib::LAUNCHED,
				$eLessonRemoved['id'] => \structure\FeatureLib::LAUNCHED,
				$eLessonWithout['id'] => NULL,
			];

			$this->assertEquals($statuses, $this->getStatuses($this->executeView('tutoriels', []), array_keys($statuses)), $reader.' : le sommaire');
			$this->assertEquals($statuses, $this->getStatuses($this->executeView('learning/tutorial:query', ['query' => 'zzTest leçon'], 'POST'), array_keys($statuses)), $reader.' : la recherche');

			foreach($statuses as $lesson => $status) {

				$data = $this->executeView('formation/lecon/'.$lesson, []);

				$this->assertTrue($data instanceof \stdClass, $reader.' : la leçon '.$lesson.' se lit');
				$this->assertEquals($status, $data->eLesson['featureStatus'], $reader.' : la page de la leçon '.$lesson);

			}

		}

	}

	/**
	 * La page d'une leçon « pas encore » le dit au visiteur sans compte par une phrase qui ne parle
	 * d'aucune structure, et non par celle d'un lecteur connecté.
	 */
	public function testVisitorPhrase(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$eLesson = $this->createFeature($this->createChapter($this->createCourse($this->eStructureTutorial, Course::PUBLISHED, Course::PRIVATE), 'zzTest module'), 'zzTest leçon en bêta', \featureFixture\StructureObserverLib::BETA);
		$eLesson['featureStatus'] = \structure\FeatureLib::NOT_YET;

		$phraseVisitor = new LessonUi()->getFeature($eLesson, FALSE);
		$phraseLogged = new LessonUi()->getFeature($eLesson, TRUE);

		$this->assertFalse(str_contains(mb_strtolower(strip_tags($phraseVisitor)), 'structure'), 'la phrase du visiteur ne parle d\'aucune structure : '.strip_tags($phraseVisitor));

		$this->actAs(new \user\User());

		$html = $this->renderRoute('formation/lecon/'.$eLesson['id']);

		$this->assertTrue(str_contains($html, $phraseVisitor), 'le visiteur reçoit sa phrase');
		$this->assertFalse(str_contains($html, $phraseLogged), 'et jamais celle d\'un lecteur connecté');

	}

	private function createFeature(Chapter $eChapter, string $name, string $feature): Lesson {

		$eLesson = $this->getLesson($this->createLessonWritten($eChapter, $name, 3)['id']);

		$errors = $this->buildFeature($eLesson, $feature);

		if($errors !== []) {
			throw new \Exception('clé '.$feature.' refusée : '.implode(', ', $errors));
		}

		LessonLib::update($eLesson, ['feature']);

		return $eLesson;

	}

	/**
	 * @return string[] les refus
	 */
	private function buildFeature(Lesson $eLesson, string $feature): array {

		$fw = new \FailWatch();

		$eLesson->build(['feature'], ['feature' => $feature]);

		return array_column($this->getFails($fw), 0);

	}

	/**
	 * @return array<int, ?string> le statut de chaque leçon demandée, telle que le sommaire la porte
	 */
	private function getStatuses(\stdClass|string $data, array $lessons): array {

		if(is_string($data)) {
			throw new \Exception('la route lève '.$data);
		}

		$statuses = [];

		foreach($data->cCourse as $eCourse) {
			foreach($eCourse['cChapter'] as $eChapter) {
				foreach($eChapter['cLesson'] as $eLesson) {
					if(in_array($eLesson['id'], $lessons)) {
						$statuses[$eLesson['id']] = $eLesson['featureStatus'];
					}
				}
			}
		}

		ksort($statuses);

		return $statuses;

	}

}
?>
