<?php
/**
 * Un abonné ajouté à une offre, seul ou avec les clients d'un groupe, puis sa fiche. Le règlement est facultatif :
 * sans mode, la vente de la souscription reste à régler, et sa facture attend le règlement. Une souscription facture
 * son client : les mentions légales de la structure sont exigées dès les panneaux, comme pour toute facture.
 */
$getPass = function($data): \pass\Pass {

	$data->eOffer = \pass\OfferLib::getWithProducts(INPUT('offer', 'int'));

	if($data->eOffer->empty()) {
		throw new NotExistsAction('pass\Offer');
	}

	$data->eStructure = $data->eOffer['structure'];

	if(\pass\PassSetting::isActive($data->eStructure) === FALSE) {
		throw new NotExistsAction();
	}

	// Ouvrir la base de la structure la migre : l'abonnement se juge avant, sur la base commune
	$ePass = new \pass\Pass([
		'structure' => $data->eStructure,
		'offer' => $data->eOffer,
	])->validate('canCreate', 'acceptCreate');

	\structure\StructureLib::connectDatabase($data->eStructure);

	return $ePass;

};

/**
 * L'abonnement que l'on renouvelle (`from`), sur la même offre, et qui l'accepte (`Pass::acceptRenew()`), posé sur
 * l'abonnement construit avant `build()` : le client et la première livraison y sont jugés. Vide sans `from`.
 */
$getFrom = function($data, \pass\Pass $e): void {

	$id = INPUT('from', 'int');

	if($id === 0) {
		$data->ePassFrom = new \pass\Pass();
		return;
	}

	$data->ePassFrom = \pass\PassLib::getById($id, \pass\Pass::getSelection());

	if($data->ePassFrom->empty()) {
		throw new NotExistsAction('pass\Pass');
	}

	$data->ePassFrom->validateProperty('offer', $data->eOffer);

	\pass\PassLib::fillRenew($data->ePassFrom);

	$data->ePassFrom->validate('canWrite', 'acceptRenew');

	$e['from'] = $data->ePassFrom;

};

/**
 * Le champ « Règlement » des deux panneaux d'ajout pour une première livraison et un prix : les nombres d'échéances
 * que la souscription acceptera (`PassLib::subscribe()`), et les échéances du nombre choisi, telles qu'elles seront
 * écrites. Une offre COUNT n'a pas de première livraison.
 */
$preparePayments = function($data, ?string $start, float $price, int $payments): void {

	$dates = ($start === NULL) ? [] : \pass\OfferLib::getDates($data->eOffer, $start);
	$deliveries = ($start === NULL) ? $data->eOffer['deliveries'] : count($dates);

	$data->paymentsMax = \pass\PaymentLib::getMax($deliveries, $price);
	$data->payments = min(max($payments, 1), max($data->paymentsMax, 1));

	$data->cPayment = \pass\PaymentLib::build(new \pass\Pass([
		'structure' => $data->eStructure,
		'price' => $price,
		'deliveries' => $deliveries,
	]), $data->payments, $dates);

	// Réglé par la cagnotte, le champ dit la part que chaque livraison faite débitera
	$data->walletShare = \pass\DeliveryLib::getCumulatedByPositions(new \pass\Pass([
		'price' => $price,
		'deliveries' => $deliveries,
	]), [1]);

};

// Ce que les deux panneaux d'ajout proposent : les premières livraisons, après le carnet renouvelé s'il y en a un, le
// prix, le règlement et les modes de règlement.
$prepare = function($data, ?string $after = NULL) use($preparePayments): void {

	$data->starts = \pass\OfferLib::getStarts($data->eOffer, $after);
	$data->cMethod = \payment\MethodLib::getForManualPayment($data->eStructure, new \selling\Customer());

	$data->datesByStart = [];
	$data->priceByStart = [];

	foreach($data->starts as $start) {
		$dates = \pass\OfferLib::getDates($data->eOffer, $start);
		$data->datesByStart[$start] = $dates;
		$data->priceByStart[$start] = \pass\OfferLib::getProratedPrice($data->eOffer, count($dates));
	}

	// La livraison du jour se prépare déjà : la suivante est proposée.
	$data->start = (($data->starts[0] ?? NULL) === \Clock::date() and count($data->starts) > 1) ? $data->starts[1] : ($data->starts[0] ?? NULL);

	$preparePayments($data, $data->start, ($data->start === NULL) ? $data->eOffer['price'] : $data->priceByStart[$data->start], 1);

};

