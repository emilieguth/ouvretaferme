<?php
/**
 * Les producteurs d'une AMAP, vus du bureau (R-77, menu « Les paniers ») et, depuis C6, du
 * référent qui n'en est pas : la famille est gardée par `canAmapCollective()`, qui répond « le bureau
 * ou un référent », et chaque écran dit ce qu'il montre à l'un et à l'autre.
 *
 * Une seule voie écrit une ligne `amapProducer` : l'invitation Producteur acceptée, dans
 * `structure\InviteLib::accept()`. Elle crée l'adhésion et la ligne dans la même transaction, ou la
 * ligne seule quand la personne est déjà membre du collectif — un producteur rattache ainsi une
 * seconde structure sans réadhérer, et un administrateur de l'AMAP qui administre aussi une
 * structure s'envoie l'invitation qu'il accepte (Q1, tranchée par l'utilisateur le 12/09).
 *
 * La structure postée doit être dans la liste que `ProducerLib::prepareCreate()` a posée : c'est
 * l'étape `joinable` de `Producer::properties()` qui porte le droit de rattacher (R-77,
 * `canManage()` sur la structure productrice).
 */

/**
 * Le calendrier du bloc « Les distributions qu'il livre », celui de l'écran du producteur
 * (`DistributionLib::getHeldMonthsByProducer()`), posé sur `$data` par les deux routes qui rendent le
 * bloc : la fiche et l'écriture du panneau. Les distributions qu'il peut choisir disent si « Choisir
 * les dates » s'offre.
 */
$applyHeldMonths = function(\stdClass $data, \amap\Producer $eProducer): void {

	[$data->months, , $cDistributionDesignable] = \amap\DistributionLib::getHeldMonthsByProducer($eProducer, $data->cDistributionHeld);
	$eProducer['distributionsDesignable'] = $cDistributionDesignable->count();

};

/**
 * Le bloc des contrats de la fiche est la page Contrats du producteur côté collectif, où son lien
 * mène, préparée par la même lecture : ses lignes, au plus `SHEET_CONTRACTS`, puis la pile des
 * terminés. Le compteur est celui de l'onglet Contrats du producteur. Le plafond tient le cas courant
 * entier (trois contrats par rattachement au 9e décile) sans que le plus chargé ne repousse les
 * référents et les distributions sous la ligne de flottaison.
 *
 * Partagé par la fiche et l'enregistrement des dates : « Ouvrir un contrat » ne parait qu'avec une date
 * tenue, donc le bloc se redessine quand les dates changent.
 */
$applyContracts = function(\amap\Producer $eProducer): void {

	\amap\ContractLib::fillCurrentByProducer($eProducer);

	[$cContractShown, $eProducer['cContractFinished'], $eProducer['finishedOlder'], $eProducer['finishedPlaces']] = \amap\ContractLib::splitByProducer($eProducer, \amap\ContractLib::getByProducer($eProducer), \amap\Contract::AMAP, FALSE);

	$eProducer['contractsShown'] = $cContractShown->count();

	// Collection::slice() lève dès que la longueur demandée dépasse ce qui reste après la position.
	$eProducer['cContract'] = $cContractShown->slice(0, min(\amap\ContractUi::SHEET_CONTRACTS, $cContractShown->count()), preserveKeys: TRUE);

	$eProducer['eContractNew'] = \amap\ContractLib::getNew($eProducer);

};

/**
 * Les dates que le panneau des dates de ce producteur peut cocher. Les trois routes du panneau le
 * ferment quand il n'y en a aucune (`Producer::acceptUpdateDates()`), comme chaque écran qui l'offre.
 */
$readDesignable = function(\amap\Producer $eProducer): Collection {

	$cDistributionDesignable = \amap\DistributionLib::getUpcomingByAmap($eProducer['amap']);
	$eProducer['distributionsDesignable'] = $cDistributionDesignable->count();
	$eProducer->validate('acceptUpdateDates');

	return $cDistributionDesignable;

};

