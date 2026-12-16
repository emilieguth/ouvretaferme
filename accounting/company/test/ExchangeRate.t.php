<?php
namespace company;

/**
 * Les taux de référence de la BCE (chantier pieces-justificatives, lot devise) :
 * - un flux se lit en lignes devise, jour et taux, et un flux illisible ou sans jour n'en rend aucune ;
 * - un flux qui appelle une entité externe ne se lit pas (`LIBXML_NONET`, sans `LIBXML_NOENT`) ;
 * - chaque ligne passe par `build()`, qui refuse une devise, un jour ou un taux hors du schéma ;
 * - un couple devise et jour déjà en base n'est jamais réécrit, et un taux différent se signale ;
 * - le taux d'un jour sans publication est celui du dernier jour publié, jamais au-delà du délai ;
 * - un jour ouvré manquant déclenche le rattrapage, un week-end non.
 *
 * Aucun appel réseau : les flux sont écrits ici, au format de `eurofxref-daily.xml`. Les devises sont
 * XTS et XAU, codes ISO 4217 que la BCE ne publie pas, pour ne croiser aucun taux réel de la table.
 *
 * Lancement : dev/test package=company file=ExchangeRate
 */
class ExchangeRateTest extends \dev\TransactionTest {

	const CURRENCY = 'XTS';
	const CURRENCY_OTHER = 'XAU';

	protected function getTransactionModel(): \ModuleModel {
		return ExchangeRate::model();
	}

	public function setUp(): void {

		parent::setUp();

		$this->setClock('2026-11-04 18:00:00');

	}

	public function testReadFeed(): void {

		$rows = ExchangeRateLib::read(self::getFeed([
			'2026-11-04' => [self::CURRENCY => '1.1267', self::CURRENCY_OTHER => '178.3'],
			'2026-11-03' => [self::CURRENCY => '1.1253'],
		]));

		$this->assertEquals([
			['currency' => self::CURRENCY, 'date' => '2026-11-04', 'rate' => '1.1267'],
			['currency' => self::CURRENCY_OTHER, 'date' => '2026-11-04', 'rate' => '178.3'],
			['currency' => self::CURRENCY, 'date' => '2026-11-03', 'rate' => '1.1253'],
		], $rows, 'une ligne par devise et par jour, telle que reçue');

	}

	public function testReadRefusesWhatIsNotAFeed(): void {

		$this->assertEquals(NULL, ExchangeRateLib::read('<html><body>Maintenance</body></html>'), 'une page sans jour publié ne rend rien');
		$this->assertEquals(NULL, ExchangeRateLib::read('pas du XML'), 'un contenu illisible ne rend rien');
		$this->assertEquals(NULL, ExchangeRateLib::read(self::getFeed([])), 'une enveloppe sans aucun jour ne rend rien');

	}

	public function testReadDoesNotSubstituteExternalEntities(): void {

		$content = '<?xml version="1.0" encoding="UTF-8"?>'
			.'<!DOCTYPE gesmes:Envelope [<!ENTITY xxe SYSTEM "file:///etc/hostname">]>'
			.'<gesmes:Envelope xmlns:gesmes="http://www.gesmes.org/xml/2002-08-01" xmlns="http://www.ecb.int/vocabulary/2002-08-01/eurofxref">'
			.'<Cube><Cube time="2026-11-04"><Cube currency="'.self::CURRENCY.'" rate="&xxe;"/></Cube></Cube>'
			.'</gesmes:Envelope>';

		$this->assertEquals(NULL, ExchangeRateLib::read($content), 'un flux qui appelle une entité externe ne se lit pas, et rien n\'en est substitué');

	}

	public function testSaveCreatesThenNeverRewrites(): void {

		$rows = ExchangeRateLib::read(self::getFeed([
			'2026-11-04' => [self::CURRENCY => '1.1267', self::CURRENCY_OTHER => '178.3'],
		]));

		$report = ExchangeRateLib::getReport();
		ExchangeRateLib::save($rows, $report);

		$this->assertEquals([2, 0, [], []], [$report['created'], $report['existing'], $report['conflicts'], $report['refused']], 'deux taux enregistrés');
		$this->assertEquals(1.1267, $this->getRate(self::CURRENCY, '2026-11-04'), 'le taux enregistré est celui reçu');

		$report = ExchangeRateLib::getReport();
		ExchangeRateLib::save($rows, $report);

		$this->assertEquals([0, 2], [$report['created'], $report['existing']], 'rejoué, le flux ne crée rien');

		$report = ExchangeRateLib::getReport();
		ExchangeRateLib::save(ExchangeRateLib::read(self::getFeed([
			'2026-11-04' => [self::CURRENCY => '1.2000', self::CURRENCY_OTHER => '178.3'],
		])), $report);

		$this->assertEquals([0, 1, 1], [$report['created'], $report['existing'], count($report['conflicts'])], 'un taux différent se signale');
		$this->assertEquals(['currency' => self::CURRENCY, 'date' => '2026-11-04', 'rate' => '1.2000', 'stored' => 1.1267], $report['conflicts'][0], 'le signalement dit les deux taux');
		$this->assertEquals(1.1267, $this->getRate(self::CURRENCY, '2026-11-04'), 'le taux enregistré n\'est pas réécrit');
		$this->assertEquals(1, ExchangeRate::model()->whereCurrency(self::CURRENCY)->count(), 'aucune seconde ligne');

		$this->assertFalse(ExchangeRateLib::isReportClean($report), 'un passage qui signale n\'est pas propre');

	}

