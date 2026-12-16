<?php
new Page(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canObserveAccounting');

	\vat\VatLib::load($data);

})
	->get('/declaration-de-tva', function($data) {

		// La date limite des déclarations mensuelles et trimestrielles se lit dans le code postal et le
		// nom légaux (VatLib::getPeriodLimit()) : sans eux elle serait fausse sans que rien ne le dise
		if($data->eStructure->isLegalInfo() === FALSE) {
			throw new ViewAction($data, ':legalGate');
		}

		$tab = GET('tab');
		if(in_array($tab, ['journal-sell', 'journal-buy', 'deduction', 'check', 'cerfa', 'history']) === FALSE) {
			$tab = NULL;
		}
		$data->tab = $tab;

		$from = GET('from');

		if(\financialYear\HasVatLib::prepare($data, $data->eStructure['eFinancialYear'], 'vat')) {
			throw new ViewAction($data, ':hasVatGate');
		}

		$data->allPeriods = \vat\VatLib::getAllPeriodForDeclaration($data->eStructure, $data->eStructure['eFinancialYear']);

		// extractCurrentPeriod() n'a pas de réponse sur une liste vide ; le paramétrage se demande sur
		// la synthèse, seul écran qui porte la carte
		if($data->allPeriods === []) {
			throw new RedirectAction(\structure\StructureUi::urlOverview($data->eStructure));
		}

		$data->vatParameters = \vat\VatLib::extractCurrentPeriod($data->allPeriods, $from);

		// L'exercice de rattachement est celui de la période affichée, pas celui sélectionné dans
		// l'application : la période à déclarer appartient souvent à l'exercice précédent
		$data->eFinancialYear = $data->vatParameters['financialYear'];

		if(\financialYear\HasVatLib::prepare($data, $data->eFinancialYear, 'vat')) {
			throw new ViewAction($data, ':hasVatGate');
		}

		// Le formulaire se lit sur l'exercice qui gouverne la période, pas forcément celui qui l'affiche
		$data->eFinancialYearCerfa = \vat\VatLib::getFinancialYearForCerfa($data->vatParameters);

		// Le régime de TVA et la fréquence sont portés par l'exercice, et la porte se pose sur celui
		// de la PÉRIODE AFFICHÉE, le même que tout le reste de l'écran : la poser sur l'exercice
		// sélectionné cachait la déclaration déposée de l'exercice précédent, que l'on dépose
		// justement pendant que le suivant est ouvert, et laissait passer le cas inverse — un
		// formulaire NULL jusque dans getVatTabs(), typée string.
		// Même renvoi que la pré-porte, mais vers la synthèse de l'exercice DE LA PÉRIODE, et non de
		// celui sélectionné : un favori porte souvent un &from= qui désigne l'exercice précédent, et
		// renvoyer ailleurs déplacerait la personne d'un exercice à l'autre sans le dire. Le renvoi
		// couvre du même coup la personne qui observe la comptabilité sans la gérer : elle ne
		// pourrait rien poser ici, et n'y verrait que le titre.
		if($data->eFinancialYear->hasVatSettings() === FALSE) {
			throw new RedirectAction(\structure\StructureUi::urlOverview($data->eStructure, eFinancialYear: $data->eFinancialYear));
		}

		// Un GAEC dont on ignore la forme ou le nombre d'associés ne peut pas être servi : les deux
		// commandent la taxe sur le chiffre d'affaires des exploitants agricoles, qu'un GAEC total
		// multiplie par ses associés et dont un GAEC partiel est dispensé. On demande l'information
		// avant d'afficher quoi que ce soit, plutôt que de proposer une déclaration fausse.
		$data->hasGaecInformation = $data->eFinancialYear->hasGaecInformation();

		$search = \vat\VatLib::getSearchForPeriod($data->vatParameters['from'], $data->vatParameters['to']);

		// On tente par l'ID
		$eDeclaration = \vat\DeclarationLib::getById(GET('id'));
		if($eDeclaration->hasData() === FALSE) {
			// On tente par les dates
			$eDeclaration = \vat\DeclarationLib::getByDates($data->vatParameters['from'], $data->vatParameters['to']);
		}

		// Formulaire nommé sur les libellés de l'écran. Une déclaration enregistrée garde le sien :
		// c'est celui sur lequel elle a été calculée, et celui que l'écran rend (cf. VatUi::getCerfa()).
		// Le formulaire applicable à la structure ne vaut que pour une période encore vierge — sans
		// quoi une structure passée au plan agricole verrait ses anciens CA12 annoncés en CA12A.
		$data->cerfaType = $eDeclaration->hasData()
			? $eDeclaration['cerfa']
			: \vat\DeclarationLib::getCerfa($data->eFinancialYearCerfa);

		// L'onglet Factures d'achat se lit sur l'exercice de la période affichée : un exercice à l'engagement ne l'a sur
		// aucune de ses périodes. Il n'est proposé que s'il a quelque chose à montrer, et une adresse qui le vise sans
		// cela retombe sur l'onglet général
		$data->purchaseCheck = \vat\DeclarationPurchaseLib::getForCheck($data->eStructure, $data->eFinancialYear, $eDeclaration, $data->vatParameters['from'], $data->vatParameters['to']);
		$data->cThirdPartySupplier = \vat\DeclarationPurchaseLib::isConcerned($data->eStructure, $data->eFinancialYear, $data->vatParameters['to'])
			? \thirdParty\ThirdPartyLib::getWithSupplierVatOnPayment()
			: new \Collection();
		$data->hasDeductionTab = \vat\DeclarationPurchaseUi::hasTab($data->purchaseCheck, $data->cThirdPartySupplier);

		if($tab === 'deduction' and $data->hasDeductionTab === FALSE) {
			$tab = NULL;
			$data->tab = NULL;
		}

		switch($tab) {

			case NULL:
				// L'historique de l'exigibilité, lu une fois pour l'exercice et pour la période
				$cConfigurationHistory = \structure\ConfigurationHistoryLib::getByField($data->eStructure, 'vatChargeability');

				// L'avertissement de l'onglet général porte sur l'exercice : il vaut dès qu'un jour de l'exercice est aux débits
				$data->eFinancialYear['vatOnDebits'] = \structure\ConfigurationLib::hasVatChargeabilityDuring($data->eStructure, \structure\Configuration::DEBIT, $data->eFinancialYear['startDate'], $data->eFinancialYear['endDate'], $cConfigurationHistory);
				$data->eDeclaration = $eDeclaration;
				$data->ediOpen = \company\TeletransmissionLib::isOpen();

				// Le cadre « Déclarant » : la personne de l'exercice de la déclaration, et non la structure du jour
				$data->eStructureDeclarant = \financialYear\FinancialYearLib::getDeclarant($data->eStructure, $eDeclaration->exists() ? $eDeclaration['financialYear'] : $data->eFinancialYear);

				// L'exigibilité de la période, avec ses changements : le réglage du jour ne dit rien d'une période passée
				$data->vatChargeabilities = \structure\ConfigurationLib::getVatChargeabilitiesDuring($data->eStructure, $data->vatParameters['from'], $data->vatParameters['to'], $cConfigurationHistory);

				// Le seuil d'une seule déclaration de TVA, que la synthèse range avec les autres seuils, se montre aussi ici
				$data->thresholds = \overview\ThresholdLib::getVat($data->eStructure, $data->eFinancialYear);
				$data->canWriteIncome = new \financialYear\Income()->assertCreate();

				// Une déclaration rouverte pour être corrigée ne garde plus la date de son dépôt : la frise la relit dans son
				// historique, du plus récent au plus ancien
				if($eDeclaration->exists()) {

					$cDeclarationHistory = \vat\DeclarationHistoryLib::getByDeclaration($eDeclaration);
					$cDeclarationHistoryDeclare = $cDeclarationHistory->find(fn(\vat\DeclarationHistory $eDeclarationHistory) => $eDeclarationHistory['action'] === \vat\DeclarationHistory::DECLARE);
					$cDeclarationHistoryReopen = $cDeclarationHistory->find(fn(\vat\DeclarationHistory $eDeclarationHistory) => $eDeclarationHistory['action'] === \vat\DeclarationHistory::REOPEN);

					$data->eDeclaration['cDeclarationHistory'] = $cDeclarationHistoryReopen->empty() ? new \Collection() : $cDeclarationHistory;
					$data->eDeclaration['eDeclarationHistoryLast'] = $cDeclarationHistory->empty() ? new \vat\DeclarationHistory() : $cDeclarationHistory->first();
					$data->eDeclaration['eDeclarationHistoryDeclare'] = $cDeclarationHistoryDeclare->empty() ? new \vat\DeclarationHistory() : $cDeclarationHistoryDeclare->first();

				}

				// La frise dit quand la déclaration est partie et par qui, puis ce que les impôts ont répondu
				if($data->ediOpen and $eDeclaration->exists()) {
					\company\TeletransmissionLib::fillDeclarationTimeline($data->eDeclaration);
				}
				break;

			case 'journal-buy':
			case 'journal-sell':
				$type = mb_substr($tab, mb_strlen('journal') + 1);
				$search->validateSort(['date']);
				$data->cOperation = \journal\OperationLib::getAllForVatJournal($type, $search, NULL);
				break;

			case 'check':
				$data->check = \vat\VatLib::getForCheck($data->eStructure, $search);
				$data->check['rows'] = \vat\VatLib::getCheckRows($data->check);

				// Au livre des recettes, aucune écriture ne porte le crédit ni les acomptes : le crédit est celui
				// que la déclaration précédente reporte, comme sur le formulaire, et les acomptes se saisissent
				// sur le formulaire.
				$data->check['isCashReceipts'] = $data->eFinancialYear->isCashReceipts();

				if($data->check['isCashReceipts']) {
					$data->check['deposits'][\account\AccountSetting::VAT_CREDIT_CLASS] = \vat\VatLib::getPreviousCredit($search);
				}

				// Une acquisition intracommunautaire de biens fait sortir du régime simplifié : le
				// contrôle de la période est le bon endroit pour le dire, avant que la déclaration
				// ne soit remplie sur un formulaire qui n'a pas de ligne pour l'accueillir.
				$data->hasIntracomGoodsIncompatibility = \vat\VatLib::hasIntracomGoodsIncompatibility($data->eStructure, $data->eFinancialYear, $data->cerfaType, $search);

				$data->pendingBalances = \vat\PendingLib::getBalances($data->eFinancialYear, $data->vatParameters['to']);
				$data->cOperationUnlinked = \vat\VatLib::getUnlinkedOperations($search);
				// La ligne qui renvoie à l'onglet Factures d'achat
				$data->purchaseSummary = \vat\DeclarationPurchaseLib::getCheckSummary($data->purchaseCheck);
				break;

			case 'cerfa':
				$data->check = \vat\VatLib::getForCheck($data->eStructure, $search);
				$data->precision = 0;
				// Sur le formulaire de la déclaration quand elle existe, comme le rendu : les cases
				// verrouillées et les valeurs comptables de référence doivent être celles du CERFA
				// affiché, pas celles du formulaire applicable à la structure aujourd'hui
				// Le formulaire à rendre, résolu ici et non dans l'UI : c'est le même appel que celui
				// dont sortent les cases verrouillées et les valeurs comptables ci-dessous, donc le
				// même formulaire, sans second critère qui puisse en désigner un autre
				$data->cerfaClass = \vat\VatLib::resolveCerfaClass($data->eStructure, $data->eFinancialYearCerfa, $search, $eDeclaration);
				$data->computedFields = \vat\VatLib::getComputedFields($data->eStructure, $data->eFinancialYearCerfa, $search, $eDeclaration);
				$data->collectedData = \vat\VatLib::getCollectedData($data->eStructure, $data->eFinancialYear, $search, $data->precision, $eDeclaration, $data->eFinancialYearCerfa);
				$data->expertMode = ($eDeclaration->notEmpty() and $eDeclaration['expertMode'] === TRUE);
				$data->isDeclared = ($eDeclaration->notEmpty() and $eDeclaration['status'] !== \vat\Declaration::DRAFT);
				$data->accountingChanges = [];

				// Ce que le journal a gagné ou perdu depuis le dernier enregistrement. Vaut aussi
				// pour un brouillon : rien n'oblige l'utilisateur à passer sa déclaration en
				// « déclarée » après l'avoir déposée, le statut ne dit donc pas où il en est.
				if($eDeclaration->hasData()) {
					$data->accountingChanges = \vat\VatLib::getAccountingChanges($data->eStructure, $search, $eDeclaration, $data->precision);
				}

				// On a trouvé
				if($eDeclaration->hasData()) {

					$data->cerfa = $eDeclaration->getArrayCopy()['data'] + ['eDeclaration' => $eDeclaration];
					// La période de la déclaration, et non celle que l'écran proposait : ouverte depuis
					// l'historique, elle peut appartenir à une autre année, gouvernée à une autre fréquence
					$data->vatParameters = \vat\VatLib::getPeriodForDeclaration($data->eStructure, $eDeclaration);
					$data->eFinancialYearCerfa = \vat\VatLib::getFinancialYearForCerfa($data->vatParameters);

					// Une déclaration ouverte par son id peut porter un exercice antérieur à ceux que
					// l'écran propose : c'est elle qui fait foi
					$data->eFinancialYear = $data->vatParameters['financialYear'];

				} else {

					// On génère
					$search = \vat\VatLib::getSearchForPeriod($data->vatParameters['from'], $data->vatParameters['to']);
					$data->cerfa = \vat\VatLib::getVatDataDeclaration($data->eStructure, $data->eFinancialYear, $search, precision: $data->precision, eFinancialYearCerfa: $data->eFinancialYearCerfa);

				}

				// L'écran affiche à l'euro, mais décide d'avertir comme la liquidation décide de refuser : au centime, et sur la
				// période de la déclaration, qu'une déclaration ouverte par son id a pu déplacer
				$data->rateTax = \vat\VatLib::getRateTaxGaps($data->eStructure, $data->eFinancialYear, \vat\VatLib::getSearchForPeriod($data->vatParameters['from'], $data->vatParameters['to']), $data->cerfa, $eDeclaration, $data->eFinancialYearCerfa);

				// Taxe sur le chiffre d'affaires des exploitants agricoles : une seule déclaration par an la porte,
				// choisie parmi toutes celles de la structure, et jamais l'année de création. Son assiette est le
				// dernier exercice clos avant l'année au titre de laquelle elle est due.
				$adarYear = \vat\AdarLib::getTaxYear($data->vatParameters, \vat\VatLib::getAllPeriodForStructure($data->eStructure));
				$eFinancialYearAdar = \vat\AdarLib::getTaxableFinancialYear($adarYear ?? (int)mb_substr($data->vatParameters['from'], 0, 4), $data->eFinancialYear);

				$data->adarIsDue = \vat\AdarLib::isDue($adarYear, $data->eStructure['startedAt'], $data->eFinancialYear);

				// Le registre n'a pas le millésime de la période : resolve() sert le plus proche, il
				// faut le dire à qui déclare — et dire de quel côté, les deux cas n'appelant pas la
				// même conduite
				$data->cerfaVersionGap = \vat\CerfaLib::getVersionGap(
					$data->cerfaType,
					$eDeclaration->hasData() ? $eDeclaration->getCerfaYear() : \vat\CerfaLib::getYearForPeriod($data->vatParameters['from'])
				);

				// Sans déclaration déposée sur la période précédente, le report du crédit ne peut pas être
				// pré-rempli : c'est à l'utilisateur de le saisir s'il en avait un
				$data->eDeclarationPrevious = \vat\VatLib::getPreviousDeclaration($data->vatParameters['from']);

				$data->adarBase = \vat\AdarLib::getTaxableBase($eFinancialYearAdar);
				$data->adarSubsidyAccounts = \vat\AdarLib::getSubsidyAccounts($eFinancialYearAdar);
				$data->unverifiedSubsidies = \vat\RawLib::getUnverifiedSubsidies($data->cerfaType, \vat\VatLib::getSearchForPeriod($data->vatParameters['from'], $data->vatParameters['to']), $data->precision);
				// Seule la ligne 02 du 3517-AGR compte les primes et aides (RawLib::nonTaxableSubsidies())
				$data->cOperationSubsidyToReceive = match($data->cerfaType) {
					\vat\Declaration::CA12A => \vat\RawLib::getSubsidiesToReceive(\vat\VatLib::getSearchForPeriod($data->vatParameters['from'], $data->vatParameters['to']), $data->precision),
					\vat\Declaration::CA12, \vat\Declaration::CA3, NULL => new \Collection(),
				};
				// Le 3517-AGR montre ces crédits dans le détail de sa ligne 14 (Ca12a_2025Ui::getDetailFields()) : l'encadré du
				// formulaire les répéterait
				$data->cOperationVatReversalEntered = match($data->cerfaType) {
					\vat\Declaration::CA12A => new \Collection(),
					\vat\Declaration::CA12, \vat\Declaration::CA3, NULL => \vat\RawLib::getVatReversalEntered(\vat\VatLib::getSearchForPeriod($data->vatParameters['from'], $data->vatParameters['to'])),
				};
				$adarFarmers = \vat\AdarLib::getFarmers($data->eFinancialYear);
				$adarDays = ($adarYear === NULL) ? NULL : \vat\AdarLib::getProrataDays($data->vatParameters, $adarYear, $data->eStructure['startedAt']);
				$data->adarTax = \vat\AdarLib::getTax($data->adarBase, $adarFarmers, $adarDays);
				// La partie forfaitaire seule, la taxe d'une base nulle : l'écran la dit à côté du montant
				$data->vatParameters['adarFixed'] = \vat\AdarLib::getTax(0.0, $adarFarmers, $adarDays);

				$data->vatParameters['nOperationPending'] = \vat\VatLib::countOperationsForPeriod($data->vatParameters['from'], $data->vatParameters['to']);
				$data->vatParameters['financialYearCerfa'] = $data->eFinancialYearCerfa;
				// Les prélèvements listés sous la ligne des livraisons à soi-même, dont le texte dépend de la forme
				$data->vatParameters['withdrawals'] = \vat\RawLib::getWithdrawalsForCerfa($data->cerfaType, $data->eFinancialYear, \vat\VatLib::getSearchForPeriod($data->vatParameters['from'], $data->vatParameters['to']));

				// Sur la période affichée, que la déclaration ouverte par son id a pu déplacer
				$data->caughtUp = \vat\VatLib::getCaughtUp($data->eStructure, \vat\VatLib::getSearchForPeriod($data->vatParameters['from'], $data->vatParameters['to']), $data->cerfaClass);
				// Une déclaration déposée n'a plus rien à chercher avant de partir, et une case corrigée à la main a pu les compter
				$data->cOperationUnlinked = $data->isDeclared ? new \Collection() : \vat\VatLib::getUnlinkedOperations(\vat\VatLib::getSearchForPeriod($data->vatParameters['from'], $data->vatParameters['to']));
				$data->eDeclarationRefundUnanswered = \vat\VatLib::getRefundUnanswered($data->vatParameters['from'], $data->vatParameters['to']);
				// La TVA restée aux à-nouveaux : même règle que les lignes non comptées, une déclaration déposée n'a plus à la chercher
				if($data->isDeclared) {
					$data->openingTax = NULL;
					$data->openingTaxCanDeduct = FALSE;
					$data->vatParameters['openingDeductibleTax'] = 0.0;
				} else {
					$openingTax = \vat\VatLib::getOpeningDeductibleTax($data->eFinancialYear, $data->vatParameters['from'], $eDeclaration);
					$data->openingTax = \vat\VatLib::getOpeningDeductibleTaxReport($data->eFinancialYear, $openingTax, $data->cerfa, $data->collectedData, $data->precision);
					// Une déclaration pas encore déposée ne se remplit qu'une fois sa période terminée (Declaration::isWritable())
					$data->openingTaxCanDeduct = ($data->vatParameters['to'] < \Clock::date());
					// La case des omissions qui la déclare n'en dit pas plus que la comptabilité : l'avertissement des omissions la retranche
					$data->vatParameters['openingDeductibleTax'] = $openingTax['amount'];
				}

				// La TVA à rendre sur l'autoconsommation se déclare sur l'annuelle : le point de clôture qui
				// la saisit s'atteint d'ici, avant comme après la clôture
				$data->selfConsumption = ($data->cerfaType === \vat\Declaration::CA3) ? NULL : \financialYear\ClosingSelfConsumptionLib::getData($data->eStructure, $data->eFinancialYear);
				break;

			case 'history':
				$data->cDeclaration = \vat\DeclarationLib::getHistory(array_column($data->allPeriods, 'from'));
				// L'Historique montre aussi l'exercice précédent, qui a pu être tenu dans un autre régime
				$data->withAccounted = (
					$data->eFinancialYear->isCashReceipts() === FALSE or
					$data->cDeclaration->find(fn($eDeclaration) => $eDeclaration['financialYear']->isCashReceipts() === FALSE)->notEmpty()
				);
				break;
		}

		// Le disque de l'exercice change le régime et la fréquence de l'exercice affiché, que la page des
		// exercices n'a jamais traversé : assertUpdateVat() exige des valeurs qu'une page pose. Posées ici, au
		// seul point de sortie, elles valent pour l'exercice que la route a retenu en dernier, quel que soit le
		// chemin qui l'a réaffecté.
		\financialYear\FinancialYearLib::prepareForVatSettings($data->eStructure, $data->eFinancialYear);

		throw new ViewAction($data);

	})
	/**
	 * Le détail du montant pré-rempli d'une case, dans un panneau ouvert depuis son code (CerfaUi::getDetailFields()) :
	 * la ligne 14 du 3517-AGR. La période se résout comme celle de l'onglet du formulaire, et la déclaration ouverte par
	 * son id fait foi de la sienne.
	 */
	->get('/declaration-de-tva/detail', function($data) {

		$data->allPeriods = \vat\VatLib::getAllPeriodForDeclaration($data->eStructure, $data->eStructure['eFinancialYear']);

		if($data->allPeriods === []) {
			throw new NotExistsAction();
		}

		$eDeclaration = \vat\DeclarationLib::getById(GET('id'));

		$data->vatParameters = $eDeclaration->hasData()
			? \vat\VatLib::getPeriodForDeclaration($data->eStructure, $eDeclaration)
			: \vat\VatLib::extractCurrentPeriod($data->allPeriods, GET('from'));

		$data->eFinancialYear = $data->vatParameters['financialYear'];

		if($data->eFinancialYear->hasVatSettings() === FALSE) {
			throw new NotExistsAction();
		}

		$cerfaType = $eDeclaration->hasData()
			? $eDeclaration['cerfa']
			: \vat\DeclarationLib::getCerfa(\vat\VatLib::getFinancialYearForCerfa($data->vatParameters));

		if($cerfaType !== \vat\Declaration::CA12A or GET('field') !== '0600') {
			throw new NotExistsAction();
		}

		$data->detail = \vat\RawLib::getVatReversalDetail(\vat\VatLib::getSearchForPeriod($data->vatParameters['from'], $data->vatParameters['to']));
		$data->total = \vat\RawLib::getVatReversalTotal($data->detail);
		// Le formulaire est servi à l'euro (onglet du formulaire, `precision = 0`)
		$data->totalRounded = round($data->total);

		throw new ViewAction($data);

	})
	/**
	 * Recalcule les cases dérivées à chaque saisie. C'est la seule source de vérité : le navigateur
	 * n'applique que ce que le serveur lui renvoie.
	 */
	->post('/vat/computeCerfa', function($data) {

		$data->eStructure->validateLegalInfo();

		['input' => $input, 'search' => $search, 'from' => $from, 'to' => $to] = \vat\VatLib::readCerfaPost($data->eStructure, $data->eStructure['eFinancialYear']);

		// Le recalcul suit le formulaire de la déclaration ouverte, comme l'écran qui l'a postée
		$eDeclaration = \vat\DeclarationLib::getByDates($from, $to);

		// Et quand il n'y en a pas encore — première saisie — c'est l'exercice de la période qui dit
		// le formulaire, pas celui sélectionné dans l'application.
		$period = \vat\VatLib::getPeriodForDates($data->eStructure, $data->eStructure['eFinancialYear'], $from, $to);
		$eFinancialYearCerfa = \vat\VatLib::getFinancialYearForCerfa($period);

		$data->precision = 0;
		$data->cerfa = \vat\VatLib::getVatDataDeclaration($data->eStructure, $period['financialYear'], $search, precision: $data->precision, input: $input, eDeclaration: $eDeclaration, eFinancialYearCerfa: $eFinancialYearCerfa);
		$data->computedFields = \vat\VatLib::getComputedFields($data->eStructure, $eFinancialYearCerfa, $search, $eDeclaration);

		throw new ViewAction($data);

	})
	->post('/vat/saveCerfa', function($data) {

		\structure\Structure::validateConnected('canManageAccounting');
		$data->eStructure->validateLegalInfo();

		['input' => $input, 'search' => $search, 'from' => $from, 'to' => $to, 'expertMode' => $expertMode] = \vat\VatLib::readCerfaPost($data->eStructure, $data->eStructure['eFinancialYear']);

		$data->vatParameters = \vat\VatLib::getPeriodForDates($data->eStructure, $data->eStructure['eFinancialYear'], $from, $to);

		// La déclaration se rattache à l'exercice de sa période, et non à celui sélectionné dans
		// l'application : c'est ce champ qui pilote l'historique et les écritures de liquidation
		$data->eFinancialYear = $data->vatParameters['financialYear'];

		$fw = new FailWatch();

		\financialYear\HasVatLib::check($data->eStructure, $data->eFinancialYear);

		$fw->validate();

		// L'écran remplace la déclaration par un formulaire tant qu'un GAEC n'a pas dit sa forme et
		// son nombre d'associés ; le POST, lui, reste contournable
		if($data->eFinancialYear->hasGaecInformation() === FALSE) {
			throw new NotExpectedAction('Missing GAEC information on financial year');
		}

		// Distinguer la déclaration enregistrée d'une période encore vierge : c'est la première, quand
		// elle existe, qui porte le formulaire et le millésime à réutiliser
		$eDeclarationExisting = \vat\DeclarationLib::getByDates($from, $to);

		$eDeclaration = $eDeclarationExisting->empty()
			? new \vat\Declaration([
				'from' => $from,
				'to' => $to,
				'limit' => $data->vatParameters['limit'],
				'financialYear' => $data->eFinancialYear,
				'accountedWithOperations' => FALSE,
				'declaredAt' => NULL,
			])
			: $eDeclarationExisting;

		// Le formulaire désactive ses champs sur une période close ou déjà comptabilisée, mais le
		// POST reste contournable, et un envoi a pu partir depuis l'affichage de la page (R-91) :
		// c'est ici que la règle est opposable
		if($eDeclaration->acceptUpdate() === FALSE) {
			\vat\Declaration::fail(($eDeclaration->exists() and $eDeclaration['hasTransmissionPending']) ? 'status.transmissionPending' : 'status.locked');
		}

		$fw->validate();

		// Sur le formulaire de la déclaration, qui est celui que l'écran a servi
		$input = \vat\VatLib::getVatDataToSave($data->eStructure, $data->eFinancialYear, $search, $input, $expertMode, $eDeclarationExisting, \vat\VatLib::getFinancialYearForCerfa($data->vatParameters));

		// Le remboursement demandé se contrôle contre le crédit que ce formulaire dégage, et contre l'événement
		// que la demande a déjà enregistré
		$eDeclarationRefund = new \vat\Declaration([
			'cerfa' => $eDeclarationExisting->hasData() ? $eDeclarationExisting['cerfa'] : \vat\DeclarationLib::getCerfa(\vat\VatLib::getFinancialYearForCerfa($data->vatParameters)),
			'cerfaYear' => $eDeclarationExisting->hasData() ? $eDeclarationExisting->getCerfaYear() : NULL,
			'from' => $from,
			'to' => $to,
			'data' => $input,
			'refundEvent' => $eDeclarationExisting->empty() ? NULL : $eDeclarationExisting['refundEvent'],
		]);

		$requestedField = $eDeclarationRefund->getCerfaClass()::REFUND_REQUESTED_FIELD;

		$fw = new FailWatch();

		$eDeclarationRefund->build(['refundRequested'], ['refundRequested' => $input[$requestedField] ?? 0], new PropertyList()->setWrapper(fn() => $requestedField));

		$fw->validate();

		\vat\DeclarationLib::saveCerfa($data->eStructure, $data->eFinancialYear, $from, $to, $input, $data->vatParameters['limit'], $expertMode, $eDeclarationExisting, \vat\VatLib::getFinancialYearForCerfa($data->vatParameters));

		// saveCerfa() relit sous verrou la garde lue par la page, et nomme son refus
		$fw->validate();

		throw new ReloadAction('vat', 'Declaration::saved');

	})
	/**
	 * Les ventes que la déclaration ouverte ne peut pas régulariser ont été déclarées par une rectificative de leur
	 * période : elle les prendra à son dépôt sans les compter.
	 */
	->post('/vat/doMarkRectified', function($data) {

		\structure\Structure::validateConnected('canManageAccounting');

		$from = POST('from');
		$to = POST('to');

		if(\vat\VatLib::getPeriodForDates($data->eStructure, $data->eStructure['eFinancialYear'], $from, $to) === NULL) {
			throw new NotExpectedAction('Unknown VAT declaration period');
		}

		// Une déclaration déposée a déjà décidé de ce qu'elle prenait : le bouton ne s'affiche pas, le POST reste
		// contournable
		$eDeclaration = \vat\DeclarationLib::getByDates($from, $to);

		if($eDeclaration->notEmpty() and $eDeclaration['status'] !== \vat\Declaration::DRAFT) {
			throw new NotExpectedAction('This VAT declaration is already declared');
		}

		\vat\VatLib::markRectified($from, $to);

		throw new ReloadAction('vat', 'Declaration::rectified');

	})
	/**
	 * Le choix de l'utilisateur pour une facture reçue de l'onglet Factures d'achat : déduire sa taxe sur la période de son droit,
	 * à son règlement, ou laisser la règle décider. La déclaration déposée a figé ce qu'elle a pris, et une facture tracée
	 * garde ce que sa déclaration a pris (`vat\DeclarationPurchaseLib::attachDeclaration()`) : le choix n'y change plus
	 * rien. La roue ne s'affiche pas dans ces deux cas, le POST reste contournable.
	 */
	->post('/vat/doUpdateDeductionChoice', function($data) {

		\structure\Structure::validateConnected('canManageAccounting');

		$from = POST('from');
		$to = POST('to');

		if(\vat\VatLib::getPeriodForDates($data->eStructure, $data->eStructure['eFinancialYear'], $from, $to) === NULL) {
			throw new NotExpectedAction('Unknown VAT declaration period');
		}

		$eInvoicing = \invoicing\InvoicingLib::getById(POST('invoicing', '?int'))->validate('canWrite');

		if($eInvoicing->isBuyer() === FALSE) {
			throw new NotExpectedAction('Not a received invoice');
		}

		$fw = new \FailWatch();

		$eDeclaration = \vat\DeclarationLib::getByDates($from, $to);

		if($eDeclaration->isDeclared() or \vat\DeclarationPurchaseLib::isTraced($eInvoicing)) {
			\vat\Declaration::fail('status.locked');
		}

		$fw->validate();

		$eInvoicing->build(['vatDeductionChoice'], $_POST);

		$fw->validate();

		\invoicing\InvoicingLib::update($eInvoicing, ['vatDeductionChoice']);

		throw new ReloadAction();

	})
	->get('/etats-financiers/declaration-de-tva/operations', function($data) {

		$data->eDeclaration = \vat\DeclarationLib::getById(GET('id'));

		if($data->eDeclaration->empty()) {
			throw new NotExistsAction('Unknown declaration');
		}

		$data->eFinancialYearOperations = \vat\VatLib::getFinancialYearForOperations();

		$dataFromDeclaration = \vat\VatLib::generateOperationsFromDeclaration($data->eStructure, $data->eDeclaration);
		$data->cerfaCalculated = $dataFromDeclaration['cerfaCalculated'];
		$data->cerfaDeclared = $dataFromDeclaration['cerfaDeclared'];
		$data->cOperation = $dataFromDeclaration['cOperation'];
		$data->rateTaxUndeclared = $dataFromDeclaration['rateTaxUndeclared'];
		$data->isLiquidatedByClosing = $dataFromDeclaration['isLiquidatedByClosing'];

		// Le même contrôle que celui qui refuse la comptabilisation, pour le dire avant le clic
		$data->operationsBalance = \vat\VatLib::getOperationsBalance($data->cOperation);

		// Les taxes assimilées autres que l'ADAR sont déclarées mais jamais écrites : on le dit
		// plutôt que de laisser croire que la liquidation couvre tout le total à payer
		$data->unbookedAssimilatedTaxes = \vat\VatLib::getUnbookedAssimilatedTaxes($data->eDeclaration);

		// Rappelé avant de comptabiliser : l'onglet de contrôle le signale déjà, mais on peut
		// arriver ici sans y être passé
		$data->hasIntracomGoodsIncompatibility = \vat\VatLib::hasIntracomGoodsIncompatibility(
			$data->eStructure,
			$data->eDeclaration['financialYear'],
			$data->eDeclaration['cerfa'],
			\vat\VatLib::getSearchForPeriod($data->eDeclaration['from'], $data->eDeclaration['to'])
		);

		throw new ViewAction($data);

	})
;
?>
