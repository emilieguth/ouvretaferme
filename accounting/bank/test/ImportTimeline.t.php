<?php
namespace bank;

/**
 * La page des imports par année (direction D, décidée le 2026-11-03) : ce qui reste à faire monte en tête,
 * toutes années confondues, et chaque mois de la frise dit ce qu'il en garde. La chronologie se monte à la
 * main, `getTimeline()` ne lisant rien en base.
 *
 * Lancement : dev/test package=bank file=ImportTimeline
 */
class ImportTimelineTest extends \Test {

	public function testGapAcrossTwoYears(): void {

		$timeline = $this->getTimeline([
			$this->getImport('2026-01-03', '2026-01-31'),
			$this->getGap('2025-12-30', '2026-01-02'),
			$this->getImport('2025-12-01', '2025-12-29'),
		], '2026-02-10');

		$this->assertEquals([2026, 2025], array_keys($timeline['years']), 'les années touchées par un import, de la plus récente à la plus ancienne');
		$this->assertEquals(1, count($timeline['todo']), 'le trou se compte une fois en tête');
		$this->assertEquals([1, 1], [$timeline['years'][2026]['count'], $timeline['years'][2025]['count']], 'et une fois sur le badge de chacune de ses deux années');

		$rowDecember = $timeline['years'][2025]['months']['2025-12']['rows'][0];
		$rowJanuary = $timeline['years'][2026]['months']['2026-01']['rows'][1];

		$this->assertEquals(['2025-12-30', '2025-12-31', FALSE, TRUE], [$rowDecember['from'], $rowDecember['to'], $rowDecember['isBefore'], $rowDecember['isAfter']], 'décembre montre sa part du trou, qui continue après lui');
		$this->assertEquals(['2026-01-01', '2026-01-02', TRUE, FALSE], [$rowJanuary['from'], $rowJanuary['to'], $rowJanuary['isBefore'], $rowJanuary['isAfter']], 'janvier la sienne, commencée avant lui');

		$this->assertEquals(['todo', 'todo'], [$timeline['years'][2025]['months']['2025-12']['state'], $timeline['years'][2026]['months']['2026-01']['state']], 'les deux mois sont à faire');
		$this->assertEquals('2026-01', $timeline['month'], 'la page ouvre sur le dernier mois à faire');

	}

	public function testAtMostThreeYears(): void {

		$timeline = $this->getTimeline([
			$this->getImport('2026-01-01', '2026-01-31'),
			$this->getImport('2025-01-01', '2025-12-31'),
			$this->getImport('2024-01-01', '2024-12-31'),
			$this->getImport('2023-06-01', '2023-12-31'),
			$this->getGap('2023-01-01', '2023-05-31'),
		], '2026-02-10');

		$this->assertEquals([2026, 2025, 2024], array_keys($timeline['years']), 'les trois dernières années qui ont un import');
		$this->assertEquals(1, count($timeline['todo']), 'le trou d\'une année sans onglet reste en tête');
		$this->assertEquals('2026-02', $timeline['month'], 'sans rien à faire dans les onglets, la page ouvre sur le mois du jour');
		$this->assertEquals('none', $timeline['years'][2026]['months']['2026-02']['state'], 'un mois après le dernier import ne porte pas de coche');
		$this->assertEquals('done', $timeline['years'][2026]['months']['2026-01']['state'], 'un mois couvert la porte');

	}

	public function testYearWithoutImport(): void {

		$timeline = $this->getTimeline([
			$this->getImport('2026-03-01', '2026-03-31'),
			$this->getGap('2025-01-01', '2026-02-28'),
		], '2026-04-02');

		$this->assertEquals([2026], array_keys($timeline['years']), 'une année que seul un trou touche n\'a pas d\'onglet');
		$this->assertEquals(1, $timeline['years'][2026]['count'], 'le trou compte sur l\'onglet de l\'année qu\'il touche aussi');
		$this->assertEquals([TRUE, FALSE], [$timeline['years'][2026]['months']['2026-02']['rows'][0]['isBefore'], $timeline['years'][2026]['months']['2026-02']['rows'][0]['isAfter']], 'février dit le trou commencé avant lui et fini avec lui');

	}

