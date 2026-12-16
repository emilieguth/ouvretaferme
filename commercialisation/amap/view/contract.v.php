<?php
/**
 * Chaque écran se rend des deux côtés, et le côté ne change que le gabarit, la tête et les gestes :
 * la page le pose (`$data->side`), la vue le passe. Le côté collectif se rend sous la rangée de
 * l'AMAP, où le référent hors du bureau n'a que son propre onglet (`$data->bureau`).
 */
$template = function(DynamicTemplate $t, bool $bureau): void {

	if($t instanceof AmapTemplate) {
		$t->nav = $bureau ? 'amap-producer' : 'amap-referent-space';
		$t->subNav = NULL;
	} else {
		$t->nav = 'selling';
		$t->subNav = 'amap';
	}

};

$viewList = function($data, DynamicTemplate $t) use ($template) {

	$template($t, $data->bureau);

	$uiContract = new \amap\ContractUi();

	if($data->side === \amap\Contract::PRODUCER) {

		$t->title = s("Les contrats de {value}", $data->eProducer['amap']['name']);
		$t->mainTitle = \amap\HeaderUi::getAmap($data->eStructure, $data->eProducer, $data->cProducer, $data->canCreateAmap, 'producer-contracts', $data->help);

		echo \amap\HeaderUi::getAmapTabs($data->eStructure, $data->eProducer, 'contract');
		echo $uiContract->getListTitle($data->eStructure, $data->eProducer, $data->contracts, $data->create);

	} else {

		$t->title = s("Les contrats de {value}", $data->eProducer['producer']['name']);
		$t->mainTitle = $uiContract->getAmapListTitle($data->eStructure, $data->eProducer, $data->cDistributionHeld, $data->create, level: $t->getTitleLevel());

	}

	echo $uiContract->getList($data->eStructure, $data->eProducer, $data->cContract, $data->cContractFinished, $data->finishedOlder, $data->finishedAll, $data->finishedPlaces, $data->cDistributionHeld, $data->side, $data->create);

};

new AdaptativeView('/ferme/{id}/amap/{amap}/contrats', $viewList);
new AdaptativeView('/ferme/{id}/producteurs/{producer}/contrats', $viewList);

new AdaptativeView('/ferme/{id}/producteurs/contrats', function($data, AmapTemplate $t) {

	$t->title = s("Les contrats de {value}", $data->eStructure['name']);

	$t->nav = 'amap-producer';
	$t->subNav = 'contract';

	// Le titre est le nom du menu Producteurs, dont Contrats est une page, comme Cagnottes.
	$t->mainTitle = \main\DesignUi::getPageHeader(s("Producteurs"), tools: \amap\HelpUi::getButton('producers-contracts', $data->help), level: $t->getTitleLevel());

	echo new \amap\ContractUi()->getAmapList($data->eStructure, $data->cProducer, $data->cContractFinished, $data->finishedOlder, $data->finishedAll, $data->finishedPlaces);

});

$viewCreate = function($data, DynamicTemplate $t) use ($template) {

	$t->title = s("Ouvrir un contrat");

	$template($t, $data->bureau);

	$t->mainTitle = \amap\ContractUi::getTunnelHeader($data->eStructure, $data->eProducer, $data->side, level: $t->getTitleLevel(), help: $data->help);

	$uiContract = new \amap\ContractUi();

	if($data->step === 1) {
		echo $uiContract->getCreateProfile($data->eStructure, $data->eProducer, $data->profile, $data->side);
		return;
	}

	echo $uiContract->getCreatePeriod($data->eStructure, $data->eProducer, $data->eContract, $data->calendar, $data->side);

};

new AdaptativeView('/ferme/{id}/amap/{amap}/contrats/creer', $viewCreate);
new AdaptativeView('/ferme/{id}/producteurs/{producer}/contrats/creer', $viewCreate);

$viewCreateCalendar = function($data, AjaxTemplate $t) {
	$t->qs('#amap-contract-held-calendar')->outerHtml(new \amap\ContractUi()->getTunnelCalendar($data->calendar, $data->side));
};

new AdaptativeView('/ferme/{id}/amap/{amap}/contrats/creer/calendrier', $viewCreateCalendar);
new AdaptativeView('/ferme/{id}/producteurs/{producer}/contrats/creer/calendrier', $viewCreateCalendar);

