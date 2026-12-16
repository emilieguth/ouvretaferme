<?php
namespace payment;

class PaymentPageLib {

	public static function updatePayment(): \Closure {

		return function($data) {

			if($data->e instanceof \invoicing\Invoicing) {

				$eStructure = $data->eStructure;

				if($data->e['invoice']->notEmpty()) {
					$eCustomer = $data->e['invoice']['customer'];
					$data->cInvoiceDeposit = \selling\InvoiceLib::getDepositsByInvoice($data->e['invoice']);
				} else {
					$data->cInvoiceDeposit = new \Collection();
					$cCustomer = \thirdParty\ThirdPartyLib::getCustomersByThirdParty($data->e['buyer']);
					if($cCustomer->notEmpty()) {
						$eCustomer = $cCustomer->first();
					} else {
						$eCustomer = new \selling\Customer();
					}
				}

			} else if($data->e instanceof \selling\Invoice) {

				if(TerminalLib::isSentByElement($data->e)) {
					throw new \FailAction('selling\Invoice::readerCheckoutSent', [$data->e]);
				}

				$eStructure = $data->e['structure'];
				$eCustomer = $data->e['customer'];

				$data->cInvoiceDeposit = \selling\InvoiceLib::getDepositsByInvoice($data->e);

				// Les ventes d'où se crée l'avoir d'un remboursement ou d'une contestation perdue
				$isCreditNoteOwed = (array_filter(array_column(OnlineRefundLib::getOwedByElement($data->e), 'owed')) !== []);
				$data->e['cSale'] = $isCreditNoteOwed ? \selling\SaleLib::getByIds($data->e['sales'], ['id', 'document', 'profile', 'pass', 'taxes', 'priceIncludingVat', 'priceExcludingVat', 'credited' => \selling\SaleLib::delegateCredited()], sort: ['deliveredAt' => SORT_ASC]) : new \Collection();
				$data->e['cSale']->setColumn('structure', $eStructure);

				// La finale d'une souscription, qu'une résiliation émet, se règle depuis la fiche de l'abonnement au montant de
				// l'échéance due (`\pass\PassUi::getPayments()`), et non au net de la facture, dont l'avoir déduit une part.
				// Sans les marches de la vente : elles cumulent ses règlements, quand le panneau ne liste que ceux de la facture
				$eSaleInvoiced = (count($data->e['sales']) === 1) ? \selling\SaleLib::getById(first($data->e['sales'])) : new \selling\Sale();

				$ePassPayment = $eSaleInvoiced->empty() ? new \pass\Payment() : \pass\PaymentLib::getNextPayment($eSaleInvoiced);

				$data->paymentNext = $ePassPayment->empty() ? NULL : $ePassPayment['amountLeft'];
				// Toutes les échéances réglées, le reste de la facture est la part que l'avoir a déduite : aucune ligne à noter
				$data->paymentNew = (
					GET('new', 'bool') and
					($eSaleInvoiced->notEmpty() and $eSaleInvoiced->hasPass() and $data->paymentNext === NULL) === FALSE
				);
				$data->ePassPayment = $data->paymentNew ? $ePassPayment : new \pass\Payment();

			} else if($data->e instanceof \selling\Sale) {

				if(TerminalLib::isSentByElement($data->e)) {
					throw new \FailAction('selling\Sale::readerCheckoutSent', [$data->e]);
				}

				$eStructure = $data->e['structure'];
				$eCustomer = $data->e['customer'];

				$ePassPayment = \pass\PaymentLib::getNextPayment($data->e);

				$data->paymentNext = $ePassPayment->empty() ? NULL : $ePassPayment['amountLeft'];
				$data->paymentSteps = \pass\PaymentLib::getSteps($data->e);
				// « Noter le règlement » de la fiche d'un abonnement ouvre le panneau sur une ligne neuve à Payé, au nom de
				// l'échéance qu'il note
				$data->paymentNew = GET('new', 'bool');
				$data->ePassPayment = $data->paymentNew ? $ePassPayment : new \pass\Payment();

				// Seule une AMAP vend des cotisations : une ferme n'a pas à interroger les adhésions.
				if($eStructure->isAmap()) {
					\amap\MembershipLib::fillBySales(new \Collection([$data->e['id'] => $data->e]));
				} else {
					$data->e['isAmapMembership'] = FALSE;
				}

				// Les acomptes sont intégrés à la liste des paiements
				$cInvoiceDeposit = $data->e['cPayment']
					->find(fn($ePayment) => $ePayment['invoiceProfile'] === Payment::DEPOSIT)
					->getColumnCollection('invoice');

				if($cInvoiceDeposit->notEmpty()) {

					\selling\Invoice::model()
						->select(\selling\InvoiceElement::getSelection())
						->get($cInvoiceDeposit);

				}

				$data->cInvoiceDeposit = new \Collection();

			}

			$data->e['cPaymentMethod'] = \payment\MethodLib::getForManualPayment($eStructure, $eCustomer);

			if($data->e instanceof \selling\Sale) {

				$methodsContract = \amap\SaleLib::getPaymentMethodsAccepted($data->e);

				if($methodsContract !== NULL) {
					$data->e['cPaymentMethod'] = $data->e['cPaymentMethod']->find(fn(Method $eMethod) => in_array($eMethod['id'], $methodsContract, TRUE));
				}

			}

			// Un règlement saisi d'avance se date du jour de sa saisie, `Payment::paidAt.future`
			// refusant une date à venir.
			$referenceDate = $data->e->getReferenceDate();
			$data->e['paidAtDefault'] = ($referenceDate === NULL) ? NULL : min($referenceDate, \Clock::date());
			$data->e['cLink'] = \payment\LinkLib::getByElement($data->e);

			if(
				$eStructure->hasAccounting() and
				($data->e instanceof \invoicing\Invoicing or $data->e instanceof \selling\Invoice)
			) {
				\structure\StructureLib::connectDatabase($eStructure);
				$data->e['nSuggestion'] = \preaccounting\SuggestionLib::countWaitingByElement($data->e);
			} else {
				$data->e['nSuggestion'] = 0;
			}

			throw new \ViewAction($data);

		};

	}

