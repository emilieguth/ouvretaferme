<?php
namespace town;

/**
 * Ce que la scène du bourg lit de la comptabilité d'un exercice, en une seule charge.
 *
 * `version` (`TownSetting::PAYLOAD_VERSION`) ne monte que sur un retrait ou un changement de sens,
 * jamais sur une clé ajoutée : chaque lot du bourg y ajoute la sienne.
 *
 * Les séries mensuelles suivent les mois de l'exercice tels que les compte le tableau de bord
 * (`AnalysisLib::getPeriods()`), pour que le bourg et l'onglet Trésorerie montrent les mêmes
 * soldes mois par mois.
 */
class TownLib {

	/**
	 * Ce que la Synthèse de l'exercice montre du bourg, et ce que l'action `scene` accepte d'en servir.
	 *
	 * La Synthèse se charge sans la porte de l'abonnement (`summary: TRUE`) : l'offre se lit donc ici. La comptabilité
	 * aussi, parce que la réponse vaut pour toute structure, quel que soit l'appelant. `$isOpened` dit qui demande, l'action
	 * `scene`, qui sert la scène, ou la Synthèse, qui n'en montre que l'aperçu. `NULL` quand rien ne se montre, y compris
	 * sur un exercice sans écriture, dont la scène n'aurait rien à bâtir.
	 *
	 * `$operations` compte les écritures de l'exercice : la Synthèse les a déjà comptées pour ses propres écrans, et
	 * l'appelant le passe pour qu'une page ne paie pas deux fois la même requête.
	 */
	public static function getEntry(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, int $operations, bool $isOpened): ?string {

		if(
			$eStructure->acceptSoftware(\structure\Structure::SOFTWARE_MANAGEMENT) === FALSE or
			$eStructure->usesAccounting() === FALSE or
			$eFinancialYear->empty()
		) {
			return NULL;
		}

		if($eFinancialYear->acceptSceneTeaser()) {
			return TownSetting::ENTRY_TEASER;
		}

		if(
			$eFinancialYear->acceptScene() === FALSE or
			$operations === 0
		) {
			return NULL;
		}

		return $isOpened ? TownSetting::ENTRY_SCENE : TownSetting::ENTRY_PREVIEW;

	}

	/**
	 * L'exercice que le bourg ouvre quand personne n'en a demandé un : celui que la structure regarde s'il a son bourg, sinon
	 * le dernier qui en a un. Un exercice clos sans écriture n'a rien à bâtir et s'écarte. `$cFinancialYear` vient de
	 * `FinancialYearLib::getAll()`, du plus récent au plus ancien. Vide quand aucun exercice n'a de bourg : la page rend
	 * alors l'exercice regardé, son annonce s'il est ouvert, sa page vide s'il est clos sans écriture.
	 *
	 * Les onglets des analyses l'appellent à chaque page : une structure dont aucun exercice n'a son bourg ne paie pas le
	 * compte des écritures.
	 */
	public static function getSceneFinancialYear(\structure\Structure $eStructure, \Collection $cFinancialYear, \financialYear\FinancialYear $eFinancialYear): \financialYear\FinancialYear {

		$cFinancialYearScene = $cFinancialYear->find(fn(\financialYear\FinancialYear $e) => $e->assertScene());

		if($cFinancialYearScene->empty()) {
			return new \financialYear\FinancialYear();
		}

		$operations = \journal\OperationLib::countByFinancialYears($cFinancialYearScene);

		if($eFinancialYear->notEmpty() and $cFinancialYearScene->offsetExists($eFinancialYear['id']) and array_key_exists($eFinancialYear['id'], $operations)) {
			return $cFinancialYearScene[$eFinancialYear['id']];
		}

		foreach($cFinancialYearScene as $eFinancialYearScene) {

			if(array_key_exists($eFinancialYearScene['id'], $operations)) {
				return $eFinancialYearScene;
			}

		}

		return new \financialYear\FinancialYear();

	}

	/**
	 * La charge de la scène, ce qu'elle cuit et la structure dont le nom est écrit sur l'enseigne, pour la page du bourg, l'action
	 * `scene` et la Synthèse. Les quatre droits n'ont pas de valeur par défaut : chaque appelant les lit sur la structure
	 * (`getPayload()`). `cUnit` porte les unités des piles de l'étalage, que la page met en mots (`getSalesUnits()`).
	 */
	public static function getScene(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, bool $withAssets, bool $withSales, bool $withPlan, bool $withAvatars): array {

		$payload = self::getPayload($eStructure, $eFinancialYear, withAssets: $withAssets, withSales: $withSales, withPlan: $withPlan, withAvatars: $withAvatars);

		return [
			'eStructure' => $eStructure,
			'payload' => $payload,
			'cUnit' => self::getSalesUnits($eStructure, $payload),
			// La paire du bourg porte ses lieux et le champ dessiné, la paire commune ses véhicules, dont le camion et le
			// tracteur sont à tout lecteur. Le catalogue des espèces plante l'étalage et le champ, réel ou dessiné, que tout
			// lecteur voit
			'bake' => ['pairs' => ['town' => \scene\BakeLib::getPair('town'), 'scene' => \scene\BakeLib::getPair('scene')]] + \scene\BakeLib::getCatalogAndVersions()
		];

	}

	/**
	 * `$withAssets` ajoute les fiches d'immobilisation achetées dans l'exercice. Le bourg s'ouvre à qui analyse la
	 * comptabilité, le registre des immobilisations à qui l'observe : l'appelant ne le pose à vrai que pour le second
	 * droit, et la clé `assets` manque à la charge de tout autre lecteur.
	 *
	 * `$withSales` ajoute les ventes livrées de l'étalage, que l'appelant ne pose à vrai que pour qui analyse la
	 * commercialisation. La clé `sales` manque aussi à un exercice sans vente livrée : la scène n'a alors pas d'étalage.
	 *
	 * `$withPlan` ajoute le plan 3D de chaque saison des mois montrés (`getPlans()`), que l'appelant ne pose à vrai que
	 * pour qui a le droit de la production. La clé `plan` manque aussi quand aucune de ces saisons n'a de parcelle
	 * tracée : la scène pose alors le champ dessiné de sa paire, et les salaires à son entrée.
	 *
	 * Avec le plan part `team`, l'équipe attablée aux salaires (`getPlanTeam()`). `$withAvatars` y met les avatars, que
	 * l'appelant ne pose à vrai que pour qui voit les autres au planning, la règle du plan 3D (`\map\SceneLib::getForPlan()`) :
	 * tout autre lecteur reçoit autant de corps anonymes.
	 */
	public static function getPayload(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, bool $withAssets = FALSE, bool $withSales = FALSE, bool $withPlan = FALSE, bool $withAvatars = FALSE): array {

		$months = \overview\AnalysisLib::getPeriods($eFinancialYear);
		$labels = self::getPlanLabels($eStructure, $eFinancialYear, \account\AccountLib::getLabels($eStructure, $eFinancialYear));
		$balances = self::getBalances($eFinancialYear, $months);

		$payload = [
			'version' => TownSetting::PAYLOAD_VERSION,
			'structure' => $eStructure['id'],
			'financialYear' => [
				'id' => $eFinancialYear['id'],
				'start' => $eFinancialYear['startDate'],
				'end' => $eFinancialYear['endDate'],
				'months' => $months,
				'last' => self::getLastDate($eFinancialYear, $months),
			],
			'treasury' => self::getTreasury($eFinancialYear, $months, $labels),
			'places' => self::getPlaces($eFinancialYear, $months, $labels, $balances),
			'result' => self::getResult($eFinancialYear, $months, $labels),
			'balances' => $balances,
		];

		// Un exercice ouvert n'a rien clos : ni son dernier jour ni sa clôture ne partent dans la page, où une clé
		// envoyée puis masquée resterait lisible
		if($eFinancialYear->isClosed()) {
			$payload['result']['lastDay'] = self::getLastDay($eFinancialYear, $labels);
			$payload['result']['remunerations'] = self::getRemunerations($eFinancialYear, $labels);
			$payload['result']['staff'] = self::getStaffEntries($eFinancialYear, $labels);
			$payload['closing'] = ['date' => $eFinancialYear['endDate']];
		}

		if($withAssets) {
			$payload['assets'] = self::getAssets($eFinancialYear, $months, $labels);
		}

		if($withSales) {

			$sales = self::getSales($eStructure, $eFinancialYear, $months);

			if($sales !== []) {
				$payload['sales'] = $sales;
			}

		}

		if($withPlan) {

			$plans = self::getPlans($eStructure, $months, $withAvatars);

			if($plans !== []) {

				$payload['team'] = self::getPlanTeam($plans);

				// Les présences de chaque jour ne servent qu'à compter l'équipe : elles ne partent pas, ni ce que la saison de
				// l'équipe sait de ses membres au-delà de ceux qui s'attablent
				$payload['plan'] = array_map(fn(array $plan) => ['crew' => [], 'team' => []] + $plan, $plans);

			}

		}

		return $payload;

	}

