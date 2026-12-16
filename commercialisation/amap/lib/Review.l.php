<?php
namespace amap;

/**
 * Le bilan de l'année d'une AMAP, que le bureau lit à l'écran et partage en PDF : ce que l'AMAP a
 * distribué sur une période libre, producteur par producteur et mois par mois, puis ce que le produit
 * sait de ses adhérents, sans en nommer aucun.
 *
 * La période est celle de l'export du bilan (`BalanceLib::checkPeriod()`, `getPeriodDefault()`), et
 * le montant celui de sa colonne « Sur la période » (`BalanceLib::getByPeriod()`) : un bilan ne sort
 * pas deux chiffres pour la même période. Ce qui a été distribué se compte sur les distributions
 * tenues, celles d'avant aujourd'hui.
 */
class ReviewLib {

	/** Les tranches de « Contrats par adhérent » : 1, 2 ou 3, 4 et plus, puis aucun. */
	public const CONTRACTS_SOME = 2;
	public const CONTRACTS_MANY = 4;

	/** Les tranches de l'ancienneté, en années depuis la première adhésion : moins d'un an, moins de quatre, au-delà. */
	public const SENIORITY_MIDDLE = 1;
	public const SENIORITY_OLD = 4;

	/**
	 * Tous les chiffres du bilan, en un nombre de requêtes qui ne dépend ni du nombre de producteurs ni de celui des
	 * adhérents. Un bilan dit ce qui a eu lieu : la période s'arrête à hier, quelle que soit la fin choisie, pour que
	 * les distributions, le montant, l'ancienneté et la liste d'attente se comptent sur les mêmes jours. Il rend :
	 * - `startAt`, `endAt` la période comptée ;
	 * - `months` les mois de la période, `monthsHeld` ceux qui ont eu au moins une distribution ;
	 * - `distributions`, `orders`, `ordersByMonth`, `amount` les chiffres de tête, et `customers` les adhérents servis ;
	 * - `members` les adhérents de l'AMAP sur la période (`getMembers()`), servis ou non, et `membership` la fonction
	 *   Adhésions qui les désigne ;
	 * - `cProducer` les producteurs qui ont distribué ou engagé, rangés par commandes décroissantes, chacun avec
	 *   `orders`, `ordersByMonth`, `amount`, `contracts` (les noms), `firstAt` quand il est arrivé en cours de
	 *   période, sa première distribution tombant après la première de l'AMAP, `lastAt` quand il est archivé et
	 *   parti en cours de période, sa dernière distribution tombant avant la dernière de l'AMAP, `distributions`
	 *   le nombre de dates qu'il a tenues dans la période ;
	 * - `customersNew`, `customersLeft` (`NULL` sans la fonction Adhésions, qui seule date un départ),
	 *   `seniority`, `contractsByCustomer`, `customersByContract`, `shared`, `waiting`, `duties` (`NULL` sans la
	 *   fonction permanences). L'ancienneté, les contrats par adhérent et les permanences tenues selon la charte se
	 *   lisent comme des parts des adhérents de la période et se comptent sur eux ; les adhérents par contrat et les
	 *   commandes partagées restent sur les commandes servies.
	 */
	public static function get(\structure\Structure $eStructure, string $startAt, string $endAt): array {

		$eConfiguration = $eStructure->conf(Configuration::class);
		$today = \Clock::date();
		$yesterday = new \DateTimeImmutable($today)->modify('-1 day')->format('Y-m-d');
		$endAt = max($startAt, min($endAt, $yesterday));

		$months = self::getMonths($startAt, $endAt);

		$cDistribution = DistributionLib::getByAmapBetween($eStructure, $startAt, $endAt);

		$monthByDistribution = [];
		$monthsHeld = [];

		foreach($cDistribution as $eDistribution) {
			$month = substr($eDistribution['shopDate']['deliveryDate'], 0, 7);
			$monthByDistribution[$eDistribution['id']] = $month;
			$monthsHeld[$month] = TRUE;
		}

		// Les distributions viennent par date croissante (`getByAmapBetween()`) : la première et la dernière sont
		// celles de la période, qu'une commande y ait été servie ou non.
		$firstHeld = $cDistribution->notEmpty() ? $cDistribution->first()['shopDate']['deliveryDate'] : NULL;
		$lastHeld = $cDistribution->notEmpty() ? $cDistribution->last()['shopDate']['deliveryDate'] : NULL;

		['orders' => $ordersServed, 'subscriptions' => $subscriptions] = SubscriptionDistributionLib::getServedByDistributions($cDistribution);

		$cProducer = Producer::model()
			->select(Producer::getSelection())
			->whereAmap($eStructure)
			->getCollection(NULL, NULL, 'id');

		foreach($cProducer as $eProducer) {
			$eProducer['orders'] = 0;
			$eProducer['ordersByMonth'] = array_fill_keys($months, 0);
			$eProducer['amount'] = 0.0;
			$eProducer['contracts'] = [];
			$eProducer['firstAt'] = NULL;
			$eProducer['lastAt'] = NULL;
			$eProducer['distributions'] = 0;
		}

		$ordersByMonth = array_fill_keys($months, 0);

		foreach($ordersServed as $distributionId => $ordersByProducer) {
			foreach($ordersByProducer as $producerId => $orders) {
				$month = $monthByDistribution[$distributionId];
				$cProducer[$producerId]['orders'] += $orders;
				$cProducer[$producerId]['ordersByMonth'][$month] += $orders;
				$ordersByMonth[$month] += $orders;
			}
		}

		// Le montant de l'export, contrat par contrat, sommé par producteur.
		$cContract = BalanceLib::getByPeriod($eStructure, $startAt, $endAt);
		$amount = 0.0;

		foreach($cContract as $eContract) {
			$cProducer[$eContract['producer']['id']]['amount'] = round($cProducer[$eContract['producer']['id']]['amount'] + $eContract['engagedInPeriod'], 2);
			$amount = round($amount + $eContract['engagedInPeriod'], 2);
		}

		$contractNames = self::getContractNames($cContract, array_column($subscriptions, 'contract'));

		$customersByContract = [];
		$contractsByCustomer = [];
		$shared = 0;

		foreach($subscriptions as $subscription) {

			$customersByContract[$subscription['contract']][$subscription['customer']] = TRUE;
			$contractsByCustomer[$subscription['customer']][$subscription['contract']] = TRUE;
			$cProducer[$subscription['producer']]['contracts'] = array_unique([...$cProducer[$subscription['producer']]['contracts'], $contractNames[$subscription['contract']]]);

			if($subscription['customerSecond'] !== NULL) {
				$shared++;
			}

		}

		$customers = array_keys($contractsByCustomer);

		$cProducerShown = $cProducer->find(fn(Producer $eProducer) => ($eProducer['orders'] > 0 or $eProducer['amount'] > 0));

		self::fillBounds($cProducerShown, $firstHeld, $lastHeld, $startAt, $endAt, $today);

		$collator = \L::getCollator(TRUE);

		foreach($cProducerShown as $eProducer) {
			$contracts = $eProducer['contracts'];
			usort($contracts, fn(string $name1, string $name2) => $collator->compare($name1, $name2));
			$eProducer['contracts'] = $contracts;
		}

		$cProducerShown->sort(fn(Producer $e1, Producer $e2) => (
			($e2['orders'] <=> $e1['orders']) ?:
			$collator->compare($e1['producer']['name'], $e2['producer']['name'])
		));

		$byContract = [];

		foreach($customersByContract as $contractId => $customersContract) {
			$byContract[] = [$contractNames[$contractId], count($customersContract)];
		}

		usort($byContract, fn(array $line1, array $line2) => ($line2[1] <=> $line1[1]) ?: $collator->compare($line1[0], $line2[0]));

		$membership = $eConfiguration->hasFeature('membership');

		// Un panier reporté sert dans la période une souscription qui n'y a aucun jour, une fois résiliée ou après la fin
		// du contrat : son titulaire en est adhérent, avec les contrats qu'il y a reçus, pour que personne ne reçoive une
		// commande sans compter parmi les adhérents.
		$contractsByMember = array_map(count(...), array_replace_recursive(self::getMembers($eStructure, $membership, $startAt, $endAt), $contractsByCustomer));

		$members = array_keys($contractsByMember);

		$contractsSplit = [0, 0, 0, 0];

		foreach($contractsByMember as $contracts) {
			$contractsSplit[self::getContractsRank($contracts)]++;
		}

		[$firstByCustomer, $customersNew, $customersLeft] = self::getMovements($eStructure, $membership, $startAt, $endAt);

		// Un souscripteur sans adhésion, quand la fonction Adhésions est allumée, se date par sa première
		// souscription, comme dans une AMAP sans adhésions.
		$membersUndated = array_diff($members, array_keys($firstByCustomer));

		if($membersUndated !== []) {
			$firstByCustomer += self::getFirstSubscriptions($eStructure, $membersUndated);
		}

		$seniority = [0, 0, 0];

		foreach($members as $customerId) {
			$seniority[self::getSeniorityRank($firstByCustomer[$customerId], $endAt)]++;
		}

		return [
			'startAt' => $startAt,
			'endAt' => $endAt,
			'months' => $months,
			'monthsHeld' => $monthsHeld,
			'distributions' => $cDistribution->count(),
			'orders' => array_sum($ordersByMonth),
			'ordersByMonth' => $ordersByMonth,
			'amount' => $amount,
			'customers' => count($customers),
			'members' => count($members),
			'membership' => $membership,
			'cProducer' => $cProducerShown,
			'customersNew' => $customersNew,
			'customersLeft' => $customersLeft,
			'seniority' => $seniority,
			'contractsByCustomer' => $contractsSplit,
			'customersByContract' => $byContract,
			'shared' => $shared,
			'waiting' => self::countWaiting($eStructure, $endAt),
			'duties' => $eConfiguration->hasFeature('duties') ? self::getDuties($eStructure, $cDistribution, $members, $eConfiguration->getDutiesRequired()) : NULL
		];

	}

