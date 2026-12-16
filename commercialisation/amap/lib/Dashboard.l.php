<?php
namespace amap;

/**
 * Ce que l'AMAP apporte à l'accueil de sa structure : les producteurs qui demandent leurs dates, les
 * foyers qui demandent à adhérer, les places libérées sur un contrat qui a une liste d'attente, les
 * prochaines distributions, les postes de permanence qui manquent de monde, les adhésions qui
 * attendent un geste du bureau, les changements de formule qui attendent les producteurs, et les
 * étapes de la mise en route, tant qu'elle n'est pas faite.
 *
 * Elle apporte aussi une ligne à l'accueil d'un producteur, dans la file de ce qui attend un geste :
 * ses ventes d'AMAP que la tâche de nuit ne passera pas livrées faute d'informations légales
 * (`getLegal()`).
 *
 * Les blocs sont `light` : tout le package vit dans la base commune, rien ici ne branche une base de
 * structure. Le contrat de la paire est écrit dans `base/dashboard/CLAUDE.md` et tenu par
 * `base/dashboard/test/DashboardBlockSentinel.t.php`.
 *
 * Aucun montant n'en sort, ni cotisation ni engagement (arbitrage du cadrage L5) : ce que le bureau
 * vient faire sur l'accueil se compte en gestes, pas en euros.
 *
 * Aucun cache : un poste pourvu ou une demande acceptée doit quitter l'accueil tout de suite, et rien
 * n'efface encore une clé de cache (`base/dashboard/CLAUDE.md`, « Ce qui n'est pas encore écrit »). Les
 * lectures sont celles des écrans de l'AMAP, sur des index `(amap, status)`.
 */
class DashboardLib {

	/** Les dates que le bloc des distributions montre après la première, une par diapositive. */
	const int NEXT = 3;

	/** Les demandes d'adhésion que le bloc nomme avant de compter les autres. */
	const int REQUESTS = 5;

	/**
	 * Pas de `max` : une AMAP pose une date par semaine au plus, et les blocs n'en nomment que
	 * quelques-unes. Les permanences se lisent sur toutes les dates à venir, puisque le bloc en compte le total.
	 *
	 * Le droit des distributions est celui de la section : les dates sont celles du collectif, que le
	 * référent lit comme le bureau (`Distribution::canRead()`). Les postes et les adhésions sont des
	 * écrans du bureau (`duty.p.php`, `membership.p.php`, `canManage`), comme le choix des dates d'un
	 * producteur (`Producer::canUpdate()`).
	 *
	 * La mise en route est déclarée en premier et sur tout le rang (`WIDE`) : tant qu'elle n'est pas
	 * faite, c'est ce que le bureau vient faire sur l'accueil, et ses rangées tiennent nom, état et
	 * boutons sur une ligne. Elle disparaît quand chaque étape est faite ou remise à plus tard
	 * (`StartLib::getByAmap()`), et sur une AMAP fermée (`acceptAmapDates()`) : chaque étape prépare
	 * les premières dates, qu'une AMAP fermée ne pose plus.
	 *
	 * Les places libérées viennent ensuite, ce qui les range en tête de la grille : un geste qui attend
	 * le bureau, et qui a une échéance quand une place est proposée. `canManage`, comme les autres
	 * gestes du bureau sur l'accueil.
	 *
	 * Les producteurs sans date les suivent : rien n'y porte d'échéance, mais chacun attend du bureau
	 * un geste, et l'accueil est l'écran où le bureau vient chercher ce qui l'attend (décidé le
	 * 2026-11-24). Le bloc est fermé avec les dates, comme la mise en route. Les informations légales
	 * d'un producteur ne viennent pas sur l'accueil du bureau (décidé le 2026-11-24) : seul le
	 * producteur les remplit, et sa propre file le lui dit (`getContributions()`).
	 *
	 * Les demandes d'adhésion suivent : un foyer attend sa réponse pour souscrire, mais aucun panier ni
	 * aucune date n'en dépend encore. Les contrats finis à archiver viennent en dernier : rien n'attend
	 * leur archivage qu'eux-mêmes, et le bureau le fait quand ce qui reste ouvert est réglé.
	 *
	 * Les changements de formule restent dans la colonne par défaut, comme les invitations : la réponse
	 * est au producteur, le bureau les suit sans geste à faire.
	 *
	 * Chaque bloc n'est offert qu'à une AMAP (`acceptAmap()`) : la structure d'un producteur partage la
	 * paire, par sa ligne de la file (`getContributions()`), et ne doit voir aucun bloc du collectif,
	 * ni sur l'accueil, ni dans le réglage.
	 */
	public static function getBlocks(): array {

		return [
			'amap-start' => [
				'section' => 'amap',
				'column' => \dashboard\DashboardSetting::TODO,
				'shape' => \dashboard\DashboardSetting::WIDE,
				'right' => 'canManage',
				'accept' => ['acceptAmap', 'acceptAmapDates']
			],
			'amap-places' => [
				'section' => 'amap',
				'column' => \dashboard\DashboardSetting::TODO,
				'right' => 'canManage',
				'accept' => ['acceptAmap']
			],
			'amap-without-dates' => [
				'section' => 'amap',
				'column' => \dashboard\DashboardSetting::TODO,
				'right' => 'canManage',
				'accept' => ['acceptAmap', 'acceptAmapDates']
			],
			'amap-requests' => [
				'section' => 'amap',
				'column' => \dashboard\DashboardSetting::TODO,
				'right' => 'canManage',
				'accept' => ['acceptAmap']
			],
			'amap-archive' => [
				'section' => 'amap',
				'column' => \dashboard\DashboardSetting::TODO,
				'right' => 'canManage',
				'accept' => ['acceptAmap']
			],
			'amap-distributions' => [
				'section' => 'amap',
				'right' => 'canAmapCollective',
				'accept' => ['acceptAmap']
			],
			'amap-duties' => [
				'section' => 'amap',
				'right' => 'canManage',
				'accept' => ['acceptAmap']
			],
			'amap-memberships' => [
				'section' => 'amap',
				'right' => 'canManage',
				'accept' => ['acceptAmap']
			],
			'amap-changes' => [
				'section' => 'amap',
				'right' => 'canManage',
				'accept' => ['acceptAmap']
			],
			'amap-invites' => [
				'section' => 'amap',
				'right' => 'canManage',
				'accept' => ['acceptAmap']
			],
		];

	}

