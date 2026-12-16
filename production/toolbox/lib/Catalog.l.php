<?php
namespace toolbox;

/**
 * Les produits autorisés (planche pf-catalogue-phyto, arbitrée le 29/09, Q1 B et Q2 B) :
 * le catalogue E-Phy cherché par espèce, par cible et par produit, pour trouver ce qui convient à une
 * culture. Rien ne s'y écrit, sauf l'inscription de l'outil à sa première ouverture.
 *
 * Ne s'y lisent que les produits autorisés à ce jour, hors de la gamme réservée aux jardins
 * (`reference\Phyto.amateur`) : un produit retiré ou amateur n'est pas une réponse à « que puis-je
 * employer ». Un critère au plus par famille, chacun porté par l'adresse de la page (`getFilters()`).
 * Sans critère, la liste porte tout le catalogue, pour que l'écran ne s'ouvre pas vide (retour de
 * du 29/09).
 */
class CatalogLib {

	/**
	 * Comme le calculateur des densités (`DensityLib::open()`), la recherche n'enregistre rien : c'est
	 * sa première ouverture qui en fait un outil de la structure, et lui donne sa roue et son étoile.
	 */
	public static function open(\structure\Structure $eStructure): void {

		if(in_array(ToolboxSetting::TOOL_CATALOG, $eStructure->conf(\structure\Feature::class)['hasToolbox'])) {
			return;
		}

		\structure\FeatureLib::addToolbox($eStructure, ToolboxSetting::TOOL_CATALOG);

		\structure\FeatureLib::forget($eStructure);

	}

	/**
	 * Les critères lus dans la requête. Un critère qui ne désigne rien (une espèce inconnue, une cible
	 * que le catalogue ne porte plus, un produit retiré depuis que le lien a été copié) est ignoré,
	 * comme si le jeton n'avait pas été posé. « Utilisables en bio » est posé d'office pour une
	 * structure en bio ou en conversion, et se retire par `organic=0`. Sans structure (un visiteur de la
	 * communauté), rien n'est posé d'office.
	 */
	public static function getFilters(\structure\Structure $eStructure, array $input): array {

		$fqn = $input['plant'] ?? NULL;

		$ePlant = is_string($fqn) ?
			\reference\Plant::model()
				->select('id', 'fqn', 'name')
				->whereFqn($fqn)
				->whereStatus(\reference\Plant::ACTIVE)
				->get() :
			new \reference\Plant();

		$amm = $input['product'] ?? NULL;

		$ePhyto = is_string($amm) ?
			\reference\Phyto::model()
				->select(\reference\Phyto::getSelection())
				->whereAmm($amm)
				->whereStatus(\reference\Phyto::AUTHORIZED)
				->whereAmateur(FALSE)
				->get() :
			new \reference\Phyto();

		$target = $input['target'] ?? NULL;

		if(is_string($target) === FALSE or self::getTargetsByLabel($target) === []) {
			$target = NULL;
		}

		$function = $input['function'] ?? NULL;

		if(in_array($function, self::getFunctions(), TRUE) === FALSE) {
			$function = NULL;
		}

		$organic = $input['organic'] ?? NULL;

		return [
			'plant' => $ePlant,
			'target' => $target,
			'function' => $function,
			'product' => $ePhyto,
			'organic' => ($organic === NULL) ? ($eStructure->notEmpty() and \work\ToolLib::isOrganicOnly($eStructure)) : ($organic === '1'),
		];

	}

