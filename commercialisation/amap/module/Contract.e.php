<?php
namespace amap;

class Contract extends ContractElement {

	/**
	 * L'état courant se dérive de la période et de l'AMAP, il ne se stocke pas : ces quatre valeurs ne
	 * sont donc pas des valeurs de l'enum `status`, et elles portent un autre mot pour qu'on ne les y
	 * range jamais. `DRAFT`, `OPEN` et `ARCHIVED` restent les seules valeurs stockables, chacune étant
	 * la trace d'un geste humain. `STAGE_CLOSED` ne sort que de `getStageShown()`, pour une AMAP
	 * fermée comme pour une clôture des souscriptions passée.
	 */
	const STAGE_OPEN = 'stage-open';
	const STAGE_RUNNING = 'stage-running';
	const STAGE_FINISHED = 'stage-finished';
	const STAGE_CLOSED = 'stage-closed';

	/**
	 * Le groupe d'un contrat terminé dans le tableau des terminés, posé par `ContractLib::split()` sur
	 * `finishedAs` et jamais stocké : à reconduire, à archiver, archivé.
	 */
	const FINISHED_RENEW = 'finished-renew';
	const FINISHED_ARCHIVE = 'finished-archive';
	const FINISHED_ARCHIVED = 'finished-archived';

	/**
	 * Le mode effectif `$paymentMode` se règle-t-il par la cagnotte de la fiche : la cagnotte libre, et
	 * l'échéancier, dont chaque échéance notée crédite la cagnotte et chaque livraison la débite.
	 */
	public static function settlesByWallet(string $paymentMode): bool {
		return ($paymentMode === Contract::WALLET or self::isScheduleMode($paymentMode));
	}

	/** Le mode effectif `$paymentMode` a-t-il des échéances que le producteur note réglées. */
	public static function isScheduleMode(string $paymentMode): bool {
		return ($paymentMode === Contract::SCHEDULE);
	}

	/**
	 * Le mode effectif `$paymentMode` pose-t-il des échéances (`SubscriptionPaymentLib::createBySubscription()`) :
	 * la cagnotte se débite à chaque distribution livrée, et la facture porte les distributions livrées
	 * de sa période.
	 */
	public static function createsPayments(string $paymentMode): bool {

		return match($paymentMode) {
			Contract::SALE, Contract::SCHEDULE => TRUE,
			Contract::WALLET, Contract::INVOICE => FALSE
		};

	}

	/**
	 * Le rattachement voyage avec le contrat : les deux portes de lecture et la porte d'écriture le
	 * lisent toutes, et la fiche affiche le nom du collectif.
	 *
	 * La sélection des deux structures est explicite, comme celle de
	 * `ProducerLib::getByAmapAndId()` : `Structure::getSelection()` ferait descendre le SIRET,
	 * l'adresse légale et une entrée paresseuse dont la closure ouvre la base de la ferme.
	 * `producerType` évite la seconde requête de `Structure::producerType()`, que `canSelling()`
	 * emprunte par `canSchool()`.
	 */
	public static function getSelection(): array {

		return parent::getSelection() + [
			'producer' => [
				'status',
				// Les règles de retrait sont portées par la participation du producteur à l'AMAP et
				// non par le contrat, qui n'en affiche que la valeur : sans elles ici, le délégué ne les
				// fait pas descendre et tout ce qui les lit à partir d'un contrat lèverait.
				'absenceBy', 'contentAnnouncedDays',
				// `canCompose()` la lit sur chaque contrat dont l'écran propose de changer les produits.
				'manage',
				// `status` pour `acceptNewSubscription()` : un collectif fermé ne prend plus de souscription.
				'amap' => ['name', 'logo', 'defaultLogo', 'banner', 'type', 'legalEmail', 'status'],
				// Le pays et le code postal choisissent la grille où se lisent les taux de TVA du producteur (`Structure::getVatZone()`)
				'producer' => ['name', 'logo', 'defaultLogo', 'type', 'producerType', 'legalEmail', 'legalCountry', 'legalPostcode']
			]
		];

	}

	/**
	 * Où en est le contrat aujourd'hui, ce que `status` ne dit pas et n'a pas à dire : la position du
	 * jour dans la période ne se stocke pas, sinon elle se périme et il faut une tâche pour la tenir
	 * à jour.
	 *
	 * Rend une constante et jamais un libellé : la traduction est de la présentation, et le describer
	 * de `ui/Contract.u.php` la porte.
	 */
	public function getStage(): string {

		$this->expects(['status', 'startAt', 'endAt']);

		if($this['status'] !== Contract::OPEN) {
			return $this['status'];
		}

		if($this['endAt'] < \Clock::date()) {
			return Contract::STAGE_FINISHED;
		}

		if($this['startAt'] <= \Clock::date()) {
			return Contract::STAGE_RUNNING;
		}

		return Contract::STAGE_OPEN;

	}

	/**
	 * L'état que les écrans montrent : un contrat ouvert aux souscriptions n'en prend plus dans une
	 * AMAP fermée (`acceptNewSubscription()`), ni une fois sa clôture passée, où l'adhérent lit que les
	 * souscriptions sont closes (`SubscriptionLib::REFUSED_SUBSCRIPTION_CLOSED`). Le dire ouvert
	 * promettrait un geste refusé. Le délai de gestion qui suit la clôture n'ouvre qu'à celui qui
	 * inscrit (`Subscription::canSubscribe()`), et ne rouvre pas le contrat aux adhérents. Un contrat
	 * en cours ou terminé le reste, ce qui y est signé se servant jusqu'au bout de sa saison.
	 *
	 * `getStage()` reste l'état des dates du contrat, que les calculs lisent : la fermeture de l'AMAP
	 * et la clôture ne changent ni la saison ni ce qui s'y sert, seulement ce que l'écran propose.
	 */
	public function getStageShown(): string {

		$stage = $this->getStage();

		if($stage !== Contract::STAGE_OPEN) {
			return $stage;
		}

		$this->expects(['subscriptionEndAt']);

		if(
			$this->acceptNewSubscription() === FALSE or
			($this['subscriptionEndAt'] !== NULL and $this->hasSubscriptionEndAhead() === FALSE)
		) {
			return Contract::STAGE_CLOSED;
		}

		return $stage;

	}

	/**
	 * Un brouillon ouvert avant que son producteur tienne une date n'a pas de période : elle se choisit
	 * sur la marche « La période » (`acceptUpdatePeriod()`), qui la change ensuite tant que le contrat
	 * reste brouillon, et la publication l'exige. Un contrat sans
	 * période n'est donc jamais que brouillon, et tout ce qui le lit après la publication la trouve.
	 */
	public function hasPeriod(): bool {

		$this->expects(['startAt']);
		return ($this['startAt'] !== NULL);

	}

	/**
	 * La commande est figée : le contrat la fige à la clôture des souscriptions, et la clôture est
	 * passée. La règle vit ici et nulle part ailleurs, et la grille d'une souscription en ferme les
	 * dates à l'adhérent (`Subscription::isOrderClosedBySubscriptionEnd()`). La borne est celle de
	 * `hasSubscriptionEndAhead()`, dont le jour de la clôture reste ouvert, et une clôture vide ne
	 * fige rien : elle n'est pas passée, elle n'existe pas.
	 */
	public function isOrderFrozen(): bool {

		$this->expects(['subscriptionEndClosesOrder', 'subscriptionEndAt']);

		return (
			$this['subscriptionEndClosesOrder'] and
			$this['subscriptionEndAt'] !== NULL and
			$this->hasSubscriptionEndAhead() === FALSE
		);

	}

	/**
	 * Le producteur a écrit des conditions particulières : sans texte, la case « J'accepte les
	 * conditions particulières » ferait accepter ce que l'adhérent ne peut pas lire. Se lit sur le
	 * contrat relu en base, jamais sur ce qu'un formulaire envoie : ouvert avant que le producteur
	 * écrive ses conditions, il se refuse à la signature au lieu de signer sans elles.
	 */
	public function hasConditions(): bool {

		$this->expects(['conditions']);
		return ($this['conditions'] !== NULL);

	}

	/**
	 * Une date que l'adhérent décoche en souscrivant devient une absence, reportée sur une date qu'il
	 * coche et payée comme les autres : sur une saison de paniers en report, l'adhérent paie toutes les
	 * livraisons, et seul le maximum d'absences borne ce qu'il déplace. Sans maximum, le contrat ne
	 * compte pas d'absences, et une date décochée reste une date que l'adhérent ne prend pas.
	 */
	public function hasAbsencesAtSignature(): bool {

		$this->expects(['profile', 'absence', 'absencesMax']);

		return (
			$this['profile'] === Contract::SEASON_BASKET and
			$this['absence'] === Contract::POSTPONE and
			$this['absencesMax'] !== NULL
		);

	}

	/**
	 * Une place reste à prendre, ou le contrat ne limite pas ses places (`NULL`). `placesLeft` est posé
	 * par la page, comme pour `acceptEnroll()`.
	 */
	public function hasPlaceLeft(): bool {

		$this->expects(['placesLeft']);

		return ($this['placesLeft'] === NULL or $this['placesLeft'] > 0);

	}

	/**
	 * Il reste une date avant laquelle signer : la clôture des souscriptions est fixée et n'est pas
	 * passée. Une clôture vide n'en est pas une (`Subscription::getSubscriptionDeadline()`), et une
	 * clôture passée ne laisse plus rien à annoncer.
	 */
	public function hasSubscriptionEndAhead(): bool {

		$this->expects(['subscriptionEndAt']);
		return ($this['subscriptionEndAt'] !== NULL and \Clock::date() <= $this['subscriptionEndAt']);

	}

