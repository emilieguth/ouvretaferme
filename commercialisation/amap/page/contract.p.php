<?php
/**
 * Les contrats qu'une ferme ouvre sur une AMAP, vus de la ferme puis vus du collectif.
 *
 * Côté ferme, les adresses vivent sous celles de `page/index.p.php`, dont elles reprennent la garde
 * (`canSelling()` sur la structure productrice) et la façon de résoudre l'AMAP : la collection des
 * rattachements est déjà bornée à cette ferme, donc l'identifiant d'une AMAP qu'elle ne livre pas
 * n'y est pas et rend 404, sans seconde requête ni seconde borne à tenir juste.
 *
 * Côté collectif, les mêmes écrans vivent sous la fiche du producteur (`page/producer.p.php`), dont
 * ils reprennent la garde et la lecture du rattachement. Les marches du tunnel qui suivent la
 * période n'y sont pas servies : elles écrivent les lignes de produit, le règlement, et publient,
 * des gestes que `Contract::canWrite()` garde au producteur.
 *
 * ⚠️ Le tunnel d'ouverture n'a que **deux** marches avant l'écriture : `Contract.name` est non nul,
 * donc rien ne peut s'écrire avant que la période ne soit saisie. Les trois marches suivantes se
 * tiennent sur le contrat lui-même, sur son onglet Produits puis sur les adresses `reglement` et
 * `publier`, qui ne sont pas des onglets, avec la même barre de marches ; c'est aussi ce que la
 * maquette appelle « Enregistrer en brouillon », qui n'est alors plus un geste mais un fait.
 */

/**
 * Ce que la fiche d'un contrat porte, quel que soit son onglet : l'en-tête et l'onglet Distributions
 * comptent les distributions de la période, la barre d'onglets compte les lignes.
 *
 * Posé sur l'élément et non sur `$data` : les compteurs voyagent avec le contrat jusque dans
 * l'en-tête, que tous les onglets rendent.
 *
 * L'exemple de panier ne se montre qu'en `onlyPublic` à qui ne gère pas la ferme, ici comme aux deux
 * lectures du panneau d'ajout (`$getProductComposed`) : le collectif et le référent sont des
 * adhérents, et une composition que le producteur cache à ses clients leur reste cachée.
 */
$applyContract = function(\amap\Contract $eContract): void {

	\amap\ContractLib::prepareSettings($eContract);
	\amap\ContractLib::fillScheduleDates($eContract);

	$eContract['cContractProduct'] = \amap\ContractProductLib::getByContract($eContract);
	\amap\SubscriptionLib::fillProductStructure($eContract, $eContract['cContractProduct']);
	$eContract['cContractProductVatRateMissing'] = $eContract->getProductsVatRateMissing();

	\amap\ContractProductLib::applyPrices($eContract['cContractProduct']);
	$eContract['cContractProductTotalNegative'] = $eContract->getProductsTotalNegative();
	\amap\ContractProductLib::fillIngredients($eContract['cContractProduct']->getColumnCollection('product'), \Clock::date(), onlyPublic: $eContract->canWrite() === FALSE);

	// Un nombre et non une collection : la barre d'onglets ne rend que le compte, et la liste ne se
	// charge que sur l'onglet qui l'affiche.
	$eContract['subscriptions'] = \amap\SubscriptionLib::countByContract($eContract);
	$eContract['waitings'] = \amap\ContractWaitingLib::countActiveByContract($eContract);

};

/**
 * Le rattachement, lu par chaque côté comme son écran voisin le lit. Le côté est posé ici et nulle
 * part ailleurs : un même compte peut gérer la ferme et tenir le bureau, et seule l'adresse dit de
 * quel côté il regarde.
 */
$readProducer = function($data, string $side): void {

	$data->eStructure = $data->e;
	$data->side = $side;

	// Côté collectif, l'onglet de l'écran est le menu Producteurs du bureau, ou celui du référent qui
	// n'en est pas : la rangée de l'AMAP ne lui ouvre que ses producteurs.
	$data->bureau = ($side === \amap\Contract::AMAP and $data->eStructure->canManage());

	if($side === \amap\Contract::PRODUCER) {
		\amap\ProducerLib::validateSpace($data->eStructure, GET('amap', '?int'));
		$data->cProducer = \amap\ProducerLib::getMemorizedByProducer($data->eStructure);
		$data->eProducer = $data->cProducer->get(GET('amap'), new \amap\Producer())->validate();
		$data->canCreateAmap = $data->eUserOnline->acceptCreateAmap();
	} else {
		// `canRead` en plus de l'existence, comme sur la fiche : c'est le droit de l'élément qui borne
		// un référent aux producteurs qu'il suit.
		$data->eProducer = \amap\ProducerLib::getByAmapAndId($data->eStructure, GET('producer'))->validate('canRead');
	}

	$data->help = \amap\StartLib::hasHelp(($side === \amap\Contract::PRODUCER) ? $data->eProducer['amap'] : $data->eStructure);

};

/**
 * Les onglets de la fiche sont autant d'adresses et un seul rappel : chacune sait laquelle
 * elle est, plutôt que de relire son propre chemin.
 */
