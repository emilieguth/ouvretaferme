<?php
new Page(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE, closed: 'asset');

	$data->eStructure->validate('canAccounting');

	if($data->eStructure->usesAccounting() === FALSE) {
		throw new RedirectAction('/comptabilite/parametrer?structure='.$data->eStructure['id']);
	}

	$data->canCreateAsset = (new \asset\Asset()->canCreate() and $data->eStructure['eFinancialYear']->acceptUpdate());

	// L'en-tête de chaque écran des immobilisations décide de l'entrée « Simulation des
	// amortissements », qui ne s'affiche que si une fiche au moins dote sur la période simulée.
	$data->eStructure['eFinancialYear']['hasProjection'] = \asset\AmortizationLib::hasProjection($data->eStructure['eFinancialYear']);

})
	->get('/@/immobilisations', function($data) {

		// Le registre du livre des recettes ne tient ni subvention (`Asset::accountNumber.grant`) ni bien en
		// cours, aucune écriture n'y virant au compte du bien fini (`Asset::accountNumber.cashReceipts`)
		$data->tabs = $data->eStructure['eFinancialYear']->isCashReceipts() ? ['asset'] : ['asset', 'grant', 'inProgress'];

		$data->nAmortizations = \asset\AmortizationLib::countByFinancialYear($data->eStructure['eFinancialYear']);

		// countByFinancialYear() compte ce que le document PDF imprime, qui ne tient pas les immobilisations
		// en cours. Le registre, lui, a leur onglet : une structure qui n'a qu'elles doit le voir.
		$data->nInProgress = in_array('inProgress', $data->tabs) ? \asset\AssetLib::countInProgress() : 0;

		// Sans onglet demandé, le registre s'ouvre sur ce qu'il a à montrer : l'onglet des immobilisations
		// resterait vide pour une structure qui n'a que des immobilisations en cours.
		if(get_exists('tab') === FALSE) {
			$selectedTab = ($data->nAmortizations === 0 and $data->nInProgress > 0) ? 'inProgress' : 'asset';
		} else {

			$selectedTab = GET('tab', 'string');

			if(in_array($selectedTab, $data->tabs) === FALSE) {
				$selectedTab = 'asset';
			}

		}

		$data->amortizations = \asset\AmortizationLib::getByFinancialYear($data->eStructure['eFinancialYear'], $selectedTab);

		if($data->eStructure['eFinancialYear']->isCashReceipts()) {
			$data->amortizations = \asset\AmortizationLib::applyEnteredByFinancialYear($data->amortizations, $data->eStructure['eFinancialYear']);
		}

		if($selectedTab === 'inProgress') {

			foreach($data->amortizations as $amortization) {
				$amortization['asset']['canDelete'] = $amortization['asset']->assertDelete();
			}

		}

		// Les critères se relèvent AVANT le filtre, sur le registre entier : les tirer de ce qui
		// reste ferait disparaître du déroulant tout ce qu'on n'a pas déjà choisi, et l'omnibox ne
		// proposerait plus que le filtre en cours.
		$data->registerCriteria = \asset\AmortizationLib::getRegisterCriteria($data->amortizations);

		$data->registerFilters = [];

		foreach(['account', 'mode', 'state', 'acquired'] as $criterion) {

			$value = GET($criterion, 'string');

			// Ce que la page ne propose pas, elle ne le retient pas : un paramètre inventé dans
			// l'adresse viderait le tableau sans que rien ne dise pourquoi.
			if($value !== NULL and array_key_exists($value, $data->registerCriteria[$criterion]) === FALSE and in_array($value, $data->registerCriteria[$criterion]) === FALSE) {
				continue;
			}

			if($value !== NULL) {
				$data->registerFilters[$criterion] = $value;
			}

		}

		$data->amortizations = \asset\AmortizationLib::applyRegisterFilters($data->amortizations, $data->registerFilters);
		$data->nRegisterFiltered = count($data->amortizations);

		// Au livre des recettes, le registre ne suit aucun plan d'amortissement : il ne tient que les fiches
		$data->cashReceiptsRegister = $data->eStructure['eFinancialYear']->isCashReceipts()
			? \asset\AmortizationLib::getCashReceiptsRegister($data->amortizations, $data->eStructure['eFinancialYear'])
			: NULL;

		if($data->eStructure['eFinancialYear']->isClosed() === FALSE) {
			$data->nOperationMissingAsset = \journal\OperationLib::countWithoutAsset($data->eStructure['eFinancialYear']);
		} else {
			$data->nOperationMissingAsset = 0;
		}

		// Ce témoin ne sert qu'au lien PDF : y a-t-il de quoi imprimer. Le document couvre les
		// immobilisations et les subventions de l'exercice, quel que soit l'onglet regardé, d'où le
		// décompte général plutôt que celui de l'onglet.
		$data->eStructure['eFinancialYear']['hasOperation'] = ($data->nAmortizations > 0);

		$data->selectedTab = $selectedTab;

		$data->eFinancialYearDocument = \financialYear\DocumentLib::getDocument($data->eStructure['eFinancialYear'], \financialYear\DocumentLib::ASSET_AMORTIZATION);

		$data->view = 'assets';

		$data->nAsset = $data->nAmortizations + $data->nInProgress;
		$data->isAssetStart = ($data->nAsset === 0);
		$data->canImportAsset = ($data->canCreateAsset and $data->eStructure['eFinancialYear']->acceptAdd());

		// Le registre vide porte lui-même la création et l'import, que l'en-tête ne répète pas
		$data->canCreateAssetInHeader = ($data->canCreateAsset and $data->isAssetStart === FALSE);

		throw new ViewAction($data);

	})
	->get('/@/immobilisations/acquisitions', function($data) {

		$data->cAsset = asset\AssetLib::getAcquisitions($data->eStructure['eFinancialYear'], 'asset');
		$data->cAssetSubvention = asset\AssetLib::getAcquisitions($data->eStructure['eFinancialYear'], 'grant');

		$data->nOperationMissingAsset = \journal\OperationLib::countWithoutAsset($data->eStructure['eFinancialYear']);

		$data->nAcquisition = $data->cAsset->count() + $data->cAssetSubvention->count();

		// Ce témoin ne sert qu'au lien PDF, et ne dit donc qu'une chose : y a-t-il de quoi imprimer.
		// Il comptait aussi les écritures sans fiche, qui ne figurent pas au document : le PDF était
		// proposé sur un état vide.
		$data->eStructure['eFinancialYear']['hasOperation'] = ($data->nAcquisition > 0);

		$data->eFinancialYearDocument = \financialYear\DocumentLib::getDocument($data->eStructure['eFinancialYear'], \financialYear\DocumentLib::ASSET_ACQUISITION);

		$data->view = 'acquisitions';

		// L'import est un chemin d'amorçage du registre : reprendre un parc entier d'un coup. Cet
		// écran sert l'inverse, ajouter la fiche d'un achat au fil de l'exercice, et l'y proposer
		// inviterait à un geste qui n'y répond pas.
		$data->canImportAsset = FALSE;

		// Les acquisitions vides n'offrent aucun geste, la création reste à l'en-tête
		$data->canCreateAssetInHeader = $data->canCreateAsset;

		throw new ViewAction($data);

	})
	->get('/@/immobilisations/simulation', function($data) {

		$eFinancialYear = $data->eStructure['eFinancialYear'];

		// Rien à simuler, ni page ni entrée de menu : au livre des recettes, sans fiche, ou sur des
		// biens tous amortis ou qui ne s'amortissent pas
		if($eFinancialYear['hasProjection'] === FALSE) {
			throw new NotExistsAction();
		}

		$data->projection = \asset\AmortizationLib::getProjection($eFinancialYear, \asset\AmortizationLib::PROJECTION_FINANCIAL_YEARS, $eFinancialYear['endDate']);

		foreach($data->projection['accounts'] as $accountLabel => $account) {
			$data->projection['accounts'][$accountLabel]['isOpen'] = \cash\RegisterLib::isSummaryStackOpen($account['cAsset']->count());
		}

		// La simulation ne part pas d'un exercice antérieur à la reprise des fiches : la page mène à
		// l'exercice de la reprise
		if($data->projection['isBeforeResume']) {
			$data->eFinancialYearResume = \asset\AmortizationLib::getFinancialYearResume($data->projection['resumeDate']);
		}

		// Ce témoin ne sert qu'au lien PDF, qui imprimerait une colonne vide avant la reprise
		$data->eStructure['eFinancialYear']['hasOperation'] = ($data->projection['isBeforeResume'] === FALSE);

		throw new ViewAction($data);

	});
