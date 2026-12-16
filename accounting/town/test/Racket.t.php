<?php
namespace town;

/**
 * La raquette du tracteur au hangar du stock, 13,5 m devant sa porte (`TownField.YARD`), et le tour du tracteur qui en
 * part (`TownVehicles.ROUTES.tractor`) restent à l'est de l'ilot du champ, que `TownField.getOutline()` cale à l'ouest de
 * la descente quel que soit le plan : aucune planche ne peut donc s'y trouver. La remorque s'y vide par la porte du
 * hangar, comme dans la maquette (POC annee.js:393-396) : ce qu'elle rapporte glisse jusqu'à la porte, puis entre. Le
 * tracteur reste sous le plafond de son allure.
 *
 * Le plan est écrit ici, au format de `\map\SceneLib::getByStructure()`, comme ceux de `Field.t.php` : aucune base n'est
 * lue.
 *
 * Lancement : dev/test package=town file=Racket
 */
class RacketTest extends \Test {

	// Le plafond de l'allure du tracteur, en m/s (décidé le 2026-10-28)
	private const float PACE = 25.8;

	// L'écart toléré au point visé, en mètres : le pas de lecture d'un vingtième de seconde, à l'allure de l'entrée
	private const float NEAR = .3;

	// Le plus long glissé de ce que la remorque rapporte jusqu'à la porte dans la maquette, en mètres : 13,52 m sur la 7,
	// relevé dans `window.__bourg` le 2026-10-30
	private const float POC_GLIDE = 13.5;

