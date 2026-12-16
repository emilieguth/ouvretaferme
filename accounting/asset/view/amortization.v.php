<?php
new AdaptativeView('/@/immobilisations', function($data, StructureTemplate $t) {

	$t->nav = 'accounting';
	$t->subNav = 'assets';

	$t->title = s("Les immobilisations de {value}", $data->eStructure['name']);
	$t->canonical = \structure\StructureUi::urlAssets($data->eStructure);

	if($data->isAssetStart === FALSE) {
		$omnibox = new \asset\AmortizationUi()->getRegisterOmnibox(
			$data->eStructure,
			$data->selectedTab,
			$data->registerCriteria,
			$data->registerFilters,
			$data->nRegisterFiltered
		);
	} else {
		$omnibox = '';
	}

	$t->mainTitle = new \asset\HeaderUi()->getTitle(
		$data->eStructure,
		$data->view,
		$data->eFinancialYearDocument,
		create: $data->canCreateAssetInHeader,
		import: $data->canImportAsset,
		nAsset: $data->nAsset,
		search: $omnibox
	);

	// Une structure qui ouvre sa compta avec un historique a des écritures sans fiche avant d'avoir
	// la moindre fiche : c'est alors ce bloc qui lui dit quoi faire, registre vide ou non.
	$missing = ($data->nOperationMissingAsset > 0) ? new \asset\AmortizationUi()->getOperationMissingAsset($data->eStructure, $data->nOperationMissingAsset) : '';

	if($data->isAssetStart) {

		echo $missing;
		echo new \asset\AmortizationUi()->getRegisterEmpty($data->eStructure, $data->canCreateAsset, $data->canImportAsset);

	} else {

		// Le vide n'a pas la même cause selon qu'une recherche est posée ou non, et il ne se dit donc
		// pas de la même façon.
		$noResult = $data->registerFilters === []
			? NULL
			: new \asset\AmortizationUi()->getRegisterNoResult($data->eStructure, $data->selectedTab);

		$tabs = '<a class="tab-item '.($data->selectedTab === 'asset' ? 'selected' : '').'" data-tab="amortization-asset" href="'.$t->canonical.'?tab=asset">'.s("Immobilisations").'</a>';
		if(in_array('grant', $data->tabs)) {
			$tabs .= '<a class="tab-item '.($data->selectedTab === 'grant' ? 'selected' : '').' " data-tab="amortization-grant" href="'.$t->canonical.'?tab=grant">'.s("Subventions").'</a>';
		}
		if(in_array('inProgress', $data->tabs)) {
			$tabs .= '<a class="tab-item '.($data->selectedTab === 'inProgress' ? 'selected' : '').' " data-tab="amortization-inProgress" href="'.$t->canonical.'?tab=inProgress">'.s("Immobilisations en cours").'</a>';
		}

		// Les encarts suivent les onglets, qui ouvrent l'écran pour monter dans sa tête, et précèdent
		// les panneaux, dont ils parlent ensemble.
		$panels = $missing;

		// Le registre du livre des recettes ne porte aucune dotation, il n'y a rien à projeter
		if($data->eStructure['eFinancialYear']['status'] !== \financialYear\FinancialYearElement::CLOSE and $data->cashReceiptsRegister === NULL) {

			$panels .= \main\DesignUi::getCallout('info', s("Vous visualisez actuellement les immobilisations d'un exercice comptable encore ouvert : il s'agit donc d'une projection à la fin de l'exercice dans le cas où les immobilisations ne changent pas d'ici à la fin de l'exercice."));

		}

		// Changer d'onglet recharge la page par son adresse, et la page ne lit que les lignes de l'onglet
		// choisi : seul son panneau se remplit. Rendues dans un autre panneau, elles y prendraient ses
		// gestes, comme « Mettre en service » sur une fiche déjà en service, que `asset/:create` refuse.
		$panels .= '<div class="tab-panel '.($data->selectedTab === 'asset' ? 'selected' : '').'" data-tab="amortization-asset">';
			if($data->selectedTab === 'asset') {
				if(count($data->amortizations) > 0) {
					if($data->cashReceiptsRegister !== NULL) {
						$panels .= new \asset\AmortizationUi()->getCashReceiptsRegister($data->eStructure, $data->cashReceiptsRegister);
					} else {
						$panels .= new \asset\AmortizationUi()->getDepreciationTable($data->eStructure, $data->amortizations);
					}
				} else if($noResult !== NULL) {
					$panels .= $noResult;
				} else {
					$panels .= '<div class="util-empty">'.s("Il n'y a aucun amortissement à afficher.").'</div>';
				}
			}
		$panels .= '</div>';

		if(in_array('grant', $data->tabs)) {

			$panels .= '<div class="tab-panel '.($data->selectedTab === 'grant' ? 'selected' : '').'" data-tab="amortization-grant">';
				if($data->selectedTab === 'grant') {
					if(count($data->amortizations) > 0) {
						$panels .= new \asset\AmortizationUi()->getDepreciationTable($data->eStructure, $data->amortizations);
					} else if($noResult !== NULL) {
						$panels .= $noResult;
					} else {
						$panels .= \main\DesignUi::getBlockEmpty(s("Aucune subvention"));
					}
				}
			$panels .= '</div>';

		}

		if(in_array('inProgress', $data->tabs)) {

			$panels .= '<div class="tab-panel '.($data->selectedTab === 'inProgress' ? 'selected' : '').'" data-tab="amortization-inProgress">';
				if($data->selectedTab === 'inProgress') {
					if(count($data->amortizations) > 0) {
						$panels .= new \asset\AmortizationUi()->getInProgressTable($data->eStructure, $data->amortizations);
					} else if($noResult !== NULL) {
						$panels .= $noResult;
					} else {
						$panels .= '<div class="util-empty">';
							$panels .= s("Il n'y a aucune immobilisation en cours à afficher.");
						$panels .= '</div>';
					}
				}
			$panels .= '</div>';

		}

		echo \main\DesignUi::getPageTabs($tabs, panels: $panels, attributes: ['id' => 'asset-amortization']);

	}


});


