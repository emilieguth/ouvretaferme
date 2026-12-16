<?php
/**
 * Mon AMAP : ce qu'un adhérent voit de son collectif, depuis son espace client.
 *
 * La porte est la fiche client de la personne dans l'AMAP (R-04) : un compte relié, actif et non
 * absorbé par une autre fiche (`selling\Customer::acceptAmapHome()`). Un retiré perd la carte de
 * l'accueil, et cette page ne lui montre plus que ce qu'il doit encore
 * (`selling\Customer::acceptAmapRetired()`).
 *
 * Un compte que le bureau a accepté et qui n'est pas encore passé par l'entrée y entre ici
 * (`amap\CustomerLib::getOrEnter()`).
 */

// Les souscriptions qui courent pour l'adhérent qui passe la porte (`selling\Customer::acceptAmapHome()`), chaque
// contrat une fois : entre la signature d'une nouvelle formule et la fin de l'ancienne, le contrat ne compte qu'une
// fois, par la nouvelle (arbitrage du 11/10, O1).
$prepareRunning = function($data): void {

	$data->cSubscriptionCustomer = \amap\SubscriptionLib::getRunningByAmapAndCustomer($data->eStructure, $data->eCustomer);
	$data->cSubscriptionHome = $data->cSubscriptionCustomer->find(fn(\amap\Subscription $eSubscription) => \amap\SubscriptionLib::isRunning($eSubscription));

	$data->subscriptionsReplaced = \amap\SubscriptionRequestLib::getSubscriptionsReplaced($data->cSubscriptionHome);
	$data->cSubscriptionHome = $data->cSubscriptionHome->find(fn(\amap\Subscription $eSubscription) => in_array($eSubscription['id'], $data->subscriptionsReplaced, TRUE) === FALSE);

};

// La distribution du foyer, que le tableau de bord et l'onglet Distributions rendent l'un comme l'autre, avec la
// bande de permanence de son deck. Le tableau de bord nomme aussi les dates qui la suivent (`$following`).
$prepareHome = function($data, int $following = 0) use ($prepareRunning): void {

	$prepareRunning($data);

	// La distribution parcourt aussi les dates passées d'un contrat arrivé à son terme, les accords à
	// signer et les cagnottes ne regardent que ce qui court encore.
	$data->eDistributionHome = \amap\SubscriptionDistributionLib::getHome($data->cSubscriptionCustomer, GET('date', '?string'), $data->eCustomer, $following);

	$cVolunteerUpcoming = \amap\VolunteerLib::getUpcomingForHome($data->eStructure, $data->eCustomer);

	// Une date passée n'a pas de bande de permanence, la liste ne portant que les dates à venir.
	$data->cVolunteerHome = \amap\VolunteerLib::findByDistribution($cVolunteerUpcoming, $data->eDistributionHome);

};

