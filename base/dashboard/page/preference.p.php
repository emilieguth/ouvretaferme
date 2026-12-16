<?php
/**
 * L'accueil en réglage, et les deux gestes qu'il porte (L43, piste « Réglé sur place, depuis la
 * roue », tranchée le 2026-10-12).
 *
 * Le réglage est une page et non un état de l'accueil : l'accueil ordinaire ne rend ni poignée ni
 * interrupteur et ne lit rien de plus, et le réglage se recharge par son adresse. Il est l'accueil
 * lui-même, à ceci près que les pièces éteintes y gardent leur place, réduites à leur titre.
 *
 * Deux objets de page, parce que deux modules sont en jeu et que ce ne sont pas les mêmes droits. La
 * lecture du réglage est une lecture de la **structure** : `StructurePage` et son `canRead` par
 * défaut. Les deux gestes écrivent une **préférence**, et portent donc la paire de `Preference`,
 * dont `canWrite()` pèse à la fois la propriété de la ligne et l'accès à la structure postée.
 *
 * Aucune de ces actions ne lit l'identité dans le formulaire : `PreferenceLib` borne chacune de
 * ses requêtes par `whereUser(\user\ConnectionLib::getOnline())`, donc un `user` posté ne désignerait
 * rien. C'est la structure qui vient du formulaire, et c'est `canWrite()` qui la pèse.
 *
 * Chaque geste ne renvoie que ce qui change : le bloc touché, la rangée des raccourcis de la tête, les
 * colonnes qu'un bloc quitte et rejoint, ou le titre d'une colonne renommée.
 * Les univers ne s'y règlent plus, ni allumés ni rangés : ils gardent l'ordre de
 * `DashboardSetting::SECTIONS` (retours du 01/11/2026).
 */
new \structure\StructurePage()
	->read('/ferme/{id}/accueil/personnaliser', function($data) {

		$data->eStructure = $data->e;

		\structure\StructureLib::connectDatabase($data->eStructure);

		if(
			\dashboard\DashboardSetting::isEnabled($data->eStructure) === FALSE or
			\dashboard\DashboardLib::getLockOffer($data->eStructure, \structure\Structure::FEATURE_DASHBOARD) !== []
		) {
			throw new NotExpectedAction('Dashboard is closed for this structure');
		}

		$data->today = \dashboard\DashboardLib::getToday();

		$preferences = \dashboard\PreferenceLib::getByMember($data->eStructure);

		$data->blocks = \dashboard\DashboardLib::load($data->eStructure, setting: TRUE, preferences: $preferences);
		$data->titles = \dashboard\PreferenceColumnLib::getByMember($data->eStructure);
		// La météo reste au menu, que le réglage lit plus bas comme l'accueil.
		$data->contributions = \dashboard\DashboardLib::loadContributions($data->eStructure, slots: [\dashboard\DashboardSetting::SHORTCUT, \dashboard\DashboardSetting::QUEUE], preferences: $preferences);
		$data->queue = \dashboard\DashboardLib::getQueue($data->eStructure, $preferences, setting: TRUE);
		$data->shortcuts = \dashboard\DashboardLib::loadShortcuts($data->eStructure, $preferences, setting: TRUE);

		// Le réglage montre l'accueil tel qu'il est, groupe Bureau du menu compris.
		$data->hasNews = \dashboard\DashboardLib::hasNews($data->eStructure);
		$data->home = \dashboard\DashboardLib::loadHome($data->eStructure);

		throw new ViewAction($data);

	});

