<?php
/**
 * Les gestes d'une livraison et la liste de préparation d'une date. Chaque écriture passe par `DeliveryLib`, seul
 * chemin qui fait entrer une vente d'abonnement dans Livré ou l'en fait sortir.
 */
$getDate = function($data, bool $validate = TRUE): void {

	$data->eStructure = \structure\StructureLib::getById(INPUT('structure'));

	// La route distante de la feuille n'a personne de connecté : l'action qui a signé son adresse a lu le droit
	if($validate) {
		$data->eStructure->validate('canWriteSelling');
	}

	if(\pass\PassSetting::isActive($data->eStructure) === FALSE) {
		throw new NotExistsAction();
	}

	\structure\StructureLib::connectDatabase($data->eStructure, migrate: $validate);

	$data->date = \pass\Delivery::INPUT('date', 'date');

	if($data->date === NULL) {
		throw new NotExpectedAction('Missing date');
	}

};

/**
 * Les offres dont « Fermer la date » de la liste de préparation ferme la date : celles à dates qui y livrent. Elles
 * se lisent sur les livraisons, qui portent aussi celles d'une offre archivée dont les abonnés sont encore livrés.
 */
$getOffersByDate = function(\Collection $cDelivery): \Collection {

	$cOffer = new \Collection();

	foreach($cDelivery as $eDelivery) {

		$eOffer = $eDelivery['pass']['offer'];

		if($eOffer->isCount() === FALSE) {
			$cOffer[$eOffer['id']] = $eOffer;
		}

	}

	return $cOffer;

};

/**
 * Les offres `$cOffer` qui peuvent fermer `$date`, puis celles qui ne le peuvent pas, rangées par nom pour le
 * panneau : archivée, ou sans date à venir où reporter ses livraisons. Une offre qui a déjà fermé la date n'est dans
 * aucune des deux, la liste la montrant par son bloc « Rouvrir ».
 *
 * @return array{0: \Collection, 1: \Collection}
 */
$splitClosable = function(\Collection $cOffer, string $date): array {

	$cOfferClosable = new \Collection();
	$cOfferRefused = new \Collection();

	foreach($cOffer as $eOffer) {

		if($eOffer->isClosedDate($date)) {
			continue;
		}

		if(
			$eOffer->assertCloseDate() and
			array_key_exists($date, \pass\OfferLib::getClosable($eOffer))
		) {
			$cOfferClosable[$eOffer['id']] = $eOffer;
		} else {
			$cOfferRefused[$eOffer['id']] = $eOffer;
		}

	}

	$cOfferRefused->sort(['name' => SORT_ASC]);

	return [$cOfferClosable, $cOfferRefused];

};

// Le refus d'une date dont aucune offre `$cOffer` ne peut fermer : déjà fermée par l'une d'elles, ou sans date où passer
$failNotClosable = function(\Collection $cOffer, string $date): void {

	if($cOffer->find(fn(\pass\Offer $e) => $e->isClosedDate($date))->notEmpty()) {
		\pass\Offer::fail('closedDates.closed');
	} else {
		\pass\Offer::fail('closedDates.next', ['date' => $date]);
	}

};

