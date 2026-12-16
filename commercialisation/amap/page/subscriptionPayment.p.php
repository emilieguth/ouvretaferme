<?php
/**
 * La page Cagnottes du bureau (menu « Les paniers » : `canManage()` sur la structure AMAP) : les
 * cagnottes des adhérents chez chaque producteur du collectif dont un contrat se règle par la
 * cagnotte (`WalletLib::getProducersByAmap()`), dans le tableau Cagnotte de l'onglet Règlements du
 * producteur (`SubscriptionPaymentLib::getModesByProducer()`). Le bureau les crédite d'un chèque reçu
 * par le geste du producteur (`page/wallet.p.php`). Ce qui se règle au producteur, à la distribution ou sur
 * facture, n'y paraît pas, et les cotisations à régler sont sur la liste des adhérents.
 */

new \structure\StructurePage()
	->applyElement(fn($data, \structure\Structure $e) => \structure\StructureLib::connectDatabase($e, migrate: $e->canRead()))
	->read('/ferme/{id}/cagnottes-adherents', function($data) {

		$data->eStructure = $data->e;
		$data->help = \amap\StartLib::hasHelp($data->eStructure);

		$data->retired = GET('retired', 'bool');

		$cProducer = \amap\WalletLib::getProducersByAmap($data->eStructure);

		$data->counts = \amap\WalletLib::countByRetired($cProducer);
		$data->cProducer = \amap\WalletLib::applyRetired($cProducer, $data->retired);

		foreach($data->cProducer as $eProducer) {
			$eProducer['modes'] = \amap\SubscriptionPaymentLib::getModesByProducer($eProducer, TRUE);
		}

		throw new AmapAction($data);

	}, validate: ['canManage', 'isAmap']);

/**
 * La page d'une échéance, pour noter réglées celles de sa date que le producteur a reçues hors de
 * Ouvretaferme. La date de l'adresse se lit par son type, puis parmi les échéances du rattachement
 * (`SubscriptionPaymentLib::getByDate()`) : une date qu'aucune ne porte rend 404, comme un autre
 * rattachement. Le menu « Voir une échéance » mène aux autres dates.
 */
new \structure\StructurePage()
	->applyElement(fn($data, \structure\Structure $e) => \structure\StructureLib::connectDatabase($e, migrate: $e->canRead()))
	->read('/ferme/{id}/amap/{amap}/reglements/echeances/{date}', function($data) {

		$data->eStructure = $data->e;

		\amap\ProducerLib::validateSpace($data->eStructure, GET('amap', '?int'));

		$data->cProducer = \amap\ProducerLib::getMemorizedByProducer($data->eStructure);
		$data->eProducer = $data->cProducer->get(GET('amap'), new \amap\Producer())->validate();

		$data->canCreateAmap = $data->eUserOnline->acceptCreateAmap();
		$data->help = \amap\StartLib::hasHelp($data->eProducer['amap']);

		// Le compteur de l'onglet Contrats de la tête (`HeaderUi::getAmapTabs()`).
		\amap\ContractLib::fillCurrentByProducer($data->eProducer);

		$data->date = \amap\SubscriptionPayment::GET('date', 'dueAt', fn() => throw new NotExistsAction());

		$cSubscriptionPayment = \amap\SubscriptionPaymentLib::getByDate($data->eProducer, $data->date, withPostponed: TRUE);

		if($cSubscriptionPayment->empty()) {
			throw new NotExistsAction();
		}

		// Le filtre ne garde que les échéances d'un moyen, celui de leur règlement ou celui qu'elles attendent.
		[$data->cMethod, $data->eMethod, $data->cSubscriptionPayment] = \amap\SubscriptionPaymentLib::filterByMethod($data->eProducer, $cSubscriptionPayment, GET('method', '?int'));
		$data->count = $cSubscriptionPayment->count();

		\amap\SubscriptionPaymentLib::fillPostponeAtByDate($data->cSubscriptionPayment);

		$data->figures = \amap\SubscriptionPaymentLib::getDateFigures($data->cSubscriptionPayment, $data->date);
		$data->dates = \amap\SubscriptionPaymentLib::getDatesByProducer($data->eProducer);

		// Une date dont toutes les échéances sont reportées ailleurs n'est plus une date d'échéance.
		if(array_key_exists($data->date, $data->dates) === FALSE) {
			throw new NotExistsAction();
		}

		throw new ViewAction($data);

	}, validate: ['canSelling']);