	/**
	 * Les années civiles des mois montrés, de une à trois : un exercice dure au plus 24 mois, et la saison d'un plan est
	 * une année civile.
	 *
	 * @param list<string> $months les mois de l'exercice, `AAAA-MM`
	 * @return list<int>
	 */
	public static function getSeasons(array $months): array {
		return array_values(array_unique(array_map(fn(string $month) => (int)mb_substr($month, 0, 4), $months)));
	}

	/**
	 * Le plan 3D de chaque saison des mois montrés, tel que la page du plan le lit (`\map\SceneLib::getByStructure()`), sans
	 * son décor ni l'équipe du planning. Le bourg range le champ en étagères, comme la maquette, et le décor, qui n'y a pas
	 * de colonne, n'y part pas (décidé le 2026-10-29). Au champ du bourg, ce sont les pousseurs de brouette qui travaillent
	 * (décidé le 2026-10-28). Une saison sans parcelle tracée n'a pas de centre, donc rien à poser : elle n'y est pas.
	 *
	 * L'équipe du planning ne se lit que pour la saison de l'équipe (`getTeamSeason()`), avec ses avatars si
	 * `$withAvatars` : son `crew` et son `team` sont au format de `\map\SceneLib::getByStructure()`, vides pour les autres
	 * saisons, et `getPlanTeam()` en tire la table des salaires.
	 *
	 * @return list<array>
	 */
	public static function getPlans(\structure\Structure $eStructure, array $months, bool $withAvatars = FALSE): array {

		$eStructure->expects(['id', 'name']);

		$plans = [];
		$seasonTeam = self::getTeamSeason($months);

		foreach(self::getSeasons($months) as $season) {

			$plan = \map\SceneLib::getByStructure($eStructure, $season, crew: ($season === $seasonTeam), avatars: ($season === $seasonTeam and $withAvatars));

			if($plan['center'] !== NULL) {
				$plan['decor'] = [];
				$plan['objects'] = [];
				$plans[] = $plan;
			}

		}

		return $plans;

	}

	/**
	 * La saison dont l'équipe s'attable aux salaires, celle qui porte le plus de mois de l'exercice, la plus récente à
	 * égalité : un exercice d'octobre à septembre prend l'équipe de sa seconde année, un exercice de juillet à juin celle
	 * de la seconde aussi, la plus proche de sa clôture (décidé le 2026-10-29).
	 *
	 * @param list<string> $months les mois de l'exercice, `AAAA-MM`
	 */
	public static function getTeamSeason(array $months): int {

		$counts = array_count_values(array_map(fn(string $month) => (int)mb_substr($month, 0, 4), $months));
		$peak = max($counts);

		return max(array_keys($counts, $peak, TRUE));

	}

	/**
	 * L'équipe attablée aux salaires, de `$plans` (`getPlans()`) : autant de places que l'équipe du planning a compté de
	 * présents au plus fort de la saison, jusqu'à `TownSetting::TEAM_MAX`. Avec ses avatars, ce sont les premiers rangs de
	 * son `team`, les avatars d'abord (`\map\SceneLib::getByStructure()`), au format de ses entrées ; sans eux, autant de
	 * `NULL`, des corps anonymes. Sans présence, la table reste vide : un convive inventé dirait une équipe qui n'existe pas.
	 *
	 * @return list<array|null>
	 */
	public static function getPlanTeam(array $plans): array {

		$peak = 0;
		$team = [];

		foreach($plans as $plan) {

			foreach($plan['crew'] as [, $count]) {
				$peak = max($peak, $count);
			}

			$team = array_merge($team, $plan['team']);

		}

		$places = min($peak, TownSetting::TEAM_MAX);

		return ($team === []) ? array_fill(0, $places, NULL) : array_slice($team, 0, $places);

	}