	public function testSaveRefusesWhatBuildRefuses(): void {

		$refusals = [
			['currency' => 'xts', 'date' => '2026-11-03', 'rate' => '1.1'],
			['currency' => 'XT1', 'date' => '2026-11-03', 'rate' => '1.1'],
			['currency' => 'XTSS', 'date' => '2026-11-03', 'rate' => '1.1'],
			['currency' => self::CURRENCY, 'date' => '2026-13-01', 'rate' => '1.1'],
			['currency' => self::CURRENCY, 'date' => '03/11/2026', 'rate' => '1.1'],
			['currency' => self::CURRENCY, 'date' => '2026-11-05', 'rate' => '1.1'],
			['currency' => self::CURRENCY, 'date' => '1998-12-31', 'rate' => '1.1'],
			['currency' => self::CURRENCY, 'date' => '2026-11-03', 'rate' => '0'],
			['currency' => self::CURRENCY, 'date' => '2026-11-03', 'rate' => '-1.1'],
			['currency' => self::CURRENCY, 'date' => '2026-11-03', 'rate' => 'abc'],
			['currency' => self::CURRENCY, 'date' => '2026-11-03', 'rate' => 'INF'],
			['currency' => self::CURRENCY, 'date' => '2026-11-03', 'rate' => '1.1234567'],
			['currency' => self::CURRENCY, 'date' => '2026-11-03', 'rate' => '10000000'],
		];

		$report = ExchangeRateLib::getReport();
		ExchangeRateLib::save($refusals, $report);

		$this->assertEquals([0, count($refusals)], [$report['created'], count($report['refused'])], 'chaque ligne hors du schéma est refusée');
		$this->assertEquals(
			['currency.code', 'currency.code', 'currency.check', 'date.check', 'date.check', 'date.check', 'date.check', 'rate.check', 'rate.check', 'rate.check', 'rate.check', 'rate.check', 'rate.check'],
			array_map(fn(string $fail) => str_replace('company\\ExchangeRate::', '', $fail), array_column($report['refused'], 'fail')),
			'le refus nomme la propriété'
		);
		$this->assertEquals(0, ExchangeRate::model()->whereCurrency('IN', [self::CURRENCY, 'xts', 'XT1', 'XTSS'])->count(), 'rien n\'est écrit');

		foreach(array_unique(array_column($report['refused'], 'fail')) as $fail) {
			$this->assertTrue(AlertUi::getError(str_replace('company\\', '', $fail), []) !== NULL, $fail.' a son message');
		}

		$report = ExchangeRateLib::getReport();
		ExchangeRateLib::save([
			['currency' => self::CURRENCY, 'date' => '1999-01-04', 'rate' => '1912400'],
			['currency' => self::CURRENCY, 'date' => '2026-11-04', 'rate' => '0.585274'],
		], $report);

		$this->assertEquals(2, $report['created'], 'les bornes de l\'historique passent : TRL au plus haut, six décimales, le jour même');

	}

	public function testGetByDateTakesTheLastPublishedDay(): void {

		$report = ExchangeRateLib::getReport();
		ExchangeRateLib::save(ExchangeRateLib::read(self::getFeed([
			'2026-10-30' => [self::CURRENCY => '1.16'],
			'2026-10-29' => [self::CURRENCY => '1.15'],
		])), $report);

		$this->assertEquals(1.16, ExchangeRateLib::getByDate(self::CURRENCY, '2026-10-30')['rate'], 'le jour publié');
		$this->assertEquals(1.15, ExchangeRateLib::getByDate(self::CURRENCY, '2026-10-29')['rate'], 'la veille garde son taux');
		$this->assertEquals('2026-10-30', ExchangeRateLib::getByDate(self::CURRENCY, '2026-10-31')['date'], 'un samedi prend le vendredi');
		$this->assertEquals('2026-10-30', ExchangeRateLib::getByDate(self::CURRENCY, '2026-11-02')['date'], 'un lundi sans publication aussi');
		$this->assertEquals('2026-10-30', ExchangeRateLib::getByDate(self::CURRENCY, '2026-11-05')['date'], 'six jours après, encore');
		$this->assertTrue(ExchangeRateLib::getByDate(self::CURRENCY, '2026-11-06')->empty(), 'sept jours après, plus rien (EXCHANGE_RATE_DELAY)');
		$this->assertTrue(ExchangeRateLib::getByDate(self::CURRENCY, '2026-10-28')->empty(), 'avant le premier jour, rien');
		$this->assertTrue(ExchangeRateLib::getByDate(self::CURRENCY_OTHER, '2026-10-30')->empty(), 'une devise sans taux, rien');

	}