/**
 * Les onglets de la fiche partagent leur en-tête et leur barre, et ne diffèrent que par ce
 * qu'ils rendent dessous.
 */
$viewContract = function(DynamicTemplate $t, \structure\Structure $eStructure, \amap\Producer $eProducer, \amap\Contract $eContract, string $side, string $tab, bool $bureau, bool $help) use ($template): \amap\ContractUi {

	$t->title = $eContract['name'];

	$template($t, $bureau);

	$uiContract = new \amap\ContractUi();

	$t->mainTitle = $uiContract->getHeader($eStructure, $eProducer, $eContract, $side, level: $t->getTitleLevel(), help: $help);

	$tabs = $uiContract->getTabs($eStructure, $eContract, $tab);

	// Le gabarit d'un collectif porte les onglets dans sa bande, celui d'une ferme dans l'écran.
	if($t instanceof GroupTemplate) {
		$t->mainTabs = $tabs;
		$t->mainTabsFold = TRUE;
	} else {
		echo \main\DesignUi::getPageTabs($tabs, fold: TRUE);
	}

	echo $uiContract->getTerms($eStructure, $eProducer, $eContract, $side);

	return $uiContract;

};

$viewSubscriptions = function($data, DynamicTemplate $t) use ($viewContract) {

	$uiContract = $viewContract($t, $data->eStructure, $data->eProducer, $data->eContract, $data->side, $data->tab, $data->bureau, $data->help);

	echo $uiContract->getSubscriptions($data->eStructure, $data->eContract, $data->side);

};

new AdaptativeView('/ferme/{id}/amap/{amap}/contrats/{contract@int}', $viewSubscriptions);
new AdaptativeView('/ferme/{id}/producteurs/{producer}/contrats/{contract@int}', $viewSubscriptions);

$viewDistributions = function($data, DynamicTemplate $t) use ($viewContract) {

	$uiContract = $viewContract($t, $data->eStructure, $data->eProducer, $data->eContract, $data->side, $data->tab, $data->bureau, $data->help);

	echo $uiContract->getDistributions($data->eProducer, $data->eContract, $data->side);

};

new AdaptativeView('/ferme/{id}/amap/{amap}/contrats/{contract@int}/distributions', $viewDistributions);
new AdaptativeView('/ferme/{id}/producteurs/{producer}/contrats/{contract@int}/distributions', $viewDistributions);

$viewProducts = function($data, DynamicTemplate $t) use ($template, $viewContract) {

	// Tant que le contrat est brouillon et que le lecteur peut le mener au bout, cette adresse est la
	// troisième marche du tunnel et non un onglet : ni en-tête de fiche ni barre d'onglets, le même
	// cadre que les trois autres marches. L'ouverture se poursuit sur le contrat lui-même, ses deux
	// dernières marches n'ayant nulle part où ranger ce qu'on leur donne avant qu'il existe. La
	// condition est préparée par la page, qui porte la lecture du droit et du côté.
	if($data->tunnel) {

		$t->title = \amap\ContractUi::getTunnelLinesTitle($data->eContract, $data->eContract['name']);

		$template($t, $data->bureau);

		$t->mainTitle = \amap\ContractUi::getTunnelHeader($data->eStructure, $data->eProducer, $data->side, \amap\ContractUi::getTunnelLinesTitle($data->eContract, encode($data->eContract['name'])), level: $t->getTitleLevel(), help: $data->help);

		echo new \amap\ContractProductUi()->getTunnelLines($data->eStructure, $data->eContract, $data->ccOffer, $data->eProductNew);

		return;

	}

	$viewContract($t, $data->eStructure, $data->eProducer, $data->eContract, $data->side, $data->tab, $data->bureau, $data->help);

	echo new \amap\ContractProductUi()->getVatRateMissing($data->eContract);
	echo new \amap\ContractProductUi()->getTotalNegative($data->eContract);
	echo new \amap\ContractProductUi()->getLines($data->eContract, $data->side);

};

new AdaptativeView('/ferme/{id}/amap/{amap}/contrats/{contract@int}/produits', $viewProducts);
new AdaptativeView('/ferme/{id}/producteurs/{producer}/contrats/{contract@int}/produits', $viewProducts);