	public function testRefusedUnderGap(): void {

		$eImportRefused = new Import(['id' => 7, 'source' => Import::PDF, 'status' => Import::REFUSED, 'refusal' => Import::BALANCE, 'result' => ['from' => '2026-05-10', 'to' => '2026-05-20']]);

		$timeline = $this->getTimeline([
			$this->getImport('2026-06-01', '2026-06-30'),
			$this->getGap('2026-05-01', '2026-05-31', new \Collection([7 => $eImportRefused])),
			$this->getImport('2026-04-01', '2026-04-30'),
		], '2026-07-01');

		$this->assertEquals(1, count($timeline['todo']), 'le trou et son refus ne font qu\'une chose à faire (G2)');
		$this->assertEquals([7], $timeline['todo'][0]['cImportRefused']->getIds(), 'que porte le trou');
		$this->assertEquals(1, $timeline['years'][2026]['months']['2026-05']['count'], 'mai la compte une fois');

	}

	public function testHead(): void {

		$eImportAccount = new Import(['id' => 8, 'source' => Import::PDF, 'status' => Import::REFUSED, 'refusal' => Import::ACCOUNT, 'result' => []]);
		$eImportReading = new Import(['id' => 9, 'source' => Import::PDF, 'status' => Import::PROCESSING, 'result' => []]);

		$timeline = $this->getTimeline([$this->getImport('2026-01-01', '2026-01-31')], '2026-02-01', new \Collection([8 => $eImportAccount, 9 => $eImportReading]));

		$this->assertEquals([NULL, 8], [$timeline['todo'][0]['from'], $timeline['todo'][0]['import']['id']], 'le refus d\'un autre compte, sans période, monte en tête');
		$this->assertEquals([9], $timeline['cImportReading']->getIds(), 'le relevé en lecture attend à part, sans geste');
		$this->assertEquals(0, $timeline['years'][2026]['count'], 'et ni l\'un ni l\'autre ne compte sur un onglet');

	}

	/** K1 (décidé le 2026-11-03) : un mouvement déjà importé n'est pas un problème, quelle que soit l'origine. */
	public function testAlreadyImportedIsNotTodo(): void {

		$periodSync = $this->getImport('2026-01-10', '2026-01-10', Import::ENABLE_BANKING, Import::NONE, ['alreadyImported' => ['a', 'b']]);
		$periodPartial = $this->getImport('2026-01-01', '2026-01-09', Import::PDF, Import::PARTIAL, ['alreadyImported' => ['c']]);
		$periodFrontier = $this->getImport('2026-01-11', '2026-01-20', Import::PDF, Import::FULL, ['frontier' => [['count' => 2]]]);
		$periodPending = $this->getImport('2026-01-21', '2026-01-31', Import::PDF, Import::FULL, ['pending' => ['f1' => ['apiOrder' => 1]]]);

		$timeline = $this->getTimeline([$periodPending, $periodFrontier, $periodSync, $periodPartial], '2026-02-01');

		$this->assertEquals(
			[$periodPending['import']['id'], $periodFrontier['import']['id']],
			array_map(fn(array $period) => $period['import']['id'], $timeline['todo']),
			'une synchronisation sans nouveauté et un import partiel ne demandent rien, un mouvement à trancher et un jour frontière si'
		);

		$this->assertEquals(2, $timeline['years'][2026]['months']['2026-01']['count'], 'janvier en compte deux');

	}

	public function testDeclaration(): void {

		$timeline = $this->getTimeline([
			$this->getImport('2026-03-01', '2026-03-31'),
			['from' => '2026-02-01', 'to' => '2026-02-28', 'import' => new Import(), 'emptyPeriod' => new EmptyPeriod(['id' => 3]), 'cImportRefused' => new \Collection()],
			$this->getImport('2026-01-01', '2026-01-31'),
		], '2026-04-01');

		$this->assertEquals([], $timeline['todo'], 'une période déclarée sans opération ne reste pas à faire');
		$this->assertEquals('done', $timeline['years'][2026]['months']['2026-02']['state'], 'et son mois porte la coche');

	}

	public function testImportOverTwoMonths(): void {

		$timeline = $this->getTimeline([$this->getImport('2026-01-15', '2026-02-14', Import::OFX)], '2026-02-20');

		$rowJanuary = $timeline['years'][2026]['months']['2026-01']['rows'][0];
		$rowFebruary = $timeline['years'][2026]['months']['2026-02']['rows'][0];

		$this->assertEquals([['2026-01-15', '2026-02-14'], ['2026-01-15', '2026-02-14']], [[$rowJanuary['from'], $rowJanuary['to']], [$rowFebruary['from'], $rowFebruary['to']]], 'un import paraît entier dans chaque mois qu\'il touche');
		$this->assertEquals('2026-02-14', $timeline['lastDay'], 'le compte est à jour au dernier jour couvert');

	}

