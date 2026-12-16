<?php
namespace learning;

require_once __DIR__.'/LearningDateFixture.t.php';

/**
 * La restitution du questionnaire de satisfaction : les réponses d'une date ne se montrent qu'à partir
 * de `Date::SURVEY_RESULTS_MIN`, toutes les dates ne réunissent que celles qui en ont assez, chiffres
 * compris, et le tableau du réseau rapporte la part des 4 ou 5 aux questions communes.
 *
 * Les réponses partent par le lien de l'e-mail, comme celles d'une personne (`SurveyAnswer.t.php`).
 * Toutes les adresses sont en `example.org`, que `MailSetting::$devSendOnly` ne porte pas.
 *
 * Lancement : dev/test package=learning file=SurveyResults
 */
class SurveyResultsTest extends LearningDateFixtureTest {

	/**
	 * Deux réponses ne montrent rien de la date, ni sur sa page ni dans toutes les dates ; la troisième
	 * ouvre ses réponses : l'échelle de 1 à 5 et sa part des 4 ou 5, chaque choix et « Autre » avec sa
	 * précision, des choix multiples comptés chacun, la réponse libre.
	 */
	public function testThreshold(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eDate, $lines, $questions, $keys] = $this->prepareSurveySent(4);

		$this->answer($lines[0], $questions, '5', '0', ['0', '2'], 'zzTest très clair');
		$this->answer($lines[1], $questions, '2', SurveyAnswer::OTHER, ['2'], '', 'zzTest une affiche');

		$cDate = SurveyResponseLib::getDatesByCourse($eCourse);

		$this->assertEquals(2, $cDate[$eDate['id']]['surveyResponses'], 'deux réponses');
		$this->assertEquals(4, $cDate[$eDate['id']]['surveyMailed'], 'sur quatre envois');
		$this->assertFalse($cDate[$eDate['id']]->hasSurveyResults(), 'sous le seuil');

		$this->assertEquals([\CommunityAction::class, NULL], $this->executePage($this->getUrl($eCourse), ['date' => $eDate['id']], 'GET', data: $data), 'la page de la date répond');
		$this->assertEquals([], $data->results['questions'], 'sans réponse à montrer');
		$this->assertEquals(['mailed' => 4, 'responses' => 2, 'percent' => 50], $data->figures, 'mais avec ses chiffres');

		$this->assertEquals([\CommunityAction::class, NULL], $this->executePage($this->getUrl($eCourse), [], 'GET', data: $data), 'toutes les dates répondent');
		$this->assertTrue($data->eDate->empty(), 'le conseiller lit toutes les dates');
		$this->assertEquals(['mailed' => 0, 'responses' => 0, 'percent' => NULL], $data->figures, 'une date sous le seuil n\'y compte pas, envois compris');

		$this->answer($lines[2], $questions, '4', '1', ['0'], '');

		$this->assertEquals([\CommunityAction::class, NULL], $this->executePage($this->getUrl($eCourse), ['date' => $eDate['id']], 'GET', data: $data), 'la page de la date répond');
		$this->assertEquals(['mailed' => 4, 'responses' => 3, 'percent' => 75], $data->figures, 'trois réponses sur quatre');

		$results = $data->results['questions'];

		$scale = $results[$keys['échelle']];
		$this->assertEquals([0, 1, 0, 1, 1], array_column($scale['rows'], 'count'), 'l\'échelle de 1 à 5');
		$this->assertEquals([2, 67], [$scale['positive'], $scale['positivePercent']], 'deux sur trois ont répondu 4 ou 5');

		$single = $results[$keys['choix']];
		$this->assertEquals([['Bouche-à-oreille', 1, 33], ['Site', 1, 33]], array_map(fn(array $row) => [$row['label'], $row['count'], $row['percent']], $single['rows']), 'chaque choix');
		$this->assertEquals([1, 33, 'zzTest une affiche'], [$single['other'], $single['otherPercent'], $single['others'][0]['value']], '« Autre » et sa précision');

		$multiple = $results[$keys['multiple']];
		$this->assertEquals(['Banque' => 2, 'Caisse' => 0, 'Clôture' => 2], array_column($multiple['rows'], 'count', 'label'), 'chaque choix multiple compte à part');

		$text = $results[$keys['libre']];
		$this->assertEquals([1, ['zzTest très clair']], [$text['answers'], array_column($text['texts'], 'value')], 'la question facultative laissée vide ne compte pas');

