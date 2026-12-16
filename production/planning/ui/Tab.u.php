<?php
namespace planning;

/**
 * Les onglets du nouveau planning, communs à ses écrans.
 *
 * Un onglet ne s'affiche que si son écran est codé, c'est-à-dire présent dans
 * `PlanningSetting::PAGES` : un onglet qui mènerait à un écran absent promettrait un geste que le
 * produit ne tient pas. Arbitrage du chantier, réversible, et que `ScreenSentinelTest` tient : chaque
 * clé de `PAGES` a son écran. Chaque écran à venir ajoute sa clé à `PAGES` et sa branche aux
 * `match` ci-dessous. L'onglet `semaine` s'intitule « Interventions »,
 * comme dans la maquette : la semaine, le jour et l'année sont ses trois périodes (`getPeriod()`).
 */
class TabUi {

	/**
	 * Les écrans qui portent les onglets : ceux de `PlanningSetting::PAGES`, plus le Jour et l'Année des
	 * Interventions et la fiche de l'équipe. La personnalisation reçoit l'un d'eux en `origin`, liste fermée
	 * qui ne laisse sa flèche de retour mener qu'à un écran du planning.
	 */
	const array SCREENS = ['semaine', 'jour', 'annee', 'recoltes', 'temps', 'equipe', 'absences'];

	/**
	 * Les onglets, seuls en tête de chaque écran : rien ne se pose avant eux, pour qu'ils restent à la même
	 * place d'un écran à l'autre (piste A de la planche planning-bascule, arbitrée). Ce qui est
	 * propre à un écran vient dessous, dans sa propre rangée.
	 *
	 * L'onglet Temps de travail s'affiche aussi à une ferme qui ne suit pas le temps, réduit aux jours et aux
	 * absences (décidé le 17/10). L'onglet Absences s'affiche à toute personne au planning, RH
	 * allumée (`\hr\Absence::assertPlanning()`, décidé le 18/10).
	 *
	 * @param string $screen L'écran affiché, une valeur de `SCREENS`, d'où l'onglet choisi se déduit.
	 * @param \structure\Member $eMember Le membre connecté, vide hors de la structure : lui seul personnalise.
	 * @param string $panel Les sous-onglets de l'onglet choisi (`tabs-sub`), posés dans son panneau comme le
	 * veut le design system : sans la rangée au-dessus, rien ne dit de quoi ils sont la partie (retour 177).
	 */
	public function get(\structure\Structure $eStructure, string $week, string $screen, \structure\Member $eMember, string $panel = ''): string {

		$selected = self::getTab($screen);

		$tabs = '';

		foreach(PlanningSetting::PAGES as $page) {

			if($page === 'absences' and new \hr\Absence(['structure' => $eStructure])->assertPlanning() === FALSE) {
				continue;
			}

			// Une semaine à venir n'a aucun temps passé à saisir ni à lire (décidé le 2026-12-13), et la page y renvoie
			// aux Interventions (`timeDay.p.php`)
			if($page === 'temps' and $week > \Clock::week()) {
				continue;
			}

			$tabs .= '<a href="'.self::getUrl($eStructure, $page, $week).'" class="tab-item '.($page === $selected ? 'selected' : '').'">';
				$tabs .= $this->getName($page);
			$tabs .= '</a>';

		}

		$tabs .= $this->getMenu($eStructure, $week, $screen, $eMember);

		return \main\DesignUi::getPageTabs(
			$tabs,
			panels: ($panel === '') ? '' : '<div class="tab-panel selected">'.$panel.'</div>'
		);

	}

