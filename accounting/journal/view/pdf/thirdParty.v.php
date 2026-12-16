<?php
new HtmlView('index', function($data, PdfTemplate $t) {

	$title = \journal\ThirdPartyBalanceUi::getPdfTitle($data->eFinancialYearSelected, $data->side, $data->view, $data->date, $data->withLettered, $data->row);

	echo match($data->view) {
		\journal\ThirdPartyBalanceLib::VIEW_BALANCE => new \journal\PdfUi()->thirdPartyBalance($data->eStructureIdentity, $data->eFinancialYearSelected, $title, $data->rows, $data->totals),
		\journal\ThirdPartyBalanceLib::VIEW_AGED => new \journal\PdfUi()->thirdPartyAged($data->eStructureIdentity, $data->eFinancialYearSelected, $data->side, $title, $data->rows, $data->totals),
		\journal\ThirdPartyBalanceLib::VIEW_BOOK => new \journal\PdfUi()->thirdPartyBook($data->eStructureIdentity, $data->eFinancialYearSelected, $data->side, $title, $data->rowsAll, $data->books, $data->totals, $data->withLettered),
	};

});

?>
