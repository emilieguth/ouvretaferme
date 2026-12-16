<?php
new \selling\InvoicePage()
	->getCreateElement(function($data) {

		// Le champ du client peut partir vide, et le formulaire de création d'un client s'ouvre alors
		$customer = INPUT('customer', '?int');

		if($customer !== NULL) {
			\structure\StructureLib::connectByIds(\selling\Customer::model(), [$customer]);
		}

		$eCustomer = \selling\CustomerLib::getById($customer);

		if($eCustomer->empty()) {

			$data->eStructure = \structure\StructureLib::getById(INPUT('structure'))->validate('canManage');

			throw new ViewAction($data, ':createCustomer');

		}

		$eCustomer->validate('canManage', 'acceptInvoice');
		$eCustomer->validateInvoiceErrors();

		$eStructure = $eCustomer['structure'];
		$eStructure->validateLegalInfo();

		\selling\CustomerLib::fillThirdParty($eCustomer, $eStructure);

		return \selling\InvoiceLib::getNew($eStructure, \selling\Invoice::FINAL)
			->merge([
				'customer' => $eCustomer,
				'generation' => \selling\Invoice::NOW,
			]);

	})
	->create(function($data) {

		$cSale = \selling\SaleLib::getAcceptedForInvoice($data->e['customer'], GET('sale', 'array'))->validate();
		$data->eSale = $cSale->first();

		// La facture qu'un avoir corrige se nomme sur son écran de création ; sans elle, il ne pourra pas partir sur la
		// plateforme agréée (BR-FR-CO-05)
		$data->eSale['cInvoiceCorrected'] = $data->eSale->isCreditNote() ?
			\selling\InvoiceLib::getCorrectedBySales([$data->eSale['id']]) :
			new \Collection();

		$data->eSale['isCreditNoteWithoutOrigin'] = (
			$data->eSale->isCreditNote() and
			$data->e['customer']->isElectronicInvoicing($data->e['structure']) and
			$data->eSale['cInvoiceCorrected']->empty()
		);

		// Les conditions de la configuration demandent un paiement : un avoir n'a que celles qu'on lui écrit (décidé le
		// 2026-12-10)
		if($data->eSale->isCreditNote()) {
			$data->e['paymentCondition'] = NULL;
		}

		$data->cInvoiceDeposit = \selling\InvoiceLib::getDepositsBySale($data->eSale);

		throw new ViewAction($data);

	})
	->create(function($data) {

		$eInvoiceCanceled = \selling\InvoiceLib::getById(GET('invoice', 'int'));

		if(
			$eInvoiceCanceled->notEmpty() and
			$eInvoiceCanceled->assertRecreateRefused() and
			$eInvoiceCanceled['customer']->is($data->e['customer'])
		) {

			$sales = $eInvoiceCanceled['sales'];
			\selling\InvoiceLib::prepareFromCanceled($data->e, $eInvoiceCanceled);

		} else {
			$sales = GET('sale', 'array');
		}

		$data->cSaleSelected = \selling\SaleLib::getAcceptedForInvoice($data->e['customer'], $sales);

		$data->since = GET('since', 'int', 90);

		$data->cSaleMore = \selling\SaleLib::getForInvoiceByCustomer(
			$data->e['customer'],
			$data->cSaleSelected,
			$data->since
		);

		throw new ViewAction($data);

	}, page: 'createCollection')
	->doCreate(function($data) {

		if(count($data->e['sales']) === 1) {
			throw new RedirectAction('facture/'.$data->e['id'].'?success=selling\\Invoice::created');
		} else if(POST('origin') === 'sales') {
			throw new ViewAction($data);
		} else {
			throw new RedirectAction(\structure\StructureUi::urlSellingSalesInvoice($data->e['structure']).'?success=selling\\Invoice::created');
		}

	});

