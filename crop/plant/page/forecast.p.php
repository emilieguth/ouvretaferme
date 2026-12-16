<?php
// Le prévisionnel de la saison tel qu'il est en base, et l'espèce d'un panneau, bornée à la structure et présente
// dans ce prévisionnel : rien n'y est créé, contrairement à l'ouverture de l'écran (`ForecastLib::getByStructure()`).
// Une ligne retirée (`hidden`) n'y est pas, sauf pour `$withHidden`, la seule lecture qui la remet.
$loadPlant = function($data, int $season, int $plant, bool $withHidden = FALSE): void {

	if($data->eStructure->conf(\map\Configuration::class)->checkSeason($season) === FALSE) {
		throw new NotExistsAction('Season '.$season);
	}

	$data->season = $season;
	$data->ePlant = \plant\PlantLib::getById($plant)->validateProperty('structure', $data->eStructure);
	$data->ePlant['structure'] = $data->eStructure;
	$data->ccForecast = \plant\ForecastLib::getReadOnlyWithCultivations($data->eStructure, $season, $withHidden);

	if($data->ccForecast->offsetExists($data->ePlant['id']) === FALSE) {
		throw new NotExistsAction('Plant '.$data->ePlant['id'].' in forecast '.$season);
	}

};

// La ligne d'un panneau ou d'un geste : l'espèce de `$loadPlant` dans une unité de vente, lue parmi les prévisions de
// la structure et de la saison. Une unité que l'espèce n'y porte pas n'est pas une ligne.
$loadForecast = function($data, int $season, int $plant, string $unit, bool $withHidden = FALSE) use($loadPlant): void {

	$loadPlant($data, $season, $plant, $withHidden);

	$cForecast = $data->ccForecast[$data->ePlant['id']];

	if($cForecast->offsetExists($unit) === FALSE) {
		throw new NotExistsAction('Plant '.$data->ePlant['id'].' unit in forecast '.$season);
	}

	$data->eForecast = $cForecast[$unit];
	$data->eForecast['structure'] = $data->eStructure;

};

