<?php
namespace town;

/**
 * La scène du bourg lit ses lieux, ses modèles et leurs ancres par leur nom, à trois endroits que rien d'autre ne
 * tient ensemble : les constantes `TownSetting::PLACE_*` qui font les clés de la charge, la table `TownScene.PLACES`
 * (`static/js/town.js`) et la cuisson du package (`static/model/models.json`). Un nom qui diverge ne lève rien : le
 * lieu manque à l'image, ou ses pièces partent du pied du bâtiment. Les familles d'achats du quai se tiennent de la
 * même façon, entre `TownSetting::FAMILY_*`, `TownQuay.FAMILIES`, les noms de `TownUi::getTexts()` et la cuisson, et
 * les jeux de l'étalage entre `TownSales.SETS`, ces mêmes noms et les boutons de `TownUi::get()`. Les os et les ancres que
 * lisent les animaux (`TownAnimals.NAMES`), la montgolfière (`TownBalloon.NAMES`) et le décor (`TownDecor.NAMES`) se tiennent face à la cuisson de la même
 * façon, comme la tête de chaque personne, où vise la foudre, et les essences, les oiseaux et les silhouettes que les arbres
 * (`TownTrees`) lisent dans la paire commune.
 *
 * Cette sentinelle est l'inventaire de ces noms, lus sous node dans le script servi. Aucune écriture, aucune base
 * ouverte.
 *
 * Lancement : dev/test package=town file=PlaceSentinel
 */
class PlaceSentinelTest extends \Test {