	/**
	 * Le panneau qui crédite une cagnotte par un règlement lit les moyens de paiement de la structure. Celui d'un
	 * encaissement lit aussi ce qu'il lui faut pour envoyer le montant au TPE et suivre l'envoi
	 * (`TerminalLib::applyToWallet()`), dont celui du geste qui vient d'avoir lieu (`$eElementCheckout`).
	 */
	public static function prepareWalletPayment(Wallet $eWallet, \Element $eElementCheckout = new \AnonymousElement()): void {

		$eWallet['payment'] = new Payment([
			'source' => Payment::WALLET,
			'wallet' => $eWallet,
			'customer' => $eWallet['customer'],
			'status' => Payment::PAID,
			'paidAt' => \Clock::date(),
			'method' => new Method(),
			'cMethod' => MethodLib::getForWallet($eWallet['structure'])
		]);

		if($eWallet['source'] === Wallet::IN_PAYMENT) {
			TerminalLib::applyToWallet($eWallet, $eElementCheckout);
		}

	}

	/**
	 * Le même geste sert la vente, la facture client et la facture reçue. `$after` reçoit les
	 * règlements écrits avant que l'action ne rende la main, pour ce que seul l'un de ces trois
	 * documents a à en faire.
	 *
	 * Une carte SumUp déclarée payée qui trouve plusieurs transactions SumUp libres rend sur sa ligne le choix entre
	 * elles (`transactions`), et l'utilisateur enregistre de nouveau.
	 *
	 * Le formulaire n'envoie rien au TPE : la fiche de la vente ou de la facture l'encaisse par son panneau
	 * (`\sumup\ReaderCheckoutUi::getPanel()`).
	 */
	public static function doUpdatePaymentCollection(?\Closure $after = NULL): \Closure {

		return function($data) use($after) {

			// Le formulaire ne s'ouvre pas pendant un envoi (`updatePayment()`), qu'un écran resté ouvert ne contourne pas
			if(
				$data->e instanceof \invoicing\Invoicing === FALSE and
				TerminalLib::isSentByElement($data->e)
			) {
				throw new \FailAction($data->e->getModule().'::readerCheckoutSent', [$data->e]);
			}

			// Lue avant `prepare()`, comme par l'API : un second enregistrement simultané se refuse au lieu d'effacer le premier
			$state = ($data->e instanceof \invoicing\Invoicing) ? NULL : \payment\PaymentTransactionLib::getState($data->e);

			$fw = new \FailWatch();

			$cPayment = \payment\PaymentTransactionLib::prepare($data->e, $_POST, 'form');

			$fw->validate(onKo: fn() => PaymentPageLib::respondTransactions($data, $cPayment, $fw));

			\payment\PaymentTransactionLib::replaceCollection($data->e, $cPayment, ['externalId'], $state);

			$fw->validate();

			// La facture reçue n'a pas de lien de paiement
			if($data->e instanceof \invoicing\Invoicing === FALSE) {
				LinkLib::deleteOverpaidByElement($data->e);
			}

			if($after !== NULL) {
				$after($data, $cPayment);
			}

			// Réglée en entier, une souscription d'abonnement est facturée (`\pass\PassLib::invoiceOnPayment()`), et son
			// panneau de règlement ne s'ouvre plus (`\selling\Sale::acceptUpdatePayment()`). Rendu seul (adresse directe, F5),
			// le panneau se rechargerait comme une couche (`ajax.js`, `ajaxReload`) et serait refusé. La vente s'ouvre donc à
			// la place du rechargement, liste des ventes comprise : le serveur ne sait pas s'il est seul. Ouvert depuis la fiche
			// de l'abonnement (`origin`), le panneau y rend la main
			if(
				$data->e instanceof \selling\Sale and
				$data->e->isPassSubscription() and
				\selling\SaleLib::getById($data->e['id'])['invoice']->notEmpty()
			) {

				if(POST('origin') === 'pass') {
					throw new \RedirectAction(\pass\PassUi::url($data->e['pass']).'?success=selling\\Sale::updatedPayment');
				}

				throw new \RedirectAction(\selling\SaleUi::url($data->e).'?success=selling\\Sale::updatedPayment');

			}

			// La finale d'une souscription réglée depuis la fiche de l'abonnement y rend la main de même
			if(
				$data->e instanceof \selling\Invoice and
				POST('origin') === 'pass'
			) {

				$ePass = (count($data->e['sales']) === 1) ? \pass\PassLib::getBySale(new \selling\Sale(['id' => first($data->e['sales'])])) : new \pass\Pass();

				if($ePass->notEmpty()) {
					throw new \RedirectAction(\pass\PassUi::url($ePass).'?success=selling\\Invoice::updatedPayment');
				}

			}

			[$package, $element] = explode('\\', $data->e->getModule());

			throw new \ReloadAction($package, $element.'::updatedPayment');

		};

	}

