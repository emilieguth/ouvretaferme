<?php
/**
 * La souscription : l'engagement d'un adhérent sur un contrat, et les quatre écrans qui la portent.
 *
 * Trois espaces et une seule chaîne d'écriture. L'adhérent souscrit depuis `/amap/{id}/…`, où la
 * porte est sa fiche client dans le collectif ; le producteur inscrit et suit depuis
 * `/ferme/{id}/amap/{amap}/…`, où la porte est `canSelling()` sur sa structure productrice ; le
 * référent qu'il a désigné fait de même depuis `/ferme/{id}/producteurs/{producer}/…`, sous la fiche
 * du producteur côté collectif. Tous postent la même action, et ce qui les distingue n'est pas la
 * route mais la liste que `SubscriptionLib::prepareCreate()` réduit par acteur : celui qui inscrit
 * engage n'importe quel adhérent du collectif, l'adhérent n'engage que lui-même.
 *
 * ⚠️ La période ne se poste pas (`SubscriptionLib::getPropertiesCreate()`) : `getNew()` la dérive du
 * contrat et du prorata avant tout `build()`, et c'est elle qui borne les dates retenues.
 */

/**
 * Ce que les deux écrans de souscription préparent : l'élément neuf, les listes que les étapes
 * nommées liront, le jeu de dates proposé et le minimum à retenir.
 *
 * Le même appel sert l'adhérent et le producteur parce que c'est le même formulaire ; seule la fiche
 * engagée diffère, et elle est posée par l'appelant.
 */
$prepareForm = function($data, \amap\Contract $eContract, \selling\Customer $eCustomer, bool $forOther, \Collection $cContractSubscribable, \Collection $cSubscriptionContinued = new \Collection()): void {

	$data->eContract = $eContract;

	// La phrase de la cagnotte ne propose la carte que si le producteur l'encaisse.
	$eContract['walletOnline'] = \amap\ContractLib::acceptWalletOnline($eContract);

	// Les moyens que « Mon règlement » nomme avant la signature, comme la fiche signée après.
	$eContract['cMethodAccepted'] = \amap\ContractLib::getPaymentMethods($eContract);

	$data->eSubscription = \amap\SubscriptionLib::getNew($eContract);
	$data->eSubscription['customer'] = $eCustomer;

	// Posé sur l'élément et non sur `$data` seul : les libellés de l'engagement changent de sujet
	// selon qui coche, et c'est le describer qui les écrit, avec l'élément pour tout contexte.
	$data->forOther = $forOther;
	$data->eSubscription['forOther'] = $forOther;

	// Ce que le droit de créer la fiche demande, comme le bouton « Ajouter un adhérent » de la liste
	// (`CustomerUi::getTitle()`) : celui qui peut ajouter l'adhérent ne lit pas, sous le champ, qu'il
	// doit le demander au bureau.
	$eStructureAmap = $eContract['producer']['amap'];
	$data->eSubscription['customerAddable'] = ($eStructureAmap->canManage() and new \selling\Customer(['structure' => $eStructureAmap])->acceptAmapCreate());

	// La liste des souscriptibles descend de l'appelant : l'écran de l'adhérent y a déjà retrouvé le
	// contrat de l'adresse, et une seule lecture sert les deux.
	\amap\SubscriptionLib::prepareCreateCollection(new Collection([$data->eSubscription]), $eContract['producer']['amap'], $cContractSubscribable);
	\amap\SubscriptionLib::prepareStart($data->eSubscription, $eCustomer);

	// Celui qui inscrit choisit l'adhérent dans le formulaire, et c'est le POST qui le refuse : seul
	// l'adhérent qui souscrit pour lui-même peut se voir dire, avant de remplir, ce qui lui manque.
	// Adhérent aujourd'hui, il souscrit, et renouvelle en s'engageant l'adhésion qui ne couvre pas la
	// saison (`SubscriptionLib::subscribe()`).
	$data->membershipMissing = ($forOther === FALSE and $data->eSubscription->acceptMembershipRunning($eCustomer) === FALSE);

	if($forOther === FALSE and $data->membershipMissing === FALSE) {
		$data->eSubscription['eMembershipRenewal'] = \amap\SubscriptionLib::getMembershipRenewal($data->eSubscription, $eContract, $data->eSubscription->getMembershipDate());
	}

	$data->eConfiguration = $eContract['producer']['amap']->conf(\amap\Configuration::class);

	// La grille rend en texte les dates closes d'une commande par date, pour ne pas proposer une
	// commande qui serait refusée, et le minimum ne les compte pas.
	[$data->cDistributionRemaining, $cDistributionOrderable] = \amap\SubscriptionLib::getDistributionsNew($data->eSubscription);

	// Deux minimums et non un : celui du contrat, nul quand il n'en pose pas, que l'écran annonce ;
	// et le plancher de l'engagement, qu'il refuse de franchir. Le second est ce que le POST pèse,
	// et le geste doit refuser au même seuil pour ne pas mener à une impasse : tous deux se comptent
	// donc sur les dates que le POST accepte. Sur une saison de paniers, le contrat pose un minimum de
	// dates quand il limite les absences, et un maximum quand il en demande un minimum, que les
	// distributions d'avant l'entrée couvrent en partie.
	$absencesBefore = \amap\SubscriptionLib::getAbsencesBefore($data->eSubscription);

	$data->minimumKept = \amap\SubscriptionLib::getDistributionsKeptMin($eContract, $cDistributionOrderable);

	[$data->minimum, $data->maximum] = match($eContract['profile']) {
		\amap\Contract::SEASON_BASKET => [
			($eContract['absencesMax'] === NULL) ? NULL : $data->minimumKept,
			($eContract['absencesMin'] === NULL) ? NULL : \amap\SubscriptionLib::getDistributionsKeptMax($eContract, $cDistributionOrderable, $absencesBefore)
		],
		\amap\Contract::ORDER_BY_DATE => [\amap\SubscriptionLib::getDistributionsMin($eContract, $cDistributionOrderable), NULL]
	};

	$data->cDistributionKept = \amap\SubscriptionLib::getKeptDefault($eContract, $cDistributionOrderable, $absencesBefore);

	$data->cDistributionWithdrawn = \amap\ContractLib::getDistributionsWithdrawnByContract($eContract);

	// Les deux comptes que l'écran annonce, et qui ne se confondent qu'avant le début de la saison :
	// ce que le contrat porte, et ce que sa période laisse derrière elle. La grille, elle, ne propose
	// que le reste.
	$data->distributionsTotal = \amap\SubscriptionLib::getDistributionsTotal($data->eSubscription);
	$data->distributionsPast = $data->distributionsTotal - $data->cDistributionRemaining->count();

	// La période que le sous-titre annonce est celle des distributions restantes, et non celle de la
	// souscription : `startAt` vaut le jour de la saisie pour une entrée en cours de saison, et
	// l'écran datait alors l'engagement d'un jour où rien n'est livré. Par `min()` et `max()` plutôt
	// que par les deux bouts de la collection, dont l'ordre est celui du calendrier du contrat et non
	// une garantie de cette lecture.
	$deliveryDates = [];

	foreach($data->cDistributionRemaining as $eDistribution) {
		$deliveryDates[] = $eDistribution['shopDate']['deliveryDate'];
	}

	$data->distributionsStartAt = $deliveryDates ? min($deliveryDates) : $data->eSubscription['startAt'];
	$data->distributionsEndAt = $deliveryDates ? max($deliveryDates) : $data->eSubscription['endAt'];

	// Ce que le compteur sous la grille des dates montre au premier rendu. Une absence posée après la
	// signature ne se pose plus sur une date passée son délai de prévenance, et la dernière date est
	// celle qui ferme la dernière.
	$absenceOpen = ($deliveryDates !== [] and \Clock::date() <= $eContract->getAbsenceDeadline($data->distributionsEndAt));
	$data->eSubscription['datesCounter'] = \amap\SubscriptionLib::getDatesCounter($eContract, $data->cDistributionKept->count(), $data->cDistributionRemaining->count(), $data->minimum, $data->minimumKept, $data->maximum, $forOther, $absenceOpen);

	// La copie d'un contrat que l'adhérent avait signé s'ouvre remplie d'après la saison passée, avant
	// le chiffrage qui lit la formule, les parts et la commande.
	$eSubscriptionFrom = \amap\SubscriptionLib::getContinuationReady($cSubscriptionContinued, $eContract);

	if($eSubscriptionFrom->notEmpty()) {
		\amap\SubscriptionLib::prepareContinuation($data->eSubscription, $eSubscriptionFrom);
	}

	// Le premier rendu se chiffre ici, jamais dans le navigateur, et par le calcul de la signature,
	// comme chaque geste ensuite (`subscription:planned`).
	\amap\SubscriptionLib::prepareAmountsNew($data->eSubscription, $data->cDistributionKept, $forOther);

	// La relecture et la somme de la marche « La signature », que chaque geste refait ensuite
	// (`subscription:plannedEnroll`, `subscription:planned`). L'adhérent qui renouvelle son adhésion en
	// s'engageant lit la cotisation du tarif que le formulaire coche d'office.
	\amap\SubscriptionLib::prepareReviewKept($data->eSubscription);

	$eMembershipRenewal = $data->eSubscription['eMembershipRenewal'];
	$price = ($eMembershipRenewal->notEmpty() and $eMembershipRenewal['eMembershipPriceChecked']->notEmpty()) ? $eMembershipRenewal['eMembershipPriceChecked']['id'] : NULL;

	\amap\SubscriptionLib::prepareReviewMembership($data->eSubscription, $price);
	$data->eSubscription['share'] = \amap\SubscriptionLib::getEngagementShare($data->eSubscription, $price);

};

/**
 * Les chiffres et les dates d'une souscription déjà écrite, pour les deux espaces qui la montrent :
 * sa fiche chez le producteur et l'écran de l'adhérent.
 */
/**
 * La cagnotte qui règle la souscription, ou que son échéancier crédite, pour les écrans qui montrent
 * ses tuiles : la fiche de l'adhérent, celle du producteur et du collectif, et leur corps rendu de
 * nouveau après une commande par date, dont le montant commandé change.
 */
$prepareWallet = function(\amap\Subscription $eSubscription): void {

	$eCustomerRefilled = \amap\WalletLib::getRefilled(get_exists('refilled'), GET('wallet', '?int'));

	$eSubscription['eCustomerWallet'] = \amap\WalletLib::getBySubscription($eSubscription, $eCustomerRefilled);
	$eSubscription['eCustomerSchedule'] = \amap\WalletLib::getScheduleBySubscription($eSubscription, $eCustomerRefilled);

};