	/**
	 * Les produits que laissent les critères, rangés par substance (arbitrage Q2 B) : un groupe par nom
	 * international, du plus fourni au moins fourni, les produits par nom dans chacun. Un produit à
	 * deux substances paraît dans les deux groupes, et ne compte qu'une fois dans `count`.
	 *
	 * Chaque produit porte ses cultures E-Phy (piste C de pf-catalogue-usage, « Vos cultures d'abord »,
	 * validée le 29/09) : dans `crops`, une par culture qui couvre au moins une espèce
	 * active de la structure, ou l'espèce cherchée, avec son espèce de référence, ses cibles, ses
	 * doses par unité, son délai avant récolte et sa zone non traitée aquatique, chacun en plus bas et
	 * plus haut ; dans `cropsOther`, les noms des autres, avec leurs doses, leurs délais et leurs zones
	 * non traitées réunis. `zntWaterShared` porte la zone non traitée aquatique quand tous les usages
	 * retenus du produit fixent la même, NULL sinon. Quand une cible est posée, les
	 * cibles d'une culture sont les autres que la sienne. Et l'id du produit de la structure qui porte
	 * son AMM (`tool`, NULL sinon).
	 *
	 * La page compte des produits et non des lignes (`ToolboxSetting::CATALOG_PER_PAGE`) : les produits
	 * sont numérotés dans l'ordre où ils paraissent pour la première fois, et une page porte les
	 * groupes de ses produits. Un groupe coupé par la page reprend son intertitre en tête de la
	 * suivante, avec son compte entier (`count` de chaque groupe).
	 *
	 * `$withTools` à FALSE ne lit pas les produits de la structure : la communauté sert le catalogue sans
	 * renvoyer vers les fiches d'une ferme, et n'ouvre pas la table de son matériel pour cela.
	 */
	public static function getProducts(\structure\Structure $eStructure, array $filters, int $page = 0, bool $withTools = TRUE): array {

		// La cible posée ne borne pas la lecture : les autres cibles d'une culture retenue se lisent à
		// côté d'elle (« aussi contre bactériose »). Seuls les usages qu'elle retient font entrer un
		// produit et une culture dans la liste, et donnent leur dose et leur délai.
		$cPhytoUsage = self::applyUsages(['target' => NULL] + $filters)
			->select('product', 'crop', 'target', 'dose', 'doseUnit', 'harvestDelay', 'zntWater', 'plants')
			->getCollection();

		$targets = ($filters['target'] === NULL) ? NULL : self::getTargetsByLabel($filters['target']);
		$grown = self::getGrown($eStructure);

		$usages = [];
		$zntWaters = [];

		foreach($cPhytoUsage as $ePhytoUsage) {

			$product = $ePhytoUsage['product']['id'];
			$crop = \reference\PhytoUsageLib::getLabel($ePhytoUsage['crop']);

			$usages[$product][$crop] ??= [
				'plant' => \reference\PhytoUsageLib::getCropPlant($ePhytoUsage['crop']),
				// Tous les usages retenus couvrent l'espèce cherchée : elle vaut culture de la structure.
				'mine' => $filters['plant']->notEmpty(),
				'retained' => FALSE,
				'targets' => [],
				'doses' => [],
				'harvestDelays' => [],
				'zntWaters' => [],
			];

			$entry = &$usages[$product][$crop];

			if(array_intersect($ePhytoUsage['plants'], $grown) !== []) {
				$entry['mine'] = TRUE;
			}

			$retained = ($targets === NULL or in_array($ePhytoUsage['target'], $targets, TRUE));

			// Sans cible posée, la culture porte toutes ses cibles ; avec, seulement les autres.
			if($ePhytoUsage['target'] !== NULL and ($targets === NULL or $retained === FALSE)) {
				$entry['targets'][\reference\PhytoUsageLib::getLabel($ePhytoUsage['target'])] = TRUE;
			}

			if($retained) {

				$entry['retained'] = TRUE;

				if($ePhytoUsage['dose'] !== NULL and $ePhytoUsage['doseUnit'] !== NULL) {
					$entry['doses'][$ePhytoUsage['doseUnit']][] = $ePhytoUsage['dose'];
				}

				if($ePhytoUsage['harvestDelay'] !== NULL) {
					$entry['harvestDelays'][] = $ePhytoUsage['harvestDelay'];
				}

				if($ePhytoUsage['zntWater'] !== NULL) {
					$entry['zntWaters'][] = $ePhytoUsage['zntWater'];
				}

				// Un usage sans zone non traitée compte aussi : il empêche de la dire pour tout le produit.
				$zntWaters[$product][$ePhytoUsage['zntWater'] ?? ''] = TRUE;

			}

			unset($entry);

		}

		$usages = array_filter(array_map(fn($crops) => array_filter($crops, fn($crop) => $crop['retained']), $usages));

		if($usages === []) {
			return [
				'count' => 0,
				'pages' => 0,
				'groups' => [],
			];
		}

		$cPhyto = \reference\Phyto::model()
			->select('id', 'amm', 'name', 'organic', 'biocontrol', 'substances')
			->whereId('IN', array_keys($usages))
			->sort(['name' => SORT_ASC])
			->getCollection();

		$tools = ($withTools and $eStructure->notEmpty()) ? \work\ToolLib::getPhytoIdsByAmm($eStructure) : [];

		$groups = [];

		foreach($cPhyto as $ePhyto) {

			$crops = $usages[$ePhyto['id']];
			ksort($crops);

			$ePhyto['crops'] = [];
			$others = [];

			foreach($crops as $crop => $entry) {
				if($entry['mine']) {
					$ePhyto['crops'][] = [
						'name' => $crop,
						'plant' => $entry['plant'],
						'targets' => array_keys($entry['targets']),
						'doses' => self::getRanges($entry['doses']),
						'harvestDelays' => self::getRange($entry['harvestDelays']),
						'zntWaters' => self::getRange($entry['zntWaters']),
					];
				} else {
					$others[$crop] = $entry;
				}
			}

			$ePhyto['cropsOther'] = [
				'names' => array_keys($others),
				'doses' => self::getRanges(array_merge_recursive(...array_column($others, 'doses'))),
				'harvestDelays' => self::getRange(array_merge(...array_column($others, 'harvestDelays'))),
				'zntWaters' => self::getRange(array_merge(...array_column($others, 'zntWaters'))),
			];

			$shared = array_keys($zntWaters[$ePhyto['id']]);
			$ePhyto['zntWaterShared'] = (count($shared) === 1 and $shared[0] !== '') ? $shared[0] : NULL;

			$ePhyto['tool'] = $tools[$ePhyto['amm']] ?? NULL;

			// Un produit que le catalogue publie sans substance se range à part, en fin de liste.
			$substances = $ePhyto['substances'] ?: [['international' => '', 'name' => '']];

			foreach($substances as $substance) {
				$groups[$substance['international']] ??= [
					'name' => $substance['name'],
					'cPhyto' => new \Collection(),
				];
				$groups[$substance['international']]['cPhyto'][] = $ePhyto;
			}

		}

		uasort($groups, fn($a, $b) => (($a['name'] === '') <=> ($b['name'] === '')) ?: ($b['cPhyto']->count() <=> $a['cPhyto']->count()) ?: strcmp($a['name'], $b['name']));

		$ordered = [];

		foreach($groups as $group) {
			foreach($group['cPhyto'] as $ePhyto) {
				$ordered[$ePhyto['id']] = TRUE;
			}
		}

		$ids = array_flip(array_slice(array_keys($ordered), $page * ToolboxSetting::CATALOG_PER_PAGE, ToolboxSetting::CATALOG_PER_PAGE));

		$groupsPage = [];

		foreach($groups as $group) {

			$cPhytoPage = $group['cPhyto']->find(fn($ePhyto) => array_key_exists($ePhyto['id'], $ids));

			if($cPhytoPage->notEmpty()) {
				$groupsPage[] = [
					'name' => $group['name'],
					'count' => $group['cPhyto']->count(),
					'cPhyto' => $cPhytoPage,
				];
			}

		}

		return [
			'count' => $cPhyto->count(),
			'pages' => (int)ceil($cPhyto->count() / ToolboxSetting::CATALOG_PER_PAGE),
			'groups' => $groupsPage,
		];

	}

