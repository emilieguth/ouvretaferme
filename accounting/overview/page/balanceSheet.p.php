<?php
/**
 * Le panneau d'un poste du bilan en postes (BalanceSheetModelLib) : les comptes qui le composent,
 * lus sur les mêmes données que l'écran (type de bilan et exercice comparé portés par le lien).
 */
new Page(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canAnalyzeAccounting');

	if($data->eStructure->usesAccounting() === FALSE) {
		throw new RedirectAction('/comptabilite/parametrer?structure='.$data->eStructure['id']);
	}

	\structure\StructureLib::validateSoftware($data, 'accounting');

})
	->get('/@/etats-financiers/bilan:poste', function($data) {

		$eFinancialYear = $data->eStructure['eFinancialYear'];

		$data->side = GET('side', [\overview\BalanceSheetModelLib::ASSETS, \overview\BalanceSheetModelLib::LIABILITIES]);

		$type = \financialYear\DocumentLib::resolveBilanType(
			$eFinancialYear,
			GET('balanceType', '?string'),
			GET('type') === \overview\BalanceSheetLib::VIEW_DETAILED
		);

		[
			'eFinancialYearComparison' => $data->eFinancialYearComparison,
			'model' => $data->model,
			'sheet' => $sheet,
		] = \overview\BalanceSheetModelLib::getSheet(
			$eFinancialYear,
			\financialYear\FinancialYearLib::getComparison($eFinancialYear, GET('financialYearComparison', 'int')),
			$type,
			FALSE
		);

		if($data->side === NULL or $sheet === NULL) {
			throw new NotExistsAction();
		}

		$data->post = \overview\BalanceSheetModelLib::findPost($sheet, $data->side, GET('post'));

		if($data->post === NULL) {
			throw new NotExistsAction();
		}

		$data->cAccount = \account\AccountLib::askByClasses(\overview\BalanceSheetModelLib::getAccountClasses([$data->post]));

		throw new ViewAction($data);

	});
?>
