<?php
new AdaptativeView('create', function($data, PanelTemplate $t) {

	return new \structure\StructureUi()->create($data->e);

});

new AdaptativeView('createRefused', function($data, BaseTemplate $t) {

	$t->title = match($data->e['type']) {
		\structure\Structure::AMAP => s("Créer une AMAP"),
		\structure\Structure::COMMUNITY => match($data->e['communityType']) {
			\structure\Structure::NETWORK => s("Créer un réseau d'accompagnement"),
			\structure\Structure::EDUCATION => s("Créer un groupe de formation")
		}
	};

	echo new \structure\StructureUi()->getCreateRefused($data->e);

});

new AdaptativeView('start', function($data, BaseTemplate $t) {

	$t->title = s("Bienvenue sur {value}", $data->e['name']);

	// La question porte déjà le nom de la structure sous son logo.
	$t->header = '';

	echo new \structure\StructureUi()->getStarted($data->e);

});

new AdaptativeView('updateProfile', function($data, DynamicTemplate $t) {

	$t->title = s("Le profil public de {value}", $data->e['name']);

	if($t instanceof StructureTemplate) {
		$t->nav = 'structure';
		$t->subNav = 'profile';
	}

	// Une AMAP n'a pas de fiche publique (`acceptReadProfile()`), donc pas de page Profil dans ses
	// Paramètres : l'adresse ouverte à la main s'y range sans en marquer aucune.
	if($t instanceof AmapTemplate) {
		$t->nav = 'settings';
	}

	$t->mainTitle = \main\DesignUi::getPageHeader(
		s("Profil"),
		create: '<a href="'.\structure\StructureUi::urlStructureProfileEdit($data->e).'" class="btn btn-secondary">'.\Asset::icon('pencil-fill').' '.s("Modifier le profil").'</a>'
	);

	echo new \structure\StructureUi()->updateProfile($data->e, $data->eSystem, $data->cProduction, $data->properties);

});

new AdaptativeView('updateProfileEdit', function($data, DynamicTemplate $t) {

	$t->title = s("Modifier le profil public de {value}", $data->e['name']);

	if($t instanceof StructureTemplate) {
		$t->nav = 'structure';
		$t->subNav = 'profile';
	}

	if($t instanceof AmapTemplate) {
		$t->nav = 'settings';
	}

	$t->mainTitle = \main\DesignUi::getPageHeader(s("Modifier le profil"));

	echo new \structure\StructureUi()->updateProfileForm($data->e, $data->properties, '/structure/structure:doUpdateProfile');

});

new AdaptativeView('update', function($data, DynamicTemplate $t) {

	if($t instanceof StructureTemplate) {
		$t->nav = 'structure';
		$t->subNav = 'general';
	}

	if($t instanceof CommunityCommonTemplate) {
		$t->tab = 'settings';
	}

	if($t instanceof AmapTemplate) {
		$t->nav = 'settings';
		$t->subNav = 'general';
	}

	if($data->e->isAmap() or $data->e->isCommunity()) {
		$t->title = \structure\StructureUi::getSettingsGeneralName($data->e);
	} else {
		$t->title = s("Le paramétrage de {value}", $data->e['name']);
	}

	// Le profil d'une AMAP s'ouvre depuis sa page Paramètres, et y ramène.
	$back = $data->e->isAmap() ? \structure\StructureUi::urlAmapSettings($data->e) : '';
	$backLabel = $data->e->isAmap() ? s("Paramètres") : '';

	if($data->eStructure->isVerifiedCountry() === FALSE) {

		$t->mainTitle = \main\DesignUi::getPageHeader(\structure\StructureUi::getSettingsGeneralName($data->e), back: $back, backLabel: $backLabel, level: $t->getTitleLevel());

		echo new \structure\StructureUi()->getLegalForm($data->e, onlyCountry: TRUE);

	} else if($t instanceof CommunityCommonTemplate) {

		// La bande de l'écran porte le titre, les liens qui qualifient toute l'administration et les
		// onglets, dont les panneaux restent dans le corps.
		$class = \structure\StructureUi::getClass($data->e);
		$update = new $class()->getUpdateTabs($data->e);

		$t->mainTitle = \main\DesignUi::getPageHeader(\structure\StructureUi::getSettingsGeneralName($data->e), tools: new \structure\StructureUi()->getUpdateTools($data->e), level: $t->getTitleLevel());
		$t->mainTabs = $update['items'];
		$t->mainTabsAttributes = $update['attributes'];
		$t->mainTabsFold = TRUE;

		echo $update['panels'];

	} else {

		$t->mainTitle = \main\DesignUi::getPageHeader(\structure\StructureUi::getSettingsGeneralName($data->e), back: $back, backLabel: $backLabel, level: $t->getTitleLevel());

		echo new \structure\StructureUi()->update($data->e);

	}

});

