<?php
namespace amap;

/**
 * Un panier reporté après la fin du contrat est facturé dans la période de la date où il est livré :
 * au mois, dans le mois de cette date, à chaque livraison, sur cette date.
 *
 * Le report de livraison du producteur partait vers la prochaine date qu'il tenait, que la fin du
 * contrat ne bornait pas : le panier était servi après elle, et sa vente datée de ce jour-là
 * (`SaleLib::createByDistribution()`). Le geste est retiré (décidé le 2026-11-22), et les paniers
 * qu'il a reportés sont toujours facturés ainsi.
 *
 * Ce qui s'y prouve :
 * 1. à chaque livraison, le panier reporté a sa période, de son seul jour, la date qu'il a quittée
 *    n'en a plus, et deux souscriptions proposent chaque date servie une fois, dans l'ordre ;
 * 2. à chaque livraison, une date d'après le jour, le report compris, n'est pas proposée ;
 * 3. au mois, le mois de la fin s'allonge jusqu'au report qui y tombe, et le mois d'un report plus
 *    tardif s'ajoute, borné au report, sans les mois vides d'entre les deux ;
 * 4. une date servie de poids nul après la fin, d'une commande par date sans case, n'étend rien et
 *    n'ouvre aucune période.
 *
 * Les cas sont montés en mémoire : une saison du 22/10/2026 au 14/10/2027, des jeudis servis. Le
 * panier du 14/10 y part au 04/11.
 *
 * Lancement : dev/test package=amap file=ContractInvoicePostponed
 */
class ContractInvoicePostponedTest extends SubscriptionFixtureTest {

	private const END_AT = '2027-10-14';
	private const POSTPONED_AT = '2027-11-04';

	public function testAPostponedDeliveryIsADateByDelivery(): void {

		$this->setClock('2027-11-15 12:00:00');

		$periods = ContractLib::getInvoicePeriods($this->contractInMemory(), [
			Contract::BY_DELIVERY => $this->subscriptions($this->servedPostponed())
		]);

		$this->assertTrue(array_key_exists('by-delivery-'.self::POSTPONED_AT, $periods), 'le panier livré après la fin n\'a pas sa période');
		$this->assertEquals([self::POSTPONED_AT, self::POSTPONED_AT], [$periods['by-delivery-'.self::POSTPONED_AT]['start'], $periods['by-delivery-'.self::POSTPONED_AT]['end']], 'la période du panier reporté couvre d\'autres jours que le sien');
		$this->assertFalse(array_key_exists('by-delivery-'.self::END_AT, $periods), 'la date quittée par le panier reporté est encore proposée');
		$this->assertEquals('by-delivery-'.self::POSTPONED_AT, array_key_last($periods), 'le panier reporté n\'est pas la dernière période');

		// Une souscription sans report ajoute ses dates, celle de la fin comprise, sans retirer la date du report.
		$periods = ContractLib::getInvoicePeriods($this->contractInMemory(), [
			Contract::BY_DELIVERY => $this->subscriptions($this->servedPostponed(), $this->served())
		]);

		$this->assertEquals(
			array_map(fn(string $date) => 'by-delivery-'.$date, array_keys($this->served() + [self::POSTPONED_AT => 1])),
			array_keys($periods),
			'deux souscriptions ne proposent pas chaque date servie une fois, dans l\'ordre'
		);

	}

	public function testAFutureDeliveryIsNotOffered(): void {

		// Le 15/06, les dates d'après le jour, le report après la fin compris, n'ont rien de livré.
		$this->setClock('2027-06-15 12:00:00');

		$periods = ContractLib::getInvoicePeriods($this->contractInMemory(), [
			Contract::BY_DELIVERY => $this->subscriptions($this->servedPostponed())
		]);

		$this->assertEquals(
			array_map(fn(string $date) => 'by-delivery-'.$date, array_keys(array_filter($this->served(), fn(string $date) => $date <= '2027-06-15', ARRAY_FILTER_USE_KEY))),
			array_keys($periods),
			'une date d\'après le jour est proposée, ou une date passée ne l\'est pas'
		);

	}

