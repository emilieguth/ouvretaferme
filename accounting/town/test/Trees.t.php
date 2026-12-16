<?php
namespace town;

/**
 * Les arbres du bourg (`static/js/townTrees.js`, `TownTrees`), éprouvés sous node sur les fichiers servis, avec three, la paire
 * du bourg, la paire commune et le socle des cultures monté comme `TownScene.grow()` le demande : les arbres de la référence à
 * leur place, à leur hauteur, à leur cap et à la forme de leur graine, les retraits que le bourg justifie par un contact, la
 * graine, le balancement, les poules qu'ils évitent, les places des oiseaux, la saison, les fruitiers qui répondent au clic, la
 * pomme, le mouvement réduit et le retrait.
 *
 * L'horloge et le hasard de la machine lèvent dans les classes servies : la forêt et ses oiseaux suivent l'horloge de la page.
 *
 * Lancement : dev/test package=town file=Trees
 */
class TreesTest extends \Test {

	/**
	 * Chaque arbre de la référence que le mode pose devient un élément du décor, au tronc, à la hauteur et au cap de la référence,
	 * décalés de `SHIFT`, et de l'essence voulue. Le tronc se lit comme la faune le lit (`habitat()`), sur le pied de la forme que le
	 * décor relève (`foot()`). La hauteur est celle du feuillage, la référence n'ayant pas de charpente.
	 */
	public function testReferenceTreesStandWhereTheReferencePutsThem(): void {

		$result = $this->run('
			const up = new THREE.Vector3(0, 1, 0);
			const [shiftX, shiftZ] = TownTrees.SHIFT;

			const check = park => {

				const trees = create({ park });
				trees.mount(socle, canvas);

				const kept = TownTrees.TREES.filter(([, , , , , , drawn, planned]) => park ? planned : drawn);
				const crowns = trees.fauna.habitat().trees;
				const errors = { trunk: 0, height: 0, cap: 0 };
				const essences = [];

				trees.decor.elements.forEach((e, index) => {

					const [x, z, essence, cap, , height, , , , , graine] = kept[index];
					const [kit, slug] = TownTrees.ESSENCES[essence];
					const [plant] = MapSceneDecor.KITS[kit].plants(MapSceneCrops.random(e.seed));
					const form = slug + "@" + graine;
					const foot = trees.decor.foot(form);
					const trunk = new THREE.Vector3(foot.x, 0, foot.z).multiplyScalar(plant.scale * e.size).applyAxisAngle(up, cap).add(new THREE.Vector3(x + shiftX, 0, z + shiftZ));

					// Le haut du feuillage posé, relevé sur les pièces nommées feuillage de la forme
					const mesh = e.root.children[0];
					e.root.updateMatrixWorld(true);
					let top = 0, from = 0;
					for(const part of common.index.models[form].parts) {
						for(let i = from; part.name === "feuillage" && i < from + part.count; i++) {
							top = Math.max(top, new THREE.Vector3().fromBufferAttribute(mesh.geometry.attributes.position, i).applyMatrix4(mesh.matrixWorld).y);
						}
						from += part.count;
					}

					errors.trunk = Math.max(errors.trunk, Math.hypot(crowns[index].p.x - trunk.x, -crowns[index].p.n - trunk.z));
					errors.height = Math.max(errors.height, Math.abs(top - height));
					errors.cap = Math.max(errors.cap, Math.abs(Math.atan2(Math.sin(e.angle + plant.turn - cap), Math.cos(e.angle + plant.turn - cap))));
					essences.push(e.kit === kit && plant.slug === slug);

				});

				const result = { kept: kept.length, elements: trees.decor.elements.length, crowns: crowns.length, errors, essences: essences.every(same => same), hedgehog: trees.fauna.hedgehog === null };

				trees.dispose();

				return result;

			};

			emit({ drawn: check(false), park: check(true) });
		');

		foreach(['drawn' => 'sans plan', 'park' => 'avec un plan'] as $mode => $label) {

			$checked = $result[$mode] ?? [];

			$this->assertEquals($checked['kept'] ?? -1, $checked['elements'] ?? NULL, $label.', chaque arbre posé de la référence devient un élément du décor');
			$this->assertEquals($checked['kept'] ?? -1, $checked['crowns'] ?? NULL, $label.', la faune lit chaque cime');
			$this->assertTrue(($checked['errors']['trunk'] ?? 1) < .01, $label.', chaque tronc est à moins de 1 cm de celui de la référence (au plus loin à '.round(($checked['errors']['trunk'] ?? 1) * 100, 2).' cm)');
			$this->assertTrue(($checked['errors']['height'] ?? 1) < .01, $label.', chaque arbre a la hauteur de la référence à 1 cm près, au haut de son feuillage (au plus loin à '.round(($checked['errors']['height'] ?? 1) * 100, 2).' cm)');
			$this->assertTrue(($checked['errors']['cap'] ?? 1) < 1e-9, $label.', chaque arbre a le cap de la référence');
			$this->assertTrue($checked['essences'] ?? FALSE, $label.', chaque arbre est de l\'essence de la référence');
			$this->assertTrue($checked['hedgehog'] ?? FALSE, $label.', le bourg ne monte pas de hérisson');

		}

		$this->assertEquals(53, $result['drawn']['kept'] ?? NULL, 'sans plan, 53 des 72 arbres de la référence sont posés');
		$this->assertEquals(58, $result['park']['kept'] ?? NULL, 'avec un plan, 58 des 75 arbres de la référence sont posés');

	}

	/**
	 * Chaque arbre prend la forme que la cuisson a tirée de la graine de la référence (`<slug>@<graine>`, `GRAINES` du module de
	 * base/scene) : son volume posé est celui de cette forme, tournée et grandie par son kit, sommet pour sommet. Deux arbres d'une
	 * même essence n'ont jamais la même graine, donc jamais la même forme, et le modèle sans graine n'est posé nulle part.
	 */
	public function testEveryTreeTakesTheFormOfItsSeed(): void {

		$result = $this->run('
			const up = new THREE.Vector3(0, 1, 0);
			const graines = TownTrees.TREES.map(row => row[10]);

			const check = park => {

				const trees = create({ park });
				trees.mount(socle, canvas);

				const kept = TownTrees.TREES.filter(([, , , , , , drawn, planned]) => park ? planned : drawn);
				let error = 0;
				const forms = [];

				trees.decor.elements.forEach((e, index) => {

					const [, , essence, , , , , , , , graine] = kept[index];
					const [kit, slug] = TownTrees.ESSENCES[essence];
					const [plant] = MapSceneDecor.KITS[kit].plants(MapSceneCrops.random(e.seed));
					const form = slug + "@" + graine;

					// La forme comme le kit la pose : tournée de son cap, grandie de son échelle, puis recentrée sur sa boite
					const expected = socle.figure.prop(socle.baked, form, null).geometry;
					// La forme se reconnait à son volume, pas à son nom : deux graines cuites pareilles feraient deux noms et un seul arbre
					const volume = Array.from(expected.attributes.position.array, n => n.toFixed(4)).join();
					expected.applyMatrix4(new THREE.Matrix4().compose(new THREE.Vector3(plant.x, 0, plant.z), new THREE.Quaternion().setFromAxisAngle(up, plant.turn), new THREE.Vector3(plant.scale, plant.scale, plant.scale)));
					expected.computeBoundingBox();
					const centre = expected.boundingBox.getCenter(new THREE.Vector3());
					expected.translate(-centre.x, 0, -centre.z);

					const posed = e.root.children[0].geometry.attributes.position;
					const wanted = expected.attributes.position;

					if(posed.count !== wanted.count) {
						error = Infinity;
					} else {
						for(let i = 0; i < posed.count * 3; i++) {
							error = Math.max(error, Math.abs(posed.array[i] - wanted.array[i]));
						}
					}

					expected.dispose();
					forms.push(essence + "/" + volume);

				});

				trees.dispose();

				return { error, forms: forms.length, distinct: new Set(forms).size };

			};

			const essences = Object.keys(TownTrees.ESSENCES).map(essence => TownTrees.TREES.filter(row => row[2] === essence).map(row => row[10]));
			const baked = TownTrees.TREES.every(([, , essence, , , , , , , , graine]) => common.index.models[TownTrees.ESSENCES[essence][1] + "@" + graine] !== undefined);

			emit({ drawn: check(false), park: check(true), integers: graines.every(Number.isInteger), shared: essences.filter(list => new Set(list).size !== list.length).length, baked });
		');

		foreach(['drawn' => 'sans plan', 'park' => 'avec un plan'] as $mode => $label) {

			$checked = $result[$mode] ?? [];

			$this->assertTrue(($checked['error'] ?? 1) < 1e-5, $label.', chaque arbre posé est la forme de sa graine, sommet pour sommet (au plus loin à '.($checked['error'] ?? '?').' m)');
			$this->assertEquals($checked['forms'] ?? -1, $checked['distinct'] ?? NULL, $label.', deux arbres posés d\'une même essence n\'ont pas le même volume');

		}

		$this->assertTrue($result['integers'] ?? FALSE, 'chaque arbre de la référence porte sa graine');
		$this->assertEquals(0, $result['shared'] ?? NULL, 'aucune graine ne sert deux arbres d\'une même essence');
		$this->assertTrue($result['baked'] ?? FALSE, 'la forme de chaque graine de la référence est cuite');

	}

	/**
	 * La graine d'un arbre rend l'essence voulue, le vert du modèle et le retard de saison de la référence, un demi-mois fois sa
	 * phase sur un tour, à un demi-jour près. Une essence qu'aucune graine ne rend lève.
	 */
	public function testSeedGivesTheEssenceGreenAndLateness(): void {

		$result = $this->run('
			const D = MapSceneDecor;
			const lates = TownTrees.LATE;

			const seeded = TownTrees.TREES.map(([, , essence, , phase]) => {

				const [kit, slug] = TownTrees.ESSENCES[essence];
				const reference = phase / (2 * Math.PI) * .5 * 365 / 12;
				const late = Math.min(lates - 1, Math.round(reference));
				const { seed, plant } = TownTrees.getSeed(kit, slug, late);
				const [again] = D.KITS[kit].plants(MapSceneCrops.random(seed));

				return again.slug === slug && again.green === 0 && seed % lates === late && Math.abs(late - reference) <= .5 && plant.turn === again.turn;

			});

			let thrown = false;

			try {
				TownTrees.getSeed("fruitier", "arbre.sapin", 0);
			} catch(error) {
				thrown = true;
			}

			emit({ seeded: seeded.every(same => same), thrown });
		');

		$this->assertTrue($result['seeded'] ?? FALSE, 'la graine de chaque arbre rend son essence, le vert du modèle et son retard de saison');
		$this->assertTrue($result['thrown'] ?? FALSE, 'une essence que le kit ne tire pas lève');

	}

	/**
	 * Le bourg pose la référence sans en recopier le tirage : un arbre n'y est pas quand il toucherait une emprise du bourg, son
	 * tronc dans une emprise ou sa cime, prise comme la faune la lit (`habitat()`), dans un bâtiment. Chaque arbre retiré l'est
	 * pour un tel contact, ou parce que la référence l'efface. Avec un plan, elle efface les cinq arbres de la route du champ,
	 * du tour de la remorque et de sa diagonale, et pose le pré planté, à la place du champ dessiné.
	 */
	public function testEveryRemovalIsAContact(): void {

		$result = $this->run('
			const touching = (park, all) => {

				const saved = TownTrees.TREES;
				TownTrees.TREES = all ? saved.map(row => [...row.slice(0, 6), true, true, ...row.slice(8)]) : saved;

				const trees = create({ park });
				trees.mount(socle, canvas);

				const footprints = TownTrees.getFootprints(town.index.models, common.index.models, park === false, park ? null : fieldBox);
				const buildings = footprints.filter(footprint => footprint.height !== undefined);
				const contacts = trees.fauna.habitat().trees.map(tree => footprints.some(footprint => TownTrees.distance(tree.p, footprint) < 0) || buildings.some(building => TownTrees.distance(tree.p, building) < tree.reach));

				trees.dispose();
				TownTrees.TREES = saved;

				return contacts;

			};

			const indices = (rows, keep) => rows.map((row, index) => [row, index]).filter(([row]) => keep(row)).map(([, index]) => index);

			const check = park => {

				// Sans plan, la référence ne pose pas le pré planté, ses huit derniers arbres
				const reference = TownTrees.TREES.map((row, index) => index).filter(index => park || index < 72);
				const kept = indices(TownTrees.TREES, row => row[park ? 7 : 6]);
				const all = touching(park, true);

				return {
					kept: touching(park, false).filter(contact => contact).length,
					contacts: reference.filter(index => all[index]),
					removed: reference.filter(index => kept.includes(index) === false)
				};

			};

			emit({ drawn: check(false), park: check(true), meadow: TownTrees.TREES.slice(72).map(row => row[6]) });
		');

		$this->assertEquals(0, $result['drawn']['kept'] ?? NULL, 'sans plan, aucun arbre posé ne touche une emprise du bourg');
		$this->assertEquals(0, $result['park']['kept'] ?? NULL, 'avec un plan, aucun arbre posé ne touche une emprise du bourg');

		$this->assertEquals($result['drawn']['contacts'] ?? NULL, $result['drawn']['removed'] ?? [], 'sans plan, chaque arbre retiré de la référence touche une emprise du bourg, et chacun qui en touche une est retiré');

		// Les cinq arbres que la référence efface avec un plan
		$erased = [25, 36, 55, 56, 76];
		$expected = array_unique(array_merge($result['park']['contacts'] ?? [], $erased));
		sort($expected);

		$this->assertEquals($expected, $result['park']['removed'] ?? NULL, 'avec un plan, chaque arbre retiré touche une emprise du bourg ou est effacé par la référence, et chacun de ceux-là est retiré');

		$this->assertEquals(array_fill(0, 8, FALSE), $result['meadow'] ?? NULL, 'sans plan, le pré planté n\'a pas lieu');

	}

	/**
	 * Avec un plan, chaque arbre posé est à 8 m au moins de la route du champ et à 2,8 m au moins du tour arrondi que suit la
	 * remorque, la règle par laquelle la référence efface les siens (`plan.js:809`, `:1055`). Sans plan, aucun ne s'élève dans le
	 * sol des salaires, et aucune cime ne déborde du plateau ni n'entre dans le garage et la voie du tracteur du champ dessiné.
	 * Dans les deux modes, aucune cime n'entre dans la voie du camion, et aucun tronc, pris dans toute sa largeur, dans une aire
	 * de terre du dépôt ni dans la cour de la ferme.
	 */
	public function testTreesKeepOffTheRoadsAndThePlateauRim(): void {

		$result = $this->run('
			const G = ScenePlanGeometry;
			const rim = TownTrees.getRim();
			const { points, radius } = TownVehicles.ROUTES.tractor;
			const tour = TownMotion.getPath(points, radius);
			const axis = Array.from({ length: Math.floor(tour.length / .25) + 1 }, (_, step) => tour.at(step * .25));
			const truck = TownVehicles.ROUTES.truck;
			const truckPath = TownMotion.getPath(truck.points, truck.radius, truck.cusps);
			const truckAxis = Array.from({ length: Math.floor(truckPath.length / .25) + 1 }, (_, step) => truckPath.at(step * .25));

			const check = park => {

				const trees = create({ park });
				trees.mount(socle, canvas);

				const footprints = TownTrees.getFootprints(town.index.models, common.index.models, park === false, park ? null : fieldBox);
				const road = footprints.filter(footprint => footprint.name.startsWith("field."));
				const crowns = trees.fauna.habitat().trees;
				const { at: [staffX, staffZ] } = TownScene.getStaff(park === false);

				const result = {
					road: road.map(footprint => footprint.name),
					field: Math.min(...crowns.flatMap(tree => road.map(footprint => TownTrees.distance(tree.p, footprint) + footprint.half))),
					tour: Math.min(...crowns.flatMap(tree => axis.map(([x, z]) => Math.hypot(tree.p.x - x, -tree.p.n - z)))),
					staff: crowns.filter(tree => Math.hypot(tree.p.x - staffX, -tree.p.n - staffZ) < TownScene.STAFF.radius).length,
					outside: crowns.filter(tree => G.inside(tree.p, rim) === false || rim.some((a, index) => G.distanceToSegment(tree.p, a, rim[(index + 1) % rim.length]) < tree.reach)).length,
					lane: Math.min(...crowns.map(tree => Math.min(...truckAxis.map(([x, z]) => Math.hypot(tree.p.x - x, -tree.p.n - z))) - tree.reach)) - truck.width / 2,
					apron: Math.min(...crowns.flatMap(tree => footprints.filter(footprint => footprint.name.startsWith("depot.apron")).map(footprint => TownTrees.distance(tree.p, footprint) - Math.max(...tree.e.feet.map(foot => foot.half)) * tree.e.size))),
					farm: Math.min(...crowns.flatMap(tree => footprints.filter(footprint => footprint.name.startsWith("farm.")).map(footprint => TownTrees.distance(tree.p, footprint) - Math.max(...tree.e.feet.map(foot => foot.half)) * tree.e.size))),
					tractor: Math.min(...crowns.flatMap(tree => footprints.filter(footprint => ["garage.drawn", "route.drawn"].includes(footprint.name)).map(footprint => TownTrees.distance(tree.p, footprint) - tree.reach)))
				};

				trees.dispose();

				return result;

			};

			emit({ drawn: check(false), park: check(true) });
		');

		$this->assertEquals(['field.line0', 'field.ribbon0'], $result['park']['road'] ?? NULL, 'la route du champ est une emprise du bourg');
		$this->assertTrue(($result['park']['field'] ?? 0) >= 8, 'avec un plan, aucun arbre n\'est à moins de 8 m de la route du champ (au plus près à '.round($result['park']['field'] ?? 0, 2).' m)');
		$this->assertTrue(($result['park']['tour'] ?? 0) >= 2.8, 'avec un plan, aucun arbre n\'est à moins de 2,8 m du tour de la remorque (au plus près à '.round($result['park']['tour'] ?? 0, 2).' m)');

		$this->assertTrue(($result['drawn']['tractor'] ?? -1) >= 0, 'sans plan, aucune cime n\'entre dans le garage ni dans la voie du tracteur (au plus près à '.round($result['drawn']['tractor'] ?? -1, 2).' m)');

		foreach(['drawn' => 'sans plan', 'park' => 'avec un plan'] as $mode => $label) {
			$this->assertEquals(0, $result[$mode]['staff'] ?? NULL, $label.', aucun arbre n\'a son pied dans le sol des salaires');
			$this->assertEquals(0, $result[$mode]['outside'] ?? NULL, $label.', aucune cime ne déborde du plateau');
			$this->assertTrue(($result[$mode]['lane'] ?? -1) >= 0, $label.', aucune cime n\'entre dans la voie du camion (au plus près à '.round($result[$mode]['lane'] ?? -1, 2).' m)');
			$this->assertTrue(($result[$mode]['apron'] ?? -1) >= 0, $label.', aucun tronc n\'empiète sur une aire de terre du dépôt (au plus près à '.round($result[$mode]['apron'] ?? -1, 2).' m)');
			$this->assertTrue(($result[$mode]['farm'] ?? -1) >= 0, $label.', aucun tronc n\'empiète sur la cour de la ferme (au plus près à '.round($result[$mode]['farm'] ?? -1, 2).' m)');
		}

	}

	/**
	 * Avec un plan, la tablée des salaires se tient à l'écart de leur pile, dans la clairière : entre le socle plein de la pile
	 * (`TownPlaces.getStaffDoor()`) et ce que la fête pose au sol, table et bancs, barbecue ou bonhomme de neige et convives, il
	 * reste une bande d'herbe d'au moins 1,4 m, de quoi passer entre la pile et une tablée de neuf (seuil retenu le 31/10),
	 * pour une équipe de sept (la 7) comme pour la plus grande (`TownPeople.PARTY`), dont les places debout de l'est
	 * sont les plus proches de la pile. La bande se mesure au pire : le socle est celui de la pile la plus haute, et chaque
	 * convive compte par la silhouette la plus large, bras compris. Aucune cime, prise comme la faune la lit (`habitat()`), ne
	 * passe à moins d'un demi-mètre de la tablée, ni la rue du champ réel (retour du 31/10). Toute la fête se tient sur un sol
	 * qui ouvre les salaires au clic (`TownScene.STAFF`).
	 */
	public function testPicnicStandsOffThePileInItsClearing(): void {

		$result = $this->run('
			const trees = create({ park: true });
			trees.mount(socle, canvas);
			const crowns = trees.fauna.habitat().trees;
			trees.dispose();

			const { pile } = TownScene.getStaff(false);
			const socleReach = TownScene.PILE_STEP * 2 + TownCoins.DRUM[0];

			// Une emprise de modèle du décor, posée comme `TownDecor` la pose, en coins [x, z] du plateau
			const corners = slug => {
				const spot = TownDecor.SPOTS[slug];
				const [x, z, turn] = TownDecor.getSpot(spot, false);
				const [[x0, , z0], [x1, , z1]] = town.index.models[slug].box;
				return [[x0, z0], [x1, z0], [x1, z1], [x0, z1]].map(corner => TownPeople.getPoint({ at: [x, z], turn, scale: spot.scale }, corner));
			};

			// Un convive compte par la plus grande demi-largeur des silhouettes de la fête, comme une personne à son poste
			// (`TownTrees.getFootprints()`)
			const body = Math.max(...TownPeople.GUESTS.flatMap(slug => common.index.models[slug].box.flatMap(([x, , z]) => [Math.abs(x), Math.abs(z)]))) * TownPeople.SCALE;
			const anchors = slug => town.index.models[slug].anchors;
			const guests = Object.keys(TownPeople.PARTY).map(role => TownPeople.feast(role, anchors, 1, false).at);

			const G = ScenePlanGeometry;
			const plan = ([x, z]) => ({ x, n: -z });
			const shapes = ["table-pique-nique", "barbecue", "bonhomme-neige"].map(slug => ({ name: slug, points: corners(slug).map(plan) }));

			// L écart d un point à la tablée des `count` premiers convives : négatif dans une emprise
			const gap = (p, count) => Math.min(
				...shapes.map(shape => TownTrees.distance(p, shape)),
				...guests.slice(0, count).map(at => G.length(G.sub(p, plan(at))) - body)
			);

			const ribbon = TownTrees.getFootprints(town.index.models, common.index.models, false, null).find(footprint => footprint.name === "field.ribbon0");
			const outline = [...shapes.flatMap(shape => shape.points), ...guests.map(plan)];

			// Le sol qui se clique sous la fête, celui des salaires et celui que `TownPlaces.addFeast()` pose autour du milieu de la table
			// et du barbecue
			const { at: staffAt } = TownScene.getStaff(false);
			const grounds = [[staffAt, TownScene.STAFF.radius], [TownDecor.getFeast(), TownScene.STAFF.feast]];

			emit({
				seven: gap(plan(pile), 7) - socleReach,
				nine: gap(plan(pile), guests.length) - socleReach,
				guests: guests.length,
				crown: Math.min(...crowns.map(tree => gap(tree.p, guests.length) - tree.reach)),
				road: Math.min(...outline.map(p => TownTrees.distance(p, ribbon))),
				unclickable: outline.filter(p => grounds.every(([[x, z], radius]) => Math.hypot(p.x - x, -p.n - z) > radius)).length
			});
		');

		$this->assertEquals(9, $result['guests'] ?? NULL, 'la fête a neuf places');
		$this->assertTrue(($result['seven'] ?? 0) >= 1.4, 'pour sept convives, la bande d\'herbe entre le socle de la pile et la tablée fait au moins 1,4 m ('.round($result['seven'] ?? 0, 2).' m)');
		$this->assertTrue(($result['nine'] ?? 0) >= 1.4, 'pour neuf convives, elle fait au moins 1,4 m ('.round($result['nine'] ?? 0, 2).' m)');
		$this->assertTrue(($result['crown'] ?? 0) >= .5, 'aucune cime ne passe à moins de 0,5 m de la tablée (au plus près à '.round($result['crown'] ?? 0, 2).' m)');
		$this->assertEquals(0, $result['unclickable'] ?? NULL, 'chaque coin de la table, du barbecue et du bonhomme, et chaque convive, est sur un sol qui ouvre les salaires');
		$this->assertTrue(($result['road'] ?? 0) >= .5, 'la rue du champ réel reste à 0,5 m de la tablée (au plus près à '.round($result['road'] ?? 0, 2).' m)');

	}

	/**
	 * Chaque arbre se balance comme la référence, décalé de ses voisins par sa phase : un point du modèle, ici le haut de l'arbre
	 * au-dessus de son tronc, est là où la référence le porte, racine au tronc, tournée de x, du cap puis de z.
	 */
	public function testTreesSwayLikeTheReference(): void {

		$result = $this->run('
			const trees = create();
			trees.mount(socle, canvas);

			const [shiftX, shiftZ] = TownTrees.SHIFT;
			const kept = TownTrees.TREES.filter(([, , , , , , drawn]) => drawn);
			const axis = (x, y, z) => new THREE.Vector3(x, y, z);

			const errors = seconds => {

				trees.update(seconds * 1000, "2026-08-20", decorPath, camera, controls);

				return trees.decor.elements.map((e, index) => {

					const [x, z, essence, cap, phase, , , , , , graine] = kept[index];
					const [kit, slug] = TownTrees.ESSENCES[essence];
					const [plant] = MapSceneDecor.KITS[kit].plants(MapSceneCrops.random(e.seed));
					const form = slug + "@" + graine;
					const foot = trees.decor.foot(form);
					const height = common.index.models[form].h;
					const mesh = e.root.children[0];

					// Le haut de l arbre au-dessus de son tronc, dans la géométrie du décor, puis dans le modèle de la référence
					e.root.updateMatrixWorld(true);
					const shown = mesh.localToWorld(axis(e.feet[0].x, height * plant.scale, e.feet[0].z));

					const rotation = new THREE.Quaternion().setFromAxisAngle(axis(1, 0, 0), .016 * Math.sin(1.7 * seconds + 2 * phase))
						.multiply(new THREE.Quaternion().setFromAxisAngle(axis(0, 1, 0), cap))
						.multiply(new THREE.Quaternion().setFromAxisAngle(axis(0, 0, 1), .022 * Math.sin(1.3 * seconds + phase)));
					const reference = axis(foot.x, height, foot.z).multiplyScalar(plant.scale * e.size).applyQuaternion(rotation).add(axis(x + shiftX, 0, z + shiftZ));

					return shown.distanceTo(reference);

				});

			};

			const tops = trees.decor.elements.map(e => new THREE.Box3().setFromObject(e.root).max.y);
			const swayed = errors(5);
			const moved = trees.decor.elements.filter((e, index) => Math.abs(new THREE.Box3().setFromObject(e.root).max.y - tops[index]) > 1e-4).length;

			emit({ error: Math.max(...swayed, ...errors(7.3)), moved, elements: trees.decor.elements.length });

			trees.dispose();
		');

		$this->assertTrue(($result['error'] ?? 1) < 1e-6, 'le haut de chaque arbre est là où la référence le porte en se balançant (au plus loin à '.round(($result['error'] ?? 1) * 100, 4).' cm)');
		$this->assertEquals($result['elements'] ?? -1, $result['moved'] ?? NULL, 'chaque arbre se balance');

	}

	/**
	 * Les poules suivent le champ (`TownAnimals.getHens()`) : avec un plan au pied du hangar, sans plan sur le plateau. Leur
	 * emprise les suit, jusque dans un hangar déplacé.
	 */
	public function testHensFootprintFollowsTheHangar(): void {

		$result = $this->run('
			const hens = drawnField => {
				const { points: [point] } = TownTrees.getFootprints(town.index.models, common.index.models, drawnField, drawnField ? fieldBox : null).find(({ name }) => name === "hens");
				const [x, z] = TownAnimals.getHens(drawnField);
				return { footprint: [point.x, point.n], hens: [x, -z] };
			};

			const park = hens(false);
			const drawn = hens(true);

			const at = TownField.HANGAR.at;
			TownField.HANGAR.at = [at[0], at[1] - 8];
			const moved = hens(false);
			TownField.HANGAR.at = at;

			emit({ park, drawn, moved: moved.footprint[1] - park.footprint[1] });
		');

		$this->assertEquals($result['park']['hens'] ?? NULL, $result['park']['footprint'] ?? [], 'avec un plan, les arbres évitent les poules au pied du hangar');
		$this->assertEquals($result['drawn']['hens'] ?? NULL, $result['drawn']['footprint'] ?? [], 'sans plan, sur le plateau');
		$this->assertEquals(8.0, round($result['moved'] ?? 0, 2), 'le hangar déplacé de 8 m vers le nord emmène les poules et leur emprise');

	}

	/**
	 * Chaque place qu'un oiseau peut prendre autour de chaque arbre monté, au degré près, en dix pas jusqu'à l'écart du plan, aux deux
	 * plafonds, et que `MapSceneFauna.clear()` accepte, reste hors de chaque emprise et dans le bord. Une emprise qu'un anneau
	 * atteint, puis une arête du bord, retirées de `beds`, laissent passer une place sur elles : le relevé sait échouer.
	 */
	public function testEveryAcceptedPerchKeepsOffFootprints(): void {

		$result = $this->run('
			const trees = create();
			trees.mount(socle, canvas);

			const F = MapSceneFauna;
			const G = ScenePlanGeometry;
			const footprints = TownTrees.getFootprints(town.index.models, common.index.models, drawnField, fieldBox);
			const rim = TownTrees.getRim();
			const beds = trees.fauna.geometry.beds;
			const crowns = trees.fauna.habitat().trees;

			// Chaque place candidate, avec la marge que `perch()` demande à son plafond, de l\'écart du bourg jusqu\'au plus grand de
			// celui du plan : l\'anneau du bourg seul n\'atteint aucune emprise, et le relevé n\'aurait plus de quoi échouer
			const near = trees.fauna.perchAway[0];
			const candidates = trees.fauna.birds.flatMap(bird => {
				const scale = F.CAP / bird.size;
				return crowns.flatMap(tree => Array.from({ length: 360 }, (_, degree) => degree * Math.PI / 180).flatMap(angle => Array.from({ length: 10 }, (_, step) => (near + (F.PERCH[1] - near) * step / 9) * scale).map(away => ({
					p: G.add(tree.p, G.mul({ x: Math.cos(angle), n: Math.sin(angle) }, tree.reach + away)),
					margin: F.ROOM * scale
				}))));
			});

			const accepted = blocks => candidates.filter(({ p, margin }) => F.clear(p, blocks, margin));
			const wrong = (places, against) => places.filter(({ p, margin }) => G.inside(p, rim) === false || rim.some((a, index) => G.distanceToSegment(p, a, rim[(index + 1) % rim.length]) < margin) || against.some(footprint => TownTrees.distance(p, footprint) < margin)).length;

			const whole = accepted(trees.fauna.blocks());

			// Une emprise que l\'anneau d\'un arbre atteint, et l\'arête du bord au-delà de laquelle le plus de places
			// tombent : celle d\'un coin arrondi est trop courte pour que ses voisines ne couvrent pas encore tout le
			// dehors qu\'elle borde
			const reached = footprints.find(footprint => candidates.some(({ p }) => TownTrees.distance(p, footprint) < 0));
			const solids = trees.decor.solids();
			const withoutFootprint = accepted([...TownTrees.getBeds(footprints.filter(footprint => footprint !== reached)), ...solids]);
			// Les bandes du dehors viennent en dernier dans `beds`, une par arête dans l\'ordre du bord
			const beyond = rim.map(() => 0);
			candidates.filter(({ p }) => G.inside(p, rim) === false).forEach(({ p }) => {
				const gaps = rim.map((a, index) => G.distanceToSegment(p, a, rim[(index + 1) % rim.length]));
				beyond[gaps.indexOf(Math.min(...gaps))]++;
			});
			const edge = beyond.indexOf(Math.max(...beyond));
			const withoutEdge = accepted([...beds.filter((_, index) => index !== beds.length - rim.length + edge), ...solids]);

			emit({
				candidates: candidates.length,
				accepted: whole.length,
				wrong: wrong(whole, footprints),
				reached: reached?.name ?? null,
				onReached: wrong(withoutFootprint, [reached]),
				outside: withoutEdge.filter(({ p }) => G.inside(p, rim) === false).length
			});

			trees.dispose();
		');

		$this->assertTrue(($result['accepted'] ?? 0) > 0, 'des places restent aux oiseaux');
		$this->assertEquals(0, $result['wrong'] ?? NULL, 'aucune place acceptée ne touche une emprise ni ne sort du plateau ('.($result['accepted'] ?? 0).' places sur '.($result['candidates'] ?? 0).')');
		$this->assertDiffer(NULL, $result['reached'] ?? NULL, 'un anneau atteint une emprise');
		$this->assertTrue(($result['onReached'] ?? 0) > 0, 'sans l\'emprise '.($result['reached'] ?? '').', une place acceptée tombe dessus');
		$this->assertTrue(($result['outside'] ?? 0) > 0, 'sans une arête du bord, une place acceptée sort du plateau');

	}

	/**
	 * Une heure de séance à dix images par seconde, la vue posée ailleurs toutes les deux minutes : chaque oiseau posé l'est hors
	 * des emprises, sur le plateau, et à sa place dans le monde. Sans l'emprise que leurs places atteignent le plus, la séance
	 * pose un oiseau dessus.
	 */
	public function testLongSessionKeepsBirdsOffFootprints(): void {

		$result = $this->run('
			const F = MapSceneFauna;

			// L\'emprise retirée par le mutant : celle qui porte le plus de places qu\'un oiseau peut prendre autour d\'une cime, à
			// l\'écart du plan, comme `reached` de testEveryAcceptedPerchKeepsOffFootprints. Un mutant qui retire une emprise
			// qu\'aucune place n\'atteint ne prouve rien : la séance n\'a pas de quoi s\'y poser. Le nom la désigne, il doit être
			// le sien seul
			const reached = (() => {

				const trees = create();
				trees.mount(socle, canvas);

				const footprints = TownTrees.getFootprints(town.index.models, common.index.models, drawnField, fieldBox);
				const scales = [...new Set(trees.fauna.birds.map(bird => F.CAP / bird.size))];
				const places = trees.fauna.habitat().trees.flatMap(tree => scales.flatMap(scale => Array.from({ length: 360 }, (_, degree) => degree * Math.PI / 180).flatMap(angle => Array.from({ length: 10 }, (_, step) => (F.PERCH[0] + (F.PERCH[1] - F.PERCH[0]) * step / 9) * scale).map(away => ScenePlanGeometry.add(tree.p, ScenePlanGeometry.mul({ x: Math.cos(angle), n: Math.sin(angle) }, tree.reach + away))))));

				trees.dispose();

				const counted = footprints
					.filter(footprint => footprints.filter(other => other.name === footprint.name).length === 1)
					.map(footprint => ({ name: footprint.name, places: places.filter(p => TownTrees.distance(p, footprint) < 0).length }))
					.sort((a, b) => b.places - a.places);

				return counted[0] ?? { name: null, places: 0 };

			})();

			const session = drop => {

				const trees = create();

				if(drop !== null) {
					const original = TownTrees.getBeds;
					TownTrees.getBeds = footprints => original(footprints.filter(footprint => footprint.name !== drop));
					trees.mount(socle, canvas);
					TownTrees.getBeds = original;
					// Contre leur cime, les oiseaux du bourg n\'atteignent pas l\'emprise retirée : ceux de la séance
					// témoin prennent l\'écart du plan
					trees.fauna.perchAway = MapSceneFauna.PERCH;
				} else {
					trees.mount(socle, canvas);
				}

				const footprints = TownTrees.getFootprints(town.index.models, common.index.models, drawnField, fieldBox);
				const rim = TownTrees.getRim();
				const G = ScenePlanGeometry;
				const camera = new THREE.PerspectiveCamera(30, 1854 / 900, 1, 3000);
				const controls = { target: new THREE.Vector3() };
				const places = new Map();
				let misplaced = 0;
				// Ce dont un oiseau posé passe le bord de sa cime, rapporté à son plus grand grossissement : la vue change le sien
				// après qu\'il s\'est posé
				let beyond = 0;

				for(let step = 0; step < 36000; step++) {

					const view = Math.floor(step / 1200);
					controls.target.set(-50 + (view * 37) % 120, 0, -45 + (view * 53) % 105);
					camera.position.copy(controls.target).add(start.eye.clone().sub(start.target).multiplyScalar((view % 2) ? .25 : .6));
					camera.lookAt(controls.target);
					camera.updateMatrixWorld();

					trees.update(step * 100, "2026-08-10", decorPath, camera, controls);

					for(const bird of trees.fauna.birds) {

						if(bird.place === null || bird.flight !== null) {
							continue;
						}

						const { p, tree } = bird.place;
						places.set(p.x.toFixed(3) +","+ p.n.toFixed(3), p);
						beyond = Math.max(beyond, (G.length(G.sub(p, tree.p)) - tree.reach) / (MapSceneFauna.CAP / bird.size));

						const position = bird.perched.root.getWorldPosition(new THREE.Vector3());

						if(Math.hypot(position.x - p.x, position.z + p.n) > .001) {
							misplaced++;
						}

					}

				}

				trees.dispose();

				const all = [...places.values()];

				return {
					places: all.length,
					misplaced,
					beyond,
					wrong: all.filter(p => G.inside(p, rim) === false || footprints.some(footprint => TownTrees.distance(p, footprint) < 0)).length,
					onDropped: all.filter(p => footprints.some(footprint => footprint.name === drop && TownTrees.distance(p, footprint) < 0)).length
				};

			};

			emit({ whole: session(null), reached, without: session(reached.name) });
		');

		$this->assertTrue(($result['whole']['places'] ?? 0) > 20, 'les oiseaux changent de place pendant la séance');
		$this->assertEquals(0, $result['whole']['wrong'] ?? NULL, 'aucun oiseau ne se pose sur une emprise ni hors du plateau');
		$this->assertEquals(0, $result['whole']['misplaced'] ?? NULL, 'un oiseau posé est dans le monde à sa place');
		$this->assertTrue(($result['whole']['beyond'] ?? 1) <= .05 + 1e-9, 'un oiseau se pose contre la cime, à au plus 0,05 de son plafond de son bord, soit '.($result['whole']['beyond'] ?? '?'));
		$this->assertTrue(($result['reached']['places'] ?? 0) > 0, 'les places des oiseaux atteignent une emprise : le mutant a de quoi mordre');
		$this->assertTrue(($result['without']['onDropped'] ?? 0) > 0, 'sans l\'emprise '.($result['reached']['name'] ?? '?').' dans beds, un oiseau s\'y pose');

	}

	public function testSeasonFollowsTheDate(): void {

		$result = $this->run('
			const trees = create();
			trees.mount(socle, canvas);

			const autumn = date => {
				trees.update(0, date, decorPath, camera, controls);
				return trees.decor.seasonUniforms.decorAutumn.value.toArray();
			};

			emit({ early: autumn("2026-10-15"), late: autumn("2026-10-28") });

			trees.dispose();
		');

		$this->assertDiffer($result['early'] ?? NULL, $result['late'] ?? NULL, 'le 28 octobre ne se teint pas comme le 15');

	}

	/**
	 * Le chemin du décor prend la couleur que la saison passe à `update()`, rapportée à son chemin d'été comme dans la scène du plan.
	 */
	public function testDecorPathFollowsTheSeason(): void {

		$result = $this->run('
			const trees = create();
			trees.mount(socle, canvas);

			const summer = new THREE.Color(MapSceneDecor.PATH_SUMMER);
			const winter = [.75, .7, .5];
			const round = values => values.map(value => Math.round(value * 1e6) / 1e6);

			trees.update(0, "2026-01-13", winter, camera, controls);

			emit({
				tinted: round(trees.decor.seasonUniforms.decorPath.value.toArray()),
				expected: round([winter[0] / summer.r, winter[1] / summer.g, winter[2] / summer.b])
			});

			trees.dispose();
		');

		$this->assertEquals($result['expected'] ?? NULL, $result['tinted'] ?? NULL, 'le chemin du décor des arbres a la couleur passée par la saison');

	}

	/**
	 * Un fruitier répond au clic du jour où ses fruits sont pleins à la veille de celui où ils commencent à tomber, tous ensemble
	 * comme dans la référence, et jamais un arbre sans fruits.
	 */
	public function testFruitedTreesAnswerInTheirWindow(): void {

		$result = $this->run('
			const trees = create();
			trees.mount(socle, canvas);

			const targets = date => {
				trees.update(0, date, decorPath, camera, controls);
				return trees.getTargets();
			};
			const day = offset => new Date(Date.UTC(2026, 0, 1) + offset * 86400000).toISOString().slice(0, 10);

			const { fruit } = TownTrees.calendar(trees.getRows(socle));
			const full = Math.ceil(fruit.from + fruit.days);
			const fallen = Math.ceil(273 + fruit.fall.from);
			const bare = trees.decor.elements.filter(e => trees.fruited.every(tree => tree.e !== e)).map(e => e.root);

			emit({
				september: targets("2026-09-01").length,
				december: targets("2026-12-15").length,
				eve: targets(day(full - 1)).length,
				first: targets(day(full)).length,
				last: targets(day(fallen - 1)).length,
				after: targets(day(fallen)).length,
				fruited: trees.fruited.length,
				bare: bare.length,
				bareTargeted: ["2026-07-01", "2026-08-20", "2026-09-15"].some(date => targets(date).some(root => bare.includes(root)))
			});

			trees.dispose();
		');

		$this->assertTrue(($result['september'] ?? 0) > 0, 'en septembre, des fruitiers répondent au clic');
		$this->assertEquals(0, $result['december'] ?? NULL, 'en décembre, aucun');
		$this->assertEquals(0, $result['eve'] ?? NULL, 'la veille des fruits pleins, aucun fruitier ne répond');
		$this->assertEquals($result['fruited'] ?? -1, $result['first'] ?? NULL, 'le jour des fruits pleins, tous répondent');
		$this->assertEquals($result['fruited'] ?? -1, $result['last'] ?? NULL, 'la veille de leur chute, tous répondent encore');
		$this->assertEquals(0, $result['after'] ?? NULL, 'le jour où ils commencent à tomber, aucun');
		$this->assertTrue(($result['bare'] ?? 0) > 0, 'la forêt porte des arbres sans fruits');
		$this->assertFalse($result['bareTargeted'] ?? TRUE, 'un arbre sans fruits ne répond jamais');

	}

	/**
	 * Chaque jour de l'année, les feuilles d'un feuillu, leur teinte et les fruits d'un fruitier sont ceux que la référence calcule
	 * (`saisons.js`, FEUILLAGE, TEINTE et FRUITS), avec son retard d'arbre en jours entiers. La teinte se lit dans le nuanceur que le
	 * décor compile, son jour comme sa fonction `decorTint()`, pas dans une copie de sa formule. Le houppier fond d'un bloc vers le
	 * coeur de la référence, et les fruits rentrent dedans en tombant.
	 */
	public function testLeavesTintAndFruitsFollowTheReferenceYear(): void {

		$result = $this->run('
			const trees = create();
			trees.mount(socle, canvas);

			const clamp = (x, a = 0, b = 1) => Math.min(b, Math.max(a, x));
			const smooth = k => { k = clamp(k); return k * k * (3 - 2 * k); };
			const key = (keys, m) => {
				let i = 0;
				while(i < keys.length - 2 && m >= keys[i + 1][0]) i++;
				const [[m0, a], [m1, b]] = [keys[i], keys[i + 1]];
				const k = smooth((m - m0) / (m1 - m0));
				return (typeof a === "number") ? a + (b - a) * k : a.map((v, j) => v + (b[j] - v) * k);
			};
			const spring = [1.6, 1.5, .7];
			const TEINTE = [[0, spring], [2.3, spring], [4.4, [1, 1, 1]], [9, [1, 1, 1]], [9.35, [5.6, 1.4, .6]], [9.7, [8.5, .42, .4]], [10.9, [6.5, .3, .4]], [11.4, spring], [12, spring]];
			const FEUILLAGE = [[0, 0], [2.3, 0], [4.2, 1], [9.7, 1], [10.8, 0], [12, 0]];
			const FRUITS = [[0, 0], [6.6, 0], [7.6, 1], [9.4, 1], [9.9, 0], [12, 0]];
			const month = days => days * 12 / 365;

			const toon = { uniforms: {}, vertexShader: THREE.ShaderLib.toon.vertexShader, fragmentShader: THREE.ShaderLib.toon.fragmentShader };
			trees.decor.material.onBeforeCompile(toon);
			const [, argument] = toon.fragmentShader.match(/decorTint\(clamp\((.*?), 0\., 365\.\)\)/);
			const tintDay = new Function("decorSpring", "vSeason", "return " + argument + ";");
			// Le corps GLSL de decorTint() se lit tel quel en JS, avec ses trois fonctions
			const [, body] = toon.fragmentShader.match(/vec3 decorTint\(float day\) \{\n([\s\S]*?)\n\}/);
			const decorTint = new Function("vec3", "mix", "smoothstep", "return day => {" + body + "};")(
				(...rgb) => rgb,
				(a, b, k) => a.map((value, j) => value + (b[j] - value) * k),
				(from, to, x) => { const k = clamp((x - from) / (to - from)); return k * k * (3 - 2 * k); }
			);

			const feuillus = trees.flight.trees;
			let leaves = 0, tint = 0, fruits = 0, flight = 0;

			// Le retard que le bourg donne à chaque arbre est celui de sa phase dans la référence, un demi-mois par tour, à un demi-jour près
			const lateness = Math.max(...trees.getRows(socle).map(row => Math.abs(row.late - row.phase / 6.28 * .5 * 365 / 12)));

			for(let days = 0; days < 365; days++) {

				const date = new Date(Date.UTC(2026, 0, 1) + days * 86400000).toISOString().slice(0, 10);
				trees.update(0, date, decorPath, camera, controls);

				const uniform = trees.decor.seasonUniforms.decorSpring.value;
				const m = month(days);

				for(const tree of feuillus) {
					leaves = Math.max(leaves, Math.abs(trees.decor.leaves(tree.late) - key(FEUILLAGE, clamp(m - month(tree.late), 0, 12))));
					const shaded = decorTint(clamp(tintDay(uniform, { y: tree.late }), 0, 365));
					const reference = key(TEINTE, clamp(m - month(tree.late * .5), 0, 12));
					tint = Math.max(tint, ...shaded.map((value, j) => Math.abs(value - reference[j])));
				}

				for(const tree of trees.fruited) {
					fruits = Math.max(fruits, Math.abs(trees.decor.fruits(tree.late) - key(FRUITS, m)));
				}

				const green = new THREE.Color(TownTrees.FLIGHT.green);
				const reference = key(TEINTE, m).map((value, j) => value * green.toArray()[j]);
				flight = Math.max(flight, ...trees.flight.mesh.material.color.toArray().map((value, j) => Math.abs(value - reference[j])));

			}

			// Le houppier fond d\'un bloc vers le coeur de la référence, et les fruits vers leur pivot, sur le tronc : la chaîne de pièces
			// de bois de chaque modèle, relevée sur la paire de modèles (le rond se fourche en 966, le fruitier n\'a qu\'une pièce),
			// suivie entre le pied et le haut de chaque pièce, centres de la moitié basse et de la moitié haute de ses sommets, puis à la
			// verticale du dernier haut. La hauteur se compare au coeur de la référence, à 1 cm, et la place à plat au tronc, à 1 mm.
			// La charpente varie avec la forme : aux graines de BARE, aucune branche seule ne reprend le haut du tronc, et la chaîne
			// s\'arrête au tronc
			const CHAIN = { arbre: [0, 966], "arbre.peuplier": [0, 276, 294], "fruitier.rouge": [0] };
			const BARE = { arbre: [14, 38, 49, 52, 53, 54, 82, 159], "arbre.peuplier": [5, 16, 20, 37, 40], "fruitier.rouge": [] };
			const { coeur: heart, pivot: axle } = TownTrees.FRUIT_PIVOT;
			const rows = trees.getRows(socle);
			let height = 0, flat = 0, kinds = 0;

			for(const e of trees.decor.elements) {

				const row = rows[e.id - 1];

				if(row.coeur === null) {
					continue;
				}

				const slug = TownTrees.ESSENCES[row.essence][1];
				const { position, season, anchor } = e.root.children[0].geometry.attributes;
				const parts = trees.decor.baked.index.models[slug + "@" + row.graine].parts;
				const starts = parts.reduce((list, part) => [...list, list.at(-1) + part.count], [0]);

				const woods = (BARE[slug].includes(row.graine) ? [0] : CHAIN[slug]).map(from => {
					const count = parts[starts.indexOf(from)].count;
					const distinct = new Map();
					for(let i = from; i < from + count; i++) {
						const vertex = new THREE.Vector3().fromBufferAttribute(position, i);
						distinct.set(vertex.toArray().map(n => n.toFixed(4)).join(","), vertex);
					}
					const sorted = [...distinct.values()].sort((a, b) => a.y - b.y);
					const half = Math.floor(sorted.length / 2);
					const centre = list => list.reduce((sum, vertex) => sum.add(vertex), new THREE.Vector3()).divideScalar(list.length);
					return { low: centre(sorted.slice(0, half)), high: centre(sorted.slice(sorted.length - half)) };
				});

				const onTrunk = y => {
					const wood = woods.find(wood => y <= wood.high.y);
					return (wood === undefined) ? woods.at(-1).high.clone().setY(y) : new THREE.Vector3().lerpVectors(wood.low, wood.high, Math.max(0, (y - wood.low.y) / (wood.high.y - wood.low.y)));
				};

				const expected = { [MapSceneDecor.SEASON_LEAF]: row.coeur, [MapSceneDecor.SEASON_FRUIT]: row.coeur * axle / heart };
				const seen = new Set();

				for(let i = 0; i < season.count; i++) {

					const kind = season.getX(i);

					if(expected[kind] === undefined) {
						continue;
					}

					seen.add(kind);

					const point = new THREE.Vector3().fromBufferAttribute(anchor, i);
					const trunk = onTrunk(expected[kind] / e.size);

					height = Math.max(height, Math.abs(point.y * e.size - expected[kind]));
					flat = Math.max(flat, Math.hypot(point.x - trunk.x, point.z - trunk.z) * e.size);

				}

				kinds = Math.max(kinds, seen.size);

			}

			// À mi-chute des fruits, m 9,65, la référence ne montre plus aucun fruit : ils sont rentrés dans le houppier encore plein, en
			// fondant vers leur pivot. Un sommet de fruit est dedans quand des feuilles de son plant, vues du coeur dans sa direction à
			// 25° près, vont plus loin que lui. Un fruit du plant se lit à son pivot, sur le même tronc que ce coeur
			const fall = Math.round(9.65 * 365 / 12);
			const shrink = key(FRUITS, month(fall));
			let depth = 0, dropped = 0;

			for(const e of trees.decor.elements) {

				const { position, season, anchor } = e.root.children[0].geometry.attributes;
				const crowns = new Map();

				for(let i = 0; i < season.count; i++) {

					if(season.getX(i) !== MapSceneDecor.SEASON_LEAF) {
						continue;
					}

					const centre = new THREE.Vector3().fromBufferAttribute(anchor, i);
					const name = centre.toArray().map(n => n.toFixed(4)).join(",");
					const crown = crowns.get(name) ?? { centre, leaves: [] };

					crown.leaves.push(new THREE.Vector3().fromBufferAttribute(position, i).sub(centre));
					crowns.set(name, crown);

				}

				for(let i = 0; i < season.count; i++) {

					if(season.getX(i) !== MapSceneDecor.SEASON_FRUIT) {
						continue;
					}

					dropped++;

					const pivot = new THREE.Vector3().fromBufferAttribute(anchor, i);
					const point = new THREE.Vector3().fromBufferAttribute(position, i).sub(pivot).multiplyScalar(shrink).add(pivot);
					const crown = [...crowns.values()].reduce((best, crown) => (Math.hypot(crown.centre.x - pivot.x, crown.centre.z - pivot.z) < Math.hypot(best.centre.x - pivot.x, best.centre.z - pivot.z)) ? crown : best);

					const away = point.sub(crown.centre);
					const reach = Math.max(0, ...crown.leaves.filter(leaf => leaf.dot(away) > Math.cos(25 * Math.PI / 180) * leaf.length() * away.length()).map(leaf => leaf.length()));

					depth = Math.max(depth, away.length() / reach);

				}

			}

			emit({ lateness, feuillus: feuillus.length, fruited: trees.fruited.length, lates: new Set(feuillus.map(tree => tree.late)).size, leaves, tint, fruits, flight, height, flat, kinds, shrink, dropped, depth });

			trees.dispose();
		');

		$this->assertTrue(($result['feuillus'] ?? 0) > 0 and ($result['fruited'] ?? 0) > 0, 'le bourg porte des feuillus et des fruitiers');
		$this->assertTrue(($result['lates'] ?? 0) > 1, 'les feuillus ne débourrent pas tous le même jour');
		$this->assertTrue(($result['lateness'] ?? 1) <= .5 + 1e-9, 'chaque arbre a le retard de sa phase dans la référence, à un demi-jour près, écart '.($result['lateness'] ?? '?'));
		$this->assertTrue(($result['leaves'] ?? 1) < 1e-6, 'les feuilles suivent celles de la référence, écart '.($result['leaves'] ?? '?'));
		$this->assertTrue(($result['tint'] ?? 1) < 1e-6, 'la teinte du nuanceur suit celle de la référence, écart '.($result['tint'] ?? '?'));
		$this->assertTrue(($result['fruits'] ?? 1) < 1e-6, 'les fruits suivent ceux de la référence, sans retard, écart '.($result['fruits'] ?? '?'));
		$this->assertTrue(($result['flight'] ?? 1) < 1e-6, 'la volée prend le vert de la référence teint du jour, écart '.($result['flight'] ?? '?'));
		$this->assertEquals(2, $result['kinds'] ?? NULL, 'un fruitier porte des feuilles et des fruits');
		$this->assertTrue(($result['height'] ?? 1) < .01, 'chaque feuille fond vers le coeur de la référence et chaque fruit vers son pivot, à 1 cm, écart '.($result['height'] ?? '?'));
		$this->assertTrue(($result['flat'] ?? 1) < .001, 'le coeur et le pivot sont sur le tronc, à 1 mm, écart '.($result['flat'] ?? '?'));
		$this->assertTrue(($result['shrink'] ?? 0) > .2 and ($result['shrink'] ?? 1) < .8, 'm 9,65 tombe au milieu de la chute des fruits : '.($result['shrink'] ?? '?'));
		$this->assertTrue(($result['dropped'] ?? 0) > 0, 'les fruitiers du bourg portent des fruits');
		// Rapport de la distance au coeur d'un sommet de fruit à celle des feuilles dans sa direction : 0,49 au plus quand les fruits
		// fondent vers leur pivot, 1,04 quand chacun se réduit sur place, où la référence n'en montre déjà plus
		$this->assertTrue(($result['depth'] ?? 1) < 1, 'à mi-chute, chaque sommet de fruit est rentré dans le houppier de son plant, rapport '.($result['depth'] ?? '?'));

	}

	/**
	 * La volée de la référence : 360 feuilles tirées de sa suite de graine 5, qui ne volent que de m 9 à 11,4, chacune autour de son
	 * feuillu à son tour, posée comme la référence la pose, et cachée quand la force de son arbre ne la laisse pas partir.
	 */
	public function testFlightFollowsTheReference(): void {

		$result = $this->run('
			const trees = create();
			trees.mount(socle, canvas);

			const suite = seed => {
				let s = seed * 9301 + 49297;
				return () => { s = (s * 16807) % 2147483647; return (s & 0xffffff) / 0x1000000; };
			};
			const hasard = suite(5);
			const volee = Array.from({ length: 360 }, () => [hasard(), hasard(), hasard(), hasard()]);
			const visible = date => {
				trees.update(5000, date, decorPath, camera, controls);
				return trees.flight.mesh.visible;
			};

			const summer = visible("2026-08-20");
			const december = visible("2026-12-15");
			const november = visible("2026-11-05");

			const T = 5;
			const { mesh, trees: feuillus } = trees.flight;
			const matrix = new THREE.Matrix4(), place = new THREE.Vector3(), turn = new THREE.Quaternion(), scale = new THREE.Vector3();
			const expected = new THREE.Vector3(), euler = new THREE.Euler(), q = new THREE.Quaternion();
			let moved = 0, hidden = 0, flying = 0, wrong = 0;

			volee.forEach((g, i) => {

				const a = feuillus[i % feuillus.length];
				const force = (a.leaves < 1 && a.leaves > 0) ? Math.sin(Math.PI * a.leaves) : 0;
				mesh.getMatrixAt(i, matrix);
				matrix.decompose(place, turn, scale);

				if(g[3] > force) {
					hidden++;
					wrong += (scale.x === 0) ? 0 : 1;
					return;
				}

				flying++;
				const k = (g[1] + T * (.16 + .1 * g[3])) % 1, az = g[0] * 6.28, r = (.4 + 1.6 * g[2]) * a.scale;
				expected.set(a.at.x + Math.cos(az) * r + .5 * Math.sin(T * 1.4 + i) + k * .8, a.crown * (1 - k) + .06, a.at.z + Math.sin(az) * r + .4 * Math.cos(T * 1.1 + i));
				q.setFromEuler(euler.set(T * 2.2 + i, i, T * 1.7 + i * 2));
				moved = Math.max(moved, place.distanceTo(expected), 1 - Math.abs(q.dot(turn)));

			});

			// La volée part du coeur de chaque feuillu dans la référence
			const rows = trees.getRows(socle);
			const hearts = trees.decor.elements.map(e => rows[e.id - 1].coeur).filter(coeur => coeur !== null);
			const heart = Math.max(...feuillus.map((a, k) => Math.abs(a.crown - hearts[k])));

			emit({
				summer, december, november, count: mesh.count, feuillus: feuillus.length, heart,
				expected: TownTrees.TREES.filter(([, , essence, , , , drawn]) => drawn && essence !== "sapin").length,
				moved, hidden, flying, wrong
			});

			trees.dispose();
		');

		$this->assertFalse($result['summer'] ?? TRUE, 'en août, aucune feuille ne vole');
		$this->assertFalse($result['december'] ?? TRUE, 'à la mi-décembre, aucune');
		$this->assertTrue($result['november'] ?? FALSE, 'début novembre, la volée est là');
		$this->assertEquals(360, $result['count'] ?? NULL, 'la volée compte 360 feuilles');
		$this->assertEquals($result['expected'] ?? -1, $result['feuillus'] ?? NULL, 'chaque feuillu du bourg lâche ses feuilles, aucun sapin');
		$this->assertTrue(($result['flying'] ?? 0) > 0 and ($result['hidden'] ?? 0) > 0, 'début novembre, des feuilles volent et d\'autres restent');
		$this->assertTrue(($result['moved'] ?? 1) < 1e-5, 'chaque feuille est où la référence la pose, écart '.($result['moved'] ?? '?'));
		$this->assertEquals(0, $result['wrong'] ?? NULL, 'une feuille que son arbre retient ne se voit pas');
		$this->assertTrue(($result['heart'] ?? 1) < .01, 'la volée descend du coeur de la référence, à 1 cm, écart '.($result['heart'] ?? '?'));

	}

	/**
	 * Le clic arme la pomme, que l'image suivante date. Elle part d'un fruit de l'arbre, là où le balancement le porte à cette
	 * image, ne descend jamais sous l'herbe, n'est pas relancée pendant sa chute, et disparait à la fin.
	 */
	public function testAppleFallsFromAFruit(): void {

		$result = $this->run('
			const trees = create();
			trees.mount(socle, canvas);
			trees.update(0, "2026-09-01", decorPath, camera, controls);

			const tree = trees.fruited.find(tree => trees.getTargets().includes(tree.e.root));
			tree.e.root.userData.gesture();
			const armed = trees.drop === null;

			trees.update(5000, "2026-09-01", decorPath, camera, controls);
			const began = trees.drop.start;
			const position = trees.apple.position.clone();
			tree.e.root.updateMatrixWorld(true);
			const fromFruit = tree.fruits.some(fruit => tree.mesh.localToWorld(fruit.center.clone()).distanceTo(position) < 1e-6);
			const widest = Math.max(...tree.fruits.map(fruit => fruit.radius));

			tree.e.root.userData.gesture();

			let lowest = Infinity;
			for(let k = 1; k < 30; k++) {
				trees.update(5000 + k * 100, "2026-09-01", decorPath, camera, controls);
				lowest = Math.min(lowest, trees.apple.position.y - trees.apple.scale.x);
			}
			const restarted = trees.drop.start !== began;

			trees.update(5000 + TownTrees.APPLE * 1000, "2026-09-01", decorPath, camera, controls);

			emit({ armed, began, fromFruit, widest, lowest, grass: TownTrees.GRASS, restarted, visible: trees.apple.visible, ended: trees.drop === null });

			trees.dispose();
		');

		$this->assertTrue($result['armed'] ?? FALSE, 'le clic ne fait qu\'armer la pomme');
		$this->assertEquals(5, $result['began'] ?? NULL, 'l\'image suivante date la chute');
		$this->assertTrue($result['fromFruit'] ?? FALSE, 'la pomme part d\'un fruit de l\'arbre, à sa place de l\'image où elle part');
		// Une pomme du fruitier fait 0,30 m de rayon au bourg, et tous les fruits d'un plant pris pour un seul en font 2,36 : la borne
		// sépare les deux
		$this->assertTrue(($result['widest'] ?? 1) < .5, 'chaque fruit se distingue de ses voisins, la pomme a la taille d\'un seul : '.($result['widest'] ?? 'rien').' m');
		$this->assertTrue(($result['lowest'] ?? -1) >= ($result['grass'] ?? 0) - 1e-9, 'la pomme ne descend jamais sous l\'herbe');
		$this->assertFalse($result['restarted'] ?? TRUE, 'un clic pendant la chute ne la relance pas');
		$this->assertFalse($result['visible'] ?? TRUE, 'la pomme disparait à la fin');
		$this->assertTrue($result['ended'] ?? FALSE, 'la chute est finie');

	}

	public function testReducedMotionKeepsTreesStill(): void {

		$result = $this->run('
			const trees = create({ moving: false });
			trees.mount(socle, canvas);
			trees.update(5000, "2026-08-20", decorPath, camera, controls);

			// La volée de novembre se pose à l\'instant 0 et n\'en bouge plus
			trees.update(5000, "2026-11-05", decorPath, camera, controls);
			const posed = Array.from(trees.flight.mesh.instanceMatrix.array);
			trees.update(9000, "2026-11-05", decorPath, camera, controls);
			const still = Array.from(trees.flight.mesh.instanceMatrix.array);
			trees.flutter(0);
			const zero = Array.from(trees.flight.mesh.instanceMatrix.array);
			const shown = trees.flight.mesh.visible;
			const flying = Array.from({ length: trees.flight.mesh.count }, (_, i) => posed.slice(i * 16, i * 16 + 3).some(value => value !== 0)).filter(Boolean).length;
			trees.update(9000, "2026-08-20", decorPath, camera, controls);

			emit({
				flight: posed.every((value, i) => value === still[i] && value === zero[i]),
				shown,
				flying,
				elements: trees.decor.elements.length,
				kept: TownTrees.TREES.filter(([, , , , , , drawn]) => drawn).length,
				still: trees.decor.elements.every(e => e.root.rotation.x === 0 && e.root.rotation.z === 0),
				fauna: trees.fauna === null,
				targets: trees.getTargets().length
			});

			trees.dispose();
		');

		$this->assertEquals($result['kept'] ?? -1, $result['elements'] ?? NULL, 'les arbres restent');
		$this->assertTrue($result['still'] ?? FALSE, 'aucun arbre ne se balance');
		$this->assertTrue($result['fauna'] ?? FALSE, 'aucun oiseau n\'est monté');
		$this->assertTrue($result['flight'] ?? FALSE, 'la volée de novembre est posée à l\'instant 0 et ne bouge plus');
		$this->assertTrue($result['shown'] ?? FALSE, 'la volée de novembre se montre sous mouvement réduit');
		$this->assertTrue(($result['flying'] ?? 0) > 0, 'des feuilles de la volée de novembre ont une échelle');
		$this->assertEquals(0, $result['targets'] ?? NULL, 'aucun fruitier ne répond au clic');

	}

	/**
	 * Le retrait libère chaque géométrie de la forêt, des oiseaux, de la volée et de la pomme, la matière des oiseaux, celle de la
	 * volée et celle de la pomme, sans aucune requête.
	 */
	public function testDisposeFreesWithoutRequest(): void {

		$result = $this->run('
			const trees = create();
			trees.mount(socle, canvas);
			trees.update(0, "2026-08-20", decorPath, camera, controls);

			const geometries = new Set();
			trees.root.traverse(object => {
				if(object.geometry !== undefined) {
					geometries.add(object.geometry);
				}
			});

			let freed = 0;
			geometries.forEach(geometry => geometry.addEventListener("dispose", () => freed++));

			const materials = [trees.feathers, trees.flight.mesh.material, trees.apple.material];
			let released = 0;
			materials.forEach(material => material.addEventListener("dispose", () => released++));

			trees.dispose();

			emit({ geometries: geometries.size, freed, released, requests });
		');

		$this->assertTrue(($result['geometries'] ?? 0) > 40, 'la forêt, les oiseaux et la pomme portent leurs géométries');
		$this->assertEquals($result['geometries'] ?? -1, $result['freed'] ?? NULL, 'chaque géométrie est libérée');
		$this->assertEquals(3, $result['released'] ?? NULL, 'la matière des oiseaux, celle de la volée et celle de la pomme sont libérées');
		$this->assertEquals(0, $result['requests'] ?? NULL, 'le retrait ne demande rien au serveur');

	}

	private function run(string $scenario): array {

		$script = '
			const directory = '.json_encode(LIME_DIRECTORY).';
			const emit = value => process.stdout.write(JSON.stringify(value));

			// Les crochets de la cuisson font lire three en module ES, qu\'aucun package.json ne déclare tel
			require("node:module").register("file://" + directory + "/base/scene/bake/resolve.mjs");

			(async () => {
				const { readFileSync } = await import("node:fs");
				const vm = await import("node:vm");
				const lib = directory + "/base/scene/static/lib/";
				const THREE = await import("file://" + lib + "three-0.170.0.module.min.js");
				const { mergeGeometries, mergeVertices, toCreasedNormals } = await import("file://" + lib + "three-0.170.0.BufferGeometryUtils.js");
				const { sceneBuildModel } = await import("file://" + directory + "/base/scene/static/js/model.js");
				const modules = Object.fromEntries(await Promise.all(["geometry", "species", "stage", "crop", "fruit", "figure"].map(async name => [name, await import("file://" + directory + "/base/scene/static/js/" + name + ".js")])));

				// L\'horloge et le hasard de la machine lèvent, et toute requête se compte
				const Clockless = class extends Date {
					constructor(...values) {
						if(values.length === 0) {
							throw new Error("Date sans argument dans les arbres du bourg");
						}
						super(...values);
					}
					static now() {
						throw new Error("Date.now() dans les arbres du bourg");
					}
				};
				const performance = { now() { throw new Error("performance.now() dans les arbres du bourg"); } };
				const random = new Proxy(Math, { get: (target, key) => (key === "random") ? () => { throw new Error("Math.random() dans les arbres du bourg"); } : target[key] });
				let requests = 0;
				const fetch = () => { requests++; return new Promise(() => {}); };
				const XMLHttpRequest = class { open() {} send() { requests++; } };

				const load = file => readFileSync(directory + "/" + file);
				const json = file => JSON.parse(load(file).toString("utf8"));
				const pair = folder => {
					const bin = load(folder + "/models.bin");
					return { index: json(folder + "/models.json"), buffer: bin.buffer.slice(bin.byteOffset, bin.byteOffset + bin.byteLength) };
				};
				const common = pair("base/scene/static/model");
				const town = pair("accounting/town/static/model");
				const catalog = { species: json("base/scene/model/species.json"), alias: json("base/scene/model/alias.json") };

				const files = ["base/scene/static/js/loader.js", "base/scene/static/js/plan.js", "base/scene/static/js/crew.js", "production/series/static/js/seriesSheet.js", "production/map/static/js/scene.js", "production/map/static/js/sceneLayer.js", "production/map/static/js/sceneDecor.js", "production/map/static/js/sceneFauna.js", "accounting/town/static/js/town.js", "accounting/town/static/js/townVehicles.js", "accounting/town/static/js/townCurves.js", "accounting/town/static/js/townLedger.js", "accounting/town/static/js/townMotion.js", "accounting/town/static/js/townPeople.js", "accounting/town/static/js/townField.js", "accounting/town/static/js/townSeason.js", "accounting/town/static/js/townAnimals.js", "accounting/town/static/js/townDecor.js", "accounting/town/static/js/townTrees.js"];
				const source = files.map(file => load(file).toString("utf8")).join("\n");
				const context = vm.createContext({ window: {}, document: { addEventListener: () => {} }, console, clearTimeout, matchMedia: () => ({ matches: false }), Date: Clockless, performance, Math: random, fetch, XMLHttpRequest });
				const { SceneLoader, MapSceneDecor, MapSceneCrops, MapSceneFauna, ScenePlanGeometry, TownScene, TownField, TownAnimals, TownTrees, TownMotion, TownVehicles, TownDecor, TownPeople, TownCoins } = vm.runInContext(source + "\n;({ SceneLoader, MapSceneDecor, MapSceneCrops, MapSceneFauna, ScenePlanGeometry, TownScene, TownField, TownAnimals, TownTrees, TownMotion, TownVehicles, TownDecor, TownPeople, TownCoins })", context);

				// Le socle que `TownScene.grow()` demande, sur la paire commune
				const socle = SceneLoader.create({ three: { THREE, addons: { mergeGeometries, mergeVertices, toCreasedNormals }, sceneBuildModel }, modules, baked: common, catalog }, ["figure.prop"]);

				// La caméra de départ de `TownScene.draw()`
				const [west, east, north, south] = TownScene.PLATEAU;
				const start = { eye: new THREE.Vector3((west + east) / 2 - 225, 325, (north + south) / 2 + 500), target: new THREE.Vector3((west + east) / 2, 0, (north + south) / 2) };
				const camera = new THREE.PerspectiveCamera(30, 1854 / 900, 1, 3000);
				// Le chemin du décor au 1er juillet, celui que `TownSeason` passe ce jour-là
				const decorPath = new THREE.Color(TownScene.PATH).toArray();
				camera.position.copy(start.eye);
				camera.lookAt(start.target);
				camera.updateMatrixWorld();
				const controls = { target: start.target.clone() };
				const canvas = { clientHeight: 900 };

				// Le bourg d\'une charge sans plan : le champ dessiné sur le plateau, et les salaires à son entrée
				const drawnField = true;
				const fieldBox = TownField.getDrawnBox(THREE, sceneBuildModel(THREE, town, "champ"));

				const create = ({ moving = true, park = false } = {}) => new TownTrees(THREE, { models: town.index.models, ramp: null, eye: start.eye.clone(), target: start.target.clone(), drawnField: (park === false), fieldBox: park ? null : fieldBox, moving });

				'.$scenario.'
			})().catch(error => {
				process.stderr.write(String(error.stack));
				process.exit(1);
			});
		';

		return \scene\NodeTest::run($this, $script, 'ce test éprouve les arbres');

	}

}
?>