	/**
	 * Les ventes livrées entre le début de l'exercice et le dernier jour montré, hors taxes et datées de leur livraison,
	 * en deux jeux : par espèce et par produit. Ce n'est pas la comptabilité, dont le lieu « Les ventes » suit les
	 * règlements : une vente livrée et non réglée est ici, pas là.
	 *
	 * Les règles sont celles de l'analyse des ventes (`\selling\AnalyzeLib::filterItemStats()`), sans ses trois préférences
	 * de lecteur : deux membres de la même structure reçoivent le même étalage. Les profils sont ceux par défaut, aucun
	 * type de client n'est écarté, et la vue des paniers composés est fixée par jeu. Par espèce, les ingrédients d'un
	 * panier comptent et le panier non, sans quoi ses légumes n'auraient pas d'espèce. Par produit, le panier compte et
	 * ses ingrédients non, c'est lui que le client achète. Les deux jeux n'ont donc pas le même total.
	 *
	 * Un produit se compte à son produit principal, comme dans l'analyse : deux variantes font une pile. Sa ligne porte le
	 * hash de sa vignette, dont `TownUi::getTexts()` fait l'adresse de la photo posée sur sa pile.
	 *
	 * La quantité d'une ligne se somme comme dans l'analyse, unité par unité : une espèce vendue au kilo et à la botte n'a
	 * pas de quantité (`getSalesSet()`).
	 *
	 * La lecture se borne par les dates de l'exercice et non par l'année civile de `AnalyzeLib::getMonthlyPlants()`, sur
	 * l'index `["structure", "deliveredAt"]`, et passe par un modèle neuf : `AnalyzeLib` charge le singleton de conditions
	 * d'un appel à l'autre. Les deux jeux lisent les mêmes lignes, qu'une seule requête parcourt : chaque ligne de
	 * l'intervalle se relit dans la table, et c'est cette relecture qui coûte, pas le regroupement.
	 *
	 * @return array{plants: array, products: array}|array{} vide sans
	 * aucune ligne livrée ; chaque jeu au format de `getSalesSet()`
	 */
	public static function getSales(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $months): array {

		$period = new \Sql(\selling\Item::model()->format($eFinancialYear['startDate']).' AND '.\selling\Item::model()->format(self::getLastDate($eFinancialYear, $months)));
		$positions = array_flip($months);

		$mItem = new \selling\ItemModel();
		\selling\AnalyzeLib::filterItemStats($eStructure, join: TRUE, mItem: $mItem, defaultProfiles: TRUE);

		// Le chiffre d'affaires se somme en dix-millièmes entiers, la précision de `netPriceExcludingVat`, et ne s'arrondit au
		// centime qu'une fois regroupé par clé, mois et unité, comme le `ROUND(SUM())` de l'analyse : un groupe de la requête
		// est plus fin qu'une ligne de l'étalage, et des centimes arrondis groupe par groupe ne font pas le même total
		$cItem = $mItem
			->select([
				'month' => new \Sql('DATE_FORMAT(m1.deliveredAt, "%Y-%m")'),
				'product',
				'productVariantOf',
				'unit',
				'forPlant' => new \Sql('m1.composition IS NULL', 'bool'),
				'forProduct' => new \Sql('m1.ingredientOf IS NULL', 'bool'),
				'turnover' => new \Sql('CAST(SUM('.\selling\AnalyzeLib::getNetTurnoverString().' * 10000) AS SIGNED)', 'int'),
				'quantity' => new \Sql('SUM(IF(m1.packaging IS NULL, 1, m1.packaging) * m1.number)', 'float'),
			])
			->where('m1.deliveredAt', 'BETWEEN', $period)
			->where('m1.composition IS NULL OR m1.ingredientOf IS NULL')
			->group(new \Sql('m1.product, m1.productVariantOf, m1.composition IS NULL, m1.ingredientOf IS NULL, month, m1.unit'))
			->getCollection();

		if($cItem->empty()) {
			return [];
		}

		$productIds = [];

		foreach($cItem as $eItem) {

			foreach(['product', 'productVariantOf'] as $property) {
				if($eItem[$property]->notEmpty()) {
					$productIds[$eItem[$property]['id']] = $eItem[$property]['id'];
				}
			}

		}

		// Le produit se borne par la structure : une ligne dont le produit manque, ou n'est pas celui de la structure, se
		// compte quand même, sans espèce ou sans produit
		$cProduct = ($productIds === []) ? new \Collection() : \product\Product::model()
			->select(['id', 'name', 'plant', 'vignette'])
			->whereId('IN', $productIds)
			->whereStructure($eStructure)
			->getCollection(index: 'id');

		// Par clé, mois puis unité, et sous l'unité 0 une vente sans unité. La clé 0 reçoit, par espèce, la ligne sans produit,
		// celle d'un produit d'une autre structure et celle d'un produit sans espèce ; par produit, les deux premières seulement
		$turnoversPlant = [];
		$turnoversProduct = [];
		$quantitiesPlant = [];
		$quantitiesProduct = [];
		$products = [];
		$plantIds = [];

		$plantOf = fn(\product\Product $eProduct) => ($cProduct->offsetExists($eProduct['id']) and $cProduct[$eProduct['id']]['plant']->notEmpty()) ? $cProduct[$eProduct['id']]['plant']['id'] : 0;

		foreach($cItem as $eItem) {

			$unitId = $eItem['unit']->empty() ? 0 : $eItem['unit']['id'];

			if($eItem['forPlant']) {

				$plantId = $eItem['product']->empty() ? 0 : $plantOf($eItem['product']);

				$turnoversPlant[$plantId][$eItem['month']][$unitId] ??= 0;
				$turnoversPlant[$plantId][$eItem['month']][$unitId] += $eItem['turnover'];

				$quantitiesPlant[$plantId][$unitId] ??= 0.0;
				$quantitiesPlant[$plantId][$unitId] += $eItem['quantity'];

				$plantIds[$plantId] = $plantId;

			}

			if($eItem['forProduct']) {

				$productId = ($eItem['productVariantOf']->notEmpty() and $cProduct->offsetExists($eItem['productVariantOf']['id'])) ? $eItem['productVariantOf']['id'] : 0;

				$turnoversProduct[$productId][$eItem['month']][$unitId] ??= 0;
				$turnoversProduct[$productId][$eItem['month']][$unitId] += $eItem['turnover'];

				$quantitiesProduct[$productId][$unitId] ??= 0.0;
				$quantitiesProduct[$productId][$unitId] += $eItem['quantity'];

				if($productId !== 0) {

					$plantId = $plantOf($eItem['productVariantOf']);

					$products[$productId] = ['name' => $cProduct[$productId]['name'], 'plant' => $plantId, 'vignette' => $cProduct[$productId]['vignette']];
					$plantIds[$plantId] = $plantId;

				}

			}

		}

		$seriesPlant = self::getSalesSeries($turnoversPlant, $positions);
		$seriesProduct = self::getSalesSeries($turnoversProduct, $positions);

		unset($plantIds[0]);

		$cPlant = self::getSalesPlants($eStructure, $plantIds);

		// Une espèce que la structure ne rend pas rejoint les ventes sans espèce avant le classement : écartée après lui,
		// elle laisserait une pile vide parmi les dix
		$plants = [];

		foreach(array_keys($seriesPlant) as $plantId) {

			if($plantId === 0) {
				continue;
			}

			if($cPlant->offsetExists($plantId)) {
				$plants[$plantId] = ['name' => $cPlant[$plantId]['name'], 'fqn' => $cPlant[$plantId]['fqn'], 'color' => $cPlant[$plantId]['color']];
				continue;
			}

			$seriesPlant[0] ??= array_fill(0, count($months), 0.0);

			foreach($seriesPlant[$plantId] as $position => $turnover) {
				$seriesPlant[0][$position] += $turnover;
			}

			unset($seriesPlant[$plantId], $quantitiesPlant[$plantId]);

		}

		foreach($products as $productId => $product) {
			$ePlant = $cPlant->offsetExists($product['plant']) ? $cPlant[$product['plant']] : new \plant\Plant();
			$products[$productId] = ['name' => $product['name'], 'fqn' => $ePlant->empty() ? NULL : $ePlant['fqn'], 'color' => $ePlant->empty() ? NULL : $ePlant['color'], 'vignette' => $product['vignette']];
		}

		return [
			'plants' => self::getSalesSet($seriesPlant, $quantitiesPlant, $plants, count($months)),
			'products' => self::getSalesSet($seriesProduct, $quantitiesProduct, $products, count($months)),
		];

	}

	/**
	 * Le montant de chaque mois, par clé, depuis les dix-millièmes regroupés par clé, mois et unité. Chaque groupe s'arrondit
	 * au centime avant de s'ajouter à son mois, au même grain que le `ROUND(SUM())` de l'analyse des ventes.
	 *
	 * @param array<int, array<string, array<int, int>>> $turnovers
	 * @param array<string, int> $positions le rang de chaque mois
	 * @return array<int, list<float>>
	 */
	private static function getSalesSeries(array $turnovers, array $positions): array {

		$series = [];

		foreach($turnovers as $id => $turnoversByMonth) {

			$series[$id] = array_fill(0, count($positions), 0.0);

			foreach($turnoversByMonth as $month => $turnoversByUnit) {
				foreach($turnoversByUnit as $turnover) {
					$series[$id][$positions[$month]] += round($turnover / 10000, 2);
				}
			}

		}

		return $series;

	}

	/**
	 * Les unités des lignes de l'étalage qui en ont une seule, que la page met en mots. Une unité est commune à toutes les
	 * structures ou propre à l'une : elle ne se lit que parmi celles de la structure ou communes, comme ses espèces
	 * (`getSalesPlants()`), et le nom d'une unité d'une autre structure ne part pas d'ici. La clé `sales` manque à qui n'a
	 * pas le droit des ventes, comme à un exercice sans vente livrée (`getPayload()`).
	 */
	private static function getSalesUnits(\structure\Structure $eStructure, array $payload): \Collection {

		if(array_key_exists('sales', $payload) === FALSE) {
			return new \Collection();
		}

		$unitIds = [];

		foreach(['plants', 'products'] as $set) {
			foreach($payload['sales'][$set]['top'] as $line) {

				if($line['unit'] !== NULL) {
					$unitIds[$line['unit']] = $line['unit'];
				}

			}
		}

		if($unitIds === []) {
			return new \Collection();
		}

		return \product\Unit::model()
			->select(\product\Unit::getSelection())
			->whereId('IN', $unitIds)
			->or(
				fn() => $this->whereStructure(NULL),
				fn() => $this->whereStructure($eStructure),
			)
			->getCollection(index: 'id');

	}

	/**
	 * Le nom, le fqn et la couleur des espèces citées par les ventes, bornés par la structure : un produit peut porter l'espèce
	 * d'une autre structure dont son auteur est membre (`Product::properties()`), et son nom ne part pas d'ici.
	 *
	 * `PlantLib::getByStructure()` ne rendrait que les espèces actives, et une espèce désactivée depuis a pu vendre
	 * dans l'exercice.
	 */
	private static function getSalesPlants(\structure\Structure $eStructure, array $plantIds): \Collection {

		if($plantIds === []) {
			return new \Collection();
		}

		return \plant\Plant::model()
			->select(['id', 'name', 'fqn', 'color'])
			->whereId('IN', $plantIds)
			->whereStructure($eStructure)
			->getCollection(index: 'id');

	}

