<?php
/**
 * Les réponses au questionnaire de satisfaction d'une formation de réseau, qui ne nomment personne.
 *
 * Qui écrit la formation lit toutes ses dates, une à une ou ensemble (`Course::canReadSurveys()`) ;
 * l'administrateur du réseau et la personne qui anime une date lisent celle-ci, une à une
 * (`Date::canReadSurvey()`). Une date ne montre ses réponses qu'à partir de
 * `Date::SURVEY_RESULTS_MIN`, et seules ces dates entrent dans « Toutes les dates » et dans l'export.
 */
new Page(function($data) {

		\user\ConnectionLib::checkLogged();

		$data->eCourse = \learning\CourseLib::getById(INPUT('id'))->validate('acceptSurvey');
		$data->eCourse['canWrite'] = $data->eCourse->canWrite();

		$data->cDate = \learning\SurveyResponseLib::getDatesByCourse($data->eCourse)
			->find(fn(\learning\Date $eDate) => $eDate->canReadSurvey());

		if($data->cDate->empty()) {
			throw new NotAllowedAction();
		}

		$data->all = $data->eCourse->canReadSurveys();

		$date = INPUT('date', '?int');

		if($date === NULL) {
			$data->eDate = $data->all ? new \learning\Date() : $data->cDate->first();
		} else {
			$data->eDate = $data->cDate[$date] ?? throw new NotExistsAction();
		}

		// Une date sous le seuil donne ses chiffres, jamais ses réponses ; toutes les dates ne
		// réunissent que celles qui ont assez de réponses, chiffres compris, pour qu'aucune ne se
		// retrouve par différence.
		$cDateShown = $data->eDate->empty() ? $data->cDate : new Collection([$data->eDate['id'] => $data->eDate]);

		$data->cDateResults = $cDateShown->find(fn(\learning\Date $eDate) => $eDate->hasSurveyResults());
		$data->figures = \learning\SurveyResponseLib::getFigures($data->eDate->empty() ? $data->cDateResults : $cDateShown);
		$data->results = \learning\SurveyResponseLib::getResults($data->cDateResults);

	})
	->get('/formation/{id}/questionnaire', function($data) {

		$data->texts = GET('texts', '?int');
		$data->eStructure = \structure\StructureLib::getById($data->eCourse['community']);

		throw new CommunityAction($data);

	})
	/**
	 * L'export des réponses que la page montre : une ligne par personne qui a répondu.
	 */
	->get('export', function($data) {

		$name = 'questionnaire-'.$data->eCourse['id'].($data->eDate->empty() ? '' : '-'.$data->eDate['id']).'.csv';

		throw new CsvAction(new \learning\SurveyResponseUi()->getExport($data->results), $name);

	});
?>
