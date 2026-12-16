<?php
/**
 * Le module de gestion est réservé aux structures légales (`Structure::acceptAccounting()`), et son
 * démarrage déclare légale la structure qui donne son SIRET, si son type le permet
 * (`Structure::acceptLegal()`). Les deux pages de ce fichier passent donc par
 * `StructureLib::validateLegal()`, l'activation postée comprise.
 *
 * Une structure légale les ouvre ensuite aux seuls membres qui ont un rôle de gestion, analyse comprise : le
 * menu Gestion de ce rôle mène à la synthèse, que `StructureLib::validateAccounting()` renvoie ici tant que la
 * structure n'a pas de comptabilité. L'offre et la fin de l'essai qu'elles montrent ne se lisent pas depuis un
 * groupe qui observe la structure.
 */
new Page(function($data) {

	\structure\StructureLib::load($data);

	\structure\StructureLib::validateLegal($data);

	$data->eStructure->validate('canAnalyzeAccounting');

	\structure\StructureLib::validateSoftware($data, 'start');

	if($data->eStructure->usesAccounting()) {

		\structure\StructureLib::connectDatabase($data->eStructure);

		if(\company\OnboardingLib::isMoneyStepDone($data->eStructure)) {
			throw new RedirectAction(\structure\StructureUi::urlJournal($data->eStructure).'/livre-journal');
		}

	}

})
	->get('/comptabilite/decouvrir', function ($data) {

		if($data->eStructure->conf(\structure\Feature::class)['hasAccounting']) {
			throw new RedirectAction('/comptabilite/parametrer?structure='.$data->eStructure['id']);
		}

		['software' => $data->software, 'trialEnd' => $data->trialEnd] = \structure\StructureLib::getStartOffer($data->eStructure);

		throw new ViewAction($data);

	})

	->get('/comptabilite/parametrer', function ($data) {

		$data->eStructure->validate('canObserveAccounting');

		if($data->eStructure->conf(\structure\Feature::class)['hasAccounting'] === FALSE) {
			throw new RedirectAction('/comptabilite/decouvrir?structure='.$data->eStructure['id']);
		}

		\structure\StructureLib::connectDatabase($data->eStructure);

		$data->step = \company\OnboardingLib::getStep($data->eStructure);
		$data->eFinancialYear = \financialYear\FinancialYearLib::getLastFinancialYear();
		$data->hasVat = $data->eStructure->conf()['hasVat'];
		$data->vatNumber = $data->eStructure->conf()['vatNumber'];

		// Préparée quelle que soit l'étape : l'étape 3 rend son HTML dès l'étape 1, le fil ne
		// faisant que la masquer côté client.
		$data->eAccountingHelp = \company\AccountingHelpLib::getPendingByStructure($data->eStructure);
		// L'aide ne se propose qu'à un exercice tenu en comptabilité (OnboardingUi::getStepMoneyHistory()) : sans lui, la
		// ligne d'abonnement ne se lit pas.
		$data->eStructure['hasAccountingHelp'] = (
			$data->eFinancialYear->notEmpty() and
			$data->eFinancialYear['accountingMode'] === \financialYear\FinancialYear::ACCOUNTING and
			\structure\StructureLib::hasSubscribedFeature($data->eStructure, \structure\Structure::FEATURE_ACCOUNTING_HELP)
		);

		$data->eStructure['acceptCashRegister'] = \company\OnboardingLib::acceptRegister($data->eStructure);
		$data->eStructure['realNormalReference'] = \overview\ThresholdLib::getRealNormalReference(\Clock::year(), $data->eStructure['legalCategory'] === \structure\StructureSetting::CATEGORIE_GAEC);

		$data->bankAccountClass = \account\AccountSetting::BANK_ACCOUNT_CLASS;
		$data->cashAccountClass = \account\AccountSetting::CASH_ACCOUNT_CLASS;

		if($data->eFinancialYear->notEmpty()) {

			$data->eFinancialYear['nOperation'] = \journal\OperationLib::countByFinancialYear($data->eFinancialYear);

			$eAccountBank = \account\AccountLib::askByClass($data->bankAccountClass, $data->eFinancialYear);
			$eAccountCash = \account\AccountLib::askByClass($data->cashAccountClass, $data->eFinancialYear);

			if($eAccountBank->notEmpty()) {
				$data->bankAccountClass = $eAccountBank['class'];
			}

			if($eAccountCash->notEmpty()) {
				$data->cashAccountClass = $eAccountCash['class'];
			}

		}

		throw new ViewAction($data);

	})
	->post('doInitialize', function($data) {

		$data->eStructure->validate('canManageAccounting');

		$fw = new FailWatch();

		\company\CompanyLib::enableAccounting($data->eStructure);

		$fw->validate();

		throw new RedirectAction('/comptabilite/demarrer?structure='.$data->eStructure['id']);

	})
	->post('doOnboardingStructure', function($data) {

		$data->eStructure->validate('canManageAccounting');

		$fw = new FailWatch();

		\company\OnboardingLib::updateStructure($data->eStructure, $_POST);

		$fw->validate();

		throw new ReloadAction();

	})
	->post('doCreate', function($data) {

		$data->eStructure->validate('canManageAccounting');

		$fw = new FailWatch();

		if($data->eStructure['legalCategory'] === NULL) {
			\Fail::log('company\\Onboarding::legalCategory.missing');
			$fw->validate();
		}

		if(\structure\ConfigurationLib::readByStructure($data->eStructure)['hasVat'] === NULL) {
			\Fail::log('company\\Onboarding::hasVat.missing');
			$fw->validate();
		}

		if(POST('accountingMode') === \financialYear\FinancialYear::CASH_RECEIPTS) {

			$eFinancialYear = \financialYear\FinancialYearLib::createCashReceiptsYear($data->eStructure, $data->eStructure['legalCategory']);

		} else {

			$input = $_POST;
			$input['legalCategory'] = $data->eStructure['legalCategory'];
			$input['plan'] = \financialYear\FinancialYear::AGRICULTURAL;

			$eFinancialYear = \financialYear\FinancialYearLib::initializeFirst($data->eStructure, $input, origin: 'onboarding');

		}

		$fw->validate();

		\company\OnboardingLib::createHasVatHistoryForFirstFinancialYear($data->eStructure, $eFinancialYear);

		throw new ReloadAction();

	})
	->post('doOnboardingFinancialYear', function($data) {

		$data->eStructure->validate('canManageAccounting');

		$eFinancialYear = \financialYear\FinancialYearLib::getLastFinancialYear()->validate('canUpdate', 'acceptUpdate');

		\company\OnboardingLib::updateFinancialYear($eFinancialYear, $_POST);

		throw new ReloadAction();

	})
	->post('doOnboardingRegister', function($data) {

		$data->eStructure->validate('canManageAccounting');

		$fw = new FailWatch();

		$eRegister = \company\OnboardingLib::createRegister($data->eStructure);

		$fw->validate();

		throw new RedirectAction(\structure\StructureUi::urlCash($eRegister, $data->eStructure));

	});

new Page(function($data) {

	\structure\StructureLib::load($data);

	\structure\StructureLib::validateLegal($data);

	$data->eStructure->validate('canAnalyzeAccounting');

	\structure\StructureLib::validateSoftware($data, 'start');

})
	->get('/comptabilite/demarrer', function ($data) {

		if($data->eStructure->conf(\structure\Feature::class)['hasAccounting'] === FALSE) {
			throw new RedirectAction('/comptabilite/decouvrir?structure='.$data->eStructure['id']);
		}

		$data->origin = GET('origin');

		// Ce que l'essai en cours ferme (Subscription::TRIAL_CLOSED). Avant l'ouverture des offres, getFeatureOffer() ne rend
		// pas `trial`, et acceptFeature() ouvre alors tout.
		$data->closingTrial = (
			$data->eStructure->acceptFeature(\structure\Structure::FEATURE_CLOSING) === FALSE and
			\structure\StructureLib::getFeatureOffer($data->eStructure, \structure\Structure::FEATURE_CLOSING)['trial']
		);

		throw new ViewAction($data);

	});
