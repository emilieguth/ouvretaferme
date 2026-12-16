<?php
new \financialYear\ImportPage(function($data) {
	\structure\StructureLib::load($data, accounting: TRUE);
	$data->eStructure->validate('canObserveAccounting');

	if($data->eStructure['eFinancialYear']->isCashReceipts()) {
		throw new NotExistsAction();
	}
})
	->applyElement(function($data, \financialYear\Import $e) {

		$e['financialYear'] = $data->eStructure['financialYear'];

	})
	// Sonde l'avancement de l'étape Importer : les imports se lisent dans la base de la structure, jamais
	// d'après la requête. La page se recharge quand plus rien n'avance, pour montrer le résultat, ou
	// l'arrêt d'un traitement et ce qu'il reste à faire.
	->post('check', function($data) {

		$data->cImportProgress = \financialYear\ImportLib::getProgress($data->eStructure);

		if(\financialYear\ImportLib::isProgressing($data->cImportProgress) === FALSE) {
			throw new ReloadAction();
		}

		throw new ViewAction($data);

	});

new \financialYear\ImportPage(function($data) {
	\structure\StructureLib::load($data, accounting: TRUE);
	$data->eStructure->validate('canObserveAccounting');

	if($data->eStructure['eFinancialYear']->isCashReceipts()) {
		throw new NotExistsAction();
	}
})
	->get('import', function($data) {

		$data->cImport = \financialYear\ImportLib::getImports();
		$data->cImportProgress = \financialYear\ImportLib::getProgress($data->eStructure);

		// La demande d'aide en cours, si elle existe : l'encart de l'écran s'en sert pour montrer
		// son état plutôt que de reproposer un formulaire déjà rempli par un autre membre.
		$data->eAccountingHelp = \company\AccountingHelpLib::getPendingByStructure($data->eStructure);

		if($data->eStructure->canManageAccounting()) {
			$data->hasVatGate = \financialYear\HasVatLib::prepare($data, \financialYear\HasVatLib::getMissing($data->eStructure, $data->eStructure['cFinancialYear']), 'fecImport');
			$data->lot = \financialYear\ImportLib::getLotContext($data->eStructure, []);
			$data->cFinancialYearDone = \financialYear\ImportLib::getLastDone();
			$data->eStructure['hasInvoicingIn'] = \invoicing\InvoicingLib::existsByDirection(\invoicing\Invoicing::IN);
		} else {
			$data->hasVatGate = FALSE;
			$data->lot = [];
			$data->cFinancialYearDone = new \Collection();
		}

		$data->problems = [];

		throw new ViewAction($data);

	})
	// Les gestes de l'écran de reprise sont journalisés ici, et non dans ImportLib : la reprise elle-même
	// tourne au cron, qui pose EVENT_FINANCIAL_YEAR_IMPORT une fois les écritures écrites, quand plus
	// personne n'est là pour dire qui l'a lancée.
	->create(function($data) {

		$fw = new FailWatch();

		$files = $_FILES['fec'] ?? [];
		$names = array_filter((array)($files['name'] ?? []), fn($name) => $name !== '');

		if($names === []) {
			\Fail::log('Import::filename.notFound');
		}

		$fw->validate();

		$data->problems = [];

		foreach($names as $index => $name) {

			$eImport = new \financialYear\Import();

			$content = ($files['error'][$index] === UPLOAD_ERR_OK) ? file_get_contents($files['tmp_name'][$index]) : '';
			$problems = \financialYear\ImportLib::read($data->eStructure, $eImport, $name, $content);

			if($problems !== []) {
				$data->problems[$name] = $problems;
				continue;
			}

			\financialYear\ImportLib::create($eImport);
			\financialYear\ImportLib::queueTreatment($data->eStructure, $eImport);

			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_FINANCIAL_YEAR_IMPORT_CREATE, $eImport);

		}

		$data->cImport = \financialYear\ImportLib::getImports();
		$data->lot = \financialYear\ImportLib::getLotContext($data->eStructure, $_POST);
		$data->cFinancialYearDone = \financialYear\ImportLib::getLastDone();
		$data->accepted = (count($data->problems) < count($names));
		$data->eStructure['hasInvoicingIn'] = \invoicing\InvoicingLib::existsByDirection(\invoicing\Invoicing::IN);

		throw new ViewAction($data, ':deposit');

	}, method: 'post', page: 'doDeposit')
	->post('weigh', function($data) {

		$data->eStructure->validate('canManageAccounting');

		$data->lot = \financialYear\ImportLib::getLotContext($data->eStructure, $_POST);

		throw new ViewAction($data);

	})
	->post('checkStep', function($data) {

		$data->eStructure->validate('canManageAccounting');

		$cImport = \financialYear\ImportLib::getLot();

		if($cImport->empty()) {
			throw new ReloadAction();
		}

		$fw = new FailWatch();

		if(POST('step') === 'files') {
			\financialYear\ImportLib::buildLotControls($data->eStructure, $cImport, $_POST);
		} else if(POST('step') === 'exercises') {
			\financialYear\ImportLib::buildLotExercises($data->eStructure, $cImport, \financialYear\ImportLib::getLotHasVat($data->eStructure, $cImport), $_POST);
		} else if(POST('step') === 'journals') {
			\financialYear\ImportLib::buildLotJournals(\financialYear\ImportLib::getLotJournals($cImport), $_POST);
		} else if(POST('step') === 'accounts') {
			\financialYear\ImportLib::buildLotAccounts(\financialYear\ImportLib::getLotAccounts($data->eStructure, $cImport), $_POST);
			\financialYear\ImportLib::buildLotPayments($data->eStructure, \financialYear\ImportLib::getLotPayments($cImport), $_POST);
		} else if(POST('step') === 'thirdParties') {
			\financialYear\ImportLib::buildLotThirdParties(\financialYear\ImportLib::getLotThirdParties($cImport)['groups'], $_POST);
		} else if(POST('step') === 'bank') {
			\financialYear\ImportLib::buildLotBank(\financialYear\ImportLib::getLotBank($cImport), $_POST);
			\financialYear\ImportLib::buildLotBankAccounts(\financialYear\ImportLib::getLotBankAccounts($cImport), $_POST);
		} else {
			throw new NotExpectedAction('Unknown step');
		}

		$fw->validate();

		$t = new AjaxTemplate();
		$t->js()->eval('FinancialYearImportTunnel.advance()');

		throw new JsonAction($t->pushInstructions()->getOutput());

	})
	->post('doImport', function($data) {

		$data->eStructure->validate('canManageAccounting');

		$cImport = \financialYear\ImportLib::getLot();

		if($cImport->empty()) {
			throw new ReloadAction();
		}

		// Rien n'est écrit avant la réponse : le tunnel est rendu de nouveau, avec les réponses envoyées,
		// comme après un dépôt, et s'ouvre sur l'étape apparue.
		if(\financialYear\ImportLib::isBankStepAppeared(\financialYear\ImportLib::getLotBank($cImport), $_POST)) {

			$data->problems = [];
			$data->cImport = \financialYear\ImportLib::getImports();
			$data->lot = \financialYear\ImportLib::getLotContext($data->eStructure, $_POST);
			$data->lot['stepOpened'] = 'bank';
			$data->cFinancialYearDone = \financialYear\ImportLib::getLastDone();
			$data->accepted = TRUE;
			$data->eStructure['hasInvoicingIn'] = \invoicing\InvoicingLib::existsByDirection(\invoicing\Invoicing::IN);

			throw new ViewAction($data, ':deposit');

		}

		$fw = new FailWatch();

		$built = \financialYear\ImportLib::buildLot($data->eStructure, $cImport, $_POST);

		$fw->validate();

		\financialYear\ImportLib::importLot($cImport, $built['cJournalCode'], $built['cFinancialYear'], $built['cConfiguration'], $built['steps'], $built['bankAccounts']);

		foreach($cImport as $eImport) {

			\financialYear\ImportLib::queueTreatment($data->eStructure, $eImport);

			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_FINANCIAL_YEAR_IMPORT_RULES, [
				'import' => $eImport,
				'complete' => TRUE,
			]);

		}

		throw new ReloadAction('financialYear', 'Import::created');

	})
	->doUpdateProperties('doCancel', ['status'], function($data) {

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_FINANCIAL_YEAR_IMPORT_CANCEL, $data->e);

		throw new ReloadAction('financialYear', 'Import::cancelled');

	})
	->write('doConfirmWarningOpening', function($data) {

		$fw = new FailWatch();

		\financialYear\ImportLib::confirmWarningOpening($data->e, POST('value', 'bool'));

		$fw->validate();

		if(POST('value', 'bool')) {
			\financialYear\ImportLib::queueTreatment($data->eStructure, $data->e);
		}

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_FINANCIAL_YEAR_IMPORT_WARNING, [
			'import' => $data->e,
			'type' => 'opening',
			'confirmed' => POST('value', 'bool'),
		]);

		throw new ReloadAction();

	}, addValidate: ['acceptUpdate'])
	// Relance le rapprochement bancaire d'un import terminé, depuis la page « Finir la reprise ». L'exercice
	// se relit en base avec l'import : celui de l'élément est écrasé par applyElement().
	->write('doAttach', function($data) {

		$fw = new FailWatch();

		\financialYear\ImportLib::requestAttach($data->eStructure, $data->e);

		$fw->validate();

		throw new ReloadAction('financialYear', 'Import::attachRequested');

	}, addValidate: ['acceptAttach'])
	// Tranche une égalité du rapprochement bancaire : l'opération et la ligne postées ne font que désigner un
	// choix, que ImportLib::attachTie() retrouve dans match()
	->write('doAttachTie', function($data) {

		$fw = new FailWatch();

		$cCashflowAttached = \financialYear\ImportLib::attachTie($data->eStructure, $data->e, POST('cashflow', 'int'), POST('operation', 'int'));

		$fw->validate();

		if($cCashflowAttached->count() === 1) {
			throw new ReloadAction('financialYear', 'Import::attachTieDone');
		} else {
			throw new ReloadAction('financialYear', 'Import::attachTieNeighbourDone', ['dates' => array_values($cCashflowAttached->getColumn('date'))]);
		}

	}, addValidate: ['acceptAttach'])
	// Retire un import terminé, depuis la page « Finir la reprise ». Les lignes lues ici ne font que vérifier, sous
	// verrou, que celles qui partent sont celles de l'import. La réponse mène à la liste des imports : la page de
	// l'exercice n'existe plus quand il ne lui reste aucun import terminé.
	->write('doWithdraw', function($data) {

		$fw = new FailWatch();

		\financialYear\ImportLib::withdraw($data->e, \financialYear\ImportLib::getOperations($data->e));

		$fw->validate();

		throw new RedirectAction(\structure\StructureUi::urlConnected('/financialYear/fec:import', $data->eStructure).'&success=financialYear\\Import::withdrawn');

	}, addValidate: ['acceptWithdraw'])
	->write('doConfirmWarningResume', function($data) {

		$fw = new FailWatch();

		\financialYear\ImportLib::confirmWarningResume($data->e, POST('value', 'bool'));

		$fw->validate();

		if(POST('value', 'bool')) {
			\financialYear\ImportLib::queueTreatment($data->eStructure, $data->e);
		}

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_FINANCIAL_YEAR_IMPORT_WARNING, [
			'import' => $data->e,
			'type' => 'resume',
			'confirmed' => POST('value', 'bool'),
		]);

		throw new ReloadAction();

	}, addValidate: ['acceptUpdate']);

