<?php
new AdaptativeView('create', function($data, PanelTemplate $t) {

	if($data->e['eDateSource']->empty()) {
		return new \learning\DateUi()->create($data->e);
	} else {
		return new \learning\DateUi()->duplicate($data->e);
	}

});

new AdaptativeView('update', function($data, PanelTemplate $t) {

	return new \learning\DateUi()->update($data->e, $data->origin);

});

new AdaptativeView('updateSupervisor', function($data, PanelTemplate $t) {

	return new \learning\DateUi()->updateSupervisor($data->e);

});

new AdaptativeView('updateLink', function($data, PanelTemplate $t) {

	return new \learning\DateUi()->updateLink($data->e);

});

new AdaptativeView('cancel', function($data, PanelTemplate $t) {

	return new \learning\DateUi()->cancel($data->e, $data->mail, $data->origin);

});

new AdaptativeView('openQuiz', function($data, PanelTemplate $t) {

	return new \learning\DateUi()->openQuiz($data->e, $data->mail, $data->origin);

});

new AdaptativeView('sendSurvey', function($data, PanelTemplate $t) {

	return new \learning\DateUi()->sendSurvey($data->e, $data->mail, $data->origin);

});

new AdaptativeView('sendLink', function($data, PanelTemplate $t) {

	return new \learning\DateUi()->sendLink($data->e, $data->mail, $data->origin);

});

new AdaptativeView('sendAttestations', function($data, PanelTemplate $t) {

	return new \learning\DateUi()->sendAttestations($data->e, $data->mail, $data->origin);

});

new AdaptativeView('sendClosing', function($data, PanelTemplate $t) {

	return new \learning\DateCertificateUi()->getPanel($data->e, $data->mail, $data->origin);

});

new JsonView('doUploadCertificates', function($data, AjaxTemplate $t) {

	$ui = new \learning\DateCertificateUi();

	$t->qs('#learning-date-closing-file')->outerHtml($ui->getFile($data->e));
	$t->qs('#learning-date-closing-pages')->outerHtml($ui->getPages($data->e));
	$t->qs('#learning-date-closing-submit')->outerHtml($ui->getSubmit($data->e));

});

new JsonView('doClosingPreview', function($data, AjaxTemplate $t) {

	$t->qs('#learning-date-closing-mail')->outerHtml(new \learning\DateCertificateUi()->getMail($data->e, $data->mail));

});

new JsonView('doTestMail', function($data, AjaxTemplate $t) {

	$t->js()->success('learning', 'DateEnrollment::tested', ['email' => $data->email]);

});

new JsonView('doUpdateEnrollmentPaused', function($data, AjaxTemplate $t) {

	$t->qs('#learning-date-title-'.$data->e['id'])->innerHtml(new \learning\DateUi()->getEditionTitle($data->e));
	$t->qs('#learning-date-figures-'.$data->e['id'])->outerHtml(new \learning\DateUi()->getEditionFigures($data->e));
	$t->qs('#learning-date-gear-'.$data->e['id'])->outerHtml(new \learning\DateUi()->getGear($data->e));

	$t->js()->success('learning', $data->e['enrollmentPaused'] ? 'Date::enrollmentPaused' : 'Date::enrollmentResumed');

});

// La durée d'une date finie changée sur place : le tableau des places et la durée de la fiche.
new JsonView('minutes', function($data, AjaxTemplate $t) {

	$ui = new \learning\DateEnrollmentUi();

	$t->qs('#learning-date-places')->outerHtml($ui->getPlaces($data->e, $data->cDateEnrollment));
	$t->qs('#learning-date-record-list .util-quick[post-property="minutes"]')->outerHtml($ui->getDuration($data->e));

});

// « Je l'anime » refusé, d'ordinaire parce qu'un autre formateur a pris la date entre-temps : la date
// quitte les dates à prendre, la section disparaît s'il n'en reste aucune, et le refus s'affiche.
new JsonView('doAnimate', function($data, AjaxTemplate $t) {

	$t->qs('#learning-mine-animate')->outerHtml(new \learning\DateUi()->getAnimateList($data->cDateAnimable));
	$t->js()->errors($data->fw);

});
?>