new Page()
	->get('date', function($data) use($getDate, $getOffersByDate, $splitClosable) {

		$getDate($data);

		$cDeliveryDate = \pass\DeliveryLib::getByDate($data->eStructure, $data->date);

		// Comme la feuille de distribution (`getPdf`) : les produits dans l'ordre des livraisons, les clients rangés, les livraisons d'un même client à la suite
		$data->products = \pass\DeliveryLib::getSummary($cDeliveryDate);
		$data->cDelivery = \pass\DeliveryLib::groupByCustomer($cDeliveryDate)->linearize(FALSE);
		$data->creatable = $data->cDelivery->find(fn(\pass\Delivery $e) => $e->acceptCreateSale())->count();
		$data->due = \pass\DeliveryLib::isDue($data->date);

		// « Remettre à livrer » ne se montre que sur une livraison où le geste est ouvert (`Delivery::acceptUndo()`). Chaque
		// livraison lit son abonnement dans sa propre copie, et un abonnement peut avoir plusieurs livraisons à la même date :
		// chacune reprend l'abonnement que la lecture groupée a rempli.
		$cPass = $data->cDelivery->getColumnCollection('pass', 'pass');
		\pass\PassLib::fillRenewedByPasses($cPass);

		// Le reste dû de chaque abonné, comme sur la console (`PaymentLib::fillLate()`), que porte la première de ses
		// livraisons du jour (`owedShown`) : un abonné livré deux fois ne doit pas deux fois
		\pass\PaymentLib::fillLate(new Collection([$cPass]));

		$passIdsOwed = [];

		foreach($data->cDelivery as $eDelivery) {

			$eDelivery['pass'] = $cPass[$eDelivery['pass']['id']];
			$eDelivery['owedShown'] = (
				$eDelivery['pass']['owed'] > 0.0 and
				in_array($eDelivery['pass']['id'], $passIdsOwed, TRUE) === FALSE
			);

			if($eDelivery['owedShown']) {
				$passIdsOwed[] = $eDelivery['pass']['id'];
			}

		}

		$data->owed = count($passIdsOwed);

		// La saisie de la recherche, que `PassSearch` garde dans l'adresse du calque pour qu'un rechargement la rende
		$data->search = GET('search', default: '');

		// « Fermer la date » est là dès qu'une offre du jour peut la fermer, le panneau nommant les autres
		[$cOfferClosable] = $splitClosable($getOffersByDate($data->cDelivery), $data->date);
		$data->closable = $cOfferClosable->notEmpty();

		// Chaque offre qui a fermé la date porte où sont parties ses livraisons, pour la confirmation de « Rouvrir »
		$data->cOfferClosed = \pass\OfferLib::getByStructure($data->eStructure)->find(fn(\pass\Offer $e) => $e->isClosedDate($data->date));
		$reopenDates = \pass\DeliveryLib::getReopenDates($data->eStructure, $data->cOfferClosed, $data->date);

		foreach($data->cOfferClosed as $eOffer) {
			$eOffer['reopenDates'] = $reopenDates[$eOffer['id']];
		}

		throw new ViewAction($data);

	})
	->get('closeDate', function($data) use($getOffersByDate, $splitClosable, $failNotClosable) {

		$data->eStructure = \structure\StructureLib::getById(INPUT('structure'));
		$data->eStructure->validate('canWriteSelling');

		if(\pass\PassSetting::isActive($data->eStructure) === FALSE) {
			throw new NotExistsAction();
		}

		\structure\StructureLib::connectDatabase($data->eStructure);

		$data->date = \pass\Delivery::INPUT('date', 'date');
		$data->eOffer = \pass\OfferLib::getById(INPUT('offer'));
		$data->cOfferRefused = new \Collection();

		// Depuis la console, l'offre choisit la date, la première qu'elle peut fermer à partir d'aujourd'hui sans date postée
		if($data->eOffer->notEmpty()) {

			$data->eOffer->validateProperty('structure', $data->eStructure);
			$data->eOffer->validate('canCloseDate', 'acceptCloseDate');

			$data->closableDates = \pass\OfferLib::getClosable($data->eOffer);

			if(
				$data->date === NULL or
				array_key_exists($data->date, $data->closableDates) === FALSE
			) {
				$data->date = array_find(array_keys($data->closableDates), fn(string $date) => $date >= \Clock::date()) ?? array_key_first($data->closableDates);
			}

			$data->cOffer = new \Collection([$data->eOffer['id'] => $data->eOffer]);
			$cDeliveryDate = ($data->date === NULL) ? new \Collection() : \pass\DeliveryLib::getByDate($data->eStructure, $data->date);

		} else {

			if($data->date === NULL) {
				throw new NotExpectedAction('Missing date');
			}

			$data->closableDates = [];

			$cDeliveryDate = \pass\DeliveryLib::getByDate($data->eStructure, $data->date);
			$cOfferDate = $getOffersByDate($cDeliveryDate);

			[$data->cOffer, $data->cOfferRefused] = $splitClosable($cOfferDate, $data->date);

			// Une liste de préparation restée ouverte pendant qu'une autre page fermait la date rend l'alerte de « Fermer la date »
			if($data->cOffer->empty()) {

				$fw = new \FailWatch();

				// Une date dont toutes les livraisons sont parties n'a plus d'offre qui y livre : les offres de la structure disent si elle est fermée
				$failNotClosable($cOfferDate->empty() ? \pass\OfferLib::getByStructure($data->eStructure) : $cOfferDate, $data->date);

				$fw->validate();

			}

		}

		if($data->date === NULL) {
			$data->late = FALSE;
			$data->cDelivery = new \Collection();
		} else {
			$data->late = \pass\DeliveryLib::isLate($data->date);
			$data->cDelivery = \pass\DeliveryLib::getCloseReport($cDeliveryDate, $data->cOffer, $data->date);
		}

		throw new ViewAction($data);

	})
	->post('doCloseDate', function($data) use($getDate, $getOffersByDate, $splitClosable, $failNotClosable) {

		$getDate($data);

		$eOffer = \pass\OfferLib::getById(POST('offer'));

		if($eOffer->notEmpty()) {
			$eOffer->validateProperty('structure', $data->eStructure);
			$cOffer = new \Collection([$eOffer['id'] => $eOffer]);
		} else {
			$cOffer = $getOffersByDate(\pass\DeliveryLib::getByDate($data->eStructure, $data->date));
		}

		// Depuis la liste, la date se ferme pour les offres qui le peuvent, les autres gardant leurs livraisons
		[$cOfferClosable] = $splitClosable($cOffer, $data->date);

		$fw = new \FailWatch();

		// Un second envoi, ou un panneau resté ouvert pendant qu'une autre page fermait la date, rend une alerte et n'écrit rien
		if($cOfferClosable->empty()) {
			$failNotClosable($cOffer->empty() ? \pass\OfferLib::getByStructure($data->eStructure) : $cOffer, $data->date);
		} else {
			\pass\DeliveryLib::closeDate($cOfferClosable, $data->date);
		}

		$fw->validate();

		throw new ReloadAction('pass', 'Delivery::dateClosed', ['date' => $data->date]);

	})
	/**
	 * La feuille de distribution, fabriquée comme celle d'une AMAP (`amap/page/sheet.p.php`) : Puppeteer lit la route
	 * distante, dont l'adresse signée dit si le téléphone des clients s'imprime.
	 */
	->get('pdf', function($data) use($getDate) {

		$getDate($data);

		$filename = \pass\DeliveryUi::getPdfFilename($data->date);
		$content = \main\PdfLib::build(\pass\DeliveryUi::getPdfUrl($data->eStructure, $data->date), $filename, footer: \main\PdfUi::getPagingFooter());

		if($content === NULL) {
			throw new NotExistsAction();
		}

		throw new PdfAction($content, $filename);

	})
	// Clé distante `selling`, celle que `PdfLib::build()` signe : la signature couvre `phone`, que l'action `pdf` a posé
	->remote('getPdf', 'selling', function($data) use($getDate) {

		$getDate($data, FALSE);

		$cDelivery = \pass\DeliveryLib::getByDate($data->eStructure, $data->date);
		\pass\PaymentLib::fillSettledByPasses($cDelivery->getColumnCollection('pass'));

		$data->ccDelivery = \pass\DeliveryLib::groupByCustomer($cDelivery);
		$data->deliveries = $cDelivery->count();
		$data->unpaid = count(array_unique($cDelivery->find(fn(\pass\Delivery $e) => $e['pass']['isSettled'] === FALSE)->getColumnCollection('pass')->getIds()));
		$data->products = \pass\DeliveryLib::getSummary($cDelivery);
		$data->cOfferClosed = \pass\OfferLib::getByStructure($data->eStructure)->find(fn(\pass\Offer $e) => $e->isClosedDate($data->date));
		$data->phone = GET('phone', 'bool');

		throw new ViewAction($data);

	})
	// La garde de tous les exports CSV du dépôt (`amap/page/csv.p.php`), le fichier portant le contact des clients
	->get('csv', function($data) use($getDate) {

		$getDate($data);
		$data->eStructure->validate('canPersonalData');

		$cDelivery = \pass\DeliveryLib::getByDate($data->eStructure, $data->date);
		\pass\PaymentLib::fillSettledByPasses($cDelivery->getColumnCollection('pass'));

		$ccDelivery = \pass\DeliveryLib::groupByCustomer($cDelivery);

		throw new CsvAction(new \pass\DeliveryUi()->getExport($ccDelivery, $data->date), 'livraisons-'.$data->date.'.csv');

	})
	->post('doReopenDate', function($data) use($getDate) {

		$getDate($data);

		$eOffer = \pass\OfferLib::getById(POST('offer'));
		$eOffer->validateProperty('structure', $data->eStructure);
		$eOffer->validate('canCloseDate');

		$fw = new \FailWatch();

		if(\pass\DeliveryLib::reopenDate($eOffer, $data->date) === FALSE) {
			\pass\Offer::fail('closedDates.reopen');
		}

		$fw->validate();

		throw new ReloadAction('pass', 'Delivery::dateReopened', ['date' => $data->date]);

	})
	->get('createSales', function($data) use($getDate) {

		$getDate($data);

		$cDeliveryDate = \pass\DeliveryLib::getByDate($data->eStructure, $data->date);

		// Le panneau liste par offre les livraisons dont la vente est à créer, et replie les autres lignes de la date sous leur motif
		$data->cDelivery = \pass\DeliveryLib::sortByOffer($cDeliveryDate->find(fn(\pass\Delivery $e) => $e->acceptCreateSale()));
		$data->cDeliveryOther = \pass\DeliveryLib::sortByOffer($cDeliveryDate->find(fn(\pass\Delivery $e) => $e->acceptCreateSale() === FALSE));

		\pass\DeliveryLib::fillAmounts($data->cDelivery);

		throw new ViewAction($data);

	})
	->post('doCreateSales', function($data) use($getDate) {

		$getDate($data);

		\pass\DeliveryLib::createSales($data->eStructure, $data->date);

		throw new ReloadAction('pass', 'Delivery::salesCreated');

	})
	->post('doDoneCollection', function($data) use($getDate) {

		$getDate($data);

		// Une livraison se marque livrée à partir de sa date
		if(\pass\DeliveryLib::isDue($data->date) === FALSE) {
			$fw = new \FailWatch();
			\pass\Delivery::fail('future');
			$fw->validate();
		}

		$cDelivery = \pass\DeliveryLib::getByDate($data->eStructure, $data->date)->find(fn(\pass\Delivery $e) => $e->acceptDone());

		foreach($cDelivery as $eDelivery) {
			\pass\DeliveryLib::done($eDelivery);
		}

		throw new ViewAction($data);

	});

