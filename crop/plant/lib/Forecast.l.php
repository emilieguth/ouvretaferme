<?php
namespace plant;

class ForecastLib extends ForecastCrud {

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return array_merge(['season', 'plant', 'unit'], self::getPropertiesUpdate());
	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		// Private avant Pro pour les vérifications dans build()
		return ['quantity', 'privatePrice', 'privatePart', 'proPrice', 'proPart'];
	}

	public static function getByStructure(\structure\Structure $eStructure, int $season, \Collection $cccCultivation): \Collection {

		$ccForecast = self::getReadOnlyByStructure($eStructure, $season, self::getSelectionCultivations());
		$ccForecastHidden = self::getHidden($eStructure, $season);

		// Pas de prévisionnel, on copie les lignes que la dernière saison garde au tableau : celles qui y sont retirées
		// ne reviennent pas. La dernière saison est celle de la dernière ligne, même retirée : une saison dont toutes
		// les lignes sont retirées ne laisse rien à copier, et la recopie ne remonte pas à une saison plus ancienne, qui
		// ferait revenir ce que la structure vient de retirer. Une saison ouverte dont toutes les lignes sont retirées
		// n'est pas vide
		if($ccForecast->empty() and $ccForecastHidden->empty()) {

			$maxSeason = Forecast::model()
				->whereStructure($eStructure)
				->getValue(new \Sql('MAX(season)', 'int'));

			if($maxSeason !== NULL) {

				$cForecast = Forecast::model()
					->select(ForecastElement::getSelection())
					->whereStructure($eStructure)
					->whereSeason($maxSeason)
					->whereHidden(FALSE)
					->getCollection();

				foreach($cForecast as $eForecast) {

					$eForecast['id'] = NULL;
					$eForecast['season'] = $season;
					$eForecast['hidden'] = FALSE;

					if($maxSeason > $season) {
						$eForecast['quantity'] = NULL;
					}

					Forecast::model()
						->option('add-ignore')
						->insert($eForecast);

				}

				$ccForecast = self::getReadOnlyByStructure($eStructure, $season, self::getSelectionCultivations());

			}

		}

		foreach($cccCultivation as $ccCultivation) {

			$ePlant = $ccCultivation->first()->first()['plant'];

			foreach($ccCultivation as $unit => $cCultivation) {

				// Une ligne retirée existe en base : `add-ignore` ne l'écrirait pas, mais elle entrerait au tableau
				if($ccForecastHidden->offsetExists($ePlant['id']) and $ccForecastHidden[$ePlant['id']]->offsetExists($unit)) {
					continue;
				}

				$eForecast = $ccForecast[$ePlant['id']][$unit] ?? new Forecast();

				if($eForecast->empty()) {

					$eForecastBefore = Forecast::model()
						->select([
							'quantity',
							'privatePrice', 'privatePart',
							'proPrice', 'proPart'
						])
						->whereStructure($eStructure)
						->wherePlant($ePlant)
						->whereUnit($unit)
						->sort(['season' => SORT_DESC])
						->get();

					$eForecast->merge([
						'structure' => $eStructure,
						'season' => $season,
						'plant' => $ePlant,
						'unit' => $unit,
					]);

					$eForecast->merge($eForecastBefore);

					Forecast::model()
						->option('add-ignore')
						->insert($eForecast);

					$eForecast['cCultivation'] = new \Collection();
					$eForecast['harvestKept'] = 0;

					$ccForecast[$ePlant['id']] ??= new \Collection();
					$ccForecast[$ePlant['id']][$unit] = $eForecast;

				}

			}

		}

		self::fillCultivations($eStructure, $ccForecast, $cccCultivation);

		return $ccForecast;

	}

	/**
	 * Le prévisionnel d'une saison tel qu'il est en base, sans rien semer : la lecture du panneau d'une espèce, qui
	 * ne doit pas créer la saison que `getByStructure()` créerait.
	 */
	public static function getReadOnlyWithCultivations(\structure\Structure $eStructure, int $season, bool $withHidden = FALSE): \Collection {

		$ccForecast = self::getReadOnlyByStructure($eStructure, $season, self::getSelectionCultivations(), $withHidden);

		self::fillCultivations($eStructure, $ccForecast, \series\CultivationLib::getForForecast($eStructure, $season));

		return $ccForecast;

	}

	/**
	 * Ce que l'écran rend de nouveau après une écriture, sans rien semer : les lignes des espèces, puis la tête, qui
	 * reprend les cultures déjà lues pour les lignes.
	 *
	 * @return array{\Collection, array, array} le prévisionnel avec ses cultures, les mois de la tête et leurs totaux
	 */
	public static function getRefresh(\structure\Structure $eStructure, int $season): array {

		$cccCultivation = \series\CultivationLib::getForForecast($eStructure, $season);

		$ccForecast = self::getReadOnlyByStructure($eStructure, $season, self::getSelectionCultivations());
		self::fillCultivations($eStructure, $ccForecast, $cccCultivation);

		$month = ForecastMonthLib::getBySeason($eStructure, $season, $cccCultivation);

		return [$ccForecast, $month, ForecastMonthLib::getTotals($month)];

	}

	private static function getSelectionCultivations(): array {

		return Forecast::getSelection() + [
			'cCultivation' => fn() => new \Collection(),
			'harvestKept' => fn() => 0
		];

	}

	/**
	 * Pose sur chaque prévision ses cultures, la récolte qu'elles gardent au plan, leur surface, les ventes, hors taxes
	 * chez une structure redevable de la TVA (`privateVatRate`, le taux que `getPrivateVatRate()` retire du prix aux
	 * particuliers et que le panneau reprend pour son calcul), et le nombre de
	 * cultures sans rendement (`withoutYield`, `ForecastMonthLib::isWithoutYield()`), sur chaque culture si sa récolte
	 * reste à connaître (`harvestMissing`, même règle sur la récolte prévue), sur chaque espèce la durée de
	 * conservation que le calcul par mois emploie (`storageWeeks`), puis range les espèces dans l'ordre du plan de
	 * culture. Une culture dont la prévision n'existe pas est laissée de côté.
	 */
	private static function fillCultivations(\structure\Structure $eStructure, \Collection $ccForecast, \Collection $cccCultivation): void {

		foreach($cccCultivation as $plantId => $ccCultivation) {

			foreach($ccCultivation as $unit => $cCultivation) {

				if(
					$ccForecast->offsetExists($plantId) === FALSE or
					$ccForecast[$plantId]->offsetExists($unit) === FALSE
				) {
					continue;
				}

				$eForecast = $ccForecast[$plantId][$unit];
				$eForecast['cCultivation'] = $cCultivation;
				$eForecast['harvestKept'] = self::calculateHarvestKept($cCultivation);

			}

		}

		$privateVatRate = self::getPrivateVatRate($eStructure, $eStructure->hasVat());

		foreach($ccForecast as $cForecast) {

			foreach($cForecast as $eForecast) {

				$eForecast['privateVatRate'] = $privateVatRate;
				$eForecast['area'] = round($eForecast['cCultivation']->reduce(fn($eCultivation, $n) => $n + ($eCultivation['series']['area'] ?? $eCultivation['series']['areaTarget'] ?? 0), 0));
				$eForecast['salesForecast'] = ($eForecast['quantity'] === NULL) ? 0.0 : $eForecast->getSales($eForecast['quantity'], $privateVatRate);
				$eForecast['salesSeries'] = $eForecast->getSales($eForecast['harvestKept'], $privateVatRate);
				$eForecast['withoutYield'] = $eForecast['cCultivation']->find(fn($eCultivation) => ForecastMonthLib::isWithoutYield($eCultivation, $eCultivation['yieldExpected']))->count();

				// Une série clôturée n'attend plus ni surface ni rendement : elle ne fait pas dire « au moins » à la part de l'objectif
				foreach($eForecast['cCultivation'] as $eCultivation) {
					$eCultivation['harvestMissing'] = ForecastMonthLib::isWithoutYield($eCultivation, $eCultivation->getHarvestExpectedOrTarget());
				}

			}

		}

		$cPlant = new \Collection();

		foreach($ccForecast as $plantId => $cForecast) {
			$cPlant[$plantId] = $cForecast->first()['plant'];
		}

		$storage = ForecastMonthLib::getStorage($eStructure, $cPlant);

		foreach($ccForecast as $plantId => $cForecast) {
			foreach($cForecast as $eForecast) {
				$eForecast['plant']['storageWeeks'] = $storage[$plantId];
			}
		}

		\series\CultivationLib::orderByPlant($ccForecast);

	}

	/**
	 * Le tri du tableau, lu de l'adresse : une colonne inconnue rend l'ordre par défaut, celui des espèces.
	 */
	public static function getSearch(?string $sort): \Search {

		return new \Search(sort: $sort)->validateSort(Forecast::SORTS, Forecast::SORT_DEFAULT);

	}

	/**
	 * Range les espèces d'après la colonne triée, chacune gardant ensemble les lignes de ses unités.
	 *
	 * - Les ventes et la surface s'additionnent entre les unités d'une espèce, qui est rangée par leur somme.
	 * - Un prix et un volume ne se comparent que dans une même unité : les espèces sont d'abord groupées par unité, dans
	 *   l'ordre du schéma (kg, pièce, botte), puis rangées par leur valeur. Ce groupement ne s'inverse pas avec le sens,
	 *   et une espèce à plusieurs unités compte pour la première qui porte une valeur.
	 * - Une espèce sans valeur dans la colonne reste en bas dans les deux sens.
	 * - À valeur égale, l'ordre des espèces.
	 */
	public static function sortPlants(\Collection $ccForecast, \Search $search): void {

		$sort = $search->buildSort();
		$property = array_key_first($sort);
		$sign = (first($sort) === SORT_DESC) ? -1 : 1;

		if($property === Forecast::SORT_DEFAULT) {

			// fillCultivations() a déjà rangé les espèces dans ce sens
			if($sign === -1) {
				$ccForecast->uksort(fn(int $first, int $second) => -1 * \L::getCollator()->compare(
					$ccForecast[$first]->first()['plant']['name'],
					$ccForecast[$second]->first()['plant']['name']
				));
			}

			return;

		}

		$keys = [];
		foreach($ccForecast as $plantId => $cForecast) {
			$keys[$plantId] = self::getSortKey($cForecast, $property);
		}

		$collator = \L::getCollator();

		$ccForecast->uksort(function(int $first, int $second) use($keys, $sign, $collator) {

			[$unitFirst, $valueFirst, $nameFirst] = $keys[$first];
			[$unitSecond, $valueSecond, $nameSecond] = $keys[$second];

			return (($valueFirst === NULL) <=> ($valueSecond === NULL))
				?: ($unitFirst <=> $unitSecond)
				?: ($sign * ($valueFirst <=> $valueSecond))
				?: $collator->compare($nameFirst, $nameSecond);

		});

	}

	/**
	 * Ce qui range une espèce dans une colonne : le rang de l'unité comparée (0 quand la colonne s'additionne), la valeur,
	 * NULL quand l'écran n'en montre aucune, et le nom de l'espèce.
	 *
	 * @return array{int, int|float|null, string}
	 */
	private static function getSortKey(\Collection $cForecast, string $property): array {

		$name = $cForecast->first()['plant']['name'];

		if(in_array($property, Forecast::SORTS_SUMMED, TRUE)) {

			$total = $cForecast->sum($property);

			return [0, ($total > 0) ? $total : NULL, $name];

		}

		foreach(Forecast::model()->getPropertyEnum('unit') as $rank => $unit) {

			if($cForecast->offsetExists($unit) === FALSE) {
				continue;
			}

			$value = $cForecast[$unit][$property];

			// Un prix ou un objectif de volume saisi à zéro s'affiche, une récolte nulle au plan ne s'affiche pas
			if($value !== NULL and ($value > 0 or $property !== 'harvestKept')) {
				return [$rank, $value, $name];
			}

		}

		return [0, NULL, $name];

	}

	/**
	 * La récolte que chaque culture d'une espèce garde au plan dans une unité (`series\Cultivation::getHarvestKept()`),
	 * posée sur la culture, et leur somme arrondie culture par culture : c'est le volume que la ligne de l'espèce
	 * valorise, et celui de la projection comptable (`\projection\SourceLib::getSeries()`). Une série clôturée n'y
	 * compte que pour ses semaines de récolte passées, comme dans les mois de la tête (`ForecastMonthLib`), où elle
	 * pesait moins que dans sa ligne (signalé le 2026-12-01) : sa récolte est déjà faite. Une récolte sans semaine de
	 * récolte prévue compte ici comme dans le total de la tête, qui la range hors de ses mois.
	 */
	public static function calculateHarvestKept(\Collection $cCultivation): float {

		$harvestKept = 0.0;

		foreach($cCultivation as $eCultivation) {
			$eCultivation['harvestKept'] = $eCultivation->getHarvestKept()['harvest'] ?? NULL;
			$harvestKept += round($eCultivation['harvestKept'] ?? 0);
		}

		return $harvestKept;

	}

	/**
	 * Les totaux de la saison, sur les colonnes du tableau qui s'additionnent : les ventes de l'objectif et celles du plan
	 * de culture. Les volumes ne se totalisent pas, une saison mêle des kilos, des bottes et des pièces, ni la surface, une
	 * série qui associe deux espèces portant la sienne sur chacune de leurs lignes.
	 *
	 * @return array{salesForecast: float, salesSeries: float}
	 */
	public static function getTotals(\Collection $ccForecast): array {

		$totals = ['salesForecast' => 0.0, 'salesSeries' => 0.0];

		foreach($ccForecast as $cForecast) {

			foreach($cForecast as $eForecast) {

				foreach($totals as $property => $total) {
					$totals[$property] = $total + $eForecast[$property];
				}

			}

		}

		return $totals;

	}

	/**
	 * Le taux qui ramène hors taxes les prix aux particuliers du prévisionnel des ventes, saisis TVA comprise : le taux
	 * réduit français, celui qu'un produit agricole reçoit à sa création en métropole, chez une structure redevable
	 * seulement, quels que soient sa zone et le taux par défaut de ses ventes (le prévisionnel ne porte que des légumes,
	 * décidé le 2026-12-02 ; le taux par défaut des ventes le donnait depuis le 2026-10-20). Zéro sinon. Le seul taux du
	 * prévisionnel : la Saisie, ses mois, son PDF et ses exports, le Réalisé et le prévisionnel financier de la
	 * comptabilité le lisent ici. `$eStructure` reste à la signature pour ses appelants et ne compte plus.
	 */
	public static function getPrivateVatRate(\structure\Structure $eStructure, ?bool $hasVat): float {

		if($hasVat !== TRUE) {
			return 0.0;
		}

		$zone = \product\ProductSetting::VAT_ZONE_FR;

		return \product\ProductSetting::getStartVatRate(\product\ProductSetting::getStartVatByZone($zone), $zone);

	}

	/**
	 * Le prévisionnel d'une saison, sans les lignes retirées (`hidden`) sauf `$withHidden` : l'écran, ses totaux, ses
	 * exports et le prévisionnel financier (`projection\SourceLib`) ne les comptent pas. Une ligne est une espèce dans
	 * une unité de vente, et les autres unités de l'espèce restent.
	 */
	public static function getReadOnlyByStructure(\structure\Structure $eStructure, int $season, ?array $select = NULL, bool $withHidden = FALSE): \Collection {

		return Forecast::model()
			->select($select ?? Forecast::getSelection())
			->whereStructure($eStructure)
			->whereSeason($season)
			->whereHidden(FALSE, if: $withHidden === FALSE)
			->getCollection(NULL, NULL, ['plant', 'unit']);

	}

	/**
	 * Les lignes retirées du prévisionnel d'une saison, par espèce puis par unité, dans l'ordre alphabétique des
	 * espèces.
	 */
	public static function getHidden(\structure\Structure $eStructure, int $season): \Collection {

		$collator = \L::getCollator(TRUE);

		return Forecast::model()
			->select([
				'id', 'season', 'unit',
				'plant' => ['name', 'fqn', 'vignette']
			])
			->whereStructure($eStructure)
			->whereSeason($season)
			->whereHidden(TRUE)
			->getCollection(NULL, NULL, ['plant', 'unit'])
			->sort(fn(\Collection $cForecastA, \Collection $cForecastB) => $collator->compare($cForecastA->first()['plant']['name'], $cForecastB->first()['plant']['name']));

	}

	/**
	 * Retire une ligne du prévisionnel de sa saison, ou l'y remet. Les autres unités de vente de l'espèce ne changent
	 * pas (décidé le 2026-12-02).
	 */
	public static function updateHidden(Forecast $e, bool $hidden): void {

		$e['hidden'] = $hidden;

		Forecast::model()
			->select('hidden')
			->update($e);

	}

	/**
	 * Les prévisionnels de la saison `$season` des structures de `$cStructure`, chaque structure lue dans sa base.
	 * Les lignes retirées (`hidden`) y restent : la mercuriale lit les prix déclarés, que le retrait n'efface pas.
	 */
	public static function getBySeasonAndStructures(int $season, \Collection $cStructure, array $properties): \Collection {

		$cForecast = new \Collection();

		$ccForecast = \structure\StructureLib::runByStructures($cStructure, fn(\structure\Structure $eStructure) => Forecast::model()
			->select($properties)
			->whereStructure($eStructure)
			->whereSeason($season)
			->getCollection());

		foreach($ccForecast as $cForecastStructure) {
			$cForecast->mergeCollection($cForecastStructure);
		}

		return $cForecast;

	}

	public static function countCultivations(Forecast $e): int {

		$e->expects(['structure', 'season', 'plant', 'unit']);

		return \series\Cultivation::model()
			->whereStructure($e['structure'])
			->whereSeason($e['season'])
			->wherePlant($e['plant'])
			->whereMainUnit($e['unit'])
			->count();

	}

	/**
	 * Les lignes que le formulaire d'une série montre sous chaque production (`\series\SeriesUi::getForecast()`) : chaque
	 * espèce de `$plants` dans les trois unités de vente, lignes retirées comprises, et une prévision neuve pour l'unité
	 * que la saison n'a pas. Une ligne retirée revient sans ses prix (retour 169). Chacune porte ses ventes et le taux que
	 * le panneau retire du prix aux particuliers.
	 *
	 * @return \Collection les prévisions, par espèce puis par unité
	 */
	public static function getForSeries(\series\Series $eSeries, array $plants): \Collection {

		$eSeries->expects(['structure', 'season']);

		$eStructure = $eSeries['structure'];
		$season = $eSeries['season'];

		$ccForecast = Forecast::model()
			->select(Forecast::getSelection())
			->whereStructure($eStructure)
			->whereSeason($season)
			->wherePlant('IN', $plants)
			->getCollection(NULL, NULL, ['plant', 'unit']);

		$privateVatRate = self::getPrivateVatRate($eStructure, $eStructure->hasVat());

		$ccForecastSeries = new \Collection();

		foreach($plants as $plant) {

			$cForecast = new \Collection();

			foreach([Forecast::KG, Forecast::BUNCH, Forecast::UNIT] as $unit) {

				$prices = [
					'privatePrice' => NULL,
					'privatePart' => Forecast::model()->getDefaultValue('privatePart'),
					'proPrice' => NULL,
					'proPart' => Forecast::model()->getDefaultValue('proPart'),
				];

				if($ccForecast->offsetExists($plant) and $ccForecast[$plant]->offsetExists($unit)) {

					$eForecast = $ccForecast[$plant][$unit];

					// Une ligne retirée se montre sans prix, mais garde sa répartition, que la série n'écrit pas et qui compte
					// ses ventes quand elle revient
					if($eForecast['hidden']) {
						$eForecast->merge(['privatePrice' => NULL, 'proPrice' => NULL]);
					}

				} else {

					$eForecast = new Forecast([
						'id' => NULL,
						'plant' => new Plant(['id' => $plant]),
						'unit' => $unit,
						'quantity' => NULL,
						'hidden' => FALSE
					] + $prices);

				}

				$eForecast['structure'] = $eStructure;
				$eForecast['season'] = $season;
				$eForecast['privateVatRate'] = $privateVatRate;
				$eForecast['salesForecast'] = ($eForecast['quantity'] === NULL) ? 0.0 : $eForecast->getSales($eForecast['quantity'], $privateVatRate);

				$cForecast[$unit] = $eForecast;

			}

			$ccForecastSeries[$plant] = $cForecast;

		}

		return $ccForecastSeries;

	}

	/**
	 * Pose sur chaque production du formulaire d'une série (`cForecast`) les lignes de son espèce dans les trois unités
	 * de vente (`getForSeries()`).
	 */
	public static function fillForSeries(\series\Series $eSeries, \Collection $cCultivation): void {

		$cCultivation->expects(['plant']);

		$plants = array_values(array_unique($cCultivation->getColumnCollection('plant')->getIds()));

		if($plants === []) {
			return;
		}

		$ccForecast = self::getForSeries($eSeries, $plants);

		foreach($cCultivation as $eCultivation) {
			$eCultivation['cForecast'] = $ccForecast[$eCultivation['plant']['id']];
		}

	}

	/**
	 * Les prix qu'une série pose sur la ligne de son espèce et de son unité de récolte, dans la transaction qui écrit la
	 * série (`\series\SeriesLib::createWithCultivations()`, `updateWithCultivations()`). La ligne se relit ici,
	 * verrouillée : une autre écriture a pu la créer ou la retirer depuis l'ouverture du formulaire. Une ligne retirée
	 * revient au prévisionnel. Le volume et la répartition, l'objectif de vente que la série ne montre pas, ne sont jamais
	 * écrits : une ligne créée prend la répartition par défaut, et `create()` n'est appelé que pour une ligne absente, car
	 * sur une ligne retirée il effacerait son volume. Sans aucun prix, seule une ligne au prévisionnel s'écrit.
	 */
	public static function updateFromSeries(Forecast $e): void {

		$e->expects(['structure', 'season', 'plant', 'unit', 'privatePrice', 'proPrice']);

		$priced = ($e['privatePrice'] !== NULL or $e['proPrice'] !== NULL);

		$eForecastCurrent = Forecast::model()
			->select(['id', 'hidden'])
			->whereStructure($e['structure'])
			->whereSeason($e['season'])
			->wherePlant($e['plant'])
			->whereUnit($e['unit'])
			->option('for-update')
			->get();

		if($priced === FALSE and ($eForecastCurrent->empty() or $eForecastCurrent['hidden'])) {
			return;
		}

		if($eForecastCurrent->empty()) {

			$e['quantity'] = NULL;
			$e['privatePart'] = Forecast::model()->getDefaultValue('privatePart');

			self::create($e);

			return;

		}

		$e['id'] = $eForecastCurrent['id'];

		self::update($e, ['privatePrice', 'proPrice']);

		if($eForecastCurrent['hidden']) {
			self::updateHidden($e, FALSE);
		}

	}

	/**
	 * Ajouter une ligne que la saison porte déjà, retirée, la remet au prévisionnel au lieu de la refuser en doublon
	 * (décidé le 2026-12-02). Elle prend le volume, les prix et la répartition du formulaire dès qu'un volume ou un
	 * prix y est saisi ; sinon elle revient telle qu'elle a été retirée, un formulaire laissé vide n'effaçant pas ses
	 * prix. Une ligne retirée d'une autre unité de l'espèce ne change pas.
	 */
	public static function create(Forecast $e): void {

		// La part des professionnels est le complément de celle des particuliers : l'ajout de l'écran ne poste que celle-ci,
		// comme le panneau d'une ligne, et l'API, qui poste les deux, les a vues se compléter (`Forecast::properties()`)
		$e['proPart'] = 100 - $e['privatePart'];

		$eForecastHidden = Forecast::model()
			->select('id')
			->whereStructure($e['structure'])
			->whereSeason($e['season'])
			->wherePlant($e['plant'])
			->whereUnit($e['unit'])
			->whereHidden(TRUE)
			->get();

		if($eForecastHidden->notEmpty()) {

			$e['id'] = $eForecastHidden['id'];
			$e['hidden'] = FALSE;

			$properties = ['hidden'];

			if($e['quantity'] !== NULL or $e['privatePrice'] !== NULL or $e['proPrice'] !== NULL) {
				$properties = array_merge($properties, self::getPropertiesUpdate());
			}

			Forecast::model()
				->select($properties)
				->update($e);

			return;

		}

		try {

			parent::create($e);

		} catch(\DuplicateException) {
			Forecast::fail('plant.duplicate');
		}

	}

	public static function update(Forecast $e, array $properties): void {

		if(in_array('proPart', $properties) === TRUE and in_array('privatePart', $properties) === FALSE) {

			$e['privatePart'] = 100 - $e['proPart'];
			$properties[] = 'privatePart';

		}

		if(in_array('privatePart', $properties) === TRUE and in_array('proPart', $properties) === FALSE) {

			$e['proPart'] = 100 - $e['privatePart'];
			$properties[] = 'proPart';

		}

		parent::update($e, $properties);

	}

	/**
	 * Le panneau d'une ligne enregistre en une fois sa prévision et la durée de conservation de son espèce : l'une
	 * sans l'autre laisserait un panneau à moitié enregistré.
	 */
	public static function updatePlant(Forecast $e, array $properties, Plant $ePlant, array $propertiesPlant): void {

		Forecast::model()->beginTransaction();

			self::update($e, $properties);

			if($propertiesPlant !== []) {
				PlantLib::update($ePlant, $propertiesPlant);
			}

		Forecast::model()->commit();

	}

	public static function delete(Forecast $e): void {

		$e->expects(['id']);

		if(self::countCultivations($e) > 0) {
			Forecast::fail('deleteUsed');
			return;
		}

		Forecast::model()->delete($e);

	}

	/**
	 * Écrit les prix repris des ventes (`ForecastPriceLib`) sur des prévisions de `ForecastPriceLib::getCandidates()`,
	 * `$properties` disant lesquels pour chacune (`[id => ['privatePrice', 'proPrice']]`), déjà passés par `build()`,
	 * et `$shown` les prix que le panneau affichait à son ouverture (`ForecastPriceLib::getPricesShown()`,
	 * `[id => ['privatePrice' => ?float, 'proPrice' => ?float]]`). L'écriture ne remplace que le prix affiché : celui
	 * qu'un autre geste a changé depuis l'ouverture du panneau reste le sien.
	 */
	public static function updatePrices(\structure\Structure $eStructure, int $season, \Collection $cForecast, array $properties, array $shown): void {

		Forecast::model()->beginTransaction();

			self::updateShown($eStructure, $season, $cForecast, array_values(ForecastPriceLib::PROPERTIES), $properties, $shown);

		Forecast::model()->commit();

	}

	/**
	 * Écrit la reprise du plan de paniers (`ForecastCompositionLib`) : `$cForecast` porte les lignes de
	 * `ForecastCompositionLib::getProposed()` retenues, par clé, leurs valeurs déjà passées par `build()`, `$properties`
	 * les valeurs postées de chacune (`[clé => ['quantity', 'privatePrice']]`) et `$shown` celles que le dialogue
	 * affichait (`ForecastCompositionLib::getValuesShown()`).
	 *
	 * Une ligne existante ne reçoit que les valeurs postées, à la place de la valeur affichée, comme la reprise des
	 * prix (`updatePrices()`). Une ligne à créer entre au prévisionnel avec ses valeurs, toutes ses ventes aux
	 * particuliers, après la copie de son espèce quand elle vient du référentiel : une copie par espèce, que ses
	 * unités partagent.
	 */
	public static function updateFromComposition(\structure\Structure $eStructure, int $season, \Collection $cForecast, array $properties, array $shown): void {

		$cForecastUpdate = new \Collection();
		$propertiesUpdate = [];
		$shownUpdate = [];

		foreach($cForecast as $key => $eForecast) {

			if($eForecast['id'] !== NULL) {
				$cForecastUpdate[$eForecast['id']] = $eForecast;
				$propertiesUpdate[$eForecast['id']] = $properties[$key];
				$shownUpdate[$eForecast['id']] = $shown[$key];
			}

		}

		// Une espèce de la structure, sans lien au référentiel, peut déjà porter le nom d'une espèce à recopier
		$namesCopied = [];

		foreach($cForecast as $key => $eForecast) {
			if($eForecast['id'] === NULL and $properties[$key] !== [] and $eForecast['plant']->empty()) {
				$namesCopied[] = $eForecast['ePlantReference']['name'];
			}
		}

		if($namesCopied !== []) {

			$ePlantTaken = Plant::model()
				->select('name')
				->whereStructure($eStructure)
				->whereName('IN', $namesCopied)
				->get();

			if($ePlantTaken->notEmpty()) {
				Forecast::fail('compositionPlant', ['name' => $ePlantTaken['name']]);
				return;
			}

		}

		// Une prévision refusée annule toute la reprise : aucune ligne n'entre à moitié
		$fw = new \FailWatch();

		Forecast::model()->beginTransaction();

			$plantsCopied = [];

			foreach($cForecast as $key => $eForecast) {

				if($eForecast['id'] !== NULL or $properties[$key] === []) {
					continue;
				}

				if($eForecast['plant']->empty()) {
					$plantsCopied[$eForecast['ePlantReference']['id']] ??= PlantLib::duplicateReference($eStructure, $eForecast['ePlantReference']);
					$eForecast['plant'] = $plantsCopied[$eForecast['ePlantReference']['id']];
				}

				// La prévision créée ne porte que les colonnes de la table, et une valeur que le formulaire n'a pas postée
				// reste vide
				$eForecastCreate = new Forecast($eForecast->extracts(['structure', 'season', 'plant', 'unit', 'privatePart', 'proPrice']));

				foreach(ForecastCompositionLib::PROPERTIES as $property) {
					$eForecastCreate[$property] = in_array($property, $properties[$key]) ? $eForecast[$property] : NULL;
				}

				self::create($eForecastCreate);

			}

			$fw->validate(onKo: fn() => Forecast::model()->rollBack());

			self::updateShown($eStructure, $season, $cForecastUpdate, ForecastCompositionLib::PROPERTIES, $propertiesUpdate, $shownUpdate);

		Forecast::model()->commit();

	}

	/**
	 * Écrit sur les prévisions `$cForecast`, indexées par id, les valeurs `$propertiesAll` que `$properties` retient pour
	 * chacune, à la seule condition que la base porte encore celle que `$shown` dit affichée : une valeur qu'un autre
	 * geste a changée depuis reste la sienne. Une valeur vide n'est pas écrite.
	 */
	private static function updateShown(\structure\Structure $eStructure, int $season, \Collection $cForecast, array $propertiesAll, array $properties, array $shown): void {

		$format = fn(string $property, int|float|string $value): string => ($property === 'quantity') ? (string)(int)$value : number_format((float)$value, 2, '.', '');

		foreach($propertiesAll as $property) {

			$cases = '';
			$ids = [];

			foreach($cForecast as $eForecast) {

				if(in_array($property, $properties[$eForecast['id']]) and $eForecast[$property] !== NULL) {

					$valueShown = $shown[$eForecast['id']][$property];

					$cases .= ' WHEN id = '.(int)$eForecast['id'].' AND '.$property.' <=> '.(($valueShown === NULL) ? 'NULL' : $format($property, $valueShown)).' THEN '.$format($property, $eForecast[$property]);
					$ids[] = $eForecast['id'];

				}

			}

			if($ids === []) {
				continue;
			}

			// Une écriture par valeur et non par prévision : une reprise en écrit jusqu'à deux par ligne du tableau
			Forecast::model()
				->whereStructure($eStructure)
				->whereSeason($season)
				->whereHidden(FALSE)
				->whereId('IN', $ids)
				->update([$property => new \Sql('CASE'.$cases.' ELSE '.$property.' END')]);

		}

	}

}
?>
