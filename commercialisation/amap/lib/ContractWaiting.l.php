<?php
namespace amap;

class ContractWaitingLib extends ContractWaitingCrud {

	/**
	 * Ce que `countByContract()` lit d'une ligne : de quoi dire si une offre court, et du contrat ce qui
	 * compte ses places. La liste des AMAP du producteur ne dit qu'un nombre, pas qui attend.
	 */
	private const COUNT_SELECTION = ['id', 'status', 'offeredUntil', 'contract' => ['name', 'producer', 'places']];

	/**
	 * Rien ne se poste : le contrat vient de la porte, l'adhérent du compte connecté, et la date
	 * d'inscription, qui fait le rang, de l'horloge.
	 */
	public static function getPropertiesCreate(?string $origin = NULL): array {
		return [];
	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return [];
	}

	/**
	 * L'inscription de cet adhérent sur ce contrat, garnie de ce que la porte
	 * (`ContractWaiting::acceptCreate()`) lit.
	 */
	public static function getNew(Contract $eContract, \selling\Customer $eCustomer): ContractWaiting {

		// L'heure de l'horloge et non le défaut du schéma : la date d'inscription fait le rang et se lit
		// sur la carte, elle se fige donc comme le reste du temps du produit.
		$e = new ContractWaiting([
			'contract' => $eContract,
			'customer' => $eCustomer,
			'listedAt' => \Clock::datetime()
		]);

		self::prepareCreate($e);

		return $e;

	}

	/**
	 * Les mêmes questions que la carte du contrat pose avant d'afficher la porte, reposées au moment de
	 * l'inscription : le contrat a pu rouvrir une place, ou fermer, depuis que la page est rendue.
	 */
	public static function prepareCreate(ContractWaiting $e): void {

		$e->expects(['contract' => ['places', 'producer' => ['amap']], 'customer']);

		$eContract = $e['contract'];
		$eStructureAmap = $eContract['producer']['amap'];

		$e['subscribable'] = SubscriptionLib::getSubscribableByAmap($eStructureAmap)->offsetExists($eContract['id']);
		$e['placesLeft'] = SubscriptionLib::getPlacesLeft($eContract);
		$e['membershipMissing'] = SubscriptionLib::isMembershipMissing($eStructureAmap, $e['customer']);
		// Une résiliée qui court encore ne tient pas de place (`SubscriptionLib::getPlacesLeft()`) :
		// l'adhérent peut attendre celle qu'il a rendue, comme sa carte le lui propose.
		$e['subscribed'] = SubscriptionLib::getByAmapAndCustomer($eStructureAmap, $e['customer'])
			->find(fn(Subscription $eSubscription) => (
				$eSubscription['contract']->is($eContract) and
				$eSubscription['status'] !== Subscription::CANCELED and
				SubscriptionLib::isRunning($eSubscription)
			))
			->notEmpty();
		$e['eContractWaitingActive'] = self::getActiveByContractAndCustomer($eContract, $e['customer']);

	}

	/**
	 * L'inscription, refusée quand l'adhérent attend déjà sur ce contrat.
	 *
	 * ⚠️ La ligne active se relit ici, derrière le verrou de la ligne du contrat, qui sérialise ses
	 * inscriptions : `acceptCreate()` l'a lue avant l'écriture et hors transaction, donc deux envois
	 * simultanés la trouvaient vide tous les deux. Aucun `UNIQUE` ne peut trancher à sa place, la table
	 * gardant plusieurs lignes par client et par contrat pour l'historique.
	 *
	 * ⚠️ Le verrou ne vaut que s'il est la première lecture de la transaction : InnoDB fige l'instantané
	 * à la première lecture, et une relecture derrière le verrou d'une transaction qui a déjà lu ne
	 * voit pas l'inscription que l'autre vient de valider. Ne pas appeler dans une transaction déjà
	 * ouverte.
	 */
	public static function create(ContractWaiting $e): void {

		$e->expects(['contract', 'customer']);

		ContractWaiting::model()->beginTransaction();

			Contract::model()
				->whereId($e['contract'])
				->getForUpdate();

			// Pas de `return` avant le `commit()` : il laisserait le compteur de transactions à 1 et le
			// COMMIT ne partirait jamais.
			if(self::getActiveByContractAndCustomer($e['contract'], $e['customer'])->notEmpty()) {
				ContractWaiting::fail('customer.duplicate');
			} else {
				parent::create($e);
			}

		ContractWaiting::model()->commit();

	}

