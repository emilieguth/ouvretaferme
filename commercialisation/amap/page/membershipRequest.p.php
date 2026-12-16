<?php
/**
 * Le formulaire public, servi sans connexion.
 *
 * ⚠️ Deux pages, et c'est la première qui n'appelle pas `\user\ConnectionLib::checkLogged()` : un
 * foyer qui découvre l'AMAP n'a pas de compte, c'est précisément ce que le formulaire lui ouvre. La
 * porte n'est donc pas l'utilisateur mais l'état du collectif, posé sur `acceptCreate()` que
 * `ModuleApi` lira aussi.
 */
$start = function($data) {

	$data->eStructure = \structure\StructureLib::getById(GET('id'))->validate('isAmap');

	// Le parcours se lit sans connexion : l'AMAP de l'adresse s'ouvre sans migrer, et le formulaire n'y lit que ce
	// qu'elle publie et n'y écrit que la demande du foyer.
	\structure\StructureLib::connectDatabase($data->eStructure, migrate: FALSE);

	$data->eConfiguration = \amap\ConfigurationLib::readByStructure($data->eStructure);

	if($data->eConfiguration->hasFeature('form') === FALSE) {
		throw new NotExistsAction('amap\MembershipRequest');
	}

	// Chaque page du parcours pèse la création, la confirmation et le renvoi compris : sur un collectif
	// fermé, rien de ce qui suit ne mène plus à une adhésion, et le foyer lit pourquoi plutôt qu'une
	// page introuvable. La demande se pose sans `getNew()`, qui compte les foyers et les contrats
	// complets, ce que la porte ne lit pas.
	if($data->eStructure->active() === FALSE) {
		\amap\CustomerLib::redirectClosed($data->eStructure);
	}

	new \amap\MembershipRequest([
		'amap' => $data->eStructure,
		'eConfiguration' => $data->eConfiguration
	])->validate('acceptCreate');

};

// La carte du collectif, en tête de chaque page publique du parcours : le foyer reconnaît où il est
// arrivé du formulaire au lien de l'e-mail.
$prepareHeader = function($data) {

	// `PointLib::getByStructure()` range ses points par type : la page publique les montre à la
	// suite, le foyer n'ayant pas à savoir ce qui distingue un retrait d'une livraison.
	$data->cPoint = new Collection();

	foreach(\shop\PointLib::getByStructure($data->eStructure) as $cPointType) {
		$data->cPoint->mergeCollection($cPointType);
	}

	$data->producers = \amap\ProducerLib::getCountsByAmap($data->eStructure)[\amap\Producer::ACTIVE];

};

new \amap\MembershipRequestPage($start)
	->getCreateElement(fn($data) => \amap\MembershipRequestLib::getNew($data->eStructure, $data->eConfiguration, $data->eUserOnline))
	->get('/amap/{id@int}/adherer', function($data) use ($prepareHeader) {

		$prepareHeader($data);

		$data->e = \amap\MembershipRequestLib::getNew($data->eStructure, $data->eConfiguration);
		$data->e['membershipEndAt'] = \amap\MembershipLib::getDefaultEndAt($data->eConfiguration, \Clock::date());

		if($data->eUserOnline->notEmpty()) {
			\amap\MembershipRequestLib::fillIdentity($data->e, $data->eUserOnline);
		}

		throw new AmapBaseAction($data);

	})
	// ⚠️ `validate: ['acceptCreate']` et non la paire par défaut : `canCreate()` retombe sur
	// `canRead()` (`framework/core/Data.php`), qui demande d'administrer l'AMAP, et aucun envoi
	// anonyme ne passerait. L'état du collectif est la seule porte, et elle est sur l'élément.
	->doCreate(
		fn($data) => throw new ViewAction($data, ':doCreate'),
		page: '/amap/{id@int}/adherer/:doCreate',
		validate: ['acceptCreate']
	);

