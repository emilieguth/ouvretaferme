<?php
namespace town;

/**
 * Les roues des véhicules du bourg (FLX-70), éprouvées sous node sur les fichiers servis et la paire commune, comme
 * `TownVehicles.update()` les pose, lues sur leurs matrices : le camion, la camionnette, le tracteur et sa remorque avec
 * un plan, le camion, la camionnette et le tracteur de la ferme sans plan. Les lois de la maquette du bourg : une roue
 * tourne de la distance roulée sur son rayon, les roues avant braquent de 3,4 fois le virage, à 0,55 rad au plus, et
 * seule la caisse tangue, les roues restant au sol.
 *
 * Lancement : dev/test package=town file=VehicleWheels
 */
class VehicleWheelsTest extends \Test {

	/**
	 * Chaque véhicule porte ses roues nommées par la cuisson, deux pièces par roue, le pneu et la jante, chacune sur son
	 * pivot : quatorze roues en tout, le tracteur, le camion et la camionnette quatre chacun, la remorque deux.
	 */
	public function testEveryVehicleMountsItsNamedWheels(): void {

		$result = $this->run('
			emit(Object.fromEntries(variants().map(([variant, vehicles]) => [variant, Object.fromEntries(Object.entries(vehicles.wheels).map(([key, models]) => [key, models.map(wheels => [...new Set(wheels.map(([, name]) => name))].sort().concat([wheels.length]))]))])));
		');

		$this->assertEquals([
			'avec plan' => [
				'truck' => [['roueARD', 'roueARG', 'roueAVD', 'roueAVG', 8]],
				'tractor' => [['roueARD', 'roueARG', 'roueAVD', 'roueAVG', 8], ['roueD', 'roueG', 4]],
				'van' => [['roueARD', 'roueARG', 'roueAVD', 'roueAVG', 8]]
			],
			'sans plan' => [
				'truck' => [['roueARD', 'roueARG', 'roueAVD', 'roueAVG', 8]],
				'tractor' => [['roueARD', 'roueARG', 'roueAVD', 'roueAVG', 8]],
				'van' => [['roueARD', 'roueARG', 'roueAVD', 'roueAVG', 8]]
			]
		], $result, 'Chaque modèle monte ses roues nommées, deux pièces par roue : 14 roues, 28 pièces avec plan');

	}

	/**
	 * Toutes les 0,02 s de l'exercice, chaque roue de chaque véhicule : son moyeu reste à sa place sous la caisse, à la
	 * hauteur de son rayon au-dessus du plateau, quel que soit le tangage ou le roulis de la caisse ; elle tourne de ce que
	 * le modèle a avancé, dans le sens où il avance, sans glisser, et ne tourne pas quand il ne bouge pas ; seules les roues
	 * avant braquent, du côté où le trajet tourne, à 0,55 rad au plus, et la borne est atteinte dans les virages.
	 */
	public function testWheelsRollOnTheGroundAndSteer(): void {

		$result = $this->run('
			const up = new THREE.Vector3(0, 1, 0);
			const center = new THREE.Vector3(), expected = new THREE.Vector3(), axle = new THREE.Vector3(), forward = new THREE.Vector3();
			const wheel = new THREE.Quaternion(), road = new THREE.Quaternion(), turn = new THREE.Quaternion();
			const previous = new Map();
			const result = { frames: 0, tilted: 0, still: 0, rolled: 0, lifted: 0, slip: 0, idle: 0, steer: 0, rear: 0, turning: 0, wrong: 0 };

			for(const [variant, vehicles] of variants()) {

				const end = TownScene.MONTH * months;

				for(let time = 0; time <= end; time += .02) {

					vehicles.update(time);
					result.frames++;

					for(const [key, models] of Object.entries(vehicles.wheels)) {

						const places = TownVehicles.placeAt(vehicles.vehicles[key], time);

						models.forEach((wheels, index) => {

							const group = vehicles.groups[key][index];
							const yaw = places[index][2];
							const origin = [group.position.x, group.position.z];

							if(Math.abs(group.rotation.x) > 1e-4 || Math.abs(group.rotation.z) > 1e-4) {
								result.tilted++;
							}

							road.setFromAxisAngle(up, yaw).invert();

							for(const [piece, name, pivot] of wheels) {

								piece.updateWorldMatrix(true, false);
								piece.getWorldPosition(center);

								// Le moyeu attendu : le pivot du modèle posé à plat sur le plateau, sous la caisse
								expected.copy(pivot).multiplyScalar(TownVehicles.SCALES[vehicles.vehicles[key].models[index]]).applyAxisAngle(up, yaw);
								expected.x += origin[0];
								expected.y += TownRoads.HEIGHT;
								expected.z += origin[1];
								result.lifted = Math.max(result.lifted, center.distanceTo(expected));

								// Le braquage et le roulement, lus dans le repère du plateau : l axe de la roue tourne autour de la
								// verticale du braquage, puis son avant autour de cet axe
								piece.getWorldQuaternion(wheel);
								wheel.premultiply(road);
								axle.set(0, 0, 1).applyQuaternion(wheel);
								const steer = Math.atan2(axle.x, axle.z);
								turn.setFromAxisAngle(up, -steer).multiply(wheel);
								forward.set(1, 0, 0).applyQuaternion(turn);
								const angle = Math.atan2(forward.y, forward.x);

								if(name.startsWith("roueAV")) {
									result.steer = Math.max(result.steer, Math.abs(steer));
								} else {
									result.rear = Math.max(result.rear, Math.abs(steer));
								}

								// Toutes les roues d un modèle tournent de la distance qu il roule sur son trajet, comme sur la maquette :
								// en virage, la roue du dehors parcourt un peu plus que celle du dedans, sans différentiel, et la remorque
								// glisse des quelques centimètres dont l attelage la recale quand le tracteur tangue (`hitch()`)
								const id = variant + key + index + name + piece.id;

								// Le roulement et l avance se comparent signés : une roue qui avance vers l avant du modèle, +x, tourne
								// dans le sens des aiguilles d une montre vue de +z. L avance est le chemin parcouru, de signe celui du
								// cap : une remorque en virage a un cap qui fait un angle avec son chemin, elle roule pourtant tout le chemin
								if(previous.has(id)) {
									const [lastAngle, lastX, lastZ, lastYaw] = previous.get(id);
									const spun = -Math.atan2(Math.sin(angle - lastAngle), Math.cos(angle - lastAngle)) * pivot.y * TownVehicles.SCALES[vehicles.vehicles[key].models[index]];
									const moved = Math.hypot(places[index][0] - lastX, places[index][1] - lastZ);
									const advance = moved * Math.sign((places[index][0] - lastX) * Math.cos(yaw) - (places[index][1] - lastZ) * Math.sin(yaw));
									result.slip = Math.max(result.slip, Math.abs(spun - advance));
									if(moved < 1e-9) {
										result.still++;
										result.idle = Math.max(result.idle, Math.abs(spun));
									} else {
										result.rolled++;
									}
									// Le côté du braquage : celui où le cap tourne en avançant, lu de l image d avant à celle d après pour
									// être centré sur l instant comme le virage que lit le braquage, et là où il se lit franchement
									const [nextX, nextZ, nextYaw] = TownVehicles.placeAt(vehicles.vehicles[key], time + .02)[index];
									const span = advance + Math.sign(advance) * Math.hypot(nextX - places[index][0], nextZ - places[index][1]);
									const bend = Math.atan2(Math.sin(nextYaw - lastYaw), Math.cos(nextYaw - lastYaw)) / span;
									if(name.startsWith("roueAV") && Math.abs(steer) > .05 && Math.abs(advance) > .001 && Math.abs(bend) > .05) {
										result.turning++;
										if(Math.sign(steer) !== Math.sign(bend)) {
											result.wrong++;
										}
									}
								}

								previous.set(id, [angle, places[index][0], places[index][1], yaw]);

							}

						});

					}

				}

			}

			emit(result);
		');

		if($this->assertDecorPresent(($result['tilted'] ?? 0) > 0 and ($result['still'] ?? 0) > 0 and ($result['rolled'] ?? 0) > 0 and ($result['turning'] ?? 0) > 0, 'des véhicules qui roulent, tournent, s\'arrêtent et dont la caisse tangue ('.json_encode($result).')') === FALSE) {
			return;
		}

		$this->assertTrue($result['lifted'] < .001, 'Chaque moyeu reste sous la caisse à la hauteur de son rayon, caisse inclinée ou non : '.round($result['lifted'], 4).' m d\'écart au plus, pour 1 mm');
		$this->assertTrue($result['slip'] < .01, 'Chaque roue tourne de ce que son modèle avance, dans son sens, sans glisser : '.round($result['slip'], 4).' m d\'écart au plus par image, pour 1 cm');
		$this->assertTrue($result['idle'] < 1e-6, 'Une roue arrêtée ne tourne pas : '.$result['idle'].' m par image au plus');
		$this->assertTrue($result['steer'] <= .55 + 1e-6 and $result['steer'] > .54, 'Les roues avant braquent jusqu\'à 0,55 rad dans les virages, sans le dépasser : '.round($result['steer'], 4).' rad au plus');
		$this->assertTrue($result['rear'] < 1e-6, 'Les roues arrière ne braquent pas : '.round($result['rear'], 6).' rad au plus');
		$this->assertEquals(0, $result['wrong'], 'Les roues avant braquent du côté où le trajet tourne, sur '.$result['turning'].' images en virage');

	}

	/**
	 * Monte les véhicules de deux charges, avec un plan qui fait sortir le tracteur et sa remorque, et sans plan, où le
	 * tracteur de la ferme fait le tour de son champ, puis joue `$scenario`, qui dispose de `variants()`, des paires
	 * `[variante, TownVehicles montés]`, de `months`, et rend son résultat par `emit()`.
	 */
	private function run(string $scenario): array {

		$script = '
			const directory = '.json_encode(LIME_DIRECTORY).';
			const emit = value => process.stdout.write(JSON.stringify(value));

			// Les crochets de la cuisson font lire three en module ES, qu\'aucun package.json ne déclare tel
			require("node:module").register("file://" + directory + "/base/scene/bake/resolve.mjs");

			(async () => {
				const { readFileSync } = await import("node:fs");
				const vm = await import("node:vm");
				const THREE = await import("file://" + directory + "/base/scene/static/lib/three-0.170.0.module.min.js");
				const { sceneBuildModel } = await import("file://" + directory + "/base/scene/static/js/model.js");

				const load = file => readFileSync(directory + "/" + file);
				const pair = file => {
					const bin = load(file + ".bin");
					return { index: JSON.parse(load(file + ".json").toString("utf8")), buffer: bin.buffer.slice(bin.byteOffset, bin.byteOffset + bin.byteLength) };
				};
				const common = pair("base/scene/static/model/models");
				const town = pair("accounting/town/static/model/models");
				const build = slug => Object.hasOwn(town.index.models, slug) ? sceneBuildModel(THREE, town, slug) : null;

				const files = ["production/series/static/js/seriesSheet.js", "production/map/static/js/scene.js", "accounting/town/static/js/townMotion.js", "accounting/town/static/js/town.js", "accounting/town/static/js/townVehicles.js", "accounting/town/static/js/townCurves.js", "accounting/town/static/js/townPeople.js", "accounting/town/static/js/townField.js"];
				const source = files.map(file => load(file).toString("utf8")).join("\n");
				const context = vm.createContext({ window: {}, document: { addEventListener: () => {} }, console, clearTimeout, matchMedia: () => ({ matches: false }) });
				const { TownScene, TownPurchases, TownSales, TownRoads, TownVehicles, TownHarvest } = vm.runInContext(source + "\n;({ TownScene, TownPurchases, TownSales, TownRoads, TownVehicles, TownHarvest })", context);

				// Quatre mois de mars à juin : un achat de 500 € en avril fait sortir le tracteur avec plan, des ventes chaque mois
				// et une brouette au tas les trois premiers font sortir la camionnette, et le tracteur de la ferme travaille au
				// champ chaque mois sans plan
				const months = 4;
				const calendar = Array.from({ length: months }, (_, month) => "2026-"+ String(month + 3).padStart(2, "0"));
				const treasury = { monthLength: TownScene.MONTH, months, coin: 100 };
				const zeros = Array(months).fill(0);
				const sold = Array(months).fill(8000);
				const purchases = new TownPurchases([{ account: "60100000", label: "", family: "plants", in: zeros, out: [0, 500, 0, 0] }], treasury);
				const sales = new TownSales(Object.fromEntries(["plants", "products"].map(set => [set, { total: sold, top: [{ name: "Tomate", fqn: "tomate", months: sold }], others: { count: 0, months: zeros }, none: zeros }])), treasury);
				const harvest = new TownHarvest([0, 1, 2].map(month => month * TownScene.MONTH), sales, TownScene.MONTH);

				const mount = (hasPlan, drawnField) => {
					const vehicles = new TownVehicles(THREE, () => new THREE.MeshBasicMaterial(), TownVehicles.plan(purchases, sales, months, TownScene.MONTH, true, [], hasPlan, harvest, drawnField, calendar));
					vehicles.mount(sceneBuildModel, common, build);
					return vehicles;
				};

				const variants = () => [["avec plan", mount(true, false)], ["sans plan", mount(false, true)]];

				'.$scenario.'
			})().catch(error => {
				process.stderr.write(String(error.stack));
				process.exit(1);
			});
		';

		return \scene\NodeTest::run($this, $script, 'ce test éprouve les roues des véhicules du bourg');

	}

}
