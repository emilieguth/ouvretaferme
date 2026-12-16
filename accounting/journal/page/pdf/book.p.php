<?php
new Page(function($data) {
	\structure\StructureLib::load($data);
})
	->remote('index', 'accounting', function($data) {

		$data->eStructure = \structure\StructureLib::getById(GET('structure'));

		$data->eFinancialYearSelected = \financialYear\FinancialYearLib::getById(GET('financialYear'))->validate();

		$eThirdParty = \thirdParty\ThirdPartyLib::getById(GET('thirdParty'));
		$filters = \journal\BookLib::readFilters($data->eFinancialYearSelected, GET('accountLabel', '?string'), $eThirdParty, GET('lettering', '?string'), GET('date', '?string'));

		$data->lettering = $filters['lettering'] ?? NULL;
		$data->date = $filters['date'] ?? \journal\BookLib::getStopDate($data->eFinancialYearSelected, NULL);

		$search = new Search([
			'accountLabel' => $filters['accountLabel'] ?? '',
			'financialYear' => $data->eFinancialYearSelected,
			'thirdParty' => $eThirdParty,
			'lettering' => $data->lettering,
			'maxDate' => $data->date,
		]);

		$data->cOperation = \journal\BookLib::getOperations($search);
		$data->withLettering = \journal\BookLib::hasLetter($data->cOperation);
		$data->hasLate = \journal\BookLib::hasLate($data->cOperation);

		$data->eStructureIdentity = \financialYear\FinancialYearLib::getIdentity($data->eStructure, $data->eFinancialYearSelected);

		throw new ViewAction($data);

	});
?>