	/**
	 * Un jeu de l'étalage : les `TownSetting::SALES_TOP` premières séries au cumul du dernier mois montré, les ex aequo
	 * par identifiant, puis les autres en une série, celle des ventes sans clé (`$series[0]`) et le total. Le total est
	 * la somme de ce qui précède, au centime : la fiche de l'étalage se recoupe par construction.
	 *
	 * Une ligne a sa quantité quand toutes ses ventes ont la même unité, et `unit` est alors l'identifiant de cette unité,
	 * null pour des ventes sans unité. Vendue en plusieurs unités, sa quantité est null : un kilo et une botte ne
	 * s'additionnent pas.
	 *
	 * @param array<int, list<float>> $series le montant de chaque mois, par identifiant d'espèce ou de produit
	 * @param array<int, array<int, float>> $quantities la quantité vendue, par identifiant puis par unité (0 sans unité)
	 * @param array<int, array{name: string, fqn: ?string, color: ?string, vignette?: ?string}> $names `vignette` pour un produit seulement
	 *
	 * @return array{total: list<float>, top: list<array{name: string, fqn: ?string, color: ?string, vignette?: ?string, months: list<float>, quantity: ?float, unit: ?int}>, others: array{count: int, months: list<float>}, none: list<float>}
	 */
	private static function getSalesSet(array $series, array $quantities, array $names, int $months): array {

		$rounded = fn(array $amounts) => array_map(fn(float $amount) => round($amount, 2), $amounts);
		$empty = array_fill(0, $months, 0.0);

		$none = $rounded($series[0] ?? $empty);
		unset($series[0]);

		$series = array_map($rounded, $series);
		$sums = array_map(array_sum(...), $series);

		$ids = array_keys($series);
		usort($ids, fn(int $id1, int $id2) => ($sums[$id2] <=> $sums[$id1]) ?: ($id1 <=> $id2));

		$top = [];
		$others = $empty;
		$total = $none;

		foreach($ids as $rank => $id) {

			if($rank < TownSetting::SALES_TOP) {

				$units = $quantities[$id];
				$single = (count($units) === 1);

				$top[] = $names[$id] + [
					'months' => $series[$id],
					'quantity' => $single ? round(array_sum($units), 2) : NULL,
					'unit' => ($single and array_key_first($units) !== 0) ? array_key_first($units) : NULL,
				];

			}

			foreach($series[$id] as $position => $amount) {

				if($rank >= TownSetting::SALES_TOP) {
					$others[$position] += $amount;
				}

				$total[$position] += $amount;

			}

		}

		return [
			'total' => $rounded($total),
			'top' => $top,
			'others' => ['count' => max(0, count($ids) - TownSetting::SALES_TOP), 'months' => $rounded($others)],
			'none' => $none,
		];

	}

	/**
	 * La famille d'un compte d'achats ou de services (comptes 60 à 62), `NULL` pour tout autre compte.
	 *
	 * Le 604 est le seul numéro dont le sens tient au plan de l'exercice : « Achats d'animaux » au plan agricole,
	 * « Achats d'études et prestations de services » aux plans général et associatif.
	 */
	public static function getFamily(string $accountLabel, \financialYear\FinancialYear $eFinancialYear): ?string {

		if(str_starts_with($accountLabel, '604')) {
			return $eFinancialYear->isAgriculturalPlan() ? TownSetting::FAMILY_LIVESTOCK : TownSetting::FAMILY_SERVICES;
		}

		for($length = mb_strlen($accountLabel); $length > 0; $length--) {

			$family = TownSetting::FAMILIES[mb_substr($accountLabel, 0, $length)] ?? NULL;

			if($family !== NULL) {
				return $family;
			}

		}

		return NULL;

	}

	/**
	 * Les immobilisations achetées entre le début de l'exercice et le dernier jour montré, les plus grosses d'abord.
	 * La date d'achat fait la borne, une fiche n'étant rattachée à aucun exercice : une fiche reprise sans date
	 * d'achat n'entre dans aucun.
	 *
	 * Deux fiches datées n'y entrent pas. La part conservée d'une cession partielle (`splitFrom`) redit la date d'achat
	 * de la fiche d'origine, qui compte seule. La fiche née de la mise en service d'une immobilisation en cours
	 * (`assetInProgress`) porte la date de cette mise en service, un reclassement sans règlement : le bien s'est réglé
	 * au fil du chantier, sur une fiche en cours qui n'a pas de date d'achat (`Asset::properties()`) et n'entre donc
	 * dans aucun exercice.
	 *
	 * La désignation de la fiche ne se lit pas : elle est libre, et peut nommer le vendeur ou la personne pour qui le bien
	 * est acheté. La fiche part sous le libellé du compte de son plan.
	 *
	 * @param array<string, string> $labels le libellé de chaque compte du plan, par numéro (`getPlanLabels()`)
	 *
	 * @return list<array{month: int, label: string, value: float, equipment: bool}> `month` est le rang du
	 * mois dans `$months`, `equipment` dit un bien que le tracteur rapporte (`TownSetting::EQUIPMENT`), sans livrer son compte
	 */
	public static function getAssets(\financialYear\FinancialYear $eFinancialYear, array $months, array $labels): array {

		$cAsset = \asset\Asset::model()
			->select(['value', 'acquisitionDate', 'accountLabel'])
			->whereAcquisitionDate('BETWEEN', new \Sql(\asset\Asset::model()->format($eFinancialYear['startDate']).' AND '.\asset\Asset::model()->format(self::getLastDate($eFinancialYear, $months))))
			->whereAccountLabel('LIKE', \account\AccountSetting::ASSET_GENERAL_CLASS.'%')
			->whereSplitFrom(NULL)
			->whereAssetInProgress(NULL)
			->sort(['value' => SORT_DESC, 'id' => SORT_ASC])
			->getCollection();

		$positions = array_flip($months);
		$assets = [];

		foreach($cAsset as $eAsset) {

			$assets[] = [
				'month' => $positions[mb_substr($eAsset['acquisitionDate'], 0, 7)],
				'label' => \account\AccountLib::findLabel($labels, $eAsset['accountLabel']) ?? '',
				'value' => $eAsset['value'],
				'equipment' => (self::getRoot($eAsset['accountLabel'], TownSetting::EQUIPMENT) !== ''),
			];

		}

		return $assets;

	}

	public static function getPlace(string $accountLabel): string {

		for($length = mb_strlen($accountLabel); $length > 0; $length--) {

			$place = TownSetting::PLACES[mb_substr($accountLabel, 0, $length)] ?? NULL;

			if($place !== NULL) {
				return $place;
			}

		}

		return TownSetting::PLACE_OTHER;

	}