$prepareFigures = function($data, \amap\Subscription $eSubscription): void {

	$data->cSubscriptionDistribution = \amap\SubscriptionDistributionLib::getBySubscription($eSubscription);
	\amap\SubscriptionDistributionLib::fillWithYear($data->cSubscriptionDistribution);

	$data->counts = \amap\SubscriptionDistributionLib::countBySubscription($eSubscription);
	$data->countsByDeliveryDate = \amap\SubscriptionDistributionLib::countKeptByDeliveryDate($eSubscription, $data->cSubscriptionDistribution);

	\amap\SubscriptionDistributionLib::fillInContract($eSubscription, $data->cSubscriptionDistribution);
	\amap\SubscriptionLib::fillAmounts($eSubscription, $eSubscription['keptInContract'], $eSubscription['absentInContract']);

	// La fiche d'un brouillon dit pourquoi il ne se signe plus quand aucune de ses dates ne reste. Son
	// montant reste celui de toutes ses lignes, comme les échéances qu'elle affiche et que seule la
	// signature recalcule : le panneau annonce ce que la signature engage (`prepareSignedFrom()`).
	// La cause qui empêche la signature chez qui lit, contrat ou collectif, se dit avant les dates.
	if($eSubscription['status'] === \amap\Subscription::DRAFT) {
		$eSubscription['keptSigned'] = \amap\SubscriptionLib::countKeptSigned($eSubscription, $data->cSubscriptionDistribution);
		$eSubscription['signClosed'] = $eSubscription->getSignClosed();
	}

	\amap\SubscriptionDistributionLib::fillWithdrawn($eSubscription, $data->cSubscriptionDistribution);
	\amap\SubscriptionDistributionLib::fillWithdrawnReplaced($eSubscription);
	\amap\SubscriptionDistributionLib::fillWithdrawnNamed($eSubscription);
	\amap\SubscriptionLib::fillContractProducts(new Collection([$eSubscription]));
	\amap\SubscriptionRequestLib::fillCancelWaitingBySubscriptions(new Collection([$eSubscription['id'] => $eSubscription]));

	$eSubscription['absencesLeft'] = \amap\SubscriptionLib::getAbsencesLeft($eSubscription, $data->counts);
	\amap\SubscriptionDistributionLib::fillGestures($eSubscription, $data->cSubscriptionDistribution);
	$eSubscription['cSubscriptionDistributionMember'] = \amap\SubscriptionDistributionLib::getForMember($eSubscription, $data->cSubscriptionDistribution);

	// La grille rouverte d'une commande par date, à la place des jetons de dates d'une saison.
	if($eSubscription['contract']['profile'] === \amap\Contract::ORDER_BY_DATE) {
		\amap\SubscriptionDistributionProductLib::prepareOrder($eSubscription, $data->cSubscriptionDistribution);
	}

	[$eSubscription['paymentModeEffective'], $eSubscription['invoicingEffective']] = \amap\SubscriptionLib::getPaymentMode($eSubscription);

	// Ce que chaque échéance annonçait avant les dates annulées se partage sur toutes les échéances,
	// donc avant d'écarter celles qui ne demandent plus rien.
	$cSubscriptionPayment = \amap\SubscriptionPaymentLib::getBySubscription($eSubscription);
	\amap\SubscriptionPaymentLib::fillAmountsBefore($eSubscription, $cSubscriptionPayment);

	$data->cSubscriptionPayment = \amap\SubscriptionPaymentLib::findDue($cSubscriptionPayment);

	// Les moyens acceptés voyagent avec le contrat jusqu'au bloc du règlement de l'adhérent et
	// jusqu'au document d'engagement, qui les nomment (D3).
	$eSubscription['contract']['cMethodAccepted'] = \amap\ContractLib::getPaymentMethods($eSubscription['contract']);

	// La phrase de la cagnotte ne propose la carte que si le producteur l'encaisse.
	$eSubscription['contract']['walletOnline'] = \amap\ContractLib::acceptWalletOnline($eSubscription['contract']);

	$eSubscription['scheduled'] = \amap\SubscriptionPaymentLib::isScheduled($eSubscription);
	$eSubscription['listed'] = \amap\SubscriptionPaymentLib::isListed($eSubscription);

	$eSubscription['secondHousehold'] = \amap\SubscriptionInvitationLib::isHousehold($eSubscription);

	// La voix se lit sur la souscription et non sur l'écran d'où part le geste : les deux fiches
	// ouvrent le même panneau de signature, personne ne s'engage à la première personne au nom d'un
	// tiers, et le second adhérent lit le règlement que le titulaire fait. C'est la question que
	// `canWrite()` pèse pour savoir qui a le droit de signer, posée ici sur l'élément parce que c'est
	// le describer et la phrase du règlement qui écrivent les libellés.
	$eSubscription['forOther'] = ($eSubscription['customer']->canPublic() === FALSE);

	// Le brouillon d'un changement de formule accepté dit ce que sa signature fera, et non ce que
	// ferait celle d'une souscription neuve.
	$eSubscription['eSubscriptionRequestChange'] = ($eSubscription['status'] === \amap\Subscription::DRAFT)
		? \amap\SubscriptionRequestLib::getAcceptedForSignature($eSubscription)
		: new \amap\SubscriptionRequest();

	// Le bouton de la signature ne s'offre qu'au brouillon qui a assez de places
	// (`Subscription::acceptSignPlaces()`), sur la fiche comme dans le panneau.
	\amap\SubscriptionLib::fillPlacesForSign($eSubscription['contract'], new Collection([$eSubscription]));

	// Les tuiles ne comptent que les dates encore dans le contrat, alors que la garde du changement
	// de formule (`countsByDeliveryDate`) pèse toutes celles de la souscription.
	$data->countsInContractByDeliveryDate = \amap\SubscriptionDistributionLib::countKeptByDeliveryDate(
		$eSubscription,
		$data->cSubscriptionDistribution->find(fn(\amap\SubscriptionDistribution $eSubscriptionDistribution) => $eSubscriptionDistribution['inContract'])
	);

	// Sur une saison de paniers, le maximum du contrat moins les dates laissées à la signature, et non
	// le calendrier du jour (décidé le 03/10, repris le 25/11) : une date que le collectif retire ne
	// retire aucune absence à l'adhérent. Un brouillon lit ce que sa signature figerait.
	$data->absencesAllowed = \amap\SubscriptionLib::getAbsencesAllowed($eSubscription['contract'], \amap\SubscriptionLib::getAbsencesSignedShown($eSubscription, $data->cSubscriptionDistribution), $data->counts[\amap\SubscriptionDistribution::KEPT] + $data->counts[\amap\SubscriptionDistribution::ABSENT] + $data->counts[\amap\SubscriptionDistribution::DEDUCTED]);

	// Chacun des deux adhérents d'un partage lit le nom de l'autre. Qui lit la souscription pour le
	// collectif ou pour le producteur n'est ni l'un ni l'autre.
	if($eSubscription['customerSecond']->notEmpty() and $eSubscription['customer']->canPublic()) {
		$eSubscription['eCustomerPartner'] = $eSubscription['customerSecond'];
	} else if($eSubscription['customerSecond']->notEmpty() and $eSubscription['customerSecond']->canPublic()) {
		$eSubscription['eCustomerPartner'] = $eSubscription['customer'];
	} else {
		$eSubscription['eCustomerPartner'] = new \selling\Customer();
	}

};

/**
 * Ce que la signature montre et construit, pour le panneau de signature et pour la page de
 * l'invitation à re-souscrire, qui signe le même brouillon par la même action (`doSign`).
 */
$prepareSign = function($data, \amap\Subscription $eSubscription): void {

	$eSubscription->expects(['placesForSign']);

	// Les distributions passées pendant que le brouillon attendait ne se signent pas : le panneau
	// annonce les dates et le montant à partir du jour de la signature, comme `SubscriptionLib::sign()`
	// les écrit, et tout ce qui suit se compte sur les lignes qui restent.
	[$data->counts, $data->cSubscriptionDistribution] = \amap\SubscriptionLib::prepareSignedFrom($eSubscription, $data->cSubscriptionDistribution, $data->counts);

	// Une place proposée après l'écriture du brouillon peut ne se libérer qu'après sa première
	// distribution : `SubscriptionLib::sign()` le refusera, et le panneau le dit à la place du bouton.
	// Le brouillon d'une invitation à re-souscrire se signe à partir de la place : l'écran annonce les
	// dates et le montant que la signature écrira (`SubscriptionLib::getRenewalShift()`), et le refus
	// ne reste que si rien n'est à signer à partir d'elle.
	// Le brouillon prend les places que `fillPlacesForSign()` lui compte, comme la signature
	// (`SubscriptionLib::sign()`), aucune sur un contrat qui ne les limite pas. Celui d'un changement
	// de formule n'attend pas de place libre à une date : il remplace l'ancienne souscription.
	$placeFreeFrom = ($eSubscription['eSubscriptionRequestChange']->notEmpty() or $eSubscription['placesForSign'] === NULL)
		? NULL
		: \amap\SubscriptionLib::getPlaceFreeFromRefused($eSubscription, $eSubscription['contract'], $eSubscription['placesForSign']);

	$eSubscription['placeFreeFrom'] = NULL;

	// Le délai du changement de formule ne vise qu'une distribution que la souscription porte, comme
	// le rang de la demande (`SubscriptionRequestLib::getChangeRank()`) : le panneau le nomme sur les
	// dates du contrat, que le décalage à la place recompte.
	$eSubscription['changeRank'] = \amap\SubscriptionRequestLib::getChangeRank($eSubscription['contract'], $data->cSubscriptionDistribution->find(fn(\amap\SubscriptionDistribution $eSubscriptionDistribution) => $eSubscriptionDistribution['inContract'])->count());

	if($placeFreeFrom !== NULL and $eSubscription['renewedFrom']->notEmpty()) {
		$data->counts = \amap\SubscriptionLib::prepareRenewalShift($eSubscription, $data->cSubscriptionDistribution, $placeFreeFrom, $data->counts);
	}

	$data->placeFreeFrom = ($eSubscription['placeFreeFrom'] === NULL) ? $placeFreeFrom : NULL;

	// Les absences que le brouillon porte depuis la souscription (`SubscriptionLib::prepareAbsent()`),
	// que le panneau nomme avec la distribution qui reçoit chaque livraison.
	$data->cSubscriptionDistributionAbsent = $data->cSubscriptionDistribution->find(fn(\amap\SubscriptionDistribution $eSubscriptionDistribution) => (
		$eSubscriptionDistribution['status'] === \amap\SubscriptionDistribution::ABSENT and
		$eSubscriptionDistribution['inContract']
	));

	// Les deux cases partent vides quoi que porte la ligne. Un brouillon d'avant le 25/09 les a
	// reçues de sa création, où l'engagement se demandait encore, et les rendre cochées ferait
	// signer sur un consentement que personne n'a donné devant ce panneau.
	$eSubscription['acceptConditions'] = FALSE;
	$eSubscription['acceptCharter'] = FALSE;

	// La même question que `SubscriptionLib::sign()` pose avant de construire la case.
	$eSubscription['hasCharter'] = \amap\ConfigurationLib::readByStructure($eSubscription['contract']['producer']['amap'])->hasCharter();

};