	/**
	 * La ligne d'un producteur dont les ventes d'AMAP ne passeront pas livrées, offerte à qui peut
	 * remplir les informations légales, sous les deux gardes de `updateLegal` : un membre
	 * (`canWrite()`), que `canSelling()` seul ne garantit pas à une ferme école, et une structure qui
	 * accepte l'écriture (`acceptUpdate()`), ce qu'une ferme école refuse. Les écrans AMAP du producteur
	 * lisent la ligne sous les mêmes gardes (`amap/page/index.p.php`).
	 *
	 * Ni `feature` ni `acceptAmap` : la ligne suit les ventes restées en attente, pas l'appartenance à
	 * une AMAP (arbitré le 16/10). Un producteur sorti de sa dernière AMAP perd `hasAmap`
	 * (`ProducerLib`) et garde ses ventes des dates passées, que personne ne livrerait sans elle.
	 */
	public static function getContributions(): array {

		return [
			'amap-legal' => [
				'slot' => 'queue',
				'section' => 'amap',
				'right' => ['canSelling', 'canWrite'],
				'accept' => ['acceptUpdate']
			],
			// Le raccourci d'une ferme qui livre une AMAP vers son écran AMAP, après celui des ventes, sous
			// la règle de l'entrée « AMAP » du menu de la vente (`assertAmapProducer()`).
			'amap-shortcut' => [
				'slot' => 'shortcut',
				'icon' => 'people',
				'section' => 'commercialisation',
				'right' => 'canSelling',
				'accept' => ['acceptAmapProducer'],
				'position' => 60
			]
		];

	}

	public static function load(string $name, \structure\Structure $eStructure, ?string $focus = NULL): ?array {

		return match($name) {
			'amap-legal' => self::getLegal($eStructure),
			'amap-without-dates' => self::getProducersWithoutDates($eStructure),
			'amap-places' => self::getPlaces($eStructure),
			'amap-requests' => self::getRequests($eStructure, $focus === \dashboard\DashboardSetting::ALL),
			'amap-archive' => self::getContractsToArchive($eStructure),
			'amap-distributions' => self::getDistributions($eStructure),
			'amap-duties' => self::getDuties($eStructure),
			'amap-memberships' => self::getMemberships($eStructure),
			'amap-changes' => self::getChanges($eStructure),
			'amap-invites' => self::getInvites($eStructure),
			'amap-start' => StartLib::getByAmap($eStructure)
		};

	}