new \structure\StructurePage()
	->applyElement(fn($data, \structure\Structure $e) => \structure\StructureLib::connectDatabase($e, migrate: $e->canRead()))
	->read('/ferme/{id}/producteurs', function($data) {

		$data->eStructure = $data->e;
		$data->bureau = $data->eStructure->canManage();
		$data->help = \amap\StartLib::hasHelp($data->eStructure);

		// Un référent qui n'est pas du bureau n'entre que par ses producteurs, et il n'y trouve ni
		// les deux états, ni les invitations en cours : la liste de l'AMAP lui est rendue filtrée.
		// Les identifiants ne sont pas relus, `canAmapCollective()` vient de les lire pour le laisser
		// entrer.
		if($data->bureau === FALSE) {

			$data->status = \amap\Producer::ACTIVE;
			$data->invites = FALSE;
			$data->invitesWaiting = 0;
			$data->counts = [\amap\Producer::ACTIVE => 0, \amap\Producer::ARCHIVED => 0];
			$data->cProducer = \amap\ReferentLib::getProducersByAmapAndIds($data->eStructure, \amap\ReferentLib::getMemorizedProducerIdsByAmap($data->eStructure));
			$data->cInvite = new Collection();

			// Chaque ligne dit avec qui il suit le producteur, ses contrats en cours et à venir avec leurs
			// places, ses brouillons, et porte les gestes que le rôle lui ouvre ce jour-là. Chaque geste pèse
			// ce que pèse son jumeau : l'inscription `Contract::assertEnroll()`, comme le bouton de la fiche
			// contrat (`ContractUi::getSubscriptions()`), la préparation `ContractLib::isPreparable()`, comme la
			// marche d'ouverture.
			\amap\ReferentLib::fillFollowed($data->eStructure, $data->cProducer, \user\ConnectionLib::getOnline());
			\amap\ContractLib::fillUnfinishedByProducers($data->cProducer, drafts: TRUE);
			\amap\ContractLib::fillPublishedByProducers($data->eStructure, $data->cProducer);

			foreach($data->cProducer as $eProducer) {
				$eProducer['cContractEnroll'] = $eProducer['cContractPublished']->find(fn(\amap\Contract $eContract) => $eContract->assertEnroll());
				$eProducer['prepare'] = \amap\ContractLib::isPreparable($eProducer);
			}
			$data->eRoleProducer = new \structure\Role();

			throw new AmapAction($data);

		}

		// L'état demandé est une valeur de l'enum, et le défaut est l'actif : la liste montre ce qui
		// livre aujourd'hui tant qu'on ne demande pas autre chose.
		$data->status = (GET('status') === \amap\Producer::ARCHIVED) ? \amap\Producer::ARCHIVED : \amap\Producer::ACTIVE;

		// La troisième option du filtre, qui remplace la liste par les invitations.
		$data->invites = GET('invites', 'bool');

		$data->counts = \amap\ProducerLib::getCountsByAmap($data->eStructure);

		// Plus aucun retiré : l'onglet demandé n'existe plus, et l'écran serait vide. Même règle que la
		// liste des itinéraires (`sequence/page/index.p.php:11-16`), qui ramène à l'actif.
		if(
			$data->status === \amap\Producer::ARCHIVED and
			$data->counts[\amap\Producer::ARCHIVED] === 0
		) {
			throw new RedirectAction(\structure\StructureUi::urlAmapProducers($data->eStructure));
		}

		// « En activité » liste ceux qui livrent l'AMAP : un retiré y reste tant qu'il livre ses
		// souscriptions en cours (`ProducerLib::archive()` n'en arrête aucune), et sa ligne le dit. Le
		// filtre en porte donc le compte, quel que soit l'onglet ouvert.
		$data->counts[\amap\Producer::ACTIVE] = \amap\ProducerLib::countDeliveringByAmap($data->eStructure);
		$data->eStructure['producersFormer'] = ($data->counts[\amap\Producer::ARCHIVED] > 0);

		if($data->status === \amap\Producer::ACTIVE) {
			$data->cProducer = \amap\ProducerLib::getDeliveringByAmap($data->eStructure);
		} else {
			$data->cProducer = \amap\ProducerLib::getByAmap($data->eStructure, \amap\Producer::ARCHIVED);
		}

		if($data->status === \amap\Producer::ACTIVE) {
			\amap\ReferentLib::fillProducers($data->eStructure, $data->cProducer);
			\amap\DistributionHolderLib::fillProducers($data->eStructure, $data->cProducer);
			// Sans clone : la date se pose sur les lignes de la liste.
			\amap\ProducerLib::fillDeliveringUntil($data->cProducer->find(fn(\amap\Producer $eProducer) => $eProducer['status'] === \amap\Producer::ARCHIVED, clone: FALSE));
		} else {
			\amap\ProducerLib::fillDeliveringUntil($data->cProducer);
		}

		[$data->cInvite, $data->cInviteFinished] = \structure\InviteLib::splitFinished(
			\structure\InviteLib::getMembersByStructure($data->eStructure)->find(fn(\structure\Invite $eInvite) => $eInvite->isAmapProducer())
		);

		// Plus aucune invitation, en cours ni terminée : l'option a quitté le filtre, et la liste reprend la
		// vue, comme pour les anciens producteurs.
		if(
			$data->invites and
			$data->cInvite->empty() and
			$data->cInviteFinished->empty()
		) {
			throw new RedirectAction(\structure\StructureUi::urlAmapProducers($data->eStructure));
		}

		// Le compteur de l'option lit la règle du tableau de bord et de la mise en route
		// (`InviteLib::applyWaiting()`), et non le partage des tableaux : une invitation reste listée en
		// cours tant qu'elle peut servir, et ne compte plus dès que quelqu'un est arrivé par elle ou
		// qu'elle a expiré.
		$data->invitesWaiting = \structure\InviteLib::countMembersByRoleFqn($data->eStructure, 'producer');

		$data->eRoleProducer = \structure\RoleLib::getOne($data->eStructure, 'producer');

		// L'invitation d'un producteur est celle d'un membre de l'équipe, qu'une AMAP fermée ne fait plus.
		$data->eStructure['inviteCreate'] = new \structure\Invite(['type' => \structure\Invite::MEMBER, 'structure' => $data->eStructure])->acceptCreate();
		$data->eStructure['inviteFull'] = \amap\ProducerLib::isFull($data->eStructure);
		$data->cProducer->setColumn('amapFull', $data->eStructure['inviteFull']);

		throw new AmapAction($data);

	// ⚠️ `isAmap` d'abord : `Element::validate()` exécute les tests dans l'ordre et lève au premier
	// faux (`Data.php:1579-1605`). L'ordre inverse ferait payer la lecture des désignations à toutes
	// les structures du produit avant de regarder si c'en est une qui a des référents.
	}, validate: ['isAmap', 'canAmapCollective'])
	->read('/ferme/{id}/producteurs/{producer}', function($data) use ($applyHeldMonths, $applyContracts) {

		$data->eStructure = $data->e;
		$data->bureau = $data->eStructure->canManage();

		// `canRead` en plus de l'existence : l'accesseur borne à l'AMAP et à l'actif, c'est le droit
		// de l'élément qui borne un référent aux producteurs qu'il suit.
		$data->eProducer = \amap\ProducerLib::getByAmapAndId($data->eStructure, GET('producer'))->validate('canRead');

		$data->cReferent = \amap\ReferentLib::getByProducer($data->eProducer);

		// Le calendrier du bloc « Les distributions qu'il livre » se prépare ici, jamais dans l'UI.
		$data->cDistributionHeld = \amap\DistributionHolderLib::getUpcomingByProducer($data->eProducer);

		$applyHeldMonths($data, $data->eProducer);

		$applyContracts($data->eProducer);

		throw new AmapAction($data);

	}, validate: ['isAmap', 'canAmapCollective']);