/**
 * L'historique des règlements d'un adhérent, depuis sa ligne de l'onglet Règlements du producteur ou
 * de la page Cagnottes du bureau (`Producer::canReadPayments()`). L'adhérent se lit parmi ceux du
 * rattachement (`PaymentHistoryLib::getCustomer()`) : une fiche d'un autre producteur rend 404.
 * Au bureau (`origin=amap`), ou pour qui n'est pas dans l'équipe du producteur, le panneau se réduit
 * à la cagnotte : l'origine ne peut que retirer des lignes, jamais en ouvrir.
 */
new \amap\ProducerPage()
	->getElement(fn($data) => \amap\ProducerLib::readByElement('amap\\Producer', INPUT('id', '?int')))
	->read('history', function($data) {

		$forCollective = (GET('origin') === 'amap' or $data->e['producer']->canSelling() === FALSE);

		\amap\WalletLib::fillByProducer($data->e);

		$data->eCustomer = \amap\PaymentHistoryLib::getCustomer($data->e, GET('customer', '?int'), $forCollective)->validate();
		$data->history = \amap\PaymentHistoryLib::getByCustomer($data->e, $data->eCustomer, $forCollective);

		throw new ViewAction($data);

	}, validate: ['canReadPayments']);

/**
 * Le pointage imprimé d'une échéance, fabriqué comme la feuille de distribution (`page/sheet.p.php`) :
 * Puppeteer lit la route distante, qui relit le rattachement et la date depuis l'adresse et prépare
 * la même lecture que la page de l'échéance, son filtre par moyen compris. Le rattachement se relit parmi ceux de sa ferme
 * (`ProducerLib::getMemorizedByProducer()`), comme sur la page : un rattachement que sa ferme ne garde
 * plus n'a pas de document.
 */
$readPointage = function($data): void {

	$data->eProducer = \amap\ProducerLib::getMemorizedByProducer($data->e['producer'])->get($data->e['id'], new \amap\Producer())->validate();

	$data->date = \amap\SubscriptionPayment::GET('date', 'dueAt', fn() => throw new NotExistsAction());

	$cSubscriptionPayment = \amap\SubscriptionPaymentLib::getByDate($data->eProducer, $data->date);

	if($cSubscriptionPayment->empty()) {
		throw new NotExistsAction();
	}

	// Le filtre de la page : un moyen que la date ne connait pas est ignoré, et le pointage liste toute l'échéance.
	[, $data->eMethod, $data->cSubscriptionPayment] = \amap\SubscriptionPaymentLib::filterByMethod($data->eProducer, $cSubscriptionPayment, GET('method', '?int'));

};

new \amap\ProducerPage()
	->getElement(fn($data) => \amap\ProducerLib::readByElement('amap\\Producer', INPUT('id', '?int'), remote: TRUE))
	// `canReadPayments` ouvre aussi le bureau, qui ne voit des règlements que la cagnotte : le
	// pointage des échéances reste à l'équipe commerciale du producteur.
	->read('pdf', function($data) use($readPointage) {

		if($data->e['producer']->canSelling() === FALSE) {
			throw new NotAllowedAction();
		}

		$readPointage($data);

		$filename = \amap\PdfUi::getPointageFilename($data->date);
		$content = \selling\PdfLib::build('/amap/subscriptionPayment:getPdf?id='.$data->eProducer['id'].'&date='.$data->date.($data->eMethod->empty() ? '' : '&method='.$data->eMethod['id']), $filename, footer: \main\PdfUi::getPagingFooter());

		if($content === NULL) {
			throw new NotExistsAction();
		}

		throw new PdfAction($content, $filename);

	}, validate: ['canReadPayments'])
	// Clé distante `selling`, celle que `PdfLib::build()` signe. Aucun droit ne se lit ici, faute de
	// connecté : l'action `pdf` les a lus avant de faire signer l'adresse.
	->remote('getPdf', 'selling', function($data) use($readPointage) {

		$readPointage($data);

		$data->figures = \amap\SubscriptionPaymentLib::getDateFigures($data->cSubscriptionPayment, $data->date);
		[$data->cSubscriptionPaymentPaid, $data->cSubscriptionPaymentDue] = \amap\SubscriptionPaymentLib::splitByPaid($data->cSubscriptionPayment);
		$data->withYear = \amap\DistributionLib::isOutsideYear($data->date, \Clock::date());
		$data->today = \Clock::date();

		throw new ViewAction($data);

	});

