<?php
namespace plant;

/**
 * Une fournée d'espèces qui entre au référentiel, puis dans chaque structure.
 *
 * Trois temps, dans cet ordre : le référentiel, le rattachement de ce que les structures ont déjà saisi, puis la
 * copie dans chaque structure. Le rattachement vient avant la copie parce qu'il écrit le fqn : une espèce créée à
 * la main n'en a pas, la copie ne la reconnaîtrait pas et la doublerait. Les structures qui cultivent déjà une
 * espèce de la fournée sont justement celles qui l'ont saisie elles-mêmes, et c'est là que les relevés de prix ont
 * leurs données.
 *
 * Une fournée est indexée par fqn, et chaque espèce y porte `name`, `family` (un fqn), `color`, `cycle`, `organ`,
 * `usage` (une colonne `usage*`), `names` et `accepted`.
 *
 * `names` nomme l'espèce dans un nom saisi : un de ces mots doit être présent, et un nom qui en porte de deux espèces
 * ne se tranche pas. `accepted` est ce qu'on tolère autour : un seul mot inconnu et l'on renonce, parce qu'il peut
 * être ce qui distingue. « Immortelle italienne » (Helichrysum italicum, la plante curry) n'est pas l'immortelle à
 * bractées, et « grande camomille » (Tanacetum parthenium) n'est pas une camomille. Les noms écartés sont rendus
 * dans le compte rendu, c'est de là que sort la fournée suivante.
 *
 * Tout se rejoue sans dommage : rien n'est recréé, et un rattachement déjà écrit sort des candidats (fqn et
 * référence renseignés). Sans `$write`, rien n'est écrit et le compte rendu dit ce qui le serait.
 */
class PlantReferenceLib {

	const USAGES = ['usageVegetable', 'usageFruit', 'usageSmallFruit', 'usageFlower', 'usageAromatic', 'usageMushroom', 'usageField'];

	/*
	 * L'arbre et le fruit vont sous la même espèce, comme « mirabellier » sous la mirabelle : les relevés de prix les
	 * cotent au même grain. Le pomelo prend aussi « pamplemousse », le nom que lui donnent les étals.
	 *
	 * `accepted` reste vide : la simulation du 2026-11-30 sur la base de développement n'a trouvé aucun nom saisi qui
	 * porte un de ces mots. « Orange » et « citron » nomment aussi une couleur et un goût, et « carotte orange » ou
	 * « thym citron » portent un mot hors de la fournée, qui les écarte.
	 */
	const FRUITS = [
		'amande' => [
			'name' => 'Amande',
			'family' => 'rosaceae',
			'color' => '#d9a766',
			'names' => ['amande', 'amandes', 'amandier', 'amandiers'],
			'accepted' => [],
		],
		'citron' => [
			'name' => 'Citron',
			'family' => 'rutaceae',
			'color' => '#fada2a',
			'names' => ['citron', 'citrons', 'citronnier', 'citronniers'],
			'accepted' => [],
		],
		'clementine' => [
			'name' => 'Clémentine',
			'family' => 'rutaceae',
			'color' => '#e5520c',
			'names' => ['clementine', 'clementines', 'clementinier', 'clementiniers'],
			'accepted' => [],
		],
		'grenade' => [
			'name' => 'Grenade',
			'family' => 'lythraceae',
			'color' => '#c02233',
			'names' => ['grenade', 'grenades', 'grenadier', 'grenadiers'],
			'accepted' => [],
		],
		'jujube' => [
			'name' => 'Jujube',
			'family' => 'rhamnaceae',
			'color' => '#a8321f',
			'names' => ['jujube', 'jujubes', 'jujubier', 'jujubiers'],
			'accepted' => [],
		],
		'kaki' => [
			'name' => 'Kaki',
			'family' => 'ebenaceae',
			'color' => '#fd8600',
			'names' => ['kaki', 'kakis', 'plaqueminier', 'plaqueminiers'],
			'accepted' => [],
		],
		'kumquat' => [
			'name' => 'Kumquat',
			'family' => 'rutaceae',
			'color' => '#fb9a1e',
			'names' => ['kumquat', 'kumquats'],
			'accepted' => [],
		],
		'mandarine' => [
			'name' => 'Mandarine',
			'family' => 'rutaceae',
			'color' => '#ffb347',
			'names' => ['mandarine', 'mandarines', 'mandarinier', 'mandariniers'],
			'accepted' => [],
		],
		'orange' => [
			'name' => 'Orange',
			'family' => 'rutaceae',
			'color' => '#f99b1f',
			'names' => ['orange', 'oranges', 'oranger', 'orangers'],
			'accepted' => [],
		],
		'pistache' => [
			'name' => 'Pistache',
			'family' => 'anacardiaceae',
			'color' => '#93bc3c',
			'names' => ['pistache', 'pistaches', 'pistachier', 'pistachiers'],
			'accepted' => [],
		],
		'pomelo' => [
			'name' => 'Pomelo',
			'family' => 'rutaceae',
			'color' => '#d7dc5e',
			'names' => ['pomelo', 'pomelos', 'pamplemousse', 'pamplemousses', 'pamplemoussier', 'pamplemoussiers'],
			'accepted' => [],
		],
	];

