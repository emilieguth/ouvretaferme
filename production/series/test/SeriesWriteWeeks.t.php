<?php
namespace series;
/**
 * Les semaines de la frise du formulaire de série (SeriesWrite, static/js/seriesWrite.js), jouées sous node avec
 * week.js, comme le navigateur les charge : l'axe compte les semaines ISO l'une après l'autre depuis la semaine 1 de
 * la saison. 2026 a une semaine 53, entre la 52 et la semaine 1 de 2027 ; 2025 n'en a pas.
 *
 * Lancement : dev/test package=series file=SeriesWriteWeeks
 */
class SeriesWriteWeeksTest extends \Test {

	public function testWeek53(): void {

		$results = $this->play('
			const frise = {dataset: {season: "2026"}};

			emit({
				axis: [52, 53, 54].map(index => SeriesWrite.format(frise, index)),
				parse53: SeriesWrite.parse(frise, "2026-W53"),
				parseNext: SeriesWrite.parse(frise, "2027-W01"),
				missing: SeriesWrite.parse(frise, "2025-W53") === null,
				parseBefore: SeriesWrite.parse(frise, "2025-W52"),
				before: SeriesWrite.format(frise, 0),
				label: [SeriesWrite.weekOf(frise, 53), SeriesWrite.yearOf(frise, 53)],
				monday: SeriesWrite.monday(frise, 53).toISOString().substring(0, 10),
				sunday: SeriesWrite.indexOf(frise, new Date(Date.UTC(2027, 0, 3))),
				first: SeriesWrite.monday(frise, 1).toISOString().substring(0, 10)
			});
		');

		$this->assertEquals(['2026-W52', '2026-W53', '2027-W01'], $results['axis'] ?? NULL, 'la semaine 53 de 2026 a sa place, entre la 52 et la semaine 1 de 2027');
		$this->assertEquals([53, 54], [$results['parse53'] ?? NULL, $results['parseNext'] ?? NULL], 'la semaine 53 et la semaine 1 suivante ne se confondent plus');
		$this->assertEquals(TRUE, $results['missing'] ?? NULL, 'la semaine 53 de 2025 n\'existe pas');
		$this->assertEquals([0, '2025-W52'], [$results['parseBefore'] ?? NULL, $results['before'] ?? NULL], 'la dernière semaine de l\'année d\'avant précède la semaine 1');
		$this->assertEquals([53, 2026], $results['label'] ?? NULL, 'la tuile dit s53 · 2026');
		$this->assertEquals('2026-12-28', $results['monday'] ?? NULL, 'le lundi de la semaine 53');
		$this->assertEquals(53, $results['sunday'] ?? NULL, 'le dimanche 3 janvier 2027 est dans la semaine 53 de 2026');
		$this->assertEquals('2025-12-29', $results['first'] ?? NULL, 'la semaine 1 de 2026 commence le 29 décembre 2025');

	}

	// Les bornes d'un itinéraire suivent le cycle choisi dans le formulaire, et une série n'en a pas. Une étape enregistrée
	// au-delà ne saute pas vers elles : elle reste, ou s'en rapproche
	public function testItineraryBounds(): void {

		$results = $this->play('
			const bounds = '.json_encode([
				Series::ANNUAL => \sequence\Flow::getSeasonBounds(2024, perennial: FALSE),
				Series::PERENNIAL => \sequence\Flow::getSeasonBounds(2024, perennial: TRUE),
			]).';
			const create = (cycle, values = {}) => ({
				dataset: {season: "2024", texts: JSON.stringify((cycle === null) ? {} : {years: {"-1": "n-1", "0": "n", "1": "n+1"}}), ...((cycle === null) ? {} : {bounds: JSON.stringify(bounds)})},
				firstParent: () => ({qs: () => ({value: cycle})}),
				...values
			});
			const annual = create("annual");
			const at = week => SeriesWrite.parse(annual, week);
			const limit = (cycle, weeks, shift) => SeriesWrite.limit(create(cycle), weeks.map(at), shift);

			emit({
				right: limit("annual", ["2024-W10", "2025-W20"], 40),
				left: limit("annual", ["2023-W30", "2024-W10"], -40),
				inside: limit("annual", ["2024-W10", "2024-W20"], 3),
				perennial: [limit("perennial", ["2024-W10", "2024-W50"], 40), limit("perennial", ["2024-W10", "2024-W50"], -40)],
				beyond: [limit("annual", ["2025-W40"], 5), limit("annual", ["2025-W40"], -5), limit("annual", ["2023-W10"], -5)],
				series: limit(null, ["2024-W10"], 400),
				empty: SeriesWrite.panBounds(create("annual", {axis: [-3, 18], span: null})),
				late: SeriesWrite.panBounds(create("annual", {axis: [-3, 18], span: [14, 19]})),
				single: SeriesWrite.panBounds(create("perennial", {axis: [-3, 18], span: [2, 5]})),
				free: SeriesWrite.panBounds(create(null, {axis: [-3, 18], span: null})),
				named: SeriesWrite.namedMonths(annual)
			});
		');

		$this->assertEquals([6, -4, 3], [$results['right'] ?? NULL, $results['left'] ?? NULL, $results['inside'] ?? NULL], 'un cycle annuel s\'arrête entier à la semaine 26 de n+1 et de n-1');
		$this->assertEquals([2, -9], $results['perennial'] ?? NULL, 'une pérenne reste dans sa saison');
		$this->assertEquals([0, -5, 0], $results['beyond'] ?? NULL, 'une étape enregistrée au-delà reste ou se rapproche, sans sauter à la borne');
		$this->assertEquals(400, $results['series'] ?? NULL, 'une série n\'a pas de borne');
		$this->assertEquals([-7, 18], $results['empty'] ?? NULL, 'la fenêtre d\'un itinéraire vide va de juin n-1 à juin n+1');
		$this->assertEquals([-5, 19], $results['late'] ?? NULL, 'elle garde la marge d\'un mois d\'une récolte à la borne');
		$this->assertEquals([-3, 18], $results['single'] ?? NULL, 'celle d\'une pérenne ne défile pas');
		$this->assertEquals([-12, 36], $results['free'] ?? NULL, 'celle d\'une série défile comme avant');
		$this->assertEquals([-12, 24], $results['named'] ?? NULL, 'l\'axe nomme les mois de n-1 à n+1');

	}

