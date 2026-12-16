<?php
new \cash\RegisterPage(function($data) {
	\structure\StructureLib::load($data, accounting: TRUE);
	$data->eStructure->validate('canObserveAccounting');
})
	->getCreateElement(function($data) {

		// L'année du jour, ou la dernière quand l'année neuve n'est pas encore ouverte, comme `RegisterLib::isCashReceipts()`
		$eFinancialYear = \financialYear\FinancialYearLib::getFinancialYearForDateOrLast(\Clock::date());

		$cPaymentMethod = \cash\RegisterLib::getPaymentMethods($data->eStructure);

		$eRegister = new \cash\Register([
			'cPaymentMethod' => $cPaymentMethod,
			'paymentMethod' => $cPaymentMethod->find(
				fn($ePaymentMethod) => $ePaymentMethod['id'] === GET('paymentMethod', '?int'),
				limit: 1,
				default: new \payment\Method()
			),
			'hasAccounts' => $eFinancialYear->empty() ? FALSE : ($eFinancialYear['accountingMode'] === \financialYear\FinancialYear::ACCOUNTING)
		]);

		$eRegister['acceptAccounts'] = \cash\RegisterLib::acceptAccounts($eRegister);

		// Le formulaire ne demande pas les numéros de compte : le cahier n'en tient pas
		if($eRegister['acceptAccounts'] === FALSE) {
			$eRegister['hasAccounts'] = FALSE;
		}

		return $eRegister;

	})
	->create(function($data) {

		// Le formulaire seul propose un compte : l'enregistrement contrôle celui qu'il reçoit
		if($data->e['acceptAccounts']) {
			\cash\RegisterLib::proposeAccounts($data->e);
		}

		\cash\RegisterLib::proposeBank($data->e);
		\cash\RegisterLib::proposeExisting($data->e);
		$data->e['stripeMethodIds'] = \cash\RegisterLib::getStripeMethodIds($data->e);

		// Une closure passée à create() prend en charge le rendu, elle ne s'y ajoute pas
		throw new ViewAction($data);

	})
	->doCreate(fn($data) => throw new RedirectAction(\structure\StructureUi::urlCash($data->e).'&success=cash\\Register::created'));