	/**
	 * Les fruits de `migration/2026-11-30-bibliotheque-fruits.php`, au format de la fournée : onze arbres
	 * fruitiers, dont on mange le fruit.
	 */
	public static function getFruits(): array {

		return array_map(fn(array $plant) => $plant + [
			'cycle' => Plant::PERENNIAL,
			'organ' => Plant::FRUIT,
			'usage' => 'usageFruit',
		], self::FRUITS);

	}

	/**
	 * Les familles qui manquent au référentiel, indexées par fqn, chacune avec son `name`. Rend l'état de chacune :
	 * `existing`, `created`, ou `missing` sans `$write`.
	 */
	public static function createFamilies(array $families, bool $write): array {

		$states = [];

		foreach($families as $fqn => $family) {

			if(\reference\PlantFamily::model()->whereFqn($fqn)->exists()) {
				$states[$fqn] = 'existing';
				continue;
			}

			if($write === FALSE) {
				$states[$fqn] = 'missing';
				continue;
			}

			// build() validerait une saisie, et le référentiel n'en a aucune : ces valeurs sont écrites par OTF.
			\reference\PlantFamilyLib::create(new \reference\PlantFamily([
				'name' => $family['name'],
				'fqn' => $fqn,
			]));

			$states[$fqn] = 'created';

		}

		return $states;

	}

	/**
	 * Les espèces de la fournée dans le référentiel. Chacune reçoit son modèle sous `ePlant`, vide sans `$write`
	 * quand il reste à créer, et l'état de sa création sous `state`.
	 *
	 * Les familles sont botaniques : une famille absente est une faute de frappe dans la fournée, ou une famille
	 * que `createFamilies()` n'a pas encore créée.
	 */
	public static function createPlants(array $plants, bool $write): array {

		// Toutes les familles avant la première espèce : une faute de frappe arrête la fournée entière, pas sa fin.
		$cPlantFamily = new \Collection();

		foreach(array_unique(array_column($plants, 'family')) as $familyFqn) {

			$ePlantFamily = \reference\PlantFamilyLib::getByFqn($familyFqn);

			if($ePlantFamily->empty() and $write) {
				throw new \Exception('Famille '.$familyFqn.' introuvable');
			}

			$cPlantFamily[$familyFqn] = $ePlantFamily;

		}

		foreach($plants as $fqn => $plant) {

			$ePlantFamily = $cPlantFamily[$plant['family']];

			$ePlantReference = \reference\Plant::model()
				->select(['id', 'family'])
				->whereFqn($fqn)
				->get();

			if($ePlantReference->exists()) {
				$plants[$fqn]['state'] = 'existing';
			} else if($write === FALSE) {
				// Le modèle à créer, sans id : le rattachement simulé lit sa famille.
				$ePlantReference = new \reference\Plant(['family' => $ePlantFamily]);
				$plants[$fqn]['state'] = 'missing';
			} else {

				// build() validerait une saisie, et le référentiel n'en a aucune : ces valeurs sont écrites par OTF.
				$ePlantReference = new \reference\Plant([
					'name' => $plant['name'],
					'fqn' => $fqn,
					'cycle' => $plant['cycle'],
					'organ' => $plant['organ'],
					'color' => $plant['color'],
					'family' => $ePlantFamily,
					'storage' => 0,
					$plant['usage'] => TRUE
				]);

				\reference\PlantLib::create($ePlantReference);

				$plants[$fqn]['state'] = 'created';

			}

			$plants[$fqn]['ePlant'] = $ePlantReference;

		}

		return $plants;

	}

