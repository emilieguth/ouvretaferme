<?php
namespace town;

/**
 * Le tag du mur du dépôt (`model/graffiti.js`, posé par `TownDecor.SPOTS`), éprouvé sous node sur la paire cuite du bourg et
 * sur les fichiers servis, avec three : celui de la maquette, « Ouvretaferme » tapé en blanc, « ferme » barré à la bombe,
 * « gueule » tagué dessous en rouge, peint sur le grand mur aveugle du dépôt, à la place et à la taille où la maquette le pose
 * (`monde.js` du POC : x −2,1 et 3 m de haut dans le repère du dépôt, à l'échelle du bâtiment, tourné vers le dehors).
 *
 * Lancement : dev/test package=town file=Tag
 */
class TagTest extends \Test {

	public function testTagWritesTheThreeTexts(): void {

		$tag = $this->run('
			const model = sceneBuildModel(THREE, town, "graffiti");
			const box = part => new THREE.Box3().setFromBufferAttribute(part.geometry.attributes.position);
			emit(model.parts.map(part => ({ name: part.name, color: part.color, box: [box(part).min.toArray(), box(part).max.toArray()] })));
		');

		$this->assertEquals([['Ouvretaferme', 'f6f3ea'], ['ferme', 'd6452f'], ['gueule', 'd6452f']], array_map(fn(array $part) => [$part['name'], $part['color']], $tag), 'le tag porte la frappe en blanc, les traits qui barrent « ferme » et « gueule » en rouge, et rien d\'autre');

		if($this->assertDecorPresent(count($tag) === 3, 'les trois pièces du tag dans la cuisson') === FALSE) {
			return;
		}

		[[[$typedWest, $typedBottom], [$typedEast, $typedTop]], [[$strikeWest, $strikeBottom], [$strikeEast, $strikeTop]], [[$tagWest, $tagBottom], [$tagEast, $tagTop]]] = array_column($tag, 'box');

		$this->assertTrue($strikeWest > ($typedWest + $typedEast) / 2, 'les traits ne barrent que la fin de la frappe, « ferme », et laissent « Ouvreta »');
		$this->assertTrue($strikeEast > $typedEast, 'les traits débordent le mot à droite');
		$this->assertTrue($strikeBottom > $typedBottom and $strikeTop < $typedTop, 'les traits passent dans la hauteur des lettres tapées');
		$this->assertTrue(($tagBottom + $tagTop) / 2 < $typedBottom, '« gueule » est tagué sous la frappe');
		$this->assertTrue($tagWest < $strikeWest and $tagEast > $typedEast, '« gueule » part sous le f de « ferme » et déborde la frappe à droite');

	}

	public function testTagIsPaintedOnTheWallOfTheDepot(): void {

		$pose = $this->run('
			const material = () => new THREE.MeshBasicMaterial();
			const decor = { THREE, build: slug => sceneBuildModel(THREE, town, slug), material, drawnField: false, root: new THREE.Group() };
			const graffiti = TownDecor.prototype.pose.call(decor, "graffiti", TownDecor.SPOTS.graffiti).root;

			// Le dépôt comme `TownPlaces` pose un lieu : à sa place, à son cap et à son échelle
			const place = TownScene.PLACES.suppliers;
			const depot = new THREE.Group();
			depot.position.set(place.at[0], 0, place.at[1]);
			depot.rotation.y = place.turn;
			depot.scale.setScalar(place.scale);
			depot.updateMatrixWorld(true);
			graffiti.updateMatrixWorld(true);

			// Les sommets du tag et sa face, dans le repère du modèle du dépôt
			const toDepot = depot.matrixWorld.clone().invert();
			const box = new THREE.Box3();
			const shades = [];
			graffiti.traverse(mesh => {
				if(mesh.isMesh) {
					shades.push([mesh.castShadow, mesh.receiveShadow]);
					box.union(new THREE.Box3().setFromBufferAttribute(mesh.geometry.attributes.position).applyMatrix4(mesh.matrixWorld).applyMatrix4(toDepot));
				}
			});
			const facing = new THREE.Vector3(0, 0, 1).transformDirection(graffiti.matrixWorld).transformDirection(toDepot);

			// Le nu du mur derrière le tag, que touche le premier un rayon lancé du dehors vers le milieu du tag. La boite du
			// modèle va plus loin, jusqu\'au bord de l\'avant-toit, au-dessus du tag
			const walls = sceneBuildModel(THREE, town, place.model).parts.map(part => new THREE.Mesh(part.geometry, new THREE.MeshBasicMaterial({ side: THREE.DoubleSide })));
			const center = box.getCenter(new THREE.Vector3());
			const [touched] = new THREE.Raycaster(new THREE.Vector3(center.x, center.y, box.min.z - 1), new THREE.Vector3(0, 0, 1)).intersectObjects(walls);
			const wall = touched.point.z;

			emit({ spot: TownDecor.SPOTS.graffiti, shades, place: place.model, scale: place.scale, outline: town.index.models.depot.box, wall, box: [box.min.toArray(), box.max.toArray()], facing: facing.toArray() });
		');

		[[$wallWest], [$wallEast]] = $pose['outline'];
		$wall = $pose['wall'];
		[[$west, $bottom, $back], [$east, $top, $front]] = $pose['box'];

		$this->assertEquals('depot', $pose['place'], 'le tag tient au dépôt des charges');
		$this->assertEquals(array_fill(0, 3, [FALSE, TRUE]), $pose['shades'], 'le tag ne porte pas d\'ombre mais reçoit celle du dépôt, comme dans la maquette');
		$this->assertEquals($pose['scale'], $pose['spot']['scale'], 'le tag prend l\'échelle du dépôt, comme dans la maquette');

		$this->assertTrue(abs(($west + $east) / 2 + 2.1) < .001, 'le tag est au milieu du pan, à x −2,1 du dépôt, comme dans la maquette');
		$this->assertTrue(abs(($bottom + $top) / 2 - 3) < .001, 'le tag est à 3 m de haut dans le repère du dépôt, comme dans la maquette');
		$this->assertTrue($bottom > 0 and $west > $wallWest and $east < $wallEast, 'le tag tient sur le mur, au-dessus du sol');

		$this->assertTrue(abs($wall - .02 - $front) < .001, 'la frappe est peinte à 2 cm du nu du mur, sans flotter devant lui');
		$this->assertTrue(abs($wall - .03 - $back) < .001, 'la bombe passe 1 cm par-dessus la frappe');
		$this->assertEquals([0.0, 0.0, -1.0], array_map(fn(float $axis) => round($axis, 6) + 0, $pose['facing']), 'le tag regarde le dehors du mur, à l\'opposé de la place');

	}

	/**
	 * Le tag reste entier à toute distance, comme le mur qui le porte (décidé le 2026-11-01) : il est peint de la matière du
	 * décor, qu'aucun plan ne coupe, et vu de dehors, toutes ses faces se dessinent.
	 */
	public function testTagStaysWholeAtAnyDistance(): void {

		$whole = $this->run('
			const material = () => new THREE.MeshBasicMaterial();
			const decor = { THREE, build: slug => sceneBuildModel(THREE, town, slug), material, drawnField: false, root: new THREE.Group() };
			const placed = TownDecor.prototype.pose.call(decor, "graffiti", TownDecor.SPOTS.graffiti);
			placed.root.updateMatrixWorld(true);

			const place = TownScene.PLACES.suppliers;
			const meshes = [];
			placed.root.traverse(mesh => {
				if(mesh.isMesh) {
					meshes.push(mesh);
				}
			});

			// Les triangles du tag que ses matières dessinent depuis l\'œil `eye` : ceux qui lui font face, et tous ceux d\'une
			// matière à deux faces. Un triangle plat, sans aire, ne se dessine d\'aucun côté
			const a = new THREE.Vector3();
			const b = new THREE.Vector3();
			const c = new THREE.Vector3();
			const triangle = new THREE.Triangle();
			const normal = new THREE.Vector3();
			const drawn = eye => {
				let count = 0;
				let total = 0;
				for(const mesh of meshes) {
					const position = mesh.geometry.attributes.position;
					const index = mesh.geometry.index;
					const corners = (index === null) ? position.count : index.count;
					for(let corner = 0; corner < corners; corner += 3) {
						const vertex = offset => (index === null) ? corner + offset : index.getX(corner + offset);
						a.fromBufferAttribute(position, vertex(0)).applyMatrix4(mesh.matrixWorld);
						b.fromBufferAttribute(position, vertex(1)).applyMatrix4(mesh.matrixWorld);
						c.fromBufferAttribute(position, vertex(2)).applyMatrix4(mesh.matrixWorld);
						if(triangle.set(a, b, c).getArea() > 1e-9) {
							triangle.getNormal(normal);
							count += (mesh.material.side !== THREE.FrontSide || normal.dot(eye.clone().sub(a)) > 0) ? 1 : 0;
							total++;
						}
					}
				}
				return [count, total];
			};

			// L\'œil posé 30 m au nord du dépôt, à 2 m de haut, voit le tag de dehors
			const north = new THREE.Vector3(0, 0, -1).applyAxisAngle(new THREE.Vector3(0, 1, 0), place.turn);
			const outside = drawn(new THREE.Vector3(place.at[0], 2, place.at[1]).addScaledVector(north, 30));

			emit({
				meshes: meshes.length,
				cut: meshes.filter(mesh => (mesh.material.clippingPlanes ?? []).length > 0).length,
				outside
			});
		');

		$this->assertTrue($whole['meshes'] > 0, 'le tag a des pièces ('.$whole['meshes'].')');
		$this->assertEquals(0, $whole['cut'], 'aucune pièce du tag ne se coupe');
		$this->assertTrue($whole['outside'][1] > 0 and $whole['outside'][1] === $whole['outside'][0], 'vu de dehors, toutes les faces du tag se dessinent');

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
				const { sceneBuildModel } = await import("file://" + directory + "/base/scene/static/js/model.js");

				const load = file => readFileSync(directory + "/" + file);
				const bin = load("accounting/town/static/model/models.bin");
				const town = { index: JSON.parse(load("accounting/town/static/model/models.json").toString("utf8")), buffer: bin.buffer.slice(bin.byteOffset, bin.byteOffset + bin.byteLength) };

				const files = ["production/series/static/js/seriesSheet.js", "production/map/static/js/scene.js", "accounting/town/static/js/townMotion.js", "accounting/town/static/js/town.js", "accounting/town/static/js/townVehicles.js", "accounting/town/static/js/townSeason.js", "accounting/town/static/js/townAnimals.js", "accounting/town/static/js/townPeople.js", "accounting/town/static/js/townField.js", "accounting/town/static/js/townDecor.js"];
				const source = files.map(file => load(file).toString("utf8")).join("\n");
				const context = vm.createContext({ window: {}, document: { addEventListener: () => {} }, console, clearTimeout, matchMedia: () => ({ matches: false }) });
				const { TownScene, TownDecor } = vm.runInContext(source + "\n;({ TownScene, TownDecor })", context);

				'.$scenario.'
			})();
		';

		return \scene\NodeTest::run($this, $script, 'ce test éprouve le tag du mur du dépôt');

	}

}
?>