$readContract = fn(string $side, string $tab) => function($data) use ($readProducer, $applyContract, $side, $tab) {

	$readProducer($data, $side);

	// La fiche ne nomme l'AMAP qu'à une ferme qui en sert plusieurs, la seule qui ait à la distinguer.
	if($side === \amap\Contract::PRODUCER) {
		$data->eProducer['amapsServed'] = $data->cProducer->count();
	}

	$data->eContract = \amap\ContractLib::getByProducerAndId($data->eProducer, GET('contract'))->validate('canRead');

	$applyContract($data->eContract);

	// Les onglets Souscriptions et Distributions n'offrent de choisir ses dates que sur une AMAP qui a
	// des distributions à venir. Le rattachement du contrat est un autre élément que `$data->eProducer`.
	\amap\DistributionLib::fillDistributionsDesignableByProducers(new Collection([$data->eContract['producer']['id'] => $data->eContract['producer']]));

	// La fiche posée au-dessus des onglets nomme les points de retrait et dit
	// les places qui restent. `pointsServed` et `placesLeft` servent aussi `Contract::acceptEnroll()`,
	// qui ne compte pas lui-même : une place est prise par une souscription signée ou arrivée au
	// terme, ou retenue par une place proposée sur la liste d'attente, jamais par un brouillon. Les
	// points sont ceux du calendrier de l'AMAP, où chaque distribution tient le sien.
	$data->eContract['cPoint'] = \amap\ProducerLib::getPointsByAmap($data->eProducer['amap']);
	$data->eContract['pointsServed'] = $data->eContract['cPoint']->count();
	$data->eContract['placesLeft'] = \amap\SubscriptionLib::getPlacesLeft($data->eContract);

	// Une place libre peut ne l'être qu'à une date à venir : la fiche la dit avec les places, et
	// l'onglet Liste d'attente avant de la proposer.
	$data->eContract['placeFreeFrom'] = \amap\SubscriptionLib::getPlaceFreeFrom($data->eContract);

	// Le geste « Facturer » de l'en-tête propose les périodes qui ont une vente à facturer, et nomme à
	// part les ventes que les périodes du contrat écartent parce qu'elles portent aussi d'autres lignes.
	// Sans l'un ni l'autre, il ne s'affiche pas : un contrat sans souscription en mode facture, ou qui
	// n'a pas commencé, n'a aucune période.
	$data->eContract['invoicePeriods'] = [];
	$data->eContract['invoiceMixed'] = 0;

	if($side === \amap\Contract::PRODUCER and $data->eContract->assertInvoice()) {

		$invoiced = \amap\SubscriptionLib::getInvoicedByContract($data->eContract);
		$periods = \amap\ContractLib::getInvoicePeriods($data->eContract, $invoiced);

		if($periods !== []) {
			$data->eContract['invoicePeriods'] = \amap\SaleLib::getInvoicePeriodsWithSales($data->eStructure, $invoiced, $periods);
			$data->eContract['invoiceMixed'] = \amap\SaleLib::countMixedForInvoice($data->eStructure, $invoiced, $periods);
		}

	}

	// La roue ne propose de reconduire que vers un contrat qui a une saison à reprendre : un `EXISTS`
	// sur la liste que le panneau rendrait, posé par la seule fiche puisque la roue n'est que là.
	$data->eContract['hasRenewSources'] = (
		$side === \amap\Contract::PRODUCER
		and $data->eContract->acceptRenew()
		and \amap\ContractLib::hasRenewSources($data->eContract)
	);

	// La roue écrit aux souscripteurs du contrat, au bureau comme au producteur, chacun depuis sa structure.
	$data->eContract['eCampaign'] = $data->eStructure->canCommunication()
		? \amap\CampaignLib::getByContract($data->eStructure, $data->eContract)
		: new \selling\Campaign();

	// L'onglet Bilan ne paraît qu'une fois le contrat archivé : c'est l'archivage qui le solde (chantier
	// sans saison, lot 3).
	$data->eContract['hasBalance'] = \amap\BalanceLib::hasByContract($data->eContract);

	if($tab === 'bilan') {

		if($data->eContract['hasBalance'] === FALSE) {
			throw new NotExistsAction('Balance');
		}

		$data->balance = \amap\BalanceLib::getByContract($data->eContract, $data->eContract->canReadWallets());

	}

	// La grille des souscriptions et le calendrier des distributions lisent les mêmes lignes, et les
	// paniers d'une date ne se comptent qu'à un endroit (`SubscriptionDistributionLib::fillPeriod()`).
	if($tab === '' or $tab === 'distributions') {

		$data->eContract['cSubscription'] = \amap\SubscriptionLib::getByContract($data->eContract);
		\amap\SubscriptionLib::fillContractProducts($data->eContract['cSubscription']);
		\amap\SubscriptionRequestLib::fillCancelWaitingBySubscriptions($data->eContract['cSubscription']);
		\amap\SubscriptionLib::fillPlacesForSign($data->eContract, $data->eContract['cSubscription']);

		\amap\SubscriptionDistributionLib::fillPeriod($data->eContract);

	}

	// Les deux onglets lisent la saison sur les lignes que `fillPeriod()` vient de lire : l'un mois par
	// mois et par adhérent, l'autre y prend la prochaine date, celle de sa fiche.
	if($tab === '' or $tab === 'distributions') {
		\amap\SubscriptionDistributionLib::fillPeriodMonth($data->eContract, GET('month', '?string'));
	}

	if($tab === '') {
		\amap\SubscriptionDistributionLib::fillSubscriptionsMonth($data->eContract);

		// La roue de chaque rangée pèse l'absence (`Subscription::canAbsent()`), qui lit les jeudis
		// partagés d'une souscription quand la personne connectée en est l'un des deux adhérents. Les
		// jeudis se posent sur les souscriptions de la grille elles-mêmes, d'où `clone: FALSE`.
		\amap\SubscriptionDistributionLib::fillPickupDates($data->eContract['cSubscription']->find(fn(\amap\Subscription $eSubscription) => (
			$eSubscription['customer']->canPublic() or
			($eSubscription['customerSecond']->notEmpty() and $eSubscription['customerSecond']->canPublic())
		), clone: FALSE));

		$data->eContract['cSubscriptionRenewed'] = \amap\SubscriptionLib::getRenewedByContract($data->eContract);
		$data->eContract['cSubscriptionContinuationAwaited'] = \amap\SubscriptionLib::getContinuationsAwaitedByContract($data->eContract);

		// Un contrat complet ne se relance pas : la signature serait refusée (`contract.signFull`).
		$data->eContract['renewalFull'] = ($data->eContract['placesLeft'] !== NULL and $data->eContract['placesLeft'] <= 0);
		$data->eContract['renewalsAwaited'] = $data->eContract['renewalFull'] ? 0 : $data->eContract['cSubscriptionRenewed']->find(fn(\amap\Subscription $eSubscription) => ($eSubscription->acceptRemindRenewal() and $eSubscription->isInvitedToday() === FALSE))->count();

		// L'adhésion se lit du collectif, qui la gère, et quand il l'exige. Elle se juge à la première
		// distribution du contrat (`getMembershipDate()`), qu'un brouillon sans période n'a pas : aucune
		// souscription n'y naît avant sa période.
		$data->eContract['renewalMembership'] = (
			$side === \amap\Contract::AMAP and
			$data->eContract->hasPeriod() and
			$data->eContract['producer']['amap']->conf(\amap\Configuration::class)->hasFeature('membership')
		);

		if($data->eContract['renewalMembership']) {
			\amap\SubscriptionLib::fillMembershipCovered($data->eContract, $data->eContract['cSubscriptionRenewed']);
		}

		// Les brouillons de reconduction ne sont que dans le suivi (`SubscriptionLib::getByContract()`) :
		// quand ils sont seuls, l'onglet dit que personne n'a encore signé, et montre sous son bloc vide
		// les dates que la grille aurait portées.
		$data->eContract['renewalsUnsigned'] = $data->eContract['cSubscriptionRenewed']->find(fn(\amap\Subscription $eSubscription) => $eSubscription->getRenewedState() === \amap\Subscription::RENEWED_UNSIGNED)->count();

		if($data->eContract['cSubscription']->empty() and $data->eContract['renewalsUnsigned'] > 0) {
			$data->eContract['cDistributionSeason'] = $data->eContract['cDistribution'];
			\amap\SubscriptionDistributionLib::fillPeriodDates($data->eContract, $data->eProducer, $side);
		}
	}

	// L'onglet Distributions lit la saison entière, au calendrier. Les ventes sont celles de la
	// structure productrice, que le collectif n'ouvre pas : leur état n'est lu que pour le producteur,
	// comme les dates que le contrat a perdues, que seul le producteur avait notées.
	if($tab === 'distributions') {

		if($side === \amap\Contract::PRODUCER) {
			\amap\SaleLib::fillSalesStates($data->eProducer, $data->eContract['cDistribution'], $data->eContract);
			\amap\SubscriptionDistributionLib::fillPeriodWithdrawn($data->eContract);
		} else {
			$data->eContract['cDistributionSeason'] = $data->eContract['cDistribution'];
		}

		// La date qu'un clic au calendrier ouvre voyage dans l'adresse : la page rouverte, rechargée ou
		// retrouvée dans l'historique, rend les mêmes onglets.
		\amap\SubscriptionDistributionLib::fillPeriodCalendar($data->eContract, $data->eProducer, $side, GET('date', '?int'));

	}

	// Chaque ligne reçoit les places du contrat, offres en cours déduites, que la porte « Proposer la
	// place » pèse (`ContractWaiting::acceptOffer()`) : une seule lecture pour toute la liste. Une place
	// proposée se date pour celui à qui elle revient, comme sur sa carte (`subscription.p.php`).
	if($tab === 'attente') {

		$data->eContract['cContractWaiting'] = \amap\ContractWaitingLib::getActiveByContract($data->eContract);

		foreach($data->eContract['cContractWaiting'] as $eContractWaiting) {
			$eContractWaiting['placesLeft'] = $data->eContract['placesLeft'];
			$eContractWaiting['placeFreeFrom'] = $eContractWaiting->isOfferRunning()
				? \amap\SubscriptionLib::getPlaceFreeFrom($data->eContract, new Collection([$eContractWaiting['customer']]))
				: NULL;
		}

	}

	if($tab === 'reglages') {
		$data->propertiesPayment = \amap\ContractLib::getPropertiesPayment(period: $data->eContract->hasPeriod());
		// Le règlement qui ne se propose pas se lit en phrase, comme sur la relecture, et la phrase nomme
		// ses moyens (`ContractUi::getPaymentLocked()`).
		if($data->eContract->assertUpdatePayment() === FALSE) {
			$data->eContract['cMethodAccepted'] = \amap\ContractLib::getPaymentMethods($data->eContract);
		}
		// Le régime d'absence figé se montre sans choix : l'étape `Contract::absence.locked` refuserait
		// à l'envoi tout autre régime que celui qui est enregistré.
		$data->absenceLocked = \amap\SubscriptionDistributionLib::hasAbsenceByContract($data->eContract);
		// La commande figée se montre sans choix dès qu'une souscription est signée, pour la même raison
		// (`Contract::subscriptionEndClosesOrder.signed`).
		$data->closesOrderLocked = (\amap\SubscriptionLib::countEngagedByContract($data->eContract) > 0);
	}

	// La troisième marche du tunnel ne se rend qu'à qui pourra la terminer : ses deux voisines refusent
	// sur `canManage()` (`creer` et `publier`, plus bas), et son dernier geste promet un brouillon que
	// `Contract::canWrite()` refuserait d'écrire. Le droit se lit ici, la vue n'ayant à choisir
	// qu'entre la marche et l'onglet, qui se rend alors en lecture avec ses onglets et son badge.
	// Jamais côté collectif, où la marche suivante, celle qui publie, n'est pas servie.
	$data->tunnel = (
		$side === \amap\Contract::PRODUCER
		and $tab === 'produits'
		and $data->eContract['status'] === \amap\Contract::DRAFT
		and $data->eProducer['producer']->canManage()
	);

	// La roue d'une ligne ne propose pas de retirer une formule qu'un engagement désigne, ni la
	// dernière d'un contrat ouvert : `ContractProductLib::delete()` le refuserait.
	if($tab === 'produits' and $data->tunnel === FALSE) {
		\amap\ContractProductLib::fillEngaged($data->eContract);
		$data->eContract['productsRemovable'] = $data->eContract->acceptProductsLeft($data->eContract['cContractProduct']->count() - 1);
	}

	// La fiche au-dessus des onglets donne le prix et l'engagement de chaque formule : un adhérent
	// souscrit une formule, il ne paie jamais toutes les lignes du contrat. Les montants se calculent
	// sur les lignes que `$applyContract` vient de charger et dont il a posé les prix, sans requête.
	\amap\ContractProductLib::fillAmounts($data->eContract);

	// Les rangs de la marche des produits, qui propose à cocher les produits que le contrat peut
	// recevoir, et le prix de chacun sur une grille qui le porte. Sa saisie d'un produit neuf part
	// du taux de TVA que le panneau d'ajout propose d'abord.
	if($data->tunnel) {
		// Le compte des dates tenues, que lit la barre des marches pour rouvrir « La période »
		// (`Contract::acceptUpdatePeriod()`).
		$data->eContract['producer']['holds'] = \amap\DistributionHolderLib::countUpcomingByProducer($data->eContract['producer']);
		$data->ccOffer = \amap\ContractProductLib::getOffersByContract($data->eContract);
		\amap\ContractProductLib::fillCandidates($data->eContract, $data->ccOffer);
		$data->eProductNew = \amap\ContractProductLib::getNewProduct($data->eContract);
	}

	$data->tab = $tab;

	throw new DynamicAction($data);

};