	public function testSceneNamesWhatThePayloadAndTheBakeCarry(): void {

		$scene = $this->evalNode('
			const { readFileSync } = require("node:fs");

			const document = { addEventListener() {} };
			const { TownScene, TownQuay, TownPurchases, TownPlaces } = new Function("document", readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townMotion.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/town.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townVehicles.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townCurves.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townPeople.js').', "utf8") + "; return { TownScene, TownQuay, TownPurchases, TownPlaces };")(document);

			process.stdout.write(JSON.stringify({ places: TownScene.PLACES, families: TownQuay.FAMILIES, purchases: { place: TownPurchases.PLACE, vat: TownPurchases.VAT, last: TownPurchases.LAST }, investments: TownPlaces.INVESTMENTS, wind: TownPlaces.WIND }));
		') ?? [];

		$constants = new \ReflectionClass(TownSetting::class)->getConstants();
		$keys = array_values(array_filter($constants, fn($name) => str_starts_with($name, 'PLACE_'), ARRAY_FILTER_USE_KEY));
		$places = array_keys($scene['places']);

		// TownSetting fait foi : la charge utile range les comptes par ces constantes, la scène ne fait que les poser
		$missing = array_values(array_diff($keys, $places));
		$unknown = array_values(array_diff($places, $keys));

		$this->assertEquals([], $missing, 'lieu de TownSetting::PLACE_* que TownScene.PLACES (accounting/town/static/js/town.js) ne pose pas, l\'ajouter à la table avec sa place et son modèle : '.implode(', ', $missing));
		$this->assertEquals([], $unknown, 'lieu de TownScene.PLACES (accounting/town/static/js/town.js) qu\'aucune constante TownSetting::PLACE_* ne nomme plus, le retirer de la table : '.implode(', ', $unknown));

		$models = json_decode(file_get_contents(LIME_DIRECTORY.'/accounting/town/static/model/models.json'), TRUE)['models'];

		foreach($scene['places'] as $place => $entry) {

			if($entry['model'] === NULL) {
				continue;
			}

			if($this->assertTrue(array_key_exists($entry['model'], $models), 'le lieu « '.$place.' » demande le modèle « '.$entry['model'].' », que la cuisson du bourg ne porte pas : la scène poserait une dalle à sa place. Recuire (`node base/scene/bake/bake.mjs accounting/town`), ou corriger `model` dans TownScene.PLACES') === FALSE) {
				continue;
			}

			$this->assertTrue(
				array_key_exists($entry['door'], $models[$entry['model']]['anchors']),
				'le lieu « '.$place.' » fait partir ses pièces de l\'ancre « '.$entry['door'].' » du modèle « '.$entry['model'].' », que la cuisson ne porte pas : la rendre au modèle dans Blender, ou corriger `door` dans TownScene.PLACES'
			);

		}

		// Le cochon et la pièce n'ont pas de repli : sans eux, ou sans ce que la scène y lit, elle ne s'ouvre pas
		$this->assertTrue(array_key_exists('piece', $models), 'la cuisson du bourg ne porte pas le modèle « piece », sans lequel la scène ne s\'ouvre pas : le remettre dans accounting/town/model/ puis recuire (`node base/scene/bake/bake.mjs accounting/town`)');

		foreach(['fente', 'bouchon'] as $anchor) {
			$this->assertTrue(array_key_exists($anchor, $models['tresorerie']['anchors'] ?? []), 'le modèle « tresorerie » de la cuisson du bourg ne porte pas l\'ancre « '.$anchor.' », par où les pièces du cochon entrent ou sortent : la rendre au modèle dans Blender puis recuire (`node base/scene/bake/bake.mjs accounting/town`)');
		}

		$this->assertTrue(array_key_exists('girouette', $models['tresorerie']['pivots'] ?? []), 'le modèle « tresorerie » de la cuisson du bourg ne porte pas le pivot « girouette », que la scène fait tourner : le rendre au modèle dans Blender puis recuire (`node base/scene/bake/bake.mjs accounting/town`)');

		// Les pièces au vent : une pièce absente de son modèle, ou sans pivot, resterait immobile sans rien dire
		foreach($scene['wind'] as $place => $names) {

			$model = $scene['places'][$place]['model'] ?? NULL;

			if($this->assertTrue($model !== NULL and array_key_exists($model, $models), 'le lieu « '.$place.' » de TownPlaces.WIND (accounting/town/static/js/town.js) n\'a pas de modèle dans TownScene.PLACES ou dans la cuisson du bourg : corriger la clé de TownPlaces.WIND') === FALSE) {
				continue;
			}

			foreach($names as $name) {
				$this->assertTrue(array_key_exists($name, $models[$model]['pivots'] ?? []) and in_array($name, array_column($models[$model]['parts'], 'name')), 'le lieu « '.$place.' » fait bouger au vent la pièce « '.$name.' » (TownPlaces.WIND, accounting/town/static/js/town.js), que le modèle « '.$model.' » ne porte pas avec son pivot dans la cuisson du bourg : la rendre au modèle dans Blender puis recuire (`node base/scene/bake/bake.mjs accounting/town`), ou corriger le nom');
			}

		}

		// Les familles d'achats : TownSetting fait foi, le quai pose un objet par famille
		$keys = array_values(array_filter($constants, fn($name) => str_starts_with($name, 'FAMILY_'), ARRAY_FILTER_USE_KEY));
		$families = array_keys($scene['families']);

		$missing = array_values(array_diff($keys, $families));
		$unknown = array_values(array_diff($families, $keys));

		$this->assertEquals([], $missing, 'famille de TownSetting::FAMILY_* que TownQuay.FAMILIES (accounting/town/static/js/town.js) ne pose pas, l\'ajouter à la table avec son modèle : '.implode(', ', $missing));
		$this->assertEquals([], $unknown, 'famille de TownQuay.FAMILIES (accounting/town/static/js/town.js) qu\'aucune constante TownSetting::FAMILY_* ne nomme plus, la retirer de la table : '.implode(', ', $unknown));

		$unused = array_values(array_diff($keys, TownSetting::FAMILIES));

		$this->assertEquals([], $unused, 'famille de TownSetting::FAMILY_* à laquelle aucune racine de TownSetting::FAMILIES ne mène, lui donner une racine ou retirer la constante : '.implode(', ', $unused));

		foreach($scene['families'] as $family => $model) {
			$this->assertTrue(array_key_exists($model, $models), 'la famille « '.$family.' » demande le modèle « '.$model.' », que la cuisson du bourg ne porte pas : le quai poserait une boite à sa place. Recuire (`node base/scene/bake/bake.mjs accounting/town`), ou corriger TownQuay.FAMILIES');
		}

		// `getTexts()` est protégée, et un exercice sans mois suffit à lire les noms qu'elle donne aux familles, avec les deux dates
		// qu'elle écrit dans les plaques de la trésorerie, son ouverture et son plus bas
		$ui = new class extends TownUi {
			public function readTexts(array $payload): array {
				// Le nom de la structure ne passe dans aucun des mots que la sentinelle compare
				return $this->getTexts(new \structure\Structure(['name' => '']), $payload, new \Collection());
			}
		};

		$named = array_keys($ui->readTexts(['financialYear' => ['start' => '2026-01-01', 'end' => '2026-12-31', 'months' => [], 'last' => '2026-12-31'], 'treasury' => ['lowest' => ['date' => '2026-01-01']]])['families']);

		$unnamed = array_values(array_diff($keys, $named));

		$this->assertEquals([], $unnamed, 'famille de TownSetting::FAMILY_* que TownUi::getTexts() (accounting/town/ui/Town.u.php) ne nomme pas : son étiquette et sa fiche seraient sans nom, l\'ajouter à la clé `families` : '.implode(', ', $unnamed));

		$orphans = array_values(array_diff($named, $keys));

		$this->assertEquals([], $orphans, 'nom de famille de TownUi::getTexts() (accounting/town/ui/Town.u.php) qu\'aucune constante TownSetting::FAMILY_* ne porte : aucune étiquette ne le lirait, le retirer de la clé `families` ou déclarer la famille dans TownSetting : '.implode(', ', $orphans));

		// Une famille ne range que des comptes du lieu des fournisseurs, le seul dont la charge porte la clé `family`
		foreach(array_keys(TownSetting::FAMILIES) as $root) {
			$this->assertEquals(TownSetting::PLACE_SUPPLIERS, TownLib::getPlace((string)$root), 'la racine « '.$root.' » de TownSetting::FAMILIES mène à un autre lieu que celui des fournisseurs dans TownSetting::PLACES : ses comptes n\'auraient jamais de famille, la retirer ou corriger PLACES');
		}

		$this->assertEquals(TownSetting::PLACE_SUPPLIERS, $scene['purchases']['place'], 'TownPurchases.PLACE (accounting/town/static/js/town.js) ne nomme plus le lieu des fournisseurs de TownSetting : le quai resterait vide, y remettre la valeur de TownSetting::PLACE_SUPPLIERS');
		$this->assertEquals(TownSetting::FAMILY_OTHER, $scene['purchases']['last'], 'TownPurchases.LAST (accounting/town/static/js/town.js) ne nomme plus la famille TownSetting::FAMILY_OTHER : « Autres achats » ne fermerait plus le quai, y remettre sa valeur');
		$this->assertEquals(TownSetting::PLACE_SUPPLIERS, TownLib::getPlace($scene['purchases']['vat']), 'TownPurchases.VAT (accounting/town/static/js/town.js) n\'est plus une racine du lieu des fournisseurs dans TownSetting::PLACES : la ligne « TVA sur ces achats » de la fiche du quai resterait à zéro, y remettre la racine de la TVA déductible du lieu');
		$this->assertEquals(TownSetting::PLACE_INVESTMENTS, $scene['investments'], 'TownPlaces.INVESTMENTS (accounting/town/static/js/town.js) ne nomme plus le lieu TownSetting::PLACE_INVESTMENTS : sa fiche ne listerait plus les immobilisations achetées, y remettre sa valeur');

	}