	/**
	 * Ce que la liste de `getProducts()` compte sans aucun critère : un produit n'y paraît que par ses usages.
	 */
	public static function countAuthorized(): int {

		return self::applyUsages([
			'plant' => new \reference\Plant(),
			'target' => NULL,
			'function' => NULL,
			'product' => new \reference\Phyto(),
			'organic' => FALSE,
		])->getValue(new \Sql('COUNT(DISTINCT product)', 'int'));

	}

	/**
	 * Les espèces actives de la structure, par leur id au référentiel partagé, celui que portent les
	 * usages (`reference\PhytoUsage.plants`). Sans structure, aucune.
	 */
	protected static function getGrown(\structure\Structure $eStructure): array {

		$grown = [];

		if($eStructure->empty()) {
			return $grown;
		}

		foreach(\plant\PlantLib::getByStructure($eStructure, properties: ['id', 'reference', 'structure']) as $ePlant) {
			$grown[] = $ePlant['reference']->notEmpty() ? $ePlant['reference']['id'] : $ePlant['id'];
		}

		return $grown;

	}

	// La plus basse et la plus haute de chaque unité.
	protected static function getRanges(array $valuesByUnit): array {
		return array_map(fn($values) => self::getRange($values), $valuesByUnit);
	}

	// La plus basse et la plus haute, ou rien quand aucun usage n'en donne.
	protected static function getRange(array $values): array {
		return ($values === []) ? [] : [min($values), max($values)];
	}