/**
 * L'échéance réglée était peut-être tout ce qui gardait un producteur retiré dans l'AMAP
 * (`ProducerLib::getByProducer()`) : son onglet Règlements n'existe plus, et le recharger rendrait
 * 404. Il revient alors à la liste de ses AMAP. Un lot vient d'un onglet, donc d'un rattachement ; un
 * lot qui en mêle plusieurs recharge tant que l'un d'eux reste gardé. `$redraw` remplace le
 * rechargement par le redessin du rang (`$throwRow`), qui reçoit les rattachements relus plutôt que
 * de les relire.
 */
$throwPaid = function(\Collection $cSubscriptionPayment, string $success, ?\Closure $redraw = NULL): void {

	$cProducer = new \Collection();

	foreach($cSubscriptionPayment as $eSubscriptionPayment) {
		$eProducer = $eSubscriptionPayment['subscription']['contract']['producer'];
		$cProducer[$eProducer['id']] = $eProducer;
	}

	$cProducerKept = new \Collection();

	foreach($cProducer as $eProducer) {

		$cProducerServed = \amap\ProducerLib::getByProducer($eProducer['producer']);

		if($cProducerServed->offsetExists($eProducer['id'])) {
			$cProducerKept[$eProducer['id']] = $cProducerServed[$eProducer['id']];
		}

	}

	if($cProducerKept->empty()) {
		throw new RedirectAction(\amap\ListUi::url($cProducer->first()['producer']).'?success='.urlencode('amap\\'.$success));
	}

	if($redraw !== NULL) {
		$redraw($cProducerKept);
	}

	throw new ReloadAction('amap', $success);

};

/**
 * Le tableau Échéances de l'onglet (`origin=scheduled`) ne redessine que le rang du geste et le titre
 * de sa date, relus comme le rechargement les lirait (`SubscriptionPaymentLib::getScheduledGroup()`) :
 * le rang garde sa place jusqu'au rechargement, même réglé. Un rang que le tableau ne montre plus,
 * sorti de l'échéancier entre-temps, recharge la page.
 */
$throwRow = function($data, ?\Collection $cProducer = NULL): void {

	$eStructure = $data->e['subscription']['contract']['producer']['producer'];

	$eProducer = ($cProducer ?? \amap\ProducerLib::getMemorizedByProducer($eStructure))->get($data->e['subscription']['contract']['producer']['id'], new \amap\Producer());

	if($eProducer->empty()) {
		throw new ReloadAction();
	}

	\amap\WalletLib::fillByProducer($eProducer);

	[$group, $checks] = \amap\SubscriptionPaymentLib::getScheduledGroup($eProducer, $data->e['dueAt']);

	$eSubscriptionPayment = array_find([...$group['rows'], ...$group['fold']], fn(\amap\SubscriptionPayment $eSubscriptionPayment) => $eSubscriptionPayment->is($data->e));

	if($eSubscriptionPayment === NULL) {
		throw new ReloadAction();
	}

	$data->eStructure = $eStructure;
	$data->eProducer = $eProducer;
	$data->group = $group;
	$data->checks = $checks;
	$data->eSubscriptionPayment = $eSubscriptionPayment;
	$data->dates = \amap\SubscriptionPaymentLib::getDatesByProducer($eProducer);

	throw new ViewAction($data, ':doRow');

};