	/**
	 * Les jeux de l'étalage se tiennent par leur clé entre `TownSales.SETS`, les mots de `TownUi::getTexts()`, les boutons
	 * de `TownUi::get()` et la charge de `TownLib::getSales()`, que `SalesTest` lit en base. Un jeu sans mot ouvrirait une
	 * fiche au titre « undefined », un jeu sans bouton ne se choisirait pas.
	 */
	public function testStallSetsAreNamedAndChosen(): void {

		$scene = $this->evalNode('
			const { readFileSync } = require("node:fs");

			const document = { addEventListener() {} };
			const { TownSales, TownStall } = new Function("document", readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townMotion.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/town.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townVehicles.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townCurves.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townPeople.js').', "utf8") + "; return { TownSales, TownStall };")(document);

			process.stdout.write(JSON.stringify({ sets: TownSales.SETS, model: TownStall.MODEL }));
		') ?? [];

		$sets = $scene['sets'];

		$ui = new class extends TownUi {
			public function readTexts(array $payload): array {
				// Le nom de la structure ne passe dans aucun des mots que la sentinelle compare
				return $this->getTexts(new \structure\Structure(['name' => '']), $payload, new \Collection());
			}
		};

		// Une charge qui porte les ventes d'un exercice sans mois, avec les dates des plaques de la trésorerie, suffit à lire les
		// mots de l'étalage
		$payload = ['financialYear' => ['start' => '2026-01-01', 'end' => '2026-12-31', 'months' => [], 'last' => '2026-12-31'], 'treasury' => ['lowest' => ['date' => '2026-01-01']], 'sales' => array_fill_keys($sets, ['top' => [], 'others' => ['count' => 0]])];
		$texts = $ui->readTexts($payload)['sales'];

		foreach(['sets', 'by', 'others', 'none'] as $key) {

			$named = array_keys($texts[$key]);

			$this->assertEquals($sets, $named, 'la clé `sales.'.$key.'` de TownUi::getTexts() (accounting/town/ui/Town.u.php) ne nomme pas exactement les jeux de TownSales.SETS (accounting/town/static/js/town.js), dans leur ordre : la fiche de l\'étalage écrirait « undefined ». Y mettre une entrée par jeu : '.implode(', ', $sets));

		}

		$models = json_decode(file_get_contents(LIME_DIRECTORY.'/accounting/town/static/model/models.json'), TRUE)['models'];

		$this->assertTrue(array_key_exists($scene['model'], $models), 'l\'étalage demande le modèle « '.$scene['model'].' » (TownStall.MODEL, accounting/town/static/js/town.js), que la cuisson du bourg ne porte pas : ses piles seraient des boites. Recuire (`node base/scene/bake/bake.mjs accounting/town`), ou corriger TownStall.MODEL');

	}

