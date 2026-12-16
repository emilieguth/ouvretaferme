<?php
namespace amap;

/**
 * Sur facture, les dates d'un contrat ne sont pas des échéances : une facture porte les distributions
 * livrées de son mois ou de sa livraison (`ContractLib::getInvoicePeriods()`). Ce fichier prouvait la
 * période de fin d'une facture à chaque échéance, un rythme que le modèle ne déclare plus. Il garde
 * les distributions servies après la dernière date du contrat, que la facture porte comme les autres.
 *
 * Le décor est celui du contrat 133357 du glaçon F, monté en mémoire : une saison du 22/10/2026 au
 * 14/10/2027, dates au 01/11, 01/02, 01/05 et 01/08, 50 jeudis servis à 22 €, dont 9 après le 01/08.
 *
 * Ce qui s'y prouve :
 * 1. sur facture, chaque mois comme à chaque livraison, ni l'échéancier annoncé
 *    (`SubscriptionPaymentLib::getPlanned()`) ni la fiche du contrat (`ContractLib::fillScheduleDates()`)
 *    ne nomment d'échéance, ni le calendrier que comparent les écritures (`getSchedule()`) ;
 * 2. sous l'échéancier, la fiche nomme les dates posées et rien de plus, celles de l'échéancier
 *    annoncé, et la cagnotte comme le règlement à chaque distribution n'en nomment aucune ;
 * 3. à chaque livraison, chaque date servie jusqu'à aujourd'hui est une période, les 9 d'après le
 *    01/08 comprises, et une date de poids nul n'en est pas une ;
 * 4. au mois, les périodes vont d'octobre 2026 à octobre 2027, la dernière close par la fin du
 *    contrat ;
 * 5. les périodes ne lisent pas les dates du contrat : un contrat sans date posée a les mêmes.
 *
 * Lancement : dev/test package=amap file=SubscriptionPaymentPeriodEnd
 */
class SubscriptionPaymentPeriodEndTest extends \Test {

	private const PRICE = 22.0;

	public function testAnInvoiceNamesNoDueDate(): void {

		$this->setClock('2026-10-18 12:00:00');

		foreach([Contract::MONTHLY, Contract::BY_DELIVERY] as $invoicing) {

			$eContract = $this->contract(invoicing: $invoicing);

			$this->assertEquals([], SubscriptionPaymentLib::getPlanned($eContract, self::PRICE * 50, $this->served()), 'facturé '.$invoicing.', l\'échéancier annoncé porte des échéances');

			ContractLib::fillScheduleDates($eContract);

			$this->assertEquals(NULL, $eContract['scheduleDates'], 'facturé '.$invoicing.', la fiche du contrat nomme des échéances');

		}

		$this->assertEquals(NULL, SubscriptionPaymentLib::getSchedule($this->contract(), Contract::INVOICE), 'sur facture, les écritures comparent un calendrier d\'échéances');

	}

	public function testTheScheduleNamesOnlyItsDates(): void {

		$this->setClock('2026-10-18 12:00:00');

		$eContract = $this->contract(paymentMode: Contract::SCHEDULE, invoicing: NULL);

		ContractLib::fillScheduleDates($eContract);

		$this->assertEquals(['2026-11-01', '2027-02-01', '2027-05-01', '2027-08-01'], $eContract['scheduleDates'], 'l\'échéancier reçoit une échéance de fin');

		$planned = SubscriptionPaymentLib::getPlanned($eContract, self::PRICE * 50, $this->served());

		$this->assertEquals([
			'2026-11-01' => 275.0,
			'2027-02-01' => 275.0,
			'2027-05-01' => 275.0,
			'2027-08-01' => 275.0
		], $planned, 'l\'échéancier annoncé ne partage pas 1 100 € sur les quatre dates posées');

		// Sous la cagnotte et à chaque distribution, la fiche ne nomme pas les dates gardées en base.
		foreach([Contract::WALLET, Contract::SALE] as $paymentMode) {

			$eContract = $this->contract(paymentMode: $paymentMode, invoicing: NULL);

			ContractLib::fillScheduleDates($eContract);

			$this->assertEquals(NULL, $eContract['scheduleDates'], 'en '.$paymentMode.', la fiche du contrat nomme des dates');

		}

	}