// Le lien de l'e-mail, suivi sans connexion comme le formulaire, et la même page quel que soit le
// jeton : un lien inconnu, expiré ou déjà suivi ne dit rien d'autre que ce que la personne voit.
new Page($start)
	->get('/amap/{id@int}/adherer/confirmer', function($data) use ($prepareHeader) {

		$prepareHeader($data);

		$data->e = \amap\MembershipRequestLib::getByToken($data->eStructure, $data->eConfiguration, GET('token'));

		// Le jeton prouve l'adresse : le foyer qui revient par son lien après la décision du bureau la
		// lit, ce que l'e-mail de décision lui a déjà dit, et apprend où entrer quand elle l'accepte.
		// Seule une demande en attente dont le délai est passé rend un lien périmé.
		if($data->e->notEmpty() and $data->e->acceptConfirm()) {

			\amap\MembershipRequestLib::confirm($data->e);

			// L'AMAP complète se pèse au moment où le lien est suivi, comme l'envoi la pèse au formulaire
			// (`MembershipRequestLib::getNew()`) : une place a pu se libérer ou se prendre entre les deux.
			$data->e['collectiveFull'] = $data->eConfiguration->isCollectiveFull(\selling\CustomerLib::getCountsByStructure($data->eStructure)[\selling\Customer::ACTIVE]);

		} else if($data->e->empty() or $data->e['status'] === \amap\MembershipRequest::WAITING) {
			$data->e = new \amap\MembershipRequest();
		} else if($data->e['status'] === \amap\MembershipRequest::ACCEPTED) {
			$data->e['hasAccount'] = \user\UserLib::getByEmail($data->e['email'], ['id'])->notEmpty();
		}

		throw new AmapBaseAction($data);

	})
	// Le renvoi ne lit rien de la requête : la demande est celle que cette session a envoyée. Sans
	// demande à renvoyer, la réponse est celle d'un renvoi parti, pour que la page ne dise jamais
	// d'une adresse qu'elle est connue ou confirmée. La minute qui suit le formulaire se refuse avant
	// toute lecture, pour la même raison.
	->post('/amap/{id@int}/adherer/:doResend', function($data) {

		$fw = new FailWatch();

		\amap\MembershipRequestLib::checkResendAfterSubmit($data->eStructure);

		$fw->validate();

		$e = \amap\MembershipRequestLib::getBySession($data->eStructure, $data->eConfiguration);

		if($e->notEmpty() and $e->acceptResend()) {

			$fw = new FailWatch();

			\amap\MembershipRequestLib::resend($e);

			$fw->validate();

		}

		throw new ViewAction($data);

	});

// L'entrée dans l'AMAP, depuis l'e-mail d'acceptation comme depuis la carte de l'accueil. La
// connexion ramène ici, et non sur l'accueil : c'est aussi le chemin de qui vient de changer de compte.
new Page(function($data) {

	\user\ConnectionLib::checkLogged(\Lime::getHostUrl().\amap\HomeUi::urlEnter(new \structure\Structure(['id' => GET('id', 'int')])));

})
	->get('/amap/{id@int}/entrer', function($data) use ($prepareHeader) {

		$data->eStructure = \structure\StructureLib::getById(GET('id'))->validate('isAmap');
		\amap\CustomerLib::validateSpace($data->eStructure, $data->eUserOnline);

		$eUser = \user\ConnectionLib::getOnline();

		\amap\MembershipRequestLib::enter($data->eStructure, $eUser);

		// La porte de l'accueil de l'AMAP (`page/home.p.php`), qui sert aussi l'adhérent retiré, pour ce
		// qu'il doit encore. Un compte qui ne la passe pas après `enter()` n'est pas celui d'une demande
		// acceptée ici : il est renvoyé à son invitation s'il en a une, le bureau à la gestion, et sinon
		// la page lui dit où en est son compte, au lieu d'une page introuvable.
		$eCustomer = \selling\CustomerLib::getByUserAndStructure($eUser, $data->eStructure);

		if(
			$eCustomer->notEmpty() and
			($eCustomer->acceptAmapHome() or $eCustomer->acceptAmapRetired())
		) {
			throw new RedirectAction(\amap\HomeUi::url($data->eStructure), httpStatus: 'HTTP/1.1 302 Found');
		}

		// L'adhérent que le bureau a inscrit et invité est le bon compte : il lui reste à accepter. Le
		// bureau qui veut adhérer passe par là aussi (« Ajouter un adhérent »), d'où l'invitation avant
		// la gestion.
		$eInvite = \amap\CustomerLib::getInviteByUser($data->eStructure, $eUser);

		if($eInvite->notEmpty()) {
			throw new RedirectAction($eInvite->getLink(), httpStatus: 'HTTP/1.1 302 Found');
		}

		if($data->eStructure->canManage()) {
			throw new RedirectAction(\structure\StructureUi::urlAmapDashboard($data->eStructure), httpStatus: 'HTTP/1.1 302 Found');
		}

		$data->eConfiguration = $data->eStructure->conf(\amap\Configuration::class);
		$prepareHeader($data);

		// Une adresse se rattache au compte qui la porte, vérifiée ou non (décidé le 2026-10-12) : la
		// demande qui attend sous cette adresse est celle du compte. Une demande non confirmée n'est pas
		// chez le bureau, et le formulaire repassé en renvoie le lien (`MembershipRequestLib::create()`).
		$data->eMembershipRequestWaiting = \amap\MembershipRequestLib::getWaitingByEmail($data->eStructure, $data->eConfiguration, $eUser['email']);

		if(
			$data->eMembershipRequestWaiting->notEmpty() and
			$data->eMembershipRequestWaiting['confirmedAt'] === NULL
		) {
			$data->eMembershipRequestWaiting = new \amap\MembershipRequest();
		}

		$data->formOpen = \amap\MembershipRequestLib::isOpen($data->eStructure, $data->eConfiguration);

		throw new AmapBaseAction($data);

	});