// Les écrans de l'adhérent font entrer le compte que le bureau a accepté sans qu'il soit passé par
// l'entrée (`amap\CustomerLib::getOrEnter()`). Qui ne passe pas la porte de l'espace est ramené à
// son accueil, qui décide : le retiré y lit ce qu'il doit encore, les autres une page introuvable.
new Page(function($data) {

		\user\ConnectionLib::checkLogged();

	})
	// Souscrire en un envoi aux contrats qui repartent, cochés dans l'onglet Contrats
	// (`SubscriptionUi::getContractsNext()`). Chaque contrat se prépare comme le formulaire d'un seul
	// (`$prepareForm`), sur un `stdClass` à lui, et ce que l'écran en lit est accroché à sa souscription.
	->get('/amap/{id@int}/contrats/souscrire', function($data) use ($prepareForm) {

		$data->eStructure = \structure\StructureLib::getById(GET('id'))->validate('isAmap');
		\amap\CustomerLib::validateSpace($data->eStructure, $data->eUserOnline);

		$data->eCustomer = \amap\CustomerLib::getOrEnter($data->eStructure, $data->eUserOnline)->validate('canPublic', 'acceptAmapHome', onFail: fn() => throw new RedirectAction(\amap\HomeUi::url($data->eStructure)));
		\structure\StructureLib::connectDatabase($data->eStructure, migrate: FALSE);

		$cContractSubscribable = \amap\SubscriptionLib::getSubscribableByAmap($data->eStructure);

		$selection = array_values(array_unique(array_map(intval(...), GET('selection', 'array'))));
		sort($selection);

		// Un contrat que l'adhérent tient déjà quitte la sélection comme il quitte la liste
		// (`page/home.p.php`) : l'adresse rouverte ou le retour arrière ne le resouscrivent pas.
		$contractsHeld = \amap\SubscriptionLib::getHeldByContracts($cContractSubscribable, new Collection([$data->eCustomer]))
			->getColumnCollection('contract')
			->getIds();

		$selection = array_values(array_filter($selection, fn(int $contract) => (
			$cContractSubscribable->offsetExists($contract) and
			in_array($contract, $contractsHeld, TRUE) === FALSE
		)));

		// Moins de deux contrats n'est pas une sélection : un seul a son formulaire, aucun ramène à la liste.
		if($selection === []) {
			throw new RedirectAction(\amap\SubscriptionUi::urlContracts($data->eStructure));
		} else if(count($selection) === 1) {
			throw new RedirectAction(\amap\SubscriptionUi::urlSubscribe($data->eStructure, $cContractSubscribable[$selection[0]]));
		}

		// Sans cotisation, la liste dit ce qui manque, et le formulaire n'aurait rien à faire signer.
		if(\amap\SubscriptionLib::isMembershipMissing($data->eStructure, $data->eCustomer)) {
			throw new RedirectAction(\amap\SubscriptionUi::urlContracts($data->eStructure));
		}

		$data->cSubscription = new Collection();
		$cContract = new Collection();

		$cSubscriptionContinued = \amap\SubscriptionLib::getContinuations($data->eCustomer, $cContractSubscribable);

		foreach($selection as $contract) {

			$dataContract = new stdClass();

			$prepareForm($dataContract, $cContractSubscribable[$contract], $data->eCustomer, FALSE, $cContractSubscribable, $cSubscriptionContinued);

			$eSubscription = $dataContract->eSubscription;
			$eSubscription['cDistributionRemaining'] = $dataContract->cDistributionRemaining;
			$eSubscription['cDistributionKept'] = $dataContract->cDistributionKept;
			$eSubscription['cDistributionWithdrawn'] = $dataContract->cDistributionWithdrawn;
			$eSubscription['minimum'] = $dataContract->minimum;
			$eSubscription['distributionsPast'] = $dataContract->distributionsPast;
			$eSubscription['distributionsStartAt'] = $dataContract->distributionsStartAt;
			$eSubscription['distributionsEndAt'] = $dataContract->distributionsEndAt;

			$data->cSubscription[$contract] = $eSubscription;
			$cContract[$contract] = $dataContract->eContract;

		}

		\amap\SubscriptionLib::fillEngagement($cContract);

		[$data->eMembershipRenewal] = \amap\SubscriptionLib::getMembershipRenewalBySelection($data->cSubscription, $data->eCustomer);

		// La somme de l'envoi lit la cotisation du tarif que le formulaire coche d'office, comme celle d'un
		// seul contrat (`$prepareForm`), et chaque geste la refait (`plannedSelection`).
		$cMembershipPrice = $data->eMembershipRenewal->notEmpty() ? $data->eMembershipRenewal['eConfiguration']['cMembershipPrice'] : new Collection();
		$price = ($data->eMembershipRenewal->notEmpty() and $data->eMembershipRenewal['eMembershipPriceChecked']->notEmpty()) ? $data->eMembershipRenewal['eMembershipPriceChecked']['id'] : NULL;

		$data->share = \amap\SubscriptionLib::getShareByPrice(\amap\SubscriptionLib::getSelectionAmount($data->cSubscription->getColumn('amountShown')), $cMembershipPrice, $price);

		throw new AmapAction($data);

	})
	->get('/amap/{id@int}/contrats/{contract@int}/souscrire', function($data) use ($prepareForm) {

		$data->eStructure = \structure\StructureLib::getById(GET('id'))->validate('isAmap');
		\amap\CustomerLib::validateSpace($data->eStructure, $data->eUserOnline);

		$data->eCustomer = \amap\CustomerLib::getOrEnter($data->eStructure, $data->eUserOnline)->validate('canPublic', 'acceptAmapHome', onFail: fn() => throw new RedirectAction(\amap\HomeUi::url($data->eStructure)));
		\structure\StructureLib::connectDatabase($data->eStructure, migrate: FALSE);

		// Le contrat se lit dans la liste des souscriptibles du collectif et non par son identifiant :
		// un contrat d'un autre collectif, un brouillon et un contrat archivé n'y sont pas, et aucun
		// d'eux n'a à se distinguer d'un contrat qui n'existe pas.
		$cContractSubscribable = \amap\SubscriptionLib::getSubscribableByAmap($data->eStructure);

		$eContract = $cContractSubscribable->get(GET('contract'), new \amap\Contract());

		$data->eContract = $eContract->empty()
			? \amap\ContractLib::getPublicByAmapAndId($data->eStructure, GET('contract'))
			: $eContract;

		// Le contrat déjà tenu se retrouve dans l'onglet Contrats, où un brouillon se signe, qu'il se
		// souscrive encore ou non : le formulaire n'en ferait qu'un second, que l'envoi refuserait
		// (`Subscription::contract.held`).
		if(
			$data->eContract->notEmpty() and
			\amap\SubscriptionLib::getCustomersHoldingByContract($data->eContract, new Collection([$data->eCustomer]))->notEmpty()
		) {
			throw new RedirectAction(\amap\SubscriptionUi::urlContracts($data->eStructure));
		}

		// Un contrat publié que ce collectif sert reste lisible quand il ne se souscrit plus : c'est
		// un lien d'hier, et son porteur a droit à la raison plutôt qu'à une page d'erreur. Les
		// contrats que la liste publique ne rend pas gardent leur 404.
		$data->refusal = NULL;

		if($eContract->empty()) {

			$data->refusal = \amap\SubscriptionLib::getRefusal($data->eContract);

			if($data->refusal === NULL) {
				throw new NotExistsAction('amap\Contract');
			}

			$eSubscriptionRefused = new \amap\Subscription(['contract' => $data->eContract]);

			$data->closedAt = $eSubscriptionRefused->getSubscriptionDeadline(NULL);
			$data->enrollUntilAt = $eSubscriptionRefused->getSubscriptionDeadline($data->eContract['subscriptionDelay']);

			throw new AmapAction($data);

		}

		$prepareForm($data, $eContract, $data->eCustomer, FALSE, $cContractSubscribable, \amap\SubscriptionLib::getContinuations($data->eCustomer, $cContractSubscribable));

		// Le bloc de l'adhésion manquante mène au formulaire d'adhésion quand il s'ouvre, à un e-mail au bureau sinon.
		$data->eConfiguration['membershipRequestOpen'] = \amap\MembershipRequestLib::isOpen($data->eStructure, $data->eConfiguration);

		throw new AmapAction($data);

	})
	->get('/amap/{id@int}/souscriptions/{subscription@int}', function($data) use ($prepareFigures, $prepareWallet, $prepareSign) {

		$data->eStructure = \structure\StructureLib::getById(GET('id'))->validate('isAmap');
		\amap\CustomerLib::validateSpace($data->eStructure, $data->eUserOnline);

		\amap\CustomerLib::getOrEnter($data->eStructure, $data->eUserOnline)->validate('canPublic', 'acceptAmapHome', onFail: fn() => throw new RedirectAction(\amap\HomeUi::url($data->eStructure)));
		\structure\StructureLib::connectDatabase($data->eStructure, migrate: FALSE);

		// `canFollow` et non `canRead` : le référent d'un autre producteur lit les contrats du collectif,
		// pas la souscription d'un adhérent, sa cagnotte, ses échéances ni l'adresse de son invité.
		$data->eSubscription = \amap\SubscriptionLib::getById(GET('subscription'))->validate('canFollow');

		// L'adresse nomme une AMAP et la souscription se lit par son identifiant : un adhérent de deux
		// AMAP n'ouvre pas dans l'espace de l'une ce qu'il a souscrit dans l'autre.
		if($data->eSubscription['contract']['producer']['amap']['id'] !== $data->eStructure['id']) {
			throw new NotExistsAction('amap\Subscription');
		}

		$prepareFigures($data, $data->eSubscription);
		$prepareWallet($data->eSubscription);

		// Le brouillon d'une invitation à re-souscrire se signe sur sa page, avec l'adhésion qu'il
		// renouvelle, et non dans le panneau : c'est la page où mène l'e-mail. Même déclinée, tant que
		// le contrat est ouvert.
		$data->renewal = (
			$data->eSubscription->isRenewalOpen() and
			$data->eSubscription->assertSign(NULL, $data->eSubscription['eSubscriptionRequestChange'])
		);

		if($data->renewal) {

			$prepareSign($data, $data->eSubscription);
			$data->eSubscription['eMembershipRenewal'] = \amap\SubscriptionLib::getMembershipRenewal($data->eSubscription, $data->eSubscription['contract'], \amap\SubscriptionLib::getMembershipDateByContract($data->eSubscription['contract'], $data->eSubscription['startAt']));

		}

		// Un brouillon posé avant la fermeture du collectif ne se signe plus (`Subscription::acceptSign()`),
		// et l'invitation à re-souscrire qui y mène se suit encore : la fiche dit pourquoi, à la place
		// d'un formulaire sans issue.
		$data->draftClosed = (
			$data->eSubscription['status'] === \amap\Subscription::DRAFT and
			$data->eSubscription['contract']->acceptNewSubscription() === FALSE
		);

		// La souscription se prépare une fois pour les deux demandes de la fiche. L'arrêt se demande sur
		// tout contrat, une commande par date comprise.
		$eSubscriptionRequestChange = \amap\SubscriptionRequestLib::getNewChange($data->eSubscription, $data->cSubscriptionDistribution);

		$data->eSubscriptionRequestStop = \amap\SubscriptionRequestLib::getNewStopByChange($eSubscriptionRequestChange);

		// Seul un panier de saison a une formule à changer : une commande par date n'a rien à demander.
		$data->eSubscriptionRequest = ($data->eSubscription['contract']['profile'] === \amap\Contract::SEASON_BASKET)
			? $eSubscriptionRequestChange
			: new \amap\SubscriptionRequest();

		$data->eSubscriptionRequestRefused = \amap\SubscriptionRequestLib::getRefusedLastBySubscription($data->eSubscription);

		$data->eSubscriptionInvitation = \amap\SubscriptionInvitationLib::getNew($data->eSubscription);
		$data->eSubscriptionInvitationLast = \amap\SubscriptionInvitationLib::getLastBySubscription($data->eSubscription);

		$data->forProducer = FALSE;

		throw new AmapAction($data);

	});

/**
 * Le rattachement, lu par chaque côté comme la fiche du contrat le lit (`page/contract.p.php`) : le
 * côté est posé par l'adresse et nulle part ailleurs, un même compte pouvant gérer la structure
 * productrice et suivre ce producteur pour le collectif.
 */
$readProducer = function($data, string $side): void {

	$data->eStructure = $data->e;
	$data->side = $side;

	// Côté collectif, l'onglet de l'écran est le menu Producteurs du bureau, ou celui du référent qui
	// n'en est pas : la rangée de l'AMAP ne lui ouvre que ses producteurs.
	$data->bureau = ($side === \amap\Contract::AMAP and $data->eStructure->canManage());

	if($side === \amap\Contract::PRODUCER) {
		\amap\ProducerLib::validateSpace($data->eStructure, GET('amap', '?int'));
	}

	$data->eProducer = match($side) {
		\amap\Contract::PRODUCER => \amap\ProducerLib::getMemorizedByProducer($data->eStructure)->get(GET('amap'), new \amap\Producer())->validate(),
		\amap\Contract::AMAP => \amap\ProducerLib::getByAmapAndId($data->eStructure, GET('producer'))->validate('canRead')
	};

};

/**
 * La fiche d'adhérent d'où le bureau est parti (`SubscriptionUi::urlEnrollForCustomer()`, `urlCollectiveForCustomer()`), vide
 * sinon : la flèche et le menu y ramènent. Elle n'est lue que pour le bureau, seul à ouvrir cette
 * fiche (`page/customer.p.php`), et seulement si elle est l'une de celles que l'écran engage
 * (`$customers`) : l'identifiant vient de l'adresse.
 */
$readCustomerOrigin = function($data, array $customers): \selling\Customer {

	if($data->bureau === FALSE or GET('origin') !== 'customer') {
		return new \selling\Customer();
	}

	$customer = GET('customer', 'int');

	foreach($customers as $eCustomer) {

		if($eCustomer->notEmpty() and $eCustomer['id'] === $customer) {
			return $eCustomer;
		}

	}

	return new \selling\Customer();

};