	/** Les mois de la période, du mois du premier jour à celui du dernier, en `AAAA-MM`. */
	public static function getMonths(string $startAt, string $endAt): array {

		$months = [];
		$month = new \DateTimeImmutable(substr($startAt, 0, 7).'-01');
		$last = substr($endAt, 0, 7);

		while($month->format('Y-m') <= $last) {
			$months[] = $month->format('Y-m');
			$month = $month->modify('+1 month');
		}

		return $months;

	}

	/** La tranche d'un adhérent par son nombre de contrats : 0 pour un, 1 pour deux ou trois, 2 au-delà, 3 pour aucun. */
	public static function getContractsRank(int $contracts): int {

		if($contracts === 0) {
			return 3;
		} else if($contracts >= self::CONTRACTS_MANY) {
			return 2;
		} else if($contracts >= self::CONTRACTS_SOME) {
			return 1;
		} else {
			return 0;
		}

	}

	/** La tranche d'ancienneté d'un adhérent arrivé le `$firstAt`, comptée à la fin de la période. */
	public static function getSeniorityRank(string $firstAt, string $endAt): int {

		$end = new \DateTimeImmutable($endAt);

		if($firstAt <= $end->modify('-'.self::SENIORITY_OLD.' years')->format('Y-m-d')) {
			return 2;
		} else if($firstAt <= $end->modify('-'.self::SENIORITY_MIDDLE.' years')->format('Y-m-d')) {
			return 1;
		} else {
			return 0;
		}

	}

