<?php
new Page(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);
	$data->eStructure->validate('canAccounting', 'canManageAccounting');

})
	->post('doIgnore', function($data) {

		$source = POST('source', [\cash\Cash::BANK_CASHFLOW, \cash\Cash::SELL_SALE, \cash\Cash::SELL_INVOICE, \cash\Cash::INVOICING, \cash\Cash::WALLET], fn() => throw new NotExpectedAction());
		$reference = POST('reference', 'int');

		\cash\SuggestionLib::ignore($source, $reference);

		$data->source = $source;
		$data->reference = $reference;

		throw new ViewAction($data);

	})
	->post('doCancelIgnore', function($data) {

		$source = POST('source', [\cash\Cash::BANK_CASHFLOW, \cash\Cash::SELL_SALE, \cash\Cash::SELL_INVOICE, \cash\Cash::INVOICING, \cash\Cash::WALLET], fn() => throw new NotExpectedAction());

		\cash\SuggestionLib::cancelIgnore($source, POST('reference', 'int'));

		if(\Route::getRequestedOrigin() === 'panel') {
			throw new ReloadLayerAction('cash', 'Cash::ignoreCancelled');
		}

		throw new ReloadAction('cash', 'Cash::ignoreCancelled');

	});

new \cash\RegisterPage(function($data) {
	\structure\StructureLib::load($data, accounting: TRUE);
	$data->eStructure->validate('canManageAccounting');
})
	->write('doImport', function($data) {

		$source = POST('source', [\cash\Cash::BANK_CASHFLOW, \cash\Cash::SELL_SALE, \cash\Cash::SELL_INVOICE, \cash\Cash::INVOICING, \cash\Cash::INVOICING, \cash\Cash::WALLET], fn() => throw new NotExpectedAction());
		$reference = POST('reference', 'int');

		$fw = new FailWatch();

		$eCash = \cash\SuggestionLib::import($data->e, $source, $reference);

		$fw->validate();

		if($eCash->notEmpty()) {
			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_CASH_SUGGESTION_IMPORT, ['register' => $data->e, 'nSuggestion' => 1]);
		}

		$success = 'Cash::imported';

		// Les règlements sans trace enchaînent les gestes sur une file : y importer ne quitte pas la
		// liste. Depuis le cahier de caisse, au contraire, on veut voir l'opération écrite.
		if(POST('origin') === 'pending') {

			if($eCash->empty()) {
				throw new ReloadAction();
			}

			throw new ReloadAction('cash', $success);

		}

		// Depuis le panneau, la liste se relit sans la ligne importée, et le cahier à sa fermeture
		if(\Route::getRequestedOrigin() === 'panel') {
			throw new ReloadLayerAction('cash', $success);
		}

		$url = \structure\StructureUi::urlCash($data->e);

		if($eCash->notEmpty()) {

			$url .= '&success=cash\\'.$success.'&month='.substr($eCash['date'], 0, 7);

		}

		if(post_exists('filter')) {
			$url .= '&'.POST('filter');
		}

		throw new RedirectAction($url);

	}, addValidate: ['acceptImport'])
	->write('doRestore', function($data) {

		\cash\SuggestionLib::restore($data->e, POST('reference', 'int'));

		if(\Route::getRequestedOrigin() === 'panel') {
			throw new ReloadLayerAction();
		}

		throw new ReloadAction();

	}, addValidate: ['acceptImport'])
	->write('doIgnoreByMethod', function($data) {

		$filter = POST('filter');
		if(in_array($filter, ['suggestions', 'suggestionsOld']) === FALSE) {
			throw new NotExistsAction();
		}

		$startDate = \cash\CashLib::getInitialByRegister($data->e)['date'];

		\cash\SuggestionLib::ignoreByMethod($data->e, $startDate, $data->e['closedAt'], $filter, \cash\Register::POST('until', 'closedAt'));

		if(\Route::getRequestedOrigin() === 'panel') {
			throw new ReloadLayerAction();
		}

		throw new ReloadAction();

	})
	->write('doImportByMethod', function($data) {

		$filter = POST('filter');
		if(in_array($filter, ['suggestions', 'suggestionsOld']) === FALSE) {
			throw new NotExistsAction();
		}

		$startDate = \cash\CashLib::getInitialByRegister($data->e)['date'];

		\cash\SuggestionLib::importByMethod($data->e, $startDate, $data->e['closedAt'], $filter, \cash\Register::POST('until', 'closedAt'));

		if(\Route::getRequestedOrigin() === 'panel') {
			throw new ReloadLayerAction();
		}

		throw new ReloadAction();

	}, addValidate: ['acceptImport']);