new \selling\InvoicePage()
	->getCreateElement(function($data) {

		\structure\StructureLib::connectByIds(\payment\Payment::model(), [INPUT('payment')]);

		$ePayment = \payment\PaymentLib::getById(INPUT('payment'))->validate('canRead', 'acceptDeposit');

		$data->eSale = \selling\SaleLib::getById($ePayment['sale'])->validate('acceptGenerateDepositInvoice');

		$eStructure = $data->eSale['structure'];
		$eStructure->validateLegalInfo();

		$eCustomer = $data->eSale['customer'];
		$eCustomer->validateInvoiceErrors();

		\selling\CustomerLib::fillThirdParty($eCustomer, $eStructure);

		return \selling\InvoiceLib::getNew($eStructure, \selling\Invoice::DEPOSIT)
			->merge([
				'customer' => $eCustomer,
				'generation' => \selling\Invoice::NOW,
				'depositSale' => $data->eSale,
				'depositPayment' => $ePayment
			]);

	})
	->create(function($data) {

		throw new ViewAction($data);

	}, page: 'createDeposit')
	->doCreate(function($data) {

		if(POST('origin') === 'sales') {
			throw new ViewAction($data);
		} else {
			throw new RedirectAction(\structure\StructureUi::urlSellingSalesInvoice($data->e['structure']).'?success=selling\\Invoice::created');
		}

	}, page: 'doCreateDeposit');