	/**
	 * Le nom de chaque contrat servi : ceux de la période sont déjà lus par `getByPeriod()`, un contrat dont un
	 * panier reporté tombe dans la période sans qu'il y livre se lit à part.
	 *
	 * @return array<int, string>
	 */
	private static function getContractNames(\Collection $cContract, array $contractIds): array {

		$names = [];

		foreach($cContract as $eContract) {
			$names[$eContract['id']] = $eContract['name'];
		}

		$missing = array_values(array_diff(array_unique($contractIds), array_keys($names)));

		if($missing !== []) {

			$cContractMissing = Contract::model()
				->select(['id', 'name'])
				->whereId('IN', $missing)
				->getCollection();

			foreach($cContractMissing as $eContract) {
				$names[$eContract['id']] = $eContract['name'];
			}

		}

		return $names;

	}

	/**
	 * La première et la dernière date que chaque producteur a tenues avant aujourd'hui, en une lecture groupée :
	 * `firstAt` si la première tombe dans la période après `$firstHeld`, la première distribution de l'AMAP sur la
	 * période, une arrivée, et `lastAt` si le producteur est archivé et que la dernière tombe dans la période avant
	 * `$lastHeld`, la dernière distribution de l'AMAP sur la période, un départ. Un producteur présent dès la
	 * première distribution de la période n'arrive pas, et un producteur présent jusqu'à la dernière ne part pas.
	 * Le rattachement date d'une invitation, souvent bien avant la première distribution, et l'archivage n'écrit
	 * aucune date. `distributions` compte les dates tenues dans la période, ce qui seul dit qu'une arrivée ou un
	 * départ tombe sur l'unique date du producteur.
	 */
	private static function fillBounds(\Collection $cProducer, ?string $firstHeld, ?string $lastHeld, string $startAt, string $endAt, string $today): void {

		if($cProducer->empty()) {
			return;
		}

		$cDistributionHolder = DistributionHolder::model()
			->select([
				'producer',
				'first' => new \Sql('MIN(m3.deliveryDate)'),
				'last' => new \Sql('MAX(m3.deliveryDate)'),
				'distributions' => new \Sql('COUNT(DISTINCT IF(m3.deliveryDate BETWEEN '.\shop\Date::model()->format($startAt).' AND '.\shop\Date::model()->format($endAt).', m3.deliveryDate, NULL))', 'int')
			])
			->join(Distribution::model(), 'm2.id = m1.distribution AND m2.status = '.Distribution::model()->format(Distribution::ACTIVE))
			->join(\shop\Date::model(), 'm3.id = m2.shopDate')
			->where('m1.producer', 'IN', $cProducer)
			->where('m1.status', DistributionHolder::ACTIVE)
			->where('m3.deliveryDate', '<', $today)
			->group(new \Sql('m1.producer'))
			->getCollection();

		foreach($cDistributionHolder as $eDistributionHolder) {

			$eProducer = $cProducer[$eDistributionHolder['producer']['id']];
			$eProducer['distributions'] = $eDistributionHolder['distributions'];

			if($firstHeld !== NULL and $eDistributionHolder['first'] > $firstHeld and $eDistributionHolder['first'] <= $endAt) {
				$eProducer['firstAt'] = $eDistributionHolder['first'];
			}

			if($eProducer['status'] === Producer::ARCHIVED and $lastHeld !== NULL and $eDistributionHolder['last'] >= $startAt and $eDistributionHolder['last'] < $lastHeld) {
				$eProducer['lastAt'] = $eDistributionHolder['last'];
			}

		}

	}

