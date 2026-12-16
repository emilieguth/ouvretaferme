<?php
namespace learning;

/**
 * Les réponses au questionnaire de satisfaction d'une date, une par personne qui l'a reçu, qui ne la
 * nomment pas.
 */
class SurveyResponseLib extends SurveyResponseCrud {

	/**
	 * Écrit la réponse de la ligne `eDateEnrollment` et ses réponses aux questions (`cSurveyAnswer`),
	 * puis retient sur la ligne qu'elle a répondu. La ligne se relit sous verrou dans la transaction :
	 * deux envois du même formulaire, ou un envoi au moment de la fermeture, ne passent qu'une fois la
	 * porte que la page a lue avant (`DateEnrollment::acceptAnswerSurvey()`).
	 *
	 * La réponse ne porte que sa date, ni la ligne ni l'heure : c'est ce qui la rend anonyme.
	 */
	public static function create(SurveyResponse $e): void {

		$e->expects(['eDateEnrollment', 'cSurveyAnswer']);

		SurveyResponse::model()->beginTransaction();

			$eDateEnrollment = DateEnrollment::model()
				->select(['id', 'surveyMailedAt', 'surveyAnswered', 'date' => ['surveyMailedAt']])
				->whereId($e['eDateEnrollment'])
				->option('for-update')
				->get();

			// Rien n'est encore écrit : la transaction se clôt sans rien défaire, un rollBack() défaisant
			// aussi celle de l'appelant.
			if($eDateEnrollment->acceptAnswerSurvey() === FALSE) {

				SurveyResponse::model()->commit();

				DateEnrollment::fail($eDateEnrollment['surveyAnswered'] ? 'surveyAnswered' : 'surveyClosed');
				return;

			}

			$e['date'] = $eDateEnrollment['date'];

			parent::create($e);

			foreach($e['cSurveyAnswer'] as $eSurveyAnswer) {

				$eSurveyAnswer['response'] = $e;

				SurveyAnswerLib::create($eSurveyAnswer);

			}

			$eDateEnrollment['surveyAnswered'] = TRUE;

			DateEnrollmentLib::update($eDateEnrollment, ['surveyAnswered']);

		SurveyResponse::model()->commit();

	}

	/**
	 * Pose sur chaque date le nombre de personnes qui ont reçu le questionnaire (`surveyMailed`) et
	 * le nombre de réponses (`surveyResponses`), qui décide si elles se montrent
	 * (`Date::hasSurveyResults()`).
	 */
	public static function fillCounts(\Collection $cDate): void {

		if($cDate->empty()) {
			return;
		}

		$cSurveyResponseCount = SurveyResponse::model()
			->select([
				'date',
				'count' => new \Sql('COUNT(*)', 'int')
			])
			->whereDate('IN', $cDate)
			->group('date')
			->getCollection(index: 'date');

		$cDateEnrollmentCount = DateEnrollment::model()
			->select([
				'date',
				'count' => new \Sql('COUNT(*)', 'int')
			])
			->whereDate('IN', $cDate)
			->whereSurveyMailedAt('!=', NULL)
			->group('date')
			->getCollection(index: 'date');

		foreach($cDate as $eDate) {
			$eDate['surveyResponses'] = $cSurveyResponseCount->offsetExists($eDate['id']) ? $cSurveyResponseCount[$eDate['id']]['count'] : 0;
			$eDate['surveyMailed'] = $cDateEnrollmentCount->offsetExists($eDate['id']) ? $cDateEnrollmentCount[$eDate['id']]['count'] : 0;
		}

	}

	/**
	 * Les dates de la formation dont le questionnaire est parti, la plus récente en tête, avec leurs
	 * comptes (`fillCounts()`).
	 */
	public static function getDatesByCourse(Course $eCourse): \Collection {

		$cDate = Date::model()
			->select(Date::getSelectionWithoutCourse())
			->whereCourse($eCourse)
			->whereSurveyMailedAt('!=', NULL)
			->sort(['startAt' => SORT_DESC, 'id' => SORT_DESC])
			->getCollection(index: 'id')
			->setColumn('course', $eCourse);

		self::fillCounts($cDate);

		return $cDate;

	}

	/**
	 * Les personnes qui ont reçu le questionnaire des dates `$cDate` et leurs réponses, posées par
	 * `fillCounts()`. La part des réponses manque quand le questionnaire n'est parti à personne.
	 *
	 * @return array{mailed: int, responses: int, percent: ?int}
	 */
	public static function getFigures(\Collection $cDate): array {

		$mailed = $cDate->sum('surveyMailed');
		$responses = $cDate->sum('surveyResponses');

		return [
			'mailed' => $mailed,
			'responses' => $responses,
			'percent' => ($mailed === 0) ? NULL : (int)round(100 * $responses / $mailed)
		];

	}

