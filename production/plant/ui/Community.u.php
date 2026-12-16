<?php
namespace plant;

class CommunityUi {

	/**
	 * Les filtres que la fiche d'une variété reçoit dans son adresse (`urlVariety()`), et que sa page rechargée rend à
	 * l'espèce pour la rouvrir sous les mêmes (`\exploration\LibraryUi::urlVarietyOpen()`). Le climat la suit à part.
	 */
	const VARIETY_ARGUMENTS = ['altitude', 'mode', 'action', 'actionShown', 'bedWidth', 'seasonCreate'];

	public function __construct() {

		\Asset::css('plant', 'community.css');

	}

	/**
	 * Les deux onglets de la bibliothèque de cultures : les calendriers des fermes, espèce par espèce, et les variétés
	 * préférées. Chacun garde son adresse.
	 */
	public static function getLibraryViews(\structure\Structure $eStructure, string $selectedView): string {

		$tabs = '';

		foreach([
			'library' => [s("Calendriers des fermes"), \structure\StructureUi::urlIntelligenceCropPlan($eStructure)],
			'variety' => [s("Variétés préférées"), \structure\StructureUi::urlIntelligenceVariety($eStructure)],
		] as $viewKey => [$viewLabel, $viewUrl]) {
			$tabs .= '<a href="'.$viewUrl.'" class="tab-item '.($viewKey === $selectedView ? 'selected' : '').'">'.$viewLabel.'</a>';
		}

		return \main\DesignUi::getPageTabs($tabs);

	}

	/**
	 * Les trois temps de la campagne d'évaluation, en frise, et la navigation entre
	 * eux : chaque étape ouverte mène à son écran, et la frise reste en tête de ces
	 * écrans pour passer de l'une à l'autre.
	 *
	 * Les deux premières étapes sont ouvertes en permanence : indiquer ses critères et
	 * noter ses variétés se font dans l'ordre qu'on veut, et rien ne gagne à interdire
	 * la seconde tant qu'on n'a pas fini la première. Seuls les résultats restent
	 * fermés, faute d'écran pour les consulter.
	 *
	 * $current dit sur quel écran on se trouve : c'est ce qui distingue « où j'en
	 * suis » de « où je peux aller », l'étape en cours gardant seule son cadre.
	 */
	public function getCalendar(\structure\Structure $eStructure, ?string $current = NULL): string {

		$steps = [
			[
				'date' => s("Dès maintenant"),
				'label' => s("Indiquez vos critères"),
				'description' => s("Choisissez ce qui compte pour vous sur chaque espèce : le rendement, la résistance au froid, la qualité gustative…"),
				'url' => \structure\StructureUi::urlIntelligenceVarietyCriteria($eStructure),
				'state' => ($current === 'criteria') ? 'active' : '',
			],
			[
				'date' => s("Dès maintenant"),
				'label' => s("Évaluez les variétés"),
				'description' => s("Notez les variétés que vous cultivez, une par une, sur les critères que vous avez retenus et les préférés des producteurs et productrices."),
				'url' => \structure\StructureUi::urlIntelligenceVarietyRating($eStructure),
				'state' => ($current === 'rating') ? 'active' : '',
			],
			[
				'date' => s("Bientôt"),
				'label' => s("Consultez les résultats"),
				'description' => s("Parcourez les variétés avec les rendements et l'avis des producteurs et productrices qui utilisent Ouvretaferme."),
				// Les résultats n'ont pas encore d'écran : l'étape informe, elle ne mène
				// nulle part, et le cadenas dit qu'elle n'est pas ouverte.
				'url' => NULL,
				'state' => 'todo',
			],
		];

		$h = '<div class="plant-campaign">';

			$h .= '<div class="util-campaign">';

				foreach($steps as $step) {

					// La carte entière est le lien : un bouton à l'intérieur donnerait deux
					// cibles pour un seul geste, et le composant sait déjà se soulever au
					// survol quand il est posé sur un <a>.
					$class = 'util-campaign-step'.($step['state'] === '' ? '' : ' is-'.$step['state']);

					$h .= ($step['url'] === NULL) ?
						'<div class="'.$class.'">' :
						'<a href="'.$step['url'].'" class="'.$class.'">';

						$h .= '<div class="util-campaign-marker">';
							$h .= match($step['state']) {
								'todo' => \Asset::icon('lock-fill'),
								default => \Asset::icon('star-fill'),
							};
						$h .= '</div>';

						$h .= '<div class="util-campaign-content">';

							$h .= '<div class="util-campaign-date">'.$step['date'].'</div>';
							$h .= '<div class="util-campaign-label">'.$step['label'].'</div>';
							$h .= '<div class="util-campaign-description">'.$step['description'].'</div>';

						$h .= '</div>';

					$h .= ($step['url'] === NULL) ? '</div>' : '</a>';

				}

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le plan de culture agrégé d'une espèce : filtres, calendrier, créneaux.
	 *
	 * ⚠ Cet écran dit « ferme » là où le reste du produit dit « structure ». C'est une
	 * exception assumée, demandée pour cette page seule, et non un changement de la
	 * règle générale — qui reste celle de CLAUDE.md, « jamais ferme dans un texte
	 * rédigé ». Ne pas « corriger » ces libellés, et ne pas s'en servir de précédent
	 * ailleurs. Le reste de la classe (la frise de campagne, servie sur la page des
	 * variétés préférées) suit bien la règle générale.
	 */
	/**
	 * Une espèce que la bibliothèque ne sert pas encore à la structure, faute de consentement : ses onglets, et sous la
	 * rangée le formulaire de consentement (décidé le 2026-11-06). Il se rend une fois, et aucun onglet n'a de panneau :
	 * le formulaire ne se pose pas trois fois sous le même identifiant. Pas de filtres : ils choisissent l'échantillon,
	 * et sous le verrou il n'y en a aucun à montrer.
	 */
	public function getCropPlanLocked(\structure\Structure $eStructure, array $filters): string {

		\Asset::js('plant', 'community.js');

		$selected = $filters['tab'] ?? 'slots';
		$tabs = '';

		foreach(['slots' => self::getCalendarTab($filters), 'conducts' => s("Conduite technique"), 'varieties' => s("Variétés populaires")] as $tab => $label) {
			$tabs .= '<a class="tab-item'.($tab === $selected ? ' selected' : '').'" data-tab="'.$tab.'" onclick="PlantCommunity.selectTab(this)">'.$label.'</a>';
		}

		return \main\DesignUi::getPageTabs($tabs, panels: '<div>'.new \structure\StructureUi()->getConsentDataForm($eStructure).'</div>', attributes: [
			'id' => 'community-tabs-locked',
			'class' => self::getCropClass(self::getActionShown($filters)),
		]);

	}

	/**
	 * Les onglets d'une espèce sont le premier contenu de l'écran, pour monter dans sa tête (`getPageTabs()`, décidé
	 * le 07/12, comme la fertilisation) : leur `.tabs` porte donc aussi la page, `community-crop`, et la teinte de la
	 * conduite retenue, que suivent implantation, créneaux et frises. Sa marge haute tombe : la tête se pose sur
	 * l'écran sans écart, comme pour tout écran à onglets de tête.
	 */
	protected static function getCropClass(string $action): string {
		return 'community-crop is-'.$action.' mt-0';
	}

	/**
	 * La fiche d'une variété que la bibliothèque ne sert pas encore à la structure : son nom, et le formulaire de consentement.
	 */
	public function getVarietyPanelLocked(\structure\Structure $eStructure, \reference\PlantVariety $ePlantVariety, \reference\Plant $ePlant, array $filters): \Panel {

		// La même tête que la fiche ouverte : consentir ne change que ce qui suit l'espèce
		return new \Panel(
			id: 'panel-community-variety',
			title: encode($ePlantVariety['name']),
			documentTitle: encode($ePlantVariety['name']),
			body: \main\DesignUi::getRecord('<ul class="util-record-list">'.$this->getVarietySpecies($eStructure, $ePlant, $filters).'</ul>', 'plain', class: 'mb-2').new \structure\StructureUi()->getConsentDataForm($eStructure),
			width: \Panel::RECORD,
			attributes: ['class' => 'community-variety-sheet']
		);

	}

	public function getCropPlan(\structure\Structure $eStructure, \reference\Plant $ePlant, array $cropPlan, array $filters): string {

		\Asset::js('plant', 'community.js');

		if($cropPlan['cultivations'] > 0) {
			return $this->getTabs($eStructure, $ePlant, $cropPlan, $filters);
		}

		// La conduite retenue teinte toute la page : implantation, créneaux et frises
		// suivent la couleur que le produit donne déjà à cette intervention.
		$h = '<div class="community-crop is-'.$cropPlan['action'].'">';
			$h .= \main\DesignUi::getGesturesBar($this->getFilters($eStructure, $filters));
			$h .= $this->getEmpty($filters);
		$h .= '</div>';

		return $h;

	}

	/**
	 * La recherche de l'arrivée, dans la ligne de gestes de la phrase « Ce que les fermes… ». Elle ne propose que des espèces.
	 */
	public function getSearch(\structure\Structure $eStructure, array $filters): string {

		return \main\OmniboxUi::get(
			suggestionsUrl: self::urlAction('/plant/community:query'),
			suggestionsBody: ['structure' => $eStructure['id']] + array_filter($filters, fn($value) => is_scalar($value)),
			placeholder: s("Chercher une espèce..."),
			class: 'util-omnibox-lg'
		);

	}

	/**
	 * Ce que la recherche de l'arrivée propose : les espèces du référentiel dont le nom contient la frappe.
	 *
	 * Une suggestion est une URL, jamais un filtrage local : l'état reste dans la
	 * requête, le lien partagé et le bouton retour restent justes.
	 */
	public static function getSuggestions(\structure\Structure $eStructure, \Collection $cPlant, array $filters, string $query): array {

		$needle = toFqn($query);

		$suggestions = [];

		foreach($cPlant as $ePlant) {

			if($needle !== '' and str_contains(toFqn($ePlant['name']), $needle) === FALSE) {
				continue;
			}

			$suggestion = [
				'group' => s("Espèces"),
				'label' => $ePlant['name'],
				'url' => self::urlPlant($eStructure, $filters, $ePlant['fqn']),
			];

			if(\plant\PlantUi::hasVignette($ePlant['fqn'])) {
				$suggestion['icon'] = \plant\PlantUi::getVignetteHref($ePlant['fqn']);
			}

			$suggestions[] = $suggestion;

		}

		return $suggestions;

	}

	/**
	 * Les filtres d'une espèce et de l'arrivée, un jeton par critère, altitude, climat, mode de culture et
	 * implantation, que l'appelant pose dans sa ligne de gestes, comme ceux du Plan de culture. Un jeton porte le nom
	 * de son critère, suivi de la valeur retenue quand il y en a une, et passe alors actif.
	 *
	 * Chaque valeur est un lien et non un formulaire : l'état est dans l'URL, donc partageable et navigable en
	 * arrière, et le lien garde le défilement, un filtre changeant l'adresse et non l'endroit de la page. La première
	 * valeur, « Toutes », garde l'adresse de la page sans le filtre plutôt qu'un « Retirer le filtre » : celle du
	 * climat n'est pas l'adresse sans argument (voir plus bas).
	 */
	public function getFilters(\structure\Structure $eStructure, array $filters, bool $withActionAll = FALSE): string {

		$url = fn(array $changes) => self::urlCropPlan($eStructure, $filters, $changes);

		// L'altitude et le climat viennent en tête : ils ne restreignent pas la culture regardée mais les
		// structures dont on regarde les cultures, et changent l'échantillon avant que le mode et la conduite
		// ne le découpent.
		$options = [[$url(['altitude' => NULL]), s("Toutes"), $filters['altitude'] === NULL]];

		foreach(self::getAltitudeNames() as $value => $name) {
			$options[] = [$url(['altitude' => $value]), $name, $filters['altitude'] === $value];
		}

		$h = $this->getFilterChip(s("Altitude"), $options, TRUE, $filters['altitude'] !== NULL);

		// « Tous » a une valeur dans l'adresse, sans quoi il n'y aurait pas de retour face au climat que la
		// personne a réglé pour la bibliothèque, que la page retient quand l'adresse n'en dit rien.
		$options = [[$url(['climate' => PlantSetting::COMMUNITY_CLIMATE_ALL]), s("Tous"), $filters['climate'] === NULL]];

		foreach(self::getClimateFilterNames() as $value => $name) {
			$options[] = [$url(['climate' => $value]), $name, $filters['climate'] === $value];
		}

		$h .= $this->getFilterChip(s("Climat"), $options, TRUE, $filters['climate'] !== NULL);

		$h .= $this->getFilterChip(s("Mode de culture"), [
			[$url(['mode' => NULL]), s("Tous"), $filters['mode'] === NULL],
			[$url(['mode' => \series\Series::GREENHOUSE]), s("Sous abri"), $filters['mode'] === \series\Series::GREENHOUSE],
			[$url(['mode' => \series\Series::OPEN_FIELD]), s("Plein champ"), $filters['mode'] === \series\Series::OPEN_FIELD],
		], TRUE, $filters['mode'] !== NULL);

		// Choix exclusif sur une espèce : les deux itinéraires n'ont ni les mêmes créneaux ni
		// les mêmes variétés, et les mêler dans une seule vue reviendrait à
		// moyenner deux conduites qui ne se ressemblent pas. L'arrivée, où chaque
		// ligne ouvre une seule conduite, peut les montrer toutes. Une espèce qui lit
		// ses deux saisies ensemble (`action` à NULL hors de l'arrivée) n'a rien à choisir.
		// Sur une espèce, l'implantation que la page ouvre d'elle-même n'est pas un filtre qu'on aurait posé : le jeton
		// ne passe actif que sur celle que l'adresse demande (`actionRequested`, CommunityLib::getFilters()).
		if($withActionAll or $filters['action'] !== NULL) {
			$h .= $this->getFilterChip(s("Implantation"), [
				...($withActionAll ? [[$url(['action' => NULL]), s("Toutes"), $filters['action'] === NULL]] : []),
				[$url(['action' => \series\Cultivation::PLANTING]), s("Plantation"), $filters['action'] === \series\Cultivation::PLANTING],
				[$url(['action' => \series\Cultivation::SOWING]), s("Semis direct"), $filters['action'] === \series\Cultivation::SOWING],
			], $withActionAll, $withActionAll ? ($filters['action'] !== NULL) : ($filters['actionRequested'] !== NULL));
		}

		return $h;

	}

	/**
	 * Le jeton d'un critère, actif quand un filtre est posé (`$active`) : une valeur autre que « toutes », ou pour
	 * l'implantation d'une espèce, l'itinéraire que la page n'ouvre pas d'elle-même. Un critère qui a une valeur
	 * « toutes » en tête de ses options (`$withAll`) se nomme seul tant qu'il est au repos. Sans elle, comme l'implantation d'une espèce dont l'une des deux valeurs est toujours retenue, il dit toujours sa
	 * valeur, comme « Affichage » de l'Approvisionnement.
	 *
	 * @param array $options [adresse, libellé, choisie] par valeur
	 */
	protected function getFilterChip(string $title, array $options, bool $withAll, bool $active): string {

		$selected = array_find($options, fn(array $option) => $option[2]);

		$label = ($withAll and $active === FALSE) ? $title : s("{title} · {value}", ['title' => $title, 'value' => $selected[1]]);

		$options = array_map(fn(array $option) => [...$option, NULL, ['data-ajax-keep-scroll']], $options);

		return \main\DesignUi::getChipDropdown($label, $options, $active);

	}

	public static function getClimateFilterNames(): array {

		return [
			\aggregate\Calendar::OCEANIC => s("Océanique"),
			\aggregate\Calendar::CONTINENTAL => s("Continental"),
			\aggregate\Calendar::MEDITERRANEAN => s("Méditerranéen"),
			\aggregate\Calendar::MOUNTAIN => s("Montagne"),
		];

	}

	protected function getFilterOption(string $label, string $url, bool $selected): string {

		return \main\DesignUi::getFilterOption($label, ['href' => $url, 'data-ajax-keep-scroll' => ''], $selected);

	}

	/**
	 * Changer d'espèce n'emporte pas la conduite, qui ouvrirait la carotte sur la plantation parce qu'on venait
	 * de la courgette.
	 */
	public static function urlPlant(\structure\Structure $eStructure, array $filters, ?string $fqn): string {

		return self::urlCropPlan($eStructure, $filters, [
			'plant' => $fqn,
			'action' => NULL,
		]);

	}

	/**
	 * L'arrivée de la bibliothèque : le mois, la bascule, et l'échantillon (altitude, climat, mode), qui veut dire la même chose
	 * sur une espèce. L'implantation et le tri de l'arrivée, gardés sous `actionHome` et `sortHome`, y reprennent leur nom.
	 */
	public static function urlHome(\structure\Structure $eStructure, array $filters): string {

		$changes = array_intersect_key($filters, array_flip(['month', 'harvest', 'seasonCreate', 'altitude', 'mode'])) + [
			'action' => $filters['actionHome'] ?? NULL,
			'climate' => $filters['climateRequested'] ?? NULL,
			'sort' => $filters['sortHome'] ?? NULL,
		];

		return self::urlCropPlan($eStructure, [], $changes);

	}

	/**
	 * La fiche d'une variété : les filtres qui réduisent l'échantillon, la largeur de la page et la saison
	 * d'une série à créer la suivent.
	 */
	public static function urlVariety(\structure\Structure $eStructure, int $varietyId, array $filters): string {

		// La fiche reçoit toujours l'implantation de la page, même celle que la page ouvre d'elle-même : sous un climat en
		// repli, la fiche lit tous les climats et n'ouvrirait pas forcément la même. Elle voyage sous `action` quand la
		// personne l'a choisie, sous `actionShown` sinon, pour que le retour « Espèce » ne la demande pas à sa place.
		$actionRequested = array_key_exists('actionRequested', $filters) ? $filters['actionRequested'] : ($filters['action'] ?? NULL);

		$query = array_filter(array_intersect_key([
			'action' => $actionRequested,
			'actionShown' => ($actionRequested === NULL) ? ($filters['action'] ?? NULL) : NULL,
		] + $filters, array_flip(self::VARIETY_ARGUMENTS)), fn($value) => $value !== NULL);

		// La page sous un climat trop peu représenté montre tous les climats : sa fiche aussi.
		$climate = ($filters['climateFallback'] ?? FALSE) ? PlantSetting::COMMUNITY_CLIMATE_ALL : ($filters['climateRequested'] ?? NULL);

		if($climate !== NULL) {
			$query['climate'] = $climate;
		}

		return self::urlLibrary($eStructure).'/variete/'.$varietyId.($query === [] ? '' : '?'.http_build_query($query));

	}

	/**
	 * La racine de la bibliothèque. Servie dans l'Exploration de la communauté, elle garde son adresse, qui ne nomme pas
	 * la ferme : la communauté la lit sur le profil du lecteur.
	 */
	public static function urlLibrary(\structure\Structure $eStructure): string {

		if(\main\ForumUi::isHost()) {
			return \main\ForumUi::url('library');
		}

		return \structure\StructureUi::urlIntelligenceCropPlan($eStructure);

	}

	/**
	 * L'adresse d'une action de la bibliothèque. Servie dans la communauté, la bibliothèque y marque ses actions par
	 * `communaute=1` : leur chemin reste celui de la ferme, et leur réponse choisit ses adresses comme l'écran qui les
	 * appelle (`urlLibrary()`).
	 */
	public static function urlAction(string $url): string {

		if(\main\ForumUi::isHost()) {
			return $url.(str_contains($url, '?') ? '&' : '?').'communaute=1';
		}

		return $url;

	}

	/**
	 * L'URL de la page avec un jeu de filtres donné.
	 *
	 * Les valeurs nulles sont omises plutôt que sérialisées : l'URL sans paramètre
	 * est celle du cas général, et c'est elle qu'on veut voir quand rien n'est filtré.
	 */
	public static function urlCropPlan(\structure\Structure $eStructure, array $filters, array $changes): string {

		$query = [];

		// L'implantation qu'un lien a fait ouvrir sans choix de la personne (`actionShown`, CommunityLib::getFilters()) reste
		// ouverte tant que l'échantillon ne change pas : sous une autre altitude, un autre climat ou un autre mode, la page
		// ouvre la sienne. Une implantation choisie la remplace.
		$isSampleChanged = (array_intersect_key($changes, array_flip(['altitude', 'climate', 'mode', 'action'])) !== []);

		foreach(['altitude', 'mode', 'action', 'actionShown', 'bedWidth', 'month', 'harvest', 'seasonCreate', 'actionHome', 'sortHome', 'sort'] as $name) {

			if($name === 'actionShown' and $isSampleChanged and array_key_exists('actionShown', $changes) === FALSE) {
				continue;
			}

			// Comme le climat, l'implantation des filtres d'une espèce voyage sous ce que l'adresse demande
			// (`actionRequested`, CommunityLib::getFilters()), et non sous celle que la page a ouverte d'elle-même.
			$key = ($name === 'action' and array_key_exists('actionRequested', $filters)) ? 'actionRequested' : $name;

			$value = array_key_exists($name, $changes) ? $changes[$name] : ($filters[$key] ?? NULL);

			if($value !== NULL) {
				$query[$name] = $value;
			}

		}

		$climate = array_key_exists('climate', $changes) ? $changes['climate'] : ($filters['climateRequested'] ?? NULL);

		if($climate !== NULL) {
			$query['climate'] = $climate;
		}

		$plant = array_key_exists('plant', $changes) ? $changes['plant'] : ($filters['plant'] ?? NULL);

		return self::urlLibrary($eStructure).($plant === NULL ? '' : '/'.$plant).($query ? '?'.http_build_query($query) : '');

	}

	public static function urlSettings(\structure\Structure $eStructure): string {
		return self::urlAction('/plant/community:settings?structure='.$eStructure['id']);
	}

	/**
	 * La roue de la tête. Les réglages sont ceux d'une personne : sans membre, ils n'ont où s'écrire.
	 */
	public static function getSettingsButton(\structure\Structure $eStructure): string {

		if($eStructure->getMember()->empty()) {
			return '';
		}

		return '<a href="'.self::urlSettings($eStructure).'" class="btn btn-only-icon btn-color-primary">'.\Asset::icon('gear-fill').'</a>';

	}

	public function updateSettings(\structure\Structure $eStructure, \structure\Member $eMember): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax(self::urlAction('/plant/community:doUpdateSettings'), ['id' => 'community-settings', 'class' => 'form-columns form-columns-33 form-columns-xs']);

			$h .= $form->hidden('structure', $eStructure);
			$h .= $form->dynamicGroups($eMember, ['viewCommunity', 'viewCommunityClimate']);
			$h .= $form->group(content: $form->submit(s("Enregistrer")));

		$h .= $form->close();

		return new \Panel(
			id: 'panel-community-settings',
			title: s("Réglages de la bibliothèque"),
			body: $h
		);

	}