/**
 * Qui peut ouvrir un contrat depuis ce côté. La ferme ne l'ouvre qu'à qui la gère, et non à tout
 * `canSelling()` : sa troisième marche écrit les lignes de produit, que `Contract::canWrite()`
 * réserve à ce droit. Le collectif l'ouvre à qui prépare (`Contract::canCreate()`), le tunnel
 * s'arrêtant pour lui à l'écriture du brouillon. Des deux côtés, le rattachement doit encore prendre
 * un contrat (`Contract::acceptCreate()`).
 */
$readCreate = function($data): bool {

	if($data->side === \amap\Contract::PRODUCER) {
		return (
			$data->eProducer['producer']->canManage() and
			\amap\ContractLib::getNew($data->eProducer)->acceptCreate()
		);
	}

	return \amap\ContractLib::getNew($data->eProducer)->assertCreate();

};

$readList = fn(string $side) => function($data) use ($readProducer, $readCreate, $side) {

	$readProducer($data, $side);

	// La barre d'onglets de l'AMAP, que seul le côté ferme rend, compte les contrats du moment.
	if($side === \amap\Contract::PRODUCER) {
		\amap\WalletLib::fillByProducer($data->eProducer);
		\amap\ContractLib::fillCurrentByProducer($data->eProducer);
	}

	$cContract = \amap\ContractLib::getByProducer($data->eProducer);

	$data->contracts = $cContract->count();

	// Les dates tenues servent trois fois : un contrat ne s'ouvre que sur elles (décidé le 2026-11-20),
	// l'écran offre de choisir la période d'un brouillon qui n'en a pas dès qu'il y en a
	// (`ContractLib::fillAwaited()`), et dit sinon pourquoi elle attend.
	$data->cDistributionHeld = \amap\DistributionHolderLib::getUpcomingByProducer($data->eProducer);
	$data->eProducer['holds'] = $data->cDistributionHeld->count();

	// Le bloc vide n'offre de choisir ses dates que sur une AMAP qui a des distributions à venir.
	\amap\DistributionLib::fillDistributionsDesignableByProducers(new Collection([$data->eProducer['id'] => $data->eProducer]));

	// La page montre les brouillons et les contrats en cours ou à venir, et les terminés : tous ceux
	// qui ne sont pas archivés, les archivés de l'année, et tous avec `?all=1`.
	$data->finishedAll = GET('all', 'bool');

	[$data->cContract, $data->cContractFinished, $data->finishedOlder, $data->finishedPlaces] = \amap\ContractLib::splitByProducer($data->eProducer, $cContract, $side, $data->finishedAll);

	$data->create = ($readCreate($data) and $data->eProducer['holds'] > 0);

	throw new DynamicAction($data);

};

$readTunnel = fn(string $side) => function($data) use ($readProducer, $readCreate, $side) {

	$readProducer($data, $side);

	// Un contrôle tient les deux bouts du refus côté ferme,
	// `ContractTest::testTheTunnelIsClosedToWhoSellsWithoutManaging()`.
	if($readCreate($data) === FALSE) {
		throw new NotAllowedAction();
	}

	$data->cDistributionHeld = \amap\DistributionHolderLib::getUpcomingByProducer($data->eProducer);

	// Un contrat porte sur les distributions que le producteur livre : sans une date tenue, le tunnel
	// ne s'ouvre pas, dès sa première marche (décidé le 2026-11-20), et le renvoi mène au bloc où
	// elles se choisissent, la fiche du producteur côté collectif, son écran de l'AMAP côté ferme.
	if($data->cDistributionHeld->empty()) {
		throw new RedirectAction(match($side) {
			\amap\Contract::AMAP => \amap\ProducerUi::urlSheet($data->eProducer),
			\amap\Contract::PRODUCER => \amap\ListUi::urlAmap($data->eStructure, $data->eProducer)
		}.'#'.\amap\DistributionUi::getHeldBlockId($data->eProducer));
	}

	$data->profile = GET('profile');

	if(in_array($data->profile, \amap\Contract::getProfilesCreate(), TRUE) === FALSE) {
		$data->profile = NULL;
	}

	// La première marche est un formulaire GET sur sa propre adresse : sans profil ouvrable, elle se
	// rend, et la seconde ne s'atteint qu'avec un profil que la création accepte. « Le type de contrat » y
	// ramène depuis la seconde avec `etape=profil` (`ContractUi::urlCreateProfile()`), et le profil de
	// l'adresse y reste coché. Un seul profil ouvrable se pose sans marche.
	if(\amap\Contract::hasProfileChoice()) {

		if($data->profile === NULL or GET('etape') === 'profil') {

			$data->step = 1;

			throw new DynamicAction($data);

		}

	} else {
		$data->profile = \amap\Contract::getProfilesCreate()[0];
	}

	$data->step = 2;

	$data->eContract = \amap\ContractLib::getNew($data->eProducer, $data->cDistributionHeld);
	$data->eContract['profile'] = $data->profile;

	$data->calendar = \amap\ContractLib::getHeldCalendarByContract($data->eContract, $data->cDistributionHeld);

	throw new DynamicAction($data);

};

/**
 * Le calendrier de la seconde marche seul, rejoué quand une borne de la période ou le rythme change :
 * une action ne renvoie que ce qui change. La porte est celle de la marche, et une borne absente ou
 * mal formée reprend celle que la marche propose, la date tenue au bout de la saison.
 *
 * Le rythme ne se lit que parmi ceux du schéma (`Producer.datesFrequency`), et les cases décochées à
 * la main ou cochées en plus, en entiers, parmi les dates tenues : rien d'autre de l'adresse n'atteint
 * le calendrier, et rien ne s'écrit.
 */
$readTunnelCalendar = fn(string $side) => function($data) use ($readProducer, $readCreate, $side) {

	$readProducer($data, $side);

	if($readCreate($data) === FALSE) {
		throw new NotAllowedAction();
	}

	$data->cDistributionHeld = \amap\DistributionHolderLib::getUpcomingByProducer($data->eProducer);

	// La marche ne s'ouvre que sur des dates tenues (`$readTunnel`) : sans elles, il n'y a plus rien à rejouer.
	if($data->cDistributionHeld->empty()) {
		throw new NotExpectedAction('No held distribution');
	}

	$eContract = \amap\ContractLib::getNew($data->eProducer, $data->cDistributionHeld);
	// Le calendrier ne se rejoue que sur des dates tenues, donc sur une période : une borne vide ou mal
	// formée reprend la proposée.
	$eContract['startAt'] = \amap\Contract::GET('startAt', 'startAt') ?? $eContract['startAt'];
	$eContract['endAt'] = \amap\Contract::GET('endAt', 'endAt') ?? $eContract['endAt'];

	$held = $data->cDistributionHeld->getIds();

	$getHeld = fn(string $name): array => array_values(array_intersect(
		array_map(fn($value) => is_scalar($value) ? (int)$value : 0, GET($name, 'array')),
		$held
	));

	$data->calendar = \amap\ContractLib::getHeldCalendar(
		$eContract,
		$data->cDistributionHeld,
		\amap\Producer::GET('datesFrequency', 'datesFrequency'),
		$getHeld('distributionsUnchecked'),
		$getHeld('distributionsExtra')
	);

	$data->side = $side;

	throw new ViewAction($data);

};

/**
 * Le contrat d'une des marches du tunnel qui se tiennent sur le contrat écrit sans être des onglets
 * de sa fiche : les deux dernières, et les deux premières qu'un brouillon rouvre.
 */
$readTunnelContract = function($data) use ($readProducer, $applyContract): void {

	$readProducer($data, \amap\Contract::PRODUCER);

	// L'autre bout du tunnel que `creer` garde déjà, et pour la même raison : `Contract::canWrite()`
	// redemandera ce droit au geste. La fiche s'appuie sur ce refus pour ne pas servir les mots de
	// ces marches à qui vend sans gérer (`ContractUi::getSubscriptions()`).
	if($data->eProducer['producer']->canManage() === FALSE) {
		throw new NotAllowedAction();
	}

	$data->eContract = \amap\ContractLib::getByProducerAndId($data->eProducer, GET('contract'))->validate('canRead');

	// Un contrat publié ou archivé n'a plus rien à régler ni à relire avant de l'être : l'adresse
	// renvoie sur sa fiche plutôt que de rendre une marche que la barre ne montre plus.
	if($data->eContract['status'] !== \amap\Contract::DRAFT) {
		throw new RedirectAction(\amap\ContractUi::urlContract($data->eStructure, $data->eContract));
	}

	$applyContract($data->eContract);

	// Le compte que lit `Contract::acceptUpdatePeriod()` : un brouillon mène à la marche « La période »
	// dès que son producteur tient une date. Celui des distributions à venir de l'AMAP
	// dit si la marche offre de les choisir (`Producer::acceptUpdateDates()`).
	$data->eContract['producer']['holds'] = \amap\DistributionHolderLib::countUpcomingByProducer($data->eContract['producer']);
	\amap\DistributionLib::fillDistributionsDesignableByProducers(new Collection([$data->eContract['producer']['id'] => $data->eContract['producer']]));

};