	/**
	 * Les lignes qui ont trouvé plusieurs transactions SumUp libres reçoivent leur choix, avec le message de chacune.
	 * Les autres refus passent par la chaîne d'erreur.
	 */
	public static function respondTransactions(\stdClass $data, \Collection $cPayment, \FailWatch $fw): void {

		$data->cPayment = $cPayment->find(fn(Payment $ePayment) => $ePayment['transactions'] !== []);

		if($data->cPayment->empty()) {
			return;
		}

		$data->fw = $fw;

		throw new \ViewAction($data, 'payment/payment:transactions');

	}

	public static function updateOverpaid(): \Closure {

		return function($data) {

			$data->e['overpaid'] = $data->e->getOverpaid();
			$data->e['tipByVat'] = OverpaidLib::getTipByVat($data->e, $data->e['overpaid']);
			$data->e['overpaidGap'] = OverpaidLib::acceptGap($data->e);
			$data->e['overpaidGapAccount'] = $data->e['overpaidGap'] ? OverpaidLib::getGapAccountNumber($data->e['overpaid']) : NULL;
			// Sans comptabilité, l'écart grisé mène à son activation quand l'offre Gestion la permet déjà
			// (`Structure::acceptSoftware()`, comme les justificatifs), sinon aux offres
			$data->e['overpaidAccountingSubscribed'] = (
				$data->e['overpaidGap'] === FALSE and
				$data->e['structure']->acceptSoftware(\structure\Structure::SOFTWARE_MANAGEMENT)
			);
			// Ce que le panneau montre ; le choix rejuge la cagnotte sous le verrou de la fiche (`OverpaidLib::update()`)
			$data->e['walletEnabled'] = (
				$data->e['customer']->notEmpty() and
				\selling\CustomerLib::getById($data->e['customer']['id'])->acceptWallet()
			);

			throw new \ViewAction($data);

		};

	}

	public static function doUpdateOverpaid(): \Closure {

		return function($data) {

			$fw = new \FailWatch();

			$data->e->build(['overpaidAllocation'], $_POST);

			$fw->validate();

			OverpaidLib::update($data->e, $data->e['overpaidAllocation']);

			$fw->validate();

			throw new \ReloadAction('selling', ($data->e instanceof \selling\Sale) ? 'Sale::updatedOverpaid' : 'Invoice::updatedOverpaid');

		};

	}

	public static function doUpdateNeverPaid(): \Closure {

		return function($data) {

			$fw = new \FailWatch();

			\payment\PaymentTransactionLib::updateNeverPaid($data->e);

			$fw->validate();

			throw new \ReloadAction();

		};

	}

