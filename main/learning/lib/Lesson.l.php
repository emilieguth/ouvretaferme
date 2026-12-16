<?php
namespace learning;

class LessonLib extends LessonCrud {

	use \Notifiable;

	/**
	 * Ce que le rendu des blocs d'une leçon lit (`LessonUi::getContent()`), préparé ici et non au rendu,
	 * qui ne requête pas : les noms des balises qui valent dans sa formation (`PlaceholderUi`), puis ce
	 * que la comptabilité prépare pour les siennes. `learning` ne nomme pas le package qui répond : il
	 * émet l'événement, et seule l'application comptable l'écoute. `$eEnrollment` est vide pour un
	 * visiteur et pour l'aperçu de l'auteur, qui lit donc les formes neutres de ce que lira un visiteur.
	 * `$cStructure` porte les structures dont le lecteur est membre (`EnrollmentLib::getStructures()`),
	 * que la page lit pour elle-même.
	 */
	public static function fillContent(Lesson $eLesson, Enrollment $eEnrollment, \Collection $cStructure): void {

		$eLesson['eEnrollment'] = $eEnrollment;
		$eLesson['cStructure'] = $cStructure;
		$eLesson['placeholdersAccepted'] = array_keys(PlaceholderLib::getByCourse($eLesson['course']));

		// `main` est ouvert : il prépare ses listes de colonnes hors de la garde, et décide lui-même de ce
		// qu'il doit à l'application comptable (`\main\CsvLib::getDataLists()`).
		\main\CsvLib::fillLesson($eLesson);

		if(\structure\StructureSetting::hasAccountingApp()) {
			self::notify('fillContent', $eLesson);
		}

	}

	/**
	 * Les blocs que la lecture de la leçon montre (`cBlock`, `BlockLib::getReadable()`), la largeur de
	 * leurs images (`BlockLib::fillMediaWidth()`), et ce que le
	 * lecteur en tire (`fillReader()`) : la page de la leçon et son aperçu dans l'éditeur lisent les
	 * mêmes.
	 */
	public static function fillReadable(Lesson $eLesson): void {

		$eLesson['cBlock'] = \block\BlockLib::getReadable(BlockOwnerLib::LESSON, $eLesson['id']);

		\block\BlockLib::fillMediaWidth($eLesson['cBlock']);

		self::fillReader($eLesson);

	}

	/**
	 * Les leçons d'un module lues à la suite sur la page de son article (`/articles/{category}/{fqn}`),
	 * comme un visiteur sans compte les lit (`fillReadable()`, `fillContent()` sans inscription). Chaque
	 * leçon reçoit l'ancre de l'ancienne section qu'elle reprend (`anchor`, `LearningSetting::$articles`),
	 * ou `lesson-<id>` quand la table ne la nomme pas pour ce module.
	 */
	public static function fillArticle(Chapter $eChapter, string $path): void {

		foreach($eChapter['cLesson'] as $eLesson) {

			self::fillReadable($eLesson);
			self::fillContent($eLesson, new Enrollment(), new \Collection());

			$eLesson['anchor'] = $eLesson->getArticleAnchor($path);

		}

	}

	/**
	 * Les modules de la formation des articles, préparée par `CourseLib::getTutorialById()`, qu'il est
	 * temps de relire : un article cite des règles qui changent sans que le code change, et la loi de
	 * finances les change au 1er janvier. Un module est à relire quand une de ses sources a été lue avant
	 * le dernier 1er janvier, quand la date de lecture d'une source ne se lit pas, ou quand il n'a pas de
	 * sources. Chaque module rendu porte ses sources (`sources`, `getArticleSources()`).
	 */
	public static function getArticlesToReview(Course $eCourse): \Collection {

		$eCourse->expects(['cChapter']);

		$since = \Clock::format('Y').'-01-01';

		$lessonIds = [];

		foreach($eCourse['cChapter'] as $eChapter) {
			$lessonIds = array_merge($lessonIds, $eChapter['cLesson']->getIds());
		}

		$readable = \block\BlockLib::getReadableReferences(BlockOwnerLib::LESSON, $lessonIds);

		$cChapterReview = new \Collection();

		foreach($eCourse['cChapter'] as $eChapter) {

			$sources = [];

			foreach($eChapter['cLesson'] as $eLesson) {
				$sources = array_merge($sources, self::getArticleSources($readable[$eLesson['id']]));
			}

			$readAt = array_column($sources, 'readAt');

			if(
				$sources === [] or
				in_array(NULL, $readAt, TRUE) or
				min($readAt) < $since
			) {
				$eChapter['sources'] = $sources;
				$cChapterReview[$eChapter['id']] = $eChapter;
			}

		}

		return $cChapterReview;

	}

	/**
	 * Les sources que citent les blocs lisibles d'une leçon : chaque entrée de liste d'une section de
	 * sources (`BlockTypeLib::SOURCES`), avec l'adresse de son premier lien et sa date de lecture, que
	 * la source écrit « lu le 17 novembre 2026 » après son lien. `readAt` est nul quand la date ne se lit
	 * pas, `url` quand la source n'a pas de lien.
	 *
	 * @return array<array{url: ?string, readAt: ?string}>
	 */
	public static function getArticleSources(\Collection $cBlock): array {

		$sources = [];

		foreach($cBlock as $eBlock) {

			if($eBlock['type'] === \block\BlockTypeLib::SECTION and $eBlock['variant'] === \block\BlockTypeLib::SOURCES) {

				foreach($eBlock['cBlock'] as $eBlockChild) {

					if($eBlockChild['content'] === NULL) {
						continue;
					}

					preg_match_all('/<li>(.*?)<\/li>/su', $eBlockChild['content'], $items);

					foreach($items[1] as $item) {
						$sources[] = [
							'url' => preg_match('/<a [^>]*url="([^"]+)"/u', $item, $url) ? html_entity_decode($url[1]) : NULL,
							'readAt' => self::getArticleSourceDate($item),
						];
					}

				}

			} else {
				$sources = array_merge($sources, self::getArticleSources($eBlock['cBlock']));
			}

		}

		return $sources;

	}