new \structure\StructurePage()
	->applyElement(fn($data, \structure\Structure $e) => \structure\StructureLib::connectDatabase($e, migrate: $e->canRead()))
	->read('/ferme/{id}/amap/{amap}/contrats', $readList(\amap\Contract::PRODUCER), validate: ['canSelling'])
	->read('/ferme/{id}/amap/{amap}/contrats/creer', $readTunnel(\amap\Contract::PRODUCER), validate: ['canSelling'])
	->read('/ferme/{id}/amap/{amap}/contrats/creer/calendrier', $readTunnelCalendar(\amap\Contract::PRODUCER), validate: ['canSelling'])
	// ⚠️ `{contract@int}` et non `{contract}` : le routeur rend **toutes** les routes compatibles
	// avec l'adresse (`Route::getCompatiblePages()`), et un joker sans cast accepte aussi `creer`.
	// Les deux pages tournaient alors sur `/contrats/creer`, celle-ci la première, et la lecture du
	// contrat « creer » rendait un 404 à la place du tunnel. Le cast rend la route incompatible.
	->read('/ferme/{id}/amap/{amap}/contrats/{contract@int}', $readContract(\amap\Contract::PRODUCER, ''), validate: ['canSelling'])
	->read('/ferme/{id}/amap/{amap}/contrats/{contract@int}/distributions', $readContract(\amap\Contract::PRODUCER, 'distributions'), validate: ['canSelling'])
	->read('/ferme/{id}/amap/{amap}/contrats/{contract@int}/produits', $readContract(\amap\Contract::PRODUCER, 'produits'), validate: ['canSelling'])
	->read('/ferme/{id}/amap/{amap}/contrats/{contract@int}/attente', $readContract(\amap\Contract::PRODUCER, 'attente'), validate: ['canSelling'])
	->read('/ferme/{id}/amap/{amap}/contrats/{contract@int}/reglages', $readContract(\amap\Contract::PRODUCER, 'reglages'), validate: ['canSelling'])
	->read('/ferme/{id}/amap/{amap}/contrats/{contract@int}/bilan', $readContract(\amap\Contract::PRODUCER, 'bilan'), validate: ['canSelling'])
	// Le type d'un brouillon, la première marche rouverte sur le contrat écrit. Seul le producteur le
	// change, la marche ne vivant que de ce côté (`Contract::assertUpdateProfile()`).
	->read('/ferme/{id}/amap/{amap}/contrats/{contract@int}/type', function($data) use ($readTunnelContract) {

		$readTunnelContract($data);

		if(\amap\Contract::hasProfileChoice() === FALSE) {
			throw new RedirectAction(\amap\ContractUi::urlContract($data->eStructure, $data->eContract, 'produits'));
		}

		$data->eContract['profileSettings'] = \amap\ContractLib::hasProfileSettings($data->eContract);

		throw new ViewAction($data);

	}, validate: ['canSelling'])
	// La période d'un brouillon, sur les dates que le bureau a posées depuis. Un brouillon ouvert sans
	// date tenue la reçoit comme à la marche 2, de la première date tenue à venir jusqu'à la dernière
	// de sa saison ; un brouillon qui a la sienne la retrouve.
	->read('/ferme/{id}/amap/{amap}/contrats/{contract@int}/periode', function($data) use ($readTunnelContract) {

		$readTunnelContract($data);

		if($data->eContract->acceptUpdatePeriod() === FALSE) {
			throw new RedirectAction(\amap\ContractUi::urlPublish($data->eStructure, $data->eContract));
		}

		$data->cDistributionHeld = \amap\DistributionHolderLib::getUpcomingByProducer($data->eProducer);

		if($data->eContract->hasPeriod() === FALSE) {
			$eContractNew = \amap\ContractLib::getNew($data->eProducer, $data->cDistributionHeld);
			$data->eContract['startAt'] = $eContractNew['startAt'];
			$data->eContract['endAt'] = $eContractNew['endAt'];
		}

		$data->properties = \amap\ContractLib::getPropertiesPeriod();
		$data->propertiesDates = \amap\ContractLib::getPropertiesPaymentDates($data->eContract);

		// Le plafond du champ « Échéances » est le nombre de distributions de la période proposée,
		// qui n'est pas écrite : aucune lecture du contrat en base ne peut les compter.
		if($data->propertiesDates !== []) {
			$data->eContract['cDistribution'] = \amap\ContractLib::getDistributionsByContract($data->eContract);
			$data->eContract['paymentDatesMonthly'] = \amap\ContractLib::getPaymentDatesMonthly($data->eContract, $data->eContract['cDistribution']);
		}

		$data->calendar = \amap\ContractLib::getHeldCalendarByContract($data->eContract, $data->cDistributionHeld);

		throw new ViewAction($data);

	}, validate: ['canSelling'])
	// Les deux dernières marches du tunnel, qui ne sont pas des onglets : elles ne rendent ni
	// l'en-tête ni la barre des onglets, et se quittent par leurs boutons.
	->read('/ferme/{id}/amap/{amap}/contrats/{contract@int}/reglement', function($data) use ($readTunnelContract) {

		$readTunnelContract($data);

		$data->properties = \amap\ContractLib::getPropertiesPayment(period: $data->eContract->hasPeriod());

		throw new ViewAction($data);

	}, validate: ['canSelling'])
	->read('/ferme/{id}/amap/{amap}/contrats/{contract@int}/publier', function($data) use ($readTunnelContract) {

		$readTunnelContract($data);

		// Le montant de chaque formule par distribution, sur les lignes que `$applyContract` vient de
		// charger et dont il a posé les prix.
		\amap\ContractProductLib::fillAmounts($data->eContract);

		// Les règles relues par la marche, et celles qui se contredisent.
		$data->eContract['cMethodAccepted'] = \amap\ContractLib::getPaymentMethods($data->eContract);
		$data->eContract['changeRank'] = \amap\SubscriptionRequestLib::getChangeRank($data->eContract, $data->eContract['cDistribution']->count());
		$data->eContract['conflicts'] = \amap\ContractLib::getConflicts($data->eContract);

		[, $data->eContract['cCatalogShop']] = \amap\ContractLib::getShopCatalogs($data->eContract, $data->eContract['cContractProduct']);

		throw new ViewAction($data);

	}, validate: ['canSelling']);

// Les mêmes écrans sous la fiche du producteur, gardés comme elle. `publier` n'y est pas : la marche
// publie, et un contrat que le collectif prépare se publie chez le producteur.
new \structure\StructurePage()
	->applyElement(fn($data, \structure\Structure $e) => \structure\StructureLib::connectDatabase($e, migrate: $e->canRead()))
	->read('/ferme/{id}/producteurs/{producer}/contrats', $readList(\amap\Contract::AMAP), validate: ['isAmap', 'canAmapCollective'])
	->read('/ferme/{id}/producteurs/{producer}/contrats/creer', $readTunnel(\amap\Contract::AMAP), validate: ['isAmap', 'canAmapCollective'])
	->read('/ferme/{id}/producteurs/{producer}/contrats/creer/calendrier', $readTunnelCalendar(\amap\Contract::AMAP), validate: ['isAmap', 'canAmapCollective'])
	->read('/ferme/{id}/producteurs/{producer}/contrats/{contract@int}', $readContract(\amap\Contract::AMAP, ''), validate: ['isAmap', 'canAmapCollective'])
	->read('/ferme/{id}/producteurs/{producer}/contrats/{contract@int}/distributions', $readContract(\amap\Contract::AMAP, 'distributions'), validate: ['isAmap', 'canAmapCollective'])
	->read('/ferme/{id}/producteurs/{producer}/contrats/{contract@int}/produits', $readContract(\amap\Contract::AMAP, 'produits'), validate: ['isAmap', 'canAmapCollective'])
	->read('/ferme/{id}/producteurs/{producer}/contrats/{contract@int}/attente', $readContract(\amap\Contract::AMAP, 'attente'), validate: ['isAmap', 'canAmapCollective'])
	->read('/ferme/{id}/producteurs/{producer}/contrats/{contract@int}/reglages', $readContract(\amap\Contract::AMAP, 'reglages'), validate: ['isAmap', 'canAmapCollective'])
	->read('/ferme/{id}/producteurs/{producer}/contrats/{contract@int}/bilan', $readContract(\amap\Contract::AMAP, 'bilan'), validate: ['isAmap', 'canAmapCollective']);