// Les gestes « Livré » et « Confirmé » du menu d'état d'une vente d'abonnement, qui passent par sa livraison.
$getBySale = function($data): \pass\Delivery {

	$eDelivery = \pass\DeliveryLib::getBySale(\selling\SaleLib::getById(INPUT('sale', 'int')));

	if($eDelivery->empty()) {
		throw new NotExistsAction('pass\Delivery');
	}

	if(\pass\PassSetting::isActive($eDelivery['structure']) === FALSE) {
		throw new NotExistsAction();
	}

	\structure\StructureLib::connectDatabase($eDelivery['structure'], migrate: $eDelivery->canRead());

	$eDelivery['pass'] = \pass\PassLib::getById($eDelivery['pass']['id'], \pass\Pass::getSelection());
	\pass\PassLib::fillRenew($eDelivery['pass']);

	return $eDelivery;

};

new Page()
	->post('doDoneSale', function($data) use($getBySale) {

		$fw = new \FailWatch();

		$eDelivery = $getBySale($data);
		$eDelivery->validate('canWrite');

		// La liste des ventes offre « Livré » sans lire l'exercice de la livraison : le refus le dit ici
		if($eDelivery->isFrozen()) {
			\pass\Delivery::fail('frozen');
			$fw->validate();
		}

		// Ni la date de sa livraison : une livraison se marque livrée à partir de sa date
		if(
			$eDelivery['date'] !== NULL and
			\pass\DeliveryLib::isDue($eDelivery['date']) === FALSE
		) {
			\pass\Delivery::fail('future');
			$fw->validate();
		}

		$eDelivery->validate('acceptDone');

		if(\pass\DeliveryLib::done($eDelivery) === FALSE) {
			\pass\Delivery::fail('done');
			$fw->validate();
		}

		throw new ReloadAction('pass', 'Delivery::done');

	})
	->get('undoSale', function($data) use($getBySale) {

		$data->e = $getBySale($data);
		$data->e->validate('canWrite');

		// La liste des ventes offre « Confirmé » sans lire la livraison : le refus le dit ici, avec ce qui le lève
		$fw = new \FailWatch();

		if($data->e->isFrozen()) {
			\pass\Delivery::fail('frozen');
		} else if($data->e['pass']['customer']->isPro()) {
			\pass\Delivery::fail('pro');
		} else if($data->e->acceptUndoWallet() === FALSE) {
			\pass\Delivery::fail('undo.wallet');
		}

		$fw->validate();

		$data->e->validate('acceptUndo');

		throw new ViewAction($data, ':undo');

	});