	/**
	 * Ce que pèse l'échantillon et ce qu'il dit en une ligne.
	 *
	 * La taille de l'échantillon est mise au même rang que les résultats : une
	 * médiane calculée sur douze fermes et une calculée sur neuf cents ne s'utilisent
	 * pas de la même façon, et le lecteur doit pouvoir en juger.
	 */
	protected function getSummary(\reference\Plant $ePlant, array $cropPlan): string {

		// Trois nombres, et trois seulement : ce que pèse l'échantillon, et l'ampleur
		// du choix variétal qu'il recouvre. Les durées médianes ont leur place dans
		// chaque créneau, où elles se rapportent à une période précise — en tête de
		// page, moyennées sur toute la saison, elles ne décrivaient personne.

		$figures = [
			[
				'value' => \util\TextUi::number($cropPlan['structures']),
				'label' => p("ferme au total", "fermes au total", $cropPlan['structures']),
			],
			[
				'value' => \util\TextUi::number($cropPlan['cultivations']),
				'label' => p("culture suivie", "cultures suivies", $cropPlan['cultivations']),
			],
			[
				'value' => \util\TextUi::number($cropPlan['varieties']),
				'label' => p("variété populaire", "variétés populaires", $cropPlan['varieties']),
			],
		];

		return $this->getFigures($figures);

	}

	/**
	 * Une rangée de chiffres clés, qui introduit la page : `util-figures-line` les garde sur une ligne à 360 px,
	 * où trois tuiles passaient sur deux rangées.
	 */
	protected function getFigures(array $figures): string {

		return \main\DesignUi::getFiguresLine(
			array_map(fn(array $figure) => \main\DesignUi::getFiguresLineItem($figure['value'], $figure['label']), $figures)
		);

	}

	/**
	 * Les lectures de l'espèce, en onglets (le 2026-09-21) : ses créneaux, comment on la conduit, ses variétés.
	 * Les trois onglets sont toujours là, vides ou non (décidé le 2026-11-06) : un onglet
	 * qui disparaît sous un filtre ne dit pas pourquoi, l'onglet vide le dit en une ligne.
	 *
	 * Dans leur tête, la ligne des filtres, qui choisissent l'échantillon des trois, comme celle du Plan de culture.
	 * Sous la tête, au-dessus de chacun des trois, les chiffres de l'échantillon.
	 */
	protected function getTabs(\structure\Structure $eStructure, \reference\Plant $ePlant, array $cropPlan, array $filters): string {

		$selected = $cropPlan['tabDefault'];

		// Venir du panneau « Ajouter une série », c'est venir créer, et la création vit dans le calendrier : une carte y
		// mène une fois (`tab`). Le parcours retient ensuite ses onglets sous son propre identifiant, parce que Lime.Tab
		// mémorise par identifiant : l'onglet que le compte a retenu n'en sort pas changé.
		// La carte d'un mois, ou un mois de l'accueil, mène au calendrier sur ce mois, où l'attend « Créer une série »
		// (CommunityMonthUi::urlPlant()), à l'implantation comme à la récolte : c'est le même parcours, sous le même
		// identifiant.
		$tabsId = ($filters['seasonCreate'] !== NULL or $filters['month'] !== NULL) ? 'community-tabs-create' : 'community-tabs';

		// Un filtre rouvre la page sur l'onglet qu'on regardait, que son lien porte (PlantCommunity.followTab()).
		// Quand le Calendrier est vide, les conduites, que le serveur rend ouvertes, ne passent pas par Lime.Tab, y compris
		// quand le lien d'un filtre les nomme : l'onglet retenu par le navigateur ne l'emporte pas sur elles, et elles ne le
		// remplacent pas, l'espèce suivante s'ouvrant sur ce que le compte a choisi.
		if($selected === 'conducts' and ($filters['tab'] === NULL or $filters['tab'] === 'conducts')) {
			$restore = 'history.removeArgument("tab"); ';
		} else if($filters['tab'] !== NULL) {
			$restore = 'Lime.Tab.restore(this, "'.$selected.'", "'.$filters['tab'].'"); ';
		} else {
			$restore = 'Lime.Tab.restore(this, "'.$selected.'"); ';
		}

		$tabs = '<a class="tab-item'.(($selected === 'slots') ? ' selected' : '').'" data-tab="slots" onclick="PlantCommunity.selectTab(this)">'.self::getCalendarTab($filters).'</a>';
		$tabs .= '<a class="tab-item'.(($selected === 'conducts') ? ' selected' : '').'" data-tab="conducts" onclick="PlantCommunity.selectTab(this)">'.s("Conduite technique").'</a>';
		$tabs .= '<a class="tab-item" data-tab="varieties" onclick="PlantCommunity.selectTab(this)">'.s("Variétés populaires").'</a>';

		$panels = $this->getSummary($ePlant, $cropPlan);

		if($cropPlan['climateFallback']) {
			$panels .= '<div class="util-block-info mt-1">'.s("Trop peu de fermes en {climate} cultivent cette espèce, cette page montre tous les climats.", ['climate' => self::getClimateName($filters['climate'])]).'</div>';
		}

		$panels .= '<div data-tab="slots" class="tab-panel'.(($selected === 'slots') ? ' selected' : '').'">';
			$panels .= $this->getSlots($eStructure, $cropPlan, $filters);
		$panels .= '</div>';

		$panels .= '<div data-tab="conducts" class="tab-panel'.(($selected === 'conducts') ? ' selected' : '').'">';
			$panels .= $this->getConducts($eStructure, $cropPlan['conducts'], $filters);
		$panels .= '</div>';

		$panels .= '<div data-tab="varieties" class="tab-panel">';
			$panels .= $this->getVarieties($eStructure, $cropPlan['varietyList'], $cropPlan['varietyRatings'], $cropPlan['varietySearch'], $filters);
		$panels .= '</div>';

		return \main\DesignUi::getPageTabs($tabs, tools: \main\DesignUi::getGesturesBar($this->getFilters($eStructure, $filters)), panels: $panels, attributes: [
			'id' => $tabsId,
			'class' => self::getCropClass($cropPlan['action']),
			'onrender' => $restore.'PlantCommunity.followTab(this)',
		]);

	}

	/**
	 * Les variétés de l'échantillon, dans l'ordre que la page a choisi. La rangée entière ouvre la
	 * fiche, qui garde les filtres de la page.
	 */
	protected function getVarieties(\structure\Structure $eStructure, array $varietyList, array $varietyRatings, \Search $search, array $filters): string {

		$h = '';

		if($varietyList['rows'] === []) {

			$h .= \main\DesignUi::getBlockEmpty(s("Aucune variété à montrer"), ($varietyList['under'] > 0) ?
				p("La seule variété saisie est cultivée par moins de {min} fermes.", "Aucune des {value} variétés saisies n'est cultivée par {min} fermes ou plus.", $varietyList['under'], ['min' => \aggregate\CultivationSetting::VARIETY_STRUCTURES_MIN]) :
				s("Aucune variété n'est saisie par les fermes de cet échantillon.")
			);

		} else {

			// Sous un filtre de mode, la part sous abri ne dit plus que ce filtre ; sans aucune variété qui l'écrive, sa colonne ne dit rien.
			$hasGreenhouse = ($filters['mode'] === NULL and $varietyList['hasGreenhouse']);
			$hasRatings = ($varietyRatings !== []);

			$h .= '<div class="util-table util-table-hover util-table-stack util-list-cards community-varieties has-months'.($hasGreenhouse ? ' has-greenhouse' : '').($hasRatings ? ' has-ratings' : '').'">';

				$h .= '<div class="util-table-head">';
					$h .= '<div>'.$search->linkSort('name', s("Variété")).'</div>';
					$h .= '<div>'.$search->linkSort('structures', s("Fermes"), SORT_DESC).'</div>';
					$h .= '<div>'.s("Mois d'implantation").'</div>';
					// Une colonne vide prendrait sa part de la place partagée entre les colonnes : sans part sous abri ni note à écrire, elle n'existe pas.
					if($hasGreenhouse) {
						$h .= '<div class="text-end">'.s("Abri").'</div>';
					}
					if($hasRatings) {
						$h .= '<div>'.s("Avis").'</div>';
					}
					$h .= '<div></div>';
				$h .= '</div>';

				foreach($varietyList['rows'] as $row) {
					$h .= $this->getVarietyRow($eStructure, $row, $varietyList['structuresPeak'], TRUE, $hasRatings, $varietyRatings[$row['id']] ?? NULL, $hasGreenhouse, $filters);
				}

			$h .= '</div>';

			if($varietyList['under'] > 0) {
				$h .= '<p class="util-annotation mt-1">'.p("{value} variété cultivée par moins de {min} fermes.", "{value} variétés cultivées par moins de {min} fermes.", $varietyList['under'], ['min' => \aggregate\CultivationSetting::VARIETY_STRUCTURES_MIN]).'</p>';
			}

		}

		return $h;

	}

