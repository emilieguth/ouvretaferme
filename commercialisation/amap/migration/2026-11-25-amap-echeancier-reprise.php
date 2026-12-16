<?php
return new class extends \data\UpgradeLib {

	/**
	 * Le règlement « En dehors de Ouvretaferme » devient l'échéancier : chaque contrat réglé ainsi, et
	 * chaque souscription qui y est dérogée, passe à `Contract::SCHEDULE` par le geste du producteur
	 * dans Paramètres, `ContractLib::update()` ou `SubscriptionLib::update()`. Le calendrier ne bouge
	 * pas, les deux modes ayant les mêmes dates (`SubscriptionPaymentLib::getSchedule()`), les montants
	 * sont repartagés au prix de l'échéancier, arrondi au centime par date, et la cagnotte de chaque
	 * fiche signée s'ouvre, l'échéance notée la créditant désormais.
	 *
	 * Une souscription dont toutes les échéances sont réglées ou passées n'a plus d'échéance pour
	 * porter ce que l'arrondi ajoute, et le recalcul poserait au jour même une échéance de quelques
	 * centimes, rappelée et proposée par carte. Ce reste s'ajoute avant le recalcul à sa dernière
	 * échéance passée non réglée, montant et montant d'appel, comme `createRemaining()` le compterait,
	 * sans le report d'un changement de formule, que cette règle relue ne voit pas : la garde
	 * d'arrivée (`assertArrival()`) lève si le recalcul pose, retire ou déplace quand même une échéance.
	 * Une baisse sous la tolérance sur une échéance réglée par la cagnotte reste un trop-versé dans
	 * l'enveloppe, `fillAmounts()` ne réécrivant jamais un montant réglé.
	 *
	 * Rien n'est écrit, et le script lève, sur une souscription au mode effectif `outside` qui porte :
	 * - une échéance réglée sans ligne de cagnotte, notée avant que la note crédite : la reprise la
	 *   ferait compter dans l'enveloppe pour un argent qu'elle n'a jamais reçu ;
	 * - une ligne de vente à régler (`SaleLib::PAYMENT_OWED`) dont le prix n'est pas celui de
	 *   l'échéancier, ou d'une commande par date : son débit ne vaudrait plus l'échéance ;
	 * - un reste positif qui dépasse un demi-centime par date facturée, ce que l'arrondi seul peut
	 *   faire : au-delà, des dates ont été ajoutées après l'appel, et le centime ne s'ajoute pas à une
	 *   échéance dont l'adhérent a reçu le montant ;
	 * - un reste positif qu'aucune échéance passée non réglée ne peut porter.
	 * Un reste négatif ne refuse rien : un panier déduit, une date annulée ou une absence après l'appel
	 * font baisser le dû sous les échéances passées, que le recalcul ramène au dû sous l'un et l'autre
	 * mode (`SubscriptionPaymentLib::fillAmounts()`), et la reprise n'y change rien.
	 * La lecture qui juge se fait sous les verrous de la note, dans son ordre (contrats, souscriptions,
	 * fiches, échéances), avant toute autre lecture de la transaction : une note posée entre-temps est
	 * vue. Un refus arrête `data/upgrade` sur ce script et sur les suivants, et le `.md` dit qui tranche.
	 *
	 * Seule la base commune porte les AMAP : la démonstration n'en copie aucune (`DemoLib`).
	 */
	const TOLERANCE = 0.005;

	// La valeur en base et non `Contract::OUTSIDE` : refonte-L3 retire la constante du modèle, et
	// `data/upgrade` charge encore ce script après lui, à chaque passage. Une base qui porte encore
	// `outside` se reprend depuis un commit d'avant refonte-L3 (1345442bcf, refonte-L2r) : toute
	// l'installation à ce commit, `data/upgrade` jusqu'à `2026-11-26-amap-facture-reprise`, puis retour
	// à la tête. Restaurer ce seul script ne suffit pas : il passerait par les Lib de refonte-L3, dont
	// les `match` ne connaissent plus `outside`.
	const OUTSIDE = 'outside';

	public function check(): bool {
		return $this->getContracts()->empty();
	}

	public function run(): void {

		$report = $this->recover($this->getContracts());

		echo 'contrats repris '.$report['contracts'].', souscriptions dérogées reprises '.$report['derogations'].', cagnottes ouvertes '.$report['wallets']."\n";
		echo 'restes ajoutés à une échéance passée '.$report['folded']."\n";
		echo 'échéances changées '.count($report['changed']).($report['changed'] === [] ? '' : ' ('.implode(', ', $report['changed']).')')."\n";

	}

	/** Les contrats réglés en dehors de Ouvretaferme, et ceux d'une souscription qui y est dérogée. */
	public function getContracts(): \Collection {

		$cContract = \amap\Contract::model()
			->select(['id'])
			->wherePaymentMode(self::OUTSIDE)
			->getCollection(NULL, NULL, 'id');

		$cSubscription = \amap\Subscription::model()
			->select(['contract'])
			->wherePaymentMode(self::OUTSIDE)
			->getCollection();

		foreach($cSubscription as $eSubscription) {
			$cContract[$eSubscription['contract']['id']] = $eSubscription['contract'];
		}

		return $cContract;

	}

	/**
	 * La reprise de ces contrats, dans une seule transaction. Rend ce qu'elle a fait, en nombres et en
	 * montants, sans nom ni identifiant : `run()` l'imprime.
	 *
	 * @return array{contracts: int, derogations: int, wallets: int, folded: int, changed: string[]}
	 */
	public function recover(\Collection $cContract): array {

		$report = ['contracts' => 0, 'derogations' => 0, 'wallets' => 0, 'folded' => 0, 'changed' => []];

		if($cContract->empty()) {
			return $report;
		}

		// Les Lib de refonte-L3 ne connaissent plus `outside`, et `Contract::isScheduleMode()` le lirait
		// sans erreur hors de l'échéancier : la reprise écrirait faux au lieu de lever.
		if(in_array(self::OUTSIDE, \amap\Contract::model()->getPropertyEnum('paymentMode'), TRUE) === FALSE) {
			throw new \Exception('Payment mode outside is no longer declared by the model, the script must be played from a commit before refonte-L3 (1345442bcf), nothing is written');
		}

		\amap\Contract::model()->beginTransaction();

			[$cContractLocked, $cSubscription, $cCustomer, $cSubscriptionPayment] = $this->lock($cContract);

			$cSubscriptionOutside = $cSubscription->find(fn(\amap\Subscription $eSubscription) => \amap\SubscriptionLib::getPaymentMode($eSubscription)[0] === self::OUTSIDE, clone: FALSE);

			[$refusals, $cSubscriptionPaymentFolded] = $this->judge($cSubscriptionOutside, $cSubscriptionPayment);

			if($refusals !== []) {

				// Rien n'est encore écrit : `commit()` referme la transaction, et `rollBack()` viderait
				// la pile de l'appelant.
				\amap\Contract::model()->commit();

				throw new \Exception(implode(' ; ', $refusals).', nothing is written');

			}

			$before = $this->snapshot($cSubscription);

			try {

				foreach($cSubscriptionPaymentFolded as $eSubscriptionPayment) {
					\amap\SubscriptionPaymentLib::update($eSubscriptionPayment, ['amount', 'amountCalled']);
					$report['folded']++;
				}

				foreach($cContractLocked as $eContractLocked) {

					if($eContractLocked['paymentMode'] !== self::OUTSIDE) {
						continue;
					}

					$eContract = new \amap\Contract(['id' => $eContractLocked['id']]);

					$this->watch(fn() => $eContract->build(['paymentMode'], ['paymentMode' => \amap\Contract::SCHEDULE]), 'contract mode');
					$this->watch(fn() => \amap\ContractLib::update($eContract, ['paymentMode']), 'contract');

					$report['contracts']++;

				}

				foreach($cSubscription as $eSubscription) {

					if($eSubscription['paymentMode'] !== self::OUTSIDE) {
						continue;
					}

					$eSubscriptionSchedule = new \amap\Subscription(['id' => $eSubscription['id']]);

					$this->watch(fn() => $eSubscriptionSchedule->build(['paymentMode'], ['paymentMode' => \amap\Contract::SCHEDULE]), 'subscription mode');

					// Sans `side` : la reprise n'est le geste d'aucun des deux côtés, et personne n'est prévenu.
					$this->watch(fn() => \amap\SubscriptionLib::update($eSubscriptionSchedule, ['paymentMode']), 'subscription');

					$report['derogations']++;

				}

				$this->assertArrival($before, $this->snapshot($cSubscription));

			} catch(\Throwable $e) {

				\amap\Contract::model()->rollBack();

				throw $e;

			}

			$report['changed'] = $this->getChanged($cSubscriptionPayment);
			$report['wallets'] = $this->countOpened($cCustomer);

		\amap\Contract::model()->commit();

		return $report;

	}

	/**
	 * Les contrats, leurs souscriptions, leurs fiches et leurs échéances verrouillés dans l'ordre de la
	 * note (`SubscriptionPaymentLib::hasPaidByModeChange()`, que `ContractLib::update()` reprend), par
	 * lectures verrouillées seules : la première lecture simple fige la vue de la transaction, qui
	 * doit voir une note posée pendant qu'un verrou attendait. Le contrat d'une souscription se pose
	 * donc depuis sa lecture verrouillée, et non par une sélection imbriquée.
	 *
	 * Toutes les souscriptions des contrats sont prises, dérogées à un autre mode comprises : le
	 * recalcul du contrat les repartage aussi, et la garde d'arrivée les compte.
	 */
	private function lock(\Collection $cContract): array {

		$cContractLocked = \amap\Contract::model()
			->select(['id', 'profile', 'absence', 'paymentDates', 'paymentMode', 'invoicing'])
			->whereId('IN', $cContract)
			->sort(['id' => SORT_ASC])
			->option('for-update')
			->getCollection(NULL, NULL, 'id');

		$cSubscription = \amap\Subscription::model()
			->select(['id', 'contract', 'customerProducer', 'unitPrice', 'number', 'paymentMode', 'invoicing'])
			->whereContract('IN', $cContractLocked)
			->sort(['id' => SORT_ASC])
			->option('for-update')
			->getCollection(NULL, NULL, 'id');

		foreach($cSubscription as $eSubscription) {
			$eSubscription['contract'] = $cContractLocked[$eSubscription['contract']['id']];
		}

		$cCustomer = $cSubscription->empty()
			? new \Collection()
			: \selling\Customer::model()
				->select(['id', 'wallet'])
				->whereId('IN', array_values(array_unique($cSubscription->getColumnCollection('customerProducer')->getIds())))
				->sort(['id' => SORT_ASC])
				->option('for-update')
				->getCollection(NULL, NULL, 'id');

		$cSubscriptionPayment = $cSubscription->empty()
			? new \Collection()
			: \amap\SubscriptionPayment::model()
				->select(['id', 'subscription', 'dueAt', 'amount', 'amountCalled', 'paidAt', 'wallet'])
				->whereSubscription('IN', $cSubscription)
				->sort(['id' => SORT_ASC])
				->option('for-update')
				->getCollection(NULL, NULL, 'id');

		// Verrouillées dans l'ordre de la note, puis rangées par date : le reste se porte sur la plus récente.
		$cSubscriptionPayment->sort(['dueAt' => SORT_ASC, 'id' => SORT_ASC]);

		return [$cContractLocked, $cSubscription, $cCustomer, $cSubscriptionPayment];

	}

	/**
	 * Les refus, une phrase par cause avec son nombre, et les échéances qui reçoivent un reste, leur
	 * montant et leur montant d'appel déjà posés. Rien n'est écrit.
	 *
	 * Le reste se compte sur une copie de chaque souscription passée à l'échéancier en mémoire, la
	 * base gardant `outside` jusqu'à l'écriture : c'est le montant que le recalcul lira ensuite.
	 *
	 * @return array{string[], \Collection}
	 */
	private function judge(\Collection $cSubscriptionOutside, \Collection $cSubscriptionPayment): array {

		$counts = ['paid' => 0, 'price' => 0, 'byDate' => 0, 'tolerance' => 0, 'carrier' => 0];
		$cSubscriptionPaymentFolded = new \Collection();

		$counts['paid'] = $cSubscriptionPayment
			->find(fn(\amap\SubscriptionPayment $eSubscriptionPayment) => (
				$cSubscriptionOutside->offsetExists($eSubscriptionPayment['subscription']['id']) and
				$eSubscriptionPayment['paidAt'] !== NULL and
				$eSubscriptionPayment['wallet']->empty()
			))
			->count();

		[$counts['price'], $counts['byDate']] = $this->countSaleLines($cSubscriptionOutside);

		$cSubscriptionSchedule = new \Collection();

		foreach($cSubscriptionOutside as $id => $eSubscription) {

			$eSubscriptionSchedule = clone $eSubscription;
			$eSubscriptionSchedule['contract'] = clone $eSubscription['contract'];

			if($eSubscriptionSchedule['paymentMode'] === NULL) {
				$eSubscriptionSchedule['contract']['paymentMode'] = \amap\Contract::SCHEDULE;
			} else {
				$eSubscriptionSchedule['paymentMode'] = \amap\Contract::SCHEDULE;
			}

			$cSubscriptionSchedule[$id] = $eSubscriptionSchedule;

		}

		\amap\SubscriptionDistributionLib::fillAmountsBySubscriptions($cSubscriptionSchedule);

		foreach($cSubscriptionSchedule as $id => $eSubscription) {

			$cSubscriptionPaymentOwn = $cSubscriptionPayment->find(fn(\amap\SubscriptionPayment $eSubscriptionPayment) => $eSubscriptionPayment['subscription']['id'] === $id, clone: FALSE);

			// Une échéance à venir non réglée reçoit ce que le recalcul repartage : aucun reste ne se pose.
			if(
				$cSubscriptionPaymentOwn->empty() or
				$cSubscriptionPaymentOwn->contains(fn(\amap\SubscriptionPayment $eSubscriptionPayment) => $eSubscriptionPayment['paidAt'] === NULL and $eSubscriptionPayment['dueAt'] >= \Clock::date())
			) {
				continue;
			}

			$amountFixed = $cSubscriptionPaymentOwn->sum(fn(\amap\SubscriptionPayment $eSubscriptionPayment) => ($eSubscriptionPayment['paidAt'] !== NULL) ? $eSubscriptionPayment['amount'] : ($eSubscriptionPayment['amountCalled'] ?? 0.0));
			$amountDue = max(0.0, round($eSubscription['amount'], 2));

			$amountRemaining = round(\amap\SubscriptionLib::getAmountSum($amountDue, -$amountFixed), 2);

			if($amountRemaining > round(self::TOLERANCE * $eSubscription['billedDistributions'], 3)) {
				$counts['tolerance']++;
				continue;
			}

			if($amountRemaining <= 0.0) {
				continue;
			}

			// Triées par date : la dernière non réglée est la plus récente.
			$cSubscriptionPaymentCarrier = $cSubscriptionPaymentOwn->find(fn(\amap\SubscriptionPayment $eSubscriptionPayment) => $eSubscriptionPayment['paidAt'] === NULL, clone: FALSE);

			if($cSubscriptionPaymentCarrier->empty()) {
				$counts['carrier']++;
				continue;
			}

			$eSubscriptionPaymentCarrier = $cSubscriptionPaymentCarrier->last();

			$eSubscriptionPaymentFolded = new \amap\SubscriptionPayment([
				'id' => $eSubscriptionPaymentCarrier['id'],
				'amount' => round(\amap\SubscriptionLib::getAmountSum($eSubscriptionPaymentCarrier['amount'] ?? 0.0, $amountRemaining), 2),
				'amountCalled' => round(\amap\SubscriptionLib::getAmountSum($eSubscriptionPaymentCarrier['amountCalled'] ?? 0.0, $amountRemaining), 2)
			]);

			$cSubscriptionPaymentFolded[$eSubscriptionPaymentFolded['id']] = $eSubscriptionPaymentFolded;

		}

		$sentences = [
			'paid' => 'paid installments without a wallet line',
			'price' => 'unpaid sale lines off the schedule price',
			'byDate' => 'unpaid sale lines of an order by date',
			'tolerance' => 'subscriptions whose remainder exceeds half a cent per billed distribution',
			'carrier' => 'subscriptions with a remainder and no past unpaid installment to carry it'
		];

		$refusals = [];

		foreach($counts as $cause => $count) {

			if($count > 0) {
				$refusals[] = $count.' '.$sentences[$cause];
			}

		}

		return [$refusals, $cSubscriptionPaymentFolded];

	}

	/**
	 * Les lignes de vente encore à régler de ces souscriptions qui empêchent la reprise : celles dont
	 * le prix n'est pas celui de l'échéancier, que la reprise ne refait pas, et celles d'une commande
	 * par date, dont chaque case garde son prix.
	 *
	 * @return int[] les lignes au prix différent, puis celles des commandes par date
	 */
	private function countSaleLines(\Collection $cSubscriptionOutside): array {

		if($cSubscriptionOutside->empty()) {
			return [0, 0];
		}

		$cItem = \selling\Item::model()
			->select(['subscription', 'unitPrice', 'sale' => ['preparationStatus', 'paymentStatus']])
			->whereSubscription('IN', $cSubscriptionOutside)
			->getCollection();

		$decimal = \selling\Item::model()->getPropertyDecimal('unitPrice');

		$price = 0;
		$byDate = 0;

		foreach($cItem as $eItem) {

			if(
				in_array($eItem['sale']['preparationStatus'], [\selling\Sale::CANCELED, \selling\Sale::EXPIRED], TRUE) or
				in_array($eItem['sale']['paymentStatus'], \amap\SaleLib::PAYMENT_OWED, TRUE) === FALSE
			) {
				continue;
			}

			$eSubscription = $cSubscriptionOutside[$eItem['subscription']['id']];

			if($eSubscription['contract']['profile'] === \amap\Contract::ORDER_BY_DATE) {
				$byDate++;
				continue;
			}

			$unitPrice = \amap\SubscriptionPaymentLib::getUnitPricePaid(\amap\Contract::SCHEDULE, $eSubscription['unitPrice'], $eSubscription['number']);

			if(
				$unitPrice === NULL or
				round($eItem['unitPrice'], $decimal) !== round($unitPrice, $decimal)
			) {
				$price++;
			}

		}

		return [$price, $byDate];

	}

	/**
	 * Les échéances de ces souscriptions, leur date par identifiant, par souscription : ce que la
	 * reprise ne doit jamais changer.
	 *
	 * @return array<int, array<int, string>>
	 */
	public function snapshot(\Collection $cSubscription): array {

		$snapshot = array_fill_keys($cSubscription->getIds(), []);

		if($cSubscription->empty()) {
			return $snapshot;
		}

		$cSubscriptionPayment = \amap\SubscriptionPayment::model()
			->select(['id', 'subscription', 'dueAt'])
			->whereSubscription('IN', $cSubscription)
			->sort(['id' => SORT_ASC])
			->getCollection();

		foreach($cSubscriptionPayment as $eSubscriptionPayment) {
			$snapshot[$eSubscriptionPayment['subscription']['id']][$eSubscriptionPayment['id']] = $eSubscriptionPayment['dueAt'];
		}

		return $snapshot;

	}

	/** La garde d'arrivée : une échéance posée, retirée ou déplacée par la reprise la fait lever. */
	public function assertArrival(array $before, array $after): void {

		if($before !== $after) {

			$moved = count(array_filter(array_keys($before + $after), fn(int $subscription) => ($before[$subscription] ?? []) !== ($after[$subscription] ?? [])));

			throw new \Exception('the recovery created, deleted or moved installments of '.$moved.' subscriptions, nothing is written');

		}

	}

	/**
	 * L'écriture d'un Lib qui signale son refus par `fail()` puis rend la main sans lever, sa propre
	 * transaction déjà refermée : le refus se change en exception, que `recover()` annule.
	 */
	public function watch(\Closure $write, string $what): void {

		$fw = new \FailWatch();

		$write();

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('the '.$what.' update refused ('.implode(', ', array_column($fw->get(), 1)).'), nothing is written'));

	}

	/**
	 * Les montants changés, avant puis après, relus dans la transaction, reste ajouté compris : des
	 * montants seuls, qui ne désignent personne.
	 *
	 * @return string[]
	 */
	private function getChanged(\Collection $cSubscriptionPayment): array {

		if($cSubscriptionPayment->empty()) {
			return [];
		}

		$cSubscriptionPaymentAfter = \amap\SubscriptionPayment::model()
			->select(['id', 'amount'])
			->whereId('IN', $cSubscriptionPayment)
			->getCollection(NULL, NULL, 'id');

		$format = fn(?float $amount) => number_format($amount ?? 0.0, 2, ',', ' ');

		$changed = [];

		foreach($cSubscriptionPayment as $id => $eSubscriptionPayment) {

			$amountAfter = $cSubscriptionPaymentAfter[$id]['amount'];

			if($eSubscriptionPayment['amount'] !== $amountAfter) {
				$changed[] = $format($eSubscriptionPayment['amount']).' → '.$format($amountAfter);
			}

		}

		return $changed;

	}

	/** Les fiches dont la cagnotte était fermée et que la reprise a ouverte. */
	private function countOpened(\Collection $cCustomer): int {

		$cCustomerClosed = $cCustomer->find(fn(\selling\Customer $eCustomer) => $eCustomer['wallet'] === NULL);

		if($cCustomerClosed->empty()) {
			return 0;
		}

		return \selling\Customer::model()
			->whereId('IN', $cCustomerClosed)
			->where('wallet IS NOT NULL')
			->count();

	}

};
?>