	private static function getArticleSourceDate(string $item): ?string {

		$months = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

		if(preg_match('/lu le (1er|[0-9]{1,2}) ('.implode('|', $months).') ([0-9]{4})/u', $item, $match) !== 1) {
			return NULL;
		}

		$day = ($match[1] === '1er') ? 1 : (int)$match[1];
		$month = array_search($match[2], $months, TRUE) + 1;

		if(checkdate($month, $day, (int)$match[3]) === FALSE) {
			return NULL;
		}

		return sprintf('%04d-%02d-%02d', $match[3], $month, $day);

	}

	/**
	 * La forme d'une leçon, que donne ce qu'elle contient et non ce que son auteur déclare : une vidéo,
	 * sinon des étapes numérotées, sinon un texte ou un quiz, sinon rien. Seule écriture de la règle,
	 * que lisent le programme, l'éditeur, l'attestation et l'API. Un quiz seul se lit comme un texte
	 * (arbitrage Q1, 19/10).
	 */
	public static function getFormat(Lesson $eLesson, \Collection $cBlockReadable): string {

		$eLesson->expects(['written']);

		if($cBlockReadable->contains(fn(\block\Block $eBlock) => $eBlock['type'] === \block\BlockTypeLib::VIDEO)) {
			return Lesson::VIDEO;
		} else if(self::countSteps($cBlockReadable) > 0) {
			return Lesson::STEPS;
		} else if($eLesson['written']) {
			return Lesson::TEXT;
		} else {
			return Lesson::EMPTY;
		}

	}

	/**
	 * Pose `steps` et `format` sur chaque leçon, sur leurs blocs lisibles chargés en une requête
	 * (`BlockLib::getReadableReferences()`), quel que soit le nombre de formations que la liste réunit.
	 */
	public static function fillFormat(\Collection $cLesson): void {

		$readable = \block\BlockLib::getReadableReferences(BlockOwnerLib::LESSON, $cLesson->getIds());

		foreach($cLesson as $eLesson) {
			$eLesson['steps'] = self::countSteps($readable[$eLesson['id']]);
			$eLesson['format'] = self::getFormat($eLesson, $readable[$eLesson['id']]);
		}

	}

	/**
	 * `fillFormat()` sur toutes les leçons des modules : la page d'une leçon, la fiche, l'éditeur, le
	 * sommaire des tutoriels et l'attestation lisent la même.
	 */
	public static function fillChapterFormat(\Collection $cChapter): void {

		$cLesson = new \Collection();

		foreach($cChapter as $eChapter) {
			foreach($eChapter['cLesson'] as $eLesson) {
				$cLesson[$eLesson['id']] = $eLesson;
			}
		}

		self::fillFormat($cLesson);

	}

	/**
	 * Recalcule `written` sur les blocs que la lecture garde, et ne l'écrit que s'il change. Appelée à
	 * chaque écriture de bloc (`BlockOwnerLib::touch()`) et de validation (`update()`), les deux seules
	 * causes qui le font changer.
	 */
	public static function synchronizeWritten(Lesson $e): void {

		$e->expects(['validation', 'written']);

		$written = $e->isWritten(\block\BlockLib::getReadable(BlockOwnerLib::LESSON, $e['id']));

		if($written !== $e['written']) {

			$e['written'] = $written;

			Lesson::model()
				->select('written')
				->update($e);

		}

	}

	/**
	 * Ce que la page d'une leçon tire de son programme : la paire du bas de page, qui mène aux voisines
	 * écrites de `$eLesson` sur toute la formation (`eLessonPreviousWritten`, `eLessonNextWritten`),
	 * vides aux deux bouts. La progression (`done`) compte toutes les leçons suivies, vides comprises :
	 * c'est le compte de `Course::isDone()`, qui décide de la fin de la formation.
	 */
	public static function fillWritten(Course $eCourse, \Collection $cChapter, \Collection $cProgress, Lesson $eLesson): void {

		$eCourse['done'] = $cProgress->count();

		$eLesson['eLessonPreviousWritten'] = new Lesson();
		$eLesson['eLessonNextWritten'] = new Lesson();

		$passed = FALSE;

		foreach($cChapter as $eChapter) {

			foreach($eChapter['cLesson'] as $eLessonChapter) {

				if($eLessonChapter['id'] === $eLesson['id']) {
					$passed = TRUE;
					continue;
				}

				if($eLessonChapter['written'] === FALSE) {
					continue;
				}

				if($passed === FALSE) {
					$eLesson['eLessonPreviousWritten'] = $eLessonChapter;
				} else if($eLesson['eLessonNextWritten']->empty()) {
					$eLesson['eLessonNextWritten'] = $eLessonChapter;
				}

			}

		}

	}

	/**
	 * La fin d'une formation en ligne, sur la page de chacune de ses leçons (`LessonUi::getEnd()`) :
	 * `withEnd` dit que la personne a suivi toutes les leçons, dans n'importe quel ordre, et `eReview`
	 * porte alors son avis, donné ou à écrire. La condition est celle qui délivre l'attestation
	 * (`Course::acceptAttestation()`), sur le compte de `fillWritten()`, à appeler avant.
	 *
	 * Une formation à dates n'a pas de fin ici : ses leçons préparent ou suivent des séances, et
	 * `acceptAttestation()` y dit oui avant que la personne soit venue. Un tutoriel, l'aide comprise,
	 * n'en a pas non plus. Par le lien d'un module, `lessons` ne compte que le module : sa dernière
	 * leçon suivie n'est pas la fin de la formation.
	 */
	public static function fillEnd(Course $eCourse, Enrollment $eEnrollment, Chapter $eChapterModule, \user\User $eUser): void {

		$eCourse['withEnd'] = (
			$eChapterModule->empty() and
			$eCourse->isDated() === FALSE and
			$eCourse->acceptTutorial() === FALSE and
			$eCourse->acceptAttestation($eEnrollment)
		);

		$eCourse['eReview'] = $eCourse['withEnd'] ? ReviewLib::getForUser($eCourse, $eUser) : new Review();

	}

