<?php
namespace town;

/**
 * Les gestes des gens du bourg, éprouvés sous node sur les fichiers servis, three et la paire commune : la joie et les
 * saluts que les mois de paie, d'apport et le camion datent, le passage d'une pose à l'autre, et la caisse de chacun.
 * `TownPeople.plan()` y reçoit les véhicules de `TownVehicles.plan()` et les ancres de la paire du bourg, comme
 * `TownScene.draw()` les lui passe ; town.js n'y est que lu, pour `TownScene.PLACES`, `TownRoads`, `TownPurchases` et
 * `TownSales`.
 *
 * Lancement : dev/test package=town file=People
 */
class PeopleTest extends \Test {

	// L'écart le plus court entre deux pousseurs, en mètres du bourg : leurs files sont à 1,5 m l'une de l'autre
	// (`TownField.BARROW_LANES`), et deux pousseurs dans la même allée y seraient l'un dans l'autre
	private const float PUSHERS_APART = 1.2;

	// L'écart le plus court entre un trajet du second vendeur et un trajet d'acheteur, en mètres du bourg : deux fois la
	// demi-largeur d'un corps en marche, 0,43 m mesurés sur la présidente (`testPresidentWalksAroundHerBench`), arrondie
	private const float CLEAR = 1;

	/**
	 * Les vingt-deux rôles se planifient sur les ancres cuites, le chargeur et les pousseurs avec une récolte, les
	 * équipiers sans plan, au champ dessiné : une cuisson qui en perd une retire le vendeur et les clients, et les tests
	 * qui suivent passeraient sans rien éprouver. Avant le premier geste de chacun, rien ne date encore ses gestes, et ce
	 * qu'il rend reste un nombre.
	 */
	public function testEveryRoleIsPlanned(): void {

		$roles = $this->run('
			const people = { ...harvested().people, ...plan(true, undefined, drawn()) };
			emit({
				planned: Object.keys(TownPeople.CAST).filter(role => Object.hasOwn(people, role)),
				cast: Object.keys(TownPeople.CAST),
				// Avant tout geste, aucune des valeurs que update() porte sur les os n\'est indéfinie
				still: Object.values(people).map(person => Object.values(TownPeople.placeAt(person, 0)).filter(value => typeof value === "number").every(Number.isFinite))
			});
		');

		$this->assertEquals($roles['cast'], $roles['planned'], 'chaque rôle de TownPeople.CAST a son poste, les équipiers sans plan');
		$this->assertEquals(array_fill(0, 22, TRUE), $roles['still'], 'au départ de l\'exercice, avant tout geste, chacun se pose sur des nombres');

	}

	/**
	 * Le magasinier saute le mois d'une paie et lui seul, les associés saluent puis sautent le mois d'un apport et lui seul
	 * (PER-18, 27). Sans mois, personne ne saute, et sous `prefers-reduced-motion`, aucun geste ne se planifie.
	 */
	public function testJoyFollowsPayAndContributionMonths(): void {

		$joy = $this->run('
			const count = (people, role, kind) => people[role].moves.filter(([, move]) => move === kind).map(([start]) => start);
			const dated = plan(true, { pay: [1], contribution: [2] });
			const none = plan(true);
			const still = plan(false, { pay: [1], contribution: [2] });

			emit({
				keeper: count(dated, "keeper", "joy"),
				tends: dated.keeper.watches.map(([from, to]) => [from, to]),
				associates: TownPeople.PARTNERS.map(role => [count(dated, role, "salute"), count(dated, role, "joy")]),
				// Au même instant, les deux associés ne sautent pas à la même hauteur et n\'agitent pas la main ensemble
				together: [.3, .5, .7].map(age => TownPeople.PARTNERS.map(role => TownPeople.placeAt(dated[role], count(dated, role, "joy")[0] + age).jump)),
				waving: [.4, .5, .6].map(age => TownPeople.PARTNERS.map(role => TownPeople.placeAt(dated[role], count(dated, role, "salute")[0] + age).raise)),
				sorted: Object.values(dated).every(({ moves }) => moves.every(([start], index) => index === 0 || moves[index - 1][0] <= start)),
				none: ["keeper", ...TownPeople.PARTNERS].map(role => count(none, role, "joy").length),
				still: Object.values(still).map(({ moves }) => moves.length),
				month: TownScene.MONTH,
				joy: TownPeople.JOY,
				salute: TownPeople.SALUTE
			});
		');

		[$jump] = $joy['keeper'];

		$this->assertEquals(1, count($joy['keeper']), 'le magasinier saute une fois, le mois de la paie');
		$this->assertTrue($jump >= 1.5 * $joy['month'] and $jump < 2 * $joy['month'], 'au milieu de ce mois, ou après la palette ('.round($jump, 2).' s)');

		foreach($joy['tends'] as [$from, $to]) {
			$this->assertTrue($jump >= $to or $jump + $joy['joy'] <= $from, 'il ne saute pas pendant qu\'il s\'accroupit vers la palette');
		}

		foreach($joy['associates'] as [$salutes, $joys]) {
			$this->assertTrue(count($salutes) === 1 and abs($salutes[0] - 2.5 * $joy['month']) < 1e-9, 'chaque associé salue au milieu du mois de l\'apport');
			$this->assertTrue(count($joys) === 1 and abs($joys[0] - 2.5 * $joy['month'] - $joy['salute']) < 1e-9, 'puis saute, son salut fini');
		}

		$this->assertTrue(count(array_filter($joy['together'], fn($pair) => abs($pair[0] - $pair[1]) > .05)) > 0, 'les deux associés ne sautent pas ensemble');
		$this->assertTrue(count(array_filter($joy['waving'], fn($pair) => abs($pair[0] - $pair[1]) > .05)) > 0, 'ni n\'agitent la main ensemble');
		$this->assertTrue($joy['sorted'], 'les gestes de chacun restent dans l\'ordre de leurs débuts, que getManner() lit');
		$this->assertEquals([0, 0, 0], $joy['none'], 'sans paie ni apport, ni le magasinier ni les associés ne sautent');
		$this->assertEquals(array_fill(0, 13, 0), $joy['still'], 'sous prefers-reduced-motion, aucun geste ne se planifie, et la camionnette qui ne roule pas n\'a pas de chargeur : le second vendeur reste à son poste');

	}

	/**
	 * Celui qui reçoit salue longuement, debout à son poste, le camion qui arrive sur la place, saute de joie au bout de ses
	 * pas vers lui, et le salue brièvement quand il quitte la place, avant de regagner son poste, comme le producteur de la
	 * maquette (PER-26, POC annee.js:149-157).
	 */
	public function testReceiverGreetsTheTruckAndCheersHome(): void {

		$receiver = $this->run('
			const people = plan();
			const person = people.receiver;
			const truck = plan.vehicles().truck;

			emit({
				moves: person.moves.map(([start, kind]) => {
					const placed = TownPeople.placeAt(person, start + .4);
					return { start, kind, pose: placed.pose, home: placed.x === person.at[0] && placed.z === person.at[1], salute: placed.salute, cheer: placed.cheer, jump: Math.max(...[.2, .3, .4, .5].map(age => TownPeople.placeAt(person, start + age).jump)) };
				}),
				// La main du salut, 0,65 puis 0,75 s après le début de chacun : celui d\'au revoir au camion qui repart finit entre
				// les deux
				late: person.moves.filter(([, kind]) => kind === "salute").map(([start]) => [.65, .75].map(age => TownPeople.placeAt(person, start + age).salute)),
				arrivals: truck.trips.filter(trip => TownVehicles.isDeparture(trip)).map(({ start, duration }) => start + duration),
				raised: (() => {
					const crowd = mount(people);
					const [start] = person.moves.find(([, kind]) => kind === "salute");
					// Le premier salut est celui de l arrivée, le plus long : un pas toutes les 5,5 ms en lit le sommet, que la
					// borne de 2,6 à 2,7 serre de près
					return Math.max(...Array.from({ length: 200 }, (_, step) => {
						crowd.update(start + step * TownPeople.SALUTE / 200);
						return -crowd.figures.receiver.body.arms[0].rotation.z;
					}));
				})(),
				leaves: truck.trips.filter(trip => TownVehicles.isDeparture(trip)).length,
				returns: truck.trips.filter(trip => TownVehicles.isReturn(trip)).length
			});
		');

		$salutes = array_values(array_filter($receiver['moves'], fn($move) => $move['kind'] === 'salute'));
		$joys = array_values(array_filter($receiver['moves'], fn($move) => $move['kind'] === 'joy'));

		$this->assertTrue($receiver['leaves'] > 0, 'le camion sort dans la charge de ce test');
		$this->assertEquals($receiver['leaves'] + $receiver['returns'], count($salutes), 'un salut à chaque arrivée du camion sur la place et à chaque départ');
		$this->assertEquals($receiver['leaves'], count($joys), 'un saut à chaque arrivée');

		$this->assertTrue($receiver['raised'] > 2.6 and $receiver['raised'] <= 2.7, 'la main qui s\'agite monte jusqu\'à 25° de la verticale, jamais plus près (PER-14, '.round($receiver['raised'], 2).' rad)');

		foreach($salutes as $move) {
			$isArrival = in_array($move['start'], $receiver['arrivals'], TRUE);
			$this->assertTrue($move['pose'] === 'stand' and $move['home'] === $isArrival and $move['salute'] > .5, $isArrival ? 'il salue debout à son poste le camion qui arrive ('.round($move['start'], 2).' s)' : 'il salue debout, au bout de ses pas, le camion qui repart ('.round($move['start'], 2).' s)');
		}

		foreach($salutes as $index => $move) {
			$isArrival = in_array($move['start'], $receiver['arrivals'], TRUE);
			[$before, $after] = $receiver['late'][$index];
			$this->assertTrue($isArrival ? $after > 0 : ($before > 0 and $after === 0), $isArrival ? 'le salut à l\'arrivée dure plus longtemps' : 'l\'au revoir au camion qui repart dure 0,7 s, comme dans le POC (PER-26)');
		}

		foreach($joys as $move) {
			$this->assertTrue($move['pose'] === 'stand' and $move['home'] === FALSE and $move['cheer'] > .5 and $move['jump'] > .5, 'il saute au bout de ses pas, loin de son poste ('.round($move['start'], 2).' s)');
		}

	}

	/**
	 * Le saut lève le corps entier et les bras, et rejette le buste en arrière, jamais les jambes ni les genoux, que la pose
	 * debout laisse droits : une jambe tournée décollerait un pied du sol.
	 */
	public function testJumpLiftsTheBodyNotTheLegs(): void {

		$jump = $this->run('
			const people = plan(true, { pay: [1], contribution: [] });
			const [start] = people.keeper.moves.filter(([, kind]) => kind === "joy").map(([at]) => at);
			const crowd = mount(people);
			const { body } = crowd.figures.keeper;

			// Le plus haut des sauts, lu sur le temps de la joie
			const age = Array.from({ length: 100 }, (_, step) => step * TownPeople.JOY / 100).reduce((best, at) => (TownPeople.placeAt(people.keeper, start + at).jump > TownPeople.placeAt(people.keeper, start + best).jump) ? at : best, 0);

			crowd.update(start - 1);
			const ground = body.root.position.y;

			crowd.update(start + age);

			// Le même instant sans paie : seul le saut sépare les deux bustes, l attente se jouant sur l horloge de la page
			const quiet = plan(true, { pay: [], contribution: [] });
			const calm = mount(quiet);
			calm.update(start + age);

			emit({
				lift: (body.root.position.y - ground) / TownPeople.SCALE,
				lean: body.torso.rotation.x - calm.figures.keeper.body.torso.rotation.x,
				cheer: TownPeople.placeAt(people.keeper, start + age).cheer,
				legs: [...body.legs, ...(body.knees ?? [])].map(bone => bone.rotation.toArray().slice(0, 3)),
				arms: body.arms.map(arm => arm.rotation.x),
				free: crowd.figures.keeper.isFree,
				height: TownPeople.JUMP
			});
		');

		$this->assertTrue($jump['lift'] > .8 * $jump['height'], 'au plus haut, le corps monte d\'au moins 80 % du saut ('.round($jump['lift'], 2).' m du modèle)');
		$this->assertEquals(array_fill(0, count($jump['legs']), [0, 0, 0]), $jump['legs'], 'les jambes et les genoux restent droits');
		$this->assertTrue(max($jump['arms']) < -2, 'les deux bras se lèvent au-dessus de la tête');
		$this->assertTrue(abs($jump['lean'] + 0.12 * $jump['cheer']) < 1e-9 and $jump['cheer'] > .5, 'le buste se rejette en arrière de 0,12 rad, comme la joie du POC ('.round($jump['lean'], 3).' rad)');
		$this->assertFalse($jump['free'], 'pendant le saut, le magasinier n\'est pas libre');

	}

	/**
	 * Une personne passe d'une pose à l'autre en un quart de seconde (PER-17) : au départ d'un acheteur vers le comptoir, sa
	 * jambe va de la pose debout à celle du pas, et à son arrivée, du pas à la pose debout, la hauteur du corps avec elle. Le passage se lit
	 * de l'instant du changement : la même image se rend quelle que soit celle d'avant, et rien ne passe sous
	 * `prefers-reduced-motion`.
	 */
	public function testPoseFadesInAQuarterSecondFromItsEdge(): void {

		$fade = $this->run('
			const people = plan();
			const [trip] = people.customerFirst.trips;
			const crowd = mount(people);
			const { body } = crowd.figures.customerFirst;
			const leg = () => body.legs.map(bone => bone.rotation.x);

			const shares = [.05, .2, .3].map(age => TownPeople.placeAt(people.customerFirst, trip.start + age).fade?.share ?? null);

			// La même image, rendue après une image lointaine puis après la précédente
			crowd.update(trip.start + 30);
			crowd.update(trip.start + .1);
			const jumped = leg();
			crowd.update(trip.start + .09);
			crowd.update(trip.start + .1);
			const played = leg();

			// Le pas sans passage : la pose de marche telle que pose() la rend, au même instant
			const walk = TownPeople.placeAt(people.customerFirst, trip.start + .1);
			crowd.figure.pose(body, "walk", { phase: walk.phase });
			const bare = leg();

			// À son arrivée au comptoir, avant que le vendeur lui tende la cagette, la jambe et la hauteur du corps, pendant le
			// passage et une fois debout ; puis la hauteur que le pas seul donnerait, au même endroit
			const end = trip.start + trip.duration;
			const lift = () => body.root.position.y;
			crowd.update(end + .1);
			const [arriving, arrivingAt] = [leg(), lift()];
			crowd.update(end + .5);
			const [standing, standingAt] = [leg(), lift()];
			const arrival = TownPeople.placeAt(people.customerFirst, end + .1);
			const sinks = [crowd.figure.pose(body, "stand", { phase: arrival.phase, time: end + .5 }), crowd.figure.pose(body, "walk", { phase: arrival.fade.phase })];

			emit({ shares, jumped, played, bare, arriving, standing, rise: arrivingAt - standingAt, sinks, scale: TownPeople.SCALE, still: TownPeople.getFade({ ...people.customerFirst, lively: false }, trip.start + .1) });
		');

		$this->assertTrue(abs($fade['shares'][0] - 0.2) < 1e-9 and abs($fade['shares'][1] - 0.8) < 1e-9, 'sa part se lit du départ de la traite');
		$this->assertTrue($fade['shares'][2] === NULL, 'passé un quart de seconde, il est fini');
		$this->assertEquals($fade['jumped'], $fade['played'], 'la même image, quelle que soit celle d\'avant');
		$this->assertTrue(abs($fade['jumped'][0]) < abs($fade['bare'][0]) - 1e-6, 'pendant le passage, la jambe est entre la pose debout et celle du pas ('.round($fade['jumped'][0], 3).' contre '.round($fade['bare'][0], 3).')');
		$this->assertTrue(abs($fade['arriving'][0] - $fade['standing'][0]) > 1e-6, 'à l\'arrivée, la jambe revient du pas vers la pose debout');

		[$standSink, $walkSink] = $fade['sinks'];
		$full = ($walkSink - $standSink) * $fade['scale'];

		$this->assertTrue(abs($full) > 1e-6 and $fade['rise'] / $full > 0 and $fade['rise'] / $full < 1, 'la hauteur du corps passe avec la pose, entre celle du pas et celle de la pose debout ('.round($fade['rise'], 4).' sur '.round($full, 4).')');
		$this->assertTrue($fade['still'] === NULL, 'sous prefers-reduced-motion, aucun passage');

	}

	/**
	 * L'attente passe avec la pose : au départ et à l'arrivée de chaque traite, la part que la pose lui laisse (`getStill()`)
	 * se mêle en un quart de seconde comme le reste du corps, et ni la racine ni les bras ne sautent d'une image à l'autre, le
	 * client partant avec la caisse prise à l'étal.
	 */
	public function testWaitingPassesWithThePose(): void {

		$waiting = $this->run('
			const people = plan();
			const crowd = mount(people);

			const jumps = Object.entries(people).flatMap(([role, person]) => (person.trips ?? []).slice(0, 4).flatMap(({ start, duration }) => [start, start + duration]).map(edge => {
				const read = time => {
					crowd.update(time);
					const { still, body } = crowd.figures[role];
					return [body.root.position.y, [still.breathing, still.resting, still.standing], body.arms.map(arm => arm.rotation.x)];
				};
				const [[before, sharesBefore, armsBefore], [after, sharesAfter, armsAfter]] = [read(edge - .002), read(edge + .002)];
				return [role, +edge.toFixed(3), +Math.abs(after - before).toFixed(4), +Math.max(...sharesAfter.map((share, index) => Math.abs(share - sharesBefore[index]))).toFixed(4), +Math.max(...armsAfter.map((arm, index) => Math.abs(arm - armsBefore[index]))).toFixed(4)];
			}));

			emit({ jumps });
		');

		$this->assertTrue(count($waiting['jumps']) > 10, 'des traites au bord desquelles se lire');

		foreach($waiting['jumps'] as [$role, $edge, $rise, $shares, $arms]) {
			$this->assertTrue($arms < .1, $role.' ne jette pas les bras d\'un coup au bord de sa traite de '.$edge.' s ('.$arms.' rad)');
			$this->assertTrue($rise < .005, $role.' ne saute pas au bord de sa traite de '.$edge.' s ('.$rise.' m)');
			$this->assertTrue($shares < .05, $role.' ne quitte pas son attente d\'un coup au bord de sa traite de '.$edge.' s ('.$shares.')');
		}

	}

	/**
	 * L'attente vit sur l'horloge de la page (`updateIdle()`), le temps de la scène arrêté, comme en pause : deux instants de
	 * la page donnent deux poses, et revenir au premier rend la même pose, os pour os, sans que rien s'accumule. Le buste
	 * respire, les mains libres balancent l'une contre l'autre comme dans la maquette (±0,06 rad), le corps monte sans jamais
	 * passer sous le sol (PER-24), et deux voisins ne respirent pas ensemble. Rien ne bouge en marchant ni sous
	 * `prefers-reduced-motion`.
	 */
	public function testIdleLivesOnThePageClock(): void {

		$idle = $this->run('
			const people = plan();
			const crowd = mount(people);
			const { body } = crowd.figures.guard;
			const bones = body => [body.torso.rotation.x, body.torso.rotation.z, body.bones.tete.rotation.x, body.bones.tete.rotation.y, ...body.arms.flatMap(arm => [arm.rotation.x, arm.rotation.z]), ...(body.elbows ?? []).map(elbow => elbow.rotation.x), body.root.position.y];
			const low = body => {
				body.root.updateMatrixWorld(true);
				return Math.min(...body.soles.flatMap(({ bone, points }) => points.map(point => point.clone().applyMatrix4(bone.matrixWorld).y)));
			};

			// Le temps de la scène arrêté à 3 s, l horloge de la page à 1, 2,3 puis 1 s
			crowd.update(3);
			const posed = bones(body);
			const ground = low(body);
			const at = now => {
				crowd.update(3);
				crowd.updateIdle(now * 1000);
				return bones(body);
			};
			const [first, second, again] = [at(1), at(2.3), at(1)];

			// Sur une période du souffle et de la hauteur, la hauteur du plus bas des semelles et les deux bras
			const sweep = Array.from({ length: 40 }, (_, step) => {
				at(10 + step * .05);
				return [low(body) - ground, body.arms[0].rotation.x, body.arms[1].rotation.x];
			});
			// Deux instants d un même souffle, hors de tout geste du gardien, que la main droite mènerait ailleurs
			const quiet = Array.from({ length: 200 }, (_, step) => 20 + step * .5).find(now => [now, now + .9].every(instant => TownPeople.getGesture(crowd.gestures.guard, instant, figure.gestures.length).name === null));
			const arms = [quiet, quiet + .9].map(now => at(now).slice(4, 8));

			// Deux voisins de poste, aux mêmes instants de la page : le plus grand écart de leurs souffles
			const pair = Math.max(...Array.from({ length: 12 }, (_, step) => {
				crowd.updateIdle((40 + step * .3) * 1000);
				const [west, east] = ["customerFirst", "customerThird"].map(role => crowd.figures[role].body.torso.rotation.x - crowd.figures[role].still.base[0]);
				return Math.abs(west - east);
			}));

			// En marche : la pose que update() donne et celle qu updateIdle() laisse
			const [trip] = people.customerFirst.trips;
			const walker = crowd.figures.customerFirst.body;
			crowd.update(trip.start + 1);
			const walking = bones(walker);
			crowd.updateIdle(30000);

			// Sous prefers-reduced-motion
			const still = new TownPeople(THREE, null, plan(false), [], false);
			still.mount(figure, common, townPair, null);
			still.update(3);
			const reduced = bones(still.figures.guard.body);
			still.updateIdle(4000);

			emit({
				posed, first, second, again,
				heights: [Math.min(...sweep.map(([height]) => height)), Math.max(...sweep.map(([height]) => height))],
				arms,
				pair,
				walking: [walking, bones(walker)],
				reduced: [reduced, bones(still.figures.guard.body)],
				scale: TownPeople.SCALE
			});
		');

		$this->assertTrue($idle['first'] !== $idle['second'], 'à temps de scène arrêté, deux instants de la page donnent deux poses');
		$this->assertEquals($idle['first'], $idle['again'], 'revenir au même instant de la page rend la même pose : rien ne s\'accumule');
		$this->assertTrue($idle['first'] !== $idle['posed'], 'l\'attente s\'écrit par-dessus la pose du poste');

		[$lowest, $highest] = $idle['heights'];
		$this->assertTrue($lowest > -1e-6 and $highest > .02 * $idle['scale'], 'au poste, le corps monte et redescend sans passer sous le sol ('.round($lowest, 4).' à '.round($highest, 4).' m)');

		[$before, $after] = $idle['arms'];
		$this->assertTrue(($after[0] - $before[0]) * ($after[2] - $before[2]) < 0, 'les mains libres balancent l\'une contre l\'autre');

		$this->assertTrue($idle['pair'] > .01, 'deux voisins ne respirent pas ensemble (jusqu\'à '.round($idle['pair'], 4).' rad d\'écart)');

		$this->assertEquals($idle['walking'][0], $idle['walking'][1], 'en marche, l\'attente ne touche à rien');
		$this->assertEquals($idle['reduced'][0], $idle['reduced'][1], 'sous prefers-reduced-motion, rien ne bouge');

	}

	/**
	 * Les gestes de l'attente (`getGestures()`) : sur chaque fête possible, de la table vide aux neuf convives, et sur le
	 * bourg au champ dessiné, chacun en fait un toutes les 6 à 12 secondes, tour après tour, et deux voisins de poste ne font
	 * jamais le même en même temps. Le tirage est propre à chaque rôle et rejoué à l'identique. Au milieu d'un geste, la pose
	 * le montre : la main à la nuque, le verre levé, la tête tournée vers le voisin le plus proche.
	 */
	public function testGesturesComeInTurnAndNeighboursDiffer(): void {

		$gestures = $this->run('
			const { length } = figure.gestures;
			const cycle = TownPeople.GESTURE_CYCLE;
			const team = count => Array.from({ length: count }, (_, id) => ({ id }));
			const casts = [plan(), ...Array.from({ length: 10 }, (_, count) => plan(true, undefined, null, false, team(count)))];

			const checks = casts.map(people => {
				const given = TownPeople.getGestures(people, length);
				const roles = Object.keys(people);
				const gaps = roles.flatMap(role => given[role].map(([start], index) => ((index + 1 < given[role].length) ? given[role][index + 1][0] : given[role][0][0] + cycle) - start));
				const near = (first, second) => Math.hypot(people[first].at[0] - people[second].at[0], people[first].at[1] - people[second].at[1]) < TownPeople.NEIGHBOUR;
				const apart = (first, second) => {
					const gap = Math.abs(first - second) % cycle;
					return Math.min(gap, cycle - gap);
				};
				const clashes = roles.flatMap(role => roles.filter(other => other > role && near(role, other)).flatMap(other => given[role].flatMap(([start, name]) => given[other].filter(([at, kind]) => kind === name && apart(start, at) < length).map(() => [role, other, +start.toFixed(2), name]))));
				const kinds = [...new Set(roles.flatMap(role => given[role].map(([, name]) => name)))].sort();
				return { roles: roles.length, gaps: [Math.min(...gaps), Math.max(...gaps)], clashes, kinds, toasts: roles.filter(role => Object.hasOwn(TownPeople.PARTY, role) === false).some(role => given[role].some(([, name]) => name === "toast")) };
			});

			const people = casts.at(-1);
			const given = TownPeople.getGestures(people, length);
			const replayed = JSON.stringify(TownPeople.getGestures(people, length)) === JSON.stringify(given);
			const turns = [3, 77.7, 191.2].map(seconds => [TownPeople.getGesture(given.guestFirst, seconds, length), TownPeople.getGesture(given.guestFirst, seconds + cycle, length)]);

			// Au milieu d un geste de chaque sorte, sur la fête des neuf convives, le temps de la scène arrêté
			const crowd = mount(people);
			crowd.update(3);
			const shown = Object.fromEntries(["nape", "toast", "glance"].map(name => {
				const [role, [start]] = Object.entries(given).flatMap(([role, list]) => list.filter(([, kind]) => kind === name).map(entry => [role, entry])).find(([role]) => crowd.figures[role].still.resting === 1 && crowd.figures[role].still.free);
				crowd.updateIdle((start + length / 2) * 1000);
				const { body } = crowd.figures[role];
				// Le voisin se cherche ici sans `getToward()`, que le regard éprouve : le cap vers le plus proche, dans le repère du corps
				const from = [body.root.position.x, body.root.position.z];
				const [other] = Object.values(crowd.figures).map(({ body: other }) => other.root).filter(root => root !== body.root).map(root => [root.position.x, root.position.z]).sort((a, b) => Math.hypot(a[0] - from[0], a[1] - from[1]) - Math.hypot(b[0] - from[0], b[1] - from[1]));
				const turn = TownPeople.getHeading(from, other) - body.root.rotation.y;
				return [name, { role, arm: [body.arms[0].rotation.x, body.arms[0].rotation.z], head: body.bones.tete.rotation.y, toward: Math.atan2(Math.sin(turn), Math.cos(turn)) }];
			}));

			emit({ checks, replayed, turns, shown });
		');

		foreach($gestures['checks'] as $index => $check) {
			$this->assertTrue($check['gaps'][0] >= 6 - 1e-6 and $check['gaps'][1] <= 12 + 1e-6, 'bourg '.$index.' : un geste revient toutes les 6 à 12 s ('.round($check['gaps'][0], 2).' à '.round($check['gaps'][1], 2).' s)');
			$this->assertEquals([], $check['clashes'], 'bourg '.$index.' : deux voisins ne font jamais le même geste en même temps');
			$this->assertFalse($check['toasts'], 'bourg '.$index.' : le verre ne se lève qu\'à la fête');
		}

		$this->assertEquals(['glance', 'nape', 'talk', 'toast'], end($gestures['checks'])['kinds'], 'à la fête des neuf, les quatre gestes se font');
		$this->assertTrue($gestures['replayed'], 'le tirage se rejoue à l\'identique');

		foreach($gestures['turns'] as [$now, $later]) {
			$this->assertEquals($now, $later, 'un tour plus tard, le même geste au même âge');
		}

		[$napeX, $napeZ] = $gestures['shown']['nape']['arm'];
		$this->assertTrue(abs($napeX + 2) < 1e-6 and abs($napeZ + 1.15) < 1e-6, $gestures['shown']['nape']['role'].' a la main à la nuque ('.round($napeX, 3).', '.round($napeZ, 3).')');
		$this->assertTrue($gestures['shown']['toast']['arm'][0] < -2, $gestures['shown']['toast']['role'].' lève son verre ('.round($gestures['shown']['toast']['arm'][0], 3).' rad)');

		['head' => $head, 'toward' => $toward] = $gestures['shown']['glance'];
		$this->assertTrue(abs($toward) > .05 and abs($head - max(-1.1, min(1.1, $toward))) < 1e-6, $gestures['shown']['glance']['role'].' tourne la tête vers son voisin ('.round($head, 3).' rad pour '.round($toward, 3).')');

	}

	/**
	 * Qui pose ou prend une caisse s'accroupit à demi, comme la pose « pose » de la maquette (PER-22) : cuisses et genoux
	 * aux six dixièmes de l'accroupi au plus bas, le buste penché de 0,35 rad par part, les semelles au sol, la caisse dans
	 * les bras, qui ne rentre pas dans les cuisses. Celui qui charge prend au tas et à la camionnette, et pose dans la
	 * camionnette et sur l'étal ; le vendeur prend sous l'étal la cagette qu'il tend aussitôt à l'acheteur, qui la pose chez
	 * lui au bout de son retour, chaque fois en une demi-seconde, et une prise de celui qui charge en `FETCH`.
	 * Rien sous `prefers-reduced-motion`.
	 */
	public function testHalfCrouchToPutOrTakeACrate(): void {

		$crouch = $this->run('
			const people = plan();
			const crowd = mount(people);

			// Celui qui charge n existe qu avec une récolte
			const year = harvested().people;
			const stall = mount(year);

			// Le plus bas des semelles, au monde, et les sommets des jambes dans la caisse, lus dans son repère : la boite d\'une
			// caisse penchée avec le buste, prise au monde, déborde de la caisse. Une caisse posée n\'est plus dans les bras, et
			// reste où le dernier geste qui la tenait l\'a laissée
			const low = body => {
				body.root.updateMatrixWorld(true);
				return Math.min(...body.soles.flatMap(({ bone, points }) => points.map(point => point.clone().applyMatrix4(bone.matrixWorld).y)));
			};
			const inside = (body, crate) => {
				body.root.updateMatrixWorld(true);
				crate.geometry.computeBoundingBox();
				const inverse = crate.matrixWorld.clone().invert();
				let count = 0;
				body.legs.forEach(leg => leg.traverse(child => {
					if(child.isMesh) {
						const position = child.geometry.attributes.position;
						for(let i = 0; i < position.count; i++) {
							if(crate.geometry.boundingBox.containsPoint(new THREE.Vector3().fromBufferAttribute(position, i).applyMatrix4(child.matrixWorld).applyMatrix4(inverse))) {
								count++;
							}
						}
					}
				}));
				return count;
			};

			const read = (role, kind, length, cast = people, mounted = crowd) => {
				const person = cast[role];
				const [start] = person.moves.find(([, what]) => what === kind);
				const { body, held } = mounted.figures[role];
				const at = share => {
					const { kneel, x, z } = TownPeople.placeAt(person, start + share * length);
					mounted.update(start + share * length);
					return { carry: held?.crate.visible ?? null, legs: TownPeople.getLegs(body).map(bone => +bone.rotation.x.toFixed(4)), low: low(body), inside: (held === null || held.crate.visible === false) ? 0 : inside(body, held.crate), kneel, at: [x, z], bend: body.torso.rotation.x };
				};
				return { start, middle: at(.5), early: at(.4), late: at(.6) };
			};

			// Toutes les poses et prises des trois exercices de la fixture, lues d un bout à l autre : debout et accroupi à demi,
			// et, sur l exercice sans brouette que ce harnais monte, pas libre de jongler
			const sweep = [plan(), harvested().people, harvested(false).people].flatMap((cast, index) => {
				const crowd = (index === 0) ? mount(cast) : null;
				return ["seller", "loader", TownPeople.SELLER_SECOND, ...TownPeople.CUSTOMERS].filter(role => cast[role] !== undefined).flatMap(role => cast[role].moves.filter(([, kind]) => kind === "take" || kind === "stow").flatMap(([start, kind, length]) => [.02, .25, .5, .75, .98].map(share => {
					const placed = TownPeople.placeAt(cast[role], start + share * length);
					crowd?.update(start + share * length);
					return [index, role, kind, +start.toFixed(3), share, placed.pose, placed.kneel > 0, crowd?.figures[role].isFree ?? false];
				}).filter(([, , , , , pose, kneeled, isFree]) => pose !== "stand" || kneeled === false || isFree)));
			});
			const lifted = people.keeper.moves.find(([, kind]) => kind === "take")[0] + TownPeople.PALLET_LIFT / 2;
			const tended = TownPeople.placeAt(people.keeper, lifted);

			// Les gestes de la caisse dans l ordre, et chacun avec sa durée ; ceux de l acheteur, à leur instant
			const handling = ["take", "stow", "tend", "receive", "pay"];
			const sequence = role => year[role].moves.filter(([, kind]) => handling.includes(kind)).map(([, kind, length]) => kind + " " + length);
			const stowedHome = role => year[role].moves.filter(([, kind]) => kind === "stow").every(([start]) => year[role].trips.some(trip => trip.home && Math.abs(trip.start + trip.duration - start) < 1e-9));
			const tendTaken = year.seller.moves.filter(([, kind]) => kind === "tend").every(([start]) => year.seller.moves.some(([taken, kind]) => kind === "take" && Math.abs(taken + TownPeople.STOW - start) < 1e-9));

			// Au mouvement réduit, aucun accroupi
			const still = plan(false).guard;

			emit({
				seller: { take: read("seller", "take", TownPeople.STOW, year, stall) },
				loader: { take: read("loader", "take", TownPeople.FETCH, year, stall), stow: read("loader", "stow", TownPeople.STOW, year, stall) },
				sellerSecond: { take: read(TownPeople.SELLER_SECOND, "take", TownPeople.FETCH, year, stall), stow: read(TownPeople.SELLER_SECOND, "stow", TownPeople.STOW, year, stall) },
				customer: { stow: read("customerFirst", "stow", TownPeople.STOW) },
				sequences: { seller: sequence("seller"), customers: TownPeople.CUSTOMERS.map(sequence) },
				stowedHome: TownPeople.CUSTOMERS.map(stowedHome),
				tendTaken,
				keeper: read("keeper", "take", TownPeople.PALLET_LIFT),
				still: [3, 7.1].map(time => TownPeople.placeAt(still, time)).map(({ kneel }) => kneel),
				sweep, tended: (crowd.update(lifted), [tended.kneel > 0, crowd.figures.keeper.isFree]),
				kneel: TownPeople.KNEEL
			});
		');

		foreach(['seller' => 'le vendeur', 'loader' => 'celui qui charge', 'sellerSecond' => 'le second vendeur', 'customer' => 'le premier acheteur'] as $role => $who) {
			foreach(array_intersect_key(['take' => 'prend', 'stow' => 'pose'], $crouch[$role]) as $kind => $verb) {
				$gesture = $crouch[$role][$kind];
				$this->assertTrue(abs($gesture['middle']['kneel'] - $crouch['kneel']) < 1e-9, $who.' '.$verb.' sa caisse aux six dixièmes de l\'accroupi au plus bas');
				$this->assertEquals([-.9, -.9, .9, .9], $gesture['middle']['legs'], $who.' '.$verb.' sa caisse, cuisses et genoux pliés à 0,9 rad');
				$this->assertTrue(abs($gesture['middle']['bend'] - .35 * .6) < 1e-6, $who.' '.$verb.' sa caisse le buste penché de 0,21 rad ('.round($gesture['middle']['bend'], 4).')');
				foreach(['early', 'middle', 'late'] as $share) {
					$this->assertTrue(abs($gesture[$share]['low']) < 1e-3, $who.' '.$verb.' sa caisse les semelles au sol ('.round($gesture[$share]['low'], 4).' m)');
					$this->assertEquals(0, $gesture[$share]['inside'], $who.' '.$verb.' sa caisse sans qu\'elle rentre dans ses cuisses');
				}
				$this->assertEquals(($kind === 'take') ? [FALSE, TRUE] : [TRUE, FALSE], [$gesture['early']['carry'], $gesture['late']['carry']], $who.' '.$verb.' sa caisse au plus bas du geste');
				$this->assertEquals($gesture['early']['at'], $gesture['late']['at'], $who.' '.$verb.' sa caisse sans bouger de sa place');
			}
		}

		$this->assertEquals([], $crouch['sweep'], 'chaque pose et chaque prise va à son bout, debout, accroupie à demi, sans que la personne soit libre de jongler');
		$this->assertEquals([TRUE, FALSE], $crouch['tended'], 'le magasinier accroupi pour soulever la palette n\'est pas libre non plus');

		$this->assertTrue(count($crouch['sequences']['seller']) > 0 and count($crouch['sequences']['seller']) % 2 === 0, 'le vendeur prend, puis pose ou tend');

		foreach(array_chunk($crouch['sequences']['seller'], 2) as $pair) {
			$this->assertEquals(['take 0.5', 'tend 0.6'], $pair, 'le vendeur ne tend que la cagette qu\'il vient de prendre sous l\'étal');
		}

		$this->assertTrue(in_array('stow 0.5', $crouch['sequences']['seller'], TRUE) === FALSE and in_array('tend 0.6', $crouch['sequences']['seller'], TRUE), 'il sert, et ne garnit pas l\'étal : le second vendeur le fait');
		$this->assertTrue($crouch['tendTaken'], 'il tend la cagette dès qu\'il l\'a prise');

		foreach($crouch['sequences']['customers'] as $index => $sequence) {
			$this->assertTrue(count($sequence) > 0 and array_unique(array_map(fn($triple) => implode(', ', $triple), array_chunk($sequence, 3))) === ['receive 0.6, pay 0.6, stow 0.5'], 'l\'acheteur '.($index + 1).' reçoit sa cagette, paie, puis la pose chez lui, chaque fois');
			$this->assertTrue($crouch['stowedHome'][$index], 'l\'acheteur '.($index + 1).' pose sa cagette au bout de son retour');
		}

		$this->assertTrue(abs($crouch['keeper']['middle']['kneel'] - $crouch['kneel']) < 1e-9 and abs($crouch['keeper']['middle']['low']) < 1e-3, 'le magasinier s\'accroupit à demi pour soulever la palette, les semelles au sol');
		$this->assertEquals([0, 0], $crouch['still'], 'sous prefers-reduced-motion, aucun accroupi');

	}

	/**
	 * Chacun emporte une caisse remplie de la couleur de ce qu'il a pris (FLX-45) : le vendeur, chaque acheteur la sienne, et
	 * chaque équipier du champ dessiné.
	 */
	public function testEachCrateCarriesItsOwnContent(): void {

		$crates = $this->run('
			const crowds = [mount(plan()), mount(plan(true, undefined, drawn()))];
			const colors = Object.fromEntries(Object.keys(TownPeople.CONTENTS).map(role => {
				const { color } = crowds.find(crowd => Object.hasOwn(crowd.figures, role)).figures[role].held.crate.geometry.attributes;
				const seen = new Set(Array.from({ length: color.count }, (_, index) => "#" + new THREE.Color().setRGB(color.getX(index), color.getY(index), color.getZ(index)).getHexString()));
				return [role, [...seen]];
			}));

			emit({ colors, contents: TownPeople.CONTENTS });
		');

		foreach($crates['contents'] as $role => $content) {
			$this->assertTrue(in_array($content, $crates['colors'][$role], TRUE), 'la caisse de '.$role.' est remplie de '.$content);
		}

		$this->assertEquals(3, count(array_unique($crates['contents'])), 'trois contenus, ceux du vendeur et des acheteurs, que les équipiers reprennent');

	}

	public function testFigureKeepsWhatItCarriesOrPushes(): void {

		$figures = $this->run('
			const crowds = [mount(plan()), mount(plan(true, undefined, drawn())), mount(harvested().people)];
			const all = crowds.flatMap(crowd => Object.entries(crowd.figures).map(([role, figure]) => ({ crowd, role, figure })));
			const describe = ({ crowd, figure }) => {
				const { root, kept } = crowd.getFigure(figure.body.bones.tete);
				return { root: root === figure.body.root, kept: kept.map(object => (object === figure.held?.crate) ? "caisse" : (object === figure.barrow) ? "brouette" : "autre") };
			};

			const carrier = all.find(({ figure }) => figure.held !== null && figure.barrow === null);
			const pusher = all.find(({ role }) => TownPeople.PUSHERS.includes(role));
			const bare = all.find(({ figure }) => figure.held === null && figure.barrow === null);

			emit({ carrier: describe(carrier), pusher: describe(pusher), bare: describe(bare) });
		');

		$this->assertEquals(['root' => TRUE, 'kept' => ['caisse']], $figures['carrier'], 'qui porte une caisse la garde à part de son corps');
		$this->assertEquals(['root' => TRUE, 'kept' => ['brouette']], $figures['pusher'], 'un pousseur garde sa brouette à part de son corps');
		$this->assertEquals(['root' => TRUE, 'kept' => []], $figures['bare'], 'qui n\'a rien en main ne garde que son corps');

	}

	/**
	 * Le marché : chaque mois de ventes, de deux à quatre acheteurs selon sa part du plus fort, et aucun un mois sans vente.
	 * Chacun vient à sa place du comptoir, tourné vers le vendeur derrière l'étal, reçoit la cagette, recule, paie tourné
	 * vers la pile des clients et rentre ; deux acheteurs ne tiennent jamais la même place ensemble, et le vendeur ne quitte
	 * pas son poste, le second vendeur garnissant l'étal. Chaque paiement lance une pièce de ses mains. Sous
	 * `prefers-reduced-motion`, personne ne vient.
	 */
	public function testShoppersBuyAtTheStall(): void {

		$market = $this->run('
			const round = value => Math.round(value * 1000) / 1000;
			const { people } = harvested();
			const seller = people.seller;
			const pile = TownScene.PLACES.customers.pile;
			const market = TownPeople.getMarket(anchors);

			// Chaque venue : son mois, sa place, ses arrêts et ses gestes
			const visits = TownPeople.CUSTOMERS.flatMap(role => people[role].trips.filter(trip => trip.from === 0).map(trip => {
				const arrival = trip.start + trip.duration;
				const [counter, paying] = people[role].stops.filter(([from]) => from >= arrival - 1e-9).slice(0, 2);
				const pay = people[role].moves.find(([start, kind]) => kind === "pay" && start >= arrival);
				const spot = trip.path.at(trip.path.length);
				const back = people[role].trips.find(({ home, start }) => home && start > arrival);
				return {
					role,
					month: Math.floor(arrival / TownScene.MONTH),
					spot: market.spots.findIndex(([x, z]) => Math.hypot(x - spot[0], z - spot[1]) < 1e-6),
					busy: [round(arrival), round(back.start)],
					facing: round(counter[3] - TownPeople.getHeading(spot, seller.at)),
					paying: round(paying[3] - TownPeople.getHeading(trip.path.at(trip.path.length - TownPeople.BACK_STEP), pile)),
					paid: pay[0] >= paying[0] && pay[0] + pay[2] <= paying[1],
					stepped: round(trip.path.length - people[role].trips.find(({ start }) => start > arrival).to),
					home: [TownPeople.placeAt(people[role], back.start + back.duration + 1)].every(({ x, z }) => round(x) === round(people[role].at[0]) && round(z) === round(people[role].at[1]))
				};
			}));

			const payments = TownPeople.getPayments(people);
			const fixed = plan();

			emit({
				shoppers: TownPeople.getShoppers([0, 100, 60, 10]),
				months: Array.from({ length: 8 }, (_, month) => visits.filter(visit => visit.month === month).length),
				fixture: Array.from({ length: treasury.months }, (_, month) => TownPeople.CUSTOMERS.reduce((sum, role) => sum + fixed[role].trips.filter(trip => trip.from === 0 && Math.floor((trip.start + trip.duration) / TownScene.MONTH) === month).length, 0)),
				visits,
				overlaps: visits.filter((visit, index) => visits.some((other, rank) => rank !== index && other.spot === visit.spot && other.busy[0] < visit.busy[1] && visit.busy[0] < other.busy[1])).length,
				posted: seller.trips.length,
				payments: [payments.length, payments.every(({ from }) => Math.abs(from[1] - TownPeople.PAY_HANDS[1]) < 1e-9)],
				still: TownPeople.CUSTOMERS.map(role => plan(false)[role].trips.length),
				watches: Object.keys(TownPeople.WATCHES)
			});
		');

		$this->assertEquals([0, 4, 3, 2], $market['shoppers'], 'de deux à quatre acheteurs au prorata du plus fort mois, aucun sans vente');
		$this->assertEquals([0, 0, 4, 0], $market['fixture'], 'seul le mois vendu de la fixture fait venir des acheteurs, quatre, le plus fort mois');
		$this->assertEquals(4, $market['months'][0], 'à ventes égales, un mois sans garnissage fait venir les quatre');

		foreach($market['months'] as $month => $count) {
			$this->assertTrue($count >= 2 and $count <= 4, 'le mois '.$month.' fait venir de deux à quatre acheteurs ('.$count.')');
		}

		foreach($market['visits'] as $visit) {
			$who = $visit['role'].' au mois '.$visit['month'];
			$this->assertTrue($visit['spot'] >= 0, $who.' vient à une place du comptoir');
			$this->assertEquals(0, $visit['facing'], $who.' s\'y tourne vers le vendeur');
			$this->assertEquals(0, $visit['paying'], $who.' paie tourné vers la pile des clients');
			$this->assertTrue($visit['paid'], $who.' paie pendant qu\'il se tient tourné vers elle');
			$this->assertEquals(.8, $visit['stepped'], $who.' recule de 0,8 m, sa cagette reçue');
			$this->assertTrue($visit['home'], $who.' rentre à son poste');
		}

		$this->assertEquals(0, $market['overlaps'], 'deux acheteurs ne tiennent jamais la même place ensemble');
		$this->assertEquals(0, $market['posted'], 'le vendeur ne quitte pas son poste : le second vendeur garnit l\'étal');
		$this->assertEquals([count($market['visits']), TRUE], $market['payments'], 'chaque venue lance une pièce, des mains de l\'acheteur');
		$this->assertEquals([0, 0, 0, 0], $market['still'], 'sous prefers-reduced-motion, personne ne vient');
		$this->assertEquals(['guard'], $market['watches'], 'le vendeur ne regarde pas la camionnette, qu\'il ne sert plus');

	}

	/**
	 * La cagette passe de main à main par-dessus l'étal, au plus fort du geste : les mains du vendeur et celles de l'acheteur
	 * sont à 1,2 m au plus les unes des autres, toutes les quatre sur la cagette, à quelques centimètres de ses bords, la
	 * cagette passe au-dessus de celles du gradin, et elle ne saute pas quand elle change de mains, d'une image de 0,05 s à
	 * la suivante, plus que l'allure du geste ne la mène sur ses autres images. L'acheteur la garde jusqu'à chez lui,
	 * paiement compris, le buste penché en payant ; le vendeur a les mains vides dès qu'il l'a tendue.
	 */
	public function testCrateGoesFromHandToHand(): void {

		$handed = $this->run('
			const round = value => Math.round(value * 1000) / 1000;
			const { people, harvest } = harvested();
			const crowd = mount(people);

			// Chaque remise de l exercice : la venue que le vendeur sert, au même instant que l acheteur reçoit
			const handovers = people.seller.moves.filter(([, kind]) => kind === "tend").map(([tended]) => [tended, TownPeople.CUSTOMERS.find(candidate => people[candidate].moves.some(([start, kind]) => kind === "receive" && Math.abs(start - tended) < 1e-9))]);

			// Au monde : le milieu des mains, lu au bas de chaque bras, et la caisse visible, son milieu, et la distance de chaque
			// main à sa surface et au plus proche de ses deux bouts, en mètres du plateau
			const box = crate => {
				const mesh = crate.isMesh ? crate : crate.children.find(child => child.isMesh);
				mesh.geometry.computeBoundingBox();
				return { mesh, bounds: mesh.geometry.boundingBox };
			};
			const handsOf = role => {
				const { body, held } = crowd.figures[role];
				body.root.updateMatrixWorld(true);
				return held.hold.hands.map(({ arm, hand }) => hand.clone().applyMatrix4(arm.matrixWorld));
			};
			// Les sommets de chaque bras, avant-bras et main compris, au monde
			const skinOf = role => crowd.figures[role].body.arms.map(arm => {
				const points = [];
				arm.traverse(child => {
					if(child.isMesh) {
						const position = child.geometry.attributes.position;
						for(let index = 0; index < position.count; index++) {
							points.push(new THREE.Vector3().fromBufferAttribute(position, index).applyMatrix4(child.matrixWorld));
						}
					}
				});
				return points;
			});
			const crateOf = (seller, buyer) => [seller, buyer].map(role => crowd.figures[role].held.crate).find(crate => crate.visible) ?? null;
			const touch = (crate, point) => {
				const { mesh, bounds } = box(crate);
				const inverse = mesh.matrixWorld.clone().invert();
				const local = point.clone().applyMatrix4(inverse);
				const clamped = local.clone().clamp(bounds.min, bounds.max);
				const scale = new THREE.Vector3().setFromMatrixScale(mesh.matrixWorld).x;
				const inside = clamped.equals(local) ? Math.min(local.x - bounds.min.x, bounds.max.x - local.x, local.z - bounds.min.z, bounds.max.z - local.z) * scale : 0;
				return { surface: Math.max(clamped.applyMatrix4(mesh.matrixWorld).distanceTo(point), inside), end: Math.min(Math.abs(local.x - bounds.min.x), Math.abs(bounds.max.x - local.x)) * scale };
			};
			const middleOf = points => points.reduce((sum, point) => sum.add(point), new THREE.Vector3()).divideScalar(points.length);
			const crateAt = (time, seller, buyer) => {
				crowd.update(time);
				const crate = crateOf(seller, buyer);
				crate.updateMatrixWorld(true);
				return new THREE.Vector3().setFromMatrixPosition(crate.matrixWorld);
			};

			const passes = handovers.map(([tended, role]) => {
				const middle = tended + TownPeople.TEND / 2;
				crowd.update(middle - .001);
				const sellerHands = handsOf("seller");
				const buyerHands = handsOf(role);
				const crate = crateOf("seller", role);
				crate.updateMatrixWorld(true);
				const touches = [...sellerHands, ...buyerHands].map(point => touch(crate, point));
				const skins = [...skinOf("seller"), ...skinOf(role)].map(points => Math.min(...points.map(point => touch(crate, point).surface)));
				const under = round(new THREE.Box3().setFromObject(box(crate).mesh).min.y);

				// La cagette tous les 0,05 s sur le geste, le pas qui l enjambe à part
				const times = Array.from({ length: 13 }, (_, step) => middle - .025 + (step - 6) * .05).filter(time => time > tended && time < tended + TownPeople.TEND);
				const positions = times.map(time => crateAt(time, "seller", role));
				const steps = positions.slice(1).map((position, index) => [times[index] < middle && times[index + 1] > middle, position.distanceTo(positions[index])]);

				return {
					role,
					under,
					gap: round(middleOf(sellerHands).distanceTo(middleOf(buyerHands))),
					skin: round(Math.max(...skins)),
					surface: round(Math.max(...touches.map(({ surface }) => surface))),
					end: round(Math.max(...touches.map(({ end }) => end))),
					jump: round(Math.max(...steps.filter(([across]) => across).map(([, step]) => step))),
					pace: round(Math.max(...steps.filter(([across]) => across === false).map(([, step]) => step)))
				};
			});

			const [tended, role] = handovers[0];
			const buyer = people[role];
			const middle = tended + TownPeople.TEND / 2;
			const [paid] = buyer.moves.find(([start, kind]) => kind === "pay" && start > tended);
			const [stowed] = buyer.moves.find(([start, kind]) => kind === "stow" && start > tended);

			const read = (who, time) => {
				crowd.update(time);
				const { body, held } = crowd.figures[who];
				return { torso: round(body.torso.rotation.x), crate: held.crate.visible };
			};

			// Au garnissage, de la prise à la camionnette à la première pose, une image tous les 0,05 s, de la caisse saisie,
			// au milieu de la prise, à la caisse lâchée, au milieu de la pose
			const { unloading } = harvest.loads.find(({ crates }) => crates > 0);
			const [picked] = unloading.moves.find(([, kind]) => kind === "take");
			const [placed] = unloading.moves.find(([start, kind]) => kind === "stow" && start > picked);
			const [grasped, released] = [picked + TownPeople.FETCH / 2 + .01, placed + TownPeople.STOW / 2 - .01];
			const stocked = Array.from({ length: Math.floor((released - grasped) / .05) + 1 }, (_, step) => read(TownPeople.SELLER_SECOND, grasped + step * .05).crate);

			emit({
				passes,
				seller: { before: read("seller", middle - .01), after: read("seller", middle + .01), done: read("seller", tended + TownPeople.TEND + .1) },
				buyer: { before: read(role, middle - .01), after: read(role, middle + .01), bowing: [read(role, paid + .001).torso, read(role, paid + TownPeople.PAY / 2).torso], carried: Array.from({ length: 9 }, (_, step) => read(role, middle + .05 + (stowed - middle - .05) * step / 8).crate) },
				stocked,
				bow: TownPeople.PAY_BOW,
				// Le dessus des cagettes du gradin, au monde : le sol du bourg est plat dans la fixture
				stall: round(anchors(TownScene.PLACES.customers.model).etal[1] * TownScene.PLACES.customers.scale)
			});
		');

		['seller' => $seller, 'buyer' => $buyer] = $handed;

		$this->assertTrue(count($handed['passes']) > 0, 'le vendeur sert dans l\'exercice de la fixture');

		foreach($handed['passes'] as $index => $pass) {
			$who = 'la remise '.$index.' à '.$pass['role'];
			$this->assertTrue($pass['gap'] <= 1.2, $who.' : les mains du vendeur et de l\'acheteur sont à 1,2 m au plus les unes des autres ('.$pass['gap'].' m)');
			$this->assertTrue($pass['skin'] <= .02, $who.' : les quatre mains touchent la cagette, à 2 cm au plus ('.$pass['skin'].' m)');
			$this->assertTrue($pass['surface'] <= .12, $who.' : chaque main est contre un côté de la cagette, son milieu à 12 cm au plus ('.$pass['surface'].' m)');
			$this->assertTrue($pass['end'] <= .15, $who.' : chaque main tient la cagette près d\'un de ses bouts, à 15 cm au plus ('.$pass['end'].' m)');
			$this->assertTrue($pass['under'] > $handed['stall'], $who.' : la cagette passe au-dessus des cagettes du gradin, son dessous à '.$pass['under'].' m pour '.$handed['stall'].' m');
			$this->assertTrue($pass['jump'] <= $pass['pace'] * 1.5 + .01, $who.' : la cagette ne saute pas en changeant de mains, '.$pass['jump'].' m en 0,05 s pour '.$pass['pace'].' m au plus sur le reste du geste');
		}

		$this->assertTrue($seller['before']['crate'] and $seller['after']['crate'] === FALSE, 'le vendeur lâche la cagette au plus fort du geste');
		$this->assertTrue($buyer['before']['crate'] === FALSE and $buyer['after']['crate'], 'l\'acheteur la prend au même instant');
		$this->assertFalse($seller['done']['crate'], 'tendue, le vendeur a les mains vides');
		$this->assertEquals(array_fill(0, count($handed['stocked']), TRUE), $handed['stocked'], 'au garnissage, le second vendeur garde dans ses mains la caisse prise à la camionnette jusqu\'à la pose, le temps qu\'il se tourne compris');
		$this->assertEquals(array_fill(0, 9, TRUE), $buyer['carried'], 'l\'acheteur garde sa cagette en reculant, en payant et en rentrant');
		$this->assertTrue(abs($buyer['bowing'][1] - $buyer['bowing'][0] - $handed['bow']) < .01, 'il se penche de '.$handed['bow'].' rad en payant');

	}

	/**
	 * Le second vendeur regarnit l'étal sans jamais croiser les acheteurs : aucun point de ses trajets hors d'un
	 * déchargement, lu tous les 5 cm, n'est à moins de `CLEAR` mètres d'un point des leurs, et à aucun instant, lu tous les
	 * 0,05 s, il n'est à moins de 0,8 m de l'un d'eux. Les trajets se jugent sans leurs instants : à x2, le marché joue ses
	 * mois en un seul groupe (`TownPlayed.build()`), sur les mêmes chemins, et ce qui ne se croise pas à x1 ne se croise
	 * pas non plus. Sur un exercice vendu chaque mois et un autre qui a des mois sans vente, avec ou sans plan.
	 */
	public function testSecondSellerNeverCrossesTheShoppers(): void {

		$crossing = $this->run('
			// Les points d une traite tous les 5 cm, de son départ à son arrivée
			const points = ({ path, from, to }) => Array.from({ length: Math.floor(Math.abs(to - from) / .05) + 1 }, (_, step) => path.at(Math.min(from, to) + step * .05));

			const read = ({ harvest, people }) => {

				const second = people[TownPeople.SELLER_SECOND];
				const buyers = TownPeople.CUSTOMERS.filter(role => people[role] !== undefined).map(role => people[role]);
				const unloadings = harvest.loads.flatMap(({ unloading }) => (unloading === null) ? [] : [unloading]);
				const isUnloading = time => unloadings.some(({ left, back }) => left <= time && time <= back);
				const restocks = second.trips.filter(({ start }) => isUnloading(start) === false);
				const theirs = buyers.flatMap(buyer => buyer.trips.flatMap(points));

				let paths = Infinity;

				for(const [x, z] of restocks.flatMap(points)) {
					for(const [otherX, otherZ] of theirs) {
						paths = Math.min(paths, Math.hypot(otherX - x, otherZ - z));
					}
				}

				let nearest = Infinity;

				for(let time = 0; time < 8 * TownScene.MONTH; time += .05) {
					const { x, z } = TownPeople.placeAt(second, time);
					for(const buyer of buyers) {
						const placed = TownPeople.placeAt(buyer, time);
						nearest = Math.min(nearest, Math.hypot(placed.x - x, placed.z - z));
					}
				}

				return { restocks: restocks.length, buyers: buyers.reduce((sum, { trips }) => sum + trips.length, 0), paths, nearest };

			};

			const gaps = [16000, 16000, 0, 16000, 8000, 0, 16000, 4000];

			emit({
				sold: read(harvested()),
				gaps: read(harvested(true, true, [.5, 1.5], [], gaps)),
				drawn: read(harvested(false, true, [.5, 1.5], [], gaps))
			});
		');

		foreach(['sold' => 'vendu chaque mois', 'gaps' => 'avec des mois sans vente', 'drawn' => 'au champ dessiné'] as $key => $label) {
			$this->assertTrue($crossing[$key]['restocks'] > 0 and $crossing[$key]['buyers'] > 0, $label.', le second vendeur regarnit l\'étal pendant que les acheteurs viennent');
			$this->assertTrue($crossing[$key]['paths'] > self::CLEAR, $label.', ses trajets passent à '.round($crossing[$key]['paths'], 2).' m au plus près de ceux des acheteurs');
			$this->assertTrue($crossing[$key]['nearest'] > .8, $label.', il reste à '.round($crossing[$key]['nearest'], 2).' m au plus près d\'un acheteur');
		}

	}

	/**
	 * À chaque cagette qu'un acheteur emporte, le second vendeur apporte une caisse de sa réserve et la pose sur l'étal,
	 * une fois cet acheteur reparti du comptoir : un mois que ne touche aucun déchargement compte autant de poses que de
	 * cagettes emportées, et la n-ième pose du mois suit le n-ième départ. Un mois que touche un déchargement en compte au
	 * plus autant, ce qui ne tient pas avant le déchargement ou la fin du mois se laissant. Hors d'un déchargement, qui
	 * peut finir le mois suivant, il rentre à son poste avant l'arrêt du mois.
	 */
	public function testSecondSellerBringsACrateForEachOneTaken(): void {

		$restocked = $this->run('
			const read = ({ harvest, people }) => {

				const second = people[TownPeople.SELLER_SECOND];
				const unloadings = harvest.loads.flatMap(({ unloading }) => (unloading === null) ? [] : [unloading]);
				const isUnloading = time => unloadings.some(({ left, back }) => left <= time && time <= back);
				const touched = month => unloadings.some(({ left, back }) => left - 1 < (month + 1) * TownScene.MONTH && back + 1 > month * TownScene.MONTH);
				const departures = TownPeople.CUSTOMERS.filter(role => people[role] !== undefined).flatMap(role => people[role].trips.filter(({ home }) => home).map(({ start }) => start));
				const stows = second.moves.filter(([start, kind]) => kind === "stow" && isUnloading(start) === false).map(([start]) => start);
				const monthOf = time => Math.floor(time / TownScene.MONTH);

				return Array.from({ length: 8 }, (_, month) => {
					const left = departures.filter(time => monthOf(time) === month).sort((first, second) => first - second);
					const placed = stows.filter(time => monthOf(time) === month).sort((first, second) => first - second);
					return {
						month,
						touched: touched(month),
						taken: left.length,
						brought: placed.length,
						after: placed.every((time, rank) => time >= left[rank]),
						posted: [TownPeople.placeAt(second, (month + TownPeople.SHOPPING[1]) * TownScene.MONTH)].every(({ x, z }) => Math.hypot(x - second.at[0], z - second.at[1]) < 1e-6)
					};
				});

			};

			const gaps = [16000, 16000, 0, 16000, 8000, 0, 16000, 4000];

			emit({
				sold: read(harvested()),
				gaps: read(harvested(true, true, [.5, 1.5], [], gaps)),
				drawn: read(harvested(false, true, [.5, 1.5], [], gaps))
			});
		');

		foreach(['sold' => 'vendu chaque mois', 'gaps' => 'avec des mois sans vente', 'drawn' => 'au champ dessiné'] as $key => $label) {

			$this->assertTrue(count(array_filter($restocked[$key], fn($month) => $month['touched'] === FALSE and $month['taken'] > 0)) > 0, $label.', un mois vendu au moins n\'a aucun déchargement');

			foreach($restocked[$key] as $month) {
				$who = $label.', au mois '.$month['month'];
				if($month['touched']) {
					$this->assertTrue($month['brought'] <= $month['taken'], $who.', que touche un déchargement, il apporte '.$month['brought'].' caisses pour '.$month['taken'].' cagettes emportées');
				} else {
					$this->assertEquals($month['taken'], $month['brought'], $who.', il apporte une caisse par cagette emportée');
					$this->assertTrue($month['posted'], $who.', il est à son poste à l\'arrêt du mois');
				}
				$this->assertTrue($month['after'], $who.', chaque pose suit le départ de son acheteur');
			}

		}

	}

	/**
	 * Un mois sans vente ni déchargement, le second vendeur reste à son poste : aucune traite, aucun geste de caisse, le
	 * corps au même point et au même cap tout le mois, lu tous les 0,05 s, seule sa tête tournant comme celle de chacun à
	 * son poste.
	 */
	public function testSecondSellerStaysPostedWithoutSales(): void {

		$posted = $this->run('
			const gaps = [16000, 16000, 0, 16000, 8000, 0, 16000, 4000];

			const read = ({ harvest, people }) => {

				const second = people[TownPeople.SELLER_SECOND];
				const unloadings = harvest.loads.flatMap(({ unloading }) => (unloading === null) ? [] : [unloading]);
				const touched = month => unloadings.some(({ left, back }) => left - 1 < (month + 1) * TownScene.MONTH && back + 1 > month * TownScene.MONTH);
				const inside = (time, month) => time >= month * TownScene.MONTH && time < (month + 1) * TownScene.MONTH;

				return gaps.flatMap((amount, month) => (amount > 0 || touched(month)) ? [] : [month]).map(month => {

					const places = Array.from({ length: Math.round(TownScene.MONTH / .05) }, (_, step) => TownPeople.placeAt(second, month * TownScene.MONTH + step * .05));

					return {
						month,
						trips: second.trips.filter(({ start, duration }) => inside(start, month) || inside(start + duration, month)).length,
						moves: second.moves.filter(([start]) => inside(start, month)).length,
						moved: Math.max(...places.map(({ x, z }) => Math.hypot(x - second.at[0], z - second.at[1]))),
						turned: Math.max(...places.map(({ heading }) => Math.abs(heading - places[0].heading)))
					};

				});

			};

			emit({
				gaps: read(harvested(true, true, [.5, 1.5], [], gaps)),
				drawn: read(harvested(false, true, [.5, 1.5], [], gaps))
			});
		');

		foreach(['gaps' => 'avec un plan', 'drawn' => 'au champ dessiné'] as $key => $label) {

			$this->assertTrue(count($posted[$key]) > 0, $label.', l\'exercice a un mois sans vente ni déchargement');

			foreach($posted[$key] as $month) {
				$who = $label.', au mois '.$month['month'].' sans vente';
				$this->assertEquals(0, $month['trips'], $who.', le second vendeur ne fait aucun trajet');
				$this->assertEquals(0, $month['moves'], $who.', il ne prend ni ne pose rien');
				$this->assertTrue($month['moved'] < 1e-6, $who.', il reste à son poste');
				$this->assertTrue($month['turned'] < 1e-6, $who.', son corps ne tourne pas');
			}

		}

	}

	/**
	 * Deux apports dans le même mois, avec deux ventes entre eux : la sortie que le premier déchargement repousse bute
	 * alors sur le second, et elle passe après lui, sans en toucher aucun à moins d'une seconde. Les déchargements sont
	 * donnés dans l'ordre de leurs départs, puis dans l'ordre inverse, puis se chevauchant : chaque fois, les deux caisses
	 * sont posées après le départ de leur acheteur et le second vendeur rentre avant l'arrêt du mois.
	 */
	public function testSecondSellerPassesTwoUnloadingsInAMonth(): void {

		$passed = $this->runRestock('
			const between = [[1, 3.5], [6, 7.5]];
			emit({
				ordered: restocked([[.5, 3], [9, 11]], between),
				reversed: restocked([[9, 11], [.5, 3]], between),
				overlapping: restocked([[4, 9], [.5, 6]], between)
			});
		');

		foreach(['ordered' => 'dans l\'ordre', 'reversed' => 'dans l\'ordre inverse', 'overlapping' => 'qui se chevauchent'] as $key => $label) {
			['touched' => $touched, 'stows' => $stows, 'lefts' => $lefts, 'back' => $back, 'close' => $close] = $passed[$key];
			$this->assertEquals(0, $touched, 'deux déchargements '.$label.', aucune sortie du second vendeur n\'en touche un à moins d\'une seconde');
			$this->assertEquals(2, count($stows), 'deux déchargements '.$label.', il pose une caisse par cagette emportée');
			$this->assertTrue($stows[0] >= $lefts[0] and $stows[1] >= $lefts[1], 'deux déchargements '.$label.', chaque pose suit le départ de son acheteur');
			$this->assertTrue($back <= $close, 'deux déchargements '.$label.', il rentre à '.$back.' s, avant l\'arrêt du mois à '.$close.' s');
		}

	}

	/**
	 * Un mois à quatre ventes dont la dernière tombe dans le déchargement qui finit le mois : les trois premières se
	 * regarnissent, chacune après le départ de son acheteur, la dernière se laisse, et aucune sortie ne touche le
	 * déchargement à moins d'une seconde.
	 */
	public function testSecondSellerLeavesTheSaleInTheLastUnloading(): void {

		$left = $this->runRestock('
			emit(restocked([[14, 25]], [[1.5, 3], [4.5, 6], [7.5, 9], [13.5, 15]]));
		');

		$this->assertEquals(0, $left['touched'], 'aucune sortie du second vendeur ne touche le déchargement de fin de mois');
		$this->assertEquals(3, count($left['stows']), 'il regarnit les trois premières ventes');
		$this->assertEquals([TRUE, TRUE, TRUE], array_map(fn($stow, $sale) => $stow >= $sale, $left['stows'], array_slice($left['lefts'], 0, 3)), 'chaque pose suit le départ de l\'acheteur des trois premières, la dernière se laisse');

	}

	/**
	 * Le second vendeur ne porte jamais plus de `HAND_PILE` caisses, que sa pile ne montre pas au-delà, même si le marché
	 * comptait plus d'acheteurs que `CUSTOMERS` : sur un mois à cinq ventes serrées en fin de mois, où une seule sortie les
	 * prendrait toutes, il en laisse plutôt une.
	 */
	public function testSecondSellerNeverCarriesMoreThanAPile(): void {

		$carried = $this->runRestock('
			emit({ ...restocked([], [[10, 12], [11, 13], [12, 14], [13, 15], [14, 16]]), pile: TownPeople.HAND_PILE });
		');

		$this->assertTrue($carried['held'] <= $carried['pile'], 'sur cinq ventes dans le mois, il porte au plus '.$carried['pile'].' caisses ('.$carried['held'].' portées)');
		$this->assertEquals(4, count($carried['stows']), 'il en regarnit quatre et laisse la cinquième');

	}

	/**
	 * L'acheteur qui emporte sa cagette se retourne sans coup de fouet : de la remise jusqu'à ce qu'il la lâche chez lui,
	 * elle ne dépasse 3 m/s en aucun point, lue tous les 0,05 s, son plus grand changement de cap dure au moins 0,6 s, et
	 * elle est masquée à la fin de la fenêtre où il l'emporte.
	 */
	public function testShoppersTurnWithoutWhipping(): void {

		$carried = $this->run('
			const round = value => Math.round(value * 1000) / 1000;
			const { people } = harvested();
			const crowd = mount(people);
			const step = .05;

			const carries = TownPeople.CUSTOMERS.flatMap(role => people[role].moves.filter(([, kind]) => kind === "receive").map(([handed]) => {

				const person = people[role];
				const [stowed] = person.moves.find(([start, kind]) => kind === "stow" && start > handed);
				const times = Array.from({ length: Math.floor((stowed + TownPeople.STOW + .2 - handed - TownPeople.TEND) / step) }, (_, index) => handed + TownPeople.TEND + .001 + index * step);

				// La cagette au monde, image par image, tant qu elle est dans ses mains
				const positions = times.map(time => {
					crowd.update(time);
					const { body, held: { crate } } = crowd.figures[role];
					body.root.updateMatrixWorld(true);
					return crate.visible ? new THREE.Vector3().setFromMatrixPosition(crate.matrixWorld) : null;
				});
				const speeds = positions.slice(1).map((position, index) => (position === null || positions[index] === null) ? 0 : position.distanceTo(positions[index]) / step);

				// Les changements de cap : les suites d images où il tourne, et pour chacune son angle et sa durée
				const headings = times.map(time => TownPeople.placeAt(person, time).heading);
				const turns = [];
				let turn = null;
				headings.slice(1).forEach((heading, index) => {
					const delta = Math.abs(Math.atan2(Math.sin(heading - headings[index]), Math.cos(heading - headings[index])));
					if(delta > .005) {
						turn ??= { angle: 0, length: 0 };
						turn.angle += delta;
						turn.length += step;
					} else if(turn !== null) {
						turns.push(turn);
						turn = null;
					}
				});
				if(turn !== null) {
					turns.push(turn);
				}
				const widest = turns.reduce((most, candidate) => (candidate.angle > most.angle) ? candidate : most, { angle: 0, length: 0 });

				// À la fin de la fenêtre où il emporte sa cagette, elle n est plus ni dans ses mains ni posée à côté de lui
				const [, laden] = person.laden.find(([from]) => Math.abs(from - handed - TownPeople.TEND) < .001);
				crowd.update(laden + .001);
				const released = (crowd.figures[role].held.crate.visible === false);

				return { role, at: round(handed), speed: round(Math.max(...speeds)), angle: round(widest.angle), length: round(widest.length), released };

			}));

			emit({ carries });
		');

		$this->assertTrue(count($carried['carries']) > 0, 'des acheteurs emportent une cagette dans l\'exercice de la fixture');

		foreach($carried['carries'] as ['role' => $role, 'at' => $at, 'speed' => $speed, 'angle' => $angle, 'length' => $length, 'released' => $released]) {
			$who = $role.' à '.$at.' s';
			$this->assertTrue($speed <= 3, $who.' : sa cagette ne dépasse pas 3 m/s ('.$speed.' m/s)');
			$this->assertTrue($length >= .6, $who.' : son plus grand changement de cap, '.$angle.' rad, dure au moins 0,6 s ('.$length.' s)');
			$this->assertTrue($released, $who.' : sa cagette est rangée à la fin de la fenêtre où il l\'emporte');
		}

	}

	/**
	 * Aucun acheteur ne reste figé plus de 2 s, au temps de la scène : à son poste, il parle avec son voisin de queue ou
	 * regarde le comptoir en se balançant, au comptoir il montre une cagette, se penche, reçoit et paie, et entre deux il
	 * marche. Les gestes de l'attente sur l'horloge de la page (`updateIdle()`) n'y comptent pas : ils se jouent aussi scène
	 * en pause, et ne disent pas que l'acheteur fait quelque chose.
	 */
	public function testShoppersNeverStandStill(): void {

		$still = $this->run('
			const { people } = harvested();
			const crowd = mount(people);
			const step = .1;
			const length = 3 * TownScene.MONTH;

			// Ce que le corps montre : ses angles, sa place et son cap, au millième
			const shownOf = role => {
				const { body } = crowd.figures[role];
				return [...TownPeople.getJoints(body).map(([object, axis]) => object[axis]), body.root.position.x, body.root.position.y, body.root.position.z, body.root.rotation.y].map(value => Math.round(value * 1000)).join(" ");
			};

			const longest = Object.fromEntries(TownPeople.CUSTOMERS.map(role => [role, 0]));
			const since = Object.fromEntries(TownPeople.CUSTOMERS.map(role => [role, 0]));
			const last = {};

			for(let index = 0; index * step <= length; index++) {
				const time = index * step;
				crowd.update(time);
				for(const role of TownPeople.CUSTOMERS) {
					const shown = shownOf(role);
					if(shown !== last[role]) {
						since[role] = time;
						last[role] = shown;
					}
					longest[role] = Math.max(longest[role], time - since[role]);
				}
			}

			emit(Object.fromEntries(Object.entries(longest).map(([role, value]) => [role, Math.round(value * 10) / 10])));
		');

		foreach($still as $role => $longest) {
			$this->assertTrue($longest <= 2, $role.' ne reste pas figé plus de 2 s ('.$longest.' s au plus long)');
		}

	}

	/**
	 * Deux voisins de queue (`CHATS`) tous deux à leur poste depuis plus de `TURN` se font face, et se parlent chacun son
	 * tour : quand l'un parle, l'autre écoute, et chacun parle à son tour sur l'exercice. Au comptoir, au milieu de son
	 * choix, l'acheteur montre une cagette.
	 */
	public function testShoppersTalkInTurnsAndPoint(): void {

		$talk = $this->run('
			const { people } = harvested();
			const crowd = mount(people);
			const step = .1;
			const length = 3 * TownScene.MONTH;
			const pairs = [["customerFirst", "customerThird"], ["customerSecond", "customerFourth"]];

			const isSettled = (role, time) => {
				const person = people[role];
				const placed = TownPeople.placeAt(person, time);
				const back = Math.max(-Infinity, ...person.outings.map(([, end]) => end).filter(end => end <= time));
				const leave = Math.min(Infinity, ...person.outings.map(([start]) => start).filter(start => start > time));
				return placed.x === person.at[0] && placed.z === person.at[1] && time - back > TownPeople.TURN && leave - time > TownPeople.TURN && person.outings.every(([start, end]) => time < start || time >= end);
			};

			const result = Object.fromEntries(pairs.map(([one, two]) => [one +"-"+ two, { instants: 0, astray: 0, both: 0, spoke: { [one]: 0, [two]: 0 } }]));

			for(let index = 0; index * step <= length; index++) {
				const time = index * step;
				crowd.update(time);
				for(const [one, two] of pairs) {
					// Tous deux posés depuis plus de TURN, et tournés l un vers l autre depuis aussi longtemps
					const since = Math.max(-Infinity, ...[...people[one].outings, ...people[two].outings].map(([, back]) => back).filter(back => back <= time));
					if(isSettled(one, time) === false || isSettled(two, time) === false || time - since <= TownPeople.TURN) {
						continue;
					}
					const entry = result[one +"-"+ two];
					entry.instants++;
					for(const [role, other] of [[one, two], [two, one]]) {
						const toward = TownPeople.getHeading(people[role].at, people[other].at);
						const shown = crowd.figures[role].body.root.rotation.y;
						if(Math.abs(Math.atan2(Math.sin(shown - toward), Math.cos(shown - toward))) > .01) {
							entry.astray++;
						}
					}
					const [chatOne, chatTwo] = [one, two].map(role => crowd.getChat(role, time));
					if(chatOne.talk > 0 && chatTwo.talk > 0) {
						entry.both++;
					}
					if(chatOne.talk > 0 && chatTwo.listen > 0) {
						entry.spoke[one]++;
					}
					if(chatTwo.talk > 0 && chatOne.listen > 0) {
						entry.spoke[two]++;
					}
				}
			}

			// Au milieu de chaque choix, le geste qui montre une cagette
			const points = TownPeople.CUSTOMERS.flatMap(role => people[role].moves.filter(([, kind]) => kind === "choose").map(([start, , length]) => TownPeople.getManner(people[role], start + length / 2, { pose: "stand", carry: false }).point));

			emit({ pairs: result, points });
		');

		foreach($talk['pairs'] as $pair => ['instants' => $instants, 'astray' => $astray, 'both' => $both, 'spoke' => $spoke]) {
			$this->assertTrue($instants > 0, $pair.' se retrouvent ensemble à leur poste dans la fixture');
			$this->assertEquals(0, $astray, $pair.' se font face, chacun tourné vers l\'autre');
			$this->assertEquals(0, $both, $pair.' ne parlent jamais ensemble');
			foreach($spoke as $role => $count) {
				$this->assertTrue($count > 0, $role.' parle à son tour pendant que l\'autre écoute ('.$pair.')');
			}
		}

		$this->assertTrue(count($talk['points']) > 0, 'des acheteurs choisissent dans la fixture');
		$this->assertEquals([], array_values(array_filter($talk['points'], fn($point) => $point <= .5)), 'au milieu de son choix, chaque acheteur montre une cagette');

	}

	/**
	 * Celui qui charge (`TownPeople.LOADER`) n'existe qu'avec un plan. Il porte le tas du hangar jusqu'aux portes arrière de
	 * la camionnette, à la main, une caisse par aller quand le temps à quai le permet, par piles de `HAND_PILE` au plus
	 * sinon, puis rentre à pied à son poste : il ne monte jamais à bord. Chaque caisse du chargement part du tas, et les
	 * portes ne se referment qu'une fois qu'il en est revenu, au moins `DOCK_MARGIN` seconde avant que la camionnette
	 * reparte. Il est rentré avant qu'elle reparte.
	 */
	public function testLoaderCarriesTheLoad(): void {

		$loader = $this->run('
			const { vehicles, people } = harvested();
			const loader = people.loader;
			const open = TownVehicles.OPEN * TownScene.MONTH;
			const docked = 100;
			const leaves = docked + (TownVehicles.RUNS[1][1][0] - TownVehicles.RUNS[1][0][1]) * TownScene.MONTH;
			const round = value => Math.round(value * 100) / 100;
			const isAt = (step, [x, z]) => round(step.x) === round(x) && round(step.z) === round(z);

			const read = crates => {
				const loading = TownPeople.getLoading(docked, crates, open);
				const person = { ...loader, away: [] };
				TownPeople.load(person, { openings: [[docked, loading.end]], crates: [crates], open });
				const last = loading.trips.at(-1);
				return {
					taken: loading.taken.reduce((sum, [, count]) => sum + count, 0),
					hands: loading.held.filter(([, hands]) => hands > 0).map(([, hands]) => hands),
					from: [loading.trips[0].path.at(0)].every(([x, z]) => isAt({ x, z }, loader.at)),
					home: isAt(TownPeople.placeAt(person, last.start + last.duration), loader.at) && TownPeople.placeAt(person, last.start + last.duration).pose === "stand",
					free: TownPeople.getHeld(person, loading.end).hands,
					margin: round(leaves - TownPeople.DOCK_MARGIN - loading.end),
					back: round(leaves - loading.back),
					away: person.away.map(span => span.map(round)),
					behind: round(Math.hypot(...[0, 1].map(axis => TownPeople.placeAt(person, docked)[(axis === 0) ? "x" : "z"] - TownPeople.DOCK.drop[axis])))
				};
			};

			emit({
				exists: Object.hasOwn(harvested(false).people, "loader"),
				one: read(1),
				two: read(2),
				five: read(5),
				eight: read(8),
				most: Math.max(...vehicles.van.crates)
			});
		');

		$this->assertFalse($loader['exists'], 'sans plan, pas de chargeur');

		foreach(['one' => 1, 'two' => 2, 'five' => 5, 'eight' => 8] as $key => $crates) {
			$this->assertEquals($crates, $loader[$key]['taken'], $crates.' caisses : chacune part du tas');
			$this->assertTrue($loader[$key]['from'], $crates.' caisses : il part de son poste');
			$this->assertTrue($loader[$key]['home'], $crates.' caisses : la dernière pile posée, il rentre à pied à son poste et s\'y tient debout');
			$this->assertEquals(0, $loader[$key]['free'], $crates.' caisses : portes refermées, les mains vides');
			$this->assertTrue($loader[$key]['margin'] >= 0, $crates.' caisses : les portes arrière sont refermées '.$loader[$key]['margin'].' s plus tôt que la seconde qui précède le départ de la camionnette');
			$this->assertTrue($loader[$key]['back'] > 0, $crates.' caisses : il est rentré '.$loader[$key]['back'].' s avant que la camionnette reparte');
			$this->assertEquals(1, count($loader[$key]['away']), $crates.' caisses : sa brouette reste à son poste le temps d\'un chargement, pas au-delà');
			$this->assertTrue($loader[$key]['behind'] > 3, $crates.' caisses : à l\'arrêt de la camionnette, il est encore à plus de 3 m de là où il pose, hors de la distance d\'arrêt de sa marche arrière ('.$loader[$key]['behind'].' m)');
		}

		$this->assertEquals([1], $loader['one']['hands'], 'une caisse, un aller');
		$this->assertEquals([1, 1], $loader['two']['hands'], 'deux caisses, une par aller, le temps à quai le permet');
		$this->assertEquals([3, 2], $loader['five']['hands'], 'cinq caisses, les plus petites piles qui tiennent à quai');
		$this->assertEquals([4, 4], $loader['eight']['hands'], 'huit caisses, deux piles de quatre à la main');
		$this->assertTrue($loader['most'] <= 8, 'un chargement ne porte pas plus de huit caisses, ce que la main porte avant le départ (TownPeople.HAND_MOST)');

	}

	/**
	 * Les quatre pousseurs (`TownPeople.PUSHERS`) bouclent pendant les semaines de récolte (`TownPeople.loop()`) : de leur
	 * poste à la planche de la semaine où ils y arrivent, par leur file de la route du champ puis l'allée, et retour. Celui
	 * dont le chemin est tenu attend à son poste : deux pousseurs ne s'approchent jamais à moins de `PUSHERS_APART`. Ils
	 * changent de chemin quand la semaine change de planche, et chaque retour les rend à leur poste, tournés comme avant de
	 * partir. Aucun ne repart avant d'être rentré et d'avoir soufflé, et aucun ne part après les semaines de récolte. Sans
	 * plan, ou quand le mouvement est réduit, aucun n'existe.
	 */
	public function testPushersLoopToTheBedOfTheWeek(): void {

		$pushers = $this->run('
			const { harvest, people } = harvested();
			const round = value => Math.round(value * 100) / 100;
			const pushers = TownPeople.PUSHERS.map(role => people[role]);
			const last = harvest.weeks.at(-1).end;

			// Les deux pousseurs les plus proches, image après image, sur tout l exercice
			let apart = Infinity;
			for(let time = 0; time < 8 * TownScene.MONTH; time += .05) {
				const steps = pushers.map(person => TownPeople.getStep(person, time));
				steps.forEach((one, index) => steps.slice(index + 1).forEach(other => apart = Math.min(apart, Math.hypot(one.x - other.x, one.z - other.z))));
			}

			emit({
				apart,
				// Les planches où vont les allers, dans l ordre des semaines, et le bout de leur chemin
				beds: [...new Set(pushers.flatMap(person => person.trips.filter(trip => trip.to > 0).map(trip => String(trip.bed))))],
				ends: [...new Set(pushers.flatMap(person => person.trips.filter(trip => trip.to > 0).map(trip => String(trip.path.at(trip.path.length).slice(0, 2).map(Math.round)))))],
				// Rentré d un aller sur un autre chemin que le premier, chacun se tient à son poste, tourné comme au repos
				home: pushers.every(person => person.trips.filter(trip => trip.to === 0).every(trip => {
					const step = TownPeople.getStep(person, trip.start + trip.duration + TownPeople.LOAD / 2);
					return round(step.x) === round(person.at[0]) && round(step.z) === round(person.at[1]) && round(step.heading) === round(TownPeople.getHeading(person.at, person.facing));
				})),
				paths: pushers.map(person => new Set(person.trips.map(trip => trip.path)).size - new Set(person.trips.filter(trip => trip.to > 0).map(trip => String(trip.bed))).size),
				after: pushers.flatMap(person => person.trips.filter(trip => trip.to > 0 && trip.start >= last)).length,
				sequential: pushers.every(person => person.trips.every((trip, index) => index === 0 || trip.start >= person.trips[index - 1].start + person.trips[index - 1].duration - 1e-9)),
				// Un aller va à la planche de la semaine où il arrive, s\'il y en a une à cet instant
				arrival: pushers.every(person => person.trips.filter(trip => trip.to > 0).every(trip => {
					const week = harvest.weeks.find(({ start, end }) => trip.start + trip.duration >= start && trip.start + trip.duration < end);
					return week === undefined || week.bed === trip.bed;
				})),
				// Le bourg s arrête au dernier soir : personne ne reste sur la route, sa brouette devant lui
				evening: pushers.every(person => {
					const { x, z } = TownPeople.getStep(person, 8 * TownScene.MONTH);
					return round(x) === round(person.at[0]) && round(z) === round(person.at[1]);
				}),
				// Le 31 décembre reste à l écran : tous tournés comme au repos, y compris qui rentre au dernier moment
				settled: pushers.every(person => round(TownPeople.placeAt(person, 8 * TownScene.MONTH).heading) === round(TownPeople.getHeading(person.at, person.facing))),
				rest: pushers.every(person => person.trips.every((trip, index) => trip.to === 0 || index === 0 || trip.start >= person.trips[index - 1].start + person.trips[index - 1].duration + TownPeople.LOAD + TownPeople.REST - 1e-9)),
				absent: [harvested(false).people, harvested(true, false).people].map(planned => TownPeople.PUSHERS.some(role => Object.hasOwn(planned, role)))
			});
		');

		$this->assertTrue($pushers['apart'] >= self::PUSHERS_APART, 'deux pousseurs ne s\'approchent jamais à moins de '.self::PUSHERS_APART.' m, et non '.round($pushers['apart'], 2).' m (TownPeople.loop())');
		$this->assertEquals(['-120,20', '-140,-12'], $pushers['beds'], 'chacun va à la planche de la semaine où il y arrive');
		$this->assertEquals(['-120,20', '-140,-12'], $pushers['ends'], 'jusqu\'au bout de l\'allée, à la hauteur de la planche');
		$this->assertEquals([0, 0, 0, 0], $pushers['paths'], 'chacun change de chemin avec la planche');
		$this->assertTrue($pushers['home'], 'chaque retour le rend à son poste, tourné comme au repos');
		$this->assertEquals(0, $pushers['after'], 'aucun ne part après les semaines de récolte');
		$this->assertTrue($pushers['sequential'], 'aucun ne repart avant d\'être rentré');
		$this->assertTrue($pushers['arrival'], 'la planche est celle de la semaine de l\'arrivée');
		$this->assertTrue($pushers['rest'], 'il souffle à son poste avant de repartir');
		$this->assertTrue($pushers['evening'], 'au dernier soir de l\'exercice, chacun est rentré à son poste');
		$this->assertTrue($pushers['settled'], 'au dernier soir de l\'exercice, chacun est tourné comme au repos');
		$this->assertEquals([FALSE, FALSE], $pushers['absent'], 'sans plan, ni mouvement, pas de pousseur');

	}

	/**
	 * Une brouette en marche laisse `PARKED_CLEAR` à celle d'un pousseur rentré, et deux qui bougent ne se touchent pas, retournements
	 * compris, sur des allées qui mènent devant les postes : deux au nord qui coupent leur rangée, une courte qui finit juste
	 * après elle, une à l'est de tous, une juste à l'est du premier, une sous le dernier, une au sud qui serpente devant le
	 * premier, une courte que le retour d'un arc ferait sortir de ce qui est réservé. Quatre autres ne laissent pas partir tout le
	 * monde : au bord de la rangée et finie dans la rangée, à deux endroits, seul le premier passe, et seul le deuxième sur celle qui lui
	 * fait faire un demi-tour serré devant le poste voisin. Hors de ces quatre, chacun fait au moins un aller complet, un demi-tour ne fait jamais moins de `CUT_LEAST` secondes
	 * d'aller, et chacun a fini de se retourner au dernier soir.
	 */
	public function testPushersLeaveThePostsClear(): void {

		$cases = $this->run('
			const end = 240;
			const alleys = {
				north: [[-96, 3.2], [-95.1, -2], [-95.2, -8], [-96.1, -14], [-96.6, -40]],
				east: [[-77.4, 4], [-77.3, 10]],
				between: [[-100.8, 3.1], [-100.8, 28]],
				edge: [[-103, 3.2], [-102.7, -2], [-102.7, -8], [-103, -14], [-103, -40]],
				short: [[-96, 3.2], [-95.1, -2], [-95.2, -8]],
				under: [[-92.5, 3.2], [-92.5, 10], [-92.5, 28]],
				rim: [[-104.5, 3.2], [-104.2, -2], [-104.2, -8], [-104.5, -14], [-104.5, -40]],
				south: [[-103, 3.1], [-103.67, 10], [-104.4, 16], [-104.17, 22], [-103.44, 28], [-102.52, 34]],
				hairpin: [[-99.5, 3.13], [-100.35, -2], [-100.84, -8], [-100.3, -14], [-99.42, -20], [-98.57, -26]],
				row: [[-107, 3.1], [-107.15, -2]],
				back: [[-90, 3.8], [-90.67, -2], [-91.4, -8]],
				turned: [[-105, 3.1], [-104.14, -2]]
			};
			const result = {};

			for(const [name, alley] of Object.entries(alleys)) {

				const week = { start: 0, end, bed: alley.at(-1), alley };
				const hauls = TownPeople.loop([week], end);
				const people = TownPeople.PUSHERS.map((role, index) => {
					const { at, facing } = TownPeople.POSTS[role];
					const person = Object.assign(TownPeople.getPerson("paysan-a", at, facing, true), { trips: hauls[index].map(trip => ({ wait: 0, ...trip })), stray: TownPeople.GESTURES[role].stray ?? Infinity });

					// Comme `plan()` : ce sont ses traites qui se jugent, et un arc sur un retour sortirait de ce que `loop()` a réservé
					TownPeople.prepareTrips(person);

					return person;
				});

				// Du pousseur au bout de sa brouette, dans le sens où il regarde
				const tips = (step, reach) => [step.x, step.z, step.x + Math.sin(step.heading) * reach, step.z + Math.cos(step.heading) * reach];
				const gap = ([ax, az, bx, bz], [cx, cz, dx, dz]) => {
					let closest = Infinity;
					for(let share = 0; share <= 1; share += .1) {
						const [x, z] = [ax + (bx - ax) * share, az + (bz - az) * share];
						for(let other = 0; other <= 1; other += .1) {
							closest = Math.min(closest, Math.hypot(x - cx - (dx - cx) * other, z - cz - (dz - cz) * other));
						}
					}
					return closest;
				};

				// `placeAt()` et non `getStep()` : lui seul tient le retournement, là où la brouette balaie le plus large
				const isHome = (place, person) => place.x === person.at[0] && place.z === person.at[1];
				const isSettled = (place, person, time) => isHome(place, person) && isHome(TownPeople.placeAt(person, time - TownPeople.TURN), person);

				let least = Infinity;
				let moving = Infinity;

				for(let time = 0; time < end; time += .05) {

					const places = people.map(person => TownPeople.placeAt(person, time));

					places.forEach((place, index) => {
						places.slice(index + 1).forEach((other, shift) => {

							const otherPerson = people[index + 1 + shift];
							const [isRested, isOtherRested] = [isSettled(place, people[index], time), isSettled(other, otherPerson, time)];

							if(isRested && isOtherRested) {
								return;
							}

							const between = gap(tips(place, TownPeople.BARROW_AHEAD), tips(other, TownPeople.BARROW_AHEAD));

							// Celui qui se retourne à son poste, à côté d un voisin rangé, y repasse à chaque retour : ce geste ne dépend pas des allées
							if(isRested === false && isOtherRested === false) {
								moving = Math.min(moving, between);
							} else if(isHome(isRested ? other : place, isRested ? otherPerson : people[index]) === false) {
								least = Math.min(least, between);
							}

						});
					});

				}

				const outward = hauls.map(trips => trips.filter(trip => trip.to > 0));
				const whole = outward.map(trips => trips.filter(trip => trip.to >= trip.path.length - 1e-6).length);

				result[name] = {
					least,
					moving: Math.min(moving, 99),
					clear: TownPeople.PARKED_CLEAR,
					whole,
					ends: outward.flat().filter(trip => trip.to >= trip.path.length - 1e-6).map(trip => Math.abs(trip.path.at(trip.path.length)[1] - alley.at(-1)[1])),
					cuts: outward.flat().filter(trip => trip.to < trip.path.length - 1e-6).map(trip => trip.duration),
					back: Math.max(...hauls.flat().map(trip => trip.start + trip.duration))
				};

			}

			const gates = {
				near: TownPeople.getGate(alleys.north),
				far: TownPeople.getGate([[-99, 3.2], [-100, -2], [-100, -8]]),
				south: TownPeople.getGate(alleys.under),
				row: TownPeople.getGate([[-94, 3.2], [-94.4, -2]])
			};

			emit({ ...result, gates, least: TownPeople.CUT_LEAST, barrow: TownPeople.BARROW_CLEAR, settle: TownPeople.SETTLE, end });
		');

		// Entre deux pas de traite, deux brouettes qui bougent se rapprochent sans que la réservation le voie : ces 10 cm valent pour ces allées. Sur une
		// allée du sud qui part à 25 cm d'un poste, x -96,5, un coup de fouet de 0,12 s passe sous eux (1,00 m), et x -92 aussi (1,16 m). Il reste : relevé le 2026-11-02 sur les 143 plans du parc qui ont une récolte, aucun n'y passe sous 1,5 m
		foreach(['north', 'east', 'between', 'edge', 'short', 'under', 'south', 'back', 'rim', 'hairpin', 'row', 'turned'] as $name) {

			$case = $cases[$name];

			$this->assertTrue($case['least'] >= $case['clear'] - .02, $name.' : une brouette en marche laisse '.$case['clear'].' m à un rentré, et non '.round($case['least'], 2).' m');

			$this->assertTrue($case['moving'] >= $cases['barrow'] - .1, $name.' : deux brouettes qui bougent gardent '.$cases['barrow'].' m, et non '.round($case['moving'], 2).' m');

			if(in_array($name, ['rim', 'hairpin', 'row', 'turned'])) {
				continue;
			}

			$this->assertEquals(0, count(array_filter($case['whole'], fn(int $trips) => $trips === 0)), $name.' : chacun fait un aller complet, et non '.json_encode($case['whole']));
			$this->assertEquals(0, count(array_filter($case['cuts'], fn(float|int $duration) => $duration < $cases['least'])), $name.' : un demi-tour fait au moins '.$cases['least'].' s d\'aller, et non '.json_encode($case['cuts']));
			$this->assertTrue($case['back'] <= $cases['end'] - $cases['settle'] + 1e-6, $name.' : chacun rentre assez tôt pour se retourner, et non à '.$case['back'].' s');
			$this->assertEquals(0, count(array_filter($case['ends'], fn(float|int $gap) => $gap > 1e-6)), $name.' : un aller complet va jusqu\'au bout de l\'allée, et non '.json_encode($case['ends']));

		}

		// Seul le premier passe au large de tous, et les autres restent rangés : aucun passage n'est à portée de ces allées
		$this->assertEquals([TRUE, FALSE, FALSE, FALSE], array_map(fn(int $trips) => $trips > 0, $cases['rim']['whole']), 'au bord de la rangée, seul le premier sort, et non '.json_encode($cases['rim']['whole']));
		$this->assertEquals([TRUE, FALSE, FALSE, FALSE], array_map(fn(int $trips) => $trips > 0, $cases['row']['whole']), 'dans la rangée, seul le premier sort, et non '.json_encode($cases['row']['whole']));
		$this->assertEquals([TRUE, FALSE, FALSE, FALSE], array_map(fn(int $trips) => $trips > 0, $cases['turned']['whole']), 'le premier se retourne au bout de cette allée par le chemin de son retour, sans passer sur un rentré, et non '.json_encode($cases['turned']['whole']));
		$this->assertEquals([FALSE, TRUE, FALSE, FALSE], array_map(fn(int $trips) => $trips > 0, $cases['hairpin']['whole']), 'seul le deuxième tient ce demi-tour serré, et non '.json_encode($cases['hairpin']['whole']));

		$this->assertEquals(-94.375, $cases['gates']['near'], 'une allée à moins d\'une demi-largeur d\'un passage le prend');
		$this->assertEquals(NULL, $cases['gates']['far'], 'un passage hors de la largeur de l\'allée ne se prend pas : le chemin quitterait sa terre');
		$this->assertEquals(NULL, $cases['gates']['south'], 'une allée au sud ne passe pas la rangée');
		$this->assertEquals(NULL, $cases['gates']['row'], 'une allée qui finit dans la rangée n\'a rien à rejoindre derrière elle');

	}

	/**
	 * Une allée à l'est du champ suit la descente que la camionnette prend lancée : à ses heures, le pousseur est à son poste ou ailleurs,
	 * et jamais sur son passage, au bout de sa traite ni sur le chemin de son retour. Il garde ses allers : elle ne passe que deux fois par chargement.
	 */
	public function testPushersWaitForTheVan(): void {

		$cases = $this->run('
			const end = 240;
			const alley = [[-77.4, 4], [-77.3, 10], [-77.4, 16], [-77.2, 22], [-77.3, 28]];
			const week = { start: 0, end, bed: alley.at(-1), alley };
			const late = { ...week, start: 50 };
			const turning = [[-71, 4], [-71, 12], [-71, 20], [-71, 30], [-71, 38]];
			const atTheBed = { start: 0, end, bed: turning.at(-1), alley: turning };
			const { points, radius, cusps, stops } = TownVehicles.ROUTES.van;
			const path = TownMotion.getPath(points, radius, cusps);
			const van = { path, ...TownVehicles.getCycle(path, stops, 12, 20, { getTake: () => 9 }) };

			const getSegmentGap = ([ax, az, bx, bz], [cx, cz, dx, dz]) => {
				let closest = Infinity;
				for(let share = 0; share <= 1; share += .1) {
					const [x, z] = [ax + (bx - ax) * share, az + (bz - az) * share];
					for(let other = 0; other <= 1; other += .1) {
						closest = Math.min(closest, Math.hypot(x - cx - (dx - cx) * other, z - cz - (dz - cz) * other));
					}
				}
				return closest;
			};

			const measure = hauls => {

				const people = TownPeople.PUSHERS.map((role, index) => {
					const { at, facing } = TownPeople.POSTS[role];
					const person = Object.assign(TownPeople.getPerson("paysan-a", at, facing, true), { trips: hauls[index].map(trip => ({ wait: 0, ...trip })), stray: TownPeople.GESTURES[role].stray ?? Infinity });
					TownPeople.prepareTrips(person);
					return person;
				});

				let nearest = Infinity;

				for(let time = 0; time < end; time += .05) {

					// `getVanLines()` ne porte que ses traites
					if(van.trips.some(trip => time >= trip.start && time <= trip.start + trip.duration) === false) {
						continue;
					}

					const [[x, z, yaw]] = TownVehicles.placeAt(van, time);
					const [alongX, alongZ] = [Math.cos(yaw) * TownPeople.VAN_REACH, -Math.sin(yaw) * TownPeople.VAN_REACH];
					const body = [x - alongX, z - alongZ, x + alongX, z + alongZ];

					for(const person of people) {

						const place = TownPeople.placeAt(person, time);

						if(Math.hypot(place.x - x, place.z - z) < 12) {
							nearest = Math.min(nearest, getSegmentGap(body, [place.x, place.z, place.x + Math.sin(place.heading) * TownPeople.BARROW_AHEAD, place.z + Math.cos(place.heading) * TownPeople.BARROW_AHEAD]));
						}

					}

				}

				return { nearest, whole: hauls.map(trips => trips.filter(trip => trip.to >= trip.path.length - 1e-6).length) };

			};

			// `plan()` lui donne celle de ses véhicules
			const getVanLines = TownPeople.getVanLines;
			let planned = null;
			TownPeople.getVanLines = (...args) => {
				[planned] = args;
				return getVanLines(...args);
			};
			const { vehicles } = harvested(true);
			TownPeople.getVanLines = getVanLines;

			emit({ runs: van.trips.length, deaf: measure(TownPeople.loop([week], end)), heard: measure(TownPeople.loop([week], end, van)), late: measure(TownPeople.loop([late], end, van)), lateDeaf: measure(TownPeople.loop([late], end)), turnDeaf: measure(TownPeople.loop([atTheBed], end)), turn: measure(TownPeople.loop([atTheBed], end, van)), halfBody: 1.25, hearsPlan: planned !== null && planned === vehicles[TownVehicles.VAN] });
		');

		$this->assertTrue($cases['runs'] > 0, 'la camionnette roule');
		$this->assertTrue($cases['deaf']['nearest'] !== NULL and $cases['deaf']['nearest'] < $cases['halfBody'], 'le cas existe : sans ses heures, un pousseur est sur son passage, à '.round((float)$cases['deaf']['nearest'], 2).' m de son axe');
		$this->assertTrue($cases['lateDeaf']['nearest'] !== NULL and $cases['lateDeaf']['nearest'] < $cases['halfBody'], 'le cas existe aussi pour une récolte qui ne commence pas à 0, à '.round((float)$cases['lateDeaf']['nearest'], 2).' m');
		$this->assertTrue($cases['late']['nearest'] >= 1.9, 'une récolte qui ne commence pas à 0 lit la camionnette au bon instant, et non à '.round((float)$cases['late']['nearest'], 2).' m');
		$this->assertTrue($cases['turnDeaf']['nearest'] !== NULL and $cases['turnDeaf']['nearest'] < $cases['halfBody'], 'le cas existe : sans ses heures, le bout de l\'allée est sur son passage, à '.round((float)$cases['turnDeaf']['nearest'], 2).' m');
		$this->assertTrue($cases['turn']['nearest'] >= $cases['halfBody'], 'qui se retourne au bout de son allée reste hors de sa caisse, et non à '.round((float)$cases['turn']['nearest'], 2).' m');
		$this->assertTrue($cases['heard']['nearest'] >= 1.9, 'une brouette garde 1,9 m de l\'axe de la camionnette, la moitié de sa caisse et la sienne, et non '.round($cases['heard']['nearest'], 2).' m');
		$this->assertEquals(0, count(array_filter($cases['heard']['whole'], fn(int $trips) => $trips === 0)), 'chacun fait encore un aller complet, et non '.json_encode($cases['heard']['whole']));
		$this->assertTrue($cases['hearsPlan'], 'plan() donne à loop() la camionnette de ses véhicules');

	}

	/**
	 * Pour tenir au chargement, `loop()` saute les pas où deux traites, ou une traite et un poste, sont trop loin pour se toucher.
	 * Ces sauts n'ôtent rien : à une allure infinie et sans distance au-delà de laquelle rien ne se touche, il n'en reste aucun, et l'horaire est le même, à la milliseconde, sur des plans
	 * tirés autour des postes et jusqu'au dernier soir. `SWEEP_MOST` reste au-dessus de l'allure la plus vive de `TownMotion.ease()`.
	 */
	public function testPushersSkipOnlyWhatCannotTouch(): void {

		$skips = $this->run('
			let seed = 12345;
			const random = () => (seed = (seed * 1664525 + 1013904223) % 4294967296) / 4294967296;

			const getAlley = () => {

				const isNorth = random() < .6;
				const x = -112 + random() * 34;
				const depth = [7, 11, 14, 20, 30, 45, 70, 110][Math.floor(random() * 8)];
				const count = 2 + Math.floor(random() * 4);
				const points = [[x, isNorth ? 3.1 : -9.5]];

				for(let index = 1; index <= count; index++) {
					points.push([points.at(-1)[0] + (random() - .5) * (random() < .3 ? 4 : 1.2), isNorth ? 3 + depth * index / count : -9.5 - depth * index / count]);
				}

				return points;

			};

			const getPlan = () => {

				const alleys = Array.from({ length: 1 + Math.floor(random() * 3) }, getAlley);
				const end = (random() < .5) ? 240 : 220;
				const weeks = [];

				for(let time = 0; time < end; time += 3 + random() * 6) {
					const alley = alleys[Math.floor(random() * alleys.length)];
					weeks.push({ start: time, end: Math.min(end, time + 9), bed: alley.at(-1), alley });
				}

				return { weeks, end };

			};

			const getHours = ({ weeks, end }) => JSON.stringify(TownPeople.loop(weeks, end).map(trips => trips.map(({ start, duration, to, bed }) => [start, duration, to, bed])));

			const plans = Array.from({ length: 16 }, getPlan);
			const skipped = plans.map(getHours);
			const { SWEEP_MOST: most, SWEEP_FAR: far, PARKED_REACH: reach } = TownPeople;

			Object.assign(TownPeople, { SWEEP_MOST: Infinity, SWEEP_FAR: Infinity, PARKED_REACH: Infinity });

			const walked = plans.map(getHours);

			Object.assign(TownPeople, { SWEEP_MOST: most, SWEEP_FAR: far, PARKED_REACH: reach });

			emit({
				different: plans.filter((plan, index) => skipped[index] !== walked[index]).length,
				trips: skipped.reduce((sum, hours) => sum + JSON.parse(hours).flat().length, 0),
				peak: Math.max(...Array.from({ length: 1000 }, (_, index) => (TownMotion.ease((index + 1) / 1000, TownMotion.RAMP) - TownMotion.ease(index / 1000, TownMotion.RAMP)) * 1000)),
				most
			});
		');

		$this->assertEquals(0, $skips['different'], 'un saut ne change aucun horaire');
		$this->assertTrue($skips['trips'] > 16, 'ces plans font marcher les pousseurs, et non '.$skips['trips'].' traites');
		$this->assertTrue($skips['peak'] <= $skips['most'], 'l\'allure la plus vive, '.$skips['peak'].', ne dépasse pas SWEEP_MOST');

	}

	/**
	 * Sans plan, les quatre équipiers du champ dessiné font le tour de la maquette (PER-41), en boucle, chacun décalé du
	 * sien : accroupis 2,4 s, l'aller avec la caisse au pas de tous, la pose en 0,5 s, le retour au même pas, l'attente en
	 * 0,4 s. Un tour qui commence hors des mois de récolte du champ dessiné se fait debout et les mains vides, sans pose.
	 * Avec un plan, ou sans les mois du champ dessiné, ils n'existent pas.
	 */
	public function testPickersLapTheDrawnField(): void {

		$pickers = $this->run('
			const round = value => Math.round(value * 1000) / 1000;
			const picking = [false, true, true, true, true, true, true, false, false, false];
			const { vehicles, harvest } = harvested(false);
			const field = new TownHarvest([], harvest.sales, TownScene.MONTH, null, picking);
			field.plan(vehicles.van, anchors);
			const people = TownPeople.plan(vehicles, anchors, picking.length, TownScene.MONTH, true, undefined, field);
			const first = people.pickerFirst;
			const roles = Object.keys(TownPeople.GESTURES).filter(role => TownPeople.GESTURES[role].picks !== undefined);
			const at = time => TownPeople.getStep(first, time);

			// Le plus court écart des trajets des équipiers aux postes et aux trajets des autres rôles, et à l axe de chaque
			// véhicule, son trajet entier, même quand sans plan il ne roule pas
			const samples = path => Array.from({ length: Math.floor(path.length / .25) + 1 }, (_, step) => path.at(step * .25));
			const walks = roles.flatMap(role => samples(people[role].path));
			const others = Object.keys(people).filter(role => roles.includes(role) === false).flatMap(role => (people[role].path === null) ? [people[role].at] : samples(people[role].path));
			const routes = Object.values(TownVehicles.ROUTES).flatMap(({ points, radius }) => samples(TownMotion.getPath(points, radius)));
			const apart = targets => walks.reduce((least, [x, z]) => targets.reduce((nearest, [otherX, otherZ]) => Math.min(nearest, Math.hypot(x - otherX, z - otherZ)), least), Infinity);

			emit({
				roles,
				planned: roles.map(role => Object.hasOwn(people, role)),
				// Avec un plan, l équipe de la saison est aux salaires à leur place (testPartyWithAPlanOnly())
				absent: [harvested(true).people, harvested(false).people].map(planned => roles.some(role => Object.hasOwn(planned, role) && planned[role].trips.length > 0)),
				still: roles.map(role => TownPeople.plan(vehicles, anchors, picking.length, TownScene.MONTH, false, undefined, field)[role].trips.length),
				offsets: roles.map(role => round(people[role].trips[0].start - TownPeople.PICK[0])),
				// Ce que le tour passe hors de la marche, et l allure de chacun, à l aller comme au retour
				lap: round(first.trips[2].start - first.trips[0].start - first.trips[0].duration - first.trips[1].duration),
				paces: roles.map(role => people[role].trips.slice(0, 2).map(trip => round(people[role].path.length / trip.duration))),
				put: round(first.trips[1].start - first.trips[0].start - first.trips[0].duration),
				crouched: [...new Set(first.crouches.map(([start]) => Math.floor(start / TownScene.MONTH)))],
				stows: [...new Set(first.moves.filter(([, kind]) => kind === "stow").map(([, , length]) => length))],
				bare: [...new Set(first.bare.map(([start]) => picking[Math.floor(start / TownScene.MONTH)]))],
				// Une pose à chaque tour qui commence un mois de récolte, aucune dans un tour sans récolte
				stowed: [first.moves.length === first.crouches.length, first.moves.every(([time]) => first.crouches.some(([start]) => time > start && time - start < first.trips[2].start - first.trips[0].start)), first.moves.some(([time]) => first.bare.some(([start, end]) => time >= start && time < end))],
				// Pour chacun, chaque tour est de récolte ou nu, une caisse par mois de récolte où tombe l un de ses accroupis,
				// et aucune pose hors de ces mois, chaque pose datée par l accroupi de son tour
				crates: roles.map(role => {
					const { trips, crouches, moves, bare } = people[role];
					const month = time => Math.floor(time / TownScene.MONTH);
					const lap = trips[2].start - trips[0].start;
					const starts = trips.filter((_, index) => index % 2 === 0).map(trip => trip.start - TownPeople.PICK[0]);
					const crated = moves.map(([time]) => crouches.find(([start]) => time > start && time - start < lap)).map(crouch => (crouch === undefined) ? null : month(crouch[0]));
					const due = new Set(starts.filter(start => picking[month(start)]).map(month));
					return [crouches.length + bare.length === starts.length, crated.every(index => index !== null && picking[index]), [...due].every(index => crated.includes(index))];
				}),
				whole: first.bare.every(([start, end]) => round(end - start) === round(first.trips[2].start - first.trips[0].start)),
				// Le premier tour d un mois de récolte, accroupi puis à l aller
				picked: [first.crouches[0][0] + 1, first.trips.find(trip => trip.start > TownScene.MONTH && trip.to !== 0).start + 1].map(time => [at(time).pose, at(time).carry]),
				idle: (() => { const trip = first.trips.find(trip => trip.to !== 0); const later = first.trips.find(other => other.to !== 0 && other.start - TownPeople.PICK[0] > 7 * TownScene.MONTH); return [at(trip.start - 1).pose, at(later.start - 1).pose, at(later.start + 1).carry]; })(),
				// Les places et le trajet, comptés depuis le centre du champ dessiné et son entrée
				spots: roles.map(role => TownPeople.POSTS[role].at.map((value, axis) => round(value - TownField.PLACE[axis]))),
				edges: roles.map(role => TownPeople.GESTURES[role].via.map(point => point.map((value, axis) => round(value - TownField.PLACE[axis])))),
				people: apart(others),
				vehicles: apart(routes),
				year: TownField.getPicking(Array.from({ length: 12 }, (_, month) => "2026-" + String(month + 1).padStart(2, "0")))
			});
		');

		$this->assertEquals([TRUE, TRUE, TRUE, TRUE], $pickers['planned'], 'sans plan, les quatre sont là');
		$this->assertEquals([FALSE, FALSE], $pickers['absent'], 'avec un plan, ou sans les mois du champ dessiné, aucun ne cueille');
		$this->assertEquals([0, 0, 0, 0], $pickers['still'], 'mouvement réduit, aucun ne sort');
		$this->assertEquals([5.4, 3.2, 6.4, 3.3], $pickers['offsets'], 'les décalages de la maquette');
		$this->assertEquals(3.3, $pickers['lap'], 'hors de la marche, 2,4 s accroupi, 0,5 s à poser, 0,4 s à attendre, et le tour recommence aussitôt');
		$this->assertEquals(array_fill(0, 4, [2.17, 2.17]), $pickers['paces'], 'à l\'aller comme au retour, au pas de tous, 1,4 m/s à la taille des gens');
		$this->assertEquals(.5, $pickers['put'], 'la pose en 0,5 s');
		$this->assertEquals([.5], $pickers['stows'], 'il s\'accroupit à demi le temps de la pose');
		$this->assertEquals([1, 2, 3, 4, 5, 6], $pickers['crouched'], 'il ne cueille qu\'aux mois de récolte');
		$this->assertEquals([FALSE], $pickers['bare'], 'les tours qui commencent un mois sans récolte se font les mains vides');
		$this->assertEquals([TRUE, TRUE, FALSE], $pickers['stowed'], 'une pose par tour de récolte, dans ce tour, et aucune dans un tour sans récolte');
		$this->assertEquals(array_fill(0, 4, [TRUE, TRUE, TRUE]), $pickers['crates'], 'chaque tour est de récolte ou nu, chacun pose une caisse dans chaque mois de récolte où il s\'accroupit, et aucune un mois sans récolte');
		$this->assertTrue($pickers['whole'], 'un tour sans récolte est vide de bout en bout, sans couper à la fin du mois');
		$this->assertEquals([['crouch', FALSE], ['walk', TRUE]], $pickers['picked'], 'accroupi, puis la caisse à la main');
		$this->assertEquals(['stand', 'stand', FALSE], $pickers['idle'], 'hors récolte, debout et sans caisse');
		$this->assertEquals([[4, -6], [-3, 0], [6, 6], [-6, 3]], $pickers['spots'], 'aux places de la maquette, dans les passe-pieds');
		$this->assertEquals([[[5, -6], [7.5, 4]], [[4.5, 0], [7.05, 4.45]], [[6.5, 6], [6.15, 5.35]], [[5.5, 3], [6.6, 4.9]]], $pickers['edges'], 'par son passe-pied vers l\'est, puis en biais jusqu\'au coin sud-est des planches, à l\'ouest de ce que balaie le camion sur la place');
		$this->assertTrue($pickers['people'] > 10, 'à plus de 10 m de tout autre rôle ('.round($pickers['people'], 1).' m)');
		$this->assertTrue($pickers['vehicles'] > 5, 'à plus de 5 m de l\'axe de tout véhicule, dont la demi-largeur reste sous 3 m ('.round($pickers['vehicles'], 1).' m)');
		$this->assertEquals([FALSE, FALSE, FALSE, TRUE, TRUE, TRUE, TRUE, TRUE, TRUE, TRUE, TRUE, FALSE], $pickers['year'], 'le champ dessiné récolte d\'avril à novembre');

	}

	/**
	 * Les quatre équipiers ne se marchent pas dessus : ils arrivent au bout de leur biais à 50 cm l'un de l'autre et posent
	 * leur caisse à 60 cm de leur voisin, et leurs corps, placés comme `TownPeople.placeAt()` les place, ne se rapprochent
	 * jamais de moins de 45 cm au même instant, dans les mois de récolte comme dans les autres.
	 */
	public function testPickersKeepApart(): void {

		$apart = $this->run('
			const picking = [false, true, true, true, true, true, true, false];
			const { vehicles, harvest } = harvested(false);
			const field = new TownHarvest([], harvest.sales, TownScene.MONTH, null, picking);
			field.plan(vehicles.van, anchors);
			const people = TownPeople.plan(vehicles, anchors, 8, TownScene.MONTH, true, undefined, field);
			const roles = Object.keys(TownPeople.GESTURES).filter(role => TownPeople.GESTURES[role].picks !== undefined);
			const pairs = roles.flatMap((role, index) => roles.slice(index + 1).map(other => [role, other]));
			const least = points => Math.round(1000 * Math.min(...pairs.map(([role, other]) => Math.hypot(points[role][0] - points[other][0], points[role][1] - points[other][1])))) / 1000;

			let walking = Infinity;
			for(let time = 0; time < 8 * TownScene.MONTH; time += .05) {
				const bodies = Object.fromEntries(roles.map(role => { const { x, z } = TownPeople.placeAt(people[role], time); return [role, [x, z]]; }));
				walking = Math.min(walking, least(bodies));
			}

			emit({
				entrance: least(Object.fromEntries(roles.map(role => [role, TownPeople.GESTURES[role].via.at(-1)]))),
				drop: least(Object.fromEntries(roles.map(role => [role, people[role].path.at(people[role].path.length)]))),
				walking: Math.round(walking * 1000) / 1000
			});
		');

		$this->assertTrue($apart['entrance'] >= .5, 'au bout du biais, 50 cm au moins entre deux équipiers ('.$apart['entrance'].' m)');
		$this->assertTrue($apart['drop'] >= .6, 'à la pose, 60 cm au moins entre deux caisses ('.$apart['drop'].' m)');
		$this->assertTrue($apart['walking'] >= .45, 'au même instant, deux équipiers restent à 45 cm l\'un de l\'autre ('.$apart['walking'].' m)');

	}

	/**
	 * La fête des salaires tient au décor qui pose la table, avec un plan seulement (PER-09, 12, 13, 38, 40, 42), et l'équipe
	 * de la saison en prend les places dans l'ordre de `PARTY`, une par membre : les deux premiers au banc du fond, face à la
	 * table, les hanches à l'assise de ses places, le troisième au poste du barbecue, face à la cuve, le quatrième qui danse
	 * au sud de la table, puis le banc de devant et trois places debout. Chacun enchaîne ses tours aux durées de la maquette
	 * tout l'exercice, sans jamais marcher, et sous `prefers-reduced-motion` tient le premier. Sans plan, les quatre
	 * équipiers cueillent, et personne n'est à table.
	 */
	public function testPartyWithAPlanOnly(): void {

		$party = $this->run('
			const round = value => Math.round(value * 1000) / 1000;
			const roles = Object.keys(TownPeople.PARTY);
			const team = Array(roles.length).fill(null);
			const { people } = harvested(true, true, undefined, team);
			const still = harvested(true, false, undefined, team).people;
			const drawnPeople = { ...harvested(true, true, undefined, team).people, ...plan(true, undefined, drawn(), true, team) };
			const anchor = (slug, name) => {
				const [x, , z] = town.models[slug].anchors[name];
				const [spotX, spotZ, turn] = TownDecor.getSpot(TownDecor.SPOTS[slug], false);
				return [TownPeople.getPoint({ at: [spotX, spotZ], turn, scale: TownDecor.SPOTS[slug].scale }, [x, z]), turn];
			};
			const [tableX, tableZ, tableTurn] = TownDecor.getSpot(TownDecor.SPOTS["table-pique-nique"], false);
			const [, barbecueTurn] = anchor("barbecue", "poste");

			// Les hanches des attablés, au milieu d un tour assis : le dessous de leurs cuisses, au monde
			const crowd = mount(people);
			const seated = roles.filter(role => TownPeople.PARTY[role].role === "table").map(role => {
				crowd.update(1);
				const { body } = crowd.figures[role];
				body.root.updateMatrixWorld(true);
				let lowest = Infinity;
				body.legs.forEach(leg => leg.children.filter(child => child.isMesh).forEach(mesh => {
					const position = mesh.geometry.attributes.position;
					for(let i = 0; i < position.count; i++) {
						lowest = Math.min(lowest, new THREE.Vector3().fromBufferAttribute(position, i).applyMatrix4(mesh.matrixWorld).y);
					}
				}));
				return round(lowest);
			});

			emit({
				party: roles.map(role => Object.hasOwn(people, role) && people[role].trips.length === 0 && people[role].stops.length > 0),
				picking: ["pickerFirst", "pickerSecond", "pickerThird", "pickerFourth"].map(role => Object.hasOwn(people, role) === false && drawnPeople[role].stops.length === 0 && drawnPeople[role].trips.length > 0),
				drawnGuests: roles.filter(role => Object.hasOwn(plan(true, undefined, drawn(), true, team), role)),
				places: roles.map(role => [round(people[role].at[0]), round(people[role].at[1])]),
				expected: ["place3", "place4"].map(name => anchor("table-pique-nique", name)[0]).concat([anchor("barbecue", "poste")[0]]).concat(["place1", "place2"].map(name => anchor("table-pique-nique", name)[0])).map(([x, z]) => [round(x), round(z)]),
				headings: roles.map(role => round(people[role].stops[0][3])),
				turns: [tableTurn, tableTurn, barbecueTurn + Math.PI, tableTurn + .5, tableTurn + Math.PI, tableTurn + Math.PI, tableTurn, tableTurn - Math.PI / 2, tableTurn + Math.PI].map(round),
				// Les tours de chacun, durée et pose, sur les huit premiers
				cycles: roles.map(role => people[role].stops.slice(0, 8).map(([from, to, pose]) => [pose, round(to - from)])),
				// Les arrêts se suivent sans trou jusqu au bout de l exercice
				covered: roles.map(role => people[role].stops.every(([from], index) => index === 0 || from === people[role].stops[index - 1][1]) && people[role].stops.at(-1)[1] >= 8 * TownScene.MONTH),
				toward: ["guestThird", "guestSeventh"].map(role => round(TownPeople.getHeading(people[role].at, [tableX, tableZ]))),
				greet: ["guestThird", "guestSeventh"].map(role => round(people[role].stops[1][3])),
				poses: roles.map(role => [...new Set([0, 1, 3, 4.5, 6].map(time => TownPeople.placeAt(people[role], time).pose))]),
				still: roles.map(role => [still[role].stops.length, still[role].stops[0][2]]),
				seat: round(people.guestFirst.seat),
				seated,
				scale: TownPeople.SCALE
			});
		');

		$this->assertEquals(array_fill(0, 9, TRUE), $party['party'], 'avec un plan, les neuf convives font la fête, sans marcher');
		$this->assertEquals([TRUE, TRUE, TRUE, TRUE], $party['picking'], 'sans plan, les quatre équipiers cueillent, et avec un plan ils n\'y sont pas');
		$this->assertEquals([], $party['drawnGuests'], 'sans plan, aucun convive, même avec une équipe');
		$this->assertEquals($party['expected'], [$party['places'][0], $party['places'][1], $party['places'][2], $party['places'][4], $party['places'][5]], 'aux places des deux bancs et au poste du barbecue, lues sur leurs ancres');
		$this->assertEquals($party['turns'], $party['headings'], 'les attablés face à la table, celui qui grille face à la cuve, celui qui danse tourné de 0,5, les trois debout vers la table');
		$this->assertEquals([['table', 2.6], ['toast', 1.3], ['table', 1.9], ['toast', .9], ['table', 2.6], ['toast', 1.3], ['table', 1.9], ['toast', .9]], $party['cycles'][0], 'le premier attablé : assis 2,6 s, trinque 1,3 s, assis 1,9 s, trinque 0,9 s');
		$this->assertEquals(['table', 3.3], $party['cycles'][1][0], 'le second reste assis 0,7 s de plus à son premier tour');
		$this->assertEquals([['grill', 3.1], ['greet', 1.2], ['grill', 2.3], ['glee', .8]], array_slice($party['cycles'][2], 0, 4), 'à la grille 3,1 s, un salut de 1,2 s, la grille 2,3 s, la joie 0,8 s');
		$this->assertEquals([['dance', 2.8], ['stand', 1.1], ['glee', 1], ['dance', 1.6]], array_slice($party['cycles'][3], 0, 4), 'la danse 2,8 s, l\'attente 1,1 s, la joie 1 s, la danse 1,6 s');
		$this->assertEquals([['table', 4.2], ['table', 2.9]], [$party['cycles'][4][0], $party['cycles'][5][0]], 'au banc de devant, chacun reste assis plus longtemps à son premier tour, pas ensemble');
		$this->assertEquals([['stand', 2.9], ['greet', 1.2], ['stand', 2.1], ['glee', .7]], array_slice($party['cycles'][6], 0, 4), 'debout 2,9 s, un salut de 1,2 s, debout 2,1 s, la joie 0,7 s');
		$this->assertEquals($party['toward'], $party['greet'], 'qui grille et qui se tient debout saluent tournés vers la table');
		$this->assertEquals(array_fill(0, 9, TRUE), $party['covered'], 'les tours se suivent sans trou tout l\'exercice');
		$this->assertEquals([['table', 'toast'], ['table', 'toast'], ['grill'], ['dance', 'stand', 'glee']], array_slice($party['poses'], 0, 4), 'chacun prend la pose de son tour, à 0, 1, 3, 4,5 et 6 s');
		$this->assertEquals([[1, 'table'], [1, 'table'], [1, 'grill'], [1, 'dance'], [1, 'table'], [1, 'table'], [1, 'stand'], [1, 'stand'], [1, 'stand']], $party['still'], 'sous prefers-reduced-motion, chacun tient son premier tour');
		$this->assertEquals(.27, $party['seat'], 'l\'assise de la table, à 0,27 m de son modèle');
		$this->assertEquals(4, count($party['seated']), 'quatre attablés, deux par banc');

		foreach($party['seated'] as $lowest) {
			$this->assertTrue(abs($lowest - .27 * $party['scale']) < .01, 'les cuisses de l\'attablé posent sur l\'assise ('.$lowest.' m)');
		}

	}

	/**
	 * La table a autant de convives que l'équipe a de places, aucun sans plan, et l'ordre de `PARTY` : une équipe de quatre
	 * fait la fête de la maquette. Chacun prend une silhouette de `GUESTS`, et deux convives, comme qui grille quand la neige
	 * l'écarte de la cuve, se tiennent à plus d'une carrure l'un de l'autre et de tout autre rôle du bourg.
	 */
	public function testTeamTakesItsPlaces(): void {

		$places = $this->run('
			const round = value => Math.round(value * 100) / 100;
			const roles = Object.keys(TownPeople.PARTY);
			const guestsOf = people => Object.keys(people).filter(role => people[role].guest !== null);

			const nine = harvested(true, true, undefined, Array(9).fill(null)).people;
			const crowd = mount(nine);
			// Où chacun se tient, l été puis sous la neige, au milieu d un tour
			const where = date => {
				crowd.update(1, date);
				return Object.fromEntries(Object.entries(crowd.figures).map(([role, { body }]) => [role, [body.root.position.x, body.root.position.z]]));
			};
			const nearest = (spots, guests) => guests.reduce((least, role) => Object.keys(spots).filter(other => other !== role).reduce((near, other) => Math.min(near, Math.hypot(spots[role][0] - spots[other][0], spots[role][1] - spots[other][1])), least), Infinity);

			emit({
				counts: [0, 1, 4, 9].map(count => guestsOf(harvested(true, true, undefined, Array(count).fill(null)).people)),
				ranks: guestsOf(nine).map(role => nine[role].guest),
				drawn: [0, 4, 9].map(count => guestsOf(plan(true, undefined, drawn(), true, Array(count).fill(null))).length),
				slugs: guestsOf(nine).map(role => nine[role].slug),
				mounted: guestsOf(nine).every(role => Object.hasOwn(crowd.figures, role)),
				summer: round(nearest(where("2026-07-15"), guestsOf(nine))),
				winter: round(nearest(where("2026-01-15"), guestsOf(nine))),
				roles
			});
		');

		$this->assertEquals([[], array_slice($places['roles'], 0, 1), array_slice($places['roles'], 0, 4), $places['roles']], $places['counts'], 'aucun, un, quatre ou neuf convives, aux premières places de PARTY');
		$this->assertEquals(range(0, 8), $places['ranks'], 'chacun porte son rang dans l\'équipe');
		$this->assertEquals([0, 0, 0], $places['drawn'], 'sans plan, aucun convive');
		$this->assertEquals(['paysan-a', 'paysan-c', 'paysan-e', 'paysan-f', 'paysan-b', 'paysan-d', 'paysan-a', 'paysan-c', 'paysan-e'], $places['slugs'], 'les silhouettes de GUESTS, dans l\'ordre, reprises au-delà de six');
		$this->assertTrue($places['mounted'], 'chaque convive anonyme se monte');
		$this->assertTrue($places['summer'] > 1, 'l\'été, plus d\'une carrure entre un convive et tout autre corps du bourg ('.$places['summer'].' m)');
		$this->assertTrue($places['winter'] > 1, 'sous la neige aussi, qui grille compris ('.$places['winter'].' m)');

	}

	/**
	 * Un convive dont l'équipe a l'avatar s'attable après le montage, un par tâche, sur sa composition, et prend toutes les
	 * poses de la fête, le corps au-dessus du sol. Une scène fermée en route n'en attable plus. Un modèle téléversé qui ne se lit pas, ou qui se lit mais ne se monte pas, s'attable sous la
	 * composition de son auteur, sans rien faire tomber, et un convive sans avatar garde sa silhouette.
	 */
	public function testAvatarsSitAtTheTable(): void {

		$fiche = \user\UserAvatarLib::getFiche(new \user\UserAvatar([
			'source' => \user\UserAvatar::EDITOR,
			'composition' => \user\UserAvatarLib::getDefault()
		]));

		$avatars = $this->run('
			const round = value => Math.round(value * 100) / 100;
			const fiche = '.json_encode($fiche).';
			const roles = Object.keys(TownPeople.PARTY);
			const people = harvested(true, true, undefined, Array(9).fill(null)).people;
			// Le deuxième a un modèle téléversé illisible, le troisième un modèle lisible qui ne se monte pas, le dernier aucun avatar
			const uploads = { 1: { index: {}, buffer: new ArrayBuffer(4) }, 2: { index: { parts: [] }, buffer: new ArrayBuffer(4) } };
			const team = roles.map((role, index) => (index === 8) ? null : { fiche, upload: uploads[index] ?? null, model: null });

			const errors = [];
			const error = console.error;
			console.error = message => errors.push(String(message));
			const crowd = mount(people, { loaded: avatarLoaded, team, closed: false });

			// Au montage, seul le convive sans avatar est à table : les autres s attablent un par tâche
			const seated = [roles.filter(role => crowd.figures[role] !== undefined)];
			const tick = () => new Promise(resolve => setTimeout(resolve, 0));

			(async () => {

				await tick();
				seated.push(roles.filter(role => crowd.figures[role] !== undefined).length);

				for(let index = 0; index < roles.length; index++) {
					await tick();
				}

				seated.push(roles.filter(role => crowd.figures[role] !== undefined).length);
				console.error = error;

				// Une scène fermée pendant que l équipe s attable n en attable plus aucun
				const closed = mount(people, { loaded: avatarLoaded, team: team.map(member => (member === null) ? null : { ...member, model: null }), closed: false });
				await tick();
				closed.dispose();

				for(let index = 0; index < roles.length; index++) {
					await tick();
				}

				seated.push(roles.filter(role => closed.figures[role] !== undefined).length);

				// Chaque pose de la fête, sur chaque convive, au repos : le plus bas de son corps
				const grounds = Object.fromEntries(TownPeople.FEAST_POSES.map(pose => [pose, roles.slice(0, 8).map(role => {
					crowd.pose(crowd.figures[role], pose, 0, { phase: 0, time: 0, carry: null });
					return round(lowestOf(crowd, role));
				})]));

				emit({
					poses: TownPeople.FEAST_POSES,
					grounds,
					seated,
					uploaded: [team[1].model.uploaded ?? false, team[2].model.uploaded ?? false],
					errors: errors.length,
					anonymous: crowd.figures.guestNinth !== undefined
				});

			})();
		');

		$this->assertEquals([['guestNinth'], 2, 9, 2], $avatars['seated'], 'au montage, le seul convive sans avatar est à table ; un avatar s\'attable à chaque tâche, jusqu\'au dernier, et une scène fermée en route n\'en attable plus');
		$this->assertEquals(['table', 'toast', 'grill', 'greet', 'glee', 'dance', 'stand'], $avatars['poses'], 'les poses de la fête');
		$this->assertEquals(1, $avatars['errors'], 'le modèle qui ne se monte pas se dit une fois dans la console, l\'illisible n\'y arrive pas (`SceneLoader.mountUpload()`)');
		$this->assertEquals([FALSE, FALSE], $avatars['uploaded'], 'et leurs auteurs s\'attablent sous leur composition');
		$this->assertTrue($avatars['anonymous'], 'le convive sans avatar garde sa silhouette');

		foreach($avatars['grounds'] as $pose => $grounds) {
			foreach($grounds as $index => $ground) {
				$this->assertTrue($ground > -.05, 'en « '.$pose.' », l\'avatar '.$index.' ne passe pas sous le sol ('.$ground.' m)');
			}
		}

	}

	/**
	 * Les pousseurs prennent d'abord les membres que la table montre sur leur avatar, dans l'ordre de leurs places, et
	 * gardent leur silhouette au-delà, avec une équipe anonyme ou sans plan. Chacun reste à plus de 40 m de sa place à la
	 * fête et sur la photo, pendant tout l'exercice.
	 */
	public function testPushersAreTheTeamFirst(): void {

		$fiche = \user\UserAvatarLib::getFiche(new \user\UserAvatar([
			'source' => \user\UserAvatar::EDITOR,
			'composition' => \user\UserAvatarLib::getDefault()
		]));

		$pushers = $this->run('
			const member = '.json_encode(['fiche' => $fiche, 'upload' => NULL]).';
			const members = people => TownPeople.PUSHERS.map(role => people[role]?.member);

			// Les avatars passent avant les corps anonymes dans l équipe (`\map\SceneLib::getTeam()`)
			const three = harvested(true, true, undefined, [member, member, member, null, null, null]).people;
			const six = harvested(true, true, undefined, Array(6).fill(member)).people;

			// Au plus près, sur tout l exercice, de chaque pousseur à la place du convive de même rang, à la fête puis sur la photo
			const closest = TownPeople.PUSHERS.map((role, rank) => {
				const guest = Object.keys(TownPeople.PARTY)[rank];
				const spots = [six[guest].at, TownPeople.photo(guest, anchors, false).at, TownPeople.photo(guest, anchors, true).at];
				let least = Infinity;
				for(let time = 0; time <= 8 * TownScene.MONTH; time += .25) {
					const { x, z } = TownPeople.placeAt(six[role], time);
					least = Math.min(least, ...spots.map(([spotX, spotZ]) => Math.hypot(x - spotX, z - spotZ)));
				}
				return Math.round(least * 10) / 10;
			});

			emit({
				three: members(three),
				six: members(six),
				anonymous: members(harvested(true, true, undefined, Array(6).fill(null)).people),
				drawn: members(harvested(false, true, undefined, Array(6).fill(member)).people),
				closest
			});
		');

		$this->assertEquals([0, 1, 2, NULL], $pushers['three'], 'trois membres sur leur avatar : les trois premiers pousseurs les prennent, dans l\'ordre de la table, le quatrième garde sa silhouette');
		$this->assertEquals([0, 1, 2, 3], $pushers['six'], 'six membres : les quatre premiers poussent');
		$this->assertEquals([NULL, NULL, NULL, NULL], $pushers['anonymous'], 'une équipe anonyme laisse aux pousseurs leur silhouette');
		$this->assertEquals([NULL, NULL, NULL, NULL], $pushers['drawn'], 'sans plan, aucun pousseur');

		foreach($pushers['closest'] as $index => $distance) {
			$this->assertTrue($distance > 40, 'le pousseur '.$index.' passe à '.$distance.' m de sa place à la table : moins de 40 m entre les deux apparitions d\'un membre');
		}

	}

	/**
	 * Un pousseur pris par un membre monte sur le modèle que la table a construit pour lui, sans en construire un second.
	 * Un modèle téléversé dont les bras ne tiennent pas la caisse de l'équipe pousse sous la composition de son auteur, et
	 * la table garde son modèle. Sans avatar chargé, les pousseurs gardent leur silhouette. La photo n'attend pas le champ.
	 */
	public function testPushersMountTheTableAvatar(): void {

		$fiche = \user\UserAvatarLib::getFiche(new \user\UserAvatar([
			'source' => \user\UserAvatar::EDITOR,
			'composition' => \user\UserAvatarLib::getDefault()
		]));

		$mounted = $this->run('
			const fiche = '.json_encode($fiche).';
			const payload = { fiche, upload: null };
			const people = harvested(true, true, undefined, [payload, payload, payload, null, null, null]).people;

			// Un modèle téléversé qui tient la caisse, la composition elle-même, puis le même aux bras écartés de 90° autour de
			// l épaule, comme `refus-portee.glb` (`base/scene/test/UploadReach.t.php`)
			const composed = avatarLoaded.avatar.build(structuredClone(fiche));
			const spread = {
				...composed,
				parts: composed.parts.map(part => {
					const side = { brasG: 1, avantBrasG: 1, brasD: -1, avantBrasD: -1 }[part.name];
					if(side === undefined) {
						return part;
					}
					const [x, y, z] = composed.pivots[side > 0 ? "brasG" : "brasD"];
					return { ...part, geometry: part.geometry.clone().translate(-x, -y, -z).rotateZ(side * Math.PI / 2).translate(x, y, z) };
				})
			};
			const uploads = { 1: { index: { model: composed }, buffer: null }, 2: { index: { model: spread }, buffer: null } };

			// Chaque corps monté sur un avatar, rapporté au modèle qui l a fait
			const models = new Map();
			const loaded = {
				...avatarLoaded,
				uploaded: index => index.model,
				figure: { ...avatarLoaded.figure, assemble: (model, ...rest) => {
					const body = avatarLoaded.figure.assemble(model, ...rest);
					models.set(body.root, model);
					return body;
				} }
			};
			const team = [0, 1, 2].map(rank => ({ fiche, upload: uploads[rank] ?? null, model: null })).concat([null, null, null]);

			const errors = [];
			const error = console.error;
			console.error = message => errors.push(String(message));

			const crowd = mount(people, { loaded, team, closed: false });
			const waiting = [...crowd.seating];
			const tick = () => new Promise(resolve => setTimeout(resolve, 0));
			const modelOf = role => (crowd.figures[role] === undefined) ? undefined : models.get(crowd.figures[role].body.root) ?? "silhouette";

			(async () => {

				for(let index = 0; index < 12; index++) {
					await tick();
				}

				console.error = error;

				const anonymous = mount(people, null);

				// Les corps posés, dans l ordre où ils se sont montés : la table avant le champ
				const placed = [...models.keys()].map(root => Object.keys(crowd.figures).find(role => crowd.figures[role].body.root === root)).filter(role => role !== undefined);

				emit({
					waiting,
					placed,
					shared: [0, 1, 2].map(rank => [modelOf(Object.keys(TownPeople.PARTY)[rank]) === team[rank].model, modelOf(TownPeople.PUSHERS[rank]) === team[rank].model]),
					uploaded: [team[1].model.uploaded === true, team[2].model.uploaded === true],
					spread: [modelOf("barrowThird") !== team[2].model, modelOf("barrowThird") !== "silhouette"],
					fourth: modelOf("barrowFourth"),
					barrows: TownPeople.PUSHERS.map(role => crowd.figures[role]?.barrow !== null),
					anonymous: TownPeople.PUSHERS.map(role => anonymous.figures[role] === undefined ? undefined : models.has(anonymous.figures[role].body.root) ? "avatar" : "silhouette"),
					errors: errors.filter(message => message.includes("hors de portée")).length
				});

			})();
		');

		$this->assertEquals(['guestFirst', 'guestSecond', 'guestThird'], $mounted['waiting'], 'la photo n\'attend que la table : les pousseurs ne la retiennent pas');
		$this->assertEquals(['guestFirst', 'guestSecond', 'guestThird', 'barrowFirst', 'barrowSecond', 'barrowThird'], $mounted['placed'], 'la table se monte avant le champ, que la photo n\'attend pas');
		$this->assertEquals([[TRUE, TRUE], [TRUE, TRUE], [TRUE, FALSE]], $mounted['shared'], 'le convive et le pousseur d\'un même membre montent sur le même modèle, sauf le modèle aux bras écartés au champ');
		$this->assertEquals([TRUE, TRUE], $mounted['uploaded'], 'la table garde les deux modèles téléversés');
		$this->assertEquals([TRUE, TRUE], $mounted['spread'], 'le modèle aux bras écartés pousse sous la composition de son auteur');
		$this->assertEquals('silhouette', $mounted['fourth'], 'le pousseur sans membre garde sa silhouette');
		$this->assertEquals([TRUE, TRUE, TRUE, TRUE], $mounted['barrows'], 'chaque pousseur tient sa brouette');
		$this->assertEquals(['silhouette', 'silhouette', 'silhouette', 'silhouette'], $mounted['anonymous'], 'sans avatar chargé, les pousseurs gardent leur silhouette');
		$this->assertEquals(1, $mounted['errors'], 'le refus de portée se dit une fois dans la console');

	}

	/**
	 * Depuis la vue de départ, la table des salaires et ses convives se voient : la ligne qui va de chaque place vers la
	 * caméra ne traverse pas le palais de l'État, qui la cachait à sa place d'avant, 15 m à l'ouest et 2 m au sud du centre
	 * des salaires, plein nord du palais.
	 */
	public function testTableShowsFromTheStartView(): void {

		$view = $this->run('
			const people = harvested(true, true, undefined, Array(9).fill(null)).people;
			const eye = TownScene.getDirection(THREE, "start");
			const { model, at: [stateX, stateZ], turn, scale } = TownScene.PLACES.state;
			const [[minX, minY, minZ], [maxX, maxY, maxZ]] = town.models[model].box;
			const corners = [[minX, minZ], [maxX, minZ], [maxX, maxZ], [minX, maxZ]].map(corner => TownPeople.getPoint({ at: [stateX, stateZ], turn, scale }, corner));
			const box = [Math.min(...corners.map(([x]) => x)), Math.min(...corners.map(([, z]) => z)), Math.max(...corners.map(([x]) => x)), Math.max(...corners.map(([, z]) => z)), maxY * scale];

			// La ligne de `[x, z]`, à 1 m du sol, vers la caméra traverse-t-elle la boite du palais
			const hidden = ([x, z]) => {
				let [near, far] = [0, Infinity];
				for(const [from, direction, low, high] of [[x, eye.x, box[0], box[2]], [1, eye.y, 0, box[4]], [z, eye.z, box[1], box[3]]]) {
					if(Math.abs(direction) < 1e-9) {
						if(from < low || from > high) {
							return false;
						}
						continue;
					}
					const [first, second] = [(low - from) / direction, (high - from) / direction].sort((a, b) => a - b);
					[near, far] = [Math.max(near, first), Math.min(far, second)];
				}
				return near <= far;
			};

			const staff = TownScene.getStaff(false);
			const before = TownPeople.getPoint({ at: staff.at, turn: staff.turn ?? 0, scale: 1 }, [-15, 2]);

			emit({
				hidden: Object.values(people).filter(person => person.guest !== null).map(person => hidden(person.at)),
				table: hidden(TownDecor.getSpot(TownDecor.SPOTS["table-pique-nique"], false)),
				before: hidden(before)
			});
		');

		$this->assertEquals(array_fill(0, 9, FALSE), $view['hidden'], 'aucun convive derrière le palais');
		$this->assertFalse($view['table'], 'la table non plus');
		$this->assertTrue($view['before'], 'à sa place d\'avant, le palais la cachait');

	}

	/**
	 * Chaque convive monté a sa boite, autour de lui tel qu'il se tient, qu'aucune étiquette ne couvre : une par convive,
	 * aucune pour les autres gens du bourg.
	 */
	public function testGuestCornersFollowEachGuest(): void {

		$read = $this->run('
			const people = harvested(true, true, undefined, Array(9).fill(null)).people;
			const crowd = mount(people);
			crowd.update(TownScene.MONTH);
			crowd.root.updateMatrixWorld(true);

			const [west, east, north, south] = (() => {
				const { min, max } = new THREE.Box3().setFromObject(crowd.figures.guestFirst.body.root);
				return [min.x, max.x, min.z, max.z];
			})();
			const corners = crowd.getGuestCorners();
			const box = corners => [Math.min(...corners.map(([x]) => x)), Math.max(...corners.map(([x]) => x)), Math.min(...corners.map(([, , z]) => z)), Math.max(...corners.map(([, , z]) => z))];

			emit({
				count: corners.length,
				guests: Object.values(people).filter(person => person.guest !== null).length,
				figures: Object.keys(crowd.figures).length,
				first: box(corners[Object.keys(crowd.figures).filter(role => people[role].guest !== null).indexOf("guestFirst")]).map(value => Math.round(value * 100)),
				body: [west, east, north, south].map(value => Math.round(value * 100))
			});
		');

		$this->assertEquals(9, $read['guests'], 'neuf convives dans le plan');
		$this->assertTrue($read['figures'] > 9, 'avec les autres gens du bourg');
		$this->assertEquals(9, $read['count'], 'une boite par convive, aucune pour les autres (mutant : sans le filtre sur guest)');
		$this->assertEquals($read['body'], $read['first'], 'autour du convive tel qu\'il se tient');

	}

	/**
	 * La table a les places des corps que l'équipe du plan 3D montre à la fois : le PHP qui coupe l'équipe et le JS qui la
	 * monte disent le même nombre.
	 */
	public function testTeamMaxIsTheCrewOne(): void {

		$crew = $this->run('
			emit({ max: SceneCrew.MAX, places: Object.keys(TownPeople.PARTY).length });
		');

		$this->assertEquals(TownSetting::TEAM_MAX, $crew['max'], 'TownSetting::TEAM_MAX et SceneCrew.MAX');
		$this->assertEquals(TownSetting::TEAM_MAX, $crew['places'], 'autant de places à la fête');

	}

	/**
	 * La présidente fait les cent pas devant l'État au pas de la maquette, 4 m/s ramenés à la taille des gens (Q2), s'arrête à
	 * chaque bout pour chercher des yeux, puis passe par un second chemin jusqu'à son banc, s'y assied et y reste accablée ce
	 * que le reste des six mois ne prend pas, avant de revenir à son poste (PER-07, 10, 11, 37). Son pas ne saute pas d'un
	 * chemin à l'autre, et sous `prefers-reduced-motion`, elle reste debout à son poste.
	 */
	public function testPresidentPacesThenSlumpsOnHerBench(): void {

		$president = $this->run('
			const round = value => Math.round(value * 1000) / 1000;
			const people = harvested().people;
			const person = people.president;
			const still = harvested(true, false).people.president;
			const period = TownPeople.TERM * TownScene.MONTH;
			const [benchX, benchZ, benchTurn] = TownDecor.getSpot(TownDecor.SPOTS.banc, true);
			const slump = person.stops.find(([, , pose]) => pose === "slump");
			const middle = (slump[0] + slump[1]) / 2;
			const placed = TownPeople.placeAt(person, middle);
			const crowd = mount(people);
			crowd.update(middle);
			const { body } = crowd.figures.president;
			body.root.updateMatrixWorld(true);
			let lowest = Infinity;
			body.legs.forEach(leg => leg.children.filter(child => child.isMesh).forEach(mesh => {
				const position = mesh.geometry.attributes.position;
				for(let i = 0; i < position.count; i++) {
					lowest = Math.min(lowest, new THREE.Vector3().fromBufferAttribute(position, i).applyMatrix4(mesh.matrixWorld).y);
				}
			}));

			// Le pas, de part et d autre de chaque bord de traite
			const phases = person.trips.slice(0, 19).map(({ start, duration }) => start + duration).filter(edge => person.trips.some(({ start }) => Math.abs(start - edge) < 1e-9)).map(edge => {
				const before = TownPeople.getStep(person, edge - .001);
				const after = TownPeople.getStep(person, edge + .001);
				return round(Math.abs(after.phase - before.phase));
			});

			emit({
				speeds: person.trips.filter(({ path }) => path === person.path).slice(0, 6).map(({ from, to, duration }) => round(Math.abs(to - from) / duration)),
				expected: 4,
				// Accablée, assise une seconde, puis le retour, qui finit avec le tour
				periods: person.stops.filter(([, , pose]) => pose === "slump").map(([, to]) => {
					let rise = to;
					while(person.stops.some(([from]) => from === rise)) {
						rise = person.stops.find(([from]) => from === rise)[1];
					}
					const back = person.trips.find(({ start }) => Math.abs(start - rise) < 1e-9);
					const home = person.trips.find(({ start }) => Math.abs(start - back.start - back.duration) < 1e-9);
					return round((home.start + home.duration) / period);
				}),
				count: person.stops.filter(([, , pose]) => pose === "slump").length,
				lost: person.stops.slice(0, 6).map(([from, to, pose]) => [pose, round(to - from)]),
				bench: person.stops.filter(([from]) => from < period).slice(-5).map(([from, to, pose, heading]) => [pose, round(to - from), round(heading)]),
				benchTurn: round(benchTurn),
				slump: [placed.pose, round(placed.heading)],
				seat: [round(placed.x - benchX), round(placed.z - benchZ)],
				front: [round(Math.sin(benchTurn) * TownPeople.BENCH_FRONT), round(Math.cos(benchTurn) * TownPeople.BENCH_FRONT)],
				lowest: round(lowest),
				height: round(TownPeople.BENCH_SEAT * TownDecor.SPOTS.banc.scale),
				home: [round(TownPeople.placeAt(person, period - .01).x - person.at[0]), round(TownPeople.placeAt(person, period - .01).z - person.at[1])],
				phases,
				still: [still.trips.length, still.stops.length, TownPeople.placeAt(still, middle).pose]
			});
		');

		$this->assertEquals(array_fill(0, 6, $president['expected']), $president['speeds'], 'elle va et vient au pas de la maquette, 4 m/s ramenés à la taille des gens ('.$president['expected'].' m/s)');
		$this->assertEquals([['lost', 2.5], ['lost', 1.5], ['stand', .7], ['lost', 2], ['lost', 4], ['lost', 2]], $president['lost'], 'elle s\'arrête à chaque bout et cherche des yeux, aux durées de la maquette');
		$this->assertEquals([1, 2], $president['periods'], 'l\'accablement remplit chaque tour de six mois, que le retour à son poste finit');
		$this->assertEquals(2, $president['count'], 'un tour tous les six mois, deux sur l\'exercice de huit');
		$this->assertEquals([['stand', .5, $president['benchTurn']], ['bench', 1.1, $president['benchTurn']], ['slump', $president['bench'][2][1], $president['benchTurn']], ['bench', 1, $president['benchTurn']], ['stand', .5, $president['benchTurn']]], $president['bench'], 'au banc, debout 0,5 s, assise 1,1 s, accablée, assise 1 s, debout 0,5 s avant de repartir, face au devant du banc');
		$this->assertTrue($president['bench'][2][1] > 60, 'accablée la plus grande part du tour ('.$president['bench'][2][1].' s)');
		$this->assertEquals(['slump', $president['benchTurn']], $president['slump'], 'au milieu de l\'accablement, elle est accablée, face au devant du banc');
		$this->assertEquals($president['front'], $president['seat'], 'ses hanches à 0,3 m devant le milieu du banc');
		$this->assertTrue(abs($president['lowest'] - $president['height']) < .01, 'ses cuisses posent sur l\'assise ('.$president['lowest'].' m pour '.$president['height'].')');
		$this->assertEquals([0, 0], $president['home'], 'revenue à son poste au bout du tour');
		$this->assertTrue(count($president['phases']) >= 4 and max($president['phases']) < .05, 'son pas ne saute pas d\'une traite à l\'autre, ni d\'un chemin à l\'autre ('.json_encode($president['phases']).')');
		$this->assertEquals([0, 0, 'stand'], $president['still'], 'sous prefers-reduced-motion, elle reste debout à son poste');

	}

	/**
	 * Sa promenade passe derrière le dossier du banc : elle en fait le tour par son bout nord et ne s'en approche que de face.
	 * Le chemin suit le milieu de son corps, donc chacun de ses points, lu dans le repère du modèle du banc, est hors de
	 * l'emprise du banc élargie de sa demi-largeur, ou devant l'assise dans un couloir de cette demi-largeur, celui par
	 * lequel elle vient s'y asseoir. Sa demi-largeur est celle de son corps sous le haut des lattes du dossier (1,38 m),
	 * ses mains en marche, 0,43 m sur le modèle de la présidente : 0,45 m. Le rayon d'une personne de `TownCoins` (`PERSON`
	 * fois sa taille, 0,70 m) est l'écart que garde d'elle une pièce qui roule, pas la place de son corps. Un chemin droit
	 * de la promenade à l'assise (`BENCH_WAY` vide) passe par le dossier puis l'assise, et rougit le cas.
	 */
	public function testPresidentWalksAroundHerBench(): void {

		$bench = $this->run('
			const round = value => Math.round(value * 1000) / 1000;
			const spot = TownDecor.SPOTS.banc;
			const [benchX, benchZ, benchTurn] = TownDecor.getSpot(spot, true);
			const reach = .45 / spot.scale;
			const seat = TownPeople.BENCH_FRONT / spot.scale;
			const crossings = () => {
				const person = harvested().people.president;
				const trip = person.trips.find(({ path }) => path !== person.path);
				const crossed = [];
				for(let distance = 0; distance <= trip.path.length; distance += .05) {
					const [x, z] = trip.path.at(distance);
					const modelX = ((x - benchX) * Math.cos(benchTurn) - (z - benchZ) * Math.sin(benchTurn)) / spot.scale;
					const modelZ = ((x - benchX) * Math.sin(benchTurn) + (z - benchZ) * Math.cos(benchTurn)) / spot.scale;
					// Le banc dans son modèle (`banc.js`) : ses lattes de -1,7 à 1,7 en x, ses pieds de fonte de -0,459 à 0,335 en z.
					// Son corps est un disque autour du chemin, qui passe donc le coin du banc à sa demi-largeur, et non en carré
					const gap = Math.hypot(Math.max(0, Math.abs(modelX) - 1.7), Math.max(0, -.459 - modelZ, modelZ - .335));
					const isOver = (gap < reach);
					if(isOver && (Math.abs(modelX) > reach || modelZ < seat - .001)) {
						crossed.push([round(modelX), round(modelZ)]);
					}
				}
				return crossed;
			};
			const crossed = crossings();
			TownPeople.BENCH_WAY = [];
			emit({ crossed, straight: crossings().length });
		');

		$this->assertEquals([], $bench['crossed'], 'son chemin contourne le banc et n\'entre dans son emprise que de face, vers l\'assise ('.json_encode($bench['crossed']).')');
		$this->assertTrue($bench['straight'] > 0, 'un chemin droit de la promenade à l\'assise passe dans le banc ('.$bench['straight'].' points), et le cas le voit');

	}

	/**
	 * Le marchand salue chaque mois devant la concession, à la part du mois de la maquette, 1,6 s, tourné au cap 0,9 (PER-34,
	 * Q3), et revient à son cap ; sous `prefers-reduced-motion`, il ne salue pas.
	 */
	public function testDealerHailsEveryMonth(): void {

		$dealer = $this->run('
			const round = value => Math.round(value * 1000) / 1000;
			const people = harvested().people;
			const person = people.dealer;
			const [share, length, heading] = TownPeople.HAIL;
			const starts = person.moves.map(([start]) => start);

			emit({
				starts: starts.map(start => round(start / TownScene.MONTH)),
				hailing: starts.map(start => {
					const placed = TownPeople.placeAt(person, start + length / 2);
					return [placed.salute > .5, round(placed.heading)];
				}),
				after: round(TownPeople.placeAt(person, starts[0] + length + 1).heading),
				facing: round(TownPeople.getHeading(person.at, person.facing)),
				heading,
				still: harvested(true, false).people.dealer.moves.length
			});
		');

		$this->assertEquals([.29, 1.29, 2.29, 3.29, 4.29, 5.29, 6.29, 7.29], $dealer['starts'], 'un salut chaque mois, à 29 % du mois');

		foreach($dealer['hailing'] as [$raised, $heading]) {
			$this->assertTrue($raised and $heading === $dealer['heading'], 'le bras levé, tourné au cap 0,9');
		}

		$this->assertEquals($dealer['facing'], $dealer['after'], 'il revient à son cap, 0,3');
		$this->assertEquals(0, $dealer['still'], 'sous prefers-reduced-motion, il ne salue pas');

	}

	/**
	 * Le mois d'un équipement, `TownPeople.plan()` fait saluer le marchand quand la caisse sort, et non à son heure. Il se
	 * tient à la même place avec ou sans équipement, celle de la maquette ayant ses pieds 7 cm dans le seuil de la concession.
	 */
	public function testDealerGreetsTheTractorThatFetches(): void {

		$dealer = $this->run('
			const round = value => Math.round(value * 1000) / 1000;
			const harvest = new TownHarvest([], sales, treasury.monthLength);
			const vehicles = assets => TownVehicles.plan(purchases, sales, treasury.months, treasury.monthLength, true, assets, true, harvest);
			const read = planned => TownPeople.plan(planned, anchors, treasury.months, treasury.monthLength, true, undefined, harvest).dealer;
			const planned = vehicles([{ month: 0, label: "Matériel", value: 9000, equipment: true }, { month: 2, label: "Matériel", value: 8000, equipment: true }]);
			const [first, second] = planned.tractor.cargo.filter(({ equipment }) => equipment);
			const [dealer, idle] = [read(planned), read(vehicles([]))];
			const [share] = TownPeople.HAIL;

			emit({
				post: dealer.at.slice(0, 2).map(round),
				idle: idle.at.slice(0, 2).map(round),
				starts: dealer.moves.map(([start]) => round(start)),
				expected: [first.appear, (1 + share) * TownScene.MONTH, second.appear, (3 + share) * TownScene.MONTH].map(round),
				facing: round(dealer.stops[0][3]),
				trailer: round(TownPeople.getHeading(dealer.at, TownVehicles.placeAt(planned.tractor, first.fetch)[1]))
			});
		');

		$this->assertEquals([22.8, -32.54], $dealer['post'], 'à côté de la porte, hors du seuil');
		$this->assertEquals($dealer['post'], $dealer['idle'], 'à la même place sans équipement');
		$this->assertEquals($dealer['expected'], $dealer['starts'], 'il salue à la sortie de la caisse, et à son heure les autres mois');
		$this->assertEquals($dealer['trailer'], $dealer['facing'], 'tourné vers la remorque, depuis sa place');

	}

	/**
	 * Qui porte une caisse plie les coudes à angle droit sous elle, la pose « porte » de la maquette (PER-08), et les
	 * déplie mains libres. La présidente salue au clic par-dessus ce qu'elle fait, en 2,6 s, et pas sous
	 * `prefers-reduced-motion`.
	 */
	public function testElbowsCarryAndPresidentWaves(): void {

		$carry = $this->run('
			const round = value => Math.round(value * 1000) / 1000;
			const people = plan();
			const crowd = mount(people);
			const person = people.customerFirst;
			const trip = person.trips.find(({ home }) => home);
			const carrying = trip.start + trip.duration / 2;

			crowd.update(carrying);
			const { body, held } = crowd.figures.customerFirst;
			const loaded = { carry: TownPeople.placeAt(person, carrying).carry, visible: held.crate.visible, arms: body.arms.map(arm => [round(arm.rotation.x), round(arm.rotation.z)]), elbows: body.elbows.map(elbow => round(elbow.rotation.x)) };

			crowd.update(1);
			const free = body.elbows.map(elbow => round(elbow.rotation.x));

			// Le salut, une seconde après le clic, puis après son terme
			const year = harvested().people;
			const square = mount(year);
			const waver = square.figures.president.body;
			square.update(5);
			const rest = round(waver.arms[0].rotation.z);
			square.wave();
			square.updateWave(1000);
			square.update(5);
			square.updateWave(1300);
			const early = round(waver.arms[0].rotation.z);
			square.update(5);
			square.updateWave(2000);
			const raised = round(waver.arms[0].rotation.z);
			square.update(5);
			square.updateWave(4000);
			square.update(5);
			const after = round(waver.arms[0].rotation.z);

			const calm = new TownPeople(THREE, null, year, [], false);
			calm.mount(figure, common, townPair);
			calm.update(5);
			calm.wave();
			calm.updateWave(1000);
			calm.update(5);
			calm.updateWave(2000);

			emit({ loaded, free, rest, early, raised, after, calm: round(calm.figures.president.body.arms[0].rotation.z - rest), targets: square.getPresident().map(root => root.userData.place) });
		');

		$this->assertTrue($carry['loaded']['carry'] and $carry['loaded']['visible'], 'l\'acheteur rapporte sa cagette');
		$this->assertEquals([[-.45, .06], [-.45, -.06]], $carry['loaded']['arms'], 'les bras le long du buste, un peu en dehors');
		$this->assertEquals([-1.1, -1.1], $carry['loaded']['elbows'], 'les avant-bras pliés devant, sous la caisse');
		$this->assertEquals([0, 0], $carry['free'], 'mains libres, les coudes se déplient');
		$this->assertEquals(['president'], $carry['targets'], 'la présidente se clique, et sa clé ouvre sa fiche');
		$this->assertTrue($carry['raised'] < -1.5, 'au clic, elle lève le bras droit ('.$carry['raised'].' rad)');
		$this->assertEquals(round(-2.45 - .4 * sin(.3 * 9), 2), round($carry['early'], 2), 'le bras est levé en 0,3 s, comme dans la maquette (`effets.js`)');
		$this->assertEquals($carry['rest'], $carry['after'], 'le salut fini, le bras revient');
		$this->assertEquals(0, $carry['calm'], 'sous prefers-reduced-motion, elle ne salue pas');

	}

	/**
	 * La foudre surprend qui elle frappe jusqu'à ce qu'elle le lâche (PER-52). Rien sous `prefers-reduced-motion`.
	 */
	public function testFacesFollowTheLightning(): void {

		$faces = $this->run('
			const { people } = harvested();
			const start = 30;
			const crowd = mount(people);

			const head = crowd.figures.guard.body.bones.tete;
			const guard = crowd.figures.guard.body.face;
			crowd.feel(head, TownPeople.STRUCK_MOOD);
			crowd.update(start + 1.1);
			const struck = guard.mesh.geometry === guard.painted.surpris;
			crowd.feel(head, null);
			crowd.update(start + 1.2);

			const calm = Object.values(harvested(true, false).people);

			emit({
				struck,
				released: guard.mesh.geometry === guard.rest,
				faces: Object.values(crowd.figures).filter(({ body }) => body.face !== null).length,
				count: Object.keys(crowd.figures).length,
				still: [...new Set(calm.flatMap(person => [1, start + 1, 50].map(time => TownPeople.placeAt(person, time).mood)))]
			});
		');

		$this->assertTrue($faces['struck'], 'la foudre surprend celui qu\'elle frappe');
		$this->assertTrue($faces['released'], 'qui revient au visage du repos quand elle le lâche');
		$this->assertEquals($faces['count'], $faces['faces'], 'chacun a un visage');
		$this->assertEquals([NULL], $faces['still'], 'sous prefers-reduced-motion, aucune émotion');

	}

	/**
	 * Joue `$scenario` comme `run()`, avec `restocked(unloadings, sales)` : les sorties que `TownPeople.unload()` confie au
	 * second vendeur sur le marché cuit, pour les déchargements `[left, back]` et les ventes `[taken, left]` d'un mois de
	 * `TownScene.MONTH`. Elle rend `touched`, le nombre de sorties qui approchent un déchargement à moins d'une seconde,
	 * `stows`, les instants de ses poses, `lefts`, les départs des acheteurs, `held`, le plus de caisses qu'il porte à la
	 * fois, `back`, l'instant où il rentre de la dernière, et `close`, l'arrêt du mois. Les déchargements n'y portent aucun
	 * geste : seule leur durée compte pour les sorties.
	 */
	private function runRestock(string $scenario): array {

		return $this->run('
			const restocked = (unloadings, sales) => {
				const second = {};
				const harvest = { loads: unloadings.map(([left, back]) => ({ unloading: { left, back, trips: [], stops: [], moves: [], bare: [], held: [] } })) };
				TownPeople.unload(second, TownPeople.getMarket(anchors), harvest, sales.map(([taken, left]) => ({ taken, left })), TownScene.MONTH);
				const homes = second.trips.filter(({ home }) => home === true);
				const outings = second.trips.filter(({ from }) => from === 0).filter((trip, rank) => rank % 2 === 0).map(({ start }, rank) => [start, homes[rank].start + homes[rank].duration]);
				return {
					touched: outings.filter(([left, back]) => unloadings.some(([from, to]) => from - 1 < back && to + 1 > left)).length,
					stows: second.moves.filter(([, kind]) => kind === "stow").map(([start]) => start),
					lefts: sales.map(([, left]) => left),
					held: Math.max(...second.held.map(([, count]) => count)),
					back: Math.max(-Infinity, ...homes.map(({ start, duration }) => start + duration)),
					close: TownPeople.SHOPPING[1] * TownScene.MONTH
				};
			};
			'.$scenario.'
		');

	}

	/**
	 * Joue `$scenario` sous node avec three, la paire commune, la paire du bourg et les fichiers du bourg chargés comme le
	 * navigateur les charge, et rend ce qu'il émet par `emit()`. Le scénario dispose d'une charge de quatre mois dont deux
	 * règlent un achat et un livre une vente, de `plan(isMoving, occasions)`, qui planifie les gens comme `TownScene.draw()`
	 * (`plan.vehicles()` rend les véhicules qu'ils lisent), et de `mount(people)`, qui les monte sur la paire commune.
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
				const lib = directory + "/base/scene/static/lib/";
				const js = directory + "/base/scene/static/js/";
				const THREE = await import("file://" + lib + "three-0.170.0.module.min.js");
				const utils = await import("file://" + lib + "three-0.170.0.BufferGeometryUtils.js");
				const { sceneBuildModel } = await import("file://" + js + "model.js");
				const { sceneCreateGeometry } = await import("file://" + js + "geometry.js");
				const { sceneCreateFigure } = await import("file://" + js + "figure.js");
				const { sceneCreateAvatar } = await import("file://" + js + "avatar.js");

				const load = file => readFileSync(directory + "/" + file);
				const bin = load("base/scene/static/model/models.bin");
				const common = { index: JSON.parse(load("base/scene/static/model/models.json").toString("utf8")), buffer: bin.buffer.slice(bin.byteOffset, bin.byteOffset + bin.byteLength) };
				const town = JSON.parse(load("accounting/town/static/model/models.json").toString("utf8"));
				const townBin = load("accounting/town/static/model/models.bin");
				const townPair = { index: town, buffer: townBin.buffer.slice(townBin.byteOffset, townBin.byteOffset + townBin.byteLength) };

				const files = ["base/scene/static/js/loader.js", "base/scene/static/js/crew.js", "production/series/static/js/seriesSheet.js", "production/map/static/js/scene.js", "accounting/town/static/js/townMotion.js", "accounting/town/static/js/town.js", "accounting/town/static/js/townVehicles.js", "accounting/town/static/js/townSeason.js", "accounting/town/static/js/townAnimals.js", "accounting/town/static/js/townPeople.js", "accounting/town/static/js/townField.js", "accounting/town/static/js/townDecor.js"];
				const source = files.map(file => load(file).toString("utf8")).join("\n");
				const context = vm.createContext({ window: {}, document: { addEventListener: () => {} }, console, setTimeout, clearTimeout, structuredClone, matchMedia: () => ({ matches: false }) });
				const { TownScene, TownPurchases, TownSales, TownMotion, TownVehicles, TownPeople, TownField, TownHarvest, TownDecor, SceneCrew } = vm.runInContext(source + "\n;({ TownScene, TownPurchases, TownSales, TownMotion, TownVehicles, TownPeople, TownField, TownHarvest, TownDecor, SceneCrew })", context);

				const treasury = { monthLength: TownScene.MONTH, months: 4, coin: 100 };
				const zeros = [0, 0, 0, 0];
				const purchases = new TownPurchases([{ account: "60100000", label: "", family: "plants", in: zeros, out: [0, 500, 0, 300] }], treasury);
				const sold = [0, 0, 80, 0];
				const sales = new TownSales(Object.fromEntries(["plants", "products"].map(set => [set, { total: sold, top: [{ name: "Tomate", fqn: "tomate", months: sold }], others: { count: 0, months: zeros }, none: zeros }])), treasury);

				// Les ancres comme `TownScene.draw()` les lit dans la paire du bourg
				const anchors = slug => town.models[slug]?.anchors ?? null;

				const plan = (isMoving = true, occasions = undefined, harvest = null, drawnField = true, team = []) => TownPeople.plan(plan.vehicles(isMoving), anchors, treasury.months, treasury.monthLength, isMoving, occasions, harvest, drawnField, team, sales.getAmounts(treasury.months));
				plan.vehicles = (isMoving = true) => TownVehicles.plan(purchases, sales, treasury.months, treasury.monthLength, isMoving, [], true, new TownHarvest([], sales, treasury.monthLength));

				// Les gens d\'un exercice de huit mois, avec ou sans plan, à 16 000 € de ventes chaque mois, une brouette au
				// tas aux mois 0 et 1 : la camionnette part aux mois 1 et 5. Les pousseurs vont aux planches de `weeks`
				// Sans plan, le champ dessiné en récolte tous les mois de l exercice de la fixture
				const drawn = () => new TownHarvest([], sales, treasury.monthLength, null, Array(treasury.months).fill(true));

				// Les semaines de récolte du plan : quatre mois sur une planche au sud de la route, à l ouest du bord du champ,
				// puis trois sur une planche au nord, plus à l ouest, chacune au bout de son allée, que la route du champ porte
				// en MIDDLE
				const weeks = [[0, 4, [-120, 20]], [4, 7, [-140, -12]]].map(([from, to, [x, z]]) => ({ start: from * TownScene.MONTH, end: to * TownScene.MONTH, bed: [x, z], alley: [[x, TownField.MIDDLE], [x, z]] }));

				// `months` sont les instants des dépôts, en mois de l exercice, `team` l équipe attablée avec un plan et `amounts` le
				// montant vendu de chaque mois
				const harvested = (hasPlan = true, isMoving = true, months = [.5, 1.5], team = [], amounts = Array(8).fill(16000)) => {
					const year = { monthLength: TownScene.MONTH, months: 8, coin: 100 };
					const nothing = Array(8).fill(0);
					const sold = new TownSales(Object.fromEntries(["plants", "products"].map(set => [set, { total: amounts, top: [{ name: "Tomate", fqn: "tomate", months: amounts }], others: { count: 0, months: nothing }, none: nothing }])), year);
					const harvest = new TownHarvest(months.map(month => month * TownScene.MONTH), sold, TownScene.MONTH, hasPlan ? weeks : null);
					const vehicles = TownVehicles.plan(new TownPurchases([], year), sold, 8, TownScene.MONTH, isMoving, [], hasPlan, harvest, hasPlan === false, Array.from({ length: 8 }, (_, month) => "2026-"+ String(month + 1).padStart(2, "0")));
					// Le garnissage de l étal se planifie avant les gens, comme dans `TownScene.draw()`
					if(vehicles.van !== undefined) {
						harvest.plan(vehicles.van, anchors);
					}
					return { vehicles, harvest, people: TownPeople.plan(vehicles, anchors, 8, TownScene.MONTH, isMoving, undefined, harvest, hasPlan === false, team, sold.getAmounts(8)) };
				};

				const addons = { mergeGeometries: utils.mergeGeometries, mergeVertices: utils.mergeVertices, toCreasedNormals: utils.toCreasedNormals };
				const figure = sceneCreateFigure(THREE, addons, sceneCreateGeometry(THREE, addons), sceneBuildModel);

				// `avatars` comme `SceneCrew.prepare()` le rend, null pour une équipe anonyme
				const mount = (people, avatars = null) => {
					const crowd = new TownPeople(THREE, null, people, []);
					crowd.mount(figure, common, townPair, avatars);
					return crowd;
				};

				// Ce que `SceneLoader.loadAvatar()` rend, qui importe ses modules par une adresse versionnée que node ne lit pas. Un
				// modèle téléversé dont l index porte `parts` se lit en ces pièces, sans os ni ancres, les autres sont illisibles
				const built = (THREE, model) => ({ ...model, parts: model.parts.map(part => ({ ...part, color: part.color.replace("#", "") })) });
				const avatarLoaded = {
					avatar: sceneCreateAvatar(THREE),
					figure: sceneCreateFigure(THREE, addons, sceneCreateGeometry(THREE, addons), built),
					uploaded: index => {
						if(index.parts === undefined) {
							throw new Error("binaire illisible");
						}
						return { parts: index.parts };
					}
				};

				// Le point le plus bas du corps monté de `role`, au monde
				const lowestOf = (crowd, role) => {
					const { body } = crowd.figures[role];
					body.root.updateMatrixWorld(true);
					let y = Infinity;
					body.root.traverse(child => {
						if(child.isMesh) {
							const position = child.geometry.attributes.position;
							for(let i = 0; i < position.count; i++) {
								y = Math.min(y, new THREE.Vector3().fromBufferAttribute(position, i).applyMatrix4(child.matrixWorld).y);
							}
						}
					});
					return y;
				};

				'.$scenario.'
			})().catch(error => {
				process.stderr.write(String(error.stack));
				process.exit(1);
			});
		';

		return \scene\NodeTest::run($this, $script, 'ce test éprouve les gens du bourg');

	}

}