	/**
	 * Deux portes, et la première qui passe suffit : celle de la ferme, parce que c'est son contrat,
	 * et celle du collectif, qui fait entrer le bureau et le référent d'un même geste.
	 *
	 * ⚠️ `canAmapCollective()` est vraie pour un référent dès qu'il suit **au moins un** producteur
	 * actif du collectif, donc un référent du producteur A lit la fiche d'un contrat du producteur B.
	 * C'est la porte telle qu'elle a été décidée ; la borner au producteur suivi coûterait un terme,
	 * `in_array($this['producer']['id'], ReferentLib::getMemorizedProducerIdsByAmap($this['producer']['amap']), TRUE)`,
	 * sur la liste que `canAmapCollective()` a déjà payée.
	 */
	public function canRead(): bool {

		$this->expects(['producer' => ['amap', 'producer']]);

		return (
			$this['producer']['producer']->canSelling() or
			$this['producer']['amap']->canAmapCollective()
		);

	}

	/**
	 * Exporter le bilan du contrat : il nomme chaque adhérent avec ce qu'il a réglé, et ne sort donc
	 * que sous la garde de tous les exports CSV du dépôt, `canPersonalData`, du côté producteur comme
	 * du côté collectif.
	 */
	public function canExportBalance(): bool {

		$this->expects(['producer' => ['amap', 'producer']]);

		return (
			$this['producer']['producer']->canPersonalData() or
			$this['producer']['amap']->canPersonalData()
		);

	}

	/**
	 * Lire les cagnottes des adhérents au bilan du contrat. Le solde est celui de la fiche de
	 * l'adhérent chez le producteur, que sa boutique et les autres AMAP qu'il livre partagent : il se
	 * lit chez le producteur, et au collectif par le bureau seul, comme sur ses autres écrans de
	 * cagnotte. Le référent, que `canRead()` fait entrer, n'y lit que le contrat.
	 */
	public function canReadWallets(): bool {

		$this->expects(['producer' => ['amap', 'producer']]);

		return (
			$this['producer']['producer']->canSelling() or
			$this['producer']['amap']->canManage()
		);

	}

	/**
	 * Engager quelqu'un sur ce contrat : la porte de l'onglet, l'écran d'inscription, et le délai de
	 * gestion qui prolonge la clôture pour celui qui inscrit.
	 *
	 * Trois personnes, la première qui passe suffit : le producteur qui gère la ferme, le bureau du
	 * collectif, qui tient le contrat papier de l'adhérent qu'il inscrit, et le référent **que ce
	 * producteur-là a désigné** (R-62, « il inscrit un adhérent […] chez le producteur qui l'a
	 * désigné ; il regarde les autres sans y toucher »).
	 *
	 * ⚠️ C'est la différence avec `canRead()`, et elle est le sujet même de la méthode :
	 * `canAmapCollective()` ouvre à tout référent du collectif, donc à celui du producteur B sur un
	 * contrat du producteur A. Ce que lire permet, inscrire ne le permet pas. La borne est la liste
	 * que le droit d'entrer a déjà payée, et non une lecture de plus.
	 *
	 * Ce droit porte aussi `Subscription::canSign()` : qui inscrit signe un brouillon et décline un
	 * renouvellement à la place de l'adhérent, le bureau compris.
	 */
	public function canEnroll(): bool {

		$this->expects(['producer' => ['amap', 'producer']]);

		return (
			$this['producer']['producer']->canManage() or
			$this['producer']['amap']->canManage() or
			in_array($this['producer']['id'], ReferentLib::getMemorizedProducerIdsByAmap($this['producer']['amap']), TRUE)
		);

	}

	/**
	 * L'état du contrat devant une inscription, et rien que lui.
	 *
	 * Les refus sont ceux de la route `…/inscrire` (`page/subscription.p.php`), qui rend un 404 sur
	 * le premier et un 403 sur les autres. Ils sont ici parce qu'un écran ne propose pas un geste que
	 * l'action refusera, et non pour doubler la route.
	 *
	 * ⚠️ Aucun ne se déduit de `status`, qui vaut encore `OPEN` sur un contrat dont les souscriptions
	 * sont closes, dont les places sont prises, que plus aucun point ne sert, ou qui a commencé en
	 * refusant les souscriptions en cours de route (`isLateDenied()`).
	 *
	 * `placesLeft` et `pointsServed` sont posés par la page : les compter coûte une requête, et un
	 * élément n'en fait pas.
	 */
	public function acceptEnroll(): bool {

		$this->expects(['status', 'profile', 'placesLeft', 'pointsServed']);

		return (
			$this['status'] === Contract::OPEN and
			// `NULL` est le contrat qui ne limite pas ses places, et non une place manquante.
			($this['placesLeft'] === NULL or $this['placesLeft'] > 0) and
			// Sans point actif, `shopPoint` partirait en caché sur une valeur qui n'existe pas et le
			// formulaire n'aurait pas d'issue.
			$this['pointsServed'] > 0 and
			$this->isLateDenied() === FALSE
		);

	}

	/**
	 * B-7 : un contrat commencé qui refuse les souscriptions en cours de route n'en prend plus
	 * aucune, ni de l'adhérent ni de qui l'inscrit. C'est l'un des refus de
	 * `SubscriptionLib::isSubscribable()`, que l'étape `contract.subscribable` pèse à l'envoi.
	 */
	public function isLateDenied(): bool {

		$this->expects(['startAt', 'subscriptionLate']);

		return ($this['startAt'] <= \Clock::date() and $this['subscriptionLate'] === Contract::DENIED);

	}

	/**
	 * Le droit et l'état d'un coup, sur le modèle des `assert*` du cadriciel
	 * (`framework/core/Data.php`), qui ne couvrent que le CRUD.
	 *
	 * ⚠️ Les quatre `assert*` de cette classe ouvrent par `assertAll()`, comme ceux du cadriciel : un
	 * module qui le surcharge (`shop\Shop`, `shop\Date`, `selling\Invoice`) ferme tous ses gestes
	 * d'un coup, et un `assert*` qui l'oublie resterait ouvert seul.
	 *
	 * ⚠️ La clôture est ici et non dans `acceptEnroll()` parce qu'elle n'est ni un droit ni un état :
	 * le délai de gestion prolonge la date pour celui qui inscrit, donc la même journée est close
	 * pour l'adhérent et ouverte pour le producteur. C'est `Subscription::canSubscribe()` qui en
	 * décide, à partir d'une souscription construite sur ce contrat, comme
	 * `SubscriptionLib::getSubscribableByAmap()`.
	 *
	 * Cette souscription répond par `assertCreate()`, qui joint à la clôture l'état que l'envoi pèse
	 * (`Subscription::acceptCreate()`) : le bouton d'un collectif fermé mènerait sinon à un refus.
	 */
	public function assertEnroll(): bool {

		return (
			$this->assertAll() and
			$this->acceptEnroll() and
			$this->canEnroll() and
			new Subscription(['contract' => $this])->assertCreate()
		);

	}

	/**
	 * ⚠️ Épinglé et non hérité : `canWrite()` retombe sur `canRead()`, qui s'ouvre au collectif, donc
	 * l'héritage donnerait l'écriture du contrat au bureau et au référent.
	 *
	 * `canManage()` et non `canSelling()`, qui laisse en plus passer tout compte connecté sur une
	 * ferme école.
	 */
	public function canWrite(): bool {

		$this->expects(['producer' => ['producer']]);
		return $this['producer']['producer']->canManage();

	}

	/**
	 * Préparer un contrat : le créer, régler sa page de réglages, le dupliquer. Les trois personnes de
	 * `canEnroll()`, la première qui passe suffit : le producteur qui gère la ferme, le bureau du
	 * collectif, et le référent **que ce producteur-là a désigné**, borné pour la même raison.
	 *
	 * ⚠️ Un droit à côté de `canWrite()`, jamais à sa place : créer un produit reste le geste de celui
	 * qui tient la ferme, qui s'engage auprès des adhérents, archiver ne s'ouvre au bureau qu'une fois
	 * le contrat fini (`canArchive()`), composer les lignes de produit ne s'ouvre au bureau et au
	 * référent que sous l'autorisation du producteur (`canCompose()`), et publier ne s'ouvre au
	 * collectif que sur ce qu'il a préparé (`canPublish()`). Les routes qui préparent le demandent
	 * une par une (`page/contract.p.php`), et `canUpdate()` n'est pas épinglé dessus, sans quoi les
	 * routes de produit restées sur `canUpdate()` s'ouvriraient au collectif.
	 *
	 * `ModuleApi` n'appelle que les `accept*`, donc ce droit ne pèse rien depuis l'API : le package
	 * n'expose aucun `.a.php`, et celui qui en écrira un aura à le poser lui-même.
	 */
	public function canPrepare(): bool {

		$this->expects(['producer' => ['amap', 'producer']]);

		return (
			$this['producer']['producer']->canManage() or
			$this['producer']['amap']->canManage() or
			in_array($this['producer']['id'], ReferentLib::getMemorizedProducerIdsByAmap($this['producer']['amap']), TRUE)
		);

	}

	/**
	 * Épinglé : l'héritage retomberait sur `canWrite()`, fermé au collectif.
	 */
	public function canCreate(): bool {
		return $this->canPrepare();
	}

