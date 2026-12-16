<?php
// La page et ses panneaux lisent le cahier par la même préparation : ce qu'une tuile annonce est ce que
// son panneau montre. Rend FALSE quand aucun cahier n'est désigné, la page montrant alors la liste.
$prepare = function($data, bool $memorize): bool {

	$data->ccRegister = \cash\RegisterLib::getList();
	$data->isCashReceipts = \cash\RegisterLib::isCashReceipts();

	$operationsToImport = \cash\RegisterLib::countToImport();

	foreach($data->ccRegister as $cRegister) {
		foreach($cRegister as $eRegister) {
			$eRegister['operationsToImport'] = $operationsToImport[$eRegister['id']] ?? 0;
		}
	}

	$data->canCreateRegister = new \cash\Register()->canCreate();
	$data->eRegisterCurrent = new \cash\Register();

	if($data->ccRegister->empty()) {

		$data->eRegisterCreate = new \cash\Register([
			'cPaymentMethod' => \cash\RegisterLib::getPaymentMethods($data->eStructure),
			'paymentMethod' => new \payment\Method()
		]);
		$data->eRegisterCreate['acceptAccounts'] = \cash\RegisterLib::acceptAccounts($data->eRegisterCreate);

		if($data->eRegisterCreate['acceptAccounts']) {
			\cash\RegisterLib::proposeAccounts($data->eRegisterCreate);
		}

		\cash\RegisterLib::proposeBank($data->eRegisterCreate);
		// La structure n'a encore aucun cahier, actif ou désactivé : aucun ne peut en doubler un autre
		$data->eRegisterCreate['ccRegisterExisting'] = new \Collection();
		$data->eRegisterCreate['stripeMethodIds'] = \cash\RegisterLib::getStripeMethodIds($data->eRegisterCreate);

		// Sans mode de règlement actif, aucun cahier ne peut s'ouvrir : la bande porte alors le geste qui
		// en active un à qui la page des modes de règlement est ouverte, et dit aux autres qui le peut.
		$data->isWithoutMethod = (
			$data->eStructure->isLegalInfo() and
			$data->eRegisterCreate['cPaymentMethod']->empty()
		);
		$data->canActivateMethod = (
			$data->isWithoutMethod and
			$data->eStructure->canManage() and
			$data->eStructure->acceptPaymentSettings()
		);

		return FALSE;

	} else {

		$register = GET('register', '?int');

		if($register === NULL) {
			$data->eRegisterCurrent = new \cash\Register();
		} else {

			$data->eRegisterCurrent = $data->ccRegister->find(fn($eRegister) => $eRegister['id'] === $register, depth: 2, limit: 1);

		}

		if($data->eRegisterCurrent->empty()) {

			// Une structure à un seul cahier l'ouvre directement, sauf quand la flèche du cahier ramène à la liste
			// (`?liste`), qui seule porte « Nouveau cahier » et l'archivage
			if(
				$data->ccRegister->countByDepth(2) === 1 and
				get_exists('liste') === FALSE
			) {
				$data->eRegisterCurrent = $data->ccRegister->find(fn($eRegister) => TRUE, limit: 1, depth: 2);
			} else {
				return FALSE;
			}

		}

		// Posé une fois : le menu et l'incitation le lisent, et chaque question coûte deux requêtes
		$data->eRegisterCurrent['acceptLinkPartner'] = $data->eRegisterCurrent->acceptLinkPartner();
		$data->eRegisterCurrent['assertUpdateInitial'] = $data->eRegisterCurrent->assertUpdateInitial();
		$data->eRegisterCurrent['paymentsTaken'] = ($data->eRegisterCurrent['status'] === \cash\Register::INACTIVE) ? \cash\RegisterLib::countPaymentsTaken($data->eRegisterCurrent) : 0;
		$data->eRegisterCurrent['acceptReactivate'] = $data->eRegisterCurrent->acceptReactivate($data->eRegisterCurrent['paymentsTaken']);
		$data->eRegisterCurrent['cMethodReceived'] = \cash\RegisterMethodLib::getMethodsByRegister($data->eRegisterCurrent);
		$data->eRegisterCurrent['eRegisterReceiver'] = ($data->eRegisterCurrent['status'] === \cash\Register::INACTIVE) ? \cash\RegisterMethodLib::getReceiver($data->eRegisterCurrent['paymentMethod']) : new \cash\Register();
		$data->eRegisterCurrent['notImported'] = \cash\CashLib::getNotImportedTotals($data->eRegisterCurrent);
		$data->eRegisterCurrent['deactivatedAt'] = ($data->eRegisterCurrent['status'] === \cash\Register::INACTIVE) ? \cash\RegisterLib::getDeactivatedAt($data->eRegisterCurrent) : NULL;
		$data->eRegisterCurrent['usesAccounts'] = $data->eRegisterCurrent->usesAccounts(\Clock::date());
		$data->eRegisterCurrent['isCashReceipts'] = $data->isCashReceipts;
		$data->eRegisterCurrent['accountChangeable'] = \cash\RegisterLib::acceptCashAccountChange($data->eRegisterCurrent);
		$data->eRegisterCurrent['hasOpenFullAccounting'] = \cash\RegisterLib::hasOpenFullAccounting();
		$data->eRegisterCurrent['monthToImport'] = ($data->isCashReceipts and $data->eRegisterCurrent['operationsToImport'] > 0) ? \cash\RegisterLib::getFirstMonthToImport($data->eRegisterCurrent) : NULL;

		// Relié, le partenaire du cahier ; à relier, celui que son mode lit
		$partner = $data->eRegisterCurrent->isLinked() ? $data->eRegisterCurrent->getPartner() : $data->eRegisterCurrent->getPartnerByMethod();

		$data->eRegisterCurrent['partnerAccount'] = ($partner === NULL) ?
			['state' => \cash\PartnerLib::ACCOUNT_NONE, 'revokedAt' => NULL] :
			\cash\PartnerLib::getAccount($data->eStructure, $partner);

		$data->eRegisterCurrent['partnerUnlinked'] = $data->eRegisterCurrent->isPartnerUnlinked();
		$data->eRegisterCurrent['eRegisterPartnerOther'] = new \cash\Register();

		if($data->eRegisterCurrent['partnerUnlinked']) {

			$cRegisterPartnerOther = $data->ccRegister->find(fn($eRegister) => (
				$eRegister['status'] === \cash\Register::ACTIVE and
				$eRegister['paymentMethod']->is($data->eRegisterCurrent['paymentMethod']) and
				$eRegister->is($data->eRegisterCurrent) === FALSE
			), depth: 2);

			if($cRegisterPartnerOther->notEmpty()) {
				$data->eRegisterCurrent['eRegisterPartnerOther'] = $cRegisterPartnerOther->find(fn($eRegister) => $eRegister->isLinked(), limit: 1, default: $cRegisterPartnerOther->first());
			}

		}

		$data->eRegisterCurrent['partnerStart'] = (
			$data->eRegisterCurrent['partnerUnlinked'] and
			$data->eRegisterCurrent['eRegisterPartnerOther']->empty()
		);

		$data->eRegisterCurrent['canLinkPartner'] = $data->eRegisterCurrent->canWrite();
		$data->eRegisterCurrent['canConnectPartner'] = ($data->eRegisterCurrent->canWrite() and $data->eStructure->canManage());

		$data->openLink = (
			get_exists('link') and
			$data->eRegisterCurrent['acceptLinkPartner'] and
			$data->eRegisterCurrent['canLinkPartner']
		);

		$data->eRegisterCurrent['monthNext'] = NULL;
		$data->eRegisterCurrent['monthClosableFrom'] = NULL;
		$data->eRegisterCurrent['monthClosableMonth'] = NULL;
		$data->eRegisterCurrent['monthDraft'] = 0;

		if($data->eRegisterCurrent['operations'] > 0) {

			$data->page = GET('page', 'int');

			// Une valeur que la recherche ne connaît pas est écartée ici : le jeton de l'omnibox et le
			// filtre de la liste se lisent sur la même recherche, et ne peuvent donc pas se contredire
			$data->search = new Search([
				'type' => GET('type', [\cash\Cash::DEBIT, \cash\Cash::CREDIT]),
				'source' => GET('source', array_keys(\cash\CashSetting::SEARCH_SOURCES)),
				'accountNumber' => $data->eRegisterCurrent['usesAccounts'] ? GET('accountNumber', ['with', 'without']) : NULL,
			]);

			// Une recherche montre une liste à plat, sans frise ni mois
			$data->flow = $data->search->notEmpty();

			if($data->flow) {
				$data->ccCash = \cash\CashLib::getByRegister($data->eRegisterCurrent, $data->page, $data->search);
			} else {

				$data->monthsData = \cash\CashLib::getMonthsByRegister($data->eRegisterCurrent);

				// Le mois d'entrée dépend de ce que contiennent les mois : il se choisit donc après
				// les avoir chargés, et non plus avant
				if(get_exists('month')) {

					$fw = new \FailWatch();

					$data->eRegisterCurrent->build(['selectedMonth'], ['selectedMonth' => GET('month')]);

					// Une adresse de page n'a pas de formulaire où afficher l'erreur
					$fw->validate(onKo: fn() => throw new NotExistsAction());

					// Retenu par la page seule (route `/@/cahier-de-caisse`) : un panneau montre le mois que la
					// page affiche, sans changer celui qu'elle rouvrira
					$data->selectedMonth = $data->eRegisterCurrent['selectedMonth'];

					// Un mois hors de la vie du cahier n'a pas de case dans la frise : la page ouvre son mois d'entrée
					if($data->monthsData !== [] and array_key_exists($data->selectedMonth, $data->monthsData) === FALSE) {
						$data->selectedMonth = \cash\CashLib::getEntryMonth($data->eRegisterCurrent, $data->monthsData);
						$data->eRegisterCurrent['selectedMonth'] = $data->selectedMonth;
					}

				} else {

					// Une adresse qui désigne une ligne ouvre le mois de cette ligne : les liens d'une facture,
					// d'un règlement ou d'une écriture y mènent sans connaître sa date. Le mois n'est pas
					// mémorisé, la visite suivante reprend le mois d'entrée
					$monthCash = get_exists('id') ? \cash\CashLib::getMonthById($data->eRegisterCurrent, GET('id', 'int')) : NULL;

					$data->selectedMonth = $monthCash ?? \cash\CashLib::getEntryMonth($data->eRegisterCurrent, $data->monthsData);

				}

				$data->ccCash = \cash\CashLib::getByRegister($data->eRegisterCurrent, search: new Search([
					'month' => $data->selectedMonth
				]));

			}

			\cash\CashLib::fillInitialCorrected($data->eRegisterCurrent, $data->ccCash);
			\cash\CashLib::fillDocumentReadable($data->ccCash);

			if($data->eStructure->canProof()) {
				foreach($data->ccCash as $cCash) {
					\proof\CashLib::fillCashes($cCash);
				}
			}

			// La marque mène à la page des rapprochements, que seul ouvre canManageAccounting() : le
			// cahier, qui s'ouvre aussi à l'observateur, ne la lui montre pas. Une ligne de caisse ne
			// reçoit que des justificatifs, d'où rien à lire sans eux
			$cashes = ($data->eStructure->canManageAccounting() and $data->eStructure->canProof()) ? \preaccounting\ReconciliateLib::getWaitingIds($data->eStructure)['cash'] : [];

			foreach($data->ccCash as $cCash) {
				foreach($cCash as $eCash) {
					$eCash['reconciliateConfidence'] = $cashes[$eCash['id']] ?? NULL;
				}
			}

			// Le total du jour suit chaque date du tableau, à valider comme validée ; une recherche ne montre qu'une partie
			// d'un jour, et n'en donne pas
			$data->ccCashDay = new Collection();

			if($data->search->empty()) {
				foreach($data->ccCash as $status => $cCash) {
					$data->ccCashDay[$status] = \cash\CashLib::getDayTotals($data->eRegisterCurrent, $cCash, $status);
				}
			}

			$data->eRegisterCurrent['eCashInitial'] = \cash\CashLib::getInitialByRegister($data->eRegisterCurrent);
			$startDate = $data->eRegisterCurrent['eCashInitial']['date'];

			// Une recherche n'affiche pas de mois, et ne propose donc aucune validation
			$data->monthData = $data->flow ? NULL : ($data->monthsData[$data->selectedMonth] ?? NULL);

			// La clôture que l'écran propose, celle-là même que la carte annonce : ce qui la retient
			// et ce qu'elle enfermerait se mesurent sur elle et sur aucune autre date. Un versement
			// ou une transaction postérieurs ne concernent pas la période qu'on regarde.
			$closeDate = \cash\CashLib::getClosingDate($data->eRegisterCurrent, $data->monthData);

			$data->eRegisterCurrent['closeDate'] = $closeDate;

			// Un mois pas encore fini ne se valide pas : le titre du mois et le panneau disent à partir de quand
			if($data->monthData !== NULL) {
				$data->eRegisterCurrent['monthClosableFrom'] = \cash\CashLib::getMonthClosableFrom($data->eRegisterCurrent, $data->monthData['month']);
				$data->eRegisterCurrent['monthClosableMonth'] = $data->monthData['month'];
				$data->eRegisterCurrent['monthDraft'] = $data->monthData['draft'];
			}

			\cash\CashLib::fillDraftUntilClose($data->eRegisterCurrent, $data->ccCash, $data->flow, $closeDate);

			// Date de la plus ancienne transaction encore en attente, NULL s'il n'y en a pas : elle
			// borne les clôtures possibles, une période close n'acceptant plus aucune écriture
			$data->eRegisterCurrent['transactionWaitingDate'] = NULL;
			$data->eRegisterCurrent['transactionsWaiting'] = 0;
			$data->eRegisterCurrent['cashflowsWithoutCash'] = 0;
			$data->eRegisterCurrent['cashflowsWithoutCashUntilClose'] = 0;
			$data->eRegisterCurrent['stripeRegularization'] = NULL;
			$data->eRegisterCurrent['suggestionsUntilClose'] = 0;
			$data->eRegisterCurrent['cRegisterAwaiting'] = new Collection();
			$data->eRegisterCurrent['transactionsProposed'] = 0;
			$data->eRegisterCurrent['stripeGap'] = NULL;
			$data->eRegisterCurrent['sumupGap'] = NULL;
			$data->eRegisterCurrent['reprise'] = NULL;
			$data->eRegisterCurrent['todoFrom'] = NULL;

			$data->cTodo = new Collection();
			$data->nTodo = 0;
			$data->nTodoPage = 0;
			$data->todoPage = GET('todo', 'int');
			$data->todoUntil = \cash\Register::GET('until', 'closedAt');
			$data->eRegisterCurrent['todoUntilClose'] = 0;
			$data->eRegisterCurrent['todoByMonth'] = [];
			$data->eRegisterCurrent['todoGestures'] = array_fill_keys(\cash\TodoLib::GESTURES, 0);
			$data->eRegisterCurrent['todoGesturesAll'] = array_fill_keys(\cash\TodoLib::GESTURES, 0);
			$data->eRegisterCurrent['todo'] = 0;
			$data->cSaleIgnored = new Collection();

			// Ce que le titre du mois compte, et ce qu'un panneau ouvert de là (`?bound`) montre : jusqu'à la date de
			// validation, ou jusqu'à la fin d'un mois qui n'en propose pas encore
			$boundDate = $closeDate ?? ($data->flow ? NULL : date('Y-m-d', strtotime('last day of '.$data->selectedMonth)));

			$data->bound = (get_exists('bound') and $boundDate !== NULL);

			$cCashflowWithoutCash = new Collection();

			if($data->eRegisterCurrent->isLinked()) {

				$data->eRegisterCurrent['eImportLast'] = \cash\ImportLib::getLastAttempt($data->eRegisterCurrent, $data->eRegisterCurrent->getPartner());
				$data->eRegisterCurrent['stripeGap'] = $data->eRegisterCurrent->isStripeLinked() ? \cash\RegisterLib::getPartnerGap($data->eRegisterCurrent, $data->eRegisterCurrent['eImportLast']) : NULL;
				$data->eRegisterCurrent['sumupGap'] = $data->eRegisterCurrent->isSumupLinked() ? \cash\RegisterLib::getPartnerGap($data->eRegisterCurrent, $data->eRegisterCurrent['eImportLast']) : NULL;

				$data->eRegisterCurrent['transactionWaitingDate'] = \cash\TransactionLib::getWaitingDate($data->eRegisterCurrent);
				$data->eRegisterCurrent['transactionsWaiting'] = \cash\TransactionLib::countWaiting($data->eRegisterCurrent);
				$data->eRegisterCurrent['reprise'] = \cash\RepriseLib::get($data->eRegisterCurrent, $data->eRegisterCurrent['eImportLast'], $data->eRegisterCurrent['transactionsWaiting']);

				$cSaleWithoutTransaction = \cash\SuggestionLib::getForSaleWithoutTransaction($data->eRegisterCurrent, $startDate, $data->eRegisterCurrent['closedAt']);
				$data->cSaleIgnored = \cash\SuggestionLib::getForSaleWithoutTransaction($data->eRegisterCurrent, $startDate, $data->eRegisterCurrent['closedAt'], \payment\Payment::IGNORED);

				// Le versement qui dort en banque ne coûte qu'une requête locale, sans rien demander
				// à Stripe : il est donc chargé en entier, la clôture ayant besoin de ses dates
				$cCashflowWithoutCash = \cash\SuggestionLib::getForCashflowWithoutCash($data->eRegisterCurrent, $startDate);

				$data->eRegisterCurrent['cashflowsWithoutCash'] = $cCashflowWithoutCash->count();

				[$data->cTodo, $data->nTodo, $data->nTodoPage, $data->todoPage, $data->eRegisterCurrent['todoUntilClose'], $data->eRegisterCurrent['todoFrom']] = \cash\TodoLib::getByRegister($data->eRegisterCurrent, $cSaleWithoutTransaction, $cCashflowWithoutCash, $data->todoPage, $closeDate, $boundDate, $data->bound);

				if($data->eRegisterCurrent->assertTodo()) {
					$data->eRegisterCurrent['transactionsProposed'] = \cash\TransactionLib::getConfirmable($data->eRegisterCurrent)->count();
				}

				// La dernière issue au refus de clôture, quand aucune autre ne reste : elle se décide sur
				// les trois termes déjà chargés ici, plutôt qu'en les relisant.
				$data->eRegisterCurrent['stripeRegularization'] = \cash\RegisterLib::getRegularization(
					$data->eRegisterCurrent,
					$data->eRegisterCurrent['stripeGap'],
					$data->eRegisterCurrent['eImportLast'],
					$data->eRegisterCurrent['cashflowsWithoutCash']
				);

			}

			$data->eRegisterCurrent['salesIgnored'] = $data->cSaleIgnored->count();

			$data->eRegisterCurrent['closingBlocked'] = \cash\CashLib::isClosingBlocked($data->eRegisterCurrent, $closeDate);

			// Les versements que cette clôture-là enfermerait : passé elle, plus rien ne peut être
			// écrit à leur date. Un versement postérieur ne concerne pas la période qu'on regarde.
			if($closeDate !== NULL) {

				$data->eRegisterCurrent['cashflowsWithoutCashUntilClose'] = $cCashflowWithoutCash
					->find(fn($eCashflow) => $eCashflow['date'] <= $closeDate)
					->count();

			}

			// Les exercices encore ouverts, pour que la carte de clôture puisse avertir quand la
			// date atteint la fin de l'un d'eux : passé cette clôture, un écart de caisse ne peut
			// plus y être daté, CashLib::create() le refusant par isClosedByDate()
			$data->eRegisterCurrent['cFinancialYearOpen'] = \financialYear\FinancialYearLib::getOpenFinancialYears();

			$cSuggestionAll = \cash\SuggestionLib::getAllForRegister($data->eRegisterCurrent, $startDate);

			$data->eRegisterCurrent['suggestions'] = \cash\SuggestionLib::countAll($cSuggestionAll);

			// Les gestes de masse du panneau portent sur ce qu'il montre (`importUntil`)
			if($data->bound) {
				$cSuggestionShown = \cash\SuggestionLib::filterUntilClose($cSuggestionAll, $boundDate);
				$data->eRegisterCurrent['importUntil'] = $boundDate;
			} else {
				$cSuggestionShown = $cSuggestionAll;
				$data->eRegisterCurrent['importUntil'] = NULL;
			}

			// « Importer N opérations » d'un mois que rien d'autre ne retient
			$data->eRegisterCurrent['suggestionsBound'] = ($boundDate === NULL) ? 0 : \cash\SuggestionLib::getUntilClose($cSuggestionAll, $boundDate)->count();

			$data->cCashflow = $cSuggestionShown[\cash\Cash::BANK_CASHFLOW];
			$data->cInvoice = $cSuggestionShown[\cash\Cash::SELL_INVOICE];
			$data->cInvoicing = $cSuggestionShown[\cash\Cash::INVOICING];

			$data->hasVatGate = FALSE;

			if($data->eStructure->canManageAccounting()) {

				$cFinancialYear = \financialYear\FinancialYearLib::getAll();

				foreach($data->cInvoicing as $ePayment) {

					if(
						$ePayment['invoicing']->isBuyer() and
						\financialYear\HasVatLib::prepare($data, \financialYear\FinancialYearLib::getFinancialYearForDate($ePayment['date'], $cFinancialYear), 'cashImport')
					) {
						$data->hasVatGate = TRUE;
						break;
					}

				}

			}
			$data->cSale = $cSuggestionShown[\cash\Cash::SELL_SALE];
			$data->cWallet = $cSuggestionShown[\cash\Cash::WALLET];

			$data->eRegisterCurrent['cRegisterAwaiting'] = \cash\SuggestionLib::getAwaitingForSale($data->eRegisterCurrent, $startDate, $closeDate);

			// Les suggestions que cette clôture-là laisserait derrière elle : importées après
			// elle, elles entreraient au cahier au lendemain de la clôture et non à leur date.
			$data->eRegisterCurrent['cSuggestionUntilClose'] = ($closeDate === NULL) ?
				new Collection() :
				\cash\SuggestionLib::getUntilClose($cSuggestionAll, $closeDate);

			$data->eRegisterCurrent['suggestionsUntilClose'] = $data->eRegisterCurrent['cSuggestionUntilClose']->count();

			// La tuile « À importer » des factures électroniques, que « Importer et valider » laisse
			$data->eRegisterCurrent['invoicingUntilClose'] = $data->eRegisterCurrent['cSuggestionUntilClose']->find(fn($eSuggestion) => $eSuggestion['source'] === \cash\Cash::INVOICING)->count();

			// « Importer et valider » n'importe pas de facture électronique (`RegisterLib::importAndClose()`)
			$data->eRegisterCurrent['importAndClose'] = (
				$data->eRegisterCurrent['cSuggestionUntilClose']->notEmpty() and
				$data->eRegisterCurrent['cSuggestionUntilClose']->contains(fn($eSuggestion) => $eSuggestion['source'] === \cash\Cash::INVOICING) === FALSE
			);

			// Ce que « Importer et valider » validerait : le panneau n'offre pas le geste que la validation refuserait après l'import
			$data->eRegisterCurrent['importDraft'] = NULL;

			if($data->eRegisterCurrent['importAndClose']) {

				\cash\SuggestionLib::fillCardFee($data->eRegisterCurrent, $data->eRegisterCurrent['cSuggestionUntilClose']);

				$data->eRegisterCurrent['importDraft'] = \cash\CashLib::getDraftAfterImport($data->eRegisterCurrent, $data->eRegisterCurrent['cCashDraftUntilClose'], $data->eRegisterCurrent['cSuggestionUntilClose'], \cash\CashLib::groupByTransaction($data->eRegisterCurrent));

				if($data->eRegisterCurrent->isBalanceNegativeBlocking($closeDate) === FALSE) {
					$data->eRegisterCurrent['importDraft']['negative'] = NULL;
				}

			}

			// Le panneau offre « Importer et valider » quand il ne reste aucun versement à rattacher et que le lecteur
			// peut importer : le panneau (`CashUi::getClosing()`) et la tuile (`HeaderUi::getClosingCase()`) le lisent ici
			$data->eRegisterCurrent['importAndCloseOffered'] = (
				$data->eRegisterCurrent['importDraft'] !== NULL and
				$data->eRegisterCurrent['cashflowsWithoutCashUntilClose'] === 0 and
				\cash\CashUi::assertImport($data->eRegisterCurrent)
			);

			$data->eRegisterCurrent['closingNegative'] = ($closeDate === NULL) ?
				NULL :
				\cash\CashLib::getClosingNegative($data->eRegisterCurrent, $closeDate);

			$data->eRegisterCurrent['closingDrafts'] = \cash\CashLib::getClosingDrafts($data->eRegisterCurrent);

			// Une validation qui n'emporterait rien ne se propose pas : la tuile et le panneau le lisent par `CashUi::assertClosing()`
			$data->eRegisterCurrent['closingEmpty'] = \cash\CashLib::isClosingEmpty($data->eRegisterCurrent, $closeDate);

			$data->eRegisterCurrent['closingScope'] = NULL;

			// La frise dit, pour chaque mois, ce qui lui reste à faire : son brouillard, ce qui lui manque à importer et ce
			// que la file y attend
			if($data->flow === FALSE) {

				$imports = \cash\SuggestionLib::countByMonth($cSuggestionAll, array_keys($data->monthsData));

				foreach($imports as $month => $import) {
					$data->monthsData[$month]['import'] = $import;
				}

				\cash\CashLib::fillMonthsRemaining($data->monthsData, $data->eRegisterCurrent['todoByMonth']);

				$data->monthsByYear = \cash\CashLib::groupMonthsByYear($data->monthsData);

				$year = (int)substr($data->selectedMonth, 0, 4);

				$data->yearBefore = \cash\CashLib::getYearMonth($data->monthsData, $year - 1);
				$data->yearAfter = \cash\CashLib::getYearMonth($data->monthsData, $year + 1);

				$data->eRegisterCurrent['closingScope'] = ($closeDate === NULL) ?
					NULL :
					\cash\CashLib::getClosingScope($data->eRegisterCurrent, $data->monthsData, $data->selectedMonth, $closeDate);

				// Le prochain mois à valider se lit sur ce qui reste à importer de chaque mois et sur la file « À traiter »
				$data->eRegisterCurrent['monthNext'] = \cash\CashLib::getMonthNext($data->eRegisterCurrent, $data->monthsData, $data->selectedMonth, \cash\CashLib::isAwaitedByFinancialYear($data->eRegisterCurrent), $data->eRegisterCurrent['todoFrom']);

			}

		}

		return TRUE;

	}

};

