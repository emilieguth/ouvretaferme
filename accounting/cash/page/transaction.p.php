<?php
new \cash\RegisterPage(function($data) {
	\structure\StructureLib::load($data, accounting: TRUE);
	$data->eStructure->validate('canObserveAccounting');
})
	->write('doRefresh', function($data) {

		\cash\TransactionLib::importFrom($data->e, $data->e->getPartner());

		if(\Route::getRequestedOrigin() === 'panel') {
			throw new ReloadLayerAction('cash', 'Transaction::refreshed');
		}

		throw new ReloadAction('cash', 'Transaction::refreshed');

	}, validate: ['canUpdate', 'acceptPartnerImport'])
	->write('doReconciliateProposed', function($data) {

		$reconciled = \cash\TransactionLib::reconciliateProposed($data->e, $waiting);

		$success = 'Transaction::reconciliatedProposed';

		// Une proposition retenue faute de connexion à la plateforme agréée attend que la personne se reconnecte : le lien
		// qui l'y mène reste à l'écran jusqu'à ce qu'elle le ferme, un succès se fermant seul. Rien de rapproché, le geste
		// est refusé comme le bouton d'une seule ; sinon le bandeau qui reste dit aussi ce qui a été rapproché
		if($waiting > 0) {

			if($reconciled === 0) {
				throw new FailAction('invoicing\Event::expired');
			}

			$fw = new FailWatch();

			\Fail::log('cash\Transaction::reconciliatedProposedWaiting', [$success, $reconciled, $waiting]);

			$fw->validate(onKo: function(FailWatch $fw) use($data) {

				$data->fw = $fw;
				$data->origin = \Route::getRequestedOrigin();

				throw new ViewAction($data);

			});

		}

		if(\Route::getRequestedOrigin() === 'panel') {
			throw new ReloadLayerAction('cash', $success, [$reconciled]);
		}

		throw new ReloadAction('cash', $success, [$reconciled]);

	}, validate: ['canUpdate', 'acceptRefresh'])
	->read('reconciliateTransaction', function($data) {

		$ePayment = \payment\PaymentLib::getById(GET('payment', 'int'));

		if($ePayment->empty() or $ePayment['structure']['id'] !== $data->eStructure['id']) {
			throw new NotExpectedAction();
		}

		$ePayment->validate('canRead', 'acceptReconciliate');

		[$data->eSuggestion, $data->cTransaction] = \cash\TodoLib::getFacingByPayment($data->e, $ePayment);
		$data->origin = GET('origin', ['panel']);
		$data->gapMax = (float)$data->eStructure->conf(\account\Configuration::class)['reconciliationDifferenceAmountMax'];

		// Chaque transaction proposée s'écrit à sa propre date, que rien ne borne à l'année du règlement
		foreach($data->cTransaction as $eTransaction) {
			$eTransaction['isCashReceipts'] = \cash\RegisterLib::isCashReceiptsByDate($data->e, substr($eTransaction['date'], 0, 10));
		}

		throw new ViewAction($data);

	}, validate: ['canUpdate', 'acceptRefresh']);

