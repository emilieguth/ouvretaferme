<?php
namespace town;

/**
 * Les piles des lieux et le cochon, éprouvés sous node sur les fichiers servis : `TownCoins` monté sur deux lieux dont
 * les flux sont écrits ici, les clients et le dépôt, qui versent l'un et l'autre depuis leur pile, et `TownPiggyBank`
 * sur un modèle réduit à ce qu'il lit. Les valeurs de la maquette du bourg (`piles.js`, `tirelire.js`, `monde.js`,
 * `camera.js`) sont recopiées là où elles servent de référence.
 *
 * Lancement : dev/test package=town file=Piles
 */
class PilesTest extends \Test {

	/**
	 * Le cochon se tourne de trois quarts vers la caméra de départ, comme dans la maquette : l'angle entre son groin et
	 * la direction d'où regarde la caméra, dans le plan du sol, est celui de la maquette à un degré près.
	 */
	public function testPigTurnsThreeQuartersToTheStartCamera(): void {

		$angles = $this->run('
			// Le groin du modèle regarde vers +x : tourné de `turn`, il regarde vers (cos, -sin) du plateau
			const snout = turn => [Math.cos(turn), -Math.sin(turn)];
			const angle = ([x1, z1], [x2, z2]) => Math.acos((x1 * x2 + z1 * z2) / Math.hypot(x1, z1) / Math.hypot(x2, z2)) * 180 / Math.PI;

			// La maquette regarde depuis l azimut de 8° (`camera.js`) et tourne son cochon de -40° (`monde.js`)
			const mockup = 8 * Math.PI / 180;
			const away = TownScene.getDirection(THREE, "start");

			emit({ mockup: angle(snout(-40 * Math.PI / 180), [Math.sin(mockup), Math.cos(mockup)]), town: angle(snout(TownScene.PIG_TURN), [away.x, away.z]) });
		');

		$this->assertTrue(abs($angles['town'] - $angles['mockup']) <= 1, 'le groin fait avec la caméra de départ l\'angle de la maquette ('.round($angles['town'], 1).'° pour '.round($angles['mockup'], 1).'°)');

	}

	/**
	 * Le cochon plein est à la taille de la maquette, qui monte le même modèle : 1,08 (`tirelire.js`), et c'est aussi
	 * sa borne haute.
	 */
	public function testPigIsFullAtTheMockupSize(): void {

		$sizes = $this->run('
			emit({ full: TownScene.PIG_FULL, bounds: TownScene.PIG_BOUNDS });
		');

		$this->assertEquals(1.08, $sizes['full'], 'le cochon plein est à la taille de la maquette');
		$this->assertEquals([0.4, 1.08], $sizes['bounds'], 'sa taille va de 0,4 à celle du cochon plein');

	}

	/**
	 * Une pièce qui entre fait rebondir la panse, une qui sort secoue les flancs, l'une ou l'autre fouette la queue, et
	 * tout s'éteint deux secondes après. Sous `prefers-reduced-motion`, rien ne bouge.
	 */
	public function testPigWavesAfterACoinOnlyWhenTheSceneMoves(): void {

		$waves = $this->run('
			const bank = moving => {
				const piggy = new TownPiggyBank(THREE, { CSS2DObject: THREE.Object3D }, { parts: [], pivots: { girouette: [0, 0, 0] }, anchors: {}, h: 10, d: 14 }, [[-7, 0, -4], [7, 10, 6]], () => null, "Trésorerie", moving);
				piggy.passages = [[10], [20]];
				return piggy;
			};
			const read = (piggy, time) => {
				piggy.update(1, 0, time);
				return [piggy.root.scale.x, piggy.root.scale.y, piggy.tail.rotation.z].map(value => Math.round(value * 1e6) / 1e6);
			};

			const moving = bank(true);
			const still = bank(false);

			emit({
				rest: read(moving, 5),
				entry: read(moving, 10.1),
				exit: read(moving, 20.03),
				late: read(moving, 12.5),
				still: [read(still, 10.1), read(still, 20.03)],
				stillRest: read(still, 5)
			});
		');

		[$width, $height, $tail] = $waves['rest'];

		$this->assertTrue($waves['entry'][1] !== $height and $waves['entry'][2] !== $tail, 'une pièce entrée fait rebondir la panse et fouetter la queue');
		$this->assertTrue($waves['exit'][0] !== $width and $waves['exit'][2] !== $tail, 'une pièce sortie secoue les flancs et fouette la queue');
		$this->assertEquals($waves['rest'], $waves['late'], 'deux secondes après sa pièce, l\'onde est éteinte');
		$this->assertEquals([$waves['stillRest'], $waves['stillRest']], $waves['still'], 'sous prefers-reduced-motion, les pièces ne font rien bouger');

	}

	/**
	 * Une pile se compte en rejouant ses trajets : une pièce qui en part la baisse, une qui y arrive la monte. Elle
	 * commence l'exercice à son creux, d'où son plus bas vaut zéro, et ne se vide jamais en dessous.
	 */
	public function testPileStartsAtItsLowestAndNeverGoesBelowZero(): void {

		$piles = $this->run('
			const coins = create();
			const pile = coins.piles.find(pile => pile.place === "customers");
			const times = Array.from({ length: 2400 }, (_, index) => index * 12 * TownScene.MONTH / 2400);
			const counts = times.map(time => coins.getCount(pile, time));
			const sale = coins.trips.find(trip => trip.place === "customers" && trip.entering);
			const across = time => coins.getCount(pile, time - .001) - coins.getCount(pile, time + .001);
			emit({ initial: pile.initial, low: Math.min(...counts), departures: pile.departures.length, arrivals: pile.arrivals.length, leaves: across(sale.start) });
		');

		$this->assertTrue($piles['departures'] > 0 and $piles['arrivals'] > 0, 'la pile des clients voit partir et arriver des pièces');
		$this->assertTrue($piles['initial'] > 0, 'elle commence l\'exercice au-dessus de zéro, ses ventes partant avant que rien n\'arrive');
		$this->assertEquals(0, $piles['low'], 'à son plus bas, elle est vide, sans jamais passer en dessous');
		$this->assertEquals(1, $piles['leaves'], 'une vente baisse la pile dès que sa pièce en part');

	}

	/**
	 * La pile d'un lieu porte au moins une pièce quand son étiquette montre un montant, même vidée par ses trajets :
	 * celle du dépôt comme celle des clients, tous les lieux versant depuis leur pile.
	 */
	public function testCoinsGlowLikeTheMockupsGold(): void {

		$glow = $this->run('
			create();
			const coin = materials.filter(([color]) => [0, 1, 2].includes(color));
			emit({ coin: [...new Set(coin.map(asked => JSON.stringify(asked)))].map(asked => JSON.parse(asked)), others: materials.some(([color, , glow]) => [0, 1, 2].includes(color) === false && glow !== undefined), glow: TownCoins.GLOW });
		');

		$this->assertEquals(['emissive' => '#7a4a00', 'emissiveIntensity' => 0.35], $glow['glow'], 'l\'éclat de l\'or est celui de la maquette');
		$this->assertEquals([[0, NULL, $glow['glow']], [1, NULL, $glow['glow']], [2, NULL, $glow['glow']]], $glow['coin'], 'chaque couleur de la pièce prend une matière qui luit, sans plan de coupe');
		$this->assertFalse($glow['others'], 'les socles des piles ne luisent pas');

	}

	public function testShownPlaceKeepsOneCoin(): void {

		$shown = $this->run('
			const coins = create({ customers: [[0, 0], [0, 0]], suppliers: [[0, 0], [0, 0]] });
			const counted = isShown => {
				coins.update(1, pig, place => isShown);
				return { drawn: coins.meshes[0].count, clickable: coins.getTargets().length };
			};
			emit({ shown: counted(true), hidden: counted(false) });
		');

		$this->assertEquals(['drawn' => 2, 'clickable' => 4], $shown['shown'], 'une pièce sur la pile des clients et une sur celle du dépôt quand leur étiquette montre un montant ; les deux socles et les deux pièces se cliquent');
		$this->assertEquals(['drawn' => 0, 'clickable' => 2], $shown['hidden'], 'aucune pièce sur une pile vide, seul son socle se clique');

	}

	/**
	 * La pièce qui tombe sur une pile tasse la colonne du dessus, et elle seule, le temps du tassement.
	 */
	public function testOnlyTheTopColumnSquashes(): void {

		$squash = $this->run('
			const coins = create({ customers: [[0, 0], [60, 0]], suppliers: [[0, 0], [0, 0]] });
			const pile = coins.piles.find(pile => pile.place === "customers");
			const matrix = new THREE.Matrix4();
			const position = new THREE.Vector3();
			const rotation = new THREE.Quaternion();
			const size = new THREE.Vector3();

			const columns = time => {
				coins.update(time, pig, () => false);
				const count = Math.min(pile.max, coins.getCount(pile, time));
				return Array.from({ length: count }, (_, slot) => {
					coins.meshes[0].getMatrixAt(slot, matrix);
					matrix.decompose(position, rotation, size);
					return [Math.floor(slot / TownScene.PILE_HEIGHT), Math.round(size.y * 1e4) / 1e4];
				});
			};

			const last = pile.arrivals[pile.arrivals.length - 1];
			const arrived = columns(last + .05);

			emit({ top: Math.floor((arrived.length - 1) / TownScene.PILE_HEIGHT), arrived, later: columns(last + 5) });
		');

		$top = $squash['top'];

		$this->assertTrue($top > 0, 'la pile a plusieurs colonnes');
		$this->assertTrue(count(array_filter($squash['arrived'], fn($coin) => $coin[0] === $top and $coin[1] < 1)) > 0, 'la colonne du dessus tasse sous la pièce qui tombe');
		$this->assertEquals([], array_values(array_filter($squash['arrived'], fn($coin) => $coin[0] !== $top and $coin[1] != 1)), 'les autres colonnes ne bougent pas');
		$this->assertEquals([], array_values(array_filter($squash['later'], fn($coin) => $coin[1] != 1)), 'le tassement fini, toutes les pièces sont à plat');

	}

	/**
	 * Une pile s'arrête à ses colonnes pleines, seize pièces sur dix-neuf colonnes, quel que soit ce qu'elle reçoit.
	 */
	public function testPileStopsAtItsColumns(): void {

		$ceiling = $this->run('
			const coins = create({ customers: [[0, 0], [500, 0]], suppliers: [[0, 0], [0, 0]] });
			const pile = coins.piles.find(pile => pile.place === "customers");
			coins.update(2 * TownScene.MONTH - .001, pig, () => true);
			emit({ max: pile.max, reach: pile.reach, step: TownScene.PILE_STEP });
		');

		$this->assertEquals(304, $ceiling['max'], 'la pile s\'arrête à 19 colonnes de 16 pièces');
		$this->assertEquals(2 * $ceiling['step'], $ceiling['reach'], 'son socle couvre la seconde couronne');

	}

	/**
	 * La pièce versée par un lieu part de sa pile, celle du dépôt comme celle des clients, et toute pièce reçue finit
	 * sur la pile de son lieu.
	 */
	public function testCoinLeavesAndReachesItsPile(): void {

		$trips = $this->run('
			const coins = create({ customers: [[3, 0], [0, 0]], suppliers: [[3, 0], [2, 0]] });
			const matrix = new THREE.Matrix4();
			const position = new THREE.Vector3();

			// La pièce en route, au départ de son trajet ou juste avant d arriver : les piles sont vides, elle est la
			// seule posée
			const at = (trip, time) => {
				const counts = Object.fromEntries(coins.piles.map(pile => [pile.place, pile.initial]));
				coins.piles.forEach(pile => pile.initial = -1e6);
				coins.update(time, pig, () => false);
				coins.piles.forEach(pile => pile.initial = counts[pile.place]);
				const index = coins.trips.filter(other => other.start <= time && time - other.start < other.route.duration).indexOf(trip);
				coins.meshes[0].getMatrixAt(index, matrix);
				return position.setFromMatrixPosition(matrix).toArray();
			};
			const near = (point, [x, z], reach) => Math.hypot(point[0] - x, point[2] - z) <= reach;

			const first = place => coins.trips.find(trip => trip.place === place && trip.entering);
			const out = coins.trips.find(trip => trip.place === "suppliers" && trip.entering === false);
			const places = Object.fromEntries(["customers", "suppliers"].map(place => [place, TownScene.PLACES[place]]));

			emit({
				customers: near(at(first("customers"), first("customers").start + .001), places.customers.pile, TownScene.PILE_STEP * 2),
				suppliers: near(at(first("suppliers"), first("suppliers").start + .001), places.suppliers.pile, TownScene.PILE_STEP * 2),
				arrival: near(at(out, out.start + out.route.duration - .001), places.suppliers.pile, TownScene.PILE_STEP * 2)
			});
		');

		$this->assertTrue($trips['customers'], 'une vente part de la pile des clients');
		$this->assertTrue($trips['suppliers'], 'un remboursement du dépôt part de sa pile');
		$this->assertTrue($trips['arrival'], 'un paiement au dépôt finit sur sa pile');

	}

	/**
	 * Un paiement au dépôt monte sa pile, et un remboursement du dépôt la baisse dès que sa pièce en part : la pile
	 * suit le net du lieu.
	 */
	public function testRefundLowersTheDepotPile(): void {

		$depot = $this->run('
			const coins = create({ customers: [[0, 0], [0, 0]], suppliers: [[0, 2], [3, 0]] });
			const pile = coins.piles.find(pile => pile.place === "suppliers");
			const refund = coins.trips.find(trip => trip.place === "suppliers" && trip.entering);
			const count = time => coins.getCount(pile, time);
			emit({
				departures: pile.departures.length,
				arrivals: pile.arrivals.length,
				refund: [count(refund.start - .001), count(refund.start + .001), count(refund.start + refund.route.duration + .001)]
			});
		');

		$this->assertEquals(2, $depot['departures'], 'les deux remboursements du dépôt partent de sa pile');
		$this->assertEquals(3, $depot['arrivals'], 'les trois paiements au dépôt finissent sur sa pile');
		$this->assertEquals([3, 2, 2], $depot['refund'], 'le premier remboursement baisse la pile de trois à deux pièces à son départ, et elle y reste à son arrivée');

	}

	/**
	 * Le socle d'une pile et le volume de ses pièces portent le lieu : un clic sur l'un ou l'autre ouvre sa fiche.
	 */
	public function testPileOpensItsPlace(): void {

		$targets = $this->run('
			const coins = create();
			emit(coins.piles.map(pile => [pile.place, pile.drum.userData.place, pile.coins.userData.place]));
		');

		foreach($targets as [$place, $drum, $coins]) {
			$this->assertEquals([$place, $place], [$drum, $coins], 'le socle et les pièces de la pile « '.$place.' » ouvrent sa fiche');
		}

	}

	/**
	 * Une pile cliquée lance une pièce du point touché, comme à la maquette (`scenettes.js`, J) : sur la place qui suit
	 * celles de la pile et des routes, elle monte en cloche, fait ses tours, et disparait au bout de son saut. Le temps
	 * est celui de la page : elle saute aussi lecture arrêtée.
	 */
	public function testClickedPileThrowsACoin(): void {

		$read = $this->run('
			const coins = create();
			const matrix = new THREE.Matrix4(), position = new THREE.Vector3(), rotation = new THREE.Quaternion(), size = new THREE.Vector3();
			const frame = seconds => {
				coins.update(TownScene.MONTH, pig, () => true);
				const before = coins.meshes[0].count;
				coins.updateLeap(seconds);
				const count = coins.meshes[0].count;
				coins.meshes[0].getMatrixAt(count - 1, matrix);
				matrix.decompose(position, rotation, size);
				return { before, count, y: position.y, x: position.x, z: position.z, pitch: new THREE.Euler().setFromQuaternion(rotation, "YXZ").x };
			};
			const still = frame(10);
			const meshes = coins.piles.flatMap(({ drum, coins }) => [drum, coins]);
			const gestures = meshes.filter(mesh => typeof mesh.userData.gesture === "function").length;
			coins.piles[0].drum.userData.gesture(new THREE.Vector3(5, 1, 2));
			emit({ still, start: frame(20), eighth: frame(20.125), quarter: frame(20.25), top: frame(20.5), after: frame(21), piles: gestures, places: coins.piles.length, capacity: coins.meshes[0].instanceMatrix.count, full: coins.piles.reduce((sum, { max }) => sum + max, coins.trips.length * (1 + TownCoins.TRAIL.length)) });
		');

		$this->assertEquals($read['still']['before'], $read['still']['count'], 'sans clic, aucune pièce ne saute');
		$this->assertEquals($read['places'] * 2, $read['piles'], 'le socle et le volume de chaque pile portent le saut');

		foreach(['start', 'quarter', 'top'] as $moment) {
			$this->assertEquals($read[$moment]['before'] + 1, $read[$moment]['count'], 'la pièce qui saute prend une place de plus ('.$moment.')');
			$this->assertEquals([5.0, 2.0], [round($read[$moment]['x'], 4), round($read[$moment]['z'], 4)], 'elle saute à l\'aplomb du point touché ('.$moment.')');
		}

		$this->assertEquals(round(1 + .3, 4), round($read['start']['y'], 4), 'elle part de 0,3 m au-dessus du point touché');
		$this->assertEquals(round(1 + .3 + 13 * .25 * .75, 4), round($read['quarter']['y'], 4), 'au quart de son saut, la cloche de la maquette (13 k (1 - k))');
		$this->assertEquals(round(1 + .3 + 13 / 4, 4), round($read['top']['y'], 4), 'à mi-saut, le haut de sa cloche');
		$this->assertEquals(round(4 * M_PI / 8, 4), round($read['eighth']['pitch'], 4), 'au huitième de son saut, elle a fait un quart de tour sur elle-même : deux tours en tout, 4π');
		$this->assertEquals($read['after']['before'], $read['after']['count'], 'au bout d\'une seconde, elle ne prend plus de place');
		$this->assertEquals($read['full'] + 1, $read['capacity'], 'le tampon des pièces garde une place à la pièce qui saute, au-delà des piles pleines et de toutes les pièces en route');

	}

	/**
	 * Un convoi, l'usure comme la quote-part de subvention, porte sa clé sur ses pièces et sur son étiquette : un clic sur
	 * l'une ou l'autre ouvre sa fiche (`TownSheet.getConvoy()`).
	 */
	public function testConvoyOpensItsSheet(): void {

		$convoys = $this->runTown('
			const quiet = months.map(() => 0);
			const scene = mount(true, {}, { 68: { opening: 0, months: months.map(() => -300) }, 747: { opening: 0, months: quiet.map((value, month) => (month === 5) ? 1200 : value) } });
			emit({
				meshes: scene.convoys.convoys.map(({ root, mesh }) => [root, mesh.userData.place]),
				labels: Array.from(scene.convoyTags, ([root, { element }]) => [root, scene.labelled.get(element)])
			});
		');

		$this->assertEquals([['68', 'convoy:68'], ['747', 'convoy:747']], $convoys['meshes'], 'les pièces de chaque convoi portent sa clé');
		$this->assertEquals([['68', 'convoy:68'], ['747', 'convoy:747']], $convoys['labels'], 'l\'étiquette de chaque convoi ouvre la même fiche que ses pièces');

	}

	/**
	 * Le tas du stock devant le hangar porte sa clé sur ses cagettes et sur son étiquette, et le tir le vise : un clic sur
	 * l'une ou l'autre ouvre sa fiche (`TownSheet.getStock()`). Le tas se monte après bind(), une fois le champ chargé.
	 */
	public function testStockOpensItsSheet(): void {

		$stock = $this->runTown('
			const scene = mount(true, {}, { 3: { opening: -6000, months: months.map(() => 0) } });
			scene.field = { hangar: {} };
			scene.mountStock({ [TownField.HANGAR.model]: { anchors: { porte: [0, 0, 0] }, box: [[-1, 0, -1], [1, 1, 1]] } });
			emit({
				meshes: scene.stock.meshes.map(mesh => scene.getKey(mesh).key),
				label: scene.labelled.get(scene.stock.tag.element),
				aimed: scene.getTargets().includes(scene.stock.root)
			});
		');

		$this->assertTrue(count($stock['meshes']) > 0, 'le tas a ses cagettes');
		$this->assertEquals(array_fill(0, count($stock['meshes']), 'stock'), $stock['meshes'], 'chaque pièce des cagettes porte la clé du stock');
		$this->assertEquals('stock', $stock['label'], 'l\'étiquette du tas ouvre la même fiche');
		$this->assertTrue($stock['aimed'], 'le tir vise le tas');

	}

	/**
	 * Aucune pile, à son socle le plus large, ne touche un véhicule, en aucun point de son trajet ni à ses bouts, la
	 * remorque comprise, avec ou sans plan. Un véhicule est la boite de son modèle cuit, posée comme
	 * `TownVehicles.placeAt()` la pose. Celle des salaires suit le champ.
	 */
	public function testPilesStandClearOfVehicles(): void {

		$gaps = $this->run('
			const { models } = JSON.parse(readFileSync(directory + "/base/scene/static/model/models.json", "utf8"));
			const reach = TownScene.PILE_STEP * 2 + TownCoins.DRUM[0];
			const gaps = {};
			for(const drawnField of [true, false]) {
				for(const [place, { pile, at }] of Object.entries(TownScene.getPlaces(drawnField))) {
					const [x, z] = pile ?? at;
					for(const [vehicle, route] of Object.entries(TownVehicles.ROUTES)) {
						const path = TownMotion.getPath(route.points, route.radius);
						let gap = Infinity;
						for(let distance = 0; distance <= path.length; distance += .25) {
							TownVehicles.placeAt({ path, trips: null, rest: distance }, 0).slice(0, route.models.length).forEach(([vehicleX, vehicleZ, yaw], index) => {
								const [[west, , north], [east, , south]] = models[route.models[index]].box.map(corner => corner.map(value => value * TownVehicles.SCALES[route.models[index]]));
								const along = (x - vehicleX) * Math.cos(yaw) - (z - vehicleZ) * Math.sin(yaw);
								const across = (x - vehicleX) * Math.sin(yaw) + (z - vehicleZ) * Math.cos(yaw);
								gap = Math.min(gap, Math.hypot(Math.max(west - along, 0, along - east), Math.max(north - across, 0, across - south)) - reach);
							});
						}
						gaps[place +" et "+ vehicle + (drawnField ? "" : ", sans plan")] = Math.round(gap * 100) / 100;
					}
				}
			}
			emit(gaps);
		');

		foreach($gaps as $name => $gap) {
			$this->assertTrue($gap >= 0, 'la pile se tient à l\'écart du véhicule ('.$name.' : '.$gap.' m)');
		}

	}

	/**
	 * La porte des salaires est au bord du socle plein de leur pile, du côté du cochon : une pièce qu'ils versent part
	 * hors des colonnes, avec ou sans plan.
	 */
	public function testStaffDoorIsAtTheEdgeOfItsPile(): void {

		$doors = $this->run('
			emit([true, false].map(drawnField => {
				const { pile } = TownScene.getStaff(drawnField);
				const door = TownPlaces.getStaffDoor(pile);
				return { reach: Math.hypot(door[0] - pile[0], door[1] - pile[1]), toward: Math.hypot(...door) < Math.hypot(...pile) };
			}).concat([{ full: TownScene.PILE_STEP * 2 + TownCoins.DRUM[0] }]));
		');

		$full = array_pop($doors)['full'];

		foreach($doors as ['reach' => $reach, 'toward' => $toward]) {
			$this->assertTrue(abs($reach - $full) < 0.01, 'la porte est au bord du socle plein, à '.round($reach, 2).' m de la pile');
			$this->assertTrue($toward, 'la porte est du côté du cochon');
		}

	}

	/**
	 * Une pièce en route laisse derrière elle une trainée de trois pièces, à 1,5, 3,1 et 4,8 m sur le chemin déjà fait,
	 * de taille .72, .5 et .3 de la sienne (`TRAINEE` de la maquette), et roule à 24 m/s. Lu sur les pièces posées.
	 */
	public function testRollingCoinLeavesATrailOfThree(): void {

		$trail = $this->run('
			const coins = create({ customers: [[1, 0], [0, 0]], suppliers: [[0, 0], [0, 0]] });
			const trip = coins.trips.find(trip => trip.place === "customers" && trip.entering);
			const middle = trip.start + TownCoins.HOP + trip.route.roll / 2;
			const posed = time => {
				const posed = [];
				const put = coins.put;
				coins.put = (index, x, y, z, pitch, yaw, roll, scale) => {
					posed.push({ x, z, scale });
					put.call(coins, index, x, y, z, pitch, yaw, roll, scale);
				};
				coins.update(time, pig, () => false);
				coins.put = put;
				return posed;
			};
			const [head, ...trail] = posed(middle);
			const later = posed(middle + .1)[0];
			emit({
				behind: trail.map(({ x, z }) => Math.round(Math.hypot(x - head.x, z - head.z) * 10) / 10),
				sizes: trail.map(({ scale }) => Math.round(scale / head.scale * 100) / 100),
				speed: Math.round(Math.hypot(later.x - head.x, later.z - head.z) * 10)
			});
		');

		$this->assertEquals([1.5, 3.1, 4.8], $trail['behind'], 'trois pièces suivent la pièce en route, à 1,5, 3,1 et 4,8 m sur le chemin fait');
		$this->assertEquals([0.72, 0.5, 0.3], $trail['sizes'], 'de plus en plus petites');
		$this->assertEquals(24, $trail['speed'], 'la pièce roule à 24 m/s');

	}

	/**
	 * Par le cochon, la pièce prend son temps (`SORTIE` et `ENTREE` de la maquette) : sortie du bouchon, elle met 1,3 s
	 * à gagner le bout de sa route, en trois rebonds ; vers la fente, elle met 1,1 s du bout de sa route à la fente,
	 * sur une cloche qui monte de 8,5 m au-dessus de la droite qui les joint. Lu sur les pièces posées.
	 */
	public function testCoinTakesItsTimeThroughThePig(): void {

		$pass = $this->run('
			const coins = create({ customers: [[1, 0], [0, 0]], suppliers: [[0, 0], [1, 0]] });
			// La pièce en route est posée après celles des piles
			const head = time => {
				const posed = [];
				const put = coins.put;
				coins.put = (index, x, y, z) => posed.push({ x, y, z });
				coins.update(time, pig, () => false);
				coins.put = put;
				return posed[coins.piles.reduce((sum, pile) => sum + coins.getCount(pile, time), 0)] ?? null;
			};
			const slot = pig.anchor("fente", new THREE.Vector3()).toArray();
			const out = coins.trips.find(trip => trip.place === "suppliers" && trip.entering === false);
			const back = coins.trips.find(trip => trip.place === "customers" && trip.entering);
			const near = out.route.near;
			const steps = Array.from({ length: 1301 }, (_, step) => step / 1000);

			// Sortie : le bout de la route est atteint après le passage, pas avant ; les rebonds sont les sommets de la
			// hauteur au-dessus de la pièce qui se dresse
			const exits = steps.map(age => head(out.start + age));
			const reached = exits.findIndex(({ x, z }) => Math.hypot(x - near[0], z - near[1]) < .01) / 1000;
			const lift = exits.map(({ y }, index) => y - TownRoads.HEIGHT - TownCoins.RADIUS * TownScene.COIN_ROAD * Math.max(0, index / 1000 - TownCoins.FALL * TownCoins.EXIT) / (TownCoins.EXIT * (1 - TownCoins.FALL)));
			const bounces = lift.filter((value, index) => index > 0 && index < lift.length - 1 && value > lift[index - 1] && value >= lift[index + 1] && value > .01).length;

			// Entrée : de la fin du roulé à la fente, la hauteur au-dessus de la droite qui joint le bout de la route à
			// la fente
			const rolled = back.start + TownCoins.HOP + back.route.roll;
			const entries = Array.from({ length: 1100 }, (_, step) => head(rolled + step / 1000));
			const bell = Math.max(...entries.map(({ y }, step) => y - (TownRoads.HEIGHT + TownCoins.RADIUS * TownScene.COIN_ROAD + (slot[1] - TownRoads.HEIGHT - TownCoins.RADIUS * TownScene.COIN_ROAD) * step / 1100)));
			const gone = head(rolled + 1.1 + .01);

			emit({ reached, bounces, bell: Math.round(bell * 10) / 10, gone: gone === null, entry: Math.round((back.start + back.route.duration - rolled) * 100) / 100 });
		');

		$this->assertEquals(1.3, $pass['reached'], 'sortie du bouchon, la pièce gagne le bout de sa route en 1,3 s');
		$this->assertEquals(3, $pass['bounces'], 'en trois rebonds');
		$this->assertEquals(8.5, $pass['bell'], 'vers la fente, sa cloche monte de 8,5 m');
		$this->assertEquals(1.1, $pass['entry'], 'du bout de sa route à la fente, elle met 1,1 s');
		$this->assertTrue($pass['gone'], 'puis elle n\'est plus posée');

	}

	/**
	 * La pièce qui sort par le bouchon prend la taille du cochon, comme celle qui entre par la fente : elle en tombe à
	 * la taille de la route réduite en proportion du cochon, puis retrouve la taille de la route en gagnant le bout de
	 * sa route. Cochon plein, rien ne change ; au plus petit, elle tombe à 0,37 de la taille de la route.
	 */
	public function testCoinLeavesThePlugAtThePigSize(): void {

		$sizes = $this->run('
			const coins = create({ customers: [[0, 0], [0, 0]], suppliers: [[0, 0], [1, 0]] });
			const out = coins.trips.find(trip => trip.place === "suppliers" && trip.entering === false);
			const rolled = out.route.duration - TownCoins.HOP - out.route.roll;
			const fall = TownCoins.FALL * TownCoins.EXIT;

			// La taille de la pièce en route, seule posée hors des piles, à l âge `age` de sa sortie
			const scale = (share, age) => {
				const pig = { anchor: (name, target) => target.set(0, (name === "fente") ? 9 : 2, 0), getSlot: () => [0, share] };
				const posed = [];
				const put = coins.put;
				coins.put = (index, x, y, z, pitch, yaw, roll, scale) => posed.push(scale);
				coins.update(out.start + age, pig, () => false);
				coins.put = put;
				return Math.round(posed[coins.piles.reduce((sum, pile) => sum + coins.getCount(pile, out.start + age), 0)] / TownScene.COIN_ROAD * 100) / 100;
			};

			const smallest = TownScene.PIG_BOUNDS[0] / TownScene.PIG_FULL;
			emit(Object.fromEntries([[1, "plein"], [smallest, "petit"]].map(([share, size]) => [size, { share: Math.round(share * 100) / 100, falling: scale(share, fall / 2), landed: scale(share, fall), reached: scale(share, rolled - 1e-6) }])));
		');

		foreach($sizes as $size => ['share' => $share, 'falling' => $falling, 'landed' => $landed, 'reached' => $reached]) {
			$this->assertEquals($share, $falling, 'cochon '.$size.', la pièce tombe du bouchon à la taille du cochon ('.$falling.' de la taille de la route pour un cochon à '.$share.')');
			$this->assertEquals($share, $landed, 'cochon '.$size.', elle touche le sol à la taille du cochon');
			$this->assertEquals(1, $reached, 'cochon '.$size.', elle a retrouvé la taille de la route au bout de sa route');
		}

	}

	/**
	 * Chaque flux part dans sa fenêtre du mois (`TownFlows.FLOWS`), sur une charge où chaque flux de l'État n'a que son
	 * mois : la TVA remboursée en janvier, la subvention en février, la TVA versée en mars, l'impôt en avril et les
	 * taxes en mai. Les salaires partent entre 70 et 84 % du mois.
	 */
	public function testEachFlowLeavesInItsWindow(): void {

		$windows = $this->runTown('
			const only = (month, amount = 6000) => months.map((_, index) => (index === month) ? amount : 0);
			const scene = mount(true, { state: [
				{ account: "44583000", label: "", in: only(0), out: none() },
				{ account: "74000000", label: "", in: only(1), out: none() },
				{ account: "44551000", label: "", in: none(), out: only(2) },
				{ account: "69500000", label: "", in: none(), out: only(3) },
				{ account: "63500000", label: "", in: none(), out: only(4) }
			] });
			const month = scene.treasury.monthLength;
			const parts = place => scene.coins.trips.filter(trip => trip.place === place).map(trip => [Math.floor(trip.start / month), trip.entering, trip.start / month % 1]);
			const span = (place, entering, month) => {
				const found = parts(place).filter(([index, side]) => index === month && side === entering).map(([, , part]) => part);
				return [found.length, Math.min(...found), Math.max(...found)].map(value => Math.round(value * 1000) / 1000);
			};
			emit({
				refund: span("state", true, 0),
				grant: span("state", true, 1),
				vat: span("state", false, 2),
				tax: span("state", false, 3),
				duties: span("state", false, 4),
				staff: span("staff", false, 6)
			});
		');

		$expected = [
			'refund' => [.12, .24, 'la TVA remboursée part'],
			'grant' => [.26, .36, 'la subvention part'],
			'vat' => [.4, .49, 'la TVA versée part'],
			'tax' => [.5, .58, 'l\'impôt part'],
			'duties' => [.4, .48, 'les taxes partent'],
			'staff' => [.7, .84, 'les salaires partent']
		];

		foreach($expected as $flow => [$from, $to, $name]) {
			[$count, $first, $last] = $windows[$flow];
			$this->assertTrue($count > 0 and $first >= $from and $last <= $to, $name.' entre '.$from.' et '.$to.' du mois ('.$count.' pièces, de '.$first.' à '.$last.')');
		}

	}

	/**
	 * Les flux d'un lieu se partagent ses pièces sans en perdre ni en ajouter : chaque mois, la somme de ses flux vaut
	 * les pièces de chaque sens (`TownFlows.coins()`), et ses départs les comptent toutes, y compris un mois où trois
	 * flux de l'État portent le même montant.
	 */
	public function testFlowsShareThePlaceCoins(): void {

		$sums = $this->runTown('
			const even = months.map((_, month) => (month === 5) ? 1000 : 1500 + 700 * month);
			const scene = mount(true, { state: [
				{ account: "44583000", label: "", in: even, out: none() },
				{ account: "74000000", label: "", in: flow(), out: none() },
				{ account: "44551000", label: "", in: none(), out: even },
				{ account: "69500000", label: "", in: none(), out: even },
				{ account: "63500000", label: "", in: none(), out: even }
			] });
			emit(Object.fromEntries([...scene.places.keys()].map(place => {
				const shared = [0, 1].map(side => months.map((_, month) => scene.flows.getFlows(place).filter(({ entering }) => entering === (side === 0)).reduce((sum, { coins }) => sum + coins[month], 0)));
				const coins = scene.flows.coins(place);
				const trips = scene.coins.trips.filter(trip => trip.place === place).length;
				return [place, { same: JSON.stringify(shared) === JSON.stringify(coins), trips, coins: coins.flat().reduce((sum, count) => sum + count, 0) }];
			})));
		');

		foreach($sums as $place => ['same' => $same, 'trips' => $trips, 'coins' => $coins]) {
			$this->assertTrue($same, $place.', ses flux se partagent chaque mois les pièces de chaque sens');
			$this->assertEquals($coins, $trips, $place.', chaque pièce part');
		}

	}

	/**
	 * Une vente se règle sur son arrivée : sa pièce touche le cochon entre 10 et 92 % du mois, son départ reculant de
	 * la durée de son trajet, sans passer avant le début du mois.
	 */
	public function testSalesReachThePigInTheirWindow(): void {

		$arrivals = $this->runTown('
			const scene = mount(true);
			const month = scene.treasury.monthLength;
			const sales = scene.coins.trips.filter(trip => trip.place === "customers" && trip.entering);
			const parts = sales.map(trip => ((trip.start + trip.route.duration) / month) % 1);
			const early = sales.filter(trip => Math.floor(trip.start / month) < Math.floor((trip.start + trip.route.duration) / month)).length;
			emit([parts.length, Math.min(...parts), Math.max(...parts), early].map(value => Math.round(value * 1000) / 1000));
		');

		[$count, $first, $last, $early] = $arrivals;
		$this->assertTrue($count > 0 and $first >= .1 and $last <= .92, 'les ventes arrivent au cochon entre 0,1 et 0,92 du mois ('.$count.' pièces, de '.$first.' à '.$last.')');
		$this->assertEquals(0, $early, 'chaque vente part dans le mois où elle arrive');

	}

	/**
	 * Une pièce arrive avant la fin du mois où elle part, même quand la fenêtre de son flux finit trop tard pour son
	 * trajet : sur une fenêtre de 90 à 99 % du mois, les départs se resserrent avant la fin.
	 */
	public function testLateWindowStillArrivesWithinItsMonth(): void {

		$late = $this->run('
			const coins = create();
			const place = { door: door.customers, near: ends.customers, pile: TownScene.PLACES.customers.pile };
			const trips = [true, false].flatMap(entering => coins.plan({ getFlows: () => [{ entering, span: [.9, .99], arrive: false, coins: [4] }] }, { keys: () => ["customers"], get: () => place }));
			emit({ count: trips.length, late: trips.filter(trip => trip.start + trip.route.duration > TownScene.MONTH).length });
		');

		$this->assertEquals(8, $late['count'], 'les huit pièces partent');
		$this->assertEquals(0, $late['late'], 'aucune n\'arrive après la fin de son mois');

	}

	/**
	 * La pièce qui entre disparait dans la fente, pas dans le dos plein : à sa dernière image, son milieu est au-dessus
	 * de l'ouverture, à 2 cm au plus de l'ancre `fente`, et tout ce qu'elle a de plus bas que le haut de l'ouverture est
	 * dans son rectangle. L'ouverture est lue dans la cuisson, les triangles de la couleur la plus sombre du cochon
	 * à moins d'un mètre sous l'ancre `fente`, en repère du modèle. Pour la pièce de chaque lieu, cochon plein et cochon
	 * à sa taille la plus petite.
	 */
	public function testCoinEntersTheSlot(): void {

		$entries = $this->runTown('
			const scene = mount(true);
			const { pig, coins } = scene;
			const fente = town.index.models.tresorerie.anchors.fente;

			const model = sceneBuildModel(THREE, town, "tresorerie");
			const lightness = ({ color }) => new THREE.Color("#" + color.replace("#", "")).getHSL({}).l;
			const dark = model.parts.reduce((darkest, part) => (lightness(part) < lightness(darkest)) ? part : darkest);
			const corners = dark.geometry.getAttribute("position");
			const opening = { minX: Infinity, maxX: -Infinity, minZ: Infinity, maxZ: -Infinity, top: -Infinity };
			for(let vertex = 0; vertex < corners.count; vertex += 3) {
				const triangle = [0, 1, 2].map(corner => new THREE.Vector3().fromBufferAttribute(corners, vertex + corner));
				if(triangle.every(({ y }) => y > fente[1] - 1)) {
					for(const { x, y, z } of triangle) {
						Object.assign(opening, { minX: Math.min(opening.minX, x), maxX: Math.max(opening.maxX, x), minZ: Math.min(opening.minZ, z), maxZ: Math.max(opening.maxZ, z), top: Math.max(opening.top, y) });
					}
				}
			}
			const inside = ({ x, z }) => x >= opening.minX && x <= opening.maxX && z >= opening.minZ && z <= opening.maxZ;

			// La pièce, sur sa tranche et à sa dernière image, seule posée : les piles sont vidées, l horloge de son quai est
			// celle de l exercice
			coins.played = { at: (key, time) => time };
			coins.piles.forEach(pile => pile.initial = -1e6);
			const matrix = new THREE.Matrix4();
			const last = (trip, level) => {
				pig.update(level, 0, 0, "", false);
				coins.trips = [trip];
				const put = coins.put;
				let posed = null;
				coins.put = function(...values) {
					put.apply(this, values);
					posed ??= this.matrix.clone();
				};
				coins.update(trip.start + trip.route.duration - 1e-4, pig, () => false);
				coins.put = put;
				return posed;
			};

			// Le pourtour de ses deux faces, d après la boite de son modèle, en repère du modèle du cochon
			const [[, bottom], [radius, top]] = town.index.models.piece.box;
			const rim = Array.from({ length: 64 }, (_, step) => step * Math.PI / 32).flatMap(angle => [bottom, top].map(height => [Math.cos(angle) * radius, height, Math.sin(angle) * radius]));
			const measure = posed => {
				const points = rim.map(point => pig.root.worldToLocal(new THREE.Vector3(...point).applyMatrix4(posed)));
				const center = pig.root.worldToLocal(new THREE.Vector3(0, (bottom + top) / 2, 0).applyMatrix4(posed));
				const sunk = points.filter(({ y }) => y < opening.top);
				const margin = Math.min(...sunk.map(({ x, z }) => Math.min(x - opening.minX, opening.maxX - x, z - opening.minZ, opening.maxZ - z)));
				return { center: inside(center), reach: Math.round(center.distanceTo(new THREE.Vector3(...fente)) * 100) / 100, sunk: sunk.length, outside: sunk.filter(point => inside(point) === false).length, margin: Math.round(margin * 100) / 100 };
			};

			const places = [...new Set(coins.trips.filter(trip => trip.entering).map(trip => trip.place))];
			const trips = places.map(place => coins.trips.find(trip => trip.place === place && trip.entering));
			const smallest = (TownScene.PIG_BOUNDS[0] / TownScene.PIG_FULL) ** 2;

			emit({ opening: [opening.maxX - opening.minX, opening.maxZ - opening.minZ].map(value => Math.round(value * 100) / 100), entries: Object.fromEntries([[1, "plein"], [smallest, "petit"]].flatMap(([level, size]) => trips.map(trip => [trip.place + " " + size, measure(last(trip, level))]))) });
		');

		$this->assertTrue($entries['opening'][0] > 1 and $entries['opening'][1] > 0.1, 'la cuisson du cochon porte une ouverture sombre sous l\'ancre « fente » ('.implode(' x ', $entries['opening']).' m)');
		$this->assertTrue(count($entries['entries']) >= 8, 'la pièce de chaque lieu entre, cochon plein et petit ('.count($entries['entries']).' entrées)');

		foreach($entries['entries'] as $entry => ['center' => $center, 'reach' => $reach, 'sunk' => $sunk, 'outside' => $outside, 'margin' => $margin]) {
			$this->assertTrue($center, 'à sa dernière image, la pièce de « '.$entry.' » est au-dessus de l\'ouverture de la fente');
			$this->assertTrue($reach <= 0.02, 'à sa dernière image, le milieu de la pièce de « '.$entry.' » est sur l\'ancre « fente » ('.$reach.' m du modèle à côté)');
			$this->assertTrue($sunk > 0 and $outside === 0, 'la pièce de « '.$entry.' » s\'enfonce dans le cochon par l\'ouverture de la fente, pas par le dos plein ('.$outside.' points sur '.$sunk.' hors du rectangle de '.implode(' x ', $entries['opening']).' m, au plus près du bord '.$margin.' m du modèle)');
		}

	}

	/**
	 * La route de chaque lieu, prise tous les 25 cm de là où la pièce touche le sol en sautant de sa pile jusqu'au bout
	 * de sa route, se tient hors du cochon tourné et plein, grandi de 10 % plus 2 m, et à 1,81 m de chaque personne
	 * arrêtée à son poste, avec plan et sans, celle de l'État comprise depuis que ses marcheurs ont quitté son sentier
	 * pour l'herbe au sud de sa porte (décidé le 2026-10-31).
	 */
	public function testRouteKeepsClearOfThePigAndThePosts(): void {

		$gaps = $this->runTown('
			emit(Object.fromEntries([true, false].map(drawnField => {
				const scene = mount(drawnField);
				const posts = TownCoins.getReserves(Object.fromEntries(Object.entries(scene.people.people).map(([role, person]) => [role, { ...person, path: null }])));
				const stops = TownCoins.getStops(scene.vehicles.vehicles);
				const gaps = { pig: Infinity, posts: Infinity };
				for(const trip of scene.coins.trips) {
					const { path } = trip.route;
					for(let along = TownCoins.HOP_REACH; along <= path.length; along += .25) {
						const [x, z] = path.at(along);
						gaps.pig = Math.min(gaps.pig, pigGap(x, z));
						gaps.posts = Math.min(gaps.posts, ...[...posts, ...stops].map(([postX, postZ, reach]) => Math.hypot(x - postX, z - postZ) - reach));
					}
				}
				return [drawnField ? "sans plan" : "avec plan", Object.fromEntries(Object.entries(gaps).map(([name, gap]) => [name, Math.round(gap * 100) / 100]))];
			})));
		');

		foreach($gaps as $variant => ['pig' => $pig, 'posts' => $posts]) {
			$this->assertTrue($pig > 0, $variant.', aucune route n\'approche le cochon tourné et plein à moins de 10 % plus 2 m ('.$pig.' hors de cette ellipse)');
			$this->assertTrue($posts >= 0, $variant.', aucune route n\'approche une personne arrêtée à moins de 1,81 m, ni la caisse du camion arrêté sur la place ('.$posts.' m)');
		}

	}

	/**
	 * Chaque lieu trouve son plus court, avec plan et sans. La route de la concession, trouvée, est plus courte que celle
	 * de sa pile par sa porte.
	 */
	public function testEveryPlaceFindsItsShortest(): void {

		$routes = $this->runTown('
			emit(Object.fromEntries([true, false].map(drawnField => {
				const scene = mount(drawnField);
				const way = scene.coins.getWay([...scene.coins.ground.reserves, ...scene.coins.ground.stops]);
				const length = points => TownMotion.getPath(points, 2).length;
				const missing = [...scene.places.keys()].filter(place => scene.coins.getRoute(scene.places.get(place).pile, way) === null);
				const { door, near, pile } = scene.places.get("investments");
				const trip = scene.coins.trips.find(trip => trip.place === "investments");
				return [drawnField ? "sans plan" : "avec plan", { missing, shortest: Math.round(trip.route.path.length), door: Math.round(length([pile, door, near])) }];
			})));
		');

		foreach($routes as $variant => ['missing' => $missing, 'shortest' => $shortest, 'door' => $door]) {
			$this->assertEquals([], $missing, $variant.', aucun lieu ne prend la route de sa pile par sa porte');
			$this->assertTrue($shortest < $door, $variant.', la pièce de la concession prend son plus court ('.$shortest.' m contre '.$door.' m par la porte)');
		}

	}

	/**
	 * Aucune pièce en route ne passe dans une personne, compté comme la maquette (`controles.js`) : toutes les 0,1 s de
	 * l'exercice, chaque pièce grossie, une sphère de son rayon, contre le cylindre de chaque personne, 0,45 m de rayon
	 * et 1,9 m de haut à sa taille, là où `TownPeople.placeAt()` la pose, avec plan et sans. Les pièces de l'État
	 * comprises, depuis que ses marcheurs ont quitté sa route pour l'herbe au sud de sa porte (décidé le 2026-10-31).
	 */
	public function testNoRollingCoinGoesThroughAPerson(): void {

		$touches = $this->runTown('
			const matrix = new THREE.Matrix4();
			const [center, rotation, size] = [new THREE.Vector3(), new THREE.Quaternion(), new THREE.Vector3()];
			emit(Object.fromEntries([true, false].map(drawnField => {
				const scene = mount(drawnField);
				const { coins } = scene;
				const touches = { count: 0, by: {} };

				for(let time = 0; time < scene.treasury.months * TownScene.MONTH; time += .1) {
					coins.update(time, scene.pig, () => false);
					const piled = coins.piles.reduce((sum, pile) => sum + Math.min(pile.max, coins.getCount(pile, time)), 0);
					const bodies = Object.entries(scene.people.people).map(([role, person]) => [role, TownPeople.placeAt(person, time)]);
					for(let index = piled; index < coins.meshes[0].count; index++) {
						coins.meshes[0].getMatrixAt(index, matrix);
						matrix.decompose(center, rotation, size);
						if(size.x < 1.05) {
							continue;
						}
						const radius = TownCoins.RADIUS * size.x;
						for(const [role, { x, z }] of bodies) {
							if(Math.hypot(center.x - x, center.z - z) <= TownCoins.PERSON * TownPeople.SCALE + radius && center.y - radius <= 1.9 * TownPeople.SCALE) {
								touches.count++;
								touches.by[role] = (touches.by[role] ?? 0) + 1;
							}
						}
					}
				}
				return [drawnField ? "sans plan" : "avec plan", touches];
			})));
		');

		foreach($touches as $variant => ['count' => $count, 'by' => $by]) {
			$this->assertEquals(0, $count, $variant.', aucune pièce ne passe dans une personne ('.json_encode($by, JSON_UNESCAPED_UNICODE).')');
		}

	}

	/**
	 * Aucune pièce en route ne traverse un véhicule arrêté, toutes les 0,1 s de l'exercice, avec plan et sans : une
	 * pièce grossie, une sphère de son rayon, contre la boite du modèle cuit de chaque véhicule et de ce qu'il tire,
	 * posée comme `TownVehicles.placeAt()` la pose. Un véhicule est en marche quand il a bougé dans le dixième de
	 * seconde qui suit. Les croisements d'un véhicule en marche ne montent pas (FLX-21) : 1 042 instants sur l'exercice
	 * et 150 dans son mois le plus chargé, le tracteur filant à son point lointain plutôt que de s'y arrêter (FLX-03), seuil
	 * fixé le 22/10. Sans cette allure, le compte remonte à 2 489 et 365. Aucune ne traverse non plus la palette
	 * hors du camion et de la remorque, au bout du hayon ou dans les mains du magasinier (`TownPeople.carry()`), la boite
	 * de son modèle posée comme `placePallet()` la pose.
	 */
	public function testNoRollingCoinCrossesAStoppedVehicle(): void {

		$crossings = $this->runTown('
			const index = JSON.parse(readFileSync(directory + "/base/scene/static/model/models.json", "utf8"));
			const { models } = index;
			const scenePair = readFileSync(directory + "/base/scene/static/model/models.bin");
			const common = { index, buffer: scenePair.buffer.slice(scenePair.byteOffset, scenePair.byteOffset + scenePair.byteLength) };
			const matrix = new THREE.Matrix4();
			const [center, rotation, size] = [new THREE.Vector3(), new THREE.Quaternion(), new THREE.Vector3()];
			// Le décor du harnais n a pas de planche, donc pas de tracteur qui roule ni de palette : une troisième passe le monte
			// avec plan, sans dessin, et un plan des véhicules qui roule comme avec des planches, pour lire les pièces contre la
			// palette posée
			const plan = TownVehicles.plan;
			emit(Object.fromEntries([["sans plan", true, false], ["avec plan", false, false], ["avec palette", false, true]].map(([variant, drawnField, rolling]) => {
				TownVehicles.plan = rolling ? (purchases, sales, months, monthLength, isMoving, assets, hasPlan, harvest, drawnField) => plan(purchases, sales, months, monthLength, isMoving, assets, true, harvest, drawnField) : plan;
				const scene = mount(drawnField);
				// La palette se monte avec les véhicules sur la paire commune, que la page charge à part et sans l attendre
				// (`TownScene.park()`) : le décor du harnais ne monte que le bourg
				if(rolling) {
					scene.vehicles.mount(sceneBuildModel, common, scene.build);
				}
				const { coins } = scene;
				const vehicles = Object.entries(scene.vehicles.vehicles);
				const crossings = { stopped: 0, moving: Array(scene.treasury.months).fill(0), pallet: 0, carried: 0 };
				// La palette du mois payé entre le hayon et la remorque, posée par `placePallet()`. Un plan sans parcelle n a pas
				// de tracteur, donc rien à livrer
				const tractor = scene.vehicles.vehicles[TownVehicles.TRACTOR];
				const hauls = (tractor === undefined || tractor.bearer === null) ? [] : tractor.bearer.hauls;
				const { open } = scene.vehicles.vehicles[TownVehicles.UNLOAD];
				const palletBox = models.palette.box.map(corner => corner.map(value => value * TownVehicles.PALLET_SCALE));
				const turn = new THREE.Euler();
				for(let time = 0; time < scene.treasury.months * TownScene.MONTH; time += .1) {
					coins.update(time, scene.pig, () => false);
					const piled = coins.piles.reduce((sum, pile) => sum + Math.min(pile.max, coins.getCount(pile, time)), 0);
					const boxes = vehicles.flatMap(([name, vehicle]) => {
						const now = TownVehicles.placeAt(vehicle, time);
						const next = TownVehicles.placeAt(vehicle, time + .1);
						const moving = Math.hypot(next[0][0] - now[0][0], next[0][1] - now[0][1]) > 1e-6;
						return vehicle.models.map((model, index) => [now[index], models[model].box.map(corner => corner.map(value => value * TownVehicles.SCALES[model])), moving]);
					});
					const carried = hauls.some(haul => ["wait", "lift", "held", "set"].includes(TownVehicles.getLoad(haul.entry, haul, time, open)?.[0]));
					if(carried) {
						crossings.carried++;
						scene.vehicles.update(time);
						turn.setFromQuaternion(scene.vehicles.pallet.quaternion, "YXZ");
					}
					for(let index = piled; index < coins.meshes[0].count; index++) {
						coins.meshes[0].getMatrixAt(index, matrix);
						matrix.decompose(center, rotation, size);
						if(size.x < 1.05) {
							continue;
						}
						const radius = TownCoins.RADIUS * size.x;
						for(const [[x, z, yaw], [[west, , north], [east, top, south]], moving] of boxes) {
							const along = (center.x - x) * Math.cos(yaw) - (center.z - z) * Math.sin(yaw);
							const across = (center.x - x) * Math.sin(yaw) + (center.z - z) * Math.cos(yaw);
							if(Math.hypot(Math.max(west - along, 0, along - east), Math.max(north - across, 0, across - south)) <= radius && center.y - radius <= top) {
								if(moving) {
									crossings.moving[Math.floor(time / TownScene.MONTH)]++;
								} else {
									crossings.stopped++;
								}
							}
						}
						if(carried) {
							const [[west, bottom, north], [east, top, south]] = palletBox;
							const { x, y, z } = scene.vehicles.pallet.position;
							const along = (center.x - x) * Math.cos(turn.y) - (center.z - z) * Math.sin(turn.y);
							const across = (center.x - x) * Math.sin(turn.y) + (center.z - z) * Math.cos(turn.y);
							if(Math.hypot(Math.max(west - along, 0, along - east), Math.max(north - across, 0, across - south)) <= radius && center.y + radius >= y + bottom && center.y - radius <= y + top) {
								crossings.pallet++;
							}
						}
					}
				}
				return [variant, crossings];
			})));
		');

		$palette = $crossings['avec palette'];
		$this->assertTrue($palette['carried'] > 0, 'avec un tracteur qui roule, la palette passe du hayon à la remorque ('.$palette['carried'].' instants)');
		$this->assertEquals([0, 0], [$palette['stopped'], $palette['pallet']], 'aucune pièce ne traverse alors le camion arrêté ni la palette portée ('.$palette['pallet'].' contacts avec la palette)');
		unset($crossings['avec palette']);

		foreach($crossings as $variant => ['stopped' => $stopped, 'moving' => $moving]) {
			$this->assertEquals(0, $stopped, $variant.', aucune pièce ne traverse un véhicule arrêté');
			$this->assertTrue(array_sum($moving) <= 1042 and max($moving) <= 150, $variant.', les croisements d\'un véhicule en marche ne montent pas (par mois '.implode(', ', $moving).')');
		}

	}

	/**
	 * Chaque flux a une tête par mois, sa première pièce, que `getHeads()` rend tant qu'elle roule, avec son flux, son mois
	 * et son avance : les bulles la suivent (`TownBubbles`). Elle n'est plus rendue à son arrivée.
	 */
	public function testEachFlowHasOneHeadPerMonth(): void {

		$heads = $this->run('
			// Deux flux entrants aux clients, dont les pièces se mêlent : chaque tête se compte par son flux, pas par son lieu
			const flows = {
				customers: [{ entering: true, span: null, arrive: false, coins: [2, 3, 0] }, { entering: true, span: null, arrive: false, coins: [1, 2, 4] }, { entering: false, span: null, arrive: false, coins: [8, 3, 9] }],
				suppliers: [{ entering: true, span: null, arrive: false, coins: [1, 0, 2] }, { entering: false, span: null, arrive: false, coins: [5, 6, 4] }]
			};
			const coins = create({ customers: [[3, 5, 4], [8, 3, 9]], suppliers: [[1, 0, 2], [5, 6, 4]] }, place => flows[place]);
			const month = TownScene.MONTH;
			const expected = Object.values(flows).flat().flatMap(flow => flow.coins.flatMap((count, index) => (count > 0) ? [[flow, index]] : []));

			// Seul de son sens à son lieu, un flux a toutes les pièces de son mois : sa tête est la première
			const place = flow => Object.keys(flows).find(place => flows[place].includes(flow));
			const alone = flow => flows[place(flow)].filter(other => other.entering === flow.entering).length === 1;

			const wrong = expected.filter(([flow, index]) => {
				const heads = coins.trips.filter(({ head }) => head !== null && head[0] === flow && head[1] === index);
				const starts = coins.trips.filter(trip => trip.place === place(flow) && trip.entering === flow.entering && Math.floor(trip.start / month) === index).map(({ start }) => start);
				return heads.length !== 1 || Math.floor(heads[0].start / month) !== index || heads[0].entering !== flow.entering || (alone(flow) && heads[0].start !== Math.min(...starts));
			}).length;

			const trip = coins.trips.find(trip => trip.head !== null && trip.head[0] === flows.customers[1] && trip.head[1] === 1);
			const read = time => {
				coins.update(time, pig, () => false);
				return coins.getHeads().filter(({ flow, month }) => flow === trip.head[0] && month === trip.head[1]).map(({ month, progress }) => [month, Math.round(progress * 1000) / 1000]);
			};

			emit({ groups: expected.length, heads: coins.trips.filter(({ head }) => head !== null).length, wrong, month: trip.head[1], half: read(trip.start + trip.route.duration / 2), arrived: read(trip.start + trip.route.duration + .001) });
		');

		$this->assertTrue($heads['groups'] > 0, 'les flux ont des pièces');
		$this->assertEquals(0, $heads['wrong'], 'chaque flux a une tête par mois, dans son mois et son sens, et une seule, sa première pièce quand il est seul de son sens');
		$this->assertEquals($heads['groups'], $heads['heads'], 'aucune autre pièce n\'est une tête');
		$this->assertEquals([[$heads['month'], .5]], $heads['half'], 'à mi-chemin, la tête est rendue avec son mois et son avance');
		$this->assertEquals([], $heads['arrived'], 'arrivée, elle n\'est plus rendue');

	}

	/**
	 * Monte le script `$scenario` sous node, après le bourg entier tel que la page le sert, avec `mount(drawnField,
	 * places)`, qui dessine la scène sans plan (`drawnField` vrai) ou avec, sur une charge où chaque lieu a des flux
	 * tous les mois, sauf ceux que `places` remplace, des soldes que `balances` complète, des achats seuls au dépôt pour que le camion décharge chaque mois,
	 * une immobilisation par mois pour l'étiquette des investissements, et `pigGap(x, z)`, l'écart à l'ellipse du cochon
	 * tourné et plein, grandie de 10 % plus 2 m, positif dehors, en part de ses demi-axes. `emit()` rend le résultat.
	 */
	private function runTown(string $scenario): array {

		$script = '
			const directory = '.json_encode(LIME_DIRECTORY).';

			// Les crochets de la cuisson font lire three en module ES, qu\'aucun package.json ne déclare tel
			require("node:module").register("file://" + directory + "/base/scene/bake/resolve.mjs");

			(async () => {

				const { readFileSync } = await import("node:fs");
				const vm = await import("node:vm");
				const THREE = await import("file://" + directory + "/base/scene/static/lib/three-0.170.0.module.min.js");
				const utils = await import("file://" + directory + "/base/scene/static/lib/three-0.170.0.BufferGeometryUtils.js");
				const { sceneBuildModel } = await import("file://" + directory + "/base/scene/static/js/model.js");

				const read = file => readFileSync(directory + "/" + file);
				const bin = read("accounting/town/static/model/models.bin");
				const town = { index: JSON.parse(read("accounting/town/static/model/models.json").toString("utf8")), buffer: bin.buffer.slice(bin.byteOffset, bin.byteOffset + bin.byteLength) };
				const addons = { mergeGeometries: utils.mergeGeometries, mergeVertices: utils.mergeVertices, toCreasedNormals: utils.toCreasedNormals };

				// La page, le rendu et les commandes de la caméra ne comptent pas ici : un objet qui accepte tout en
				// tient lieu
				const any = () => new Proxy(function() {}, {
					get: (target, key) => (key === Symbol.toPrimitive) ? () => 0 : (key in target) ? target[key] : (target[key] = any()),
					set: (target, key, value) => {
						target[key] = value;
						return true;
					},
					apply: () => any(),
					construct: () => any()
				});

				const files = ["framework/util/static/js/number.js", "base/scene/static/js/loader.js", "base/scene/static/js/fullscreen.js", "base/scene/static/js/plan.js", "base/scene/static/js/crew.js", "production/series/static/js/seriesSheet.js", "production/map/static/js/scene.js", "production/map/static/js/sceneLayer.js", "production/map/static/js/sceneDecor.js", "production/map/static/js/sceneDecorDefault.js", "production/map/static/js/sceneFauna.js", "accounting/town/static/js/town.js", "accounting/town/static/js/townVehicles.js", "accounting/town/static/js/townCurves.js", "accounting/town/static/js/townLedger.js", "accounting/town/static/js/townMotion.js", "accounting/town/static/js/townPeople.js", "accounting/town/static/js/townField.js", "accounting/town/static/js/townSeason.js", "accounting/town/static/js/townAnimals.js", "accounting/town/static/js/townSky.js", "accounting/town/static/js/townDecor.js", "accounting/town/static/js/townPhoto.js", "accounting/town/static/js/townTrees.js", "accounting/town/static/js/townConvoys.js", "accounting/town/static/js/townBubbles.js", "accounting/town/static/js/townSheet.js"];
				const source = files.map(file => read(file).toString("utf8")).join("\n");
				const context = vm.createContext({ window: { devicePixelRatio: 1, scrollY: 0 }, document: { addEventListener: () => {}, documentElement: { lang: "fr" }, createElement: () => any() }, console, clearTimeout, setTimeout, matchMedia: () => ({ matches: false }), getComputedStyle: () => ({ getPropertyValue: () => "10px" }), ResizeObserver: any(), SceneScroll: any(), SceneSwap: any(), SceneSpeed: class { factor = 1; }, AbortController, Intl, location: { search: "" }, URLSearchParams });
				const { TownScene, TownQuay, TownPeople, TownCoins, TownMotion, TownVehicles, TownField } = vm.runInContext(source + "\n;({ TownScene, TownQuay, TownPeople, TownCoins, TownMotion, TownVehicles, TownField })", context);

				const emit = result => process.stdout.write(JSON.stringify(result));

				const months = Array.from({ length: 12 }, (_, month) => "2026-" + String(month + 1).padStart(2, "0"));
				const flow = () => months.map((_, month) => 1000 + 500 * month);
				const none = () => months.map(() => 0);
				const both = account => ({ account, label: account, in: flow(), out: flow() });
				const sold = () => ({ total: flow(), top: [{ name: "Tomate", fqn: "tomate", color: "#c0392b", months: flow() }], others: { count: 0, months: none() }, none: none() });

				const mount = (drawnField, places = {}, balances = {}) => {
					const payload = {
						version: 2,
						structure: 1,
						financialYear: { id: 1, start: "2026-01-01", end: "2026-12-31", months },
						treasury: { opening: 50000, in: flow(), out: flow(), balance: months.map(() => 50000), weeks: [], lowest: { date: "2026-01-10", balance: 100 } },
						places: {
							customers: [both("70100000")],
							suppliers: Object.keys(TownQuay.FAMILIES).map((family, index) => ({ ...both("6010000" + index), in: none(), family })),
							investments: [both("21540000")],
							associates: [both("45500000")],
							state: [both("44566000")],
							staff: [both("64100000")],
							other: [both("75800000")],
							...places
						},
						result: { income: flow(), expense: flow() },
						balances: { 455: { opening: 0, months: months.map(() => 0) }, ...balances },
						assets: months.map((_, month) => ({ month, label: "Matériel", value: 1000 })),
						sales: { plants: sold(), products: sold() },
						...(drawnField ? {} : { plan: [] })
					};
					const texts = {
						months,
						monthsShort: months,
						// Un nom de 18 signes, la médiane du parc, que l\'enseigne plante au fond
						structure: "Les Jardins du Val",
						head: { year: "", months, season: "" },
						treasury: { title: "", opening: "", lowest: "", lowestOn: "{value}" },
						places: Object.fromEntries(Object.keys(TownScene.PLACES).map(place => [place, place])),
						families: Object.fromEntries(Object.keys(TownQuay.FAMILIES).map(family => [family, family])),
						associates: { owed: "{value}", owing: "{value}" },
						result: { title: "", since: "" },
						convoys: { 68: "", 747: "" },
						sales: { title: "", sets: { plants: "Espèces", products: "Produits" }, others: { plants: "", products: "" } }
					};
					const scene = new TownScene(Object.assign(any(), { dataset: { town: JSON.stringify(payload), texts: JSON.stringify(texts) } }));
					const CSS2DObject = class extends THREE.Object3D {
						constructor(element) {
							super();
							this.element = element;
						}
					};
					scene.draw({ THREE: { ...THREE, WebGLRenderer: any() }, addons: { ...addons, MapControls: class { constructor() { this.target = new THREE.Vector3(); } update() {} addEventListener() {} }, CSS2DObject, CSS2DRenderer: any() }, sceneBuildModel }, town, any());
					return scene;
				};

				// Le cochon de la cuisson, plein et tourné comme TownScene le pose, grandi comme les pièces le
				// contournent
				const [[minX, , minZ], [maxX, , maxZ]] = town.index.models.tresorerie.box.map(corner => corner.map(value => value * TownScene.PIG_FULL));
				const [cos, sin] = [Math.cos(TownScene.PIG_TURN), Math.sin(TownScene.PIG_TURN)];
				const [middleX, middleZ] = [(minX + maxX) / 2, (minZ + maxZ) / 2];
				const pigGap = (x, z) => {
					const [dx, dz] = [x - (middleX * cos + middleZ * sin), z - (middleZ * cos - middleX * sin)];
					return Math.hypot((dx * cos - dz * sin) / ((maxX - minX) / 2 * 1.1 + 2), (dx * sin + dz * cos) / ((maxZ - minZ) / 2 * 1.1 + 2)) - 1;
				};

				'.$scenario.'

			})().catch(error => {
				process.stderr.write(String(error.stack));
				process.exit(1);
			});
		';

		return $this->node($script);

	}

	/**
	 * Monte le script `$scenario` sous node, après three, `town.js`, `townVehicles.js`, `townCurves.js`, `townMotion.js`, `townPeople.js` et `townField.js`, avec
	 * `create(flows)`, qui monte `TownCoins` sur les clients et le dépôt, des flux écrits ici en pièces par mois sauf
	 * mention, chaque sens dans la fenêtre commune, `pig`, un cochon réduit à ses ancres, et `door`, la porte de chaque
	 * lieu. `emit()` rend le résultat.
	 */
	private function run(string $scenario): array {

		$script = '
			const directory = '.json_encode(LIME_DIRECTORY).';

			// Les crochets de la cuisson font lire three en module ES, qu\'aucun package.json ne déclare tel
			require("node:module").register("file://" + directory + "/base/scene/bake/resolve.mjs");

			(async () => {

				const { readFileSync } = await import("node:fs");
				const THREE = await import("file://" + directory + "/base/scene/static/lib/three-0.170.0.module.min.js");

				const element = () => ({ className: "", innerHTML: "", firstChild: {}, lastChild: {}, classList: { toggle() {} } });
				const document = { addEventListener() {}, createElement: element };
				const source = ["town.js", "townVehicles.js", "townCurves.js", "townLedger.js", "townMotion.js", "townPeople.js", "townField.js"].map(file => readFileSync(directory + "/accounting/town/static/js/" + file, "utf8")).join("\n");
				const { TownScene, TownCoins, TownPiggyBank, TownPlaces, TownRoads, TownVehicles, TownMotion } = new Function("document", source + "; return { TownScene, TownCoins, TownPiggyBank, TownPlaces, TownRoads, TownVehicles, TownMotion };")(document);

				const emit = result => process.stdout.write(JSON.stringify(result));

				// La porte de chaque lieu et le bout de son sentier, près du cochon, en mètres du plateau
				const door = { customers: [50, 10], suppliers: [-45, -35] };
				const ends = { customers: [12, 4], suppliers: [-10, -8] };

				// La terre des rues, sans celle des lieux, le cochon de la cuisson et personne à contourner
				const ground = { earth: TownRoads.getEarth(["north", "depot", "south"]), pig: JSON.parse(readFileSync(directory + "/accounting/town/static/model/models.json", "utf8")).models.tresorerie.box, reserves: [], stops: [], payments: [] };

				const create = (flows = { customers: [[4, 6, 2], [8, 3, 9]], suppliers: [[1, 0, 2], [5, 6, 4]] }, getFlows = place => flows[place].map((coins, side) => ({ entering: side === 0, span: null, arrive: false, coins }))) => {
					const places = Object.fromEntries(Object.keys(flows).map(place => [place, { door: door[place], near: ends[place], pile: TownScene.PLACES[place].pile }]));
					const model = { parts: [0, 1, 2].map(color => ({ geometry: new THREE.CylinderGeometry(.6, .6, .24, 8), color })) };
					return new TownCoins(THREE, model, (...asked) => { materials.push(asked); return new THREE.MeshBasicMaterial(); }, { monthLength: TownScene.MONTH }, { coins: place => flows[place], getFlows }, { keys: () => Object.keys(places), get: place => places[place] }, ground, { getSolids: () => [] });
				};

				const pig = { anchor: (name, target) => target.set(0, (name === "fente") ? 9 : 2, 0), getSlot: () => [0, 1] };

				// Chaque matière que les pièces demandent au cache du bourg, avec ses arguments
				const materials = [];

				'.$scenario.'

			})().catch(error => {
				process.stderr.write(String(error.stack));
				process.exit(1);
			});
		';

		return $this->node($script);

	}

	// Lance `$script` sous node et rend ce qu'il émet
	private function node(string $script): array {

		return \scene\NodeTest::run($this, $script, 'ce test éprouve les piles du bourg');

	}

}