/**
 * Inscrire quelqu'un qui n'a pas de compte (C-7) : le même formulaire, l'adhérent en plus, depuis le
 * contrat vu de l'un ou l'autre côté.
 *
 * `canEnroll()` et non `canRead()` : lire un contrat est ouvert à tout le collectif, l'engager
 * n'appartient qu'au producteur, au bureau et au référent que le producteur a désigné (R-62). C'est
 * le droit même que portent les boutons qui mènent ici, et celui que `canSubscribe()` pèse ensuite.
 *
 * `?customer=` vient de la fiche d'un adhérent (`CustomerUi::getOneTitle()`) et ne fait que
 * préremplir le champ : la fiche se relit dans la liste de ceux que la personne connectée peut
 * engager, et une fiche hors de cette liste laisse le champ vide. Le POST reste jugé par `build()`.
 */
$readEnroll = fn(string $side) => function($data) use ($readProducer, $prepareForm, $readCustomerOrigin, $side) {

	$readProducer($data, $side);

	$data->help = \amap\StartLib::hasHelp(($side === \amap\Contract::PRODUCER) ? $data->eProducer['amap'] : $data->eStructure);

	$eContract = \amap\ContractLib::getByProducerAndId($data->eProducer, GET('contract'))->validate('canEnroll');

	$prepareForm($data, $eContract, new \selling\Customer(), TRUE, \amap\SubscriptionLib::getSubscribableByAmap($eContract['producer']['amap']));

	$customer = GET('customer', 'int');

	if($data->eSubscription['cCustomerSubscriber']->offsetExists($customer)) {
		$data->eSubscription['customer'] = $data->eSubscription['cCustomerSubscriber'][$customer];
	}

	$data->eCustomerOrigin = $readCustomerOrigin($data, [$data->eSubscription['customer']]);

	// La clôture s'applique à celui qui inscrit avec son délai de gestion, et c'est la paire même
	// que `doCreate` posera, `canCreate()` puis `acceptCreate()`, qui refuse aussi un collectif
	// fermé : le refuser ici évite un formulaire qui se fermerait à son dernier bouton.
	if($data->eSubscription->assertCreate() === FALSE) {
		throw new NotAllowedAction();
	}

	// L'étape `contract.subscribable` pèse aussi le reste de `SubscriptionLib::isSubscribable()`,
	// dont un contrat commencé qui refuse les souscriptions en cours de route : sans ce refus, le
	// formulaire s'ouvrait sur le contrat 440427 et ne refusait qu'à son dernier bouton.
	if($data->eSubscription['cContractSubscribable']->offsetExists($eContract['id']) === FALSE) {
		throw new NotAllowedAction();
	}

	// Le même refus que la liste de l'adhérent : sans point de retrait actif, `shopPoint` part en
	// caché sur une valeur qui n'existe pas et le formulaire n'a pas d'issue.
	if($data->eSubscription['cShopPointServed']->empty()) {
		throw new NotAllowedAction();
	}

	// Sans place, l'étape `contract.full` refuserait tout adhérent choisi : la page le dit au lieu du
	// formulaire. `placesLeft` et non `placesLeftOther`, parce qu'une place proposée à qui inscrit lui
	// revient, et qu'il peut alors encore s'inscrire lui-même.
	$data->contractFull = ($data->eSubscription['placesLeft'] !== NULL and $data->eSubscription['placesLeft'] <= 0);

	throw new DynamicAction($data);

};

/**
 * La fiche d'une souscription, vue de la structure productrice ou du collectif. Le corps est le même,
 * et chaque geste reste gardé par son droit : le collectif y lit ce que le producteur lit, et n'y
 * fait que ce que ses `can*` lui ouvrent.
 */
$readSubscription = fn(string $side) => function($data) use ($readProducer, $prepareFigures, $prepareWallet, $readCustomerOrigin, $side) {

	$readProducer($data, $side);

	$data->eSubscription = \amap\SubscriptionLib::getById(GET('subscription'))->validate('canRead');

	// `canRead()` pèse le collectif entier, référents de tous ses producteurs compris (R-62), et la
	// souscription se lit par son identifiant : c'est cette comparaison au rattachement de l'adresse,
	// lui-même gardé par `$readProducer`, qui tient chaque lecteur aux souscriptions du producteur
	// qu'il lit.
	if($data->eSubscription['contract']['producer']->is($data->eProducer) === FALSE) {
		throw new NotExistsAction('amap\Subscription');
	}

	$data->eCustomerOrigin = $readCustomerOrigin($data, [$data->eSubscription['customer'], $data->eSubscription['customerSecond']]);

	$prepareFigures($data, $data->eSubscription);
	$prepareWallet($data->eSubscription);

	// La demande qui attend la réponse du producteur, en tête de la fiche, sur la carte de son accueil
	// AMAP. Elle se lit des deux côtés, le collectif sans les deux gestes. La carte est celle d'un
	// changement de formule, comme sur l'accueil (`SubscriptionRequestLib::getWaitingByProducer()`).
	$eSubscriptionRequest = \amap\SubscriptionRequestLib::getWaitingBySubscription($data->eSubscription);

	if(
		$eSubscriptionRequest->notEmpty() and
		$eSubscriptionRequest['type'] !== \amap\SubscriptionRequest::CHANGE
	) {
		$eSubscriptionRequest = new \amap\SubscriptionRequest();
	}

	if($eSubscriptionRequest->notEmpty()) {
		\amap\SubscriptionRequestLib::prepareChange($eSubscriptionRequest, $data->cSubscriptionDistribution);
	}

	$data->cSubscriptionRequest = $eSubscriptionRequest->empty() ? new \Collection() : new \Collection([$eSubscriptionRequest['id'] => $eSubscriptionRequest]);

	// La nouvelle souscription qu'un accord signé a mise à la place de celle-ci, adressée par le contrat
	// de l'ancienne, que le changement de formule ne change pas.
	$data->eSubscriptionRequestReplaced = \amap\SubscriptionRequestLib::getReplacedBySubscription($data->eSubscription);

	if($data->eSubscriptionRequestReplaced->notEmpty()) {
		$data->eSubscriptionRequestReplaced['subscriptionNew']['contract'] = $data->eSubscription['contract'];
	}

	// L'annulation que le producteur a refusée se lit en constat par le bureau, qui l'a demandée en
	// retirant l'adhérent : côté collectif, elle ne se lit que par lui, le référent désigné ouvrant aussi
	// cette fiche. Le producteur relit son refus sur la sienne. La dernière livraison qui reste se lit
	// sur les dates que la fiche vient de lire.
	$data->eSubscriptionRequestRefusedCancel = ($side === \amap\Contract::PRODUCER or $data->bureau)
		? \amap\SubscriptionRequestLib::getRefusedCancelBySubscription($data->eSubscription)
		: new \amap\SubscriptionRequest();

	if($data->eSubscriptionRequestRefusedCancel->notEmpty()) {
		\amap\SubscriptionRequestLib::prepareChange($data->eSubscriptionRequestRefusedCancel, $data->cSubscriptionDistribution);
	}

	$data->forProducer = TRUE;

	throw new DynamicAction($data);

};

new \structure\StructurePage()
	->applyElement(fn($data, \structure\Structure $e) => \structure\StructureLib::connectDatabase($e, migrate: $e->canRead()))
	->read('/ferme/{id}/amap/{amap}/contrats/{contract@int}/inscrire', $readEnroll(\amap\Contract::PRODUCER), validate: ['canSelling'])
	->read('/ferme/{id}/amap/{amap}/souscriptions/{subscription@int}', $readSubscription(\amap\Contract::PRODUCER), validate: ['canSelling']);

new \structure\StructurePage()
	->applyElement(fn($data, \structure\Structure $e) => \structure\StructureLib::connectDatabase($e, migrate: $e->canRead()))
	->read('/ferme/{id}/producteurs/{producer}/contrats/{contract@int}/inscrire', $readEnroll(\amap\Contract::AMAP), validate: ['isAmap', 'canAmapCollective'])
	->read('/ferme/{id}/producteurs/{producer}/souscriptions/{subscription@int}', $readSubscription(\amap\Contract::AMAP), validate: ['isAmap', 'canAmapCollective']);

/**
 * La souscription neuve que postent les deux formulaires, celui qui inscrit un adhérent et celui de
 * l'adhérent qui souscrit en un passage : la même lecture du contrat, les mêmes listes, et le même
 * refus du minimum avant toute écriture.
 */
$getCreateElement = function($data, string $actor = \amap\ProducerLib::ACTOR_ANY) {

	// Le contrat vient du formulaire et non de l'adresse, l'action étant postée en ajax. Ce qui
	// borne ce qu'on peut en faire n'est pas cette lecture mais les listes que `prepareCreate()`
	// réduit ensuite, et l'étape `contract.subscribable` qui pèse la valeur postée contre elles.
	// La structure de qui agit s'ouvre avant elle : celle qui inscrit, ou l'AMAP de l'adhérent qui souscrit.
	$eContract = \amap\ProducerLib::readByElement('amap\\Contract', POST('contract', '?int'), actor: $actor);

	if($eContract->empty()) {
		throw new NotExistsAction('amap\Contract');
	}

	$eSubscription = \amap\SubscriptionLib::getNew($eContract);

	\amap\SubscriptionLib::prepareCreate($eSubscription, $eContract['producer']['amap']);

	// La date de début se compte pour la personne engagée, celle que `create()` comptera : prise dans
	// la liste de ceux que l'acteur peut engager, un identifiant posté hors d'elle n'engage personne,
	// et `build()` le refusera.
	$customer = POST('customer', 'int');
	\amap\SubscriptionLib::prepareStart($eSubscription, $eSubscription['cCustomerSubscriber']->offsetExists($customer) ? $eSubscription['cCustomerSubscriber'][$customer] : new \selling\Customer());

	// Le contrat se garde ici pour l'après-écriture : `build()` remplace celui de la souscription
	// par ce que le cast d'une propriété déléguée fabrique de l'identifiant posté, un élément qui
	// ne porte que son `id` (`framework/core/Module.php`), et l'adresse de retour a besoin du
	// collectif.
	$data->eContract = $eContract;

	// ⚠️ Ici et pas plus tard, parce que `ModulePage::doCreate()` n'offre aucun point de passage
	// entre `build()` et l'écriture : le refus du minimum ne peut pas être une étape de `kept`, comme
	// le maximum, parce qu'il juge aussi une commande par date, qui ne construit pas `kept` et compte
	// ses dates sur les cases remplies. Il doit tomber avant qu'une ligne existe, sous peine de
	// laisser un brouillon derrière un écran qui annonce un refus. Le `FailWatch` de l'action, celui
	// de `doCreate()` ou celui de `doSubscribe`, le ramasse.
	\amap\SubscriptionLib::prepareKept($eSubscription, $_POST);

	return $eSubscription;

};

/**
 * Le côté de la fiche d'où part un geste de la roue, porté par son lien (`&origin=`,
 * `SubscriptionUi::urlUpdateProduct()`) : le panneau le reposte en caché, et `build()` le rejuge
 * (`Subscription::properties()`, étape `side.act`). Un côté que la personne connectée ne tient pas
 * est refusé dès l'ouverture, plutôt qu'au dernier bouton.
 */
$readSide = function(\amap\Subscription $eSubscription, string $property = 'side'): void {

	$eSubscription[$property] = match(GET('origin')) {
		\amap\Subscription::AMAP => \amap\Subscription::AMAP,
		default => \amap\Subscription::PRODUCER
	};

	if($eSubscription->canActAs($eSubscription[$property]) === FALSE) {
		throw new NotAllowedAction();
	}

};

/**
 * Où mène une souscription pour le producteur : sa fiche tant que son rattachement figure parmi ceux que
 * sa structure lit (`ProducerLib::getByProducer()`), sinon la liste de ses AMAP. Un rattachement retiré
 * n'y figure plus dès que la résiliation lui retire son dernier panier dû, et la fiche rendrait 404.
 */