new \cash\TransactionPage(function($data) {
	\structure\StructureLib::load($data, accounting: TRUE);
	$data->eStructure->validate('canObserveAccounting');
})
	->read('reconciliate', function($data) {

		$data->partial = ((bool)GET('partial') and $data->e->acceptPartial());

		$data->cPayment = \cash\TransactionLib::getReconciliablePayments($data->e, $data->partial);
		$data->cElement = \cash\TransactionLib::getReconciliableElements($data->e, $data->cPayment, $data->partial);
		$data->gapMax = (float)$data->eStructure->conf(\account\Configuration::class)['reconciliationDifferenceAmountMax'];
		$data->isCashReceipts = \cash\RegisterLib::isCashReceiptsByDate($data->e['register'], substr($data->e['date'], 0, 10));

		foreach($data->cPayment as $ePayment) {
			$ePayment['gapBeyond'] = (abs($ePayment['gap']) > $data->gapMax);
		}

		$data->ePaymentSelected = $data->cPayment->find(fn($ePayment) => $ePayment['id'] === GET('payment', 'int'), limit: 1, default: new \payment\Payment());
		$data->origin = GET('origin', ['panel']);
		$data->groupable = (
			$data->partial === FALSE and
			$data->e->acceptReconciliateGroup() and
			\cash\TransactionLib::getGroupCandidates($data->e)[0]->notEmpty()
		);

		throw new ViewAction($data);

	}, addValidate: ['canWrite', 'acceptReconciliateManually'])
	->read('reconciliateGroup', function($data) {

		[$data->cPayment, $data->cTransaction] = \cash\TransactionLib::getGroupCandidates($data->e);

		// Une seule vente candidate se choisit d'office
		$payment = GET('payment', 'int', $data->cPayment->count() === 1 ? $data->cPayment->first()['id'] : 0);

		$data->ePaymentSelected = $data->cPayment->find(fn($ePayment) => $ePayment['id'] === $payment, limit: 1, default: new \payment\Payment());

		$transactions = GET('transactions', 'int[]', []);

		foreach($data->cTransaction as $eTransaction) {
			$eTransaction['checked'] = ($eTransaction->is($data->e) or in_array($eTransaction['id'], $transactions, TRUE));
		}

		$cTransactionChecked = $data->cTransaction->find(fn($eTransaction) => $eTransaction['checked']);

		$data->group = [
			'count' => $cTransactionChecked->count(),
			'sum' => round($cTransactionChecked->sum('amount'), 2),
			'gap' => NULL,
			'gapBeyond' => FALSE,
			'gapRefused' => FALSE,
			'accepted' => FALSE,
		];

		$data->gapMax = \cash\TransactionLib::getGroupGapMax();
		$data->isCashReceipts = \cash\RegisterLib::isCashReceiptsByDate($data->e['register'], substr($data->e['date'], 0, 10));

		if($data->ePaymentSelected->notEmpty()) {
			$data->group['gap'] = \cash\TransactionLib::getGroupGap($data->ePaymentSelected, $cTransactionChecked);
			$data->group['gapBeyond'] = (abs($data->group['gap']) > $data->gapMax);
			$data->group['gapRefused'] = (\cash\TransactionLib::acceptGroupGap($data->ePaymentSelected, $cTransactionChecked, $data->isCashReceipts) === FALSE);
			$data->group['accepted'] = (\cash\TransactionLib::acceptGroup($data->ePaymentSelected, $cTransactionChecked) and $data->group['gapRefused'] === FALSE);
		}
		$data->origin = GET('origin', ['panel']);

		throw new ViewAction($data);

	}, addValidate: ['canWrite', 'acceptReconciliateGroup'])
	->write('doReconciliateGroup', function($data) {

		$eTransactionHead = \cash\TransactionLib::reconciliateGroup($data->e, POST('payment', 'int'), POST('transactions', 'int[]', []));

		// Après le rapprochement, jamais dedans, comme pour une seule transaction
		\cash\TransactionLib::importInCash($eTransactionHead);

		$cTransactionGroup = \cash\TransactionLib::getPaying($eTransactionHead);

		foreach($cTransactionGroup as $eTransaction) {
			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_CASH_TRANSACTION_RECONCILIATE, $eTransaction);
		}

		$success = 'Transaction::reconciliatedGroup';

		if(POST('origin') === 'panel') {
			throw new RedirectAction(\structure\StructureUi::urlCash($data->e['register']).'&panel=todo&success=cash\\'.$success);
		}

		throw new ReloadAction('cash', $success);

	}, addValidate: ['acceptReconciliateGroup'])
	->write('doReconciliateManually', function($data) {

		$partial = ((bool)POST('partial') and $data->e->acceptPartial());

		if(post_exists('payment')) {

			$ePayment = \cash\TransactionLib::getReconciliablePayment($data->e, POST('payment', 'int'), $partial)
				->validate('canWrite', 'acceptReconciliate');

			\cash\TransactionLib::reconciliate($data->e, $ePayment, ePass: \cash\TransactionLib::getPassByPayment($ePayment), manual: TRUE, alone: TRUE);

		} else {

			$source = POST('source', [\cash\Cash::SELL_SALE, \cash\Cash::SELL_INVOICE, \cash\Cash::INVOICING], fn() => throw new NotExpectedAction());
			$element = POST('element', 'int', fn() => throw new NotExpectedAction());

			$eElement = \cash\TransactionLib::getReconciliableElement($data->e, $source, $element, $partial);

			if($eElement->empty()) {
				throw new NotExpectedAction();
			}

			\cash\TransactionLib::reconciliateWithElement($data->e, $source, $eElement);

		}

		// Après le rapprochement, jamais dedans : l'écriture est une conséquence rattrapable, alors
		// que défaire le rapprochement perdrait le lien que l'utilisateur vient d'établir
		\cash\TransactionLib::importInCash($data->e);

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_CASH_TRANSACTION_RECONCILIATE, $data->e);

		$success = 'Transaction::reconciliated';

		// Parti de la file, le rapprochement y ramène : le panneau se rouvre sur ce qui reste à traiter
		if(POST('origin') === 'panel') {
			throw new RedirectAction(\structure\StructureUi::urlCash($data->e['register']).'&panel=todo&success=cash\\'.$success);
		}

		throw new ReloadAction('cash', $success);

	}, addValidate: ['acceptReconciliateManually'])
	// Pas d'`acceptCancelReconciliation` en validate : elle attend `cCash`, qu'aucune sélection de page ne
	// charge, et `expects()` lèverait au lieu de refuser. La garde reste au Lib, sous sa transaction.
	->write('doCancelReconciliation', function($data) {

		\cash\TransactionLib::cancelReconciliation($data->e);

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_CASH_TRANSACTION_CANCEL, $data->e);

		// Depuis la page de l'opération, que l'annulation retire du cahier, le geste ramène au mois, à la place de la
		// page dans l'historique, qu'un retour arrière redemanderait sinon
		if(POST('origin') === 'operation') {
			throw new RedirectAction(\cash\CashUi::getMonthUrl($data->e['register'], $data->e['date']).'&success=cash\\Transaction::reconciliationCanceled', 'replace');
		}

		throw new ReloadAction('cash', 'Transaction::reconciliationCanceled');

	})
	->read('reconciliateCashflow', function($data) {

		$data->cCashflow = \cash\TransactionLib::getCashflowsToReconciliateLate($data->e);
		$data->origin = GET('origin', ['panel']);

		throw new ViewAction($data);

	}, addValidate: ['canWrite', 'acceptReconciliateCashflow'])
	->write('doReconciliateCashflow', function($data) {

		$eCashflow = \bank\CashflowLib::getById(POST('cashflow', 'int', fn() => throw new NotExpectedAction()))
			->validate('canWrite');

		\cash\TransactionLib::reconciliateWithCashflow($data->e, $eCashflow);

		\cash\TransactionLib::importInCash($data->e);

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_CASH_TRANSACTION_RECONCILIATE, $data->e);

		$success = 'Transaction::reconciliated';

		// Parti de la file, le rapprochement y ramène : le panneau se rouvre sur ce qui reste à traiter
		if(POST('origin') === 'panel') {
			throw new RedirectAction(\structure\StructureUi::urlCash($data->e['register']).'&panel=todo&success=cash\\'.$success);
		}

		throw new ReloadAction('cash', $success);

	}, addValidate: ['acceptReconciliateCashflow']);
?>