/**
 * La page Contrats du bureau (menu Producteurs) : les contrats de tous les producteurs actifs du
 * collectif, en lecture. Elle se garde par `canManage()` et non par `canAmapCollective()`, qui
 * laisserait le référent d'un seul producteur lire ceux des autres. La priorité passe le chemin
 * devant `/ferme/{id}/producteurs/{producer}`, qui prendrait « contrats » pour un producteur.
 */
new \structure\StructurePage()
	->applyElement(fn($data, \structure\Structure $e) => \structure\StructureLib::connectDatabase($e, migrate: $e->canRead()))
	->read([['/ferme/{id}/producteurs/contrats', '@priority' => 1]], function($data) {

		$data->eStructure = $data->e;
		$data->help = \amap\StartLib::hasHelp($data->eStructure);

		$data->cProducer = \amap\ProducerLib::getByAmap($data->eStructure);

		$cContract = \amap\ContractLib::getByProducers($data->cProducer);

		// Les dates tenues à venir de chaque producteur, dans la forme de
		// `DistributionHolderLib::getUpcomingByProducer()`, que lit la fiche d'un brouillon sans période.
		$ccDistributionHeld = [];

		foreach(\amap\DistributionHolderLib::getUpcomingByProducers($data->cProducer) as $eDistributionHolder) {
			$ccDistributionHeld[$eDistributionHolder['producer']['id']] ??= new Collection();
			$ccDistributionHeld[$eDistributionHolder['producer']['id']][$eDistributionHolder['distribution']['id']] = $eDistributionHolder['distribution'];
		}

		// Un archivé ne lit ni ses distributions ni sa reconduction.
		$cContractLive = $cContract->find(fn(\amap\Contract $eContract) => $eContract['status'] !== \amap\Contract::ARCHIVED, clone: FALSE);

		\amap\ContractLib::applyDistributions($cContractLive);
		\amap\ContractLib::fillRenewable($cContractLive, $cContract);

		$data->finishedAll = GET('all', 'bool');

		[$cContractShown, $data->cContractFinished, $data->finishedOlder] = \amap\ContractLib::split($cContract, $data->finishedAll);

		\amap\ContractLib::fillCurrent($cContractShown);
		\amap\BalanceLib::fillAmountsByContracts($cContractShown);
		\amap\BalanceLib::fillBalanceByContracts($data->cContractFinished);

		$data->finishedPlaces = \amap\SubscriptionLib::countPlacesTakenByContracts($data->cContractFinished);

		foreach($data->cProducer as $eProducer) {
			$eProducer['cContract'] = $cContractShown->find(fn(\amap\Contract $eContract) => $eContract['producer']->is($eProducer), clone: FALSE);
			$eProducer['cDistributionHeld'] = $ccDistributionHeld[$eProducer['id']] ?? new Collection();
		}

		throw new AmapAction($data);

	}, validate: ['isAmap', 'canManage']);

/**
 * La structure sous laquelle ramener celui qui vient de créer, dupliquer ou supprimer un contrat, ou
 * d'y ajouter un produit depuis le panneau :
 * le côté d'où part le geste voyage dans le POST, et ne se devine pas du droit, un même compte
 * pouvant gérer la ferme et tenir le bureau. L'adresse d'arrivée garde sa propre porte, donc une
 * origine forgée mène à un refus et jamais à une lecture.
 */
$getStructureBack = fn(\amap\Contract $eContract): \structure\Structure => (POST('origin') === 'amap')
	? $eContract['producer']['amap']
	: $eContract['producer']['producer'];

/**
 * La fiche du contrat, sous la structure d'où part l'archivage : la page entière qui archive et le
 * panneau rouvert sur un contrat archivé y mènent, faute d'un écran dessous à recharger. Une origine
 * inconnue mène au côté producteur, dont l'adresse garde sa propre porte.
 */
$getUrlByOrigin = function(string $origin, \amap\Contract $eContract, string $success = ''): string {

	$eStructure = match($origin) {
		'amap' => $eContract['producer']['amap'],
		default => $eContract['producer']['producer']
	};

	return \amap\ContractUi::urlContract($eStructure, $eContract, success: $success);

};

/**
 * Le produit que le panneau d'ajout présélectionne, passé dans l'adresse. Il se borne à la structure
 * productrice, comme `createProductIngredient` : le panneau s'ouvre au référent qui compose, et un
 * identifiant forgé lirait sinon le produit et l'exemple de panier d'une autre ferme.
 *
 * Les deux lectures qui l'emploient montrent l'exemple de panier comme la fiche (`$applyContract`).
 */
$getProductComposed = function(\amap\Contract $eContract): \product\Product {

	$eProduct = \product\ProductLib::getById(GET('product'), \product\Product::getSelectionWithoutPlant());

	if($eProduct->notEmpty()) {
		$eProduct->validateProperty('structure', $eContract['producer']['producer']);
	}

	return $eProduct;

};

/**
 * La ligne ajoutée depuis la marche des produits se pose seule parmi les rangs de la marche, et le
 * reste de l'écran ne se redessine pas : les cases et les quantités pas encore enregistrées
 * n'existent que dans le formulaire, qu'un rechargement viderait. Les lignes se lisent comme la
 * marche les lit (`$applyContract`), et le rang propose les grilles qui portent son produit.
 */
$throwTunnelLine = function($data, \amap\ContractProduct $eContractProduct, string $fqn) use ($applyContract): never {

	$applyContract($data->e);

	$data->eContractProduct = $data->e['cContractProduct'][$eContractProduct['id']];
	$data->ccOffer = \amap\ContractProductLib::getOffersByContract($data->e);
	$data->fqn = $fqn;

	\amap\ContractProductLib::fillOffered(new Collection([$data->eContractProduct['product']]), $data->ccOffer);

	throw new ViewAction($data);

};

$getCreateElement = function($data) {

	// Le rattachement vient du formulaire et non de l'adresse, l'action étant postée en ajax. La
	// porte reste celle de l'élément : `Contract::canCreate()` laisse préparer la structure
	// productrice, le bureau du collectif et le référent qu'elle a désigné, et `acceptCreate()`
	// refuse un rattachement que le collectif a retiré.
	$eProducer = \amap\ProducerLib::readByElement('amap\\Producer', POST('producer', '?int'))->validate();

	// Le compte que lit l'étape `heldDates` : un contrat ne s'ouvre que sur des dates tenues.
	$eProducer['holds'] = \amap\DistributionHolderLib::countUpcomingByProducer($eProducer);

	return \amap\ContractLib::getNew($eProducer);

};