	public static function doDeletePaymentCollection(): \Closure {

		return function($data) {

			$fw = new \FailWatch();

			\payment\PaymentTransactionLib::deleteAll($data->e);

			$fw->validate();

			throw new \ReloadLayerAction();

		};

	}

	public static function doUpdatePaymentNotPaidCollection(): \Closure {

		return function($data) {

			$data->c->validate('canWrite', 'acceptUpdatePayment');

			self::checkUnsettled($data->c);

			$eMethod = \payment\MethodLib::getById(POST('paymentMethod'));

			if($eMethod->notEmpty()) {
				$eMethod
					->validateProperty('structure', $data->eStructure)
					->validate('canUse', 'acceptManualUpdate');
			}

			$fw = new \FailWatch();

			foreach($data->c as $e) {

				if(
					$eMethod->empty() or
					$eMethod->acceptCustomer($e['customer'])
				) {
					\payment\PaymentTransactionLib::updateNotPaidMethod($e, $eMethod);
				}

			}

			$fw->validate();

			[$package, $element] = explode('\\', $e->getModule());
			throw new \ReloadAction($package, $element.'::paymentMethodUpdated');

		};

	}

	/**
	 * Le geste groupé « Payé » ne porte que sur des pièces d'un même mois : une seule date de paiement pour des pièces de
	 * mois différents en ferait compter certaines dans un mois, voire un exercice, qui n'est pas le leur.
	 */
	public static function getPayCollectionMonths(\Collection $c): int {

		$months = [];

		foreach($c as $e) {
			$months[substr($e->getReferenceDate(), 0, 7)] = TRUE;
		}

		return count($months);

	}

	/**
	 * La finale soldée d'un abonnement ne change plus de règlements (`\selling\Invoice::acceptUpdatePaymentUnsettled()`),
	 * demandé une fois pour toute la sélection, la question coûtant une lecture.
	 */
	private static function checkUnsettled(\Collection $c): void {

		if(
			$c->first() instanceof \selling\Invoice and
			\selling\InvoiceLib::getSettled($c) !== []
		) {
			throw new \NotExpectedAction('Settled invoice');
		}

	}

	private static function checkPayCollectionMonths(\Collection $c): void {

		if(self::getPayCollectionMonths($c) > 1) {
			throw new \FailAction($c->first() instanceof \selling\Invoice ? 'payment\Payment::payCollectionMonthsInvoice' : 'payment\Payment::payCollectionMonthsSale');
		}

	}

	public static function getPaymentStatusCollection(): \Closure {

		return function($data) {

			$data->c->validate('canWrite', 'acceptPayPayment');

			self::checkUnsettled($data->c);
			self::checkPayCollectionMonths($data->c);

			throw new \ViewAction($data);

		};

	}

	/**
	 * La date de paiement vient du panneau (`getPaymentStatusCollection()`).
	 */
	public static function doUpdatePaymentStatusCollection(): \Closure {

		return function($data) {

			$data->c->validate('canWrite', 'acceptPayPayment');

			self::checkUnsettled($data->c);
			self::checkPayCollectionMonths($data->c);

			$fw = new \FailWatch();

			$paidAt = POST('paidAt');

			if(\Filter::check('date', $paidAt) === FALSE) {
				Payment::fail('paidAt.empty');
			} else if($paidAt > \Clock::date()) {
				Payment::fail('paidAt.future');
			}

			$fw->validate();

			// SumUp se lit avant toute transaction SQL (`searchPaid()`), et un refus n'arrête pas les autres éléments
			foreach($data->c as $e) {

				// La cagnotte n'est débitée que du jour, comme dans le formulaire des règlements (`Payment::paidAt.pastWallet`)
				$ePayment = \payment\PaymentTransactionLib::getNotPaid($e);

				if(
					$ePayment->notEmpty() and
					$ePayment['method']->notEmpty() and
					$ePayment['method']['fqn'] === MethodLib::WALLET and
					$paidAt !== \Clock::date()
				) {
					Payment::fail('paidAt.pastWallet');
					continue;
				}

				$transaction = \payment\PaymentTransactionLib::searchPaid($e, $paidAt);

				if($transaction !== NULL) {
					\payment\PaymentTransactionLib::updatePaid($e, $transaction, $paidAt);
					LinkLib::deleteOverpaidByElement($e);
				}

			}

			$fw->validate();

			[$package, $element] = explode('\\', $e->getModule());
			throw new \ReloadAction($package, $element.'::paymentStatusUpdated');

		};

	}

}
?>
