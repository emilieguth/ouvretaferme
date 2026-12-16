<?php
namespace town;

/**
 * La saison du bourg (`static/js/townSeason.js`, `TownSeason`), éprouvée sous node sur les fichiers servis, avec three : le
 * jour montré à un instant de la lecture pour un exercice civil, décalé, de dix-huit mois ou en cours, le passage du dernier
 * jour au premier quand la lecture boucle, la teinte posée sur l'herbe de la prairie et sur les deux lumières, l'herbe qui
 * garde la teinte des tables en hiver, et la brume de l'horizon à la teinte du ciel. Le soleil aussi : sa place autour de sa
 * cible, le soir qui le baisse et le réchauffe sur le dernier jour, l'ombre qui couvre le champ, la carte d'ombres refaite
 * une image sur deux, et la passe d'ombre du ruban coupée à sa tête.
 * Les nuages aussi : les trois de la maquette, avec et sans plan, entre 110 et 116 m, sans ombre, qui dérivent selon X sur
 * sa boucle de 260 m, n'en reviennent que hors de l'image et restent figés sous `prefers-reduced-motion`.
 *
 * Les tables elles-mêmes (gel de novembre à décembre, arrivée de l'hiver, pas de teinte d'un jour à l'autre) sont tenues par
 * `production/map/test/Season.t.php` : ce test ne les rejoue pas, il tient ce que le bourg en fait.
 *
 * `Date` n'y est servi qu'avec un argument : la saison se lit sur les mois de l'exercice, jamais sur l'horloge de la machine.
 *
 * Lancement : dev/test package=town file=Season
 */
class SeasonTest extends \Test {