$getUrlProducerSpace = function(\amap\Subscription $eSubscription): string {

	$eProducer = $eSubscription['contract']['producer'];

	if(\amap\ProducerLib::getByProducer($eProducer['producer'])->offsetExists($eProducer['id'])) {
		return \amap\SubscriptionUi::url($eProducer['producer'], $eSubscription);
	}

	return \amap\ListUi::url($eProducer['producer']);

};

/**
 * Ce que le panneau de résiliation et la somme qu'il annonce lisent ensemble : le côté, posé par
 * l'adresse, et les dates que la résiliation admet comme dernière prise, du début de la souscription
 * (`Subscription::endAt.consistency`) à sa fin, qu'une résiliation ne prolonge pas
 * (`Subscription::endAt.extended`). Le sélecteur ne propose qu'elles, et la somme ne se calcule que
 * pour elles.
 *
 * `eSubscriptionRequestChange` porte le changement accepté qui attend encore sa signature, vide
 * sinon : la résiliation le retire (`SubscriptionRequestLib::deleteAcceptedUnsignedBySubscription()`)
 * et le panneau le dit.
 */
$prepareCancel = function($data): void {

	$startAt = $data->e['startAt'];
	$endAt = $data->e['endAt'];

	$data->cDistribution = \amap\ContractLib::getDistributionsByContract($data->e['contract'])
		->find(fn(\amap\Distribution $eDistribution) => $eDistribution['shopDate']['deliveryDate'] >= $startAt and $eDistribution['shopDate']['deliveryDate'] <= $endAt);

	$data->e['hasDelivered'] = \amap\SubscriptionDistributionLib::hasDeliveredBySubscription($data->e);

	$data->e['eSubscriptionRequestChange'] = \amap\SubscriptionRequestLib::getAcceptedUnsignedBySubscription($data->e);

};

/**
 * La réponse à un geste du formulaire de souscription, pour ses deux portes : ce qu'il porte se
 * chiffre par le calcul de la signature, sans rien écrire.
 *
 * Une saisie que `build()` refuse garde son message sous le champ, et la réponse l'accompagne de
 * tirets : le montant d'avant, laissé à l'écran, se lirait comme celui de la saisie refusée.
 *
 * `$section` sert une section du formulaire de plusieurs contrats : l'entrée se découpe pour le
 * contrat de la section, et ses refus se reportent sous les noms de champ de cette section.
 *
 * La somme de l'envoi lit le tarif `price` dès qu'il est posté, borné aux tarifs de l'AMAP du
 * contrat, là où un seul contrat ne le lit que si une adhésion se renouvelle : celle de l'envoi
 * dépend de tous ses contrats (`SubscriptionLib::getMembershipRenewalBySelection()`), qu'une section
 * ne charge pas. Le formulaire ne porte `price` que si elle se renouvelle, et la réponse ne fait
 * qu'afficher.
 */
$readPlanned = function($data, bool $section = FALSE, bool $review = FALSE): void {

	// La phrase du règlement que la réponse réécrit nomme les moyens comme au premier rendu
	// (`$prepareForm`).
	$data->eContract['cMethodAccepted'] = \amap\ContractLib::getPaymentMethods($data->eContract);

	// Les deux envois, `doSubscribe` et `doCreate`, pèsent `acceptCreate()` : un aperçu ne chiffre pas
	// une souscription que son envoi refusera.
	$eSubscription = \amap\SubscriptionLib::getNew($data->eContract)->validate('acceptCreate', onFail: fn() => throw new FailAction('amap\Subscription::closed'));

	\amap\SubscriptionLib::preparePlanned($eSubscription);

	// Le début se recule à la place libre comme au premier rendu du formulaire (`$prepareForm`) :
	// l'échéancier qu'un geste annonce est celui que l'écran montrait, et que l'envoi écrira.
	\amap\SubscriptionLib::prepareStart($eSubscription, $data->eCustomer);

	$data->eSubscription = $eSubscription;
	$data->fw = NULL;

	$fw = new FailWatch();

	if($section) {

		\amap\SubscriptionLib::prepareAmountsByInput($eSubscription, \amap\SubscriptionLib::getInputByContract($_POST, $data->eContract['id']));

		// Le premier rapport recueille les refus du contrat sans conclure. Le second le remplace, les
		// reporte sous leur nom de section, puis conclut.
		$fails = $fw->get();

		$fw = new FailWatch();

		\amap\SubscriptionLib::logSelectionFails([$data->eContract['id'] => $fails]);

		// Le total de l'envoi, pour l'affichage seul : les montants des autres sections sont ceux que
		// leurs propres réponses ont écrits dans le formulaire, et rien ne s'écrit d'après eux.
		$amounts = array_map(fn(mixed $amount) => is_numeric($amount) ? (float)$amount : NULL, POST('amounts', 'array'));
		unset($amounts[$data->eContract['id']]);

		$data->amountsOther = array_values($amounts);

		$data->price = POST('price', '?int');
		$data->cMembershipPrice = new Collection();

		if($data->price !== NULL) {

			$eConfiguration = \amap\ConfigurationLib::readByStructure($data->eContract['producer']['amap']);

			if($eConfiguration->notEmpty()) {
				$data->cMembershipPrice = $eConfiguration['cMembershipPrice'];
			}

		}

	} else {

		\amap\SubscriptionLib::prepareAmountsByInput($eSubscription, $_POST);

		// La relecture de la marche « La signature » de celui qui inscrit nomme les adhérents choisis.
		if($review) {
			\amap\SubscriptionLib::prepareReview($eSubscription, POST('customer', 'int'), POST('customerSecond', 'int'));
		}

	}

	// La marche « Mon engagement » de l'adhérent relit l'adhésion qu'il renouvelle en s'engageant, et
	// le tarif qu'il a coché ; la commande par date n'en refait que la somme (`planned`,
	// subscription.v.php). La fiche est celle que la porte a jugée, jamais un `customer` posté, et
	// l'adhésion se relit à chaque geste : un geste qui ne poste pas `price` relit aussi « Par défaut ».
	$price = NULL;

	if($section === FALSE and $review === FALSE) {

		$eSubscription['customer'] = $data->eCustomer;
		$eSubscription['eMembershipRenewal'] = \amap\SubscriptionLib::getMembershipRenewal($eSubscription, $data->eContract, $eSubscription->getMembershipDate());

		if($eSubscription['eMembershipRenewal']->notEmpty()) {
			$price = POST('price', '?int');
		}

		\amap\SubscriptionLib::prepareReviewKept($eSubscription);
		\amap\SubscriptionLib::prepareReviewMembership($eSubscription, $price);

	}

	$fw->validate(onKo: function(FailWatch $fw) use ($data, $eSubscription, $section, $price) {

		\amap\SubscriptionLib::prepareAmountsUnknown($eSubscription);

		$data->fw = $fw;

		// Le total et la somme se calculent après `prepareAmountsUnknown()`, qui vient de vider le montant.
		$data->share = $section ? \amap\SubscriptionLib::getShareByPrice(\amap\SubscriptionLib::getSelectionAmount([...$data->amountsOther, $eSubscription['amountShown']]), $data->cMembershipPrice, $data->price) : NULL;
		$eSubscription['share'] = \amap\SubscriptionLib::getEngagementShare($eSubscription, $price);

		throw new ViewAction($data);

	});

	$data->share = $section ? \amap\SubscriptionLib::getShareByPrice(\amap\SubscriptionLib::getSelectionAmount([...$data->amountsOther, $eSubscription['amountShown']]), $data->cMembershipPrice, $data->price) : NULL;
	$eSubscription['share'] = \amap\SubscriptionLib::getEngagementShare($eSubscription, $price);

	throw new ViewAction($data);

};

/**
 * La fiche où mène l'inscription ou la signature, d'après l'origine que l'écran poste. Elle ne juge
 * aucun droit : la fiche d'arrivée porte sa propre porte. Un client que la souscription ne nomme pas ne
 * fait pas de fiche d'adhérent, `urlCollectiveForCustomer()` écrirait alors `customer=` sans id : la fiche
 * collective est celle que le bureau lit déjà.
 */
$getUrlByOrigin = function(string $origin, \amap\Subscription $eSubscription, \selling\Customer $eCustomer, string $success = ''): string {

	if($origin === 'customer' and $eCustomer->empty()) {
		$origin = 'collective';
	}

	return match($origin) {
		'contract' => \amap\SubscriptionUi::url($eSubscription['contract']['producer']['producer'], $eSubscription, success: $success),
		'collective' => \amap\SubscriptionUi::urlCollective($eSubscription, success: $success),
		'customer' => \amap\SubscriptionUi::urlCollectiveForCustomer($eSubscription, $eCustomer, success: $success),
		default => \amap\SubscriptionUi::urlSubscription($eSubscription['contract']['producer']['amap'], $eSubscription, success: $success)
	};

};

/**
 * Le client que nomme l'adresse ou le formulaire de la signature, relu parmi ceux de la souscription,
 * comme `$readCustomerOrigin` le relit : l'identifiant vient de la requête.
 */
$readCustomerSign = function(\amap\Subscription $eSubscription, ?int $customer): \selling\Customer {

	foreach([$eSubscription['customer'], $eSubscription['customerSecond']] as $eCustomer) {

		if($eCustomer->notEmpty() and $eCustomer['id'] === $customer) {
			return $eCustomer;
		}

	}

	return new \selling\Customer();

};

