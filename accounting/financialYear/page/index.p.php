<?php
// La clôture et la refermeture au livre rendent le même écran : une seule préparation pour les deux.
// L'offre à montrer à la place du geste de clôture quand l'offre tenue ne l'ouvre pas, pendant un essai ; vide quand la clôture est ouverte.
$prepareCloseLock = function(\stdClass $data): array {

	if($data->eStructure->acceptFeature(\structure\Structure::FEATURE_CLOSING)) {
		return [];
	}

	return \structure\StructureLib::getFeatureOffer($data->eStructure, \structure\Structure::FEATURE_CLOSING);

};

$prepareCloseCashReceipts = function(\stdClass $data, array $checks, bool $isReclose) use($prepareCloseLock): void {

	$data->isReclose = $isReclose;
	$data->checks = \financialYear\ClosingLib::getCashReceiptsCloseChecks($data->eStructure, $data->e, $checks, array_merge(\financialYear\ClosingLib::CLOSE_REFUSALS_CASH_RECEIPTS, \financialYear\ClosingLib::CLOSE_WARNINGS_CASH_RECEIPTS));
	$data->summary = \financialYear\ClosingLib::summarizeChecks($data->checks);
	$data->hasVat = \structure\ConfigurationLib::getConfigurationForDate($data->eStructure, 'hasVat', $data->e['endDate']);
	$data->bookYears = \financialYear\ClosingLib::getBookYearsAtClose($data->e);
	$data->hasCashArchive = \cash\ArchiveLib::hasForFinancialYear($data->e);
	$data->hasSellingArchive = \selling\ArchiveLib::hasForFinancialYear($data->eStructure, $data->e);
	$data->closeLock = $prepareCloseLock($data);

};

new \financialYear\FinancialYearPage(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);
	$data->eStructure->validate('canManageAccounting');

})
	->create(function($data) {

		$data->cFinancialYearOpen = \financialYear\FinancialYearLib::getOpenFinancialYears();
		if($data->cFinancialYearOpen->count() >= \financialYear\FinancialYearSetting::MAX_FINANCIAL_YEAR_OPEN) {
			throw new NotExpectedAction('Cannot create a new financial year as there are already '.$data->cFinancialYearOpen->count().' financial years open');
		}

		// Une date d'opération qu'aucun exercice ne couvre propose l'exercice qui manque à côté d'elle,
		// sinon l'exercice qui suit le dernier.
		$date = \bank\Cashflow::GET('date', 'date');
		$missing = ($date !== NULL) ? \financialYear\FinancialYearLib::getMissingNearest($date) : [];

		if($missing === []) {
			$missing = \financialYear\FinancialYearLib::getNextFinancialYearDates() + ['eFinancialYearNeighbour' => \financialYear\FinancialYearLib::getLastFinancialYear()];
		}

		// Le voisin est l'élément mémoïsé de la requête, que les autres lectures d'exercice partagent :
		// la proposition s'en copie, elle ne l'écrit pas.
		$eFinancialYearNeighbour = $missing['eFinancialYearNeighbour'];

		$eFinancialYear = new \financialYear\FinancialYear([
			'startDate' => $missing['startDate'],
			'endDate' => $missing['endDate'],
		] + ($eFinancialYearNeighbour->notEmpty() ? $eFinancialYearNeighbour->extracts(['taxSystem', 'incomeTax', 'plan', 'accountingMode', 'accountingType', 'legalCategory', 'gaecFormat', 'associates']) : []));

		\financialYear\FinancialYearLib::proposeTaxSystem($data->eStructure, $eFinancialYear, $eFinancialYearNeighbour);
		\financialYear\FinancialYearLib::proposeIncomeTax($eFinancialYear);
		$eFinancialYear['eFinancialYearPrevious'] = \financialYear\FinancialYearLib::getPreviousFinancialYear($eFinancialYear);
		$data->e = $eFinancialYear;

		throw new ViewAction($data);

	})
;
new \financialYear\FinancialYearPage(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);


	$data->eStructure = \structure\Structure::getConnected()->validate('canManageAccounting');

	$data->cFinancialYearOpen = \financialYear\FinancialYearLib::getOpenFinancialYears();

	if($data->cFinancialYearOpen->count() >= 2) {
		throw new NotExpectedAction('Cannot create a new financial year as there are already '.$data->cFinancialYearOpen->count().' financial years open');
	}

})
	->getCreateElement(fn($data) => \financialYear\FinancialYearLib::getNewElementForCreate())
	->doCreate(function($data) {

		$success = $data->e->isCashReceipts() ? 'FinancialYear::createdCashReceipts' : 'FinancialYear::created';

		if(POST('origin') === 'operations') {
			throw new ReloadAction('financialYear', $success);
		}

		throw new RedirectAction(\structure\StructureUi::urlFinancialYear($data->e, $data->eStructure).'/etats-financiers?success=financialYear\\'.$success);

	});

