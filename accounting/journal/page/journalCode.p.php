<?php
new Page(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canManageAccounting');

	if($data->eStructure->usesAccounting() === FALSE) {
		throw new RedirectAction('/comptabilite/parametrer?structure='.$data->eStructure['id']);
	}

})
	->get('/@/journal/journalCode', function($data) {

		$data->cJournalCode = \journal\JournalCodeLib::deferred();

		\journal\JournalCodeLib::countAccountsByJournalCode($data->cJournalCode);

		throw new ViewAction($data);

	});

new \journal\JournalCodePage(function($data) {
	\structure\StructureLib::load($data, accounting: TRUE);
	$data->eStructure->validate('canManageAccounting');
})
	->applyElement(function($data, \journal\JournalCode $e) {

		$data->eOld = clone $e;

	})
	// Les gestes des codes journaux sont journalisés ici plutôt que dans JournalCodeLib : la création
	// y est aussi appelée journal par journal par la reprise FEC, qui n'a qu'un geste à raconter.
	->quick(['code', 'name', 'color', 'isReversable', 'isDisplayed', 'isBilan'], action: function($data) {

		$properties = \securing\LogLib::getChangedProperties($data->eOld, $data->e, [POST('property')]);

		if($properties !== []) {
			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_JOURNAL_CODE_UPDATE, ['journalCode' => $data->e, 'properties' => $properties]);
		}

		throw new ReloadLayerAction();

	})
	->create(function($data) {

		throw new ViewAction($data);

	}, page: '/@/journal/journalCode:create')
	->doCreate(function($data) {

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_JOURNAL_CODE_CREATE, $data->e);

		throw new ReloadAction('journal', 'JournalCode::created');
	}, page: '/@/journal/journalCode:doCreate')
	->doDelete(function($data) {

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_JOURNAL_CODE_DELETE, $data->e);

		throw new ReloadAction('journal', 'JournalCode::deleted');
	}, page: '/@/journal/journalCode:doDelete')
	->read('/@/journal/journalCode:accounts', function($data) {

		$data->cAccount = \account\AccountLib::askAll();

		throw new ViewAction($data);

	})
	->write('/@/journal/journalCode:doAccounts', function($data) {

		$accounts = POST('account', 'array');

		\journal\JournalCodeLib::updateAccountsForJournalCode($data->e, $accounts);

		if($accounts !== []) {

			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_ACCOUNT_JOURNAL_CODE, [
				'journalCode' => $data->e,
				'nAccount' => count($accounts),
			]);

		}

		throw new ReloadAction('journal', 'JournalCode::accountsUpdated');
	})
	->doUpdateProperties('/@/journal/journalCode:doUpdateIsReversable', ['isReversable'], function($data) {

		$properties = \securing\LogLib::getChangedProperties($data->eOld, $data->e, ['isReversable']);

		if($properties !== []) {
			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_JOURNAL_CODE_UPDATE, ['journalCode' => $data->e, 'properties' => $properties]);
		}

		throw new ReloadAction();

	}, addValidate: ['acceptUpdateNature'])
	->doUpdateProperties('/@/journal/journalCode:doUpdateIsDisplayed', ['isDisplayed'], function($data) {

		$properties = \securing\LogLib::getChangedProperties($data->eOld, $data->e, ['isDisplayed']);

		if($properties !== []) {
			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_JOURNAL_CODE_UPDATE, ['journalCode' => $data->e, 'properties' => $properties]);
		}

		throw new ReloadAction();

	})
	->doUpdateProperties('/@/journal/journalCode:doUpdateIsBilan', ['isBilan'], function($data) {

		$properties = \securing\LogLib::getChangedProperties($data->eOld, $data->e, ['isBilan']);

		if($properties !== []) {
			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_JOURNAL_CODE_UPDATE, ['journalCode' => $data->e, 'properties' => $properties]);
		}

		throw new ReloadAction();

	}, addValidate: ['acceptUpdateNature'])
	->doUpdateProperties('/@/journal/journalCode:doUpdateDocumentNumberAuto', ['documentNumberAuto'], function($data) {

		$properties = \securing\LogLib::getChangedProperties($data->eOld, $data->e, ['documentNumberAuto']);

		if($properties !== []) {
			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_JOURNAL_CODE_UPDATE, ['journalCode' => $data->e, 'properties' => $properties]);
		}

		throw new ReloadAction();

	})
;

?>