	/**
	 * D'où vient l'argent de la trésorerie et où il part, lieu par lieu : pour chaque pièce qui touche un
	 * compte de trésorerie, ses autres lignes, rangées par compte et par mois. Un crédit est de l'argent que
	 * le lieu a versé à la trésorerie (`in`), un débit de l'argent qu'elle lui a versé (`out`).
	 *
	 * Seul le net se compare à celui de `getTreasury()` : un virement de la banque à la caisse y compte en
	 * entrée et en sortie, et ne passe par aucun lieu. Les deux nets ne s'égalent que sur des pièces
	 * équilibrées dont toutes les lignes tombent dans le même mois, et rien ne rattrape l'écart des autres.
	 *
	 * @param array<string, string> $labels le libellé de chaque compte du plan, par numéro (`getPlanLabels()`)
	 *
	 * Une ligne du lieu des fournisseurs porte en plus `family`, la famille d'achats de son compte ou `NULL`
	 * (`getFamily()`) : le quai range ses tas par cette clé, sans relire le journal.
	 *
	 * La banque existe, même sans mouvement d'argent, dès que la structure a un emprunt (`hasLoan()`) : elle montre ce
	 * qu'elle doit. Sans emprunt, ses frais retournent aux fournisseurs avec leur famille, et un centime au 16 aux
	 * autres.
	 *
	 * @param array<string, array> $balances les soldes de `getBalances()`, qui portent la racine 16
	 *
	 * Un compte d'une racine qui peut dire une personne (`TownSetting::PERSONAL`) se range sous le numéro et le libellé de
	 * la racine : le lieu montre ce qui passe par chacune de ces racines, ensemble et jamais compte par compte.
	 *
	 * @return array<string, list<array{account: string, label: string, in: list<float>, out: list<float>}>> les
	 * lieux qui ont bougé, une ligne par compte ou par racine nominative
	 */
	public static function getPlaces(\financialYear\FinancialYear $eFinancialYear, array $months, array $labels, array $balances): array {

		$lastDate = self::getLastDate($eFinancialYear, $months);

		$cOperation = \journal\Operation::model()
			->select([
				'accountLabel',
				'month' => new \Sql('DATE_FORMAT(date, "%Y-%m")'),
				'in' => new \Sql('SUM(IF(type = "'.\journal\Operation::CREDIT.'", amount, 0))', 'float'),
				'out' => new \Sql('SUM(IF(type = "'.\journal\Operation::DEBIT.'", amount, 0))', 'float'),
			])
			->whereFinancialYear($eFinancialYear)
			->whereDate('BETWEEN', new \Sql(\journal\Operation::model()->format($eFinancialYear['startDate']).' AND '.\journal\Operation::model()->format($lastDate)))
			->where(new \Sql('NOT '.self::getTreasuryCondition()))
			->whereHash('IN', self::getTreasuryHashes($eFinancialYear)->getSql())
			->group(['accountLabel', new \Sql('DATE_FORMAT(date, "%Y-%m")')])
			->sort(['accountLabel' => SORT_ASC])
			->getCollection();

		$positions = array_flip($months);
		$places = [];
		$loan = self::hasLoan($cOperation, $balances['16']);

		if($loan) {
			$places[TownSetting::PLACE_BANK] = [];
		}

		foreach($cOperation as $eOperation) {

			$place = self::getPlace($eOperation['accountLabel']);

			if($place === TownSetting::PLACE_BANK and $loan === FALSE) {
				$place = str_starts_with($eOperation['accountLabel'], '16') ? TownSetting::PLACE_OTHER : TownSetting::PLACE_SUPPLIERS;
			}

			// Plusieurs comptes d'une même racine nominative tombent sur la même ligne : leurs montants s'additionnent
			$number = self::getNumber($eOperation['accountLabel']);
			$position = $positions[$eOperation['month']];

			$places[$place][$number] ??= [
				'account' => $number,
				'label' => \account\AccountLib::findLabel($labels, $number) ?? '',
				'in' => array_fill(0, count($months), 0.0),
				'out' => array_fill(0, count($months), 0.0),
			];

			if($place === TownSetting::PLACE_SUPPLIERS) {
				$places[$place][$number]['family'] = self::getFamily($number, $eFinancialYear);
			}

			$places[$place][$number]['in'][$position] += $eOperation['in'];
			$places[$place][$number]['out'][$position] += $eOperation['out'];

		}

		foreach($places as $place => $accounts) {
			foreach($accounts as $number => $account) {
				$places[$place][$number]['in'] = array_map(fn(float $amount) => round($amount, 2), $account['in']);
				$places[$place][$number]['out'] = array_map(fn(float $amount) => round($amount, 2), $account['out']);
			}
		}

		if(self::hasAmount($places[TownSetting::PLACE_OTHER] ?? [], count($months)) === FALSE) {
			unset($places[TownSetting::PLACE_OTHER]);
		}

		return array_map(array_values(...), $places);

	}

	/**
	 * La structure a-t-elle un emprunt dans l'exercice : 50 centimes au moins au 16, à l'ouverture, écrits un mois sans
	 * passer par la trésorerie, le dernier jour, ou reçus ou rendus un mois en argent.
	 *
	 * @param array{opening: float, months: list<float>, lastDay?: float} $balance le solde de la racine 16, dont le
	 * dernier jour n'existe que sur un exercice clos
	 */
	private static function hasLoan(\Collection $cOperation, array $balance): bool {

		$amounts = [$balance['opening'], ...$balance['months'], $balance['lastDay'] ?? 0.0];

		foreach($cOperation as $eOperation) {

			if(str_starts_with($eOperation['accountLabel'], '16')) {
				$amounts[] = $eOperation['in'];
				$amounts[] = $eOperation['out'];
			}

		}

		return (max(array_map(abs(...), $amounts)) >= 0.5);

	}

	/**
	 * Un lieu a-t-il un euro à montrer, un mois au moins ? « Autres » est le seul lieu que la scène ne bâtit que s'il a
	 * bougé, et quelques centimes ne le font pas exister. Le seuil se juge sur le lieu entier, en entrées, en sorties ou en
	 * net cumulé : des comptes sous l'euro qui en font un ensemble comptent, une somme reçue puis rendue dans le mois aussi.
	 *
	 * Les sommes se font dans l'ordre de `TownFlows` (`town.js`), les comptes d'un mois puis les mois, et s'arrondissent
	 * comme `Math.round()` : les deux côtés rendent ainsi le même verdict sur un montant à cinquante centimes.
	 */
	private static function hasAmount(array $accounts, int $months): bool {

		$shown = fn(float $amount) => (int)floor($amount + 0.5) !== 0;
		$net = 0.0;

		for($month = 0; $month < $months; $month++) {

			$in = 0.0;
			$out = 0.0;

			foreach($accounts as $account) {
				$in += $account['in'][$month];
				$out += $account['out'][$month];
			}

			$net += $in - $out;

			if($shown($in) or $shown($out) or $shown($net)) {
				return TRUE;
			}

		}

		return FALSE;

	}

	/**
	 * Le dernier jour montré : la fin du dernier mois, sans dépasser la clôture d'un exercice qui ne finit pas un dernier
	 * jour de mois. Une écriture rattachée à l'exercice mais datée après sa clôture n'entre donc dans aucun mois du village,
	 * alors qu'elle compte au compte de résultat.
	 */
	private static function getLastDate(\financialYear\FinancialYear $eFinancialYear, array $months): string {

		return min(date('Y-m-t', strtotime(last($months).'-01')), $eFinancialYear['endDate']);

	}

	/**
	 * `$alias` nomme la table quand la condition entre dans une requête qui en cite une autre.
	 */
	private static function getTreasuryCondition(string $alias = ''): string {

		$conditions = array_map(
			fn($account) => $alias.'accountLabel LIKE "'.$account.'%"',
			\overview\AnalysisLib::TREASURY_ACCOUNTS
		);

		return '('.join(' OR ', $conditions).')';

	}

	/**
	 * Les comptes de charges et de produits. Posée dans le `WHERE`, la condition borne la lecture à l'index
	 * `["financialYear", "accountLabel"]` au lieu de parcourir l'exercice entier.
	 */
	private static function getResultCondition(string $alias = ''): string {
		return '('.$alias.'accountLabel LIKE "6%" OR '.$alias.'accountLabel LIKE "7%")';
	}

	/**
	 * Les produits et les charges de chaque mois : les comptes 7 au crédit, les comptes 6 au débit, une ligne passée
	 * dans l'autre sens venant en moins. Le résultat se cumule dans la scène.
	 *
	 * Un mois porte toutes ses lignes, dernier jour de l'exercice compris : `getLastDay()` en détaille une part, qui
	 * ne s'ajoute à rien. La lecture se borne par l'exercice et non par les seules dates, comme le reste de la charge ;
	 * sur un exercice dont toutes les lignes sont datées dans ses bornes, le cumul du dernier mois est le résultat
	 * que rend `AnalysisLib::getMonthlyResult()`.
	 *
	 * `accounts` détaille chaque mois par compte, dans le sens de la série du compte, pour les fiches des produits et des
	 * charges. Un compte d'une racine de `TownSetting::PERSONAL` se range sous elle avec son libellé, comme dans
	 * `getPlaces()` : un salaire ne se lit pas au compte de la personne.
	 *
	 * @param array<string, string> $labels le libellé de chaque compte du plan, par numéro (`getPlanLabels()`)
	 *
	 * @return array{income: list<float>, expense: list<float>, accounts: list<array{account: string, label: string, months: list<float>}>}
	 */
	public static function getResult(\financialYear\FinancialYear $eFinancialYear, array $months, array $labels): array {

		$signed = fn(string $type) => 'IF(type = "'.$type.'", amount, -1 * amount)';

		$cOperation = \journal\Operation::model()
			->select([
				'accountLabel',
				'month' => new \Sql('DATE_FORMAT(date, "%Y-%m")'),
				'amount' => new \Sql('SUM(IF(accountLabel LIKE "7%", '.$signed(\journal\Operation::CREDIT).', '.$signed(\journal\Operation::DEBIT).'))', 'float'),
			])
			->whereFinancialYear($eFinancialYear)
			->whereDate('BETWEEN', new \Sql(\journal\Operation::model()->format($eFinancialYear['startDate']).' AND '.\journal\Operation::model()->format(self::getLastDate($eFinancialYear, $months))))
			->where(new \Sql(self::getResultCondition()))
			->group(['accountLabel', new \Sql('DATE_FORMAT(date, "%Y-%m")')])
			->sort(['accountLabel' => SORT_ASC])
			->getCollection();

		$positions = array_flip($months);
		$income = array_fill(0, count($months), 0.0);
		$expense = array_fill(0, count($months), 0.0);
		$accounts = [];

		foreach($cOperation as $eOperation) {

			$position = $positions[$eOperation['month']];

			if(str_starts_with($eOperation['accountLabel'], '7')) {
				$income[$position] += $eOperation['amount'];
			} else {
				$expense[$position] += $eOperation['amount'];
			}

			$number = self::getNumber($eOperation['accountLabel']);

			$accounts[$number] ??= [
				'account' => $number,
				'label' => \account\AccountLib::findLabel($labels, $number) ?? '',
				'months' => array_fill(0, count($months), 0.0),
			];

			$accounts[$number]['months'][$position] += $eOperation['amount'];

		}

		$rounded = fn(array $amounts) => array_map(fn(float $amount) => round($amount, 2), $amounts);

		return [
			'income' => $rounded($income),
			'expense' => $rounded($expense),
			'accounts' => array_values(array_map(fn(array $account) => [...$account, 'months' => $rounded($account['months'])], $accounts)),
		];

	}