new \financialYear\FinancialYearPage(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canObserveAccounting');

	if($data->eStructure->usesAccounting() === FALSE) {
		throw new RedirectAction('/comptabilite/parametrer?structure='.$data->eStructure['id']);
	}

})
	->applyElement(function($data, \financialYear\FinancialYear $e) {

		$e->validate('canUpdate');
		$data->eOld = clone $e;
		$e['eOld'] = $data->eOld;
		$e['nOperation'] = \journal\OperationLib::countByFinancialYear($e);

	})
	->update(function($data) {

		\financialYear\FinancialYearLib::proposeIncomeTax($data->e);

		$data->e['datesLock'] = \financialYear\FinancialYearLib::getDatesLock($data->e);
		$data->e['eFinancialYearPrevious'] = \financialYear\FinancialYearLib::getPreviousFinancialYear($data->e);
		$data->e['eFinancialYearNext'] = \financialYear\FinancialYearLib::getNextFinancialYear($data->e);
		$data->e['hasVatDeclared'] = \vat\DeclarationLib::getDeclaredBetween($data->e['startDate'], $data->e['endDate'])->notEmpty();

		throw new ViewAction($data);

	})
	->doUpdate(function($data) {

		throw new ReloadAction('financialYear', $data->e->isCashReceipts() ? 'FinancialYear::updatedCashReceipts' : 'FinancialYear::updated');

	})
	->doUpdateProperties('doUpdateGaec', ['gaecFormat', 'associates'], function($data) {

		throw new ReloadAction('financialYear', $data->e->isCashReceipts() ? 'FinancialYear::updatedCashReceipts' : 'FinancialYear::updated');

	})
	->doUpdateProperties('doUpdateIncomeTax', ['incomeTax'], function($data) {

		throw new ReloadAction('financialYear', $data->e->isCashReceipts() ? 'FinancialYear::updatedCashReceipts' : 'FinancialYear::updated');

	}, addValidate: ['acceptTaxReturn'])
	->write('doUpdateReelSimplifie', function($data) {

		$fw = new FailWatch();

		$data->e->build(['taxSystem'], ['taxSystem' => \financialYear\FinancialYear::BA_REEL_SIMPLIFIE]);

		$fw->validate();

		\financialYear\FinancialYearLib::update($data->e, ['taxSystem']);

		throw new ReloadAction('financialYear', 'FinancialYear::taxSystemSaved');

	}, addValidate: ['acceptConfirmTaxSystem'])
	->write('doConfirmTaxSystem', function($data) {

		\financialYear\FinancialYearLib::confirmTaxSystem($data->e);

		throw new ReloadAction('financialYear', 'FinancialYear::taxSystemSaved');

	}, addValidate: ['acceptConfirmTaxSystem'])
	->doUpdateProperties('doUpdateDebtBeyondOneYear', ['debtBeyondOneYear'], function($data) {

		$sheet = \overview\BalanceSheetModelLib::getSheet($data->e, new \financialYear\FinancialYear(), \financialYear\DocumentLib::CLOSING_PROVISIONAL, FALSE)['sheet'];

		$data->debtTermCurrent = \overview\BalanceSheetModelLib::getDebtTermCurrent($data->e, $sheet);
		$data->debtTermCurrent['loans'] = \loan\LoanSetting::acceptLinks($data->eStructure) ? \loan\LoanLib::getRemainingBeyondOneYear($data->e) : [];
		$data->isDebtBeyondOneYearEditable = $data->e->assertDebtBeyondOneYear();

		throw new ViewAction($data);

	}, addValidate: ['acceptDebtBeyondOneYear'])
	->doUpdateProperties('doUpdateSelfConsumptionVat', ['selfConsumptionVat'], function($data) {

		throw new ReloadAction('financialYear', 'FinancialYear::selfConsumptionVatSaved');

	}, addValidate: ['acceptSelfConsumptionVat'])
	->read('open', function($data) {

		\structure\Structure::validateConnected('canManageAccounting');

		$data->eFinancialYearPrevious = \financialYear\FinancialYearLib::getPreviousFinancialYear($data->e);

		// Mêmes conditions que OpeningLib::open(), pour que l'écran annonce exactement ce qui sera écrit
		$data->cOperation = \financialYear\OpeningLib::getRetainedEarningsToWrite($data->eFinancialYearPrevious, $data->e, '');

		$isEntryBalance = \financialYear\EntryBalanceLib::isEntryBalance($data->eFinancialYearPrevious, $data->e);
		$isBook = ($isEntryBalance and $data->eFinancialYearPrevious->isCashReceipts());
		$data->isFirstReal = \financialYear\EntryBalanceLib::isFirstReal($data->eFinancialYearPrevious, $data->e);

		$data->cOperationResult = ($data->eFinancialYearPrevious->notEmpty() and $isBook === FALSE)
			? \financialYear\OpeningLib::getResultOperation($data->eFinancialYearPrevious, $data->e, '', '')
			: new Collection();

		$data->result = ($data->eFinancialYearPrevious->notEmpty() and $isBook === FALSE)
			? \overview\IncomeStatementLib::computeResult($data->eFinancialYearPrevious)
			: 0.0;

		$data->summary = \financialYear\OpeningLib::summarizeOpening($data->cOperation, $data->cOperationResult);

		$data->isReversing = \financialYear\OpeningLib::isReversing($data->eFinancialYearPrevious, $data->e);

		// Sans extourne de tout le groupe, celle des saisies à la main se montre et se choisit encore.
		[$data->cJournalCode, $data->ccOperationReversed] = \financialYear\OpeningLib::getReversableData($data->eFinancialYearPrevious, $data->e, '');

		$data->accrualCarried = ($data->isReversing or $isBook)
			? ['receivable' => 0.0, 'debt' => 0.0]
			: \financialYear\OpeningLib::getAccrualCarried($data->eFinancialYearPrevious);

		// Seul le bilan d'entrée qui suit un livre attend des montants à saisir. Il se compose des valeurs que porte son
		// formulaire, par la règle de son recompte (vues doEntryBalanceMissing et doEntryBalanceDuration).
		if($isBook) {

			$entryScreen = \financialYear\EntryBalanceLib::getBookScreen($data->cOperation, $data->eFinancialYearPrevious, $data->e, \financialYear\EntryBalanceLib::getBookInput($data->cOperation));

			$data->entryGroups = $entryScreen['groups'];
			$data->entryTotals = $entryScreen['totals'];
			$data->entryMissing = $entryScreen['missing'];
			$data->entryMissingRules = $entryScreen['rules'];
			$data->entryOverdrafts = $entryScreen['overdrafts'];

		} else {

			$data->entryGroups = $isEntryBalance ? \financialYear\EntryBalanceLib::getGroups($data->cOperation, $data->cOperationResult) : NULL;
			$data->entryTotals = $data->summary;
			$data->entryMissing = 0;
			$data->entryMissingRules = [];
			$data->entryOverdrafts = [];

		}

		throw new ViewAction($data);

	}, addValidate: ['acceptOpen'])
	->write('doOpen', function($data) {

		$data->eFinancialYearPrevious = \financialYear\FinancialYearLib::getPreviousFinancialYear($data->e);
		if($data->eFinancialYearPrevious->notEmpty() and $data->eFinancialYearPrevious->isClosed() === FALSE) {
			throw new NotExpectedAction('Unable to open a financialYear if the previous one is not closed');
		}

		// Les valeurs retenues du bilan d'entrée se valident avant la transaction de l'ouverture.
		$entryCorrections = \financialYear\EntryBalanceLib::isEntryBalance($data->eFinancialYearPrevious, $data->e)
			? \financialYear\EntryBalanceLib::buildCorrections($data->eFinancialYearPrevious, $data->e, $_POST)
			: [];

		\financialYear\FinancialYearLib::openFinancialYear($data->e, POST('journalCode', 'array'), $entryCorrections);

		// Generate PDFs
		\financialYear\DocumentLib::regenerateAll($data->eStructure, $data->e, [\financialYear\DocumentLib::OPENING, \financialYear\DocumentLib::OPENING_DETAILED]);

		throw new RedirectAction(\structure\StructureUi::urlFinancialYear($data->e, $data->eStructure).'/etats-financiers/?success=financialYear\\FinancialYear::open');

	}, addValidate: ['acceptOpen'])
	->read('entryBalanceDuration', function($data) {

		$data->eAsset = \financialYear\EntryBalanceLib::getResumedAsset($data->e, GET('asset', 'int'));
		$data->duration = GET('duration', '?int');
		$data->isFirstReal = \financialYear\EntryBalanceLib::isFirstReal(\financialYear\FinancialYearLib::getPreviousFinancialYear($data->e), $data->e);

		throw new ViewAction($data);

	}, addValidate: ['acceptOpen'])
	->write('doEntryBalanceDuration', function($data) {

		$data->eFinancialYearPrevious = \financialYear\FinancialYearLib::getPreviousFinancialYear($data->e);
		$eAsset = \financialYear\EntryBalanceLib::getResumedAsset($data->e, POST('asset', 'int'));

		$data->isFirstReal = \financialYear\EntryBalanceLib::isFirstReal($data->eFinancialYearPrevious, $data->e);
		$data->eOperation = \financialYear\EntryBalanceLib::getAssetOperation($eAsset, $data->eFinancialYearPrevious, $data->e, NULL);

		$fw = new \FailWatch();

		$duration = \financialYear\EntryBalanceLib::buildDuration($data->eOperation, $_POST, $data->isFirstReal);

		$fw->validate();

		$data->eOperation = \financialYear\EntryBalanceLib::getAssetOperation($eAsset, $data->eFinancialYearPrevious, $data->e, $duration);

		// L'écran se recompte avec ce qu'il porte déjà et la durée du panneau.
		$data->entryPreview = \financialYear\EntryBalanceLib::getBookPreview($data->eFinancialYearPrevious, $data->e, $_POST);

		throw new ViewAction($data);

	}, addValidate: ['acceptOpen'])
	->write('doEntryBalanceMissing', function($data) {

		$data->eFinancialYearPrevious = \financialYear\FinancialYearLib::getPreviousFinancialYear($data->e);
		$data->isFirstReal = \financialYear\EntryBalanceLib::isFirstReal($data->eFinancialYearPrevious, $data->e);

		$data->entryPreview = \financialYear\EntryBalanceLib::getBookPreview($data->eFinancialYearPrevious, $data->e, $_POST);

		throw new ViewAction($data);

	}, addValidate: ['acceptOpen'])
