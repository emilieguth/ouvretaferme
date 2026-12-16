<?php
namespace amap;

/**
 * La grille d'une commande par date en brouillon se ferme avec sa signature.
 *
 * Ce qui s'y prouve :
 * 1. le lendemain de la clôture des souscriptions, sans délai de gestion, ni le producteur ni
 *    l'adhérente n'écrivent plus la grille du brouillon : la fiche la rend en lecture
 *    (`assertUpdateOrder()`), sans date limite à annoncer, et l'enregistrement comme le chiffrage
 *    postés sont refusés sans rien écrire ; la veille, la grille s'écrivait ;
 * 2. pendant le délai de gestion, le producteur garde la grille du brouillon et l'adhérente l'a
 *    perdue, comme la signature (`canSign()`) ;
 * 3. la commande signée garde sa grille après la clôture (cadrage K2 § 3) ;
 * 4. le brouillon d'un collectif fermé n'a plus de grille, comme plus de signature (`acceptSign()`).
 *
 * Le défaut corrigé : la grille du brouillon d'un contrat clos s'enregistrait, et la commande
 * redonnait une date au brouillon, qui ne se signait pas plus et ne disait plus pourquoi.
 *
 * Décor : `SubscriptionFixtureTest`, le contrat de la scène passé en commande par date.
 * `userProducer` tient la structure productrice, `userEmployee` l'adhérente Lison.
 *
 * Lancement : dev/test package=amap file=SubscriptionOrderDraftClosed
 */
class SubscriptionOrderDraftClosedTest extends SubscriptionFixtureTest {

	public function testTheDraftGridClosesWithTheSubscriptions(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eProduct, $eDistributionFirst, $eDistributionSecond, $eSubscription] = $this->draftScene();

		$this->tune($eContract, ['subscriptionEndAt' => $this->day(0), 'subscriptionDelay' => NULL]);

		// Témoin : le jour de la clôture, la grille du brouillon s'écrit encore chez l'un et l'autre, et
		// la fiche annonce jusqu'à quand.
		foreach([$this->userProducer, $this->userEmployee] as $user) {

			$this->connect($user);

			$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id']);

			$this->assertTrue($eSubscriptionRead->assertUpdateOrder(), 'témoin : la grille du brouillon est fermée avant la clôture pour '.$user);

			SubscriptionDistributionProductLib::prepareOrder($eSubscriptionRead, SubscriptionDistributionLib::getBySubscription($eSubscriptionRead));
			$this->assertTrue($eSubscriptionRead['orderUntil'] !== NULL, 'témoin : la fiche du brouillon ouvert n\'annonce aucune date limite pour '.$user);

		}

		$this->setClock($this->day(1).' 10:00:00');

		if($this->assertDecorPresent($this->getDeliveryDate($eDistributionSecond) > \Clock::date(), 'une seconde date encore à venir le lendemain de la clôture') === FALSE) {
			return;
		}

		$voices = [
			'le producteur' => [$this->userProducer, ['origin' => Contract::PRODUCER]],
			'l\'adhérente' => [$this->userEmployee, []]
		];

		foreach($voices as $voice => [$user, $origin]) {

			$this->connect($user);

			$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id']);

			$this->assertFalse($eSubscriptionRead->assertUpdateOrder(), 'la grille du brouillon s\'écrit encore après la clôture pour '.$voice);

			SubscriptionDistributionProductLib::prepareOrder($eSubscriptionRead, SubscriptionDistributionLib::getBySubscription($eSubscriptionRead));
			$this->assertEquals(NULL, $eSubscriptionRead['orderUntil'], 'la fiche du brouillon clos annonce une date limite à '.$voice);

			$post = ['id' => $eSubscription['id'], 'number' => [$eDistributionSecond['id'].'_'.$eProduct['id'] => '3']] + $origin;

			$this->assertEquals([\NotAllowedAction::class, 'canUpdateOrder'], $this->executePage('amap/subscription:doUpdateOrder', $post), 'l\'enregistrement de la grille du brouillon clos n\'est pas refusé à '.$voice);
			$this->assertEquals([\NotAllowedAction::class, 'canUpdateOrder'], $this->executePage('amap/subscription:plannedOrder', $post), 'le chiffrage de la grille du brouillon clos n\'est pas refusé à '.$voice);

		}