	/**
	 * Ce que propose la recherche, en quatre familles (arbitrage Q1 B, et les fonctions ajoutées sur le
	 * retour du 29/09, « permet de chercher par fongicide ») : les espèces du référentiel
	 * partagé, celles de la structure d'abord ; les cibles que portent les usages ; les fonctions ; les
	 * produits, par leur nom, un second nom ou une substance. Une entrée porte au moins un mot de la saisie,
	 * et celles qui les portent tous passent d'abord : « pucerons courgette » trouve l'espèce et la cible.
	 * L'espèce posée restreint les cibles et les produits à ceux de ses usages. Une famille rend au plus
	 * `$limit` entrées, et `partial` dit pour chacune qu'elle en a laissé d'autres, que la frappe trouvera.
	 */
	public static function getSuggestions(\structure\Structure $eStructure, array $filters, string $query, int $limit = 50): array {

		$words = array_values(array_filter(explode('-', toFqn($query)), fn($word) => $word !== ''));

		$partial = ['plant' => FALSE, 'target' => FALSE, 'product' => FALSE];

		$cPlant = new \Collection();

		if($filters['plant']->empty()) {

			$grown = self::getGrown($eStructure);

			$cPlant = \reference\Plant::model()
				->select('id', 'fqn', 'name')
				->whereStatus(\reference\Plant::ACTIVE)
				->getCollection()
				->find(fn($ePlant) => self::hasWord($ePlant['name'], $words))
				->sort(fn($a, $b) => (self::getWordRank($b['name'], $words) <=> self::getWordRank($a['name'], $words)) ?: (in_array($b['id'], $grown) <=> in_array($a['id'], $grown)) ?: strcmp(toFqn($a['name']), toFqn($b['name'])));

			if($cPlant->count() > $limit) {
				$cPlant = $cPlant->slice(0, $limit);
				$partial['plant'] = TRUE;
			}

		}

		$targets = [];

		if($filters['target'] === NULL) {

			$labels = [];

			foreach(self::applyUsages(['target' => NULL, 'product' => new \reference\Phyto()] + $filters)->select('target')->whereTarget('!=', NULL)->group('target')->getColumn('target') as $target) {
				$labels[\reference\PhytoUsageLib::getLabel($target)] = TRUE;
			}

			$targets = array_filter(array_keys($labels), fn($target) => self::hasWord($target, $words));

			usort($targets, fn($a, $b) => (self::getWordRank($b, $words) <=> self::getWordRank($a, $words)) ?: strcmp(toFqn($a), toFqn($b)));

			$partial['target'] = (count($targets) > $limit);
			$targets = array_slice($targets, 0, $limit);

		}

		$functions = [];

		if($filters['function'] === NULL) {
			$functions = array_values(array_filter(self::getFunctions(), fn($function) => self::hasWord($function, $words)));

			usort($functions, fn($a, $b) => self::getWordRank($b, $words) <=> self::getWordRank($a, $words));
		}

		$cPhyto = new \Collection();

		// Un mot d'un caractère trouverait presque tout le catalogue. Les mots gardent leurs accents, que
		// les substances comparent en binaire.
		$productWords = array_values(array_filter(preg_split('/\s+/u', trim($query)), fn($word) => mb_strlen($word) >= 2));

		if($filters['product']->empty() and $productWords !== []) {

			// Les usages de l'espèce sans les conditions sur leurs produits, que la requête citante pose déjà :
			// les reprendre imbriquerait une seconde citation sous le même préfixe d'alias.
			$read = fn() => self::applyProducts($filters)
				->select('id', 'amm', 'name')
				->whereId('IN', fn() => new \reference\PhytoUsageModel()->select('product')->where(self::getPlantCondition($filters['plant']))->getSql(), if: $filters['plant']->notEmpty())
				->sort(['name' => SORT_ASC]);

			// Les produits qui portent tous les mots d'abord, puis ceux qui en portent un, jusqu'à la coupe :
			// un mot court et courant (« de », « bio ») ne remplit pas la liste devant le produit cherché.
			$mPhyto = $read();

			foreach($productWords as $word) {
				$mPhyto->or(...self::getProductConditions($word));
			}

			$cPhyto = $mPhyto->getCollection(0, $limit + 1);

			if(count($productWords) > 1 and $cPhyto->count() <= $limit) {

				$cPhyto->mergeCollection(
					$read()
						->whereId('NOT IN', $cPhyto->getIds(), if: $cPhyto->notEmpty())
						->or(...array_merge(...array_map(self::getProductConditions(...), $productWords)))
						->getCollection(0, $limit + 1 - $cPhyto->count())
				);

			}

			// Le produit de plus, lu pour savoir s'il en reste.
			if($cPhyto->count() > $limit) {
				$cPhyto = $cPhyto->slice(0, $limit);
				$partial['product'] = TRUE;
			}

		}

		return [
			'cPlant' => $cPlant,
			'targets' => $targets,
			'functions' => $functions,
			'cPhyto' => $cPhyto,
			'partial' => $partial,
		];

	}

