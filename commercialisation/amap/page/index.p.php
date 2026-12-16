<?php
/**
 * Les AMAP qu'une ferme livre, vues de la ferme (R-77, famille « Le commerce » : `canSelling()` sur
 * la structure productrice).
 *
 * C'est la vue symétrique de `page/producer.p.php`, qui montre au bureau les producteurs de son
 * AMAP. Les deux lisent la même table, `amapProducer`, chacune bornée par son côté : la ligne fait
 * autorité sur ce qu'une structure livre, et le rôle ne se lit jamais pour cela (Q2, tranchée par
 * l'utilisateur le 12/09).
 *
 * ⚠️ La garde est `canSelling()` et non `assertAmapProducer()`, qui est la condition de la catégorie
 * de menu : la catégorie disparaît quand la ferme ne livre plus rien, l'écran reste atteignable et
 * répond par son état vide. Une garde qui exigerait une ligne rendrait cet état inaccessible.
 */
/**
 * Le contrat auquel la fiche d'une date est bornée, celle de l'onglet Distributions d'un contrat, que
 * le producteur doit tenir : un contrat d'un autre producteur rend 404. La fiche, ses panneaux et les
 * gestes qui la redessinent le lisent ici, pour que tous le refusent de la même façon.
 */
$readContract = function($data, ?int $contractId): void {

	$data->eContract = ($contractId === NULL)
		? new \amap\Contract()
		: \amap\ContractLib::getByProducerAndId($data->eProducer, $contractId)->validate();

};

/**
 * La date dont le producteur crée les ventes, lue de la même façon par le panneau et par le geste :
 * parmi les dates à venir qu'il tient, et 404 pour toute autre. Puis la règle de l'état
 * (`Distribution::acceptCreateSales()`), qui refuse en disant pourquoi : la date n'est pas celle que
 * la fiche ouvre au geste (`Distribution::salesNext`), la fiche n'offrant le geste que sur elle
 * (`DistributionHolderLib::getSalesOpen()`), ou la date limite de ses adhérents n'est pas passée
 * (`Distribution::salesDeadline`). Une autre date, postée depuis un écran forgé, écrirait de
 * vraies ventes que l'écran n'a pas proposées.
 */
$readSalesOpen = function($data, ?int $producerId, ?int $distributionId, ?int $contractId) use($readContract): void {

	$data->eStructure = $data->e;

	$data->cProducer = \amap\ProducerLib::getMemorizedByProducer($data->eStructure);
	$data->eProducer = $data->cProducer->get($producerId, new \amap\Producer())->validate();

	$readContract($data, $contractId);

	$cDistribution = \amap\DistributionHolderLib::getUpcomingByProducer($data->eProducer);
	\amap\DistributionLib::fillWithYear($cDistribution);

	\amap\DistributionHolderLib::fillSalesOpen($data->eProducer, $cDistribution);
	\amap\DistributionContentLib::fillByProducer($data->eProducer, $cDistribution);

	$data->eDistribution = $cDistribution->find(fn(\amap\Distribution $eDistribution) => $eDistribution['id'] === $distributionId, limit: 1, default: new \amap\Distribution())->validate();

	$fw = new \FailWatch();

	// La date ouverte d'abord : une autre date dont la date limite est à venir est refusée pour ce
	// qu'elle n'est pas, et non pour une date limite qui ne la ferait pas s'ouvrir une fois passée.
	if($data->eDistribution['salesOpen'] === FALSE) {
		\amap\Distribution::fail('salesNext');
	} else if($data->eDistribution->acceptCreateSales() === FALSE) {
		\amap\Distribution::fail('salesDeadline', ['eDistribution' => $data->eDistribution]);
	}

	$fw->validate();

};

/**
 * La date dont le producteur écrit le contenu, lue de la même façon par le panneau et par le geste :
 * parmi les dates à venir qu'il tient, et 404 pour toute autre, une date annulée ou passée comprise.
 */
