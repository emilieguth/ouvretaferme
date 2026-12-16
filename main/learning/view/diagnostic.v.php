<?php
/**
 * Le diagnostic de positionnement d'un réseau, dans le gabarit de la page publique de ses formations
 * (`learningPublicTemplate()`), jamais intégré au site du réseau : il se fait connecté.
 */
function learningDiagnosticTemplate(BaseTemplate $t, \structure\Structure $eStructureCommunity, \structure\Community $eCommunity): \learning\DatePublicUi {

	$t->mainContainer = FALSE;
	$t->header = '';
	$t->template .= ' presentation learning-public';
	$t->title = s("Diagnostic de positionnement de {value}", $eStructureCommunity['name']);

	return new \learning\DatePublicUi($eStructureCommunity, $eCommunity, FALSE);

}

new AdaptativeView('/reseau/{fqn}/diagnostic', function($data, BaseTemplate $t) {

	$publicUi = learningDiagnosticTemplate($t, $data->eStructureCommunity, $data->eCommunity);
	$ui = new \learning\DiagnosticUi($data->eStructureCommunity, $data->eCommunity);

	if($data->step === NULL) {
		$h = $ui->getHome($data->cCourse, $data->eUser->notEmpty(), \learning\DiagnosticUi::url($data->eCommunity).'?step=Q1');
	} else {
		$h = $ui->getStep($data->e, $data->step);
	}

	// Le bandeau du réseau reste sur chaque étape et sur le résultat : la personne fait le diagnostic
	// de ce réseau, et le bandeau le lui dit d'un écran à l'autre (décidé le 2026-12-13).
	echo $publicUi->getPage($h);

});

/**
 * L'étape suivante ou précédente remplace l'écran du diagnostic, sans quitter la page : les réponses
 * voyagent dans le formulaire.
 */
new JsonView('/reseau/{fqn}/diagnostic/:doStep', function($data, AjaxTemplate $t) {

	$ui = new \learning\DiagnosticUi($data->eStructureCommunity, $data->eCommunity);

	$t->qs('#learning-diagnostic')->outerHtml($ui->getStep($data->e, $data->step));
	$t->qs('#learning-diagnostic')->scrollTo('start', 'smooth');

});

new AdaptativeView('/reseau/{fqn}/diagnostic/resultat', function($data, BaseTemplate $t) {

	$publicUi = learningDiagnosticTemplate($t, $data->eStructureCommunity, $data->eCommunity);
	$ui = new \learning\DiagnosticUi($data->eStructureCommunity, $data->eCommunity);

	echo $publicUi->getPage($ui->getResult($data->e, $data->eCourse, $data->cDate));

});

new AdaptativeView('/reseau/{fqn}/diagnostic/echange', function($data, PanelTemplate $t) {

	return new \learning\DiagnosticUi($data->eStructureCommunity, $data->eCommunity)->getCall($data->e, $data->eUser);

});
?>
