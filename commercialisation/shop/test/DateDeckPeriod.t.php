<?php
namespace shop;

/**
 * Les deux périodes que la liste des livraisons d'une boutique écrit en toutes lettres :
 * - la prise de commandes d'une livraison dépliée, onglet Ventes (`DateUi::getSalesPeriod()`), qui ne se dit pas
 *   ouverte dans une boutique fermée à ses clients (`Shop::isClosedToCustomers()`), la question que lisent déjà la
 *   tête de la boutique, la marque et la bande de chaque livraison ;
 * - le résumé des livraisons à venir (`DateUi::getDeckNextSummary()`), qui écrit l'année de ses deux bouts dès
 *   qu'ils ne tombent pas la même année : « du mardi 15 décembre au mardi 16 novembre » se lisait comme une fin
 *   avant le début, sur une AMAP qui planifie ses livraisons un an à l'avance.
 *
 * Les phrases attendues se composent par les mêmes `s()` que l'écran : le contrat éprouvé est que la phrase d'une
 * boutique fermée n'est pas celle qui dit les commandes ouvertes, et que la plage porte ses années.
 *
 * Aucune écriture en base : boutique et livraisons sont posées en mémoire, sur une structure productrice, dont la
 * boutique n'a aucune fonction AMAP à lire. Les deux méthodes sont protégées et s'appellent par réflexion, comme
 * `DateClosedBadge`.
 *
 * Lancement : dev/test package=shop file=DateDeckPeriod
 */
class DateDeckPeriodTest extends \Test {

	public function testSalesPeriodIsNotOpenInAClosedShop(): void {

		$eDate = new Date([
			'deliveryDate' => '2026-12-08',
			'orderStartAt' => '2026-12-04 08:00:00',
			'orderEndAt' => '2026-12-07 23:59:00'
		]);

		$period = [
			'from' => lcfirst(\util\DateUi::getDayName(5)).' '.\util\DateUi::textual('2026-12-04 08:00:00', \util\DateUi::DAY_MONTH | \util\DateUi::TIME_HOUR_MINUTE),
			'to' => lcfirst(\util\DateUi::getDayName(1)).' '.\util\DateUi::textual('2026-12-07 23:59:00', \util\DateUi::DAY_MONTH | \util\DateUi::TIME_HOUR_MINUTE)
		];

		$open = '<div class="util-info">'.s("Prise de commandes ouvertes du {from} au {to}", $period).'</div>';
		$closed = '<div class="util-info">'.s("Prise de commandes du {from} au {to}", $period).'</div>';

		$this->assertEquals($open, $this->invoke('getSalesPeriod', $this->getShop(Shop::OPEN), $eDate), 'témoin : une boutique ouverte ne dit plus ses commandes ouvertes');
		$this->assertEquals($closed, $this->invoke('getSalesPeriod', $this->getShop(Shop::CLOSED), $eDate), 'une boutique fermée à ses clients dit ses commandes ouvertes');

	}

	public function testNextSummaryCarriesTheYearsAcrossNewYear(): void {

		$cDate = $this->getDates(['2026-12-15', '2027-03-02', '2027-11-16']);

		$this->assertEquals(
			s("Du {from} au {to}", [
				'from' => mb_strtolower(\util\DateUi::getDayName(2).' '.\util\DateUi::textual('2026-12-15', \util\DateUi::DATE)),
				'to' => mb_strtolower(\util\DateUi::getDayName(2).' '.\util\DateUi::textual('2027-11-16', \util\DateUi::DATE))
			]),
			$this->invoke('getDeckNextSummary', $cDate),
			'les livraisons à venir sur deux années se résument sans leurs années'
		);

		$cDate = $this->getDates(['2027-03-02', '2027-11-16']);

		$this->assertEquals(
			s("Du {from} au {to}", [
				'from' => mb_strtolower(\util\DateUi::getDayName(2).' '.\util\DateUi::textual('2027-03-02', \util\DateUi::DAY_MONTH)),
				'to' => mb_strtolower(\util\DateUi::getDayName(2).' '.\util\DateUi::textual('2027-11-16', \util\DateUi::DAY_MONTH))
			]),
			$this->invoke('getDeckNextSummary', $cDate),
			'témoin : des livraisons à venir dans une seule année se résument avec leur année'
		);

	}

	private function getShop(string $status): Shop {

		return new Shop([
			'status' => $status,
			'structure' => new \structure\Structure(['type' => \structure\Structure::PRODUCER])
		]);

	}

	private function getDates(array $days): \Collection {

		$cDate = new \Collection();

		foreach($days as $key => $day) {
			$cDate[$key + 1] = new Date(['id' => $key + 1, 'deliveryDate' => $day]);
		}

		return $cDate;

	}

	private function invoke(string $name, mixed ...$arguments): string {

		$method = new \ReflectionMethod(DateUi::class, $name);

		return $method->invoke(new DateUi(), ...$arguments);

	}

}