	/**
	 * Les lignes qu'une demande d'adhésion acceptée fait naître, une par contrat demandé que la porte
	 * ouvrirait encore à l'adhérent qui vient d'entrer : le rang se prend à l'accord du bureau, et
	 * non à la demande, qui a pu attendre des semaines sans que personne ne l'ait jugée.
	 *
	 * Un contrat qui a rouvert une place depuis la demande n'a plus de liste à tenir, et l'adhérent le
	 * souscrit : il est écarté comme la carte de l'adhérent l'écarterait, par `acceptCreate()`.
	 *
	 * À appeler dans la transaction de l'acceptation, après l'adhésion : sans elle, la porte refuse
	 * tout (`membershipMissing`). Cette transaction a pris le verrou des contrats demandés en
	 * première instruction (`MembershipRequestLib::accept()`), donc la ligne active que la porte relit
	 * est celle d'après toute inscription concurrente.
	 */
	public static function createByMembershipRequest(MembershipRequest $eMembershipRequest, \selling\Customer $eCustomer): void {

		foreach(self::getFullByMembershipRequest($eMembershipRequest) as $eContract) {

			$e = self::getNew($eContract, $eCustomer);

			if($e->acceptCreate() === FALSE) {
				continue;
			}

			$e['membershipRequest'] = $eMembershipRequest;

			// `parent::create()` et non `self::create()` : la porte vient de relire la ligne active sous
			// le verrou que l'acceptation tient, et le refus `customer.duplicate` de `self::create()`
			// ferait échouer l'acceptation entière, adhésion comprise, pour un contrat où le foyer
			// attend déjà.
			parent::create($e);

		}

	}

	/** Les contrats qu'une demande d'adhésion a demandés et qui sont encore complets. */
	public static function getFullByMembershipRequest(MembershipRequest $eMembershipRequest): \Collection {

		$eMembershipRequest->expects(['amap', 'contracts']);

		if($eMembershipRequest['contracts'] === NULL) {
			return new \Collection();
		}

		return self::getFullByAmap($eMembershipRequest['amap'])->find(fn(Contract $eContract) => in_array($eContract['id'], $eMembershipRequest['contracts'], TRUE));

	}

	/**
	 * Les contrats d'un collectif qui se souscrivent aujourd'hui mais n'ont plus de place : ceux dont
	 * le formulaire d'adhésion propose la liste d'attente, et ceux où l'acceptation l'inscrit.
	 */
	public static function getFullByAmap(\structure\Structure $eStructureAmap): \Collection {

		$eStructureAmap->expects(['id']);

		$cContract = SubscriptionLib::getSubscribableByAmap($eStructureAmap);

		SubscriptionLib::fillPlacesLeft($cContract);

		return $cContract->find(fn(Contract $eContract) => ($eContract['placesLeft'] !== NULL and $eContract['placesLeft'] <= 0));

	}

	/** La ligne de cet adhérent encore dans la liste de ce contrat, vide s'il n'y est pas. */
	public static function getActiveByContractAndCustomer(Contract $eContract, \selling\Customer $eCustomer): ContractWaiting {

		return self::applyActive(ContractWaiting::model())
			->select(ContractWaiting::getSelection())
			->whereContract($eContract)
			->whereCustomer($eCustomer)
			->get();

	}