	/**
	 * Les véhicules se montent depuis la paire commune (`base/scene/static/model/models.json`), que le bourg ne cuit pas.
	 * Un modèle qu'elle ne porte pas ne lève rien : `TownVehicles.mount()` laisse la place du véhicule vide. L'attelage se
	 * règle sur les boites des deux modèles, que rien d'autre ne confronte à `TownVehicles.HITCH`. Une pièce mobile sans
	 * son pivot cuit reste fermée, et le camion sans son ancre `chargement`, la palette ou la caisse décharge à vide, sans
	 * erreur non plus.
	 */
	public function testVehiclesAskForModelsOfTheCommonPair(): void {

		$scene = $this->evalNode('
			const { readFileSync } = require("node:fs");

			const document = { addEventListener() {} };
			const { TownVehicles } = new Function("document", readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townMotion.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/town.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townVehicles.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townCurves.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townPeople.js').', "utf8") + "; return { TownVehicles };")(document);

			process.stdout.write(JSON.stringify({
				models: Object.fromEntries(Object.entries(TownVehicles.ROUTES).map(([key, { models }]) => [key, models])), hitch: TownVehicles.HITCH,
				pieces: Object.keys(TownVehicles.PIECES), unload: TownVehicles.ROUTES[TownVehicles.UNLOAD].models[0]
			}));
		') ?? [];

		$models = json_decode(file_get_contents(LIME_DIRECTORY.'/base/scene/static/model/models.json'), TRUE)['models'];

		foreach($scene['models'] as $vehicle => $slugs) {

			foreach($slugs as $slug) {
				$this->assertTrue(array_key_exists($slug, $models), 'le véhicule « '.$vehicle.' » demande le modèle « '.$slug.' » (TownVehicles.ROUTES, accounting/town/static/js/townVehicles.js), que la paire commune ne porte pas : sa place resterait vide, sans erreur. Poser le module dans base/scene/model et recuire (`node base/scene/bake/bake.mjs`), ou corriger `models` dans TownVehicles.ROUTES');
			}

		}

		[$tractor, $trailer] = $scene['models']['tractor'];

		if(array_key_exists($tractor, $models) and array_key_exists($trailer, $models)) {

			// L'arrière du tracteur derrière son origine, et le timon de la remorque devant la sienne, au centimètre
			$hitch = [round(-$models[$tractor]['box'][0][0], 2), round($models[$trailer]['box'][1][0], 2)];

			$this->assertEquals($hitch, $scene['hitch'], 'TownVehicles.HITCH (accounting/town/static/js/townVehicles.js) ne suit plus les boites cuites de « '.$tractor.' » et de « '.$trailer.' » : le timon ne toucherait plus l\'arrière du tracteur, ou le traverserait. Y remettre '.json_encode($hitch));

		}

		$pivots = array_merge(...array_map(fn(string $slug) => array_keys($models[$slug]['pivots'] ?? []), array_merge(...array_values($scene['models']))));

		foreach($scene['pieces'] as $piece) {
			$this->assertTrue(in_array($piece, $pivots), 'la pièce « '.$piece.' » (TownVehicles.PIECES, accounting/town/static/js/townVehicles.js) n\'a de pivot dans aucun modèle de véhicule de la paire commune : elle resterait fermée, sans erreur. Faire recuire le modèle avec sa pièce et son pivot par 3D-Image, ou retirer la pièce de TownVehicles.PIECES');
		}

		$this->assertTrue(isset($models[$scene['unload']]['anchors']['chargement']), 'le modèle « '.$scene['unload'].' » du véhicule qui décharge (TownVehicles.UNLOAD, accounting/town/static/js/townVehicles.js) n\'a pas d\'ancre `chargement` dans la paire commune : la palette ne sortirait pas, sans erreur. Faire recuire le modèle avec son ancre par 3D-Image');

		foreach(['palette', 'caisse'] as $slug) {
			$this->assertTrue(array_key_exists($slug, $models), 'la paire commune ne porte pas le modèle « '.$slug.' », que le camion décharge (TownVehicles.buildPallet(), accounting/town/static/js/townVehicles.js) : il déchargerait à vide, sans erreur. Faire cuire le modèle par 3D-Image');
		}

	}