	/**
	 * Le premier jour de chaque adhérent de l'AMAP, et les arrivées et départs de la période.
	 *
	 * Avec la fonction Adhésions, l'adhésion date l'arrivée (sa première, hors annulées) et le départ (sa dernière,
	 * finie dans la période sans suivante, qu'elle n'ait pas été renouvelée ou que l'adhérent se soit retiré, car le
	 * retrait la termine). Sans elle, seule l'arrivée se date, par la première souscription signée : rien ne date un
	 * départ, et le compte vaut `NULL`. Le départ porte sur la période, là où les adhésions non renouvelées des
	 * campagnes (`CampaignLib::getLapsed()`) disent qui l'est aujourd'hui.
	 *
	 * @return array{0: array<int, string>, 1: int, 2: ?int}
	 */
	private static function getMovements(\structure\Structure $eStructure, bool $membership, string $startAt, string $endAt): array {

		if($membership) {

			$cMembership = Membership::model()
				->select([
					'customer',
					'first' => new \Sql('MIN(m1.startAt)'),
					'last' => new \Sql('MAX(m1.endAt)')
				])
				->whereAmap($eStructure)
				->whereStatus('!=', Membership::CANCELED)
				->group(new \Sql('m1.customer'))
				->getCollection();

			$first = [];
			$new = 0;
			$left = 0;

			foreach($cMembership as $eMembership) {

				$first[$eMembership['customer']['id']] = $eMembership['first'];

				if($eMembership['first'] >= $startAt and $eMembership['first'] <= $endAt) {
					$new++;
				}

				if($eMembership['last'] >= $startAt and $eMembership['last'] <= $endAt) {
					$left++;
				}

			}

			return [$first, $new, $left];

		}

		$first = self::getFirstSubscriptions($eStructure);
		$new = count(array_filter($first, fn($date) => $date >= $startAt and $date <= $endAt));

		return [$first, $new, NULL];

	}

