<?php
new Page(function($data) {
	\structure\StructureLib::load($data);
})
	->get('/@/configuration/accounting', function($data) {

		$data->eStructure->validate('canManageAccounting');

		$data->eConfiguration = new \account\Configuration();

		if($data->eStructure->usesAccounting()) {

			$data->eConfiguration = \account\ConfigurationLib::readByStructure($data->eStructure);
			$data->eConfiguration['isAncillaryOpen'] = \account\Account::isAncillaryOpen();

			if($data->eConfiguration['isAncillaryOpen']) {
				$data->eConfiguration['nAccountAncillary'] = \account\AccountLib::countAncillary();
				\account\ConfigurationLib::fillTaxOffice($data->eConfiguration, $data->eStructure);
			}

		}

		throw new ViewAction($data);

	});

new \structure\StructurePage()
	->update(function($data) {

		$data->eStructure = $data->e;

		if($data->eStructure->hasAccounting() === FALSE) {
			\company\CompanyLib::discoverAccounting($data->eStructure);
			throw new NotExistsAction();
		}

		\structure\StructureLib::connectDatabase($data->eStructure);

		\structure\StructureLib::loadAccounting($data->eStructure);

		$data->cAccount = \account\AccountLib::askAll($data->eStructure, $data->eStructure['eFinancialYear']);

		// Les ventes du jour se rangent dans l'exercice qui le contient, et non dans celui que l'utilisateur consulte
		$data->eFinancialYearCurrent = \financialYear\FinancialYearLib::getFinancialYearForDate(\Clock::date(), $data->eStructure['cFinancialYear']);

		$data->eConfiguration = \account\ConfigurationLib::readByStructure($data->eStructure);
		$data->eConfiguration['propertiesBreakdown'] = \account\SaleBreakdownLib::getRefusedProfileProperties($data->eStructure, $data->eConfiguration['profileAccountNumber'] ?? []);

		throw new ViewAction($data);

	}, page: 'updatePreaccounting', addValidate: ['canObserveAccounting'])
	->update(function($data) {

		$data->eStructure = $data->e;

		if($data->eStructure->usesAccounting() === FALSE) {
			throw new NotExistsAction();
		}

		\structure\StructureLib::connectDatabase($data->eStructure);

		if(\account\Account::isAncillaryOpen() === FALSE) {
			throw new NotExistsAction();
		}

		$data->cAccountAncillary = \account\AccountLib::getAncillary();

		$data->eConfiguration = \account\ConfigurationLib::readByStructure($data->eStructure);
		$data->eConfiguration['isLocked'] = ($data->eConfiguration->acceptUpdateAncillaryActivity() === FALSE);
		$data->eConfiguration['nAccountAncillary'] = $data->cAccountAncillary->count();

		\account\ConfigurationLib::fillTaxOffice($data->eConfiguration, $data->eStructure);

		throw new ViewAction($data);

	}, page: 'updateAncillaryActivity', addValidate: ['canManageAccounting'])
	->update(function($data) {

		$data->eStructure = $data->e;

		\company\CompanyLib::discoverAccounting($data->eStructure);
		\structure\StructureLib::connectDatabase($data->eStructure);

		$data->eConfiguration = \account\ConfigurationLib::readByStructure($data->eStructure);
		$data->eConfiguration->validate('canUpdateProofThresholds');

		throw new ViewAction($data);

	}, page: 'updateProofThresholds', addValidate: ['canManageAccounting'])
	->update(function($data) {

		$data->eStructure = $data->e;

		\company\CompanyLib::discoverAccounting($data->eStructure);
		\structure\StructureLib::connectDatabase($data->eStructure);

		$data->eConfiguration = \account\ConfigurationLib::readByStructure($data->eStructure);
		$data->eConfiguration->validate('acceptUpdateVatRof');

		throw new ViewAction($data);

	}, page: 'updateVatRof', addValidate: ['canManageAccounting']);

// Le droit se valide avant toute lecture : applyElement() tourne avant les validations des routes,
// et ce qui suit ouvre la base de la structure, ce qui y joue sa migration.
new \structure\StructurePage()
	->applyElement(function($data, \structure\Structure $e) {

		$e->validate('canManageAccounting');

		if(\company\CompanySetting::RESET_IS_ACTIVE === FALSE) {
			throw new NotExistsAction();
		}

		\company\CompanyLib::discoverAccounting($e);

		if($e->conf(\structure\Feature::class)['hasFinancialYears'] === FALSE) {
			throw new NotExistsAction();
		}

		\structure\StructureLib::connectDatabase($e);

		\company\ResetLib::fillRefusals($e);

		$data->eStructure = $e;

	})
	->read('reset', function($data) {

		$data->summary = \company\ResetLib::getSummary($data->eStructure);

		throw new ViewAction($data);

	}, validate: ['canManageAccounting'])
	// Le refus ne se valide pas ici : il ne vaut que relu sous verrou dans la transaction de
	// `ResetLib::reset()`, qui répond `Reset::closed`
	->write('doReset', function($data) {

		$modulesKept = POST('keepConfiguration', 'bool') ? [\account\Configuration::class] : [];

		$registersEmptied = array_keys(array_filter(POST('keepRegister', 'array'), fn($value) => $value === '0'));

		\company\ResetLib::reset($data->e, $modulesKept, $registersEmptied);

		throw new RedirectAction('/comptabilite/demarrer?structure='.$data->e['id'].'&origin=reset');

	}, validate: ['canManageAccounting'])
	->read('downloadArchive', function($data) {

		$eFinancialYear = \financialYear\FinancialYearLib::getById(GET('financialYear', 'int'));

		if($eFinancialYear->empty()) {
			throw new NotExistsAction();
		}

		$file = \company\ResetLib::buildArchive($eFinancialYear);

		try {

			// HttpRoute ouvre un tampon de sortie sans borne : readfile() y accumulerait toute l'archive.
			while(ob_get_level() > 0) {
				ob_end_clean();
			}

			header('Content-Type: application/zip');
			header('Content-Length: '.filesize($file));
			header('Content-Disposition: '.Action::getContentDisposition(new \company\ResetUi()->getArchiveName($eFinancialYear)));

			readfile($file);

		} finally {
			unlink($file);
		}

		throw new VoidAction();

	}, validate: ['canManageAccounting']);