// Le panneau qui n'aurait plus rien à montrer, et qui dirait « Plus rien à importer » ou « Plus rien à traiter »
// (`HeaderUi::getPanelEmpty()`) : un geste qui le vide ramène au cahier plutôt que sur lui. Il se juge sur ce que
// `$prepare` a déjà lu pour le rendre, dans les termes où `CashUi::getImport()` et `TodoUi::get()` le rendent vide.
// La validation ne s'y trouve pas : son geste ramène déjà au cahier.
$isPanelEmpty = function($data): bool {

	$eRegister = $data->eRegisterCurrent;

	return match($data->panel) {
		'import' => (
			$data->hasVatGate === FALSE and
			(
				\cash\CashUi::assertImport($eRegister) === FALSE or
				(
					$data->cCashflow->empty() and
					$data->cInvoice->empty() and
					$data->cSale->empty() and
					$data->cWallet->empty() and
					$data->cInvoicing->empty() and
					$eRegister['cRegisterAwaiting']->empty()
				)
			)
		),
		'todo' => (
			$eRegister->isLinked() and
			$data->nTodo === 0 and
			$eRegister['eImportLast']->notEmpty() and
			$eRegister['eImportLast']['processedAt'] !== NULL and
			($eRegister['reprise'] === NULL or $eRegister->assertTodo() === FALSE) and
			$data->cSaleIgnored->empty()
		),
		'validate' => FALSE,
	};

};