	/**
	 * Les gens se montent depuis la paire commune, comme les véhicules, par la fabrique des personnages du socle, qui
	 * articule un modèle sur ses `pivots`, et ceux que seul le bourg montre (`TownPeople.TOWNSFOLK`) depuis la paire du
	 * bourg. Une silhouette que sa paire ne porte pas ne lève rien, son poste reste vide ; un modèle sans pivots n'est pas
	 * un personnage, et la fabrique lèverait à son montage. Chacun porte ses deux coudes, que plient une caisse portée
	 * et les poses assises : le bourg n'a pas d'autre façon de les tenir. Les postes tenus à un lieu se lisent de ses
	 * ancres, sans lesquelles la personne manque sans erreur, et le marché aussi, sans lequel personne ne vient à l'étal.
	 */
	public function testPeopleAskForFiguresOfTheCommonPair(): void {

		$scene = $this->evalNode('
			const { readFileSync } = require("node:fs");

			const document = { addEventListener() {} };
			const { TownScene, TownPeople } = new Function("document", readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townMotion.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/town.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townVehicles.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townCurves.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townPeople.js').', "utf8") + "; return { TownScene, TownPeople };")(document);

			process.stdout.write(JSON.stringify({
				cast: TownPeople.CAST, townsfolk: TownPeople.TOWNSFOLK, ceiling: TownPeople.CEILING,
				posts: Object.entries(TownPeople.POSTS).filter(([, post]) => post.place !== undefined).map(([role, { place, anchor }]) => [role, place, TownScene.PLACES[place]?.model ?? null, anchor]),
				unposted: Object.keys(TownPeople.CAST).filter(role => TownPeople.POSTS[role] === undefined),
				gestures: Object.keys(TownPeople.GESTURES).filter(role => TownPeople.CAST[role] === undefined),
				market: [TownPeople.POSTS[TownPeople.SELLER].place, TownScene.PLACES[TownPeople.POSTS[TownPeople.SELLER].place]?.model ?? null, [...new Set([...TownPeople.MARKET.spots, TownPeople.MARKET.stall, TownPeople.MARKET.bend].map(([anchor]) => anchor))]]
			}));
		') ?? [];

		$models = json_decode(file_get_contents(LIME_DIRECTORY.'/base/scene/static/model/models.json'), TRUE)['models'];
		$places = json_decode(file_get_contents(LIME_DIRECTORY.'/accounting/town/static/model/models.json'), TRUE)['models'];

		$this->assertTrue(count($scene['cast']) <= $scene['ceiling'], 'TownPeople.CAST (accounting/town/static/js/townPeople.js) nomme '.count($scene['cast']).' rôles pour un plafond de '.$scene['ceiling'].' personnes (TownPeople.CEILING) : retirer un rôle, le plafond ne se relève pas sans une décision');
		$this->assertEquals([], $scene['unposted'], 'rôle de TownPeople.CAST sans poste dans TownPeople.POSTS (accounting/town/static/js/townPeople.js), lui en donner un : '.implode(', ', $scene['unposted']));
		$this->assertEquals([], $scene['gestures'], 'geste de TownPeople.GESTURES (accounting/town/static/js/townPeople.js) dont le rôle n\'est plus dans TownPeople.CAST, le retirer : '.implode(', ', $scene['gestures']));

		foreach($scene['cast'] as $role => $slug) {

			[$pair, $name, $source] = in_array($role, $scene['townsfolk']) ? [$places, 'la paire du bourg', 'accounting/town/model` et recuire (`node base/scene/bake/bake.mjs accounting/town`)'] : [$models, 'la paire commune', 'base/scene/model` et recuire (`node base/scene/bake/bake.mjs`)'];

			if($this->assertTrue(array_key_exists($slug, $pair), 'le rôle « '.$role.' » demande la silhouette « '.$slug.' » (TownPeople.CAST, accounting/town/static/js/townPeople.js), que '.$name.' ne porte pas : son poste resterait vide, sans erreur. Poser le module dans `'.$source.', ou corriger TownPeople.CAST')) {
				$this->assertTrue(($pair[$slug]['pivots'] ?? []) !== [], 'la silhouette « '.$slug.' » du rôle « '.$role.' » (TownPeople.CAST, accounting/town/static/js/townPeople.js) n\'a pas de `pivots` dans '.$name.' : ce n\'est pas un personnage, la fabrique du socle lèverait à son montage. Corriger TownPeople.CAST');
				$this->assertTrue(array_key_exists('tete', $pair[$slug]['pivots'] ?? []), 'la silhouette « '.$slug.' » du rôle « '.$role.' » (TownPeople.CAST, accounting/town/static/js/townPeople.js) n\'a pas d\'os `tete` dans '.$name.', où vise la foudre (TownPeople.getHeads(), TownLightning) : un clic sur un nuage ferait lever la scène. Corriger TownPeople.CAST');
				foreach(['avantBrasG', 'avantBrasD'] as $elbow) {
					$this->assertTrue(array_key_exists($elbow, $pair[$slug]['pivots'] ?? []), 'la silhouette « '.$slug.' » du rôle « '.$role.' » (TownPeople.CAST, accounting/town/static/js/townPeople.js) n\'a pas d\'os `'.$elbow.'` dans '.$name.' : TownPeople.getJoints() lit ses coudes sans garde, et une caisse portée se tient bras pliés. La relivrer par `livrer.mjs --coudes`, ou corriger TownPeople.CAST');
				}
			}

		}

		foreach($scene['posts'] as [$role, $place, $model, $anchor]) {
			$this->assertTrue($model !== NULL and array_key_exists($anchor, $places[$model]['anchors'] ?? []), 'le poste du rôle « '.$role.' » (TownPeople.POSTS, accounting/town/static/js/townPeople.js) se lit de l\'ancre « '.$anchor.' » du lieu « '.$place.' », que la cuisson du bourg ne porte pas : la personne manquerait, sans erreur. Recuire (`node base/scene/bake/bake.mjs accounting/town`), ou corriger le poste');
		}

		[$place, $model, $marketAnchors] = $scene['market'];

		foreach($marketAnchors as $anchor) {
			$this->assertTrue($model !== NULL and array_key_exists($anchor, $places[$model]['anchors'] ?? []), 'le marché (TownPeople.MARKET, accounting/town/static/js/townPeople.js) se lit de l\'ancre « '.$anchor.' » du lieu « '.$place.' », que la cuisson du bourg ne porte pas : personne ne viendrait à l\'étal, sans erreur. Recuire (`node base/scene/bake/bake.mjs accounting/town`), ou corriger TownPeople.MARKET');
		}

	}