	/**
	 * Une entrée porte au moins un mot de la saisie ; une saisie vide les retient toutes.
	 */
	private static function hasWord(string $label, array $words): bool {

		$fqn = toFqn($label);

		return ($words === [] or array_any($words, fn($word) => str_contains($fqn, $word)));

	}

	/**
	 * Le rang d'une entrée dans sa famille, à comparer par `<=>` : celle qui porte tous les mots de la
	 * saisie d'abord, puis celle qui commence par l'un d'eux, « Courge » avant « Céleri à couper » pour « cou ».
	 */
	private static function getWordRank(string $label, array $words): array {

		$fqn = toFqn($label);

		return [
			array_all($words, fn($word) => str_contains($fqn, $word)),
			array_any($words, fn($word) => str_starts_with($fqn, $word)),
		];

	}

	/**
	 * Les conditions qui trouvent un produit par un mot de la saisie, à réunir par `or()` : son nom, un
	 * second nom, le début de son AMM (`PhytoLib::getNameConditions()`) ou une de ses substances.
	 *
	 * Une substance se trouve par le début d'un mot de son nom français ou international : « cuivre »
	 * trouve « hydroxyde de cuivre », « ch » ne trouve pas toutes les souches de Bacillus. La
	 * désignation de la souche n'est pas le nom, et « sou » trouverait toutes les souches
	 * (« Ampelomyces quisqualis souche AQ10 ») : elle est coupée avant la comparaison, qu'elle
	 * s'écrive « souche », « SOUCHE: » ou « strain » dans le nom international. Les colonnes de
	 * JSON_TABLE sont binaires, d'où LOWER() avant la coupe.
	 */
	protected static function getProductConditions(string $word): array {

		$escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower($word));
		$model = \reference\Phyto::model();

		$starts = [];

		foreach(['substance.name', 'substance.international'] as $column) {
			$name = 'SUBSTRING_INDEX(SUBSTRING_INDEX(LOWER('.$column.'), " souche", 1), " strain", 1)';
			$starts[] = $name.' LIKE '.$model->format($escaped.'%');
			$starts[] = $name.' LIKE '.$model->format('% '.$escaped.'%');
		}

