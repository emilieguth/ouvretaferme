<?php
namespace learning;

require_once __DIR__.'/LearningNetworkFixture.t.php';

/**
 * Le décor des tests du rappel et du quiz d'une date (lot L10d, `DateQuiz.t.php` et
 * `DateEnrollmentRemind.t.php`) : une formation publiée du réseau, ouverte à ses fermes, avec une
 * leçon à lire et une leçon quiz de deux questions ; des dates posées à un jour donné ; des
 * personnes de la ferme rattachée, confirmées par le chemin du réseau ; des lignes sans compte de
 * la page publique.
 *
 * Tout s'écrit dans la transaction du test, par les Lib, avec des comptes fictifs en `example.org`.
 * Les e-mails ne partent pas : en dev, `SendLib` n'écrit rien pour une adresse hors de
 * `MailSetting::$devSendOnly`. Ils se comptent par ce que rendent `DateLib::openQuiz()` et
 * `DateEnrollmentLib::remind()`, et se lisent par `DateEnrollmentLib::getMails()`.
 */
abstract class LearningDateFixtureTest extends LearningNetworkFixtureTest {

	private int $people = 0;

	/**
	 * L'horloge est figée à midi du jour réel pour toute la méthode : une date « du jour » finit à 23:00
	 * (`moveDate()`), et lancée entre 23:00 et minuit elle serait déjà passée. Le lanceur rend l'heure
	 * réelle après chaque méthode, et un test qui fige sa propre heure la pose après celle-ci.
	 *
	 * La limite de la page publique par poste vit dans Redis, hors de la transaction du test : chaque
	 * ligne sans compte du décor la compte, et le fichier lancé deux fois la dépasserait.
	 */
	public function setUp(): void {

		$this->setClock(\Clock::date().' 12:00:00');

		parent::setUp();

		\user\ThrottleLib::clear('learning-enrollment-ip', getIp());

	}

	public function tearDown(): void {

		\user\ThrottleLib::clear('learning-enrollment-ip', getIp());

		parent::tearDown();

	}

	protected function createUser(string $email): \user\User {

		$eUser = new \user\User([
			'firstName' => 'zzTest',
			'lastName' => 'Stagiaire',
			'email' => $email,
			'visibility' => \user\User::PRIVATE,
			'roleCustomer' => FALSE,
			'roleProducer' => TRUE,
			'roleConsultant' => FALSE,
			'roleTeacher' => FALSE
		]);

		$fw = new \FailWatch();

		\user\UserLib::create($eUser);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('création du compte refusée : '.json_encode($fw->get())));

