<?php
return new class extends \data\UpgradeLib {

	/**
	 * Les bornes d'une saison de paniers passent des distributions aux absences
	 * (`2026-11-25-amap-absences`). Sur une saison de T distributions, un minimum de distributions
	 * devient un maximum d'absences de T moins lui, borné à 0, et un maximum de distributions un
	 * minimum d'absences de T moins lui, vide sous 1, puis les deux bornes en distributions se vident.
	 * T est le jeu du contrat que lisaient les anciennes bornes (`ContractLib::getDistributionsByContract()`).
	 * Les bornes passent par `build()` et `ContractLib::update()`, comme dans Paramètres.
	 *
	 * Chaque souscription signée d'une saison reçoit ses deux nombres par le calcul de la signature
	 * (`SubscriptionLib::prepareAbsences()`), sur les dates qu'elle retient. Celle qu'un changement de
	 * formule a ouverte les reprend de l'ancienne (`SubscriptionLib::prepareAbsencesChanged()`), après
	 * elle : les souscriptions se reprennent dans l'ordre de leur identifiant. Elles passent avant les
	 * contrats, dont le minimum d'absences se recompte sur leurs nombres (`absencesMin.locked`).
	 *
	 * Un refus de l'un ou de l'autre lève et n'écrit rien : une souscription signée qui compte moins
	 * d'absences que le minimum traduit a gagné des dates depuis sa signature, et le `.md` dit ce qui
	 * lève le refus.
	 *
	 * Seule la base commune porte les AMAP : la démonstration n'en copie aucune (`DemoLib`).
	 */
	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(
				\data\SchemaLib::hasColumn($base, 'amapContract', 'distributionsMin') and
				(int)\amap\Contract::model()->pdo()->selectUnique('SELECT COUNT(*) FROM `'.$base.'`.`amapContract` WHERE profile = \''.\amap\Contract::SEASON_BASKET.'\' AND (distributionsMin IS NOT NULL OR distributionsMax IS NOT NULL)') > 0
			) {
				return FALSE;
			}

			if(
				\data\SchemaLib::hasColumn($base, 'amapSubscription', 'absencesSigned') and
				(int)\amap\Contract::model()->pdo()->selectUnique('SELECT COUNT(*) FROM `'.$base.'`.`amapSubscription` s JOIN `'.$base.'`.`amapContract` c ON s.contract = c.id WHERE s.status = \''.\amap\Subscription::SIGNED.'\' AND c.profile = \''.\amap\Contract::SEASON_BASKET.'\' AND s.absencesSigned IS NULL') > 0
			) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		$cContract = $this->getContracts();
		$cSubscription = $this->getSubscriptions();

		\amap\Subscription::model()->beginTransaction();

			try {

				foreach($cSubscription as $eSubscription) {
					$this->recoverSubscription($eSubscription);
				}

				foreach($cContract as $eContract) {
					$this->recoverContract($eContract);
				}

			} catch(\Throwable $e) {

				\amap\Subscription::model()->rollBack();

				throw $e;

			}

		\amap\Subscription::model()->commit();

		echo 'contrats repris '.$cContract->count().', souscriptions reprises '.$cSubscription->count()."\n";

	}

	/**
	 * Les saisons de paniers bornées en distributions, avec ce que `build()` et
	 * `ContractLib::update()` lisent du contrat (producteur, période).
	 */
	public function getContracts(): \Collection {

		return \amap\Contract::model()
			->select(\amap\Contract::getSelection())
			->whereProfile(\amap\Contract::SEASON_BASKET)
			->where('distributionsMin IS NOT NULL OR distributionsMax IS NOT NULL')
			->getCollection();

	}

	/** Les souscriptions signées d'une saison de paniers qui n'ont pas leurs nombres, par identifiant. */
	public function getSubscriptions(): \Collection {

		return \amap\Subscription::model()
			->select(['id'])
			->join(\amap\Contract::model(), 'm1.contract = m2.id')
			->where('m1.status', \amap\Subscription::SIGNED)
			->where('m2.profile', \amap\Contract::SEASON_BASKET)
			->where('m1.absencesSigned IS NULL')
			->sort(['m1.id' => SORT_ASC])
			->getCollection();

	}

	protected function recoverContract(\amap\Contract $eContract): void {

		$eContract['cDistribution'] = \amap\ContractLib::getDistributionsByContract($eContract);
		$eContract['absencesMin'] = NULL;

		$total = $eContract['cDistribution']->count();

		$input = [
			'absencesMax' => ($eContract['distributionsMin'] === NULL) ? '' : max(0, $total - $eContract['distributionsMin']),
			'absencesMin' => ($eContract['distributionsMax'] === NULL or $total - $eContract['distributionsMax'] < 1) ? '' : $total - $eContract['distributionsMax'],
			'distributionsMin' => '',
			'distributionsMax' => '',
		];

		$properties = array_keys($input);

		$this->watch(fn() => $eContract->build($properties, $input), 'contract bounds');
		$this->watch(fn() => \amap\ContractLib::update($eContract, $properties), 'contract');

	}

	protected function recoverSubscription(\amap\Subscription $eSubscription): void {

		$e = $this->getSubscription($eSubscription);

		$eSubscriptionRequest = \amap\SubscriptionRequest::model()
			->select(['subscription'])
			->whereSubscriptionNew($e)
			->whereType(\amap\SubscriptionRequest::CHANGE)
			->whereStatus(\amap\SubscriptionRequest::ACCEPTED)
			->get();

		if($eSubscriptionRequest->empty()) {
			$this->prepareSigned($e);
		} else {

			// L'ancienne a été reprise avant elle quand elle est restée signée, son identifiant étant plus
			// petit ; résiliée depuis, elle n'est pas reprise et ses nombres se calculent ici sans être
			// écrits.
			$eSubscriptionFrom = $this->getSubscription($eSubscriptionRequest['subscription']);

			if($eSubscriptionFrom['absencesSigned'] === NULL) {
				$this->prepareSigned($eSubscriptionFrom);
			}

			\amap\SubscriptionLib::prepareAbsencesChanged($e, $eSubscriptionFrom, \amap\SubscriptionDistributionLib::getBySubscription($eSubscriptionFrom), $e['startAt']);

		}

		\amap\SubscriptionLib::update($e, ['absencesSigned', 'absencesBefore']);

	}

	protected function getSubscription(\amap\Subscription $eSubscription): \amap\Subscription {

		return \amap\Subscription::model()
			->select(['id', 'startAt', 'endAt', 'absencesSigned', 'absencesBefore', 'contract' => \amap\Contract::getSelection()])
			->whereId($eSubscription)
			->get();

	}

	/** Les deux nombres de la signature, sur les dates que la souscription retient (lignes de tout statut). */
	protected function prepareSigned(\amap\Subscription $e): void {

		$e['cDistributionContract'] = \amap\SubscriptionLib::getDistributionsOffered($e['contract']);

		$distributionsKept = [];

		foreach(\amap\SubscriptionDistributionLib::getBySubscription($e) as $eSubscriptionDistribution) {
			$distributionsKept[] = $eSubscriptionDistribution['distribution']['id'];
		}

		\amap\SubscriptionLib::prepareAbsences($e, $distributionsKept);

	}

	/**
	 * L'écriture d'un Lib qui signale son refus par `fail()` puis rend la main sans lever : le refus se
	 * change en exception, que `run()` annule.
	 */
	protected function watch(\Closure $write, string $what): void {

		$fw = new \FailWatch();

		$write();

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('the '.$what.' update refused ('.implode(', ', array_column($fw->get(), 1)).'), nothing is written'));

	}

};
?>
