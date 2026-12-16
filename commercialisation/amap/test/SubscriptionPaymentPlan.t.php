<?php
namespace amap;

/**
 * Ce que deviennent les échéances à venir d'un échéancier quand le montant dû change après des
 * règlements (`SubscriptionPaymentLib::splitByPlan()`, par `fillAmounts()`) : le plan se recalcule sur
 * l'échéancier entier et le dû nouveau, les échéances à venir en prennent le montant, et la dernière
 * à venir qui en porte un prend l'écart.
 *
 * Ce qui s'y prouve, sur 186 € en 4 échéances dont deux réglées à 46 € :
 * 1. sans changement du dû, les deux qui restent gardent 46 et 48 € ;
 * 2. un dû ramené à 170,50 € laisse 42 puis 36,50 €, et rejoué une date plus tard, il ne bouge plus ;
 * 3. un dû porté à 200 € laisse 50 puis 58 € ;
 * 4. un écart qui laisserait la dernière sous un euro partage ce qui reste seul, à l'euro : 100 €
 *    laissent 4 et 4 €, 122 € 15 et 15 €, 122,01 € 15 et 15,01 €, un dû couvert par les règlements
 *    0 et 0 € ; à 123 €, la dernière porte 1 € et le plan tient, 30 et 1 € ;
 * 5. une seule échéance à venir porte tout ce qui reste, et une échéance passée garde son montant
 *    d'appel comme une échéance réglée ;
 * 6. un ancien échéancier réglé à 47 et 47 € laisse 46 et 46 €, et des échéances à venir qui ne
 *    portent aucun montant du plan reçoivent ce qui reste.
 *
 * Décor : aucun, la souscription et ses échéances vivent en mémoire.
 *
 * Lancement : dev/test package=amap file=SubscriptionPaymentPlan
 */
class SubscriptionPaymentPlanTest extends \Test {

	public function testAnUnchangedDueKeepsThePlan(): void {
		$this->assertEquals([46.0, 46.0, 46.0, 48.0], $this->replay(186.0, [46.0, 46.0], 4), '186 € en 4, deux réglées à 46 €');
	}

	public function testALowerDueRecalculatesThePlan(): void {

		$this->assertEquals([46.0, 46.0, 42.0, 36.5], $this->replay(170.5, [46.0, 46.0], 4), '186 € ramenés à 170,50 €, deux réglées à 46 €');
		$this->assertEquals([46.0, 46.0, 42.0, 36.5], $this->replay(170.5, [46.0, 46.0, 42.0], 4, past: TRUE), 'rejoué une fois la troisième passée à 42 €');

	}

	public function testAHigherDueRecalculatesThePlan(): void {
		$this->assertEquals([46.0, 46.0, 50.0, 58.0], $this->replay(200.0, [46.0, 46.0], 4), '186 € portés à 200 €, deux réglées à 46 €');
	}

	public function testANegativeGapSplitsWhatRemains(): void {

		$this->assertEquals([46.0, 46.0, 4.0, 4.0], $this->replay(100.0, [46.0, 46.0], 4), '186 € ramenés à 100 €');
		$this->assertEquals([46.0, 46.0, 15.0, 15.0], $this->replay(122.0, [46.0, 46.0], 4), '186 € ramenés à 122 €, la dernière nulle au plan');
		$this->assertEquals([46.0, 46.0, 15.0, 15.01], $this->replay(122.01, [46.0, 46.0], 4), '186 € ramenés à 122,01 €, la dernière à 1 centime au plan');
		$this->assertEquals([46.0, 46.0, 0.0, 0.0], $this->replay(80.0, [46.0, 46.0], 4), '186 € ramenés sous les règlements');

	}

	public function testALastOfOneEuroKeepsThePlan(): void {
		$this->assertEquals([46.0, 46.0, 30.0, 1.0], $this->replay(123.0, [46.0, 46.0], 4), '186 € ramenés à 123 €, la dernière à 1 € au plan');
	}

	public function testTheLastUpcomingTakesWhatRemains(): void {

		$this->assertEquals([46.0, 46.0, 46.0, 32.5], $this->replay(170.5, [46.0, 46.0, 46.0], 4), '186 € ramenés à 170,50 €, trois réglées à 46 €');
		$this->assertEquals([46.0, 46.0, 42.0, 36.5], $this->replay(170.5, [46.0, 46.0], 4, past: TRUE), 'deux passées à 46 €');

	}

	public function testAnOldScheduleAndUncarriedDates(): void {

		$this->assertEquals([47.0, 47.0, 46.0, 46.0], $this->replay(186.0, [47.0, 47.0], 4), 'ancien échéancier réglé à 47 et 47 €');
		$this->assertEquals([1.0, 1.0, 0.5], $this->replay(2.5, [1.0, 1.0], 3), '2,50 € en 3, la troisième sans montant au plan');

	}

	public function testTheSumIsTheDue(): void {

		foreach([[170.5, [46.0, 46.0], 4], [200.0, [46.0, 46.0], 4], [100.0, [46.0, 46.0], 4], [437.85, [72.0, 72.0], 6], [76.0, [6.0, 6.0, 6.0], 12]] as [$amount, $fixed, $payments]) {
			$this->assertEquals(round($amount, 2), round(array_sum($this->replay($amount, $fixed, $payments)), 2), $amount.' € en '.$payments.' ne font pas le dû au centime');
		}

	}

	/**
	 * Le partage de `$amount` sur `$payments` échéances, une par mois, dont les premières sont réglées
	 * aux montants de `$fixed`, ou passées et appelées à ces montants avec `$past` : le montant de
	 * chaque échéance, dans l'ordre des dates.
	 *
	 * @param float[] $fixed
	 * @return float[]
	 */
	private function replay(float $amount, array $fixed, int $payments, bool $past = FALSE): array {

		$eSubscription = new Subscription([
			'amount' => $amount,
			'served' => [],
			'paymentMode' => Contract::SCHEDULE,
			'invoicing' => NULL,
			'contract' => new Contract(['paymentMode' => Contract::SCHEDULE, 'invoicing' => NULL, 'paymentMin' => NULL])
		]);

		$cSubscriptionPayment = new \Collection();

		foreach(range(1, $payments) as $position) {

			$isFixed = ($position <= count($fixed));

			$cSubscriptionPayment[$position] = new SubscriptionPayment([
				'id' => $position,
				'dueAt' => new \DateTimeImmutable(\Clock::date())->modify((($isFixed and $past) ? '-'.(count($fixed) - $position + 1) : '+'.$position).' month')->format('Y-m-d'),
				'postponedFrom' => NULL,
				'checkReceivedAt' => NULL,
				'amount' => $isFixed ? $fixed[$position - 1] : NULL,
				'amountCalled' => $isFixed ? $fixed[$position - 1] : NULL,
				'paidAt' => ($isFixed and $past === FALSE) ? \Clock::datetime() : NULL
			]);

		}

		SubscriptionPaymentLib::fillAmounts($eSubscription, $cSubscriptionPayment);

		return array_values($cSubscriptionPayment->getColumn('amount'));

	}

}
?>
