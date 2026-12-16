<?php
new AdaptativeView('/mes-formations', function($data, BaseTemplate $t) {

	$t->title = s("Mes formations");
	$t->header = new \learning\CatalogUi()->getMineHead($data->hasCatalog);

	echo new \learning\CatalogUi()->getMine($data->cDateSupervised, $data->cDateAnimable, $data->cDateEnrollment, $data->ccShareSection, $data->ccCourseProposed, $data->cCourseRunning, $data->cCourseDone, $data->started, $data->cDateEnrollmentSurvey);

});
?>
