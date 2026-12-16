<?php
new \invoicing\InvoicingPage(function($data) {

	\structure\StructureLib::load($data);

	$data->eStructure->validate('canObserveAccounting');

})
	->applyElement(function($data, \invoicing\Invoicing $e) {

		// On relance la synchronisation pour avoir des données fraîches
		\invoicing\InvoicingLib::synchronizeOnVisit($data->eStructure, $e);

	})
	->read('/@/facturation-electronique/facture/{id}', function($data) {

		if($data->e['invoice']->notEmpty()) {

			$eInvoice = \selling\InvoiceLib::getById($data->e['invoice']['id']);

			$eInvoice['cSale'] = \selling\SaleLib::getByIds($eInvoice['sales'], sort: ['deliveredAt' => SORT_ASC]);
			\selling\SaleLib::fillItemsForInvoice($eInvoice);
			$eInvoice['cInvoiceDeposit'] = \selling\InvoiceLib::getDepositsByInvoice($eInvoice);
			// Le déjà réglé et le net à payer de la fiche sont ceux du PDF et du Factur-X, sur l'état de paiement du moment
			$eInvoice['paymentAmounts'] = \invoicing\UblBuilderLib::getPaymentAmounts($eInvoice);
			$eInvoice['cInvoiceCorrected'] = $eInvoice->isCreditNote() ?
				\selling\InvoiceLib::getCorrectedByCreditNote($eInvoice) :
				new \Collection();
			$eInvoice['cLink'] = \payment\LinkLib::getByElement($eInvoice);

			\payment\TerminalLib::applyToElements(new \Collection([$eInvoice['id'] => $eInvoice]));

			// La fiche de la facture montre le choix du trop-perçu comme sur sa propre page
			\payment\OverpaidLib::fill($eInvoice);

			// Le règlement dit l'état de la fiche de la facture, Soldée sans panneau pour la finale que ses avoirs soldent
			\selling\InvoiceLib::fillPaymentStatusShown(new \Collection([$eInvoice['id'] => $eInvoice]));

			$data->cHistory = \selling\HistoryLib::getByInvoice($eInvoice);

			$data->e['invoice'] = $eInvoice;

		} else {

			// Une facture portée par une vente dit sa comptabilité dans l'historique de la vente ($data->cHistory)
			$data->e['accountingHistory'] = \invoicing\InvoicingLib::getAccountingHistory($data->e);

		}

		\bank\ReconciliationLib::fillForInvoicing($data->eStructure, $data->e);

		$data->e['cLine']->setColumn('invoicing', $data->e);
		$data->e['statusSteps'] = \invoicing\InvoicingLib::getStatusSteps($data->e);
		\invoicing\InvoicingLib::fillPaymentMeans(new Collection([$data->e]));

		// Une facture émise tient le compte de l'article vendu, pas de la ligne reçue : la colonne n'aurait rien à
		// montrer et le geste rien à écrire. Les lignes d'une même facture partagent sa date, donc son exercice.
		$data->withAccount = (
			$data->e->isBuyer()
			and $data->eStructure->conf(\structure\Feature::class)['hasAccounting']
			and \journal\OperationLib::hasOperations()
			and $data->e['cLine']->find(fn($eLine) => $eLine->acceptUpdateAccountNumber() and $eLine->acceptAccountNumberByFinancialYear())->notEmpty()
		);

		if($data->withAccount) {
			\invoicing\LineLib::fillHistoryChoices($data->eStructure, $data->e);
		}

		throw new ViewAction($data);

	})
	->read('downloadUbl', function($data) {

		$content = \invoicing\InvoicingLib::downloadUbl($data->e);
		$filename = $data->e['number'].'.xml';

		throw new DataAction($content, 'text/xml', $filename);

	})
	->read('downloadPdf', function($data) {

		$content = \invoicing\InvoicingLib::getPdfContent($data->e) ?? throw new NotExistsAction();
		$filename = new \invoicing\PdfUi()->getFilename($data->e);

		throw new PdfAction($content, $filename);

	}, addValidate: ['acceptDownloadPdf'])
	->read('contentPdf', function($data) {

		$content = \invoicing\InvoicingLib::getPdfContent($data->e) ?? throw new NotExistsAction();

		// Le PDF vient de l'émetteur et s'affiche sous l'adresse du site : sans `nosniff`, le navigateur
		// pourrait deviner du HTML dans son contenu et l'exécuter. Le cadriciel n'a pas d'API d'en-têtes.
		header('X-Content-Type-Options: nosniff');

		throw new DataAction($content, 'application/pdf');

	}, addValidate: ['acceptDownloadPdf'])
	->update(page: 'updateComment', validate: ['canWrite'])
	->doUpdateProperties('doUpdateComment', ['comment'], function($data) {

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_INVOICING_COMMENT, $data->e);

		throw new ReloadAction();

	}, validate: ['canWrite'])
