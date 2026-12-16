<?php
namespace amap;

/**
 * Le montant de chaque échéance d'une souscription, posé par le partage (`SubscriptionPaymentLib::fillAmounts()`)
 * sur des échéances toutes à venir : la somme vaut toujours le montant au centime.
 *
 * Ce qui s'y prouve :
 * 1. sous l'échéancier, à l'euro : toutes les échéances valent l'euro inférieur du partage et la
 *    dernière qui porte un montant prend l'écart, euros et centimes : 186 € en 4 font 46, 46, 46 et
 *    48 €, en 12 onze fois 15 € puis 21 €, 100 € en 3 font 33, 33 et 34 €, 437,85 € en 6 cinq fois
 *    72 € puis 77,85 €, et 701 € en 3 au minimum de 250 € font 350 et 351 € ;
 * 2. un montant qui tombe juste donne des échéances égales, un seul règlement porte tout ;
 * 3. un montant de moins d'un euro par échéance laisse les dernières à 0 €, et moins d'un euro se
 *    règle en une seule échéance, 0 € compris ;
 * 4. hors de l'échéancier, sur facture, le partage reste au centime, la dernière prenant l'écart ;
 * 5. la somme vaut le montant au centime, sous l'un et l'autre partage ;
 * 6. les cartes du nombre de règlements (`getPlannedByCount()`) portent le montant régulier en
 *    `min` et la dernière en `max`, et ne se disent approchées (`about`) que quand la dernière ne
 *    porte que des centimes de plus : 46 et 46,50 € pour 184,50 € en 4, mais pas 46 et 48 € pour
 *    186 €, ni onze échéances de 1 € et une de 12,99 € pour 23,99 € en 12.
 *
 * Décor : aucun, la souscription et ses échéances vivent en mémoire.
 *
 * Lancement : dev/test package=amap file=SubscriptionPaymentSplit
 */
class SubscriptionPaymentSplitTest extends \Test {

	public function testTheScheduleSplitsInWholeEuros(): void {

		$this->assertEquals([46.0, 46.0, 46.0, 48.0], $this->split(186.0, 4), '186 € en 4 échéances');
		$this->assertEquals(array_fill(0, 6, 31.0), $this->split(186.0, 6), '186 € en 6 échéances');
		$this->assertEquals([...array_fill(0, 11, 15.0), 21.0], $this->split(186.0, 12), '186 € en 12 échéances');
		$this->assertEquals([46.0, 46.0, 46.0, 48.5], $this->split(186.5, 4), '186,50 € en 4 échéances');
		$this->assertEquals([33.0, 33.0, 34.0], $this->split(100.0, 3), '100 € en 3 échéances');
		$this->assertEquals([73.0, 73.0, 73.0, 73.0, 73.0, 75.0], $this->split(440.0, 6), '440 € en 6 échéances');
		$this->assertEquals([72.0, 72.0, 72.0, 72.0, 72.0, 77.85], $this->split(437.85, 6), '437,85 € en 6 échéances');
		$this->assertEquals([...array_fill(0, 11, 6.0), 10.0], $this->split(76.0, 12), '76 € en 12 échéances');

	}

	public function testTheMinimumKeepsTheLastWithTheGap(): void {

		$this->assertEquals([345.0, 345.0, 0.0], $this->split(690.0, 3, minimum: 250), '690 € en 3 au minimum de 250 €');
		$this->assertEquals([350.0, 351.0, 0.0], $this->split(701.0, 3, minimum: 250), '701 € en 3 au minimum de 250 €');

	}

	public function testAnExactAmountGivesEqualPayments(): void {

		$this->assertEquals([84.0, 84.0, 84.0], $this->split(252.0, 3), '252 € en 3 échéances');
		$this->assertEquals([252.0], $this->split(252.0, 1), 'un seul règlement porte tout');
		$this->assertEquals([252.49], $this->split(252.49, 1), 'un seul règlement porte les centimes');

	}

	public function testTheLastDatesStayAtZeroUnderOneEuroEach(): void {

		$this->assertEquals([...array_fill(0, 10, 1.0), 0.0, 0.0], $this->split(10.0, 12), '10 € en 12 échéances');
		$this->assertEquals([0.5, 0.0], $this->split(0.5, 2), '0,50 € en 2 échéances');
		$this->assertEquals([1.0, 1.5, 0.0], $this->split(2.5, 3), '2,50 € en 3 échéances');
		$this->assertEquals([0.5, 0.0, 0.0], $this->split(0.5, 3), '0,50 € en 3 échéances');
		$this->assertEquals([0.0, 0.0, 0.0], $this->split(0.0, 3), '0 € en 3 échéances');

	}

