<?php
namespace series;

class PlaceUi {

	const FAMILY_FALLBACK = '#3d3d3d';

	// Le décalage d'une série superposée sur celle qu'elle chevauche, à la Liste, en rem (getTimelineSizes())
	const OVERLAY_SHIFT = 0.5;

	/**
	 * La Liste de l'assolement court sur trente-six mois, de janvier de l'année qui précède la saison à décembre de
	 * celle qui la suit, quels que soient les mois que la structure a réglés pour son calendrier : on y passe d'une
	 * saison à l'autre en faisant défiler les cartes. Séries et Récoltes du plan de culture courent sur les mêmes
	 * trente-six mois, dont la barre des années montre une fenêtre, comme le panneau de placement d'une série. Les PDF
	 * et le panneau de placement d'une intervention gardent les douze mois de la saison.
	 *
	 * Un mode de rendu de la requête, et non un paramètre : la frise de chaque planche est dessinée au bout de
	 * ZoneUi, PlotUi et BedUi, qui ne connaissent pas l'axe. La page d'assolement, le panneau de placement d'une série,
	 * les réponses des gestes de la Liste et du panneau et la page du plan de culture le posent avant de rendre, rien
	 * d'autre ne le pose.
	 */
	private static bool $continuous = FALSE;

	public static function setContinuous(bool $continuous): void {
		self::$continuous = $continuous;
	}

	public static function isContinuous(): bool {
		return self::$continuous;
	}

	/**
	 * Le calendrier sur lequel la Liste se dessine : les douze mois de la saison, ou les trente-six mois de l'axe
	 * continu. Il ne dépend pas de la structure, qui ne règle plus sa période (décidé le 2026-12-06).
	 */
	public static function getCalendar(\structure\Structure $eStructure): \map\Configuration {

		if(self::$continuous === FALSE) {
			return \map\Configuration::getCalendarSeason();
		}

		return self::getCalendarContinuous();

	}

	// Les trente-six mois de l'axe continu, de janvier de l'année qui précède la saison à décembre de celle qui la suit
	public static function getCalendarContinuous(): \map\Configuration {

		return new \map\Configuration([
			'calendarMonthStart' => 1,
			'calendarMonthStop' => 12,
			'calendarMonths' => 36,
		]);

	}

	/**
	 * Une année sur l'axe continu, la même dans la Liste et dans le Plan : une accolade sur ses mois, et l'année en
	 * pastille posée dessus (place.css). `$style` la place sur l'axe, en colonnes de grille ou en hauteur.
	 */
	public static function getSoilYear(int $year, string $style): string {
		return '<div class="soil-year" style="'.$style.'"><span>'.$year.'</span></div>';
	}

	/**
	 * La fenêtre de temps de l'assolement à l'ouverture, sur les trente-six mois de l'axe continu : janvier de la saison, et
	 * le nombre de mois que le membre a choisi en dernier, douze sans choix. Au-delà de vingt-quatre mois, elle commence
	 * avant janvier pour tenir sur l'axe. Rend [premier mois, nombre de mois].
	 */
	public static function getSoilWindow(\structure\Structure $eStructure): array {

		$shown = $eStructure->getView('viewSoilMonths') ?? 12;

		return [min(12, 36 - $shown), $shown];

	}

	/**
	 * Ce que soilWindow.js lit sur la Liste et sur le Plan : la saison, le nombre de mois à l'ouverture, et l'adhésion où
	 * écrire celui que le membre choisit. Un visiteur n'en a pas, et la démo refuse l'écriture. `$first` ouvre la fenêtre
	 * sur un autre mois que janvier de la saison, celui où commence la série du panneau de placement
	 * (`PlaceLib::getSoilFirst()`), qui n'a pas de barre et charge soilWindow.js d'ici.
	 */
	public static function getSoilAxis(\structure\Structure $eStructure, int $season, ?int $first = NULL): string {

		\Asset::js('series', 'soilWindow.js');

		[, $shown] = self::getSoilWindow($eStructure);
		$eMember = $eStructure->getMember();

		return ' data-soil-axis="continuous" data-season="'.$season.'" data-soil-shown="'.$shown.'"'.($first === NULL ? '' : ' data-soil-first="'.$first.'"').(($eMember->exists() and OTF_DEMO === FALSE) ? ' data-soil-member="'.$eMember['id'].'"' : '');

	}

	/**
	 * Les couleurs de l'assolement : celles des familles quand le membre les a choisies, celles des espèces sinon. Une
	 * adhésion encore en `white`, que le menu ne propose plus et que l'enum garde jusqu'à sa restriction, se peint en espèces.
	 */
	public static function getSoilColor(\structure\Structure $eStructure): string {
		return self::toSoilColor($eStructure->getView('viewSoilColor'));
	}

	public static function toSoilColor(string $view): string {
		return ($view === \structure\Member::FAMILY) ? \structure\Member::FAMILY : \structure\Member::PLANT;
	}

	public static function getFamilyColor(Cultivation $eCultivation): string {

		$ePlantFamily = $eCultivation['plant']['family'];

		if(
			$ePlantFamily->notEmpty() and
			$ePlantFamily['color'] and
			strtolower($ePlantFamily['color']) !== '#000000'
		) {
			return $ePlantFamily['color'];
		}

		return self::FAMILY_FALLBACK;

	}

	public static function getPaint(Series|Task $ePlaced): ?string {

		if($ePlaced->empty()) {
			return NULL;
		}

		if($ePlaced instanceof Task) {
			return ($ePlaced['action'] ?? new \work\Action())->notEmpty() ? $ePlaced['action']['color'] : NULL;
		}

		return ($ePlaced['cCultivation'] ?? new \Collection())->first()['plant']['color'] ?? NULL;

	}

	public static function isPlaceOf(Place $ePlace, Series|Task $ePlaced): bool {

		if($ePlaced->empty()) {
			return FALSE;
		}

		if($ePlaced instanceof Task) {
			return ($ePlace['task']->notEmpty() and $ePlace['task']->is($ePlaced));
		}

		return ($ePlace['series']->notEmpty() and $ePlace['series']->is($ePlaced));

	}

	public static function isLocked(\series\Series $eSeries, int $season): bool {

		return (
			$eSeries['status'] === Series::CLOSED or
			$eSeries['season'] !== $season
		);

	}

	public function __construct() {

		\Asset::css('series', 'place.css');
		\Asset::js('series', 'place.js');
		// Les réponses ajax du plan évaluent SeriesSelector, même là où le bac
		// n'est pas affiché : sans la classe, la première instruction lève et
		// toutes les suivantes tombent, dont le rendu du jardin.
		\Asset::js('series', 'seriesSelector.js');

	}