	public function testGetByDatesTakesWhatGetByDateTakes(): void {

		$report = ExchangeRateLib::getReport();
		ExchangeRateLib::save(ExchangeRateLib::read(self::getFeed([
			'2026-10-30' => [self::CURRENCY => '1.16', self::CURRENCY_OTHER => '0.0003'],
			'2026-10-29' => [self::CURRENCY => '1.15'],
			'2026-10-20' => [self::CURRENCY => '1.12'],
		])), $report);

		$dates = [
			self::CURRENCY => ['2026-10-19', '2026-10-20', '2026-10-26', '2026-10-27', '2026-10-29', '2026-10-30', '2026-11-02', '2026-11-05', '2026-11-06', '2026-10-30'],
			self::CURRENCY_OTHER => ['2026-10-29', '2026-10-30', '2026-11-05'],
			'XXX' => ['2026-10-30'],
		];

		$rates = ExchangeRateLib::getByDates($dates);

		foreach($dates as $currency => $currencyDates) {
			foreach($currencyDates as $date) {
				$this->assertEquals(ExchangeRateLib::getByDate($currency, $date)->getArrayCopy(), $rates[$currency][$date]->getArrayCopy(), $currency.' le '.$date.' : le même taux, ou aucun');
			}
		}

		$this->assertEquals('2026-10-20', $rates[self::CURRENCY]['2026-10-26']['date'], 'contrôle du décor : six jours après un taux isolé, encore lui');
		$this->assertTrue($rates[self::CURRENCY]['2026-10-27']->empty(), 'contrôle du décor : sept jours après, plus rien');
		$this->assertEquals([], ExchangeRateLib::getByDates([]), 'sans date, rien à lire');

	}

	public function testGapIsAMissingWorkingDay(): void {

		$this->assertTrue(ExchangeRateLib::hasGap('2026-11-02', self::CURRENCY), 'aucun jour enregistré, tout manque');

		$report = ExchangeRateLib::getReport();
		ExchangeRateLib::save(ExchangeRateLib::read(self::getFeed([
			'2026-10-30' => [self::CURRENCY => '1.16'],
			'2026-10-29' => [self::CURRENCY => '1.15'],
		])), $report);

		$this->assertFalse(ExchangeRateLib::hasGap('2026-11-02', self::CURRENCY), 'du vendredi au lundi, le week-end ne manque pas');
		$this->assertTrue(ExchangeRateLib::hasGap('2026-11-03', self::CURRENCY), 'du vendredi au mardi, le lundi manque');
		$this->assertFalse(ExchangeRateLib::hasGap('2026-10-30', self::CURRENCY), 'le jour même ne compte pas, la veille est là');

	}

	private function getRate(string $currency, string $date): ?float {

		$eExchangeRate = ExchangeRate::model()
			->select('rate')
			->whereCurrency($currency)
			->whereDate($date)
			->get();

		return $eExchangeRate->empty() ? NULL : $eExchangeRate['rate'];

	}

	/** Un flux au format de `eurofxref-daily.xml`, un bloc par jour. */
	private static function getFeed(array $days): string {

		$cubes = '';

		foreach($days as $date => $rates) {

			$cubes .= '<Cube time="'.$date.'">';

			foreach($rates as $currency => $rate) {
				$cubes .= '<Cube currency="'.$currency.'" rate="'.$rate.'"/>';
			}

			$cubes .= '</Cube>';

		}

		return '<?xml version="1.0" encoding="UTF-8"?>'
			.'<gesmes:Envelope xmlns:gesmes="http://www.gesmes.org/xml/2002-08-01" xmlns="http://www.ecb.int/vocabulary/2002-08-01/eurofxref">'
			.'<gesmes:subject>Reference rates</gesmes:subject>'
			.'<gesmes:Sender><gesmes:name>European Central Bank</gesmes:name></gesmes:Sender>'
			.'<Cube>'.$cubes.'</Cube>'
			.'</gesmes:Envelope>';

	}

}
?>