	/**
	 * La roue à la suite des onglets, un onglet comme les autres (retour 16 du 03/10), dans leur continuité. Elle
	 * mène à la personnalisation (retour 359), seule entrée du menu qu'elle remplace ; la
	 * flèche de retour ramène à l'écran affiché (`origin`). Elle n'existe pas hors de la structure, où personne ne
	 * personnalise.
	 */
	public function getMenu(\structure\Structure $eStructure, string $week, string $screen, \structure\Member $eMember): string {

		if($eMember->empty()) {
			return '';
		}

		return '<a href="'.TaskWeekUi::urlCustomize($eStructure, $week, $screen).'" class="tab-item planning-views-menu">'.\Asset::icon('gear-fill').'</a>';

	}

	/**
	 * La rangée propre à un écran, sous les onglets : ce qui s'y pose à gauche (`$start`), puis à droite
	 * (`$end`), qui passe au rang suivant, toujours à droite, quand la place manque.
	 *
	 * Les Interventions (Semaine, Jour, Année) et les Récoltes n'y posent qu'une barre de gestes
	 * (`\main\DesignUi::getGesturesBar()`) : la période, la recherche, puis Affichage, Sélectionner et les « + »
	 * (barre-dans-planning, piste B arbitrée le 10/12). Pendant une sélection, sous 576 px, la rangée
	 * entière colle en haut de l'écran pour garder « Terminé » à portée (`planning.css`, « la sélection »).
	 *
	 * `$id` nomme la rangée qu'un geste redessine (`TimeDayUi::getTools()`).
	 */
	public function getTools(string $start, string $end = '', ?string $id = NULL): string {

		$h = '<div'.($id === NULL ? '' : ' id="'.$id.'"').' class="planning-tools">';

			$h .= $start;

			if($end !== '') {
				$h .= '<div class="planning-tools-end">'.$end.'</div>';
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * La bascule entre la semaine et le jour des Interventions, à gauche sous les onglets (écart d de L3a,
	 * tranché le 2026-09-30). Le jour est une période de l'onglet, pas un onglet :
	 * `PlanningSetting::PAGES` n'en sait rien. Le jour montre la semaine entière, rangée en colonnes de
	 * jours (L5c), et l'année (`$urlYear`, R-Annee) la range par semaine.
	 *
	 * La Semaine affichée porte ses affichages, cartes ou grille (`$weekViews`, vue => [libellé, adresse,
	 * choisie], DE), et dit l'affichage montré dans une pastille de compteur
	 * (retour 342), par son picto (DM), sur le jeton comme sur le bouton de la période sous 576 (FL, écart à
	 * DE). Le jeton ouvre leur menu, et le menu de la période les porte sous les périodes, pour qu'on choisisse
	 * aussi sous 576.
	 * Chaque entrée des menus porte le même picto (`TaskWeekUi::getViewIcon()`), suivi du mot. La liste suit
	 * le jeton dans le groupe, `Lime.Dropdown` ne la cherchant que dans l'élément qui suit son déclencheur.
	 * Depuis le Jour ou l'Année, la Semaine est un lien, qui l'ouvre dans l'affichage retenu sur le membre.
	 *
	 * Le rail, le bouton du téléphone et sa liste sortent sans enveloppe, pour être les enfants directs du groupe
	 * de tête de la barre de gestes, seuls mis à sa hauteur (`getGesturesBar()`, `$start`). Le rail porte
	 * planning-period, que lisent les liens qui emportent la recherche (`PlanningTaskSearch.link()`).
	 */
	public function getPeriod(string $selected, string $urlWeek, string $urlDay, ?string $urlYear = NULL, array $weekViews = []): string {

		$periods = [
			'day' => [s("Jour"), $urlDay],
			'week' => [s("Semaine"), $urlWeek],
		];

		if($urlYear !== NULL) {
			$periods['year'] = [s("Année"), $urlYear];
		}

		$viewMenu = ($selected === 'week' and $weekViews !== []);
		$viewCounter = $viewMenu ? ' '.\main\DesignUi::getCounter(TaskWeekUi::getViewIcon(array_find_key($weekViews, fn($weekView) => $weekView[2]))) : '';

		$h = '<div class="util-filter-options planning-period hide-xs-down">';
			foreach($periods as $period => [$name, $url]) {

				if($period === 'week' and $viewMenu) {

					$h .= '<a data-dropdown="bottom-start" class="util-filter-option is-selected dropdown-toggle">'.$name.$viewCounter.'</a>';
					$h .= '<div class="dropdown-list planning-period-view-list">';
						$h .= '<div class="dropdown-subtitle">'.s("Mode d'affichage").'</div>';
						foreach($weekViews as $view => [$label, $urlView, $chosen]) {
							$h .= '<a href="'.$urlView.'" class="dropdown-item '.($chosen ? 'selected' : '').'">'.TaskWeekUi::getViewIcon($view).'&nbsp;&nbsp;'.$label.'</a>';
						}
					$h .= '</div>';

				} else {
					$h .= '<a href="'.$url.'" class="util-filter-option '.($period === $selected ? 'is-selected' : '').'">'.$name.($period === $selected ? $viewCounter : '').'</a>';
				}

			}
		$h .= '</div>';

		$h .= '<a data-dropdown="bottom-start" class="btn btn-outline-primary dropdown-toggle hide-sm-up">'.$periods[$selected][0].$viewCounter.'</a>';

		$h .= '<div class="dropdown-list planning-period-list">';
			foreach($periods as $period => [$name, $url]) {
				$h .= '<a href="'.$url.'" class="dropdown-item '.($period === $selected ? 'selected' : '').'">'.$name.'</a>';
			}
			if($viewMenu) {
				$h .= '<div class="dropdown-divider"></div>';
				$h .= '<div class="dropdown-subtitle">'.s("Mode d'affichage").'</div>';
				foreach($weekViews as $view => [$label, $urlView, $chosen]) {
					$h .= '<a href="'.$urlView.'" class="dropdown-item '.($chosen ? 'selected' : '').'">'.TaskWeekUi::getViewIcon($view).'&nbsp;&nbsp;'.$label.'</a>';
				}
			}
		$h .= '</div>';

		return $h;

	}

	/**
	 * La recherche des Interventions (R-Recherche), dans la rangée de la Semaine, du Jour et de l'Année, après
	 * la période : l'omnibox du design system, un jeton par groupe, qui masque les cartes que ses jetons
	 * écartent (`PlanningTaskSearch`, `planning.js`). La Semaine et le Jour portent toutes leurs cartes, et
	 * leurs suggestions se relèvent sur elles ; l'Année n'en charge qu'une partie, et les demande au serveur
	 * (`$suggestionsUrl`, rappelée avec `$suggestionsBody`, R-Recherche-2). Les groupes, le décompte et
	 * l'avatar des membres suggérés (`getSearchVignettes()`) sont rendus ici, le JS les lit sur l'enveloppe ;
	 * la vignette d'une espèce suit sa carte (`TaskCardUi::getSearchPlant()`). Les jetons que le membre retient
	 * (`Member::viewPlanningSearch`) reviennent quand l'adresse n'en porte pas ; sans adhésion à la structure,
	 * il n'y a rien où les retenir.
	 */
	public function getSearch(\structure\Member $eMember, ?string $suggestionsUrl = NULL, array $suggestionsBody = [], \Collection $cUser = new \Collection()): string {

		$saved = '';

		if($eMember->notEmpty()) {
			$saved = ' data-member="'.$eMember['id'].'" data-saved="'.encode(($eMember['viewPlanningSearch'] === NULL) ? '' : json_encode($eMember['viewPlanningSearch'], JSON_UNESCAPED_UNICODE)).'"';
		}

		$h = '<div class="planning-search"'.$saved.' data-groups="'.encode(json_encode($this->getSearchGroups(), JSON_UNESCAPED_UNICODE)).'" data-vignettes="'.encode(json_encode($this->getSearchVignettes($cUser, new \Collection()), JSON_UNESCAPED_UNICODE)).'" data-count-one="'.encode(s("{value} intervention", '{value}')).'" data-count-many="'.encode(s("{value} interventions", '{value}')).'" onrender="PlanningTaskSearch.start(this)">';
			$h .= \main\OmniboxUi::get(
				suggestionsUrl: $suggestionsUrl,
				suggestionsBody: $suggestionsBody,
				placeholder: s("Catégorie, personne, intervention, espèce, emplacement"),
				id: 'planning-search',
				class: 'util-omnibox-lg',
				singleByGroup: TRUE
			);
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le libellé de chaque groupe de la recherche (`TaskSearchLib::GROUPS`), que portent les jetons, dans
	 * l'ordre où la liste les montre : la catégorie d'abord, qui remplace les onglets de catégorie (V58), puis
	 * les personnes (R-Retours-0810, 232), que le texte d'aide nomme dans le même ordre.
	 */
	public function getSearchGroups(): array {

		return [
			'category' => s("Catégorie"),
			'user' => s("Personne"),
			'action' => s("Intervention"),
			'plant' => s("Espèce"),
			'place' => s("Emplacement"),
		];

	}

	/**
	 * Les suggestions de l'Année, au format de l'omnibox, à partir des valeurs de chaque groupe
	 * (`TaskSearchLib::getSuggestions()`), chacune avec sa vignette.
	 */
	public function getSearchSuggestions(array $values, \Collection $cUser, \Collection $cPlant): array {

		$groups = $this->getSearchGroups();
		$vignettes = $this->getSearchVignettes($cUser, $cPlant);
		$suggestions = [];

		foreach($values as $group => $valuesGroup) {

			foreach($valuesGroup as $value) {
				$suggestions[] = ['group' => $groups[$group], 'label' => $value] + ($vignettes[$group][$value] ?? []);
			}

		}

		return $suggestions;

	}

	/**
	 * La vignette de chaque personne et de chaque espèce, par groupe puis par libellé, celui que la
	 * recherche lit sur les cartes (`TaskSearchLib::getValues()`) : l'avatar de la personne, et l'espèce
	 * comme sur sa carte (`TaskCardUi::getSearchVignette()`).
	 */
	public function getSearchVignettes(\Collection $cUser, \Collection $cPlant): array {

		$vignettes = [
			'user' => [],
			'plant' => [],
		];

		foreach($cUser as $eUser) {
			$vignettes['user'][$eUser->getName()] = ['vignette' => \user\UserUi::getVignette($eUser, '1.25rem')];
		}

		foreach($cPlant as $ePlant) {
			$vignettes['plant'][$ePlant['name']] = TaskCardUi::getSearchVignette($ePlant);
		}

		return $vignettes;

	}

	/**
	 * Ce que dit l'écran quand la recherche écarte toutes ses cartes, sous la rangée.
	 */
	public function getSearchEmpty(): string {

		return \main\DesignUi::getBlockEmpty(s("Aucune intervention ne correspond à cette recherche"), attributes: ['class' => 'planning-search-empty hide']);

	}

	/**
	 * « + Fait » de la Fiche de temps, au bout de sa rangée, après le jeton Affichage. Les Interventions
	 * n'en ont plus l'usage : leurs gestes sont des enfants directs de la barre de gestes, seuls habillés par
	 * elle (`component.css`, util-gestures-bar).
	 */
	public function getActions(string $actions): string {

		return '<div class="planning-tools-actions">'.$actions.'</div>';

	}

	/**
	 * Le jeton Affichage des Interventions (Semaine, Jour, Année) et de la Fiche de temps (décidé le 2026-12-08), avec
	 * les rangs de celui des Récoltes (`getHarvestDisplay()`), sans sa tête. « Masquer ce qui est fait » est une préférence du membre (retour 108), la même pour
	 * tous ces écrans : le geste l'écrit et l'écran se recharge dessus. Sur la Fiche seule (`$eUser`, la personne de
	 * la fiche), « Uniquement assigné à moi » vient d'abord (retour 251) : la fiche liste toutes les interventions de
	 * la semaine, l'interrupteur ne garde que celles qui reviennent à cette personne (`TimeDayLib::isAssigned()`).
	 * Une préférence du membre connecté, comme le masque, mais le filtre suit la fiche : sur celle d'un autre, le
	 * libellé nomme la personne qu'il garde. Ces deux réglages retirent des lignes de l'écran : allumé, l'un ou
	 * l'autre allume le jeton, pour qu'une liste raccourcie le dise sans ouvrir le menu. Sans adhésion à la
	 * structure, il n'y a rien où écrire, donc pas de jeton.
	 */
	public function getTaskDisplay(\structure\Member $eMember, \user\User $eUser = new \user\User(), string $placement = 'bottom-start'): string {

		if($eMember->empty()) {
			return '';
		}

		$rows = '';
		$active = $eMember['viewPlanningHideDone'];

		if($eUser->notEmpty()) {

			if($eUser->isOnline()) {
				$label = s("Uniquement assigné à moi");
			} else {
				$label = s("Uniquement assigné à {firstName}", ['firstName' => $eUser->getFirstName()]);
			}

			$rows .= $this->getDisplayRow($eMember, '/structure/member:doUpdatePlanningMine', 'view-planning-mine', $eMember['viewPlanningMine'], $label);
			$active = ($active or $eMember['viewPlanningMine']);

		}

		$rows .= $this->getDisplayRow($eMember, '/structure/member:doUpdatePlanningHideDone', 'view-planning-hide-done', $eMember['viewPlanningHideDone'], s("Masquer ce qui est fait"));

		return \main\DesignUi::getChipPanel(\Asset::icon('layout-three-columns').' '.s("Affichage"), \main\DesignUi::getDeckFold($rows, 'util-deck-sm'), $active, $placement, ['class' => 'planning-display']);

	}

	/**
	 * « Par espèce » ou « Par série », en tête de la rangée des Récoltes, à la place de l'interrupteur « Saisie rapide »,
	 * toujours allumée depuis : par espèce, une ligne par espèce et unité dont la saisie du jour se répartit entre les
	 * séries (`HarvestPlantUi`) ; par série, l'écran d'une ligne par série. Une préférence du membre, comme les
	 * interrupteurs, que le changement de radio écrit (`planning.js`). Contrôle segmenté nu, enfant direct de la ligne de
	 * gestes, qui lui donne la hauteur de ses jetons (décidé le 2026-12-08).
	 */
	public function getHarvestEntrySwitch(\structure\Member $eMember): string {

		if($eMember->empty()) {
			return '';
		}

		return new \util\FormUi()->segments('viewPlanningHarvestEntry', \structure\MemberUi::p('viewPlanningHarvestEntry')->values, $eMember['viewPlanningHarvestEntry'], [
			'callbackRadioAttributes' => fn() => ['data-member' => $eMember['id']],
		]);

	}

	/**
	 * Le jeton Affichage des Récoltes, à côté du choix de la saisie, celui du Plan d'assolement
	 * (`DesignUi::getChipPanel()`), qui ouvre les réglages comme la console du Plan de culture
	 * (`CultivationUi::getPlanConsole()`) : un rang par affichage, son interrupteur Oui / Non à droite (décidé le
	 * 2026-12-08). « Ventes » et « Stock », séparés depuis le 2026-12-08, pour qui la structure ouvre la vente
	 * (`$sales`, V47), portent les ventes à venir et le stock de chaque espèce (`HarvestWeekUi::getSalesCells()`).
	 * Chacun est une préférence du membre. La colonne Temps n'en est pas une : le réglage de la structure qui suit le
	 * temps de travail la montre (décidé le 2026-12-12). Rien à afficher, pas de jeton.
	 */
	public function getHarvestDisplay(\structure\Member $eMember, bool $sales): string {

		if($eMember->empty() or $sales === FALSE) {
			return '';
		}

		$rows = $this->getDisplayRow($eMember, '/structure/member:doUpdatePlanningSales', 'view-planning-sales', $eMember['viewPlanningSales'], s("Ventes"));
		$rows .= $this->getDisplayRow($eMember, '/structure/member:doUpdatePlanningStock', 'view-planning-stock', $eMember['viewPlanningStock'], s("Stock"));

		// La tête et les interrupteurs de la console du Plan de culture (`CultivationUi::getPlanConsole()`) : le titre et
		// sa croix, puis les rangs, sans intertitre (décidé le 2026-12-08), dans le bloc de contenu d'un menu, qui les écarte
		// du bord. La croix ferme le menu (planning.js).
		\Asset::css('series', 'seriesSheet.css');

		$h = '<div class="dropdown-block util-stack">';
			$h .= '<div class="series-sheet-head">';
				$h .= '<h3 class="util-text-ellipsis">'.s("Affichage des récoltes").'</h3>';
				$h .= '<button type="button" class="btn btn-only-icon" data-planning-display-close>'.\Asset::icon('x-lg').'<span class="util-icon-name">'.s("Fermer").'</span></button>';
			$h .= '</div>';
			$h .= \main\DesignUi::getDeckFold($rows, 'util-deck-sm');
		$h .= '</div>';

		return \main\DesignUi::getChipPanel(\Asset::icon('layout-three-columns').' '.s("Affichage"), $h, placement: 'bottom-end');

	}

	/**
	 * Un rang du jeton Affichage, la préférence du membre que son interrupteur écrit.
	 */
	private function getDisplayRow(\structure\Member $eMember, string $url, string $post, bool $on, string $label): string {

		$attributes = [
			'data-ajax' => $url,
			'post-id' => $eMember['id'],
			'post-'.$post => $on ? 0 : 1,
		];

		$h = '<div class="util-deck-row">';
			$h .= '<span class="util-deck-row-name">'.$label.'</span>';
			$h .= '<div class="util-deck-aside">'.\util\TextUi::switch($attributes, $on, textOn: s("Oui"), textOff: s("Non")).'</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * L'entrée du nouveau planning, celle du menu : le premier écran de `PlanningSetting::PAGES`, à la
	 * semaine courante. Le menu ne nomme aucun écran, pour qu'un lot qui change l'écran d'ouverture
	 * n'ait qu'à réordonner `PAGES`.
	 */
	public static function url(\structure\Structure $eStructure): string {

		return self::getUrl($eStructure, PlanningSetting::PAGES[0]);

	}

	/**
	 * L'adresse d'un écran de `SCREENS` à une semaine : celle de son onglet, et celle où ramène la flèche de
	 * retour de la personnalisation ouverte depuis lui.
	 */
	public static function getUrl(\structure\Structure $eStructure, string $screen, ?string $week = NULL): string {

		return match($screen) {
			'semaine' => TaskWeekUi::url($eStructure, $week),
			'jour' => TaskDayUi::url($eStructure, $week),
			'annee' => TaskYearUi::url($eStructure, $week),
			'recoltes' => HarvestWeekUi::url($eStructure, $week),
			'temps' => TimeDayUi::url($eStructure, $week),
			'equipe' => TimeDayUi::url($eStructure, $week, team: TRUE),
			'absences' => AbsenceUi::url($eStructure, $week)
		};

	}

	protected static function getTab(string $screen): string {

		return match($screen) {
			'semaine', 'jour', 'annee' => 'semaine',
			'temps', 'equipe' => 'temps',
			'recoltes', 'absences' => $screen
		};

	}

	protected function getName(string $page): string {

		return match($page) {
			'semaine' => s("Interventions"),
			'recoltes' => s("Récoltes"),
			'temps' => s("Temps de travail"),
			'absences' => s("Absences")
		};

	}

}
?>