$viewWaitings = function($data, DynamicTemplate $t) use ($viewContract) {

	$uiContract = $viewContract($t, $data->eStructure, $data->eProducer, $data->eContract, $data->side, $data->tab, $data->bureau, $data->help);

	echo $uiContract->getWaitings($data->eContract, $data->eContract['cContractWaiting']);

};

new AdaptativeView('/ferme/{id}/amap/{amap}/contrats/{contract@int}/attente', $viewWaitings);
new AdaptativeView('/ferme/{id}/producteurs/{producer}/contrats/{contract@int}/attente', $viewWaitings);

$viewSettings = function($data, DynamicTemplate $t) use ($viewContract) {

	$uiContract = $viewContract($t, $data->eStructure, $data->eProducer, $data->eContract, $data->side, $data->tab, $data->bureau, $data->help);

	echo $uiContract->getSettings($data->eContract, $data->propertiesPayment, $data->absenceLocked, $data->closesOrderLocked, $data->side);

};

new AdaptativeView('/ferme/{id}/amap/{amap}/contrats/{contract@int}/reglages', $viewSettings);
new AdaptativeView('/ferme/{id}/producteurs/{producer}/contrats/{contract@int}/reglages', $viewSettings);

$viewBalance = function($data, DynamicTemplate $t) use ($viewContract) {

	$viewContract($t, $data->eStructure, $data->eProducer, $data->eContract, $data->side, $data->tab, $data->bureau, $data->help);

	echo new \amap\BalanceUi()->getProducerBalance($data->eContract, $data->balance);

};

new AdaptativeView('/ferme/{id}/amap/{amap}/contrats/{contract@int}/bilan', $viewBalance);
new AdaptativeView('/ferme/{id}/producteurs/{producer}/contrats/{contract@int}/bilan', $viewBalance);

/**
 * La dernière marche du tunnel, qui n'est pas un onglet : ni en-tête de fiche ni barre d'onglets,
 * le même cadre que les trois autres marches.
 */
new AdaptativeView('/ferme/{id}/amap/{amap}/contrats/{contract@int}/publier', function($data, StructureTemplate $t) {

	$t->title = s("Options et publication");

	$t->nav = 'selling';
	$t->subNav = 'amap';

	$t->mainTitle = \amap\ContractUi::getTunnelHeader($data->eStructure, $data->eProducer, \amap\Contract::PRODUCER, eContract: $data->eContract, help: $data->help);

	echo new \amap\ContractUi()->getPublish($data->eStructure, $data->eContract, $data->help);

});

/** La marche « La période » d'un brouillon, sur le cadre des autres marches. */
new AdaptativeView('/ferme/{id}/amap/{amap}/contrats/{contract@int}/periode', function($data, StructureTemplate $t) {

	$t->title = s("La période");

	$t->nav = 'selling';
	$t->subNav = 'amap';

	$t->mainTitle = \amap\ContractUi::getTunnelHeader($data->eStructure, $data->eProducer, \amap\Contract::PRODUCER, eContract: $data->eContract, help: $data->help);

	echo new \amap\ContractUi()->getUpdatePeriod($data->eStructure, $data->eContract, $data->calendar, $data->properties, $data->propertiesDates);

});

/** La marche « Le type de contrat » d'un brouillon, sur le même cadre. */
new AdaptativeView('/ferme/{id}/amap/{amap}/contrats/{contract@int}/type', function($data, StructureTemplate $t) {

	$t->title = s("Le type de contrat");

	$t->nav = 'selling';
	$t->subNav = 'amap';

	$t->mainTitle = \amap\ContractUi::getTunnelHeader($data->eStructure, $data->eProducer, \amap\Contract::PRODUCER, eContract: $data->eContract, help: $data->help);

	echo new \amap\ContractUi()->getUpdateProfile($data->eStructure, $data->eContract);

});

/** La marche « Le règlement », sur le même cadre que la suivante. */
new AdaptativeView('/ferme/{id}/amap/{amap}/contrats/{contract@int}/reglement', function($data, StructureTemplate $t) {

	$t->title = s("Le règlement");

	$t->nav = 'selling';
	$t->subNav = 'amap';

	$t->mainTitle = \amap\ContractUi::getTunnelHeader($data->eStructure, $data->eProducer, \amap\Contract::PRODUCER, eContract: $data->eContract, help: $data->help);

	echo new \amap\ContractUi()->getTunnelPayment($data->eStructure, $data->eContract, $data->properties);

});