new \pass\DeliveryPage()
	->applyElement(function($data, \pass\Delivery $e) {

		if(\pass\PassSetting::isActive($e['structure']) === FALSE) {
			throw new NotExistsAction();
		}

		\structure\StructureLib::connectDatabase($e['structure'], migrate: $e->canRead());

		$e['pass'] = \pass\PassLib::getById($e['pass']['id'], \pass\Pass::getSelection());
		\pass\PassLib::fillRenew($e['pass']);

	})
	->write('doDone', function($data) {

		$fw = new \FailWatch();

		// L'écran n'offre « Marquer livrée » qu'à partir de la date, et une offre à la demande n'en a pas avant le geste
		if(
			$data->e['date'] !== NULL and
			\pass\DeliveryLib::isDue($data->e['date']) === FALSE
		) {
			\pass\Delivery::fail('future');
			$fw->validate();
		}

		// Rejouable : une livraison déjà faite, par un second clic ou un autre onglet, recharge l'écran sans rien écrire.
		// Le refus se choisit sur l'état relu après le verrou
		if(\pass\DeliveryLib::doneOnce($data->e) === FALSE) {
			\pass\Delivery::fail($data->e['status'] === \pass\Delivery::CANCELED ? 'doneCanceled' : 'frozen');
			$fw->validate();
		}

		throw new ViewAction($data);

	}, validate: ['canWrite'])
	->read('undo', function($data) {

		// La cagnotte désactivée ferme le geste sans le dire : le refus dit comment le rouvrir
		$data->e->validate('acceptUndoWallet', onFail: fn() => throw new FailAction('pass\Delivery::undo.wallet'));
		$data->e->validate('acceptUndo');

		// En cagnotte, la part de la livraison revient à la cagnotte (`DeliveryLib::undo()`) : ce qu'elle a réglé au-delà
		// des autres livraisons faites
		$ePass = $data->e['pass'];

		if($ePass['offer']->isWallet()) {

			$cDeliveryDoneOther = \pass\DeliveryLib::getByPass($ePass)->find(fn(\pass\Delivery $e) => (
				$e['status'] === \pass\Delivery::DONE and
				$e->is($data->e) === FALSE
			));

			$ePass['walletRefunded'] = \pass\PassLib::getWalletOverpaid($ePass, $cDeliveryDoneOther->getColumn('position'), \pass\PaymentLib::getPaid($ePass['sale']));

		}

		throw new ViewAction($data);

	}, validate: ['canWrite'])
	->write('doUndo', function($data) {

		// La cagnotte désactivée ferme le geste sans le dire : le refus dit comment le rouvrir
		$data->e->validate('acceptUndoWallet', onFail: fn() => throw new FailAction('pass\Delivery::undo.wallet'));
		$data->e->validate('acceptUndo');

		$fw = new \FailWatch();

		if(\pass\DeliveryLib::undo($data->e) === FALSE) {
			if($data->e->isFrozen()) {
				\pass\Delivery::fail('frozen');
			} else if($data->e->acceptUndoWallet() === FALSE) {
				\pass\Delivery::fail('undo.wallet');
			} else {
				\pass\Delivery::fail('undo');
			}

			$fw->validate();
		}

		throw new ViewAction($data);

	}, validate: ['canWrite'])
	/**
	 * L'état se juge dans le corps : rouvert sur une livraison annulée, par le rechargement qui suit l'annulation en
	 * page entière ou par son adresse, le panneau mène à la fiche de l'abonnement. Tout autre état fermé garde son
	 * refus. La page entière seule pose l'origine, comme les panneaux de `pass.p.php`.
	 */
	->read('cancel', function($data) {

		if($data->e['status'] === \pass\Delivery::CANCELED) {
			throw new RedirectAction(\pass\PassUi::url($data->e['pass']), httpStatus: 'HTTP/1.1 302 Found');
		}

		$data->e->validate('acceptCancel');

		$data->origin = (Route::getRequestedWith() === 'ajax') ? '' : 'pass';

		// Chaque livraison annulable dit son avoir : le panneau montre celui de la livraison choisie, qui est l'élément posté
		$ePass = $data->e['pass'];
		$ePass['cPassProduct'] = \pass\PassLib::getProducts($ePass);

		// Le panneau nomme la livraison comme la fiche, sans compter les annulées
		$cDeliveryAll = \pass\DeliveryLib::getByPass($ePass, canceled: TRUE, rankCanceled: FALSE);

		$data->planned = $cDeliveryAll->find(fn(\pass\Delivery $e) => $e['status'] === \pass\Delivery::PLANNED)->count();
		$data->done = $cDeliveryAll->find(fn(\pass\Delivery $e) => $e['status'] === \pass\Delivery::DONE)->count();
		$data->cDelivery = $cDeliveryAll->find(fn(\pass\Delivery $e) => $e->acceptCancel());

		// Réglé par la cagnotte, l'abonnement n'a pas d'avoir (`DeliveryLib::cancel()`), et la cagnotte récupère ce
		// qu'elle a réglé au-delà des livraisons faites (`PassLib::refundWallet()`)
		if($ePass['offer']->isWallet()) {
			$ePass['walletRefunded'] = \pass\PassLib::getWalletOverpaid(
				$ePass,
				$cDeliveryAll->find(fn(\pass\Delivery $e) => $e['status'] === \pass\Delivery::DONE)->getColumn('position'),
				\pass\PaymentLib::getPaid($ePass['sale'])
			);
		} else {
			\pass\DeliveryLib::fillRefunds($data->cDelivery);
		}

		throw new ViewAction($data);

	}, validate: ['canManage'])
	->write('doCancel', function($data) {

		$fw = new \FailWatch();

		// Le refus se relit sous le verrou (`DeliveryLib::cancel()`) : un second envoi du panneau finit ici, dans la
		// chaîne d'erreur
		if(
			$data->e->acceptCancel() === FALSE or
			\pass\DeliveryLib::cancel($data->e) === FALSE
		) {
			\pass\Delivery::fail($data->e->isFrozen() ? 'frozen' : 'cancel');
			$fw->validate();
		}

		// Réglée par la cagnotte, la livraison s'annule sans avoir (`DeliveryLib::cancel()`)
		$success = $data->e['pass']['offer']->isWallet() ? 'Delivery::canceledWallet' : 'Delivery::canceled';

		// Sans origine postée, le panneau se recharge sur la fiche qu'il recouvre. La page entière en poste une :
		// recharger son adresse rouvrirait l'annulation fermée.
		if(POST('origin') === 'pass') {
			throw new RedirectAction(\pass\PassUi::url($data->e['pass']).'?success=pass\\'.$success, httpStatus: 'HTTP/1.1 302 Found');
		}

		throw new ReloadAction('pass', $success);

	}, validate: ['canManage'])
	->read('move', function($data) {

		// Chaque livraison à faire porte ses dates : le panneau montre celles de la livraison choisie, qui est l'élément posté.
		$cDeliveryAll = \pass\DeliveryLib::getByPass($data->e['pass']);

		$data->takenDates = $cDeliveryAll->getColumn('date');
		$data->cDelivery = $cDeliveryAll->find(fn(\pass\Delivery $e) => $e->acceptMove());

		foreach($data->cDelivery as $eDelivery) {
			$eDelivery['pass'] = $data->e['pass'];
			$eDelivery['moveDates'] = \pass\DeliveryLib::getMoveDates($eDelivery);
		}

		throw new ViewAction($data);

	}, validate: ['canWrite', 'acceptMove'])
	->write('doMove', function($data) {

		$fw = new \FailWatch();

		$data->e->build(['date'], $_POST);

		$fw->validate();

		if(\pass\DeliveryLib::move($data->e) === FALSE) {
			\pass\Delivery::fail('move');
			$fw->validate();
		}

		throw new ReloadAction('pass', 'Delivery::moved');

	}, validate: ['canWrite', 'acceptMove'])
	// La date corrigée change le rang des livraisons faites et la date de la vente : la fiche se recharge entière
	->write('doUpdateDate', function($data) {

		$fw = new \FailWatch();

		$data->e->build(['date'], $_POST);

		$fw->validate();

		if(\pass\DeliveryLib::updateDate($data->e) === FALSE) {
			\pass\Delivery::fail('updateDate');
			$fw->validate();
		}

		throw new ReloadAction('pass', 'Delivery::dateUpdated');

	}, validate: ['canWrite', 'acceptUpdateDate']);
?>
