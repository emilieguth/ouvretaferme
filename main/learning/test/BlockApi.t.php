<?php
namespace learning;

/**
 * Les blocs d'une leçon par l'API (lot T1-api-blocs), de bout en bout par `\ApiRoute::run()`, avec
 * la clé du réseau du décor en production simulée (`LearningSetting::$active` à faux) : c'est le
 * réseau des tutoriels qui écrit ses leçons ainsi, et `STRUCTURE_BETA` lui ouvre les formations en
 * dev comme en production.
 *
 * Tout s'écrit dans la base commune, où vivent les formations, les blocs et les médias : la
 * transaction ouverte sur `Course::model()` par `\dev\ApiTest` les couvre. Les fichiers d'image
 * déposés restent sur le disque de dev, comme ceux de `ProductVignetteApi`.
 *
 * Chaque refus est précédé du cas accepté qui lui correspond : un 404 sur le bloc d'une autre
 * structure ne prouve la borne que si la même route rend les blocs de la clé.
 *
 * Lancement : dev/test package=learning file=BlockApi
 */
class BlockApiTest extends \dev\ApiTest {

	/** Réseau du décor commun, dans `LearningSetting::STRUCTURE_BETA` en dev */
	const STRUCTURE = \structure\FixtureLib::G3;

	/** Groupe de formation du décor commun, qui a un administrateur : l'autre structure des ids croisés */
	const COMMUNITY_EDUCATION = \structure\FixtureLib::G2;

	/** Compte du décor commun sans structure, qui administre le réseau le temps du test (cf `ApiTest`) */
	const EMAIL_KEY = 'decor.sans.structure@example.org';

	private Theme $eTheme;
	private Level $eLevel;

	private bool $activeInitial;

	public function init(): void {

		parent::init();

		$this->eTheme = ThemeLib::getAll()->first() ?? new Theme();
		$this->eLevel = LevelLib::getAll()->first() ?? new Level();

	}

	protected function getTransactionModel(): \ModuleModel {
		return Course::model();
	}

	public function setUp(): void {

		parent::setUp();

		$this->activeInitial = LearningSetting::$active;
		LearningSetting::$active = FALSE;

	}

	public function tearDown(): void {

		LearningSetting::$active = $this->activeInitial;

		parent::tearDown();

	}

	/**
	 * Une structure du décor absente ou d'un autre type rendrait les refus verts sans avoir refusé ce
	 * qu'ils nomment : chacune est relue et comparée au type attendu. Le réseau n'a pas
	 * d'administrateur, et une clé ne s'obtient qu'au nom d'un administrateur : le compte du décor sans
	 * structure l'administre le temps du test.
	 */
	private function assertFixtures(): bool {

		$eStructureNetwork = \structure\StructureLib::getById(self::STRUCTURE);
		$eStructureEducation = \structure\StructureLib::getById(self::COMMUNITY_EDUCATION);
		$eUserKey = \user\UserLib::getByEmail(self::EMAIL_KEY);

		if($this->assertDecorPresent(
			$eStructureNetwork->notEmpty() and $eStructureNetwork->isNetwork() and
			$eStructureEducation->notEmpty() and $eStructureEducation->isEducation() and
			$eUserKey->notEmpty() and
			$this->eTheme->notEmpty() and $this->eLevel->notEmpty(),
			'le réseau '.self::STRUCTURE.' et le groupe de formation '.self::COMMUNITY_EDUCATION.' du décor, le compte '.self::EMAIL_KEY.', une thématique et un niveau'
		) === FALSE) {
			return FALSE;
		}

		$this->joinAdmin($eStructureNetwork, $eUserKey);

		return TRUE;

	}