	/**
	 * Composer le contrat, c'est-à-dire ajouter, modifier et retirer ses lignes de produit parmi les
	 * produits que la ferme vend aux particuliers : le producteur qui gère la ferme, et, quand il laisse
	 * l'AMAP gérer ses contrats en son nom (`Producer::isManaged()`), le bureau et le référent qu'on lui
	 * a désigné, borné à ce producteur-là.
	 *
	 * ⚠️ Sans l'accord, le bureau n'y est pas, contrairement à `canPrepare()` : les lignes engagent le
	 * producteur auprès des adhérents, et c'est lui qui confie ce geste. L'accord se lit sur la ligne du
	 * rattachement que la requête a chargée avec le contrat, donc un retrait vaut dès la requête suivante.
	 * Créer un produit dans le catalogue de la ferme reste à `canWrite()` (`doCreateNewProduct`), et
	 * `canUpdate()` n'est pas épinglé ici, sans quoi le tunnel et le règlement s'ouvriraient aussi.
	 */
	public function canCompose(): bool {

		$this->expects(['producer' => ['amap', 'status', 'manage', 'producer']]);

		if($this->canWrite()) {
			return TRUE;
		}

		$eProducer = $this['producer'];

		return (
			$eProducer->isManaged() and
			(
				$eProducer['amap']->canManage() or
				in_array($eProducer['id'], ReferentLib::getMemorizedProducerIdsByAmap($eProducer['amap']), TRUE)
			)
		);

	}

	public function assertCompose(): bool {
		return ($this->assertAll() and $this->acceptUpdate() and $this->canCompose());
	}

	/**
	 * Le producteur supprime tout brouillon de sa ferme ; le collectif ne supprime que ceux qu'il a
	 * préparés, jamais celui que le producteur a ouvert. `source` ne fait que choisir laquelle des
	 * deux règles s'applique, la question posée reste celle du membre connecté : rangée dans
	 * `acceptDelete()`, elle refuserait au producteur son propre brouillon.
	 */
	public function canDelete(): bool {

		$this->expects(['source']);

		return (
			$this->canWrite() or
			($this['source'] === Contract::AMAP and $this->canPrepare())
		);

	}

	/**
	 * Même partage que `canDelete()` : le producteur publie tout brouillon de sa structure, le
	 * collectif seulement ceux qu'il a préparés. Rangée dans `acceptPublish()`, la règle refuserait
	 * au producteur la publication d'un brouillon que le collectif a préparé pour lui.
	 *
	 * `ModuleApi` n'appelle que les `accept*`, donc ce droit ne pèse rien depuis l'API : le package
	 * n'expose aucun `.a.php`.
	 */
	public function canPublish(): bool {

		$this->expects(['source']);

		return (
			$this->canWrite() or
			($this['source'] === Contract::AMAP and $this->canPrepare())
		);

	}

	/**
	 * L'état, et rien que lui : un contrat archivé ne se rouvre pas. `ModuleApi` n'appelant que les
	 * `accept*`, une règle d'état rangée dans un `can*` lui serait invisible.
	 */
	public function acceptWrite(): bool {

		$this->expects(['status']);
		return ($this['status'] !== Contract::ARCHIVED);

	}

	/**
	 * Coupe l'héritage d'`acceptWrite()` : un contrat qui naît n'a pas encore de `status`, et lire la
	 * propriété ici casserait la création sans erreur visible ailleurs.
	 *
	 * Ce qu'il porte en revanche, c'est son rattachement, que `getCreateElement()` pose avant tout
	 * `build()` : une structure retirée de l'AMAP ne livre plus, elle n'y ouvre donc plus de contrat,
	 * et une AMAP fermée n'en reçoit plus.
	 */
	public function acceptCreate(): bool {

		$this->expects(['producer' => ['status', 'amap' => ['status']]]);

		return (
			$this['producer']['status'] === Producer::ACTIVE and
			$this['producer']['amap']->active()
		);

	}

	/**
	 * Publier ouvre les souscriptions du contrat : un collectif fermé n'en prend plus
	 * (`acceptNewSubscription()`), et son brouillon reste brouillon. Un producteur qui ne fait plus
	 * partie de l'AMAP n'y ouvre pas plus de souscription qu'il n'y crée de contrat
	 * (`acceptCreate()`, le 19/10).
	 */
	public function acceptPublish(): bool {

		$this->expects(['status', 'producer' => ['status']]);

		return (
			$this['status'] === Contract::DRAFT and
			$this['producer']['status'] === Producer::ACTIVE and
			$this->hasPeriod() and
			$this->acceptNewSubscription()
		);

	}

	const PUBLISH_REFUSED_PRODUCER = 'producer';
	const PUBLISH_REFUSED_PRODUCTS = 'products';
	const PUBLISH_REFUSED_VAT = 'vat';
	const PUBLISH_REFUSED_NEGATIVE = 'negative';
	const PUBLISH_REFUSED_PERIOD = 'period';
	const PUBLISH_REFUSED_DISTRIBUTIONS = 'distributions';
	const PUBLISH_REFUSED_PAYMENT_METHODS = 'payment-methods';

	/**
	 * Ce qui manque encore au contrat pour se publier, au-delà de son état : vide quand il se publie.
	 *
	 * Ces refus ne vivent pas dans `acceptPublish()` : ils comptent sur des tables filles, que
	 * `ModuleApi` ne prépare pas, et un `accept*` faux retire le bouton sans dire pourquoi. La même
	 * liste nourrit les fails de `ContractLib::publish()` et la phrase que l'écran met à la place du
	 * bouton, dans l'ordre où l'écran les traite : il ne dit que le premier.
	 *
	 * Le producteur qui ne fait plus partie de l'AMAP vient seul et avant tout : aucun ajout ne lève
	 * ce refus, et en dire un autre inviterait à compléter un brouillon qui ne se publiera jamais
	 * (décision du 19/10). `acceptPublish()` le refuse aussi, comme la période, pour la route et l'API.
	 */
	public function getPublishRefusals(): array {

		$this->expects(['profile', 'startAt', 'paymentMode', 'paymentMethods', 'producer' => ['status'], 'cContractProduct', 'cDistribution']);

		if($this['producer']['status'] !== Producer::ACTIVE) {
			return [self::PUBLISH_REFUSED_PRODUCER];
		}

		$refusals = [];

		if($this['cContractProduct']->empty()) {
			$refusals[] = self::PUBLISH_REFUSED_PRODUCTS;
		} else if($this->getProductsVatRateMissing()->notEmpty()) {
			$refusals[] = self::PUBLISH_REFUSED_VAT;
		} else if($this->getProductsTotalNegative()->notEmpty()) {
			$refusals[] = self::PUBLISH_REFUSED_NEGATIVE;
		}

		if($this->hasPeriod() === FALSE) {
			$refusals[] = self::PUBLISH_REFUSED_PERIOD;
		} else if($this['cDistribution']->empty()) {
			$refusals[] = self::PUBLISH_REFUSED_DISTRIBUTIONS;
		}

		if($this['paymentMethods'] === [] and $this->asksPaymentMethods()) {
			$refusals[] = self::PUBLISH_REFUSED_PAYMENT_METHODS;
		}

		return $refusals;

	}

	/**
	 * Les lignes dont le produit n'a pas de taux de TVA : publiées, elles ne se vendraient pas
	 * (`Product::acceptVatRate()`). Le produit porte la structure productrice du contrat
	 * (`SubscriptionLib::fillProductStructure()`). L'onglet Produits du contrat la lit préparée par la
	 * page (`cContractProductVatRateMissing`) ; les refus de publication la recalculent, puisqu'ils
	 * valent aussi pour `ContractLib::publish()` et pour tout contrat dont les lignes sont chargées.
	 */
	public function getProductsVatRateMissing(): \Collection {

		$this->expects(['cContractProduct']);

		return $this['cContractProduct']->find(fn(ContractProduct $eContractProduct) => $eContractProduct['product']->acceptVatRate() === FALSE);

	}

	/**
	 * Les lignes qui mettraient sous zéro le total d'une distribution : publiées, elles donneraient un
	 * contrat que l'adhérente ne peut pas souscrire (`Subscription::product.unsubscribable`,
	 * `SubscriptionDistributionProduct::number.unsubscribable`). Une ligne négative, consigne ou
	 * remise, reste permise tant qu'un total positif se compose avec elle.
	 *
	 * Des paniers de saison, l'adhérente ne prend qu'un produit : chaque ligne négative donne à elle
	 * seule un total sous zéro. Sur une commande par date, elle compose sa grille : le total ne passe
	 * toujours sous zéro que si aucune ligne n'a de prix positif ou nul. Ce que chaque adhérente
	 * mettra dans sa grille ne se connaît pas à la publication, et la souscription le juge alors.
	 *
	 * Le prix n'est pas une colonne de la ligne : il se lit posé par `ContractProductLib::applyPrices()`,
	 * et il suit le catalogue après la publication. La souscription garde donc ses propres refus.
	 */
	public function getProductsTotalNegative(): \Collection {

		$this->expects(['profile', 'cContractProduct']);

		$cContractProductNegative = $this['cContractProduct']->find(fn(ContractProduct $eContractProduct) => $eContractProduct->isPriceNegative());

		return match($this['profile']) {
			Contract::SEASON_BASKET => $cContractProductNegative,
			Contract::ORDER_BY_DATE => $this['cContractProduct']->find(fn(ContractProduct $eContractProduct) => $eContractProduct->isPriceZeroOrMore(), limit: 1)->empty()
				? $cContractProductNegative
				: new \Collection()
		};

	}

	/**
	 * La période d'un brouillon se pose, puis se change tant qu'il reste brouillon, quand le producteur
	 * tient ses dates : elle se prend sur elles. Changer la période d'un contrat publié n'existe pas,
	 * ses échéances, ses chèques et la clôture des souscriptions se réglant sur elle. Un brouillon n'a
	 * jamais porté de souscription (`acceptDelete()`), et ce qui se règle sur sa période se rejuge à
	 * l'envoi de la marche (`doUpdatePeriod`). Le compte des dates tenues vient de la page
	 * (`Producer.holds`).
	 */
	public function acceptUpdatePeriod(): bool {

		$this->expects(['status']);

		if($this['status'] !== Contract::DRAFT) {
			return FALSE;
		}

		$this->expects(['producer' => ['holds']]);

		return ($this['producer']['holds'] > 0);

	}

