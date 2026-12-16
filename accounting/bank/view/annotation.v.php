<?php
new JsonView('row', function($data, AjaxTemplate $t) {

	bankAnnotationOutputRow($t, $data->eCashflow, $data->editable, $data->open);

});

new JsonView('create', function($data, AjaxTemplate $t) {

	bankAnnotationOutputRow($t, $data->eCashflow, $data->editable, $data->open, eAnnotationNew: $data->e);
	$t->js()->closeDropdowns();
	$t->js()->eval('BankAnnotation.closeOthers('.$data->eCashflow['id'].')');

});

new JsonView('doCreate', function($data, AjaxTemplate $t) {

	bankAnnotationOutputRow($t, $data->eCashflow, $data->editable, $data->open, created: TRUE);

});

new JsonView('update', function($data, AjaxTemplate $t) {

	bankAnnotationOutputRow($t, $data->eCashflow, $data->editable, $data->open, eAnnotationEditing: $data->e);
	$t->js()->eval('BankAnnotation.closeOthers('.$data->eCashflow['id'].')');

});

new JsonView('doUpdate', function($data, AjaxTemplate $t) {

	bankAnnotationOutputRow($t, $data->eCashflow, $data->editable, $data->open);

});

new JsonView('doDelete', function($data, AjaxTemplate $t) {

	bankAnnotationOutputRow($t, $data->eCashflow, $data->editable, $data->open);

});

/**
 * Le bloc sous le libellé et le repère, communs à tous les gestes. La première annotation d'une ligne
 * fait naître son repère, la dernière supprimée le retire, les autres gestes le renumérotent ou
 * changent le sens de son lien. L'entrée « Annoter » de la roue suit l'état ouvert, sauf pendant
 * l'ajout qu'elle a ouvert (`AnnotationUi::getAction()`).
 */
function bankAnnotationOutputRow(AjaxTemplate $t, \bank\Cashflow $eCashflow, bool $editable, bool $open, \bank\Annotation $eAnnotationEditing = new \bank\Annotation(), \bank\Annotation $eAnnotationNew = new \bank\Annotation(), bool $created = FALSE): void {

	$ui = new \bank\AnnotationUi();

	$t->qs('#bank-annotation-cashflow-'.$eCashflow['id'])->outerHtml($ui->getRow($eCashflow, $editable, $open, $eAnnotationEditing, $eAnnotationNew));

	if($eAnnotationNew->empty()) {
		$t->qs('#bank-annotation-action-'.$eCashflow['id'])->outerHtml($ui->getAction($eCashflow, $open));
	}

	if($eCashflow['nAnnotation'] === 0) {
		$t->qs('#bank-annotation-marker-'.$eCashflow['id'])->remove();
	} else if($created and $eCashflow['nAnnotation'] === 1) {
		$t->qs('#cashflow-item-details-'.$eCashflow['id'])->insertAdjacentHtml('beforeend', $ui->getMarker($eCashflow, $editable, $open));
	} else {
		$t->qs('#bank-annotation-marker-'.$eCashflow['id'])->outerHtml($ui->getMarker($eCashflow, $editable, $open));
	}

}
?>