	/**
	 * Les adhérents de l'AMAP sur la période, chacun avec les contrats qu'il y a souscrits : les titulaires
	 * d'une souscription qui a un jour commun avec la période, brouillons exclus, une souscription résiliée l'étant
	 * jusqu'à la fin que la résiliation lui pose. La fonction Adhésions y ajoute les clients dont une adhésion non
	 * annulée a un jour commun avec la période, et celui qui n'a rien souscrit n'a aucun contrat. Elle n'en retire
	 * pas le souscripteur sans adhésion : servi, il compterait parmi ceux qui ont reçu une commande sans compter parmi
	 * les adhérents.
	 *
	 * @return array<int, array<int, true>>
	 */
	private static function getMembers(\structure\Structure $eStructure, bool $membership, string $startAt, string $endAt): array {

		$cSubscription = Subscription::model()
			->select(['customer', 'contract'])
			->whereContract('IN', new ContractModel()->select('id')->whereProducer('IN', new ProducerModel()->select('id')->whereAmap($eStructure)->getSql('t'))->getSql())
			->whereStatus('!=', Subscription::DRAFT)
			->whereStartAt('<=', $endAt)
			->whereEndAt('>=', $startAt)
			->getCollection();

		$contractsByCustomer = [];

		foreach($cSubscription as $eSubscription) {
			$contractsByCustomer[$eSubscription['customer']['id']][$eSubscription['contract']['id']] = TRUE;
		}

		if($membership === FALSE) {
			return $contractsByCustomer;
		}

		$customers = MembershipLib::whereOverlapping(Membership::model(), $eStructure, $startAt, $endAt)
			->group(new \Sql('m1.customer'))
			->getColumn('customer')
			->getIds();

		return $contractsByCustomer + array_fill_keys($customers, []);

	}

	/** Les adhérents en liste d'attente d'un contrat de l'AMAP à la fin de la période, chacun une fois. */
	private static function countWaiting(\structure\Structure $eStructure, string $endAt): int {

		$end = $endAt.' 23:59:59';

		return (int)ContractWaiting::model()
			->whereContract('IN', new ContractModel()->select('id')->whereProducer('IN', new ProducerModel()->select('id')->whereAmap($eStructure)->getSql('t'))->getSql())
			->whereListedAt('<=', $end)
			->or(
				fn() => $this->whereLeftAt(NULL),
				fn() => $this->whereLeftAt('>', $end)
			)
			->getValue(new \Sql('COUNT(DISTINCT m1.customer)'));

	}

	/**
	 * La première souscription de chaque client de l'AMAP, brouillons exclus, ou de ceux de `$customers` seulement.
	 *
	 * @return array<int, string>
	 */
	private static function getFirstSubscriptions(\structure\Structure $eStructure, ?array $customers = NULL): array {

		$cSubscription = Subscription::model()
			->select([
				'customer',
				'first' => new \Sql('MIN(m1.startAt)')
			])
			->whereContract('IN', new ContractModel()->select('id')->whereProducer('IN', new ProducerModel()->select('id')->whereAmap($eStructure)->getSql('t'))->getSql())
			->whereCustomer('IN', $customers, if: $customers !== NULL)
			->whereStatus('!=', Subscription::DRAFT)
			->group(new \Sql('m1.customer'))
			->getCollection();

		$first = [];

		foreach($cSubscription as $eSubscription) {
			$first[$eSubscription['customer']['id']] = $eSubscription['first'];
		}

		return $first;

	}

	/**
	 * Les permanences tenues aux distributions de la période (`held`), et parmi les adhérents de la période, combien en ont
	 * tenu autant que la charte en demande (`fulfilled`), comptées sur la période du bilan. Sans engagement de la
	 * charte (`required` vide), rien ne se compte contre lui.
	 *
	 * Les adhérents que le bureau dispense aujourd'hui (`exempt`) sortent des adhérents qui doivent les permanences
	 * (`liable`) et de ceux qui les ont tenues : la dispense n'a pas de date, le bilan la lit telle qu'elle est.
	 *
	 * @return array{held: int, required: ?int, fulfilled: int, exempt: int, liable: int}
	 */
	private static function getDuties(\structure\Structure $eStructure, \Collection $cDistribution, array $members, ?int $required): array {

		$held = 0;
		$fulfilled = 0;

		$exemptIds = ($required === NULL) ? [] : array_intersect(DutyExemptionLib::getCustomersByAmap($eStructure), $members);
		$members = array_diff($members, $exemptIds);

		if($cDistribution->notEmpty()) {

			$cVolunteer = Volunteer::model()
				->select([
					'customer',
					'duties' => new \Sql('COUNT(*)', 'int')
				])
				->join(Duty::model(), 'm2.id = m1.duty')
				->where('m2.distribution', 'IN', $cDistribution)
				->group(new \Sql('m1.customer'))
				->getCollection();

			$memberIds = array_fill_keys($members, TRUE);

			foreach($cVolunteer as $eVolunteer) {

				$held += $eVolunteer['duties'];

				if($required !== NULL and isset($memberIds[$eVolunteer['customer']['id']]) and $eVolunteer['duties'] >= $required) {
					$fulfilled++;
				}

			}

		}

		return ['held' => $held, 'required' => $required, 'fulfilled' => $fulfilled, 'exempt' => count($exemptIds), 'liable' => count($members)];

	}

}
?>