	/**
	 * Le type d'un brouillon se change, pour la raison écrite sur `acceptDelete()` : un brouillon n'a
	 * jamais porté de souscription, et rien de ce qu'un adhérent a signé ne se règle sur son type. Les
	 * réglages propres au type quitté reprennent leurs valeurs de départ (`ContractLib::updateProfile()`).
	 */
	public function acceptUpdateProfile(): bool {

		$this->expects(['status']);
		return ($this['status'] === Contract::DRAFT);

	}

	/**
	 * La forme d'`assertUpdatePayment()`, sur `canUpdate()` : seul le producteur change le type, la
	 * marche ne vivant que sous ses adresses.
	 */
	public function assertUpdateProfile(): bool {
		return ($this->assertAll() and $this->acceptUpdateProfile() and $this->canUpdate());
	}

	/**
	 * Le règlement d'un contrat publié se ferme chez un producteur retiré de l'AMAP, comme celui de
	 * chaque souscription (`Subscription::acceptKeptRunning()`) : une souscription sans règlement
	 * propre lit celui du contrat, et le changer repose ses échéances (`ContractLib::update()`). Les
	 * garder promettait au producteur qu'elles iraient à leur terme telles qu'elles étaient. Un
	 * brouillon ne porte aucune souscription, son règlement reste libre (décision du 19/10).
	 *
	 * Pas dans une surcharge d'`acceptUpdate()` : les réglages qui ne touchent pas au règlement
	 * restent ouverts, et `doUpdateSettings` retire seulement ceux du règlement de sa liste.
	 */
	public function acceptUpdatePayment(): bool {

		$this->expects(['status', 'producer' => ['status']]);

		return (
			$this->acceptUpdate() and
			(
				$this['status'] === Contract::DRAFT or
				$this['producer']['status'] === Producer::ACTIVE
			)
		);

	}

	/**
	 * `canPrepare()` et non `canUpdate()` : les deux écrans qui montrent le geste, l'onglet Paramètres
	 * et la relecture, l'ouvrent au collectif sur `canPrepare()`.
	 */
	public function assertUpdatePayment(): bool {
		return ($this->assertAll() and $this->acceptUpdatePayment() and $this->canPrepare());
	}

	/**
	 * Les deux questions d'un coup, pour l'écran : un geste qui s'affiche là où l'action refusera
	 * fait porter la règle à l'utilisateur, après coup.
	 *
	 */
	public function assertPublish(): bool {
		return ($this->assertAll() and $this->acceptPublish() and $this->canPublish());
	}

	/**
	 * ⚠️ Lit `status` et jamais `getStage()` : un contrat dont la période est écoulée reste `OPEN`
	 * tant que personne ne l'archive, et c'est précisément à ce moment-là que le geste doit être
	 * proposé. L'écran affiche « Terminé » et propose « Archiver », sans contradiction.
	 */
	public function acceptArchive(): bool {

		$this->expects(['status']);
		return ($this['status'] === Contract::OPEN);

	}

	/**
	 * Archiver solde le contrat, que plus aucune saison close ne solde (chantier sans saison, lot 3) :
	 * le producteur qui tient la ferme, comme avant, et le bureau du collectif une fois la période
	 * écoulée (`Contract::STAGE_FINISHED`), pour qu'un contrat fini que son producteur oublie ne reste
	 * pas ouvert. Avant la fin, retirer un contrat aux adhérents reste le geste du producteur, qui
	 * s'engage auprès d'eux. Le référent n'archive pas.
	 */
	public function canArchive(): bool {

		$this->expects(['status', 'startAt', 'endAt', 'producer' => ['amap', 'producer']]);

		return (
			$this->canWrite() or
			($this['producer']['amap']->canManage() and $this->getStage() === Contract::STAGE_FINISHED)
		);

	}

	public function assertArchive(): bool {
		return ($this->assertAll() and $this->acceptArchive() and $this->canArchive());
	}

	/**
	 * Facturer suit les ventes livrées et non l'état du contrat : un contrat archivé garde des ventes
	 * à facturer, celles de ses dernières distributions.
	 * D'où une paire à part, `acceptWrite()` refusant l'archive.
	 */
	public function acceptInvoice(): bool {

		$this->expects(['status']);

		return ($this['status'] !== Contract::DRAFT);

	}

	public function assertInvoice(): bool {
		return ($this->assertAll() and $this->acceptInvoice() and $this->canWrite());
	}

	/**
	 * Ce que le contrat accepte de garder après un retrait de lignes : un contrat ouvert se souscrit,
	 * donc il propose toujours au moins un produit. C'est la règle de la publication
	 * (`ContractLib::publish()`, `products.empty`) prolongée tant que le contrat est ouvert ; un
	 * brouillon reste libre, la publication le rattrapera.
	 *
	 * Le nombre est un argument et non une propriété posée : les deux chemins qui retirent une ligne
	 * le connaissent chacun à sa façon, `ContractProductLib::delete()` par la base et `synchronize()`
	 * par la liste postée, et l'élément n'a qu'à le juger.
	 */
	public function acceptProductsLeft(int $productsLeft): bool {

		$this->expects(['status']);
		return ($this['status'] === Contract::DRAFT or $productsLeft > 0);

	}

	/**
	 * Dupliquer ne demande rien à l'état du contrat : c'est le contrat archivé qu'on reconduit, et
	 * le brouillon qu'on décline. Ce qui est demandé est ce qu'on demande à toute création, que le
	 * rattachement ouvre encore un contrat, d'où `acceptCreate()` et non `acceptWrite()`, et le droit
	 * de préparer, puisque la copie naît brouillon.
	 */
	public function assertDuplicate(): bool {
		return ($this->assertAll() and $this->acceptCreate() and $this->acceptDuplicate() and $this->canPrepare());
	}

	/**
	 * La copie est un contrat neuf : elle ne vaut que pour un profil que la création accepte.
	 */
	public function acceptDuplicate(): bool {

		$this->expects(['profile']);

		// La copie se cale sur la période de la source (`ContractLib::getDatesMoved()`), et une source
		// sans période n'a rien à recopier qu'un brouillon neuf ne demande pas.
		return (
			in_array($this['profile'], Contract::getProfilesCreate(), TRUE) and
			$this->hasPeriod()
		);

	}

	/**
	 * Reconduire vers ce contrat les souscriptions d'une saison passée. Le brouillon passe la porte :
	 * il ne reçoit aucune souscription, mais le panneau dit pourquoi et mène à la publication, ce qui
	 * vaut mieux qu'un geste absent de la roue.
	 */
	public function acceptRenew(): bool {

		$this->expects(['status']);

		// Les saisons à reprendre sont celles qui commencent avant celle-ci
		// (`ContractLib::whereRenewSources()`) : sans période, il n'y en a aucune.
		return (
			$this['status'] !== Contract::ARCHIVED and
			$this->hasPeriod()
		);

	}

	/**
	 * `canWrite()` et non `canEnroll()` : la reconduction engage les adhérents d'un autre, et
	 * `SubscriptionLib::prepareCreate()` réduit au seul connecté la liste de qui n'est pas le
	 * producteur. Le référent ne reprendrait personne.
	 */
	public function assertRenew(): bool {
		return ($this->assertAll() and $this->acceptRenew() and $this->canWrite());
	}

	/**
	 * Le contrat peut-il encore faire naître une souscription : la créer, signer un brouillon,
	 * reconduire, accepter un changement de formule, ou inviter à l'un de ces gestes. Un collectif
	 * fermé n'en prend plus, et ce qui y est déjà signé se sert jusqu'au bout de sa saison : aucune
	 * écriture sur l'existant ne pèse cette règle.
	 *
	 * La condition se lit sur le collectif du contrat, parce que les envois qui la pèsent reçoivent le
	 * contrat posté. Elle est plus étroite que la porte des écrans de l'adhérent
	 * (`CustomerLib::acceptSpace()`), qui laisse entrer dans un collectif fermé celui qui y suit
	 * encore une souscription : il y voit son contrat sans pouvoir y souscrire.
	 */
	public function acceptNewSubscription(): bool {

		$this->expects(['producer' => ['amap' => ['status']]]);

		return $this['producer']['amap']->active();

	}

	/**
	 * R-16 : un contrat ne se supprime que tant qu'il est brouillon, et sans souscription signée.
	 *
	 * La seconde moitié ne demande pas de second terme : on ne souscrit qu'à un contrat ouvert
	 * (`acceptEnroll()`), et un contrat ne revient jamais au brouillon, donc un brouillon n'a jamais
	 * porté de souscription.
	 */
	public function acceptDelete(): bool {

		$this->expects(['status']);
		return ($this['status'] === Contract::DRAFT);

	}

	public static function getProfilesCreate(): array {
		return [Contract::SEASON_BASKET, Contract::ORDER_BY_DATE];
	}

	public static function hasProfileChoice(): bool {
		return (count(Contract::getProfilesCreate()) > 1);
	}

	/**
	 * Les années d'une période, « 2026 » quand elle tient dans une année, « 2025-2026 » sinon : celles
	 * que le nom d'une copie remplace (`ContractLib::getNameNext()`), et celles de la suite d'un
	 * terminé dans le tableau des terminés.
	 */
	public static function getYears(string $startAt, string $endAt): string {

		$start = substr($startAt, 0, 4);
		$end = substr($endAt, 0, 4);

		return ($start === $end) ? $start : $start.'-'.$end;

	}