	/** La liste d'un contrat, dans l'ordre de passage, chaque ligne avec son rang. */
	public static function getActiveByContract(Contract $eContract): \Collection {

		$cContractWaiting = self::applyActive(ContractWaiting::model())
			->select(ContractWaiting::getSelection())
			->whereContract($eContract)
			->sort(['listedAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(NULL, NULL, 'id');

		$rank = 0;

		foreach($cContractWaiting as $eContractWaiting) {
			$eContractWaiting['rank'] = ++$rank;
		}

		return $cContractWaiting;

	}

	/**
	 * Les listes des contrats ouverts de cette AMAP, dans l'ordre de passage, pour l'accueil du bureau.
	 * Les contrats se lisent par ceux des producteurs rattachés, sur les index `(amap, producer)` et
	 * `(producer, status)`.
	 */
	public static function getActiveByAmap(\structure\Structure $eStructureAmap): \Collection {

		$eStructureAmap->expects(['id']);

		return self::applyActive(ContractWaiting::model())
			->select(ContractWaiting::getSelection())
			->whereContract('IN', new ContractModel()
				->select('id')
				->whereStatus(Contract::OPEN)
				->whereProducer('IN', new ProducerModel()
					->select('id')
					->whereAmap($eStructureAmap)
					->getSql('t'))
				->getSql())
			->sort(['listedAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(NULL, NULL, 'id');

	}

	/**
	 * Les mêmes listes, bornées aux contrats ouverts de ces producteurs : leur accueil d'AMAP et la
	 * liste de leurs AMAP n'en lisent pas d'autres. `$properties` restreint la sélection, vide la
	 * sélection entière.
	 */
	public static function getActiveByProducers(\Collection $cProducer, array $properties = []): \Collection {

		if($cProducer->empty()) {
			return new \Collection();
		}

		return self::applyActive(ContractWaiting::model())
			->select($properties ?: ContractWaiting::getSelection())
			->whereContract('IN', new ContractModel()
				->select('id')
				->whereStatus(Contract::OPEN)
				->whereProducer('IN', $cProducer)
				->getSql())
			->sort(['listedAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(NULL, NULL, 'id');

	}

	/**
	 * Les contrats de ces listes qui ont une place libre, ou une place proposée qui attend sa réponse :
	 * une ligne par contrat, dans l'ordre de passage des listes. Le bureau les lit sur son tableau de
	 * bord (`DashboardLib`), le producteur celles qui sont à proposer sur son accueil d'AMAP
	 * (`getPlacesToOffer()`).
	 *
	 * Une place libérée se calcule et ne s'enregistre pas : places du contrat moins les souscriptions
	 * et les offres en cours (`SubscriptionLib::getPlacesLeft()`). Elle ne dépend donc pas du geste qui
	 * l'a libérée, annulation ou retrait. Un contrat sans liste ne se montre pas : toutes ses places
	 * libres le seraient, celles qui ne se sont jamais prises comme les autres.
	 *
	 * `listed` compte ceux qui attendent sans offre, à qui la place peut se proposer. Une offre en
	 * cours se dit avec son échéance, et la ligne reste tant qu'elle court. `distributions` compte les
	 * distributions qui restent au contrat : c'est ce que vaut la place.
	 *
	 * `placeFreeFrom` dit, quand une résiliée garde encore la place, la date où elle se libère, et
	 * `distributions` se compte alors à partir d'elle. Les places proposées comptent avec les libres
	 * (`SubscriptionLib::getPlaceFreeFrom()` avec ceux à qui elles reviennent) : la carte d'une place
	 * proposée a sa date comme celle d'une place libre.
	 */
	public static function getPlaces(\Collection $cContractWaiting): array {

		$contracts = self::countByContract($cContractWaiting);

		$offers = [];
		$customersOffered = [];

		foreach($contracts as $contract) {
			$offers[$contract['id']] = [];
			$customersOffered[$contract['id']] = new \Collection();
		}

		foreach($cContractWaiting as $eContractWaiting) {

			if($eContractWaiting->isOfferRunning()) {

				$contractId = $eContractWaiting['contract']['id'];

				$offers[$contractId][] = [
					'name' => $eContractWaiting['customer']->getName(),
					'offeredUntil' => $eContractWaiting['offeredUntil']
				];

				$customersOffered[$contractId][$eContractWaiting['customer']['id']] = $eContractWaiting['customer'];

			}

		}

		$cContract = new \Collection();

		foreach($contracts as $contract) {
			$contract['eContract']['placeFreeFrom'] = SubscriptionLib::getPlaceFreeFrom($contract['eContract'], $customersOffered[$contract['id']]);
			$cContract[$contract['id']] = $contract['eContract'];
		}

		ContractLib::fillDistributionsUpcoming($cContract);

		$contractsShown = [];

		foreach($contracts as $contract) {

			if($contract['placesLeft'] > 0 or $contract['offered'] > 0) {

				$contractsShown[] = [
					'id' => $contract['id'],
					'name' => $contract['name'],
					'producer' => $contract['producer'],
					'placesLeft' => $contract['placesLeft'],
					'listed' => $contract['listed'],
					'offers' => $offers[$contract['id']],
					'placeFreeFrom' => $contract['eContract']['placeFreeFrom'],
					'distributions' => $contract['eContract']['distributionsUpcoming']
				];

			}

		}

		return $contractsShown;

	}

	/**
	 * Le socle de `getPlaces()`, ce qui se compte sans dater ni nommer : par contrat de ces listes,
	 * dans leur ordre de passage, ses places libres (`placesLeft`), ceux qui attendent sans offre
	 * (`listed`) et les offres en cours (`offered`). Il ne lit de chaque ligne que son statut, son
	 * échéance et son contrat (`COUNT_SELECTION`), et `eContract` sert à `getPlaces()` pour dater la place.
	 */
	private static function countByContract(\Collection $cContractWaiting): array {

		$contracts = [];

		foreach($cContractWaiting as $eContractWaiting) {

			$eContract = $eContractWaiting['contract'];

			$contracts[$eContract['id']] ??= [
				'id' => $eContract['id'],
				'name' => $eContract['name'],
				'producer' => $eContract['producer']['id'],
				'placesLeft' => 0,
				'listed' => 0,
				'offered' => 0,
				'eContract' => $eContract
			];

			if($eContractWaiting->isOfferRunning()) {
				$contracts[$eContract['id']]['offered']++;
			} else {
				$contracts[$eContract['id']]['listed']++;
			}

		}

		foreach($contracts as $contractId => $contract) {
			$contracts[$contractId]['placesLeft'] = SubscriptionLib::getPlacesLeft($contract['eContract']);
		}

		return $contracts;

	}

	/**
	 * Les places que ce producteur peut proposer tout de suite : une place libre sur un contrat où
	 * quelqu'un attend sans offre. Chaque ligne de `getPlaces()` prend `offerable`, les places que la
	 * liste peut prendre, jamais plus qu'il n'y a de personnes pour les recevoir. Une place proposée
	 * attend la réponse de l'adhérent, pas celle du producteur.
	 */
	public static function getPlacesToOffer(Producer $eProducer): array {

		$contracts = self::getPlaces(self::getActiveByProducers(new \Collection([$eProducer['id'] => $eProducer])));

		return self::filterOfferable($contracts);

	}

	/**
	 * Le compte de `getPlacesToOffer()` sur chacun de ces rattachements, dans `placesToOffer`, pour la
	 * carte de la liste des AMAP. La carte ne dit qu'un nombre : il se lit sur `countByContract()`, sans
	 * dater les places, une lecture des listes pour toutes les AMAP du producteur puis une lecture des
	 * places par contrat qui a une liste.
	 */
	public static function fillPlacesToOfferByProducers(\Collection $cProducer): void {

		foreach($cProducer as $eProducer) {
			$eProducer['placesToOffer'] = 0;
		}

		foreach(self::filterOfferable(self::countByContract(self::getActiveByProducers($cProducer, self::COUNT_SELECTION))) as $contract) {
			$cProducer[$contract['producer']]['placesToOffer'] += $contract['offerable'];
		}

	}

	/** Les lignes de `getPlaces()` qui ont une place à proposer, chacune avec `offerable`. */
	private static function filterOfferable(array $contracts): array {

		$contractsOfferable = [];

		foreach($contracts as $contract) {

			// Un contrat sans limite de places (`NULL`) n'a pas de place à libérer : on y souscrit.
			$contract['offerable'] = ($contract['placesLeft'] === NULL) ? 0 : min($contract['placesLeft'], $contract['listed']);

			if($contract['offerable'] > 0) {
				$contractsOfferable[] = $contract;
			}

		}

		return $contractsOfferable;

	}

	public static function countActiveByContract(Contract $eContract): int {

		return self::applyActive(ContractWaiting::model())
			->whereContract($eContract)
			->count();

	}

	/**
	 * Les places que retiennent les offres en cours sur ce contrat (H6), sauf celles faites à ces
	 * clients-là : une place proposée à quelqu'un est prise pour les autres, libre pour lui.
	 */
	public static function countOffersByContract(Contract $eContract, \Collection $cCustomerHolder = new \Collection()): int {

		return ContractWaiting::whereOfferRunning(ContractWaiting::model())
			->whereContract($eContract)
			->whereCustomer('NOT IN', $cCustomerHolder, if: $cCustomerHolder->notEmpty())
			->count();

	}

	/**
	 * Les places proposées sur ce contrat qui reviennent à chacun de ces clients, indexées par client.
	 * Elles manquent aux autres et pas à lui (`countOffersByContract()`), et c'est ce que
	 * `SubscriptionLib::fillPlacesForSign()` rend à chaque brouillon d'une liste.
	 *
	 * @return array<int, int>
	 */
	public static function countOffersByCustomers(Contract $eContract, \Collection $cCustomer): array {

		if($cCustomer->empty()) {
			return [];
		}

		return ContractWaiting::whereOfferRunning(ContractWaiting::model())
			->select([
				'customer',
				'offers' => new \Sql('COUNT(*)', 'int')
			])
			->whereContract($eContract)
			->whereCustomer('IN', $cCustomer)
			->group('customer')
			->getCollection(NULL, NULL, 'customer')
			->makeArray(fn(ContractWaiting $eContractWaiting) => $eContractWaiting['offers'], TRUE);

	}

	/**
	 * Les listes où attend cet adhérent, chaque ligne avec son rang. Le client est celui d'un seul
	 * collectif, ce qui borne la lecture à ses contrats sans passer par eux.
	 */
	public static function getActiveByCustomer(\selling\Customer $eCustomer): \Collection {

		$cContractWaiting = self::applyActive(ContractWaiting::model())
			->select(ContractWaiting::getSelection())
			->whereCustomer($eCustomer)
			->sort(['listedAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(NULL, NULL, 'id');

		if($cContractWaiting->empty()) {
			return $cContractWaiting;
		}

		$ranks = self::getRanksByContracts($cContractWaiting->getColumnCollection('contract'));

		foreach($cContractWaiting as $eContractWaiting) {
			$eContractWaiting['rank'] = $ranks[$eContractWaiting['id']];
		}

		return $cContractWaiting;

	}

	/**
	 * Le rang de chaque ligne active de ces contrats, indexé par la ligne : sa place dans la liste de
	 * son contrat, par la date d'inscription puis l'identifiant, la même clé que l'ordre de l'onglet.
	 * Une lecture pour toutes les listes, une liste de contrat comptant quelques personnes.
	 *
	 * @return int[]
	 */
	protected static function getRanksByContracts(\Collection $cContract): array {

		$cContractWaiting = self::applyActive(ContractWaiting::model())
			->select(['id', 'contract'])
			->whereContract('IN', $cContract)
			->sort(['listedAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

		$ranks = [];
		$counts = array_fill_keys($cContract->getIds(), 0);

		foreach($cContractWaiting as $eContractWaiting) {

			$ranks[$eContractWaiting['id']] = ++$counts[$eContractWaiting['contract']['id']];

		}

		return $ranks;

	}

	/**
	 * La fusion de deux fiches du même foyer : les inscriptions de la fiche absorbée passent sur celle
	 * qu'on garde. Une personne n'attend qu'une fois par contrat, donc quand les deux fiches attendent
	 * le même, la plus ancienne inscription garde son rang et l'autre sort de la liste.
	 */
	public static function updateCustomer(\selling\Customer $eCustomerFrom, \selling\Customer $eCustomerTo): void {

		$cContractWaiting = self::applyActive(ContractWaiting::model())
			->select(['id', 'contract', 'status', 'offeredUntil'])
			->whereCustomer('IN', [$eCustomerFrom['id'], $eCustomerTo['id']])
			->sort(['listedAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

		$contractsKept = [];

		foreach($cContractWaiting as $eContractWaiting) {

			if(in_array($eContractWaiting['contract']['id'], $contractsKept, TRUE)) {
				self::leave($eContractWaiting);
			} else {
				$contractsKept[] = $eContractWaiting['contract']['id'];
			}

		}

		// Toutes les lignes de la fiche absorbée, historique compris, en une écriture : un tableau de
		// valeurs et non un élément, puisque `update($e)` n'écrit qu'une ligne.
		ContractWaiting::model()
			->whereCustomer($eCustomerFrom)
			->update(['customer' => $eCustomerTo]);

	}

	/**
	 * Quitter la liste : la ligne reste, pour l'historique, et les suivants avancent d'un rang. Quitter
	 * pendant qu'une place est proposée la rend, comme la refuser.
	 */
	public static function leave(ContractWaiting $e): void {

		$offered = $e->isOfferRunning();

		$e['status'] = ContractWaiting::LEFT;
		$e['leftAt'] = \Clock::datetime();

		self::update($e, ['status', 'leftAt']);

		if($offered) {
			self::notifyPlace($e['contract']);
		}

	}

	/** Ce que `ContractWaiting::acceptOffer()` lit : une place libre, offres en cours déduites. */
	public static function prepareOffer(ContractWaiting $e): void {

		$e['placesLeft'] = SubscriptionLib::getPlacesLeft($e['contract']);

	}

	/**
	 * Proposer la place : elle se prend jusqu'au soir du septième jour (H4), et l'adhérent l'apprend
	 * par e-mail en même temps que sa carte change.
	 */
	public static function offer(ContractWaiting $e): void {

		$offered = FALSE;

		ContractWaiting::model()->beginTransaction();

			// `acceptOffer()` a compté la place hors transaction : elle se recompte sous le verrou que
			// prennent aussi les souscriptions.
			if(SubscriptionLib::getPlacesLeftForUpdate($e['contract']) <= 0) {

				ContractWaiting::fail('contract.full');

			} else {

				$e['status'] = ContractWaiting::OFFERED;
				$e['offeredUntil'] = date('Y-m-d', \Clock::shift('+'.ContractWaiting::OFFER_DAYS.' days'));

				// L'écriture n'atteint qu'une ligne encore inscrite : l'adhérent a pu quitter la liste depuis
				// la porte, ou une seconde offre la viser en même temps. Le nombre de lignes écrites dit
				// si l'offre part, et avec elle l'e-mail.
				$offered = (ContractWaiting::model()
					->select(['status', 'offeredUntil'])
					->whereStatus(ContractWaiting::LISTED)
					->update($e) > 0);

				if($offered === FALSE) {
					ContractWaiting::fail('status.listed');
				}

			}

		ContractWaiting::model()->commit();

		// Après le `commit()` : un e-mail ne se rappelle pas si la transaction est annulée.
		if($offered) {
			self::sendOffer($e);
		}

	}

	/** Je ne la prends pas : l'adhérent sort de la liste, et la place revient au bureau (H5). */
	public static function decline(ContractWaiting $e): void {

		$e['status'] = ContractWaiting::DECLINED;
		$e['leftAt'] = \Clock::datetime();

		self::update($e, ['status', 'leftAt']);

		self::notifyPlace($e['contract']);

	}

	/**
	 * La tâche du matin : chaque offre dont l'échéance est passée sort de la liste (`EXPIRED`), et sa
	 * place revient. L'offre se lisait déjà échue depuis minuit (`ContractWaiting::isOfferRunning()`) :
	 * la tâche ne change aucune lecture, elle écrit la sortie et prévient ceux qui proposent les places.
	 *
	 * Chaque ligne se réserve par un `UPDATE` gardé par `OFFERED`, comme `offer()` : un passage rejoué,
	 * ou un adhérent qui quitte la liste au même instant, ne la fait pas sortir deux fois.
	 *
	 * @return int le nombre d'offres échues
	 */
	public static function expire(): int {

		$cContractWaiting = ContractWaiting::model()
			->select(['id', 'status', 'contract'])
			->whereStatus(ContractWaiting::OFFERED)
			->whereOfferedUntil('<', \Clock::date())
			->getCollection();

		$cContract = new \Collection();
		$expiredCount = 0;

		foreach($cContractWaiting as $eContractWaiting) {

			$eContractWaiting['status'] = ContractWaiting::EXPIRED;
			$eContractWaiting['leftAt'] = \Clock::datetime();

			$expired = (ContractWaiting::model()
				->select(['status', 'leftAt'])
				->whereStatus(ContractWaiting::OFFERED)
				->update($eContractWaiting) === 1);

			if($expired) {
				$cContract[$eContractWaiting['contract']['id']] = $eContractWaiting['contract'];
				$expiredCount++;
			}

		}

		foreach($cContract as $eContract) {
			self::notifyPlace($eContract);
		}

		return $expiredCount;

	}

	/**
	 * Une place vient de se libérer sur ce contrat et quelqu'un l'attend : le producteur et les
	 * référents de son rattachement, qui peuvent la proposer (`ContractWaiting::canOffer()`), en sont
	 * prévenus. Le bureau, qui le peut aussi, lit la liste sur son accueil.
	 *
	 * Appelée après le `commit()` du geste qui libère la place : résiliation, annulation ou changement
	 * de formule accepté, offre refusée, quittée ou échue. Rien ne part quand le contrat ne prend plus
	 * de souscription, quand personne n'attend, ou quand aucune place n'est libre, offres en cours
	 * déduites : un changement de formule rend la place qu'il reprend.
	 *
	 * Rend le nombre de courriels remis, comme `SubscriptionLib::notifySigned()`.
	 */
	public static function notifyPlace(Contract $eContract): int {

		$eContract = ContractLib::getById($eContract['id'], [
			'id', 'name', 'status', 'places',
			'producer' => [
				'amap' => \structure\StructureElement::getSelection(),
				'producer' => \structure\StructureElement::getSelection()
			]
		]);

		if(
			$eContract['status'] !== Contract::OPEN or
			$eContract->acceptNewSubscription() === FALSE
		) {
			return 0;
		}

		$waitings = self::countActiveByContract($eContract);
		$placesLeft = SubscriptionLib::getPlacesLeft($eContract);

		if(
			$waitings === 0 or
			$placesLeft === NULL or
			$placesLeft <= 0
		) {
			return 0;
		}

		$eStructureAmap = $eContract['producer']['amap'];
		$eStructureProducer = $eContract['producer']['producer'];

		// Chacun lit le contrat de son côté du rattachement (`ContractUi::url()`) : la structure
		// productrice à son adresse, chaque référent depuis l'AMAP.
		$recipients = [];

		if($eStructureProducer['legalEmail'] !== NULL) {
			$recipients[$eStructureProducer['legalEmail']] = $eStructureProducer;
		}

		$cReferent = Referent::model()
			->select(['user' => ['email']])
			->whereProducer($eContract['producer'])
			->getCollection();

		foreach($cReferent as $eReferent) {
			$recipients[$eReferent['user']['email']] ??= $eStructureAmap;
		}

		foreach($recipients as $email => $eStructureView) {

			new \mail\SendLib()
				->setStructure($eStructureAmap)
				->setFromName($eStructureAmap['name'])
				->setTo($email)
				->setReplyTo($eStructureAmap['legalEmail'])
				->setContent(...ContractWaitingUi::getPlaceMail($eStructureView, $eContract, $waitings))
				->send();

		}

		return count($recipients);

	}

	/**
	 * La souscription signée sort son titulaire de la liste du contrat, qu'une place lui ait été
	 * proposée ou qu'il en ait trouvé une libre sans attendre son tour.
	 */
	public static function take(Contract $eContract, \selling\Customer $eCustomer): void {

		$eContractWaiting = self::getActiveByContractAndCustomer($eContract, $eCustomer);

		if($eContractWaiting->empty()) {
			return;
		}

		$eContractWaiting['status'] = ContractWaiting::TAKEN;
		$eContractWaiting['leftAt'] = \Clock::datetime();

		self::update($eContractWaiting, ['status', 'leftAt']);

	}

	/**
	 * Les lignes encore dans la liste. Une place proposée y reste jusqu'au soir de `offeredUntil`, puis
	 * en sort d'elle-même (`ContractWaiting::whereOfferRunning()`).
	 */
	private static function applyActive(ContractWaitingModel $mContractWaiting): ContractWaitingModel {

		return $mContractWaiting->or(
			fn() => $this->whereStatus(ContractWaiting::LISTED),
			fn() => ContractWaiting::whereOfferRunning($this)
		);

	}

	/**
	 * Une fiche sans adresse ne reçoit rien et ne bloque pas l'offre : la carte de « Mes contrats » la
	 * porte aussi, avec son échéance.
	 */
	private static function sendOffer(ContractWaiting $e): void {

		$e->expects(['customer' => ['email'], 'contract' => ['producer' => ['amap' => ['name', 'legalEmail']]]]);

		if($e['customer']['email'] === NULL) {
			return;
		}

		$eStructureAmap = $e['contract']['producer']['amap'];

		// La place proposée lui revient désormais : elle se compte avec elle.
		$placeFreeFrom = SubscriptionLib::getPlaceFreeFrom($e['contract'], new \Collection([$e['customer']]));

		new \mail\SendLib()
			->setStructure($eStructureAmap)
			->setCustomer($e['customer'])
			->setFromName($eStructureAmap['name'])
			->setTo($e['customer']['email'])
			->setReplyTo($eStructureAmap['legalEmail'])
			->setContent(...ContractWaitingUi::getOfferMail($e, $placeFreeFrom))
			->send();

	}

}
?>