new \structure\StructurePage()
	->applyElement(fn($data, \structure\Structure $e) => \structure\StructureLib::connectDatabase($e, migrate: $e->canRead()))
	->read('/ferme/{id}/demandes', function($data) {

		$data->eStructure = $data->e;
		$data->help = \amap\StartLib::hasHelp($data->eStructure);
		$data->eConfiguration = $data->eStructure->conf(\amap\Configuration::class);

		// Le refus du réglage du formulaire éteint (`configuration.p.php`) : sans formulaire, aucune
		// demande ne peut arriver, et l'entrée de la page quitte le menu (`MenuLib::getAmapGroupMenus()`).
		if($data->eConfiguration->hasFeature('form') === FALSE) {
			throw new NotExistsAction('amap\MembershipRequest');
		}

		$data->tab = GET('tab', [\amap\MembershipRequest::WAITING, \amap\MembershipRequest::ACCEPTED, \amap\MembershipRequest::REFUSED], \amap\MembershipRequest::WAITING);

		// Seules les demandes en attente se tranchent en lot.
		$data->select = ($data->tab === \amap\MembershipRequest::WAITING and GET('select', 'bool'));

		$data->membership = $data->eConfiguration->hasFeature('membership');

		$data->counts = \amap\MembershipRequestLib::getCounts($data->eStructure);
		$data->households = \selling\CustomerLib::getCountsByStructure($data->eStructure)[\selling\Customer::ACTIVE];

		// Sur un collectif plein, le bureau lit l'ordre d'arrivée pour choisir qui entre quand une place est libre.
		$data->ranked = ($data->tab === \amap\MembershipRequest::WAITING and $data->eConfiguration->isCollectiveFull($data->households));

		$data->cMembershipRequest = \amap\MembershipRequestLib::getByAmap($data->eStructure, $data->tab);
		\amap\MembershipRequestLib::fillContracts($data->cMembershipRequest);
		\amap\MembershipRequestLib::fillMembershipReused($data->cMembershipRequest);
		\amap\MembershipRequestLib::fillHouseholds($data->eStructure, $data->cMembershipRequest);

		if($data->tab === \amap\MembershipRequest::WAITING) {
			\amap\MembershipRequestLib::fillMembershipCovered($data->eStructure, $data->cMembershipRequest);
		} else {
			\amap\SubscriptionInvitationLib::fillByMembershipRequests($data->cMembershipRequest);
		}

		throw new AmapAction($data);

	}, validate: ['canManage', 'isAmap']);

/**
 * La sélection de la liste, lue pour son panneau : le droit d'abord, puis une seule AMAP et le formulaire
 * allumé, enfin les demandes que le bureau voit. Une demande non confirmée ne paraît pas dans la liste,
 * et se refuse après le droit, pour que la différence de réponse ne dise rien d'une demande d'autrui.
 */
$getCollection = function(string $right): Collection {

	$cMembershipRequest = \amap\MembershipRequestLib::getByIds(GET('ids', 'array'));

	if($cMembershipRequest->empty()) {
		throw new NotExistsAction('amap\MembershipRequest');
	}

	$cMembershipRequest->validate($right);

	$eStructure = \amap\MembershipRequestLib::validateCollection($cMembershipRequest);
	$eConfiguration = \amap\ConfigurationLib::readByStructure($eStructure);

	if($eConfiguration->hasFeature('form') === FALSE) {
		throw new NotExistsAction('amap\MembershipRequest');
	}

	if($cMembershipRequest->find(fn(\amap\MembershipRequest $e) => $e['confirmedAt'] === NULL)->notEmpty()) {
		throw new NotExpectedAction('Unconfirmed membership request');
	}

	\amap\MembershipRequestLib::prepareCollection($cMembershipRequest, $eConfiguration);

	return $cMembershipRequest;

};

