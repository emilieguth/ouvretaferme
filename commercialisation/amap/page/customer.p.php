<?php
/**
 * Les adhérents d'une AMAP, vus du bureau (menu « L'association » : `canManage()` sur la structure
 * AMAP).
 *
 * Un adhérent est un `selling\Customer` de l'AMAP (R-04) et son retrait est le `status` du client :
 * aucune table n'est propre à l'AMAP. Les gestes sur un adhérent passent donc par `CustomerPage`,
 * avec la paire de `ModulePage` gardée et `canManage` et `acceptAmap` ajoutés par `addValidate`. Un
 * `validate:` remplacerait la paire, et perdrait `acceptWrite()`, qui refuse une fiche fusionnée.
 *
 * La création suit la même règle : seul le bureau ajoute un adhérent à l'AMAP. Le producteur et le
 * référent inscrivent à un contrat un adhérent que le bureau a déjà ajouté, et l'adhérent qu'ils
 * ne trouvent pas se fait connaître du bureau.
 */
new \structure\StructurePage()
	->applyElement(fn($data, \structure\Structure $e) => \structure\StructureLib::connectDatabase($e, migrate: $e->canRead()))
	->read('/ferme/{id}/adherents', function($data) {

		$data->eStructure = $data->e;
		$data->help = \amap\StartLib::hasHelp($data->eStructure);

		$data->status = (GET('status') === \selling\Customer::INACTIVE) ? \selling\Customer::INACTIVE : \selling\Customer::ACTIVE;

		$data->counts = \selling\CustomerLib::getCountsByStructure($data->eStructure);

		// « Ajouter depuis mes clients » ne se propose dans la liste que sur l'écran vide (`CustomerUi::getEmpty()`).
		if($data->counts[\selling\Customer::ACTIVE] === 0) {
			\amap\CustomerLinkLib::fillAddable($data->eStructure, \user\ConnectionLib::getOnline());
		}

		if(
			$data->status === \selling\Customer::INACTIVE and
			$data->counts[\selling\Customer::INACTIVE] === 0
		) {
			throw new RedirectAction(\structure\StructureUi::urlAmapCustomers($data->eStructure));
		}

		$data->page = GET('page', 'int');

		$active = ($data->status === \selling\Customer::ACTIVE);

		$membership = $data->eStructure->conf(\amap\Configuration::class)->hasFeature('membership');
		$data->membershipCreate = \amap\MembershipLib::isCreatable($data->eStructure);

		// Les jetons se cumulent, chacun restreignant la liste (`CustomerLib::getForList()`). Ceux des
		// adhésions ne se choisissent que dans une AMAP qui les tient.
		$without = $active ? array_filter(\amap\CustomerLib::getWithout($membership), fn(string $filter) => GET($filter, 'bool')) : [];

		$data->search = new Search([
			'name' => $active ? GET('name') : '',
			'status' => $data->status
		] + array_map(fn(string $filter) => in_array($filter, $without, TRUE), array_combine(\amap\CustomerLib::WITHOUT, \amap\CustomerLib::WITHOUT)), 'lastName');

		$data->cCustomer = \amap\CustomerLib::getForList($data->eStructure, $data->page, $data->search);

		$data->without = ($active and $data->counts[\selling\Customer::ACTIVE] > 0) ? \amap\CustomerLib::countWithout($data->eStructure, $membership) : [];

		// La tête compte ce que la liste montre, jetons et nom cherché compris ; `counts` reste aux onglets,
		// et la tête se tait quand l'onglet « Dans l'AMAP » dit déjà le même nombre.
		$data->customersFound = (
			$data->counts[\selling\Customer::INACTIVE] === 0 or
			($active and $data->search->notEmpty(['status']))
		) ? $data->cCustomer->getFound() : NULL;

		if($membership) {
			\amap\MembershipLib::fillForCustomers($data->eStructure, $data->cCustomer);
		}

		// Le règlement, ce qui reste à encaisser dans la tête et les gestes de règlement de la roue et de
		// la barre ne servent qu'aux adhérents de l'AMAP : l'onglet des retirés ne montre que leur nom.
		$payment = ($membership and $active);

		$data->eConfiguration = $payment ? \amap\MembershipLib::getPayConfiguration($data->eStructure) : new \amap\Configuration();
		$data->membershipAmount = ($payment and $data->counts[\selling\Customer::ACTIVE] > 0) ? \amap\MembershipLib::getDueAmountByAmap($data->eStructure) : NULL;

		if($active) {

			if($payment) {
				\amap\MembershipLib::fillPaymentForCustomers($data->eStructure, $data->cCustomer, $data->eConfiguration);
			}

			\amap\CustomerLib::fillForList($data->eStructure, $data->cCustomer);
			\amap\CampaignLib::fillLapsed($data->eStructure, $data->cCustomer);

			$data->columns = \amap\CustomerLib::getColumnsFilled($data->cCustomer, $membership, $data->eStructure->conf(\amap\Configuration::class)->hasFeature('duties'), $payment);

		} else {
			$data->columns = [];
		}

		// Les livraisons du mois s'exportent sous la garde de leur route (`page/csv.p.php`).
		$data->months = $data->eStructure->canPersonalData() ? \amap\CsvLib::getDeliveriesMonths($data->eStructure) : [];
		$data->monthCurrent = \Clock::month();

		throw new AmapAction($data);

	}, validate: ['canManage', 'isAmap']);