new \selling\InvoicePage(fn($data) => \structure\StructureLib::connectByIds(\selling\Invoice::model(), [INPUT('id')]))
	->read('regenerate', function($data) {

		throw new ViewAction($data);

	}, validate: ['canWrite', 'acceptRegenerate'])
	->doUpdate(function($data) {

		\selling\SaleLib::fillForInvoice($data->e);

		$got = $data->e['cSale']->count();
		$expected = count($data->e['sales']);

		if($got !== $expected) {
			throw new IntegrityException('Sale inconsistency', [
				'expected' => $expected,
				'got' => $got
			]);
		}

		\selling\InvoiceLib::regenerate($data->e);

		throw new ViewAction($data);

	}, propertiesUpdate: ['dueDate', 'paymentCondition', 'header', 'footer'], page: 'doRegenerate', validate: ['canWrite', 'acceptRegenerate'])
	->read('/facture/{id}', function($data) {

		$data->eStructure = \structure\StructureLib::getById($data->e['structure']);

		$data->e['cSale'] = \selling\SaleLib::getByIds($data->e['sales'], sort: ['deliveredAt' => SORT_ASC]);

		\external\DocumentLib::fillSales($data->eStructure, $data->e['cSale']);
		\selling\SaleLib::fillItemsForInvoice($data->e);

		$data->e['cInvoiceDeposit'] = \selling\InvoiceLib::getDepositsByInvoice($data->e);
		// Le déjà réglé et le net à payer de la fiche sont ceux du PDF et du Factur-X, sur l'état de paiement du moment
		$data->e['paymentAmounts'] = \invoicing\UblBuilderLib::getPaymentAmounts($data->e);
		$data->e['cInvoiceCorrected'] = $data->e->isCreditNote() ?
			\selling\InvoiceLib::getCorrectedByCreditNote($data->e) :
			new \Collection();
		$data->e['cLink'] = \payment\LinkLib::getByElement($data->e);

		\payment\TerminalLib::applyToElements(new \Collection([$data->e['id'] => $data->e]));

		\payment\OverpaidLib::fill($data->e);

		// Le règlement dit l'état sous lequel la liste des factures la retient (`PaymentTransactionUi::getPaymentBoxShown()`)
		\selling\InvoiceLib::fillPaymentStatusShown(new \Collection([$data->e['id'] => $data->e]));

		$data->cHistory = \selling\HistoryLib::getByInvoice($data->e);

		if($data->e['invoicing']->notEmpty()) {

			$data->e['invoicing'] = \invoicing\InvoicingLib::getById($data->e['invoicing']);

			// Ces deux rattrapages sont opportunistes, en attendant les webhooks de la plateforme : la
			// facture se consulte sans eux, dans l'état que la base connaît déjà.
			try {

				if(\invoicing\PlatformLib::exists() === FALSE) {
					// Sans plateforme, rien à rattraper

				// Pas synchronisée
				} else if($data->e['invoicing']['status'] === \invoicing\Invoicing::WAITING) {

					\invoicing\PlatformLib::synchronizeInvoicing($data->e['invoicing?']($data->e));
					$data->e['invoicing'] = \invoicing\InvoicingLib::getById($data->e['invoicing']);

				// Evenements pas synchronisés => tout resync
				} else if($data->e['invoicing']['cEvent']->count() < 2) {

					if(\invoicing\PlatformLib::isConnected()) {
						\invoicing\PlatformLib::synchronize($data->eStructure);
						$data->e['invoicing'] = \invoicing\InvoicingLib::getById($data->e['invoicing']);
					}

				}

			} catch(\invoicing\PlatformUnreachableException) {
				// Rien à reprendre : le prochain affichage, ou le cron, rejouera la synchronisation.
			}

			$data->e['invoicing']['statusSteps'] = \invoicing\InvoicingLib::getStatusSteps($data->e['invoicing']);

			// Comme sur la page de la facture électronique, que la même vue rend (`\selling\InvoiceUi::view()`). La liste des
			// opérations lit l'exercice de la structure (`\bank\CashflowUi::getChoice()`), que les pages de la comptabilité
			// chargent d'elles-mêmes (`\company\CompanyLib::load()`)
			$eStructureConnected = \structure\Structure::getConnected();
			$eStructureConnected['eFinancialYear'] = \financialYear\FinancialYearLib::loadFinancialYear($eStructureConnected, FALSE);

			\bank\ReconciliationLib::fillForInvoicing($eStructureConnected, $data->e['invoicing']);

		} else if($data->eStructure->conf(\structure\Feature::class)['hasPdp']) {

			$data->e['hasPdpDefaultAddress'] = (\invoicing\PlatformLib::getDefaultAddress() !== NULL);

		}

		if($data->e['customer']['thirdParty']->notEmpty()) {
			$data->e['customer']['thirdParty'] = \thirdParty\ThirdPartyLib::getById($data->e['customer']['thirdParty']);
		}


		throw new ViewAction($data);

	})
	->read('/facture/{id}/telecharger', function($data) {

		switch($data->e['status']) {

			case \selling\Invoice::DRAFT :
				$content = \selling\InvoiceLib::build($data->e);
				break;

			default :

				if($data->e['content']->empty()) {
					throw new NotExistsAction();
				}

				$content = \selling\PdfLib::getContentByInvoice($data->e);

				break;

		}

		$filename = new \selling\PdfUi()->getFilename(\selling\Pdf::INVOICE, $data->e['structure'], $data->e);

		throw new PdfAction($content, $filename);

	})
	->update(page: 'updateComment', validate: ['canWrite'])
	->doUpdateProperties('doUpdateComment', ['comment'], fn() => throw new ReloadAction(), validate: ['canWrite'])
	->update(\payment\PaymentPageLib::updatePayment(), page: 'updatePayment', validate: ['canWrite', 'acceptUpdatePayment', 'acceptUpdatePaymentUnsettled'])
	->write('doUpdatePaymentCollection', \payment\PaymentPageLib::doUpdatePaymentCollection(), validate: ['canWrite', 'acceptUpdatePayment', 'acceptUpdatePaymentUnsettled'])
	->write('doUpdateNeverPaid', \payment\PaymentPageLib::doUpdateNeverPaid(), validate: ['canWrite', 'acceptNeverPaid', 'acceptUpdatePaymentUnsettled'])
	->update(\payment\PaymentPageLib::updateOverpaid(), page: 'updateOverpaid', validate: ['canWrite', 'acceptWrite', 'acceptOverpaid'])
	->write('doUpdateOverpaid', \payment\PaymentPageLib::doUpdateOverpaid(), validate: ['canWrite', 'acceptWrite', 'acceptOverpaid'])
	->write('doDeletePaymentCollection', \payment\PaymentPageLib::doDeletePaymentCollection(), validate: ['canWrite', 'acceptReplacePayment', 'acceptUpdatePaymentUnsettled'])
	->quick(['comment'])
	->doDelete(function($data) {

		throw new RedirectAction(
				\structure\StructureUi::urlSellingInvoices($data->e['structure']).'?success=selling\\Invoice::deleted'
		);

	});