	/**
	 * Les animaux du bourg lisent des os et des ancres par leur nom dans les modèles de la cuisson du bourg, et la mare dans
	 * la paire commune. Un nom absent fait lever la page : une ancre empêche le bourg de se dessiner, un os fige la scène à
	 * la première image. Un os se cherche parmi les pivots, une ancre parmi les ancres : la scène ne lit pas l'un pour l'autre.
	 */
	public function testAnimalsReadNamesTheBakeCarries(): void {

		$scene = $this->evalNode('
			const { readFileSync } = require("node:fs");

			const document = { addEventListener() {} };
			const { TownAnimals } = new Function("document", readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/town.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townVehicles.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townCurves.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townAnimals.js').', "utf8") + "; return { TownAnimals };")(document);

			process.stdout.write(JSON.stringify({ names: TownAnimals.NAMES, pond: TownAnimals.POND.model }));
		') ?? [];

		$models = json_decode(file_get_contents(LIME_DIRECTORY.'/accounting/town/static/model/models.json'), TRUE)['models'];
		$common = json_decode(file_get_contents(LIME_DIRECTORY.'/base/scene/static/model/models.json'), TRUE)['models'];

		$this->assertTrue(array_key_exists($scene['pond'], $common), 'la mare des animaux (TownAnimals.POND, accounting/town/static/js/townAnimals.js) est le modèle « '.$scene['pond'].' », que la paire commune ne porte pas : la grenouille n\'aurait pas où se poser. Corriger TownAnimals.POND');

		foreach($scene['names'] as $slug => $names) {

			if($this->assertTrue(array_key_exists($slug, $models), 'l\'animal « '.$slug.' » (TownAnimals.NAMES, accounting/town/static/js/townAnimals.js) n\'est pas dans la cuisson du bourg. Poser son module dans accounting/town/model et recuire (`node base/scene/bake/bake.mjs accounting/town`)') === FALSE) {
				continue;
			}

			foreach($names['bones'] as $name) {
				$this->assertTrue(array_key_exists($name, $models[$slug]['pivots'] ?? []), 'l\'animal « '.$slug.' » fait tourner l\'os « '.$name.' » (TownAnimals.NAMES, accounting/town/static/js/townAnimals.js), que son modèle ne porte pas en pivot dans la cuisson du bourg : la scène lèverait à chaque image et resterait figée. Recuire (`node base/scene/bake/bake.mjs accounting/town`), ou corriger le nom');
			}

			foreach($names['anchors'] as $name) {
				$this->assertTrue(array_key_exists($name, $models[$slug]['anchors'] ?? []), 'l\'animal « '.$slug.' » pose sur l\'ancre « '.$name.' » (TownAnimals.NAMES, accounting/town/static/js/townAnimals.js), que son modèle ne porte pas dans la cuisson du bourg : le bourg ne se dessinerait pas. Recuire (`node base/scene/bake/bake.mjs accounting/town`), ou corriger le nom');
			}

		}

	}

	/**
	 * La montgolfière lit de même, dans la cuisson du bourg, l'os de sa flamme, les deux places de sa nacelle et le bras qui
	 * salue de chacun de ses passagers. Un nom absent fait lever la page : une ancre ou un modèle empêche le bourg de se
	 * dessiner, un os fige la scène à l'image où elle passe.
	 */
	public function testBalloonReadsNamesTheBakeCarries(): void {

		$scene = $this->evalNode('
			const { readFileSync } = require("node:fs");

			const document = { addEventListener() {} };
			const { TownBalloon } = new Function("document", readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/town.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townVehicles.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townCurves.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townSeason.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townSky.js').', "utf8") + "; return { TownBalloon };")(document);

			process.stdout.write(JSON.stringify({ names: TownBalloon.NAMES, crew: TownBalloon.CREW }));
		') ?? [];

		$models = json_decode(file_get_contents(LIME_DIRECTORY.'/accounting/town/static/model/models.json'), TRUE)['models'];

		foreach($scene['crew'] as ['slug' => $slug, 'anchor' => $anchor, 'arm' => $arm]) {
			$this->assertTrue(in_array($anchor, $scene['names']['montgolfiere']['anchors'] ?? []) and in_array($arm, $scene['names'][$slug]['bones'] ?? []), 'le passager « '.$slug.' » se pose sur l\'ancre « '.$anchor.' » et salue de l\'os « '.$arm.' » (TownBalloon.CREW, accounting/town/static/js/townSky.js), que TownBalloon.NAMES ne déclare pas : les ajouter à TownBalloon.NAMES');
		}

		foreach($scene['names'] as $slug => $names) {

			if($this->assertTrue(array_key_exists($slug, $models), 'le modèle « '.$slug.' » de la montgolfière (TownBalloon.NAMES, accounting/town/static/js/townSky.js) n\'est pas dans la cuisson du bourg. Poser son module dans accounting/town/model et recuire (`node base/scene/bake/bake.mjs accounting/town`)') === FALSE) {
				continue;
			}

			foreach($names['bones'] as $name) {
				$this->assertTrue(array_key_exists($name, $models[$slug]['pivots'] ?? []), 'le modèle « '.$slug.' » fait tourner l\'os « '.$name.' » (TownBalloon.NAMES, accounting/town/static/js/townSky.js), qu\'il ne porte pas en pivot dans la cuisson du bourg : la scène lèverait au passage de la montgolfière et resterait figée. Recuire (`node base/scene/bake/bake.mjs accounting/town`), ou corriger le nom');
			}

			foreach($names['anchors'] as $name) {
				$this->assertTrue(array_key_exists($name, $models[$slug]['anchors'] ?? []), 'le modèle « '.$slug.' » pose sur l\'ancre « '.$name.' » (TownBalloon.NAMES, accounting/town/static/js/townSky.js), qu\'il ne porte pas dans la cuisson du bourg : le bourg ne se dessinerait pas. Recuire (`node base/scene/bake/bake.mjs accounting/town`), ou corriger le nom');
			}

		}

	}

