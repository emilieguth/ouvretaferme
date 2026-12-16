<?php
namespace amap;

/**
 * Les souscriptions : qui s'engage sur quel contrat, pour quelle formule et sur quelles dates.
 *
 * Une ligne `amapSubscription` ne porte ni `amap` ni `structure` : elle ne tient que le couple
 * (contrat, adhérent). **La borne multi-tenant passe donc toujours par le contrat ou par la fiche
 * d'adhérent**, jamais par la ligne elle-même. C'est la règle de lecture de ce Lib, et toutes les
 * requêtes qui partent de l'adhérent joignent le contrat pour l'appliquer.
 */
class SubscriptionLib extends SubscriptionCrud {

	const REFUSED_OVER = 'over';
	const REFUSED_COLLECTIVE_CLOSED = 'collective-closed';
	const REFUSED_SUBSCRIPTION_CLOSED = 'subscription-closed';
	const REFUSED_LATE_DENIED = 'late-denied';

	const RENEW_DRAFT = 'draft';
	const RENEW_COLLECTIVE_CLOSED = 'collective-closed';
	const RENEW_CLOSED = 'closed';
	const RENEW_FULL = 'full';
	const RENEW_UNDATED = 'undated';

	const BY_AMAP_CANCEL = 'cancel';
	const BY_AMAP_PRODUCT = 'product';
	const BY_AMAP_PAYMENT = 'payment';

	const RENEWAL_READY = 'ready';
	const RENEWAL_PRESENT = 'present';
	const RENEWAL_PRODUCT = 'product';
	const RENEWAL_CUSTOMER = 'customer';
	const RENEWAL_POINT = 'point';
	const RENEWAL_PREPARING = 'preparing';
	const RENEWAL_EMAIL = 'email';
	const RENEWAL_REFUSED = 'refused';

	const CONTINUATION_READY = 'ready';
	const CONTINUATION_EXCLUDED = 'excluded';
	const CONTINUATION_DECLINED = 'declined';
	const CONTINUATION_UNPUBLISHED = 'unpublished';

