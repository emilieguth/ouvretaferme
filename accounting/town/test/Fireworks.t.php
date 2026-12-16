<?php
namespace town;

/**
 * Le feu d'artifice de la clôture (`TownFireworks`, `static/js/townSky.js`) et l'éclat où retombe la pièce d'une pile
 * cliquée (`TownCoins.createBurst()`, `static/js/town.js`), éprouvés sous node avec three sur les fichiers servis, face aux
 * formules de la maquette (`scenettes.js`, H et J, et `effets.js`) récrites ici
 * avec ses valeurs.
 *
 * Lancement : dev/test package=town file=Fireworks
 */
class FireworksTest extends \Test {

	/**
	 * Six gerbes de 70 étincelles, chacune à sa place et de sa couleur, qui éclatent comme à la maquette à tout âge de la
	 * boucle de 5,5 s, tirées seulement quand la scène le dit, l'âge recompté à chaque nouveau tir.
	 */
	public function testFireworksDuringClosing(): void {

		$fireworks = $this->node('
			const fireworks = new TownFireworks(THREE);
			const positions = fireworks.geometry.attributes.position;
			const colors = fireworks.geometry.attributes.color;

			// La maquette : le milieu du feu, ses gerbes autour de lui, `[x, y, z, départ, couleur]`
			const FEU_X = 150, FEU_Z = -20, ETINCELLES = 70, GERBE_S = 2.2;
			const GERBES = [[FEU_X - 22, 30, FEU_Z - 6, 0, "#ffd21f"], [FEU_X + 8, 42, FEU_Z - 16, .6, "#ff3d2e"], [FEU_X + 26, 28, FEU_Z + 8, 1.2, "#35c8ff"], [FEU_X - 6, 48, FEU_Z - 26, 1.8, "#ffffff"], [FEU_X + 16, 34, FEU_Z + 18, 2.4, "#ff8a1f"], [FEU_X - 30, 38, FEU_Z - 20, 3, "#ff4fc0"]];

			// Le plus grand écart à la maquette, en mètres, des étincelles allumées à l âge `age`, et combien le sont
			const gap = age => {
				let most = 0, lit = 0;
				GERBES.forEach(([x, y, z, depart], g) => {
					const k = Math.min(1, Math.max(0, (age - depart) / GERBE_S)), rayon = 21 * (1 - Math.pow(1 - k, 3)), tombe = 9 * k * k;
					for(let i = 0; i < ETINCELLES; i++) {
						const j = g * ETINCELLES + i;
						if(age < depart || k >= 1) {
							most = Math.max(most, Math.abs(positions.getY(j) + 50));
							continue;
						}
						const sy = 1 - 2 * (i + .5) / ETINCELLES, r = Math.sqrt(1 - sy * sy), a = i * 2.39996;
						most = Math.max(most, Math.hypot(positions.getX(j) - (x + r * Math.cos(a) * rayon), positions.getY(j) - (y + sy * rayon - tombe), positions.getZ(j) - (z + r * Math.sin(a) * rayon)));
						lit++;
					}
				});
				return [most, lit];
			};

			const color = new THREE.Color();
			const tinted = GERBES.every(([, , , , hex], g) => {
				color.set(hex);
				return Array.from({ length: ETINCELLES }, (_, i) => g * ETINCELLES + i).every(j => Math.abs(colors.getX(j) - color.r) + Math.abs(colors.getY(j) - color.g) + Math.abs(colors.getZ(j) - color.b) < 1e-6);
			});

			const before = (fireworks.update(1000, false), fireworks.root.visible);
			const entered = (fireworks.update(4000, true), fireworks.root.visible);
			const ages = [.3, 1.5, 2.9, 4.5, 5.4].map(age => (fireworks.update(4000 + age * 1000, true), gap(age)));
			const looped = (fireworks.update(4000 + (5.5 + 1.5) * 1000, true), gap(1.5));
			const ended = (fireworks.update(20000, false), fireworks.root.visible);
			const again = (fireworks.update(30000, true), fireworks.update(30300, true), gap(.3));

			emit({ count: positions.count, size: fireworks.root.material.size, fog: fireworks.root.material.fog, tinted, before, entered, ages, looped, ended, again });
		');

		$this->assertEquals(420, $fireworks['count'], '6 gerbes de 70 étincelles');
		$this->assertTrue($fireworks['tinted'], 'chaque gerbe a sa couleur : jaune, rouge, bleu, blanc, orange, rose');
		$this->assertEquals([4.5, FALSE], [$fireworks['size'], $fireworks['fog']], 'des étincelles de 4,5 m, hors de la brume');
		$this->assertFalse($fireworks['before'], 'sans tir, rien ne se montre');
		$this->assertTrue($fireworks['entered'], 'le tir commencé, le feu se montre');

		foreach([.3, 1.5, 2.9, 4.5, 5.4] as $index => $age) {
			$this->assertTrue($fireworks['ages'][$index][0] < 1e-4, 'à '.$age.' s, chaque étincelle est où la maquette la pose ('.$fireworks['ages'][$index][0].' m d\'écart)');
		}

		$this->assertEquals([70, 210, 210, 140, 0], array_column($fireworks['ages'], 1), 'les gerbes s\'allument tour à tour, et la dernière s\'éteint 0,3 s avant que la boucle reparte');

		$this->assertTrue($fireworks['looped'][0] < 1e-4, 'au-delà de 5,5 s, les gerbes repartent en boucle');
		$this->assertFalse($fireworks['ended'], 'le tir fini, le feu s\'éteint');
		$this->assertTrue($fireworks['again'][0] < 1e-4 and $fireworks['again'][1] === 70, 'une nouvelle entrée dans la clôture recompte l\'âge depuis elle : seule la première gerbe est partie à 0,3 s');

	}

	/**
	 * L'éclat de la pièce part 0,85 s après le clic, au point touché relevé de 0,3 m, dure 0,9 s et repart d'un second clic ;
	 * ses étincelles sont celles de la maquette.
	 */
	public function testBurstWhereTheCoinFalls(): void {

		$burst = $this->node('
			const scene = { leaping: { from: null, armed: null, at: -Infinity }, meshes: [{ count: 0 }], put() {} };
			scene.burst = TownCoins.prototype.createBurst.call(scene, THREE);

			const spark = scene.burst.geometry.attributes.spark;
			const position = scene.burst.geometry.attributes.position;

			// La maquette : la suite de `hasard()`, son départ, sa montée, sa taille et sa graine (`effets.js`)
			const hasard = n => { const s = Math.sin(n * 127.1 + 311.7) * 43758.5453; return s - Math.floor(s); };
			const drawn = Array.from({ length: 24 }, (_, i) => i).every(i =>
				[hasard(i) - .5, hasard(i + 100), hasard(i + 200) - .5].every((value, axis) => Math.abs(position.array[i * 3 + axis] - value) < 1e-6)
				&& [hasard(i + 300) * .24, .6 + hasard(i + 400) * 1.4, .35 + hasard(i + 500) * .45, hasard(i + 600)].every((value, axis) => Math.abs(spark.array[i * 4 + axis] - value) < 1e-6)
			);

			const at = seconds => {
				TownCoins.prototype.updateLeap.call(scene, seconds);
				return { shown: scene.burst.visible, progress: scene.burst.material.uniforms.progress.value, at: scene.burst.position.toArray() };
			};

			scene.leaping.armed = new THREE.Vector3(4, 2, -6);
			const clicked = at(10);
			const early = at(10.8);
			const started = at(10.9);
			const late = at(11.7);
			const done = at(11.8);
			scene.leaping.armed = new THREE.Vector3(1, 1, 1);
			const relaunched = at(11.9);
			const second = at(12.9);

			emit({ count: spark.count, drawn, scale: scene.burst.scale.toArray(), rise: scene.burst.material.uniforms.rise.value, clicked, early, started, late, done, relaunched, second });
		');

		$this->assertEquals(24, $burst['count'], '24 étincelles, celles que la maquette dessine pour la pièce');
		$this->assertTrue($burst['drawn'], 'tirées par la suite fixe de la maquette, le même éclat à chaque saut');
		$this->assertEquals([1.2, .6, 1.2], array_map(fn($value) => round($value, 4), $burst['scale']), 'dans un volume de 1,2 × 0,6 × 1,2 m');
		$this->assertEquals(2.0, round($burst['rise'], 4), 'qui monte de 1,2 m, deux fois sa hauteur');
		$this->assertFalse($burst['clicked']['shown'] or $burst['early']['shown'], 'rien avant 0,85 s du clic');
		$this->assertTrue($burst['started']['shown'], 'l\'éclat part 0,85 s après le clic');
		$this->assertEquals([4.0, 2.3, -6.0], array_map(fn($value) => round($value, 4), $burst['started']['at']), 'au point touché, 0,3 m au-dessus');
		$this->assertEquals(round(.05 / .9, 4), round($burst['started']['progress'], 4), 'son avancement se lit sur la durée de 0,9 s');
		$this->assertTrue($burst['late']['shown'], 'il dure au-delà du saut de la pièce');
		$this->assertFalse($burst['done']['shown'], 'il est fini 1,75 s après le clic');
		$this->assertFalse($burst['relaunched']['shown'], 'un second clic le recompte depuis lui');
		$this->assertEquals([1.0, 1.3, 1.0], array_map(fn($value) => round($value, 4), $burst['second']['at']), 'et le pose à son point');

	}

	/**
	 * `?sans=feu` coupe le feu d'artifice, sous le nom de la maquette.
	 */
	public function testFireworksCutByAddress(): void {

		$scenes = $this->node('emit(TownScene.SCENES);');

		$this->assertTrue(in_array('feu', $scenes), '« feu » est un des gestes que `?sans` coupe');

	}

	// Lance `$script` sous node, après three et les fichiers servis du bourg, et rend ce qu'il émet par `emit()`
	private function node(string $script): array {

		$script = '
			const directory = '.json_encode(LIME_DIRECTORY).';
			const emit = value => process.stdout.write(JSON.stringify(value));

			// Les crochets de la cuisson font lire three en module ES, qu\'aucun package.json ne déclare tel
			require("node:module").register("file://" + directory + "/base/scene/bake/resolve.mjs");

			(async () => {
				const { readFileSync } = await import("node:fs");
				const vm = await import("node:vm");
				const THREE = await import("file://" + directory + "/base/scene/static/lib/three-0.170.0.module.min.js");

				const files = ["production/series/static/js/seriesSheet.js", "production/map/static/js/scene.js", "accounting/town/static/js/town.js", "accounting/town/static/js/townVehicles.js", "accounting/town/static/js/townCurves.js", "accounting/town/static/js/townSeason.js", "accounting/town/static/js/townAnimals.js", "accounting/town/static/js/townPeople.js", "accounting/town/static/js/townSky.js"];
				const source = files.map(file => readFileSync(directory + "/" + file).toString("utf8")).join("\n");
				const context = vm.createContext({ window: {}, document: { addEventListener: () => {} }, console, clearTimeout, matchMedia: () => ({ matches: false }) });
				const { TownScene, TownCoins, TownFireworks } = vm.runInContext(source + "\n;({ TownScene, TownCoins, TownFireworks })", context);

				'.$script.'
			})().catch(error => { process.stderr.write(String(error.stack)); });
		';

		return \scene\NodeTest::run($this, $script, 'ce test éprouve le feu d\'artifice');

	}

}