new \amap\ContractPage()
	->getCreateElement($getCreateElement)
	->getElement(fn($data) => \amap\ProducerLib::readByElement('amap\\Contract', INPUT('id', '?int')))
	// Les trois listes que les étapes nommées de `Contract::properties()` relisent au build, et que
	// seul le Lib peut lire. `doCreate` ne passe pas ici et n'en a pas besoin : aucune des sept
	// propriétés de `getPropertiesCreate()` n'a d'étape qui les lise.
	->applyElement(function($data, \amap\Contract $eContract) {
		\amap\ContractLib::prepareSettings($eContract);
	})
	/**
	 * Les étapes de `ModulePage::doCreate()`, avec les dates que la marche écarte entre le `build()` et
	 * l'écriture : elles se jugent contre les dates tenues de la période construite, que
	 * `getCreateElement()` ne connait pas encore (`ContractExclusionLib::prepareByInput()`).
	 */
	->post('doCreate', function($data) use ($getCreateElement, $getStructureBack) {

		$e = $getCreateElement($data);
		$e->validate('canCreate', 'acceptCreate');

		$fw = new FailWatch();

		$e->build(\amap\ContractLib::getPropertiesCreate(), $_POST, new PropertyList('create'));

		$fw->validate();

		\amap\ContractExclusionLib::prepareByInput($e, \amap\DistributionHolderLib::getUpcomingByProducer($e['producer']), $_POST);

		$fw->validate();

		\amap\ContractLib::create($e);

		$fw->validate();

		throw new RedirectAction(\amap\ContractUi::urlContract($getStructureBack($e), $e, 'produits', 'amap\Contract::created'));

	})
	// Les réglages sont un formulaire et une écriture, là où ils étaient cinq : les trois règles de
	// retrait sont parties au rattachement, et ce qui reste tient dans un écran qu'on relit d'un coup.
	// Chez un producteur retiré, le règlement s'y lit sans s'y écrire (`Contract::acceptUpdatePayment()`).
	->doUpdateProperties('doUpdateSettings', fn(\amap\Contract $e) => [
		'places', ...\amap\ContractLib::getPropertiesClosesOrder($e), 'subscriptionEndAt', 'subscriptionDelay', 'subscriptionLate',
		...\amap\ContractLib::getPropertiesByProfile($e['profile']),
		...($e->acceptUpdatePayment() ? \amap\ContractLib::getPropertiesPayment(period: $e->hasPeriod()) : []),
		'conditions', 'description'
	], fn($data) => throw new ReloadAction('amap', 'Contract::updated'), validate: ['canPrepare', 'acceptUpdate'])
	// Une règle relue sur la dernière marche du tunnel, changée dans son panneau, sous la paire des
	// réglages qu'elle découpe. La marche se recharge derrière le panneau, et ses contradictions avec.
	// Le règlement pose en plus sa question d'état (`Contract::acceptUpdatePayment()`), au panneau comme
	// à l'action : la paire du `validate` vaut pour toutes les règles, qui ne se ferment pas avec lui.
	->read('updateRule', function($data) {

		$data->rule = GET('rule');

		if($data->rule === \amap\ContractLib::RULE_PAYMENT) {
			$data->e->validate('acceptUpdatePayment');
			\amap\ContractLib::fillScheduleDates($data->e);
		}

		$data->properties = \amap\ContractLib::getRuleProperties($data->e, $data->rule) ?: throw new NotExpectedAction('Unknown rule');

		throw new ViewAction($data);

	}, validate: ['canPrepare', 'acceptUpdate'])
	->doUpdateProperties(
		'doUpdateRule',
		function(\amap\Contract $e) {

			if(POST('rule') === \amap\ContractLib::RULE_PAYMENT) {
				$e->validate('acceptUpdatePayment');
			}

			return \amap\ContractLib::getRuleProperties($e, POST('rule')) ?: throw new NotExpectedAction('Unknown rule');

		},
		fn($data) => throw new ReloadAction('amap', 'Contract::updated'),
		validate: ['canPrepare', 'acceptUpdate']
	)
	// La paire est celle de la transition et non celle de l'écriture : publier n'est pas mettre à
	// jour, et un contrat déjà publié ne se republie pas.
	->write('doPublish', function($data) {

		\amap\ContractLib::publish($data->e);

		// L'origine voyage dans le geste, elle ne se devine pas de l'état : la dernière marche du
		// tunnel disparaît avec la publication, et un rechargement y rendrait une redirection sans
		// message.
		if(POST('origin') === 'tunnel') {
			throw new RedirectAction(\amap\ContractUi::urlContract($data->e['producer']['producer'], $data->e, '', 'amap\Contract::published'));
		}

		throw new ReloadAction('amap', 'Contract::published');

	}, validate: ['canPublish', 'acceptPublish'])
	// L'export suit l'onglet Bilan : rien tant que le contrat n'est pas archivé.
	->read('exportBalance', function($data) {

		if(\amap\BalanceLib::hasByContract($data->e) === FALSE) {
			throw new NotExistsAction('Balance');
		}

		$balance = \amap\BalanceLib::getByContract($data->e, $data->e->canReadWallets());

		throw new CsvAction(new \amap\CsvUi()->getExportProducerBalance($balance['cSubscription'], $balance['wallets']), 'bilan-contrat-'.$data->e['id'].'.csv');

	}, validate: ['canExportBalance'])
	// Le panneau pèse l'archivage plutôt que de le confirmer.
	//
	// La porte de l'état se pose dans le corps : rouvert sur un contrat archivé, par le rechargement qui
	// suit l'archivage en page entière ou par son adresse, le panneau mène à la fiche, qui reste
	// lisible. Tout autre état fermé garde son refus.
	//
	// Il nomme aussi ce qui reste ouvert sur le contrat, sans le bloquer : c'est ce que la clôture de
	// la saison disait avant d'archiver (chantier sans saison, lot 3).
	->read('archive', function($data) use ($getUrlByOrigin) {

		if($data->e['status'] === \amap\Contract::ARCHIVED) {
			throw new RedirectAction($getUrlByOrigin(GET('origin'), $data->e), httpStatus: 'HTTP/1.1 302 Found');
		}

		$data->e->validate('acceptArchive');

		$data->open = \amap\BalanceLib::getOpenByContract($data->e);

		// Le côté d'où part le geste, lu sur l'adresse en panneau comme en page entière, et tenu par le
		// droit : une origine forgée par qui ne gère pas le bureau rend le panneau du producteur. Le côté
		// choisit le lien des cagnottes, et seul le bureau propose de prévenir le producteur, avec son
		// bilan, quand le contrat a livré. Le producteur qui archive le sien n'a pas à s'écrire.
		$data->side = (GET('origin') === 'amap' and $data->e['producer']['amap']->canManage())
			? \amap\Contract::AMAP
			: \amap\Contract::PRODUCER;

		$data->hasDates = \amap\BalanceLib::hasDates($data->e);
		$data->notify = ($data->side === \amap\Contract::AMAP and $data->hasDates);

		// La requête dit si un écran est dessous : le panneau le recharge après l'archivage, la page
		// entière n'en a pas, et c'est elle seule qui poste l'origine.
		if(Route::getRequestedWith() === 'ajax') {
			$data->e['origin'] = NULL;
		} else {
			$data->e['origin'] = match(GET('origin')) {
				'amap' => 'amap',
				default => 'producer'
			};
		}

		throw new ViewAction($data);

	}, validate: ['canArchive'])
	->write('doArchive', function($data) use ($getUrlByOrigin) {

		// Prévenir le producteur au nom de l'AMAP reste au bureau : une case postée à la main par un
		// autre ne fait rien envoyer.
		$notified = \amap\ContractLib::archive($data->e, POST('notify', 'bool') and $data->e['producer']['amap']->canManage());

		$fqn = $notified ? 'Contract::archivedNotified' : 'Contract::archived';

		// Sans origine postée, le panneau se recharge sur l'écran qu'il recouvre. La page entière en poste
		// une : recharger son adresse rouvrirait l'archivage fermé.
		if(POST('origin') === '') {
			throw new ReloadAction('amap', $fqn);
		}

		throw new RedirectAction($getUrlByOrigin(POST('origin'), $data->e, 'amap\\'.$fqn), httpStatus: 'HTTP/1.1 302 Found');

	}, validate: ['canArchive', 'acceptArchive'])
	// La paire n'est pas celle de l'écriture : le droit se pose sur la source, l'état sur ce qu'on
	// crée. Le défaut `acceptWrite` fermerait la duplication d'un contrat archivé, c'est-à-dire le
	// cas principal, sans aucun message.
	->read('duplicate', function($data) {

		$data->eProducer = \amap\ProducerLib::getById($data->e['producer']['id'], \amap\Producer::getSelection());

		$cDistributionUpcoming = \amap\DistributionHolderLib::getUpcomingByProducer($data->eProducer);

		$data->eProducer['holds'] = $cDistributionUpcoming->count();
		\amap\DistributionLib::fillDistributionsDesignableByProducers(new Collection([$data->eProducer['id'] => $data->eProducer]));

		// Sans date tenue à venir, `doDuplicate` refuserait la copie (`heldDates`) : le panneau mène
		// alors à ce qui manque (`ContractUi::duplicateMissing()`), poser les dates de l'AMAP ou
		// choisir les siennes.
		if($data->eProducer['holds'] === 0) {

			$data->eStructureAmap = \structure\StructureLib::getById($data->e['producer']['amap']['id']);

			throw new ViewAction($data);

		}

		// Le nom et les deux dates se préremplissent sur la copie proposée, et ses échéances sont
		// celles que `doDuplicate` poserait sur ces deux dates.
		$cDistributionInContract = \amap\DistributionHolderLib::getInContractByProducer($data->eProducer);

		$data->eContractNext = \amap\ContractLib::getDuplicateProposed($data->e, $cDistributionUpcoming, $cDistributionInContract);
		$data->cDistributionNext = \amap\ContractLib::getHeldByPeriod($cDistributionInContract, $data->eContractNext['startAt'], $data->eContractNext['endAt']);

		\amap\ContractLib::fillPeriodSchedule($data->e, $data->eContractNext);

		throw new ViewAction($data);

	}, validate: ['canPrepare', 'acceptCreate', 'acceptDuplicate'])
	// Les distributions que les deux dates du panneau couvrent, redites à la saisie. Rien ne s'écrit,
	// et deux dates qui ne font pas une période ne disent rien.
	->read('getDuplicateTerms', function($data) {

		$startAt = GET('startAt');
		$endAt = GET('endAt');

		$data->cDistribution = NULL;
		$data->eContractCopy = new \amap\Contract();

		if(\Filter::check('date', $startAt) and \Filter::check('date', $endAt) and $startAt <= $endAt) {

			$cDistributionHeld = \amap\DistributionHolderLib::getInContractByProducer($data->e['producer']);

			$data->cDistribution = \amap\ContractLib::getHeldByPeriod($cDistributionHeld, $startAt, $endAt);

			// La copie que `doDuplicate` posterait, pour en nommer les échéances.
			$data->eContractCopy = \amap\ContractLib::getDatesMoved($data->e, $startAt, $endAt, $cDistributionHeld);
			\amap\ContractLib::fillPeriodSchedule($data->e, $data->eContractCopy);

		}

		throw new ViewAction($data);

	}, validate: ['canPrepare', 'acceptCreate', 'acceptDuplicate'])
	->write('doDuplicate', function($data) use ($getStructureBack) {

		// Le compte que lit l'étape `heldDates`, sur la copie comme sur sa période.
		$data->e['producer']['holds'] = \amap\DistributionHolderLib::countUpcomingByProducer($data->e['producer']);

		$eContractCopy = \amap\ContractLib::duplicate($data->e, POST('name'), $_POST);

		throw new RedirectAction(\amap\ContractUi::urlContract($getStructureBack($data->e), $eContractCopy, 'produits', 'amap\Contract::duplicated'));

	}, validate: ['canPrepare', 'acceptCreate', 'acceptDuplicate'])
	// La source se lit dans la liste des sources et jamais telle quelle : c'est la liste qui la borne
	// au rattachement de la cible.
	->read('renew', function($data) {

		$data->cContractSource = \amap\ContractLib::getRenewSources($data->e);
		$data->eContractSource = $data->cContractSource->empty()
			? new \amap\Contract()
			: $data->cContractSource->get(GET('from', 'int'), $data->cContractSource->first());

		$eSubscriptionNew = \amap\SubscriptionLib::getNewForRenewal($data->e);

		$data->refusal = \amap\SubscriptionLib::getRenewRefusal($eSubscriptionNew);

		// Celles de `SubscriptionLib::getPlacesLeft()`, que `prepareCreate()` a déjà posées.
		$data->placesLeft = $eSubscriptionNew['placesLeft'];

		$data->cSubscriptionSource = ($data->refusal === NULL and $data->eContractSource->notEmpty())
			? \amap\SubscriptionLib::getRenewal($data->eContractSource, $eSubscriptionNew)
			: new Collection();

		$data->placesReady = \amap\SubscriptionLib::countPlacesRenewed($data->cSubscriptionSource);

		throw new ViewAction($data);

	}, validate: ['canWrite', 'acceptRenew'])
	->write('doRenew', function($data) {

		$eContractSource = \amap\ContractLib::getRenewSources($data->e)->get(POST('from', 'int'), new \amap\Contract());

		if($eContractSource->empty()) {
			throw new NotExistsAction('amap\Contract');
		}

		$eSubscriptionNew = \amap\SubscriptionLib::getNewForRenewal($data->e);

		$refusal = \amap\SubscriptionLib::getRenewRefusal($eSubscriptionNew);

		// Le rapport avant le `FailWatch` : ses lignes écartées sont des refus de `build()`, que le
		// `FailWatch` compterait comme des erreurs du geste.
		$cSubscriptionSource = ($refusal === NULL)
			? \amap\SubscriptionLib::getRenewal($eContractSource, $eSubscriptionNew)
			: new Collection();

		$fw = new \FailWatch();

		if($refusal === NULL) {
			$created = \amap\SubscriptionLib::renew($cSubscriptionSource, array_map(intval(...), POST('subscriptions', 'array', [])));
		} else {
			\amap\Contract::fail('renew.refused');
		}

		$fw->validate();

		throw new ReloadAction('amap', 'Contract::renewed', ['created' => $created]);

	}, validate: ['canWrite', 'acceptRenew'])
	->write('doRemindRenewals', function($data) {

		$fw = new \FailWatch();

		[$reminded, $skipped] = \amap\SubscriptionLib::remindRenewals($data->e);

		$fw->validate();

		throw new ReloadAction('amap', 'Contract::renewalsReminded', ['reminded' => $reminded, 'skipped' => $skipped]);

	}, validate: ['canWrite', 'acceptRenew'])
	->doDelete(function($data) use ($getStructureBack) {

		// L'écran d'où part le geste disparaît avec lui : la fiche se lit par un accesseur borné à
		// l'identifiant supprimé, donc un rechargement rendrait 404.
		throw new RedirectAction(\amap\ContractUi::url($getStructureBack($data->e), $data->e['producer']).'?success='.urlencode('amap\Contract::deleted'));

	})
	->read('createProduct', function($data) use ($getProductComposed) {

		// Ouvert par « Plus de champs » de la ligne de saisie de la marche des produits, le panneau
		// n'a que la création : le produit existant s'y choisit déjà, dans la marche.
		$new = (GET('new', 'bool') and $data->e->canUpdate());

		// Le panneau ne lit la liste que pour savoir si le champ a quelque chose à proposer : les
		// identifiants de ce que sa recherche rendrait suffisent.
		$data->cProduct = $new
			? new Collection()
			: \amap\ContractProductLib::getAddableProductsFromQuery($data->e, '', ['id']);
		$data->ccOffer = \amap\ContractProductLib::getOffersByContract($data->e);

		// Le second geste du panneau crée le produit sur place, et une unité est une valeur de la
		// structure : la liste se lit ici, comme l'écran de création d'un produit la lit.
		$data->cUnit = \product\UnitLib::getByStructure($data->e['producer']['producer']);
		$data->eProductNew = \amap\ContractProductLib::getNewProduct($data->e);

		// Ce que la ligne de saisie de la marche a déjà reçu, que « Plus de champs » passe à la
		// création : chaque valeur est filtrée par sa propriété, et une valeur refusée part vide.
		$data->eProductNew['name'] = \product\Product::GET('name', 'name');
		$data->eProductNew['profile'] = \product\Product::GET('profile', 'profile');
		$data->eProductNew['privatePrice'] = \product\Product::GET('privatePrice', 'privatePrice');

		$data->properties = \amap\ContractProductLib::getPropertiesQuantity($data->e);

		$data->eContractProduct = new \amap\ContractProduct([
			'contract' => $data->e,
			'product' => $getProductComposed($data->e),
			'catalog' => new \catalog\Catalog(),
			'number' => \amap\ContractProduct::GET('number', 'number'),
			'orderMin' => \amap\ContractProduct::GET('orderMin', 'orderMin'),
			'orderMax' => \amap\ContractProduct::GET('orderMax', 'orderMax')
		]);

		if($data->eContractProduct['product']->notEmpty()) {
			\amap\ContractProductLib::fillIngredients(new Collection([$data->eContractProduct['product']]), \Clock::date(), onlyPublic: $data->e->canWrite() === FALSE);
		}

		throw new ViewAction($data);

	}, validate: ['canCompose', 'acceptUpdate'])
	// Le second champ du panneau seul : le prix se rejoue quand le produit change, et une action ne
	// renvoie que ce qui change.
	->read('createProductPrice', function($data) use ($getProductComposed) {

		$data->ccOffer = \amap\ContractProductLib::getOffersByContract($data->e);

		$data->eContractProduct = new \amap\ContractProduct([
			'contract' => $data->e,
			'product' => $getProductComposed($data->e),
			'catalog' => new \catalog\Catalog()
		]);

		// Un panier composé déjà créé se choisit en lisant son exemple, comme sur la marche.
		if($data->eContractProduct['product']->notEmpty()) {
			\amap\ContractProductLib::fillIngredients(new Collection([$data->eContractProduct['product']]), \Clock::date(), onlyPublic: $data->e->canWrite() === FALSE);
		}

		throw new ViewAction($data);

	}, validate: ['canCompose', 'acceptUpdate'])
	// La recherche du champ Produit, au panneau d'ajout et sur la marche des produits. Elle n'écrit rien,
	// mais ne sert que l'ajout d'une ligne, et se garde comme lui.
	->read('queryProduct', function($data) {

		$data->query = POST('query');
		$data->cProduct = \amap\ContractProductLib::getAddableProductsFromQuery($data->e, $data->query);

		// La marche ajoute d'un geste un produit sans grille, au prix de base, et ouvre le panneau sur
		// celui qu'une grille propose, où le prix se choisit.
		\amap\ContractProductLib::fillOffered($data->cProduct, \amap\ContractProductLib::getOffersByContract($data->e));

		// Le dernier rang ouvre la saisie d'un produit neuf, dont la création reste au producteur
		// (`doCreateNewProduct`).
		$data->new = (POST('new', 'bool') and $data->e->canUpdate());

		throw new ViewAction($data);

	}, method: 'post', validate: ['canCompose', 'acceptUpdate'])
	// Une ligne de l'exemple de panier, pour le produit que l'autocomplétion vient de choisir : seul le
	// serveur connaît son unité, et une action ne renvoie que ce qui change.
	->read('createProductIngredient', function($data) {

		$data->eProduct = \product\ProductLib::getById(GET('product'), \product\Product::getSelectionWithoutPlant())->validateProperty('structure', $data->e['producer']['producer']);

		throw new ViewAction($data);

	}, validate: ['canUpdate', 'acceptUpdate'])
	// Les deux gestes du panneau d'ajout ramènent à l'onglet Produits, du côté d'où il s'est ouvert, et
	// ne rechargent pas : le panneau s'ouvre aussi en page, où recharger rendrait le formulaire vide sur
	// une ligne déjà écrite, qu'on recréerait alors. Ouverts depuis la marche des produits, ils y posent
	// la ligne écrite (`$throwTunnelLine`).
	->write('doCreateProduct', function($data) use ($getStructureBack, $throwTunnelLine) {

		$eContractProduct = \amap\ContractProductLib::createFromInput($data->e, $_POST);

		if(POST('origin') === 'tunnel') {
			$throwTunnelLine($data, $eContractProduct, 'Contract::productAdded');
		}

		throw new RedirectAction(\amap\ContractUi::urlContract($getStructureBack($data->e), $data->e, 'produits', 'amap\Contract::productAdded'));

	}, validate: ['canCompose', 'acceptUpdate'])
	// Le second geste du panneau : le produit n'existe pas encore, et la ligne le crée avec elle.
	->write('doCreateNewProduct', function($data) use ($getStructureBack, $throwTunnelLine) {

		$eContractProduct = \amap\ContractProductLib::createFromNewProduct($data->e, $_POST);

		if(POST('origin') === 'tunnel') {
			$throwTunnelLine($data, $eContractProduct, 'Contract::productCreated');
		}

		throw new RedirectAction(\amap\ContractUi::urlContract($getStructureBack($data->e), $data->e, 'produits', 'amap\Contract::productCreated'));

	}, validate: ['canUpdate', 'acceptUpdate'])
	->write('doUpdateProducts', function($data) {

		\amap\ContractProductLib::synchronize($data->e, $_POST);

		// La marche porte aussi la description du contrat, que l'onglet Produits ne poste pas : construite
		// hors de l'origine, elle y serait lue vide et effacée à chaque enregistrement des lignes.
		//
		// Elle s'écrit après les lignes, que `synchronize()` juge et écrit sous son propre `FailWatch` :
		// des lignes refusées arrêtent la marche avant elle, qui ne s'enregistre pas seule.
		$properties = (POST('origin') === 'tunnel') ? \amap\ContractLib::getPropertiesPresentation() : [];

		if($properties !== []) {

			$fw = new FailWatch();

			$data->e->build($properties, $_POST, new PropertyList('update'));

			$fw->validate();

			\amap\ContractLib::update($data->e, $properties);

		}

		// La troisième marche sort par son enregistrement, l'origine étant posée par son formulaire.
		//
		// Un contrat sans ligne ne passe pas la marche : `ContractLib::publish()` le refuserait au
		// bout du tunnel. La lecture est celle de la base et non du POST, `synchronize()` ayant pu
		// écarter chaque rang posté.
		if(POST('origin') === 'tunnel' and \amap\ContractProductLib::getByContract($data->e)->notEmpty()) {
			throw new RedirectAction(\amap\ContractUi::urlPayment($data->e['producer']['producer'], $data->e));
		}

		throw new ReloadAction('amap', 'Contract::productsUpdated');

	}, validate: ['canUpdate', 'acceptUpdate'])
	// Trois `build()` et non un `doUpdateProperties()` : la marche ne juge et n'écrit les dates et les
	// nombres de règlements que sous les modes où elle les montre (`ContractLib::getPropertiesPaymentDates()`,
	// `ContractLib::getPropertiesPaymentCounts()`), et le mode arrive par le même formulaire. Il se
	// construit donc d'abord, puis les dates, puis les nombres, que les dates bornent.
	->write('doUpdatePayment', function($data) {

		$properties = \amap\ContractLib::getPropertiesPayment(period: FALSE);

		$fw = new FailWatch();

		$data->e->build($properties, $_POST, new PropertyList('update'));

		$fw->validate();

		// Sans période, les dates n'ont rien où se situer : elles se posent avec elle, et les nombres
		// qu'elles bornent attendent avec elles.
		$propertiesDates = $data->e->hasPeriod() ? \amap\ContractLib::getPropertiesPaymentDates($data->e) : [];
		$propertiesCounts = $data->e->hasPeriod() ? \amap\ContractLib::getPropertiesPaymentCounts($data->e) : [];

		foreach([$propertiesDates, $propertiesCounts] as $propertiesStep) {

			if($propertiesStep !== []) {

				$data->e->build($propertiesStep, $_POST, new PropertyList('update'));

				$fw->validate();

			}

		}

		\amap\ContractLib::update($data->e, array_merge($properties, $propertiesDates, $propertiesCounts));

		$fw->validate();

		throw new RedirectAction(\amap\ContractUi::urlPublish($data->e['producer']['producer'], $data->e));

	}, validate: ['canUpdate', 'acceptUpdatePayment']);