	/**
	 * La marche « Le règlement » demande-t-elle des dates : sous l'échéancier seul, ce sont ses
	 * échéances (`hasPaymentSchedule()`). La cagnotte libre n'en a pas, l'adhérent la recharge quand il
	 * veut, ni le règlement à chaque distribution, où chaque vente se règle à sa date, ni la facture,
	 * qui porte les distributions livrées de son mois ou de sa livraison.
	 *
	 * Les dates posées avant un passage à un mode sans date restent en base, ignorées sous ce mode, et
	 * reviennent avec un autre.
	 */
	public function asksPaymentDates(): bool {

		$this->expects(['paymentMode']);

		return match($this['paymentMode']) {
			Contract::SCHEDULE => TRUE,
			Contract::SALE, Contract::WALLET, Contract::INVOICE => FALSE
		};

	}

	/**
	 * Les dates du contrat sont-elles des échéances : sous l'échéancier, quand le producteur en a posé.
	 * Celles qu'un autre mode garde d'un mode précédent ne se lisent pas.
	 */
	public function hasPaymentSchedule(): bool {

		$this->expects(['paymentMode', 'paymentDates']);

		return (
			self::isScheduleMode($this['paymentMode']) and
			$this['paymentDates'] !== NULL
		);

	}

	/**
	 * Le producteur propose-t-il de régler en un nombre de fois choisi : sous l'échéancier seul (planche
	 * 3, Q3). Les autres modes n'ont pas de date (`asksPaymentDates()`).
	 */
	public function asksPaymentCounts(): bool {

		$this->expects(['paymentMode']);

		return match($this['paymentMode']) {
			Contract::SCHEDULE => TRUE,
			Contract::SALE, Contract::WALLET, Contract::INVOICE => FALSE
		};

	}

	/**
	 * Le montant minimum d'une échéance, en euros, que le partage applique
	 * (`SubscriptionPaymentLib::splitByEuro()`) : sous le mode qui montre le champ, celui où l'adhérent
	 * choisit aussi son nombre de règlements. Hors de lui, la valeur gardée par le champ masqué ne vaut
	 * pas, y compris pour la souscription qui déroge à l'échéancier sous un contrat sur facture, dont la
	 * fiche ne dit aucun minimum.
	 */
	public function getPaymentMin(): ?int {

		$this->expects(['paymentMode', 'paymentMin']);

		return $this->asksPaymentCounts() ? $this['paymentMin'] : NULL;

	}

	/**
	 * Le contrat propose-t-il ce nombre de règlements à une souscription dont la colonne `paymentMode`
	 * vaut `$paymentMode` : sous un mode qui le demande, sans dérogation ou avec une dérogation au même
	 * mode que le contrat, et parmi les nombres que le producteur a cochés. C'est le seul juge du
	 * nombre, à la souscription (`Subscription::paymentCount`) comme à sa reprise par une reconduction
	 * ou un changement de formule.
	 *
	 * La colonne et non le mode de `SubscriptionLib::getPaymentMode()` : les appelants jugent une
	 * souscription construite, dont `contract` n'est que l'identifiant posté, et tiennent le contrat
	 * entier à part.
	 */
	public function offersPaymentCount(int $paymentCount, ?string $paymentMode): bool {

		$this->expects(['paymentMode', 'paymentCounts']);

		return (
			$this->asksPaymentCounts() and
			($paymentMode === NULL or $paymentMode === $this['paymentMode']) and
			$this['paymentCounts'] !== NULL and
			in_array($paymentCount, $this['paymentCounts'], TRUE)
		);

	}

	/**
	 * Le nombre de règlements d'une souscription neuve, coché d'office avant que l'adhérent ou celui
	 * qui l'inscrit ne choisisse : le plus grand que le contrat propose, qui garde le plus de dates, ou
	 * `NULL`, toutes les dates, quand il n'en propose aucun.
	 */
	public function getPaymentCountDefault(): ?int {

		$this->expects(['paymentMode', 'paymentCounts']);

		if($this->asksPaymentCounts() === FALSE or $this['paymentCounts'] === NULL) {
			return NULL;
		}

		return max($this['paymentCounts']);

	}

	/**
	 * L'IBAN et le libellé se demandent-ils : seul un règlement à chaque distribution propose des
	 * moyens, et le virement doit en être. Les chèques d'avance, la facture et l'échéancier ne passent
	 * par aucun virement que l'adhérent ferait de lui-même.
	 */
	public function asksPaymentTransfer(): bool {

		$this->expects(['paymentMode']);

		return (
			$this['paymentMode'] === Contract::SALE and
			$this->acceptsPaymentMethod('eMethodTransfer')
		);

	}

	/**
	 * L'adhérent lit-il l'IBAN et le libellé de son virement : sous le mode qu'il suit, celui du
	 * contrat ou de sa dérogation, que seul le règlement à chaque distribution ouvre au virement
	 * (`asksPaymentTransfer()`), parmi les moyens qu'il lit (`ContractLib::getPaymentMethods()`). Un
	 * changement de mode garde l'IBAN en base (`kept`), et ce mode-là ne l'affiche pas.
	 */
	public function hasPaymentTransfer(string $paymentMode): bool {

		$this->expects(['cMethodAccepted', 'paymentIban', 'paymentTransferLabel']);

		return (
			$paymentMode === Contract::SALE and
			$this['paymentIban'] !== NULL and
			$this['paymentTransferLabel'] !== NULL and
			$this['cMethodAccepted']->contains(fn(\payment\Method $eMethod) => $eMethod['fqn'] === \payment\MethodLib::TRANSFER)
		);

	}

	/**
	 * Le contrat doit-il proposer au moins un moyen de règlement : oui quand l'adhérent règle la vente
	 * de chaque distribution, une facture ou une échéance, que le producteur note au moyen reçu. Non
	 * sous la cagnotte libre, débitée sans que l'adhérent choisisse de moyen.
	 */
	public function asksPaymentMethods(): bool {

		$this->expects(['paymentMode']);

		return match($this['paymentMode']) {
			Contract::SALE, Contract::INVOICE, Contract::SCHEDULE => TRUE,
			Contract::WALLET => FALSE
		};

	}

	/**
	 * Le moyen par défaut se demande-t-il : sous l'échéancier seulement, où le producteur note chaque
	 * échéance réglée (`ContractLib::getPaymentMethodDefault()`).
	 */
	public function asksPaymentMethodDefault(): bool {

		$this->expects(['paymentMode']);

		return Contract::isScheduleMode($this['paymentMode']);

	}

	/**
	 * L'ordre du chèque se demande-t-il : sous la cagnotte et l'échéancier, réglés d'avance, toujours,
	 * à chaque distribution seulement s'il accepte le chèque.
	 */
	public function asksPaymentCheckOrder(): bool {

		$this->expects(['paymentMode']);

		return match($this['paymentMode']) {
			Contract::WALLET, Contract::SCHEDULE => TRUE,
			Contract::SALE => $this->acceptsPaymentMethod('eMethodCheck'),
			Contract::INVOICE => FALSE
		};

	}

	/** `$property` nomme le moyen que `ContractLib::prepareSettings()` a posé, vide si la structure ne l'a pas. */
	private function acceptsPaymentMethod(string $property): bool {

		$this->expects(['paymentMethods', $property]);

		return (
			$this[$property]->notEmpty() and
			in_array($this[$property]['id'], $this['paymentMethods'], TRUE)
		);

	}

	/**
	 * Le dernier instant où l'adhérent change encore ce qu'il reçoit à cette date, `NULL` quand rien
	 * ne l'arrête avant la livraison : la vente de la date ne naît pas avant (`SaleLib::getDueAt()`),
	 * sans quoi elle figerait ce que l'écran laisse encore modifier.
	 *
	 * La commande par date se ferme avec les commandes de la date, à l'instant que l'écran annonce
	 * (« jusqu'au 12 octobre à 20:00 »), compris comme `shop\Date::acceptOrder()` le comprend, ou plus
	 * tôt ou plus tard quand le contrat a son propre délai (`getOrderDeadline()`). Elle ne dépasse jamais le début
	 * de la distribution : la colonne `orderEndAt` n'est bornée qu'aux gestes de l'AMAP
	 * (`DistributionLib::getOrderEndWritten()`), la borne se repose donc ici
	 * (`Distribution::applySlotDeadline()`), et une case commandée après le créneau serait due sans
	 * être servie.
	 *
	 * Le panier de saison se ferme avec les absences, au soir du dernier jour où l'adhérent en pose
	 * une (`getAbsenceDeadline()`). Un délai à zéro laisse poser une absence jusqu'au jour même : il
	 * ne ferme rien avant la livraison, et l'absence posée après la vente en retire la ligne
	 * (`SubscriptionDistributionLib::absent()`).
	 *
	 * Le créneau se lit sur les points de la date, quel que soit le profil : une distribution arrivée
	 * sans eux échoue ici plutôt que de rendre la fermeture saisie.
	 */
	public function getDeadline(Distribution $eDistribution): ?string {

		$this->expects(['profile', 'absenceDelay', 'orderDelay']);
		$eDistribution->expects([
			'slotStart',
			'shopDate' => ['deliveryDate', 'orderEndAt', 'cPoint']
		]);

		return match($this['profile']) {
			Contract::ORDER_BY_DATE => $this->getOrderDeadline($eDistribution),
			Contract::SEASON_BASKET => ($this['absenceDelay'] > 0) ? $this->getAbsenceDeadline($eDistribution['shopDate']['deliveryDate']).' 23:59:59' : NULL
		};

	}