	public function testDateFollowsTheMonthsOfTheFinancialYear(): void {

		$dates = $this->run('
			const civil = months("2025-01", 12);
			const shifted = months("2025-07", 12);
			const long = months("2025-01", 18);
			const running = months("2026-01", 4);

			emit({
				first: TownSeason.getDate(civil, 0, 10),
				middle: TownSeason.getDate(civil, 5, 10),
				last: TownSeason.getDate(civil, 119.99, 10),
				end: TownSeason.getDate(civil, 120, 10),
				shifted: TownSeason.getDate(shifted, 60, 10),
				long: TownSeason.getDate(long, 175, 10),
				running: TownSeason.getDate(running, 45, 10),
				leap: TownSeason.getDate(months("2024-02", 1), 9.99, 10)
			});
		');

		$this->assertEquals('2025-01-01', $dates['first'], 'le début de la lecture montre le premier jour de l\'exercice');
		$this->assertEquals('2025-01-16', $dates['middle'], 'au milieu d\'un mois de 31 jours, le 16');
		$this->assertEquals('2025-12-31', $dates['last'], 'la fin de la lecture montre le dernier jour');
		$this->assertEquals('2025-12-31', $dates['end'], 'au bout de la lecture, le dernier jour reste montré');
		$this->assertEquals('2026-01-01', $dates['shifted'], 'un exercice de juillet à juin montre le 1er janvier à son septième mois');
		$this->assertEquals('2026-06-16', $dates['long'], 'un exercice de dix-huit mois lit son dix-huitième mois');
		$this->assertEquals('2026-04-30', $dates['running'], 'un exercice en cours tient son dernier mois au-delà de sa lecture, comme `TownScene.getMonth()`');
		$this->assertEquals('2024-02-29', $dates['leap'], 'un février bissextile a 29 jours');

	}

	public function testSeasonIsAppliedToTheMeadowAndBothLights(): void {

		$season = $this->run('
			const town = create(true);
			const hex = color => new THREE.Color().setRGB(...color).getHexString();
			const read = () => ({ grasses: town.grasses.map(grass => grass.color.getHexString()), paths: town.paths.map(path => path.color.getHexString()), decorPath: hex(town.season.path), sky: town.renderer.clear, fog: town.season.scene.fog.color.getHexString(), sun: town.sun.color.getHexString(), force: town.sun.intensity, fill: town.hemisphere.intensity });

			// Les valeurs attendues se calculent hors de TownSeason, depuis les tables
			const tables = new (vm.runInContext("MapSceneSeason", context))(THREE);
			const of = light => ({ sun: hex(light.sun), sky: hex(light.sky), grass: hex(light.grass), path: hex(light.path), force: light.force, fill: light.fill });

			town.season.update(60, 0);
			const july = read();
			const julyTables = of(tables.at(town.season.date));

			town.season.update(4, 0);
			const january = read();
			const januaryTables = of(tables.at(town.season.date));

			emit({ july, julyTables, january, januaryTables, date: town.season.date, snow: TownSeason.getSnow(town.season.date) });
		');

		$this->assertEquals(['8fbf72'], $season['july']['grasses'], 'le 1er juillet, l\'herbe du bourg est celle qu\'il a sans saison');
		$this->assertEquals(['dccfae'], $season['july']['paths'], 'le 1er juillet, la terre et les chemins du bourg sont ceux qu\'il a sans saison');

		foreach(['july' => 'le 1er juillet', 'january' => 'le '.$season['date']] as $key => $day) {
			$this->assertEquals($season[$key.'Tables']['sun'], $season[$key]['sun'], $day.', le soleil a la couleur des tables');
			$this->assertEquals($season[$key.'Tables']['sky'], $season[$key]['sky'], $day.', le ciel a la couleur des tables, celle de la maquette (`CIEL`)');
			$this->assertEquals($season[$key]['sky'], $season[$key]['fog'], $day.', la brume a la teinte du ciel');
			$this->assertEquals([$season[$key.'Tables']['grass']], $season[$key]['grasses'], $day.', l\'herbe a la couleur des tables, celle de la maquette (`HERBE`)');
			$this->assertEquals([$season[$key.'Tables']['path']], $season[$key]['paths'], $day.', la terre et les chemins ont la couleur des tables, celle de la maquette (`ROUTE`)');
			$this->assertEquals($season[$key.'Tables']['path'], $season[$key]['decorPath'], $day.', le chemin du décor que la saison passe au champ et aux arbres a la couleur des tables, comme dans la scène du plan');
			$this->assertEquals([round($season[$key.'Tables']['force'], 6), round($season[$key.'Tables']['fill'], 6)], [round($season[$key]['force'], 6), round($season[$key]['fill'], 6)], $day.', le soleil et l\'appoint du ciel ont la force des tables');
		}

		$this->assertEquals(1, $season['snow'], 'le '.$season['date'].' est en plein hiver du décor : l\'herbe y garde la teinte des tables, sans blanc de neige');
		$this->assertDiffer($season['july']['sky'], $season['january']['sky'], 'en janvier, le ciel change');
		$this->assertDiffer($season['july']['paths'], $season['january']['paths'], 'en janvier, la terre et les chemins pâlissent');
		$this->assertTrue($season['january']['force'] < $season['july']['force'], 'en janvier, le soleil est moins fort qu\'en juillet');
		$this->assertTrue($season['january']['fill'] > $season['july']['fill'], 'en janvier, l\'appoint du ciel gagne ce que le soleil perd');

	}

	/**
	 * Le soleil se pose autour de sa cible à la place que les tables donnent au jour montré : plus bas en hiver qu'en été, ses
	 * ombres plus longues. Sans plan, rien ne le fait reculer.
	 */
	public function testSunIsPlacedAroundItsTarget(): void {

		$sun = $this->run('
			const town = create(true);
			const tables = new (vm.runInContext("MapSceneSeason", context))(THREE);
			const read = () => ({ position: town.sun.position.toArray(), expected: town.sun.target.position.clone().add(tables.at(town.season.date).offset).toArray() });

			town.season.update(60, 0);
			const july = read();

			town.season.update(0.5, 0);
			const january = read();

			emit({ july, january, target: town.sun.target.position.toArray(), sunTarget: SUN_TARGET });
		');

		$this->assertEquals([13, 0, 17], $sun['sunTarget'], 'TownScene.SUN_TARGET est la cible (14 ; 0 ; 8) de la maquette dans le repère du bourg, décalé de (−1 ; +9)');
		$this->assertEquals($sun['sunTarget'], $sun['target'], 'la cible du soleil est celle de TownScene.SUN_TARGET, que la saison ne déplace pas');

		foreach(['july' => 'le 1er juillet', 'january' => 'en janvier'] as $key => $day) {
			$this->assertEquals(array_map(fn($value) => round($value, 6), $sun[$key]['expected']), array_map(fn($value) => round($value, 6), $sun[$key]['position']), $day.', le soleil est à la place que les tables donnent autour de sa cible');
		}

		$this->assertTrue($sun['january']['position'][1] < $sun['july']['position'][1], 'le soleil de janvier est plus bas que celui de juillet');

	}

	/**
	 * Le soir du dernier jour, comme celui de la maquette : nul avant la fin de l'année, entier deux secondes après, il baisse le
	 * soleil, en ôte trois dixièmes de force et teinte le soleil, le ciel et la brume vers ceux du soir. Le soir retombé à zéro,
	 * quand on rechoisit un mois après la clôture, rend le jour tel qu'il était.
	 */
	public function testEveningLowersAndWarmsTheLastDay(): void {

		$evening = $this->run('
			const town = create(true);
			const read = () => ({ y: town.sun.position.y - town.sun.target.position.y, force: town.sun.intensity, sun: town.sun.color.getHexString(), sky: town.renderer.clear, fog: town.season.scene.fog.color.getHexString(), fill: town.hemisphere.intensity });

			town.season.update(119.99, 0, 0);
			const day = read();

			town.season.update(119.99, 0, TownSeason.getEvening(TownSeason.EVENING.seconds));
			const night = read();

			town.season.update(119.99, 0, TownSeason.getEvening(-3));
			const back = read();

			emit({
				day, night, back,
				shares: [TownSeason.getEvening(-3), TownSeason.getEvening(0), TownSeason.getEvening(TownSeason.EVENING.seconds / 2), TownSeason.getEvening(TownSeason.EVENING.seconds), TownSeason.getEvening(60)],
				sky: new THREE.Color(TownSeason.EVENING.sky).getHexString(),
				sunset: new THREE.Color(TownSeason.EVENING.sun).getHexString()
			});
		');

		['day' => $day, 'night' => $night] = $evening;

		$this->assertEquals([0.0, 0.0, .5, 1.0, 1.0], array_map(fn($value) => round($value, 6), $evening['shares']), 'le soir est nul avant la fin de l\'année, à moitié au milieu de sa tombée, entier au bout et après');
		$this->assertEquals(round($day['force'] * .7, 6), round($night['force'], 6), 'le soir ôte trois dixièmes de la force du soleil');
		$this->assertEquals(round($day['y'] * .65, 6), round($night['y'], 6), 'le soir ôte au soleil trente-cinq centièmes de sa hauteur');
		$this->assertEquals($evening['sunset'], $night['sun'], 'le soleil du soir a la teinte de TownSeason.EVENING');
		$this->assertEquals([$evening['sky'], $evening['sky']], [$night['sky'], $night['fog']], 'le ciel et la brume du soir ont la teinte de TownSeason.EVENING, ensemble');
		$this->assertEquals($day['fill'], $night['fill'], 'le soir ne change pas l\'appoint du ciel, comme dans la maquette');
		$this->assertEquals($day, $evening['back'], 'le soir retombé à zéro rend le jour tel qu\'il était');

		$town = file_get_contents(LIME_DIRECTORY.'/accounting/town/static/js/town.js');

		$this->assertEquals(1, substr_count($town, 'this.season.update(year, now, this.closes ? TownSeason.getEvening(this.time - this.getYearEnd()) : 0);'), 'TownScene.frame() fait tomber le soir après la fin de l\'année d\'un exercice clos, et seulement d\'un exercice clos');

	}

	/**
	 * Avec un plan, l'ombre couvre les zones du champ, à TownScene.SHADOW.margin autour et jusqu'à sa hauteur : chaque coin tient
	 * dans le cadre de la caméra d'ombre, le soleil reculé le long de son rayon. Le cadre repart de TownScene.SHADOW à chaque jour,
	 * sans garder l'élargissement d'un autre.
	 */
	public function testShadowCoversTheField(): void {

		$shadow = $this->run('
			// La boite des zones de la 7, à l\'ouest du bourg et plus large que le cadre de TownScene.SHADOW
			const cover = [-625, -188, -127, 157];
			const camera = town => town.sun.shadow.camera;
			const frame = town => ["left", "right", "top", "bottom", "near", "far"].map(key => Math.round(camera(town)[key] * 1000) / 1000);

			// Les coins vus par la caméra d\'ombre, en coordonnées normalisées : dedans, chacun reste entre -1 et 1
			const inside = town => {
				const shadow = camera(town);
				shadow.position.copy(town.sun.position);
				shadow.lookAt(town.sun.target.position);
				shadow.updateMatrixWorld();
				const { margin, height } = SHADOW;
				const corners = [cover[0] - margin, cover[2] + margin].flatMap(x => [cover[1] - margin, cover[3] + margin].flatMap(z => [0, height].map(y => new THREE.Vector3(x, y, z))));
				return corners.every(corner => corner.project(shadow).toArray().every(value => value >= -1.0001 && value <= 1.0001));
			};

			// Chaque jour, lu après l\'autre puis par une saison neuve : les deux cadres sont égaux s\'il repart de TownScene.SHADOW
			const days = [60, .5, 60, 95];
			const town = create(true, cover);
			const read = days.map(time => {
				town.season.update(time, 0);
				const fresh = create(true, cover);
				fresh.season.update(time, 0);
				return { frame: frame(town), fresh: frame(fresh), inside: inside(town), date: town.season.date };
			});

			town.season.update(60, 0);
			const distance = town.sun.position.distanceTo(town.sun.target.position);
			const offset = new (vm.runInContext("MapSceneSeason", context))(THREE).at(town.season.date).offset.length();

			const bare = create(true);
			bare.season.update(60, 0);

			emit({ read, distance, offset, plain: frame(bare), base: SHADOW });
		');

		foreach($shadow['read'] as $day) {
			$this->assertTrue($day['inside'], 'le '.$day['date'].', chaque coin des zones du champ tient dans l\'ombre portée');
			$this->assertEquals($day['fresh'], $day['frame'], 'le '.$day['date'].', le cadre de l\'ombre est celui d\'une saison neuve au même jour : il repart de TownScene.SHADOW');
		}

		$this->assertEquals(round($shadow['offset'] * $shadow['base']['back'], 3), round($shadow['distance'], 3), 'avec un plan, le soleil recule de TownScene.SHADOW.back fois sa distance à la cible');

		$base = $shadow['base'];
		$this->assertEquals([$base['left'], $base['right'], $base['top'], $base['bottom'], $base['near'], $base['far']], $shadow['plain'], 'sans plan, la saison ne touche pas au cadre de l\'ombre que drawLights() pose');

	}

	/**
	 * La carte d'ombres, que three ne refait plus seule, refaite une image sur deux à partir de la première, sans quoi la scène
	 * s'ouvrirait sans ombre, et sa taille, celle de TownScene.SHADOW.map bornée par le matériel seul, téléphone compris.
	 */
	public function testShadowMapIsRedrawnEveryOtherFrame(): void {

		$passes = $this->run('
			const town = create(true);
			const auto = town.sun.shadow.autoUpdate;
			const frames = Array.from({ length: 5 }, (_, index) => {
				town.season.update(index, 0);
				const redrawn = town.sun.shadow.needsUpdate;
				town.sun.shadow.needsUpdate = false;
				return redrawn;
			});

			emit({ auto, frames });
		');

		$this->assertFalse($passes['auto'], 'three ne refait plus la carte d\'ombres à chaque image');
		$this->assertEquals([TRUE, FALSE, TRUE, FALSE, TRUE], $passes['frames'], 'la carte d\'ombres se refait une image sur deux, la première comprise');

	}

	/**
	 * Le soleil et l'appoint du ciel de la maquette (`saisons.js`), tels que `drawLights()` les monte : la scène entière ne se
	 * monte pas sous node, d'où la lecture de ses gestes dans le corps de la méthode, un par attribut dont dépend ce que l'ombre
	 * et la lumière montrent.
	 */
	public function testLightsAreThoseOfTheMockup(): void {

		$town = file_get_contents(LIME_DIRECTORY.'/accounting/town/static/js/town.js');
		$lights = (preg_match('/\tdrawLights\(THREE\) \{(.*?)\n\t\}/s', $town, $match) === 1) ? $match[1] : '';

		$gestures = [
			"new THREE.HemisphereLight('#dcefff', '#93a06c', 1.4)" => 'l\'appoint du ciel de la maquette',
			"new THREE.DirectionalLight('#fff1d6', 2)" => 'le soleil de la maquette, avant que la saison le règle',
			'sun.target.position.set(...TownScene.SUN_TARGET);' => 'la cible du soleil, TownScene.SUN_TARGET',
			'sun.castShadow = true;' => 'le soleil qui porte les ombres',
			'const size = Math.min(map, this.renderer.capabilities.maxTextureSize);' => 'la carte d\'ombres de TownScene.SHADOW.map, bornée par le matériel seul, téléphone compris',
			'sun.shadow.mapSize.set(size, size);' => 'la carte d\'ombres à cette taille',
			'sun.shadow.bias = bias;' => 'le bias de TownScene.SHADOW',
			'sun.shadow.normalBias = normalBias;' => 'le normalBias de TownScene.SHADOW',
			'Object.assign(sun.shadow.camera, { left, right, top, bottom, near, far });' => 'le cadre de la caméra d\'ombre de TownScene.SHADOW',
		];

		foreach($gestures as $gesture => $label) {
			$this->assertEquals(1, substr_count($lights, $gesture), 'drawLights() pose '.$label.' (« '.$gesture.' »)');
		}

	}

	/**
	 * La passe d'ombre d'une matière coupée par un plan est coupée aussi : sans elle, le ruban porte au sol l'ombre de toute
	 * l'année devant sa tête. L'attribut ne change rien à l'image d'un test, d'où sa lecture dans la branche de `material()`.
	 */
	public function testShadowPassFollowsTheCut(): void {

		$town = file_get_contents(LIME_DIRECTORY.'/accounting/town/static/js/town.js');

		$cut = (preg_match('/if\(plane !== null\) \{(.*?)\n\t+\}/s', $town, $match) === 1) ? $match[1] : '';
		$this->assertTrue(str_contains($cut, 'created.clipShadows = true;'), 'une matière coupée par un plan (`material()`, branche `plane !== null`) coupe aussi sa passe d\'ombre');

	}

	/**
	 * Le ciel du bourg est le fond du canevas, uni comme celui de la maquette, dont la saison pose la couleur dans --town-sky :
	 * le canevas s'efface en transparent, et la couleur posée change d'un coup avec le jour, sans fondu, prefers-reduced-motion
	 * compris.
	 */
	public function testSkyIsTheCanvasBackgroundAndChangesAtOnce(): void {

		$sky = $this->run('
			const town = create(false);
			const tables = new (vm.runInContext("MapSceneSeason", context))(THREE);
			const expected = () => new THREE.Color().setRGB(...tables.at(town.season.date).sky).getStyle();

			town.season.update(60, 0);
			const july = { posed: town.renderer.sky, expected: expected() };

			town.season.update(0.5, 0);
			const january = { posed: town.renderer.sky, expected: expected() };

			// Le même jour, l\'horloge avance : aucun fondu ne fait bouger la couleur posée
			town.season.update(0.5, 4000);
			const later = town.renderer.sky;

			emit({ july, january, later });
		');

		foreach(['july' => 'le 1er juillet', 'january' => 'début janvier'] as $key => $day) {
			$this->assertEquals(['name' => '--town-sky', 'value' => $sky[$key]['expected'] ?? NULL], $sky[$key]['posed'] ?? NULL, $day.', le ciel posé est celui des tables, tel quel');
		}

		$this->assertDiffer($sky['july']['posed'], $sky['january']['posed'], 'le ciel change de juillet à janvier');
		$this->assertEquals($sky['january']['posed'], $sky['later'], 'le même jour, la couleur posée ne bouge plus quand l\'horloge avance');

		$town = file_get_contents(LIME_DIRECTORY.'/accounting/town/static/js/town.js');

		// Avec une couche alpha, three efface en transparent (`WebGLBackground`, `clearAlpha` à 0 quand `alpha` est vrai) : une
		// couleur d'effacement posée sans son alpha à 0 couvrirait le ciel
		$this->assertEquals(1, substr_count($town, 'new THREE.WebGLRenderer({ antialias: true, alpha: true })'), 'le canevas du bourg a une couche alpha, sans quoi le ciel de town.css ne se voit pas');
		$this->assertEquals(0, substr_count($town, 'setClearColor('), 'le bourg ne pose aucune couleur d\'effacement au canevas');

		// Le nom de la propriété lie TownSeason à la feuille : renommée d'un seul côté, le ciel ne se peindrait plus
		$css = file_get_contents(LIME_DIRECTORY.'/accounting/town/static/css/town.css');

		// Le repli est le fond de la maquette (`index.html`), celui de l'attente avant la première image
		$this->assertEquals(1, substr_count($css, 'var('.$sky['july']['posed']['name'].', #cfe6f2)'), 'town.css lit '.$sky['july']['posed']['name'].', avec le fond de la maquette en repli');
		preg_match_all('/#town-scene-canvas[^{]*\{([^}]*)\}/', $css, $rules);
		$this->assertTrue(count($rules[1]) > 0, 'town.css a des règles sur le canevas du bourg');
		$this->assertEquals([], array_values(array_filter($rules[1], fn(string $rule) => preg_match('/gradient\(|background-image/', $rule) === 1)), 'le ciel est uni, comme celui de la maquette : aucune règle du canevas ne peint de dégradé');

	}

	public function testLoopingReadingDoesNotJump(): void {

		$loop = $this->run('
			const town = create(true);
			const read = () => [town.grasses[0].color.getHexString(), town.renderer.clear, town.sun.intensity, town.hemisphere.intensity];

			town.season.update(119.99, 0);
			const last = read();

			town.season.update(0, 0);
			const first = read();

			emit({ last, first, dates: [TownSeason.getDate(town.season.months, 119.99, 10), TownSeason.getDate(town.season.months, 0, 10)] });
		');

		$this->assertEquals(['2025-12-31', '2025-01-01'], $loop['dates'], 'la lecture boucle du 31 décembre au 1er janvier');
		$this->assertEquals($loop['last'], $loop['first'], 'quand la lecture boucle, le pré, le ciel et les lumières du 1er janvier sont ceux du 31 décembre');

	}

	/**
	 * Les nuages de la maquette, relus dans son bourg sur la structure 7 (`__bourg.step(65, ambiance)`, avec plan puis
	 * `&sansplan`), aux instants 0, 1 et 10 de son horloge, ramenés au bourg par le décalage (−1 ; +9) : avec et sans plan,
	 * chaque nuage passe où elle le pose. Sa boucle de 260 m le ramène à l'ouest, ici sous une caméra qui regarde ailleurs.
	 */
	public function testCloudsDriftHighWithoutShadow(): void {

		$reference = [
			'plan' => [
				0 => [[66.6831, 115.0630, -21.4971], [-79.0232, 113.3754, -17.6107], [-63.5434, 112.6052, -22.4329]],
				1 => [[69.0553, 115.0630, -21.4971], [-76.2170, 113.3754, -17.6107], [-60.6774, 112.6052, -22.4329]],
				10 => [[90.4058, 115.0630, -21.4971], [-50.9606, 113.3754, -17.6107], [-34.8838, 112.6052, -22.4329]]
			],
			'drawn' => [
				0 => [[-102.1187, 112.3124, -23.1788], [-115.5518, 112.4543, -27.5457], [35.3380, 115.7883, -28.1335]],
				1 => [[-99.8131, 112.3124, -23.1788], [-112.8417, 112.4543, -27.5457], [37.6136, 115.7883, -28.1335]]
			]
		];

		$clouds = $this->run('
			const read = (moving, drawnField) => {
				const town = create(moving);
				const model = { parts: ["ffffff", "dde5ee"].map(color => ({ geometry: new THREE.BoxGeometry(16, 6, 8), color })) };
				const materials = new Map();
				town.season.drawClouds(THREE, model, color => materials.get(color) ?? materials.set(color, new THREE.MeshToonMaterial({ color: "#" + color })).get(color), drawnField);

				const at = () => town.season.clouds.map(cloud => cloud.root.position.toArray());
				const start = at();
				const times = Object.fromEntries([1, 10].map(seconds => { town.season.update(5, seconds * 1000); return [seconds, at()]; }));
				const scales = [];

				// Elle regarde sous le sol : aucun nuage n\'est jamais à son image
				const elsewhere = new THREE.PerspectiveCamera(30, 4 / 3, 1, 100);
				elsewhere.position.set(0, -5000, 0);
				elsewhere.lookAt(0, -6000, 0);
				elsewhere.updateMatrixWorld();

				town.season.update(5, 600000);
				town.season.bringBack(elsewhere);
				const far = at();
				town.season.clouds.forEach(cloud => scales.push(cloud.root.scale.x));

				// Le premier nuage, un rien avant et un rien après le bout est de la boucle
				const first = town.season.clouds[0];
				const [west, length] = TownSeason.CLOUD_LOOP;
				first.laps = 0;
				const edge = [-.01, .01].map(shift => { town.season.drift((length - first.x + shift) / first.speed); town.season.bringBack(elsewhere); return [first.root.position.x, first.root.scale.x]; });

				const meshes = [];
				town.season.clouds.forEach(cloud => cloud.root.traverse(object => object.isMesh && meshes.push(object)));

				return {
					start, times, far, scales, edge,
					inScene: town.season.clouds.every(cloud => cloud.root.parent === town.season.scene),
					shadow: meshes.some(mesh => mesh.castShadow || mesh.receiveShadow),
					meshes: meshes.length
				};
			};
			emit({ plan: read(true, false), drawn: read(true, true), still: read(false, false), loop: TownSeason.CLOUD_LOOP });
		');

		[$west, $length] = $clouds['loop'];
		$this->assertEquals([-131, 260], [$west, $length], 'la boucle de la maquette, de −130 à 130 m, décalée de −1 m');

		foreach(['plan' => 'avec plan', 'drawn' => 'sans plan'] as $mode => $label) {

			$read = $clouds[$mode];

			$this->assertEquals(3, count($read['start']), $label.', trois nuages');
			$this->assertEquals(6, $read['meshes'], $label.', un maillage par pièce du modèle et par nuage');
			$this->assertFalse($read['shadow'], $label.', un nuage ne porte ni ne reçoit d\'ombre');
			$this->assertTrue($read['inScene'], $label.', les nuages sont dans la scène, dont TownScene.close() rend les géométries');

			foreach($reference[$mode] as $seconds => $positions) {

				$read['times'][0] = $read['start'];

				foreach($positions as $index => [$x, $y, $z]) {
					$got = $read['times'][$seconds][$index];
					$this->assertTrue(abs($got[0] - ($x - 1)) < .01 and abs($got[1] - $y) < .01 and abs($got[2] - ($z + 9)) < .01, $label.', le nuage '.$index.' passe à '.$seconds.' s où la maquette le pose, ('.($x - 1).' ; '.$y.' ; '.($z + 9).'), et non ('.implode(' ; ', $got).')');
					$this->assertTrue($y >= 110 and $y <= 116, $label.', le nuage '.$index.' passe entre 110 et 116 m');
				}

			}

			foreach($read['far'] as $index => [$x]) {
				$this->assertTrue($x >= $west and $x < $west + $length, $label.', le nuage '.$index.' reste sur la boucle au bout de dix minutes, à '.$x);
			}

			$this->assertEquals([1, 1, 1], $read['scales'], $label.', un nuage garde toute sa taille sur la boucle entière, sans fondu');

			[$before, $after] = $read['edge'];
			$this->assertTrue(abs($before[0] - ($west + $length)) < .1 and abs($after[0] - $west) < .1 and $after[1] === 1, $label.', hors de l\'image, un nuage sorti à l\'est revient d\'un coup à l\'ouest, entier, comme dans la maquette');

		}

		$this->assertEquals($clouds['still']['start'], $clouds['still']['far'], 'sous prefers-reduced-motion, les nuages restent à leur place');
		$this->assertEquals($clouds['plan']['start'], $clouds['still']['start'], 'à la place de l\'instant 0');

	}

	/**
	 * Un nuage traverse le cadre d'un bord à l'autre, à allure constante, sans jamais changer de taille, et son retour ne se
	 * voit dans aucun cadre : celui de la vue de départ, qui tient la boucle entière et où il passe d'ouest en est, celui de la
	 * vue d'ensemble, où il va du haut au bas de l'image, celui d'un téléphone, plus étroit que la boucle, au recul le plus grand,
	 * et une caméra qui recule et revient sans cesse. Les caméras sont celles relevées sur la structure 7.
	 */
	public function testCloudReturnsOnlyOutOfTheImage(): void {

		$clouds = $this->run('
			const camera = (position, target, aspect) => {
				const eye = new THREE.PerspectiveCamera(24, aspect, 1, 4152);
				eye.position.set(...position);
				eye.lookAt(...target);
				eye.updateMatrixWorld();
				return eye;
			};

			const START = [[16, 385, 537], [-59, 0, 3]];
			const OVERVIEW = [[590, 436, 151], [-34, 0, -16]];
			const FAR = [[896, 654, 236], [-34, 0, -16]];

			const play = (drawnField, eyeAt, seconds = 1800, step = .1) => {

				const town = create(true);
				const model = { parts: ["ffffff", "dde5ee"].map(color => ({ geometry: new THREE.BoxGeometry(16, 6, 8).translate(0, 3, 0), color })) };
				town.season.drawClouds(THREE, model, color => new THREE.MeshToonMaterial({ color: "#" + color }), drawnField);

				const { clouds } = town.season;
				const frustum = new THREE.Frustum();
				const matrix = new THREE.Matrix4();
				const box = new THREE.Box3();
				const [, length] = TownSeason.CLOUD_LOOP;
				const read = { jumpsInImage: 0, returns: 0, slips: 0, resized: 0, entries: 0, longestEmpty: 0, congruent: true };

				const shown = (cloud, x) => frustum.intersectsBox(box.setFromCenterAndSize(new THREE.Vector3(x, cloud.y + 3, cloud.z), new THREE.Vector3(16, 6, 8)));
				let previous = clouds.map(cloud => cloud.root.position.x);
				let empty = 0;

				for(let time = step; time <= seconds; time += step) {

					const eye = eyeAt(time);

					matrix.multiplyMatrices(eye.projectionMatrix, eye.matrixWorldInverse);
					frustum.setFromProjectionMatrix(matrix);

					town.season.update(5, time * 1000);
					const drifted = clouds.map(cloud => cloud.root.position.x);
					town.season.bringBack(eye);

					clouds.forEach((cloud, index) => {

						const x = cloud.root.position.x;
						const before = drifted[index];

						// La dérive seule, en dehors du retour, va à la vitesse du nuage
						if(Math.abs(before - previous[index] - cloud.speed * step) > 1e-6) {
							read.slips++;
						}

						if(x !== before) {

							read.returns++;

							if(shown(cloud, before) || shown(cloud, x)) {
								read.jumpsInImage++;
							}

						}

						if(shown(cloud, x) && shown(cloud, previous[index]) === false) {
							read.entries++;
						}

						if(cloud.root.scale.x !== 1 || cloud.root.visible === false) {
							read.resized++;
						}

						const turns = (x - (TownSeason.CLOUD_LOOP[0] + cloud.x + time * cloud.speed)) / length;

						if(Math.abs(turns - Math.round(turns)) > 1e-6) {
							read.congruent = false;
						}

						previous[index] = x;

					});

					empty = clouds.some(cloud => shown(cloud, cloud.root.position.x)) ? 0 : empty + step;
					read.longestEmpty = Math.max(read.longestEmpty, empty);

				}

				read.targets = town.season.getTargets().length;

				return read;

			};

			const still = eye => () => eye;
			const moved = (near, far, period) => {
				const eye = camera(...near, 1.72);
				return time => {
					const part = (1 - Math.cos(time / period * 2 * Math.PI)) / 2;
					eye.position.fromArray(near[0]).lerp(new THREE.Vector3(...far[0]), part);
					eye.lookAt(...near[1]);
					eye.updateMatrixWorld();
					return eye;
				};
			};

			// Longtemps sur une vue rasante où le cadre court jusqu\'au plan lointain, puis la vue de départ : le nuage envoyé loin
			// à l\'ouest ne fait pas attendre le ciel de la vue resserrée
			const waited = finish => {

				const grazing = camera([900, 120, 0], [-900, 100, 0], 1.72);
				const town = create(true);
				const model = { parts: ["ffffff", "dde5ee"].map(color => ({ geometry: new THREE.BoxGeometry(16, 6, 8).translate(0, 3, 0), color })) };
				town.season.drawClouds(THREE, model, color => new THREE.MeshToonMaterial({ color: "#" + color }), false);

				let furthest = 0;

				for(let time = .5; time <= 3000; time += .5) {
					town.season.update(5, time * 1000);
					town.season.bringBack(grazing);
					furthest = Math.min(furthest, ...town.season.clouds.map(cloud => cloud.root.position.x));
				}

				for(let time = 3000.5; time <= 3000 + TownSeason.CLOUD_ABSENCE + 1; time += .5) {
					town.season.update(5, time * 1000);
					town.season.bringBack(finish);
				}

				const frustum = new THREE.Frustum().setFromProjectionMatrix(new THREE.Matrix4().multiplyMatrices(finish.projectionMatrix, finish.matrixWorldInverse));
				const framed = (cloud, x) => frustum.intersectsBox(new THREE.Box3().setFromCenterAndSize(new THREE.Vector3(x, cloud.y + 3, cloud.z), new THREE.Vector3(16, 6, 8)));

				return {
					furthest,
					after: town.season.clouds.map(cloud => cloud.root.position.x),
					// Il a regagné tout ce que le cadre lui laissait : sur la boucle, ou juste à l\'ouest d\'une place qui se voit
					regained: town.season.clouds.every(cloud => {
						const x = cloud.root.position.x;
						return x >= TownSeason.CLOUD_LOOP[0] || framed(cloud, x) || framed(cloud, x + TownSeason.CLOUD_LOOP[1]);
					})
				};

			};

			const immobile = create(false);
			const model = { parts: ["ffffff", "dde5ee"].map(color => ({ geometry: new THREE.BoxGeometry(16, 6, 8).translate(0, 3, 0), color })) };
			immobile.season.drawClouds(THREE, model, color => new THREE.MeshToonMaterial({ color: "#" + color }), false);
			const reduced = immobile.season.clouds.map(cloud => cloud.root.position.x);
			immobile.season.update(5, 600000);
			immobile.season.bringBack(camera(...START, 1.72));

			emit({
				start: play(false, still(camera(...START, 1.72))),
				drawn: play(true, still(camera(...START, 1.72))),
				overview: play(false, still(camera(...OVERVIEW, 1.72))),
				phone: play(false, still(camera(...FAR, .5))),
				moving: play(false, moved(START, FAR, 47)),
				waited: waited(camera(...START, 1.72)),
				// Un cadre à l\'est de la boucle, qui ne la montre pas : rien n\'y retient le nuage, il la regagne en entier
				narrowed: waited(camera([300, 385, 537], [300, 0, 3], 1.72)),
				reduced: [reduced, immobile.season.clouds.map(cloud => cloud.root.position.x)],
				loop: TownSeason.CLOUD_LOOP
			});
		');

		foreach(['start' => 'vue de départ', 'drawn' => 'vue de départ, sans plan', 'overview' => 'vue d\'ensemble', 'phone' => 'téléphone au plus grand recul', 'moving' => 'caméra qui recule et revient'] as $view => $label) {

			$read = $clouds[$view];

			$this->assertTrue($read['returns'] >= 9, $label.', chaque nuage revient plusieurs fois, '.$read['returns'].' retours');
			$this->assertEquals(0, $read['jumpsInImage'], $label.', aucun retour ne part de l\'image ni n\'y arrive');
			$this->assertEquals(0, $read['slips'], $label.', le nuage avance à sa vitesse');
			$this->assertEquals(0, $read['resized'], $label.', le nuage garde sa taille et reste montré');
			$this->assertTrue($read['congruent'], $label.', il reste à un nombre entier de tours de sa place sur la boucle');
			$this->assertEquals(3, $read['targets'], $label.', les trois nuages se cliquent');
			$this->assertTrue($read['entries'] >= 9, $label.', il entre dans l\'image plusieurs fois, '.$read['entries']);

		}

		$this->assertTrue($clouds['start']['longestEmpty'] <= 60, 'dans la vue de départ, le ciel ne reste pas vide plus d\'une minute, '.$clouds['start']['longestEmpty'].' s');

		[$west, $length] = $clouds['loop'];
		$this->assertTrue($clouds['waited']['furthest'] < $west - $length, 'le cadre rasant envoie le nuage à plus d\'un tour à l\'ouest, à '.$clouds['waited']['furthest']);

		$this->assertTrue($clouds['waited']['regained'], 'la vue resserrée, chaque nuage a regagné la boucle ou la place juste à l\'ouest de ce qui se voit, à '.implode(' ; ', $clouds['waited']['after']));
		$this->assertTrue($clouds['narrowed']['regained'], 'un cadre qui ne montre pas la boucle, chaque nuage la regagne, à '.implode(' ; ', $clouds['narrowed']['after']));

		$this->assertEquals($clouds['reduced'][0], $clouds['reduced'][1], 'sous prefers-reduced-motion, rien ne bouge et rien ne revient');

	}

	/**
	 * Une entrée dans le bourg par navigation ajax trouve l'horloge de la page déjà avancée, et un onglet repris un trou
	 * d'images : à ces deux instants les nuages sont sur la boucle, comme au chargement, et la vue de départ en montre.
	 */
	public function testCloudsAreOnTheLoopAfterAnUnseenGap(): void {

		$clouds = $this->run('
			const eye = new THREE.PerspectiveCamera(24, 1.39, 1, 4152);
			eye.position.set(16, 385, 537);
			eye.lookAt(-59, 0, 3);
			eye.updateMatrixWorld();

			const frustum = new THREE.Frustum().setFromProjectionMatrix(new THREE.Matrix4().multiplyMatrices(eye.projectionMatrix, eye.matrixWorldInverse));
			const framed = cloud => frustum.intersectsBox(new THREE.Box3().setFromCenterAndSize(new THREE.Vector3(cloud.root.position.x, cloud.y + 3, cloud.z), new THREE.Vector3(16, 6, 8)));
			const model = { parts: ["ffffff", "dde5ee"].map(color => ({ geometry: new THREE.BoxGeometry(16, 6, 8).translate(0, 3, 0), color })) };

			const mount = () => {
				const town = create(true);
				town.season.drawClouds(THREE, model, color => new THREE.MeshToonMaterial({ color: "#" + color }), false);
				return town;
			};

			const read = town => {
				town.season.bringBack(eye);
				return { x: town.season.clouds.map(cloud => cloud.root.position.x), shown: town.season.clouds.filter(framed).length };
			};

			const entries = [];

			for(let seconds = 80; seconds <= 1500; seconds += 7) {
				const town = mount();
				town.season.update(5, seconds * 1000);
				entries.push(read(town));
			}

			const resumed = mount();

			for(let seconds = .5; seconds <= 200; seconds += .5) {
				resumed.season.update(5, seconds * 1000);
				resumed.season.bringBack(eye);
			}

			resumed.season.update(5, 436000);

			const held = mount();

			for(let seconds = .5; seconds <= 60; seconds += .5) {
				held.season.update(5, seconds * 1000);
				held.season.bringBack(eye);
			}

			const before = held.season.clouds.map(cloud => cloud.laps);
			held.season.update(5, 69000);

			const away = mount();

			const [west] = TownSeason.CLOUD_LOOP;
			const isWaiting = () => away.season.clouds.some(cloud => cloud.root.position.x < west - 90);
			let seconds = 0;

			// Bornée : un nuage qui ne reviendrait jamais n\'attendrait jamais à l\'ouest
			while(isWaiting() === false && seconds < 900) {
				seconds += .5;
				away.season.update(5, seconds * 1000);
				away.season.bringBack(eye);
			}

			const waiting = away.season.clouds.map(cloud => cloud.root.position.x);
			away.season.update(5, (seconds + 30) * 1000);

			emit({ entries, resumed: read(resumed), laps: [before, held.season.clouds.map(cloud => cloud.laps)], waiting, away: read(away), loop: TownSeason.CLOUD_LOOP });
		');

		[$west, $length] = $clouds['loop'];

		$this->assertTrue(min($clouds['waiting']) < $west, 'avant le trou, un nuage attend à l\'ouest de la boucle, à '.implode(' ; ', $clouds['waiting']));

		foreach([...$clouds['entries'], $clouds['resumed'], $clouds['away']] as $read) {

			foreach($read['x'] as $x) {
				$this->assertTrue($x >= $west and $x < $west + $length, 'après un trou d\'images, le nuage est sur la boucle, à '.$x);
			}

		}

		$this->assertTrue(min(array_map(fn(array $read) => $read['shown'], $clouds['entries'])) >= 1, 'à toute entrée dans le bourg, la vue de départ montre au moins un nuage');
		$this->assertEquals($clouds['laps'][0], $clouds['laps'][1], 'un trou de 9 s, celui d\'une page chargée, ne repose aucun tour');

	}

	/**
	 * Un glisser ou un zoom tenu 8 s laisse un nuage où il allait, sorti à l'est comme en attente à l'ouest, même quand le cadre
	 * l'a perdu. Parti 20 s, il revient, toujours hors de l'image.
	 */
	public function testCloudSurvivesACameraRoundTrip(): void {

		$clouds = $this->run('
			const view = (position, target) => {
				const eye = new THREE.PerspectiveCamera(24, 1.39, 1, 4152);
				eye.position.set(...position);
				eye.lookAt(...target);
				eye.updateMatrixWorld();
				return eye;
			};

			const overview = view([590, 436, 151], [-34, 0, -16]);
			const start = view([16, 385, 537], [-59, 0, 3]);
			const elsewhere = view([0, -5000, 0], [0, -6000, 0]);
			const model = { parts: ["ffffff", "dde5ee"].map(color => ({ geometry: new THREE.BoxGeometry(16, 6, 8).translate(0, 3, 0), color })) };

			const trip = (from, isGone, away) => {

				const town = create(true);
				town.season.drawClouds(THREE, model, color => new THREE.MeshToonMaterial({ color: "#" + color }), false);

				const cloud = town.season.clouds[0];
				const [west, length] = TownSeason.CLOUD_LOOP;
				const step = .25;
				let time = 0;

				const play = (eye, until) => {
					// Bornée : un nuage qui reviendrait trop tôt n\'atteindrait jamais la place attendue
					for(let spent = 0; until() === false && spent < 900; spent += step) {
						time += step;
						town.season.update(5, time * 1000);
						town.season.bringBack(eye);
					}
				};

				play(from, () => isGone(cloud, time, west, length));

				const leaving = cloud.root.position.x;
				const laps = cloud.laps;
				const back = time + away;

				play(elsewhere, () => time >= back);

				return { leaving, x: cloud.root.position.x, kept: cloud.laps === laps, travelled: cloud.speed * away };

			};

			const past = (cloud, time, west, length) => cloud.root.position.x >= west + length + 20;
			const waiting = (cloud, time, west) => cloud.root.position.x < west - 5 && cloud.seenAt === time;

			emit({ short: trip(overview, past, 8), long: trip(overview, past, 20), waiting: trip(start, waiting, 8), waitingLong: trip(start, waiting, 20) });
		');

		$short = $clouds['short'];

		$this->assertTrue($short['kept'], 'un aller-retour de 8 s ne fait faire aucun tour au nuage');
		$this->assertTrue(abs($short['x'] - $short['leaving'] - $short['travelled']) < .01, 'le nuage a seulement suivi sa vitesse, à '.$short['x']);
		$this->assertFalse($clouds['long']['kept'], 'parti 20 s, le nuage revient');
		$this->assertTrue($clouds['waiting']['kept'], 'un aller-retour de 8 s ne fait pas regagner un tour au nuage en attente à l\'ouest');
		$this->assertFalse($clouds['waitingLong']['kept'], 'parti 20 s, le nuage en attente regagne la boucle');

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
				const THREE = await import("file://" + directory + "/base/scene/static/lib/three-0.170.0.module.min.js");

				// `Date` sans argument lirait l\'horloge de la machine : il lève
				const Clockless = class extends Date {
					constructor(...values) {
						if(values.length === 0) {
							throw new Error("Date sans argument dans la saison du bourg");
						}
						super(...values);
					}
					static now() {
						throw new Error("Date.now() dans la saison du bourg");
					}
				};

				const files = ["production/series/static/js/seriesSheet.js", "production/map/static/js/scene.js", "accounting/town/static/js/townSeason.js"];
				const source = files.map(file => readFileSync(directory + "/" + file, "utf8")).join("\n");
				const context = vm.createContext({ window: {}, document: { addEventListener: () => {} }, console, clearTimeout, matchMedia: () => ({ matches: false }), Date: Clockless });
				const { TownSeason } = vm.runInContext(source + "\n;({ TownSeason })", context);

				const months = (first, count) => {
					const [year, month] = first.split("-").map(Number);
					return Array.from({ length: count }, (_, index) => {
						const at = year * 12 + month - 1 + index;
						return Math.floor(at / 12) + "-" + String(at % 12 + 1).padStart(2, "0");
					});
				};

				// La cible du soleil et le cadre de son ombre, relus dans town.js pour ne pas recopier leurs valeurs, posés comme
				// `TownScene.drawLights()` les pose (`testLightsAreThoseOfTheMockup` tient ses gestes) ; `cover` est la boite des zones du
				// champ que l\'ombre couvre, null sans plan
				const townSource = readFileSync(directory + "/accounting/town/static/js/town.js", "utf8");
				const SHADOW = vm.runInNewContext("(" + townSource.match(/static SHADOW = (\{.*?\});/)[1] + ")");
				const SUN_TARGET = vm.runInNewContext(townSource.match(/static SUN_TARGET = (\[.*?\]);/)[1]);

				// Le bourg tel que `TownScene.draw()` le monte, sur des mois de 10 s : un exercice civil, son ciel, son soleil, son appoint et
				// la matière de sa prairie, sous la brume. Le ciel est le fond du canevas transparent : `clear` relit en hexadécimal la
				// valeur posée dans --town-sky, `sky` la garde telle quelle, et rendre une couleur d\'effacement rendrait le canevas opaque
				const create = (moving, cover = null) => {
					const renderer = {
						clear: "cfe6f2",
						sky: null,
						setClearColor() { throw new Error("TownSeason rend au canevas une couleur d\'effacement, qui couvrirait le ciel de town.css"); },
						domElement: { style: { setProperty(name, value) { renderer.sky = { name, value }; renderer.clear = new THREE.Color(value).getHexString(); } } }
					};
					const sun = new THREE.DirectionalLight("#fff1d6", 2);
					sun.target.position.set(...SUN_TARGET);
					Object.assign(sun.shadow.camera, { left: SHADOW.left, right: SHADOW.right, top: SHADOW.top, bottom: SHADOW.bottom, near: SHADOW.near, far: SHADOW.far });
					const hemisphere = new THREE.HemisphereLight("#dcefff", "#93a06c", 1.4);
					const grasses = [new THREE.MeshToonMaterial({ color: "#8fbf72" })];
					const paths = [new THREE.MeshToonMaterial({ color: "#dccfae" })];
					const scene = new THREE.Scene();
					scene.fog = new THREE.Fog(0xcfe6f2, 945, 3345);
					const season = new TownSeason(THREE, { months: months("2025-01", 12), monthLength: 10, scene, renderer, sun, hemisphere, grasses, paths, moving, shadow: SHADOW, cover });
					return { season, renderer, sun, hemisphere, grasses, paths };
				};

				'.$scenario.'
			})().catch(error => {
				process.stderr.write(String(error.stack));
				process.exit(1);
			});
		';

		return \scene\NodeTest::run($this, $script, 'ce test éprouve la saison');

	}

}
?>