	/**
	 * Ce qui s'est écrit en charges et en produits le dernier jour de l'exercice sans passer par la trésorerie, par
	 * classe de compte à deux chiffres et jamais plus fin : une classe peut ne valoir qu'une écriture, la paie du jour
	 * par exemple, et la page se montre à plusieurs. Ce n'est pas « la clôture » : une facture ou une paie du jour y
	 * sont, à côté des écritures d'inventaire, que rien ne distingue sur un exercice repris d'un autre logiciel.
	 *
	 * Le libellé d'une classe se lit à sa clé exacte. Tous les plans ne nomment pas chaque classe, et remonter à la
	 * classe d'un chiffre donnerait le même libellé à toutes les charges : sans libellé, la scène écrit le numéro.
	 *
	 * @param array<string, string> $labels le libellé de chaque compte du plan, par numéro (`getPlanLabels()`)
	 *
	 * @return list<array{class: string, label: string, debit: float, credit: float}>
	 */
	public static function getLastDay(\financialYear\FinancialYear $eFinancialYear, array $labels): array {

		$class = new \Sql('LEFT(m1.accountLabel, 2)');

		$cOperation = \journal\Operation::model()
			->select([
				'class' => $class,
				'debit' => new \Sql('SUM(IF(m1.type = "'.\journal\Operation::DEBIT.'", m1.amount, 0))', 'float'),
				'credit' => new \Sql('SUM(IF(m1.type = "'.\journal\Operation::CREDIT.'", m1.amount, 0))', 'float'),
			])
			->whereFinancialYear($eFinancialYear)
			->whereDate($eFinancialYear['endDate'])
			->where(new \Sql(self::getResultCondition('m1.')))
			->where(new \Sql(self::getOutsideTreasuryCondition($eFinancialYear)))
			->group($class)
			->getCollection();

		$lastDay = [];

		foreach($cOperation as $eOperation) {
			$lastDay[$eOperation['class']] = [
				'class' => $eOperation['class'],
				'label' => $labels[$eOperation['class']] ?? '',
				'debit' => round($eOperation['debit'], 2),
				'credit' => round($eOperation['credit'], 2),
			];
		}

		ksort($lastDay);

		return array_values($lastDay);

	}

	/**
	 * Les rémunérations inscrites le dernier jour d'un exercice clos aux comptes courants des associés : les pièces de ce
	 * jour, sans ligne de trésorerie, qui débitent un compte 64 et créditent un compte 455. `amount` est leur net au 455,
	 * crédit moins débit, ce dont elles font monter le dû aux associés (décidé le 2026-10-27), `debited` et `credited`
	 * leurs lignes au débit et au crédit, sur l'exercice. Une pièce de ce jour qui crédite le 455 sans toucher au 64 n'en
	 * est pas une : rien ne dit alors qu'elle rémunère quelqu'un. Le compte de l'associé se range sous le 455 (`getLines()`).
	 *
	 * @param array<string, string> $labels le libellé de chaque compte du plan, par numéro (`getPlanLabels()`)
	 *
	 * @return array{amount: float, debited: list<array{account: string, label: string, amount: float}>, credited: list<array{account: string, label: string, amount: float}>}
	 */
	public static function getRemunerations(\financialYear\FinancialYear $eFinancialYear, array $labels): array {

		$mOperationAssociate = new \journal\OperationModel()
			->select('hash')
			->whereFinancialYear($eFinancialYear)
			->whereDate($eFinancialYear['endDate'])
			->whereType(\journal\Operation::CREDIT)
			->whereAccountLabel('LIKE', '455%');

		$mOperationStaff = new \journal\OperationModel()
			->whereFinancialYear($eFinancialYear)
			->whereDate($eFinancialYear['endDate'])
			->whereType(\journal\Operation::DEBIT)
			->whereAccountLabel('LIKE', '64%')
			->where('s1.hash', new \Sql('m1.hash'));

		$cOperation = \journal\Operation::model()
			->select([
				'accountLabel',
				'type',
				'amount' => new \Sql('SUM(m1.amount)', 'float'),
			])
			->whereFinancialYear($eFinancialYear)
			->whereDate($eFinancialYear['endDate'])
			->whereHash('IN', $mOperationAssociate->getSql())
			->where($mOperationStaff->existsSql())
			->where(new \Sql(self::getOutsideTreasuryCondition($eFinancialYear)))
			->group(['accountLabel', 'type'])
			->sort(['accountLabel' => SORT_ASC])
			->getCollection();

		$amount = 0.0;

		foreach($cOperation as $eOperation) {

			if(self::getRoot($eOperation['accountLabel'], TownSetting::PERSONAL) === '455') {
				$amount += match($eOperation['type']) {
					\journal\Operation::CREDIT => $eOperation['amount'],
					\journal\Operation::DEBIT => -$eOperation['amount'],
				};
			}

		}

		$lines = self::getLines($cOperation, $labels);

		return [
			'amount' => round($amount, 2),
			'debited' => $lines[\journal\Operation::DEBIT],
			'credited' => $lines[\journal\Operation::CREDIT],
		];

	}

	/**
	 * Les écritures du dernier jour d'un exercice clos qui passent aux salaires : les lignes des pièces de ce jour, sans
	 * ligne de trésorerie, qui touchent un compte 64, au débit ou au crédit. Leurs comptes 64 refont au centime ce que
	 * `getLastDay()` compte à la classe, puisqu'elles en portent toutes les lignes, et leurs contreparties disent où la
	 * charge s'inscrit : les associés, les salariés, les organismes sociaux. Une ligne de 64 sans pièce compte seule.
	 *
	 * @param array<string, string> $labels le libellé de chaque compte du plan, par numéro (`getPlanLabels()`)
	 *
	 * @return array{debited: list<array{account: string, label: string, amount: float}>, credited: list<array{account: string, label: string, amount: float}>}
	 */
	public static function getStaffEntries(\financialYear\FinancialYear $eFinancialYear, array $labels): array {

		$mOperationStaff = new \journal\OperationModel()
			->select('hash')
			->whereFinancialYear($eFinancialYear)
			->whereDate($eFinancialYear['endDate'])
			->whereAccountLabel('LIKE', '64%');

		$cOperation = \journal\Operation::model()
			->select([
				'accountLabel',
				'type',
				'amount' => new \Sql('SUM(m1.amount)', 'float'),
			])
			->whereFinancialYear($eFinancialYear)
			->whereDate($eFinancialYear['endDate'])
			->where(new \Sql('(m1.accountLabel LIKE "64%" OR m1.hash IN '.$mOperationStaff->getSql().')'))
			->where(new \Sql(self::getOutsideTreasuryCondition($eFinancialYear)))
			->group(['accountLabel', 'type'])
			->sort(['accountLabel' => SORT_ASC])
			->getCollection();

		$lines = self::getLines($cOperation, $labels);

		return [
			'debited' => $lines[\journal\Operation::DEBIT],
			'credited' => $lines[\journal\Operation::CREDIT],
		];

	}