$readContent = function($data, ?int $producerId, ?int $distributionId, ?int $contractId) use($readContract): void {

	$data->eStructure = $data->e;

	$data->cProducer = \amap\ProducerLib::getMemorizedByProducer($data->eStructure);
	$data->eProducer = $data->cProducer->get($producerId, new \amap\Producer())->validate();

	$readContract($data, $contractId);

	$cDistribution = \amap\DistributionHolderLib::getUpcomingByProducer($data->eProducer);
	\amap\DistributionLib::fillWithYear($cDistribution);

	\amap\DistributionHolderLib::fillSalesOpen($data->eProducer, $cDistribution);
	\amap\DistributionContentLib::fillByProducer($data->eProducer, $cDistribution);

	$data->eDistribution = $cDistribution->find(fn(\amap\Distribution $eDistribution) => $eDistribution['id'] === $distributionId, limit: 1, default: new \amap\Distribution())->validate();

	// Une date qu'aucun panier de saison ne couvre n'a pas de porte, et rien à écrire.
	if($data->eDistribution['cContractProductContent']->empty()) {
		throw new NotExistsAction('amap\DistributionContent');
	}

};

/**
 * La livraison que le producteur annule, lue de la même façon par le panneau et par le
 * geste : la sienne sur cette date, et 404 pour toute autre. Puis la règle de l'état
 * (`DistributionHolder::acceptCancel()`), qu'une livraison déjà annulée ou passée ne remplit plus :
 * `$onClosed` dit ce qu'en fait la route, et le geste, qui n'en passe pas, rend l'alerte que
 * `DistributionHolderLib::cancelDelivery()` rendrait sous le verrou (`DistributionHolder::getCancelRefusal()`).
 *
 * Deux `validate()` et non un : `onFail` est aussi appelé sur un élément vide, que le premier garde
 * en 404.
 */
$readCancel = function($data, ?int $producerId, ?int $distributionId, ?\Closure $onClosed = NULL): void {

	$data->eStructure = $data->e;

	$data->cProducer = \amap\ProducerLib::getMemorizedByProducer($data->eStructure);
	$data->eProducer = $data->cProducer->get($producerId, new \amap\Producer())->validate();

	$data->eDistributionHolder = \amap\DistributionHolderLib::getByProducerAndDistribution($data->eProducer, $distributionId)->validate();
	$data->eDistributionHolder->validate('acceptCancel', onFail: $onClosed ?? fn() => throw new FailAction('amap\DistributionHolder::'.$data->eDistributionHolder->getCancelRefusal('status.changed')));

	\amap\DistributionHolderLib::fillCancel($data->eDistributionHolder);

};

/**
 * La livraison que le producteur reporte, lue comme celle qu'il annule (`$readCancel`) : la sienne sur
 * cette date, 404 pour toute autre, puis la même règle d'état. La date d'accueil choisie ne se lit que
 * parmi celles que le panneau propose (`DistributionHolderLib::fillPostpone()`).
 */
$readPostpone = function($data, ?int $producerId, ?int $distributionId, ?int $postponedTo, ?\Closure $onClosed = NULL): void {

	$data->eStructure = $data->e;

	$data->cProducer = \amap\ProducerLib::getMemorizedByProducer($data->eStructure);
	$data->eProducer = $data->cProducer->get($producerId, new \amap\Producer())->validate();

	$data->eDistributionHolder = \amap\DistributionHolderLib::getByProducerAndDistribution($data->eProducer, $distributionId)->validate();
	$data->eDistributionHolder->validate('acceptCancel', onFail: $onClosed ?? fn() => throw new FailAction('amap\DistributionHolder::'.$data->eDistributionHolder->getCancelRefusal('postpone.changed')));

	\amap\DistributionHolderLib::fillPostpone($data->eDistributionHolder, $postponedTo);

};