// Les souscriptions de l'adhérent, en cours ou terminées, et les contrats qui repartent, que l'adhérent reprend d'un
// geste. Le bloc ne s'ouvre que sur une ligne qui attend sa réponse, et le brouillon qu'il a décliné n'est plus une
// souscription en cours : sa ligne du bloc le dit et mène à lui. L'onglet Contrats demande le détail de chaque
// souscription (`$detail`), lu avant le partage en deux seaux, qui copie les souscriptions.
$prepareSubscriptions = function($data, bool $detail = FALSE): void {

	$cSubscription = \amap\SubscriptionLib::getByAmapAndCustomer($data->eStructure, $data->eCustomer);

	$data->cContractSubscribable = \amap\SubscriptionLib::getSubscribableByAmap($data->eStructure);

	$cSubscriptionContinued = \amap\SubscriptionLib::getContinuations($data->eCustomer, $data->cContractSubscribable);

	if(\amap\SubscriptionLib::hasContinuationsAnswerable($cSubscriptionContinued)) {
		$data->cSubscriptionContinued = $cSubscriptionContinued;
	} else {
		$data->cSubscriptionContinued = new Collection();
	}

	$subscriptionsDeclined = [];
	$data->contractsContinued = [];

	foreach($data->cSubscriptionContinued as $contract => $eSubscriptionFrom) {

		if($eSubscriptionFrom['eSubscriptionDeclined']->notEmpty()) {
			$subscriptionsDeclined[] = $eSubscriptionFrom['eSubscriptionDeclined']['id'];
		}

		// Une copie déclinée se signe depuis sa ligne, qui mène au brouillon : la route de souscription
		// la refuserait, la fiche la tenant déjà par ce brouillon.
		if(in_array($eSubscriptionFrom['continuation'], [\amap\SubscriptionLib::CONTINUATION_READY, \amap\SubscriptionLib::CONTINUATION_DECLINED], TRUE)) {
			$data->contractsContinued[] = $contract;
		}

	}

	$data->cSubscriptionContract = $cSubscription->find(fn(\amap\Subscription $eSubscription) => in_array($eSubscription['id'], $subscriptionsDeclined, TRUE) === FALSE);

	if($detail) {

		\amap\SubscriptionDistributionLib::fillSubscriptions($data->cSubscriptionContract);
		\amap\SubscriptionDistributionLib::fillSubscriptionsNextDistribution($data->cSubscriptionContract);
		\amap\SubscriptionDistributionLib::fillSubscriptionsKeptPeriod($data->cSubscriptionContract);

		\amap\SubscriptionLib::fillAbsencesAllowed($data->cSubscriptionContract);
		\amap\SubscriptionLib::fillContractProducts($data->cSubscriptionContract);
		\amap\SubscriptionRequestLib::fillCancelWaitingBySubscriptions($data->cSubscriptionContract);

	}

	// Deux seaux et non quatre : l'adhérent ne distingue pas un contrat arrivé au terme d'une
	// souscription qu'il a résiliée, il distingue ce qui court de ce qui ne court plus.
	$data->cSubscriptionRunning = $data->cSubscriptionContract->find(fn(\amap\Subscription $eSubscription) => \amap\SubscriptionLib::isRunning($eSubscription));
	$data->cSubscriptionOver = $data->cSubscriptionContract->find(fn(\amap\Subscription $eSubscription) => \amap\SubscriptionLib::isRunning($eSubscription) === FALSE);

};

// Les contrats encore ouverts, que l'onglet Contrats propose et que la carte de l'AMAP nomme, après les
// souscriptions (`$prepareSubscriptions`).
$prepareContractsOpen = function($data): void {

	// Un contrat quitte les contrats ouverts quand l'adhérent y tient une place, et aussi quand il l'a
	// résilié, que la résiliée coure ou non : Mon espace ne repropose pas, ni par sa carte ni par sa
	// liste d'attente, ce que l'adhérent vient de quitter. La route de souscription reste ouverte.
	$contractsHeld = $data->cSubscriptionRunning->getColumnCollection('contract')->getIds();

	$contractsCanceled = $data->cSubscriptionContract
		->find(fn(\amap\Subscription $eSubscription) => $eSubscription['status'] === \amap\Subscription::CANCELED)
		->getColumnCollection('contract')
		->getIds();

	// Un contrat où l'adhérent attend une place a sa carte d'attente avec ceux qui courent, et ne
	// paraît pas une seconde fois parmi les contrats ouverts.
	$data->cContractWaiting = \amap\ContractWaitingLib::getActiveByCustomer($data->eCustomer);
	$contractsWaiting = $data->cContractWaiting->getColumnCollection('contract')->getIds();

	// Une copie que le bloc de la saison propose de reprendre ou de signer ne se propose pas une seconde fois.
	$contractsExcluded = array_merge($contractsHeld, $contractsCanceled, $contractsWaiting, $data->contractsContinued);

	$data->cContractOpen = $data->cContractSubscribable->find(fn(\amap\Contract $eContract) => in_array($eContract['id'], $contractsExcluded, TRUE) === FALSE);

	\amap\SubscriptionLib::fillPlacesLeft($data->cContractOpen);

	// Un contrat complet, où l'on s'inscrit sur la liste d'attente, passe après ceux qui ont une
	// place, chaque groupe dans l'ordre de la liste, que le tri garde.
	$data->cContractOpen->sort(fn(\amap\Contract $eContract1, \amap\Contract $eContract2) => $eContract2->hasPlaceLeft() <=> $eContract1->hasPlaceLeft());

};