new AdaptativeView('/@/immobilisations/simulation', function($data, StructureTemplate $t) {

	$t->nav = 'accounting';
	$t->subNav = 'assets';

	$t->title = s("La simulation des amortissements de {value}", $data->eStructure['name']);
	$t->canonical = \structure\StructureUi::urlAssets($data->eStructure).'/simulation';

	$t->mainTitle = new \asset\HeaderUi()->getTitle($data->eStructure, 'projection', new \financialYear\Document(), create: FALSE, import: FALSE);

	if($data->projection['isBeforeResume']) {
		echo new \asset\AmortizationUi()->getProjectionBeforeResume($data->eStructure, $data->projection['resumeDate'], $data->eFinancialYearResume);
	} else {
		echo new \asset\AmortizationUi()->getProjection($data->eStructure, $data->projection);
	}

});

new AdaptativeView('/@/immobilisations/acquisitions', function($data, StructureTemplate $t) {

	$t->nav = 'accounting';
	$t->subNav = 'assets';

	$t->title = s("Les acquisitions de {value}", $data->eStructure['name']);
	$t->canonical = \structure\StructureUi::urlConnected('/asset/acquisition', $data->eStructure);

	$t->mainTitle = new \asset\HeaderUi()->getTitle($data->eStructure, $data->view, $data->eFinancialYearDocument, create: $data->canCreateAssetInHeader, import: $data->canImportAsset);

	$missing = ($data->nOperationMissingAsset > 0) ? new \asset\AmortizationUi()->getOperationMissingAsset($data->eStructure, $data->nOperationMissingAsset) : '';

	if($data->cAsset->empty() and $data->cAssetSubvention->empty()) {

		// L'encart des achats sans fiche dit déjà qu'aucune fiche n'existe : le vide le redirait
		if($missing === '') {
			echo new \asset\AmortizationUi()->getAcquisitionEmpty($data->eStructure);
		} else {
			echo $missing;
		}

	} else {

		$tabs = \main\DesignUi::getTabItem('acquisition-asset', s("Immobilisations"), TRUE);
		$tabs .= \main\DesignUi::getTabItem('acquisition-subvention', s("Subventions"));

		// Les encarts suivent les onglets, qui ouvrent l'écran pour monter dans sa tête, et précèdent
		// les deux panneaux, dont ils parlent ensemble.
		$panels = $missing;

		if($data->eStructure['eFinancialYear']['status'] !== \financialYear\FinancialYearElement::CLOSE) {

			$panels .= \main\DesignUi::getCallout('info', s("Vous visualisez actuellement les immobilisations d'un exercice comptable encore ouvert : il s'agit donc d'une projection à la fin de l'exercice dans le cas où les immobilisations ne changent pas d'ici à la fin de l'exercice."));

		}

		$panels .= '<div class="tab-panel" data-tab="acquisition-asset">';
			$panels .= new \asset\RegisterUi()->getAcquisitionTable($data->eStructure, $data->cAsset, 'asset');
		$panels .= '</div>';

		$panels .= '<div class="tab-panel" data-tab="acquisition-subvention">';
			$panels .= new \asset\RegisterUi()->getAcquisitionTable($data->eStructure, $data->cAssetSubvention, 'grant');
		$panels .= '</div>';

		echo \main\DesignUi::getPageTabs($tabs, panels: $panels, attributes: [
			'id' => 'asset-acquisition',
			'onrender' => 'Lime.Tab.restore(this, "acquisition-asset")'
		]);

	}

});