	/**
	 * La fiche d'une variété. Sous le seuil, elle ne garde que ses avis, qui ont le leur : la liste n'y
	 * mène pas sous les mêmes filtres, une pastille de créneau ou une adresse saisie à la main si.
	 */
	public function getVarietyPanel(\structure\Structure $eStructure, \reference\PlantVariety $ePlantVariety, \reference\Plant $ePlant, array $sheet, array $rating, array $filters): \Panel {

		$body = $this->getVarietyRecord($eStructure, $ePlant, $sheet, $rating, $filters);

		if($sheet['shown']) {
			$body .= $this->getSheetSlots($eStructure, $sheet, $filters, $ePlantVariety, $sheet['ePlantCreate'], NULL);
			$body .= $this->getVarietyLower($this->getVarietyConduct($sheet, $filters), $rating, $filters);
		} else {
			$body .= $this->getVarietyUnder($eStructure, $ePlantVariety, $filters);
			$body .= $this->getVarietyLower('', $rating, $filters);
		}

		return new \Panel(
			id: 'panel-community-variety',
			title: encode($ePlantVariety['name']),
			documentTitle: encode($ePlantVariety['name']),
			body: '<div class="community-crop is-'.self::getActionShown($filters).' community-variety-panel">'.$body.'</div>',
			width: \Panel::RECORD,
			attributes: ['class' => 'community-variety-sheet']
		);

	}

	/**
	 * Sous le seuil, ce qui retient la fiche : les filtres de la page se retirent, la conduite demeure
	 * parce qu'un semis direct et une plantation ne se lisent jamais ensemble.
	 */
	protected function getVarietyUnder(\structure\Structure $eStructure, \reference\PlantVariety $ePlantVariety, array $filters): string {

		if($filters['altitude'] !== NULL or $filters['climate'] !== NULL or $filters['mode'] !== NULL) {

			$url = self::urlVariety($eStructure, $ePlantVariety['id'], ['altitude' => NULL, 'mode' => NULL, 'climateRequested' => PlantSetting::COMMUNITY_CLIMATE_ALL] + $filters);

			return \main\DesignUi::getBlockEmpty(
				s("Trop peu de fermes avec ces filtres"),
				s("Les données de cette variété ne s'affichent qu'à partir de {value} fermes.", \aggregate\CultivationSetting::VARIETY_STRUCTURES_MIN),
				'<a href="'.$url.'" class="btn btn-primary">'.s("Retirer les filtres").'</a>'
			);

		}

		$title = match(self::getActionShown($filters)) {
			\series\Cultivation::PLANTING => s("Trop peu de fermes en plantation"),
			\series\Cultivation::SOWING => s("Trop peu de fermes en semis direct"),
		};

		return \main\DesignUi::getBlockEmpty(
			$title,
			s("Les données de cette variété ne s'affichent qu'à partir de {value} fermes.", \aggregate\CultivationSetting::VARIETY_STRUCTURES_MIN)
		);

	}

	/**
	 * L'espèce de la variété, première branche de la fiche ouverte comme de la fiche verrouillée. Le lien ramène à
	 * l'espèce sous les mêmes filtres, conduite comprise : on y revient, on ne change pas d'espèce (`urlPlant()`).
	 */
	protected function getVarietySpecies(\structure\Structure $eStructure, \reference\Plant $ePlant, array $filters): string {

		$species = '';

		if(PlantUi::hasVignette($ePlant['fqn'])) {
			$species .= PlantUi::getVignette($ePlant, '2rem');
		}

		$species .= encode($ePlant['name']);

		return \main\DesignUi::getRecordItem(s("Espèce"), '<a href="'.self::urlVarietySpecies($eStructure, $ePlant, $filters).'" class="community-variety-plant">'.$species.'</a>');

	}

	/**
	 * Le retour de la fiche d'une variété à son espèce, sous les filtres de la fiche : l'implantation n'y est demandée
	 * que si la personne l'a choisie (`urlVariety()`).
	 */
	public static function urlVarietySpecies(\structure\Structure $eStructure, \reference\Plant $ePlant, array $filters): string {
		return self::urlCropPlan($eStructure, $filters, ['plant' => $ePlant['fqn']]);
	}

	/**
	 * La fiche en branches qui ouvre le corps du panneau : l'espèce, puis ce que la fiche compte, les filtres qui la
	 * réduisent et l'avis global quand il est seul. Sous le seuil, l'espèce seule.
	 */
	protected function getVarietyRecord(\structure\Structure $eStructure, \reference\Plant $ePlant, array $sheet, array $rating, array $filters): string {

		$items = $this->getVarietySpecies($eStructure, $ePlant, $filters);

		if($sheet['shown']) {
			$items .= \main\DesignUi::getRecordItem(s("Cultures"), \util\TextUi::number($sheet['cultivations']));
			$items .= \main\DesignUi::getRecordItem(s("Fermes"), \util\TextUi::number($sheet['structures']));
		}

		$narrowed = [];

		// Le mode prend la teinte de son mode, comme sur une parcelle ; le reste n'en a pas.
		if($filters['mode'] !== NULL) {
			$narrowed[] = '<span class="badge '.match($filters['mode']) {
				\aggregate\Cultivation::OPEN_FIELD => 'badge-production',
				\aggregate\Cultivation::GREENHOUSE => 'badge-greenhouse',
			}.'">'.self::getModeName($filters['mode']).'</span>';
		}

		if($filters['altitude'] !== NULL) {
			$narrowed[] = '<span class="badge badge-neutral">'.self::getAltitudeNames()[$filters['altitude']].'</span>';
		}

		if($filters['climate'] !== NULL) {
			$narrowed[] = '<span class="badge badge-neutral">'.self::getClimateFilterNames()[$filters['climate']].'</span>';
		}

		if($narrowed !== []) {
			$items .= \main\DesignUi::getRecordItem(s("Filtres"), implode(' ', $narrowed));
		}

		// Seule, faute de critère au seuil : à côté des critères, ce vote à part se lit comme leur moyenne (décidé le 2026-11-05).
		if($rating['overall'] !== NULL and $rating['criteria'] === []) {

			$overall = \main\DesignUi::getRating($rating['overall']['value'], $rating['overall']['structures']);

			if($narrowed !== []) {
				$overall .= $this->getVarietyRatingScope();
			}

			$items .= \main\DesignUi::getRecordItem(VarietyUi::p('ratingOverall')->label, $overall);

		}

		return \main\DesignUi::getRecord('<ul class="util-record-list">'.$items.'</ul>', 'plain', class: 'mb-2');

	}

