<?php
new AdaptativeView('create', function($data, PanelTemplate $t) {

	return new \bank\BankAccountUi()->create($data->eStructure, $data->e, $data->origin, $data->eImportWaiting, $data->tosFeature);
});

new AdaptativeView('update', function($data, PanelTemplate $t) {

	return new \bank\BankAccountUi()->update($data->eStructure, $data->e);

});

new JsonView('query', function($data, AjaxTemplate $t) {

	$t->push('results', $data->cBankAccount->makeArray(fn($eBankAccount) => \bank\BankAccountUi::getAutocomplete($eBankAccount)));

});

new AdaptativeView('connect', function($data, PanelTemplate $t) {

	return new \bank\BankAccountUi()->connect($data->eStructure, $data->e);

});


?>