/**
 * « Réglée » sur une échéance, depuis l'onglet Règlements du producteur : sous l'échéancier, seul le
 * producteur sait ce qu'il a reçu. Le POST n'apporte que l'échéance et le moyen reçu, que le Lib
 * borne aux moyens du contrat ; l'interrupteur n'en poste pas, et le Lib prend celui du contrat. La
 * date et l'auteur du geste se lisent sur place (`SubscriptionPaymentLib::pay()`).
 *
 * Depuis le tableau Échéances (`origin=scheduled`), un geste qui trouve l'échéance déjà dans l'état
 * qu'il demande ne réécrit rien et redessine le rang : c'est le second clic d'un interrupteur, parti
 * avant que la réponse du premier ne le redessine. Deux gestes contraires sur la même ligne se
 * sérialisent sous les verrous du Lib, et le second reçoit l'alerte.
 */
new \amap\SubscriptionPaymentPage()
	->getElement(fn($data) => \amap\ProducerLib::readByElement('amap\\SubscriptionPayment', POST('id', '?int'), fn() => \amap\SubscriptionPaymentLib::getForPay(POST('id', 'int'))))
	// Les deux gestes ne valident que le droit : `acceptPay()` et `acceptUnpay()` se rejugent sous les verrous
	// de la note (`SubscriptionPaymentLib::payCollection()`, `unpay()`), qui répondent par l'alerte. Validés
	// ici, ils lèveraient `NotExpectedAction` sur une page restée ouverte, et non l'alerte.
	->write('doPay', function($data) use($throwPaid, $throwRow) {

		$redraw = (POST('origin') === 'scheduled');

		if($redraw and $data->e['paidAt'] !== NULL) {
			$throwRow($data);
		}

		\amap\SubscriptionPaymentLib::pay($data->e, POST('method', '?int'));

		$throwPaid(new \Collection([$data->e]), 'SubscriptionPayment::paid', $redraw ? fn(\Collection $cProducer) => $throwRow($data, $cProducer) : NULL);

	}, validate: ['canPay'])
	->write('doUnpay', function($data) use($throwRow) {

		$redraw = (POST('origin') === 'scheduled');

		if($redraw and $data->e['paidAt'] === NULL) {
			$throwRow($data);
		}

		\amap\SubscriptionPaymentLib::unpay($data->e);

		if($redraw) {
			$throwRow($data);
		}

		throw new ReloadAction('amap', 'SubscriptionPayment::unpaid');

	}, validate: ['canPay']);

/**
 * La date de réception d'une échéance réglée, corrigée sur place dans le tableau Échéances de
 * l'onglet ou sur la page de sa date : la feuille ne poste que l'échéance, la date et l'origine, et le
 * règlement se lit par l'échéance, jamais par un identifiant posté. Comme les deux gestes, la route ne
 * valide que le droit, et le Lib rejuge `acceptRedate()` sous les verrous de la note
 * (`SubscriptionPaymentLib::redate()`). L'onglet (`origin=scheduled`) redessine le rang, la page d'une
 * date se recharge.
 */
new \amap\SubscriptionPaymentPage()
	->getElement(function($data) {

		$e = \amap\ProducerLib::readByElement('amap\\SubscriptionPayment', POST('id', '?int'), fn() => \amap\SubscriptionPaymentLib::getForPay(POST('id', 'int')));

		// La feuille s'ouvre sur la date que porte le règlement, une note sans ligne de cagnotte n'en ayant pas.
		$e['receivedAt'] = $e['wallet']->empty() ? NULL : $e['wallet']['payment']['paidAt'];

		return $e;

	})
	->quick(['receivedAt'], action: function($data) use($throwRow) {

		if(POST('origin') === 'scheduled') {
			$throwRow($data);
		}

		throw new ReloadAction();

	}, validate: ['canPay']);