;

new \financialYear\FinancialYearPage(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE, summary: TRUE);

	$data->eStructure->validate('canAnalyzeAccounting');

	if($data->eStructure->usesAccounting() === FALSE) {
		throw new RedirectAction('/comptabilite/parametrer?structure='.$data->eStructure['id']);
	}

})
	->read('attestation', function($data) {

		// L'attestation porte sur le fichier FEC : sans fichier à attester, elle n'a pas d'objet. Sans personne pour attester non plus.
		if(
			$data->e->isCashReceipts() or
			\financialYear\FinancialYearSetting::hasFecAttestation() === FALSE
		) {
			throw new NotExistsAction();
		}

		$content = \financialYear\FecPdfLib::generateAttestation($data->eStructure);

		$filename = new \financialYear\PdfUi()->getFilename($data->e, 'fec-attestation');

		throw new \PdfAction($content, $filename);
	// Le droit se pose dans l'initialiseur : FinancialYear::canRead() demande le rôle Comptable, que le rôle d'analyse n'a pas.
	}, validate: ['acceptRead'])
;

new \financialYear\FinancialYearPage(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canManageAccounting');

	if($data->eStructure->usesAccounting() === FALSE) {
		throw new RedirectAction('/comptabilite/parametrer?structure='.$data->eStructure['id']);
	}

})
	->read('close', function($data) use($prepareCloseCashReceipts, $prepareCloseLock) {

		if(\financialYear\HasVatLib::prepare($data, $data->e, 'closing')) {
			throw new ViewAction($data, ':closeHasVatGate');
		}

		if($data->e->isCashReceipts()) {

			$checks = \financialYear\ClosingLib::getCashReceiptsChecks($data->eStructure, $data->e);

			// La carte de l'exercice ne montre le bouton que si la clôture est possible : une adresse
			// ouverte à la main sur un exercice qui ne l'est pas revient à la synthèse, qui dit pourquoi.
			if(
				$data->e->acceptClose() === FALSE or
				\financialYear\ClosingLib::getCashReceiptsFailing($checks, \financialYear\ClosingLib::CLOSE_REFUSALS_CASH_RECEIPTS) !== []
			) {
				throw new RedirectAction(\structure\StructureUi::urlFinancialYear($data->e, $data->eStructure).'/etats-financiers/');
			}

			$prepareCloseCashReceipts($data, $checks, FALSE);

			throw new ViewAction($data, ':closeCashReceipts');

		}

		$data->isSimulation = $data->e->isClosingSimulation();

		// L'onglet ouvert, quand l'URL en porte un : c'est ce qui le fait survivre à un rechargement
		// et à une action qui rend la main sur cet écran. Une valeur inconnue est ignorée, l'écran
		// retombant sur la première étape à traiter.
		$data->tab = GET('tab');

		// Le livre journal renvoie ici par le groupe d'une écriture de clôture : c'est la ligne du
		// point qui le porte qui dit lequel l'a écrit. Un groupe qu'aucun point ne revendique ouvre
		// l'écran comme d'habitude.
		$eReconciliationRequested = (GET('hash') !== '')
			? \financialYear\ReconciliationLib::getByHash($data->e, GET('hash'))
			: new \financialYear\Reconciliation();

		// Un point qui n'a pas encore écrit de groupe se demande par sa clé, qu'aucune pile ne
		// revendique quand elle est inconnue.
		if($eReconciliationRequested->notEmpty()) {
			$data->checkRequested = $eReconciliationRequested['checkKey'];
		} else if(GET('check') !== '') {
			$data->checkRequested = GET('check');
		} else {
			$data->checkRequested = NULL;
		}

		$checksData = \financialYear\ClosingLib::getChecksData($data->eStructure, $data->e);

		// Ce que la vue réutilise de la préparation, plutôt que de le recalculer
		$data->accountsToSettle = $checksData['accountsToSettle'];
		$data->cAsset = $checksData['cAsset'];
		$data->cAssetGrant = $checksData['cAssetGrant'];
		$data->cOperationUnbalanced = $checksData['cOperationUnbalanced'];

		$data->checks = \financialYear\ClosingLib::getScreenChecks($data->eStructure, $data->e, $checksData);

		$data->summary = \financialYear\ClosingLib::summarizeChecks($data->checks);

		$data->isReviewOpen = \financialYear\FinancialYearSetting::isReviewOpen(\user\ConnectionLib::getOnline(), $data->eStructure);

		// La question de la revue manuelle d'où l'on vient, pour y revenir : une clé hors du
		// référentiel, ou une revue fermée à l'utilisateur, laisse le retour habituel.
		$data->question = ($data->isReviewOpen and array_key_exists(GET('question'), \financialYear\ReviewLib::QUESTIONS)) ? GET('question') : NULL;

		$data->closeLock = $prepareCloseLock($data);

		throw new ViewAction($data);

	// Sans bilan d'ouverture, l'écran ne peut rien dire de juste : les comptes de bilan n'ont pas
	// reçu le report du passé, et les rapprochements annoncent des écarts qui ne sont que ce report
	// manquant. Le bouton de clôture est déjà masqué dans ce cas, mais l'adresse restait atteignable.
	}, addValidate: ['acceptCloseScreen'])
	->write('doToggleCheck', function($data) {

		$fw = new FailWatch();

		\financialYear\HasVatLib::check($data->eStructure, $data->e);

		$checkKey = POST('checkKey');

		// La signature se calcule sur le point tel qu'il est maintenant, pas sur ce que le
		// navigateur a envoyé : c'est la seule source qu'on puisse croire.
		$checks = \financialYear\ClosingLib::getChecks($data->eStructure, $data->e, \financialYear\ClosingLib::getChecksData($data->eStructure, $data->e));

		$check = NULL;

		foreach($checks as $candidate) {
			if($candidate['key'] === $checkKey) {
				$check = $candidate;
			}
		}

		// Un point bloquant ou conforme ne se coche pas : le premier n'a rien à déclarer, le second
		// est déjà tranché par le calcul.
		if(
			$check === NULL or
			in_array($check['status'], [\financialYear\ClosingLib::STATUS_INFO, \financialYear\ClosingLib::STATUS_WATCH]) === FALSE
		) {
			\Fail::log('FinancialYear::checkNotVerifiable');
		}

		$fw->validate();

		// Le bouton porte son intention plutôt que de basculer : un point périmé affiche « j'ai
		// vérifié », et une bascule aveugle y aurait supprimé la coche au lieu de la rafraîchir.
		if(POST('verified', 'bool')) {
			\financialYear\CheckLib::verify($data->e, $checkKey, \financialYear\ClosingLib::getCheckSignature($check));
		} else {
			\financialYear\CheckLib::unverify($data->e, $checkKey);
		}

		throw new ReloadAction('financialYear', 'FinancialYear::checked');

	}, addValidate: ['acceptCheck'])
	// Ce que dit la pièce extérieure, pour les points que le logiciel ne tient que d'un côté : les
	// cotisations appelées sur l'avis MSA, le capital restant dû de chaque tableau d'amortissement.
	->write('doReconcile', function($data) {

		$fw = new FailWatch();

		\financialYear\HasVatLib::check($data->eStructure, $data->e);

		$checkKey = POST('checkKey');

		// Le point est relu ici et non reçu du navigateur : c'est lui qui dit quels comptes existent,
		// et c'est la seule source qu'on puisse croire sur ce qu'un exercice mouvemente réellement.
		$check = NULL;

		if(in_array($checkKey, \financialYear\ReconciliationLib::CHECK_KEYS)) {

			$checks = \financialYear\ClosingLib::getChecks($data->eStructure, $data->e, \financialYear\ClosingLib::getChecksData($data->eStructure, $data->e));

			foreach($checks as $candidate) {
				if($candidate['key'] === $checkKey) {
					$check = $candidate;
				}
			}

		}

		if($check === NULL) {
			\Fail::log('Reconciliation::checkNotReconcilable');
		}

		$fw->validate();

		// Deux passes : tout construire, puis tout écrire. Un montant refusé sur la sixième ligne ne
		// doit pas laisser les cinq premières enregistrées et le reste non, sur un écran qui affiche
		// un total d'écarts.
		$cReconciliation = new Collection();

		foreach(\financialYear\ReconciliationLib::getAccountLabels($check) as $accountLabel) {

			$amount = $_POST['amount'][$accountLabel] ?? '';

			// Une ligne laissée vide n'est pas une erreur : c'est un tableau d'amortissement qu'on n'a
			// pas encore, et il est normal d'enregistrer les autres sans lui. Elle est donc ignorée, et
			// non retirée — vider un champ ne supprime rien. Le retrait par champ vidé existait ; il
			// n'annonçait rien, et une sélection malheureuse suivie d'un enregistrement effaçait un
			// rapprochement sans rien demander, là où la pièce voisine se supprime par un bouton nommé.
			if((string)$amount === '') {
				continue;
			}

			if(\financialYear\ReconciliationLib::acceptAmount($checkKey, $check['balances'][$accountLabel]) === FALSE) {
				\Fail::log('Reconciliation::amountNotComparable');
				continue;
			}

			$eReconciliation = new \financialYear\Reconciliation([
				'financialYear' => $data->e,
				'checkKey' => $checkKey,
				'accountLabel' => $accountLabel,
			]);

			// buildIndex nomme ses erreurs amount[<compte>] : c'est ce qui rattache le message à la
			// ligne de l'emprunt fautif plutôt qu'au bandeau global.
			$eReconciliation->buildIndex(['amount'], $_POST, $accountLabel);

			$cReconciliation[$accountLabel] = $eReconciliation;

		}

		// Un envoi sans un seul montant ne dit rien, et le refuser franchement vaut mieux que de
		// recharger l'écran à l'identique en annonçant un enregistrement qui n'a rien enregistré. Une
		// ligne déjà refusée a dit pourquoi rien ne s'enregistre, un second message la contredirait.
		if($cReconciliation->empty() and $fw->ok()) {
			\Fail::log('Reconciliation::nothingToRecord');
		}

		$fw->validate();

		foreach($cReconciliation as $accountLabel => $eReconciliation) {
			\financialYear\ReconciliationLib::record($data->e, $checkKey, $accountLabel, $eReconciliation);
		}

		// Les montants confrontés sont journalisés ici plutôt que dans ReconciliationLib, dont record()
		// est appelé une fois par compte : le geste est l'enregistrement entier, pas chaque ligne.
		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_FINANCIAL_YEAR_RECONCILE, [
			'financialYear' => $data->e,
			'checkKey' => $checkKey,
			'nAccount' => $cReconciliation->count(),
			'source' => \financialYear\Reconciliation::MANUAL,
		]);

		throw new ReloadAction('financialYear', 'Reconciliation::recorded');

	}, addValidate: ['acceptCheck'])
	// Les FNP et FAE telles que l'écran les a cochées et saisies : l'écriture qu'un clic passerait, et
	// la marge du point, rendues avant tout clic pour que ce qui est affiché soit ce qui sera écrit.
	->read('accrualEntry', function($data) {

		$fw = new FailWatch();

		$checksData = \financialYear\ClosingLib::getChecksData($data->eStructure, $data->e);
		$checks = \financialYear\ClosingLib::getChecks($data->eStructure, $data->e, $checksData);

		$check = NULL;

		foreach($checks as $candidate) {
			if($candidate['key'] === \financialYear\ReconciliationLib::CHECK_ACCRUAL) {
				$check = $candidate;
			}
		}

		if($check === NULL) {
			\Fail::log('Reconciliation::checkNotReconcilable');
		}

		$fw->validate();

		$candidates = \financialYear\ClosingAccrualLib::applyProofAccounts($data->e, $check['candidates'], $checksData['cAccountPlan'], $_POST);
		$candidates = \financialYear\ClosingAccrualLib::applySelection($candidates, POST('candidate', 'array'));
		$manualCandidates = \financialYear\ClosingAccrualLib::getManualCandidates($data->e, $checksData['cAccountPlan'], $checksData['hasVat'], $candidates, $_POST);

		$fw->validate();

		$check['candidates'] = $candidates;
		$check['manualCandidates'] = $manualCandidates;

		$check = \financialYear\ClosingAccrualLib::getEntryData($candidates, $manualCandidates, $check['cOperationWritten'], $checksData['cAccountPlan'], $data->e) + $check;

		$check = \financialYear\ClosingLib::withCheck($check, \financialYear\CheckLib::getByFinancialYear($data->e));

		$manualPartials = \financialYear\ClosingAccrualLib::getManualPartials($checksData['hasVat'], $_POST);

		$data->check = \financialYear\ClosingAccrualLib::getScreenData($data->e, $check, $manualPartials) + $check;
		$data->isAdding = POST('add', 'bool');
		$data->family = POST('addFamily', [\financialYear\ClosingAccrualLib::FAMILY_SUPPLIER, \financialYear\ClosingAccrualLib::FAMILY_CUSTOMER], \financialYear\ClosingAccrualLib::FAMILY_SUPPLIER);
		$data->index = POST('index', 'int');

		throw new ViewAction($data);

	}, method: 'post', addValidate: ['acceptCheck'])
	// Les CCA et PCA de même, plus les lignes saisies que le serveur a complétées : une écriture
	// choisie pose le début de sa période et sa part, et la ligne se remontre ainsi remplie.
	->read('deferralEntry', function($data) {

		$fw = new FailWatch();

		$checksData = \financialYear\ClosingLib::getChecksData($data->eStructure, $data->e);
		$checks = \financialYear\ClosingLib::getChecks($data->eStructure, $data->e, $checksData);

		$check = NULL;

		foreach($checks as $candidate) {
			if($candidate['key'] === \financialYear\ReconciliationLib::CHECK_DEFERRAL) {
				$check = $candidate;
			}
		}

		if($check === NULL) {
			\Fail::log('Reconciliation::checkNotReconcilable');
		}

		$fw->validate();

		$candidates = \financialYear\ClosingDeferralLib::applySelection($check['candidates'], POST('candidate', 'array'));
		$manualRows = \financialYear\ClosingDeferralLib::getManualRows($data->e, $_POST, $candidates);
		$manualCandidates = \financialYear\ClosingDeferralLib::getManualCandidates($data->e, $manualRows, isPreview: TRUE);

		$fw->validate();

		$check['candidates'] = $candidates;
		$check['manualCandidates'] = $manualCandidates;

		$data->check = \financialYear\ClosingDeferralLib::getEntryData($candidates, $manualCandidates, $check['cOperationWritten'], $checksData['cAccountPlan'], $data->e) + $check;
		$data->manualRows = array_filter($manualRows, fn($row) => $row['isFilled']);
		$data->isAdding = POST('add', 'bool');
		$data->index = POST('index', 'int');
		$data->family = POST('addFamily', [\financialYear\ClosingDeferralLib::FAMILY_CHARGE, \financialYear\ClosingDeferralLib::FAMILY_PRODUCT], \financialYear\ClosingDeferralLib::FAMILY_CHARGE);

		throw new ViewAction($data);

	}, method: 'post', addValidate: ['acceptCheck'])
	->read('saleBreakdownEntry', function($data) {

		$fw = new FailWatch();

		$checksData = \financialYear\ClosingLib::getChecksData($data->eStructure, $data->e);

		if($checksData['trialBalanceSaleBreakdown'] === NULL) {
			\Fail::log('Reconciliation::checkNotReconcilable');
		}

		$fw->validate();

		$targets = \financialYear\ClosingSaleBreakdownLib::getTargets($checksData['cAccountPlan']);
		$amounts = \financialYear\ClosingSaleBreakdownLib::getPostedAmounts($targets, POST('amount', 'array'));

		$data->check = \financialYear\ClosingLib::getSaleBreakdownCheck($checksData, $amounts);

		throw new ViewAction($data);

	}, method: 'post', addValidate: ['acceptCheck'])
	->read('privateShareEntry', function($data) {

		$fw = new FailWatch();

		$checksData = \financialYear\ClosingLib::getChecksData($data->eStructure, $data->e);

		if($checksData['privateShare'] === NULL) {
			\Fail::log('Reconciliation::checkNotReconcilable');
		}

		$fw->validate();

		$check = \financialYear\ClosingLib::getPrivateShareCheck($data->e, $checksData);
		$rates = \financialYear\ClosingPrivateShareLib::getPostedRates($check['privateShares'], $check['partners'], POST('rate', 'array'));

		$data->check = \financialYear\ClosingLib::getPrivateShareCheck($data->e, $checksData, $rates);

		throw new ViewAction($data);

	}, method: 'post', addValidate: ['acceptCheck'])
	// Passe l'écriture qui régularise un écart, ou la refait si le montant confronté a changé depuis.
	->write('doWriteReconciliationEntry', function($data) {

		$fw = new FailWatch();

		\financialYear\HasVatLib::check($data->eStructure, $data->e);

		$checkKey = POST('checkKey');
		$reference = POST('reference');

		// Le point est relu ici : l'écart, les comptes et le montant viennent de la comptabilité du
		// moment, jamais du navigateur. Entre l'affichage et le clic, une écriture a pu bouger.
		$check = NULL;

		if(in_array($checkKey, \financialYear\ReconciliationLib::CHECK_KEYS)) {

			$checksData = \financialYear\ClosingLib::getChecksData($data->eStructure, $data->e);
			$checks = \financialYear\ClosingLib::getChecks($data->eStructure, $data->e, $checksData);

			foreach($checks as $candidate) {
				if($candidate['key'] === $checkKey) {
					$check = $candidate;
				}
			}

		}

		if($check === NULL) {
			\Fail::log('Reconciliation::checkNotReconcilable');
		}

		$fw->validate();

		// Les FNP et FAE ne se confrontent à aucune pièce : le point ne porte qu'un groupe d'écritures,
		// relu des candidates du moment, et une seule ligne, sans montant, en garde le hash.
		if($checkKey === \financialYear\ReconciliationLib::CHECK_ACCRUAL) {

			// Les cases et les lignes saisies viennent du formulaire, les montants des candidates de la
			// comptabilité du moment : ce qui est posté ne dit que ce qui est retenu.
			$candidates = \financialYear\ClosingAccrualLib::applyProofAccounts($data->e, $check['candidates'], $checksData['cAccountPlan'], $_POST);
			$candidates = \financialYear\ClosingAccrualLib::applySelection($candidates, POST('candidate', 'array'));
			$manualCandidates = \financialYear\ClosingAccrualLib::getManualCandidates($data->e, $checksData['cAccountPlan'], $checksData['hasVat'], $candidates, $_POST);

			$fw->validate();

			$entry = \financialYear\ClosingAccrualLib::getEntryData($candidates, $manualCandidates, $check['cOperationWritten'], $checksData['cAccountPlan'], $data->e)['entry'];

			// Rien de coché sur un groupe passé le retire : c'est la reprise. Rien de coché sans groupe
			// n'a rien à passer.
			if($entry === [] and $check['isWritten'] === FALSE) {
				\Fail::log('Reconciliation::noAccrualToWrite');
			}

			$fw->validate();

			$eReconciliation = \financialYear\ReconciliationLib::getEntryHolder($data->e, \financialYear\ReconciliationLib::CHECK_ACCRUAL, \financialYear\ReconciliationLib::CHECK_ACCRUAL);

			if(\journal\OperationLib::isValidated([$eReconciliation['hash']])) {
				\Fail::log('Reconciliation::entryValidated');
			}

			$fw->validate();

			\financialYear\ClosingAccrualLib::writeEntry(
				$data->e,
				$eReconciliation,
				$candidates,
				$entry,
				\financialYear\FinancialYearUi::getReconciliationDescription($checkKey, $data->e)
			);

			throw new ReloadAction('financialYear', 'Reconciliation::entryWritten');

		}

		// Les CCA et PCA de même, et la clôture garde en plus la mémoire de ce qu'elle reporte, un
		// report par ligne écrite, que la clôture suivante relira.
		if($checkKey === \financialYear\ReconciliationLib::CHECK_DEFERRAL) {

			$candidates = \financialYear\ClosingDeferralLib::applySelection($check['candidates'], POST('candidate', 'array'));
			$manualCandidates = \financialYear\ClosingDeferralLib::getManualCandidates($data->e, \financialYear\ClosingDeferralLib::getManualRows($data->e, $_POST, $candidates), isPreview: FALSE);

			$fw->validate();

			$selected = \financialYear\ClosingDeferralLib::getSelected($candidates, $manualCandidates);
			$entry = \financialYear\ClosingDeferralLib::getEntryLines($selected, $checksData['cAccountPlan'], $data->e);

			if($entry === [] and $check['isWritten'] === FALSE) {
				\Fail::log('Reconciliation::noDeferralToWrite');
			}

			$fw->validate();

			$eReconciliation = \financialYear\ReconciliationLib::getEntryHolder($data->e, \financialYear\ReconciliationLib::CHECK_DEFERRAL, \financialYear\ReconciliationLib::CHECK_DEFERRAL);

			if(\journal\OperationLib::isValidated([$eReconciliation['hash']])) {
				\Fail::log('Reconciliation::entryValidated');
			}

			$fw->validate();

			\financialYear\ClosingDeferralLib::writeEntry(
				$data->e,
				$eReconciliation,
				$selected,
				$entry,
				\financialYear\FinancialYearUi::getReconciliationDescription($checkKey, $data->e)
			);

			throw new ReloadAction('financialYear', 'Reconciliation::entryWritten');

		}

		if($checkKey === \financialYear\ReconciliationLib::CHECK_SALE_BREAKDOWN) {

			$amounts = \financialYear\ClosingSaleBreakdownLib::getPostedAmounts($check['saleTargets'], POST('amount', 'array'));
			$check = \financialYear\ClosingLib::getSaleBreakdownCheck($checksData, $amounts);

			if($check['remaining'] !== 0.0) {
				\Fail::log('Reconciliation::saleBreakdownRemaining');
			} else if($check['entry'] === []) {
				\Fail::log('Reconciliation::noSaleBreakdownToWrite');
			}

			$fw->validate();

			$eReconciliation = \financialYear\ReconciliationLib::getEntryHolder($data->e, \financialYear\ReconciliationLib::CHECK_SALE_BREAKDOWN, \financialYear\ReconciliationLib::CHECK_SALE_BREAKDOWN);

			if(\journal\OperationLib::isValidated([$eReconciliation['hash']])) {
				\Fail::log('Reconciliation::entryValidated');
			}

			$fw->validate();

			\financialYear\ReconciliationLib::writeEntry(
				$data->e,
				$eReconciliation,
				$check['entry'],
				\financialYear\FinancialYearUi::getReconciliationDescription($checkKey, $data->e)
			);

			throw new ReloadAction('financialYear', 'Reconciliation::entryWritten');

		}

		// La part privée a un groupe par charge : le geste les passe tous, et retire celui d'une charge
		// ramenée à zéro.
		if($checkKey === \financialYear\ReconciliationLib::CHECK_PRIVATE_SHARE) {

			$rates = \financialYear\ClosingPrivateShareLib::getPostedRates($check['privateShares'], $check['partners'], POST('rate', 'array'));

			\financialYear\ClosingPrivateShareLib::checkRates($rates);

			$check = \financialYear\ClosingLib::getPrivateShareCheck($data->e, $checksData, $rates);

			if($check['entry'] === [] and $check['isWritten'] === FALSE) {
				\Fail::log('Reconciliation::noPrivateShareToWrite');
			}

			// Le geste réécrit ou retire chaque groupe du point : une seule charge validée le refuse en entier
			if(\journal\OperationLib::isValidated($check['cReconciliation']->getColumn('hash'))) {
				\Fail::log('Reconciliation::entryValidated');
			}

			$fw->validate();

			\financialYear\ClosingPrivateShareLib::writeEntry(
				$data->e,
				$check['cReconciliation'],
				$check['entryGroups'],
				\financialYear\FinancialYearUi::getReconciliationDescription($checkKey, $data->e)
			);

			throw new ReloadAction('financialYear', 'Reconciliation::entryWritten');

		}

		// La TVA ne régularise pas un écart, elle vire ses comptes : son écriture est unique, ne dépend
		// d'aucune ligne confrontée, et se propose avant toute saisie. La ligne qui en portera le hash
		// est donc créée à la volée, sans montant.
		if($checkKey === \financialYear\ReconciliationLib::CHECK_VAT) {

			// La destination du crédit est relue ici et non reprise du point : le point la calcule avec
			// ce que la déclaration ou l'écriture précédente disaient, et c'est bien ce qu'on veut quand
			// elles ont tranché. Quand elles n'ont rien dit, c'est le bouton cliqué qui décide, et lui
			// seul le sait.
			$destination = POST('destination');

			if(in_array($destination, [\financialYear\ReconciliationLib::VAT_REPORT, \financialYear\ReconciliationLib::VAT_REFUND], TRUE) === FALSE) {
				\Fail::log('Reconciliation::vatDestinationUnknown');
			}

			$fw->validate();

			$entry = \financialYear\ClosingLib::getVatEntryLines($check, $destination);
			$eReconciliation = ($entry === [])
				? new \financialYear\Reconciliation()
				: \financialYear\ReconciliationLib::getEntryHolder($data->e, \financialYear\ReconciliationLib::CHECK_VAT, end($entry)['accountLabel']);

			if($entry === []) {
				\Fail::log('Reconciliation::noEntryToWrite');
			} else if(\journal\OperationLib::isValidated([$eReconciliation['hash']])) {
				\Fail::log('Reconciliation::entryValidated');
			}

			$fw->validate();

			\financialYear\ReconciliationLib::writeEntry(
				$data->e,
				$eReconciliation,
				$entry,
				\financialYear\FinancialYearUi::getReconciliationDescription($checkKey, $data->e)
			);

			throw new ReloadAction('financialYear', 'Reconciliation::entryWritten');

		}

		[$gap, $entry, $eReconciliation] = \financialYear\ClosingLib::getReconciliationEntry($check, $reference);

		// Deux causes de refus, et elles ne disent pas la même chose : un compte qui n'appartient pas
		// au point, ou un écart que le logiciel ne sait pas régulariser tout seul.
		if($eReconciliation->empty()) {
			\Fail::log('Reconciliation::accountNotReconcilable');
		} else if($entry === []) {
			\Fail::log('Reconciliation::noEntryToWrite');
		} else if(\journal\OperationLib::isValidated([$eReconciliation['hash']])) {
			\Fail::log('Reconciliation::entryValidated');
		}

		$fw->validate();

		// La part d'assurance est recalculée ici et non reprise du navigateur : elle décide de deux
		// lignes d'écriture, et une valeur au-delà de l'écart déséquilibrerait le journal.
		$insurance = (float)POST('insurance');

		if($insurance < 0 or round($insurance, 2) > round(abs($gap), 2)) {
			\Fail::log('Reconciliation::insuranceOutOfBounds');
		}

		$fw->validate();

		$entry = \financialYear\ClosingLib::getReconciliationEntryLines($check, $reference, $insurance);

		\financialYear\ReconciliationLib::writeEntry(
			$data->e,
			$eReconciliation,
			$entry,
			\financialYear\FinancialYearUi::getReconciliationDescription($checkKey, $data->e)
		);

		throw new ReloadAction('financialYear', 'Reconciliation::entryWritten');

	}, addValidate: ['acceptCheck'])
	->write('doReconcileFile', function($data) {

		// Envoi en ajax et non par un formulaire classique : l'écran de clôture est déjà un
		// formulaire, et un second ne peut pas s'y imbriquer. Le fichier arrive donc en FormData,
		// ce qui laisse is_uploaded_file() vrai et $_FILES rempli comme pour n'importe quel envoi.
		$fw = new FailWatch();

		[$type, $reference] = \financialYear\ClosingLib::getReconciliationFileTarget($data->eStructure, $data->e, POST('checkKey'), POST('reference'));

		// La cible se contrôle avant le dépôt, pas après : store() écrirait dix mégaoctets sous un
		// type vide avant que le FailWatch n'ait la parole.
		if($fw->ok()) {
			\financialYear\FileLib::store($data->e, $type, $_FILES['reconciliationFile'] ?? [], $reference);
		}

		$fw->validate();

		// L'avis porte le montant que la clôture demande : le lire évite de le recopier. Après le
		// dépôt et jamais avant, pour que la pièce reste enregistrée même si la lecture échoue — ce
		// qu'elle fait en silence sur un format inconnu.
		$read = FALSE;

		if($type === \financialYear\FileLib::TYPE_SOCIAL) {

			$amount = \financialYear\StatementReaderLib::readSocialAmount(
				\financialYear\FileLib::getContent(\financialYear\FileLib::getByType($data->e, $type, $reference)) ?? ''
			);

			if($amount !== NULL) {
				$read = \financialYear\ReconciliationLib::recordExtracted($data->e, POST('checkKey'), $reference, $amount);
			}

		}

		if($read) {

			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_FINANCIAL_YEAR_RECONCILE, [
				'financialYear' => $data->e,
				'checkKey' => POST('checkKey'),
				'nAccount' => 1,
				'source' => \financialYear\Reconciliation::EXTRACTED,
			]);

		}

		throw new ReloadAction('financialYear', $read ? 'Reconciliation::fileRead' : 'Reconciliation::fileStored');

	}, addValidate: ['acceptCheck'])
	->write('doDeleteReconcileFile', function($data) {

		$fw = new FailWatch();

		[$type, $reference] = \financialYear\ClosingLib::getReconciliationFileTarget($data->eStructure, $data->e, POST('checkKey'), POST('reference'));

		$fw->validate();

		\financialYear\FileLib::deleteByType($data->e, $type, $reference);

		throw new ReloadAction('financialYear', 'Reconciliation::fileDeleted');

	}, addValidate: ['acceptCheck'])
	->read('downloadReconcileFile', function($data) {

		[$type, $reference] = \financialYear\ClosingLib::getReconciliationFileTarget($data->eStructure, $data->e, GET('checkKey'), GET('reference'));

		// Une lecture n'a pas de FailWatch pour recueillir le refus : le type vide en est la trace,
		// et une pièce qu'on ne sait pas situer est une pièce qui n'existe pas.
		if($type === '') {
			throw new NotExistsAction();
		}

		$eFile = \financialYear\FileLib::getByType($data->e, $type, $reference);

		$content = \financialYear\FileLib::getContent($eFile);

		if($content === NULL) {
			throw new NotExistsAction();
		}

		throw new DataAction($content, 'application/octet-stream', $eFile['name'] ?? $type);

	}, addValidate: ['acceptCheck'])
	->write('doClose', function($data) {

		\structure\StructureLib::validateFeature($data->eStructure, \structure\Structure::FEATURE_CLOSING);

		$fw = new FailWatch();

		\financialYear\HasVatLib::check($data->eStructure, $data->e);

		$fw->validate();

		$isDone = \financialYear\ClosingLib::closeFinancialYear($data->eStructure, $data->e);

		// closeFinancialYear() journalise la cause exacte de chaque refus : validate() les remonte
		// toutes à l'écran d'un coup.
		$fw->validate();

		if($isDone) {
			throw new RedirectAction(\structure\StructureUi::urlFinancialYear($data->e, $data->eStructure).'/etats-financiers/?success=financialYear\\FinancialYear::'.($data->e->isCashReceipts() ? 'closedCashReceipts' : 'closed'));
		}

		// Filet : un refus qui n'aurait journalisé aucune cause resterait sinon sans message
		throw new FailAction('financialYear\FinancialYear::notClosed');

	}, addValidate: ['acceptClose'])
	->doDelete(function($data) {

		$success = $data->e->isCashReceipts() ? 'FinancialYear::deletedCashReceipts' : 'FinancialYear::deleted';

		$eFinancialYear = \financialYear\FinancialYearLib::getLastFinancialYear();

		if($eFinancialYear->notEmpty()) {
			throw new RedirectAction(\structure\StructureUi::urlFinancialYear($eFinancialYear, $data->eStructure).'/journal/livre-journal?success=financialYear\\'.$success);
		}

		throw new RedirectAction('/comptabilite/parametrer?structure='.$data->eStructure['id'].'&success=financialYear\\'.$success);

	})
	;