new \pass\PassPage(function($data) {

		\user\ConnectionLib::checkLogged();

	})
	->getCreateElement($getPass)
	->create(function($data) use($prepare, $getFrom) {

		$data->eStructure->validateLegalInfo();

		$getFrom($data, $data->e);

		$prepare($data, $data->ePassFrom->empty() ? NULL : $data->ePassFrom['lastDate']);

		// Les groupes de particuliers seuls, le prix d'une offre étant celui des particuliers
		$data->cCustomerGroup = \selling\CustomerGroupLib::getByStructure($data->eStructure)->find(fn(\selling\CustomerGroup $e) => $e['type'] === \selling\CustomerGroup::PRIVATE);

		throw new ViewAction($data);

	})
	->post('doCreate', function($data) use($getPass, $getFrom) {

		$fw = new \FailWatch();

		$data->e = $getPass($data);
		$data->eStructure->validateLegalInfo();

		$getFrom($data, $data->e);

		$data->e->build(\pass\PassLib::getPropertiesCreate(), $_POST, new \PropertyList('create'));
		\pass\PassLib::buildPayment($data->e, $_POST);

		$fw->validate();

		\pass\PassLib::subscribe($data->e);

		throw new RedirectAction(\pass\PassUi::url($data->e).'?success=pass\\Pass::'.($data->ePassFrom->empty() ? 'created' : 'renewed'));

	})
	// Le panneau d'un groupe arrive avec ses clients, ceux déjà abonnés à l'offre annotés.
	->create(function($data) use($prepare) {

		$data->eStructure->validateLegalInfo();

		$prepare($data);

		$eCustomerGroup = \selling\CustomerGroupLib::getById(GET('group', 'int'));

		$data->cCustomer = (
			$eCustomerGroup->notEmpty() and
			$eCustomerGroup['structure']->is($data->eStructure) and
			$eCustomerGroup['type'] === \selling\CustomerGroup::PRIVATE
		) ?
			\selling\CustomerLib::getByGroup($eCustomerGroup, onlyActive: TRUE) :
			new \Collection();

		$data->cCustomerSubscribed = \pass\PassLib::getRunningCustomers($data->eOffer);

		throw new ViewAction($data);

	}, page: 'createCollection')
	/**
	 * Tous les clients ou aucun, pour la validation : chaque souscription se construit et se vérifie avant la première
	 * écriture, un client refusé portant son erreur sous son nom. L'écriture se fait ensuite abonné par abonné, chacun
	 * dans sa transaction (`PassLib::subscribe()`) : un abonné ajouté entre-temps par un autre envoi lève sur le sien.
	 */
	->post('doCreateCollection', function($data) use($getPass) {

		$fw = new \FailWatch();

		$getPass($data);
		$data->eStructure->validateLegalInfo();

		$eOffer = $data->eOffer;

		$customers = array_values(array_unique(array_map(intval(...), POST('customers', 'array', []))));

		if($customers === []) {
			\pass\Pass::fail('customers.check');
		}

		$cPass = new \Collection();

		foreach($customers as $customerId) {

			$ePass = new \pass\Pass([
				'structure' => $data->eStructure,
				'offer' => $eOffer,
			]);

			$ePass->validate('canCreate', 'acceptCreate');

			$ePass->buildIndex(['customer'], ['customer' => [$customerId => $customerId]], $customerId);
			$ePass->build(['startAt', 'price'], $_POST, new \PropertyList('create'));

			\pass\PassLib::buildPayment($ePass, $_POST);

			$cPass[] = $ePass;

		}

		$fw->validate();

		foreach($cPass as $ePass) {
			\pass\PassLib::subscribe($ePass);
		}

		throw new RedirectAction(\structure\StructureUi::urlSellingPasses($data->eStructure).'?success=pass\\Pass::createdCollection');

	})
	// Le champ « Règlement » rendu de nouveau quand la première livraison, le prix ou le nombre d'échéances change,
	// dans le panneau d'un abonné ou dans celui de plusieurs abonnés (`collection`).
	->post('payments', function($data) use($getPass, $getFrom, $preparePayments) {

		$ePass = $getPass($data);

		$getFrom($data, $ePass);

		$starts = \pass\OfferLib::getStarts($data->eOffer, $data->ePassFrom->empty() ? NULL : $data->ePassFrom['lastDate']);

		if($data->eOffer->isCount()) {
			$start = NULL;
		} else if(in_array(POST('startAt'), $starts, TRUE)) {
			$start = POST('startAt');
		} else {
			throw new NotExpectedAction('Unknown start');
		}

		$price = $data->eOffer->isList() ? POST('price', 'float') : $data->eOffer['price'];

		$preparePayments($data, $start, max($price, 0.0), POST('payments', 'int', 1));

		$data->collection = POST('collection', 'bool');

		throw new ViewAction($data);

	});

