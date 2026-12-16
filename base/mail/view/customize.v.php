<?php
new AdaptativeView('create', function($data, PanelTemplate $t) {

	if($data->e->isSelling()) {
		return new \mail\CustomizeUi()->create($data->eCustomizeExisting, $data->eSaleExample);
	} else {
		return new \mail\CustomizeUi()->createDeclared($data->eCustomizeExisting, $data->customizeUi, $data->eElementExample, $data->customizeMail, $data->customizeLabel, $data->example);
	}

});

new JsonView('doPreview', function($data, AjaxTemplate $t) {

	if($data->e->isSelling()) {
		$preview = new \mail\CustomizeUi()->getPreview($data->e, \mail\CustomizeUi::getSellingMail($data->e, $data->eSaleExample));
	} else {
		$preview = new \mail\CustomizeUi()->getPreview($data->e, \mail\CustomizeUi::getDeclaredMail($data->e, $data->customizeUi, $data->eElementExample, $data->customizeMail), withConfiguration: $data->customizeMail === NULL);
	}

	$t->qs('#mail-customize-preview')->outerHtml($preview);

});
?>