// Les gestes portent sur la structure et non sur la ligne, qui n'existe qu'une fois enregistrée :
// tant qu'elle manque, readByStructure() rend les valeurs par défaut, et le premier enregistrement la crée.
new \account\ConfigurationPage(function($data) {

	$data->eStructure = \structure\StructureLib::getById(INPUT('structure'))->validateVerified()->validate('canManageAccounting');

	\company\CompanyLib::discoverAccounting($data->eStructure);
	\structure\StructureLib::connectDatabase($data->eStructure);

})
	->getElement(fn($data) => \account\ConfigurationLib::readByStructure($data->eStructure))
	->doUpdateProperties('doUpdatePreaccounting', ['profileAccountNumber', 'reconciliationDifferenceAmountMax'], function($data) {

		// Cet écran se traverse aussi bien qu'il se visite : celui qui y arrive depuis l'import y vient
		// pour lever ce qui l'y bloquait, et sa place est sur la liste qu'il était en train de traiter,
		// mois compris. Les deux valeurs sont relues par l'écran d'import, qui sait déjà refuser une
		// source qu'il ne connaît pas.
		if(POST('origin') === 'preaccounting') {

			$url = \structure\StructureUi::urlBase($data->eStructure).'/import/ventes';

			$arguments = ['success' => 'account\\Configuration::updated'];

			$type = POST('originType', '?string');
			$from = POST('originFrom', '?string');

			if($type !== NULL and $from !== NULL) {
				$url .= '?';
				$arguments = ['type' => $type, 'from' => $from] + $arguments;
			} else {
				$url .= ':synthese?';
			}

			throw new RedirectAction($url.http_build_query($arguments));

		}

		throw new ReloadAction('account', 'Configuration::updated');

	})
	->doUpdateProperties('doUpdateAncillaryActivity', ['hasAncillaryActivity'], fn() => throw new ReloadAction('account', 'Configuration::updated'), addValidate: ['acceptUpdateAncillaryActivity'])
	// La référence a son action à elle : construite avec une autre liste, un formulaire qui ne la porte pas l'effacerait
	->doUpdateProperties('doUpdateVatRof', ['vatRof'], fn() => throw new ReloadAction('account', 'Configuration::updated'), addValidate: ['acceptUpdateVatRof'])
	->doUpdateProperties('doUpdateProofThresholds', ['proofMissingThreshold', 'proofAccountShare', 'proofAccountAmount'], fn() => throw new ReloadAction('account', 'Configuration::updated'), addValidate: ['canUpdateProofThresholds'])
	->write('doInformTaxOffice', function($data) {

		\account\ConfigurationLib::informTaxOffice($data->e);

		throw new ReloadAction('account', 'Configuration::updated');

	}, addValidate: ['acceptInformTaxOffice'])
	->write('doResetTaxOffice', function($data) {

		\account\ConfigurationLib::resetTaxOffice($data->e);

		throw new ReloadAction('account', 'Configuration::updated');

	}, addValidate: ['acceptResetTaxOffice']);

// La référence de la liasse se règle depuis l'envoi d'un exercice, qui en donne le préfixe : celui de la liasse que
// l'écran de l'exercice montre, activité annexe comprise
new \account\ConfigurationPage(function($data) {

	$data->eStructure = \structure\StructureLib::getById(INPUT('structure'))->validateVerified()->validate('canManageAccounting');

	\company\CompanyLib::discoverAccounting($data->eStructure);
	\structure\StructureLib::connectDatabase($data->eStructure);

	$data->eFinancialYear = \financialYear\FinancialYearLib::getById(INPUT('financialYear'));

	if($data->eFinancialYear->empty()) {
		throw new NotExistsAction();
	}

	$form = \taxReturn\TaxReturnLib::getFormShown($data->eStructure, $data->eFinancialYear);

	if($form === NULL or array_key_exists($form, \taxReturn\TdfcLib::FORMS) === FALSE) {
		throw new NotExistsAction();
	}

	$data->taxReturnRofPrefix = \taxReturn\TdfcLib::getRofPrefix($form);

})
	->getElement(function($data) {

		$eConfiguration = \account\ConfigurationLib::readByStructure($data->eStructure);
		$eConfiguration['taxReturnRofPrefix'] = $data->taxReturnRofPrefix;
		$eConfiguration['taxReturnRofSent'] = \company\TeletransmissionLib::getTaxReturnRof($eConfiguration, $data->taxReturnRofPrefix);

		return $eConfiguration;

	})
	->read('updateTaxReturnRof', fn($data) => throw new ViewAction($data), validate: ['canWrite', 'acceptUpdateTaxReturnRof'])
	// La référence a son action à elle, comme celle de TVA : construite avec une autre liste, un formulaire qui ne la porte
	// pas l'effacerait
	->doUpdateProperties('doUpdateTaxReturnRof', ['taxReturnRof'], fn() => throw new ReloadAction('account', 'Configuration::updated'), addValidate: ['acceptUpdateTaxReturnRof']);
?>