/**
 * L'écran d'où part la sortie de l'AMAP en page entière, faute d'un écran dessous à recharger : la
 * liste des adhérents ou la fiche de l'adhérent, qui reste lisible une fois sorti. Une origine
 * inconnue mène à la fiche, dont l'adresse garde sa propre porte.
 */
$getUrlByOrigin = function(string $origin, \selling\Customer $eCustomer, string $success = ''): string {

	$url = match($origin) {
		'list' => \structure\StructureUi::urlAmapCustomers($eCustomer['structure']),
		default => \amap\CustomerUi::url($eCustomer)
	};

	return $url.($success !== '' ? '?success='.urlencode($success) : '');

};

/**
 * Le panneau d'ajout pèse le foyer de plus contre la capacité, compté comme la page des demandes le
 * compte : le bureau peut la dépasser, et il le lit avant d'enregistrer. Il se lit à l'ouverture du
 * panneau comme après un ajout qui le rend vidé, l'adhérent ajouté comptant alors parmi les foyers.
 */
$readCreate = function($data) {

	$data->eConfiguration = \amap\ConfigurationLib::readByStructure($data->eStructure);
	$data->households = \selling\CustomerLib::getCountsByStructure($data->eStructure)[\selling\Customer::ACTIVE];

	\amap\CustomerLinkLib::fillAddable($data->eStructure, \user\ConnectionLib::getOnline());

};