new \pass\PassPage()
	->read('/abonnement/{id}', function($data) {

		$data->eStructure = \structure\StructureLib::getById($data->e['structure']);

		if(\pass\PassSetting::isActive($data->eStructure) === FALSE) {
			throw new NotExistsAction();
		}

		\structure\StructureLib::connectDatabase($data->eStructure);

		$data->canWrite = new \pass\Delivery(['structure' => $data->eStructure])->canWrite();

		// Ouverte depuis la liste de préparation d'une date, la fiche y ramène
		$date = (GET('origin', ['delivery']) === 'delivery') ? \pass\Delivery::GET('date', 'date') : NULL;
		$data->back = ($date === NULL) ? NULL : \pass\DeliveryUi::urlDate($data->eStructure, $date);

		$data->cPassProduct = \pass\PassLib::getProducts($data->e);
		\pass\PassLib::fillPayment($data->e);
		\pass\PassLib::fillCard($data->e);
		$data->e['cardRequested'] = \pass\PassLib::isCardRequestedToday($data->e);
		\pass\PassLib::fillInvoiceMissing($data->e);
		\pass\PassLib::fillRenew($data->e);
		\pass\PassLib::fillDepositsToCancel($data->e);

		// Résilié, la tête dit ce qui reste dû après l'avoir, et ce que le client a réglé
		$eSale = $data->e['sale'];
		$cSaleCredit = \pass\PaymentLib::getCreditNotes($eSale);
		$data->e['overpaid'] = \pass\PaymentLib::getOverpaid($data->e, $eSale, $cSaleCredit);
		$data->e['due'] = \pass\PaymentLib::getDue($data->e, $eSale);
		$data->e['paid'] = \pass\PaymentLib::getPaid($eSale, $cSaleCredit);
		\pass\PaymentLib::fillSettled($data->e, $eSale);

		// La finale que ses avoirs soldent se dit Soldée dans la rangée Règlement, avec ce qui est réglé et déduit
		$data->e['settledShown'] = \pass\PaymentLib::getFinalSettled($eSale, $cSaleCredit, $data->e['paid'], $data->e['due']);

		// La marque Soldée de la finale se date du jour qui la solde, comme sur sa facture (`settledAt`)
		if($eSale['invoice']->notEmpty()) {
			$eSale['invoice']['settledShown'] = $data->e['settledShown'];
		}

		// La rangée Règlement dit le reçu sur les échéances, puis ce que les avoirs en ont rendu au client
		$data->e['creditNotesRefunded'] = -\pass\PaymentLib::getRefundedOnCreditNotes($cSaleCredit);

		// Le rang d'une livraison se compte sans les annulées, comme sur la commande du client
		\pass\PassLib::fillDeliveries($data->e, $cSaleCredit, rankCanceled: FALSE);

		$data->cDeliveryPlanned = $data->e['cDeliveryPlanned'];

		// Réglé par la cagnotte, ce que les livraisons faites doivent encore, que le prochain crédit débitera
		$data->e['walletDue'] = $data->e['offer']->isWallet() ?
			max(0.0, round(\pass\DeliveryLib::getCumulatedByPositions($data->e, $data->e['cDeliveryDone']->getColumn('position')) - $data->e['paid'], 2)) :
			0.0;

		// Les livraisons faites ou à faire : sans aucune, toutes annulées, la fiche ne dit plus « À venir ». Réglé par la
		// cagnotte, l'abonnement ne fait débiter que celles-là
		$cDeliveryKept = $data->e['cDelivery']->find(fn(\pass\Delivery $e) => $e['status'] !== \pass\Delivery::CANCELED);

		$data->e['deliveriesKept'] = $cDeliveryKept->count();

		if($data->e['offer']->isWallet()) {
			$data->e['walletTotal'] = \pass\DeliveryLib::getCumulatedByPositions($data->e, $cDeliveryKept->getColumn('position'));
		}

		$data->calendar = \main\DesignUi::getCalendarMonths($data->e['calendar'], NULL);

		throw new ViewAction($data);

	});

