<?php
/**
 * Les inscriptions aux postes de permanence (lot F2) : le bureau inscrit et désinscrit depuis le
 * panneau d'un poste, l'adhérent depuis son écran « Mes permanences ».
 *
 * Les deux acteurs passent par la même chaîne, et c'est `Volunteer::canWrite()` qui les distingue :
 * le bureau jusqu'au jour de la distribution, l'adhérent jusqu'à `dutySignupDays` jours avant, et
 * seulement quand l'AMAP le laisse s'inscrire lui-même.
 */
/**
 * Ce que « Mes permanences » montre d'un adhérent, préparé ici une fois pour la page et pour la réponse
 * de ses gestes : la réponse doit rendre exactement ce qu'un rechargement rendrait.
 *
 * La liste comptée et son compte se bornent à la période de l'adhérent (`VolunteerLib::getPeriodByCustomer()`),
 * celle sur laquelle la charte compte les permanences qu'elle demande (`dutiesRequired`). Une adhésion
 * échue se dit au passé (`period['over']`), avec le geste qui la renouvelle quand le formulaire
 * d'adhésion s'ouvre (`membershipRequestOpen`, arbitrage A9 du 21/11). Ce que l'adhérent tient après la
 * fin de son adhésion se range à part (`cVolunteerAfter`), et la carte de tête prend la première
 * permanence à venir des deux : tout poste pris se voit et se défait sur la page.
 *
 * « Où il manque du monde » ne se rend qu'en inscription libre : en mode bureau, l'adhérent ne peut
 * rien en faire, et lui montrer des places qu'il ne peut pas prendre est une impasse.
 */
$prepareCustomer = function($data) {

	[$data->period, $data->cVolunteer, $data->dutiesRequired, $data->counts] = \amap\VolunteerLib::getPeriodForSpace($data->eConfiguration, $data->eCustomer);
	$data->cVolunteerAfter = \amap\VolunteerLib::getAfterPeriodByCustomer($data->eConfiguration, $data->eCustomer, $data->period);
	$data->eVolunteerNext = \amap\VolunteerLib::getNext($data->cVolunteer, $data->cVolunteerAfter);

	if($data->period['over']) {
		$data->eConfiguration['membershipRequestOpen'] = \amap\MembershipRequestLib::isOpen($data->eStructure, $data->eConfiguration);
	}

	$cSubscription = \amap\SubscriptionLib::getRunningByAmapAndCustomer($data->eStructure, $data->eCustomer);

	[$data->cDutyOpen, $data->cDistributionOpen, $data->distributionsLater, $data->cPointOpen] = \amap\VolunteerLib::getOpenListByCustomer($data->eConfiguration, $data->eCustomer, $cSubscription);

};

new Page(function($data) {

		\user\ConnectionLib::checkLogged();

	})
	->get('/amap/{id@int}/permanences', function($data) use ($prepareCustomer) {

		$data->eStructure = \structure\StructureLib::getById(GET('id'))->validate('isAmap');
		\amap\CustomerLib::validateSpace($data->eStructure, $data->eUserOnline);

		// L'accueil décide de qui ne passe pas la porte, comme pour « Mes contrats » (`page/subscription.p.php`).
		// Les réglages de l'AMAP se lisent ensuite, sous l'AMAP de la fiche.
		$data->eCustomer = \amap\CustomerLib::getOrEnter($data->eStructure, $data->eUserOnline)->validate('canPublic', 'acceptAmapHome', onFail: fn() => throw new RedirectAction(\amap\HomeUi::url($data->eStructure)));
		\structure\StructureLib::connectDatabase($data->eStructure, migrate: FALSE);

		$data->eConfiguration = \amap\ConfigurationLib::readByStructure($data->eStructure);

		if($data->eConfiguration->hasFeature('duties') === FALSE) {
			throw new NotExistsAction('amap\Volunteer');
		}

		$prepareCustomer($data);

		throw new AmapAction($data);

	});