	/**
	 * La fermeture des commandes d'une date pour ce contrat : celle de l'AMAP sans délai propre, sinon
	 * `orderDelay` jours avant la livraison, à l'heure que la date porte, plus tôt ou plus tard que
	 * l'AMAP. Cette heure est celle que l'AMAP a écrite, donc celle du créneau quand la fermeture
	 * saisie tombait le jour même après lui : un délai d'un jour ferme alors la veille à l'heure du
	 * créneau, celle que les écrans annoncent. Sans heure de fermeture côté AMAP, celle du contrat
	 * tombe en fin de jour.
	 *
	 * Un contrat sans délai suit la date, fermeture déplacée à la main comprise ; un contrat à délai
	 * n'en garde que l'heure.
	 *
	 * Le début de la distribution borne le tout en dernier : un délai d'un jour ou plus garde son
	 * heure, et une date sans fermeture se commande jusqu'au créneau. Un délai de 0 sur une date sans
	 * créneau fermerait en fin de jour, après la distribution : il garde alors la fermeture de l'AMAP.
	 * Les réglages refusent ce délai quand une date du contrat n'a pas de créneau (étape `afterSlot`),
	 * mais un créneau peut être retiré ensuite.
	 */
	public function getOrderDeadline(Distribution $eDistribution): ?string {

		$this->expects(['orderDelay']);
		$eDistribution->expects([
			'shopDate' => ['deliveryDate', 'orderEndAt']
		]);

		$eShopDate = $eDistribution['shopDate'];

		if(
			$this['orderDelay'] === NULL or
			($this['orderDelay'] === 0 and $eDistribution->getSlotDeadline() === NULL)
		) {
			return $eDistribution->applySlotDeadline($eShopDate['orderEndAt']);
		}

		$time = $eDistribution->getOrderEndTime();

		$deadline = new \DateTimeImmutable($eShopDate['deliveryDate'])
			->modify('-'.$this['orderDelay'].' days')
			->format('Y-m-d').' '.$time;

		return $eDistribution->applySlotDeadline($deadline);

	}

	/**
	 * Le délai ferme-t-il les commandes après que l'AMAP les ouvre (`Configuration::getOrderStartDaysBound()`).
	 * L'étape `beforeStart` le juge sur le délai posté, et les réglages sur le délai enregistré : une
	 * boutique en ligne rallumée, ou une ouverture raccourcie pendant que le producteur allonge son
	 * délai, laisse en base un délai que l'ouverture a dépassé depuis (`Configuration::orderStartDays`,
	 * étape `contractClosed`).
	 */
	public function acceptOrderDelay(?int $orderDelay): bool {

		if($orderDelay === NULL) {
			return TRUE;
		}

		$this->expects(['eConfiguration']);

		$orderStartDays = $this['eConfiguration']->getOrderStartDaysBound();

		return (
			$orderStartDays === NULL or
			$orderDelay < $orderStartDays
		);

	}

	/** Le délai posté est celui que le contrat porte déjà, que les étapes de `orderDelay` ne jugent pas. */
	protected function isOrderDelayKept(int $orderDelay): bool {

		if($this->exists() === FALSE) {
			return FALSE;
		}

		$this->expects(['orderDelay']);

		return ($orderDelay === $this['orderDelay']);

	}

	/**
	 * Le nombre de jours avant une distribution où ferment les commandes de ce contrat, d'après la
	 * fenêtre que règle l'AMAP : la règle de `getOrderDeadline()` sur une date qui suit la
	 * configuration, le délai du contrat quand il en a un, celui de l'AMAP sinon. NULL quand rien ne
	 * les ferme.
	 */
	public function getOrderDaysBefore(Configuration $eConfiguration): ?int {

		$this->expects(['orderDelay']);
		$eConfiguration->expects(['orderEndDays']);

		return ($this['orderDelay'] === NULL) ? $eConfiguration['orderEndDays'] : $this['orderDelay'];

	}

	/**
	 * Le nombre de jours avant une distribution où naissent les ventes d'un panier de saison, la
	 * règle de `SaleLib::getDueAt()` pour ce seul contrat. R8 les fait naître `saleDelay` jours avant
	 * la livraison, et elles attendent le lendemain du dernier jour d'absence (`getAbsenceDeadline()`).
	 *
	 * ⚠️ `AmapContract.refreshSaleDays()` (`static/js/contract.js`) refait ce calcul pendant la saisie.
	 */
	public function getSaleDaysBefore(): int {

		$this->expects(['saleDelay', 'absenceDelay']);

		return ($this['absenceDelay'] > 0) ?
			min($this['saleDelay'], $this['absenceDelay'] - 1) :
			$this['saleDelay'];

	}

	/** Les absences, et non R8, décident du jour où naissent les ventes (`getSaleDaysBefore()`). */
	public function isSaleAfterAbsences(): bool {

		$this->expects(['absenceDelay']);

		return (
			$this['absenceDelay'] > 0 and
			$this->getSaleDaysBefore() === $this['absenceDelay'] - 1
		);

	}

	/**
	 * Le dernier jour où l'adhérent pose une absence sur une date livrée ce jour-là : la livraison
	 * moins le délai d'absence du contrat. La fiche de l'adhérent (`SubscriptionDistribution::canAbsent()`)
	 * et la naissance de la vente (`getDeadline()`) le lisent ici.
	 */
	public function getAbsenceDeadline(string $deliveryDate): string {

		$this->expects(['absenceDelay']);

		return new \DateTimeImmutable($deliveryDate)
			->modify('-'.$this['absenceDelay'].' days')
			->format('Y-m-d');

	}

