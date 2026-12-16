<?php
new \bank\BankAccountPage(function($data) {
	\structure\StructureLib::load($data, accounting: TRUE);
	$data->eStructure->validate('canManageAccounting');
})
	->applyElement(function($data, \bank\BankAccount $e) {
		$e['structure'] = $data->eStructure;
	})
	->quick(['description'])
;

new Page(function($data) {
	\structure\StructureLib::load($data, accounting: TRUE);
	$data->eStructure->validate('canManageAccounting');
})
	->post('query', function($data) {

		$data->cBankAccount = \bank\BankAccountLib::getByQuery(POST('query'));

		throw new ViewAction($data);

	})
;

new \bank\BankAccountPage(function($data) {
	\structure\StructureLib::load($data, accounting: TRUE);
	$data->eStructure->validate('canManageAccounting');
})
	->create(function($data) {

		$data->eStructure['canEnableBanking'] = \bank\BankAccountLib::acceptConnection();
		$data->origin = GET('origin', ['connect', 'ofx', 'register'], '');
		$data->eImportWaiting = \bank\ImportLib::getWaitingImports()->first() ?? new \bank\Import();

		$data->e['acceptAccountNumber'] = \bank\BankAccountLib::acceptAccountNumber();
		$data->tosFeature = \user\TosLib::isPendingForFeature(\user\ConnectionLib::getOnline());
		$data->e['enableBankingImportFrom'] = \bank\BankSetting::getEnableBankingImportFromDefault(firstOpenDate: \bank\BankAccountLib::getFirstOpenDate());

		// Le numéro laissé vide, celui que BankAccountLib::create() donne à la banque, avec l'à-nouveau qu'il reprend
		// pour que la structure reconnaisse le compte bancaire
		$data->e['accountNumberProposed'] = NULL;
		$data->e['accountNumberProposedOpening'] = NULL;

		if($data->e['acceptAccountNumber']) {

			$eFinancialYear = \financialYear\FinancialYearLib::getLastOpen();

			if($eFinancialYear->notEmpty()) {

				$candidates = \bank\BankAccountLib::getOpeningCandidates($eFinancialYear);

				if(count($candidates) === 1) {
					$data->e['accountNumberProposed'] = (string)array_key_first($candidates);
					$data->e['accountNumberProposedOpening'] = first($candidates);
				} else {
					$data->e['accountNumberProposed'] = \bank\BankAccountLib::getNextAccountClass();
				}

			}

		}

		throw new ViewAction($data);

	})
	->doCreate(function($data) {

		$urlOrigin = \bank\ImportUi::getOriginUrl($data->eStructure, POST('origin'));

		if(($_FILES['ofx']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {

			$fw = new FailWatch();

			$eImport = \bank\ImportLib::importBankStatement($data->eStructure, $data->e);

			// Le compte est déjà créé : un relevé refusé ramène sur le compte, l'erreur dans l'URL
			$fw->validate(onKo: fn(\FailWatch $fw) => throw new RedirectAction(\structure\StructureUi::urlBankOperations($data->eStructure).'?bankAccount='.$data->e['id'].'&error='.\bank\BankAccountLib::getImportError($fw)));

			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_BANK_ACCOUNT_IMPORT, $data->e);

			// Le relevé PDF part à la lecture, ce que le champ annonçait, et ses opérations n'arrivent qu'avec elle :
			// le compte ouvre sur ses relevés, où la lecture se suit
			if($eImport['source'] === \bank\Import::PDF) {
				\user\TosLib::acceptOnFeature(\user\ConnectionLib::getOnline(), \user\Tos::BANK_STATEMENT);
				throw new RedirectAction(\structure\StructureUi::urlConnected('/banque/imports', $data->eStructure).'&id='.$data->e['id'].'&success=bank\\BankAccount::createdReading');
			}

			if(count(($eImport['result']['imported']) ?? []) < 100) {
				\preaccounting\SuggestionLib::calculateSuggestionsByStructure($data->eStructure);
			} else {
				\preaccounting\SuggestionLib::queueCalculation($data->eStructure);
			}

			if($urlOrigin !== NULL) {
				throw new RedirectAction($urlOrigin.'&success=bank\\Import::'.$eImport['status']);
			}

			throw new RedirectAction(\structure\StructureUi::urlBankOperations($data->eStructure).'?bankAccount='.$data->e['id'].'&success=bank\\Import::'.$eImport['status']);

		}

		// Un compte ouvert sans relevé ramène aussi au cahier, dont le bloc propose alors son import
		if($urlOrigin !== NULL) {
			throw new RedirectAction($urlOrigin.'&success=bank\\BankAccount::created');
		}

		throw new RedirectAction(\structure\StructureUi::urlBankOperations($data->eStructure).'?bankAccount='.$data->e['id'].'&success=bank\\BankAccount::created');

	})
	->update(function($data) {

		$data->e['acceptAccountNumber'] = \bank\BankAccountLib::acceptAccountNumber();
		$data->e['acceptUpdateAccountNumber'] = $data->e->acceptUpdateAccountNumber();
		// Ce qu'un nouveau numéro emporterait, dit sous le champ : le nombre de lignes et leur solde
		$cOperationMoved = ($data->e['accountNumber'] === NULL) ? new \Collection() : \bank\BankAccountLib::getOperationsMoved($data->e, $data->e['accountNumber']);
		$data->e['operationsMoved'] = $cOperationMoved->count();
		// Le dernier changement de numéro récent, dit sous le champ : le compte que la banque a quitté se retrouve
		$data->e['eLogNumber'] = \securing\LogLib::getByBankAccountNumber($data->e, \bank\BankSetting::ACCOUNT_NUMBER_CHANGE_DAYS)->first() ?? new \securing\Log();
		$data->e['operationsMovedBalance'] = round($cOperationMoved->sum(fn(\journal\Operation $eOperation) => ($eOperation['type'] === \journal\Operation::DEBIT) ? $eOperation['amount'] : -$eOperation['amount']), 2);
		$data->e['enableBankingImportFrom'] = \bank\BankSetting::getEnableBankingImportFromDefault(\bank\CashflowLib::getLast($data->e), $data->e['enableBankingImportFrom'], \bank\BankAccountLib::getFirstOpenDate());
		$data->eStructure['canEnableBanking'] = \bank\BankAccountLib::acceptConnection();
		$data->e['isEnableBankingAccessValid'] = \bank\BankAccountLib::isAccessValid($data->e);
		$data->eStructure['hasAggregator'] = \bank\AggregatorLib::exists();

		throw new ViewAction($data);

	})
	->read('connect', function($data) {

		if(\bank\BankAccountLib::acceptConnection() === FALSE) {
			throw new NotExistsAction();
		}

		$data->e->validate('acceptConnectEnableBanking');

		$data->e['enableBankingImportFrom'] = \bank\BankSetting::getEnableBankingImportFromDefault(\bank\CashflowLib::getLast($data->e), $data->e['enableBankingImportFrom'], \bank\BankAccountLib::getFirstOpenDate());
		$data->eStructure['canEnableBanking'] = \bank\BankAccountLib::acceptConnection();
		$data->e['isEnableBankingAccessValid'] = \bank\BankAccountLib::isAccessValid($data->e);

		throw new ViewAction($data);

	})
	->doUpdate(fn($data) => throw new ReloadAction('bank', 'BankAccount::updated'))
;

new \bank\BankAccountPage(function($data) {
	\structure\StructureLib::load($data, accounting: TRUE);
	$data->eStructure->validate('canManageAccounting');
})
	->applyElement(function($data, \bank\BankAccount $e) {
		$e['hasCashflowLinked'] = \bank\BankAccountLib::hasCashflowLinked($e);
	})
	->doUpdateProperties('doUpdateStatus', ['status'], fn($data) => throw new ReloadAction('bank', match($data->e['status']) {
		\bank\BankAccount::INACTIVE => 'BankAccount::deactivated',
		\bank\BankAccount::ACTIVE => 'BankAccount::reactivated',
	}), addValidate: ['acceptUpdateStatus'])
	->doDelete(fn($data) => throw new RedirectAction(\structure\StructureUi::urlBankOperations($data->eStructure).'?success=bank\\BankAccount::deleted'));

?>
