<?php
new HtmlView('get', function($data, PdfTemplate $t) {

	$t->title = new \invoicing\PdfUi()->getFilename($data->e);

	echo new \invoicing\PdfUi()->get($data->e);

});