	public function testTheCardsSayTheLastPayment(): void {

		$dueDates = array_map(fn(int $month) => new \DateTimeImmutable(\Clock::date())->modify('+'.$month.' month')->format('Y-m-d'), range(1, 12));

		$eContract = new Contract([
			'id' => 1,
			'startAt' => \Clock::date(),
			'paymentMode' => Contract::SCHEDULE,
			'invoicing' => NULL,
			'paymentDates' => $dueDates,
			'paymentCounts' => [4, 6, 12],
			'paymentMin' => NULL
		]);

		$this->assertEquals([
			4 => ['payments' => 4, 'counts' => [4], 'min' => 46.0, 'max' => 48.0, 'about' => FALSE],
			6 => ['payments' => 6, 'counts' => [6], 'min' => 31.0, 'max' => 31.0, 'about' => FALSE],
			12 => ['payments' => 12, 'counts' => [12], 'min' => 15.0, 'max' => 21.0, 'about' => FALSE]
		], SubscriptionPaymentLib::getPlannedByCount($eContract, 186.0), 'les cartes de 186 € ne disent pas le montant régulier et la dernière');

		$this->assertEquals([
			4 => ['payments' => 4, 'counts' => [4], 'min' => 46.0, 'max' => 46.5, 'about' => TRUE],
			6 => ['payments' => 6, 'counts' => [6], 'min' => 30.0, 'max' => 34.5, 'about' => FALSE],
			12 => ['payments' => 12, 'counts' => [12], 'min' => 15.0, 'max' => 19.5, 'about' => FALSE]
		], SubscriptionPaymentLib::getPlannedByCount($eContract, 184.5), 'une dernière à quelques centimes de plus ne fait pas une carte approchée');

		$eContract['paymentCounts'] = [12];

		$this->assertEquals([
			12 => ['payments' => 12, 'counts' => [12], 'min' => 1.0, 'max' => 12.99, 'about' => FALSE]
		], SubscriptionPaymentLib::getPlannedByCount($eContract, 23.99), 'une dernière à 12,99 € après onze de 1 € fait une carte approchée');

	}

	public function testAnInvoiceKeepsTheCentSplit(): void {

		$this->assertEquals([73.33, 73.33, 73.33, 73.33, 73.33, 73.35], $this->split(440.0, 6, Contract::INVOICE), '440 € en 6 échéances sur facture');
		$this->assertEquals([146.67, 146.67, 146.66], $this->split(440.0, 3, Contract::INVOICE), '440 € en 3 échéances sur facture');

	}

	public function testThePaymentsAlwaysSumToTheAmount(): void {

		foreach([Contract::SCHEDULE, Contract::INVOICE] as $paymentMode) {

			foreach([[440.0, 6], [440.0, 7], [100.0, 3], [186.0, 12], [186.5, 4], [437.85, 6], [0.05, 4], [5.99, 9], [1234.56, 9]] as [$amount, $payments]) {

				$amounts = $this->split($amount, $payments, $paymentMode);

				$this->assertEquals($payments, count($amounts), $amount.' € en '.$payments.' échéances ('.$paymentMode.') n\'en fait pas '.$payments);
				$this->assertEquals(round($amount, 2), round(array_sum($amounts), 2), $amount.' € en '.$payments.' échéances ('.$paymentMode.') ne font pas le montant au centime');

			}

		}

	}

	/**
	 * Le partage de `$amount` sur `$payments` échéances à venir, au mode `$paymentMode`, mensuel sur
	 * facture, au minimum par échéance `$minimum` : le montant de chaque échéance, dans l'ordre des dates.
	 *
	 * @return float[]
	 */
	private function split(float $amount, int $payments, string $paymentMode = Contract::SCHEDULE, ?int $minimum = NULL): array {

		$invoicing = ($paymentMode === Contract::INVOICE) ? Contract::MONTHLY : NULL;

		$eSubscription = new Subscription([
			'amount' => $amount,
			'served' => [],
			'paymentMode' => $paymentMode,
			'invoicing' => $invoicing,
			'contract' => new Contract(['paymentMode' => $paymentMode, 'invoicing' => $invoicing, 'paymentMin' => $minimum])
		]);

		$cSubscriptionPayment = new \Collection();

		foreach(range(1, $payments) as $position) {

			$cSubscriptionPayment[$position] = new SubscriptionPayment([
				'id' => $position,
				'dueAt' => new \DateTimeImmutable(\Clock::date())->modify('+'.$position.' month')->format('Y-m-d'),
				'postponedFrom' => NULL,
				'checkReceivedAt' => NULL,
				'amount' => NULL,
				'amountCalled' => NULL,
				'paidAt' => NULL
			]);

		}

		SubscriptionPaymentLib::fillAmounts($eSubscription, $cSubscriptionPayment);

		return array_values($cSubscriptionPayment->getColumn('amount'));

	}

}
?>
