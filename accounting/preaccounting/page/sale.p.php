<?php

new Page(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canObserveAccounting');

	if($data->eStructure->usesAccounting() === FALSE) {
		throw new RedirectAction('/comptabilite/parametrer?structure='.$data->eStructure['id']);
	}

	// Ce qui donne son compte à un article vendu, quel que soit l'étage : la catégorie de produit, ou le
	// produit lui-même. Les deux se pèsent ensemble parce qu'un seul suffit à faire marcher l'import, et
	// que la bande d'orientation ne s'adresse qu'à celui qui n'en a aucun.
	//
	// ⚠️ L'ordre n'est pas indifférent : `or` court-circuite, donc la structure déjà paramétrée par
	// catégorie ne paie pas la requête sur ses produits.
	//
	// ⚠️ La colonne est nullable et vaut NULL sur 3 879 des 6 242 structures : son défaut `PHP([])` ne
	// s'applique qu'à la construction, jamais aux lignes déjà écrites. Comparer sans replier ramenait
	// « paramétré » pour exactement les structures qui ne le sont pas. Même repli qu'AccountLib:119.
	$data->hasSaleAccount = (
		($data->eStructure->conf(\account\Configuration::class)['profileAccountNumber'] ?? []) !== []
		or \product\ProductLib::hasAccountByStructure($data->eStructure)
	);

	// Posé pour toutes les sources, l'écran de synthèse comme celui d'un mois : ils ouvrent la même
	// impasse et portent la même bande.
	$data->productsActive = \product\ProductLib::countActiveByStructure($data->eStructure);

})
	->get('/@/import/ventes:synthese', function($data) {

		$data->summary = \preaccounting\ResumeLib::getImportSummary($data->eStructure);

		// La valeur des ventes d'un client déclaré vient du point de clôture, pas de l'import : l'écran dit où la saisir
		$data->hasSelfConsumption = \selling\CustomerLib::getSelfConsumptionByStructure($data->eStructure)->notEmpty();

		if($data->summary['total'] === 0) {

			$data->emptyReason = \preaccounting\ResumeLib::getEmptyReason($data->eStructure, $data->summary);

			// La bande sans trace ne propose que ce que l'écran visé laissera faire : chaque geste reprend la
			// garde de la route où il mène.
			if($data->emptyReason['reason'] === \preaccounting\ResumeLib::EMPTY_NO_TRACE) {

				$eBankAccount = $data->emptyReason['eBankAccount'];

				if($eBankAccount->empty()) {

					$data->eStructure['canCreateBankAccount'] = new \bank\BankAccount()->canCreate();
					$data->eStructure['canCreateRegister'] = new \cash\Register()->canCreate();
					// Un cahier archivé ne reçoit plus rien : seul un cahier actif dispense d'en configurer un.
					$data->eStructure['hasRegister'] = \cash\RegisterLib::getActive()->notEmpty();

				} else {

					$eBankAccount['canImport'] = (
						$data->eStructure->canManageAccounting() and
						$eBankAccount->acceptImport()
					);

					// La garde de /bank/account:connect, et celle d'EnableBanking qui la suit : une structure de
					// formation, ou de test sur le bac à sable, ne se relie à aucune banque.
					$eBankAccount['canConnect'] = (
						$data->eStructure->canManageAccounting() and
						$data->eStructure->acceptRealService() and
						$data->eStructure->acceptRealAccounting() and
						$eBankAccount->acceptConnectEnableBanking() and
						\bank\BankAccountLib::acceptConnection()
					);

				}

			}

		} else {

			// Les comptes ne servent qu'à importer : une structure qui n'a plus rien à importer ni aucun
			// règlement en attente n'a rien à paramétrer, et la bande lui demanderait un geste sans usage
			$data->hasSaleToImport = \preaccounting\ResumeLib::hasSaleToImport($data->summary);

			// L'astuce explique ce que fait l'import une fois des règlements arrivés : sur l'écran vide, elle
			// passerait au-dessus du seul geste qui en fait arriver.
			$data->tip = \structure\TipLib::pickOne($data->eUserOnline, 'accounting-pre-accounting-summary');

		}

		// Une seule porte de TVA, en tête : tant qu'elle n'est pas répondue, aucun mois ne propose d'importer
		$data->hasVatGate = \financialYear\HasVatLib::prepare($data, $data->eStructure['eFinancialYear'], 'import');
		$data->canImportMonth = (
			$data->eStructure->canManageAccounting() and
			$data->eStructure['eFinancialYear']->acceptAccountingWrite() and
			$data->hasVatGate === FALSE
		);

		// Le mois que sa page vient d'importer, et combien d'opérations y sont entrées. L'adresse survit
		// à l'import : rechargée quand le mois a de nouveau des opérations prêtes, elle cacherait sa porte
		// derrière un compte rendu périmé.
		$imported = GET('imported', '?string');
		$data->imported = ($imported !== NULL and array_key_exists($imported, $data->summary['months']) and $data->summary['months'][$imported]['ready'] === 0) ? [$imported => GET('operations', 'int')] : [];

		throw new ViewAction($data);

	})
	->get('/@/import/ventes:regulariser', function($data) {

		$data->summary = \preaccounting\ResumeLib::getImportSummary($data->eStructure);

		$data->month = GET('month', '?string');
		[$from, $to] = \preaccounting\ResumeLib::getPendingPeriod($data->month, $data->summary);

		$data->cPayment = \preaccounting\ResumeLib::getPendingPayments($data->eStructure, $from, $to);
		$data->cSale = \preaccounting\ResumeLib::getUnpaidSales($data->eStructure, $from, $to);

		$data->cPaymentBySale = \preaccounting\ResumeLib::getPaymentsBySale($data->cSale);

		$data->cRegister = \cash\RegisterLib::getActive();
		$data->eStructure['cPaymentMethod'] = \cash\RegisterLib::getPaymentMethods($data->eStructure);

		throw new ViewAction($data);

	})
	->get('/@/import/ventes', function($data) {

		[$from] = \preaccounting\PreaccountingLib::determineFromTo($data->eStructure['eFinancialYear'], GET('from', '?string'), NULL);
		$to = date('Y-m-d', strtotime($from.' + 1 MONTH - 1 DAY'));

		$data->eRegister = new \cash\Register();

		// La source, normalisée une fois et transmise : `type=invoicing` continue d'arriver depuis les
		// liens du produit, et rien en aval ne doit relire l'URL pour la retrouver.
		$data->type = \preaccounting\ImportLib::normalizeSaleType(GET('type'));

		// L'ancienne source de l'autoconsommation : un lien gardé mène au point de clôture, d'où vient la valeur de ces ventes
		if($data->type === 'selfConsumption') {
			throw new RedirectAction(\financialYear\ClosingSelfConsumptionUi::url($data->eStructure, $data->eStructure['eFinancialYear']));
		}

		$data->isAccrual = $data->eStructure['eFinancialYear']->isAccrualEnabled();
		$data->cDocument = new Collection();

		// Liste des écritures
		switch($data->type) {

			case 'invoice':
			case 'sale':
				$data->cDocument = \preaccounting\ResumeLib::getMonthDocuments($data->eStructure, $data->type, $from, $to, \invoicing\Invoicing::OUT);
				$data->cOperation = \preaccounting\ResumeLib::getMonthPayments($data->eStructure, $data->type, $data->cDocument, $from, $to, \invoicing\Invoicing::OUT);
				break;

			case 'cash':
				$data->eRegister = \cash\RegisterLib::getById(GET('register'));
				if($data->eRegister->empty()) {
					throw new NotExistsAction();
				}
				$data->cOperation = \preaccounting\ResumeLib::getCash($data->eStructure, $data->eRegister, $from, FALSE);
				break;

			case 'wallet':
				// Issu des wallet + des paiements
				$data->cOperation = \preaccounting\ResumeLib::getWallets($data->eStructure, $from, $to)
					->mergeCollection(\preaccounting\ResumeLib::getPayments($data->eStructure, $data->type, $from, $to, \invoicing\Invoicing::OUT));
				break;

			// Une adresse sans source, ou d'une source que l'écran ne connaît pas, n'a jamais été produite par le
			// produit et ne se devine pas : la synthèse liste toutes les sources du mois
			default:
				throw new RedirectAction(\structure\StructureUi::urlBase($data->eStructure).'/import/ventes:synthese');

		}

		// Ce que l'import laissera de côté, décidé par le même code que doImport
		\preaccounting\ImportLib::applyIgnoredReasons($data->cDocument);
		\preaccounting\ImportLib::applyIgnoredReasons($data->cOperation, $data->cDocument);
		$data->nImportable = \preaccounting\ImportLib::countImportable($data->cDocument, $data->cOperation);
		$data->sections = \preaccounting\ImportLib::getSectionsBlocked($data->cDocument, $data->cOperation);

		$data->hasVatGate = \financialYear\HasVatLib::prepare($data, $data->eStructure['eFinancialYear'], 'saleImport');

		// Numéros de compte manquants
		$hasEmptyAccounts = (
			\preaccounting\ImportLib::hasEmptyAccount($data->cDocument) or
			\preaccounting\ImportLib::hasEmptyAccount($data->cOperation)
		);

		// Le cahier ne passe pas par le libellé vide : une saisie manuelle sans compte ne produit
		// aucune ligne, donc rien à y lire. C'est la génération qui a nommé ce qui lui manquait.
		if($data->type === 'cash') {

			$data->cItemMissingAccount = \preaccounting\ResumeLib::getMissingCashItems($data->cOperation);

		} else if($hasEmptyAccounts) {

			$data->cItemMissingAccount = match($data->type) {

				'invoice', 'sale', 'wallet' => \preaccounting\ResumeLib::getMissingAccounts($data->eStructure, $data->type, $from, $to, \invoicing\Invoicing::OUT),

			};

		} else {
			$data->cItemMissingAccount = new Collection();
		}

		// Le renvoi vers les comptes par défaut ne vaut que pour ce qui vient de OTF : une facture reçue
		// de l'extérieur, un acompte ou une ligne dont le BT-126 ne se résout pas n'ont aucun article
		// vendu derrière eux, donc aucune catégorie de produit à configurer.
		//
		// Lu sur la liste et non sur le type : celui-ci ne dit plus la nature des rangs depuis que les
		// deux stades de la facture partagent une source. Un rang de facture classique est un article
		// vendu, un rang électronique ne l'est que s'il s'y relie.
		$data->hasInternalItems = $data->cItemMissingAccount->find(
			fn($eRow) => ($eRow instanceof \invoicing\Line) === FALSE or $eRow['eItem']->notEmpty()
		)->notEmpty();

		// Au livre des recettes, l'import écrit la caisse sur le compte du plan (FecCashLib)
		$data->needsCashData = (
			$data->type === 'cash' and
			\financialYear\FinancialYearLib::getFinancialYearForDateOrLast($from)->isCashReceipts() === FALSE and
			($data->eRegister['accountNumber'] === NULL or $data->eRegister['bankAccountNumber'] === NULL)
		);

		if($data->needsCashData) {
			$data->eRegister['cashAccountTransfers'] = \cash\RegisterLib::getCashAccountTransfers($data->eRegister);
		}

		$data->from = $from;
		$data->to = $to;

		// Les comptes de la cagnotte se règlent ici quand ils manquent : leur formulaire se rend par le
		// describer de selling, dont les champs de compte cherchent dans la structure de la ligne, que
		// porte une lecture propre au formulaire.
		$data->eSellingConfiguration = \selling\ConfigurationLib::readByStructure($data->eStructure);

		throw new ViewAction($data);

	})
