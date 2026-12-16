<?php
new JsonView('doCreate', function($data, AjaxTemplate $t) {

	$t->ajaxRedirect(\loan\ReadingUi::urlForm($data->e, $data->eLoan), purgeLayers: TRUE);

});

new JsonView('doCreateFromProof', function($data, AjaxTemplate $t) {

	if($data->e->acceptCreateLoan()) {
		$t->ajaxRedirect(\loan\ReadingUi::urlCreateLoan($data->e), purgeLayers: TRUE);
	} else {
		$t->ajaxRedirect(\loan\LoanUi::url($data->e['loan']), purgeLayers: TRUE);
	}

});

new JsonView('check', function($data, AjaxTemplate $t) {

	$t->qs('#loan-reading')->remove();
	$t->qs('#loan-reading-processing')->outerHtml(new \loan\ReadingUi()->getGone($data->eLoan));

});

new JsonView('doCancel', function($data, AjaxTemplate $t) {

	$t->ajaxRedirect(\loan\ReadingUi::urlForm(new \loan\Reading(), $data->eLoan), purgeLayers: TRUE);

});
?>
