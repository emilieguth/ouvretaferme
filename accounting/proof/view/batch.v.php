<?php
new AdaptativeView('writing', function($data, PanelTemplate $t) {

	return new \proof\BatchUi()->writing($data->ids, $data->cProof, $data->reference, $data->cPattern, $data->ePattern, $data->payers, $data->payer, $data->eThirdPartyPayer, $data->checked);

});

new AdaptativeView('correct', function($data, PanelTemplate $t) {

	return new \proof\BatchUi()->correct($data->ids, $data->cProof, $data->property, $data->value, $data->eThirdParty, $data->checked);

});

new AdaptativeView('trash', function($data, PanelTemplate $t) {

	return new \proof\BatchUi()->trash($data->ids, $data->cProof, $data->checked);

});
?>