/** Facturation électronique **/
new \selling\InvoicePage(fn($data) => \structure\StructureLib::connectByIds(\selling\Invoice::model(), [INPUT('id')]))
	->read('configureElectronicAddresses', function($data) {

		if($data->e['structure']->conf()->isVatNumberMissing()) {
			throw new RedirectAction('/structure/configuration:updateVatNumber?id='.$data->e['structure']['id']);
		}

		if($data->e['customer']->hasDataForElectronicAddress() === FALSE) {
			throw new RedirectAction('/selling/customer:updateForElectronicAddress?id='.$data->e['customer']['id']);
		}

		if($data->e['customer']['thirdParty']->notEmpty()) {
			$data->e['customer']['thirdParty'] = \thirdParty\ThirdPartyLib::getById($data->e['customer']['thirdParty']);
		}

		// Le panneau ne sert à l'envoi que d'une facture qui peut partir : sinon il prépare ce qui manque
		$data->for = (GET('for') === 'send' and $data->e->acceptSendInvoicing()) ? 'send' : 'download';

		$data->e['electronicAddressesToConfigure'] = $data->e->getElectronicAddressesToConfigure();

		// La fiche du panneau lit ses acomptes et son net à payer ; son règlement, en lecture, ne lit ni liens de paiement ni TPE
		$data->e['cInvoiceDeposit'] = \selling\InvoiceLib::getDepositsByInvoice($data->e);
		$data->e['paymentAmounts'] = \invoicing\UblBuilderLib::getPaymentAmounts($data->e);

		// Une finale que ses avoirs couvrent n'y dit ni net à payer ni « À régler », comme sur sa page
		\selling\InvoiceLib::fillPaymentStatusShown(new \Collection([$data->e['id'] => $data->e]));

		throw new ViewAction($data);

	}, addValidate: ['canWrite', 'acceptDownload', 'acceptInvoicing'])
	->write('doConfigureElectronicAddresses', function($data) {

		$fw = new FailWatch();

		$properties = \selling\InvoicingLib::prepareElectronicAddresses($data->e, $_POST);

		$fw->validate();

		$success = count($properties) === 1 ? 'Invoice::addressConfiguredOne' : 'Invoice::addressConfigured';

		throw new RedirectAction('/facture/'.$data->e['id'].'?success=selling\\'.$success);

	}, addValidate: ['acceptDownload', 'acceptInvoicing'])
	->read('downloadInvoicing', function($data) {

		if($data->e['invoicing']->notEmpty()) {

			$data->e['invoicing'] = \invoicing\InvoicingLib::getById($data->e['invoicing']['id']);

			if($data->e['invoicing']['rawUbl'] !== NULL) {

				$content = $data->e['invoicing']['rawUbl'];

			} else {

				$content = \selling\InvoicingLib::generate($data->e, \selling\InvoicingLib::getIssued($data->e));

			}

		} else {

			$content = \selling\InvoicingLib::generate($data->e, \selling\InvoicingLib::getIssued($data->e));

		}

		$filename = $data->e['number'].'.xml';

		throw new DataAction($content, 'text/xml', $filename);

	}, addValidate: ['acceptDownloadInvoicing'])
	->write('doSendInvoicing', function($data) {

		// La PA muette n'est pas une erreur de la facture : rien n'a été envoyé, il n'y a qu'à
		// réessayer. Sans ce filet l'utilisateur récolte une 500. Le filet couvre
		// tout le dialogue avec la PA et non le seul envoi : le renouvellement du jeton que déclenche
		// getValidPartner() est un appel réseau comme un autre.
		if($data->e['structure']->conf()->isVatNumberMissing()) {
			throw new FailAction('selling\Invoice::vatNumberMissing');
		}

		try {

			// Le panneau d'envoi poste les deux adresses, que l'utilisateur a pu corriger : elles s'enregistrent
			// avant l'envoi, qui les lit.
			\selling\InvoicingLib::prepareElectronicAddresses($data->e, $_POST);

			\invoicing\PlatformLib::checkAddresses();

			if(\invoicing\PlatformLib::isPublicBeforeOpening($data->e->getCustomerElectronicAddress())) {
				throw new FailAction('selling\Invoice::chorusProNotActive');
			}

			// On resynchronise les factures AVANT (au cas où une ait été envoyée depuis la plateforme), en attendant les webhook
			\invoicing\PlatformLib::synchronize($data->e['structure'], TRUE);

			$fw = new FailWatch();

			$eInvoicing = \invoicing\PlatformLib::send($data->e);

			$fw->validate();

			if($eInvoicing->empty()) {
				throw new FailAction('selling\Invoice::notSentToPdp');
			}

			// On resynchronise tout tant que les webhooks n'existent pas sur la plateforme
			\invoicing\PlatformLib::synchronizeWithoutFail($data->e['structure']);

		} catch(\invoicing\PlatformUnreachableException $e) {
			throw new FailAction($e->getFqn());
		}

		throw new ReloadAction('selling', 'Invoice::ublSentToPdp');

	}, addValidate: ['acceptSendInvoicing'])
	->write('doCancelRefused', function($data) {

		$fw = new FailWatch();

		\selling\InvoiceLib::updateStatus($data->e, \selling\Invoice::CANCELED);

		$fw->validate();

		throw new ReloadAction('selling', 'Invoice::canceledRefused');

	}, addValidate: ['acceptCancelRefused'])
