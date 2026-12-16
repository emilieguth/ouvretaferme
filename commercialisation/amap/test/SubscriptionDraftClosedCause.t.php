<?php
namespace amap;

/**
 * Le brouillon qui ne se signe plus dit la vraie cause, et seul qui garde le geste le reçoit.
 *
 * Ce qui s'y prouve, sur les fiches que préparent les pages du producteur, du bureau et de
 * l'adhérente :
 * 1. tant que les souscriptions sont ouvertes, aucune cause n'est retenue chez personne ;
 * 2. pendant le délai de gestion, le producteur et le bureau signent encore et l'adhérente lit les
 *    souscriptions closes ; la fenêtre dit que le producteur seul garde le geste, et la date limite
 *    de la grille, qui est celle de l'adhérente, ne s'annonce plus à personne ;
 * 3. le délai passé, la cause est la clôture chez tous, dates à venir comprises, et le second
 *    adhérent ne se désigne plus, ni par la roue ni par sa route ; une souscription signée le garde ;
 * 4. le collectif fermé l'emporte sur la clôture, et la page de l'adhérente rend le refus.
 *
 * Décor : `SubscriptionFixtureTest`, le contrat de la scène passé en commande par date, le
 * brouillon de Lison posé par le bureau sur la première date. `self::USER` tient le bureau,
 * `userProducer` la structure productrice, `userEmployee` l'adhérente Lison.
 *
 * Lancement : dev/test package=amap file=SubscriptionDraftClosedCause
 */
class SubscriptionDraftClosedCauseTest extends SubscriptionFixtureTest {

	public function testTheCauseFollowsTheWindow(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription] = $this->draftScene();

		$this->tune($eContract, ['subscriptionEndAt' => $this->day(0), 'subscriptionDelay' => 3]);

		$closedAt = \Clock::date();

		$this->assertEquals(
			['producteur' => NULL, 'bureau' => NULL, 'adhérente' => NULL],
			$this->causes($eContract, $eSubscription),
			'une cause est retenue le jour de la clôture'
		);

		$this->setClock(new \DateTimeImmutable($closedAt)->modify('+1 day')->format('Y-m-d').' 10:00:00');

		$this->assertEquals(
			['producteur' => NULL, 'bureau' => NULL, 'adhérente' => SubscriptionLib::REFUSED_SUBSCRIPTION_CLOSED],
			$this->causes($eContract, $eSubscription),
			'pendant le délai de gestion, la cause ne suit pas qui signe encore'
		);

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id']);

		$this->assertEquals([FALSE, TRUE], [$eSubscriptionRead->isSubscriptionOpen(FALSE), $eSubscriptionRead->isSubscriptionOpen(TRUE)], 'pendant le délai, la fenêtre ne garde pas le geste au producteur seul');
		$this->assertTrue($eSubscriptionRead->isDraftOrderClosed(), 'pendant le délai, le brouillon dont l\'adhérente n\'écrit plus la grille se dit ouvert');

		$this->assertEquals(
			['producteur' => NULL, 'bureau' => NULL],
			[
				'producteur' => $this->producerData($eContract, $eSubscription)->eSubscription['orderUntil'],
				'bureau' => $this->bureauData($eContract, $eSubscription)->eSubscription['orderUntil']
			],
			'pendant le délai, la fiche annonce la date limite de l\'adhérente qui n\'a plus la grille'
		);

		$this->connect($this->userProducer);
		$this->assertTrue(SubscriptionLib::getById($eSubscription['id'])->assertUpdateSecond(), 'pendant le délai, le producteur ne désigne plus le second adhérent du brouillon qu\'il signe encore');

		$this->setClock(new \DateTimeImmutable($closedAt)->modify('+4 days')->format('Y-m-d').' 10:00:00');

		$this->assertEquals(
			['producteur' => SubscriptionLib::REFUSED_SUBSCRIPTION_CLOSED, 'bureau' => SubscriptionLib::REFUSED_SUBSCRIPTION_CLOSED, 'adhérente' => SubscriptionLib::REFUSED_SUBSCRIPTION_CLOSED],
			$this->causes($eContract, $eSubscription),
			'le délai passé, la clôture n\'est pas la cause chez tous'
		);