new \amap\SubscriptionPage()
	->getCreateElement($getCreateElement)
	->getElement(fn($data) => \amap\ProducerLib::readByElement('amap\\Subscription', INPUT('id', '?int')))
	->doCreate(function($data) use ($getUrlByOrigin) {

		// Celui qui inscrit un adhérent laisse un brouillon, que l'adhérent signe ensuite par le
		// panneau `sign`, où l'engagement se pèse et se coche, ou que l'inscripteur signe pour lui.
		//
		// La création mène donc à la fiche, et non à la liste d'où l'on vient : le brouillon qui vient
		// de naître y porte « Signer » dans son en-tête, et celui qui voulait signer n'a pas à aller
		// le rechercher. `$data->e` porte son contrat depuis `getCreateElement()`, `build()` l'ayant
		// remplacé par l'élément nu que le cast d'un identifiant posté fabrique.
		$data->e['contract'] = $data->eContract;

		// Celui qui inscrit repart sur la fiche du côté d'où il est parti, que le formulaire nomme.
		throw new RedirectAction($getUrlByOrigin(POST('origin'), $data->e, $data->e['customer'], 'amap\Subscription::created'));

	}, propertiesCreate: fn(\amap\Subscription $e) => \amap\SubscriptionLib::getPropertiesCreateByContract($e['contract']))
	// L'adhérent souscrit en un passage : un seul bouton, « Je m'engage », qui crée et signe. Une route
	// à elle et non un drapeau du formulaire d'inscription, parce que la signature n'est pas la même
	// demande : le `build()` juge aussi les deux cases de l'engagement (`getPropertiesSubscribe()`),
	// et rien n'est écrit si l'une manque. Celui qui inscrit a ses deux routes : `doCreate`, qui
	// laisse un brouillon à faire signer, et `doSignCreate`, qui signe pour l'adhérent.
	->post('doSubscribe', function($data) use ($getCreateElement) {

		$fw = new \FailWatch();

		$eSubscription = $getCreateElement($data, \amap\ProducerLib::ACTOR_CUSTOMER);
		$eSubscription['id'] = NULL;

		// Cette route signe au nom de la personne engagée, conditions cochées : elle n'engage donc que
		// la fiche de qui est connecté, même quand il inscrit aussi les autres (`Contract::canEnroll()`).
		// Ceux-là passent par `doCreate`, qui laisse un brouillon que l'adhérent signe ensuite.
		$eSubscription['cCustomerSubscriber'] = $eSubscription['cCustomerOnline'];

		// La porte de l'écran qui rend ce formulaire, comme `planned` : une fiche d'adhérent du
		// collectif. Sans elle, le refus qui suit dirait l'état d'un contrat à qui devine son id.
		\selling\CustomerLib::getByUserAndStructure(\user\ConnectionLib::getOnline(), $data->eContract['producer']['amap'])->validate('canPublic', 'acceptAmapHome');

		$eSubscription->validate('canCreate');
		$eSubscription->validate('acceptCreate', onFail: fn() => throw new FailAction('amap\Subscription::closed'));

		$eSubscription['membershipRenewable'] = TRUE;

		$eSubscription->build(\amap\SubscriptionLib::getPropertiesSubscribe($eSubscription), $_POST, new \PropertyList('create'));

		$fw->validate();

		// La souscription reprise se dérive pour ce contrat et cette fiche, après le `FailWatch` validé
		// que la lecture ne doit pas confondre avec les siens : un `renewedFrom` posté n'est jamais lu.
		$eSubscriptionFrom = \amap\SubscriptionLib::getContinuationReady(\amap\SubscriptionLib::getContinuations($eSubscription['customer'], $eSubscription['cContractSubscribable']), $data->eContract);

		if($eSubscriptionFrom->notEmpty()) {
			\amap\SubscriptionLib::prepareRenewal($eSubscription, $eSubscriptionFrom);
		}

		\amap\SubscriptionLib::subscribe($eSubscription, $_POST);

		throw new RedirectAction(\amap\SubscriptionUi::urlSubscription($data->eContract['producer']['amap'], $eSubscription, success: 'amap\Subscription::subscribed'));

	})
	// Celui qui inscrit un adhérent signe pour lui dans le même envoi, quand il a son contrat signé sur
	// papier (« Qui signe ? » de la marche « La signature »). Une route à elle et non un drapeau de
	// `doCreate`, pour la raison écrite sur `doSubscribe` : le `build()` juge aussi les deux cases de
	// l'engagement (`getPropertiesSignCreate()`). Le formulaire est celui de `doCreate`, qui garde le
	// brouillon que l'adhérent signera lui-même.
	->post('doSignCreate', function($data) use ($getCreateElement, $getUrlByOrigin) {

		$fw = new \FailWatch();

		$eSubscription = $getCreateElement($data);
		$eSubscription['id'] = NULL;

		// La signature d'un tiers n'appartient qu'à celui qui inscrit, et non à l'adhérent, à qui
		// `canCreate()` s'ouvre aussi pour sa propre fiche.
		$data->eContract->validate('canEnroll');

		$eSubscription->validate('canCreate');
		$eSubscription->validate('acceptCreate', onFail: fn() => throw new FailAction('amap\Subscription::closed'));

		// Aucune adhésion ne se renouvelle en signant pour un autre (`SubscriptionLib::signCreate()`).
		$eSubscription['membershipRenewable'] = FALSE;

		$eSubscription->build(\amap\SubscriptionLib::getPropertiesSignCreate($eSubscription), $_POST, new \PropertyList('create'));

		$fw->validate();

		\amap\SubscriptionLib::signCreate($eSubscription);

		// Le contrat de la lecture, pour l'adresse de retour : `build()` a laissé sur la souscription
		// l'élément nu que le cast de l'identifiant posté fabrique.
		$eSubscription['contract'] = $data->eContract;

		throw new RedirectAction($getUrlByOrigin(POST('origin'), $eSubscription, $eSubscription['customer'], 'amap\Subscription::signCreated'));

	})
	// Souscrire en un envoi aux contrats qui repartent, cochés, tout ou rien (`SubscriptionLib::subscribeSelection()`).
	// Les contrats se lisent dans la liste des souscriptibles du collectif de l'adresse, jamais par
	// l'identifiant posté seul, et la personne engagée est celle qui est connectée : la route rejoue
	// pour chacun la porte de `doSubscribe`.
	->post('doSubscribeSelection', function($data) {

		$data->eStructure = \structure\StructureLib::getById(POST('id'))->validate('isAmap');

		$eCustomer = \selling\CustomerLib::getByUserAndStructure(\user\ConnectionLib::getOnline(), $data->eStructure)->validate('canPublic', 'acceptAmapHome');

		\structure\StructureLib::connectDatabase($data->eStructure, migrate: FALSE);

		$cContractSubscribable = \amap\SubscriptionLib::getSubscribableByAmap($data->eStructure);

		// Dédoublonnés par l'identifiant : un contrat posté deux fois ne se souscrit qu'une fois.
		$contracts = array_values(array_unique(array_map(intval(...), array_keys(POST('contract', 'array')))));
		sort($contracts);

		if(count($contracts) < 2) {
			throw new NotExpectedAction('Selection of less than two contracts');
		}

		$cSubscription = new Collection();

		// La souscription reprise se dérive contrat par contrat, comme dans `doSubscribe`.
		$cSubscriptionContinued = \amap\SubscriptionLib::getContinuations($eCustomer, $cContractSubscribable);

		$input = $_POST;
		$input['customer'] = [];

		foreach($contracts as $contract) {

			// Un contrat qui n'est plus ouvert à la souscription reste dans l'envoi, refusé dans sa
			// section par l'étape `contract.subscribable`, et jamais retiré en silence. Un identifiant
			// qu'aucun contrat publié de ce collectif ne porte n'a pas de section où se lire.
			$eContract = $cContractSubscribable->offsetExists($contract)
				? $cContractSubscribable[$contract]
				: \amap\ContractLib::getPublicByAmapAndId($data->eStructure, $contract);

			if($eContract->empty()) {
				throw new NotExistsAction('amap\Contract');
			}

			$cSubscription[$contract] = \amap\SubscriptionLib::getNew($eContract);

		}

		// Ce que le collectif porte se lit une fois pour toute la sélection, et non par contrat.
		\amap\SubscriptionLib::prepareCreateCollection($cSubscription, $data->eStructure, $cContractSubscribable);

		foreach($cSubscription as $contract => $eSubscription) {

			$eContract = $eSubscription['contract'];

			\amap\SubscriptionLib::prepareStart($eSubscription, $eCustomer);

			// Comme `doSubscribe` : cette route n'engage que la fiche de qui est connecté, et c'est elle
			// qui se construit, quoi qu'un envoi forgé poste en `customer`.
			$eSubscription['cCustomerSubscriber'] = $eSubscription['cCustomerOnline'];
			$eSubscription['membershipRenewable'] = TRUE;
			$eSubscription['forOther'] = FALSE;

			$input['customer'][$contract] = $eCustomer['id'];

			// La souscription s'écrit sur le contrat de la clé : `build()` juge donc celui-là, et non la
			// valeur postée sous cette clé, qui pourrait en nommer un autre.
			$input['contract'][$contract] = $contract;

			$eSubscription->validate('canCreate');

			// Avant `build()`, que `subscribeSelection()` joue pour toutes les souscriptions ensemble :
			// la reprise ne pose que des propriétés hors de ses listes, l'ordre n'y change donc rien.
			$eSubscriptionFrom = \amap\SubscriptionLib::getContinuationReady($cSubscriptionContinued, $eContract);

			if($eSubscriptionFrom->notEmpty()) {
				\amap\SubscriptionLib::prepareRenewal($eSubscription, $eSubscriptionFrom);
			}

		}

		\amap\SubscriptionLib::subscribeSelection($cSubscription, $eCustomer, $input);

		throw new RedirectAction(\amap\SubscriptionUi::urlSubscribed($data->eStructure, $contracts));

	})
	// « Je ne reprends pas » depuis le bloc de la saison, pour tous les contrats que le bloc propose
	// encore. Les cases ne servent qu'à « M'inscrire » : un adhérent qui décoche un contrat pour ne plus
	// le prendre déclinerait sinon ceux qu'il gardait. Les lignes se relisent dans `getContinuations()`
	// pour la fiche de qui est connecté, et rien de posté n'en décide.
	->post('doDeclineContinuation', function($data) {

		$eStructure = \structure\StructureLib::getById(POST('id'))->validate('isAmap');

		$eCustomer = \selling\CustomerLib::getByUserAndStructure(\user\ConnectionLib::getOnline(), $eStructure)->validate('canPublic', 'acceptAmapHome');

		\structure\StructureLib::connectDatabase($eStructure, migrate: FALSE);

		$cSubscriptionContinued = \amap\SubscriptionLib::getContinuations($eCustomer, \amap\SubscriptionLib::getSubscribableByAmap($eStructure));

		$cSubscriptionFrom = $cSubscriptionContinued->find(fn(\amap\Subscription $eSubscriptionFrom) => (
			$eSubscriptionFrom['continuation'] === \amap\SubscriptionLib::CONTINUATION_READY and
			$eSubscriptionFrom['eSubscriptionRenewed']->assertDeclineContinuation()
		));

		$fw = new \FailWatch();

		// Plus rien à décliner : la page restée ouverte a reçu une autre réponse entre-temps, et
		// l'adhérent doit le lire au lieu d'un succès.
		if($cSubscriptionFrom->empty()) {
			\amap\Subscription::fail('continuation.answered');
		} else {
			\amap\SubscriptionLib::declineContinuation($cSubscriptionFrom);
		}

		$fw->validate();

		throw new ReloadAction('amap', 'Subscription::continuationDeclined');

	})
	// Peser avant de signer, et non un `data-confirm` : l'engagement porte un montant, un jeu de
	// dates et les conditions du contrat, et c'est ce que le panneau donne à lire avant de cocher.
	// La porte est celle de la fiche, qui ne dépend d'aucun délai : une souscription qui n'est plus un
	// brouillon mène à sa fiche ou dit pourquoi, et seul le brouillon passe par `canSign` et
	// `acceptSign`.
	->read('sign', function($data) use ($prepareFigures, $prepareSign, $getUrlByOrigin, $readCustomerSign) {

		$eCustomerOrigin = $readCustomerSign($data->e, GET('customer', 'int'));

		// Un panneau ouvert par son adresse se recharge sur elle après la signature, qui l'a fermée.
		if($data->e['status'] !== \amap\Subscription::DRAFT) {
			throw new RedirectAction($getUrlByOrigin(GET('origin'), $data->e, $eCustomerOrigin));
		}

		$data->e->validate('canSign');

		// La porte de l'état après le panneau : elle reçoit le compte des retenues que la signature
		// engage et la demande d'un changement que le panneau vient de lire, que `acceptSign()`
		// relirait sinon.
		$prepareFigures($data, $data->e);
		$prepareSign($data, $data->e);

		$data->e->validate(fn(\amap\Subscription $eSubscription) => $eSubscription->acceptSign($data->counts[\amap\SubscriptionDistribution::KEPT], $eSubscription['eSubscriptionRequestChange']));

		// La requête dit si un écran est dessous : le panneau le rend après la signature, la page entière
		// n'en a pas, et c'est elle seule qui poste l'origine. L'adhérente n'a qu'une fiche, que son lien
		// ne nomme pas.
		if(Route::getRequestedWith() === 'ajax') {
			$data->e['origin'] = NULL;
			$data->e['eCustomerOrigin'] = new \selling\Customer();
		} else {
			$data->e['origin'] = match(GET('origin')) {
				'contract', 'collective', 'customer' => GET('origin'),
				default => 'subscription'
			};
			$data->e['eCustomerOrigin'] = ($data->e['origin'] === 'customer') ? $eCustomerOrigin : new \selling\Customer();
		}

		throw new ViewAction($data);

	}, validate: ['canFollow'])
	->write('doRemindRenewal', function($data) {

		$fw = new \FailWatch();

		\amap\SubscriptionLib::remindRenewal($data->e);

		$fw->validate();

		throw new ReloadAction('amap', 'Subscription::renewalReminded');

	}, validate: ['canRemindRenewal'])
	->write('doReinviteRenewal', function($data) {

		$fw = new \FailWatch();

		\amap\SubscriptionLib::reinviteRenewal($data->e);

		$fw->validate();

		throw new ReloadAction('amap', 'Subscription::renewalReinvited');

	}, validate: ['canRemindRenewal'])
	// `canSign` : répondre à l'invitation appartient à qui peut la signer, et le second adhérent ne
	// répond pas plus pour le titulaire qu'il ne signe pour lui.
	->write('doDeclineRenewal', function($data) {

		$fw = new \FailWatch();

		\amap\SubscriptionLib::declineRenewal($data->e);

		$fw->validate();

		// Le producteur peut répondre pour l'adhérent, comme il signe pour lui (`canSign`).
		throw new ReloadAction('amap', $data->e['customer']->canPublic() ? 'Subscription::renewalDeclined' : 'Subscription::renewalDeclinedForOther');

	}, validate: ['canSign'])
	// `acceptUpdateProduct` et non `acceptUpdate` sur les deux temps du geste : le prix figé ne se
	// remplace plus dès qu'une distribution est livrée, et une règle d'état posée sur l'écran seul
	// laisserait l'action l'écrire.
	->read('updateProduct', function($data) use ($readSide) {

		$readSide($data->e);

		throw new ViewAction($data);

	}, validate: ['canUpdateProduct', 'acceptUpdateProduct'])
	->doUpdateProperties('doUpdateProduct', ['product', 'number', 'side', 'notify'], fn($data) => throw new ReloadAction('amap', 'Subscription::updated'), validate: ['canUpdateProduct', 'acceptUpdateProduct'])
	->read('updateSecond', function($data) {

		// Le même drapeau que le formulaire de souscription, et pour la même raison : c'est le
		// describer qui écrit la note du champ, avec l'élément pour tout contexte. `canUpdate()` ne
		// s'ouvre qu'au producteur, donc celui qui le remplit n'est jamais celui qui doit le montant.
		$data->e['forOther'] = TRUE;

		// Sans second adhérent, le retrait proposé est celui que la désignation poserait à défaut
		// (`SubscriptionLib::prepareSecond()`).
		if($data->e['customerSecond']->empty()) {
			$data->e['secondPickup'] = \amap\Subscription::EITHER;
		}

		throw new ViewAction($data);

	}, validate: ['canUpdate', 'acceptUpdateSecond'])
	// `acceptUpdateSecond` et non `acceptUpdate` sur les deux temps du geste, comme la roue qui y mène :
	// le brouillon qui ne se signera plus n'a pas de second adhérent à recevoir.
	->doUpdateProperties('doUpdateSecond', ['customerSecond', 'secondPickup'], fn($data) => throw new ReloadAction('amap', 'Subscription::updated'), validate: ['canUpdate', 'acceptUpdateSecond'])
	->write('doLeaveShare', function($data) {

		// La souscription ne se lit plus par celui qui vient de la quitter : il retourne à ses contrats.
		$eStructureAmap = $data->e['contract']['producer']['amap'];

		\amap\SubscriptionLib::leaveShare($data->e);

		throw new RedirectAction(\amap\SubscriptionUi::urlContracts($eStructureAmap, 'amap\\Subscription::shareLeft'));

	}, validate: ['canLeaveShare', 'acceptLeaveShare'])
	->write('doDismissShareLeft', function($data) {

		\amap\SubscriptionLib::dismissShareLeft($data->e);

		throw new ReloadAction();

	}, validate: ['canDismissShareLeft', 'acceptDismissShareLeft'])
	->read('updatePayment', function($data) use ($readSide) {

		$readSide($data->e);

		// Le nombre d'échéances se change du côté du producteur seul (planche du 08/12) : le bureau
		// change le mode, dont il prévient le producteur par e-mail.
		$data->e['countChanges'] = ($data->e['side'] === \amap\Subscription::PRODUCER)
			? \amap\SubscriptionPaymentLib::getCountChanges($data->e)
			: [];

		throw new ViewAction($data);

	}, validate: ['canUpdatePayment', 'acceptUpdatePayment'])
	// Le nombre ne se poste que lorsqu'une carte est cochée : absent, `build()` l'écrirait vide, et la
	// souscription perdrait le sien à un simple changement de mode.
	->doUpdateProperties('doUpdatePayment', fn(\amap\Subscription $e) => [
		'paymentMode', 'invoicing',
		...((post_exists('paymentCount') and POST('side') === \amap\Subscription::PRODUCER and $e->acceptUpdatePaymentCount()) ? ['paymentCount'] : []),
		'side', 'notify'
	], fn($data) => throw new ReloadAction('amap', 'Subscription::updated'), validate: ['canUpdatePayment', 'acceptUpdatePayment'])
	->read('cancel', function($data) use ($readSide, $prepareCancel, $getUrlProducerSpace) {

		$readSide($data->e, 'canceledBy');

		// Le panneau ouvert par son adresse se recharge sur elle après `doCancel` (`ReloadAction`) :
		// la souscription qu'il vient de résilier mène à la fiche du côté qui l'a ouvert, et non à un
		// refus.
		if($data->e->acceptCancel() === FALSE) {
			throw new RedirectAction(match($data->e['canceledBy']) {
				\amap\Subscription::PRODUCER => $getUrlProducerSpace($data->e),
				\amap\Subscription::AMAP => \amap\SubscriptionUi::urlCollective($data->e)
			});
		}

		$prepareCancel($data);

		throw new ViewAction($data);

	}, validate: ['canCancel'])
	->write('doCancel', function($data) use ($getUrlProducerSpace) {

		\amap\SubscriptionLib::cancel($data->e, $_POST);

		// La résiliation peut libérer un rattachement retiré : la fiche qu'on recharge n'est alors plus
		// lisible par le producteur.
		if($data->e['canceledBy'] === \amap\Subscription::PRODUCER) {

			$url = $getUrlProducerSpace($data->e);

			if($url !== \amap\SubscriptionUi::url($data->e['contract']['producer']['producer'], $data->e)) {
				throw new RedirectAction($url.'?success='.urlencode('amap\Subscription::canceled'), httpStatus: 'HTTP/1.1 302 Found');
			}

		}

		throw new ReloadAction('amap', 'Subscription::canceled');

	}, validate: ['canCancel', 'acceptCancel'])
	// `canUpdateOrder` et non `canUpdate` sur la grille et sur son chiffrage : l'adhérent écrit lui-même
	// sa commande par date, alors que `canUpdate()` réserve au producteur ce qui change l'engagement.
	->write('doUpdateOrder', function($data) use ($prepareFigures, $prepareWallet) {

		// Le côté de la fiche d'où part l'enregistrement, que sa grille poste (`SubscriptionUi::getOrder()`),
		// jugé comme celui d'un geste de la roue (`$readSide`). Sans lui, c'est l'adhérent.
		$data->side = match(POST('origin')) {
			\amap\Contract::PRODUCER => \amap\Contract::PRODUCER,
			\amap\Contract::AMAP => \amap\Contract::AMAP,
			default => NULL
		};

		if(
			$data->side !== NULL and
			$data->e->canActAs(match($data->side) {
				\amap\Contract::PRODUCER => \amap\Subscription::PRODUCER,
				\amap\Contract::AMAP => \amap\Subscription::AMAP
			}) === FALSE
		) {
			throw new NotAllowedAction();
		}

		\amap\SubscriptionDistributionProductLib::synchronizeBySubscription($data->e, $_POST);

		$data->eSubscription = \amap\SubscriptionLib::getById($data->e['id']);

		$prepareFigures($data, $data->eSubscription);

		$data->forProducer = ($data->side !== NULL);

		// La réponse remplace le corps entier, où la fiche de l'adhérent porte l'invitation au partage
		// (`SubscriptionUi::getMemberRecord()`) : sans elle, le bouton que le rechargement montre partirait.
		$data->eSubscriptionInvitation = $data->forProducer
			? new \amap\SubscriptionInvitation()
			: \amap\SubscriptionInvitationLib::getNew($data->eSubscription);

		$prepareWallet($data->eSubscription);

		throw new ViewAction($data);

	}, validate: ['canUpdateOrder', 'acceptUpdateOrder'])
	// Le montant de la fiche pendant qu'on modifie sa commande se refait à chaque case, sans rien
	// écrire, par la porte de l'enregistrement. Une case refusée garde son message sous elle, et le
	// montant, sa date et son produit dans la rangée « Total » deviennent des tirets, comme sur le
	// formulaire de souscription (`SubscriptionDistributionProductLib::fillGridFiguresUnknown()`).
	->read('plannedOrder', function($data) {

		$data->eSubscription = $data->e;
		$data->fw = NULL;

		$fw = new FailWatch();

		\amap\SubscriptionDistributionProductLib::prepareAmountsByOrder($data->eSubscription, $_POST);

		$fw->validate(onKo: function(FailWatch $fw) use ($data) {

			$data->eSubscription['amountShown'] = NULL;
			\amap\SubscriptionDistributionProductLib::fillGridFiguresUnknown($data->eSubscription);
			$data->fw = $fw;

			throw new ViewAction($data);

		});

		throw new ViewAction($data);

	}, method: 'post', validate: ['canUpdateOrder', 'acceptUpdateOrder'])
	// ⚠️ `ModulePage` appelle `applyElement()` avant chaque action portant un élément, les deux
	// panneaux comme les deux mises à jour : c'est le seul point de passage qu'offre
	// `doUpdateProperties()`, et les étapes `product.selectable`, `customerSecond.owned` et
	// `shopPoint.served` ne trouveraient leurs listes nulle part ailleurs.
	->applyElement(fn($data, \amap\Subscription $eSubscription) => \amap\SubscriptionLib::prepareUpdate($eSubscription))
	->doDelete(function($data) {

		// L'écran d'où part le geste disparaît avec lui : la fiche se lit par un identifiant qui
		// n'existe plus, donc un rechargement y rendrait 404.
		// L'onglet des souscriptions est l'onglet par défaut du contrat, donc son adresse est celle du
		// contrat lui-même : `getTabs()` le pose en premier avec une clé vide, et aucune route
		// `…/souscriptions` n'existe.
		$url = \amap\ContractUi::urlContract(
			$data->e['contract']['producer']['producer'],
			$data->e['contract'],
			success: 'amap\Subscription::deleted'
		);

		throw new RedirectAction($url);

	})
	->post('query', function($data) {

		$eContract = \amap\ProducerLib::readByElement('amap\\Contract', POST('contract', '?int'));

		if($eContract->empty()) {
			throw new NotExistsAction('amap\Contract');
		}

		$eStructureAmap = $eContract['producer']['amap'];

		// Les deux portes de la souscription et non `canRead()` seul : le champ du second adhérent est
		// rendu sur le formulaire de l'adhérent comme sur celui du producteur, alors que
		// `Contract::canRead()` demande la vente chez le producteur ou une place au bureau du collectif.
		// La même réponse sert donc deux appelants, et c'est pourquoi le détail de chaque proposition
		// se décide ici : l'adresse e-mail d'un adhérent est un renseignement du collectif, qu'un
		// adhérent n'a pas à lire sur ses voisins.
		$data->withEmail = $eContract->canRead();

		if($data->withEmail === FALSE) {
			\selling\CustomerLib::getByUserAndStructure(\user\ConnectionLib::getOnline(), $eStructureAmap)->validate('canPublic', 'acceptAmapHome');
		}

		$data->eStructureAmap = $eStructureAmap;
		$data->query = POST('query');
		$data->cCustomer = \amap\SubscriptionLib::getSubscribersByAmap($eStructureAmap, $data->query);

		\amap\SubscriptionLib::fillMembershipMissing($eStructureAmap, $data->cCustomer, $eContract);
		\amap\SubscriptionLib::fillContractHeld($eContract, $data->cCustomer);

		throw new ViewAction($data);

	})
	// Ce que le formulaire de l'adhérent annonce se refait à chaque geste, sans rien écrire : le
	// montant de ce qu'il porte, et l'échéancier que ce montant se partage. La porte est celle de
	// l'écran qui rend ce formulaire : une fiche d'adhérent du collectif, et un contrat qu'il peut
	// souscrire aujourd'hui.
	->post('planned', function($data) use ($readPlanned) {

		$data->eContract = \amap\ProducerLib::readByElement('amap\\Contract', POST('contract', '?int'), actor: \amap\ProducerLib::ACTOR_CUSTOMER);

		if($data->eContract->empty()) {
			throw new NotExistsAction('amap\Contract');
		}

		$data->eCustomer = \selling\CustomerLib::getByUserAndStructure(\user\ConnectionLib::getOnline(), $data->eContract['producer']['amap'])->validate('canPublic', 'acceptAmapHome');

		if(\amap\SubscriptionLib::isSubscribable($data->eContract, \amap\ProducerLib::getPointsByAmap($data->eContract['producer']['amap'])) === FALSE) {
			throw new NotExistsAction('amap\Contract');
		}

		$readPlanned($data);

	})
	// Le montant d'une section du formulaire de plusieurs contrats, à chaque geste qu'on y fait : la
	// porte de `planned` pour le contrat de la section, et l'entrée découpée pour lui seul. Le refus
	// d'une saisie se reporte sous le champ de sa section (`logSelectionFails()`).
	->post('plannedSelection', function($data) use ($readPlanned) {

		$data->eContract = \amap\ProducerLib::readByElement('amap\\Contract', POST('section', '?int'), actor: \amap\ProducerLib::ACTOR_CUSTOMER);

		if($data->eContract->empty()) {
			throw new NotExistsAction('amap\Contract');
		}

		$data->eCustomer = \selling\CustomerLib::getByUserAndStructure(\user\ConnectionLib::getOnline(), $data->eContract['producer']['amap'])->validate('canPublic', 'acceptAmapHome');

		if(\amap\SubscriptionLib::isSubscribable($data->eContract, \amap\ProducerLib::getPointsByAmap($data->eContract['producer']['amap'])) === FALSE) {
			throw new NotExistsAction('amap\Contract');
		}

		$readPlanned($data, section: TRUE);

	})
	// La marche « La signature » de celui qui inscrit suit ses gestes par la même réponse. La porte
	// est celle de l'envoi et non celle de l'écran : un geste ne chiffre pas une inscription que
	// l'enregistrement refusera. D'où `acceptEnroll()` après le droit d'inscrire, et ses deux comptes
	// posés avant lui.
	->post('plannedEnroll', function($data) use ($readPlanned) {

		$data->eContract = \amap\ProducerLib::readByElement('amap\\Contract', POST('contract', '?int'))->validate('canEnroll');

		$data->eContract['pointsServed'] = \amap\ProducerLib::getPointsByAmap($data->eContract['producer']['amap'])->count();
		$data->eContract['placesLeft'] = \amap\SubscriptionLib::getPlacesLeft($data->eContract);

		$data->eContract->validate('acceptEnroll');

		// Celui qui inscrit n'a encore engagé personne, comme au premier rendu de son formulaire.
		$data->eCustomer = new \selling\Customer();

		$readPlanned($data, review: TRUE);

	})
	// Le choix d'un adhérent dans le formulaire d'inscription se pèse aussitôt, par les étapes de
	// `customer` que l'enregistrement repassera : le refus se lit sous le champ avant que le reste ne
	// soit rempli. Rien ne s'écrit. La porte est celle du formulaire qui rend ce champ, `canEnroll()`,
	// puisque la réponse dit d'un tiers s'il a réglé son adhésion.
	->post('checkCustomer', function($data) {

		$eContract = \amap\ProducerLib::readByElement('amap\\Contract', POST('contract', '?int'))->validate('canEnroll');

		$eSubscription = \amap\SubscriptionLib::getNew($eContract);

		\amap\SubscriptionLib::prepareCreate($eSubscription, $eContract['producer']['amap']);

		$fw = new FailWatch();

		$eSubscription->build(['customer'], $_POST, new PropertyList('create'));

		$fw->validate();

		throw new VoidAction();

	});