	private function joinAdmin(\structure\Structure $eStructure, \user\User $eUser): void {

		if(\structure\MemberLib::isAdmin($eUser, $eStructure)) {
			return;
		}

		// Les rôles d'une structure se lisent dans un cache redis, qu'un rechargement de la base
		// depuis la production ne vide pas : un rôle tiré d'un cache antérieur porte un id que la base
		// n'a plus, et le membre créé n'administre rien. Vidé, le cache se relit sur la base courante.
		\structure\RoleLib::deleteCache($eStructure);

		$fw = new \FailWatch();

		// Hors build(), comme le pose InviteLib::accept() : un membre entre par une invitation, aucun
		// formulaire ne le construit.
		\structure\MemberLib::create(new \structure\Member([
			'user' => $eUser,
			'structure' => $eStructure,
			'role' => \structure\RoleLib::getOne($eStructure, 'admin'),
			'status' => \structure\Member::IN
		]));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('adhésion de '.self::EMAIL_KEY.' au réseau '.$eStructure['id'].' refusée : '.json_encode($fw->get())));

	}

	private function asStructure(int $structure, \Closure $callback): void {

		$tokenInitial = \api\ApiSetting::$devAccessToken;

		\api\ApiSetting::$devAccessToken = fn() => $this->getDevAccessToken($structure);

		try {
			$callback();
		} finally {
			\api\ApiSetting::$devAccessToken = $tokenInitial;
		}

	}

	/** Une formation, un module et une leçon de la structure de la clé, écrits par l'API. */
	private function createLesson(string $name = 'Leçon API'): int {

		$course = $this->callApi('POST', 'course', body: [
			'name' => 'zzTest formation des blocs',
			'summary' => 'Une formation écrite par l\'API.',
			'theme' => $this->eTheme['id'],
			'subtheme' => NULL,
			'level' => $this->eLevel['id'],
		]);

		if($course['status'] !== 201) {
			throw new \Exception('création de la formation refusée : '.json_encode($course['body']));
		}

		$chapter = $this->callApi('POST', 'chapter', body: [
			'course' => $course['body']['id'],
			'name' => 'Module API',
			'summary' => NULL,
			'phase' => NULL,
		]);

		if($chapter['status'] !== 201) {
			throw new \Exception('création du module refusée : '.json_encode($chapter['body']));
		}

		$lesson = $this->callApi('POST', 'lesson', body: [
			'chapter' => $chapter['body']['id'],
			'name' => $name,
			'minutes' => 12,
			'content' => '<p>Introduction de la leçon.</p>',
			'validation' => Lesson::DECLARED,
			'quizThreshold' => NULL,
		]);

		if($lesson['status'] !== 201) {
			throw new \Exception('création de la leçon refusée : '.json_encode($lesson['body']));
		}

		return $lesson['body']['id'];

	}

	/** Un parent de premier niveau, qui naît avec son premier enfant. */
	private function createParent(int $lesson, string $type, ?string $variant = NULL, string $title = 'Première'): array {

		$body = [
			'lesson' => $lesson,
			'parent' => NULL,
			'type' => $type,
			'title' => $title,
			'content' => '<p>Texte de '.$title.'.</p>',
		];

		if($variant !== NULL) {
			$body['variant'] = $variant;
		}

		return $this->callApi('POST', 'block', body: $body);

	}

	private function createItem(int $lesson, int $parent, string $title, array $settings = []): array {

		return $this->callApi('POST', 'block', body: [
			'lesson' => $lesson,
			'parent' => $parent,
			'type' => \block\BlockTypeLib::ITEM,
			'title' => $title,
			'content' => '<p>Texte de '.$title.'.</p>',
			'settings' => $settings,
		]);

	}

	/** Les blocs de la leçon, relus par la route de liste, indexés par id. */
	private function getBlocks(int $lesson): array {

		$response = $this->callApi('GET', 'lesson/{id}/blocksList', get: ['id' => $lesson]);

		if($response['status'] !== 200) {
			throw new \Exception('liste des blocs refusée : '.json_encode($response['body']));
		}

		return array_column($response['body']['list'], NULL, 'id');

	}

	/** Une vraie image, produite par le même Imagick que celui du pipeline. */
	private function getImage(string $color = '#4a7c2f'): string {

		$image = new \Imagick();
		$image->newImage(600, 400, new \ImagickPixel($color));
		$image->setImageFormat('jpeg');

		$content = base64_encode($image->getImageBlob());

		$image->clear();

		return $content;

	}

	private function getMedia(int $block): ?string {
		return \block\Block::model()->select('media')->whereId($block)->get()['media'];
	}

	private function getMediaStatus(string $hash): ?string {

		$eMedia = \media\Media::model()
			->select('status')
			->whereHash(substr($hash, 0, 20))
			->whereType('block-item')
			->get();

		return $eMedia->empty() ? NULL : $eMedia['status'];

	}

	/**
	 * Aucune route ne date une leçon dans le passé : la seule façon de voir avancer `updatedAt` dans
	 * la seconde où le test tourne est de la réécrire en base, comme décor et non comme écriture du
	 * produit.
	 */
	private function backdateLesson(int $lesson): string {

		Lesson::model()
			->whereId($lesson)
			->update(['updatedAt' => new \Sql('NOW() - INTERVAL 1 DAY')]);

		return Lesson::model()->select('updatedAt')->whereId($lesson)->get()['updatedAt'];

	}

	private function getLessonUpdatedAt(int $lesson): string {
		return Lesson::model()->select('updatedAt')->whereId($lesson)->get()['updatedAt'];
	}

	private function assertErrorCode(string $code, array $response, string $message): void {
		$this->assertEquals($code, $response['body'][0]['code'] ?? NULL, $message.' ('.json_encode($response['body']).')');
	}

	/**
	 * Des étapes naissent avec leur première, en reçoivent une autre, qui se modifie, et le retrait de
	 * la dernière emporte le parent. Une vidéo s'écrit à côté, et une seule. Une étape porte son instant
	 * dans la vidéo, posté en secondes ou en `m:ss`, relu en secondes, borné à une journée. Un `media`
	 * posté avec le reste du corps n'est jamais écrit.
	 */
	public function testSteps(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$lesson = $this->createLesson();

		$steps = $this->createParent($lesson, \block\BlockTypeLib::STEPS, \block\BlockTypeLib::NUMBERS);

		$this->assertEquals(201, $steps['status'], 'des étapes naissent : '.json_encode($steps['body']));

		$stepsId = $steps['body']['id'];

		$blocks = $this->getBlocks($lesson);

		$this->assertEquals(3, count($blocks), 'le texte de la leçon, les étapes et leur première');
		$this->assertEquals(NULL, $blocks[$stepsId]['title'], 'le titre posté va à la première étape');

		$children = array_values(array_filter($blocks, fn(array $block) => $block['parent'] === $stepsId));

		$this->assertEquals(1, count($children), 'une étape sous le parent');
		$this->assertEquals('Première', $children[0]['title'] ?? NULL, 'la première étape porte le titre posté');
		$this->assertEquals($lesson, $children[0]['lesson'] ?? NULL, 'l\'étape nomme sa leçon');

		$second = $this->createItem($lesson, $stepsId, 'Deuxième');

		$this->assertEquals(201, $second['status'], 'une deuxième étape : '.json_encode($second['body']));
		$this->assertEquals(1, $second['body']['position'] ?? NULL, 'elle se range après la première');

		$secondId = $second['body']['id'];

		$updateBody = [
			'title' => 'Deuxième relue',
			'content' => '<p>Texte relu.</p>',
			'settings' => ['at' => '1:23'],
		];

		// Le media se dépose par sa propre route : un autre que celui relu est refusé depuis le 05/12
		$refused = $this->callApi('PUT', 'block/{id}', get: ['id' => $secondId], body: $updateBody + ['media' => 'aaaaaaaaaaaaaaaaaaajaaaaaaa001']);

		$this->assertEquals([400, 'property_not_written'], [$refused['status'], $refused['body'][0]['code'] ?? NULL], 'un media posté avec le corps est refusé');

		$update = $this->callApi('PUT', 'block/{id}', get: ['id' => $secondId], body: $updateBody);

		$this->assertEquals(200, $update['status'], 'l\'étape se modifie : '.json_encode($update['body']));

		$read = $this->callApi('GET', 'block/{id}', get: ['id' => $secondId])['body'];

		$this->assertEquals('Deuxième relue', $read['title'] ?? NULL, 'le titre relu');
		$this->assertEquals(['at' => 83], $read['settings'] ?? NULL, 'l\'instant écrit 1:23 se relit en secondes');
		$this->assertEquals(NULL, $this->getMedia($secondId), 'un media posté avec le corps n\'est pas écrit');

		$video = $this->callApi('POST', 'block', body: [
			'lesson' => $lesson,
			'parent' => NULL,
			'type' => \block\BlockTypeLib::VIDEO,
			'variant' => \block\BlockTypeLib::FULL,
			'url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
			'title' => NULL,
			'content' => NULL,
		]);

		$this->assertEquals(201, $video['status'], 'une vidéo : '.json_encode($video['body']));

		$videoSecond = $this->callApi('POST', 'block', body: [
			'lesson' => $lesson,
			'parent' => NULL,
			'type' => \block\BlockTypeLib::VIDEO,
			'variant' => \block\BlockTypeLib::FULL,
			'url' => 'https://vimeo.com/76979871',
			'title' => NULL,
			'content' => NULL,
		]);

		$this->assertEquals(400, $videoSecond['status'], 'une seconde vidéo');
		$this->assertErrorCode('Block::url.video', $videoSecond, 'une leçon ne porte qu\'une vidéo');

		$third = $this->createItem($lesson, $stepsId, 'Troisième', ['at' => 125]);

		$this->assertEquals(201, $third['status'], 'une étape créée avec son instant : '.json_encode($third['body']));
		$this->assertEquals(['at' => 125], $third['body']['settings'] ?? NULL, 'l\'instant en secondes');

		$late = $this->createItem($lesson, $stepsId, 'Trop tard', ['at' => \block\BlockSetting::STEP_AT_MAX + 1]);

		$this->assertEquals(400, $late['status'], 'un instant au-delà d\'une journée');
		$this->assertErrorCode('Block::settings.at', $late, 'un instant au-delà d\'une journée');

		$this->assertEquals(200, $this->callApi('DELETE', 'block/{id}', get: ['id' => $third['body']['id']])['status'], 'la troisième étape se retire');

		$this->assertEquals(200, $this->callApi('DELETE', 'block/{id}', get: ['id' => $secondId])['status'], 'la deuxième étape se retire');
		$this->assertTrue(isset($this->getBlocks($lesson)[$stepsId]), 'le parent reste avec sa première');

		$this->assertEquals(200, $this->callApi('DELETE', 'block/{id}', get: ['id' => $children[0]['id']])['status'], 'la dernière étape se retire');
		$this->assertFalse(isset($this->getBlocks($lesson)[$stepsId]), 'la dernière étape emporte le parent');

	}

	/**
	 * Le moteur juge comme à l'écran : un type hors de l'usage au premier niveau, un enfant d'un
	 * autre type que celui du parent, l'enfant de trop. La leçon et le parent se cherchent dans le
	 * bornage de la clé.
	 */
	public function testRefusals(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$lesson = $this->createLesson();
		$lessonOther = $this->createLesson('Autre leçon');

		$item = $this->callApi('POST', 'block', body: [
			'lesson' => $lesson,
			'parent' => NULL,
			'type' => \block\BlockTypeLib::ITEM,
			'title' => 'Étape sans parent',
			'content' => NULL,
			'settings' => [],
		]);

		$this->assertEquals(400, $item['status'], 'une étape au premier niveau');
		$this->assertErrorCode('Block::type.allowed', $item, 'une étape au premier niveau');

		$figure = $this->createParent($lesson, \block\BlockTypeLib::FIGURE, title: '1');

		$this->assertEquals(201, $figure['status'], 'des chiffres clés : '.json_encode($figure['body']));

		$text = $this->callApi('POST', 'block', body: [
			'lesson' => $lesson,
			'parent' => $figure['body']['id'],
			'type' => \block\BlockTypeLib::TEXT,
			'content' => '<p>Un texte parmi les chiffres.</p>',
		]);

		$this->assertEquals(400, $text['status'], 'un texte sous un parent');
		$this->assertErrorCode('Block::type.allowed', $text, 'un texte sous un parent');

		foreach(['2', '3', '4'] as $title) {
			$this->assertEquals(201, $this->createItem($lesson, $figure['body']['id'], $title)['status'], 'le chiffre '.$title);
		}

		$full = $this->createItem($lesson, $figure['body']['id'], '5');

		$this->assertEquals(400, $full['status'], 'le cinquième chiffre');
		$this->assertErrorCode('Block::type.full', $full, 'le cinquième chiffre');

		$unknown = $this->createParent(999999999, \block\BlockTypeLib::STEPS, \block\BlockTypeLib::NUMBERS);

		$this->assertEquals(404, $unknown['status'], 'une leçon inconnue');
		$this->assertErrorCode('unknown_lesson', $unknown, 'une leçon inconnue');

		$parentOther = $this->createItem($lessonOther, $figure['body']['id'], 'Égaré');

		$this->assertEquals(404, $parentOther['status'], 'le parent d\'une autre leçon');
		$this->assertErrorCode('unknown_parent', $parentOther, 'le parent d\'une autre leçon');

		$parentUnknown = $this->createItem($lesson, 999999999, 'Égaré');

		$this->assertEquals(404, $parentUnknown['status'], 'un parent inconnu');
		$this->assertErrorCode('unknown_parent', $parentUnknown, 'un parent inconnu');

		$this->assertEquals(6, count($this->getBlocks($lesson)), 'aucun refus n\'a écrit : le texte, le parent et ses quatre chiffres');

		// Un bloc dont la leçon a disparu : aucun chemin du produit ne le laisse, il s'écrit donc hors
		// de `BlockLib::create()`, qui daterait une leçon absente, et hors de `build()`, qui n'a rien à
		// juger d'un état que seul un décor fabrique.
		$eBlockOrphan = new \block\Block([
			'owner' => BlockOwnerLib::LESSON,
			'reference' => 999999999,
			'parent' => new \block\Block(),
			'type' => \block\BlockTypeLib::TEXT,
			'content' => '<p>Orphelin.</p>',
			'position' => 0,
		]);

		\block\Block::model()->insert($eBlockOrphan);

		$this->assertEquals(404, $this->callApi('GET', 'block/{id}', get: ['id' => $eBlockOrphan['id']])['status'], 'un bloc sans leçon est hors d\'atteinte');

		$media = $this->callApi('PUT', 'block/{id}/media', get: ['id' => $figure['body']['id']], body: ['content' => $this->getImage()]);

		$this->assertEquals(400, $media['status'], 'une image sur un parent');
		$this->assertErrorCode('Block::media.notItem', $media, 'une image sur un parent');
		$this->assertEquals(\block\AlertUi::getError('Block::media.notItem'), $media['body'][0]['message'] ?? NULL);

		$steps = $this->createParent($lesson, \block\BlockTypeLib::STEPS, \block\BlockTypeLib::NUMBERS)['body']['id'];
		$itemSteps = $this->createItem($lesson, $steps, 'Sans image')['body']['id'];

		$missing = $this->callApi('PUT', 'block/{id}/media', get: ['id' => $itemSteps], body: ['autre' => 'chose']);

		$this->assertEquals(400, $missing['status'], 'une image sans contenu');
		$this->assertErrorCode('missing_content', $missing, 'une image sans contenu');

	}

	/**
	 * Un champ que le type écrit, absent du corps, est refusé en 400 au nom du champ, avec le message
	 * de l'API. Relevé par les glaçons de l'API le 26/11 : le message de `title` et `url` dépend du type
	 * du bloc (`AlertUi::ERRORS_BY_TYPE`), et sans élément à lire il levait une ArgumentCountError.
	 */
	public function testMissingField(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$lesson = $this->createLesson();

		foreach([\block\BlockTypeLib::CALLOUT, \block\BlockTypeLib::VIDEO] as $type) {

			$response = $this->callApi('POST', 'block', body: [
				'lesson' => $lesson,
				'type' => $type,
				'content' => '<p>Attention</p>',
			]);

			$this->assertEquals(400, $response['status'], $type.' sans réglages : '.json_encode($response['body']));
			$this->assertTrue(array_filter($response['body'], fn(array $error) => str_ends_with($error['code'], '.missing') and $error['message'] !== NULL) !== [], $type.' sans réglages : chaque refus nomme son champ ('.json_encode($response['body']).')');

		}

		$steps = $this->createParent($lesson, \block\BlockTypeLib::STEPS, \block\BlockTypeLib::NUMBERS)['body']['id'];

		$item = $this->callApi('POST', 'block', body: [
			'lesson' => $lesson,
			'parent' => $steps,
			'type' => \block\BlockTypeLib::ITEM,
			'variant' => NULL,
			'content' => '<p>Sans titre</p>',
			'url' => NULL,
			'settings' => [],
			'anchor' => NULL,
		]);

		$this->assertEquals(400, $item['status'], 'une étape sans titre : '.json_encode($item['body']));
		$this->assertErrorCode('Block::title.missing', $item, 'une étape sans titre');
		$this->assertEquals(\api\AlertUi::getError('Api::property.missing', ['property' => 'title']), $item['body'][0]['message'] ?? NULL, 'une étape sans titre : le message de l\'API nomme le champ');

	}

	/**
	 * Toute leçon que la clé atteint s'écrit : `validateStructure()` refuse avant elle la structure
	 * fermée aux formations, seul état où `Lesson::acceptUpdate()` dirait non. Le refus de la route se
	 * prouve donc sur un bloc lu hors de la clé, celui d'une leçon de groupe quand les formations ne
	 * sont pas ouvertes à tous.
	 */
	public function testAcceptUpdate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eLesson = LessonLib::getById($this->createLesson());

		$eBlock = new \block\Block([
			'owner' => BlockOwnerLib::LESSON,
			'type' => \block\BlockTypeLib::ITEM,
			'eOwner' => $eLesson,
		]);

		$validate = new \ReflectionMethod(Block_0_1betaApi::class, 'validateMedia');

		$accepted = TRUE;

		try {
			$validate->invoke(NULL, $eBlock);
		} catch(\ApiException) {
			$accepted = FALSE;
		}

		$this->assertTrue($accepted, 'une étape d\'une leçon du réseau ouvert accepte une image');

		$eLesson['course']['community'] = \structure\StructureLib::getById(self::COMMUNITY_EDUCATION);

		try {
			$validate->invoke(NULL, $eBlock);
			$this->assertFail('une leçon fermée aux formations accepte une image');
		} catch(\ApiException $e) {
			$this->assertEquals(412, $e->getStatusCode(), 'une leçon fermée aux formations');
			$this->assertEquals('accept_update', $e->getCode(), 'une leçon fermée aux formations');
		}

	}

	/**
	 * Deux structures, chacune avec ses blocs : chaque clé lit, écrit et retire les siens, et rien de
	 * l'autre. Les formations sont ouvertes à tous le temps de la méthode, le groupe de formation
	 * n'étant pas de `STRUCTURE_BETA`.
	 */
	public function testForeignStructure(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		LearningSetting::$active = TRUE;

		$lesson = $this->createLesson();
		$steps = $this->createParent($lesson, \block\BlockTypeLib::STEPS, \block\BlockTypeLib::NUMBERS)['body']['id'];
		$item = $this->createItem($lesson, $steps, 'Du réseau')['body']['id'];

		$lessonOther = 0;
		$stepsOther = 0;
		$itemOther = 0;

		$this->asStructure(self::COMMUNITY_EDUCATION, function() use(&$lessonOther, &$stepsOther, &$itemOther) {

			$lessonOther = $this->createLesson();
			$stepsOther = $this->createParent($lessonOther, \block\BlockTypeLib::STEPS, \block\BlockTypeLib::NUMBERS)['body']['id'];
			$itemOther = $this->createItem($lessonOther, $stepsOther, 'Du groupe')['body']['id'];

		});

		$cases = [
			[self::STRUCTURE, $lesson, $steps, $item, $lessonOther, $stepsOther, $itemOther],
			[self::COMMUNITY_EDUCATION, $lessonOther, $stepsOther, $itemOther, $lesson, $steps, $item],
		];

		foreach($cases as [$structure, $lessonOwn, $stepsOwn, $itemOwn, $lessonForeign, $stepsForeign, $itemForeign]) {

			$this->asStructure($structure, function() use($structure, $lessonOwn, $stepsOwn, $itemOwn, $lessonForeign, $stepsForeign, $itemForeign) {

				$this->assertEquals(200, $this->callApi('GET', 'lesson/{id}/blocksList', get: ['id' => $lessonOwn])['status'], $structure.' liste les blocs de sa leçon');
				$this->assertEquals(404, $this->callApi('GET', 'lesson/{id}/blocksList', get: ['id' => $lessonForeign])['status'], $structure.' ne liste pas ceux d\'une autre');

				$this->assertEquals(200, $this->callApi('GET', 'block/{id}', get: ['id' => $itemOwn])['status'], $structure.' lit son bloc');
				$this->assertEquals(404, $this->callApi('GET', 'block/{id}', get: ['id' => $itemForeign])['status'], $structure.' ne lit pas celui d\'une autre');

				$this->assertEquals(200, $this->callApi('PUT', 'block/{id}', get: ['id' => $itemOwn], body: ['title' => 'Relu', 'content' => NULL, 'settings' => []])['status'], $structure.' modifie son bloc');
				$this->assertEquals(404, $this->callApi('PUT', 'block/{id}', get: ['id' => $itemForeign], body: ['title' => 'Détourné', 'content' => NULL, 'settings' => []])['status'], $structure.' ne modifie pas celui d\'une autre');

				$this->assertEquals(200, $this->callApi('PUT', 'block/{id}/media', get: ['id' => $itemOwn], body: ['content' => $this->getImage()])['status'], $structure.' pose l\'image de son bloc');
				$this->assertEquals(404, $this->callApi('PUT', 'block/{id}/media', get: ['id' => $itemForeign], body: ['content' => $this->getImage()])['status'], $structure.' ne pose pas celle d\'une autre');
				$this->assertEquals(404, $this->callApi('DELETE', 'block/{id}/media', get: ['id' => $itemForeign])['status'], $structure.' ne retire pas celle d\'une autre');

				$this->assertEquals(201, $this->createItem($lessonOwn, $stepsOwn, 'Ajout')['status'], $structure.' ajoute à sa leçon');

				$intoForeign = $this->createItem($lessonForeign, $stepsForeign, 'Intrus');

				$this->assertEquals(404, $intoForeign['status'], $structure.' n\'ajoute pas à la leçon d\'une autre');
				$this->assertErrorCode('unknown_lesson', $intoForeign, $structure.' n\'ajoute pas à la leçon d\'une autre');

				$parentForeign = $this->createItem($lessonOwn, $stepsForeign, 'Intrus');

				$this->assertEquals(404, $parentForeign['status'], $structure.' n\'ajoute pas sous le parent d\'une autre');
				$this->assertErrorCode('unknown_parent', $parentForeign, $structure.' n\'ajoute pas sous le parent d\'une autre');

				$this->assertEquals(404, $this->callApi('DELETE', 'block/{id}', get: ['id' => $itemForeign])['status'], $structure.' ne retire pas le bloc d\'une autre');

			});

		}

		$this->assertTrue(\block\Block::model()->whereId('IN', [$item, $itemOther])->count() === 2, 'les deux blocs sont toujours là');
		$this->assertEquals(3, \block\Block::model()->whereParent($steps)->count(), 'les étapes du réseau : la première, la sienne, son ajout, et rien de l\'intrus');

	}

	/**
	 * Les blocs de premier niveau d'une leçon se rangent par leur liste entière, comme au plan de
	 * l'écran. Les éléments d'un parent gardent leur ordre, et un élément cité dans la liste la fait
	 * refuser comme une liste qui oublie un bloc.
	 */
	public function testBlocksOrder(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$lesson = $this->createLesson();

		// Le contenu de la leçon naît en premier bloc.
		$intro = array_key_first($this->getPositions($lesson));

		$first = $this->createSection($lesson, 'Première')['body']['id'];
		$steps = $this->createParent($lesson, \block\BlockTypeLib::STEPS, \block\BlockTypeLib::NUMBERS)['body']['id'];
		$itemFirst = $this->createItem($lesson, $steps, 'Étape 1')['body']['id'];
		$itemSecond = $this->createItem($lesson, $steps, 'Étape 2')['body']['id'];
		$last = $this->createSection($lesson, 'Dernière')['body']['id'];

		$items = [$itemFirst => $this->getPositions($lesson)[$itemFirst], $itemSecond => $this->getPositions($lesson)[$itemSecond]];

		$order = $this->callApi('PUT', 'lesson/{id}/blocksOrder', body: ['ids' => [$last, $first, $steps, $intro]], get: ['id' => $lesson]);

		$this->assertEquals(200, $order['status'], json_encode($order['body']));
		$this->assertEquals([['id' => $last, 'position' => 0], ['id' => $first, 'position' => 1], ['id' => $steps, 'position' => 2], ['id' => $intro, 'position' => 3]], $order['body']['list'] ?? NULL, 'la réponse rend le rang de chaque bloc');

		$positions = $this->getPositions($lesson);

		$this->assertEquals([0, 1, 2, 3], [$positions[$last], $positions[$first], $positions[$steps], $positions[$intro]], 'les blocs de premier niveau rangés en base');
		$this->assertEquals($items, [$itemFirst => $positions[$itemFirst], $itemSecond => $positions[$itemSecond]], 'les éléments gardent leur rang dans leur parent');

		foreach([
			'un bloc oublié' => [$last, $first, $steps],
			'un élément cité' => [$last, $first, $steps, $intro, $itemFirst],
			'un élément à la place de son parent' => [$last, $first, $itemFirst, $intro],
			'une liste vide' => [],
		] as $case => $ids) {

			$refused = $this->callApi('PUT', 'lesson/{id}/blocksOrder', body: ['ids' => $ids], get: ['id' => $lesson]);

			$this->assertEquals(400, $refused['status'], $case);
			$this->assertErrorCode('Block::positionsIncomplete', $refused, $case);

		}

		$this->assertEquals($positions, $this->getPositions($lesson), 'rien n\'a bougé après les refus');

	}

	/**
	 * L'image d'une étape se pose, se remplace et se retire par sa route, et date la leçon à chaque
	 * fois, comme toute écriture de bloc.
	 */
	public function testMedia(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$lesson = $this->createLesson();
		$steps = $this->createParent($lesson, \block\BlockTypeLib::STEPS, \block\BlockTypeLib::NUMBERS)['body']['id'];
		$item = $this->createItem($lesson, $steps, 'Illustrée')['body']['id'];

		$before = $this->backdateLesson($lesson);

		$put = $this->callApi('PUT', 'block/{id}/media', get: ['id' => $item], body: ['content' => $this->getImage()]);

		$this->assertEquals(200, $put['status'], 'l\'image se pose : '.json_encode($put['body']));
		$this->assertTrue(str_starts_with((string)($put['body']['media'] ?? ''), 'http'), 'la réponse rend l\'adresse de l\'image');

		$hash = $this->getMedia($item);

		$this->assertTrue($hash !== NULL, 'le bloc porte l\'image');
		$this->assertEquals(\media\Media::ACTIVE, $this->getMediaStatus($hash), 'le média est actif, au type block-item');
		$this->assertTrue($this->getLessonUpdatedAt($lesson) > $before, 'la pose date la leçon');

		$replaced = $this->callApi('PUT', 'block/{id}/media', get: ['id' => $item], body: ['content' => $this->getImage('#c03020')]);

		// Un remplacement prend un hash neuf, jamais celui de l'image d'avant : un autre élément qui
		// porterait le même hash verrait sinon son image changer avec celle-ci
		$hashReplaced = $this->getMedia($item);

		$this->assertTrue($hashReplaced !== NULL and substr($hash, 0, 20) !== substr($hashReplaced, 0, 20), 'le remplacement prend un hash neuf');
		$this->assertDiffer($put['body']['media'], $replaced['body']['media'], 'le remplacement change l\'adresse, que le navigateur ne sert pas de son cache');

		$before = $this->backdateLesson($lesson);

		$delete = $this->callApi('DELETE', 'block/{id}/media', get: ['id' => $item]);

		$this->assertEquals(200, $delete['status'], 'l\'image se retire');
		$this->assertTrue(array_key_exists('media', $delete['body']) and $delete['body']['media'] === NULL, 'la réponse ne rend plus d\'image');
		$this->assertEquals(NULL, $this->getMedia($item), 'le bloc ne porte plus l\'image');
		$this->assertEquals(\media\Media::DELETED, $this->getMediaStatus($hashReplaced), 'le média est retiré');
		$this->assertTrue($this->getLessonUpdatedAt($lesson) > $before, 'le retrait date la leçon');

		$this->assertEquals(200, $this->callApi('DELETE', 'block/{id}/media', get: ['id' => $item])['status'], 'retirer une image absente ne change rien');

	}

	/**
	 * Une installation qui ne reçoit aucun fichier (`MainSetting::$uploadOpen`, fermé sur le bac à sable) refuse
	 * l'image d'une étape comme la photo d'un texte, avant de la décoder, et rien n'est écrit.
	 */
	public function testMediaRefusedWhenUploadClosed(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$lesson = $this->createLesson();
		$steps = $this->createParent($lesson, \block\BlockTypeLib::STEPS, \block\BlockTypeLib::NUMBERS)['body']['id'];
		$item = $this->createItem($lesson, $steps, 'Illustrée')['body']['id'];

		$editorBefore = \media\Media::model()->whereType('editor')->count();

		$uploadOpenInitial = \main\MainSetting::$uploadOpen;
		\main\MainSetting::$uploadOpen = FALSE;

		try {
			$media = $this->callApi('PUT', 'block/{id}/media', get: ['id' => $item], body: ['content' => $this->getImage()]);
			$image = $this->callApi('POST', 'block/image', body: ['lesson' => $lesson, 'content' => $this->getImage()]);
		} finally {
			\main\MainSetting::$uploadOpen = $uploadOpenInitial;
		}

		$this->assertEquals(403, $media['status'], 'l\'image d\'une étape est refusée');
		$this->assertErrorCode('upload_not_allowed', $media, 'l\'image d\'une étape');
		$this->assertEquals(NULL, $this->getMedia($item), 'le bloc reste sans image');

		$this->assertEquals(403, $image['status'], 'la photo d\'un texte est refusée');
		$this->assertErrorCode('upload_not_allowed', $image, 'la photo d\'un texte');
		$this->assertEquals($editorBefore, \media\Media::model()->whereType('editor')->count(), 'aucun média d\'image de texte n\'est créé');

	}

	/**
	 * Les deux colonnes d'une liste d'étapes, les étapes d'un côté et la capture de l'autre, ne
	 * s'écrivent nulle part : la lecture les ouvre sur une liste pas à pas dont une étape a sa capture
	 * (`LessonLib::fillReader()`). Par l'API, elles viennent donc de la variante et de la capture posée,
	 * et partent avec la capture retirée.
	 */
	public function testStepsColumns(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$lesson = $this->createLesson();
		$steps = $this->createParent($lesson, \block\BlockTypeLib::STEPS, \block\BlockTypeLib::NUMBERS)['body']['id'];
		$item = $this->createItem($lesson, $steps, 'Illustrée')['body']['id'];
		$inline = $this->createParent($lesson, \block\BlockTypeLib::STEPS, \block\BlockTypeLib::INLINE)['body']['id'];
		$itemInline = $this->createItem($lesson, $inline, 'Dans le texte')['body']['id'];

		$this->assertEquals([], $this->getReaders($lesson), 'sans capture, aucune liste en deux colonnes');

		$this->assertEquals(200, $this->callApi('PUT', 'block/{id}/media', get: ['id' => $item], body: ['content' => $this->getImage()])['status'], 'la capture de l\'étape se pose');
		$this->assertEquals(200, $this->callApi('PUT', 'block/{id}/media', get: ['id' => $itemInline], body: ['content' => $this->getImage()])['status'], 'la capture de l\'étape dans le texte se pose');

		$this->assertEquals([$steps], $this->getReaders($lesson), 'la liste pas à pas passe en deux colonnes, pas celle qui se lit dans le texte');

		$this->callApi('DELETE', 'block/{id}/media', get: ['id' => $item]);

		$this->assertEquals([], $this->getReaders($lesson), 'la capture retirée, la liste revient à une colonne');

	}

	/** Les listes d'étapes que la lecture de la leçon met en deux colonnes. */
	private function getReaders(int $lesson): array {

		$eLesson = new Lesson(['id' => $lesson]);

		LessonLib::fillReadable($eLesson);

		return $eLesson['cBlockReader']->getIds();

	}

	/**
	 * Les repères de la capture d'une étape s'écrivent par une modification du seul réglage, qui le
	 * remplace en entier : l'instant renvoyé reste, et les repères se relisent tels qu'ils sont
	 * reconstruits. Une forme fausse, une borne franchie et le repère de trop sont refusés sous leur
	 * nom. Une capture remplacée garde les repères, une capture retirée les emporte, l'instant restant.
	 */
	public function testMarks(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$lesson = $this->createLesson();
		$steps = $this->createParent($lesson, \block\BlockTypeLib::STEPS, \block\BlockTypeLib::NUMBERS)['body']['id'];
		$item = $this->createItem($lesson, $steps, 'Repérée', ['at' => 42])['body']['id'];

		$this->callApi('PUT', 'block/{id}/media', get: ['id' => $item], body: ['content' => $this->getImage()]);

		$marks = [
			['type' => 'box', 'x' => 10, 'y' => '20.5', 'w' => 30, 'h' => 15],
			['type' => 'ring', 'x' => 72.25, 'y' => 40],
		];

		$put = $this->callApi('PUT', 'block/{id}', get: ['id' => $item], body: ['properties' => ['settings'], 'settings' => ['at' => 42, 'marks' => $marks]]);

		$this->assertEquals(200, $put['status'], 'les repères se posent : '.json_encode($put['body']));

		$expected = [
			'at' => 42,
			'marks' => [
				['h' => 15.0, 'type' => 'box', 'w' => 30.0, 'x' => 10.0, 'y' => 20.5],
				['type' => 'ring', 'x' => 72.25, 'y' => 40.0],
			],
		];

		// La colonne json rend ses clés dans l'ordre que MySQL choisit, et non dans celui de l'écriture :
		// chaque repère se relit trié.
		$read = function() use($item): array {

			$body = $this->callApi('GET', 'block/{id}', get: ['id' => $item])['body'];

			foreach($body['settings']['marks'] ?? [] as $position => $mark) {
				ksort($mark);
				$body['settings']['marks'][$position] = $mark;
			}

			return $body;

		};

		$this->assertEquals($expected, $read()['settings'] ?? NULL, 'les repères se relisent à côté de l\'instant');
		$this->assertEquals('Repérée', $read()['title'] ?? NULL, 'le titre n\'est pas touché par une modification du réglage seul');

		$refusals = [
			'Block::settings.format' => [['type' => 'arrow', 'x' => 1, 'y' => 1]],
			'Block::settings.mark' => [['type' => 'box', 'x' => 90, 'y' => 1, 'w' => 20, 'h' => 5]],
			'Block::settings.marks' => array_fill(0, \block\BlockSetting::STEP_MARKS_MAX + 1, ['type' => 'ring', 'x' => 1, 'y' => 1]),
		];

		foreach($refusals as $code => $refused) {

			$response = $this->callApi('PUT', 'block/{id}', get: ['id' => $item], body: ['properties' => ['settings'], 'settings' => ['at' => 42, 'marks' => $refused]]);

			$this->assertEquals(400, $response['status'], $code);
			$this->assertErrorCode($code, $response, $code);

		}

		$this->assertEquals($expected, $read()['settings'] ?? NULL, 'un refus n\'écrit rien');

		$this->callApi('PUT', 'block/{id}/media', get: ['id' => $item], body: ['content' => $this->getImage('#c03020')]);

		$this->assertEquals($expected, $read()['settings'] ?? NULL, 'une capture remplacée garde les repères');

		$this->assertEquals(200, $this->callApi('DELETE', 'block/{id}/media', get: ['id' => $item])['status'], 'la capture se retire');
		$this->assertEquals(['at' => 42], $read()['settings'] ?? NULL, 'une capture retirée emporte les repères, l\'instant reste');

	}

	/**
	 * Une copie prend son image sous un hash neuf : une image posée ensuite sur la copie, qui réutilise
	 * son hash, laisse l'original intact. Vaut pour la copie d'un bloc et pour celle d'une leçon.
	 */
	public function testDuplicateKeepsOriginal(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$lesson = $this->createLesson();
		$steps = $this->createParent($lesson, \block\BlockTypeLib::STEPS, \block\BlockTypeLib::NUMBERS)['body']['id'];
		$item = $this->createItem($lesson, $steps, 'Original')['body']['id'];

		$this->callApi('PUT', 'block/{id}/media', get: ['id' => $item], body: ['content' => $this->getImage()]);

		$hash = $this->getMedia($item);

		if($this->assertDecorPresent($hash !== NULL, 'l\'image de l\'étape originale') === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getAdmin());

		$eBlockCopy = \block\BlockLib::duplicate(\block\BlockLib::getById($steps));

		$itemCopy = \block\Block::model()
			->select('id')
			->whereParent($eBlockCopy)
			->whereTitle('Original')
			->get()['id'];

		$lessonCopy = $this->createLesson('Leçon copiée');

		\block\BlockLib::duplicateByOwnerAndReference(BlockOwnerLib::LESSON, $lesson, $lessonCopy);

		$itemLessonCopy = \block\Block::model()
			->select('id')
			->whereReference($lessonCopy)
			->whereMedia('!=', NULL)
			->get()['id'];

		foreach(['du bloc' => $itemCopy, 'de la leçon' => $itemLessonCopy] as $case => $copy) {

			$hashCopy = $this->getMedia($copy);

			$this->assertTrue($hashCopy !== NULL and substr($hashCopy, 0, 20) !== substr($hash, 0, 20), 'la copie '.$case.' a son propre hash');
			$this->assertEquals(\media\Media::ACTIVE, $this->getMediaStatus($hashCopy), 'le média de la copie '.$case.' est actif');

			$this->assertEquals(200, $this->callApi('PUT', 'block/{id}/media', get: ['id' => $copy], body: ['content' => $this->getImage('#2040c0')])['status'], 'une image sur la copie '.$case);
			$this->assertEquals($hash, $this->getMedia($item), 'l\'original garde son image après la copie '.$case);
			$this->assertEquals(\media\Media::ACTIVE, $this->getMediaStatus($hash), 'le média de l\'original reste actif après la copie '.$case);

		}

	}

	/**
	 * Le retrait d'un parent emporte les images de ses étapes, et celui d'une leçon les images de tous
	 * ses blocs (`LessonLib::deleteWithCourse()`).
	 */
	public function testRemoveTakesMedia(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$lesson = $this->createLesson();
		$steps = $this->createParent($lesson, \block\BlockTypeLib::STEPS, \block\BlockTypeLib::NUMBERS)['body']['id'];

		$hashes = [];

		foreach(['Une', 'Deux'] as $title) {

			$item = $this->createItem($lesson, $steps, $title)['body']['id'];

			$this->callApi('PUT', 'block/{id}/media', get: ['id' => $item], body: ['content' => $this->getImage()]);

			$hashes[] = $this->getMedia($item);

		}

		if($this->assertDecorPresent(count(array_filter($hashes)) === 2, 'les images des deux étapes') === FALSE) {
			return;
		}

		$this->assertEquals(200, $this->callApi('DELETE', 'block/{id}', get: ['id' => $steps])['status'], 'le parent se retire');

		foreach($hashes as $position => $hash) {
			$this->assertEquals(\media\Media::DELETED, $this->getMediaStatus($hash), 'l\'image de l\'étape '.$position.' part avec le parent');
		}

		$lessonRemoved = $this->createLesson('Leçon retirée');
		$stepsRemoved = $this->createParent($lessonRemoved, \block\BlockTypeLib::STEPS, \block\BlockTypeLib::NUMBERS)['body']['id'];
		$itemRemoved = $this->createItem($lessonRemoved, $stepsRemoved, 'Dans la leçon')['body']['id'];

		$this->callApi('PUT', 'block/{id}/media', get: ['id' => $itemRemoved], body: ['content' => $this->getImage()]);

		$hash = $this->getMedia($itemRemoved);

		if($this->assertDecorPresent($hash !== NULL, 'l\'image de l\'étape de la leçon à retirer') === FALSE) {
			return;
		}

		$this->assertEquals(200, $this->callApi('DELETE', 'lesson/{id}', get: ['id' => $lessonRemoved])['status'], 'la leçon se retire');
		$this->assertEquals(0, \block\Block::model()->whereReference($lessonRemoved)->whereOwner(BlockOwnerLib::LESSON)->count(), 'ses blocs partent avec elle');
		$this->assertEquals(\media\Media::DELETED, $this->getMediaStatus($hash), 'l\'image de son étape part avec elle');

	}

	/**
	 * Le sommaire se pose par l'API comme à l'écran : une fois par leçon, au premier niveau, sans copie ;
	 * la vidéo à venir dans le sommaire seul ; retiré, il emporte ses blocs.
	 */
	public function testSummary(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$lesson = $this->createLesson();

		$summary = $this->callApi('POST', 'block', body: ['lesson' => $lesson, 'parent' => NULL, 'type' => BlockTypeLib::SUMMARY]);

		$this->assertEquals(201, $summary['status'], 'le sommaire se pose : '.json_encode($summary['body']));

		$second = $this->callApi('POST', 'block', body: ['lesson' => $lesson, 'parent' => NULL, 'type' => BlockTypeLib::SUMMARY]);

		$this->assertEquals(400, $second['status'], 'un second sommaire');
		$this->assertErrorCode('Block::type.placed', $second, 'un second sommaire');

		$video = $this->callApi('POST', 'block', body: ['lesson' => $lesson, 'parent' => $summary['body']['id'], 'type' => BlockTypeLib::VIDEO_SOON, 'title' => 'Vidéo 3.1', 'settings' => ['minutes' => 7]]);

		$this->assertEquals(201, $video['status'], 'la vidéo à venir dans le sommaire : '.json_encode($video['body']));

		$videoTop = $this->callApi('POST', 'block', body: ['lesson' => $lesson, 'parent' => NULL, 'type' => BlockTypeLib::VIDEO_SOON, 'title' => 'Vidéo 3.2', 'settings' => ['minutes' => 7]]);

		$this->assertEquals(400, $videoTop['status'], 'une vidéo à venir au premier niveau');
		$this->assertErrorCode('Block::type.allowed', $videoTop, 'une vidéo à venir au premier niveau');

		$this->assertEquals(200, $this->callApi('DELETE', 'block/{id}', get: ['id' => $summary['body']['id']])['status'], 'le sommaire se retire');
		$this->assertEquals(0, \block\Block::model()->whereId($video['body']['id'])->count(), 'sa vidéo à venir part avec lui');

	}

	/** Une section de premier niveau, avec ou sans ancre dans le corps. */
	private function createSection(int $lesson, string $title, array $body = []): array {

		return $this->callApi('POST', 'block', body: $body + [
			'lesson' => $lesson,
			'parent' => NULL,
			'type' => \block\BlockTypeLib::SECTION,
			'title' => $title,
			'settings' => ['kicker' => NULL],
		]);

	}

	private function getAnchor(int $block): ?string {
		return \block\Block::model()->select('anchor')->whereId($block)->get()['anchor'];
	}

	/**
	 * L'ancre d'une section se pose et se retire par l'API, ne vise qu'un bloc de sa leçon, et rien
	 * ne la recalcule : ni une modification sans elle, à l'écran comme par l'API, ni un déplacement, ni
	 * la copie de la leçon. Une section dupliquée dans la même leçon naît sans ancre.
	 */
	public function testAnchor(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$lesson = $this->createLesson();
		$lessonOther = $this->createLesson('Autre leçon');

		$section = $this->createSection($lesson, 'Régler le semoir', ['anchor' => 'regler-le-semoir']);

		$this->assertEquals(201, $section['status'], 'une section avec son ancre : '.json_encode($section['body']));
		$this->assertEquals('regler-le-semoir', $section['body']['anchor'] ?? NULL, 'l\'ancre se relit à la création');

		$sectionId = $section['body']['id'];

		$this->assertEquals('regler-le-semoir', $this->callApi('GET', 'block/{id}', get: ['id' => $sectionId])['body']['anchor'] ?? NULL, 'l\'ancre se relit');

		$plain = $this->createSection($lesson, 'Sans ancre');

		$this->assertEquals(201, $plain['status'], 'une section sans ancre : '.json_encode($plain['body']));
		$plainRead = $this->callApi('GET', 'block/{id}', get: ['id' => $plain['body']['id']])['body'];

		$this->assertTrue(array_key_exists('anchor', $plainRead) and $plainRead['anchor'] === NULL, 'l\'ancre se relit null quand le corps ne la portait pas : '.json_encode($plainRead));

		$blocksBefore = count($this->getBlocks($lesson));

		$duplicate = $this->createSection($lesson, 'Doublon', ['anchor' => 'regler-le-semoir']);

		$this->assertEquals(400, $duplicate['status'], 'la même ancre dans la même leçon');
		$this->assertErrorCode('Block::anchor.duplicate', $duplicate, 'la même ancre dans la même leçon');
		$this->assertEquals($blocksBefore, count($this->getBlocks($lesson)), 'le doublon n\'a rien écrit');

		$duplicateUpdate = $this->callApi('PUT', 'block/{id}', get: ['id' => $plain['body']['id']], body: ['properties' => ['anchor'], 'anchor' => 'regler-le-semoir']);

		$this->assertEquals(400, $duplicateUpdate['status'], 'une autre section qui prend l\'ancre');
		$this->assertErrorCode('Block::anchor.duplicate', $duplicateUpdate, 'une autre section qui prend l\'ancre');
		$this->assertEquals(NULL, $this->getAnchor($plain['body']['id']), 'la section refusée reste sans ancre');

		$other = $this->createSection($lessonOther, 'Régler le semoir', ['anchor' => 'regler-le-semoir']);

		$this->assertEquals(201, $other['status'], 'la même ancre dans une autre leçon : '.json_encode($other['body']));

		// Un accent n'existe pas dans le jeu de caractères de la colonne : le schéma le refuse avant le format.
		$accent = $this->createSection($lesson, 'Mal écrite', ['anchor' => 'régler']);

		$this->assertEquals(400, $accent['status'], 'l\'ancre régler');
		$this->assertErrorCode('Block::anchor.check', $accent, 'l\'ancre régler');

		foreach(['Regler', 'regler--semoir', '-regler', 'regler-', 'regler le semoir'] as $anchor) {

			$wrong = $this->createSection($lesson, 'Mal écrite', ['anchor' => $anchor]);

			$this->assertEquals(400, $wrong['status'], 'l\'ancre '.$anchor);
			$this->assertErrorCode('Block::anchor.format', $wrong, 'l\'ancre '.$anchor);

		}

		$long = $this->createSection($lesson, 'Trop longue', ['anchor' => str_repeat('a', 61)]);

		$this->assertEquals(400, $long['status'], 'une ancre de 61 caractères');
		$this->assertErrorCode('Block::anchor.check', $long, 'une ancre de 61 caractères');

		$callout = $this->callApi('POST', 'block', body: [
			'lesson' => $lesson,
			'parent' => NULL,
			'type' => \block\BlockTypeLib::CALLOUT,
			'variant' => \block\BlockTypeLib::INFO,
			'title' => 'Un encadré',
			'content' => NULL,
			'anchor' => 'un-encadre',
		]);

		$this->assertEquals(201, $callout['status'], 'une ancre sur un encadré : '.json_encode($callout['body']));
		$this->assertEquals('un-encadre', $this->getAnchor($callout['body']['id']), 'l\'encadré la garde');

		// Une étape se vise dans un bloc d'étapes, pas parmi des chiffres clés, qui ne la rendent pas en
		// un nœud qui puisse la porter. Posée après coup, l'ancre est jugée sur le parent relu.
		$steps = $this->createParent($lesson, \block\BlockTypeLib::STEPS, \block\BlockTypeLib::NUMBERS)['body']['id'];
		$step = $this->createItem($lesson, $steps, 'Ouvrir le semoir')['body']['id'];

		$stepAnchor = $this->callApi('PUT', 'block/{id}', get: ['id' => $step], body: ['properties' => ['anchor'], 'anchor' => 'ouvrir-le-semoir']);

		$this->assertEquals(200, $stepAnchor['status'], 'une ancre sur une étape : '.json_encode($stepAnchor['body']));
		$this->assertEquals('ouvrir-le-semoir', $this->getAnchor($step), 'l\'étape la garde');

		$figure = $this->createParent($lesson, \block\BlockTypeLib::FIGURE, title: '1')['body']['id'];
		$figureItem = $this->createItem($lesson, $figure, '2')['body']['id'];

		$figureAnchor = $this->callApi('PUT', 'block/{id}', get: ['id' => $figureItem], body: ['properties' => ['anchor'], 'anchor' => 'un-chiffre']);

		$this->assertEquals(400, $figureAnchor['status'], 'une ancre sur un chiffre');
		$this->assertErrorCode('Block::anchor.type', $figureAnchor, 'une ancre sur un chiffre');
		$this->assertEquals(NULL, $this->getAnchor($figureItem), 'le chiffre reste sans ancre');

		$blocksBefore = count($this->getBlocks($lesson));

		$item = $this->callApi('POST', 'block', body: [
			'lesson' => $lesson,
			'parent' => NULL,
			'type' => \block\BlockTypeLib::ITEM,
			'title' => 'Étape sans parent',
			'content' => NULL,
			'settings' => [],
			'anchor' => 'une-etape',
		]);

		$this->assertEquals(['Block::type.allowed'], array_column($item['body'], 'code'), 'un type refusé ne juge pas l\'ancre : '.json_encode($item['body']));
		$this->assertEquals($blocksBefore, count($this->getBlocks($lesson)), 'aucun refus n\'a écrit');

		// Une modification complète sans ancre, par l'API puis à l'écran, et un déplacement.
		$rename = $this->callApi('PUT', 'block/{id}', get: ['id' => $sectionId], body: ['title' => 'Régler le semoir à disques', 'settings' => ['kicker' => 'Étape 1']]);

		$this->assertEquals(200, $rename['status'], 'la section se renomme : '.json_encode($rename['body']));
		$this->assertEquals('regler-le-semoir', $this->getAnchor($sectionId), 'renommée par l\'API sans l\'ancre, la section la garde');

		$eBlock = \block\BlockLib::getById($sectionId);

		$fw = new \FailWatch();

		$properties = \block\BlockTypeLib::getProperties(\block\BlockTypeLib::SECTION);
		// L'écran poste le fond de la section dans un champ caché, à sa valeur en base.
		$eBlock->build($properties, ['variant' => $eBlock['variant'], 'title' => 'Régler le semoir', 'settings' => ['kicker' => 'Étape 2']]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('modification à l\'écran refusée : '.json_encode($fw->get())));

		\block\BlockLib::update($eBlock, $properties);

		$this->assertEquals('regler-le-semoir', $this->getAnchor($sectionId), 'modifiée à l\'écran, la section garde son ancre');

		\block\BlockLib::incrementPosition(\block\BlockLib::getById($sectionId), 1);

		$this->assertEquals('regler-le-semoir', $this->getAnchor($sectionId), 'déplacée, la section garde son ancre');

		// La copie dans la même leçon et la copie de la leçon.
		\user\ConnectionLib::setOnline($this->getAdmin());

		$eBlockCopy = \block\BlockLib::duplicate(\block\BlockLib::getById($sectionId));

		$this->assertTrue($eBlockCopy->notEmpty(), 'la section se duplique');
		$this->assertEquals(NULL, $this->getAnchor($eBlockCopy['id']), 'la section dupliquée naît sans ancre');
		$this->assertEquals('regler-le-semoir', $this->getAnchor($sectionId), 'l\'original garde la sienne');

		$lessonCopy = $this->createLesson('Leçon copiée');

		\block\BlockLib::duplicateByOwnerAndReference(BlockOwnerLib::LESSON, $lesson, $lessonCopy);

		$anchorsCopy = \block\Block::model()
			->select('anchor')
			->whereOwner(BlockOwnerLib::LESSON)
			->whereReference($lessonCopy)
			->whereAnchor('!=', NULL)
			->getColumn('anchor');

		sort($anchorsCopy);

		$this->assertEquals(['ouvrir-le-semoir', 'regler-le-semoir', 'un-encadre'], $anchorsCopy, 'la copie de la leçon garde les ancres de l\'étape, de la section et de l\'encadré, celle de la section une seule fois');

		$remove = $this->callApi('PUT', 'block/{id}', get: ['id' => $sectionId], body: ['properties' => ['anchor'], 'anchor' => NULL]);

		$this->assertEquals(200, $remove['status'], 'l\'ancre se retire : '.json_encode($remove['body']));
		$this->assertEquals(NULL, $this->getAnchor($sectionId), 'null retire l\'ancre');

		$retake = $this->callApi('PUT', 'block/{id}', get: ['id' => $plain['body']['id']], body: ['properties' => ['anchor'], 'anchor' => 'regler-le-semoir']);

		$this->assertEquals(200, $retake['status'], 'l\'ancre libérée se reprend : '.json_encode($retake['body']));

		$this->assertEquals(200, $this->callApi('PUT', 'block/{id}', get: ['id' => $plain['body']['id']], body: ['properties' => ['anchor'], 'anchor' => ''])['status'], 'une chaîne vide');
		$this->assertEquals(NULL, $this->getAnchor($plain['body']['id']), 'une chaîne vide retire l\'ancre');

		$retake = $this->callApi('PUT', 'block/{id}', get: ['id' => $plain['body']['id']], body: ['properties' => ['anchor'], 'anchor' => 'regler-le-semoir']);

		$this->assertEquals(200, $retake['status'], 'l\'ancre se repose : '.json_encode($retake['body']));

		$same = $this->callApi('PUT', 'block/{id}', get: ['id' => $plain['body']['id']], body: ['title' => 'Sans ancre', 'settings' => ['kicker' => NULL], 'anchor' => 'regler-le-semoir']);

		$this->assertEquals(200, $same['status'], 'la section qui porte l\'ancre la renvoie telle quelle : '.json_encode($same['body']));

	}

	/**
	 * L'ancre d'un texte (lot G79) se pose et se garde comme celle d'une section, et partage avec elles
	 * l'unicité dans la leçon : un lien ne sait pas sur quel type il tombe. Déplacé, le texte reste au
	 * premier niveau avec son ancre, même par-dessus un parent : un rang ne change pas de fratrie.
	 */
	public function testTextAnchor(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$lesson = $this->createLesson();

		$text = $this->callApi('POST', 'block', body: [
			'lesson' => $lesson,
			'parent' => NULL,
			'type' => \block\BlockTypeLib::TEXT,
			'content' => '<p>Un texte.</p>',
			'anchor' => 'un-texte',
		]);

		$this->assertEquals(201, $text['status'], 'un texte avec son ancre : '.json_encode($text['body']));
		$this->assertEquals('un-texte', $text['body']['anchor'] ?? NULL, 'l\'ancre du texte se relit à la création');

		$textId = $text['body']['id'];

		$this->assertEquals('un-texte', $this->callApi('GET', 'block/{id}', get: ['id' => $textId])['body']['anchor'] ?? NULL, 'l\'ancre du texte se relit');

		$section = $this->createSection($lesson, 'Régler le semoir', ['anchor' => 'regler-le-semoir']);

		$this->assertEquals(201, $section['status'], 'une section avec son ancre : '.json_encode($section['body']));

		$blocksBefore = count($this->getBlocks($lesson));

		$textDuplicate = $this->callApi('POST', 'block', body: [
			'lesson' => $lesson,
			'parent' => NULL,
			'type' => \block\BlockTypeLib::TEXT,
			'content' => '<p>Un autre texte.</p>',
			'anchor' => 'regler-le-semoir',
		]);

		$this->assertEquals(400, $textDuplicate['status'], 'un texte qui reprend l\'ancre d\'une section');
		$this->assertErrorCode('Block::anchor.duplicate', $textDuplicate, 'un texte qui reprend l\'ancre d\'une section');

		$sectionDuplicate = $this->createSection($lesson, 'Doublon', ['anchor' => 'un-texte']);

		$this->assertEquals(400, $sectionDuplicate['status'], 'une section qui reprend l\'ancre d\'un texte');
		$this->assertErrorCode('Block::anchor.duplicate', $sectionDuplicate, 'une section qui reprend l\'ancre d\'un texte');
		$this->assertEquals($blocksBefore, count($this->getBlocks($lesson)), 'aucun doublon n\'a écrit');

		$textUpdate = $this->callApi('PUT', 'block/{id}', get: ['id' => $textId], body: ['content' => '<p>Un texte réécrit.</p>']);

		$this->assertEquals(200, $textUpdate['status'], 'le texte se modifie sans l\'ancre : '.json_encode($textUpdate['body']));
		$this->assertEquals('un-texte', $this->getAnchor($textId), 'modifié par l\'API sans l\'ancre, le texte la garde');

		$steps = $this->createParent($lesson, \block\BlockTypeLib::STEPS, \block\BlockTypeLib::NUMBERS)['body']['id'];

		// La leçon naît avec son texte d'introduction : le texte ancré la suit, puis la section et les étapes.
		$position = \block\BlockLib::getById($textId)['position'];

		\block\BlockLib::incrementPosition(\block\BlockLib::getById($textId), 1);
		\block\BlockLib::incrementPosition(\block\BlockLib::getById($textId), 1);

		$eBlockText = \block\BlockLib::getById($textId);

		$this->assertEquals($position + 2, $eBlockText['position'], 'le texte est passé sous la section puis sous les étapes');
		$this->assertTrue($eBlockText['parent']->empty(), 'déplacé par-dessus les étapes, il reste au premier niveau');
		$this->assertEquals('un-texte', $eBlockText['anchor'], 'avec son ancre');

		$ids = \block\Block::model()
			->select('id')
			->whereOwner(BlockOwnerLib::LESSON)
			->whereReference($lesson)
			->whereParent(new \block\Block())
			->whereId('!=', $textId)
			->sort(['position' => SORT_ASC])
			->getColumn('id');

		\block\BlockLib::updatePositions(BlockOwnerLib::LESSON, $lesson, [$textId, ...$ids]);

		$eBlockText = \block\BlockLib::getById($textId);

		$this->assertTrue($eBlockText['parent']->empty() and $eBlockText['position'] === 0, 'rangé en tête par le plan, il reste au premier niveau : '.$eBlockText['position']);
		$this->assertEquals('un-texte', $eBlockText['anchor'], 'avec son ancre');

		$remove = $this->callApi('PUT', 'block/{id}', get: ['id' => $textId], body: ['properties' => ['anchor'], 'anchor' => NULL]);

		$this->assertEquals(200, $remove['status'], 'l\'ancre du texte se retire : '.json_encode($remove['body']));
		$this->assertEquals(NULL, $this->getAnchor($textId), 'null retire l\'ancre du texte');

	}

	/**
	 * Deux écritures de la même ancre passées toutes deux par `Block::anchor.duplicate` : l'index
	 * refuse la seconde, que `BlockLib` rend sous le même nom, sans exception, sans rang décalé, et sans
	 * vider la transaction de l'appelant (ici celle du test).
	 */
	public function testAnchorRace(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$lesson = $this->createLesson();

		$first = $this->createSection($lesson, 'Première', ['anchor' => 'course'])['body']['id'];
		$second = $this->createSection($lesson, 'Deuxième')['body']['id'];
		$this->createSection($lesson, 'Troisième');

		$positions = $this->getPositions($lesson);

		// Sans `build()`, dont l'étape `duplicate` refuserait l'ancre : le test pose l'état où arrive la
		// seconde écriture, une fois les deux lectures passées.
		$eBlockRival = new \block\Block([
			'owner' => BlockOwnerLib::LESSON,
			'reference' => $lesson,
			'parent' => new \block\Block(),
			'type' => \block\BlockTypeLib::SECTION,
			'title' => 'Rivale',
			'settings' => ['kicker' => NULL],
			'anchor' => 'course',
			'eBlockAfter' => \block\BlockLib::getById($first),
			'eBlockBefore' => new \block\Block(),
		]);

		$fw = new \FailWatch();

		\block\BlockLib::create($eBlockRival);

		$this->assertTrue($fw->has('Block::anchor.duplicate'), 'la création perdue à l\'index se refuse sous son nom : '.$fw);
		$this->assertEquals($positions, $this->getPositions($lesson), 'aucune ligne ni aucun rang ne change');
		$this->assertTrue(\block\Block::model()->inTransaction(), 'la transaction de l\'appelant reste ouverte');

		// Sans `build()`, pour la même raison.
		$eBlockSecond = \block\BlockLib::getById($second);
		$eBlockSecond['anchor'] = 'course';

		$fw = new \FailWatch();

		\block\BlockLib::update($eBlockSecond, ['anchor']);

		$this->assertTrue($fw->has('Block::anchor.duplicate'), 'la modification perdue à l\'index se refuse sous son nom : '.$fw);
		$this->assertEquals(NULL, $this->getAnchor($second), 'la section modifiée reste sans ancre');
		$this->assertTrue(\block\Block::model()->inTransaction(), 'la transaction de l\'appelant reste ouverte');

	}

	/**
	 * Par l'API comme à l'écran, un onglet et un pli gardent la photo d'un texte dans leur Texte, et une
	 * étape la perd : le parent est relu avant que le texte soit écrit (`load()`, `getById()`), et une
	 * étape écrit son texte avec les options de son parent.
	 */
	public function testFigure(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$lesson = $this->createLesson();

		$content = '<p>Avant.</p><figure data-interactive="true"><div data-type="image" data-w="100" data-h="80" data-url="https://media.exemple.org/photo.jpg" data-color="#ffffff"></div><figcaption>Une légende</figcaption></figure>';
		$figure = '<figure interactive="true"><image url="https://media.exemple.org/photo.jpg" color="#ffffff" width="100" height="80"/><figcaption>Une légende</figcaption></figure>';

		$getContent = fn(int $id): ?string => \block\BlockLib::getById($id)['content'];

		foreach([
			\block\BlockTypeLib::TABS => 1,
			\block\BlockTypeLib::ACCORDION => 1,
			\block\BlockTypeLib::STEPS => 0,
		] as $type => $expected) {

			$parent = $this->createParent($lesson, $type, match($type) {
				\block\BlockTypeLib::STEPS => \block\BlockTypeLib::NUMBERS,
				\block\BlockTypeLib::TABS, \block\BlockTypeLib::ACCORDION => NULL,
			});

			$this->assertEquals(201, $parent['status'], $type.' créé : '.json_encode($parent['body']));

			// Sous des onglets ou un accordéon, l'enfant est un volet, qui porte son texte dans le Texte qui
			// naît avec lui.
			$child = match($type) {
				\block\BlockTypeLib::STEPS => ['type' => \block\BlockTypeLib::ITEM, 'settings' => []],
				\block\BlockTypeLib::TABS, \block\BlockTypeLib::ACCORDION => ['type' => \block\BlockTypeLib::PANEL, 'variant' => \block\BlockTypeLib::PLAIN],
			};

			$item = $this->callApi('POST', 'block', body: [
				'lesson' => $lesson,
				'parent' => $parent['body']['id'],
				'title' => 'Deuxième',
				'content' => $content,
			] + $child);

			// Une étape n'accepte pas de photo : la figure est refusée, jamais retirée sans rien dire, et
			// rien ne s'écrit. Le texte sans photo s'écrit, puis la photo est refusée à la modification.
			if($expected === 0) {

				$this->assertEquals(400, $item['status'], $type.', enfant avec une photo refusé : '.json_encode($item['body']));
				$this->assertErrorCode('Block::content.figure', $item, $type.', la photo est refusée à la création');

				$item = $this->callApi('POST', 'block', body: [
					'lesson' => $lesson,
					'parent' => $parent['body']['id'],
					'title' => 'Deuxième',
					'content' => '<p>Avant.</p>',
				] + $child);

			}

			$this->assertEquals(201, $item['status'], $type.', enfant créé : '.json_encode($item['body']));

			$written = match($type) {
				\block\BlockTypeLib::STEPS => $item['body']['id'],
				\block\BlockTypeLib::TABS, \block\BlockTypeLib::ACCORDION => \block\BlockLib::getWithChildren($item['body']['id'])['cBlock']->first()['id'],
			};

			$this->assertEquals($expected, substr_count($getContent($written), $figure), $type.', la photo et sa légende à la création');

			$update = $this->callApi('PUT', 'block/{id}', get: ['id' => $written], body: match($type) {
				\block\BlockTypeLib::STEPS => ['title' => 'Deuxième relue', 'content' => $content, 'settings' => []],
				\block\BlockTypeLib::TABS, \block\BlockTypeLib::ACCORDION => ['content' => $content],
			});

			if($expected === 0) {
				$this->assertEquals(400, $update['status'], $type.', enfant modifié avec une photo refusé : '.json_encode($update['body']));
				$this->assertErrorCode('Block::content.figure', $update, $type.', la photo est refusée à la modification');
				$this->assertEquals('<main><p>Avant.</p></main>', $getContent($written), $type.', le texte reste celui d\'avant');
				continue;
			}

			$this->assertEquals(200, $update['status'], $type.', Texte du volet modifié : '.json_encode($update['body']));
			$this->assertEquals($expected, substr_count($getContent($written), $figure), $type.', la photo et sa légende à la modification');

		}

		// Une figure que le nettoyage retirerait, dans un type qui accepte les photos, est refusée sous
		// le même nom, et le texte n'est pas écrit.
		$text = $this->createParent($lesson, \block\BlockTypeLib::TEXT);
		$image = '<div data-type="image" data-w="100" data-h="80" data-url="https://media.exemple.org/photo.jpg" data-color="#ffffff"></div>';

		foreach([
			'une figure sans data-interactive' => '<figure>'.$image.'</figure>',
			'une photo sans largeur' => '<figure data-interactive="true">'.str_replace(' data-w="100"', '', $image).'</figure>',
			'une adresse javascript:' => '<figure data-interactive="true">'.str_replace('https://media.exemple.org/photo.jpg', 'javascript:alert(1)', $image).'</figure>',
		] as $case => $figureLost) {

			$refused = $this->callApi('PUT', 'block/{id}', get: ['id' => $text['body']['id']], body: ['content' => '<p>Avant.</p>'.$figureLost]);

			$this->assertEquals(400, $refused['status'], $case.' : '.json_encode($refused['body']));
			$this->assertErrorCode('Block::content.figure', $refused, $case);
			$this->assertEquals('<main><p>Texte de Première.</p></main>', $getContent($text['body']['id']), $case.', rien n\'est écrit');

		}

	}

	/** Une image d'un format donné, produite par le même Imagick que celui du pipeline. */
	private function getImageAs(string $format): string {

		$image = new \Imagick();
		$image->newImage(300, 200, new \ImagickPixel('#4a7c2f'));
		$image->setImageFormat($format);

		$content = base64_encode($image->getImageBlob());

		$image->clear();

		return $content;

	}

	/**
	 * Une photo d'un texte se dépose par `block/image` sur une leçon de la clé, et la figure rendue se
	 * colle telle quelle dans un texte, qui la garde et la cite par son hash : c'est cette citation qui
	 * la garde du ménage (`EditorLib::clean()`). Le dépôt est borné en taille et en format, plus bas que
	 * la capture d'une étape, et refusé hors de la clé et sans le scope d'écriture. Les mutants : la
	 * borne de taille, la liste des formats, la garde d'état (`testImageAcceptWrite()`) et le scope.
	 */
	public function testImage(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$lesson = $this->createLesson();

		$image = $this->callApi('POST', 'block/image', body: ['lesson' => $lesson, 'content' => $this->getImage()]);

		$this->assertEquals(201, $image['status'], 'la photo se dépose : '.json_encode($image['body']));
		$this->assertEquals(['hash', 'width', 'height', 'color', 'version', 'url', 'figure'], array_keys($image['body']), 'la réponse rend la photo et sa figure');
		$this->assertEquals([600, 400], [$image['body']['width'], $image['body']['height']], 'la taille de la photo');

		$hash = $image['body']['hash'];

		$eMedia = \media\Media::model()
			->select('type', 'status', 'user')
			->whereHash($hash)
			->get();

		$this->assertTrue($eMedia->notEmpty(), 'un média est créé');
		$this->assertEquals(['editor', \media\Media::ACTIVE], [$eMedia['type'], $eMedia['status']], 'au type des images de texte, actif');

		$this->assertTrue(str_starts_with($image['body']['url'], 'http') and str_contains($image['body']['url'], $hash), 'l\'adresse sert la photo déposée');

		$text = $this->createParent($lesson, \block\BlockTypeLib::TEXT);

		$update = $this->callApi('PUT', 'block/{id}', get: ['id' => $text['body']['id']], body: ['content' => '<p>Avant.</p>'.$image['body']['figure']]);

		$this->assertEquals(200, $update['status'], 'la figure rendue se colle dans un texte : '.json_encode($update['body']));

		$content = \block\BlockLib::getById($text['body']['id'])['content'];

		$this->assertTrue(str_contains($content, ' xyz="'.$hash.'"'), 'le texte cite la photo par son hash, ce qui la garde du ménage : '.$content);
		$this->assertEquals(1, substr_count($content, '<image '), 'le texte garde la photo');

		foreach(['png' => 'un PNG', 'gif' => 'un GIF', 'webp' => 'un WebP'] as $format => $case) {
			$other = $this->callApi('POST', 'block/image', body: ['lesson' => $lesson, 'content' => $this->getImageAs($format)]);
			$this->assertEquals(201, $other['status'], $case.' se dépose : '.json_encode($other['body']));
		}

		// Le compte se borne au compte d'API du test : la base de dev est partagée, et une autre session
		// peut y déposer une image de texte pendant que le test tourne.
		$count = fn(): int => \media\Media::model()
			->whereType('editor')
			->whereUser($eMedia['user'])
			->count();
		$before = $count();

		// La borne : un fichier de 6 Mo passe le plafond commun de l'API (10 Mo) mais pas celui des photos
		// de texte. La chaîne n'a pas à être une image, la taille se mesurant avant le décodage.
		$large = $this->callApi('POST', 'block/image', body: ['lesson' => $lesson, 'content' => str_repeat('AAAA', (int)(6 * 1024 * 1024 / 3))]);

		$this->assertEquals(413, $large['status'], 'un fichier au-delà de '.\block\BlockSetting::FIGURE_API_SIZE_MAX.' Mo');
		$this->assertErrorCode('media_too_large', $large, 'un fichier trop lourd');

		$svg = base64_encode('<svg xmlns="http://www.w3.org/2000/svg" width="100" height="100"><rect width="100" height="100" fill="#4a7c2f"/></svg>');

		foreach([
			'un PDF' => base64_encode("%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF"),
			'un SVG' => $svg,
			'un BMP' => $this->getImageAs('bmp'),
		] as $case => $content) {

			$refused = $this->callApi('POST', 'block/image', body: ['lesson' => $lesson, 'content' => $content]);

			$this->assertEquals(400, $refused['status'], $case.' : '.json_encode($refused['body']));
			$this->assertErrorCode('media_invalid_format', $refused, $case);

		}

		$invalid = $this->callApi('POST', 'block/image', body: ['lesson' => $lesson, 'content' => 'pas du base64 !']);

		$this->assertEquals(400, $invalid['status'], 'un contenu qui n\'est pas du base64');
		$this->assertErrorCode('media_invalid_encoding', $invalid, 'un contenu qui n\'est pas du base64');

		$missing = $this->callApi('POST', 'block/image', body: ['content' => $this->getImage()]);

		$this->assertEquals(400, $missing['status'], 'sans leçon : '.json_encode($missing['body']));

		$lessonOther = 0;

		// Le groupe de formation n'est pas de `STRUCTURE_BETA` : les formations s'ouvrent à tous le temps
		// d'y écrire sa leçon, comme dans `testForeignStructure()`.
		LearningSetting::$active = TRUE;

		$this->asStructure(self::COMMUNITY_EDUCATION, function() use(&$lessonOther) {
			$lessonOther = $this->createLesson();
		});

		$foreign = $this->callApi('POST', 'block/image', body: ['lesson' => $lessonOther, 'content' => $this->getImage()]);

		$this->assertEquals(404, $foreign['status'], 'la leçon d\'une autre structure');
		$this->assertErrorCode('unknown_lesson', $foreign, 'la leçon d\'une autre structure');

		\api\ApiSetting::$devScopes = ['learning:read'];

		try {
			$read = $this->callApi('POST', 'block/image', body: ['lesson' => $lesson, 'content' => $this->getImage()]);
		} finally {
			\api\ApiSetting::$devScopes = NULL;
		}

		$this->assertEquals(403, $read['status'], 'le scope de lecture seul');

		$this->assertEquals($before, $count(), 'aucun refus ne dépose de média');

	}

	/**
	 * Comme `testAcceptUpdate()` : toute leçon que la clé atteint s'écrit, le refus de la route se prouve
	 * donc sur un bloc neuf rattaché à une leçon d'un groupe dont les formations ne sont pas ouvertes.
	 */
	public function testImageAcceptWrite(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eLesson = LessonLib::getById($this->createLesson());

		$eBlock = new \block\Block([
			'owner' => BlockOwnerLib::LESSON,
			'type' => NULL,
			'eOwner' => $eLesson,
		]);

		$validate = new \ReflectionMethod(Block_0_1betaApi::class, 'validateImage');

		$accepted = TRUE;

		try {
			$validate->invoke(NULL, $eBlock);
		} catch(\ApiException) {
			$accepted = FALSE;
		}

		$this->assertTrue($accepted, 'une leçon du réseau ouvert accepte une photo');

		$eLesson['course']['community'] = \structure\StructureLib::getById(self::COMMUNITY_EDUCATION);

		try {
			$validate->invoke(NULL, $eBlock);
			$this->assertFail('une leçon fermée aux formations accepte une photo');
		} catch(\ApiException $e) {
			$this->assertEquals(412, $e->getStatusCode(), 'une leçon fermée aux formations');
			$this->assertEquals('accept_update', $e->getCode(), 'une leçon fermée aux formations');
		}

	}

	/**
	 * Le contenu d'une leçon, qui s'écrit dans un bloc texte, refuse la figure perdue sous son propre nom,
	 * et garde celle qui est complète.
	 */
	public function testLessonFigure(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$lesson = $this->createLesson();
		$image = '<div data-type="image" data-w="100" data-h="80" data-url="https://media.exemple.org/photo.jpg" data-color="#ffffff"></div>';

		$getContent = fn(): ?string => \block\BlockLib::getByOwnerAndReference(BlockOwnerLib::LESSON, $lesson)->first()['content'];

		$refused = $this->callApi('PUT', 'lesson/{id}', get: ['id' => $lesson], body: ['properties' => ['content'], 'content' => '<p>Avant.</p><figure>'.$image.'</figure>']);

		$this->assertEquals(400, $refused['status'], 'figure sans data-interactive : '.json_encode($refused['body']));
		$this->assertErrorCode('Lesson::content.figure', $refused, 'figure sans data-interactive');
		$this->assertEquals('<main><p>Introduction de la leçon.</p></main>', $getContent(), 'le contenu reste celui d\'avant');

		$accepted = $this->callApi('PUT', 'lesson/{id}', get: ['id' => $lesson], body: ['properties' => ['content'], 'content' => '<p>Avant.</p><figure data-interactive="true">'.$image.'</figure>']);

		$this->assertEquals(200, $accepted['status'], 'figure complète : '.json_encode($accepted['body']));
		$this->assertEquals(1, substr_count($getContent(), '<image '), 'la photo est gardée');

	}

	/** Les rangs des blocs d'une leçon, par id. */
	private function getPositions(int $lesson): array {

		return \block\Block::model()
			->select('id', 'position')
			->whereOwner(BlockOwnerLib::LESSON)
			->whereReference($lesson)
			->getCollection()
			->getColumn('position', 'id');

	}

}
?>