	/**
	 * Ce que la page de la leçon tire de ses blocs (`LessonUi::getContent()`), sur ceux que la lecture
	 * garde (`cBlock`, `BlockLib::getReadable()`).
	 *
	 * `eBlockVideo` est la vidéo de la leçon, qui n'en porte qu'une (`\block\Block::url.video`).
	 * `steps` compte les étapes pas à pas (`countSteps()`), que la ligne sous son titre annonce. La
	 * capture d'une liste de critères cochés (`BlockTypeLib::CHECK`) ou d'une liste qui se lit dans le
	 * texte (`BlockTypeLib::INLINE`) n'ouvre pas de lecteur.
	 *
	 * `cBlockReader` porte chaque liste d'étapes pas à pas dont une étape a sa capture, où qu'elle soit :
	 * chacune se lit dans son propre lecteur, les étapes d'un côté, la capture de l'étape choisie de
	 * l'autre, et le reste de la leçon garde toute la largeur. Une liste d'un volet ou d'un onglet a le
	 * sien, qui s'ouvre et se ferme avec elle.
	 *
	 * `videoCard` met la vidéo d'une leçon à étapes dans une carte en tête de la leçon, hors du fil, et
	 * `cBlockRead` est alors le fil sans elle. Une vidéo sans étape reste dans le fil, où elle est tout le
	 * contenu. La carte mène à `eBlockStepsFirst`, la première liste qui se lit sans geste.
	 *
	 * Le sommaire (`BlockTypeLib::SUMMARY`) liste les Sections de premier niveau qui le suivent
	 * (`cBlockSection`), dans leur ordre. Un lien vise une section par `#section-<anchor>` : une section
	 * listée sans ancre en reçoit une le temps de la lecture, jamais écrite, qui commence par un tiret,
	 * forme qu'aucune ancre enregistrée ne peut prendre (`Block::anchor.format`). Les sections d'une leçon
	 * sans sommaire gardent leur rendu. `eBlockCapture` est l'étape qui porte la première capture de la
	 * leçon, fond de la vignette d'une vidéo à venir (`LessonUi::getReader()`), vide sans capture.
	 */
	public static function fillReader(Lesson $eLesson): void {

		$eLesson->expects(['cBlock']);

		$eLesson['eBlockVideo'] = $eLesson['cBlock']->find(fn(\block\Block $eBlock) => $eBlock['type'] === \block\BlockTypeLib::VIDEO, limit: 1, default: new \block\Block());
		$eLesson['steps'] = self::countSteps($eLesson['cBlock']);
		$eLesson['cBlockReader'] = self::getStepsWithCapture($eLesson['cBlock']);

		$eLesson['eBlockStepsFirst'] = new \block\Block();

		foreach($eLesson['cBlock'] as $eBlock) {

			$cBlockSteps = self::getStepsVisible($eBlock);

			if($eLesson['eBlockStepsFirst']->empty() and $cBlockSteps->notEmpty()) {
				$eLesson['eBlockStepsFirst'] = $cBlockSteps->first();
			}

		}

		$after = FALSE;

		foreach($eLesson['cBlock'] as $eBlock) {

			if($eBlock['type'] === BlockTypeLib::SUMMARY) {
				$eBlockSummary = $eBlock;
				$eBlockSummary['cBlockSection'] = new \Collection();
				$after = TRUE;
			} else if(
				$after and
				$eBlock['type'] === \block\BlockTypeLib::SECTION
			) {

				if($eBlock['anchor'] === NULL) {
					$eBlock['anchor'] = '-'.$eBlock['id'];
				}

				$eBlockSummary['cBlockSection'][$eBlock['id']] = $eBlock;

			}

		}

		$eLesson['eBlockCapture'] = new \block\Block();

		foreach($eLesson['cBlockReader'] as $eBlockSteps) {

			$eLesson['eBlockCapture'] = $eBlockSteps['cBlock']->find(fn(\block\Block $eBlockStep) => $eBlockStep['media'] !== NULL, limit: 1, default: new \block\Block());

			if($eLesson['eBlockCapture']->notEmpty()) {
				break;
			}

		}

		$eLesson['videoCard'] = (
			$eLesson['steps'] > 0 and
			$eLesson['eBlockVideo']->notEmpty()
		);

		$eLesson['cBlockRead'] = $eLesson['videoCard'] ?
			$eLesson['cBlock']->find(fn(\block\Block $eBlock) => $eBlock->is($eLesson['eBlockVideo']) === FALSE) :
			$eLesson['cBlock'];

	}

	/**
	 * Les étapes pas à pas des blocs lisibles d'une leçon, toutes listes confondues. Une liste de
	 * critères cochés (`BlockTypeLib::CHECK`) n'est pas une suite d'étapes, ni une liste numérotée
	 * qui se lit dans le texte (`BlockTypeLib::INLINE`). Une sous-étape fait partie de son étape.
	 */
	private static function countSteps(\Collection $cBlockReadable): int {

		$steps = 0;

		foreach($cBlockReadable as $eBlock) {

			foreach(self::getStepsVisible($eBlock) as $eBlockSteps) {
				$steps += $eBlockSteps['cBlock']->find(fn(\block\Block $eBlockStep) => $eBlockStep['type'] === \block\BlockTypeLib::ITEM)->count();
			}

		}

		return $steps;

	}

