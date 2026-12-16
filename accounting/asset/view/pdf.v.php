<?php
new HtmlView('amortization', function($data, AccountingPdfTemplate $t) {

	if($data->cashReceiptsRegister !== NULL) {
		echo new \asset\PdfUi()->getCashReceiptsRegister($data->eStructureIdentity, $data->cashReceiptsRegister);
	} else {
		echo new \asset\PdfUi()->getAmortizations($data->eStructureIdentity, $data->assetAmortizations, $data->grantAmortizations, $data->inProgressAmortizations);
	}

});

new HtmlView('acquisition', function($data, AccountingPdfTemplate $t) {

	echo new \asset\PdfUi()->getAcquisitions($data->eStructureIdentity, $data->cAsset, $data->cAssetGrant);
});

new HtmlView('projection', function($data, AccountingPdfTemplate $t) {

	echo new \asset\PdfUi()->getProjection($data->eStructureIdentity, $data->projection);

});

?>
