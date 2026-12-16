<?php
namespace amap;

/**
 * La résiliation d'une souscription par son producteur (`SubscriptionLib::cancel()`, arbitrage
 * sur G9-25).
 *
 * Ce qui s'y prouve :
 * 1. une souscription résiliée avant sa première date perd toutes ses dates ;
 * 2. le panneau de résiliation ne propose que les dates d'après le début de la souscription ;
 * 3. le second geste d'un double clic, sur une borne antérieure, n'écrit rien : la borne retenue
 *    reste, et les dates qu'elle garde avec elle.
 *
 * Décor : `BalanceFixtureTest`, la saison de huit semaines à 12,50 € réglée par la cagnotte.
 *
 * Lancement : dev/test package=amap file=SubscriptionCancelProducer
 */
class SubscriptionCancelProducerTest extends BalanceFixtureTest {

	public function testACancelBeforeTheFirstDateLosesAllDates(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, , $cDistribution] = $this->closeScene('Camille');
		// Sans la première date : une souscription qui commence plus tard se résilie sur son début et
		// les perd toutes (`BalanceProducerTest`), sept paniers à 12,50 €.
		$eSubscriptionHugo = $this->engage($this->sceneAmap, $eContract, $this->customer($this->sceneAmap, 'Hugo'), $this->sceneProduct, $this->scenePoint, $cDistribution, array_values(array_diff($cDistribution->getIds(), [$this->nth($cDistribution, 0)['id']])));

		$this->cancelSubscription($eSubscriptionHugo, NULL);

		$this->assertEquals(0, SubscriptionDistribution::model()->whereSubscription($eSubscriptionHugo)->count(), 'la résiliation de Hugo avant sa première date garde une date');

	}

	public function testThePanelOnlyOffersDatesFromTheStart(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, , $cDistribution] = $this->closeScene('Camille');
		// Hugo commence à la deuxième date : la première est au calendrier du contrat, mais la
		// résiliation la refuserait comme dernière prise (`Subscription::endAt.consistency`).
		$eSubscriptionHugo = $this->engage($this->sceneAmap, $eContract, $this->customer($this->sceneAmap, 'Hugo'), $this->sceneProduct, $this->scenePoint, $cDistribution, array_values(array_diff($cDistribution->getIds(), [$this->nth($cDistribution, 0)['id']])));

		// Écrit sans `build()` : le début d'une souscription ne se poste pas, `getNew()` le dérive du
		// contrat (R-19), et le test le pose à la deuxième date pour qu'une date du contrat le précède.
		$eSubscriptionHugo['startAt'] = $this->getDeliveryDate($this->nth($cDistribution, 1));

		Subscription::model()
			->select(['startAt'])
			->update($eSubscriptionHugo);

		// Seul le producteur résilie (`Subscription::canCancel()`).
		$this->connect($this->userProducer);

		$action = $this->executePageAction('amap/subscription:cancel', ['id' => $eSubscriptionHugo['id']], 'GET');

		// Une route qui ne rend pas sa vue lève, plutôt que de rendre un vide que les assertions
		// liraient comme un sélecteur sans date.
		if(($action instanceof \ViewAction) === FALSE) {
			throw new \Exception('la résiliation ne se prépare pas : '.($action === NULL ? 'aucune action' : get_class($action)));
		}

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$this->assertTrue($data->cDistribution->offsetExists($this->nth($cDistribution, 1)['id']), 'témoin : le sélecteur ne propose pas la première date de Hugo');
		$this->assertFalse($data->cDistribution->offsetExists($this->nth($cDistribution, 0)['id']), 'le sélecteur propose une date d\'avant le début de la souscription');

	}

	/**
	 * Le premier geste garde les dates jusqu'à la cinquième, le second, parti de la même fiche, choisit
	 * la deuxième : la souscription n'est plus signée, il ne doit rien retirer (`SubscriptionLib::cancel()`).
	 */
	public function testASecondCancelWritesNothing(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSubscription, $cDistribution] = $this->closeScene('Camille');

		$endAt = $this->getDeliveryDate($this->nth($cDistribution, 4));

		$this->cancelSubscription($eSubscription, $endAt);
		$this->cancelSubscription($eSubscription, $this->getDeliveryDate($this->nth($cDistribution, 1)));

		$this->assertEquals($endAt, SubscriptionLib::getById($eSubscription['id'], ['endAt'])['endAt'], 'le second geste d\'une double résiliation déplace la borne retenue');

		$distributionsKept = [$this->nth($cDistribution, 2)['id'], $this->nth($cDistribution, 3)['id'], $this->nth($cDistribution, 4)['id']];

		$this->assertEquals(3, SubscriptionDistribution::model()->whereSubscription($eSubscription)->whereDistribution('IN', $distributionsKept)->count(), 'le second geste d\'une double résiliation retire des dates que la borne retenue garde');

	}

	/**
	 * La résiliation du producteur, qui garde les dates jusqu'à `$date` comprise ou, sans date, se pose
	 * sur le début de la souscription. `cancel()` ne relit pas le statut : un second appel joue le second
	 * geste d'un double clic. Un refus lève, `cancel()` concluant son `FailWatch` par `validate()`.
	 */
	private function cancelSubscription(Subscription $eSubscription, ?string $date): void {

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());

		SubscriptionLib::cancel($eSubscriptionRead, [
			'endAt' => ($date === NULL) ? $eSubscriptionRead['startAt'] : $date,
			'canceledReason' => 'zzTest résiliation'
		]);

	}

}
?>
