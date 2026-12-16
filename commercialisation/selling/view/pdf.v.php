<?php
new HtmlView('getLabels', function($data, PdfTemplate $t) {
	echo new \selling\PdfUi()->getLabels($data->eStructure, $data->cSale);
});

new HtmlView('getDocument', function($data, PdfTemplate $t) {

	$t->title = new \selling\PdfUi()->getFilename($data->type, $data->eStructure, $data->e);

	echo match($data->type) {
		\selling\Pdf::ORDER_FORM => new \selling\PdfUi()->getOrderForm($data->e, $data->ePdf['name'], $data->eStructure, $data->cItem),
		\selling\Pdf::DELIVERY_NOTE => new \selling\PdfUi()->getDeliveryNote($data->e, $data->ePdf['name'], $data->eStructure, $data->cItem),
	};

});

new HtmlView('getProof', function($data, PdfTemplate $t) {

	$t->title = new \selling\PdfUi()->getProofFilename($data->e);

	echo new \selling\PdfUi()->getProof($data->e, $data->cItem, $data->ccSaleMarket, $data->cPaymentMethod);

});

new HtmlView('getInvoice', function($data, PdfTemplate $t) {

	$t->title = new \selling\PdfUi()->getFilename(\selling\Pdf::INVOICE, $data->eStructure, $data->e);

	echo new \selling\PdfUi()->getInvoice($data->e, $data->eStructure);

});
?>
