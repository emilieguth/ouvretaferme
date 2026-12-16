<?php
namespace scene;

/**
 * La caisse portée contre la poitrine par un avatar téléversé (`crate` des règles, `crateOutOfReach()` de `upload/upload.mjs`).
 * Sur le plan 3D, le premier avatar de l'équipe porte une caisse, et `hold()` (`static/js/figure.js`) lève quand ses mains ne
 * l'atteignent pas : un modèle aux bras écartés, accepté par la conversion, a fait tomber la vue de son auteur en production
 * le 2026-10-27. Le validateur refait ce jugement sans three, puisqu'il se lance aussi chez l'utilisateur : ce test prouve
 * que les deux disent pareil, sur le modèle cuit que la scène monte.
 *
 * Ce qui s'y prouve :
 * 1. la caisse des règles est celle que l'équipe porte, la caisse cuite à la longueur `SceneCrew.CRATE_LONG` (`crew.js`) ;
 * 2. `exemples/conforme.glb` et le corps nu passent, `exemples/refus-portee.glb` est refusé en `reach` ;
 * 3. chaque entrée du catalogue de l'éditeur, composée, passe la conversion et se fait tenir la caisse par `hold()` ;
 * 4. sur des corps aux bras écartés et au buste avancé, le refus de la conversion et l'échec de `hold()` coïncident.
 *
 * La sonde n'imprime que des codes et des mesures. Aucune écriture en base ni sur le disque.
 *
 * Lancement : dev/test package=scene file=UploadReach
 */
class UploadReachTest extends \Test {

	const PROBE = <<<'JS'
		import { register } from 'node:module';
		import { readFileSync } from 'node:fs';

		const SCENE = 'file://' + process.argv[2] + '/';

		// Les crochets de la cuisson font lire three et les modules du socle, écrits pour le navigateur
		register(SCENE + 'bake/resolve.mjs');

		const THREE = await import('three');
		const addons = await import('three/addons/utils/BufferGeometryUtils.js');
		const { sceneBuildModel } = await import(SCENE + 'static/js/model.js');
		const { sceneCreateGeometry } = await import(SCENE + 'static/js/geometry.js');
		const { sceneCreateFigure } = await import(SCENE + 'static/js/figure.js');
		const { sceneCreateAvatar } = await import(SCENE + 'static/js/avatar.js');
		const { sceneUploadRules, sceneUploadBake } = await import(SCENE + 'upload/upload.mjs');
		const glb = await import(SCENE + 'upload/glb.mjs');
		const { sceneUploadBoneParts } = await import(SCENE + 'upload/avatar/composer.mjs');

		const read = path => readFileSync(new URL(path, SCENE));
		const readJson = path => JSON.parse(read(path).toString('utf8'));
		const arrayBuffer = bytes => bytes.buffer.slice(bytes.byteOffset, bytes.byteOffset + bytes.length);

		const rules = sceneUploadRules(readJson('upload/avatar.json'));
		const catalog = readJson('static/avatar/catalog.json');
		const avatar = sceneCreateAvatar(THREE);
		const geometry = sceneCreateGeometry(THREE, addons);
		const material = new THREE.MeshBasicMaterial();

		// Les deux fabriques de la scène : celle du socle, qui monte la caisse cuite, et celle de l'avatar
		// (`SceneLoader.loadAvatar()`), qui reçoit un modèle déjà monté
		const socle = sceneCreateFigure(THREE, addons, geometry, sceneBuildModel);
		const figure = sceneCreateFigure(THREE, addons, geometry, (THREE, model) => model);
		const baked = { index: readJson('static/model/models.json'), buffer: arrayBuffer(read('static/model/models.bin')) };

		// La caisse que `SceneCrew.mount()` met dans les bras, à sa longueur
		const long = Number(read('static/js/crew.js').toString('utf8').match(/static CRATE_LONG = ([\d.]+);/)[1]);
		const crate = socle.prop(baked, 'caisse', material, {});
		crate.geometry.computeBoundingBox();
		const size = crate.geometry.boundingBox.getSize(new THREE.Vector3());
		crate.scale.setScalar(2 * long / size.x);

		// Le refus de la conversion, et ce que `hold()` dit du même fichier cuit sans ce refus (`length` NaN ne refuse rien)
		const judge = bytes => {

			let refusal = null;

			try {
				sceneUploadBake(rules, bytes);
			}
			catch(error) {
				if(error.refusal === undefined) {
					throw error;
				}
				refusal = error.refusal;
			}

			if(refusal !== null && refusal !== 'reach') {
				return { refusal, hold: null };
			}

			const out = sceneUploadBake({ ...rules, crate: { length: NaN, width: 0 } }, bytes);
			const model = { ...sceneBuildModel(THREE, { index: out.index, buffer: arrayBuffer(Buffer.from(out.buffer, 'base64')) }, 'avatar') };

			let hold = null;

			try {
				socle.hold(figure.assemble(model, 'avatar', material), crate);
			}
			catch(error) {
				// Seul le refus de `hold()` vaut `reach` : une autre levée du socle est un défaut de la sonde, qui remonte
				if(error.message.includes('hors de portée des bras') === false) {
					throw error;
				}
				hold = 'reach';
			}

			return { refusal, hold };

		};

