<?php
new AdaptativeView('create', function($data, PanelTemplate $t) {

	return new \learning\DateEnrollmentUi()->create($data->e, $data->status, $data->origin);

});

new AdaptativeView('get', function($data, PanelTemplate $t) {

	return new \learning\DateEnrollmentUi()->get($data->e);

});

new AdaptativeView('/formation/date/{id}', function($data, CommunityCommonTemplate $t) {

	$ui = new \learning\DateEnrollmentUi();

	$t->tab = 'learning';
	$t->title = s("Inscrits · {value}", $data->eCourse['name']);
	$t->mainTitle = $ui->getListTitle($data->eDate, $data->origin);
	$gear = new \learning\DateUi()->getEnrolledGear($data->eDate, $data->publicUrl);

	$t->mainFilter = $ui->getDateFilter($data->eDate, $data->cDate, $gear, $data->origin);

	echo $ui->getListRecord($data->eDate, $data->cDate, $data->cDateEnrollment, $gear);
	echo $ui->getList($data->eDate, $data->cDateEnrollment, $data->cDateSheet, $data->publicUrl);

});

new AdaptativeView('updateVivea', function($data, PanelTemplate $t) {

	return new \learning\DateEnrollmentUi()->updateVivea($data->e, $data->origin);

});

new AdaptativeView('updatePersonal', function($data, PanelTemplate $t) {

	return new \learning\DateEnrollmentUi()->updatePersonal($data->e);

});

new AdaptativeView('updateLevel', function($data, PanelTemplate $t) {

	return new \learning\DateEnrollmentUi()->updateLevel($data->e);

});

new AdaptativeView('updatePrice', function($data, PanelTemplate $t) {

	return new \learning\DateEnrollmentUi()->updatePrice($data->e);

});

new AdaptativeView('createByCommunity', function($data, PanelTemplate $t) {

	return new \learning\DateEnrollmentUi()->createByCommunity($data->e, $data->mail);

});

new JsonView('queryMember', function($data, AjaxTemplate $t) {

	$t->push('results', $data->cDateEnrollmentMember->makeArray(fn(\learning\DateEnrollment $e) => \learning\DateEnrollmentUi::getMemberAutocomplete($e)));

});

new AdaptativeView('cancelByCommunity', function($data, PanelTemplate $t) {

	return new \learning\DateEnrollmentUi()->cancelByCommunity($data->e, $data->mail, $data->origin);

});

new AdaptativeView('move', function($data, PanelTemplate $t) {

	return new \learning\DateEnrollmentUi()->move($data->e, $data->cDate);

});

// Le choix d'une date, du statut VIVEA ou du prix : ce qui suit la date, seul redessiné.
new JsonView('doMovePreview', function($data, AjaxTemplate $t) {

	$t->qs('#learning-date-enrollment-move-detail')->outerHtml(new \learning\DateEnrollmentUi()->getMoveDetail(new \util\FormUi(), $data->eDateEnrollment, $data->mail));

});

// Le pointage d'une personne ou ses heures corrigées : sa ligne, la présence de la fiche, les états
// des envois qui la ferment, retirés puis remis à sa fin puisqu'une première personne pointée les fait
// paraître, et les disques d'envoi.
new JsonView('attendance', function($data, AjaxTemplate $t) {

	$ui = new \learning\DateEnrollmentUi();

	$t->qs('#learning-date-enrollment-'.$data->eDateEnrollment['id'])->outerHtml($ui->getRow($data->eDate, $data->eDateEnrollment, TRUE));
	$t->qs('#learning-date-presence')->outerHtml($ui->getPresenceValue($data->eDate));

	$t->qsa('#learning-date-record-list > li:has(#learning-date-attestation-row, #learning-date-closing-row)')->remove();

	foreach($ui->getSendItems($data->eDate) as $item) {
		$t->qs('#learning-date-record-list')->insertAdjacentHtml('beforeend', $item);
	}

	if($ui->hasAttestation($data->eDate) and $data->eDate['canWrite']) {
		$t->qs('#learning-date-attestation-send')->outerHtml($ui->getAttestationDisc($data->eDate));
	}

	if($ui->hasClosing($data->eDate)) {
		$t->qs('#learning-date-closing-send')->outerHtml($ui->getClosingDisc($data->eDate));
	}

});

// Une annulation depuis Mes formations : la seule section des inscriptions.
new JsonView('doCancelMine', function($data, AjaxTemplate $t) {

	$t->qs('#learning-mine-enrollments')->outerHtml(new \learning\DateEnrollmentUi()->getMineList($data->cDateEnrollment));
	$t->js()->success('learning', 'DateEnrollment::canceled');

});
?>