// La période posée ou changée sur un brouillon. Une page à part pour que le compte des dates tenues,
// que lisent `acceptUpdatePeriod()` et l'étape `heldDates`, ne pèse pas sur toutes les routes du
// module.
new \amap\ContractPage()
	->getElement(fn($data) => \amap\ProducerLib::readByElement('amap\\Contract', INPUT('id', '?int')))
	->applyElement(function($data, \amap\Contract $eContract) {
		$eContract['producer']['holds'] = \amap\DistributionHolderLib::countUpcomingByProducer($eContract['producer']);
	})
	// Trois `build()` et non un `doUpdateProperties()` : les échéances, la clôture des souscriptions
	// et l'engagement se jugent contre la période, `afterEnd` contre sa fin et `tooMany` contre ses
	// distributions, et cette période arrive par le même formulaire. Elle se construit donc d'abord,
	// le Lib lit ses distributions, puis les échéances, la clôture et l'engagement se jugent.
	->write('doUpdatePeriod', function($data) {

		$properties = \amap\ContractLib::getPropertiesPeriod();
		$propertiesDates = \amap\ContractLib::getPropertiesPaymentDates($data->e);

		$fw = new FailWatch();

		$data->e->build($properties, $_POST, new PropertyList('update'));

		$fw->validate();

		\amap\ContractExclusionLib::prepareByInput($data->e, \amap\DistributionHolderLib::getUpcomingByProducer($data->e['producer']), $_POST);

		$fw->validate();

		// Les distributions que le contrat gardera : l'engagement et les échéances se jugent contre elles.
		$data->e['cDistribution'] = \amap\ContractLib::getDistributionsByContractExcluding($data->e, \amap\ContractExclusionLib::getExcludedByInput($data->e));

		if($propertiesDates !== []) {

			$data->e->build($propertiesDates, $_POST, new PropertyList('update'));

			$fw->validate();

		}

		// Ni la clôture ni l'engagement ne sont sur la marche : ils se construisent sur leurs valeurs
		// enregistrées, pour que leurs étapes, `inPeriod` et `early` pour la clôture,
		// `tooHigh` pour l'engagement, seules juges de leur borne contre la période, les rejugent contre
		// celle-ci. Une seconde copie de ces règles ici divergerait d'elles. Leur refus n'a pas de champ
		// sur la marche, il va au bandeau, qui renvoie la clôture à son option de la relecture
		// (`Contract::periodClosing`).
		$propertiesStored = ['subscriptionEndAt', 'distributionsMin', 'absencesMax', 'absencesMin'];
		$data->e->build($propertiesStored, $data->e->extracts($propertiesStored), new PropertyList('update'));

		if(
			$fw->has('Contract::subscriptionEndAt.inPeriod') or
			$fw->has('Contract::subscriptionEndAt.early')
		) {
			\amap\Contract::fail('periodClosing', [$data->e]);
		}

		$fw->validate();

		\amap\ContractLib::updatePeriod($data->e, array_merge($properties, $propertiesDates));

		$fw->validate();

		throw new RedirectAction(\amap\ContractUi::urlPublish($data->e['producer']['producer'], $data->e));

	}, validate: ['canPrepare', 'acceptUpdatePeriod']);