;

new Page(function($data) {

	$data->eStructure = \structure\StructureLib::getById(INPUT('structure'))->validate('canManage');
	$data->eStructure->validateLegalInfo();

	\structure\StructureLib::connectDatabase($data->eStructure);

	})
	->get('createMonthly', function($data) {

		$data->month = GET('month', '?string');
		$data->type = GET('type', '?string');

		$data->eContract = get_exists('contract')
			? \amap\ContractLib::getById(GET('contract'), \amap\Contract::getSelection())->validate('canWrite', 'acceptInvoice')
			: new \amap\Contract();

		if($data->eContract->notEmpty()) {

			if($data->eContract['producer']['producer']['id'] !== $data->eStructure['id']) {
				throw new NotExpectedAction('Contract of another structure');
			}

			$invoiced = \amap\SubscriptionLib::getInvoicedByContract($data->eContract);

			$data->period = \amap\ContractLib::getInvoicePeriods($data->eContract, $invoiced)[GET('period')] ?? throw new NotExpectedAction('Unknown period');

			$data->cSale = \selling\SaleLib::getForInvoiceBySales(
				$data->eStructure,
				\amap\SaleLib::getIdsForInvoice($data->eStructure, $invoiced[$data->period['invoicing']], $data->period['start'], $data->period['end'])
			);

		} else if($data->month !== NULL) {
			$data->cSale = \selling\SaleLib::getForMonthlyInvoice($data->eStructure, $data->month, $data->type);
		}

		$data->cCustomerGroup = \selling\CustomerGroupLib::getByStructure($data->eStructure);

		$data->e = \selling\InvoiceLib::getNew($data->eStructure, \selling\Invoice::FINAL);
		$data->e['hasCustomerElectronicInvoicing'] = FALSE;
		$data->e['hasCustomerElectronicInvoicingWithoutAddress'] = FALSE;

		if($data->eContract->notEmpty() or $data->month !== NULL) {

			$data->e['hasCustomerElectronicInvoicing'] = $data->cSale->contains(fn($eSale) => $eSale['customer']->isElectronicInvoicing($data->eStructure));

			if($data->e['hasCustomerElectronicInvoicing']) {

				$data->e['hasCustomerElectronicInvoicingWithoutAddress'] = $data->cSale->contains(fn($eSale) => (
					$eSale['customer']->isElectronicInvoicing($data->eStructure) and
					$eSale['customer']['electronicAddress'] === NULL
				));

				$data->e['structureElectronicAddress'] = $data->e->getStructureElectronicAddress() ?: NULL;

			}

		}

		throw new ViewAction($data);

	})
	->post('doCreateMonthly', function($data) {

		$eInvoice = new \selling\Invoice([
			'structure' => $data->eStructure
		]);

		$fw = new FailWatch();

		$eInvoice->build(['date', 'dueDate', 'paymentCondition', 'header', 'footer', 'status'], $_POST);

		$fw->validate();

		$cInvoice = \selling\InvoiceLib::buildCollectionForInvoice($data->eStructure, $eInvoice, POST('sales', 'array', []));

		$fw->validate();

		\selling\InvoiceLib::createCollection($cInvoice);

		throw new RedirectAction(\structure\StructureUi::urlSellingSalesInvoice($data->eStructure).'?success=selling\\Invoice::createdCollection');

	});

