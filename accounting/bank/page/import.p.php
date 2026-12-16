<?php
new \bank\BankAccountPage(function($data) {
	\structure\StructureLib::load($data, accounting: TRUE);
	$data->eStructure->validate('canObserveAccounting');
})
	->read('/banque/imports', function($data) {

		\structure\Structure::validateConnected('canManageAccounting');

		$chronology = \bank\ImportLib::getChronology($data->e);

		// L'en-tête et la bande d'un compte sans relevé offrent le même import : décidé une fois ici,
		// les deux ne peuvent ni le perdre ni le doubler.
		$data->isStart = ($chronology['head']->empty() and $chronology['periods'] === []);
		$data->canImport = ($data->eStructure->canManageAccounting() and $data->e->acceptImport());

		$data->timeline = \bank\ImportLib::getTimeline($chronology, \Clock::date());
		$data->month = \bank\ImportLib::getTimelineMonth($data->timeline, GET('month', '?string'));

		\bank\ImportLib::fillConnection($data->e);

		$data->cBankAccount = \bank\BankAccountLib::getAll();

		$data->eStructure['canEnableBanking'] = \bank\BankAccountLib::acceptConnection();

		throw new ViewAction($data);

	})
	->read('/banque/imports:import', function($data) {

		$data->e->validate('acceptImport');

		if($data->e['enableBankingAccountId'] === NULL and $data->e['enableBankingImportFrom'] === NULL) {
			$data->e['enableBankingImportFrom'] = \bank\BankSetting::getEnableBankingImportFromDefault(\bank\Cashflow::model()->sort(['date' => SORT_DESC])->getValue('date'), firstOpenDate: \bank\BankAccountLib::getFirstOpenDate());
		}

		$data->eStructure['canEnableBanking'] = \bank\BankAccountLib::acceptConnection();
		$data->origin = GET('origin', ['connect', 'ofx', 'imports', 'operations', 'register'], '');
		$data->tosFeature = \user\TosLib::isPendingForFeature(\user\ConnectionLib::getOnline());

		throw new ViewAction($data);

	})
	->read('/banque/imports:reading', function($data) {

		\structure\Structure::validateConnected('canManageAccounting');

		$data->origin = GET('origin', ['imports', 'operations'], '');

		if($data->origin === '') {
			throw new NotExistsAction();
		}

		$imports = array_map(intval(...), GET('imports', 'array', []));

		$data->cImport = \bank\ImportLib::getReadingByIds($data->e, $imports);

		if($data->origin === 'imports') {

			$data->isRead = ($data->cImport->count() < count(array_unique($imports)));

			if($data->isRead === FALSE) {

				$chronology = \bank\ImportLib::getChronology($data->e);

				$importsReading = $data->cImport->getIds();

				$data->isStart = (
					$chronology['head']->find(fn(\bank\Import $eImport) => in_array($eImport['id'], $importsReading) === FALSE)->empty() and
					$chronology['periods'] === []
				);

				// Un relevé en lecture ne change que la tête de la page, qui se rend comme à la visite
				$data->timeline = \bank\ImportLib::getTimeline($chronology, \Clock::date());
				\bank\ImportLib::fillConnection($data->e);

			}

		} else {
			$data->e['nImportReading'] = \bank\ImportLib::countReading($data->e);
			$data->e['nImportPending'] = \bank\ImportLib::countPending($data->e);
		}

		throw new ViewAction($data);

	})
	->post('/banque/imports:doImport', function($data) {

		\structure\Structure::validateConnected('canManageAccounting');

		$fw = new FailWatch();

		$data->eBankAccount = \bank\BankAccountLib::getById(POST('bankAccount'));

		if($data->eBankAccount->empty()) {
			throw new NotExistsAction();
		}

		$data->eBankAccount->validate('acceptImport');

		$eImport = \bank\ImportLib::importBankStatement($data->eStructure, $data->eBankAccount, 'statement', POST('batch', 'int', 1));

		$fw->validate();

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_BANK_ACCOUNT_IMPORT, $data->eBankAccount);

		if($eImport['source'] === \bank\Import::PDF) {
			// Le relevé PDF part à la lecture, ce que la zone d'import annonçait
			\user\TosLib::acceptOnFeature(\user\ConnectionLib::getOnline(), \user\Tos::BANK_STATEMENT);
			throw new JsonAction(['statement' => $eImport['id']]);
		}

		if($eImport['account']->empty()) {

			$data->cBankAccount = \bank\BankAccountLib::getAll();
			$data->eImport = $eImport;

			throw new RedirectAction(\structure\StructureUi::urlConnected('/bank/import:update', $data->eStructure).'&id='.$eImport['id']);

		}

		if(count(($eImport['result']['imported']) ?? []) < 100) {

			\preaccounting\SuggestionLib::calculateSuggestionsByStructure($data->eStructure);

		} else {

			\preaccounting\SuggestionLib::queueCalculation($data->eStructure);

		}

		// Un relevé PDF se lit après coup : seul un OFX, importé ici, peut ramener là où on l'a demandé
		$urlOrigin = \bank\ImportUi::getOriginUrl($data->eStructure, POST('origin'));

		if($urlOrigin !== NULL) {
			throw new RedirectAction($urlOrigin.'&success=bank\\Import::'.$eImport['status']);
		}

		throw new RedirectAction(\structure\StructureUi::urlBankOperations($data->eStructure).'?success=bank\\Import::'.$eImport['status']);

	});