new Page(function($data) {

		\structure\StructureLib::load($data, accounting: TRUE, closed: 'cash');

		$data->eStructure->validate('canObserveAccounting');

	})
	->get('/@/cahier-de-caisse', function($data) use($prepare, $isPanelEmpty) {

		if($prepare($data, TRUE) === FALSE) {
			throw new ViewAction($data);
		}

		// Le mois demandé par ?month=, validé par `$prepare`, rouvrira le cahier
		if(
			$data->eRegisterCurrent['operations'] > 0 and
			$data->flow === FALSE and
			get_exists('month')
		) {
			\cash\RegisterLib::update($data->eRegisterCurrent, ['selectedMonth']);
		}

		// Un geste parti d'un panneau recharge la page entière : l'adresse dit quel panneau rouvrir
		$data->panel = ($data->eRegisterCurrent['operations'] > 0) ? GET('panel', ['import', 'validate', 'todo']) : NULL;

		// Rouvert seulement au lecteur à qui la route du panneau le sert, et quand il reste quelque chose à y faire
		if(
			$data->panel !== NULL and
			(
				\cash\HeaderUi::assertPanel($data->eRegisterCurrent, $data->panel, $data->search) === FALSE or
				$isPanelEmpty($data)
			)
		) {
			$data->panel = NULL;
		}

		// Ouverte depuis le rapprochement manuel d'un justificatif, la page ramène à sa fiche
		$data->eProofOrigin = \proof\CandidateLib::getProofOrigin();

		// Lu ici et non par `$prepare` : les panneaux, qui partagent la préparation, ne le montrent pas
		$data->eRegisterCurrent['cashAccountGap'] = ($data->eRegisterCurrent['operations'] > 0) ? \cash\RegisterLib::getCashAccountGap($data->eRegisterCurrent, $data->eRegisterCurrent['eCashInitial']) : [];

		throw new ViewAction($data, ':get');

	})
	->get('/@/cahier-de-caisse/panneau', function($data) use($prepare, $isPanelEmpty) {

		if(
			get_exists('register') === FALSE or
			$prepare($data, FALSE) === FALSE or
			$data->eRegisterCurrent['operations'] === 0
		) {
			throw new NotExistsAction();
		}

		$data->panel = GET('panel', ['import', 'validate', 'todo'], 'import');

		// Le panneau ne s'ouvre qu'au lecteur à qui la tête en offre la tuile (`HeaderUi::assertPanel()`)
		if(\cash\HeaderUi::assertPanel($data->eRegisterCurrent, $data->panel, $data->search) === FALSE) {
			throw new NotAllowedAction();
		}

		// Rechargé après un geste qui l'a vidé, le panneau laisse la place au cahier, sur son mois ; le message du geste
		// vient de sa propre réponse
		if($isPanelEmpty($data)) {

			$data->url = \structure\StructureUi::urlCash($data->eRegisterCurrent).($data->flow ? '' : '&month='.$data->selectedMonth);

			if(\Route::getRequestedWith() === 'ajax') {
				throw new ViewAction($data, ':panelEmpty');
			}

			throw new RedirectAction($data->url);

		}

		// La pagination de « À traiter » ne repeint que la file
		if($data->panel === 'todo' and GET('list') === 'todo') {
			throw new ViewAction($data, ':todoList');
		}

		throw new ViewAction($data, ':panel');

	});

// L'écran s'est appelé « journal de caisse » jusqu'au 2026-08-30 : l'ancienne adresse reste
// servie pour les liens déjà partagés et les favoris. Le segment est le seul à changer, l'id
// de structure et les paramètres sont repris tels quels.
new Page()
	->get('/@/journal-de-caisse', function($data) {
		throw new PermanentRedirectAction(str_replace('/journal-de-caisse', '/cahier-de-caisse', LIME_REQUEST_PATH).LIME_REQUEST_ARGS);
	});
?>