new \plant\ForecastPage(function($data) {

		\structure\StructureLib::load($data)->validate('canAnalyzeProduction');

	})
	->getCreateElement(function($data) {
		return new \plant\Forecast([
			'structure' => $data->eStructure
		]);
	})
	// L'ajout porte les blocs du panneau d'une ligne (`ForecastUi::getPlantCard()`) : une prévision vide, aux valeurs que
	// la base poserait, ses ventes nulles et le taux que ses ventes retirent du prix aux particuliers
	->create(function($data) {

		$data->e->merge([
			'id' => NULL,
			'season' => GET('season', 'int'),
			'unit' => \plant\Forecast::KG,
			'quantity' => NULL,
			'privatePrice' => NULL,
			'privatePart' => \plant\Forecast::model()->getDefaultValue('privatePart'),
			'proPrice' => NULL,
			'proPart' => \plant\Forecast::model()->getDefaultValue('proPart'),
			'salesForecast' => 0.0,
			'privateVatRate' => \plant\ForecastLib::getPrivateVatRate($data->eStructure, $data->eStructure->hasVat())
		]);

		throw new ViewAction($data);

	})
	// Comme le panneau d'une ligne, l'ajout ne poste que la part des particuliers : celle des professionnels en est le
	// complément (`ForecastLib::create()`). La liste reste écrite en clair, où CreateOnceSentinel lit les colonnes de la
	// contrainte UNIQUE(structure, season, plant, unit) qui refuse un second envoi
	->doCreate(
		fn($data) => throw new ReloadAction('plant', 'Forecast::created'),
		propertiesCreate: ['season', 'plant', 'unit', 'quantity', 'privatePrice', 'privatePart', 'proPrice']
	)
	// Le tableau de la saison trié par une colonne, pour l'écran qui l'affiche déjà : rien n'y est créé
	->get('list', function($data) {

		$data->season = GET('season', 'int');

		if($data->eStructure->conf(\map\Configuration::class)->checkSeason($data->season) === FALSE) {
			throw new NotExistsAction('Season '.$data->season);
		}

		$data->ccForecast = \plant\ForecastLib::getReadOnlyWithCultivations($data->eStructure, $data->season);

		$data->search = \plant\ForecastLib::getSearch(GET('sort'));
		\plant\ForecastLib::sortPlants($data->ccForecast, $data->search);

		throw new ViewAction($data);

	})
	->get('plant', function($data) use($loadForecast) {

		$loadForecast($data, GET('season', 'int'), GET('plant', 'int'), GET('unit'));

		$data->ePlant['storageDefault'] = \plant\PlantLib::getStorageDefault($data->ePlant);

		throw new ViewAction($data);

	})
	// Les séries d'une espèce, en lecture : chaque valeur s'y écrit par l'écriture rapide de la série ou de la culture,
	// qui vérifie elle-même le droit d'écrire
	->get('series', function($data) use($loadPlant) {

		$loadPlant($data, GET('season', 'int'), GET('plant', 'int'));

		$data->cActionMain = \work\ActionLib::getMainByStructure($data->eStructure);

		throw new ViewAction($data);

	})
	// Le panneau d'une ligne (décidé le 2026-12-02) : la prévision écrite est celle que le serveur lit pour l'espèce,
	// l'unité et la saison, les autres unités de l'espèce ne sont pas touchées. Les parts aux professionnels sont le
	// complément de `privatePart` (`ForecastLib::update()`).
	->post('doUpdatePlant', function($data) use($loadForecast) {

		$data->eStructure->validate('canManage', 'acceptWrite');

		$loadForecast($data, POST('season', 'int'), POST('plant', 'int'), POST('unit'));

		$properties = ['quantity', 'privatePart', 'privatePrice', 'proPrice'];
		$propertiesPlant = [];

		$data->eForecast->validate('canWrite', 'acceptWrite');

		// Un POST qui ne porte pas la ligne n'écrit rien : la construire sans ses champs la viderait
		if(array_key_exists($data->eForecast['id'], POST('quantity', 'array', [])) === FALSE) {
			throw new NotExpectedAction('Forecast '.$data->eForecast['id'].' not posted');
		}

		$fw = new FailWatch();

		$data->eForecast->buildIndex($properties, $_POST, $data->eForecast['id']);

		if(post_exists('storage') and $data->ePlant->canUpdate()) {
			$data->ePlant->build(['storage'], $_POST);
			$propertiesPlant[] = 'storage';
		}

		$fw->validate();

		\plant\ForecastLib::updatePlant($data->eForecast, $properties, $data->ePlant, $propertiesPlant);

		$fw->validate();

		[$data->ccForecast, $data->month, $data->monthTotals] = \plant\ForecastLib::getRefresh($data->eStructure, $data->season);

		throw new ViewAction($data);

	})
	// Les prix de la saison que les ventes de l'année d'avant peuvent remplir ou remplacer : le panneau est celui d'une
	// écriture, il ne s'ouvre qu'à qui peut la faire
	->get('prices', function($data) {

		$data->eStructure->validate('canManage', 'acceptWrite');

		$data->season = GET('season', 'int');

		if($data->eStructure->conf(\map\Configuration::class)->checkSeason($data->season) === FALSE) {
			throw new NotExistsAction('Season '.$data->season);
		}

		$data->cForecast = \plant\ForecastPriceLib::getSold($data->eStructure, $data->season);

		throw new ViewAction($data);

	})
	// Les prévisions écrites sont celles que le serveur lit pour la structure et la saison, parmi les cochées : un
	// identifiant posté qui n'en est pas n'est jamais lu, et une ligne masquée non plus. Un prix posté remplace le prix
	// que le panneau affichait, vide ou saisi, et seulement lui.
	->post('doUpdatePrices', function($data) {

		$data->eStructure->validate('canManage', 'acceptWrite');

		$data->season = POST('season', 'int');

		if($data->eStructure->conf(\map\Configuration::class)->checkSeason($data->season) === FALSE) {
			throw new NotExistsAction('Season '.$data->season);
		}

		$selected = array_map(intval(...), array_filter(POST('forecasts', 'array', []), is_scalar(...)));
		$cForecast = \plant\ForecastPriceLib::getCandidates($data->eStructure, $data->season)->find(fn($eForecast) => in_array($eForecast['id'], $selected, TRUE));

		$fw = new FailWatch();

		$properties = [];
		$shown = [];

		foreach($cForecast as $eForecast) {

			$eForecast['structure'] = $data->eStructure;
			$eForecast->validate('canWrite', 'acceptWrite');

			$properties[$eForecast['id']] = \plant\ForecastPriceLib::getPropertiesPosted($eForecast, $_POST);
			$shown[$eForecast['id']] = \plant\ForecastPriceLib::getPricesShown($eForecast, $_POST);

			$eForecast->buildIndex($properties[$eForecast['id']], $_POST, $eForecast['id']);

		}

		if(array_filter($properties) === []) {
			\plant\Forecast::fail('pricesEmpty');
		}

		$fw->validate();

		\plant\ForecastLib::updatePrices($data->eStructure, $data->season, $cForecast, $properties, $shown);

		throw new ReloadAction('plant', 'Forecast::pricesUpdated');

	})
	// Les volumes et les prix que le plan de paniers de la saison donne au prévisionnel : comme celui des prix, le
	// dialogue ne s'ouvre qu'à qui peut écrire, et seulement sur le plan de la structure quand il compose cette saison
	->get('composition', function($data) {

		$data->eStructure->validate('canManage', 'acceptWrite');

		$data->season = GET('season', 'int');

		if($data->eStructure->conf(\map\Configuration::class)->checkSeason($data->season) === FALSE) {
			throw new NotExistsAction('Season '.$data->season);
		}

		$eCompositionPlan = \plant\ForecastCompositionLib::getPlan($data->eStructure, $data->season);

		if($eCompositionPlan->empty()) {
			throw new NotExistsAction('Composition plan for season '.$data->season);
		}

		$data->cForecast = \plant\ForecastCompositionLib::getProposed($data->eStructure, $data->season, \plant\ForecastCompositionLib::getServed($data->eStructure, $eCompositionPlan));

		throw new ViewAction($data);

	})
	// Les lignes écrites sont celles que le serveur relit du plan au moment de l'écriture, parmi les cochées : une clé
	// postée qui n'en est pas une n'est jamais lue, ni une ligne masquée. Une valeur postée remplace la valeur que le
	// dialogue affichait, et seulement elle ; une ligne absente du prévisionnel y entre.
	->post('doUpdateComposition', function($data) {

		$data->eStructure->validate('canManage', 'acceptWrite');

		$data->season = POST('season', 'int');

		if($data->eStructure->conf(\map\Configuration::class)->checkSeason($data->season) === FALSE) {
			throw new NotExistsAction('Season '.$data->season);
		}

		$eCompositionPlan = \plant\ForecastCompositionLib::getPlan($data->eStructure, $data->season);

		if($eCompositionPlan->empty()) {
			throw new NotExistsAction('Composition plan for season '.$data->season);
		}

		$selected = array_filter(POST('forecasts', 'array', []), is_string(...));
		$cForecastProposed = \plant\ForecastCompositionLib::getProposed($data->eStructure, $data->season, \plant\ForecastCompositionLib::getServed($data->eStructure, $eCompositionPlan));

		$cForecast = new Collection();

		foreach($cForecastProposed as $key => $eForecast) {
			if(in_array($key, $selected, TRUE)) {
				$cForecast[$key] = $eForecast;
			}
		}

		$fw = new FailWatch();

		$properties = [];
		$shown = [];

		foreach($cForecast as $key => $eForecast) {

			$eForecast->validate('canWrite', 'acceptWrite');

			$properties[$key] = \plant\ForecastCompositionLib::getPropertiesPosted($key, $_POST);
			$shown[$key] = \plant\ForecastCompositionLib::getValuesShown($key, $_POST);

			$eForecast->buildIndex($properties[$key], $_POST, $key);

		}

		if(array_filter($properties) === []) {
			\plant\Forecast::fail('compositionEmpty');
		}

		$fw->validate();

		\plant\ForecastLib::updateFromComposition($data->eStructure, $data->season, $cForecast, $properties, $shown);

		$fw->validate();

		throw new ReloadAction('plant', 'Forecast::compositionUpdated');

	})
	// Retirer une ligne de la saison et l'y remettre (`hidden`) ne valent que pour elle, les autres unités de l'espèce
	// restent (décidé le 2026-12-02) ; l'écran entier change, de la tête aux totaux
	->post('doHide', function($data) use($loadForecast) {

		$data->eStructure->validate('canManage', 'acceptWrite');

		$loadForecast($data, POST('season', 'int'), POST('plant', 'int'), POST('unit'));

		\plant\ForecastLib::updateHidden($data->eForecast, TRUE);

		throw new ReloadAction('plant', 'Forecast::hidden');

	})
	->post('doShow', function($data) use($loadForecast) {

		$data->eStructure->validate('canManage', 'acceptWrite');

		$loadForecast($data, POST('season', 'int'), POST('plant', 'int'), POST('unit'), withHidden: TRUE);

		\plant\ForecastLib::updateHidden($data->eForecast, FALSE);

		throw new ReloadAction('plant', 'Forecast::shown');

	});