new \cash\RegisterPage(function($data) {
	\structure\StructureLib::load($data, accounting: TRUE);
	$data->eStructure->validate('canObserveAccounting');
}, propertiesUpdate: fn(\cash\Register $e) => [...\cash\RegisterLib::getPropertiesUpdate(INPUT('origin'))($e), ...\cash\RegisterLib::getPropertiesReceived($e)])
	->update(function($data) {

		// Vide pour un cahier qui ne peut recevoir aucun autre mode : le panneau ne montre alors pas le champ
		$data->e['cMethodReceivable'] = $data->e->acceptPaymentMethodsReceived() ? \cash\RegisterLib::getPaymentMethodsReceivable($data->e) : new \Collection();
		$data->e['paymentMethodsReceived'] = \cash\RegisterMethodLib::getByRegister($data->e);

		$data->e['isCashReceipts'] = \cash\RegisterLib::isCashReceipts();
		$data->e['acceptAccounts'] = \cash\RegisterLib::acceptAccounts($data->e, GET('origin'));
		$data->e['cashAccountTransfers'] = \cash\RegisterLib::getCashAccountTransfers($data->e);

		// Une closure passée à update() prend en charge le rendu, elle ne s'y ajoute pas
		throw new ViewAction($data);

	})
	->doUpdate(fn($data) => throw new ReloadAction('cash', $data->e->getUpdatedKey()))
	// Écran d'import de la précomptabilité : seuls les numéros de compte y sont demandés
	->doUpdateProperties('doUpdateAccounts', ['hasAccounts', 'accountNumber', 'transferInitial', 'bankAccountNumber'], fn($data) => throw new ReloadAction('cash', $data->e->getUpdatedKey()))
	->write('doClose', function($data) {

		$date = \cash\Register::POST('date', 'closedAt', fn() => throw new NotExpectedAction());

		$data->e['isCashReceipts'] = \cash\RegisterLib::isCashReceipts();

		\cash\RegisterLib::checkCloseDate($data->e, $date);
		\cash\RegisterLib::checkClose($data->e, $date);

		$validated = \cash\RegisterLib::close($data->e, $date);

		// Le message ne dit d'enregistrer la suite que si la saisie reste ouverte après la validation
		$entryOpen = new \cash\Cash(['register' => $data->e])->acceptCreate();

		throw new ReloadAction('cash', $data->e['isCashReceipts'] ? 'Register::updatedClosedCashReceipts' : 'Register::updatedClosed', [$date, $entryOpen, $validated]);

	}, validate: ['canUpdate', 'acceptClose'])
	// Le geste du panneau de validation quand la période attend encore des opérations à importer : un cahier relié
	// n'importe rien, sa file se traite ligne à ligne
	->write('doImportAndClose', function($data) {

		$date = \cash\Register::POST('date', 'closedAt', fn() => throw new NotExpectedAction());

		if($data->e->isLinked()) {
			throw new NotExpectedAction('Register #'.$data->e['id'].' is linked');
		}

		$data->e['isCashReceipts'] = \cash\RegisterLib::isCashReceipts();

		$validated = \cash\RegisterLib::importAndClose($data->e, $date);

		$entryOpen = new \cash\Cash(['register' => $data->e])->acceptCreate();

		throw new ReloadAction('cash', $data->e['isCashReceipts'] ? 'Register::updatedClosedCashReceipts' : 'Register::updatedClosed', [$date, $entryOpen, $validated]);

	}, validate: ['canUpdate', 'acceptClose', 'acceptImport'])
	->doUpdateProperties('doUpdateStatus', ['status'], function($data) {

		// Un cahier désactivé rend son compte : sans quoi il continuerait de le réserver et aucun
		// cahier ne pourrait prendre sa suite
		if($data->e['status'] === \cash\Register::INACTIVE) {
			\cash\RegisterLib::unlink($data->e, \cash\Import::STRIPE);
			\cash\RegisterLib::unlink($data->e, \cash\Import::SUMUP);
		}

		throw new ReloadAction();

	})
	// Le panneau « Corriger » de la rangée « Solde » : les causes de l'écart entre les cahiers et leur compte
	->read('ledger', function($data) {

		$data->comparison = \cash\LedgerGapLib::getByRegister($data->e);
		$data->eFinancialYear = \cash\LedgerGapLib::getFinancialYear();

		// Un lien « Corriger » ouvert avant que l'écart soit corrigé arrive sans écart : le panneau le dit, sans cause
		$data->causes = ($data->comparison !== NULL and \cash\LedgerGapLib::isGap($data->comparison))
			? \cash\LedgerGapLib::getCauses($data->comparison, $data->eFinancialYear)
			: [];

		// Le solde initial se corrige sur le cahier que la cause désigne, seul sur son compte pour un écart d'ouverture
		foreach($data->causes as $key => $cause) {

			$eRegisterInitial = match($cause['type']) {
				\cash\LedgerGapLib::INITIAL => $cause['eRegister'],
				\cash\LedgerGapLib::OPENING_DIFFERENT => $data->comparison['isShared'] ? new \cash\Register() : $data->e,
				default => new \cash\Register(),
			};

			$data->causes[$key]['eRegisterInitial'] = ($eRegisterInitial->notEmpty() and $eRegisterInitial->assertUpdateInitial()) ? $eRegisterInitial : new \cash\Register();

			// L'écriture de correction s'ouvre dans le formulaire du journal, que seule la gestion de la comptabilité atteint
			$data->causes[$key]['acceptCorrection'] = (
				$data->eStructure->canManageAccounting() and
				\cash\LedgerGapLib::acceptCorrection($data->comparison, $cause, $data->eFinancialYear)
			);

		}

		$cJournalCodeBilan = \journal\JournalCodeLib::getForBilan();
		$data->eJournalCodeBilan = $cJournalCodeBilan->empty() ? new \journal\JournalCode() : $cJournalCodeBilan->first();

		throw new ViewAction($data);

	})
	// Le partenaire est celui du mode du cahier (`Register::getPartnerByMethod()`) : l'entrée ne fait que le confirmer
	->read('link', function($data) {

		$partner = \cash\Import::GET('partner', 'partner', fn() => throw new NotExpectedAction());

		if($partner !== $data->e->getPartnerByMethod()) {
			throw new NotExpectedAction('Register #'.$data->e['id'].' is not read by partner '.$partner);
		}

		$reprise = \cash\RegisterLib::getPartnerReprise($data->e, $partner, \cash\Register::GET('fromDate', 'closedAt'));

		// Relié, un cahier Stripe pourrait passer sous zéro, ce que le PCG refuse au compte de caisse dans l'exercice
		// de la date de reprise, seule date lue
		if($data->e->isCashAccountRefusedOnLink($reprise['date'])) {
			$data->e['acceptAccounts'] = \cash\RegisterLib::acceptAccounts($data->e);
			throw new ViewAction($data, ':linkStripeCash');
		}

		$data->e['isCashReceipts'] = \cash\RegisterLib::isCashReceipts();
		// Pour la confirmation de la désactivation que propose la carte d'écart de solde
		$data->e['notImported'] = \cash\CashLib::getNotImportedTotals($data->e);

		$data->partner = $partner;
		$data->fromDate = $reprise['date'];
		$data->dateMinimum = $reprise['dateMinimum'];
		$data->dateLastValid = $reprise['dateLastValid'];
		$data->dateFirst = $reprise['dateFirst'];
		$data->isOpen = $reprise['isOpen'];
		$data->balance = $reprise['balance'];
		$data->amountInitial = \cash\RegisterLib::getLinkInitialAmount($reprise);
		$data->balanceRegister = $data->e['balance'];
		$data->hasBalanceGap = \cash\RegisterLib::hasLinkBalanceGap($reprise, $data->balanceRegister);
		$data->acceptBalance = \cash\RegisterLib::acceptLinkBalance($reprise, $data->balanceRegister);
		$data->isLinkable = $reprise['isLinkable'];

		throw new ViewAction($data);

	}, addValidate: ['canWrite', 'acceptLinkPartner'])
	->write('doLink', function($data) {

		$partner = \cash\Import::POST('partner', 'partner', fn() => throw new NotExpectedAction());

		if($partner !== $data->e->getPartnerByMethod()) {
			throw new NotExpectedAction('Register #'.$data->e['id'].' is not read by partner '.$partner);
		}

		// closedAt est la seule propriété de type date du modèle : elle sert de validateur de format
		$fromDate = \cash\Register::POST('fromDate', 'closedAt', fn() => throw new NotExpectedAction());

		$data->e['isCashReceipts'] = \cash\RegisterLib::isCashReceipts();

		$fw = new FailWatch();

		if(\cash\RegisterLib::acceptLinkDate($data->e, $fromDate) === FALSE) {
			$bound = \cash\RegisterLib::getLinkMinimumDate($data->e);
			\cash\Register::fail('fromDate.notLinkable', [$data->e, $bound, \cash\RegisterLib::isLinkable($bound)]);
		}

		$fw->validate();

		// Le panneau ne propose pas la liaison, mais le POST reste contournable
		if($data->e->isCashAccountRefusedOnLink($fromDate)) {
			$data->e['acceptAccounts'] = \cash\RegisterLib::acceptAccounts($data->e);
			throw new FailAction('cash\Register::linkStripeCash', [$data->e]);
		}

		// Le masquage du bouton ne suffit pas : le POST reste contournable, le partenaire relit donc le solde
		$eCashInitial = \cash\PartnerLib::prepareLink($data->e, $fromDate, $_POST, $partner);

		$eImport = \cash\RegisterLib::link($data->e, $partner, $fromDate, $eCashInitial);

		throw new ReloadAction('cash', $eImport['status'] === \cash\Import::ERROR ?
			'Register::linkedWithError' :
			'Register::linked', [$partner]);

	}, validate: ['canUpdate', 'acceptLinkPartner'])
	->doDelete(fn($data) => throw new RedirectAction(\structure\StructureUi::urlCash($data->e).'&success=cash\\Register::deleted'));
