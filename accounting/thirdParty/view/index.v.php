<?php
new AdaptativeView('index', function($data, StructureTemplate $t) {

	$t->nav = 'feature';
	$t->subNav = 'settings-accounting';

	$t->title = s("Les tiers de {value}", $data->eStructure['name']);
	$t->canonical = \structure\StructureUi::urlJournal($data->eStructure).'/';

	$omnibox = $data->isThirdPartyEmpty ? '' : new \thirdParty\ThirdPartyUi()->getOmnibox($data->eStructure, $data->search, $data->cThirdParty->count());

	$t->mainTitle = new \thirdParty\ThirdPartyUi()->getThirdPartyTitle($data->eStructure, $data->canCreateThirdPartyInHeader, $omnibox);

	if($data->isThirdPartyEmpty) {
		echo new \thirdParty\ThirdPartyUi()->getEmpty($data->canCreateThirdParty);
	} else {
		echo new \thirdParty\ThirdPartyUi()->list($data->eStructure, $data->cThirdParty, $data->search);
	}


});

new AdaptativeView('create', function($data, PanelTemplate $t) {

	return new \thirdParty\ThirdPartyUi()->create($data->eStructure, $data->e, $data->eProof);

});

new AdaptativeView('update', function($data, PanelTemplate $t) {

	return new \thirdParty\ThirdPartyUi()->update($data->eStructure, $data->e);

});

new JsonView('omnibox', function($data, AjaxTemplate $t) {

	$t->push('results', new \thirdParty\ThirdPartyUi()->getOmniboxSuggestions($data->eStructure, $data->query, $data->sort, $data->cThirdParty));

});

new JsonView('query', function($data, AjaxTemplate $t) {

	$results = [];
	$group = NULL;

	foreach($data->cThirdParty as $eThirdParty) {

		if(($eThirdParty['weight'] ?? 0) > 0) {
			$current = 'cashflow';
		} else if($eThirdParty['fromPattern'] ?? FALSE) {
			$current = 'pattern';
		} else {
			$current = 'other';
		}

		// Les tiers sont triés par origine : le premier titre ne s'écrit que si une origine
		// se distingue vraiment, sinon la liste est celle de tous les tiers et n'a rien à annoncer.
		if($current !== $group and ($current !== 'other' or $group !== NULL)) {

			$title = match($current) {
				'cashflow' => s("Tiers trouvés automatiquement"),
				'pattern' => s("Tiers de la trame"),
				'other' => s("Tous les autres tiers"),
			};

			$results[] = [
				'type' => 'title',
				'itemHtml' => '<div>'.$title.'</div>',
				'itemText' => $title,
			];

		}

		$group = $current;

		// Le SIREN du tiers choisi remplit celui du justificatif dans « Corriger le justificatif » (`ProofComplete.selectThirdParty()`)
		$results[] = \thirdParty\ThirdPartyUi::getAutocomplete($data->eStructure, $eThirdParty) + ['siren' => $eThirdParty->getSiren()];

	}

	if(
		INPUT('withCreate', 'bool', TRUE) === TRUE and
		$data->hasNew
	) {
		$results[] = \thirdParty\ThirdPartyUi::getAutocompleteCreate($data->eProof, $data->name, $data->origin);
	}

	$t->push('results', $results);

});

new AdaptativeView('doCreate', function($data, AjaxTemplate $t) {

	$t->js()->success('thirdParty', 'ThirdParty::created');
	$t->js()->closePanel('#panel-journal-thirdParty-create');
	$t->js()->eval('ThirdParty.setNewThirdParty('.$data->e['id'].', '.json_encode($data->e['name']).');');

});

new JsonView('professionSuggestions', function($data, AjaxTemplate $t) {

	$t->push('results', new \thirdParty\ThirdPartyUi()->getProfessionSuggestions($data->query, $data->naf));

});

new JsonView('doCreateProof', function($data, AjaxTemplate $t) {

	$t->ajaxRedirect(\proof\ProofUi::url($data->eProof));
	$t->js()->closePanel('#panel-journal-thirdParty-create');
	$t->js()->success('thirdParty', 'ThirdParty::created');

});

new AdaptativeView('view', function($data, StructureTemplate $t) {

	$t->nav = 'feature';
	$t->subNav = 'settings-accounting';

	$t->title = $data->e['name'];
	$t->canonical = \structure\StructureUi::urlConnected('/thirdParty/:view').'&id='.$data->e['id'];

	$t->mainTitle = new \thirdParty\ThirdPartyUi()->getViewTitle($data->eStructure, $data->e, $data->feesYear);

	echo new \thirdParty\ThirdPartyUi()->getView($data->eStructure, $data->e, $data->thirdPartyBalanceKeys);

});

new AdaptativeView('addAddress', function($data, PanelTemplate $t) {

	return new \thirdParty\ThirdPartyUi()->addAddress($data->eStructure, $data->e);

});

new AdaptativeView('attachCustomer', function($data, PanelTemplate $t) {

	return new \thirdParty\ThirdPartyUi()->attachCustomer($data->eStructure, $data->e);

});
?>