// Le type d'un brouillon, changé sur sa marche rouverte. Un type posté égal à celui du contrat
// n'écrit rien : changer de type remet des réglages aux valeurs de départ, et « Continuer » sur le
// type gardé ne le demande pas.
new \amap\ContractPage()
	->getElement(fn($data) => \amap\ProducerLib::readByElement('amap\\Contract', INPUT('id', '?int')))
	->write('doUpdateProfile', function($data) {

		$profile = $data->e['profile'];

		$fw = new FailWatch();

		$data->e->build(['profile'], $_POST, new PropertyList('update'));

		$fw->validate();

		if($data->e['profile'] !== $profile) {
			\amap\ContractLib::updateProfile($data->e, $profile);
		}

		throw new RedirectAction(\amap\ContractUi::urlContract($data->e['producer']['producer'], $data->e, 'produits'));

	}, validate: ['canUpdate', 'acceptUpdateProfile']);

// Une ligne du contrat se modifie et se retire depuis sa roue, sur l'onglet Produits. Les adresses
// vivent sous celles du contrat, dont la ligne délègue les portes (`ContractProduct::canWrite()`).
new \amap\ContractProductPage()
	->getElement(fn($data) => \amap\ProducerLib::readByElement('amap\\ContractProduct', INPUT('id', '?int')))
	->applyElement(fn($data, \amap\ContractProduct $e) => \amap\ContractProductLib::fillEngaged($e['contract']))
	// La roue change les quantités de la ligne, celles de son profil : la quantité d'une formule, les
	// bornes d'une commande par date.
	->update(function($data) {

		$data->properties = \amap\ContractProductLib::getPropertiesQuantity($data->e['contract']);

		throw new ViewAction($data);

	}, page: 'updateProduct')
	->doUpdateProperties('doUpdateProduct', fn(\amap\ContractProduct $e) => \amap\ContractProductLib::getPropertiesQuantity($e['contract']), fn($data) => throw new ReloadAction('amap', 'ContractProduct::updated'))
	->doDelete(fn($data) => throw new ReloadAction('amap', 'ContractProduct::deleted'), page: 'doDeleteProduct');
?>
