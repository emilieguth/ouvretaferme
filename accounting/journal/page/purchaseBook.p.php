<?php
/**
 * Le registre des achats de l'activité commerciale d'une année civile (bout 3 du chantier multi-activités),
 * ouvert comme le livre-journal des recettes au livre des recettes.
 */
new Page(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canAnalyzeAccounting');

	if($data->eStructure->usesAccounting() === FALSE) {
		throw new RedirectAction('/comptabilite/parametrer?structure='.$data->eStructure['id']);
	}

})
	->get('/@/journal/registre-des-achats', function($data) {

		$data->years = \journal\PurchaseBookLib::getYears();

		if($data->years === []) {
			throw new NotExistsAction();
		}

		// Par défaut, la dernière année que couvre l'exercice affiché, sinon la plus récente de l'édition
		$yearsDisplayed = \journal\PurchaseBookLib::getYearsByFinancialYear($data->eStructure['eFinancialYear']);
		$data->year = GET('year', 'int', $yearsDisplayed[0] ?? $data->years[0]);

		if(in_array($data->year, $data->years, TRUE) === FALSE) {
			throw new NotExistsAction();
		}

		$data->book = \journal\PurchaseBookLib::getBook($data->year);
		$data->cashPending = \journal\PurchaseBookLib::getCashPending($data->year);

		$data->isAncillary = \journal\IncomeBookLib::isAncillary($data->year);

		// Le PDF part d'un exercice de l'année : celui qui la ferme, qui porte aussi ses documents
		$data->eFinancialYearDocument = $data->book['cFinancialYear']->last();

		throw new ViewAction($data);

	});
?>