/**
 * La signature, hors de la page précédente : son `getElement()` vaudrait pour toutes les routes de
 * celle-ci, et elle ne lit rien de ce que prépare son `applyElement()`.
 *
 * Le brouillon d'un changement peut partir pendant que son panneau de signature reste ouvert, par la
 * résiliation de l'ancienne souscription ou par la roue du producteur, et la demande qui l'avait
 * ouvert est alors retirée sans plus le désigner (`SubscriptionRequestLib::withdrawByNew()`). Rien
 * en base ne relie plus l'identifiant posté à cette demande : le panneau la poste (`request`), et
 * qui peut suivre la souscription qu'elle visait lit qu'elle a été retirée au lieu du 404, sans que
 * rien ne s'écrive (décidé le 2026-11-17). Toute autre absence garde le 404, `write()` refusant un
 * élément vide.
 */
new \amap\SubscriptionPage()
	->getElement(function($data): \amap\Subscription {

		// La souscription retirée est un cas attendu, distinct d'un droit refusé : son absence se lit d'abord, sans
		// ouvrir, puisque `readByElement()` lève la même page introuvable pour les deux.
		$eSubscription = (\amap\ProducerLib::getSidesById('amap\\Subscription', POST('id', '?int'))->notEmpty())
			? \amap\ProducerLib::readByElement('amap\\Subscription', POST('id', '?int'))
			: new \amap\Subscription();

		if($eSubscription->notEmpty()) {
			return $eSubscription;
		}

		$eSubscriptionRequest = \amap\ProducerLib::readByElement('amap\\SubscriptionRequest', POST('request', '?int'), fn() => \amap\SubscriptionRequestLib::getById(POST('request', '?int'), \amap\SubscriptionRequest::getSelection()));

		if(
			$eSubscriptionRequest->notEmpty() and
			$eSubscriptionRequest['type'] === \amap\SubscriptionRequest::CHANGE and
			$eSubscriptionRequest['status'] === \amap\SubscriptionRequest::WITHDRAWN and
			// Un accord retiré garde la date de sa réponse, une demande retirée par l'adhérent n'en a pas.
			$eSubscriptionRequest['answeredAt'] !== NULL and
			$eSubscriptionRequest['subscriptionNew']->empty() and
			$eSubscriptionRequest['subscription']->canFollow()
		) {

			$fw = new \FailWatch();

			\amap\SubscriptionRequest::fail('removed');

			$fw->validate();

		}

		return $eSubscription;

	})
	->write('doSign', function($data) use ($getUrlByOrigin, $readCustomerSign) {

		// Un second onglet resté ouvert sur une souscription signée ailleurs reçoit la raison.
		if($data->e['status'] !== \amap\Subscription::DRAFT) {

			$fw = new \FailWatch();

			\amap\Subscription::fail('status.signed');

			$fw->validate();

		}

		$data->e->validate('canSign', 'acceptSign');

		\amap\SubscriptionLib::sign($data->e, $_POST);

		// Sans origine postée, le geste vient d'un écran que la signature laisse ouvert : le panneau, dont
		// le rechargement rend l'écran dessous, ou la page d'invitation à re-souscrire (getRenewal()), qui
		// est la fiche elle-même. La page entière de la signature en poste une : recharger son adresse
		// rouvrirait la signature fermée.
		if(POST('origin') === '') {
			throw new ReloadAction('amap', 'Subscription::signed');
		}

		throw new RedirectAction($getUrlByOrigin(POST('origin'), $data->e, $readCustomerSign($data->e, POST('customer', 'int')), 'amap\Subscription::signed'));

	}, validate: ['canFollow']);

