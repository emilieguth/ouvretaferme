<?php
namespace town;

/**
 * Le cercle que tient un pousseur au bout de son aller (`getMark()` de `TownPeople.loop()`), éprouvé sous node sur les
 * fichiers servis et sur des allées écrites ici : aucune base n'est lue. Il se retourne et charge à la planche, et le bout
 * de sa brouette balaie alors tout le tour de lui sans qu'aucun pas de sa traite ne le dise.
 *
 * Lancement : dev/test package=town file=PushersTurn
 */
class PushersTurnTest extends \Test {

	/**
	 * Quand un pousseur arrive au bout de son aller, aucune autre brouette, pousseur compris, n'entre dans le cercle que balaie
	 * la sienne, marge de `BARROW_CLEAR` comprise, et jusqu'à la fin de son chargement. Les traites se lisent comme `loop()` les
	 * marche, tous les `SWEEP_STEP`. Le cas existe : des traites frôlent ce cercle, et sans lui `loop()` les y fait entrer. Le
	 * cercle posé à l'arrivée suffit à ce test : retirer de `loop()` la seconde de chargement seule le laisse vert sur ces plans.
	 */
	public function testNoBarrowEntersTheCircleOfWhoTurnsAtTheBed(): void {

		$result = $this->run('
			let seed = 20261102;
			const random = () => (seed = (seed * 1664525 + 1013904223) % 4294967296) / 4294967296;

			// Des allées voisines, à moins de deux brouettes l\'une de l\'autre : c\'est là qu\'un cercle en barre une autre
			const getPlan = () => {

				const center = -112 + random() * 30;

				const alleys = Array.from({ length: 2 + Math.floor(random() * 2) }, () => {

					const x = center + (random() - .5) * 12;
					const isNorth = random() < .7;
					const depth = 12 + random() * 30;

					return [[x, isNorth ? 3.1 : -9.5], [x + (random() - .5) * 2, isNorth ? 3 + depth : -9.5 - depth]];

				});

				const weeks = [];

				for(let time = 0; time < 240; time += 3 + random() * 6) {
					const alley = alleys[Math.floor(random() * alleys.length)];
					weeks.push({ start: time, end: Math.min(240, time + 9), bed: alley.at(-1), alley });
				}

				return { weeks };

			};

			const { SWEEP_STEP: step, LOAD: load, BARROW_AHEAD: ahead, BARROW_CLEAR: clear } = TownPeople;

			// Le pousseur et le bout de sa brouette à `time` sur la traite aller et retour que `outbound` commence, comme `getLine()`
			const getLine = ({ start, duration, to: length, path }, time) => {

				const elapsed = time - start;
				const isBack = elapsed >= duration + load;
				const share = isBack ? 1 - TownMotion.ease(Math.min(1, (elapsed - duration - load) / duration), TownMotion.RAMP) : TownMotion.ease(Math.min(1, elapsed / duration), TownMotion.RAMP);
				const place = path.at(length * share);
				const heading = TownPeople.getWalking(place[2], isBack ? -1 : 1);

				return [place[0], place[1], place[0] + Math.sin(heading) * ahead, place[1] + Math.cos(heading) * ahead];

			};

			const getReach = ([x, z], [ax, az, bx, bz]) => {

				const [ux, uz] = [bx - ax, bz - az];
				const share = Math.max(0, Math.min(1, ((x - ax) * ux + (z - az) * uz) / (ux * ux + uz * uz)));

				return Math.hypot(ax + share * ux - x, az + share * uz - z);

			};

			let trips = 0;
			let least = Infinity;

			for(let index = 0; index < 40; index++) {

				const { weeks } = getPlan();
				const outbounds = TownPeople.loop(weeks, 240).map(pusherTrips => pusherTrips.filter(({ home }) => home !== true));

				trips += outbounds.flat().length;

				outbounds.forEach((turning, pusher) => {
					for(const outbound of turning) {

						const arrival = outbound.start + outbound.duration;
						const line = getLine(outbound, arrival);

						for(let time = arrival; time <= arrival + load; time += step) {
							for(const [other, passing] of outbounds.entries()) {
								for(const passer of passing) {

									const isWalking = (other !== pusher) && time >= passer.start && time <= passer.start + 2 * passer.duration + load;

									if(isWalking) {
										least = Math.min(least, getReach(line, getLine(passer, time)) - ahead);
									}

								}
							}
						}

					}
				});

			}

			emit({ trips, least, clear });
		');

		$this->assertTrue($result['trips'] > 40, 'ces plans font marcher les pousseurs, et non '.$result['trips'].' traites');
		$this->assertTrue($result['least'] < $result['clear'] + 1, 'une traite passe à moins d\'un mètre de la marge du cercle, faute de quoi ce test ne jugerait rien (au plus près à '.round($result['least'], 2).' m)');
		$this->assertTrue($result['least'] >= $result['clear'], 'aucune brouette n\'entre dans le cercle de qui se retourne, marge de '.$result['clear'].' m comprise, au pas près de `loop()` (au plus près à '.round($result['least'], 2).' m)');

	}

	private function run(string $scenario): array {

		$script = '
			const directory = '.json_encode(LIME_DIRECTORY).';

			(async () => {

				const { readFileSync } = await import("node:fs");
				const vm = await import("node:vm");

				const read = file => readFileSync(directory + "/" + file);

				// La page ne compte pas ici : un objet qui accepte tout en tient lieu
				const any = () => new Proxy(function() {}, {
					get: (target, key) => (key === Symbol.toPrimitive) ? () => 0 : (key in target) ? target[key] : (target[key] = any()),
					set: (target, key, value) => {
						target[key] = value;
						return true;
					},
					apply: () => any(),
					construct: () => any()
				});

				const files = ["base/scene/static/js/loader.js", "base/scene/static/js/fullscreen.js", "base/scene/static/js/plan.js", "base/scene/static/js/crew.js", "production/series/static/js/seriesSheet.js", "production/map/static/js/scene.js", "production/map/static/js/sceneLayer.js", "production/map/static/js/sceneDecor.js", "production/map/static/js/sceneDecorDefault.js", "production/map/static/js/sceneFauna.js", "accounting/town/static/js/town.js", "accounting/town/static/js/townVehicles.js", "accounting/town/static/js/townCurves.js", "accounting/town/static/js/townLedger.js", "accounting/town/static/js/townMotion.js", "accounting/town/static/js/townPeople.js", "accounting/town/static/js/townField.js", "accounting/town/static/js/townSeason.js", "accounting/town/static/js/townAnimals.js", "accounting/town/static/js/townSky.js", "accounting/town/static/js/townDecor.js", "accounting/town/static/js/townPhoto.js", "accounting/town/static/js/townTrees.js", "accounting/town/static/js/townConvoys.js", "accounting/town/static/js/townBubbles.js", "accounting/town/static/js/townSheet.js"];
				const source = files.map(file => read(file).toString("utf8")).join("\n");
				const context = vm.createContext({ window: { devicePixelRatio: 1, scrollY: 0 }, document: { addEventListener: () => {}, documentElement: { lang: "fr" }, createElement: () => any() }, console, clearTimeout, setTimeout, matchMedia: () => ({ matches: false }), getComputedStyle: () => ({ getPropertyValue: () => "10px" }), ResizeObserver: any(), SceneScroll: any(), SceneSwap: any(), SceneSpeed: class { factor = 1; }, AbortController, Intl, location: { search: "" }, URLSearchParams });
				const { TownPeople, TownMotion } = vm.runInContext(source + "\n;({ TownPeople, TownMotion })", context);

				const emit = result => process.stdout.write(JSON.stringify(result));

				'.$scenario.'

			})().catch(error => {
				process.stderr.write(String(error.stack));
				process.exit(1);
			});
		';

		return \scene\NodeTest::run($this, $script, 'ce test éprouve le cercle du pousseur');

	}

}
?>