	public function update(\structure\Structure $eStructure, string $source, Series|Task $e, \Collection $cZone, \Search $search, string $viewSoil = \structure\Member::PLAN, \map\Zone $eZoneSelected = new \map\Zone(), ?string $origin = NULL): \Panel {

		$e->expects(['cPlace']);

		$title = match($source) {
			'series' => match($e['use']) {
				Series::BED => s("Assolement sur planches"),
				Series::BLOCK => s("Assolement sur surface libre")
			},
			'task' => s("Assolement")
		};

		$subTitle = match($source) {
			'series' => SeriesUi::getPanelHeader($e),
			'task' => TaskUi::getPanelHeader($e)
		};

		if($cZone->empty()) {

			$h = '<div class="util-block-info">';
				$h .= '<p>';
					$h .= match($source) {
						'series' => s("Vous ne pouvez pas assoler cette série car vous n'avez pas encore configuré vos parcelles et vos planches de culture."),
						'task' => s("Vous ne pouvez pas assoler cette intervention car vous n'avez pas encore configuré vos parcelles et vos planches de culture.")
					};
				$h .= '</p>';
				$h .= '<a href="'.\structure\StructureUi::urlSoil($eStructure, $e['season']).'" class="btn btn-secondary">'.s("Configurer mes emplacements").'</a>';
			$h .= '</div>';

			return new \Panel(
				id: 'panel-place-update',
				title: $title,
				subTitle: $subTitle,
				body: $h,
			);

		}

		$h = self::getLabels($eStructure);

		// Positionné avant pour récupérer les alertes
		$places = ($viewSoil === \structure\Member::GARDEN) ?
			new PlaceGardenUi()->setPlaced($e)->getGarden($eStructure, $cZone, $eZoneSelected, $e['season']) :
			new \map\ZoneUi()->setPlaced($e)->getPlan($eStructure, $cZone, $eZoneSelected, $e['season']);

		if($e['use'] === Series::BED) {

			if($source === 'series') {

				if($e['bedStartCalculated'] === NULL or $e['bedStopCalculated'] === NULL) {

					$h .= \main\DesignUi::getCallout('todo', \Asset::icon('exclamation-circle-fill').' '.s("Pensez à renseigner sur la série {value} les dates de semis direct ou de plantation ainsi que les périodes de récolte attendues afin qu'elle s'affiche au bon endroit sur le diagramme de temps.", SeriesUi::link($e, TRUE)));

				}

				$h .= $this->getPlaceSearch($e, $search, inline: TRUE, origin: $origin);

			}

		}

		$h .= '<div class="tabs tabs-lg soil-views" onrender="MapZone.measureSoilViews()">';
			$h .= '<div class="tabs-item-wrapper">';
				$h .= '<div class="tabs-item">';

					foreach([
						\structure\Member::GARDEN => s("Plan"),
						\structure\Member::PLAN => s("Liste"),
					] as $viewKey => $viewLabel) {

						$url = '/series/place:update?structure='.$eStructure['id'].'&'.$source.'='.$e['id'].'&view='.$viewKey.($origin === NULL ? '' : '&origin='.$origin);

						$h .= '<a onclick="new Ajax.Query().url(\''.$url.'\' + SeriesPlace.filters() + SeriesUngroup.param()).method(\'get\').fetch()" class="tab-item '.($viewKey === $viewSoil ? 'selected' : '').'">'.$viewLabel.'</a>';

					}

				$h .= '</div>';
				$h .= '<div class="tabs-item-label soil-views-aside">'.new \map\ZoneUi()->setPlaced($e)->getPlanCorner($eStructure, $cZone, $eZoneSelected, $e['season']).'</div>';
			$h .= '</div>';
		$h .= '</div>';

		// Le raccourci de saut vit sur un observateur posé au rendu : la page du
		// panneau ne passe par aucune des vues qui l'arment.
		// L'origine se pose sur le panneau plutôt que d'être relue dans l'adresse : les
		// onglets et le filtre rejouent place:update, et c'est de ce nœud que les
		// écritures suivantes la reprennent.
		$h .= '<div id="place-update" class="place-update-live"'.($origin === NULL ? '' : ' data-origin="'.$origin.'"').' onrender="SeriesResize.updateJumpers(); SeriesPlace.search(); SeriesPlace.centerOnSeries()">'.$places.'</div>';

		return new \Panel(
			id: 'panel-place-update',
			title: $title,
			subTitle: $subTitle,
			body: $h,
			footer: $this->getSubmit($source, $e),
			close: INPUT('close', ['reloadIgnoreCascade', 'passthrough'], 'passthrough')
		);

	}

	/**
	 * Le pied du panneau, rendu aussi seul par les gestes du plan (`doTargetAi`, `doMove`) : ils écrivent
	 * l'assolement sans recharger le panneau, et le pied resterait sinon à la valeur lue à son ouverture.
	 */
	public function getSubmit(string $source, Series|Task $e): string {

		$h = '<div class="place-update-submit">';

			if($source === 'series') {

				switch($e['use']) {

					case Series::BED :
						$h .= s("Sélectionné : {value} mL", '<span id="place-update-value">'.($e['length'] ?? 0).'</span>');
						if($e['lengthTarget']) {
							$h .= s(" / Objectif : {value} mL", $e['lengthTarget']);
						}
						break;

					case Series::BLOCK :
						$h .= s("Sélectionné : {value} m²", '<span id="place-update-value">'.($e['area'] ?? 0).'</span>');
						if($e['areaTarget']) {
							$h .= s(" / Objectif : {value} m²", $e['areaTarget']);
						}
						break;

				}

			}

		$h .= '</div>';

		return $h;

	}

	public function getPlaceSearch(Series $eSeries, \Search $search, bool $inline = FALSE, ?string $origin = NULL): string {

		\Asset::js('series', 'place.js');

		$form = new \util\FormUi();

		$hasDates = (
			$eSeries['bedStartCalculated'] !== NULL and
			$eSeries['bedStopCalculated'] !== NULL
		);

		$h = '<div id="place-search" class="place-search'.($inline ? ' place-search-inline' : '').'">';

			$h .= $form->openAjax(LIME_REQUEST_PATH, ['method' => 'get', 'class' => 'place-search-form']);
				$h .= $form->hidden('search', 1);
				$h .= $form->hidden('structure', $eSeries['structure']);
				$h .= $form->hidden('series', $eSeries['id']);

				// Le formulaire rejoue place:update : sans ce report, filtrer les
				// planches ferait perdre l'origine au panneau.
				if($origin !== NULL) {
					$h .= $form->hidden('origin', $origin);
				}

				$h .= $this->getPlaceChip($form, 'mode', s("Mode"), [
					'' => s("Plein champ et abri"),
					\map\Plot::OPEN_FIELD => s("Plein champ"),
					\map\Plot::GREENHOUSE => s("Abri"),
				], $search->get('mode'), neutral: NULL);

				if($search->get('canWidth')) {

					$h .= $this->getPlaceChip($form, 'width', $inline ? s("Largeur") : s("Largeur de planche"), [
						0 => s("Toutes"),
						1 => s("{value} cm", $eSeries['bedWidth']),
					], (int)$search->get('width'), neutral: 0);

				}

				if($hasDates) {

					$h .= $this->getPlaceChip($form, 'free', s("Planches libres"), [
						0 => s("Peu importe"),
						100 => s("Oui"),
						1 => s("À ± 1 semaine"),
						2 => s("À ± 2 semaines"),
					], $search->get('available'), neutral: 0);

				}

				$h .= $this->getPlaceChip($form, 'rotation', $inline ? s("Rotation") : s("Rotation par famille"), [
					0 => s("Peu importe"),
					2 => s("2 ans"),
					3 => s("3 ans"),
					4 => s("4 ans"),
					5 => s("5 ans"),
				], $search->get('rotation'), neutral: 0);

			$h .= $form->close();

		$h .= '</div>';

		return $h;

	}

	protected function getPlaceChip(\util\FormUi $form, string $name, string $label, array $options, mixed $current, mixed $neutral): string {

		$current = array_key_exists((string)$current, array_change_key_case($options)) ? $current : $neutral;

		$value = $options[$current ?? ''] ?? reset($options);

		// Comparaison sur la chaîne : le mode a NULL pour valeur neutre et revient
		// du formulaire en chaîne vide, si bien que « Plein champ et abri » se
		// peignait comme un filtre actif alors qu'il ne filtre rien.
		$isActive = ((string)$current !== (string)$neutral);

		$h = '<div class="place-search-filter">';

			$items = [];

			foreach($options as $key => $option) {
				$items[] = [NULL, $option, (string)$key === (string)$current, NULL, ['onclick' => 'SeriesPlace.setFilter(this, \''.$name.'\', \''.$key.'\')']];
			}

			$chip = '<span class="place-chip-label">'.$label.'</span>';
			$chip .= '<span class="place-chip-value">'.$value.'</span>';

			$h .= \main\DesignUi::getChipDropdown($chip, $items, state: $isActive ? 'is-solid' : '', attributes: ['class' => 'place-chip'.($isActive ? ' place-chip-on' : '')]);

			$h .= $form->select($name, $options, $current, ['required' => TRUE, 'class' => 'hide', 'onchange' => 'SeriesPlace.search()']);

		$h .= '</div>';

		return $h;

	}

