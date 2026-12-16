<?php
namespace learning;

/**
 * Les réponses aux questions d'inscription, sur une inscription à une date (`DateEnrollment`) ou à
 * une formation en ligne (`Enrollment`). Elles se construisent avec l'inscription
 * (`buildByQuestions()`, par la pseudo-propriété `answers`), et s'écrivent dans sa transaction.
 */
class EnrollmentAnswerLib extends EnrollmentAnswerCrud {

	/**
	 * Une réponse par question posée, lue par le serveur et jamais d'après les clés postées : un
	 * index forgé ne désigne aucune question. Le champ de chaque question se nomme `value[<question>]`
	 * (`buildIndex()`), et une réponse facultative laissée vide ne s'écrit pas.
	 */
	public static function buildByQuestions(\Collection $cEnrollmentQuestion, array $input): \Collection {

		$values = $input['value'] ?? [];

		if(is_array($values) === FALSE) {
			$values = [];
		}

		$cEnrollmentAnswer = new \Collection();

		foreach($cEnrollmentQuestion as $eEnrollmentQuestion) {

			$value = $values[$eEnrollmentQuestion['id']] ?? NULL;

			if(
				$eEnrollmentQuestion['required'] === FALSE and
				($value === NULL or $value === '' or $value === [])
			) {
				continue;
			}

			$eEnrollmentAnswer = new EnrollmentAnswer([
				'question' => $eEnrollmentQuestion,
				'label' => $eEnrollmentQuestion['label'],
			]);

			$eEnrollmentAnswer->buildIndex(['value'], ['value' => $values], $eEnrollmentQuestion['id']);

			$cEnrollmentAnswer[$eEnrollmentQuestion['id']] = $eEnrollmentAnswer;

		}

		return $cEnrollmentAnswer;

	}

	public static function existsByQuestion(EnrollmentQuestion $eEnrollmentQuestion): bool {

		return EnrollmentAnswer::model()
			->whereQuestion($eEnrollmentQuestion)
			->exists();

	}

	/**
	 * Les réponses d'une inscription à une date, dans l'ordre où elles ont été données.
	 */
	public static function getByDateEnrollment(DateEnrollment $eDateEnrollment): \Collection {

		return EnrollmentAnswer::model()
			->select(EnrollmentAnswer::getSelection() + [
				'question' => ['type']
			])
			->whereDateEnrollment($eDateEnrollment)
			->sort(['id' => SORT_ASC])
			->getCollection(index: 'question');

	}

	/**
	 * Pose sur chaque inscription ses réponses (`cEnrollmentAnswer`), indexées par question, en une
	 * requête pour toute la liste.
	 */
	public static function fillByDateEnrollments(\Collection $cDateEnrollment): void {

		self::fill($cDateEnrollment, 'dateEnrollment');

	}

	public static function fillByEnrollments(\Collection $cEnrollment): void {

		self::fill($cEnrollment, 'enrollment');

	}

	private static function fill(\Collection $c, string $property): void {

		$cEnrollmentAnswer = $c->empty() ? new \Collection() : EnrollmentAnswer::model()
			->select(['question' => ['type'], 'dateEnrollment', 'enrollment', 'label', 'value'])
			->where($property, 'IN', $c->getIds())
			->getCollection(index: [$property, 'question']);

		foreach($c as $e) {
			$e['cEnrollmentAnswer'] = $cEnrollmentAnswer->offsetExists($e['id']) ? $cEnrollmentAnswer[$e['id']] : new \Collection();
		}

	}

	/**
	 * Les ids des questions répondues parmi les réponses posées par `fill*()`.
	 */
	public static function getQuestionsAnswered(\Collection $c): array {

		$questions = [];

		foreach($c as $e) {
			$questions = array_merge($questions, $e['cEnrollmentAnswer']->getKeys());
		}

		return array_values(array_unique($questions));

	}

	/**
	 * Les réponses d'une inscription à une date, écrites dans la transaction de son écriture. Une
	 * ligne rouverte remplace celles de son inscription précédente : elles répondaient aux questions
	 * d'alors.
	 */
	public static function createByDateEnrollment(DateEnrollment $eDateEnrollment, \Collection $cEnrollmentAnswer): void {

		self::deleteByDateEnrollment($eDateEnrollment);

		foreach($cEnrollmentAnswer as $eEnrollmentAnswer) {

			$eEnrollmentAnswer['dateEnrollment'] = $eDateEnrollment;
			$eEnrollmentAnswer['enrollment'] = new Enrollment();

			self::create($eEnrollmentAnswer);

		}

	}

	public static function createByEnrollment(Enrollment $eEnrollment, \Collection $cEnrollmentAnswer): void {

		self::deleteByEnrollment($eEnrollment);

		foreach($cEnrollmentAnswer as $eEnrollmentAnswer) {

			$eEnrollmentAnswer['dateEnrollment'] = new DateEnrollment();
			$eEnrollmentAnswer['enrollment'] = $eEnrollment;

			self::create($eEnrollmentAnswer);

		}

	}

	/**
	 * Au rattachement d'une ligne sans compte à la ligne du compte sur la même date
	 * (`DateEnrollmentLib::attachByUser()`) : la ligne gardée garde ses réponses, et reçoit celles de
	 * la ligne écartée aux questions qu'elle n'a pas, sans heurter `UNIQUE [dateEnrollment, question]`.
	 * Le reste part avec la ligne écartée.
	 */
	public static function moveDateEnrollment(DateEnrollment $eDateEnrollmentFrom, DateEnrollment $eDateEnrollmentTo): void {

		$questionsKept = EnrollmentAnswer::model()
			->whereDateEnrollment($eDateEnrollmentTo)
			->getColumn('question')
			->getIds();

		$cEnrollmentAnswer = EnrollmentAnswer::model()
			->select(['id', 'question'])
			->whereDateEnrollment($eDateEnrollmentFrom)
			->getCollection();

		foreach($cEnrollmentAnswer as $eEnrollmentAnswer) {

			if(in_array($eEnrollmentAnswer['question']['id'], $questionsKept)) {
				self::delete($eEnrollmentAnswer);
			} else {
				$eEnrollmentAnswer['dateEnrollment'] = $eDateEnrollmentTo;
				self::update($eEnrollmentAnswer, ['dateEnrollment']);
			}

		}

	}

	public static function deleteByDateEnrollment(DateEnrollment $eDateEnrollment): void {

		$cEnrollmentAnswer = EnrollmentAnswer::model()
			->select('id')
			->whereDateEnrollment($eDateEnrollment)
			->getCollection();

		foreach($cEnrollmentAnswer as $eEnrollmentAnswer) {
			self::delete($eEnrollmentAnswer);
		}

	}

	public static function deleteByEnrollment(Enrollment $eEnrollment): void {

		$cEnrollmentAnswer = EnrollmentAnswer::model()
			->select('id')
			->whereEnrollment($eEnrollment)
			->getCollection();

		foreach($cEnrollmentAnswer as $eEnrollmentAnswer) {
			self::delete($eEnrollmentAnswer);
		}

	}

	public static function deleteByQuestion(EnrollmentQuestion $eEnrollmentQuestion): void {

		$cEnrollmentAnswer = EnrollmentAnswer::model()
			->select('id')
			->whereQuestion($eEnrollmentQuestion)
			->getCollection();

		foreach($cEnrollmentAnswer as $eEnrollmentAnswer) {
			self::delete($eEnrollmentAnswer);
		}

	}

}
?>
