<?php
new Page(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canManageAccounting');

	if($data->eStructure->usesAccounting() === FALSE) {
		throw new RedirectAction('/comptabilite/parametrer?structure='.$data->eStructure['id']);
	}

})
	/**
	 * Ce que le bouton d'un mois importera, source par source, avant qu'il importe. Un mois dont la carte
	 * ne propose pas d'importer renvoie à sa carte, sans erreur : l'import a pu se faire dans un autre
	 * onglet, ou l'exercice se fermer.
	 */
	->get('/@/import/importer', function($data) {

		[$from] = \preaccounting\PreaccountingLib::determineFromTo($data->eStructure['eFinancialYear'], GET('from', '?string'), NULL);
		$data->month = substr($from, 0, 7);

		$urlMonth = \structure\StructureUi::urlBase($data->eStructure).'/import/ventes:synthese#'.new \preaccounting\PreaccountingUi()->getMonthAnchor($data->month);

		// Les gardes du bouton de la carte
		if(
			$data->eStructure['eFinancialYear']->acceptAccountingWrite() === FALSE or
			\financialYear\FinancialYearLib::isHasVatMissing($data->eStructure, $data->eStructure['eFinancialYear'])
		) {
			throw new RedirectAction($urlMonth);
		}

		$summary = \preaccounting\ResumeLib::getImportSummary($data->eStructure);

		// Un mois hors de l'exercice n'a pas de carte, donc rien que son bouton importerait
		$data->sources = array_key_exists($data->month, $summary['months'])
			? \preaccounting\ImportLib::getMonth($data->eStructure, $summary['months'][$data->month])
			: [];

		if($data->sources === []) {
			throw new RedirectAction($urlMonth);
		}

		$data->count = array_sum(array_column($data->sources, 'count'));

		throw new ViewAction($data);

	});
?>