	/**
	 * Les listes d'étapes pas à pas qu'un bloc de premier niveau montre sans geste : lui-même, ou celles
	 * du corps d'une Section, d'une Sous-section ou d'un Encadré, toujours ouverts. Celles d'un volet ou d'un onglet attendent
	 * qu'on les ouvre : « N étapes » ne les compte pas, et la carte vidéo ne mène pas à elles.
	 */
	private static function getStepsVisible(\block\Block $eBlock): \Collection {

		if(self::isSteps($eBlock)) {
			return new \Collection([$eBlock['id'] => $eBlock]);
		}

		if(in_array($eBlock['type'], [\block\BlockTypeLib::SECTION, \block\BlockTypeLib::SUBSECTION, \block\BlockTypeLib::CALLOUT], TRUE) === FALSE) {
			return new \Collection();
		}

		$cBlockSteps = new \Collection();

		foreach($eBlock['cBlock'] as $eBlockChild) {
			$cBlockSteps->appendCollection(self::getStepsVisible($eBlockChild));
		}

		return $cBlockSteps;

	}

	/**
	 * Les listes d'étapes pas à pas dont une étape a sa capture, à toute profondeur : le corps d'une
	 * Section, d'un Encadré, d'un volet ou d'un onglet compris.
	 */
	private static function getStepsWithCapture(\Collection $cBlock): \Collection {

		$cBlockSteps = new \Collection();

		foreach($cBlock as $id => $eBlock) {

			if(
				self::isSteps($eBlock) and
				$eBlock['cBlock']->contains(fn(\block\Block $eBlockChild) => $eBlockChild['media'] !== NULL)
			) {
				$cBlockSteps[$id] = $eBlock;
			} else {
				$cBlockSteps->appendCollection(self::getStepsWithCapture($eBlock['cBlock']));
			}

		}

		return $cBlockSteps;

	}

	private static function isSteps(\block\Block $eBlock): bool {

		return (
			$eBlock['type'] === \block\BlockTypeLib::STEPS and
			$eBlock['variant'] === \block\BlockTypeLib::NUMBERS
		);

	}

	public static function getPropertiesCreate(?string $origin = NULL): array {

		// L'écran pose le module depuis l'éditeur et écrit le contenu à l'étape suivante ; en API, le
		// corps de la requête porte l'un et l'autre.
		if($origin === 'api') {
			return ['chapter', 'name', 'objective', 'mandatory', 'minutes', 'content', 'validation', 'quizThreshold'];
		}

		return ['name', 'minutes'];

	}

	/**
	 * `chapter` en tête, comme dans la liste de création d'API : `build()` construit dans l'ordre
	 * de la liste (`framework/core/Data.php`), et c'est `chapter.owned` qui pose la formation que
	 * `Lesson::validation.questioned` juge ensuite. `validation`
	 * passe avant `quizThreshold`, que `Lesson::quizThreshold.required` juge sur elle.
	 *
	 * `objective` et `mandatory` s'écrivent aussi par l'API, `mandatory` sans écran qui le règle.
	 * Arrivés après les premiers clients, ils restent facultatifs dans un corps complet,
	 * où leur absence garde la valeur de l'élément (`Lesson_0_1betaApi::convertProperties()`).
	 *
	 * `feature` suit `chapter`, dont l'étape pose la formation que `Lesson::feature.tutorial` juge. Il
	 * s'écrit par l'API en modification seulement : un PUT complet le porte, `null` compris, et un PUT
	 * qui ne nomme que lui (`properties: ["feature"]`) le pose seul.
	 */
	public static function getPropertiesUpdate(?string $origin = NULL): array {

		if($origin === 'api') {
			return ['chapter', 'feature', 'name', 'objective', 'mandatory', 'minutes', 'content', 'validation', 'quizThreshold'];
		}

		return ['chapter', 'feature', 'name', 'objective', 'minutes', 'validation', 'quizThreshold'];

	}