/**
 * Le document d'engagement (G3, morceau 2), fabriqué comme les relevés de prix
 * (`quotation/page/pdf.p.php`) : la route publique fait lire à Puppeteer la route distante, qui rend
 * le HTML. Hors de la page précédente, qui prépare par `applyElement()` les listes des formulaires :
 * le document n'en lit aucune.
 */
new \amap\SubscriptionPage()
	->getElement(fn($data) => \amap\ProducerLib::readByElement('amap\\Subscription', INPUT('id', '?int'), remote: TRUE))
	->read('engagement', function($data) {

		$filename = \amap\PdfUi::getEngagementFilename($data->e);
		$content = \selling\PdfLib::build('/amap/subscription:getEngagement?id='.$data->e['id'], $filename, footer: \main\PdfUi::getPagingFooter());

		if($content === NULL) {
			throw new NotExistsAction();
		}

		throw new PdfAction($content, $filename);

	// Le document nomme l'adhérent et ce qu'il doit : il sort par le droit de sa fiche, `canFollow`,
	// des deux écrans qui y mènent, et non par `canRead`, qui l'ouvrirait à tout référent du collectif.
	}, validate: ['canFollow', 'acceptRead'], addValidate: ['acceptEngagement'])
	// Clé distante `selling`, celle que `PdfLib::build()` signe. Les chiffres et les échéances sont
	// ceux de la fiche, par la même préparation : le document ne recalcule rien de son côté.
	->remote('getEngagement', 'selling', function($data) use ($prepareFigures) {

		$prepareFigures($data, $data->e);

		// Charte éteinte, la mention de la signature reste et ne mène plus à une page fermée.
		$data->e['hasCharter'] = \amap\ConfigurationLib::readByStructure($data->e['contract']['producer']['amap'])->hasCharter();

		$data->date = \Clock::date();

		throw new ViewAction($data);

	});

/**
 * Le réglage d'un rappel depuis le pied de son e-mail (G9-31, H7), sans connexion : la porte est la
 * clé signée, confrontée à l'AMAP de l'adresse. La page n'écrit rien, seuls ses boutons postent.
 *
 * La même adresse reçoit deux clés, chacune sous son préfixe : celle d'un rappel réglé par
 * souscription (`RemindLib::getByUnsubscribeKey()`) et celle de l'e-mail de la distribution, réglé
 * par adhérent (`RemindStopLib::getByStopKey()`). Une clé n'en désigne jamais qu'un, et chaque
 * bouton n'accepte que la sienne.
 */
$startUnsubscribe = function($data, string $key) {

	$data->eStructure = \structure\StructureLib::getById(REQUEST('id'))->validate('isAmap');
	$data->key = $key;
	$data->eSubscription = \amap\RemindLib::getByUnsubscribeKey($data->eStructure, $key);
	$data->eCustomerStop = \amap\RemindStopLib::getByStopKey($data->eStructure, $key);

	// La clé tient lieu de connexion : c'est la fiche qu'elle désigne, ou celle du titulaire de sa
	// souscription, qui passe la porte des écrans de l'adhérent, et une clé qui ne désigne rien ne
	// fait passer personne.
	if($data->eCustomerStop->notEmpty()) {
		$eCustomer = $data->eCustomerStop;
	} else if($data->eSubscription->notEmpty()) {
		$eCustomer = $data->eSubscription['customer'];
	} else {
		$eCustomer = new \selling\Customer();
	}

	// L'AMAP ne s'ouvre, sans migrer, que pour la fiche que la clé désigne.
	if($eCustomer->notEmpty()) {
		\structure\StructureLib::connectDatabase($data->eStructure, migrate: FALSE);
	}

	\amap\CustomerLib::validateSpaceForCustomer($data->eStructure, $eCustomer);

	$data->stopped = ($data->eCustomerStop->notEmpty() and \amap\RemindStopLib::getByCustomer($data->eCustomerStop)->notEmpty());

};

new Page()
	->get('/amap/{id@int}/rappels/arreter', function($data) use ($startUnsubscribe) {

		$startUnsubscribe($data, GET('key'));

		throw new AmapBaseAction($data);

	})
	->post('doUnsubscribe', function($data) use ($startUnsubscribe) {

		$startUnsubscribe($data, POST('key'));

		$data->eSubscription->validate();

		\amap\RemindLib::unsubscribe($data->eSubscription);

		throw new ViewAction($data);

	})
	->post('doResubscribe', function($data) use ($startUnsubscribe) {

		$startUnsubscribe($data, POST('key'));

		$data->eSubscription->validate();

		\amap\RemindLib::resubscribe($data->eSubscription);

		throw new ViewAction($data);

	})
	->post('doStopDistribution', function($data) use ($startUnsubscribe) {

		$startUnsubscribe($data, POST('key'));

		$data->eCustomerStop->validate();

		\amap\RemindStopLib::stop($data->eCustomerStop);

		$data->stopped = TRUE;

		throw new ViewAction($data);

	})
	->post('doResumeDistribution', function($data) use ($startUnsubscribe) {

		$startUnsubscribe($data, POST('key'));

		$data->eCustomerStop->validate();

		\amap\RemindStopLib::resume($data->eCustomerStop);

		$data->stopped = FALSE;

		throw new ViewAction($data);

	});
?>
