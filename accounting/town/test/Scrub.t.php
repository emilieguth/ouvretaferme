<?php
namespace town;

/**
 * La frise du bourg glissée comme une tête de lecture (`static/js/town.js`, `TownScene.bindScrub()`), éprouvée sous node
 * sur le fichier servi, avec une frise factice qui reçoit les évènements du pointeur : les jours traversés un à un, le clic
 * qui reste au mois, le geste vertical laissé à la page, la frise qui se recentre sous le pointeur, la règle
 * `touch-action` qui ouvre le glissé de côté au doigt, et les bornes d'ouverture et de clôture qui encadrent les mois.
 *
 * Lancement : dev/test package=town file=Scrub
 */
class ScrubTest extends \Test {

	/**
	 * Bouton enfoncé, le pointeur qui glisse de côté traverse les jours un à un, chacun montré à sa fin comme un mois choisi,
	 * et la scène les suit dès que le geste dépasse le seuil du clic. La lecture s'arrête au premier jour glissé et reste
	 * arrêtée au lâcher, comme au POC : elle ne reprend que par Lecture. Le premier jour visé est celui sous l'appui.
	 */
	public function testDraggingWalksTheYearDayByDay(): void {

		$result = $this->run('
			const scene = create({ playing: true, time: 3 });
			const { row } = scene;

			// L\'appui au 10 février, puis un pixel à la fois jusqu\'à la fin d\'avril
			const start = Math.round(left + (1 + 9 / 28) * MONTH_WIDTH) + 1;
			const end = Math.round(left + 4 * MONTH_WIDTH) - 1;

			row.dispatchEvent(pointer("pointerdown", { clientX: start }));
			const pressed = [scene.time, scene.playing];

			row.dispatchEvent(pointer("pointermove", { clientX: start + 3 }));
			const underClick = [scene.time, scene.playing, row.captured];

			const times = [];

			for(let x = start + 6; x <= end; x++) {
				row.dispatchEvent(pointer("pointermove", { clientX: x }));
				times.push(scene.time);
			}

			const captured = row.captured;
			row.dispatchEvent(pointer("pointerup", { clientX: end, buttons: 0 }));

			const dates = [...new Set(times.map(time => date(time)))];
			const distinct = new Set(times).size;
			const stepped = dates.every((day, index) => index === 0 || next(dates[index - 1]) === day);
			const atEnd = times.every(time => date(time) !== date(time + 2 * TownFlows.STOP));

			row.dispatchEvent(pointer("pointermove", { clientX: start, buttons: 0 }));

			emit({ pressed, underClick, first: dates[0], last: dates.at(-1), count: dates.length, distinct, stepped, atEnd, captured, playing: scene.playing, after: date(scene.time), rewinds: scene.rewinds });
		');

		$this->assertEquals([3, TRUE], $result['pressed'] ?? NULL, 'l\'appui seul ne change ni le jour ni la lecture');
		$this->assertEquals([3, TRUE, FALSE], $result['underClick'] ?? NULL, 'sous le seuil du clic, le jour, la lecture et le pointeur restent où ils sont');
		$this->assertEquals('2025-02-13', $result['first'] ?? NULL, 'le premier jour visé est celui sous le pointeur, passé le seuil');
		$this->assertEquals('2025-04-30', $result['last'] ?? NULL, 'le dernier est celui sous le pointeur au lâcher');
		$this->assertTrue($result['stepped'] ?? FALSE, 'les jours se suivent un à un, sans en sauter');
		$this->assertEquals(77, $result['count'] ?? NULL, 'du 13 février au 30 avril, 77 jours traversés');
		$this->assertEquals($result['count'] ?? NULL, $result['distinct'] ?? NULL, 'un jour est un seul instant, et non chaque pixel');
		$this->assertTrue($result['atEnd'] ?? FALSE, 'chaque jour se montre à sa fin, comme un mois choisi');
		$this->assertTrue($result['captured'] ?? FALSE, 'la frise prend le pointeur, qui peut la quitter sans lâcher le jour');
		$this->assertFalse($result['playing'] ?? TRUE, 'la lecture reste arrêtée au lâcher, comme au POC');
		$this->assertEquals('2025-04-30', $result['after'] ?? NULL, 'un survol après le lâcher ne glisse plus rien');
		$this->assertTrue(($result['rewinds'] ?? 0) > 0, 'le ballon suit le jour, en arrière comme en avant');

	}

	/**
	 * Le dernier jour d'un mois est l'instant où s'arrête un mois choisi, et la frise ne mène pas au-delà de la fin de
	 * l'année, ni en deçà de son premier jour.
	 */
	public function testDayTimeMeetsTheMonthStop(): void {

		$result = $this->run('
			emit({
				january: TownScene.getDayTime(MONTHS, 1 / 12 - 1e-9),
				stop: TownScene.MONTH - TownFlows.STOP,
				first: date(TownScene.getDayTime(MONTHS, -.5)),
				last: TownScene.getDayTime(MONTHS, 1.5),
				yearEnd: 12 * TownScene.MONTH - TownFlows.STOP,
				leap: Math.round(TownScene.getDayTime(["2024-02"], 27.5 / 29) / TownScene.MONTH * 29 * 1000) / 1000
			});
		');

		$this->assertEquals($result['stop'] ?? NULL, $result['january'] ?? NULL, 'le 31 janvier est l\'instant d\'un janvier choisi');
		$this->assertEquals('2025-01-01', $result['first'] ?? NULL, 'avant la frise, le 1er janvier');
		$this->assertEquals($result['yearEnd'] ?? NULL, $result['last'] ?? NULL, 'au-delà, le dernier instant de l\'année');
		$this->assertEquals(28, $result['leap'] ?? NULL, 'un mois compte ses vrais jours : le 28 février 2024 finit au 28e de ses 29 jours');

	}

	/**
	 * La borne au bout de la frise mène où la lecture finit d'elle-même : à la fin de la clôture (`getEnd()`), lecture
	 * arrêtée et ballon ramené, au lieu du dernier instant de l'année où s'arrête le dernier mois. Elle prend le rang qui
	 * suit le dernier mois, et se retient comme un mois tant que la scène n'est pas montée.
	 */
	public function testTheEndMarkStopsAtTheClosing(): void {

		$result = $this->run('
			const scene = Object.assign(Object.create(TownScene.prototype), {
				treasury: { months: 12, duration: 12 * TownScene.MONTH },
				closes: true, drawn: true, playing: true, time: 3, rewinds: [],
				balloon: { rewind(time) { scene.rewinds.push(time); } },
				play(on) { this.playing = on; }
			});

			scene.chooseMonth(12);
			const end = [scene.time === scene.getEnd(), scene.getClosingPart(scene.time), scene.playing, scene.rewinds.at(-1) === scene.time];

			scene.chooseMonth(11);
			const december = [scene.time === scene.getYearEnd(), scene.getClosingPart(scene.time)];

			// La borne se lie avec les mois, à l\'ouverture : le chargement qui suit ne se résout jamais ici
			globalThis.SceneLoader = { load: () => new Promise(() => {}), loadBake: () => new Promise(() => {}), loadStage: () => new Promise(() => {}) };

			const button = Object.assign(new EventTarget(), { dataset: {} });
			const waiting = Object.assign(Object.create(TownScene.prototype), {
				treasury: { months: 12 }, drawn: false, chosenMonth: null, listeners: new AbortController(),
				container: { qs: () => null, qsa: (selector, callback) => (selector === "[data-town-end]") ? callback(button) : null }
			});

			waiting.open();
			button.dispatchEvent(new Event("click"));

			// Glissée du 10 février jusqu\'au bout, borne comprise, une frise qui en porte une suit les mêmes jours que sans
			const drag = end => {
				const scrubbed = create({ end });
				const start = Math.round(left + (1 + 9 / 28) * MONTH_WIDTH) + 1;
				scrubbed.row.dispatchEvent(pointer("pointerdown", { clientX: start }));
				const days = [];
				for(let x = start + 6; x <= left + 12 * MONTH_WIDTH + end; x += 7) {
					scrubbed.row.dispatchEvent(pointer("pointermove", { clientX: x }));
					days.push(scrubbed.time);
				}
				return days;
			};

			const withEnd = drag(72);

			// Une racine à 15 px fait des mois de 52,5 px, que `offsetWidth` arrondit à 53 : le dernier pixel de décembre reste le 31
			const fractional = create({ month: 52.5, visible: 12 * 52.5, end: 67.5 });
			fractional.row.dispatchEvent(pointer("pointerdown", { clientX: left + 300 }));
			fractional.row.dispatchEvent(pointer("pointermove", { clientX: left + 629 }));

			emit({ end, december, chosen: waiting.chosenMonth, same: JSON.stringify(withEnd.slice(0, drag(0).length)) === JSON.stringify(drag(0)), last: withEnd.at(-1) === 12 * TownScene.MONTH - TownFlows.STOP, fractional: date(fractional.time) });
		');

		$this->assertEquals([TRUE, 1, FALSE, TRUE], $result['end'] ?? NULL, 'la borne mène au bout de la clôture, lecture arrêtée, ballon ramené à cet instant');
		$this->assertEquals([TRUE, 0], $result['december'] ?? NULL, 'le dernier mois reste au dernier instant de l\'année, avant la clôture');
		$this->assertEquals(12, $result['chosen'] ?? NULL, 'cliquée avant le montage, la borne se retient au rang qui suit le dernier mois');
		$this->assertTrue($result['same'] ?? FALSE, 'la borne n\'est aucun jour : une frise qui la porte se glisse sur les mêmes jours que sans elle');
		$this->assertTrue($result['last'] ?? FALSE, 'glissée jusque sur la borne, la frise reste au dernier instant de l\'année, sans entrer dans la clôture');
		$this->assertEquals('2025-12-31', $result['fractional'] ?? NULL, 'des mois de largeur fractionnaire se mesurent sans l\'arrondi d\'offsetWidth : le dernier pixel de décembre est le 31');

	}

	/**
	 * La borne ne se pose qu'au bout de la frise d'un exercice clos, à la date courte de sa clôture, celle d'un exercice qui
	 * ne finit pas en décembre comprise. Un exercice ouvert n'a pas de clôture où mener.
	 */
	public function testTheEndMarkSaysTheClosingDate(): void {

		$player = new \ReflectionMethod(TownUi::class, 'getPlayer');

		$months = fn(int $year, int $from, int $to) => array_map(fn(int $month) => sprintf('%d-%02d', $year, $month), range($from, $to));

		$closed = $player->invoke(new TownUi(), ['financialYear' => ['start' => '2025-01-01', 'months' => $months(2025, 1, 12)], 'closing' => ['date' => '2025-12-31']]);
		$shifted = $player->invoke(new TownUi(), ['financialYear' => ['start' => '2024-07-01', 'months' => [...$months(2024, 7, 12), ...$months(2025, 1, 6)]], 'closing' => ['date' => '2025-06-30']]);
		$open = $player->invoke(new TownUi(), ['financialYear' => ['start' => '2026-01-01', 'months' => $months(2026, 1, 12)]]);

		$this->assertEquals(1, preg_match_all('/<a class="town-scene-end" data-town-end="true">([^<]*)<\/a>/', $closed, $ends), 'une borne sur un exercice clos');
		$this->assertEquals(\util\DateUi::dayMonthShort('2025-12-31'), $ends[1][0] ?? NULL, 'à la date courte de sa clôture');
		$this->assertEquals(1, preg_match('/<div class="town-scene-months"><a class="town-scene-start"[^>]*>[^<]*<\/a>(?:<a class="town-scene-month" data-town-month="\d+">[^<]*<\/a>){12}<a class="town-scene-end"/', $closed), 'au bout de la frise, après le dernier mois, dans la rangée qui défile');

		preg_match('/data-town-end="true">([^<]*)</', $shifted, $end);
		$this->assertEquals(\util\DateUi::dayMonthShort('2025-06-30'), $end[1] ?? NULL, 'un exercice clos fin juin dit sa propre date');

		$this->assertFalse(str_contains($open, 'data-town-end'), 'aucune borne sur un exercice ouvert');

	}

	/**
	 * La borne d'ouverture mène au premier instant de l'exercice, lecture arrêtée et ballon ramené, où aucun flux n'est encore
	 * versé, et non à la fin du premier mois. Sans voile : le voile du premier jour couvrirait le bourg que la borne vient
	 * montrer. La lecture lancée de là repart de cet instant, sans saut et sans que le voile revienne, et celle qui repart du
	 * bout de l'exercice le retrouve.
	 */
	public function testTheStartMarkStopsAtTheFirstInstant(): void {

		$result = $this->run('
			globalThis.MapScene = { smooth: (from, to, value) => Math.min(1, Math.max(0, (value - from) / (to - from))) };
			globalThis.SceneSwap = { swap() {} };

			const veil = { hidden: false, style: {} };

			const scene = Object.assign(Object.create(TownScene.prototype), {
				treasury: { months: 12, duration: 12 * TownScene.MONTH },
				closes: true, drawn: true, playing: true, time: 5 * TownScene.MONTH, rewinds: [], veil, veilOpacity: null, veilLifted: false,
				balloon: { rewind(time) { scene.rewinds.push(time); } }
			});

			const opacity = () => {
				scene.showVeil();
				return veil.style.opacity;
			};

			scene.chooseMonth(-1);
			const stopped = [scene.time, scene.playing, scene.rewinds.at(-1), opacity()];

			scene.play(true);
			const played = [scene.time, scene.playing, opacity()];

			scene.chooseMonth(0);
			const january = scene.time === TownScene.MONTH - TownFlows.STOP;

			scene.time = scene.getEnd();
			scene.play(true);
			const replayed = [scene.time, opacity()];

			// La borne se lie avec les mois, à l\'ouverture : le chargement qui suit ne se résout jamais ici
			globalThis.SceneLoader = { load: () => new Promise(() => {}), loadBake: () => new Promise(() => {}), loadStage: () => new Promise(() => {}) };

			const button = Object.assign(new EventTarget(), { dataset: {} });
			const waiting = Object.assign(Object.create(TownScene.prototype), {
				treasury: { months: 12 }, drawn: false, chosenMonth: null, listeners: new AbortController(),
				container: { qs: () => null, qsa: (selector, callback) => (selector === "[data-town-start]") ? callback(button) : null }
			});

			waiting.open();
			button.dispatchEvent(new Event("click"));

			emit({ stopped, played, january, replayed, chosen: waiting.chosenMonth });
		');

		$this->assertEquals([0, FALSE, 0, 0], $result['stopped'] ?? NULL, 'la borne mène à l\'instant 0, lecture arrêtée, ballon ramené, sans voile');
		$this->assertEquals([0, TRUE, 0], $result['played'] ?? NULL, 'la lecture repart de cet instant, sans saut ni voile');
		$this->assertTrue($result['january'] ?? FALSE, 'le premier mois garde son arrêt, à sa fin');
		$this->assertEquals([0, 1], $result['replayed'] ?? NULL, 'la lecture qui repart du bout de l\'exercice retrouve son voile');
		$this->assertEquals(-1, $result['chosen'] ?? NULL, 'cliquée avant le montage, la borne se retient au rang qui précède le premier mois');

	}

	/**
	 * La borne d'ouverture n'est aucun jour : à la même place dans les mois, une frise qui la porte donne le jour d'une frise
	 * sans elle, défilée ou non, et un appui posé sur elle part du premier jour, sans jamais en sortir vers l'instant 0. Un
	 * jour glissé jusqu'au bord se montre sans voile.
	 */
	public function testTheStartMarkIsNoDay(): void {

		$result = $this->run('
			globalThis.MapScene = { smooth: (from, to, value) => Math.min(1, Math.max(0, (value - from) / (to - from))) };

			const drag = (start, scrollLeft) => {
				const scene = create({ start, visible: 200 });
				scene.row.scrollLeft = scrollLeft;
				const origin = left + start - scrollLeft + 100;
				scene.row.dispatchEvent(pointer("pointerdown", { clientX: origin }));
				const days = [];
				for(let x = origin + 6; x <= origin + 400; x += 7) {
					scene.row.dispatchEvent(pointer("pointermove", { clientX: x }));
					days.push(scene.time);
				}
				return JSON.stringify(days);
			};

			const onMark = create({ start: 72 });
			const x = left + 30;
			onMark.row.dispatchEvent(pointer("pointerdown", { clientX: x }));
			onMark.row.dispatchEvent(pointer("pointermove", { clientX: x + 10 }));
			const held = date(onMark.time);
			onMark.row.dispatchEvent(pointer("pointermove", { clientX: x + 42 + 2 * MONTH_WIDTH }));
			const reached = date(onMark.time);

			const veil = { hidden: false, style: {} };
			Object.assign(onMark, { veil, veilOpacity: null });
			onMark.row.dispatchEvent(pointer("pointermove", { clientX: x }));
			onMark.showVeil();

			emit({ same: drag(72, 0) === drag(0, 0), scrolled: drag(72, 40) === drag(0, 40), held, reached, firstDay: date(onMark.time), positive: onMark.time > 0, veil: veil.style.opacity });
		');

		$this->assertTrue($result['same'] ?? FALSE, 'à la même place dans les mois, le même jour qu\'une frise sans borne');
		$this->assertTrue($result['scrolled'] ?? FALSE, 'la frise défilée aussi');
		$this->assertEquals('2025-01-01', $result['held'] ?? NULL, 'un appui sur la borne reste au premier jour tant que le pointeur n\'entre pas dans les mois');
		$this->assertEquals('2025-03-01', $result['reached'] ?? NULL, 'puis suit le jour sous le pointeur');
		$this->assertEquals('2025-01-01', $result['firstDay'] ?? NULL, 'ramené sur la borne, le premier jour');
		$this->assertTrue($result['positive'] ?? FALSE, 'montré à sa fin : seul le clic mène à l\'instant 0');
		$this->assertEquals(0, $result['veil'] ?? NULL, 'un jour glissé se montre sans voile');

	}

	/**
	 * La borne d'ouverture se pose en tête de la frise au vrai premier jour de l'exercice, le 1er janvier n'étant que le cas
	 * d'un exercice civil, et sur un exercice ouvert comme sur un clos.
	 */
	public function testTheStartMarkSaysTheFirstDay(): void {

		$player = new \ReflectionMethod(TownUi::class, 'getPlayer');

		$start = function(string $date) use ($player): ?string {
			$html = $player->invoke(new TownUi(), ['financialYear' => ['start' => $date, 'months' => [mb_substr($date, 0, 7)]]]);
			return preg_match('/<div class="town-scene-months"><a class="town-scene-start" data-town-start="true">([^<]*)<\/a>/', $html, $match) ? $match[1] : NULL;
		};

		$this->assertEquals(\util\DateUi::dayMonthShort('2025-01-01'), $start('2025-01-01'), 'un exercice civil dit son 1er janvier');
		$this->assertEquals(\util\DateUi::dayMonthShort('2024-07-01'), $start('2024-07-01'), 'un exercice ouvert en juillet dit son 1er juillet');
		$this->assertEquals(\util\DateUi::dayMonthShort('2024-11-06'), $start('2024-11-06'), 'un exercice ouvert en cours de mois dit son vrai jour');

	}

	/**
	 * Sur une frise qui déborde, le premier mois revient en vue avec la borne qui le précède : défilée au mois centré, elle la
	 * couperait, et le téléphone ne verrait pas où il vient de cliquer. Les autres mois restent centrés.
	 */
	public function testTheFirstMonthBringsTheStartMarkBack(): void {

		$result = $this->run('
			const buttons = Array.from({ length: 12 }, (_, index) => ({
				dataset: { townMonth: String(index) },
				offsetLeft: 72 + index * MONTH_WIDTH,
				offsetWidth: MONTH_WIDTH,
				classList: { toggle() {} }
			}));

			const scene = Object.assign(Object.create(TownScene.prototype), {
				monthsRow: { offsetLeft: 0, clientWidth: 160, scrollLeft: 300 },
				scroll: { shade() {} },
				head: { qs: () => ({}) },
				texts: { head: { months: [] } },
				container: {
					qs: selector => buttons[Number(selector.match(/"(\d+)"/)[1])],
					qsa: (selector, callback) => buttons.forEach(callback)
				}
			});

			scene.showMonth(0);
			const first = scene.monthsRow.scrollLeft;

			scene.showMonth(4);

			emit({ first, fifth: scene.monthsRow.scrollLeft, centered: 72 + 4 * MONTH_WIDTH - (160 - MONTH_WIDTH) / 2 });
		');

		$this->assertEquals(0, $result['first'] ?? NULL, 'le premier mois ramène la frise à son début, borne comprise');
		$this->assertEquals($result['centered'] ?? NULL, $result['fifth'] ?? NULL, 'les autres se centrent, la borne comptée');

	}

	/**
	 * Un clic reste au mois : sous le seuil, la frise ne prend pas le pointeur et rien ne bouge. Un geste vertical, celui
	 * du doigt qui fait défiler la page, n'est jamais un glissé, même s'il part ensuite de côté, et un second doigt ou le
	 * bouton droit non plus, ni le survol qui suit un appui relâché hors d'elle. Le navigateur qui reprend le doigt
	 * (`pointercancel`) arrête le glissé.
	 */
	public function testOnlyASidewaysDragScrubs(): void {

		$result = $this->run('
			const gesture = (steps, init = {}) => {
				const scene = create({ playing: true, time: 3 });
				steps.forEach(([type, values]) => scene.row.dispatchEvent(pointer(type, { ...init, ...values })));
				return [scene.time, scene.playing, scene.row.captured];
			};

			const x = left + 100;

			emit({
				clicked: gesture([["pointerdown", { clientX: x }], ["pointermove", { clientX: x + 4, clientY: 403 }], ["pointerup", { clientX: x + 4, buttons: 0 }]]),
				vertical: gesture([["pointerdown", { clientX: x }], ["pointermove", { clientX: x + 2, clientY: 412 }], ["pointermove", { clientX: x + 60, clientY: 412 }]]),
				released: gesture([["pointerdown", { clientX: x }], ["pointermove", { clientX: x + 60, buttons: 0 }]]),
				right: gesture([["pointerdown", { clientX: x, button: 2, buttons: 2 }], ["pointermove", { clientX: x + 60, button: 2, buttons: 2 }]]),
				second: gesture([["pointerdown", { clientX: x, isPrimary: false }], ["pointermove", { clientX: x + 60, isPrimary: false }]], { pointerType: "touch" }),
				cancelled: (() => {
					const scene = create({ playing: true, time: 3 });
					scene.row.dispatchEvent(pointer("pointerdown", { clientX: x, pointerType: "touch" }));
					scene.row.dispatchEvent(pointer("pointermove", { clientX: x + 20, pointerType: "touch" }));
					const day = date(scene.time);
					scene.row.dispatchEvent(pointer("pointercancel", { pointerType: "touch" }));
					scene.row.dispatchEvent(pointer("pointermove", { clientX: x + 200, pointerType: "touch" }));
					return [day, date(scene.time)];
				})()
			});
		');

		$this->assertEquals([3, TRUE, FALSE], $result['clicked'] ?? NULL, 'un clic ne glisse rien : le mois cliqué reste à chooseMonth()');
		$this->assertEquals([3, TRUE, FALSE], $result['vertical'] ?? NULL, 'un geste vertical laisse la page défiler, même s\'il part de côté ensuite');
		$this->assertEquals([3, TRUE, FALSE], $result['released'] ?? NULL, 'un appui relâché hors de la frise ne la glisse pas au survol suivant');
		$this->assertEquals([3, TRUE, FALSE], $result['right'] ?? NULL, 'le bouton droit ne glisse pas la frise');
		$this->assertEquals([3, TRUE, FALSE], $result['second'] ?? NULL, 'un second doigt ne glisse pas la frise');
		$this->assertEquals(['2025-03-05', '2025-03-05'], $result['cancelled'] ?? NULL, 'le doigt de côté glisse la frise, et repris par le navigateur, il ne mène plus le jour');

	}

	/**
	 * Une frise qui déborde, celle d'un téléphone, se recentre sur le mois allumé (`showMonth()`) pendant le glissé : le jour
	 * suit le pointeur depuis l'appui, et non la frise qui défile sous lui. Un pointeur immobile garde son jour.
	 */
	public function testARecenteredRowKeepsTheDay(): void {

		$result = $this->run('
			const scene = create({ visible: 120 });
			const { row } = scene;

			row.scrollLeft = 3 * MONTH_WIDTH;
			const x = left + 60;

			row.dispatchEvent(pointer("pointerdown", { clientX: x }));
			row.dispatchEvent(pointer("pointermove", { clientX: x + 30 }));
			const before = date(scene.time);

			row.scrollLeft = 4 * MONTH_WIDTH;
			row.dispatchEvent(pointer("pointermove", { clientX: x + 30 }));

			emit({ before, after: date(scene.time) });
		');

		$this->assertEquals('2025-05-19', $result['before'] ?? NULL, 'le jour sous l\'appui dans la frise défilée, plus le glissé');
		$this->assertEquals($result['before'] ?? NULL, $result['after'] ?? NULL, 'la frise recentrée ne fait pas sauter le jour');

	}

	/**
	 * Au doigt, le glissé de côté va à la frise et le glissé vertical à la page : la règle de la frise, lue à sa source, que
	 * node ne charge pas.
	 */
	public function testTheRowLeavesVerticalSwipesToThePage(): void {

		preg_match_all('/#town-scene \.town-scene-months \{([^}]*)\}/', file_get_contents(LIME_DIRECTORY.'/accounting/town/static/css/town.css'), $rules);
		preg_match_all('/^\s*touch-action:\s*([a-z-]+);/m', implode("\n", $rules[1]), $actions);

		$this->assertEquals(['pan-y'], $actions[1], 'la frise laisse au doigt le défilement vertical, et garde le glissé de côté');

	}

	/**
	 * La frise se montre entière, sans flèches, dès que ses mois resserrés jusqu'au plus long de leurs noms tiennent dans la
	 * place que la barre lui donne, et défile sinon (`TownScene.getMonthFloor()`). Les noms ont la largeur que Chrome leur
	 * mesure à 13 px sur la structure 7, où il faut 483,2 px aux mois et à une borne de 58,5 : la place de 496 px, celle
	 * qui tient au pixel que SceneScroll tait (482,2), celle qui manque d'un pixel de plus (481,2), et celle de 360 (153). Le
	 * plancher ne dépend que des noms, jamais de la place : la lettre ne rétrécit pas pour tenir.
	 */
	public function testTheRowShowsWholeOnlyWhenItFits(): void {

		$result = $this->run('
			// janv, fév, mars, avr, mai, juin, juil, août, sept, oct, nov, déc, et « 31 déc. » au bout
			const labels = [24.656, 19.359, 29.391, 18.859, 21.656, 22.078, 18.313, 27.734, 26.594, 19.516, 21.984, 21.438];
			const end = 58.5;

			emit({
				floor: Math.max(...labels) + 2 * TownScene.MONTH_MARGIN,
				rooms: [496, 482.2, 481.2, 153].map(room => TownScene.getMonthFloor(room, labels, end)),
				bothMarks: [TownScene.getMonthFloor(482.2, labels, 2 * end), TownScene.getMonthFloor(482.2 + end, labels, 2 * end)],
				open: TownScene.getMonthFloor(434, labels, 0)
			});
		');

		$floor = $result['floor'] ?? NULL;

		$this->assertEquals([$floor, $floor, NULL, NULL], $result['rooms'] ?? NULL, 'entière au large et au pixel près, elle défile un pixel plus loin et au téléphone');
		$this->assertEquals([NULL, $floor], $result['bothMarks'] ?? NULL, 'la seconde borne compte dans la place qu\'il faut');
		$this->assertEquals($floor, $result['open'] ?? NULL, 'sans borne, les douze mois seuls tiennent dans moins de place');

	}

	/**
	 * `fitMonths()` lit toutes ses mesures avant d'écrire, et la place qu'il lit sur la frise ne fait pas battre la décision :
	 * entière, la frise mesure au moins ses mois à leur plancher et le reste, et qui déborde mesure la place de la barre. Une
	 * frise à qui il ne manque que la borne d'ouverture reste entière, la borne au-dessus de la barre, jusqu'à la place qu'il
	 * lui fallait sans cette borne. Un pixel plus loin elle défile, et ne garde pas le plancher d'avant. La borne rentre dans
	 * la frise avant toute mesure, sans quoi une frise courte, qui ne s'étire pas sans elle, la laisserait au-dessus de la barre
	 * à toute largeur.
	 */
	public function testFittingMeasuresThenWritesAndHolds(): void {

		$result = $this->run('
			const log = [];
			const labels = [24.656, 19.359, 29.391, 18.859, 21.656, 22.078, 18.313, 27.734, 26.594, 19.516, 21.984, 21.438];
			const end = 58.5;
			const floor = Math.max(...labels) + 2 * TownScene.MONTH_MARGIN;

			const box = width => ({ getBoundingClientRect: () => { log.push("lu"); return { width }; } });

			const ownerDocument = {
				createRange: () => {
					let width = 0;
					return {
						selectNodeContents: month => width = month.label,
						getBoundingClientRect: () => { log.push("lu"); return { width }; }
					};
				}
			};

			// La frise, de `width` pixels, et le conteneur, dont la classe et le plancher sont les seules écritures
			const fit = width => {

				const classes = new Set();
				const properties = new Map();
				const months = labels.map(label => ({ label }));
				const parts = { "[data-town-month]": months, "[data-town-start]": [box(end)], "[data-town-end]": [box(end)] };

				const scene = Object.assign(Object.create(TownScene.prototype), {
					monthsRow: Object.assign(box(width), {
						ownerDocument,
						qsa: selector => selector.split(", ").flatMap(part => parts[part])
					}),
					container: {
						classList: { toggle: (name, on) => { log.push("écrit"); on ? classes.add(name) : classes.delete(name); } },
						style: {
							setProperty: (name, value) => { log.push("écrit"); properties.set(name, value); },
							removeProperty: name => { log.push("écrit"); properties.delete(name); }
						}
					}
				});

				log.length = 0;
				scene.fitMonths();

				return { whole: classes.has("town-scene-months-whole"), above: classes.has("town-scene-start-above"), floor: properties.get("--town-scene-month-floor") ?? null, order: log.join(" ") };

			};

			const needed = labels.length * floor + 2 * end;
			const withoutStart = needed - end;

			emit({
				floor: floor + "px",
				atFloor: fit(needed),
				startShort: fit(needed - 2),
				withoutStart: fit(withoutStart),
				short: fit(withoutStart - 2),
				order: fit(needed).order
			});
		');

		$keys = ['whole' => 0, 'above' => 0, 'floor' => 0];
		$floor = $result['floor'] ?? NULL;

		$this->assertEquals(['whole' => TRUE, 'above' => FALSE, 'floor' => $floor], array_intersect_key($result['atFloor'] ?? [], $keys), 'resserrée au plancher, la frise mesure ce qu\'il lui faut et reste entière, sa borne en tête');
		$this->assertEquals(['whole' => TRUE, 'above' => TRUE, 'floor' => $floor], array_intersect_key($result['startShort'] ?? [], $keys), 'un rien trop courte pour la borne, la frise garde ses mois et la borne monte');
		$this->assertEquals(['whole' => TRUE, 'above' => TRUE, 'floor' => $floor], array_intersect_key($result['withoutStart'] ?? [], $keys), 'à la place qu\'il fallait sans la borne, les mois tiennent encore');
		$this->assertEquals(['whole' => FALSE, 'above' => FALSE, 'floor' => NULL], array_intersect_key($result['short'] ?? [], $keys), 'plus courte encore, elle défile, sans plancher, la borne de retour en tête');
		$this->assertEquals(1, preg_match('/^écrit (lu ){15}écrit écrit écrit$/', $result['order'] ?? ''), 'la borne rendue à la frise, les quinze mesures, puis les trois écritures');

	}

	/**
	 * Un onglet ouvert en arrière-plan ne reçoit aucune entrée de l'observateur : la frise se redécide quand il revient au
	 * premier plan, pas quand il se cache, ni plus après que la scène s'est arrêtée.
	 */
	public function testTheRowRefitsWhenTheTabReturns(): void {

		$result = $this->run('
			const fits = [];
			const listeners = new AbortController();

			const scene = Object.assign(Object.create(TownScene.prototype), { fitMonths: () => fits.push(document.visibilityState) });
			scene.bindVisibility(listeners.signal);

			const show = state => {
				document.visibilityState = state;
				document.dispatchEvent(new Event("visibilitychange"));
			};

			show("hidden");
			const hidden = fits.length;
			show("visible");
			const back = fits.length;

			listeners.abort();
			show("visible");

			emit({ hidden, back, stopped: fits.length });
		');

		$this->assertEquals(['hidden' => 0, 'back' => 1, 'stopped' => 1], $result, 'la frise se redécide au retour au premier plan, et seulement là');

	}

	protected function run(string $scenario): array {

		$script = '
			const directory = '.json_encode(LIME_DIRECTORY).';
			const emit = value => process.stdout.write(JSON.stringify(value));

			const { readFileSync } = require("node:fs");

			// Le document que lit `bindVisibility()`, dont le test change la visibilité
			const document = Object.assign(new EventTarget(), { visibilityState: "visible" });
			const { TownScene, TownFlows } = new Function("document", readFileSync(directory + "/accounting/town/static/js/town.js", "utf8") + readFileSync(directory + "/accounting/town/static/js/townVehicles.js", "utf8") + readFileSync(directory + "/accounting/town/static/js/townCurves.js", "utf8") + "; return { TownScene, TownFlows };")(document);

			// Les mois d\'un exercice civil, et la frise de la barre à 1468 px : douze colonnes de 3.5rem
			const MONTHS = Array.from({ length: 12 }, (_, index) => "2025-" + String(index + 1).padStart(2, "0"));
			const MONTH_WIDTH = 56;
			const left = 400;

			// Le jour d\'un instant de la lecture, comme la scène le date (`TownSeason.getDate()`), et le lendemain d\'un jour
			const date = time => {
				const month = Math.min(MONTHS.length - 1, Math.floor(time / TownScene.MONTH));
				const [year, number] = MONTHS[month].split("-").map(Number);
				const days = new Date(Date.UTC(year, number, 0)).getUTCDate();
				const day = Math.min(days, 1 + Math.floor((time / TownScene.MONTH - month) * days));
				return MONTHS[month] + "-" + String(day).padStart(2, "0");
			};
			const next = day => new Date(Date.parse(day + "T00:00:00Z") + 86400000).toISOString().slice(0, 10);

			// Une frise qui reçoit les évènements que `bindScrub()` écoute, montrée sur `visible` pixels, de mois larges de `month`
			// pixels, ouverte par une borne de `start` pixels et finie par une borne de clôture de `end` pixels
			class Row extends EventTarget {

				constructor(visible, end, month, start) {
					super();
					this.month = month;
					this.start = start;
					this.clientWidth = visible;
					this.scrollWidth = start + 12 * month + end;
					this.scrollLeft = 0;
					this.captured = false;
				}

				getBoundingClientRect() {
					return { left, top: 380, width: this.clientWidth, height: 40 };
				}

				setPointerCapture() {
					this.captured = true;
				}

				qs(selector) {
					// Le navigateur arrondit `offsetWidth` à l\'entier, pas la boite qu\'il mesure
					return (selector === "[data-town-month]") ? { offsetWidth: Math.round(this.month), getBoundingClientRect: () => ({ left: left + this.start - this.scrollLeft, width: this.month }) } : null;
				}

			}

			// Les évènements de node n\'ont pas les champs du pointeur : ils se posent sur un évènement nu
			const pointer = (type, init) => Object.assign(new Event(type, { cancelable: true }), { pointerId: 1, pointerType: "mouse", isPrimary: true, button: 0, buttons: 1, clientY: 400, ...init });

			// Une scène réduite à sa frise et à sa lecture, liée comme `bind()` la lie
			const create = ({ visible = 12 * MONTH_WIDTH, end = 0, month = MONTH_WIDTH, start = 0, playing = false, time = 0 } = {}) => {

				const scene = Object.assign(Object.create(TownScene.prototype), {
					row: new Row(visible, end, month, start),
					payload: { financialYear: { months: MONTHS } },
					playing,
					time,
					rewinds: 0,
					balloon: { rewind() { scene.rewinds++; } },
					play(on) { this.playing = on; }
				});

				scene.monthsRow = scene.row;
				scene.bindScrub(new AbortController().signal);

				return scene;

			};

			'.$scenario.'
		';

		return \scene\NodeTest::run($this, $script, 'ce test éprouve la frise glissée');

	}

}
?>