;

new Page(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	// Avant l'exercice : son absence ou sa clôture diraient à un non-membre que la structure tient l'offre et la comptabilité
	$data->eStructure->validate('canManageAccounting');

	if($data->eStructure->usesAccounting() === FALSE) {
		throw new RedirectAction('/comptabilite/parametrer?structure='.$data->eStructure['id']);
	}

	if($data->eStructure['eFinancialYear']->acceptAccountingWrite() === FALSE) {
		throw new NotExpectedAction('Financial year is closed');
	}

})
	/**
	 * Le compte d'un ou plusieurs rangs, posé là où la cascade d'écriture le range — sur le produit,
	 * sur l'article ou sur la ligne de facture.
	 *
	 * ⚠️ Une route à nous et non le panneau des produits : celui-ci rend un champ `proAccountNumber`
	 * masqué mais présent, donc il poste une valeur vide et l'efface. Une garde protégerait d'un
	 * formulaire mal formé ; une route dédiée n'en produit pas.
	 *
	 * ⚠️ Le client n'envoie que son intention — les lignes du rang et le compte choisi. Ce qui est
	 * écrit se décide sur la liste relue, jamais sur ce que la page affichait.
	 */
	->get('updateAccounts', function($data) {

		[$from] = \preaccounting\PreaccountingLib::determineFromTo($data->eStructure['eFinancialYear'], GET('from', '?string'), NULL);
		$to = date('Y-m-d', strtotime($from.' + 1 MONTH - 1 DAY'));

		// Le type de l'écran des ventes, qui porte les deux stades de la facture : cette route ne
		// s'ouvre que depuis lui.
		$cItemMissing = \preaccounting\ResumeLib::getMissingAccounts(
			$data->eStructure, 'invoice', $from, $to,
			\invoicing\Invoicing::OUT
		);

		$data->cRow = \preaccounting\SaleAccountLib::getRows($cItemMissing, GET('ids', 'array'));

		$fw = new FailWatch();

		if($data->cRow->empty()) {
			Fail::log('preaccounting\Sale::rowGone');
		}

		$fw->validate();

		$data->products = \preaccounting\SaleAccountLib::countProductsToWrite(
			\preaccounting\SaleAccountLib::getTargets($data->cRow)
		);

		$data->invoices = \preaccounting\SaleAccountLib::countInvoices($data->cRow);

		$data->from = $from;

		throw new ViewAction($data);

	})
	->post('doUpdateAccount', function($data) {

		[$from] = \preaccounting\PreaccountingLib::determineFromTo($data->eStructure['eFinancialYear'], POST('from', '?string'), NULL);
		$to = date('Y-m-d', strtotime($from.' + 1 MONTH - 1 DAY'));

		// Le type de l'écran des ventes, qui porte les deux stades de la facture : cette route ne
		// s'ouvre que depuis lui.
		$cItemMissing = \preaccounting\ResumeLib::getMissingAccounts(
			$data->eStructure, 'invoice', $from, $to,
			\invoicing\Invoicing::OUT
		);

		$cRow = \preaccounting\SaleAccountLib::getRows($cItemMissing, POST('lines', 'array'));

		$fw = new FailWatch();

		// ⚠️ Le nom est préfixé du paquet : Fail::log() le déduit sinon du backtrace, et cette route
		// vit sous un `new Page(` nu — le message partirait chercher un `\AlertUi` inexistant et
		// l'échec s'afficherait sans un mot.
		if($cRow->empty()) {
			Fail::log('preaccounting\Sale::rowGone');
		}

		$fw->validate();

		\preaccounting\SaleAccountLib::updateAccounts(
			$data->eStructure,
			\preaccounting\SaleAccountLib::getTargets($cRow),
			POST('privateAccountNumber')
		);

		throw new ReloadAction('preaccounting', 'Sale::accountUpdated');

	})
	/**
	 * Le compte d'un rang, choisi dans sa cellule. Le rang reste affiché pour que le choix se corrige,
	 * et c'est la liste des opérations à importer qui se repeint.
	 */
	->post('doChooseAccount', function($data) {

		[$from] = \preaccounting\PreaccountingLib::determineFromTo($data->eStructure['eFinancialYear'], POST('from', '?string'), NULL);
		$to = date('Y-m-d', strtotime($from.' + 1 MONTH - 1 DAY'));

		// La clé du rang ne sert qu'à retrouver sa cellule, et elle revient du POST : bornée à la forme de
		// ResumeLib::getCoupleKey() avant d'entrer dans un sélecteur.
		$data->row = POST('row', 'string', '');

		if(preg_match('/^(item|line)-[0-9]+$/', $data->row) !== 1) {
			throw new NotExpectedAction('Invalid row');
		}

		if(POST('correction', 'bool')) {

			$data->targets = \preaccounting\SaleAccountLib::getTargetsByKeys(POST('targetProducts', 'array'), POST('targetItems', 'array'), POST('targetLines', 'array'));

			if($data->targets['columns'] === [] and $data->targets['items'] === [] and $data->targets['lines'] === []) {
				throw new NotExpectedAction('No target');
			}

		} else {

			$cItemMissing = \preaccounting\ResumeLib::getMissingAccounts(
				$data->eStructure, 'invoice', $from, $to,
				\invoicing\Invoicing::OUT
			);

			$cRow = \preaccounting\SaleAccountLib::getRows($cItemMissing, POST('lines', 'array'));

			$fw = new FailWatch();

			if($cRow->empty()) {
				Fail::log('preaccounting\Sale::rowGone');
			}

			$fw->validate();

			$data->targets = \preaccounting\SaleAccountLib::getTargets($cRow);

		}

		$data->accountNumber = POST('privateAccountNumber', '?string');

		\preaccounting\SaleAccountLib::updateAccounts($data->eStructure, $data->targets, $data->accountNumber, removable: POST('correction', 'bool'));

		$data->eAccount = ($data->accountNumber === NULL) ? new \account\Account() : \account\AccountLib::askByClass($data->accountNumber, $data->eStructure['eFinancialYear']);

		$data->cDocument = \preaccounting\ResumeLib::getMonthDocuments($data->eStructure, 'invoice', $from, $to, \invoicing\Invoicing::OUT);
		$data->cOperation = \preaccounting\ResumeLib::getMonthPayments($data->eStructure, 'invoice', $data->cDocument, $from, $to, \invoicing\Invoicing::OUT);

		\preaccounting\ImportLib::applyIgnoredReasons($data->cDocument);
		\preaccounting\ImportLib::applyIgnoredReasons($data->cOperation, $data->cDocument);
		$data->nImportable = \preaccounting\ImportLib::countImportable($data->cDocument, $data->cOperation);
		$data->sections = \preaccounting\ImportLib::getSectionsBlocked($data->cDocument, $data->cOperation);

		$data->from = $from;

		throw new ViewAction($data);

	})
	/**
	 * Le compte des articles vendus d'un cahier de caisse, posé par la même cascade que les ventes.
	 *
	 * ⚠️ La liste se relit par la génération des lignes, jamais par une requête à part : c'est elle
	 * qui a nommé les articles qui lui manquaient, et un article réglé entre-temps n'y est plus.
	 *
	 * ⚠️ Les ventes filles d'un marché portent le profil `sale-market`, que la route par nom de
	 * `selling/item` exclut. L'écriture par identifiant les atteint, et n'écrit que ce que le rang
	 * montre.
	 */
	->get('updateCashAccounts', function($data) {

		$data->eRegister = \cash\RegisterLib::getById(GET('register'));

		if($data->eRegister->empty()) {
			throw new NotExistsAction();
		}

		[$data->from] = \preaccounting\PreaccountingLib::determineFromTo($data->eStructure['eFinancialYear'], GET('from', '?string'), NULL);

		$data->cItem = \preaccounting\SaleAccountLib::getCashItems($data->eStructure, $data->eRegister, $data->from, GET('ids', 'array'));

		$fw = new FailWatch();

		if($data->cItem->empty()) {
			Fail::log('preaccounting\Sale::rowGone');
		}

		$fw->validate();

		$data->names = array_values(array_unique($data->cItem->getColumn('name')));

		$data->products = \preaccounting\SaleAccountLib::countProductsToWrite(
			\preaccounting\SaleAccountLib::getTargetsFromItems($data->cItem)
		);

		throw new ViewAction($data);

	})
	->post('doUpdateCashAccount', function($data) {

		$eRegister = \cash\RegisterLib::getById(POST('register'));

		if($eRegister->empty()) {
			throw new NotExistsAction();
		}

		[$from] = \preaccounting\PreaccountingLib::determineFromTo($data->eStructure['eFinancialYear'], POST('from', '?string'), NULL);

		$cItem = \preaccounting\SaleAccountLib::getCashItems($data->eStructure, $eRegister, $from, POST('ids', 'array'));

		$fw = new FailWatch();

		if($cItem->empty()) {
			Fail::log('preaccounting\Sale::rowGone');
		}

		$fw->validate();

		\preaccounting\SaleAccountLib::updateAccounts(
			$data->eStructure,
			\preaccounting\SaleAccountLib::getTargetsFromItems($cItem),
			POST('privateAccountNumber')
		);

		throw new ReloadAction('preaccounting', 'Sale::accountUpdated');

	})
	->get('updateWalletAccount', function($data) {

		$data->eWallet = \payment\WalletLib::getById(GET('id'), \payment\Wallet::getSelection() + [
			'customer' => ['name', 'legalName', 'type'],
		])->validate('canUpdate', 'acceptUpdateAccount');

		if($data->eWallet['structure']->is($data->eStructure) === FALSE) {
			throw new NotExpectedAction('Wallet of another structure');
		}

		if($data->eWallet['accountNumber'] === NULL) {
			$data->eWallet['accountNumber'] = \account\AccountLib::askByClass(match($data->eWallet['source']) {
				\payment\Wallet::IN_MANUAL => \account\AccountSetting::CHARGES_OTHER_CLASS,
				\payment\Wallet::OUT_MANUAL => \account\AccountSetting::PRODUCT_OTHER_CLASS,
			});
		}

		throw new ViewAction($data);

	})
	->post('doUpdateWalletAccount', function($data) {

		$eWallet = \payment\WalletLib::getById(POST('id'))->validate('canUpdate', 'acceptUpdateAccount');

		if($eWallet['structure']->is($data->eStructure) === FALSE) {
			throw new NotExpectedAction('Wallet of another structure');
		}

		$fw = new FailWatch();

		$eWallet->build(['accountNumber'], $_POST);

		$fw->validate();

		\payment\WalletLib::update($eWallet, ['accountNumber']);

		throw new ReloadAction('preaccounting', 'Sale::accountUpdated');

	})
	->post('doImport', function($data) {

		if($data->eStructure['eFinancialYear']->acceptAccountingWrite() === FALSE) {
			throw new NotExpectedAction('Financial year is closed');
		}

		$from = POST('from');
		// Normalisé comme au GET : un bouton qui aurait été rendu sous `type=invoicing` n'importerait
		// sinon que la moitié des lignes que l'écran affichait, sans la moindre erreur.
		$type = \preaccounting\ImportLib::normalizeSaleType(POST('type'));
		$months = \preaccounting\PreaccountingLib::extractMonths($data->eStructure['eFinancialYear']['startDate'], $data->eStructure['eFinancialYear']['endDate']);

		if(
			mb_strlen($from) !== 10 or
			\util\DateLib::isValid($from) === FALSE or
			in_array(mb_substr($from, 0, 7), $months) === FALSE
		) {
			throw new NotExistsAction();
		}

		$fw = new FailWatch();

		\financialYear\HasVatLib::check($data->eStructure, $data->eStructure['eFinancialYear']);

		$fw->validate();

		if($type === 'cash') {
			$eRegister = \cash\RegisterLib::getById(POST('register'));
			if($eRegister->empty()) {
				throw new NotExistsAction();
			}
		} else {
			$eRegister = new \cash\Register();
		}

		$hasIgnored = \preaccounting\ImportLib::do($data->eStructure, $type, $from, $eRegister, \invoicing\Invoicing::OUT);

		$fw->validate();

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_PREACCOUNTING_IMPORT, $from);

		if($hasIgnored) {
			throw new ReloadAction('preaccounting', 'Preaccounting::importedWithIgnored');

		}
		// L'exercice du mois importé, et non celui qu'on consultait : l'import a pu l'ouvrir lui-même
		// au livre des recettes, et l'écran de synthèse retomberait alors sur le précédent, vide de ce
		// qui vient d'être importé.
		$eFinancialYearImported = \financialYear\FinancialYearLib::getByDate($from);

		throw new RedirectAction(\structure\StructureUi::urlFinancialYear($eFinancialYearImported, $data->eStructure).'/import/ventes:synthese?success=preaccounting\\Preaccounting::imported');

	})
	/**
	 * Le bouton de la page d'un mois : toutes ses sources d'un geste, puis la carte du mois avec ce qui
	 * est entré. Ce qui est entré se lit sur l'exercice entier et non sur le mois, car à l'engagement le
	 * mois importe aussi les règlements d'autres mois que ses documents soldent.
	 *
	 * Un échec en cours de route laisse la page en place, sur ce qui reste à importer : les sources qui
	 * précèdent celle qui a échoué sont entrées.
	 */
	->post('doImportMonth', function($data) {

		if($data->eStructure['eFinancialYear']->acceptAccountingWrite() === FALSE) {
			throw new NotExpectedAction('Financial year is closed');
		}

		$summaryBefore = \preaccounting\ResumeLib::getImportSummary($data->eStructure);

		$data->month = POST('month');

		if(array_key_exists($data->month, $summaryBefore['months']) === FALSE) {
			throw new NotExistsAction();
		}

		$fw = new FailWatch();

		\financialYear\HasVatLib::check($data->eStructure, $data->eStructure['eFinancialYear']);

		$fw->validate();

		\preaccounting\ImportLib::doMonth($data->eStructure, $summaryBefore['months'][$data->month]);

		$summary = \preaccounting\ResumeLib::getImportSummary($data->eStructure);

		// Le mois cliqué porte son compte rendu même quand rien n'y est entré
		$imported = $summary['imported'] - $summaryBefore['imported'];

		$fw->validate(onKo: function(FailWatch $fw) use($data, $summary, $imported) {

			$data->sources = \preaccounting\ImportLib::getMonth($data->eStructure, $summary['months'][$data->month]);

			// La source en échec peut ne plus rien avoir d'importable : la page n'aurait alors qu'un bouton
			// vide à montrer, et la carte du mois dit déjà ce qui est entré
			if($data->sources === []) {
				throw new RedirectAction(\structure\StructureUi::urlBase($data->eStructure).'/import/ventes:synthese?imported='.$data->month.'&operations='.$imported.'#'.new \preaccounting\PreaccountingUi()->getMonthAnchor($data->month));
			}

			$data->count = array_sum(array_column($data->sources, 'count'));
			$data->fw = $fw;

			throw new ViewAction($data);

		});

		throw new RedirectAction(\structure\StructureUi::urlBase($data->eStructure).'/import/ventes:synthese?imported='.$data->month.'&operations='.$imported.'#'.new \preaccounting\PreaccountingUi()->getMonthAnchor($data->month));

	})
