<?php
new HtmlView('index', function($data, PdfTemplate $t) {

	\Asset::css('proof', 'pdf.css');

	echo new \proof\EmailUi()->getPdf($data->content);

});
?>
