<?php
new AdaptativeView('/ferme/{id}/bilan', function($data, AmapTemplate $t) {

	$t->title = s("Le bilan de l'année de {value}", $data->eStructure['name']);

	$t->nav = 'amap-distribution';
	$t->subNav = 'distribution';

	$uiReview = new \amap\ReviewUi();

	$t->mainTitle = $uiReview->getHeader($data->eStructure, $data->review, level: $t->getTitleLevel());

	echo $uiReview->getScreen($data->review);

});

new HtmlView('getPdf', function($data, PdfTemplate $t) {

	$t->title = \amap\ReviewUi::getPdfFilename($data->startAt, $data->endAt);

	echo new \amap\ReviewUi()->getPdf($data->eStructure, $data->review);

});

new AdaptativeView('period', function($data, PanelTemplate $t) {
	return new \amap\ReviewUi()->getPeriod($data->e, $data->startAt, $data->endAt);
});

new JsonView('doPeriod', function($data, AjaxTemplate $t) {
	$t->ajaxRedirect(\amap\ReviewUi::url($data->e, $data->startAt, $data->endAt), purgeLayers: TRUE);
});
?>