// La part d'une prévision, tirée dans le tableau : la prévision est lue dans la structure, et seule sa part aux
// particuliers est construite ; celle aux professionnels en est le complément (`ForecastLib::update()`). La réponse
// rend l'espèce entière, lue sur la saison de la prévision.
new \plant\ForecastPage(function($data) {

		\structure\StructureLib::load($data)->validate('canAnalyzeProduction');

	})
	->getElement(function($data) {

		$eForecast = \plant\Forecast::model()
			->select(\plant\Forecast::getSelection())
			->whereStructure($data->eStructure)
			->whereId(POST('id', 'int'))
			->whereHidden(FALSE)
			->get();

		if($eForecast->notEmpty()) {
			$eForecast['structure'] = $data->eStructure;
		}

		return $eForecast;

	})
	->doUpdateProperties('doUpdatePart', ['privatePart'], function($data) {

		$data->season = $data->e['season'];
		$data->ePlant = \plant\PlantLib::getById($data->e['plant']['id']);

		[$data->ccForecast, $data->month, $data->monthTotals] = \plant\ForecastLib::getRefresh($data->eStructure, $data->season);

		throw new ViewAction($data);

	}, validate: ['canWrite', 'acceptWrite']);

new \plant\ForecastPage(fn($data) => \structure\StructureLib::load($data))
	->doDelete(fn($data) => throw new ReloadAction('plant', 'Forecast::deleted'));
?>