;

// ⚠️ Le règlement, la vente et le client des trois pages qui suivent vivent dans la base commune :
// `canWrite()` les juge sur leur propre structure, jamais sur celle de l'URL. Chaque mise à l'écart
// borne donc l'élément à la structure ouverte, sans quoi un membre de deux structures écarterait de
// la comptabilité de l'une une pièce de l'autre. Le droit sur celle-ci se juge avant son exercice, comme plus haut.
new \payment\PaymentPage(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canManageAccounting');

	// ⚠️ Écarter un règlement ou une vente n'écrit aucun compte, mais décide de ce que l'import
	// prendra : c'est une écriture sur le périmètre de l'exercice, donc la même garde que les
	// routes qui posent un compte. Sans elle, `getImportSummary()` lit `startDate` sur un exercice
	// absent et rend un 500 au lieu d'un refus.
	if($data->eStructure->usesAccounting() === FALSE or $data->eStructure['eFinancialYear']->acceptAccountingWrite() === FALSE) {
		throw new NotExpectedAction('Financial year is closed or missing');
	}

})
	// Les mises à l'écart sont journalisées dans les pages de la précomptabilité et non dans les Libs
	// de payment et de selling : ignoreAccounting() y sert tout le produit, alors que le geste ne dit
	// quelque chose qu'à la comptabilité, dont il décide du périmètre.
	->write('doIgnoreAccounting', function($data) {

		$data->e->validateProperty('structure', $data->eStructure);

		\payment\PaymentLib::ignoreAccounting($data->e);

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_PREACCOUNTING_IGNORE, [
			'type' => 'payment',
			'label' => NULL,
			'amount' => $data->e['amountIncludingVat'],
			'date' => $data->e['paidAt'],
		]);

		throw new ReloadAction('preaccounting', 'Payment::accountingIgnored');

	}, addValidate: ['acceptAccountingIgnore'])
	->post('doIgnoreAccountingAll', function($data) {

		$summary = \preaccounting\ResumeLib::getImportSummary($data->eStructure);
		[$from, $to] = \preaccounting\ResumeLib::getPendingPeriod(POST('month', '?string'), $summary);

		$cPayment = \preaccounting\ResumeLib::getPendingPayments($data->eStructure, $from, $to);

		foreach($cPayment as $ePayment) {
			\payment\PaymentLib::ignoreAccounting($ePayment);
		}

		$cSale = \preaccounting\ResumeLib::getUnpaidSales($data->eStructure, $from, $to);

		foreach($cSale as $eSale) {
			\selling\SaleLib::ignoreAccounting($eSale);
		}

		// Le lot porte son propre événement plutôt qu'une ligne par pièce : c'est la période qui se
		// relit ensuite, et le geste est unique.
		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_PREACCOUNTING_IGNORE_ALL, [
			'from' => $from,
			'to' => $to,
			'nPayment' => $cPayment->count(),
			'nSale' => $cSale->count(),
		]);

		throw new ReloadAction('preaccounting', 'Payment::accountingIgnoredAll');

	})
