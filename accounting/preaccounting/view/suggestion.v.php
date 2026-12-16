<?php
new AdaptativeView('/@/preaccounting/suggestion:reconciliate', function($data, PanelTemplate $t) {
	return new \preaccounting\ReconciliateUi()->reconciliate($data->eStructure, $data->cSuggestion, $data->cSuggestionProof);
});

new JsonView('doUpdatePaymentMethod', function($data, AjaxTemplate $t) {
	$t->js()->success('preaccounting', 'Suggestion::paymentMethod.updated');
});
