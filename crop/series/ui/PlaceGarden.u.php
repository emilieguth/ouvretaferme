<?php
namespace series;

/**
 * Vue « Par jardin » du plan d'assolement.
 *
 * Colonnes = planches, axe vertical = temps : la fenêtre calendaire de la
 * structure est projetée en pourcentages sur la hauteur de chaque colonne, en
 * réutilisant le positionnement en semaines de PlaceUi (positionPlace), le
 * même qui sert à la chronologie horizontale. Le flux d'assolement est
 * inchangé : mêmes champs beds[] / sizes[], même formulaire place:doUpdate.
 */
class PlaceGardenUi extends PlaceUi {

	private Series|Task $ePlaced;

	private int $firstWeekShown = 0;
	private int $lastWeekShown = 100;

	// Les bornes de chaque série dans la fenêtre affichée, par getGardenBounds()
	private array $gardenBounds = [];

	// Le papier garde l'aplat de couleur et n'a pas de bloc de groupe : posé par getPrinting().
	private bool $printing = FALSE;

	// Les trois premières espèces peintes, par nom, avec leur couleur d'espèce et de famille : les aperçus du menu
	// Affichage (SeriesSoilMenu.paint()) les lisent quand le bac, qui porte ces couleurs sur ses cartes, n'est pas ouvert.
	private array $soilPreview = [];

	// Hauteur minimale d'un bloc, en pourcentage de la colonne : en deçà il
	// resterait illisible et incliquable. Le fantôme, le bouton de pose et le
	// cadre d'arrivée s'y tiennent aussi, sinon ils cessent de se superposer.
	const BLOCK_HEIGHT_MIN = 3.5;

	// La part de la couleur d'une série dans sa bande de récolte, à l'écran (placeGarden.css)
	const SOIL_HARVEST = 55;

	// La part de la saturation de l'espèce que gardent la culture et la récolte, à l'écran (--soil-chroma de placeGarden.css et place.css)
	const SOIL_CHROMA = 0.8;

	// Voies dessinées au maximum dans une colonne, planche ou surface libre ;
	// au-delà, la colonne défile pour atteindre les suivantes.
	const LANES_MAX = 4;

	// Largeur d'une voie de surface libre, en rem (88 px à 16, la maquette).
	const FILL_LANE_WIDTH = 6.05;

	// Nombre de planches à partir duquel un emplacement mérite sa mini-carte

	public function __construct() {

		parent::__construct();

		\Asset::css('series', 'placeGarden.css');

		// La grille par jardin emprunte le bandeau de parcelle à map : sans cette
		// feuille il sort nu sur les pages qui ne rendent que le jardin, comme
		// place:update. getGarden() la chargeait par effet de bord, en construisant
		// un ZoneUi dont il ne se servait pas.
		\Asset::css('map', 'zone.css');

		// Et sur l'axe continu, la tête de carte de la Liste (PlotUi::getSoilTitle())
		\Asset::css('map', 'plot.css');

		$this->ePlaced = new Series();

	}

	public function setPlaced(Series|Task $e): static {

		$this->ePlaced = $e;

		return $this;

	}

	/**
	 * Les bornes et les réglages internes dont le rendu d'une colonne dépend.
	 * Extrait de getGarden() pour qu'une réponse ciblée puisse rendre une colonne
	 * seule sans repasser par le plan entier.
	 *
	 * @return array{0: int, 1: int} les bornes de la tranche affichée
	 */
	public function prepareGarden(\structure\Structure $eStructure, \Collection $cZone, int $season): array {

		[$startTs, $stopTs] = $this->prepareGardenWindow($eStructure, $season);

		$overlay = $eStructure->getView('viewSoilOverlay');

		foreach($cZone as $eZone) {
			foreach($eZone['cPlot'] as $ePlot) {
				$this->putGardenLanes($ePlot['cBed'], $season, $startTs, $stopTs, $overlay);
				$this->putGardenMerge($ePlot['cBed'], $season, $startTs, $stopTs);
				$this->putGardenMergeLength($ePlot['cBed']);
				$this->putGardenGroups($eStructure, $ePlot['cBed'], $season, $startTs, $stopTs);
			}
		}

		return [$startTs, $stopTs];

	}

	/**
	 * La fenêtre affichée : ses bornes en secondes, et en semaines pour positionPlace(),
	 * les mêmes que PlaceUi::getTimeline(). Séparée de prepareGarden() parce que le
	 * paquet d'état n'a besoin que d'elle : il ne dessine aucun bloc, donc ni fusion
	 * ni voie.
	 *
	 * @return array{0: int, 1: int}
	 */
	private function prepareGardenWindow(\structure\Structure $eStructure, int $season): array {

		[$startTs, $stopTs] = $this->getBounds(self::getCalendar($eStructure), $season);

		[$this->firstWeekShown, $this->lastWeekShown] = $this->getWeeksShown($eStructure, $season);

		return [$startTs, $stopTs];

	}

	/**
	 * La couleur du fantôme : celle de l'espèce qu'on place. Le bac la pose aussi
	 * côté client, mais le panneau d'une série n'a pas de bac.
	 */
	private function getGardenPaint(\structure\Structure $eStructure): ?string {

		if($this->ePlaced->empty() or ($this->ePlaced instanceof Series) === FALSE) {
			return NULL;
		}

		return self::getSoilPaint($eStructure, $this->ePlaced['cCultivation'] ?? new \Collection());

	}

	/**
	 * Ce qu'un placement change sur un plan déjà dessiné, pour SeriesPlacement.applyGarden() :
	 * la série armée et sa couleur, la tranche de temps du fantôme et du bouton de pose,
	 * et par planche les attributs de test, l'alerte de largeur, le bouton de pose et sa saison de rotation.
	 * Le client applique tel quel, il ne décide rien : chaque valeur sort de la méthode
	 * qui l'écrit dans le rendu complet (getGardenSlice(), isGardenTarget(),
	 * getWidthConfirm(), BedUi::getTestAttributes()), et le témoin ?full=1 de
	 * place:update permet de comparer les deux rendus.
	 *
	 * Pourquoi un paquet et non le plan : redessiner le jardin coûtait 722 Ko et 7 770
	 * nœuds pour une série qui arme 272 planches, quand le clic ne change que des
	 * attributs et deux fragments par colonne. Mesuré le 05/09/2026 sur la ferme 7.
	 */
	public function getGardenState(\structure\Structure $eStructure, \Collection $cZone, int $season): array {

		[$startTs, $stopTs] = $this->prepareGardenWindow($eStructure, $season);

		$slice = $this->getGardenSlice($season, $startTs, $stopTs);
		$isPlaceable = ($slice !== NULL and $this->isGardenPlaceable());

		$eSeries = ($this->ePlaced instanceof Series) ? $this->ePlaced : NULL;

		$state = [
			'series' => ($eSeries !== NULL and $eSeries->notEmpty()) ? $eSeries['id'] : NULL,
			'task' => ($this->ePlaced instanceof Task and $this->ePlaced->notEmpty()) ? $this->ePlaced['id'] : NULL,
			'paint' => $this->getGardenPaint($eStructure),
			'slice' => $isPlaceable ? ['from' => round($slice[0], 2), 'size' => round($slice[1], 2)] : NULL,
			'label' => self::getPoseLabel(),
			'alert' => \Asset::icon('exclamation-circle'),
			'beds' => [],
		];

		// Même règle que getGardenBed() : l'alerte de largeur ne concerne qu'une série
		// en planches dont la largeur est connue, et jamais une surface libre, qui n'a
		// pas de largeur à comparer.
		$isBedWidth = (
			$eSeries !== NULL and
			$eSeries->notEmpty() and
			$eSeries['use'] === Series::BED and
			$eSeries['bedWidth'] !== NULL
		);

		foreach($cZone as $eZone) {

			foreach($eZone['cPlot'] as $ePlot) {

				foreach($ePlot['cBed'] as $eBed) {

					$isPose = ($isPlaceable and $this->isGardenTarget($eBed));

					$state['beds'][$eBed['id']] = [
						'a' => \map\BedUi::getTestAttributes($eBed),
						'w' => ($isBedWidth and $eBed['plotFill'] === FALSE and $eBed['zoneFill'] === FALSE and $eSeries['bedWidth'] !== $eBed['width']),
						'p' => $isPose ? self::getWidthConfirm($eBed, $eSeries).self::getPoseRotation($eBed) : NULL,
						'r' => $isPose ? \map\BedUi::getFamilyLast($eBed) : NULL,
					];

				}

			}

		}

		return $state;

	}