/**
 * La date tenue que la fiche montre, et que le panneau de ses ventes détaille, lue de la même façon
 * par les deux : une date que ce producteur ne tient pas, ou plus, rend 404.
 *
 * Porteurs, date ouverte à la création des ventes, chiffres et rangs se préparent comme sur l'écran
 * (`DistributionHolderLib::getHeldDeck()`), ce qui garantit que la fiche ouverte et celle d'un
 * rechargement rendent le même HTML. Le point de retrait se lit ici sur la date ouverte, là où
 * l'écran lit celui de la première date pour toutes : les deux ne divergent que si l'AMAP change de
 * point d'une date à l'autre, et c'est alors la fiche ouverte qui dit juste.
 */
$readHeldDeck = function($data, ?int $producerId, ?int $distributionId, ?int $contractId) use($readContract): void {

	$data->eStructure = $data->e;

	$data->cProducer = \amap\ProducerLib::getMemorizedByProducer($data->eStructure);
	$data->eProducer = $data->cProducer->get($producerId, new \amap\Producer())->validate();

	$readContract($data, $contractId);

	$data->eDistribution = \amap\DistributionHolderLib::getHeldDeck($data->eProducer, $distributionId, $data->eContract)->validate();

};

/**
 * Ses ventes d'AMAP qui attendent ses informations légales, la ligne de son accueil
 * (`DashboardLib::getLegal()`), sous la garde de `updateLegal` que le bouton ouvre (`assertUpdate()`) :
 * un membre, que `canSelling()` seul ne garantit pas à une ferme école, et une structure qui accepte
 * l'écriture, ce qu'une ferme école refuse.
 */
$readLegal = fn(\structure\Structure $eStructure): ?array => $eStructure->assertUpdate() ? \amap\DashboardLib::load('amap-legal', $eStructure) : NULL;

