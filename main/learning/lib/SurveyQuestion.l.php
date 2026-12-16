<?php
namespace learning;

/**
 * Les copies des questions envoyées avec le questionnaire d'une date.
 */
class SurveyQuestionLib extends SurveyQuestionCrud {

	/**
	 * Le questionnaire est-il déjà parti avec cette question ? Son type est alors figé
	 * (`EnrollmentQuestionLib::fillAnswered()`).
	 */
	public static function existsByQuestion(EnrollmentQuestion $eEnrollmentQuestion): bool {

		return SurveyQuestion::model()
			->whereQuestion($eEnrollmentQuestion)
			->exists();

	}

	/**
	 * Copie sur la date, à l'envoi, les questions de son questionnaire dans leur ordre
	 * (`EnrollmentQuestionLib::getSurveyByCourse()`), choix compris : ce qui change ensuite sur
	 * les questions ne touche pas un questionnaire parti. Appelée sous la transaction de
	 * `DateLib::sendSurvey()`.
	 */
	public static function createByDate(Date $eDate, \Collection $cEnrollmentQuestion): void {

		$position = 0;

		foreach($cEnrollmentQuestion as $eEnrollmentQuestion) {

			self::create(new SurveyQuestion([
				'date' => $eDate,
				'question' => $eEnrollmentQuestion,
				'label' => $eEnrollmentQuestion['label'],
				'type' => match($eEnrollmentQuestion['type']) {
					EnrollmentQuestion::SINGLE => SurveyQuestion::SINGLE,
					EnrollmentQuestion::MULTIPLE => SurveyQuestion::MULTIPLE,
					EnrollmentQuestion::TEXT => SurveyQuestion::TEXT,
					EnrollmentQuestion::LONG => SurveyQuestion::LONG,
					EnrollmentQuestion::SCALE => SurveyQuestion::SCALE
				},
				'choices' => $eEnrollmentQuestion->hasChoices() ? array_values($eEnrollmentQuestion['cEnrollmentChoice']->getColumn('label')) : NULL,
				'scaleLow' => $eEnrollmentQuestion['scaleLow'],
				'scaleHigh' => $eEnrollmentQuestion['scaleHigh'],
				'other' => $eEnrollmentQuestion['other'],
				'required' => $eEnrollmentQuestion['required'],
				'position' => $position++
			]));

		}

	}

	/**
	 * Les questions copiées sur une date, dans leur ordre.
	 */
	public static function getByDate(Date $eDate): \Collection {

		return SurveyQuestion::model()
			->select(SurveyQuestion::getSelection())
			->whereDate($eDate)
			->sort(['position' => SORT_ASC])
			->getCollection(index: 'id');

	}

}
?>