new \financialYear\FinancialYearPage(function($data) {
	\structure\StructureLib::load($data, accounting: TRUE, summary: TRUE);
	$data->eStructure->validate('canAnalyzeAccounting');
})
	->read('view', function($data) {

		// Le livre des recettes n'a pas de comptabilité en partie double : le fichier ne
		// s'équilibrerait pas. Le menu ne le propose plus, cette garde ferme l'URL directe.
		if($data->e->isCashReceipts()) {
			throw new NotExistsAction();
		}

		$data->eStructureIdentity = \financialYear\FinancialYearLib::getIdentity($data->eStructure, $data->e);

		$data->fecInfo = \financialYear\FecLib::checkDataForFec($data->eStructureIdentity, $data->e);
		$data->fecInfo['cJournalCode'] = \journal\JournalCodeLib::deferred();

		$data->nOperationByFinancialYear = \journal\OperationLib::countByFinancialYears($data->eStructure['cFinancialYear']);

		throw new ViewAction($data);

	})
	->read('download', function($data) {

		if($data->e->isCashReceipts()) {
			throw new NotExistsAction();
		}

		$operations = \financialYear\FecLib::generate($data->e);
		$fecData = \financialYear\FecLib::formatFecData($operations);

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_FINANCIAL_YEAR_FEC_GENERATION, $data->e);

		$filename = \financialYear\FecLib::getFilename(\financialYear\FinancialYearLib::getIdentity($data->eStructure, $data->e), $data->e);

		throw new DataAction($fecData, 'text/plain', $filename.'.txt');

	})
	->read('downloadCsv', function($data) {

		if($data->e->isCashReceipts()) {
			throw new NotExistsAction();
		}

		$operations = \financialYear\FecLib::generate($data->e);

		// Formattage des nombres
		$line = 0;
		foreach($operations as &$lineFec) {

			$line++;
			if($line === 1) {
				continue;
			}
			foreach([\preaccounting\FecLib::FEC_COLUMN_DEBIT, \preaccounting\FecLib::FEC_COLUMN_CREDIT, \preaccounting\FecLib::FEC_COLUMN_DEVISE_AMOUNT] as $column) {
				$lineFec[$column] = \util\TextUi::csvNumber((float)$lineFec[$column]);
			}

		}

		$filename = \financialYear\FecLib::getFilename(\financialYear\FinancialYearLib::getIdentity($data->eStructure, $data->e), $data->e);

		throw new CsvAction($operations, $filename.'.csv');

	})
;

// Hors du bloc summary : la page est un geste de reprise, pas un document de l'exercice (SummarySentinel).
new \financialYear\FinancialYearPage(function($data) {
	\structure\StructureLib::load($data, accounting: TRUE);
	$data->eStructure->validate('canAnalyzeAccounting');
})
	// Finir la reprise d'un exercice importé : ce que l'import laisse à regarder ou à faire. L'exercice est celui
	// de l'élément, lu par son id dans la base de la structure.
	->read('finish', function($data) {

		if($data->e->isCashReceipts()) {
			throw new NotExistsAction();
		}

		$data->finish = \financialYear\ImportLib::getFinish($data->eStructure, $data->e);

		if($data->finish === []) {
			throw new NotExistsAction();
		}

		throw new ViewAction($data);

	})
	// Le panneau des opérations bancaires à plusieurs écritures possibles, ouvert depuis la page « Finir la reprise »
	->read('ties', function($data) {

		if($data->e->isCashReceipts()) {
			throw new NotExistsAction();
		}

		$data->ties = \financialYear\ImportLib::getTies($data->eStructure, $data->e);

		if($data->ties === []) {
			throw new NotExistsAction();
		}

		throw new ViewAction($data);

	})
;
