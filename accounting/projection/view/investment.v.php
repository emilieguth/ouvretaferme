<?php
new AdaptativeView('create', function($data, PanelTemplate $t) {

	return new \projection\ProjectionInvestmentUi()->create($data->e);

});

new AdaptativeView('update', function($data, PanelTemplate $t) {

	return new \projection\ProjectionInvestmentUi()->update($data->e);

});

/*
 * Un investissement ne fait pas le résultat : la réponse remplace son poste et son entrée de menu, le poste
 * TVA, dont il nourrit la déclaration, et la trésorerie. La ligne des dotations ne change que lorsque sa note
 * paraît ou part.
 */
new JsonView('doCreate', function($data, AjaxTemplate $t) {

	$ui = new \projection\ProjectionUi();

	$groups = [\projection\ProjectionSetting::INVESTMENT];

	if($data->eProjection['vat']['isShown']) {
		$groups[] = \projection\ProjectionSetting::VAT;
	}

	foreach($groups as $group) {

		$t->qs('#projection-deck-'.$group)->outerHtml($ui->getGroup($data->eStructure, $data->eProjection, $group));

		$t->qs('#projection-menu-'.$group)->remove();

		if(\projection\ProjectionUi::hasGroupMenuValue($data->eProjection, $group)) {
			$t->qs('#projection-option-'.$group)->insertAdjacentHtml('beforeend', $ui->getGroupMenuValue($data->eProjection, $group));
		}

	}

	$t->qs('#projection-treasury')->outerHtml(new \projection\TreasuryUi()->getTreasury($data->eStructure, $data->eProjection));

	if($data->eProjectionLineDepreciation->notEmpty()) {
		$t->qs('#projection-line-'.\projection\ProjectionLine::DEPRECIATION)->outerHtml($ui->getLine($data->eStructure, $data->eProjection, $data->eProjectionLineDepreciation));
	}

	$t->js()->closePanel('#panel-projection-investment');
	$t->js()->success('projection', $data->success);

});
?>