// La cotisation que l'adhérent doit encore, que le tableau de bord et l'onglet Adhésion rendent. Quand il lui
// manque l'adhésion qu'un contrat exige, c'est l'onglet Contrats qui le dit, au-dessus des contrats ouverts.
// Les moyens de règlement ne servent qu'à l'onglet Adhésion, qui les propose ; le tableau de bord n'y lit que le reste
// à régler (`$settleMethods`).
$prepareMembershipDue = function($data, bool $settleMethods = FALSE): void {

	$data->membershipMissing = \amap\SubscriptionLib::isMembershipMissing($data->eStructure, $data->eCustomer);
	$data->eConfiguration = $data->eStructure->conf(\amap\Configuration::class);

	$data->eMembershipDue = $data->membershipMissing ? new \amap\Membership() : \amap\MembershipLib::getDueByCustomer($data->eStructure, $data->eCustomer);

	if($settleMethods and $data->eMembershipDue->notEmpty()) {
		\amap\MembershipLib::fillSettleMethods($data->eMembershipDue, $data->eConfiguration);
	}

};

// Quand aucune cotisation n'est due, l'adhésion que la liste des adhérents retient, celle qui court ou la dernière, que
// la tuile Adhésion du tableau de bord et l'onglet Adhésion disent. Une AMAP qui demande une cotisation attend un geste
// d'adhésion, formulaire ouvert ou e-mail au bureau, de qui n'a pas d'adhésion valide (`membershipAsked`). Après
// `$prepareMembershipDue`. L'onglet lit en plus le montant et le règlement de l'adhésion (`$properties`).
$prepareMembershipRetained = function($data, array $properties = []): void {

	$data->eMembershipRetained = new \amap\Membership();

	if($data->eMembershipDue->empty() and $data->eConfiguration->hasFeature('membership')) {

		$cMembershipRetained = \amap\MembershipLib::getRetainedByCustomers($data->eStructure, new Collection([$data->eCustomer['id'] => $data->eCustomer]), $properties);

		if($cMembershipRetained->offsetExists($data->eCustomer['id'])) {

			$data->eMembershipRetained = $cMembershipRetained[$data->eCustomer['id']];

			// La cotisation due se lit à part (`$prepareMembershipDue`) : celle-ci n'en est pas une.
			$data->eMembershipRetained['due'] = FALSE;

		}

	}

	$data->membershipAsked = (
		$data->eConfiguration->hasFeature('membership') and
		$data->eMembershipDue->empty() and
		($data->eMembershipRetained->empty() or $data->eMembershipRetained['status'] === \amap\Membership::EXPIRED)
	);

};

// Le jour où l'adhérent a accepté la charte, que la tuile Adhésion du tableau de bord et l'onglet Adhésion lisent
// au même endroit. Toute souscription signée de la fiche compte, celle d'un producteur qui ne livre plus l'AMAP
// comprise : l'acceptation est celle de l'adhérent, pas du contrat.
$prepareCharterAccepted = function($data): void {
	$data->charterAcceptedAt = $data->eConfiguration->hasCharter() ? \amap\SubscriptionLib::getCharterAcceptedAt($data->eCustomer) : NULL;
};