/**
 * Un geste de la barre par relance : la route dit la file, aucune valeur postée ne la choisit. L'état ne
 * se valide pas ici, une facture relancée entre-temps depuis un autre onglet ne devant pas faire échouer
 * toute la sélection : `reminderCollection()` écarte celles qui n'attendent pas cette relance.
 */
// Une relance pour toutes les factures qui l'attendent, depuis sa tuile : le serveur les retrouve, la page n'en poste
// aucune, et `reminderCollection()` ne garde que celles qui l'attendent encore.
$doReminderAll = function($data, string $reminder): void {

	$fw = new FailWatch();

	$cInvoice = \selling\InvoiceLib::reminderCollection($data->eStructure, \selling\InvoiceLib::getForReminder($data->eStructure, $reminder), $reminder);

	$fw->validate();

	throw new ReloadAction('selling', $cInvoice->count() > 1 ? 'Invoice::remindedCollection' : 'Invoice::reminded');

};

$doReminderCollection = function($data, string $reminder): void {

	$data->c->validate('canWrite');

	$data->eStructure = \structure\StructureLib::getById($data->c->first()['structure']);

	$fw = new FailWatch();

	$cInvoice = \selling\InvoiceLib::reminderCollection($data->eStructure, $data->c, $reminder);

	$fw->validate();

	throw new ReloadAction('selling', $cInvoice->count() > 1 ? 'Invoice::remindedCollection' : 'Invoice::reminded');

};

new Page(function($data) {

		$data->eStructure = \structure\StructureLib::getById(INPUT('structure'))->validate('canManage');

		\structure\StructureLib::connectDatabase($data->eStructure);

	})
	->post('doReminderFirstAll', fn($data) => $doReminderAll($data, \selling\Invoice::REMINDER_FIRST))
	->post('doReminderSecondAll', fn($data) => $doReminderAll($data, \selling\Invoice::REMINDER_SECOND));

new Page(function($data) {

		$ids = REQUEST('ids', 'array');

		// Une sélection vide se refuse par validateBatch(), qui dit de cocher une facture
		if($ids !== []) {
			\structure\StructureLib::connectByIds(\selling\Invoice::model(), $ids);
		}

		$data->c = \selling\InvoiceLib::getByIds($ids);

		\selling\Invoice::validateBatch($data->c);

		$data->eStructure = $data->c->first()['structure'];

	})
	->post('doUpdateConfirmedCollection', function($data) {

		$data->c->validate('canWrite', 'acceptStatusConfirmed');

		\selling\InvoiceLib::updateStatusCollection($data->c, \selling\Sale::CONFIRMED);

		throw new ReloadAction();

	})
	->post('doUpdatePaymentNotPaidCollection', \payment\PaymentPageLib::doUpdatePaymentNotPaidCollection())
	->get('updatePaymentStatusCollection', \payment\PaymentPageLib::getPaymentStatusCollection())
	->post('doUpdatePaymentStatusCollection', \payment\PaymentPageLib::doUpdatePaymentStatusCollection())
	->post('doUpdateCanceledCollection', function($data) {

		$data->c->validate('canWrite', 'acceptStatusCanceled');

		$fw = new FailWatch();

		\selling\InvoiceLib::updateStatusCollection($data->c, \selling\Sale::CANCELED);

		$fw->validate();

		throw new ReloadAction();

	})
	->post('doReminderFirstCollection', fn($data) => $doReminderCollection($data, \selling\Invoice::REMINDER_FIRST))
	->post('doReminderSecondCollection', fn($data) => $doReminderCollection($data, \selling\Invoice::REMINDER_SECOND))
	->post('doSendEmailCollection', function($data) {

		$data->c->validate('canWrite', 'acceptSendEmail');

		$data->eStructure = \structure\StructureLib::getById($data->c->first()['structure']);

		$fw = new FailWatch();

		foreach($data->c as $e) {
			\selling\PdfLib::sendEmailByInvoice($data->eStructure, $e);
		}

		$fw->validate();

		throw new ReloadAction('selling', $data->c->count() > 1 ? 'Invoice::emailedCollection' : 'Invoice::emailed');

	})
	->post('doDeleteCollection', function($data) {

		$data->c->validate('canDelete');

		\selling\InvoiceLib::deleteCollection($data->c);

		throw new ReloadAction('selling', 'Invoice::deletedCollection');

	})
	->post('doSendInvoicingCollection', function($data) {

		$data->c->validate('canWrite', 'acceptSendInvoicing');

		if($data->eStructure->conf()->isVatNumberMissing()) {
			throw new FailAction('selling\Invoice::vatNumberMissing');
		}

		$fw = new FailWatch();

		// Même filet que doSendInvoicing : les factures déjà envoyées le restent, celles qui suivent
		// repartiront au prochain essai.
		try {
			\selling\InvoiceLib::sendInvoicingCollection($data->c);
		} catch(\invoicing\PlatformUnreachableException $e) {
			throw new FailAction($e->getFqn());
		}

		$fw->validate();

		throw new ReloadAction('selling', 'Invoice::sentInvoicingCollection');
	})