/**
 * Les gestes du chèque d'une échéance et de son report, depuis sa roue dans l'onglet Règlements ou sur la
 * page de sa date. Comme la note, la route ne valide que le droit, et le Lib rejuge l'état sous les
 * verrous de la note : une page restée ouverte reçoit l'alerte. Chacun change aussi le groupe « Chèques à
 * remettre » de l'onglet, ou la date du rang, et la page se recharge.
 */
new \amap\SubscriptionPaymentPage()
	->getElement(fn($data) => \amap\ProducerLib::readByElement('amap\\SubscriptionPayment', POST('id', '?int'), fn() => \amap\SubscriptionPaymentLib::getForPay(POST('id', 'int'))))
	->write('doReceiveCheck', function($data) {

		\amap\SubscriptionPaymentLib::receiveChecks(new \Collection([$data->e['id'] => $data->e]));

		throw new ReloadAction('amap', 'SubscriptionPayment::checkReceived', ['count' => 1]);

	}, validate: ['canPay'])
	->write('doUnreceiveCheck', function($data) {

		\amap\SubscriptionPaymentLib::unreceiveCheck($data->e);

		throw new ReloadAction('amap', 'SubscriptionPayment::checkUnreceived');

	}, validate: ['canPay'])
	->write('doPostpone', function($data) {

		\amap\SubscriptionPaymentLib::postpone($data->e);

		throw new ReloadAction('amap', 'SubscriptionPayment::postponed');

	}, validate: ['canPay'])
	->write('doUnpostpone', function($data) {

		\amap\SubscriptionPaymentLib::unpostpone($data->e);

		throw new ReloadAction('amap', 'SubscriptionPayment::unpostponed');

	}, validate: ['canPay']);

new Page()
	/**
	 * « Chèques reçus » d'une ligne du groupe « Chèques à remettre » : toutes les échéances de la
	 * souscription dont le chèque reste à remettre, relues ici (`getChecksToReceive()`). La souscription
	 * se lit dans l'AMAP de son rattachement, et le droit est celui de la note sur chacune.
	 */
	->post('doReceiveChecks', function($data) {

		$eSubscription = \amap\ProducerLib::readByElement('amap\\Subscription', POST('subscription', '?int'))->validate();

		$cSubscriptionPayment = \amap\SubscriptionPaymentLib::getChecksToReceive($eSubscription);

		if($cSubscriptionPayment->empty()) {
			throw new FailAction('amap\SubscriptionPayment::receiveCheck');
		}

		$cSubscriptionPayment->validate('canPay');

		\amap\SubscriptionPaymentLib::receiveChecks($cSubscriptionPayment);

		throw new ReloadAction('amap', 'SubscriptionPayment::checkReceived', ['count' => $cSubscriptionPayment->count()]);

	})
	/**
	 * « Relancer » du groupe « Chèques à remettre » de l'onglet : le rattachement se lit parmi ceux de la
	 * ferme, comme l'onglet, et seule son équipe, qui note les règlements, relance.
	 */
	->post('doRemindChecks', function($data) {

		$eProducer = \amap\ProducerLib::readByElement('amap\\Producer', POST('producer', '?int'));

		$eStructureProducer = \structure\StructureLib::getById($eProducer['producer']);

		if($eStructureProducer->canManage() === FALSE) {
			throw new NotAllowedAction();
		}

		$eProducer = \amap\ProducerLib::getMemorizedByProducer($eStructureProducer)->get($eProducer['id'], new \amap\Producer())->validate();

		\amap\WalletLib::fillByProducer($eProducer);

		[$reminded, $skipped] = \amap\SubscriptionPaymentLib::remindChecks($eProducer);

		throw new ReloadAction('amap', 'SubscriptionPayment::checksReminded', ['reminded' => $reminded, 'skipped' => $skipped]);

	});

/**
 * « Marquer réglées », depuis la barre de sélection du tableau Échéances de l'onglet, ou depuis celle de la page
 * d'une échéance, qui poste sa date (`dueAt`) et la date de réception. Une échéance réglée ou sortie
 * du mode depuis l'affichage refuse le lot avant toute écriture. Une échéance que `getForPayByIds()`
 * ne lit pas, à venir depuis l'onglet ou d'une autre date depuis la page, reste hors du lot sans le
 * refuser ; une sélection qui n'en porte que de telles rend 404.
 * Hors de `writeCollection()`, qui valide le lot lu par `getByIds()` avant qu'aucun rappel ne
 * puisse le compléter : `canPay` remonte au producteur du contrat, qu'il faut donc lire d'abord.
 */