// La facture d'une souscription réglée que la tâche horaire n'a pas pu émettre (`PassLib::invoiceMissing()`)
new \pass\PassPage()
	->applyElement(function($data, \pass\Pass $e) {

		if(\pass\PassSetting::isActive($e['structure']) === FALSE) {
			throw new NotExistsAction();
		}

		\structure\StructureLib::connectDatabase($e['structure'], migrate: $e->canRead());

		\pass\PassLib::fillInvoiceMissing($e);

	})
	->write('doInvoice', function($data) {

		$fw = new \FailWatch();

		\pass\PassLib::invoiceByHand($data->e);

		$fw->validate();

		throw new ReloadAction('pass', 'Pass::invoiced');

	}, validate: ['canWrite', 'acceptInvoice']);

// « Demander la carte » : un e-mail au client, avec le lien vers la page de sa carte
new \pass\PassPage()
	->applyElement(function($data, \pass\Pass $e) {

		if(\pass\PassSetting::isActive($e['structure']) === FALSE) {
			throw new NotExistsAction();
		}

		\structure\StructureLib::connectDatabase($e['structure'], migrate: $e->canRead());

		\pass\PassLib::fillCard($e);

	})
	->write('doRequestCard', function($data) {

		\pass\PassLib::requestCard($data->e);

		throw new ReloadAction('pass', 'Pass::cardRequested');

	}, validate: ['canWrite', 'acceptRequestCard']);

// « Retirer la carte » : la carte du client ne débite plus les échéances, et se retire chez le prestataire
new \pass\PassPage()
	->applyElement(function($data, \pass\Pass $e) {

		if(\pass\PassSetting::isActive($e['structure']) === FALSE) {
			throw new NotExistsAction();
		}

	})
	->write('doStopCard', function($data) {

		\pass\PassLib::stopCard($data->e);
		\pass\PassLib::forgetCard($data->e);

		throw new ReloadAction('pass', 'Pass::cardStopped');

	}, validate: ['canWrite', 'acceptStopCard']);

/**
 * Le remboursement noté au geste. Celui des acomptes d'une résiliation est daté du jour de leurs avoirs : la TVA
 * de l'acompte reste due jusqu'à lui (CGI, art. 272, 1). Celui d'un trop-perçu prend sa date entre la dernière
 * facture de la structure et aujourd'hui. La cagnotte ne rend pas un abonnement, qu'elle ne règle pas.
 * Le règlement n'est que le modèle d'un mode et d'une date : la vente ou la facture qui le porte se décide à
 * l'écriture (`PassLib::cancel()`, `PassLib::refundOverpaid()`).
 */
