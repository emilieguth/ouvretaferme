<?php
new AdaptativeView('/@/journal/comptes-de-tiers', function($data, StructureTemplate $t) {

	$t->nav = 'accounting';

	// Le grand livre des tiers se range sous le grand livre, ses deux autres lectures sous les balances.
	if($data->viewSelected === \journal\ThirdPartyBalanceLib::VIEW_BOOK) {
		$t->subNav = 'book';
		$t->title = match($data->side) {
			\journal\ThirdPartyBalanceLib::CUSTOMER => s("Le grand livre des clients de {value}", $data->eStructure['name']),
			\journal\ThirdPartyBalanceLib::SUPPLIER => s("Le grand livre des fournisseurs de {value}", $data->eStructure['name']),
		};
	} else {
		$t->subNav = 'balance';
		$t->title = s("Les comptes de tiers de {value}", $data->eStructure['name']);
	}

	$t->canonical = \journal\ThirdPartyBalanceUi::url($data->eStructure);

	// Sans écriture de ce côté il n'y a rien à chercher. Une date d'arrêté posée garde le champ, même
	// si elle ne laisse aucune écriture : c'est par lui qu'elle se retire.
	$omnibox = ($data->rowsAll === [] and $data->filters === []) ? '' : new \journal\ThirdPartyBalanceUi()->getOmnibox(
		$data->eStructure,
		$data->side,
		$data->viewSelected,
		$data->rowsAll,
		$data->situationChoices,
		$data->key,
		$data->hasSettled,
		$data->hasLettered,
		$data->filters,
		$data->count
	);

	if($data->row !== []) {

		$t->mainTitle = new \journal\ThirdPartyBalanceUi()->getThirdPartyTitle(
			$data->eStructure,
			$data->side,
			$data->viewSelected,
			$data->filters,
			$data->row,
			$data->cCustomer,
			$omnibox
		);

		echo new \journal\ThirdPartyBalanceUi()->getOperations($data->eStructure, $data->side, $data->viewSelected, $data->situationDate, $data->filters, $data->row, $data->book, $data->canLetter);

		return;

	}

	$t->mainTitle = new \journal\ThirdPartyBalanceUi()->getTitle($data->eStructure, $data->side, $data->viewSelected, $data->filters, $data->count > 0, $omnibox);

	if($data->viewSelected !== \journal\ThirdPartyBalanceLib::VIEW_BOOK) {
		echo new \journal\ThirdPartyBalanceUi()->getTabs($data->eStructure, $data->side, $data->viewSelected, $data->filters);
	}

	echo new \journal\ThirdPartyBalanceUi()->getList(
		$data->eStructure,
		$data->side,
		$data->viewSelected,
		$data->situationDate,
		$data->rows,
		$data->rowsAll,
		$data->books,
		$data->totals,
		$data->filters
	);

});