	/**
	 * Les réponses des dates `$cDate`, qui ont toutes assez de réponses pour se montrer
	 * (`Date::hasSurveyResults()`), question par question. Une question se reconnaît d'une date à
	 * l'autre par celle d'où vient sa copie (`SurveyQuestion::question`) : la copie de la date la plus
	 * récente donne le libellé, l'ordre et les bouts, et un choix retiré depuis garde sa rangée.
	 *
	 * Chaque question rend son nombre de réponses (`answers`), et selon son type :
	 * - une échelle, ses rangées de 1 à 5 et la part des 4 ou 5 (`positive`, `positivePercent`) ;
	 * - un choix, une rangée par choix, `Autre` à la fin, et ce qui a été précisé (`others`) ; la part
	 *   d'un choix multiple se rapporte aux personnes qui ont répondu, d'où un total au-delà de 100 % ;
	 * - une réponse libre ou longue, ses réponses (`texts`), les plus récentes en tête.
	 *
	 * `responses` porte l'export : une ligne par réponse au questionnaire, sa date, et la réponse
	 * en clair à chaque question.
	 *
	 * @return array{questions: array<int, array>, responses: array<int, array>}
	 */
	public static function getResults(\Collection $cDate): array {

		if($cDate->empty()) {
			return ['questions' => [], 'responses' => []];
		}

		$cSurveyQuestion = SurveyQuestion::model()
			->select(SurveyQuestion::getSelection())
			->whereDate('IN', $cDate)
			->sort(['position' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(index: 'id');

		$questions = [];
		$keys = [];
		$dates = [];

		// Les dates dans l'ordre de `$cDate`, la plus récente d'abord : sa copie ouvre chaque question.
		foreach($cDate as $eDate) {

			$dates[$eDate['id']] = $eDate;

			foreach($cSurveyQuestion as $eSurveyQuestion) {

				if($eSurveyQuestion['date']->is($eDate) === FALSE) {
					continue;
				}

				$key = $eSurveyQuestion['question']['id'];
				$keys[$eSurveyQuestion['id']] = $key;

				if(array_key_exists($key, $questions) === FALSE) {
					$questions[$key] = [
						'eSurveyQuestion' => $eSurveyQuestion,
						'answers' => 0,
						'values' => [],
						'other' => 0,
						'others' => [],
						'texts' => []
					];
				}

				if($eSurveyQuestion['type'] === SurveyQuestion::SCALE) {
					$questions[$key]['values'] += array_fill_keys(range(1, 5), 0);
				}

				if($eSurveyQuestion['choices'] !== NULL) {
					$questions[$key]['values'] += array_fill_keys($eSurveyQuestion['choices'], 0);
				}

			}

		}

		$cSurveyAnswer = SurveyAnswer::model()
			->select(['response', 'question', 'value', 'other'])
			->whereQuestion('IN', $cSurveyQuestion)
			->sort(['response' => SORT_DESC, 'id' => SORT_ASC])
			->getCollection();

		$responses = [];

		foreach($cSurveyAnswer as $eSurveyAnswer) {

			$eSurveyQuestion = $cSurveyQuestion[$eSurveyAnswer['question']['id']];
			$eDate = $dates[$eSurveyQuestion['date']['id']];
			$key = $keys[$eSurveyQuestion['id']];
			$value = $eSurveyAnswer['value'];

			$questions[$key]['answers']++;

			$responses[$eSurveyAnswer['response']['id']] ??= ['eDate' => $eDate, 'values' => []];

			switch($eSurveyQuestion['type']) {

				case SurveyQuestion::SCALE :
					$questions[$key]['values'][(int)$value]++;
					break;

				case SurveyQuestion::SINGLE :
				case SurveyQuestion::MULTIPLE :

					if($value === SurveyAnswer::OTHER) {
						$questions[$key]['other']++;
						$questions[$key]['others'][] = ['value' => $eSurveyAnswer['other'], 'eDate' => $eDate];
						break;
					}

					foreach(explode(SurveyAnswer::SEPARATOR, $value) as $choice) {
						$questions[$key]['values'][$choice]++;
					}
					break;

				case SurveyQuestion::TEXT :
				case SurveyQuestion::LONG :
					$questions[$key]['texts'][] = ['value' => $value, 'eDate' => $eDate];
					break;

			}

			$responses[$eSurveyAnswer['response']['id']]['values'][$key] = [
				'value' => $value,
				'other' => $eSurveyAnswer['other']
			];

		}

		foreach($questions as $key => $question) {

			$answers = $question['answers'];
			$percent = fn(int $count): int => ($answers === 0) ? 0 : (int)round(100 * $count / $answers);

			$rows = [];

			foreach($question['values'] as $label => $count) {
				$rows[] = ['label' => (string)$label, 'count' => $count, 'percent' => $percent($count)];
			}

			$questions[$key]['rows'] = $rows;
			$questions[$key]['otherPercent'] = $percent($question['other']);

			if($question['eSurveyQuestion']['type'] === SurveyQuestion::SCALE) {
				$questions[$key]['positive'] = $question['values'][4] + $question['values'][5];
				$questions[$key]['positivePercent'] = $percent($questions[$key]['positive']);
			}

		}

		return [
			'questions' => $questions,
			'responses' => $responses
		];

	}

	/**
	 * Le tableau de tout le réseau : une ligne par formation qui peut envoyer un questionnaire
	 * (`Course::acceptSurvey()`), avec ses dates questionnées, les personnes qui l'ont reçu et leurs
	 * réponses, puis la part des 4 ou 5 aux deux questions communes du réseau (`EnrollmentQuestion::summary`).
	 * Seules comptent les dates qui ont assez de réponses pour se montrer, envois compris : sinon une
	 * date sous le seuil se lirait par différence. Une question remplacée par une formation ne compte
	 * pas, sa copie ne venant pas de celle du réseau.
	 *
	 * @return array{courses: array<int, array>, courseResults: int, dates: int, figures: array}
	 */
	public static function getByCommunity(\structure\Structure $eStructureCommunity): array {

		$cCourse = CourseLib::getByCommunity($eStructureCommunity)
			->find(fn(Course $eCourse) => $eCourse->acceptSurvey());

		$cDate = $cCourse->empty() ? new \Collection() : Date::model()
			->select(Date::getSelectionWithoutCourse() + ['course'])
			->whereCourse('IN', $cCourse)
			->whereSurveyMailedAt('!=', NULL)
			->getCollection(index: 'id');

		self::fillCounts($cDate);

		$cDateResults = $cDate->find(fn(Date $eDate) => $eDate->hasSurveyResults());

		$cEnrollmentQuestion = EnrollmentQuestion::model()
			->select(['id', 'summary'])
			->whereCommunity($eStructureCommunity)
			->whereCourse(NULL)
			->whereKind(EnrollmentQuestion::SURVEY)
			->whereSummary('!=', NULL)
			->getCollection(index: 'id');

		$cSurveyQuestion = ($cDateResults->empty() or $cEnrollmentQuestion->empty()) ? new \Collection() : SurveyQuestion::model()
			->select(['id', 'date', 'question'])
			->whereDate('IN', $cDateResults)
			->whereQuestion('IN', $cEnrollmentQuestion)
			->whereType(SurveyQuestion::SCALE)
			->getCollection(index: 'id');

		$cSurveyAnswerCount = $cSurveyQuestion->empty() ? new \Collection() : SurveyAnswer::model()
			->select([
				'question',
				'answers' => new \Sql('COUNT(*)', 'int'),
				'positive' => new \Sql('COUNT(IF(value IN ("4", "5"), 1, NULL))', 'int')
			])
			->whereQuestion('IN', $cSurveyQuestion)
			->group('question')
			->getCollection();

		$courses = [];

		foreach($cCourse as $eCourse) {
			$courses[$eCourse['id']] = [
				'eCourse' => $eCourse,
				'surveyed' => FALSE,
				'dates' => 0,
				'mailed' => 0,
				'responses' => 0,
				EnrollmentQuestion::SATISFACTION => ['answers' => 0, 'positive' => 0],
				EnrollmentQuestion::RECOMMENDATION => ['answers' => 0, 'positive' => 0]
			];
		}

		foreach($cDate as $eDate) {
			$courses[$eDate['course']['id']]['surveyed'] = TRUE;
		}

		foreach($cDateResults as $eDate) {
			$courses[$eDate['course']['id']]['dates']++;
			$courses[$eDate['course']['id']]['mailed'] += $eDate['surveyMailed'];
			$courses[$eDate['course']['id']]['responses'] += $eDate['surveyResponses'];
		}

		foreach($cSurveyAnswerCount as $eSurveyAnswerCount) {

			$eSurveyQuestion = $cSurveyQuestion[$eSurveyAnswerCount['question']['id']];
			$summary = $cEnrollmentQuestion[$eSurveyQuestion['question']['id']]['summary'];
			$course = $cDateResults[$eSurveyQuestion['date']['id']]['course']['id'];

			$courses[$course][$summary]['answers'] += $eSurveyAnswerCount['answers'];
			$courses[$course][$summary]['positive'] += $eSurveyAnswerCount['positive'];

		}

		foreach($courses as $course => $line) {
			foreach([EnrollmentQuestion::SATISFACTION, EnrollmentQuestion::RECOMMENDATION] as $summary) {
				$courses[$course][$summary]['percent'] = ($line[$summary]['answers'] === 0) ? NULL : (int)round(100 * $line[$summary]['positive'] / $line[$summary]['answers']);
			}
		}

		// Les formations questionnées en tête : les autres n'ont rien à lire.
		uasort($courses, fn(array $line1, array $line2) => $line2['surveyed'] <=> $line1['surveyed']);

		return [
			'courses' => $courses,
			'courseResults' => count(array_filter($courses, fn(array $line) => $line['dates'] > 0)),
			'dates' => $cDateResults->count(),
			'figures' => self::getFigures($cDateResults)
		];

	}

}
?>