// La carte d'un producteur nomme les contrats que l'adhérent tient, chacun une fois : entre deux formules,
// l'ancienne court encore à côté de la nouvelle. Après `$prepareRunning` et `$prepareSubscriptions`.
$prepareNamed = function($data): void {

	$data->cSubscriptionNamed = $data->cSubscriptionRunning->find(fn(\amap\Subscription $eSubscription) => in_array($eSubscription['id'], $data->subscriptionsReplaced, TRUE) === FALSE);

	$data->cProducer = \amap\ProducerLib::getByAmap($data->eStructure);

	foreach($data->cProducer as $eProducer) {
		$eProducer['cSubscriptionRunning'] = $data->cSubscriptionNamed->find(fn(\amap\Subscription $eSubscription) => $eSubscription['contract']['producer']->is($eProducer));
	}

};

// Un onglet autre que le tableau de bord ramène le retiré au tableau de bord, qui lui garde ce qu'il doit encore,
// comme les autres adresses de l'espace (`page/subscription.p.php`).
$validateTab = function($data): void {

	$data->eCustomer->validate('acceptAmapHome', onFail: fn() => throw new RedirectAction(\amap\HomeUi::url($data->eStructure)));
	\structure\StructureLib::connectDatabase($data->eStructure, migrate: FALSE);

};

// Ce que la tuile Mes e-mails dit à l'adhérent, et que chaque bascule rend à nouveau : l'e-mail de la distribution,
// réglé pour la fiche, ce qui reste à régler, réglé par souscription engagée qui court, et les messages du bureau,
// réglés sur le contact de l'adresse de la fiche, celle que vise l'e-mailing de l'AMAP. Une fiche sans adresse ne
// reçoit aucun message du bureau, et n'a rien à régler pour eux (`optIn` nul).
// Les souscriptions qui courent se reçoivent de la route, qui les a déjà lues (`$prepareRunning`).
$prepareEmails = function($data, \Collection $cSubscriptionHome): void {

	$data->eConfiguration = $data->eStructure->conf(\amap\Configuration::class);

	$data->stopped = \amap\RemindStopLib::getByCustomer($data->eCustomer)->notEmpty();

	$data->cSubscriptionRemind = $cSubscriptionHome->find(fn(\amap\Subscription $eSubscription) => $eSubscription->isEngaged());

	$data->optIn = ($data->eCustomer['email'] === NULL) ? NULL : \mail\ContactLib::getByCustomer($data->eCustomer)->canSend();

};

// Une bascule de Mes e-mails n'écrit que pour une fiche active : le retiré garde les liens de pied de ses e-mails,
// qui ne passent pas par cette porte.
$validateEmails = function($data): void {

	$data->eCustomer->validate('acceptAmapHome');
	\structure\StructureLib::connectDatabase($data->eStructure, migrate: FALSE);

};