		$conditions = \reference\PhytoLib::getNameConditions($word);
		$conditions[] = fn() => $this->where('EXISTS (SELECT 1 FROM JSON_TABLE(m1.substances, "$[*]" COLUMNS(name VARCHAR(255) PATH "$.name", international VARCHAR(255) PATH "$.international")) substance WHERE '.implode(' OR ', $starts).')');

		return $conditions;

	}

	/**
	 * Le produit d'une fiche ouverte depuis la liste, avec ses usages sur les espèces de la structure
	 * et sur l'espèce cherchée, que la structure ne cultive pas toujours. Une espèce que la structure
	 * cultive déjà n'est pas reprise, sans quoi la fiche la nommerait deux fois. Les usages qui couvrent
	 * l'espèce cherchée viennent en tête (`cPhytoUsage`), les autres cultures de la structure ensuite
	 * (`cPhytoUsageOther`).
	 *
	 * Un produit de la gamme amateur n'a pas de fiche, comme une AMM inconnue : la recherche l'écarte
	 * (`applyProducts()`), un lien copié ne le fait pas revenir. Un produit retiré en a une, puisqu'un
	 * lien copié avant son retrait doit dire qu'il l'est, avec les cultures de tous ses usages
	 * (`crops`), ceux dont le stock reste utilisable.
	 */
	public static function getProduct(\structure\Structure $eStructure, string $amm, \reference\Plant $ePlant): \reference\Phyto {

		$ePhyto = \reference\PhytoLib::getByAmm($amm);

		if($ePhyto->empty() or $ePhyto['amateur']) {
			return new \reference\Phyto();
		}

		$cPlant = $eStructure->empty() ? new \Collection() : \plant\PlantLib::getByStructure($eStructure);

		$grown = fn(\plant\Plant $ePlantGrown) => ($ePlantGrown['reference']->notEmpty() ? $ePlantGrown['reference']['id'] : $ePlantGrown['id']) === $ePlant['id'];

		if($ePlant->notEmpty() and $cPlant->find($grown)->empty()) {
			$cPlant[] = $ePlant;
		}

		$cPhytoUsage = \reference\PhytoUsageLib::getByProductForPlants($ePhyto, $cPlant);

		$searched = fn(\reference\PhytoUsage $ePhytoUsage) => ($ePlant->empty() or in_array($ePlant['id'], $ePhytoUsage['plants'], TRUE));

		$ePhyto['cPhytoUsage'] = $cPhytoUsage->find($searched);
		$ePhyto['cPhytoUsageOther'] = $cPhytoUsage->find(fn($ePhytoUsage) => $searched($ePhytoUsage) === FALSE);

		$ePhyto['zntShared'] = self::getShared($cPhytoUsage, ['zntWater', 'zntArthropods', 'zntPlants']);
		$ePhyto['applicationsShared'] = self::getShared($cPhytoUsage, ['applicationMax', 'applicationInterval']);

		$ePhyto['crops'] = ($ePhyto['status'] === \reference\Phyto::WITHDRAWN) ? \reference\PhytoUsageLib::getCrops($ePhyto) : [];
		// L'échéance passée se dit au passé : le catalogue n'est rechargé qu'une fois par semaine.
		$ePhyto['usable'] = ($ePhyto['usableUntil'] !== NULL and $ePhyto['usableUntil'] >= \Clock::date());
		// Un usage qu'E-Phy ne rattache à aucune espèce (« Blé » sans espèce) peut couvrir l'espèce
		// cherchée : la fiche d'un retiré ne dit « pas sur » que si tous ses usages sont rattachés.
		$ePhyto['plantExcluded'] = (
			$ePhyto['crops'] !== [] and
			$ePlant->notEmpty() and
			$ePhyto['cPhytoUsage']->empty() and
			\reference\PhytoUsage::model()
				->whereProduct($ePhyto)
				->where(new \Sql('JSON_LENGTH(plants) = 0'))
				->exists() === FALSE
		);

		return $ePhyto;

	}

	/**
	 * Un usage dont les valeurs de `$properties` (les zones non traitées, les applications) sont celles
	 * de tous les usages de la fiche, que la fiche dit une fois en tête ; vide dès qu'un usage en fixe
	 * d'autres ou qu'aucun n'en fixe.
	 */
	public static function getShared(\Collection $cPhytoUsage, array $properties): \reference\PhytoUsage {

		$values = [];

		foreach($cPhytoUsage as $ePhytoUsage) {
			$values[json_encode(array_map(fn($property) => $ePhytoUsage[$property], $properties))] = $ePhytoUsage;
		}

		if(count($values) !== 1) {
			return new \reference\PhytoUsage();
		}

		$ePhytoUsage = array_first($values);

		foreach($properties as $property) {
			if($ePhytoUsage[$property] !== NULL) {
				return $ePhytoUsage;
			}
		}

		return new \reference\PhytoUsage();

	}

	/**
	 * Les fonctions des produits où chercher, telles que le catalogue les écrit (« Fongicide »,
	 * « Insecticide »). Un produit en porte parfois plusieurs dans la même colonne, séparées par une
	 * virgule (« Insecticide, Acaricide ») : chacune compte à part. Une quarantaine de valeurs
	 * distinctes, d'où la lecture groupée plutôt que produit par produit.
	 */
	public static function getFunctions(): array {

		$functions = [];

		foreach(self::applyProducts(['organic' => FALSE, 'function' => NULL])->select('functions')->whereFunctions('!=', NULL)->group('functions')->getColumn('functions') as $value) {
			foreach(explode(', ', $value) as $function) {
				if($function !== '') {
					$functions[$function] = TRUE;
				}
			}
		}

		$functions = array_keys($functions);
		usort($functions, fn($a, $b) => strcmp(toFqn($a), toFqn($b)));

		return $functions;

	}

	protected static function getPlantCondition(\reference\Plant $ePlant): string {
		return (int)$ePlant['id'].' MEMBER OF(plants)';
	}

	/**
	 * Les intitulés E-Phy d'une cible telle qu'elle se lit : `getLabel()` réunit « Oïdium(s) » et
	 * « Oïdium (1) », que le catalogue sépare.
	 */
	protected static function getTargetsByLabel(string $label): array {

		$targets = \reference\PhytoUsage::model()
			->select('target')
			->whereTarget('!=', NULL)
			->group('target')
			->getColumn('target');

		return array_values(array_filter($targets, fn($target) => \reference\PhytoUsageLib::getLabel($target) === $label));

	}

	/**
	 * Les produits où chercher : autorisés, hors gamme amateur, utilisables en bio si le filtre est
	 * posé, et qui portent la fonction choisie parmi celles de leur colonne. Une requête neuve et non le
	 * modèle partagé, qu'elle sert à citer depuis celle des usages.
	 */
	protected static function applyProducts(array $filters): \reference\PhytoModel {

		$mPhyto = new \reference\PhytoModel();

		return $mPhyto
			->whereStatus(\reference\Phyto::AUTHORIZED)
			->whereAmateur(FALSE)
			->whereOrganic(TRUE, if: $filters['organic'])
			->where(fn() => 'CONCAT(", ", functions, ", ") LIKE '.$mPhyto->format('%, '.$filters['function'].', %'), if: $filters['function'] !== NULL);

	}

	/**
	 * Les usages que retiennent les critères, sur les produits où chercher. Une espèce est couverte par
	 * un usage dont la culture la désigne (`reference\PhytoUsage.plants`, rempli à l'import), y compris
	 * « Traitements généraux », qui les désigne toutes.
	 */
	protected static function applyUsages(array $filters): \reference\PhytoUsageModel {

		return new \reference\PhytoUsageModel()
			->whereProduct('IN', self::applyProducts($filters)->select('id')->getSql())
			->whereProduct($filters['product'], if: $filters['product']->notEmpty())
			->where(fn() => self::getPlantCondition($filters['plant']), if: $filters['plant']->notEmpty())
			->whereTarget('IN', fn() => self::getTargetsByLabel($filters['target']), if: $filters['target'] !== NULL);

	}

}
?>