	public function testTheMonthOfAPostponedDeliveryIsOffered(): void {

		$this->setClock('2027-11-15 12:00:00');

		$periods = ContractLib::getInvoicePeriods($this->contractInMemory(), [
			Contract::MONTHLY => $this->subscriptions($this->servedPostponed())
		]);

		$periodNovember = array_key_exists('monthly-2027-11', $periods)
			? [$periods['monthly-2027-11']['start'], $periods['monthly-2027-11']['end']]
			: NULL;

		$this->assertEquals(['2027-11-01', self::POSTPONED_AT], $periodNovember, 'le mois du panier livré après la fin n\'est pas proposé');

		$periods = ContractLib::getInvoicePeriods($this->contractInMemory(), [
			Contract::MONTHLY => $this->subscriptions($this->served())
		]);

		$this->assertFalse(array_key_exists('monthly-2027-11', $periods), 'sans report, un mois d\'après la fin est proposé');

		// Un report dans le mois de la fin allonge ce mois, sans en ouvrir un autre.
		$periods = ContractLib::getInvoicePeriods($this->contractInMemory(), [
			Contract::MONTHLY => $this->subscriptions($this->servedPostponed('2027-10-21'))
		]);

		$this->assertEquals('2027-10-21', $periods['monthly-2027-10']['end'], 'le mois de la fin ne prend pas le panier livré après elle');
		$this->assertFalse(array_key_exists('monthly-2027-11', $periods), 'un report dans le mois de la fin ouvre le mois suivant');

	}

	public function testOnlyTheMonthOfThePostponedDeliveryIsAdded(): void {

		$this->setClock('2027-12-15 12:00:00');

		$periods = ContractLib::getInvoicePeriods($this->contractInMemory(), [
			Contract::MONTHLY => $this->subscriptions($this->servedPostponed('2027-12-02'))
		]);

		$this->assertFalse(array_key_exists('monthly-2027-11', $periods), 'un mois sans livraison, entre la fin du contrat et le report, est proposé');

		$periodDecember = array_key_exists('monthly-2027-12', $periods)
			? [$periods['monthly-2027-12']['start'], $periods['monthly-2027-12']['end']]
			: NULL;

		$this->assertEquals(['2027-12-01', '2027-12-02'], $periodDecember, 'le mois du panier livré deux mois après la fin n\'est pas proposé');
		$this->assertEquals(self::END_AT, $periods['monthly-2027-10']['end'], 'un report d\'un autre mois allonge le mois de la fin');

	}

	public function testADateWithoutWeightAfterTheEndExtendsNothing(): void {

		$this->setClock('2027-11-15 12:00:00');

		// Une date retenue d'une commande par date sans case : elle ne facture rien.
		$served = $this->served() + [self::POSTPONED_AT => 0];

		$periods = ContractLib::getInvoicePeriods($this->contractInMemory(), [
			Contract::BY_DELIVERY => $this->subscriptions($served)
		]);

		$this->assertFalse(array_key_exists('by-delivery-'.self::POSTPONED_AT, $periods), 'une date sans rien à facturer est proposée à la livraison');

		$periods = ContractLib::getInvoicePeriods($this->contractInMemory(), [
			Contract::MONTHLY => $this->subscriptions($served)
		]);

		$this->assertEquals(self::END_AT, $periods['monthly-2027-10']['end'], 'une date sans rien à facturer allonge le mois de la fin');
		$this->assertFalse(array_key_exists('monthly-2027-11', $periods), 'une date sans rien à facturer ouvre un mois');

	}

	private function contractInMemory(): Contract {

		return new Contract([
			'startAt' => '2026-10-22',
			'endAt' => self::END_AT,
			'paymentMode' => Contract::INVOICE,
			'invoicing' => Contract::MONTHLY,
			'paymentDates' => []
		]);

	}

	/**
	 * Les souscriptions d'un rythme, comme `SubscriptionLib::getInvoicedByContract()` les rend, chacune
	 * avec ses dates servies.
	 *
	 * @param array<string, int> ...$served les dates servies de chaque souscription
	 */
	private function subscriptions(array ...$served): \Collection {

		$cSubscription = new \Collection();

		foreach($served as $key => $dates) {
			$cSubscription[$key + 1] = new Subscription(['id' => $key + 1, 'served' => $dates]);
		}

		return $cSubscription;

	}

	/** Les jeudis du contrat, le panier du 14/10 servi à `$postponedAt`, le 04/11 par défaut. */
	private function servedPostponed(string $postponedAt = self::POSTPONED_AT): array {

		$served = $this->served();

		unset($served[self::END_AT]);
		$served[$postponedAt] = 1;

		return $served;

	}

	/** @return array<string, int> les jeudis du 22/10/2026 au 14/10/2027, d'un panier chacun */
	private function served(): array {

		$served = [];

		for($date = new \DateTimeImmutable('2026-10-22'); $date->format('Y-m-d') <= self::END_AT; $date = $date->modify('+1 week')) {
			$served[$date->format('Y-m-d')] = 1;
		}

		return $served;

	}

}
?>
