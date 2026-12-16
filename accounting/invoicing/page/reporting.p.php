<?php
new Page(function($data) {
	\structure\StructureLib::load($data);
	$data->eStructure->validate('canObserveAccounting');
})
	->get('/@/facturation-electronique/e-reporting/', function($data) {

		throw new ViewAction($data);

	});
?>