	/**
	 * Le décor pose ses modèles depuis la cuisson du bourg sans demander s'ils y sont, lit leurs os et leurs ancres par leur
	 * nom, la fenêtre des associés depuis une ancre de leur maison, et la brouette, avec l'ancre de sa roue, et la personne de
	 * cette fenêtre, avec l'os de sa tête, dans la paire commune. Un modèle ou une ancre absents empêchent le bourg de se
	 * dessiner, un os le fige à la première image.
	 */
	public function testDecorReadsNamesTheBakeCarries(): void {

		$scene = $this->evalNode('
			const { readFileSync } = require("node:fs");

			const document = { addEventListener() {} };
			const { TownScene, TownDecor } = new Function("document", ["town.js", "townVehicles.js", "townCurves.js", "townMotion.js", "townPeople.js", "townAnimals.js", "townDecor.js"].map(file => readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/').' + file, "utf8")).join("\n") + "; return { TownScene, TownDecor };")(document);

			const { place, anchor } = TownDecor.WINDOW;

			process.stdout.write(JSON.stringify({
				names: TownDecor.NAMES,
				posed: [...Object.keys(TownDecor.SPOTS), "piece"],
				barrow: TownDecor.BARROW,
				peeker: TownDecor.PEEKER.model,
				window: [TownScene.PLACES[place].model, anchor]
			}));
		') ?? [];

		$models = json_decode(file_get_contents(LIME_DIRECTORY.'/accounting/town/static/model/models.json'), TRUE)['models'];
		$common = json_decode(file_get_contents(LIME_DIRECTORY.'/base/scene/static/model/models.json'), TRUE)['models'];

		$missing = array_values(array_diff($scene['posed'], array_keys($models)));

		$this->assertEquals([], $missing, 'modèles du décor (TownDecor, accounting/town/static/js/townDecor.js) que la cuisson du bourg ne porte pas : le bourg ne se dessinerait pas. Poser leur module dans accounting/town/model et recuire (`node base/scene/bake/bake.mjs accounting/town`) : '.implode(', ', $missing));

		foreach($scene['names'] as $slug => $names) {

			if($this->assertTrue(array_key_exists($slug, $models), 'le modèle « '.$slug.' » du décor (TownDecor.NAMES, accounting/town/static/js/townDecor.js) n\'est pas dans la cuisson du bourg. Poser son module dans accounting/town/model et recuire (`node base/scene/bake/bake.mjs accounting/town`)') === FALSE) {
				continue;
			}

			foreach($names['bones'] as $name) {
				$this->assertTrue(array_key_exists($name, $models[$slug]['pivots'] ?? []), 'le modèle « '.$slug.' » du décor fait tourner l\'os « '.$name.' » (TownDecor.NAMES, accounting/town/static/js/townDecor.js), qu\'il ne porte pas en pivot dans la cuisson du bourg : la scène lèverait à la première image. Recuire (`node base/scene/bake/bake.mjs accounting/town`), ou corriger le nom');
			}

			foreach($names['anchors'] as $name) {
				$this->assertTrue(array_key_exists($name, $models[$slug]['anchors'] ?? []), 'le modèle « '.$slug.' » du décor pose sur l\'ancre « '.$name.' » (TownDecor.NAMES, accounting/town/static/js/townDecor.js), qu\'il ne porte pas dans la cuisson du bourg : le bourg ne se dessinerait pas. Recuire (`node base/scene/bake/bake.mjs accounting/town`), ou corriger le nom');
			}

		}

		[$house, $anchor] = $scene['window'];

		$this->assertTrue(array_key_exists($anchor, $models[$house]['anchors'] ?? []), 'la fenêtre des associés se lit depuis l\'ancre « '.$anchor.' » du modèle « '.$house.' » (TownDecor.WINDOW, accounting/town/static/js/townDecor.js), qu\'il ne porte pas : le bourg ne se dessinerait pas. Corriger TownDecor.WINDOW');

		['model' => $barrow, 'anchor' => $wheel] = $scene['barrow'];

		if($this->assertTrue(array_key_exists($barrow, $common), 'la brouette du décor (TownDecor.BARROW, accounting/town/static/js/townDecor.js) est le modèle « '.$barrow.' », que la paire commune ne porte pas : elle ne se poserait jamais. Corriger TownDecor.BARROW')) {
			$this->assertTrue(array_key_exists($wheel, $common[$barrow]['anchors'] ?? []), 'la brouette du décor penche sur l\'ancre « '.$wheel.' » (TownDecor.BARROW, accounting/town/static/js/townDecor.js), que son modèle ne porte pas dans la paire commune : la scène lèverait à son arrivée. Corriger TownDecor.BARROW');
		}

		$peeker = $scene['peeker'];

		if($this->assertTrue(array_key_exists($peeker, $common), 'la personne de la fenêtre des associés (TownDecor.PEEKER, accounting/town/static/js/townDecor.js) est le modèle « '.$peeker.' », que la paire commune ne porte pas : elle ne se poserait jamais. Corriger TownDecor.PEEKER')) {
			$this->assertTrue(array_key_exists('tete', $common[$peeker]['pivots'] ?? []), 'la personne de la fenêtre des associés tourne l\'os « tete » (TownDecor.updatePeek(), accounting/town/static/js/townDecor.js), que son modèle ne porte pas en pivot dans la paire commune : la scène lèverait à son arrivée. Relivrer le modèle par le skill 3d-perso');
		}

	}