	public static function getUrl(string $name, \structure\Structure $eStructure, ?array $data): string {

		return match($name) {
			'amap-without-dates' => \structure\StructureUi::urlAmapProducers($eStructure),
			'amap-places' => \structure\StructureUi::urlAmapProducers($eStructure),
			'amap-requests' => MembershipRequestUi::urlList($eStructure),
			'amap-archive' => \structure\StructureUi::urlAmapProducers($eStructure),
			'amap-distributions' => \structure\StructureUi::urlAmapDistributions($eStructure),
			'amap-duties' => DutyUi::urlList($eStructure),
			// Les cotisations dues se lisent sous leur jeton ; sans elles, le bloc ne compte que des adhésions
			// à relancer, qu'aucun jeton ne garde, et la liste s'ouvre entière.
			'amap-memberships' => \structure\StructureUi::urlAmapCustomers($eStructure).(($data !== NULL and $data['due'] > 0) ? '?membershipDue=1' : ''),
			// Aucun écran ne liste les changements de formule : chaque ligne mène à sa souscription, et
			// le pied à la liste des adhérents, d'où s'ouvrent leurs fiches.
			'amap-changes' => \structure\StructureUi::urlAmapCustomers($eStructure),
			'amap-invites' => ($data !== NULL and $data['producers'] > 0) ? ProducerUi::urlInvites($eStructure) : \structure\StructureUi::urlMembers($eStructure),
			// L'aide de l'AMAP n'est montrée qu'aux utilisateurs du drapeau (`Flag.t.php`) : les autres vont
			// aux fonctionnalités, qui disent aussi ce que l'AMAP sait faire.
			'amap-start' => AmapSetting::isEnabled(\user\ConnectionLib::getOnline()) ? \user\PassageUi::urlRelative(\learning\HelpUi::url('amap-demarrer')) : ConfigurationUi::urlFeatures($eStructure),
			'amap-legal' => '/structure/structure:updateLegal?id='.$eStructure['id'],
			'amap-shortcut' => \structure\StructureUi::urlSelling($eStructure, 'amap')
		};

	}

	/**
	 * Les chiffres de la tête du tableau de bord, bornés aux contrats publiés qui ne sont pas finis
	 * (`$today`), ceux qui courent et ceux qui viennent : les producteurs actifs qui en ont un, les
	 * adhérents qui y ont souscrit, et leurs souscriptions. Le brouillon n'est compté nulle part (CL-37, `SubscriptionLib::countEngagedByContract()`) :
	 * il n'engage personne, et un adhérent qui n'a qu'un brouillon n'a rien souscrit. Une résiliée compte
	 * tant qu'elle garde une date, comme dans la liste du bureau (`SubscriptionLib::getRunningByAmapAndCustomers()`) :
	 * résiliée sur son début, elle n'a rien livré ni rien dû.
	 */
	public static function getFigures(\structure\Structure $eStructure, string $today): array {

		$cContract = Contract::model()
			->select('id', 'producer')
			->whereProducer('IN', new ProducerModel()
				->select('id')
				->whereAmap($eStructure)
				->whereStatus(Producer::ACTIVE)
				->getSql())
			->whereStatus(Contract::OPEN)
			->whereEndAt('>=', $today)
			->getCollection();

		if($cContract->empty()) {
			return [
				'producers' => 0,
				'customers' => 0,
				'subscriptions' => 0
			];
		}

		$eSubscription = Subscription::model()
			->select([
				'subscriptions' => new \Sql('COUNT(*)', 'int'),
				'customers' => new \Sql('COUNT(DISTINCT customer)', 'int')
			])
			->whereContract('IN', $cContract)
			->whereStatus('IN', [Subscription::SIGNED, Subscription::CANCELED])
			->or(
				fn() => $this->whereStatus('!=', Subscription::CANCELED),
				fn() => $this->where(SubscriptionLib::getDistributionsTakenSql())
			)
			->get();

		return [
			'producers' => count(array_unique($cContract->getColumnCollection('producer')->getIds())),
			'customers' => $eSubscription['customers'],
			'subscriptions' => $eSubscription['subscriptions']
		];

	}

