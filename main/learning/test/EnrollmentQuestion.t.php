<?php
namespace learning;

require_once __DIR__.'/LearningDateFixture.t.php';

/**
 * Les questions d'inscription et de questionnaire d'un réseau et celles d'une de ses formations, par
 * les routes de `page/enrollmentQuestion.p.php` et les panneaux des questions d'une formation
 * (`course:doUpdateQuestions`, `course:doUpdateSurveyQuestions`) : qui les écrit, le type figé d'une
 * question répondue, la suppression qui garde les réponses, le rang, les exclusions bornées au réseau
 * et à l'usage, les types de chaque usage, le remplacement, les plafonds.
 *
 * Le réseau est G3, dont le compte `USER_ADMIN` est conseiller le temps du test ; le lecteur fictif, membre
 * d'une ferme rattachée, n'est pas de son équipe. Tout s'écrit dans la transaction du test.
 *
 * Lancement : dev/test package=learning file=EnrollmentQuestion
 */
class EnrollmentQuestionTest extends LearningDateFixtureTest {

	/**
	 * La page ne s'ouvre qu'à un réseau, et `CommunityAction` rend un réseau sous `NetworkTemplate` : la
	 * vue qui exigerait le gabarit d'un groupe lèverait un `TypeError` au rendu, là où aucun test du Lib
	 * ne passe.
	 */
	public function testPageAcceptsNetworkTemplate(): void {

		$callback = new \ReflectionProperty(\View::class, 'callback')->getValue($this->getView('learning/community', '/groupe/{id}/formations/questions'));
		$type = new \ReflectionFunction($callback)->getParameters()[1]->getType()->getName();

		$this->assertTrue(is_a(\NetworkTemplate::class, $type, TRUE), 'la vue accepte le gabarit d\'un réseau');

	}

	/**
	 * L'équipe du réseau écrit ses questions et celles de ses formations ; un compte hors de
	 * l'équipe, un groupe de formation ou une formation d'un autre auteur n'en reçoivent pas.
	 */
	public function testRights(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		$this->assertEquals([\ReloadAction::class, NULL], $this->postQuestion(['community' => $this->eStructureNetwork['id']], 'zzTest Votre exploitation ?'), 'l\'équipe du réseau ajoute une question du réseau');
		$this->assertEquals([\ReloadAction::class, NULL], $this->postQuestion(['course' => $eCourse['id']], 'zzTest Votre projet ?'), 'et une question de sa formation');

		$cEnrollmentQuestion = EnrollmentQuestionLib::getByCommunity($this->eStructureNetwork, EnrollmentQuestion::ENROLLMENT);
		$this->assertEquals(['zzTest Votre exploitation ?'], $cEnrollmentQuestion->getColumn('label'), 'la question du réseau ne compte pas celle de la formation');

		$eEnrollmentQuestionCourse = EnrollmentQuestionLib::getByCourseOnly($eCourse, EnrollmentQuestion::ENROLLMENT)->first();
		$this->assertEquals($this->eStructureNetwork['id'], $eEnrollmentQuestionCourse['community']['id'], 'une question de formation prend le réseau de la formation');

		$this->actAs($this->eUserReader);
		$this->assertEquals([\NotAllowedAction::class, NULL], $this->postQuestion(['community' => $this->eStructureNetwork['id']], 'zzTest refusée'), 'un membre d\'une ferme rattachée n\'écrit pas les questions du réseau');
		$this->assertEquals([\NotAllowedAction::class, NULL], $this->postQuestion(['course' => $eCourse['id']], 'zzTest refusée'), 'ni celles de ses formations');
		$this->assertEquals([\NotAllowedAction::class, NULL], $this->executePage('learning/enrollmentQuestion:doDelete', ['id' => (string)$cEnrollmentQuestion->first()['id']]), 'ni ne les supprime');
		$this->actAs($this->eUserAdmin);

		$this->assertEquals([\NotExpectedAction::class, NULL], $this->postQuestion(['community' => self::COMMUNITY_EDUCATION], 'zzTest refusée'), 'un groupe de formation n\'a pas de question d\'inscription');

		$eCourseEducation = $this->createCourse($this->getCommunity(self::COMMUNITY_EDUCATION), Course::PUBLISHED, Course::PRIVATE);
		$this->assertEquals([\NotExpectedAction::class, NULL], $this->postQuestion(['course' => $eCourseEducation['id']], 'zzTest refusée'), 'ni ses formations');

		$this->assertEquals(2, EnrollmentQuestion::model()->whereCommunity($this->eStructureNetwork)->whereStatus(EnrollmentQuestion::ACTIVE)->whereLabel('LIKE', 'zzTest%')->count(), 'aucune question refusée n\'est écrite');

	}