new \structure\StructurePage()
	->applyElement(fn($data, \structure\Structure $e) => \structure\StructureLib::connectDatabase($e, migrate: $e->canRead()))
	->read('/ferme/{id}/amap', function($data) use($readLegal) {

		$data->eStructure = $data->e;

		$data->cProducer = \amap\ProducerLib::getMemorizedByProducer($data->eStructure);

		// Une seule AMAP : l'écran de liste n'a rien à montrer qu'un seul élément, on va droit à elle.
		// C'est ce que fait la liste des boutiques (`shop/page/index.p.php:153-159`), et la règle est
		// la même parce que la question est la même : « laquelle ? » ne se pose pas à une.
		//
		// ⚠️ Le précédent porte une **seconde** condition que celle-ci n'a pas : il ne redirige que si
		// l'autre seau est vide (`ccShop['admin']->empty()`), c'est-à-dire s'il n'y a rien d'autre à
		// montrer. Cet écran n'a qu'un seau aujourd'hui ; le jour où il en aura un second, la
		// condition devra le dire, sinon la redirection cachera ce second seau.
		if($data->cProducer->count() === 1) {
			// ⚠️ Le message de succès traverse la redirection : une action qui renvoie ici avec
			// `?success=` (le départ d'une AMAP, quand la ferme en livrait deux) le perdrait sinon, la
			// liste ne comptant plus qu'une AMAP.
			throw new RedirectAction(\amap\ListUi::urlAmap($data->eStructure, $data->cProducer->first(), GET('success')));
		}

		$data->legal = $readLegal($data->eStructure);

		$data->archived = ($data->cProducer->empty() and \amap\ProducerLib::hasArchivedInActiveAmap($data->eStructure));

		// La prochaine date de chaque carte et les chiffres de sa bande, lus pour toutes les AMAP d'un
		// coup : une lecture par carte coûtait 315 requêtes sur onze AMAP (A1-cartes).
		\amap\ProducerLib::fillDistributionNext($data->eStructure, $data->cProducer);

		// Ce qu'une carte sans date peut encore choisir, lu pour toutes les AMAP d'un coup, sur le même
		// compte que l'écran de l'AMAP : les distributions actives à venir.
		\amap\DistributionLib::fillDistributionsDesignableByProducers($data->cProducer);

		// Où en est chaque AMAP qu'il démarre, que sa carte dit à la place de la bande des ventes.
		\amap\StartLib::fillByProducers($data->cProducer);

		\amap\DistributionLib::fillWithYear($data->cProducer->getColumnCollection('eDistributionNext'));
		\amap\ProducerLib::sortByDistributionNext($data->cProducer);
		\amap\SubscriptionRequestLib::fillWaitingByProducers($data->cProducer);
		\amap\ContractWaitingLib::fillPlacesToOfferByProducers($data->cProducer);

		throw new ViewAction($data);

	}, validate: ['canSelling'])
	->read('join', fn($data) => throw new ViewAction($data), validate: ['canSelling'])
	/**
	 * Le lien d'invitation collé dans « Rejoindre une AMAP » mène à la page d'invitation habituelle,
	 * qui seule accepte : le geste n'écrit rien, d'où `read()` en POST plutôt que `write()`. Il
	 * refuse ce que la page refuserait (`validateJoin()`), puis, comme l'entrée d'une boutique par
	 * son code (`shop/page/index.p.php`, `join.type`), un lien qui n'invite pas à livrer une AMAP :
	 * le panneau promet une AMAP, un autre lien se suit tel qu'il a été reçu.
	 */
	->read('doJoin', function($data) {

		$fw = new \FailWatch();

		$eInvite = \structure\InviteLib::getByKeyPasted(POST('invitation'));

		\structure\InviteLib::validateJoin($eInvite, 'invitation');

		$fw->validate();

		if($eInvite->isAmapProducer() === FALSE) {
			\amap\Producer::fail('join.type', wrapper: 'invitation');
		}

		$fw->validate();

		throw new RedirectAction($eInvite->getLink());

	}, method: 'post', validate: ['canSelling'])
	->read('/ferme/{id}/amap/{amap}', function($data) use($readLegal) {

		$data->eStructure = $data->e;

		\amap\ProducerLib::validateSpace($data->eStructure, GET('amap', '?int'));

		$data->cProducer = \amap\ProducerLib::getMemorizedByProducer($data->eStructure);

		// La liste sert deux fois : elle porte le sélecteur, et c'est en elle que l'AMAP demandée se
		// résout. Elle est déjà bornée à cette ferme, donc l'identifiant d'une AMAP qu'elle ne livre
		// pas n'y est pas et rend 404, sans seconde requête ni seconde borne à tenir juste.
		$data->eProducer = $data->cProducer->get(GET('amap'), new \amap\Producer())->validate();

		$data->canCreateAmap = $data->eUserOnline->acceptCreateAmap();
		$data->help = \amap\StartLib::hasHelp($data->eProducer['amap']);

		\amap\WalletLib::fillByProducer($data->eProducer);
		\amap\ContractLib::fillCurrentByProducer($data->eProducer);

		// Ce qui le retient encore dans une AMAP fermée ou qu'il a quittée, que dit la ligne en tête
		// (`HomeUi::getProducerLine()`) : son dernier panier, ou un règlement qui y attend.
		if(
			$data->eProducer['status'] === \amap\Producer::ARCHIVED or
			$data->eProducer['amap']->active() === FALSE
		) {
			\amap\ProducerLib::fillDeliveringUntil(new \Collection([$data->eProducer]));
			$data->eProducer['unpaid'] = \amap\ProducerLib::hasUnpaid($data->eProducer);
		}

		// Les dates que le collectif lui a données à tenir (E3). Elles se lisent ici et non dans un
		// bloc qui irait les chercher : la vue reçoit ce que la page a préparé. L'année se pose sur une
		// date qui ne tombe pas l'année en cours, comme sur l'écran du bureau.
		$data->cDistributionHeld = \amap\DistributionHolderLib::getUpcomingByProducer($data->eProducer);
		\amap\DistributionLib::fillWithYear($data->cDistributionHeld);

		// Un seul calendrier porte ses dates et celles que le bureau lui a annulées, à leur jour, à la
		// suite ; les distributions qu'il peut choisir disent si « Choisir mes dates » s'offre. La fiche
		// du producteur vue du collectif le prépare de même.
		[$data->months, $data->cDistributionCanceled, $data->cDistributionDesignable] = \amap\DistributionLib::getHeldMonthsByProducer($data->eProducer, $data->cDistributionHeld);
		$data->eProducer['distributionsDesignable'] = $data->cDistributionDesignable->count();

		// Ce qui attend sa réponse, en tête de l'écran : les demandes de changement de formule, et les
		// places libérées sur ses contrats où quelqu'un attend, qu'il peut proposer lui-même (G11-14).
		$data->cSubscriptionRequest = \amap\SubscriptionRequestLib::getWaitingByProducer($data->eProducer);
		$data->placesToOffer = \amap\ContractWaitingLib::getPlacesToOffer($data->eProducer);
		$data->eProducer['todo'] = $data->cSubscriptionRequest->count() + array_sum(array_column($data->placesToOffer, 'offerable'));

		$data->legal = $readLegal($data->eStructure);

		// L'invitation des clients à adhérer, pour un producteur hors du bureau : le bureau ajoute
		// lui-même les clients de sa structure (`customerLink:create`). Seul qui écrit aux clients de
		// la structure reçoit « Écrire à mes clients », la page étant ouverte à toute la vente.
		$data->membershipRequestOpen = $data->eProducer['amap']->canManage() ? NULL : \amap\MembershipRequestLib::isOpenForProducer($data->eProducer);
		$data->membershipRequestCampaign = $data->eStructure->canCommunication();

		// Sans date tenue, l'écran propose de les choisir parmi les dates de l'AMAP ; avec, parmi celles
		// qu'elle a ajoutées après les siennes.
		if($data->cDistributionHeld->empty()) {
			$data->eDistributionNext = new \amap\Distribution();
			$data->cDistributionAdded = new Collection();
		} else {

			$data->eDistributionNext = $data->cDistributionHeld->first();
			$data->cDistributionAdded = \amap\DistributionLib::getAdded($data->cDistributionDesignable, \amap\DistributionHolderLib::getLastDateByProducers(new Collection([$data->eProducer['id'] => $data->eProducer])));

			\amap\DistributionHolderLib::fillDistributions($data->eProducer['amap'], $data->cDistributionHeld);
			\amap\DistributionHolderLib::fillSalesOpen($data->eProducer, $data->cDistributionHeld);
			\amap\DistributionContentLib::fillByProducer($data->eProducer, $data->cDistributionHeld);

			// Les ventes de la prochaine date, et elle seule : la fiche n'en montre qu'une, et les autres
			// s'y ouvrent à la demande (`heldDeck`).
			\amap\SaleLib::fillSales($data->eProducer, $data->eDistributionNext);

			\amap\DistributionLib::fillPoints($data->cDistributionHeld);

		}

		throw new ViewAction($data);

	}, validate: ['canSelling'])
	/**
	 * Les règles de retrait de cette ferme dans cette AMAP, sur leur propre onglet.
	 *
	 * Un onglet et non un bloc sous les distributions : les règles se règlent une fois
	 * quand les dates se regardent chaque semaine, et le bloc poussait la fiche de la prochaine date
	 * hors de l'écran (arbitrage du 01/10).
	 */
	->read('/ferme/{id}/amap/{amap}/retrait', function($data) {

		$data->eStructure = $data->e;

		\amap\ProducerLib::validateSpace($data->eStructure, GET('amap', '?int'));

		$data->cProducer = \amap\ProducerLib::getMemorizedByProducer($data->eStructure);
		$data->eProducer = $data->cProducer->get(GET('amap'), new \amap\Producer())->validate();

		$data->canCreateAmap = $data->eUserOnline->acceptCreateAmap();
		$data->help = \amap\StartLib::hasHelp($data->eProducer['amap']);

		\amap\WalletLib::fillByProducer($data->eProducer);
		\amap\ContractLib::fillCurrentByProducer($data->eProducer);

		throw new ViewAction($data);

	}, validate: ['canSelling'])
	/**
	 * Ce qui est dû au producteur, un tableau par mode de règlement du rattachement
	 * (`SubscriptionPaymentLib::getModesByProducer()`), ouvert sur celui de l'adresse (`mode`) ou là où
	 * le producteur a à faire (`getModeFilter()`). Le bureau voit le tableau Cagnotte sur sa page
	 * Cagnottes, et crédite les cagnottes comme le producteur.
	 *
	 * Tout producteur a l'onglet : un adhérent peut lui devoir quelque chose quel que soit le mode.
	 */
	->read('/ferme/{id}/amap/{amap}/reglements', function($data) {

		$data->eStructure = $data->e;

		\amap\ProducerLib::validateSpace($data->eStructure, GET('amap', '?int'));

		$data->cProducer = \amap\ProducerLib::getMemorizedByProducer($data->eStructure);
		$data->eProducer = $data->cProducer->get(GET('amap'), new \amap\Producer())->validate();

		$data->canCreateAmap = $data->eUserOnline->acceptCreateAmap();
		$data->help = \amap\StartLib::hasHelp($data->eProducer['amap']);

		\amap\WalletLib::fillByProducer($data->eProducer);
		\amap\ContractLib::fillCurrentByProducer($data->eProducer);

		$data->modes = \amap\SubscriptionPaymentLib::getModesByProducer($data->eProducer, FALSE);
		$data->mode = \amap\SubscriptionPaymentLib::getModeFilter(GET('mode'), $data->modes);
		$data->dates = \amap\SubscriptionPaymentLib::getDatesByProducer($data->eProducer);
		$data->pdfDate = \amap\SubscriptionPaymentLib::getPdfDate($data->dates);

		throw new ViewAction($data);

	}, validate: ['canSelling'])
	// La fiche d'une date tenue, ouverte depuis le calendrier de l'écran de l'AMAP : la réponse ne redessine qu'elle.
	->read('heldDeck', function($data) use($readHeldDeck) {

		$readHeldDeck($data, GET('producer', '?int'), GET('distribution', '?int'), GET('contract', '?int'));

		throw new ViewAction($data);

	}, validate: ['canSelling'])
	// Les ventes de la date, un rang par produit et par adhérent, ouvertes depuis la branche Ventes de la fiche.
	->read('heldSales', function($data) use($readHeldDeck) {

		$readHeldDeck($data, GET('producer', '?int'), GET('distribution', '?int'), GET('contract', '?int'));

		throw new ViewAction($data);

	}, validate: ['canSelling'])
	/**
	 * Le panneau qui pèse la création des ventes avant de l'écrire.
	 *
	 * Le triplet de gardes est celui du geste qu'il ouvre, `acceptWrite()` comprise : un panneau qui
	 * s'ouvrirait là où l'action refuse ferait porter la règle à l'utilisateur, après coup (précédent :
	 * `page/producer.p.php:174`). Il se tient à la main ici parce que `read()` ne pose pas la paire
	 * d'écriture, là où le geste la reçoit de `write()`.
	 *
	 * La date se lit comme celle du geste, par `$readSalesOpen`.
	 */
	->read('createSales', function($data) use($readSalesOpen) {

		$readSalesOpen($data, GET('producer', '?int'), GET('distribution', '?int'), GET('contract', '?int'));

		\amap\SaleLib::fillSales($data->eProducer, $data->eDistribution);

		throw new ViewAction($data);

	}, validate: ['canWrite', 'acceptWrite', 'canSelling'])
	// ⚠️ `addValidate:` et non `validate:` : `write()` fait `array_merge($validate, $addValidate)`, donc
	// `validate:` **remplace** la paire `['canWrite', 'acceptWrite']` au lieu de s'y ajouter. Sans
	// `acceptWrite()`, `Structure::acceptWrite()` n'est plus appelée, et elle est le seul point qui
	// ferme l'écriture aux structures école, que `canSelling()` admet par `canSchool()`. Une école
	// créerait de vraies ventes et consommerait des numéros de document que rien ne rend. Aucun test
	// ne l'attrape : le critère de `WriteRightSentinel` est l'absence de `can*` dans la liste.
	->write('doCreateSales', function($data) use($readSalesOpen) {

		$readSalesOpen($data, POST('producer', '?int'), POST('distribution', '?int'), POST('contract', '?int'));

		// `build()` ne juge que l'état de la date, pour que le cron la traverse sans membre :
		// le droit du producteur connecté de vendre sur la boutique du collectif se vérifie donc ici.
		\selling\SaleLib::getShopDateForCreate($data->eStructure, $data->eDistribution['shopDate']['id']);

		$fw = new \FailWatch();

		// Le geste n'annonce pas la fin des commandes : la tâche est seule à en poser la marque, au
		// passage horaire qui suit la fermeture du producteur (`SaleLib::announceEndedByProducers()`).
		$data->skipped = [];
		\amap\SaleLib::createByDistribution($data->eProducer, $data->eDistribution, $data->skipped);

		$fw->validate();

		// La fiche se relit comme à son ouverture, bornée au même contrat : la réponse ciblée rend ce
		// qu'un rechargement rendrait, avec les chiffres d'après le geste.
		$data->eDistribution = \amap\DistributionHolderLib::getHeldDeck($data->eProducer, $data->eDistribution['id'], $data->eContract)->validate();

		throw new ViewAction($data);

	}, addValidate: ['canSelling'])
	/**
	 * « Annuler ma livraison », depuis la roue d'une date dépliée. Le triplet de gardes est
	 * celui du geste qu'il ouvre, pour la raison écrite sur `createSales`.
	 *
	 * Ouvert seul, le panneau se recharge sur sa propre adresse après le geste (`ajaxReload`,
	 * `framework/util/static/js/ajax.js`), et se rouvre par F5, un lien gardé ou un second onglet. Une
	 * livraison close depuis, par ce geste ou par le bureau, mène à la fiche de l'AMAP, sans message :
	 * l'état ne dit pas qui l'a close. Le 302 est explicite, `RedirectAction` répondant 301 par défaut,
	 * que le navigateur garderait même si la livraison se rouvrait.
	 */
	->read('cancelDelivery', function($data) use($readCancel) {

		$readCancel($data, GET('producer', '?int'), GET('distribution', '?int'), fn() => throw new RedirectAction(\amap\ListUi::urlAmap($data->eStructure, $data->eProducer), httpStatus: 'HTTP/1.1 302 Found'));

		$data->help = \amap\StartLib::hasHelp($data->eProducer['amap']);

		throw new ViewAction($data);

	}, validate: ['canWrite', 'acceptWrite', 'canSelling'])
	/**
	 * Le geste écrit la désignation, les lignes et les ventes
	 * (`DistributionHolderLib::cancelDelivery()`). La page se recharge : la date quitte la pile des
	 * livraisons, et celle qui reçoit les paniers reportés sur elle change de paniers.
	 *
	 * `addValidate:` et non `validate:`, pour la raison écrite sur `doCreateSales`.
	 */
	->write('doCancelDelivery', function($data) use($readCancel) {

		$readCancel($data, POST('producer', '?int'), POST('distribution', '?int'));

		\amap\DistributionHolderLib::cancelDelivery($data->eDistributionHolder, $_POST);

		throw new ReloadAction('amap', 'DistributionHolder::canceled');

	}, addValidate: ['canSelling'])
	/**
	 * Le panneau du report, rouvert pour la date d'accueil choisie (`AmapDistribution.refreshPostpone()`).
	 * Gardes et livraison close comme `cancelDelivery`.
	 */
	->read('postponeDelivery', function($data) use($readPostpone) {

		$readPostpone($data, GET('producer', '?int'), GET('distribution', '?int'), GET('postponedTo', '?int'), fn() => throw new RedirectAction(\amap\ListUi::urlAmap($data->eStructure, $data->eProducer), httpStatus: 'HTTP/1.1 302 Found'));

		$data->help = \amap\StartLib::hasHelp($data->eProducer['amap']);

		throw new ViewAction($data);

	}, validate: ['canWrite', 'acceptWrite', 'canSelling'])
	// `addValidate:` et non `validate:`, pour la raison écrite sur `doCreateSales`.
	->write('doPostponeDelivery', function($data) use($readPostpone) {

		$readPostpone($data, POST('producer', '?int'), POST('distribution', '?int'), POST('postponedTo', '?int'));

		\amap\DistributionHolderLib::postponeDelivery($data->eDistributionHolder, $_POST, 'producer');

		throw new ReloadAction('amap', 'DistributionHolder::postponed');

	}, addValidate: ['canSelling'])
	/**
	 * Le panneau du contenu d'une date, un champ par formule. Le triplet de gardes est celui du geste
	 * qu'il ouvre, pour la raison écrite sur `createSales`.
	 */
	->read('content', function($data) use($readContent) {

		$readContent($data, GET('producer', '?int'), GET('distribution', '?int'), GET('contract', '?int'));

		$data->eDistributionHolder = \amap\DistributionHolderLib::getByProducerAndDistribution($data->eProducer, $data->eDistribution['id'])->validate();
		$data->eDistributionHolder['distribution'] = $data->eDistribution;

		\amap\DistributionContentLib::fillDraft($data->eDistribution, GET('from') === 'previous');

		throw new ViewAction($data);

	}, validate: ['canWrite', 'acceptWrite', 'canSelling'])
	// `addValidate:` et non `validate:`, pour la raison écrite sur `doCreateSales`.
	->write('doContent', function($data) use($readContent) {

		$readContent($data, POST('producer', '?int'), POST('distribution', '?int'), POST('contract', '?int'));

		$fw = new \FailWatch();

		$cDistributionContent = \amap\DistributionContentLib::buildByDistribution($data->eDistribution, $_POST);

		$fw->validate();

		\amap\DistributionContentLib::saveByDistribution($cDistributionContent);

		// La fiche se relit comme à son ouverture, bornée au même contrat, avec le contenu écrit que sa
		// branche Contenu lit : la réponse ciblée rend ce qu'un rechargement rendrait.
		$data->eDistribution = \amap\DistributionHolderLib::getHeldDeck($data->eProducer, $data->eDistribution['id'], $data->eContract)->validate();

		throw new ViewAction($data);

	}, addValidate: ['canSelling'])
	/**
	 * L'interrupteur des quantités du panneau, sur la date que le panneau lit, et sur elle seule.
	 * `addValidate:` et non `validate:`, pour la raison écrite sur `doCreateSales`.
	 */
	->write('doUpdateContentQuantities', function($data) use($readContent) {

		$readContent($data, POST('producer', '?int'), POST('distribution', '?int'), NULL);

		$data->eDistributionHolder = \amap\DistributionHolderLib::getByProducerAndDistribution($data->eProducer, $data->eDistribution['id'])->validate();
		$data->eDistributionHolder['distribution'] = $data->eDistribution;

		\amap\DistributionHolderLib::updateContentQuantities($data->eDistributionHolder, $_POST);

		throw new ViewAction($data);

	}, addValidate: ['canSelling']);
?>