new Page(function($data) {

		\user\ConnectionLib::checkLogged();

		// L'adresse d'un onglet porte l'AMAP, une bascule de Mes e-mails la poste.
		$data->eStructure = \structure\StructureLib::getById(INPUT('id'))->validate('isAmap');
		\amap\CustomerLib::validateSpace($data->eStructure, $data->eUserOnline);

		$data->eCustomer = \amap\CustomerLib::getOrEnter($data->eStructure, $data->eUserOnline);

		// Un compte sans fiche dans l'AMAP apprend à l'entrée où il en est, au lieu d'une page
		// introuvable. L'entrée ne renvoie ici qu'un compte qui passe la porte.
		if($data->eCustomer->empty()) {
			throw new RedirectAction(\amap\HomeUi::urlEnter($data->eStructure));
		}

		$data->eCustomer->validate('canPublic');

		// L'AMAP de la fiche s'ouvre dans chaque route, sans migrer, après la porte que la route juge
		// (`acceptAmapRetired()` ou `acceptAmapHome()`).

	})
	->get('/amap/{id@int}', function($data) use ($prepareHome, $prepareSubscriptions, $prepareContractsOpen, $prepareMembershipDue, $prepareMembershipRetained, $prepareCharterAccepted, $prepareNamed, $prepareEmails) {

		// Le retiré garde ce tableau de bord, réduit à ce qu'il doit encore, et les autres adresses de l'espace
		// l'y ramènent : son départ ne règle ni ses paniers, ni sa cotisation.
		$data->retired = $data->eCustomer->acceptAmapRetired();

		if($data->retired) {

			\structure\StructureLib::connectDatabase($data->eStructure, migrate: FALSE);

			$cSubscription = \amap\SubscriptionLib::getByAmapAndCustomer($data->eStructure, $data->eCustomer);

			// Un brouillon ne l'engage à rien, une résiliée qui garde des dates le tient encore.
			$data->cSubscriptionRunning = $cSubscription->find(fn(\amap\Subscription $eSubscription) => (
				$eSubscription->isEngaged() and
				\amap\SubscriptionLib::isRunning($eSubscription)
			));

			\amap\SubscriptionDistributionLib::fillSubscriptions($data->cSubscriptionRunning);
			\amap\SubscriptionDistributionLib::fillSubscriptionsNextDistribution($data->cSubscriptionRunning);

			\amap\SubscriptionLib::fillAbsencesAllowed($data->cSubscriptionRunning);
			\amap\SubscriptionLib::fillContractProducts($data->cSubscriptionRunning);
			\amap\SubscriptionRequestLib::fillCancelWaitingBySubscriptions($data->cSubscriptionRunning);

			$data->eConfiguration = $data->eStructure->conf(\amap\Configuration::class);
			$data->eMembershipDue = \amap\MembershipLib::getDueByCustomer($data->eStructure, $data->eCustomer, ended: TRUE);

			if($data->eMembershipDue->notEmpty()) {
				\amap\MembershipLib::fillSettleMethods($data->eMembershipDue, $data->eConfiguration);
			}

			throw new AmapAction($data);

		}

		$data->eCustomer->validate('acceptAmapHome');

		// Le bouton des e-mails d'une date menait ici avant l'onglet Distributions : les e-mails déjà partis y
		// mènent encore.
		if(GET('date', '?string') !== NULL) {
			throw new RedirectAction(\amap\HomeUi::urlDistribution($data->eStructure, GET('date')));
		}

		\structure\StructureLib::connectDatabase($data->eStructure, migrate: FALSE);

		// La carte de la distribution, puis les trois dates qui la suivent.
		$prepareHome($data, following: 3);
		$prepareSubscriptions($data);
		$prepareContractsOpen($data);
		$prepareMembershipDue($data);
		$prepareNamed($data);

		// La tuile Mes e-mails, que chacune de ses bascules rend à nouveau.
		$prepareEmails($data, $data->cSubscriptionHome);

		// Un adhérent qui ne tient ni n'attend aucun contrat voit les contrats à rejoindre en tête, à la place de la
		// distribution, avec le geste de chacun, comme l'onglet Contrats les montre.
		$data->seeds = (
			$data->cSubscriptionRunning->empty() and
			$data->cContractWaiting->empty() and
			$data->cContractOpen->notEmpty()
		);

		if($data->seeds) {

			\amap\SubscriptionLib::fillPlaceFreeFrom($data->cContractOpen);
			\amap\ContractProductLib::fillContracts($data->cContractOpen);
			\amap\SubscriptionLib::fillSeeds($data->cContractOpen);

		}

		// La tuile Contrats compte les contrats qui repartent et attendent la réponse de l'adhérent.
		$data->contractsContinuedReady = $data->cSubscriptionContinued
			->find(fn(\amap\Subscription $eSubscription) => $eSubscription['continuation'] === \amap\SubscriptionLib::CONTINUATION_READY)
			->count();

		// La tuile Règlements : l'échéancier de l'onglet, résumé à ce qui reste à régler.
		$data->payments = \amap\SubscriptionPaymentLib::getHome(\amap\SubscriptionPaymentLib::getDueBySubscriptions($data->cSubscriptionRunning));

		// La tuile Permanences compte sur la période de l'onglet Permanences, et propose le premier poste où
		// l'adhérent peut encore s'inscrire.
		if($data->eConfiguration->hasFeature('duties')) {

			[, $data->cVolunteerPeriod, $data->dutiesRequired, $data->dutyCounts] = \amap\VolunteerLib::getPeriodForSpace($data->eConfiguration, $data->eCustomer);

			// La part atteinte, ou l'adhérent dispensé par le bureau, la tuile ne propose plus de poste.
			$data->eDutyOpen = ($data->dutyCounts['reached'] or $data->dutyCounts['exempt']) ? new \amap\Duty() : \amap\VolunteerLib::getOpenNextForHome($data->eConfiguration, $data->eCustomer, $data->cSubscriptionCustomer);

		} else {
			$data->cVolunteerPeriod = new Collection();
			$data->dutiesRequired = NULL;
			$data->dutyCounts = \amap\VolunteerLib::countPeriod($data->cVolunteerPeriod, NULL);
			$data->eDutyOpen = new \amap\Duty();
		}

		// La tuile Adhésion : l'adhésion retenue, et la charte, acceptée à la signature d'une souscription.
		$prepareMembershipRetained($data);

		// Le geste d'adhésion, formulaire ouvert ou e-mail au bureau, se pose aussi sur les sachets de qui ne tient rien.
		if($data->seeds or $data->membershipAsked) {
			$data->eConfiguration['membershipRequestOpen'] = \amap\MembershipRequestLib::isOpen($data->eStructure, $data->eConfiguration);
		}

		$prepareCharterAccepted($data);

		// La tuile Découvrir nomme, pour chaque producteur, les contrats que l'adhérent tient chez lui
		// (`$prepareNamed`) et ceux qu'il peut rejoindre, puis les lieux de distribution.
		foreach($data->cProducer as $eProducer) {
			$eProducer['cContractOpen'] = $data->cContractOpen->find(fn(\amap\Contract $eContract) => $eContract['producer']->is($eProducer));
		}

		$data->cPoint = \shop\PointLib::getAlphabeticalByStructure($data->eStructure);

		// L'accord qui attend la signature de l'adhérent, en tête du tableau de bord : c'est la carte qui
		// mène au panneau de signature (planche glacon-9, thème 9).
		$data->cSubscriptionRequestAccepted = \amap\SubscriptionRequestLib::getAcceptedUnsignedBySubscriptions($data->cSubscriptionHome);

		// Une cagnotte par producteur, celles des souscriptions dont l'adhérent est le titulaire.
		$eCustomerRefilled = \amap\WalletLib::getRefilled(get_exists('refilled'), GET('wallet', '?int'));

		$data->cCustomerWallet = \amap\WalletLib::getForHome($data->cSubscriptionHome, $data->eCustomer, $eCustomerRefilled);

		throw new AmapAction($data);

	})
	->get('/amap/{id@int}/distribution', function($data) use ($validateTab, $prepareHome) {

		$validateTab($data);

		$prepareHome($data);

		// Une flèche ne remplace que les voisines et le deck, l'adresse de l'onglet reste celle d'une page entière.
		if(\Route::getRequestedOrigin() === \amap\HomeUi::NEIGHBOUR) {
			throw new ViewAction($data, ':neighbour');
		}

		throw new AmapAction($data);

	})
	->get('/amap/{id@int}/contrats', function($data) use ($validateTab, $prepareSubscriptions, $prepareContractsOpen, $prepareMembershipDue) {

		$validateTab($data);

		$prepareSubscriptions($data, detail: TRUE);
		$prepareContractsOpen($data);
		$prepareMembershipDue($data);

		\amap\SubscriptionDistributionLib::fillDeliveredBySubscriptions($data->cSubscriptionOver);

		// La place proposée peut n'être libre qu'à une date à venir, comptée pour celui à qui elle
		// revient, et sa carte la dit comme l'e-mail qui l'a annoncée.
		foreach($data->cContractWaiting as $eContractWaiting) {
			$eContractWaiting['placeFreeFrom'] = $eContractWaiting->isOfferRunning()
				? \amap\SubscriptionLib::getPlaceFreeFrom($eContractWaiting['contract'], new Collection([$eContractWaiting['customer']]))
				: NULL;
		}

		\amap\SubscriptionLib::fillPlacesLeft($data->cContractWaiting->getColumnCollection('contract'));

		$data->contractsRunning = \amap\SubscriptionLib::countContractsRunning($data->cSubscriptionRunning, $data->cContractWaiting);

		\amap\SubscriptionLib::fillPlaceFreeFrom($data->cContractOpen);
		\amap\ContractProductLib::fillContracts($data->cContractOpen);
		\amap\SubscriptionLib::fillSeeds($data->cContractOpen);

		// Le bloc de l'adhésion manquante mène au formulaire d'adhésion quand il s'ouvre, à un e-mail au bureau sinon.
		$data->eConfiguration['membershipRequestOpen'] = \amap\MembershipRequestLib::isOpen($data->eStructure, $data->eConfiguration);

		// Le retour d'un envoi de plusieurs contrats, ceux qui repartent (`SubscriptionUi::getContractsNext()`),
		// nomme ce qui vient d'être souscrit, et seulement ce que l'adhérent tient vraiment : une adresse
		// recopiée ne fait rien annoncer d'autre.
		$subscribed = array_map(intval(...), GET('subscribed', 'array'));

		$data->cSubscriptionSubscribed = $data->cSubscriptionRunning->find(fn(\amap\Subscription $eSubscription) => in_array($eSubscription['contract']['id'], $subscribed, TRUE));

		// La première distribution des contrats souscrits, que le retour annonce.
		$data->subscribedFrom = NULL;

		foreach($data->cSubscriptionSubscribed as $eSubscription) {

			if($eSubscription['eDistributionNext']->empty()) {
				continue;
			}

			$date = $eSubscription['eDistributionNext']['shopDate']['deliveryDate'];

			if($data->subscribedFrom === NULL or $date < $data->subscribedFrom) {
				$data->subscribedFrom = $date;
			}

		}

		throw new AmapAction($data);

	})
	->get('/amap/{id@int}/reglements', function($data) use ($validateTab, $prepareRunning, $prepareSubscriptions) {

		$validateTab($data);

		$prepareRunning($data);
		$prepareSubscriptions($data);

		$data->cSubscriptionPayment = \amap\SubscriptionPaymentLib::getSpaceRows(\amap\SubscriptionPaymentLib::getDueBySubscriptions($data->cSubscriptionRunning));

		$eCustomerRefilled = \amap\WalletLib::getRefilled(get_exists('refilled'), GET('wallet', '?int'));

		$data->cCustomerWallet = \amap\WalletLib::getForHome($data->cSubscriptionHome, $data->eCustomer, $eCustomerRefilled);

		throw new AmapAction($data);

	})
	->get('/amap/{id@int}/adhesion', function($data) use ($validateTab, $prepareMembershipDue, $prepareMembershipRetained, $prepareCharterAccepted) {

		$validateTab($data);

		// Une AMAP sans cotisation ni charte n'a pas cet onglet (`amap\CustomerLib::getSpace()`).
		if(in_array('membership', \amap\CustomerLib::getSpace($data->eStructure), TRUE) === FALSE) {
			throw new NotExistsAction('amap\Configuration membership');
		}

		$prepareMembershipDue($data, settleMethods: TRUE);
		$prepareMembershipRetained($data, ['amount', 'sale' => ['paymentStatus']]);

		if($data->membershipAsked) {
			$data->eConfiguration['membershipRequestOpen'] = \amap\MembershipRequestLib::isOpen($data->eStructure, $data->eConfiguration);
		}

		$prepareCharterAccepted($data);

		throw new AmapAction($data);

	})
	->get('/amap/{id@int}/decouvrir', function($data) use ($validateTab, $prepareRunning, $prepareSubscriptions, $prepareNamed) {

		$validateTab($data);

		$prepareRunning($data);
		$prepareSubscriptions($data);
		$prepareNamed($data);

		$data->cPoint = \shop\PointLib::getAlphabeticalByStructure($data->eStructure);

		// La carte d'un producteur nomme ses référents, sans leur adresse : l'adhérent écrit au bureau.
		\amap\ReferentLib::fillProducers($data->eStructure, $data->cProducer);

		throw new AmapAction($data);

	})
	// Les bascules de la tuile Mes e-mails. Chacune écrit pour la fiche du compte connecté, jamais pour une fiche
	// postée, par le même chemin que le lien de pied de l'e-mail qu'elle règle, et rend la tuile seule. La valeur
	// postée est l'état voulu, pas une inversion de l'état lu : deux onglets ouverts ne se contredisent pas.
	->post('doUpdateRemindDistribution', function($data) use ($validateEmails, $prepareRunning, $prepareEmails) {

		$validateEmails($data);

		if(POST('remind', 'bool')) {
			\amap\RemindStopLib::resume($data->eCustomer);
		} else {
			\amap\RemindStopLib::stop($data->eCustomer);
		}

		$prepareRunning($data);
		$prepareEmails($data, $data->cSubscriptionHome);

		throw new ViewAction($data, ':emails');

	})
	// La souscription postée se relit bornée à l'AMAP de l'adresse et au foyer de la fiche, hors brouillon
	// (`RemindLib::getForCustomer()`). Le réglage est celui de la souscription, pour ses deux adhérents.
	->post('doUpdateRemindPayment', function($data) use ($validateEmails, $prepareRunning, $prepareEmails) {

		$validateEmails($data);

		$eSubscription = \amap\RemindLib::getForCustomer($data->eStructure, $data->eCustomer, POST('subscription', 'int'));

		if($eSubscription->empty()) {
			throw new NotExistsAction('amap\Subscription #'.POST('subscription', 'int'));
		}

		if(POST('remind', 'bool')) {
			\amap\RemindLib::resubscribe($eSubscription);
		} else {
			\amap\RemindLib::unsubscribe($eSubscription);
		}

		$prepareRunning($data);
		$prepareEmails($data, $data->cSubscriptionHome);

		throw new ViewAction($data, ':emails');

	})
	// Le contact s'écrit pour l'adresse de la fiche dans l'AMAP de l'adresse. Il se crée d'abord : un refus posé
	// sur une adresse sans contact ne s'écrirait pas (`ContactLib::updateOptInByEmail()` ne crée que pour un
	// accord), et un contact absent vaut accord.
	->post('doUpdateOptIn', function($data) use ($validateEmails, $prepareRunning, $prepareEmails) {

		$validateEmails($data);

		if($data->eCustomer['email'] === NULL) {
			throw new NotExistsAction('selling\Customer email');
		}

		\mail\ContactLib::getByCustomer($data->eCustomer, autoCreate: TRUE);
		\mail\ContactLib::updateOptInByEmail($data->eStructure, $data->eCustomer['email'], POST('optIn', 'bool'));

		$prepareRunning($data);
		$prepareEmails($data, $data->cSubscriptionHome);

		throw new ViewAction($data, ':emails');

	});

// La page où mènent les portes d'un collectif fermé (`amap\CustomerLib::acceptSpace()`), le formulaire
// public et le pied d'un rappel : elle se lit sans connexion, comme eux. Un collectif ouvert n'a rien à
// y dire, et renvoie à son accueil.
new Page()
	->get('/amap/{id@int}/collectif-ferme', function($data) {

		$data->eStructure = \structure\StructureLib::getById(GET('id'))->validate('isAmap');

		if($data->eStructure->active()) {
			throw new RedirectAction(\amap\HomeUi::url($data->eStructure), httpStatus: 'HTTP/1.1 302 Found');
		}

		$data->logged = $data->eUserOnline->notEmpty();

		throw new AmapBaseAction($data);

	});
?>
