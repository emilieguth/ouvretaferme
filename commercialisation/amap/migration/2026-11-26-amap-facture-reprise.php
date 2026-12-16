<?php
return new class extends \data\UpgradeLib {

	/**
	 * Les rythmes de facture « à la fin du contrat » (`at-end`) et « à chaque échéance » (`by-payment`)
	 * ne se posent plus et se lisent au mois (`Contract::getInvoicingEffective()`) : chaque contrat et
	 * chaque souscription qui en porte un passe au mois, par le geste du producteur dans Paramètres,
	 * `ContractLib::update()` ou `SubscriptionLib::update()`, son mode de règlement gardé. Une
	 * dérogation qui ne règle pas sur facture perd son rythme, que l'étape `invoicing.mode` vide hors
	 * de ce mode.
	 *
	 * Sur facture, une souscription n'a plus d'échéance (`Contract::createsPayments()`), et plus rien
	 * ne lit celles que les anciens rythmes posaient : chacune est retirée par le Lib, quel que soit le
	 * statut de la souscription. Une souscription est sur facture selon son mode effectif
	 * (`SubscriptionLib::getPaymentMode()`), seule règle lue ici, par `isInvoiced()`.
	 *
	 * Laissées en place, elles redeviendraient dues le jour où la souscription passe à l'échéancier :
	 * la pose refaite ne reprend que les dates à venir et garde une échéance passée non réglée à sa date
	 * et à son montant (`SubscriptionPaymentLib::synchronizeUpcomingBySubscription()`), et ne repose
	 * jamais une souscription résiliée (`synchronizeByContract()`), ni les deux souscriptions d'un
	 * changement de formule, ni depuis le contrat ni par une dérogation
	 * (`SubscriptionLib::synchronizePayments()`). Le bilan du contrat et l'onglet Règlements les
	 * diraient alors à régler, à une date où l'adhérent n'a été appelé qu'à régler sa facture. Aucun
	 * geste ne rend ensuite à une souscription ses échéances passées, ni ses échéances à une résiliée
	 * ou à une souscription d'un changement de formule, d'où `IRREVERSIBLE`, et `describe()` les compte
	 * avant l'accord.
	 *
	 * Rien n'est écrit, et le script lève, quand une souscription sur facture porte une échéance notée
	 * réglée : la retirer effacerait un règlement, et la garder laisserait une échéance qu'aucun écran
	 * ne montre ni ne permet d'annuler (`SubscriptionPayment::acceptUnpay()`). La lecture qui juge se
	 * fait sous les verrous de la note, dans son ordre (contrats, souscriptions, échéances), avant
	 * toute autre lecture de la transaction : une note posée entre-temps est vue. Un refus arrête
	 * `data/upgrade` sur ce script et sur les suivants, et le `.md` dit qui tranche.
	 *
	 * Seule la base commune porte les AMAP : la démonstration n'en copie aucune (`DemoLib`).
	 */
	// Les valeurs en base et non `Contract::AT_END` ni `Contract::BY_PAYMENT` : refonte-L3 retire ces constantes du
	// modèle, et `data/upgrade` charge encore ce script après lui, à chaque passage.
	const ALIASES = ['at-end', 'by-payment'];

	const IRREVERSIBLE = 'Les échéances non réglées des souscriptions d\'AMAP réglées sur facture, avec leur date et leur montant, sur la base commune. Une souscription qui passe ensuite à l\'échéancier reçoit les dates à venir de son nouveau calendrier, jamais ses dates passées, et une souscription résiliée ou d\'un changement de formule ne reçoit plus rien';

	public function check(): bool {
		return $this->getContracts()->empty();
	}

	public function run(): void {

		$report = $this->recover($this->getContracts());

		echo 'contrats repris '.$report['contracts'].', dérogations reprises '.$report['derogations'].', échéances retirées '.$report['payments']."\n";

	}

	/**
	 * Les contrats à reprendre : ceux qui portent un ancien rythme, ceux d'une souscription qui en porte
	 * un, et ceux d'une souscription sur facture qui a une échéance, réglée ou non. `check()` et
	 * `recover()` lisent cet ensemble et lui seul : une échéance réglée le garde non vide, et le refus
	 * de `recover()` est atteint.
	 */
	public function getContracts(): \Collection {

		$cContract = \amap\Contract::model()
			->select(['id'])
			->whereInvoicing('IN', self::ALIASES)
			->getCollection(NULL, NULL, 'id');

		$cSubscription = \amap\Subscription::model()
			->select(['contract'])
			->whereInvoicing('IN', self::ALIASES)
			->getCollection();

		foreach($cSubscription as $eSubscription) {
			$cContract[$eSubscription['contract']['id']] = $eSubscription['contract'];
		}

		$cSubscriptionWithPayment = \amap\Subscription::model()
			->select(['contract' => ['paymentMode', 'invoicing'], 'paymentMode', 'invoicing'])
			->where(new \amap\SubscriptionPaymentModel()->whereSubscription(new \Sql('m1.id'))->existsSql())
			->getCollection();

		foreach($cSubscriptionWithPayment as $eSubscription) {

			if($this->isInvoiced($eSubscription)) {
				$cContract[$eSubscription['contract']['id']] = new \amap\Contract(['id' => $eSubscription['contract']['id']]);
			}

		}

		return $cContract;

	}

	/**
	 * Ce que `recover()` retirerait de ces contrats, compté sur les échéances des souscriptions sur
	 * facture : `payments`, les échéances non réglées, toutes retirées ; `past`, celles dont la date est
	 * passée, `canceled`, celles d'une souscription résiliée, et `formula`, celles des deux souscriptions
	 * d'un changement de formule (`SubscriptionRequestLib::getReplacedSql()`, `getReplacingSql()`), les
	 * trois qu'aucun geste ne repose, une échéance pouvant compter dans plusieurs ; `paid`, les réglées,
	 * qui font refuser la reprise. `amaps` dit, par identifiant de la structure de l'AMAP, son nom et
	 * ses trois comptes sans retour.
	 *
	 * @return array{payments: int, past: int, canceled: int, formula: int, paid: int, amaps: array<int, array{name: string, past: int, canceled: int, formula: int}>}
	 */
	public function getLoss(\Collection $cContract): array {

		$loss = ['payments' => 0, 'past' => 0, 'canceled' => 0, 'formula' => 0, 'paid' => 0, 'amaps' => []];

		if($cContract->empty()) {
			return $loss;
		}

		$cSubscriptionPayment = \amap\SubscriptionPayment::model()
			->select([
				'dueAt', 'paidAt',
				'subscription' => ['status', 'paymentMode', 'invoicing', 'contract' => ['paymentMode', 'invoicing', 'producer' => ['amap' => ['name']]]]
			])
			->whereSubscription('IN', new \amap\SubscriptionModel()->select('id')->whereContract('IN', $cContract)->getSql())
			->sort(['id' => SORT_ASC])
			->getCollection()
			->find(fn(\amap\SubscriptionPayment $eSubscriptionPayment) => $this->isInvoiced($eSubscriptionPayment['subscription']));

		$cSubscriptionFormula = \amap\Subscription::model()
			->select('id')
			->whereContract('IN', $cContract)
			->where('('.\amap\SubscriptionRequestLib::getReplacedSql().' OR '.\amap\SubscriptionRequestLib::getReplacingSql().')')
			->getCollection(NULL, NULL, 'id');

		$today = \Clock::date();

		foreach($cSubscriptionPayment as $eSubscriptionPayment) {

			if($eSubscriptionPayment['paidAt'] !== NULL) {
				$loss['paid']++;
				continue;
			}

			$loss['payments']++;

			$past = ($eSubscriptionPayment['dueAt'] < $today);
			$canceled = ($eSubscriptionPayment['subscription']['status'] === \amap\Subscription::CANCELED);
			$formula = $cSubscriptionFormula->offsetExists($eSubscriptionPayment['subscription']['id']);

			if($past === FALSE and $canceled === FALSE and $formula === FALSE) {
				continue;
			}

			$eStructureAmap = $eSubscriptionPayment['subscription']['contract']['producer']['amap'];

			$loss['amaps'][$eStructureAmap['id']] ??= ['name' => $eStructureAmap['name'], 'past' => 0, 'canceled' => 0, 'formula' => 0];

			if($past) {
				$loss['past']++;
				$loss['amaps'][$eStructureAmap['id']]['past']++;
			}

			if($canceled) {
				$loss['canceled']++;
				$loss['amaps'][$eStructureAmap['id']]['canceled']++;
			}

			if($formula) {
				$loss['formula']++;
				$loss['amaps'][$eStructureAmap['id']]['formula']++;
			}

		}

		ksort($loss['amaps']);

		return $loss;

	}

	/**
	 * `getLoss()` en lignes, pour l'étape du `.md` que la personne qui déploie lit avant `accept=` : le
	 * compte d'abord, puis une ligne par AMAP. Une échéance passée d'une souscription résiliée compte
	 * dans les deux comptes.
	 */
	public function describe(\Collection $cContract): string {

		$loss = $this->getLoss($cContract);

		$text = 'sans retour passees='.$loss['past'].' resiliees='.$loss['canceled'].' formule='.$loss['formula'].', sur echeances='.$loss['payments'].' retirees, reglees='.$loss['paid']."\n";

		foreach($loss['amaps'] as $id => ['name' => $name, 'past' => $past, 'canceled' => $canceled, 'formula' => $formula]) {
			$text .= 'amap '.$id.' '.$name.' passees='.$past.' resiliees='.$canceled.' formule='.$formula."\n";
		}

		return $text;

	}

	/**
	 * La reprise de ces contrats, dans une seule transaction. Rend ce qu'elle a fait, en nombres, sans
	 * nom ni identifiant : `run()` l'imprime.
	 *
	 * @return array{contracts: int, derogations: int, payments: int}
	 */
	public function recover(\Collection $cContract): array {

		$report = ['contracts' => 0, 'derogations' => 0, 'payments' => 0];

		if($cContract->empty()) {
			return $report;
		}

		\amap\Contract::model()->beginTransaction();

			[$cContractLocked, $cSubscription, $cSubscriptionPayment] = $this->lock($cContract);

			$cSubscriptionPaymentInvoiced = $cSubscriptionPayment->find(fn(\amap\SubscriptionPayment $eSubscriptionPayment) => $this->isInvoiced($cSubscription[$eSubscriptionPayment['subscription']['id']]));

			$paid = $cSubscriptionPaymentInvoiced->find(fn(\amap\SubscriptionPayment $eSubscriptionPayment) => $eSubscriptionPayment['paidAt'] !== NULL)->count();

			if($paid > 0) {

				// Rien n'est encore écrit : `commit()` referme la transaction, et `rollBack()` viderait
				// la pile de l'appelant.
				\amap\Contract::model()->commit();

				throw new \Exception($paid.' paid installments of subscriptions on invoice, nothing is written');

			}

			$cSubscriptionKept = $cSubscription->find(fn(\amap\Subscription $eSubscription) => $this->isInvoiced($eSubscription) === FALSE);
			$before = $this->snapshot($cSubscriptionKept);

			try {

				foreach($cSubscriptionPaymentInvoiced as $eSubscriptionPayment) {
					\amap\SubscriptionPaymentLib::delete($eSubscriptionPayment);
					$report['payments']++;
				}

				foreach($cContractLocked as $eContractLocked) {

					if(in_array($eContractLocked['invoicing'], self::ALIASES, TRUE) === FALSE) {
						continue;
					}

					$eContract = new \amap\Contract(['id' => $eContractLocked['id']]);

					$this->watch(fn() => $eContract->build(['invoicing'], ['invoicing' => \amap\Contract::MONTHLY]), 'contract invoicing');
					$this->watch(fn() => \amap\ContractLib::update($eContract, ['invoicing']), 'contract');

					$report['contracts']++;

				}

				foreach($cSubscription as $eSubscription) {

					if(in_array($eSubscription['invoicing'], self::ALIASES, TRUE) === FALSE) {
						continue;
					}

					$eSubscriptionMonthly = new \amap\Subscription(['id' => $eSubscription['id']]);

					// Le mode se construit avec le rythme, que l'étape `invoicing.mode` lit : il est posté
					// tel qu'il est en base.
					$this->watch(fn() => $eSubscriptionMonthly->build(['paymentMode', 'invoicing'], ['paymentMode' => $eSubscription['paymentMode'], 'invoicing' => \amap\Subscription::MONTHLY]), 'subscription invoicing');

					// Sans `side` : la reprise n'est le geste d'aucun des deux côtés, et personne n'est prévenu.
					$this->watch(fn() => \amap\SubscriptionLib::update($eSubscriptionMonthly, ['paymentMode', 'invoicing']), 'subscription');

					$report['derogations']++;

				}

				$this->assertArrival($cContractLocked, $cSubscriptionKept, $before);

			} catch(\Throwable $e) {

				\amap\Contract::model()->rollBack();

				throw $e;

			}

		\amap\Contract::model()->commit();

		return $report;

	}

	/** La souscription se règle-t-elle sur facture, selon son mode effectif. */
	private function isInvoiced(\amap\Subscription $eSubscription): bool {
		return (\amap\SubscriptionLib::getPaymentMode($eSubscription)[0] === \amap\Contract::INVOICE);
	}

	/**
	 * Les contrats, leurs souscriptions et leurs échéances verrouillés dans l'ordre de la note
	 * (`SubscriptionPaymentLib::hasPaidByModeChange()`), par lectures verrouillées seules : la première
	 * lecture simple fige la vue de la transaction, qui doit voir une note posée pendant qu'un verrou
	 * attendait. Le contrat d'une souscription se pose donc depuis sa lecture verrouillée, et non par
	 * une sélection imbriquée.
	 *
	 * Toutes les souscriptions des contrats sont prises, de tout statut et de tout mode : la garde
	 * d'arrivée compte aussi celles que la reprise ne doit pas toucher.
	 */
	private function lock(\Collection $cContract): array {

		$cContractLocked = \amap\Contract::model()
			->select(['id', 'paymentMode', 'invoicing'])
			->whereId('IN', $cContract)
			->sort(['id' => SORT_ASC])
			->option('for-update')
			->getCollection(NULL, NULL, 'id');

		$cSubscription = \amap\Subscription::model()
			->select(['id', 'contract', 'paymentMode', 'invoicing'])
			->whereContract('IN', $cContractLocked)
			->sort(['id' => SORT_ASC])
			->option('for-update')
			->getCollection(NULL, NULL, 'id');

		foreach($cSubscription as $eSubscription) {
			$eSubscription['contract'] = $cContractLocked[$eSubscription['contract']['id']];
		}

		$cSubscriptionPayment = $cSubscription->empty()
			? new \Collection()
			: \amap\SubscriptionPayment::model()
				->select(['id', 'subscription', 'paidAt'])
				->whereSubscription('IN', $cSubscription)
				->sort(['id' => SORT_ASC])
				->option('for-update')
				->getCollection(NULL, NULL, 'id');

		return [$cContractLocked, $cSubscription, $cSubscriptionPayment];

	}

	/**
	 * Les échéances de ces souscriptions, par souscription, chacune par identifiant avec sa date, ses
	 * montants et son règlement : ce que la reprise ne doit jamais changer.
	 *
	 * @return array<int, array<int, array>>
	 */
	public function snapshot(\Collection $cSubscription): array {

		$snapshot = array_fill_keys($cSubscription->getIds(), []);

		if($cSubscription->empty()) {
			return $snapshot;
		}

		$cSubscriptionPayment = \amap\SubscriptionPayment::model()
			->select(['id', 'subscription', 'dueAt', 'amount', 'amountCalled', 'paidAt'])
			->whereSubscription('IN', $cSubscription)
			->sort(['id' => SORT_ASC])
			->getCollection();

		foreach($cSubscriptionPayment as $eSubscriptionPayment) {
			$snapshot[$eSubscriptionPayment['subscription']['id']][$eSubscriptionPayment['id']] = [
				$eSubscriptionPayment['dueAt'],
				$eSubscriptionPayment['amount'],
				$eSubscriptionPayment['amountCalled'],
				$eSubscriptionPayment['paidAt']
			];
		}

		return $snapshot;

	}

	/**
	 * La garde d'arrivée, relue dans la transaction : plus aucun ancien rythme ni aucune échéance sur
	 * facture sur ces contrats, et les échéances des souscriptions qui ne sont pas sur facture,
	 * `$cSubscriptionKept`, telles qu'avant. Sinon elle lève, et `recover()` annule tout.
	 */
	public function assertArrival(\Collection $cContract, \Collection $cSubscriptionKept, array $before): void {

		$aliases = \amap\Contract::model()
				->whereId('IN', $cContract)
				->whereInvoicing('IN', self::ALIASES)
				->count() +
			\amap\Subscription::model()
				->whereContract('IN', $cContract)
				->whereInvoicing('IN', self::ALIASES)
				->count();

		$cSubscriptionRead = \amap\Subscription::model()
			->select(['id', 'paymentMode', 'invoicing', 'contract' => ['paymentMode', 'invoicing']])
			->whereContract('IN', $cContract)
			->getCollection(NULL, NULL, 'id');

		$cSubscriptionInvoiced = $cSubscriptionRead->find(fn(\amap\Subscription $eSubscription) => $this->isInvoiced($eSubscription));

		$payments = $cSubscriptionInvoiced->empty()
			? 0
			: \amap\SubscriptionPayment::model()
				->whereSubscription('IN', $cSubscriptionInvoiced)
				->count();

		$after = $this->snapshot($cSubscriptionKept);

		$changed = count(array_filter(array_keys($before), fn(int $subscription) => $after[$subscription] !== $before[$subscription]));

		if($aliases > 0 or $payments > 0 or $changed > 0) {
			throw new \Exception('the recovery left '.$aliases.' former rhythms, '.$payments.' installments on invoice and '.$changed.' changed schedules, nothing is written');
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

};
?>