		$this->assertEquals([$eDistributionFirst['id'] => [$eProduct['id'] => 1.0]], $this->cells($eSubscription), 'un refus a écrit une case du brouillon');

	}

	public function testTheProducerKeepsTheDraftGridDuringHisDelay(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eProduct, $eDistributionFirst, $eDistributionSecond, $eSubscription] = $this->draftScene();

		$this->tune($eContract, ['subscriptionEndAt' => $this->day(0), 'subscriptionDelay' => 3]);

		$this->setClock($this->day(1).' 10:00:00');

		if($this->assertDecorPresent($this->getDeliveryDate($eDistributionSecond) > \Clock::date(), 'une seconde date encore à venir le lendemain de la clôture') === FALSE) {
			return;
		}

		$post = ['id' => $eSubscription['id'], 'number' => [
			$eDistributionFirst['id'].'_'.$eProduct['id'] => '1',
			$eDistributionSecond['id'].'_'.$eProduct['id'] => '3'
		]];

		$this->connect($this->userEmployee);

		$this->assertFalse(SubscriptionLib::getById($eSubscription['id'])->assertUpdateOrder(), 'l\'adhérente écrit la grille du brouillon après la clôture');
		$this->assertEquals([\NotAllowedAction::class, 'canUpdateOrder'], $this->executePage('amap/subscription:doUpdateOrder', $post), 'l\'enregistrement de l\'adhérente n\'est pas refusé après la clôture');

		$this->connect($this->userProducer);

		$this->assertTrue(SubscriptionLib::getById($eSubscription['id'])->assertUpdateOrder(), 'le producteur perd la grille du brouillon pendant son délai de gestion');

		$action = $this->executePageAction('amap/subscription:doUpdateOrder', $post + ['origin' => Contract::PRODUCER]);

		$this->assertTrue($action instanceof \ViewAction, 'le producteur n\'enregistre pas la grille du brouillon pendant son délai ('.($action === NULL ? 'aucune action' : get_class($action)).')');
		$this->assertEquals([
			$eDistributionFirst['id'] => [$eProduct['id'] => 1.0],
			$eDistributionSecond['id'] => [$eProduct['id'] => 3.0]
		], $this->cells($eSubscription), 'la grille du producteur n\'est pas écrite');

	}

	public function testTheSignedOrderKeepsItsGridAfterTheClosure(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eProduct, $eDistributionFirst, $eDistributionSecond, $eSubscription] = $this->draftScene();

		SubscriptionLib::sign(SubscriptionLib::getById($eSubscription['id']), $this->consent());

		$this->assertEquals(Subscription::SIGNED, SubscriptionLib::getById($eSubscription['id'])['status'], 'témoin : la commande n\'est pas signée');

		$this->tune($eContract, ['subscriptionEndAt' => $this->day(0), 'subscriptionDelay' => NULL]);

		$this->setClock($this->day(1).' 10:00:00');

		$this->connect($this->userEmployee);

		$this->assertTrue(SubscriptionLib::getById($eSubscription['id'])->assertUpdateOrder(), 'la commande signée perd sa grille à la clôture');

		$action = $this->executePageAction('amap/subscription:doUpdateOrder', ['id' => $eSubscription['id'], 'number' => [
			$eDistributionFirst['id'].'_'.$eProduct['id'] => '1',
			$eDistributionSecond['id'].'_'.$eProduct['id'] => '2'
		]]);

		$this->assertTrue($action instanceof \ViewAction, 'la commande signée ne s\'enregistre plus après la clôture ('.($action === NULL ? 'aucune action' : get_class($action)).')');

	}

	public function testAClosedCollectiveClosesTheDraftGrid(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, , , , $eSubscription, $eStructureAmap] = $this->draftScene();

		$this->assertTrue(SubscriptionLib::getById($eSubscription['id'])->acceptUpdateOrder(), 'témoin : la grille du brouillon est fermée sur un collectif ouvert');
		$this->assertFalse(SubscriptionLib::getById($eSubscription['id'])->isDraftOrderClosed(), 'témoin : le brouillon se dit clos sur un collectif ouvert');

		// En direct, comme `SubscriptionAmapClosedTest::setStatus()` : `StructureLib::close()` est le geste
		// d'un écran qui ne se joue pas dans la transaction d'un test, et `build()` n'aurait rien à
		// vérifier sur un statut que le test veut exactement.
		\structure\Structure::model()->update($eStructureAmap, ['status' => \structure\Structure::CLOSED]);

		$this->assertFalse(SubscriptionLib::getById($eSubscription['id'])->acceptUpdateOrder(), 'la grille du brouillon s\'écrit sur un collectif fermé');
		$this->assertTrue(SubscriptionLib::getById($eSubscription['id'])->isDraftOrderClosed(), 'le brouillon d\'un collectif fermé annonce encore une date limite');

	}

	/**
	 * Le brouillon de Lison, posé par le producteur sur la première date de la commande par date,
	 * l'horloge figée avant la saison pour que les dates restent à venir après la clôture.
	 */
	private function draftScene(): array {

		$this->setClock('2026-06-01 10:00:00');

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);
		$this->orderByDate($eStructureAmap, $eContract);

		$eCustomerLison = $this->customer($eStructureAmap, 'Lison', $this->getUser($this->userEmployee));

		[$eDistributionFirst, $eDistributionSecond] = [$this->nth($cDistribution, 0), $this->nth($cDistribution, 1)];

		[$eSubscription, $fails] = $this->subscribeGrid($eStructureAmap, $eContract, $this->postGrid($eContract, $eCustomerLison, $ePoint, [
			$eDistributionFirst['id'].'_'.$eProduct['id'] => '1'
		]));

		if($fails !== []) {
			throw new \Exception('brouillon refusé : '.json_encode($fails));
		}

		return [$eContract, $eProduct, $eDistributionFirst, $eDistributionSecond, SubscriptionLib::getById($eSubscription['id']), $eStructureAmap];

	}

	/** @return array<int, array<int, float>> les quantités de la souscription, par distribution puis par produit */
	private function cells(Subscription $eSubscription): array {

		$cSubscriptionDistributionProduct = SubscriptionDistributionProduct::model()
			->select([
				'subscriptionDistribution' => ['distribution'],
				'product', 'number'
			])
			->whereSubscriptionDistribution('IN', SubscriptionDistribution::model()
				->select(['id'])
				->whereSubscription($eSubscription)
				->getCollection())
			->getCollection();

		$cells = [];

		foreach($cSubscriptionDistributionProduct as $eSubscriptionDistributionProduct) {
			$cells[$eSubscriptionDistributionProduct['subscriptionDistribution']['distribution']['id']][$eSubscriptionDistributionProduct['product']['id']] = (float)$eSubscriptionDistributionProduct['number'];
		}

		return $cells;

	}

}
?>