		return $this->getUser($eUser['id']);

	}

	/**
	 * Une personne de la ferme rattachée. L'ouverture aux membres ne lui donne pas la lecture : seule
	 * une date confirmée la lui ouvre.
	 */
	protected function createPerson(): \user\User {

		$this->people++;

		$eUser = $this->createUser('zztest.stagiaire-quiz-'.$this->people.'@example.org');

		$this->join($eUser, $this->eStructureFarm);

		return $eUser;

	}

	/**
	 * La formation du décor : publiée, sur place, ouverte aux membres du réseau, une leçon à lire
	 * puis, avec `$quiz`, une leçon quiz de deux questions au seuil de 50 %. `$first` à faux pour une
	 * seconde formation dans le même test.
	 *
	 * @return array{0: Course, 1: Lesson}
	 */
	protected function seedCourse(bool $quiz = TRUE, bool $first = TRUE): array {

		// Le rattachement de la ferme ne se pose qu'une fois par test : une seconde formation se crée seule.
		$eCourse = $first
			? $this->seed(Course::ONSITE)
			: $this->createCourse($this->eStructureNetwork, Course::PUBLISHED, Course::PRIVATE, type: Course::ONSITE);

		$this->assertEquals([], $this->shareNetwork($eCourse), 'formation ouverte aux membres du réseau');

		$eChapter = $this->createChapter($eCourse, 'zzTest module');
		$this->createLessonWritten($eChapter, 'zzTest leçon', 10);

		if($quiz === FALSE) {
			return [$this->getCourse($eCourse['id']), new Lesson()];
		}

		$eLesson = $this->getLesson($this->createLesson($eChapter, 'zzTest quiz', 5)['id']);

		// Posé sans `build()`, donc sans l'étape `validation.questioned` : le décor pose le quiz avant
		// d'y écrire ses questions, ce que le produit fait dans l'autre ordre.
		$eLesson['validation'] = Lesson::QUIZ;
		$eLesson['quizThreshold'] = 50;
		LessonLib::update($eLesson, ['validation', 'quizThreshold']);

		$eLesson = $this->getLesson($eLesson['id']);

		$this->createQuestion($eLesson);
		$this->createQuestion($eLesson);

		return [$this->getCourse($eCourse['id']), $this->getLesson($eLesson['id'])];

	}

	/**
	 * Une question à une réponse, « Choix juste » en premier.
	 */
	private function createQuestion(Lesson $eLesson): void {

		$eQuestion = new Question(['lesson' => $eLesson, 'type' => Question::SINGLE, 'image' => NULL]);

		$fw = new \FailWatch();

		$eQuestion->build(QuestionLib::getPropertiesCreate(), [
			'statement' => 'Une question ?',
			'image' => '',
			'type' => Question::SINGLE,
			'explanation' => '',
		], new \PropertyList('create'));

		$cChoice = ChoiceLib::buildForQuestion($eQuestion, [
			'label' => ['Choix juste', 'Choix faux'],
			'correct' => ['1', '0'],
			'image' => ['', ''],
			'id' => ['', ''],
		]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('question refusée : '.json_encode($fw->get())));

		QuestionLib::create($eQuestion, $cChoice);

	}

	/**
	 * Une date écrite par le chemin de `doCreate`, dans dix jours pour passer la validation, puis
	 * portée au jour `$offset` par `DateLib::update()` : une date du jour ou passée ne se crée pas.
	 * Sa séance unique suit le type de la formation, en présentiel pour une formation mixte
	 * (`Course::getDefaultSequence()`).
	 */
	protected function createDate(Course $eCourse, int $offset, string $time = '09:00:00'): Date {

		$eDate = new Date(['course' => $eCourse]);

		$fw = new \FailWatch();

		$eDate->build(DateLib::getPropertiesCreate(), [
			'sequences' => ['0'],
			'startAt' => ['0' => ['date' => $this->day(10), 'time' => '09:00']],
			'endAt' => ['0' => ['time' => '17:00']],
			'mode' => ['0' => $eCourse->getDefaultSequence()['mode']],
			'place' => ['0' => 'Salle des fêtes, Crest'],
			'link' => 'https://visio.example.org/zztest',
			'seats' => '',
		], new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('date refusée : '.json_encode($fw->get())));

		DateLib::create($eDate);

		return $this->moveDate($eDate, $offset, $time);

	}

	/**
	 * La date portée au jour `$offset` à l'heure `$time`, sur une journée, par `DateLib::update()`.
	 */
	protected function moveDate(Date $eDate, int $offset, string $time = '09:00:00'): Date {

		$eDate = DateLib::getById($eDate['id']);

		return $this->writeSequences($eDate, [
			[$this->day($offset).' '.$time, $this->day($offset).' 23:00:00'],
		]);

	}

	/**
	 * La date prolongée jusqu'au jour `$offset`, son jour et son heure de début gardés : une séance
	 * par jour, jusqu'à 17:00, dont `DateUi::getDays()` rend « Du … au … ».
	 */
	protected function extendDate(Date $eDate, int $offset): Date {

		$eDate = DateLib::getById($eDate['id']);

		$start = substr($eDate['startAt'], 0, 10);
		$time = substr($eDate['startAt'], 11);

		$sequences = [];

		for($day = $start; $day <= $this->day($offset); $day = date('Y-m-d', strtotime($day.' + 1 DAY'))) {
			$sequences[] = [$day.' '.$time, $day.' 17:00:00'];
		}

		return $this->writeSequences($eDate, $sequences);

	}

	/**
	 * La date telle que la liste des inscrits, le panneau d'ouverture du quiz et celui de l'envoi du
	 * lien la préparent. Les objectifs de la formation ouvrent la colonne du niveau de départ, que la
	 * liste remplit par `ObjectiveAnswerLib::fillDate()`.
	 */
	protected function prepareDate(Date $eDate): Date {

		$eDate = DateLib::getById($eDate['id']);

		DateEnrollmentLib::fillCounts(new \Collection([$eDate]));
		DateEnrollmentLib::fillLinkRecipients(new \Collection([$eDate]));
		VisioLib::fillZoomMeeting(new \Collection([$eDate]));
		$eDate['eLessonQuiz'] = LessonLib::getLastQuiz($eDate['course']);
		$eDate['canWrite'] = $eDate->assertWrite();
		$eDate['canReadSurvey'] = $eDate->canReadSurvey();
		$eDate['surveyQuestions'] = EnrollmentQuestionLib::getSurveyByCourse($eDate['course'])->count();
		$eDate['cObjective'] = ObjectiveLib::getByCourse($eDate['course']);

		return $eDate;

	}

	/**
	 * Une inscription écrite au dernier jour où la date en prenait, l'heure gardée, quand elle n'en
	 * prend plus : une date close, du jour ou passée refuse toute ligne neuve
	 * (`DateEnrollmentLib::getClosedReason()`), et le décor veut celle qu'une personne y aurait prise
	 * avant. L'horloge revient ensuite à l'heure du test.
	 */
	protected function writeBefore(Date $eDate, \Closure $write): void {

		$eDate = DateLib::getById($eDate['id']);

		if(
			$eDate->isPast() === FALSE and
			$eDate->isEnrollmentEnded() === FALSE
		) {
			$write();
			return;
		}

		$now = \Clock::datetime();

		$this->setClock($eDate->getEnrollmentLastDay().' '.substr($now, 11));

		try {
			$write();
		} finally {
			$this->setClock($now);
		}

	}

	/**
	 * La ligne du compte, par le chemin du panneau du membre, puis confirmée par le réseau.
	 */
	protected function enrollConfirmed(Date $eDate, \user\User $eUser): DateEnrollment {

		$e = $this->enrollRequested($eDate, $eUser);

		DateEnrollmentLib::confirm($e);

		return DateEnrollmentLib::getByDateAndUser($eDate, $eUser);

	}

	/**
	 * La ligne du compte laissée à confirmer, le réglage par défaut du réseau.
	 */
	protected function enrollRequested(Date $eDate, \user\User $eUser): DateEnrollment {

		$this->writeBefore($eDate, function() use($eDate, $eUser) {

			$e = DateEnrollmentLib::getCreateElement($eDate, $eUser);
			$e['structure'] = new \structure\Structure();
			$e['trainee'] = DateEnrollment::FARMER;
			$e['committedAt'] = \Clock::datetime();

			DateEnrollmentLib::create($e);

		});

		$e = DateEnrollmentLib::getByDateAndUser($eDate, $eUser);

		$this->assertEquals(DateEnrollment::REQUESTED, $e['status'], 'demande à confirmer');

		return $e;

	}

	/**
	 * Une ligne sans compte de la page publique, écrite par le Lib comme `doCreate` la prépare, puis
	 * confirmée par le réseau.
	 */
	protected function enrollPublicConfirmed(Date $eDate, string $email): DateEnrollment {

		$eStructureCommunity = \structure\StructureLib::getById($this->eStructureNetwork['id']);
		$eStructureCommunity['community'] = \structure\CommunityLib::getByStructure($eStructureCommunity);

		$e = DateEnrollmentLib::getPublicCreateElement($eDate, $eStructureCommunity, new \user\User());
		$e['firstName'] = 'Zztest';
		$e['lastName'] = 'Public';
		$e['email'] = $email;
		$e['trainee'] = DateEnrollment::FARMER;
		$e['committedAt'] = \Clock::datetime();

		$fw = new \FailWatch();

		$this->writeBefore($eDate, fn() => DateEnrollmentLib::createPublic($e));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('inscription publique refusée : '.json_encode($this->getFails($fw))));

		$e = DateEnrollmentLib::getById($e['id'], DateEnrollment::getSelection());

		if($e['status'] === DateEnrollment::REQUESTED) {
			DateEnrollmentLib::confirm($e);
		}

		return DateEnrollmentLib::getById($e['id'], DateEnrollment::getSelection());

	}

	protected function getLine(int $id): DateEnrollment {
		return DateEnrollmentLib::getById($id, DateEnrollment::getSelection());
	}

	/**
	 * Une question du questionnaire de satisfaction du réseau, par son panneau, au nom du conseiller
	 * du décor. `$extra` l'emporte sur les champs par défaut, `required` compris.
	 */
	protected function postSurveyQuestion(string $label, string $type = EnrollmentQuestion::TEXT, array $choices = [], array $extra = []): void {

		$result = $this->executePage('learning/enrollmentQuestion:doCreate', $extra + [
			'community' => (string)$this->eStructureNetwork['id'],
			'kind' => EnrollmentQuestion::SURVEY,
			'label' => $label,
			'type' => $type,
			'required' => '1',
			'choices' => [
				'id' => array_fill(0, count($choices), ''),
				'label' => $choices,
			],
		]);

		$this->assertEquals([\ReloadAction::class, NULL], $result, 'la question « '.$label.' » est posée');

	}

	/**
	 * La date prise en entier par une personne, VIVEA la finançant sans liste d'attente. Hors de
	 * `build()`, qui vérifierait que le financeur est une valeur de l'enum et que les places sont un
	 * entier positif, ce que celles-ci sont : le formulaire n'est pas ce que le cas éprouve, et le
	 * décor des autres tests de dates pleines s'écrit de même (`DateEnrollmentStateMail.t.php`).
	 */
	protected function complete(Date $eDate): void {

		$this->customizeDate($eDate, [
			'funding' => new \Set(Course::VIVEA),
			'seats' => 1,
			'waitingList' => FALSE
		]);

		$this->enrollConfirmed(DateLib::getById($eDate['id']), $this->createPerson());

	}

	/**
	 * La date personnalisée (`priceCustom`) : ses prix et financements repris de sa formation, puis
	 * `$values` par-dessus, qui peut porter aussi d'autres colonnes de la date (places, liste
	 * d'attente). Une date personnalisée ne lit plus rien de sa formation, et chaque décor ne pose
	 * ainsi que l'écart qu'il éprouve.
	 *
	 * Hors de `build()`, qui vérifierait les bornes des montants, les valeurs de l'enum des
	 * financeurs, et les refus `priceCustom.trainee` et `price.trainee` d'une date que le stagiaire
	 * paie en ligne. Les valeurs reprises viennent d'une formation déjà écrite par son `build()`, et
	 * celles des décors sont choisies par le test, y compris un prix vide qu'un formulaire refuserait
	 * quand c'est ce cas qu'il éprouve.
	 */
	protected function customizeDate(Date $eDate, array $values): Date {

		$eDate = DateLib::getById($eDate['id']);

		$eDate['priceCustom'] = TRUE;

		$properties = ['priceFunded', 'price', 'funding', 'fundingNote'];

		foreach($properties as $property) {
			$eDate[$property] = $eDate['course'][$property];
		}

		foreach($values as $property => $value) {
			$eDate[$property] = $value;
		}

		DateLib::update($eDate, array_unique(['priceCustom', ...$properties, ...array_keys($values)]));

		return DateLib::getById($eDate['id']);

	}

	/**
	 * Le panneau « Modifier la date » enregistré par `learning/date:doUpdate`, tel que l'écran le poste :
	 * chaque champ avec la valeur de la date, puis `$input` par-dessus, le paiement du stagiaire
	 * (`offer`) compris. Rend ce que rend `executePage()`.
	 */
	protected function postDate(Date $eDate, array $input): array {

		$eDate = DateLib::getById($eDate['id']);

		$string = fn(mixed $value): string => ($value === NULL) ? '' : (string)$value;

		$sequences = [];

		foreach($eDate['cDateSequence'] as $eDateSequence) {
			$sequences[] = [substr($eDateSequence['startAt'], 0, 10), substr($eDateSequence['startAt'], 11, 5), substr($eDateSequence['endAt'], 11, 5), $eDateSequence['mode'], $string($eDateSequence['place'])];
		}

		$posted = [
			'id' => (string)$eDate['id'],
			'minutes' => ($eDate['minutes'] === NULL) ? '' : (string)($eDate['minutes'] / 60),
			'link' => $string($eDate['link']),
			'sharedFolderUrl' => $string($eDate['sharedFolderUrl']),
			'seats' => $string($eDate['seats']),
			'seatsVivea' => $string($eDate['seatsVivea']),
			'waitingList' => $eDate['waitingList'] ? '1' : '0',
			'externalUrl' => $string($eDate['externalUrl']),
			'priceCustom' => $eDate['priceCustom'] ? '1' : '0',
			'priceFunded' => $string($eDate['priceFunded']),
			'price' => $string($eDate['price']),
			'funding' => ($eDate['funding'] === NULL) ? [] : array_map(strval(...), $eDate['funding']->values()),
			'fundingNote' => $string($eDate['fundingNote']),
		] + $this->postSequences($sequences);

		return $this->executePage('learning/date:doUpdate', $input + $posted);

	}

	/**
	 * Hors des formations `$courses` du cas, le réseau ne porte aucune date à venir qui ait une place
	 * que VIVEA finance : sans quoi la règle, qui se juge sur tout le réseau
	 * (`CourseLib::preferViveaFundable()`), garderait cette date et retirerait celles du cas.
	 */
	protected function assertNoOtherViveaFundable(array $courses): bool {

		$cDate = DateLib::getUpcomingByCourses(CourseLib::getPublicByCommunity($this->eStructureNetwork));

		DateEnrollmentLib::fillCounts($cDate);

		$coursesOwn = array_map(fn(Course $eCourse) => $eCourse['id'], $courses);

		$cDateOther = $cDate->find(fn(Date $eDate) => in_array($eDate['course']['id'], $coursesOwn, TRUE) === FALSE);

		return $this->assertDecorPresent(DateLib::filterViveaFundable($cDateOther)->empty(), 'aucune autre date du réseau n\'a de place que VIVEA finance');

	}

	/**
	 * VIVEA finance la formation, donc ses dates, par le panneau des prix.
	 */
	protected function fundByVivea(Course $eCourse): void {

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/course:doUpdatePrice', [
			'id' => (string)$eCourse['id'],
			'priceFunded' => '',
			'price' => '',
			'funding' => [Course::VIVEA],
			'fundingNote' => '',
		]), 'décor : VIVEA finance la formation');

	}

	/**
	 * Les places finançables d'une date que VIVEA finance toutes prises : une seule, que prend une
	 * personne financée.
	 */
	protected function takeViveaSeats(Date $eDate): void {

		$eDate = DateLib::getById($eDate['id']);
		$eDate['seatsVivea'] = 1;

		// Hors de `build()`, qui vérifierait que les places finançables sont un entier positif, ce
		// qu'elles sont : le formulaire de la date n'est pas ce que le cas éprouve.
		DateLib::update($eDate, ['seatsVivea']);

		$eDateEnrollment = DateEnrollmentLib::getCreateElement(DateLib::getById($eDate['id']), $this->createPerson());
		$eDateEnrollment['structure'] = new \structure\Structure();
		$eDateEnrollment['trainee'] = DateEnrollment::FARMER;
		$eDateEnrollment['vivea'] = DateEnrollment::FARMER;
		$eDateEnrollment['committedAt'] = \Clock::datetime();

		$fw = new \FailWatch();

		// Hors de `build()`, qui exigerait l'identité de la personne, une structure qu'elle tient et
		// éligible, et les engagements cochés du formulaire d'inscription : le cas n'éprouve que le
		// compte des places financées, qu'une inscription financée suffit à prendre.
		DateEnrollmentLib::create($eDateEnrollment);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('place finançable refusée : '.json_encode($fw->get())));

	}

}
?>
