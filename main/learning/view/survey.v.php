<?php
new AdaptativeView('/formation/{id}/questionnaire', function($data, CommunityCommonTemplate $t) {

	$ui = new \learning\SurveyResponseUi();

	$t->tab = 'learning';
	$t->title = s("Questionnaire de satisfaction");
	$t->mainTitle = $ui->getCourseTitle($data->eCourse, $data->eDate, $data->cDateResults->notEmpty());
	$t->mainFilter = $ui->getDateFilter($data->eCourse, $data->cDate, $data->eDate, $data->all);

	echo $ui->getCourse($data->eCourse, $data->eDate, $data->cDateResults, $data->figures, $data->results, $data->texts);

});
?>
