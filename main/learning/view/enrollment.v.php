<?php
new AdaptativeView('create', function($data, PanelTemplate $t) {

	return new \learning\EnrollmentUi()->create($data->e, $data->enrollFirst);

});

new JsonView('doCancelByCommunity', function($data, AjaxTemplate $t) {

	$t->qs('#learning-enrollment-requests')->outerHtml(new \learning\EnrollmentUi()->getRequests($data->e['course'], $data->cEnrollmentRequest));
	$t->js()->closePanel('#panel-learning-enrollment-cancel');
	$t->js()->success('learning', 'Enrollment::canceledByCommunity');

});

new AdaptativeView('cancelByCommunity', function($data, PanelTemplate $t) {

	return new \learning\EnrollmentUi()->cancelByCommunity($data->e, $data->mail);

});

new JsonView('doTestMail', function($data, AjaxTemplate $t) {

	$t->js()->success('learning', 'Enrollment::tested', ['email' => $data->email]);

});
?>
