<?php
/**
 * L'accueil d'un membre dans une structure, la route qui remplit l'emplacement d'un bloc en décalé, celle
 * qui remplit d'un coup ceux d'un même rendu, les deux qui remplissent le groupe Bureau du menu
 * (« Les nouveautés », puis la météo), celle de la page « Les nouveautés » et celle du panneau
 * « Choisir » d'un bloc.
 *
 * Les sept routes ne lisent qu'en GET et n'écrivent rien : l'accueil est la page où l'on arrive, elle
 * ne peut pas créer ce qu'elle affiche. Toutes s'ouvrent à `canRead()`, qui est plus large que le
 * membre : il couvre aussi `canSchool()` et le partage de communauté, si bien que
 * `/ferme/<école>/accueil` répond à tout utilisateur connecté. L'écran ne montre de lui-même que le jour
 * et la semaine ; **tout le reste est porté par la déclaration de chaque bloc**, dont le `right`
 * vaut `canRead` par défaut : un bloc qui n'est pas pour tout le monde nomme son droit.
 *
 * L'accueil **rend** l'écran, il ne redirige jamais : une redirection vers un écran qui renverrait un
 * jour vers l'accueil ferait tourner en rond une structure neuve.
 *
 * Hors de l'offre qui l'ouvre (`DashboardLib::getLockOffer()`, L170), l'accueil rend sa tête et la carte de
 * l'offre, et les routes de ses blocs refusent. Celles du groupe Bureau restent ouvertes : le menu ne change pas.
 */