	/**
	 * Les lignes de `$cOperation`, sommées par compte au débit et au crédit, au centime. Comme dans les lieux
	 * (`getPlaces()`), un compte d'une racine de `TownSetting::PERSONAL` se range sous elle : la part de chaque associé ou
	 * de chaque salarié ne se lit pas.
	 *
	 * @param array<string, string> $labels le libellé de chaque compte du plan, par numéro (`getPlanLabels()`)
	 *
	 * @return array<string, list<array{account: string, label: string, amount: float}>> par sens, `Operation::DEBIT` et `Operation::CREDIT`
	 */
	private static function getLines(\Collection $cOperation, array $labels): array {

		$lines = [\journal\Operation::DEBIT => [], \journal\Operation::CREDIT => []];

		foreach($cOperation as $eOperation) {

			$number = self::getNumber($eOperation['accountLabel']);

			$lines[$eOperation['type']][$number] ??= [
				'account' => $number,
				'label' => \account\AccountLib::findLabel($labels, $number) ?? '',
				'amount' => 0.0,
			];

			$lines[$eOperation['type']][$number]['amount'] += $eOperation['amount'];

		}

		return array_map(fn(array $accounts) => array_values(array_map(fn(array $account) => [...$account, 'amount' => round($account['amount'], 2)], $accounts)), $lines);

	}

	/**
	 * Le solde de chaque racine de `$roots`, ce que les lieux ne voient pas : `getPlaces()` ne lit que les pièces qui
	 * passent par la trésorerie, et la scène a aussi besoin de ce que la structure doit ou détient sans qu'un euro ait
	 * bougé. Par racine :
	 * - `opening`, l'à-nouveau ;
	 * - `months`, ce que chaque mois montré écrit sans ligne de trésorerie dans sa pièce ;
	 * - `lastDay`, pour un exercice clos seulement, ce que son dernier jour écrit ainsi, retiré de son mois : la scène le
	 *   joue à la clôture.
	 *
	 * Les montants se comptent au crédit, dans le sens des lieux (`in` moins `out`) : une dette envers les associés est
	 * positive, un stock négatif.
	 *
	 * Le solde ne descend jamais sous la racine, ni numéro de compte ni libellé : sur une petite structure, un compte peut
	 * ne porter qu'une personne. Chaque racine de `$roots` a sa clé, à zéro quand rien ne s'y écrit, pour que la scène lise
	 * sans garde.
	 *
	 * À-nouveau compris, une ligne n'est lue que si sa pièce n'a pas de ligne de trésorerie hors à-nouveau
	 * (`getOutsideTreasuryCondition()`) : la pièce d'ouverture porte le report de la banque, et ses autres lignes restent
	 * des à-nouveaux.
	 *
	 * @param list<string> $roots les racines lues, `TownSetting::BALANCES` hors des tests
	 *
	 * @return array<string, array{opening: float, months: list<float>, lastDay?: float}>
	 */
	public static function getBalances(\financialYear\FinancialYear $eFinancialYear, array $months, array $roots = TownSetting::BALANCES): array {

		$cOperation = self::applyBalances(\journal\Operation::model(), $eFinancialYear, $months, $roots)->getCollection();

		$positions = array_flip($months);
		$balances = [];

		foreach($roots as $root) {

			$balances[$root] = [
				'opening' => 0.0,
				'months' => array_fill(0, count($months), 0.0),
			];

			if($eFinancialYear->isClosed()) {
				$balances[$root]['lastDay'] = 0.0;
			}

		}

		foreach($cOperation as $eOperation) {

			$root = self::getRoot($eOperation['accountLabel'], $roots);

			if($eOperation['isOpening']) {
				$balances[$root]['opening'] += $eOperation['amount'];
			} else if($eOperation['isLastDay']) {
				$balances[$root]['lastDay'] += $eOperation['amount'];
			} else {
				$balances[$root]['months'][$positions[$eOperation['month']]] += $eOperation['amount'];
			}

		}

		foreach($balances as $root => $balance) {
			$balances[$root]['opening'] = round($balance['opening'], 2);
			$balances[$root]['months'] = array_map(fn(float $amount) => round($amount, 2), $balance['months']);
			if($eFinancialYear->isClosed()) {
				$balances[$root]['lastDay'] = round($balance['lastDay'], 2);
			}
		}

		return $balances;

	}

	/**
	 * La lecture de `getBalances()`, posée sur `$mOperation` pour que `Balances` en lise le plan d'exécution. Les
	 * racines entrent dans le `WHERE` : elles bornent la lecture à l'index `["financialYear", "accountLabel"]` au lieu de
	 * l'exercice entier, comme `getResultCondition()`.
	 */
	public static function applyBalances(\journal\OperationModel $mOperation, \financialYear\FinancialYear $eFinancialYear, array $months, array $roots): \journal\OperationModel {

		$month = new \Sql('DATE_FORMAT(m1.date, "%Y-%m")');

		$select = [
			'accountLabel',
			'isOpening',
			'month' => $month,
			'amount' => new \Sql('SUM(IF(m1.type = "'.\journal\Operation::CREDIT.'", m1.amount, -1 * m1.amount))', 'float'),
		];
		$group = ['accountLabel', 'isOpening', $month];

		// Le dernier jour ne se sépare que d'un exercice clos : un exercice ouvert peut se lire après sa date de fin, et ses
		// lignes de ce jour restent celles de leur mois
		if($eFinancialYear->isClosed()) {
			$lastDay = new \Sql('m1.date = '.\journal\Operation::model()->format($eFinancialYear['endDate']), 'bool');
			$group[] = $lastDay;
		} else {
			$lastDay = new \Sql('FALSE', 'bool');
		}

		$select['isLastDay'] = $lastDay;

		$conditions = array_map(fn(string $root) => 'm1.accountLabel LIKE "'.$root.'%"', $roots);

		return $mOperation
			->select($select)
			->whereFinancialYear($eFinancialYear)
			->whereDate('BETWEEN', new \Sql(\journal\Operation::model()->format($eFinancialYear['startDate']).' AND '.\journal\Operation::model()->format(self::getLastDate($eFinancialYear, $months))))
			->where(new \Sql('('.join(' OR ', $conditions).')'))
			->where(new \Sql(self::getOutsideTreasuryCondition($eFinancialYear)))
			->group($group);

	}

	/**
	 * Le numéro sous lequel un compte part dans la charge : sa racine de `TownSetting::PERSONAL` quand il en a une, sinon
	 * ses chiffres de tête. Un import de FEC garde le numéro du cabinet tel quel (`\financialYear\ImportLib`), et un
	 * numéro à lettres porte en général le nom du tiers : seuls ses chiffres partent, et deux comptes qui les partagent font
	 * une ligne.
	 */
	private static function getNumber(string $accountLabel): string {

		$personal = self::getRoot($accountLabel, TownSetting::PERSONAL);

		if($personal !== '') {
			return $personal;
		}

		preg_match('/^[0-9]*/', $accountLabel, $digits);

		return $digits[0];

	}

	/**
	 * La plus longue des racines qui commencent le compte, comme `getPlace()` : la requête ne lit que des comptes qui en
	 * portent une.
	 */
	private static function getRoot(string $accountLabel, array $roots): string {

		$found = '';

		foreach($roots as $root) {

			if(str_starts_with($accountLabel, $root) and strlen($root) > strlen($found)) {
				$found = $root;
			}

		}

		return $found;

	}

