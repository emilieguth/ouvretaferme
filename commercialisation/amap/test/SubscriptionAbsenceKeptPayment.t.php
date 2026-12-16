<?php
namespace amap;

/**
 * En retenue, une absence posée puis annulée après l'échéance rend à l'échéance le montant auquel
 * l'adhérent a été appelé, sans en poser une de plus.
 *
 * Ce qui s'y prouve :
 * 1. une seule échéance, passée : l'absence la ramène au dû, son annulation la remonte au montant
 *    d'avant, et aucune échéance du jour ne s'ajoute ;
 * 2. deux échéances passées : l'absence vide d'abord la plus récente, son annulation la remonte, et
 *    la plus ancienne n'a pas bougé ;
 * 3. une absence posée avant l'échéance, annulée après : l'échéance a été appelée au montant déjà
 *    baissé, qu'elle garde, et le panier rendu est dû sur une échéance du jour (arbitrage du
 *    19/10, une échéance passée garde son montant).
 *
 * Décor : `SubscriptionFixtureTest`, huit jeudis à 3,50 €, soit 28,00 € la saison, sur un contrat
 * en retenue réglé par l'échéancier. La saison part à trente jours : l'horloge avance pour
 * faire passer les échéances, jamais les dates.
 *
 * Lancement : dev/test package=amap file=SubscriptionAbsenceKeptPayment
 */
class SubscriptionAbsenceKeptPaymentTest extends SubscriptionFixtureTest {

	public function testAKeptAbsenceRaisesTheOnlyPastPaymentBack(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		// Sans date d'échéance au contrat, l'échéance unique tombe le jour de la signature (RB4, RB6).
		[$eSubscription, $cDistribution] = $this->deductScene('Odile', NULL);

		[[$id, $dueAt, $amount]] = $this->payments($eSubscription);

		$this->assertEquals(28.0, $amount, 'témoin : l\'échéance unique ne vaut pas la saison');

		$this->setClock(new \DateTimeImmutable($dueAt)->modify('+1 day')->format('Y-m-d').' 12:00:00');

		$eSubscriptionDistribution = $this->subscriptionLine($eSubscription, $this->nth($cDistribution, 3));

		SubscriptionDistributionLib::absent($eSubscriptionDistribution, ['postponedTo' => '']);

		$this->assertEquals([[$id, $dueAt, 24.5]], $this->payments($eSubscription), 'témoin : l\'absence ne ramène pas l\'échéance passée au dû');

		SubscriptionDistributionLib::keep($this->subscriptionLine($eSubscription, $this->nth($cDistribution, 3)));

		$this->assertEquals(
			[[$id, $dueAt, 28.0]],
			$this->payments($eSubscription),
			'l\'annulation de l\'absence ne remonte pas l\'échéance passée à son montant, ou pose une échéance de plus'
		);

	}

	public function testAKeptAbsenceRaisesTheLatestPastPaymentBack(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eSubscription, $cDistribution] = $this->deductScene('Pascal', fn(\Collection $cDistribution) => [
			$this->getDeliveryDate($this->nth($cDistribution, 0)),
			$this->getDeliveryDate($this->nth($cDistribution, 1))
		]);

		[[$idFirst, $dueFirst, $amountFirst], [$idSecond, $dueSecond, $amountSecond]] = $this->payments($eSubscription);

		$this->assertEquals([14.0, 14.0], [$amountFirst, $amountSecond], 'témoin : les deux échéances ne partagent pas la saison à parts égales');

		$this->setClock(new \DateTimeImmutable($dueSecond)->modify('+1 day')->format('Y-m-d').' 12:00:00');

		SubscriptionDistributionLib::absent($this->subscriptionLine($eSubscription, $this->nth($cDistribution, 5)), ['postponedTo' => '']);

		$this->assertEquals(
			[[$idFirst, $dueFirst, 14.0], [$idSecond, $dueSecond, 10.5]],
			$this->payments($eSubscription),
			'témoin : l\'absence ne ramène pas la plus récente échéance passée au dû'
		);

		SubscriptionDistributionLib::keep($this->subscriptionLine($eSubscription, $this->nth($cDistribution, 5)));

		$this->assertEquals(
			[[$idFirst, $dueFirst, 14.0], [$idSecond, $dueSecond, 14.0]],
			$this->payments($eSubscription),
			'l\'annulation de l\'absence ne remonte pas la plus récente échéance passée à son montant, ou pose une échéance de plus'
		);

	}

	public function testAnAbsenceCalledBeforeThePaymentStaysCalled(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eSubscription, $cDistribution] = $this->deductScene('Quentin', NULL);

		[[$id, $dueAt]] = $this->payments($eSubscription);

		// L'absence posée le jour de l'échéance, encore à venir : l'adhérent est appelé à 24,50 €.
		SubscriptionDistributionLib::absent($this->subscriptionLine($eSubscription, $this->nth($cDistribution, 3)), ['postponedTo' => '']);

		$this->assertEquals([[$id, $dueAt, 24.5]], $this->payments($eSubscription), 'témoin : l\'absence ne baisse pas l\'échéance du jour');

		$dayAfter = new \DateTimeImmutable($dueAt)->modify('+1 day')->format('Y-m-d');

		$this->setClock($dayAfter.' 12:00:00');

		SubscriptionDistributionLib::keep($this->subscriptionLine($eSubscription, $this->nth($cDistribution, 3)));

		$payments = $this->payments($eSubscription);

		$this->assertEquals([$id, $dueAt, 24.5], $payments[0] ?? NULL, 'une échéance passée change le montant auquel l\'adhérent a été appelé');
		$this->assertEquals([$dayAfter, 3.5], array_slice($payments[1] ?? [], 1), 'le panier rendu n\'est pas dû sur une échéance du jour');

	}

	/**
	 * Une souscription signée sur toutes les dates d'un contrat en retenue réglé par
	 * l'échéancier, avec les échéances que `$paymentDates` rend sur les distributions, aucune sinon.
	 *
	 * @return array{Subscription, \Collection} la souscription et les distributions
	 */
	private function deductScene(string $firstName, ?\Closure $paymentDates): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->tune($eContract, [
			'absence' => Contract::DEDUCT,
			'paymentMode' => Contract::SCHEDULE,
			'paymentDates' => ($paymentDates === NULL) ? NULL : $paymentDates($cDistribution)
		]);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, $firstName), $eProduct, $ePoint, $cDistribution);

		return [$eSubscription, $cDistribution];

	}

	/** La ligne de la souscription sur cette distribution, chargée comme les deux gestes l'attendent. */
	private function subscriptionLine(Subscription $eSubscription, Distribution $eDistribution): SubscriptionDistribution {

		return SubscriptionDistribution::model()
			->select(SubscriptionDistribution::getSelection())
			->whereSubscription($eSubscription)
			->whereDistribution($eDistribution)
			->get();

	}

	/**
	 * Les échéances de la souscription dans l'ordre des dates, chacune par son
	 * identifiant, sa date et son montant.
	 *
	 * @return list<array{int, string, float}>
	 */
	private function payments(Subscription $eSubscription): array {

		$payments = [];

		foreach(SubscriptionPaymentLib::getBySubscription($eSubscription) as $eSubscriptionPayment) {
			$payments[] = [$eSubscriptionPayment['id'], $eSubscriptionPayment['dueAt'], (float)$eSubscriptionPayment['amount']];
		}

		return $payments;

	}

}
?>
