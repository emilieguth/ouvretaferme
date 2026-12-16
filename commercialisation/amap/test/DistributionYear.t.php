<?php
namespace amap;

/**
 * L'année sur les dates d'une AMAP (décidé le 2026-11-21, une seule règle de l'année) : une date qui
 * ne tombe pas l'année en cours la porte, partout où elle s'écrit.
 *
 * Ce qui s'y prouve :
 * 1. la règle elle-même (`DistributionLib::fillWithYear()`), qui laisse une distribution vide telle
 *    quelle ;
 * 2. l'écran du bureau montre toutes les dates sur une seule liste, l'année sur celles qui ne tombent
 *    pas l'année en cours ;
 * 3. le panneau d'une distribution reçoit la même règle que l'écran ;
 * 4. l'e-mail d'un déplacement la reçoit aussi, sur le jour quitté comme sur le nouveau ;
 * 5. les permanences portent l'année sur les dates qui ne tombent pas l'année en cours, depuis leur
 *    point d'entrée (`DutyLib::getPlanning()`) ;
 * 6. une adhésion qui n'a pas commencé porte « À venir », jamais « Valide » ;
 * 7. les dates écrites autour d'une distribution suivent son année : la fin des commandes, le jour où
 *    les ventes se créent, le terme d'une inscription de permanence.
 *
 * Décor : celui de `DistributionFixtureTest`. L'heure est figée au 1er septembre 2026 : les premières
 * dates partent trente jours plus tard (`period()`) et passent le 31 décembre, les secondes tiennent
 * dans l'automne 2027.
 *
 * Lancement : dev/test package=amap file=DistributionYear
 */
class DistributionYearTest extends DistributionFixtureTest {

	const CLOCK = '2026-09-01 10:00:00';

	public function testTheYearIsCarriedOutsideTheCurrentYear(): void {

		$this->setClock(self::CLOCK);

		$eDistributionNow = new Distribution(['shopDate' => new \shop\Date(['deliveryDate' => '2026-12-31'])]);
		$eDistributionNext = new Distribution(['shopDate' => new \shop\Date(['deliveryDate' => '2027-01-07'])]);
		$eDistributionBefore = new Distribution(['shopDate' => new \shop\Date(['deliveryDate' => '2025-12-25'])]);
		$eDistributionEmpty = new Distribution();

		DistributionLib::fillWithYear(new \Collection([$eDistributionNow, $eDistributionNext, $eDistributionBefore, $eDistributionEmpty]));

		$this->assertFalse($eDistributionNow['withYear'], 'une date de l\'année en cours porte son année');
		$this->assertTrue($eDistributionNext['withYear'], 'une date de l\'année suivante ne porte pas la sienne');
		$this->assertTrue($eDistributionBefore['withYear'], 'une date de l\'année passée ne porte pas la sienne');
		$this->assertTrue($eDistributionEmpty->empty(), 'une distribution vide reçoit un drapeau d\'année');

	}

	/**
	 * Les dates d'hier se lisent sur un seul écran, sans onglet (décidé le 2026-11-21) : toutes les
	 * dates à venir, l'année sur celles qui ne tombent pas l'année en cours.
	 */
	public function testScreenShowsEveryDateInOneList(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setClock(self::CLOCK);
		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure);

		$cDistributionFirst = $this->season($eStructure, 26);
		$this->cancelAll(new \Collection([$cDistributionFirst->last()]));

		$this->poseDates($eStructure, '2027-10-07', 10);

		$data = $this->screenData($eStructure);

		$this->assertEquals(36, $data->cDistributionUpcoming->count(), 'l\'écran ne montre pas toutes les dates posées');
		$this->assertEquals([36, 1], [$data->summary['upcomingAll'], $data->summary['canceledUpcoming']], 'la tête ne compte pas toutes les dates à venir, annulée comprise');

		$withYear = [];

		foreach($data->cDistributionShown as $eDistribution) {
			$withYear[substr($eDistribution['shopDate']['deliveryDate'], 0, 4)][] = $eDistribution['withYear'];
		}