	/**
	 * La ligne lue n'a, dans sa pièce, aucune ligne de trésorerie hors à-nouveau. La requête qui la pose nomme sa table
	 * `m1`. Une ligne sans pièce n'a par construction aucune ligne de trésorerie et y reste : d'où `NOT EXISTS` sur le
	 * hash, qu'un `NOT IN` rendrait vide dès qu'une ligne de trésorerie n'a pas de pièce. Un modèle neuf à chaque appel,
	 * parce qu'une requête de `Operation` le cite.
	 */
	private static function getOutsideTreasuryCondition(\financialYear\FinancialYear $eFinancialYear): string {

		$mOperationTreasury = new \journal\OperationModel()
			->whereFinancialYear($eFinancialYear)
			->whereIsOpening(FALSE)
			->where('s1.hash', new \Sql('m1.hash'))
			->where(new \Sql(self::getTreasuryCondition('s1.')));

		return 'NOT '.$mOperationTreasury->existsSql();

	}

	/**
	 * Les pièces qui ont une ligne de trésorerie dans l'exercice, à-nouveau exclus : le report n'est ni une
	 * entrée ni une sortie. Un modèle neuf à chaque appel, parce qu'une requête de `Operation` le cite.
	 */
	private static function getTreasuryHashes(\financialYear\FinancialYear $eFinancialYear): \journal\OperationModel {

		return new \journal\OperationModel()
			->select('hash')
			->whereFinancialYear($eFinancialYear)
			->whereIsOpening(FALSE)
			->where(new \Sql(self::getTreasuryCondition()));

	}

	/**
	 * Les disponibilités de l'exercice : le report d'ouverture, ce qui entre et sort chaque mois, le
	 * solde à la fin de chaque mois et de chaque semaine, et le jour où le solde a été le plus bas.
	 *
	 * Une seule lecture, jour par jour, d'où se déduisent les trois pas de temps : les à-nouveau en
	 * sont séparés, parce que le bourg montre le report comme ce que la tirelire contient déjà au
	 * premier jour et non comme une entrée du premier mois.
	 *
	 * `accounts` donne le solde de chaque compte de trésorerie à l'ouverture et à la fin de chaque mois : leur somme est
	 * `opening` et chaque `balance`, au centime, les lignes étant les mêmes.
	 *
	 * @param array<string, string> $labels le libellé de chaque compte du plan, par numéro (`getPlanLabels()`)
	 */
	public static function getTreasury(\financialYear\FinancialYear $eFinancialYear, array $months, array $labels): array {

		$cOperation = \journal\Operation::model()
			->select([
				'date',
				'isOpening',
				'accountLabel',
				'in' => new \Sql('SUM(IF(type = "'.\journal\Operation::DEBIT.'", amount, 0))', 'float'),
				'out' => new \Sql('SUM(IF(type = "'.\journal\Operation::CREDIT.'", amount, 0))', 'float'),
			])
			->whereFinancialYear($eFinancialYear)
			->whereDate('BETWEEN', new \Sql(\journal\Operation::model()->format($eFinancialYear['startDate']).' AND '.\journal\Operation::model()->format($eFinancialYear['endDate'])))
			->where(new \Sql(self::getTreasuryCondition()))
			->group(['date', 'isOpening', 'accountLabel'])
			->sort(['date' => SORT_ASC, 'accountLabel' => SORT_ASC])
			->getCollection();

		$lastDate = self::getLastDate($eFinancialYear, $months);

		$opening = 0.0;
		$days = [];
		$accounts = [];

		foreach($cOperation as $eOperation) {

			// Une écriture datée après le mois en cours n'entre dans aucune série : le tableau de bord ne la montre pas non plus
			if($eOperation['isOpening'] === FALSE and $eOperation['date'] > $lastDate) {
				continue;
			}

			$amount = $eOperation['in'] - $eOperation['out'];

			$account = self::getNumber($eOperation['accountLabel']);
			$accounts[$account] ??= ['opening' => 0.0, 'months' => array_fill_keys($months, 0.0)];

			if($eOperation['isOpening']) {
				$opening += $amount;
				$accounts[$account]['opening'] += $amount;
				continue;
			}

			$accounts[$account]['months'][mb_substr($eOperation['date'], 0, 7)] += $amount;

			$days[$eOperation['date']] ??= ['in' => 0.0, 'out' => 0.0];
			$days[$eOperation['date']]['in'] += $eOperation['in'];
			$days[$eOperation['date']]['out'] += $eOperation['out'];

		}

		$byMonth = array_fill_keys($months, ['in' => 0.0, 'out' => 0.0]);

		foreach($days as $date => $day) {
			$byMonth[mb_substr($date, 0, 7)]['in'] += $day['in'];
			$byMonth[mb_substr($date, 0, 7)]['out'] += $day['out'];
		}

		$in = [];
		$out = [];
		$balances = [];
		$balance = $opening;

		foreach($byMonth as $month) {
			$in[] = round($month['in'], 2);
			$out[] = round($month['out'], 2);
			$balance += $month['in'] - $month['out'];
			$balances[] = round($balance, 2);
		}

		ksort($accounts);

		return [
			'opening' => round($opening, 2),
			'in' => $in,
			'out' => $out,
			'balance' => $balances,
			'weeks' => self::getWeeks($eFinancialYear['startDate'], $lastDate, $opening, $days),
			'lowest' => self::getLowest($eFinancialYear['startDate'], $opening, $days),
			'accounts' => array_map(fn(string $account) => self::getTreasuryAccount($account, $accounts[$account], $labels), array_keys($accounts)),
		];

	}

	/**
	 * La carte des libellés sans ceux des comptes que la structure a créés, la seule que lit la charge : un compte
	 * qu'elle a ouvert y part sous le libellé du compte du plan dont il dépend, « Banque » pour un 5122. Le libellé
	 * saisi est libre, il peut désigner un compte personnel ou nommer quelqu'un, et la charge se lit dans la page.
	 *
	 * @param array<string, string> $labels le libellé de chaque compte, par numéro (`AccountLib::getLabels()`)
	 */
	private static function getPlanLabels(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $labels): array {

		$cAccountCustom = \account\AccountLib::deferred($eStructure, $eFinancialYear)->find(fn(\account\Account $eAccount) => $eAccount['custom']);

		return array_diff_key($labels, array_flip($cAccountCustom->getColumn('class')));

	}

	/**
	 * Un compte de trésorerie : son solde à l'ouverture, puis à la fin de chaque mois.
	 *
	 * @param array{opening: float, months: array<string, float>} $amounts l'à-nouveau et le mouvement de chaque mois
	 */
	private static function getTreasuryAccount(string $account, array $amounts, array $labels): array {

		$balance = $amounts['opening'];
		$months = [];

		foreach($amounts['months'] as $amount) {
			$balance += $amount;
			$months[] = round($balance, 2);
		}

		return [
			'account' => $account,
			'label' => \account\AccountLib::findLabel($labels, $account) ?? '',
			'opening' => round($amounts['opening'], 2),
			'months' => $months,
		];

	}

	/**
	 * Le solde au soir de chaque dimanche, et à celui du dernier jour montré quand il ne tombe pas un
	 * dimanche.
	 */
	private static function getWeeks(string $startDate, string $lastDate, float $opening, array $days): array {

		$weeks = [];
		$balance = $opening;

		$end = date('Y-m-d', strtotime($startDate.' sunday this week'));
		$dates = array_keys($days);
		$position = 0;

		while(TRUE) {

			$end = min($end, $lastDate);

			while($position < count($dates) and $dates[$position] <= $end) {
				$balance += $days[$dates[$position]]['in'] - $days[$dates[$position]]['out'];
				$position++;
			}

			$weeks[] = [
				'end' => $end,
				'balance' => round($balance, 2),
			];

			if($end === $lastDate) {
				break;
			}

			$end = date('Y-m-d', strtotime($end.' + 7 DAY'));

		}

		return $weeks;

	}

	/**
	 * Le soir où le solde a été le plus bas. Le report compte pour le premier jour : un exercice qui
	 * ne fait que monter a son plus bas à l'ouverture.
	 */
	private static function getLowest(string $startDate, float $opening, array $days): array {

		$lowest = [
			'date' => $startDate,
			'balance' => round($opening, 2),
		];

		$balance = $opening;

		foreach($days as $date => $day) {

			$balance += $day['in'] - $day['out'];

			if(round($balance, 2) < $lowest['balance']) {
				$lowest = [
					'date' => $date,
					'balance' => round($balance, 2),
				];
			}

		}

		return $lowest;

	}

}
?>