	/**
	 * Les créneaux d'une fiche sur une seule frise de l'année. Chaque créneau est rendu, caché sauf celui que la page
	 * choisit : passer d'un mois à l'autre ne demande rien au serveur.
	 *
	 * La fiche d'une variété et le calendrier d'une espèce en vue simple ont la même forme. Sans variété, c'est l'espèce :
	 * l'onglet la nomme déjà, la création ne porte aucune variété, et les variétés les plus cultivées du mois se lisent
	 * sous la frise, le bloc de création à côté. On y arrive aussi depuis la carte d'un mois, dont l'ancre désigne ce mois
	 * et le choisit.
	 *
	 * La colonne choisie dit le mois, et l'axe le créneau de la semaine sous le pointeur quand elle en a un, celui du mois
	 * sinon, comme le bloc de création : aucun titre ne les nomme (décidé le 2026-12-06), et une semaine qui se rabat sur
	 * son mois ne se distingue que par la colonne, teintée en entier.
	 */
	protected function getSheetSlots(\structure\Structure $eStructure, array $sheet, array $filters, \reference\PlantVariety $ePlantVariety, Plant $ePlantCreate, ?int $arrival): string {

		// La fiche s'ouvre aussi seule, par son adresse ou depuis une série, sans la page de l'espèce qui charge ce script.
		\Asset::js('plant', 'community.js');

		$isPlant = $ePlantVariety->empty();
		$action = self::getActionShown($filters);

		$h = '<div class="community-block community-variety-slots'.($isPlant ? ' is-plant' : '').'" onrender="'.encode('PlantCommunity.listenVariety(this)').'">';

			// Sur une variété, le titre nomme l'étape, à la couleur de l'implantation sur la frise ; sur l'espèce, l'onglet la nomme.
			$title = $isPlant ?
				'' :
				'<h3>'.match($action) {
					\series\Cultivation::PLANTING => s("Créneaux par {action}", ['action' => '<span class="community-variety-action">'.s("plantation").'</span>']),
					\series\Cultivation::SOWING => s("Créneaux par {action}", ['action' => '<span class="community-variety-action">'.s("semis").'</span>']),
				}.'</h3>';

			if($sheet['slots'] === []) {

				$h .= $title;
				$h .= \main\DesignUi::getBlockEmpty(s("Aucun créneau commun"), s("Les fermes qui cultivent cette variété l'implantent à des périodes trop dispersées pour dessiner un créneau."));

			} else {

				// Sous un filtre de mode, la part sous abri ne dit plus que ce filtre.
				$hasGreenhouse = ($filters['mode'] === NULL);

				$months = array_column($sheet['slots'], 'month');

				// Un mois de l'accueil mène au créneau que la page a retenu pour lui (`CommunityLib::getArrival()`).
				$isArrival = ($arrival !== NULL);

				$chosen = $isArrival ?
					array_search($arrival, $months, TRUE) :
					array_search($sheet['structuresPeak'], array_column($sheet['slots'], 'structures'), TRUE);

				// Les anneaux des mois se lisent par la légende des modes, et se taisent avec elle. Les deux se taisent quand une part est nulle : un anneau plein ne dit rien que la fiche ne dise.
				$withModes = ($hasGreenhouse and $sheet['modes'] !== [] and min($sheet['modes']) > 0);

				$modes = $withModes ? $this->getVarietyModes($sheet['modes']) : '';

				// Sur une variété, la légende des modes à droite du titre ; sur l'espèce, les légendes dans la colonne de droite
				if($isPlant === FALSE) {
					$h .= \main\DesignUi::getActionBar($title, $modes, 'community-variety-head');
				}

				$frises = self::getVarietyFrises($sheet);
				$friseChosen = 'm'.$sheet['slots'][$chosen]['month'];

				$grid = $this->getVarietyGrid($sheet, $frises, $chosen, $friseChosen, $withModes, $isPlant);
				$legend = $this->getBarLegend($action, $sheet['hasSeedling'], NULL);

				$weeks = '';

				foreach($frises as $key => $slot) {
					$weeks .= '<div class="community-variety-weeks util-annotation'.($key === $friseChosen ? '' : ' hide').'" data-variety-frise="'.$key.'">'.$this->getVarietyWeeks($slot, $action, $sheet['hasSeedling']).'</div>';
				}

				$creates = '';

				if($ePlantCreate->notEmpty()) {

					foreach($frises as $key => $slot) {

						$week = str_starts_with($key, 'w') ? $slot['week'] : NULL;

						$url = $isPlant ?
							self::urlCreateFromSlot($eStructure, $ePlantCreate, $slot, ['id' => NULL], $filters, week: $week) :
							self::urlCreateFromSlot($eStructure, $ePlantCreate, $slot, ['id' => $ePlantVariety['id']], $filters, TRUE, $week);

						$creates .= $this->getSlotCreate($slot, $key, $key === $friseChosen, $action, $filters['seedlingCreate'], $url, $isArrival and $key === $friseChosen, $isPlant);

					}

				}

				// Sur l'espèce, la grille des mois a la largeur des variétés du mois, et les légendes passent à droite, au-dessus
				// de « Créer la série ». Sous 768 px, une seule colonne : la grille, les légendes, puis le reste.
				if($isPlant) {

					$content = $grid.$weeks;
					$content .= '<div class="community-variety-popular">';
						foreach($sheet['slots'] as $index => $slot) {
							$content .= $this->getSlotPopular($eStructure, $slot, $index, $index === $chosen, $filters);
						}
					$content .= '</div>';

					$side = '<div class="community-variety-legends">'.$modes.$legend.'</div>';
					$side .= $creates;

					$h .= \main\DesignUi::getLayoutAside($content, $side, 'sm', attributes: ['class' => 'community-variety-layout']);

				} else {
					$h .= $grid.$legend.$weeks.$creates;
				}

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les créneaux que la frise peut montrer, celui de chaque mois (`m4`) et de chaque semaine qui a le sien (`w16`).
	 */
	protected static function getVarietyFrises(array $sheet): array {

		$frises = [];

		foreach($sheet['slots'] as $slot) {
			$frises['m'.$slot['month']] = $slot;
		}

		foreach($sheet['weeks'] as $slot) {
			$frises['w'.$slot['week']] = $slot;
		}

		return $frises;

	}

	/**
	 * « Créer la série » sous la frise, sur le créneau qu'elle montre : la saison, puis ce que le formulaire recevra, sous
	 * ses libellés, avec les règles de `\series\CultivationLib::prepareFromSlot()` et `prepareFromSheetWeeks()` : le mode
	 * que le Lib a posé sur le créneau, le plant de la page, le semis en pépinière d'un plant autoproduit et la récolte
	 * quand leurs médianes existent. La variété ne s'y redit pas, la fiche la porte en titre. Une semaine hors de la
	 * saison, une récolte de l'année suivante ou un semis de la précédente, dit son année. Sur l'espèce, le bloc se tient
	 * dans la colonne étroite à côté des variétés, ses lignes l'une sous l'autre.
	 */
	protected function getSlotCreate(array $slot, string $key, bool $isShown, string $action, ?string $seedling, string $url, bool $isArrival, bool $isAside): string {

		$season = $slot['season'];
		$year = fn(int $week) => $season + (int)floor(($week - 1) / 52);

		$weeks = function(int $from, int $to) use($season, $year): string {

			if($to <= $from) {
				return ($year($from) === $season) ?
					s("s{value}", $this->getCycleWeek($from)) :
					s("s{week} de {year}", ['week' => $this->getCycleWeek($from), 'year' => $year($from)]);
			}

			if($year($from) === $season and $year($to) === $season) {
				return s("s{from} à s{to}", ['from' => $this->getCycleWeek($from), 'to' => $this->getCycleWeek($to)]);
			} else if($year($from) === $year($to)) {
				return s("s{from} à s{to} de {year}", ['from' => $this->getCycleWeek($from), 'to' => $this->getCycleWeek($to), 'year' => $year($to)]);
			} else {
				return s("s{from} de {yearFrom} à s{to} de {yearTo}", ['from' => $this->getCycleWeek($from), 'yearFrom' => $year($from), 'to' => $this->getCycleWeek($to), 'yearTo' => $year($to)]);
			}

		};

		$implantation = match($action) {
			\series\Cultivation::PLANTING => $seedling,
			\series\Cultivation::SOWING => \series\Cultivation::SOWING,
		};

		$items = [
			s("Saison") => $season,
			\series\SeriesUi::p('mode')->label => \series\SeriesUi::p('mode')->values[$slot['mode']],
		];

		if($implantation !== NULL) {
			$items[\series\CultivationUi::p('seedling')->label] = \series\CultivationUi::p('seedling')->values[$implantation];
		}

		if($action === \series\Cultivation::SOWING) {
			$items[s("Semis")] = $weeks($slot['medianStart'], $slot['medianStart']);
		} else {

			if($implantation === \series\Cultivation::YOUNG_PLANT and $slot['medianSeedling'] !== NULL) {
				$items[s("Semis")] = $weeks($slot['medianSeedling'], $slot['medianSeedling']);
			}

			$items[s("Plantation")] = $weeks($slot['medianStart'], $slot['medianStart']);

		}

		if($slot['medianHarvestFrom'] !== NULL and $slot['medianHarvestTo'] !== NULL) {
			$items[s("Récolte")] = $weeks($slot['medianHarvestFrom'], $slot['medianHarvestTo']);
		}

		$button = '<a href="'.$url.'" class="btn '.($isArrival ? 'btn-primary' : 'btn-outline-primary').'">'.s("Créer une série").'</a>';

		$h = '<div class="util-block-info community-variety-create'.($isAside ? '' : ' mt-3').($isShown ? '' : ' hide').'" data-variety-frise="'.$key.'">';
			$h .= \Asset::icon('calendar-plus', ['class' => 'util-block-icon']);
			$h .= '<div class="util-block-info-text">';
				$h .= '<div class="util-block-info-title">'.s("Créer la série").'</div>';
				$h .= '<dl class="util-presentation mt-1 '.($isAside ? 'util-presentation-auto util-presentation-1' : 'util-presentation-3').'">';
					foreach($items as $label => $value) {
						$h .= '<dt>'.$label.'</dt><dd>'.$value.'</dd>';
					}
				$h .= '</dl>';
				if($isAside) {
					$h .= '<div class="mt-1">'.$button.'</div>';
				}
			$h .= '</div>';
			if($isAside === FALSE) {
				$h .= '<div class="util-block-info-actions">'.$button.'</div>';
			}
		$h .= '</div>';

		return $h;

	}

	/**
	 * Les variétés les plus cultivées d'un mois de l'espèce, sous la frise, dans le tableau de l'onglet Variétés
	 * populaires : la colonne choisie dit le mois, la table n'a ni titre ni colonne des mois. Un mois dont aucune variété
	 * n'atteint le seuil le dit à la place de la table, et suit le mois choisi comme elle.
	 */
	protected function getSlotPopular(\structure\Structure $eStructure, array $slot, int $index, bool $isShown, array $filters): string {

		if($slot['varieties'] === []) {
			return '<div'.($isShown ? ' class="is-shown"' : '').' data-variety-slot="'.$index.'">'.\main\DesignUi::getBlockEmpty(
				s("Aucune variété à montrer"),
				s("Trop peu de fermes implantent une même variété en {month} pour en montrer une.", ['month' => \util\DateUi::months()[$slot['month']]])
			).'</div>';
		}

		// La jauge d'une variété se rapporte à la première du mois, comme dans l'onglet à la plus cultivée de l'espèce.
		$structuresPeak = $slot['varieties'][0]['structures'];

		$h = '<div'.($isShown ? ' class="is-shown"' : '').' data-variety-slot="'.$index.'">';

			$h .= '<div class="util-table util-table-hover util-table-stack util-list-cards community-varieties">';

				$h .= '<div class="util-table-head">';
					$h .= '<div>'.s("Variété").'</div>';
					$h .= '<div>'.s("Fermes").'</div>';
					$h .= '<div></div>';
				$h .= '</div>';

				foreach($slot['varieties'] as $variety) {
					$h .= $this->getVarietyRow($eStructure, $variety, $structuresPeak, FALSE, FALSE, NULL, FALSE, $filters);
				}

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * La grille des mois (`util-months-grid`) : par mois, une barre fine à la hauteur de son nombre de fermes, rapporté au
	 * mois le plus suivi, pleine sur le mois choisi (décidé le 2026-12-06), puis le nom du mois avec l'anneau de ses
	 * cultures en plein champ et sous abri. Le nombre de fermes s'écrit en clair au-dessus de la barre du mois visé ou
	 * choisi, sans bulle (retour du 2026-12-07). La colonne d'un mois qui a un créneau est un seul lien sur la barre et
	 * le nom, et sa teinte s'arrête au-dessus de l'axe, qui suit sous elle toute l'année.
	 * Sur l'espèce, chaque mois porte l'ancre qu'ouvre la carte d'un mois (CommunityMonthUi::urlPlant()).
	 *
	 * Le script lit la frise de chaque semaine des mois qui ont un créneau (`data-variety-weeks`), celle de la semaine si
	 * elle en a une, celle du mois sinon, et les semaines de chaque colonne (`data-variety-months`).
	 */
	protected function getVarietyGrid(array $sheet, array $frises, int $chosen, string $friseChosen, bool $withModes, bool $withAnchors): string {

		$slotsByMonth = array_flip(array_column($sheet['slots'], 'month'));

		$frisesByWeek = [];
		$weeksByMonth = [];

		// La hauteur de chaque mois, que la colonne et sa barre portent
		$bars = [];

		foreach($slotsByMonth as $month => $index) {

			$weeksByMonth[$month] = $sheet['weeksByMonth'][$month];

			foreach($sheet['weeksByMonth'][$month] as $week) {
				$frisesByWeek[$week] = array_key_exists('w'.$week, $frises) ? 'w'.$week : 'm'.$month;
			}

		}

		$h = '<div class="util-months-grid community-variety-grid" data-variety-weeks="'.encode(json_encode($frisesByWeek, JSON_FORCE_OBJECT)).'" data-variety-months="'.encode(json_encode((object)$weeksByMonth)).'">';

			foreach(\util\DateUi::months('short') as $month => $name) {

				$label = '<span class="community-variety-month">'.encode(mb_strtoupper(mb_substr($name, 0, 1))).'<span class="community-variety-month-rest">'.encode(mb_substr($name, 1)).'</span></span>';

				if(array_key_exists($month, $slotsByMonth) === FALSE) {
					$h .= '<span class="util-months-grid-column" style="--month: '.$month.'"><span class="community-variety-cell">'.$label.'</span></span>';
					continue;
				}

				$index = $slotsByMonth[$month];
				$slot = $sheet['slots'][$index];

				$bar = round($slot['structures'] / $sheet['structuresPeak'], 3);
				$bars[$month] = $bar;

				$h .= '<a tabindex="0" '.($withAnchors ? 'id="community-slot-'.$month.'" ' : '').'class="util-months-grid-column'.($index === $chosen ? ' selected' : '').'" style="--month: '.$month.'; --bar: '.$bar.'" data-variety-go="'.$index.'" data-month="'.$month.'">';
					// Au téléphone, le mois tient le nombre seul : « 83 fermes » passerait le bord d'un mois de bout d'année
					$h .= '<span class="community-variety-value">';
						$h .= \util\TextUi::number($slot['structures']);
						$h .= '<span class="hide-xs-down">'.p("ferme", "fermes", $slot['structures']).'</span>';
					$h .= '</span>';
					$h .= '<span class="community-variety-cell">';
						$h .= $label;
						if($withModes) {
							$h .= \main\DesignUi::getRing([[$slot['modes'][\series\Series::OPEN_FIELD], 'open-field-dark'], [$slot['modes'][\series\Series::GREENHOUSE], 'greenhouse-light']], 'var(--community-variety-ring-width)', TRUE);
						}
					$h .= '</span>';
				$h .= '</a>';

			}

			$h .= '<div class="util-bars util-bars-thin community-variety-bars" style="--bars: 12">';

				foreach(\util\DateUi::months('short') as $month => $name) {

					if(array_key_exists($month, $slotsByMonth) === FALSE) {
						$h .= '<span></span>';
						continue;
					}

					$index = $slotsByMonth[$month];

					$h .= '<span'.($index === $chosen ? ' class="util-bars-selected"' : '').' data-variety-bar="'.$index.'" style="--bar: '.$bars[$month].'"></span>';

				}

			$h .= '</div>';

			$h .= '<div class="community-variety-axis">'.$this->getVarietyRail($frises, $friseChosen).'</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le plein champ et l'abri en parts des cultures de la fiche, en légende des anneaux des mois : chaque part marquée
	 * d'un petit anneau à la couleur que l'anneau du mois lui donne.
	 */
	protected function getVarietyModes(array $modes): string {

		$parts = [
			[\series\Series::OPEN_FIELD, \aggregate\Cultivation::OPEN_FIELD, 'open-field-dark'],
			[\series\Series::GREENHOUSE, \aggregate\Cultivation::GREENHOUSE, 'greenhouse-light'],
		];

		$entries = [];

		foreach($parts as [$key, $mode, $color]) {
			$entries[] = \main\DesignUi::getLegendItem(self::getModeName($mode).' '.s("{value} %", $modes[$key]), \main\DesignUi::getRing([[100, $color]], 'var(--community-variety-mark-width)'));
		}

		$h = \main\DesignUi::getLegend($entries);

		return $h;

	}

	/**
	 * Les semaines des étapes d'un créneau en une phrase, pour la ligne sous le créneau au téléphone, où la frise tait ses
	 * numéros, et pour l'aperçu au survol d'un mois.
	 */
	protected function getVarietyWeeks(array $slot, string $action, bool $hasSeedling): string {

		$parts = [];

		if($action === \series\Cultivation::PLANTING) {

			if($slot['medianSeedling'] !== NULL) {
				$parts[] = s("semis s{value}", $this->getCycleWeek($slot['medianSeedling']));
			} else if($hasSeedling) {
				$parts[] = s("semis non daté");
			}

			$parts[] = s("plantation s{value}", $this->getCycleWeek($slot['medianStart']));

		} else {
			$parts[] = s("semis s{value}", $this->getCycleWeek($slot['medianStart']));
		}

		if($slot['medianHarvestFrom'] === NULL) {
			$parts[] = s("récolte non datée");
		} else if($slot['medianHarvestTo'] <= $slot['medianHarvestFrom']) {
			$parts[] = s("récolte s{value}", $this->getCycleWeek($slot['medianHarvestFrom']));
		} else {
			$parts[] = s("récolte s{from} à s{to}", ['from' => $this->getCycleWeek($slot['medianHarvestFrom']), 'to' => $this->getCycleWeek($slot['medianHarvestTo'])]);
		}

		return ucfirst(implode(' · ', $parts));

	}

	/**
	 * L'axe du créneau montré, à plat sous les colonnes des mois : la pépinière et l'implantation en point suivi d'un
	 * pointillé jusqu'à l'étape suivante, la récolte en plage, une règle des 52 semaines au pied de l'axe et les semaines
	 * des étapes dessous. L'axe se clique, ou se choisit au clavier, pour verrouiller le créneau montré
	 * (`listenVariety()` de community.js). Les positions se comptent en
	 * semaines de l'axe continu, où une récolte d'octobre peut finir semaine 60 : elle repasse alors par janvier, comme la
	 * culture.
	 */
	protected function getVarietyRail(array $frises, string $friseChosen): string {

		// Les étapes, leurs pointillés, la récolte et le cadre sont ceux de la frise d'une variété, placés sur l'année
		// repliée par getRailSegments() : la fonction ne rend que le rail
		$track = '';

		foreach($frises as $key => $slot) {

			$track .= '<div class="community-variety-ranges'.($key === $friseChosen ? '' : ' hide').'" data-variety-frise="'.$key.'">';

				$start = $slot['medianStart'] - 0.5;
				$harvestFrom = ($slot['medianHarvestFrom'] === NULL) ? NULL : $slot['medianHarvestFrom'] - 1;
				$first = ($slot['medianSeedling'] === NULL) ? $start : $slot['medianSeedling'] - 0.5;

				if($slot['medianSeedling'] !== NULL) {
					$track .= $this->getVarietyStep('is-seedling', $first, $start);
				}

				$track .= $this->getVarietyStep('is-implantation', $start, $harvestFrom ?? $start);

				if($harvestFrom !== NULL) {
					foreach(self::getRailSegments($harvestFrom, $slot['medianHarvestTo']) as [$left, $width]) {
						$track .= '<span class="util-rail-range community-variety-harvest" '.attr('style', 'left: '.$left.'%; width: '.$width.'%').'></span>';
					}
				}

				// Le cadre de la frise verrouillée, du premier repère au dernier : une période qui passe le 1er janvier
				// court sur les deux bords, et son cadre sur toute l'année
				$pieces = self::getRailSegments($first, ($harvestFrom === NULL) ? $start : $slot['medianHarvestTo']);
				$left = min(array_column($pieces, 0));
				$right = max(array_map(fn($piece) => $piece[0] + $piece[1], $pieces));

				$track .= '<span class="community-variety-frame" '.attr('style', 'left: '.$left.'%; width: '.round($right - $left, 3).'%').'></span>';

			$track .= '</div>';

		}

		$content = '';

		foreach($frises as $key => $slot) {
			$content .= '<div class="community-variety-marks'.($key === $friseChosen ? '' : ' hide').'" data-variety-frise="'.$key.'">'.\main\DesignUi::getRailMarks($this->getVarietyMarks($slot)).'</div>';
		}

		return \main\DesignUi::getRail(100, [], flat: TRUE, class: 'util-rail-ruler community-variety-rail', attributes: ['tabindex' => '0'], track: $track, content: $content);

	}

	/**
	 * Une étape en point, à `$from`, suivie d'un pointillé jusqu'à `$to`, en semaines de l'axe continu.
	 */
	protected function getVarietyStep(string $class, float $from, float $to): string {

		$h = '<span class="community-variety-dot '.$class.'" '.attr('style', 'left: '.self::getRailPosition($from).'%').'></span>';

		foreach(self::getRailSegments($from, $to) as [$left, $width]) {
			$h .= '<span class="community-variety-line" '.attr('style', 'left: '.$left.'%; width: '.$width.'%').'></span>';
		}

		return $h;

	}

	/**
	 * Les semaines des étapes sous la frise (`DesignUi::getRailMarks()`), à leur place sur l'année repliée : une étape
	 * qui passe le 1er janvier se lit à gauche, avec la semaine de l'autre année, et l'écart qui y mène repasse par le
	 * bord droit. Le bout d'une récolte se pose au bord droit de sa dernière semaine, 100 % pour la semaine 52.
	 */
	protected function getVarietyMarks(array $slot): array {

		// L'axe compte 52 semaines par an : les écarts se datent sur une année qui n'en a pas 53, pas plus que la
		// précédente, pour qu'un écart qui passe un 1er janvier ne compte pas une semaine que l'axe n'a pas
		$long = fn(int $year) => (date('W', mktime(0, 0, 0, 12, 28, $year)) === '53');
		$year = \Clock::year();

		while($long($year - 1) or $long($year)) {
			$year++;
		}

		$week = function(int $value) use($year): string {
			$shift = (int)floor(($value - 1) / 52);
			return sprintf('%d-W%02d', $year + $shift, $value - 52 * $shift);
		};

		$marks = [];

		if($slot['medianSeedling'] !== NULL) {
			$marks[] = [self::getRailPosition($slot['medianSeedling'] - 0.5), $week($slot['medianSeedling'])];
		}

		$marks[] = [self::getRailPosition($slot['medianStart'] - 0.5), $week($slot['medianStart'])];

		if($slot['medianHarvestFrom'] !== NULL) {

			$marks[] = [self::getRailPosition($slot['medianHarvestFrom'] - 1), $week($slot['medianHarvestFrom'])];

			// Une récolte de moins de trois semaines n'a pas la place d'écrire son dernier numéro à côté du premier.
			if($slot['medianHarvestTo'] - $slot['medianHarvestFrom'] >= 2) {
				$marks[] = [round(self::getRailPosition($slot['medianHarvestTo'] - 1) + 100 / 52, 3), $week($slot['medianHarvestTo']), TRUE];
			}

		}

		return $marks;

	}

	/**
	 * Une position de l'axe continu, en semaines, ramenée en pourcentage de l'année.
	 */
	protected static function getRailPosition(float $week): float {
		return round(fmod(fmod($week, 52) + 52, 52) / 52 * 100, 3);
	}

	/**
	 * Une période de l'axe continu, en semaines, découpée en morceaux de l'année [gauche, largeur] en pourcentage : celle
	 * qui passe le 1er janvier repart du bord gauche.
	 */
	protected static function getRailSegments(float $from, float $to): array {

		$span = $to - $from;

		if($span >= 52) {
			return [[0, 100]];
		}

		$start = fmod(fmod($from, 52) + 52, 52);
		$stop = $start + $span;

		$percent = fn(float $week) => round($week / 52 * 100, 3);

		if($stop <= 52) {
			return [[$percent($start), $percent($span)]];
		}

		return [[$percent($start), $percent(52 - $start)], [0, $percent($stop - 52)]];

	}

	/**
	 * La tête d'un créneau du Calendrier en vue experte : le mois, le nombre de fermes et sa jauge, la part sous abri et
	 * le chevron du pli. Chacun a sa piste, pour que les têtes s'alignent d'un créneau à l'autre (`community.css`). La
	 * piste de l'abri reste sur un créneau qui tait sa part, dès qu'un autre l'écrit.
	 */
	protected function getLineHead(int $month, int $structures, int $peak, ?int $greenhouse, bool $hasGreenhouse, bool $isFoldable): string {

		$h = '<div class="community-line-head">';

			$h .= '<b class="community-line-month">'.ucfirst(\util\DateUi::months('full')[$month]).'</b>';
			$h .= self::getStructuresShare($structures, $peak, TRUE);

			if($hasGreenhouse) {
				$h .= '<span class="community-line-greenhouse">'.(($greenhouse !== NULL) ? self::getGreenhouse($greenhouse) : '').'</span>';
			}

			if($isFoldable) {
				$h .= \main\DesignUi::getDeckChevron();
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * La frise fine d'un créneau, en semaines de l'axe : les médianes du semis et de l'implantation,
	 * la barre de récolte et les semaines entre elles. `$delay` est l'écart dessiné entre l'implantation
	 * et le début de récolte, pas la médiane des délais de chaque culture : le lecteur doit retrouver
	 * sur l'axe le nombre qu'il lit.
	 */
	protected function getSlotMarks(?int $seedling, int $start, ?int $harvestFrom, ?int $harvestTo, ?int $delay): string {

		$h = '<div class="community-variety-panel-track">';

			$h .= '<div class="community-steps-delays community-variety-panel-marks">';

				// L'unité s'écrit une fois par frise, sur le plus long des morceaux qui portent un nombre, compté en colonnes
				// de la grille et non en semaines du délai : coupé au Nouvel An, un long délai écrit son nombre sur un morceau
				// plus court que celui d'un délai voisin. À égalité, elle revient au délai de récolte, celui qu'on vient lire
				// pour poser une série. Le choix se fait ici, avec celui des traits dessinés : la pépinière n'en est un que si
				// l'appelant la montre.
				$seedlingColumns = ($seedling !== NULL) ? $this->getLabelledColumns($seedling, $start) : 0;
				$harvestColumns = ($harvestFrom !== NULL and $delay > 0) ? $this->getLabelledColumns($start, $harvestFrom) : 0;

				if($seedling !== NULL) {
					$h .= $this->getDelay(['from' => $seedling, 'to' => $start, 'weeks' => $start - $seedling], withUnit: $seedlingColumns > $harvestColumns);
					$h .= '<div class="community-range-median is-seedling" '.attr('style', 'grid-row: 1; grid-column: '.(2 * $this->getCycleWeek($seedling) - 1).' / span 2').'></div>';
				}

				if($harvestFrom !== NULL) {

					foreach($this->getCycleSegments($harvestFrom, max($harvestTo, $harvestFrom + 1)) as [$segmentStart, $segmentStop]) {
						$h .= '<div class="community-variety-panel-harvest" '.attr('style', 'grid-column: '.$segmentStart.' / '.$segmentStop).'></div>';
					}

					if($delay > 0) {
						$h .= $this->getDelay(['from' => $start, 'to' => $harvestFrom, 'weeks' => $delay], withUnit: $harvestColumns >= $seedlingColumns);
					}

				}

				$h .= '<div class="community-range-median is-implantation" '.attr('style', 'grid-row: 1; grid-column: '.(2 * $this->getCycleWeek($start) - 1).' / span 2').'></div>';

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les semaines de la frise d'un créneau, écrites dans son pli : une ligne trop étroite retire le nombre d'un trait
	 * court (`community.css`), et c'est le pli qui le donne alors. Seul le navigateur sait quel nombre la feuille a retiré :
	 * `PlantCommunity.listenLines()` montre ce paragraphe quand il en manque un.
	 */
	protected function getSlotDurations(?int $seedling, int $start, ?int $delay): string {

		$durations = [];

		if($seedling !== NULL and $start > $seedling) {
			$durations[] = p("Semis en pépinière {value} semaine avant l'implantation.", "Semis en pépinière {value} semaines avant l'implantation.", $start - $seedling);
		}

		if($delay !== NULL and $delay > 0) {
			$durations[] = p("Récolte {value} semaine après l'implantation.", "Récolte {value} semaines après l'implantation.", $delay);
		}

		return ($durations === []) ? '' : '<p class="community-line-durations util-annotation">'.implode(' ', $durations).'</p>';

	}

	/**
	 * Le nombre de fermes, suivi d'une barre rapportée au plus grand nombre de l'écran, l'espèce, la variété ou le
	 * créneau le plus suivi : espèces de l'accueil, variétés d'une espèce ou d'un mois et créneaux se comparent d'une
	 * rangée à l'autre.
	 * La barre reste neutre : le bleu dit la récolte, et les points le semis et l'implantation.
	 * Un créneau, qu'aucun en-tête de colonne ne nomme, écrit l'unité avec le nombre (`$withUnit`).
	 */
	public static function getStructuresShare(int $structures, int $peak, bool $withUnit = FALSE): string {

		$h = '<span class="community-structures-share">';
			if($withUnit) {
				$h .= '<span class="community-line-count">'.p("{value} ferme", "{value} fermes", $structures, ['value' => \util\TextUi::number($structures)]).'</span>';
			} else {
				// Au téléphone, l'en-tête qui nomme la colonne part : le nombre prend son unité, que la feuille imprime après lui.
				$h .= '<span class="community-structures-count util-table-unit" data-unit="'.encode(p("ferme", "fermes", $structures)).'">'.\util\TextUi::number($structures).'</span>';
			}
			$h .= \main\DesignUi::getProgress([[$structures, 'muted']], $peak);
		$h .= '</span>';

		return $h;

	}

	protected function getVarietyConduct(array $sheet, array $filters): string {

		$conduct = $sheet['conduct'];

		$h = '<div class="util-board-column'.(($conduct === NULL) ? '' : ' community-variety-conduct').'">';

			$h .= '<h3>'.s("Conduite").'</h3>';

			if($conduct === NULL) {

				$h .= \main\DesignUi::getBlockEmpty(s("Aucune conduite à comparer"), ($sheet['bedWidths'] === NULL) ?
					s("Trop peu de fermes pour donner une conduite.") :
					s("Trop peu de fermes sur une planche de {width} pour donner une conduite.", ['width' => self::getBedWidthLabel($sheet['bedWidths'])])
				);

			} else {

				$width = ['width' => self::getBedWidthLabel($conduct['bedWidths']), 'structures' => \util\TextUi::number($conduct['structures'])];

				$h .= '<p class="util-annotation">';
					if($conduct['isStructureBedWidth']) {
						$h .= s("Sur une planche de {width} comme la vôtre, d'après {structures} fermes.", $width);
					} else if($conduct['isNearestBedWidth']) {
						$h .= s("Sur une planche de {width}, la plus proche de la vôtre, d'après {structures} fermes.", $width);
					} else if($conduct['isMostPracticed']) {
						$h .= s("Sur une planche de {width}, la plus pratiquée, d'après {structures} fermes.", $width);
					} else {
						$h .= s("Sur une planche de {width}, d'après {structures} fermes.", $width);
					}
				$h .= '</p>';

				$h .= \main\DesignUi::getFigures([
					\main\DesignUi::getFigure((string)$conduct['rows'], p("rang", "rangs", $conduct['rows'])),
					\main\DesignUi::getFigure(match(self::getActionShown($filters)) {
						\series\Cultivation::PLANTING => s("{value} plants/m²", self::getDensity($conduct['density'])),
						\series\Cultivation::SOWING => s("{value} plantes/m²", self::getDensity($conduct['density'])),
					}, s("passe-pieds inclus")),
				]);

			}

		$h .= '</div>';

		return $h;

	}

	protected function getVarietyRatingScope(): string {
		return '<div class="util-annotation">'.s("Avis de tous climats, de toutes altitudes et de tous modes de culture.").'</div>';
	}

	protected function getVarietyLower(string $conduct, array $rating, array $filters): string {

		$h = $conduct;

		if($rating['criteria'] !== []) {

			$h .= '<div class="util-board-column">';

				$h .= '<h3>'.s("Critères notés").'</h3>';

				// Les avis ne se filtrent pas : la phrase se pose sous le titre des critères, qu'elle qualifie, et non dans la tête de la fiche.
				if($filters['mode'] !== NULL or $filters['altitude'] !== NULL or $filters['climate'] !== NULL) {
					$h .= $this->getVarietyRatingScope();
				}

				$rows = '';

				foreach($rating['criteria'] as $criterion) {
					$rows .= \main\DesignUi::getRow('div', '<span>'.encode($criterion['name']).'</span>'.\main\DesignUi::getRating($criterion['value'], $criterion['structures']));
				}

				$h .= \main\DesignUi::getRows($rows);

			$h .= '</div>';

		}

		return ($h === '') ? '' : '<div class="community-block util-board-columns">'.$h.'</div>';

	}

	public static function getAltitudeNames(): array {

		return [
			'0-400' => s("0 - 400 m"),
			'400-700' => s("400 - 700 m"),
			'700-1000' => s("700 - 1000 m"),
			'1000-plus' => s("+ 1000 m"),
		];

	}

	protected function getVarietyRow(\structure\Structure $eStructure, array $row, int $structuresPeak, bool $withMonths, bool $hasRatings, ?array $rating, bool $hasGreenhouse, array $filters): string {

		$h = '<a class="util-table-row" href="'.self::urlVariety($eStructure, $row['id'], $filters).'">';

			$h .= '<div><b>'.encode($row['name']).'</b></div>';

			$h .= '<div class="text-end util-table-stack-action">'.self::getStructuresShare($row['structures'], $structuresPeak).'</div>';

			// Les variétés d'un créneau ne parlent que de son mois : elles n'ont pas de colonne des mois.
			if($withMonths) {

				$peak = max($row['months']);

				// Aucun mois ne réunit assez de fermes : la fiche le dit, un graphique vide ne dirait rien.
				if($peak > 0) {

					// Au téléphone, l'histogramme reprend le nom de sa colonne, que la feuille imprime au-dessus de lui.
					$h .= '<div class="community-variety-months" data-label="'.encode(s("Mois d'implantation")).'">';
						$h .= '<div class="util-bars community-variety-bars">';
							foreach($row['months'] as $structures) {
								$h .= '<span style="--bar: '.round($structures / $peak, 2).'"></span>';
							}
						$h .= '</div>';
						$h .= \toolbox\CompositionUi::getMonthsAxis('community-variety-months-axis');
					$h .= '</div>';

				} else {
					$h .= '<div class="community-variety-months util-annotation">'.s("Mois trop dispersés").'</div>';
				}

			}

			if($hasGreenhouse) {
				$h .= self::getGreenhouseCell('community-varieties-greenhouse', $row['greenhouse']);
			}

			if($hasRatings) {
				$h .= ($rating === NULL) ? '<div></div>' : '<div data-label="'.encode(s("Avis")).'">'.\main\DesignUi::getRating($rating['value'], $rating['structures']).'</div>';
			}

			$h .= '<div class="text-end hide-sm-down">'.\Asset::icon('chevron-right').'</div>';

		$h .= '</a>';

		return $h;

	}

	protected static function getClimateName(string $climate): string {

		return match($climate) {
			\aggregate\Calendar::OCEANIC => s("climat océanique"),
			\aggregate\Calendar::CONTINENTAL => s("climat continental"),
			\aggregate\Calendar::MEDITERRANEAN => s("climat méditerranéen"),
			\aggregate\Calendar::MOUNTAIN => s("montagne"),
		};

	}

	/**
	 * Une espèce qui lit ensemble plantation et semis direct (`action` à NULL, CommunityLib::getFilters())
	 * prend le mot et la teinte de la plantation (décidé le 2026-11-05).
	 *
	 * C'est l'implantation que la page montre, d'où qu'elle vienne. Le filtre `actionShown` n'en dit que l'origine :
	 * posé quand un lien l'a fait ouvrir sans choix de la personne, NULL quand elle l'a demandée ou que la page ouvre la
	 * sienne.
	 */
	public static function getActionShown(array $filters): string {
		return $filters['action'] ?? \series\Cultivation::PLANTING;
	}

	/**
	 * L'onglet des créneaux nomme l'implantation que les filtres montrent, celle que ses frises dessinent.
	 */
	protected static function getCalendarTab(array $filters): string {

		return match(self::getActionShown($filters)) {
			\series\Cultivation::PLANTING => s("Calendrier de plantation"),
			\series\Cultivation::SOWING => s("Calendrier de semis"),
		};

	}

	public static function getAction(string $action): string {

		return match($action) {
			\series\Cultivation::PLANTING => s("Plantation"),
			\series\Cultivation::SOWING => s("Semis direct"),
		};

	}

	/**
	 * Comment les autres montent cette espèce, sur une largeur de planche.
	 *
	 * Une conduite n'est pas une moyenne : c'est un cas réel — une largeur, un nombre
	 * de rangs, un écartement, un mode — que plusieurs structures pratiquent à
	 * l'identique. La largeur ouverte est celle qu'a choisie le Lib : la plus proche de
	 * celle demandée ou réglée, et une largeur gérée qui ne porte rien reste ouverte,
	 * l'écran le constate au lieu d'en montrer une autre sous son titre.
	 *
	 * D'abord la densité et l'objectif de rendement moyens de chaque mode, puis ses
	 * trois conduites les plus pratiquées, planche dessinée (2026-09-21 et
	 * 2026-11-05). Sous toutes les largeurs, les moyennes seules.
	 */
	protected function getConducts(\structure\Structure $eStructure, array $conducts, array $filters): string {

		$h = '';

		// Une espèce sans aucune conduite n'ouvre aucune largeur : chaque option du filtre mènerait au même écran.
		if($conducts['bedWidth'] !== NULL) {
			$h .= $this->getBedWidthFilter($eStructure, $filters, $conducts['widths']);
		}

		if($conducts['bedWidth'] === NULL) {

			$h .= \main\DesignUi::getBlockEmpty(s("Aucune conduite à comparer"), s("Aucune conduite n'atteint {floor} fermes, quelle que soit la largeur de planche.", [
				'floor' => \aggregate\CultivationSetting::CONDUCT_STRUCTURES_MIN,
			]));

		} else if($conducts['bedWidth'] === \aggregate\CultivationSetting::BED_WIDTH_ALL) {

			$h .= $this->getConductSummary($conducts['summary'], $conducts['yieldUnit']);

		} else if($conducts['modes'] === []) {

			$h .= \main\DesignUi::getBlockEmpty(s("Aucune conduite à comparer"), s("Aucune conduite sur une planche de {width} n'atteint {floor} fermes.", [
				'width' => self::getBedWidthLabel($conducts['widths'][$conducts['bedWidth']]['bedWidths']),
				'floor' => \aggregate\CultivationSetting::CONDUCT_STRUCTURES_MIN,
			]));

		} else {

			$h .= $this->getConductSummary($conducts['summary'], $conducts['yieldUnit']);

			$h .= '<h3 class="mt-2">'.s("Espacements les plus populaires").'</h3>';

			if($filters['view'] === PlantSetting::COMMUNITY_VIEW_EXPERT) {
				$h .= $this->getConductMap($conducts['map'], $conducts['peak']);
			}

			foreach($conducts['modes'] as $mode => $conductsMode) {
				$h .= $this->getConductMode($mode, $conductsMode, $conducts['peak'], $conducts['yieldUnit']);
			}

		}

		$h .= '<div class="util-annotation mt-1">';
			$h .= s("Une conduite s'affiche à partir de {floor} fermes qui la pratiquent, et son objectif de rendement quand {yieldFloor} de ses cultures, venues de {floor} fermes, l'annoncent.", [
				'floor' => \aggregate\CultivationSetting::CONDUCT_STRUCTURES_MIN,
				'yieldFloor' => \aggregate\CultivationSetting::CONDUCT_YIELD_CULTIVATIONS_MIN,
			]);
		$h .= '</div>';

		return $h;

	}

	/**
	 * La densité et l'objectif de rendement moyens de chaque mode, chacun avec l'intervalle
	 * où se tient le gros des cultures. Un bloc par mode dans une grille, côte à côte quand
	 * la place le permet ; sous une largeur, ils précèdent les cartes des conduites, sous
	 * toutes les largeurs ils sont seuls. Des chiffres en ligne et non en tuiles : les
	 * tuiles sont celles de la tête de page.
	 */
	protected function getConductSummary(array $summary, string $yieldUnit): string {

		$h = '<h3 class="mt-2">'.s("Densité et rendement attendu moyens").'</h3>';

		$h .= '<div class="util-cards util-cards-fit community-conduct-summary">';

		foreach($summary as $mode => $values) {

			$density = $values['density'];
			$yield = $values['yieldExpected'];

			$h .= '<div class="conduct-mode-'.$mode.'">';

				// Côte à côte ou l'un sous l'autre, deux modes sont séparés par l'écart de la grille, pas par la marge du titre.
				$h .= '<div class="conduct-mode-title mt-0">'.self::getModeName($mode).'</div>';

				// La fourchette tient la place de l'intitulé
				$items = [
					\main\DesignUi::getFiguresLineItem(self::getDensity($density['average']).' <small>'.s("plants/m²").'</small>', NULL, more: self::getConductSpread(self::getDensity($density['low']), self::getDensity($density['high'])))
				];

				if($yield !== NULL) {
					$items[] = \main\DesignUi::getFiguresLineItem(self::getYield($yield['average'], $yieldUnit).' <small>'.self::getYieldUnitName($yieldUnit).'</small>', NULL, more: self::getConductSpread(self::getYield($yield['low'], $yieldUnit), self::getYield($yield['high'], $yieldUnit)));
				}

				$h .= \main\DesignUi::getFiguresLine($items, 'conduct-summary');

			$h .= '</div>';

		}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Là où se tiennent le plus souvent les cultures, du 20e au 80e centile. Deux bornes
	 * qui s'écrivent pareil ne bornent rien, et une moyenne posée au-dessus d'elles s'en
	 * écarterait : l'intervalle se tait.
	 */
	protected static function getConductSpread(string $low, string $high): string {

		if($low === $high) {
			return '';
		}

		return '<div class="util-figure-variation">'.s("souvent {low} à {high}", ['low' => $low, 'high' => $high]).'</div>';

	}

	/**
	 * Le choix de la largeur de planche, en tête du panneau : un rail posé seul au-dessus des conduites qu'il filtre,
	 * son libellé sur la même ligne, qui passe au-dessus du rail quand la ligne ne les tient pas. Pas util-page-filter, qui
	 * ouvre le corps d'un écran de collectif sous sa tête, avec sa marge basse.
	 *
	 * Les largeurs de la liste fermée sont toujours proposées, et elles seules, rangées
	 * par valeur croissante et non par fréquence : une échelle de mesure lue dans le
	 * désordre se parcourt deux fois, et la largeur ouverte se repère à sa pastille,
	 * pas à sa place. Une largeur que l'espèce ne porte pas reste cliquable et mène à
	 * un écran qui le dit.
	 */
	protected function getBedWidthFilter(\structure\Structure $eStructure, array $filters, array $widths): string {

		$url = fn(array $changes) => self::urlCropPlan($eStructure, $filters, $changes);

		$options = $this->getFilterOption(
			s("Toutes"),
			$url(['bedWidth' => \aggregate\CultivationSetting::BED_WIDTH_ALL]),
			$filters['bedWidth'] === \aggregate\CultivationSetting::BED_WIDTH_ALL
		);

		foreach($widths as $bedWidth => $width) {
			$options .= $this->getFilterOption(
				self::getBedWidthLabel($width['bedWidths']),
				$url(['bedWidth' => $bedWidth]),
				$filters['bedWidth'] === $bedWidth
			);
		}

		return \main\DesignUi::getFilter(s("Largeur de planche"), \main\DesignUi::getFilterOptions($options), inline: TRUE, class: 'mb-1');

	}

	/**
	 * Un groupe de largeurs se lit par ses bornes.
	 */
	protected static function getBedWidthLabel(array $bedWidths): string {

		if(count($bedWidths) === 1) {
			return s("{value} cm", $bedWidths[0]);
		}

		return s("{from} - {to} cm", ['from' => min($bedWidths), 'to' => max($bedWidths)]);

	}

	/**
	 * La vue experte : la grille nombre de rangs × écartement, un rond par conduite dont
	 * la surface suit le nombre de structures, plein champ et sous abri dans la même
	 * case. Elle montre toutes les conduites de la largeur, là où les cartes n'en
	 * gardent que trois par mode.
	 */
	protected function getConductMap(array $map, int $peak): string {

		$conducts = [];

		foreach($map['conducts'] as $conduct) {
			$conducts[$conduct['rows']][(string)$conduct['plantSpacing']][$conduct['mode']] = $conduct['structures'];
		}

		$h = '<div class="conduct-overview mb-1">';

			$h .= '<div class="conduct-map" style="--conduct-map-columns: '.count($map['spacings']).'">';

				$h .= '<div class="conduct-map-head"></div>';

				foreach($map['spacings'] as $spacing) {
					$h .= '<div class="conduct-map-head">'.s("{value} cm", self::getSpacing($spacing)).'</div>';
				}

				foreach($map['rows'] as $rows) {

					$h .= '<div class="conduct-map-rows">'.p("{value} rang", "{value} rangs", $rows).'</div>';

					foreach($map['spacings'] as $spacing) {

						$h .= '<div>';

							foreach(\aggregate\CultivationConductLib::MODES as $mode) {

								$structures = $conducts[$rows][(string)$spacing][$mode] ?? NULL;

								if($structures === NULL) {
									continue;
								}

								$size = self::plotNumber(3 * sqrt($structures / $peak));

								$h .= '<span class="conduct-map-dot conduct-mode-'.$mode.'" style="width: '.$size.'rem; height: '.$size.'rem">'.$structures.'</span>';

							}

						$h .= '</div>';

					}

				}

			$h .= '</div>';

			$h .= '<div class="conduct-overview-legend">';
				foreach($map['modes'] as $mode) {
					$h .= '<span class="conduct-mode-title conduct-mode-'.$mode.'">'.self::getModeName($mode).'</span>';
				}
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Un rendement à la précision de son unité : une pièce se compte, un kilo et une
	 * botte se fractionnent.
	 */
	protected static function getYield(float $yield, string $unit): string {

		return match($unit) {
			\aggregate\Cultivation::KG, \aggregate\Cultivation::BUNCH => \util\TextUi::number(round($yield, 1), NULL),
			\aggregate\Cultivation::UNIT => \util\TextUi::number(round($yield), 0),
		};

	}

	protected static function getYieldUnitName(string $unit): string {

		return match($unit) {
			\aggregate\Cultivation::KG => s("kg/m²"),
			\aggregate\Cultivation::UNIT => s("pièces/m²"),
			\aggregate\Cultivation::BUNCH => s("bottes/m²"),
		};

	}

	protected static function getYieldExpected(float $yield, string $unit): string {

		return s("objectif {value} {unit}", ['value' => self::getYield($yield, $unit), 'unit' => self::getYieldUnitName($unit)]);

	}

	/**
	 * Les conduites les plus pratiquées d'un mode, une carte chacune, sous un titre
	 * dans la couleur du mode.
	 */
	protected function getConductMode(string $mode, array $conductsMode, int $peak, string $yieldUnit): string {

		$h = '<div class="conduct-mode-'.$mode.'">';

			$h .= '<div class="conduct-mode-title">';
				$h .= self::getModeName($mode);
				if($conductsMode['total'] > count($conductsMode['top'])) {
					$h .= ' <small>'.s("les {value} plus pratiquées", count($conductsMode['top'])).'</small>';
				}
			$h .= '</div>';

			$h .= '<div class="util-cards util-cards-3 conduct-cards">';

				foreach($conductsMode['top'] as $conduct) {

					$h .= '<div class="util-card">';

						$h .= $this->getConductPlot($conduct);
						$h .= '<div class="util-card-title">'.p("{value} rang", "{value} rangs", $conduct['rows']).' '.s("à {value} cm", self::getSpacing($conduct['plantSpacing'])).'</div>';

						// La popularité est la raison pour laquelle la conduite est là : rapportée
						// à la plus pratiquée des deux modes, elle se compare d'une rangée à l'autre.
						$h .= '<div class="conduct-share">';
							$h .= '<span class="util-progress">';
								$h .= '<span class="util-progress-part" style="width: '.round($conduct['structures'] / $peak * 100).'%"></span>';
							$h .= '</span>';
							$h .= '<span class="conduct-share-value">'.p("{value} ferme", "{value} fermes", $conduct['structures'], ['value' => \util\TextUi::number($conduct['structures'])]).'</span>';
						$h .= '</div>';

						$h .= '<div class="util-figure-value"><span class="util-unit">'.self::getDensity($conduct['density']).' '.s("plants/m²").'</span><small class="conduct-density-note color-muted"> '.s("passe-pieds inclus").'</small></div>';

						$h .= '<div class="util-figure-variation">';
							$h .= p("{value} culture", "{value} cultures", $conduct['cultivations'], ['value' => \util\TextUi::number($conduct['cultivations'])]);
							if($conduct['yieldExpected'] !== NULL) {
								$h .= ' · '.self::getYieldExpected($conduct['yieldExpected'], $yieldUnit);
							}
						$h .= '</div>';

					$h .= '</div>';

				}

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	protected static function getModeName(string $mode): string {

		return match($mode) {
			\aggregate\Cultivation::OPEN_FIELD => s("Plein champ"),
			\aggregate\Cultivation::GREENHOUSE => s("Sous abri"),
		};

	}

	/**
	 * Un écartement au centimètre, et au demi quand la saisie en porte un : arrondi à
	 * l'entier, un écartement de 2,5 cm se lirait comme celui d'une autre conduite.
	 */
	protected static function getSpacing(float $spacing): string {

		return \util\TextUi::number($spacing, (floor($spacing) === $spacing) ? 0 : 1);

	}

	/**
	 * Le plan d'une planche, en perspective, sur deux mètres de long. Les passe-pieds ne se
	 * dessinent pas ici (2026-09-21) : la densité d'une conduite du parc inclut le
	 * passe-pied de sa planche la plus pratiquée, que la carte n'a pas à mettre en scène.
	 */
	protected function getConductPlot(array $conduct): string {

		return new \sequence\DensityPlanUi()->get([
			'use' => \sequence\Sequence::BED,
			'bedWidth' => $conduct['bedWidth'],
			'alleyWidth' => 0,
			'rows' => $conduct['rows'],
			'plantSpacing' => $conduct['plantSpacing'],
			'rowSpacing' => NULL,
			'stagger' => FALSE
		], 200);

	}

	/**
	 * Une densité écrite à la précision que son ordre de grandeur porte.
	 *
	 * Deux décimales valent quelque chose sur une tomate à 2,08 plants/m², où elles
	 * séparent deux conduites réelles ; sur une carotte à 148, la seconde décimale est du
	 * bruit, et « 125,00 » annonce une exactitude que la médiane de densités saisies à la
	 * main n'a pas. Le nombre de décimales suit donc la grandeur, et non le champ, et
	 * au-delà de 20 plants/m² on arrondit à l'entier (2026-09-21).
	 */
	protected static function getDensity(float $density): string {

		if($density < 10) {
			$decimals = 2;
		} else if($density <= 20) {
			$decimals = 1;
		} else {
			$decimals = 0;
		}

		return \util\TextUi::number($density, $decimals);

	}

	/**
	 * Un nombre destiné à une propriété CSS : le séparateur décimal y est le point, et
	 * jamais la virgule que la locale pose pour l'œil.
	 */
	protected static function plotNumber(float $value): string {

		return number_format($value, 2, '.', '');

	}

	/**
	 * Le calendrier de l'espèce : implantations et récoltes, semaine par semaine.
	 *
	 * Les courbes sont l'une au-dessus de l'autre sur le même axe, parce que c'est
	 * leur décalage qui porte l'information — superposées elles se masqueraient,
	 * côte à côte il faudrait les comparer de mémoire.
	 *
	 * Deux courbes seulement : ce que la ferme met en terre et ce qu'elle en tire.
	 * La pépinière est une étape de conduite, pas une occupation de planche ; elle se
	 * lit au créneau, là où l'avance à prendre se décide.
	 *
	 * Chaque bande porte aussi la cohorte de chaque créneau, que la ligne du créneau
	 * montre au survol ou au toucher (`PlantCommunity.listenLines()`).
	 */
	protected function getYearCalendar(array $cropPlan): string {

		$isPlanting = ($cropPlan['action'] === \series\Cultivation::PLANTING);

		$rows = [
			['type' => 'implantation', 'label' => $isPlanting ? s("Plantations") : s("Semis directs")],
			['type' => 'harvest', 'label' => s("Récoltes")],
		];

		// Le survol d'une semaine d'implantation montre dans la bande des récoltes où
		// récoltent les cultures implantées cette semaine-là : toutes les cohortes sont
		// dans la page, le script ne fait que les montrer.
		$h = '<div class="community-chart" onrender="'.encode('PlantCommunity.listenCohorts(this)').'">';

			foreach($rows as $row) {

				// Une bande vide n'apprend rien que le filtre ne dise déjà.
				if($cropPlan['series'][$row['type']]['total'] === 0) {
					continue;
				}

				$h .= $this->getChartRow($row['label'], $cropPlan, $row['type']);

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * L'axe des mois, chaque mois étalé sur ses semaines de la grille de 52 colonnes, où tombent les médianes des lignes.
	 */
	protected function getMonthAxis(array $months): string {

		$names = \util\DateUi::months('short');
		$letters = \util\DateUi::months('letter');

		$h = '<div class="community-axis">';

			$h .= '<div class="community-axis-months">';

				// Au téléphone, un mois de l'axe n'a la place que de son initiale, que le CSS écrit à la place du nom (community.css).
				foreach($months as $month => $position) {
					$h .= '<div class="community-axis-month" '.attr('style', 'grid-column: '.$position['from'].' / span '.$position['span']).' '.attr('data-letter', $letters[$month]).'>'.$names[$month].'</div>';
				}

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Une bande du calendrier, sur la même grille de semaines que les créneaux : elle se lit sur l'axe
	 * de l'en-tête, le seul de l'onglet.
	 *
	 * L'intitulé porte l'effectif, faute de quoi trois bandes d'échelles différentes
	 * se liraient comme trois grandeurs comparables.
	 */
	protected function getChartRow(string $label, array $cropPlan, string $type): string {

		$serie = $cropPlan['series'][$type];

		$h = '<div class="community-chart-row is-'.$type.'">';

			$h .= '<div class="community-chart-label">';
				$h .= '<div class="community-chart-title">'.$label.'</div>';
				$h .= '<div class="community-chart-scale">'.p("{value} culture", "{value} cultures", $serie['total'], ['value' => \util\TextUi::number($serie['total'])]).'</div>';
				if($type === 'harvest') {
					foreach($cropPlan['cohorts'] as $week => $cohort) {
						$h .= '<div class="community-chart-scale community-cohort-scale" data-cohort="'.$week.'" hidden>'.$this->getCohortScale($cropPlan['action'], $week, $cohort).'</div>';
					}
				}
				foreach($cropPlan['slots'] as $slot) {
					$h .= '<div class="community-chart-scale community-line-cohort-scale" data-month="'.$slot['month'].'">'.p("{month}, {value} culture", "{month}, {value} cultures", $slot['cultivations'], ['month' => ucfirst(\util\DateUi::months('full')[$slot['month']]), 'value' => \util\TextUi::number($slot['cultivations'])]).'</div>';
				}
			$h .= '</div>';

			$h .= '<div class="community-chart-body">';

				// Les traits du calendrier passent derrière les courbes, d'un seul tenant avec ceux des lignes (`getGridStyle()`).
				$h .= '<div class="community-chart-track">';

					$h .= $this->getCurve($serie, $type);

					if($type === 'harvest') {

						foreach($cropPlan['cohorts'] as $week => $cohort) {

							if($cohort['status'] !== \aggregate\CultivationCropPlanLib::COHORT_SHOWN) {
								continue;
							}

							// Chaque cohorte à sa propre échelle : c'est sa forme qu'on lit, et
							// une cohorte d'une trentaine de cultures ne serait qu'un trait au
							// pied d'une courbe d'espèce qui en compte deux mille.
							$h .= '<div class="community-cohort" data-cohort="'.$week.'" hidden>'.$this->getCurveSvg(self::getCurvePoints($cohort['curve'], $cohort['max']), 52).'</div>';

							if($cohort['delay'] > 0) {
								$h .= $this->getCohortDelay($week, $cohort['delay']);
							}

						}

					}

					// La cohorte d'un créneau à l'échelle de l'espèce : on lit la part qu'elle prend dans la courbe, et
					// les créneaux se comparent entre eux.
					foreach($cropPlan['slots'] as $slot) {
						$h .= '<div class="community-line-cohort" data-month="'.$slot['month'].'">'.$this->getCurveSvg(self::getCurvePoints($slot['curves'][$type]['curve'], $serie['max']), 52).'</div>';
					}

				$h .= '</div>';

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * La courbe d'une bande, en SVG : une aire remplie surmontée de son trait.
	 *
	 * Le tracé est en coordonnées 0-52 sur 0-100 et le SVG est étiré à la taille de
	 * la bande (`preserveAspectRatio="none"`) : la courbe suit ainsi la largeur
	 * disponible sans qu'il faille connaître les pixels au moment de la construire,
	 * et reste calée sur la même grille de 52 semaines que le reste de la page.
	 *
	 * Les semaines d'implantation gardent une zone de survol invisible chacune : c'est
	 * elle qui montre la cohorte de récolte de la semaine survolée (`community.js`).
	 */
	protected function getCurve(array $serie, string $type): string {

		$h = $this->getCurveSvg(self::getCurvePoints($serie['curve'], $serie['max']), 52);

		if($type === 'implantation') {

			$h .= '<div class="community-chart-weeks">';

				foreach(array_keys($serie['counts']) as $week) {
					$h .= '<div class="community-chart-week" data-week="'.$week.'"></div>';
				}

			$h .= '</div>';

		}

		return $h;

	}

	/**
	 * Les points d'une courbe de 52 semaines, chaque semaine à son milieu et la hauteur
	 * rapportée au maximum de la courbe.
	 */
	protected static function getCurvePoints(array $curve, float $max): array {

		$max = ($max > 0) ? $max : 1;

		$points = [];

		foreach($curve as $week => $value) {
			$points[] = [$week - 0.5, $value / $max];
		}

		return $points;

	}

	/**
	 * Ce que dit la bande des récoltes pendant le survol d'une semaine d'implantation, à
	 * la place de son effectif.
	 */
	protected function getCohortScale(string $action, int $week, array $cohort): string {

		return match($cohort['status']) {
			\aggregate\CultivationCropPlanLib::COHORT_SHOWN => match($action) {
				\series\Cultivation::SOWING => p("{value} culture semée en S{week}", "{value} cultures semées en S{week}", $cohort['cultivations'], ['week' => $week]),
				\series\Cultivation::PLANTING => p("{value} culture implantée en S{week}", "{value} cultures implantées en S{week}", $cohort['cultivations'], ['week' => $week]),
			},
			\aggregate\CultivationCropPlanLib::COHORT_FEW => p("Moins de {value} ferme en S{week}", "Moins de {value} fermes en S{week}", \aggregate\CultivationSetting::COHORT_STRUCTURES_MIN, ['week' => $week]),
			\aggregate\CultivationCropPlanLib::COHORT_EMPTY => match($action) {
				\series\Cultivation::SOWING => s("Aucune culture semée en S{week}", ['week' => $week]),
				\series\Cultivation::PLANTING => s("Aucune culture implantée en S{week}", ['week' => $week]),
			},
		};

	}

	/**
	 * Le lien de la semaine survolée au début de récolte de sa cohorte, dessiné comme les
	 * délais des créneaux : un point à l'implantation, le pointillé et son nombre de
	 * semaines, un point à la récolte (2026-09-21). Il se pose en haut de la piste des récoltes,
	 * par-dessus la cohorte (2026-09-21).
	 */
	protected function getCohortDelay(int $week, int $delay): string {

		$h = '<div class="community-steps" data-cohort="'.$week.'" hidden>';
			$h .= '<div class="community-steps-delays">';

				$h .= '<div class="community-range-median is-implantation" '.attr('style', 'grid-row: 1; grid-column: '.(2 * $week - 1).' / span 2').'></div>';
				$h .= '<div class="community-range-median is-harvest" '.attr('style', 'grid-row: 1; grid-column: '.(2 * $this->getCycleWeek($week + $delay) - 1).' / span 2').'></div>';

				$h .= $this->getDelay([
					'from' => $week,
					'to' => $week + $delay,
					'weeks' => $delay,
				]);

			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le tracé d'une courbe du calendrier : une aire remplie surmontée de son trait,
	 * `$points` étant des couples (abscisse, hauteur de 0 à 1) sur un axe de `$width`
	 * unités.
	 */
	protected function getCurveSvg(array $points, int $width): string {

		$coordinates = array_map(fn(array $point) => round($point[0], 2).','.round(100 - $point[1] * 100, 2), $points);

		$line = 'M'.implode(' L', $coordinates);
		$area = $line.' L'.$width.',100 L0,100 Z';

		$h = '<svg class="community-curve" viewBox="0 0 '.$width.' 100" preserveAspectRatio="none">';
			$h .= '<path class="community-curve-area" '.attr('d', $area).'/>';
			$h .= '<path class="community-curve-line" '.attr('d', $line).'/>';
		$h .= '</svg>';

		return $h;

	}

	/**
	 * Les traits des semaines et des mois de la vue experte, d'un seul tenant de l'axe à la dernière ligne, comme la
	 * grille du plan de culture (`series-grid-weeks`) : deux dégradés que la feuille pose en fond du calendrier et de
	 * chaque ligne. Une grille par ligne casserait les traits à chaque ligne. Les mois tombent sur les semaines de l'axe
	 * (`getMonthAxis()`).
	 * Les semaines, à pas constant, s'écrivent trait par trait elles aussi : un dégradé répété
	 * en tracerait un de plus au bord gauche de la frise, où la première semaine n'en a pas.
	 */
	protected function getGridStyle(array $months): string {

		$monthStarts = array_filter(array_column($months, 'from'), fn(int $week) => $week > 1);

		return attr('style', '--community-grid-months: '.self::getGridGradient($monthStarts, 'var(--border)').'; --community-grid-weeks: '.self::getGridGradient(range(2, 52), 'var(--border-light)'));

	}

	/**
	 * Un trait d'un pixel au bord gauche de chaque semaine de `$weeks`, sur la largeur des 52 semaines.
	 */
	protected static function getGridGradient(array $weeks, string $color): string {

		$stops = ['transparent 0'];

		foreach($weeks as $week) {
			$position = ($week - 1).' / 52 * 100%';
			$stops[] = 'transparent calc('.$position.'), '.$color.' calc('.$position.') calc('.$position.' + 1px), transparent calc('.$position.' + 1px)';
		}

		return 'linear-gradient(to right, '.implode(', ', $stops).')';

	}

	/**
	 * L'onglet du calendrier de semis ou de plantation (`getCalendarTab()`). En vue simplifiée, il prend la forme de la fiche d'une variété (`getSheetSlots()`) : un mois
	 * choisi à la fois, et ses variétés les plus cultivées. En vue experte, les courbes de l'année, l'axe, puis les
	 * créneaux, un par mois d'implantation, chacun une ligne (`getSlotLine()`) qui désigne sa cohorte dans les courbes.
	 * Ils partagent un même conteneur pour défiler ensemble sur tablette, sans quoi les semaines des courbes glisseraient
	 * sous celles des lignes.
	 *
	 * Chaque créneau affiche son cœur de pratique — la moitié centrale des cultures
	 * — et non ses extrêmes : ce qui intéresse celui qui planifie, c'est où se situe
	 * le gros de la troupe, pas jusqu'où sont allés les deux plus téméraires.
	 *
	 * Aucun créneau ne tient le seuil du nombre de fermes : l'onglet le dit en une ligne,
	 * sous les courbes. L'espèce est bien cultivée, mais trop peu de fermes
	 * s'accordent sur un même mois pour qu'un créneau veuille dire quelque chose. La note
	 * de bas de bloc renverrait alors à des créneaux qui ne sont nulle part.
	 */
	protected function getSlots(\structure\Structure $eStructure, array $cropPlan, array $filters): string {

		$h = '';

		$isSimple = ($filters['view'] === PlantSetting::COMMUNITY_VIEW_SIMPLE);
		$hasCurves = $cropPlan['hasCurves'];

		// La vue simplifiée lit les créneaux du calendrier de l'espèce, la vue experte ceux de ses courbes (`CommunityLib::getTabDefault()`).
		$hasSlots = $isSimple ?
			($cropPlan['calendar'] !== NULL and $cropPlan['calendar']['slots'] !== []) :
			($cropPlan['slots'] !== []);

		if($isSimple) {

			if($hasSlots) {
				// La copie de l'espèce vient de la page, posée par chacun de ses appelants, et non du calendrier calculé.
				$h .= $this->getSheetSlots($eStructure, $cropPlan['calendar'], $filters, new \reference\PlantVariety(), $cropPlan['ePlantCreate'], $cropPlan['arrival']);
			}

		} else if($hasSlots or $hasCurves) {

			if($hasSlots) {
				// Les barres ne portent plus leur nom : c'est la légende qui les nomme, une
				// fois pour toutes, au lieu de répéter « plantation » sur chaque ligne.
				$h .= $this->getBarLegend($cropPlan['action'], $cropPlan['hasSeedling'], $cropPlan['seedlingShown']);
			}

			// Sous un filtre de mode, la part sous abri ne dit plus que ce filtre ; sans aucun créneau qui l'écrive, sa piste ne dit rien.
			$hasGreenhouse = ($filters['mode'] === NULL and $cropPlan['hasGreenhouse']);

			// Les lignes désignent leur cohorte dans les courbes : l'axe se pose entre les deux, qu'il sert ensemble.
			$h .= '<div class="community-slots'.($hasGreenhouse ? ' has-greenhouse' : '').'" '.$this->getGridStyle($cropPlan['months']).' onrender="'.encode('PlantCommunity.listenLines(this)').'">';

				if($hasCurves) {
					$h .= $this->getYearCalendar($cropPlan);
				}

				$h .= '<div class="community-slot is-header">';
					$h .= $this->getMonthAxis($cropPlan['months']);
				$h .= '</div>';

				// La pépinière se cache depuis la légende.
				$hasSeedling = ($cropPlan['action'] === \series\Cultivation::PLANTING and $cropPlan['seedlingShown']);

				foreach($cropPlan['slots'] as $slot) {
					$h .= $this->getSlotLine($eStructure, $cropPlan['ePlantCreate'], $slot, $cropPlan['structuresPeak'], $hasSeedling, $hasGreenhouse, $filters);
				}

			$h .= '</div>';

		}

		if($hasSlots === FALSE) {

			$h .= \main\DesignUi::getBlockEmpty(s("Aucun créneau commun"), ($filters['mode'] !== NULL or $filters['altitude'] !== NULL or ($filters['climate'] !== NULL and $cropPlan['climateFallback'] === FALSE)) ?
				s("Avec ces filtres, trop peu de fermes implantent cette espèce le même mois pour en montrer un créneau.") :
				s("Trop peu de fermes implantent cette espèce le même mois pour en montrer un créneau.")
			);

		} else if($cropPlan['aside'] > 0) {

			$h .= '<p class="community-block-note">';
				$h .= p(
					"{value} culture implantée en dehors de ces créneaux n'est pas représentée, faute d'un nombre de fermes suffisant.",
					"{value} cultures implantées en dehors de ces créneaux ne sont pas représentées, faute d'un nombre de fermes suffisant.",
					$cropPlan['aside']
				);
			$h .= '</p>';

		}

		return $h;

	}

	/**
	 * Un créneau de la vue experte : une ligne sous les courbes, qui désigne sa cohorte dans les deux
	 * courbes au survol ou au toucher (`PlantCommunity.listenLines()`). La fourchette se lit dans les
	 * courbes, à l'échelle de l'espèce, et la ligne ne garde que les médianes et les semaines entre elles.
	 * Les variétés et « Créer une série » se replient sous la ligne, que le clic ouvre (décidé le 2026-11-06).
	 * Le pli n'emprunte pas `util-deck` : c'est la ligne entière qui se clique, et le même clic désigne la
	 * cohorte, ce qui ferait deux gestes d'un seul sur un dépliable du design system.
	 */
	protected function getSlotLine(\structure\Structure $eStructure, \plant\Plant $ePlantCreate, array $slot, int $peak, bool $hasSeedling, bool $hasGreenhouse, array $filters): string {

		// Le créneau du mois d'où l'on arrive s'ouvre déplié : c'est son « Créer une série » qu'on vient chercher.
		$isArrival = ($filters['harvest'] !== 1 and $filters['month'] === $slot['month']);

		$varieties = $this->getSlotVarieties($eStructure, $ePlantCreate, $slot, $isArrival, $filters);

		// La pépinière ne se trace que pour un créneau dont assez de fermes l'élèvent.
		$seedling = ($hasSeedling and $slot['seedlingWeek'] !== NULL and $slot['seedlingGap'] !== NULL) ? $slot['seedlingWeek']['median'] : NULL;
		$harvestFrom = ($slot['harvestFrom'] !== NULL) ? $slot['harvestFrom']['median'] : NULL;
		$harvestTo = ($slot['harvestTo'] !== NULL) ? $slot['harvestTo']['median'] : NULL;

		// L'ancre qu'ouvre une carte du mois (CommunityMonthUi::urlPlant()).
		$h = '<div id="community-slot-'.$slot['month'].'" class="community-line'.($varieties !== '' ? ' is-foldable' : '').($isArrival ? ' is-open' : '').'" data-month="'.$slot['month'].'">';

			$h .= $this->getLineHead($slot['month'], $slot['structures'], $peak, $hasGreenhouse ? $slot['greenhouse'] : NULL, $hasGreenhouse, $varieties !== '');

			$h .= $this->getSlotMarks($seedling, $slot['startWeek']['median'], $harvestFrom, $harvestTo, ($harvestFrom !== NULL) ? $harvestFrom - $slot['startWeek']['median'] : NULL);

			if($varieties !== '') {
				$h .= '<div class="community-line-fold">'.$this->getSlotDurations($seedling, $slot['startWeek']['median'], ($harvestFrom !== NULL) ? $harvestFrom - $slot['startWeek']['median'] : NULL).$varieties.'</div>';
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * « Créer une série » sur le créneau, puis les variétés qui y sont le plus cultivées.
	 */
	protected function getSlotVarieties(\structure\Structure $eStructure, \plant\Plant $ePlantCreate, array $slot, bool $isArrival, array $filters): string {

		if($ePlantCreate->empty() and $slot['varieties'] === []) {
			return '';
		}

		$h = '<div class="community-slot-varieties">';

			if($ePlantCreate->notEmpty()) {
				$h .= '<a href="'.self::urlCreateFromSlot($eStructure, $ePlantCreate, $slot, ['id' => NULL], $filters).'" class="btn btn-sm '.($isArrival ? 'btn-primary' : 'btn-outline-primary').'">'.s("Créer une série").'</a>';
			}

			foreach($slot['varieties'] as $variety) {
				$h .= $this->getSlotVariety($eStructure, $ePlantCreate, $slot, $variety, $filters);
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Une variété d'un créneau : un menu vers sa fiche et, quand la structure cultive l'espèce, vers une série sur ce créneau.
	 */
	protected function getSlotVariety(\structure\Structure $eStructure, \plant\Plant $ePlantCreate, array $slot, array $variety, array $filters): string {

		$content = '<span class="community-variety-name">'.encode($variety['name']).'</span>';
		$content .= '<span class="community-variety-count">'.$variety['structures'].'</span>';

		$items = '<a href="'.self::urlVariety($eStructure, $variety['id'], $filters).'" class="dropdown-item">'.s("Voir cette variété").'</a>';

		if($ePlantCreate->notEmpty()) {
			$items .= '<a href="'.self::urlCreateFromSlot($eStructure, $ePlantCreate, $slot, $variety, $filters).'" class="dropdown-item">'.s("Créer une série sur ce créneau").'</a>';
		}

		$h = '<a class="community-variety dropdown-toggle" data-dropdown="bottom-start">'.$content.'</a>';
		$h .= '<div class="dropdown-list">';
			$h .= '<div class="dropdown-title">'.encode($variety['name']).'</div>';
			$h .= $items;
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le formulaire de création d'une série depuis un créneau. L'adresse désigne le créneau et ne
	 * porte aucune de ses valeurs : la page le relit sous les verrous de la bibliothèque. Depuis la fiche
	 * d'une variété (`$fromSheet`), c'est le créneau de la fiche ; depuis la pastille d'une variété dans un
	 * créneau de l'espèce, c'est celui de l'espèce, sur lequel on a cliqué.
	 */
	protected static function urlCreateFromSlot(\structure\Structure $eStructure, \plant\Plant $ePlantCreate, array $slot, array $variety, array $filters, bool $fromSheet = FALSE, ?int $week = NULL): string {

		$query = [
			'structure' => $eStructure['id'],
			'season' => $slot['season'],
			'plant' => $ePlantCreate['id'],
			'month' => $slot['month'],
			'action' => $filters['action'],
			'mode' => $filters['mode'],
			'altitude' => $filters['altitude'],
			'climate' => $filters['climateRequested'],
			'varietyReference' => $variety['id'],
			// La fiche d'une variété dépend de la largeur de planche : le formulaire relit la même.
			'bedWidth' => $fromSheet ? $filters['bedWidth'] : NULL,
			'varietySheet' => $fromSheet ? 1 : NULL,
			// Le créneau d'une semaine se relit sur cette semaine, dans la colonne de son mois (CommunityLib::prepareCreateFromSlot()).
			'week' => $week,
		];

		return '/series/series:createFromPlant?'.encode(http_build_query(array_filter($query, fn($value) => $value !== NULL)));

	}

	/**
	 * Le menu qui reprend une densité dans le formulaire de création d'une série : les planches
	 * de la structure et celles de la bibliothèque, à une même largeur et un même mode que son titre dit.
	 */
	public static function getDensityMenu(array $densities, string $suffix): string {

		$h = '<span class="crop-write-rows-menu '.($densities['use'] === \series\Series::BLOCK ? 'hide' : '').'" data-density-plant="'.$densities['plant'].'" data-density-url="'.self::urlChangeDensities($densities).'">';

		if($densities['series'] !== [] or $densities['community'] !== []) {

			$h .= '<a class="dropdown-toggle" data-dropdown="auto">'.s("Reprendre une densité").'</a>';

			$h .= '<div class="dropdown-list series-density-list">';

				$h .= '<div class="dropdown-title">'.s("{mode}, planches de {value} cm", ['mode' => \series\SeriesUi::p('mode')->values[$densities['mode']], 'value' => $densities['bedWidth']]).'</div>';

				if($densities['series'] !== []) {

					$h .= '<div class="dropdown-subtitle">'.s("Mes séries").'</div>';

					foreach($densities['series'] as $density) {
						$h .= self::getDensityItem($density, $suffix, p("{value} série", "{value} séries", $density['series']));
					}

				}

				if($densities['community'] !== []) {

					$h .= '<div class="dropdown-subtitle">'.s("La communauté").'</div>';

					foreach($densities['community'] as $density) {
						$h .= self::getDensityItem($density, $suffix, p("{value} ferme", "{value} fermes", $density['structures']));
					}

				}

			$h .= '</div>';

		}

		$h .= '</span>';

		return $h;

	}

	protected static function urlChangeDensities(array $densities): string {

		$query = [
			'plant' => $densities['plant'],
			'action' => $densities['filters']['action'],
			'altitude' => $densities['filters']['altitude'],
			'climate' => $densities['filters']['climateRequested'],
		];

		return '/series/series:changeDensities?'.encode(http_build_query(array_filter($query, fn($value) => $value !== NULL)));

	}

	protected static function getDensityItem(array $density, string $suffix, string $count): string {

		$h = '<a class="dropdown-item" data-rows="'.$density['rows'].'" data-plant-spacing="'.$density['plantSpacing'].'" data-suffix="'.encode($suffix).'" onclick="Cultivation.applyDensity(this)">';
			$h .= p("{value} rang", "{value} rangs", $density['rows']).' '.s("à {value} cm", self::getSpacing($density['plantSpacing']));
			$h .= ' · '.s("{value} plants/m²", self::getDensity($density['density']));
			$h .= ' · '.$count;
		$h .= '</a>';

		return $h;

	}

	/**
	 * Un délai de frise : un trait pointillé d'un milieu de semaine à l'autre, sur la
	 * grille des demi-semaines, et son nombre de semaines. Les repères qui le bornent
	 * appartiennent aux étapes, pas à lui.
	 *
	 * Sans unité (`$withUnit`), le nombre s'écrit seul : l'unité est portée par un autre trait de la même frise.
	 */
	protected function getDelay(array $delay, bool $withUnit = TRUE): string {

		$h = '';

		// Un délai qui traverse le Nouvel An se dessine en deux morceaux, à la fin puis
		// au début de l'année : la culture ne s'interrompt pas.
		$segments = $this->getCycleSegments($delay['from'], $delay['to']);

		$labelled = $this->getLabelledSegment($segments);

		// L'unité a sa balise : la feuille la traite à part du nombre, selon la place que laisse le trait (`community.css`).
		$label = $withUnit ? s("{value} <unit>sem.</unit>", ['value' => $delay['weeks'], 'unit' => '<span class="community-delay-unit">']) : $delay['weeks'];

		foreach($segments as $position => $segment) {

			[$start, $stop] = $segment;

			// Un nombre de deux chiffres demande un trait plus long que celui d'un chiffre : les seuils de la frise se lisent sur cette classe.
			$h .= '<div class="community-delay'.($delay['weeks'] >= 10 ? ' is-two-digits' : '').'" ';
				$h .= attr('style', 'grid-column: '.$start.' / '.$stop);
			$h .= '>';

				if($position === $labelled) {
					$h .= '<span>'.$label.'</span>';
				}

			$h .= '</div>';

		}

		return $h;

	}

	/**
	 * La longueur, en colonnes de la grille, du morceau d'un délai qui porte son nombre, zéro s'il n'en porte pas.
	 */
	protected function getLabelledColumns(int $from, int $to): int {

		$segments = $this->getCycleSegments($from, $to);
		$labelled = $this->getLabelledSegment($segments);

		return ($labelled === NULL) ? 0 : $segments[$labelled][1] - $segments[$labelled][0];

	}

	/**
	 * Le morceau d'un délai qui porte son nombre : le plus long, et aucun s'il fait moins de deux
	 * semaines (quatre demi-semaines de la grille).
	 *
	 * En deçà, le nombre masquerait ses propres repères, et le trait seul dit alors l'essentiel,
	 * qui est que la durée est négligeable.
	 */
	protected function getLabelledSegment(array $segments): ?int {

		$longest = 0;

		foreach($segments as $position => $segment) {
			if($segment[1] - $segment[0] > $segments[$longest][1] - $segments[$longest][0]) {
				$longest = $position;
			}
		}

		return ($segments[$longest][1] - $segments[$longest][0] >= 4) ? $longest : NULL;

	}

	/**
	 * Ramène une semaine de l'axe continu sur les 52 colonnes de l'année.
	 */
	protected function getCycleWeek(int $week): int {

		// Le modulo travaille dans les deux sens : un index négatif désigne l'année
		// précédente — la pépinière d'un poireau planté en février —, un index au-delà
		// de 52 l'année suivante.
		return ((($week - 1) % 52) + 52) % 52 + 1;

	}

	/**
	 * Découpe une période en morceaux visibles sur les 52 colonnes de l'année.
	 *
	 * Les périodes sont calculées sur un axe continu, où une récolte de carotte semée
	 * en octobre s'étend de la semaine 70 à la semaine 77. Ramenées telles quelles sur
	 * un calendrier, elles se tasseraient contre le bord droit ; ici elles repassent
	 * par janvier, ce qui est ce que fait la culture.
	 */
	protected function getCycleSegments(int $from, int $to): array {

		// Le découpage se fait en demi-semaines : un délai court d'un milieu de semaine
		// à l'autre, là où sont les repères, et non d'un bord à l'autre. La grille
		// compte donc 104 colonnes, et le milieu de la semaine N y est la ligne 2N.
		$span = max(0, $to - $from);
		$from = $this->getCycleWeek($from);

		if($span >= 51) {
			return [[1, 105]];
		}

		$start = 2 * $from;
		$stop = $start + 2 * $span;

		if($stop <= 105) {
			return [[$start, $stop]];
		}

		// Un délai qui déborde reprend au premier jour de l'année : les deux morceaux
		// se partagent la ligne 105, qui est aussi la ligne 1 de l'année suivante.
		return [[$start, 105], [1, $stop - 104]];

	}

	/**
	 * La légende des frises, sous le titre du bloc : la couleur de chaque étape et l'unité des durées.
	 *
	 * Nommer chaque barre sur chaque ligne revenait à écrire douze fois « plantation »
	 * pour une information qui ne change jamais. La légende le dit une fois, et rend
	 * aux barres la place d'afficher ce qui, lui, varie.
	 *
	 * Avec `$seedlingShown`, le semis en pépinière se cache d'un clic ; à NULL, la légende le nomme sans bascule.
	 */
	protected function getBarLegend(string $action, bool $hasSeedling, ?bool $seedlingShown): string {

		$items = [];

		if($action === \series\Cultivation::PLANTING) {

			// Rien à nommer quand aucun créneau ne trace de semis : l'espèce s'achète en plant, ou trop peu
			// de fermes l'élèvent elles-mêmes pour qu'un créneau le montre.
			if($hasSeedling) {
				$items['seedling'] = s("Semis en pépinière");
			}

			$items['implantation'] = s("Plantation");

		} else {
			$items['implantation'] = s("Semis direct");
		}

		$items['harvest'] = s("Récolte");

		// Seul le trait le plus long d'une frise porte l'unité (`getSlotMarks()`), les autres leur nombre seul : la légende la dit une fois pour toute la liste.
		$items['weeks'] = s("Durées en semaines");

		$h = '<div class="community-legend">';

			foreach($items as $type => $label) {

				if($type === 'seedling' and $seedlingShown !== NULL) {
					$h .= '<a data-ajax="'.self::urlAction('/plant/community:doUpdateSeedling').'" post-view-community-seedling="'.($seedlingShown ? 0 : 1).'" class="community-legend-item is-seedling'.($seedlingShown ? '' : ' is-hidden').'">'.$label.'</a>';
				} else {
					$h .= '<span class="community-legend-item is-'.$type.'">'.$label.'</span>';
				}

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * La part sous abri d'un créneau du Calendrier, en texte, la même dans ses deux vues (décidé le 2026-11-07).
	 * Le seuil sous lequel elle se tait est décidé avant (`CultivationCropPlanLib::getGreenhouseShown()`).
	 */
	protected static function getGreenhouse(int $greenhouse): string {
		return s("Abri {value}", ['value' => \util\TextUi::pc($greenhouse)]);
	}

	/**
	 * La cellule de la part sous abri d'une liste, sous l'en-tête « Abri » ; au téléphone, où l'en-tête
	 * part, elle prend son nom (`[data-label]` de util-table-stack). Vide quand la part se tait.
	 */
	public static function getGreenhouseCell(string $class, ?int $greenhouse): string {

		if($greenhouse === NULL) {
			return '<div class="'.$class.'"></div>';
		}

		return '<div class="'.$class.' text-end" data-label="'.encode(s("Abri")).'">'.\util\TextUi::pc($greenhouse).'</div>';

	}

	protected function getEmpty(array $filters): string {

		return \main\DesignUi::getBlockEmpty(
			s("Aucune culture ne correspond à ces filtres"),
			s("Changez de mode de culture ou de conduite pour retrouver un échantillon."),
			attributes: ['class' => 'mt-2']
		);

	}

}
?>