new \structure\StructurePage()
	->read('/ferme/{id}/accueil', function($data) {

		$data->eStructure = $data->e;

		if(\dashboard\DashboardSetting::isEnabled($data->eStructure) === FALSE) {
			throw new NotExpectedAction('Dashboard is closed for this structure');
		}

		$data->today = \dashboard\DashboardLib::getToday();

		// Les blocs et les pièces du poste se rangent d'après les mêmes réglages du membre, lus une fois
		$preferences = \dashboard\PreferenceLib::getByMember($data->eStructure);

		// Hors de l'offre, la tête et le menu restent, et l'offre se pose sur la forme des colonnes (L170) : ni
		// la file ni les blocs ne se lisent.
		$data->featureOffer = \dashboard\DashboardLib::getLockOffer($data->eStructure, \structure\Structure::FEATURE_DASHBOARD, withTrial: $data->eStructure->canManage());

		// Le groupe Bureau du menu se rend ici avec « Les nouveautés » et la météo, sans aller-retour : c'est
		// l'écran où on les regarde. La météo se lit avec les emplacements du tableau, en un seul appel.
		$homeSlots = [\dashboard\DashboardSetting::WEATHER => TRUE];

		if($data->featureOffer !== []) {

			$contributions = \dashboard\DashboardLib::loadContributions($data->eStructure, slots: [\dashboard\DashboardSetting::WEATHER, \dashboard\DashboardSetting::SHORTCUT], preferences: $preferences);

		} else {

			$data->blocks = \dashboard\DashboardLib::load($data->eStructure, preferences: $preferences);
			$data->titles = \dashboard\PreferenceColumnLib::getByMember($data->eStructure);

			$contributions = \dashboard\DashboardLib::loadContributions($data->eStructure, slots: [\dashboard\DashboardSetting::WEATHER, \dashboard\DashboardSetting::SHORTCUT, \dashboard\DashboardSetting::QUEUE], preferences: $preferences);

			$data->queue = \dashboard\DashboardLib::getQueue($data->eStructure, $preferences);
			$data->isOpening = \dashboard\DashboardLib::isOpening($data->eStructure, \structure\Structure::FEATURE_DASHBOARD);

			// Une structure qui n'utilise encore rien est accueillie et invitée d'abord à choisir ce qu'elle essaie
			// (retours du 31/10/2026). La bienvenue renvoie aux cartes de « À essayer », que seul voit qui peut
			// ouvrir une fonctionnalité.
			$data->hasWelcome = ($data->eStructure->countStartedFeatures() === 0 and $data->eStructure->assertStartedFeatures());

		}

		$data->contributions = array_diff_key($contributions, $homeSlots);
		$data->home = array_intersect_key($contributions, $homeSlots);
		$data->hasNews = \dashboard\DashboardLib::hasNews($data->eStructure);

		// L'équipe ne monte que sur l'accueil ouvert : hors de l'offre, la tête n'a pas de personnages (L198)
		if($data->featureOffer === [] and \dashboard\DashboardSetting::isTeam($data->eStructure)) {
			$data->team = \dashboard\DashboardLib::getTeam($data->eStructure, $data->eUserOnline, $data->hasAvatar, $data->eStructure->canPlanningLimited());
		} else {
			$data->team = [];
		}

		throw new ViewAction($data);

	})
	->read('/ferme/{id}/accueil/bloc/{name}', function($data) {

		$data->eStructure = $data->e;

		\structure\StructureLib::connectDatabase($data->eStructure);

		if(
			\dashboard\DashboardSetting::isEnabled($data->eStructure) === FALSE or
			\dashboard\DashboardLib::getLockOffer($data->eStructure, \structure\Structure::FEATURE_DASHBOARD) !== []
		) {
			throw new NotExpectedAction('Dashboard is closed for this structure');
		}

		$data->block = GET('name');

		// L'inventaire des blocs est le même pour tout le parc : le refuser ici ne dit rien de cette
		// structure. Ce qu'elle voit, elle, se règle plus bas, par le retrait du nœud.
		if(\dashboard\DashboardLib::hasBlock($data->block) === FALSE) {
			throw new NotExistsAction('Unknown block');
		}

		// Un bloc que cette structure ne voit pas et un bloc sans rien à dire rendent tous deux NULL, et
		// la vue retire alors le nœud : un 404 ferait tomber la réponse dans `Ajax.Query.ko()`, qui
		// laisserait la carte titrée vide à l'écran et un bandeau d'erreur plein écran en dev.
		// Ce sur quoi le bloc se centre, transporté sans être interprété : le socle ne sait pas ce que
		// cette chaîne veut dire, et c'est le `load()` du package qui la lit, la vérifie contre ce qu'il
		// offre et retombe sur son défaut. Une valeur inventée par un tiers ne peut donc rien ouvrir que
		// le bloc n'ouvre déjà. Absent, il vaut `NULL` et non `''` : la clé de cache n'a de suffixe que pour
		// un centrage (`getCacheKey()`), et qui l'oublie la reconstruit sans.
		//
		// `setting` vient de l'emplacement que l'accueil en réglage a posé : le bloc revient alors avec
		// ses contrôles, et en cadre titré plutôt que retiré quand il n'a rien à dire.
		$data->setting = GET('setting', 'bool');
		$data->entry = \dashboard\DashboardLib::loadBlock($data->eStructure, $data->block, GET('focus', '?string'), $data->setting);

		throw new ViewAction($data);

	})
	/**
	 * Les blocs en décalé qu'un même rendu de l'accueil a posés en emplacements, en une requête (L155) :
	 * chaque requête paie l'amorçage de la structure, du membre et de la session, qui pesait plus que la
	 * donnée de la plupart des blocs. Les réponses sont celles de la route d'un bloc, sans centrage :
	 * un emplacement n'en porte pas. Un bloc qui lève fait tomber la réponse entière, et `blocks.js`
	 * redemande alors chaque emplacement par la route d'un bloc.
	 */
	->read('/ferme/{id}/accueil/blocs', function($data) {

		$data->eStructure = $data->e;

		\structure\StructureLib::connectDatabase($data->eStructure);

		if(
			\dashboard\DashboardSetting::isEnabled($data->eStructure) === FALSE or
			\dashboard\DashboardLib::getLockOffer($data->eStructure, \structure\Structure::FEATURE_DASHBOARD) !== []
		) {
			throw new NotExpectedAction('Dashboard is closed for this structure');
		}

		// Un nom inconnu se tait ici, au lieu du 404 de la route d'un bloc : il ferait tomber la réponse
		// entière, et laisserait vides les emplacements des noms reconnus.
		$blocks = array_unique(array_filter(GET('blocks', 'array'), fn($block) => is_string($block) and \dashboard\DashboardLib::hasBlock($block)));

		$data->setting = GET('setting', 'bool');

		$preferences = \dashboard\PreferenceLib::getByMember($data->eStructure);

		$data->entries = [];

		foreach($blocks as $block) {
			$data->entries[$block] = \dashboard\DashboardLib::loadBlock($data->eStructure, $block, setting: $data->setting, preferences: $preferences);
		}

		throw new ViewAction($data);

	})
	/**
	 * « Les nouveautés » dans le groupe Bureau du menu, qu'un écran qui ne lit pas les nouvelles demande au
	 * premier passage sur l'univers (`pilotage.js`) : le gabarit rend le panneau sur chaque page de
	 * structure, et lire le blog à chaque page le ferait payer à tous les écrans. Même barrière que
	 * l'onglet qui l'ouvre (`StructureTemplate::hasHome()`).
	 */
	->read('/ferme/{id}/accueil/pilotage', function($data) {

		$data->eStructure = $data->e;

		if(\dashboard\DashboardSetting::isEnabled($data->eStructure) === FALSE) {
			throw new NotExpectedAction('Pilotage is closed for this structure');
		}

		$data->hasNews = \dashboard\DashboardLib::hasNews($data->eStructure);

		throw new ViewAction($data);

	})
	/**
	 * La météo du groupe Bureau, au même régime que « Les nouveautés » et pour la même raison : la
	 * prévision coûte des requêtes que tous les écrans paieraient. Une route à
	 * part et non la précédente, parce que la page « Les nouveautés » rend les nouvelles sans la météo : une
	 * route commune relirait le blog pour rien.
	 */
	->read('/ferme/{id}/accueil/menu', function($data) {

		$data->eStructure = $data->e;

		if(\dashboard\DashboardSetting::isEnabled($data->eStructure) === FALSE) {
			throw new NotExpectedAction('Home is closed for this structure');
		}

		$data->home = \dashboard\DashboardLib::loadHome($data->eStructure);

		throw new ViewAction($data);

	})
	/**
	 * La page « Les nouveautés », que l'entrée du groupe Bureau ouvre : même barrière que l'onglet qui la
	 * porte. L'entrée ne paraît que s'il y a une nouvelle, mais l'adresse se garde et se recharge : le
	 * blog qui se tait entre-temps laisse donc une page vide, pas un refus.
	 */
	->read('/ferme/{id}/accueil/nouveau', function($data) {

		$data->eStructure = $data->e;

		\structure\StructureLib::connectDatabase($data->eStructure);

		if(\dashboard\DashboardSetting::isEnabled($data->eStructure) === FALSE) {
			throw new NotExpectedAction('Pilotage is closed for this structure');
		}

		$data->news = \dashboard\DashboardLib::loadNews($data->eStructure);
		$data->hasNews = ($data->news !== []);
		$data->newsUrls = \dashboard\DashboardLib::loadNewsUrls($data->eStructure);

		throw new ViewAction($data);

	})
	/**
	 * Le panneau du « Choisir » d'un bloc. Il ne fait que lire : le choix s'écrit par une route du
	 * package qui apporte le bloc, seul à savoir ce qu'il règle et où il le range.
	 */
	->read('/ferme/{id}/accueil/choisir/{name}', function($data) {

		$data->eStructure = $data->e;

		// Avant le choix d'un bloc, qui se lit dans les tables de la structure (les actions suivies du bloc de la semaine)
		\structure\StructureLib::connectDatabase($data->eStructure);

		if(
			\dashboard\DashboardSetting::isEnabled($data->eStructure) === FALSE or
			\dashboard\DashboardLib::getLockOffer($data->eStructure, \structure\Structure::FEATURE_DASHBOARD) !== []
		) {
			throw new NotExpectedAction('Dashboard is closed for this structure');
		}

		$data->block = GET('name');

		$data->choice = \dashboard\DashboardLib::loadChoice($data->eStructure, $data->block);

		if($data->choice === NULL) {
			throw new NotExpectedAction('Nothing to choose');
		}

		throw new ViewAction($data);

	});
?>