;

new \selling\SalePage(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canManageAccounting');

	// ⚠️ Écarter un règlement ou une vente n'écrit aucun compte, mais décide de ce que l'import
	// prendra : c'est une écriture sur le périmètre de l'exercice, donc la même garde que les
	// routes qui posent un compte. Sans elle, `getImportSummary()` lit `startDate` sur un exercice
	// absent et rend un 500 au lieu d'un refus.
	if($data->eStructure->usesAccounting() === FALSE or $data->eStructure['eFinancialYear']->acceptAccountingWrite() === FALSE) {
		throw new NotExpectedAction('Financial year is closed or missing');
	}

})
	->write('doIgnoreSaleAccounting', function($data) {

		$data->e->validateProperty('structure', $data->eStructure);

		\selling\SaleLib::ignoreAccounting($data->e);

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_PREACCOUNTING_IGNORE, [
			'type' => 'sale',
			'label' => $data->e['document'],
			'amount' => $data->e['priceIncludingVat'],
			'date' => $data->e['deliveredAt'],
		]);

		throw new ReloadAction('preaccounting', 'Sale::accountingIgnored');

	}, addValidate: ['acceptAccountingIgnore']);

new \selling\CustomerPage(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canManageAccounting');

	// ⚠️ Écarter un règlement ou une vente n'écrit aucun compte, mais décide de ce que l'import
	// prendra : c'est une écriture sur le périmètre de l'exercice, donc la même garde que les
	// routes qui posent un compte. Sans elle, `getImportSummary()` lit `startDate` sur un exercice
	// absent et rend un 500 au lieu d'un refus.
	if($data->eStructure->usesAccounting() === FALSE or $data->eStructure['eFinancialYear']->acceptAccountingWrite() === FALSE) {
		throw new NotExpectedAction('Financial year is closed or missing');
	}

})
	->write('doIgnoreCustomerAccounting', function($data) {

		$data->e->validateProperty('structure', $data->eStructure);

		\selling\CustomerLib::ignoreAccounting($data->e);

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_PREACCOUNTING_IGNORE, [
			'type' => 'customer',
			'label' => $data->e['name'],
			'amount' => NULL,
			'date' => NULL,
		]);

		throw new ReloadAction('preaccounting', 'Customer::accountingIgnored');

	}, addValidate: ['acceptAccountingIgnore']);
?>