/**
 * Ce qu'un geste du bureau renvoie : les cases de la date touchée et la ligne de chiffres de la page
 * Permanences, comme les trois gestes de F1 renvoient la grille (`page/duty.p.php`), et pour la même
 * raison : un `ReloadAction` rejouerait la page entière. Le filtre de la ligne de chiffres voyage avec
 * l'origine, et revient marqué, sauf quand le geste vide l'état filtré : le planning revient alors entier.
 *
 * L'origine voyage explicitement, du lien qui ouvre le panneau jusqu'au POST : c'est elle qui dit si
 * la réponse doit viser l'écran du bureau ou celui de l'adhérent, et non l'identité de l'acteur. Le
 * bureau s'inscrit lui-même depuis son propre écran d'adhérent.
 *
 * Le bureau inscrit depuis deux endroits de son écran, la case du poste et le panneau du poste, sous
 * la même origine (`duty`).
 *
 * L'origine se poste, donc elle ne décide que de la forme de la réponse, jamais de ce qu'elle a le droit
 * de montrer : la ligne nomme les inscrits de la date, ce que seul le bureau lit
 * (`Duty::canWrite()`, le droit du panneau). Un adhérent qui s'inscrit lui-même en inscription libre et
 * poste `duty` retombe sur le rechargement.
 *
 * La ligne remplacée peut avoir disparu entre l'écriture et la relecture, la date étant passée
 * entre-temps : la réponse retombe alors sur un rechargement complet.
 */
$refresh = function($data, string $fqn) {

	$eDistributionWritten = $data->e['duty']['distribution'];

	$data->origin = 'duty';
	$data->eStructure = $eDistributionWritten['amap'];
	$data->cDistribution = \amap\DutyLib::getPlanning(\amap\DistributionLib::getByAmap($data->eStructure));
	$data->summary = \amap\DutyLib::getSummary($data->cDistribution);
	$data->columns = \amap\DutyLib::getColumns($data->cDistribution);
	$data->filter = \amap\DutyLib::getFilter(POST('filter'), $data->summary);
	$data->filterDropped = (POST('filter', \amap\Duty::STAFFINGS) !== NULL and $data->filter === NULL);

	$data->eDistribution = $data->cDistribution->offsetExists($eDistributionWritten['id'])
		? $data->cDistribution[$eDistributionWritten['id']]
		: new \amap\Distribution();

	if($data->eDistribution->empty()) {
		throw new ReloadAction('amap', $fqn);
	}

	throw new ViewAction($data);

};

/**
 * Ce qu'un geste de l'adhérent renvoie : ce qu'il tient, et la liste de ce qui reste à prendre.
 *
 * Un `ReloadAction` rendrait la page entière, et ramènerait aux cinq premières dates une liste que
 * l'adhérent avait étendue. Les lignes de la liste reviennent toutes et non une à une : un geste y
 * retire ou y remet un poste, et peut faire passer une date d'un côté à l'autre de la borne des cinq,
 * donc toutes les lignes suivantes avec elle. Son conteneur, qui porte l'état étendu, reste dans la
 * page. Ce que chaque geste remplace, retire ou éclaire se décide dans la vue (`view/volunteer.v.php`).
 */
$refreshCustomer = function($data) use ($prepareCustomer) {

	$data->origin = 'volunteer';

	// La structure entière et non l'id que porte la distribution : le formulaire d'adhésion lit son type
	// et son état (`MembershipRequest::acceptCreate()`), comme sur la page (`StructureLib::getById()`).
	$data->eStructure = \structure\StructureLib::getById($data->e['duty']['distribution']['amap']['id']);
	$data->eConfiguration = \amap\ConfigurationLib::readByStructure($data->eStructure);

	// L'adhérent dont l'écran se rafraîchit est celui que l'inscription porte, et non le connecté : le
	// bureau s'inscrit lui-même depuis cet écran, c'est le seul cas où les deux coïncident.
	$data->eCustomer = $data->e['customer'];

	$prepareCustomer($data);

	// La ligne touchée vit dans la période ou dans le bloc qui la suit, et la vue ne remplace pas les deux
	// de la même façon.
	$data->inPeriod = \amap\VolunteerLib::isInPeriod($data->e['duty']['distribution']['shopDate']['deliveryDate'], $data->period);

	throw new ViewAction($data);

};

