<?php
new \bank\ReconciliationPage(function($data) {
	\structure\StructureLib::load($data, accounting: TRUE);
	$data->eStructure->validate('canObserveAccounting');
})
	->getCreateElement(function($data) {

		// `payment` posé vide, comme dans `doAccounted` : les étapes `source` relisent le document sur le règlement, et un
		// règlement refusé par `build()` ne remplace pas ce défaut
		$data->e = new \bank\Reconciliation([
			'source' => INPUT('source'),
			'payment' => new \payment\Payment(),
		]);

		// D'où vient l'utilisateur, et le mois qu'il régularise : ils traversent le panneau en champs
		// cachés pour que le rapprochement le ramène là où il a cliqué.
		$data->origin = INPUT('origin', '?string');
		$data->month = INPUT('month', '?string');

		$data->eCustomer = \bank\ReconciliationLib::getCustomerForStructure(INPUT('customer'));
		$data->eThirdParty = \thirdParty\ThirdPartyLib::getById(INPUT('thirdParty'));
		$data->eCashflow = \bank\CashflowLib::getById(INPUT('cashflow'))->validate();
		\cash\SuggestionLib::attachStripePayout(new \Collection([$data->eCashflow]));
		$data->eCashflow->validate('acceptReconciliateDocument');
		\proof\CashflowLib::fillCommission(new \Collection([$data->eCashflow]));
		$data->customerAutoDetected = FALSE;
		$data->thirdPartyAutoDetected = FALSE;

		$customerOrThirdParty = INPUT('customerOrThirdparty', default: '');

		if(str_starts_with($customerOrThirdParty, 'customer-')) {
			$data->eCustomer = \bank\ReconciliationLib::getCustomerForStructure(substr($customerOrThirdParty, strlen('customer-')));
		} else if(str_starts_with($customerOrThirdParty, 'thirdParty-')) {
			$data->eThirdParty = \thirdParty\ThirdPartyLib::getById(substr($customerOrThirdParty, strlen('thirdParty-')));
		}

		// Le règlement que la précomptabilité a désigné : il nomme sa contrepartie sans ambiguïté, et
		// c'est lui que le panneau propose de rapprocher. Lu en GET seulement : au POST, `payment` est
		// posé par l'action d'après la première ligne cochée.
		$data->ePaymentPending = \bank\ReconciliationLib::getPendingPayment(GET('payment', '?int'));

		$data->eElementPending = \bank\ReconciliationLib::getPendingElement($data->ePaymentPending);

		if($data->ePaymentPending->notEmpty()) {
			[$data->eCustomer, $data->eThirdParty] = \bank\ReconciliationLib::getCounterpartByPayment($data->ePaymentPending);
		}

		// La facture d'où l'on vient (`invoicing/invoicing`), lue en GET seulement comme le règlement désigné : elle arrive
		// cochée, et son tiers est l'autre partie, jamais un tiers de l'adresse qui pourrait la contredire
		$data->eInvoicingPending = $data->ePaymentPending->empty() ?
			\bank\ReconciliationLib::getPendingInvoicing(GET('invoicing', '?int')) :
			new \invoicing\Invoicing();

		if($data->eInvoicingPending->notEmpty()) {

			$data->eElementPending = $data->eInvoicingPending;

			$data->eCustomer = new \selling\Customer();
			$data->eThirdParty = $data->eInvoicingPending->isBuyer() ? $data->eInvoicingPending['seller'] : $data->eInvoicingPending['buyer'];

		}

		$data->isDetectable = ($customerOrThirdParty === '' and INPUT('customer') !== '0' and $data->ePaymentPending->empty() and $data->eInvoicingPending->empty());

		$data->e['cashflow'] = $data->eCashflow;
		$data->amountMissing = abs($data->eCashflow->getReconciliationMissing());
		$data->e['amount'] = $data->amountMissing;

		$data->isReopened = FALSE;

		if($data->isDetectable and $data->eCustomer->empty() and $data->eThirdParty->empty() and $data->eCashflow['reconciliationStatus'] === \bank\Cashflow::PARTIAL) {
			[$data->eCustomer, $data->eThirdParty] = \bank\ReconciliationLib::getCounterpartByCashflow($data->eCashflow, $data->e);
			$data->isReopened = ($data->eCustomer->notEmpty() or $data->eThirdParty->notEmpty());
		}

		$data->cPaymentMethod = \bank\ReconciliationLib::getMethodsForSale($data->eStructure);
		// Le mode appris d'une ligne ne se propose que s'il est de ceux qui rapprochent une vente : une ligne Stripe se
		// rapproche par le cahier de caisse Stripe
		$data->e['paymentMethod'] = ($data->eCashflow['suggestedMethod']->notEmpty() and $data->cPaymentMethod->offsetExists($data->eCashflow['suggestedMethod']['id'])) ?
			$data->eCashflow['suggestedMethod'] :
			new \payment\Method();

		$data->eStructure = \structure\StructureLib::getById(INPUT('structure'))->validate('canManageAccounting');

		$data->gapMax = (float)$data->eStructure->conf(\account\Configuration::class)['reconciliationDifferenceAmountMax'];
		$data->paymentMax = $data->eCashflow->getReconciliationPaymentMax();
		$data->commissionsRead = \bank\ReconciliationLib::getCommissionsRead($data->e);

		// Ce que le clic sur la ligne ferait faire au navigateur, fait ici : le règlement désigné arrive
		// coché, et rien ne reste à saisir avant de valider.
		$data->eElementChecked = $data->eElementPending;

		if($data->ePaymentPending->notEmpty()) {
			$data->e['source'] = $data->ePaymentPending['source'];
			$data->e['paymentMethod'] = $data->ePaymentPending['method'];
		}

		$documents = array_values(array_unique(array_filter(POST('documents', 'array', []), is_string(...))));

		if($documents !== []) {

			[$kind, $id] = explode('-', (string)array_shift($documents), 2) + [1 => ''];

			if($kind === 'payment') {
				$data->e['payment'] = \payment\PaymentLib::getById($id)->validate('canWrite', 'acceptReconciliateCashflow');
				$_POST['payment'] = $data->e['payment']['id'];
				$_POST['paymentMethod'] = $data->e['payment']['method']['id'];
				$_POST['source'] = $data->e['payment']['source'];
			} else if(in_array($kind, [\bank\Reconciliation::SALE, \bank\Reconciliation::INVOICE, \bank\Reconciliation::INVOICING])) {
				$_POST[$kind] = $id;
				$_POST['source'] = $kind;
			}

			// Le champ du panneau ne fait que filtrer la liste : un règlement coché se rapproche avec son
			// propre moyen, et un document sous « Tous » avec celui que l'étape `known` déduit de
			// l'opération, ou, pour une facture électronique, celui que son émetteur a prévu.
			// Pour un achat, le moyen appris de l'opération qui ne sert pas à payer un fournisseur ne compte
			// pas plus qu'un moyen absent.
			$eMethodSuggested = $data->eCashflow['suggestedMethod'];

			if(
				$kind === \bank\Reconciliation::INVOICING and
				POST('paymentMethod', '?int') === NULL and
				($eMethodSuggested->empty() or $eMethodSuggested->acceptPurchase() === FALSE)
			) {

				$eInvoicing = \invoicing\InvoicingLib::getById($id, \invoicing\Invoicing::getMinimumSelection());

				if($eInvoicing->notEmpty()) {

					$eMethodPlanned = $eInvoicing->getPlannedMethod();

					if($eInvoicing->isBuyer()) {
						$isPlannedUsed = ($eMethodPlanned->notEmpty() and $eMethodPlanned->acceptPurchase());
					} else {
						// Une carte en ligne prévue ne se propose pas : une ligne de banque ne crée pas de carte en ligne (`ReconciliationLib::create()`)
						$isPlannedUsed = ($eMethodSuggested->empty() and $eMethodPlanned->notEmpty() and $eMethodPlanned->isOnline() === FALSE);
					}

					if($isPlannedUsed) {
						$_POST['paymentMethod'] = $eMethodPlanned['id'];
					}

				}

			}

			$data->e['source'] = POST('source');
			$_POST['others'] = $documents;

		}

		return $data->e;

	})
	->create(function($data) {

		// Le moyen choisi dans le panneau filtre les règlements proposés, et le panneau se recharge à
		// chaque choix : `paymentMethod` en GET n'existe qu'au rechargement, `0` y voulant dire « Tous ».
		// Au premier affichage, le filtre est le moyen que la page a déjà retenu pour le champ, celui du
		// règlement désigné ou celui appris de l'opération bancaire.
		$methodFilter = GET('paymentMethod', '?int');
		$data->isReloaded = ($methodFilter !== NULL);

		// Le panneau d'un achat propose aussi les moyens avec lesquels on paie un fournisseur : le moyen
		// choisi se reconnaît parmi les deux listes.
		if($data->isReloaded === FALSE) {
			$data->eMethodFilter = $data->e['paymentMethod'];
		} else if($data->cPaymentMethod->offsetExists($methodFilter)) {
			$data->eMethodFilter = $data->cPaymentMethod[$methodFilter];
		} else if(\payment\MethodLib::getForPurchase($data->eStructure)->offsetExists($methodFilter)) {
			$data->eMethodFilter = \payment\MethodLib::getForPurchase($data->eStructure)[$methodFilter];
		} else {
			$data->eMethodFilter = new \payment\Method();
		}

		$data->e['paymentMethod'] = $data->eMethodFilter;

		if($data->isDetectable and $data->eCustomer->empty() and $data->eThirdParty->empty()) {

			$data->eCustomer = \bank\ReconciliationLib::findProbableCustomerByMemo($data->eStructure, $data->eCashflow->getMemo(), NULL);
			$data->customerAutoDetected = $data->eCustomer->notEmpty();

			$data->eThirdParty = \bank\ReconciliationLib::findProbableThirdPartyByMemo($data->eCashflow->getMemo());
			$data->thirdPartyAutoDetected = $data->eThirdParty->notEmpty();

		}

		$data->isByAmount = ($data->eCustomer->empty() and $data->eThirdParty->empty());

		if($data->isByAmount === FALSE) {

			$data->cElement = \bank\ReconciliationLib::getElementsForReconciliation(
				$data->eCustomer, $data->eThirdParty, $data->e,
				withDead: ($data->isReopened === FALSE and $data->ePaymentPending->empty()),
				eMethod: $data->eMethodFilter
			);
			$data->cElementCreditNote = \bank\ReconciliationLib::getCreditNoteCollectionForReconciliation($data->eCustomer, $data->eThirdParty, $data->e);

			// Un client détecté qui n'a rien sous le moyen choisi n'est pas un client sans rien à
			// rapprocher : le panneau le garde, et revenir à « Tous » rend ses règlements.
			if(
				($data->customerAutoDetected or $data->thirdPartyAutoDetected) and
				$data->cElement->empty() and
				$data->cElementCreditNote->empty() and
				(
					$data->eMethodFilter->empty() or
					\bank\ReconciliationLib::getElementsForReconciliation($data->eCustomer, $data->eThirdParty, $data->e, withDead: ($data->isReopened === FALSE and $data->ePaymentPending->empty()))->empty()
				)
			) {

				$data->eCustomer = new \selling\Customer();
				$data->eThirdParty = new \thirdParty\ThirdParty();
				$data->customerAutoDetected = FALSE;
				$data->thirdPartyAutoDetected = FALSE;
				$data->isByAmount = TRUE;

			}

		}

		if($data->isByAmount) {
			$data->cElement = \bank\ReconciliationLib::getElementsByAmount($data->e, $data->gapMax, $data->eElementPending, $data->eMethodFilter, $data->commissionsRead);
			$data->cElementCreditNote = new \Collection();
			\bank\ReconciliationLib::fillGap($data->cElement, $data->e, $data->gapMax, $data->commissionsRead);
		}

		// Les moyens proposés se lisent sur les lignes avant que le moyen choisi en retire : la liste reste
		// celle du panneau, quel que soit le choix.
		$cElementShown = new \Collection()
			->mergeCollection($data->cElement)
			->mergeCollection($data->cElementCreditNote);

		$data->cPaymentMethod = \bank\ReconciliationLib::getMethodsForElements($cElementShown);

		$isMethodNarrowed = FALSE;

		if(
			$data->eMethodFilter->notEmpty() and
			\bank\ReconciliationLib::hasPurchaseElement($cElementShown)
		) {

			$cElementCreditNoteAll = $data->cElementCreditNote;

			$data->cElement = \bank\ReconciliationLib::getElementsForMethod($data->cElement, $data->eMethodFilter);
			$data->cElementCreditNote = \bank\ReconciliationLib::getElementsForMethod($data->cElementCreditNote, $data->eMethodFilter);

			$isMethodNarrowed = ($data->cElement->count() + $data->cElementCreditNote->count() < $cElementShown->count());

		}

		// Le moyen appris de l'opération bancaire n'est qu'une présomption : une facture réglée par
		// virement se rapproche aussi d'un prélèvement. Au premier affichage, s'il ne laisse rien à
		// rapprocher, ou s'il écarte un document qui ne le reçoit pas, le panneau s'ouvre sur « Tous ».
		if(
			$data->isReloaded === FALSE and
			$data->ePaymentPending->empty() and
			$data->eMethodFilter->notEmpty() and
			(
				($data->cElement->empty() and $data->cElementCreditNote->empty()) or
				$isMethodNarrowed
			)
		) {

			if($data->isByAmount) {
				$cElementAll = \bank\ReconciliationLib::getElementsByAmount($data->e, $data->gapMax, $data->eElementPending, new \payment\Method(), $data->commissionsRead);
			} else {
				$cElementAll = \bank\ReconciliationLib::getElementsForReconciliation(
					$data->eCustomer, $data->eThirdParty, $data->e,
					withDead: ($data->isReopened === FALSE)
				);
			}

			if($cElementAll->notEmpty()) {

				if($data->isByAmount) {
					\bank\ReconciliationLib::fillGap($cElementAll, $data->e, $data->gapMax, $data->commissionsRead);
				}

				$data->cElement = $cElementAll;
				$data->eMethodFilter = new \payment\Method();
				$data->e['paymentMethod'] = $data->eMethodFilter;

				if($isMethodNarrowed) {
					$data->cElementCreditNote = $cElementCreditNoteAll;
				}

				$data->cPaymentMethod = \bank\ReconciliationLib::getMethodsForElements(new \Collection()->mergeCollection($data->cElement)->mergeCollection($data->cElementCreditNote));

			}

		}

		\bank\ReconciliationLib::fillOverpaid($data->cElement, $data->eCashflow);

		// La pièce désignée (`payment=`, `invoicing=`) n'est pas l'objet de sa ligne dans `cElement`, et c'est elle que
		// `getElementChecked()` coche : le montant proposé se calcule sur ce que le panneau pose sur elle
		if($data->eElementPending->notEmpty()) {
			\bank\ReconciliationLib::fillOverpaid(new \Collection([$data->eElementPending]), $data->eCashflow);
		}

		// Un rechargement garde les lignes que l'utilisateur avait cochées, aucune s'il les avait toutes
		// décochées : le règlement désigné n'y est recoché que s'il l'était encore.
		if($data->isReloaded) {

			$checked = array_filter(GET('checked', 'array', []), is_string(...));

			$cElementChecked = $data->cElement->find(fn(\Element $eElement) => in_array(\bank\Reconciliation::getCheckboxValue($eElement), $checked, TRUE));

			$data->checked = $cElementChecked->makeArray(fn(\Element $eElement) => \bank\Reconciliation::getCheckboxValue($eElement));
			$data->eElementChecked = $cElementChecked->empty() ? new \payment\Payment() : $cElementChecked->first();

		} else {

			$data->eElementChecked = \bank\ReconciliationLib::getElementChecked(
				$data->cElement,
				$data->eElementPending,
				isChosen: ($data->isByAmount === FALSE and $data->isReopened === FALSE)
			);

			$data->checked = $data->eElementChecked->empty() ? [] : [\bank\Reconciliation::getCheckboxValue($data->eElementChecked)];

		}

		if($data->eElementChecked->notEmpty()) {

			// Une ligne que le virement règle au-delà de son reste se rapproche de tout le virement (`ReconciliationLib::acceptOverpaid()`)
			$data->e['amount'] = $data->eElementChecked['reconciliationOverpaid'] ?
				$data->amountMissing :
				min(\bank\Reconciliation::getDocumentAmountLeft($data->eElementChecked), $data->amountMissing);

			if($data->eElementChecked instanceof \payment\Payment) {
				$data->e['source'] = $data->eElementChecked['source'];
			} else if($data->eElementChecked instanceof \selling\Sale) {
				$data->e['source'] = \bank\Reconciliation::SALE;
			} else if($data->eElementChecked instanceof \selling\Invoice) {
				$data->e['source'] = \bank\Reconciliation::INVOICE;
			} else {
				$data->e['source'] = \bank\Reconciliation::INVOICING;
			}

		}

		$data->eCashflow['gapAccounts'] = \bank\ReconciliationLib::getGapAccounts($data->eCashflow['type'], $data->eCashflow['date'], $data->gapMax);

		throw new ViewAction($data);
	})
	// Le rapprochement est journalisé ici plutôt que dans ReconciliationLib : l'écriture y est aussi
	// appelée ligne par ligne par l'import du cahier de caisse et par le mouvement de cagnotte, qui
	// n'ont l'un comme l'autre qu'un geste à raconter.
	->doCreate(function($data) {

		foreach($data->e['cReconciliationCreditNote'] as $eReconciliationCreditNote) {

			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_RECONCILIATE_DO, [
				'cashflow' => $data->e['cashflow'],
				'reconciliation' => $eReconciliationCreditNote,
			]);

			\preaccounting\SuggestionLib::deleteBy(new \bank\Cashflow(), $eReconciliationCreditNote['invoice']);

		}

		$log = function(\bank\Reconciliation $eReconciliation) use($data) {

			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_RECONCILIATE_DO, [
				'cashflow' => $data->e['cashflow'],
				'reconciliation' => $eReconciliation,
			]);

			\preaccounting\SuggestionLib::deleteBy($data->e['cashflow'], $eReconciliation['invoice']);

		};

		foreach($data->e['cReconciliationOther'] as $eReconciliationOther) {
			$log($eReconciliationOther);
		}

		$log($data->e);

		// Le succès passe par la vraie chaîne de requête, et non par le « & » que le routage pose dans
		// le chemin : un antislash y serait normalisé en « / » par le navigateur, et le message tomberait.
		if(POST('origin') === 'pending') {
			throw new RedirectAction(\preaccounting\PreaccountingUi::getPendingUrl($data->eStructure, POST('month'), 'bank\\Reconciliation::created'));
		}

		$eCashflow = \bank\CashflowLib::getById($data->e['cashflow']['id']);

		if(
			$eCashflow->acceptReconciliate() and
			abs($eCashflow->getReconciliationMissing()) > $data->eStructure->conf(\account\Configuration::class)['reconciliationDifferenceAmountMax']
		) {

			$data->urlNext = \structure\StructureUi::urlConnected('/bank/reconciliation:create').'&cashflow='.$eCashflow['id'];
			$data->success = 'Reconciliation::created';

			throw new ViewAction($data);

		}

		// Une vente réglée par un virement net de la commission lue sur elle reste due de cette commission :
		// le panneau des justificatifs s'ouvre sur celui qui la soldera
		if(
			$data->e['cReconciliationOther']->empty() and
			$data->eStructure->canProof() and
			\bank\ReconciliationLib::hasCommissionCandidate($data->e, $eCashflow, $data->commissionsRead, $data->gapMax)
		) {

			$data->urlNext = \structure\StructureUi::urlConnected('/proof/proof:attachCashflow').'&cashflow='.$eCashflow['id'];
			$data->success = 'Reconciliation::createdCommission';

			throw new ViewAction($data);

		}

		throw new ReloadAction('bank', 'Reconciliation::created');

	})
	->doDelete(fn() => throw new ReloadAction('bank', 'Reconciliation::deleted'))
	// Un règlement de vente payé par plusieurs virements : le panneau s'ouvre depuis le règlement, qui
	// liste les opérations bancaires, et chaque opération cochée reçoit sa part du règlement découpé.
	->get('createForPayment', function($data) {

		$data->eStructure->validate('canManageAccounting');

		$data->origin = GET('origin', '?string');
		$data->month = GET('month', '?string');

		$data->ePayment = \bank\ReconciliationLib::getPendingPayment(GET('payment', '?int'));

		// Un règlement rapproché entre-temps, par un retour arrière après le geste : l'écran qui l'accueille
		// est celui des règlements sans trace, d'où il est parti
		if($data->ePayment->empty()) {
			throw new RedirectAction(\preaccounting\PreaccountingUi::getPendingUrl($data->eStructure, $data->month ?? substr(\Clock::date(), 0, 7)));
		}

		$data->ePayment->validate('canWrite');

		if($data->ePayment->acceptReconciliateSplit() === FALSE) {
			throw new NotExpectedAction('Payment cannot be split');
		}

		$data->gapMax = (float)$data->eStructure->conf(\account\Configuration::class)['reconciliationDifferenceAmountMax'];

		// Un règlement se répartit sur des encaissements seulement (`getCashflowsForPayment()`)
		$data->ePayment['gapAccounts'] = \bank\ReconciliationLib::getGapAccounts(\bank\Cashflow::CREDIT, $data->ePayment['paidAt'], $data->gapMax);
		$data->cCashflow = \bank\ReconciliationLib::getCashflowsForPayment($data->ePayment, $data->gapMax);

		throw new ViewAction($data);

	})
	->post('doCreateForPayment', function($data) {

		$data->eStructure->validate('canManageAccounting');

		$ePayment = \bank\ReconciliationLib::getPendingPayment(POST('payment', '?int'));

		// Rapproché entre-temps, par un second onglet ou un autre geste : même accueil que l'ouverture du panneau
		if($ePayment->empty()) {
			throw new RedirectAction(\preaccounting\PreaccountingUi::getPendingUrl($data->eStructure, POST('month', '?string') ?? substr(\Clock::date(), 0, 7)));
		}

		$ePayment->validate('canWrite');

		if($ePayment->acceptReconciliateSplit() === FALSE) {
			throw new NotExpectedAction('Payment cannot be split');
		}

		$fw = new \FailWatch();

		$cCashflow = new Collection();

		foreach(array_keys(POST('cashflow', 'array')) as $index) {

			$eReconciliation = new \bank\Reconciliation([
				'cashflow' => new \bank\Cashflow(),
			]);

			$eReconciliation->buildIndex(['cashflow'], $_POST, $index);

			if($eReconciliation['cashflow']->notEmpty()) {
				$cCashflow[$eReconciliation['cashflow']['id']] = $eReconciliation['cashflow'];
			}

		}

		$fw->validate();

		$cReconciliation = \bank\ReconciliationLib::createForPayment($ePayment, $cCashflow);

		$fw->validate();

		foreach($cReconciliation as $eReconciliation) {

			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_RECONCILIATE_DO, [
				'cashflow' => $eReconciliation['cashflow'],
				'reconciliation' => $eReconciliation,
			]);

			\preaccounting\SuggestionLib::deleteBy($eReconciliation['cashflow'], $eReconciliation['invoice']);

		}

		if(POST('origin') === 'pending') {
			throw new RedirectAction(\preaccounting\PreaccountingUi::getPendingUrl($data->eStructure, POST('month'), 'bank\\Reconciliation::created'));
		}

		throw new ReloadAction('bank', 'Reconciliation::created');

	})
	// Une opération déjà écrite à la main reçoit la facture électronique qu'elle règle : le panneau
	// s'ouvre depuis l'opération, qui liste les factures.
	->get('accounted', function($data) {

		$data->eStructure->validate('canManageAccounting');

		$data->eCashflow = \bank\CashflowLib::getById(GET('cashflow', '?int'))->validate('canWrite', 'acceptReconciliateAccounted');

		// Le geste ne se propose pas sur une ligne Stripe (`CashflowUi::getGestures()`), que `doAccounted` refuse
		if(\cash\SuggestionLib::isStripePayout($data->eCashflow)) {
			throw new NotExpectedAction('Cashflow #'.$data->eCashflow['id'].' is a Stripe payout');
		}
		$data->cInvoicing = \bank\ReconciliationLib::getInvoicingsForAccounted($data->eCashflow);

		// La facture d'où l'on vient (`invoicing/invoicing`) passe en tête, cochée, si la liste la propose déjà : elle
		// n'y ajoute jamais une facture que `doAccounted` refuserait
		$eInvoicingPending = \bank\ReconciliationLib::getPendingInvoicing(GET('invoicing', '?int'));
		$cInvoicingPending = $data->cInvoicing->find(fn(\invoicing\Invoicing $eInvoicing) => $eInvoicing->is($eInvoicingPending));

		if($cInvoicingPending->notEmpty()) {
			$data->cInvoicing = $cInvoicingPending->mergeCollection($data->cInvoicing->find(fn(\invoicing\Invoicing $eInvoicing) => $eInvoicing->is($eInvoicingPending) === FALSE));
		}

		$data->e = new \bank\Reconciliation([
			'source' => \bank\Reconciliation::INVOICING,
			'cashflow' => $data->eCashflow,
			// Comme au panneau des ventes, le mode en ligne appris d'une ligne Stripe ne se propose pas
			'paymentMethod' => ($data->eCashflow['suggestedMethod']->notEmpty() and $data->eCashflow['suggestedMethod']->isOnline()) ?
				new \payment\Method() :
				$data->eCashflow['suggestedMethod'],
		]);

		// Une facture reçue se règle avec un moyen qui paie un fournisseur, qu'il soit ou non proposé aux clients, et une
		// facture émise avec un moyen dont l'argent arrive sur le relevé
		$data->cPaymentMethod = \bank\ReconciliationLib::getMethodsForElements($data->cInvoicing);

		if(
			$data->e['paymentMethod']->notEmpty() and
			$data->cPaymentMethod->offsetExists($data->e['paymentMethod']['id']) === FALSE
		) {
			$data->e['paymentMethod'] = new \payment\Method();
		}

		throw new ViewAction($data);

	})
	->post('doAccounted', function($data) {

		$data->eStructure->validate('canManageAccounting');

		$data->e = new \bank\Reconciliation([
			'source' => \bank\Reconciliation::INVOICING,
			'payment' => new \payment\Payment(),
		]);

		$fw = new \FailWatch();

		$data->e->build(['cashflow', 'invoicing', 'paymentMethod'], $_POST);

		$fw->validate();

		$data->e['cashflow']->validate('canWrite');
		$data->e['invoicing']->validate('canWrite');

		\bank\ReconciliationLib::createForAccounted($data->e);

		$fw->validate();

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_RECONCILIATE_DO, [
			'cashflow' => $data->e['cashflow'],
			'reconciliation' => $data->e,
		]);

		// Les suggestions qui proposaient cette facture ailleurs, ou une autre pièce pour cette opération
		\preaccounting\SuggestionLib::deleteBy($data->e['cashflow'], $data->e['invoicing']);

		throw new ReloadAction('bank', 'Reconciliation::created');

	})
	->post('query', function($data) {

		$cCustomer = \selling\CustomerLib::getFromQuery(POST('query'), $data->eStructure);

		$cThirdParty = \thirdParty\ThirdPartyLib::getAll(new Search([
			'name' => POST('query'),
		], 'name'));

		// Un tiers lié à un client déjà sélectionné serait un doublon
		$excludedThirdPartyIds = [];

		foreach($cCustomer as $eCustomer) {
			if($eCustomer['thirdParty']->notEmpty()) {
				$excludedThirdPartyIds[] = $eCustomer['thirdParty']['id'];
			}
		}

		$data->counterparts = [];

		foreach($cCustomer as $eCustomer) {
			$data->counterparts[] = $eCustomer;
		}

		foreach($cThirdParty as $eThirdParty) {
			if(in_array($eThirdParty['id'], $excludedThirdPartyIds) === FALSE) {
				$data->counterparts[] = $eThirdParty;
			}
		}

		usort($data->counterparts, fn($e1, $e2) => \L::getCollator()->compare(
			$e1 instanceof \selling\Customer ? $e1->getName() : $e1['name'],
			$e2 instanceof \selling\Customer ? $e2->getName() : $e2['name'],
		));

		throw new ViewAction($data);

	})
;
