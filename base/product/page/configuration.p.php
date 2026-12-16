<?php
new \product\ConfigurationPage()
	->applyElement(function($data, \product\Configuration $eConfiguration) {

		$eConfiguration['structure'] = \structure\StructureLib::getById($eConfiguration['structure'])->validateVerified();

	})
	->doUpdateProperties('doUpdateProPriceInput', ['proPriceInput'], fn() => throw new ReloadAction('product', 'Configuration::updated'), addValidate: ['acceptUpdateProPriceInput']);
?>