new Page(function($data) {

	\user\ConnectionLib::checkLogged();

})
	->get('acceptCollection', function($data) use ($getCollection) {

		$data->cMembershipRequest = $getCollection('canAccept');
		$data->eStructure = $data->cMembershipRequest->first()['amap'];

		// Une demande dont le tarif reste à choisir s'accepte depuis sa ligne, où le bureau le choisit.
		$data->c = $data->cMembershipRequest->find(fn(\amap\MembershipRequest $e) => $e->acceptAccept() and $e->isPriceChosenOnAccept($e['eConfiguration']) === FALSE);

		// Comme l'annulation de plusieurs dates : rien à trancher, par le rechargement qui suit la réponse
		// ou par l'adresse, mène à la liste.
		if($data->c->empty()) {
			throw new RedirectAction(\amap\MembershipRequestUi::urlList($data->eStructure), httpStatus: 'HTTP/1.1 302 Found');
		}

		$data->counts = \amap\MembershipRequestLib::getCounts($data->eStructure);
		$data->households = \selling\CustomerLib::getCountsByStructure($data->eStructure)[\selling\Customer::ACTIVE];

		\amap\MembershipRequestLib::fillContractFull($data->eStructure, $data->c);

		// Une seule demande ouvre son propre panneau, comme une seule date à annuler
		// (`distribution.p.php`), après les gardes de la sélection que ce panneau rejoue.
		if($data->cMembershipRequest->count() === 1) {

			$data->e = $data->c->first();
			$data->e['origin'] = NULL;
			$data->cContractFull = $data->e['cContractFull'];

			throw new ViewAction($data, ':accept');

		}

		throw new ViewAction($data);

	})
	->get('refuseCollection', function($data) use ($getCollection) {

		$data->cMembershipRequest = $getCollection('canRefuse');
		$data->eStructure = $data->cMembershipRequest->first()['amap'];

		$data->c = $data->cMembershipRequest->find(fn(\amap\MembershipRequest $e) => $e->acceptRefuse());

		if($data->c->empty()) {
			throw new RedirectAction(\amap\MembershipRequestUi::urlList($data->eStructure), httpStatus: 'HTTP/1.1 302 Found');
		}

		if($data->cMembershipRequest->count() === 1) {

			$data->e = $data->c->first();
			$data->e['origin'] = NULL;

			throw new ViewAction($data, ':refuse');

		}

		$data->households = \selling\CustomerLib::getCountsByStructure($data->eStructure)[\selling\Customer::ACTIVE];

		throw new ViewAction($data);

	});

/**
 * L'écran d'où part la réponse du bureau en page entière, faute d'un écran dessous à recharger : son
 * accueil ou la page des demandes. Une origine inconnue mène à la page des demandes, dont l'adresse
 * garde sa propre porte.
 */
$getUrlByOrigin = function(string $origin, \amap\MembershipRequest $eMembershipRequest, string $success = ''): string {

	$url = match($origin) {
		'dashboard' => \structure\StructureUi::urlAmapDashboard($eMembershipRequest['amap']),
		default => \amap\MembershipRequestUi::urlList($eMembershipRequest['amap'])
	};

	return $url.($success !== '' ? '?success='.urlencode($success) : '');

};

/**
 * L'origine que la page entière poste, la seule à la poster : le panneau recharge l'écran qu'il
 * recouvre. Les deux lectures s'ouvrent en `data-ajax`, et ne sont une page entière que par leur
 * adresse tapée ou rechargée.
 */
$getOrigin = function(): ?string {

	if(Route::getRequestedWith() === 'ajax') {
		return NULL;
	}

	return match(GET('origin')) {
		'dashboard' => 'dashboard',
		default => 'list'
	};

};