	/**
	 * Les structures qui reçoivent une fournée : celles qui sont installées, hors du décor des tests et des fermes de
	 * démonstration. Une structure dont la base ne porte pas d'espèces n'a rien à rattacher ni à
	 * compléter, et la lire échouerait.
	 */
	public static function getStructures(): \Collection {

		return \structure\Structure::model()
			->select(['id'])
			->whereId('NOT IN', \structure\StructureLib::getNotInstalledSql())
			->sort(['id' => SORT_ASC])
			->getCollection()
			->find(function(\structure\Structure $eStructure) {
				$base = \structure\StructureSetting::getDatabaseName($eStructure);
				return (\data\SchemaLib::hasDatabase($base) and \data\SchemaLib::hasTable($base, Plant::model()->getTable()));
			});

	}

	/**
	 * L'espèce de la fournée qu'un nom saisi désigne : son fqn, NULL quand le nom n'en nomme aucune, ou la raison
	 * pour laquelle on renonce, sous `blocked`.
	 */
	public static function match(string $name, array $plants): array {

		$words = explode(' ', toFqn($name, ' '));

		$found = [];

		foreach($plants as $fqn => $plant) {

			if(array_intersect($words, $plant['names']) !== []) {
				$found[] = $fqn;
			}

		}

		if($found === []) {
			return ['fqn' => NULL, 'blocked' => NULL];
		}

		if(count($found) > 1) {
			return ['fqn' => NULL, 'blocked' => implode(' + ', $found)];
		}

		$fqn = $found[0];
		$unknown = array_diff($words, $plants[$fqn]['names'], $plants[$fqn]['accepted']);

		if($unknown !== []) {
			return ['fqn' => NULL, 'blocked' => implode(', ', $unknown)];
		}

		return ['fqn' => $fqn, 'blocked' => NULL];

	}

	/**
	 * Le rattachement puis la copie, structure par structure, d'une fournée passée par `createPlants()`.
	 */
	public static function spread(array $plants, \Collection $cStructure, bool $write): array {

		$report = [
			'examined' => 0,
			'attached' => array_fill_keys(array_keys($plants), []),
			'blocked' => [],
			'served' => 0,
			'created' => array_fill_keys(array_keys($plants), 0),
			'existing' => array_fill_keys(array_keys($plants), 0),
			'doubles' => [],
		];

		\structure\StructureLib::runByStructures($cStructure, function(\structure\Structure $eStructure) use($plants, $write, &$report) {

			$attachedHere = self::attach($eStructure, $plants, $write, $report);

			self::copy($eStructure, $plants, $attachedHere, $write, $report);

			// Ce que la copie a doublé avant que le rattachement ne passe devant elle : une copie du référentiel posée
			// à côté de l'espèce que la structure avait déjà saisie. Rien n'est supprimé, la copie peut avoir servi
			// depuis, et c'est une décision, pas une migration.
			$cPlantDouble = Plant::model()
				->select(['fqn', 'names' => new \Sql('GROUP_CONCAT(name SEPARATOR " | ")')])
				->whereStructure($eStructure)
				->whereFqn('IN', array_keys($plants))
				->group(['fqn'])
				->having(new \Sql('COUNT(*) > 1'))
				->getCollection();

			foreach($cPlantDouble as $ePlantDouble) {
				$report['doubles'][] = 'structure '.$eStructure['id'].', '.$ePlantDouble['fqn'].', '.$ePlantDouble['names'];
			}

		});

		return $report;

	}

