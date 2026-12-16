<?php
/**
 * La liasse fiscale rendue pour Puppeteer (PdfLib::build()) : un dépôt depuis sa photo (R128), et
 * sans dépôt le brouillon du moment, photographié à l'instant par le même chemin.
 */
new Page(function($data) {
	\structure\StructureLib::load($data);
})
	->remote('index', 'accounting', function($data) {

		$data->eFinancialYear = $data->eStructure['eFinancialYear'];

		// Le formulaire est celui de l'écran qui demande le PDF (TaxReturnLib::getScreenForm())
		$data->form = GET('form', 'string', '');

		if(
			$data->eFinancialYear->empty() or
			$data->eFinancialYear->acceptTaxReturn() === FALSE or
			array_key_exists($data->form, \taxReturn\TaxReturnLib::FORM_SCREENS) === FALSE
		) {
			throw new NotExistsAction();
		}

		$depositId = GET('deposit', 'int', 0);

		if($depositId === 0) {
			$data->eDeposit = \taxReturn\PdfLib::getDraft($data->eStructure, $data->eFinancialYear, $data->form);
			$data->state = \taxReturn\PdfLib::DRAFT;
		} else {

			// CL-166 : un dépôt ne se lit que dans son exercice, et dans son formulaire
			$data->eDeposit = \taxReturn\DepositLib::getByIdForFinancialYear($depositId, $data->eFinancialYear);

			if(
				$data->eDeposit->empty() or
				$data->eDeposit->getForm() !== $data->form
			) {
				throw new NotExistsAction();
			}

			$cDeposit = \taxReturn\DepositLib::getByFinancialYear($data->eFinancialYear, $data->form);
			$data->state = \taxReturn\PdfLib::getState($cDeposit[$data->eDeposit['id']]);

		}

		// Un PDF ne compare pas la liasse à la comptabilité du jour : il la rend telle qu'elle est déposée
		$data->eDeposit['changes'] = \taxReturn\TaxReturnLib::NO_CHANGES;
		$data->eFinancialYear['eDepositShown'] = $data->eDeposit;

		$photo = \taxReturn\DepositLib::getFromPhoto($data->eDeposit);

		$data->eStructureDeclarant = \taxReturn\DepositLib::getHeaderStructure($data->eStructure, $data->eFinancialYear, $data->eDeposit);

		$data->taxReturnData = $photo['taxReturnData'];
		$data->descriptions = $photo['descriptions'];
		// Ni le 2033-F ni la 2143 ne portent les comptes courants des associés
		$data->associates = [
			'accounts' => match($data->form) {
				\taxReturn\TaxReturnLib::FORM_2139 => $photo['accounts'],
				\taxReturn\TaxReturnLib::FORM_2065_2033, \taxReturn\TaxReturnLib::FORM_2143 => [],
			},
			'cThirdPartyProposed' => new Collection(),
			'eFinancialYearCopied' => new \financialYear\FinancialYear(),
		];

		throw new ViewAction($data);

	});
?>