new \selling\CustomerPage()
	// La fiche d'un adhérent est une ligne de son AMAP, ouverte pour son bureau et ses référents avant de la lire.
	->getElement(fn($data) => \amap\DistributionLib::readByElement('selling\\Customer', INPUT('id', '?int')))
	->getCreateElement(function($data) {

		$data->eStructure = \structure\StructureLib::getById(INPUT('structure'))->validate();

		return new \selling\Customer([
			'structure' => $data->eStructure,
			'user' => new \user\User()
		]);

	})
	->create(function($data) use ($readCreate) {

		// L'AMAP s'ouvre après le droit, que le cadriciel juge sur la fiche neuve.
		\structure\StructureLib::connectDatabase($data->eStructure, migrate: $data->eStructure->canRead());

		$readCreate($data);

		throw new ViewAction($data);

	}, addValidate: ['canManage', 'acceptAmapCreate'])
	->post('doCreate', function($data) use ($readCreate) {

		$eStructure = \structure\StructureLib::getById(POST('structure'))->validate();

		$eCustomer = new \selling\Customer([
			'structure' => $eStructure,
			'user' => new \user\User()
		]);

		$eCustomer->validate('canCreate', 'acceptCreate', 'canManage', 'acceptAmapCreate');

		\structure\StructureLib::connectDatabase($eStructure, migrate: $eStructure->canRead());

		$fw = new FailWatch();

		// Un adhérent est un particulier, dont le pays est celui de l'AMAP : le formulaire ne pose ni
		// l'un ni l'autre, et le client ne se construit pas sans eux.
		$eCustomer->build(['category', 'firstName', 'lastName', 'email', 'phone', 'deliveryCountry', 'invoiceCountry'], [
			'category' => \selling\Customer::PRIVATE,
			'deliveryCountry' => $eStructure['legalCountry']['id'],
			'invoiceCountry' => $eStructure['legalCountry']['id']
		] + $_POST, new PropertyList('create'));

		$fw->validate();

		\selling\CustomerLib::createForAmap($eCustomer, POST('invite', 'bool'));

		$fw->validate();

		// « Ajouter et saisir le suivant » : le panneau reste ouvert, vidé, et la liste se recharge dessous.
		if(POST('next', 'bool')) {

			$data->eStructure = $eStructure;
			$data->e = new \selling\Customer([
				'structure' => $eStructure,
				'user' => new \user\User()
			]);
			$data->eCustomerCreated = $eCustomer;

			$readCreate($data);

			throw new ViewAction($data);

		}

		throw new ReloadAction('amap', 'Customer::created');

	})
	->read('/adherent/{id}', function($data) {

		$data->eStructure = \structure\StructureLib::getById($data->e['structure']);

		$data->e['invite'] = \selling\CustomerInviteLib::getByCustomer($data->e);
		$data->e['cReferent'] = \amap\ReferentLib::getByUserAndAmap($data->e['user'], $data->eStructure);

		$data->membership = $data->eStructure->conf(\amap\Configuration::class)->hasFeature('membership');
		$data->membershipCreate = \amap\MembershipLib::isCreatable($data->eStructure);
		$data->cMembership = $data->membership ? \amap\MembershipLib::getByCustomer($data->e) : new Collection();

		// Le règlement d'une cotisation et la roue de chaque adhésion se lisent sous les moyens de l'AMAP.
		\amap\MembershipLib::fillCollection($data->cMembership);

		// L'état de la tête est celui de la colonne Règlement de la liste des adhérents, lu par la même
		// règle. Elle ne porte aucun geste de règlement : la configuration n'a pas à lire ses moyens.
		if($data->membership) {
			$cCustomer = new Collection([$data->e['id'] => $data->e]);
			\amap\MembershipLib::fillForCustomers($data->eStructure, $cCustomer);
			\amap\MembershipLib::fillPaymentForCustomers($data->eStructure, $cCustomer, $data->eStructure->conf(\amap\Configuration::class));
		}

		$cSubscription = \amap\SubscriptionLib::getByAmapAndCustomer($data->eStructure, $data->e);

		\amap\SubscriptionLib::fillContractProducts($cSubscription);
		\amap\SubscriptionRequestLib::fillCancelWaitingBySubscriptions($cSubscription);

		foreach($cSubscription as $eSubscription) {
			[$eSubscription['paymentModeEffective'], $eSubscription['invoicingEffective']] = \amap\SubscriptionLib::getPaymentMode($eSubscription);
		}

		\amap\SubscriptionDistributionLib::fillAmountsBySubscriptions($cSubscription);
		\amap\SubscriptionDistributionLib::fillDeliveredBySubscriptions($cSubscription);

		// Une souscription sans clé n'a aucun panier non retiré (`countNotCollectedBySubscriptions()`).
		$notCollected = \amap\SubscriptionDistributionLib::countNotCollectedBySubscriptions($cSubscription);

		foreach($cSubscription as $eSubscription) {
			$eSubscription['notCollected'] = $notCollected[$eSubscription['id']] ?? 0;
		}

		$data->e['cSubscription'] = $cSubscription;
		$data->e['cCustomerWallet'] = \amap\WalletLib::getByMember($data->e, $cSubscription);
		$data->e['cSubscriptionDistribution'] = \amap\SubscriptionDistributionLib::getAbsentBySubscriptions($cSubscription);

		$data->duties = $data->eStructure->conf(\amap\Configuration::class)->hasFeature('duties');
		$data->e['cVolunteer'] = $data->duties ? \amap\VolunteerLib::getByAmapAndCustomer($data->eStructure, $data->e) : new Collection();

		// Les chiffres de la tête : les contrats en cours, et les permanences.
		$cSubscriptionRunning = $cSubscription->find(fn(\amap\Subscription $eSubscription) => \amap\SubscriptionLib::isRunning($eSubscription));

		// Un contrat se compte une fois, et sans brouillon, comme dans la colonne Contrats de la liste
		// (`SubscriptionLib::fillRunningForCustomers()`) : deux souscriptions courent sur le même
		// contrat pendant un changement de formule, ou quand le bureau en inscrit deux (R-18). L'attente
		// n'y entre pas : une place attendue n'est pas un contrat en cours.
		$data->e['running'] = \amap\SubscriptionLib::countContractsRunning($cSubscriptionRunning->find(fn(\amap\Subscription $eSubscription) => $eSubscription['status'] !== \amap\Subscription::DRAFT), new Collection());

		// Quand la charte fixe un nombre, la tuile se lit contre lui sur la période de l'adhérent, celle de
		// « Mes permanences » (`VolunteerLib::getPeriodByCustomer()`). Le compte se tire de la liste de
		// l'onglet, qui porte les mêmes lignes sur toutes les dates : sans nombre, la tuile les compte toutes.
		$eConfiguration = $data->eStructure->conf(\amap\Configuration::class);

		// Un adhérent que le bureau dispense se lit comme dans une AMAP qui ne fixe aucun nombre, sa pastille
		// en plus. NULL quand l'AMAP ne tient pas les permanences : la roue n'a alors aucune dispense à poser.
		$data->e['dutyExempt'] = $data->duties ? \amap\DutyExemptionLib::isExempt($data->e) : NULL;
		$data->e['dutiesRequired'] = $data->e['dutyExempt'] ? NULL : $eConfiguration->getDutiesRequired();

		$period = ($data->e['dutiesRequired'] === NULL) ? NULL : \amap\VolunteerLib::getPeriodByMembership($data->membership ? $data->e['eMembership'] : new \amap\Membership());

		$data->e['dutiesOver'] = ($period !== NULL and $period['over']);

		$cVolunteerCounted = ($period === NULL)
			? $data->e['cVolunteer']
			: $data->e['cVolunteer']->find(fn(\amap\Volunteer $eVolunteer) => \amap\VolunteerLib::isInPeriod($eVolunteer['duty']['distribution']['shopDate']['deliveryDate'], $period));

		$data->e['dutiesPast'] = $cVolunteerCounted->find(fn(\amap\Volunteer $eVolunteer) => $eVolunteer['past'])->count();
		$data->e['dutiesUpcoming'] = $cVolunteerCounted->count() - $data->e['dutiesPast'];

		// Les contrats où le bureau inscrit cet adhérent ce jour-là, pesés comme les portes de l'accueil du
		// référent (`page/home.p.php`) : un retiré n'est plus inscrit, il est d'abord réintégré. Un contrat
		// qu'il tient déjà n'y est pas, comme sur son accueil : R-18 laisse le bureau l'y inscrire une
		// seconde fois depuis la fiche du contrat, pas le lui proposer comme un contrat à prendre.
		$contractsHeld = $cSubscriptionRunning
			->find(fn(\amap\Subscription $eSubscription) => $eSubscription['status'] !== \amap\Subscription::CANCELED)
			->getColumnCollection('contract')
			->getIds();

		$cContractEnroll = new Collection();

		if($data->e['status'] === \selling\Customer::ACTIVE) {

			// Une inscription se propose chez un producteur actif, quand les souscriptions de la fiche se
			// lisent chez ceux qui livrent encore (`SubscriptionLib::getByAmapAndCustomer()`) : deux
			// questions, donc deux lectures, dont les sous-sélections déléguées lisent les mêmes
			// structures. Les fondre mettrait deux règles dans une seule lecture.
			$cProducer = \amap\ProducerLib::getByAmap($data->eStructure);

			// Les places se comptent contrat par contrat, la règle des places prises n'ayant qu'un endroit
			// (`SubscriptionLib::fillPlacesLeft()`). Le coût suit les contrats ouverts de l'AMAP, jamais
			// le nombre de ses adhérents.
			\amap\ContractLib::fillPublishedByProducers($data->eStructure, $cProducer);

			foreach($cProducer as $eProducer) {
				$cContractEnroll->appendCollection($eProducer['cContractPublished']->find(fn(\amap\Contract $eContract) => (
					$eContract->assertEnroll() and
					in_array($eContract['id'], $contractsHeld, TRUE) === FALSE
				)));
			}

		}

		$data->e['cContractEnroll'] = $cContractEnroll;

		throw new AmapAction($data);

	}, addValidate: ['canManage', 'acceptAmap'])
	->update(propertiesUpdate: ['firstName', 'lastName', 'email', 'phone'], addValidate: ['canManage', 'acceptAmap'])
	->doUpdateProperties('doUpdate', ['firstName', 'lastName', 'email', 'phone'], fn($data) => throw new ReloadAction('amap', 'Customer::updated'), addValidate: ['canManage', 'acceptAmap'])
	/**
	 * L'adresse écrite dans la liste des adhérents (`origin` à `list`) ou sur la fiche (`customer`). Dans
	 * la liste, la réponse redessine le rang comme la liste le dessine : l'invitation et l'adhésion de
	 * l'adhérent, et ce que la liste passe à la case (`membershipCreate`). Sur la fiche, elle ne lit que
	 * l'invitation d'avant l'écriture, d'où la vue décide entre la ligne seule et le rechargement. L'AMAP
	 * est celle de la fiche, jamais une valeur postée.
	 */
	->write('doUpdateEmail', function($data) {

		$data->origin = (POST('origin') === 'customer') ? 'customer' : 'list';

		if($data->origin === 'customer') {
			$data->eInviteBefore = \selling\CustomerInviteLib::getByCustomer($data->e);
		}

		$fw = new FailWatch();

		$data->e->build(['email'], $_POST, new PropertyList('update'));

		// Dans une liste, le champ ne s'ouvre que sur une fiche sans adresse : vide, il effacerait l'adresse
		// écrite depuis l'affichage de la page. Sur la fiche, il porte l'adresse affichée, et le vider
		// l'efface comme le panneau « Modifier ses coordonnées » ; une adresse absente de l'envoi n'est
		// le geste de personne. Une adresse refusée par `build()` n'est pas posée et laisse celle de la base.
		if(
			$fw->ok() and
			$data->e['email'] === NULL and
			($data->origin !== 'customer' or post_exists('email') === FALSE)
		) {
			Fail::log('amap\Customer::email.empty');
		}

		$fw->validate();

		\selling\CustomerLib::update($data->e, ['email']);

		if($data->origin === 'customer') {
			throw new ViewAction($data);
		}

		$data->eStructure = \structure\StructureLib::getById($data->e['structure']);

		$cCustomer = new Collection([$data->e]);

		\selling\CustomerInviteLib::fillValidByCustomers($cCustomer);

		$membership = $data->eStructure->conf(\amap\Configuration::class)->hasFeature('membership');

		if($membership) {
			\amap\MembershipLib::fillForCustomers($data->eStructure, $cCustomer);
		}

		// La case de la liste porte aussi les gestes de règlement, qui lisent le règlement comme la liste.
		$data->eConfiguration = $membership ? \amap\MembershipLib::getPayConfiguration($data->eStructure) : new \amap\Configuration();

		if($data->eConfiguration->notEmpty()) {
			\amap\MembershipLib::fillPaymentForCustomers($data->eStructure, $cCustomer, $data->eConfiguration);
		}

		// La case de la liste porte la sortie de l'AMAP, qui lit les contrats en cours, et l'e-mail, qui
		// écarte l'adhésion expirée.
		\amap\SubscriptionLib::fillRunningForCustomers($cCustomer, \amap\SubscriptionLib::getRunningByAmapAndCustomers($data->eStructure, $cCustomer));
		\amap\CampaignLib::fillLapsed($data->eStructure, $cCustomer);

		$data->membershipCreate = \amap\MembershipLib::isCreatable($data->eStructure);

		$data->without = \amap\CustomerLib::countWithout($data->eStructure, $membership);

		throw new ViewAction($data);

	}, validate: ['canUpdate', 'acceptUpdate'], addValidate: ['canManage', 'acceptAmap'])
	->doUpdateProperties('doUpdatePhone', ['phone'], fn($data) => throw new ViewAction($data), addValidate: ['canManage', 'acceptAmap'])
	// La porte de l'état se pose dans le corps : rouvert sur un adhérent sorti, par le rechargement qui
	// suit la sortie en page entière ou par son adresse, le panneau mène à l'écran d'origine. Une fiche
	// fusionnée garde son refus, que `acceptUpdate` pose avant le corps.
	->read('retire', function($data) use ($getUrlByOrigin) {

		if($data->e->acceptAmapRetired()) {
			throw new RedirectAction($getUrlByOrigin(GET('origin'), $data->e), httpStatus: 'HTTP/1.1 302 Found');
		}

		$data->e->validate('acceptAmapRetire');

		$data->eStructure = \structure\StructureLib::getById($data->e['structure']);

		\amap\CustomerLib::prepareRetire($data->eStructure, $data->e);

		$data->referents = count(\amap\ReferentLib::getProducerIdsByAmapAndUser($data->eStructure, $data->e['user']));

		// La page entière seule poste l'origine : le panneau recharge l'écran qu'il recouvre.
		if(Route::getRequestedWith() === 'ajax') {
			$data->e['origin'] = NULL;
		} else {
			$data->e['origin'] = match(GET('origin')) {
				'list' => 'list',
				default => 'customer'
			};
		}

		throw new ViewAction($data);

	}, validate: ['canUpdate', 'acceptUpdate'], addValidate: ['canManage', 'acceptAmap'])
	->write('doRetire', function($data) use ($getUrlByOrigin) {

		$data->eStructure = \structure\StructureLib::getById($data->e['structure']);

		\amap\CustomerLib::prepareRetire($data->eStructure, $data->e);

		$fw = new FailWatch();

		\amap\CustomerLib::retire($data->eStructure, $data->e, $_POST, POST('notify', 'bool'));

		$fw->validate();

		// Sans origine postée, le panneau se recharge sur l'écran qu'il recouvre. La page entière en poste
		// une : recharger son adresse rouvrirait la sortie fermée.
		if(POST('origin') === '') {
			throw new ReloadAction('amap', 'Customer::retired');
		}

		throw new RedirectAction($getUrlByOrigin(POST('origin'), $data->e, 'amap\Customer::retired'), httpStatus: 'HTTP/1.1 302 Found');

	}, validate: ['canUpdate', 'acceptUpdate'], addValidate: ['canManage', 'acceptAmap', 'acceptAmapRetire'])
	->write('doRestore', function($data) {

		$data->eStructure = \structure\StructureLib::getById($data->e['structure']);

		$canceled = \amap\CustomerLib::restore($data->eStructure, $data->e);

		$success = ($canceled > 0) ? 'Customer::restoredCanceled' : 'Customer::restored';

		// ⚠️ Le dernier retiré réintégré depuis l'onglet des retirés, cet onglet n'existe plus. En ajax, le
		// message ne voyage pas dans l'adresse rechargée : c'est l'action qui mène à la liste active,
		// message compris. Depuis la fiche, qui existe toujours, elle se recharge.
		if(
			POST('origin') === 'list' and
			\selling\CustomerLib::getCountsByStructure($data->e['structure'])[\selling\Customer::INACTIVE] === 0
		) {
			throw new RedirectAction(\structure\StructureUi::urlAmapCustomers($data->e['structure']).'?success=amap\\'.$success);
		}

		throw new ReloadAction('amap', $success);

	}, validate: ['canUpdate', 'acceptUpdate'], addValidate: ['canManage', 'acceptAmap', 'acceptAmapRestore'])
	/**
	 * La dispense des permanences, posée et retirée depuis la roue de la fiche ou de la ligne. L'AMAP de la
	 * dispense est celle de la fiche, jamais une valeur postée. Une AMAP qui ne tient pas les permanences
	 * n'en pose ni n'en retire : la roue ne les propose pas.
	 */
	->write('doExemptDuties', function($data) {

		if(\structure\StructureLib::getById($data->e['structure'])->conf(\amap\Configuration::class)->hasFeature('duties') === FALSE) {
			throw new NotExpectedAction('Duties are off');
		}

		// Une fiche retirée, ou absorbée par une fusion, est inactive : elle ne se dispense plus.
		if($data->e['status'] !== \selling\Customer::ACTIVE) {
			throw new NotExpectedAction('Customer is not active');
		}

		\amap\DutyExemptionLib::exempt($data->e);

		throw new ReloadAction('amap', 'Customer::dutiesExempted');

	}, validate: ['canUpdate', 'acceptUpdate'], addValidate: ['canManage', 'acceptAmap'])
	->write('doUnexemptDuties', function($data) {

		if(\structure\StructureLib::getById($data->e['structure'])->conf(\amap\Configuration::class)->hasFeature('duties') === FALSE) {
			throw new NotExpectedAction('Duties are off');
		}

		\amap\DutyExemptionLib::unexempt($data->e);

		throw new ReloadAction('amap', 'Customer::dutiesUnexempted');

	}, validate: ['canUpdate', 'acceptUpdate'], addValidate: ['canManage', 'acceptAmap'])
	// Les gestes de la barre de sélection de la liste, sur les adhérents d'une page de la liste
	// (`CustomerLib::validateCollection()`).
	->writeCollection('doInviteCollection', function($data) {

		\amap\CustomerLib::validateCollection($data->c);

		\amap\CustomerLib::inviteCollection($data->c);

		throw new ReloadAction('amap', 'Customer::invitedCollection', ['count' => $data->c->count()]);

	}, addValidate: ['canManage', 'acceptAmapInvite', 'acceptInvite'])
	->writeCollection('doRenewCollection', function($data) {

		$eStructure = \amap\CustomerLib::validateCollection($data->c);

		\amap\MembershipLib::getNew($eStructure)->validate('canCreate', 'acceptCreate');

		\amap\MembershipLib::renewCollection($eStructure, $data->c);

		throw new ReloadAction('amap', 'Customer::renewedCollection', ['count' => $data->c->count()]);

	}, addValidate: ['canManage', 'acceptAmap'])
	// « Marquer réglées », de la barre et de la roue : toutes les cotisations dues de chaque adhérent,
	// l'adhésion en cours et son renouvellement ensemble, comme la colonne Reste dû les additionne. Elles
	// se règlent aujourd'hui, sous le moyen que la ligne montre (`Membership::getPayMethod()`). Un adhérent
	// qui n'en doit plus aucune, ou une cotisation qui ne se marque plus réglée d'ici, refuse le lot avant
	// toute écriture.
	->writeCollection('doPayMembershipCollection', function($data) {

		$eStructure = \amap\CustomerLib::validateCollection($data->c);

		$cMembership = \amap\MembershipLib::getDueByCustomers($eStructure, $data->c);

		\amap\MembershipLib::validateDueByCustomers($data->c, $cMembership, 'amap\Membership::payCollection');
		\amap\MembershipLib::fillCollection($cMembership);
		\amap\MembershipLib::validatePay($cMembership);

		\amap\MembershipLib::payCollection($cMembership);

		throw new ReloadAction('amap', 'Membership::paidCollection', ['count' => $cMembership->count()]);

	}, addValidate: ['canManage', 'acceptAmap'])
	// « Changer le moyen de règlement », de la barre et de la roue, sur toutes les cotisations dues de
	// chaque adhérent, sous les mêmes refus que « Marquer réglées ».
	->writeCollection('doUpdateMembershipMethodCollection', function($data) {

		$eStructure = \amap\CustomerLib::validateCollection($data->c);

		$cMembership = \amap\MembershipLib::getDueByCustomers($eStructure, $data->c);

		\amap\MembershipLib::validateDueByCustomers($data->c, $cMembership, 'amap\Membership::updateMethodCollection');
		\amap\MembershipLib::fillCollection($cMembership);

		$cMembership->validate('acceptUpdateMethod', onFail: fn() => throw new FailAction('amap\Membership::updateMethodCollection'));

		$fw = new FailWatch();

		\amap\MembershipLib::buildMethodCollection($cMembership, $_POST);

		$fw->validate();

		\amap\MembershipLib::updateMethodCollection($cMembership);

		throw new ReloadAction('amap', 'Membership::methodUpdatedCollection', ['count' => $cMembership->count()]);

	}, addValidate: ['canManage', 'acceptAmap'])
	// « Enregistrer l'adhésion », depuis la barre de la liste des adhérents, par le panneau du lot. Sur
	// cette page de fiches, `doCreateCollection` se lirait comme la création d'adhérents.
	->writeCollection('doCreateMembershipCollection', function($data) {

		$eStructure = \amap\CustomerLib::validateCollection($data->c);

		\amap\MembershipLib::getNew($eStructure)->validate('canCreate', 'acceptCreate');

		$cMembership = \amap\MembershipLib::createCollection($eStructure, $data->c, $_POST);

		$eMembershipFirst = $cMembership->first();

		if($eMembershipFirst['paid']) {
			\amap\MembershipLib::payCreated($cMembership);
		}

		throw new ReloadAction('amap', 'Customer::membershipCreatedCollection', [
			'count' => $cMembership->count(),
			'due' => ($eMembershipFirst['amount'] > 0.0),
			'paid' => $eMembershipFirst['paid']
		]);

	}, addValidate: ['canManage', 'acceptAmap'])
	// « Sortir de l'AMAP », par le panneau du lot, qui poste ses seuls sortants. Le partage se refait sur la
	// base : un sortant qui a pris un contrat depuis reste, nommé par le message.
	->writeCollection('doRetireCollection', function($data) {

		$eStructure = \amap\CustomerLib::validateCollection($data->c);

		[$cCustomerRetire, $cCustomerStay] = \amap\CustomerLib::prepareRetireCollection($eStructure, $data->c);

		$retired = \amap\CustomerLib::retireCollection($eStructure, $cCustomerRetire, POST('notify', 'bool'));

		// Rien n'a changé : le panneau reste ouvert et le dit en information, pas en succès.
		if($retired === 0) {
			$data->cCustomerStay = $cCustomerStay;
			throw new ViewAction($data, ':doRetireCollection');
		}

		throw new ReloadAction('amap', 'Customer::retiredCollection', [
			'count' => $retired,
			'stay' => $cCustomerStay->makeArray(fn(\selling\Customer $eCustomer) => $eCustomer->getName())
		]);

	}, addValidate: ['canManage', 'acceptAmap', 'acceptAmapRetire']);