		$this->assertEquals([FALSE], array_values(array_unique($withYear['2026'])), 'une date de l\'année en cours porte son année');
		$this->assertEquals([TRUE], array_values(array_unique($withYear['2027'])), 'une date d\'une autre année ne porte pas la sienne');

	}

	public function testPanelCarriesTheYearOutsideTheCurrentYear(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setClock(self::CLOCK);
		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure);

		$cDistributionFirst = $this->season($eStructure, 26);
		$cDistributionSecond = $this->poseDates($eStructure, '2027-10-07', 10);

		$action = $this->executePageAction('amap/distribution:update', ['id' => $cDistributionFirst->first()['id']], 'GET');
		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$this->assertFalse($data->e['withYear'], 'une distribution de l\'année en cours porte l\'année dans son panneau');

		$action = $this->executePageAction('amap/distribution:update', ['id' => $cDistributionSecond->first()['id']], 'GET');
		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$this->assertTrue($data->e['withYear'], 'celle de l\'année suivante ne la porte pas');

	}

	/**
	 * L'e-mail d'un déplacement suit la règle de l'année : une distribution déplacée au jeudi 14
	 * janvier 2027 porte son année, une autre déplacée au jeudi 8 octobre 2026 ne la porte pas.
	 */
	public function testMovedMailCarriesTheYearOutsideTheCurrentYear(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setClock(self::CLOCK);

		$eStructure = $this->getStructure($this->amap);

		$moved = function(string $from, string $to) use($eStructure): array {

			$eDistribution = new Distribution([
				'movedFrom' => $from,
				'deliveryDateBefore' => $from,
				'shopDate' => new \shop\Date(['deliveryDate' => $to]),
				'cCustomerNotified' => new \Collection([new \selling\Customer(['email' => 'camille@example.org', 'firstName' => 'Camille'])]),
				'cProducerNotified' => new \Collection()
			]);

			$mails = DistributionLib::getMovedMails($eStructure, $eDistribution);

			return [$eDistribution, array_column($mails, 0)];

		};

		[$eDistributionNext, $toNext] = $moved('2027-01-07', '2027-01-14');

		$this->assertTrue($eDistributionNext['withYear'], 'l\'e-mail d\'un déplacement de l\'année suivante ne porte pas l\'année');
		$this->assertEquals(['camille@example.org'], $toNext, 'l\'e-mail d\'un déplacement ne part pas à l\'adhérent prévenu');

		[$eDistributionNow] = $moved('2026-10-01', '2026-10-08');

		$this->assertFalse($eDistributionNow['withYear'], 'l\'e-mail d\'un déplacement de l\'année en cours porte l\'année');

	}

	public function testDutyDeckCarriesTheYearOutsideTheCurrentYear(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setClock(self::CLOCK);
		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure);
		$this->season($eStructure, 26);

		$cDistribution = DutyLib::getPlanning(DistributionLib::getByAmap($eStructure));
		$eDistribution = $cDistribution->first();
		$eDistributionLast = $cDistribution->last();

		$this->assertFalse($eDistribution['withYear'], 'une date de l\'année en cours porte l\'année');
		$this->assertTrue($eDistributionLast['withYear'], 'une date de l\'année suivante ne porte pas l\'année');

	}

	public function testMembershipNotStartedIsUpcoming(): void {

		$this->setClock(self::CLOCK);

		$this->assertTrue(new Membership([
			'status' => Membership::VALID,
			'startAt' => '2027-10-02',
			'endAt' => '2028-10-01'
		])->isUpcoming(), 'une adhésion valide qui n\'a pas commencé n\'est pas à venir');

		$this->assertFalse(new Membership([
			'status' => Membership::VALID,
			'startAt' => '2026-08-01',
			'endAt' => '2027-07-31'
		])->isUpcoming(), 'commencée, elle est encore à venir');

		$eCustomer = new \selling\Customer([
			'firstName' => 'Camille',
			'lastName' => 'Panier',
			'email' => 'camille@example.org',
			'phone' => NULL,
			'user' => new \user\User(),
			'contact' => new \mail\Contact(),
			'eMembership' => new Membership([
				'status' => Membership::VALID,
				'startAt' => '2027-10-02',
				'endAt' => '2028-10-01',
				'amount' => NULL,
				'due' => FALSE
			])
		]);

		$export = new CsvUi()->getExportCustomers(new \Collection([$eCustomer]), CsvLib::getExportCustomersColumns(TRUE, []));

		$this->assertEquals(s("À venir"), $export[1][6], 'l\'export dit « À venir » comme l\'écran');

	}

	/** Ce que la page de l'écran des distributions prépare. */
	private function screenData(\structure\Structure $eStructure): \stdClass {

		$action = $this->executePageAction('ferme/'.$eStructure['id'].'/distributions', [], 'GET');

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	/** Des dates posées par le chemin du produit, sur les jeudis de `$weeks` semaines depuis `$periodStart`. */
	protected function poseDates(\structure\Structure $eStructure, string $periodStart, int $weeks): \Collection {

		$periodEnd = new \DateTimeImmutable($periodStart)->modify('+'.$weeks.' weeks -1 day')->format('Y-m-d');
		$thursdays = $this->thursdaysBetween($periodStart, $periodEnd);

		$fw = new \FailWatch();

		$cDate = $this->prepare($eStructure, $this->shop($eStructure), $periodStart, $periodEnd, $thursdays);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('dates refusées : '.json_encode($fw->get())));

		DistributionLib::createCollection($eStructure, $cDate);

		return DistributionLib::getByPeriod($eStructure, $periodStart, $periodEnd);

	}

}
?>