$readPayCollection = function(array $ids, ?string $dueAt): \Collection {

	$cSubscriptionPayment = \amap\SubscriptionPaymentLib::getForPayByIds($ids, $dueAt);

	// Une sélection vide ou dont aucune échéance n'existe rend 404 (`Collection::validate()`).
	$cSubscriptionPayment->validate('canPay');
	$cSubscriptionPayment->validate('acceptPay', onFail: fn() => throw new FailAction('amap\SubscriptionPayment::payCollection', ['count' => $cSubscriptionPayment->count()]));

	return $cSubscriptionPayment;

};

new Page()
	/**
	 * Le panneau de « Marquer réglées » : les moyens que toutes les échéances acceptent, le défaut de
	 * leurs contrats coché d'avance, et la date de réception. Depuis la page d'une échéance, les
	 * échéances cochées (`ids`), la date préremplie à aujourd'hui ; depuis le titre d'une date de l'onglet (`producer`), toutes celles de
	 * la date que le producteur peut encore noter, relues ici, la date choisie par le sélecteur : un
	 * interrupteur joué depuis l'affichage n'en laisse aucune périmée dans le panneau.
	 */
	->get('payCollection', function($data) use($readPayCollection) {

		$data->date = \amap\SubscriptionPayment::GET('dueAt', 'dueAt', fn() => throw new NotExistsAction());
		$data->withYear = \amap\DistributionLib::isOutsideYear($data->date, \Clock::date());

		if(get_exists('producer')) {

			$eProducer = \amap\ProducerLib::readByElement('amap\\Producer', GET('producer', '?int'));

			$data->c = \amap\SubscriptionPaymentLib::getByDate($eProducer, $data->date)
				->find(fn(\amap\SubscriptionPayment $eSubscriptionPayment) => $eSubscriptionPayment->assertPay());

			// Aucune à noter, ou un compte qui ne les note pas, rend 404 (`Collection::validate()`).
			$data->c->validate('canPay');

			$data->paidAt = NULL;

		} else {

			$data->c = $readPayCollection(GET('ids', 'array'), $data->date);

			// La page d'une échéance garde son champ prérempli à aujourd'hui, sans sélecteur.
			$data->paidAt = \Clock::date();

		}

		$data->cMethod = \amap\SubscriptionPaymentLib::getMethodsByPayCollection($data->c);
		$data->eMethodDefault = \amap\SubscriptionPaymentLib::getMethodDefaultByPayCollection($data->c, $data->cMethod);
		$data->amount = \amap\SubscriptionLib::getAmountSum(...array_values($data->c->getColumn('amount')));

		throw new ViewAction($data);

	})
	->post('doPayCollection', function($data) use($readPayCollection, $throwPaid) {

		$dueAt = post_exists('dueAt')
			? \amap\SubscriptionPayment::POST('dueAt', 'dueAt', fn() => throw new NotExistsAction())
			: NULL;

		$cSubscriptionPayment = $readPayCollection(POST('ids', 'array'), $dueAt);

		// La barre de sélection de l'onglet ne poste pas de date et note aujourd'hui ; le panneau poste la
		// sienne, que le règlement de chaque ligne juge.
		\amap\SubscriptionPaymentLib::payCollection($cSubscriptionPayment, POST('method', '?int'), post_exists('paidAt') ? POST('paidAt') : NULL);

		// Le succès d'une redirection passe par l'adresse, qui ne porte pas le nombre : la phrase au
		// pluriel a sa propre clé.
		if($cSubscriptionPayment->count() === 1) {
			$throwPaid($cSubscriptionPayment, 'SubscriptionPayment::paid');
		} else {
			$throwPaid($cSubscriptionPayment, 'SubscriptionPayment::paidSeveral');
		}

	});
?>