new AdaptativeView('updateRule', function($data, PanelTemplate $t) {
	return new \amap\ContractUi()->updateRule($data->e, $data->rule, $data->properties);
});

new AdaptativeView('archive', function($data, PanelTemplate $t) {
	return new \amap\ContractUi()->archive($data->e, $data->open, $data->side, $data->hasDates, $data->notify);
});

new AdaptativeView('duplicate', function($data, PanelTemplate $t) {

	if($data->eProducer['holds'] === 0) {
		return new \amap\ContractUi()->duplicateMissing($data->e, $data->eProducer, $data->eStructureAmap);
	}

	return new \amap\ContractUi()->duplicate($data->e, $data->eContractNext, $data->cDistributionNext);

});

new JsonView('getDuplicateTerms', function($data, AjaxTemplate $t) {
	$t->push('terms', ($data->cDistribution === NULL) ? '' : \amap\ContractUi::getDuplicateTerms($data->cDistribution, $data->eContractCopy));
});

new AdaptativeView('renew', function($data, PanelTemplate $t) {
	return new \amap\ContractUi()->renew($data->e, $data->cContractSource, $data->eContractSource, $data->cSubscriptionSource, $data->refusal, $data->placesLeft, $data->placesReady);
});

new AdaptativeView('createProduct', function($data, PanelTemplate $t) {
	return new \amap\ContractProductUi()->create($data->e, $data->eContractProduct, $data->properties, $data->cProduct, $data->ccOffer, $data->cUnit, $data->eProductNew);
});

new AdaptativeView('updateProduct', function($data, PanelTemplate $t) {
	return new \amap\ContractProductUi()->update($data->e, $data->properties);
});

// La ligne écrite depuis la marche des produits (`$throwTunnelLine`) : le panneau qui l'a écrite se
// ferme, son rang se pose au-dessus du geste qui ajoute, et la marche reçoit « Continuer » si elle ne
// l'avait pas encore, sans que les cases et les quantités du formulaire soient redessinées.
$viewTunnelLine = function($data, AjaxTemplate $t) {

	$t->js()->closePanel('#panel-contract-product-create');

	// Le premier rang qui suit les produits est le geste qui ajoute : le lien qui ouvre la saisie, la
	// recherche, ou la saisie elle-même sur une marche sans produit.
	$t->qs('#amap-contract-lines-form .amap-contract-tunnel-pick > :is(.util-table-add, .util-table-add-entry)')->insertAdjacentHtml(
		'beforebegin',
		new \amap\ContractProductUi()->getTunnelLineAdded($data->e, $data->eContractProduct, $data->ccOffer)
	);

	$t->qs('#amap-contract-tunnel-negative')->innerHtml(new \amap\ContractProductUi()->getTotalNegative($data->e));

	$t->qs('#amap-contract-tunnel-footer')->removeClass('hide');

	$t->js()->eval('AmapContract.addedLine(qs("#amap-contract-lines-form"))');
	$t->js()->success('amap', $data->fqn);

};

new AdaptativeView('doCreateProduct', $viewTunnelLine);
new AdaptativeView('doCreateNewProduct', $viewTunnelLine);

new AdaptativeView('createProductIngredient', function($data, AjaxTemplate $t) {

	$t->qs('#amap-contract-composition')->insertAdjacentHtml(
		'beforeend',
		new \amap\ContractProductUi()->getIngredientLine(new \util\FormUi(), $data->eProduct)
	);

});

new AdaptativeView('createProductPrice', function($data, AjaxTemplate $t) {

	$t->qs('#amap-contract-product-price')->innerHtml(
		new \amap\ContractProductUi()->getPriceField(new \util\FormUi(), $data->eContractProduct, $data->ccOffer)
	);

});

new JsonView('queryProduct', function($data, AjaxTemplate $t) {

	$results = \amap\ContractProductUi::getAutocompleteResults($data->cProduct);

	if($data->new) {
		$results[] = \amap\ContractProductUi::getAutocompleteCreate($data->query);
	}

	$t->push('results', $results);

});
?>