	/**
	 * Les arbres posent leurs essences, leurs oiseaux et la silhouette de chaque poste depuis la paire commune sans demander
	 * s'ils y sont. Une essence qui manque à la cuisson empêche les arbres de se monter, une essence que son kit du décor ne tire
	 * plus d'aucune graine fait lever `TownTrees.getSeed()`.
	 */
	public function testTreesReadNamesTheBakeCarries(): void {

		$scene = $this->evalNode('
			const { readFileSync } = require("node:fs");

			const document = { addEventListener() {} };
			const files = ["base/scene/static/js/plan.js", "base/scene/static/js/crew.js", "production/series/static/js/seriesSheet.js", "production/map/static/js/scene.js", "production/map/static/js/sceneLayer.js", "production/map/static/js/sceneDecor.js", "production/map/static/js/sceneFauna.js", "accounting/town/static/js/town.js", "accounting/town/static/js/townVehicles.js", "accounting/town/static/js/townCurves.js", "accounting/town/static/js/townMotion.js", "accounting/town/static/js/townPeople.js", "accounting/town/static/js/townTrees.js"];
			const { MapSceneDecor, MapSceneCrops, TownPeople, TownTrees } = new Function("document", files.map(file => readFileSync('.json_encode(LIME_DIRECTORY.'/').' + file, "utf8")).join("\n") + "; return { MapSceneDecor, MapSceneCrops, TownPeople, TownTrees };")(document);

			// Les essences que leur kit tire, sur autant de graines que `getSeed()` en essaie
			const essences = Object.values(TownTrees.ESSENCES);
			const drawn = essences.filter(([kit, slug]) => Array.from({ length: TownTrees.SEEDS }, (_, seed) => MapSceneDecor.KITS[kit].plants(MapSceneCrops.random(seed + 1))[0].slug).includes(slug));

			process.stdout.write(JSON.stringify({
				wanted: essences.map(([, slug]) => slug),
				drawn: drawn.map(([, slug]) => slug),
				birds: ["merle", "merle.vol", "rouge-gorge", "rouge-gorge.vol"],
				posts: Object.entries(TownPeople.POSTS).filter(([, post]) => post.at !== undefined).map(([name]) => TownPeople.CAST[name])
			}));
		') ?? [];

		$common = json_decode(file_get_contents(LIME_DIRECTORY.'/base/scene/static/model/models.json'), TRUE)['models'];

		$this->assertTrue(count($scene['wanted'] ?? []) > 0, 'TownTrees.ESSENCES nomme des essences');

		$missing = array_values(array_diff(array_merge($scene['wanted'] ?? [], $scene['birds'] ?? [], $scene['posts'] ?? []), array_keys($common)));
		$this->assertEquals([], $missing, 'modèles que les arbres du bourg (TownTrees, accounting/town/static/js/townTrees.js) lisent dans la paire commune, qui ne les porte pas : les arbres ne se monteraient pas. Recuire la paire commune, ou corriger TownTrees.ESSENCES : '.implode(', ', $missing));

		$lost = array_values(array_diff($scene['wanted'] ?? [], $scene['drawn'] ?? []));
		$this->assertEquals([], $lost, 'essences (TownTrees.ESSENCES, accounting/town/static/js/townTrees.js) que leur kit du décor ne tire plus d\'aucune graine : TownTrees.getSeed() lèverait et les arbres ne se monteraient pas. Corriger TownTrees.ESSENCES : '.implode(', ', $lost));

	}

}
?>
