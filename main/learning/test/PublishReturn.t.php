<?php
namespace learning;

require_once __DIR__.'/LearningNetworkFixture.t.php';

/**
 * Le retour à « Avant de publier » après une correction (lot G199d) : chaque lien de la liste porte
 * l'origine du panneau, que le panneau ouvert reprend dans son formulaire, et l'action enregistrée
 * ramène alors à la liste par l'historique au lieu de recharger la page. Sans origine, rien ne change.
 *
 * Décor : le réseau G3 de `LearningNetworkFixtureTest`, une formation en ligne en brouillon. Tout
 * s'écrit dans la transaction du test.
 *
 * Lancement : dev/test package=learning file=PublishReturn
 */
class PublishReturnTest extends LearningNetworkFixtureTest {

	/**
	 * Chaque lien de la liste qui ouvre un panneau porte l'origine ; celui du quiz mène à l'écran de la
	 * leçon, une page entière, et ne la porte pas.
	 */
	public function testLinks(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$eCourse = $this->createCourse($this->eStructureNetwork, Course::DRAFT, Course::PRIVATE, classified: FALSE);
		$eChapter = $this->createChapter($eCourse, 'zzTest module');
		$eLesson = $this->createLessonWritten($eChapter, 'zzTest leçon', 10);
		$eLesson['missing'] = ['questions'];

		$hrefs = function(Course $eCourse, \Collection $cChapter, array $propertiesMissing, \Collection $cLessonMissing, bool $programEmpty): array {
			$items = CourseUi::getPublishMissing($eCourse, $cChapter, $propertiesMissing, $cLessonMissing, $programEmpty, linked: TRUE);
			return array_map(fn(string $item): string => preg_match('/href="([^"]+)"/', $item, $match) ? $match[1] : '', $items);
		};

		$withOrigin = fn(array $urls): array => array_map(fn(string $url): bool => str_contains($url, 'origin='.CourseUi::ORIGIN_PUBLISH), $urls);

		$this->assertEquals([TRUE, TRUE, FALSE, TRUE], $withOrigin($hrefs($eCourse, ChapterLib::getByCourse($eCourse), ['summary', 'theme', 'price'], new \Collection([$eLesson]), FALSE)), 'présentation, thématique et prix portent l\'origine, le quiz non');
		$this->assertEquals([TRUE], $withOrigin($hrefs($eCourse, new \Collection(), [], new \Collection(), TRUE)), 'le premier module aussi');
		$this->assertEquals([TRUE], $withOrigin($hrefs($eCourse, ChapterLib::getByCourse($eCourse), [], new \Collection(), TRUE)), 'et la première leçon');

	}

	/**
	 * Le panneau ouvert avec l'origine la garde pour son formulaire ; sans elle, ou avec une valeur
	 * inconnue, il n'en a pas.
	 */
	public function testPanels(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$eCourse = $this->createCourse($this->eStructureNetwork, Course::DRAFT, Course::PRIVATE);
		$eChapter = $this->createChapter($eCourse, 'zzTest module');

		$panels = [
			['learning/course:updateSettings', ['id' => (string)$eCourse['id']]],
			['learning/course:updatePrice', ['id' => (string)$eCourse['id']]],
			['learning/course:updateDetails', ['id' => (string)$eCourse['id']]],
			['learning/chapter:create', ['course' => (string)$eCourse['id']]],
			['learning/lesson:create', ['chapter' => (string)$eChapter['id']]],
		];

		foreach($panels as [$path, $get]) {
			$this->assertEquals(CourseUi::ORIGIN_PUBLISH, $this->readOrigin($path, $get + ['origin' => CourseUi::ORIGIN_PUBLISH], 'ajax'), $path.' ouvert depuis la liste');
			$this->assertEquals('', $this->readOrigin($path, $get, 'ajax'), $path.' ouvert ailleurs');
			$this->assertEquals('', $this->readOrigin($path, $get + ['origin' => 'ailleurs'], 'ajax'), $path.' avec une origine inconnue');
		}

		$this->assertEquals(['reloadOnHistory', 'passthrough'], [CourseUi::getOriginClose(CourseUi::ORIGIN_PUBLISH), CourseUi::getOriginClose('')], 'le panneau ouvert depuis la liste y revient par l\'historique');

	}