	/**
	 * Les leçons entières d'une formation, par rang : recréées dans cet ordre,
	 * chacune reprend dans son module le rang que `create()` compte.
	 */
	public static function getByCourse(Course $eCourse): \Collection {

		return Lesson::model()
			->select(Lesson::getSelectionWithoutCourse())
			->whereCourse($eCourse)
			->sort(['position' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection()
			->setColumn('course', $eCourse);

	}

	/**
	 * Parmi les leçons demandées, celles qui appartiennent à l'aide du réseau des tutoriels
	 * (`CourseLib::applyHelp()`), en une seule requête : une ancienne adresse de la documentation ne mène
	 * qu'à une leçon que `/aide` montre.
	 */
	public static function getHelpIds(\structure\Structure $eStructureTutorial, array $ids): array {

		if(
			$eStructureTutorial->empty() or
			$ids === []
		) {
			return [];
		}

		return Lesson::model()
			->select('id')
			->whereId('IN', $ids)
			->whereCourse('IN', CourseLib::applyHelp(Course::model()->select('id'), $eStructureTutorial)->getSql())
			->getColumn('id');

	}

	/**
	 * Ce que l'e-mail de l'ouverture du quiz annonce, à l'envoi comme à l'aperçu : le nombre de
	 * questions et de bonnes réponses pour valider.
	 */
	public static function fillQuizCounts(Lesson $e): void {

		$e->expects(['quizThreshold']);

		$e['questions'] = QuestionLib::countByLesson($e);
		$e['needed'] = ResponseLib::getNeeded($e['questions'], $e['quizThreshold']);

	}

	/**
	 * La leçon quiz qui clôt le programme, dans l'ordre des modules puis des leçons : c'est elle
	 * qu'une date ouvre (`DateLib::openQuiz()`), et dont l'e-mail et la liste des inscrits disent le
	 * résultat. Vide pour une formation sans quiz. Le rang d'une leçon ne vaut que dans son module,
	 * d'où le tri sur les deux, fait ici sur les seules leçons quiz.
	 */
	public static function getLastQuiz(Course $eCourse): Lesson {

		$cLesson = Lesson::model()
			->select(Lesson::getSelectionWithoutCourse())
			->whereCourse($eCourse)
			->whereValidation(Lesson::QUIZ)
			->getCollection()
			->setColumn('course', $eCourse);

		$eLessonLast = new Lesson();

		foreach($cLesson as $eLesson) {

			if(
				$eLessonLast->empty() or
				[$eLesson['chapter']['position'], $eLesson['position']] > [$eLessonLast['chapter']['position'], $eLessonLast['position']]
			) {
				$eLessonLast = $eLesson;
			}

		}

		return $eLessonLast;

	}

	/**
	 * La formation d'une leçon est celle de son module : le formulaire ne la pose pas.
	 *
	 * Un contenu posé sur l'élément (seule l'API en construit un) devient le bloc texte de la leçon
	 * neuve : la leçon n'a pas de colonne pour le porter.
	 *
	 * Une leçon naît sans bloc : `written` ne tient qu'à sa validation, et le bloc du contenu le
	 * recalcule à son écriture (`BlockOwnerLib::touch()`).
	 */
	public static function create(Lesson $e): void {

		$e->expects(['chapter', 'course']);
		$e->add([
			'content' => NULL,
			'validation' => Lesson::model()->getDefaultValue('validation'),
		]);

		$content = self::extractContent($e);

		$e['written'] = $e->isWritten(new \Collection());

		Lesson::model()->beginTransaction();

			$e['position'] = Lesson::model()
				->whereChapter($e['chapter'])
				->count();

			parent::create($e);

			if($content !== NULL) {

				\block\BlockLib::create(new \block\Block([
					'owner' => BlockOwnerLib::LESSON,
					'reference' => $e['id'],
					'type' => \block\BlockTypeLib::TEXT,
					'content' => $content,
				]));

			}

			CourseLib::touch($e['course']);

		Lesson::model()->commit();

	}

	/**
	 * Changée de module, une leçon se range en dernier dans celui qui la reçoit, et les leçons qui
	 * la suivaient dans celui qu'elle quitte remontent d'un rang : les deux listes restent sans trou.
	 *
	 * Un contenu écrit (par l'API) va dans le bloc texte de la leçon, jamais dans la colonne : il le
	 * crée s'il n'y en a pas, le remplace s'il y en a un, et le retire s'il est vidé. Une leçon
	 * composée a été refusée avant, par `Lesson::content.blocks`. Les blocs sont relus ici plutôt que
	 * pris sur l'élément : la décision doit porter sur ce que la base contient au moment d'écrire.
	 *
	 * Un quiz suffit à écrire une leçon (`Lesson::isWritten()`) : `written` se recalcule quand la
	 * validation s'écrit, après le contenu, dont les blocs l'ont déjà recalculé.
	 */
	public static function update(Lesson $e, array $properties): void {

		$e->expects(['course']);

		$writeContent = in_array('content', $properties);

		if($writeContent) {
			$properties = array_values(array_diff($properties, ['content']));
			$content = self::extractContent($e);
		}

		$eLessonLeft = new Lesson();

		if(in_array('chapter', $properties)) {

			$eLessonBefore = Lesson::model()
				->select(['chapter', 'position'])
				->whereId($e)
				->get();

			if($eLessonBefore['chapter']['id'] !== $e['chapter']['id']) {

				$eLessonLeft = $eLessonBefore;

				$e['position'] = Lesson::model()
					->whereChapter($e['chapter'])
					->count();

				$properties[] = 'position';

			}

		}

		$e['updatedAt'] = new \Sql('NOW()');
		$properties[] = 'updatedAt';

		Lesson::model()->beginTransaction();

			parent::update($e, $properties);

			if($eLessonLeft->notEmpty()) {
				self::closeUp($eLessonLeft['chapter'], $eLessonLeft['position']);
			}

			if($writeContent) {
				self::writeContent($e, $content);
			}

			if(in_array('validation', $properties)) {
				self::synchronizeWritten($e);
			}

			CourseLib::touch($e['course']);

		Lesson::model()->commit();

	}

	/**
	 * Retire `content` de l'élément et le rend : la leçon n'a pas de colonne pour le porter, et
	 * l'écriture de la ligne le refuserait.
	 */
	private static function extractContent(Lesson $e): ?string {

		$content = $e['content'];
		unset($e['content']);

		return $content;

	}

	/**
	 * Écrit par `BlockLib` sans passer par `Block::build()` : le type est posé ici, et le contenu sort
	 * déjà du même cast que celui d'un bloc texte (`Lesson::content`). Le `touch()` de chaque écriture
	 * de bloc date la leçon, que la leçon date déjà : c'est une écriture de plus dans la même
	 * transaction, sans effet visible.
	 */
	private static function writeContent(Lesson $e, ?string $content): void {

		$cBlock = \block\BlockLib::getByOwnerAndReference(BlockOwnerLib::LESSON, $e['id']);

		if($cBlock->empty()) {

			if($content !== NULL) {

				\block\BlockLib::create(new \block\Block([
					'owner' => BlockOwnerLib::LESSON,
					'reference' => $e['id'],
					'type' => \block\BlockTypeLib::TEXT,
					'content' => $content,
				]));

			}

		} else {

			$eBlock = $cBlock->first();

			if($content === NULL) {
				\block\BlockLib::delete($eBlock);
			} else {
				$eBlock['content'] = $content;
				\block\BlockLib::update($eBlock, ['content']);
			}

		}

	}

	public static function updatePositions(Chapter $eChapter, array $ids): void {

		$cLesson = Lesson::model()
			->select('id')
			->whereChapter($eChapter)
			->getCollection();

		$positions = array_flip(array_values($ids));

		if(
			count($ids) !== $cLesson->count() or
			count($positions) !== count($ids) or
			array_diff($ids, $cLesson->getIds()) !== []
		) {
			Lesson::fail('positionsIncomplete');
			return;
		}

		Lesson::model()->beginTransaction();

			foreach($cLesson as $eLesson) {

				$eLesson['position'] = $positions[$eLesson['id']];

				Lesson::model()
					->select('position')
					->update($eLesson);

			}

		Lesson::model()->commit();

	}

	/**
	 * Le refus d'une formation publiée qu'on viderait de sa dernière leçon, en ligne toujours, en
	 * présentiel si un inscrit l'a suivie en entier, est celui de `Lesson::acceptDelete()`, que la
	 * route ne valide pas :
	 * `ModulePage::doDelete()` valide avant d'ouvrir son `FailWatch`, et le refus sortirait muet.
	 * La règle se rejuge donc ici, dans la transaction, et sort par `commit()` puis le `fail` : ne
	 * rien faire laisserait le compteur de transactions à 1 et le COMMIT suivant ne partirait jamais.
	 *
	 * Le cadriciel n'a pas de `SELECT … FOR UPDATE` : c'est `CourseLib::touch()`, première écriture
	 * de la transaction, qui verrouille la ligne de la formation jusqu'au `commit()`, comme dans
	 * `QuestionLib::delete()`. Deux suppressions des deux dernières leçons s'attendent alors, et la
	 * seconde recompte après la première : sans ce verrou, chacune verrait encore l'autre leçon et
	 * la formation se viderait. Le statut et le type se relisent sous ce verrou, pas depuis l'élément
	 * chargé avant, et un refus garde la date que ce `touch()` a avancée.
	 *
	 * `deleteWithCourse()` est le chemin par où `CourseLib::delete()` emporte le programme : ni ce
	 * refus ni le resserrement des rangs n'y sont, il n'y a plus rien à garder quand tout part.
	 */
	public static function delete(Lesson $e): void {

		$e->expects(['course', 'chapter', 'position']);

		Lesson::model()->beginTransaction();

			CourseLib::touch($e['course']);

			$eCourse = Course::model()
				->select(['id', 'status', 'type'])
				->whereId($e['course'])
				->get();

			if(
				$eCourse['status'] === Course::PUBLISHED and
				Lesson::model()->whereCourse($eCourse)->whereId('!=', $e)->exists() === FALSE
			) {

				if($eCourse['type'] === Course::ONLINE) {
					Lesson::model()->commit();
					Lesson::fail('deleteLastPublished');
					return;
				}

				if(ProgressLib::countCompleted($eCourse) > 0) {
					Lesson::model()->commit();
					Lesson::fail('deleteCompleted');
					return;
				}

			}

			self::deleteWithCourse($e);

			self::closeUp($e['chapter'], $e['position']);

		Lesson::model()->commit();

	}

	/**
	 * Les leçons d'un module rangées après la place qui vient de se libérer remontent d'un rang,
	 * pour que la liste reste sans trou, comme celle des modules (`ChapterLib`). L'écriture de
	 * masse garde un tableau de valeurs : un élément porteur d'un id la bornerait à une ligne. Sans
	 * transaction propre : ses deux appelants en tiennent une.
	 */
	private static function closeUp(Chapter $eChapter, int $position): void {

		Lesson::model()
			->whereChapter($eChapter)
			->wherePosition('>', $position)
			->update([
				'position' => new \Sql('position - 1')
			]);

	}

	/**
	 * La leçon, sa progression, ses fichiers, son quiz et ses blocs, sans dater la formation : c'est
	 * sa suppression qui l'emporte, et la dater ligne à ligne écrirait sur une formation qui
	 * disparaît. Elle n'ouvre pas de transaction : ses deux appelants, `delete()` et `ChapterLib::deleteWithCourse()` sous
	 * `CourseLib::delete()`, en tiennent une.
	 */
	public static function deleteWithCourse(Lesson $e): void {

		ProgressLib::deleteByLesson($e);
		ReadingLib::deleteByLesson($e);
		AttachmentLib::deleteByLesson($e);
		QuestionLib::deleteByLesson($e);
		\block\BlockLib::deleteByOwnerAndReference(BlockOwnerLib::LESSON, $e['id']);

		parent::delete($e);

	}

	/**
	 * Ce que la recherche de `/tutoriels` trouve dans le sommaire (`CourseLib::getTutorial()`), posé
	 * sur ses éléments : `found` sur un module qui mène à une leçon et sur une leçon liée dont le nom
	 * porte le texte tapé, tous quand rien n'est tapé, et `excerpt` sur une leçon liée trouvée par son
	 * texte et non par son nom. Le texte n'est cherché qu'à partir de quelques caractères, et rend au
	 * plus `TUTORIAL_SEARCH_TEXT_MAX` leçons, dans l'ordre du sommaire. Rend `TRUE` si des leçons
	 * trouvées par leur texte ont été laissées de côté.
	 */
	public static function fillTutorialSearch(\Collection $cCourse, string $query): bool {

		$needle = \block\BlockLib::fold(trim(preg_replace('/\s+/u', ' ', $query)));

		$found = fn(string $name): bool => ($needle === '' or str_contains(\block\BlockLib::fold($name), $needle));

		$cLessonOther = new \Collection();

		foreach($cCourse as $eCourse) {

			foreach($eCourse['cChapter'] as $eChapter) {

				$eChapter['found'] = ($eChapter['eLessonFirst']->notEmpty() and $found($eChapter['name']));

				foreach($eChapter['cLesson'] as $eLesson) {

					$eLesson['excerpt'] = NULL;

					if($eLesson->isLinked($eCourse) === FALSE) {
						$eLesson['found'] = FALSE;
					} else {

						$eLesson['found'] = $found($eLesson['name']);

						if($eLesson['found'] === FALSE) {
							$cLessonOther[$eLesson['id']] = $eLesson;
						}

					}

				}

			}

		}

		if(mb_strlen($needle) < LearningSetting::TUTORIAL_SEARCH_TEXT_FROM) {
			return FALSE;
		}

		$excerpts = \block\BlockLib::search(BlockOwnerLib::LESSON, $cLessonOther->getIds(), $query);

		foreach(array_slice($excerpts, 0, LearningSetting::TUTORIAL_SEARCH_TEXT_MAX, TRUE) as $lesson => $excerpt) {
			$cLessonOther[$lesson]['excerpt'] = $excerpt;
		}

		return (count($excerpts) > LearningSetting::TUTORIAL_SEARCH_TEXT_MAX);

	}

	/**
	 * Le nombre de leçons qu'on peut ouvrir dans des formations (`Lesson::isLinked()`), celles que leur sommaire mène :
	 * les pages de l'aide, comme `getRelated()` les propose.
	 */
	public static function countLinked(\Collection $cCourse): int {

		$count = 0;

		foreach($cCourse as $eCourse) {
			foreach($eCourse['cChapter'] as $eChapter) {
				foreach($eChapter['cLesson'] as $eLesson) {
					if($eLesson->isLinked($eCourse)) {
						$count++;
					}
				}
			}
		}

		return $count;

	}

	/**
	 * Les pages qui répondent le mieux à des textes, les titres des sujets d'un salon de la communauté ou le titre d'un
	 * sujet en cours d'écriture : les leçons de l'aide (`$cCourseHelp`), chacune une page, et les articles
	 * (`$cCourseArticles`), un module entier par article, comme `/articles/{category}/{fqn}` les lit.
	 *
	 * Les textes se coupent en mots (`getRelatedTerms()`), chacun pesant d'autant plus que peu de pages le portent dans
	 * leur texte. Une page prend trois fois ce poids par mot que porte son titre, une fois par mot que porte son texte,
	 * et garde l'extrait du mot le plus rare de son texte, découpé pour le surlignage (`BlockLib::getMarks()`). Elle ne
	 * sort que par son titre ou par deux mots de son texte, puis les pages se rangent par points, à égalité dans
	 * l'ordre des formations.
	 *
	 * @return list<array{kind: string, eCourse: Course, eChapter: Chapter, eLesson: Lesson, segments: list<array{text: string, mark: bool}>}>
	 * `kind` vaut `help` ou `article`, `eLesson` est vide pour un article.
	 */
	public static function getRelated(\Collection $cCourseHelp, \Collection $cCourseArticles, array $texts, int $limit): array {
		return self::getRelatedByKey($cCourseHelp, $cCourseArticles, [$texts], $limit)[0];
	}

	/**
	 * Les pages de `getRelated()` pour plusieurs groupes de textes à la fois, rendues sous la clé de chaque groupe : la
	 * colonne d'un salon cherche pour tous ses sujets ensemble, puis pour chacun. Les formations se parcourent une fois,
	 * et un mot que portent plusieurs groupes ne se cherche qu'une fois dans les leçons.
	 *
	 * @param array<int|string, list<string>> $textsByKey
	 * @return array<int|string, list<array>> une liste vide pour un groupe dont aucune page ne répond
	 */
	public static function getRelatedByKey(\Collection $cCourseHelp, \Collection $cCourseArticles, array $textsByKey, int $limit): array {

		$termsByKey = array_map(fn(array $texts) => self::getRelatedTerms($texts), $textsByKey);
		$related = array_fill_keys(array_keys($textsByKey), []);

		if(array_merge(...array_values($termsByKey)) === []) {
			return $related;
		}

		[$pages, $pageByLesson] = self::getRelatedPages($cCourseHelp, $cCourseArticles);

		$searches = [];

		foreach($termsByKey as $key => $terms) {

			if($terms === []) {
				continue;
			}

			foreach($terms as $term) {
				$searches[$term] ??= self::searchRelated($pageByLesson, $term);
			}

			$related[$key] = self::scoreRelated($pages, $terms, $searches, $limit);

		}

		return $related;

	}

	/**
	 * Les pages entre lesquelles `getRelated()` choisit, et la page de chaque leçon : une leçon de l'aide reliée à sa
	 * formation est une page, un article est la page de toutes ses leçons.
	 *
	 * @return array{0: list<array{kind: string, eCourse: Course, eChapter: Chapter, eLesson: Lesson, name: string}>, 1: array<int, int>}
	 */
	private static function getRelatedPages(\Collection $cCourseHelp, \Collection $cCourseArticles): array {

		$pages = [];
		$pageByLesson = [];

		foreach([['help', $cCourseHelp], ['article', $cCourseArticles]] as [$kind, $cCourse]) {

			foreach($cCourse as $eCourse) {

				foreach($eCourse['cChapter'] as $eChapter) {

					if($kind === 'article') {

						if($eChapter['eLessonFirst']->empty()) {
							continue;
						}

						$key = count($pages);
						$pages[$key] = ['kind' => $kind, 'eCourse' => $eCourse, 'eChapter' => $eChapter, 'eLesson' => new Lesson(), 'name' => $eChapter['name']];

						foreach($eChapter['cLesson'] as $eLesson) {
							$pageByLesson[$eLesson['id']] = $key;
						}

					} else {

						foreach($eChapter['cLesson'] as $eLesson) {

							if($eLesson->isLinked($eCourse) === FALSE) {
								continue;
							}

							$key = count($pages);
							$pages[$key] = ['kind' => $kind, 'eCourse' => $eCourse, 'eChapter' => $eChapter, 'eLesson' => $eLesson, 'name' => $eLesson['name']];
							$pageByLesson[$eLesson['id']] = $key;

						}

					}

				}

			}

		}

		return [$pages, $pageByLesson];

	}

	/**
	 * Les pages dont le texte porte un mot entier, « tenir » et non « obtenir », avec l'extrait où il paraît
	 * (`BlockLib::find()`). La recherche dans le texte des leçons se garde en cache (`LearningSetting::RELATED_CACHE`),
	 * sous le mot et les leçons parcourues : la colonne d'un salon la refait à chaque chargement, et « Nouveau sujet » à
	 * chaque pause de la frappe.
	 *
	 * @return array<int, string>
	 */
	private static function searchRelated(array $pageByLesson, string $term): array {

		$lessons = array_keys($pageByLesson);

		$excerpts = \Cache::redis()->query(
			'learning-related-word-'.md5($term.'|'.implode(',', $lessons)),
			fn() => \block\BlockLib::search(BlockOwnerLib::LESSON, $lessons, $term, word: TRUE),
			LearningSetting::RELATED_CACHE
		);

		$pagesInText = [];

		foreach($excerpts as $lesson => $excerpt) {
			// Un article dont deux leçons portent le mot garde l'extrait de la première
			$pagesInText[$pageByLesson[$lesson]] ??= $excerpt;
		}

		return $pagesInText;

	}

	/**
	 * Les `$limit` pages qui répondent le mieux à des mots, d'après les recherches de `searchRelated()`.
	 */
	private static function scoreRelated(array $pages, array $terms, array $searches, int $limit): array {

		$scores = array_fill_keys(array_keys($pages), 0.0);
		$titled = [];
		$termsFound = array_fill_keys(array_keys($pages), 0);
		$excerpts = [];

		foreach($terms as $term) {

			$pagesInText = $searches[$term];

			// Un mot pèse d'autant plus que peu de pages le portent : « TVA » compte encore, moins que « carburant »
			$weight = log(1 + count($pages) / max(1, count($pagesInText)));

			foreach($pages as $key => $page) {
				if(\block\BlockLib::find(\block\BlockLib::fold($page['name']), $term, word: TRUE) !== NULL) {
					$scores[$key] += 3 * $weight;
					$titled[$key] = TRUE;
				}
			}

			foreach($pagesInText as $key => $excerpt) {

				$scores[$key] += $weight;
				$termsFound[$key]++;

				// L'extrait vient du mot le plus rare, qui dit le mieux pourquoi la page répond
				if(isset($excerpts[$key]) === FALSE or count($pagesInText) < $excerpts[$key]['pages']) {
					$excerpts[$key] = ['pages' => count($pagesInText), 'segments' => \block\BlockLib::getMarks($excerpt, $term, word: TRUE)];
				}

			}

		}

		// Une page répond par son titre, ou par deux mots de son texte : un seul mot vu au détour d'une page ne suffit
		// pas, sauf quand les textes n'en donnent qu'un
		$textFrom = min(2, count($terms));

		$keys = array_keys(array_filter(
			$scores,
			fn(float $score, int $key) => isset($titled[$key]) or $termsFound[$key] >= $textFrom,
			ARRAY_FILTER_USE_BOTH
		));

		// Le tri est stable : à points égaux, l'ordre des formations
		usort($keys, fn(int $a, int $b) => $scores[$b] <=> $scores[$a]);

		$related = [];

		foreach(array_slice($keys, 0, $limit) as $key) {

			$related[] = [
				'kind' => $pages[$key]['kind'],
				'eCourse' => $pages[$key]['eCourse'],
				'eChapter' => $pages[$key]['eChapter'],
				'eLesson' => $pages[$key]['eLesson'],
				'segments' => isset($excerpts[$key]) ? $excerpts[$key]['segments'] : [],
			];

		}

		return $related;

	}

	/**
	 * Les mots qui disent le sujet de textes, ramenés à `BlockLib::fold()` : de `RELATED_TERM_FROM` lettres au moins,
	 * hors de `RELATED_STOPWORDS`, sans le `s` ni le `x` d'un pluriel (`RELATED_PLURAL_FROM`), que la recherche retrouve
	 * dans le singulier comme dans le pluriel, puis les `RELATED_TERMS_MAX` plus fréquents, à égalité dans l'ordre où ils
	 * viennent.
	 *
	 * @return list<string>
	 */
	public static function getRelatedTerms(array $texts): array {

		$counts = [];

		foreach($texts as $text) {

			foreach(preg_split('/[^a-z0-9-]+/', \block\BlockLib::fold($text), flags: PREG_SPLIT_NO_EMPTY) as $word) {

				// Une question inversée se juge sur son verbe : « dois-je » est « dois », un mot qui ne dit pas le sujet.
				$word = preg_replace('/-(t-)?(je|tu|il|elle|on|nous|vous|ils|elles)$/', '', trim($word, '-'));

				if(
					mb_strlen($word) < LearningSetting::RELATED_TERM_FROM or
					in_array($word, LearningSetting::RELATED_STOPWORDS, TRUE) or
					ctype_digit($word)
				) {
					continue;
				}

				if(mb_strlen($word) >= LearningSetting::RELATED_PLURAL_FROM and in_array(substr($word, -1), ['s', 'x'], TRUE)) {
					$word = substr($word, 0, -1);
				}

				$counts[$word] = ($counts[$word] ?? 0) + 1;

			}

		}

		// Le tri est stable : à égalité, l'ordre d'arrivée
		$words = array_keys($counts);
		usort($words, fn(string $a, string $b) => $counts[$b] <=> $counts[$a]);

		return array_slice($words, 0, LearningSetting::RELATED_TERMS_MAX);

	}

	/**
	 * Ce qu'est, pour le lecteur, la fonctionnalité que porte chaque leçon (`featureStatus`, une valeur de
	 * `\structure\FeatureLib::getStatus()`, `NULL` sans clé). La bêta se juge sur toutes les structures du
	 * compte connecté, et chaque clé une seule fois. Un visiteur sans compte n'a aucune structure : il ne
	 * lit jamais une bêta, et rien n'est lu en base pour lui.
	 */
	public static function fillFeature(\Collection $cLesson): void {

		$cStructure = new \Collection();

		if(\user\ConnectionLib::getOnline()->notEmpty()) {

			$ccStructure = \structure\StructureLib::getOnline();

			\structure\FeatureLib::memorizeFromStructures($ccStructure);

			foreach($ccStructure as $cStructureType) {
				foreach($cStructureType as $eStructure) {
					$cStructure[$eStructure['id']] = $eStructure;
				}
			}

		}

		$statuses = [];

		foreach($cLesson as $eLesson) {

			if($eLesson['feature'] === NULL) {
				$eLesson['featureStatus'] = NULL;
			} else {
				$eLesson['featureStatus'] = $statuses[$eLesson['feature']] ??= \structure\FeatureLib::getStatus($eLesson['feature'], $cStructure);
			}

		}

	}

}
?>
