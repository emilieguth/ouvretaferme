<?php
namespace amap;

/**
 * Ce que « Choisir des producteurs » d'une date pose sur la case figée d'un producteur, d'où la ligne
 * tire sa raison (`DistributionHolderLib::getChoicesByDistribution()`) :
 *
 * 1. une date tenue dont le seul adhérent est absent est figée sans panier, avec son absence, une date
 *    dont la vente n'existe plus est figée sans panier ni absence, et une date où il garde son panier
 *    se lit avec lui ;
 * 2. une livraison reportée sur une date antérieure se lit avancée, et reportée sur une date
 *    postérieure, non.
 *
 * Décor : `SubscriptionFixtureTest`, un producteur qui tient toutes les dates de la saison et un
 * contrat ouvert sur elles.
 *
 * Lancement : dev/test package=amap file=DistributionUpdateHoldersLock
 */
class DistributionUpdateHoldersLockTest extends SubscriptionFixtureTest {

	public function testAbsentOnlyDateHasNoBasket(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4);

		$eProducer = $this->producer($eContract);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProduct, $ePoint, $cDistribution);

		$this->absent($eSubscription, $this->nth($cDistribution, 0), $this->nth($cDistribution, 1));
		$this->unserve($eSubscription, $this->nth($cDistribution, 3));

		$this->connect(self::USER);

		$eDistributionHolderAbsent = $this->choice($this->nth($cDistribution, 0), $eProducer);
		$eDistributionHolderKept = $this->choice($this->nth($cDistribution, 2), $eProducer);
		$eDistributionHolderUnserved = $this->choice($this->nth($cDistribution, 3), $eProducer);

		$this->assertEquals(
			[[TRUE, FALSE, TRUE], [TRUE, TRUE, FALSE], [TRUE, FALSE, FALSE]],
			[
				[$eDistributionHolderAbsent['served'], $eDistributionHolderAbsent['basket'], $eDistributionHolderAbsent['absence']],
				[$eDistributionHolderKept['served'], $eDistributionHolderKept['basket'], $eDistributionHolderKept['absence']],
				[$eDistributionHolderUnserved['served'], $eDistributionHolderUnserved['basket'], $eDistributionHolderUnserved['absence']]
			],
			'la date de l\'adhérent absent se lit avec un panier ou sans son absence, celle où il garde son panier sans lui, ou celle dont la vente n\'existe plus avec un panier'
		);

	}

	public function testAdvancedDeliveryIsRead(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4);

		$eProducer = $this->producer($eContract);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProduct, $ePoint, $cDistribution);

		$this->postpone($eProducer, $eSubscription, $this->nth($cDistribution, 1), $this->nth($cDistribution, 0));
		$this->postpone($eProducer, $eSubscription, $this->nth($cDistribution, 2), $this->nth($cDistribution, 3));

		$this->connect(self::USER);

		$eDistributionHolderAdvanced = $this->choice($this->nth($cDistribution, 1), $eProducer);
		$eDistributionHolderPostponed = $this->choice($this->nth($cDistribution, 2), $eProducer);

		$this->assertEquals(
			[[$this->nth($cDistribution, 0)['id'], TRUE], [$this->nth($cDistribution, 3)['id'], FALSE]],
			[
				[$eDistributionHolderAdvanced['postponedTo']['id'], $eDistributionHolderAdvanced['advanced']],
				[$eDistributionHolderPostponed['postponedTo']['id'], $eDistributionHolderPostponed['advanced']]
			],
			'la livraison avancée se lit reportée, ou celle qui est reportée se lit avancée'
		);

	}

	/** La désignation que le panneau de la date pose sur la case du producteur, telle que la page la prépare. */
	private function choice(Distribution $eDistribution, Producer $eProducer): DistributionHolder {

		$action = $this->executePageAction('amap/distribution:updateHolders', ['id' => $eDistribution['id']], 'GET');

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)->cProducer[$eProducer['id']]['eDistributionHolder'];

	}

	/**
	 * L'absence posée par écriture directe, comme `HeldDeckTest::absent()` : `build()` aurait vérifié
	 * que la date d'accueil appartient au contrat, ce que le décor garantit par construction.
	 */
	private function absent(Subscription $eSubscription, Distribution $eDistribution, Distribution $eDistributionHost): void {

		$eSubscriptionDistribution = SubscriptionDistribution::model()
			->select(SubscriptionDistribution::getSelection())
			->whereSubscription($eSubscription)
			->whereDistribution($eDistribution)
			->get();

		$eSubscriptionDistribution['status'] = SubscriptionDistribution::ABSENT;
		$eSubscriptionDistribution['postponedTo'] = $eDistributionHost;

		SubscriptionDistributionLib::update($eSubscriptionDistribution, ['status', 'postponedTo']);

	}

	/**
	 * La vente de la date marquée née puis disparue, par écriture directe : `saleCreatedAt` posé sans
	 * aucune ligne de vente, l'état que laisse une vente que le producteur a supprimée
	 * (`SubscriptionDistribution::getUnservedSql()`). `build()` ne construit pas cette marque, que seule
	 * la passe des ventes écrit (`markSaleCreated()`).
	 */
	private function unserve(Subscription $eSubscription, Distribution $eDistribution): void {

		$eSubscriptionDistribution = SubscriptionDistribution::model()
			->select(SubscriptionDistribution::getSelection())
			->whereSubscription($eSubscription)
			->whereDistribution($eDistribution)
			->get();

		$eSubscriptionDistribution['saleCreatedAt'] = \Clock::datetime();

		SubscriptionDistributionLib::update($eSubscriptionDistribution, ['saleCreatedAt']);

	}

	/**
	 * La livraison du producteur reportée par écriture directe, sans `cancelDelivery()` ni ses
	 * e-mails, éprouvés par `DistributionHolderCancelTest` : seuls l'état de la désignation et la date
	 * d'accueil de la ligne comptent ici, et `build()` n'a rien à vérifier sur un état ni sur une date
	 * d'accueil que le décor choisit parmi les dates du contrat.
	 */
	private function postpone(Producer $eProducer, Subscription $eSubscription, Distribution $eDistribution, Distribution $eDistributionHost): void {

		$eDistributionHolder = DistributionHolder::model()
			->select('id')
			->whereProducer($eProducer)
			->whereDistribution($eDistribution)
			->get();
		$eDistributionHolder['status'] = DistributionHolder::POSTPONED;
		DistributionHolderLib::update($eDistributionHolder, ['status']);

		$eSubscriptionDistribution = SubscriptionDistribution::model()
			->select(SubscriptionDistribution::getSelection())
			->whereSubscription($eSubscription)
			->whereDistribution($eDistribution)
			->get();
		$eSubscriptionDistribution['postponedTo'] = $eDistributionHost;
		SubscriptionDistributionLib::update($eSubscriptionDistribution, ['postponedTo']);

	}

}
?>