	public function getGarden(\structure\Structure $eStructure, \Collection $cZone, \map\Zone $eZoneSelected, int $season): string {

		[$startTs, $stopTs] = $this->prepareGarden($eStructure, $cZone, $season);

		$months = $this->getGardenMonths($startTs, $stopTs, $season);

		$paint = $this->getGardenPaint($eStructure);

		// Le plan dit lui-même quelle série il arme. Sans cela, la seule source
		// était la fiche du bac : hors bac, ou bac replié, les cadres « + Ajouter »
		// restaient affichés sans que rien ne sache quoi poser.
		$armed = '';

		if($this->ePlaced->notEmpty()) {
			$armed = ($this->ePlaced instanceof Task) ?
				' data-task="'.$this->ePlaced['id'].'"' :
				' data-series="'.$this->ePlaced['id'].'" data-use="'.$this->ePlaced['use'].'" data-name="'.encode($this->ePlaced['name']).'"';
		}

		$continuous = $this->isGardenContinuous();

		// Les jardins d'abord : leurs blocs relèvent les couleurs des aperçus, que la racine porte
		$zones = $this->getGardenZones($eStructure, $cZone, $eZoneSelected, $season, $months, $startTs, $stopTs);

		$h = '<div id="zone-container" data-structure="'.$eStructure['id'].'"'.$armed.($paint === NULL ? '' : ' style="--target-paint: '.$paint.'"').'>';

			if($continuous) {
				$h .= '<div class="garden-canvas">';
			}

			$h .= '<div id="zone-content-garden" data-start="'.$startTs.'" data-stop="'.$stopTs.'"'.$this->getGardenAxis($eStructure, $season).$this->getSoilPreview().($continuous ? $this->getGardenCanvas($eStructure) : '').' style="--garden-months: '.count($months).$this->getGardenTime($startTs, $stopTs).'">';

				// Avant le premier jardin, pour que le navigateur ne peigne aucun jardin hors du sens et de la fenêtre gardés
				if($continuous) {
					$h .= '<script>SeriesSoilWindow.open()</script>';
				}

				$h .= $zones;

				// Après le dernier jardin, pour que chacun soit à sa place sur la toile avant d'être peint
				if($continuous) {
					$h .= '<script>SeriesGardenCanvas.open()</script>';
				}

			$h .= '</div>';

			if($continuous) {
				$h .= '</div>';
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * La toile du Plan (gardenCanvas.js) : le mode d'affichage du membre, et le droit de disposer les jardins, commun à
	 * la structure, que seul qui la gère a.
	 */
	protected function getGardenCanvas(\structure\Structure $eStructure): string {

		\Asset::js('series', 'gardenCanvas.js');

		return ' class="garden-canvas-plane" data-garden-density="'.$eStructure->getView('viewSoilDensity').'"'.($eStructure->canManage() ? ' data-garden-manage' : '');

	}

	/**
	 * La place de la carte sur la toile, une par mode, en px à 100 % ; sans place, gardenCanvas.js la range à la suite.
	 */
	protected function getGardenPlace(\map\Plot $ePlot): string {

		if($this->isGardenContinuous() === FALSE) {
			return '';
		}

		$h = '';

		if($ePlot['gardenLargeX'] !== NULL and $ePlot['gardenLargeY'] !== NULL) {
			$h .= ' data-garden-large="'.$ePlot['gardenLargeX'].','.$ePlot['gardenLargeY'].'"';
		}

		if($ePlot['gardenDenseX'] !== NULL and $ePlot['gardenDenseY'] !== NULL) {
			$h .= ' data-garden-dense="'.$ePlot['gardenDenseX'].','.$ePlot['gardenDenseY'].'"';
		}

		return $h;

	}

	/**
	 * L'axe continu ne vaut qu'à l'écran : le PDF garde le calendrier de la structure.
	 */
	protected function isGardenContinuous(): bool {
		return (self::isContinuous() and $this->printing === FALSE);
	}

	/**
	 * Les années de l'axe continu et du papier, à gauche des mois : une accolade couvre les mois de chacune, et l'année est
	 * une pastille posée dessus, qui reste en haut du jardin tant que ses mois y défilent.
	 */
	protected function getGardenYears(array $months): string {

		$years = [];

		foreach($months as $month) {
			$years[$month['year']] ??= ['top' => $month['top'], 'height' => 0];
			$years[$month['year']]['height'] += $month['height'];
		}

		$h = '';

		foreach($years as $year => ['top' => $top, 'height' => $height]) {
			$h .= PlaceUi::getSoilYear($year, '--from: '.round($top, 4).'%; --size: '.round($height, 4).'%');
		}

		return $h;

	}

	private function addSoilPreview(\Collection $cCultivation): void {

		foreach($cCultivation as $eCultivation) {

			if(count($this->soilPreview) === 3) {
				return;
			}

			$this->soilPreview[$eCultivation['plant']['name']] ??= [
				\structure\Member::PLANT => $eCultivation['plant']['color'] ?: self::FAMILY_FALLBACK,
				\structure\Member::FAMILY => self::getFamilyColor($eCultivation),
			];

		}

	}

	private function getSoilPreview(): string {

		if($this->soilPreview === []) {
			return '';
		}

		return ' data-soil-preview-plant="'.encode(implode(',', array_column($this->soilPreview, \structure\Member::PLANT))).'" data-soil-preview-family="'.encode(implode(',', array_column($this->soilPreview, \structure\Member::FAMILY))).'"';

	}

	/**
	 * Sur l'axe continu, soilWindow.js fait défiler le temps de chaque jardin et ouvre le Plan sur janvier de la saison, ou
	 * celui du panneau de placement sur le mois où sa série commence.
	 */
	private function getGardenAxis(\structure\Structure $eStructure, int $season): string {
		return $this->isGardenContinuous() ? self::getSoilAxis($eStructure, $season, $this->ePlaced['soilFirst'] ?? NULL) : '';
	}

	/**
	 * Sur l'axe continu, ce que le fond de chaque colonne trace sans un nœud de plus (placeGarden.css) : le jour, en part
	 * de la hauteur des colonnes, et la trame des semaines, qui part du premier lundi de l'axe. Ce lundi est compté en
	 * part de l'axe moins une semaine, ce que `background-position` attend en pourcentage pour une trame d'une semaine.
	 */
	private function getGardenTime(int $startTs, int $stopTs): string {

		if($this->isGardenContinuous() === FALSE) {
			return '';
		}

		$days = ($stopTs - $startTs) / 86400;
		$monday = (8 - (int)date('N', $startTs)) % 7;

		$h = '; --garden-days: '.round($days).'; --garden-monday: '.round($monday / ($days - 7) * 100, 4).'%';

		$now = \Clock::timestamp();

		if($now >= $startTs and $now < $stopTs) {
			$h .= '; --soil-now: '.round(($now - $startTs) / ($stopTs - $startTs) * 100, 3).'%';
		}

		return $h;

	}

	/**
	 * La même grille, pour le papier. Elle ne redessine rien : c'est getGardenZones() qui
	 * rend les deux, sans quoi le PDF serait un troisième décalque figé qui prendrait du
	 * retard sur l'écran à la première retouche : le défaut qu'on retire par ailleurs de
	 * ZoneUi::getPrinting().
	 *
	 * Le @page vit ici et non dans la feuille du package : c'est une règle de document,
	 * elle ne se scope pas sous un sélecteur, et placeGarden.css est chargée sur l'écran
	 * d'assolement, où elle gouvernerait le Ctrl+P.
	 */
	public function getPrinting(\structure\Structure $eStructure, \Collection $cZone, int $season): string {

		$this->printing = TRUE;

		[$startTs, $stopTs] = $this->prepareGarden($eStructure, $cZone, $season);

		$months = $this->getGardenMonths($startTs, $stopTs, $season);

		$h = \main\PdfUi::getPage('0.75cm');

		$h .= '<style>';
			$h .= 'html { font-size: 8px !important; }';
		$h .= '</style>';

		// L'axe est linéaire en jours : une trame de semaines s'y pose donc à pas
		// constant, 7 jours sur la durée totale, et ne dérive pas comme le ferait une
		// division du nombre de mois.
		$days = max(1, (int)round(($stopTs - $startTs) / 86400));

		$h .= '<div id="zone-container" class="garden-printing">';

			// Le papier garde Large ou Dense, le mode du membre qui l'édite
			$h .= '<div id="zone-content-garden" data-start="'.$startTs.'" data-stop="'.$stopTs.'" data-garden-density="'.$eStructure->getView('viewSoilDensity').'" style="--garden-months: '.count($months).'; --garden-days: '.$days.'">';

				$h .= $this->getGardenZones($eStructure, $cZone, new \map\Zone(), $season, $months, $startTs, $stopTs, print: TRUE);

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les parcelles et leurs jardins, partagés par l'écran et par le papier. Le papier
	 * ne masque aucune parcelle et n'a pas de bandeau vert : celui-ci ne porte que des
	 * gestes.
	 */
	private function getGardenZones(\structure\Structure $eStructure, \Collection $cZone, \map\Zone $eZoneSelected, int $season, array $months, int $startTs, int $stopTs, bool $print = FALSE): string {

		$h = '';

		foreach($cZone as $eZone) {

			$zone = '';

				// Une parcelle qui a des jardins nommés n'a pas besoin de montrer
				// son hors-jardin vide : il n'apprend rien et prend la place
				// d'un vrai jardin. Un bouton du bandeau le rappelle.
				$named = 0;

				foreach($eZone['cPlot'] as $ePlotNamed) {

					if($ePlotNamed['name'] !== NULL) {
						$named++;
					}

				}

				$outside = [];
				$plots = '';

				foreach($eZone['cPlot'] as $ePlot) {

					$isOutside = ($named > 0 and $this->isPlotEmptyOutside($ePlot, $season, $startTs, $stopTs));

					if($isOutside) {
						$outside[] = $ePlot['id'];
					}

					// Un hors-jardin vide est masqué par la feuille dans les deux rendus.
					// Sur le papier, l'écrire quand même ne coûte que du poids : sur
					// une structure, 17 cartes sur 19 et 204 colonnes pour rien.
					if($print and $isOutside) {
						continue;
					}

					$plots .= $print ?
						$this->getGardenPlotParts($eStructure, $ePlot, $season, $months, $startTs, $stopTs, $isOutside, $named > 0) :
						$this->getGardenPlot($eStructure, $ePlot, $season, $months, $startTs, $stopTs, $isOutside, $named > 0, eZone: $eZone);

				}

				// Une parcelle sans une seule carte n'apprend rien sur le papier : son
				// en-tête resterait seul dans le vide. 118 parcelles sur 759 étaient
				// dans ce cas.
				if($print and $plots === '') {
					continue;
				}

				if($print) {

					// Les mêmes trois informations que la Liste, mais pas sa géométrie : sa
					// gouttière de 4,5 cm est faite pour le paysage, et le Plan empile ses
					// parcelles en portrait.
					$zone .= '<div class="garden-printing-zone">';
						$zone .= '<span class="color-muted">'.s("Parcelle").'</span>';
						$zone .= '<h2>'.encode($eZone['name']).'</h2>';
						$zone .= '<span class="color-muted">'.$eZone->getArea().'</span>';
					$zone .= '</div>';

				} else if($this->isGardenContinuous() === FALSE) {
					$zone .= $this->getGardenZoneBar($eZone, count($outside));
				}

				$zone .= '<div class="garden-plots">'.$plots.'</div>';

			$h .= '<div class="zone-wrapper" data-zone="'.$eZone['id'].'" data-path-zone="'.encode($eZone['name']).'" data-soil-color="'.self::getSoilColor($eStructure).'">'.$zone.'</div>';

		}

		return $h;

	}

	/**
	 * Le bandeau vert d'une parcelle : son nom, sa surface, ce qu'elle contient.
	 */
	protected function getGardenZoneBar(\map\Zone $eZone, int $outside = 0): string {

		$greenhouses = 0;

		foreach($eZone['cPlot'] as $ePlot) {

			if($ePlot['mode'] === \map\Plot::GREENHOUSE) {
				$greenhouses++;
			}

		}

		$h = '<div class="place-zone-bar">';
			$h .= '<b>'.s("Parcelle {value}", encode($eZone['name'])).'</b>';
			$h .= '<span class="place-zone-bar-info">'.$eZone->getArea().'</span>';

			$parts = [];

			if($greenhouses > 0) {
				$parts[] = p("{value} abri", "{value} abris", $greenhouses);
			}

			if($parts !== []) {
				$h .= '<span class="place-zone-bar-info">· '.implode(' · ', $parts).'</span>';
			}

			if($outside > 0) {
				$h .= '<a onclick="SeriesPlace.toggleOutside(this)" class="btn btn-sm btn-transparent place-zone-bar-outside">'.p("Afficher le hors jardin", "Afficher les hors jardin", $outside).'</a>';
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Un emplacement sans nom et sans culture : ce n'est pas un jardin, c'est ce
	 * qui reste de la parcelle quand on en a nommé.
	 */
	protected function isPlotEmptyOutside(\map\Plot $ePlot, int $season, int $startTs, int $stopTs): bool {

		if($ePlot['name'] !== NULL) {
			return FALSE;
		}

		// Même règle que hasGardenSeries() : ce qui compte est ce que le rendu
		// produit, pas ce que la saison contient. Filtrer sur la saison écartait des
		// emplacements qui dessinent des blocs de saisons voisines.
		foreach($ePlot['cBed'] as $eBed) {

			if($this->hasGardenSeries($eBed, $season, $startTs, $stopTs)) {
				return FALSE;
			}

		}

		return TRUE;

	}

	/**
	 * D1, arbitré le 24/08 : sur le papier, un jardin large ne se fait plus trancher au
	 * bord de la page. Il se découpe en tranches de GARDEN_PRINT_COLUMNS colonnes, la
	 * première portant le nom du jardin, les suivantes le même nom suivi de « (suite) ».
	 * La largeur de colonne reste donc constante quel que soit le jardin, ce qui est la
	 * raison d'être de cette direction : deux jardins restent comparables à l'œil.
	 * Le prix, accepté avec elle : un grand jardin ne tient plus sous un seul regard.
	 */
	private const GARDEN_PRINT_COLUMNS = 12;

	private function getGardenPlotParts(\structure\Structure $eStructure, \map\Plot $ePlot, int $season, array $months, int $startTs, int $stopTs, bool $isOutside, bool $named): string {

		$cBed = $ePlot['cBed']->find(fn(\map\Bed $eBed) => $eBed['plotFill'] === FALSE and $eBed['zoneFill'] === FALSE);
		$cBedFill = $ePlot['cBed']->find(fn(\map\Bed $eBed) => $eBed['plotFill'] or $eBed['zoneFill']);

		// Une surface libre qui ne porte rien n'apprend rien sur le papier : elle prend
		// une à quatre largeurs de colonne pour dire « vide ». À l'écran elle reste,
		// c'est une cible de pose.
		foreach($cBedFill as $eBedFill) {

			if($this->hasGardenSeries($eBedFill, $season, $startTs, $stopTs)) {
				$cBed[$eBedFill['id']] = $eBedFill;
			}

		}

		if($cBed->empty()) {
			return '';
		}

		// On pèse en largeurs, jamais en planches : une planche à N voies occupe N
		// largeurs de colonne (getGardenColumnWidth()). C'est vrai ici comme dans la
		// boucle, et ne le peser qu'à un des deux endroits laissait passer tous les
		// débordements réels de la base : un jardin de douze planches ou moins dont
		// la surface libre porte plusieurs séries n'était jamais mesuré.
		$width = 0;

		foreach($cBed as $eBedWidth) {
			$width += max(1, $eBedWidth['lanesDrawn'] ?? 1);
		}

		// La collection est passée même sans découpe : c'est elle qui porte le retrait
		// des surfaces libres vides.
		if($width <= self::GARDEN_PRINT_COLUMNS) {
			return $this->getGardenPart($eStructure, $ePlot, $season, $months, $startTs, $stopTs, $isOutside, $named, $cBed, 0);
		}

		$parts = [[]];
		$width = 0;

		foreach($cBed as $bedId => $eBed) {

			$lanes = max(1, $eBed['lanesDrawn'] ?? 1);

			// Le garde sur la tranche courante évite une tranche vide si une planche
			// pesait à elle seule plus que la page. LANES_MAX la borne à 4, donc
			// le cas ne se produit pas aujourd'hui ; la boucle ne s'appuie pas dessus.
			if($parts[count($parts) - 1] and $width + $lanes > self::GARDEN_PRINT_COLUMNS) {
				$parts[] = [];
				$width = 0;
			}

			$parts[count($parts) - 1][$bedId] = $lanes;
			$width += $lanes;

		}

		$parts = $this->balanceGardenParts($parts, $cBed);

		$h = '';

		foreach($parts as $part => $partLanes) {

			$cBedPart = new \Collection();

			foreach(array_keys($partLanes) as $bedId) {
				$cBedPart[$bedId] = $cBed[$bedId];
			}

			$h .= $this->getGardenPart($eStructure, $ePlot, $season, $months, $startTs, $stopTs, $isOutside, $named, $cBedPart, $part);

		}

		return $h;

	}

	/**
	 * Une surface libre porte-t-elle quelque chose de visible ? La question doit se poser
	 * exactement comme le rendu la pose, sinon on écarte ce que le document aurait montré.
	 * Deux erreurs successives ici, et la même à chaque fois : une condition plus étroite
	 * que ce que le rendu produit.
	 * 1. Filtrer sur la saison était faux, la fenêtre affichée débordant des deux côtés :
	 *    284 blocs et 246 séries disparaissaient sur 93 structures, toutes à 18 mois ou plus.
	 * 2. N'interroger que les blocs était faux aussi : getGardenBed() rend AUSSI la liste
	 *    « Sans dates », dont la condition est le complément exact de la première. 250 lignes
	 *    et 194 séries disparaissaient sur 83 structures. Sur 1 681 colonnes rendues, 151 ne
	 *    portent que cette liste : c'est la population qu'on écartait.
	 */
	private function hasGardenSeries(\map\Bed $eBed, int $season, int $startTs, int $stopTs): bool {

		if($this->getGardenVisibleSeries($eBed, $season, $startTs, $stopTs) !== []) {
			return TRUE;
		}

		// 3. Ne compter que les séries était faux : getGardenBed() rend aussi les blocs
		//    d'intervention hors série, qui ne portent aucune série à compter.
		if($this->hasGardenTask($eBed, $startTs, $stopTs)) {
			return TRUE;
		}

		// getGardenBed() rend deux choses, pas une : des blocs, et la liste « Sans
		// dates » dont la condition est le complément exact de la précédente. Ne
		// tester que les blocs écartait les planches qui ne portent que cette liste.
		// On interroge donc le rendu plutôt que de recopier sa règle, comme
		// getGardenNoDate() le dit lui-même de getGardenBounds().
		return ($this->getGardenNoDate($eBed, $season, $startTs, $stopTs) !== '');

	}

	/**
	 * La surface libre est la dernière colonne d'un jardin et pèse 2 à 4 largeurs :
	 * remplir à 12 puis laisser le reste la fait basculer seule dans une tranche.
	 * Règle tranchée par le maquetteur : elle ne doit jamais s'y retrouver seule.
	 * On recule donc la frontière, la dernière tranche reprenant des planches à celle
	 * qui la précède tant que les deux tiennent sous le budget et que la dernière ne
	 * devient pas la plus grosse. Mesuré sur la base : 105 tranches à surface libre
	 * seule, 0 après.
	 *
	 * Ce que la règle ne fait pas, et qu'il ne faut pas lui prêter : elle ne vide pas
	 * les cartes sans culture. Trois jardins gardent une première carte vide parce que
	 * tout leur contenu est sur la surface libre. C'est voulu, une planche sans culture
	 * étant une information. À l'échelle des 105, les cartes sans bloc passent de 67
	 * à 18.
	 *
	 * Aucune planche n'est masquée et aucune tranche ne dépasse : ce sont les deux
	 * écueils des pistes écartées.
	 */
	private function balanceGardenParts(array $parts, \Collection $cBed): array {

		$last = count($parts) - 1;

		if($last < 1) {
			return $parts;
		}

		// On ne rééquilibre que le cas visé : une dernière tranche qui ne porte que de
		// la surface libre. Une découpe déjà saine ne se touche pas, sans quoi on
		// déshabillerait une tranche pleine pour remplir la dernière.
		foreach(array_keys($parts[$last]) as $bedId) {

			if($cBed[$bedId]['plotFill'] === FALSE and $cBed[$bedId]['zoneFill'] === FALSE) {
				return $parts;
			}

		}

		while(TRUE) {

			$previous = array_keys($parts[$last - 1]);

			// La tranche d'avant garde toujours au moins une planche.
			if(count($previous) <= 1) {
				break;
			}

			$bedId = end($previous);
			$lanes = $parts[$last - 1][$bedId];

			if(array_sum($parts[$last]) + $lanes > self::GARDEN_PRINT_COLUMNS) {
				break;
			}

			// On équilibre, on ne remplit pas : dès que le transfert rendrait la
			// dernière tranche plus grosse que celle d'avant, on s'arrête. Sans ça la
			// frontière reculait jusqu'à ne laisser qu'une colonne devant.
			if(array_sum($parts[$last]) + $lanes > array_sum($parts[$last - 1]) - $lanes) {
				break;
			}

			unset($parts[$last - 1][$bedId]);
			$parts[$last] = [$bedId => $lanes] + $parts[$last];

		}

		return $parts;

	}

	/**
	 * Une tranche se recalcule entièrement sur elle-même. prepareGarden() a posé les
	 * fusions sur le jardin **entier** : un bloc étiré sur 20 planches gardait un span
	 * de 20 dans une grille de 12, sortait de sa carte en absolu, et les planches qu'il
	 * couvrait restaient vides sur la tranche suivante. Rejouer les trois passes sur la
	 * seule tranche redonne à chacune des fusions bornées à ce qu'elle montre, et rend
	 * son bloc à toute planche qui était « couverte » depuis une tranche précédente.
	 */
	private function getGardenPart(\structure\Structure $eStructure, \map\Plot $ePlot, int $season, array $months, int $startTs, int $stopTs, bool $isOutside, bool $named, \Collection $cBedPart, int $part): string {

		$this->putGardenLanes($cBedPart, $season, $startTs, $stopTs, $eStructure->getView('viewSoilOverlay'));
		$this->putGardenMerge($cBedPart, $season, $startTs, $stopTs);
		$this->putGardenMergeLength($cBedPart);
		$this->putGardenGroups($eStructure, $cBedPart, $season, $startTs, $stopTs);

		return $this->getGardenPlot($eStructure, $ePlot, $season, $months, $startTs, $stopTs, $isOutside, $named, $cBedPart, $part);

	}

	public function getGardenPlot(\structure\Structure $eStructure, \map\Plot $ePlot, int $season, array $months, int $startTs, int $stopTs, bool $isOutside = FALSE, bool $named = FALSE, ?\Collection $cBedPart = NULL, int $part = 0, \map\Zone $eZone = new \map\Zone()): string {

		// Les planches réelles d'abord, la surface libre en dernière colonne : elle
		// porte les séries posées à la surface plutôt que sur une planche, et les
		// passer sous silence ferait disparaître ces séries du plan.
		$cBed = $ePlot['cBed']->find(fn(\map\Bed $eBed) => $eBed['plotFill'] === FALSE and $eBed['zoneFill'] === FALSE);
		$cBedFill = $ePlot['cBed']->find(fn(\map\Bed $eBed) => $eBed['plotFill'] or $eBed['zoneFill']);

		// Les planches du jardin entier, que la tête du papier compte aussi sur une tranche ($cBedPart)
		$beds = $cBed->count();

		if($cBed->empty() and $cBedFill->empty()) {
			return '';
		}

		foreach($cBedFill as $eBedFill) {
			$cBed[$eBedFill['id']] = $eBedFill;
		}

		// D1 : une tranche de jardin plutôt que le jardin entier. L'appelant a déjà
		// découpé, on rend la tranche telle quelle.
		if($cBedPart !== NULL) {
			$cBed = $cBedPart;
		}

		$suffix = ($part > 0) ? '-'.$part : '';

		$h = '<div id="'.self::getGardenPlotId($ePlot).$suffix.'" class="plot-wrapper util-card garden-plot '.($isOutside ? 'garden-plot-outside' : '').'" data-plot="'.$ePlot['id'].'"'.$this->getGardenPlace($ePlot).' style="--plot-columns: '.self::getGardenColumnUnits($cBed).'" '.self::getPlotPath($ePlot, $cBed->count()).'>';

		$h .= '<div class="plot-folded" onclick="SeriesPlace.unfoldPlot(this)">';

			// Le nom du titre déplié, parcelle comprise sur l'axe continu, où aucun bandeau ne la nomme au-dessus des cartes
			$foldedName = ($this->isGardenContinuous() and $eZone->notEmpty()) ?
				\map\PlotUi::getSoilName($eZone, $ePlot, $named) :
				\map\PlotUi::getTitle($ePlot, $named);

			if($foldedName !== '') {
				$h .= '<div class="plot-folded-name">'.$foldedName.'</div>';
			}

			$h .= match($ePlot['mode']) {
				\map\Plot::GREENHOUSE => '<span class="badge badge-greenhouse">'.s("Abri").'</span>',
				default => '<span class="badge badge-production">'.s("Plein champ").'</span>',
			};

			// Le compte du titre déplié, sans la surface libre
			$foldedBeds = $cBed->count() - $cBedFill->count();

			if($foldedBeds > 0) {
				$h .= '<div class="plot-folded-info">'.p("{value} planche", "{value} planches", $foldedBeds).'</div>';
			}

			$h .= '<span class="plot-folded-chevron">'.\Asset::icon('chevron-down').'</span>';
		$h .= '</div>';

			$h .= '<div class="garden-plot-title">';

				// Sur l'axe continu, la tête de la carte de la Liste : le bandeau vert de la parcelle n'est plus rendu
				if($this->isGardenContinuous() and $eZone->notEmpty()) {
					$h .= \map\PlotUi::getSoilTitle($eZone, $ePlot, $cBed->count() - $cBedFill->count(), \map\PlotUi::getBedsSize($ePlot), $named);
				} else {
					$h .= \map\PlotUi::getTitle($ePlot, $named);
					if($part > 0) {
						$h .= '<span class="garden-plot-part">'.s("(suite)").'</span>';
					}
					$h .= match($ePlot['mode']) {
						\map\Plot::GREENHOUSE => '<span class="badge badge-greenhouse">'.s("Abri").'</span>',
						default => '<span class="badge badge-production">'.s("Plein champ").'</span>',
					};
					// Le papier dit ce que dit la tête de carte de la page, la parcelle étant déjà nommée au-dessus du jardin
					if($this->printing and $part === 0) {
						$h .= \map\PlotUi::getBedsInfo($ePlot, $beds, \map\PlotUi::getBedsSize($ePlot));
					}
				}

			$h .= '</div>';

			$columns = self::getGardenColumns($cBed);

			$h .= '<div class="garden-scroll">';

				$h .= '<div id="'.self::getGardenGridId($ePlot).$suffix.'" class="garden-grid" style="--garden-columns: '.$columns.'">';

					$h .= '<div class="garden-rail">';
						$h .= '<div class="garden-col-head"></div>';
						$h .= '<div class="garden-rail-body">';
							foreach($months as $month) {
								$h .= '<div class="garden-month'.($month['first'] ? ' garden-month-first' : '').($month['past'] ? ' garden-month-past' : '').'" style="--from: '.$month['top'].'%; --size: '.$month['height'].'%">'.$month['label'].'</div>';
							}
							if($this->isGardenContinuous() or $this->printing) {
								$h .= $this->getGardenYears($months);
							}
						$h .= '</div>';
					$h .= '</div>';

					foreach($cBed as $eBed) {
						$h .= $this->getGardenBed($eStructure, $eBed, $season, $startTs, $stopTs);
					}


				$h .= '</div>';

			$h .= '</div>';

			// Sur l'axe continu, les séries sans dates passent au pied de la carte, comme dans la Liste : le pied d'une
			// colonne tombait au bout de ses trente-six mois, hors de la fenêtre
			if($this->isGardenContinuous() and $this->ePlaced->empty()) {
				$h .= new PlaceNoDateUi()->getFoot($ePlot, $season, fn(\map\Bed $eBed) => $this->getGardenNoDateSeries($eBed, $season, $startTs, $stopTs));
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les séries que cette planche porte sans qu'elles se dessinent nulle part :
	 * un bloc collé en pied de colonne, une ligne par série. Il est plafonné à la
	 * moitié de la colonne et défile en interne — une surface libre en porte
	 * jusqu'à 198, et la liste entière couvrirait dix écrans.
	 */
	/**
	 * Ce que la surface libre annonce : sa taille, ce qu'elle porte déjà, et ce
	 * qui reste. Le compte de séries a été retiré : la surface engagée dit la
	 * même chose dans l'unité qui sert au moment de poser.
	 */
	/**
	 * Ce que la surface libre annonce dans son en-tête : ce qui reste, qui sert au
	 * moment de poser, puis ce qui est engagé, la surface totale s'en déduisant. Le
	 * récapitulatif complet descend dans le corps quand la colonne est vide.
	 *
	 * Un en-tête plus haut que celui des colonnes voisines décale leur corps : les
	 * lignes de mois cessent alors d'être alignées d'une colonne à l'autre.
	 */
	protected function getGardenFillHead(\map\Bed $eBed): string {

		$posed = isset($eBed['areaPosed']) ? (int)round($eBed['areaPosed']) : 0;

		if($posed === 0 or isset($eBed['areaRemaining']) === FALSE) {
			return '';
		}

		$remaining = (int)round($eBed['areaRemaining']);

		$h = '<div>'.p("{value} m² restant", "{value} m² restants", $remaining, ['value' => $remaining]).'</div>';
		$h .= '<div class="util-annotation">'.p("{value} m² engagé", "{value} m² engagés", $posed, ['value' => $posed]).'</div>';

		return $h;

	}

	/**
	 * Le récapitulatif d'une surface libre qui ne porte rien : son corps est vide
	 * sur toute la hauteur, autant y mettre ce que l'en-tête ne peut pas dire sans
	 * grandir.
	 */
	protected function getGardenFillBody(\map\Bed $eBed): string {

		if(($eBed['seriesCount'] ?? 0) > 0 or $eBed['area'] === NULL) {
			return '';
		}

		return '<div class="garden-fill-summary">'.s("{value} m²", $eBed['area']).'</div>';

	}

	protected function getGardenNoDate(\map\Bed $eBed, int $season, int $startTs, int $stopTs): string {

		if($this->isGardenContinuous()) {
			return '';
		}

		$cSeries = $this->getGardenNoDateSeries($eBed, $season, $startTs, $stopTs);

		if($cSeries === []) {
			return '';
		}

		$h = '<div class="place-nodate-block">';

			if(count($cSeries) > 1) {
				$h .= '<span class="place-nodate-head">'.s("Sans dates · {value}", count($cSeries)).'</span>';
			}

			$h .= '<div class="place-nodate-list">';

				foreach($cSeries as $eSeries) {
					$h .= '<a class="place-nodate-line" data-series="'.$eSeries['id'].'" data-bed="'.$eBed['id'].'">'.encode($eSeries['name']).'</a>';
				}

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les séries de cette planche qui ne se dessinent nulle part.
	 *
	 * @return Series[]
	 */
	protected function getGardenNoDateSeries(\map\Bed $eBed, int $season, int $startTs, int $stopTs): array {

		$cSeries = [];

		foreach($eBed['cPlace'] as $ePlace) {

			$eSeries = $ePlace['series'];

			// Seules celles qui ne se dessinent nulle part, et c'est getGardenBounds
			// qui le sait : une pérenne sans dates se place quand même sur l'année
			// entière. Recopier la règle ici la ferait diverger au premier changement.
			if(
				$eSeries->empty() or
				$eSeries['season'] !== $season or
				$this->getGardenBounds($eSeries, $season, $startTs, $stopTs) !== NULL
			) {
				continue;
			}

			$cSeries[] = $eSeries;

		}

		return $cSeries;

	}

	/**
	 * Le bouton qui pose la série sur cette planche sans avoir à la glisser. Il
	 * vit dans le cadre d'arrivée, donc seulement pendant un placement et sur les
	 * seules planches où la pose a un sens : pas celles que la série occupe déjà.
	 */
	/**
	 * La tranche de temps que la série en cours de placement occupe, en haut et
	 * hauteur exprimés en pourcentage de la colonne, ou NULL si elle ne se dessine
	 * pas. Les mêmes bornes minimales qu'un bloc : sans elles, le fantôme, le
	 * bouton et le cadre d'arrivée d'une série courte ne se superposent plus.
	 *
	 * @return array{0: float, 1: float}|NULL
	 */
	protected function getGardenSlice(int $season, int $startTs, int $stopTs): ?array {

		if($this->ePlaced->empty()) {
			return NULL;
		}

		// Le jardin dessine le temps de haut en bas : une intervention y occupe la
		// bande de sa semaine, comme elle occupe une colonne de semaine en chronologie.
		$bounds = ($this->ePlaced instanceof Task) ?
			$this->getTaskBounds($this->ePlaced, $startTs, $stopTs) :
			$this->getGardenBounds($this->ePlaced, $season, $startTs, $stopTs);

		if($bounds === NULL) {
			return NULL;
		}

		[$top, $bottom] = $bounds;

		$height = max($bottom - $top, self::BLOCK_HEIGHT_MIN);

		return [min($top, 100 - $height), $height];

	}

	/**
	 * Une planche est une cible tant que la série n'y est pas déjà posée.
	 */
	/**
	 * Une série clôturée ne s'assole plus : ni bouton, ni fantôme.
	 */
	// Une intervention hors série s'assole comme une série : la page lui pose déjà
	// use = BED et une saison, et seule une série peut être clôturée.
	protected function isGardenPlaceable(): bool {

		if($this->ePlaced->empty()) {
			return FALSE;
		}

		if($this->ePlaced instanceof Task) {
			return TRUE;
		}

		return ($this->ePlaced['status'] !== Series::CLOSED);

	}

	protected function isGardenTarget(\map\Bed $eBed): bool {

		foreach($eBed['cPlace'] as $ePlace) {

			if(self::isPlaceOf($ePlace, $this->ePlaced)) {
				return FALSE;
			}

		}

		return TRUE;

	}

	// Rien à confirmer hors d'une série en planches, ni quand l'une des deux largeurs
	// est inconnue : on ne compare que ce qu'on connaît des deux côtés.
	public static function getWidthConfirm(\map\Bed $eBed, ?\series\Series $eSeries = NULL): string {

		if(
			$eSeries === NULL or
			$eSeries->empty() or
			$eSeries['use'] !== Series::BED or
			$eSeries['bedWidth'] === NULL or
			$eBed['width'] === NULL or
			$eBed['width'] === $eSeries['bedWidth']
		) {
			return '';
		}

		return ' data-confirm="'.encode(s("Cette planche fait {bed} cm, la série est prévue sur des planches de {series} cm. L'assoler ici quand même ?", ['bed' => $eBed['width'], 'series' => $eSeries['bedWidth']])).'"';

	}

	/**
	 * « + Ajouter », dont le mot se masque à l'œil en Dense, trop étroit pour lui (placeGarden.css) : le cadre n'y montre
	 * que le +, et le lecteur d'écran lit toujours « Ajouter ». D'où le + hors de la traduction, que la Liste, qui garde
	 * toujours le mot, n'a pas besoin de séparer (BedUi, s("+ Ajouter")).
	 */
	protected static function getPoseLabel(): string {
		return '<span class="place-pose-label">+ <span class="place-pose-name">'.s("Ajouter").'</span></span>';
	}

	/**
	 * Marque le cadre « + Ajouter » dont la saison de rotation est un intervalle (BedUi::getFamilyLast()) : en Dense,
	 * placeGarden.css ne garde que son icône sur un cadre trop court pour cet intervalle, plus tôt que pour une saison.
	 */
	protected static function getPoseRotation(\map\Bed $eBed): string {

		if(isset($eBed['test']) === FALSE or $eBed['test']['rotationLast'] === NULL) {
			return '';
		}

		[$first, $last] = $eBed['test']['rotationLast'];

		return ($first === $last) ? '' : ' data-rotation-span';

	}

	protected function getGardenPose(\map\Bed $eBed, int $season, int $startTs, int $stopTs): string {

		$slice = $this->getGardenSlice($season, $startTs, $stopTs);

		if($slice === NULL or $this->isGardenPlaceable() === FALSE or $this->isGardenTarget($eBed) === FALSE) {
			return '';
		}

		// Toujours « + Ajouter » : ce que la planche porte déjà ne change rien au
		// geste, et annoncer un reste laissait croire que le bouton en dépendait.
		// La largeur, elle, se signale : le filtre laisse désormais voir toutes les
		// planches, une pose hors largeur doit donc être un choix et non une méprise.
		return '<a class="place-pose" tabindex="0" data-bed="'.$eBed['id'].'"'.self::getWidthConfirm($eBed, ($this->ePlaced instanceof Series) ? $this->ePlaced : NULL).self::getPoseRotation($eBed).' style="--from: '.round($slice[0], 2).'%; --size: '.round($slice[1], 2).'%">'.self::getPoseLabel().\map\BedUi::getFamilyLast($eBed).'</a>';

	}

	/**
	 * Le fantôme : sur chaque planche candidate, la place que la série prendrait
	 * si on l'y posait. Il ne se clique pas et ne porte pas de nom — on sait ce
	 * qu'on tient, et le bouton posé dessus dit ce qu'il reste.
	 */
	protected function getGardenGhost(\map\Bed $eBed, int $season, int $startTs, int $stopTs): string {

		$slice = $this->getGardenSlice($season, $startTs, $stopTs);

		if($slice === NULL or $this->isGardenPlaceable() === FALSE or $this->isGardenTarget($eBed) === FALSE) {
			return '';
		}

		// Le fantôme ne dépend jamais de ce que la planche porte déjà, pas plus que
		// le cadre « + Ajouter » : la variante « reste » le réduisait à la moitié droite
		// de la planche, dans une autre couleur, pour la même promesse de geste.
		return '<div class="place-garden-block place-garden-block-placeholder" style="--from: '.round($slice[0], 2).'%; --size: '.round($slice[1], 2).'%"></div>';

	}

	/**
	 * Sur une surface libre, deux séries qui se chevauchent dans le temps prennent
	 * chacune sa voie, de la largeur d'une planche : la colonne s'élargit d'autant.
	 * Sur une planche, elles se superposent, la plus récente devant, sauf pour qui
	 * a choisi de les dissocier ($overlay à FALSE, l'option du membre) : elles y
	 * prennent aussi chacune sa voie.
	 * Passe avant putGardenMerge(), qui ne fusionne pas une planche à plusieurs voies.
	 */
	protected function putGardenLanes(\Collection $cBed, int $season, int $startTs, int $stopTs, bool $overlay): void {

		foreach($cBed as $eBed) {

			$isFill = ($eBed['plotFill'] or $eBed['zoneFill']);

			$blocks = [];

			foreach($eBed['cPlace'] as $ePlace) {

				$bounds = $this->getGardenBounds($ePlace['series'], $season, $startTs, $stopTs);

				if($bounds === NULL) {
					continue;
				}

				$blocks[] = [
					'series' => $ePlace['series']['id'],
					'top' => $bounds[0],
					'bottom' => $bounds[1],
				];

			}

			// La plus précoce prend la voie de gauche
			usort($blocks, fn($a, $b) => $a['top'] <=> $b['top']);

			$lanes = [];
			$assigned = [];

			foreach($blocks as $block) {

				$placed = FALSE;

				foreach($lanes as $lane => $bottom) {

					if($block['top'] >= $bottom) {
						$lanes[$lane] = $block['bottom'];
						$assigned[$block['series']] = $lane;
						$placed = TRUE;
						break;
					}

				}

				if($placed === FALSE) {
					$lanes[] = $block['bottom'];
					$assigned[$block['series']] = count($lanes) - 1;
				}

			}

			$eBed['lanes'] = max(1, count($lanes));
			$eBed['lane'] = $assigned;

			if($isFill === FALSE and $overlay) {
				continue;
			}

			// Mesuré sur la base : 12 % des surfaces libres dépassent le plafond,
			// jusqu'à 1 936 séries simultanées, soit 170 000 px de défilement
			// interne. La colonne s'arrête à quatre voies de large et défile en
			// interne : toutes les séries restent dessinées, aucune n'est comptée à part.
			$eBed['lanesDrawn'] = min($eBed['lanes'], self::LANES_MAX);
			$eBed['lanesScroll'] = ($eBed['lanes'] > self::LANES_MAX);

			if($isFill === FALSE) {
				continue;
			}

			// Une place existe aussi pour les saisons voisines : les compter faisait
			// annoncer 18 séries là où le panneau de la planche en liste 14. Le
			// compte et la somme des surfaces portent donc sur la même liste.
			$cPlaceSeason = $eBed['cPlace']->find(
				fn(\series\Place $ePlace) => $ePlace['season'] === $season and $ePlace['series']->notEmpty()
			);

			$eBed['seriesCount'] = $cPlaceSeason->count();
			$eBed['seriesHidden'] = $eBed['seriesCount'] - count($eBed['lane']);

			// Le reste ne s'annonce que s'il est vrai : 19 % des séries posées sur
			// une surface libre n'ont pas de surface enregistrée, et les compter
			// pour zéro ferait afficher de la place qui n'existe pas. Une planche
			// qui ne porte rien, elle, n'a rien d'inconnu : elle annonce 0 engagé
			// et sa surface entière restante.
			$posed = 0;
			$known = TRUE;

			foreach($cPlaceSeason as $ePlace) {

				if(($ePlace['area'] ?? 0) <= 0) {
					$known = FALSE;
					break;
				}

				$posed += (float)$ePlace['area'];

			}

			if($known and $eBed['area']) {
				$eBed['areaPosed'] = $posed;
				$eBed['areaRemaining'] = max(0, (float)$eBed['area'] - $posed);
			}

		}

	}

	/**
	 * Le haut et le bas d'un bloc en pourcentage de la hauteur, ou NULL quand la
	 * série ne produit pas de bloc visible.
	 */
	protected function getGardenBounds(Series $eSeries, int $season, int $startTs, int $stopTs): ?array {

		if($eSeries->empty()) {
			return NULL;
		}

		// Une série posée sur plusieurs planches est demandée pour chacune, et plusieurs fois par planche (voies,
		// fusion, groupes, bloc) : ses bornes ne dépendent que d'elle et de la fenêtre, et getSeriesBounds() les
		// recalcule chaque fois depuis un emplacement d'essai.
		$key = $eSeries['id'].'-'.$season.'-'.$startTs.'-'.$stopTs.'-'.$this->firstWeekShown.'-'.$this->lastWeekShown;

		if(array_key_exists($key, $this->gardenBounds) === FALSE) {
			$this->gardenBounds[$key] = $this->getSeriesBounds($eSeries, $season, $startTs, $stopTs, $this->firstWeekShown, $this->lastWeekShown);
		}

		return $this->gardenBounds[$key];

	}

	/**
	 * Les planches que l'utilisateur a détachées de leur groupe, par série.
	 * L'état vit dans le navigateur et voyage avec la requête : il ne survit
	 * pas au rechargement et rien n'est écrit en base.
	 */
	protected array $ungrouped = [];

	public function setUngrouped(array $ungrouped): static {

		$this->ungrouped = $ungrouped;

		return $this;

	}

	protected function isUngrouped(int $bedId, int $seriesId): bool {

		return in_array($bedId, $this->ungrouped[$seriesId] ?? [], TRUE);

	}

	/**
	 * Une surface libre ne se fusionne jamais avec ses voisines : elle se pose
	 * explicitement, par son propre bouton, et sa colonne a une largeur fixe
	 * qu'un bloc étiré ne saurait pas additionner.
	 */
	/**
	 * Ce qu'un bloc étiré porte réellement : la somme des longueurs assolées
	 * sur les planches qu'il couvre. L'étiquette de sélection décrit le bloc,
	 * pas la série, et un bloc fusionné n'a que la longueur de son ancrage.
	 */
	protected function putGardenMergeLength(\Collection $cBed): void {

		$beds = array_values($cBed->getIds());

		foreach($beds as $index => $bedId) {

			$lengths = [];

			$parts = [];

			foreach(($cBed[$bedId]['mergeSpan'] ?? []) as $seriesId => $span) {

				$total = 0;
				$list = [];

				for($next = $index; $next < min(count($beds), $index + $span); $next++) {

					$length = 0;

					foreach($cBed[$beds[$next]]['cPlace'] as $ePlace) {

						if($ePlace['series']->notEmpty() and $ePlace['series']['id'] === $seriesId) {
							$length += (int)($ePlace['length'] ?? 0);
						}

					}

					$total += $length;
					$list[] = [$beds[$next], $length, (int)($cBed[$beds[$next]]['length'] ?? 0)];

				}

				$lengths[$seriesId] = $total;
				$parts[$seriesId] = $list;

			}

			$cBed[$bedId]['mergeLength'] = $lengths;
			$cBed[$bedId]['mergeParts'] = $parts;

		}

	}

	protected function isFillBed(\map\Bed $eBed): bool {

		return ($eBed['plotFill'] or $eBed['zoneFill']);

	}

	protected function putGardenMerge(\Collection $cBed, int $season, int $startTs, int $stopTs): void {

		$beds = array_values($cBed->getIds());

		// Les séries dont le bloc est réellement rendu sur chaque planche : une
		// place existe aussi pour les saisons voisines, et une série sans dates
		// ne produit aucun bloc — les compter ferait fusionner du vide.
		$visible = [];

		foreach($beds as $bedId) {
			$visible[$bedId] = $this->getGardenVisibleSeries($cBed[$bedId], $season, $startTs, $stopTs);
		}

		$spans = [];
		$skip = [];

		foreach($beds as $index => $bedId) {

			if($this->isFillBed($cBed[$bedId]) or ($cBed[$bedId]['lanesDrawn'] ?? 0) > 1) {
				continue;
			}

			foreach($visible[$bedId] as $seriesId) {

				if(isset($skip[$bedId][$seriesId])) {
					continue;
				}

				$span = 1;

				// Une planche dissociée ne fusionne ni vers l'avant ni vers
				// l'arrière : elle reprend sa place dans le calcul des voies,
				// ce qui est précisément ce que « Dissocier » demande.
				for($next = $index + 1; $next < count($beds) and $this->isUngrouped($bedId, $seriesId) === FALSE; $next++) {

					if(in_array($seriesId, $visible[$beds[$next]], TRUE) === FALSE) {
						break;
					}

					if($this->isFillBed($cBed[$beds[$next]]) or ($cBed[$beds[$next]]['lanesDrawn'] ?? 0) > 1) {
						break;
					}

					if($this->isUngrouped($beds[$next], $seriesId)) {
						break;
					}

					$skip[$beds[$next]][$seriesId] = TRUE;
					$span++;

				}

				if($span > 1) {
					$spans[$bedId][$seriesId] = $span;
				}

			}

		}

		foreach($cBed as $eBed) {
			$eBed['mergeSpan'] = $spans[$eBed['id']] ?? [];
			$eBed['mergeSkip'] = $skip[$eBed['id']] ?? [];
		}

	}

	/**
	 * Le bloc ×n du Plan : des séries distinctes de même nom, aux mêmes semaines, sur des planches voisines, chacune
	 * seule à ses semaines sur sa planche, se lisent comme un seul bloc, comme une série posée sur plusieurs planches
	 * (putGardenMerge()). Le bloc de groupe est posé devant les blocs de ses séries, qui restent dans la page : hors
	 * Assoler, ils sont transparents sous lui et gardent le survol et le clic, si bien qu'un clic ouvre la fiche de la
	 * série de la planche cliquée ; en Assoler, le groupe disparaît et chaque série redevient un bloc qu'on glisse
	 * seul (placeGarden.css). Le papier n'en a pas.
	 *
	 * Pose sur chaque planche `groupHead` (par série, le groupe qui commence là : son identifiant, ses séries et
	 * leurs parts) et `groupMember` (par série, l'identifiant de son groupe).
	 */
	protected function putGardenGroups(\structure\Structure $eStructure, \Collection $cBed, int $season, int $startTs, int $stopTs): void {

		$beds = array_values($cBed->getIds());

		// L'écran qui assole une série n'en a pas : chaque série y garde son bloc. Le papier les a, comme la page.
		if($this->ePlaced->notEmpty()) {
			$beds = [];
		}

		// Seul un nom présent sur une planche voisine, hors série posée sur les deux, peut former un groupe : la clé
		// entière, plus chère, ne se calcule que pour lui.
		$names = [];

		foreach($beds as $bedId) {
			$eBed = $cBed[$bedId];

			$names[$bedId] = array_unique(array_map(fn($ePlace) => (
				$ePlace['series']->empty() or
				isset($eBed['mergeSpan'][$ePlace['series']['id']]) or
				isset($eBed['mergeSkip'][$ePlace['series']['id']])
			) ? NULL : $ePlace['series']['name'], $eBed['cPlace']->getArrayCopy()));
		}

		$keys = [];

		foreach($beds as $index => $bedId) {

			$neighbours = array_merge($names[$beds[$index - 1] ?? 0] ?? [], $names[$beds[$index + 1] ?? 0] ?? []);
			$shared = array_filter(array_intersect($names[$bedId], $neighbours), fn($name) => $name !== NULL);

			$keys[$bedId] = ($shared === []) ? [] : $this->getGardenGroupKeys($eStructure, $cBed[$bedId], $season, $startTs, $stopTs, $shared);

		}

		$heads = [];
		$members = [];

		foreach($beds as $index => $bedId) {

			foreach($keys[$bedId] as $key => [$seriesId, $length]) {

				if(isset($members[$bedId][$seriesId])) {
					continue;
				}

				$run = [[$bedId, $seriesId, $length]];

				for($next = $index + 1; $next < count($beds) and isset($keys[$beds[$next]][$key]); $next++) {
					$run[] = [$beds[$next], ...$keys[$beds[$next]][$key]];
				}

				if(count($run) < 2) {
					continue;
				}

				$id = $bedId.'-'.$seriesId;

				$heads[$bedId][$seriesId] = [
					'id' => $id,
					'members' => array_map(fn(array $member) => $member[1].'/'.$member[0], $run),
					'parts' => array_map(fn(array $member) => [$member[0], $member[2], (int)($cBed[$member[0]]['length'] ?? 0)], $run),
				];

				foreach($run as [$memberBed, $memberSeries]) {
					$members[$memberBed][$memberSeries] = $id;
				}

			}

		}

		foreach($cBed as $eBed) {
			$eBed['groupHead'] = $heads[$eBed['id']] ?? [];
			$eBed['groupMember'] = $members[$eBed['id']] ?? [];
		}

	}

	/**
	 * Les séries d'une planche qui peuvent entrer dans un groupe, indexées par ce qui doit être pareil d'une planche à
	 * l'autre pour qu'elles s'y lisent comme un seul bloc : nom, semaines, couleur, cadenas, récolte et ce que la
	 * recherche lit, pour qu'un filtre retienne ou écarte tout le groupe à la fois. Seules comptent les séries en
	 * planches de la saison affichée, hors surface libre et hors fusion d'une même série, que rien ne chevauche sur
	 * leur planche, et dont le nom figure dans $names.
	 *
	 * @return array<string, array{0: int, 1: int}> série et longueur posée, par clé
	 */
	protected function getGardenGroupKeys(\structure\Structure $eStructure, \map\Bed $eBed, int $season, int $startTs, int $stopTs, array $names): array {

		if($this->isFillBed($eBed) or ($eBed['lanesDrawn'] ?? 0) > 1) {
			return [];
		}

		$blocks = [];

		foreach($eBed['cPlace'] as $ePlace) {

			if($ePlace['series']->empty()) {
				continue;
			}

			$bounds = $this->getGardenBounds($ePlace['series'], $season, $startTs, $stopTs);

			if($bounds !== NULL) {
				$blocks[] = [$ePlace, $bounds];
			}

		}

		$keys = [];

		foreach($blocks as [$ePlace, $bounds]) {

			$eSeries = $ePlace['series'];

			if(
				in_array($eSeries['name'], $names, TRUE) === FALSE or
				$eSeries['season'] !== $season or
				$eSeries['use'] !== Series::BED or
				isset($eBed['mergeSpan'][$eSeries['id']]) or
				isset($eBed['mergeSkip'][$eSeries['id']]) or
				$this->isUngrouped($eBed['id'], $eSeries['id'])
			) {
				continue;
			}

			foreach($blocks as [$ePlaceOther, $other]) {

				if($ePlaceOther !== $ePlace and $other[0] < $bounds[1] and $bounds[0] < $other[1]) {
					continue 2;
				}

			}

			$cCultivation = $eSeries['cCultivation'] ?? new \Collection();

			$harvest = [];

			foreach($cCultivation as $eCultivation) {
				$harvest = array_merge($harvest, $eCultivation['harvestWeeksExpected'] ?? [], $eCultivation['harvestWeeks'] ?? []);
			}

			$harvest = array_unique($harvest);
			sort($harvest);

			$key = implode('|', [
				$eSeries['name'],
				round($bounds[0], 4),
				round($bounds[1], 4),
				self::getSoilPaint($eStructure, $cCultivation),
				(int)self::isLocked($eSeries, $season),
				$eSeries['cycle'],
				implode(',', $harvest),
				self::getSearchAttributes($eSeries, $cCultivation),
			]);

			$keys[$key] = [$eSeries['id'], (int)($ePlace['length'] ?? 0)];

		}

		return $keys;

	}

	/**
	 * Le second ton d'un bloc du Plan : chaque suite de semaines de récolte, en hauteur, aux mêmes parts que la Liste
	 * les pose en largeur (PlaceUi::getSoilHarvest()).
	 */
	protected static function getGardenHarvest(\Collection $cCultivation, int $minTs, int $maxTs): string {

		$h = '';

		foreach(self::getSoilHarvestShares($cCultivation, $minTs, $maxTs) as [$from, $size]) {

			$class = 'place-garden-block-harvest';
			$class .= ($from <= 0) ? ' place-garden-block-harvest-start' : '';
			$class .= (round($from + $size, 6) >= 100) ? ' place-garden-block-harvest-stop' : '';

			$h .= '<div class="'.$class.'" style="--from: '.round($from, 3).'%; --size: '.round($size, 3).'%"></div>';

		}

		return $h;

	}

	/**
	 * Les séries qui produisent un bloc visible sur cette planche, aux mêmes
	 * conditions que getGardenBlock().
	 */
	protected function getGardenVisibleSeries(\map\Bed $eBed, int $season, int $startTs, int $stopTs): array {

		$series = [];

		foreach($eBed['cPlace'] as $ePlace) {

			if($ePlace['series']->empty()) {
				continue;
			}

			if($this->getGardenBounds($ePlace['series'], $season, $startTs, $stopTs) !== NULL) {
				$series[] = $ePlace['series']['id'];
			}

		}

		return $series;

	}

	/**
	 * Cette planche porte-t-elle un bloc d'intervention hors série ? La question est
	 * posée à part et ne rejoint pas getGardenVisibleSeries() : un id de tâche et un
	 * id de série viennent de deux tables et peuvent être égaux. Mêlés dans la même
	 * liste, ils se confondaient dans mergeSpan/mergeSkip et dans isUngrouped(), qui
	 * ne connaissent que des séries.
	 */
	private function hasGardenTask(\map\Bed $eBed, int $startTs, int $stopTs): bool {

		foreach($eBed['cPlace'] as $ePlace) {

			if($ePlace['series']->notEmpty()) {
				continue;
			}

			// On interroge le rendu plutôt que de recopier sa règle, comme
			// hasGardenSeries() le fait déjà de getGardenNoDate() : la fenêtre affichée
			// et la semaine de l'intervention n'ont ainsi qu'un seul juge.
			if($this->getGardenTask($ePlace, $eBed, $startTs, $stopTs) !== '') {
				return TRUE;
			}

		}

		return FALSE;

	}

	/**
	 * Ce que la barre collante affichera quand cet emplacement sera à l'écran.
	 * Posé ici plutôt que relu du DOM : le JS n'a alors rien à deviner.
	 */
	/**
	 * Le cadenas d'une série d'une autre saison, posé devant son nom dans l'étiquette, à la taille et à l'encre du
	 * texte. Une série clôturée n'en porte pas, et son bloc aucune autre marque de clôture (décidé le 2026-11-28).
	 * L'une et l'autre restent verrouillées aux gestes, et la barre d'assolement dit pourquoi au clic sur le bloc en
	 * mode assoler, sur un écran étroit (place.js, paintLockedBar()).
	 */
	public static function getLockIcon(Series $eSeries, int $season): string {

		if(
			$eSeries['status'] === Series::CLOSED or
			self::isLocked($eSeries, $season) === FALSE
		) {
			return '';
		}

		return \Asset::icon('lock-fill', ['class' => 'place-lock']);

	}

	public static function getPlotPath(\map\Plot $ePlot, int $beds): string {

		return
			'data-path-plot="'.encode(\map\PlotUi::getName($ePlot)).'" '.
			'data-path-beds="'.$beds.'"';

	}

	/**
	 * La largeur des colonnes d'une parcelle. Elle dépend de **toutes** ses
	 * planches : un geste qui n'en change qu'une doit quand même la renvoyer, sinon
	 * la colonne élargie s'affiche à l'ancienne largeur.
	 */
	public static function getGardenColumnUnits(\Collection $cBed): int {

		$units = 0;

		foreach($cBed as $eBedColumn) {

			$units += max(1, $eBedColumn['lanesDrawn'] ?? 1);

		}

		return $units;

	}

	public static function getGardenColumns(\Collection $cBed): string {

		// Les pistes sont en « auto » et la largeur est portée par la colonne
		// elle-même. Une piste fixe ne rétrécit pas quand son contenu rétrécit :
		// une planche écartée par un filtre gardait ses 112 px de vide alors que
		// la règle de repli lui donne 0,875 rem.
		foreach($cBed as $eBedColumn) {
			$eBedColumn['columnWidth'] = self::getGardenColumnWidth($eBedColumn);
		}

		return 'var(--garden-gutter-width)'.str_repeat(' auto', $cBed->count());

	}

	/**
	 * La largeur d'une colonne : une largeur de planche par voie, une seule quand la
	 * planche ne porte rien. Une culture a ainsi partout la largeur d'une planche,
	 * sur une planche comme sur une surface libre. Un seul réglage, --garden-col-width.
	 */
	protected static function getGardenColumnWidth(\map\Bed $eBed): string {

		$lanes = max(1, $eBed['lanesDrawn'] ?? 1);

		return ($lanes === 1) ? 'var(--garden-col-width)' : 'calc('.$lanes.' * var(--garden-col-width))';

	}

	public static function getGardenGridId(\map\Plot $ePlot): string {
		return 'garden-grid-'.$ePlot['id'];
	}

	public static function getGardenPlotId(\map\Plot $ePlot): string {
		return 'garden-plot-'.$ePlot['id'];
	}

	public function getGardenBed(\structure\Structure $eStructure, \map\Bed $eBed, int $season, int $startTs, int $stopTs): string {

		$form = new \util\FormUi();

		$isUpdating = $this->ePlaced->notEmpty();

		if($isUpdating) {
			$ePlaceUpdate = $this->ePlaced['cPlace'][$eBed['id']] ?? new Place();
		} else {
			$ePlaceUpdate = new Place();
		}

		$attributes = new \map\BedUi()->getBedTest($eBed);

		$isBedWidth = (
			$isUpdating and
			$this->ePlaced instanceof Series and
			$this->ePlaced['use'] === Series::BED
		);

		$isFill = ($eBed['plotFill'] or $eBed['zoneFill']);

		$widthDiffers = (
			$isBedWidth and
			$isFill === FALSE and
			$this->ePlaced['bedWidth'] !== NULL and
			$this->ePlaced['bedWidth'] !== $eBed['width']
		);

		$lanesDrawn = $eBed['lanesDrawn'] ?? 0;

		$h = '<div id="'.\map\BedUi::getBedLineId($eBed).'" class="garden-col '.(($eBed['plotFill'] or $eBed['zoneFill']) ? 'garden-col-fill' : '').' '.(($eBed['lanesScroll'] ?? FALSE) ? 'garden-col-scroll' : '').'" style="--col-width: '.($eBed['columnWidth'] ?? 'var(--garden-col-width)').'" '.($lanesDrawn > 1 ? 'data-lanes="'.$lanesDrawn.'" ' : '').$attributes.'>';

			$h .= '<div class="garden-col-head">';

				$h .= '<div class="garden-col-name">';

					if($isFill) {
						$h .= '<b class="garden-col-fill-name">'.s("Surface libre").'</b>';
					} else {
						// Le chevron est un pseudo-élément de la feuille : 272 icônes svg
						// identiques pesaient 41 Ko et 544 nœuds sur le plan de la ferme 7.
						$h .= '<a class="place-bed-panel" data-bed="'.$eBed['id'].'" data-season="'.$season.'" data-structure="'.$eStructure['id'].'"><b>'.encode($eBed['name']).'</b></a>';
					}

				$h .= '</div>';

				$h .= '<div class="garden-col-width '.($widthDiffers ? 'garden-col-width-alert' : '').'">';
					if($isFill) {
						$h .= $this->getGardenFillHead($eBed);
					} else {
						if($widthDiffers) {
							$h .= \Asset::icon('exclamation-circle').' ';
						}
						$h .= s("{value} cm", $eBed['width']);
					}
				$h .= '</div>';

			$h .= '</div>';

			$h .= '<div class="garden-col-body">';

				if($isFill) {
					$h .= $this->getGardenFillBody($eBed);
				}

				foreach($eBed['cPlace'] as $ePlace) {

					// Une intervention hors série n'a pas de série à indexer : ni voie, ni
					// fusion, ni « Sans dates ». Elle rend son bloc sur sa seule planche,
					// exactement comme getTaskTimeline() le fait à l'horizontale. La sortir
					// de la boucle par un continue était le seul motif pour lequel
					// getGardenBlock() n'était jamais atteint pour elle.
					if($ePlace['series']->empty()) {
						$h .= $this->getGardenBlock($eStructure, $eBed, $season, $ePlace, $startTs, $stopTs);
						continue;
					}

					// La suite d'un groupe fusionné : le bloc est porté par sa première planche
					if(isset($eBed['mergeSkip'][$ePlace['series']['id']])) {
						continue;
					}

					$span = $eBed['mergeSpan'][$ePlace['series']['id']] ?? 1;

					$group = $eBed['groupHead'][$ePlace['series']['id']] ?? NULL;

					if($group !== NULL) {
						$h .= $this->getGardenBlock($eStructure, $eBed, $season, $ePlace, $startTs, $stopTs, count($group['members']), $group);
					}

					$h .= $this->getGardenBlock($eStructure, $eBed, $season, $ePlace, $startTs, $stopTs, $span);

				}

				$h .= $this->getGardenNoDate($eBed, $season, $startTs, $stopTs);

				$h .= $this->getGardenGhost($eBed, $season, $startTs, $stopTs);
				$h .= $this->getGardenPose($eBed, $season, $startTs, $stopTs);

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	// Le pendant vertical de PlaceUi::getTaskTimeline() : le jardin dessine le temps
	// de haut en bas, l'intervention y occupe donc la bande de sa semaine.
	protected function getGardenTask(Place $ePlace, \map\Bed $eBed, int $startTs, int $stopTs): string {

		$eTask = $ePlace['task'] ?? new Task();

		if($eTask->empty()) {
			return '';
		}

		// Même refus que getTaskTimeline() : une place existe aussi pour les saisons
		// voisines, et une semaine hors de la fenêtre affichée n'a pas de bande où se
		// poser. Sans ce contrôle, getTaskBounds() retombe sur [0, 100] et l'intervention
		// couvre la colonne entière — mesuré : 16 blocs pleine hauteur sur la structure 7,
		// tous des interventions de 2025 vues depuis le plan 2026.
		$week = $eTask['doneWeek'] ?? $eTask['plannedWeek'] ?? NULL;

		if(
			$week === NULL or
			strtotime(week_date_ends($week)) <= $startTs or
			strtotime(week_date_starts($week)) >= $stopTs
		) {
			return '';
		}

		$bounds = $this->getTaskBounds($eTask, $startTs, $stopTs);

		if($bounds === NULL) {
			return '';
		}

		[$top, $bottom] = $bounds;

		// Le papier n'a pas de nom à loger dans le bloc : le repère garde la hauteur de sa semaine, sans quoi des semaines
		// voisines se fondent en un seul repère
		$height = $this->printing ? ($bottom - $top) : max($bottom - $top, self::BLOCK_HEIGHT_MIN);
		$top = min($top, 100 - $height);

		$name = $eTask['action']->notEmpty() ? $eTask['action']['name'] : s("Intervention");

		$isCurrent = PlaceUi::isPlaceOf($ePlace, $this->ePlaced);

		$h = '<div class="place-garden-block place-garden-block-task'.($isCurrent ? ' place-current' : '').'" style="--from: '.$top.'%; --size: '.$height.'%;" data-task="'.$eTask['id'].'" data-url="'.\planning\TaskDetailUi::url($eTask).'" data-span="1" data-bed="'.$eBed['id'].'">';
			// Sur le papier, le repère reste sans nom (décidé le 2026-12-05)
			if($this->printing === FALSE) {
				// Le texte dans son élément, au corps du bloc : le nom garde un corps réduit pour sa marque de coupure
				$h .= '<span class="place-garden-block-name"><span>'.encode($name).'</span></span>';
			}
		$h .= '</div>';

		return $h;

	}

	protected function getGardenBlock(\structure\Structure $eStructure, \map\Bed $eBed, int $season, Place $ePlace, int $startTs, int $stopTs, int $span = 1, ?array $group = NULL): string {

		$this->positionPlace($ePlace, $season, $this->firstWeekShown, $this->lastWeekShown);

		if(
			$ePlace['positionStart'] === NULL or
			$ePlace['positionStop'] === NULL
		) {
			return '';
		}

		if($ePlace['series']->empty()) {
			return $this->getGardenTask($ePlace, $eBed, $startTs, $stopTs);
		}

		$eSeries = $ePlace['series'];
		$cCultivation = $eSeries['cCultivation'] ?? new \Collection();

		$minWeek = NULL;
		$maxWeek = NULL;
		$minTs = $this->positionToWeek($eSeries, $ePlace['positionStart'], $season, 0, $minWeek);
		$maxTs = $this->positionToWeek($eSeries, $ePlace['positionStop'], $season, 6, $maxWeek);

		$top = max(0.0, ($minTs - $startTs) / ($stopTs - $startTs) * 100);
		$bottom = min(100.0, ($maxTs - $startTs) / ($stopTs - $startTs) * 100);

		if($bottom <= $top) {
			return '';
		}

		$height = max($bottom - $top, self::BLOCK_HEIGHT_MIN);
		$top = min($top, 100 - $height);

		$style = '--from: '.$top.'%; --size: '.$height.'%;';

		// Deux séries qui se chevauchent s'empilent par date de mise en place :
		// la plus récente passe devant, sinon elle disparaît sous la précédente.
		$style .= 'z-index: '.self::getGardenDepth($ePlace, $season).';';

		// Sur une surface libre, et sur une planche quand le membre dissocie les séries,
		// deux séries simultanées se rangent côte à côte, chacune sa voie de la largeur
		// d'une planche (putGardenLanes()).
		$lane = $eBed['lane'][$eSeries['id']] ?? 0;
		$lanesDrawn = $eBed['lanesDrawn'] ?? 0;

		// La géométrie de voie et de fusion est la même formule pour tous les blocs :
		// elle vit dans la feuille (.place-garden-block-lane, -merged) et le bloc ne
		// porte que son nombre. En style, elle pesait 170 caractères par bloc fusionné
		// sur un plan de 722 Ko. Une série ne fusionne que sur des planches à une voie.
		//
		// Un groupe de N planches fait exactement N fois la largeur de colonne, en
		// largeurs de colonne et non en pourcentage : le pourcentage se calcule sur le
		// corps de la colonne, un pixel plus étroit que sa piste, et les jauges des
		// parts, elles posées en largeurs de colonne, sortaient du bloc de trois
		// pixels au bout d'un groupe de trois.
		$laneClass = '';

		if($lanesDrawn > 1) {
			$laneClass = ' place-garden-block-lane';
			$style .= '--lane: '.$lane.';';
		} else if($span > 1) {
			$style .= '--span: '.$span.';';
		}

		$period = $this->getGardenPeriod($minTs, $maxTs);

		// Le bloc de groupe ne prend pas la classe de saison, que les gestes et le survol écoutent.
		$class = 'place-garden-block '.(($group !== NULL) ? '' : (($season === $eSeries['season']) ? 'place-garden-block-season' : 'place-garden-block-not-season')).$laneClass;

		$isPerennial = ($eSeries['cycle'] === Series::PERENNIAL);

		if($isPerennial) {
			$class .= ' place-garden-block-perennial';
		}

		$color = self::getSoilPaint($eStructure, $cCultivation);

		$this->addSoilPreview($cCultivation);

		// La couleur d'espèce ou de famille vient de la donnée. Une pérenne la
		// porte aussi : son hachurage est translucide et la laisse voir, sans
		// quoi toutes les pérennes du plan se ressemblent. Le bloc en prend la
		// part --soil-tint et sa récolte la part --soil-harvest (placeGarden.css),
		// comme la Liste sur le papier ; à l'écran, le Plan les éclaircit.
		$style .= '--soil-paint: '.$color.';';

		// L'encre du bloc, choisie sur la luminance de son fond : le chiffre de la
		// jauge s'écrit dessus quand la pastille est transparente, et le blanc
		// disparaissait sur les espèces claires.
		$style .= '--block-ink: '.SeriesUi::getSelectorInk($color).';';

		// À l'écran, la récolte d'une couleur sombre ne laisse pas au nom son contraste de 4,5 : elle s'éclaircit
		if($this->printing === FALSE) {

			$harvest = SeriesUi::getReadableHarvest($color, self::SOIL_HARVEST);

			if($harvest !== self::SOIL_HARVEST) {
				$style .= '--soil-harvest: '.$harvest.'%;';
			}

		}

		if($span > 1) {
			$class .= ' place-garden-block-merged';
		}

		if($group !== NULL) {
			$class .= ' place-garden-block-group';
		} else if(isset($eBed['groupMember'][$eSeries['id']])) {
			$class .= ' place-garden-block-grouped';
		}

		// La règle vit dans PlaceUi : elle était en deux exemplaires, et son motif dans un
		// seul, si bien que la chronologie annonçait « Série clôturée » sur une série
		// d'une autre saison — 203 blocs verrouillés sans motif, dont 25 séries ouvertes.
		$isLocked = self::isLocked($eSeries, $season);

		if($isLocked) {
			$class .= ' place-locked';
		}


		if(
			$this->ePlaced->notEmpty() and
			$eSeries->is($this->ePlaced)
		) {
			$class .= ' place-current';
		}

		// Le bloc de groupe ne porte ni série ni attributs de recherche : aucun geste, compteur ni filtre ne le
		// compte, ce sont les blocs de ses séries qui répondent (putGardenGroups()). Il nomme en data-head la série
		// dont il prend la couleur, que le changement de couleur repeint (SeriesSoilMenu.repaint()).
		if($group !== NULL) {
			$h = '<div class="'.$class.'" style="'.$style.'" data-span="'.$span.'" data-group="'.$group['id'].'" data-head="'.$eSeries['id'].'">';
		} else {
			$h = '<div class="'.$class.'" style="'.$style.'" data-series="'.$eSeries['id'].'" data-span="'.$span.'" data-bed="'.$eBed['id'].'" data-length="'.($ePlace['length'] ?? '').'"'.(($span > 1) ? ' data-block-length="'.($eBed['mergeLength'][$eSeries['id']] ?? 0).'"' : '').' data-bed-length="'.($eBed['length'] ?? 0).'" '.($isLocked ? 'data-locked="1" data-locked-status="'.$eSeries['status'].'"' : '').(isset($eBed['groupMember'][$eSeries['id']]) ? 'data-group="'.$eBed['groupMember'][$eSeries['id']].'" ' : '').PlaceUi::getSearchAttributes($eSeries, $cCultivation).'>';
		}

			// La récolte et les semaines des interventions se posent sur ce que le bloc montre, rogné à la fenêtre et porté à
			// sa hauteur minimale.
			$shownStartTs = (int)($startTs + $top / 100 * ($stopTs - $startTs));
			$shownStopTs = (int)($startTs + ($top + $height) / 100 * ($stopTs - $startTs));

			// Les traits des semaines des interventions disent la récolte à la place de la bande plus foncée
			if($eStructure->getView('viewSoilTaskWeeks')) {
				$h .= self::getSoilActionsBars(self::getSoilActions($eStructure, $eSeries, $cCultivation, $minWeek, $maxWeek), $shownStartTs, $shownStopTs);
			} else {
				$h .= self::getGardenHarvest($cCultivation, $shownStartTs, $shownStopTs);
			}

			// Le nom seul, sans vignette d'espèce : la couleur et la légende la disent. La tête est la course de
			// l'étiquette, qui colle au bord de la partie visible du jardin sans passer sur la jauge (placeGarden.css,
			// « L'étiquette collée »).
			$h .= '<div class="place-garden-block-head">';
				$h .= '<div class="place-garden-block-label">';

					// Un bloc de plusieurs planches dit combien il en couvre.
					$more = ($span > 1) ? '<span class="place-garden-block-more">'.s("×{value}", $span).'</span>' : '';

					// Le texte dans son élément, au corps du bloc : le nom garde un corps réduit pour sa marque de coupure
					$h .= '<b class="place-garden-block-name"><span>'.self::getLockIcon($eSeries, $season).encode($eSeries['name']).'</span>'.$more.'</b>';

				$h .= '</div>';
			$h .= '</div>';

			// La part de planche occupée se lit sur le bloc : une jauge en pied, et
			// le chiffre au-dessus dès qu'il diffère de la longueur de la planche.
			// Un bloc fusionné n'a rien à en dire : la longueur qu'il porte est
			// celle d'une seule de ses planches, pas de l'ensemble.
			$h .= self::getBlockFill($eSeries, $ePlace, $eBed, $span, $group['parts'] ?? NULL);

		$h .= '</div>';

		return $h;

	}

	/**
	 * Ce que la série occupe sur la planche, quand elle n'y tient pas toute la
	 * place, en chiffre au pied du bloc.
	 */
	public static function getBlockFill(Series $eSeries, Place $ePlace, \map\Bed $eBed, int $span, ?array $parts = NULL): string {

		// Sur une surface libre, plusieurs séries se partagent la même surface :
		// un rapport à la surface totale ne voudrait rien dire. On y montre donc
		// ce qui est assolé, seul, et en tout temps. Le test porte sur la planche
		// et non sur l'usage de la série : une série « sur planches » posée sur une
		// surface libre y occupe une surface, pas une longueur, et n'affichait donc
		// rien du tout.
		if($eSeries['use'] !== Series::BED or $eBed['plotFill'] or $eBed['zoneFill']) {

			$length = $ePlace['length'] ?? NULL;
			$area = $ePlace['area'] ?? NULL;

			// Une série qui s'assole en planches dit son linéaire, les autres leur
			// surface. Le linéaire d'abord : c'est dans cette unité que la série est
			// pensée, la surface n'est là que faute de mieux.
			$value = ($eSeries['use'] === Series::BED and $length > 0) ?
				s("{value}\u{00A0}mL", $length) :
				(($area > 0) ? s("{value} m²", $area) : NULL);

			if($value === NULL) {
				return '';
			}

			$h = '<span class="place-fill place-fill-area" data-bed="'.$eBed['id'].'">';
				$h .= '<b>'.$value.'</b>';
			$h .= '</span>';

			return $h;

		}

		// Un bloc étiré ne dit pas une moyenne : chaque planche qu'il couvre
		// annonce ce qui y est assolé, sur sa part de la largeur, séparée des
		// voisines par un pointillé rendu ici et non plus à la sélection.
		// Un bloc de groupe passe ses parts : une par série, chacune sur sa planche.
		$parts ??= $eBed['mergeParts'][$eSeries['id']] ?? [];

		if($span > 1 and $parts !== []) {

			// Les parts se posent en largeurs de colonne, pas en pourcentage du
			// bloc : pendant un redimensionnement le bloc s'étire, et une part
			// exprimée en pourcentage glisserait hors de sa planche. La formule est
			// dans la feuille, la part ne porte que son rang.
			$h = '';

			foreach($parts as $index => [$partBedId, $partLength, $partTotal]) {

				$h .= '<i class="place-bed-part" style="--part: '.$index.'"></i>';

				$bar = self::getFillBar($partBedId, $partLength, $partTotal, 'place-fill-part');

				if($bar !== '') {
					$h .= str_replace('<span class="place-fill', '<span style="--part: '.$index.'" class="place-fill', $bar);
				}

			}

			return $h;

		}

		return self::getBlockFillBar($eSeries, $ePlace, $eBed);

	}

	/**
	 * La jauge, chiffre compris. Une barre et un jeton côte à côte disaient deux
	 * fois la même chose : le chiffre est écrit dans la barre, qui garde en tout
	 * temps la taille qu'elle n'avait qu'au survol. Rendue même à 100 % — il n'y a
	 * alors rien à montrer, mais toujours de quoi réduire.
	 */
	protected static function getBlockFillBar(Series $eSeries, Place $ePlace, \map\Bed $eBed): string {

		if($eSeries['use'] !== Series::BED) {
			return '';
		}

		return self::getFillBar($eBed['id'], $ePlace['length'] ?? NULL, $eBed['length'] ?? NULL);

	}

	/**
	 * La barre elle-même. Une planche assolée en entier n'a rien à annoncer :
	 * sa jauge ne sert plus qu'à réduire, elle n'apparaît donc qu'à la
	 * sélection. Partiellement assolée, elle montre en tout temps ce qu'il y
	 * reste.
	 */
	protected static function getFillBar(int $bedId, ?int $length, ?int $total, string $extra = ''): string {

		if(
			$length === NULL or
			$total === NULL or
			$total <= 0
		) {
			return '';
		}

		$isFull = ($length >= $total);

		$h = '<span class="place-fill '.$extra.' '.($isFull ? 'place-fill-full' : '').'" data-bed="'.$bedId.'" data-length="'.$length.'">';
			$h .= '<b class="place-fill-value">'.s("{value} / {total} mL", ['value' => $length, 'total' => $total]).'</b>';
		$h .= '</span>';

		return $h;

	}

	/**
	 * La profondeur d'un bloc : les séries de la saison passent devant celles des
	 * saisons voisines, et entre elles la plus tardive passe devant.
	 */
	protected static function getGardenDepth(Place $ePlace, int $season): int {

		$start = $ePlace['positionStart'] ?? 0;

		if($ePlace['series']['season'] !== $season) {
			return 1;
		}

		return 10 + max(0, min(200, (int)$start + 60));

	}

	protected function getGardenPeriod(int $minTs, int $maxTs): string {

		$start = self::getGardenMonthName((int)date('n', $minTs));
		$stop = self::getGardenMonthName((int)date('n', $maxTs));

		if($start === $stop) {
			return $start;
		}

		return $start.' → '.$stop;

	}

	public function getGardenMonths(int $startTs, int $stopTs, int $season): array {

		$months = [];

		$time = $startTs;

		while($time < $stopTs) {

			$next = strtotime(date('Y-m-01', $time).' first day of next month');

			$months[] = [
				'label' => self::getGardenMonthName((int)date('n', $time)),
				'top' => ($time - $startTs) / ($stopTs - $startTs) * 100,
				'height' => (min($next, $stopTs) - $time) / ($stopTs - $startTs) * 100,
				'first' => (date('n', $time) === '1'),
				'past' => ((int)date('Y', $time) < $season),
				'year' => (int)date('Y', $time),
			];

			$time = $next;

		}

		return $months;

	}

	protected static function getGardenMonthName(int $month): string {

		return match($month) {
			1 => s("janv."),
			2 => s("févr."),
			3 => s("mars"),
			4 => s("avr."),
			5 => s("mai"),
			6 => s("juin"),
			7 => s("juil."),
			8 => s("août"),
			9 => s("sept."),
			10 => s("oct."),
			11 => s("nov."),
			12 => s("déc."),
		};

	}

}
?>