	public function testMonthRequested(): void {

		$timeline = $this->getTimeline([$this->getImport('2025-06-01', '2026-01-31')], '2026-02-10');

		$this->assertEquals('2025-07', ImportLib::getTimelineMonth($timeline, '2025-07'), 'un mois d\'une année affichée s\'ouvre');
		$this->assertEquals($timeline['month'], ImportLib::getTimelineMonth($timeline, '2022-07'), 'un mois d\'une année sans onglet rend le mois par défaut');
		$this->assertEquals($timeline['month'], ImportLib::getTimelineMonth($timeline, '2025-7'), 'comme un mois mal écrit');

	}

	/** Piste N (décidée le 2026-11-03) : jusqu'à deux choses à faire, la tête reste en cartes ; au-delà, elle se range par nature. */
	public function testNatures(): void {

		$eImportRefused = new Import(['id' => 7, 'source' => Import::PDF, 'status' => Import::REFUSED, 'refusal' => Import::BALANCE, 'result' => ['from' => '2026-05-10', 'to' => '2026-05-20']]);
		$eImportAccount = new Import(['id' => 8, 'source' => Import::PDF, 'status' => Import::REFUSED, 'refusal' => Import::ACCOUNT, 'result' => []]);

		$periodGapRefused = $this->getGap('2026-05-01', '2026-05-31', new \Collection([7 => $eImportRefused]));
		$periodGapRefused['days'] = 31;
		$periodGap = $this->getGap('2026-03-01', '2026-03-15');
		$periodGap['days'] = 15;
		$periodFrontier = $this->getImport('2026-04-01', '2026-04-30', Import::PDF, Import::FULL, ['frontier' => [['count' => 2]]]);
		$periodPending = $this->getImport('2026-01-25', '2026-02-28', Import::PDF, Import::FULL, ['pending' => ['f1' => ['apiOrder' => 1], 'f2' => ['apiOrder' => 2], 'f3' => ['apiOrder' => 3]]]);

		$timeline = $this->getTimeline([$periodGapRefused, $periodFrontier, $periodGap, $periodPending], '2026-06-01');

		$this->assertEquals(4, count($timeline['todo']), 'quatre choses à faire, le refus de mai porté par son trou (G2)');
		$this->assertEquals(['gap', 'pending', 'frontier'], array_keys($timeline['natures']), 'rangées par nature, dans l\'ordre de la tête, sans nature vide');
		$this->assertEquals([2, 46], [count($timeline['natures']['gap']['periods']), $timeline['natures']['gap']['total']], 'les deux trous, le refusé compris, et leurs jours en tout');
		$this->assertEquals(3, $timeline['natures']['pending']['total'], 'les mouvements à trancher en tout');
		$this->assertEquals(2, $timeline['natures']['frontier']['total'], 'les mouvements du jour frontière en tout');

		$timeline = $this->getTimeline([$periodGapRefused, $periodFrontier, $periodGap, $periodPending], '2026-06-01', new \Collection([8 => $eImportAccount]));

		$this->assertEquals([1, [8]], [$timeline['natures']['refused']['total'], array_map(fn(array $period) => $period['import']['id'], $timeline['natures']['refused']['periods'])], 'le refus sans période monte avec les relevés refusés, pas avec le trou');

		$timeline = $this->getTimeline([$periodGap, $periodPending], '2026-06-01');

		$this->assertEquals([2, []], [count($timeline['todo']), $timeline['natures']], 'deux choses à faire restent en cartes');

	}

	private function getTimeline(array $periods, string $today, \Collection $cImportHead = new \Collection()): array {
		return ImportLib::getTimeline(['head' => $cImportHead, 'periods' => $periods], $today);
	}

	private function getImport(string $from, string $to, string $source = Import::PDF, string $status = Import::FULL, array $result = []): array {

		static $id = 100;

		return [
			'from' => $from,
			'to' => $to,
			'import' => new Import(['id' => $id++, 'source' => $source, 'status' => $status, 'startDate' => $from.' 00:00:00', 'endDate' => $to.' 23:59:59', 'result' => $result + ['pending' => [], 'frontier' => [], 'coveredBy' => []]]),
			'emptyPeriod' => new EmptyPeriod(),
			'cImportRefused' => new \Collection(),
		];

	}

	private function getGap(string $from, string $to, \Collection $cImportRefused = new \Collection()): array {
		return ['from' => $from, 'to' => $to, 'import' => new Import(), 'emptyPeriod' => new EmptyPeriod(), 'cImportRefused' => $cImportRefused, 'declarable' => $cImportRefused->empty(), 'days' => 1];
	}

}
?>