$buildRefund = function(\pass\Pass $e, bool $dated): \payment\Payment {

	$ePayment = new \payment\Payment([
		'structure' => $e['structure'],
		'customer' => $e['customer'],
		'source' => \payment\Payment::SALE,
		'sale' => new \selling\Sale(),
		'status' => \payment\Payment::PAID,
	]);

	$fw = new \FailWatch();

	$ePayment->build($dated ? ['method', 'paidAt'] : ['method'], $_POST);

	$fw->validate();

	if($ePayment['method']['fqn'] === \payment\MethodLib::WALLET) {
		\pass\Pass::fail('refund.wallet');
	}

	if($dated) {

		$lastDate = \selling\InvoiceLib::getLastDate($e['structure']);

		if($lastDate !== NULL and $ePayment['paidAt'] < $lastDate) {
			\pass\Pass::fail('refund.paidAt', ['date' => $lastDate]);
		}

	} else {
		$ePayment['paidAt'] = \Clock::date();
	}

	$fw->validate();

	return $ePayment;

};

// Les modes d'un remboursement noté à la main, ceux que le client de l'abonnement accepte, sans la cagnotte
$getRefundMethods = fn(\pass\Pass $e): \Collection => \payment\MethodLib::getForManualPayment($e['structure'], \selling\CustomerLib::getById($e['customer']['id']))
	->find(fn(\payment\Method $eMethod) => $eMethod['fqn'] !== \payment\MethodLib::WALLET);

/**
 * Ouvert par son adresse, un panneau est la page entière, sans fiche dessous, et le rechargement qui suit son geste
 * redemanderait son adresse, que le geste vient de fermer. La page entière seule pose donc l'origine, que le
 * formulaire poste, et le geste qui la reçoit mène à la fiche avec son succès. Depuis la fiche, le panneau ne poste
 * rien et la fiche se recharge.
 */
$getOrigin = fn(): string => (Route::getRequestedWith() === 'ajax') ? '' : 'pass';

$leave = function(\pass\Pass $ePass, string $success): never {

	if(POST('origin') === 'pass') {
		throw new RedirectAction(\pass\PassUi::url($ePass).'?success=pass\\'.$success, httpStatus: 'HTTP/1.1 302 Found');
	}

	throw new ReloadAction('pass', $success);

};

// Rouvert sur l'état que son geste produit, par le rechargement ou par son adresse, le panneau mène à la fiche
$toPass = fn(\pass\Pass $ePass) => throw new RedirectAction(\pass\PassUi::url($ePass), httpStatus: 'HTTP/1.1 302 Found');