new \amap\MembershipRequestPage(function($data) {

	\user\ConnectionLib::checkLogged();

})
	->applyElement(function($data, \amap\MembershipRequest $e) {

		$e['eConfiguration'] = \amap\ConfigurationLib::readByStructure($e['amap']);

	})
	// Après le droit de chaque demande, jugé par `writeCollection()`. `MembershipRequestLib` juge leur
	// état sous verrou et répond à une page restée ouverte par l'alerte de la demande tranchée.
	->applyCollection(function($data, Collection $c) {

		$eStructure = \amap\MembershipRequestLib::validateCollection($c);
		\amap\MembershipRequestLib::prepareCollection($c, \amap\ConfigurationLib::readByStructure($eStructure));

	})
	// La porte de l'état se pose dans le corps des deux lectures : rouverte sur la demande que sa paire
	// vient de trancher, par le rechargement qui suit la réponse en page entière ou par son adresse, la
	// lecture mène à l'écran d'origine. Le formulaire éteint ferme la demande comme l'écran des demandes,
	// et garde son refus, comme une demande non confirmée.
	->read('accept', function($data) use ($getUrlByOrigin, $getOrigin) {

		if(
			$data->e['status'] === \amap\MembershipRequest::ACCEPTED and
			$data->e['amap']->conf(\amap\Configuration::class)->hasFeature('form')
		) {
			throw new RedirectAction($getUrlByOrigin(GET('origin'), $data->e), httpStatus: 'HTTP/1.1 302 Found');
		}

		$data->e->validate('acceptAccept');

		$data->e['origin'] = $getOrigin();

		$data->counts = \amap\MembershipRequestLib::getCounts($data->e['amap']);
		$data->households = \selling\CustomerLib::getCountsByStructure($data->e['amap'])[\selling\Customer::ACTIVE];
		$data->cContractFull = \amap\ContractWaitingLib::getFullByMembershipRequest($data->e);
		\amap\MembershipRequestLib::fillMembershipCovered($data->e['amap'], new Collection([$data->e]));

		throw new ViewAction($data);

	}, validate: ['canAccept'])
	->read('refuse', function($data) use ($getUrlByOrigin, $getOrigin) {

		if(
			$data->e['status'] === \amap\MembershipRequest::REFUSED and
			$data->e['amap']->conf(\amap\Configuration::class)->hasFeature('form')
		) {
			throw new RedirectAction($getUrlByOrigin(GET('origin'), $data->e), httpStatus: 'HTTP/1.1 302 Found');
		}

		$data->e->validate('acceptRefuse');

		$data->e['origin'] = $getOrigin();

		throw new ViewAction($data);

	}, validate: ['canRefuse'])
	->write('doAccept', function($data) use ($getUrlByOrigin) {

		$fw = new FailWatch();

		// Ce que le panneau a lu pour décider s'il fallait choisir un tarif, que la construction relit.
		\amap\MembershipRequestLib::fillMembershipCovered($data->e['amap'], new Collection([$data->e]));

		$data->e->build(\amap\MembershipRequestLib::getPropertiesAccept($data->e), $_POST);

		$fw->validate();

		\amap\MembershipRequestLib::accept($data->e);

		// Sans origine postée, le panneau se recharge sur l'écran qu'il recouvre. La page entière en poste
		// une : recharger son adresse rouvrirait la demande tranchée.
		if(POST('origin') === '') {
			throw new ReloadAction('amap', 'MembershipRequest::accepted');
		}

		throw new RedirectAction($getUrlByOrigin(POST('origin'), $data->e, 'amap\MembershipRequest::accepted'), httpStatus: 'HTTP/1.1 302 Found');

	}, validate: ['canAccept'])
	->write('doRefuse', function($data) use ($getUrlByOrigin) {

		$fw = new FailWatch();

		$data->e->build(\amap\MembershipRequestLib::getPropertiesUpdate(), $_POST);

		$fw->validate();

		\amap\MembershipRequestLib::refuse($data->e);

		// Comme l'acceptation.
		if(POST('origin') === '') {
			throw new ReloadAction('amap', 'MembershipRequest::refused');
		}

		throw new RedirectAction($getUrlByOrigin(POST('origin'), $data->e, 'amap\MembershipRequest::refused'), httpStatus: 'HTTP/1.1 302 Found');

	}, validate: ['canRefuse'])
	->writeCollection('doAcceptCollection', function($data) {

		// La barre ne poste pas une demande dont le tarif reste à choisir : il se choisit sur sa ligne.
		if($data->c->find(fn(\amap\MembershipRequest $e) => $e->isPriceChosenOnAccept($e['eConfiguration']))->notEmpty()) {
			throw new NotExpectedAction('Membership request without price');
		}

		$accepted = \amap\MembershipRequestLib::acceptCollection($data->c);

		throw new ReloadAction('amap', 'MembershipRequest::acceptedCollection', ['count' => $accepted]);

	}, validate: ['canAccept'])
	->writeCollection('doRefuseCollection', function($data) {

		$fw = new FailWatch();

		foreach($data->c as $e) {
			$e->build(\amap\MembershipRequestLib::getPropertiesUpdate(), $_POST);
		}

		$fw->validate();

		$refused = \amap\MembershipRequestLib::refuseCollection($data->c);

		throw new ReloadAction('amap', 'MembershipRequest::refusedCollection', ['count' => $refused]);

	}, validate: ['canRefuse']);
?>