	/**
	 * `customer` est construite **avant** `contract` : les étapes `contract.full` et `contract.held` la
	 * lisent par `expectsBuilt()`, qui lève sur une propriété que `build()` n'a pas encore vue. L'ordre
	 * de cette liste est donc une contrainte et non une présentation.
	 *
	 * `customerProducer` n'y est pas : elle se résout depuis la fiche du collectif et jamais depuis un
	 * POST (`prepareCustomerProducer()`).
	 *
	 * ⚠️ **Ni les deux cases de l'engagement**, qui se construisent hors liste dans `sign()`, comme
	 * `endAt` dans `cancel()` : elles disent ce qu'on accepte en signant, et une création qui ne
	 * signe pas n'a rien à faire accepter.
	 *
	 * ⚠️ Et **la période non plus**, dans aucune des deux listes : `getNew()` la dérive du contrat et
	 * du prorata, et `prepareKept()` borne les dates retenues avec elle **avant** `build()`. La poster
	 * la rendrait modifiable après cette borne, et une souscription tardive garderait les dates d'une
	 * période qu'elle vient de quitter. La seule écriture de `endAt` est la résiliation, qui la
	 * construit hors liste dans sa transaction (`cancel()`), comme `canceledReason` : `build()` juge
	 * les propriétés qu'on lui passe, et non celles d'une liste.
	 */
	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['customer', 'contract', 'customerSecond', 'product', 'number', 'shopPoint'];
	}

	/**
	 * La liste de création selon le profil du contrat. Une commande par date ne construit pas
	 * `number` : sa grille poste chaque case sous `number[<distribution>_<product>]`, et le `build()`
	 * de la souscription lirait ce tableau comme sa propre quantité, que le cast refuse sous
	 * `number.check`. La quantité vit dans les cases (`SubscriptionDistributionProductLib`).
	 *
	 * `product` reste dans les deux listes : sur une commande par date, c'est l'étape
	 * `product.unexpected` qui refuse une formule postée.
	 *
	 * Une saison de paniers construit aussi `kept`, ses dates cochées, pour la seule étape
	 * `kept.maximum` : sans colonne ni écriture, elle n'est dans la liste que pour être jugée.
	 *
	 * Le nombre de règlements se construit sous les modes qui le proposent
	 * (`Contract::asksPaymentCounts()`), après le contrat, que son étape `offered` lit.
	 */
	public static function getPropertiesCreateByContract(Contract $eContract): array {

		$eContract->expects(['profile', 'paymentMode']);

		return [
			...match($eContract['profile']) {
				Contract::SEASON_BASKET => [...self::getPropertiesCreate(), 'kept'],
				Contract::ORDER_BY_DATE => array_values(array_diff(self::getPropertiesCreate(), ['number']))
			},
			...($eContract->asksPaymentCounts() ? ['paymentCount'] : [])
		];

	}

	/**
	 * Souscrire en un passage (`subscribe()`) construit la création et la signature d'un seul
	 * `build()` : les deux cases de l'engagement rejoignent la liste de création, chacune demandée
	 * seulement quand son texte existe, comme à la signature. Les conditions particulières quand le
	 * producteur en a écrit (`Contract::hasConditions()`), la charte quand le collectif en a rédigé une
	 * (`hasCharter`, posé par `prepareCreate()`).
	 *
	 * Sans `customerSecond` : seul l'adhérent souscrit en un passage, et il ne désigne pas une autre
	 * fiche du collectif, il invite son second adhérent depuis sa souscription signée, qui lui écrit
	 * à son adresse (`SubscriptionInvitationLib`). Une valeur postée ici n'est pas construite.
	 */
	public static function getPropertiesSubscribe(Subscription $e): array {

		$e->expects(['contract', 'hasCharter']);

		return [
			...array_diff(self::getPropertiesCreateByContract($e['contract']), ['customerSecond']),
			...($e['contract']->hasConditions() ? ['acceptConditions'] : []),
			...($e['hasCharter'] ? ['acceptCharter'] : [])
		];

	}

	/**
	 * Inscrire un adhérent et signer pour lui d'un seul envoi (`signCreate()`) : la liste de création
	 * de celui qui inscrit, second adhérent compris, et les deux cases de l'engagement aux mêmes
	 * conditions que `getPropertiesSubscribe()`, puisque c'est le même engagement qui se signe.
	 */
	public static function getPropertiesSignCreate(Subscription $e): array {

		$e->expects(['contract', 'hasCharter']);

		return [
			...self::getPropertiesCreateByContract($e['contract']),
			...($e['contract']->hasConditions() ? ['acceptConditions'] : []),
			...($e['hasCharter'] ? ['acceptCharter'] : [])
		];

	}

	/**
	 * `paymentMode` est construite **avant** `invoicing` : l'étape `invoicing.mode` la lit par
	 * `expectsBuilt()`, qui lève sur une propriété que `build()` n'a pas encore vue.
	 */
	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return ['customerSecond', 'product', 'number', 'shopPoint', 'paymentMode', 'invoicing'];
	}

	/**
	 * Une souscription neuve porte déjà son contrat et sa période : les deux portes les lisent avant
	 * tout `build()`, et l'étape `endAt.consistency` lit `startAt` sur l'élément.
	 *
	 * La période part de celle du contrat, et la souscription tardive la resserre : en `PRORATA`, on
	 * ne s'engage que sur ce qui reste, à partir d'aujourd'hui (R-19, B-7). En `DENIED`, la période
	 * reste entière et c'est la liste des contrats souscriptibles qui refuse.
	 */
	public static function getNew(Contract $eContract): Subscription {

		$eContract->expects(['startAt', 'endAt', 'subscriptionLate']);

		$startAt = ($eContract['subscriptionLate'] === Contract::PRORATA and $eContract['startAt'] < \Clock::date())
			? \Clock::date()
			: $eContract['startAt'];

		// `product` et `shopPoint` naissent vides et non absents : le formulaire les lit pour savoir
		// quelle carte et quel point sont cochés, et une propriété déléguée absente n'est pas un
		// élément vide, c'est `NULL`.
		return new Subscription([
			'contract' => $eContract,
			'customerSecond' => new \selling\Customer(),
			'product' => new \product\Product(),
			'shopPoint' => new \shop\Point(),
			'startAt' => $startAt,
			'endAt' => $eContract['endAt'],
			'number' => 1,
			'paymentMode' => NULL,
			'invoicing' => NULL,
			'paymentCount' => $eContract->getPaymentCountDefault(),
			'status' => Subscription::DRAFT,
			'acceptConditions' => FALSE,
			'acceptCharter' => FALSE,
			'renewedFrom' => new Subscription(),
			'eSubscriptionReplaced' => new Subscription(),
			'eMembershipRenewal' => new Membership(),
			'placeFreeFrom' => NULL,
			'customerAddable' => FALSE,
			// La grille d'une commande par date naît vide, sauf celle qu'une reconduction recopie
			// (`prepareContinuation()`) : `order` pour l'écran, les cases pour le montant.
			'order' => [],
			'cSubscriptionDistributionProduct' => new \Collection()
		]);

	}

	/**
	 * Les bornes que les étapes nommées de `Subscription::properties()` lisent, et la charte que la
	 * souscription en un passage fait accepter (`getPropertiesSubscribe()`). Un droit pèse
	 * l'acteur, jamais la légitimité de ce qui est posté, et chacune de ces bornes est une lecture que
	 * seul le Lib peut faire.
	 *
	 * ⚠️ `cCustomerSubscriber` est réduite **par acteur** : celui qui inscrit (`Contract::canEnroll()`)
	 * engage n'importe quel adhérent du collectif, l'adhérent n'engage que lui-même. C'est elle, et non
	 * `canCreate()`, qui empêche un adhérent de souscrire au nom de son voisin. Un droit épinglé sur
	 * la personne ne pourrait pas le faire, le POST ne l'apportant qu'à `build()`.
	 */
	public static function prepareCreate(Subscription $e, \structure\Structure $eStructureAmap): void {

		self::prepareCreateCollection(new \Collection([$e]), $eStructureAmap, self::getSubscribableByAmap($eStructureAmap));

	}

	/**
	 * `prepareCreate()` pour plusieurs souscriptions neuves du même collectif, chacune sur son contrat,
	 * en un nombre de requêtes qui ne dépend pas du nombre de contrats : ce que le collectif porte se
	 * lit une fois, et ce que chaque contrat porte en une lecture pour tous. L'accueil de l'adhérent en
	 * prépare une par copie qu'il peut reprendre (`getNewForRenewalCollection()`).
	 *
	 * Les places restent comptées contrat par contrat (`getPlacesLeft()`), pour la raison écrite sur
	 * `ContractLib::fillCurrent()` : la règle des places prises ne vit qu'à un endroit. Seul un
	 * contrat qui borne ses places les compte.
	 *
	 * La liste des contrats souscriptibles du collectif est toujours fournie, et prise telle quelle :
	 * vide, elle dit qu'aucun contrat ne se souscrit, et non qu'il faut la lire. L'appelant qui l'a
	 * déjà lue pour son écran la passe ici, les autres passent par `prepareCreate()`, qui la lit.
	 */
	public static function prepareCreateCollection(\Collection $cSubscription, \structure\Structure $eStructureAmap, \Collection $cContractSubscribable): void {

		$cContract = new \Collection();

		foreach($cSubscription as $e) {

			$e->expects(['contract' => ['producer' => ['amap', 'producer'], 'places', 'profile', 'startAt', 'endAt']]);

			$cContract[$e['contract']['id']] = $e['contract'];

		}

		$cCustomerAmap = self::getCustomersByAmap($eStructureAmap);

		$cCustomerOnline = $cCustomerAmap->find(
			fn(\selling\Customer $eCustomer) => $eCustomer['user']->notEmpty() and $eCustomer['user']->is(\user\ConnectionLib::getOnline())
		);

		$products = self::getProductsByContracts($cContract);
		// Les points du collectif se relisent ici bien que la liste des souscriptibles les ait lus pour
		// se dresser : un contrat préparé n'est pas forcément dans cette liste (celui qui ne se souscrit
		// plus garde sa section dans l'envoi groupé, celui qu'on inscrit est lu par le producteur), et
		// ses points servis se lisent quand même.
		$cPointAmap = ProducerLib::getPointsByAmap($eStructureAmap);
		$customersHeld = self::getCustomersHoldingByContracts($cContract, $cCustomerOnline);
		$distributions = ContractLib::getDistributionsByContracts($cContract);
		$eConfiguration = ConfigurationLib::readByStructure($eStructureAmap);
		$hasCharter = $eConfiguration->hasCharter();

		// Le point ne se choisit plus en souscrivant (décidé le 2026-11-21) : le formulaire pose celui
		// qu'une date neuve reçoit, pris parmi les lieux de distribution comme le prennent les dates
		// (`DistributionLib::getCollectionPointsNew()`), et le lieu de chaque date l'emporte ensuite
		// (`Subscription::getPointAmong()`). Les points servis restent tous ceux de l'AMAP : une
		// reconduction garde le sien.
		$ePointDefault = ConfigurationLib::getPointDefault($eConfiguration, $cPointAmap->find(fn(\shop\Point $ePoint) => $ePoint['type'] === \shop\Point::PLACE));

		[$membershipRequired, $cCustomerMembershipValid] = self::getMembership($eStructureAmap, $cCustomerAmap);

		foreach($cSubscription as $e) {

			$eContract = $e['contract'];

			$cCustomerSubscriber = $eContract->canEnroll() ? $cCustomerAmap : $cCustomerOnline;

			// La place proposée à la personne connectée lui revient, même quand elle inscrit aussi les
			// autres, producteur ou bureau qui est adhérent. Elle ne revient qu'à elle : l'étape
			// `contract.full` compte avec `placesLeft` quand c'est elle qu'on engage, et avec
			// `placesLeftOther` pour un tiers, sinon un brouillon naîtrait pour lui sur une place que
			// personne ne pourra signer tant que l'offre court.
			$e['cCustomerOnline'] = $cCustomerOnline;
			// Seule la souscription en un passage renouvelle une adhésion en cours qui ne couvre pas la
			// saison (`subscribe()`), son formulaire portant la carte du tarif. Le brouillon de `doCreate`
			// se signe dans un panneau qui ne la porte pas, et l'étape `customer.membership` le refuse.
			$e['membershipRenewable'] = FALSE;
			$e['cCustomerAmap'] = $cCustomerAmap;
			$e['cCustomerSubscriber'] = $cCustomerSubscriber;
			$e['profile'] = $eContract['profile'];
			$e['cContractSubscribable'] = $cContractSubscribable;
			$e['cContractProduct'] = $products[$eContract['id']];
			self::fillProductStructure($eContract, $e['cContractProduct']);
			$e['cContractProductOffered'] = self::getProductsOffered($e['cContractProduct']);
			$e['cShopPointServed'] = $cPointAmap;
			$e['ePointDefault'] = $ePointDefault;
			$e['placesLeft'] = self::getPlacesLeft($eContract, $cCustomerOnline);
			$e['placesLeftOther'] = $cCustomerOnline->empty() ? $e['placesLeft'] : self::getPlacesLeft($eContract);
			$e['cCustomerHeld'] = $customersHeld[$eContract['id']];
			$e['cDistributionContract'] = $distributions[$eContract['id']]->find(fn(Distribution $eDistribution) => ($eDistribution['holderStatus'] === DistributionHolder::ACTIVE));
			$e['hasCharter'] = $hasCharter;
			$e['membershipRequired'] = $membershipRequired;
			$e['cCustomerMembershipValid'] = $cCustomerMembershipValid;

		}

	}

	/**
	 * Ce que l'aperçu d'un geste lit, et lui seul (`prepareAmountsByInput()`) : les formules et leur
	 * prix, que les étapes de `product` interrogent et que le montant fige, et le jeu de dates du
	 * contrat. Les adhérents du collectif, l'adhésion, les places et la charte, que
	 * `prepareCreate()` lit pour l'envoi, ne changent rien à un montant, et se paieraient à chaque
	 * frappe. Le compte des requêtes d'un geste est tenu par un cliquet
	 * (`SubscriptionAnnounceTest::testAGestureDoesNotPayForTheWholeScreen()`).
	 *
	 * Le seul contrat souscriptible est celui de l'aperçu, que la page a fait passer par sa porte
	 * (`isSubscribable()`, ou `canEnroll` et `acceptEnroll`) : l'étape `paymentCount.offered` le lit
	 * là, comme pour un changement de formule (`getNewForChange()`).
	 */
	public static function preparePlanned(Subscription $e): void {

		$e->expects(['contract' => ['profile']]);

		$e['cContractSubscribable'] = new \Collection([$e['contract']['id'] => $e['contract']]);
		$e['profile'] = $e['contract']['profile'];
		$e['cContractProduct'] = self::getProductsByContract($e['contract']);
		self::fillProductStructure($e['contract'], $e['cContractProduct']);
		$e['cContractProductOffered'] = self::getProductsOffered($e['cContractProduct']);
		$e['cDistributionContract'] = self::getDistributionsOffered($e['contract']);

	}

	/**
	 * Les dates du contrat qu'une souscription neuve peut prendre : celles que le producteur livre.
	 * Une date dont il a reporté la livraison reste au contrat de ceux qui l'avaient déjà, leur panier
	 * servi ailleurs, mais n'a plus de panier à vendre.
	 */
	public static function getDistributionsOffered(Contract $eContract): \Collection {

		return ContractLib::getDistributionsByContract($eContract)->find(fn(Distribution $eDistribution) => ($eDistribution['holderStatus'] === DistributionHolder::ACTIVE));

	}

	/**
	 * Les dates qu'une souscription neuve garde dans sa période, puis celles qu'elle peut encore
	 * commander, les dates closes d'une commande par date posées en `closed`. Le formulaire et la carte
	 * d'un contrat ouvert comptent tous deux par ici : le minimum que l'une annonce est celui que
	 * l'autre exige.
	 *
	 * @return array{0: \Collection, 1: \Collection} les dates restantes, puis les dates commandables
	 */
	public static function getDistributionsNew(Subscription $e): array {

		$e->expects(['contract' => ['profile']]);

		$cDistributionRemaining = self::getRemaining($e);

		// Les dates closes sont celles que le POST refuserait
		// (`SubscriptionDistributionProductLib::prepareBySubscription()`). La première date ouverte et
		// sa date limite sont celles que la grille rouverte annonce (`prepareOrder()`), pour que la
		// phrase se lise dès la première commande.
		if($e['contract']['profile'] === Contract::ORDER_BY_DATE) {
			SubscriptionDistributionProductLib::prepareClosed($e, $cDistributionRemaining);
		}

		return [$cDistributionRemaining, self::getOrderable($e, $cDistributionRemaining)];

	}

	/**
	 * Les trois bornes que la mise à jour lit, et elles seules.
	 *
	 * La liste de mise à jour ne porte ni le contrat ni la personne engagée : l'adhésion,
	 * les places et les contrats souscriptibles n'y refusent donc rien, et les lire coûterait six
	 * requêtes à chaque geste sans qu'aucune étape ne les regarde. C'est la même raison qui fait de
	 * cette méthode l'`applyElement()` de la page et de `prepareCreate()` son `getCreateElement()`.
	 *
	 * Les places, seules, se lisent en plus, pour l'étape `number.full` : une souscription signée qui
	 * change de formule ou de parts peut en prendre davantage (`placesLeft`, et `placesHeld`, celles
	 * qu'elle prend déjà). Un brouillon n'en prend aucune et un contrat sans limite n'en compte pas :
	 * ni l'un ni l'autre ne lit rien, `placesLeft` y vaut `NULL`.
	 */
	public static function prepareUpdate(Subscription $e): void {

		$e->expects(['status', 'customer', 'product', 'parts', 'contract' => ['producer' => ['amap'], 'profile', 'places']]);

		$eContract = $e['contract'];

		$e['cCustomerAmap'] = self::getCustomersByAmap($eContract['producer']['amap']);

		$e['profile'] = $eContract['profile'];
		$e['cContractProduct'] = self::getProductsByContract($eContract);
		self::fillProductStructure($eContract, $e['cContractProduct']);
		$e['cContractProductOffered'] = self::getProductsOffered($e['cContractProduct']);
		$e['cShopPointServed'] = ProducerLib::getPointsByAmap($eContract['producer']['amap']);

		if($e['status'] === Subscription::SIGNED) {
			$e['placesLeft'] = self::getPlacesLeft($eContract, new \Collection([$e['customer']]));
			$e['placesHeld'] = self::getPlacesByFormula($e['cContractProduct'], $e['product'], $e['parts']);
		} else {
			$e['placesLeft'] = NULL;
			$e['placesHeld'] = 0;
		}

	}

	/**
	 * Les formules du contrat, prix calculé, **indexées par l'identifiant du produit**.
	 *
	 * L'indexation n'est pas un confort de lecture : l'étape `product.selectable` interroge cette
	 * liste avec ce que le formulaire poste, qui est un produit et non une ligne de contrat. Indexée
	 * par la ligne, elle accepterait un produit dont l'identifiant vaut celui d'une ligne, et
	 * refuserait ceux du contrat.
	 *
	 * Les prix viennent avec : c'est le contrat qui les porte, catalogue compris.
	 */
	public static function getProductsByContract(Contract $eContract): \Collection {

		$eContract->expects(['id']);

		return self::getProductsByContracts(new \Collection([$eContract['id'] => $eContract]))[$eContract['id']];

	}

	/**
	 * Les formules de chacun de ces contrats, comme `getProductsByContract()` les rend, en un nombre
	 * de requêtes qui ne dépend pas du nombre de contrats.
	 *
	 * @return array<int, \Collection> par identifiant de contrat
	 */
	public static function getProductsByContracts(\Collection $cContract): array {

		$ccContractProduct = ContractProductLib::getByContracts($cContract);

		$cContractProductAll = new \Collection();

		foreach($ccContractProduct as $cContractProduct) {
			$cContractProductAll->appendCollection($cContractProduct);
		}

		ContractProductLib::applyPrices($cContractProductAll);
		ContractProductLib::fillIngredients($cContractProductAll->getColumnCollection('product'), \Clock::date(), onlyPublic: TRUE);

		$ccContractProductByProduct = [];

		foreach($ccContractProduct as $contractId => $cContractProduct) {

			$ccContractProductByProduct[$contractId] = new \Collection();

			foreach($cContractProduct as $eContractProduct) {
				$ccContractProductByProduct[$contractId][$eContractProduct['product']['id']] = $eContractProduct;
			}

		}

		return $ccContractProductByProduct;

	}

	/**
	 * Pose sur le produit de chaque formule la structure productrice que le contrat porte, adresse
	 * comprise : le produit d'une ligne appartient au producteur du contrat, et l'adresse choisit la
	 * grille où se lit le taux de la formule (`Product::acceptVatRate()`). Seuls les chemins qui
	 * vendent l'appellent, la lecture d'une demande n'ayant aucun taux à juger.
	 */
	public static function fillProductStructure(Contract $eContract, \Collection $cContractProduct): void {

		$eContract->expects(['producer' => ['producer' => ['legalCountry', 'legalPostcode']]]);

		// Le taux se lit dans les réglages du producteur
		ProducerLib::memorizeConfiguration($eContract['producer']['producer']);

		foreach($cContractProduct as $eContractProduct) {
			$eContractProduct['product']['structure'] = $eContract['producer']['producer'];
		}

	}

	/**
	 * Les formules que le formulaire propose : celles dont le produit a un taux de TVA, comme la
	 * boutique ne propose pas un produit sans taux (`catalog\OfferLib::findAvailable()`). La liste
	 * entière reste dans `cContractProduct`, que les étapes `product.selectable` et `product.vat`
	 * interrogent : réduite, elle ferait tomber le refus du taux sous celui d'une formule inconnue.
	 */
	public static function getProductsOffered(\Collection $cContractProduct): \Collection {

		return $cContractProduct->find(fn(ContractProduct $eContractProduct) => $eContractProduct['product']->acceptVatRate());

	}

	/**
	 * Les fiches du collectif qu'un engagement peut désigner : actives et non absorbées par une
	 * fusion, indexées par identifiant, ce dont les étapes `customer.owned` et `customerSecond.owned`
	 * ont besoin.
	 *
	 * ⚠️ `user` descend avec elles : c'est par lui que `prepareCreate()` réduit la liste au seul
	 * adhérent connecté, et une propriété déléguée non sélectionnée arrive à `NULL` et non en élément
	 * vide. La réduction levait donc une erreur fatale sur le seul chemin qui l'emprunte, celui de
	 * l'adhérent qui souscrit lui-même.
	 */
	private static function getCustomersByAmap(\structure\Structure $eStructureAmap): \Collection {

		$eStructureAmap->expects(['id']);

		return \selling\Customer::model()
			->select(['id', 'firstName', 'lastName', 'name', 'type', 'email', 'status', 'user'])
			->whereStructure($eStructureAmap)
			->whereStatus(\selling\Customer::ACTIVE)
			->whereMergedTo(NULL)
			->getCollection(NULL, NULL, 'id');

	}

	/**
	 * Une souscription court jusqu'à sa dernière distribution prise. Une souscription signée reste
	 * signée après sa dernière distribution, sans que rien ne l'écrive : seule `endAt` dit qu'elle est
	 * finie. C'est le critère de l'accueil de l'adhérent comme de ses contrats, et de `whereRunning()`
	 * en SQL : la carte et la page où elle mène rangent le même contrat au même endroit.
	 *
	 * Une résiliée court aussi : `endAt` est la borne choisie, que le formulaire prend parmi les
	 * dates, et la résiliation sort les distributions qui la suivent (`cancel()`). Celles qu'elle garde
	 * restent dues. Seule celle qui ne garde aucune date est finie dès son geste, sa fin restant sur
	 * son début faute de pouvoir le précéder (`endAt.consistency`). Ses lignes en décident, comme pour
	 * le bilan d'un contrat (`BalanceLib::getByContract()`), et la sélection les lit par
	 * `getDistributionsTakenSql()`. Cette colonne n'est attendue que d'une résiliée, les appelants qui
	 * ne retiennent que les signées n'ayant pas à la charger.
	 */
	public static function isRunning(Subscription $eSubscription): bool {

		$eSubscription->expects(['status', 'endAt']);

		if($eSubscription['endAt'] < \Clock::date()) {
			return FALSE;
		}

		if($eSubscription['status'] === Subscription::CANCELED) {
			$eSubscription->expects(['distributionsTaken']);
		}

		return match($eSubscription['status']) {
			Subscription::DRAFT, Subscription::SIGNED => TRUE,
			Subscription::CANCELED => $eSubscription['distributionsTaken']
		};

	}

	/**
	 * Vrai quand la souscription garde au moins une date, que `isRunning()` lit sur une résiliée.
	 * Corrélée à la souscription de la requête qui la sélectionne, dont `$subscription` est la colonne :
	 * `m1.id` quand elle est la table de tête, une autre quand elle est elle-même une sous-requête.
	 */
	public static function getDistributionsTakenSql(string $subscription = 'm1.id'): \Sql {

		return new \Sql(new SubscriptionDistributionModel()->whereSubscription(new \Sql($subscription))->existsSql(), 'bool');

	}

	/**
	 * Si cet adhérent n'est pas adhérent aujourd'hui, lu avant qu'il ne remplisse un formulaire : les
	 * écrans de l'adhérent remplacent alors « Souscrire » par la cotisation à régler. Une adhésion en
	 * cours qui ne couvre pas la saison n'y suffit pas pour souscrire, mais l'adhérent la renouvelle
	 * en souscrivant (`getMembershipRenewal()`) : le formulaire lui reste ouvert.
	 */
	public static function isMembershipMissing(\structure\Structure $eStructureAmap, \selling\Customer $eCustomer): bool {

		$eSubscription = new Subscription();

		self::prepareMembership($eSubscription, $eStructureAmap, new \Collection([$eCustomer['id'] => $eCustomer]));

		return ($eSubscription->acceptMembershipRunning($eCustomer) === FALSE);

	}

	/**
	 * Parmi les propositions de la complétion, celles qui tiennent déjà ce contrat (`contractHeld`), en
	 * une requête. R-18 laisse qui inscrit engager deux fois la même personne : il le fait en le
	 * sachant, au lieu de l'apprendre par la liste des souscriptions.
	 */
	public static function fillContractHeld(Contract $eContract, \Collection $cCustomer): void {

		// Par identifiant et non par clé : la complétion range ses propositions de 0 à 19
		// (`getSubscribersByAmap()`).
		$customersHolding = self::getCustomersHoldingByContract($eContract, $cCustomer)->getIds();

		foreach($cCustomer as $eCustomer) {
			$eCustomer['contractHeld'] = in_array($eCustomer['id'], $customersHolding, TRUE);
		}

	}

	/**
	 * La question de l'étape `customer.membership` à celui qui inscrit un tiers, posée en une requête
	 * sur les propositions de la complétion : il lit dans la liste celui que l'étape refuserait, dont
	 * l'adhésion ne couvre pas la première distribution d'une souscription neuve à ce contrat.
	 */
	public static function fillMembershipMissing(\structure\Structure $eStructureAmap, \Collection $cCustomer, Contract $eContract): void {

		$eSubscription = new Subscription();

		self::prepareMembership($eSubscription, $eStructureAmap, $cCustomer);

		$date = self::getMembershipDateByContract($eContract, self::getNew($eContract)['startAt']);

		foreach($cCustomer as $eCustomer) {
			$eCustomer['membershipMissing'] = ($eSubscription->acceptMembershipCovering($eCustomer, $date) === FALSE);
		}

	}

	/**
	 * La date que l'adhésion doit couvrir pour souscrire à partir de `$startAt` : la première
	 * distribution offerte à partir de cette date, la date elle-même quand aucune ne suit. Une adhésion
	 * qui s'arrête avant le premier panier ne couvre pas la saison, même quand elle court encore le
	 * jour de la souscription.
	 *
	 * Jamais avant aujourd'hui : on s'engage aujourd'hui, et une adhésion échue ne laisse pas signer
	 * le brouillon d'une saison commencée, dont le premier panier retenu est déjà passé.
	 */
	public static function getMembershipDate(\Collection $cDistributionOffered, string $startAt): string {

		$dates = [];

		foreach($cDistributionOffered as $eDistribution) {

			if($eDistribution['shopDate']['deliveryDate'] >= $startAt) {
				$dates[] = $eDistribution['shopDate']['deliveryDate'];
			}

		}

		return max(($dates === []) ? $startAt : min($dates), \Clock::date());

	}

	/** `getMembershipDate()` sur les distributions que le contrat offre, pour qui ne les a pas déjà lues. */
	public static function getMembershipDateByContract(Contract $eContract, string $startAt): string {

		return self::getMembershipDate(self::getDistributionsOffered($eContract), $startAt);

	}

	/**
	 * L'adhésion exigée à l'engagement (R-50, CL-63), et seulement quand le collectif l'a allumée.
	 * Une adhésion qui expire ensuite ne touche pas les souscriptions en cours : la règle se pose à
	 * l'engagement et jamais après.
	 *
	 * Les adhésions en cours, la dernière de chaque adhérent (`MembershipLib::getCoveringByCustomers()`) :
	 * c'est sa fin que `acceptMembershipCovering()` compare.
	 */
	private static function prepareMembership(Subscription $e, \structure\Structure $eStructureAmap, \Collection $cCustomerAmap): void {

		[$membershipRequired, $cCustomerMembershipValid] = self::getMembership($eStructureAmap, $cCustomerAmap);

		$e['membershipRequired'] = $membershipRequired;
		$e['cCustomerMembershipValid'] = $cCustomerMembershipValid;

	}

	/**
	 * Ce que `prepareMembership()` pose, pour qui le pose sur plusieurs souscriptions à la fois.
	 *
	 * @return array{0: bool, 1: \Collection} l'adhésion exigée, puis les adhésions en cours
	 */
	private static function getMembership(\structure\Structure $eStructureAmap, \Collection $cCustomerAmap): array {

		$membershipRequired = $eStructureAmap->conf(Configuration::class)->hasFeature('membership');

		if($membershipRequired === FALSE or $cCustomerAmap->empty()) {
			return [$membershipRequired, new \Collection()];
		}

		return [$membershipRequired, MembershipLib::getCoveringByCustomers($eStructureAmap, $cCustomerAmap, \Clock::date())];

	}

	/**
	 * Les contrats d'un collectif qu'on peut souscrire aujourd'hui, tous producteurs confondus.
	 *
	 * ⚠️ La fenêtre se ferme en PHP et non en SQL, et c'est voulu : elle dépend de l'acteur, le délai
	 * de gestion n'ouvrant qu'à celui qui inscrit (`Subscription::canSubscribe()`), et un collectif
	 * porte une poignée de contrats. L'écrire en SQL demanderait de dupliquer la règle du droit dans
	 * une expression de date, où personne n'irait la relire.
	 */
	public static function getSubscribableByAmap(\structure\Structure $eStructureAmap): \Collection {

		$eStructureAmap->expects(['id']);

		$cProducer = ProducerLib::getByAmap($eStructureAmap);

		if($cProducer->empty()) {
			return new \Collection();
		}

		// Lu une fois pour toute la liste et non par contrat : le collectif est le même partout.
		$cPointAmap = ProducerLib::getPointsByAmap($eStructureAmap);

		$cContract = Contract::model()
			->select(Contract::getSelection())
			->whereProducer('IN', $cProducer)
			->whereStatus(Contract::OPEN)
			->whereEndAt('>=', \Clock::date())
			->getCollection(NULL, NULL, 'id');

		return $cContract->find(fn(Contract $eContract) => (
			$eContract->acceptNewSubscription() and
			self::isSubscribable($eContract, $cPointAmap)
		));

	}

	/**
	 * Ce contrat se souscrit-il aujourd'hui, par la personne connectée ? La règle de
	 * `getSubscribableByAmap()`, pour un seul contrat : l'aperçu d'un geste (`subscription:planned`)
	 * la pose sans relire tous ceux du collectif. `$cPointAmap` est `ProducerLib::getPointsByAmap()`.
	 *
	 * L'état et la fin de saison sont aussi le filtre de la requête de la liste, qui n'en remonte pas
	 * d'autres : ils se pèsent ici pour le contrat qu'on reçoit sans elle.
	 *
	 * Le collectif fermé que la liste écarte aussi (`Contract::acceptNewSubscription()`) n'est pas
	 * pesé ici : l'aperçu le refuse par `Subscription::acceptCreate()`, qui sait le dire à l'écran.
	 */
	public static function isSubscribable(Contract $eContract, \Collection $cPointAmap): bool {

		$eContract->expects(['status', 'startAt', 'endAt', 'subscriptionLate', 'producer']);

		if($eContract['status'] !== Contract::OPEN or $eContract['endAt'] < \Clock::date()) {
			return FALSE;
		}

		// Un contrat déjà commencé ne se souscrit qu'au prorata : c'est B-7.
		if($eContract->isLateDenied()) {
			return FALSE;
		}

		// Un contrat que plus aucun point actif ne sert n'a pas de formulaire : `shopPoint` est
		// obligatoire, le champ part en caché sur une valeur qui n'existe pas, et l'adhérent
		// recevrait un écran dont le seul bouton refuse sans lui donner où corriger. Le contrat
		// n'apparaît donc pas plus qu'il n'existe, et c'est le collectif qui a un point à
		// rouvrir, pas l'adhérent qui a quelque chose à comprendre.
		if($cPointAmap->empty()) {
			return FALSE;
		}

		return new Subscription(['contract' => $eContract])->canSubscribe();

	}

	/**
	 * Le montant que signe l'envoi de plusieurs contrats, la somme des montants de leurs sections.
	 * Une section sans montant (une saisie refusée, `prepareAmountsUnknown()`) n'en laisse pas au
	 * total : une somme partielle se lirait comme celle de l'envoi.
	 */
	public static function getSelectionAmount(array $amounts): ?float {

		if(in_array(NULL, $amounts, TRUE)) {
			return NULL;
		}

		return round(array_sum($amounts), 2);

	}

	/**
	 * Pourquoi un contrat publié ne se souscrit plus, ou `NULL` s'il se souscrit encore.
	 *
	 * Les quatre raisons sont les quatre refus de `getSubscribableByAmap()`, dans le même ordre et par
	 * les mêmes termes : la liste écarte, celle-ci dit pourquoi, et les tenir ensemble est ce qui
	 * garantit qu'un contrat écarté par l'une ait une raison à lire dans l'autre.
	 */
	public static function getRefusal(Contract $eContract): ?string {

		if($eContract->empty()) {
			return NULL;
		}

		$eContract->expects(['startAt', 'endAt', 'subscriptionLate']);

		if($eContract['endAt'] < \Clock::date()) {
			return self::REFUSED_OVER;
		}

		if($eContract->acceptNewSubscription() === FALSE) {
			return self::REFUSED_COLLECTIVE_CLOSED;
		}

		if($eContract['startAt'] <= \Clock::date() and $eContract['subscriptionLate'] === Contract::DENIED) {
			return self::REFUSED_LATE_DENIED;
		}

		if(new Subscription(['contract' => $eContract])->canSubscribe() === FALSE) {
			return self::REFUSED_SUBSCRIPTION_CLOSED;
		}

		return NULL;

	}

	/**
	 * Les places encore libres, ou `NULL` quand le contrat n'en limite pas le nombre (B-8). `NULL`
	 * n'est pas zéro : c'est l'absence de la règle.
	 *
	 * Une place proposée sur la liste d'attente est retenue tant que l'offre court (H6) : elle manque
	 * à tous, sauf aux clients de `$cCustomerHolder`, à qui elle revient.
	 */
	public static function getPlacesLeft(Contract $eContract, \Collection $cCustomerHolder = new \Collection()): ?int {

		$eContract->expects(['places']);

		if($eContract['places'] === NULL) {
			return NULL;
		}

		return ($eContract['places'] - self::countPlacesTaken($eContract) - ContractWaitingLib::countOffersByContract($eContract, $cCustomerHolder));

	}

	/**
	 * Les places encore libres, comptées sous le verrou du contrat, dans la transaction de l'appelant.
	 * Les trois gestes qui prennent une place le prennent : la souscription en un passage
	 * (`create()`), la signature d'un brouillon (`sign()`) et la place proposée
	 * (`ContractWaitingLib::offer()`). Deux d'entre eux simultanés comptaient libre la même dernière
	 * place, et un verrou pris d'un seul côté ne protège rien.
	 *
	 * ⚠️ L'appel doit précéder toute lecture non verrouillante de sa transaction. En REPEATABLE READ,
	 * InnoDB fige l'instantané à la première lecture non verrouillante : une transaction qui a déjà lu
	 * attend bien le verrou, puis recompte sur l'instantané d'avant le commit de l'autre geste, et
	 * prend une place déjà partie. Un verrou pris avant, comme celui de l'AMAP à la signature d'un
	 * changement (`SubscriptionRequestLib::sign()`), ne fige rien. Ne pas envelopper l'appelant dans
	 * une transaction ouverte plus tôt.
	 */
	public static function getPlacesLeftForUpdate(Contract $eContract, \Collection $cCustomerHolder = new \Collection()): ?int {

		Contract::model()
			->whereId($eContract)
			->getForUpdate();

		return self::getPlacesLeft($eContract, $cCustomerHolder);

	}

	/**
	 * La première date à partir de laquelle une place libre l'est vraiment, ou `NULL` quand elle l'est
	 * dès aujourd'hui, ou que le contrat n'a pas de place libre du tout.
	 *
	 * `getPlacesLeft()` compte la place d'une résiliée comme libre dès la résiliation, parce qu'une
	 * résiliée ne se compte plus. Elle garde pourtant ses paniers jusqu'à sa borne `endAt` : un arrêt
	 * accepté aujourd'hui pour le 6 novembre laisse la place prise jusqu'au 5. Une souscription qui
	 * prendrait cette place plus tôt ferait servir à une distribution un panier de plus qu'il n'y a
	 * de places.
	 *
	 * Avec `L` places libres, une distribution en garde au moins une tant que moins de `L` résiliées
	 * y courent encore. Classées par borne décroissante, c'est donc la `L`-ième qui décide : la place
	 * est libre à la première distribution du contrat qui suit sa borne, et dès aujourd'hui quand
	 * moins de `L` résiliées courent encore.
	 *
	 * Une souscription qui prend `N` places (`getPlacesFor()`) en cherche `N` à la fois : chaque
	 * résiliée qui court en garde autant qu'elle en prend, et la date est la borne de celle dont le
	 * cumul, par borne décroissante, dépasse les `L - N` places de reste. Avec `N` = 1 et une place
	 * par résiliée, c'est la `L`-ième. Rien n'est libre quand `L` est sous `N`, et la date rendue est
	 * alors `NULL`, comme pour un contrat complet : le refus des places passe avant elle. Les écrans
	 * qui annoncent la date la comptent pour une part, celle qu'on ne connaît pas encore.
	 *
	 * Une souscription qu'un changement de formule a remplacée avant son début est résiliée elle
	 * aussi, sa borne posée sur son début (`SubscriptionRequestLib::sign()`), mais la nouvelle tient
	 * déjà la place et `getPlacesLeft()` la compte : elle n'est pas un arrêt qui court.
	 */
	public static function getPlaceFreeFrom(Contract $eContract, \Collection $cCustomerHolder = new \Collection(), int $places = 1): ?string {

		return self::getPlaceFreeFromPlacesLeft($eContract, self::getPlacesLeft($eContract, $cCustomerHolder), $places);

	}

	/**
	 * `getPlaceFreeFrom()` sur des places libres déjà comptées, pour la même personne engagée.
	 */
	private static function getPlaceFreeFromPlacesLeft(Contract $eContract, ?int $placesLeft, int $places = 1): ?string {

		$eContract->expects(['places', 'producer', 'startAt', 'endAt']);

		if($placesLeft === NULL or $placesLeft < $places) {
			return NULL;
		}

		$placesSpare = $placesLeft - $places;

		// Chaque résiliée prend au moins une place : au-delà de `L - N + 1` lignes, le cumul a déjà
		// dépassé le reste.
		$cSubscriptionRunning = Subscription::model()
			->select([
				'endAt',
				'places' => new \Sql(self::getPlacesSql(), 'int')
			])
			->whereContract($eContract)
			->whereStatus(Subscription::CANCELED)
			->whereEndAt('>=', \Clock::date())
			->where('NOT '.SubscriptionRequestLib::getReplacedSql())
			->sort(['endAt' => SORT_DESC])
			->getCollection(0, $placesSpare + 1);

		$endAt = NULL;
		$placesHeld = 0;

		foreach($cSubscriptionRunning as $eSubscriptionRunning) {

			$placesHeld += $eSubscriptionRunning['places'];

			if($placesHeld > $placesSpare) {
				$endAt = $eSubscriptionRunning['endAt'];
				break;
			}

		}

		if($endAt === NULL) {
			return NULL;
		}

		$eDistributionFirst = self::getDistributionsOffered($eContract)->find(fn(Distribution $eDistribution) => ($eDistribution['shopDate']['deliveryDate'] > $endAt))->first() ?? new Distribution();

		// Une borne posée sur la dernière distribution du contrat ne libère la place pour aucune : la
		// date rendue est alors le lendemain de la borne, après tout le calendrier, et une souscription
		// qui commencerait là n'aurait aucune distribution à prendre (`prepareKept()` refuse le
		// minimum, `getPlaceFreeFromRefused()` la signature).
		return $eDistributionFirst->empty()
			? new \DateTimeImmutable($endAt)->modify('+1 day')->format('Y-m-d')
			: $eDistributionFirst['shopDate']['deliveryDate'];

	}

	/**
	 * Une souscription neuve sur une place qu'une résiliée garde encore commence là où la place se
	 * libère (`getPlaceFreeFrom()`) : ses dates, son minimum et son montant se lisent tous sur sa
	 * période, donc rien d'autre n'a à le savoir. `placeFreeFrom` dit à l'écran pourquoi elle commence
	 * plus tard que le contrat.
	 *
	 * La date se compte pour la personne engagée, celle que `create()` et `sign()` compteront : une
	 * place qu'on lui propose lui revient, et à elle seule, qu'elle souscrive elle-même ou que le
	 * producteur l'inscrive. Vide, quand le formulaire de celui qui inscrit ne la connaît pas encore,
	 * la place proposée ne revient à personne ; l'envoi la recompte avec la personne postée.
	 *
	 * Le formulaire et l'envoi l'appellent l'un et l'autre, après `prepareCreate()`. `prepareCreate()`
	 * ne le fait pas lui-même : le changement de formule et le renouvellement l'empruntent avec une
	 * période déjà fixée par leur geste.
	 */
	public static function prepareStart(Subscription $e, \selling\Customer $eCustomer): void {

		$e->expects(['contract' => ['places', 'producer', 'startAt', 'endAt'], 'startAt']);

		$placeFreeFrom = self::getPlaceFreeFrom($e['contract'], $eCustomer->empty() ? new \Collection() : new \Collection([$eCustomer]));

		if($placeFreeFrom !== NULL and $placeFreeFrom > $e['startAt']) {
			$e['startAt'] = $placeFreeFrom;
			$e['placeFreeFrom'] = $placeFreeFrom;
		}

	}

	/**
	 * Le premier jour qu'engage la signature d'un brouillon : son début, ou le jour de la signature
	 * quand des distributions sont passées pendant qu'il attendait.
	 *
	 * Un brouillon n'engendre aucune vente : une distribution passée avant sa signature n'a servi aucun
	 * panier à l'adhérent, et ne lui en servira plus, une date passée ne se rattrapant pas (R7,
	 * `DistributionLib::getForSales()`). Signer après elle engage donc à partir du jour de la signature,
	 * comme une souscription tardive au prorata commence le jour où elle s'écrit (`getNew()`), et les
	 * distributions d'avant comptent comme celles d'avant l'entrée (`getAbsencesBefore()`). Le jour
	 * même reste engagé : ses ventes naissent encore, `getForSales()` lisant `deliveryDate` à partir
	 * d'aujourd'hui.
	 */
	public static function getSignedFrom(string $startAt): string {
		return max($startAt, \Clock::date());
	}

	/**
	 * Les lignes d'un brouillon que sa signature n'engage pas, celles d'avant `getSignedFrom()`.
	 */
	public static function getPassedBeforeSign(Subscription $eSubscription, \Collection $cSubscriptionDistribution): \Collection {

		$eSubscription->expects(['startAt']);

		$signedFrom = self::getSignedFrom($eSubscription['startAt']);

		return $cSubscriptionDistribution->find(fn(SubscriptionDistribution $eSubscriptionDistribution) => ($eSubscriptionDistribution['distribution']['shopDate']['deliveryDate'] < $signedFrom));

	}

	/**
	 * La date à partir de laquelle la place est libre, quand ce brouillon garde une distribution
	 * d'avant, `NULL` sinon. Une place proposée sur la liste d'attente après l'écriture du brouillon
	 * peut faire reculer cette date sous lui : rien ne retire alors ses distributions en silence, sa
	 * signature est refusée, et le panneau de signature le dit avant le bouton. Le brouillon d'une
	 * invitation à re-souscrire fait exception, il se signe à partir de la place et la page l'annonce
	 * avant (`getRenewalShift()`). Compté pour la personne engagée, comme `prepareStart()`, et pour
	 * les places que prend le brouillon (`getPlacesBySubscriptions()`). Une distribution passée ne
	 * compte pas : la signature ne l'engage pas (`getSignedFrom()`).
	 */
	public static function getPlaceFreeFromRefused(Subscription $eSubscription, Contract $eContract, int $places = 1): ?string {

		$eSubscription->expects(['id', 'customer']);

		$placeFreeFrom = self::getPlaceFreeFrom($eContract, new \Collection([$eSubscription['customer']]), $places);

		if($placeFreeFrom === NULL) {
			return NULL;
		}

		$dateFirst = SubscriptionDistributionLib::getFirstDateFrom($eSubscription, self::getSignedFrom($eContract['startAt']));

		return ($dateFirst !== NULL and $dateFirst < $placeFreeFrom) ? $placeFreeFrom : NULL;

	}

	/**
	 * Le brouillon d'une invitation à re-souscrire que la place libre dépasse
	 * (`getPlaceFreeFromRefused()`) se signe à partir de la place, comme une souscription neuve née
	 * d'elle (`prepareStart()`) : l'adhérent n'a choisi ni ses dates ni sa période, l'invitation les a
	 * reprises pour lui (arbitrage de G11-02c). Ses distributions d'avant la place sortent, et
	 * il retient au moins le minimum qu'une souscription neuve de la place retiendrait
	 * (`getDistributionsKeptMin()` sur ce qui reste à partir d'elle), complété par les premières
	 * distributions qui suivent, comme `getKeptDefault()`. Un brouillon écrit pour un tiers garde le
	 * refus : qui l'a écrit a choisi ses dates, et rien ne les retire à sa place.
	 *
	 * Seule une saison de paniers se complète. Une commande par date reprend sa dernière commande à
	 * chaque date restante (`buildRenewal()`) et garde donc toutes celles de la place, qui couvrent le
	 * minimum, et une date ajoutée n'aurait aucune quantité à commander.
	 *
	 * L'écran le chiffre (`prepareRenewalShift()`), et `sign()` l'écrit sous le verrou. `NULL` quand
	 * rien ne resterait à signer à partir de la place, posée après la dernière distribution du
	 * contrat : le brouillon garde alors le refus.
	 *
	 * @return array{0: \Collection, 1: \Collection}|null les lignes du brouillon qui sortent, puis les distributions qui entrent
	 */
	public static function getRenewalShift(Subscription $eSubscription, Contract $eContract, \Collection $cSubscriptionDistribution, string $placeFreeFrom): ?array {

		$eSubscription->expects(['endAt']);
		$eContract->expects(['profile', 'distributionsMin', 'absencesMax', 'producer', 'startAt', 'endAt']);

		$cSubscriptionDistributionOut = $cSubscriptionDistribution->find(fn(SubscriptionDistribution $eSubscriptionDistribution) => ($eSubscriptionDistribution['distribution']['shopDate']['deliveryDate'] < $placeFreeFrom));

		$cDistributionIn = new \Collection();

		if($eContract['profile'] === Contract::SEASON_BASKET) {

			$cDistributionRemaining = self::getRemaining(new Subscription([
				'startAt' => $placeFreeFrom,
				'endAt' => $eSubscription['endAt'],
				'cDistributionContract' => self::getDistributionsOffered($eContract)
			]));

			$distributionsKept = [];

			foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {
				if($cSubscriptionDistributionOut->offsetExists($eSubscriptionDistribution['id']) === FALSE) {
					$distributionsKept[] = $eSubscriptionDistribution['distribution']['id'];
				}
			}

			$missing = self::getDistributionsKeptMin($eContract, $cDistributionRemaining) - count($distributionsKept);

			// `slice()` et non `find(limit: …)`, qui rend l'élément seul et non une collection quand la
			// limite vaut 1.
			if($missing > 0) {
				$cDistributionIn = $cDistributionRemaining
					->find(fn(Distribution $eDistribution) => in_array($eDistribution['id'], $distributionsKept, TRUE) === FALSE)
					->slice(0, $missing, preserveKeys: TRUE);
			}

		}

		if($cSubscriptionDistribution->count() - $cSubscriptionDistributionOut->count() + $cDistributionIn->count() === 0) {
			return NULL;
		}

		return [$cSubscriptionDistributionOut, $cDistributionIn];

	}

	/**
	 * Ce que la page de signature annonce d'un brouillon de renouvellement qui commence à la place
	 * (`getRenewalShift()`) : sa période, son nombre de distributions et son montant, par le calcul de
	 * la fiche (`fillAmounts()`) sur les lignes qui restent et celles qui entrent. `placeFreeFrom`
	 * reste vide quand le brouillon garde le refus. Rend les comptes de la page, recalés.
	 */
	public static function prepareRenewalShift(Subscription $eSubscription, \Collection $cSubscriptionDistribution, string $placeFreeFrom, array $counts): array {

		$eSubscription->expects(['contract']);

		$shift = self::getRenewalShift($eSubscription, $eSubscription['contract'], $cSubscriptionDistribution, $placeFreeFrom);

		if($shift === NULL) {
			return $counts;
		}

		[$cSubscriptionDistributionOut, $cDistributionIn] = $shift;

		$cSubscriptionDistributionKept = $cSubscriptionDistribution->find(fn(SubscriptionDistribution $eSubscriptionDistribution) => $cSubscriptionDistributionOut->offsetExists($eSubscriptionDistribution['id']) === FALSE);

		SubscriptionDistributionLib::fillInContract($eSubscription, $cSubscriptionDistributionKept);
		self::fillAmounts($eSubscription, $eSubscription['keptInContract'] + $cDistributionIn->count(), $eSubscription['absentInContract']);

		$eSubscription['changeRank'] = SubscriptionRequestLib::getChangeRank($eSubscription['contract'], $cSubscriptionDistributionKept->find(fn(SubscriptionDistribution $eSubscriptionDistribution) => $eSubscriptionDistribution['inContract'])->count() + $cDistributionIn->count());

		$eSubscription['startAt'] = $placeFreeFrom;
		$eSubscription['placeFreeFrom'] = $placeFreeFrom;

		$counts[SubscriptionDistribution::KEPT] += $cDistributionIn->count() - $cSubscriptionDistributionOut->count();

		return $counts;

	}

	/**
	 * Le montant d'un brouillon tel que sa signature l'engagerait ce jour (`getSignedFrom()`), par le
	 * calcul de la fiche (`fillAmounts()`) sur les seules lignes que la signature engage, pour le
	 * panneau qui l'annonce (`prepareSignedFrom()`). La période et les lignes restent celles du
	 * brouillon, que rien n'a encore signé.
	 *
	 * @return array{0: \Collection, 1: \Collection} les lignes passées et les lignes engagées
	 */
	public static function fillAmountsSigned(Subscription $eSubscription, \Collection $cSubscriptionDistribution): array {

		$cSubscriptionDistributionPassed = self::getPassedBeforeSign($eSubscription, $cSubscriptionDistribution);
		$cSubscriptionDistributionSigned = $cSubscriptionDistribution->find(fn(SubscriptionDistribution $eSubscriptionDistribution) => $cSubscriptionDistributionPassed->offsetExists($eSubscriptionDistribution['id']) === FALSE);

		if($cSubscriptionDistributionPassed->notEmpty()) {
			SubscriptionDistributionLib::fillInContract($eSubscription, $cSubscriptionDistributionSigned);
			self::fillAmounts($eSubscription, $eSubscription['keptInContract'], $eSubscription['absentInContract']);
		}

		return [$cSubscriptionDistributionPassed, $cSubscriptionDistributionSigned];

	}

	/**
	 * Les dates retenues que la signature d'un brouillon engagerait ce jour, comptées sur les lignes
	 * déjà lues, comme `Subscription::acceptSign()` les compte en base
	 * (`SubscriptionDistributionLib::countKeptFrom()`). À zéro, la signature est refusée, et la fiche
	 * dit pourquoi à la place d'un bouton qui manque.
	 */
	public static function countKeptSigned(Subscription $eSubscription, \Collection $cSubscriptionDistribution): int {

		$cSubscriptionDistributionPassed = self::getPassedBeforeSign($eSubscription, $cSubscriptionDistribution);

		return $cSubscriptionDistribution->find(fn(SubscriptionDistribution $eSubscriptionDistribution) => (
			$eSubscriptionDistribution['status'] === SubscriptionDistribution::KEPT and
			$cSubscriptionDistributionPassed->offsetExists($eSubscriptionDistribution['id']) === FALSE
		))->count();

	}

	/**
	 * Ce que le panneau de signature annonce d'un brouillon que des distributions passées précèdent
	 * (`getSignedFrom()`) : sa période, son nombre de distributions et son montant (`fillAmountsSigned()`),
	 * comme `prepareRenewalShift()`. Rend les comptes de la page et les lignes engagées, sur
	 * lesquelles le recalage d'un renouvellement se compte ensuite. Le début annoncé part du jour même
	 * quand aucune date n'est passée, comme la signature l'écrit.
	 *
	 * @return array{0: array, 1: \Collection}
	 */
	public static function prepareSignedFrom(Subscription $eSubscription, \Collection $cSubscriptionDistribution, array $counts): array {

		$eSubscription->expects(['startAt']);

		[$cSubscriptionDistributionPassed, $cSubscriptionDistributionSigned] = self::fillAmountsSigned($eSubscription, $cSubscriptionDistribution);

		$eSubscription['startAt'] = self::getSignedFrom($eSubscription['startAt']);

		if($cSubscriptionDistributionPassed->empty()) {
			return [$counts, $cSubscriptionDistribution];
		}

		foreach($cSubscriptionDistributionPassed as $eSubscriptionDistribution) {
			$counts[$eSubscriptionDistribution['status']]--;
		}

		return [$counts, $cSubscriptionDistributionSigned];

	}

	/**
	 * Les contrats que l'adhérent tient ou attend, comptés sous « En cours » dans son espace : un
	 * contrat ne compte qu'une fois (arbitrage du 11/10, O1). Deux souscriptions courent sur le
	 * même contrat entre la signature d'une nouvelle formule et la fin de l'ancienne, et un adhérent
	 * peut être titulaire de l'une et second adhérent de l'autre.
	 */
	public static function countContractsRunning(\Collection $cSubscriptionRunning, \Collection $cContractWaiting): int {

		$contracts = array_merge(
			$cSubscriptionRunning->getColumnCollection('contract')->getIds(),
			$cContractWaiting->getColumnCollection('contract')->getIds()
		);

		return count(array_unique($contracts));

	}

	/**
	 * Les places restantes de chaque contrat d'une liste, pour la colonne « Places » de l'espace
	 * client.
	 *
	 * Une requête par contrat et non une requête groupée : la même boucle que celle des contrats
	 * souscriptibles, qui pèse déjà un droit en PHP sur la même liste. Écrire ici un `COUNT(*)`
	 * groupé mettrait la règle des places à deux endroits, et c'est elle qui compte, pas la requête.
	 */
	public static function fillPlacesLeft(\Collection $cContract): void {

		foreach($cContract as $eContract) {
			$eContract['placesLeft'] = self::getPlacesLeft($eContract);
		}

	}

	/**
	 * La date où se libère la première place de chaque contrat d'une liste (`getPlaceFreeFrom()`),
	 * pour le sachet d'un contrat ouvert de l'espace client, après `fillPlacesLeft()`. Les deux
	 * comptent les places libres pour personne, si bien que celles déjà posées sur le contrat sont
	 * celles que `getPlaceFreeFrom()` recompterait.
	 */
	public static function fillPlaceFreeFrom(\Collection $cContract): void {

		foreach($cContract as $eContract) {

			$eContract->expects(['placesLeft']);

			$eContract['placeFreeFrom'] = self::getPlaceFreeFromPlacesLeft($eContract, $eContract['placesLeft']);

		}

	}

	/**
	 * Ce que la carte d'un contrat ouvert dit de l'engagement et du règlement avant qu'on l'ouvre
	 * (G10-15), posé sur chaque contrat : `distributionsUpcoming`, les distributions qui restent à
	 * prendre, `distributionsEngaged`, le minimum de distributions qu'une commande par date exigera,
	 * vide sans minimum (une saison de paniers dit les absences du contrat), et
	 * `dueDates`, les échéances qu'une souscription signée aujourd'hui recevrait au nombre proposé
	 * d'avance, vide sans échéancier (`SubscriptionPaymentLib::getPlanned()`).
	 *
	 * Les comptes passent par la souscription neuve que le formulaire préparerait
	 * (`getDistributionsNew()`), une lecture des dates par contrat : un collectif en ouvre une poignée.
	 */
	public static function fillEngagement(\Collection $cContract): void {

		foreach($cContract as $eContract) {

			$eSubscription = self::getNew($eContract);
			$eSubscription['cDistributionContract'] = self::getDistributionsOffered($eContract);

			[$cDistributionRemaining, $cDistributionOrderable] = self::getDistributionsNew($eSubscription);

			$eContract['distributionsUpcoming'] = $cDistributionRemaining->count();
			$eContract['distributionsEngaged'] = self::getDistributionsMin($eContract, $cDistributionOrderable);

			// Sans montant, l'échéancier ne dit que ses dates, et seule la première date que la
			// souscription peut prendre les borne : chacune pèse autant.
			$served = [];

			foreach($cDistributionOrderable as $eDistribution) {
				$served[$eDistribution['shopDate']['deliveryDate']] = 1;
			}

			ksort($served);

			// Des dates gardées en base sous un mode qui n'en demande pas ne sont pas des échéances : la
			// carte ne les compte pas.
			$eContract['dueDates'] = $eContract->hasPaymentSchedule()
				? array_keys(SubscriptionPaymentLib::getPlanned($eContract, NULL, $served, $eSubscription['startAt'], $eSubscription['paymentCount']))
				: [];

		}

	}

	/**
	 * Ce que le sachet d'un contrat ouvert annonce dans la liste de l'adhérent, posé sur chaque contrat
	 * après `ContractProductLib::fillContracts()` et `fillPlaceFreeFrom()` :
	 * - `priceFrom`, le prix d'une distribution à la formule la moins chère d'un panier de saison, vide
	 *   pour une commande par date, dont le montant dépend de ce qu'on commande, et pour un contrat
	 *   sans formule chiffrée ;
	 * - `priceSeveral`, vrai quand d'autres formules coûtent plus, et que le prix se lit « dès » ;
	 * - les dates qui restent à prendre, leur compte et leur rythme (`ContractLib::fillDistributionsUpcoming()`),
	 *   que la phrase du sachet dit à la place d'une frise des mois.
	 */
	public static function fillSeeds(\Collection $cContract): void {

		ContractLib::fillDistributionsUpcoming($cContract);

		foreach($cContract as $eContract) {

			$prices = [];

			if($eContract['profile'] === Contract::SEASON_BASKET) {

				foreach($eContract['cContractProduct'] as $eContractProduct) {
					if($eContractProduct['pricePartShown'] !== NULL) {
						$prices[] = $eContractProduct['pricePartShown'];
					}
				}

			}

			$eContract['priceFrom'] = ($prices === []) ? NULL : min($prices);
			$eContract['priceSeveral'] = (count(array_unique($prices, SORT_REGULAR)) > 1);

		}

	}

	/**
	 * Les places prises : les souscriptions signées et celles arrivées au terme, jamais les
	 * brouillons, qui n'engagent personne (CL-37), ni les résiliées, qui libèrent leur place et
	 * rouvrent le contrat d'elles-mêmes.
	 *
	 * Une souscription qu'un changement de formule signé a remplacée ne compte plus : elle reste signée
	 * jusqu'à la veille de la nouvelle, qui a pris sa place, et l'adhérent n'en occupe qu'une
	 * (`SubscriptionRequestLib::sign()`).
	 */
	public static function countPlacesTaken(Contract $eContract): int {

		return self::applyPlacesTaken(Subscription::model())
			->whereContract($eContract)
			->getValue(new \Sql('COALESCE(SUM('.self::getPlacesSql().'), 0)', 'int'));

	}

	/**
	 * Les adhérents (`subscribers`) et les places (`places`) de chaque contrat d'une liste, en une
	 * lecture groupée sur les filtres de `countPlacesTaken()`, indexés par contrat, zéro pour un
	 * contrat sans souscription prise.
	 *
	 * @return array<int, array{subscribers: int, places: int}>
	 */
	public static function countPlacesTakenByContracts(\Collection $cContract): array {

		$counts = [];

		foreach($cContract as $eContract) {
			$counts[$eContract['id']] = ['subscribers' => 0, 'places' => 0];
		}

		if($cContract->empty()) {
			return $counts;
		}

		$cSubscription = self::applyPlacesTaken(Subscription::model())
			->select([
				'contract',
				'subscribers' => new \Sql('COUNT(*)', 'int'),
				'places' => new \Sql('SUM('.self::getPlacesSql().')', 'int')
			])
			->whereContract('IN', $cContract)
			->group('contract')
			->getCollection();

		foreach($cSubscription as $eSubscription) {
			$counts[$eSubscription['contract']['id']] = [
				'subscribers' => $eSubscription['subscribers'],
				'places' => $eSubscription['places']
			];
		}

		return $counts;

	}

	/**
	 * Le filtre des places prises (`countPlacesTaken()`), à un seul endroit pour les deux lectures
	 * qui les comptent.
	 */
	private static function applyPlacesTaken(SubscriptionModel $mSubscription): SubscriptionModel {

		return $mSubscription
			->whereStatus(Subscription::SIGNED)
			->where('NOT '.SubscriptionRequestLib::getReplacedSql());

	}

	/**
	 * Les places que prend la souscription d'alias `$alias` dans la requête qui cite, en SQL : une par
	 * part quand sa formule porte sa quantité, la part entamée comptant pour une place entière, et une
	 * seule quand la formule laisse la quantité à l'adhérent (`ContractProductLib::getPartNumber()`),
	 * dont les parts sont alors une quantité de produit et non des paniers. Une commande par date n'a
	 * pas de formule, et une formule retirée du contrat n'a plus de ligne : les deux prennent une place.
	 *
	 * La même règle s'écrit en mémoire dans `getPlacesFor()`, pour une souscription que `build()`
	 * juge avant toute écriture. Les deux sont confrontées par un test
	 * (`SubscriptionPlacesPartsTest`).
	 */
	public static function getPlacesSql(string $alias = 'm1'): \Sql {

		$exists = new ContractProductModel()
			->where('s1.contract', new \Sql(Subscription::model()->field($alias.'.contract')))
			->where('s1.product', new \Sql(Subscription::model()->field($alias.'.product')))
			->where('s1.number IS NOT NULL')
			->existsSql();

		return new \Sql('(CASE WHEN '.$exists.' THEN CEIL('.Subscription::model()->field($alias.'.parts').') ELSE 1 END)');

	}

	/**
	 * Les places que prennent `$parts` parts de cette formule, sur la règle de `getPlacesSql()`. La
	 * ligne vide est celle d'une commande par date, ou d'une formule retirée du contrat.
	 *
	 * Avant `write()`, les parts d'une souscription sont encore dans `number`, que `write()` recopie
	 * dans `parts` : l'appelant passe donc celles qu'il tient.
	 */
	public static function getPlacesFor(ContractProduct $eContractProduct, float $parts): int {

		if($eContractProduct->empty() or $eContractProduct['number'] === NULL) {
			return 1;
		}

		return (int)ceil($parts);

	}

	/**
	 * Les places que prennent ces parts de la formule de ce produit, sur la liste des formules du
	 * contrat indexée par produit (`getProductsByContract()`). Une commande par date n'a pas de
	 * formule et prend une place, sans que ses parts soient lues.
	 *
	 * Avant `write()`, les parts d'une souscription sont encore dans `number` : c'est ce nombre que
	 * l'appelant passe.
	 */
	public static function getPlacesByFormula(\Collection $cContractProduct, \product\Product $eProduct, ?float $parts): int {

		if($eProduct->empty()) {
			return 1;
		}

		return self::getPlacesFor($cContractProduct->get($eProduct['id'], new ContractProduct()), $parts);

	}

	/**
	 * Les places de chaque souscription d'une liste, relues en base sur la règle de `getPlacesSql()`,
	 * indexées par souscription. Lu dans une transaction après le verrou du contrat, le compte voit une
	 * quantité fixée entre-temps par le producteur.
	 *
	 * @return array<int, int>
	 */
	public static function getPlacesBySubscriptions(\Collection $cSubscription): array {

		return Subscription::model()
			->select([
				'id',
				'places' => new \Sql(self::getPlacesSql(), 'int')
			])
			->whereId('IN', $cSubscription)
			->getCollection(NULL, NULL, 'id')
			->makeArray(fn(Subscription $eSubscription) => $eSubscription['places'], TRUE);

	}

	/**
	 * Ce que la signature de chaque brouillon de la liste pèsera, sur les souscriptions d'un même
	 * contrat : `placesLeftForSign`, les places libres pour son adhérent (`getPlacesLeft()`), et
	 * `placesForSign`, celles que la signature prendra. `Subscription::acceptSignPlaces()` les compare,
	 * et les écrans en tirent leur phrase. Les deux valent `NULL` hors d'un brouillon, ou quand le
	 * contrat ne limite pas ses places.
	 *
	 * Le brouillon d'un changement de formule accepté ne prend que les places que sa formule ajoute,
	 * l'ancienne rendant les siennes à la signature (`SubscriptionRequestLib::sign()`) : le compte est
	 * nul ou négatif quand la nouvelle formule n'en prend pas plus, et `placesForSignAdded` le dit aux
	 * écrans, qui parlent alors de places en plus.
	 *
	 * Les deux signatures recomptent sous le verrou du contrat : ce qui est pesé ici décide d'un
	 * bouton, jamais de l'écriture.
	 */
	public static function fillPlacesForSign(Contract $eContract, \Collection $cSubscription): void {

		$eContract->expects(['places']);

		// `clone: FALSE` : les comptes se posent sur les éléments de l'appelant.
		$cSubscriptionDraft = $cSubscription->find(fn(Subscription $eSubscription) => $eSubscription['status'] === Subscription::DRAFT, clone: FALSE);

		foreach($cSubscription as $eSubscription) {
			$eSubscription['placesLeftForSign'] = NULL;
			$eSubscription['placesForSign'] = NULL;
			$eSubscription['placesForSignAdded'] = FALSE;
		}

		if($eContract['places'] === NULL or $cSubscriptionDraft->empty()) {
			return;
		}

		$placesLeft = self::getPlacesLeft($eContract);
		$offers = ContractWaitingLib::countOffersByCustomers($eContract, $cSubscriptionDraft->getColumnCollection('customer'));

		$cSubscriptionRequest = SubscriptionRequest::model()
			->select(['subscriptionNew', 'subscription'])
			->whereSubscriptionNew('IN', $cSubscriptionDraft)
			->whereStatus(SubscriptionRequest::ACCEPTED)
			->getCollection(NULL, NULL, 'subscriptionNew');

		$places = self::getPlacesBySubscriptions(
			new \Collection()
				->mergeCollection($cSubscriptionDraft)
				->mergeCollection($cSubscriptionRequest->getColumnCollection('subscription'))
		);

		foreach($cSubscriptionDraft as $eSubscription) {

			$eSubscription['placesLeftForSign'] = $placesLeft + ($offers[$eSubscription['customer']['id']] ?? 0);
			$eSubscription['placesForSign'] = $places[$eSubscription['id']];

			if($cSubscriptionRequest->offsetExists($eSubscription['id'])) {
				$eSubscription['placesForSign'] -= $places[$cSubscriptionRequest[$eSubscription['id']]['subscription']['id']];
				$eSubscription['placesForSignAdded'] = TRUE;
			}

		}

	}

	/**
	 * Le montant que les souscriptions signées du contrat engagent encore.
	 *
	 * ⚠️ **Aucune requête, et c'est le contrat de cette méthode.** Elle somme `amount`, que
	 * `SubscriptionDistributionLib::fillPeriod()` ou `fillSubscriptions()` pose sur chaque
	 * souscription de `cSubscription` ;
	 * relire les dates ici ferait vivre le montant à deux endroits, et c'est précisément la divergence
	 * que le calcul unique de `fillAmounts()` ferme. La méthode ne s'appelle donc qu'après ce
	 * remplissage, ce que `expects()` dit à qui l'oublie.
	 *
	 * ⚠️ **Seules les souscriptions signées comptent**, et non `isEngaged()`, qui y ajoute les
	 * résiliées. Les deux répondent à deux questions différentes : `isEngaged()` dit qui occupe une
	 * place et qui a une date réservée, la tuile dit ce que le contrat rapporte encore. Une
	 * résiliation a cessé d'être due, et la compter annonçait un montant que personne ne réclame plus.
	 * Le brouillon est écarté par les deux, il n'engage personne.
	 */
	public static function getSignedAmountByContract(Contract $eContract): float {

		$eContract->expects(['cSubscription']);

		$amount = 0.0;

		foreach($eContract['cSubscription'] as $eSubscription) {

			$eSubscription->expects(['status', 'amount']);

			if($eSubscription['status'] === Subscription::SIGNED) {
				$amount += $eSubscription['amount'];
			}

		}

		return $amount;

	}

	/**
	 * Les adhérents qui portent déjà une souscription sur ce contrat, brouillons compris.
	 *
	 * La collection rendue porte les adhérents et non les souscriptions, indexés par leur identifiant :
	 * la question posée est « celui-ci a-t-il déjà pris ce contrat », jamais « avec quelle ligne ».
	 */
	public static function getCustomersByContract(Contract $eContract): \Collection {

		return self::getCustomersByContracts(new \Collection([$eContract['id'] => $eContract]))[$eContract['id']];

	}

	/**
	 * `getCustomersByContract()` pour chacun de ces contrats, en une lecture.
	 *
	 * @return array<int, \Collection> par identifiant de contrat
	 */
	public static function getCustomersByContracts(\Collection $cContract): array {

		$customers = [];

		foreach($cContract as $eContract) {
			$customers[$eContract['id']] = new \Collection();
		}

		if($cContract->empty()) {
			return $customers;
		}

		$cSubscription = Subscription::model()
			->select(['id', 'contract', 'customer'])
			->whereContract('IN', $cContract)
			->whereStatus('!=', Subscription::CANCELED)
			->getCollection();

		foreach($cSubscription as $eSubscription) {
			$customers[$eSubscription['contract']['id']][$eSubscription['customer']['id']] = $eSubscription['customer'];
		}

		return $customers;

	}

	/**
	 * Les souscriptions par lesquelles ces fiches tiennent déjà ces contrats : brouillon ou signée qui
	 * court, en titulaire ou en second adhérent. C'est ce que l'accueil de l'adhérent retire des
	 * contrats ouverts (`page/home.p.php`, `$contractsHeld`), et ce que l'étape `contract.held` refuse
	 * à qui se souscrit lui-même.
	 */
	public static function getHeldByContracts(\Collection $cContract, \Collection $cCustomer): \Collection {

		if($cContract->empty() or $cCustomer->empty()) {
			return new \Collection();
		}

		return Subscription::model()
			->select(['contract', 'customer', 'customerSecond'])
			->whereContract('IN', $cContract)
			->whereStatus('IN', [Subscription::DRAFT, Subscription::SIGNED])
			->whereEndAt('>=', \Clock::date())
			->or(
				fn() => $this->whereCustomer('IN', $cCustomer),
				fn() => $this->whereCustomerSecond('IN', $cCustomer)
			)
			->getCollection();

	}

	/** Parmi les fiches données, celles qui tiennent déjà le contrat (`getHeldByContracts()`). */
	public static function getCustomersHoldingByContract(Contract $eContract, \Collection $cCustomer): \Collection {

		return self::getCustomersHoldingByContracts(new \Collection([$eContract['id'] => $eContract]), $cCustomer)[$eContract['id']];

	}

	/**
	 * `getCustomersHoldingByContract()` pour chacun de ces contrats, en une lecture.
	 *
	 * @return array<int, \Collection> par identifiant de contrat
	 */
	public static function getCustomersHoldingByContracts(\Collection $cContract, \Collection $cCustomer): array {

		$holders = [];

		foreach($cContract as $eContract) {
			$holders[$eContract['id']] = [];
		}

		foreach(self::getHeldByContracts($cContract, $cCustomer) as $eSubscription) {

			$holders[$eSubscription['contract']['id']][] = $eSubscription['customer']['id'];

			if($eSubscription['customerSecond']->notEmpty()) {
				$holders[$eSubscription['contract']['id']][] = $eSubscription['customerSecond']['id'];
			}

		}

		$customers = [];

		foreach($holders as $contractId => $customerIds) {
			$customers[$contractId] = $cCustomer->find(fn(\selling\Customer $eCustomer) => in_array($eCustomer['id'], $customerIds, TRUE));
		}

		return $customers;

	}

	/**
	 * Les adhérents du collectif qu'on peut engager, pour la complétion des deux champs de fiche.
	 *
	 * La même liste sert le premier adhérent et le second, et c'est voulu : R-18 autorise plusieurs
	 * souscriptions au même contrat pour la même personne, donc rien n'exclut d'avance qui que ce
	 * soit. Ce que la complétion propose et ce que l'écriture accepte restent deux questions : le
	 * refus d'un doublon de foyer est l'étape `customerSecond.duplicate`, sur la valeur postée.
	 */
	public static function getSubscribersByAmap(\structure\Structure $eStructureAmap, string $query): \Collection {

		$eStructureAmap->expects(['id']);

		return \selling\Customer::model()
			->select(['id', 'firstName', 'lastName', 'name', 'email', 'status', 'user' => ['firstName', 'lastName', 'email']])
			->whereStructure($eStructureAmap)
			->whereStatus(\selling\Customer::ACTIVE)
			->whereMergedTo(NULL)
			->whereName('LIKE', '%'.$query.'%')
			->sort(['lastName' => SORT_ASC, 'firstName' => SORT_ASC])
			->getCollection(0, 20);

	}

	public static function getByContract(Contract $eContract, ?string $status = NULL): \Collection {

		$eContract->expects(['id']);

		$cSubscription = Subscription::model()
			->select([
				'id', 'customer' => ['firstName', 'lastName', 'name', 'user', 'status'],
				'customerSecond' => ['firstName', 'lastName', 'name', 'user'],
				'secondPickup', 'secondFrom',
				'customerProducer',
				'product' => ['name', 'variantOf'],
				'shopPoint' => ['name'],
				'unitPrice', 'number', 'parts', 'startAt', 'endAt', 'status', 'signedAt', 'canceledAt', 'createdAt',
				'paymentMode', 'invoicing'
			])
			->whereContract($eContract)
			->whereStatus($status, if: $status !== NULL)
			// Une invitation déclinée garde son brouillon pour le suivi des re-souscriptions, et nulle part ailleurs.
			->whereDeclinedAt(NULL)
			// Le brouillon d'une invitation à re-souscrire ne vit que dans ce suivi, « Le contrat précédent »
			// (`getRenewedByContract()`), jusqu'à sa signature. Celui d'une inscription ou celui que
			// l'adhérent se crée restent dans la grille, avec leur badge.
			->or(
				fn() => $this->whereRenewedFrom(NULL),
				fn() => $this->whereStatus('!=', Subscription::DRAFT)
			)
			->sort(['createdAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(NULL, NULL, 'id');

		foreach($cSubscription as $eSubscription) {
			$eSubscription['contract'] = $eContract;
		}

		return $cSubscription;

	}

	/**
	 * Combien de souscriptions ce contrat porte, toutes confondues : c'est le compte que le badge de
	 * l'onglet et le compteur de son titre annoncent, donc exactement le nombre de lignes que
	 * `getByContract()` rend.
	 *
	 * Ce n'est ni le compte des engagements (`countEngagedByContract()`), ni celui des places prises
	 * (`countPlacesTaken()`), et les trois ne servent pas le même écran : un compteur posé au-dessus
	 * d'une liste compte ce que la liste montre.
	 *
	 * L'index `(contract, status)` du `.yml` sert le filtre en préfixe.
	 */
	public static function countByContract(Contract $eContract): int {

		return Subscription::model()
			->whereContract($eContract)
			->whereDeclinedAt(NULL)
			->or(
				fn() => $this->whereRenewedFrom(NULL),
				fn() => $this->whereStatus('!=', Subscription::DRAFT)
			)
			->count();

	}

	/**
	 * Combien de souscriptions engagent ce contrat, pour les écrans qui parlent d'engagement et non
	 * de lignes : le panneau d'archivage, qui annonce combien d'adhérents gardent ce qu'ils ont
	 * souscrit.
	 *
	 * Le brouillon en est écarté (CL-37) : il n'engage personne, et c'est ce que sa fiche promet à
	 * qui la lit, « ne compte pas dans les souscriptions du contrat ». La résiliée y reste, elle a
	 * engagé.
	 *
	 * L'index `(contract, status)` du `.yml` sert ce filtre en entier.
	 */
	public static function countEngagedByContract(Contract $eContract): int {

		return Subscription::model()
			->whereContract($eContract)
			->whereStatus('!=', Subscription::DRAFT)
			->count();

	}

	/**
	 * La forme SQL de `Subscription::isEngaged()`, pour les lectures « par date » qui filtrent en
	 * base plutôt que sur une collection déjà lue.
	 *
	 * ⚠️ `new SubscriptionModel()` et non `Subscription::model()`, alors que les citants d'aujourd'hui
	 * vivent tous dans un autre Lib : un helper public ne connaît pas ses citants, et le premier qui
	 * s'écrira dans ce fichier consommerait le singleton que sa propre requête est en train
	 * d'employer. Le symptôme ne lève pas, il rend zéro. Même raison et même forme que
	 * `\structure\StructureLib::getInstalledSql()`.
	 *
	 * ⚠️ `select('id')` : `getSql()` part de `resetSelection()`, `buildSelect()` rend `NULL` sur une
	 * sélection vide, et `whereBuild()` retombe alors sur `(0)` pour un `IN`. Là encore rien ne lève,
	 * et la lecture rend zéro ligne en silence.
	 */
	public static function getEngagedIdsSql(): \Sql {

		return new SubscriptionModel()
			->select('id')
			->whereStatus('!=', Subscription::DRAFT)
			->getSql();

	}

	/**
	 * Les formules que les engagements de ce contrat désignent, en identifiants de **produit** :
	 * `amapSubscription.product` désigne le produit, la ligne de contrat n'étant qu'un prix et un
	 * nombre posés dessus.
	 *
	 * R-13 et B-10 : ce qui a été signé est figé. Le brouillon est le seul état écarté, parce qu'il
	 * n'engage personne et se refait ; une souscription résiliée ou arrivée au terme est un fait, et
	 * elle doit encore pouvoir dire ce qu'elle portait.
	 *
	 * Une commande par date n'a pas de formule : ce qu'elle a signé est dans ses cases, et ses produits
	 * s'y lisent.
	 *
	 * L'index `(contract, status)` de `amapSubscription` est posé pour cette requête.
	 */
	public static function getEngagedProductIdsByContract(Contract $eContract): array {

		$productsFormula = Subscription::model()
			->select('product')
			->whereContract($eContract)
			->whereStatus('!=', Subscription::DRAFT)
			->whereProduct('!=', NULL)
			->getColumn('product')
			->getIds();

		$productsGrid = SubscriptionDistributionProduct::model()
			->select('product')
			->whereSubscriptionDistribution('IN', SubscriptionDistribution::model()
				->select('id')
				->whereSubscription('IN', Subscription::model()
					->select('id')
					->whereContract($eContract)
					->whereStatus('!=', Subscription::DRAFT)
					->getSql('t'))
				->getSql())
			->getColumn('product')
			->getIds();

		return array_values(array_unique([...$productsFormula, ...$productsGrid]));

	}

	/**
	 * Les souscriptions que portent ces lignes de vente, avec le nom de leur contrat et ce qu'il faut
	 * pour bâtir le lien vers la souscription des deux côtés : le producteur de l'AMAP pour la fiche
	 * vente, l'AMAP pour la commande de l'adhérent. Indexées par identifiant, la ligne retrouvant la
	 * sienne par `Item.subscription`.
	 *
	 * Deux tables de la base commune, `amap` n'étant pas un package de structure : la vente peut donc
	 * citer ses souscriptions sans traverser de base.
	 */
	public static function getByItems(\Collection $cItem): \Collection {

		$subscriptions = [];

		foreach($cItem as $eItem) {
			if($eItem['subscription']->notEmpty()) {
				$subscriptions[] = $eItem['subscription']['id'];
			}
		}

		if($subscriptions === []) {
			return new \Collection();
		}

		return Subscription::model()
			->select([
				'id',
				'contract' => ['name', 'producer' => ['amap']]
			])
			->whereId('IN', array_unique($subscriptions))
			->getCollection(NULL, NULL, 'id');

	}

	/**
	 * Mes souscriptions dans ce collectif, celles que je porte et celles où l'on m'a désigné second
	 * adhérent (R-23).
	 *
	 * ⚠️ Deux requêtes et non une jointure : `amapSubscription` ne porte pas le collectif, et c'est
	 * le contrat qui le borne. La liste des contrats se lit d'abord, la souscription s'y filtre
	 * ensuite. Un `IN` vide rend `(0)`, donc aucune ligne, ce qui est la bonne réponse pour un
	 * collectif sans contrat.
	 */
	public static function getByAmapAndCustomer(\structure\Structure $eStructureAmap, \selling\Customer $eCustomer): \Collection {

		$eStructureAmap->expects(['id']);

		$cProducer = ProducerLib::getDeliveringByAmap($eStructureAmap);

		if($cProducer->empty()) {
			return new \Collection();
		}

		$cContract = Contract::model()
			->select(Contract::getSelection())
			->whereProducer('IN', $cProducer)
			->getCollection(NULL, NULL, 'id');

		if($cContract->empty()) {
			return new \Collection();
		}

		$cSubscription = Subscription::model()
			->select(Subscription::getSelection() + [
				'distributionsTaken' => self::getDistributionsTakenSql()
			])
			->whereContract('IN', $cContract)
			->or(
				fn() => $this->whereCustomer($eCustomer),
				fn() => $this->whereCustomerSecond($eCustomer)
			)
			->sort(['startAt' => SORT_DESC, 'id' => SORT_DESC])
			->getCollection(NULL, NULL, 'id');

		foreach($cSubscription as $eSubscription) {
			$eSubscription['contract'] = $cContract[$eSubscription['contract']['id']];
		}

		return self::withoutChangeDrafts(self::withoutDraftsArchived($cSubscription, $cProducer));

	}

	/**
	 * Le jour où l'adhérent a accepté la charte pour la dernière fois, en signant une souscription en titulaire ou en
	 * second adhérent d'un partage, NULL s'il ne l'a jamais acceptée. Une souscription résiliée depuis garde
	 * l'acceptation donnée à sa signature, comme pour la tuile Adhésion du tableau de bord. La fiche est celle d'une
	 * AMAP, qui borne la lecture.
	 */
	public static function getCharterAcceptedAt(\selling\Customer $eCustomer): ?string {

		$eSubscription = Subscription::model()
			->select(['signedAt'])
			->or(
				fn() => $this->whereCustomer($eCustomer),
				fn() => $this->whereCustomerSecond($eCustomer)
			)
			->whereAcceptCharter(TRUE)
			->whereSignedAt('!=', NULL)
			->sort(['signedAt' => SORT_DESC])
			->get();

		return $eSubscription->empty() ? NULL : $eSubscription['signedAt'];

	}

	/**
	 * Les engagements de cet adhérent dans ce collectif, pour son accueil : les dates qu'il parcourt,
	 * passées comprises, et la carte de ses contrats, qui ne garde que ceux qui courent encore
	 * (`isRunning()`, dont `endAt` et `distributionsTaken` sont lus ici). Une résiliée en est : les
	 * dates qu'elle garde sont dues, et celles qu'elle a sorties n'ont plus de ligne.
	 *
	 * ⚠️ Deux requêtes et non une jointure, comme `getByAmapAndCustomer()` : `amapSubscription` ne
	 * porte pas le collectif, c'est le contrat qui le borne. Un `IN` vide rend `(0)`, donc zéro, ce
	 * qui est la bonne réponse pour un collectif sans contrat.
	 *
	 * La sélection s'arrête à ce que la carte écrit : les contrats déjà lus se reposent sur chaque
	 * souscription plutôt qu'une quatrième requête n'aille rechercher leur nom, et `getSelection()`
	 * des deux côtés paierait une dizaine de requêtes pour des propriétés que personne n'affiche.
	 *
	 * L'index par `id` n'est pas cosmétique : `SubscriptionDistributionLib::fillSubscriptionsNextDistribution()`
	 * retrouve ses souscriptions par cette clé.
	 */
	public static function getRunningByAmapAndCustomer(\structure\Structure $eStructureAmap, \selling\Customer $eCustomer): \Collection {

		$eStructureAmap->expects(['id']);

		$cProducer = ProducerLib::getDeliveringByAmap($eStructureAmap);

		if($cProducer->empty()) {
			return new \Collection();
		}

		$cContract = Contract::model()
			->select(['id', 'name', 'producer'])
			->whereProducer('IN', $cProducer)
			->getCollection(NULL, NULL, 'id');

		if($cContract->empty()) {
			return new \Collection();
		}

		$cSubscription = Subscription::model()
			->select([
				'id', 'status', 'endAt', 'contract', 'shopPoint', 'remindPayment',
				'distributionsTaken' => self::getDistributionsTakenSql()
			])
			->whereContract('IN', $cContract)
			->whereStatus('IN', [Subscription::DRAFT, Subscription::SIGNED, Subscription::CANCELED])
			// Une reprise déclinée garde son brouillon pour le suivi des re-souscriptions, et ses dates
			// ne sont pas celles de l'adhérent.
			->whereDeclinedAt(NULL)
			->or(
				fn() => $this->whereCustomer($eCustomer),
				fn() => $this->whereCustomerSecond($eCustomer)
			)
			->getCollection(NULL, NULL, 'id');

		foreach($cSubscription as $eSubscription) {
			$eSubscription['contract'] = $cContract[$eSubscription['contract']['id']];
		}

		return self::withoutChangeDrafts(self::withoutDraftsArchived($cSubscription, $cProducer));

	}

	/**
	 * Sans les brouillons chez un producteur retiré de l'AMAP : il livre encore ce qui est signé chez
	 * lui (`ProducerLib::getDeliveringByAmap()`), mais aucun contrat ne s'y souscrit plus, donc un
	 * brouillon n'y aboutirait pas.
	 */
	private static function withoutDraftsArchived(\Collection $cSubscription, \Collection $cProducer): \Collection {

		return $cSubscription->find(fn(Subscription $eSubscription) => (
			$eSubscription->isEngaged() or
			$cProducer[$eSubscription['contract']['producer']['id']]['status'] === Producer::ACTIVE
		));

	}

	/**
	 * Sans les brouillons nés d'un changement de formule accepté : la fiche de l'ancienne souscription
	 * dit l'accord et mène à leur signature (`SubscriptionRequestUi::getAccepted()`), et l'adhérent ne
	 * compte pas deux contrats chez le même producteur pour une seule saison.
	 */
	private static function withoutChangeDrafts(\Collection $cSubscription): \Collection {

		$subscriptions = SubscriptionRequestLib::getSubscriptionsNewAccepted($cSubscription);

		if($subscriptions === []) {
			return $cSubscription;
		}

		return $cSubscription->find(fn(Subscription $eSubscription) => in_array($eSubscription['id'], $subscriptions, TRUE) === FALSE);

	}

	/**
	 * Les souscriptions qui courent dans ce collectif, au sens de la colonne Contrats de la liste du
	 * bureau, que son jeton « Sans contrat en cours » lit aussi (`CustomerLib::countWithout()`) : la
	 * même règle pour la colonne et pour le jeton, sans quoi un adhérent que la colonne dit sans
	 * contrat manquerait au jeton.
	 *
	 * Courir se décide comme dans `isRunning()`, ici en SQL : ni fini par la date, ni par le statut.
	 * Une souscription signée reste signée après sa dernière distribution, et l'adhérent qui reconduit
	 * compterait deux contrats. Une résiliée court tant qu'elle garde une date. Le brouillon n'engage
	 * personne (CL-37) et n'en est pas. Le contrat est celui d'un producteur qui livre encore le
	 * collectif (`ProducerLib::getDeliveringSql()`), dont la ligne ne porte pas le collectif.
	 *
	 * `$subscription` est la colonne de la souscription dans la requête qui la pose, comme pour
	 * `getDistributionsTakenSql()`.
	 */
	public static function whereRunning(SubscriptionModel $mSubscription, \structure\Structure $eStructureAmap, string $subscription = 'm1.id'): SubscriptionModel {

		return $mSubscription
			->whereContract('IN', new ContractModel()
				->select('id')
				->whereProducer('IN', new ProducerModel()
					->select('id')
					->whereAmap($eStructureAmap)
					->where(ProducerLib::getDeliveringSql('v1'))
					->getSql('v'))
				->getSql('u'))
			->whereStatus('IN', [Subscription::SIGNED, Subscription::CANCELED])
			->or(
				fn() => $this->whereStatus('!=', Subscription::CANCELED),
				fn() => $this->where(SubscriptionLib::getDistributionsTakenSql($subscription))
			)
			->whereEndAt('>=', \Clock::date());

	}

	/**
	 * Les engagements qui courent encore pour ces adhérents dans ce collectif (`whereRunning()`),
	 * porteurs comme seconds adhérents, pour la liste du bureau : une lecture pour toute la page, et
	 * non une par ligne. Le contrat descend jusqu'au producteur qui le tient, dont la liste montre le
	 * logo.
	 */
	public static function getRunningByAmapAndCustomers(\structure\Structure $eStructureAmap, \Collection $cCustomer): \Collection {

		$eStructureAmap->expects(['id']);

		if($cCustomer->empty()) {
			return new \Collection();
		}

		return self::whereRunning(Subscription::model(), $eStructureAmap)
			->select([
				'id', 'status', 'customer', 'customerSecond',
				'contract' => ['producer' => ['producer' => ['name', 'logo', 'defaultLogo']]]
			])
			->or(
				fn() => $this->whereCustomer('IN', $cCustomer),
				fn() => $this->whereCustomerSecond('IN', $cCustomer)
			)
			->getCollection(NULL, NULL, 'id');

	}

	/**
	 * Les souscriptions signées qui courent chez ce producteur, celles que son retrait de l'AMAP garde
	 * ou annule (`ProducerLib::prepareArchive()`), rangées par adhérent puis par contrat. Une
	 * souscription qu'un changement signé a remplacée en est écartée : la nouvelle porte seule la suite
	 * du contrat, comme au retrait d'un adhérent (`CustomerLib::prepareRetire()`).
	 */
	public static function getRunningByProducer(Producer $eProducer): \Collection {

		$cContract = Contract::model()
			->select(Contract::getSelection())
			->whereProducer($eProducer)
			->getCollection(NULL, NULL, 'id');

		if($cContract->empty()) {
			return new \Collection();
		}

		$cSubscription = self::selectRunningByProducer($eProducer)
			->select(Subscription::getSelection() + [
				'distributionsTaken' => self::getDistributionsTakenSql()
			])
			->getCollection(NULL, NULL, 'id');

		foreach($cSubscription as $eSubscription) {
			$eSubscription['contract'] = $cContract[$eSubscription['contract']['id']];
		}

		$collator = \L::getCollator(TRUE);

		return $cSubscription->sort(fn(Subscription $e1, Subscription $e2) => (
			$collator->compare($e1['customer']->getName(), $e2['customer']->getName()) ?:
			$collator->compare($e1['contract']['name'], $e2['contract']['name'])
		));

	}

	/**
	 * Le nombre des souscriptions de `getRunningByProducer()`, en une requête : le panneau de sortie de
	 * la ferme ne dit que combien elle en livre encore.
	 */
	public static function countRunningByProducer(Producer $eProducer): int {

		return self::selectRunningByProducer($eProducer)->count();

	}

	/**
	 * Les identifiants des rattachements qui ont déjà vu une souscription signée sur l'un de leurs
	 * contrats, archivés compris, en une lecture pour toute la liste. `signedAt` n'est jamais remis à
	 * vide : une souscription résiliée après sa signature compte encore, et la réponse ne revient
	 * jamais en arrière (la mise en route du producteur, `StartLib::fillByProducers()`).
	 *
	 * @return int[]
	 */
	public static function getSignedProducers(\Collection $cProducer): array {

		if($cProducer->empty()) {
			return [];
		}

		return Subscription::model()
			->join(Contract::model(), 'm1.contract = m2.id')
			->where('m2.producer', 'IN', $cProducer)
			->where('m1.signedAt IS NOT NULL')
			->group(new \Sql('m2.producer'))
			->getColumn(new \Sql('m2.producer', 'int'));

	}

	/**
	 * Les souscriptions qu'un adhérent a pu tenir chez ce producteur, hors brouillons des deux côtés :
	 * un brouillon n'a jamais eu de vente. L'onglet Règlements (`SubscriptionPaymentLib::getModesByProducer()`)
	 * et la feuille de distribution (`SaleLib::fillSheetSales()`) partent de cette population, pour que
	 * la feuille qu'un rang désigne lise les ventes des mêmes souscriptions que ce rang.
	 */
	public static function selectByProducer(Producer $eProducer): SubscriptionModel {

		return Subscription::model()
			->whereContract('IN', new ContractModel()
				->select('id')
				->whereProducer($eProducer)
				->whereStatus('!=', Contract::DRAFT)
				->getSql())
			->whereStatus('!=', Subscription::DRAFT);

	}

	private static function selectRunningByProducer(Producer $eProducer): SubscriptionModel {

		return Subscription::model()
			->whereContract('IN', new ContractModel()
				->select('id')
				->whereProducer($eProducer)
				->getSql())
			->whereStatus(Subscription::SIGNED)
			->whereEndAt('>=', \Clock::date())
			->where('NOT '.SubscriptionRequestLib::getReplacedSql());

	}

	/**
	 * Ce que le retrait d'un adhérent ou d'un producteur montre et écrit pour chaque souscription signée
	 * qui court : son compte au jour du retrait (`delivered`, `deliveredAmount`, `upcoming`),
	 * l'annulation qu'elle demanderait (`eSubscriptionRequestCancel`) et son choix (`leave`), « garder »
	 * tant que le formulaire n'en dit rien.
	 */
	public static function prepareLeave(\Collection $cSubscription): void {

		$today = \Clock::date();

		self::fillContractProducts($cSubscription);
		SubscriptionDistributionLib::fillAmountsBySubscriptions($cSubscription);
		SubscriptionDistributionLib::fillDeliveredBySubscriptions($cSubscription);

		// Tout se lit pour toutes les souscriptions à la fois : un producteur en porte une centaine, et
		// le panneau de son retrait les prépare toutes. Les termes de vente parcourent tous les
		// engagements de chaque producteur sur les dates, qu'aucune souscription ne change.
		$ccSubscriptionDistribution = SubscriptionDistributionLib::getBySubscriptions($cSubscription);
		SubscriptionDistributionLib::fillInContractBySubscriptions($cSubscription, $ccSubscriptionDistribution);

		$cProducer = new \Collection();
		$cDistribution = new \Collection();

		foreach($cSubscription as $eSubscription) {

			$eProducer = $eSubscription['contract']['producer'];
			$cProducer[$eProducer['id']] = $eProducer;

			foreach($ccSubscriptionDistribution[$eSubscription['id']] as $eSubscriptionDistribution) {

				$eDistribution = $eSubscriptionDistribution['distribution'];

				if($eDistribution['shopDate']['deliveryDate'] > $today) {
					$cDistribution[$eDistribution['id']] = $eDistribution;
				}

			}

		}

		// Les termes posent les points sur la date de boutique de chaque distribution, et les lignes
		// d'une même date, lues par une seule requête, partagent cette date de boutique (`getSeveral()`,
		// `framework/core/Module.php`) : l'annulation de chaque souscription les trouve sur la sienne
		// (`SubscriptionRequestLib::getOpen()`).
		$saleTerms = $cDistribution->empty() ? [] : SubscriptionDistributionLib::getSaleTerms($cProducer, $cDistribution);

		$subscriptionRequests = SubscriptionRequestLib::getNewCancelBySubscriptions($cSubscription, $ccSubscriptionDistribution, $saleTerms);

		foreach($cSubscription as $eSubscription) {

			$cSubscriptionDistribution = $ccSubscriptionDistribution[$eSubscription['id']];

			$counts = SubscriptionDistributionLib::countKeptByDeliveryDate(
				$eSubscription,
				$cSubscriptionDistribution->find(fn(SubscriptionDistribution $eSubscriptionDistribution) => $eSubscriptionDistribution['inContract'])
			);

			$eSubscription['upcoming'] = match($eSubscription['contract']['profile']) {
				Contract::SEASON_BASKET => $counts['upcomingBaskets'],
				Contract::ORDER_BY_DATE => $counts['upcoming']
			};

			$eSubscription['eSubscriptionRequestCancel'] = $subscriptionRequests[$eSubscription['id']];
			$eSubscription['leave'] = CustomerLib::LEAVE_KEEP;

		}

	}

	/**
	 * Ce que la colonne Contrats de la liste écrit pour chaque adhérent : les producteurs dont il tient un
	 * contrat, une seule fois chacun et dans l'ordre de leur nom, et combien de contrats il tient.
	 * Un adhérent second d'une souscription la tient autant que son porteur.
	 *
	 * Les souscriptions sont celles de `getRunningByAmapAndCustomers()`, sans brouillon : celui-ci
	 * n'engage personne (CL-37), et son producteur aurait un logo sans contrat.
	 */
	public static function fillRunningForCustomers(\Collection $cCustomer, \Collection $cSubscription): void {

		$customers = [];
		$contracts = [];

		foreach($cCustomer as $eCustomer) {
			$eCustomer['cProducer'] = new \Collection();
			$customers[$eCustomer['id']] = $eCustomer;
			$contracts[$eCustomer['id']] = [];
		}

		foreach($cSubscription as $eSubscription) {

			// Le second adhérent d'une souscription n'est pas toujours sur la même page que son porteur.
			foreach([$eSubscription['customer'], $eSubscription['customerSecond']] as $eCustomerSubscription) {

				if(
					$eCustomerSubscription->empty() or
					array_key_exists($eCustomerSubscription['id'], $customers) === FALSE
				) {
					continue;
				}

				$eProducer = $eSubscription['contract']['producer'];

				$customers[$eCustomerSubscription['id']]['cProducer'][$eProducer['id']] = $eProducer;
				$contracts[$eCustomerSubscription['id']][$eSubscription['contract']['id']] = TRUE;

			}

		}

		foreach($cCustomer as $eCustomer) {
			$eCustomer['cProducer']->sort(['producer' => ['name']], natural: TRUE);
			$eCustomer['contracts'] = count($contracts[$eCustomer['id']]);
		}

	}

	/**
	 * Le minimum de distributions qu'une commande par date doit commander : celui du contrat, borné
	 * par ce qui reste à prendre, sans prorata ni arrondi (porte du 2026-09-22). Une saison de paniers
	 * se règle en absences (`getDistributionsKeptMin()`, `getDistributionsKeptMax()`).
	 *
	 * `NULL` quand le contrat n'impose rien : `distributionsMin` nullable veut dire « pas de
	 * minimum » et non « un seuil à zéro », donc il n'y a rien à calculer et rien à refuser.
	 *
	 * ⚠️ Le second terme n'est pas une prudence, c'est la moitié de la règle : un contrat qui demande
	 * 20 distributions n'en demande que 6 à qui souscrit quand il en reste 6. Sans lui, un adhérent
	 * tardif ne pourrait **jamais** souscrire, le formulaire refusant une liste impossible à remplir.
	 */
	public static function getDistributionsMin(Contract $eContract, \Collection $cDistributionRemaining): ?int {

		$eContract->expects(['profile', 'distributionsMin']);

		if($eContract['profile'] !== Contract::ORDER_BY_DATE or $eContract['distributionsMin'] === NULL) {
			return NULL;
		}

		return min($eContract['distributionsMin'], $cDistributionRemaining->count());

	}

	/**
	 * Le nombre de distributions qu'une souscription doit retenir pour valoir engagement : au moins
	 * une, et sur une saison de paniers ce qui reste moins le maximum d'absences, qui vaut entier sur
	 * les distributions qui restent à une entrée en cours de contrat (décidé le 2026-11-25).
	 *
	 * Le plancher d'une distribution est une règle de l'engagement et non du contrat : souscrire,
	 * c'est retenir une date, et un contrat qui ne limite pas les absences ne dit pas qu'aucune ne
	 * suffit. Il couvre aussi le cas où il ne reste plus rien à prendre.
	 */
	public static function getDistributionsKeptMin(Contract $eContract, \Collection $cDistributionRemaining): int {

		$eContract->expects(['profile', 'absencesMax']);

		$minimum = match($eContract['profile']) {
			Contract::SEASON_BASKET => ($eContract['absencesMax'] === NULL) ? NULL : $cDistributionRemaining->count() - $eContract['absencesMax'],
			Contract::ORDER_BY_DATE => self::getDistributionsMin($eContract, $cDistributionRemaining)
		};

		return max(1, $minimum ?? 1);

	}

	/**
	 * Le nombre de distributions qu'une souscription d'une saison de paniers retient au plus : ce qui
	 * reste moins le minimum d'absences, dont les distributions passées avant son entrée
	 * (`getAbsencesBefore()`) couvrent déjà une part (décidé le 2026-11-25). Tout ce qui reste sans
	 * minimum, et sur une commande par date.
	 *
	 * Jamais sous `getDistributionsKeptMin()` : un minimum qui couvre toutes les distributions, après
	 * qu'une a été annulée, laisse souscrire une date, et la signature le pèse par cette même méthode
	 * (`getKeptAboveAbsencesMin()`), sans quoi le formulaire mènerait à une signature refusée.
	 *
	 * Le montant annoncé est compté sur ce nombre (`ContractProductLib::fillAmounts()`), comme l'aide
	 * de l'onglet Paramètres et la contradiction de `ContractLib::getConflicts()`, côté contrat, sans
	 * distribution passée.
	 */
	public static function getDistributionsKeptMax(Contract $eContract, \Collection $cDistributionRemaining, int $absencesBefore): int {

		$eContract->expects(['profile', 'absencesMin']);

		$remaining = $cDistributionRemaining->count();

		if($eContract['profile'] !== Contract::SEASON_BASKET or $eContract['absencesMin'] === NULL) {
			return $remaining;
		}

		return max(self::getDistributionsKeptMin($eContract, $cDistributionRemaining), $remaining - max(0, $eContract['absencesMin'] - $absencesBefore));

	}

	/**
	 * Les dates qu'une souscription neuve retient d'office : toutes, ou les premières jusqu'au maximum
	 * que le minimum d'absences laisse (`getDistributionsKeptMax()`).
	 *
	 * Les premières et non d'autres, parce que c'est l'ordre du calendrier dans lequel l'adhérent
	 * lit la grille : il échange ensuite une date contre une autre, et le montant annoncé à
	 * l'ouverture est déjà celui qu'il signera.
	 */
	public static function getKeptDefault(Contract $eContract, \Collection $cDistributionRemaining, int $absencesBefore): \Collection {

		$maximum = self::getDistributionsKeptMax($eContract, $cDistributionRemaining, $absencesBefore);

		if($maximum >= $cDistributionRemaining->count()) {
			return $cDistributionRemaining;
		}

		return $cDistributionRemaining->slice(0, $maximum, preserveKeys: TRUE);

	}

	/**
	 * Ce que le compteur de « Mes distributions » montre au premier rendu (`SubscriptionUi::getDatesCounter()`),
	 * pour `$kept` dates retenues sur les `$total` que la grille propose. `subscription.js` refait ensuite
	 * les mêmes décisions à chaque date cochée ou décochée, sur les attributs que le rendu lui laisse.
	 *
	 * Une date décochée compte comme une absence : seule une saison de paniers rend ce compteur. Les deux
	 * bornes sont celles que l'envoi pèse, le plancher de `prepareKept()`, une date au moins même sans
	 * minimum de contrat, et le plafond `$maximum`.
	 *
	 * - `allowed` : les absences que le plancher laisse décocher, NULL sans maximum d'absences ;
	 * - `absences` : le chiffre des absences se montre, faux quand le plancher retient tout ;
	 * - `refused` : le chiffre qui porte le refus, `absent` ou `kept`, NULL dans les bornes ;
	 * - `later` : l'adhérent lit qu'il posera ses absences plus tard, s'il les pose lui-même
	 *   (`Producer::absenceBy`) et qu'une date au moins le laisse encore faire après son délai de
	 *   prévenance (`$absenceOpen`), comme `SubscriptionDistribution::canAbsent()` en décidera. Celui qui
	 *   inscrit ne la lit pas, elle parle à l'adhérent ;
	 * - `laterShown` : la phrase est visible, ni tant que le nombre de dates est refusé, l'absence en
	 *   trop ou qui manque se jouant maintenant, ni quand plus aucune absence ne reste.
	 */
	public static function getDatesCounter(Contract $eContract, int $kept, int $total, ?int $minimum, int $minimumKept, ?int $maximum, bool $forOther, bool $absenceOpen): array {

		$eContract->expects(['producer' => ['absenceBy']]);

		$absent = $total - $kept;

		$under = ($kept < $minimumKept);
		$over = ($maximum !== NULL and $kept > $maximum);

		// `$minimum` n'est posé que sous un maximum d'absences, et vaut alors le plancher.
		$allowed = ($minimum === NULL) ? NULL : $total - $minimumKept;
		$absences = ($allowed === NULL or $allowed > 0);

		$refused = NULL;

		if($under or $over) {
			$refused = $absences ? 'absent' : 'kept';
		}

		$later = (
			$forOther === FALSE and
			$absences and
			$absenceOpen and
			$eContract['producer']['absenceBy']->value(Producer::CUSTOMER)
		);

		return [
			'kept' => $kept,
			'total' => $total,
			'absent' => $absent,
			'allowed' => $allowed,
			'absences' => $absences,
			'under' => max(0, $minimumKept - $kept),
			'over' => ($maximum === NULL) ? NULL : max(0, $kept - $maximum),
			'refused' => $refused,
			'later' => $later,
			'laterShown' => ($later and $refused === NULL and ($allowed === NULL or $absent < $allowed))
		];

	}

	/**
	 * Les distributions du contrat d'avant l'entrée d'une souscription, qu'elle n'a pas pu retenir :
	 * elles comptent comme des absences pour atteindre le minimum, jamais pour le maximum (décidé le
	 * 2026-11-25). Seules celles d'avant `startAt` : les dates d'après `endAt` ne sont pas passées.
	 */
	public static function getAbsencesBefore(Subscription $e): int {

		$e->expects(['startAt', 'cDistributionContract']);

		return $e['cDistributionContract']->find(fn(Distribution $eDistribution) => ($eDistribution['shopDate']['deliveryDate'] < $e['startAt']))->count();

	}

	/**
	 * Les deux nombres qu'une souscription d'une saison de paniers fige en signant : les dates de sa
	 * période qu'elle ne retient pas (`absencesSigned`), et les distributions d'avant son entrée
	 * (`absencesBefore`). Les absences qu'elle pose ensuite complètent le premier
	 * (`getAbsencesAllowed()`), et le minimum d'absences d'un contrat se juge sur la somme des deux
	 * (`countBelowAbsencesMin()`).
	 *
	 * Figés plutôt que relus sur le calendrier du jour : une date ajoutée au contrat après la signature
	 * n'entre pas dans la souscription, et recomptée elle deviendrait une absence de l'adhérent.
	 * Une différence d'ensembles et non de cardinaux, qui ne peut pas devenir négative. Une commande par
	 * date n'a pas d'absence, et les garde vides.
	 *
	 * @param int[] $distributionsKept les distributions que la souscription retient en signant
	 */
	public static function prepareAbsences(Subscription $e, array $distributionsKept): void {

		$e->expects(['contract' => ['profile']]);

		if($e['contract']['profile'] !== Contract::SEASON_BASKET) {
			$e['absencesSigned'] = NULL;
			$e['absencesBefore'] = NULL;
			return;
		}

		$e['absencesSigned'] = self::getRemaining($e)->find(fn(Distribution $eDistribution) => in_array($eDistribution['id'], $distributionsKept, TRUE) === FALSE)->count();
		$e['absencesBefore'] = self::getAbsencesBefore($e);

	}

	/**
	 * Les deux nombres de la souscription qu'un changement de formule ouvre à `$dateFirst`, depuis ceux
	 * de l'ancienne : elle reprend les dates de l'ancienne, donc ce que celle-ci n'avait pas retenu
	 * reste une absence et son entrée reste la même. Les absences posées sur l'ancienne avant
	 * `$dateFirst` s'y ajoutent, la nouvelle n'ayant pas leurs lignes
	 * (`SubscriptionDistributionLib::deleteBeforeBySubscription()`) ; celles d'après lui sont recopiées en
	 * lignes (`SubscriptionDistributionLib::synchronizeAbsent()`), et compteraient sinon deux fois.
	 */
	public static function prepareAbsencesChanged(Subscription $eSubscriptionNew, Subscription $eSubscriptionFrom, \Collection $cSubscriptionDistributionFrom, string $dateFirst): void {

		$eSubscriptionFrom->expects(['absencesSigned', 'absencesBefore']);

		if($eSubscriptionFrom['absencesSigned'] === NULL) {
			$eSubscriptionNew['absencesSigned'] = NULL;
			$eSubscriptionNew['absencesBefore'] = NULL;
			return;
		}

		$absentBefore = $cSubscriptionDistributionFrom->find(fn(SubscriptionDistribution $eSubscriptionDistribution) => (
			$eSubscriptionDistribution['status'] === SubscriptionDistribution::ABSENT and
			$eSubscriptionDistribution['distribution']['shopDate']['deliveryDate'] < $dateFirst
		))->count();

		$eSubscriptionNew['absencesSigned'] = $eSubscriptionFrom['absencesSigned'] + $absentBefore;
		$eSubscriptionNew['absencesBefore'] = $eSubscriptionFrom['absencesBefore'];

	}

	/**
	 * Les souscriptions signées de ce contrat qui comptent moins d'absences que `$absencesMin`, que
	 * `Contract::absencesMin.locked` refuse et que son message compte. Leurs absences sont ce qu'elles
	 * n'ont pas retenu en signant et les distributions d'avant leur entrée (`prepareAbsences()`). Une
	 * souscription résiliée ne compte pas : elle ne choisit plus ses dates.
	 *
	 * Une signée sans ses nombres compte zéro absence : elle bloque un minimum relevé au lieu de le
	 * laisser passer sans avoir été pesée.
	 */
	public static function countBelowAbsencesMin(Contract $eContract, int $absencesMin): int {

		$cSubscription = Subscription::model()
			->select(['absencesSigned', 'absencesBefore'])
			->whereContract($eContract)
			->whereStatus(Subscription::SIGNED)
			->getCollection();

		return $cSubscription->find(fn(Subscription $eSubscription) => ((int)$eSubscription['absencesSigned'] + (int)$eSubscription['absencesBefore'] < $absencesMin))->count();

	}

	/**
	 * Combien d'absences une souscription peut poser : sur une saison de paniers, le maximum du contrat
	 * moins les dates qu'elle n'a pas retenues en signant (`absencesSigned`), jamais plus que ses dates,
	 * `NULL` quand le contrat ne les limite pas. Une souscription sans ce nombre n'en pose aucune :
	 * `NULL` voudrait dire « sans limite », et une signée qui l'aurait perdu ouvrirait toutes ses dates.
	 * Le plafond tient une souscription entrée en cours de saison, ou un contrat dont une distribution
	 * a été annulée, sous un maximum fixé sur la période entière.
	 *
	 * Une commande par date garde son minimum de distributions, plafonné par le total pour ne pas
	 * creuser un nombre négatif.
	 */
	public static function getAbsencesAllowed(Contract $eContract, ?int $absencesSigned, int $distributionsTotal): ?int {

		$eContract->expects(['profile', 'distributionsMin', 'absencesMax']);

		if($eContract['profile'] === Contract::ORDER_BY_DATE) {
			return ($eContract['distributionsMin'] === NULL) ? NULL : $distributionsTotal - min($eContract['distributionsMin'], $distributionsTotal);
		}

		if($eContract['absencesMax'] === NULL) {
			return NULL;
		}

		if($absencesSigned === NULL) {
			return 0;
		}

		return min($distributionsTotal, max(0, $eContract['absencesMax'] - $absencesSigned));

	}

	/**
	 * Le nombre de dates non retenues que la fiche lit pour compter les absences possibles
	 * (`getAbsencesAllowed()`) : celui que la souscription a figé en signant, et pour un brouillon
	 * celui que `sign()` figerait ce jour, sur les mêmes lignes et la même période. Un brouillon n'a
	 * pas encore ce nombre, et sans lui la fiche disait « aucune absence possible » sous des absences
	 * posées dès la souscription (`prepareAbsent()`).
	 *
	 * Le recalage d'un renouvellement (`getRenewalShift()`) n'est pas rejoué : il dépend de la place
	 * libre que seul le panneau de signature lit, et il ajoute des dates retenues en avançant le
	 * début. Sur un brouillon recalé, la fiche annonce donc au plus autant d'absences possibles que
	 * la signature en permettra, jamais plus.
	 *
	 * `$cSubscriptionDistribution` porte toutes les lignes du brouillon : `prepareAbsences()` borne
	 * le compte à la période signée (`getRemaining()`).
	 */
	public static function getAbsencesSignedShown(Subscription $e, \Collection $cSubscriptionDistribution): ?int {

		$e->expects(['status', 'absencesSigned', 'startAt', 'endAt', 'contract' => ['profile']]);

		if($e['status'] !== Subscription::DRAFT) {
			return $e['absencesSigned'];
		}

		$eSubscriptionSigned = new Subscription([
			'startAt' => self::getSignedFrom($e['startAt']),
			'endAt' => $e['endAt'],
			'contract' => $e['contract'],
			'cDistributionContract' => self::getDistributionsOffered($e['contract'])
		]);

		self::prepareAbsences($eSubscriptionSigned, self::getDistributionsSigned($cSubscriptionDistribution, NULL));

		return $eSubscriptionSigned['absencesSigned'];

	}

	/**
	 * Le nombre d'absences de chaque carte d'une liste, sans requête : le jeu de la souscription est
	 * ce que `SubscriptionDistributionLib::fillSubscriptions()` vient de compter.
	 */
	public static function fillAbsencesAllowed(\Collection $cSubscription): void {

		foreach($cSubscription as $eSubscription) {
			$eSubscription['absencesAllowed'] = self::getAbsencesAllowed($eSubscription['contract'], $eSubscription['absencesSigned'], $eSubscription['kept'] + $eSubscription['absent'] + $eSubscription['deducted']);
		}

	}

	/**
	 * Combien d'absences la souscription peut encore poser : le nombre qu'elle peut poser
	 * (`getAbsencesAllowed()`) moins celles déjà posées, et `NULL` quand le contrat ne les limite pas.
	 * `$counts` est le compte par statut de `SubscriptionDistributionLib::countBySubscription()`.
	 */
	public static function getAbsencesLeft(Subscription $eSubscription, array $counts): ?int {

		$absencesAllowed = self::getAbsencesAllowed($eSubscription['contract'], $eSubscription['absencesSigned'], $counts[SubscriptionDistribution::KEPT] + $counts[SubscriptionDistribution::ABSENT] + $counts[SubscriptionDistribution::DEDUCTED]);

		return ($absencesAllowed === NULL) ? NULL : max(0, $absencesAllowed - $counts[SubscriptionDistribution::ABSENT]);

	}

	/**
	 * Le jeu du contrat entier, dont `getRemaining()` rend la part que la période de la souscription
	 * laisse.
	 *
	 * Les deux ne se confondent qu'avant le début de la saison, et l'écran de souscription annonce les
	 * deux : ce sur quoi le contrat engage, et ce qu'il reste à prendre. Les lire au même point
	 * interdit qu'une borne dérive de l'un à l'autre.
	 */
	public static function getDistributionsTotal(Subscription $e): int {

		$e->expects(['cDistributionContract']);

		return $e['cDistributionContract']->count();

	}

	/**
	 * Le jeu du contrat, borné par la période de la souscription.
	 *
	 * ⚠️ `find()` et non `filter()` : `Collection::filter()` mute la collection en place, et celle-ci
	 * est le jeu du contrat, que trois autres lectures de l'écran parcourent ensuite.
	 */
	public static function getRemaining(Subscription $e): \Collection {

		$e->expects(['startAt', 'endAt', 'cDistributionContract']);

		return $e['cDistributionContract']->find(fn(Distribution $eDistribution) => (
			$eDistribution['shopDate']['deliveryDate'] >= $e['startAt'] and
			$eDistribution['shopDate']['deliveryDate'] <= $e['endAt']
		));

	}

	/**
	 * Les dates qu'une souscription neuve peut encore commander : les restantes, moins celles qu'une
	 * commande par date a fermées (`closed`, que `SubscriptionDistributionProductLib::getClosed()`
	 * calcule, et que `SubscriptionDistributionProductLib::prepareBySubscription()` et `$prepareForm`
	 * posent sur la souscription).
	 *
	 * Le minimum d'une souscription neuve se compte sur elles, et l'écran l'annonce sur la même liste :
	 * une date que le formulaire refuse ne peut pas compter dans ce qu'il exige, sans quoi un contrat
	 * qui demande autant de dates qu'il en reste ne se souscrit plus du tout dès la fermeture des
	 * commandes de la première. Une souscription déjà écrite garde sa règle
	 * (`SubscriptionDistributionProductLib::synchronizeBySubscription()`), où une date fermée qu'elle
	 * retient déjà compte toujours.
	 *
	 * Le compteur de l'écran garde le restant pour dénominateur : la date fermée s'y lit avec sa
	 * raison, et le compte dit ce que le contrat porte.
	 */
	public static function getOrderable(Subscription $e, \Collection $cDistributionRemaining): \Collection {

		$e->expects(['contract' => ['profile']]);

		return match($e['contract']['profile']) {
			Contract::SEASON_BASKET => $cDistributionRemaining,
			Contract::ORDER_BY_DATE => $cDistributionRemaining->find(fn(Distribution $eDistribution) => array_key_exists($eDistribution['id'], $e['closed']) === FALSE)
		};

	}

	/**
	 * Les dates que le formulaire a retenues, bornées au jeu du contrat et pesées contre le minimum.
	 *
	 * Le refus est ici et non dans une étape nommée : une étape juge **une valeur**, or le minimum
	 * juge le **cardinal d'une liste**, que `buildIndex()` parcourt une ligne à la fois sans jamais
	 * voir le total. Même forme que la liste vide de `DutyLib`.
	 *
	 * Le minimum pesé est celui de `getDistributionsKeptMin()` et non celui du contrat : une grille
	 * entièrement décochée traversait sans refus dès que le contrat ne posait pas de minimum, et
	 * écrivait un brouillon qui ne retenait aucune date.
	 *
	 * Une commande par date ne coche pas ses dates, elle les remplit : une date est retenue dès
	 * qu'elle commande un produit (`SubscriptionDistributionProductLib::prepareBySubscription()`), et
	 * le minimum se pèse ici de la même façon, une grille vide tombant sur `dates.minimum`, sur les
	 * seules dates qu'elle peut encore commander (`getOrderable()`).
	 *
	 * Le maximum, lui, est une étape nommée (`Subscription::kept.maximum`), que `build()` joue sur la
	 * liste postée entière : ce qui se prépare ici est seulement le nombre qu'elle pèse, compté sur les
	 * mêmes dates que le minimum pour que les deux bornes se rejoignent.
	 *
	 * `$copied` dit que les dates sont recopiées d'une souscription signée (`getNewForChange()`) : ni
	 * le minimum ni le maximum du contrat ne les pèsent, parce qu'elles l'ont été à la signature et
	 * qu'aucun écran du changement ne permet d'en cocher ou d'en décocher une. Un minimum compté sur
	 * le restant du contrat refuserait sinon tout changement d'une souscription qui n'a pas pris
	 * toutes ses dates. Reste le plancher d'une date, sans lequel le brouillon ne retiendrait rien.
	 */
	public static function prepareKept(Subscription $e, array $input, bool $copied = FALSE): void {

		$e->expects(['contract' => ['profile']]);

		$cDistributionRemaining = self::getRemaining($e);

		$cDistributionKept = match($e['contract']['profile']) {
			Contract::SEASON_BASKET => self::getKeptByInput($cDistributionRemaining, $input),
			Contract::ORDER_BY_DATE => SubscriptionDistributionProductLib::prepareBySubscription($e, $cDistributionRemaining, $input)
		};

		$cDistributionOrderable = self::getOrderable($e, $cDistributionRemaining);

		if($copied) {
			$minimum = 1;
			$maximum = NULL;
		} else {
			$minimum = self::getDistributionsKeptMin($e['contract'], $cDistributionOrderable);
			$maximum = self::getDistributionsKeptMax($e['contract'], $cDistributionOrderable, self::getAbsencesBefore($e));
		}

		$belowMinimum = ($cDistributionKept->count() < $minimum);

		// Sur un contrat où une date décochée devient une absence, le plancher est ce que le maximum
		// d'absences laisse (`getDistributionsKeptMin()`), et l'écran compte des absences : le refus
		// les compte aussi. Le plancher d'une date garde son refus.
		$absencesMax = $cDistributionOrderable->count() - $minimum;

		if($belowMinimum) {

			if(
				$copied === FALSE and
				$e['contract']->hasAbsencesAtSignature() and
				$absencesMax === $e['contract']['absencesMax']
			) {
				Subscription::fail('kept.absencesMax', [$absencesMax, $minimum - $cDistributionKept->count()], wrapper: 'kept');
			} else {
				Subscription::fail('dates.minimum', [$minimum], wrapper: 'kept');
			}

		}

		$e['cDistributionKept'] = $cDistributionKept;
		$e['keptMax'] = $maximum;

		// Des dates recopiées n'ont rien à décocher : les absences de la souscription d'origine la
		// suivent par ses lignes (`SubscriptionDistributionLib::synchronizeAbsent()`). Sous le plancher,
		// une absence de trop se recoche avant de recevoir un accueil : le refus du plancher suffit.
		if($copied) {
			self::prepareAbsentNone($e);
		} else {
			self::prepareAbsent($e, $cDistributionRemaining, $input, $belowMinimum === FALSE);
		}

	}

	/**
	 * Les absences d'une souscription qui naît sur un contrat où une date décochée en devient une
	 * (`Contract::hasAbsencesAtSignature()`) : les dates restantes que le formulaire n'a pas cochées
	 * (`cDistributionAbsent`), et la distribution qui reçoit la livraison de chacune (`postponedTo`,
	 * indexé par la date quittée, vide tant que rien n'est choisi). Hors de ce régime, aucune.
	 *
	 * L'accueil est l'une des dates cochées, plus tôt ou plus tard, comme celui d'une absence posée
	 * après la signature (`SubscriptionDistribution::acceptHost()`), sans le délai de prévenance : la
	 * signature n'a encore créé aucune vente à prévenir. Deux absences peuvent partager un accueil.
	 *
	 * `$check` refuse un accueil manquant ou hors des dates cochées, sous la ligne de l'absence. Le
	 * chiffrage d'un geste (`prepareAmountsByInput()`) ne refuse rien : l'adhérent n'a peut-être pas
	 * encore choisi, et l'envoi gardera le refus.
	 */
	public static function prepareAbsent(Subscription $e, \Collection $cDistributionRemaining, array $input, bool $check): void {

		$e->expects(['contract' => ['profile', 'absence', 'absencesMax'], 'cDistributionKept']);

		if($e['contract']->hasAbsencesAtSignature() === FALSE) {
			self::prepareAbsentNone($e);
			return;
		}

		$cDistributionKept = $e['cDistributionKept'];

		$cDistributionAbsent = $cDistributionRemaining->find(fn(Distribution $eDistribution) => $cDistributionKept->offsetExists($eDistribution['id']) === FALSE);

		$posted = (array)($input['postponedTo'] ?? []);
		$postponedTo = [];

		foreach($cDistributionAbsent as $eDistribution) {

			$host = (int)($posted[$eDistribution['id']] ?? 0);

			if($host === 0) {

				$postponedTo[$eDistribution['id']] = new Distribution();

				if($check) {
					Subscription::fail('postponedTo.missing', wrapper: 'postponedTo['.$eDistribution['id'].']');
				}

			} else if($cDistributionKept->offsetExists($host) === FALSE) {

				$postponedTo[$eDistribution['id']] = new Distribution();

				if($check) {
					Subscription::fail('postponedTo.host', wrapper: 'postponedTo['.$eDistribution['id'].']');
				}

			} else {
				$postponedTo[$eDistribution['id']] = $cDistributionKept[$host];
			}

		}

		$e['cDistributionAbsent'] = $cDistributionAbsent;
		$e['postponedTo'] = $postponedTo;

	}

	/** Une souscription sans absence à la signature, hors du régime ou sur des dates recopiées. */
	public static function prepareAbsentNone(Subscription $e): void {

		$e['cDistributionAbsent'] = new \Collection();
		$e['postponedTo'] = [];

	}

	/** Les dates restantes que le formulaire d'une saison de paniers a cochées. */
	private static function getKeptByInput(\Collection $cDistributionRemaining, array $input): \Collection {

		$kept = array_map(intval(...), (array)($input['kept'] ?? []));

		return $cDistributionRemaining->find(
			fn(Distribution $eDistribution) => in_array($eDistribution['id'], $kept, TRUE)
		);

	}

	/**
	 * La fiche que ce foyer possède déjà chez ce producteur, relue depuis une souscription
	 * antérieure.
	 *
	 * La souscription porte les deux fiches sur la même ligne, celle du collectif et son miroir : le
	 * couple qu'elle enregistre est le seul lien sûr entre les deux, parce qu'une résolution
	 * précédente l'a établi et qu'il désigne des identifiants, non des personnes. Rapprocher deux
	 * fiches sur leur prénom et leur nom serait une identification par homonymie, et deux adhérents
	 * peuvent les partager.
	 *
	 * La plus ancienne, pour que deux appels rendent la même : le schéma n'interdit pas qu'un foyer
	 * porte plusieurs miroirs, et une résolution qui dépendrait de l'ordre de la base en poserait un
	 * de plus au premier désaccord.
	 */
	public static function getCustomerProducerBySubscription(\selling\Customer $eCustomer, \structure\Structure $eStructureProducer): \selling\Customer {

		return \selling\Customer::model()
			->select(\selling\Customer::getSelection())
			->whereStructure($eStructureProducer)
			->whereId('IN', Subscription::model()->select('customerProducer')->whereCustomer($eCustomer)->getSql())
			->sort(['id' => SORT_ASC])
			->get();

	}

	/**
	 * La fiche que ce foyer possède déjà chez le producteur, ou une fiche vide, sans rien écrire.
	 *
	 * Trois voies, de la plus identifiante à la moins identifiante. Un adhérent qui a un compte ne
	 * se cherche que par lui : c'est la voie que `createCustomerProducer()` emprunte ensuite pour
	 * créer la fiche qui manque, et une fiche trouvée par l'adresse en ferait deux pour un même
	 * compte. La troisième voie existe parce que l'écran d'inscription est précisément celui où le
	 * producteur engage quelqu'un qui n'a ni compte ni adresse : sans elle, chaque engagement de ce
	 * foyer, qui est le cas courant d'une AMAP qui saisit ses adhérents à la main, fabriquait une
	 * fiche de plus chez le producteur, et rien à l'écran ne le disait.
	 *
	 * Un adhérent ajouté depuis les clients du producteur porte sa fiche d'origine
	 * (`CustomerLinkLib::getByCustomerAndProducer()`), lue juste après le compte : elle a été cochée
	 * par le producteur lui-même, alors que l'adresse et la souscription ne font que la supposer. Le
	 * compte reste avant elle, une fiche qui porte le compte de l'adhérent étant la sienne quoi qu'ait
	 * coché le producteur.
	 */
	public static function getCustomerProducer(\selling\Customer $eCustomer, \structure\Structure $eStructureProducer): \selling\Customer {

		$eCustomer->expects(['user', 'email']);

		if($eCustomer['user']->notEmpty()) {

			$eCustomerProducer = \selling\CustomerLib::getByUserOrEmailAndStructure($eCustomer['user'], $eStructureProducer);

			if($eCustomerProducer->notEmpty()) {
				return $eCustomerProducer;
			}

			return CustomerLinkLib::getByCustomerAndProducer($eCustomer, $eStructureProducer);

		}

		$eCustomerProducer = CustomerLinkLib::getByCustomerAndProducer($eCustomer, $eStructureProducer);

		if($eCustomerProducer->notEmpty()) {
			return $eCustomerProducer;
		}

		if($eCustomer['email'] !== NULL) {

			$eCustomerProducer = \selling\CustomerLib::getByEmailAndStructure($eCustomer['email'], $eStructureProducer);

			if($eCustomerProducer->notEmpty()) {
				return $eCustomerProducer;
			}

		}

		return self::getCustomerProducerBySubscription($eCustomer, $eStructureProducer);

	}

	/**
	 * La fiche du même foyer chez le producteur, résolue depuis la fiche du collectif et jamais
	 * depuis un POST : `customerProducer` n'est pas nullable, et I1 en a besoin pleine, sans quoi la
	 * vente engendrée n'a pas de client.
	 *
	 * La résolution ne fait que chercher (`getCustomerProducer()`) et laisse une fiche vide quand
	 * le foyer n'en a pas : la création (`createCustomerProducer()`) attend que `create()` ait jugé
	 * les dates retenues contre les ventes de la fiche trouvée, et un refus ne laisse ainsi aucune
	 * fiche derrière lui.
	 *
	 * Le contrat et la fiche du collectif reviennent pleins sur la souscription : la recherche et la
	 * création lisent l'un et l'autre, et le compte de l'adhérent descend en entier.
	 */
	public static function prepareCustomerProducer(Subscription $e): void {

		$e->expects(['contract', 'customer']);

		// ⚠️ Les deux éléments se relisent et ne se lisent pas sur la souscription : `build()` y pose
		// ce que le cast d'une propriété déléguée fabrique de l'identifiant posté, c'est-à-dire un
		// élément qui ne porte que son `id` (`framework/core/Module.php`). Ce qui suit un `build()` et
		// lit une colonne du contrat ou de la fiche doit donc la relire, l'élément plein que la porte
		// avait posé ayant été remplacé.
		$eContract = ContractLib::getById($e['contract']['id'], Contract::getSelection());

		// Le compte descend en entier, et pas seulement en délégué : la création par le compte mène à
		// `CustomerLib::createFromUser()`, dont le `match` sur le type du compte n'a pas de branche
		// par défaut et lève sur un élément qui ne porte que son identifiant.
		$propertiesCustomer = \selling\Customer::getSelection();
		$propertiesCustomer['user'] = \user\User::getSelection();

		$e['contract'] = $eContract;
		$e['customer'] = \selling\CustomerLib::getById($e['customer']['id'], $propertiesCustomer);

		$e['customerProducer'] = self::getCustomerProducer($e['customer'], $eContract['producer']['producer']);

	}

	/**
	 * La fiche que `prepareCustomerProducer()` n'a pas trouvée, créée par la voie qui l'aurait
	 * trouvée : par le compte quand l'adhérent en a un, sinon depuis sa fiche du collectif.
	 */
	public static function createCustomerProducer(Subscription $e): void {

		$e->expects(['contract' => ['producer' => ['producer']], 'customer' => ['user']]);

		$eStructureProducer = $e['contract']['producer']['producer'];

		$e['customerProducer'] = $e['customer']['user']->notEmpty()
			? \selling\CustomerLib::getOrAttachByStructure($e['customer']['user'], $eStructureProducer)
			: \selling\CustomerLib::createFromCustomer($e['customer'], $eStructureProducer);

	}

	/**
	 * Les dates retenues où la vente de l'adhérent chez le producteur existe déjà, née d'un autre
	 * contrat, et n'accueille plus de ligne : `SaleLib::createByDistribution()` la saute, et ce que
	 * la souscription y commanderait ne serait jamais servi. C'est le refus que
	 * `SubscriptionDistributionProductLib::getClosed()` pose sur une souscription déjà écrite.
	 *
	 * Sans fiche trouvée, le foyer n'a aucune vente chez ce producteur, donc aucune date à refuser.
	 * Rien ne s'écrit : le rapport de reconduction la lit pour écarter une ligne avant le geste.
	 */
	private static function getKeptPreparing(Subscription $e): \Collection {

		$e->expects(['contract' => ['producer' => ['producer']], 'customerProducer', 'cDistributionKept']);

		if($e['customerProducer']->empty()) {
			return new \Collection();
		}

		$shopDatesRefusing = SaleLib::getShopDatesRefusingByCustomer(
			$e['contract']['producer']['producer'],
			$e['customerProducer'],
			$e['cDistributionKept']->getColumnCollection('shopDate')
		);

		return self::getKeptRefusing($e['cDistributionKept'], $shopDatesRefusing);

	}

	/** Les dates retenues dont la date de boutique est parmi celles que la vente refuse. */
	private static function getKeptRefusing(\Collection $cDistributionKept, array $shopDatesRefusing): \Collection {

		return $cDistributionKept->find(fn(Distribution $eDistribution) => in_array($eDistribution['shopDate']['id'], $shopDatesRefusing, TRUE));

	}

	/**
	 * Ce que `buildRenewal()` lit de la fiche chez chaque producteur, pour toutes les copies qu'un
	 * adhérent reprend lui-même (`getContinuations()`) : la fiche (`customerProducer`) et les dates de
	 * boutique où sa vente chez ce producteur n'accueille plus de ligne (`shopDatesRefusing`), sur
	 * toutes les dates du contrat, la ligne n'en gardant ensuite que ses dates retenues. C'est le même
	 * foyer sur chaque ligne, seul le producteur change : deux lectures pour toutes, au lieu de quatre
	 * par ligne, et une de plus par producteur où aucune fiche ne porte le compte de l'adhérent.
	 *
	 * Le foyer se cherche comme `getCustomerProducer()` le cherche. Un adhérent devant son écran a un
	 * compte, et c'est par lui, puis par sa fiche d'origine chez un producteur où aucune fiche ne porte
	 * ce compte ; sans compte, chaque producteur se cherche par les autres voies.
	 */
	private static function prepareContinuationProducers(\Collection $cSubscriptionNew, \selling\Customer $eCustomer): void {

		$cStructureProducer = new \Collection();
		$cShopDate = new \Collection();

		foreach($cSubscriptionNew as $eSubscriptionNew) {

			$eStructureProducer = $eSubscriptionNew['contract']['producer']['producer'];
			$cStructureProducer[$eStructureProducer['id']] = $eStructureProducer;

			foreach($eSubscriptionNew['cDistributionContract'] as $eDistribution) {
				$cShopDate[$eDistribution['shopDate']['id']] = $eDistribution['shopDate'];
			}

		}

		if($cStructureProducer->empty()) {
			return;
		}

		if($eCustomer['user']->notEmpty()) {

			$cCustomerProducer = \selling\CustomerLib::getByUserAndStructures($eCustomer['user'], $cStructureProducer);

			foreach($cStructureProducer as $eStructureProducer) {

				if($cCustomerProducer->offsetExists($eStructureProducer['id']) === FALSE) {
					$cCustomerProducer[$eStructureProducer['id']] = CustomerLinkLib::getByCustomerAndProducer($eCustomer, $eStructureProducer);
				}

			}

		} else {

			$cCustomerProducer = new \Collection();

			foreach($cStructureProducer as $eStructureProducer) {
				$cCustomerProducer[$eStructureProducer['id']] = self::getCustomerProducer($eCustomer, $eStructureProducer);
			}

		}

		$cCustomerProducerFound = $cCustomerProducer->find(fn(\selling\Customer $eCustomerProducer) => $eCustomerProducer->notEmpty());

		$shopDatesRefusing = SaleLib::getShopDatesRefusingByCustomers($cStructureProducer, $cCustomerProducerFound, $cShopDate);

		foreach($cSubscriptionNew as $eSubscriptionNew) {

			$structureId = $eSubscriptionNew['contract']['producer']['producer']['id'];

			$eSubscriptionNew['customerProducer'] = $cCustomerProducer->offsetExists($structureId) ? $cCustomerProducer[$structureId] : new \selling\Customer();
			$eSubscriptionNew['shopDatesRefusing'] = $shopDatesRefusing[$structureId];

		}

	}

	/**
	 * Le refus des dates que `getKeptPreparing()` trouve, sur la case qui les a retenues.
	 *
	 * Il se juge à la création et non avec les autres dates closes : la fiche chez le producteur se
	 * cherche d'après l'adhérent que `build()` construit, et `ModulePage::doCreate()` n'offre aucun
	 * point de passage entre `build()` et `create()`.
	 *
	 * Le refus se lit par celui qui a posté : l'adhérent qui souscrit lui-même (`$byMember`) lit
	 * sa propre commande, le producteur ou le bureau celle de l'adhérent qu'il engage.
	 */
	private static function checkKeptPreparing(Subscription $e, bool $byMember): void {

		$e->expects(['contract' => ['profile']]);

		$cDistributionRefused = self::getKeptPreparing($e);

		if($cDistributionRefused->empty()) {
			return;
		}

		if($e['contract']['profile'] === Contract::SEASON_BASKET) {
			// Sous `dates` et non sous `kept`, où tombent les refus du nombre de dates : celui-ci reste
			// vrai tant que la date fautive est cochée, quel que soit le nombre, alors que le formulaire
			// retire les messages de `kept` dès que le nombre revient dans les bornes (`subscription.js`).
			Subscription::fail($byMember ? 'dates.preparingOwn' : 'dates.preparing', [$cDistributionRefused], wrapper: 'dates');
			return;
		}

		$e->expects(['cSubscriptionDistributionProduct']);

		foreach($cDistributionRefused as $eDistribution) {
			foreach($e['cSubscriptionDistributionProduct'][$eDistribution['id']]->getKeys() as $productId) {
				SubscriptionDistributionProduct::fail('number.closed', wrapper: 'number['.$eDistribution['id'].'_'.$productId.']');
			}
		}

	}

	/**
	 * Signer : le recompte des places, l'état, l'instant et les échéances.
	 *
	 * Les dates ne s'écrivent plus ici. Elles sont semées à la création (`create()`), et signer ne
	 * fait que changer l'état de ce qui existe déjà : c'est ce qui donne à un brouillon les dates que
	 * son auteur a cochées, au lieu de les lui redonner toutes au moment du clic. Celles qui sont
	 * passées pendant qu'il attendait sortent, et la souscription commence le jour de la signature
	 * (`getSignedFrom()`). Seul le brouillon d'une invitation à re-souscrire que la place libre
	 * dépasse voit en plus les siennes changer, recalées à
	 * partir de la place (`getRenewalShift()`) : c'est la date que la page a lue qui voyage dans le
	 * formulaire, et une place qui a bougé depuis refuse la signature (`startAt.placeMoved`), pour
	 * qu'on signe toujours les dates et le montant qu'on a lus.
	 *
	 * ⚠️ Un brouillon ne réserve rien (CL-37), donc le contrat a pu se remplir entre sa création et
	 * ce clic. Le nombre de places se relit ici en base : celui que l'élément porte date de
	 * l'affichage du formulaire, et c'est justement l'intervalle que ce recompte couvre. Le même
	 * intervalle peut vider le jeu de dates retenues, mais celui-là est déjà couvert par
	 * `acceptSign()`, que la route rejoue sur l'élément relu au moment du clic.
	 *
	 * Le minimum d'absences du contrat se juge ici aussi, sous le même verrou
	 * (`getKeptAboveAbsencesMin()`) : le producteur a pu le poser ou le relever depuis la création du
	 * brouillon. Les absences que la signature fige (`prepareAbsences()`) se comptent sur les dates
	 * qu'elle écrit, après le recalage d'un renouvellement. C'est une règle d'état,
	 * mais `acceptSign()` décide aussi du bouton et du panneau : refusée là, la signature
	 * disparaîtrait de la fiche sans dire pourquoi, alors qu'ici le refus se lit sous le bouton.
	 *
	 * Les échéances, elles, se reposent ici (RB4) : un brouillon peut attendre des semaines, et les
	 * dates du contrat passées entre-temps ne doivent pas rester dues. Elles partent dans la même
	 * transaction que l'état, une souscription signée devant se régler à partir du jour où elle
	 * l'est.
	 *
	 * La cagnotte de l'adhérent chez le producteur s'ouvre à zéro dans la même transaction, quand la
	 * souscription se règle par elle (`WalletLib::enableBySubscription()`) : signée, elle a un solde
	 * à lire, même vide.
	 *
	 * L'idempotence ne coûte aucune colonne : la mise à jour ne vise que les brouillons, donc un
	 * double clic ou un retour arrière touche zéro ligne, et les échéances ne se reposent alors pas.
	 *
	 * ⚠️ Les deux cases de l'engagement se construisent **ici**, hors des listes du Lib, comme
	 * `cancel()` construit `endAt` : `build()` juge les propriétés qu'on lui passe et non celles
	 * d'une liste, et c'est la signature qui les demande, pas la création. Elles partent dans la même
	 * écriture que l'état, donc un refus du consentement ne laisse aucune souscription signée sans
	 * ses cases, et aucune case posée sur une souscription qui ne l'est pas.
	 *
	 * La charte ne se demande que lorsque l'AMAP en a rédigé une. Sans elle, la case vaut `FALSE`
	 * quoi que porte la ligne : un brouillon a pu la recevoir cochée de sa création, et le document
	 * d'engagement dirait lue une charte qui n'existe pas.
	 */
	public static function sign(Subscription $eSubscription, array $input): void {

		$eSubscription->expects(['id', 'status', 'customer', 'customerProducer', 'paymentMode', 'invoicing', 'startAt', 'endAt', 'renewedFrom', 'contract' => ['paymentMode', 'invoicing']]);

		if($eSubscription['status'] !== Subscription::DRAFT) {
			return;
		}

		// Un brouillon né d'un changement de formule accepté clôt l'ancienne souscription en se signant :
		// c'est le seul chemin qui le signe, quel que soit l'appelant. La demande se prépare sous les
		// verrous de sa signature.
		$eSubscriptionRequest = SubscriptionRequestLib::getAcceptedByNew($eSubscription);

		if($eSubscriptionRequest->notEmpty()) {
			SubscriptionRequestLib::sign($eSubscriptionRequest, $eSubscription, $input);
			return;
		}

		$fw = new \FailWatch();

		$eContract = Contract::model()
			->select(['id', 'places', 'startAt', 'endAt', 'paymentMode', 'paymentDates', 'profile', 'distributionsMin', 'absencesMin', 'absencesMax', 'conditions', 'producer' => ['amap']])
			->whereId($eSubscription['contract']['id'])
			->get();

		$hasCharter = ConfigurationLib::readByStructure($eContract['producer']['amap'])->hasCharter();

		$eSubscription->build([
			...($eContract->hasConditions() ? ['acceptConditions'] : []),
			...($hasCharter ? ['acceptCharter'] : [])
		], $input);

		if($eContract->hasConditions() === FALSE) {
			$eSubscription['acceptConditions'] = FALSE;
		}

		if($hasCharter === FALSE) {
			$eSubscription['acceptCharter'] = FALSE;
		}

		$fw->validate();

		// L'adhésion qu'un brouillon renouvelle se choisit sur la page de l'invitation et se construit
		// ici, avant la transaction, comme la souscription. L'adhérent seul la renouvelle : le
		// producteur ou le référent qui signent pour lui n'écrivent pas d'adhésion, que le bureau gère,
		// et leur signature se refuse comme leur inscription sans adhésion à jour.
		//
		// La couverture se rejuge à la signature et non à la seule création du brouillon : une
		// adhésion annulée ou échue depuis ne laisse pas signer sans cotisation.
		$membershipDate = self::getMembershipDateByContract($eContract, self::getSignedFrom($eSubscription['startAt']));

		$eMembership = self::getMembershipRenewal($eSubscription, $eContract, $membershipDate);

		if($eMembership->notEmpty()) {

			$eSubscription['customer']->expects(['user']);

			if($eSubscription['customer']->canPublic() === FALSE) {
				Subscription::fail('customer.membership', ['eStructureAmap' => $eMembership['amap'], 'eCustomer' => $eSubscription['customer']]);
				$fw->validate();
			}

			MembershipLib::buildRenewal($eMembership, $input);

		} else if(self::isMembershipCovering($eContract['producer']['amap'], $eSubscription['customer'], $membershipDate) === FALSE) {

			// Le message nomme le bureau et lui écrit : il lit le collectif entier.
			Subscription::fail('customer.membership', ['eStructureAmap' => \structure\StructureLib::getById($eContract['producer']['amap']['id']), 'eCustomer' => $eSubscription['customer']]);
			$fw->validate();

		}

		Subscription::model()->beginTransaction();

			// Les places se comptent sous le verrou du contrat, que prennent aussi la souscription en un
			// passage et la place proposée : comptées avant, une offre ou une autre signature pouvait
			// prendre la dernière entre le compte et l'écriture.
			$placesLeft = self::getPlacesLeftForUpdate($eContract, new \Collection([$eSubscription['customer']]));

			// Les places du brouillon se relisent sous le verrou : une quantité de formule fixée depuis
			// par le producteur change ce qu'il prend.
			$places = self::getPlacesBySubscriptions(new \Collection([$eSubscription]))[$eSubscription['id']];

			// Un brouillon écrit avant que la place ne se libère a pu garder des distributions d'avant :
			// celui d'une invitation à re-souscrire commence alors à la place (`getRenewalShift()`), un
			// autre ne se signe pas tel quel.
			$placeFreeFrom = self::getPlaceFreeFromRefused($eSubscription, $eContract, $places);

			$cSubscriptionDistribution = SubscriptionDistributionLib::getBySubscription($eSubscription);

			// Les distributions passées pendant que le brouillon attendait sortent avant tout compte
			// (`getSignedFrom()`), comme le panneau les a écartées (`prepareSignedFrom()`).
			$cSubscriptionDistributionPassed = self::getPassedBeforeSign($eSubscription, $cSubscriptionDistribution);
			$cSubscriptionDistribution = $cSubscriptionDistribution->find(fn(SubscriptionDistribution $eSubscriptionDistribution) => $cSubscriptionDistributionPassed->offsetExists($eSubscriptionDistribution['id']) === FALSE);

			$shift = ($placeFreeFrom !== NULL and $eSubscription['renewedFrom']->notEmpty())
				? self::getRenewalShift($eSubscription, $eContract, $cSubscriptionDistribution, $placeFreeFrom)
				: NULL;

			$startAtSigned = self::getSignedFrom(($shift === NULL) ? $eSubscription['startAt'] : $placeFreeFrom);

			// Les dates que la signature écrit, après le recalage d'un renouvellement, qui en retire et en
			// ajoute, et la période qu'elle signe : les absences se comptent sur elles.
			$eSubscriptionSigned = new Subscription([
				'startAt' => $startAtSigned,
				'endAt' => $eSubscription['endAt'],
				'contract' => $eContract,
				'cDistributionContract' => self::getDistributionsOffered($eContract)
			]);

			$distributionsKept = self::getDistributionsSigned($cSubscriptionDistribution, $shift);

			self::prepareAbsences($eSubscriptionSigned, $distributionsKept);

			$keptAbove = self::getKeptAboveAbsencesMin($eSubscriptionSigned, $eContract, $distributionsKept);

			// `!== NULL` n'est pas redondant devant `<= 0` : PHP juge `NULL <= 0` vrai, et un contrat qui
			// ne limite pas ses places serait alors le seul à ne jamais pouvoir se signer.
			if($placesLeft !== NULL and $placesLeft <= 0) {

				$affected = 0;

				Subscription::fail('contract.signFull');

			} else if($placesLeft !== NULL and $placesLeft < $places) {

				$affected = 0;

				Subscription::fail('contract.signPlaces', ['placesLeft' => $placesLeft, 'places' => $places]);

			} else if($placeFreeFrom !== NULL and $shift === NULL) {

				$affected = 0;

				Subscription::fail('contract.signFreeFrom', ['date' => $placeFreeFrom]);

			} else if($keptAbove > 0) {

				$affected = 0;

				// Sous le bouton, comme `startAt.placeMoved` : c'est le geste de signer qui est refusé.
				Subscription::fail('contract.signAbsencesMin', ['minimum' => $eContract['absencesMin'], 'missing' => $keptAbove], wrapper: 'startAt');

			} else {

				$properties = ['status', 'signedAt', 'declinedAt', 'acceptConditions', 'acceptCharter'];

				// La date que la page du renouvellement a lue voyage dans le formulaire, et se juge ici sous
				// le verrou (`Subscription::properties()`, `startAt.placeMoved`). Un appel qui ne la poste
				// pas signe le brouillon tel qu'il est écrit, ce qu'il ne peut que lorsque rien n'est à
				// recaler. Le refus tombe au milieu de la branche qui écrit, et non avant elle comme
				// `signFull` et `signFreeFrom` : il referme donc lui-même la transaction, `commit()` et non
				// `rollBack()` parce que rien n'est encore écrit et que `rollBack()` viderait la pile de
				// l'appelant.
				if($eSubscription['renewedFrom']->notEmpty() and ($shift !== NULL or ($input['startAt'] ?? NULL) !== NULL)) {

					$eSubscription['startAtSigned'] = $startAtSigned;

					$eSubscription->build(['startAt'], $input);

					$fw->validate(onKo: fn() => Subscription::model()->commit());

					$properties[] = 'startAt';

				} else if($startAtSigned !== $eSubscription['startAt']) {

					$eSubscription['startAt'] = $startAtSigned;

					$properties[] = 'startAt';

				}

				$eSubscription['status'] = Subscription::SIGNED;
				$eSubscription['signedAt'] = \Clock::datetime();
				// Signer répond à l'invitation, même déclinée auparavant.
				$eSubscription['declinedAt'] = NULL;
				$eSubscription['absencesSigned'] = $eSubscriptionSigned['absencesSigned'];
				$eSubscription['absencesBefore'] = $eSubscriptionSigned['absencesBefore'];

				$properties[] = 'absencesSigned';
				$properties[] = 'absencesBefore';

				$affected = self::updateDraft($eSubscription, $properties);

				if($affected > 0) {

					if($shift !== NULL or $cSubscriptionDistributionPassed->notEmpty()) {
						SubscriptionDistributionLib::deleteBeforeBySubscription($eSubscription, $startAtSigned);
					}

					if($shift !== NULL) {

						[, $cDistributionIn] = $shift;

						SubscriptionDistributionLib::createBySubscription($eSubscription, $cDistributionIn);

					}

					SubscriptionPaymentLib::synchronizeBySubscription($eSubscription, $eContract);
					WalletLib::enableBySubscription($eSubscription);
					ContractWaitingLib::take($eContract, $eSubscription['customer']);

					if($eMembership->notEmpty()) {
						self::createMembershipRenewal($eMembership, $membershipDate);
					}

				}

			}

		Subscription::model()->commit();

		$fw->validate();

		if($affected > 0) {
			self::notifySigned($eSubscription);
		}

	}

	/**
	 * Les distributions que signe un brouillon, ses lignes après le recalage d'un renouvellement
	 * (`getRenewalShift()`), qui en retire et en ajoute.
	 *
	 * @return int[]
	 */
	private static function getDistributionsSigned(\Collection $cSubscriptionDistribution, ?array $shift): array {

		$distributions = [];

		foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {
			if($shift === NULL or $shift[0]->offsetExists($eSubscriptionDistribution['id']) === FALSE) {
				$distributions[] = $eSubscriptionDistribution['distribution']['id'];
			}
		}

		if($shift !== NULL) {
			foreach($shift[1] as $eDistribution) {
				$distributions[] = $eDistribution['id'];
			}
		}

		return $distributions;

	}

	/**
	 * Les distributions qu'une souscription qui se signe retient au-delà de ce que le minimum
	 * d'absences du contrat lui laisse, zéro quand elle tient dedans : la borne du formulaire
	 * (`getDistributionsKeptMax()`), pesée sous le verrou du contrat, sans quoi un minimum relevé
	 * pendant qu'on souscrit laisserait signer une souscription que `Contract::absencesMin.locked`
	 * aurait refusée. Les bornes se relisent ici : l'appelant a verrouillé le contrat, et les lire avant
	 * rendrait l'état d'avant l'attente.
	 *
	 * Un brouillon signé tel quel, une souscription qui naît signée (`checkLocked()`). Le brouillon d'un
	 * changement de formule ne passe pas ici (`SubscriptionRequestLib::sign()`) : ses dates sont celles
	 * d'une souscription déjà signée. Aucun refus sur le maximum d'absences : une date ajoutée au contrat
	 * entre le brouillon et sa signature fermerait sinon tous les brouillons d'un contrat sans absence,
	 * et la pose d'une absence reste bornée (`getAbsencesAllowed()`).
	 *
	 * Seules les dates retenues que la période offre encore se comptent, comme la borne : une date
	 * annulée depuis le brouillon, ou passée avant l'entrée, n'est plus une date de la saison.
	 *
	 * @param int[] $distributionsKept les distributions que la souscription retient en signant
	 */
	private static function getKeptAboveAbsencesMin(Subscription $e, Contract $eContract, array $distributionsKept): int {

		$e->expects(['contract' => ['profile']]);

		if($e['contract']['profile'] !== Contract::SEASON_BASKET) {
			return 0;
		}

		$eContractLocked = Contract::model()
			->select(['absencesMin', 'absencesMax'])
			->whereId($eContract)
			->get();

		$eContract['absencesMin'] = $eContractLocked['absencesMin'];
		$eContract['absencesMax'] = $eContractLocked['absencesMax'];

		if($eContract['absencesMin'] === NULL) {
			return 0;
		}

		$cDistributionRemaining = self::getRemaining($e);
		$kept = $cDistributionRemaining->find(fn(Distribution $eDistribution) => in_array($eDistribution['id'], $distributionsKept, TRUE))->count();

		return max(0, $kept - self::getDistributionsKeptMax($eContract, $cDistributionRemaining, self::getAbsencesBefore($e)));

	}

	/**
	 * L'adhésion renouvelée en s'engageant, dans la transaction de la signature ou de la souscription en
	 * un passage : un refus de celle-ci ne laisse aucune adhésion. Au plus une : la fiche se verrouille,
	 * puis les adhésions qui couvrent la date se relisent en verrouillant, et un second engagement qui a
	 * renouvelé entre-temps, sur ce contrat ou un autre, n'en laisse pas créer une autre. La relecture
	 * est verrouillante parce que l'engagement a déjà lu avant ce verrou : une lecture nue rendrait
	 * l'état d'avant l'attente.
	 *
	 * ⚠️ `MembershipLib::create()` construit la vente de la cotisation dans cette transaction ouverte :
	 * un refus de son `build()` interrompt la signature sans COMMIT, et la connexion fermée l'annule.
	 */
	private static function createMembershipRenewal(Membership $eMembership, string $date): void {

		\selling\Customer::model()
			->whereId($eMembership['customer'])
			->getForUpdate();

		if(MembershipLib::getCoveringForUpdate($eMembership['amap'], $eMembership['customer'], $date)->notEmpty()) {
			return;
		}

		MembershipLib::create($eMembership);

	}

	/**
	 * L'écriture d'un brouillon qu'on signe, gardée par son statut : deux signatures simultanées
	 * passent toutes deux la lecture, et seule la première trouve encore le brouillon. Le nombre de
	 * lignes écrites dit à l'appelant s'il a signé.
	 */
	public static function updateDraft(Subscription $e, array $properties): int {

		return Subscription::model()
			->select($properties)
			->whereStatus(Subscription::DRAFT)
			->update($e);

	}

	/**
	 * Souscrire en un passage : la création et la signature dans la même transaction, pour l'adhérent
	 * qui souscrit lui-même. Rien n'est écrit avant que tout soit accepté, la création, les dates
	 * retenues et les deux cases ayant été jugés par le même `build()`
	 * (`getPropertiesSubscribe()`).
	 *
	 * La souscription naît signée, et ses échéances se posent à la création, sur l'état signé, sauf en
	 * cagnotte, qui n'en a pas (`SubscriptionPaymentLib::createBySubscription()`). La cagnotte s'ouvre
	 * à la création, comme à une signature (`sign()`). Les places se jugent à la création
	 * (`contract.full`), puisqu'aucun brouillon ne s'intercale, et s'y recomptent sous le verrou du
	 * contrat.
	 *
	 * L'accusé part après le commit, comme après une signature (`notifySigned()`).
	 *
	 * L'adhérent dont l'adhésion court sans couvrir la saison la renouvelle en souscrivant, avec le
	 * tarif et le moyen qu'il choisit sur le formulaire : elle se décide et se construit ici, avant la
	 * transaction, et `create()` l'écrit dans la sienne. Seul l'adhérent connecté la renouvelle,
	 * comme l'étape `customer.membership` ne laisse passer cette adhésion trop courte que pour lui.
	 */
	public static function subscribe(Subscription $e, array $input): void {

		$e->expects(['hasCharter', 'customer', 'contract', 'cContractSubscribable', 'cCustomerOnline']);

		if($e['hasCharter'] === FALSE) {
			$e['acceptCharter'] = FALSE;
		}

		$fw = new \FailWatch();

		// Une adhésion se paie par son titulaire, jamais par qui l'inscrit : la règle se tient ici par
		// elle-même, sans dépendre de l'étape `customer.membership` qui refuse aussi le voisin, pour
		// qu'aucun appelant ne puisse faire payer la cotisation d'un autre.
		if($e['cCustomerOnline']->offsetExists($e['customer']['id'])) {
			// Le contrat de la liste et non celui de la souscription, que le cast a réduit à
			// l'identifiant posté : l'étape `contract.subscribable` l'y a trouvé.
			$eMembership = self::getMembershipRenewal($e, $e['cContractSubscribable'][$e['contract']['id']], $e->getMembershipDate());
		} else {
			$eMembership = new Membership();
		}

		if($eMembership->notEmpty()) {

			MembershipLib::buildRenewal($eMembership, $input);

			$fw->validate();

		}

		$e['status'] = Subscription::SIGNED;
		$e['signedAt'] = \Clock::datetime();

		self::create($e, byMember: TRUE, eMembershipRenewal: $eMembership);

		$fw->validate();

		self::notifySigned($e);

	}

	/**
	 * Celui qui inscrit un adhérent signe pour lui dans le même envoi, son contrat signé sur papier en
	 * main : la souscription naît signée, comme celle de l'adhérent qui souscrit lui-même
	 * (`subscribe()`), et prend sa place sous le verrou de `create()`.
	 *
	 * Aucune adhésion ne se renouvelle ici : une cotisation se règle par son titulaire, et l'étape
	 * `customer.membership` refuse l'adhérent dont l'adhésion ne couvre pas le contrat, comme pour le
	 * brouillon que `doCreate` laisse.
	 */
	public static function signCreate(Subscription $e): void {

		$fw = new \FailWatch();

		$e['status'] = Subscription::SIGNED;
		$e['signedAt'] = \Clock::datetime();

		self::create($e);

		$fw->validate();

		self::notifySigned($e);

	}

	/**
	 * Souscrire en un passage à plusieurs contrats du collectif, ceux qui repartent et que l'adhérent a
	 * cochés (`SubscriptionUi::getContractsNext()`), tout ou rien : un refus sur l'un n'en écrit
	 * aucun, et chaque refus se lit dans la section de son contrat pendant que les autres restent
	 * choisis.
	 *
	 * `$cSubscription` est indexée par contrat, chaque souscription neuve passée par la porte de la
	 * page (`getNew()`, `prepareCreate()`, `prepareStart()`) et engageant `$eCustomer`, la fiche de
	 * la personne connectée et jamais une fiche postée. `$input` est l'envoi entier : les champs d'un
	 * contrat y portent son identifiant (`product[<contrat>]`), et seuls les deux cases de
	 * l'engagement et le tarif de l'adhésion sont communs.
	 *
	 * Deux passes, comme `create()` pour un seul contrat. La première juge tout hors transaction,
	 * contrat par contrat, sans rien écrire. La seconde ouvre la transaction, verrouille tous les
	 * contrats d'une lecture, recompte les places de chacun et n'écrit qu'une fois tout accepté :
	 * aucun refus ne tombe après une écriture, donc aucune annulation n'est à prévoir.
	 *
	 * L'adhésion qui ne couvre pas la saison se renouvelle une fois, à la date du contrat qui la
	 * demande la plus tardive, puisqu'elle couvre alors les autres.
	 */
	public static function subscribeSelection(\Collection $cSubscription, \selling\Customer $eCustomer, array $input): void {

		$fails = [];

		// La case des conditions signe celles des contrats de l'envoi qui en portent, et ne se demande
		// pas quand aucun n'en a. Les contrats se lisent tels que la page les a passés : la passe qui
		// juge chaque contrat reconstruit `contract` depuis l'envoi.
		$contractsWithConditions = $cSubscription
			->find(fn(Subscription $eSubscription) => $eSubscription['contract']->hasConditions())
			->getKeys();

		foreach($cSubscription as $contract => $eSubscription) {

			$eSubscription['status'] = Subscription::SIGNED;
			$eSubscription['signedAt'] = \Clock::datetime();

			$fails[$contract] = self::checkSelected($eSubscription, self::getInputByContract($input, $contract));

		}

		// Le rapport naît après la passe qui a jugé chaque contrat : né avant, il compterait les refus
		// une première fois sous leur nom d'origine, puis une seconde sous celui de leur section.
		$fw = new \FailWatch();

		self::logSelectionFails($fails);

		$eSubscriptionFirst = $cSubscription->first();

		$eSubscriptionFirst->build([
			...($contractsWithConditions !== [] ? ['acceptConditions'] : []),
			...($eSubscriptionFirst['hasCharter'] ? ['acceptCharter'] : [])
		], $input, new \PropertyList('selection'));

		// L'adhésion se renouvelle d'après la fiche que chaque souscription a construite, et `build()` ne
		// pose une propriété qu'une fois son contrôle passé : un contrat refusé n'en a pas. Elle se juge
		// donc sur l'envoi dont aucun contrat n'est refusé, avant toute écriture.
		$eMembershipRenewal = new Membership();
		$membershipDate = NULL;

		if(array_filter($fails) === []) {

			[$eMembershipRenewal, $membershipDate] = self::getMembershipRenewalBySelection($cSubscription, $eCustomer);

			if($eMembershipRenewal->notEmpty()) {
				$eMembershipRenewal->build(MembershipLib::getPropertiesRenewal($eMembershipRenewal), $input);
				$eMembershipRenewal['amount'] = MembershipLib::getRenewalAmount($eMembershipRenewal);
			}

		}

		$fw->validate();

		// Lues avant la boucle : la première souscription en fait partie, et la case qu'elle porte ne
		// doit pas changer avant d'avoir été recopiée sur les autres.
		$acceptConditions = ($contractsWithConditions !== []) ? $eSubscriptionFirst['acceptConditions'] : FALSE;
		$acceptCharter = $eSubscriptionFirst['hasCharter'] ? $eSubscriptionFirst['acceptCharter'] : FALSE;

		foreach($cSubscription as $contract => $eSubscription) {
			$eSubscription['acceptConditions'] = in_array($contract, $contractsWithConditions, TRUE) ? $acceptConditions : FALSE;
			$eSubscription['acceptCharter'] = $acceptCharter;
		}

		// Lus avant la transaction, dont le verrou doit être la première lecture (`lockContracts()`).
		$cContract = Contract::model()
			->select(self::getContractWritten())
			->whereId('IN', $cSubscription->getKeys())
			->getCollection(NULL, NULL, 'id');

		Subscription::model()->beginTransaction();

			self::lockContracts($cContract);

			$fails = [];

			// Un rapport par contrat, qui remplace celui du tour précédent : chacun ne recueille que les
			// refus de son contrat.
			foreach($cSubscription as $contract => $eSubscription) {

				$fw = new \FailWatch();

				self::checkLocked($eSubscription, $cContract[$contract]);

				$fails[$contract] = $fw->get();

			}

			if(array_filter($fails) !== []) {

				Subscription::model()->commit();

				$fw = new \FailWatch();

				self::logSelectionFails($fails);

				$fw->validate();

			}

			foreach($cSubscription as $contract => $eSubscription) {
				self::write($eSubscription, $cContract[$contract]);
			}

			if($eMembershipRenewal->notEmpty()) {
				self::createMembershipRenewal($eMembershipRenewal, $membershipDate);
			}

		Subscription::model()->commit();

		foreach($cSubscription as $eSubscription) {
			self::notifySigned($eSubscription);
		}

	}

	/**
	 * Ce qu'on poste pour un contrat dans l'envoi de plusieurs, sous les noms du formulaire d'un seul :
	 * `product[12]` devient `product`, `number[12][34_56]` devient `number[34_56]`. Les champs communs
	 * à la sélection n'y sont pas, et un contrat ne lit jamais ce qui a été posté pour un autre.
	 */
	public static function getInputByContract(array $input, int $contract): array {

		$inputContract = [];

		foreach($input as $property => $values) {

			if(is_array($values) and array_key_exists($contract, $values)) {
				$inputContract[$property] = $values[$contract];
			}

		}

		return $inputContract;

	}

	/**
	 * La première passe de `subscribeSelection()` pour un contrat : la porte d'état du contrat, les
	 * dates retenues, le `build()` de la souscription en un passage sans les deux cases communes, puis
	 * ce que `create()` juge avant sa transaction. Rien ne s'écrit.
	 *
	 * Rend les refus du contrat, que son propre `FailWatch` a recueillis pour que
	 * `logSelectionFails()` les reporte dans la section du contrat : ce watcher ne se conclut donc pas
	 * par `validate()`, c'est le rapport de la sélection qui le fait.
	 */
	private static function checkSelected(Subscription $e, array $input): array {

		$fw = new \FailWatch();

		if($e->acceptCreate() === FALSE) {
			Subscription::fail('closed', wrapper: 'contract');
			return $fw->get();
		}

		self::prepareKept($e, $input);

		$e->build(array_values(array_diff(self::getPropertiesSubscribe($e), ['acceptConditions', 'acceptCharter'])), $input, new \PropertyList('create'));

		// `build()` a lu le nombre posté, et la reprise s'est posée avant lui.
		if($e['renewedFrom']->notEmpty()) {
			self::preparePaymentCountRenewed($e);
		}

		// `checkCreate()` relit le contrat et la fiche que `build()` a construits : un refus de l'un ou
		// de l'autre laisserait un identifiant qu'aucune lecture ne retrouve.
		if($fw->ok()) {
			self::checkCreate($e, TRUE);
		}

		return $fw->get();

	}

	/**
	 * Les refus de chaque contrat, reportés dans le `FailWatch` ouvert de l'appelant sous le nom de
	 * leur section : `kept` devient `kept[12]`, `number[34_56]` devient `number[12][34_56]`.
	 *
	 * ⚠️ Un report et non `buildIndex()`, qui nomme ainsi les seuls refus de `build()` : plusieurs
	 * refus de la souscription tombent hors de lui avec un nom écrit en dur (`dates.minimum` et
	 * `kept.absencesMax` sur `kept` dans `prepareKept()`, `dates.preparingOwn` et `number.closed` dans
	 * `checkKeptPreparing()`, et ceux de `SubscriptionDistributionProductLib::prepareBySubscription()`).
	 * Un refus sans nom de champ va sur le contrat, dont la section porte le nom.
	 */
	public static function logSelectionFails(array $fails): void {

		foreach($fails as $contract => $failsContract) {

			foreach($failsContract as [$namespace, $failName, $arguments, $wrapper]) {

				$wrapper = ($wrapper === NULL)
					? 'contract['.$contract.']'
					: preg_replace('/^([^\[]+)/', '$1['.$contract.']', $wrapper);

				\Fail::log($namespace.'\\'.$failName, $arguments, $wrapper);

			}

		}

	}

	/**
	 * L'adhésion que la sélection renouvelle, une fois pour tous les contrats : celle de la date
	 * d'adhésion la plus tardive, qui couvre les autres. Seule la personne connectée renouvelle la
	 * sienne, comme dans `subscribe()`, et la fiche engagée est toujours la sienne ici.
	 *
	 * @return array{0: Membership, 1: ?string} l'adhésion à renouveler, vide s'il n'y en a pas, et la date qu'elle doit couvrir
	 */
	public static function getMembershipRenewalBySelection(\Collection $cSubscription, \selling\Customer $eCustomer): array {

		$eSubscriptionLatest = new Subscription();
		$dateLatest = NULL;

		foreach($cSubscription as $eSubscription) {

			if($eSubscription['cCustomerOnline']->offsetExists($eCustomer['id']) === FALSE) {
				continue;
			}

			$date = $eSubscription->getMembershipDate();

			if($dateLatest === NULL or $date > $dateLatest) {
				$eSubscriptionLatest = $eSubscription;
				$dateLatest = $date;
			}

		}

		if($eSubscriptionLatest->empty()) {
			return [new Membership(), NULL];
		}

		return [
			self::getMembershipRenewal($eSubscriptionLatest, $eSubscriptionLatest['cContractSubscribable'][$eSubscriptionLatest['contract']['id']], $dateLatest),
			$dateLatest
		];

	}

	/**
	 * L'accusé de souscription à l'adhérent, toujours, et sa copie au producteur quand il l'a demandée
	 * (R-73, `Producer::emailSubscription`).
	 *
	 * Après le commit : un courriel n'annonce jamais une signature que la transaction aurait défaite.
	 * Et seulement quand la signature vient d'écrire, ce que `sign()` sait seul : un double clic ne
	 * touche aucune ligne et ne renvoie rien.
	 *
	 * Le producteur écrit à l'adhérent, en son nom et à son adresse de réponse, parce que c'est avec
	 * lui que l'adhérent s'engage. La copie va à la structure productrice, au gabarit du logiciel
	 * (`MailUi::getSubscriptionSignedCopyMail()`).
	 *
	 * Rend le nombre de courriels remis à `SendLib`, comme `VolunteerLib::notifyWithdrawal()` : c'est
	 * la seule mesure de l'envoi en dev comme en test, `SendLib::send()` n'écrivant aucune ligne pour
	 * une adresse hors de `MailSetting::$devSendOnly`.
	 */
	public static function notifySigned(Subscription $e): int {

		$eSubscription = self::getForMail($e);

		$eStructureProducer = $eSubscription['contract']['producer']['producer'];

		$sent = 0;

		if($eSubscription['customer']['email'] !== NULL) {

			new \mail\SendLib()
				->setStructure($eStructureProducer)
				->setCustomer($eSubscription['customerProducer'])
				->setFromName($eStructureProducer['name'])
				->setTo($eSubscription['customer']['email'])
				->setReplyTo($eStructureProducer['legalEmail'])
				->setContent(...MailUi::getSubscriptionSignedMail($eSubscription))
				->send();

			$sent++;

		}

		if($eSubscription['contract']['producer']['emailSubscription']) {

			new \mail\SendLib()
				->setStructure($eStructureProducer)
				->setTo($eStructureProducer['legalEmail'])
				->setContent(...MailUi::getSubscriptionSignedCopyMail($eSubscription))
				->send();

			$sent++;

		}

		return $sent;

	}

	/**
	 * La souscription telle que ses deux courriels la lisent : la structure productrice entière, que
	 * le gabarit habille de sa bannière, le choix de la copie, et les chiffres de la fiche, posés par
	 * les mêmes appels que `$prepareFigures` dans `page/subscription.p.php`, pour que l'accusé ne dise
	 * pas un autre montant que l'écran. Les dates voyagent avec la souscription : une commande par
	 * date les liste avec leurs produits (`MailUi::getSubscriptionFacts()`).
	 */
	public static function getForMail(Subscription $e): Subscription {

		$properties = Subscription::getSelection();
		$properties['contract']['producer'][] = 'emailSubscription';
		$properties['contract']['producer']['producer'] = \structure\StructureElement::getSelection();

		$eSubscription = self::getById($e['id'], $properties);

		$cSubscriptionDistribution = SubscriptionDistributionLib::getBySubscription($eSubscription);

		SubscriptionDistributionLib::fillWithYear($cSubscriptionDistribution);
		SubscriptionDistributionLib::fillInContract($eSubscription, $cSubscriptionDistribution);
		self::fillAmounts($eSubscription, $eSubscription['keptInContract'], $eSubscription['absentInContract']);
		self::fillContractProducts(new \Collection([$eSubscription]));

		$eSubscription['cSubscriptionDistribution'] = $cSubscriptionDistribution;

		return $eSubscription;

	}

	/**
	 * Résilier : les distributions à venir sortent, les livrées restent (R-22).
	 *
	 * La borne est la dernière distribution prise, que l'écran fait choisir, et elle se construit
	 * comme la propriété qu'elle est : `endAt` passe par `build()`, donc ses deux étapes la jugent
	 * (dans la période du contrat, pas avant le début de la souscription) et le refus se pose sur le
	 * champ. Le motif l'emprunte dans le même geste.
	 *
	 * Une seule vérité, donc une seule transaction : une période raccourcie sans ses dates retirées
	 * laisserait la tâche des ventes engendrer ce que la résiliation vient de sortir.
	 *
	 * Rend le nombre de courriels remis au nom de l'AMAP, comme `ContractLib::publish()`.
	 */
	public static function cancel(Subscription $e, array $input): int {

		$e->expects(['id', 'status', 'startAt', 'contract' => ['profile', 'producer' => ['status', 'amap', 'producer']]]);

		$e['hasDelivered'] = SubscriptionDistributionLib::hasDeliveredBySubscription($e);

		$fw = new \FailWatch();

		$e->build(['endAt', 'canceledReason', 'canceledBy', 'notify'], $input);

		$fw->validate();

		// R10 retire les lignes des dates qui sortent, et R12 refuse le geste avant toute écriture si
		// l'une de leurs ventes ne peut plus être retouchée (`SaleLib::getBlocking()`). Le refus se
		// pose sur la borne : c'est elle qui décide quelles dates sortent, et une borne plus tardive
		// peut le lever.
		$cSale = SaleLib::getBySubscriptionAfter($e, $e['endAt']);
		$cSaleBlocking = SaleLib::getBlocking($cSale);

		if($cSaleBlocking->notEmpty()) {
			Subscription::fail('endAt.sales', ['cSale' => $cSaleBlocking]);
		}

		$fw->validate();

		Subscription::model()->beginTransaction();

		// L'annulation d'une distribution par le bureau retire et recompte les mêmes dates : les deux
		// gestes passent l'un après l'autre. La signature d'un changement de formule aussi, qui avance
		// la fin de l'ancienne à la veille de la nouvelle (`SubscriptionRequestLib::sign()`).
		DistributionLib::lockAmap($e['contract']['producer']['amap']);

		// La fin se relit sous le verrou, et non sur ce que le panneau a lu : une résiliation ne
		// prolonge pas une souscription, et une borne ramenée sans le dire résilierait à une date que
		// personne n'a choisie (décision du 17/11). Rien n'est encore écrit, d'où `commit()`.
		$eSubscriptionLocked = Subscription::model()
			->select(['endAt'])
			->whereId($e['id'])
			->getForUpdate();

		if($e['endAt'] > $eSubscriptionLocked['endAt']) {
			Subscription::fail('endAt.extended', ['endAt' => $eSubscriptionLocked['endAt']]);
		}

		$fw->validate(onKo: fn() => Subscription::model()->commit());

		$e['status'] = Subscription::CANCELED;
		$e['canceledAt'] = \Clock::datetime();

		$affected = Subscription::model()
			->select(['status', 'canceledAt', 'canceledReason', 'canceledBy', 'endAt'])
			->whereStatus(Subscription::SIGNED)
			->update($e);

		// Le compte des lignes écrites se lit comme dans `sign()`, et pour une raison plus forte : le
		// second geste d'une double résiliation n'écrit rien mais retirerait quand même les dates
		// postérieures à **sa** borne, qui peut être antérieure à celle qui a été retenue.
		if($affected === 0) {

			Subscription::model()->commit();

			return 0;

		}

		SubscriptionRequestLib::deleteAcceptedUnsignedBySubscription($e);

		SubscriptionDistributionLib::deleteAfterBySubscription($e, $e['endAt']);

		// Sans aucune distribution, rien ne reste à régler : les échéances non réglées sortent toutes,
		// y compris celles qui tombent avant la veille du début, que la borne seule laisserait.
		if($e['endAt'] === $e->getEndAtEmpty()) {
			SubscriptionPaymentLib::deleteUnpaidBySubscription($e);
		}

		SubscriptionPaymentLib::deleteAfterBySubscription($e, $e['endAt']);
		SaleLib::deleteSubscriptionItems($cSale);

		Subscription::model()->commit();

		ContractWaitingLib::notifyPlace($e['contract']);

		// Après le `return` d'une résiliation qui n'a rien écrit : la seconde d'une double résiliation
		// ne prévient personne une seconde fois.
		return match($e['canceledBy']) {
			Subscription::PRODUCER => 0,
			Subscription::AMAP => self::notifyByAmap($e, self::BY_AMAP_CANCEL, $e['notify'])
		};

	}

	/**
	 * La fusion de deux fiches clients. Trois colonnes, trois écritures de masse, et aucune
	 * précaution d'unicité à prendre : R-18 autorise expressément plusieurs souscriptions au même
	 * contrat pour le même adhérent, donc aucun doublon n'est possible au sens du schéma.
	 *
	 * ⚠️ Les trois partent même si une fusion donnée n'en touche jamais deux familles à la fois :
	 * `customer` et `customerSecond` désignent des fiches du collectif, `customerProducer` une fiche
	 * du producteur, et `merge()` refuse deux fiches de structures différentes. Les écrire toutes
	 * rend la méthode juste quel que soit le côté fusionné, sans supposer lequel.
	 *
	 * ⚠️ La quatrième écriture n'est pas un déplacement : quand les deux fiches fusionnées se
	 * rejoignent sur une même souscription, le second adhérent devient le premier. La ligne reste
	 * valide au sens du schéma et fausse au sens du produit, donc `customerSecond` y retombe à vide.
	 *
	 * ⚠️ Une écriture de masse garde un **tableau** de valeurs : `select(…)->update($e)` ajoute
	 * `AND id = <id>` dès que l'argument porte un id, ce qui réduirait la portée à une seule ligne.
	 */
	public static function updateCustomer(\selling\Customer $eCustomerFrom, \selling\Customer $eCustomerTo): void {

		Subscription::model()
			->whereCustomer($eCustomerFrom)
			->update(['customer' => $eCustomerTo]);

		Subscription::model()
			->whereCustomerProducer($eCustomerFrom)
			->update(['customerProducer' => $eCustomerTo]);

		Subscription::model()
			->whereCustomerSecond($eCustomerFrom)
			->update(['customerSecond' => $eCustomerTo]);

		Subscription::model()
			->whereCustomer($eCustomerTo)
			->whereCustomerSecond($eCustomerTo)
			->update([
				'customerSecond' => NULL,
				'secondPickup' => NULL,
				'secondPayment' => NULL,
				'secondFrom' => NULL
			]);

	}

	/**
	 * Les trois grandeurs du montant : ce que coûte une distribution, combien de distributions
	 * l'engagement facture, et leur produit.
	 *
	 * Elles se posent ici et non dans l'UI, qui les écrivait quatre fois : le jour où un prorata ou
	 * une remise entre dans la formule, c'est cette méthode qui change, et les quatre écrans suivent.
	 *
	 * Les deux comptes sont ceux des dates **encore dans le contrat** : une date que le collectif a
	 * annulée, ou sortie de la période, ne se paie dans aucun régime (décidé le 03/10/2026, « Le
	 * montant baisse »). Le montant égale alors ce que les ventes facturent, et c'est le producteur
	 * qui porte l'annulation. Les trois appelants les comptent par la même définition
	 * (`SubscriptionDistributionLib::selectInContract()`, et l'appartenance au calendrier du contrat
	 * dans `fillPeriod()`).
	 *
	 * Le régime d'absence du contrat décide ensuite de l'assiette : un report garde le panier dû et
	 * le déplace plus tard dans la saison, une déduction le retire du montant.
	 *
	 * ⚠️ `$absentInContract` n'a pas de défaut, et c'est délibéré : un appelant qui l'oublierait obtiendrait le
	 * régime `DEDUCT` sur un contrat qui reporte, c'est-à-dire le défaut que cette méthode corrige,
	 * remis en place sans rien lever ni rien montrer. Un zéro écrit à l'appel est une affirmation,
	 * un zéro par défaut est un silence.
	 *
	 * Une commande par date n'a pas de prix de la distribution : chaque date commande ses propres
	 * produits. Son montant est la somme de ses cases sur les dates encore dans le contrat,
	 * `orderedInContract`, que posent les trois mêmes lecteurs que les deux comptes
	 * (`SubscriptionDistributionLib::fillInContract()`, `fillAmountsBySubscriptions()`, `fillPeriod()`).
	 *
	 * `amountShown` est le montant au centime, celui que les échéances se partagent
	 * (`SubscriptionPaymentLib::getAmountPlanned()`), et c'est lui qu'un écran affiche. Un prix au
	 * millième donne un montant au millième, et l'arrondi ne se laisse pas à
	 * `\util\TextUi::money()` : il écrit le millième tel quel, et borné à deux décimales il arrondit
	 * le demi-centime au pair, 23,345 € y devenant 23,34 € quand les échéances en valent 23,35.
	 *
	 * `amountDistribution` est le prix d'une distribution tel que le mode de règlement le fait payer
	 * (`SubscriptionPaymentLib::getAmountDistributionPaid()`) : au centime réglée date par date, à la
	 * distribution, par la cagnotte ou par l'échéancier, et la saison est alors la somme de ses dates ;
	 * entier réglée sur facture. Tout ce qui se multiplie par ce prix, la saison,
	 * ses échéances, ses dates annulées, son mois, son livré, suit ainsi le mode sans le relire.
	 *
	 * `amountDistributionShown` est le prix de la distribution au centime, pour la même raison : il se
	 * tire du prix figé par la quantité, et 0,33 part d'une formule à 12,50 € vaut 4,125 €.
	 * `calculationShown` dit si « paniers × prix au centime » retombe sur `amountShown` : réglée sur
	 * la saison, 7 × 4,13 € font 28,91 € quand la saison en vaut 28,88, et une multiplication fausse
	 * d'un centime se lirait comme une erreur de calcul. Un écran qui la montre la retire alors.
	 */
	public static function fillAmounts(Subscription $e, int $keptInContract, int $absentInContract): void {

		$e->expects(['unitPrice', 'number', 'paymentMode', 'invoicing', 'contract' => ['profile', 'absence', 'paymentMode', 'invoicing']]);

		$e['billedDistributions'] = self::getBilledDistributions($e['contract'], $keptInContract, $absentInContract);

		// Le total auquel la carte rapporte les dates retenues, quel que soit le régime : une absence
		// déduite ne se facture pas, elle reste une date de la souscription.
		$e['datesInContract'] = $keptInContract + $absentInContract;

		if($e['contract']['profile'] === Contract::ORDER_BY_DATE) {

			$e->expects(['orderedInContract']);

			$e['amountDistribution'] = NULL;
			$e['amount'] = $e['orderedInContract'];

		} else {

			$e['amountDistribution'] = SubscriptionPaymentLib::getAmountDistributionPaid(self::getPaymentMode($e)[0], $e['unitPrice'], $e['number']);
			$e['amount'] = self::getAmountByDistributions($e['amountDistribution'], $e['billedDistributions']);

		}

		$e['amountShown'] = SubscriptionPaymentLib::getAmountPlanned($e['amount']);
		$e['amountDistributionShown'] = SubscriptionPaymentLib::getAmountPlanned($e['amountDistribution']);
		$e['calculationShown'] = (
			$e['amountDistributionShown'] === NULL or
			SubscriptionPaymentLib::getAmountPlanned(self::getAmountByDistributions($e['amountDistributionShown'], $e['billedDistributions'])) === $e['amountShown']
		);

	}

	/**
	 * Combien de distributions l'engagement facture, selon le régime d'absence du contrat.
	 *
	 * R-26 et R-27 : en report, retirer une distribution oblige à en désigner une autre et le
	 * montant total ne bouge pas ; en déduction, le retrait retire son montant du total dû. Les
	 * comptes reçus sont ceux des dates encore dans le contrat, pour la raison écrite sur
	 * `fillAmounts()`.
	 *
	 * La règle est ici seule, et les trois écrans qui annoncent un montant la lisent au même point :
	 * la fiche par `fillAmounts()`, le formulaire par la page qui le rend, et le navigateur par le
	 * régime que la garniture lui pose. Elle s'écrivait à trois endroits, et le formulaire était le
	 * seul à l'ignorer : il annonçait 137,50 € pour 11 dates retenues là où la signature en engageait
	 * 162,50, les deux absences étant reportées et non déduites.
	 */
	public static function getBilledDistributions(Contract $eContract, int $kept, int $absent): int {

		$eContract->expects(['absence']);

		return match($eContract['absence']) {
			Contract::POSTPONE => $kept + $absent,
			Contract::DEDUCT => $kept
		};

	}

	/**
	 * Le prix d'une distribution, `$unitPrice × $number`, calculé exactement comme les trois méthodes
	 * qui suivent. Ensemble, elles sont le seul calcul des montants d'une souscription : la fiche,
	 * le formulaire, les échéances, les annonces du producteur et celles d'un changement de formule
	 * les empruntent toutes, et ce qu'un écran dit est donc ce qu'une échéance écrit.
	 *
	 * Le calcul se fait en entiers, à l'échelle que le schéma donne au prix et à la quantité
	 * (`Subscription::unitPrice` et `Subscription::number`), comme
	 * `SubscriptionDistributionProductLib::getAmount()` le fait pour une commande par date. En flottants,
	 * 3 × 3,335 € valait 10,004999… et s'arrondissait à 10,00 € au lieu de 10,01, sur la fiche comme
	 * dans les échéances. Le flottant rendu est le plus proche du décimal exact, que `round()` arrondit
	 * alors juste.
	 *
	 * Une souscription dont la formule n'est pas encore choisie n'a pas de prix (`Subscription::unitPrice`
	 * est nullable, et `prepareFormula()` le laisse vide sans produit) : elle ne facture rien, comme
	 * le produit flottant le rendait.
	 */
	public static function getAmountDistribution(?float $unitPrice, float $number): float {

		if($unitPrice === NULL) {
			return 0.0;
		}

		$mSubscription = Subscription::model();

		$scaleUnitPrice = 10 ** $mSubscription->getPropertyDecimal('unitPrice');
		$scaleNumber = 10 ** $mSubscription->getPropertyDecimal('number');

		return (int)round($unitPrice * $scaleUnitPrice) * (int)round($number * $scaleNumber) / ($scaleUnitPrice * $scaleNumber);

	}

	/**
	 * Le prix d'une distribution (`getAmountDistribution()`) multiplié par un nombre de distributions,
	 * exactement.
	 */
	public static function getAmountByDistributions(float $amountDistribution, int $distributions): float {

		$scale = self::getAmountScale();

		return (int)round($amountDistribution * $scale) * $distributions / $scale;

	}

	/**
	 * La somme exacte de montants, un écart s'écrivant en passant l'opposé du second.
	 */
	public static function getAmountSum(float ...$amounts): float {

		$scale = self::getAmountScale();

		$units = 0;

		foreach($amounts as $amount) {
			$units += (int)round($amount * $scale);
		}

		return $units / $scale;

	}

	/**
	 * L'échelle à laquelle tout montant d'une souscription est exact : un prix multiplié par une
	 * quantité porte les décimales des deux.
	 */
	private static function getAmountScale(): int {

		$mSubscription = Subscription::model();

		return 10 ** ($mSubscription->getPropertyDecimal('unitPrice') + $mSubscription->getPropertyDecimal('number'));

	}

	/**
	 * Ce qu'une souscription neuve annonce avant d'être écrite, posé sur l'élément sans rien écrire :
	 * `amountDistribution`, `billedDistributions` et `amount` comme la fiche les lira, puis
	 * `amountShown`, le montant au centime, `paymentsPlanned`, l'échéancier qu'il se partage, et
	 * `paymentsPlannedByCount`, les cartes du nombre de règlements, une par nombre réel d'échéances.
	 * `amountDistributionShown` et `calculationShown`, que `fillAmounts()` pose, servent les tuiles de
	 * celui qui inscrit.
	 *
	 * Le calcul est celui de la signature et non un calcul qui lui ressemble : la formule passe par
	 * `prepareFormula()`, qui fige le prix et arrondit la quantité de produit comme `create()` les
	 * écrit, et le montant par `fillAmounts()`, que le partage des échéances lit après l'écriture
	 * (`SubscriptionPaymentLib::recalculateBySubscriptions()`). Refait à côté, il annonçait 38,74 €
	 * pour une souscription signée à 39,13 € dès que la formule portait une quantité.
	 *
	 * La préparation se fait sur une copie : `prepareFormula()` remplace les parts saisies par la
	 * quantité de produit, et le formulaire rend encore les parts.
	 *
	 * Une date décochée n'est pas prise, sauf sur un contrat qui en fait une absence
	 * (`Contract::hasAbsencesAtSignature()`) : `$absent` compte alors ces absences, que le report
	 * facture comme les dates retenues. Sans formule ou sans quantité, rien ne se chiffre et tout vaut
	 * `NULL`.
	 *
	 * Les dates servies (`served`, `prepareServed()`) sont posées par l'appelant, avant tout ce qui
	 * peut refuser la saisie : l'échéancier d'une saisie refusée s'annonce sur elles aussi
	 * (`prepareAmountsUnknown()`).
	 */
	public static function prepareAmounts(Subscription $e, \Collection $cDistributionKept, int $absent = 0): void {

		$e->expects(['contract' => ['profile', 'absence'], 'startAt', 'product', 'number', 'paymentCount', 'cContractProduct', 'served']);

		$e['billedDistributions'] = self::getBilledDistributions($e['contract'], $cDistributionKept->count(), $absent);

		// Les dates que le chiffrage compte sont celles que la relecture de la signature nomme
		// (`prepareReview()`), comme `prepareKept()` les pose pour l'écriture.
		$e['cDistributionKept'] = $cDistributionKept;

		$eSubscriptionSigned = clone $e;

		if($e['contract']['profile'] === Contract::ORDER_BY_DATE) {

			$e->expects(['cSubscriptionDistributionProduct']);

			$eSubscriptionSigned['unitPrice'] = NULL;
			$eSubscriptionSigned['orderedInContract'] = SubscriptionDistributionProductLib::getAmountByPaymentMode(self::getPaymentMode($e)[0], $e['cSubscriptionDistributionProduct']);

		} else {

			if($e['product']->empty() or $e['number'] === NULL) {

				self::prepareAmountsUnknown($e);

				return;

			}

			// Le nombre saisi est celui des parts, comme `create()` le reçoit.
			$eSubscriptionSigned['parts'] = $e['number'];

			self::prepareFormula($eSubscriptionSigned, $e['cContractProduct'][$e['product']['id']]);

		}

		self::fillAmounts($eSubscriptionSigned, $cDistributionKept->count(), $absent);

		$e['amountDistribution'] = $eSubscriptionSigned['amountDistribution'];
		$e['amount'] = $eSubscriptionSigned['amount'];
		$e['amountShown'] = $eSubscriptionSigned['amountShown'];
		$e['amountDistributionShown'] = $eSubscriptionSigned['amountDistributionShown'];
		$e['calculationShown'] = $eSubscriptionSigned['calculationShown'];
		$e['paymentsPlanned'] = SubscriptionPaymentLib::getPlanned($e['contract'], $e['amount'], $e['served'], $e['startAt'], $e['paymentCount']);
		$e['paymentsPlannedByCount'] = SubscriptionPaymentLib::getPlannedByCount($e['contract'], $e['amount'], $e['served'], $e['startAt']);

	}

	/**
	 * Ce que la signature engage, en tête de la somme de la marche « La signature »
	 * (`SubscriptionUi::getSubscribeShare()`) : le montant du contrat que `prepareAmounts()` a chiffré,
	 * la cotisation quand une adhésion se renouvelle en signant, et leur total. `NULL` partout où rien
	 * ne se chiffre encore.
	 *
	 * Le tarif de la cotisation arrive de l'appelant, tel que le formulaire le poste, et ne vaut que
	 * s'il est l'un de ceux du collectif que l'adhésion à renouveler a déjà lus
	 * (`MembershipLib::getNewRenewal()`), comme `prepareReviewMembership()` le borne. Sans adhésion à
	 * renouveler, aucune cotisation n'entre, et aucun appelant ne poste alors de tarif.
	 */
	public static function getEngagementShare(Subscription $e, ?int $price = NULL): array {

		$e->expects(['contract' => ['producer' => ['amap']], 'amountShown']);

		$cMembershipPrice = ($e->offsetExists('eMembershipRenewal') and $e['eMembershipRenewal']->notEmpty())
			? $e['eMembershipRenewal']['eConfiguration']['cMembershipPrice']
			: new \Collection();

		return self::getShareByPrice($e['amountShown'], $cMembershipPrice, $price);

	}

	/**
	 * Une somme : le montant `$amount`, la cotisation du tarif `$price` quand il est l'un de
	 * `$cMembershipPrice`, et leur total. Un tarif hors de la liste ne compte pas, et le total reste
	 * inconnu tant que le montant l'est.
	 *
	 * @return array{contract: ?float, membership: ?float, total: ?float}
	 */
	public static function getShareByPrice(?float $amount, \Collection $cMembershipPrice, ?int $price): array {

		$membership = ($price !== NULL and $cMembershipPrice->offsetExists($price)) ? $cMembershipPrice[$price]['amount'] : NULL;

		if($membership === NULL) {
			$total = $amount;
		} else {
			$total = ($amount === NULL) ? NULL : round($amount + $membership, 2);
		}

		return [
			'contract' => $amount,
			'membership' => $membership,
			'total' => $total
		];

	}

	/**
	 * Ce que la relecture de la marche « La signature » nomme et que le formulaire porte à l'instant
	 * d'un geste (`subscription:plannedEnroll`) : les deux adhérents choisis, et si les dates
	 * retenues sont celles que le formulaire coche d'office (`getKeptDefault()`).
	 *
	 * Les fiches postées se relisent parmi les adhérents actifs du collectif du contrat, ceux que la
	 * recherche du champ propose à qui inscrit : un identifiant hors de lui ne nomme personne. Une
	 * seule requête, et aucune tant qu'aucun adhérent n'est choisi.
	 */
	public static function prepareReview(Subscription $e, ?int $customer, ?int $customerSecond): void {

		$e->expects(['contract' => ['producer' => ['amap']], 'cDistributionKept']);

		$ids = array_values(array_filter([$customer, $customerSecond], fn(?int $id) => $id !== NULL));

		$cCustomer = ($ids === [])
			? new \Collection()
			: \selling\Customer::model()
				->select(['id', 'name', 'user'])
				->whereId('IN', $ids)
				->whereStructure($e['contract']['producer']['amap'])
				->whereStatus(\selling\Customer::ACTIVE)
				->whereMergedTo(NULL)
				->getCollection(NULL, NULL, 'id');

		$e['customer'] = ($customer !== NULL and $cCustomer->offsetExists($customer)) ? $cCustomer[$customer] : new \selling\Customer();
		$e['customerSecond'] = ($customerSecond !== NULL and $cCustomer->offsetExists($customerSecond)) ? $cCustomer[$customerSecond] : new \selling\Customer();

		self::prepareReviewKept($e);

	}

	/**
	 * Ce que la relecture dit des dates retenues : `distributionsTotal`, pour nommer « les 46
	 * distributions du contrat » quand elles y sont toutes, et `keptDefault`, vrai quand ce sont celles
	 * que le formulaire coche d'office, que la relecture dit alors « Par défaut ». Une commande par
	 * date ne coche rien d'office, ses dates sont celles qu'on remplit.
	 *
	 * `cDistributionSigned` est ce que la souscription engage : les dates retenues et les absences de
	 * la signature (`prepareAbsent()`), que le report facture toutes, dans l'ordre du calendrier.
	 */
	public static function prepareReviewKept(Subscription $e): void {

		$e->expects(['contract' => ['profile'], 'cDistributionKept', 'cDistributionAbsent', 'cDistributionContract']);

		$e['distributionsTotal'] = self::getDistributionsTotal($e);

		$e['cDistributionSigned'] = self::getRemaining($e)->find(fn(Distribution $eDistribution) => (
			$e['cDistributionKept']->offsetExists($eDistribution['id']) or
			$e['cDistributionAbsent']->offsetExists($eDistribution['id'])
		));

		$e['keptDefault'] = match($e['contract']['profile']) {
			Contract::SEASON_BASKET => (self::getKeptDefault($e['contract'], self::getRemaining($e), self::getAbsencesBefore($e))->getIds() === $e['cDistributionKept']->getIds()),
			Contract::ORDER_BY_DATE => FALSE
		};

	}

	/**
	 * Ce que la relecture de l'adhérent dit de l'adhésion qu'il renouvelle en s'engageant :
	 * `eMembershipPrice`, le tarif que le formulaire poste, et `membershipDefault`, vrai quand c'est
	 * celui que le formulaire coche d'office, que la relecture dit alors « Par défaut ».
	 *
	 * Le tarif posté ne vaut que s'il est l'un de ceux du collectif que l'adhésion à renouveler a lus
	 * (`MembershipLib::getNewRenewal()`), comme `getEngagementShare()` le borne : un identifiant hors
	 * d'eux ne nomme aucun tarif. Sans adhésion à renouveler, ou dans une AMAP sans tarif, il n'y a
	 * aucun tarif à relire.
	 */
	public static function prepareReviewMembership(Subscription $e, ?int $price): void {

		$e->expects(['eMembershipRenewal']);

		$eMembership = $e['eMembershipRenewal'];

		$e['eMembershipPrice'] = new MembershipPrice();
		$e['membershipDefault'] = FALSE;

		if($eMembership->empty() or $price === NULL) {
			return;
		}

		$cMembershipPrice = $eMembership['eConfiguration']['cMembershipPrice'];

		if($cMembershipPrice->offsetExists($price)) {
			$e['eMembershipPrice'] = $cMembershipPrice[$price];
			$e['membershipDefault'] = $e['eMembershipPrice']->is($eMembership['eMembershipPriceChecked']);
		}

	}

	/**
	 * Les dates qu'une souscription pas encore écrite retient, et leur poids, posés en `served` comme
	 * `SubscriptionDistributionLib::fillServedBySubscriptions()` les lira une fois la souscription
	 * écrite : l'échéancier annoncé se cale et se partage sur elles comme l'échéancier écrit. Chaque
	 * date retenue est servie à sa date.
	 *
	 * Un panier de saison pèse un, une date d'une commande par date la somme de ses cases
	 * (`cSubscriptionDistributionProduct`, où chaque date retenue a les siennes).
	 *
	 * Une absence de la signature (`prepareAbsent()`) pèse un panier de plus sur sa date d'accueil,
	 * comme la lecture d'une souscription écrite la sert, et sur sa propre date tant que l'accueil
	 * n'est pas choisi : l'échéancier annoncé compte alors déjà tout ce que le report facture.
	 */
	public static function prepareServed(Subscription $e, \Collection $cDistributionKept): void {

		$e->expects(['contract' => ['profile'], 'cDistributionAbsent']);

		$served = [];

		$serve = function(Distribution $eDistribution, int|float $weight) use (&$served): void {

			$date = $eDistribution['shopDate']['deliveryDate'];
			$served[$date] = ($served[$date] ?? 0) + $weight;

		};

		foreach($cDistributionKept as $eDistribution) {

			$serve($eDistribution, match($e['contract']['profile']) {
				Contract::SEASON_BASKET => 1,
				Contract::ORDER_BY_DATE => SubscriptionDistributionProductLib::getAmount(new \Collection([
					$eDistribution['id'] => $e['cSubscriptionDistributionProduct'][$eDistribution['id']]
				]))
			});

		}

		foreach($e['cDistributionAbsent'] as $eDistribution) {

			$eDistributionHost = $e['postponedTo'][$eDistribution['id']];

			$serve($eDistributionHost->empty() ? $eDistribution : $eDistributionHost, 1);

		}

		ksort($served);

		$e['served'] = $served;

	}

	/**
	 * Les montants du premier rendu du formulaire, avant tout geste (`prepareAmounts()`).
	 *
	 * Une commande par date naît vide, ses chiffres partent de zéro. Un contrat à une seule formule
	 * impose son prix, donc ses chiffres naissent complets ; un contrat qui en propose plusieurs n'en
	 * a aucun tant qu'aucune carte n'est cochée.
	 *
	 * L'adhérent qui souscrit lui-même part alors de la formule la moins chère (planche du thème 13) :
	 * ses chiffres se lisent dès l'ouverture, et le premier choix qu'il change est un prix qu'il voit.
	 * Celui qui inscrit un adhérent choisit pour quelqu'un d'autre, et une formule déjà cochée
	 * pourrait partir sans qu'il l'ait voulue.
	 *
	 * Les dates sont celles que le formulaire garde d'office : celles qu'un maximum laisse de côté ne
	 * sont ni absentes ni payées, elles ne sont pas prises.
	 */
	public static function prepareAmountsNew(Subscription $e, \Collection $cDistributionKept, bool $forOther): void {

		$e->expects(['contract' => ['profile'], 'cContractProduct']);

		// Le formulaire s'ouvre sur les dates qu'il coche d'office, sans aucune décochée.
		self::prepareAbsentNone($e);

		if($e['contract']['profile'] === Contract::ORDER_BY_DATE) {

			$cDistributionOrdered = $cDistributionKept->find(fn(Distribution $eDistribution) => $e['cSubscriptionDistributionProduct']->offsetExists($eDistribution['id']));

			self::prepareServed($e, $cDistributionOrdered);
			self::prepareAmounts($e, $cDistributionOrdered);

			// La reconduction recopie ses cases sans passer par `prepareBySubscription()`, qui pose
			// les chiffres de la grille à chaque geste. Le montant de `prepareAmounts()` compte toutes
			// ces cases (`orderedInContract`), et la rangée « Total » les mêmes. Chacune a sa date dans
			// la grille : `buildRenewal()` ne les pose que sur les dates que `getKeptDefault()` garde
			// parmi celles qui restent.
			SubscriptionDistributionProductLib::fillGridFigures($e, self::getRemaining($e), $e['cSubscriptionDistributionProduct']);

			return;

		}

		// La formule que reprend une reconduction reste cochée (`prepareContinuation()`), et seule une
		// souscription sans formule en reçoit une d'office.
		if($e['product']->empty()) {

			$eContractProduct = ($e['cContractProduct']->count() === 1)
				? $e['cContractProduct']->first()
				: new ContractProduct();

			if($forOther === FALSE and $eContractProduct->empty()) {

				foreach($e['cContractProduct'] as $eContractProductOffered) {

					if($eContractProduct->empty() or $eContractProductOffered['pricePart'] < $eContractProduct['pricePart']) {
						$eContractProduct = $eContractProductOffered;
					}

				}

			}

			if($eContractProduct->notEmpty()) {
				$e['product'] = $eContractProduct['product'];
			}

		}

		self::prepareServed($e, $cDistributionKept);
		self::prepareAmounts($e, $cDistributionKept);

	}

	/**
	 * Ce que le formulaire annonce quand rien ne se chiffre : une formule pas encore choisie, une
	 * quantité en cours de frappe, une saisie refusée. Les dates des échéances s'annoncent quand même.
	 */
	public static function prepareAmountsUnknown(Subscription $e): void {

		$e->expects(['contract' => ['profile'], 'startAt', 'paymentCount', 'served']);

		$e['amountDistribution'] = NULL;
		$e['amountDistributionShown'] = NULL;
		$e['calculationShown'] = TRUE;
		$e['amount'] = NULL;
		$e['amountShown'] = NULL;
		$e['paymentsPlanned'] = SubscriptionPaymentLib::getPlanned($e['contract'], NULL, $e['served'], $e['startAt'], $e['paymentCount']);
		$e['paymentsPlannedByCount'] = SubscriptionPaymentLib::getPlannedByCount($e['contract'], NULL, $e['served'], $e['startAt']);

		if($e['contract']['profile'] === Contract::ORDER_BY_DATE) {
			SubscriptionDistributionProductLib::fillGridFiguresUnknown($e);
		}

	}

	/**
	 * Les montants de ce que le formulaire de souscription porte à l'instant d'un geste
	 * (`prepareAmounts()`), sans rien écrire : la formule, la quantité et les dates cochées d'une
	 * saison de paniers, les cases d'une commande par date.
	 *
	 * Ce que `build()` refuse l'est ici aussi, sur son champ et avant l'envoi : l'appelant pose le
	 * `FailWatch`. Le minimum et le maximum des dates ne se pèsent pas : le compteur les dit pendant
	 * qu'on coche, et l'envoi les refuse.
	 *
	 * Une formule pas encore cochée, une quantité vide ou nulle ne sont pas des saisies refusées mais
	 * des saisies en cours : `build()` poserait son message sous un champ qu'on est en train de
	 * remplir, et « 0,5 » passe par « 0 » le temps d'une frappe. Rien ne se chiffre alors, et l'envoi
	 * garde ses refus (`product.missing`, `number.check`).
	 */
	public static function prepareAmountsByInput(Subscription $e, array $input): void {

		$e->expects(['contract' => ['profile', 'paymentMode'], 'cContractProduct', 'cContractSubscribable']);

		$cDistributionRemaining = self::getRemaining($e);

		self::prepareAbsentNone($e);

		// Le nombre de règlements tranche l'échéancier annoncé, et se juge comme à l'envoi.
		if($e['contract']->asksPaymentCounts()) {
			$e->build(['paymentCount'], $input, new \PropertyList('create'));
		}

		if($e['contract']['profile'] === Contract::ORDER_BY_DATE) {

			$cDistributionKept = SubscriptionDistributionProductLib::prepareBySubscription($e, $cDistributionRemaining, $input);

			self::prepareServed($e, $cDistributionKept);
			self::prepareAmounts($e, $cDistributionKept);

			return;

		}

		$cDistributionKept = self::getKeptByInput($cDistributionRemaining, $input);

		$e['cDistributionKept'] = $cDistributionKept;

		self::prepareAbsent($e, $cDistributionRemaining, $input, FALSE);
		self::prepareServed($e, $cDistributionKept);

		$product = $input['product'] ?? '';
		$number = $input['number'] ?? '';

		$e['product'] = new \product\Product();
		$e['number'] = NULL;

		$typing = (
			$product === '' or
			$number === '' or
			(is_numeric($number) and (float)$number === 0.0)
		);

		if($typing === FALSE) {
			$e->build(['product', 'number'], $input, new \PropertyList('create'));
		} else if($product !== '') {
			// Le produit coché reste lu pendant qu'on saisit ses parts : la relecture de celui qui
			// inscrit le nomme, suivi de ce qui reste à indiquer.
			$e->build(['product'], $input, new \PropertyList('create'));
		}

		self::prepareAmounts($e, $cDistributionKept, $e['cDistributionAbsent']->count());

	}

	/**
	 * Le mode de règlement d'une souscription et son rythme de facture, rendus ensemble.
	 *
	 * Une souscription sans mode suit son contrat pour les deux. Une souscription qui en pose un ne le
	 * suit plus du tout, et son rythme est alors le sien : l'étape `invoicing.missing` l'exige en mode
	 * facture. Hors du mode facture, le rythme n'a pas de sens et vaut `NULL`, quelle que soit la
	 * valeur que la colonne du contrat garde.
	 */
	public static function getPaymentMode(Subscription $e): array {

		$e->expects(['paymentMode', 'invoicing', 'contract' => ['paymentMode', 'invoicing']]);

		[$paymentMode, $invoicing] = ($e['paymentMode'] === NULL)
			? [$e['contract']['paymentMode'], $e['contract']['invoicing']]
			: [$e['paymentMode'], $e['invoicing']];

		return [$paymentMode, ($paymentMode === Contract::INVOICE) ? $invoicing : NULL];

	}

	/**
	 * Les souscriptions de ce contrat qui se règlent par facture, indexées par rythme puis par
	 * identifiant. Le mode se lit souscription par souscription, par `getPaymentMode()` : une
	 * dérogation fait entrer un adhérent d'un contrat réglé à la distribution, ou en fait sortir un
	 * d'un contrat facturé.
	 *
	 * Toutes sauf les brouillons, qui n'ont jamais eu de vente : une souscription résiliée ou arrivée
	 * au terme garde ses ventes livrées, et elles restent à facturer.
	 *
	 * Toutes portent leurs dates servies, `served`
	 * (`SubscriptionDistributionLib::fillServedBySubscriptions()`), que les périodes de facture lisent
	 * (`ContractLib::getInvoicePeriods()`) : à chaque livraison, chaque date servie est une période, et
	 * au mois, un panier reporté après la fin étend la période qui le facture.
	 */
	public static function getInvoicedByContract(Contract $eContract): array {

		$eContract->expects(['id', 'paymentMode', 'invoicing']);

		$cSubscription = Subscription::model()
			->select(['id', 'paymentMode', 'invoicing'])
			->whereContract($eContract)
			->whereStatus('!=', Subscription::DRAFT)
			->getCollection();

		$invoiced = [];
		$cSubscriptionInvoiced = new \Collection();

		foreach($cSubscription as $eSubscription) {

			$eSubscription['contract'] = $eContract;

			[$paymentMode, $invoicing] = self::getPaymentMode($eSubscription);

			if($paymentMode === Contract::INVOICE) {
				$invoiced[$invoicing] ??= new \Collection();
				$invoiced[$invoicing][$eSubscription['id']] = $eSubscription;
				$cSubscriptionInvoiced[$eSubscription['id']] = $eSubscription;
			}

		}

		// Toutes les souscriptions facturées, et non celles d'un rythme : un panier reporté après la fin
		// étend la période de chacun, et sa date d'accueil ne se lit que dans les dates servies. L'écran de
		// facturation n'a que cet appel pour les lire, d'où la distribution relue sur la fiche du contrat.
		if($cSubscriptionInvoiced->notEmpty()) {
			SubscriptionDistributionLib::fillServedBySubscriptions($cSubscriptionInvoiced);
		}

		return $invoiced;

	}

	/**
	 * Le prix et la quantité figés à la création (R-13) : ceux de la ligne du contrat, catalogue
	 * compris, lus une fois et jamais relus ensuite. Le calcul du prix est une règle de
	 * `ContractProduct` et G2 l'appelle, il ne la réécrit pas.
	 *
	 * `unitPrice` est le prix d'une unité du produit, et `number` la quantité de produit de chaque
	 * distribution : ce sont les deux nombres que la vente recopie sur sa ligne, et la préparation du
	 * producteur compte des unités du produit. La quantité est donc celle d'une part, que la formule
	 * porte (« POMME × 2 ») au moment du geste, multipliée par les parts que l'adhérent choisit
	 * (`parts`). Une formule qui laisse sa quantité à l'adhérent compte une unité par part, et
	 * l'adhérent saisit alors directement la quantité de produit.
	 *
	 * Les parts se gardent à côté de la quantité, parce qu'elles ne s'en déduisent pas : le producteur
	 * peut changer la quantité de la formule après la souscription, et une division par la quantité du
	 * jour rendrait un faux nombre de parts au changement de formule comme à la reconduction.
	 *
	 * Sans formule, ni prix ni quantité : une commande par date fige les siens case par case
	 * (`SubscriptionDistributionProduct`).
	 *
	 * `$eContractProduct` est la ligne déjà tarifée quand l'appelant la tient (`cContractProduct`, que
	 * `getProductsByContract()` pose), ce qui épargne ses deux lectures à l'aperçu d'un geste
	 * (`prepareAmounts()`). Vide, elle est relue ici.
	 */
	public static function prepareFormula(Subscription $e, ContractProduct $eContractProduct = new ContractProduct()): void {

		$e->expects(['contract', 'product', 'parts']);

		if($e['product']->empty()) {

			$e['unitPrice'] = NULL;

			return;

		}

		if($eContractProduct->empty()) {

			$eContractProduct = self::getContractProduct($e['contract'], $e['product']);

			ContractProductLib::applyPrices(new \Collection([$eContractProduct]));

		}

		$e['unitPrice'] = $eContractProduct['price'];
		$e['number'] = round($e['parts'] * ContractProductLib::getPartNumber($eContractProduct), 2);

	}

	/**
	 * La ligne du contrat de chaque souscription, en `eContractProduct`, pour les écrans qui nomment la
	 * formule telle que le producteur l'a créée (`SubscriptionUi::getFormula()`). Une lecture pour
	 * toute la collection. Une commande par date n'a pas de formule, et un brouillon peut désigner une
	 * ligne retirée du contrat : les deux reçoivent une ligne vide.
	 */
	public static function fillContractProducts(\Collection $cSubscription): void {

		$cSubscriptionFormula = $cSubscription->find(fn(Subscription $eSubscription) => $eSubscription['product']->notEmpty());

		$ccContractProduct = $cSubscriptionFormula->empty()
			? new \Collection()
			: ContractProduct::model()
				->select(['contract', 'product', 'number'])
				->whereContract('IN', $cSubscriptionFormula->getColumnCollection('contract')->getIds())
				->whereProduct('IN', $cSubscriptionFormula->getColumnCollection('product')->getIds())
				->getCollection(index: ['contract', 'product']);

		foreach($cSubscription as $eSubscription) {

			$contractId = $eSubscription['contract']['id'];

			$eSubscription['eContractProduct'] = (
				$eSubscription['product']->notEmpty() and
				$ccContractProduct->offsetExists($contractId) and
				$ccContractProduct[$contractId]->offsetExists($eSubscription['product']['id'])
			)
				? $ccContractProduct[$contractId][$eSubscription['product']['id']]
				: new ContractProduct();

		}

	}

	private static function getContractProduct(Contract $eContract, \product\Product $eProduct): ContractProduct {

		return ContractProduct::model()
			->select(ContractProduct::getSelection())
			->whereContract($eContract)
			->whereProduct($eProduct)
			->get();

	}

	/**
	 * Une souscription naît avec ses dates, brouillon compris : une ligne par date que sa période
	 * laisse, retenue ou écartée selon ce que le formulaire a coché. Ses échéances naissent avec elle
	 * (RB1), et la signature les repose.
	 *
	 * C'est ce qui donne au brouillon les dates qu'on lui a données. Semées à la signature comme
	 * auparavant, elles étaient reconstruites depuis la période et le calendrier du contrat, donc
	 * tout ce qui avait été décoché revenait ; et entre-temps la liste du contrat, qui lit la base,
	 * écrivait zéro là où la fiche, qui recalculait, en annonçait treize.
	 *
	 * ⚠️ Les écritures sont atomiques parce qu'une souscription sans ses dates n'est pas une
	 * souscription : sa fiche l'annoncerait vide et sa signature la figerait telle quelle.
	 * `ModulePage::doCreate()` n'ouvre aucune transaction, celle-ci est donc la première.
	 *
	 * Les dates d'échéance se relisent sur le contrat : `build()` ne laisse sur `contract` que
	 * l'identifiant posté. Le profil aussi, pour la même raison : une commande par date écrit sa
	 * grille sous les dates qu'elle retient. Et le mode de règlement, posé sur la souscription, qui
	 * dit avec sa dérogation si elle se règle par la cagnotte, sans échéance.
	 *
	 * `$byMember` dit que l'adhérent souscrit lui-même (`subscribe()`) : ses refus lui parlent de sa
	 * propre commande.
	 */
	public static function create(Subscription $e, bool $byMember = FALSE, Membership $eMembershipRenewal = new Membership()): void {

		$fw = new \FailWatch();

		self::checkCreate($e, $byMember);

		$fw->validate();

		$eContract = ContractLib::getById($e['contract']['id'], self::getContractWritten());

		// La transaction s'ouvre avant la fiche chez le producteur : une souscription refusée sous le
		// verrou ne laisse pas de fiche derrière elle.
		Subscription::model()->beginTransaction();

			// Une souscription qui naît signée prend une place, et la compte sous le verrou du contrat
			// comme une signature (`sign()`) : celle que `build()` a comptée libre a pu partir depuis.
			// Elle naît signée quand l'adhérent souscrit lui-même (`subscribe()`), et la place qu'on lui
			// propose lui revient, ou quand celui qui l'inscrit signe pour lui (`signCreate()`). Le
			// brouillon que l'adhérent se crée (`doCreate`) passe aussi sous le verrou, pour l'étape
			// `contract.held` : deux brouillons nés ensemble se signeraient ensuite l'un après l'autre.
			if(
				$e['status'] === Subscription::SIGNED or
				self::isSubscribedByOnline($e)
			) {

				self::lockContracts(new \Collection([$eContract['id'] => $eContract]));

				if(self::checkLocked($e, $eContract) === FALSE) {
					Subscription::model()->commit();
					return;
				}

			}

			self::write($e, $eContract);

			if($eMembershipRenewal->notEmpty()) {
				self::createMembershipRenewal($eMembershipRenewal, $e->getMembershipDate());
			}

		Subscription::model()->commit();

	}

	/**
	 * Ce qui se juge d'une souscription avant toute transaction, sans rien écrire.
	 *
	 * Le refus des dates que la vente de l'adhérent ne servira pas tombe avant toute écriture, la
	 * fiche chez le producteur comprise : `ModulePage::doCreate()` ne relit les refus qu'après
	 * `create()`, et une fiche créée pour une souscription refusée resterait chez le producteur.
	 */
	public static function checkCreate(Subscription $e, bool $byMember): void {

		$e->expects(['contract', 'status', 'paymentMode', 'invoicing', 'cDistributionKept']);

		self::prepareCustomerProducer($e);
		self::checkKeptPreparing($e, $byMember);

	}

	/** Ce que `write()` et `checkLocked()` lisent du contrat. */
	private static function getContractWritten(): array {
		return ['id', 'places', 'producer', 'profile', 'startAt', 'endAt', 'paymentDates', 'paymentMode', 'invoicing'];
	}

	/**
	 * Les verrous des contrats qui vont prendre une place, posés en une seule lecture et par identifiant
	 * croissant : deux envois qui se croisent sur les mêmes contrats les prennent dans le même ordre,
	 * et l'un attend l'autre au lieu de s'interbloquer.
	 *
	 * ⚠️ La lecture doit être la première de sa transaction, pour la même raison que
	 * `getPlacesLeftForUpdate()` : en REPEATABLE READ, l'instantané se fige à la première lecture, et
	 * un compte fait après l'attente le serait sur l'état d'avant le commit de l'autre envoi.
	 */
	private static function lockContracts(\Collection $cContract): void {

		self::lockContractsWhere(new ContractModel()->whereId('IN', $cContract));

	}

	/**
	 * Les verrous de tous les contrats d'un producteur, sous la même forme que `lockContracts()` :
	 * une écriture qui retire ses dates sérialise ainsi les signatures et les souscriptions qui
	 * prennent une place sur ses contrats (`DistributionHolderLib::synchronizeByProducer()`).
	 */
	public static function lockContractsByProducer(Producer $eProducer): void {

		self::lockContractsWhere(new ContractModel()->whereProducer($eProducer));

	}

	private static function lockContractsWhere(ContractModel $mContract): void {

		$mContract
			->select('id')
			->sort(['id' => SORT_ASC])
			->option('for-update')
			->getCollection();

	}

	/**
	 * Vrai quand la personne engagée est celle qui souscrit, hors changement de formule, où elle tient
	 * le contrat par l'ancienne souscription.
	 */
	private static function isSubscribedByOnline(Subscription $e): bool {

		$e->expects(['customer', 'cCustomerOnline', 'eSubscriptionReplaced']);

		return (
			$e['cCustomerOnline']->offsetExists($e['customer']['id']) and
			$e['eSubscriptionReplaced']->empty()
		);

	}

	/**
	 * Ce que `build()` a jugé sur l'état d'avant le verrou de `lockContracts()`, relu sous lui : le
	 * contrat déjà tenu par qui se souscrit, puis les places et le minimum d'absences d'une souscription
	 * qui naît signée. Rien ne s'écrit : `FALSE` dit qu'un refus est tombé, et l'appelant referme la
	 * transaction sans écrire.
	 */
	private static function checkLocked(Subscription $e, Contract $eContract): bool {

		$cCustomerHolder = new \Collection([$e['customer']]);

		if(
			self::isSubscribedByOnline($e) and
			self::getCustomersHoldingByContract($eContract, $cCustomerHolder)->notEmpty()
		) {
			Subscription::fail('contract.held');
			return FALSE;
		}

		if($e['status'] !== Subscription::SIGNED) {
			return TRUE;
		}

		$placesLeft = self::getPlacesLeft($eContract, $cCustomerHolder);
		$places = self::getPlacesByFormula($e['cContractProduct'], $e['product'], $e['number']);

		if($placesLeft !== NULL and $placesLeft <= 0) {
			Subscription::fail('contract.full');
			return FALSE;
		}

		if($placesLeft !== NULL and $placesLeft < $places) {
			Subscription::fail('number.full', ['placesLeft' => $placesLeft]);
			return FALSE;
		}

		$placeFreeFrom = self::getPlaceFreeFrom($eContract, $cCustomerHolder, $places);

		if(
			$placeFreeFrom !== NULL and
			$e['cDistributionKept']->find(fn(Distribution $eDistribution) => ($eDistribution['shopDate']['deliveryDate'] < $placeFreeFrom))->notEmpty()
		) {
			Subscription::fail('contract.freeFrom', ['date' => $placeFreeFrom]);
			return FALSE;
		}

		$keptAbove = self::getKeptAboveAbsencesMin($e, $eContract, $e['cDistributionKept']->getIds());

		if($keptAbove > 0) {
			Subscription::fail('kept.absencesMin', ['minimum' => $eContract['absencesMin'], 'missing' => $keptAbove], wrapper: 'kept');
			return FALSE;
		}

		return TRUE;

	}

	/**
	 * Les écritures d'une souscription jugée, dans la transaction de l'appelant, qui ne l'ouvre ni ne la
	 * referme : `subscribeSelection()` en enchaîne plusieurs avant un seul commit.
	 */
	private static function write(Subscription $e, Contract $eContract): void {

		if($e['customerProducer']->empty()) {
			self::createCustomerProducer($e);
		}

		self::prepareSecond($e, []);

		// Le nombre posté est celui des parts, `number` reçoit la quantité de produit qu'elles donnent.
		$e['parts'] = $e['number'];

		self::prepareFormula($e);

		$e['contract'] = $eContract;

		// Une absence de la signature reste une date de la souscription : elle ne compte pas dans
		// `absencesSigned`, sa ligne `ABSENT` la compte déjà contre le maximum (`getAbsencesLeft()`).
		if($e['status'] === Subscription::SIGNED) {
			self::prepareAbsences($e, array_merge($e['cDistributionKept']->getIds(), $e['cDistributionAbsent']->getIds()));
		}

		parent::create($e);

		$cSubscriptionDistribution = SubscriptionDistributionLib::createBySubscription($e, $e['cDistributionKept']);

		SubscriptionDistributionLib::createAbsentBySubscription($e, $e['cDistributionAbsent'], $e['postponedTo']);

		if($eContract['profile'] === Contract::ORDER_BY_DATE) {
			SubscriptionDistributionProductLib::createBySubscription($e, $cSubscriptionDistribution);
		}

		SubscriptionPaymentLib::createBySubscription($e, $eContract);

		if($e['status'] === Subscription::SIGNED) {
			WalletLib::enableBySubscription($e);
			ContractWaitingLib::take($eContract, $e['customer']);
		}

	}

	/**
	 * Une souscription qui part emporte ses dates et ses échéances, une par une et par leur Lib, puis
	 * l'accord d'un changement de formule qui l'a ouverte (`SubscriptionRequestLib::withdrawByNew()`).
	 *
	 * `acceptDelete()` ne laisse supprimer qu'un brouillon, et un brouillon ne portait aucune ligne
	 * tant que le semis attendait la signature : la cascade n'avait donc rien à faire. Elle en a
	 * maintenant, et sans elle `doDelete` laisserait derrière lui des dates rattachées à une
	 * souscription qui n'existe plus.
	 *
	 * Le brouillon s'écrit avant sa demande, dans l'ordre de la signature (`SubscriptionRequestLib::sign()`) :
	 * `doDelete` ne tient pas l'AMAP, et deux gestes qui les écriraient dans l'ordre inverse pourraient
	 * s'attendre l'un l'autre.
	 */
	public static function delete(Subscription $e): void {

		Subscription::model()->beginTransaction();

			SubscriptionDistributionLib::deleteBySubscription($e);
			SubscriptionPaymentLib::deleteBySubscription($e);

			parent::delete($e);

			SubscriptionRequestLib::withdrawByNew($e);

		Subscription::model()->commit();

	}

	/**
	 * Le prix et la quantité suivent la formule (`prepareFormula()`), et le prix ne se poste jamais : `unitPrice` est absent des deux listes de
	 * propriétés construites, parce que la ligne du contrat le donne et que l'adhérent ne le choisit
	 * pas. Changer de formule sans le refiger laissait donc le prix de l'ancienne sur la souscription,
	 * alors que le panneau qui porte le geste promet le contraire à l'écran, et tous les montants de
	 * la fiche en découlent.
	 *
	 * La formule, le nombre de parts et le prix font le montant, et le mode de règlement dit si la
	 * souscription a des échéances : chacun refait les échéances dans la même transaction.
	 */
	/**
	 * Le partage suit le second adhérent : sans lui, il n'y a rien à partager ; avec lui, le retrait
	 * est celui qui a été choisi, l'un ou l'autre à défaut, et le titulaire règle seul tant que le
	 * règlement à deux n'existe pas. Quand la même personne reste, son retrait et son premier jeudi
	 * partagé se gardent : l'alternance ne repart pas de zéro à chaque enregistrement de la fiche, ni
	 * au changement de formule, qui reprend ceux de la souscription qu'il remplace.
	 * Le premier jeudi partagé se pose toujours, d'où se compte l'alternance du retrait : le premier
	 * jeudi d'une souscription neuve, et à l'arrivée d'une autre personne sur une souscription qui
	 * existe déjà, son premier jeudi encore livré. Quand il n'en reste aucun, le partage commence le
	 * jour de la désignation, et tous les jeudis de la souscription restent au titulaire.
	 *
	 * L'annonce d'un départ (`leaveShare()`) tombe à l'arrivée d'un second adhérent : le titulaire n'a
	 * plus à lire que le précédent est parti.
	 *
	 * @return array les propriétés à écrire, celles du partage ajoutées
	 */
	private static function prepareSecond(Subscription $e, array $properties): array {

		$e->expects(['customerSecond']);

		if($e['customerSecond']->empty()) {

			$e['secondPickup'] = NULL;
			$e['secondPayment'] = NULL;
			$e['secondFrom'] = NULL;

		} else {

			if($e->exists()) {

				$eSubscriptionStored = Subscription::model()
					->select(['customerSecond', 'secondPickup', 'secondFrom'])
					->whereId($e)
					->get();

				$eSubscriptionShared = $eSubscriptionStored['customerSecond']->is($e['customerSecond']) ? $eSubscriptionStored : new Subscription();

			} else {

				// Un changement de formule continue le partage de la souscription qu'il remplace, avec
				// le même second adhérent. Le même premier jeudi partagé suffit à ce que chaque jeudi
				// revienne à celui à qui il revenait : l'alternance se compte sur les jeudis du contrat
				// (`SubscriptionDistributionLib::fillPickupDates()`), pas sur ceux de la souscription.
				$eSubscriptionReplaced = $e['eSubscriptionReplaced'];

				$eSubscriptionShared = ($eSubscriptionReplaced->notEmpty() and $eSubscriptionReplaced['customerSecond']->is($e['customerSecond'])) ? $eSubscriptionReplaced : new Subscription();

			}

			if(in_array('secondPickup', $properties, TRUE) === FALSE) {
				$e['secondPickup'] = $eSubscriptionShared->notEmpty() ? $eSubscriptionShared['secondPickup'] : Subscription::EITHER;
			} else if($e['secondPickup'] === NULL) {
				$e['secondPickup'] = Subscription::EITHER;
			}

			$e['secondPayment'] = Subscription::HOLDER;

			$e['secondLeftName'] = NULL;
			$e['secondLeftAt'] = NULL;
			$properties = [...$properties, 'secondLeftName', 'secondLeftAt'];

			if($eSubscriptionShared->notEmpty()) {
				$e['secondFrom'] = $eSubscriptionShared['secondFrom'];
			} else if($e->exists()) {
				$e['secondFrom'] = SubscriptionDistributionLib::getFirstDateFrom($e, \Clock::date()) ?? \Clock::date();
			} else {
				$e['secondFrom'] = self::getFirstKept($e);
			}

		}

		return array_values(array_unique([...$properties, 'secondPickup', 'secondPayment', 'secondFrom']));

	}

	/**
	 * Le premier jeudi d'une souscription neuve, parmi les dates qu'elle retient. Sans date retenue, il
	 * n'y a aucun jeudi à partager, et le partage commence le jour même.
	 */
	private static function getFirstKept(Subscription $e): string {

		$e->expects(['cDistributionKept']);

		$dates = $e['cDistributionKept']->makeArray(fn(Distribution $eDistribution) => $eDistribution['shopDate']['deliveryDate']);

		return ($dates === []) ? \Clock::date() : min($dates);

	}

	/**
	 * Le second adhérent quitte le partage : la souscription revient au seul titulaire, qui retire tous
	 * les paniers à venir, et garde le nom de celui qui part et le jour de son départ pour l'annoncer
	 * au titulaire sur sa fiche (arbitrage sur G10-11, prévenu à l'écran seulement). Le nom se
	 * garde écrit et non par sa fiche, qui peut être fusionnée ou retirée avant que l'annonce soit lue.
	 */
	public static function leaveShare(Subscription $e): void {

		$e->expects(['customerSecond' => ['firstName', 'lastName', 'name']]);

		$e['secondLeftName'] = $e['customerSecond']->getName();
		$e['secondLeftAt'] = \Clock::date();
		$e['customerSecond'] = new \selling\Customer();

		self::update($e, ['customerSecond', 'secondLeftName', 'secondLeftAt']);

	}

	/** Le titulaire ferme l'annonce du départ, qui ne revient pas. */
	public static function dismissShareLeft(Subscription $e): void {

		$e['secondLeftName'] = NULL;
		$e['secondLeftAt'] = NULL;

		self::update($e, ['secondLeftName', 'secondLeftAt']);

	}

	public static function update(Subscription $e, array $properties): void {

		// `side` et `notify` n'ont pas de colonne : ils disent quel côté fait le geste et si l'adhérent en
		// est prévenu (`Subscription::properties()`), et sortent de la liste avant toute écriture. Ce
		// qu'ils décident se lit après le `commit()`, sur la souscription d'avant le geste, que l'e-mail
		// compare à la nouvelle.
		$byAmap = (in_array('side', $properties, TRUE) and $e['side'] === Subscription::AMAP);
		$properties = array_values(array_diff($properties, ['side', 'notify']));

		$eSubscriptionByAmap = $byAmap ? self::getForMailByAmap($e) : new Subscription();

		if(in_array('customerSecond', $properties, TRUE)) {
			$properties = self::prepareSecond($e, $properties);
		}

		$formula = FALSE;

		// Un nombre posté est celui des parts, comme à la création. Sans lui, un changement de formule
		// garde les parts enregistrées : la quantité se recalcule sur la formule choisie, à sa quantité
		// du jour.
		if(array_intersect(['product', 'number'], $properties) !== []) {

			$e->expects(['status', 'customer', 'contract' => ['places'], 'product', 'parts', 'cContractProduct']);

			if(in_array('number', $properties, TRUE)) {
				$e['parts'] = $e['number'];
			}

			self::prepareFormula($e);

			$properties = array_values(array_unique([...$properties, 'parts', 'unitPrice', 'number']));

			$formula = TRUE;

		}

		// Le nombre d'échéances ne se lit que sous l'échéancier (`SubscriptionPaymentLib::getDueDatesCounted()`) :
		// les cartes restent postées sous un autre mode, et le nombre de la souscription ne bouge pas.
		if(
			in_array('paymentCount', $properties, TRUE) and
			$e['paymentMode'] !== NULL and
			Contract::isScheduleMode($e['paymentMode']) === FALSE
		) {
			$properties = array_values(array_diff($properties, ['paymentCount']));
		}

		if(array_intersect(['unitPrice', 'number', 'paymentMode', 'invoicing', 'paymentCount'], $properties) === []) {
			parent::update($e, $properties);
			return;
		}

		$derogated = (array_intersect(['paymentMode', 'invoicing'], $properties) !== []);
		$scheduleBefore = $derogated ? self::getScheduleInBase($e) : NULL;

		Subscription::model()->beginTransaction();

			// Les ventes se relisent sous le verrou de la souscription, et la souscription d'avant le
			// geste avec elles, `build()` ayant déjà posé sur l'élément la formule et le nombre postés :
			// deux changements simultanés refont alors les lignes l'un après l'autre, et le second part
			// de ce que le premier a écrit au lieu de le compter une seconde fois.
			if($formula) {

				// Une souscription signée qui prend plus de places en prend sous le verrou du contrat,
				// comme une signature (`sign()`), et avant celui de la souscription, dans le même ordre :
				// sa première lecture de la transaction. Le verrou se prend aussi sur un brouillon, que
				// sa signature peut faire passer à signé entre la lecture de l'élément et ce geste : son
				// statut, comme ses places d'avant, se relit sous les verrous, ce que `build()` a pesé
				// (`number.full`) ayant pu changer depuis.
				$placesLeft = self::getPlacesLeftForUpdate($e['contract'], new \Collection([$e['customer']]));

				$eSubscriptionBefore = Subscription::model()
					->select(['status', 'product', 'unitPrice', 'number', 'places' => new \Sql(self::getPlacesSql(), 'int')])
					->whereId($e['id'])
					->getForUpdate();

				$placesAdded = self::getPlacesByFormula($e['cContractProduct'], $e['product'], $e['parts']) - $eSubscriptionBefore['places'];

				if($eSubscriptionBefore['status'] === Subscription::SIGNED and $placesLeft !== NULL and $placesAdded > 0 and $placesLeft < $placesAdded) {

					Subscription::fail('number.full', ['placesLeft' => $placesLeft]);

					// Rien n'est encore écrit : `commit()` referme la transaction, et `rollBack()` viderait
					// la pile de l'appelant.
					Subscription::model()->commit();

					return;

				}

				$cSaleFormula = SaleLib::prepareSubscriptionFormula($e, $eSubscriptionBefore);

			}

			// L'étape `paymentMode.paid` a jugé avant la transaction : la note d'une échéance validée
			// depuis se voit derrière ses verrous.
			if(
				in_array('paymentMode', $properties, TRUE) and
				SubscriptionPaymentLib::hasPaidByModeChange(new SubscriptionModel()->whereId($e), fn(Subscription $eSubscription) => $e['paymentMode'] ?? $eSubscription['contract']['paymentMode'], TRUE)
			) {

				Subscription::fail('paymentMode.paid');

				Subscription::model()->commit();

				return;

			}

			if(
				in_array('paymentCount', $properties, TRUE) and
				SubscriptionPaymentLib::changeCount($e) === FALSE
			) {

				Subscription::fail('paymentCount.kept');

				Subscription::model()->commit();

				return;

			}

			parent::update($e, $properties);

			if($formula) {
				SaleLib::updateSubscriptionFormula($cSaleFormula);
			}

			// Une dérogation qui change le calendrier de la souscription (`SubscriptionPaymentLib::getSchedule()`)
			// repose ses échéances à venir (`SubscriptionPaymentLib::synchronizeUpcomingBySubscription()`) :
			// la cagnotte et la facture n'ont aucune échéance, une souscription qui en sort se règle aux
			// dates du contrat. Comparé sur la base, comme le
			// contrat (`ContractLib::update()`) : le panneau poste le mode à chaque enregistrement, et
			// reposer sans changement ramènerait au jour même les échéances dont la date est passée
			// depuis la pose.
			if($derogated and self::getScheduleInBase($e) !== $scheduleBefore) {
				self::synchronizePayments($e);
			}

			SubscriptionPaymentLib::recalculateBySubscriptions(new \Collection([$e]));

			if(in_array('paymentMode', $properties, TRUE)) {
				WalletLib::enableByDerogation($e);
			}

		Subscription::model()->commit();

		// Les deux gestes du bureau passent toujours par cette transaction : la formule y ajoute `number`,
		// le règlement y porte `paymentMode`. Le compte reste sur l'élément, `update()` ne rendant rien
		// à `doUpdateProperties()`.
		$e['notified'] = $byAmap
			? self::notifyByAmap($eSubscriptionByAmap, $derogated ? self::BY_AMAP_PAYMENT : self::BY_AMAP_PRODUCT, $e['notify'])
			: 0;

	}

	/**
	 * Le bureau de l'AMAP a résilié la souscription, changé sa formule ou son règlement : le producteur
	 * en est toujours prévenu, au nom de l'AMAP, parce que le bureau a agi sur ce qu'il livre et
	 * facture ; l'adhérent l'est quand le bureau l'a choisi. Rend le nombre de courriels remis.
	 *
	 * `$eSubscriptionBefore` est la souscription lue avant le geste par `getForMailByAmap()` : la
	 * formule et le règlement se disent par leur avant et leur après, la résiliation par ce qu'elle a
	 * posé, relu ici.
	 */
	public static function notifyByAmap(Subscription $eSubscriptionBefore, string $gesture, bool $notifyCustomer): int {

		$eSubscription = self::getForMailByAmap($eSubscriptionBefore);
		$eSubscription['eSubscriptionBefore'] = $eSubscriptionBefore;

		// Le panneau poste la formule ou le mode à chaque enregistrement : un envoi sans changement dirait
		// « Avant » et « Désormais » à l'identique.
		$changed = match($gesture) {
			self::BY_AMAP_CANCEL => TRUE,
			self::BY_AMAP_PRODUCT => (
				$eSubscription['product']->is($eSubscriptionBefore['product']) === FALSE or
				$eSubscription['number'] !== $eSubscriptionBefore['number'] or
				$eSubscription['parts'] !== $eSubscriptionBefore['parts']
			),
			self::BY_AMAP_PAYMENT => ($eSubscription['payment'] !== $eSubscriptionBefore['payment'])
		};

		if($changed === FALSE) {
			return 0;
		}

		$eStructureAmap = $eSubscription['contract']['producer']['amap'];
		$eStructureProducer = $eSubscription['contract']['producer']['producer'];

		$sent = 0;

		if($eStructureProducer['legalEmail'] !== NULL) {

			new \mail\SendLib()
				->setStructure($eStructureAmap)
				->setFromName($eStructureAmap['name'])
				->setTo($eStructureProducer['legalEmail'])
				->setReplyTo($eStructureAmap['legalEmail'])
				->setContent(...MailUi::getSubscriptionByAmapProducerMail($eSubscription, $gesture))
				->send();

			$sent++;

		}

		if($notifyCustomer and $eSubscription['customer']['email'] !== NULL) {

			new \mail\SendLib()
				->setStructure($eStructureAmap)
				->setCustomer($eSubscription['customer'])
				->setFromName($eStructureAmap['name'])
				->setTo($eSubscription['customer']['email'])
				->setReplyTo($eStructureAmap['legalEmail'])
				->setContent(...MailUi::getSubscriptionByAmapCustomerMail($eSubscription, $gesture))
				->send();

			$sent++;

		}

		return $sent;

	}

	/**
	 * La souscription telle que les courriels d'un geste du bureau la lisent : les deux structures
	 * entières, l'AMAP signant et la structure productrice recevant, la ligne du contrat qui nomme la
	 * formule (`SubscriptionUi::getFormula()`), et le règlement en vigueur, celui du contrat quand la
	 * souscription n'y déroge pas.
	 */
	public static function getForMailByAmap(Subscription $e): Subscription {

		$properties = Subscription::getSelection();
		$properties['contract']['producer']['producer'] = \structure\StructureElement::getSelection();
		$properties['contract']['producer']['amap'] = \structure\StructureElement::getSelection();

		$eSubscription = self::getById($e['id'], $properties);

		self::fillContractProducts(new \Collection([$eSubscription]));

		$eSubscription['payment'] = self::getPaymentMode($eSubscription);

		return $eSubscription;

	}

	/**
	 * Le calendrier d'échéances de la souscription selon ce que la base porte, dérogation et mode du
	 * contrat ensemble (`getPaymentMode()`).
	 */
	private static function getScheduleInBase(Subscription $e): ?array {

		$e->expects(['id']);

		$eSubscriptionRead = self::getById($e['id'], ['paymentMode', 'invoicing', 'contract' => ['paymentMode', 'invoicing', 'endAt', 'paymentDates']]);

		return SubscriptionPaymentLib::getSchedule($eSubscriptionRead['contract'], self::getPaymentMode($eSubscriptionRead)[0]);

	}

	/**
	 * Les deux souscriptions d'un changement de formule gardent leurs échéances, comme au changement
	 * du contrat (`SubscriptionPaymentLib::synchronizeByContract()`) : la signature a reporté sur la
	 * nouvelle ce que l'ancienne devait encore, et les reposer sur le calendrier du contrat effacerait
	 * ce qu'elle a convenu avec le producteur.
	 *
	 * Le calendrier qui change par une dérogation ne reprend que les échéances à venir non réglées
	 * (`SubscriptionPaymentLib::synchronizeUpcomingBySubscription()`) : une échéance passée garde sa
	 * date et son montant.
	 */
	private static function synchronizePayments(Subscription $e): void {

		$eSubscriptionRead = Subscription::model()
			->select(['id', 'paymentMode', 'invoicing', 'contract' => ['startAt', 'endAt', 'paymentMode', 'invoicing', 'paymentDates']])
			->whereId($e)
			->where('NOT '.SubscriptionRequestLib::getReplacedSql())
			->where('NOT '.SubscriptionRequestLib::getReplacingSql())
			->get();

		if($eSubscriptionRead->empty()) {
			return;
		}

		SubscriptionPaymentLib::synchronizeUpcomingBySubscription($eSubscriptionRead, $eSubscriptionRead['contract']);

	}

	/**
	 * La souscription neuve de la cible, que chaque ligne reconduite recopie : les listes que lisent
	 * les étapes de `properties()` sont celles du contrat, pas de l'adhérent, et les relire à chaque
	 * ligne coûterait sept requêtes par adhérent.
	 *
	 * `cCustomerTaken` s'y ajoute : les adhérents qui ont déjà une souscription sur la cible, que la
	 * reconduction écarte. C'est ce qui rend le geste rejouable sans doublon, aucune étape de la
	 * création ne refusant un second engagement de la même personne (R-18 l'autorise).
	 */
	public static function getNewForRenewal(Contract $eContractTo): Subscription {

		$eContractTo->expects(['producer' => ['amap']]);

		return self::getNewForRenewalCollection(new \Collection([$eContractTo['id'] => $eContractTo]), self::getSubscribableByAmap($eContractTo['producer']['amap']))[$eContractTo['id']];

	}

	/**
	 * `getNewForRenewal()` pour plusieurs cibles du même collectif, indexée par contrat, en un nombre
	 * de requêtes qui ne dépend pas du nombre de cibles (`prepareCreateCollection()`).
	 */
	public static function getNewForRenewalCollection(\Collection $cContractTo, \Collection $cContractSubscribable): \Collection {

		$cSubscription = new \Collection();

		foreach($cContractTo as $eContractTo) {
			$cSubscription[$eContractTo['id']] = self::getNew($eContractTo);
		}

		if($cContractTo->empty()) {
			return $cSubscription;
		}

		$eContractFirst = $cContractTo->first();
		$eContractFirst->expects(['producer' => ['amap']]);

		self::prepareCreateCollection($cSubscription, $eContractFirst['producer']['amap'], $cContractSubscribable);

		$customersTaken = self::getCustomersByContracts($cContractTo);

		foreach($cSubscription as $contractId => $e) {
			$e['cCustomerTaken'] = $customersTaken[$contractId];
		}

		return $cSubscription;

	}

	/**
	 * Pourquoi la cible ne reçoit aucune souscription reconduite, ou `NULL`. Le refus vaut pour toutes
	 * les lignes d'un coup, il se dit donc une fois et à la place du rapport.
	 *
	 * La liste des souscriptibles est celle que `prepareCreate()` a lue pour le producteur, délai de
	 * gestion compris : c'est elle que l'étape `contract.subscribable` pèsera ensuite.
	 */
	public static function getRenewRefusal(Subscription $eSubscriptionNew): ?string {

		$eSubscriptionNew->expects(['contract' => ['status'], 'cContractSubscribable', 'placesLeft']);

		if($eSubscriptionNew['contract']['status'] === Contract::DRAFT) {
			return self::RENEW_DRAFT;
		}

		// Chaque brouillon reconduit est une souscription qui naît, et `renew()` l'écrit par `create()`
		// sans repasser la porte de la création : elle se pèse ici, une fois pour toutes les lignes.
		// Le contrat archivé étant déjà refusé par `acceptRenew()`, ce qu'elle refuse ici est le
		// collectif fermé.
		if($eSubscriptionNew->acceptCreate() === FALSE) {
			return self::RENEW_COLLECTIVE_CLOSED;
		}

		if($eSubscriptionNew['cContractSubscribable']->offsetExists($eSubscriptionNew['contract']['id']) === FALSE) {
			return self::RENEW_CLOSED;
		}

		// Le même test que `sign()`, qui refuse dès zéro : des places ramenées sous le nombre de
		// signées en laissent un nombre négatif.
		if($eSubscriptionNew['placesLeft'] !== NULL and $eSubscriptionNew['placesLeft'] <= 0) {
			return self::RENEW_FULL;
		}

		if(self::getRemaining($eSubscriptionNew)->empty()) {
			return self::RENEW_UNDATED;
		}

		return NULL;

	}

	/**
	 * Le rapport de reconduction, avant toute écriture : chaque engagement signé ou arrivé au terme
	 * de la source, avec ce qu'il deviendra sur la cible (`renewal`). Une ligne reprise porte la
	 * souscription construite (`eSubscriptionRenewed`) et la formule retrouvée (`eProductRenewed`), ou
	 * pour une commande par date les cases reprises (`cSubscriptionDistributionProductRenewed`). Une
	 * ligne écartée faute de produit nomme celui qui manque (`eProductMissing`).
	 *
	 * Rien ne se reprend de la saison passée que la personne, la formule, le nombre de parts, le
	 * point et le second adhérent : les dates sont toutes celles qui restent à la cible, sans les
	 * absences d'avant, et le prix comme les échéances sont ceux de la cible, posés par `create()`.
	 *
	 * Une commande par date reprend sa dernière commande à la place de la formule : les produits de
	 * sa dernière date retenue, retrouvés sur la cible comme une formule (`getRenewalProduct()`), et
	 * leurs quantités, posés sur chaque date qui reste à la cible. La dernière et non la première :
	 * c'est la plus proche de ce que l'adhérent prend aujourd'hui, et il la corrige ensuite date par
	 * date dans sa grille.
	 *
	 * ⚠️ Chaque ligne construit sous son propre `FailWatch`, et un refus de ligne est un résultat, pas
	 * une erreur. Mais un `FailWatch` ouvert par l'appelant compterait ces refus : le rapport se lit
	 * donc **avant** d'en ouvrir un (`page/contract.p.php`, `doRenew`).
	 */
	public static function getRenewal(Contract $eContractFrom, Subscription $eSubscriptionNew): \Collection {

		$eSubscriptionNew->expects(['cDistributionContract']);

		$cSubscriptionFrom = Subscription::model()
			->select(self::getRenewalSelection())
			->whereContract($eContractFrom)
			->whereStatus(Subscription::SIGNED)
			->getCollection(NULL, NULL, 'id')
			->sort(['customer' => ['name' => SORT_ASC]], natural: TRUE);

		if($eContractFrom['profile'] === Contract::ORDER_BY_DATE) {
			self::fillRenewalOrder($cSubscriptionFrom);
		}

		$kept = self::getKeptDefault($eSubscriptionNew['contract'], self::getRemaining($eSubscriptionNew), self::getAbsencesBefore($eSubscriptionNew))->getIds();

		foreach($cSubscriptionFrom as $eSubscriptionFrom) {
			$eSubscriptionFrom['renewal'] = self::buildRenewal($eSubscriptionFrom, $eSubscriptionNew, $kept);
		}

		return $cSubscriptionFrom;

	}

	/**
	 * Ce que `buildRenewal()` lit de la souscription reprise : la personne, la formule et ses parts, le
	 * point, le second adhérent, et le règlement particulier, qui suit l'adhérent d'une saison à
	 * l'autre (Q4 de la planche reconduction).
	 */
	private static function getRenewalSelection(): array {

		return [
			'id', 'parts', 'paymentMode', 'invoicing', 'paymentCount',
			'customer' => ['name', 'email'],
			'customerSecond' => ['name'],
			'product' => ['name'],
			'shopPoint' => ['name']
		];

	}

	/**
	 * La dernière commande de chaque souscription d'une commande par date, en
	 * `cSubscriptionDistributionProductLast` : les cases de sa dernière date retenue. Une requête
	 * pour toute la source, le rapport lisant toutes ses souscriptions d'un coup.
	 */
	private static function fillRenewalOrder(\Collection $cSubscriptionFrom): void {

		$cSubscriptionDistribution = SubscriptionDistribution::model()
			->select([
				'id', 'subscription',
				'distribution' => ['shopDate' => ['deliveryDate']],
				'cSubscriptionDistributionProduct' => SubscriptionDistributionProductLib::delegateBySubscriptionDistribution()
			])
			->whereSubscription('IN', $cSubscriptionFrom)
			->whereStatus(SubscriptionDistribution::KEPT)
			->getCollection()
			->sort(['distribution' => ['shopDate' => ['deliveryDate']]]);

		foreach($cSubscriptionFrom as $eSubscriptionFrom) {
			$eSubscriptionFrom['cSubscriptionDistributionProductLast'] = new \Collection();
		}

		foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {
			$cSubscriptionFrom[$eSubscriptionDistribution['subscription']['id']]['cSubscriptionDistributionProductLast'] = $eSubscriptionDistribution['cSubscriptionDistributionProduct'];
		}

	}

	/**
	 * `$byMember` dit que l'adhérent reprend lui-même (`getContinuations()`) : il est devant l'écran,
	 * et l'adresse qu'il faudrait à une invitation ne l'écarte pas.
	 */
	private static function buildRenewal(Subscription $eSubscriptionFrom, Subscription $eSubscriptionNew, array $kept, bool $byMember = FALSE): string {

		if($eSubscriptionNew['cCustomerTaken']->offsetExists($eSubscriptionFrom['customer']['id'])) {
			return self::RENEWAL_PRESENT;
		}

		// L'invitation est un e-mail : une fiche sans adresse ne la recevrait pas, et son brouillon
		// attendrait une réponse que personne n'a demandée.
		if($byMember === FALSE and $eSubscriptionFrom['customer']['email'] === NULL) {
			return self::RENEWAL_EMAIL;
		}

		$eContract = $eSubscriptionNew['contract'];

		// Ce que la cible prend de la source : la formule et son nombre de parts, ou la dernière
		// commande recopiée sur chaque date restante. Le premier produit que la cible ne remplace pas
		// écarte la souscription, et le rapport le nomme.
		if($eContract['profile'] === Contract::ORDER_BY_DATE) {

			$order = [];
			$cSubscriptionDistributionProductRenewed = new \Collection();

			foreach($eSubscriptionFrom['cSubscriptionDistributionProductLast'] as $eSubscriptionDistributionProductFrom) {

				$eProduct = self::getRenewalProduct($eSubscriptionDistributionProductFrom['product'], $eSubscriptionNew['cContractProduct']);

				if($eProduct->empty()) {
					$eSubscriptionFrom['eProductMissing'] = $eSubscriptionDistributionProductFrom['product'];
					return self::RENEWAL_PRODUCT;
				}

				foreach($kept as $distributionId) {
					$order[$distributionId.'_'.$eProduct['id']] = $eSubscriptionDistributionProductFrom['number'];
				}

				$cSubscriptionDistributionProductRenewed[] = new SubscriptionDistributionProduct([
					'product' => $eProduct,
					'number' => $eSubscriptionDistributionProductFrom['number']
				]);

			}

			$input = [
				'product' => '',
				'number' => $order
			];

		} else {

			$eProduct = self::getRenewalProduct($eSubscriptionFrom['product'], $eSubscriptionNew['cContractProduct']);

			if($eProduct->empty()) {
				$eSubscriptionFrom['eProductMissing'] = $eSubscriptionFrom['product'];
				return self::RENEWAL_PRODUCT;
			}

			$input = [
				'product' => $eProduct['id'],
				'number' => $eSubscriptionFrom['parts'],
				'kept' => $kept
			];

		}

		$eSubscription = new Subscription($eSubscriptionNew->getArrayCopy());

		// Un second adhérent parti du collectif ne retient pas le premier : la souscription se
		// reconduit sans lui, et la colonne « Avec » du rapport le dit. Celui qui reste repart sur
		// « l'un ou l'autre » (`prepareSecond()`) : une saison neuve n'a pas de jeudi à continuer, et
		// l'alternance se choisit de nouveau sur la souscription.
		$eCustomerSecond = $eSubscriptionFrom['customerSecond'];

		if($eCustomerSecond->notEmpty() and $eSubscription['cCustomerAmap']->offsetExists($eCustomerSecond['id']) === FALSE) {
			$eCustomerSecond = new \selling\Customer();
		}

		$input += [
			'customer' => $eSubscriptionFrom['customer']['id'],
			'contract' => $eSubscription['contract']['id'],
			'customerSecond' => $eCustomerSecond->empty() ? '' : $eCustomerSecond['id'],
			'shopPoint' => $eSubscriptionFrom['shopPoint']['id']
		];

		// L'adhésion qui ne couvre pas le contrat n'écarte plus l'adhérent : l'invitation la renouvelle,
		// et `sign()` l'exige d'un brouillon re-souscrit avant de le signer.
		$eSubscription['membershipRequired'] = FALSE;

		$fw = new \FailWatch();

		self::prepareKept($eSubscription, $input);

		$eSubscription->build(self::getPropertiesCreateByContract($eContract), $input);

		if($fw->ok()) {

			// Le refus que `create()` opposerait à une date dont la vente n'accueille plus de ligne se
			// lit ici, sans rien écrire : le geste crée toutes les lignes cochées dans une seule
			// transaction, et un refus au milieu ferait tomber la reconduction entière sans dire de
			// quel adhérent il s'agit. L'adhérent qui reprend lui-même arrive avec la copie, sa fiche,
			// sa fiche chez le producteur et les dates refusées déjà lues pour toutes ses lignes
			// (`prepareContinuationProducers()`).
			if($byMember) {

				$eSubscription['contract'] = $eContract;
				$eSubscription['customer'] = $eSubscriptionFrom['customer'];
				$eSubscription['customerProducer'] = $eSubscriptionNew['customerProducer'];

				$cDistributionPreparing = self::getKeptRefusing($eSubscription['cDistributionKept'], $eSubscriptionNew['shopDatesRefusing']);

			} else {

				self::prepareCustomerProducer($eSubscription);

				$cDistributionPreparing = self::getKeptPreparing($eSubscription);

			}

			if($cDistributionPreparing->notEmpty()) {
				$eSubscriptionFrom['cDistributionPreparing'] = $cDistributionPreparing;
				return self::RENEWAL_PREPARING;
			}

			// Le règlement particulier suit l'adhérent (Q4), hors des propriétés construites : c'est une
			// dérogation que le producteur a accordée, que ni l'invitation ni l'adhérent ne postent.
			$eSubscription['paymentMode'] = $eSubscriptionFrom['paymentMode'];
			$eSubscription['invoicing'] = $eSubscriptionFrom['invoicing'];
			$eSubscription['paymentCount'] = self::getPaymentCountKept($eContract, $eSubscriptionFrom['paymentCount'], $eSubscription['paymentMode']);

			$eSubscriptionFrom['eSubscriptionRenewed'] = $eSubscription;
			$eSubscriptionFrom['eCustomerSecondRenewed'] = $eCustomerSecond;

			match($eContract['profile']) {
				Contract::SEASON_BASKET => $eSubscriptionFrom['eProductRenewed'] = $eProduct,
				Contract::ORDER_BY_DATE => $eSubscriptionFrom['cSubscriptionDistributionProductRenewed'] = $cSubscriptionDistributionProductRenewed
			};

			return self::RENEWAL_READY;

		}

		if($fw->has('Subscription::customer.owned')) {
			return self::RENEWAL_CUSTOMER;
		} else if($fw->has('Subscription::shopPoint.served')) {
			return self::RENEWAL_POINT;
		} else {
			return self::RENEWAL_REFUSED;
		}

	}

	/**
	 * Les places que prendraient, une fois signées, les lignes du rapport de reconduction qui seront
	 * reprises (`RENEWAL_READY`) : celles de la souscription construite pour chacune
	 * (`eSubscriptionRenewed`), ses parts encore dans `number`.
	 */
	public static function countPlacesRenewed(\Collection $cSubscriptionFrom): int {

		$places = 0;

		foreach($cSubscriptionFrom as $eSubscriptionFrom) {

			if($eSubscriptionFrom['renewal'] === self::RENEWAL_READY) {
				$eSubscriptionRenewed = $eSubscriptionFrom['eSubscriptionRenewed'];
				$places += self::getPlacesByFormula($eSubscriptionRenewed['cContractProduct'], $eSubscriptionRenewed['product'], $eSubscriptionRenewed['number']);
			}

		}

		return $places;

	}

	/**
	 * La formule de la cible qui prolonge celle de la source (2A) : le même produit quand la cible
	 * vient d'une duplication, sinon le seul produit de la cible qui porte le même nom. Deux produits
	 * du même nom ne se départagent pas, et l'adhérent est écarté plutôt que posé au hasard sur l'un.
	 */
	private static function getRenewalProduct(\product\Product $eProductFrom, \Collection $cContractProduct): \product\Product {

		if($cContractProduct->offsetExists($eProductFrom['id'])) {
			return $cContractProduct[$eProductFrom['id']]['product'];
		}

		$cContractProductNamed = $cContractProduct->find(
			fn(ContractProduct $eContractProduct) => ($eContractProduct['product']['name'] === $eProductFrom['name'])
		);

		return ($cContractProductNamed->count() === 1)
			? $cContractProductNamed->first()['product']
			: new \product\Product();

	}

	/**
	 * Invite à re-souscrire les lignes reprises du rapport que la page a cochées : chacune devient un
	 * brouillon sur la cible par `create()`, avec ses dates et les échéances de la cible, qui garde la
	 * souscription reprise (`renewedFrom`) et la date de l'envoi (`invitedAt`). Chaque adhérent reçoit
	 * ensuite l'e-mail qui le mène à son brouillon, et le signe lui-même. Rend le nombre d'invitations.
	 *
	 * Tout ou rien, dans une transaction : un rapport à moitié écrit ne se relirait plus, la moitié
	 * écrite passant en « déjà inscrit » au prochain affichage. Les e-mails partent après la
	 * validation, pour qu'aucun n'annonce un brouillon que la transaction n'a pas écrit.
	 *
	 * Une souscription reprise ne donne qu'une invitation par cible. Le rapport est lu avant la
	 * transaction, donc deux envois simultanés le trouvent tous deux à reprendre : la règle se relit
	 * sous le verrou du contrat, et la seconde passe saute ce que la première a écrit.
	 *
	 * ⚠️ Le verrou du contrat est la première lecture de la transaction. InnoDB fige l'instantané à la
	 * première lecture, et une relecture d'après l'attente ne verrait pas les brouillons que l'autre
	 * envoi vient de valider. Aucun `UNIQUE` ne tranche à sa place : un brouillon décliné reste pour
	 * le suivi, et une seconde souscription de la même personne reste permise (R-18).
	 */
	public static function renew(\Collection $cSubscriptionFrom, array $subscriptionIds): int {

		$cSubscriptionRenewed = $cSubscriptionFrom->find(fn(Subscription $eSubscriptionFrom) => (
			$eSubscriptionFrom['renewal'] === self::RENEWAL_READY and
			in_array($eSubscriptionFrom['id'], $subscriptionIds, TRUE)
		));

		if($cSubscriptionRenewed->empty()) {
			Contract::fail('renew.empty');
			return 0;
		}

		$eContractTo = $cSubscriptionRenewed->first()['eSubscriptionRenewed']['contract'];

		$cSubscriptionInvited = new \Collection();

		Subscription::model()->beginTransaction();

			Contract::model()
				->whereId($eContractTo)
				->getForUpdate();

			$renewedIds = self::getRenewedFromIdsByContract($eContractTo);

			foreach($cSubscriptionRenewed as $eSubscriptionFrom) {

				if(in_array($eSubscriptionFrom['id'], $renewedIds, TRUE)) {
					continue;
				}

				$eSubscription = $eSubscriptionFrom['eSubscriptionRenewed'];
				$eSubscription['renewedFrom'] = $eSubscriptionFrom;
				$eSubscription['invitedAt'] = \Clock::datetime();

				self::create($eSubscription);

				$cSubscriptionInvited[] = $eSubscription;

			}

		Subscription::model()->commit();

		foreach($cSubscriptionInvited as $eSubscription) {
			self::notifyRenewal($eSubscription);
		}

		return $cSubscriptionInvited->count();

	}

	/**
	 * Ce que l'adhérent reprend de sa saison, d'un geste et sans attendre l'invitation du producteur :
	 * une ligne par copie (`Contract.duplicatedFrom`) d'un contrat où il tient une souscription signée,
	 * indexée par la copie : celles qui demandent une réponse (`hasContinuationsAnswerable()`) d'abord,
	 * les autres ensuite, chaque groupe dans l'ordre des noms. La ligne est la souscription reprise,
	 * qui porte la copie (`eContractContinued`) et ce qu'elle y devient (`continuation`) :
	 * - `CONTINUATION_READY` : la souscription construite sur la copie (`eSubscriptionRenewed`), que le
	 *   formulaire reprend (`prepareContinuation()`) et que « Je ne reprends pas » écrit déclinée, avec
	 *   le prix de la distribution et le montant de la saison que la ligne annonce
	 *   (`amountDistributionShownRenewed`, vide pour une commande par date, et `amountShownRenewed`) ;
	 * - `CONTINUATION_EXCLUDED` : la copie ne la reprend pas, et `renewRefusal` ou `renewal` disent
	 *   pourquoi ;
	 * - `CONTINUATION_DECLINED` : l'adhérent a répondu qu'il ne reprenait pas, et son brouillon
	 *   (`eSubscriptionDeclined`) se signe encore ;
	 * - `CONTINUATION_UNPUBLISHED` : le producteur prépare la copie sans l'avoir ouverte.
	 *
	 * Une copie que l'adhérent tient déjà, signée, invitée ou souscrite sans reprise, n'a pas de ligne,
	 * ni une copie qui ne se souscrit plus : il n'y aurait plus rien à y reprendre.
	 *
	 * Seul le titulaire reprend : le second adhérent suit la souscription reprise (`buildRenewal()`).
	 * Deux souscriptions signées sur l'original (R-18) n'en font reprendre qu'une, la dernière signée,
	 * et l'autre reste au chemin de l'invitation du producteur.
	 *
	 * Le classement est celui de la reconduction du producteur (`buildRenewal()`), sur la seule
	 * souscription de l'adhérent : `getRenewal()` lirait tout l'effectif du contrat à chaque affichage.
	 *
	 * ⚠️ Le classement se fait au nom de qui est connecté, comme le formulaire de souscription le ferait
	 * (`prepareCreate()` lit la liste des fiches qu'il peut engager) : sans compte en ligne, une ligne à
	 * reprendre sort écartée. Tous ses appelants sont des pages de l'adhérent connecté.
	 *
	 * ⚠️ À lire avant d'ouvrir un `FailWatch`, pour la raison écrite sur `getRenewal()` : chaque ligne
	 * construit sous le sien, et un refus de ligne est un résultat que celui de l'appelant compterait.
	 *
	 * `$cContractSubscribable` est la liste des contrats souscriptibles du collectif de la fiche
	 * (`getSubscribableByAmap()`). Elle se passe toujours, pour que l'appelant qui la lit aussi pour
	 * son écran ne la paie qu'une fois.
	 */
	public static function getContinuations(\selling\Customer $eCustomer, \Collection $cContractSubscribable): \Collection {

		$eCustomer->expects(['id']);

		$cSubscriptionSigned = Subscription::model()
			->select([...self::getRenewalSelection(), 'contract'])
			->whereCustomer($eCustomer)
			->whereStatus(Subscription::SIGNED)
			->sort(['signedAt' => SORT_DESC, 'id' => SORT_DESC])
			->getCollection(NULL, NULL, 'id');

		// La dernière signée de chaque original, la lecture étant triée de la plus récente à la plus ancienne.
		$cSubscriptionSource = new \Collection();

		foreach($cSubscriptionSigned as $eSubscriptionSigned) {
			if($cSubscriptionSource->offsetExists($eSubscriptionSigned['contract']['id']) === FALSE) {
				$cSubscriptionSource[$eSubscriptionSigned['contract']['id']] = $eSubscriptionSigned;
			}
		}

		if($cSubscriptionSource->empty()) {
			return new \Collection();
		}

		$cContractContinued = Contract::model()
			->select(Contract::getSelection())
			->whereDuplicatedFrom('IN', $cSubscriptionSource->getKeys())
			->whereStatus('IN', [Contract::DRAFT, Contract::OPEN])
			->sort(['name' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(NULL, NULL, 'id');

		if($cContractContinued->empty()) {
			return new \Collection();
		}

		$sourceIds = $cContractContinued->getColumnCollection('duplicatedFrom')->getIds();

		$cSubscriptionSource = $cSubscriptionSource->find(fn(Subscription $eSubscriptionSource) => in_array($eSubscriptionSource['contract']['id'], $sourceIds, TRUE));

		// Indexée par souscription, comme `fillRenewalOrder()` la lit, et sans copie des éléments
		// (`find()` clone par défaut) : la dernière commande doit arriver sur la liste par original.
		if($cContractContinued->find(fn(Contract $eContract) => $eContract['profile'] === Contract::ORDER_BY_DATE)->notEmpty()) {
			self::fillRenewalOrder($cSubscriptionSource->find(indexByKey: 'id', clone: FALSE));
		}

		// La fiche pleine et son compte, que la reprise passe à la souscription construite au lieu de les
		// relire à chaque ligne (`buildRenewal()`) : toutes les lignes engagent cette même fiche.
		$propertiesCustomer = \selling\Customer::getSelection();
		$propertiesCustomer['user'] = \user\User::getSelection();

		$eCustomerFull = \selling\CustomerLib::getById($eCustomer['id'], $propertiesCustomer);

		$cSubscriptionHeld = Subscription::model()
			->select(Subscription::getSelection())
			->whereContract('IN', $cContractContinued)
			->whereCustomer($eCustomer)
			->whereStatus('!=', Subscription::CANCELED)
			->getCollection();

		// Toutes les copies sont du même collectif que la fiche, qui n'appartient qu'à lui. Une seule
		// préparation pour toutes celles qui restent à classer, sans quoi chaque copie relirait le
		// collectif, ses formules, ses points et ses dates.
		$cContractHeld = $cSubscriptionHeld->getColumnCollection('contract', 'contract');

		$cContractToRenew = $cContractContinued->find(fn(Contract $eContract) => (
			$eContract['status'] === Contract::OPEN and
			$cContractHeld->offsetExists($eContract['id']) === FALSE
		));

		$cSubscriptionNew = self::getNewForRenewalCollection($cContractToRenew, $cContractSubscribable);

		self::prepareContinuationProducers($cSubscriptionNew, $eCustomerFull);

		$cSubscriptionContinued = new \Collection();

		foreach($cContractContinued as $eContract) {

			// Une copie par ligne, et deux copies d'un même original en font deux : chacune reçoit sa
			// propre souscription reprise, que `buildRenewal()` complète.
			$eSubscriptionFrom = new Subscription($cSubscriptionSource[$eContract['duplicatedFrom']['id']]->getArrayCopy());
			$eSubscriptionFrom['customer'] = $eCustomerFull;
			$eSubscriptionFrom['eContractContinued'] = $eContract;
			$eSubscriptionFrom['renewal'] = NULL;
			$eSubscriptionFrom['renewRefusal'] = NULL;
			$eSubscriptionFrom['eSubscriptionDeclined'] = new Subscription();

			$cSubscriptionHeldContract = $cSubscriptionHeld->find(fn(Subscription $eSubscription) => $eSubscription['contract']->is($eContract));

			if($cSubscriptionHeldContract->notEmpty()) {

				$eSubscriptionDeclined = $cSubscriptionHeldContract->first();
				$eSubscriptionDeclined['contract'] = $eContract;

				// Seul un brouillon décliné laisse la ligne, tant qu'il se signe : tout autre engagement
				// sur la copie la tient déjà.
				if(
					$cSubscriptionHeldContract->count() > 1 or
					$eSubscriptionDeclined['declinedAt'] === NULL or
					$eSubscriptionDeclined->isRenewalOpen() === FALSE
				) {
					continue;
				}

				$eSubscriptionFrom['continuation'] = self::CONTINUATION_DECLINED;
				$eSubscriptionFrom['eSubscriptionDeclined'] = $eSubscriptionDeclined;

			} else if($eContract['status'] === Contract::DRAFT) {

				$eSubscriptionFrom['continuation'] = self::CONTINUATION_UNPUBLISHED;

			} else {

				$eSubscriptionNew = $cSubscriptionNew[$eContract['id']];

				$eSubscriptionFrom['renewRefusal'] = self::getRenewRefusal($eSubscriptionNew);

				if(in_array($eSubscriptionFrom['renewRefusal'], [self::RENEW_COLLECTIVE_CLOSED, self::RENEW_CLOSED], TRUE)) {
					continue;
				}

				if($eSubscriptionFrom['renewRefusal'] === NULL) {

					$kept = self::getKeptDefault($eContract, self::getRemaining($eSubscriptionNew), self::getAbsencesBefore($eSubscriptionNew))->getIds();

					$eSubscriptionFrom['renewal'] = self::buildRenewal($eSubscriptionFrom, $eSubscriptionNew, $kept, byMember: TRUE);

				}

				if($eSubscriptionFrom['renewal'] === self::RENEWAL_PRESENT) {
					continue;
				}

				if($eSubscriptionFrom['renewal'] === self::RENEWAL_READY) {

					$eSubscriptionRenewed = $eSubscriptionFrom['eSubscriptionRenewed'];

					// `build()` a réduit le contrat à l'identifiant posté, et les deux questions du
					// refus lisent la copie entière.
					$eSubscriptionRenewed['contract'] = $eContract;
					$eSubscriptionRenewed['renewedFrom'] = $eSubscriptionFrom;
					$eSubscriptionRenewed['continuationTaken'] = FALSE;

					// Le prix et le montant de la saison que la ligne annonce, chiffrés comme le formulaire
					// les chiffre avant la signature. Sur une copie, parce que `prepareServed()` et
					// `prepareAmounts()` posent `served`, `amount` et l'échéancier sur l'élément reçu, et
					// que la souscription construite est celle que le refus passe à `create()`
					// (`declineContinuation()`).
					$eSubscriptionPriced = clone $eSubscriptionRenewed;

					self::prepareServed($eSubscriptionPriced, $eSubscriptionPriced['cDistributionKept']);
					self::prepareAmounts($eSubscriptionPriced, $eSubscriptionPriced['cDistributionKept']);

					$eSubscriptionFrom['amountDistributionShownRenewed'] = $eSubscriptionPriced['amountDistributionShown'];
					$eSubscriptionFrom['amountShownRenewed'] = $eSubscriptionPriced['amountShown'];

					$eSubscriptionFrom['continuation'] = self::CONTINUATION_READY;

				} else {
					$eSubscriptionFrom['continuation'] = self::CONTINUATION_EXCLUDED;
				}

			}

			$cSubscriptionContinued[$eContract['id']] = $eSubscriptionFrom;

		}

		// Le tri est stable : chaque groupe garde l'ordre des noms.
		return $cSubscriptionContinued->sort(fn(Subscription $eSubscriptionFirst, Subscription $eSubscriptionSecond) => (
			(self::isContinuationAnswerable($eSubscriptionFirst) ? 0 : 1) <=> (self::isContinuationAnswerable($eSubscriptionSecond) ? 0 : 1)
		));

	}

	/**
	 * Les lignes qui demandent une réponse de l'adhérent : à reprendre, ou déclinées et qu'il peut
	 * encore signer. Les autres ne disent que ce qui manque, et n'ouvrent pas le bloc seules : une
	 * copie que le producteur garde en brouillon n'aurait sinon aucune fin.
	 */
	public static function hasContinuationsAnswerable(\Collection $cSubscriptionContinued): bool {

		return $cSubscriptionContinued->find(fn(Subscription $eSubscriptionFrom) => self::isContinuationAnswerable($eSubscriptionFrom))->notEmpty();

	}

	private static function isContinuationAnswerable(Subscription $eSubscriptionFrom): bool {
		return in_array($eSubscriptionFrom['continuation'], [self::CONTINUATION_READY, self::CONTINUATION_DECLINED], TRUE);
	}

	/**
	 * La ligne à reprendre de ce contrat, ou une souscription vide : la copie que l'adhérent signe
	 * reprend une souscription seulement quand `getContinuations()` la lui propose.
	 */
	public static function getContinuationReady(\Collection $cSubscriptionContinued, Contract $eContract): Subscription {

		if(
			$cSubscriptionContinued->offsetExists($eContract['id']) and
			$cSubscriptionContinued[$eContract['id']]['continuation'] === self::CONTINUATION_READY
		) {
			return $cSubscriptionContinued[$eContract['id']];
		}

		return new Subscription();

	}

	/**
	 * Le formulaire de souscription rempli d'après la saison reprise : la formule et ses parts, ou la
	 * dernière commande recopiée sur chaque date (Q2), et le point. La formule reste à choisir parmi
	 * celles de la copie (Q3) : seule la case cochée change.
	 */
	public static function prepareContinuation(Subscription $e, Subscription $eSubscriptionFrom): void {

		$e->expects(['contract' => ['profile']]);

		$eSubscriptionRenewed = $eSubscriptionFrom['eSubscriptionRenewed'];

		self::prepareRenewal($e, $eSubscriptionFrom);

		$e['shopPoint'] = $eSubscriptionRenewed['shopPoint'];

		if($e['contract']['profile'] === Contract::ORDER_BY_DATE) {

			$e['cSubscriptionDistributionProduct'] = $eSubscriptionRenewed['cSubscriptionDistributionProduct'];

			$order = [];

			foreach($eSubscriptionRenewed['cSubscriptionDistributionProduct'] as $distributionId => $cSubscriptionDistributionProductDate) {
				foreach($cSubscriptionDistributionProductDate as $productId => $eSubscriptionDistributionProduct) {
					$order[$distributionId][$productId] = $eSubscriptionDistributionProduct['number'];
				}
			}

			$e['order'] = $order;

		} else {

			$e['product'] = $eSubscriptionFrom['eProductRenewed'];
			$e['number'] = $eSubscriptionRenewed['number'];

		}

	}

	/**
	 * Ce que la souscription d'une copie reprend de la saison passée sans que l'adhérent le poste : la
	 * souscription reprise, le règlement particulier (Q4) et le second adhérent, comme l'invitation du
	 * producteur (`buildRenewal()`). Posés hors de `build()`, dont aucune liste ne les construit, et
	 * toujours depuis `getContinuations()` : une valeur postée n'en décide jamais.
	 */
	public static function prepareRenewal(Subscription $e, Subscription $eSubscriptionFrom): void {

		$eSubscriptionRenewed = $eSubscriptionFrom['eSubscriptionRenewed'];

		$e['renewedFrom'] = $eSubscriptionFrom;
		$e['paymentMode'] = $eSubscriptionRenewed['paymentMode'];
		$e['invoicing'] = $eSubscriptionRenewed['invoicing'];
		$e['customerSecond'] = $eSubscriptionFrom['eCustomerSecondRenewed'];

		self::preparePaymentCountRenewed($e);

	}

	/**
	 * Le nombre de règlements d'une souscription qui en reprend une autre (`prepareRenewal()`) : celui
	 * que l'adhérent a choisi sur le formulaire, sinon celui de la saison reprise, tant que le contrat
	 * le propose au mode qui vient d'être repris (`getPaymentCountKept()`). Rejoué après `build()` par
	 * la souscription de plusieurs contrats, dont la reprise se pose avant (`checkSelected()`).
	 */
	private static function preparePaymentCountRenewed(Subscription $e): void {

		$e->expects(['paymentCount', 'paymentMode', 'renewedFrom' => ['eSubscriptionRenewed', 'eContractContinued']]);

		// La copie entière que `getContinuations()` a lue : après `build()`, `$e['contract']` n'est plus
		// que l'identifiant posté.
		$eContract = $e['renewedFrom']['eContractContinued'];

		$paymentCount = $e['paymentCount'] ?? $e['renewedFrom']['eSubscriptionRenewed']['paymentCount'];

		$e['paymentCount'] = self::getPaymentCountKept($eContract, $paymentCount, $e['paymentMode']);

	}

	/**
	 * Le nombre de règlements qu'une souscription reprend d'une autre, par une reconduction ou un
	 * changement de formule : le même tant que le contrat le propose à une souscription dont la colonne
	 * `paymentMode` vaut `$paymentMode` (`Contract::offersPaymentCount()`), `NULL` sinon, qui vaut
	 * toutes les dates.
	 */
	public static function getPaymentCountKept(Contract $eContract, ?int $paymentCount, ?string $paymentMode): ?int {

		return ($paymentCount !== NULL and $eContract->offersPaymentCount($paymentCount, $paymentMode))
			? $paymentCount
			: NULL;

	}

	/**
	 * « Je ne reprends pas » depuis le bloc de la saison : chaque ligne à reprendre devient un brouillon
	 * décliné sur sa copie, la souscription construite par `getContinuations()` passée à `create()`
	 * comme le fait `renew()`. C'est la forme que le suivi du producteur lit déjà
	 * (`getRenewedByContract()`), d'où il réinvite, et que les listes du contrat écartent
	 * (`getByContract()`). Rend le nombre de brouillons écrits, et lève `continuation.answered` quand il
	 * n'en écrit aucun.
	 *
	 * ⚠️ Le verrou des copies est la première lecture de la transaction, pour la raison écrite sur
	 * `renew()` : deux refus simultanés lisent tous deux la ligne à reprendre, et seule la relecture
	 * sous le verrou voit que l'autre vient d'écrire. Aucun `UNIQUE` ne tranche à sa place, R-18
	 * laissant plusieurs souscriptions à la même personne.
	 */
	public static function declineContinuation(\Collection $cSubscriptionFrom): int {

		$cContract = new \Collection();

		foreach($cSubscriptionFrom as $eSubscriptionFrom) {
			$cContract[$eSubscriptionFrom['eContractContinued']['id']] = $eSubscriptionFrom['eContractContinued'];
		}

		$declined = 0;

		Subscription::model()->beginTransaction();

			self::lockContracts($cContract);

			foreach($cSubscriptionFrom as $eSubscriptionFrom) {

				$eContract = $eSubscriptionFrom['eContractContinued'];
				$eSubscription = $eSubscriptionFrom['eSubscriptionRenewed'];

				$eSubscription['continuationTaken'] = (
					in_array($eSubscriptionFrom['id'], self::getRenewedFromIdsByContract($eContract), TRUE) or
					self::getCustomersByContract($eContract)->offsetExists($eSubscription['customer']['id'])
				);

				if($eSubscription->acceptDeclineContinuation() === FALSE) {
					continue;
				}

				$eSubscription['declinedAt'] = \Clock::datetime();

				self::create($eSubscription);

				$declined++;

			}

		Subscription::model()->commit();

		// Toutes les lignes ont reçu une autre réponse entre l'affichage du bloc et le verrou : rien
		// n'est écrit, et l'adhérent doit le lire au lieu d'un succès.
		if($declined === 0) {
			Subscription::fail('continuation.answered');
		}

		return $declined;

	}

	/**
	 * Les adhérents de l'original qui n'ont encore rien répondu sur cette copie : ni repris, ni
	 * décliné, ni invités, et qui ne la tiennent pas autrement. Le suivi du producteur les ajoute à
	 * ceux de ses invitations (`ContractUi::getRenewed()`), et les invite d'ici s'il le veut. Une copie
	 * qui n'est pas ouverte n'en a aucun : personne n'a encore pu lui répondre.
	 */
	public static function getContinuationsAwaitedByContract(Contract $eContract): \Collection {

		$eContract->expects(['id', 'status', 'duplicatedFrom']);

		if($eContract['duplicatedFrom']->empty() or $eContract['status'] !== Contract::OPEN) {
			return new \Collection();
		}

		$renewedIds = self::getRenewedFromIdsByContract($eContract);
		$cCustomerTaken = self::getCustomersByContract($eContract);

		return Subscription::model()
			->select([
				'id', 'parts',
				'customer' => ['firstName', 'lastName', 'name'],
				'product' => ['name']
			])
			->whereContract($eContract['duplicatedFrom'])
			->whereStatus(Subscription::SIGNED)
			->whereId('NOT IN', $renewedIds, if: $renewedIds !== [])
			->whereCustomer('NOT IN', $cCustomerTaken, if: $cCustomerTaken->notEmpty())
			->getCollection(NULL, NULL, 'id')
			->sort(['customer' => ['name' => SORT_ASC]], natural: TRUE);

	}

	/**
	 * Les souscriptions déjà reprises sur ce contrat par une invitation, déclinées comprises : ce sont
	 * celles qu'une nouvelle invitation ne reprend plus.
	 */
	private static function getRenewedFromIdsByContract(Contract $eContract): array {

		return Subscription::model()
			->whereContract($eContract)
			->whereRenewedFrom('!=', NULL)
			->getColumn('renewedFrom')
			->getIds();

	}

	/**
	 * Le suivi des invitations à re-souscrire de ce contrat : chaque brouillon né d'une invitation,
	 * signé depuis ou non, avec la souscription qu'il reprend. Une souscription résiliée depuis sa
	 * signature sort du suivi, qui dit seulement qui a repris : la grille des adhérents la montre.
	 */
	public static function getRenewedByContract(Contract $eContract): \Collection {

		$cSubscription = Subscription::model()
			->select([
				'id', 'status', 'signedAt', 'invitedAt', 'declinedAt',
				'customer' => ['firstName', 'lastName', 'name', 'email'],
				'renewedFrom' => [
					'parts',
					'product' => ['name']
				]
			])
			->whereContract($eContract)
			->whereRenewedFrom('!=', NULL)
			->whereStatus('IN', [Subscription::DRAFT, Subscription::SIGNED])
			->getCollection(NULL, NULL, 'id')
			->sort(['customer' => ['name' => SORT_ASC]], natural: TRUE);

		foreach($cSubscription as $eSubscription) {
			$eSubscription['contract'] = $eContract;
		}

		return $cSubscription;

	}

	/**
	 * L'adhésion que l'engagement renouvelle jusqu'à `$date` (`getMembershipDate()`), vide quand il n'y
	 * a rien à renouveler : une souscription déjà signée, un collectif qui n'exige pas l'adhésion, ou
	 * une adhésion qui couvre déjà la date. Sinon, deux voies :
	 * - le brouillon d'une invitation à re-souscrire, même sans adhésion en cours : le producteur a
	 *   désigné l'adhérent, qui adhère à nouveau en signant ;
	 * - l'adhérent dont l'adhésion court sans couvrir la date, en signant un brouillon comme en
	 *   souscrivant en un passage, où la souscription n'existe pas encore en base.
	 */
	public static function getMembershipRenewal(Subscription $e, Contract $eContract, string $date): Membership {

		$e->expects(['status', 'renewedFrom', 'customer']);
		$eContract->expects(['producer' => ['amap']]);

		$eStructureAmap = $eContract['producer']['amap'];

		if(
			($e->exists() and $e['status'] !== Subscription::DRAFT) or
			$eStructureAmap->conf(Configuration::class)->hasFeature('membership') === FALSE
		) {
			return new Membership();
		}

		// Lue à partir d'aujourd'hui, et non de `$date` : une adhésion trouvée court donc, et la même
		// lecture juge la couverture et l'adhésion en cours.
		$cMembership = MembershipLib::getCoveringByCustomers($eStructureAmap, new \Collection([$e['customer']]), \Clock::date());

		$running = $cMembership->offsetExists($e['customer']['id']);

		if($running and $cMembership[$e['customer']['id']]['endAt'] >= $date) {
			return new Membership();
		}

		if($e['renewedFrom']->empty() and $running === FALSE) {
			return new Membership();
		}

		return MembershipLib::getNewRenewal($eStructureAmap, $e['customer'], $date);

	}

	/**
	 * Si l'adhésion de cet adhérent couvre `$date`, ou si le collectif n'exige pas l'adhésion : la
	 * question que la signature rejoue quand elle ne renouvelle rien (`sign()`).
	 */
	private static function isMembershipCovering(\structure\Structure $eStructureAmap, \selling\Customer $eCustomer, string $date): bool {

		return (
			$eStructureAmap->conf(Configuration::class)->hasFeature('membership') === FALSE or
			MembershipLib::getCoveringByCustomers($eStructureAmap, new \Collection([$eCustomer]), $date)->notEmpty()
		);

	}

	/**
	 * Si l'adhésion de chaque invité couvre la première distribution du contrat : sinon, l'invitation
	 * la renouvelle (`sign()`).
	 */
	public static function fillMembershipCovered(Contract $eContract, \Collection $cSubscription): void {

		$eContract->expects(['startAt', 'producer' => ['amap']]);

		$date = self::getMembershipDateByContract($eContract, $eContract['startAt']);

		$cMembership = MembershipLib::getCoveringByCustomers($eContract['producer']['amap'], $cSubscription->getColumnCollection('customer'), $date);

		foreach($cSubscription as $eSubscription) {
			$eSubscription['membershipCovered'] = $cMembership->offsetExists($eSubscription['customer']['id']);
		}

	}

	/**
	 * Renvoie l'invitation à un adhérent qui n'a pas répondu, et repart de cette date pour le
	 * « sans réponse depuis ». Une seule relance par jour : un double clic ne renvoie pas deux fois le
	 * même e-mail, et le refus le dit.
	 *
	 * ⚠️ Le verrou de la souscription est la première lecture de la transaction, pour la raison écrite
	 * sur `renew()` : deux relances simultanées lisent toutes deux une invitation d'hier, et seule la
	 * relecture sous le verrou voit que l'autre vient de relancer.
	 *
	 * Le brouillon et les colonnes du contrat que lit `Subscription::isRenewalOpen()` se relisent sous
	 * les verrous : la page ne juge que le droit, et une page restée ouverte sur un contrat archivé ou
	 * clos entre-temps reçoit l'alerte. Le statut de l'AMAP et l'adresse de la fiche sont ceux que la page
	 * a lus, sans verrou : la fermeture prend `DistributionLib::lockAmap()`, que ni `renew()` ni
	 * `remindRenewals()` ne prennent non plus, et la fenêtre est celle d'une requête.
	 */
	public static function remindRenewal(Subscription $e): void {

		Subscription::model()->beginTransaction();

			// Le verrou du contrat en première lecture, celui de `renew()` et de `remindRenewals()` : une
			// relance unitaire et une relance groupée simultanées s'attendent, et la seconde voit la première.
			$eContractLocked = Contract::model()
				->select(['status', 'startAt', 'subscriptionEndAt', 'endAt'])
				->whereId($e['contract'])
				->getForUpdate();

			$eContractLocked['producer'] = $e['contract']['producer'];

			$eSubscriptionLocked = Subscription::model()
				->select(['status', 'renewedFrom', 'invitedAt', 'declinedAt'])
				->whereId($e)
				->getForUpdate();

			$eSubscriptionLocked['contract'] = $eContractLocked;
			$eSubscriptionLocked['customer'] = $e['customer'];

			if($eSubscriptionLocked->acceptRemindRenewal() === FALSE) {
				Subscription::model()->commit();
				Subscription::fail(self::getRenewalRefusal($eSubscriptionLocked, 'renewal.answered', TRUE));
				return;
			}

			if($eSubscriptionLocked->isInvitedToday()) {
				Subscription::model()->commit();
				Subscription::fail('renewal.remindedToday');
				return;
			}

			$e['invitedAt'] = \Clock::datetime();

			Subscription::model()
				->select(['invitedAt'])
				->update($e);

		Subscription::model()->commit();

		self::notifyRenewal($e);

	}

	/**
	 * « Je ne reprends pas » : le brouillon reste, pour que le suivi dise qui n'a pas repris et depuis
	 * quand, et sort des listes du contrat (`getByContract()`). Aucun e-mail : le suivi le dit. Ce qui se
	 * relit sous les verrous, et ce qui ne s'y relit pas, comme pour `remindRenewal()`.
	 */
	public static function declineRenewal(Subscription $e): void {

		Subscription::model()->beginTransaction();

			// Le même premier verrou que `remindRenewal()`.
			$eContractLocked = Contract::model()
				->select(['status', 'startAt', 'subscriptionEndAt', 'endAt'])
				->whereId($e['contract'])
				->getForUpdate();

			$eContractLocked['producer'] = $e['contract']['producer'];

			$eSubscriptionLocked = Subscription::model()
				->select(['status', 'renewedFrom', 'declinedAt'])
				->whereId($e)
				->getForUpdate();

			$eSubscriptionLocked['contract'] = $eContractLocked;

			if($eSubscriptionLocked->acceptDeclineRenewal() === FALSE) {
				Subscription::model()->commit();
				Subscription::fail(self::getRenewalRefusal($eSubscriptionLocked, 'renewal.answered', FALSE));
				return;
			}

			$e['declinedAt'] = \Clock::datetime();

			Subscription::model()
				->select(['declinedAt'])
				->update($e);

		Subscription::model()->commit();

	}

	/**
	 * Réinviter qui a décliné : sa réponse s'efface, et l'invitation repart comme une relance. Ce qui se
	 * relit sous les verrous, et ce qui ne s'y relit pas, comme pour `remindRenewal()`.
	 */
	public static function reinviteRenewal(Subscription $e): void {

		Subscription::model()->beginTransaction();

			// Le même premier verrou que `remindRenewal()`.
			$eContractLocked = Contract::model()
				->select(['status', 'startAt', 'subscriptionEndAt', 'endAt'])
				->whereId($e['contract'])
				->getForUpdate();

			$eContractLocked['producer'] = $e['contract']['producer'];

			$eSubscriptionLocked = Subscription::model()
				->select(['status', 'renewedFrom', 'declinedAt'])
				->whereId($e)
				->getForUpdate();

			$eSubscriptionLocked['contract'] = $eContractLocked;
			$eSubscriptionLocked['customer'] = $e['customer'];

			if($eSubscriptionLocked->acceptReinviteRenewal() === FALSE) {
				Subscription::model()->commit();
				Subscription::fail(self::getRenewalRefusal($eSubscriptionLocked, 'renewal.reinvited', TRUE));
				return;
			}

			$e['declinedAt'] = NULL;
			$e['invitedAt'] = \Clock::datetime();

			Subscription::model()
				->select(['declinedAt', 'invitedAt'])
				->update($e);

		Subscription::model()->commit();

		self::notifyRenewal($e);

	}

	/**
	 * La clé d'alerte d'une relance, d'une réinvitation ou d'un refus que l'`accept*` du geste vient de
	 * refuser sous le verrou. D'abord le brouillon déjà signé ou annulé, puis le contrat qui ne reçoit
	 * plus d'invitation (`Subscription::isRenewalOpen()`), puis la fiche sans adresse quand le geste
	 * envoie un e-mail, et `$answered` en dernier : il ne reste alors que `declinedAt`, que l'helper ne
	 * relit pas. Une invitation déclinée entre-temps sur une fiche sans adresse rend donc l'adresse. À ne
	 * pas confondre avec `getRenewRefusal()`, qui juge la saison d'une reconduction.
	 */
	private static function getRenewalRefusal(Subscription $eSubscriptionLocked, string $answered, bool $email): string {

		if($eSubscriptionLocked['status'] !== Subscription::DRAFT) {
			return $answered;
		} else if($eSubscriptionLocked->isRenewalOpen() === FALSE) {
			return 'closed';
		} else if($email and $eSubscriptionLocked['customer']['email'] === NULL) {
			return 'renewal.email';
		} else {
			return $answered;
		}

	}

	/**
	 * Relance d'un geste chaque invitation de ce contrat restée sans réponse. Celles déjà relancées
	 * aujourd'hui sont sautées et comptées à part, sans faire tomber le lot : le compte rendu dit les
	 * deux nombres. Rend `[relancées, sautées]`.
	 *
	 * ⚠️ Le verrou du contrat est la première lecture de la transaction, comme dans `renew()`, et pour
	 * la même raison : deux relances groupées simultanées ne relancent chaque adhérent qu'une fois.
	 *
	 * Un contrat qui ne prend plus de souscription refuse le geste entier, comme la reconduction :
	 * chaque ligne y serait sautée (`Subscription::isRenewalOpen()`), et un compte rendu à zéro ne
	 * dirait pas pourquoi.
	 */
	public static function remindRenewals(Contract $eContract): array {

		if($eContract->acceptNewSubscription() === FALSE) {
			Contract::fail('renew.refused');
			return [0, 0];
		}

		$cSubscriptionReminded = new \Collection();
		$skipped = 0;

		Subscription::model()->beginTransaction();

			Contract::model()
				->whereId($eContract)
				->getForUpdate();

			// Lecture verrouillante : appelée dans une transaction déjà ouverte, une lecture nue lirait
			// l'instantané d'avant le verrou du contrat, sans la relance unitaire qui vient de passer.
			$cSubscriptionAwaited = Subscription::model()
				->select(['id', 'status', 'renewedFrom', 'invitedAt', 'declinedAt', 'customer' => ['email']])
				->whereContract($eContract)
				->whereRenewedFrom('!=', NULL)
				->whereStatus(Subscription::DRAFT)
				->whereDeclinedAt(NULL)
				->option('for-update')
				->getCollection();

			foreach($cSubscriptionAwaited as $eSubscription) {

				// Le contrat est celui que la page a jugé, et la règle de la relance unitaire s'applique telle quelle.
				$eSubscription['contract'] = $eContract;

				if($eSubscription->acceptRemindRenewal() === FALSE) {
					continue;
				}

				if($eSubscription->isInvitedToday()) {
					$skipped++;
					continue;
				}

				$eSubscription['invitedAt'] = \Clock::datetime();

				Subscription::model()
					->select(['invitedAt'])
					->update($eSubscription);

				$cSubscriptionReminded[] = $eSubscription;

			}

		Subscription::model()->commit();

		foreach($cSubscriptionReminded as $eSubscription) {
			self::notifyRenewal($eSubscription);
		}

		return [$cSubscriptionReminded->count(), $skipped];

	}

	/**
	 * La date de la relance des chèques à remettre de cette souscription, écrite sous le verrou que
	 * `SubscriptionPaymentLib::remindChecks()` a posé en la relisant : une seconde relance le même jour
	 * la saute (`Subscription::isChecksRemindedToday()`).
	 */
	public static function updateChecksReminded(Subscription $e): void {

		$e['checksRemindedAt'] = \Clock::datetime();

		Subscription::model()
			->select(['checksRemindedAt'])
			->update($e);

	}

	/**
	 * L'e-mail de l'invitation à re-souscrire, au premier envoi comme à chaque relance. Il part du
	 * collectif, et la réponse va au producteur, qui tient le contrat.
	 *
	 * Le lien mène au brouillon pour un adhérent qui a un compte. Sans compte, il passe par
	 * l'invitation à rejoindre le collectif, qui rattache la fiche au compte créé : l'accueil de
	 * l'AMAP présente ensuite le contrat à signer. L'invitation déjà en cours ressert, plutôt que
	 * d'en créer une qui rendrait caduc le lien d'un e-mail précédent.
	 */
	private static function notifyRenewal(Subscription $e): void {

		$eSubscription = self::getForMail($e);

		$eCustomer = $eSubscription['customer'];

		if($eCustomer['email'] === NULL) {
			return;
		}

		$eStructureAmap = $eSubscription['contract']['producer']['amap'];
		$eStructureProducer = $eSubscription['contract']['producer']['producer'];

		$eInvite = $eCustomer['user']->empty() ? self::getInviteByCustomer($eCustomer, $eStructureAmap) : new \structure\Invite();

		// Sans invitation, la fiche a un compte, relié parfois entre la lecture de l'e-mail et le verrou.
		$url = $eInvite->empty()
			? \Lime::getUrl().SubscriptionUi::urlSubscription($eStructureAmap, $eSubscription)
			: $eInvite->getLink();

		new \mail\SendLib()
			->setStructure($eStructureAmap)
			->setFromName($eStructureAmap['name'])
			->setTo($eCustomer['email'])
			->setReplyTo($eStructureProducer['legalEmail'])
			->setContent(...MailUi::getRenewalMail($eSubscription, $url))
			->send();

	}

	/**
	 * L'invitation à rejoindre le collectif qu'un adhérent sans compte suit pour atteindre son
	 * brouillon : celle qui court encore, ou une nouvelle, que l'e-mail de re-souscription porte
	 * seul. Le cadriciel n'en envoie donc pas d'autre.
	 *
	 * La fiche d'un adhérent est celle du collectif (`customer.owned`), d'où la structure de
	 * l'invitation.
	 *
	 * Une fiche n'a qu'une invitation qui court. `CustomerInviteLib::prepareInvite()` efface les
	 * précédentes, si bien que deux envois simultanés vers la même fiche, depuis deux contrats, en
	 * créeraient chacun une et laisseraient caduc le lien du premier e-mail. La fiche se verrouille donc en première lecture,
	 * et le second envoi reprend l'invitation que le premier vient d'écrire. Le verrou dit aussi si la
	 * fiche a reçu un compte depuis la lecture de l'e-mail : elle n'a alors plus d'invitation à suivre,
	 * et l'invitation rendue est vide.
	 */
	private static function getInviteByCustomer(\selling\Customer $eCustomer, \structure\Structure $eStructureAmap): \structure\Invite {

		$eCustomer['structure'] = $eStructureAmap;

		\structure\Invite::model()->beginTransaction();

			$eCustomerLocked = \selling\Customer::model()
				->select(['user'])
				->whereId($eCustomer)
				->getForUpdate();

			if($eCustomerLocked['user']->notEmpty()) {
				\structure\Invite::model()->commit();
				return new \structure\Invite();
			}

			$eInvite = \selling\CustomerInviteLib::getByCustomer($eCustomer);

			if($eInvite->empty() or $eInvite->acceptExpired() === FALSE) {

				\structure\InviteLib::create(new \structure\Invite([
					'structure' => $eStructureAmap,
					'type' => \structure\Invite::CUSTOMER,
					'email' => $eCustomer['email'],
					'sendMail' => FALSE,
					'eCustomer' => $eCustomer
				]));

				$eInvite = \selling\CustomerInviteLib::getByCustomer($eCustomer);

			}

		\structure\Invite::model()->commit();

		return $eInvite;

	}

	/**
	 * La souscription que l'accord du producteur ouvre en brouillon, sur la demande de changement de
	 * formule de l'adhérent : la formule demandée et les parts de la demande, depuis la première
	 * distribution encore ouverte jusqu'à la fin de l'ancienne. Elle se construit comme une souscription
	 * reconduite (`buildRenewal()`), par `prepareCreate()`, `prepareKept()` et `build()`, donc sous les
	 * étapes de la création : la personne, le point de retrait et le second adhérent repris de l'ancienne
	 * y sont jugés comme s'ils étaient postés, et un second adhérent parti du collectif ne suit pas.
	 *
	 * Les dates retenues sont celles de l'ancienne à partir de cette distribution, absences comprises :
	 * l'absence se repose ensuite sur la ligne neuve (`SubscriptionDistributionLib::synchronizeAbsent()`).
	 * Elles sont recopiées telles quelles, sans que le minimum ni le maximum du contrat les pèsent, pour
	 * la raison écrite sur `prepareKept()`. Le mode de règlement suit l'ancienne, dérogation comprise.
	 *
	 * Deux étapes du contrat ne jugent pas un changement de formule, et leurs listes sont remplacées :
	 * `contract.subscribable`, parce que l'adhérent est déjà engagé et que la clôture des souscriptions
	 * ne l'empêche pas de changer de formule, et `contract.full`, parce que la nouvelle souscription
	 * prend la place de l'ancienne. `number.full` ne le juge pas non plus : la nouvelle peut prendre
	 * plus de places que l'ancienne, et la différence se pèse à sa signature. Le contrat déjà tenu
	 * (`contract.held`) ne se juge pas non plus, l'adhérent y étant déjà par l'ancienne.
	 *
	 * Le refus des dates dont la vente ne prend plus de ligne tombe ici, avant toute écriture, comme pour
	 * la reconduction : `create()` le lèverait au milieu de la transaction de l'accord.
	 */
	public static function getNewForChange(Subscription $eSubscriptionFrom, \product\Product $eProduct, float $parts, Distribution $eDistributionFirst, \Collection $cSubscriptionDistributionFrom): Subscription {

		$eSubscriptionFrom->expects(['customer', 'customerSecond', 'secondPickup', 'secondFrom', 'shopPoint', 'endAt', 'paymentMode', 'invoicing', 'contract' => ['producer' => ['amap']]]);

		$eContract = $eSubscriptionFrom['contract'];

		$e = self::getNew($eContract);
		$e['eSubscriptionReplaced'] = $eSubscriptionFrom;

		$e['startAt'] = $eDistributionFirst['shopDate']['deliveryDate'];
		$e['endAt'] = $eSubscriptionFrom['endAt'];
		$e['paymentMode'] = $eSubscriptionFrom['paymentMode'];
		$e['invoicing'] = $eSubscriptionFrom['invoicing'];

		self::prepareCreate($e, $eContract['producer']['amap']);

		// Les dates recopiées sont déjà au contrat de l'ancienne : le jour dont le producteur a reporté
		// la livraison y reste, son panier servi au jour d'accueil, et la ligne neuve reprend ce report
		// (`SubscriptionDistributionLib::synchronizeAbsent()`). Le jeu offert à une souscription neuve
		// (`getDistributionsOffered()`) l'écarterait, et l'adhérent perdrait ce panier.
		$e['cDistributionContract'] = ContractLib::getDistributionsByContract($eContract);

		$e['cContractSubscribable'] = new \Collection([$eContract['id'] => $eContract]);
		// Les deux, et non la première seule : `contract.full` lit `placesLeftOther` quand la personne
		// engagée n'est pas celle qui accepte, et c'est le producteur qui accepte. Ce qu'un changement
		// ajoute de places se pèse à la signature du brouillon (`SubscriptionRequestLib::sign()`).
		$e['placesLeft'] = NULL;
		$e['placesLeftOther'] = NULL;
		$e['cCustomerHeld'] = new \Collection();

		$kept = [];

		foreach($cSubscriptionDistributionFrom as $eSubscriptionDistribution) {
			if($eSubscriptionDistribution['distribution']['shopDate']['deliveryDate'] >= $e['startAt']) {
				$kept[] = $eSubscriptionDistribution['distribution']['id'];
			}
		}

		$eCustomerSecond = $eSubscriptionFrom['customerSecond'];

		$input = [
			'customer' => $eSubscriptionFrom['customer']['id'],
			'contract' => $eContract['id'],
			'customerSecond' => ($eCustomerSecond->notEmpty() and $e['cCustomerAmap']->offsetExists($eCustomerSecond['id'])) ? $eCustomerSecond['id'] : '',
			'shopPoint' => $eSubscriptionFrom['shopPoint']['id'],
			'product' => $eProduct['id'],
			'number' => $parts,
			'kept' => $kept
		];

		$fw = new \FailWatch();

		self::prepareKept($e, $input, copied: TRUE);

		$e->build(self::getPropertiesCreateByContract($eContract), $input);

		// Le nombre de règlements suit l'adhérent, hors de `build()` comme la dérogation.
		$e['paymentCount'] = self::getPaymentCountKept($eContract, $eSubscriptionFrom['paymentCount'], $e['paymentMode']);

		if($fw->ok()) {
			self::prepareCustomerProducer($e);
			self::checkKeptPreparing($e, FALSE);
		}

		return $e;

	}

}
?>