/**
 * Ce que le panneau du bureau et sa complétion disent de chaque candidat. Quand la charte fixe un
 * nombre de permanences, chacun se lit contre lui, sur sa période du jour, celle que lit « Mes
 * permanences » (arbitrage A4 du 21/11). Sans nombre, le compte court sur toutes les dates, comme avant
 * qu'un engagement existe.
 */
$prepareRegistrables = function($data, \amap\Duty $eDuty, string $query) {

	$data->dutiesRequired = $eDuty['distribution']['amap']->conf(\amap\Configuration::class)->getDutiesRequired();
	$data->cCustomer = \amap\VolunteerLib::getRegistrablesByDuty($eDuty, $query, $data->dutiesRequired !== NULL);

};

new \amap\VolunteerPage()
	->getElement(fn($data) => \amap\DistributionLib::readByElement('amap\\Volunteer', INPUT('id', '?int'), customer: TRUE))
	->getCreateElement(function($data) {

		// Le poste est chargé avec sa sélection complète, donc avec sa distribution, son AMAP et sa date
		// de boutique : les deux droits et l'état les lisent, et une inscription neuve qui ne les
		// porterait pas lèverait sur `expects()` au lieu de refuser proprement.
		//
		// `INPUT()` et non `GET()` : le même rappel sert le panneau, ouvert en GET, et son envoi, posté
		// en POST.
		$eDuty = \amap\DistributionLib::readByElement('amap\\Duty', INPUT('duty', '?int'), customer: TRUE);

		$eVolunteer = \amap\VolunteerLib::getNew($eDuty);

		\amap\VolunteerLib::prepareCreate($eVolunteer);

		return $eVolunteer;

	})
	->create(function($data) use ($prepareRegistrables) {

		// Le panneau nomme tous les adhérents de l'AMAP : il est réservé au bureau, quand `canCreate()`
		// s'ouvre aussi à l'adhérent qui vient prendre ce poste et n'a pas besoin de la liste.
		$data->e['duty']->validate('canWrite');

		// La liste triée n'est lue que pour le panneau : `getCreateElement()` sert aussi l'envoi, qui
		// n'a aucun écran et paierait deux requêtes pour rien.
		$prepareRegistrables($data, $data->e['duty'], '');

		$data->e['duty']['distribution']['withYear'] = \amap\DistributionLib::isOutsideYear($data->e['duty']['distribution']['shopDate']['deliveryDate'], \Clock::date());

		$data->filter = GET('filter', \amap\Duty::STAFFINGS);

		throw new ViewAction($data);

	})
	->doCreate(function($data) use($refresh, $refreshCustomer) {

		if(POST('origin') === 'duty' and $data->e['duty']->canWrite()) {
			$refresh($data, 'Volunteer::created');
		}

		if(POST('origin') === 'volunteer') {
			$refreshCustomer($data);
		}

		throw new ReloadAction('amap', 'Volunteer::created');

	})
	->doDelete(function($data) use($refresh, $refreshCustomer) {

		// ⚠️ Première instruction du gestionnaire : `$refresh()` se termine par un `throw`, et l'annonce
		// posée après lui ne partirait jamais pour une désinscription faite depuis le panneau du poste,
		// qui est le chemin du bureau. C'est ici et non dans `VolunteerLib::delete()` parce que
		// l'annonce est la conséquence de ce geste et non une règle du module (la raison est écrite sur
		// `notifyWithdrawal()`), et `$data->e` porte déjà son poste, sa distribution et son adhérent.
		\amap\VolunteerLib::notifyWithdrawal($data->e);

		if(POST('origin') === 'duty' and $data->e['duty']->canWrite()) {
			$refresh($data, 'Volunteer::deleted');
		}

		if(POST('origin') === 'volunteer') {
			$refreshCustomer($data);
		}

		throw new ReloadAction('amap', 'Volunteer::deleted');

	})
	->post('query', function($data) use ($prepareRegistrables) {

		$data->eDuty = \amap\DutyLib::getById(POST('duty'))->validate('canWrite');

		$prepareRegistrables($data, $data->eDuty, POST('query'));

		throw new ViewAction($data);

	});
?>