		const pack = parts => glb.sceneUploadPack(glb.sceneUploadWriteGlb(parts));
		const parts = fiche => sceneUploadBoneParts(avatar.build(fiche), rules)
			.map(part => ({ ...part, geometry: (part.geometry.index === null) ? part.geometry : part.geometry.toNonIndexed() }));
		const body = parts({ corps: { peau: catalog.defaults.skin }, elements: [] });

		// Les bras tournés de `angle` autour de l'épaule, vers l'extérieur, et une plaque posée sur le buste à `front` devant lui
		const deformed = (angle, front) => [
			...body.map(part => {
				const side = { brasG: 1, avantBrasG: 1, brasD: -1, avantBrasD: -1 }[part.name];
				if(side === undefined) {
					return part;
				}
				const [x, y, z] = rules.pivots[side > 0 ? 'brasG' : 'brasD'];
				return { ...part, geometry: part.geometry.clone().translate(-x, -y, -z).rotateZ(side * angle).translate(x, y, z) };
			}),
			...(front > 0 ? [{ name: 'torse', color: '#884422', geometry: new THREE.BoxGeometry(.2, .2, .05).translate(0, 1, front).toNonIndexed() }] : [])
		];

		const sweep = {};

		for(const angle of [0, .4, .8, 1, 1.2, 1.3, 1.4, 1.57]) {
			for(const front of [0, .2, .3, .32, .34, .36, .4, .5]) {
				sweep[angle +' / '+ front] = judge(pack(deformed(angle, front)));
			}
		}

		const entries = Object.fromEntries(catalog.families.flatMap(family => family.entries.map(entry => [family.key +' / '+ entry, judge(pack(parts({ corps: { peau: catalog.defaults.skin }, elements: [{ catalogue: entry, reglages: {} }] })))])));

		console.log(JSON.stringify({
			crate: { rules: rules.crate, scene: { length: size.x * crate.scale.x, width: size.z * crate.scale.z } },
			conforme: judge(read('upload/avatar/exemples/conforme.glb')),
			portee: judge(read('upload/avatar/exemples/refus-portee.glb')),
			body: judge(pack(body)),
			entries,
			sweep,
		}));
		JS;

	private array $result = [];

	// Une seule sonde pour toute la classe : chaque méthode lit son morceau du résultat
	public function init(): void {

		$this->result = NodeTest::run($this, self::PROBE, 'ce test éprouve upload.mjs', arguments: ['--input-type=module', '-', LIME_DIRECTORY.'/base/scene']);

	}

	public function testCrateIsTheOneTheCrewCarries(): void {

		$crate = $this->result['crate'] ?? NULL;

		if($this->assertDecorPresent(is_array($crate) and is_array($crate['rules']), 'la caisse des règles et celle de la scène, mesurées par la sonde') === FALSE) {
			return;
		}

		$this->assertTrue(abs($crate['rules']['length'] - $crate['scene']['length']) < 1e-4, 'longueur de la caisse des règles ('.$crate['rules']['length'].') autre que celle que l\'équipe porte ('.$crate['scene']['length'].')');
		$this->assertTrue(abs($crate['rules']['width'] - $crate['scene']['width']) < 1e-4, 'largeur de la caisse des règles ('.$crate['rules']['width'].') autre que celle que l\'équipe porte ('.$crate['scene']['width'].')');

	}

	public function testSamples(): void {

		$this->assertEquals(['refusal' => NULL, 'hold' => NULL], $this->result['conforme'] ?? NULL, 'exemples/conforme.glb refusé, ou sa caisse hors de portée');
		$this->assertEquals(['refusal' => NULL, 'hold' => NULL], $this->result['body'] ?? NULL, 'le corps nu refusé, ou sa caisse hors de portée');
		$this->assertEquals(['refusal' => 'reach', 'hold' => 'reach'], $this->result['portee'] ?? NULL, 'exemples/refus-portee.glb accepté, ou tenu par hold()');

	}

	public function testEveryCatalogEntryHoldsTheCrate(): void {

		$this->assertTrue(count($this->result['entries'] ?? []) > 0, 'la sonde ne lit aucune entrée du catalogue');

		foreach($this->result['entries'] ?? [] as $entry => $verdict) {
			$this->assertEquals(['refusal' => NULL, 'hold' => NULL], $verdict, 'l\'entrée '.$entry.' de l\'éditeur, composée, est refusée ou ne tient pas la caisse');
		}

	}

	public function testConversionAndSceneAgree(): void {

		$sweep = $this->result['sweep'] ?? [];
		$verdicts = array_count_values(array_map(fn(array $verdict) => $verdict['hold'] ?? 'ok', $sweep));

		// Le balayage doit couvrir les deux issues, sans quoi l'accord ne prouverait rien
		$this->assertTrue(($verdicts['ok'] ?? 0) > 0 and ($verdicts['reach'] ?? 0) > 0, 'le balayage ne rend pas les deux issues de hold() : '.json_encode($verdicts));

		foreach($sweep as $case => $verdict) {
			$this->assertEquals($verdict['hold'], $verdict['refusal'], 'bras à '.$case.' m : la conversion et hold() ne disent pas pareil');
		}

	}

}
?>
