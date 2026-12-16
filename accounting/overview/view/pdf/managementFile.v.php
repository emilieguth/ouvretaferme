<?php
new HtmlView('index', function($data, AccountingPdfTemplate $t) {

	$annexes = [];

	if($data->hasAnnexes) {

		$uiPdf = new \overview\PdfUi();
		$uiAssetPdf = new \asset\PdfUi();

		foreach(new \overview\ManagementFileUi()->getAnnexDocuments($data->assetAnnexes) as $title => $document) {
			$annexes[$title] = match($document) {
				// Le pied de l'annexe ne s'imprime pas dans le dossier (`\main\PdfUi::getPinned()`), le modèle du bilan qu'il nomme se lit sous le bilan
				\financialYear\DocumentLib::CLOSING => $uiPdf->getBalanceSheet($data->eStructureIdentity, \financialYear\DocumentLib::CLOSING, $data->balanceSheetData, $data->balanceSheetGroups, $data->balanceSheetTotals, $data->cAccountBalanceSheet, $data->eFinancialYearComparisonBalanceSheet, $data->balanceSheetModel, $data->balanceSheet, FALSE)
					.($data->balanceSheetModel !== NULL ? '<p class="pdf-mention">'.\overview\BalanceSheetModelUi::getModelMention($data->balanceSheetModel).'</p>' : ''),
				\financialYear\DocumentLib::INCOME_STATEMENT => $uiPdf->getIncomeStatement($data->eStructureIdentity, \financialYear\DocumentLib::INCOME_STATEMENT, $data->eFinancialYear, $data->eFinancialYearComparisonIncomeStatement, $data->resultData, $data->cAccountIncomeStatement),
				\financialYear\DocumentLib::SIG => $uiPdf->getSig($data->eStructureIdentity, $data->eFinancialYear, $data->eFinancialYearComparisonSig, $data->sigValues),
				\financialYear\DocumentLib::ASSET_AMORTIZATION => $uiAssetPdf->getAmortizations($data->eStructureIdentity, $data->assetAnnexes['assetAmortizations'], $data->assetAnnexes['grantAmortizations'], $data->assetAnnexes['inProgressAmortizations']),
				\financialYear\DocumentLib::ASSET_ACQUISITION => $uiAssetPdf->getAcquisitions($data->eStructureIdentity, $data->assetAnnexes['cAsset'], $data->assetAnnexes['cAssetGrant']),
			};
		}

	}

	echo new \overview\ManagementFileUi()->getPdf($data->eStructureIdentity, $data->eFinancialYear, $data->managementFilePages, $data->managementFile, $annexes);

});

?>
