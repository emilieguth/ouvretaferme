<?php
new \mail\EmailPage(fn($data) => \structure\StructureLib::connectByIds(\mail\Email::model(), [INPUT('id')]))
	->read('index', function($data) {
		throw new ViewAction($data);
	});
?>