	public function testRacketAndTourStayEastOfTheField(): void {

		$result = $this->run('
			const banded = TownField.getBands(plans);
			const outline = TownField.getOutline(banded);
			const [, , , [racketX, , reach]] = TownField.getYard().squares;

			// Le tour du tracteur, ses points tous les 25 cm, de la demi-largeur de sa terre
			const { points, radius, width } = TownVehicles.ROUTES.tractor;
			const path = TownMotion.getPath(points, radius);
			const tour = Array.from({ length: Math.floor(path.length / .25) + 1 }, (_, step) => path.at(step * .25)[0]);

			emit({
				field: Math.max(...outline.ground.map(({ x }) => x)),
				racket: racketX - reach,
				tour: Math.min(...tour) - width / 2
			});
		');

		$round = fn(float $value) => round($value, 2);
		$field = $result['field'] ?? INF;

		$this->assertTrue(($result['racket'] ?? -INF) >= $field, 'la raquette du tracteur reste à l\'est du champ, son bord ouest à '.$round($result['racket'] ?? -INF).' pour un champ qui finit à '.$round($field));
		$this->assertTrue(($result['tour'] ?? -INF) >= $field, 'son tour aussi, à '.$round($result['tour'] ?? -INF));

	}

	/**
	 * Le tracteur vide sa remorque par la porte du hangar (`TownVehicles.SITES`, `door`) : la palette et l'équipement y
	 * passent, puis finissent dedans, la palette à `inside`, l'équipement à sa place (`STORE`). Rien ne reste dehors, contre
	 * le hangar. Le tour qui en part reste sous le plafond de son allure, `PACE`.
	 */
	public function testTrailerEmptiesThroughTheHangarDoor(): void {

		$result = $this->run('
			// Un exercice de quatre mois : des achats chaque mois, qui chargent une palette, et un équipement livré au mois 1,
			// que la remorque rapporte avec la palette
			const year = { monthLength: TownScene.MONTH, months: 4, coin: 100 };
			const zeros = [0, 0, 0, 0];
			const bought = new TownPurchases([{ account: "60100000", label: "", family: "plants", in: zeros, out: [500, 500, 500, 500] }], year);
			const selling = new TownSales(Object.fromEntries(["plants", "products"].map(set => [set, { total: zeros, top: [], others: { count: 0, months: zeros }, none: zeros }])), year);
			const equipment = [{ month: 1, label: "Installations techniques", value: 9000, equipment: true }];
			const harvest = new TownHarvest([], selling, TownScene.MONTH);
			const planned = bear(TownVehicles.plan(bought, selling, year.months, TownScene.MONTH, true, equipment, true, harvest, false, months.slice(0, year.months)));
			const vehicles = new TownVehicles(THREE, () => new THREE.MeshBasicMaterial(), planned);
			vehicles.mount(sceneBuildModel, common, build);

			// Ce que la remorque vide, lu tous les vingtièmes de seconde de son arrêt à sa raquette jusqu à ce que tout soit
			// entré : la palette et l équipement qui la quittent, à chaque instant où ils se voient
			const { GLIDE, SITES } = TownVehicles;
			const step = .05;
			const reads = vehicles.vehicles.tractor.cargo.map(({ park, unload }) => Array.from({ length: Math.round((unload + GLIDE - park) / step) }, (_, rank) => {
				vehicles.update(park + rank * step);
				const riding = vehicles.equipment;
				return {
					pallet: (vehicles.pallet !== null && vehicles.pallet.visible) ? [vehicles.pallet.position.x, vehicles.pallet.position.z] : null,
					riding: (riding === null || riding.visible === false) ? null : [riding.position.x, riding.position.z]
				};
			}));

			// Pour chaque objet, chargement par chargement où il se voit, son plus près de la porte et son dernier écart à sa
			// place au hangar, `to`
			const { cargo } = vehicles.vehicles.tractor;
			const gap = ([x, z], [toX, toZ]) => Math.hypot(x - toX, z - toZ);
			const passes = (name, to) => reads.map((read, index) => ({ seen: read.map(at => at[name]).filter(at => at !== null), to: to(cargo[index]) })).filter(({ seen }) => seen.length > 0).map(({ seen, to }) => ({
				door: Math.min(...seen.map(at => gap(at, SITES.door))),
				inside: gap(seen.at(-1), to)
			}));

			// L allure de croisière de chaque traite, la longueur roulée sur le temps passé hors des rampes de départ et d arrêt
			const pace = Math.max(...planned.tractor.trips.map(({ run }) => run.length / (run.duration * (1 - run.ramp))));

			emit({
				loads: reads.length,
				pallet: passes("pallet", () => SITES.inside),
				riding: passes("riding", ({ inside }) => inside),
				pace
			});
		');

		$round = fn(float $value) => round($value, 2);

		$this->assertTrue(($result['loads'] ?? 0) > 1, 'la remorque rapporte plus d\'un chargement ('.($result['loads'] ?? 0).')');

		foreach(['pallet' => 'la palette', 'riding' => 'l\'équipement'] as $name => $label) {

			$passes = $result[$name] ?? [];

			if($this->assertTrue(count($passes) > 0, $label.' se voit au vidage')) {
				$this->assertTrue(max(array_column($passes, 'door')) <= self::NEAR, $label.' passe à la porte du hangar, à '.$round(max(array_column($passes, 'door'))).' m au plus');
				$this->assertTrue(max(array_column($passes, 'inside')) <= self::NEAR, $label.' finit dedans, à '.$round(max(array_column($passes, 'inside'))).' m au plus');
			}

		}

		$this->assertTrue(($result['pace'] ?? INF) <= self::PACE, 'le tracteur ne roule qu\'à '.$round($result['pace'] ?? INF).' m/s au plus');

	}

	/**
	 * Le tracteur se range cap à l'est, sa remorque du côté de la porte du hangar, comme dans la maquette : ce qu'il
	 * rapporte glisse de la remorque à la porte sur `POC_GLIDE` au plus, sans passer au-dessus du tracteur ni de la
	 * camionnette, sur un exercice où la remorque rapporte une palette chaque mois et où la camionnette charge la récolte
	 * (décidé le 2026-10-30). Se lit tous les vingtièmes de seconde l'emprise au sol de ce qui glisse, sa boite, contre
	 * celles des véhicules posés au même instant.
	 */
	public function testUnloadGlidesBehindTheTractor(): void {

		$result = $this->run('
			const { pallet, equipment, vehicles } = unloading();
			const { GLIDE, SITES, SCALES } = TownVehicles;
			const models = common.index.models;
			const step = .05;

			// Le point le plus enfoncé dans la boite d un modèle posé en `[x, z, cap]`, positif quand il est dedans
			const into = ([x, z, yaw], slug, [pointX, pointZ]) => {
				const [dx, dz] = [(pointX - x) / SCALES[slug], (pointZ - z) / SCALES[slug]];
				const [u, w] = [dx * Math.cos(yaw) - dz * Math.sin(yaw), dx * Math.sin(yaw) + dz * Math.cos(yaw)];
				const [[west, , north], [east, , south]] = models[slug].box;
				return Math.min(u - west, east - u, w - north, south - w) * SCALES[slug];
			};

			const box = new THREE.Box3();
			const footprint = group => {
				box.setFromObject(group);
				return [box.min.x, (box.min.x + box.max.x) / 2, box.max.x].flatMap(x => [box.min.z, (box.min.z + box.max.z) / 2, box.max.z].map(z => [x, z]));
			};

			// Chaque vidage, de l arrêt du tracteur à l entrée au hangar : d où part ce qui glisse, et ce qu il survole
			const tractor = vehicles.vehicles.tractor;
			const van = vehicles.vehicles.van;
			const unloads = tractor.cargo.map(({ park, unload }) => {
				let from = null;
				let over = -Infinity;
				for(let rank = 0; rank < Math.round((unload + GLIDE - park) / step); rank++) {
					const time = park + rank * step;
					vehicles.update(time);
					const riding = [vehicles.pallet, vehicles.equipment].filter(group => group !== null && group.visible);
					const [tractorAt] = TownVehicles.placeAt(tractor, time);
					const [vanAt] = TownVehicles.placeAt(van, time);
					for(const group of riding) {
						from ??= [group.position.x, group.position.z];
						for(const point of footprint(group)) {
							over = Math.max(over, into(tractorAt, "tracteur", point), into(vanAt, "utilitaire", point));
						}
					}
				}
				return { glide: (from === null) ? null : Math.hypot(from[0] - SITES.door[0], from[1] - SITES.door[1]), over };
			});

			const [[, , yaw]] = TownVehicles.placeAt(tractor, tractor.cargo[0].park);

			emit({ unloads, heading: Math.cos(yaw), pallet, equipment });
		');

		$round = fn(float $value) => round($value, 2);
		$unloads = array_filter($result['unloads'] ?? [], fn(array $unload) => $unload['glide'] !== NULL);

		$this->assertTrue(($result['pallet'] ?? 0) > 1 and ($result['equipment'] ?? 0) > 0, 'la remorque rapporte des palettes et un équipement ('.($result['pallet'] ?? 0).' et '.($result['equipment'] ?? 0).')');
		$this->assertTrue(($result['heading'] ?? -1) > .99, 'le tracteur se range cap à l\'est ('.$round($result['heading'] ?? -1).')');

		if($this->assertTrue(count($unloads) > 1, 'ce qu\'elle rapporte se voit glisser')) {
			$glide = max(array_column($unloads, 'glide'));
			$over = max(array_column($unloads, 'over'));
			$this->assertTrue($glide <= self::POC_GLIDE, 'ce qu\'elle rapporte glisse de '.$round($glide).' m au plus jusqu\'à la porte');
			$this->assertTrue($over < 0, 'sans passer au-dessus du tracteur ni de la camionnette (à '.$round(-$over).' m de leurs boites au plus près)');
		}

	}

	/**
	 * La caisse de l'équipement et la palette passent la baie du hangar sans rien toucher (`TownVehicles.SITES`,
	 * `enter()`), sur un exercice qui livre les huit équipements (`DELIVERIES`) et une palette chaque mois, et où la
	 * camionnette charge la récolte : ni les vantaux à l'ouverture où ils sont à l'instant, ni le jambage et les murs, ni la
	 * camionnette, ni le tas de la récolte plein, ni les caisses déjà rangées, ni celui qui charge. Se lit toutes les 5 ms sur
	 * les sommets de ce qui glisse, dont l'emprise au sol est l'enveloppe convexe, contre chaque triangle du hangar qui en
	 * croise la hauteur, chaque pièce de la camionnette et l'enveloppe du tas. La caisse ne tient la baie que de face :
	 * entrée en biais, comme jusqu'au 2026-10-31, elle mordait le vantail replié de 1,09 m.
	 */
	public function testUnloadCrossesTheBayClear(): void {

		$result = $this->run('
			const year = { monthLength: TownScene.MONTH, months: 12, coin: 100 };
			const zeros = Array(12).fill(0);
			const sold = Array(12).fill(8000);
			const bought = new TownPurchases([{ account: "60100000", label: "", family: "plants", in: zeros, out: Array(12).fill(500) }], year);
			const selling = new TownSales(Object.fromEntries(["plants", "products"].map(set => [set, { total: sold, top: [{ name: "Tomate", fqn: "tomate", months: sold }], others: { count: 0, months: zeros }, none: zeros }])), year);
			const equipments = Array.from({ length: TownVehicles.DELIVERIES }, (_, month) => ({ month, label: "Matériel", value: 9000 - month, equipment: true }));
			const harvest = new TownHarvest([.5, 4.5, 8.5].map(month => month * TownScene.MONTH), selling, TownScene.MONTH);
			const planned = bear(TownVehicles.plan(bought, selling, year.months, TownScene.MONTH, true, equipments, true, harvest, false, months));
			const vehicles = new TownVehicles(THREE, () => new THREE.MeshBasicMaterial(), planned);
			vehicles.mount(sceneBuildModel, common, build);
			harvest.plan(planned.van, slug => town.index.models[slug]?.anchors ?? null);
			harvest.mount(THREE, sceneBuildModel, common, () => new THREE.MeshBasicMaterial());

			// Les sommets d un groupe, `[x, z, y]` du bourg, chaque instance comptée quand `all` le dit, et son emprise au sol
			const vertex = new THREE.Vector3();
			const instance = new THREE.Matrix4();
			const world = new THREE.Matrix4();
			const vertices = (group, all) => {
				group.updateMatrixWorld(true);
				const points = [];
				group.traverse(mesh => {
					if(mesh.isMesh !== true || mesh.visible === false) {
						return;
					}
					const position = mesh.geometry.attributes.position;
					const count = mesh.isInstancedMesh ? (all ? mesh.instanceMatrix.count : mesh.count) : 1;
					for(let rank = 0; rank < count; rank++) {
						if(mesh.isInstancedMesh) {
							mesh.getMatrixAt(rank, instance);
							world.multiplyMatrices(mesh.matrixWorld, instance);
						} else {
							world.copy(mesh.matrixWorld);
						}
						for(let index = 0; index < position.count; index++) {
							vertex.fromBufferAttribute(position, index).applyMatrix4(world);
							points.push([vertex.x, vertex.z, vertex.y]);
						}
					}
				});
				return points;
			};
			const hull = points => {
				const sorted = points.map(([x, z]) => [x, z]).sort((a, b) => a[0] - b[0] || a[1] - b[1]);
				const cross = (o, a, b) => (a[0] - o[0]) * (b[1] - o[1]) - (a[1] - o[1]) * (b[0] - o[0]);
				const half = list => list.reduce((kept, point) => {
					while(kept.length >= 2 && cross(kept.at(-2), kept.at(-1), point) <= 0) {
						kept.pop();
					}
					return [...kept, point];
				}, []);
				return [...half(sorted).slice(0, -1), ...half(sorted.slice().reverse()).slice(0, -1)];
			};

			// L écart de deux polygones convexes du sol, un triangle vu de côté n étant qu un segment, négatif quand ils se
			// recouvrent : le plus grand écart de leurs projections sur la normale de chacun de leurs bords
			const gap = (first, second) => Math.max(...[first, second].flatMap(polygon => polygon.map(([x, z], index) => {
				const [nextX, nextZ] = polygon[(index + 1) % polygon.length];
				return [nextZ - z, x - nextX];
			})).filter(([ax, az]) => Math.hypot(ax, az) > 1e-9).map(([ax, az]) => {
				const project = polygon => polygon.map(([x, z]) => (x * ax + z * az) / Math.hypot(ax, az));
				const [a, b] = [project(first), project(second)];
				return Math.max(Math.min(...b) - Math.max(...a), Math.min(...a) - Math.max(...b));
			}));

			// Les triangles du hangar dans son repère, `[x, y, z]`, les vantaux à part : ils glissent vers l ouest de `slide`
			// une fois ouverts, comme la scène les pousse (`TownField.update()`). Le fond de la porte se retire dès qu ils
			// s entrouvrent
			const { HANGAR, LEAVES, BACK } = TownField;
			const parts = sceneBuildModel(THREE, common, HANGAR.model).parts.filter(({ name }) => name !== BACK);
			const leftmost = name => Math.min(...parts.filter(part => part.name === name).map(({ geometry }) => {
				geometry.computeBoundingBox();
				return geometry.boundingBox.min.x;
			}));
			const slide = leftmost(LEAVES[1]) - leftmost(LEAVES[0]);
			const triangles = parts.flatMap(({ name, geometry }) => {
				const position = geometry.attributes.position;
				return Array.from({ length: position.count / 3 }, (_, rank) => ({
					kind: LEAVES.includes(name) ? "vantail" : "hangar",
					corners: [0, 1, 2].map(corner => [position.getX(3 * rank + corner), position.getY(3 * rank + corner), position.getZ(3 * rank + corner)])
				}));
			});
			const place = (open, [x, y, z], kind) => [HANGAR.at[0] + HANGAR.scale * (x - ((kind === "vantail") ? slide * open : 0)), HANGAR.at[1] + HANGAR.scale * z, HANGAR.scale * y];

			const pile = hull(harvest.meshes.pile.flatMap(mesh => vertices(mesh, true)));
			const nearest = {};
			const note = (key, value) => nearest[key] = Math.min(nearest[key] ?? Infinity, value);
			const [van] = vehicles.groups.van;

			// Celui qui charge (`TownPeople.POSTS`, `loader`), que `lane` longe : l emprise de la boite cuite de sa silhouette, à
			// la taille du bourg et tournée de son cap. Elle contient le corps au repos, bras compris, mais pas les gestes de
			// l attente, qui suivent l horloge de la page et non le temps de la scène
			const loader = TownPeople.plan(planned, slug => town.index.models[slug]?.anchors ?? null, year.months, TownScene.MONTH, true, undefined, harvest)[TownPeople.LOADER];
			const [[lowX, , lowZ], [highX, , highZ]] = common.index.models[TownPeople.CAST[TownPeople.LOADER]].box.map(corner => corner.map(value => value * TownPeople.SCALE));

			for(const { park, unload, equipment, pieces } of planned.tractor.cargo) {
				for(let step = 0; step < (unload + TownVehicles.GLIDE - park) / .005; step++) {
					const time = park + step * .005;
					vehicles.update(time);
					const open = TownVehicles.getHangarOpening(planned, time);
					const vanShapes = [];
					// Rien ne rend ici, et `update()` pose la place du groupe sans sa matrice : elle se rafraichit avant de lire ses
					// pièces, la mise à jour d une pièce ne remontant pas à son parent
					van.updateMatrixWorld(true);
					van.traverse(mesh => {
						if(mesh.isMesh && mesh.visible) {
							vanShapes.push(hull(vertices(mesh, false)));
						}
					});
					const stored = vehicles.stored.filter(({ group }) => group.visible).map(({ group }) => hull(vertices(group, false)));
					const { x, z, heading } = TownPeople.placeAt(loader, time);
					const body = [[lowX, lowZ], [highX, lowZ], [highX, highZ], [lowX, highZ]].map(([across, along]) => [x + across * Math.cos(heading) + along * Math.sin(heading), z - across * Math.sin(heading) + along * Math.cos(heading)]);
					const gliding = [["equipment", equipment ? vehicles.equipment : null], ["pallet", (pieces > 0) ? vehicles.pallet : null]];
					for(const [name, group] of gliding.filter(([, group]) => group !== null && group.visible)) {
						const points = vertices(group, false);
						const shape = hull(points);
						const [bottom, top] = [Math.min(...points.map(([, , y]) => y)), Math.max(...points.map(([, , y]) => y))];
						for(const { kind, corners } of triangles) {
							const placed = corners.map(corner => place(open, corner, kind));
							const heights = placed.map(([, , y]) => y);
							if(Math.max(...heights) > bottom && Math.min(...heights) < top) {
								note(name + "-" + kind, gap(shape, placed));
							}
						}
						vanShapes.forEach(vanShape => note(name + "-van", gap(shape, vanShape)));
						note(name + "-pile", gap(shape, pile));
						stored.forEach(storedShape => note(name + "-stored", gap(shape, storedShape)));
						note(name + "-loader", gap(shape, body));
					}
				}
			}

			const { cargo } = planned.tractor;
			emit({ nearest, equipment: cargo.filter(({ equipment }) => equipment).length, pallet: cargo.filter(({ pieces }) => pieces > 0).length });
		');

		$round = fn(float $value) => round($value, 3);
		$nearest = $result['nearest'] ?? [];

		$this->assertEquals(8, $result['equipment'] ?? NULL, 'la remorque rapporte les huit équipements de l\'exercice');
		$this->assertTrue(($result['pallet'] ?? 0) > 0, 'et des palettes');

		foreach(['equipment' => 'la caisse de l\'équipement', 'pallet' => 'la palette'] as $name => $label) {
			foreach(['vantail' => 'des vantaux repliés', 'hangar' => 'du jambage et des murs du hangar', 'van' => 'de la camionnette', 'pile' => 'du tas de la récolte', 'stored' => 'des caisses rangées', 'loader' => 'de celui qui charge'] as $obstacle => $what) {
				$value = $nearest[$name.'-'.$obstacle] ?? -INF;
				$this->assertTrue($value > 0, $label.' passe à '.$round($value).' m au plus près '.$what);
			}
		}

	}

	/**
	 * Au hangar, celui qui charge reste à l'intérieur du mur est tout l'exercice, soubassement et poteaux compris, d'un
	 * chargement d'une pile comme d'un chargement plein, jusqu'au poste où il tourne contre ce mur. Se lit sur les sommets de
	 * son modèle : quand il tourne, les coins de sa boite cuite balaient une place où aucun sommet ne passe. Les gestes de ses
	 * bras, qui ne se jouent que sous la scène, ne se lisent pas ici.
	 */
	public function testLoaderStaysInsideTheEastWall(): void {

		$result = $this->run('
			const { HANGAR, LEAVES, BACK } = TownField;
			const post = TownPeople.POSTS[TownPeople.LOADER];

			const points = sceneBuildModel(THREE, common, TownPeople.CAST[TownPeople.LOADER]).parts.flatMap(({ geometry }) => {
				const position = geometry.attributes.position;
				return Array.from({ length: position.count }, (_, index) => [position.getX(index), position.getY(index), position.getZ(index)].map(value => value * TownPeople.SCALE));
			});
			const height = Math.max(...points.map(([, y]) => y));

			// Le mur est au poste, sa face la plus avancée : ses triangles plats, de ce côté, au droit de ce poste et sous sa tête,
			// la charpente passant au-dessus
			const inner = Math.min(...sceneBuildModel(THREE, common, HANGAR.model).parts.filter(({ name }) => [...LEAVES, BACK].includes(name) === false).flatMap(({ geometry }) => {
				const position = geometry.attributes.position;
				return Array.from({ length: position.count / 3 }, (_, rank) => [0, 1, 2].map(corner => [HANGAR.at[0] + HANGAR.scale * position.getX(3 * rank + corner), HANGAR.scale * position.getY(3 * rank + corner), HANGAR.at[1] + HANGAR.scale * position.getZ(3 * rank + corner)]));
			}).filter(corners => {
				const [xs, ys, zs] = [0, 1, 2].map(axis => corners.map(corner => corner[axis]));
				return xs[0] > HANGAR.at[0] && Math.max(...xs) - Math.min(...xs) < 1e-3 && Math.min(...ys) < height && Math.min(...zs) < post.at[1] && Math.max(...zs) > post.at[1];
			}).map(([[x]]) => x));

			const reach = amount => {
				const year = { monthLength: TownScene.MONTH, months: 12, coin: 100 };
				const zeros = Array(12).fill(0);
				const sold = Array(12).fill(amount);
				const bought = new TownPurchases([{ account: "60100000", label: "", family: "plants", in: zeros, out: Array(12).fill(500) }], year);
				const selling = new TownSales(Object.fromEntries(["plants", "products"].map(set => [set, { total: sold, top: [{ name: "Tomate", fqn: "tomate", months: sold }], others: { count: 0, months: zeros }, none: zeros }])), year);
				const harvest = new TownHarvest([.5, 4.5, 8.5].map(month => month * TownScene.MONTH), selling, TownScene.MONTH);
				const planned = bear(TownVehicles.plan(bought, selling, year.months, TownScene.MONTH, true, [], true, harvest, false, months));
				harvest.plan(planned.van, slug => town.index.models[slug]?.anchors ?? null);
				const loader = TownPeople.plan(planned, slug => town.index.models[slug]?.anchors ?? null, year.months, TownScene.MONTH, true, undefined, harvest)[TownPeople.LOADER];
				let east = -Infinity;
				for(let time = 0; time < year.months * TownScene.MONTH; time += .02) {
					const { x, z, heading } = TownPeople.placeAt(loader, time);
					const [cos, sin] = [Math.cos(heading), Math.sin(heading)];
					points.forEach(([across, , along]) => east = Math.max(east, x + across * cos + along * sin));
				}
				return { away: loader.away.length, most: Math.max(...planned.van.crates), east };
			};

			emit({ inner, hand: reach(8000), full: reach(40000) });
		');

		$this->assertTrue(($result['hand']['away'] ?? 0) > 0, 'à 8 000 € par mois, il charge à la main');
		$this->assertEquals(8, $result['full']['most'] ?? NULL, 'à 40 000 € par mois, il charge huit caisses, le plus qu\'un chargement porte');

		foreach(['hand' => 'à la main', 'full' => 'au chargement plein'] as $name => $label) {
			$east = $result[$name]['east'] ?? INF;
			$this->assertTrue($east < ($result['inner'] ?? -INF), 'celui qui charge '.$label.' reste à l\'intérieur du mur est ('.$east.' contre '.($result['inner'] ?? -INF).')');
		}

	}

	/**
	 * `enter()` fait passer par `lane` ce qui se range à l'est de `aside`. La palette n'a rien à y faire : ce détour la mène
	 * vers les caisses rangées, sans qu'aucun écart à un obstacle ne le dise tant qu'il reste large.
	 */
	public function testPalletGoesInsideWithoutLane(): void {

		$result = $this->run('
			const { inside, lane } = TownVehicles.SITES;
			TownVehicles.enter(inside, 1, new THREE.Vector3());
			emit({ lane: TownVehicles.entries.get(inside).points.some(([x, z]) => x === lane[0] && z === lane[1]) });
		');

		$this->assertFalse($result['lane'] ?? TRUE, 'la palette va d\'`aside` à `inside` sans passer par `lane` : `inside` reste à l\'ouest d\'`aside`, ou sur sa ligne');

	}

	/**
	 * Aucun véhicule ne se gare dans l'axe de la porte du hangar, que tient sa desserte jusqu'à la route
	 * (`TownField.getYard()`, de la largeur `YARD.width`) : ni l'attelage à son repos dans la raquette, ni aucun véhicule
	 * arrêté, si brièvement que ce soit, sur le même exercice : une halte d'un instant dans l'axe y laisserait la palette
	 * passer au travers (décidé le 2026-10-30). Seule la camionnette s'y arrête, portes arrière dans la baie, le temps du
	 * chargement : elle s'y tient tout entière à l'est de l'axe de la porte, la moitié que laissent les vantaux repliés, et
	 * en repart avant que la remorque y fasse glisser ce qu'elle rapporte (`testUnloadGlidesBehindTheTractor()`, décidé le
	 * 2026-10-31).
	 */
	public function testNothingParksInTheHangarDoorway(): void {

		$result = $this->run('
			const { vehicles } = unloading();
			const { SCALES, ROUTES } = TownVehicles;
			const models = common.index.models;
			const { lane } = TownField.getYard();
			const reach = TownField.YARD.width / 2;
			const step = .05;

			// L écart d un point à la desserte, segment par segment
			const toLane = ([x, z]) => Math.min(...lane.slice(1).map(([toX, toZ], index) => {
				const [fromX, fromZ] = lane[index];
				const [dx, dz] = [toX - fromX, toZ - fromZ];
				const share = Math.max(0, Math.min(1, ((x - fromX) * dx + (z - fromZ) * dz) / (dx * dx + dz * dz)));
				return Math.hypot(x - fromX - share * dx, z - fromZ - share * dz);
			}));

			// Les coins et les milieux des bords d un modèle posé en `[x, z, cap]`
			const rim = ([x, z, yaw], slug) => {
				const [[west, , north], [east, , south]] = models[slug].box;
				return [west, (west + east) / 2, east].flatMap(u => [north, (north + south) / 2, south].map(w => [x + (u * Math.cos(yaw) + w * Math.sin(yaw)) * SCALES[slug], z + (w * Math.cos(yaw) - u * Math.sin(yaw)) * SCALES[slug]]));
			};

			// Pour chaque véhicule, chacun de ses arrêts, et leur plus près de la desserte, hors du chargement de la camionnette
			// à la porte, dont se lit à part le bord le plus à l ouest
			const [doorX] = lane[0];
			const [dockX, dockZ] = ROUTES.van.points[ROUTES.van.cusps[1]];
			const docked = ([x, z]) => Math.hypot(x - dockX, z - dockZ) < .01;
			let dock = Infinity;
			const end = 12 * TownScene.MONTH;
			const parked = Object.fromEntries(["tractor", "van", "truck"].map(name => {
				const vehicle = vehicles.vehicles[name];
				const slugs = ROUTES[name].models;
				let since = 0;
				let nearest = Infinity;
				let previous = TownVehicles.placeAt(vehicle, 0);
				for(let time = step; time <= end; time += step) {
					const poses = TownVehicles.placeAt(vehicle, time);
					const still = poses.every((pose, index) => pose.every((value, axis) => Math.abs(value - previous[index][axis]) < 1e-6));
					since = still ? since + step : 0;
					if(since > 0 && name === "van" && docked(poses[0])) {
						dock = Math.min(dock, ...rim(poses[0], slugs[0]).map(([x]) => x - doorX));
					} else if(since > 0) {
						nearest = Math.min(nearest, ...poses.slice(0, slugs.length).flatMap((pose, index) => rim(pose, slugs[index]).map(toLane)));
					}
					previous = poses;
				}
				return [name, nearest - reach];
			}));

			emit({ ...parked, dock });
		');

		foreach(['tractor' => 'l\'attelage', 'van' => 'la camionnette', 'truck' => 'le camion'] as $name => $label) {
			$this->assertTrue(($result[$name] ?? -INF) > 0, $label.', à l\'arrêt, reste hors de l\'axe de la porte ('.round($result[$name] ?? -INF, 2).' m de la desserte au plus près)');
		}

		$dock = $result['dock'] ?? -INF;
		$this->assertTrue(is_finite($dock), 'la camionnette s\'arrête à la porte pour charger');
		$this->assertTrue($dock > 0, 'la camionnette charge tout entière à l\'est de l\'axe de la porte (à '.round($dock, 2).' m de lui au plus près)');

	}

	/**
	 * Joue `$scenario` sous node avec les fichiers du bourg et du plan chargés comme le navigateur les charge, et rend ce
	 * qu'il émet par `emit()`. Le scénario reçoit `plans`, un exercice d'une saison, et `months`, ses mois.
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
				const read = file => readFileSync(directory + "/" + file).toString("utf8");
				const THREE = await import("file://" + directory + "/base/scene/static/lib/three-0.170.0.module.min.js");
				const { sceneBuildModel } = await import("file://" + directory + "/base/scene/static/js/model.js");

				// Les modèles de la paire commune et ceux du bourg, que monte le tracteur et ce qu\'il rapporte
				const pair = file => { const bin = readFileSync(directory + "/" + file + ".bin"); return { index: JSON.parse(read(file + ".json")), buffer: bin.buffer.slice(bin.byteOffset, bin.byteOffset + bin.byteLength) }; };
				const common = pair("base/scene/static/model/models");
				const town = pair("accounting/town/static/model/models");
				const build = slug => Object.hasOwn(town.index.models, slug) ? sceneBuildModel(THREE, town, slug) : null;

				const files = ["base/scene/static/js/plan.js", "production/series/static/js/seriesSheet.js", "production/map/static/js/scene.js", "production/map/static/js/sceneDecor.js", "accounting/town/static/js/townMotion.js", "accounting/town/static/js/town.js", "accounting/town/static/js/townVehicles.js", "accounting/town/static/js/townCurves.js", "accounting/town/static/js/townPeople.js", "accounting/town/static/js/townField.js", "accounting/town/static/js/townDecor.js"];
				const context = vm.createContext({ window: {}, document: { addEventListener: () => {}, createElement: () => ({ getContext: () => ({}) }) }, console, clearTimeout, structuredClone, matchMedia: () => ({ matches: false }) });
				const { TownField, TownMotion, TownVehicles, TownScene, TownPurchases, TownSales, TownHarvest, TownPeople } = vm.runInContext(files.map(read).join("\n") + "\n;({ TownField, TownMotion, TownVehicles, TownScene, TownPurchases, TownSales, TownHarvest, TownPeople })", context);

				// Le magasinier posté comme dans la scène : la palette ne quitte le hayon que dans ses mains (`TownPeople.bear()`)
				const bear = planned => {
					TownPeople.bear(TownPeople.getPerson(TownPeople.CAST[TownPeople.TENDER], ...TownPeople.getPost(TownPeople.TENDER, () => null), true), planned, TownScene.MONTH);
					return planned;
				};

				// Une parcelle de 100 m sur 100 et deux planches
				const season = 2026;
				const months = Array.from({ length: 12 }, (_, month) => season + "-" + String(month + 1).padStart(2, "0"));
				const plan = () => {
					const [lng0, lat0] = [3.1, 45.6];
					const kx = 111320 * Math.cos(lat0 * Math.PI / 180);
					const ky = 110540;
					const at = (x, n) => [lng0 + x / kx, lat0 + n / ky];
					const rows = Array.from({ length: 2 }, (_, index) => index);
					return {
						version: 2, structure: 1, name: null, season, center: [lng0, lat0],
						zones: [{ id: 1, name: "Parcelle", area: 10000, coordinates: [at(-50, -50), at(50, -50), at(50, 50), at(-50, 50), at(-50, -50)] }],
						plots: [{ id: 1, name: null, zone: 1, zoneFill: true, mode: "open-field", decorGreenhouse: "straight", length: null, width: null, area: 10000, coordinates: null }],
						beds: rows.map(index => ({ id: index + 1, name: String(index + 1), plot: 1, zoneFill: false, plotFill: false, length: 10, width: 80, alleyWidth: 40 })),
						bedsDrawn: rows.map(index => ({ bed: index + 1, plot: 1, season, corner: at(-40 + index * 1.2, -30), angle: Math.PI / 2 })),
						layers: [],
						decor: [],
						buildings: [],
						terrain: { grass: "tender", soil: "loam" },
						places: [{ id: 1, bed: 1, series: 1, length: 10 }],
						series: [{ id: 1, name: "Laitue", season, cycle: "annual", status: "open", start: season + "-04-01", stop: season + "-07-31", cultivations: [{ id: 1, fqn: "laitue", plant: "Laitue", color: "#9cc45a", varieties: [], startAction: "planting", harvested: 0, unit: "kg", harvestWeeks: [], harvestWeeksExpected: [season + "-W26"], harvestDone: false }] }],
						actions: [],
						columns: { tasks: ["id", "series", "cultivation", "action", "plannedWeek", "doneWeek", "doneDate", "done", "harvest", "harvestUnit"], harvests: ["date", "series", "cultivation", "quantity", "unit"], crew: ["date", "members"] },
						tasks: [], harvests: [], crew: Array.from({ length: 12 }, (_, month) => [season + "-" + String(month + 1).padStart(2, "0") + "-15", 9])
					};
				};

				const plans = [plan()];

				// Un exercice de douze mois : des achats chaque mois, qui chargent une palette, un équipement livré au mois 1,
				// et des ventes et des récoltes qui font charger la camionnette au seuil du hangar tous les quatre mois
				const unloading = () => {
					const year = { monthLength: TownScene.MONTH, months: 12, coin: 100 };
					const zeros = Array(12).fill(0);
					const sold = Array(12).fill(8000);
					const bought = new TownPurchases([{ account: "60100000", label: "", family: "plants", in: zeros, out: Array(12).fill(500) }], year);
					const selling = new TownSales(Object.fromEntries(["plants", "products"].map(set => [set, { total: sold, top: [{ name: "Tomate", fqn: "tomate", months: sold }], others: { count: 0, months: zeros }, none: zeros }])), year);
					const equipment = [{ month: 1, label: "Installations techniques", value: 9000, equipment: true }];
					const harvest = new TownHarvest([.5, 4.5, 8.5].map(month => month * TownScene.MONTH), selling, TownScene.MONTH);
					const planned = bear(TownVehicles.plan(bought, selling, year.months, TownScene.MONTH, true, equipment, true, harvest, false, months));
					const vehicles = new TownVehicles(THREE, () => new THREE.MeshBasicMaterial(), planned);
					vehicles.mount(sceneBuildModel, common, build);
					const { cargo } = vehicles.vehicles.tractor;
					return { vehicles, pallet: cargo.filter(({ pieces }) => pieces > 0).length, equipment: cargo.filter(({ equipment }) => equipment).length };
				};

				'.$scenario.'
			})().catch(error => {
				process.stderr.write(String(error.stack));
				process.exit(1);
			});
		';

		return \scene\NodeTest::run($this, $script, 'ce test éprouve le bourg');

	}

}
