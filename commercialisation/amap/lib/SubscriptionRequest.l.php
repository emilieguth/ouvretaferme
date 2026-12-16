<?php
namespace amap;

class SubscriptionRequestLib extends SubscriptionRequestCrud {

	/**
	 * L'adhérent ne choisit que la formule. La distribution est la prochaine de sa souscription
	 * (`prepareChange()`) et les parts sont les siennes : la planche ne lui demande ni l'une ni les
	 * autres, et la signature de la nouvelle souscription fera glisser la date si elle est passée
	 * entre-temps (arbitrage du 11/10, H3).
	 */
	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['product'];
	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return [];
	}

	/**
	 * L'arrêt ne construit que la distribution d'où il part, que l'adhérent choisit parmi celles qui
	 * peuvent encore sortir (arbitrage sur G10-11).
	 */
	public static function getPropertiesStop(): array {
		return ['distribution'];
	}

	/** Le mot que le producteur écrit en refusant, seule propriété que le refus construit. */
	public static function getPropertiesRefuse(): array {
		return ['refusedReason'];
	}

	/**
	 * Le refus que l'adhérent lit sur sa souscription (P10, G11-14) : celui d'un changement de formule
	 * ou d'un arrêt, tant qu'il reste la dernière demande posée sur elle. La demande suivante, quelle
	 * que soit sa réponse, le remplace. Une annulation vient du bureau qui a retiré l'adhérent, pas de
	 * lui : son refus ne se lit pas ici, mais sur la fiche du bureau et du producteur
	 * (`getRefusedCancelBySubscription()`).
	 */
	public static function getRefusedLastBySubscription(Subscription $eSubscription): SubscriptionRequest {

		$eSubscriptionRequest = SubscriptionRequest::model()
			->select(['id', 'type', 'status', 'refusedReason', 'answeredAt', 'product' => ['name']])
			->whereSubscription($eSubscription)
			->sort(['id' => SORT_DESC])
			->get();

		if(
			$eSubscriptionRequest->empty() or
			$eSubscriptionRequest['status'] !== SubscriptionRequest::REFUSED or
			$eSubscriptionRequest['type'] === SubscriptionRequest::CANCEL
		) {
			return new SubscriptionRequest();
		}

		return $eSubscriptionRequest;

	}

	/**
	 * L'annulation que le producteur a refusée sur cette souscription, vide sinon : la fiche la dit des
	 * deux côtés, comme un constat. Le refus clôt la demande (décidé le 2026-12-04) : la
	 * souscription continue et le bureau n'a rien à régler. C'est la dernière annulation posée sur la
	 * souscription, une annulation demandée de nouveau après une réintégration remplaçant la précédente.
	 * Elle ne se dit plus une fois la souscription résiliée, ni pour un adhérent réintégré, qui n'est
	 * plus sorti de l'AMAP.
	 */
	public static function getRefusedCancelBySubscription(Subscription $eSubscription): SubscriptionRequest {

		$eSubscriptionRequest = SubscriptionRequest::model()
			->select(SubscriptionRequest::getSelection())
			->whereSubscription($eSubscription)
			->whereType(SubscriptionRequest::CANCEL)
			->sort(['id' => SORT_DESC])
			->get();

		if(
			$eSubscriptionRequest->empty() or
			$eSubscriptionRequest['status'] !== SubscriptionRequest::REFUSED or
			$eSubscriptionRequest['subscription']['status'] !== Subscription::SIGNED or
			$eSubscriptionRequest['subscription']['customer']['status'] !== \selling\Customer::INACTIVE
		) {
			return new SubscriptionRequest();
		}

		return $eSubscriptionRequest;

	}

	/**
	 * La demande de changement de formule qui naît sur cette souscription, garnie de ce que la porte
	 * (`SubscriptionRequest::acceptCreate()`) et le panneau lisent.
	 *
	 * La fiche de l'adhérent passe les dates qu'elle vient de lire pour elle-même (`$prepareFigures`,
	 * `page/subscription.p.php`), déjà passées par `SubscriptionDistributionLib::fillInContract()`. Une
	 * liste vide veut dire « non fournie » : une souscription signée porte toujours ses dates.
	 */
	public static function getNewChange(Subscription $eSubscription, \Collection $cSubscriptionDistribution = new \Collection()): SubscriptionRequest {

		$e = new SubscriptionRequest([
			'subscription' => $eSubscription,
			'type' => SubscriptionRequest::CHANGE
		]);

		self::prepareChange($e, $cSubscriptionDistribution);

		return $e;

	}

	/**
	 * La demande d'arrêt qui naît sur cette souscription, garnie comme un changement de formule
	 * (`prepareChange()`) : la porte (`SubscriptionRequest::acceptStop()`), les distributions d'où
	 * l'arrêt peut partir (`cDistributionOpen`) et ce qu'il retire à la saison (`prepareCancel()`).
	 *
	 * `$distribution` est l'identifiant de la distribution que le panneau montre choisie. Sans lui, ou
	 * sorti de la liste, c'est la première ouverte (`getDistributionFrom()`).
	 */
	public static function getNewStop(Subscription $eSubscription, ?int $distribution = NULL, \Collection $cSubscriptionDistribution = new \Collection()): SubscriptionRequest {

		$e = new SubscriptionRequest([
			'subscription' => $eSubscription,
			'type' => SubscriptionRequest::STOP,
			'distribution' => ($distribution === NULL) ? new Distribution() : new Distribution(['id' => $distribution])
		]);

		self::prepareChange($e, $cSubscriptionDistribution);

		// Le panneau ne parle de la cagnotte qu'à celui qui règle par elle.
		$e['wallet'] = (SubscriptionLib::getPaymentMode($eSubscription)[0] === Contract::WALLET);

		return $e;

	}

	/**
	 * L'arrêt que la fiche de l'adhérent propose à côté du changement de formule, sur la préparation de
	 * ce dernier : sans date choisie, `prepareLoaded()` pose la même chose pour les deux demandes, et la
	 * souscription ne se prépare qu'une fois par fiche. La roue n'en lit que la porte
	 * (`SubscriptionRequest::acceptStop()`) et la fiche la demande en attente ; les chiffres du panneau
	 * se lisent à son ouverture (`getNewStop()`).
	 */
	public static function getNewStopByChange(SubscriptionRequest $eSubscriptionRequestChange): SubscriptionRequest {

		return new SubscriptionRequest([
			'type' => SubscriptionRequest::STOP,
			'distribution' => new Distribution()
		] + $eSubscriptionRequestChange->getArrayCopy());

	}

	/**
	 * La demande en attente sur cette souscription, vide quand aucune n'attend. Une au plus : la porte
	 * de la création refuse la seconde.
	 */
	public static function getWaitingBySubscription(Subscription $eSubscription): SubscriptionRequest {

		return SubscriptionRequest::model()
			->select(SubscriptionRequest::getSelection())
			->whereSubscription($eSubscription)
			->whereStatus(SubscriptionRequest::WAITING)
			->get();

	}

	/**
	 * L'annulation du bureau ou l'arrêt de l'adhérent qui attend le producteur sur chacune de ces
	 * souscriptions, en `eSubscriptionRequestCancelWaiting`, vide quand aucun n'attend : l'état de la souscription le dit
	 * à la place de « Signée » tant que le producteur n'a pas répondu (`SubscriptionUi::getStatusBadge()`).
	 * Une lecture pour toute la collection, qui ne rend une ligne que pour les souscriptions concernées.
	 *
	 * Un arrêt sans effet n'attend personne (`SubscriptionRequest::acceptWait()`) :
	 * il va en `eSubscriptionRequestStopIdle`, pour la phrase que la fiche en dit, et l'état reste
	 * celui de la souscription. Les arrêts trouvés se jugent tous à la fois
	 * (`fillStopsDistributionFirst()`) : dès qu'un arrêt attend, la liste coûte une quinzaine de
	 * lectures de plus, les distributions de leurs souscriptions puis les engagements de leurs
	 * producteurs sur les dates à venir, et ce nombre ne dépend pas de celui des arrêts.
	 */
	public static function fillCancelWaitingBySubscriptions(\Collection $cSubscription): void {

		foreach($cSubscription as $eSubscription) {
			$eSubscription['eSubscriptionRequestCancelWaiting'] = new SubscriptionRequest();
			$eSubscription['eSubscriptionRequestStopIdle'] = new SubscriptionRequest();
		}

		if($cSubscription->empty()) {
			return;
		}

		$properties = self::getSelectionWaiting();
		$properties[] = 'createdAt';
		$properties['subscription']['contract']['producer'] = ['producer' => ['name']];

		$cSubscriptionRequest = SubscriptionRequest::model()
			->select($properties)
			->whereSubscription('IN', $cSubscription)
			->whereType('IN', [SubscriptionRequest::CANCEL, SubscriptionRequest::STOP])
			->whereStatus(SubscriptionRequest::WAITING)
			->getCollection();

		self::fillStopsDistributionFirst($cSubscriptionRequest);

		foreach($cSubscriptionRequest as $eSubscriptionRequest) {

			$eSubscription = $cSubscription[$eSubscriptionRequest['subscription']['id']];

			if($eSubscriptionRequest->acceptWait()) {
				$eSubscription['eSubscriptionRequestCancelWaiting'] = $eSubscriptionRequest;
			} else {
				$eSubscription['eSubscriptionRequestStopIdle'] = $eSubscriptionRequest;
			}

		}

	}

	/**
	 * Ce qu'une liste lit d'une demande en attente pour savoir si elle attend encore
	 * (`fillStopsDistributionFirst()`) : la date que l'adhérent a choisie, et de son contrat ce qui
	 * décide de l'instant où naît chaque vente (`getOpen()`). La phrase d'un arrêt sans effet y ajoute le
	 * terme de la souscription (`SubscriptionRequestUi::getStopIdle()`). Le producteur du contrat
	 * s'y ajoute chez l'appelant, sous la forme qu'il lit : la phrase d'un arrêt sans effet le nomme, un
	 * compteur n'en veut que l'identifiant.
	 */
	private static function getSelectionWaiting(): array {

		return [
			'id', 'type',
			'distribution' => ['shopDate' => ['deliveryDate']],
			'subscription' => [
				'endAt', 'paymentMode', 'invoicing',
				'contract' => ['profile', 'absence', 'absenceDelay', 'saleDelay', 'orderDelay', 'paymentMode', 'invoicing']
			]
		];

	}

	/**
	 * La distribution d'où chaque arrêt de ces demandes en attente partirait à l'accord, en
	 * `eDistributionFirst`, vide quand il n'en a plus, et vide aussi sur les autres demandes, qui
	 * attendent toujours : c'est ce que lit `SubscriptionRequest::acceptWait()`, pour une liste qui ne
	 * tient que des lignes (`getSelectionWaiting()`) et doit savoir lesquelles attendent encore. La
	 * règle tient aux distributions encore ouvertes de chaque souscription, que la base ne sait pas
	 * dire : elles dépendent de l'instant où naît chaque vente (`getOpen()`).
	 *
	 * Tous les arrêts se jugent à la fois, en un nombre de requêtes qui ne dépend pas du leur, comme un
	 * retrait prépare ses annulations (`SubscriptionLib::prepareLeave()`) : un arrêt sans effet
	 * reste en attente en base, et les listes le relisent à chaque affichage. Les montants ne se
	 * préparent pas ici, la fiche et le panneau les lisent pour leur seule demande
	 * (`prepareChange()`). Aucune lecture quand aucun arrêt n'attend.
	 */
	private static function fillStopsDistributionFirst(\Collection $cSubscriptionRequest): void {

		// Une souscription ne porte qu'une demande en attente : chaque arrêt a la sienne.
		$cSubscription = new \Collection();

		foreach($cSubscriptionRequest as $eSubscriptionRequest) {

			$eSubscriptionRequest['eDistributionFirst'] = new Distribution();

			if($eSubscriptionRequest['type'] === SubscriptionRequest::STOP) {
				$cSubscription[$eSubscriptionRequest['subscription']['id']] = $eSubscriptionRequest['subscription'];
			}

		}

		if($cSubscription->empty()) {
			return;
		}

		$ccSubscriptionDistribution = SubscriptionDistributionLib::getBySubscriptions($cSubscription);
		SubscriptionDistributionLib::fillInContractBySubscriptions($cSubscription, $ccSubscriptionDistribution);

		$today = \Clock::date();

		$cProducer = new \Collection();
		$cDistributionAhead = new \Collection();
		$ccDistribution = [];

		foreach($cSubscription as $subscriptionId => $eSubscription) {

			$eProducer = $eSubscription['contract']['producer'];
			$cProducer[$eProducer['id']] = $eProducer;

			$ccDistribution[$subscriptionId] = new \Collection();

			foreach($ccSubscriptionDistribution[$subscriptionId] as $eSubscriptionDistribution) {

				if($eSubscriptionDistribution['inContract'] === FALSE) {
					continue;
				}

				$eDistribution = $eSubscriptionDistribution['distribution'];

				$ccDistribution[$subscriptionId][$eDistribution['id']] = $eDistribution;

				if($eDistribution['shopDate']['deliveryDate'] > $today) {
					$cDistributionAhead[$eDistribution['id']] = $eDistribution;
				}

			}

		}

		// Les termes posent les points sur la date de boutique de chaque distribution, et les lignes
		// d'une même date, lues par une seule requête, partagent cette date de boutique (`getSeveral()`,
		// `framework/core/Module.php`) : chaque souscription les trouve sur la sienne (`getOpen()`).
		$saleTerms = $cDistributionAhead->empty() ? [] : SubscriptionDistributionLib::getSaleTerms($cProducer, $cDistributionAhead);

		foreach($cSubscriptionRequest as $eSubscriptionRequest) {

			if($eSubscriptionRequest['type'] !== SubscriptionRequest::STOP) {
				continue;
			}

			$eSubscription = $eSubscriptionRequest['subscription'];

			$eSubscriptionRequest['eDistributionFirst'] = self::getDistributionFrom(
				$eSubscriptionRequest,
				self::getOpen($eSubscription['contract'], $ccDistribution[$eSubscription['id']], $saleTerms)
			);

		}

	}

	/**
	 * La demande acceptée dont la nouvelle souscription n'est pas encore signée, vide sinon. Tant
	 * qu'elle attend la signature, l'ancienne formule court (arbitrage du 11/10, H3) et aucune
	 * autre demande ne se pose.
	 */
	public static function getAcceptedUnsignedBySubscription(Subscription $eSubscription): SubscriptionRequest {

		$eSubscriptionRequest = self::getAcceptedLastBySubscription($eSubscription);

		return ($eSubscriptionRequest->notEmpty() and $eSubscriptionRequest['subscriptionNew']['status'] === Subscription::DRAFT)
			? $eSubscriptionRequest
			: new SubscriptionRequest();

	}

	/**
	 * Les accords dont la nouvelle souscription attend la signature, sur ces souscriptions, garnis pour
	 * la carte de l'accueil AMAP de l'adhérent comme la fiche les garnit (`prepareChange()`), indexés
	 * par la souscription qu'ils remplacent. Une lecture pour la liste, puis la préparation des seuls
	 * accords trouvés, rares.
	 */
	public static function getAcceptedUnsignedBySubscriptions(\Collection $cSubscription): \Collection {

		$cSubscriptionSigned = $cSubscription->find(fn(Subscription $eSubscription) => $eSubscription['status'] === Subscription::SIGNED);

		if($cSubscriptionSigned->empty()) {
			return new \Collection();
		}

		$cSubscriptionRequest = SubscriptionRequest::model()
			->select(['subscription', 'subscriptionNew' => ['status']])
			->whereSubscription('IN', $cSubscriptionSigned)
			->whereType(SubscriptionRequest::CHANGE)
			->whereStatus(SubscriptionRequest::ACCEPTED)
			->getCollection()
			->find(fn(SubscriptionRequest $eSubscriptionRequest) => $eSubscriptionRequest['subscriptionNew']['status'] === Subscription::DRAFT);

		$cSubscriptionRequestAccepted = new \Collection();

		foreach($cSubscriptionRequest->getColumnCollection('subscription')->getIds() as $subscriptionId) {

			$eSubscriptionRequestAccepted = self::getNewChange(SubscriptionLib::getById($subscriptionId, Subscription::getSelection()))['eSubscriptionRequestAccepted'];

			if($eSubscriptionRequestAccepted->notEmpty()) {
				$cSubscriptionRequestAccepted[$subscriptionId] = $eSubscriptionRequestAccepted;
			}

		}

		return $cSubscriptionRequestAccepted;

	}

	/**
	 * Parmi ces souscriptions, celles qu'une nouvelle formule signée remplace, en une requête pour
	 * toute la liste. Entre la signature et sa fin (`endAt`), l'ancienne court encore à côté de la
	 * nouvelle, sur le même contrat.
	 *
	 * @return int[] leurs identifiants
	 */
	public static function getSubscriptionsReplaced(\Collection $cSubscription): array {

		$cSubscriptionSigned = $cSubscription->find(fn(Subscription $eSubscription) => $eSubscription['status'] === Subscription::SIGNED);

		if($cSubscriptionSigned->empty()) {
			return [];
		}

		return SubscriptionRequest::model()
			->select(['subscription', 'subscriptionNew' => ['status']])
			->whereSubscription('IN', $cSubscriptionSigned)
			->whereType(SubscriptionRequest::CHANGE)
			->whereStatus(SubscriptionRequest::ACCEPTED)
			->getCollection()
			->find(fn(SubscriptionRequest $eSubscriptionRequest) => $eSubscriptionRequest['subscriptionNew']['status'] !== Subscription::DRAFT)
			->getColumnCollection('subscription')
			->getIds();

	}

	/**
	 * Le dernier changement de formule accepté sur cette souscription, que sa nouvelle souscription
	 * soit signée ou attende encore la signature. Seul l'accord d'un changement ouvre une nouvelle
	 * souscription (`acceptChange()`) : celui d'une annulation ou d'un arrêt résilie sans rien ouvrir
	 * (`acceptCancel()`), et ne remplace donc rien.
	 */
	private static function getAcceptedLastBySubscription(Subscription $eSubscription): SubscriptionRequest {

		return SubscriptionRequest::model()
			->select(SubscriptionRequest::getSelection())
			->whereSubscription($eSubscription)
			->whereType(SubscriptionRequest::CHANGE)
			->whereStatus(SubscriptionRequest::ACCEPTED)
			->sort(['id' => SORT_DESC])
			->get();

	}

	/**
	 * La demande acceptée dont la nouvelle souscription est signée et remplace celle-ci, vide sinon :
	 * la fiche côté producteur et collectif mène alors à la nouvelle.
	 */
	public static function getReplacedBySubscription(Subscription $eSubscription): SubscriptionRequest {

		$eSubscriptionRequest = self::getAcceptedLastBySubscription($eSubscription);

		return ($eSubscriptionRequest->notEmpty() and $eSubscriptionRequest['subscriptionNew']['status'] !== Subscription::DRAFT)
			? $eSubscriptionRequest
			: new SubscriptionRequest();

	}

	/**
	 * La demande acceptée qui a ouvert ce brouillon, vide quand il n'est né d'aucun accord. Tant
	 * qu'elle le désigne, le brouillon se signe par `sign()` et non comme une souscription ordinaire :
	 * sa signature doit clore l'ancienne, sans quoi l'adhérent serait servi deux fois sur les mêmes
	 * dates.
	 *
	 * `$properties` borne la lecture à ce que l'appelant interroge, la sélection complète relisant la
	 * souscription et le contrat.
	 */
	public static function getAcceptedByNew(Subscription $eSubscriptionNew, array $properties = []): SubscriptionRequest {

		$eSubscriptionNew->expects(['id']);

		return SubscriptionRequest::model()
			->select($properties ?: SubscriptionRequest::getSelection())
			->whereSubscriptionNew($eSubscriptionNew)
			->whereStatus(SubscriptionRequest::ACCEPTED)
			->get();

	}

	/**
	 * Parmi ces souscriptions, les brouillons nés d'un accord (`getAcceptedByNew()`), en une requête
	 * pour toute la liste.
	 *
	 * @return int[] leurs identifiants
	 */
	public static function getSubscriptionsNewAccepted(\Collection $cSubscription): array {

		$cSubscriptionDraft = $cSubscription->find(fn(Subscription $eSubscription) => $eSubscription['status'] === Subscription::DRAFT);

		if($cSubscriptionDraft->empty()) {
			return [];
		}

		return SubscriptionRequest::model()
			->whereSubscriptionNew('IN', $cSubscriptionDraft)
			->whereStatus(SubscriptionRequest::ACCEPTED)
			->getColumn('subscriptionNew')
			->getIds();

	}

	/**
	 * Les changements signés qui relient ces souscriptions à d'autres, de proche en proche : le
	 * changement accepté dont la nouvelle souscription n'est plus un brouillon, que l'une de ces
	 * souscriptions en soit l'ancienne ou la nouvelle. Une souscription remplacée peut en remplacer une autre, et le
	 * reste dû se reporte tout le long (`SubscriptionPaymentLib::getForAmounts()`). Rangés dans l'ordre
	 * où ils ont été demandés, celui où le report se propage.
	 *
	 * Deux lectures par maillon, chacune servie par son index : `(subscription, status)` et
	 * `subscriptionNew`.
	 */
	public static function getSignedBySubscriptions(\Collection $cSubscription): \Collection {

		$subscriptionRequests = [];

		$idsSeen = $cSubscription->getIds();
		$idsNext = $idsSeen;

		while($idsNext !== []) {

			$cSubscriptionRequestFound = new \Collection();

			foreach(['subscription', 'subscriptionNew'] as $property) {

				$cSubscriptionRequestFound->appendCollection(SubscriptionRequest::model()
					->select(['id', 'subscription', 'subscriptionNew' => ['status']])
					->where('m1.'.$property, 'IN', $idsNext)
					->whereType(SubscriptionRequest::CHANGE)
					->whereStatus(SubscriptionRequest::ACCEPTED)
					->getCollection(NULL, NULL, 'id'));

			}

			$idsNext = [];

			foreach($cSubscriptionRequestFound as $id => $eSubscriptionRequest) {

				if($eSubscriptionRequest['subscriptionNew']['status'] === Subscription::DRAFT) {
					continue;
				}

				$subscriptionRequests[$id] = $eSubscriptionRequest;

				foreach([$eSubscriptionRequest['subscription']['id'], $eSubscriptionRequest['subscriptionNew']['id']] as $subscriptionId) {

					if(in_array($subscriptionId, $idsSeen, TRUE) === FALSE) {
						$idsSeen[] = $subscriptionId;
						$idsNext[] = $subscriptionId;
					}

				}

			}

		}

		ksort($subscriptionRequests);

		return new \Collection($subscriptionRequests);

	}

	/**
	 * Vrai pour une souscription `m1` qu'un changement signé a remplacée : une demande acceptée la
	 * désigne, et sa nouvelle souscription n'est plus un brouillon. Elle reste signée jusqu'à la veille
	 * de la nouvelle formule (`sign()`), mais la nouvelle a pris sa place dans le contrat.
	 */
	public static function getReplacedSql(): \Sql {

		return new SubscriptionRequestModel()
			->where('s1.subscription', new \Sql('m1.id'))
			->whereStatus(SubscriptionRequest::ACCEPTED)
			->where(new SubscriptionModel()
				->where('t1.id', new \Sql('s1.subscriptionNew'))
				->whereStatus('!=', Subscription::DRAFT)
				->existsSql('t'))
			->existsSql();

	}

	/**
	 * Vrai pour une souscription `m1` née d'un changement de formule accepté, brouillon ou signée.
	 */
	public static function getReplacingSql(): \Sql {

		return new SubscriptionRequestModel()
			->where('s1.subscriptionNew', new \Sql('m1.id'))
			->whereStatus(SubscriptionRequest::ACCEPTED)
			->existsSql();

	}

	/**
	 * Une distribution sert encore la nouvelle formule tant que sa vente n'est pas née : la vente née
	 * porte déjà la formule de la souscription, et l'adhérent ne change plus ce qu'il reçoit ce jour-là
	 * (arbitrage du 11/10 sur les hypothèses de T1). L'instant est celui où la tâche crée les
	 * ventes (`SaleLib::getDueAt()`), au délai de tous les contrats du producteur sur la date
	 * (`SubscriptionDistributionLib::getSaleTerms()`), la vente les servant tous à la fois (R-29).
	 *
	 * Rend les distributions encore ouvertes, indexées par identifiant.
	 */
	private static function getOpen(Contract $eContract, \Collection $cDistribution, ?array $saleTerms): \Collection {

		$today = \Clock::date();

		$cDistributionAhead = $cDistribution->find(fn(Distribution $eDistribution) => $eDistribution['shopDate']['deliveryDate'] > $today);

		if($cDistributionAhead->empty()) {
			return new \Collection();
		}

		$terms = $saleTerms ?? SubscriptionDistributionLib::getSaleTerms(new \Collection([$eContract['producer']['id'] => $eContract['producer']]), $cDistributionAhead);

		$now = \Clock::datetime();

		return $cDistributionAhead->find(function(Distribution $eDistribution) use($eContract, $terms, $now) {

			// Une date sans engagement du producteur n'a pas de terme commun : la souscription y étant
			// engagée, c'est le cas d'une ligne que la lecture des engagements n'a pas encore vue, et le
			// délai de ce contrat est alors le seul qui la juge.
			$term = $terms[$eDistribution['id']][$eContract['producer']['id']] ?? [
				'saleDelay' => $eContract['saleDelay'],
				'deadline' => $eContract->getDeadline($eDistribution)
			];

			$dueAt = SaleLib::getDueAt($eDistribution['shopDate'], $term);

			return ($dueAt > $now);

		});

	}

	/**
	 * Ce que la porte de la demande et son panneau lisent, posé sur la demande :
	 * - `changeDeadline`, le dernier jour où le changement se demande, la date de la `changeDelay`-ième
	 *   distribution de la souscription, la première comptant pour 1, ou la dernière quand elle en a
	 *   moins ; `NULL` quand le contrat ne pose aucun délai, ce qui veut dire qu'il ne se demande pas
	 *   (arbitrage du 11/10, H2) ;
	 * - `eDistributionFirst`, la première distribution de la souscription encore ouverte, que la
	 *   nouvelle formule servirait (`getOpen()`), et `eDistributionLast`, sa dernière ; pour un arrêt,
	 *   `eDistributionFirst` est la distribution d'où il part, qui ne précède jamais celle que
	 *   l'adhérent a choisie (`getDistributionFrom()`), et `cDistributionOpen` celles entre lesquelles
	 *   il choisit ;
	 * - `eContractProductCurrent`, la formule de la souscription, et `cContractProductOffered`, les
	 *   autres formules du contrat qui ont un prix ;
	 * - `eSubscriptionRequestWaiting`, la demande déjà en attente, qui porte la distribution d'où elle
	 *   partirait à l'accord (`eDistributionFirst`), `eSubscriptionRequestStopIdle`, l'arrêt qui
	 *   n'attend plus faute de distribution à retirer (`SubscriptionRequest::acceptWait()`), l'un des
	 *   deux au plus étant posé, `eSubscriptionRequestAccepted`, le changement que
	 *   le producteur a accepté et dont la nouvelle souscription attend la signature, et
	 *   `eSubscriptionRequestReplaced`, celui dont la nouvelle souscription est signée et remplace
	 *   celle-ci (`sign()`) ;
	 * - la saison avant et après, pour chaque formule proposée (`changes`) ;
	 * - pour une annulation ou un arrêt, ce que son accord déduit (`prepareCancel()`).
	 *
	 * Les distributions comptées sont celles que la souscription garde dans le contrat
	 * (`SubscriptionDistributionLib::fillInContract()`) : une date que le collectif a annulée ou que le
	 * producteur ne tient plus ne se livre pas, elle ne compte ni dans le délai ni dans la saison.
	 *
	 * `$saleTerms` porte les termes de vente déjà lus (`SubscriptionDistributionLib::getSaleTerms()`)
	 * pour un appelant qui prépare plusieurs souscriptions du même producteur : la lecture parcourt
	 * tous ses engagements sur les dates, et ne dépend pas de la souscription. `NULL`, ils se lisent ici.
	 */
	public static function prepareChange(SubscriptionRequest $e, \Collection $cSubscriptionDistribution = new \Collection(), ?array $saleTerms = NULL): void {

		$e->expects(['type', 'subscription' => ['id', 'product', 'unitPrice', 'number', 'parts', 'paymentMode', 'invoicing', 'contract' => ['id', 'producer', 'profile', 'absence', 'absenceDelay', 'changeDelay', 'saleDelay', 'orderDelay', 'paymentMode', 'invoicing']]]);

		$eSubscription = $e['subscription'];

		if($cSubscriptionDistribution->empty()) {
			$cSubscriptionDistribution = SubscriptionDistributionLib::getBySubscription($eSubscription);
			SubscriptionDistributionLib::fillInContract($eSubscription, $cSubscriptionDistribution);
		}

		self::prepareLoaded(
			$e, $cSubscriptionDistribution, $saleTerms,
			SubscriptionLib::getProductsByContract($eSubscription['contract']),
			self::getWaitingBySubscription($eSubscription),
			self::getAcceptedLastBySubscription($eSubscription)
		);

		if($e['type'] !== SubscriptionRequest::CHANGE) {
			self::prepareCancel($e, $e['eDistributionFirst']->empty() ? [] : SubscriptionDistributionLib::prepareDeductedBySubscriptions(new \Collection([$eSubscription['id'] => $eSubscription]), new \Collection([$eSubscription['id'] => $e['eDistributionFirst']]))[$eSubscription['id']]);
		}

		if($e['eSubscriptionRequestAccepted']->notEmpty()) {
			self::prepareAccepted($e, $e['eSubscriptionRequestAccepted']);
		}

	}

	/**
	 * L'annulation que le bureau demanderait au producteur sur chacune de ces souscriptions en retirant
	 * son adhérent ou son producteur de l'AMAP (`SubscriptionLib::prepareLeave()`), garnie comme un
	 * changement de formule (`prepareChange()`) : la porte (`SubscriptionRequest::acceptCancel()`) et
	 * le panneau du retrait lisent la distribution d'où elle partirait, les demandes déjà posées et ce
	 * que son accord déduit (`prepareCancel()`). Les lignes sont celles que
	 * l'appelant a lues et passées par `SubscriptionDistributionLib::fillInContractBySubscriptions()`,
	 * par identifiant de souscription, et les termes de vente ceux de `prepareChange()`. Chaque date à
	 * venir de ces lignes porte ses points, que la lecture des termes de vente pose et que la date
	 * limite lit (`Contract::getDeadline()`).
	 *
	 * Toutes se préparent à la fois, en un nombre de requêtes qui ne dépend pas de leur nombre : un
	 * producteur porte une centaine de souscriptions, que le panneau de son retrait et son
	 * enregistrement préparent chacun.
	 *
	 * L'accord en attente de signature n'est pas préparé pour sa carte (`prepareAccepted()`) : sa
	 * présence suffit à ce que l'annulation lit, `acceptCancel()` la refusant tant qu'il attend.
	 *
	 * @param array<int, \Collection> $ccSubscriptionDistribution
	 * @return array<int, SubscriptionRequest> par identifiant de souscription
	 */
	public static function getNewCancelBySubscriptions(\Collection $cSubscription, array $ccSubscriptionDistribution, array $saleTerms): array {

		if($cSubscription->empty()) {
			return [];
		}

		$cContract = new \Collection();

		foreach($cSubscription as $eSubscription) {
			$cContract[$eSubscription['contract']['id']] = $eSubscription['contract'];
		}

		$ccContractProduct = SubscriptionLib::getProductsByContracts($cContract);

		// La souscription d'une demande est l'une de celles-ci, déjà lue en entier : la relire par la
		// sélection de la demande coûterait toutes ses sous-sélections une seconde fois.
		$properties = SubscriptionRequest::getSelection();
		$properties['subscription'] = ['status'];

		$cSubscriptionRequestWaiting = new \Collection();

		$cSubscriptionRequest = SubscriptionRequest::model()
			->select($properties)
			->whereSubscription('IN', $cSubscription)
			->whereStatus(SubscriptionRequest::WAITING)
			->getCollection();

		foreach($cSubscriptionRequest as $eSubscriptionRequest) {
			$eSubscriptionRequest['subscription'] = $cSubscription[$eSubscriptionRequest['subscription']['id']];
			$cSubscriptionRequestWaiting[$eSubscriptionRequest['subscription']['id']] = $eSubscriptionRequest;
		}

		// Rangés du plus récent au plus ancien : le premier lu pour une souscription est son dernier
		// changement accepté (`getAcceptedLastBySubscription()`).
		$cSubscriptionRequestAcceptedLast = new \Collection();

		$cSubscriptionRequest = SubscriptionRequest::model()
			->select($properties)
			->whereSubscription('IN', $cSubscription)
			->whereType(SubscriptionRequest::CHANGE)
			->whereStatus(SubscriptionRequest::ACCEPTED)
			->sort(['id' => SORT_DESC])
			->getCollection();

		foreach($cSubscriptionRequest as $eSubscriptionRequest) {

			$subscriptionId = $eSubscriptionRequest['subscription']['id'];

			if($cSubscriptionRequestAcceptedLast->offsetExists($subscriptionId) === FALSE) {
				$eSubscriptionRequest['subscription'] = $cSubscription[$subscriptionId];
				$cSubscriptionRequestAcceptedLast[$subscriptionId] = $eSubscriptionRequest;
			}

		}

		$subscriptionRequests = [];
		$cSubscriptionFrom = new \Collection();
		$cDistributionFrom = new \Collection();

		foreach($cSubscription as $subscriptionId => $eSubscription) {

			$eSubscriptionRequest = new SubscriptionRequest([
				'subscription' => $eSubscription,
				'type' => SubscriptionRequest::CANCEL
			]);

			self::prepareLoaded(
				$eSubscriptionRequest, $ccSubscriptionDistribution[$subscriptionId], $saleTerms,
				$ccContractProduct[$eSubscription['contract']['id']],
				$cSubscriptionRequestWaiting->get($subscriptionId, new SubscriptionRequest()),
				$cSubscriptionRequestAcceptedLast->get($subscriptionId, new SubscriptionRequest())
			);

			if($eSubscriptionRequest['eDistributionFirst']->notEmpty()) {
				$cSubscriptionFrom[$subscriptionId] = $eSubscription;
				$cDistributionFrom[$subscriptionId] = $eSubscriptionRequest['eDistributionFirst'];
			}

			$subscriptionRequests[$subscriptionId] = $eSubscriptionRequest;

		}

		// Une annulation sans distribution d'où partir n'a rien à déduire (`prepareCancel()`).
		$amounts = SubscriptionDistributionLib::prepareDeductedBySubscriptions($cSubscriptionFrom, $cDistributionFrom);

		foreach($subscriptionRequests as $subscriptionId => $eSubscriptionRequest) {
			self::prepareCancel($eSubscriptionRequest, $amounts[$subscriptionId] ?? []);
		}

		return $subscriptionRequests;

	}

	/**
	 * Le rang de la distribution jusqu'à laquelle le changement de formule se demande, sur une
	 * souscription qui en compte `$distributions` : le délai du contrat, ramené au nombre de ses dates,
	 * puisqu'il ne peut viser une distribution qu'elle n'a pas. Sans aucune date, le délai reste tel quel,
	 * celui que le contrat annonce. Sans délai, aucun changement ne se demande.
	 */
	public static function getChangeRank(Contract $eContract, int $distributions): ?int {

		if($eContract['changeDelay'] === NULL) {
			return NULL;
		}

		if($distributions === 0) {
			return $eContract['changeDelay'];
		}

		return min($eContract['changeDelay'], $distributions);

	}

	/**
	 * Le corps de `prepareChange()`, sur ce que l'appelant a déjà lu : les lignes de la souscription
	 * passées par `fillInContract()`, les formules de son contrat
	 * (`SubscriptionLib::getProductsByContract()`), la demande en attente et le dernier changement
	 * accepté. Un changement de formule les lit pour sa souscription, un retrait pour toutes les siennes
	 * à la fois (`getNewCancelBySubscriptions()`).
	 */
	private static function prepareLoaded(SubscriptionRequest $e, \Collection $cSubscriptionDistribution, ?array $saleTerms, \Collection $cContractProduct, SubscriptionRequest $eSubscriptionRequestWaiting, SubscriptionRequest $eSubscriptionRequestAccepted): void {

		$eSubscription = $e['subscription'];
		$eContract = $eSubscription['contract'];

		$cSubscriptionDistributionInContract = $cSubscriptionDistribution->find(fn(SubscriptionDistribution $eSubscriptionDistribution) => $eSubscriptionDistribution['inContract']);

		$deliveryDates = [];
		$cDistribution = new \Collection();

		foreach($cSubscriptionDistributionInContract as $eSubscriptionDistribution) {

			$eDistribution = $eSubscriptionDistribution['distribution'];

			$deliveryDates[] = $eDistribution['shopDate']['deliveryDate'];
			$cDistribution[$eDistribution['id']] = $eDistribution;

		}

		$cDistributionOpen = self::getOpen($eContract, $cDistribution, $saleTerms);

		$e['changeDeadline'] = ($eContract['changeDelay'] === NULL or $deliveryDates === [])
			? NULL
			: $deliveryDates[self::getChangeRank($eContract, count($deliveryDates)) - 1];

		$e['eDistributionFirst'] = self::getDistributionFrom($e, $cDistributionOpen);
		$e['eDistributionLast'] = $cDistribution->empty() ? new Distribution() : $cDistribution->last();
		$e['cDistributionOpen'] = $cDistributionOpen;

		// Une commande par date n'a pas de formule : rien n'est à écarter, et la porte la refuse.
		$e['eContractProductCurrent'] = ($eSubscription['product']->notEmpty() and $cContractProduct->offsetExists($eSubscription['product']['id']))
			? $cContractProduct[$eSubscription['product']['id']]
			: new ContractProduct();

		// Les formules que la souscription refuserait à l'accord ne s'offrent pas : sans prix
		// (`Subscription::product.priced`) ou à prix négatif (`product.negative`).
		$e['cContractProductOffered'] = $cContractProduct->find(fn(ContractProduct $eContractProduct) => (
			($eSubscription['product']->empty() or $eContractProduct['product']->is($eSubscription['product']) === FALSE) and
			$eContractProduct->isPriceZeroOrMore()
		));

		// La fiche dit de la demande en attente la date que son accord appliquerait, lue sur les mêmes
		// distributions ouvertes que lui.
		if($eSubscriptionRequestWaiting->notEmpty()) {
			$eSubscriptionRequestWaiting['eDistributionFirst'] = self::getDistributionFrom($eSubscriptionRequestWaiting, $cDistributionOpen);
		}

		// Un arrêt sans effet ne retient aucune des portes qui lisent la demande en attente : une
		// nouvelle demande se pose, et le retire en s'écrivant (`lockForRequest()`).
		$waiting = ($eSubscriptionRequestWaiting->notEmpty() and $eSubscriptionRequestWaiting->acceptWait());

		$e['eSubscriptionRequestStopIdle'] = ($eSubscriptionRequestWaiting->notEmpty() and $waiting === FALSE) ? $eSubscriptionRequestWaiting : new SubscriptionRequest();
		$e['eSubscriptionRequestWaiting'] = $waiting ? $eSubscriptionRequestWaiting : new SubscriptionRequest();

		$signed = ($eSubscriptionRequestAccepted->notEmpty() and $eSubscriptionRequestAccepted['subscriptionNew']['status'] !== Subscription::DRAFT);

		$e['eSubscriptionRequestAccepted'] = ($eSubscriptionRequestAccepted->notEmpty() and $signed === FALSE) ? $eSubscriptionRequestAccepted : new SubscriptionRequest();
		$e['eSubscriptionRequestReplaced'] = $signed ? $eSubscriptionRequestAccepted : new SubscriptionRequest();

		self::prepareChanges($e, $cSubscriptionDistributionInContract);

	}

	/**
	 * La distribution d'où part la demande, parmi celles qui sont encore ouvertes (`getOpen()`), rangées
	 * par date ; vide quand aucune ne peut plus sortir.
	 *
	 * Un changement de formule et une annulation partent de la première ouverte. Un arrêt part de la
	 * date que l'adhérent a choisie tant qu'elle est ouverte. Sortie de la liste depuis, parce que sa
	 * vente est née, que le collectif l'a annulée ou que le producteur ne la tient plus, l'arrêt posé
	 * part de la première ouverte après elle et ne recule jamais : une date antérieure lui retirerait
	 * des paniers qu'il a voulu garder (arbitrage sur G10-11, D1). Plus aucune après elle, il n'a
	 * rien à retirer et reste sans effet (`SubscriptionRequest::acceptWait()`).
	 *
	 * Le panneau prépare un arrêt qui n'est pas encore posé, avec l'identifiant que porte son adresse :
	 * sorti de la liste, il retombe sur la première ouverte, que l'adhérent lit avant d'envoyer.
	 */
	private static function getDistributionFrom(SubscriptionRequest $e, \Collection $cDistributionOpen): Distribution {

		if($cDistributionOpen->empty()) {
			return new Distribution();
		}

		if(
			$e['type'] !== SubscriptionRequest::STOP or
			$e['distribution']->empty()
		) {
			return $cDistributionOpen->first();
		}

		if($cDistributionOpen->offsetExists($e['distribution']['id'])) {
			return $cDistributionOpen[$e['distribution']['id']];
		}

		if($e->exists() === FALSE) {
			return $cDistributionOpen->first();
		}

		$dateChosen = $e['distribution']['shopDate']['deliveryDate'];

		$cDistributionAfter = $cDistributionOpen->find(fn(Distribution $eDistribution) => $eDistribution['shopDate']['deliveryDate'] > $dateChosen);

		return $cDistributionAfter->empty() ? new Distribution() : $cDistributionAfter->first();

	}

	/**
	 * Ce que l'accord d'une annulation retire à la saison, posé sur la demande pour la carte du
	 * producteur et le panneau de l'arrêt : `amountDeducted`, ce que les dates qui sortent déduisent,
	 * et `amountSeasonCanceled`, ce que la souscription doit encore une fois résiliée
	 * (`SubscriptionDistributionLib::prepareDeductedBySubscriptions()`). Rien quand aucune
	 * distribution ne peut plus sortir, l'accord le refusant alors.
	 *
	 * La saison d'avant (`amountSeasonCurrent`) se reprend ici sur les deux mêmes chiffres : celle de
	 * `prepareChanges()` se compte au prix de la formule, qu'une commande par date n'a pas, et le
	 * montant d'où part la déduction est celui que la fiche de la souscription affiche.
	 *
	 * Les montants arrivent préparés (`$amounts`) : `prepareChange()` les lit pour une demande,
	 * `getNewCancelBySubscriptions()` pour toutes les souscriptions d'un retrait à la fois.
	 */
	private static function prepareCancel(SubscriptionRequest $e, array $amounts): void {

		if($e['eDistributionFirst']->empty()) {
			return;
		}

		$e['amountDeducted'] = $amounts['deducted'];
		$e['amountSeasonCanceled'] = $amounts['due'];
		$e['amountSeasonCurrent'] = round($amounts['deducted'] + $amounts['due'], 2);

	}

	/**
	 * La demande acceptée reçoit ce que la demande neuve vient de lire sur la même souscription, puis
	 * ce que sa signature lit (`prepareSignature()`) : la carte qui mène à la signature dit les mêmes
	 * chiffres que la signature écrira, sans relire la souscription une seconde fois.
	 */
	private static function prepareAccepted(SubscriptionRequest $e, SubscriptionRequest $eSubscriptionRequestAccepted): void {

		foreach([
			'changeDeadline', 'eDistributionFirst', 'eDistributionLast', 'eContractProductCurrent', 'cContractProductOffered',
			'eSubscriptionRequestWaiting', 'eSubscriptionRequestReplaced',
			'amountSeasonCurrent', 'changes'
		] as $property) {
			$eSubscriptionRequestAccepted[$property] = $e[$property];
		}

		$eSubscriptionRequestAccepted['eSubscriptionRequestAccepted'] = new SubscriptionRequest();

		self::prepareSignature($eSubscriptionRequestAccepted);

		// La porte de la carte est celle de la fiche du brouillon et de la route : sa signature, pesée
		// pour qui lit la carte (`Subscription::assertSign()`) sur l'adhérent et le contrat du brouillon,
		// et les places que la nouvelle formule ajoute (`Subscription::acceptSignPlaces()`).
		$eSubscriptionNew = SubscriptionLib::getById($eSubscriptionRequestAccepted['subscriptionNew'], Subscription::getSelection());

		SubscriptionLib::fillPlacesForSign($eSubscriptionNew['contract'], new \Collection([$eSubscriptionNew]));

		$eSubscriptionRequestAccepted['placesFull'] = ($eSubscriptionNew->acceptSignPlaces() === FALSE);
		$eSubscriptionRequestAccepted['signable'] = (
			$eSubscriptionNew->assertSign(NULL, $eSubscriptionRequestAccepted) and
			$eSubscriptionRequestAccepted['placesFull'] === FALSE
		);

	}

	/**
	 * La saison avant et après, pour chaque formule proposée.
	 *
	 * Les distributions d'avant la première servie par la nouvelle formule restent au prix de
	 * l'ancienne, les suivantes prennent celui de la nouvelle, chacune comptée par la règle du régime
	 * d'absence (`SubscriptionLib::getBilledDistributions()`), comme la fiche compte la saison.
	 */
	private static function prepareChanges(SubscriptionRequest $e, \Collection $cSubscriptionDistributionInContract): void {

		$eSubscription = $e['subscription'];
		$eContract = $eSubscription['contract'];

		// Un panier déduit se compte sous sa clé pour qu'aucun état de l'enum ne manque au tableau, et
		// aucun régime ne le facture.
		$counts = [
			'before' => [SubscriptionDistribution::KEPT => 0, SubscriptionDistribution::ABSENT => 0, SubscriptionDistribution::DEDUCTED => 0],
			'after' => [SubscriptionDistribution::KEPT => 0, SubscriptionDistribution::ABSENT => 0, SubscriptionDistribution::DEDUCTED => 0]
		];

		$dateFirst = $e['eDistributionFirst']->empty() ? NULL : $e['eDistributionFirst']['shopDate']['deliveryDate'];

		foreach($cSubscriptionDistributionInContract as $eSubscriptionDistribution) {

			$side = ($dateFirst !== NULL and $eSubscriptionDistribution['distribution']['shopDate']['deliveryDate'] >= $dateFirst) ? 'after' : 'before';
			$counts[$side][$eSubscriptionDistribution['status']]++;

		}

		$billedBefore = SubscriptionLib::getBilledDistributions($eContract, $counts['before'][SubscriptionDistribution::KEPT], $counts['before'][SubscriptionDistribution::ABSENT]);
		$billedAfter = SubscriptionLib::getBilledDistributions($eContract, $counts['after'][SubscriptionDistribution::KEPT], $counts['after'][SubscriptionDistribution::ABSENT]);

		// Les deux formules se règlent dans le mode de la souscription, qui décide du prix d'une date
		// (`SubscriptionPaymentLib::getAmountDistributionPaid()`), comme la fiche les chiffre.
		$paymentMode = SubscriptionLib::getPaymentMode($eSubscription)[0];

		// Une commande par date n'a pas de prix de la distribution, ni de formule vers laquelle changer :
		// sa saison se reprend sur ses cases (`prepareCancel()`).
		$amountDistributionCurrent = match($eContract['profile']) {
			Contract::SEASON_BASKET => SubscriptionPaymentLib::getAmountDistributionPaid($paymentMode, $eSubscription['unitPrice'], $eSubscription['number']),
			Contract::ORDER_BY_DATE => 0.0
		};

		// Le prix de la distribution et le montant du contrat du produit actuel, que la carte repère
		// du choix redit au-dessus des autres (`SubscriptionRequestUi::getProductChoices()`).
		$e['amountDistributionCurrent'] = SubscriptionPaymentLib::getAmountPlanned($amountDistributionCurrent);
		$e['amountSeasonCurrent'] = SubscriptionPaymentLib::getAmountPlanned(SubscriptionLib::getAmountByDistributions($amountDistributionCurrent, $billedBefore + $billedAfter));

		// Ce que l'ancienne souscription reporte sur la nouvelle à la signature, au centime
		// (`SubscriptionPaymentLib::getForAmounts()`).
		$amountSeasonBefore = SubscriptionPaymentLib::getAmountPlanned(SubscriptionLib::getAmountByDistributions($amountDistributionCurrent, $billedBefore));

		// Les paniers qu'une annulation ou un arrêt partant de cette distribution retirerait : un panier
		// déjà déduit n'est plus à retirer.
		$e['basketsAfter'] = $counts['after'][SubscriptionDistribution::KEPT] + $counts['after'][SubscriptionDistribution::ABSENT];

		$e['changes'] = [];

		foreach($e['cContractProductOffered'] as $eContractProduct) {

			// La nouvelle souscription au prix de la formule, comme sa signature la chiffrera
			// (`SubscriptionLib::prepareFormula()`, puis `fillAmounts()`) : arrondi avant d'être multiplié
			// alors que la saison se règle d'un bloc, le prix de la distribution annonçait une saison qui
			// n'était pas celle des échéances.
			$amountDistribution = SubscriptionPaymentLib::getAmountDistributionPaid($paymentMode, $eContractProduct['price'], round($eSubscription['parts'] * ContractProductLib::getPartNumber($eContractProduct), 2));
			$amountSeasonAfter = SubscriptionLib::getAmountByDistributions($amountDistribution, $billedAfter);

			$amountSeason = SubscriptionPaymentLib::getAmountPlanned(SubscriptionLib::getAmountSum($amountSeasonBefore, $amountSeasonAfter));

			// `amountGap`, l'écart au contrat actuel, que la carte de la formule porte en badge.
			$e['changes'][$eContractProduct['product']['id']] = [
				'amountDistribution' => SubscriptionPaymentLib::getAmountPlanned($amountDistribution),
				'amountSeason' => $amountSeason,
				'amountGap' => round($amountSeason - $e['amountSeasonCurrent'], 2)
			];

		}

	}

	/**
	 * La demande s'écrit avec la distribution et les parts que `prepareChange()` a posées, la formule
	 * venant du `build()`.
	 *
	 * Un arrêt s'écrit avec la distribution que le `build()` a prise dans les distributions ouvertes
	 * (`distribution.open`), sans formule ni parts.
	 *
	 * Une demande au plus attend sur une souscription, sous le verrou de `lockForRequest()`.
	 */
	public static function create(SubscriptionRequest $e): void {

		$e->expects(['type', 'subscription' => ['parts'], 'eDistributionFirst', 'cDistributionOpen']);

		if($e['type'] === SubscriptionRequest::STOP) {
			$e['distribution'] = $e['cDistributionOpen'][$e['distribution']['id']];
		} else {
			$e['distribution'] = $e['eDistributionFirst'];
			$e['parts'] = $e['subscription']['parts'];
		}

		SubscriptionRequest::model()->beginTransaction();

			if(self::lockForRequest($e) === FALSE) {
				SubscriptionRequest::model()->commit();
				return;
			}

			parent::create($e);

		SubscriptionRequest::model()->commit();

		self::notifyCreated($e);

	}

	/**
	 * Une demande au plus attend sur une souscription, et aucune ne se pose tant qu'un changement
	 * accepté attend sa signature. La porte de la page l'a lu avant l'envoi, mais deux envois
	 * simultanés la passent tous les deux, une demande de l'adhérent comme l'annulation du bureau : la
	 * souscription se verrouille donc, et les demandes se relisent derrière le verrou, où le second
	 * envoi trouve celle du premier. Se joue dans la transaction de l'appelant, avant toute écriture,
	 * pour que le refus n'ait rien à défaire ; `FALSE` lui dit de s'arrêter.
	 *
	 * L'arrêt sans effet que la préparation a reconnu (`eSubscriptionRequestStopIdle`) est la
	 * seule demande en attente qui cède : il se retire ici, derrière le verrou, au moment où une autre
	 * prend sa place.
	 */
	public static function lockForRequest(SubscriptionRequest $e): bool {

		$e->expects(['subscription', 'eSubscriptionRequestStopIdle']);

		Subscription::model()
			->whereId($e['subscription']['id'])
			->getForUpdate();

		$eSubscriptionRequestWaiting = self::getWaitingBySubscription($e['subscription']);

		if($eSubscriptionRequestWaiting->notEmpty() and $eSubscriptionRequestWaiting->is($e['eSubscriptionRequestStopIdle'])) {
			self::withdraw($eSubscriptionRequestWaiting);
			$eSubscriptionRequestWaiting = new SubscriptionRequest();
		}

		if(
			$eSubscriptionRequestWaiting->notEmpty() or
			self::getAcceptedUnsignedBySubscription($e['subscription'])->notEmpty()
		) {
			SubscriptionRequest::fail('waiting');
			return FALSE;
		}

		return TRUE;

	}

	/**
	 * L'annulation s'écrit à partir de la première distribution encore ouverte (`prepareChange()`),
	 * sans formule ni parts, dans la transaction du retrait (`CustomerLib::retire()`), sous le verrou
	 * de `lockForRequest()`.
	 */
	public static function createCancel(SubscriptionRequest $e): void {

		$e->expects(['eDistributionFirst']);

		$e['distribution'] = $e['eDistributionFirst'];

		parent::create($e);

	}

	/**
	 * Les demandes en attente sur les contrats de ce producteur dans cette AMAP, la plus ancienne
	 * d'abord, chacune garnie de ce que sa carte dit (`prepareChange()`) : l'effet sur sa production et
	 * sur l'argent se recalcule au jour où il la lit, comme il se recalculera à l'accord.
	 *
	 * Une lecture par demande : elles se comptent sur les doigts d'une main par producteur, et la carte
	 * a besoin de tout ce que lit le panneau de l'adhérent.
	 *
	 * Un arrêt sans effet n'a rien à faire traiter (`SubscriptionRequest::acceptWait()`) : il
	 * quitte la liste, et la fiche de la souscription dit ce qu'il est devenu.
	 */
	public static function getWaitingByProducer(Producer $eProducer): \Collection {

		$cSubscriptionRequest = self::selectWaitingByProducers(new \Collection([$eProducer]))
			->select(SubscriptionRequest::getSelection())
			->sort(['createdAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(NULL, NULL, 'id');

		foreach($cSubscriptionRequest as $eSubscriptionRequest) {
			self::prepareChange($eSubscriptionRequest);
		}

		return $cSubscriptionRequest->find(fn(SubscriptionRequest $eSubscriptionRequest) => $eSubscriptionRequest->acceptWait());

	}

	/**
	 * Les changements de formule qui attendent les producteurs de cette AMAP, pour le bloc que son
	 * bureau lit sur son accueil, le plus ancien d'abord, garnis comme les cartes du producteur
	 * (`getWaitingByProducer()`). Un producteur retiré y reste : il peut encore refuser.
	 *
	 * Les annulations et les arrêts n'y sont pas : le bureau a posé les premières lui-même, et la fiche
	 * de la souscription dit les seconds.
	 */
	public static function getWaitingChangesByAmap(\structure\Structure $eStructureAmap): \Collection {

		$eStructureAmap->expects(['id']);

		$cSubscriptionRequest = self::selectWaitingChangesByAmap($eStructureAmap)
			->select(SubscriptionRequest::getSelection())
			->sort(['createdAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(NULL, NULL, 'id');

		foreach($cSubscriptionRequest as $eSubscriptionRequest) {
			self::prepareChange($eSubscriptionRequest);
		}

		return $cSubscriptionRequest;

	}

	private static function selectWaitingChangesByAmap(\structure\Structure $eStructureAmap): SubscriptionRequestModel {

		$eStructureAmap->expects(['id']);

		return self::selectWaitingByProducers(Producer::model()
				->select('id')
				->whereAmap($eStructureAmap)
				->getSql('u'))
			->whereType(SubscriptionRequest::CHANGE);

	}

	/**
	 * Le nombre de demandes en attente de chaque producteur, en `requestsWaiting`, pour le compteur de
	 * sa carte sur la liste de ses AMAP. Une requête pour toute la liste, qui ne rend une ligne que par
	 * demande en attente : les producteurs sans demande gardent le zéro posé avant. Le compte se fait
	 * ici et non par la base, un arrêt sans effet ne se comptant pas
	 * (`SubscriptionRequest::acceptWait()`), et les arrêts se jugent tous à la fois
	 * (`fillStopsDistributionFirst()`), par une quinzaine de lectures de plus dès qu'un arrêt attend,
	 * quel que soit leur nombre. Les trois tables sont dans la base commune.
	 */
	public static function fillWaitingByProducers(\Collection $cProducer): void {

		foreach($cProducer as $eProducer) {
			$eProducer['requestsWaiting'] = 0;
		}

		if($cProducer->empty()) {
			return;
		}

		$properties = self::getSelectionWaiting();
		$properties['subscription']['contract'][] = 'producer';
		$properties['producer'] = new \Sql('m3.producer', 'int');

		$cSubscriptionRequest = SubscriptionRequest::model()
			->select($properties)
			->join(Subscription::model(), 'm1.subscription = m2.id')
			->join(Contract::model(), 'm2.contract = m3.id')
			->where('m1.status', SubscriptionRequest::WAITING)
			->where('m3.producer', 'IN', $cProducer)
			->getCollection();

		self::fillStopsDistributionFirst($cSubscriptionRequest);

		foreach($cSubscriptionRequest as $eSubscriptionRequest) {

			if($eSubscriptionRequest->acceptWait()) {
				$cProducer[$eSubscriptionRequest['producer']]['requestsWaiting']++;
			}

		}

	}

	/**
	 * Les demandes en attente sur les souscriptions des contrats de ces producteurs. Trois tables de la
	 * base commune, `amap` n'étant pas un package de structure : la requête peut citer les deux autres.
	 * L'index `(subscription, status)` sert la demande, `(contract, status)` la souscription et
	 * `(producer, status)` le contrat.
	 *
	 * `$producers` est une collection de producteurs, ou la requête qui les lit (`getSql()`) quand
	 * l'appelant ne les tient pas : elle prend alors le troisième préfixe d'alias, `u`.
	 */
	private static function selectWaitingByProducers(\Collection|\Sql $producers): SubscriptionRequestModel {

		// Une souscription que le producteur a résiliée depuis sa fiche n'a plus rien à changer ni à
		// annuler : sa demande, que l'accord refuserait (`subscription.canceled`), quitte la carte.
		return SubscriptionRequest::model()
			->whereStatus(SubscriptionRequest::WAITING)
			->whereSubscription('IN', Subscription::model()
				->select('id')
				->whereStatus(Subscription::SIGNED)
				->whereContract('IN', Contract::model()
					->select('id')
					->whereProducer('IN', $producers)
					->getSql('t'))
				->getSql());

	}

	/**
	 * Le producteur accepte un changement de formule (`acceptChange()`), ou une annulation du bureau
	 * comme un arrêt de l'adhérent, qui résilient tous deux (`acceptCancel()`).
	 *
	 * Un arrêt sans effet ne s'accorde pas (`SubscriptionRequest::acceptWait()`) : la
	 * résiliation le refuse sous ses verrous, sur la demande qu'elle y relit (`cancelSubscription()`).
	 */
	public static function accept(SubscriptionRequest $e): void {

		$e->expects(['type']);

		match($e['type']) {
			SubscriptionRequest::CHANGE => self::acceptChange($e),
			SubscriptionRequest::CANCEL, SubscriptionRequest::STOP => self::acceptCancel($e)
		};

	}

	/**
	 * Le producteur accepte : la nouvelle souscription naît en brouillon depuis la première
	 * distribution encore ouverte, avec la formule et les parts de la demande, et la demande passe
	 * acceptée en la désignant. L'ancienne n'est pas close : elle court jusqu'à la signature de la
	 * nouvelle (arbitrage du 11/10, H3).
	 *
	 * La distribution se relit au jour de l'accord (`prepareChange()`, que la page a joué) : celle de la
	 * demande a pu fermer entre-temps, et la demande prend la date d'où la nouvelle souscription part.
	 * La formule doit être encore proposée, avec un prix.
	 *
	 * La demande se relit sous verrou en tête de la transaction (`lockForAnswer()`) : deux accords
	 * envoyés ensemble ouvriraient sinon deux brouillons.
	 */
	private static function acceptChange(SubscriptionRequest $e): void {

		$e->expects(['id', 'subscription', 'product', 'parts', 'eDistributionFirst', 'cContractProductOffered']);

		$fw = new \FailWatch();

		if($e['eDistributionFirst']->empty()) {
			SubscriptionRequest::fail('distribution.closed');
		} else if($e['cContractProductOffered']->offsetExists($e['product']['id']) === FALSE) {
			SubscriptionRequest::fail('product.withdrawn');
		}

		$fw->validate();

		$cSubscriptionDistributionFrom = SubscriptionDistributionLib::getBySubscription($e['subscription']);

		$eSubscriptionNew = SubscriptionLib::getNewForChange($e['subscription'], $e['product'], (float)$e['parts'], $e['eDistributionFirst'], $cSubscriptionDistributionFrom);

		$fw->validate();

		// Les places que la nouvelle formule ajoute se pèsent à la signature, sous le verrou du
		// contrat (`sign()`). Les peser ici aussi, sans verrou, évite d'ouvrir un brouillon que le
		// contrat ne laissera pas signer.
		$placesAdded = SubscriptionLib::getPlacesByFormula($eSubscriptionNew['cContractProduct'], $e['product'], (float)$e['parts']) - SubscriptionLib::getPlacesBySubscriptions(new \Collection([$e['subscription']]))[$e['subscription']['id']];

		if($placesAdded > 0) {

			$placesLeft = SubscriptionLib::getPlacesLeft($e['subscription']['contract'], new \Collection([$e['subscription']['customer']]));

			if($placesLeft !== NULL and $placesLeft < $placesAdded) {
				SubscriptionRequest::fail('product.full', ['placesLeft' => $placesLeft, 'placesAdded' => $placesAdded]);
			}

			$fw->validate();

		}

		SubscriptionRequest::model()->beginTransaction();

			if(self::lockForAnswer($e) === FALSE) {
				SubscriptionRequest::model()->commit();
				return;
			}

			SubscriptionLib::create($eSubscriptionNew);

			SubscriptionDistributionLib::synchronizeAbsent($eSubscriptionNew, $cSubscriptionDistributionFrom);

			$e['status'] = SubscriptionRequest::ACCEPTED;
			$e['distribution'] = $e['eDistributionFirst'];
			$e['subscriptionNew'] = $eSubscriptionNew;
			$e['answeredAt'] = \Clock::datetime();
			$e['answeredBy'] = \user\ConnectionLib::getOnline();

			self::update($e, ['status', 'distribution', 'subscriptionNew', 'answeredAt', 'answeredBy']);

		SubscriptionRequest::model()->commit();

		self::notifyAnswered($e);

	}

	/**
	 * Le producteur accepte l'annulation ou l'arrêt : la souscription est résiliée la veille de la
	 * distribution d'où la demande part (`getDistributionFrom()`), que la demande prend.
	 *
	 * La résiliation est celle de `SubscriptionLib::cancel()`, qui ne peut pas servir telle quelle :
	 * elle retire les dates d'après sa borne, alors qu'une souscription qui n'a pas commencé garde sa
	 * fin sur son début, aucune fin ne précédant un début, et perd toutes ses dates, celle du début
	 * comprise, comme dans `sign()`. Les dates sortent donc à partir de la veille de la première
	 * distribution ouverte, et non de la borne : avec leurs lignes de vente (R10), une vente qu'on ne
	 * peut plus retoucher refusant le geste avant toute écriture (R12), et avec les échéances d'après
	 * la borne.
	 *
	 * Le verrou de l'AMAP se prend le premier (`DistributionLib::lockAmap()`), puis la demande, dont
	 * le second accord d'un double clic trouve la réponse donnée (`lockForAnswer()`), puis la
	 * souscription (`cancelSubscription()`).
	 */
	private static function acceptCancel(SubscriptionRequest $e): void {

		$e->expects(['id', 'type', 'subscription' => ['id', 'startAt', 'endAt', 'contract' => ['producer' => ['amap', 'producer']]]]);

		SubscriptionRequest::model()->beginTransaction();

			DistributionLib::lockAmap($e['subscription']['contract']['producer']['amap']);

			if(
				self::lockForAnswer($e) === FALSE or
				self::cancelSubscription($e) === FALSE
			) {
				SubscriptionRequest::model()->commit();
				return;
			}

			$e['status'] = SubscriptionRequest::ACCEPTED;
			$e['answeredAt'] = \Clock::datetime();
			$e['answeredBy'] = \user\ConnectionLib::getOnline();

			$e['distribution'] = $e['eDistributionFirst'];

			self::update($e, ['status', 'distribution', 'answeredAt', 'answeredBy']);

		SubscriptionRequest::model()->commit();

		self::notifyAnswered($e);
		ContractWaitingLib::notifyPlace($e['subscription']['contract']);

	}

	/**
	 * La résiliation que l'accord du producteur écrit : la souscription est résiliée la veille de la
	 * distribution d'où la demande part (`prepareChange()`). Elle s'écrit dans la transaction de
	 * l'appelant, après le verrou de l'AMAP et celui de la demande, et rend `FALSE` sans rien écrire
	 * quand la souscription n'est plus signée.
	 *
	 * Une demande qui n'a plus de distribution à retirer est refusée : rien ne se résilie sans panier
	 * qui sorte. Pour un arrêt, c'est qu'il a perdu sa dernière distribution entre la préparation de
	 * la page et les verrous (`SubscriptionRequest::acceptWait()`).
	 *
	 * L'état de la souscription se relit sous les verrous, et non sur ce que la page a lu : le
	 * producteur peut l'avoir résiliée depuis sa fiche. Les verrous sont les premières lectures de la
	 * transaction, sans quoi la relecture verrait l'état d'avant l'attente (`getForUpdate()`).
	 */
	private static function cancelSubscription(SubscriptionRequest $e): bool {

		$eSubscription = $e['subscription'];

		$eSubscriptionLocked = Subscription::model()
			->select(['status'])
			->whereId($eSubscription['id'])
			->getForUpdate();

		if($eSubscriptionLocked['status'] !== Subscription::SIGNED) {
			SubscriptionRequest::fail('subscription.canceled');
			return FALSE;
		}

		self::prepareChange($e);

		$fw = new \FailWatch();

		if($e['eDistributionFirst']->empty()) {
			SubscriptionRequest::fail($e->acceptWait() ? 'distribution.over' : 'idle');
		}

		// Rien n'est encore écrit : la transaction de l'appelant se referme par `commit()`, `rollBack()`
		// vidant la pile entière de la connexion.
		$fw->validate(onKo: fn() => SubscriptionRequest::model()->commit());

		$endAt = new \DateTimeImmutable($e['eDistributionFirst']['shopDate']['deliveryDate'])->modify('-1 day')->format('Y-m-d');
		$started = ($eSubscription['startAt'] <= $endAt);

		// La borne passe par `build()` comme dans `SubscriptionLib::cancel()`, dont ce geste est la
		// résiliation : ses deux étapes la jugent, dans la période du contrat et pas avant le début.
		$eSubscription->build(['endAt'], ['endAt' => $started ? $endAt : $eSubscription['startAt']]);

		$cSale = SaleLib::getBySubscriptionAfter($eSubscription, $endAt);
		$cSaleBlocking = SaleLib::getBlocking($cSale);

		if($cSaleBlocking->notEmpty()) {
			Subscription::fail('endAt.sales', ['cSale' => $cSaleBlocking]);
		}

		$fw->validate(onKo: fn() => SubscriptionRequest::model()->commit());

		$eSubscription['status'] = Subscription::CANCELED;
		$eSubscription['canceledAt'] = \Clock::datetime();
		// Le producteur résilie en acceptant la demande, même quand elle vient du bureau qui retire
		// l'adhérent : la fiche ne dit « par » l'AMAP que d'un geste du bureau.
		$eSubscription['canceledBy'] = Subscription::PRODUCER;

		SubscriptionLib::update($eSubscription, ['endAt', 'status', 'canceledAt', 'canceledBy']);

		self::deleteAcceptedUnsignedBySubscription($eSubscription);

		SubscriptionDistributionLib::deleteAfterBySubscription($eSubscription, $endAt);
		SaleLib::deleteSubscriptionItems($cSale);

		SubscriptionPaymentLib::deleteAfterBySubscription($eSubscription, $endAt);

		return TRUE;

	}

	/**
	 * La demande se relit sous verrou en tête de la transaction de la réponse : deux réponses envoyées
	 * ensemble passeraient toutes les deux la porte de la page, lue avant. La seconde trouve la
	 * demande répondue, et `FALSE` dit à l'appelant de refermer sa transaction sans rien écrire.
	 */
	private static function lockForAnswer(SubscriptionRequest $e): bool {

		$eSubscriptionRequestLocked = SubscriptionRequest::model()
			->select(['status'])
			->whereId($e['id'])
			->getForUpdate();

		if($eSubscriptionRequestLocked->acceptAnswer() === FALSE) {
			SubscriptionRequest::fail('answered');
			return FALSE;
		}

		return TRUE;

	}

	/**
	 * La demande acceptée qui a ouvert ce brouillon, garnie de ce que sa signature lit et que son
	 * panneau dit (`prepareChange()`, `prepareSignature()`), vide quand le brouillon n'est né d'aucun
	 * accord.
	 */
	public static function getAcceptedForSignature(Subscription $eSubscriptionNew): SubscriptionRequest {

		$e = self::getAcceptedByNew($eSubscriptionNew);

		if($e->notEmpty()) {
			self::prepareChange($e);
			self::prepareSignature($e);
		}

		return $e;

	}

	/**
	 * Ce que la signature lit en plus du panneau de la demande : `change`, la saison de la formule
	 * acceptée (`prepareChanges()`), vide quand le contrat ne la propose plus.
	 */
	public static function prepareSignature(SubscriptionRequest $e): void {

		$e->expects(['product', 'changes', 'cContractProductOffered']);

		$e['change'] = $e['cContractProductOffered']->offsetExists($e['product']['id']) ? $e['changes'][$e['product']['id']] : [];

	}

	/**
	 * La signature de la nouvelle souscription qu'un accord a ouverte, seul chemin qui la signe
	 * (`SubscriptionLib::sign()`). Elle clôt l'ancienne au jour où la nouvelle formule commence, dans
	 * une seule transaction, sans quoi l'adhérent serait servi ou compté deux fois sur les mêmes dates.
	 *
	 * Tout ce qu'elle lit se lit sous ses verrous, sur le modèle de `cancelSubscription()` : celui de
	 * l'AMAP, que prennent la résiliation, l'annulation d'une distribution par le bureau et le report
	 * d'une livraison, puis celui du contrat. Ce sont les deux premières lectures de la transaction, et
	 * l'instantané se fige après elles, donc après tout geste qui les tenait.
	 *
	 * Une résiliation de l'ancienne posée depuis l'accord l'emporte : elle retire le brouillon
	 * (`deleteAcceptedUnsignedBySubscription()`), et une signature qui l'a attendue sous le verrou de
	 * l'AMAP relit l'ancienne résiliée (`SubscriptionRequest::acceptSignFrom()`) et est refusée sans
	 * rien écrire. La première distribution se relit au jour de la
	 * signature (`prepareChange()`) : celle de l'accord a pu fermer ou être annulée pendant que le
	 * brouillon attendait (arbitrage du 11/10, H3). La nouvelle souscription glisse à cette
	 * date, ses dates d'avant sortent, et la demande la désigne. La nouvelle prend les places de
	 * l'ancienne (`SubscriptionLib::countPlacesTaken()`), et seules celles qu'elle ajoute se pèsent,
	 * quand sa formule ou ses parts en prennent plus.
	 *
	 * L'ancienne commencée reste signée, finie la veille (`endAt`) : `SubscriptionLib::isRunning()` la
	 * range alors dans les souscriptions terminées, et ses ventes livrées restent les siennes. Une
	 * ancienne pas encore commencée est résiliée. Ses dates d'après sortent comme à la résiliation,
	 * ses ventes d'après se vident, et une vente qui ne se retouche plus refuse la signature avant
	 * toute écriture. Une absence d'après la bascule suit la nouvelle
	 * (`SubscriptionDistributionLib::synchronizeAbsent()`, rejoué ici sur l'état du jour) ; une absence
	 * d'avant, reportée après, reste sur l'ancienne, qui sert le report à son prix : sa saison a payé
	 * ce panier.
	 *
	 * Les échéances de l'ancienne sortent. La nouvelle prend la pose ordinaire, qui n'en pose aucune
	 * pour la cagnotte, et le recalcul y reporte ce que l'ancienne devait encore
	 * (`SubscriptionPaymentLib::getForAmounts()`).
	 *
	 * L'idempotence est celle de la signature ordinaire : la mise à jour ne vise que le brouillon, et
	 * un double clic n'écrit rien d'autre.
	 */
	public static function sign(SubscriptionRequest $e, Subscription $eSubscriptionNew, array $input): void {

		$e->expects(['subscription']);

		$eSubscriptionFrom = $e['subscription'];
		$eContract = $eSubscriptionFrom['contract'];

		$fw = new \FailWatch();

		$hasCharter = ConfigurationLib::readByStructure($eContract['producer']['amap'])->hasCharter();

		$eSubscriptionNew->build([
			...($eContract->hasConditions() ? ['acceptConditions'] : []),
			...($hasCharter ? ['acceptCharter'] : [])
		], $input);

		if($eContract->hasConditions() === FALSE) {
			$eSubscriptionNew['acceptConditions'] = FALSE;
		}

		if($hasCharter === FALSE) {
			$eSubscriptionNew['acceptCharter'] = FALSE;
		}

		$fw->validate();

		Subscription::model()->beginTransaction();

			// L'ancienne compte jusqu'ici et la nouvelle à partir d'ici (`getReplacedSql()`) : la
			// signature prend les places que la nouvelle formule ajoute, sous le verrou du contrat
			// comme `SubscriptionLib::sign()`, après celui de l'AMAP, et avant toute lecture non
			// verrouillante. Les places des deux se relisent sous lui, une quantité de formule fixée
			// depuis l'accord changeant ce qu'elles prennent.
			DistributionLib::lockAmap($eContract['producer']['amap']);

			$placesLeft = SubscriptionLib::getPlacesLeftForUpdate($eContract, new \Collection([$eSubscriptionNew['customer']]));

			// L'état et la fin de l'ancienne se relisent sous verrou : la résiliation les écrit sous celui
			// de l'AMAP, que cette transaction tient.
			// ⚠️ L'instantané, figé après les deux verrous, voit ce qu'ont écrit les gestes qui tiennent
			// l'AMAP, et c'est sur lui que le recalcul des échéances relit l'ancienne
			// (`SubscriptionPaymentLib::getForAmounts()`). Un règlement (`SubscriptionPaymentLib::pay()`)
			// ou une absence, qui ne la prennent pas, peuvent encore s'écrire après lui sans qu'il les voie.
			$eSubscriptionFromLocked = Subscription::model()
				->select(['status', 'endAt', 'absencesSigned', 'absencesBefore'])
				->whereId($eSubscriptionFrom)
				->getForUpdate();

			$eSubscriptionFrom['status'] = $eSubscriptionFromLocked['status'];
			$eSubscriptionFrom['endAt'] = $eSubscriptionFromLocked['endAt'];
			$eSubscriptionFrom['absencesSigned'] = $eSubscriptionFromLocked['absencesSigned'];
			$eSubscriptionFrom['absencesBefore'] = $eSubscriptionFromLocked['absencesBefore'];

			if($e->acceptSignFrom() === FALSE) {
				SubscriptionRequest::fail('subscription.canceledSince');
			}

			// Rien n'est encore écrit, comme pour `contract.signFull` : `commit()` et non `rollBack()`,
			// qui viderait la pile de l'appelant. Même forme pour chaque refus qui suit.
			$fw->validate(onKo: fn() => Subscription::model()->commit());

			self::prepareChange($e);
			self::prepareSignature($e);

			if($e['eDistributionFirst']->empty()) {
				SubscriptionRequest::fail('distribution.closed');
			} else if($e['change'] === []) {
				SubscriptionRequest::fail('product.withdrawn');
			}

			$fw->validate(onKo: fn() => Subscription::model()->commit());

			$dateFirst = $e['eDistributionFirst']['shopDate']['deliveryDate'];
			$endAt = new \DateTimeImmutable($dateFirst)->modify('-1 day')->format('Y-m-d');

			// Une ancienne souscription qui n'a pas encore commencé n'a pas de veille où s'arrêter : elle est
			// résiliée comme par `SubscriptionLib::cancel()`, la nouvelle prenant toute la saison
			// (arbitrage du 11/10). Sa fin reste sur son début, aucune fin ne précédant un début
			// (`Subscription::properties()`, `endAt.consistency`), et ses dates sortent toutes, celle du
			// début comprise, puisque la nouvelle la sert.
			$started = ($eSubscriptionFrom['startAt'] <= $endAt);
			$endAtFrom = $started ? $endAt : $eSubscriptionFrom['startAt'];

			$cSale = SaleLib::getBySubscriptionAfter($eSubscriptionFrom, $endAt);

			$cSaleBlocking = SaleLib::getBlocking($cSale);

			if($cSaleBlocking->notEmpty()) {
				Subscription::fail('endAt.sales', ['cSale' => $cSaleBlocking]);
			}

			$fw->validate(onKo: fn() => Subscription::model()->commit());

			$places = SubscriptionLib::getPlacesBySubscriptions(new \Collection([$eSubscriptionFrom, $eSubscriptionNew]));
			$placesAdded = $places[$eSubscriptionNew['id']] - $places[$eSubscriptionFrom['id']];

			if($placesLeft !== NULL and $placesAdded > 0 and $placesLeft < $placesAdded) {
				SubscriptionRequest::fail('product.full', ['placesLeft' => $placesLeft, 'placesAdded' => $placesAdded]);
			}

			$fw->validate(onKo: fn() => Subscription::model()->commit());

			$cSubscriptionDistributionFrom = SubscriptionDistributionLib::getBySubscription($eSubscriptionFrom);

			$eSubscriptionNew['status'] = Subscription::SIGNED;
			$eSubscriptionNew['signedAt'] = \Clock::datetime();
			$eSubscriptionNew['startAt'] = $dateFirst;

			SubscriptionLib::prepareAbsencesChanged($eSubscriptionNew, $eSubscriptionFrom, $cSubscriptionDistributionFrom, $dateFirst);

			$e['distribution'] = $e['eDistributionFirst'];

			$affected = SubscriptionLib::updateDraft($eSubscriptionNew, ['status', 'signedAt', 'startAt', 'absencesSigned', 'absencesBefore', 'acceptConditions', 'acceptCharter']);

			if($affected === 0) {

				Subscription::model()->commit();

				return;

			}

			self::update($e, ['distribution']);

			SubscriptionDistributionLib::deleteBeforeBySubscription($eSubscriptionNew, $dateFirst);
			SubscriptionDistributionLib::synchronizeAbsent($eSubscriptionNew, $cSubscriptionDistributionFrom);

			$eSubscriptionFrom['endAt'] = $endAtFrom;

			if($started) {
				SubscriptionLib::update($eSubscriptionFrom, ['endAt']);
			} else {
				$eSubscriptionFrom['status'] = Subscription::CANCELED;
				$eSubscriptionFrom['canceledAt'] = \Clock::datetime();
				SubscriptionLib::update($eSubscriptionFrom, ['endAt', 'status', 'canceledAt']);
			}

			SubscriptionDistributionLib::deleteAfterBySubscription($eSubscriptionFrom, $endAt);
			SaleLib::deleteSubscriptionItems($cSale);

			SubscriptionPaymentLib::moveMarkedBySubscription($eSubscriptionFrom, $eSubscriptionNew);
			SubscriptionPaymentLib::deleteUnpaidBySubscription($eSubscriptionFrom);

			SubscriptionPaymentLib::synchronizeBySubscription($eSubscriptionNew, ContractLib::getById($eContract['id'], ['id', 'startAt', 'endAt', 'paymentMode', 'paymentDates']));

			SubscriptionPaymentLib::recalculateBySubscriptions(new \Collection([$eSubscriptionFrom, $eSubscriptionNew]));

			// Une signature comme une autre (`SubscriptionLib::sign()`) : la cagnotte que l'ancienne
			// formule a déjà ouverte reste telle quelle.
			WalletLib::enableBySubscription($eSubscriptionNew);

		Subscription::model()->commit();

		SubscriptionLib::notifySigned($eSubscriptionNew);
		ContractWaitingLib::notifyPlace($eContract);

	}

	/**
	 * Le producteur refuse, avec un mot que l'adhérent lit dans l'e-mail. Rien d'autre ne change. Même
	 * verrou qu'à l'accord, qui ferait sinon passer une demande acceptée au refus.
	 *
	 * Un arrêt sans effet ne se refuse pas plus qu'il ne s'accorde
	 * (`SubscriptionRequest::acceptWait()`), sur la demande que la page a préparée (`prepareChange()`) :
	 * sa porte ne lit que la ligne, qui attend toujours. Elle se juge après le verrou : un arrêt accepté
	 * depuis l'affichage a résilié la souscription et retiré ses dates, il ne retire donc plus rien, et
	 * c'est la réponse déjà donnée que le producteur doit lire (`answered`), et non un arrêt sans effet.
	 */
	public static function refuse(SubscriptionRequest $e, array $input): void {

		$fw = new \FailWatch();

		$e->build(self::getPropertiesRefuse(), $input);

		$fw->validate();

		SubscriptionRequest::model()->beginTransaction();

			if(self::lockForAnswer($e) === FALSE) {
				SubscriptionRequest::model()->commit();
				return;
			}

			if($e->acceptWait() === FALSE) {
				SubscriptionRequest::fail('idle');
				SubscriptionRequest::model()->commit();
				return;
			}

			$e['status'] = SubscriptionRequest::REFUSED;
			$e['answeredAt'] = \Clock::datetime();
			$e['answeredBy'] = \user\ConnectionLib::getOnline();

			self::update($e, ['status', 'refusedReason', 'answeredAt', 'answeredBy']);

		SubscriptionRequest::model()->commit();

		self::notifyAnswered($e);

	}

	/**
	 * La demande telle que ses courriels la lisent : la structure productrice et l'AMAP entières, que
	 * le gabarit habille de leur bannière, et ce que la carte du producteur dit (`prepareChange()`).
	 * Une annulation écrite ne se relit pas : la souscription n'a plus les dates d'où ses chiffres se
	 * calculaient, et ses courriels ne disent que la date de la demande.
	 */
	public static function getForMail(SubscriptionRequest $e): SubscriptionRequest {

		$properties = SubscriptionRequest::getSelection();
		$properties['subscription']['contract']['producer']['producer'] = \structure\StructureElement::getSelection();
		$properties['subscription']['contract']['producer']['amap'] = \structure\StructureElement::getSelection();

		$eSubscriptionRequest = SubscriptionRequest::model()
			->select($properties)
			->whereId($e['id'])
			->get();

		// L'annulation refusée dit à l'adhérent sa dernière livraison, comme la fiche (`eDistributionLast`).
		if(
			$eSubscriptionRequest['type'] === SubscriptionRequest::CHANGE or
			$eSubscriptionRequest['status'] === SubscriptionRequest::WAITING or
			($eSubscriptionRequest['type'] === SubscriptionRequest::CANCEL and $eSubscriptionRequest['status'] === SubscriptionRequest::REFUSED)
		) {
			self::prepareChange($eSubscriptionRequest);
		}

		return $eSubscriptionRequest;

	}

	/**
	 * La demande au producteur, qui doit y répondre : elle part toujours, à l'adresse de sa structure,
	 * sans le réglage des copies de souscription (`Producer::emailSubscription`), qui n'appelle aucun
	 * geste. Rend le nombre de courriels remis, comme `SubscriptionLib::notifySigned()`.
	 */
	public static function notifyCreated(SubscriptionRequest $e): int {

		$eSubscriptionRequest = self::getForMail($e);
		$eStructureProducer = $eSubscriptionRequest['subscription']['contract']['producer']['producer'];

		if($eStructureProducer['legalEmail'] === NULL) {
			return 0;
		}

		$content = match($eSubscriptionRequest['type']) {
			SubscriptionRequest::CHANGE => MailUi::getSubscriptionRequestCreatedMail($eSubscriptionRequest),
			SubscriptionRequest::CANCEL => MailUi::getSubscriptionRequestCancelMail($eSubscriptionRequest),
			SubscriptionRequest::STOP => MailUi::getSubscriptionRequestStopMail($eSubscriptionRequest)
		};

		new \mail\SendLib()
			->setStructure($eStructureProducer)
			->setTo($eStructureProducer['legalEmail'])
			->setContent(...$content)
			->send();

		return 1;

	}

	/**
	 * L'accord ou le refus à l'adhérent titulaire, au nom du producteur et à son adresse de réponse,
	 * comme l'accusé de signature : c'est avec lui que l'adhérent s'engage. Le refus d'une annulation
	 * va à l'adhérent seul, que l'e-mail de son retrait a prévenu d'une réponse du producteur : la
	 * souscription continue, et le bureau le lit sur la fiche (décision du 05/12, refus-sans-suite-2).
	 * Celui d'un arrêt va à l'adhérent, qui l'a demandé. L'accord d'un arrêt dit la distribution d'où
	 * il vient de partir, que la demande a prise (`acceptCancel()`).
	 */
	public static function notifyAnswered(SubscriptionRequest $e): int {

		$eSubscriptionRequest = self::getForMail($e);

		$eSubscription = $eSubscriptionRequest['subscription'];
		$eStructureProducer = $eSubscription['contract']['producer']['producer'];

		if($eSubscription['customer']['email'] === NULL) {
			return 0;
		}

		$content = match($eSubscriptionRequest['type']) {
			SubscriptionRequest::CHANGE => match($eSubscriptionRequest['status']) {
				SubscriptionRequest::ACCEPTED => MailUi::getSubscriptionRequestAcceptedMail($eSubscriptionRequest),
				SubscriptionRequest::REFUSED => MailUi::getSubscriptionRequestRefusedMail($eSubscriptionRequest)
			},
			SubscriptionRequest::CANCEL => match($eSubscriptionRequest['status']) {
				SubscriptionRequest::ACCEPTED => MailUi::getSubscriptionRequestCancelAcceptedMail($eSubscriptionRequest),
				SubscriptionRequest::REFUSED => MailUi::getSubscriptionRequestCancelRefusedMail($eSubscriptionRequest)
			},
			SubscriptionRequest::STOP => match($eSubscriptionRequest['status']) {
				SubscriptionRequest::ACCEPTED => MailUi::getSubscriptionRequestStopAcceptedMail($eSubscriptionRequest),
				SubscriptionRequest::REFUSED => MailUi::getSubscriptionRequestStopRefusedMail($eSubscriptionRequest)
			}
		};

		new \mail\SendLib()
			->setStructure($eStructureProducer)
			->setCustomer($eSubscription['customerProducer'])
			->setFromName($eStructureProducer['name'])
			->setTo($eSubscription['customer']['email'])
			->setReplyTo($eStructureProducer['legalEmail'])
			->setContent(...$content)
			->send();

		return 1;

	}

	/**
	 * Les annulations qui attendent encore le producteur sur ces souscriptions se retirent, à la
	 * réintégration de leur adhérent (`CustomerLib::restore()`). Toutes viennent de son retrait, seul
	 * geste qui demande une annulation (`createCancel()`).
	 */
	public static function withdrawCancelBySubscriptions(\Collection $cSubscription): void {

		if($cSubscription->empty()) {
			return;
		}

		$cSubscriptionRequest = SubscriptionRequest::model()
			->select(['id', 'status'])
			->whereSubscription('IN', $cSubscription)
			->whereType(SubscriptionRequest::CANCEL)
			->whereStatus(SubscriptionRequest::WAITING)
			->getCollection();

		foreach($cSubscriptionRequest as $eSubscriptionRequest) {
			self::withdraw($eSubscriptionRequest);
		}

	}

	/**
	 * La résiliation d'une souscription retire le changement accepté qui attendait encore sa signature
	 * (décision du 17/11) : signé, il remplacerait une souscription qui ne court plus, et son brouillon
	 * tiendrait le contrat (`SubscriptionLib::getHeldByContracts()`), l'adhérent ne pouvant plus y
	 * souscrire de nouveau. Le brouillon part par `SubscriptionLib::delete()`, qui emporte l'accord.
	 *
	 * Se joue dans la transaction de la résiliation, après l'écriture de `CANCELED`, sous le verrou de
	 * l'AMAP qu'elle a pris en premier comme la signature (`sign()`) : les brouillons se relisent sous
	 * verrou, et une signature passée avant n'en laisse aucun.
	 */
	public static function deleteAcceptedUnsignedBySubscription(Subscription $eSubscription): void {

		$mSubscriptionRequest = new SubscriptionRequestModel()
			->select('subscriptionNew')
			->whereSubscription($eSubscription)
			->whereType(SubscriptionRequest::CHANGE)
			->whereStatus(SubscriptionRequest::ACCEPTED);

		$cSubscriptionDraft = Subscription::model()
			->select(['id'])
			->whereId('IN', $mSubscriptionRequest->getSql())
			->whereStatus(Subscription::DRAFT)
			->option('for-update')
			->getCollection();

		foreach($cSubscriptionDraft as $eSubscriptionDraft) {
			SubscriptionLib::delete($eSubscriptionDraft);
		}

	}

	/**
	 * L'accord qui a ouvert ce brouillon se retire avec lui (`SubscriptionLib::delete()`), et
	 * l'adhérent peut demander un autre changement. Retiré et non supprimé : la demande suivante
	 * remplace le dernier refus que lit l'adhérent (`getRefusedLastBySubscription()`), et un refus plus
	 * ancien redeviendrait sinon le dernier. Gardé `ACCEPTED`, l'accord désignerait une souscription
	 * qui n'existe plus, que ses lecteurs prendraient pour signée (`getReplacedBySubscription()`).
	 */
	public static function withdrawByNew(Subscription $eSubscriptionNew): void {

		$cSubscriptionRequest = SubscriptionRequest::model()
			->select(['id'])
			->whereSubscriptionNew($eSubscriptionNew)
			->getCollection();

		foreach($cSubscriptionRequest as $eSubscriptionRequest) {

			$eSubscriptionRequest['status'] = SubscriptionRequest::WITHDRAWN;
			$eSubscriptionRequest['subscriptionNew'] = new Subscription();

			self::update($eSubscriptionRequest, ['status', 'subscriptionNew']);

		}

	}

	/**
	 * L'adhérent retire sa demande tant qu'elle attend : le second clic ne touche aucune ligne.
	 */
	public static function withdraw(SubscriptionRequest $e): void {

		$e['status'] = SubscriptionRequest::WITHDRAWN;

		SubscriptionRequest::model()
			->select(['status'])
			->whereStatus(SubscriptionRequest::WAITING)
			->update($e);

	}

}
?>
