<?php
namespace series;
/**
 * Combien de copies une duplication demande, et de combien elle les décale (décidé le 2026-12-03).
 *
 * Le serveur compte les copies de chaque série à ses décalages postés, numérotés de 0 sans trou et autant pour chaque
 * série : une copie retirée au milieu du formulaire ne revient pas avec un décalage nul. Une série prend jusqu'à
 * SeriesSetting::DUPLICATE_LIMIT copies ; plusieurs séries jusqu'à SeriesSetting::DUPLICATE_MANY_COPIES chacune, dans
 * la limite de SeriesSetting::DUPLICATE_MANY_TOTAL en tout, décalées de SeriesSetting::DUPLICATE_MANY_INTERVAL au plus.
 *
 * Lancement : dev/test package=series file=DuplicateBounds
 */
class DuplicateBoundsTest extends \planning\HarvestFixtureTest {

	/**
	 * @param array $intervals Par nom de série, ses décalages, indexés par numéro de copie
	 */
	private function post(array $intervals): array {

		$cSeries = [];

		foreach(array_keys($intervals) as $name) {
			$cSeries[$name] = $this->createSeries($name);
		}

		$input = [
			'structure' => $this->eStructure['id'],
			'ids' => array_map(fn(Series $eSeries) => $eSeries['id'], array_values($cSeries)),
			'season' => $this->getSeason(),
			'name' => [],
			'taskInterval' => [],
			'copyPlaces' => 0,
		];

		foreach($intervals as $name => $list) {
			$input['name'][$cSeries[$name]['id']] = array_map(fn($index) => $name.' ('.($index + 2).')', array_combine(array_keys($list), array_keys($list)));
			$input['taskInterval'][$cSeries[$name]['id']] = $list;
		}

		$action = $this->executePage('series/series:doDuplicate', $input, 'POST');
		$copies = Series::model()->whereDuplicateOf('IN', array_values($cSeries))->count();

		return [$action, $copies];

	}

	/** Lecture 1 : deux séries, deux copies de chacune, chaque numéro avec son décalage. */
	public function testSeveralCopiesOfSeveralSeries(): void {

		[$action, $copies] = $this->post(['Annuelle A' => [2, 4], 'Annuelle B' => [2, 6]]);

		$this->assertFalse($action instanceof \NotExpectedAction or $action instanceof \FailAction, 'deux copies de deux séries passent');
		$this->assertEquals(4, $copies, 'deux copies de chacune');

	}

	/** Une copie retirée au milieu laisse un trou que le serveur refuse, plutôt que d'y créer une copie aux mêmes semaines. */
	public function testHoleRefused(): void {

		[$action, $copies] = $this->post(['Annuelle' => [0 => 2, 2 => 6]]);

		$this->assertTrue($action instanceof \NotExpectedAction, 'un trou dans les copies est refusé');
		$this->assertEquals(0, $copies, 'aucune copie');

	}

	public function testDifferentCopiesRefused(): void {

		[$action, $copies] = $this->post(['Annuelle A' => [2, 4], 'Annuelle B' => [2]]);

		$this->assertTrue($action instanceof \NotExpectedAction, 'deux séries à des nombres de copies différents sont refusées');
		$this->assertEquals(0, $copies, 'aucune copie');

	}

	public function testNoCopyRefused(): void {

		[$action, $copies] = $this->post(['Annuelle' => []]);

		$this->assertTrue($action instanceof \NotExpectedAction, 'aucune copie demandée est refusée');
		$this->assertEquals(0, $copies, 'aucune copie');

	}

	/** Une série seule : DUPLICATE_LIMIT copies passent, une de plus est refusée. */
	public function testLimitOfOneSeries(): void {

		[$action] = $this->post(['Annuelle' => array_fill(0, SeriesSetting::DUPLICATE_LIMIT + 1, 0)]);

		$this->assertTrue($action instanceof \NotExpectedAction, 'une copie de trop est refusée');

		[$action, $copies] = $this->post(['Annuelle bis' => array_fill(0, SeriesSetting::DUPLICATE_LIMIT, 0)]);

		$this->assertFalse($action instanceof \NotExpectedAction or $action instanceof \FailAction, 'la limite passe');
		$this->assertEquals(SeriesSetting::DUPLICATE_LIMIT, $copies, 'autant de copies que la limite');

	}

	/** Plusieurs séries : la limite par série, puis le total, une copie de chacune restant possible. */
	public function testCopiesMax(): void {

		$this->assertEquals(SeriesSetting::DUPLICATE_LIMIT, SeriesLib::getDuplicateCopiesMax(1), 'une série');
		$this->assertEquals(min(SeriesSetting::DUPLICATE_MANY_COPIES, intdiv(SeriesSetting::DUPLICATE_MANY_TOTAL, 2)), SeriesLib::getDuplicateCopiesMax(2), 'deux séries');
		$this->assertEquals(intdiv(SeriesSetting::DUPLICATE_MANY_TOTAL, 7), SeriesLib::getDuplicateCopiesMax(7), 'sept séries, bornées par le total');
		$this->assertEquals(1, SeriesLib::getDuplicateCopiesMax(SeriesSetting::DUPLICATE_MANY_TOTAL + 1), 'au-delà du total, une copie de chacune');

		[$action, $copies] = $this->post(['Annuelle A' => array_fill(0, SeriesSetting::DUPLICATE_MANY_COPIES + 1, 0), 'Annuelle B' => array_fill(0, SeriesSetting::DUPLICATE_MANY_COPIES + 1, 0)]);

		$this->assertTrue($action instanceof \NotExpectedAction, 'une copie de trop pour deux séries est refusée');
		$this->assertEquals(0, $copies, 'aucune copie');

	}

	/** Le décalage d'une série seule va jusqu'à SeriesSetting::DUPLICATE_INTERVAL, celui de plusieurs séries jusqu'à SeriesSetting::DUPLICATE_MANY_INTERVAL. */
	public function testIntervalOfSeveralSeries(): void {

		['min' => $min, 'max' => $max] = SeriesSetting::DUPLICATE_MANY_INTERVAL;
		['max' => $maxOne] = SeriesSetting::DUPLICATE_INTERVAL;

		foreach([[FALSE, $maxOne, TRUE], [FALSE, $maxOne + 1, FALSE], [TRUE, $max, TRUE], [TRUE, $min, TRUE], [TRUE, $max + 1, FALSE], [TRUE, $min - 1, FALSE]] as [$many, $interval, $accepted]) {

			$fw = new \FailWatch();

			$eSeries = new Series(['duplicateMany' => $many]);
			$eSeries->build(['taskInterval'], ['taskInterval' => $interval]);

			$this->assertEquals($accepted, $fw->ok(), ($many ? 'plusieurs séries' : 'une série').', décalage de '.$interval.' semaines');

		}

		[$action, $copies] = $this->post(['Annuelle A' => [$max + 1], 'Annuelle B' => [0]]);

		$this->assertTrue($action instanceof \FailAction, 'la route refuse un décalage au-delà de la borne de plusieurs séries');
		$this->assertEquals(0, $copies, 'aucune copie');

	}

}
?>