	/**
	 * Les contrats ouverts des producteurs de l'AMAP dont la période est écoulée
	 * (`Contract::STAGE_FINISHED`), que le bureau peut archiver à la place du producteur
	 * (`Contract::canArchive()`), du plus ancien au plus récent, ou `NULL` quand il n'y en a aucun.
	 * La carte rappelle le geste ; ce qui reste ouvert se lit dans le panneau qu'il ouvre. Une ligne
	 * par contrat, en valeurs simples comme les autres blocs : ce qu'un bloc rend part au cache
	 * (`DashboardLib::assertScalars()`).
	 */
	private static function getContractsToArchive(\structure\Structure $eStructure): ?array {

		$cContract = Contract::model()
			->select(['id', 'name', 'endAt', 'producer' => ['producer' => ['name']]])
			->whereProducer('IN', new ProducerModel()->select('id')->whereAmap($eStructure)->getSql())
			->whereStatus(Contract::OPEN)
			->whereEndAt('<', \Clock::date())
			->sort(['endAt' => SORT_ASC, 'name' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

		if($cContract->empty()) {
			return NULL;
		}

		$contracts = [];

		foreach($cContract as $eContract) {

			$contracts[] = [
				'id' => $eContract['id'],
				'name' => $eContract['name'],
				'producerName' => $eContract['producer']['producer']['name'],
				'endAt' => $eContract['endAt']
			];

		}

		return $contracts;

	}

	/**
	 * Les premières demandes d'adhésion en attente, les plus anciennes d'abord comme sur l'écran des
	 * demandes, chacune avec les autres demandes du même foyer probable
	 * (`MembershipRequestLib::fillHouseholds()`), puis le compte de celles que le bloc ne nomme pas.
	 * `NULL` sans formulaire d'adhésion, dont l'écran des demandes n'existe pas, ou sans demande.
	 */
	private static function getRequests(\structure\Structure $eStructure, bool $all): ?array {

		if(ConfigurationLib::readByStructure($eStructure)->hasFeature('form') === FALSE) {
			return NULL;
		}

		$cMembershipRequest = MembershipRequestLib::getByAmap($eStructure, MembershipRequest::WAITING);

		if($cMembershipRequest->empty()) {
			return NULL;
		}

		// Déroulé sur place (`DashboardSetting::ALL`), le bloc montre toutes les demandes qui attendent.
		$cMembershipRequestShown = $all ? $cMembershipRequest : $cMembershipRequest->slice(0, min(self::REQUESTS, $cMembershipRequest->count()), preserveKeys: TRUE);

		MembershipRequestLib::fillHouseholds($eStructure, $cMembershipRequestShown);

		$requests = [];

		foreach($cMembershipRequestShown as $eMembershipRequest) {

			$requests[] = [
				'id' => $eMembershipRequest['id'],
				'name' => $eMembershipRequest['firstName'].' '.$eMembershipRequest['lastName'],
				'createdAt' => $eMembershipRequest['createdAt'],
				'household' => self::getHousehold($eMembershipRequest['cMembershipRequestHousehold']),
				'sameName' => self::getHousehold($eMembershipRequest['cMembershipRequestSameName']),
				'sameAddress' => self::getHousehold($eMembershipRequest['cMembershipRequestSameAddress'])
			];

		}

		return [
			'requests' => $requests,
			'others' => $cMembershipRequest->count() - count($requests)
		];

	}

	/**
	 * Les demandes d'un même foyer en scalaires, le client d'une demande acceptée pour mener à sa fiche,
	 * et `active` quand cette fiche est encore dans l'AMAP.
	 */
	private static function getHousehold(\Collection $cMembershipRequest): array {

		return $cMembershipRequest->makeArray(fn(MembershipRequest $eMembershipRequest) => [
			'name' => $eMembershipRequest['firstName'].' '.$eMembershipRequest['lastName'],
			'customer' => ($eMembershipRequest['status'] === MembershipRequest::ACCEPTED) ? $eMembershipRequest['customer']['id'] : NULL,
			'active' => ($eMembershipRequest['status'] === MembershipRequest::ACCEPTED and $eMembershipRequest['customer']['status'] === \selling\Customer::ACTIVE)
		]);

	}

	/**
	 * Les changements de formule qui attendent les producteurs, les plus anciens d'abord, ou `NULL`
	 * quand aucun n'attend. Tous sont nommés : une souscription n'en porte qu'un à la fois
	 * (`SubscriptionRequestLib::getWaitingBySubscription()`), et la ligne est le seul chemin du bureau
	 * vers chacun.
	 *
	 * La date est celle de la première distribution que la nouvelle formule servirait, comme sur la
	 * carte du producteur (`SubscriptionRequestLib::prepareChange()`).
	 */
	private static function getChanges(\structure\Structure $eStructure): ?array {

		$cSubscriptionRequest = SubscriptionRequestLib::getWaitingChangesByAmap($eStructure);

		if($cSubscriptionRequest->empty()) {
			return NULL;
		}

		DistributionLib::fillWithYear($cSubscriptionRequest->getColumnCollection('eDistributionFirst'));

		$changes = [];

		foreach($cSubscriptionRequest as $eSubscriptionRequest) {

			$eSubscription = $eSubscriptionRequest['subscription'];
			$eDistributionFirst = $eSubscriptionRequest['eDistributionFirst'];
			$eContractProductCurrent = $eSubscriptionRequest['eContractProductCurrent'];
			$productId = $eSubscriptionRequest['product']['id'];

			$changes[] = [
				'subscription' => $eSubscription['id'],
				'producer' => $eSubscription['contract']['producer']['id'],
				'producerName' => $eSubscription['contract']['producer']['producer']['name'],
				'customer' => $eSubscription['customer']['id'],
				'customerName' => $eSubscription['customer']->getName(),
				// Une souscription dont la ligne a quitté le contrat garde son produit, que la carte du
				// producteur nomme aussi (`SubscriptionRequestUi::getFormulaName()`).
				'productCurrent' => self::getProductScalars($eContractProductCurrent->empty() ? $eSubscription['product'] : $eContractProductCurrent['product']),
				'numberCurrent' => $eContractProductCurrent->empty() ? NULL : $eContractProductCurrent['number'],
				'product' => self::getProductScalars($eSubscriptionRequest['product']),
				'number' => $eSubscriptionRequest['cContractProductOffered']->offsetExists($productId) ? $eSubscriptionRequest['cContractProductOffered'][$productId]['number'] : NULL,
				'date' => $eDistributionFirst->empty() ? NULL : $eDistributionFirst['shopDate']['deliveryDate'],
				'withYear' => $eDistributionFirst->empty() ? FALSE : $eDistributionFirst['withYear']
			];

		}

		return $changes;

	}

	/** Un produit en valeurs simples, ce que sa vignette et son nom lisent (`ProductUi::getVignette()`). */
	private static function getProductScalars(\product\Product $eProduct): array {

		return [
			'id' => $eProduct['id'],
			'name' => $eProduct['name'],
			'vignette' => $eProduct['vignette'],
			'profile' => $eProduct['profile']
		];

	}

	/** Les places de l'AMAP à proposer ou proposées (`ContractWaitingLib::getPlaces()`), `NULL` quand il n'y en a aucune. */
	private static function getPlaces(\structure\Structure $eStructure): ?array {

		$contracts = ContractWaitingLib::getPlaces(ContractWaitingLib::getActiveByAmap($eStructure));

		return ($contracts === []) ? NULL : $contracts;

	}

	/**
	 * Les dates à venir et actives, chacune avec ses postes comptés : le planning de l'écran des
	 * permanences, lu par son point d'entrée unique (`DutyLib::getPlanning()`), pour que l'accueil et
	 * l'écran ne puissent pas compter différemment. Une AMAP qui n'a pas allumé les permanences y rend
	 * ses dates sans poste.
	 *
	 * L'écran liste aussi les dates annulées, que l'accueil écarte (`getStaffable()`) : il annonce ce qui
	 * va se tenir, et une date annulée garde des postes que personne ne viendra tenir.
	 */
	private static function getPlanning(\structure\Structure $eStructure): \Collection {

		return DutyLib::getStaffable(DutyLib::getPlanning(DistributionLib::getByAmap($eStructure)), \Clock::date());

	}

	/**
	 * Les prochaines dates, chacune avec tous les producteurs qui la livrent, dans l'ordre de l'écran
	 * des distributions (`DistributionHolderLib::fillDistributions()`, par nom) : l'accueil les montre
	 * une à une, et chaque date nomme tous ses présents.
	 *
	 * Le créneau est celui de la distribution, et à défaut celui de ses points de retrait, du premier
	 * qui ouvre au dernier qui ferme, comme sur l'écran des distributions (`Distribution::getSlot()`).
	 *
	 * La permanence n'y entre pas : le bloc des permanences voisin (`getDuties()`) la dit date par date,
	 * et l'accueil ne la dit qu'une fois (retrait décidé le 2026-11-22). Les dates sont donc celles qui
	 * restent à tenir (`DutyLib::getStaffable()`), sans leurs postes.
	 *
	 * Une date qui ne tombe pas l'année en cours porte son année (`DistributionLib::fillWithYear()`),
	 * comme dans le bloc des permanences.
	 *
	 * Sans date active à venir, le bloc dit la dernière date tenue, comme l'écran des distributions, et
	 * propose de poser les suivantes à qui le peut (décidé le 2026-11-21) : `distributions` est vide,
	 * `last` et `withYear` datent la dernière, `create` dit si le geste s'offre. Rien sans aucune date
	 * active, la mise en route parlant alors seule.
	 */
	private static function getDistributions(\structure\Structure $eStructure): ?array {

		$cDistributionAmap = DistributionLib::getByAmap($eStructure);
		$cDistribution = DutyLib::getStaffable($cDistributionAmap, \Clock::date());

		if($cDistribution->empty()) {

			$summary = DistributionLib::getSummary($cDistributionAmap);

			if($summary['last'] === NULL) {
				return NULL;
			}

			return [
				'distributions' => [],
				'last' => $summary['last'],
				'withYear' => DistributionLib::isOutsideYear($summary['last'], $summary['today']),
				'create' => ($eStructure->canManage() and $eStructure->acceptAmapDates())
			] + self::getDays();

		}

		// Collection::slice() lève dès que la longueur demandée dépasse ce qui reste après la position :
		// les dernières dates posées ne sont plus quatre.
		$cDistributionShown = $cDistribution->slice(0, min(self::NEXT + 1, $cDistribution->count()), preserveKeys: TRUE);

		DistributionHolderLib::fillDistributions($eStructure, $cDistributionShown);
		DistributionLib::fillPoints($cDistributionShown);
		DistributionLib::fillWithYear($cDistributionShown);

		$distributions = [];

		foreach($cDistributionShown as $eDistribution) {

			[$slotStart, $slotEnd] = $eDistribution->getSlot();

			$distributions[] = [
				'date' => $eDistribution['shopDate']['deliveryDate'],
				'withYear' => $eDistribution['withYear'],
				'slotStart' => $slotStart,
				'slotEnd' => $slotEnd,
				'producers' => self::getProducers($eDistribution['cDistributionHolder'])
			];

		}

		return [
			'distributions' => $distributions
		] + self::getDays();

	}

	/** Les producteurs de ces porteurs, dans l'ordre de l'écran des distributions. */
	private static function getProducers(\Collection $cDistributionHolder): array {

		$producers = [];

		foreach($cDistributionHolder as $eDistributionHolder) {
			$producers[] = self::getProducer($eDistributionHolder['producer']['producer']);
		}

		return $producers;

	}

	/** Ce que le médaillon et le nom d'un producteur demandent, en scalaires (`base/dashboard/CLAUDE.md`). */
	private static function getProducer(\structure\Structure $eStructureProducer): array {

		return [
			'id' => $eStructureProducer['id'],
			'name' => $eStructureProducer['name'],
			'logo' => $eStructureProducer['logo'],
			'defaultLogo' => $eStructureProducer['defaultLogo']
		];

	}

	/**
	 * Les places de permanence à pourvoir sur les prochaines dates (`DutyLib::getToStaff()`), jusqu'à la
	 * dernière qu'il regarde. Puis une ligne par date qui manque de monde.
	 *
	 * Chaque date porte son état, ses inscrits et les places de tous ses postes, ce que la ligne de la
	 * date montre sur la page Permanences (`DutyLib::applyStaffing()`), pour que les deux écrans disent la
	 * même pastille. Elle porte aussi où mène sa ligne : le poste à pourvoir quand il est seul, que le panneau
	 * « Inscrire quelqu'un » sert, et le droit de ce panneau (`assertVolunteer`,
	 * `DutyLib::applyAssertions()`). Le panneau ne reçoit qu'un poste, donc une date qui en a plusieurs
	 * à pourvoir n'en nomme aucun.
	 *
	 * L'alerte dite est celle de la première date qui manque de monde : c'est la plus proche, donc celle
	 * dont le courriel au bureau est parti le premier ou partira le premier.
	 *
	 * Chaque date, et la dernière regardée, gardent l'année que `DutyLib::getPlanning()` leur pose, celle
	 * d'une date qui ne tombe pas l'année en cours.
	 */
	private static function getDuties(\structure\Structure $eStructure): ?array {

		$toStaff = DutyLib::getToStaff(self::getPlanning($eStructure));

		if($toStaff['cDistribution']->empty()) {
			return NULL;
		}

		$dates = [];

		foreach($toStaff['cDistribution'] as $eDistribution) {

			$dates[] = [
				'date' => $eDistribution['shopDate']['deliveryDate'],
				'withYear' => $eDistribution['withYear'],
				'staffing' => $eDistribution['staffing'],
				'places' => $eDistribution['places'],
				'filled' => $eDistribution['filled'],
				'dutyToStaff' => ($eDistribution['cDutyToStaff']->count() === 1) ? $eDistribution['cDutyToStaff']->first()['id'] : NULL,
				'assertVolunteer' => $eDistribution['assertVolunteer']
			];

		}

		return [
			'places' => $toStaff['places'],
			'until' => $toStaff['eDistributionLast']['shopDate']['deliveryDate'],
			'untilWithYear' => $toStaff['eDistributionLast']['withYear'],
			'dates' => $dates,
			'alertedAt' => $toStaff['cDistribution']->first()['dutyAlertEmailedAt']
		] + self::getDays();

	}

	/**
	 * Les deux jours que l'accueil nomme au lieu de les dater (`\dashboard\DashboardUi::getDate()`),
	 * lus ici parce que l'heure est une donnée : une UI qui lit l'horloge décide de ce qu'elle rend.
	 */
	private static function getDays(): array {

		return [
			'today' => \Clock::date(),
			'tomorrow' => date('Y-m-d', \Clock::shift('+1 DAY'))
		];

	}

	/**
	 * Deux comptes, un par geste du bureau : encaisser une cotisation restée due (G9-16, règle de
	 * `MembershipLib::whereDue()`), relancer une adhésion qui arrive à son terme. Les demandes
	 * d'adhésion ont leur bloc (`getRequests()`), qui nomme chaque foyer au lieu de le compter.
	 * Un compte nul ne se montre pas, et le bloc disparaît quand tous le sont (arbitrage
	 * du cadrage L5, question 4).
	 *
	 * Le cadrage comptait aussi les adhésions `WAITING`, et elles ne se comptent pas : depuis
	 * `8885b4903`, plus aucun chemin du produit n'écrit ce statut, une demande acceptée donnant une
	 * adhésion valide comme au bureau, et la reprise `migration/2026-10-03-amap-adhesions-attendues.md`
	 * a passé les dernières à valides. Le compte serait toujours nul.
	 *
	 * La relance n'est un geste du bureau que si l'AMAP a éteint le courriel de relance : allumé, il
	 * part la nuit même (`MembershipLib::remind()`), et un bureau qui relancerait à la main sur la foi
	 * de l'accueil ferait recevoir deux messages à l'adhérent. Éteint, l'ensemble compté reste celui de
	 * `getRemindable()`, pour ne pas écrire une seconde règle de la fenêtre de relance qui divergerait
	 * de la sienne ; une adhésion échue n'y reste pas, `MembershipLib::expire()` la sortant de `VALID`
	 * chaque nuit.
	 */
	private static function getMemberships(\structure\Structure $eStructure): ?array {

		$eConfiguration = ConfigurationLib::readByStructure($eStructure);

		$remindable = 0;

		if($eConfiguration['emailMembership'] === FALSE) {
			$remindable = MembershipLib::getRemindable($eConfiguration)->count();
		}

		$counts = [
			'due' => MembershipLib::countDueByAmap($eStructure),
			'remindable' => $remindable
		];

		if(array_sum($counts) === 0) {
			return NULL;
		}

		return $counts;

	}

	/**
	 * Les invitations envoyées que personne n'a encore acceptées, producteurs et administrateurs, `NULL`
	 * quand il n'y en a aucune. Le bureau n'a rien à y faire, d'où la colonne Suivre : l'invité répond.
	 *
	 * Une invitation utilisée, épuisée ou expirée n'attend plus personne (`InviteLib::applyWaiting()`). Les
	 * deux comptes rendent ce que la mise en route compte sur sa liste (`StartLib::getCounts()`), ce que
	 * `StartTest::testUsedInvitesDoNotCount()` éprouve sur les deux à la fois.
	 */
	private static function getInvites(\structure\Structure $eStructure): ?array {

		$counts = [
			'producers' => \structure\InviteLib::countMembersByRoleFqn($eStructure, 'producer'),
			'admins' => \structure\InviteLib::countAdminsByStructure($eStructure)
		];

		if(array_sum($counts) === 0) {
			return NULL;
		}

		return $counts;

	}

	/**
	 * Les producteurs actifs qui ne tiennent aucune des distributions à venir
	 * (`DistributionHolderLib::fillProducers()`), dans l'ordre de la liste des producteurs, ou `NULL`
	 * quand chacun en tient une. Rien sans distribution active à venir : il n'y a aucune date à choisir.
	 */
	private static function getProducersWithoutDates(\structure\Structure $eStructure): ?array {

		if(DistributionLib::getUpcomingByAmap($eStructure, ['id'])->empty()) {
			return NULL;
		}

		$cProducer = ProducerLib::getByAmap($eStructure, properties: ['id', 'producer' => ['name', 'logo', 'defaultLogo']]);

		DistributionHolderLib::fillProducers($eStructure, $cProducer);

		$producers = $cProducer
			->find(fn(Producer $eProducer) => ($eProducer['holds'] === 0))
			->makeArray(fn(Producer $eProducer) => [
				'id' => $eProducer['id'],
				'producer' => self::getProducer($eProducer['producer'])
			]);

		return ($producers === []) ? NULL : $producers;

	}

	/**
	 * Les ventes d'AMAP d'un producteur que la tâche de nuit ne passera pas livrées, faute
	 * d'informations légales (`SaleLib::deliverDueBy()`), ou `NULL` quand il n'y en a pas.
	 *
	 * Celles des dates passées d'abord, que la tâche a déjà sautées : leur nombre, la plus ancienne date
	 * en échéance et le retard compté depuis elle, que la file met en rouge. Sinon celles de la prochaine
	 * date seule, celle que la ligne nomme et que la tâche sautera le lendemain. `missing` dit ce qui
	 * manque à la structure, que nomment la ligne et le bloc des écrans AMAP du producteur
	 * (`ProducerUi::getLegalTodo()`), qui lisent ce même tableau.
	 *
	 * La population est celle de la tâche (`SaleLib::applyAmapDue()`), bornée aux AMAP où le producteur
	 * a une ligne `amapProducer`, active ou retirée : une ligne ne s'efface pas, et un producteur sorti
	 * garde les ventes de ses dates passées. Le partage entre passé et à venir se lit sur
	 * `sellingSale.deliveredAt` et non sur la date de boutique : déplacer une distribution récrit le jour
	 * de ses ventes avec le sien (`DistributionLib`), donc les deux disent le même jour.
	 *
	 * Une structure qui a ses informations ne paie aucune requête.
	 */
	private static function getLegal(\structure\Structure $eStructure): ?array {

		if($eStructure->isLegalInfo()) {
			return NULL;
		}

		$mProducer = new ProducerModel()
			->select('amap')
			->whereProducer($eStructure);

		$mDistribution = new DistributionModel()
			->whereAmap('IN', $mProducer->getSql('u'));

		$mSale = \selling\Sale::model();
		$today = $mSale->format(\Clock::date());

		$cSale = SaleLib::applyAmapDue($mSale, $mDistribution, NULL)
			->select([
				'deliveredAt',
				'sales' => new \Sql('COUNT(*)', 'int'),
				'waitingDays' => new \Sql('DATEDIFF('.$today.', deliveredAt)', 'int')
			])
			->whereStructure($eStructure)
			->group('deliveredAt')
			->sort(['deliveredAt' => SORT_ASC])
			->getCollection();

		$sales = 0;
		$eSaleOldest = new \selling\Sale();

		foreach($cSale as $eSale) {

			if($eSale['waitingDays'] > 0) {
				$sales += $eSale['sales'];
				if($eSaleOldest->empty()) {
					$eSaleOldest = $eSale;
				}
			} else if($eSaleOldest->empty()) {
				return [
					'sales' => $eSale['sales'],
					'dueAt' => $eSale['deliveredAt'],
					'waitingDays' => NULL,
					'missing' => $eStructure->getLegalMissing()
				];
			} else {
				break;
			}

		}

		if($eSaleOldest->empty()) {
			return NULL;
		}

		return [
			'sales' => $sales,
			'dueAt' => $eSaleOldest['deliveredAt'],
			'waitingDays' => $eSaleOldest['waitingDays'],
			'missing' => $eStructure->getLegalMissing()
		];

	}

}
?>
