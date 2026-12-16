<?php
namespace learning;

/**
 * Les questions du réseau qu'une formation ne pose pas. Elles s'écrivent toutes ensemble, depuis le
 * panneau des questions de la formation (`synchronizeByCourse()`).
 */
class EnrollmentQuestionExclusionLib extends EnrollmentQuestionExclusionCrud {

	/**
	 * Les ids des questions qu'une formation écarte.
	 */
	public static function getQuestionsByCourse(Course $eCourse): array {

		return EnrollmentQuestionExclusion::model()
			->whereCourse($eCourse)
			->getColumn('question')
			->getIds();

	}

	/**
	 * Aligne les exclusions d'une formation dans un usage sur les questions du réseau que le panneau a
	 * laissées cochées (`$questionsPosed`). Seules les questions actives du réseau de la formation dans
	 * cet usage s'écartent : un id d'une autre portée, posté à la main, ne s'écrit pas, et les
	 * exclusions de l'autre usage, qu'un autre panneau écrit, ne se lisent pas.
	 */
	public static function synchronizeByCourse(Course $eCourse, string $kind, array $questionsPosed): void {

		$eCourse->expects(['community']);

		$questionsNetwork = EnrollmentQuestionLib::getByCommunity($eCourse['community'], $kind)->getIds();
		$questionsExcluded = array_values(array_diff($questionsNetwork, $questionsPosed));

		EnrollmentQuestionExclusion::model()->beginTransaction();

			$cEnrollmentQuestionExclusion = EnrollmentQuestionExclusion::model()
				->select(['id', 'question'])
				->whereCourse($eCourse)
				->whereQuestion('IN', new EnrollmentQuestionModel()
					->select('id')
					->whereCommunity($eCourse['community'])
					->whereKind($kind)
					->getSql())
				->getCollection();

			foreach($cEnrollmentQuestionExclusion as $eEnrollmentQuestionExclusion) {

				$question = $eEnrollmentQuestionExclusion['question']['id'];

				if(in_array($question, $questionsExcluded)) {
					array_delete($questionsExcluded, $question);
				} else {
					self::delete($eEnrollmentQuestionExclusion);
				}

			}

			foreach($questionsExcluded as $question) {

				self::create(new EnrollmentQuestionExclusion([
					'question' => new EnrollmentQuestion(['id' => $question]),
					'course' => $eCourse,
				]));

			}

		EnrollmentQuestionExclusion::model()->commit();

	}

	public static function deleteByCourse(Course $eCourse): void {

		$cEnrollmentQuestionExclusion = EnrollmentQuestionExclusion::model()
			->select('id')
			->whereCourse($eCourse)
			->getCollection();

		foreach($cEnrollmentQuestionExclusion as $eEnrollmentQuestionExclusion) {
			self::delete($eEnrollmentQuestionExclusion);
		}

	}

}
?>