	public function testEachDeliveryIsAPeriodUntilToday(): void {

		$this->setClock('2027-10-15 12:00:00');

		$periods = ContractLib::getInvoicePeriods($this->contract(invoicing: Contract::BY_DELIVERY), $this->invoiced(Contract::BY_DELIVERY, $this->served()));

		$this->assertEquals(array_map(fn(string $date) => 'by-delivery-'.$date, array_keys($this->served())), array_keys($periods), 'les périodes ne sont pas les 50 dates servies, rangées');
		$this->assertEquals(['2027-10-14', '2027-10-14'], [$periods['by-delivery-2027-10-14']['start'], $periods['by-delivery-2027-10-14']['end']], 'la dernière livraison ne fait pas une période d\'un jour');

		// Une date servie de poids nul, une commande par date sans case, ne facturerait rien.
		$periods = ContractLib::getInvoicePeriods($this->contract(invoicing: Contract::BY_DELIVERY), $this->invoiced(Contract::BY_DELIVERY, ['2027-09-02' => 0] + $this->servedUntil('2027-08-01')));

		$this->assertFalse(array_key_exists('by-delivery-2027-09-02', $periods), 'une date servie de poids nul fait une période');

		$this->setClock('2027-08-01 12:00:00');

		$periods = ContractLib::getInvoicePeriods($this->contract(invoicing: Contract::BY_DELIVERY), $this->invoiced(Contract::BY_DELIVERY, $this->served()));

		$this->assertEquals(41, count($periods), 'une livraison à venir est proposée à la facturation');

	}

	public function testEachMonthIsAPeriodUntilTheEnd(): void {

		$this->setClock('2027-10-15 12:00:00');

		$periods = ContractLib::getInvoicePeriods($this->contract(), $this->invoiced(Contract::MONTHLY, $this->served()));

		$this->assertEquals(13, count($periods), 'les périodes ne sont pas les treize mois d\'octobre 2026 à octobre 2027');
		$this->assertEquals(['2026-10-22', '2026-10-31'], [$periods['monthly-2026-10']['start'], $periods['monthly-2026-10']['end']], 'le premier mois ne part pas du début du contrat');
		$this->assertEquals(['2027-10-01', '2027-10-14'], [$periods['monthly-2027-10']['start'], $periods['monthly-2027-10']['end']], 'le dernier mois ne s\'arrête pas à la fin du contrat');

	}

	public function testThePeriodsDoNotReadTheContractDates(): void {

		$this->setClock('2027-10-15 12:00:00');

		foreach([Contract::MONTHLY, Contract::BY_DELIVERY] as $invoicing) {

			$invoiced = $this->invoiced($invoicing, $this->served());

			$this->assertEquals(
				ContractLib::getInvoicePeriods($this->contract(invoicing: $invoicing), $invoiced),
				ContractLib::getInvoicePeriods($this->contract(NULL, invoicing: $invoicing), $invoiced),
				'facturé '.$invoicing.', les dates du contrat changent les périodes'
			);

		}

	}

	private function contract(?array $paymentDates = ['2026-11-01', '2027-02-01', '2027-05-01', '2027-08-01'], string $paymentMode = Contract::INVOICE, ?string $invoicing = Contract::MONTHLY): Contract {

		return new Contract([
			'startAt' => '2026-10-22',
			'endAt' => '2027-10-14',
			'paymentMode' => $paymentMode,
			'invoicing' => $invoicing,
			'paymentDates' => $paymentDates,
			'paymentMin' => NULL
		]);

	}

	/**
	 * Les souscriptions facturées au rythme `$invoicing`, comme `SubscriptionLib::getInvoicedByContract()`
	 * les rend, chacune avec ses dates servies.
	 *
	 * @param array<string, int> ...$served les dates servies de chaque souscription
	 */
	private function invoiced(string $invoicing, array ...$served): array {

		$cSubscription = new \Collection();

		foreach($served as $key => $dates) {
			$cSubscription[$key + 1] = new Subscription(['id' => $key + 1, 'served' => $dates]);
		}

		return [$invoicing => $cSubscription];

	}

	/** Les jeudis du contrat 133357 servis jusqu'à `$until` compris. */
	private function servedUntil(string $until): array {
		return array_filter($this->served(), fn(string $date) => ($date <= $until), ARRAY_FILTER_USE_KEY);
	}

	/**
	 * Les jeudis du contrat 133357, sans les deux semaines d'août où le contrat ne livre pas.
	 *
	 * @return array<string, int> chaque date servie, d'un poids d'un panier
	 */
	private function served(): array {

		$served = [];

		$date = new \DateTimeImmutable('2026-10-22');

		while($date->format('Y-m-d') <= '2027-10-14') {

			if(in_array($date->format('Y-m-d'), ['2027-08-12', '2027-08-19'], TRUE) === FALSE) {
				$served[$date->format('Y-m-d')] = 1;
			}

			$date = $date->modify('+1 week');

		}

		return $served;

	}

}
?>