	/**
	 * Le formulaire du panneau poste l'origine, que l'action lit pour revenir à la liste : sans ce
	 * champ, l'enregistrement rechargerait la page. Sans origine, le formulaire n'en poste pas.
	 */
	public function testForms(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$eCourse = $this->createCourse($this->eStructureNetwork, Course::DRAFT, Course::PRIVATE);
		$eChapter = $this->createChapter($eCourse, 'zzTest module');

		$panels = [
			['learning/course:updateSettings', ['id' => (string)$eCourse['id']]],
			['learning/course:updatePrice', ['id' => (string)$eCourse['id']]],
			['learning/course:updateDetails', ['id' => (string)$eCourse['id']]],
			['learning/chapter:create', ['course' => (string)$eCourse['id']]],
			['learning/lesson:create', ['chapter' => (string)$eChapter['id']]],
		];

		$posted = fn(array $panel): bool => preg_match('/<input[^>]+name="origin" type="hidden" value="'.CourseUi::ORIGIN_PUBLISH.'"/', $panel['body'].($panel['footer'] ?? '')) === 1;

		foreach($panels as [$path, $get]) {
			$panel = $this->renderPanel($path, $get + ['origin' => CourseUi::ORIGIN_PUBLISH]);
			$this->assertEquals([TRUE, 'reloadOnHistory'], [$posted($panel), $panel['attributes']['data-close']], $path.' ouvert depuis la liste');
			$panel = $this->renderPanel($path, $get);
			$this->assertEquals([FALSE, 'passthrough'], [str_contains($panel['body'].($panel['footer'] ?? ''), 'name="origin"'), $panel['attributes']['data-close']], $path.' ouvert ailleurs');
		}

	}

	/**
	 * La correction enregistrée avec l'origine revient à la liste ; sans elle, la page se recharge, et
	 * la leçon créée ouvre son écran.
	 */
	public function testWrites(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$eCourse = $this->createCourse($this->eStructureNetwork, Course::DRAFT, Course::PRIVATE);

		$settings = [
			'id' => (string)$eCourse['id'],
			'name' => $eCourse['name'],
			'summary' => 'Une formation du décor de test.',
			'theme' => (string)$this->eTheme['id'],
			'level' => (string)$this->eLevel['id'],
			'type' => $eCourse['type'],
		];
		$price = ['id' => (string)$eCourse['id'], 'paid' => '0'];
		$details = array_fill_keys(CourseLib::getPropertiesDetails(), '') + ['objectiveList' => ['posted' => '1'], 'id' => (string)$eCourse['id']];

		$writes = [
			['learning/course:doUpdateSettings', $settings, \ReloadAction::class],
			['learning/course:doUpdatePrice', $price, \ReloadAction::class],
			['learning/course:doUpdateDetails', $details, \ReloadAction::class],
			['learning/chapter:doCreate', ['course' => (string)$eCourse['id'], 'name' => 'zzTest module'], \ReloadAction::class],
		];

		foreach($writes as [$path, $input, $without]) {
			$this->assertEquals($without, $this->executePage($path, $input)[0], $path.' sans origine');
			$this->assertEquals(\BackAction::class, $this->executePage($path, $input + ['origin' => CourseUi::ORIGIN_PUBLISH])[0], $path.' depuis la liste');
		}

		$eChapter = ChapterLib::getByCourse($eCourse)->first();
		$lesson = ['chapter' => (string)$eChapter['id'], 'name' => 'zzTest leçon', 'minutes' => ''];

		$this->assertEquals(\RedirectAction::class, $this->executePage('learning/lesson:doCreate', $lesson)[0], 'la leçon créée ailleurs ouvre son écran');
		$this->assertEquals(\BackAction::class, $this->executePage('learning/lesson:doCreate', $lesson + ['origin' => CourseUi::ORIGIN_PUBLISH])[0], 'depuis la liste, elle y revient');

	}


	/**
	 * Le panneau qu'une lecture ouvre en ajax, tel que le navigateur le reçoit (`pushPanel`) :
	 * `readOutcome()` ne garde que la classe de l'action levée, et `renderRoute()` ne résout que les
	 * adresses de `route.c.php`.
	 */
	private function renderPanel(string $path, array $get): array {

		$requestedWith = new \ReflectionProperty(\Route::class, 'requestedWith');
		$requestedWithInitial = $requestedWith->getValue();
		$requestedWith->setValue(NULL, 'ajax');

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'GET');

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = [$get, [], $get];

		\session\SessionLib::set('userDeletedAt', NULL);

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, $path), new \stdClass());
			throw new \Exception($path.' ne lève pas de vue');
		} catch(\ViewAction $action) {
			return json_decode($this->renderAction($action), TRUE)['__instructions'][0][1][0][1][0];
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
			$requestedWith->setValue(NULL, $requestedWithInitial);
		}

	}

}
?>
