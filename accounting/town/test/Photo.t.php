<?php
namespace town;

/**
 * La photo de l'équipe que prend l'appareil de la table des salaires (`TownPhoto`), éprouvée sous node sur les fichiers
 * servis, three et la paire du bourg : les places de chacun sur la photo (`TownPeople.photo()`), le chemin qui l'y mène
 * (`TownPeople.getPosed()`), puis le geste entier sur une scène de bouts de bois, du déclenchement à la fermeture, et
 * Échap au clavier (`TownScene.bindKeys()`), et ce qui s'efface devant le groupe, sur l'année entière de vrais véhicules. Le
 * nom du fichier enregistré se lit dans les textes de la page.
 *
 * Lancement : dev/test package=town file=Photo
 */
class PhotoTest extends \Test {

	/**
	 * Pour une équipe de 0, 1, 4, 7 et 9 membres, chacun a une place sur la photo et une seule, à au moins une carrure de
	 * chacun des autres (deux fois `GIRTH`), hors de la table et de ses bancs pour qui quitte sa place de la fête. Les
	 * attablés du fond et celui qui grille la gardent, et l'hiver, celui-ci garde son pas de côté devant le bonhomme de
	 * neige. Tous regardent du côté du banc de devant, où se pose la caméra de la photo.
	 */
	public function testEachMemberHasOnePlaceOnThePhoto(): void {

		$places = $this->run('
			const roles = Object.keys(TownPeople.PARTY);
			const round = value => Math.round(value * 1000) / 1000;
			const [low, high] = baked.models[TownPeople.TABLE].box;
			const [, , turn] = TownDecor.getSpot(TownDecor.SPOTS[TownPeople.TABLE], false);

			const teams = Object.fromEntries([0, 1, 4, 7, 9].map(count => {

				const placed = roles.slice(0, count).map(role => TownPeople.photo(role, anchors, false));
				const gaps = placed.flatMap((place, index) => placed.slice(index + 1).map(other => Math.hypot(place.at[0] - other.at[0], place.at[1] - other.at[1])));

				return [count, { count: placed.filter(place => place !== null).length, unique: new Set(placed.map(({ at }) => at.map(round).join(" "))).size, closest: Math.min(Infinity, ...gaps), headings: [...new Set(placed.map(({ heading }) => round(heading)))] }];

			}));

			// Le point de chaque place qui quitte celle de la fête, dans le repère de la table, et l emprise de la table cuite
			const moved = roles.filter(role => TownPeople.PHOTO[role].at !== undefined).map(role => {
				const [x, z] = TownPeople.PHOTO[role].at;
				return { role, inside: (x >= low[0] && x <= high[0] && z >= low[2] && z <= high[2]) };
			});

			const kept = ["guestFirst", "guestSecond", "guestThird"].map(role => {
				const feasted = TownPeople.feast(role, anchors, 0, false);
				return [TownPeople.photo(role, anchors, false).at, TownPeople.photo(role, anchors, true).at, feasted.at, feasted.aside].map(point => (point === null) ? null : point.map(round));
			});

			emit({ teams, moved, kept, turn: round(turn), girth: TownPhoto.GIRTH });
		');

		foreach([0, 1, 4, 7, 9] as $count) {

			$team = $places['teams'][$count];

			$this->assertEquals($count, $team['count'], 'une équipe de '.$count.' a '.$count.' places sur la photo');
			$this->assertEquals($count, $team['unique'], 'et jamais deux sur le même point');

			if($count > 1) {
				$this->assertTrue($team['closest'] >= 2 * $places['girth'], 'une équipe de '.$count.' se tient à au moins une carrure l\'un de l\'autre ('.$team['closest'].' m)');
				$this->assertEquals([$places['turn']], $team['headings'], 'tous regardent du côté du banc de devant, au cap de la table');
			}

		}

		foreach($places['moved'] as ['role' => $role, 'inside' => $inside]) {
			$this->assertFalse($inside, $role.' ne se pose ni sur la table ni sur un banc');
		}

		foreach($places['kept'] as $index => [$summer, $winter, $feast, $aside]) {

			$this->assertEquals($feast, $summer, 'le convive '.($index + 1).' garde sa place de la fête');

			if($aside === NULL) {
				$this->assertEquals($feast, $winter, 'l\'hiver aussi');
			} else {
				$this->assertEquals([round($feast[0] + $aside[0], 3), round($feast[1] + $aside[1], 3)], $winter, 'celui qui grille garde l\'hiver son pas de côté devant le bonhomme de neige');
			}

		}

	}

	/**
	 * Le chemin vers sa place de la photo : on y marche, tourné vers elle, puis on y prend sa pose, au cap de la photo, sans
	 * rien de ce que le tour de l'instant faisait, ni caisse, ni salut, ni saut, ni passage d'une pose à l'autre. Qui est
	 * déjà à sa place la prend sans un pas.
	 */
	public function testThePathToThePhotoWalksThenPoses(): void {

		$posed = $this->run('
			const round = value => Math.round(value * 1000) / 1000;
			const stood = { x: 0, z: 0, heading: 2, pose: "grill", phase: 0, carry: true, kneel: .5, salute: 1, raise: 1, jump: 1, cheer: 1, mood: "neutre", waiting: 1, fade: { pose: "stand", share: .5 } };
			const place = { at: [4, 0], heading: .6, seat: 0, pose: "squat" };
			const pick = ({ x, z, heading, pose, carry, kneel, salute, jump, cheer, fade, mood }) => ({ x: round(x), z: round(z), heading: round(heading), pose, carry, kneel, salute, jump, cheer, fade, mood });

			emit({
				start: pick(TownPeople.getPosed(stood, place, 0)),
				half: pick(TownPeople.getPosed(stood, place, .5)),
				end: pick(TownPeople.getPosed(stood, place, 1)),
				near: pick(TownPeople.getPosed({ ...stood, x: 3.9 }, place, 0)),
				toward: round(TownPeople.getHeading([0, 0], [4, 0]))
			});
		');

		$this->assertEquals(['x' => 0, 'z' => 0, 'heading' => $posed['toward'], 'pose' => 'walk', 'carry' => FALSE, 'kneel' => 0, 'salute' => 0, 'jump' => 0, 'cheer' => 0, 'fade' => NULL, 'mood' => 'joyeux'], $posed['start'], 'au départ, on marche vers sa place, sourire aux lèvres, sans rien de son tour');
		$this->assertEquals(2, $posed['half']['x'], 'à mi-chemin, à mi-distance');
		$this->assertEquals('walk', $posed['half']['pose'], 'en marchant');
		$this->assertEquals(['x' => 4, 'z' => 0, 'heading' => .6, 'pose' => 'squat'], array_intersect_key($posed['end'], array_flip(['x', 'z', 'heading', 'pose'])), 'au bout, à sa place, au cap de la photo, dans sa pose');
		$this->assertEquals('squat', $posed['near']['pose'], 'qui en est à moins de `PHOTO_STEP` prend sa pose sur place');

	}

	/**
	 * Le geste entier sur une scène de bouts de bois. Au déclenchement, la lecture s'arrête, la caméra est prise, la
	 * montgolfière quitte la scène et qui n'est pas de l'équipe s'efface s'il tombe dans le cadre. La caméra glisse vers le
	 * groupe du pas des convives, puis la photo se prend à l'image qui suit celle où tous tiennent leur pose : à 1800 × 1200
	 * pixels quelle que soit la forme de l'écran, sans les plaques, l'étoile, le voile du survol, l'appareil ni aucune
	 * pièce, sur une carte d'ombres refaite sans elles, puis tout revient à l'écran, rendu à sa taille. La carte arrive
	 * avec l'éclair. Fermée, la scène redevient ce qu'elle était : la caméra, la vue qu'elle tenait, l'amorti, la lecture,
	 * la montgolfière et ceux qui s'étaient effacés. Sous `prefers-reduced-motion`, ni marche ni éclair : la photo se prend
	 * à la deuxième image. Au clavier, le focus va à « Enregistrer l'image », puis revient au bouton de l'appareil.
	 */
	public function testThePhotoTakesTheSceneAndGivesItBack(): void {

		$photo = $this->run('
			const round = value => Math.round(value * 1000) / 1000;

			const play = (moving, keyboard) => {

				const { town, calls, renders, elements } = stage(moving);
				const photo = new TownPhoto(town, anchors);
				const taken = {};

				photo.take(keyboard);
				const veil = elements.find(element => element.className === "town-photo");
				taken.walking = (document.focused === veil);

				taken.paused = (town.playing === false);
				taken.released = (town.held === null);
				taken.locked = (town.controls.enabled === false && town.controls.enableDamping === false);
				taken.balloon = town.scene.children.includes(town.balloon.root);
				taken.stranger = town.people.figures.stranger.body.root.visible;
				taken.far = town.people.figures.walker.body.root.visible;
				taken.places = Object.keys(town.people.posing.places);
				taken.again = (() => { photo.take(keyboard); return calls.filter(([name]) => name === "play").length; })();

				const shares = [];
				const frames = moving ? [0, 600, 1200, 1500, 1600, 1700, 1800] : [0, 16, 32];

				for(const now of frames) {
					photo.update(now);
					shares.push([town.people.posing?.share ?? null, renders.length]);
				}

				taken.shares = shares;
				taken.eye = town.camera.position.toArray().map(round);
				taken.to = photo.taken.to.position.toArray().map(round);
				taken.renders = renders;
				taken.read = stage.read;
				taken.put = stage.put;
				taken.card = elements.filter(element => element.className === "util-card town-photo-card").length;
				taken.flash = elements.filter(element => element.className === "town-photo-flash").length;
				const save = elements.find(element => element.download !== undefined);
				taken.focus = (document.focused === save) ? "save" : ((document.focused === veil) ? "veil" : null);
				taken.download = elements.find(element => element.download !== undefined)?.download ?? null;

				photo.close();

				taken.closed = {
					posing: town.people.posing,
					balloon: town.scene.children.includes(town.balloon.root),
					stranger: town.people.figures.stranger.body.root.visible,
					eye: town.camera.position.toArray(),
					target: town.controls.target.toArray(),
					held: town.held,
					damping: town.controls.enableDamping,
					enabled: town.controls.enabled,
					playing: town.playing,
					placed: calls.filter(([name]) => name === "placeCamera").length,
					revoked: calls.filter(([name]) => name === "revoke").length,
					veil: elements.filter(element => element.className === "town-photo" && element.removed).length,
					focus: (document.focused === photo.button) ? "button" : ((document.focused?.className === "container") ? "container" : null)
				};

				return taken;

			};

			emit({ moving: play(true, false), still: play(false, true) });
		');

		foreach(['moving' => 'en mouvement', 'still' => 'sous mouvement réduit'] as $key => $label) {

			$taken = $photo[$key];

			$this->assertTrue($taken['paused'], $label.', la photo arrête la lecture');
			$this->assertTrue($taken['released'], 'et prend la caméra, qui ne tient plus sa vue');
			$this->assertTrue($taken['locked'], 'que ni la souris ni l\'amorti ne bougent plus');
			$this->assertFalse($taken['balloon'], 'la montgolfière quitte la scène');
			$this->assertFalse($taken['stranger'], 'qui n\'est pas de l\'équipe et tombe dans le cadre s\'efface');
			$this->assertTrue($taken['far'], 'mais pas qui est hors du cadre');
			$this->assertEquals(['guestFirst', 'guestSecond', 'guestThird'], $taken['places'], 'chaque membre de l\'équipe attablé a sa place, et eux seuls');
			$this->assertEquals(1, $taken['again'], 'une photo en cours ne se reprend pas');
			$this->assertEquals($taken['to'], $taken['eye'], 'la caméra finit face au groupe');
			$this->assertEquals(2, count($taken['renders']), 'la photo se rend une fois sur sa caméra, puis la scène à l\'écran');

			[$shot, $after] = $taken['renders'];

			$this->assertEquals(['lens' => TRUE, 'ratio' => 1, 'size' => [1800, 1200], 'plates' => FALSE, 'star' => FALSE, 'veil' => FALSE, 'camera' => FALSE, 'balloon' => FALSE, 'stranger' => FALSE, 'coins' => 0, 'shadow' => TRUE], $shot, 'sur sa caméra, à 1800 × 1200, sans les plaques, l\'étoile, le voile du survol, l\'appareil, la montgolfière, l\'étranger ni aucune pièce, et sur une carte d\'ombres refaite sans elles');
			$this->assertEquals(['lens' => FALSE, 'ratio' => 2, 'size' => [400, 300], 'plates' => TRUE, 'star' => TRUE, 'veil' => FALSE, 'camera' => TRUE, 'balloon' => FALSE, 'stranger' => FALSE, 'coins' => 4, 'shadow' => TRUE], $after, 'puis la scène se rend à sa taille, les plaques, l\'étoile, l\'appareil et les quatre pièces revenus avec leur ombre, le voile du survol caché comme avant');
			$this->assertEquals(['box' => [0, 0, 1800, 1200], 'format' => 'rgba', 'type' => 'byte', 'renders' => 1, 'size' => [1800, 1200]], $taken['read'], 'la photo se lit en RGBA, sur toute sa taille, entre son rendu et celui de la scène, le canevas gardant son image le temps de cette tâche');
			$this->assertEquals([207, 230, 242, 255], $taken['put']['first'], 'le vide du canevas prend le ciel de la saison (#cfe6f2), opaque');
			$this->assertEquals([1, 2, 3, 255], $taken['put']['lastRow'], 'et le premier pixel lu, celui du bas, se pose sur la dernière ligne de l\'image');
			$this->assertEquals(1, $taken['card'], 'la carte de la photo arrive');
			$this->assertEquals('Équipe Les Jardins 2026.png', $taken['download'], 'et enregistre sous le nom que la page donne');

			$closed = $taken['closed'];

			$this->assertEquals(NULL, $closed['posing'], 'fermée, chacun reprend le tour de l\'instant');
			$this->assertTrue($closed['balloon'], 'la montgolfière revient');
			$this->assertTrue($closed['stranger'], 'et qui s\'était effacé');
			$this->assertEquals([0, 30, 60], $closed['eye'], 'la caméra revient où elle était');
			$this->assertEquals([0, 0, 5], $closed['target'], 'tournée vers ce qu\'elle visait');
			$this->assertEquals('start', $closed['held'], 'elle tient de nouveau sa vue');
			$this->assertEquals(1, $closed['placed'], 'reposée sur son cadre');
			$this->assertTrue($closed['damping'], 'avec son amorti');
			$this->assertTrue($closed['enabled'], 'et la souris');
			$this->assertTrue($closed['playing'], 'la lecture reprend');
			$this->assertEquals(1, $closed['revoked'], 'l\'image se rend au navigateur');
			$this->assertEquals(1, $closed['veil'], 'le voile se retire');

		}

		$this->assertEquals([[0, 0], [.5, 0], [1, 0], [1, 0], [1, 0], [1, 2], [1, 2]], $photo['moving']['shares'], 'en mouvement, les convives marchent 1,2 s, tiennent leur pose 0,4 s, et la photo se prend à l\'image suivante');
		$this->assertEquals(1, $photo['moving']['flash'], 'avec l\'éclair');
		$this->assertEquals('veil', $photo['moving']['focus'], 'à la souris, le focus reste au voile, d\'où Échap remonte à la scène');
		$this->assertEquals('container', $photo['moving']['closed']['focus'], 'et passe à la scène à la fermeture');

		$this->assertEquals([[1, 0], [1, 2], [1, 2]], $photo['still']['shares'], 'sous mouvement réduit, chacun est à sa place d\'un coup, et la photo se prend à la deuxième image');
		$this->assertEquals(0, $photo['still']['flash'], 'sans éclair');
		$this->assertTrue($photo['still']['walking'], 'au clavier, le focus passe au voile pendant la marche, et le bouton de l\'appareil ne reste pas affiché');
		$this->assertTrue($photo['moving']['walking'], 'à la souris aussi');
		$this->assertEquals('save', $photo['still']['focus'], 'au clavier, le focus va au lien qui enregistre l\'image');
		$this->assertEquals('button', $photo['still']['closed']['focus'], 'et revient au bouton de l\'appareil à la fermeture');

	}

	/**
	 * Ce qui roule s'efface s'il tombe entre l'objectif et le groupe, et seulement là. Une boite sur l'axe de la photo part,
	 * avec ce que le véhicule tire ; derrière le groupe, à côté du cadre ou sous l'objectif, elle reste. La fumée compte pour le
	 * tracteur seul : à la même place, juste sous le cadre, il part quand la camionnette reste. Un chargement part s'il tombe
	 * lui-même dans le cadre, ou s'il est posé sur un véhicule qui part, même hors du cadre. À chaque relecture, ce qui ne
	 * gêne plus revient, et la fermeture rend tout.
	 */
	public function testWhatRollsBeforeTheGroupStepsAside(): void {

		$erased = $this->run('
			const { town } = stage(false);
			const photo = new TownPhoto(town, anchors);
			const { vehicles } = town;
			const [tractor, trailer, van] = [new THREE.Group(), new THREE.Group(), new THREE.Group()];

			vehicles.groups = { tractor: [tractor, trailer], van: [van] };
			vehicles.pallet = new THREE.Mesh(new THREE.BoxGeometry(1, 1, 1));
			vehicles.pallet.position.set(0, 500, 0);

			photo.take(false);

			const { lens } = photo;
			const axis = photo.taken.photo.target;
			const across = new THREE.Vector3().crossVectors(photo.taken.forward, new THREE.Vector3(0, 1, 0)).normalize();
			const backward = new THREE.Vector3(lens.position.x - axis.x, 0, lens.position.z - axis.z);
			const reach = backward.length();
			backward.normalize();

			// Sur le sol, à `share` de la cible de la vue vers le pied de l\'objectif, `aside` mètres de côté
			const at = (share, aside = 0) => axis.clone().addScaledVector(backward, share * reach).addScaledVector(across, aside);
			const box = (key, index, { x, z }, top = 3) => ({ key, index, x, z, cos: 1, sin: 0, west: -3, east: 3, north: -3, south: 3, top });
			const read = (solids, placeLoad = null) => {
				vehicles.solids = solids;
				vehicles.pallet.visible = true;
				vehicles.pallet.position.copy(placeLoad ?? new THREE.Vector3(0, 500, 0));
				photo.eraseCrossing();
				return { tractor: tractor.visible, trailer: trailer.visible, van: van.visible, pallet: vehicles.pallet.visible };
			};

			const before = at(.15);
			const passing = [box("tractor", 0, before), box("tractor", 1, at(.15, 100))];

			const shares = Array.from({ length: 400 }, (_, index) => index / 400);
			const smokeOnly = shares.find(share => read([box("van", 0, at(share))]).van && read([box("tractor", 0, at(share))]).tractor === false);

			const result = {
				front: read([box("van", 0, before)]),
				behind: read([box("van", 0, at(-1.5))]),
				beside: read([box("van", 0, at(.15, 200))]),
				below: read([box("van", 0, at(1))]),
				hauled: read(passing),
				smokeOnly: smokeOnly ?? null,
				smokeVan: read([box("van", 0, at(smokeOnly ?? 0))]).van,
				smokeTractor: read([box("tractor", 0, at(smokeOnly ?? 0))]).tractor,
				loadFramed: read([], lens.position.clone().addScaledVector(photo.taken.forward, 5)),
				loadBehind: read([], at(-1.5).setY(1)),
				loadOnErased: read(passing, at(.15, 100).setY(1)),
				loadOnKept: read([box("van", 0, at(.15, 200))], at(.15, 200).setY(1))
			};

			read([box("van", 0, before)]);
			result.again = read([box("van", 0, at(-1.5))]).van;

			read(passing);
			photo.close();
			result.closed = { tractor: tractor.visible, trailer: trailer.visible, erased: vehicles.erased.length };

			emit(result);
		');

		$kept = ['tractor' => TRUE, 'trailer' => TRUE, 'van' => TRUE, 'pallet' => TRUE];

		$this->assertEquals(array_replace($kept, ['van' => FALSE]), $erased['front'], 'sur l\'axe, entre l\'objectif et le groupe, le véhicule part');
		$this->assertEquals($kept, $erased['behind'], 'derrière le groupe, il reste');
		$this->assertEquals($kept, $erased['beside'], 'à côté du cadre, il reste');
		$this->assertEquals($kept, $erased['below'], 'au pied de l\'objectif, sous le cadre, il reste');
		$this->assertEquals(array_replace($kept, ['tractor' => FALSE, 'trailer' => FALSE]), $erased['hauled'], 'le tracteur part avec sa remorque, même hors du cadre');
		$this->assertTrue($erased['smokeOnly'] !== NULL, 'il y a une place où le pot seul entre dans le cadre');
		$this->assertTrue($erased['smokeVan'], 'à cette place, la camionnette reste');
		$this->assertFalse($erased['smokeTractor'], 'et le tracteur part, pour sa fumée');
		$this->assertEquals(array_replace($kept, ['pallet' => FALSE]), $erased['loadFramed'], 'un chargement seul dans le cadre part');
		$this->assertEquals($kept, $erased['loadBehind'], 'derrière le groupe, il reste');
		$this->assertEquals(array_replace($kept, ['tractor' => FALSE, 'trailer' => FALSE, 'pallet' => FALSE]), $erased['loadOnErased'], 'posé sur un véhicule qui part, il part avec lui, même hors du cadre');
		$this->assertEquals($kept, $erased['loadOnKept'], 'posé sur un véhicule qui reste, hors du cadre, il reste');
		$this->assertTrue($erased['again'], 'à la relecture, ce qui ne gêne plus revient');
		$this->assertEquals(['tractor' => TRUE, 'trailer' => TRUE, 'erased' => 0], $erased['closed'], 'la fermeture rend ce que la photo avait effacé');

	}

	/**
	 * La silhouette d'une boite contre le cadre. Toute dans le cadre ou à cheval sur lui, elle y tombe. Au-delà d'un même
	 * bord, ou derrière l'objectif, non. Près d'un coin du cadre, sans être au-delà d'aucun bord, elle n'y tombe que si elle
	 * couvre ce coin. Coupée par le plan de l'objectif, elle se lit contre les bords, sans se projeter à l'envers.
	 */
	public function testABoxIsFramedByItsSilhouette(): void {

		$framed = $this->run('
			const views = (depth, ...points) => points.map(([x, y]) => [x * depth, y * depth, depth]);

			emit({
				inside: TownPhoto.isFramed(views(10, [-.2, -.2], [.2, -.2], [.2, .2], [-.2, .2])),
				astride: TownPhoto.isFramed(views(10, [.8, 0], [1.4, 0], [1.4, .2], [.8, .2])),
				around: TownPhoto.isFramed(views(10, [-3, -3], [3, -3], [3, 3], [-3, 3])),
				beyond: TownPhoto.isFramed(views(10, [1.1, 0], [1.4, 0], [1.4, .2], [1.1, .2])),
				behind: TownPhoto.isFramed(views(-10, [0, 0], [.1, 0], [.1, .1])),
				cornerMissed: TownPhoto.isFramed(views(10, [1.2, .9], [.9, 1.2], [1.2, 1.2])),
				cornerCovered: TownPhoto.isFramed(views(10, [1.1, .5], [.5, 1.1], [1.1, 1.1])),
				cut: TownPhoto.isFramed([[6, 2.5, 5], [6, -2, 5], [-20, 2.5, -1]]),
				cutBeyond: TownPhoto.isFramed([[20, -1, -1], [20, -1, 5], [21, -1, 5], [21, -1, -1]])
			});
		');

		$this->assertTrue($framed['inside'], 'toute dans le cadre, elle y tombe');
		$this->assertTrue($framed['astride'], 'à cheval sur un bord aussi');
		$this->assertTrue($framed['around'], 'et plus grande que lui aussi');
		$this->assertFalse($framed['beyond'], 'au-delà d\'un même bord, non');
		$this->assertFalse($framed['behind'], 'derrière l\'objectif, non');
		$this->assertFalse($framed['cornerMissed'], 'près d\'un coin qu\'elle ne couvre pas, non, sans être au-delà d\'aucun bord');
		$this->assertTrue($framed['cornerCovered'], 'si elle couvre le coin, oui');
		$this->assertTrue($framed['cut'], 'coupée par le plan de l\'objectif, elle tombe dans le cadre, là où sa projection à l\'envers tomberait à côté');
		$this->assertFalse($framed['cutBeyond'], 'sauf au-delà d\'un même bord');

	}

	/**
	 * Une année de vrais véhicules devant la table du bourg, au dixième de jour de scène, relue sur la géométrie posée et non
	 * sur le critère : le tracteur passe devant le groupe, et à aucun instant il ne reste, après l'effacement, ni véhicule ni
	 * chargement dans le cadre avant le fond du groupe, ni pot qui fume. Sans l'effacement, ce même contrôle en voit.
	 */
	public function testNothingStandsBeforeTheGroupOverTheYear(): void {

		$year = $this->run('
			const { vehicles, mount } = await rolling();
			mount();

			const { town } = stage(false);
			town.vehicles = vehicles;

			const photo = new TownPhoto(town, anchors);
			photo.take(false);

			const count = standing(photo, vehicles);

			const end = 12 * TownScene.MONTH;
			const steps = Math.floor(end * 10);
			const seen = { erased: 0, kept: { groups: 0, loads: 0 }, without: { groups: 0, loads: 0 }, smoking: 0, smokingWithout: 0, tractorErased: 0 };

			for(let step = 0; step <= steps; step++) {

				const time = step / 10;
				town.time = time;

				vehicles.erase([]);
				vehicles.update(time);

				const without = count();
				seen.without.groups += without.groups;
				seen.without.loads += without.loads;

				const smoke = vehicles.getRolling(time);
				const smokingBefore = (smoke !== null && smoke[0] > TownDecor.ROLLING);

				photo.eraseCrossing();

				const tractorErased = (vehicles.groups.tractor[0].visible === false);
				seen.erased += (vehicles.erased.length > 0);
				seen.tractorErased += tractorErased;
				seen.smokingWithout += (tractorErased && smokingBefore);
				seen.smoking += (tractorErased && vehicles.getRolling(time) !== null);

				vehicles.update(time);

				const kept = count();
				seen.kept.groups += kept.groups;
				seen.kept.loads += kept.loads;

			}

			photo.close();

			emit({ ...seen, afterClose: vehicles.erased.length, tractorBack: vehicles.groups.tractor[0].visible });
		');

		$this->assertTrue($year['tractorErased'] > 0, 'sur l\'année, le tracteur tombe devant le groupe ('.$year['tractorErased'].' instants)');
		$this->assertTrue($year['without']['groups'] > 0, 'et le contrôle le voit sans l\'effacement ('.$year['without']['groups'].' instants)');
		$this->assertTrue($year['smokingWithout'] > 0, 'en fumant, par moments ('.$year['smokingWithout'].' instants)');
		$this->assertEquals(['groups' => 0, 'loads' => 0], $year['kept'], 'après l\'effacement, à aucun instant de ce plan, ni véhicule ni chargement devant le groupe');
		$this->assertEquals(0, $year['smoking'], 'et aucun pot effacé ne fume');
		$this->assertEquals(0, $year['afterClose'], 'la fermeture rend tout');
		$this->assertTrue($year['tractorBack'], 'le tracteur compris');

	}

	/**
	 * La paire se charge après le clic : les véhicules montés à n'importe quelle image de la photo, à celle du tir et carte
	 * ouverte compris, ne laissent rien devant le groupe, ni à la fermeture rien d'effacé.
	 */
	public function testWhatMountsBeforeTheShotStepsAsideToo(): void {

		$mounted = $this->run('
			const crossing = async () => {

				const { vehicles, mount } = await rolling();
				mount();

				const { town } = stage(false);
				town.vehicles = vehicles;

				const photo = new TownPhoto(town, anchors);
				photo.take(false);

				const count = standing(photo, { groups: { tractor: vehicles.groups.tractor }, getLoads: () => [] });

				for(let step = 0; step < 12 * TownScene.MONTH * 10; step++) {

					town.time = step / 10;

					vehicles.update(town.time);

					const objects = photo.getCrossing(THREE, town.people.posing.places, photo.taken.forward);

					if(count().groups > 0 && objects.some(object => vehicles.getLoads().includes(object))) {
						return town.time;
					}

				}

				return null;

			};

			const time = await crossing();
			const frames = [0, 600, 1200, 1500, 1600, 1700, 1800];

			const play = async mountAt => {

				const { vehicles, mount } = await rolling();
				const { town } = stage(true);
				town.vehicles = vehicles;
				town.time = time;

				const photo = new TownPhoto(town, anchors);
				photo.take(false);

				const count = standing(photo, vehicles);
				let isMounted = false;

				for(const now of frames) {

					if(now === mountAt) {
						mount();
						isMounted = true;
					}

					photo.update(now);

					// Ce que `TownScene.frame()` joue après la photo, sauf au tir, qui part avant
					if(isMounted && photo.taken.shot === false) {
						vehicles.update(time);
					}

				}

				const shot = { shot: photo.taken.shot, tractor: vehicles.groups.tractor[0].visible, rolling: vehicles.getRolling(time), kept: count() };

				photo.close();
				vehicles.update(time);

				return { ...shot, afterClose: vehicles.erased.length, tractorBack: vehicles.groups.tractor[0].visible };

			};

			const result = { time };

			for(const now of [0, 600, 1600, 1700, 1800]) {
				result[now] = await play(now);
			}

			emit(result);
		');

		$this->assertTrue($mounted['time'] !== NULL, 'sur ce plan, le tracteur chargé passe devant le groupe');

		foreach([0, 600, 1600, 1700, 1800] as $now) {

			$this->assertTrue($mounted[$now]['shot'], 'la photo part, véhicules montés à '.$now.' ms');
			$this->assertFalse($mounted[$now]['tractor'], 'sans le tracteur, monté à '.$now.' ms');
			$this->assertEquals(NULL, $mounted[$now]['rolling'], 'ni sa fumée, monté à '.$now.' ms');
			$this->assertEquals(['groups' => 0, 'loads' => 0], $mounted[$now]['kept'], 'rien devant le groupe, monté à '.$now.' ms');
			$this->assertEquals(0, $mounted[$now]['afterClose'], 'la fermeture rend tout, monté à '.$now.' ms');
			$this->assertTrue($mounted[$now]['tractorBack'], 'le tracteur compris, monté à '.$now.' ms');

		}

	}

	/**
	 * `TownPhoto.compose()` retourne les lignes, garde chaque canal à sa place, et pose sur le ciel ce que le canevas laisse
	 * passer : rien d'un pixel opaque, tout d'un pixel vide, et d'un pixel à moitié couvert, sa couleur déjà multipliée par
	 * son opacité, plus ce qui reste du ciel. L'image sort opaque.
	 */
	public function testThePixelsAreComposedOnTheSky(): void {

		$composed = $this->run('
			const pixels = new Uint8Array([200, 100, 50, 255, 0, 0, 0, 0, 100, 50, 25, 128, 10, 20, 30, 255]);
			const target = new Uint8ClampedArray(16);

			TownPhoto.compose(pixels, 2, 2, 0xcfe6f2, target);

			emit([...target]);
		');

		$this->assertEquals([
			203, 165, 146, 255, 10, 20, 30, 255,
			200, 100, 50, 255, 207, 230, 242, 255
		], $composed, 'la ligne lue en dernier passe en haut, à moitié couverte puis opaque, et celle lue en premier en bas, opaque puis vide');

	}

	/**
	 * Tant que des convives restent à attabler sur leur avatar, `TownPeople.seat()` les nomme dans `seating`, qui se vide au
	 * dernier ; un convive qui ne s'attable pas ne prive pas les suivants de leur tour.
	 */
	public function testSeatingNamesTheGuestsLeftToSeat(): void {

		$seating = $this->run('
			const people = Object.assign(Object.create(TownPeople.prototype), {
				seating: [],
				figures: {},
				avatars: { closed: false, loaded: {} },
				assembleAvatar: (loaded, avatar) => {
					if(avatar === "broken") {
						throw new Error("avatar");
					}
					return avatar;
				},
				place(role) { this.figures[role] = {}; }
			});

			const turns = [];
			const tick = () => new Promise(resolve => setTimeout(resolve));
			const caught = [];

			process.on("uncaughtException", error => caught.push(error.message));

			people.seat({}, [["guestFirst", "a"], ["guestSecond", "broken"], ["guestThird", "c"]]);
			turns.push([...people.seating]);

			for(let turn = 0; turn < 3; turn++) {
				await tick();
				turns.push([...people.seating]);
			}

			emit({ turns, seated: Object.keys(people.figures), caught });
		');

		$this->assertEquals([
			['guestFirst', 'guestSecond', 'guestThird'],
			['guestSecond', 'guestThird'],
			['guestThird'],
			[]
		], $seating['turns'], 'chaque tour nomme les convives qui restent à attabler, et le dernier vide la liste');
		$this->assertEquals(['guestFirst', 'guestThird'], $seating['seated'], 'un convive qui ne s\'attable pas laisse les suivants s\'attabler');
		$this->assertEquals(['avatar'], $seating['caught'], 'et son erreur se lève à son tour');

	}

	/**
	 * L'appareil cliqué pendant que la table se remplit arme la photo : la caméra glisse vers le groupe tout de suite, avec le
	 * convive qui reste à attabler dans son cadre, mais personne ne quitte sa place et rien ne se rend, et le voile montre
	 * l'attente au curseur. Un second clic ne relance rien. Au dernier convive attablé, chacun marche 1,2 s, tient sa pose
	 * 0,4 s, et la photo se prend, lui compris.
	 */
	public function testThePhotoWaitsForTheLastGuest(): void {

		$waited = $this->run('
			const round = value => Math.round(value * 1000) / 1000;
			const { town, calls, renders, elements, seat } = stage(true);
			const photo = new TownPhoto(town, anchors);
			const veil = () => elements.findLast(element => element.className === "town-photo");

			const before = [photo.isWaiting(town.decor.photoCamera.root)];
			town.people.seating = ["guestFourth"];
			before.push(photo.isWaiting(town.decor.photoCamera.root), photo.isWaiting(town.decor.models.barbecue.root));

			photo.take(false);

			const armed = { places: Object.keys(town.people.posing.places), cursor: veil().style.cursor, paused: (town.playing === false) };
			const shares = [];

			for(const now of [0, 600, 1200, 1800]) {
				photo.update(now);
				shares.push([town.people.posing.share, renders.length]);
			}

			armed.eye = town.camera.position.toArray().map(round);
			armed.to = photo.taken.to.position.toArray().map(round);

			const start = photo.taken.start;
			photo.take(false);
			town.camera.updateMatrixWorld();
			town.decor.photoCamera.root.updateMatrixWorld(true);
			const lens = photo.center.clone().project(town.camera);
			veil().fire("click", { target: { closest: () => null }, point: [lens.x, lens.y] });
			armed.onCamera = photo.isTaken();
			photo.update(2400);
			armed.again = { start: photo.taken.start, plays: calls.filter(([name]) => name === "play").length, veils: elements.filter(element => element.className === "town-photo").length };
			armed.start = start;

			seat("guestFourth");

			for(const now of [3000, 3600, 4200, 4600, 4700]) {
				photo.update(now);
				shares.push([town.people.posing.share, renders.length]);
			}

			emit({
				before,
				armed,
				shares,
				after: photo.isWaiting(town.decor.photoCamera.root),
				cursor: veil().style.cursor,
				places: Object.keys(town.people.posing.places),
				card: elements.filter(element => element.className === "util-card town-photo-card").length
			});
		');

		$this->assertEquals([FALSE, TRUE, FALSE], $waited['before'], 'l\'appareil n\'attend que pendant que la table se remplit, et lui seul');
		$this->assertEquals(['guestFirst', 'guestSecond', 'guestThird', 'guestFourth'], $waited['armed']['places'], 'le convive qui reste à attabler a sa place sur la photo');
		$this->assertEquals('progress', $waited['armed']['cursor'], 'le voile montre l\'attente au curseur');
		$this->assertTrue($waited['armed']['paused'], 'la lecture s\'arrête dès le clic');
		$this->assertEquals($waited['armed']['to'], $waited['armed']['eye'], 'la caméra se pose face au groupe pendant que la table se remplit');
		$this->assertEquals($waited['armed']['start'], $waited['armed']['again']['start'], 'un second clic ne relance pas le glissé');
		$this->assertTrue($waited['armed']['onCamera'], 'et, retombé sur l\'appareil à travers le voile, n\'annule pas l\'attente');
		$this->assertEquals(1, $waited['armed']['again']['plays'], 'ni l\'arrêt de la lecture');
		$this->assertEquals(1, $waited['armed']['again']['veils'], 'ni le voile');
		$this->assertEquals([[0, 0], [0, 0], [0, 0], [0, 0], [0, 0], [.5, 0], [1, 0], [1, 0], [1, 2]], $waited['shares'], 'personne ne quitte sa place avant le dernier convive, puis chacun marche 1,2 s, tient sa pose 0,4 s, et la photo se prend à l\'image suivante');
		$this->assertEquals(['guestFirst', 'guestSecond', 'guestThird', 'guestFourth'], $waited['places'], 'le dernier convive est sur la photo');
		$this->assertFalse($waited['after'], 'la table au complet, l\'appareil n\'attend plus');
		$this->assertEquals('', $waited['cursor'], 'et le voile rend son curseur');
		$this->assertEquals(1, $waited['card'], 'la carte de la photo arrive');

	}

	/**
	 * Pris avant le montage des gens, le geste s'arme : la caméra part vers le groupe du plan, le voile montre l'attente, et rien
	 * ne se rend. Au montage, chacun marche et tient sa pose, et la photo se prend. Qui se monte après le clic s'efface s'il
	 * tombe dans le cadre, à chaque image, carte ouverte comprise, et qui en sort revient.
	 */
	public function testThePhotoWaitsForThePeopleToMount(): void {

		$waited = $this->run('
			const round = value => Math.round(value * 1000) / 1000;
			const { town, renders, elements } = stage(true);
			const { people } = town;
			const mounted = people.figures;
			const late = { stranger: mounted.stranger };
			const photo = new TownPhoto(town, anchors);
			const veil = () => elements.findLast(element => element.className === "town-photo");

			people.figures = {};
			people.figure = null;

			const before = photo.isWaiting(town.decor.photoCamera.root);

			photo.take(false);

			const armed = { places: Object.keys(people.posing.places), cursor: veil().style.cursor, paused: (town.playing === false) };
			const shares = [];

			for(const now of [0, 600, 1200, 1800]) {
				photo.update(now);
				shares.push([people.posing.share, renders.length]);
			}

			armed.eye = town.camera.position.toArray().map(round);
			armed.to = photo.taken.to.position.toArray().map(round);

			photo.take(false);
			armed.taken = photo.isTaken();

			// `TownPeople.mount()`, entre deux images : il pose sa fabrique et ceux de la paire, sauf l\'étranger, monté plus tard
			people.figure = {};
			people.figures = Object.fromEntries(Object.entries(mounted).filter(([role]) => role !== "stranger"));

			for(const now of [2400, 3000, 3600]) {
				photo.update(now);
				shares.push([people.posing.share, renders.length]);
			}

			people.figures.stranger = late.stranger;
			const fresh = late.stranger.body.root.visible;

			for(const now of [4000, 4100]) {
				photo.update(now);
				shares.push([people.posing.share, renders.length]);
			}

			const shot = { render: renders[0].stranger, card: elements.filter(element => element.className === "util-card town-photo-card").length, cursor: veil().style.cursor };

			// Carte ouverte : qui sort du cadre revient, et qui y arrive s\'efface
			const walker = people.figures.walker.body.root;
			const away = late.stranger.body.root.position.x;
			late.stranger.body.root.position.x = walker.position.x;
			walker.position.x = away;
			photo.update(4200);

			const card = { stranger: late.stranger.body.root.visible, walker: walker.visible };

			photo.close();

			emit({
				before,
				armed,
				shares,
				fresh,
				shot,
				card,
				closed: [late.stranger.body.root.visible, walker.visible]
			});
		');

		$this->assertTrue($waited['before'], 'avant le montage, l\'appareil montre l\'attente');
		$this->assertEquals(['guestFirst', 'guestSecond', 'guestThird', 'guestFourth'], $waited['armed']['places'], 'la vue se pose sur chaque convive du plan, sans corps encore');
		$this->assertEquals('progress', $waited['armed']['cursor'], 'le voile montre l\'attente au curseur');
		$this->assertTrue($waited['armed']['paused'], 'la lecture s\'arrête dès le clic');
		$this->assertTrue($waited['armed']['taken'], 'un second clic ne perd pas le geste');
		$this->assertEquals($waited['armed']['to'], $waited['armed']['eye'], 'la caméra se pose face au groupe pendant que les gens se montent');
		$this->assertEquals([[0, 0], [0, 0], [0, 0], [0, 0], [0, 0], [.5, 0], [1, 0], [1, 0], [1, 2]], $waited['shares'], 'rien ne se rend avant le montage, puis chacun marche 1,2 s, tient sa pose 0,4 s, et la photo se prend à l\'image suivante');
		$this->assertTrue($waited['fresh'], 'l\'étranger arrive visible, monté après le clic');
		$this->assertFalse($waited['shot']['render'], 'et la photo se rend sans lui');
		$this->assertEquals(1, $waited['shot']['card'], 'la carte de la photo arrive');
		$this->assertEquals('', $waited['shot']['cursor'], 'et le voile a rendu son curseur');
		$this->assertEquals(['stranger' => TRUE, 'walker' => FALSE], $waited['card'], 'carte ouverte, qui sort du cadre revient, qui y arrive s\'efface');
		$this->assertEquals([TRUE, TRUE], $waited['closed'], 'la fermeture rend chacun');

	}

	/**
	 * Tout ce qui fait échouer `TownScene.populate()`, lecture coupée, fabrique ou montage qui lève, ferme la photo armée et rend
	 * la scène, sans rien rendre, et la suivante ne s'arme pas. Sans échec, rien ne se ferme, et une lecture sans réponse laisse
	 * l'attente, qu'un clic ferme.
	 */
	public function testAMountThatFailsGivesTheSceneBack(): void {

		$failed = $this->run('
			const logged = [];
			console.error = error => logged.push(error.message);

			const tick = () => new Promise(resolve => setTimeout(resolve));

			SceneCrew.prepare = () => Promise.resolve(null);

			const populate = ({ bake = () => Promise.resolve({}), figure = () => Promise.resolve({ geometry: { sceneCreateGeometry: () => ({}) }, figure: { sceneCreateFigure: () => ({}) } }), mount = () => {}, balloon = () => {}, lookOut = () => {} }) => {

				const { town, renders, elements } = stage(true);
				const reads = [];

				SceneLoader.loadBake = (target, name) => { reads.push(name); return bake(name); };
				SceneLoader.loadFigure = () => { reads.push("figure"); return figure(); };

				const photo = new TownPhoto(town, anchors);

				Object.assign(town, {
					photo,
					closed: false,
					payload: { team: [] },
					balloon: { ...town.balloon, mount: balloon },
					decor: { ...town.decor, lookOut }
				});

				town.people.figures = {};
				town.people.figure = null;
				town.people.mount = () => mount(town.people);

				return { town, renders, elements, reads, photo, start: () => TownScene.prototype.populate.call(town) };

			};

			const armed = async options => {

				const { town, renders, elements, reads, photo, start } = populate(options);

				photo.update(0);
				photo.take(false);
				const veil = elements.findLast(element => element.className === "town-photo");

				start();
				photo.update(16);
				const waiting = photo.isTaken();

				await tick();
				photo.update(32);

				const closed = {
					taken: photo.isTaken(),
					posing: town.people.posing,
					eye: town.camera.position.toArray(),
					playing: town.playing,
					enabled: town.controls.enabled,
					veil: veil.removed,
					renders: renders.length,
					waiting: photo.isWaiting(town.decor.photoCamera.root),
					reads: reads.length
				};

				photo.take(false);
				closed.again = photo.isTaken();

				return { waiting, closed };

			};

			const refuse = name => Promise.reject(new Error(name));
			const raises = name => () => { throw new Error(name); };

			const cases = {
				scene: await armed({ bake: name => (name === "scene") ? refuse(name) : Promise.resolve({}) }),
				town: await armed({ bake: name => (name === "town") ? refuse(name) : Promise.resolve({}) }),
				figure: await armed({ figure: () => refuse("figure") }),
				factory: await armed({ figure: () => Promise.resolve({ geometry: { sceneCreateGeometry: () => ({}) }, figure: { sceneCreateFigure: raises("factory") } }) }),
				mount: await armed({ mount: people => { people.figure = {}; throw new Error("mount"); } }),
				// Les gens sont montés, et la photo se ferme quand même : `populate()` ne distingue pas ses étapes
				balloon: await armed({ mount: people => { people.figure = {}; }, balloon: raises("balloon") }),
				lookOut: await armed({ mount: people => { people.figure = {}; }, lookOut: raises("lookOut") })
			};

			// Un échec qui devance le clic : rien ne s\'arme
			const early = populate({ figure: () => refuse("figure") });
			early.start();
			await tick();
			early.photo.take(false);

			// Sans échec, le montage se fait et la photo reste
			const mounted = populate({ mount: people => { people.figure = {}; } });
			mounted.photo.take(false);
			mounted.start();
			await tick();

			// Une lecture sans réponse laisse l\'attente, qu\'un clic ferme
			const silent = populate({ figure: () => new Promise(() => {}) });
			silent.photo.take(false);
			const silentVeil = silent.elements.findLast(element => element.className === "town-photo");
			silent.start();
			await tick();
			const silentWaiting = silent.photo.isTaken();
			silentVeil.fire("click", { target: { closest: () => null } });

			emit({
				cases,
				early: early.photo.isTaken(),
				mounted: { taken: mounted.photo.isTaken(), renders: mounted.renders.length },
				silent: { waiting: silentWaiting, clicked: silent.photo.isTaken() },
				logged
			});
		');

		foreach(['scene' => 'la paire commune', 'town' => 'la paire du bourg', 'figure' => 'les modules des personnages', 'factory' => 'la fabrique', 'mount' => 'le montage', 'balloon' => 'la montgolfière', 'lookOut' => 'la personne de la fenêtre'] as $key => $label) {

			$this->assertTrue($failed['cases'][$key]['waiting'], 'la photo attend tant que '.$label.' n\'a pas échoué');

			$closed = $failed['cases'][$key]['closed'];

			$this->assertFalse($closed['taken'], $label.' en échec ferme la photo');
			$this->assertEquals(NULL, $closed['posing'], 'chacun reprend le tour de l\'instant');
			$this->assertEquals([0, 30, 60], $closed['eye'], 'la caméra rend sa vue');
			$this->assertTrue($closed['playing'], 'la lecture reprend');
			$this->assertTrue($closed['enabled'], 'la souris reprend la caméra');
			$this->assertTrue($closed['veil'], 'le voile se retire');
			$this->assertEquals(0, $closed['renders'], 'et rien ne se rend');
			$this->assertFalse($closed['waiting'], 'l\'appareil ne montre plus d\'attente');
			$this->assertFalse($closed['again'], 'et un nouveau clic n\'arme plus rien');
			$this->assertEquals(3, $closed['reads'], 'et la photo ne relit rien de ce que populate() a lu');

		}

		$this->assertEquals(['scene', 'town', 'figure', 'factory', 'mount', 'balloon', 'lookOut', 'figure'], $failed['logged'], 'chaque échec reste journalisé');
		$this->assertFalse($failed['early'], 'un échec avant le clic empêche la photo de s\'armer');
		$this->assertEquals(['taken' => TRUE, 'renders' => 0], $failed['mounted'], 'sans échec, rien ne se ferme ni ne se rend à la place de la photo');
		$this->assertEquals(['waiting' => TRUE, 'clicked' => FALSE], $failed['silent'], 'une lecture sans réponse laisse l\'attente, et un clic la ferme');

	}

	/**
	 * Le pointeur sur l'appareil montre l'attente tant que la table se remplit, puis la rend ; ailleurs, rien ne change.
	 */
	public function testThePointerOnTheCameraShowsTheWait(): void {

		$cursors = $this->run('
			const { town } = stage(true);
			const photo = new TownPhoto(town, anchors);
			const toggle = () => {};
			const scene = Object.assign(Object.create(TownScene.prototype), {
				photo,
				hoverPoint: {},
				hovered: null,
				aimed: town.decor.photoCamera.root,
				getAim() { return { target: null, gesture: { object: this.aimed, passes: false } }; },
				renderer: { domElement: { style: { cursor: "" } } },
				pig: { element: { classList: { toggle } } },
				places: { getElements: () => [] },
				quay: { getElements: () => [] },
				stall: { hover() {} },
				hoverVeil: {}
			});
			const look = () => { scene.hover(); return scene.renderer.domElement.style.cursor; };

			town.people.seating = ["guestFourth"];
			const waiting = look();
			scene.aimed = town.decor.models.barbecue.root;
			const elsewhere = look();
			scene.aimed = town.decor.photoCamera.root;
			look();
			town.people.seating = [];
			const seated = look();

			emit({ waiting, elsewhere, seated });
		');

		$this->assertEquals('progress', $cursors['waiting'], 'sur l\'appareil, pendant que la table se remplit, le curseur montre l\'attente');
		$this->assertEquals('', $cursors['elsewhere'], 'ailleurs, il ne la montre pas');
		$this->assertEquals('', $cursors['seated'], 'la table au complet, il la rend');

	}

	/**
	 * Échap ou un clic sur la scène pendant l'attente l'annulent : la caméra rend sa vue, la lecture reprend, le focus revient,
	 * et le dernier convive attablé ne déclenche plus rien. Un convive que son avatar n'attable pas perd sa place.
	 */
	public function testTheWaitIsCancelledByEscapeOrAClick(): void {

		$cancelled = $this->run('
			const cancel = (keyboard, gesture) => {

				const { town, renders, elements, seat } = stage(true);
				const photo = new TownPhoto(town, anchors);

				town.people.seating = ["guestFourth"];
				photo.take(keyboard);

				const veil = elements.findLast(element => element.className === "town-photo");

				const listeners = {};
				const scene = Object.assign(Object.create(TownScene.prototype), {
					container: { addEventListener: (name, listener) => { listeners[name] = listener; }, focus() {} },
					photo
				});
				scene.bindKeys(undefined);

				photo.update(0);
				photo.update(600);
				const waiting = [town.people.posing.share, veil.style.cursor];

				if(gesture === "escape") {
					listeners.keydown({ code: "Escape", target: { closest: () => null, matches: () => false }, preventDefault() {} });
				} else {
					veil.fire("click", { target: { closest: () => null } });
				}

				seat("guestFourth");
				photo.update(1200);
				photo.update(3000);

				return {
					waiting,
					taken: photo.isTaken(),
					posing: town.people.posing,
					eye: town.camera.position.toArray(),
					playing: town.playing,
					enabled: town.controls.enabled,
					renders: renders.length,
					focus: (document.focused === photo.button) ? "button" : ((document.focused?.className === "container") ? "container" : null)
				};

			};

			// Un convive que son avatar n\'attable pas sort de la liste sans corps
			const { town, elements } = stage(true);
			const photo = new TownPhoto(town, anchors);
			town.people.seating = ["guestFourth"];
			photo.take(false);
			photo.update(0);
			town.people.seating = [];
			photo.update(16);

			emit({ escape: cancel(true, "escape"), click: cancel(false, "click"), lost: Object.keys(town.people.posing.places) });
		');

		foreach(['escape' => 'Échap', 'click' => 'un clic sur la scène'] as $key => $label) {

			$closed = $cancelled[$key];

			$this->assertEquals([0, 'progress'], $closed['waiting'], $label.' pendant l\'attente');
			$this->assertFalse($closed['taken'], 'l\'annule');
			$this->assertEquals(NULL, $closed['posing'], 'chacun reprend le tour de l\'instant');
			$this->assertEquals([0, 30, 60], $closed['eye'], 'la caméra rend sa vue');
			$this->assertTrue($closed['playing'], 'la lecture reprend');
			$this->assertTrue($closed['enabled'], 'la souris reprend la caméra');
			$this->assertEquals(0, $closed['renders'], 'et le dernier convive attablé ne déclenche plus la photo');

		}

		$this->assertEquals('button', $cancelled['escape']['focus'], 'au clavier, le focus revient au bouton de l\'appareil');
		$this->assertEquals('container', $cancelled['click']['focus'], 'à la souris, à la scène');
		$this->assertEquals(['guestFirst', 'guestSecond', 'guestThird'], $cancelled['lost'], 'un convive que son avatar n\'attable pas perd sa place sur la photo');

	}

	/**
	 * Le cadre tient le groupe au milieu de la photo, la perspective comprise : un barbecue devant à gauche et le bout d'une
	 * table loin à droite touchent chacun leur bord à `AIR` près, et le bas du groupe se pose sur la marge du bas, la place qui reste
	 * allant au-dessus de lui. La table tournée compte par ses propres coins.
	 */
	public function testThePhotoHoldsTheGroupInTheMiddle(): void {

		$framed = $this->run('
			const forward = new THREE.Vector3(0, -Math.sin(14 * Math.PI / 180), -Math.cos(14 * Math.PI / 180));
			const points = [[-4, 0, 3], [-4, 1, 3], [5, 0, -3], [5, 2.6, -3], [0, 2.6, -2], [0, 0, 2.5]].map(point => new THREE.Vector3(...point));
			const { position, target } = TownPhoto.getFraming(THREE, forward, points, 1.5);
			const lens = new THREE.PerspectiveCamera(TownScene.FOV, 1.5);
			lens.position.copy(position);
			lens.lookAt(target);
			lens.updateMatrixWorld();
			const projected = points.map(point => point.clone().project(lens));
			const round = value => Math.round(value * 1000) / 1000;
			emit({
				x: [round(Math.min(...projected.map(point => point.x))), round(Math.max(...projected.map(point => point.x)))],
				y: [round(Math.min(...projected.map(point => point.y))), round(Math.max(...projected.map(point => point.y)))],
				edge: round(1 - 2 * TownPhoto.AIR),
				ground: round(target.y),
				table: (() => {
					const { town } = stage(true);
					const center = town.decor.models["table-pique-nique"].root.position;
					return new TownPhoto(town, anchors).getTablePoints(THREE).map(point => round(point.distanceTo(center)));
				})()
			});
		');

		$edge = $framed['edge'];
		$x = $framed['x'];
		$y = $framed['y'];

		$this->assertEquals(0.0, round($x[0] + $x[1], 2), 'le groupe est au milieu de la largeur');
		$this->assertEquals(round(-$edge, 2), round($y[0], 2), 'et a les pieds sur la marge du bas');
		$this->assertEquals(round($edge, 2), round(max($x[1], $y[1]), 2), 'il touche le cadre à AIR près sur l\'axe qui le borne');
		$this->assertTrue($x[1] <= $edge + 0.001 and $y[1] <= $edge + 0.001, 'sans en sortir');
		$this->assertEquals(0.0, (float)$framed['ground'], 'la cible est au sol');
		$this->assertEquals(array_fill(0, 8, round(sqrt(2 ** 2 + 0.5 ** 2 + 1 ** 2), 3)), $framed['table'], 'les coins de la table tournée sont les siens, pas ceux de la boite du monde');

	}

	/**
	 * L'appareil se vise sur 12 px de l'écran au moins : de loin, la boule qui l'entoure garde ce diamètre, et le rayon qui
	 * passe à 5 px de son centre la touche, à 7 px non ; de près, elle n'est pas plus grande que lui.
	 */
	public function testTheCameraIsAimedOnTwelvePixelsAtLeast(): void {

		$aimed = $this->run('
			const { town } = stage(true);
			const photo = new TownPhoto(town, anchors);
			const raycaster = new THREE.Raycaster();

			const look = distance => {

				town.camera.position.copy(photo.center).add(new THREE.Vector3(0, 0, distance));
				town.camera.lookAt(photo.center);
				town.camera.updateMatrixWorld();
				photo.update(0);
				photo.aim.updateMatrixWorld(true);

				const pixel = 2 * distance * Math.tan(town.camera.fov * Math.PI / 360) / town.size.height;
				const radius = photo.aim.getWorldScale(new THREE.Vector3()).x;
				const hits = [5, 7].map(offset => {
					raycaster.setFromCamera(new THREE.Vector2(0, 2 * offset / town.size.height), town.camera);
					return raycaster.intersectObject(photo.aim).length > 0;
				});

				return { diameter: Math.round(2 * radius / pixel * 1000) / 1000, radius: Math.round(radius * 1e6) / 1e6, hits };

			};

			emit({ far: look(60), near: look(.2), reach: Math.round(photo.reach * 1e6) / 1e6 });
		');

		$this->assertEquals(12, $aimed['far']['diameter'], 'de loin, la cible fait 12 px');
		$this->assertEquals([TRUE, FALSE], $aimed['far']['hits'], 'un clic à 5 px du centre touche l\'appareil, à 7 px non');
		$this->assertEquals($aimed['reach'], $aimed['near']['radius'], 'de près, la cible a la taille de l\'appareil');
		$this->assertTrue($aimed['near']['hits'][0], 'et se touche encore');

	}

	/**
	 * Le bouton tenu au clavier se pose au-dessus de l'objectif, et reste dans le canevas où que l'appareil soit à l'écran :
	 * sur un téléphone, l'appareil près du bord gauche, centré sur lui, le bouton sortait de l'écran. Sur un bureau, il
	 * reste au-dessus de la barre de lecture et sous l'en-tête quand ils couvrent le canevas. Hors du focus, rien ne bouge.
	 */
	public function testTheKeyboardButtonStaysInTheCanvas(): void {

		$placed = $this->run('
			const { town } = stage(true);
			const photo = new TownPhoto(town, anchors);
			const frame = photo.label.element;
			const lens = photo.label.getWorldPosition(new THREE.Vector3());

			// Le cadre de la largeur du bouton à 360 px, son espace compris, et le bouton seul, à leur taille rendue, fractionnaire
			// comme à 1468, où l\'espace vaut 11,25 px : `offsetWidth` et `offsetHeight` l\'arrondissent
			const [width, height, button] = [235.3, 66.5, 44];
			[frame.offsetWidth, frame.offsetHeight, photo.button.offsetHeight] = [235, 67, 44];
			frame.getBoundingClientRect = () => ({ width, height });
			photo.button.getBoundingClientRect = () => ({ width: 217.3, height: button });

			// La caméra regarde droit devant elle, à 10 m de l\'objectif, qu\'elle montre au point `[x, y]` de l\'écran, compté de
			// -1 à 1 depuis son centre
			const look = (size, [x, y]) => {

				town.size = size;
				town.camera.aspect = size.width / size.height;
				town.camera.updateProjectionMatrix();

				const half = 10 * Math.tan(town.camera.fov * Math.PI / 360);
				town.camera.position.set(lens.x - x * half * town.camera.aspect, lens.y - y * half, lens.z + 10);
				town.camera.lookAt(town.camera.position.x, town.camera.position.y, lens.z);
				town.camera.updateMatrixWorld();

				photo.label.center.set(.5, .5);
				photo.update(0);

				const point = lens.clone().project(town.camera);
				const pointX = (point.x + 1) / 2 * size.width;
				const pointY = (1 - point.y) / 2 * size.height;
				const left = pointX - photo.label.center.x * width;
				const top = pointY - photo.label.center.y * height;
				const round = value => Math.round(value * 100) / 100;

				return { left: round(left), right: round(left + width), top: round(top), bottom: round(top + height), above: round(pointY - (top + height)), middle: round(left + width / 2 - pointX) };

			};

			const phone = { width: 332, height: 405, above: 0, below: 0 };
			const desk = { width: 1124, height: 652, above: 104, below: 66 };

			photo.button.fire("focus");

			const placed = {
				left: look(phone, [-.48, 0]),
				right: look(phone, [.9, 0]),
				middle: look(phone, [0, 0]),
				narrow: look({ width: 200, height: 405, above: 0, below: 0 }, [0, 0]),
				bar: look(desk, [0, -.92]),
				far: look(desk, [0, -20]),
				head: look(desk, [0, .9])
			};

			photo.button.fire("blur");
			placed.blurred = look(phone, [-.48, 0]);

			emit(placed);
		');

		foreach(['left' => 'gauche', 'right' => 'droit'] as $side => $edge) {
			$this->assertTrue($placed[$side]['left'] >= 0 and $placed[$side]['right'] <= 332, 'sur un téléphone, le bouton tient dans la largeur du canevas, l\'appareil près du bord '.$edge.' ('.$placed[$side]['left'].' à '.$placed[$side]['right'].')');
		}

		$this->assertEquals(0.0, (float)$placed['middle']['middle'], 'l\'appareil au milieu, le bouton est centré sur lui');
		$this->assertEquals(22.0, (float)$placed['middle']['above'], 'et son cadre finit la moitié du bouton au-dessus de l\'objectif');
		$this->assertEquals(0.0, (float)$placed['narrow']['left'], 'sur un canevas plus étroit que lui, il tient par sa gauche');
		$this->assertTrue($placed['bar']['bottom'] <= 652 - 66, 'sur un bureau, il reste au-dessus de la barre de lecture posée sur le canevas ('.$placed['bar']['bottom'].')');
		$this->assertTrue($placed['far']['bottom'] <= 652 - 66 + 0.01, 'y compris l\'objectif loin sous le canevas, où sa taille rendue compte et non celle qu\'arrondit offsetHeight ('.$placed['far']['bottom'].')');
		$this->assertTrue($placed['head']['top'] >= 104, 'et sous l\'en-tête ('.$placed['head']['top'].')');
		$this->assertEquals(0.0, (float)$placed['blurred']['middle'], 'hors du focus, il n\'est pas déplacé');

	}

	/**
	 * Quitter la page pendant une photo la libère sans rendre la scène : les commandes de la caméra partent avec elle, et
	 * une exception levée là priverait de leur tour les disposables de la scène qui suivent.
	 */
	public function testLeavingThePageDuringThePhotoReleasesIt(): void {

		$left = $this->run('
			const { town } = stage(true);
			const photo = new TownPhoto(town, anchors);
			const veil = () => document.created.findLast(element => element.className === "town-photo");

			photo.take(false);
			photo.show("png");
			town.controls.update = () => { throw new Error("commandes libérées"); };

			let threw = false;
			try {
				photo.dispose();
			} catch {
				threw = true;
			}

			emit({ threw, taken: photo.isTaken(), veil: veil().removed, revoked: stage.calls.filter(([name]) => name === "revoke").length });
		');

		$this->assertFalse($left['threw'], 'quitter la page pendant la photo ne lève pas');
		$this->assertFalse($left['taken'], 'la photo est libérée');
		$this->assertTrue($left['veil'], 'son voile retiré');
		$this->assertEquals(1, $left['revoked'], 'et son image rendue au navigateur');

	}

	/**
	 * Un clic sur le voile, hors de la carte, ferme la photo ; dans la carte, non. Au clavier, Échap la ferme, et Espace, qui
	 * bascule la lecture hors de la photo, ne la bascule pas pendant.
	 */
	public function testEscapeAndAClickBesideTheCardCloseThePhoto(): void {

		$closed = $this->run('
			const { town } = stage(true);
			const photo = new TownPhoto(town, anchors);
			const veil = () => document.created.findLast(element => element.className === "town-photo");

			photo.take(false);
			veil().fire("click", { target: { closest: selector => (selector === ".town-photo-card") ? {} : null } });
			const inside = photo.isTaken();
			veil().fire("click", { target: { closest: () => null } });
			const beside = photo.isTaken();

			// Les touches, lues par la scène sur son conteneur
			const keys = (taken, code) => {
				const calls = [];
				const listeners = {};
				const scene = Object.assign(Object.create(TownScene.prototype), {
					container: { addEventListener: (name, listener) => { listeners[name] = listener; }, focus() {} },
					photo: { isTaken: () => taken, close: () => calls.push("close") },
					playing: false,
					play: playing => calls.push(playing ? "play" : "pause")
				});
				scene.bindKeys(undefined);
				listeners.keydown({ code, target: { closest: () => null, matches: () => false }, preventDefault: () => calls.push("prevent") });
				return calls;
			};

			// Tab tourne entre les deux boutons de la carte, sans sortir du voile
			photo.take(true);
			photo.taken.posed = true;
			photo.show("png");
			const card = veil().children.find(element => element.className === "util-card town-photo-card");
			const [save, shut] = card.children.find(element => element.className === "town-photo-actions").children;
			const tab = shiftKey => {
				let prevented = false;
				veil().fire("keydown", { key: "Tab", shiftKey, preventDefault: () => { prevented = true; } });
				return [prevented, (document.focused === save) ? "save" : ((document.focused === shut) ? "close" : null)];
			};
			const trapped = [tab(false), tab(false), tab(true)];

			// `?sans=decor` coupe l\'appareil, son bouton du clavier compris
			const cut = new TownPhoto(stage(true, ["decor"]).town, anchors);

			emit({ inside, beside, escape: keys(true, "Escape"), space: keys(true, "Space"), free: keys(false, "Space"), idle: keys(false, "Escape"), trapped, cut: [cut.button, cut.aim] });
		');

		$this->assertTrue($closed['inside'], 'un clic dans la carte ne ferme pas la photo');
		$this->assertFalse($closed['beside'], 'un clic hors de la carte la ferme');
		$this->assertEquals(['prevent', 'close'], $closed['escape'], 'Échap ferme la photo');
		$this->assertEquals([], $closed['space'], 'Espace ne bascule pas la lecture pendant la photo');
		$this->assertEquals(['prevent', 'play'], $closed['free'], 'mais la bascule hors d\'elle');
		$this->assertEquals([], $closed['idle'], 'et Échap ne fait rien hors de la photo');
		$this->assertEquals([[TRUE, 'close'], [TRUE, 'save'], [TRUE, 'close']], $closed['trapped'], 'Tab et Maj+Tab tournent entre les deux boutons de la carte, sans sortir du voile');
		$this->assertEquals([NULL, NULL], $closed['cut'], '`?sans=decor` ne monte ni le bouton ni la cible de l\'appareil');

	}

	/**
	 * La photo s'enregistre sous « Équipe <structure> <exercice>.png », l'exercice nommé comme dans le reste de la compta : son
	 * année, ou ses deux années quand il est à cheval.
	 */
	public function testTheFileIsNamedAfterTheStructureAndTheYear(): void {

		$file = fn(string $start, string $end) => new \ReflectionMethod(TownUi::class, 'getTexts')->invoke(new TownUi(), new \structure\Structure(['name' => 'Les Jardins']), [
			'financialYear' => ['start' => $start, 'end' => $end, 'last' => $end, 'months' => [mb_substr($start, 0, 7)]],
			'treasury' => ['lowest' => ['date' => $start]]
		], new \Collection())['photo']['file'];

		$this->assertEquals('Équipe Les Jardins 2026.png', $file('2026-01-01', '2026-12-31'), 'un exercice civil se nomme par son année');
		$this->assertEquals('Équipe Les Jardins 2025 - 2026.png', $file('2025-07-01', '2026-06-30'), 'un exercice à cheval par ses deux années, séparées par des espaces insécables');

	}

	/**
	 * Joue un scénario sous node avec les fichiers du bourg servis, three, l'index de la paire du bourg (`baked`) et ses ancres (`anchors`), comme
	 * `TownScene.draw()` les passe, et rend ce qu'il émet. `stage(moving)` monte une scène de bouts de bois : une table au
	 * centre, une équipe de trois, un étranger au milieu du cadre et un marcheur à 200 m, une caméra de vue de départ à
	 * 30 m au-dessus et 60 m au sud de la table, et un rendu qui relève, à chaque appel, ce qu'il montre ; `document` relève
	 * les éléments créés, et ce qui a le focus.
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

				const load = file => readFileSync(directory + "/" + file);
				const baked = JSON.parse(load("accounting/town/static/model/models.json").toString("utf8"));
				const anchors = slug => baked.models[slug]?.anchors ?? null;

				// Un élément du DOM réduit à ce que la photo lit et écrit
				const document = {
					created: [],
					focused: null,
					get activeElement() { return document.focused; },
					addEventListener() {},
					createElement: tag => {
						const listeners = {};
						const element = {
							tag, className: "", children: [], removed: false, listeners, style: {},
							classList: { add() {}, remove() {}, toggle() {} },
							addEventListener: (name, listener) => { listeners[name] = listener; },
							fire: (name, event) => listeners[name](event),
							append: (...children) => element.children.push(...children),
							remove: () => { element.removed = true; },
							contains: other => (other === element || element.children.some(child => child.contains?.(other))),
							querySelectorAll: () => element.children.flatMap(child => [...((child.tag === "a" || child.tag === "button") ? [child] : []), ...(child.querySelectorAll?.() ?? [])]),
							focus: () => { document.focused = element; },
							matches: () => false,
							getContext: () => ({
								createImageData: (width, height) => ({ width, height, data: new Uint8ClampedArray(width * height * 4) }),
								putImageData: ({ width, height, data }) => { stage.put = { first: [...data.slice(0, 4)], lastRow: [...data.slice((height - 1) * width * 4, (height - 1) * width * 4 + 4)] }; }
							}),
							toBlob: callback => callback("png")
						};
						if(tag === "a") {
							element.download = "";
						}
						document.created.push(element);
						return element;
					}
				};

				const files = ["base/scene/static/js/loader.js", "base/scene/static/js/crew.js", "production/series/static/js/seriesSheet.js", "production/map/static/js/scene.js", "accounting/town/static/js/townMotion.js", "accounting/town/static/js/town.js", "accounting/town/static/js/townVehicles.js", "accounting/town/static/js/townSeason.js", "accounting/town/static/js/townAnimals.js", "accounting/town/static/js/townPeople.js", "accounting/town/static/js/townField.js", "accounting/town/static/js/townDecor.js", "accounting/town/static/js/townPhoto.js"];
				const source = files.map(file => load(file).toString("utf8")).join("\n");
				const context = vm.createContext({ window: {}, document, console, setTimeout, clearTimeout, structuredClone, matchMedia: () => ({ matches: false }), URLSearchParams, URL: { createObjectURL: () => "blob:photo", revokeObjectURL: () => stage.calls.push(["revoke"]) } });
				const { SceneLoader, SceneCrew, TownScene, TownPeople, TownDecor, TownPhoto, TownVehicles, TownPurchases, TownSales, TownHarvest } = vm.runInContext(source + "\n;({ SceneLoader, SceneCrew, TownScene, TownPeople, TownDecor, TownPhoto, TownVehicles, TownPurchases, TownSales, TownHarvest })", context);

				// De vrais véhicules sur le plan d\'un exercice, à monter quand le cas le veut
				const rolling = async () => {

					const treasury = { monthLength: TownScene.MONTH, months: 12, coin: 100 };
					const nothing = Array(12).fill(0);
					const sold = Array(12).fill(800);
					const purchases = new TownPurchases([{ account: "60100000", label: "", family: "plants", in: nothing, out: Array(12).fill(900) }], treasury);
					const sales = new TownSales(Object.fromEntries(["plants", "products"].map(set => [set, { total: sold, top: [{ name: "Tomate", fqn: "tomate", months: sold }], others: { count: 0, months: nothing }, none: nothing }])), treasury);
					const assets = [2, 5, 8].map(month => ({ month, label: "Matériel de transport", value: 9000, equipment: true }));
					const planned = TownVehicles.plan(purchases, sales, 12, TownScene.MONTH, true, assets, true, new TownHarvest([], sales, TownScene.MONTH), false, Array.from({ length: 12 }, (_, month) => "2026-" + String(month + 1).padStart(2, "0")));

					TownPeople.bear(TownPeople.getPerson(TownPeople.CAST[TownPeople.TENDER], ...TownPeople.getPost(TownPeople.TENDER, anchors), true), planned, TownScene.MONTH);

					const bin = load("base/scene/static/model/models.bin");
					const common = { index: JSON.parse(load("base/scene/static/model/models.json").toString("utf8")), buffer: bin.buffer.slice(bin.byteOffset, bin.byteOffset + bin.byteLength) };
					const townBin = load("accounting/town/static/model/models.bin");
					const pair = { index: baked, buffer: townBin.buffer.slice(townBin.byteOffset, townBin.byteOffset + townBin.byteLength) };
					const { sceneBuildModel } = await import("file://" + directory + "/base/scene/static/js/model.js");

					const vehicles = new TownVehicles(THREE, () => new THREE.MeshBasicMaterial(), planned);

					return { vehicles, mount: () => vehicles.mount(sceneBuildModel, common, slug => Object.hasOwn(baked.models, slug) ? sceneBuildModel(THREE, pair, slug) : null) };

				};

				// Ce qui se voit dans le cadre avant le fond du groupe, relu sur la géométrie posée et non sur le critère
				const standing = (photo, vehicles) => {

					const { lens, town } = photo;
					const vertical = Math.tan(TownScene.FOV * Math.PI / 360);
					const horizontal = vertical * lens.aspect;
					const point = new THREE.Vector3();
					const view = corner => { const { x, y, z } = point.copy(corner).applyMatrix4(lens.matrixWorldInverse); return [x / horizontal, y / vertical, -z]; };
					const box = new THREE.Box3();

					return () => {

						const back = Math.max(...photo.getPoints(THREE, town.people.posing.places, photo.taken.forward).map(corner => view(corner)[2]));

						const standsBefore = object => {
							box.setFromObject(object);
							if(box.isEmpty()) {
								return false;
							}
							const views = [box.min, box.max].flatMap(({ x }) => [box.min, box.max].flatMap(({ y }) => [box.min, box.max].map(({ z }) => view(new THREE.Vector3(x, y, z)))));
							return (TownPhoto.isFramed(views) && Math.min(...views.map(([, , depth]) => depth)) < back);
						};

						return {
							groups: Object.values(vehicles.groups).flat().filter(group => group.visible && standsBefore(group)).length,
							loads: vehicles.getLoads().filter(standsBefore).length
						};

					};

				};

				const stage = (moving, without = []) => {

					const calls = [];
					stage.calls = calls;
					document.created = [];
					document.focused = null;

					const [tableX, tableZ] = TownDecor.getSpot(TownDecor.SPOTS[TownPeople.TABLE], false);
					const figure = (x, z) => { const root = new THREE.Group(); root.position.set(x, 0, z); return { body: { root } }; };
					const mesh = () => new THREE.Mesh(new THREE.BoxGeometry(1, 1, 1));

					// La table, de 4 m sur 2, tournée sur son pied
					const table = new THREE.Group();
					table.position.set(tableX, 0, tableZ);
					table.rotation.y = .5;
					table.add(new THREE.Mesh(new THREE.BoxGeometry(4, 1, 2)));
					table.updateMatrixWorld(true);

					// L\'appareil, de 10 cm, grossi 2,5 fois comme sur la table du bourg
					const lens = new THREE.Group();
					const body = new THREE.Mesh(new THREE.BoxGeometry(.04, .04, .04));
					lens.scale.setScalar(2.5);
					lens.position.set(tableX, 1, tableZ);
					lens.add(body);
					const grill = mesh();
					grill.position.set(tableX - 4, 0, tableZ + 4);

					const scene = new THREE.Scene();
					scene.fog = new THREE.Fog(0xffffff, 10, 100);

					const balloon = { root: new THREE.Group() };
					scene.add(balloon.root);

					const plate = { sprite: new THREE.Sprite() };
					const star = { mesh: mesh() };
					const hoverVeil = mesh();
					hoverVeil.visible = false;

					// Une pile du lieu des salaires derrière la table, la pièce d\'un convoi en vol, et la pièce de tête de chaque
					// frise, posée sur la frise. Chacune est marquée : le rendu compte celles qu\'il montre, sans reprendre la liste
					// de `getCoins()`
					const coin = () => Object.assign(mesh(), { userData: { coin: true } });
					const coins = { root: new THREE.Group() };
					coins.root.add(coin());
					coins.root.position.set(tableX, 0, tableZ - 6);
					const convoys = { root: new THREE.Group() };
					convoys.root.add(coin());
					convoys.root.position.set(tableX, 8, tableZ - 10);
					const curve = { coin: coin() };
					const treasuryCurve = { coin: coin() };
					const ribbons = new THREE.Group();
					ribbons.add(curve.coin, treasuryCurve.coin);
					scene.add(coins.root, convoys.root, ribbons);
					const sun = { shadow: { needsUpdate: false } };

					const camera = new THREE.PerspectiveCamera(TownScene.FOV, 4 / 3, .1, 1000);
					camera.position.set(0, 30, 60);

					const people = {
						// guestFourth n\'est pas encore attablé, et n\'a pas de corps
						people: { guestFirst: {}, guestSecond: {}, guestThird: {}, guestFourth: {}, receiver: {}, stranger: {}, walker: {} },
						figures: { stranger: figure(tableX, tableZ + 3), walker: figure(tableX + 200, tableZ), guestFirst: figure(tableX, tableZ), guestSecond: figure(tableX + 1, tableZ), guestThird: figure(tableX - 1, tableZ), receiver: figure(tableX + 5, tableZ) },
						figure: {},
						seating: [],
						posing: null
					};

					const size = [400, 300];
					let ratio = 2;
					const renders = [];

					const town = {
						three: { THREE, addons: { CSS2DObject: class extends THREE.Object3D { constructor(element) { super(); this.element = element; this.center = new THREE.Vector2(.5, .5); } } } },
						decor: { photoCamera: { root: lens, lens: [0, 0, 0] }, models: { barbecue: { root: grill }, "table-pique-nique": { root: table } } },
						texts: { photo: { take: "Prendre la photo", alt: "L équipe", save: "Enregistrer l\'image", close: "Fermer", file: "Équipe Les Jardins 2026.png" } },
						season: { date: null, color: new THREE.Color("#cfe6f2") },
						container: { append() {}, focus: () => { document.focused = { className: "container" }; } },
						people, scene, balloon, camera, moving, plates: [plate], star, hoverVeil, coins, convoys, curve, treasuryCurve, sun,
						// Des véhicules sans route : ce qu\'un cas pose dans `groups` et `solids` se lit par les vraies méthodes
						vehicles: Object.assign(Object.create(TownVehicles.prototype), { erased: [], groups: {}, pallet: null, stock: null, equipment: null, solids: [], getSolids() { return this.solids; } }),
						time: 19,
						getYearEnd: () => 240,
						size: { width: 400, height: 300 },
						address: { without: new Set(without) },
						controls: { target: new THREE.Vector3(0, 0, 5), enabled: true, enableDamping: true, update() {} },
						playing: true,
						held: "start",
						renderer: {
							getPixelRatio: () => ratio,
							setPixelRatio: value => { ratio = value; },
							getSize: vector => vector.set(...size),
							setSize: (width, height) => { size.splice(0, 2, width, height); },
							domElement: {},
							// Lit le rendu comme WebGL le rend, de bas en haut : le premier pixel lu, celui du coin bas gauche, est marqué,
							// et le reste du canevas est vide
							getContext: () => ({
								RGBA: "rgba",
								UNSIGNED_BYTE: "byte",
								readPixels: (x, y, width, height, format, type, pixels) => {
									pixels.set([1, 2, 3, 255]);
									stage.read = { box: [x, y, width, height], format, type, renders: renders.length, size: [...size] };
								}
							}),
							render: (rendered, eye) => {
								// three refait la carte d\'ombres quand on la lui demande, et retire la demande (`WebGLShadowMap.render()`)
								renders.push({ lens: (eye !== camera), ratio, size: [...size], plates: plate.sprite.visible, star: star.mesh.visible, veil: hoverVeil.visible, camera: lens.visible, balloon: rendered.children.includes(balloon.root), stranger: people.figures.stranger.body.root.visible, coins: (() => { let shown = 0; rendered.traverseVisible(object => { shown += (object.userData.coin === true); }); return shown; })(), shadow: sun.shadow.needsUpdate });
								sun.shadow.needsUpdate = false;
							}
						},
						// Un clic sur le voile tombe au point `point` du canevas, de -1 à 1, et par défaut hors de lui
						getPoint: ({ point = [2, 2] }) => point,
						// Le tir de la scène, réduit à l\'appareil, seul geste du banc (`TownScene.getAim()`)
						getAim: point => {
							const raycaster = new THREE.Raycaster();
							raycaster.setFromCamera(new THREE.Vector2(...point), camera);
							return { target: null, gesture: (raycaster.intersectObject(lens, true).length > 0) ? { object: lens, passes: false } : null };
						},
						play(playing) { calls.push(["play", playing]); this.playing = playing; },
						release() { this.held = null; },
						placeCamera: () => calls.push(["placeCamera"]),
						showOverviewButton() {}
					};

					// Attable `role` sur son avatar, comme le fait `TownPeople.seat()` au dernier convive
					const seat = role => {
						people.figures[role] = figure(tableX + 1.5, tableZ);
						people.seating = people.seating.filter(waiting => waiting !== role);
					};

					return { town, calls, renders, elements: document.created, seat };

				};

				'.$scenario.'
			})().catch(error => {
				process.stderr.write(String(error.stack));
				process.exit(1);
			});
		';

		return \scene\NodeTest::run($this, $script, 'ce test éprouve la photo de l\'équipe');

	}

}