		$export = new SurveyResponseUi()->getExport($data->results);
		$this->assertEquals(4, count($export), 'l\'export, un en-tête et une ligne par réponse');
		$this->assertTrue(in_array('Autre, zzTest une affiche', array_merge(...array_slice($export, 1)), TRUE), 'la précision d\'« Autre » dans l\'export');

	}

	/**
	 * Toutes les dates réunissent celles qui ont assez de réponses, la plus récente donnant le libellé ;
	 * une date sous le seuil reste hors des réponses et des chiffres.
	 */
	public function testAllDates(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eDate, $lines, $questions, $keys] = $this->prepareSurveySent(3);

		foreach($lines as $eDateEnrollment) {
			$this->answer($eDateEnrollment, $questions, '5', '0', ['0'], 'zzTest première date');
		}

		$eDateOther = $this->createDate($eCourse, 1);
		$eDateEnrollmentOther = $this->enrollConfirmed($eDateOther, $this->createPerson());
		$this->enrollConfirmed($eDateOther, $this->createPerson());

		$this->setClock(date('Y-m-d', strtotime(\Clock::date().' + 1 DAY')).' 12:00:00');
		DateLib::sendSurvey($this->prepareDate($eDateOther));

		$questionsOther = array_combine(['échelle', 'choix', 'multiple', 'libre'], SurveyQuestionLib::getByDate($eDateOther)->getIds());
		$this->answer($this->getLine($eDateEnrollmentOther['id']), $questionsOther, '1', '1', ['1'], 'zzTest seconde date');

		$this->assertEquals([\CommunityAction::class, NULL], $this->executePage($this->getUrl($eCourse), [], 'GET', data: $data), 'toutes les dates répondent');

		$this->assertEquals([$eDate['id']], $data->cDateResults->getIds(), 'seule la date qui a assez de réponses');
		$this->assertEquals(['mailed' => 3, 'responses' => 3, 'percent' => 100], $data->figures, 'les chiffres de cette date seule');
		$this->assertEquals(3, $data->results['questions'][$keys['échelle']]['answers'], 'la réponse de la date sous le seuil n\'y entre pas');
		$this->assertEquals(2, $data->cDate->count(), 'le filtre propose les deux dates');

		$this->assertEquals([\NotExistsAction::class, NULL], $this->executePage($this->getUrl($eCourse), ['date' => 0], 'GET'), 'une date inconnue n\'existe pas');

	}

	/**
	 * Qui a répondu ne se lit nommément qu'à la clôture du questionnaire : avant, une coche de plus
	 * entre deux lectures des réponses désignerait la personne qui vient de répondre. Les réponses,
	 * elles, se lisent dès la troisième.
	 */
	public function testAnsweredAtClosure(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eDate, $lines, $questions] = $this->prepareSurveySent(3);

		foreach($lines as $eDateEnrollment) {
			$this->answer($eDateEnrollment, $questions, '4', '0', ['0'], '');
		}

		$eDate = SurveyResponseLib::getDatesByCourse($eCourse)[$eDate['id']];

		$this->assertTrue($eDate->hasSurveyResults(), 'les réponses se lisent pendant que le questionnaire est ouvert');
		$this->assertFalse($eDate->acceptReadSurveyAnswered(), 'mais pas qui a répondu');

		$this->setClock(date('Y-m-d H:i:s', strtotime($eDate->getSurveyClosedAt().' - 1 SECOND')));
		$this->assertFalse($eDate->acceptReadSurveyAnswered(), 'toujours pas à la dernière seconde');

		$this->setClock($eDate->getSurveyClosedAt());
		$this->assertTrue($eDate->acceptReadSurveyAnswered(), 'qui a répondu se lit à la clôture');

	}

	/**
	 * Le tableau du réseau : la part des 4 ou 5 aux questions de satisfaction et de recommandation,
	 * une formation sans envoi à part. Une personne hors du réseau n'ouvre ni la page d'une formation
	 * ni le tableau.
	 */
	public function testCommunity(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, , $lines, $questions] = $this->prepareSurveySent(3, withSummary: TRUE);

		$scales = ['5', '4', '2'];

		foreach($lines as $eDateEnrollment) {
			$this->answer($eDateEnrollment, $questions, array_shift($scales), '0', ['0'], '');
		}

		$summary = SurveyResponseLib::getByCommunity($this->eStructureNetwork);
		$line = $summary['courses'][$eCourse['id']];

		$this->assertEquals([1, 3, 3], [$line['dates'], $line['mailed'], $line['responses']], 'une date, trois envois, trois réponses');
		$this->assertEquals(67, $line[EnrollmentQuestion::SATISFACTION]['percent'], 'deux sur trois satisfaits');
		$this->assertEquals(NULL, $line[EnrollmentQuestion::RECOMMENDATION]['percent'], 'aucune question de recommandation');

		$this->assertEquals([\CommunityAction::class, NULL], $this->executePage('groupe/'.$this->eStructureNetwork['id'].'/formations/questionnaire/reponses', [], 'GET'), 'le conseiller ouvre le tableau');

		$this->actAs($this->eUserReader);

		try {
			$this->assertEquals([\NotAllowedAction::class, NULL], $this->executePage($this->getUrl($eCourse), [], 'GET'), 'hors du réseau, pas de réponses');
			$this->assertEquals([\NotAllowedAction::class, NULL], $this->executePage('groupe/'.$this->eStructureNetwork['id'].'/formations/questionnaire/reponses', [], 'GET'), 'ni de tableau');
		} finally {
			$this->actAs($this->eUserAdmin);
		}

	}

	/**
	 * Une date du jour dont le questionnaire est parti à `$people` personnes confirmées, avec une
	 * échelle, un choix unique qui propose « Autre », des choix multiples et une réponse libre
	 * facultative. `$withSummary` fait de l'échelle la question de satisfaction du réseau, comme le jeu
	 * par défaut (`page/configure/surveyDefault.p.php`).
	 *
	 * @return array{0: Course, 1: Date, 2: DateEnrollment[], 3: array<string, int>, 4: array<string, int>}
	 */
	private function prepareSurveySent(int $people, bool $withSummary = FALSE): array {

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		$this->postSurveyQuestion('zzTest satisfaction', EnrollmentQuestion::SCALE, extra: ['scaleLow' => 'Pas du tout', 'scaleHigh' => 'Tout à fait']);
		$this->postSurveyQuestion('zzTest moyen', EnrollmentQuestion::SINGLE, ['Bouche-à-oreille', 'Site'], ['other' => '1']);
		$this->postSurveyQuestion('zzTest sujets', EnrollmentQuestion::MULTIPLE, ['Banque', 'Caisse', 'Clôture']);
		$this->postSurveyQuestion('zzTest remarque', extra: ['required' => '0']);

		if($withSummary) {

			// Sans `build()`, comme le jeu par défaut : `summary` n'entre dans aucune liste de propriétés,
			// aucun écran ne la règle, et `build()` n'aurait rien à vérifier. La question de satisfaction
			// d'un réseau est unique : celle du décor de dev cède sa place le temps de la transaction,
			// d'où l'écriture de masse.
			$eEnrollmentQuestion = EnrollmentQuestion::model()
				->select(['id', 'summary'])
				->whereCommunity($this->eStructureNetwork)
				->whereCourse(NULL)
				->whereKind(EnrollmentQuestion::SURVEY)
				->whereLabel('zzTest satisfaction')
				->get();

			EnrollmentQuestion::model()
				->whereSummary(EnrollmentQuestion::SATISFACTION)
				->whereCommunity($this->eStructureNetwork)
				->update(['summary' => NULL]);

			$eEnrollmentQuestion['summary'] = EnrollmentQuestion::SATISFACTION;
			EnrollmentQuestion::model()
				->select(['summary'])
				->update($eEnrollmentQuestion);

		}

		$eDate = $this->createDate($eCourse, 0);

		$ids = [];

		for($person = 0; $person < $people; $person++) {
			$ids[] = $this->enrollConfirmed($eDate, $this->createPerson())['id'];
		}

		DateLib::sendSurvey($this->prepareDate($eDate));

		$cSurveyQuestion = SurveyQuestionLib::getByDate($eDate);

		$questions = array_combine(['échelle', 'choix', 'multiple', 'libre'], $cSurveyQuestion->getIds());

		// La restitution reconnaît une question par la question du réseau qu'elle copie.
		$keys = [];

		foreach($cSurveyQuestion as $eSurveyQuestion) {
			$keys[] = $eSurveyQuestion['question']['id'];
		}

		$lines = array_map(fn(int $id) => $this->getLine($id), $ids);

		return [$eCourse, $eDate, $lines, $questions, array_combine(['échelle', 'choix', 'multiple', 'libre'], $keys)];

	}

	/**
	 * Une réponse par le lien de l'e-mail. Un choix est son rang dans la copie, ou « Autre ».
	 */
	private function answer(DateEnrollment $eDateEnrollment, array $questions, string $scale, string $choice, array $multiple, string $text, ?string $other = NULL): void {

		$survey = [
			$questions['échelle'] => $scale,
			$questions['choix'] => $choice,
			$questions['multiple'] => $multiple,
		];

		if($text !== '') {
			$survey[$questions['libre']] = $text;
		}

		$this->actAs(new \user\User());

		try {
			$this->assertEquals([\ViewAction::class, NULL], $this->executePage($this->getPath().'/inscription/'.$eDateEnrollment['token'].'/questionnaire/:doSurvey', [
				'survey' => $survey,
				'surveyOther' => ($other === NULL) ? [] : [$questions['choix'] => $other],
			]), 'la réponse part');
		} finally {
			$this->actAs($this->eUserAdmin);
		}

	}

	private function getUrl(Course $eCourse): string {
		return 'formation/'.$eCourse['id'].'/questionnaire';
	}

	private function getPath(): string {
		return 'reseau/'.\structure\CommunityLib::getByStructure($this->eStructureNetwork)['fqn'];
	}

}
?>