// « Résilier », « Rembourser le trop-perçu » et « Annuler un règlement »
new \pass\PassPage()
	->applyElement(function($data, \pass\Pass $e) {

		if(\pass\PassSetting::isActive($e['structure']) === FALSE) {
			throw new NotExistsAction();
		}

		\structure\StructureLib::connectDatabase($e['structure'], migrate: $e->canRead());

		\pass\PaymentLib::fill($e);
		\pass\PassLib::fillCancel($e);
		\pass\PassLib::fillDepositsToCancel($e);

		$eSale = \selling\SaleLib::getById($e['sale']['id']);

		$e['overpaid'] = \pass\PaymentLib::getOverpaid($e, $eSale);

	})
	->read('cancel', function($data) use($getRefundMethods, $getOrigin, $toPass) {

		// Résilié, l'abonnement mène à sa fiche ; sans livraison à venir, le panneau garde son refus
		if($data->e['canceledAt'] !== NULL) {
			$toPass($data->e);
		}

		$data->e->validate('acceptCancel');

		$data->origin = $getOrigin();
		$data->cMethod = ($data->e['refunded'] > 0.0) ? $getRefundMethods($data->e) : new \Collection();

		throw new ViewAction($data);

	}, validate: ['canWrite'])
	->write('doCancel', function($data) use($buildRefund, $leave) {

		$fw = new \FailWatch();

		// Un second envoi du panneau trouve l'abonnement déjà résilié : le refus passe par la chaîne d'erreur
		if($data->e->acceptCancel() === FALSE) {
			\pass\Pass::fail('cancel');
			$fw->validate();
		}

		$data->e->build(['canceledReason'], $_POST);

		$fw->validate();

		$data->e['cancelEnd'] = POST('end', 'int');

		// Les acomptes ne se rendent que sur une résiliation sans livraison prise (`PassLib::getCancelEffects()`)
		$cDeliveryEnd = $data->e['cCancelEnd'];

		$refunded = (
			$data->e['refunded'] > 0.0 and
			$cDeliveryEnd->offsetExists($data->e['cancelEnd']) and
			$cDeliveryEnd[$data->e['cancelEnd']]['effects']['taken'] === FALSE
		);

		$ePayment = $refunded ? $buildRefund($data->e, dated: FALSE) : new \payment\Payment();

		// Le refus dit sa raison (`PassLib::cancel()`)
		if(\pass\PassLib::cancel($data->e, $ePayment) === FALSE) {
			$fw->validate();
		}

		$leave($data->e, 'Pass::canceled');

	}, validate: ['canWrite'])
	->read('refund', function($data) use($getRefundMethods, $getOrigin, $toPass) {

		// Sans trop-perçu, il n'y a plus rien à rembourser, et c'est l'état que laisse le remboursement
		if($data->e->acceptRefund() === FALSE) {
			$toPass($data->e);
		}

		$data->origin = $getOrigin();
		$data->cMethod = $getRefundMethods($data->e);

		throw new ViewAction($data);

	}, validate: ['canWrite'])
	->write('doRefund', function($data) use($buildRefund, $leave) {

		$fw = new \FailWatch();

		// Comme pour « Résilier », un second envoi finit dans la chaîne d'erreur
		if($data->e->acceptRefund() === FALSE) {
			\pass\Pass::fail('refund');
			$fw->validate();
		}

		if(\pass\PassLib::refundOverpaid($data->e, $buildRefund($data->e, dated: TRUE)) === FALSE) {
			$fw->validate();
		}

		$leave($data->e, 'Pass::refunded');

	}, validate: ['canWrite'])
	->read('cancelPayment', function($data) use($getOrigin, $toPass) {

		// Plus aucun acompte à annuler, c'est l'état que laisse l'annulation du dernier
		if($data->e->acceptCancelPayment() === FALSE) {
			$toPass($data->e);
		}

		$data->origin = $getOrigin();

		throw new ViewAction($data);

	}, validate: ['canWrite'])
	->write('doCancelPayment', function($data) use($leave) {

		$fw = new \FailWatch();

		// Le règlement se cherche parmi les acomptes de l'abonnement, qui bornent ce qui est posté. Comme pour « Résilier »,
		// un second envoi, ou le règlement d'un autre abonnement, finit dans la chaîne d'erreur
		$ePayment = new \payment\Payment(['id' => POST('payment', 'int')]);

		if(
			$data->e->acceptCancelPayment() === FALSE or
			$data->e['cInvoiceDepositCancel']->offsetExists($ePayment['id']) === FALSE
		) {
			\pass\Pass::fail('cancelPayment');
			$fw->validate();
		}

		// Le motif est validé par l'avoir qui le porte (`\selling\InvoiceLib::createDepositCreditNote()`)
		if(\pass\PassLib::cancelPayment($data->e, $ePayment, POST('comment')) === FALSE) {
			$fw->validate();
		}

		$leave($data->e, 'Pass::paymentCanceled');

	}, validate: ['canWrite']);
?>
