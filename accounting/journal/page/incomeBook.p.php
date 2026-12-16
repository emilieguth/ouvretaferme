<?php
/**
 * Le livre-journal des recettes d'une année civile (bout 2 du chantier multi-activités). Contrairement
 * au grand-livre, la page reste ouverte au livre des recettes : c'est la tenue de la plupart des
 * structures au micro-BA.
 */
new Page(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canAnalyzeAccounting');

	if($data->eStructure->usesAccounting() === FALSE) {
		throw new RedirectAction('/comptabilite/parametrer?structure='.$data->eStructure['id']);
	}

})
	->get('/@/journal/livre-journal-des-recettes', function($data) {

		$data->years = \journal\IncomeBookLib::getYears();

		if($data->years === []) {
			throw new NotExistsAction();
		}

		// Par défaut, la dernière année que couvre l'exercice affiché, sinon la plus récente de l'édition
		$yearsDisplayed = \journal\IncomeBookLib::getYearsByFinancialYear($data->eStructure['eFinancialYear']);
		$data->year = GET('year', 'int', $yearsDisplayed[0] ?? $data->years[0]);

		if(in_array($data->year, $data->years, TRUE) === FALSE) {
			throw new NotExistsAction();
		}

		$data->book = \journal\IncomeBookLib::getBook($data->year);
		$data->cashPending = \journal\IncomeBookLib::getCashPending($data->year, \journal\IncomeBookLib::CASH_SOURCES, \cash\Cash::CREDIT);

		$data->isAncillary = \journal\IncomeBookLib::isAncillary($data->year);

		// La première année au micro-BA retire de ses recettes agricoles les créances du dernier exercice au réel
		$data->eFinancialYearFirstMicro = new \financialYear\FinancialYear();

		foreach($data->book['cFinancialYear'] as $eFinancialYear) {

			if($eFinancialYear['taxSystem'] !== \financialYear\FinancialYear::MICRO_BA) {
				continue;
			}

			$receivables = \taxReturn\TaxSystemChangeLib::getFirstMicroReceivables($eFinancialYear, \financialYear\FinancialYearLib::getPreviousFinancialYear($eFinancialYear));

			if($receivables !== NULL) {
				$data->eFinancialYearFirstMicro = $eFinancialYear;
				$data->eFinancialYearFirstMicro['firstMicroReceivables'] = $receivables;
				break;
			}

		}

		// Le PDF part d'un exercice de l'année : celui qui la ferme, qui porte aussi ses documents
		$data->eFinancialYearDocument = $data->book['cFinancialYear']->last();

		throw new ViewAction($data);

	});
?>