	/**
	 * Une question à choix en garde de deux à sept, et une portée au plus vingt questions actives.
	 */
	public function testCeilings(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->seed();

		$scope = ['community' => $this->eStructureNetwork['id']];

		$this->assertEquals([\FailAction::class, 'EnrollmentQuestion::choices.count'], $this->postQuestion($scope, 'zzTest un choix', EnrollmentQuestion::SINGLE, ['Oui']), 'un seul choix refusé');
		$this->assertEquals([\FailAction::class, 'EnrollmentQuestion::choices.count'], $this->postQuestion($scope, 'zzTest huit choix', EnrollmentQuestion::MULTIPLE, ['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h']), 'huit choix refusés');
		$this->assertEquals([\FailAction::class, 'EnrollmentChoice::label.check'], $this->postQuestion($scope, 'zzTest choix vide', EnrollmentQuestion::SINGLE, ['Oui', '']), 'un choix vide refusé');
		$this->assertEquals([\ReloadAction::class, NULL], $this->postQuestion($scope, 'zzTest sept choix', EnrollmentQuestion::MULTIPLE, ['a', 'b', 'c', 'd', 'e', 'f', 'g']), 'sept choix acceptés');
		$this->assertEquals([\FailAction::class, 'EnrollmentQuestion::label.check'], $this->postQuestion($scope, ''), 'une question sans libellé refusée');

		$this->assertEquals([\ReloadAction::class, NULL], $this->postQuestion($scope, 'zzTest texte', EnrollmentQuestion::TEXT, ['ignoré', 'aussi']), 'une question sans choix accepte des choix postés');
		$this->assertEquals(0, $this->getQuestion('zzTest texte')['cEnrollmentChoice']->count(), 'sans les écrire');

		for($question = EnrollmentQuestionLib::getByCommunity($this->eStructureNetwork, EnrollmentQuestion::ENROLLMENT)->count(); $question < EnrollmentQuestion::QUESTIONS_MAX; $question++) {
			$this->assertEquals([\ReloadAction::class, NULL], $this->postQuestion($scope, 'zzTest question '.$question), 'question '.$question);
		}

		$this->assertEquals([\FailAction::class, 'EnrollmentQuestion::label.full'], $this->postQuestion($scope, 'zzTest de trop'), 'la vingt et unième question du réseau refusée');

		$eEnrollmentQuestion = $this->getQuestion('zzTest texte');
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/enrollmentQuestion:doUpdate', ['id' => (string)$eEnrollmentQuestion['id'], 'label' => 'zzTest texte modifié', 'type' => EnrollmentQuestion::TEXT, 'required' => '0']), 'une question modifiée ne s\'ajoute pas au plafond');

	}

	/**
	 * Un choix enregistré posté deux fois est refusé avant toute écriture : compté deux fois, il
	 * ferait passer le plancher à une question qui n'en garderait qu'un.
	 */
	public function testRepeatedChoice(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->seed();

		$this->assertEquals([\ReloadAction::class, NULL], $this->postQuestion(['community' => $this->eStructureNetwork['id']], 'zzTest Votre production ?', EnrollmentQuestion::SINGLE, ['Maraîchage', 'Élevage', 'Arboriculture']), 'question à trois choix');

		$eEnrollmentQuestion = $this->getQuestion('zzTest Votre production ?');
		[$a, $b, $c] = EnrollmentChoiceLib::getByQuestion($eEnrollmentQuestion)->getIds();

		$this->assertEquals([\FailAction::class, 'EnrollmentQuestion::choices.repeated'], $this->executePage('learning/enrollmentQuestion:doUpdate', [
			'id' => (string)$eEnrollmentQuestion['id'],
			'label' => 'zzTest Votre production ?',
			'type' => EnrollmentQuestion::SINGLE,
			'required' => '1',
			'choices' => ['id' => [(string)$a, (string)$a], 'label' => ['Maraîchage', 'Maraîchage bis']],
		]), 'un choix posté deux fois');

		$this->assertEquals([$a, $b, $c], EnrollmentChoiceLib::getByQuestion($eEnrollmentQuestion)->getIds(), 'les trois choix restent');
		$this->assertEquals(['Maraîchage', 'Élevage', 'Arboriculture'], EnrollmentChoiceLib::getByQuestion($eEnrollmentQuestion)->getColumn('label'), 'aucun choix réécrit');

	}

	/**
	 * Une question répondue garde son type, même posté à la main, et la suppression la retire du
	 * formulaire sans effacer les réponses, que l'export lit encore.
	 */
	public function testAnsweredAndDeleted(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		// Le panneau ne s'ouvre qu'à qui lit la formation : retenue au catalogue public, elle se lit
		// sans date confirmée.
		$eCourse['catalog'] = Course::ACCEPTED;
		CourseLib::updateCatalog($eCourse);

		$eDate = $this->createDate($eCourse, 10);

		$this->assertEquals([\ReloadAction::class, NULL], $this->postQuestion(['community' => $this->eStructureNetwork['id']], 'zzTest Votre production ?', EnrollmentQuestion::SINGLE, ['Maraîchage', 'Élevage']), 'question à choix');

		$eEnrollmentQuestion = $this->getQuestion('zzTest Votre production ?');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/enrollmentQuestion:doUpdate', [
			'id' => (string)$eEnrollmentQuestion['id'],
			'label' => 'zzTest Votre production ?',
			'type' => EnrollmentQuestion::TEXT,
			'required' => '1',
		]), 'sans réponse, le type change');
		$this->assertEquals(EnrollmentQuestion::TEXT, $this->getQuestion('zzTest Votre production ?')['type'], 'le type est écrit');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/enrollmentQuestion:doUpdate', [
			'id' => (string)$eEnrollmentQuestion['id'],
			'label' => 'zzTest Votre production ?',
			'type' => EnrollmentQuestion::SINGLE,
			'required' => '1',
			'choices' => ['id' => ['', ''], 'label' => ['Maraîchage', 'Élevage']],
		]), 'puis revient à un choix');

		$eUser = $this->createPerson();
		$this->join($eUser, $this->eStructureFarm);

		$this->actAs($eUser);
		$this->assertEquals(\ReloadAction::class, $this->executePage('learning/dateEnrollment:doCreate', $this->getMemberInput($eDate) + [
			'value' => [$eEnrollmentQuestion['id'] => 'Élevage'],
		])[0], 'une personne répond');
		$this->actAs($this->eUserAdmin);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/enrollmentQuestion:doUpdate', [
			'id' => (string)$eEnrollmentQuestion['id'],
			'label' => 'zzTest Votre activité ?',
			'type' => EnrollmentQuestion::TEXT,
			'required' => '1',
			'choices' => ['id' => ['', ''], 'label' => ['Maraîchage', 'Élevage']],
		]), 'répondue, la question se modifie');

		$eEnrollmentQuestion = $this->getQuestion('zzTest Votre activité ?');
		$this->assertEquals(EnrollmentQuestion::SINGLE, $eEnrollmentQuestion['type'], 'mais son type posté ne s\'écrit pas');

		$eDateEnrollment = DateEnrollmentLib::getByDateAndUser($eDate, $eUser);
		$cEnrollmentAnswer = EnrollmentAnswerLib::getByDateEnrollment($eDateEnrollment);
		$this->assertEquals('zzTest Votre production ?', $cEnrollmentAnswer->first()['label'], 'la réponse garde le libellé du jour où elle a été donnée');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/enrollmentQuestion:doDelete', ['id' => (string)$eEnrollmentQuestion['id']]), 'la question se supprime');

		$this->assertEquals(EnrollmentQuestion::DELETED, EnrollmentQuestionLib::getById($eEnrollmentQuestion['id'])['status'], 'elle passe à DELETED');
		$this->assertEquals([], EnrollmentQuestionLib::getByCourse($eCourse)->getIds(), 'elle n\'est plus posée');
		$this->assertEquals(1, EnrollmentAnswerLib::getByDateEnrollment($eDateEnrollment)->count(), 'la réponse reste sur l\'inscription');

		$eDateExport = $this->prepareDate($eDate);
		$cDateEnrollment = DateEnrollmentLib::getByDate($eDate);
		DateEnrollmentLib::fillExport($eDateExport, $cDateEnrollment);

		$lines = new DateEnrollmentUi()->getExport($eDateExport, $cDateEnrollment);
		$this->assertEquals('zzTest Votre activité ?', end($lines[0]), 'l\'export garde la colonne de la question supprimée');
		$this->assertEquals('Élevage', end($lines[1]), 'et la réponse');

		$this->assertEquals([\NotExpectedAction::class, NULL], $this->executePage('learning/enrollmentQuestion:doUpdate', ['id' => (string)$eEnrollmentQuestion['id'], 'label' => 'zzTest', 'type' => EnrollmentQuestion::TEXT, 'required' => '1']), 'une question supprimée ne se modifie plus');

	}

	/**
	 * Les questions du réseau se rangent à la poignée, toutes à la fois : un jeu incomplet, doublé ou
	 * qui cite une question de formation ne s'écrit pas.
	 */
	public function testPositions(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourse = $this->seed();

		$scope = ['community' => $this->eStructureNetwork['id']];

		foreach(['zzTest A', 'zzTest B', 'zzTest C'] as $label) {
			$this->postQuestion($scope, $label);
		}

		$this->postQuestion(['course' => $eCourse['id']], 'zzTest formation');

		$ids = EnrollmentQuestionLib::getByCommunity($this->eStructureNetwork, EnrollmentQuestion::ENROLLMENT)->getIds();
		$question = EnrollmentQuestionLib::getByCourseOnly($eCourse, EnrollmentQuestion::ENROLLMENT)->first()['id'];

		$this->assertEquals(['zzTest A', 'zzTest B', 'zzTest C'], EnrollmentQuestionLib::getByCommunity($this->eStructureNetwork, EnrollmentQuestion::ENROLLMENT)->getColumn('label'), 'dans l\'ordre d\'ajout');

		$sort = fn(array $positions): array => $this->executePage('learning/enrollmentQuestion:doUpdatePositions', $scope + ['positions' => json_encode($positions)]);

		$this->assertEquals([\VoidAction::class, NULL], $sort(array_reverse($ids)), 'l\'ordre inverse');
		$this->assertEquals(['zzTest C', 'zzTest B', 'zzTest A'], EnrollmentQuestionLib::getByCommunity($this->eStructureNetwork, EnrollmentQuestion::ENROLLMENT)->getColumn('label'), 'est écrit');

		$this->assertEquals([\FailAction::class, 'EnrollmentQuestion::positionsIncomplete'], $sort(array_slice($ids, 0, 2)), 'un jeu incomplet');
		$this->assertEquals([\FailAction::class, 'EnrollmentQuestion::positionsIncomplete'], $sort([$ids[0], $ids[0], $ids[1]]), 'un jeu doublé');
		$this->assertEquals([\FailAction::class, 'EnrollmentQuestion::positionsIncomplete'], $sort([$ids[0], $ids[1], $question]), 'une question de formation');
		$this->assertEquals(['zzTest C', 'zzTest B', 'zzTest A'], EnrollmentQuestionLib::getByCommunity($this->eStructureNetwork, EnrollmentQuestion::ENROLLMENT)->getColumn('label'), 'rien n\'a bougé');

		EnrollmentQuestionLib::delete($this->getQuestion('zzTest C'));
		EnrollmentQuestionLib::delete($this->getQuestion('zzTest B'));
		$this->postQuestion($scope, 'zzTest D');

		$this->assertEquals(['zzTest A', 'zzTest D'], EnrollmentQuestionLib::getByCommunity($this->eStructureNetwork, EnrollmentQuestion::ENROLLMENT)->getColumn('label'), 'après des suppressions, la question neuve se range en dernier');

		$this->actAs($this->eUserReader);
		$this->assertEquals([\NotAllowedAction::class, NULL], $sort($ids), 'hors de l\'équipe, refusé');
		$this->actAs($this->eUserAdmin);

	}

	/**
	 * Une formation écarte des questions de son réseau par son panneau ; un id d'une autre portée
	 * ne s'écarte pas, et une formation copiée les repose toutes.
	 */
	public function testExclusions(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		$scope = ['community' => $this->eStructureNetwork['id']];

		foreach(['zzTest A', 'zzTest B', 'zzTest C'] as $label) {
			$this->postQuestion($scope, $label);
		}

		$this->postQuestion(['course' => $eCourse['id']], 'zzTest formation');

		[$a, $b, $c] = EnrollmentQuestionLib::getByCommunity($this->eStructureNetwork, EnrollmentQuestion::ENROLLMENT)->getIds();
		$question = EnrollmentQuestionLib::getByCourseOnly($eCourse, EnrollmentQuestion::ENROLLMENT)->first()['id'];

		$this->assertEquals(['zzTest A', 'zzTest B', 'zzTest C', 'zzTest formation'], EnrollmentQuestionLib::getByCourse($this->getCourse($eCourse['id']))->getColumn('label'), 'le réseau, puis la formation');

		$update = fn(array $questions): array => $this->executePage('learning/course:doUpdateQuestions', ['id' => (string)$eCourse['id'], 'questions' => array_map(strval(...), $questions)]);

		$this->assertEquals([\ReloadAction::class, NULL], $update([$a, $c]), 'B décochée');
		$this->assertEquals(['zzTest A', 'zzTest C', 'zzTest formation'], EnrollmentQuestionLib::getByCourse($this->getCourse($eCourse['id']))->getColumn('label'), 'B n\'est plus posée');

		$this->assertEquals([\ReloadAction::class, NULL], $update([$a, $b, $c]), 'B recochée');
		$this->assertEquals([], EnrollmentQuestionExclusionLib::getQuestionsByCourse($eCourse), 'aucune exclusion ne reste');

		$this->assertEquals([\ReloadAction::class, NULL], $update([]), 'tout décoché, avec la question de la formation postée en plus');
		$this->assertEquals([$a, $b, $c], EnrollmentQuestionExclusionLib::getQuestionsByCourse($eCourse), 'seules les questions du réseau s\'écartent');
		$this->assertEquals(['zzTest formation'], EnrollmentQuestionLib::getByCourse($this->getCourse($eCourse['id']))->getColumn('label'), 'la question de la formation reste posée');

		$this->assertEquals([\ReloadAction::class, NULL], $update([$question]), 'un id d\'une autre portée posté à la main');
		$this->assertEquals([$a, $b, $c], EnrollmentQuestionExclusionLib::getQuestionsByCourse($eCourse), 'ne change rien');

		$this->actAs($this->eUserReader);
		$this->assertEquals([\NotAllowedAction::class, NULL], $update([$a, $b, $c]), 'hors de l\'équipe, refusé');
		$this->actAs($this->eUserAdmin);

	}

	/**
	 * Le bandeau de la page du questionnaire dit qu'une formation en ligne n'en a pas (G197, bug 7) :
	 * la question du réseau part avec une formation datée, jamais avec une formation en ligne du même
	 * réseau.
	 */
	public function testSurveyDatedOnly(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourseDated] = $this->seedCourse(quiz: FALSE);
		$eCourseOnline = $this->createCourse($this->eStructureNetwork, Course::PUBLISHED, Course::PRIVATE, type: Course::ONLINE);

		$this->assertEquals([\ReloadAction::class, NULL], $this->postQuestion(['community' => $this->eStructureNetwork['id'], 'kind' => EnrollmentQuestion::SURVEY], 'zzTest satisfaction du réseau'), 'une question du questionnaire du réseau');

		$this->assertEquals(['zzTest satisfaction du réseau'], array_values(EnrollmentQuestionLib::getSurveyByCourse($this->getCourse($eCourseDated['id']))->getColumn('label')), 'la formation datée la pose');
		$this->assertEquals([], EnrollmentQuestionLib::getSurveyByCourse($this->getCourse($eCourseOnline['id']))->getColumn('label'), 'la formation en ligne n\'a pas de questionnaire');

	}

	/**
	 * Une question de questionnaire n'est posée qu'au questionnaire, une question d'inscription qu'à
	 * l'inscription et dans son export, et chaque usage range ses questions pour lui seul.
	 */
	public function testKindsCrossed(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		$scope = ['community' => $this->eStructureNetwork['id']];
		$survey = ['kind' => EnrollmentQuestion::SURVEY];

		$this->assertEquals([\ReloadAction::class, NULL], $this->postQuestion($scope, 'zzTest inscription A'), 'une question d\'inscription');
		$this->assertEquals([\ReloadAction::class, NULL], $this->postQuestion($scope, 'zzTest inscription B'), 'une seconde');
		$this->assertEquals([\ReloadAction::class, NULL], $this->postQuestion($scope + $survey, 'zzTest satisfaction A', EnrollmentQuestion::LONG), 'une question de questionnaire');
		$this->assertEquals([\ReloadAction::class, NULL], $this->postQuestion(['course' => $eCourse['id']] + $survey, 'zzTest satisfaction formation'), 'une question de questionnaire de la formation');

		$eCourse = $this->getCourse($eCourse['id']);

		$this->assertEquals(['zzTest inscription A', 'zzTest inscription B'], array_values(EnrollmentQuestionLib::getByCourse($eCourse)->getColumn('label')), 'l\'inscription ne pose pas le questionnaire');
		$this->assertEquals(['zzTest satisfaction A', 'zzTest satisfaction formation'], array_values(EnrollmentQuestionLib::getSurveyByCourse($eCourse)->getColumn('label')), 'le questionnaire ne pose pas l\'inscription');
		$this->assertEquals(['zzTest inscription A', 'zzTest inscription B'], array_values(EnrollmentQuestionLib::getForExport($eCourse, [])->getColumn('label')), 'ni l\'export des inscriptions');

		$this->assertEquals([EnrollmentQuestion::SURVEY], array_values(array_unique(EnrollmentQuestionLib::getByCommunity($this->eStructureNetwork, EnrollmentQuestion::SURVEY)->getColumn('kind'))), 'la page du questionnaire ne lit que ses questions');
		$this->assertEquals(0, $this->getQuestion('zzTest satisfaction A')['position'], 'la question de questionnaire se range en tête de son usage');

		$sort = fn(string $kind, array $positions): array => $this->executePage('learning/enrollmentQuestion:doUpdatePositions', $scope + ['kind' => $kind, 'positions' => json_encode($positions)]);

		$enrollment = EnrollmentQuestionLib::getByCommunity($this->eStructureNetwork, EnrollmentQuestion::ENROLLMENT)->getIds();
		$surveyIds = EnrollmentQuestionLib::getByCommunity($this->eStructureNetwork, EnrollmentQuestion::SURVEY)->getIds();

		$this->assertEquals([\VoidAction::class, NULL], $sort(EnrollmentQuestion::ENROLLMENT, array_reverse($enrollment)), 'les questions d\'inscription se rangent sans celle du questionnaire');
		$this->assertEquals([\FailAction::class, 'EnrollmentQuestion::positionsIncomplete'], $sort(EnrollmentQuestion::ENROLLMENT, [...$enrollment, ...$surveyIds]), 'une question de l\'autre usage refusée');
		$this->assertEquals([\VoidAction::class, NULL], $sort(EnrollmentQuestion::SURVEY, $surveyIds), 'le questionnaire se range seul');

	}

	/**
	 * Chaque usage a ses types ; une échelle demande ses deux bouts, et ce qu'un type ne prend pas,
	 * posté quand même, ne s'écrit pas.
	 */
	public function testSurveyTypes(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->seed();

		$scope = ['community' => $this->eStructureNetwork['id']];
		$survey = $scope + ['kind' => EnrollmentQuestion::SURVEY];

		$this->assertEquals([\FailAction::class, 'EnrollmentQuestion::type.kind'], $this->postQuestion($scope, 'zzTest échelle à l\'inscription', EnrollmentQuestion::SCALE, extra: ['scaleLow' => 'Non', 'scaleHigh' => 'Oui']), 'pas d\'échelle à l\'inscription');
		$this->assertEquals([\FailAction::class, 'EnrollmentQuestion::type.kind'], $this->postQuestion($survey, 'zzTest date au questionnaire', EnrollmentQuestion::DATE), 'pas de date au questionnaire');
		$this->assertEquals([\FailAction::class, 'EnrollmentQuestion::scaleHigh.scale'], $this->postQuestion($survey, 'zzTest échelle sans bout', EnrollmentQuestion::SCALE, extra: ['scaleLow' => 'Non']), 'une échelle sans son 5');

		$this->assertEquals([\ReloadAction::class, NULL], $this->postQuestion($survey, 'zzTest échelle', EnrollmentQuestion::SCALE, ['ignoré', 'aussi'], ['scaleLow' => 'Non', 'scaleHigh' => 'Oui', 'other' => '1']), 'une échelle');
		$eEnrollmentQuestion = $this->getQuestion('zzTest échelle');
		$this->assertEquals(['Non', 'Oui', FALSE, 0], [$eEnrollmentQuestion['scaleLow'], $eEnrollmentQuestion['scaleHigh'], $eEnrollmentQuestion['other'], $eEnrollmentQuestion['cEnrollmentChoice']->count()], 'ses bouts, sans « Autre » ni choix');

		$this->assertEquals([\ReloadAction::class, NULL], $this->postQuestion($survey, 'zzTest choix', EnrollmentQuestion::SINGLE, ['Oui', 'Non'], ['scaleLow' => 'Non', 'scaleHigh' => 'Oui', 'other' => '1']), 'un choix unique');
		$eEnrollmentQuestion = $this->getQuestion('zzTest choix');
		$this->assertEquals([NULL, NULL, TRUE, 2], [$eEnrollmentQuestion['scaleLow'], $eEnrollmentQuestion['scaleHigh'], $eEnrollmentQuestion['other'], $eEnrollmentQuestion['cEnrollmentChoice']->count()], 'ses choix et « Autre », sans bouts');

		$this->assertEquals([\ReloadAction::class, NULL], $this->postQuestion($scope, 'zzTest inscription', EnrollmentQuestion::SINGLE, ['Oui', 'Non'], ['other' => '1']), 'un choix unique à l\'inscription');
		$this->assertFalse($this->getQuestion('zzTest inscription')['other'], 'ne prend pas « Autre »');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/enrollmentQuestion:doUpdate', ['id' => (string)$this->getQuestion('zzTest échelle')['id'], 'label' => 'zzTest échelle', 'type' => EnrollmentQuestion::TEXT, 'kind' => EnrollmentQuestion::ENROLLMENT, 'required' => '1']), 'une échelle devient une réponse libre');
		$eEnrollmentQuestion = $this->getQuestion('zzTest échelle');
		$this->assertEquals([EnrollmentQuestion::SURVEY, NULL], [$eEnrollmentQuestion['kind'], $eEnrollmentQuestion['scaleLow']], 'elle garde son usage, et perd ses bouts');

	}

	/**
	 * Une formation remplace pour elle seule une question du questionnaire de son réseau, une fois, et
	 * la reprend en supprimant sa remplaçante. Ses exclusions au questionnaire n'effacent pas celles de
	 * l'inscription, ni l'inverse.
	 */
	public function testReplacementAndExclusions(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		$scope = ['community' => $this->eStructureNetwork['id']];
		$survey = ['kind' => EnrollmentQuestion::SURVEY];

		$this->postQuestion($scope, 'zzTest inscription');
		$this->postQuestion($scope + $survey, 'zzTest satisfaction', EnrollmentQuestion::SCALE, extra: ['scaleLow' => 'Non', 'scaleHigh' => 'Oui']);
		$this->postQuestion($scope + $survey, 'zzTest rythme', EnrollmentQuestion::TEXT);

		$eEnrollmentQuestionNetwork = $this->getQuestion('zzTest satisfaction');
		$eEnrollmentQuestionEnrollment = $this->getQuestion('zzTest inscription');
		$eEnrollmentQuestionRhythm = $this->getQuestion('zzTest rythme');

		$replace = fn(EnrollmentQuestion $eEnrollmentQuestion, string $label, string $type = EnrollmentQuestion::SCALE): array => $this->postQuestion(['course' => $eCourse['id'], 'replaces' => $eEnrollmentQuestion['id']] + $survey, $label, $type, extra: ['scaleLow' => 'Pas du tout', 'scaleHigh' => 'Tout à fait']);

		$this->assertEquals([\ReloadAction::class, NULL], $replace($eEnrollmentQuestionNetwork, 'zzTest satisfaction de la formation', EnrollmentQuestion::TEXT), 'la formation remplace l\'échelle du réseau');
		$eEnrollmentQuestionReplacement = $this->getQuestion('zzTest satisfaction de la formation');
		$this->assertEquals([EnrollmentQuestion::SCALE, 'Pas du tout'], [$eEnrollmentQuestionReplacement['type'], $eEnrollmentQuestionReplacement['scaleLow']], 'en gardant son type, ses bouts réécrits');

		$this->assertEquals(['zzTest satisfaction de la formation', 'zzTest rythme'], array_values(EnrollmentQuestionLib::getSurveyByCourse($this->getCourse($eCourse['id']))->getColumn('label')), 'à sa place');
		$this->assertEquals([], EnrollmentQuestionLib::getByCourseOnly($eCourse, EnrollmentQuestion::SURVEY)->getIds(), 'sans compter parmi les questions de la formation');

		$this->assertEquals([\FailAction::class, 'EnrollmentQuestion::replaces.network'], $replace($eEnrollmentQuestionNetwork, 'zzTest seconde'), 'une seule fois');
		$this->assertEquals([\FailAction::class, 'EnrollmentQuestion::replaces.network'], $replace($eEnrollmentQuestionReplacement, 'zzTest remplaçante remplacée'), 'pas une question de formation');
		$this->assertEquals([\NotExpectedAction::class, NULL], $this->postQuestion(['course' => $eCourse['id'], 'replaces' => $eEnrollmentQuestionEnrollment['id']], 'zzTest inscription remplacée'), 'pas à l\'inscription');
		$this->assertEquals([\NotExpectedAction::class, NULL], $this->postQuestion($scope + $survey + ['replaces' => $eEnrollmentQuestionNetwork['id']], 'zzTest réseau remplacé'), 'pas par le réseau');

		$updateEnrollment = fn(array $questions): array => $this->executePage('learning/course:doUpdateQuestions', ['id' => (string)$eCourse['id'], 'questions' => array_map(strval(...), $questions)]);
		$updateSurvey = fn(array $questions): array => $this->executePage('learning/course:doUpdateSurveyQuestions', ['id' => (string)$eCourse['id'], 'questions' => array_map(strval(...), $questions)]);

		$this->assertEquals([\ReloadAction::class, NULL], $updateEnrollment([]), 'la question d\'inscription écartée');
		$this->assertEquals([\ReloadAction::class, NULL], $updateSurvey([$eEnrollmentQuestionNetwork['id']]), 'le rythme écarté du questionnaire');
		$this->assertEquals([$eEnrollmentQuestionEnrollment['id'], $eEnrollmentQuestionRhythm['id']], EnrollmentQuestionExclusionLib::getQuestionsByCourse($eCourse), 'les deux exclusions restent');

		$this->assertEquals([\ReloadAction::class, NULL], $updateEnrollment([$eEnrollmentQuestionEnrollment['id']]), 'la question d\'inscription reprise');
		$this->assertEquals([$eEnrollmentQuestionRhythm['id']], EnrollmentQuestionExclusionLib::getQuestionsByCourse($eCourse), 'sans toucher au questionnaire');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/enrollmentQuestion:doDelete', ['id' => (string)$eEnrollmentQuestionReplacement['id']]), 'la remplaçante supprimée');
		$this->assertEquals(['zzTest satisfaction'], array_values(EnrollmentQuestionLib::getSurveyByCourse($this->getCourse($eCourse['id']))->getColumn('label')), 'la formation repose la question du réseau');

		$this->assertEquals([\ReloadAction::class, NULL], $replace($eEnrollmentQuestionNetwork, 'zzTest satisfaction de nouveau'), 'elle la remplace de nouveau');
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/enrollmentQuestion:doDelete', ['id' => (string)$eEnrollmentQuestionNetwork['id']]), 'le réseau supprime sa question');
		$this->assertEquals(EnrollmentQuestion::DELETED, $this->getQuestion('zzTest satisfaction de nouveau')['status'], 'sa remplaçante part avec elle');

	}

	/**
	 * Le POST du panneau d'une question : son type, obligatoire par défaut, et ses choix, un par
	 * rang, sans id pour un choix neuf, puis ce que le panneau poste en plus (usage, bouts d'une échelle,
	 * « Autre »).
	 */
	private function postQuestion(array $scope, string $label, string $type = EnrollmentQuestion::TEXT, array $choices = [], array $extra = []): array {

		return $this->executePage('learning/enrollmentQuestion:doCreate', array_map(strval(...), $scope) + $extra + [
			'label' => $label,
			'type' => $type,
			'required' => '1',
			'choices' => [
				'id' => array_fill(0, count($choices), ''),
				'label' => $choices,
			],
		]);

	}

	private function getQuestion(string $label): EnrollmentQuestion {

		return EnrollmentQuestion::model()
			->select(EnrollmentQuestion::getSelection())
			->whereCommunity($this->eStructureNetwork)
			->whereLabel($label)
			->get();

	}

	private function getMemberInput(Date $eDate): array {

		return [
			'date' => (string)$eDate['id'],
			'commitment' => ['presence', 'cancel', 'conditions'],
			'structure' => '',
			'trainee' => DateEnrollment::FARMER,
		] + self::PERSONAL;

	}

}
?>