		$this->assertEquals([FALSE, FALSE], [$eSubscriptionRead->isSubscriptionOpen(FALSE), $eSubscriptionRead->isSubscriptionOpen(TRUE)], 'le délai passé, la fenêtre garde un geste à quelqu\'un');

	}

	public function testTheSecondMemberLeavesTheDraftThatNoOneSigns(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription] = $this->draftScene();

		$this->tune($eContract, ['subscriptionEndAt' => $this->day(0), 'subscriptionDelay' => NULL]);

		$this->connect($this->userProducer);

		$this->assertTrue(SubscriptionLib::getById($eSubscription['id'])->assertUpdateSecond(), 'témoin : le second adhérent ne se désigne pas sur le brouillon ouvert');

		$this->setClock($this->day(1).' 10:00:00');

		$this->assertFalse(SubscriptionLib::getById($eSubscription['id'])->assertUpdateSecond(), 'le second adhérent se désigne sur le brouillon que plus personne ne signe');
		// Le compte des livrées que `SubscriptionDistributionLib::fillPeriod()` pose sur la rangée : aucune sur un brouillon.
		$eSubscriptionLine = SubscriptionLib::getById($eSubscription['id']);
		$eSubscriptionLine['delivered'] = 0;

		$this->assertFalse(array_key_exists('second', SubscriptionUi::getLineGestures($eSubscriptionLine, Subscription::PRODUCER)), 'la roue de la rangée offre le second adhérent sur le brouillon que plus personne ne signe');
		$this->assertEquals([\NotExpectedAction::class, 'acceptUpdateSecond'], $this->executePage('amap/subscription:updateSecond', ['id' => $eSubscription['id']], 'GET'), 'le panneau du second adhérent s\'ouvre sur le brouillon que plus personne ne signe');
		$this->assertEquals([\NotExpectedAction::class, 'acceptUpdateSecond'], $this->executePage('amap/subscription:doUpdateSecond', ['id' => $eSubscription['id'], 'secondPickup' => Subscription::EITHER]), 'l\'enregistrement du second adhérent n\'est pas refusé sur le brouillon que plus personne ne signe');

		// La souscription signée garde le geste après la clôture : `sign()` écrit hors de la fenêtre que
		// la route pèserait, l'horloge ramenée au jour de la clôture.
		$this->setClock($this->day(-1).' 10:00:00');
		SubscriptionLib::sign(SubscriptionLib::getById($eSubscription['id']), $this->consent());
		$this->setClock($this->day(1).' 10:00:00');

		$eSubscriptionSigned = SubscriptionLib::getById($eSubscription['id']);

		$this->assertEquals(Subscription::SIGNED, $eSubscriptionSigned['status'], 'témoin : la commande n\'est pas signée');
		$this->assertTrue($eSubscriptionSigned->assertUpdateSecond(), 'la souscription signée perd le second adhérent à la clôture');

	}

	public function testTheClosedCollectiveComesFirst(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription, $eStructureAmap] = $this->draftScene();

		$this->tune($eContract, ['subscriptionEndAt' => $this->day(-1), 'subscriptionDelay' => NULL]);

		// En direct, comme `SubscriptionOrderDraftClosedTest` : `StructureLib::close()` est le geste d'un
		// écran qui ne se joue pas dans la transaction d'un test.
		\structure\Structure::model()->update($eStructureAmap, ['status' => \structure\Structure::CLOSED]);

		$this->connect($this->userProducer);
		$this->assertEquals(SubscriptionLib::REFUSED_COLLECTIVE_CLOSED, $this->producerData($eContract, $eSubscription)->eSubscription['signClosed'], 'la clôture passe avant le collectif fermé chez le producteur');

		$this->connect(self::USER);
		$this->assertEquals(SubscriptionLib::REFUSED_COLLECTIVE_CLOSED, $this->bureauData($eContract, $eSubscription)->eSubscription['signClosed'], 'la clôture passe avant le collectif fermé au bureau');

		$this->connect($this->userEmployee);
		$this->assertTrue($this->memberData($eSubscription)->draftClosed, 'la page de l\'adhérente ne rend pas le refus du collectif fermé');

	}

	/** La cause que la fiche de chacun prépare. */
	private function causes(Contract $eContract, Subscription $eSubscription): array {

		$this->connect($this->userProducer);
		$producer = $this->producerData($eContract, $eSubscription)->eSubscription['signClosed'];

		$this->connect(self::USER);
		$bureau = $this->bureauData($eContract, $eSubscription)->eSubscription['signClosed'];

		$this->connect($this->userEmployee);
		$member = $this->memberData($eSubscription)->eSubscription['signClosed'];

		return ['producteur' => $producer, 'bureau' => $bureau, 'adhérente' => $member];

	}

	private function producerData(Contract $eContract, Subscription $eSubscription): \stdClass {

		$this->connect($this->userProducer);

		return $this->viewData(
			'ferme/'.$this->structureFirst.'/amap/'.$eContract['producer']['id'].'/souscriptions/'.$eSubscription['id'],
			['id' => $this->structureFirst, 'amap' => $eContract['producer']['id'], 'subscription' => $eSubscription['id']]
		);

	}

	private function bureauData(Contract $eContract, Subscription $eSubscription): \stdClass {

		$this->connect(self::USER);

		return $this->viewData(
			'ferme/'.$this->amap.'/producteurs/'.$eContract['producer']['id'].'/souscriptions/'.$eSubscription['id'],
			['id' => $this->amap, 'producer' => $eContract['producer']['id'], 'subscription' => $eSubscription['id']]
		);

	}

	private function memberData(Subscription $eSubscription): \stdClass {
		return $this->viewData('amap/'.$this->amap.'/souscriptions/'.$eSubscription['id'], ['id' => $this->amap, 'subscription' => $eSubscription['id']]);
	}

	/**
	 * Le brouillon de Lison, posé par le bureau sur la première date de la commande par date,
	 * l'horloge figée avant la saison pour que les dates restent à venir après la clôture.
	 */
	private function draftScene(): array {

		$this->setClock('2026-06-01 10:00:00');

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);
		$this->orderByDate($eStructureAmap, $eContract);

		$eCustomerLison = $this->customer($eStructureAmap, 'Lison', $this->getUser($this->userEmployee));

		$eDistributionFirst = $this->nth($cDistribution, 0);

		[$eSubscription, $fails] = $this->subscribeGrid($eStructureAmap, $eContract, $this->postGrid($eContract, $eCustomerLison, $ePoint, [
			$eDistributionFirst['id'].'_'.$eProduct['id'] => '1'
		]));

		if($fails !== []) {
			throw new \Exception('brouillon refusé : '.json_encode($fails));
		}

		if($this->assertDecorPresent($this->getDeliveryDate($eDistributionFirst) > '2026-06-10', 'une première date à venir après le délai de gestion') === FALSE) {
			throw new \Exception('décor sans date à venir');
		}

		return [$eContract, SubscriptionLib::getById($eSubscription['id']), $eStructureAmap];

	}

}
?>
