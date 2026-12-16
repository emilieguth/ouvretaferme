<?php
namespace map;

class ZoneUi {

	private \series\Series|\series\Task $ePlaced;

	private bool $withForm = FALSE;

	public function __construct() {

		\Asset::css('map', 'zone.css');
		\Asset::js('map', 'zone.js');

		$this->ePlaced = new \series\Series();

	}

	public function setPlaced(\series\Series|\series\Task $e, bool $withForm = FALSE): ZoneUi {

		$e->expects(['cPlace']);

		$this->ePlaced = $e;
		$this->withForm = $withForm;

		return $this;

	}

	/**
	 * La série que le plan arme, portée par le plan lui-même : la fiche du bac
	 * n'est pas toujours là pour la dire.
	 */
	private function getArmed(): string {

		if($this->ePlaced->empty()) {
			return '';
		}

		return ($this->ePlaced instanceof \series\Task) ?
			' data-task="'.$this->ePlaced['id'].'"' :
			' data-series="'.$this->ePlaced['id'].'" data-use="'.$this->ePlaced['use'].'" data-name="'.encode($this->ePlaced['name']).'"';

	}

	public function getPlan(\structure\Structure $eStructure, \Collection $cZone, Zone $eZoneSelected, int $season) {

		$eCalendar = \series\PlaceUi::getCalendar($eStructure);

		[$startTs, $stopTs] = new \series\PlaceUi()->getBounds($eCalendar, $season);

		$paint = new \series\PlaceUi()->getPaint($this->ePlaced);

		$h = '<div id="zone-container" data-structure="'.$eStructure['id'].'"'.$this->getArmed().($paint === NULL ? '' : ' style="--target-paint: '.$paint.'"').'>';

			$h .= '<style>';
				$h .= ':root {';
					$h .= '--zone-content-months: '.$eCalendar['calendarMonths'].';';
				$h .= '}';
			$h .= '</style>';

			// Sur l'axe continu, soilWindow.js fait défiler les cartes ensemble et ouvre la Liste sur janvier de la saison, ou
			// celle du panneau de placement sur le mois où sa série commence
			$axis = \series\PlaceUi::isContinuous() ? \series\PlaceUi::getSoilAxis($eStructure, $season, $this->ePlaced['soilFirst'] ?? NULL) : '';

			$h .= '<div id="zone-content" data-start="'.$startTs.'" data-stop="'.$stopTs.'"'.$axis.'>';

				// Avant la première carte, pour que le navigateur ne peigne aucune carte hors de la fenêtre gardée
				if($axis !== '') {
					$h .= '<script>SeriesSoilWindow.open()</script>';
				}

				// Les jardins de toutes les parcelles se partagent une seule grille, un par rangée sur toute la largeur :
				// chaque carte porte le nom de sa parcelle, et `.zone-wrapper` ne garde que ses attributs, en
				// `display: contents`.
				$h .= '<div class="util-cards util-cards-1 zone-cards">';

					foreach($cZone as $eZone) {

						$h .= '<div class="zone-wrapper" data-zone="'.$eZone['id'].'" data-path-zone="'.encode($eZone['name']).'" data-soil-color="'.\series\PlaceUi::getSoilColor($eStructure).'">';
							$h .= $this->getPlanZone($eStructure, $eZone, $season);
						$h .= '</div>';

					}

				$h .= '</div>';

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * La barre fixée au bas de la fenêtre de la Liste et du Plan sur l'axe continu : « Aujourd'hui » et les parcelles, puis
	 * la frise des trente-six mois, dont on glisse et étire la fenêtre de 3 à 36 mois, et dont les chevrons d'année
	 * ouvrent la Liste sur la saison précédente ou suivante. La recherche est dans la ligne de gestes du haut.
	 * Hors de #zone-container, que les réponses des gestes remplacent : la barre reste, soilWindow.js la remet
	 * d'accord avec les cartes.
	 */
	public function getSoilBar(\structure\Structure $eStructure, \Collection $cZone, Zone $eZoneSelected, int $season, bool $garden = FALSE): string {

		\Asset::js('main', 'basketBar.js');
		\Asset::js('series', 'soilWindow.js');

		$h = '<div class="util-basket-bar util-basket-bar-fixed zone-soil-bar util-print-invisible" id="zone-soil-bar" onrender="MainBasketBar.fix(this)">';

			$h .= '<div class="zone-soil-bar-row">';
				$h .= '<div class="zone-soil-bar-time">';

					// Une saison dont les trente-six mois ne comptent pas la date du jour mène à la saison en cours
					if(abs(\Clock::year() - $season) <= 1) {
						$h .= '<button type="button" class="btn btn-outline-primary zone-soil-today" data-soil-today>'.s("Aujourd'hui").'</button>';
					} else {
						$h .= '<a href="'.\structure\StructureUi::urlCultivationSoil($eStructure, season: \Clock::year()).'" class="btn btn-outline-primary zone-soil-today">'.s("Aujourd'hui").'</a>';
					}

				$h .= '</div>';

				// Au Plan, le zoom de la toile des jardins (SeriesGardenCanvas), ses paliers et la toile entière dans la largeur
				if($garden) {
					$h .= '<div class="zone-soil-bar-zoom">';
						$h .= '<div class="btn-group">';
							$h .= '<button type="button" class="btn btn-only-icon btn-outline-primary" data-garden-zoom="-1">'.\Asset::icon('zoom-out').'</button>';
							$h .= '<span class="btn btn-group-addon btn-form" data-garden-zoom-value>100'."\u{00A0}".'%</span>';
							$h .= '<button type="button" class="btn btn-only-icon btn-outline-primary" data-garden-zoom="1">'.\Asset::icon('zoom-in').'</button>';
						$h .= '</div>';
						$h .= '<button type="button" class="btn btn-outline-primary hide-xs-down" data-garden-fit>'.s("Tout voir").'</button>';
						// En mode Organiser, dès qu'une carte est choisie (gardenCanvas.js, paintControls())
						$h .= '<button type="button" class="btn btn-outline-primary hide" data-garden-deselect>'.s("Tout désélectionner").'</button>';
					$h .= '</div>';
				}

				$h .= '<div class="zone-soil-bar-place">';
					// La barre est en bas de l'écran : son menu s'ouvre vers le haut
					$h .= $this->getPlanCorner($eStructure, $cZone, $eZoneSelected, $season, dropdown: 'top-end');
				$h .= '</div>';

			$h .= '</div>';

			$h .= $this->getSoilBrush($eStructure, $season, new \series\PlaceUi()->getSoilProfile($eStructure, $cZone, $season));

		$h .= '</div>';

		$h .= '<script type="text/javascript">window.seriesSoilLabels = '.json_encode([
			'length' => s("{value} mois", ['value' => '{value}']),
		]).';</script>';

		// La frise et le bouton des parcelles disent la fenêtre et la parcelle à l'écran avant d'être peints
		$h .= '<script>SeriesSoilWindow.bar(); MapZonePath.refresh()</script>';

		if($garden) {
			\Asset::js('series', 'gardenCanvas.js');
			$h .= '<script>SeriesGardenCanvas.bar()</script>';
		}

		return $h;

	}

	/**
	 * La frise des trente-six mois de l'axe, de janvier de l'année qui précède la saison à décembre de celle qui la
	 * suit (util-brush) : les trois années, un trait par mois, le jour s'il y tombe, et la fenêtre
	 * des mois que les cartes montrent, ouverte sur janvier de la saison et sur le nombre de mois que le membre a choisi
	 * en dernier (PlaceUi::getSoilWindow()). soilWindow.js la conduit.
	 * À chaque bout, un chevron ouvre la Liste sur la saison d'avant ou d'après, entre la première et la dernière
	 * saison de la structure, et soilWindow.js y garde les dates de la fenêtre. À la borne, il passe en inert.
	 * Sous les années, le profil de l'assolement ($profile, les mètres en place de chacun des trente-six mois) est
	 * dessiné en marches d'un mois, le mois le plus plein à 72 % de la hauteur. Il ne bouge pas avec la fenêtre.
	 *
	 * `$fixed` rend la frise des Rotations, une grille par année d'implantation : sans profil ni soilWindow.js, la fenêtre reste sur
	 * l'année de la saison, et seuls les chevrons, qui ouvrent les Rotations de l'année d'avant ou d'après, la font
	 * changer.
	 */
	protected function getSoilBrush(\structure\Structure $eStructure, int $season, array $profile, bool $fixed = FALSE): string {

		$months = 36;

		$eConfiguration = $eStructure->conf(\map\Configuration::class);

		$chevron = function(int $direction) use($eStructure, $eConfiguration, $season, $fixed): string {

			$target = $season + $direction;
			$reachable = ($target >= $eConfiguration['seasonFirst'] and $target <= $eConfiguration['seasonLast']);
			$url = $fixed ?
				\structure\StructureUi::urlHistory($eStructure, $target) :
				\structure\StructureUi::urlCultivationSoil($eStructure, season: $target);

			return '<a '.($reachable ? 'href="'.$url.'"' : 'inert').' class="btn btn-only-icon btn-outline-primary zone-soil-year"'.($fixed ? '' : ' data-soil-year="'.$direction.'"').'>'.\Asset::icon($direction < 0 ? 'chevron-left' : 'chevron-right').'</a>';

		};

		[$from, $shown] = $fixed ? [12, 12] : \series\PlaceUi::getSoilWindow($eStructure);

		$h = '<div class="zone-soil-years">';

		$h .= $chevron(-1);

		$h .= '<div class="util-brush zone-soil-brush" style="--util-brush-steps: '.$months.'; --util-brush-from: '.$from.'; --util-brush-shown: '.$shown.'">';
			$h .= '<div class="util-brush-track">';

				$top = max($profile);

				if($top > 0) {

					$points = ['0,100'];

					foreach($profile as $month => $length) {
						$y = round(100 - $length / $top * 72, 2);
						$points[] = $month.','.$y;
						$points[] = ($month + 1).','.$y;
					}

					$points[] = $months.',100';

					$h .= '<svg class="util-brush-profile" viewBox="0 0 '.$months.' 100" preserveAspectRatio="none"><polygon points="'.implode(' ', $points).'"/></svg>';

				}

				$h .= '<div class="util-brush-marks">';
					for($year = $season - 1; $year <= $season + 1; $year++) {
						$h .= '<span class="util-brush-mark">'.$year.'</span>';
					}
				$h .= '</div>';

				// Le jour, compté en mois depuis janvier de la première année
				$now = (\Clock::year() - $season + 1) * 12 + (int)\Clock::format('n') - 1 + ((int)\Clock::format('j') - 1) / (int)\Clock::format('t');

				if($now >= 0 and $now < $months) {
					$h .= '<span class="util-brush-now" style="left: '.round($now / $months * 100, 3).'%"></span>';
				}

				if($fixed) {
					$h .= '<div class="util-brush-window"></div>';
				} else {
					$h .= '<div class="util-brush-window" tabindex="0">';
						$h .= '<span class="util-brush-edge util-brush-start" tabindex="0"></span>';
						$h .= '<span class="util-brush-edge util-brush-end" tabindex="0"></span>';
						$h .= '<span class="util-brush-length">'.s("{value} mois", ['value' => $shown]).'</span>';
					$h .= '</div>';
				}

			$h .= '</div>';
		$h .= '</div>';

		$h .= $chevron(1);

		$h .= '</div>';

		return $h;

	}

	public function getPrinting(\structure\Structure $eStructure, \Collection $cZone, int $season) {

		$h = \main\PdfUi::getPage('0.75cm');

		$h .= '<style>';
			$h .= 'html { font-size: 12px !important; }';
		$h .= '</style>';

		$h .= '<div id="zone-container" class="zone-printing">';

			$h .= '<style>';
				$h .= ':root {';
					$h .= '--zone-content-months: '.Configuration::getCalendarSeason()['calendarMonths'].';';
				$h .= '}';
			$h .= '</style>';
			$h .= '<div id="zone-content">';

				foreach($cZone as $eZone) {

					$h .= '<div class="zone-wrapper" data-soil-color="'.\series\PlaceUi::getSoilColor($eStructure).'">';

						$h .= '<div class="zone-title">';
							$h .= '<span class="color-muted">'.s("Parcelle").'</span>';
							$h .= '<h2>';
								$h .= encode($eZone['name']);
							$h .= '</h2>';
							$h .= '<span class="color-muted">'.$eZone->getArea().'</span>';
						$h .= '</div>';

						$h .= '<table class="zone-table">';

							$h .= '<thead>';
								$h .= '<tr>';
									$h .= '<th>';
										$h .= '<div class="zone-header-season">';
											$h .= new \series\CultivationUi()->getListSeason(Configuration::getCalendarSeason(), $season, soilYears: TRUE);
										$h .= '</div>';
									$h .= '</th>';
								$h .= '</tr>';
							$h .= '</thead>';

							$h .= '<tbody>';
								$h .= '<tr>';

									$h .= '<td>';

										$h .= '<div class="zone-plots">';
											$h .= new PlotUi()->getPlots($eStructure, $eZone['cPlot'], $eZone, $season, new \series\Series(), TRUE);
										$h .= '</div>';

									$h .= '</td>';
								$h .= '</tr>';
							$h .= '</tbody>';
						$h .= '</table>';

					$h .= '</div>';
				}

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	public function getRotation(\structure\Structure $eStructure, \Collection $cZone, Zone $eZoneSelected, int $season, \Search $search = new \Search()) {

		// Les mêmes emplacements que la chronologie et le jardin, et la même règle :
		// tous visibles tant qu'aucun n'est choisi. Un système d'onglets n'en
		// montrait qu'un, et se souvenait du dernier consulté.
		$paint = new \series\PlaceUi()->getPaint($this->ePlaced);

		// Les saisons se partagent la carte à parts égales, quel que soit ce que portent leurs cases : une case chargée passe
		// à la ligne au lieu d'élargir sa colonne. Sous la largeur d'une saison (`--rotation-season`, bed.css), la carte défile.
		$name = BedUi::getRotationNameWidth($cZone);
		$years = $eStructure->conf(Configuration::class)['rotationYears'];

		$style = '--rotation-columns: '.$name.'rem repeat('.$years.', minmax(var(--rotation-season), 1fr));';
		$style .= ' --rotation-width: calc('.$name.'rem + '.$years.' * var(--rotation-season));';

		if($paint !== NULL) {
			$style .= ' --target-paint: '.$paint.';';
		}

		$h = '<div id="zone-container" data-structure="'.$eStructure['id'].'"'.$this->getArmed().' style="'.$style.'">';

			// Les jardins de toutes les parcelles se partagent une seule grille, comme dans la Liste : chaque carte porte
			// le nom de sa parcelle, et `.zone-wrapper` ne garde que ses attributs.
			$h .= '<div class="util-cards util-cards-1 zone-cards">';

				foreach($cZone as $eZone) {

					$eZone->expects(['cPlot']);

					$h .= '<div class="zone-wrapper" data-zone="'.$eZone['id'].'">';
						$h .= new PlotUi()->getRotations($eStructure, $eZone, $eZone['cPlot'], $season);
					$h .= '</div>';

				}

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * La barre fixée au bas de la fenêtre dans l'onglet Rotations, celle de la Liste sans « Aujourd'hui », qui n'a pas
	 * d'objet sur une grille par année d'implantation : les parcelles, dont le menu s'ouvre vers le haut, et sous elles la
	 * frise, qui ne fait que changer d'année. La recherche par famille est dans la ligne de gestes du haut.
	 */
	public function getRotationBar(\structure\Structure $eStructure, \Collection $cZone, Zone $eZoneSelected, int $season): string {

		\Asset::js('main', 'basketBar.js');

		$h = '<div class="util-basket-bar util-basket-bar-fixed zone-soil-bar zone-rotation-bar util-print-invisible" id="zone-soil-bar" onrender="MainBasketBar.fix(this)">';
			$h .= '<div class="zone-soil-bar-row">';
				$h .= '<div class="zone-soil-bar-place">'.$this->getPlanCorner($eStructure, $cZone, $eZoneSelected, $season, dropdown: 'top-end').'</div>';
			$h .= '</div>';
			$h .= $this->getSoilBrush($eStructure, $season, array_fill(0, 36, 0), fixed: TRUE);
		$h .= '</div>';

		return $h;

	}

	public static function getPathLabels(): string {

		return '<script type="text/javascript">window.mapZonePathLabels = '.json_encode([
			'zone' => s("Parcelle {value}", '{value}'),
			'bedOne' => s("{value} planche", '{value}'),
			'bedMany' => s("{value} planches", '{value}'),
		]).';</script>';

	}

	public function getPlanCorner(\structure\Structure $eStructure, \Collection $cZone, Zone $eZoneSelected, int $season, string $dropdown = 'bottom-start'): string {

		$h = '<div class="zone-corner util-print-invisible">';

			if(
				$cZone->count() >= 2 or
				($cZone->count() === 1 and $cZone->first()['cPlot']->count() >= 2)
			) {

				$h .= '<a data-dropdown="'.$dropdown.'" class="zone-button btn btn-outline-primary dropdown-toggle" data-dropdown-hover="true">';
					$h .= '<span class="zone-button-icon">'.\Asset::icon('geo-fill').'</span>';
					$h .= '<span class="zone-dropdown" data-placeholder="'.s("Mes parcelles").'">';
						$h .= $eZoneSelected->notEmpty() ? s("Parcelle {value}", encode($cZone->findById($eZoneSelected)['name'])) : s("Mes parcelles");
					$h .= '</span>';
				$h .= '</a>';
				$h .= '<div id="zone-selector" class="dropdown-list dropdown-list-2" data-wrapper="#zone-container">';

					$h .= '<a class="dropdown-item '.($eZoneSelected->empty() ? 'selected' : '').'" data-tab="" onclick="MapZone.select(undefined)" style="grid-column: span 2">';
						$h .= s("Toutes mes parcelles");
					$h .= '</a>';

					$h .= '<div class="dropdown-divider"></div>';

					if($this->ePlaced->notEmpty()) {
						$zones = array_count_values($this->ePlaced['cPlace']->getColumnCollection('zone')->getIds());
						asort($zones);
						$plots = array_count_values($this->ePlaced['cPlace']->getColumnCollection('plot')->getIds());
						asort($plots);
					}

					foreach($cZone as $eZone) {

						$beds = $zones[$eZone['id']] ?? 0;

						$h .= '<a class="dropdown-item '.($eZoneSelected->is($eZone) ? 'selected' : '').'" data-zone="'.$eZone['id'].'" onclick="MapZone.select('.$eZone['id'].')" '.attr('data-placeholder', s("Parcelle {value}", $eZone['name'])).' style="grid-column: span 2">';
							$h .= s("Parcelle {value}", encode($eZone['name']));
							if($this->ePlaced->notEmpty()) {
								$h .= \main\DesignUi::getCounter($beds > 0 ? $beds : '', 'solid', class: 'zone-count', attributes: ['id' => 'zone-count-'.$eZone['id']]);
							}
						$h .= '</a>';

						foreach($eZone['cPlot'] as $ePlot) {

							if($ePlot['zoneFill']) {
								continue;
							}

							$beds = $plots[$ePlot['id']] ?? 0;

							$h .= '<a class="dropdown-item" data-plot="'.$ePlot['id'].'" onclick="MapZone.select('.$eZone['id'].', '.$ePlot['id'].')" '.attr('data-placeholder', $ePlot['name']).'>';
								$h .= \Asset::icon('chevron-right').' '.encode($ePlot->getLabel());
								if($this->ePlaced->notEmpty()) {
									$h .= \main\DesignUi::getCounter($beds > 0 ? $beds : '', 'solid', class: 'zone-count', attributes: ['id' => 'plot-count-'.$ePlot['id']]);
								}
							$h .= '</a>';

						}

					}

				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	public function getPlanZone(\structure\Structure $eStructure, Zone $eZone, int $season): string {

		$eZone->expects(['cPlot']);

		$cPlot = $eZone['cPlot'];

		$h = '<div class="zone-plots">';
			$h .= new PlotUi()->getPlots($eStructure, $cPlot, $eZone, $season, $this->ePlaced, FALSE, $this->withForm);
		$h .= '</div>';

		return $h;

	}

	/**
	 * Une parcelle à créer se dessine d'abord, en contour ou en rectangle, sur la carte centrée sur `$center` (MapLib::getMapCenter()),
	 * et sa surface se lit sur le dessin. Remise à plus tard, ou sans centre où l'ouvrir, sa surface se saisit.
	 */
	public function create(\structure\Structure $eStructure, int $season, ?array $center): \Panel {

		$form = new \util\FormUi();

		$eZone = new Zone([
			'structure' => $eStructure,
			'area' => NULL
		]);

		$h = '';

		$h .= $form->openAjax('/map/zone:doCreate', ['id' => 'zone-create', 'autocomplete' => 'off']);

			$h .= $form->hidden('structure', $eStructure['id']);
			$h .= $form->hidden('season', \main\MainSetting::$onlineSeason);
			$h .= $form->hidden('origin', GET('origin'));

			$h .= $form->dynamicGroups($eZone, ['name', 'seasonFirst']);

			if($center !== NULL) {
				$h .= $this->getDrawingCreate($form, $eStructure, $season, $center);
			}

			$h .= new MapUi()->getDrawingArea($form, $eZone, s("Surface de la parcelle"), $center !== NULL);

			$h .= $form->group(
				content: $form->submit(s("Créer la parcelle"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-zone-create',
			title: s("Ajouter une parcelle"),
			body: $h
		);

	}

	/**
	 * Le tracé de la parcelle à créer : un contour posé point par point, ou un rectangle s'il le préfère (MapDrawingPolygon), comme sur la
	 * carte et à l'onboarding.
	 */
	protected function getDrawingCreate(\util\FormUi $form, \structure\Structure $eStructure, int $season, array $center): string {

		// La cote d'une parcelle PAC dit la surface qu'elle ajoute ou retire, dans les gabarits de Zone::getArea()
		$attributes = 'data-drawing-rectangle data-drawing-free data-drawing-pac data-drawing-area-field="area" data-length="'.s("{value} m", '{value}').'"';
		$attributes .= ' data-area-small="'.s("{value} m²", '{value}').'" data-area-large="'.s("{value} ha", '{value}').'"'.new PlanUi()->getMapPac($eStructure);

		$map = new MapUi()->getDrawingZonePanel($form, 'zone-create', $season, $center, 'polygon', 'coordinates', $attributes, [
			'remove' => ['trash', s("Recommencer")]
		]);

		$map .= '<div class="form-info hide" '.attr('data-drawing-pac-info', s("Contour déclaré à la PAC en {value}. Retouchez-le s'il a changé depuis.", '{value}')).'></div>';

		return new MapUi()->getDrawingGroup($form, $map, 'coordinates', s("Dessiner maintenant la parcelle"), 'Zone::coordinates.drawing');

	}

	public function update(Zone $eZone, ?string $origin): \Panel {

		$form = new \util\FormUi();

		$h = '';

		$h .= $form->openAjax('/map/zone:doUpdate', ['id' => 'zone-update']);

			$h .= $form->hidden('structure', $eZone['structure']);
			$h .= $form->hidden('id', $eZone['id']);
			$h .= $form->hidden('season', \main\MainSetting::$onlineSeason);
			$h .= $form->hidden('origin', $origin);

			$h .= $form->dynamicGroup($eZone, 'name');

			$h .= $form->group(
				s("Exploité"),
				new SeasonUi()->getField($form, $eZone),
				['data-wrapper' => 'seasonFirst seasonLast']
			);

			// Une parcelle dessinée a la surface de son contour (ZoneLib::getPropertiesUpdate()) : elle se lit sans se saisir
			if($eZone['coordinates'] === NULL) {
				$h .= $form->dynamicGroup($eZone, 'area');
			} else {
				$h .= $form->group(s("Surface de la parcelle"), '<b>'.s("{value} m²", \util\TextUi::number($eZone['area'], 0)).'</b>');
			}

			$h .= $form->group(
				content: $form->submit(s("Enregistrer"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-zone-update',
			title: s("Modifier une parcelle"),
			body: $h
		);

	}

	public function getZonePlotWidget(\util\FormUi $form, \Collection $cZone, Plot $ePlot = new Plot(), ?string $placeholder = NULL): string {

		$h = '<div>';

			$select = [];

			foreach($cZone as $eZoneSelect) {

				$selectPlots = [];

				foreach($eZoneSelect['cPlot'] as $ePlotSelect) {

					if($ePlotSelect['zoneFill'] === FALSE) {

						$selectPlots[] = [
							'value' => $ePlotSelect['id'],
							'label' => '> '.$ePlotSelect->getLabel(),
							'attributes' => ['data-zone' => $eZoneSelect['id'], 'data-plot' => $ePlotSelect['id']]
						];

					} else {

						$select[] = [
							'value' => $ePlotSelect['id'],
							'label' => s("Parcelle {value}", $eZoneSelect['name']),
							'attributes' => ['style' => 'font-weight: bold; background-color: var(--background)', 'data-zone' => $eZoneSelect['id']]
						];

					}

				}

				$select = array_merge($select, $selectPlots);

			}

			$h .= $form->select('plot', $select, $ePlot, [
				'placeholder' => $placeholder
			]);

		$h .= '</div>';

		return $h;

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Zone::model()->describer($property, [
			'name' => s("Nom de la parcelle"),
			'structure' => s("Ferme"),
			'area' => s("Surface de la parcelle"),
			'seasonFirst' => s("Exploité depuis"),
			'seasonLast' => s("Exploité jusqu'à"),
			'createdAt' => s("Créé le"),
		]);

		switch($property) {

			case 'name' :
				$d->attributes = [
					'placeholder' => s("Ex. : Parcelle principale")
				];
				break;

			case 'area' :
				$d->unit = s("m²");
				break;

			case 'seasonFirst' :
			case 'seasonLast' :
				$d->field = function(\util\FormUi $form, \Element $e, $property) {

					$placeholder = [
						'seasonFirst' => s("la nuit des temps"),
						'seasonLast' => s("la fin des temps")
					][$property];

					return new SeasonUi()->getDescriberField($form, $e, $e['structure'], NULL, NULL, $property, $placeholder);
				};
				break;

		}

		return $d;

	}

}
?>