new \dashboard\PreferencePage()
	/**
	 * L'élément que les gestes font valider, et non la ligne que l'un d'eux écrira : au premier geste
	 * d'un membre, aucune ligne n'existe encore, et un rangement en touche plusieurs.
	 * Ce que la paire de droits a besoin de peser est le couple membre-structure, que celui-ci porte.
	 *
	 * `getElement()` rendant un élément, `ModulePage::write()` ne cherche plus `POST('id')` comme un
	 * identifiant de préférence (`framework/core/Module.php`) : il vaut ici la structure, ce que
	 * l'écran poste sur chaque interrupteur.
	 */
	->getElement(function($data) {

		$data->eStructure = \structure\StructureLib::getById(POST('id', '?int'));

		if($data->eStructure->empty()) {
			throw new NotExistsAction('structure #'.POST('id', '?int'));
		}

		return new \dashboard\Preference([
			'user' => \user\ConnectionLib::getOnline(),
			'structure' => $data->eStructure
		]);

	})
	->write('doUpdateHidden', function($data) {

		$fw = new FailWatch();

		$data->section = POST('scope', 'string');
		$name = POST('name', 'string');

		// Un raccourci se cherche parmi ceux que ce membre peut choisir, qui ne vivent dans aucun univers
		// (L113), et avant l'écriture : le `build()` de son nom admet tout nom déclaré, droit du membre ou
		// non. La réponse rend sa carte et la rangée de la tête, que le geste change toutes deux.
		if($data->section === \dashboard\DashboardSetting::SHORTCUT) {

			if(array_key_exists($name, \dashboard\DashboardLib::loadShortcuts($data->eStructure, \dashboard\PreferenceLib::getByMember($data->eStructure), setting: TRUE)) === FALSE) {
				throw new NotExpectedAction('Unknown shortcut');
			}

			\dashboard\PreferenceLib::updateHidden($data->eStructure, $name, POST('hidden', 'bool'));

			$fw->validate();

			$data->name = $name;
			$data->shortcuts = \dashboard\DashboardLib::loadShortcuts($data->eStructure, \dashboard\PreferenceLib::getByMember($data->eStructure), setting: TRUE);
			$data->shortcutsChosen = array_filter($data->shortcuts, fn(array $entry) => $entry['chosen']);

			throw new ViewAction($data, ':doUpdateShortcutHidden');

		}

		// La file s'éteint entière (L161b), et la réponse la rend à neuf, à sa place dans sa colonne. Le
		// réglage ne la montre qu'à qui une de ses lignes est offerte, et le geste ne s'ouvre pas plus.
		if($data->section === \dashboard\DashboardSetting::QUEUE) {

			if(
				$name !== \dashboard\DashboardSetting::QUEUE
				or \dashboard\DashboardLib::hasQueue($data->eStructure) === FALSE
			) {
				throw new NotExpectedAction('Unknown queue');
			}

			\dashboard\PreferenceLib::updateHidden($data->eStructure, $name, POST('hidden', 'bool'));

			$fw->validate();

			$preferences = \dashboard\PreferenceLib::getByMember($data->eStructure);

			$data->contributions = \dashboard\DashboardLib::loadContributions($data->eStructure, slots: [\dashboard\DashboardSetting::QUEUE], preferences: $preferences);
			$data->queue = \dashboard\DashboardLib::getQueue($data->eStructure, $preferences, setting: TRUE);

			throw new ViewAction($data, ':doUpdateQueueHidden');

		}

		$choices = \dashboard\DashboardLib::loadChoices($data->eStructure);

		// Les deux index postés se vérifient **avant** l'écriture, et l'un contre l'autre : l'univers
		// doit être un de ceux que ce membre voit, et le bloc doit appartenir à cet univers. Un `name`
		// seul ne suffit pas, son `build()` l'accepterait sous n'importe quel `scope`, et la vue
		// indexerait alors un univers absent. Le POST étant contournable, le formulaire ne prouve rien.
		//
		// L'ordre est la correction : écrire d'abord puis lever laissait le réglage appliqué derrière
		// une erreur 500 (mesuré le 2026-10-01, le `hidden` d'un bloc passé de 0 à 1 avant le plantage).
		// Le membre voyait une erreur crue alors que son geste avait pris effet.
		if(
			array_key_exists($data->section, $choices['sections']) === FALSE
			or array_key_exists($name, $choices['sections'][$data->section]) === FALSE
		) {
			throw new NotExpectedAction('Unknown block');
		}

		\dashboard\PreferenceLib::updateHidden($data->eStructure, $name, POST('hidden', 'bool'));

		$fw->validate();

		$data->name = $name;
		$data->entry = \dashboard\DashboardLib::loadSetting($data->eStructure, $name);

		throw new ViewAction($data);

	})
	->write('doUpdatePositions', function($data) {

		$fw = new FailWatch();

		$section = POST('scope', 'string');

		// Une chaîne JSON et non `names[]` : c'est la forme du seul glisser-déposer du dépôt
		// (`base/block/page/block.p.php`, `doUpdatePositions`), et `Ajax.Query.body()` ne sait pas
		// poster un tableau autrement.
		$names = json_decode(POST('names'), TRUE);

		if(is_array($names) === FALSE) {
			throw new NotExpectedAction('Names');
		}

		// Un raccourci rangé (L113) change l'ordre des jetons de la tête, seuls à se relire.
		if($section === \dashboard\DashboardSetting::SHORTCUT) {

			\dashboard\PreferenceLib::updateShortcutPositions($data->eStructure, $names);

			$fw->validate();

			$data->shortcuts = \dashboard\DashboardLib::loadShortcuts($data->eStructure, \dashboard\PreferenceLib::getByMember($data->eStructure), setting: TRUE);
			$data->shortcutsChosen = array_filter($data->shortcuts, fn(array $entry) => $entry['chosen']);

			throw new ViewAction($data, ':doUpdateShortcutPositions');

		}

		// La file n'a pas de rang : elle ouvre la colonne qui la reçoit (L161b), et la réponse rend les deux
		// colonnes qu'elle touche. Éteinte, elle n'a pas de poignée, comme un bloc éteint (L43).
		if($section === \dashboard\DashboardSetting::QUEUE) {

			$queue = \dashboard\DashboardLib::getQueue($data->eStructure, \dashboard\PreferenceLib::getByMember($data->eStructure), setting: TRUE);

			if(
				POST('moved', 'string') !== \dashboard\DashboardSetting::QUEUE
				or $queue === NULL
				or $queue['chosen'] === FALSE
			) {
				throw new NotExpectedAction('Unknown queue');
			}

			$columnSource = $queue['column'];

			\dashboard\PreferenceLib::updateQueueColumn($data->eStructure, POST('column', 'string'));

			$fw->validate();

			// La colonne est celle que `build()` a écrite, une valeur vide valant « À faire », et non la
			// valeur postée, que la vue ne saurait pas nommer.
			$column = \dashboard\DashboardLib::getQueueColumn(\dashboard\PreferenceLib::getByMember($data->eStructure));

		} else {

			$choices = \dashboard\DashboardLib::loadChoices($data->eStructure);

			if(array_key_exists($section, $choices['sections']) === FALSE) {
				throw new NotExpectedAction('Unknown section');
			}

			// Seuls les blocs allumés portent une poignée, un bloc éteint gardant sa place sans se ranger
			// (L43), donc seuls eux sont postés : comparer la liste à tous les blocs de la section ferait
			// refuser chaque glisser-déposer d'un univers dont un bloc est éteint.
			$chosen = [];

			foreach($choices['sections'][$section] as $name => $choice) {
				if($choice['chosen']) {
					$chosen[] = $name;
				}
			}

			// Le bloc déposé poste son nom et la colonne qui le reçoit (retours du 01/11/2026). Il doit être
			// un des blocs rangés de l'univers ; la colonne, elle, se vérifie à son `build()`.
			$moved = POST('moved', 'string');
			$column = POST('column', 'string');

			if(in_array($moved, $chosen, TRUE) === FALSE) {
				throw new NotExpectedAction('Unknown block');
			}

			$columnSource = \dashboard\DashboardLib::getColumn(\dashboard\PreferenceLib::getByMember($data->eStructure), $moved, \dashboard\DashboardLib::getBlocks()[$moved]);

			\dashboard\PreferenceLib::updatePositions($data->eStructure, $chosen, $names, columns: [$moved => $column]);

			$fw->validate();

		}

		// Un bloc rangé dans sa colonne est déjà à sa place sous le doigt, « Bilan » comprise depuis L161.
		// Un bloc qui change de colonne rend les deux, qui gagnent ou perdent un bloc et le titre d'une
		// colonne vide.
		if($columnSource === $column) {
			throw new VoidAction();
		}

		$data->columns = [$columnSource, $column];

		$preferences = \dashboard\PreferenceLib::getByMember($data->eStructure);

		$data->blocks = \dashboard\DashboardLib::load($data->eStructure, setting: TRUE, preferences: $preferences);
		$data->contributions = \dashboard\DashboardLib::loadContributions($data->eStructure, slots: [\dashboard\DashboardSetting::QUEUE], preferences: $preferences);
		$data->queue = \dashboard\DashboardLib::getQueue($data->eStructure, $preferences, setting: TRUE);
		$data->titles = \dashboard\PreferenceColumnLib::getByMember($data->eStructure);

		throw new ViewAction($data);

	})
	/**
	 * Le nom d'une colonne, que le membre écrit à la place de son titre. Les droits sont ceux de la
	 * préférence, que porte l'élément du geste : le nom d'une colonne est un réglage du même membre dans
	 * la même structure. Un nom effacé rend celui de l'accueil.
	 */
	->write('doUpdateTitle', function($data) {

		$data->column = POST('column', 'string');

		\dashboard\PreferenceColumnLib::updateTitle($data->eStructure, $data->column, POST('title', 'string'));

		$data->titles = \dashboard\PreferenceColumnLib::getByMember($data->eStructure);

		throw new ViewAction($data);

	})
	/**
	 * La vue choisie dans le menu du titre d'un bloc, sur l'accueil (L151). Elle s'écrit, puis le bloc
	 * revient lu sur elle : la route du bloc ne fait que lire, et ce geste-ci écrit.
	 */
	->write('doUpdateView', function($data) {

		$data->block = POST('name', 'string');

		// Comme le masquage plus haut, le bloc doit être un de ceux que ce membre voit, et cela se vérifie
		// avant l'écriture : le POST est contournable.
		$choices = \dashboard\DashboardLib::loadChoices($data->eStructure);
		$sections = array_filter($choices['sections'], fn(array $blocks) => array_key_exists($data->block, $blocks));

		if($sections === []) {
			throw new NotExpectedAction('Unknown block');
		}

		\dashboard\PreferenceLib::updateView($data->eStructure, $data->block, POST('view', 'string'));

		$data->entry = \dashboard\DashboardLib::loadBlock($data->eStructure, $data->block);

		throw new ViewAction($data);

	});
?>