	public function getPlaceContext(Series $eSeries, \Collection $cCultivation, ?\Collection $cZone = NULL, string $actions = '', ?\Search $search = NULL, string $footer = '', string $remove = '', ?int $cultivation = NULL): string {

		[$value, $target] = SeriesUi::getSelectorValues($eSeries);

		$h = '<div id="place-context" class="place-context" data-series="'.$eSeries['id'].'" data-name="'.encode($eSeries['name']).'" data-use="'.$eSeries['use'].'" data-value="'.$value.'" data-target="'.$target.'">';

			if($actions !== '') {
				$h .= '<div class="place-context-actions">'.$actions.'</div>';
			}

			$h .= self::getPlaceFigures($eSeries, $cultivation);

			// La suppression a sa rangée sous la jauge, à l'écart des chiffres : elle défait, elle n'entreprend pas.
			if($remove !== '') {
				$h .= '<div class="place-context-remove-row">'.$remove.'</div>';
			}

			if($search !== NULL) {
				$h .= $this->getPlaceSearch($eSeries, $search);
			}

			$h .= '<div class="place-context-foot">'.$footer.'</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les chiffres de la série armée, assolé et objectif, puis la jauge : ce que change une saisie de l'objectif,
	 * et que la réponse de `series:doQuick` remplace seul (`origin=place`). L'objectif se modifie sur place sous la
	 * même garde que la route qui l'écrit ; sans elle, il se lit. `$cultivation` distingue les cartes d'une série à
	 * plusieurs cultures, qui portent chacune la fiche.
	 */
	public static function getPlaceFigures(Series $eSeries, ?int $cultivation = NULL): string {

		[$value, $target, $unit, $property] = SeriesUi::getSelectorValues($eSeries);

		$writable = ($eSeries->canWrite() and $eSeries->acceptUpdate());

		$figures = [
			\main\DesignUi::getFigure($value.' <small>'.$unit.'</small>', s("Assolés"), labelTop: TRUE),
		];

		if($writable) {

			// util-figure-value habille la valeur dans ce qui l'ouvre, jamais la boîte : la saisie en prendrait la police des
			// chiffres, d'où getFigureQuick() plutôt que getFigure()
			$objective = ($target !== NULL) ?
				\main\QuickInlineUi::open('<span class="util-figure-value">'.$target.' <small>'.$unit.'</small></span>') :
				'<span class="util-figure-value"><small>'.\main\QuickInlineUi::action(s("Ajouter")).'</small></span>';

			$form = new \util\FormUi();

			// Ni pas ni borne sur le champ, comme la saisie du plan (CultivationUi::getPlanQuickTemplates()) : le navigateur
			// refuserait à la place du schéma, dans une bulle hors de la case. Le refus s'écrit sous le groupe, dans le
			// data-wrapper qui le contient : posé sur le groupe, il s'écrirait dans sa rangée.
			$field = '<div data-wrapper="'.$property.'">'.$form->inputGroup($form->number($property, $target, ['step' => 'any']).$form->unit($unit)).'</div>';

			// La saisie s'ouvre par-dessus la seule tuile de l'objectif, vers la gauche : l'assolé reste lisible pendant
			// qu'on écrit l'objectif, et la fiche ne bouge pas
			$quick = \main\QuickInlineUi::get('place-context-target-'.($cultivation ?? $eSeries['id']), $objective, '/@module/series/Series/doQuick', [
				'id' => $eSeries['id'],
				'structure' => $eSeries['structure']['id'],
				'property' => $property,
				'origin' => 'place',
			], $field, class: 'util-quick-inline-float util-quick-inline-float-end');

			$figures[] = \main\DesignUi::getFigureQuick($quick, s("Objectif"), labelTop: TRUE);

		} else if($target !== NULL) {
			$figures[] = \main\DesignUi::getFigure($target.' <small>'.$unit.'</small>', s("Objectif"), labelTop: TRUE);
		}

		$h = \main\DesignUi::getFigures($figures, 'mb-0', count($figures) === 2 ? '2' : '');

		if($target > 0) {

			$h .= \main\DesignUi::getProgress([[$value, ($value > $target) ? 'warning' : 'production']], $target, attributes: ['class' => 'place-context-gauge']);

		}

		return '<div class="place-context-figures">'.$h.'</div>';

	}

	public static function getSearchAttributes(Series $eSeries, \Collection $cCultivation): string {

		$plants = [];
		$varieties = [];
		$tools = [];

		foreach($cCultivation as $eCultivation) {

			if($eCultivation['plant']->notEmpty()) {
				$plants[$eCultivation['plant']['name']] = TRUE;
			}

			foreach(($eCultivation['varietyNames'] ?? []) as $name) {
				$varieties[$name] = TRUE;
			}

			foreach(($eCultivation['toolNames'] ?? []) as $name) {
				$tools[$name] = TRUE;
			}

		}

		$h = '';

		foreach([
			'plant' => array_keys($plants),
			'variety' => array_keys($varieties),
			'tool' => array_keys($tools),
		] as $group => $values) {

			if($values === []) {
				continue;
			}

			$h .= ' data-search-'.$group.'="'.encode(implode('|', $values)).'"';

		}

		return $h;

	}

	public static function getEditingTip(string $helper): string {

		if($helper === '') {
			return '';
		}

		return '<div id="place-helper" class="hide" data-helper="'.encode($helper).'">'.s("Sélectionnez une série sur le plan pour la déplacer ou changer son assolement.").'</div>';

	}

	public static function getLabels(\structure\Structure $eStructure): string {

		return '<script type="text/javascript">window.seriesPlaceLabels = '.json_encode([
			'seriesUrl' => SeriesUi::url(new Series(['id' => '{id}', 'structure' => $eStructure])),
			'bedOne' => s("{value} planche", '{value}'),
			'bedMany' => s("{value} planches", '{value}'),
			'lockedClosed' => s("Série clôturée"),
			'lockedSeason' => s("Série d'une autre saison"),
			'sendBack' => s("Envoyer à l'arrière-plan"),
			'poseOpen' => s("Ouvrir la série"),
			'poseClose' => s("Fermer"),
			'filterHere' => s("dont {value} ici", '{value}'),
			'filterNone' => s("aucune ici"),
			'outsideShow' => s("Afficher le hors jardin"),
			'outsideHide' => s("Masquer le hors jardin"),
			'removeBed' => s("Retirer cette planche"),
			'removeBedConfirm' => s("Cette planche sera retirée de l'assolement de la série. Continuer ?"),
			'removeBedMany' => s("Retirer ces {value} planches", '{value}'),
			'removeBedConfirmMany' => s("Ces {value} planches seront retirées de l'assolement de la série. Continuer ?", '{value}'),
			'removeBedConfirmTask' => s("Cette planche sera retirée de l'assolement de l'intervention. Continuer ?"),
			'sizeOnBed' => s("{series} sur la planche {bed}", ['series' => '{series}', 'bed' => '{bed}']),
			'sizeOnFill' => s("{series} sur la surface libre", ['series' => '{series}']),
			'sizeBedOnly' => s("Longueur à assoler · planche {bed}", ['bed' => '{bed}']),
			'sizeFree' => s("{value} libres", '{value}'),
			'sizeConfirmValue' => s("Assoler {value} {unit}", ['value' => '{value}', 'unit' => '{unit}']),
			'sizeConfirmEmpty' => s("Assoler"),
			'sizeCancel' => s("Annuler"),
			'lengthMl' => s("mL"),
			'chipEdit' => s("Régler la longueur assolée"),
			'ungroup' => s("Dissocier"),
			'group' => s("Regrouper"),
			'areaUnit' => s("m²"),
			'hiddenOne' => s("bloc à l'arrière-plan"),
			'hiddenMany' => s("blocs à l'arrière-plan"),
			'hiddenRestore' => s("Tout ramener devant"),
			'manySelected' => s("séries retenues"),
			'manyOutOfPlot' => s("Les séries retenues ne tiennent pas à cet endroit : l'emplacement d'arrivée n'a pas assez de planches."),
			'deselect' => s("Tout désélectionner"),
			'hiddenOneByOne' => s("1 planche masquée par « {value} »", '{value}'),
			'hiddenManyByOne' => s("{count} planches masquées par « {value} »", ['count' => '{count}', 'value' => '{value}']),
			'hiddenOneByMany' => s("1 planche masquée par {value} filtres", '{value}'),
			'hiddenManyByMany' => s("{count} planches masquées par {value} filtres", ['count' => '{count}', 'value' => '{value}']),
		]).';</script>';

	}

	public function getWeeksShown(\structure\Structure $eStructure, int $season): array {

		$eConfiguration = self::getCalendar($eStructure);

		return [
			$eConfiguration['calendarMonthStart'] ? $this->getWeekPosition(($season - 1).'-'.sprintf('%02d', $eConfiguration['calendarMonthStart']).'-01', $season) : 0,
			$eConfiguration['calendarMonthStop'] ? $this->getWeekPosition(($season + 1).'-'.sprintf('%02d', $eConfiguration['calendarMonthStop']).'-28', $season) : 100,
		];

	}

	/**
	 * La semaine d'un jour, codée comme positionPlace() code les semaines : son numéro, plus cent par année d'écart
	 * avec la saison. L'année est celle de la semaine et non celle du jour : le 1er janvier 2027 tombe dans la
	 * semaine 53 de 2026, qu'il faut coder 53 - 100 depuis 2027 et non 53.
	 */
	protected function getWeekPosition(string $date, int $season): int {

		$ts = strtotime($date);

		return ((int)date('o', $ts) - $season) * 100 + (int)date('W', $ts);

	}

	public function getTimelineLines(\structure\Structure $eStructure, \Collection $cPlace, int $season): array {

		$lines = [];
		$stops = [];

		[$firstWeekShown, $lastWeekShown] = $this->getWeeksShown($eStructure, $season);

		foreach($cPlace as $ePlace) {
			$this->positionPlace($ePlace, $season, $firstWeekShown, $lastWeekShown);
		}

		$cPlace->sort('positionStart');

		foreach($cPlace as $ePlace) {

			// Il faut au moins une date de démarrage
			if($ePlace['positionStart'] === NULL) {
				continue;
			}

			$added = FALSE;

			foreach($lines as $key => $line) {

				if(
					$ePlace['visible'] === FALSE or
					isset($stops[$key]) === FALSE or
					$ePlace['positionStart'] >= $stops[$key]
				) {

					$lines[$key][] = $ePlace;
					$added = TRUE;
					break;

				}

			}

			if($added === FALSE) {
				$key = count($lines);
				$lines[] = [$ePlace];
			}

			if($ePlace['visible']) {
				$stops[$key] = $ePlace['positionStop'];
			}

		}

		return $lines;

	}

	public function getTimelineHeight(\structure\Structure $eStructure, \Collection $cPlace, int $season, bool $print = FALSE, int $lanesMin = 0): float {

		$lanes = max($lanesMin, count($this->getTimelineLines($eStructure, $cPlace, $season)));

		return ($lanes === 0) ? 0.0 : $this->getTimelineSizes($lanes, $print, $eStructure->getView('viewSoilOverlay'), $eStructure->getView('viewSoilTaskWeeks'))[3];

	}

	/**
	 * Toutes les séries ont la même hauteur, celle d'une série seule sur sa planche : la ligne moins sa marge (décidé le
	 * 2026-11-28). Des séries qui se chevauchent ne se partagent pas cette hauteur. Dissociées, chacune prend sa voie et
	 * la ligne grandit d'un bloc par voie ; superposées (`viewSoilOverlay`, au Plan comme à la Liste), chaque voie se pose sur
	 * la précédente, décalée de OVERLAY_SHIFT vers le bas, et la ligne ne grandit que de ce décalage (décidé le
	 * 2026-12-05). À l'écran, la hauteur minimale d'une ligne de planche (plot.css) vaut celle d'une frise à une voie,
	 * bordure basse en plus : elles changent ensemble. Sur le papier, les traits des semaines des interventions, posés en
	 * pied des blocs et qui en débordent, demandent une marge double.
	 *
	 * @return array{0: float, 1: float, 2: float, 3: float} marge, pas d'une voie à la suivante, hauteur d'un bloc et de la ligne, en rem
	 */
	protected function getTimelineSizes(int $lanes, bool $print, bool $overlay, bool $taskWeeks): array {

		$padding = $print ? ($taskWeeks ? 0.2 : 0.1) : 0.125;
		$block = $print ? 2.0 : 1.875;
		$step = $overlay ? self::OVERLAY_SHIFT : $block + ($print ? 0.2 : 0.125);

		return [$padding, $step, $block, round($padding * 2 + $block + ($lanes - 1) * $step, 3)];

	}

	public function getTimeline(\structure\Structure $eStructure, \map\Bed $eBed, \Collection $cPlace, int $season, Series|Task|\Element $ePlaceholder, bool $print): string {

		$lines = $this->getTimelineLines($eStructure, $cPlace, $season);

		// Une planche vide n'a pas de ligne, mais elle a une place à offrir : sans
		// cela le fantôme du mode Poser manquait sur les surfaces libres, qui sont
		// justement celles qui ne portent encore rien.
		if($lines === [] and $ePlaceholder->empty()) {
			return '';
		}

		[$firstWeekShown, $lastWeekShown] = $this->getWeeksShown($eStructure, $season);

		[$basePadding, $baseStep, $baseHeight, $totalHeight] = $this->getTimelineSizes(max(1, count($lines)), $print, $eStructure->getView('viewSoilOverlay'), $eStructure->getView('viewSoilTaskWeeks'));

		$list = '';
		$gap = 0;
		$tasks = [];

		$hasCurrent = FALSE;

		foreach($lines as $key => $line) {

			$positions = [];

			foreach($line as $index => $ePlace) {

				$isCurrent = self::isPlaceOf($ePlace, $ePlaceholder);

				if($isCurrent) {
					$hasCurrent = TRUE;
				}

				$style = 'height: '.$baseHeight.'rem; top: '.round($basePadding + $key * $baseStep, 3).'rem;';

				if($ePlace['series']->empty()) {

					$task = $this->getTaskTimeline($eStructure, $eBed, $season, $ePlace, $style, $isCurrent, print: $print);

					if($task !== '') {
						$tasks[] = $ePlace;
					}

					$list .= $task;

				} else {
					$list .= $this->getSeriesTimeline($eStructure, $eBed, $season, $ePlace, $ePlace['series'], $ePlace['series']['cCultivation'], FALSE, $style, $print, $isCurrent);
				}

			}

		}

		if($ePlaceholder->notEmpty() and $hasCurrent === FALSE) {

			$ePlace = new Place([
				'missing' => FALSE,
				'series' => $ePlaceholder instanceof Series ? $ePlaceholder : new Series(),
				'task' => $ePlaceholder instanceof Task ? $ePlaceholder : new Task(),
			]);

			$this->positionPlace($ePlace, $season, $firstWeekShown, $lastWeekShown);

			if($ePlace['positionStart'] !== NULL and $ePlace['positionStop'] !== NULL) {

				// Le cadre a la hauteur d'un bloc posé, celle de la série une fois ajoutée, et entoure « + Ajouter », centré
				// sur la ligne (.place-pose-timeline)
				$ghostStyle = 'height: '.$baseHeight.'rem; top: calc(50% - '.($baseHeight / 2).'rem);';

				$list .= ($ePlaceholder instanceof Task) ?
					$this->getTaskTimeline($eStructure, $eBed, $season, $ePlace, $ghostStyle, TRUE, TRUE) :
					$this->getSeriesTimeline($eStructure, $eBed, $season, $ePlace, $ePlaceholder, $ePlaceholder['cCultivation'], TRUE, $ghostStyle, $print);

			}

		}

		if($list === '') {
			return '';
		} else {

			$h = '<div class="place-grid-series-timeline-lines" style="height: '.$totalHeight.'rem">';
				$h .= $list;
			$h .= '</div>';

			if($print and $tasks !== []) {

				// La ligne des noms part du premier repère de la planche, et non du début de l'axe
				[$startTs, $stopTs] = $this->getBounds(self::getCalendar($eStructure), $season);
				$minTs = min(array_map(fn(Place $ePlace) => $this->positionToWeekTask($ePlace['positionStart'], $season, 0), $tasks));

				$h .= self::getTasksPrinted(array_map(fn(Place $ePlace) => $ePlace['task'], $tasks), $season, max(0, ($minTs - $startTs) / ($stopTs - $startTs) * 100));

			}

			return $h;

		}

	}

	protected function positionPlaceTask(Place $ePlace, int $season): void {

		$ePlace['positionStart'] = NULL;
		$ePlace['positionStop'] = NULL;
		$ePlace['missing'] = FALSE;

		if(($ePlace['task'] ?? new Task())->empty()) {
			return;
		}

		$week = $ePlace['task']['doneWeek'] ?? $ePlace['task']['plannedWeek'] ?? NULL;

		if($week === NULL) {
			return;
		}

		$offset = (week_year($week) - $season) * 100;

		$ePlace['positionStart'] = week_number($week) + $offset;
		$ePlace['positionStop'] = week_number($week) + 1 + $offset;
		$ePlace['visible'] = TRUE;

	}

	protected function positionPlace(Place $ePlace, int $season, int $firstWeekShown, int $lastWeekShown): void {

		if($ePlace['series']->empty()) {

			$this->positionPlaceTask($ePlace, $season);

			return;

		}

		$ePlace['missing'] = FALSE;

		if(
			$ePlace['series']['cycle'] === Series::PERENNIAL and
			$ePlace['series']['perennialSeason'] > 1
		) {

			$ePlace['positionStart'] = 1 + ($ePlace['series']['season'] - $season) * 100;

		} else {

			$ePlace['positionStart'] = $ePlace['series']['bedStartCalculated'] !== NULL ?
				($ePlace['series']['bedStartCalculated'] + ($ePlace['series']['season'] - $season) * 100) :
				NULL;

		}

		if(
			$ePlace['series']['cycle'] === Series::PERENNIAL and
			($ePlace['series']['perennialLifetime'] === NULL or $ePlace['series']['perennialSeason'] < $ePlace['series']['perennialLifetime'])
		) {

			$ePlace['positionStop'] = 52 + ($ePlace['series']['season'] - $season) * 100;

		} else {

			$ePlace['positionStop'] = $ePlace['series']['bedStopCalculated'] !== NULL ?
				($ePlace['series']['bedStopCalculated'] + ($ePlace['series']['season'] - $season) * 100) :
				NULL;

		}

		if($ePlace['positionStop'] === NULL) {

			$ePlace['missing'] = TRUE;

			if($ePlace['positionStart'] !== NULL) {

				// positionStart porte déjà l'écart entre la saison de la série et celle de l'écran
				$position = $ePlace['positionStart'] + SeriesSetting::MISSING_WEEKS;
				$positionSeason = (int)floor($position / 100);
				$positionWeek = $position - $positionSeason * 100;

				if($positionWeek > 52) {
					$position = ($positionSeason + 1) * 100 + $positionWeek % 52;
				}

				$ePlace['positionStop'] = $position;

			}

		}

		$ePlace['visible'] = (
			$ePlace['positionStart'] !== NULL and
			$ePlace['positionStop'] !== NULL and
			$ePlace['positionStop'] >= $firstWeekShown and
			$ePlace['positionStart'] < $lastWeekShown
		);

	}

	public function getFilterState(\Collection $cZone): array {

		$beds = [];

		foreach($cZone as $eZone) {

			foreach($eZone['cPlot'] as $ePlot) {

				foreach($ePlot['cBed'] as $eBed) {

					$attributes = \map\BedUi::getTestAttributes($eBed);

					if($attributes !== []) {
						$beds[$eBed['id']] = $attributes;
					}

				}

			}

		}

		return $beds;

	}

	/**
	 * Le profil de l'assolement que la frise de la barre dessine : les mètres de planche en place chaque mois, sur les
	 * trente-six mois de l'axe continu, de tous les emplacements que les cartes dessinent. Un emplacement compte dans un
	 * mois au prorata du temps qu'il y couvre, entre les bornes de son bloc (getSeriesBounds()), pour que le profil tombe
	 * là où tombent les blocs. Elle vit ici et non dans une Lib parce qu'elle reprend getSeriesBounds() et positionPlace(),
	 * qui posent les blocs : une copie de ce calcul ailleurs décollerait le profil des blocs au premier changement de l'un
	 * des deux.
	 */
	public function getSoilProfile(\structure\Structure $eStructure, \Collection $cZone, int $season): array {

		$eCalendar = self::getCalendar($eStructure);

		[$startTs, $stopTs] = $this->getBounds($eCalendar, $season);

		$months = [];

		for($month = 0; $month <= 36; $month++) {
			$months[] = strtotime($eCalendar->getCalendarStartDay($season).' + '.$month.' MONTH');
		}

		$profile = array_fill(0, 36, 0.0);
		$bounds = [];

		foreach($cZone as $eZone) {

			foreach($eZone['cPlot'] as $ePlot) {

				foreach($ePlot['cBed'] as $eBed) {

					foreach($eBed['cPlace'] as $ePlace) {

						if($ePlace['series']->empty() or $ePlace['length'] === NULL) {
							continue;
						}

						$eSeries = $ePlace['series'];

						// Une série posée sur plusieurs planches n'a qu'un jeu de bornes
						if(array_key_exists($eSeries['id'], $bounds) === FALSE) {

							$range = $this->getSeriesBounds($eSeries, $season, $startTs, $stopTs);

							$bounds[$eSeries['id']] = ($range === NULL) ? NULL : [
								$startTs + $range[0] / 100 * ($stopTs - $startTs),
								$startTs + $range[1] / 100 * ($stopTs - $startTs),
							];

						}

						if($bounds[$eSeries['id']] === NULL) {
							continue;
						}

						[$fromTs, $toTs] = $bounds[$eSeries['id']];

						for($month = 0; $month < 36 and $months[$month] < $toTs; $month++) {

							$covered = min($toTs, $months[$month + 1]) - max($fromTs, $months[$month]);

							if($covered > 0) {
								$profile[$month] += $ePlace['length'] * $covered / ($months[$month + 1] - $months[$month]);
							}

						}

					}

				}

			}

		}

		return $profile;

	}

	public function getPlacementState(\structure\Structure $eStructure, \Collection $cZone, Series $eSeries, int $season): array {

		[$startTs, $stopTs] = $this->getBounds(self::getCalendar($eStructure), $season);

		$target = $eSeries->notEmpty() ? $this->getSeriesBounds($eSeries, $season, $startTs, $stopTs) : NULL;

		$state = [
			'series' => $eSeries->notEmpty() ? $eSeries['id'] : NULL,
			'ghost' => NULL,
			'beds' => [],
		];

		if($target !== NULL) {

			// La hauteur d'un bloc ne dépend pas du réglage de superposition, qui ne décale que les voies suivantes
			$state['ghost'] = [
				'left' => $target[0],
				'width' => $target[1] - $target[0],
				'height' => $this->getTimelineSizes(1, FALSE, FALSE, FALSE)[2],
			];

		}

		foreach($cZone as $eZone) {

			foreach($eZone['cPlot'] as $ePlot) {

				foreach($ePlot['cBed'] as $eBed) {

					$pose = \map\BedUi::getBedPoseParts($eBed, $eSeries, $target);
					$height = $this->getTimelineHeight($eStructure, $eBed['cPlace'], $season);

					$state['beds'][$eBed['id']] = [
						'a' => \map\BedUi::getTestAttributes($eBed),
						'p' => $pose,
						'g' => $this->getGhostHeight($eStructure, $eBed, $eSeries, $season, $height),
						'h' => \map\BedUi::isBedHidden($eBed, $eSeries, 'x'),
						'l' => $height,
					];

				}

			}

		}

		return $state;

	}

	protected function getGhostHeight(\structure\Structure $eStructure, \map\Bed $eBed, Series $eSeries, int $season, float $height): ?float {

		if($eSeries->empty()) {
			return NULL;
		}

		foreach($eBed['cPlace'] as $ePlace) {

			if(self::isPlaceOf($ePlace, $eSeries)) {
				return NULL;
			}

		}

		return ($height > 0) ? $height : $this->getTimelineHeight($eStructure, $eBed['cPlace'], $season, lanesMin: 1);

	}

	/**
	 * Où se pose ce qu'on assole sur la frise d'une planche : sans ces bornes, une planche
	 * n'offre pas de bouton Ajouter.
	 */
	public function getPlacedBounds(\structure\Structure $eStructure, Series|Task $ePlaced, int $season): ?array {

		if($ePlaced->empty()) {
			return NULL;
		}

		[$startTs, $stopTs] = $this->getBounds(self::getCalendar($eStructure), $season);

		return ($ePlaced instanceof Task) ?
			$this->getTaskBounds($ePlaced, $startTs, $stopTs) :
			$this->getSeriesBounds($ePlaced, $season, $startTs, $stopTs);

	}

	public function getSeriesBounds(Series $eSeries, int $season, int $startTs, int $stopTs, int $firstWeekShown = 0, int $lastWeekShown = 100): ?array {

		if($eSeries->empty()) {
			return NULL;
		}

		$ePlaceTest = new Place([
			'missing' => FALSE,
			'series' => $eSeries,
			'task' => new Task(),
		]);

		$this->positionPlace($ePlaceTest, $season, $firstWeekShown, $lastWeekShown);

		if(
			$ePlaceTest['positionStart'] === NULL or
			$ePlaceTest['positionStop'] === NULL
		) {
			return NULL;
		}

		$minTs = $this->positionToWeek($eSeries, $ePlaceTest['positionStart'], $season, 0);
		$maxTs = $this->positionToWeek($eSeries, $ePlaceTest['positionStop'], $season, 6);

		$from = max(0.0, ($minTs - $startTs) / ($stopTs - $startTs) * 100);
		$to = min(100.0, ($maxTs - $startTs) / ($stopTs - $startTs) * 100);

		if($to <= $from) {
			return NULL;
		}

		return [$from, $to];

	}

	public function getTaskBounds(Task $eTask, int $startTs, int $stopTs): ?array {

		$week = $eTask['doneWeek'] ?? $eTask['plannedWeek'] ?? NULL;

		if($week === NULL) {
			return [0.0, 100.0];
		}

		$from = max(0.0, (strtotime(week_date_starts($week)) - $startTs) / ($stopTs - $startTs) * 100);
		$to = min(100.0, (strtotime(week_date_ends($week)) - $startTs) / ($stopTs - $startTs) * 100);

		if($to <= $from) {
			return [0.0, 100.0];
		}

		return [$from, $to];

	}

	/**
	 * $week reçoit la semaine de la position, sauf au premier jour et à la dernière semaine d'une pérenne, que
	 * l'assolement pose à l'année.
	 */
	protected function positionToWeek(Series $eSeries, int $position, int $season, int $gap, ?string &$week = NULL): int {

		$positionSeason = (int)floor($position / 100);
		$positionWeek = (int)($position - $positionSeason * 100);

		$year = $positionSeason + $season;

		if($eSeries['cycle'] === Series::PERENNIAL) {

			if($positionWeek === 1) {
				return strtotime($year.'-01-01 + '.$gap.' DAYS');
			}

			if($positionWeek >= 52) {
				return strtotime($year.'-12-25 + '.$gap.' DAYS');
			}

		}

		$week = $year.'-W'.sprintf('%02d', $positionWeek);

		return strtotime($week.' + '.$gap.' DAYS');

	}

	/**
	 * Sur le papier de la Liste, une intervention d'une semaine n'a pas la place de son nom : le bloc en garde le
	 * repère, et la planche porte en dessous le nom entier de chacune, groupé par nom avec ses semaines (décidé le
	 * 2026-11-28). Le Plan n'écrit pas ces noms (décidé le 2026-12-05).
	 * Les semaines d'une intervention portent leur année quand l'une d'elles n'est pas de la saison, sans quoi
	 * « sem. 15 et 11 de 2025 » se lirait comme deux semaines de 2025.
	 *
	 * @param Task[] $tasks les interventions dessinées sur la planche
	 * @param float $left le premier repère, en pourcentage de l'axe
	 */
	public static function getTasksPrinted(array $tasks, int $season, float $left = 0): string {

		$weeks = [];

		foreach($tasks as $eTask) {

			$name = $eTask['action']->notEmpty() ? $eTask['action']['name'] : s("Intervention");
			$week = $eTask['doneWeek'] ?? $eTask['plannedWeek'] ?? NULL;

			if($week !== NULL) {
				$weeks[$name][$week] = $week;
			}

		}

		if($weeks === []) {
			return '';
		}

		// Les semaines dans l'ordre, et les noms dans l'ordre de leur première semaine
		array_walk($weeks, fn(array &$list) => ksort($list));
		uasort($weeks, fn(array $a, array $b) => strcmp(array_key_first($a), array_key_first($b)));

		$items = [];

		foreach($weeks as $name => $list) {

			$years = array_values(array_unique(array_map(week_year(...), $list)));
			$withYear = ($years !== [$season]);

			$list = array_map(fn(string $week) => $withYear ?
				s("{week} de {year}", ['week' => week_number($week), 'year' => week_year($week)]) :
				(string)week_number($week), array_values($list));
			$last = array_pop($list);

			$items[] = s("{name} sem. {weeks}", [
				'name' => $name,
				'weeks' => ($list === []) ? $last : s("{list} et {last}", ['list' => implode(', ', $list), 'last' => $last])
			]);

		}

		// La ligne part du premier repère, sauf dans le dernier quart de l'axe, qui n'a plus la place d'un nom : elle y finit
		// au repère, alignée à droite
		if($left > 75) {
			$style = 'margin-right: '.(100 - $left).'%; text-align: right';
		} else if($left > 0) {
			$style = 'margin-left: '.$left.'%';
		} else {
			$style = '';
		}

		return '<div class="place-tasks-printed"'.($style !== '' ? ' style="'.$style.'"' : '').'>'.encode(implode(', ', $items)).'</div>';

	}

	protected function getTaskTimeline(\structure\Structure $eStructure, \map\Bed $eBed, int $season, Place $ePlace, string $style, bool $isCurrent = FALSE, bool $isPlaceholder = FALSE, bool $print = FALSE): string {

		$eTask = $ePlace['task'];

		if($eTask->empty()) {
			return '';
		}

		$minTs = $this->positionToWeekTask($ePlace['positionStart'], $season, 0);
		$maxTs = $this->positionToWeekTask($ePlace['positionStop'], $season, 6);

		[$startTs, $stopTs] = $this->getBounds(self::getCalendar($eStructure), $season);

		if($maxTs <= $startTs or $minTs >= $stopTs) {
			return '';
		}

		$class = $isPlaceholder ?
			'place-grid-series-timeline-placeholder bed-write' :
			'place-grid-series-timeline-task';

		$class .= ($isCurrent and $isPlaceholder === FALSE) ? ' place-current' : '';

		$name = $eTask['action']->notEmpty() ? $eTask['action']['name'] : s("Intervention");

		$style .= $this->getPositionStyle($startTs, $stopTs, $minTs, $maxTs);

		$h = '<div class="place-grid-series-timeline '.$class.'" style="'.$style.'" data-task="'.$eTask['id'].'" data-url="'.\planning\TaskDetailUi::url($eTask).'" data-span="1" data-bed="'.$eBed['id'].'" data-bed-length="'.($eBed['length'] ?? 0).'">';
			// Sur le papier, le nom part sous la planche (getTasksPrinted())
			if($print === FALSE) {
				$h .= '<span class="place-grid-series-timeline-name">'.encode($name).'</span>';
			}
		$h .= '</div>';

		return $h;

	}

	protected function positionToWeekTask(int $position, int $season, int $gap): int {

		$positionSeason = (int)floor($position / 100);
		$positionWeek = max(1, min(53, (int)($position - $positionSeason * 100)));

		return strtotime(($positionSeason + $season).'-W'.sprintf('%02d', $positionWeek).' + '.$gap.' DAYS');

	}

	/**
	 * Les vignettes d'un bloc de la Liste peint aux couleurs des familles : la couleur ne dit plus l'espèce.
	 */
	public static function getTimelineImages(\Collection $cCultivation, bool $print = FALSE): string {

		$h = '<div class="place-grid-series-timeline-images">';

			foreach($cCultivation as $eCultivation) {
				$h .= '<div class="place-grid-series-timeline-plant">';
					$h .= \plant\PlantUi::getVignette($eCultivation['plant'], $print ? '1.2rem' : '1.3rem');
				$h .= '</div>';
			}

		$h .= '</div>';

		return $h;

	}

	protected function getSeriesTimeline(\structure\Structure $eStructure, \map\Bed $eBed, int $season, Place $ePlace, Series $eSeries, \Collection $cCultivation, bool $isPlaceholder, string $style, bool $print, bool $isCurrent = FALSE): string {

		$ePlace->expects(['missing']);

		$cCultivation->expects([
			'harvestWeeks', 'harvestWeeksExpected',
			'cTask'
		]);

		$soilColor = self::getSoilColor($eStructure);

		$minWeek = NULL;
		$maxWeek = NULL;
		$minTs = $this->positionToWeek($eSeries, $ePlace['positionStart'], $season, 0, $minWeek);
		$maxTs = $this->positionToWeek($eSeries, $ePlace['positionStop'], $season, 6, $maxWeek);

		$h = '';

		$isLocked = self::isLocked($eSeries, $season);

		if($isPlaceholder) {
			$class = 'place-grid-series-timeline-placeholder bed-write';
		} else {
			$class = ($season === $eSeries['season']) ? 'place-grid-series-timeline-season' : 'place-grid-series-timeline-not-season';
			$class .= $isLocked ? ' place-locked' : '';
			$class .= $isCurrent ? ' place-current' : '';
		}

		[$startTs, $stopTs] = $this->getBounds(self::getCalendar($eStructure), $season);

		if($maxTs <= $startTs or $minTs >= $stopTs) {
			return '';
		}

		// Le papier ne défile pas : un bloc commencé ou fini hors de la saison imprimée est rogné à ses bornes, sans quoi son
		// nom tombe hors de la page, comme le Plan le fait (PlaceGardenUi::getGardenBlock()).
		if($print) {
			$minTs = max($minTs, $startTs);
			$maxTs = min($maxTs, $stopTs);
		}

		$dropdown = '';

		if($isPlaceholder === FALSE) {

			$paint = self::getSoilPaint($eStructure, $cCultivation);

			// Le fond est la part --soil-tint de la couleur (place.css), à l'écran comme sur le papier ; la récolte reprend la même couleur à sa part.
			$style .= '--soil-paint: '.$paint.';';

			// À l'écran, la récolte d'une couleur sombre ne laisse pas au nom son contraste de 4,5 : elle s'éclaircit, comme au
			// Plan (PlaceGardenUi::getGardenBlock())
			if($print === FALSE) {

				$harvest = SeriesUi::getReadableHarvest($paint, PlaceGardenUi::SOIL_HARVEST);

				if($harvest !== PlaceGardenUi::SOIL_HARVEST) {
					$style .= '--soil-harvest: '.$harvest.'%;';
				}

			}

		}

		if($isPlaceholder === FALSE) {

			if($eSeries['season'] === $season) {
				$style .= 'z-index: '.(1 + (int)round(max(0, min(200, (int)($ePlace['positionStart'] ?? 0) + 60)) / 5)).';';
			}

		}

		$tag = 'div';

		$style .= $this->getPositionStyle($startTs, $stopTs, $minTs, $maxTs);

		$h .= '<'.$tag.' class="place-grid-series-timeline '.$class.' '.($ePlace['missing'] ? 'place-grid-series-timeline-missing' : '').' " style="'.$style.'" '.$dropdown.' data-ajax-navigation="notouch" '.($isPlaceholder ? '': 'data-series="'.$eSeries['id'].'" data-span="1" data-bed="'.$eBed['id'].'" data-length="'.($ePlace['length'] ?? '').'" data-bed-length="'.($eBed['length'] ?? 0).'"'.($isLocked ? ' data-locked="1" data-locked-status="'.$eSeries['status'].'"' : '').self::getSearchAttributes($eSeries, $cCultivation)).'>';

			if($isPlaceholder) {

				if($ePlace['missing']) {
					$h .= \Asset::icon('exclamation-circle-fill', ['class' => 'color-white']).' ';
				}

			} else {

				// Les traits des semaines des interventions disent la récolte à la place de la bande plus foncée
				if($eStructure->getView('viewSoilTaskWeeks')) {
					$h .= self::getSoilActionsBars(self::getSoilActions($eStructure, $eSeries, $cCultivation, $minWeek, $maxWeek), $minTs, $maxTs);
				} else {
					$h .= self::getSoilHarvest($cCultivation, $minTs, $maxTs);
				}

				// La tête est la course de l'étiquette, qui colle au bord gauche de la partie visible de la carte sans
				// passer sur la longueur qui la suit (place.css, « L'étiquette collée »).
				$h .= '<div class="place-grid-series-timeline-head">';
					$h .= '<div class="place-grid-series-timeline-label">';

						if($soilColor === \structure\Member::FAMILY) {
							$h .= self::getTimelineImages($cCultivation, $print);
						}

						$h .= '<div class="place-grid-series-timeline-name">';

							if($ePlace['missing']) {
								$h .= \Asset::icon('exclamation-circle-fill', ['class' => 'place-grid-series-timeline-alert']).' ';
							}

							$h .= PlaceGardenUi::getLockIcon($eSeries, $season);

							$h .= encode($eSeries['name']);

						$h .= '</div>';

					$h .= '</div>';
				$h .= '</div>';

				// La longueur suit l'étiquette et non son intérieur : le nom seul se coupe de points de suspension,
				// et la longueur reste entière à sa droite (place.css, « Une seule ligne »).
				if(
					$ePlace->notEmpty() and
					$eSeries['status'] === Series::OPEN
				) {

					if($eSeries['use'] === Series::BED) {
						$h .= PlaceGardenUi::getBlockFill($eSeries, $ePlace, $eBed, 1);
					} else {
						$h .= '<span class="place-grid-series-timeline-more">'.s("{area} m²", $ePlace).'</span>';
					}

				}

			}

		$h .= '</'.$tag.'>';

		return $h;

	}

	/**
	 * Les semaines des interventions d'un bloc, quand le membre les affiche : l'implantation de chaque culture, sa récolte
	 * de la première à la dernière semaine, et, sur une série annuelle, une intervention qui prépare le sol seulement si
	 * sa première semaine ouvre le bloc ou sa dernière le ferme. Chacune avec la couleur de son action.
	 *
	 * @return array<array{color: string, weekStart: string, weekStop: string}>
	 */
	protected static function getSoilActions(\structure\Structure $eStructure, Series $eSeries, \Collection $cCultivation, ?string $minWeek, ?string $maxWeek): array {

		if($eStructure->getView('viewSoilTaskWeeks') === FALSE) {
			return [];
		}

		$actions = [];

		if($eSeries['cycle'] === Series::ANNUAL) {

			foreach($eSeries['cTaskSoil'] as $eTaskSoil) {

				if($eTaskSoil['minWeek'] === $minWeek) {
					$actions[] = ['color' => $eTaskSoil['action']['color'], 'weekStart' => $eTaskSoil['minWeek'], 'weekStop' => $eTaskSoil['minWeek']];
				}

				if($eTaskSoil['maxWeek'] === $maxWeek) {
					$actions[] = ['color' => $eTaskSoil['action']['color'], 'weekStart' => $eTaskSoil['maxWeek'], 'weekStop' => $eTaskSoil['maxWeek']];
				}

			}

		}

		// L'implantation et la récolte se trouvent par leur fqn, que chaque structure porte une fois
		$cActionMain = \work\WorkSetting::getMainActions($eStructure);

		foreach($cCultivation as $eCultivation) {

			if($eCultivation['startAction'] !== NULL) {

				$fqn = match($eCultivation['startAction']) {
					Cultivation::PLANTING => ACTION_PLANTATION,
					Cultivation::SOWING => ACTION_SEMIS_DIRECT,
				};

				if($cActionMain->offsetExists($fqn)) {

					$week = $eCultivation->getStartWeek($eCultivation['season']);

					$actions[] = ['color' => $cActionMain[$fqn]['color'], 'weekStart' => $week, 'weekStop' => $week];

				}

			}

			$harvests = array_merge($eCultivation['harvestWeeksExpected'] ?? [], $eCultivation['harvestWeeks'] ?? []);

			if($harvests !== [] and $cActionMain->offsetExists(ACTION_RECOLTE)) {
				$actions[] = ['color' => $cActionMain[ACTION_RECOLTE]['color'], 'weekStart' => min($harvests), 'weekStop' => max($harvests)];
			}

		}

		return $actions;

	}

	/**
	 * Les traits des semaines des interventions, en pied d'un bloc de la Liste, au bord droit d'un bloc du Plan : la
	 * feuille de chaque vue les pose, d'après leur part de la longueur du bloc. Le plus tardif vient en premier, pour que
	 * le plus tôt passe devant quand deux traits se recouvrent.
	 */
	protected static function getSoilActionsBars(array $actions, int $minTs, int $maxTs): string {

		usort($actions, fn(array $action1, array $action2) => $action2['weekStart'] <=> $action1['weekStart']);

		$h = '';

		foreach($actions as ['color' => $color, 'weekStart' => $startWeek, 'weekStop' => $stopWeek]) {

			$share = self::getSoilShare($startWeek, $stopWeek, $minTs, $maxTs);

			if($share === NULL) {
				continue;
			}

			[$from, $size] = $share;

			$h .= '<div class="place-grid-series-timeline-week" style="--from: '.round($from, 3).'%; --size: '.round($size, 3).'%; --week-paint: '.$color.'"></div>';

		}

		// Une couche garde les traits sur la longueur du bloc fermé, que le survol ouvre (place.css, placeGarden.css)
		return ($h === '') ? '' : '<div class="place-grid-series-timeline-weeks">'.$h.'</div>';

	}

	/**
	 * La part d'un bloc, en pourcentage de sa longueur, que couvrent les semaines de $startWeek à $stopWeek
	 * comprises, coupée à ses bords, ou NULL si elles tombent hors du bloc.
	 */
	protected static function getSoilShare(string $startWeek, string $stopWeek, int $minTs, int $maxTs): ?array {

		$startTs = self::getSoilWeek($startWeek)[0];
		$stopTs = self::getSoilWeek($stopWeek)[1];

		$from = ($startTs - $minTs) / ($maxTs - $minTs) * 100;
		$size = ($stopTs - $minTs) / ($maxTs - $minTs) * 100 - $from;

		$from = max(0, min(100, $from));
		$size = max(0, min(100 - $from, $size));

		return ($size > 0) ? [$from, $size] : NULL;

	}

	// Le début et la fin de chaque semaine déjà lue : un plan en lit plusieurs milliers, souvent les mêmes, et les
	// convertir pesait 32 ms sur le Plan de la 368.
	private static array $soilWeeks = [];

	/**
	 * Le premier et le dernier instant d'une semaine.
	 *
	 * @return array{0: int, 1: int}
	 */
	protected static function getSoilWeek(string $week): array {

		return self::$soilWeeks[$week] ??= [
			strtotime(week_date_starts($week).' 00:00:00'),
			strtotime(week_date_ends($week).' 23:59:59'),
		];

	}

	/**
	 * Ce que la couleur change sur les blocs de la Liste (`plan`) ou du Plan (`garden`), par série : la peinture,
	 * l'encre du Plan, la part lisible de la récolte et les vignettes de la Liste. Les cultures d'une série y sont rangées comme
	 * PlotLib::putFromZoneWithSeries() les lit, par semaine d'implantation puis par id.
	 */
	public static function getSoilRepaint(\structure\Structure $eStructure, \Collection $ccCultivation, string $view): array {

		$bySeries = [];

		foreach($ccCultivation as $cCultivationPlant) {
			foreach($cCultivationPlant as $eCultivation) {
				$bySeries[$eCultivation['series']['id']][] = $eCultivation;
			}
		}

		$isFamily = (self::getSoilColor($eStructure) === \structure\Member::FAMILY);

		$blocks = [];

		foreach($bySeries as $seriesId => $cultivations) {

			usort($cultivations, fn(Cultivation $e1, Cultivation $e2) => [$e1['startWeek'] ?? PHP_INT_MIN, $e1['id']] <=> [$e2['startWeek'] ?? PHP_INT_MIN, $e2['id']]);

			$cCultivation = new \Collection($cultivations);
			$paint = self::getSoilPaint($eStructure, $cCultivation);

			// Le Plan ne porte pas de vignette d'espèce sur ses blocs
			if($isFamily === FALSE or $view === \structure\Member::GARDEN) {
				$images = '';
			} else {
				$images = self::getTimelineImages($cCultivation);
			}

			$harvest = SeriesUi::getReadableHarvest($paint, PlaceGardenUi::SOIL_HARVEST);

			$blocks[$seriesId] = [
				'paint' => $paint,
				'ink' => SeriesUi::getSelectorInk($paint),
				// NULL rend au bloc la part de récolte de la feuille
				'harvest' => ($harvest === PlaceGardenUi::SOIL_HARVEST) ? NULL : $harvest.'%',
				'images' => $images,
			];

		}

		return $blocks;

	}

	/**
	 * La couleur d'un bloc : celle de ses espèces, ou de leurs familles, mélangées à parts égales comme le ferait
	 * color-mix(in srgb). Un bloc reste d'une seule teinte quel que soit le nombre de ses cultures, et la récolte de
	 * chacune s'y lit dans le ton foncé. Le gris qu'une espèce reçoit à sa création, ou celui d'une famille sans
	 * couleur, ne ternit pas le mélange des autres : il ne compte que s'il est seul. Calculée ici plutôt que par
	 * color-mix() en CSS, parce que l'encre du nom dans le Plan (SeriesUi::getSelectorInk()) est choisie sur la
	 * couleur obtenue.
	 */
	protected static function getSoilPaint(\structure\Structure $eStructure, \Collection $cCultivation): string {

		$soilColor = self::getSoilColor($eStructure);
		$colors = [];

		foreach($cCultivation as $eCultivation) {

			$colors[] = match($soilColor) {
				\structure\Member::PLANT => $eCultivation['plant']['color'] ?: self::FAMILY_FALLBACK,
				\structure\Member::FAMILY => self::getFamilyColor($eCultivation)
			};

		}

		$colors = array_values(array_unique(array_map(strtolower(...), $colors)));

		if(count($colors) > 1) {
			$colors = array_values(array_diff($colors, [self::FAMILY_FALLBACK, \plant\Plant::model()->getDefaultValue('color')]));
		}

		if($colors === []) {
			return self::FAMILY_FALLBACK;
		}

		if(count($colors) === 1) {
			return $colors[0];
		}

		$channels = [0, 0, 0];

		foreach($colors as $color) {

			if(preg_match('/^#[0-9a-f]{6}$/', $color) === 0) {
				return $colors[0];
			}

			foreach(sscanf($color, '#%2x%2x%2x') as $channel => $value) {
				$channels[$channel] += $value;
			}

		}

		return vsprintf('#%02x%02x%02x', array_map(fn(int $sum) => (int)round($sum / count($colors)), $channels));

	}

	/**
	 * Le second ton d'un bloc : chaque suite de semaines de récolte, prévues ou faites, de ses cultures. Une
	 * récolte interrompue garde son interruption, une suite ne court que d'une semaine à la suivante.
	 */
	protected static function getSoilHarvest(\Collection $cCultivation, int $minTs, int $maxTs): string {

		$h = '';

		foreach(self::getSoilHarvestShares($cCultivation, $minTs, $maxTs) as [$from, $size]) {

			$class = 'place-grid-series-timeline-harvest';
			$class .= ($from <= 0) ? ' place-grid-series-timeline-harvest-start' : '';
			$class .= (round($from + $size, 6) >= 100) ? ' place-grid-series-timeline-harvest-stop' : '';

			$h .= '<div class="'.$class.'" style="left: '.$from.'%; width: '.$size.'%;"></div>';

		}

		return $h;

	}

	/**
	 * Les suites de semaines de récolte d'un bloc, chacune en part de sa longueur (début, taille), dans le sens du temps.
	 * La Liste les pose en largeur, le Plan en hauteur (PlaceGardenUi::getGardenHarvest()).
	 *
	 * @return array<array{0: float, 1: float}>
	 */
	protected static function getSoilHarvestShares(\Collection $cCultivation, int $minTs, int $maxTs): array {

		$weeks = [];

		foreach($cCultivation as $eCultivation) {
			$weeks = array_merge($weeks, $eCultivation['harvestWeeksExpected'] ?? [], $eCultivation['harvestWeeks'] ?? []);
		}

		if($weeks === []) {
			return [];
		}

		$weeks = array_values(array_unique($weeks));
		sort($weeks);

		$runs = [];

		foreach($weeks as $week) {

			$run = array_key_last($runs);

			if(
				$run !== NULL and
				self::getSoilWeek($week)[0] === self::getSoilWeek($runs[$run][1])[1] + 1
			) {
				$runs[$run][1] = $week;
			} else {
				$runs[] = [$week, $week];
			}

		}

		$shares = [];

		foreach($runs as [$startWeek, $stopWeek]) {

			$share = self::getSoilShare($startWeek, $stopWeek, $minTs, $maxTs);

			if($share !== NULL) {
				$shares[] = $share;
			}

		}

		return $shares;

	}

	public function getBounds(\map\Configuration $eConfiguration, int $season): array {

		// L'axe court jusqu'à la fin du dernier jour, borne exclue : il compte alors
		// autant de jours que la grille des mois, et les deux échelles coïncident.
		$startTs = strtotime($eConfiguration->getCalendarStartDay($season));
		$stopTs = strtotime($eConfiguration->getCalendarStopDay($season).' + 1 DAY');

		return [$startTs, $stopTs];

	}

	public function getWeeksInBounds(\map\Configuration $eConfiguration, int $season): array {

		$startWeek = toWeek($eConfiguration->getCalendarStartDay($season));
		$stopWeek = toWeek($eConfiguration->getCalendarStopDay($season));

		$currentWeek = $startWeek;
		$weeks = [];

		do {
			$weeks[] = $currentWeek;
			$currentWeek = toWeek(strtotime($currentWeek.' + 1 WEEK'));
		} while($currentWeek <= $stopWeek);

		return $weeks;

	}

	// Des déclarations, à poser dans l'attribut style du bloc, et non une règle dans
	// un <style> : chaque bloc en portait un, et une feuille de style coûte à chaque
	// recalcul quel que soit le nombre de règles qu'elle contient. Mesuré le
	// 03/09/2026 sur /ferme/32 : recalcul complet 79 ms avec 384 feuilles sur le plan
	// de culture contre 22 ms sans, 185 ms contre 125 ms sur l'assolement et ses 503.
	public function getPositionStyle($startTs, $stopTs, $minTs, $maxTs, ?string $width = NULL, ?int $fixThreshold = NULL, string $fixDirection = 'left', ?string $shiftLeft = NULL, ?string $shiftRight = NULL, ?string $minWidth = NULL): string {

		$left = ($minTs - $startTs) / ($stopTs - $startTs) * 100;
		$right = ($maxTs - $startTs) / ($stopTs - $startTs) * 100;

		if($fixThreshold !== NULL and $right - $left < $fixThreshold) {

			if($fixDirection === 'left') {
				$left = $right - $fixThreshold;
			} else {
				$right = $left + $fixThreshold;
			}

		}

		if($left < 0 or $right <= 100) {
			return 'left: calc('.$left.'%'.($shiftLeft ? ' + '.$shiftLeft : '').'); width: '.($width ?: ($right - $left).'%').';'.($minWidth ? ' min-width: '.$minWidth.';' : '');
		} else {
			return 'right: calc('.(100 - $right).'%'.($shiftRight ? ' + '.$shiftRight : '').'); width: '.($width ?: ($right - $left).'%').';';
		}

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Series::model()->describer($property, [
		]);

		return $d;

	}

}
?>