	public static function properties(\PropertyList $l): void {

		// `consistency`, `inPeriod` et `afterEnd`, qui suivent, comparent deux propriétés, et chacune
		// lit la seconde sur l'élément au lieu d'exiger qu'elle soit construite dans le même geste.
		// `expectsBuilt()` y lèverait `BuildPropertyError` dès qu'une route ne poste que l'une des
		// deux, et `build()` rend cette erreur en refus de la propriété postée : la règle refuserait
		// alors toute valeur au lieu de la juger. Le bloc « Les souscriptions » de l'écran Réglages
		// est ce cas, il poste `subscriptionEndAt` sans la période.
		// La lecture est sûre des deux côtés : un élément relu porte toute sa sélection, et un élément
		// neuf porte déjà ses deux bornes, posées ou vides, que `ContractLib::getNew()` met avant tout
		// `build()`.
		// `skipIfInvalid()` reste : une valeur que le schéma vient de refuser n'ajoute pas une
		// incohérence à son refus. Et chacune pose son `expects()`, qui rend la garantie vérifiable
		// au lieu d'affirmée : sans lui, un élément qui ne porterait pas la voisine rendrait un
		// `Warning` puis `NULL`, c'est-à-dire un refus silencieux et faux.
		//
		// La période vide est celle du brouillon ouvert avant les dates (`hasPeriod()`) : les deux bornes
		// vont ensemble, et `pair` refuse une période qui n'en aurait qu'une. Un contrat ne s'ouvre plus
		// que sur des dates tenues (décidé le 2026-11-20) : la création, la copie d'une duplication et
		// la période d'un brouillon ne la prennent que chez un producteur qui tient au
		// moins une date à venir (`heldDates`), et jamais vide (`held`). C'est la règle
		// d'`acceptUpdatePeriod()`, et l'écran qui ferme ces gestes ne suffit pas, un POST se forge.
		// Le compte vient de la page qui construit (`Producer.holds`). Il porte sur toute l'AMAP et
		// non sur la période postée : une période où le producteur ne tient rien se refuse à la
		// publication (`PUBLISH_REFUSED_DISTRIBUTIONS`).
		$l->property('startAt')
			->addAfterCheck('heldDates', function(?string $startAt): bool {

				$this->expects(['producer' => ['holds']]);

				return ($this['producer']['holds'] > 0);

			})
			->addAfterCheck('held', fn(?string $startAt): bool => $startAt !== NULL);

		$l->property('endAt')
			->addAfterCheck('pair', function(?string $endAt, \PropertyList $l): bool {

				$this->expects(['startAt']);

				$l->skipIfInvalid(['startAt']);

				return (($this['startAt'] === NULL) === ($endAt === NULL));

			})
			->addAfterCheck('consistency', function(?string $endAt, \PropertyList $l): bool {

				if($endAt === NULL) {
					return TRUE;
				}

				$this->expects(['startAt']);

				$l->skipIfInvalid(['startAt']);

				return ($this['startAt'] <= $endAt);

			});

		// La clôture se situe dans la période : sans période, `period` la refuse plutôt que de la
		// comparer à rien. Les échéances ne se construisent pas sans période
		// (`ContractLib::getPropertiesPayment()`).
		$l->property('subscriptionEndAt')
			->addAfterCheck('period', function(?string $subscriptionEndAt, \PropertyList $l): bool {

				$this->expects(['endAt']);

				$l->skipIfInvalid(['endAt']);

				return ($subscriptionEndAt === NULL or $this['endAt'] !== NULL);

			})
			->addAfterCheck('inPeriod', function(?string $subscriptionEndAt, \PropertyList $l): bool {

				if($subscriptionEndAt === NULL) {
					return TRUE;
				}

				$this->expects(['endAt']);

				$l->skipIfInvalid(['endAt']);

				return ($subscriptionEndAt <= $this['endAt']);

			})
			// Une clôture avant le début est un usage : le bureau ouvre les souscriptions un mois ou deux
			// à l'avance. Au-delà d'un an, c'est une date mal saisie, qui fermerait le contrat avant qu'il
			// soit montré. Une clôture déjà passée reste permise : un contrat publié en cours de route
			// prend les souscriptions que le bureau saisit pendant le délai de gestion.
			->addAfterCheck('early', function(?string $subscriptionEndAt, \PropertyList $l): bool {

				if($subscriptionEndAt === NULL) {
					return TRUE;
				}

				$this->expects(['startAt']);

				$l->skipIfInvalid(['startAt']);

				return ($this['startAt'] === NULL or $subscriptionEndAt >= new \DateTimeImmutable($this['startAt'])->modify('-1 year')->format('Y-m-d'));

			})
			// La commande figée à la clôture (`Subscription::isOrderClosedBySubscriptionEnd()`) demande une
			// clôture, et la clôture ne s'avance plus dès qu'une souscription est signée : elle fermerait
			// plus tôt des commandes que l'adhérent croyait pouvoir changer. Elle recule, ce qui rouvre les
			// grilles sans retirer de droit. Les listes construisent l'option avant la clôture, donc
			// l'élément porte l'option postée et encore la clôture enregistrée, et l'étape voit les deux
			// sens d'un même envoi : éteindre l'option et vider la clôture passent ensemble. Le message
			// distingue les trois refus sur la valeur postée et la clôture enregistrée.
			->addAfterCheck('closesOrder', function(?string $subscriptionEndAt, \PropertyList $l): bool {

				$l->skipIfInvalid(['subscriptionEndClosesOrder']);

				$this->expects(['subscriptionEndClosesOrder']);

				if($this['subscriptionEndClosesOrder'] === FALSE) {
					return TRUE;
				}

				if($subscriptionEndAt === NULL) {
					return FALSE;
				}

				if($this->exists() === FALSE) {
					return TRUE;
				}

				$this->expects(['subscriptionEndAt']);

				return (
					$this['subscriptionEndAt'] === NULL or
					$subscriptionEndAt >= $this['subscriptionEndAt'] or
					SubscriptionLib::countEngagedByContract($this) === 0
				);

			});

		// L'option ne change plus, dans un sens comme dans l'autre, dès qu'une souscription est signée ou
		// résiliée, comme le régime d'absence : l'allumer retirerait à l'adhérent un droit qu'il avait en
		// signant, l'éteindre lui en donnerait un que le producteur n'a pas proposé. L'étape tourne avant
		// l'écriture, l'élément porte encore l'option enregistrée.
		$l->property('subscriptionEndClosesOrder')
			->addAfterCheck('signed', function(?bool $subscriptionEndClosesOrder): bool {

				if($this->exists() === FALSE) {
					return TRUE;
				}

				$this->expects(['subscriptionEndClosesOrder']);

				return (
					$subscriptionEndClosesOrder === $this['subscriptionEndClosesOrder'] or
					SubscriptionLib::countEngagedByContract($this) === 0
				);

			});

		// Le régime ne change plus dès qu'une souscription signée ou résiliée porte une absence : il dit
		// si ces absences sont facturées, et en changer facturerait ou déduirait après coup des paniers
		// que l'adhérent a laissés sous l'autre règle. L'étape tourne avant l'écriture, l'élément porte
		// encore le régime enregistré.
		$l->property('absence')
			->addAfterCheck('locked', function(?string $absence): bool {

				if($this->exists() === FALSE) {
					return TRUE;
				}

				$this->expects(['absence']);

				return (
					$absence === $this['absence'] or
					SubscriptionDistributionLib::hasAbsenceByContract($this) === FALSE
				);

			});

		// Les commandes du contrat ferment `orderDelay` jours avant la distribution, à l'heure que porte
		// la date (`Distribution::getOrderEndTime()`), plus tôt ou plus tard que l'AMAP. La
		// configuration et les dates viennent de la page qui construit (`ContractLib::prepareSettings()`),
		// seule à pouvoir les lire.
		$l->property('orderDelay')
			// Un délai de 0 ferme le jour même, au plus tard au début de la distribution : une date
			// sans créneau n'en a pas, et ses commandes resteraient ouvertes après elle
			// (`getOrderDeadline()`). Un délai gardé tel quel n'est pas jugé : les réglages le
			// repostent avec tout le reste, et une AMAP qui retire ensuite un créneau fermerait sinon
			// les autres réglages du contrat.
			->addAfterCheck('afterSlot', function(?int $orderDelay): bool {

				if($orderDelay !== 0 or $this->isOrderDelayKept($orderDelay)) {
					return TRUE;
				}

				$this->expects(['slotMissing']);

				return ($this['slotMissing'] === FALSE);

			})
			// Une fermeture le jour de l'ouverture, ou avant, ne laisserait aucun moment pour commander.
			// Une AMAP qui n'ouvre pas ses commandes à jour fixe les ouvre dès que la date existe, comme
			// une AMAP sans boutique en ligne (`Configuration::getOrderStartDaysBound()`).
			// Un délai gardé tel quel est jugé lui aussi : l'AMAP ne peut plus resserrer son ouverture
			// sous un contrat (étape `contractClosed` de `Configuration::orderStartDays`), et un contrat
			// déjà dans ce cas ne prendrait jamais de commande. Il se corrige à son prochain
			// enregistrement : les réglages se construisent ensemble, donc tout le formulaire est
			// refusé tant que le délai n'est pas corrigé, et le message dit quoi saisir.
			->addAfterCheck('beforeStart', fn(?int $orderDelay): bool => $this->acceptOrderDelay($orderDelay));

		// Les dates d'échéance arrivent dans l'ordre où l'écran les a posées, et le tri se fait avant
		// le contrôle pour que `duplicate` compare deux voisines et que l'échéancier se relise tel
		// qu'il se règle. Une liste sans date redevient `NULL` : c'est « une seule échéance, à la
		// souscription », que la colonne dit déjà par son vide, et non une liste vide à interpréter.
		// Une valeur qui n'est pas une chaîne reste dans la liste, pour que le contrôle la refuse au
		// lieu que le tri la fasse disparaître.
		$l->property('paymentDates')
			->addAfterCast('sort', function(?array &$paymentDates): bool {

				if($paymentDates === NULL) {
					return TRUE;
				}

				foreach($paymentDates as $key => $paymentDate) {
					if($paymentDate === '' or $paymentDate === NULL) {
						unset($paymentDates[$key]);
					}
				}

				sort($paymentDates);

				if($paymentDates === []) {
					$paymentDates = NULL;
				}

				return TRUE;

			})
			// Couvre le schéma, qui ne connaît de la colonne que sa forme `json` et accepte n'importe quel
			// tableau : la règle reprend la nullabilité et juge chaque valeur.
			->replaceCheck(function(?array $paymentDates): bool {

				if($paymentDates === NULL) {
					return TRUE;
				}

				foreach($paymentDates as $paymentDate) {
					if(is_string($paymentDate) === FALSE or \Filter::check('date', $paymentDate) === FALSE) {
						return FALSE;
					}
				}

				return TRUE;

			})
			->addAfterCheck('afterEnd', function(?array $paymentDates, \PropertyList $l): bool {

				if($paymentDates === NULL) {
					return TRUE;
				}

				$this->expects(['endAt']);

				$l->skipIfInvalid(['endAt']);

				return (end($paymentDates) <= $this['endAt']);

			})
			->addAfterCheck('duplicate', fn(?array $paymentDates): bool => ($paymentDates === NULL or count(array_unique($paymentDates)) === count($paymentDates)))
			->addAfterCheck('tooMany', function(?array $paymentDates): bool {

				if($paymentDates === NULL) {
					return TRUE;
				}

				// Une échéance par distribution au plus : au-delà, une échéance tomberait entre deux
				// distributions sans en régler aucune. La liste est celle que le Lib a lue avant de
				// construire, comme pour `distributionsMin`.
				$this->expects(['cDistribution']);

				return (count($paymentDates) <= $this['cDistribution']->count());

			});

		// La liste de cases arrive du POST en chaînes, là où ses choix sont indexés par des identifiants
		// entiers. `FormUi::checkboxes()` compare la valeur retenue à celle de l'option en strict : sans
		// normalisation à l'écriture, une case enregistrée ne revient jamais cochée à la relecture.
		// Seuls les chiffres se convertissent : « 12a » reste une chaîne, que le contrôle qui suit
		// refuse.
		$integers = function(array &$values): bool {

			foreach($values as $key => $value) {
				if(is_string($value) and ctype_digit($value)) {
					$values[$key] = (int)$value;
				}
			}

			return TRUE;

		};

		// Les souscriptions qui suivent le contrat suivent son mode : aucune n'entre dans l'échéancier
		// ni n'en sort avec une échéance notée réglée (`SubscriptionPaymentLib::hasPaidByModeChange()`),
		// rejugé sous verrou à l'écriture (`ContractLib::update()`).
		$l->property('paymentMode')
			->addAfterCheck('paid', fn(string $paymentMode): bool => (
				$this->exists() === FALSE or
				SubscriptionPaymentLib::hasPaidByModeChange(new SubscriptionModel()->whereContract($this)->wherePaymentMode(NULL), fn() => $paymentMode, FALSE) === FALSE
			));

		$l->property('paymentMethods')
			->addAfterCast('integers', $integers)
			->addAfterCheck('available', function(array $paymentMethods): bool {

				// Les moyens que la structure productrice ouvre, réduits par le Lib : le contrat ne peut
				// pas proposer un règlement que la ferme n'encaisse pas.
				$this->expects(['cPaymentMethodAvailable']);

				foreach($paymentMethods as $paymentMethod) {
					if($this['cPaymentMethodAvailable']->offsetExists($paymentMethod) === FALSE) {
						return FALSE;
					}
				}

				return TRUE;

			})
			->addAfterCheck('empty', function(array $paymentMethods, \PropertyList $l): bool {

				$l->skipIfInvalid(['paymentMode']);
				$l->expectsBuilt('paymentMode');

				return ($paymentMethods !== [] or $this->asksPaymentMethods() === FALSE);

			});

		// Les nombres de règlements arrivent des cases en chaînes, comme les moyens. Ils sont rangés dès
		// le cast, pour que l'écran les relise dans l'ordre, et une liste sans case cochée redevient
		// `NULL`, « toutes les dates », comme `paymentDates`. Une valeur qui n'est pas un entier reste
		// dans la liste, et le contrôle qui suit la refuse.
		$l->property('paymentCounts')
			->addAfterCast('integers', function(?array &$paymentCounts) use($integers): bool {

				if($paymentCounts === NULL) {
					return TRUE;
				}

				$integers($paymentCounts);

				if($paymentCounts === []) {
					$paymentCounts = NULL;
				} else if(array_filter($paymentCounts, is_int(...)) === $paymentCounts) {
					sort($paymentCounts);
				}

				return TRUE;

			})
			// Couvre le schéma, qui accepte tout tableau dans une colonne `json`.
			->replaceCheck(function(?array $paymentCounts): bool {

				if($paymentCounts === NULL) {
					return TRUE;
				}

				foreach($paymentCounts as $paymentCount) {
					if(is_int($paymentCount) === FALSE) {
						return FALSE;
					}
				}

				return TRUE;

			})
			->addAfterCheck('duplicate', fn(?array $paymentCounts): bool => ($paymentCounts === NULL or count(array_unique($paymentCounts)) === count($paymentCounts)))
			// Un règlement au moins, et pas plus de règlements que de dates. Les dates se construisent
			// avant les nombres, dans le même `build()` sur l'onglet Paramètres, dans la passe d'avant sur
			// la marche : un nombre se juge contre les dates qui seront écrites avec lui. Sous un mode qui
			// ne propose pas de nombre, seule la première borne compte.
			->addAfterCheck('range', function(?array $paymentCounts, \PropertyList $l): bool {

				if($paymentCounts === NULL) {
					return TRUE;
				}

				if(min($paymentCounts) < 1) {
					return FALSE;
				}

				$l->skipIfInvalid(['paymentMode', 'paymentDates']);

				$this->expects(['paymentMode', 'paymentDates']);

				return (
					$this->asksPaymentCounts() === FALSE or
					max($paymentCounts) <= count($this['paymentDates'] ?? [])
				);

			});

		// L'IBAN, le libellé et l'ordre du chèque sont masqués hors du mode qui les demande, et se postent
		// quand même. Saisi faux avant un changement de mode, un champ masqué ferait refuser
		// l'enregistrement sous un champ que personne ne voit plus : `kept` lui rend alors sa valeur
		// enregistrée, retrouvée si le mode revient, comme `Configuration::emailMembershipDays`. Toutes
		// les étapes lisent le mode et les moyens construits juste avant elles.
		$asks = [
			'paymentIban' => fn(Contract $e) => $e->asksPaymentTransfer(),
			'paymentTransferLabel' => fn(Contract $e) => $e->asksPaymentTransfer(),
			'paymentCheckOrder' => fn(Contract $e) => $e->asksPaymentCheckOrder()
		];

		foreach($asks as $property => $ask) {

			$l->property($property)
				->addAfterCast('kept', function(?string &$value, \PropertyList $l) use($property, $ask): bool {

					$l->skipIfInvalid(['paymentMode', 'paymentMethods']);
					$l->expectsBuilt('paymentMode');
					$l->expectsBuilt('paymentMethods');

					if($ask($this) === FALSE) {
						$this->expects([$property]);
						$value = $this[$property];
					}

					return TRUE;

				});

		}

		// Le moyen par défaut ne se propose que sous l'échéancier, masqué sous les autres modes, où il se
		// poste quand même : `kept` lui rend alors sa valeur enregistrée, comme aux champs plus haut, et
		// rien ne le juge, puisque rien ne le lit. Sous l'échéancier, il est l'un des moyens qu'une
		// échéance accepte (`SubscriptionPaymentLib::getMethodsByContract()`), ceux de la structure
		// productrice que le contrat nomme, tous s'il n'en nomme aucun. Vide se choisit : le chèque,
		// sinon le premier moyen accepté (`ContractLib::getPaymentMethodDefault()`).
		$l->property('paymentMethodDefault')
			->addAfterCast('kept', function(\payment\Method &$eMethod, \PropertyList $l): bool {

				$l->skipIfInvalid(['paymentMode']);
				$l->expectsBuilt('paymentMode');

				if($this->asksPaymentMethodDefault() === FALSE) {
					$this->expects(['paymentMethodDefault']);
					$eMethod = $this['paymentMethodDefault'];
				}

				return TRUE;

			})
			->addAfterCheck('accepted', function(\payment\Method $eMethod, \PropertyList $l): bool {

				if($eMethod->empty()) {
					return TRUE;
				}

				$l->skipIfInvalid(['paymentMode', 'paymentMethods']);
				$l->expectsBuilt('paymentMethods');

				if($this->asksPaymentMethodDefault() === FALSE) {
					return TRUE;
				}

				$this->expects(['cPaymentMethodAvailable']);

				return SubscriptionPaymentLib::getMethodsByContract($this['cPaymentMethodAvailable'], $this)
					->contains(fn(\payment\Method $eMethodAccepted) => $eMethodAccepted->is($eMethod));

			});

		$l->property('paymentIban')
			->addAfterCast('normalize', function(?string &$iban): bool {

				if($iban !== NULL) {
					$iban = mb_strtoupper(preg_replace('/\s+/', '', $iban));
				}

				return TRUE;

			})
			->addAfterCheck('required', function(?string $iban, \PropertyList $l): bool {

				$l->skipIfInvalid(['paymentMode', 'paymentMethods']);
				$l->expectsBuilt('paymentMode');
				$l->expectsBuilt('paymentMethods');

				return ($iban !== NULL or $this->asksPaymentTransfer() === FALSE);

			});

		$l->property('paymentTransferLabel')
			->addAfterCheck('required', function(?string $label, \PropertyList $l): bool {

				$l->skipIfInvalid(['paymentMode', 'paymentMethods']);
				$l->expectsBuilt('paymentMode');
				$l->expectsBuilt('paymentMethods');

				return ($label !== NULL or $this->asksPaymentTransfer() === FALSE);

			});

		$l->property('distributionsMin')
			->addAfterCheck('tooHigh', function(?int $distributionsMin): bool {

				if($distributionsMin === NULL) {
					return TRUE;
				}

				// Le nombre de distributions ne se saisit pas, il se dérive : celles que le producteur
				// tient sur la période, que le Lib a lues avant de construire.
				$this->expects(['cDistribution']);

				return ($distributionsMin <= $this['cDistribution']->count());

			});

		// Sur T distributions, une souscription retient au moins une date, donc s'absente au plus T - 1
		// fois. Sans distribution, la période reste à choisir : les bornes se rejugent quand elle l'est
		// (`$propertiesStored` de `doUpdatePeriod`), comme l'aide le dit.
		$tooHigh = function(?int $absences): bool {

			if($absences === NULL) {
				return TRUE;
			}

			$this->expects(['cDistribution']);

			return ($this['cDistribution']->empty() or $absences < $this['cDistribution']->count());

		};

		$l->property('absencesMax')
			->addAfterCheck('tooHigh', $tooHigh);

		// Le minimum se juge contre le maximum construit dans le même geste : les deux se postent
		// toujours ensemble (`ContractLib::getRuleProperties()`, `doUpdateSettings`), et le maximum
		// vient avant lui dans chaque liste. Un maximum que le schéma vient de refuser ne s'ajoute pas
		// au refus. Sans maximum, un minimum seul est admis.
		// En report, l'adhérent paie toutes les livraisons et choisit où reçoit chacune de ses absences
		// (`hasAbsencesAtSignature()`) : un minimum l'obligerait à déplacer des livraisons qu'il n'a pas
		// demandé à déplacer. Un minimum posté sur un contrat en report est donc retiré, sans refus. Le
		// régime vient avant le minimum dans chaque liste (`ContractLib::getPropertiesUpdate()`), et
		// l'élément porte le régime construit, ou celui enregistré quand le geste ne le poste pas.
		$l->property('absencesMin')
			->addBeforeCast('postponed', function(mixed &$absencesMin): bool {

				// Un régime posté et refusé dans le même geste n'est pas posé sur l'élément : rien n'est retiré.
				if($this->offsetExists('absence') and $this['absence'] === Contract::POSTPONE) {
					$absencesMin = NULL;
				}

				return TRUE;

			})
			->addAfterCheck('tooHigh', $tooHigh)
			->addAfterCheck('aboveMaximum', function(?int $absencesMin, \PropertyList $l): bool {

				if($absencesMin === NULL) {
					return TRUE;
				}

				$l->skipIfInvalid(['absencesMax']);
				$l->expectsBuilt('absencesMax');

				return ($this['absencesMax'] === NULL or $absencesMin <= $this['absencesMax']);

			})
			// Un minimum posé ou relevé ne rend aucune date à qui a déjà signé : il est refusé tant
			// qu'une souscription signée compte moins d'absences, sans quoi le contrat annoncerait une
			// borne que ses propres souscriptions ne tiennent pas. Un minimum gardé ou baissé n'est pas
			// jugé : les réglages le repostent avec tout le reste, et une souscription signée avant qu'il
			// soit posé ne doit pas fermer les autres réglages du contrat. `build()` juge la valeur postée
			// avant de la porter sur l'élément, qui rend donc le minimum enregistré. Le compte se refait
			// sous le verrou du contrat dans la transaction qui écrit (`ContractLib::update()`), et le
			// minimum refusé reste sur l'élément pour le message.
			->addAfterCheck('locked', function(?int $absencesMin): bool {

				if($absencesMin === NULL or $this->exists() === FALSE) {
					return TRUE;
				}

				$this->expects(['absencesMin']);

				if($this['absencesMin'] !== NULL and $absencesMin <= $this['absencesMin']) {
					return TRUE;
				}

				return ContractLib::acceptAbsencesMin($this, $absencesMin);

			});

	}

}
?>