;

new \invoicing\InvoicingPage(function($data) {
	\structure\StructureLib::load($data);
	$data->eStructure->validate('canObserveAccounting');
})
	->applyElement(function($data, \invoicing\Invoicing $e) {

		$e->validate('canWrite');
		if($e['invoice']->notEmpty()) {
			$e['invoice'] = \selling\InvoiceLib::getById($e['invoice']['id']);
		}

	})
	->read('updateStatus', function($data) {

		throw new ViewAction($data);

	})
	/**
	 * La recherche du rapprochement manuel de la fiche, qui ne remplace que la grille des opérations. Elle
	 * vit ici, loin de la page de la fiche, qui relance la synchronisation avec la plateforme à chaque visite.
	 */
	->read('candidates', function($data) {

		if($data->eStructure->hasAccounting() === FALSE) {
			throw new NotExpectedAction('Structure #'.$data->eStructure['id'].' has no accounting');
		}

		$search = \proof\ProofLib::getSearch(GET('search'));
		$data->searching = ($search->get('text') !== '');

		$data->cCashflow = \bank\ReconciliationLib::getCashflowsForInvoicing($data->e, $search, (float)$data->eStructure->conf(\account\Configuration::class)['reconciliationDifferenceAmountMax']);

		throw new ViewAction($data);

	}, addValidate: ['canWrite', 'acceptReconciliateCashflow'])
	->update(\payment\PaymentPageLib::updatePayment(), page: '/@/invoicing/invoicing:updatePayment', validate: ['acceptUpdatePayment', 'canUpdatePayment', 'acceptUpdatePaymentUnsettled'])
	->write('/@/invoicing/invoicing:doUpdatePaymentCollection', \payment\PaymentPageLib::doUpdatePaymentCollection(
		function($data, \Collection $cPayment) {

			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_INVOICING_PAYMENT, [
				'invoicing' => $data->e,
				'nPayment' => $cPayment->count(),
				'amount' => array_sum($cPayment->getColumn('amountIncludingVat')),
			]);

		}
	), validate: ['acceptUpdatePayment', 'canUpdatePayment', 'acceptUpdatePaymentUnsettled'])

	->write('doSupport', function($data) {

		$eOutgoingEvent = \invoicing\InvoicingLib::addEvent($data->e, \invoicing\InvoicingSetting::STATUS_SUPPORTED);

		if($eOutgoingEvent->empty()) {
			throw new FailAction('invoicing\Event::notSent');
		}

		throw match($eOutgoingEvent['status']) {
			\invoicing\OutgoingEvent::SENT => new ReloadAction('invoicing', 'Invoicing::status.supported'),
			\invoicing\OutgoingEvent::WAITING, \invoicing\OutgoingEvent::FAILED => new ReloadAction('invoicing', 'Invoicing::status.queued'),
		};

	}, addValidate: ['acceptSupport'])
	->write('doApprove', function($data) {

		$eOutgoingEvent = \invoicing\InvoicingLib::addEvent($data->e, \invoicing\InvoicingSetting::STATUS_APPROVED);

		if($eOutgoingEvent->empty()) {
			throw new FailAction('invoicing\Event::notSent');
		}

		throw match($eOutgoingEvent['status']) {
			\invoicing\OutgoingEvent::SENT => new ReloadAction('invoicing', 'Invoicing::status.approved'),
			\invoicing\OutgoingEvent::WAITING, \invoicing\OutgoingEvent::FAILED => new ReloadAction('invoicing', 'Invoicing::status.queued'),
		};

	}, addValidate: ['acceptApprove'])
	->write('doPaymentSend', function($data) {

		$eOutgoingEvent = \invoicing\InvoicingLib::addEvent($data->e, \invoicing\InvoicingSetting::STATUS_PAYMENT_SENT, accept: 'acceptSendPayment');

		if($eOutgoingEvent->empty()) {
			throw new FailAction('invoicing\Event::notSent');
		}

		throw match($eOutgoingEvent['status']) {
			\invoicing\OutgoingEvent::SENT => new ReloadAction('invoicing', 'Invoicing::status.paymentSent'),
			\invoicing\OutgoingEvent::WAITING, \invoicing\OutgoingEvent::FAILED => new ReloadAction('invoicing', 'Invoicing::status.queued'),
		};

	}, addValidate: ['acceptSendPayment'])
	->read('changeStatus', function($data) {

		$data->status = GET('status');

		if(
			in_array($data->status, [
				\invoicing\InvoicingSetting::STATUS_REFUSED,
				\invoicing\InvoicingSetting::STATUS_APPROVED_PARTIALLY,
				\invoicing\InvoicingSetting::STATUS_SUSPENDED,
				\invoicing\InvoicingSetting::STATUS_DISPUTE,
				\invoicing\InvoicingSetting::STATUS_COMPLETED,
			]) === FALSE) {
			throw new NotExistsAction();
		}

		$accept = \invoicing\InvoicingLib::getAcceptByStatus($data->status);

		$data->e->validate($accept);

		throw new ViewAction($data);

	})
	->write('doAddEvent', function($data) {

		$status = POST('statusCode');
		$reason =  POST('reason');

		if(
			in_array($status, [
				\invoicing\InvoicingSetting::STATUS_REFUSED,
				\invoicing\InvoicingSetting::STATUS_APPROVED_PARTIALLY,
				\invoicing\InvoicingSetting::STATUS_SUSPENDED,
				\invoicing\InvoicingSetting::STATUS_DISPUTE,
				\invoicing\InvoicingSetting::STATUS_COMPLETED,
			]) === FALSE) {
			throw new NotExistsAction();
		}

		$options = ['reason' => $reason];

		if($status === \invoicing\InvoicingSetting::STATUS_APPROVED_PARTIALLY) {
			$approvedLineIds = POST('lines', 'array', []);
			$options['reported_data'] = \invoicing\EventLib::buildPartialApprovalReportedData($data->e['cLine'], $approvedLineIds);
		}

		if(in_array($status, \invoicing\InvoicingSetting::WITH_NOTE_STATUSES)) {
			$note = trim(POST('note', 'string', ''));
			if($note !== '') {
				$options['notes'] = \invoicing\EventLib::buildNote($note);
			}
		}

		$attachment = ($status === \invoicing\InvoicingSetting::STATUS_COMPLETED and empty($_FILES['attachment']['tmp_name']) === FALSE) ? $_FILES['attachment'] : NULL;

		$fw = new FailWatch();

		$eOutgoingEvent = \invoicing\InvoicingLib::addEvent($data->e, $status, $options, $attachment);

		$fw->validate();

		if($eOutgoingEvent->empty()) {
			throw new FailAction('invoicing\Event::notSent');
		}

		throw match($eOutgoingEvent['status']) {
			\invoicing\OutgoingEvent::SENT => new ReloadAction('invoicing', 'Invoicing::status.added', [$status]),
			\invoicing\OutgoingEvent::WAITING, \invoicing\OutgoingEvent::FAILED => new ReloadAction('invoicing', 'Invoicing::status.queued'),
		};

	}, validate: ['canWrite'])
;

new Page(function($data) {
	\structure\StructureLib::load($data);
	$data->eStructure->validate('canManageAccounting');
})
	->post('doSynchronize', function($data) {

		$synchronization = \invoicing\PlatformLib::getSynchronization();

		if($synchronization !== NULL and $synchronization['status'] === \invoicing\PlatformLib::IN_PROGRESS) {
			throw new ReloadAction();
		}

		// Un jeton échu que la plateforme refuse de renouveler ne synchronise rien : le dire plutôt
		// que d'annoncer une mise à jour.
		if(\invoicing\PlatformLib::isConnected() === FALSE) {
			throw new FailAction('invoicing\Event::expired');
		}

		\invoicing\PlatformLib::synchronize($data->eStructure, TRUE);

		throw new ReloadAction('invoicing', 'Invoicing::synchronized');

	})
;
