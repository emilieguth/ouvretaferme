<?php
namespace amap;

/**
 * Le décor partagé par `SaleCreatedOnce.t.php` et `SaleCreatedInit.t.php` : la scène de
 * `SubscriptionFixtureTest` servie par le cron ou par le geste du producteur, et la lecture des lignes
 * d'engagement et des ventes de chaque date.
 */
abstract class SaleCreatedFixtureTest extends SubscriptionFixtureTest {

	/**
	 * Une commande par date sur deux dates, dont la première est servie par le geste du producteur.
	 */
	protected function orderedAndServed(): array {

		$this->connect(self::USER);

		$this->setClock('2026-06-01 10:00:00');

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);
		[, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		$eProducer = $this->producer($eContract);
		[$eDistributionFirst, $eDistributionSecond] = [$this->nth($cDistribution, 0), $this->nth($cDistribution, 1)];

		$eSubscription = $this->engageGrid($eStructureAmap, $eContract, $eCustomer, $ePoint, [
			$eDistributionFirst['id'].'_'.$eProduct['id'] => '2',
			$eDistributionSecond['id'].'_'.$eProduct['id'] => '1'
		]);

		$this->serve($eProducer, $eDistributionFirst);

		return [$eProducer, $eDistributionFirst, $eSubscription];

	}

	/**
	 * Les dates closes de la souscription relue, comme la page de la grille les prépare.
	 */
	protected function closedOf(Subscription $eSubscription): array {

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id']);
		$cSubscriptionDistributionRead = SubscriptionDistributionLib::getBySubscription($eSubscriptionRead);
		SubscriptionDistributionLib::fillInContract($eSubscriptionRead, $cSubscriptionDistributionRead);
		SubscriptionDistributionProductLib::prepareOrder($eSubscriptionRead, $cSubscriptionDistributionRead);

		return $eSubscriptionRead['closed'];

	}

	/**
	 * Une souscription engagée sur toutes les dates de la scène, et le premier passage du cron au
	 * délai de la première date, qui y crée la vente. Rend le producteur, cette date, les dates de
	 * la scène, la souscription, puis l'AMAP, le contrat, le produit et le point de la scène.
	 */
	protected function served(): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProduct, $ePoint, $cDistribution);

		$this->setClock($this->opening($eDistribution, -3).' 01:00:00');

		$this->run($cDistribution);

		return [$eProducer, $eDistribution, $cDistribution, $eSubscription, $eStructureAmap, $eContract, $eProduct, $ePoint];

	}

	/**
	 * Le geste du producteur sur une date, qui dit s'il a créé ou complété une vente : un refus,
	 * `salesNone` ou `salesVat`, dit qu'il n'a rien servi.
	 */
	protected function serve(Producer $eProducer, Distribution $eDistribution): bool {

		$fw = new \FailWatch();

		SaleLib::createByDistribution($eProducer, $eDistribution);

		return $fw->ok();

	}

	/** L'absence de la souscription sur cette date, reportée sur l'autre. */
	protected function absent(Subscription $eSubscription, Distribution $eDistribution, Distribution $eDistributionHost): void {

		$fw = new \FailWatch();

		SubscriptionDistributionLib::absent($this->lineOn($eSubscription, $eDistribution), ['postponedTo' => (string)$eDistributionHost['id']]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('absence refusée : '.json_encode($fw->get())));

	}

	/** L'annulation de la date par le bureau, avec la garde de ses ventes. */
	protected function cancel(Distribution $eDistribution): void {

		$cDistributionRead = DistributionLib::getByIds([$eDistribution['id']]);

		$fw = new \FailWatch();
		DistributionLib::prepareCancelCollection($cDistributionRead);
		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('annulation refusée : '.json_encode($fw->get())));

		DistributionLib::cancelCollection($cDistributionRead);

	}

	/** La ligne d'engagement de la souscription sur cette date, relue entière. */
	protected function lineOn(Subscription $eSubscription, Distribution $eDistribution): SubscriptionDistribution {

		return $this->inStructure($eDistribution['amap'], fn() => SubscriptionDistribution::model()
			->select(SubscriptionDistribution::getSelection())
			->whereSubscription($eSubscription)
			->whereDistribution($eDistribution)
			->get());

	}

	/** Les paniers vendus sur cette date, lignes annulées exclues. */
	protected function numberOn(Distribution $eDistribution): float {

		return array_sum(\selling\Item::model()
			->select('number')
			->whereShopDate($eDistribution['shopDate'])
			->whereStatus('!=', \selling\Sale::CANCELED)
			->getColumn('number'));

	}

	/** Les lignes vendues sur cette date, produit et quantité. */
	protected function itemsOn(Distribution $eDistribution): array {

		return \selling\Item::model()
			->select(['product', 'number'])
			->whereShopDate($eDistribution['shopDate'])
			->whereStatus('!=', \selling\Sale::CANCELED)
			->getCollection()
			->makeArray(fn(\selling\Item $eItem) => [$eItem['product']['id'], (float)$eItem['number']]);

	}

	/** Le cron sur les dates de la scène, sans membre connecté, comme dans `SaleDue::run()`. */
	protected function run(\Collection $cDistribution): void {

		$cDistributionDue = DistributionLib::getForSales()->find(fn(Distribution $eDistribution) => $cDistribution->offsetExists($eDistribution['id']));

		\shop\ShareLib::clearCache(\shop\ShopLib::getByAmap($cDistribution->first()['amap']));

		\user\ConnectionLib::setOnline(new \user\User());

		try {
			SaleLib::createDueByDistributions($cDistributionDue);
		} finally {
			$this->connect($this->userProducer);
		}

	}

	/** Le jour d'ouverture des commandes d'une date, décalé de `$days` jours. */
	protected function opening(Distribution $eDistribution, int $days): string {

		$orderStartAt = \shop\Date::model()
			->select('orderStartAt')
			->whereId($eDistribution['shopDate'])
			->get()['orderStartAt'];

		return new \DateTimeImmutable(substr($orderStartAt, 0, 10))->modify(($days >= 0 ? '+' : '').$days.' days')->format('Y-m-d');

	}

	/** La vente relue entière, comme la page de suppression la charge. */
	protected function read(\selling\Sale $eSale): \selling\Sale {

		return \selling\Sale::model()
			->select(\selling\Sale::getSelection())
			->whereId($eSale)
			->get();

	}

	/** Les ventes de cette date chez ce producteur, annulées comprises. */
	protected function sales(Producer $eProducer, Distribution $eDistribution): \Collection {

		return \selling\Sale::model()
			->select(['id', 'preparationStatus'])
			->whereStructure($eProducer['producer'])
			->whereShopDate($eDistribution['shopDate'])
			->sort('id')
			->getCollection();

	}

}
?>