	// Une récolte d'itinéraire à cheval sur deux années les nomme n-1 et n+1, et se tait pour n, jamais l'année de référence
	public function testItineraryHarvestYears(): void {

		$texts = new class extends CultivationUi {

			public function getTexts(): array {
				return $this->getFriseItineraryTexts();
			}

		}->getTexts();

		$results = $this->play('
			const harvest = {dataset: {labels: JSON.stringify('.json_encode(\util\FormUi::getWeeksLabels()).')}};
			const frise = {dataset: {season: "2024", bounds: "{}", texts: JSON.stringify('.json_encode($texts).')}, qs: () => harvest};
			const range = (from, to) => SeriesWrite.harvestRange(frise, SeriesWrite.parse(frise, from), SeriesWrite.parse(frise, to), true);

			emit({
				before: range("2023-W46", "2024-W04"),
				after: range("2024-W46", "2025-W06"),
				same: [range("2023-W46", "2023-W48"), range("2024-W40", "2024-W42"), range("2025-W05", "2025-W06")],
				single: [range("2023-W50", "2023-W50"), range("2024-W10", "2024-W10")]
			});
		');

		$this->assertEquals('46 · n-1 à 4', $results['before'] ?? NULL, 'de n-1 à n');
		$this->assertEquals('46 à 6 · n+1', $results['after'] ?? NULL, 'de n à n+1');
		$this->assertEquals(['46 à 48 · n-1', '40 à 42', '5 à 6 · n+1'], $results['same'] ?? NULL, 'une plage dans une seule année ne la dit qu\'une fois');
		$this->assertEquals(['50 · n-1', '10'], $results['single'] ?? NULL, 'une semaine seule');

	}

	/**
	 * Joue `$scenario` sous node avec week.js et seriesWrite.js chargés comme le navigateur les charge, et rend ce que le
	 * scénario passe à `emit()`. Le document et la fenêtre ne servent qu'aux écouteurs que seriesWrite.js pose à son chargement.
	 */
	private function play(string $scenario): array {

		$script = '
			const directory = '.json_encode(LIME_DIRECTORY).';
			const emit = value => process.stdout.write(JSON.stringify(value));

			const { readFileSync } = require("node:fs");
			const vm = require("node:vm");

			const context = vm.createContext({ emit, document: { delegateEventListener: () => {}, addEventListener: () => {} }, window: { addEventListener: () => {} } });
			vm.runInContext(readFileSync(directory + "/framework/util/static/js/week.js").toString("utf8") + "\n;globalThis.UtilWeekSet = UtilWeekSet;", context);
			vm.runInContext(readFileSync(directory + "/production/series/static/js/seriesWrite.js").toString("utf8") + "\n;globalThis.SeriesWrite = SeriesWrite;", context);
			vm.runInContext('.json_encode($scenario).', context);
		';

		return \scene\NodeTest::run($this, $script, 'ce test éprouve les semaines de la frise du formulaire de série');

	}

}
?>