new \bank\ImportPage(function($data) {
	\structure\StructureLib::load($data, accounting: TRUE);
	$data->eStructure->validate('canManageAccounting');
})
	->applyElement(function($data, \bank\Import $e) {
		$e['nPaymentClosed'] = \bank\ImportLib::countPaymentClosed($e);
		$e['nCashflowLinked'] = \bank\ImportLib::countCashflowLinked($e);
		$e['dependents'] = ($e['source'] === \bank\Import::PDF) ? \bank\ImportLib::getDependents($e) : [];
	})
	->update(function($data) {

		$data->cBankAccount = \bank\BankAccountLib::getAll();
		$data->eImport = $data->e;

		throw new ViewAction($data);

	}, addValidate: ['acceptUpdateAccount'])
	->doUpdateProperties('doUpdateAccount', ['account'], function($data) {

		$fitidsImported = $data->e['result']['imported'];

		\bank\ImportLib::afterImport($data->eStructure, $data->e['account'], \bank\CashflowLib::getByFitids($data->e['account'], $fitidsImported), $fitidsImported);

		\preaccounting\SuggestionLib::calculateSuggestionsByStructure($data->eStructure);

		$message = match($data->e['status']) {
			\bank\Import::NONE => 'error=bank\\Import::nothingImported',
			\bank\Import::PARTIAL, \bank\Import::FULL => 'success=bank\\Import::createdAndAccountSelected',
		};

		throw new RedirectAction(\structure\StructureUi::urlBankOperations($data->eStructure).'?bankAccount='.$data->e['account']['id'].'&'.$message);

		}, ['acceptUpdateAccount'])
	->read('pdf', function($data) {

		$content = \bank\ImportLib::getStatementContent($data->e) ?? throw new NotExistsAction('Statement content');

		header('X-Content-Type-Options: nosniff');

		throw new DataAction($content, 'application/pdf', $data->e['filename']);

	})
	->read('pending', function($data) {

		throw new ViewAction($data);

	}, addValidate: ['acceptPending'])
	->write('doImportPending', function($data) {

		$fw = new FailWatch();

		$data->matched = \bank\StatementReadLib::importPending($data->e, $data->eStructure, POST('all', 'bool') ? array_keys($data->e->getPending()) : [POST('fitid')]);

		$fw->validate();

		$data->eImport = \bank\ImportLib::getForChronology($data->e['account'], $data->e['id']);
		$data->eBankAccount = \bank\BankAccountLib::getById($data->e['account']);

		// La tête et la ligne de l'import changent seules tant qu'il reste à faire, sinon la page se recharge
		if($data->eImport->isTodo()) {
			$data->timeline = \bank\ImportLib::getTimeline(\bank\ImportLib::getChronology($data->eBankAccount), \Clock::date());
			\bank\ImportLib::fillConnection($data->eBankAccount);
		}

		throw new ViewAction($data);

	}, addValidate: ['acceptPending'])
	->write('doIgnorePending', function($data) {

		\bank\StatementReadLib::ignorePending($data->e, POST('all', 'bool') ? array_keys($data->e->getPending()) : [POST('fitid')]);

		$data->matched = [];
		$data->eImport = \bank\ImportLib::getForChronology($data->e['account'], $data->e['id']);
		$data->eBankAccount = \bank\BankAccountLib::getById($data->e['account']);

		// La tête et la ligne de l'import changent seules tant qu'il reste à faire, sinon la page se recharge
		if($data->eImport->isTodo()) {
			$data->timeline = \bank\ImportLib::getTimeline(\bank\ImportLib::getChronology($data->eBankAccount), \Clock::date());
			\bank\ImportLib::fillConnection($data->eBankAccount);
		}

		throw new ViewAction($data);

	}, addValidate: ['acceptPending'])
	->doDelete(function($data) {

		throw new ReloadAction('bank', 'Import::deleted');

	}, addValidate: ['acceptDeleteStatement'])
;
?>