new AdaptativeView('updateLegal', function($data, PanelTemplate $t) {

	return new \structure\StructureUi()->updateLegal($data->e, $data->origin, $data->legalDefaults);

});

new AdaptativeView('breakClose', function($data, PanelTemplate $t) {

	return new \structure\StructureAmapUi()->breakClose($data->e);

});

new AdaptativeView('export', function($data, StructureTemplate $t) {

	$t->title = s("Les exports de {value}", $data->e['name']);

	$t->nav = 'data';
	$t->subNav = 'export';

	$t->mainTitle = \main\DesignUi::getPageHeader(s("Exporter les données"));
	
	echo new \structure\StructureUi()->export($data->e, $data->year, $data->yearFirst);

	if($data->ePortabilityRequest->notEmpty()) {
		echo new \portability\RequestUi()->export($data->ePortabilityRequest);
	}

});

new AdaptativeView('import', function($data, StructureTemplate $t) {

	$t->title = s("Les imports de {value}", $data->e['name']);

	$t->nav = 'data';
	$t->subNav = 'import';

	$t->mainTitle = \main\DesignUi::getPageHeader(s("Importer des données"));

	echo new \structure\StructureUi()->import($data->e);

});

new JsonView('weatherDay', function($data, AjaxTemplate $t) {

	// `NULL` ne dit qu'une chose : le cache a expiré entre l'affichage et le clic. Le menu reste alors tel
	// quel plutôt que de perdre sa météo sous le geste, comme au choix du modèle (`member.v.php`).
	if($data->weather !== NULL) {

		$selector = '#'.\dashboard\DashboardUi::getBlockId('structure-weather');

		// Toute la météo et non le seul jour : le menu du modèle porte le jour ouvert (L159).
		$t->qs($selector.' > .structure-weather')
			->outerHtml(new \structure\DashboardUi()->render('structure-weather', $data->e, $data->weather));

		// Au pied du menu, sur un écran peu haut, le jour s'ouvre sous le bord : sans ce défilement, le clic
		// semble sans effet. `nearest` ne bouge rien quand le détail est déjà en vue.
		if($data->weather['day'] !== NULL) {
			$t->qs($selector.' .structure-weather-hours')->scrollTo('nearest', 'smooth');
		}

	}

});

new JsonView('vatZone', function($data, AjaxTemplate $t) {

	$t->qs('#structure-vat-zone')->innerHtml($data->vatZoneChange === [] ? '' : new \product\VatZoneUi()->getWarning($data->vatZoneChange));

});

new AdaptativeView('/ferme/{id}/meteo', function($data, StructureTemplate $t) {

	$t->title = s("Météo");
	$t->canonical = \structure\WeatherUi::url($data->eStructure);
	// Sous Bureau, où vit la météo du menu, sans entrée à choisir.
	$t->homeNav = 'weather';
	$t->template .= ' structure-weather ';

	$t->mainTitle = \main\DesignUi::getPageHeader($t->title);

	echo new \structure\WeatherUi()->getPage($data->eStructure, $data->weather);

});

new JsonView('weatherOpen', function($data, AjaxTemplate $t) {

	// `NULL` ne dit qu'une chose : le cache a expiré entre l'affichage et le clic, et la page reste telle
	// quelle, comme au menu (`weatherDay`). Le tracé ne bouge pas, ce qui garde la période où elle a
	// défilé : seuls le jour cerné, son détail et le jour que porte le menu du modèle se remplacent.
	if($data->weather !== NULL) {

		$weatherUi = new \structure\WeatherUi();

		$t->qs('#structure-weather-page .structure-weather-period-models')->outerHtml($weatherUi->getModels($data->weather));
		$t->qs('#structure-weather-page .structure-weather-period-days')->outerHtml($weatherUi->getDays($data->e, $data->weather));
		$t->qs('#structure-weather-page > .structure-weather-open')->outerHtml($weatherUi->getOpen($data->e, $data->weather));

	}

});
