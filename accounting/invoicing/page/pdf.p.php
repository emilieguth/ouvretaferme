<?php
new \invoicing\InvoicingPage(function($data) {
	\structure\StructureLib::load($data);
})
	->remote('get', 'invoicing', function($data) {

		throw new ViewAction($data);

	});

?>
