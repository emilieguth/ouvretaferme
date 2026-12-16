<?php
new Page(function($data) {
	\structure\StructureLib::load($data);
})
	->remote('balance', 'accounting', function($data) {

		if(in_array(GET('type'), [\financialYear\DocumentLib::BALANCE, \financialYear\DocumentLib::BALANCE_DETAILED]) === FALSE) {
			throw new VoidAction();
		}

		// L'écran de la balance transmet la précision qu'il affiche : sans elle, le document
		// retombe sur celle de son type, trois chiffres pour la balance et la plus fine pour la détaillée.
		if(get_exists('precision')) {
			$precision = GET('precision', 'int');
		} else if(GET('type') === \financialYear\DocumentLib::BALANCE_DETAILED) {
			$precision = \journal\TrialBalanceLib::getPrecisionDetailed();
		} else {
			$precision = 3;
		}

		$data->type = GET('type');

		$searchCurrent = new Search([
			'startDate' => $data->eStructure['eFinancialYear']['startDate'],
			'endDate' => date('Y-m-d', strtotime($data->eStructure['eFinancialYear']['endDate'])),
			'precision' => $precision,
		]);

		$data->trialBalanceData = \journal\TrialBalanceLib::extractByAccounts($searchCurrent, $data->eStructure['eFinancialYear']);

		$data->eStructureIdentity = \financialYear\FinancialYearLib::getIdentity($data->eStructure, $data->eStructure['eFinancialYear']);

		throw new ViewAction($data);

	})
;
