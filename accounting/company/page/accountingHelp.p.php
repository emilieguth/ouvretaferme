<?php
new \company\AccountingHelpPage(function($data) {

	\structure\StructureLib::load($data);

	$data->eStructure->validate('canManageAccounting');

	\company\AccountingHelpLib::connect($data->eStructure);

})
	// get() et non read() : la page n'affiche pas un élément désigné par son identifiant, elle
	// montre l'état de la structure. read() chercherait un id en paramètre et échouerait sans lui.
	->get('/@/company/accountingHelp', function($data) {

		// La dernière demande, traitée ou non : une demande traitée reste sur la page avec son fil,
		// et une nouvelle ne s'ouvre que sur demande. Elle vaut pour toute la structure, pas pour
		// celui qui l'a déposée.
		$data->eAccountingHelp = \company\AccountingHelpLib::getLastByStructure($data->eStructure);
		$data->origin = GET('origin');

		if(
			$data->eAccountingHelp->notEmpty() and
			($data->eAccountingHelp['status'] !== \company\AccountingHelp::DONE or GET('new', 'bool') === FALSE)
		) {

			$data->eAccountingHelp['cYear'] = \help\YearLib::getByAccountingHelp($data->eAccountingHelp);
			$data->eAccountingHelp['cFile'] = \help\FileLib::getByAccountingHelp($data->eAccountingHelp);

			$data->cMessage = \help\MessageLib::getByAccountingHelp($data->eAccountingHelp, \help\Message::STRUCTURE);

			\help\MessageLib::fillUnread($data->eAccountingHelp, $data->cMessage, \help\Message::STRUCTURE);

			\help\MessageLib::markRead($data->eAccountingHelp, \help\Message::STRUCTURE);

			$data->eAccountingHelp['hasAssociates'] = $data->eAccountingHelp['cYear']->contains(fn(\help\Year $eYear) => $eYear['associates'] !== NULL);
			$data->reply = GET('reply', 'bool');

			throw new ViewAction($data);

		}

		$data->eAccountingHelp = new \company\AccountingHelp();

		// Une demande en cours se suit pendant un essai, une nouvelle ne se dépose pas (Subscription::TRIAL_CLOSED).
		if($data->eStructure->acceptFeature(\structure\Structure::FEATURE_ACCOUNTING_HELP) === FALSE) {

			$data->featureOffer = \structure\StructureLib::getFeatureOffer($data->eStructure, \structure\Structure::FEATURE_ACCOUNTING_HELP, TRUE);

			throw new ViewAction($data, ':locked');

		}

		$data->eStructure['hasAccountingHelp'] = \structure\StructureLib::hasSubscribedFeature($data->eStructure, \structure\Structure::FEATURE_ACCOUNTING_HELP);
		$data->featureOffer = $data->eStructure['hasAccountingHelp'] ? [] : \structure\StructureLib::getFeatureOffer($data->eStructure, \structure\Structure::FEATURE_ACCOUNTING_HELP, TRUE);

		if($data->eStructure->usesAccounting()) {
			$data->eFinancialYear = \financialYear\FinancialYearLib::getLastOpen();
		} else {
			$data->eFinancialYear = new \financialYear\FinancialYear();
		}

		$data->eYear = \help\YearLib::getNew($data->eStructure, $data->eFinancialYear);
		$data->tosFeature = \user\TosLib::isPendingForFeature(\user\ConnectionLib::getOnline());

		throw new ViewAction($data);

	})
	->get('createMessage', function($data) {

		throw new RedirectAction(\structure\StructureUi::urlBase($data->eStructure).'/company/accountingHelp?reply=1');

	})
	->post('doCreateMessage', function($data) {

		$eAccountingHelp = \company\AccountingHelpLib::getLastByStructure($data->eStructure);

		if($eAccountingHelp->empty()) {
			throw new NotExistsAction();
		}

		// Au-delà de post_max_size, PHP vide $_POST et $_FILES sans lever d'erreur : l'envoi tronqué
		// se lirait sinon comme un message vide.
		if((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0 and $_POST === [] and $_FILES === []) {
			throw new FailAction('company\\AccountingHelp::requestTooBig');
		}

		$fw = new FailWatch();

		$eMessage = new \help\Message();
		$eMessage->build(\help\MessageLib::getPropertiesCreate(), $_POST);

		$fw->validate();

		$files = \help\FileLib::getUploaded($_FILES['files'] ?? []);

		\help\MessageLib::createForStructure($eAccountingHelp, $eMessage, $files);
		\help\MessageLib::notifyTeam($eAccountingHelp, $eMessage, $data->eStructure);

		throw new ReloadAction('help', 'Message::created');

	})
	->get('download', function($data) {

		$eAccountingHelp = \company\AccountingHelpLib::getByStructureAndId($data->eStructure, GET('accountingHelp', 'int'));

		$eFile = \help\FileLib::getByAccountingHelpAndId($eAccountingHelp, GET('id', 'int'), \help\Message::STRUCTURE);

		if($eFile->empty()) {
			throw new NotExistsAction();
		}

		throw new DataAction(
			\help\FileLib::getContent($eFile),
			'application/octet-stream',
			$eFile['name']
		);

	})
	->post('checkStep', function($data) {

		$fw = new FailWatch();

		$e = new \company\AccountingHelp(['structure' => $data->eStructure]);
		$e->build(\company\AccountingHelpLib::getPropertiesCreate(), $_POST);

		\help\YearLib::buildFromInput($e, $_POST, array_filter(POST('fecName', 'array'), is_string(...)));
		\help\YearLib::checkFecFiles(\help\FileLib::getUploaded($_FILES['fec'] ?? []));

		$fw->validate();

		$t = new AjaxTemplate();
		$t->js()->eval('CompanyAccountingHelp.advance()');

		throw new JsonAction($t->pushInstructions()->getOutput());

	})
	->doCreate(function($data) {

		// Les documents de la demande partent aux contrôles d'une IA, ce que le formulaire annonçait
		\user\TosLib::acceptOnFeature(\user\ConnectionLib::getOnline(), \user\Tos::ACCOUNTING_HELP);

		// Le parcours de démarrage renvoie chez lui, avec sa confirmation : l'utilisateur y a
		// deux autres propositions à choisir, le dépôt n'était qu'une des trois.
		if(POST('origin') === \company\OnboardingLib::ORIGIN) {
			throw new RedirectAction('/comptabilite/parametrer?structure='.$data->eStructure['id'].'&success=company\\AccountingHelp::created');
		}

		if(POST('origin') === \company\OnboardingLib::ORIGIN_FINANCIAL_YEAR) {
			throw new RedirectAction(\structure\StructureUi::urlOverview($data->eStructure).'?success=company\\AccountingHelp::created');
		}

		throw new ReloadAction('company', 'AccountingHelp::created');

	});

?>
