<?php
return new class extends \data\UpgradeLib {

	/**
	 * Sous l'échéancier, les échéances à venir se partagent à l'euro
	 * (`SubscriptionPaymentLib::splitByEuro()`) : le 2026-11-25, 100 € en 3 faisaient 34, 33 et 33 €
	 * et non plus 33,33, 33,33 et 33,34 € ; depuis le 2026-12-08, 33, 33 et 34 €. Le recalcul de chaque
	 * geste repartage les échéances à venir, donc sans reprise un échéancier signé changeait au premier
	 * geste venu : le script les a toutes repartagées le 2026-11-26, par le même recalcul
	 * (`SubscriptionPaymentLib::recalculateBySubscriptions()`).
	 *
	 * Il prend les souscriptions signées au mode effectif de l'échéancier qui ont une échéance à venir
	 * non réglée, du jour comprise. Une échéance réglée garde le montant versé, une échéance passée
	 * celui auquel l'adhérent a été appelé : la garde d'arrivée (`assertArrival()`) lève si le recalcul
	 * change l'une d'elles, ou s'il pose, retire ou déplace une échéance, sur ces souscriptions comme
	 * sur celles qu'un changement de formule leur relie, que le recalcul reprend avec elles.
	 *
	 * La lecture et l'écriture se font sous les verrous de la note, dans son ordre (contrats,
	 * souscriptions, fiches, échéances), avant toute autre lecture de la transaction : une note posée
	 * pendant la reprise attend qu'elle finisse, puis lit le montant repartagé.
	 *
	 * Seule la base commune porte les AMAP : la démonstration n'en copie aucune (`DemoLib`).
	 *
	 * Le contrôle rend TRUE sans lire la base (réécrit le 2026-12-08, lot echeances-egales). Depuis
	 * ce lot, toutes les échéances valent l'euro inférieur et la dernière porte l'écart, et un
	 * échéancier déjà signé garde ses montants jusqu'au premier geste qui le repartage : un échéancier
	 * à centimes, à l'euro de 2026-11-25 ou de ce lot, est un état que le produit admet, et le script
	 * n'a plus rien à reconnaitre. Un contrôle qui lirait les montants pourrait redevenir faux par un
	 * geste du produit (une échéance réglée d'avance à centimes, un dû changé, puis la note annulée), et
	 * `run()` repartagerait alors tous les anciens échéanciers au déploiement suivant. Une base jamais
	 * jouée garde ainsi ses échéanciers à centimes, que le premier geste sur chacun repartage.
	 */
	public function check(): bool {

		return TRUE;

	}

	public function run(): void {

		$report = $this->recover($this->getSubscriptions());

		echo 'souscriptions repartagées '.$report['subscriptions']."\n";
		echo 'échéances changées '.count($report['changed']).($report['changed'] === [] ? '' : ' ('.implode(', ', $report['changed']).')')."\n";

	}

	/** Les souscriptions signées au mode effectif de l'échéancier qui ont une échéance à venir non réglée. */
	public function getSubscriptions(): \Collection {

		$cSubscriptionUpcoming = \amap\SubscriptionPayment::model()
			->select(['subscription'])
			->whereDueAt('>=', \Clock::date())
			->wherePaidAt(NULL)
			->getColumn('subscription');

		if($cSubscriptionUpcoming->empty()) {
			return new \Collection();
		}

		return \amap\Subscription::model()
			->select(['id', 'paymentMode', 'invoicing', 'contract' => ['paymentMode', 'invoicing']])
			->whereId('IN', $cSubscriptionUpcoming)
			->whereStatus(\amap\Subscription::SIGNED)
			->sort(['id' => SORT_ASC])
			->getCollection(NULL, NULL, 'id')
			->find(fn(\amap\Subscription $eSubscription) => \amap\Contract::isScheduleMode(\amap\SubscriptionLib::getPaymentMode($eSubscription)[0]));

	}

	/**
	 * La reprise de ces souscriptions, dans une seule transaction. Rend ce qu'elle a fait, en nombres
	 * et en montants, sans nom ni identifiant : `run()` l'imprime.
	 *
	 * @return array{subscriptions: int, changed: string[]}
	 */
	public function recover(\Collection $cSubscription): array {

		$report = ['subscriptions' => 0, 'changed' => []];

		if($cSubscription->empty()) {
			return $report;
		}

		\amap\Contract::model()->beginTransaction();

			$cSubscriptionLocked = $this->lock($cSubscription);

			$before = $this->snapshot($cSubscriptionLocked);

			try {

				$cSubscriptionPaymentChanged = \amap\SubscriptionPaymentLib::getChangedBySubscriptions($cSubscription);

				\amap\SubscriptionPaymentLib::recalculateBySubscriptions($cSubscription);

				$this->assertArrival($before, $this->snapshot($cSubscriptionLocked));

			} catch(\Throwable $e) {

				\amap\Contract::model()->rollBack();

				throw $e;

			}

		\amap\Contract::model()->commit();

		$format = fn(?float $amount) => number_format($amount ?? 0.0, 2, ',', ' ');

		$report['subscriptions'] = $cSubscription->count();

		// Une échéance dont seul le montant d'appel change n'a pas de montant à dire.
		foreach($cSubscriptionPaymentChanged as $eSubscriptionPayment) {

			if($eSubscriptionPayment['amountWritten'] !== $eSubscriptionPayment['amount']) {
				$report['changed'][] = $format($eSubscriptionPayment['amountWritten']).' → '.$format($eSubscriptionPayment['amount']);
			}

		}

		return $report;

	}

	/**
	 * Les contrats de ces souscriptions, toutes leurs souscriptions, leurs fiches et leurs échéances,
	 * verrouillés dans l'ordre de la note (`SubscriptionPaymentLib::hasPaidByModeChange()`, que
	 * `ContractLib::update()` reprend), par lectures verrouillées seules : la première lecture simple
	 * fige la vue de la transaction, qui doit voir une note posée pendant qu'un verrou attendait.
	 *
	 * Toutes les souscriptions des contrats sont prises : celle qu'un changement de formule relie à une
	 * souscription reprise est du même contrat, le recalcul la reprend, et la garde d'arrivée la compte.
	 * Les échéances sont verrouillées et non gardées : `snapshot()` les relit derrière ces verrous.
	 *
	 * @return \Collection les souscriptions verrouillées
	 */
	private function lock(\Collection $cSubscription): \Collection {

		$cContractLocked = \amap\Contract::model()
			->select(['id'])
			->whereId('IN', array_values(array_unique($cSubscription->getColumnCollection('contract')->getIds())))
			->sort(['id' => SORT_ASC])
			->option('for-update')
			->getCollection(NULL, NULL, 'id');

		$cSubscriptionLocked = \amap\Subscription::model()
			->select(['id', 'customerProducer'])
			->whereContract('IN', $cContractLocked)
			->sort(['id' => SORT_ASC])
			->option('for-update')
			->getCollection(NULL, NULL, 'id');

		\selling\Customer::model()
			->select(['id'])
			->whereId('IN', array_values(array_unique($cSubscriptionLocked->getColumnCollection('customerProducer')->getIds())))
			->sort(['id' => SORT_ASC])
			->option('for-update')
			->getCollection();

		\amap\SubscriptionPayment::model()
			->select(['id'])
			->whereSubscription('IN', $cSubscriptionLocked)
			->sort(['id' => SORT_ASC])
			->option('for-update')
			->getCollection();

		return $cSubscriptionLocked;

	}

	/**
	 * Les échéances de ces souscriptions par identifiant : leur souscription, leur date et leur
	 * règlement, et pour une échéance réglée ou passée, son montant et son montant d'appel, que la
	 * reprise ne doit jamais changer. Une échéance à venir porte `NULL` aux deux : son montant est ce
	 * que la reprise repartage.
	 *
	 * @return array<int, array{subscription: int, dueAt: string, paidAt: ?string, fixed: bool, amount: ?float, amountCalled: ?float}>
	 */
	public function snapshot(\Collection $cSubscription): array {

		if($cSubscription->empty()) {
			return [];
		}

		$cSubscriptionPayment = \amap\SubscriptionPayment::model()
			->select(['id', 'subscription', 'dueAt', 'amount', 'amountCalled', 'paidAt'])
			->whereSubscription('IN', $cSubscription)
			->sort(['id' => SORT_ASC])
			->getCollection();

		$snapshot = [];

		foreach($cSubscriptionPayment as $eSubscriptionPayment) {

			$fixed = ($eSubscriptionPayment['paidAt'] !== NULL or $eSubscriptionPayment['dueAt'] < \Clock::date());

			$snapshot[$eSubscriptionPayment['id']] = [
				'subscription' => $eSubscriptionPayment['subscription']['id'],
				'dueAt' => $eSubscriptionPayment['dueAt'],
				'paidAt' => $eSubscriptionPayment['paidAt'],
				'fixed' => $fixed,
				'amount' => $fixed ? $eSubscriptionPayment['amount'] : NULL,
				'amountCalled' => $fixed ? $eSubscriptionPayment['amountCalled'] : NULL
			];

		}

		return $snapshot;

	}

	/**
	 * La garde d'arrivée : une échéance posée, retirée ou déplacée, ou une échéance réglée ou passée
	 * dont le montant, le montant d'appel ou le règlement change, fait lever la reprise. Une reprise
	 * qui passe minuit entre les deux relevés voit une échéance du jour devenir passée et lève : rien
	 * n'est écrit, et elle se rejoue.
	 */
	public function assertArrival(array $before, array $after): void {

		$moved = 0;
		$fixed = 0;

		foreach(array_keys($before + $after) as $id) {

			if(
				isset($before[$id], $after[$id]) === FALSE or
				$before[$id]['subscription'] !== $after[$id]['subscription'] or
				$before[$id]['dueAt'] !== $after[$id]['dueAt']
			) {
				$moved++;
			} else if($before[$id] !== $after[$id]) {
				$fixed++;
			}

		}

		if($moved > 0 or $fixed > 0) {
			throw new \Exception('the recovery created, deleted or moved '.$moved.' installments and changed '.$fixed.' paid or past installments, nothing is written');
		}

	}

};
?>
