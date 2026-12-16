<?php
namespace util;

/**
 * L'ensemble de semaines du calendrier de FormUi::weeks() (`UtilWeekSet`, static/js/week.js), joué sous node tel
 * que le navigateur le charge : les plages qui se fondent, le clic sur une semaine retenue qui retire toute sa plage, le
 * mois ajouté puis retiré quand il est entier, le passage d'une année à l'autre et la semaine 53, qui n'existe que
 * certaines années.
 *
 * Les états viennent de deux récoltes à trous relevées en dev : un fenouil des semaines 26 à 31 puis 39 à 44 de 2026,
 * un chou de Bruxelles des semaines 49 et 50 de 2024 puis 1 à 5 de 2025. 2026 a une semaine 53, 2024 n'en a pas.
 *
 * Lancement : dev/test package=util file=WeekSet
 */
class WeekSetTest extends \Test {

	public function testRuns(): void {

		$results = $this->play('
			const fenouil = new UtilWeekSet([...UtilWeekSet.getSpan("2026-W26", "2026-W31"), ...UtilWeekSet.getSpan("2026-W39", "2026-W44")]);

			const touching = new UtilWeekSet(UtilWeekSet.getSpan("2026-W26", "2026-W28"));
			touching.addSpan("2026-W29", "2026-W31");

			const overlapping = new UtilWeekSet(UtilWeekSet.getSpan("2026-W26", "2026-W30"));
			overlapping.addSpan("2026-W33", "2026-W28");

			emit({
				fenouil: fenouil.getRuns(),
				fenouilCount: fenouil.getValues().length,
				touching: touching.getRuns(),
				overlapping: overlapping.getRuns(),
				unsorted: new UtilWeekSet(["2026-W40", "2026-W02", "2026-W03", "2026-W40"]).getRuns()
			});
		');

		$this->assertEquals([['2026-W26', '2026-W31'], ['2026-W39', '2026-W44']], $results['fenouil'] ?? NULL, 'le fenouil tient en deux plages');
		$this->assertEquals(12, $results['fenouilCount'] ?? NULL, 'le fenouil compte douze semaines');
		$this->assertEquals([['2026-W26', '2026-W31']], $results['touching'] ?? NULL, 'deux plages qui se touchent se fondent');
		$this->assertEquals([['2026-W26', '2026-W33']], $results['overlapping'] ?? NULL, 'deux plages qui se chevauchent se fondent, la seconde posée à rebours');
		$this->assertEquals([['2026-W02', '2026-W03'], ['2026-W40', '2026-W40']], $results['unsorted'] ?? NULL, 'les semaines se rangent dans le temps, sans doublon');

	}

	public function testClick(): void {

		$results = $this->play('
			const cut = new UtilWeekSet(UtilWeekSet.getSpan("2026-W26", "2026-W31"));
			const cutGesture = cut.click("2026-W28");

			const pairs = new UtilWeekSet(UtilWeekSet.getSpan("2026-W26", "2026-W31"));
			const first = pairs.click("2026-W44");
			const preview = pairs.getPreview("2026-W39");
			const second = pairs.click("2026-W39");

			const extended = new UtilWeekSet(UtilWeekSet.getSpan("2026-W26", "2026-W31"));
			extended.click("2026-W33");
			const extendGesture = extended.click("2026-W30");

			const cancelled = new UtilWeekSet();
			cancelled.click("2026-W10");
			const cancel = cancelled.cancel();
			const cancelAgain = cancelled.cancel();

			const chip = new UtilWeekSet([...UtilWeekSet.getSpan("2026-W26", "2026-W31"), ...UtilWeekSet.getSpan("2026-W39", "2026-W44")]);
			chip.removeRun("2026-W41");

			emit({
				cutGesture,
				cut: cut.getRuns(),
				first,
				preview,
				second,
				pending: pairs.pending === null,
				pairs: pairs.getRuns(),
				extendGesture,
				extended: extended.getRuns(),
				cancel,
				cancelAgain,
				cancelledValues: cancelled.getValues(),
				cancelledPreview: cancelled.getPreview("2026-W12"),
				chip: chip.getRuns(),
				invalid: new UtilWeekSet().click("2026-W54") === null
			});
		');

		$this->assertEquals('removed', $results['cutGesture'] ?? NULL, 'un clic sur une semaine retenue retire');
		$this->assertEquals([], $results['cut'] ?? NULL, 'le clic sur une semaine retenue retire toute sa plage');
		$this->assertEquals('pending', $results['first'] ?? NULL, 'un premier clic sur une semaine libre la met en attente');
		$this->assertEquals(['2026-W39', '2026-W40', '2026-W41', '2026-W42', '2026-W43', '2026-W44'], $results['preview'] ?? NULL, 'la surimpression va de la semaine en attente à celle sous le pointeur');
		$this->assertEquals('added', $results['second'] ?? NULL, 'le second clic ajoute la plage');
		$this->assertEquals(TRUE, $results['pending'] ?? NULL, 'le second clic vide l\'attente');
		$this->assertEquals([['2026-W26', '2026-W31'], ['2026-W39', '2026-W44']], $results['pairs'] ?? NULL, 'la plage posée à rebours s\'ajoute à la plage déjà retenue');
		$this->assertEquals('added', $results['extendGesture'] ?? NULL, 'avec une semaine en attente, un clic sur une semaine retenue ajoute la plage au lieu de la retirer');
		$this->assertEquals([['2026-W26', '2026-W33']], $results['extended'] ?? NULL, 'la plage prolonge celle déjà retenue');
		$this->assertEquals(TRUE, $results['cancel'] ?? NULL, 'Échap annule le premier clic');
		$this->assertEquals(FALSE, $results['cancelAgain'] ?? NULL, 'Échap sans premier clic n\'annule rien, la bulle peut se fermer');
		$this->assertEquals([], $results['cancelledValues'] ?? NULL, 'un premier clic annulé ne retient rien');
		$this->assertEquals([], $results['cancelledPreview'] ?? NULL, 'sans attente, rien ne suit le pointeur');
		$this->assertEquals([['2026-W26', '2026-W31']], $results['chip'] ?? NULL, 'removeRun() retire sa plage entière, et elle seule');
		$this->assertEquals(TRUE, $results['invalid'] ?? NULL, 'un clic sur une semaine qui n\'existe pas ne fait rien');

	}

	/**
	 * Sans semaine en attente, le clic sur une semaine retenue retire toute sa plage, et le survol la montre avant le
	 * clic. Retirer une semaine au milieu d'une plage passe par la plage retirée, puis ses deux morceaux redessinés.
	 */
	public function testClickRun(): void {

		$results = $this->play('
			const middle = new UtilWeekSet([...UtilWeekSet.getSpan("2026-W32", "2026-W36"), "2026-W40"]);
			const hover = middle.getPreview("2026-W34");
			const hoverFree = middle.getPreview("2026-W38");
			const removal = middle.isRemoval("2026-W34");
			const removalFree = middle.isRemoval("2026-W38");
			const middleGesture = middle.click("2026-W34");

			const single = new UtilWeekSet([...UtilWeekSet.getSpan("2026-W32", "2026-W36"), "2026-W40"]);
			const singleHover = single.getPreview("2026-W40");
			const singleGesture = single.click("2026-W40");

			const hole = new UtilWeekSet(UtilWeekSet.getSpan("2026-W32", "2026-W36"));
			hole.click("2026-W34");
			hole.click("2026-W32");
			hole.click("2026-W33");
			hole.click("2026-W35");
			hole.click("2026-W36");

			emit({
				hover,
				hoverFree,
				removal,
				removalFree,
				pendingRemoval: (() => { const set = new UtilWeekSet(["2026-W34"]); set.click("2026-W30"); return set.isRemoval("2026-W34"); })(),
				middleGesture,
				middle: middle.getRuns(),
				singleHover,
				singleGesture,
				single: single.getRuns(),
				hole: hole.getRuns()
			});
		');

		$this->assertEquals(['2026-W32', '2026-W33', '2026-W34', '2026-W35', '2026-W36'], $results['hover'] ?? NULL, 'le survol d\'une semaine retenue montre toute sa plage');
		$this->assertEquals([], $results['hoverFree'] ?? NULL, 'sans attente, le survol d\'une semaine libre ne montre rien');
		$this->assertEquals(TRUE, $results['removal'] ?? NULL, 'le survol d\'une semaine retenue annonce un retrait');
		$this->assertEquals(FALSE, $results['removalFree'] ?? NULL, 'une semaine libre n\'annonce pas de retrait');
		$this->assertEquals(FALSE, $results['pendingRemoval'] ?? NULL, 'avec une semaine en attente, le survol d\'une semaine retenue annonce un ajout');
		$this->assertEquals('removed', $results['middleGesture'] ?? NULL, 'le clic au milieu d\'une plage la retire');
		$this->assertEquals([['2026-W40', '2026-W40']], $results['middle'] ?? NULL, 'la plage de cinq semaines part entière, et elle seule');
		$this->assertEquals(['2026-W40'], $results['singleHover'] ?? NULL, 'le survol d\'une semaine isolée la montre seule');
		$this->assertEquals('removed', $results['singleGesture'] ?? NULL, 'le clic sur une semaine isolée la retire');
		$this->assertEquals([['2026-W32', '2026-W36']], $results['single'] ?? NULL, 'la semaine isolée part seule');
		$this->assertEquals([['2026-W32', '2026-W33'], ['2026-W35', '2026-W36']], $results['hole'] ?? NULL, 'une semaine se retire au milieu en redessinant les deux morceaux de sa plage');

	}

	/**
	 * Une plage à cheval sur deux années : le calendrier n'en montre qu'une, et le clic ne retire que ce qu'il montre.
	 * 2026 compte 53 semaines.
	 */
	public function testClickRunAcrossYears(): void {

		$results = $this->play('
			const winter = new UtilWeekSet(UtilWeekSet.getSpan("2026-W50", "2027-W03"));
			const hoverAfter = winter.getPreview("2027-W02");
			const hoverBefore = winter.getPreview("2026-W51");
			winter.click("2027-W02");
			const afterClick = winter.getRuns();

			const other = new UtilWeekSet(UtilWeekSet.getSpan("2026-W50", "2027-W03"));
			other.click("2026-W51");

			emit({
				hoverAfter,
				hoverBefore,
				afterClick,
				other: other.getRuns()
			});
		');

		$this->assertEquals(['2027-W01', '2027-W02', '2027-W03'], $results['hoverAfter'] ?? NULL, 'le survol en 2027 ne montre que la part de 2027');
		$this->assertEquals(['2026-W50', '2026-W51', '2026-W52', '2026-W53'], $results['hoverBefore'] ?? NULL, 'le survol en 2026 ne montre que la part de 2026');
		$this->assertEquals([['2026-W50', '2026-W53']], $results['afterClick'] ?? NULL, 'le clic en 2027 laisse la part de 2026');
		$this->assertEquals([['2027-W01', '2027-W03']], $results['other'] ?? NULL, 'le clic en 2026 laisse la part de 2027');

	}

	public function testMonth(): void {

		// Juin 2026, ses semaines ISO, celles dont le jeudi tombe en juin, comme les range weekSelector()
		$june = ['2026-W23', '2026-W24', '2026-W25', '2026-W26'];

		$results = $this->play('
			const june = '.json_encode($june).';

			const months = new UtilWeekSet(["2026-W24"]);
			months.click("2026-W30");
			const added = months.toggleMonth(june);
			const pending = months.pending;
			const afterAdd = months.getRuns();
			const removed = months.toggleMonth(june);

			emit({ added, pending: pending === null, afterAdd, removed, afterRemove: months.getValues() });
		');

		$this->assertEquals('added', $results['added'] ?? NULL, 'un mois en partie retenu s\'ajoute');
		$this->assertEquals(TRUE, $results['pending'] ?? NULL, 'le clic sur un mois vide l\'attente');
		$this->assertEquals([['2026-W23', '2026-W26']], $results['afterAdd'] ?? NULL, 'le mois ajoute ses semaines, sans doublon de celle déjà retenue');
		$this->assertEquals('removed', $results['removed'] ?? NULL, 'un mois entier se retire');
		$this->assertEquals([], $results['afterRemove'] ?? NULL, 'le mois retiré emporte toutes ses semaines');

	}

	public function testYears(): void {

		$results = $this->play('
			const chou = new UtilWeekSet(["2024-W49", "2024-W50", ...UtilWeekSet.getSpan("2025-W01", "2025-W05")]);

			const across = new UtilWeekSet();
			across.click("2026-W45");
			const preview = across.getPreview("2027-W02");
			across.click("2027-W02");

			const without53 = new UtilWeekSet(["2024-W53"]);

			emit({
				chou: chou.getRuns(),
				chouYears: chou.getYears(),
				bridge: UtilWeekSet.getSpan("2024-W52", "2025-W01"),
				with53: UtilWeekSet.getSpan("2026-W52", "2027-W01"),
				previewCount: preview.length,
				across: across.getRuns(),
				acrossYears: across.getYears(),
				index53: UtilWeekSet.getIndex("2026-W53") !== null,
				index53Missing: UtilWeekSet.getIndex("2024-W53") === null,
				without53: without53.getValues(),
				week00: UtilWeekSet.getIndex("2026-W00") === null
			});
		');

		$this->assertEquals([['2024-W49', '2024-W50'], ['2025-W01', '2025-W05']], $results['chou'] ?? NULL, 'le chou de Bruxelles garde le trou des semaines 51 et 52 de 2024');
		$this->assertEquals(['2024', '2025'], $results['chouYears'] ?? NULL, 'le chou de Bruxelles couvre deux années');
		$this->assertEquals(['2024-W52', '2025-W01'], $results['bridge'] ?? NULL, '2024 n\'a pas de semaine 53 : la 52 et la 1 de 2025 se suivent');
		$this->assertEquals(['2026-W52', '2026-W53', '2027-W01'], $results['with53'] ?? NULL, '2026 a une semaine 53, entre la 52 et la 1 de 2027');
		$this->assertEquals(11, $results['previewCount'] ?? NULL, 'la surimpression passe d\'une année à l\'autre, semaine 53 comprise');
		$this->assertEquals([['2026-W45', '2027-W02']], $results['across'] ?? NULL, 'une plage à cheval sur deux années reste une seule plage');
		$this->assertEquals(['2026', '2027'], $results['acrossYears'] ?? NULL, 'les années de la plage');
		$this->assertEquals(TRUE, $results['index53'] ?? NULL, 'la semaine 53 de 2026 existe');
		$this->assertEquals(TRUE, $results['index53Missing'] ?? NULL, 'la semaine 53 de 2024 n\'existe pas');
		$this->assertEquals([], $results['without53'] ?? NULL, 'une semaine qui n\'existe pas ne se retient pas');
		$this->assertEquals(TRUE, $results['week00'] ?? NULL, 'la semaine 00 n\'existe pas');

	}

	/**
	 * Joue `$scenario` sous node avec week.js chargé comme le navigateur le charge, et rend ce que le scénario passe à
	 * `emit()`.
	 */
	private function play(string $scenario): array {

		$script = '
			const directory = '.json_encode(LIME_DIRECTORY).';
			const emit = value => process.stdout.write(JSON.stringify(value));

			const { readFileSync } = require("node:fs");
			const vm = require("node:vm");

			const context = vm.createContext({ emit });
			vm.runInContext(readFileSync(directory + "/framework/util/static/js/week.js").toString("utf8") + "\n;globalThis.UtilWeekSet = UtilWeekSet;", context);
			vm.runInContext('.json_encode($scenario).', context);
		';

		return \scene\NodeTest::run($this, $script, 'ce test éprouve les semaines de FormUi::weeks()');

	}

}
?>