	/**
	 * Rattache à la fournée les espèces que la structure a saisies à la main, et rend celles de la fournée qu'elle
	 * porte ainsi : la copie n'a plus rien à y faire, et sans `$write` rien n'est écrit pour le lui dire.
	 */
	private static function attach(\structure\Structure $eStructure, array $plants, bool $write, array &$report): array {

		// Une espèce créée à la main n'a ni fqn ni référence : c'est tout ce qui la distingue d'une copie du référentiel.
		$cPlantStructure = Plant::model()
			->select(['id', 'name', 'structure', 'family', ...self::USAGES])
			->whereStructure($eStructure)
			->whereFqn(NULL)
			->whereReference(NULL)
			->getCollection();

		$report['examined'] += $cPlantStructure->count();

		$attachedHere = [];

		foreach($cPlantStructure as $ePlantStructure) {

			$match = self::match($ePlantStructure['name'], $plants);

			if($match['blocked'] !== NULL) {
				$report['blocked'][$ePlantStructure['name']] = $match['blocked'];
			}

			if($match['fqn'] === NULL) {
				continue;
			}

			$fqn = $match['fqn'];
			$ePlant = $plants[$fqn]['ePlant'];

			$ePlantStructure['fqn'] = $fqn;
			$ePlantStructure['reference'] = $ePlant;

			$properties = ['fqn', 'reference'];

			// Ce que la structure n'a pas renseigné, la référence le donne ; ce qu'elle a renseigné lui appartient,
			// même quand elle surprend.
			if($ePlantStructure['family']->empty() and $ePlant['family']->notEmpty()) {
				$ePlantStructure['family'] = $ePlant['family'];
				$properties[] = 'family';
			}

			if(array_filter($ePlantStructure->extracts(self::USAGES)) === []) {
				$ePlantStructure[$plants[$fqn]['usage']] = TRUE;
				$properties[] = $plants[$fqn]['usage'];
			}

			if($write) {
				PlantLib::update($ePlantStructure, $properties);
			}

			$report['attached'][$fqn][$ePlantStructure['name']] ??= 0;
			$report['attached'][$fqn][$ePlantStructure['name']]++;

			$attachedHere[$fqn] = TRUE;

		}

		return $attachedHere;

	}

	/**
	 * Copie la fournée dans une structure qui a reçu le référentiel, sauf les espèces qu'elle porte déjà, par leur fqn
	 * ou par leur nom. Une structure qui a reçu le référentiel se reconnaît à une espèce qu'il a donnée à toutes.
	 */
	private static function copy(\structure\Structure $eStructure, array $plants, array $attachedHere, bool $write, array &$report): void {

		$isServed = Plant::model()
			->whereStructure($eStructure)
			->whereFqn('carotte')
			->exists();

		if($isServed === FALSE) {
			return;
		}

		$report['served']++;

		foreach($plants as $fqn => $plant) {

			// Le nom aussi : une espèce saisie sous le même nom qu'on n'a pas su rattacher, que (structure, name)
			// refuse de doubler.
			if(
				isset($attachedHere[$fqn]) or
				Plant::model()
					->whereStructure($eStructure)
					->or(
						fn() => $this->whereFqn($fqn),
						fn() => $this->whereName($plant['name'])
					)
					->exists()
			) {
				$report['existing'][$fqn]++;
				continue;
			}

			$report['created'][$fqn]++;

			if($write === FALSE) {
				continue;
			}

			// build() est sans objet : la copie reprend un référentiel écrit par OTF, sans saisie à valider, comme
			// `PlantLib::duplicateForStructure()`.
			PlantLib::create(new Plant([
				'name' => $plant['name'],
				'fqn' => $fqn,
				'cycle' => $plant['cycle'],
				'organ' => $plant['organ'],
				'color' => $plant['color'],
				'family' => $plant['ePlant']['family'],
				$plant['usage'] => TRUE,
				'structure' => $eStructure,
				'reference' => $plant['ePlant']
			]));

		}

	}

	/**
	 * Le compte rendu, ligne par ligne, pour la console de qui joue la fournée.
	 */
	public static function getReport(array $plants, array $report): array {

		$lines = [];

		$lines[] = $report['examined'].' espèces saisies par les structures examinées';

		foreach($report['attached'] as $fqn => $names) {
			$lines[] = '  '.$fqn.', '.array_sum($names).' rattachements'.($names === [] ? '' : ' : '.implode(', ', array_map(fn($name, $count) => '« '.$name.' » ×'.$count, array_keys($names), $names)));
		}

		if($report['blocked'] !== []) {

			$lines[] = count($report['blocked']).' noms écartés, à trancher à la main ou à admettre dans accepted :';

			foreach($report['blocked'] as $name => $reason) {
				$lines[] = '  « '.$name.' », '.$reason;
			}

		}

		$lines[] = $report['served'].' structures à servir';

		foreach($plants as $fqn => $plant) {
			$lines[] = '  '.$fqn.', '.$report['created'][$fqn].' structures servies, '.$report['existing'][$fqn].' déjà pourvues';
		}

		if($report['doubles'] !== []) {
			$lines[] = count($report['doubles']).' structures portent deux fois la même espèce, à trancher à la main :';
			array_push($lines, ...array_map(fn($double) => '  '.$double, $report['doubles']));
		}

		return $lines;

	}

}
?>
