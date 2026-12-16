<?php
/**
 * Le panneau des créances du dernier exercice au réel à retirer des recettes de la première année au micro-BA
 * (\taxReturn\TaxSystemChangeLib::getFirstMicroReceivables()), ouvert depuis la carte de la synthèse et le bloc du
 * livre-journal des recettes. Il n'existe pas hors de cette année.
 */
new Page(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canAnalyzeAccounting');

	if($data->eStructure->usesAccounting() === FALSE) {
		throw new RedirectAction('/comptabilite/parametrer?structure='.$data->eStructure['id']);
	}

})
	->get('/@/etats-financiers/exercice:creances', function($data) {

		$data->eFinancialYear = $data->eStructure['eFinancialYear'];

		if($data->eFinancialYear->empty()) {
			throw new NotExistsAction();
		}

		$eFinancialYearPrevious = \financialYear\FinancialYearLib::getPreviousFinancialYear($data->eFinancialYear);

		$data->receivables = \taxReturn\TaxSystemChangeLib::getFirstMicroReceivables($data->eFinancialYear, $eFinancialYearPrevious);

		if($data->receivables === NULL) {
			throw new NotExistsAction();
		}

		$data->descriptions = \taxReturn\TaxReturnLib::getDescriptions(
			$eFinancialYearPrevious,
			array_unique(array_merge(
				array_column($data->receivables['receivables'], 'accountLabel'),
				array_column($data->receivables['depreciations'], 'accountLabel')
			))
		);

		throw new ViewAction($data);

	});
?>