;

/**
 * Les PDF des factures cochées, en un .zip. La borne se pose sur les ids postés, avant de les lire, et un id qui ne
 * trouve pas sa facture refuse le lot plutôt que de rendre un fichier où elle manque.
 */
new Page(function($data) {

		$ids = array_unique(REQUEST('ids', 'array'));

		if(count($ids) > \selling\SellingSetting::INVOICE_DOWNLOAD) {
			throw new FailAction('selling\Invoice::invoices.download');
		}

		// Une sélection vide se refuse par validateBatch(), qui dit de cocher une facture
		if($ids !== []) {
			\structure\StructureLib::connectByIds(\selling\Invoice::model(), $ids);
		}

		$data->c = \selling\InvoiceLib::getByIds($ids);

		if($data->c->count() !== count($ids)) {
			throw new NotExpectedAction('Unknown invoice');
		}

		\selling\Invoice::validateBatch($data->c);

		$data->c->validate('canRead', 'acceptDownload');

	})
	->post('downloadCollection', function($data) {

		$fw = new FailWatch();

		// Chaque PDF garde dans le .zip le nom que lui donne son bouton de la liste
		$names = [];

		foreach($data->c as $eInvoice) {
			$names[$eInvoice['id']] = new \selling\PdfUi()->getFilename(\selling\Pdf::INVOICE, $eInvoice['structure'], $eInvoice);
		}

		$file = \selling\InvoiceLib::buildZip($data->c, $names);

		$fw->validate();

		// HttpRoute ouvre un tampon de sortie sans borne : readfile() y accumulerait tout le fichier
		while(ob_get_level() > 0) {
			ob_end_clean();
		}

		header('Content-Type: application/zip');
		header('Content-Length: '.filesize($file));
		header('Content-Disposition: '.Action::getContentDisposition(new \selling\InvoiceUi()->getZipFilename()));

		readfile($file);

		throw new VoidAction();

	});

/**
 * Ce que la recherche de la liste des factures propose, à chaque frappe. Dans sa page à elle : la liste ne demande
 * que de vendre (`canSelling`), quand les autres routes de ce fichier gèrent la structure.
 */
new Page(function($data) {

	$data->eStructure = \structure\StructureLib::getById(INPUT('structure'))->validate('canSelling');

	\structure\StructureLib::connectDatabase($data->eStructure);

	})
	->post('query', function($data) {

		$data->filters = \selling\InvoiceUi::readOmniboxQuery($_POST);
		$data->query = trim(POST('query', '?string') ?? '');

		$data->cCustomer = ($data->query === '') ?
			new Collection() :
			\selling\CustomerLib::getFromQuery($data->query, $data->eStructure, destination: \selling\Customer::INDIVIDUAL);

		// Les dix premiers, comme l'ordre de getFromQuery() les range : slice() refuse une collection plus courte.
		if($data->cCustomer->count() > 10) {
			$data->cCustomer = $data->cCustomer->slice(0, 10);
		}

		throw new ViewAction($data);

	});
?>