new \financialYear\FinancialYearPage(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canManageAccounting');

	if($data->eStructure->usesAccounting() === FALSE) {
		throw new RedirectAction('/comptabilite/parametrer?structure='.$data->eStructure['id']);
	}

})
	->write('doReopen', function($data) {

		\financialYear\FinancialYearLib::reopen($data->e);

		throw new ReloadAction('financialYear', $data->e->isCashReceipts() ? 'FinancialYear::reopenCashReceipts' : 'FinancialYear::reopen');
	}, validate: ['acceptReOpen'])
	->write('doReclose', function($data) {

		\structure\StructureLib::validateFeature($data->eStructure, \structure\Structure::FEATURE_CLOSING);

		$dataReclose = \financialYear\ClosingLib::checkReclose($data->e);

		// Au livre, les points restants n'empêchent pas de refermer : la page de refermeture les a
		// montrés, et c'est elle qui poste la confirmation.
		if($dataReclose === NULL or ($data->e->isCashReceipts() and POST('confirmed', 'bool'))) {

			$fw = new FailWatch();

			\financialYear\ClosingLib::reclose($data->e);

			$fw->validate();

			throw new ReloadAction('financialYear', $data->e->isCashReceipts() ? 'FinancialYear::recloseCashReceipts' : 'FinancialYear::reclose');

		} else {
			throw new RedirectAction(\structure\StructureUi::urlConnected('/financialYear/:reclose', $data->eStructure).'&id='.$data->e['id']);
		}

	}, addValidate: ['acceptReClose']);

