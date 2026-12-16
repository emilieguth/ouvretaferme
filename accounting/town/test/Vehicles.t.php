<?php
namespace town;

/**
 * L'allure des véhicules du bourg et leur caisse, éprouvées sous node sur les fichiers servis, three et la paire
 * commune : `TownMotion.drive()` qui range les traites en courses, puis les véhicules montés comme la scène les monte et
 * posés par `TownVehicles.update()`, lus sur leurs matrices. Les lois de la maquette du bourg (`acteurs.js`,
 * `mouvement.js`) sont recopiées là où elles servent de référence.
 *
 * Lancement : dev/test package=town file=Vehicles
 */
class VehiclesTest extends \Test {

	/**
	 * Le tracteur prend sa vitesse et la rend en autant de secondes (FLX-02) : son aller et son retour ne font qu'une
	 * course, et la rampe se lit sur les positions rendues, du départ jusqu'à la croisière puis de la croisière à l'arrêt.
	 */
	public function testTractorRampsAlikeAtBothEnds(): void {

		$ramps = $this->run('
			const [first, second] = plan().tractor.trips;
			const speeds = getSpeeds(plan().tractor, first.start, second.start + second.duration);
			const cruise = Math.max(...speeds.map(([, speed]) => speed));
			const cruising = speeds.filter(([, speed]) => speed >= cruise * .99);

			emit([cruising[0][0] - first.start, second.start + second.duration - cruising.at(-1)[0]]);
		');

		$this->assertTrue(abs($ramps[0] - $ramps[1]) < 0.05, 'la rampe du départ et celle de l\'arrêt durent autant ('.round($ramps[0], 2).' s et '.round($ramps[1], 2).' s)');

	}

	/**
	 * Chaque véhicule a la longueur que lui voit la maquette : celle de son modèle dans la maquette, hors tout, 8 m pour le
	 * camion, 4,6 m pour le tracteur, 5,4 m pour la camionnette et 6,9 m pour la remorque, timon compris (`plan.js:469`),
	 * à l'échelle 1,2 qu'elle donne à tous (`annee.js:21`), à 1 cm près. Les modèles de la paire commune n'ont pas ces longueurs : la
	 * longueur se lit sur le groupe monté, cap remis à zéro, pour juger l'échelle propre à chacun.
	 */
	public function testEachVehicleIsAsLongAsInTheMockup(): void {

		$lengths = $this->run('
			const vehicles = mount(plan());
			const measure = group => {
				group.rotation.set(0, 0, 0);
				group.updateMatrixWorld(true);
				const box = new THREE.Box3().setFromObject(group);
				return Math.round((box.max.x - box.min.x) * 100) / 100;
			};
			const [tractor, trailer] = vehicles.groups.tractor;
			const [van] = vehicles.groups.van;
			const [truck] = vehicles.groups.truck;

			emit({ camion: measure(truck), tracteur: measure(tractor), remorque: measure(trailer), utilitaire: measure(van) });
		');

		foreach(['camion' => 8, 'tracteur' => 4.6, 'remorque' => 6.9, 'utilitaire' => 5.4] as $slug => $mockup) {
			$this->assertTrue(abs(($lengths[$slug] ?? 0) - $mockup * 1.2) <= .01, 'le modèle '.$slug.' se rend sur '.($lengths[$slug] ?? '?').' m, pour '.($mockup * 1.2).' m dans la maquette');
		}

	}

	/**
	 * Le tracteur s'arrête au quai de la place le temps de charger (FLX-27) : à l'arrêt, au point lointain de sa route,
	 * pendant toute l'attente de sa traite de retour.
	 */
	public function testTractorStopsAtTheDockToLoad(): void {

		$dock = $this->run('
			const tractor = plan().tractor;
			const [, back] = tractor.trips;
			const speeds = getSpeeds(tractor, back.start - back.wait + .01, back.start - .01);
			const [x, z] = TownVehicles.placeAt(tractor, back.start - back.wait / 2)[0];

			emit({ fastest: Math.max(...speeds.map(([, speed]) => speed)), gap: Math.hypot(x - TownVehicles.ROUTES.tractor.far[0], z - TownVehicles.ROUTES.tractor.far[1]), wait: back.wait });
		');

		$this->assertTrue($dock['wait'] > 0 and $dock['fastest'] < 1e-6, 'au quai, le tracteur attend '.round($dock['wait'], 2).' s sans bouger ('.$dock['fastest'].' m/s au plus)');
		$this->assertTrue($dock['gap'] < 0.5, 'il attend au point lointain de sa route, à '.round($dock['gap'], 2).' m près');

	}

	/**
	 * Le tracteur ne sort que le mois qui règle au moins `PAID` euros d'achats, ou qui achète un équipement, avec un plan
	 * (FLX-26) : la charge règle 500 € au mois 1 et 300 € au mois 3, et un équipement arrive au mois 2.
	 */
	public function testTractorLeavesOnAPurchaseOrAnEquipment(): void {

		$leaves = $this->run('
			const months = planned => planned.tractor.trips.filter(trip => trip.wait > 0).map(trip => Math.floor(trip.start / treasury.monthLength));
			const equipment = [{ month: 2, label: "Constructions sur sol propre", value: 9000, equipment: true }, { month: 3, label: "Logiciels", value: 900, equipment: false }];

			emit({
				bare: months(plan()),
				equipped: months(plan(true, equipment))
			});
		');

		$this->assertEquals([1], $leaves['bare'], 'il sort le mois des 500 €, pas celui des 300 €');
		$this->assertEquals([1, 2], $leaves['equipped'], 'il sort aussi le mois d\'un équipement, et pas pour une immobilisation qui n\'en est pas un');

	}

	/**
	 * Sans plan, le tracteur de la ferme (FLX-74, CHA-40) : le tracteur seul, sans remorque ni chargement, fait le tour du
	 * champ dessiné chaque mois de son travail, de mars à novembre au calendrier, comme la cueillette, quel que soit le
	 * premier mois de l'exercice, les achats n'y changeant rien. Il part
	 * de son repos devant la porte du garage, cap à l'est, s'arrête au champ et y revient au même cap. Un plan sans
	 * parcelle tracée n'a pas de tracteur.
	 */
	public function testFarmTractorLapsTheDrawnField(): void {

		$farm = $this->run('
			const round = value => Math.round(value * 100) / 100;
			const year = { monthLength: TownScene.MONTH, months: 12, coin: 100 };
			const nothing = Array(12).fill(0);
			const paid = new TownPurchases([{ account: "60100000", label: "", family: "plants", in: nothing, out: nothing.map(() => 900) }], year);
			const selling = new TownSales(Object.fromEntries(["plants", "products"].map(set => [set, { total: nothing, top: [], others: { count: 0, months: nothing }, none: nothing }])), year);
			// Un exercice civil, puis un exercice qui commence en octobre
			const civil = Array.from({ length: 12 }, (_, month) => "2026-"+ String(month + 1).padStart(2, "0"));
			const october = Array.from({ length: 12 }, (_, month) => ((month < 3) ? "2025-" : "2026-") + String((month + 9) % 12 + 1).padStart(2, "0"));
			const farm = TownVehicles.plan(paid, selling, 12, TownScene.MONTH, true, [], false, new TownHarvest([], selling, TownScene.MONTH), true, civil).tractor;
			const shifted = TownVehicles.plan(paid, selling, 12, TownScene.MONTH, true, [], false, new TownHarvest([], selling, TownScene.MONTH), true, october).tractor;
			const { far } = TownVehicles.ROUTES.tractor.drawn;
			const stop = farm.trips.find(trip => trip.wait > 0);
			const [x, z] = TownVehicles.placeAt(farm, stop.start - stop.wait / 2)[0];
			const rest = time => { const [x, z, yaw] = TownVehicles.placeAt(farm, time)[0]; return [round(x), round(z), round(Math.cos(yaw))]; };
			const mounted = mount(farm === undefined ? {} : { tractor: farm, truck: plan(true, [], false).truck });

			emit({
				months: farm.trips.filter(trip => trip.wait > 0).map(trip => Math.floor(trip.start / TownScene.MONTH)),
				shifted: shifted.trips.filter(trip => trip.wait > 0).map(trip => Math.floor(trip.start / TownScene.MONTH)),
				models: farm.models,
				groups: mounted.groups.tractor.length,
				cargo: [farm.cargo.length, mounted.dock],
				rest: [rest(0), rest(2.99 * TownScene.MONTH), rest(11 * TownScene.MONTH)],
				far: round(Math.hypot(x - far[0], z - far[1])),
				still: TownVehicles.plan(paid, selling, 12, TownScene.MONTH, false, [], false, new TownHarvest([], selling, TownScene.MONTH), true, civil).tractor.trips.length,
				parcel: [Object.hasOwn(plan(true, [], false, undefined, false), "tractor"), Object.hasOwn(plan(true, [], false, undefined, false), "truck")]
			});
		');

		$this->assertEquals([2, 3, 4, 5, 6, 7, 8, 9, 10], $farm['months'], 'sur un exercice civil, il sort de mars à novembre, chaque mois, et seulement ceux-là');
		$this->assertEquals([0, 1, 5, 6, 7, 8, 9, 10, 11], $farm['shifted'], 'sur un exercice qui commence en octobre, aux mêmes mois du calendrier, comme la cueillette');
		$this->assertEquals(['tracteur'], $farm['models'], 'sans remorque');
		$this->assertEquals(1, $farm['groups'], 'monté seul');
		$this->assertEquals([0, NULL], $farm['cargo'], 'sans chargement ni quai');
		$this->assertEquals([[-54.5, .8, 1], [-54.5, .8, 1], [-54.5, .8, 1]], $farm['rest'], 'au repos devant la porte du garage, cap à l\'est, avant son premier tour, entre deux et après le dernier');
		$this->assertTrue($farm['far'] < .5, 'il s\'arrête au champ, au nord des planches, à '.$farm['far'].' m près');
		$this->assertEquals(0, $farm['still'], 'mouvement réduit, il ne sort pas');
		$this->assertEquals([FALSE, TRUE], $farm['parcel'], 'un plan sans parcelle tracée n\'a pas de tracteur, le camion fait son tour');

	}

	/**
	 * Sans plan, le mois d'un équipement, le tracteur de la ferme attelle une remorque et va le chercher à la concession à la
	 * place de son tour, en saison ou non (`TownVehicles.getFarm()`) : la remorque n'existe que le temps de ce trajet, la caisse
	 * saute à terre devant le garage, hors de son emprise, et s'efface, ni rangée ni entrée. Les autres mois restent ceux du
	 * tracteur seul, à la même seconde, et le camion, à heure fixe, ne change pas et reste à distance.
	 */
	public function testFarmTractorFetchesTheEquipmentWithoutPlan(): void {

		$result = $this->run('
			const round = value => Math.round(value * 100) / 100;
			const year = { monthLength: TownScene.MONTH, months: 12, coin: 100 };
			const nothing = Array(12).fill(0);
			const paid = new TownPurchases([{ account: "60100000", label: "", family: "plants", in: nothing, out: nothing.map(() => 900) }], year);
			const selling = new TownSales(Object.fromEntries(["plants", "products"].map(set => [set, { total: nothing, top: [], others: { count: 0, months: nothing }, none: nothing }])), year);
			const civil = Array.from({ length: 12 }, (_, month) => "2026-"+ String(month + 1).padStart(2, "0"));
			const farmOf = (assets, isMoving = true) => TownVehicles.plan(paid, selling, 12, TownScene.MONTH, isMoving, assets, false, new TownHarvest([], selling, TownScene.MONTH), true, civil);

			// Un mois hors de la saison du tour, deux mois de saison qui se suivent
			const months = [1, 5, 6];
			const planned = farmOf(months.map(month => ({ month, label: "Matériel", value: 9000 - month, equipment: true })));
			const bare = farmOf([]);
			const { tractor, truck } = planned;
			const month = time => Math.floor(time / TownScene.MONTH);
			const times = (from, to, step = .02) => Array.from({ length: Math.round((to - from) / step) + 1 }, (_, index) => from + index * step);

			// Ce qui sépare deux boites posées, `[x, z, cap]`, en sautant le long de la première
			const corners = (box, [x, z, yaw]) => {
				const [cos, sin] = [Math.cos(yaw), Math.sin(yaw)];
				return times(box[0], box[1], .25).flatMap(along => [box[2], box[3]].map(across => [along, across])).concat(times(box[2], box[3], .25).flatMap(across => [box[0], box[1]].map(along => [along, across]))).map(([along, across]) => [x + along * cos + across * sin, z - along * sin + across * cos]);
			};
			const gap = (first, placeFirst, second, [x, z, yaw]) => Math.min(...corners(first, placeFirst).map(([pointX, pointZ]) => {
				const [cos, sin] = [Math.cos(yaw), Math.sin(yaw)];
				const [along, across] = [(pointX - x) * cos - (pointZ - z) * sin, (pointX - x) * sin + (pointZ - z) * cos];
				return Math.hypot(Math.max(second[0] - along, 0, along - second[1]), Math.max(second[2] - across, 0, across - second[3]));
			}));

			const vehicles = mount(planned);
			const crateOf = size => { const [[west, , north], [east, , south]] = common.index.models.caisse.box; return [west * size, east * size, north * size, south * size]; };
			const boxOf = (key, index) => { const [[west, , north], [east, , south]] = vehicles.boxes[key][index]; const size = TownVehicles.SCALES[planned[key].models[index]]; return [west * size, east * size, north * size, south * size]; };
			const [tractorBox, trailerBox, truckBox] = [boxOf("tractor", 0), boxOf("tractor", 1), boxOf("truck", 0)];

			const read = current => {

				const [from, to] = [current * TownScene.MONTH, (current + 1) * TownScene.MONTH];

				let jump = 0;
				let last = TownVehicles.placeAt(tractor, from);

				for(const time of times(from, to - .01, .01)) {
					const here = TownVehicles.placeAt(tractor, time);
					const shown = TownVehicles.isTowing(tractor, time) ? 2 : 1;
					jump = Math.max(jump, ...here.slice(0, shown).map(([x, z], index) => Math.hypot(x - last[index][0], z - last[index][1])));
					last = here;
				}

				return {
					peak: round(Math.max(...getSpeeds(tractor, from, to - .01).map(([, speed]) => speed))),
					jump: round(jump),
					turning: round(Math.max(...times(from, to - .01, .005).map(time => {
						const [[, , yaw], [, , before]] = [TownVehicles.placeAt(tractor, time)[0], TownVehicles.placeAt(tractor, time - .005)[0]];
						return Math.abs(Math.atan2(Math.sin(yaw - before), Math.cos(yaw - before))) / .005;
					}))),
					schedule: tractor.trips.filter(({ start }) => month(start) === current).map(({ start }) => round(start - from)),
					park: round(tractor.cargo[months.indexOf(current)].park - from),
					home: TownVehicles.placeAt(tractor, to - .01)[0].slice(0, 2).map(round),
					truck: round(Math.min(...times(from, to - .02).map(time => {
						const [[here, towed], [camion]] = [TownVehicles.placeAt(tractor, time), TownVehicles.placeAt(truck, time)];
						return TownVehicles.isTowing(tractor, time) ? Math.min(gap(tractorBox, here, truckBox, camion), gap(trailerBox, towed, truckBox, camion)) : Infinity;
					}))),
					pile: Math.min(...times(from, to - .02).flatMap(time => TownVehicles.placeAt(tractor, time).map(([x, z]) => Math.hypot(x - TownScene.PLACES.investments.pile[0], z - TownScene.PLACES.investments.pile[1]))))
				};

			};

			const entry = tractor.cargo[1];
			const [towFrom, towTo] = entry.towing;

			vehicles.update(towFrom - .1);
			const before = [vehicles.groups.tractor[1].visible, vehicles.equipment.visible, vehicles.getSolids(towFrom - .1).filter(({ key }) => key === "tractor").length];
			vehicles.update((towFrom + entry.appear) / 2);
			const riding = [vehicles.groups.tractor[1].visible, vehicles.equipment.visible, vehicles.getSolids((towFrom + entry.appear) / 2).filter(({ key }) => key === "tractor").length];

			// Les roues se reposent au sol à chaque image, hors de la matrice de la caisse : elles doivent suivre sa taille
			const wheelSize = new THREE.Vector3();
			vehicles.update(towFrom + TownVehicles.TOW_FADE / 2);
			vehicles.groups.tractor[1].updateMatrixWorld(true);
			vehicles.wheels.tractor[1][0][0].getWorldScale(wheelSize);
			const wheel = round(wheelSize.x / vehicles.groups.tractor[1].scale.x);

			const [atFetch, onFloor] = [entry.fetch + .1, entry.park - .1].map(time => {
				vehicles.update(time);
				const { position } = vehicles.equipment;
				vehicles.groups.tractor[1].updateMatrixWorld(true);
				const slot = new THREE.Vector3(...vehicles.equipment.userData.slot).applyMatrix4(vehicles.groups.tractor[1].matrixWorld);
				return round(position.distanceTo(slot));
			});

			// Le pli contre le tracteur à ses deux bouts, là où la remorque se montre à plus de la moitié de sa taille
			const bent = round(Math.max(...[...times(towFrom, towFrom + TownVehicles.TOW_FADE, .01), ...times(towTo - TownVehicles.TOW_FADE, towTo, .01)].filter(time => TownVehicles.getTowed(tractor, time) > .5).map(time => {
				const [[, , yaw], [, , towedYaw]] = TownVehicles.placeAt(tractor, time);
				return Math.abs(Math.atan2(Math.sin(yaw - towedYaw), Math.cos(yaw - towedYaw)));
			})));
			vehicles.update(towFrom + TownVehicles.TOW_FADE / 2);
			const growing = round(vehicles.groups.tractor[1].scale.x / TownVehicles.SCALES.remorque);
			vehicles.update(entry.fetch);
			const grown = round(vehicles.groups.tractor[1].scale.x / TownVehicles.SCALES.remorque);

			// Le saut passe le flanc au-dessus de la ridelle : ce qui a quitté sa place sur la remorque et reste à son aplomb est plus haut que le bord de la remorque
			const trailerTop = vehicles.boxes.tractor[1][1][1] * TownVehicles.SCALES.remorque;
			const [slotX, slotZ] = (() => { vehicles.update(entry.park); return [vehicles.equipment.position.x, vehicles.equipment.position.z]; })();
			const clearance = round(Math.min(...times(entry.park, entry.park + TownVehicles.GLIDE, .01).map(time => {
				vehicles.update(time);
				const { x, y, z } = vehicles.equipment.position;
				const moved = Math.hypot(x - slotX, z - slotZ) > .01;
				const above = gap(crateOf(vehicles.equipment.scale.x), [x, z, 0], trailerBox, TownVehicles.placeAt(tractor, time)[1]) === 0;
				return (moved && above) ? y - trailerTop : Infinity;
			})));

			const landedAt = entry.park + TownVehicles.GLIDE;
			vehicles.update(landedAt);
			const landed = { at: [vehicles.equipment.position.x, vehicles.equipment.position.y, vehicles.equipment.position.z].map(round), size: round(vehicles.equipment.scale.x) };

			vehicles.update(towTo + .01);
			const resting = { trailer: vehicles.groups.tractor[1].visible, crate: vehicles.equipment.visible, size: round(vehicles.equipment.scale.x) };

			vehicles.update(entry.gone - .05);
			const fading = round(vehicles.equipment.scale.x / landed.size);

			vehicles.update(entry.gone + .01);
			const after = [vehicles.groups.tractor[1].visible, vehicles.equipment.visible];

			const { site } = TownVehicles.ROUTES.tractor.drawn.fetch;
			const size = landed.size;
			const crateBox = crateOf(size);
			const cratePlace = [...site, 0];
			const [[garageWest, , garageNorth], [garageEast, , garageSouth]] = common.index.models[TownVehicles.GARAGE.model].box;
			const { drawn: garagePlace, scale: garageScale } = TownVehicles.GARAGE;
			const garageBox = [garageWest * garageScale, garageEast * garageScale, garageNorth * garageScale, garageSouth * garageScale];

			const leaving = times(entry.park + TownVehicles.GLIDE, entry.gone);

			const salute = TownPeople.hail(12, TownScene.MONTH, [22.8, -32.54], tractor);

			emit({
				models: [planned.tractor.models, bare.tractor.models, farmOf(months.map(month => ({ month, label: "Matériel", value: 9000, equipment: true })), false).tractor.models],
				towing: bare.tractor.towing.length,
				months: tractor.cargo.map(({ fetch }) => month(fetch)),
				tours: tractor.trips.filter(trip => trip.wait > 0).map(trip => month(trip.start)),
				others: JSON.stringify(tractor.trips.filter(({ start }) => months.includes(month(start)) === false).map(({ start, duration, from, to }) => [start, duration, from, to])) === JSON.stringify(bare.tractor.trips.filter(({ start }) => months.includes(month(start)) === false).map(({ start, duration, from, to }) => [start, duration, from, to])),
				truck: JSON.stringify(truck.trips) === JSON.stringify(bare.truck.trips),
				reads: months.map(read),
				end: months.map((current, index) => round(tractor.cargo[index].gone - current * TownScene.MONTH)),
				rest: TownVehicles.placeAt(bare.tractor, 0)[0].slice(0, 2).map(round),
				before,
				riding,
				clearance,
				bent,
				growing,
				grown,
				wheel,
				atFetch,
				onFloor,
				landed,
				resting,
				fading,
				after,
				stored: [tractor.stored.length, vehicles.stored.length],
				site,
				road: round(TownRoads.HEIGHT),
				garage: round(gap(crateBox, cratePlace, garageBox, garagePlace)),
				home: round(gap(crateBox, cratePlace, tractorBox, TownVehicles.placeAt(tractor, entry.gone)[0])),
				passing: round(Math.min(...leaving.flatMap(time => TownVehicles.placeAt(tractor, time).map((place, index) => gap(crateBox, cratePlace, [tractorBox, trailerBox][index], place))))),
				hail: salute.moves.filter(([start]) => months.includes(month(start))).map(([start]) => round(start)),
				appears: tractor.cargo.map(({ appear }) => round(appear)),
				leads: tractor.cargo.every(({ appear, fetch }) => round(fetch - appear) === round(TownVehicles.GLIDE)),
				facing: Math.abs(salute.stops[months[1]][3] - TownPeople.getHeading([22.8, -32.54], TownVehicles.placeAt(tractor, entry.fetch)[1])) < 1e-9
			});
		');

		$this->assertEquals(['tracteur', 'remorque'], $result['models'][0], 'une remorque, l\'exercice d\'un équipement');
		$this->assertEquals(['tracteur'], $result['models'][1], 'aucune sans équipement');
		$this->assertEquals(['tracteur'], $result['models'][2], 'aucune en mouvement réduit, où il ne sort pas');
		$this->assertEquals(0, $result['towing'], 'sans équipement, aucun trajet attelé');

		$this->assertEquals([1, 5, 6], $result['months'], 'il sort le mois de chaque équipement, en saison ou non');
		$this->assertEquals([1, 1, 2, 3, 4, 5, 5, 6, 6, 7, 8, 9, 10], $result['tours'], 'et ces mois-là, le trajet remplace le tour, qui reste les autres mois');
		$this->assertTrue($result['others'], 'les autres mois ne changent pas d\'un bit');
		$this->assertTrue($result['truck'], 'le camion garde ses horaires');

		foreach($result['reads'] as $month => $read) {
			$this->assertTrue($read['peak'] <= 25.8, 'le trajet '.$month.' tient le plafond ('.$read['peak'].')');
			// Au pas de 0,01 s, le plafond de 25,8 m/s laisse 0,258 m : au-delà, le chemin a sauté
			$this->assertTrue($read['jump'] <= .258, 'rien ne saute au trajet '.$month.' ('.$read['jump'].')');
			$this->assertTrue($read['turning'] <= 4.4, 'le tracteur ne tourne pas plus vite que 4,4 rad/s au trajet '.$month.' ('.$read['turning'].')');
			$this->assertEquals([4, 10.66, 17.8], $read['schedule'], 'il part, quitte la concession et quitte la caisse à la même seconde au trajet '.$month);
			$this->assertEquals(16.7, $read['park'], 'et il pose la caisse à la même seconde');
			$this->assertEquals($result['rest'], $read['home'], 'il rentre à son repos le mois du trajet '.$month);
			$this->assertTrue($read['truck'] >= 3, 'au moins 3 m du camion au trajet '.$month.' ('.$read['truck'].')');
			$this->assertTrue($read['pile'] >= 5.49, 'il contourne la pile à 5,49 m au moins de son centre au trajet '.$month.' ('.$read['pile'].')');
		}

		foreach([1, 5, 6] as $index => $month) {
			$this->assertTrue($result['end'][$index] < 20, 'la caisse est partie avant la fin du mois '.$month.' ('.$result['end'][$index].')');
		}

		$this->assertEquals([FALSE, FALSE, 1], $result['before'], 'avant le trajet, ni remorque, ni caisse, ni obstacle pour les pièces');
		$this->assertEquals([TRUE, FALSE, 2], $result['riding'], 'au départ, la remorque est là, vide');
		$this->assertTrue($result['bent'] < .7, 'la remorque ne se montre pas pliée contre le tracteur ('.$result['bent'].')');
		$this->assertTrue($result['growing'] > 0 and $result['growing'] < 1, 'elle grandit au lieu de sauter ('.$result['growing'].')');
		$this->assertEquals(1, $result['grown'], 'jusqu\'à sa taille');
		$this->assertEquals(1, $result['wheel'], 'ses roues grandissent avec elle');
		$this->assertTrue($result['atFetch'] < .05, 'la caisse est sur la remorque en quittant la concession ('.$result['atFetch'].')');
		$this->assertTrue($result['onFloor'] < .05, 'et jusqu\'à l\'arrêt devant le garage ('.$result['onFloor'].')');
		// La marge se lit au centre de la caisse, qui pivote en descendant : à 0,81 m, un de ses coins touche encore la remorque, et plus à 0,86, relevé au détecteur à sommets au pas de 0,005 s
		$this->assertTrue($result['clearance'] >= .85, 'elle passe le flanc au-dessus de la ridelle ('.$result['clearance'].')');
		$this->assertEquals([$result['site'][0], $result['road'], $result['site'][1]], $result['landed']['at'], 'elle saute à terre, à sa place, devant le garage');
		$this->assertFalse($result['resting']['trailer'], 'la remorque est partie quand le tracteur revient à son repos');
		$this->assertTrue($result['resting']['crate'], 'la caisse est encore là');
		$this->assertEquals($result['landed']['size'], $result['resting']['size'], 'à sa taille, jusqu\'à ce que le tracteur soit reparti');
		$this->assertTrue($result['fading'] < .2, 'puis elle s\'efface ('.$result['fading'].')');
		$this->assertEquals([FALSE, FALSE], $result['after'], 'et rien ne reste');
		$this->assertEquals([0, 0], $result['stored'], 'rien de rangé');

		$this->assertTrue($result['garage'] > 0, 'la caisse à terre est hors de l\'emprise du garage ('.$result['garage'].')');
		$this->assertTrue($result['home'] > 0, 'hors de portée du tracteur à son repos ('.$result['home'].')');
		$this->assertTrue($result['passing'] > 0, 'et du tracteur et de sa remorque qui repartent ('.$result['passing'].')');

		$this->assertEquals($result['appears'], $result['hail'], 'le marchand salue quand la caisse sort');
		$this->assertTrue($result['leads'], 'et elle sort pendant l\'arrêt, le temps de son saut avant qu\'il reparte');
		$this->assertTrue($result['facing'], 'tourné vers la remorque');

	}

	/**
	 * Le trajet sans plan aux bords de l'exercice : le premier mois, le dernier, et les mois d'un exercice de plus de douze
	 * mois, où un même mois civil revient et où l'indice dépasse douze.
	 */
	public function testFarmTractorFetchesAtTheEdgesOfTheExercise(): void {

		$result = $this->run('
			const round = value => Math.round(value * 100) / 100;

			const read = (length, [year, first], months) => {

				const scale = { monthLength: TownScene.MONTH, months: length, coin: 100 };
				const nothing = Array(length).fill(0);
				const paid = new TownPurchases([{ account: "60100000", label: "", family: "plants", in: nothing, out: nothing.map(() => 900) }], scale);
				const selling = new TownSales(Object.fromEntries(["plants", "products"].map(set => [set, { total: nothing, top: [], others: { count: 0, months: nothing }, none: nothing }])), scale);
				const civil = Array.from({ length }, (_, index) => {
					const month = first - 1 + index;
					return (year + Math.floor(month / 12)) +"-"+ String(month % 12 + 1).padStart(2, "0");
				});
				const farmOf = assets => TownVehicles.plan(paid, selling, length, TownScene.MONTH, true, assets, false, new TownHarvest([], selling, TownScene.MONTH), true, civil).tractor;

				const tractor = farmOf(months.map(month => ({ month, label: "Matériel", value: 9000 - month, equipment: true })));
				const bare = farmOf([]);
				const month = time => Math.floor(time / TownScene.MONTH);
				const others = trips => JSON.stringify(trips.filter(({ start }) => months.includes(month(start)) === false).map(({ start, duration, from, to }) => [start, duration, from, to]));

				return {
					months: tractor.cargo.map(({ fetch }) => month(fetch)),
					inside: tractor.cargo.every(({ appear, gone, towing: [from, to] }, index) => [appear, gone, from, to].every(time => month(time) === months[index])),
					home: months.every(current => JSON.stringify(TownVehicles.placeAt(tractor, (current + 1) * TownScene.MONTH - .01)[0].slice(0, 2).map(round)) === JSON.stringify(TownVehicles.placeAt(bare, 0)[0].slice(0, 2).map(round))),
					others: others(tractor.trips) === others(bare.trips)
				};

			};

			emit({
				edges: read(12, [2026, 1], [0, 11]),
				long: read(16, [2023, 9], [0, 12, 13, 15])
			});
		');

		$this->assertEquals([0, 11], $result['edges']['months'], 'il sort le premier mois et le dernier');
		$this->assertEquals([0, 12, 13, 15], $result['long']['months'], 'et au-delà du douzième, le même mois civil revenant');

		foreach($result as $name => $read) {
			$this->assertTrue($read['inside'], 'la caisse et la remorque restent dans leur mois ('.$name.')');
			$this->assertTrue($read['home'], 'il rentre à son repos dans le mois ('.$name.')');
			$this->assertTrue($read['others'], 'les autres mois ne changent pas ('.$name.')');
		}

	}

	/**
	 * La vitesse du tracteur, que lit sa fumée (`TownDecor.updateSmoke()`) : la distance roulée un vingtième de seconde avant
	 * et après l'instant, avec le cap où il se tient. Garé ou à l'arrêt, il ne roule pas ; tant qu'il n'est pas monté, rien.
	 */
	public function testTractorRollingReadsItsDrive(): void {

		$rolling = $this->run('
			const planned = plan();
			const vehicles = mount(planned);
			const { tractor } = planned;
			const wait = tractor.trips.find(trip => trip.wait > 0);
			const times = Array.from({ length: 240 }, (_, index) => index * 12 * TownScene.MONTH / 240 + .37);

			const gap = Math.max(...times.map(time => {
				const [speed, yaw] = vehicles.getRolling(time);
				const wanted = Math.abs(TownMotion.driveAt(tractor.trips, time + .05) - TownMotion.driveAt(tractor.trips, time - .05)) / .1;
				return Math.max(Math.abs(speed - wanted), Math.abs(yaw - TownVehicles.placeAt(tractor, time)[0][2]));
			}));

			const bare = new TownVehicles(THREE, () => new THREE.MeshBasicMaterial(), planned);

			emit({
				gap,
				// Le seuil de la fumée du pot, `TownDecor.ROLLING`
				rolls: times.some(time => vehicles.getRolling(time)[0] > .25),
				waiting: vehicles.getRolling(wait.start - wait.wait / 2)[0],
				// Garé à l\'instant où il roulerait sans cela
				parked: mount({ ...planned, tractor: { ...tractor, rest: 3 } }).getRolling(times.find(time => vehicles.getRolling(time)[0] > .25))[0],
				unmounted: bare.getRolling(1)
			});
		');

		$this->assertTrue($rolling['gap'] < 1e-9, 'la vitesse est la distance roulée sur un dixième de seconde autour de l\'instant, le cap celui où il se tient');
		$this->assertTrue($rolling['rolls'], 'sur l\'année, il roule par moments au-dessus du seuil de la fumée');
		$this->assertEquals(0, $rolling['waiting'], 'à l\'arrêt au milieu d\'une attente, il ne roule pas');
		$this->assertEquals(0, $rolling['parked'], 'garé, il ne roule pas');
		$this->assertEquals(NULL, $rolling['unmounted'], 'tant qu\'il n\'est pas monté, il n\'a pas de vitesse');

	}

	/**
	 * Ce que la photo efface (`erase()`) reste caché quand `update()` réécrit chaque image, chargement compris, et son pot ne
	 * fume plus. Rendu, il retrouve à la première image ce que l'instant lui donne.
	 */
	public function testErasedStaysOutUntilGivenBack(): void {

		$erased = $this->run('
			const planned = plan();
			const vehicles = mount(planned);
			const time = Array.from({ length: 2400 }, (_, index) => index / 10).find(moment => {
				vehicles.update(moment);
				return (vehicles.getLoads().length > 0 && vehicles.getRolling(moment)[0] > .25);
			});
			const [first] = vehicles.groups.tractor;
			const [carried] = vehicles.getLoads();

			vehicles.erase([...vehicles.groups.tractor, carried]);
			const gone = [first.visible, carried.visible];

			vehicles.update(time);

			const updated = {
				shown: [first.visible, carried.visible],
				loads: vehicles.getLoads().length,
				rolling: vehicles.getRolling(time),
				exhaust: vehicles.getExhaust(new THREE.Vector3())
			};

			vehicles.erase([]);
			vehicles.update(time);

			emit({
				found: time !== undefined,
				gone,
				updated,
				back: [first.visible, carried.visible],
				rolling: vehicles.getRolling(time) !== null,
				exhaust: vehicles.getExhaust(new THREE.Vector3()) !== null
			});
		');

		$this->assertTrue($erased['found'], 'l\'exercice a un instant où le tracteur roule chargé');
		$this->assertEquals([FALSE, FALSE], $erased['gone'], 'effacés, le tracteur et son chargement ne se voient plus');
		$this->assertEquals([FALSE, FALSE], $erased['updated']['shown'], 'pas davantage quand l\'image suivante les réécrit');
		$this->assertEquals(0, $erased['updated']['loads'], 'le chargement effacé ne compte plus');
		$this->assertEquals(NULL, $erased['updated']['rolling'], 'le pot effacé ne roule plus pour la fumée');
		$this->assertEquals(NULL, $erased['updated']['exhaust'], 'et n\'a plus de haut');
		$this->assertEquals([TRUE, TRUE], $erased['back'], 'rendus, ils reviennent à la première image');
		$this->assertTrue($erased['rolling'], 'le pot roule de nouveau');
		$this->assertTrue($erased['exhaust'], 'et fume de nouveau');

	}

	/**
	 * Le garage du tracteur (CHE-03), du modèle de la paire commune : sans plan, au nord-ouest du champ dessiné, porte au
	 * sud vers son repos. Avec un plan, le tracteur se range dans la raquette du hangar du stock, qui tient lieu de garage
	 * (décidé le 2026-10-28) : aucun garage. Un plan sans parcelle tracée, sans tracteur, n'en a pas, ni une paire commune
	 * qui n'en porte pas le modèle.
	 */
	public function testGarageStandsOnlyByTheFarmTractor(): void {

		$garages = $this->run('
			const read = planned => { const { garage } = mount(planned); return (garage === null) ? null : [garage.position.x, garage.position.z, Math.round(garage.rotation.y * 100) / 100, garage.scale.x]; };
			const bare = new TownVehicles(THREE, () => new THREE.MeshBasicMaterial(), plan(true, [], false));
			bare.mount(sceneBuildModel, { ...common, index: { ...common.index, models: Object.fromEntries(Object.entries(common.index.models).filter(([slug]) => slug !== "garage")) } }, build);

			emit({
				drawn: read(plan(true, [], false)),
				planned: read(plan()),
				parcel: read(plan(true, [], false, undefined, false)),
				bare: bare.garage
			});
		');

		$this->assertEquals([-54.5, -10, 0, 1.4], $garages['drawn'], 'sans plan, au nord-ouest du champ dessiné, porte au sud');
		$this->assertEquals(NULL, $garages['planned'], 'avec un plan, le hangar du stock tient lieu de garage');
		$this->assertEquals(NULL, $garages['parcel'], 'sans tracteur, pas de garage');
		$this->assertEquals(NULL, $garages['bare'], 'ni sans son modèle');

	}

	/**
	 * Aucun équipement ne se pose à côté du bâtiment (décidé le 2026-10-31) : une chambre froide ou un quad arrivent
	 * comme tout autre bien. Avec un plan, ce que la scène montre en plus des véhicules, de leur garage et de la palette,
	 * une fois l'équipement livré, ce sont les caisses rangées au hangar, chacune à sa place (`STORE`). Sans plan, sans
	 * remorque pour le rapporter, l'équipement ne monte rien : la scène est celle d'un exercice sans immobilisation. Sans
	 * immobilisation lue (C5), ni caisse sur la remorque ni caisse rangée.
	 */
	public function testNoEquipmentStandsBesideTheHangar(): void {

		$sites = $this->run('
			const round = value => Math.round(value * 100) / 100;
			const equipment = [{ month: 2, label: "Matériel de transport", value: 8000, equipment: true }];
			const end = 4 * treasury.monthLength - .01;

			// Ce qui se voit dans la scène hors des véhicules, de leur garage et de la palette, en `[x, z]`
			const shown = (vehicles, time) => {
				vehicles.update(time);
				const known = [...Object.values(vehicles.groups).flat(), vehicles.garage, vehicles.pallet];
				return vehicles.root.children.filter(child => child.visible && known.includes(child) === false).map(child => [round(child.position.x), round(child.position.z)]);
			};

			const planned = mount(plan(true, equipment));
			const drawn = mount(plan(true, equipment, false));
			const bare = mount(plan(true, [], false));

			emit({
				planned: shown(planned, end),
				store: TownVehicles.STORE.slice(0, 1).map(([x, z]) => [round(x), round(z)]),
				drawn: [shown(drawn, end), drawn.stored.length],
				bare: [bare.equipment === null, bare.stored.length, bare.groups.tractor.length],
				unread: [mount(plan()).equipment === null, mount(plan()).stored.length]
			});
		');

		$this->assertEquals($sites['store'], $sites['planned'], 'avec un plan, une fois l\'équipement livré, seule sa caisse rangée se voit, à sa place au hangar');
		$this->assertEquals([[], 0], $sites['drawn'], 'sans plan, une fois l\'équipement livré, plus rien ne se voit ni ne se range');
		$this->assertEquals([TRUE, 0, 1], $sites['bare'], 'sans plan ni équipement, ni caisse ni remorque montées');
		$this->assertEquals([TRUE, 0], $sites['unread'], 'sans immobilisation lue, aucune caisse');

	}

	/**
	 * Le tracteur se range dans la raquette du hangar du stock, qui tient lieu de garage (décidé le 2026-10-28). Son tour
	 * (`ROUTES.tractor`) tourne sur la quatrième placette de la cour (`TownField.YARD`), de son rayon, et part de son bord
	 * nord, cap à l'est. Il en fait le tour une fois, dans le sens des aiguilles d'une montre vu du ciel, et tourne autour de
	 * la place (`HAUL`) à rebours : son tour est un huit, sans boucle de plus, dont les deux tours s'annulent. Ce qu'il
	 * rapporte entre au hangar par la baie que laissent les vantaux repliés (`Racket.t.php`, `testUnloadCrossesTheBayClear()`).
	 */
	public function testTractorTurnsOnTheHangarRacket(): void {

		$result = $this->run('
			const round = value => Math.round(value * 100) / 100;
			const { points, radius } = TownVehicles.ROUTES.tractor;
			const [doorX, doorZ] = TownField.getHangarDoor(TownField.HANGARS);
			const [racketX, racketZ, reach] = TownField.YARD.squares[3];
			const [[restX, restZ]] = points;

			// Le nombre de tours sur soi d un trajet fermé, hors du virage qui le ferme, comptés à rebours du sens des aiguilles
			// d une montre vu du ciel : zéro pour un huit, dont les deux boucles tournent en sens contraires
			const windings = path => {
				let turned = 0;
				for(let index = 1; index < path.length - 1; index++) {
					const [[x0, z0], [x1, z1], [x2, z2]] = path.slice(index - 1, index + 2);
					turned += (Math.atan2(z2 - z1, x2 - x1) - Math.atan2(z1 - z0, x1 - x0) + 3 * Math.PI) % (2 * Math.PI) - Math.PI;
				}
				return Math.round(turned / (2 * Math.PI));
			};

			emit({
				center: [round(restX), round(restZ + radius)],
				racket: [round(doorX + racketX), round(doorZ + racketZ)],
				reach: round(reach - radius - TownRoads.ROUND),
				bourg: windings(points)
			});
		');

		$this->assertEquals($result['racket'] ?? NULL, $result['center'] ?? [], 'la boucle du tracteur est la raquette de la cour');
		$this->assertEquals(0, $result['reach'] ?? NULL, 'la raquette a le rayon de ses virages, élargi comme un rond');
		$this->assertEquals(0, $result['bourg'] ?? NULL, 'son tour fait un huit, sa boucle et la place, sans boucle de plus');

	}

	/**
	 * L'attelage du tracteur et la camionnette, qui roulent tous deux par la descente de la route du champ et le hangar du
	 * stock, ne se touchent jamais, sur un exercice où chacun sort tous les mois qu'il peut. L'attelage et le camion non plus, qui se retrouvent sur la place,
	 * le tracteur partant dès le début du mois, avant le camion. Leurs boites, celles de la paire commune, se mesurent par les
	 * coins et les milieux de leurs bords tous les vingtièmes de seconde.
	 */
	public function testTractorAndVanNeverTouch(): void {

		$result = $this->run('
			const rim = ([[west, , north], [east, , south]]) => [-1, 0, 1].flatMap(i => [-1, 0, 1].filter(j => i !== 0 || j !== 0).map(j => [(west + east) / 2 + i * (east - west) / 2, (north + south) / 2 + j * (south - north) / 2]));
			const toBox = ([u, w], [[west, , north], [east, , south]]) => {
				const outside = Math.hypot(Math.max(west - u, 0, u - east), Math.max(north - w, 0, w - south));
				return (outside > 0) ? outside : -Math.min(u - west, east - u, w - north, south - w);
			};
			// Un écart mesuré dans le repère d un modèle se rend en mètres à son échelle
			const into = ([x, z, yaw], [pointX, pointZ], scale) => {
				const [dx, dz] = [(pointX - x) / scale, (pointZ - z) / scale];
				return [dx * Math.cos(yaw) - dz * Math.sin(yaw), dx * Math.sin(yaw) + dz * Math.cos(yaw)];
			};
			const out = ([x, z, yaw], [u, w], scale) => [x + (u * Math.cos(yaw) + w * Math.sin(yaw)) * scale, z + (w * Math.cos(yaw) - u * Math.sin(yaw)) * scale];
			const gap = (poseA, slugA, poseB, slugB) => {
				const [[boxA, scaleA], [boxB, scaleB]] = [slugA, slugB].map(slug => [models[slug].box, TownVehicles.SCALES[slug]]);
				return Math.min(
					...rim(boxA).map(point => toBox(into(poseB, out(poseA, point, scaleA), scaleB), boxB) * scaleB),
					...rim(boxB).map(point => toBox(into(poseA, out(poseB, point, scaleB), scaleA), boxA) * scaleA)
				);
			};

			const models = common.index.models;
			const months = 12;
			const year = { monthLength: TownScene.MONTH, months, coin: 100 };
			const nothing = Array(months).fill(0);
			const amounts = Array(months).fill(8000);
			const paid = new TownPurchases([{ account: "60100000", label: "", family: "plants", in: nothing, out: Array(months).fill(900) }], year);
			const selling = new TownSales(Object.fromEntries(["plants", "products"].map(set => [set, { total: amounts, top: [{ name: "Tomate", fqn: "tomate", months: amounts }], others: { count: 0, months: nothing }, none: nothing }])), year);

			const measure = () => {
				const harvest = new TownHarvest([.5, 4.5, 8.5].map(month => month * TownScene.MONTH), selling, TownScene.MONTH);
				const { tractor, van, truck } = TownVehicles.plan(paid, selling, months, TownScene.MONTH, true, [], true, harvest, false, nothing.map((_, month) => "2026-" + String(month + 1).padStart(2, "0")));
				let [nearest, nearestTruck] = [Infinity, Infinity];
				for(let time = 0; time < months * TownScene.MONTH; time += .05) {
					const [body, towed] = TownVehicles.placeAt(tractor, time);
					const [vanPose] = TownVehicles.placeAt(van, time);
					const [truckPose] = TownVehicles.placeAt(truck, time);
					nearest = Math.min(nearest, gap(body, "tracteur", vanPose, "utilitaire"), gap(towed, "remorque", vanPose, "utilitaire"));
					nearestTruck = Math.min(nearestTruck, gap(body, "tracteur", truckPose, "camion"), gap(towed, "remorque", truckPose, "camion"));
				}
				return { nearest: Math.round(nearest * 100) / 100, truck: Math.round(nearestTruck * 100) / 100, trips: tractor.trips.length, departures: van.departures.length };
			};

			emit(measure());
		');

		$this->assertTrue(($result['trips'] ?? 0) > 0 and ($result['departures'] ?? 0) > 0, 'le tracteur et la camionnette sortent ('.json_encode($result).')');
		$this->assertTrue(($result['nearest'] ?? -INF) > 0, 'l\'attelage et la camionnette ne se touchent pas ('.($result['nearest'] ?? '?').' m au plus près)');
		$this->assertTrue(($result['truck'] ?? -INF) > 0, 'ni l\'attelage et le camion, le tracteur partant avant lui ('.($result['truck'] ?? '?').' m au plus près)');

	}

	/**
	 * La remorque est ce que tire le tracteur, que la scène rend cliquable quand l'exercice livre un équipement : avec un
	 * plan comme sans, le second groupe du tracteur ; sans plan, rien quand l'exercice ne livre aucun équipement, le tracteur
	 * de la ferme roulant seul ; sans parcelle tracée, rien, faute de tracteur.
	 */
	public function testTrailerIsWhatTheTractorTows(): void {

		$trailers = $this->run('
			const equipment = [{ month: 2, label: "Matériel de transport", value: 8000, equipment: true }];
			// Un groupe monté dans la scène, celui qui suit le tracteur
			const read = vehicles => ({ tractors: vehicles.getTargets().length, trailers: vehicles.getTrailer().map(group => vehicles.root.children.includes(group) && group === vehicles.groups.tractor[1]) });

			emit({
				planned: read(mount(plan(true, equipment))),
				drawn: read(mount(plan(true, equipment, false))),
				bare: read(mount(plan(true, [], false))),
				untraced: read(mount(plan(true, equipment, false, undefined, false)))
			});
		');

		$this->assertEquals(['tractors' => 1, 'trailers' => [TRUE]], $trailers['planned'], 'avec un plan, la remorque attelée au tracteur');
		$this->assertEquals(['tractors' => 1, 'trailers' => [TRUE]], $trailers['drawn'], 'sans plan, la remorque du mois de la livraison');
		$this->assertEquals(['tractors' => 1, 'trailers' => []], $trailers['bare'], 'sans équipement, le tracteur de la ferme ne tire rien');
		$this->assertEquals(['tractors' => 0, 'trailers' => []], $trailers['untraced'], 'sans parcelle tracée, ni tracteur ni remorque');

	}

	/**
	 * Aucun véhicule ne tourne à l'arrêt (FLX-06) : au départ de chaque course, son cap est celui où il s'était arrêté, au
	 * bout de la traite d'avant, y compris au raccord d'un trajet fermé, la fin d'un tour et le départ du suivant. La
	 * maquette braque sur ses trois premiers mètres un écart de moins de 0,6 rad (`BRAQUAGE`) : les trajets du bourg n'en
	 * ont aucun, leurs deux bouts étant tirés au cap de l'arrêt.
	 */
	public function testNoVehicleTurnsStanding(): void {

		$turns = $this->run('
			const turn = ({ path, trips }) => trips
				.filter((trip, index) => index > 0 && trip.run.start === trip.start)
				.map(trip => { const gap = TownVehicles.placeAt({ path, trips }, trip.start + 1e-3)[0][2] - TownVehicles.placeAt({ path, trips }, trip.start - 1e-3)[0][2]; return Math.abs(Math.atan2(Math.sin(gap), Math.cos(gap))); });
			const planned = plan();
			const vehicles = { truck: planned.truck, tractor: planned.tractor, van: cycle(8, [0, 1, 2, 3, 4, 5, 6, 7]).van, farm: plan(true, [], false).tractor };

			emit(Object.fromEntries(Object.entries(vehicles).map(([key, vehicle]) => { const turns = turn(vehicle); return [key, [turns.length, Math.max(0, ...turns)]]; })));
		');

		foreach($turns as $key => [$departures, $most]) {
			$this->assertTrue($departures > 0 and $most < 0.01, $key.' : à ses '.$departures.' départs, son cap tourne de '.round($most, 4).' rad au plus en 2 ms');
		}

	}

	/**
	 * L'allure ne déplace rien de ce que d'autres lisent : chaque passage du camion et du tracteur garde le départ et la
	 * fin que lui donne `TownMotion.plan()`, et chaque traite du camion son attente. Le tour du camion étant fermé, son
	 * aller, son demi-tour sur la place, son retour et sa marche arrière jusqu'au rideau font un seul passage, et les raccords entre eux se placent à
	 * l'allure.
	 */
	public function testDriveKeepsTheTimesOfThePlan(): void {

		$times = $this->run('
			const raw = [];
			const drive = TownMotion.drive;

			TownMotion.drive = trips => {
				raw.push(trips);
				return drive(trips);
			};

			const planned = plan();
			TownMotion.drive = drive;

			const [truck, tractor] = raw;
			// Le départ et la fin de chaque passage de `count` traites
			const ends = (trips, count) => trips.filter((_, index) => index % count === 0).map((trip, index) => [trip.start, trips[index * count + count - 1].start + trips[index * count + count - 1].duration]);
			const shift = (raw, driven, count) => Math.max(...ends(raw, count).flatMap((pair, index) => pair.map((time, side) => Math.abs(time - ends(driven, count)[index][side]))));

			emit({
				truck: Math.max(shift(truck, planned.truck.trips, 4), ...truck.map((trip, index) => Math.abs(trip.wait - planned.truck.trips[index].wait))),
				tractor: shift(tractor, planned.tractor.trips, 2),
				counts: [truck.length, planned.truck.trips.length, tractor.length, planned.tractor.trips.length]
			});
		');

		$this->assertEquals([16, 16, 2, 2], $times['counts'], 'autant de traites avant et après, quatre par mois pour le camion, deux le seul mois où sort le tracteur');
		$this->assertTrue($times['truck'] < 1e-9, 'chaque passage du camion garde ses bornes, et chaque traite son attente');
		$this->assertTrue($times['tractor'] < 1e-9, 'chaque passage du tracteur garde son départ et sa fin');

	}

	/**
	 * `TownMotion.drive()` seul, sur un passage de deux courses inégales séparées d'une attente : la même croisière dans
	 * les deux, la même rampe en secondes à chaque bout, la plus courte donnant sa part `RAMP`, et le passage garde ses
	 * bornes et son attente.
	 */
	public function testDriveSharesOnePacePerPassage(): void {

		$pace = $this->run('
			const driven = TownMotion.drive([
				{ start: 0, duration: 2, from: 0, to: 10, wait: 0, pace: 1 },
				{ start: 3, duration: 4, from: 10, to: 40, wait: 1, pace: 1 }
			]);

			const read = trip => {

				const speeds = Array.from({ length: Math.round(trip.duration * 1000) + 1 }, (_, step) => trip.start + step / 1000).map(time => [time, (TownMotion.driveAt(driven, time + .0005) - TownMotion.driveAt(driven, time - .0005)) / .001]);
				const cruise = Math.max(...speeds.map(([, speed]) => speed));
				const cruising = speeds.filter(([, speed]) => speed >= cruise * .999);

				return { cruise, ramps: [cruising[0][0] - trip.start, trip.start + trip.duration - cruising.at(-1)[0]] };

			};

			emit({ runs: driven.map(read), bounds: [driven[0].start, driven[0].start + driven[0].duration, driven[1].start - driven[1].wait, driven[1].start, driven[1].start + driven[1].duration] });
		');

		[$short, $long] = $pace['runs'];

		$this->assertTrue(abs($short['cruise'] - $long['cruise']) < 0.01, 'les deux courses tiennent la même croisière ('.round($short['cruise'], 2).' et '.round($long['cruise'], 2).' m/s)');

		foreach([...$short['ramps'], ...$long['ramps']] as $ramp) {
			$this->assertTrue(abs($ramp - 0.5) < 0.01, 'chaque rampe dure le quart de la plus courte course, 0,5 s ('.round($ramp, 3).' s)');
		}

		$this->assertEquals([0.0, 1.75, 1.75, 2.75, 7.0], array_map(fn($time) => round($time, 6), $pace['bounds']), 'le passage part et finit à ses heures, la course courte rendue plus vite et l\'attente entière');

	}

	/**
	 * Deux traites qui s'enchainent sans attente ne font une seule course que dans le même sens : un demi-tour s'arrête
	 * au raccord. Et une traite finie rend son arrivée exacte, même quand les longueurs de sa course ne s'y somment
	 * qu'aux arrondis près (0,2 + 0,7).
	 */
	public function testDriveStopsToTurnBackAndEndsOnItsArrival(): void {

		$drive = $this->run('
			const speedAt = (driven, time) => (TownMotion.driveAt(driven, time + .0005) - TownMotion.driveAt(driven, time - .0005)) / .001;

			const back = TownMotion.drive([
				{ start: 0, duration: 2, from: 0, to: 10, wait: 0, pace: 1 },
				{ start: 2, duration: 2, from: 10, to: 0, wait: 0, pace: 1 }
			]);

			const chained = TownMotion.drive([
				{ start: 0, duration: 1, from: 0, to: .2, wait: 0, pace: 1 },
				{ start: 1, duration: 1, from: .2, to: .9, wait: 0, pace: 1 }
			]);

			emit({
				turn: Math.abs(speedAt(back, 1.99)),
				cruise: Math.abs(speedAt(back, 1)),
				arrivals: [0, 1].map(after => TownMotion.driveAt(chained, chained[1].start + chained[1].duration + after) === .9)
			});
		');

		$this->assertTrue($drive['turn'] < 0.05 and $drive['cruise'] > 1, 'au demi-tour, le véhicule s\'arrête (vitesse '.round($drive['turn'], 4).' m/s juste avant le raccord, '.round($drive['cruise'], 2).' en route)');
		$this->assertEquals([TRUE, TRUE], $drive['arrivals'], 'la course finie rend exactement son arrivée, à l\'instant où elle finit et après');

	}

	/**
	 * La caisse ne penche que dans un virage, vers son dehors, et jamais dans une ligne droite, même quand le cap y
	 * franchit π : lu sur le roulis rendu du tracteur, tout au long de l'exercice.
	 */
	public function testBodyRollsOnlyInTurnsAndOutward(): void {

		$roll = $this->run('
			const vehicles = mount(plan());
			const vehicle = vehicles.vehicles.tractor;
			const [tractor] = vehicles.groups.tractor;
			const top = new THREE.Vector3();

			let straight = 0;
			let inward = 0;
			let turning = 0;

			for(let time = 0; time < treasury.months * treasury.monthLength; time += .05) {

				vehicles.update(time);

				const distance = TownMotion.driveAt(vehicle.trips, time);
				const yaw = vehicle.path.at(distance + 1)[2] - vehicle.path.at(distance - 1)[2];
				const turn = Math.atan2(Math.sin(yaw), Math.cos(yaw));

				if(Math.abs(turn) < 1e-6) {
					straight = Math.max(straight, Math.abs(tractor.rotation.x));
					continue;
				}

				if(Math.abs(tractor.rotation.x) < 1e-3) {
					continue;
				}

				// Le haut de la caisse, rapporté au plan du tracteur : il penche vers le dehors du virage, à droite quand le cap
				// tourne à gauche
				tractor.updateMatrixWorld(true);
				const [x, z, heading] = TownVehicles.placeAt(vehicle, time)[0];
				tractor.localToWorld(top.set(0, 2, 0));
				const side = (top.x - x) * Math.sin(heading) + (top.z - z) * Math.cos(heading);
				const forward = Math.sign((TownMotion.driveAt(vehicle.trips, time + .05) - TownMotion.driveAt(vehicle.trips, time - .05)));

				turning++;

				if(Math.sign(side) !== Math.sign(turn * forward)) {
					inward++;
				}

			}

			emit({ straight, inward, turning });
		');

		$this->assertTrue($roll['straight'] < 1e-9, 'aucun roulis dans une ligne droite ('.$roll['straight'].' rad au plus)');
		$this->assertTrue($roll['turning'] > 0, 'le tracteur penche dans ses virages');
		$this->assertEquals(0, $roll['inward'], 'toujours vers le dehors du virage');

	}

	/**
	 * Quand la caisse tangue et roule, elle bascule sur le bord de sa boite qui reste au sol : aucun coin du dessous d'un
	 * véhicule, ni de l'arrière de ce qu'il tire, ne passe sous la route de plus de 2 cm, toutes les 0,05 s de l'exercice.
	 * L'avant de ce qu'il tire est tenu par l'attelage, à la hauteur de celui du tracteur (`testTrailerDrawbarStaysOnTheHitch`),
	 * et non par la route : quand l'attelage du tracteur est plus bas que le timon à plat, le coin avant du bas de la boite,
	 * où le modèle n'a aucune géométrie, descend d'autant. La béquille de la remorque, sous le timon, descend avec lui et
	 * se lit à part (`testTrailerStandStaysNearTheRoad`).
	 */
	public function testBodyNeverSinksUnderTheRoad(): void {

		$depth = $this->run('
			const vehicles = mount(plan());
			const corner = new THREE.Vector3();
			const depth = {};

			for(let time = 0; time < treasury.months * treasury.monthLength; time += .05) {

				vehicles.update(time);

				for(const [key, groups] of Object.entries(vehicles.groups)) {

					groups.forEach((group, index) => {

						const [[west, bottom, north], [east, , south]] = common.index.models[TownVehicles.ROUTES[key].models[index]].box;
						group.updateMatrixWorld(true);

						for(const [x, z] of (index === 0) ? [[west, north], [west, south], [east, north], [east, south]] : [[west, north], [west, south]]) {
							group.localToWorld(corner.set(x, bottom, z));
							depth[key] = Math.max(depth[key] ?? 0, TownRoads.HEIGHT - corner.y);
						}

					});

				}

			}

			emit(depth);
		');

		foreach($depth as $key => $value) {
			$this->assertTrue($value < 0.02, $key.' : aucun coin sous la route de plus de 2 cm ('.round($value * 100, 1).' cm au plus)');
		}

	}

	/**
	 * La béquille de la remorque, le seul appui du modèle au sol devant son essieu (`remorque.reference.md`), lue sur ses
	 * sommets toutes les 0,05 s de l'exercice : elle ne passe pas sous la route de plus de 7 cm. À la taille de la
	 * maquette, la remorque baisse le nez jusqu'à l'attelage du tracteur, plus bas que son timon à plat, et le modèle de
	 * la paire commune, dételé, ne relève pas sa béquille : elle entre sous la route d'autant, ce que la caméra, qui
	 * regarde le bourg de haut, ne montre pas. Le plafond tient ce que l'attelage en fait, pas davantage.
	 */
	public function testTrailerStandStaysNearTheRoad(): void {

		$stand = $this->run('
			const vehicles = mount(plan());
			const [, trailer] = vehicles.groups.tractor;
			const point = new THREE.Vector3();

			// Les sommets du pied de la béquille, dans le repère du modèle : au sol, devant l essieu, qui est en arrière du milieu
			const feet = [];
			trailer.traverse(mesh => {
				if(mesh.isMesh === true) {
					const position = mesh.geometry.attributes.position;
					for(let index = 0; index < position.count; index++) {
						if(position.getY(index) < .1 && position.getX(index) > 0) {
							feet.push([mesh, index]);
						}
					}
				}
			});

			let depth = -Infinity;
			for(let time = 0; time < treasury.months * treasury.monthLength; time += .05) {
				vehicles.update(time);
				trailer.updateMatrixWorld(true);
				for(const [mesh, index] of feet) {
					point.fromBufferAttribute(mesh.geometry.attributes.position, index).applyMatrix4(mesh.matrixWorld);
					depth = Math.max(depth, TownRoads.HEIGHT - point.y);
				}
			}

			emit({ feet: feet.length, depth });
		');

		$this->assertTrue($stand['feet'] > 0, 'la béquille se trouve parmi les sommets de la remorque ('.$stand['feet'].')');
		$this->assertTrue($stand['depth'] <= 0.07, 'la béquille ne passe pas sous la route de plus de 7 cm ('.round($stand['depth'] * 100, 1).' cm au plus)');

	}

	/**
	 * La remorque reste attelée : le bout de son timon reste à l'arrière du tracteur comme quand les deux sont à plat, à
	 * 3 cm près, la caisse du tracteur tanguant et roulant, lu sur les matrices des deux groupes rendus. Les deux modèles
	 * ne se rendent pas à la même échelle : à plat, l'attelage du tracteur n'est pas à la hauteur du bout du timon, que la
	 * remorque incline jusqu'à lui. L'écart à plat se prend donc à la même hauteur.
	 */
	public function testTrailerDrawbarStaysOnTheHitch(): void {

		$hitch = $this->run('
			const vehicles = mount(plan());
			const vehicle = vehicles.vehicles.tractor;
			const [tractor, trailer] = vehicles.groups.tractor;
			const [[[back]], [, [front]]] = TownVehicles.ROUTES.tractor.models.map(slug => common.index.models[slug].box);

			const flat = [new THREE.Object3D(), new THREE.Object3D()];
			const point = (group, x) => {
				group.updateMatrixWorld(true);
				return group.localToWorld(new THREE.Vector3(x, TownVehicles.HITCH_HEIGHT, 0));
			};

			let gap = 0;

			for(let time = 0; time < treasury.months * treasury.monthLength; time += .05) {

				vehicles.update(time);

				TownVehicles.placeAt(vehicle, time).forEach(([x, z, yaw], index) => {
					flat[index].position.set(x, TownRoads.HEIGHT, z);
					flat[index].rotation.set(0, yaw, 0);
					flat[index].scale.setScalar(TownVehicles.SCALES[vehicle.models[index]]);
				});

				const rendered = point(trailer, front).sub(point(tractor, back));
				const reference = point(flat[1], front).sub(point(flat[0], back)).setY(0);

				gap = Math.max(gap, rendered.distanceTo(reference));

			}

			emit(gap);
		');

		$this->assertTrue($hitch[0] < 0.03, 'le timon reste à l\'arrière du tracteur à 3 cm près ('.round($hitch[0] * 100, 1).' cm au plus)');

	}

	/**
	 * Le hayon du camion se relève dès que le magasinier a soulevé la palette (`TownPeople.bear()`), et non au départ du
	 * camion : ouvert quand il la prend, fermé `open` secondes après, alors que le camion attend encore sur la place. Sans
	 * palette à prendre, il reste ouvert toute l'attente.
	 */
	public function testGateRisesOnceThePalletIsTaken(): void {

		$gate = $this->run('
			const vehicles = plan();
			const { truck } = vehicles;
			const [{ lift, entry }] = vehicles.tractor.bearer.hauls;
			const taken = lift + TownPeople.PALLET_LIFT;
			const stop = truck.trips.find(({ start, wait }) => wait > 0 && start - wait <= lift && start > lift);
			const bare = { ...truck, shuts: [] };

			emit({
				lifting: TownVehicles.getOpening(truck, lift),
				shut: TownVehicles.getOpening(truck, taken + truck.open + .01),
				waiting: stop.start - (taken + truck.open),
				bare: TownVehicles.getOpening(bare, taken + truck.open + .01),
				ready: entry.ready < lift
			});
		');

		$this->assertEquals(1, $gate['lifting'], 'le hayon est ouvert quand le magasinier soulève la palette');
		$this->assertEquals(0, $gate['shut'], 'il est relevé une fois qu\'il l\'a prise');
		$this->assertTrue($gate['waiting'] > 0, 'avant que le camion reparte, '.round($gate['waiting'], 2).' s plus tard');
		$this->assertEquals(1, $gate['bare'], 'sans palette prise, il reste ouvert toute l\'attente');
		$this->assertTrue($gate['ready'], 'la palette est au bout du hayon avant qu\'il la prenne');

	}

	/**
	 * La palette avance sur le seuil de la caisse du camion, qui rebondit encore à l'arrêt : à moins d'un millimètre de la
	 * hauteur de l'ancre `chargement` prise dans la caisse rendue, d'un bout à l'autre de son avancée sur le hayon.
	 */
	public function testPalletRidesOnTheGateSill(): void {

		$sill = $this->run('
			const vehicles = mount(plan());
			const { hauls } = vehicles.vehicles.tractor.bearer;
			const { open } = vehicles.vehicles.truck;
			const [group] = vehicles.groups.truck;
			const [x, y] = common.index.models.camion.anchors.chargement;
			const [inside, outside] = TownVehicles.PALLET_GATE;

			let gap = 0;
			let read = 0;

			for(const { entry, lift, put } of hauls) {

				for(let time = entry.slide; time < entry.ready; time += .01) {

					const [stage, along] = TownVehicles.getLoad(entry, { lift, put }, time, open);

					vehicles.update(time);
					group.updateMatrixWorld(true);

					const sill = group.localToWorld(new THREE.Vector3(x + inside + (outside - inside) * along, y, 0));

					gap = Math.max(gap, (stage === "gate") ? Math.abs(vehicles.pallet.position.y - sill.y) : 1);
					read++;

				}

			}

			emit({ gap, read });
		');

		$this->assertTrue($sill['read'] > 0, 'la palette avance sur le hayon pendant l\'exercice');
		$this->assertTrue($sill['gap'] < 0.001, 'elle suit le seuil de la caisse à un millimètre près ('.round($sill['gap'] * 1000, 1).' mm au plus)');

	}

	/**
	 * Le tracteur et sa remorque passent à côté du cochon grandi que contournent les pièces (`TownCoins.getWay()`), les
	 * deux boites de `placeAt()` prises à leurs coins et au milieu de leurs bords, chaque millième de mois. Le mutant fait
	 * le demi-tour 1,5 m plus au sud, à z 16 : la remorque y entre.
	 */
	public function testTractorKeepsClearOfTheGrownPig(): void {

		$gaps = $this->run('
			const [[minX, , minZ], [maxX, , maxZ]] = baked.tresorerie.box;
			const [part, meters] = TownCoins.PIG_GROWN;
			const grow = half => half * TownScene.PIG_FULL * (1 + part) + meters;
			const [halfX, halfZ] = [grow((maxX - minX) / 2), grow((maxZ - minZ) / 2)];
			const [cos, sin] = [Math.cos(TownScene.PIG_TURN), Math.sin(TownScene.PIG_TURN)];
			const [middleX, middleZ] = [(minX + maxX) / 2 * TownScene.PIG_FULL, (minZ + maxZ) / 2 * TownScene.PIG_FULL];
			const [centerX, centerZ] = [middleX * cos + middleZ * sin, middleZ * cos - middleX * sin];

			const pigGap = ([x, z]) => {
				const [along, across] = [(x - centerX) * cos - (z - centerZ) * sin, (x - centerX) * sin + (z - centerZ) * cos];
				const [outX, outZ] = [Math.abs(along) - halfX, Math.abs(across) - halfZ];
				return (outX > 0 || outZ > 0) ? Math.hypot(Math.max(outX, 0), Math.max(outZ, 0)) : Math.max(outX, outZ);
			};

			const corners = (slug, [x, z, yaw]) => {
				const [[west, , north], [east, , south]] = common.index.models[slug].box;
				const scale = TownVehicles.SCALES[slug];
				return [west, (west + east) / 2, east].flatMap(along => [north, 0, south].map(across => [x + (along * Math.cos(yaw) + across * Math.sin(yaw)) * scale, z + (across * Math.cos(yaw) - along * Math.sin(yaw)) * scale]));
			};

			const nearest = () => {
				const tractor = plan().tractor;
				const [first] = tractor.trips;
				let gap = Infinity;
				for(let time = Math.floor(first.start / treasury.monthLength) * treasury.monthLength; time < (Math.floor(first.start / treasury.monthLength) + 1) * treasury.monthLength; time += treasury.monthLength / 1000) {
					TownVehicles.placeAt(tractor, time).forEach((place, index) => corners(TownVehicles.ROUTES.tractor.models[index], place).forEach(point => gap = Math.min(gap, pigGap(point))));
				}
				return gap;
			};

			const tour = TownVehicles.ROUTES.tractor.points;
			const kept = nearest();
			TownVehicles.ROUTES.tractor.points = tour.map(([x, z]) => [x, (z === 17.5) ? 16 : z]);
			const mutant = nearest();
			TownVehicles.ROUTES.tractor.points = tour;

			emit({ kept, mutant });
		');

		$this->assertTrue($gaps['kept'] > 0.3, 'l\'attelage passe à '.round($gaps['kept'], 2).' m du cochon grandi');
		$this->assertTrue($gaps['mutant'] < 0, 'avec le demi-tour à z 16, la remorque entre de '.round(-$gaps['mutant'], 2).' m dans le cochon grandi');

	}

	/**
	 * Le tour du camion (POS-30, `allerRetour()` de la maquette) : fermé, chaque traite dans le sens du trajet. Il roule
	 * devant lui d'un bout à l'autre, sauf sur la marche arrière de son demi-tour de la place, qu'il fait à l'allure
	 * `REVERSING` de sa croisière et au bout de laquelle il s'arrête, avant de repartir en avant à sa croisière, et sur
	 * celle qui le gare au rideau du dépôt, à l'allure `DOCKING`. Au point de passage de l'axe, sur le sentier des
	 * fournisseurs, l'aller et le retour passent à 2,7 m au moins l'un de l'autre, l'écart de la maquette.
	 */
	public function testTruckTurnsAroundOnThePlaza(): void {

		$loop = $this->run('
			const { truck } = plan();
			const { points, far } = TownVehicles.ROUTES.truck;

			// Par traite, le plus bas et le plus haut de l\'alignement du cap sur le sens de la marche, et sa vitesse la plus
			// haute
			const read = ({ start, duration }) => {

				let [aligned, opposed, fastest] = [1, -1, 0];

				for(let time = start + .01; time < start + duration - .01; time += .01) {

					const [[x1, z1], [x2, z2]] = [time - .005, time + .005].map(moment => TownVehicles.placeAt(truck, moment)[0]);
					const [, , yaw] = TownVehicles.placeAt(truck, time)[0];
					const length = Math.hypot(x2 - x1, z2 - z1);

					if(length > 1e-6) {
						const along = ((x2 - x1) * Math.cos(yaw) - (z2 - z1) * Math.sin(yaw)) / length;
						aligned = Math.min(aligned, along);
						opposed = Math.max(opposed, along);
					}

					fastest = Math.max(fastest, length / .01);

				}

				return [aligned, opposed, fastest];

			};

			const [out, backing, back] = truck.trips.slice(0, 3).map(read);
			const turned = truck.trips[1].start + truck.trips[1].duration;
			const [[x1, z1], [x2, z2]] = [turned - .005, turned + .005].map(moment => TownVehicles.placeAt(truck, moment)[0]);

			const reversing = truck.trips.filter(trip => TownVehicles.isReversing(trip));
			const driving = truck.trips.filter(trip => TownVehicles.isReversing(trip) === false).map(read);

			// Le point de chaque voie le plus proche du point de passage de l\'axe, sur l\'aller puis sur le retour
			const stop = truck.path.getDistance(far);
			const nearest = (from, to) => {

				let best = [Infinity, 0, 0];

				for(let distance = from; distance <= to; distance += .05) {
					const [x, z] = truck.path.at(distance);
					const gap = Math.hypot(x + 30, z + 14.85);
					best = (gap < best[0]) ? [gap, x, z] : best;
				}

				return best;

			};

			const near = [nearest(0, stop), nearest(stop, truck.path.length)];

			emit({
				closed: Math.hypot(points[0][0] - points.at(-1)[0], points[0][1] - points.at(-1)[1]),
				onward: truck.trips.every(({ from, to }) => to > from),
				forward: Math.min(...driving.map(([aligned]) => aligned)),
				backward: Math.max(...reversing.map(read).map(([, opposed]) => opposed)),
				reversals: [TownVehicles.REVERSING, TownVehicles.DOCKING].map(pace => reversing.filter(trip => trip.pace === pace).length),
				pace: backing[2] / Math.min(out[2], back[2]) - TownVehicles.REVERSING,
				halt: Math.hypot(x2 - x1, z2 - z1) / .01,
				lanes: Math.hypot(near[0][1] - near[1][1], near[0][2] - near[1][2]),
				axis: [near[0][0], near[1][0]]
			});
		');

		$this->assertTrue($loop['closed'] < 1e-9, 'le tour se ferme sur sa place de repos');
		$this->assertTrue($loop['onward'], 'chaque traite avance sur le trajet, aucune ne le remonte');
		$this->assertTrue($loop['forward'] > 0.99, 'hors de sa marche arrière, le camion roule devant lui ('.round($loop['forward'], 3).' au plus bas)');
		$this->assertEquals([4, 4], $loop['reversals'], 'deux marches arrière par sortie, sur la place puis jusqu\'au rideau du dépôt');
		$this->assertTrue($loop['backward'] < -0.99, 'sur sa marche arrière, il recule ('.round($loop['backward'], 3).' au plus haut)');
		$this->assertTrue(abs($loop['pace']) < 0.01, 'il y roule à l\'allure de sa marche arrière, en part de sa croisière ('.round($loop['pace'], 3).' d\'écart)');
		$this->assertTrue($loop['halt'] < 0.05, 'il s\'arrête au bout de sa marche arrière ('.round($loop['halt'], 4).' m/s)');
		$this->assertTrue($loop['lanes'] >= 2.7, 'l\'aller et le retour passent à 2,7 m au moins l\'un de l\'autre au point de passage de l\'axe, comme dans la maquette ('.round($loop['lanes'], 3).' m)');
		$this->assertTrue(max($loop['axis']) < 1.6, 'chacun à moins de 1,6 m de l\'axe ('.json_encode($loop['axis']).')');

	}

	/**
	 * Le camion attend au dépôt cap au sud, le cul contre le rideau, et s'arrête sur la place cap à l'ouest. Son tour tient sur la place
	 * (POS-30) : sur la boucle qui l'y amène comme sur la manœuvre qui l'en fait repartir, la marche arrière puis la boucle
	 * qui le remet en avant, aucun coin de sa caisse n'en sort. La caisse que contournent les pièces à l'arrêt
	 * (`TownVehicles.UNLOAD_BOX`) est celle du modèle, centrée sur lui, et la palette posée derrière lui
	 * (`TownVehicles.UNLOAD_PALLET`) celle de son ancre et du modèle de la palette.
	 */
	public function testTruckStopsAtTheWestEdgeOfThePlaza(): void {

		$stops = $this->run('
			const { truck } = plan();
			const [out] = truck.trips;
			const [[west, , north], [east, , south]] = common.index.models.camion.box;
			const [x, z, a, b] = TownScene.PLAZA;
			const [stop] = TownVehicles.placeAt(truck, out.start + out.duration + .5);
			const distance = truck.path.getDistance(TownVehicles.ROUTES.truck.far);

			// Ce dont le coin le plus avancé de la caisse sort du contour de la place, à une place du trajet, en part du
			// demi-axe : négatif tant qu elle est dedans
			const outside = ([placeX, placeZ, yaw]) => Math.max(...[[west, north], [west, south], [east, north], [east, south]].map(([along, across]) => {
				const cornerX = placeX + (Math.cos(yaw) * along + Math.sin(yaw) * across) * TownVehicles.SCALES.camion;
				const cornerZ = placeZ + (-Math.sin(yaw) * along + Math.cos(yaw) * across) * TownVehicles.SCALES.camion;
				return (Math.abs(cornerX - x) / a) ** TownScene.PLAZA_ROUNDNESS + (Math.abs(cornerZ - z) / b) ** TownScene.PLAZA_ROUNDNESS - 1;
			}));

			// Sa boucle sur la place, de l arrivée de l aller à la sortie du retour, prise tous les 10 cm : les places du trajet
			// à un tour de part et d autre de l arrêt qui sont au rayon des boucles du centre de la sienne, à sa droite ou à sa
			// gauche, celle que le trajet suit en arrivant
			const { radius } = TownVehicles.ROUTES.truck;
			const [stopX, stopZ, stopYaw] = stop;
			const centers = [1, -1].map(side => [stopX + side * Math.sin(stopYaw) * radius, stopZ + side * Math.cos(stopYaw) * radius]);
			const gap = ([pointX, pointZ], [centerX, centerZ]) => Math.abs(Math.hypot(pointX - centerX, pointZ - centerZ) - radius);
			const center = centers.find(center => gap(truck.path.at(distance - 1), center) < .05);
			const turning = Array.from({ length: Math.round(4 * Math.PI * radius * 10) + 1 }, (_, step) => truck.path.at(distance - 2 * Math.PI * radius + step / 10)).filter(place => gap(place, center) < .05);

			// La manœuvre, prise tous les 10 cm : de l arrêt au bout de la marche arrière, puis sur la boucle qui le remet en
			// avant, tant que le trajet la suit. La boucle de la marche arrière est le reflet par l arrêt de celle qui l amène,
			// et celle qui le remet en avant, le reflet de la marche arrière par son bout
			const [, turned] = truck.path.cusps;
			const [turnedX, turnedZ] = truck.path.at(turned);
			const forward = [2 * turnedX - 2 * stopX + center[0], 2 * turnedZ - 2 * stopZ + center[1]];
			const reversing = Array.from({ length: Math.round((turned - distance) * 10) + 1 }, (_, step) => truck.path.at(distance + step / 10));
			const leaving = [];

			for(let along = turned + 1; gap(truck.path.at(along), forward) < .05; along += .1) {
				leaving.push(truck.path.at(along));
			}

			emit({
				caps: [TownVehicles.placeAt(truck, 0)[0][2], stop[2]].map(yaw => [Math.cos(yaw), Math.sin(yaw)].map(value => Math.round(value * 100) / 100 + 0)),
				turning: turning.length,
				outside: Math.max(...turning.map(outside)),
				manoeuvre: [reversing.length, leaving.length],
				backing: Math.max(...[...reversing, ...leaving].map(outside)),
				box: [common.index.models.camion.box.map(([west, , north]) => [west, north]), TownVehicles.UNLOAD_BOX],
				pallet: [[common.index.models.camion.anchors.chargement[0], common.index.models.palette.box[1][2]], TownVehicles.UNLOAD_PALLET],
				half: [common.index.models.palette.box[1][0], TownVehicles.PALLET_HALF],
				haul: [["tracteur", "remorque"].map(model => { const [[back, , side], [front]] = common.index.models[model].box; return [back, front, -side]; }), Object.values(TownVehicles.HAUL_BOXES)]
			});
		');

		$this->assertEquals([[0, -1], [-1, 0]], $stops['caps'], 'au dépôt cap au sud, sur la place cap à l\'ouest');
		$this->assertTrue($stops['turning'] > 100, 'sa boucle de la place compte '.$stops['turning'].' places sur 10 cm');
		$this->assertTrue($stops['outside'] <= 0, 'sur sa boucle de la place, la caisse ne sort pas de la place ('.round($stops['outside'], 3).')');
		$this->assertTrue(min($stops['manoeuvre']) > 20, 'sa manœuvre compte '.implode(' puis ', $stops['manoeuvre']).' places sur 10 cm');
		$this->assertTrue($stops['backing'] <= 0, 'sur sa manœuvre, la caisse ne sort pas de la place ('.round($stops['backing'], 3).')');
		$this->assertEquals([[-$stops['box'][1][0], -$stops['box'][1][1]], $stops['box'][1]], $stops['box'][0], 'la caisse que contournent les pièces est celle du modèle du camion');
		$this->assertEquals($stops['pallet'][0], $stops['pallet'][1], 'la palette qu\'elles contournent derrière lui est à l\'ancre du modèle du camion, de la profondeur du modèle de la palette');
		$this->assertEquals($stops['half'][0], $stops['half'][1], 'la demi-longueur de la palette sur la remorque est celle du modèle de la palette');
		$this->assertEquals($stops['haul'][0], $stops['haul'][1], 'le tracteur et la remorque qu\'elles contournent au quai sont ceux de leurs modèles');

	}

	/**
	 * Le camion se gare le cul contre le rideau du dépôt (décidé le 2026-11-01) : à l'arrêt, l'arrière à 50 cm au plus de
	 * la barre basse du rideau baissé et sans la toucher, dans l'axe de la porte à 5 cm près. Il y recule tout droit, sans
	 * tourner ni glisser de côté, et à aucun instant de l'exercice sa caisse, de toute sa hauteur, n'entre dans le dépôt,
	 * son chambranle ou les palettes de sa cour, lus sur la géométrie du modèle à sa place dans le bourg.
	 */
	public function testTruckBacksUpToTheShutter(): void {

		$dock = $this->run('
			const { truck } = plan();
			const spot = TownScene.PLACES.suppliers;
			const [cos, sin] = [Math.cos(spot.turn), Math.sin(spot.turn)];
			const world = (x, y, z) => [spot.at[0] + spot.scale * (x * cos + z * sin), spot.scale * y, spot.at[1] + spot.scale * (-x * sin + z * cos)];

			// Les triangles du dépôt, pris chacun en 45 points, de ses sommets à son milieu : la barre du rideau, plus large que
			// le camion, n a aucun sommet au droit de sa caisse
			const samples = [];

			for(const { name = "corps", geometry } of build(spot.model).parts) {

				const array = geometry.attributes.position.array;

				for(let index = 0; index < array.length; index += 9) {

					const corners = [0, 1, 2].map(corner => world(...array.slice(index + 3 * corner, index + 3 * corner + 3)));

					for(let first = 0; first <= 8; first++) {
						for(let second = 0; second <= 8 - first; second++) {
							const weights = [first, second, 8 - first - second];
							samples.push([...[0, 1, 2].map(axis => corners.reduce((sum, corner, rank) => sum + corner[axis] * weights[rank], 0) / 8), name]);
						}
					}

				}

			}

			// Ce dont le point du dépôt le plus proche reste hors de la caisse du camion posé en `[x, z, cap]`, en mètres, et la
			// pièce qui le porte
			const [[west, , north], [east, top, south]] = common.index.models.camion.box.map(corner => corner.map(value => value * TownVehicles.SCALES.camion));
			const clearance = ([x, z, yaw]) => samples.reduce(([best, part], [pointX, pointY, pointZ, name]) => {
				const along = (pointX - x) * Math.cos(yaw) - (pointZ - z) * Math.sin(yaw);
				const across = (pointX - x) * Math.sin(yaw) + (pointZ - z) * Math.cos(yaw);
				const gap = Math.max(west - along, along - east, north - across, across - south, pointY - top);
				return (gap < best) ? [gap, name] : [best, part];
			}, [Infinity, null]);

			const [doorX] = world(...baked[spot.model].anchors.porte);
			const rest = TownVehicles.placeAt(truck, 0)[0];
			const docking = truck.trips.filter(trip => trip.pace === TownVehicles.DOCKING);

			let [drift, turn, backward] = [0, 0, -1];

			for(const { start, duration } of docking) {
				for(let time = start + .01; time < start + duration - .01; time += .01) {

					const [x, z, yaw] = TownVehicles.placeAt(truck, time)[0];
					const [[x1, z1], [x2, z2]] = [time - .005, time + .005].map(moment => TownVehicles.placeAt(truck, moment)[0]);
					const length = Math.hypot(x2 - x1, z2 - z1);

					drift = Math.max(drift, Math.abs(x - doorX));
					turn = Math.max(turn, Math.abs(yaw - rest[2]));
					backward = (length > 1e-6) ? Math.max(backward, ((x2 - x1) * Math.cos(yaw) - (z2 - z1) * Math.sin(yaw)) / length) : backward;

				}
			}

			let touching = Infinity;

			for(let time = 0; time < treasury.months * treasury.monthLength; time += .05) {
				touching = Math.min(touching, clearance(TownVehicles.placeAt(truck, time)[0])[0]);
			}

			emit({ rest: clearance(rest), axis: Math.abs(rest[0] - doorX), docking: docking.length, drift, turn, backward, touching });
		');

		$this->assertEquals('rideau', $dock['rest'][1] ?? NULL, 'garé, le camion a le rideau pour plus proche voisin du dépôt');
		$this->assertTrue(($dock['rest'][0] ?? 0) > 0 and $dock['rest'][0] <= .5, 'son arrière s\'arrête à '.round($dock['rest'][0] ?? INF, 3).' m de la barre basse du rideau, 50 cm au plus, sans la toucher');
		$this->assertTrue(($dock['axis'] ?? INF) <= .05, 'dans l\'axe de la porte, à '.round($dock['axis'] ?? INF, 3).' m près');
		$this->assertEquals(4, $dock['docking'] ?? 0, 'il y recule une fois par sortie');
		$this->assertTrue(($dock['drift'] ?? INF) <= .05 and ($dock['turn'] ?? INF) < 1e-3, 'tout droit : il s\'écarte de l\'axe de '.round($dock['drift'] ?? INF, 3).' m et tourne de '.round($dock['turn'] ?? INF, 4).' rad au plus');
		$this->assertTrue(($dock['backward'] ?? 0) < -.99, 'en marche arrière ('.round($dock['backward'] ?? 0, 3).' au plus haut)');
		$this->assertTrue(($dock['touching'] ?? 0) > 0, 'de tout l\'exercice, sa caisse n\'entre jamais dans le dépôt, elle en reste à '.round($dock['touching'] ?? 0, 3).' m au plus près');

	}

	/**
	 * Le calendrier du camion qui se gare au rideau (décidé le 2026-11-01) : il arrive sur la place à 5,19 s du mois, comme
	 * de la rue du nord, en repart au moins 0,15 s après que le tracteur a quitté le quai, roule à 29 m/s au plus, et se
	 * repose au rideau 2,5 s au moins entre la fin de sa marche arrière et sa sortie suivante, sans bouger.
	 */
	public function testTruckRestsAtTheShutterBetweenItsRounds(): void {

		$calendar = $this->run('
			const { truck, tractor } = plan();
			const length = treasury.monthLength;
			const departures = truck.trips.filter(trip => TownVehicles.isDeparture(trip));
			const docked = truck.trips.filter(trip => trip.pace === TownVehicles.DOCKING);
			const rest = TownVehicles.placeAt(truck, 0)[0];

			// Chaque repos, de la fin d une marche arrière au rideau à la sortie suivante : sa durée, et ce dont le camion
			// s écarte de sa place de repos ou bouge pendant ce temps
			const rests = docked.slice(0, -1).map(({ start, duration }, rank) => {

				const [from, to] = [start + duration, departures[rank + 1].start];
				const speeds = getSpeeds(truck, from + .01, to - .01);
				const [x, z] = TownVehicles.placeAt(truck, (from + to) / 2)[0];

				return [to - from, Math.hypot(x - rest[0], z - rest[1]), Math.max(...speeds.map(([, speed]) => speed))];

			});

			const quay = tractor.trips.filter(trip => trip.wait > 0).map(({ start }) => [start, truck.trips.find(trip => trip.pace === TownVehicles.REVERSING && Math.floor(trip.start / length) === Math.floor(start / length)).start]);

			emit({
				rests,
				arrivals: departures.map(({ start, duration }) => (start + duration) % length),
				quay: quay.map(([tractorLeaves, truckLeaves]) => truckLeaves - tractorLeaves),
				fastest: Math.max(...getSpeeds(truck, 0, length).map(([, speed]) => speed))
			});
		');

		$this->assertEquals(3, count($calendar['rests'] ?? []), 'un repos au rideau entre deux sorties');

		foreach($calendar['rests'] ?? [] as [$duration, $gap, $speed]) {
			$this->assertTrue($duration >= 2.5 and $gap < .01 and $speed < 1e-6, 'il s\'y repose '.round($duration, 2).' s, à '.round($gap, 3).' m de sa place, à '.$speed.' m/s au plus');
		}

		foreach($calendar['arrivals'] ?? [] as $arrival) {
			$this->assertTrue(abs($arrival - 5.19) < .02, 'il arrive sur la place à '.round($arrival, 3).' s du mois');
		}

		$this->assertEquals(1, count($calendar['quay'] ?? []), 'le tracteur vient une fois au quai');

		foreach($calendar['quay'] ?? [] as $gap) {
			$this->assertTrue($gap >= .15, 'le camion repart de la place '.round($gap, 3).' s après que le tracteur a quitté le quai');
		}

		$this->assertTrue(($calendar['fastest'] ?? INF) <= 29, 'il roule à '.round($calendar['fastest'] ?? INF, 2).' m/s au plus');

	}

	/**
	 * Au dépôt, le gardien charge la palette que le camion livrera le mois suivant (`TownPeople.stock()`) : il attend à
	 * son poste, dans la baie, toute la marche arrière du camion, et ne bouge qu'à son arrêt complet. Le hayon s'abat
	 * alors dans la baie ; le gardien y pose la palette prise sur la pile, puis elle glisse dans la caisse et le hayon se
	 * relève, avant la fin du mois et donc avant que le camion reparte, les portes arrière restant fermées faute d'en
	 * avoir. La palette du premier mois est chargée avant l'exercice. Tous les 2 centièmes de seconde, le pied du gardien
	 * reste dans la baie, à 40 cm au moins de ses murs, à 60 cm de la pile et à 80 cm du camion, hayon abattu compris.
	 */
	public function testGuardLoadsThePalletInTheBay(): void {

		$loading = $this->run('
			const monthly = new TownPurchases([{ account: "60100000", label: "", family: "plants", in: zeros, out: [500, 500, 500, 500] }], treasury);
			const planned = TownVehicles.plan(monthly, sales, treasury.months, treasury.monthLength, true, [], true, new TownHarvest([], sales, treasury.monthLength));
			const { truck, tractor } = planned;
			const anchors = slug => baked[slug]?.anchors ?? null;
			const guard = TownPeople.getPerson(TownPeople.CAST.guard, ...TownPeople.getPost("guard", anchors), true);
			TownPeople.stock(guard, planned, anchors);

			const place = TownScene.PLACES.suppliers;
			const world = (x, z) => [place.at[0] + x * place.scale, place.at[1] + z * place.scale];
			const open = truck.open;

			// La baie du recuit de depot.blend, en mètres du modèle du dépôt : de son mur ouest, derrière la façade, à son mur
			// est, et de son fond au rideau. La pile, de 86 cm sur 82, a son ancre au milieu de sa face avant
			const [[bayWest, bayBack], [bayEast, bayFront]] = [world(-7.85, .26), world(-3.3, 2.4)];
			const [pileX, , pileZ] = anchors("depot").pile;
			const [[pileWest, pileBack], [pileEast, pileFront]] = [world(pileX - .43, pileZ - .82), world(pileX + .43, pileZ)];

			// Ce dont `[x, z]` est hors du rectangle `[[ouest, nord], [est, sud]]`, négatif dedans
			const outside = ([x, z], [[west, north], [east, south]]) => {
				const [overX, overZ] = [Math.max(west - x, x - east, 0), Math.max(north - z, z - south, 0)];
				return (overX > 0 || overZ > 0) ? Math.hypot(overX, overZ) : -Math.min(x - west, east - x, z - north, south - z);
			};

			// La caisse du camion arrêté au rideau, prolongée de son hayon abattu, de 1,5 m du modèle derrière son ancre
			const scale = TownVehicles.SCALES.camion;
			const [[, west], [, east]] = [common.index.models.camion.box[0], common.index.models.camion.box[1]].map(([, , across]) => [0, across * scale]);
			const docked = guard.stocks.map(({ entry }) => truck.trips.findLast(({ start, duration }) => start + duration <= entry.leave));
			const [[restX, restZ]] = TownVehicles.placeAt(truck, docked[0].start + docked[0].duration);
			const hayonEnd = restZ + (TownVehicles.UNLOAD_PALLET[0] - 1.5) * scale;
			const body = [[restX + west, hayonEnd], [restX + east, restZ - common.index.models.camion.box[0][0] * scale]];

			let [walls, pile, vehicle] = [Infinity, Infinity, Infinity];

			for(let time = 0; time < treasury.months * treasury.monthLength; time += .02) {

				const { x, z } = TownPeople.placeAt(guard, time);
				walls = Math.min(walls, -outside([x, z], [[bayWest, bayBack], [bayEast, bayFront]]));
				pile = Math.min(pile, outside([x, z], [[pileWest, pileBack], [pileEast, pileFront]]));

				if(Math.hypot(...TownVehicles.placeAt(truck, time)[0].slice(0, 2).map((value, axis) => value - [restX, restZ][axis])) < .01) {
					vehicle = Math.min(vehicle, outside([x, z], body));
				}

			}

			const at = time => { const { x, z } = TownPeople.placeAt(guard, time); return [x, z]; };
			const month = time => Math.floor(time / treasury.monthLength);

			emit({
				months: guard.stocks.map(({ entry }) => month(entry.leave)),
				waits: docked.map(({ start, duration }) => Array.from({ length: Math.ceil(duration / .02) + 1 }, (_, step) => Math.min(start + step * .02, start + duration)).every(time => at(time).every((value, axis) => Math.abs(value - guard.at[axis]) < 1e-9))),
				starts: guard.stocks.map(({ take }, rank) => take >= docked[rank].start + docked[rank].duration && guard.trips[2 * rank].start > take),
				pallet: guard.stocks.map(stock => [stock.take - .01, stock.take + .1, stock.drop + TownPeople.PALLET_SET + open + .01].map(time => TownVehicles.getStock(stock, time, open)?.[0] ?? null)),
				opened: guard.stocks.map(({ drop }) => [drop, drop + TownPeople.PALLET_SET + open].map(time => TownVehicles.getOpening(truck, time))),
				shut: guard.stocks.map(({ entry }, rank) => [docked[rank].start + docked[rank].duration - .01, (month(entry.leave)) * treasury.monthLength, entry.leave].map(time => TownVehicles.getOpening(truck, time))),
				home: guard.trips.filter(({ home }) => home).map(({ start, duration }) => month(start + duration + TownPeople.TURN) === month(start)),
				lowered: guard.stocks.map(({ drop }, rank) => drop >= docked[rank].start + docked[rank].duration + open),
				facing: Math.max(...guard.stocks.map(({ drop }) => {
					const { x, z, heading } = TownPeople.placeAt(guard, drop);
					// Le milieu du hayon abattu, entre l arrière de la caisse, cap au sud, et son bout
					const [gateX, gateZ] = [restX, (hayonEnd + restZ + common.index.models.camion.box[0][0] * scale) / 2];
					return Math.abs(Math.atan2(Math.sin(Math.atan2(gateX - x, gateZ - z) - heading), Math.cos(Math.atan2(gateX - x, gateZ - z) - heading)));
				})),
				walls, pile, vehicle
			});
		');

		$this->assertEquals([1, 2, 3], $loading['months'], 'chaque palette qui part après le premier mois est chargée au dépôt, celle du premier l\'étant avant l\'exercice');
		$this->assertEquals([TRUE, TRUE, TRUE], $loading['waits'], 'le gardien attend à son poste toute la marche arrière du camion');
		$this->assertEquals([TRUE, TRUE, TRUE], $loading['starts'], 'et ne prend la palette qu\'à son arrêt complet, avant de faire un pas');
		$this->assertEquals(array_fill(0, 3, [NULL, 'pick', NULL]), $loading['pallet'], 'la palette n\'est pas là avant sa prise, sort de la pile dans ses mains, et n\'est plus là une fois rentrée dans la caisse');
		$this->assertEquals([TRUE, TRUE, TRUE], $loading['lowered'], 'il ne pose la palette qu\'une fois le hayon abattu jusqu\'au bout');
		$this->assertTrue($loading['facing'] <= .1, 'il pose tourné vers le milieu du hayon, à '.round($loading['facing'], 2).' rad au plus');
		$this->assertEquals(array_fill(0, 3, [1, 1]), $loading['opened'], 'le hayon est abattu quand il y pose la palette et tant qu\'elle glisse dans la caisse');
		$this->assertEquals(array_fill(0, 3, [0, 0, 0]), $loading['shut'], 'il est relevé jusqu\'à l\'arrêt du camion, puis à la fin du mois et au départ du camion');
		$this->assertEquals([TRUE, TRUE, TRUE], $loading['home'], 'le gardien est rentré et tourné vers le rideau avant la fin du mois');
		$this->assertTrue($loading['walls'] >= .4, 'le gardien reste dans la baie, à '.round($loading['walls'], 2).' m de ses murs au plus près');
		$this->assertTrue($loading['pile'] >= .6, 'et à '.round($loading['pile'], 2).' m de la pile');
		$this->assertTrue($loading['vehicle'] >= .8, 'et à '.round($loading['vehicle'], 2).' m du camion garé, hayon abattu compris');

	}

	/**
	 * Le camion et l'attelage ne se touchent jamais, ni le camion et le gardien dans la baie du dépôt, ni le camion et la
	 * pile des fournisseurs : leurs caisses, prises à leurs modèles, restent à 1 m l'une de l'autre au moins, et le gardien,
	 * à son poste comme quand il charge la palette (`TownPeople.stock()`), et la pile à 1 m au moins de la caisse du camion,
	 * tous les 2 centièmes de seconde de l'exercice.
	 */
	public function testTruckKeepsClearOfTheTractorAndTheYard(): void {

		$gaps = $this->run('
			const planned = plan();
			const { truck, tractor } = planned;
			const anchors = slug => baked[slug]?.anchors ?? null;
			const stocker = TownPeople.getPerson(TownPeople.CAST.guard, ...TownPeople.getPost("guard", anchors), true);
			TownPeople.stock(stocker, planned, anchors);

			const box = slug => common.index.models[slug].box.map(([along, , across]) => [along, across].map(value => value * TownVehicles.SCALES[slug]));
			const [camion, tracteur, remorque] = ["camion", "tracteur", "remorque"].map(box);

			// Ce dont le point `[x, z]` est hors de la boite `[[ouest, nord], [est, sud]]` posée en `[x, z, cap]`, négatif dedans
			const outside = ([pointX, pointZ], [x, z, yaw], [[west, north], [east, south]]) => {
				const along = (pointX - x) * Math.cos(yaw) - (pointZ - z) * Math.sin(yaw);
				const across = (pointX - x) * Math.sin(yaw) + (pointZ - z) * Math.cos(yaw);
				const [overX, overZ] = [Math.max(west - along, along - east, 0), Math.max(north - across, across - south, 0)];
				return (overX > 0 || overZ > 0) ? Math.hypot(overX, overZ) : -Math.min(along - west, east - along, across - north, south - across);
			};

			// Les bords de la boite posée, pris tous les dixièmes de chaque côté
			const edges = ([x, z, yaw], [[west, north], [east, south]]) => [[west, north], [east, north], [east, south], [west, south]].flatMap(([along, across], rank, corners) => {
				const [nextAlong, nextAcross] = corners[(rank + 1) % 4];
				return Array.from({ length: 10 }, (_, step) => {
					const [a, c] = [along + (nextAlong - along) * step / 10, across + (nextAcross - across) * step / 10];
					return [x + Math.cos(yaw) * a + Math.sin(yaw) * c, z - Math.sin(yaw) * a + Math.cos(yaw) * c];
				});
			});

			const between = (first, firstBox, second, secondBox) => Math.min(...edges(first, firstBox).map(point => outside(point, second, secondBox)), ...edges(second, secondBox).map(point => outside(point, first, firstBox)));

			let [vehicles, guard, pile] = [Infinity, Infinity, Infinity];

			for(let time = 0; time < treasury.months * treasury.monthLength; time += .02) {

				const [place] = TownVehicles.placeAt(truck, time);
				const [pulling, towed] = TownVehicles.placeAt(tractor, time);

				vehicles = Math.min(vehicles, between(place, camion, pulling, tracteur), between(place, camion, towed, remorque));
				const { x, z } = TownPeople.placeAt(stocker, time);
				guard = Math.min(guard, outside([x, z], place, camion));
				pile = Math.min(pile, outside(TownScene.PLACES.suppliers.pile, place, camion));

			}

			emit({ vehicles, guard, pile });
		');

		$this->assertTrue(($gaps['vehicles'] ?? 0) >= 1, 'le camion et l\'attelage restent à '.round($gaps['vehicles'] ?? 0, 2).' m l\'un de l\'autre au plus près');
		$this->assertTrue(($gaps['guard'] ?? 0) >= 1, 'le gardien reste à '.round($gaps['guard'] ?? 0, 2).' m de la caisse du camion au plus près');
		$this->assertTrue(($gaps['pile'] ?? 0) >= 1, 'la pile des fournisseurs reste à '.round($gaps['pile'] ?? 0, 2).' m de la caisse du camion au plus près');

	}

	/**
	 * Le camion sort tous les mois (FLX-76), mais ne porte sa palette que le mois d'un achat d'au moins `PAID` euros :
	 * dans l'exercice du harnais, réglé 500 € en février et 300 € en avril, seule la palette de février parait.
	 */
	public function testTruckLeavesEveryMonthWithAPalletOnlyWhenPaid(): void {

		$months = $this->run('
			const vehicles = mount(plan());
			const month = time => Math.floor(time / treasury.monthLength);
			const shown = new Set();

			for(let time = 0; time < treasury.months * treasury.monthLength; time += .05) {

				vehicles.update(time);

				if(vehicles.pallet.visible) {
					shown.add(month(time));
				}

			}

			emit({
				leaves: vehicles.vehicles.truck.trips.filter(({ from }) => from === 0).map(({ start }) => month(start)),
				pieces: vehicles.vehicles.tractor.cargo.map(({ pieces }) => pieces),
				shown: [...shown]
			});
		');

		$this->assertEquals([0, 1, 2, 3], $months['leaves'], 'le camion sort chaque mois');
		$this->assertEquals([1], $months['pieces'], 'une pièce pour 500 €, et le tracteur ne sort pas pour 300 €');
		$this->assertEquals([1], $months['shown'], 'la palette ne parait que le mois payé');

	}

	/**
	 * La palette du mois (DET-16, FLX-26) : une pièce par tranche de 4 000 € réglés, à l'arrondi, toutes familles
	 * comprises, entre une et six, et rien sous 500 €. Sa forme suit le rang de la livraison, et les six rangs donnent les
	 * six formes. Chaque forme montée porte ses pièces, une seule pour la caisse de bois ; celles qui ont un modèle cuit
	 * en ont toutes les parts, et toutes tiennent sur la palette, à quelques centimètres de débord près.
	 */
	public function testPalletCarriesSixShapes(): void {

		$pallet = $this->run('
			const vehicles = mount(plan());

			// Deux familles réglées le même mois : 16 000 € en février, 40 000 € en mars
			const paid = new TownPurchases([
				{ account: "60100000", label: "", family: "plants", in: zeros, out: [0, 9000, 40000, 0] },
				{ account: "60220000", label: "", family: "supplies", in: zeros, out: [0, 7000, 0, 0] }
			], treasury);
			const counts = TownVehicles.plan(paid, sales, treasury.months, treasury.monthLength, true, [], true, new TownHarvest([], sales, treasury.monthLength)).tractor.cargo.map(({ pieces, shape }) => [pieces, shape]);

			const [[west, , north], [east, , south]] = common.index.models.palette.box;
			const matrix = new THREE.Matrix4();
			const bounds = new THREE.Box3();
			const piece = new THREE.Box3();

			const loaded = TownVehicles.SHAPES.map(({ model }, shape) => {

				vehicles.loadPallet(vehicles.pallet, 6, shape);
				bounds.makeEmpty();

				for(const mesh of vehicles.pallet.userData.loads[shape].meshes) {

					mesh.geometry.computeBoundingBox();

					for(let index = 0; index < mesh.count; index++) {
						mesh.getMatrixAt(index, matrix);
						bounds.union(piece.copy(mesh.geometry.boundingBox).applyMatrix4(matrix));
					}

				}

				return {
					counts: vehicles.pallet.userData.loads.map(({ meshes }) => meshes[0].count),
					parts: (model === null) ? null : vehicles.pallet.userData.loads[shape].meshes.length === build(model).parts.length,
					overhang: Math.max(west - bounds.min.x, bounds.max.x - east, north - bounds.min.z, bounds.max.z - south)
				};

			});

			emit({
				pieces: [0, 499, 500, 5000, 6000, 16000, 40000].map(amount => TownVehicles.getPieces(amount)),
				counts,
				shapes: Array.from({ length: 6 }, (_, rank) => TownVehicles.getShape(rank)).sort(),
				loaded
			});
		');

		$this->assertEquals([0, 0, 1, 1, 2, 4, 6], $pallet['pieces'], 'rien sous 500 €, puis une pièce par tranche de 4 000 €, à l\'arrondi, six au plus');
		$this->assertEquals([[4, 2], [6, 1]], $pallet['counts'], 'les familles d\'un mois s\'additionnent, et deux livraisons de suite changent de forme');
		$this->assertEquals([0, 1, 2, 3, 4, 5], $pallet['shapes'], 'six rangs donnent les six formes');

		foreach($pallet['loaded'] as $shape => ['counts' => $counts, 'parts' => $parts, 'overhang' => $overhang]) {

			$expected = array_fill(0, 6, 0);
			$expected[$shape] = ($shape === 4) ? 1 : 6;

			$this->assertEquals($expected, $counts, 'la forme '.$shape.' porte ses pièces, et elle seule');
			$this->assertTrue($parts !== FALSE, 'la forme '.$shape.' a toutes les parts de son modèle cuit');
			$this->assertTrue($overhang < 0.1, 'la forme '.$shape.' déborde la palette de '.round($overhang * 100).' cm au plus');

		}

	}

	/**
	 * Le passage de la palette (FLX-50) : cachée dans la caisse sur la route, elle avance au bout du hayon du camion
	 * arrêté, où le magasinier la prend, la porte dans ses mains jusqu'à l'avant de la remorque arrêtée au quai et l'y
	 * pose, comme dans la maquette (POC annee.js:343-400), puis elle roule sur la remorque jusqu'au hangar et s'y efface.
	 * Hors du hayon qui l'avance et de son entrée au hangar, elle ne bouge que dans les mains du magasinier, lue chaque
	 * centième de seconde de chaque livraison. Elle se pose à chaque image sans construire de Vector3 ni de Quaternion.
	 */
	public function testPalletIsCarriedFromTheGateToTheTrailer(): void {

		$passage = $this->run('
			const vehicles = mount(plan());
			const { bearer, cargo } = vehicles.vehicles.tractor;
			const [haul] = bearer.hauls;
			const { entry } = haul;
			const { open } = vehicles.vehicles.truck;
			const [, trailer] = vehicles.groups.tractor;
			const [reach, height] = TownPeople.PALLET_HANDS;

			const at = time => {
				vehicles.update(time);
				return vehicles.pallet.visible ? vehicles.pallet.position.clone() : null;
			};

			// Les mains du magasinier, devant lui, à un instant
			const hands = time => {
				const { x, z, heading } = TownPeople.placeAt(bearer, time);
				return new THREE.Vector3(x + Math.sin(heading) * reach, TownRoads.HEIGHT + height, z + Math.cos(heading) * reach);
			};

			// La place de la palette sur l\'avant du plancher de la remorque, à un instant
			const slot = time => {
				vehicles.update(time);
				trailer.updateMatrixWorld(true);
				return trailer.localToWorld(new THREE.Vector3(...vehicles.pallet.userData.slot));
			};

			const carried = (haul.lift + TownPeople.PALLET_LIFT + haul.put) / 2;

			// Chaque pas de la palette, du bout du hayon à son départ pour le hangar, hors des mains du magasinier, qui la
			// soulève, la tient ou la pose : le plus long qu\'elle fait au bout du hayon, et son plus grand écart à sa place
			// sur la remorque, qui l\'emporte
			let alone = 0;
			let steps = 0;

			for(const { entry: delivered, lift, put } of bearer.hauls) {

				let before = at(delivered.ready);

				for(let time = delivered.ready + .01; time < delivered.park; time += .01) {

					const now = at(time);
					const [stage] = TownVehicles.getLoad(delivered, { lift, put }, time, open);

					if(stage === \'wait\') {
						alone = Math.max(alone, now.distanceTo(before));
					} else if(stage === \'trailer\') {
						alone = Math.max(alone, now.distanceTo(slot(time)));
					}

					steps++;
					before = now;

				}

			}

			// La même palette, posée par un camion dont chaque Vector3 et chaque Quaternion construit se compte, comme chaque
			// lecture de `getLoad()`, pendant ses seuls appels à `placePallet()`, d un bout à l autre de son passage, après
			// la première pose
			let made = 0;
			let reads = 0;
			const counted = class extends THREE.Vector3 { constructor(...values) { super(...values); made++; } };
			const turned = class extends THREE.Quaternion { constructor(...values) { super(...values); made++; } };
			const watched = new TownVehicles({ ...THREE, Vector3: counted, Quaternion: turned }, () => new THREE.MeshBasicMaterial(), plan());
			watched.mount(sceneBuildModel, common, build);
			const getLoad = TownVehicles.getLoad;
			const place = watched.placePallet.bind(watched);
			const passage = { made: 0, reads: 0, calls: 0, entries: watched.vehicles.tractor.cargo.length };
			watched.placePallet = (...values) => {
				[made, reads] = [0, 0];
				TownVehicles.getLoad = (...load) => {
					reads++;
					return getLoad(...load);
				};
				place(...values);
				TownVehicles.getLoad = getLoad;
				// La première pose charge la palette de ses pièces (`loadPallet()`), une fois par livraison
				passage.made += (passage.calls > 0) ? made : 0;
				passage.reads = Math.max(passage.reads, reads);
				passage.calls++;
			};
			for(let time = entry.slide; time < entry.unload + TownVehicles.GLIDE; time += .05) {
				watched.update(time);
			}

			emit({
				road: at((entry.leave + entry.slide) / 2),
				passage,
				held: at(carried).distanceTo(hands(carried)),
				moving: TownPeople.placeAt(bearer, carried + .1).x !== TownPeople.placeAt(bearer, carried).x,
				set: slot(haul.put + TownPeople.PALLET_SET + .01).distanceTo(at(haul.put + TownPeople.PALLET_SET + .01)),
				riding: slot((entry.loaded + entry.park) / 2).distanceTo(at((entry.loaded + entry.park) / 2)),
				alone, steps,
				gone: at(entry.unload + TownVehicles.GLIDE + .01),
				cargo: cargo.filter(({ pieces }) => pieces > 0).length,
				hauls: bearer.hauls.length
			});
		');

		$this->assertEquals(NULL, $passage['road'], 'sur la route, la palette est dans la caisse');
		$this->assertTrue($passage['passage']['calls'] > 0, 'la palette se pose à chaque image de son passage ('.$passage['passage']['calls'].' images)');
		$this->assertEquals(0, $passage['passage']['made'], 'sans construire de Vector3 ni de Quaternion après sa première pose');
		$this->assertTrue($passage['passage']['reads'] <= $passage['passage']['entries'], 'et en lisant getLoad() une fois par livraison au plus ('.$passage['passage']['reads'].' lectures pour '.$passage['passage']['entries'].')');
		$this->assertEquals($passage['cargo'], $passage['hauls'], 'le magasinier porte chaque palette rapportée');
		$this->assertTrue($passage['moving'] and $passage['held'] < 0.001, 'en marchant, il la tient dans ses mains (à '.round($passage['held'] * 1000, 1).' mm)');
		$this->assertTrue($passage['set'] < 0.001, 'il la pose sur l\'avant du plancher de la remorque');
		$this->assertTrue($passage['riding'] < 0.001, 'elle roule sur l\'avant du plancher de la remorque');
		$this->assertTrue($passage['steps'] > 0 and $passage['alone'] < 1e-3, 'hors de ses mains, elle ne bouge pas d\'elle-même entre le hayon et la remorque, au millimètre près de la caisse du camion qui rebondit encore à l\'arrêt ('.round($passage['alone'], 4).' m au plus par centième de seconde)');
		$this->assertEquals(NULL, $passage['gone'], 'au hangar, elle s\'efface');

	}

	/**
	 * La caisse la plus large, celle d'une palette pleine, reste hors de la remorque tant que le magasinier la tient, jusqu'à ce qu'il la lève
	 * pour la poser : aucun sommet de la remorque, au-dessus du fond de la palette, n'entre dans son emprise.
	 */
	public function testFullPalletStaysOutOfTheTrailerWhileHeld(): void {

		$result = $this->run('
			const vehicles = mount(plan());
			const { bearer } = vehicles.vehicles.tractor;
			const [haul] = bearer.hauls;
			const shape = TownVehicles.SHAPES.findIndex(({ simple }) => simple === "crate");

			Object.assign(haul.entry, { pieces: TownVehicles.PALLET[1], shape });

			const [, , , , factor] = TownVehicles.SHAPES[shape].place(0, TownVehicles.PALLET[1]);
			const half = TownVehicles.SHAPES[shape].footprint * TownVehicles.SHAPE_FIT * factor * TownVehicles.PALLET_SCALE / 2;
			const [, trailer] = vehicles.groups.tractor;
			const [point, local, inverse] = [new THREE.Vector3(), new THREE.Vector3(), new THREE.Quaternion()];

			let deepest = -Infinity;
			let held = 0;
			let seen = 0;
			let steps = 0;

			for(let time = haul.put - .4; time <= haul.put; time += .02) {

				vehicles.update(time);
				trailer.updateMatrixWorld(true);

				const { position, quaternion } = vehicles.pallet;

				inverse.copy(quaternion).invert();
				steps++;
				held += (vehicles.pallet.visible ? 1 : 0);

				trailer.traverse(mesh => {

					const positions = mesh.geometry?.attributes?.position;

					if(mesh.visible === false || positions === undefined) {
						return;
					}

					for(let index = 0; index < positions.count; index++) {

						point.fromBufferAttribute(positions, index).applyMatrix4(mesh.matrixWorld);

						if(point.y > position.y) {
							local.copy(point).sub(position).applyQuaternion(inverse);
							deepest = Math.max(deepest, half - Math.max(Math.abs(local.x), Math.abs(local.z)));
							seen++;
						}

					}

				});

			}

			emit({ deepest, held, seen, steps });
		');

		$this->assertEquals($result['steps'], $result['held'], 'la palette se voit tout du long');
		$this->assertTrue($result['seen'] > 0, 'la remorque a des sommets au-dessus du fond de la palette');
		$this->assertTrue($result['deepest'] <= 0, 'la remorque entre de '.round(100 * $result['deepest'], 1).' cm dans la caisse qu\'il tient');

	}

	/**
	 * Sans plan, le tracteur de la ferme ne rapporte rien : le camion fait son tour à vide, et aucune palette
	 * n'est montée, comme dans la maquette (`annee.js`). Il en va de même avec un plan, quand aucun mois n'atteint `PAID`
	 * euros d'achats et qu'aucun équipement n'est livré, ou quand la paire commune n'a pas le modèle de la palette.
	 */
	public function testNoPalletWithoutPlan(): void {

		$pallets = $this->run('
			const without = mount(plan(true, [], false));
			const unpaid = mount(TownVehicles.plan(new TownPurchases([], treasury), sales, treasury.months, treasury.monthLength, true, [], true, new TownHarvest([], sales, treasury.monthLength)));

			// Une paire commune sans le modèle de la palette
			const bare = new TownVehicles(THREE, () => new THREE.MeshBasicMaterial(), plan());
			bare.mount(sceneBuildModel, { ...common, index: { ...common.index, models: Object.fromEntries(Object.entries(common.index.models).filter(([slug]) => slug !== "palette")) } }, build);

			emit({
				bare: [bare.pallet === null, bare.dock !== null],
				without: [without.pallet === null, without.vehicles.truck.trips.length, without.vehicles.tractor.cargo.length],
				unpaid: [unpaid.pallet === null, unpaid.vehicles.truck.trips.length, unpaid.vehicles.tractor.cargo.length]
			});
		');

		$this->assertEquals([TRUE, 16, 0], $pallets['without'], 'sans plan, le camion fait son tour sans palette');
		$this->assertEquals([TRUE, 16, 0], $pallets['unpaid'], 'sans achat ni équipement, de même');
		$this->assertEquals([TRUE, TRUE], $pallets['bare'], 'sans palette dans la paire, le camion décharge à vide, et le tracteur rapporte le reste');

	}

	/**
	 * L'équipement que rapporte le tracteur : une livraison par fiche d'équipement, au mois de la fiche ou au premier mois
	 * libre qui suit, huit au plus, les plus chères d'abord, toutes en caisse. Une livraison qui sort de l'exercice n'a pas
	 * lieu. Sans immobilisation lue (S2), aucun équipement, et rien ne prend sa place.
	 */
	public function testEquipmentDeliveredOncePerAsset(): void {

		$cargo = $this->run('
			const assets = [
				{ month: 2, label: "Matériel", value: 9000, equipment: true },
				{ month: 2, label: "Constructions sur sol propre", value: 6000, equipment: true },
				{ month: 1, label: "Installations techniques sur sol propre", value: 3000, equipment: true }
			];
			const read = planned => planned.tractor.cargo.map(({ pieces, equipment }) => ({ pieces, equipment }));

			// Neuf fiches du même compte sur douze mois, reconnues à leur valeur, et une immobilisation qui n\'est pas un
			// équipement, passées des moins chères aux plus chères : getEquipments() les trie
			const year = [{ month: 0, label: "Terrains", value: 90000, equipment: false }, ...[0, 0, 0, 5, 5, 11, 11, 4, 3].map((month, index) => ({ month, label: "Matériel", value: 9000 - index, equipment: true }))];

			emit({
				equipped: read(plan(true, assets)),
				bare: read(plan()),
				year: Object.entries(TownVehicles.getEquipments([...year].reverse(), 12)).map(([month, { value }]) => [Number(month), value])
			});
		');

		$this->assertEquals([
			['pieces' => 1, 'equipment' => TRUE],
			['pieces' => 0, 'equipment' => TRUE],
			['pieces' => 0, 'equipment' => TRUE]
		], $cargo['equipped'], 'une livraison par fiche, la seconde de mars reportée en avril');
		$this->assertEquals([['pieces' => 1, 'equipment' => FALSE]], $cargo['bare'], 'sans immobilisation, la palette roule seule');
		$this->assertEquals([[0, 9000], [1, 8999], [2, 8998], [3, 8992], [4, 8993], [5, 8997], [6, 8996], [11, 8995]], $cargo['year'], 'chaque fiche, reconnue à sa valeur, à son mois ou au premier mois libre, aucune après décembre, huit au plus, le terrain écarté : la fiche 6, repoussée hors de l\'exercice, laisse sa place à la fiche 8');

	}

	/**
	 * L'équipement monté, lu sur ses matrices : il sort de la concession, saute sur le plancher de la remorque arrêtée devant
	 * sa porte, y reste, sans jamais attendre au quai de la place, puis entre au hangar par sa porte (`TownVehicles.SITES`)
	 * jusqu'à sa place (`STORE`), où la caisse rangée prend sa suite. Elle y reste jusqu'à la fin de l'exercice, y compris
	 * quand une seconde passe sur la remorque, et rien ne parait dehors, contre le hangar : toute caisse qui se voit est
	 * sur le chemin de la remorque ou à sa place.
	 */
	public function testCargoRidesTheTrailerToTheHangar(): void {

		$carried = $this->run('
			// Une seconde livraison en avril, le mois de son départ
			const vehicles = mount(plan(true, [{ month: 1, label: "Installations techniques sur sol propre", value: 9000, equipment: true }, { month: 3, label: "Matériel", value: 9000, equipment: true }]));
			const [{ appear, fetch, load: loading, loaded, park, inside }, second] = vehicles.vehicles.tractor.cargo;
			const [, trailer] = vehicles.groups.tractor;
			const [{ group: stored }] = vehicles.stored;
			const riding = vehicles.equipment;
			const round = value => Math.round(value * 10) / 10;
			const [insideX, insideZ] = inside;

			const read = time => {
				vehicles.update(time);
				return {
					riding: riding.visible ? [round(riding.position.x), round(riding.position.z)] : null,
					inside: riding.visible ? Math.hypot(riding.position.x - insideX, riding.position.z - insideZ) : null,
					trailer: Math.hypot(riding.position.x - trailer.position.x, riding.position.z - trailer.position.z) < 4,
					stored: stored.visible ? [round(stored.position.x), round(stored.position.z)] : null
				};
			};

			emit({
				leaving: read(fetch + .01),
				door: read(fetch - TownVehicles.GLIDE / 2),
				hop: (read(fetch - TownVehicles.GLIDE / 4), riding.position.y - TownRoads.HEIGHT),
				reads: [read(appear - .1), read((fetch + loading) / 2), read((loaded + park) / 2), read(park + TownVehicles.GLIDE - .01), read(park + TownVehicles.GLIDE + .01), read((second.load + second.park) / 2), read(4 * treasury.monthLength - .01)],
				place: inside.map(round)
			});
		');

		[$before, $waiting, $riding, $entered, $after, $again, $end] = $carried['reads'];
		$place = $carried['place'];

		$this->assertEquals(NULL, $before['riding'], 'avant de sortir de la concession, rien ne parait');
		$this->assertEquals([27, -33.1], $carried['door']['riding'], 'il passe la porte de la concession');
		$this->assertTrue($carried['hop'] > 1, 'et saute par-dessus la ridelle ('.$carried['hop'].')');
		$this->assertTrue($carried['leaving']['riding'] !== NULL and $carried['leaving']['trailer'], 'il repart sur la remorque avec le tracteur ('.json_encode($carried['leaving']['riding']).')');
		$this->assertTrue($waiting['riding'] !== NULL and $waiting['trailer'], 'à l\'aller, l\'équipement est déjà sur la remorque ('.json_encode($waiting['riding']).')');
		$this->assertTrue($riding['trailer'], 'au retour, il est sur la remorque');
		$this->assertTrue($entered['inside'] !== NULL and $entered['inside'] < .3, 'au bout de son entrée, il est à sa place au hangar, par sa porte ('.json_encode($entered['riding']).')');
		$this->assertTrue($after['riding'] === NULL and $after['stored'] === $place, 'puis la caisse de la remorque s\'efface, et la caisse rangée tient sa place ('.json_encode($after).')');
		$this->assertTrue($again['stored'] === $place and $again['riding'] !== NULL, 'elle reste au hangar pendant qu\'une seconde passe sur la remorque');
		$this->assertEquals($place, $end['stored'], 'et jusqu\'à la fin de l\'exercice');

	}

	/**
	 * Un équipement en caisse rapporté par le tracteur (DET-19, CHE-24) : il saute de la remorque à la porte du hangar
	 * (`TownVehicles.SITES`, `door`), de `HOP` mètres au plus haut, y entre jusqu'à sa place (`STORE`) à sa taille, puis
	 * la caisse rangée prend sa suite, au même endroit et à la même taille.
	 */
	public function testEquipmentHopsThroughTheHangarDoor(): void {

		$hop = $this->run('
			const vehicles = mount(plan(true, [{ month: 1, label: "Constructions sur sol propre", value: 6000, equipment: true }]));
			const [{ park }] = vehicles.vehicles.tractor.cargo;
			const crate = vehicles.equipment;
			const [{ group: stored }] = vehicles.stored;
			const { GLIDE, SITES, STORE } = TownVehicles;
			const round = value => Math.round(value * 100) / 100;

			const read = time => {
				vehicles.update(time);
				return { visible: crate.visible, at: [crate.position.x, crate.position.y - TownRoads.HEIGHT, crate.position.z], size: round(crate.scale.x) };
			};

			// Son entrée, lue tous les centièmes de seconde : son plus haut, et son plus près de la porte
			const entering = Array.from({ length: Math.round(GLIDE * 100) }, (_, step) => read(park + step / 100));
			const gap = ([x, , z], [toX, toZ]) => Math.hypot(x - toX, z - toZ);
			const end = read(park + GLIDE - .01);
			const after = read(park + GLIDE + .01);
			const rested = stored.visible ? { gap: round(gap([stored.position.x, 0, stored.position.z], [end.at[0], end.at[2]])), size: round(stored.scale.x), yaw: round(stored.rotation.y) } : null;

			emit({
				riding: read(park - .01).size,
				height: round(Math.max(...entering.map(({ at: [, y] }) => y))),
				door: round(Math.min(...entering.map(({ at }) => gap(at, SITES.door)))),
				inside: round(gap(end.at, STORE[0])),
				size: end.size,
				gone: after.visible,
				stored: rested
			});
		');

		$this->assertTrue($hop['height'] >= 2.4, 'pendant le saut, la caisse passe '.$hop['height'].' m au-dessus du sol');
		$this->assertTrue($hop['door'] <= .3, 'elle passe à la porte du hangar, à '.$hop['door'].' m au plus');
		$this->assertTrue($hop['inside'] <= .3, 'puis entre jusqu\'à sa place au hangar, à '.$hop['inside'].' m près');
		$this->assertEquals($hop['riding'], $hop['size'], 'à la taille qu\'elle avait sur la remorque');
		$this->assertFalse($hop['gone'], 'celle de la remorque s\'efface');
		$this->assertEquals(['gap' => 0, 'size' => $hop['size'], 'yaw' => 0], $hop['stored'], 'et la caisse rangée prend sa suite là où elle est arrivée, à sa taille, sous le même cap');

	}

	/**
	 * Voie A de porte-hangar : l'équipement en caisse reste au hangar (`TownVehicles.STORE`), une caisse par immobilisation
	 * livrée, huit au plus, chacune absente avant sa livraison et à sa place depuis, jusqu'à la fin de l'exercice. Sur un
	 * exercice de douze mois et neuf fiches, lu sur les matrices : chaque caisse rangée tient dans les murs du hangar, à 2 m
	 * au moins derrière le dedans de la porte où s'efface ce qui ne reste pas, et celle qui entre ne passe sur aucune
	 * caisse déjà rangée. Sur la remorque comme au hangar, la caisse est fermée : elle n'a pas la récolte de la caisse du
	 * socle (`CONTENTS`), et porte un couvercle de trois planches (`LID`), qui la coiffe.
	 */
	public function testCratesStayInTheHangarOnceDelivered(): void {

		$store = $this->run('
			const months = 12;
			const year = { monthLength: TownScene.MONTH, months, coin: 100 };
			const nothing = Array(months).fill(0);
			const bare = new TownSales(Object.fromEntries(["plants", "products"].map(set => [set, { total: nothing, top: [], others: { count: 0, months: nothing }, none: nothing }])), year);
			const assets = [
				...[0, 1, 2, 3, 4, 5, 6, 7, 8].map(month => ({ month, label: "Matériel", value: 9000 - month, equipment: true }))
			];
			const calendar = Array.from({ length: months }, (_, month) => "2026-"+ String(month + 1).padStart(2, "0"));
			const vehicles = mount(TownVehicles.plan(new TownPurchases([], year), bare, months, TownScene.MONTH, true, assets, true, new TownHarvest([], bare, TownScene.MONTH), false, calendar));
			const { cargo, stored } = vehicles.vehicles.tractor;
			const moving = vehicles.equipment;
			const box = group => new THREE.Box3().setFromObject(group);
			const corners = TownField.getHangarCorners(TownField.HANGARS);
			const xs = corners.map(([x]) => x);
			const zs = corners.map(([, , z]) => z);
			const crates = cargo.filter(({ equipment }) => equipment);

			// Avant et après chaque livraison, les caisses rangées qui se voient
			const shown = time => {
				vehicles.update(time);
				return vehicles.stored.filter(({ group }) => group.visible).length;
			};

			// Pendant chaque entrée, lue tous les centièmes de seconde, la plus grande profondeur dont celle qui entre recouvre
			// une caisse déjà rangée
			let overlap = 0;

			for(const { park } of crates) {

				for(let step = 0; step < Math.round(TownVehicles.GLIDE * 100); step++) {

					vehicles.update(park + step / 100);
					const entering = box(moving);

					for(const { group } of vehicles.stored.filter(({ group }) => group.visible)) {

						const inter = entering.clone().intersect(box(group));

						if(inter.isEmpty() === false) {
							overlap = Math.max(overlap, Math.min(inter.max.x - inter.min.x, inter.max.z - inter.min.z));
						}

					}

				}

			}

			vehicles.update(months * TownScene.MONTH - .01);

			const boxes = vehicles.stored.map(({ group }) => box(group));
			const parts = sceneBuildModel(THREE, common, "caisse").parts;

			emit({
				contents: parts.filter(({ name }) => name === TownVehicles.CONTENTS).length,
				closed: [moving, ...vehicles.stored.map(({ group }) => group)].map(({ children }) => children.length - parts.length),
				lid: 1 + TownVehicles.LID.joints.length,
				topped: [moving, ...vehicles.stored.map(({ group }) => group)].every(({ children }) => {
					const tops = children.map(({ geometry }) => {
						geometry.computeBoundingBox();
						return geometry.boundingBox.max.y;
					});
					return Math.max(...tops) === Math.max(...tops.slice(-TownVehicles.LID.joints.length - 1));
				}),
				planned: stored.length,
				mounted: vehicles.stored.length,
				before: crates.map(({ park }, index) => shown(park + TownVehicles.GLIDE - .01) - index),
				after: crates.map(({ park }, index) => shown(park + TownVehicles.GLIDE + .01) - index),
				end: shown(months * TownScene.MONTH - .01),
				walls: boxes.every(({ min, max }) => min.x > Math.min(...xs) && max.x < Math.max(...xs) && min.z > Math.min(...zs) && max.z < Math.max(...zs)),
				front: Math.round(Math.max(...boxes.map(({ max }) => max.z)) * 100) / 100,
				overlap: Math.round(overlap * 100) / 100
			});
		');

		$this->assertEquals(8, $store['planned'], 'huit caisses rangées pour neuf fiches, une par livraison et huit au plus');
		$this->assertEquals(8, $store['mounted'], 'et huit montées');
		$this->assertEquals(array_fill(0, 8, 0), $store['before'], 'chacune absente jusqu\'à sa livraison');
		$this->assertEquals(array_fill(0, 8, 1), $store['after'], 'et à sa place dès qu\'elle est entrée');
		$this->assertEquals(8, $store['end'], 'toutes au hangar à la fin de l\'exercice');
		$this->assertTrue($store['walls'], 'chacune dans l\'emprise du hangar');
		$this->assertTrue($store['front'] <= -20, 'la plus en avant finit à '.$store['front'].' m, 2 m derrière le dedans de la porte');
		$this->assertTrue($store['overlap'] < .01, 'celle qui entre ne passe sur aucune caisse rangée ('.$store['overlap'].' m au plus)');
		$this->assertEquals(1, $store['contents'], 'la caisse du socle a une pièce de récolte');
		$this->assertEquals(array_fill(0, 9, $store['lid'] - 1), $store['closed'], 'que n\'ont ni la caisse de la remorque ni aucune des caisses rangées, qui portent à sa place les planches de leur couvercle');
		$this->assertTrue($store['topped'], 'et ce couvercle est le dessus de chaque caisse');

	}

	/**
	 * Les vantaux du hangar s'ouvrent à chaque entrée d'un chargement du tracteur (`TownVehicles.getHangarOpening()`) :
	 * grands ouverts quand la palette ou l'équipement passe la porte, fermés longtemps avant et après, et grands ouverts
	 * aussi tant que la camionnette a ses portes arrière ouvertes dans la baie, que des vantaux fermés traverseraient.
	 */
	public function testHangarOpensForEachEntry(): void {

		$opening = $this->run('
			// La seconde caisse arrive le mois 2, où aucun achat n\'est réglé : le tracteur la rapporte sans palette
			const planned = plan(true, [1, 2].map(month => ({ month, label: "Constructions sur sol propre", value: 6000, equipment: true })));
			const vehicles = mount(planned);
			const { SITES, GLIDE } = TownVehicles;
			const { open } = planned.tractor;
			const crate = vehicles.equipment;
			const round = value => Math.round(value * 100) / 100;

			// Au passage de la porte, l\'instant où ce qui entre en est le plus près
			const crossing = ({ park }, group) => {
				const steps = Array.from({ length: Math.round(GLIDE * 100) }, (_, step) => park + step / 100);
				const gaps = steps.map(time => {
					vehicles.update(time);
					return Math.hypot(group.position.x - SITES.door[0], group.position.z - SITES.door[1]);
				});
				return steps[gaps.indexOf(Math.min(...gaps))];
			};

			const entries = planned.tractor.cargo.map(entry => {
				const time = entry.equipment ? crossing(entry, crate) : entry.park + GLIDE / 2;
				const read = moment => TownVehicles.getHangarOpening(planned, moment);
				return { pallet: entry.pieces > 0, crate: entry.equipment, at: round(read(time)), before: read(entry.park - 2), opening: read(entry.park - open / 2), closing: read(entry.unload + GLIDE + open / 2), after: read(entry.unload + GLIDE + 2) };
			});

			// La camionnette d\'un exercice dont la récolte se charge, sans tracteur
			const { van } = cycle(12, [.5, 4.5, 8.5]);
			const [[opened, closed]] = van.openings;

			const loading = Array.from({ length: Math.round((closed - opened) * 100) + 1 }, (_, step) => TownVehicles.getHangarOpening({ van }, opened + step / 100));

			emit({ entries, van: round(Math.min(...loading)) });
		');

		$kinds = array_map(fn(array $entry) => [$entry['pallet'], $entry['crate']], $opening['entries']);
		$this->assertTrue(in_array([TRUE, TRUE], $kinds, TRUE) and in_array([FALSE, TRUE], $kinds, TRUE), 'le tracteur rapporte une caisse avec sa palette, puis une caisse seule ('.json_encode($opening['entries']).')');

		foreach($opening['entries'] as $entry) {
			$this->assertEquals(1, $entry['at'], 'les vantaux sont ouverts quand '.($entry['crate'] ? 'la caisse' : 'la palette').' passe la porte ('.json_encode($entry).')');
			$this->assertTrue($entry['opening'] > 0 and $entry['opening'] < 1 and $entry['closing'] > 0 and $entry['closing'] < 1, 'ils s\'ouvrent et se ferment en une course, à mi-chemin au milieu de chacune ('.json_encode($entry).')');
			$this->assertTrue($entry['before'] === 0 and $entry['after'] === 0, 'et sont fermés deux secondes avant et après ('.json_encode($entry).')');
		}

		$this->assertEquals(1, $opening['van'], 'ils le sont aussi de l\'arrêt de la camionnette à la fermeture de ses portes arrière, sans se refermer entre deux piles');

	}

	/**
	 * Le cycle de la camionnette (R10d, D10) : un mois A garée, B l'aller, C le chargement, D le retour, puis toujours un
	 * A. Un mois devient un B quand le mois qui suit son D, où elle se décharge, tient dans l'exercice et que le chargement
	 * trouve une caisse ; sinon le cycle glisse d'un mois. D'un à quatre mois, elle ne sort pas ; un tas vide au mois 1 fait
	 * partir le cycle du mois 2.
	 */
	public function testVanCycleFollowsTheHarvest(): void {

		$cycles = $this->run('
			const departures = (months, deposits) => cycle(months, deposits).van.departures;

			emit({
				one: departures(1, [.5]),
				two: departures(2, [.5]),
				three: departures(3, [.5]),
				four: departures(4, [.5]),
				five: departures(5, [.5]),
				// Le tas garni dès le mois 0 : sur quatre mois, la camionnette reste pourtant à sa place, chaque centième de mois
				still: (({ van }) => [van.trips.length, [...new Set(Array.from({ length: 401 }, (_, step) => JSON.stringify(TownVehicles.placeAt(van, step / 100 * TownScene.MONTH)[0].map(value => Math.round(value * 100) / 100))))]])(cycle(4, [.5])),
				twelve: departures(12, [.5, 4.5, 8.5]),
				fourteen: departures(14, [.5, 4.5, 8.5, 12.5]),
				late: departures(12, [2.5, 6.5]),
				empty: departures(12, [])
			});
		');

		$this->assertEquals([[], [], [], []], [$cycles['one'], $cycles['two'], $cycles['three'], $cycles['four']], 'd\'un à quatre mois, la camionnette reste à sa place : le déchargement du cycle ne tiendrait pas avant la clôture');
		$this->assertEquals([0, ['[36,22,-3.14]']], $cycles['still'], 'sur quatre mois, garée à sa place toute l\'année, sans traite, sans bouger');
		$this->assertEquals([1], $cycles['five'], 'cinq mois tiennent un cycle, du mois 1 au mois 3, et son déchargement au mois 4');
		$this->assertEquals([0, 4, 8], $cycles['twelve'], 'sur douze mois, un cycle tous les quatre mois depuis le mois 0, un A après chaque D, le dernier déchargé au mois 11');
		$this->assertEquals([1, 5, 9], $cycles['fourteen'], 'le mois 13 n\'a pas la place de son D');
		$this->assertEquals([2, 6], $cycles['late'], 'un tas vide au chargement du mois 2 fait glisser le cycle d\'un mois');
		$this->assertEquals([], $cycles['empty'], 'sans récolte, elle ne sort pas pour rien');

	}

	/**
	 * Ce qu'emporte un chargement (D9) : une caisse par 4 000 € vendus avant le mois du chargement, ce que le tas porte,
	 * 24 au plus. Ce qui n'a pas été emporté, faute de caisses ou de ventes, l'est au suivant. Les portes s'ouvrent à la
	 * porte du hangar le temps que le chargeur les charge (`TownPeople.getLoading()`) ; la camionnette y est arrêtée, cap au
	 * sud, dans la moitié de la baie que les vantaux laissent libre, et rentre à sa place à la fin du D.
	 */
	public function testVanLoadsWhatIsSoldAndPiled(): void {

		$loads = $this->run('
			const round = values => values.map(value => Math.round(value * 100) / 100);
			const many = cycle(12, [.5, 1.5, 1.6, 1.7, 4.5], 60000);
			const few = cycle(12, [.5, 4.5, 8.5], 5000);
			const { van } = cycle(12, [.5, 4.5, 8.5]);
			const M = TownScene.MONTH;
			const [open, close] = van.openings[0];

			emit({
				many: many.van.crates,
				few: few.van.crates,
				take: [few.harvest.getTake(2, 0), few.harvest.getTake(2, 2), few.harvest.getTake(0, 0)],
				cumulative: [few.harvest.getTake(6, 2), many.harvest.getTake(6, 24, TownPeople.getLoading(many.van.openings[0][0], 24, TownVehicles.OPEN * M).taken)],
				openings: round([open / M, close - TownPeople.getLoading(open, van.crates[0], TownVehicles.OPEN * M).end, van.crates[0]]),
				opening: round([TownVehicles.getOpening(van, open + 1), TownVehicles.getOpening(van, open - .01), TownVehicles.getOpening(van, close + .01)]),
				threshold: round([...TownVehicles.placeAt(van, 1.3 * M)[0].slice(0, 2), Math.sin(TownVehicles.placeAt(van, 1.3 * M)[0][2])]),
				home: round([...TownVehicles.placeAt(van, 3.7 * M)[0].slice(0, 2), Math.cos(TownVehicles.placeAt(van, 3.7 * M)[0][2])]),
				parked: round(TownVehicles.placeAt(van, .3 * M)[0].slice(0, 2)),
				speeds: round([0, 2].map(month => Math.max(...getSpeeds(van, month * M, (month + 1) * M).map(([, speed]) => speed))))
			});
		');

		$this->assertEquals([8, 8, 8], $loads['many'], 'quatre brouettes en font 36, dont le tas ne garde que ses 24 : un chargement n\'en prend que huit (`TownPeople.HAND_MOST`), le reste attend au tas les suivants');
		$this->assertEquals([1, 5, 5], $loads['few'], 'à 5 000 € par mois, une caisse pour le seul mois 0, et les euros qui ne font pas une caisse restent dus au chargement suivant');
		$this->assertEquals([2, 0, 0], $loads['take'], 'getTake() rend ce qui reste dû, et rien avant toute vente');
		$this->assertEquals([5, 8], $loads['cumulative'], 'ventes et tas se comptent depuis le début de l\'exercice, moins tout ce qui est déjà parti : sept caisses vendues à la fin du mois 5 moins deux, et le tas montré, 24 au plus, moins les vingt-quatre caisses prises, plus la brouette d\'après, neuf, dont un chargement prend huit');
		$this->assertEquals([1.27, 0, 2], $loads['openings'], 'les portes s\'ouvrent au chargement du mois C, le mois 1, le temps que le chargeur porte ses deux caisses');
		$this->assertEquals([1, 0, 0], $loads['opening'], 'ouvertes pendant le chargement, fermées avant et après');
		$this->assertEquals([-79.31, -7.16, -1], $loads['threshold'], 'au mois C, arrêtée à la porte, cap au sud');
		$this->assertEquals([36, 22, -1], $loads['home'], 'au mois A qui suit le D, rentrée à sa place, nez à l\'ouest et ses portes vers l\'étal');
		$this->assertEquals([36, 22], $loads['parked'], 'avant son premier départ, à sa place');
		$this->assertTrue(max($loads['speeds']) < 29, 'elle ne dépasse pas 29 m/s ('.json_encode($loads['speeds']).', Q8)');

	}

	/**
	 * Le tracteur ne roule jamais plus vite que son tour d'avant la raquette, 25,8 m/s (décidé le 2026-10-28). Sa vitesse de
	 * croisière est son pic : entre ses rampes, `TownMotion.ease()` la tient constante, ce que la mesure au centième de
	 * seconde confirme.
	 */
	public function testTractorStaysUnderItsPaceCeiling(): void {

		$result = $this->run('
			const year = { monthLength: TownScene.MONTH, months: 1, coin: 100 };
			const paid = new TownPurchases([{ account: "60100000", label: "", family: "plants", in: [0], out: [900] }], year);
			const selling = new TownSales(Object.fromEntries(["plants", "products"].map(set => [set, { total: [0], top: [], others: { count: 0, months: [0] }, none: [0] }])), year);
			const tractor = TownVehicles.plan(paid, selling, 1, TownScene.MONTH, true, [], true, new TownHarvest([], selling, TownScene.MONTH), false, ["2026-01"]).tractor;
			const round = value => Math.round(value * 100) / 100;

			emit({
				measured: round(Math.max(...getSpeeds(tractor, 0, TownScene.MONTH).map(([, speed]) => speed))),
				cruise: round(Math.max(...tractor.trips.map(({ run }) => run.length / (run.duration * (1 - run.ramp)))))
			});
		');

		$this->assertEquals($result['measured'] ?? NULL, $result['cruise'] ?? 0, 'sa vitesse de croisière est le pic mesuré');
		$this->assertTrue(($result['cruise'] ?? INF) <= 25.8, 'il ne dépasse pas 25,8 m/s ('.($result['cruise'] ?? '?').')');

	}

	/**
	 * Le mois d'un équipement, le tracteur va le chercher à la concession avant le quai : palette ou non, il tient sa
	 * fenêtre et son plafond, sa remorque s'arrête devant la porte, tracteur et remorque ne sautent nulle part d'un trajet à
	 * l'autre, il rentre à sa place de repos, et le camion reste en arrière de sa sortie. Sans équipement, le mois ne
	 * change pas d'un bit, la palette gardant le quai.
	 */
	public function testTractorFetchesTheEquipmentFromTheDealership(): void {

		$result = $this->run('
			const year = { monthLength: TownScene.MONTH, months: 3, coin: 100 };
			const paid = new TownPurchases([{ account: "60100000", label: "", family: "plants", in: [0, 0, 0], out: [900, 0, 900] }], year);
			const selling = new TownSales(Object.fromEntries(["plants", "products"].map(set => [set, { total: [0, 0, 0], top: [], others: { count: 0, months: [0, 0, 0] }, none: [0, 0, 0] }])), year);
			const harvest = new TownHarvest([], selling, TownScene.MONTH);
			const civil = ["2026-01", "2026-02", "2026-03"];
			const assets = [{ month: 0, label: "Matériel", value: 9000, equipment: true }, { month: 1, label: "Matériel", value: 8000, equipment: true }];
			const planned = TownVehicles.plan(paid, selling, 3, TownScene.MONTH, true, assets, true, harvest, false, civil);
			const bare = TownVehicles.plan(paid, selling, 3, TownScene.MONTH, true, [], true, harvest, false, civil);
			const { tractor, truck } = planned;
			const round = value => Math.round(value * 100) / 100;

			const read = month => {

				const [from, to] = [month * TownScene.MONTH, (month + 1) * TownScene.MONTH];
				const trips = tractor.trips.filter(({ start }) => start >= from && start < to);

				let jump = 0;
				let last = TownVehicles.placeAt(tractor, from);

				for(let time = from; time < to; time += .01) {
					const here = TownVehicles.placeAt(tractor, time);
					jump = Math.max(jump, ...here.map(([x, z], index) => Math.hypot(x - last[index][0], z - last[index][1])));
					last = here;
				}

				return {
					peak: round(Math.max(...getSpeeds(tractor, from, to).map(([, speed]) => speed))),
					end: round(trips.at(-1).start + trips.at(-1).duration - from),
					jump: round(jump),
					home: TownVehicles.placeAt(tractor, to - .01).map(([x, z]) => [round(x), round(z)]),
					street: round(Math.min(...Array.from({ length: 250 }, (_, step) => {
						const [x, z] = TownVehicles.placeAt(truck, from + step / 100)[0];
						return Math.min(...TownVehicles.placeAt(tractor, from + step / 100).map(here => Math.hypot(x - here[0], z - here[1])));
					})))
				};

			};

			const [mixed, alone] = tractor.cargo;
			const salute = TownPeople.hail(3, TownScene.MONTH, [22.8, -32.54], tractor);
			const [trailerX, trailerZ] = TownVehicles.placeAt(tractor, mixed.fetch)[1];
			const trailerAlone = TownVehicles.placeAt(tractor, alone.fetch)[1];

			emit({
				rest: TownVehicles.placeAt(tractor, 0).map(([x, z]) => [round(x), round(z)]),
				months: [read(0), read(1), read(2)],
				door: round(Math.hypot(trailerX - 22.8, trailerZ + 32.54)),
				same: round(Math.hypot(trailerX - trailerAlone[0], trailerZ - trailerAlone[1])),
				loaded: [mixed.loaded > mixed.load, alone.loaded === alone.load],
				palette: [mixed.pieces, alone.pieces],
				quay: round(Math.hypot(TownVehicles.placeAt(tractor, mixed.load)[1][0] - TownVehicles.placeAt(bare.tractor, bare.tractor.cargo[0].load)[1][0], TownVehicles.placeAt(tractor, mixed.load)[1][1] - TownVehicles.placeAt(bare.tractor, bare.tractor.cargo[0].load)[1][1])),
				lastMonth: JSON.stringify(tractor.trips.slice(-2).map(({ start, duration, from, to }) => [start, duration, from, to])) === JSON.stringify(bare.tractor.trips.slice(-2).map(({ start, duration, from, to }) => [start, duration, from, to])),
				truck: JSON.stringify(truck.trips) === JSON.stringify(bare.truck.trips),
				hail: salute.moves.map(([start]) => round(start)),
				arrival: [round(mixed.appear), round(alone.appear)],
				plain: round((2 + TownPeople.HAIL[0]) * TownScene.MONTH),
				facing: Math.abs(salute.stops[0][3] - TownPeople.getHeading([22.8, -32.54], [trailerX, trailerZ])) < 1e-9
			});
		');

		foreach($result['months'] as $month => $read) {
			$this->assertTrue($read['peak'] <= 25.8, 'le mois '.$month.' tient son plafond ('.$read['peak'].')');
			$this->assertTrue($read['end'] <= .85 * 20 + .01, 'le mois '.$month.' tient sa fenêtre ('.$read['end'].')');
			$this->assertTrue($read['jump'] < .5, 'ni le tracteur ni sa remorque ne sautent le mois '.$month.' ('.$read['jump'].')');
			$this->assertEquals($result['rest'], $read['home'], 'il rentre à sa place de repos le mois '.$month);
		}

		// Le camion sort du dépôt pendant que le tracteur prend la rue du nord, au même coin : sans palette, le tracteur y
		// roulerait moins vite s'il gardait ses secondes du quai, et sa remorque y entrerait dans le camion
		$this->assertTrue($result['months'][1]['street'] > 9, 'le mois sans palette, il est loin du camion sur la rue du nord ('.$result['months'][1]['street'].')');

		$this->assertTrue($result['door'] < 10, 'la remorque s\'arrête devant le marchand ('.$result['door'].')');
		$this->assertEquals(0, $result['same'], 'avec ou sans palette, elle s\'arrête au même endroit');
		$this->assertEquals([TRUE, TRUE], $result['loaded'], 'il attend au quai s\'il y a une palette, et n\'y attend pas sinon');
		$this->assertEquals([1, 0], $result['palette'], 'les achats restent sur leur palette');
		$this->assertTrue($result['quay'] < .05, 'sa remorque tient la même place au quai ('.$result['quay'].')');
		$this->assertTrue($result['lastMonth'], 'le mois sans équipement ne change pas d\'un bit');
		$this->assertTrue($result['truck'], 'le camion garde ses horaires');
		$this->assertEquals([$result['arrival'][0], $result['arrival'][1], $result['plain']], $result['hail'], 'le marchand salue quand la caisse sort, et à son heure les autres mois');
		$this->assertTrue($result['facing'], 'tourné vers la remorque');

	}

	/**
	 * Le trajet de la concession contourne la pile des investissements à 5,49 m au moins de son centre, le rayon de la plus
	 * large plus la moitié de la largeur du tracteur, tracteur comme remorque, palette ou non, et reste à 3 m au moins du camion
	 * sur tout le mois, de centre à centre. De bord à bord, c'est `testTruckKeepsClearOfTheTractorAndTheYard` qui répond.
	 */
	public function testTractorRoundsTheInvestmentsPile(): void {

		$result = $this->run('
			const year = { monthLength: TownScene.MONTH, months: 2, coin: 100 };
			const paid = new TownPurchases([{ account: "60100000", label: "", family: "plants", in: [0, 0], out: [900, 0] }], year);
			const selling = new TownSales(Object.fromEntries(["plants", "products"].map(set => [set, { total: [0, 0], top: [], others: { count: 0, months: [0, 0] }, none: [0, 0] }])), year);
			const harvest = new TownHarvest([], selling, TownScene.MONTH);
			const assets = [{ month: 0, label: "Matériel", value: 9000, equipment: true }, { month: 1, label: "Matériel", value: 8000, equipment: true }];
			const { tractor, truck } = TownVehicles.plan(paid, selling, 2, TownScene.MONTH, true, assets, true, harvest, false, ["2026-01", "2026-02"]);
			const [pileX, pileZ] = TownScene.PLACES.investments.pile;

			emit([0, 1].map(month => {

				let pile = Infinity;
				let truckClearance = Infinity;

				for(let step = 0; step < TownScene.MONTH * 100; step++) {

					const time = (month * TownScene.MONTH) + step / 100;
					const [truckX, truckZ] = TownVehicles.placeAt(truck, time)[0];

					for(const [x, z] of TownVehicles.placeAt(tractor, time)) {
						pile = Math.min(pile, Math.hypot(x - pileX, z - pileZ));
						truckClearance = Math.min(truckClearance, Math.hypot(x - truckX, z - truckZ));
					}

				}

				return { fetch: tractor.cargo[month]?.fetch ?? null, pile, truck: truckClearance };

			}));
		');

		foreach($result as $month => $read) {
			$this->assertTrue($read['fetch'] !== NULL, 'le mois '.$month.', il va à la concession');
			$this->assertTrue($read['pile'] >= 5.49, 'le mois '.$month.', il contourne la pile à 5,49 m au moins ('.$read['pile'].')');
			$this->assertTrue($read['truck'] >= 3, 'le mois '.$month.', il reste à 3 m au moins du camion, de centre à centre ('.$read['truck'].')');
		}

	}

	/**
	 * Ceux qui viennent à la camionnette (D4) : les mois d'une vente où elle est à sa place, en entier en A, jusqu'à son
	 * départ en B, depuis son retour en D, et jamais en C. Sans plan, tous les mois d'une vente, en entier.
	 */
	public function testVanVisitsAreTheMonthsAtItsPlace(): void {

		$visits = $this->run('
			const read = van => van.visits.map(({ start, from, until }) => [start / TownScene.MONTH, from, until]);
			const planned = cycle(8, [.5, 4.5]);
			const year = { monthLength: TownScene.MONTH, months: 8, coin: 100 };
			const idle = TownVehicles.plan(new TownPurchases([], year), planned.sales, 8, TownScene.MONTH, true, [], false, new TownHarvest([], planned.sales, TownScene.MONTH), true, Array.from({ length: 8 }, (_, month) => "2026-"+ String(month + 1).padStart(2, "0"))).van;

			emit({ planned: read(planned.van), idle: read(idle), place: [...TownVehicles.placeAt(idle, 30)[0].slice(0, 2), idle.trips.length] });
		');

		$this->assertEquals([[0, 0, 1], [1, 0, .37], [3, .86, 1], [4, 0, 1], [5, 0, 1], [6, 0, 1], [7, 0, 1]], $visits['planned'], 'A en entier, B jusqu\'au départ, rien en C, D depuis le retour, et chaque mois en entier une fois le premier cycle fait : le second ne se déchargerait pas avant la clôture');
		$this->assertEquals([[0, 0, 1], [1, 0, 1], [2, 0, 1], [3, 0, 1], [4, 0, 1], [5, 0, 1], [6, 0, 1], [7, 0, 1]], $visits['idle'], 'sans plan, chaque mois d\'une vente, en entier');
		$this->assertEquals([36, 22, 0], $visits['place'], 'sans plan, garée à sa place, sans traite');

	}

	/**
	 * Les semaines de la récolte (FLX-44, CHA-41) : une brouette par semaine, comptée une fois quelle que soit la culture,
	 * datée de son jeudi, qui la range dans son mois même à cheval sur deux, une culture sans récolte et une semaine hors
	 * de l'exercice ne comptant pas.
	 */
	public function testDepositsAreTheThursdaysOfTheHarvestWeeks(): void {

		$deposits = $this->run('
			const stage = sceneCreateStage();
			const plans = [{ series: [
				{ cultivations: [{ harvestWeeks: ["2025-W05", "2025-W09"] }, { harvestWeeks: null }] },
				{ cultivations: [{ harvestWeeks: ["2025-W09", "2024-W40"] }] }
			] }];

			emit(TownHarvest.getDeposits(plans, ["2025-01", "2025-02", "2025-03"], stage, 20).map(time => Math.round(time * 1000) / 1000));
		');

		// Le jeudi de la semaine 5 est le 30 janvier, celui de la semaine 9, du lundi 24 février, le 27
		$this->assertEquals([round((29.5 / 31) * 20, 3), round((1 + 26.5 / 28) * 20, 3)], $deposits, 'deux brouettes, chacune au jeudi de sa semaine');

	}

	/**
	 * Le tas et l'étal au fil d'un cycle : le tas monte de neuf caisses à chaque brouette, et perd chaque pile que le chargeur
	 * prend, au milieu de son geste (`TownPeople.getLoading()`). Sans les ancres des clients, il n'y a pas de vendeur pour
	 * garnir l'étal (`TownPeople.getStocking()`) : il reçoit toutes les caisses à l'arrivée du D, puis se vide jusqu'à la fin
	 * du mois qui suit.
	 */
	public function testHarvestPileAndStall(): void {

		$state = $this->run('
			const { van, harvest } = cycle(8, [.5, 1.5], 16000);
			const M = TownScene.MONTH;
			harvest.plan(van, () => null);
			const [first] = harvest.loads;
			const read = time => {
				const { pile, stall } = harvest.getState(time);
				return [pile, stall];
			};
			const [[firstTaken], [secondTaken]] = first.taken;

			emit({
				crates: first.crates,
				taken: first.taken.map(([, count]) => count),
				states: [read(.4 * M), read(.6 * M), read(1.6 * M), read(firstTaken - .01), read(firstTaken), read(secondTaken), read(first.arrival + .01), read(first.arrival + 1), read(4.5 * M), read(5 * M + .01)]
			});
		');

		$this->assertEquals(8, $state['crates'], 'deux mois à 16 000 € : quatre caisses par mois, huit au chargement');
		$this->assertEquals([4, 4], $state['taken'], 'huit caisses, deux piles portées à la main');
		$this->assertEquals([
			[0, 0],
			[9, 0],
			[18, 0],
			[18, 0],
			[14, 0],
			[10, 0],
			[10, 8],
			[10, 8],
			[10, 4],
			[10, 0]
		], $state['states'], 'le tas et l\'étal à chaque moment du cycle');

	}

	/**
	 * Garé, sans sortie ou avant la première, un véhicule a la caisse à plat, sans aucune valeur qui ne soit un nombre :
	 * en mouvement réduit, pour la camionnette garée, et pour le camion avant son premier départ. La remorque ne bouge pas
	 * non plus, mais son timon reste à l'attelage du tracteur, que l'échelle des deux modèles ne met pas à sa hauteur
	 * (`testTrailerDrawbarStaysOnTheHitch`) : elle garde le même tangage d'un bout à l'autre, et ne roule pas.
	 */
	public function testBodyStaysFlatWhenStill(): void {

		$flat = $this->run('
			const reduced = plan(false);
			const moving = plan();
			const boxes = key => TownVehicles.ROUTES[key].models.map(slug => common.index.models[slug].box);
			const bodies = [];

			for(let time = 0; time < treasury.months * treasury.monthLength; time += .5) {
				for(const key of Object.keys(reduced)) {
					bodies.push(TownVehicles.getBody(reduced[key], time, boxes(key)));
				}
				bodies.push(TownVehicles.getBody(moving.van, time, boxes("van")));
			}

			bodies.push(TownVehicles.getBody(moving.truck, moving.truck.trips[0].start - .01, boxes("truck")));

			const towed = bodies.filter(body => body.length > 1).map(([, values]) => values);
			emit({
				count: bodies.length,
				flat: bodies.every(([values]) => values.every(value => Number.isFinite(value) && value === 0)),
				towed: towed.length,
				still: towed.every(values => values.every(Number.isFinite) && values.every((value, index) => value === towed[0][index]) && values[1] === 0)
			});
		');

		$this->assertTrue($flat['count'] > 0 and $flat['flat'], 'chaque caisse est à plat, en nombres');
		$this->assertTrue($flat['towed'] > 0 and $flat['still'], 'la remorque garée ne bouge pas');

	}

	/**
	 * La caisse du camion se cabre quand il prend sa vitesse, pique du nez quand il la rend, plonge encore juste après
	 * l'arrêt et s'est reposée une seconde plus tard : lu sur l'avant et l'arrière de sa boite rendue.
	 */
	public function testBodyRearsDivesAndSettles(): void {

		$pitch = $this->run('
			const vehicles = mount(plan());
			const truck = vehicles.vehicles.truck;
			const [group] = vehicles.groups.truck;
			const [[rear], [nose]] = common.index.models.camion.box;
			const [go] = truck.trips;
			const ramp = go.run.ramp * go.run.duration;

			// La hauteur du nez au-dessus de l arrière, en mètres du plateau
			const rise = time => {
				vehicles.update(time);
				group.updateMatrixWorld(true);
				return group.localToWorld(new THREE.Vector3(nose, 0, 0)).y - group.localToWorld(new THREE.Vector3(rear, 0, 0)).y;
			};

			const end = go.start + go.duration;

			emit([rise(go.start + ramp / 2), rise(end - ramp / 2), rise(end + .1), rise(end + 1), rise(end + .0005) - rise(end - .0005)]);
		');

		[$leaving, $braking, $stopped, $settled, $jump] = $pitch;

		$this->assertTrue($leaving > 0.05, 'au départ, le nez se lève ('.round($leaving * 100, 1).' cm)');
		$this->assertTrue($braking < -0.05, 'au freinage, il plonge ('.round($braking * 100, 1).' cm)');
		$this->assertTrue($stopped < -0.05, 'juste après l\'arrêt, il plonge encore ('.round($stopped * 100, 1).' cm)');
		$this->assertTrue(abs($settled) < 0.02, 'une seconde plus tard, la caisse s\'est reposée ('.round($settled * 100, 1).' cm)');
		$this->assertTrue(abs($jump) < 0.02, 'à l\'instant de l\'arrêt, le nez ne saute pas, le rebond partant de zéro ('.round($jump * 100, 2).' cm en un millième de seconde)');

	}

	/**
	 * Joue `$scenario` sous node avec three, la paire commune et les fichiers du bourg chargés comme le navigateur les
	 * charge, et rend ce qu'il émet par `emit()`. Le scénario dispose d'une charge de quatre mois dont deux règlent un
	 * achat et un livre une vente, de `plan(isMoving, assets, hasPlan, harvest, drawnField)`, qui planifie ses véhicules comme `TownScene.draw()`, de `mount(planned)`, qui les monte
	 * sur la paire commune comme `TownScene.park()`, et de `getSpeeds(vehicle, from, to)`, la vitesse rendue d'un véhicule
	 * chaque centième de seconde entre deux instants, `[instant, m/s]`.
	 */
	private function run(string $scenario): array {

		$script = '
			const directory = '.json_encode(LIME_DIRECTORY).';
			const emit = value => process.stdout.write(JSON.stringify(Array.isArray(value) || typeof value === "object" ? value : [value]));

			// Les crochets de la cuisson font lire three en module ES, qu\'aucun package.json ne déclare tel
			require("node:module").register("file://" + directory + "/base/scene/bake/resolve.mjs");

			(async () => {
				const { readFileSync } = await import("node:fs");
				const vm = await import("node:vm");
				const THREE = await import("file://" + directory + "/base/scene/static/lib/three-0.170.0.module.min.js");
				const { sceneBuildModel } = await import("file://" + directory + "/base/scene/static/js/model.js");
				const { sceneCreateStage } = await import("file://" + directory + "/base/scene/static/js/stage.js");

				const load = file => readFileSync(directory + "/" + file);
				const bin = load("base/scene/static/model/models.bin");
				const common = { index: JSON.parse(load("base/scene/static/model/models.json").toString("utf8")), buffer: bin.buffer.slice(bin.byteOffset, bin.byteOffset + bin.byteLength) };

				const files = ["production/series/static/js/seriesSheet.js", "production/map/static/js/scene.js", "accounting/town/static/js/townMotion.js", "accounting/town/static/js/town.js", "accounting/town/static/js/townVehicles.js", "accounting/town/static/js/townCurves.js", "accounting/town/static/js/townPeople.js", "accounting/town/static/js/townField.js"];
				const source = files.map(file => load(file).toString("utf8")).join("\n");
				const context = vm.createContext({ window: {}, document: { addEventListener: () => {} }, console, clearTimeout, matchMedia: () => ({ matches: false }) });
				const { TownScene, TownPurchases, TownSales, TownMotion, TownRoads, TownVehicles, TownCoins, TownHarvest, TownField, TownPeople } = vm.runInContext(source + "\n;({ TownScene, TownPurchases, TownSales, TownMotion, TownRoads, TownVehicles, TownCoins, TownHarvest, TownField, TownPeople })", context);
				const baked = JSON.parse(load("accounting/town/static/model/models.json").toString("utf8")).models;

				const treasury = { monthLength: TownScene.MONTH, months: 4, coin: 100 };
				const zeros = [0, 0, 0, 0];
				const purchases = new TownPurchases([{ account: "60100000", label: "", family: "plants", in: zeros, out: [0, 500, 0, 300] }], treasury);
				const sold = [0, 0, 80, 0];
				const sales = new TownSales(Object.fromEntries(["plants", "products"].map(set => [set, { total: sold, top: [{ name: "Tomate", fqn: "tomate", months: sold }], others: { count: 0, months: zeros }, none: zeros }])), treasury);

				// Sans plan, le champ dessiné, sauf à dire `drawnField` à faux : un plan sans parcelle tracée. Le magasinier y est
				// posté comme dans la scène, parce que la palette ne quitte le hayon que dans ses mains (`TownPeople.bear()`)
				const plan = (isMoving = true, assets = [], hasPlan = true, harvest = new TownHarvest([], sales, treasury.monthLength), drawnField = hasPlan === false) => {
					const planned = TownVehicles.plan(purchases, sales, treasury.months, treasury.monthLength, isMoving, assets, hasPlan, harvest, drawnField, Array.from({ length: treasury.months }, (_, month) => "2026-"+ String(month + 1).padStart(2, "0")));
					TownPeople.bear(TownPeople.getPerson(TownPeople.CAST[TownPeople.TENDER], ...TownPeople.getPost(TownPeople.TENDER, slug => baked[slug]?.anchors ?? null), isMoving), planned, treasury.monthLength);
					return planned;
				};

				const townBin = load("accounting/town/static/model/models.bin");
				const town = { index: JSON.parse(load("accounting/town/static/model/models.json").toString("utf8")), buffer: townBin.buffer.slice(townBin.byteOffset, townBin.byteOffset + townBin.byteLength) };
				const build = slug => Object.hasOwn(town.index.models, slug) ? sceneBuildModel(THREE, town, slug) : null;

				const mount = planned => {
					const vehicles = new TownVehicles(THREE, () => new THREE.MeshBasicMaterial(), planned);
					vehicles.mount(sceneBuildModel, common, build);
					return vehicles;
				};

				// La camionnette d\'un exercice de `months` mois, avec ou sans plan, des ventes de `sold` euros chaque mois et une
				// brouette au tas à chaque mois de `deposits`, compté depuis 0
				const cycle = (months, deposits, sold = 8000) => {
					const year = { monthLength: TownScene.MONTH, months, coin: 100 };
					const nothing = Array(months).fill(0);
					const amounts = Array(months).fill(sold);
					const sales = new TownSales(Object.fromEntries(["plants", "products"].map(set => [set, { total: amounts, top: [{ name: "Tomate", fqn: "tomate", months: amounts }], others: { count: 0, months: nothing }, none: nothing }])), year);
					const harvest = new TownHarvest(deposits.map(month => month * TownScene.MONTH), sales, TownScene.MONTH);
					return { van: TownVehicles.plan(new TownPurchases([], year), sales, months, TownScene.MONTH, true, [], true, harvest).van, harvest, sales };
				};

				const getSpeeds = (vehicle, from, to) => Array.from({ length: Math.round((to - from) * 100) + 1 }, (_, step) => from + step / 100).map(time => {
					const [[x1, z1], [x2, z2]] = [time - .005, time + .005].map(moment => TownVehicles.placeAt(vehicle, moment)[0]);
					return [time, Math.hypot(x2 - x1, z2 - z1) / .01];
				});

				'.$scenario.'
			})().catch(error => {
				process.stderr.write(String(error.stack));
				process.exit(1);
			});
		';

		return \scene\NodeTest::run($this, $script, 'ce test éprouve les véhicules du bourg');

	}

}