// Le panneau du lot, sous les gardes de l'écriture qu'il prépare : la paire de `writeCollection()`, qui
// refuse une fiche fusionnée, puis celles que `doCreateMembershipCollection` ajoute.
new Page()
	->get('createMembershipCollection', function($data) {

		$data->c = \selling\CustomerLib::getByIds(GET('ids', 'array'));

		if($data->c->empty()) {
			throw new NotExistsAction('selling\Customer');
		}

		$data->c->validate('canWrite', 'acceptWrite', 'canManage', 'acceptAmap');

		$eStructure = \amap\CustomerLib::validateCollection($data->c);

		$data->e = \amap\MembershipLib::getNew($eStructure);
		$data->e->validate('canCreate', 'acceptCreate');

		\amap\MembershipLib::fillDefaults($data->e);

		$data->cMethod = \amap\ConfigurationLib::getMembershipMethodsOffice($data->e['eConfiguration']);

		throw new ViewAction($data);

	})
	// Le panneau de « Sortir de l'AMAP », sous les gardes de `doRetireCollection`. Il ne lit que la
	// sélection et l'AMAP de ses fiches, et n'écrit rien.
	->get('retireCollection', function($data) {

		$data->c = \selling\CustomerLib::getByIds(GET('ids', 'array'));

		if($data->c->empty()) {
			throw new NotExistsAction('selling\Customer');
		}

		$data->c->validate('canWrite', 'acceptWrite', 'canManage', 'acceptAmap', 'acceptAmapRetire');

		$data->eStructure = \amap\CustomerLib::validateCollection($data->c);

		[$data->cCustomerRetire, $data->cCustomerStay] = \amap\CustomerLib::prepareRetireCollection($data->eStructure, $data->c);

		$users = $data->cCustomerRetire
			->find(fn(\selling\Customer $eCustomer) => $eCustomer['user']->notEmpty())
			->makeArray(fn(\selling\Customer $eCustomer) => $eCustomer['user']['id']);

		$data->referents = \amap\ReferentLib::getUserIdsByAmapAndUsers($data->eStructure, $users);

		throw new ViewAction($data);

	});
?>