new \financialYear\FinancialYearPage(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canManageAccounting');

	if($data->eStructure->usesAccounting() === FALSE) {
		throw new RedirectAction('/comptabilite/parametrer?structure='.$data->eStructure['id']);
	}

})
	->read('reclose', function($data) use($prepareCloseCashReceipts) {

		// Au livre, la page montre les mêmes points que la clôture : les refus y empêchent de
		// refermer, les avertissements se lisent avant de confirmer.
		if($data->e->isCashReceipts()) {

			$prepareCloseCashReceipts($data, \financialYear\ClosingLib::getCashReceiptsChecks($data->eStructure, $data->e), TRUE);

			throw new ViewAction($data, ':closeCashReceipts');

		}

		$dataReclose = \financialYear\ClosingLib::checkReclose($data->e);

		if(empty($dataReclose)) {
			throw new NotExistsAction();
		}

		$data->checks = \financialYear\ClosingLib::getRecloseChecks($data->eStructure, $data->e, $dataReclose);
		$data->summary = \financialYear\ClosingLib::summarizeChecks($data->checks);

		throw new ViewAction($data);
	}, addValidate: ['acceptReClose']);

// Le régime de TVA et la fréquence vivent dans leur propre bloc : acceptUpdateVat() a besoin de deux
// valeurs que la page pose, et les poser dans l'applyElement du bloc voisin les ferait payer à la
// clôture, aux archives et à l'attestation, qui n'en ont que faire.
new \financialYear\FinancialYearPage(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canManageAccounting');

	if($data->eStructure->usesAccounting() === FALSE) {
		throw new RedirectAction('/comptabilite/parametrer?structure='.$data->eStructure['id']);
	}

})
	->applyElement(function($data, \financialYear\FinancialYear $e) {

		$data->eOld = clone $e;
		$e['eOld'] = $data->eOld;
		$e['nOperation'] = \journal\OperationLib::countByFinancialYear($e);

		\financialYear\FinancialYearLib::prepareForVatSettings($data->eStructure, $e);

	})
	->update(function($data) {

		if(\financialYear\HasVatLib::prepare($data, $data->e, 'vatSettings')) {
			throw new ViewAction($data, 'financialYear/hasVat:panel');
		}

		\financialYear\FinancialYearLib::prepareVatForNext($data->e, \financialYear\FinancialYearLib::getPreviousFinancialYear($data->e));

		throw new ViewAction($data);

	}, page: 'updateVat', addValidate: ['acceptUpdateVat'])
	->doUpdateProperties('doUpdateVat', ['vatSystem', 'vatFrequency', 'vatOptionFinancialYear', 'vatOptionDate'], function($data) {

		throw new ReloadAction('financialYear', 'FinancialYear::vatUpdated');

	}, addValidate: ['acceptUpdateVat']);

new Page(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

		$data->eStructure->validate('canManageAccounting');

	})
	->get('getByDate', function($data) {

		$date = GET('date');

		$eFinancialYear = \financialYear\FinancialYearLib::getByDate($date);

		if($eFinancialYear->notEmpty()) {
			$data = $eFinancialYear->extracts([
				'startDate', 'endDate',
				'status',
				'taxSystem', 'accountingType', 'accountingMode'
			]);
		} else {
			$data = [];
		}

		throw new JsonAction($data);

	})
;
?>