// Chaque geste de cette page écrit la ligne du rattachement, une ligne de l'AMAP : l'AMAP s'ouvre pour qui gère
// l'une ou l'autre des deux structures, avant la lecture du rattachement, et le départ y écrit aussi
// l'adhésion du membre et la participation à la boutique (`ProducerLib::archive()`).
new \amap\ProducerPage()
	->getElement(fn($data) => \amap\ProducerLib::readByElement('amap\\Producer', INPUT('id', '?int'), actor: \amap\ProducerLib::ACTOR_LINK))
	->applyElement(function($data, \amap\Producer $eProducer) {

		// L'AMAP arrive fantôme de getById() : elle ne porte que son id, et l'en-tête du panneau
		// lit son logo et son nom.
		$eProducer['amap'] = \structure\StructureLib::getById($eProducer['amap']);

	})
	->update()
	// Un `write` et non un `doUpdateProperties()`, bien que la colonne soit dans `ProducerLib::getPropertiesUpdate()` :
	// celui-ci juge `acceptUpdate()` avant toute transaction, d'où `NotExpectedAction` sur une page restée ouverte
	// après un retrait. La page ne valide que le droit, et le Lib relit le statut sous verrou puis répond
	// `description.archived`.
	->write('doUpdateDescription', function($data) {

		$fw = new FailWatch();

		\amap\ProducerLib::updateDescription($data->e, $_POST);

		$fw->validate();

		throw new ReloadAction('amap', 'Producer::updated');

	}, validate: ['canUpdate'])
	// La réponse de la structure qui livre à la gestion de ses contrats par l'AMAP, puis les gestes du bureau :
	// demander, retirer l'autorisation, annuler ou relancer la demande. Des `write` et non un
	// `doUpdateProperties()`, les colonnes de l'autorisation n'étant dans aucune liste que l'AMAP ou la structure
	// construirait (`ProducerLib::getPropertiesUpdate()`). Chacun relit l'état sous verrou.
	//
	// La page ne valide que le droit, comme `doReset` (`accounting/company/page/configuration.p.php`) : l'état
	// ne vaut que relu sous verrou dans la transaction du Lib, qui répond par son alerte (`manage.archived`,
	// `manageRequest`, `manageRemove`, `manageCancel`, `manageRemind`, `manageRemindedToday`). Validé ici, un
	// `accept*` refusé lèverait `NotExpectedAction` sur une page restée ouverte, et non l'alerte.
	->write('doUpdateManage', function($data) {

		$fw = new FailWatch();

		\amap\ProducerLib::answerManage($data->e, POST('manage'));

		$fw->validate();

		throw new ViewAction($data);

	}, validate: ['canUpdateManage'])
	->write('doRequestManage', function($data) {

		$fw = new FailWatch();

		\amap\ProducerLib::requestManage($data->e);

		$fw->validate();

		throw new ReloadAction('amap', 'Producer::manageRequested');

	}, validate: ['canRequestManage'])
	->write('doRemoveManage', function($data) {

		$fw = new FailWatch();

		\amap\ProducerLib::removeManage($data->e);

		$fw->validate();

		throw new ReloadAction('amap', 'Producer::manageRemovedByAmap');

	}, validate: ['canRequestManage'])
	->write('doCancelManage', function($data) {

		$fw = new FailWatch();

		\amap\ProducerLib::cancelManage($data->e);

		$fw->validate();

		throw new ReloadAction('amap', 'Producer::manageCanceled');

	}, validate: ['canRequestManage'])
	->write('doRemindManage', function($data) {

		$fw = new FailWatch();

		\amap\ProducerLib::remindManage($data->e);

		$fw->validate();

		throw new ReloadAction('amap', 'Producer::manageReminded');

	}, validate: ['canRequestManage'])
	// Les règles de retrait de l'onglet Paramétrage, écrites par la ferme qui livre et non par le
	// bureau qui l'a rattachée : `canUpdateDelivery()` pèse `canManage()` sur la structure productrice,
	// la garde même que portaient ces colonnes du temps où elles étaient au contrat. L'état vient
	// d'`acceptUpdate()`, `ModuleApi` n'appelant que les `accept*`.
	//
	// Chaque interrupteur d'absence poste le seul membre qu'il porte, et la ligne relue sous verrou garde
	// l'autre : deux clics sur les deux rangées ne s'écrasent pas, même partis avant la première réponse.
	// Le statut se relit sous le même verrou, d'où une page qui ne valide que le droit, comme
	// `doUpdateManage` : validé ici, `acceptUpdate()` refusé lèverait `NotExpectedAction` sur une page
	// restée ouverte, et non l'alerte `absenceBy.archived`.
	->write('doUpdateAbsence', function($data) {

		$fw = new FailWatch();

		\amap\ProducerLib::updateAbsence($data->e, POST('by'), POST('value', 'bool'));

		$fw->validate();

		throw new ViewAction($data);

	}, validate: ['canUpdateDelivery'])
	// Le délai d'annonce, saisi sur place : la réponse redessine sa rangée et l'éclaire, sans message. L'interrupteur
	// de copie, que la réponse redessine seul. Deux `write` et non des `doUpdateProperties()`, pour la raison de
	// `doUpdateDescription` : le statut se relit sous verrou dans le Lib, qui répond `contentAnnouncedDays.archived`
	// ou `emailSubscription.archived`.
	->write('doUpdateDelivery', function($data) {

		$fw = new FailWatch();

		\amap\ProducerLib::updateContentAnnounced($data->e, $_POST);

		$fw->validate();

		throw new ViewAction($data);

	}, validate: ['canUpdateDelivery'])
	->write('doUpdateEmail', function($data) {

		$fw = new FailWatch();

		\amap\ProducerLib::updateEmailSubscription($data->e, $_POST);

		$fw->validate();

		throw new ViewAction($data);

	}, validate: ['canUpdateEmail'])
	// Les panneaux sont gardés par la paire de l'action qu'ils ouvrent : un panneau qui s'ouvrirait
	// là où l'action refuse ferait porter la règle à l'utilisateur, après coup.
	->read('archive', function($data) {

		\amap\ProducerLib::prepareArchive($data->e);

		$data->referents = \amap\ReferentLib::countLastByProducer($data->e);
		$data->holds = \amap\DistributionHolderLib::countUpcomingUnservedByProducer($data->e);
		$data->holdsFrom = \amap\DistributionHolderLib::getFirstUpcomingUnservedByProducer($data->e);
		$data->eMember = \amap\ProducerLib::getMember($data->e);

		throw new ViewAction($data);

	}, validate: ['canArchive', 'acceptArchive'])
	->read('leave', function($data) {

		$data->subscriptions = \amap\SubscriptionLib::countRunningByProducer($data->e);
		\amap\ProducerLib::fillDeliveringUntil(new \Collection([$data->e['id'] => $data->e]));
		$data->referents = \amap\ReferentLib::countLastByProducer($data->e);
		$data->holds = \amap\DistributionHolderLib::countUpcomingUnservedByProducer($data->e);
		$data->holdsFrom = \amap\DistributionHolderLib::getFirstUpcomingUnservedByProducer($data->e);
		$data->eMember = \amap\ProducerLib::getMember($data->e);

		// La garde de `doArchive` : le panneau n'annonce l'e-mail que là où le geste l'envoie.
		$data->notifies = $data->e['producer']->canManage();

		if($data->eMember->notEmpty()) {
			$data->eMember['isSelf'] = $data->eMember['user']->is(\user\ConnectionLib::getOnline());
		}

		throw new ViewAction($data);

	}, validate: ['canArchive', 'acceptArchive'])
	->write('doArchive', function($data) {

		// ⚠️ L'écran d'où part le geste disparaît avec lui : la fiche et le cadre se lisent tous deux
		// par un accesseur borné à `ACTIVE`, donc un rechargement rendrait 404. D'où vient la personne
		// voyage explicitement, jamais par le référent HTTP : le panneau du bureau poste `producer`,
		// celui de la ferme `amap`.
		$eStructureAmap = $data->e['amap'];
		$eStructureProducer = $data->e['producer'];

		// ⚠️ Le défaut n'est pas un côté arbitraire mais **ce que la personne peut ouvrir** : la liste
		// du bureau est gardée par `canManage()` sur l'AMAP, et un producteur qui part y serait renvoyé
		// sur un 403 — le geste a eu lieu, l'écran dit « vous n'avez pas le droit ». Le jour où un
		// appelant oubliera de poster son origine, il tombera du bon côté au lieu du cul-de-sac.
		$bureau = ($eStructureAmap->canManage() and POST('origin') !== 'amap');

		$fw = new FailWatch();

		// Le départ prévient le bureau au nom de la ferme : il se décide par le droit sur la ferme, jamais
		// par l'origine postée. Un membre du bureau qui ne l'administre pas et poste `amap` retire sans
		// rien annoncer d'un départ qu'elle n'a pas fait.
		if($bureau) {
			\amap\ProducerLib::prepareArchive($data->e);
			\amap\ProducerLib::retire($data->e, $_POST);
		} else if($eStructureProducer->canManage()) {
			\amap\ProducerLib::leave($data->e);
		} else {
			\amap\ProducerLib::archive($data->e);
		}

		$fw->validate();

		throw new RedirectAction(
			$bureau
				? \structure\StructureUi::urlAmapProducers($eStructureAmap).'?success=amap\Producer::archived'
				: \amap\ListUi::url($eStructureProducer).'?success=amap\Producer::left'
		);

	}, validate: ['canArchive', 'acceptArchive'])
	->write('doRestore', function($data) {

		// `acceptRestore()` lit si l'AMAP est pleine, un compte d'une autre ligne que la sienne : il se
		// lit ici, et la règle d'état se pose ensuite, après le droit que la page a vérifié.
		$data->e['amapFull'] = \amap\ProducerLib::isFull($data->e['amap']);
		$data->e->validate('acceptRestore');

		$fw = new \FailWatch();

		\amap\ProducerLib::restore($data->e);

		$fw->validate();

		// ⚠️ Le dernier retiré réactivé, l'onglet d'où part le geste n'a plus rien. En ajax, le message
		// ne voyage pas dans l'adresse rechargée, donc la redirection que pose la page de liste le perdrait :
		// c'est l'action qui mène à la liste active, message compris.
		$eStructureAmap = $data->e['amap'];

		if(\amap\ProducerLib::getCountsByAmap($eStructureAmap)[\amap\Producer::ARCHIVED] === 0) {
			throw new RedirectAction(\structure\StructureUi::urlAmapProducers($eStructureAmap).'?success=amap\Producer::restored');
		}

		throw new ReloadAction('amap', 'Producer::restored');

	}, validate: ['canRestore'])
	// Le producteur porte son calendrier (arbitrage du 21/09) : le geste part de sa fiche, jamais d'une
	// date. Le bureau pose les dates et le producteur y choisit les siennes (décidé le 2026-11-20) : les
	// trois routes du panneau s'ouvrent aux deux par `canUpdateDates()`, et non par `canUpdate()`, qui
	// garde la description au bureau. La liste désignable de `getUpcomingByAmap()` (active, à venir)
	// reste l'unique garde de ce qui peut être coché, et vide, ferme le panneau (`$readDesignable`).
	->read('updateHolder', function($data) use ($readDesignable) {

		$data->origin = GET('origin', \amap\ProducerLib::HOLDER_ORIGINS);

		$cDistributionDesignable = $readDesignable($data->e);

		// Le premier jour que l'AMAP a ajouté après sa dernière ligne (`DistributionUi::getHeldAdded()`),
		// et aucun autre : un lien rendu avant qu'il tienne ces dates, ou forgé, rouvrirait cochées des
		// dates qu'il a laissées, et l'enregistrement les lui ferait tenir.
		$from = \amap\Producer::GET('from', 'datesStartAt');
		$cDistributionAdded = \amap\DistributionLib::getAdded($cDistributionDesignable, \amap\DistributionHolderLib::getLastDateByProducers(new Collection([$data->e['id'] => $data->e])));

		if($cDistributionAdded->empty() or $cDistributionAdded->first()['shopDate']['deliveryDate'] !== $from) {
			$from = NULL;
		}

		$data->calendar = \amap\DistributionHolderLib::getHolderCalendarByProducer($data->e, $cDistributionDesignable, $from);

		throw new ViewAction($data);

	}, validate: ['canUpdateDates', 'acceptUpdate'])
	// Le calendrier que le panneau redemande quand le rythme ou la période changent, sur le modèle de
	// « Plusieurs dates » d'une boutique (`shop/page/date.p.php`) : les paramètres voyagent dans
	// l'adresse et passent par la validation de l'enregistrement, sur l'élément en mémoire. Une période
	// refusée se dit sous le champ, comme à l'envoi, et le calendrier affiché reste avec les gestes
	// du bureau. Rien ne s'écrit.
	->read('getDatesCalendar', function($data) use ($readDesignable) {

		$cDistributionDesignable = $readDesignable($data->e);

		$fw = new FailWatch();

			$data->e->build(\amap\ProducerLib::getPropertiesDates(), $_GET);

		$fw->validate();

		$data->calendar = \amap\DistributionHolderLib::getHolderCalendar(
			$data->e,
			$cDistributionDesignable,
			$data->e['datesFrequency'],
			$data->e['datesStartAt'],
			$data->e['datesEndAt'],
			GET('distributionsUnchecked', 'array'),
			GET('distributionsExtra', 'array')
		);

		throw new ViewAction($data);

	}, validate: ['canUpdateDates', 'acceptUpdate'])
	->write('doUpdateHolder', function($data) use ($applyHeldMonths, $applyContracts, $readDesignable) {

		// Avant la période : une AMAP sans distribution à venir ferme le panneau, quand une période sans
		// date dans une AMAP qui en a reste une erreur de saisie.
		$cDistributionDesignable = $readDesignable($data->e);

		$fw = new FailWatch();

			$data->e->build(\amap\ProducerLib::getPropertiesDates(), $_POST);

		$fw->validate();

		// Les cases se jugent sur ce que le panneau a montré, la période une fois validée : une date
		// tenue hors d'elle ne s'y voyait pas, et l'enregistrement n'y touche pas.
		$cDistributionDesignable = \amap\ProducerLib::getDesignableByPeriod($data->e, $cDistributionDesignable);

		$fw = new FailWatch();

			$cDistribution = \amap\DistributionHolderLib::prepareDistributions($cDistributionDesignable, POST('distributions', 'array'));

		$fw->validate();

		// Aucun courriel d'un côté à l'autre : le bureau et le producteur se parlent hors du produit, et le
		// dernier qui enregistre l'emporte (décidé le 2026-11-20).
		\amap\ProducerLib::updateDates($data->e, $cDistributionDesignable, $cDistribution);

		// Sur la fiche, la réponse redessine le bloc des dates et celui des contrats, dont le bouton
		// d'ouverture suit les dates tenues. Les autres écrans se rechargent : l'accueil du bureau et
		// la tête des distributions perdent une ligne, le bloc sans date du producteur devient un
		// calendrier, l'étape du contrat une période à choisir, ce que leur page seule sait préparer.
		$data->origin = POST('origin', \amap\ProducerLib::HOLDER_ORIGINS);

		// Le message parle à qui a enregistré : le bureau sur ses distributions, le producteur sur son écran.
		if($data->origin !== NULL) {
			throw new ReloadAction('amap', match($data->origin) {
				'dashboard', 'distributions' => 'Producer::holderUpdated',
				'producer', 'tunnel' => 'Producer::datesChosen'
			});
		}

		$data->cDistributionHeld = \amap\DistributionHolderLib::getUpcomingByProducer($data->e);
		$applyHeldMonths($data, $data->e);
		$applyContracts($data->e);

		throw new ViewAction($data);

	}, validate: ['canUpdateDates', 'acceptUpdate']);
?>
