<?php
namespace series;

class SeriesUi {

	public function __construct() {

		\Asset::css('series', 'series.css');
		\Asset::js('series', 'series.js');

		\Asset::css('series', 'seriesMarks.css');
		\Asset::js('series', 'seriesMarks.js');

	}

	public static function name(Series $eSeries): string {

		$eSeries->expects(['id', 'name', 'mode']);

		return self::getNameWithIcon(encode($eSeries['name']), self::getModeIcon($eSeries, ['style' => 'margin-left: 0.5rem']));

	}

	/**
	 * Un nom déjà échappé suivi de son icône, sur la ligne du dernier mot : le navigateur peut couper entre un texte et
	 * une icône, et un gluon de mot (U+2060) n'y fait rien.
	 */
	public static function getNameWithIcon(string $name, string $icon): string {

		if($icon === '') {
			return $name;
		}

		$position = strrpos($name, ' ');
		$last = ($position === FALSE) ? 0 : $position + 1;

		return substr($name, 0, $last).'<span style="white-space: nowrap">'.substr($name, $last).$icon.'</span>';

	}

	/**
	 * L'icône de la serre ou du mélange, que le nom porte, et la ligne qui le remplace quand le plan de culture le cache
	 * (`CultivationUi::displayByArea()`). Rien pour une série en plein champ.
	 */
	public static function getModeIcon(Series $eSeries, array $attributes = []): string {

		$eSeries->expects(['mode']);

		return match($eSeries['mode']) {
			Series::GREENHOUSE => \Asset::icon('greenhouse', $attributes),
			Series::MIX => \Asset::icon('mix', $attributes),
			Series::OPEN_FIELD => ''
		};

	}

	public static function link(Series $eSeries, bool $newTab = FALSE): string {

		$eSeries->expects(['id', 'name']);

		return '<a href="'.self::url($eSeries).'" '.($newTab ? 'target="_blank"' : '').'>'.self::name($eSeries).'</a>';

	}

	public static function url(Series $eSeries): string {

		$eSeries->expects(['id', 'structure']);

		return \structure\StructureUi::urlStructure($eSeries['structure']).'/serie/'.$eSeries['id'];

	}

	// `add` ouvre l'écran sur la recherche d'une espèce, comme « Ajouter une production » cliqué ;
	// `eCultivation` le fait défiler jusqu'à cette production, et `forecast` jusqu'à ses prix de vente, dépliés
	public static function urlUpdate(Series $eSeries, bool $add = FALSE, Cultivation $eCultivation = new Cultivation(), bool $forecast = FALSE): string {

		$eSeries->expects(['id', 'structure']);

		return '/series/series:update?structure='.$eSeries['structure']['id'].'&id='.$eSeries['id'].($add ? '&add=1' : '').($eCultivation->empty() ? '' : '&cultivation='.$eCultivation['id'].($forecast ? '&forecast=1' : ''));

	}

	public static function getPanelHeader(Series $eSeries): string {

		$eSeries->expects(['name', 'season']);

		$h = '<div>';
			$h .= '<div class="badge badge-info" style="margin-right: 0.5rem">'.s("Saison {value}", $eSeries['season']).'</div>';
			$h .= s("Série {name}", ['name' => self::link($eSeries)]);
		$h .= '</div>';

		return $h;

	}

	public static function getOutcomeIcon(string $outcome): string {

		[$icon, $color] = match($outcome) {
			Series::SUCCESS => ['emoji-smile-fill', 'color-success'],
			Series::MIXED => ['emoji-neutral-fill', 'color-warning'],
			Series::FAILURE => ['emoji-frown-fill', 'color-danger'],
			Series::CANCELED => ['slash-circle', 'color-muted'],
		};

		return \Asset::icon($icon, ['class' => $color]);

	}

	public function getHeader(Series $eSeries): string {

		Series::setQuickAttribute('structure', $eSeries['structure']['id']);

		return \main\DesignUi::getPageHeader(
			$eSeries->quick('name', SeriesUi::name($eSeries)),
			state: self::getState($eSeries),
			back: \structure\StructureUi::urlCultivationSeries($eSeries['structure'])
		);

	}

	/**
	 * La marque d'une série clôturée, à côté de son titre, qui porte aussi le dénouement : le cadenas quand il manque,
	 * l'icône du dénouement sinon. Une série ouverte n'en porte aucune.
	 */
	public static function getState(Series $eSeries): string {

		if($eSeries['status'] !== Series::CLOSED) {
			return '';
		}

		if($eSeries['outcome'] === NULL) {
			return '<span class="badge badge-neutral">'.\Asset::icon('lock-fill').' '.s("Clôturée").'</span>';
		}

		return '<span class="badge badge-neutral">'.self::getOutcomeIcon($eSeries['outcome']).' '.s("Clôturée, {value}", ['value' => mb_strtolower(self::p('outcome')->values[$eSeries['outcome']])]).'</span>';

	}

	/**
	 * Les informations de la série, sous sa tête, en rangées comme la fiche d'un client (`CustomerUi::getOne()`).
	 * Son état se dit à côté du titre (`getState()`). Une pérenne mène à ses autres années par la rangée « Année ».
	 *
	 * Ses gestes se posent à côté d'elle comme ceux du client : la colonne de côté n'enveloppe que la fiche, et non les
	 * productions, dont l'assolement défilerait de côté dans la colonne principale. Sous 992 px, les disques passent sous
	 * la fiche et se suivent sur une ligne tant que la place le permet.
	 */
	public function getRecord(Series $eSeries): string {

		$h = '';

		$h .= \main\DesignUi::getRecordItem(self::p('season')->label, (string)$eSeries['season']);

		if($eSeries['cycle'] === Series::PERENNIAL) {
			$start = $eSeries['season'] - $eSeries['perennialSeason'] + 1;
			if($eSeries['perennialLifetime'] !== NULL) {
				$cycle = p("Pérenne, en place depuis la saison {start} pour {value} an", "Pérenne, en place depuis la saison {start} pour {value} ans", $eSeries['perennialLifetime'], ['start' => $start]);
			} else {
				$cycle = s("Pérenne, en place depuis la saison {start}", ['start' => $start]);
			}
		} else {
			$cycle = s("Annuelle");
		}

		$h .= \main\DesignUi::getRecordItem(self::p('cycle')->label, $cycle);

		if($eSeries['cycle'] === Series::PERENNIAL) {
			$h .= \main\DesignUi::getRecordItem(s("Année"), new CultivationUi()->getPerennialSeasons($eSeries, $eSeries['cSeriesPerennial']));
		}

		if($eSeries['sequence']->notEmpty()) {
			$h .= \main\DesignUi::getRecordItem(self::p('sequence')->label, \sequence\SequenceUi::link($eSeries['sequence']));
		}

		$record = \main\DesignUi::getRecord('<ul class="util-record-list">'.$h.'</ul>'.$this->getRecordFoot($eSeries));
		$actions = $this->getActions($eSeries);

		// Sans geste, la fiche prend toute la largeur : la colonne de côté resterait vide.
		if($actions === '') {
			return '<div class="mb-2">'.$record.'</div>';
		}

		return \main\DesignUi::getLayoutAside($record, $actions, 'md', attributes: ['class' => 'mb-2']);

	}

	/**
	 * Le commentaire de la série, au pied de la fiche : à droite des rangées à partir de 992 px, dessous sinon. Écrit, il
	 * s'y lit sous son intitulé et le lien qui le modifie ; sinon le pied porte le lien d'en écrire un, à qui écrit la
	 * série ouverte, école comprise. Des liens nus et non des boutons : le pied reste une valeur de la fiche.
	 */
	protected function getRecordFoot(Series $eSeries): string {

		$url = '/series/series:updateComment?structure='.$eSeries['structure']['id'].'&id='.$eSeries['id'];

		if($eSeries['comment'] === NULL) {

			if($eSeries['status'] !== Series::OPEN or $eSeries->canWrite() === FALSE) {
				return '';
			}

			return '<div class="util-record-foot"><div><a href="'.$url.'">'.\main\DesignUi::getActionLabel('plus-circle', s("Ajouter un commentaire")).'</a></div></div>';

		}

		$h = '<div class="util-record-foot">';
			$h .= \main\DesignUi::getActionBar(
				'<span class="util-record-label">'.s("Commentaire").'</span>',
				$eSeries->canWrite() ? '<a href="'.$url.'">'.\main\DesignUi::getActionLabel('pencil', s("Modifier")).'</a>' : ''
			);
			// Enveloppé, le texte reste le dernier enfant du pied, qui lui donne toute sa largeur : value() le fait suivre d'un script
			$h .= '<div>'.new \editor\EditorUi()->value($eSeries['comment']).'</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Les gestes de la série en disques, à côté de sa fiche, comme ceux d'un client (`\selling\CustomerUi::getActions()`) :
	 * ce qui change la série, puis ce qui en part, puis « Plus d'actions », qui ouvre la liste des gestes rares
	 * (`getMoreActions()`).
	 */
	protected function getActions(Series $eSeries): string {

		$structure = $eSeries['structure']['id'];

		$h = '';

		// Modifier la série et ses productions s'ouvre à la planification (Series::assertPlan()), le reste à qui gère la série
		if($eSeries->assertPlan()) {
			$h .= \main\DesignUi::getDiscLink(s("Modifier la série"), 'pencil', ['href' => SeriesUi::urlUpdate($eSeries)]);
		}

		if($eSeries->canWrite()) {

			if($eSeries->acceptOpen()) {
				$h .= \main\DesignUi::getDiscLink(s("Réouvrir la série"), 'unlock', ['data-ajax' => '/series/series:doUpdateStatus', 'post-structure' => $structure, 'post-id' => $eSeries['id'], 'post-status' => Series::OPEN]);
			}
			if($eSeries->acceptClose()) {
				$h .= \main\DesignUi::getDiscLink(s("Clôturer la série"), 'lock', ['href' => '/series/series:closeCollection?structure='.$structure.'&ids[]='.$eSeries['id']]);
			}
			if($eSeries->acceptDuplicate()) {
				$h .= \main\DesignUi::getDiscLink(s("Dupliquer la série"), 'copy', ['href' => '/series/series:duplicate?structure='.$structure.'&ids[]='.$eSeries['id']]);
			}

		}

		$h .= $this->getMoreActions($eSeries);

		if($h === '') {
			return '';
		}

		return '<div class="util-record-actions util-discs">'.$h.'</div>';

	}

	/**
	 * « Plus d'actions » : l'ajout d'une production, tant qu'aucune n'attend son implantation
	 * (Series::acceptAddCultivation()), et l'itinéraire technique, puis après un trait la suppression.
	 */
	protected function getMoreActions(Series $eSeries): string {

		$structure = $eSeries['structure']['id'];

		$items = '';

		if($eSeries->assertPlan() and $eSeries->acceptAddCultivation()) {
			$items .= '<a href="'.SeriesUi::urlUpdate($eSeries, add: TRUE).'" class="dropdown-item">'.s("Ajouter une autre production").'</a>';
		}

		$danger = '';

		if($eSeries->canWrite()) {

			if($eSeries->acceptCreateSequence()) {
				$items .= '<a href="/series/series:createSequence?structure='.$structure.'&id='.$eSeries['id'].'" class="dropdown-item">'.s("Créer un itinéraire technique").'</a>';
			}

			$danger = '<a data-ajax="/series/series:doDelete" post-structure="'.$structure.'" post-id="'.$eSeries['id'].'" class="dropdown-item" data-confirm="'.encode(s("Souhaitez-vous réellement supprimer cette série de votre plan de culture ? Les interventions seront également supprimées dans le planning.")).'">'.s("Supprimer la série").'</a>';

		}

		return \main\DesignUi::getDiscMore($items, $danger);

	}

	/**
	 * La coque du bac : le contenu arrive en ajax au premier clic sur « Assoler
	 * mes séries ». Une carte par culture, c'est le plus gros du HTML de la page,
	 * et il ne s'ouvre pas toujours.
	 *
	 * `$gardenGroups` dit que des jardins jumeaux existent (`GardenChairsLib::getGroups()`), ce que la page d'assolement
	 * sait déjà : le bac le demande à son chargement, pour poser le menu de la rotation par jardin.
	 */
	public static function getSelectorShell(\structure\Structure $eStructure, int $season, bool $gardenGroups = FALSE): string {

		\Asset::js('series', 'seriesSelector.js');

		$h = '<div id="series-selector" class="hide" data-structure="'.$eStructure['id'].'" data-season="'.$season.'"'.($gardenGroups ? ' data-rotation="1"' : '').'></div>';

		// Sous 1100 px, le panneau passe en tiroir par-dessus le plan, sous ce voile (place.css) : le voile reste hors du
		// panneau, que la réponse du premier clic remplace en entier.
		$h .= '<div id="series-selector-scrim" class="util-sheet-scrim" onclick="SeriesPlace.closeDrawer()"></div>';

		return $h;

	}

	/**
	 * `$rotation` est l'adresse de la rotation par jardin, NULL sans jardins jumeaux ou sans le droit de la faire.
	 */
	public function getSelector(\structure\Structure $eStructure, \Collection $ccCultivation, ?string $rotation = NULL): string {

		$h = '<div id="series-selector">';

			$h .= '<div class="series-selector-head">';
				$h .= '<h3>'.$this->getSelectorFilter().'</h3>';
				$h .= '<a onclick="SeriesPlace.closeSelector()" class="series-selector-close btn btn-only-icon btn-lg">'.\Asset::icon('x-lg').'</a>';
				$h .= '<div class="series-selector-tools">'.\main\DesignUi::getGesturesBar($this->getSelectorSearch().$this->getSelectorSort().$this->getSelectorMenu($rotation)).'</div>';
			$h .= '</div>';

			$h .= $this->getSelectorSeries($eStructure, $ccCultivation);

		$h .= '</div>';

		return $h;

	}

	/**
	 * La loupe, en tête de la ligne de gestes, s'ouvre en champ sur la même ligne et filtre les cartes à la frappe, par
	 * le nom de la série et par son espèce (`SeriesSelector.search()`). Vide, le champ se replie en loupe quand on le
	 * quitte (décidé le 2026-12-05).
	 */
	protected function getSelectorSearch(): string {

		$h = \main\DesignUi::getChip('a', \Asset::icon('search'), states: ['link'], class: 'series-selector-search-open', attributes: ['onclick' => 'SeriesSelector.openSearch()']);
		$h .= '<div id="series-selector-search" class="util-gestures-bar-search hide">';
			// Ni repliée, qui viderait la recherche dès qu'on touche une carte, ni en plein écran, qui couvrirait le tiroir
			$h .= \main\OmniboxUi::get(
				placeholder: s("Chercher une série"),
				class: 'util-omnibox-lg',
				fullscreen: FALSE,
				restart: TRUE
			);
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le tri des cartes, par espèce ou par implantation, dans la ligne de gestes. Le jeton porte l'icône du tri suivie du
	 * critère retenu, que le client marque dans la liste et écrit dans le jeton (`SeriesSelector.restoreSort()`).
	 */
	protected function getSelectorSort(): string {

		$sorts = [
			\structure\Member::PLANT => [s("par espèce"), s("Espèce")],
			\structure\Member::START => [s("par implantation"), s("Implantation")],
		];

		$options = [];

		foreach($sorts as $sort => [$label, $chip]) {
			$options[] = [NULL, $label, $sort === \structure\Member::PLANT, NULL, ['onclick' => 'SeriesSelector.sort(\''.$sort.'\')', 'data-sort' => $sort, 'data-label' => $chip]];
		}

		return \main\DesignUi::getChipDropdown(\Asset::icon('sort-down').' <span class="util-text-ellipsis">'.$sorts[\structure\Member::PLANT][1].'</span>', $options, state: 'is-shrink', attributes: ['id' => 'series-selector-sort']);

	}

	/**
	 * Le menu du panneau, au bout de la ligne de gestes, qui porte la rotation par jardin. Sans elle, il n'a rien à
	 * ouvrir et ne s'affiche pas.
	 */
	protected function getSelectorMenu(?string $rotation): string {

		if($rotation === NULL) {
			return '';
		}

		return \main\DesignUi::getChipDropdown(\Asset::icon('list'), [
			[$rotation, s("Faire une rotation par jardin"), FALSE],
		]);

	}

	/**
	 * Le filtre du panneau est son titre, qui dit la portée retenue, « Séries à assoler » ou « Toutes les séries », la
	 * portée en texte secondaire, et ouvre la liste des portées (décidé le 2026-12-05). Ses items choisissent par
	 * onclick et n'ont pas d'adresse, ils masquent les cartes dans la page sans recharger.
	 *
	 * Il choisit la portée : « à assoler », les séries dont l'implantation tombe dans la fenêtre de la frise, ou toutes
	 * celles de la saison. Le client marque la portée retenue (`SeriesSelector.restoreScope()`), montre le titre qui la
	 * dit et écrit le compte de cultures de chaque item dans la liste (`SeriesSelector.filter()`).
	 */
	protected function getSelectorFilter(): string {

		$scopes = [
			'window' => [s("À assoler"), s("Séries {value}", '<span class="series-selector-scope">'.s("à assoler").'</span>')],
			'all' => [s("Toutes les séries"), s("{value} les séries", '<span class="series-selector-scope">'.s("Toutes").'</span>')],
		];

		$h = '<a id="series-selector-filter" class="series-selector-filter-title dropdown-toggle" data-dropdown="bottom-start">';
			foreach($scopes as $scope => [, $title]) {
				$h .= '<span data-scope="'.$scope.'"'.($scope === 'window' ? '' : ' hidden').'>'.$title.'</span>';
			}
		$h .= '</a>';

		$h .= '<div class="dropdown-list">';

			foreach($scopes as $scope => [$label]) {
				$h .= '<a class="dropdown-item'.($scope === 'window' ? ' selected' : '').'" onclick="SeriesSelector.scopeTo(\''.$scope.'\')" data-scope="'.$scope.'">'.$label.' '.\main\DesignUi::getCounter('').'</a>';
			}

		$h .= '</div>';

		return $h;

	}

	protected function getSelectorFlat(\Collection $ccCultivation): \Collection {

		$cCultivation = new \Collection();

		foreach($ccCultivation as $cCultivationPlant) {

			foreach($cCultivationPlant as $eCultivation) {
				$cCultivation[] = $eCultivation;
			}

		}

		return $cCultivation;

	}

	protected static function getSelectorDates(Cultivation $eCultivation, Series $eSeries): string {

		$parts = [];

		$start = ($eCultivation['startWeek'] !== NULL and $eCultivation['startAction'] !== NULL) ?
			(($eCultivation['startWeek'] + 100) % 100) :
			NULL;

		$harvests = array_merge($eCultivation['harvestWeeksExpected'] ?? [], $eCultivation['harvestWeeks'] ?? []);
		$stop = ($harvests === []) ? NULL : (int)substr((string)max($harvests), -2);

		if($start !== NULL) {

			$parts[] = s("implanté").' '.(($stop === NULL or $stop === $start) ? 's'.$start : 's'.$start.' - s'.$stop);

		} else if($stop !== NULL) {

			$from = (int)substr((string)min($harvests), -2);

			$parts[] = s("récolté").' '.(($from === $stop) ? 's'.$from : 's'.$from.' - s'.$stop);

		}

		$mode = match($eSeries['mode']) {
			Series::GREENHOUSE => s("sous abri"),
			Series::OPEN_FIELD => s("plein champ"),
			default => NULL,
		};

		if($mode !== NULL) {
			$parts[] = $mode;
		}

		if($eSeries['bedWidth'] !== NULL) {
			$parts[] = s("planches de {value} cm", $eSeries['bedWidth']);
		}

		return ($parts === []) ? '' : '<div class="series-selector-dates">'.implode(' · ', $parts).'</div>';

	}

	protected function getSelectorBySeries(\Collection $cCultivation): \Collection {

		$cCultivationSeries = new \Collection();
		$kept = [];

		foreach($cCultivation as $eCultivation) {

			$seriesId = $eCultivation['series']['id'];

			if(
				isset($kept[$seriesId]) === FALSE or
				$eCultivation['id'] < $kept[$seriesId]['id']
			) {
				$kept[$seriesId] = $eCultivation;
			}

		}

		foreach($cCultivation as $eCultivation) {

			if($kept[$eCultivation['series']['id']]['id'] === $eCultivation['id']) {
				$cCultivationSeries[] = $eCultivation;
			}

		}

		return $cCultivationSeries;

	}

	public function getSelectorSeries(\structure\Structure $eStructure, \Collection $ccCultivation, ?Series $eSeriesContext = NULL, ?\Collection $cZone = NULL, ?\Search $search = NULL) {

		\Asset::js('series', 'seriesSelector.js');

		$cCultivation = $this->getSelectorFlat($ccCultivation);
		$paints = $this->getSelectorPaints($eStructure, $cCultivation);

		// Les titres des groupes sont posés par le client dans les deux tris (`SeriesSelector.paintSort()`) : le tri
		// range les cartes dans la page, et une seule écriture les porte. La liste lui donne leurs libellés.
		$h = '<div id="series-selector-list" '.attr('data-title-week', s("Semaine {week}, {year}", ['week' => '{week}', 'year' => '{year}'])).' '.attr('data-title-none', s("Sans date d'implantation")).' '.attr('data-title-plant', s("Sur le plan")).'>';

			foreach($this->getSelectorBySeries($cCultivation) as $rank => $eCultivation) {
				$h .= $this->getSelectorCultivation($eStructure, $eCultivation, $eSeriesContext, $cZone, $search, $paints[$eCultivation['series']['id']] ?? PlaceGardenUi::FAMILY_FALLBACK, rank: $rank);
			}

		$h .= '</div>';

		return $h;

	}

	public function getSelectorCards(\structure\Structure $eStructure, \Collection $ccCultivation, Series $eSeries, ?Series $eSeriesContext = NULL, ?\Collection $cZone = NULL, ?\Search $search = NULL, string $panel = ''): array {

		$cCultivation = $this->getSelectorFlat($ccCultivation);
		$paints = $this->getSelectorPaints($eStructure, $cCultivation);

		$cards = [];

		foreach($this->getSelectorBySeries($cCultivation) as $eCultivation) {

			if($eCultivation['series']->is($eSeries) === FALSE) {
				continue;
			}

			$cards[$eCultivation['id']] = $this->getSelectorCultivation($eStructure, $eCultivation, $eSeriesContext, $cZone, $search, $paints[$eCultivation['series']['id']] ?? PlaceGardenUi::FAMILY_FALLBACK, $panel);

		}

		return $cards;

	}

	/**
	 * Ce qui est assolé et l'objectif visé, dans l'unité de la série, avec la propriété qui porte l'objectif : mètres de
	 * planches ou surface.
	 */
	public static function getSelectorValues(Series $eSeries): array {

		return match($eSeries['use']) {
			Series::BED => [$eSeries['length'] ?? 0, $eSeries['lengthTarget'], s("mL"), 'lengthTarget'],
			Series::BLOCK => [$eSeries['area'] ?? 0, $eSeries['areaTarget'], s("m²"), 'areaTarget'],
		};

	}

	/**
	 * `$rank` est la place de la carte dans l'ordre par espèce : le tri par implantation la déplace, et le
	 * retour au tri par espèce la lit pour la remettre. Une carte rendue seule n'en porte pas, son rang ne se
	 * comptant que sur la liste entière : le client reprend celui qu'elle avait.
	 */
	public function getSelectorCultivation(\structure\Structure $eStructure, Cultivation $eCultivation, ?Series $eSeriesContext = NULL, ?\Collection $cZone = NULL, ?\Search $search = NULL, string $paint = PlaceGardenUi::FAMILY_FALLBACK, string $panel = '', ?int $rank = NULL): string {

		[$paintShadow, $paintInk] = self::getSelectorShade($paint);

		$paintPlant = $eCultivation['plant']['color'] ?: PlaceGardenUi::FAMILY_FALLBACK;
		$ePlantFamily = $eCultivation['plant']['family'];
		$paintFamily = ($ePlantFamily->notEmpty() and $ePlantFamily['color'] and strtolower($ePlantFamily['color']) !== '#000000') ?
			$ePlantFamily['color'] :
			PlaceGardenUi::FAMILY_FALLBACK;

		$eSeries = $eCultivation['series'];

		$startTs = $eSeries->getBedStart() ? strtotime($eSeries->getBedStart().' 00:00:00') : NULL;
		$stopTs = $eSeries->getBedStop() ? strtotime($eSeries->getBedStop().' 23:59:59') : NULL;

		[$value, $target, $unit] = self::getSelectorValues($eSeries);

		$color = self::getSelectorFill($value, $target);

		$isClosed = ($eSeries['status'] === Series::CLOSED);

		$isContext = (
			$eSeriesContext !== NULL and
			$eSeriesContext->notEmpty() and
			$eSeries->is($eSeriesContext)
		);

		$startWeek = '';
		$startColor = '';
		$startSort = '';

		if($eCultivation['startAction'] !== NULL and $eCultivation['startWeek'] !== NULL) {
			$week = $eCultivation->getStartWeek($eCultivation['season']);
			$startWeek = s("s{value}", week_number($week));
			$startColor = (string)($eCultivation['startColor'] ?? '');
			// Année puis semaine, 202615 : l'ordre croissant traverse les années, et le client en lit le titre.
			$startSort = week_year($week) * 100 + week_number($week);
		}

		$h = '<div id="series-selector-'.$eCultivation['id'].'" class="series-selector-cultivation '.($isContext ? 'selected ' : '').($isClosed ? 'series-selector-closed' : '').' '.($color === 'done' ? 'series-selector-full' : '').'"'.(self::isSelectorPlaced($value, $target) ? ' data-placed' : '').' data-series="'.$eSeries['id'].'" data-cultivation="'.$eCultivation['id'].'" data-plant="'.encode($eCultivation['plant']['name'] ?? '').'" data-start="'.$startTs.'" data-stop="'.$stopTs.'" data-status="'.$eSeries['status'].'" data-start-week="'.$startWeek.'" data-start-color="'.encode($startColor).'" data-start-sort="'.$startSort.'"'.($rank !== NULL ? ' data-rank="'.$rank.'"' : '').' style="--series-paint: '.$paint.'; --series-paint-shadow: '.$paintShadow.'; --series-ink: '.$paintInk.'; --series-paint-plant: '.$paintPlant.'; --series-paint-family: '.$paintFamily.';">';

			$h .= '<div class="series-selector-header" onclick="SeriesSelector.select('.$eCultivation['id'].')">';

				$h .= '<span class="series-selector-dot" style="background-color: '.self::getSelectorColor($eStructure, $eCultivation).'"></span>';

				// Une colonne fixe, vide sans implantation : les noms s'alignent d'une carte à l'autre.
				$h .= '<span class="series-selector-week">'.\sequence\CropUi::start($eCultivation, \work\WorkSetting::getMainActions($eStructure), fontSize: '0.7em').'</span>';

				$h .= '<span class="series-selector-title">';

					$h .= '<span class="series-selector-name">';
						$h .= SeriesUi::name($eSeries);
						if($isClosed) {
							$h .= ' '.\Asset::icon('lock-fill');
						}
					$h .= '</span>';

				$h .= '</span>';

				$h .= '<a href="'.SeriesUi::url($eSeries).'" onclick="event.stopPropagation()" class="series-selector-open">'.\Asset::icon('box-arrow-up-right').'</a>';

				// Les deux sont rendus et le CSS bascule sur .selected : le repli se fait
				// côté client, sans reconstruire le markup, et n'aurait donc pas su
				// rendre la longueur si le serveur ne l'avait pas écrite.
				// L'en-tête entier ouvre la série : sans arrêter la propagation, le
				// bouton la refermait et le clic la rouvrait dans la foulée.
				$h .= '<a onclick="event.stopPropagation(); SeriesSelector.deselect()" class="btn btn-sm btn-primary place-context-close">'.s("Fermer").'</a>';

				$h .= self::getSelectorPlace($eSeries);

			$h .= '</div>';

			if($isContext) {
				$h .= self::getSelectorDates($eCultivation, $eSeries);
			}

			$actions = '';
			$remove = '';
			$footer = $panel;

			if(
				$isClosed === FALSE and
				$eCultivation->canWrite()
			) {

				if($value > 0) {
					$remove = '<a class="place-context-remove series-selector-remove" onclick="SeriesPlace.removeCultivation('.$eCultivation['id'].')" data-confirm="'.s("Tout l'assolement de cette série sera effacé. Continuer ?").'">'.s("Supprimer l'assolement").'</a>';
				}

			}

			if($isContext) {

				// Une série clôturée ne se pose plus : les filtres, qui servent à
				// choisir où, n'ont rien à filtrer pour elle.
				$h .= new PlaceUi()->getPlaceContext($eSeriesContext, $eSeriesContext['cCultivation'], $cZone, $actions, $isClosed ? NULL : $search, $footer, $remove, $eCultivation['id']);

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Une série est assolée, et sort de « À assoler », quand son assolé atteint l'objectif ou le dépasse, ou, sans
	 * objectif, dès qu'elle a de l'assolé (décidé le 2026-12-05).
	 */
	public static function isSelectorPlaced(int $value, ?int $target): bool {

		if($target === NULL) {
			return ($value > 0);
		} else {
			return ($value >= $target);
		}

	}

	/**
	 * Ce qui est assolé face à l'objectif, rapporté à lui : rien sans objectif, puis zero, gap, done ou over.
	 */
	protected static function getSelectorFill(int $value, ?int $target): string {

		if($target === NULL) {
			return '';
		} else if($value === 0) {
			return 'zero';
		} else if($value > $target) {
			return 'over';
		} else if($value < $target) {
			return 'gap';
		} else {
			return 'done';
		}

	}

	/**
	 * La longueur ou la surface assolée d'une carte du bac, face à l'objectif, que la réponse de `series:doQuick`
	 * remplace quand l'objectif change (`origin=place`).
	 */
	public static function getSelectorPlace(Series $eSeries): string {

		[$value, $target, $unit] = self::getSelectorValues($eSeries);

		$h = '<span class="series-selector-place" data-color="'.self::getSelectorFill($value, $target).'" data-value-target="'.$target.'">';
			$h .= '<span class="series-selector-value">'.$value.'</span>';
			if($target !== NULL) {
				$h .= '<span class="series-selector-target"> / '.$target.'</span>';
			}
			$h .= ' '.$unit;
		$h .= '</span>';

		return $h;

	}

	public static function getSelectorInk(string $color): string {

		if(preg_match('/^#([0-9a-f]{6})$/i', $color, $match) === 0) {
			return '#ffffff';
		}

		[$red, $green, $blue] = sscanf($match[1], '%2x%2x%2x');

		$channel = fn(int $value) => ($value / 255 <= 0.04045) ?
			$value / 255 / 12.92 :
			(($value / 255 + 0.055) / 1.055) ** 2.4;

		$luminance = 0.2126 * $channel($red) + 0.7152 * $channel($green) + 0.0722 * $channel($blue);

		$onWhite = 1.05 / ($luminance + 0.05);
		$onDark = ($luminance + 0.05) / 0.0637;

		return ($onDark > $onWhite) ? '#1f1f1f' : '#ffffff';

	}

	/**
	 * La part la plus haute, de $share en descendant, où l'encre du texte (#111111, --text) garde un contraste de 4,5
	 * sur la récolte d'une couleur du Plan à l'écran. $share pour une couleur qui n'est pas un hexadécimal à six chiffres.
	 */
	public static function getReadableHarvest(string $color, int $share): int {

		if(self::getHarvestTone($color, $share) === NULL) {
			return $share;
		}

		// À 1 %, la récolte est presque blanche et l'encre y tient toujours
		for($harvest = $share; $harvest > 1; $harvest--) {

			if(\util\ColorUi::getContrastWith(self::getHarvestTone($color, $harvest), '#111111') >= 4.5) {
				return $harvest;
			}

		}

		return 1;

	}

	/**
	 * La récolte d'une couleur du Plan en hexadécimal, comme les deux color-mix(in oklab, …) de placeGarden.css la
	 * rendent : sa clarté est celle d'un mélange au blanc à $share %, et a et b ne gardent que
	 * PlaceGardenUi::SOIL_CHROMA de leur valeur. Hors de sRGB, chaque canal s'arrête à ses bornes. NULL pour une couleur
	 * qui n'est pas un hexadécimal à six chiffres.
	 */
	protected static function getHarvestTone(string $color, int $share): ?string {

		if(preg_match('/^#([0-9a-f]{6})$/i', $color, $match) === 0) {
			return NULL;
		}

		[$red, $green, $blue] = array_map(function(int $value) {
			$value /= 255;
			return ($value <= 0.04045) ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
		}, sscanf($match[1], '%2x%2x%2x'));

		$long = (0.4122214708 * $red + 0.5363325363 * $green + 0.0514459929 * $blue) ** (1 / 3);
		$medium = (0.2119034982 * $red + 0.6806995451 * $green + 0.1073969566 * $blue) ** (1 / 3);
		$short = (0.0883024619 * $red + 0.2817188376 * $green + 0.6299787005 * $blue) ** (1 / 3);

		$lightness = 0.2104542553 * $long + 0.7936177850 * $medium - 0.0040720468 * $short;
		$a = 1.9779984951 * $long - 2.4285922050 * $medium + 0.4505937099 * $short;
		$b = 0.0259040371 * $long + 0.7827717662 * $medium - 0.8086757660 * $short;

		$lightness = $lightness * $share / 100 + (1 - $share / 100);
		$a *= PlaceGardenUi::SOIL_CHROMA;
		$b *= PlaceGardenUi::SOIL_CHROMA;

		$long = ($lightness + 0.3963377774 * $a + 0.2158037573 * $b) ** 3;
		$medium = ($lightness - 0.1055613458 * $a - 0.0638541728 * $b) ** 3;
		$short = ($lightness - 0.0894841775 * $a - 1.2914855480 * $b) ** 3;

		return '#'.implode('', array_map(function(float $value) {
			$value = max(0.0, min(1.0, $value));
			$value = ($value <= 0.0031308) ? $value * 12.92 : 1.055 * $value ** (1 / 2.4) - 0.055;
			return sprintf('%02x', (int)round($value * 255));
		}, [
			4.0767416621 * $long - 3.3077115913 * $medium + 0.2309699292 * $short,
			-1.2684380046 * $long + 2.6097574011 * $medium - 0.3413193965 * $short,
			-0.0041960863 * $long - 0.7034186147 * $medium + 1.7076147010 * $short,
		]));

	}

	/**
	 * L'ombre d'une carte, première couleur de son dégradé, et l'encre de son nom, choisie sur cette ombre.
	 */
	protected static function getSelectorShade(string $paint): array {

		$paintShadow = str_starts_with($paint, 'linear-gradient') ?
			trim(explode(' ', explode('(to right, ', $paint)[1])[0]) :
			$paint;

		return [$paintShadow, self::getSelectorInk($paintShadow)];

	}

	/**
	 * Ce que la couleur change sur les cartes du bac, par culture : leur peinture, leur ombre, leur encre et la
	 * pastille. `$ccCultivation` est rangé comme celui du bac (CultivationLib::getForSoilColor()).
	 */
	public function getSelectorRepaint(\structure\Structure $eStructure, \Collection $ccCultivation): array {

		$cCultivation = $this->getSelectorFlat($ccCultivation);
		$paints = $this->getSelectorPaints($eStructure, $cCultivation);

		$cards = [];

		foreach($this->getSelectorBySeries($cCultivation) as $eCultivation) {

			$paint = $paints[$eCultivation['series']['id']] ?? PlaceGardenUi::FAMILY_FALLBACK;
			[$shadow, $ink] = self::getSelectorShade($paint);

			$cards[$eCultivation['id']] = [
				'paint' => $paint,
				'shadow' => $shadow,
				'ink' => $ink,
				'dot' => self::getSelectorColor($eStructure, $eCultivation),
			];

		}

		return $cards;

	}

	protected function getSelectorPaints(\structure\Structure $eStructure, \Collection $cCultivation): array {

		$colors = [];

		foreach($cCultivation as $eCultivation) {

			$seriesId = $eCultivation['series']['id'];
			$color = self::getSelectorColor($eStructure, $eCultivation);

			if(in_array($color, $colors[$seriesId] ?? [], TRUE) === FALSE) {
				$colors[$seriesId][] = $color;
			}

		}

		$paints = [];

		foreach($colors as $seriesId => $list) {

			if(count($list) === 1) {
				$paints[$seriesId] = $list[0];
				continue;
			}

			$stops = [];

			foreach($list as $position => $color) {
				$stops[] = $color.' '.round(100 * $position / (count($list) - 1)).'%';
			}

			$paints[$seriesId] = 'linear-gradient(to right, '.implode(', ', $stops).')';

		}

		return $paints;

	}

	protected static function getSelectorColor(\structure\Structure $eStructure, Cultivation $eCultivation): string {

		if(PlaceUi::getSoilColor($eStructure) === \structure\Member::PLANT) {
			return $eCultivation['plant']['color'] ?: PlaceGardenUi::FAMILY_FALLBACK;
		}

		return PlaceUi::getFamilyColor($eCultivation);

	}

	public function updatePlace(Series $eSeries, \Collection $cPlace): string {

		Series::setQuickAttribute('structure', $eSeries['structure']['id']);

		$h = '<div class="crop-item" id="series-soil">';

			$h .= '<div class="crop-item-header">';
				$h .= '<div class="crop-item-title">';
					$h .= '<h2 class="series-soil-title">';
						$h .= s("Assolement");
					$h .= '</h2>';
					if(
						$eSeries->canWrite() and
						$eSeries['status'] === Series::OPEN and
						$cPlace->notEmpty()
					) {
						$h .= '<div>';
							$h .= '<a href="/series/place:update?structure='.$eSeries['structure']['id'].'&series='.$eSeries['id'].($eSeries['mode'] === Series::GREENHOUSE ? '&mode='.Series::GREENHOUSE : '').'&origin=series" class="btn btn-only-icon btn-color-primary">'.\Asset::icon('gear-fill').'</a>';
						$h .= '</div>';
					}
				$h .= '</div>';
				$h .= '<div class="crop-item-soil-infos">';
				$h .= [
					Series::BED => s("Planches {value} cm", $eSeries['bedWidth']),
					Series::BLOCK => s("Surface libre"),
				][$eSeries['use']];

				if($eSeries['alleyWidth'] !== NULL) {
					$h .= ' / '.s("Passe-pieds {value} cm", $eSeries['alleyWidth']);
				}

				switch($eSeries['use']) {

					case Series::BED :
						if($eSeries['lengthTarget']) {
							$h .= ' / '.$eSeries->quick('lengthTarget', s("Objectif de {lengthTarget} mL", $eSeries));
						}
						if($eSeries['length']) {
							$h .= ' / '.s("Actuellement {length} mL", $eSeries);
						}
						break;

					case Series::BLOCK :
						if($eSeries['areaTarget']) {
							$h .= ' / '.$eSeries->quick('areaTarget', s("Objectif de {areaTarget} m²", $eSeries));
						}
						if($eSeries['area']) {
							$h .= ' / '.s("Actuellement {area} m²", $eSeries);
						}
						break;

				}

				$h .= '</div>';
			$h .= '</div>';

			$h .= '<div class="crop-item-body">';
				if($cPlace->empty()) {

					if(
						$eSeries->canWrite() and
						$eSeries['status'] === Series::OPEN
					) {
						$h .= '<div class="series-soil-empty">';
							$h .= '<a href="/series/place:update?structure='.$eSeries['structure']['id'].'&series='.$eSeries['id'].($eSeries['mode'] === Series::GREENHOUSE ? '&mode='.Series::GREENHOUSE : '').'&origin=series" class="btn btn-outline-primary">'.\Asset::icon('plus-circle').' '.s("Définir l'assolement pour cette série").'</a>';
						$h .= '</div>';
					} else {
						$h .= '<div class="series-soil-empty">';
							$h .= s("L'assolement n'a pas été défini.");
						$h .= '</div>';
					}

				} else {
					$h .= $this->getPlace('series', $eSeries, $cPlace);
				}
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	public function displayImport(\structure\Structure $eStructure, int $nSeries, \Collection $cSeriesPerennial, int $nSeriesAnnual, bool $firstSeries, int $currentSeason): string {

		if(new Series(['structure' => $eStructure])->canCreate() === FALSE) {
			return '';
		}

		// Dupliquer une série et reconduire une production pérenne restent à qui gère la structure
		$canManage = $eStructure->canManage();

		$previousSeason = $currentSeason - 1;

		$h = '';

		if($nSeries === 0) {

			if($firstSeries) {

				$start = '<p>'.s("Vous êtes sur la page qui permet de créer des séries pour votre plan de culture.").'</p>';
				$start .= '<p>'.s("Vous pouvez dès maintenant créer une première série pour la saison {value}. Si vous souhaitez créer une série pour une autre année, utilisez le menu déroulant ci-dessus pour changer de saison.", $currentSeason).'</p>';

				$h .= \main\DesignUi::getStartPoster(
					title: s("Le plan de culture de votre ferme"),
					word: s("plan de culture"),
					content: $start,
					friend: 'semis-leve',
					friendAbove: TRUE
				);

				$h .= '<br/>';
				$h .= '<h3>'.s("Ajouter une première série dans le plan de culture").'</h3>';

				$h .= '<div class="util-block">';
					$h .= $this->createFrom($eStructure, $currentSeason)->body;
				$h .= '</div>';

			} else {

				$seasonFirst = $eStructure->conf(\map\Configuration::class)['seasonFirst'];

				$content = '<p>'.s("Vous n'avez pas encore créé de série sur cette saison.").'</p>';

				$buttons = '<a data-get="/series/series:createFrom?structure='.$eStructure['id'].'&season='.$currentSeason.'" data-ajax-class="Ajax.Query" class="btn btn-xl btn-primary">'.\Asset::icon('plus-circle').' '.s("Créer une série").'</a>';

				// Une saison qui suit la première peut reprendre les séries annuelles d'une saison passée, que leur
				// planification duplique : le bouton y mène, et le menu propose les trois dernières saisons.
				if($seasonFirst < $currentSeason and $canManage) {

					$content .= '<p>'.s("Vous pouvez aussi reprendre les séries annuelles d'une saison précédente, cochez les séries à reprendre puis dupliquez-les !").'</p>';

					if($previousSeason === $seasonFirst) {
						$buttons .= ' <a href="'.\structure\StructureUi::urlCultivationSeries($eStructure, \structure\Member::AREA, season: $previousSeason).'" class="btn btn-xl btn-outline-primary">'.s("Revenir sur la planification {previous}", ['previous' => $previousSeason]).'</a>';
					} else {
						$buttons .= ' <a data-dropdown="bottom-start" class="dropdown-toggle btn btn-xl btn-outline-primary">'.s("Revenir sur la planification d'une autre saison").'</a>';
						$buttons .= '<div class="dropdown-list">';
							for($season = $currentSeason - 1, $count = 1; $season >= $seasonFirst and $count <= 3; $season--, $count++) {
								$buttons .= '<a href="'.\structure\StructureUi::urlCultivationSeries($eStructure, \structure\Member::AREA, season: $season).'" class="dropdown-item">'.s("Saison {value}", $season).'</a>';
							}
						$buttons .= '</div>';
					}

				}

				$h .= \main\DesignUi::getStartPoster(
					title: s("La saison {value} de votre ferme", $currentSeason),
					word: s("saison {value}", $currentSeason),
					content: $content,
					buttons: $buttons,
					friend: 'carnet',
					friendAbove: TRUE
				);

			}

		}

		if($canManage) {
			$h .= $this->getImportBlocks($eStructure, $cSeriesPerennial, $nSeriesAnnual, $currentSeason);
		}

		return $h;

	}

	/**
	 * Ce que la saison peut reprendre de la précédente, en deux cartes à geste, le nombre en tête : les productions
	 * pérennes à continuer ou à arrêter, puis les séries annuelles de la saison précédente. Chaque carte ouvre sa
	 * fenêtre, pour que le plan ne porte pas les listes (décidé sur la planche L97 le 2026-12-11, cartes sur la planche
	 * L97b le 2026-12-12). « Choisir les séries » est le bouton plein de la carte et la ligne de boutons passe en grand,
	 * comme le geste principal d'un exercice comptable (accounting/financialYear/ui/FinancialYear.u.php) : « Choisir ->
	 * bouton bien visibles + ligne de bouton en lg » (décidé le 2026-12-12). Sous le titre, aucune phrase : celles qui
	 * disaient la période et la saison de destination ne se comprenaient pas (décidé le 2026-12-12).
	 */
	protected function getImportBlocks(\structure\Structure $eStructure, \Collection $cSeriesPerennial, int $nSeriesAnnual, int $season): string {

		$previous = $season - 1;
		$query = '?structure='.$eStructure['id'].'&season='.$season;

		$cards = '';

		if($cSeriesPerennial->notEmpty()) {

			$nSeriesPerennial = $cSeriesPerennial->count();

			$cards .= \main\DesignUi::getActionCard(
				NULL,
				p("production pérenne de {previous} à continuer ou à arrêter en {season}", "productions pérennes de {previous} à continuer ou à arrêter en {season}", $nSeriesPerennial, ['previous' => $previous, 'season' => $season]),
				'',
				'<a data-get="/series/series:importPerennial'.$query.'" data-ajax-class="Ajax.Query" class="btn btn-lg btn-primary">'.s("Choisir les séries").'</a>',
				(string)$nSeriesPerennial
			);

		}

		if($nSeriesAnnual > 0) {

			$cards .= \main\DesignUi::getActionCard(
				NULL,
				p("série annuelle de {previous} à reprendre en {season}", "séries annuelles de {previous} à reprendre en {season}", $nSeriesAnnual, ['previous' => $previous, 'season' => $season]),
				'',
				'<a data-get="/series/series:importAnnual'.$query.'" data-ajax-class="Ajax.Query" class="btn btn-lg btn-primary">'.s("Choisir les séries").'</a>'.
				'<a data-ajax="/series/series:doIgnoreImportAnnual" post-structure="'.$eStructure['id'].'" post-season="'.$season.'" class="btn btn-lg btn-outline-primary" data-confirm="'.s("Ignorer les séries restant à reprendre ?").'">'.s("Ignorer").'</a>',
				(string)$nSeriesAnnual
			);

		}

		if($cards === '') {
			return '';
		}

		// La rangée de cartes de l'import bancaire (accounting/bank/ui/Import.u.php)
		return '<div class="util-cards util-cards-fit mb-2">'.$cards.'</div>';

	}

	/**
	 * Les pérennes à continuer ou à arrêter, chacune sur sa ligne du plan de culture comme les annuelles à reprendre
	 * (`importAnnual()`), sa frise montrant la saison que « Continuer cette saison » écrirait sur `$season`
	 * (`SeriesLib::fillImportPerennialCopy()`), ses deux gestes au bout de la ligne (`CultivationUi::displayByArea()`,
	 * `$importCycle`). L'année de culture se lit sur la pastille « Année » de la série, l'année où elle a démarré n'y
	 * figure plus (décidé le 2026-12-12). Un geste laisse la fenêtre ouverte et la recharge sans la série traitée ; le
	 * plan dessous, dont la carte compte les pérennes, se recharge à la fermeture (décidé le 2026-12-12).
	 */
	public function importPerennial(\structure\Structure $eStructure, int $season, \Collection $ccCultivation): \Panel {

		return new \Panel(
			id: 'panel-series-import-perennial',
			title: s("Productions pérennes de {value}", $season - 1),
			body: new CultivationUi()->displayByArea($season, $eStructure, $ccCultivation, importCycle: Series::PERENNIAL),
			close: 'reload'
		);

	}

	/**
	 * Les séries annuelles à reprendre, chacune sur sa ligne du plan de culture, à cocher, sa frise montrant la copie
	 * que Dupliquer écrirait sur `$season` (`SeriesLib::fillImportAnnualCopy()`), et rien d'autre que la série et sa
	 * frise (`CultivationUi::displayByArea()`, `$importCycle`). Dupliquer ouvre le panneau de toujours sur les séries
	 * cochées, la saison choisie d'avance, comme le menu de sélection du plan ; sans case cochée, il reste éteint
	 * (décidé sur la planche L97b, puis le 2026-12-12).
	 */
	public function importAnnual(\structure\Structure $eStructure, int $season, \Collection $ccCultivation, \work\Action $eActionHarvest): \Panel {

		$form = new \util\FormUi();

		$h = $form->hidden('structure', $eStructure);

		$h .= \main\DesignUi::getCallout('info', s("En reprenant vos séries de la saison {previous}, elles seront copiées sur la saison {season}.", ['season' => $season, 'previous' => $season - 1]));

		$h .= new CultivationUi()->displayByArea($season, $eStructure, $ccCultivation, $eActionHarvest, importCycle: Series::ANNUAL);

		$footer = '<div class="flex-buttons">';
			$footer .= '<button type="button" data-ajax-submit="/series/series:duplicate?origin=plan&season='.$season.'" data-ajax-method="get" class="btn btn-primary" data-series-import-mode disabled>'.s("Dupliquer pour {value}", $season).'</button>';
			$footer .= '<span class="util-annotation" data-series-import-empty>'.s("Cochez les séries à reprendre").'</span>';
		$footer .= '</div>';

		return new \Panel(
			id: 'panel-series-import-annual',
			title: s("Reprendre les séries annuelles de {value}", $season - 1),
			dialogOpen: $form->open(NULL, ['class' => 'panel-dialog']),
			dialogClose: $form->close(),
			body: $h,
			footer: $footer
		);

	}

	public function getPlace(string $source, Series|Task $e, \Collection $cPlace): string {

		$use = ($source === 'task') ? Series::BED : $e['use'];

		$hasTotal = ($source === 'series' and $cPlace->count() > 1);
		$hasTarget = ($hasTotal and match($use) {
			Series::BED => (bool)$e['lengthTarget'],
			Series::BLOCK => (bool)$e['areaTarget']
		});

		$h = '<div class="series-soil-grid series-soil-grid-'.$source.($hasTarget ? ' series-soil-grid-target' : '').'">';

			$h .= '<div class="util-table-header">'.s("Parcelle").'</div>';
			$h .= '<div class="util-table-header">'.s("Jardin").'</div>';
			$h .= '<div class="util-table-header">';
				if($use === Series::BED) {
					$h .= s("Planche");
				}
			$h .= '</div>';
			if($source === 'series') {
				$h .= '<div class="util-table-header text-end">'.s("Utilisation").'</div>';
				$h .= '<div class="util-table-header text-end" style="grid-column: span 2">'.s("Surface").'</div>';
			}

			// La colonne de « de l'objectif » n'existe que si le total la remplit : vide, l'écart de grille
			// posé devant elle laisserait plus de blanc à droite du tableau qu'à gauche.
			if($hasTarget) {
				$h .= '<div class="util-table-header"></div>';
			}

			foreach($cPlace as $ePlace) {

				$h .= '<div class="series-soil-grid-zone">'.encode($ePlace['zone']['name']).'</div>';
				$h .= '<div class="series-soil-grid-plot">';
					$h .= encode($ePlace['plot']['name']);
					if($ePlace['plot']['mode'] === \map\Plot::GREENHOUSE) {
						$h .= '  '.\Asset::icon('greenhouse');
					}
				$h .= '</div>';
				$h .= '<div class="series-soil-grid-bed">';
					if($use === Series::BED) {

						if($ePlace['bed']['name'] !== NULL) {

							$h .= encode($ePlace['bed']['name']);

							if($ePlace['bed']['status'] === \map\Bed::DELETED) {
								$h .= '<span class="ml-1 color-danger">'.\Asset::icon('exclamation-triangle').' '.s("Planche supprimée").'</span>';
							}

						} else {
							$h .= s("Temporaire");
						}

					}
				$h .= '</div>';

				if($source === 'series') {

					$h .= '<div class="series-soil-grid-use">';
						$h .= match($use) {
							Series::BED => ($ePlace['bed']['length'] !== NULL) ? \util\TextUi::pc($ePlace['length'] / $ePlace['bed']['length'] * 100) : '',
							Series::BLOCK => \util\TextUi::pc($ePlace['area'] / $ePlace['bed']['area'] * 100)
						};
					$h .= '</div>';
					$h .= '<div class="series-soil-grid-area">';

						if($use === Series::BED) {
							$h .= '<b class="util-unit">'.s("{length} mL x {width} cm", $ePlace).'</b>';
						}

					$h .= '</div>';
					$h .= '<div class="series-soil-grid-size util-unit">';
						$h .= match($use) {
							Series::BED => s("({value} m²)", round($ePlace['area'])),
							Series::BLOCK => '<b>'.s("({value} m²)", round($ePlace['area'])).'</b>'
						};
					$h .= '</div>';

				}

				if($hasTarget) {
					$h .= '<div></div>';
				}

			}

			if($hasTotal) {

				$h .= '<div style="grid-column: span 4"></div>';

					if($use === Series::BED) {
						$h .= '<div class="series-soil-grid-area series-soil-grid-total">';
							$h .= '<b class="util-unit">'.s("{length} mL", $e).'</b>';
						$h .= '</div>';
					} else {
						$h .= '<div></div>';
					}

				$h .= '<div class="series-soil-grid-size util-unit series-soil-grid-total">';
					$h .= match($use) {
						Series::BED => s("({value} m²)", round($e['area'])),
						Series::BLOCK => '<b>'.s("({value} m²)", round($e['area'])).'</b>'
					};
				$h .= '</div>';

				switch($use) {

					case Series::BED :
						if($hasTarget) {
							$h .= '<div class="series-soil-grid-total">';
								$h .= s("{value} de l'objectif", \util\TextUi::pc($e['length'] / $e['lengthTarget'] * 100));
							$h .= '</div>';
						}
						break;

					case Series::BLOCK :
						if($hasTarget) {
							$h .= '<div class="series-soil-grid-total">';
								$h .= s("{value} de l'objectif", \util\TextUi::pc($e['area'] / $e['areaTarget'] * 100));
							$h .= '</div>';
						}
						break;

				}

			}

		$h .= '</div>';

		return $h;

	}

	public function createFrom(\structure\Structure $eStructure, int $season): \Panel {

		$form = new \util\FormUi();

		$hasSequences = $eStructure->conf(\structure\Feature::class)['hasSequences'];

		// Le choix part dès qu'il est fait, par l'adresse que chaque résultat porte : une espèce et un itinéraire
		// n'ouvrent pas le même formulaire
		['query' => $query, 'results' => $results] = $form->autocomplete(
			'createFrom',
			'/series/series:queryCreate',
			['structure' => $eStructure['id'], 'season' => $season],
			'#series-create-from',
			[],
			FALSE,
			FALSE,
			[
				// Un itinéraire ne se propose qu'à une structure qui en a créé un (décidé le 2026-11-14)
				'placeholder' => $hasSequences ? s("Espèce ou itinéraire technique") : s("Espèce"),
				'data-autocomplete-width' => 'group',
			]
		);

		$h = '<div id="series-create-from">';

			$h .= $form->inputGroup($form->addon(\Asset::icon('search')).$query).$results;

		$h .= '</div>';

		return new \Panel(
			id: 'panel-series-create',
			title: s("Ajouter une série"),
			body: $h,
			width: \Panel::RECORD,
			attributes: ['class' => 'panel-series-create']
		);

	}

	/**
	 * Les résultats du champ unique du panneau, en deux groupes : les espèces, puis les itinéraires techniques, chacun
	 * avec l'adresse du formulaire qu'il ouvre.
	 */
	public static function getAutocompleteCreate(\structure\Structure $eStructure, int $season, \Collection $cPlant, \Collection $ccCrop, \Collection $cActionMain): array {

		\Asset::css('media', 'media.css');

		$results = [];

		if($cPlant->notEmpty()) {

			$results[] = [
				'type' => 'title',
				'itemHtml' => s("Espèces")
			];

			foreach($cPlant as $ePlant) {
				$results[] = \plant\PlantUi::getAutocomplete($ePlant) + [
					'url' => '/series/series:createFromPlant?structure='.$eStructure['id'].'&season='.$season.'&plant='.$ePlant['id']
				];
			}

		}

		// Un itinéraire à plusieurs espèces est rangé sous chacune : il ne se propose qu'une fois
		$sequences = [];

		foreach($ccCrop as $cCrop) {

			foreach($cCrop as $eCrop) {

				$eSequence = $eCrop['sequence'];

				if(array_key_exists($eSequence['id'], $sequences)) {
					continue;
				}

				$item = \plant\PlantUi::getVignette($eCrop['plant'], '2.5rem');
				$item .= '<div>';
					$item .= \sequence\SequenceUi::name($eSequence).'<br/>';
					$item .= '<span class="util-annotation">';
						$item .= implode(' / ', $eCrop['cCrop']->makeArray(fn($eCropSequence) => encode($eCropSequence['plant']['name']).' '.\sequence\CropUi::start($eCropSequence, $cActionMain)));
					$item .= '</span>';
				$item .= '</div>';

				$sequences[$eSequence['id']] = [
					'value' => $eSequence['id'],
					'itemText' => $eSequence['name'],
					'itemHtml' => $item,
					'url' => '/series/series:createFromSequence?structure='.$eStructure['id'].'&season='.$season.'&sequence='.$eSequence['id']
				];

			}

		}

		if($sequences !== []) {

			$results[] = [
				'type' => 'title',
				'itemHtml' => s("Itinéraires techniques")
			];

			array_push($results, ...array_values($sequences));

		}

		return $results;

	}

	/**
	 * Les avertissements d'une saison passée, en tête du formulaire de création : un par saison passée de la
	 * structure, seul celui de la saison choisie visible. La saison se choisit à la main ou se calcule
	 * sur la frise, et Series.refreshCreateSeasonWarning() montre l'avertissement de celle qui s'affiche.
	 */
	protected function getCreateSeasonWarnings(\structure\Structure $eStructure, int $season): string {

		$h = '';

		foreach($eStructure->conf(\map\Configuration::class)->getSeasons() as $seasonEach) {

			if($seasonEach < \Clock::year()) {
				$h .= \main\DesignUi::getCallout('warning', $this->getCreateSeasonWarning($eStructure, $seasonEach), ($seasonEach === $season) ? '' : 'hide', ['data-series-create-season-warning' => $seasonEach]);
			}

		}

		return $h;

	}

	/**
	 * L'avertissement d'une saison passée, avec les saisons où planifier à la place : l'année en cours, et la suivante
	 * quand l'année en cours touche à sa fin, si la carte les a ouvertes.
	 */
	protected function getCreateSeasonWarning(\structure\Structure $eStructure, int $season): string {

		$eConfiguration = $eStructure->conf(\map\Configuration::class);
		$isLate = (\Clock::format('m') >= \structure\StructureSetting::NEW_SEASON);

		$seasons = array_filter(
			$isLate ? [\Clock::year(), \Clock::year() + 1] : [\Clock::year()],
			fn(int $seasonNext) => $seasonNext <= $eConfiguration['seasonLast']
		);

		$links = array_map(fn(int $seasonNext) => '<a data-season="'.$seasonNext.'" onclick="Series.switchCreateSeason(this)">'.$seasonNext.'</a>', array_values($seasons));

		$h = s("La saison {value} est passée.", $season);

		if(count($links) === 2) {
			$h .= ' '.s("Planifiez pour la saison {value1} ou {value2}.", ['value1' => $links[0], 'value2' => $links[1]]);
		} else if(count($links) === 1) {
			$h .= ' '.s("Planifiez pour la saison {value}.", $links[0]);
		}

		return $h;

	}

	/**
	 * Ce qui manque à la série : tant qu'une production n'a pas sa semaine d'implantation, SeriesWrite.updateMissing()
	 * montre cette phrase et cache « Ajouter une production ». À la création (`$replace`), la saison ne se calcule pas
	 * et la phrase cache aussi tout ce qui la suit. À la modification, la série reste modifiable et s'enregistre, y
	 * compris celle dont une production n'a jamais eu d'implantation.
	 */
	protected function getCreateMissing(bool $replace): string {
		return \main\DesignUi::getCallout('todo', s("Choisissez l'implantation de chaque production, puis sa semaine de semis direct ou de plantation, pour terminer le paramétrage de votre série."), attributes: $replace ? ['data-series-create-missing' => 'replace'] : ['data-series-create-missing']);
	}

	/**
	 * Le formulaire de création depuis une espèce, écrit par FormUi::layout() : les productions d'abord, chacune
	 * avec sa frise (addFromPlant()), puis le bloc de la série (getSeriesLayout()).
	 */
	public function createFromPlant(\structure\Structure $eStructure, int $season, Series $eSeries, Cultivation $eCultivation, \plant\Plant $ePlant, \Collection $cAction): \Panel {

		$form = new \util\FormUi(['columns' => 1]);

		$index = 0;

		$h = $form->openAjax('/series/series:doCreate?season='.$season.'&structure='.$eStructure['id'], ['id' => 'series-create-plant']);

		$h .= $form->hidden('structure', $eStructure['id']);
		$h .= $form->hidden('index', $index);

		$h .= $this->getCreateSeasonWarnings($eStructure, $season);

		$h .= '<div id="series-create-plant-list" data-cycle="'.$eSeries['cycle'].'">';
			$h .= $this->addFromPlant($eSeries, $eCultivation, $ePlant, $index, $cAction, $form);
		$h .= '</div>';

		$h .= '<div id="series-add-plant" class="series-write-add">';
			$h .= '<a class="btn btn-outline-primary" data-series-add-open>'.\Asset::icon('plus-circle').' '.s("Ajouter une production").'</a>';
			$h .= '<div class="series-write-add-field hide" data-series-add-field>';
				$h .= $form->dynamicField($eCultivation, 'plant', function($d) {
					$d->placeholder = s("Rechercher une espèce");
					$d->name = 'newPlant';
					$d->autocompleteDispatch = '#series-add-plant';
					$d->autocompleteDefault = new \plant\Plant();
					$d->autocompleteWidth = 'group';
				});
				$h .= '<a class="btn btn-outline-primary" data-series-add-cancel>'.s("Annuler").'</a>';
			$h .= '</div>';
		$h .= '</div>';

		$h .= $this->getCreateMissing(replace: TRUE);

		$h .= $this->getSeriesLayout($form, $eSeries, ['name', 'season', 'mode', 'cycle', 'perennialLifetime'], $this->getNameSeasonCallbacks($eStructure, $eSeries) + [
			'cycle' => fn(\PropertyDescriber $d) => $d->field = 'segments',
		]);

		$h .= '<div class="series-submit">';

		$h .= $form->group(
			content: $form->submit(s("Créer la série"))
		);

		$h .= '</div>';

		$h .= $form->close();

		return new \Panel(
			id: 'panel-series-create',
			title: s("Ajouter une série"),
			documentTitle: s("Ajouter une série pour {name}", ['name' => $eStructure['name']]),
			body: $h,
			width: \Panel::RECORD,
			attributes: ['class' => 'panel-series-create']
		);

	}

	/**
	 * La déclaration d'une production à la création, la seule : rendue par le formulaire de création et par
	 * series:addPlant pour une production ajoutée. Ses champs sont suffixés par l'index de la production
	 * (`[n]`) : la rubrique Implantation (son contrôle segmenté, la frise et ses tuiles par CultivationUi::getFrise(),
	 * les graines par plant), puis les variétés, une seule en un champ, l'espacement ou la densité et la récolte. L'écran qui modifie la série (update()) la
	 * reprend pour chaque production existante, qui porte alors son identifiant et peut changer d'espèce.
	 *
	 * Modifier l'itinéraire (`$itinerary`, \sequence\SequenceUi::update()) rend chaque production de l'itinéraire par
	 * le même bloc, sur une production virtuelle (CultivationLib::getForSequenceForm()) : elle porte l'identifiant de la
	 * production de l'itinéraire (`crop[n]`), ses variétés se répartissent en %, comme dans l'itinéraire, et elle n'a
	 * ni prix de vente ni quinconce, que l'itinéraire n'enregistre pas.
	 */
	public function addFromPlant(Series $eSeries, Cultivation $eCultivation, \plant\Plant $ePlant, int $index, \Collection $cAction, ?\util\FormUi $form = NULL, bool $focus = FALSE, bool $forecast = FALSE, bool $itinerary = FALSE): string {

		$eSeries->expects(['use', 'cycle', 'season']);

		// L'unité et les récoltes par unité viennent de CultivationLib::getNew(), d'où sortent ses deux appelants
		$eCultivation->expects([
			'series' => ['season', 'cycle', 'area', 'areaTarget', 'length', 'lengthTarget'],
			'distance',
			'cSlice',
			'mainUnit',
			'harvestedByUnit'
		]);

		if($form === NULL) {

			$form = new \util\FormUi(['columns' => 1]);

		}

		$suffix = '['.$index.']';

		$title = '<span class="series-write-plant-title" data-plant-name="'.encode($ePlant['name']).'">';
			$title .= \plant\PlantUi::getVignette($ePlant, '2rem');
			$title .= \plant\PlantUi::link($ePlant);
		$title .= '</span>';

		// Le nombre de plants et la récolte prévue se comptent dans le navigateur sur les champs du formulaire
		// (SeriesWrite.updateNotes()), à chaque saisie
		$notes = [
			'plantsBed' => [
				s("Soit <b>{value}</b> plant sur {length} m de planche.", ['value' => '{value}', 'length' => '{length}']),
				s("Soit <b>{value}</b> plants sur {length} m de planche.", ['value' => '{value}', 'length' => '{length}']),
			],
			'plantsBlock' => [
				s("Soit <b>{value}</b> plant sur {area} m².", ['value' => '{value}', 'area' => '{area}']),
				s("Soit <b>{value}</b> plants sur {area} m².", ['value' => '{value}', 'area' => '{area}']),
			],
			'harvest' => s("Récolte prévue ≈ <b>{value}</b>.", ['value' => '{value}']),
			// Au singulier, puis au pluriel
			'units' => array_map(fn($unit) => ['{value} '.\product\UnitUi::getSingular($unit), '{value} '.\product\UnitUi::getPlural($unit)], [
				Cultivation::KG => Cultivation::KG,
				Cultivation::BUNCH => Cultivation::BUNCH,
				Cultivation::UNIT => Cultivation::UNIT,
			]),
		];

		$action = '';
		$fields = [];
		$installed = $eCultivation->isInstalled();

		if($itinerary) {
			$eProduction = $eCultivation['crop'];
			$production = 'crop';
		} else {
			$eProduction = $eCultivation;
			$production = 'cultivation';
		}

		if($eProduction->exists()) {

			$action .= '<a class="btn btn-sm btn-outline-primary" data-series-change-plant-open>'.s("Changer d'espèce").'</a> ';

			$fields[] = \util\FormUi::html($form->hidden($production.$suffix, $eProduction['id']));
			$fields[] = \util\FormUi::html($this->getChangePlantField($form, $eCultivation, $index, $eProduction['id']));

		}

		$action .= '<a onclick="Series.deletePlant(this)" class="btn btn-sm btn-outline-primary series-create-plant-delete hide">'.s("Retirer").'</a>';

		$forecastRubric = $itinerary ? '' : $this->getForecast($form, $eSeries, $eCultivation, $ePlant, $index, open: ($focus and $forecast));

		// Visée par ses prix de vente, la production s'ouvre sur sa rubrique « Prix de vente », quand elle en a une (getForecast())
		$h = '<div data-series-write-production="'.$index.'"'.(($focus and ($forecast === FALSE or $forecastRubric === '')) ? ' onrender="Series.focusPlant(this)"' : '').'>';

		// Une production neuve sans mode d'implantation cache sa frise, son implantation, sa récolte et ses prix de vente
		// jusqu'au premier choix (seriesWrite.css), qui les redessine tous. Une production enregistrée sans mode les garde :
		// elle peut rester sans (SeriesLib::checkStart())
		$unset = ($eProduction->exists() === FALSE and $eCultivation['seedling'] === NULL);

		$h .= $form->layout($eCultivation, [
			[
				'title' => $title,
				'action' => '<div>'.$action.'</div>',
				// La mesure des variétés au mL ou au m², que Slice.updateCultivation() relit à chaque saisie de densité
				'attributes' => [
					'class' => 'series-write-plant cultivation-write'.($unset ? ' series-write-plant-unset' : ''),
					'data-series-write-notes' => json_encode($notes),
					'data-area' => $eCultivation['series']->getAreaOrTarget(),
					'data-length' => $eCultivation['series']['length'] ?? $eCultivation['series']['lengthTarget'],
				],
				'fields' => [
					...$fields,
					\util\FormUi::html($form->hidden('plant'.$suffix, $ePlant)),
					// Les variétés en tête, avant tout ce qui relève de l'implantation (retour 165)
					// Libellé à gauche et bloc dans la colonne des champs, comme le mode d'implantation qui suit (retour 167)
					\util\FormUi::html('<div class="form-columns form-columns-25 form-columns-xs">'.new \sequence\CropUi()->getVarietyGroup($form, $itinerary ? $this->getItineraryCrop($eCultivation, $ePlant) : $eCultivation, $eCultivation['cSlice'], $suffix).'</div>'),
					// Le mode d'implantation sur la ligne de son libellé, par la forme à deux colonnes du socle (form-columns) posée sur ce
					// seul groupe, et la frise qui suit en place les semaines. Le groupe garde le data-wrapper de l'erreur
					// Une production installée (Cultivation::isInstalled()) a choisi son implantation une saison précédente
					...($installed ? [] : [\util\FormUi::html('<div class="form-columns form-columns-25 form-columns-xs">'.$form->group(s("Mode d'implantation"), new CultivationUi()->getFriseSeedling($form, $eCultivation, 'seedling'.$suffix, CultivationUi::p('seedling')->values), ['data-wrapper' => 'seedling'.$suffix]).'</div>')]),
					\util\FormUi::html(new CultivationUi()->getFrise($form, $eCultivation, $cAction, $suffix, $itinerary)),
					// Les graines, par trou ou par plant selon l'implantation, avec les mesures de l'espacement ou de la densité,
					// celle des deux rubriques qui se montre (retour 154), un champ par ligne. La récolte suit l'implantation dans
					// la même colonne, et le dessin de la planche est à droite des deux
					...new \sequence\CropUi()->getDistanceRubrics(
						$form, $eCultivation, $eSeries['use'], $suffix,
						after: \util\FormUi::info('', 'series-write-plants-note hide'),
						title: s("Implantation"),
						// Installée, ses graines se cachent comme celles d'un plant acheté, par le data-action vide (crop.css)
						seeds: $form->dynamicGroup($eCultivation, 'seedlingSeeds'.$suffix, $installed ? fn(\PropertyDescriber $d) => $d->group = ['data-action' => ''] : NULL),
						next: $form->rubricFieldset(s("Récolte"), \sequence\CropUi::getImplantation(
							CultivationUi::getMainUnitField($form, $eCultivation, $suffix).CultivationUi::getYieldExpectedField($form, $eCultivation, $suffix),
							\util\FormUi::info('', 'series-write-harvest-note hide')
						)),
						stagger: ($itinerary === FALSE)
					),
					...(($forecastRubric === '') ? [] : [\util\FormUi::html($forecastRubric)]),
				],
			],
		]);

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les variétés d'une production d'itinéraire se répartissent en % (SliceUi::choose()), sur la production de
	 * l'itinéraire, ou sur une production neuve de l'espèce pour un bloc ajouté.
	 */
	protected function getItineraryCrop(Cultivation $eCultivation, \plant\Plant $ePlant): \sequence\Crop {

		return $eCultivation['crop']->exists() ?
			$eCultivation['crop'] :
			new \sequence\Crop([
				'structure' => $eCultivation['series']['structure'],
				'plant' => $ePlant
			]);

	}

	/**
	 * La rubrique « Prix de vente » d'une production, repliée à la fin de son bloc : les prix de la ligne du prévisionnel
	 * de son espèce, dans l'unité de sa récolte (`\plant\ForecastUi::getPlantCard()`). Une carte par unité de vente,
	 * dans son fieldset : seule celle de l'unité choisie se montre et part, `SeriesForecast` bascule de l'une à l'autre.
	 * Chaque carte ne vaut que pour la saison d'où elle a été lue (`data-season`), et ne part qu'une fois saisie
	 * (`forecastWrite[n]`). Rien sans le droit d'écrire le prévisionnel. Elle se replie comme une rubrique de layout()
	 * (`data-form-fold`, form.js), sa tête dans la légende de la sous-rubrique.
	 */
	protected function getForecast(\util\FormUi $form, Series $eSeries, Cultivation $eCultivation, \plant\Plant $ePlant, int $index, bool $open = FALSE): string {

		$eSeries->expects(['structure', 'season']);
		$eCultivation->expects(['cForecast', 'mainUnit']);

		$eStructure = $eSeries['structure'];
		$season = $eSeries['season'];
		$cForecast = $eCultivation['cForecast'];

		$eForecastMain = $cForecast[$eCultivation['mainUnit']];

		$write = $eForecastMain->exists() ? $eForecastMain->assertUpdate() : $eForecastMain->assertCreate();

		if($write === FALSE) {
			return '';
		}

		$forecastUi = new \plant\ForecastUi();

		$content = '';
		$summary = '';
		$summaries = [];

		foreach($cForecast as $unit => $eForecast) {

			$main = ($unit === $eCultivation['mainUnit']);
			$unitName = mb_strtolower(\plant\ForecastUi::p('unit')->values[$unit]);

			$content .= '<fieldset class="series-write-forecast-unit'.($main ? '' : ' hide').'" data-unit="'.$unit.'" data-season="'.$season.'"'.($main ? '' : ' disabled').'>';

				$content .= $form->hidden('forecastWrite['.$index.']', '');

				if($eForecast->exists() and $eForecast['hidden']) {
					$content .= \main\DesignUi::getCallout('info', s("Vous avez retiré {plant} {unit} du prévisionnel {season}. Un prix saisi l'y remet.", ['plant' => encode($ePlant['name']), 'unit' => $unitName, 'season' => $season]));
				} else {
					$content .= \main\DesignUi::getCallout('info', s("Indiquez des prix moyens qui vaudront pour toutes les séries {plant} {unit} en {season} et serviront au calcul de votre prévisionnel financier.", ['plant' => \entry\IntentionUi::of(encode($ePlant['name']), lower: FALSE), 'unit' => $unitName, 'season' => $season]));
				}

				$content .= $forecastUi->getPlantCard($eStructure, $form, $eForecast, TRUE, $index);

			$content .= '</fieldset>';

			$summaries[$unit] = $this->getForecastSummary($eStructure, $eForecast);
			$summary .= '<span data-unit="'.$unit.'"'.($main ? '' : ' class="hide"').'>'.$summaries[$unit].'</span>';

		}

		// Sans aucun prix enregistré, la section fermée ne montre que son titre
		if(implode('', $summaries) === '') {
			$summary = '';
		}

		$content .= \main\DesignUi::getCallout('info', '', 'series-write-forecast-season hide', ['data-text' => s("Enregistrez la série, puis rouvrez-la pour fixer les prix de {season}.", ['season' => '{season}'])]);

		// La saison suit le champ du formulaire avant l'enregistrement (SeriesForecast.refresh())
		$head = \main\DesignUi::getFoldHead('<span class="series-write-forecast-title" data-text="'.encode(s("Prix de vente {value}", '{season}')).'">'.s("Prix de vente {value}", $season).'</span>', class: 'mb-0');

		$body = ($summary === '') ? '' : '<div class="util-fold-summary">'.$summary.'</div>';
		$body .= '<div class="util-fold-content">'.$content.'</div>';

		return $form->rubricFieldset($head, $body, attributes: [
			'class' => 'util-fold series-write-forecast'.($open ? ' util-fold-open' : ''),
			'data-form-fold' => '',
			'data-series-forecast' => $index,
		] + ($open ? ['onrender' => 'Series.focusPlant(this)'] : []));

	}

	// Les prix enregistrés de la ligne, que la section repliée montre ; rien pour une ligne sans prix ou retirée
	protected function getForecastSummary(\structure\Structure $eStructure, \plant\Forecast $eForecast): string {

		$unit = \product\UnitUi::getSingular($eForecast['unit'], short: TRUE);
		$prices = [];

		if($eForecast['privatePrice'] !== NULL) {
			$prices[] = s("{value} aux particuliers", \util\TextUi::number($eForecast['privatePrice'], 2).' '.\plant\ForecastUi::getPriceUnit($eStructure, 'private', $unit));
		}

		if($eForecast['proPrice'] !== NULL) {
			$prices[] = s("{value} aux professionnels", \util\TextUi::number($eForecast['proPrice'], 2).' '.\plant\ForecastUi::getPriceUnit($eStructure, 'pro', $unit));
		}

		return implode(', ', $prices);

	}

	// La recherche qui remplace l'espèce d'une production, fermée tant qu'on ne clique pas « Changer d'espèce »
	// `$production`, la production enregistrée que le bloc rend : une production de la série, ou de l'itinéraire
	protected function getChangePlantField(\util\FormUi $form, Cultivation $eCultivation, int $index, int $production): string {

		$h = '<div id="series-change-plant-'.$index.'" class="series-write-add-field hide" data-series-change-plant data-cultivation="'.$production.'" data-index="'.$index.'">';
			$h .= $form->dynamicField($eCultivation, 'plant', function($d) use($index) {
				$d->placeholder = s("Rechercher une espèce");
				$d->name = 'changePlant['.$index.']';
				$d->autocompleteDispatch = '#series-change-plant-'.$index;
				$d->autocompleteDefault = new \plant\Plant();
				$d->autocompleteWidth = 'group';
			});
			$h .= '<a class="btn btn-sm btn-outline-primary" data-series-change-plant-cancel>'.s("Annuler").'</a>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * La création depuis un itinéraire, sur l'écran de la création depuis une espèce (createFromPlant()), dont elle
	 * reprend l'identifiant de formulaire : chaque production de l'itinéraire a sa frise, ouverte sur les semaines
	 * de l'itinéraire (CultivationLib::prepareFromSequence()), et ses interventions suivent l'implantation choisie
	 * (SeriesLib::prepareFlows()). Le cycle est celui de l'itinéraire, et une production ne s'y ajoute pas : chacune
	 * porte l'espèce de l'itinéraire dont elle vient (`crop[n]`), que SeriesLib::prepareCreate() exige.
	 */
	public function createFromSequence(\structure\Structure $eStructure, int $season, \sequence\Sequence $eSequence, \Collection $cCultivation, \Collection $cFlow, array $events, \Collection $cAction): \Panel {

		$eSeries = $cCultivation->first()['series']->merge([
			'name' => $eSequence['name'],
			'nameDefault' => $eSequence['name'],
			'nameAuto' => TRUE
		]);

		$form = new \util\FormUi(['columns' => 1]);

		$h = $form->openAjax('/series/series:doCreate?season='.$season.'&structure='.$eStructure['id'], ['id' => 'series-create-plant']);

		$h .= $form->hidden('structure', $eStructure['id']);
		$h .= $form->hidden('sequence', $eSequence['id']);

		$h .= $this->getCreateSeasonWarnings($eStructure, $season);

		$h .= \main\DesignUi::getCallout('info', s("Cette série est initialisée à partir de l'itinéraire technique {name}, dont elle copie les interventions. Modifier ensuite l'itinéraire technique ne changera pas cette série.", ['name' => \sequence\SequenceUi::link($eSequence)]));

		$h .= '<div id="series-create-plant-list" data-cycle="'.$eSeries['cycle'].'">';

			$index = 0;

			foreach($cCultivation as $eCultivation) {

				$h .= $form->hidden('crop['.$index.']', $eCultivation['crop']);
				$h .= $this->addFromPlant($eSeries, $eCultivation, $eCultivation['plant'], $index, $cAction, $form);

				$index++;

			}

		$h .= '</div>';

		$h .= $this->getCreateMissing(replace: TRUE);

		$h .= $this->getSeriesLayout($form, $eSeries, [
			'name',
			'season',
			'mode',
			// Le cycle est celui de l'itinéraire, il se lit sans se choisir
			\util\FormUi::html($form->group(self::p('cycle')->label, self::p('cycle')->values[$eSeries['cycle']], attributes: ['for' => FALSE])),
			...(($eSeries['cycle'] === Series::PERENNIAL) ? ['perennialLifetime'] : []),
		], $this->getNameSeasonCallbacks($eStructure, $eSeries));

		// Les interventions suivent l'implantation de leur production : le rappel est recalculé quand une tuile la déplace
		if($cFlow->notEmpty()) {
			$h .= '<h3>'.s("Rappel des interventions").'</h3>';
			$h .= '<div id="series-create-tasks" data-sequence="'.$eSequence['id'].'" onrender="Series.watchTasksFromSequence(this)">';
				$h .= $this->getTasksFromSequence($season, $eSequence, $events);
			$h .= '</div>';
		}

		$h .= '<div class="series-submit">';
			$h .= $form->group(
				content: $form->submit(s("Créer la série"))
			);
		$h .= '</div>';

		$h .= $form->close();

		return new \Panel(
			id: 'panel-series-create',
			title: s("Ajouter une série"),
			documentTitle: s("Ajouter une série pour {name}", ['name' => $eStructure['name']]),
			body: $h,
			width: \Panel::RECORD,
			attributes: ['class' => 'panel-series-create']
		);

	}

	public function getTasksFromSequence(int $season, \sequence\Sequence $eSequence, array $events): string {
		return new \sequence\FlowUi()->getTimeline($eSequence, $events, FALSE, ($eSequence['cycle'] === \sequence\Sequence::ANNUAL) ? $season : NULL);
	}

	/**
	 * La série et ses productions sur le même écran que la création depuis une espèce (createFromPlant()), dont
	 * il reprend l'identifiant de formulaire : les écoutes de series.js et seriesWrite.js le visent. Une
	 * production existante porte son identifiant (`cultivation[n]`), une production retirée de l'écran part
	 * à « Enregistrer » (SeriesLib::prepareUpdate()).
	 */
	public function update(Series $eSeries, bool $add, int $focus = 0, bool $forecast = FALSE): \Panel {

		$eSeries->expects(['structure', 'cycle', 'season', 'use', 'perennialStatus', 'cAction', 'cCultivation', 'cPlace']);

		$form = new \util\FormUi(['columns' => 1]);

		$h = $form->hidden('structure', $eSeries['structure']);
		$h .= $form->hidden('id', $eSeries['id']);
		$h .= $form->hidden('index', $eSeries['cCultivation']->count() - 1);

		// « Retirer » ne s'affiche qu'à partir de deux productions, compté dans le navigateur comme après un ajout
		// Ce qui est propre à la série vit dans le corps du panneau, que Lime repeint à chaque ouverture, et pas sur le
		// formulaire qui l'enveloppe, que Lime.Panel.dialog() garde tel quel quand le même panneau se rouvre
		$h .= '<div id="series-create-plant-list" '.attrs([
			'data-cycle' => $eSeries['cycle'],
			'data-cultivations' => implode(' ', $eSeries['cCultivation']->getIds()),
			// La surface assolée, que Series.updateArea() garde pour mesure des variétés tant que l'utilisation du sol ne change pas
			'data-placed-area' => $eSeries['area'],
			'data-placed-length' => $eSeries['length'],
			'data-placed-alley-width' => $eSeries['alleyWidth'],
			'data-confirm-remove' => s("Vous allez supprimer de la série les productions retirées, avec leurs interventions et leurs récoltes. Enregistrer quand même ?"),
			'onrender' => 'Series.showOrHideDeletePlant()',
		]).'>';

			$index = 0;

			foreach($eSeries['cCultivation'] as $eCultivation) {
				$h .= $this->addFromPlant($eSeries, $eCultivation, $eCultivation['plant'], $index, $eSeries['cAction'], $form, focus: ($eCultivation['id'] === $focus), forecast: $forecast);
				$index++;
			}

		$h .= '</div>';

		$h .= '<div id="series-add-plant" class="series-write-add" '.($add ? 'onrender="Series.openAddPlant()"' : '').'>';
			$h .= '<a class="btn btn-outline-primary" data-series-add-open>'.\Asset::icon('plus-circle').' '.s("Ajouter une production").'</a>';
			$h .= '<div class="series-write-add-field hide" data-series-add-field>';
				$h .= $form->dynamicField(new Cultivation(['structure' => $eSeries['structure']]), 'plant', function($d) {
					$d->placeholder = s("Rechercher une espèce");
					$d->name = 'newPlant';
					$d->autocompleteDispatch = '#series-add-plant';
					$d->autocompleteDefault = new \plant\Plant();
					$d->autocompleteWidth = 'group';
				});
				$h .= '<a class="btn btn-outline-primary" data-series-add-cancel>'.s("Annuler").'</a>';
			$h .= '</div>';
		$h .= '</div>';

		$h .= $this->getCreateMissing(replace: FALSE);

		// Une pérenne garde sa saison, que l'ajout d'une production lit dans le formulaire
		if($eSeries->acceptSeason()) {
			$fields = ['name', 'season'];
		} else {
			$fields = [
				'name',
				\util\FormUi::html($form->hidden('season', $eSeries['season'])),
			];
		}

		$fields[] = 'mode';

		if($eSeries['cycle'] === Series::PERENNIAL and $eSeries['perennialStatus'] !== Series::CONTINUED) {
			$fields[] = 'perennialLifetime';
		}

		$h .= $this->getSeriesLayout($form, $eSeries, $fields, $this->getNameSeasonCallbacks($eSeries['structure'], $eSeries, create: FALSE) + [
			// Series.updateArea() reste sur le conteneur, par le describer : chaque option ne porte que l'avertissement
			'use' => function(\PropertyDescriber $d) use($eSeries) {
				$d->field = 'segments';
				$d->attributes['data-use-was'] = $eSeries['use'];
				$d->attributes['callbackRadioAttributes'] = fn() => ['onchange' => 'Series.refreshUpdateUse(this)'];
				$d->after = $this->getUseWarning($eSeries);
			},
		]);

		return new \Panel(
			id: 'panel-series-create',
			title: s("Modifier la série"),
			subTitle: self::getPanelHeader($eSeries),
			dialogOpen: $form->openAjax('/series/series:doUpdate', ['id' => 'series-create-plant', 'class' => 'panel-dialog']),
			dialogClose: $form->close(),
			body: $h,
			footer: $form->submit(s("Enregistrer")),
			width: \Panel::RECORD,
			attributes: ['class' => 'panel-series-create']
		);

	}

	/**
	 * Le bloc de la série, à la création comme à la modification : ses premiers champs, propres à chaque formulaire,
	 * puis sa surface, chaque libellé à côté de son champ. Le formulaire reste en une colonne pour les productions
	 * au-dessus, d'où form-columns posé sur la seule carte. `$callbacks` l'emporte sur les describers communs.
	 */
	protected function getSeriesLayout(\util\FormUi $form, Series $eSeries, array $fields, array $callbacks): string {

		// L'objectif est celui de l'utilisation choisie, l'autre reste caché
		array_push($fields,
			'use',
			'areaTarget',
			'lengthTarget',
			\util\FormUi::row(['bedWidth', 'alleyWidth'], s("Planche"), after: \structure\StructureUi::getAlleyWarning(), attributes: [
				'class' => ($eSeries['use'] === Series::BED) ? '' : 'hide',
				'data-series-bed' => TRUE,
			], columns: 2),
		);

		return $form->layout($eSeries, [
			[
				'title' => s("Série"),
				'attributes' => ['class' => 'form-columns form-columns-33 form-columns-xs'],
				'fields' => $fields,
			],
		], $callbacks + [
			'mode' => self::getModeSegments(...),
			'use' => fn(\PropertyDescriber $d) => $d->field = 'segments',
			// Le recalcul de la surface appartient à ce formulaire, qui porte l'utilisation du sol, la planche et les
			// productions qu'il met à jour. Le describer le poserait aussi dans la bulle de l'objectif (FormUi::quick()),
			// qui ne porte que le champ, et dans la calculatrice de densité, qui calcule par ToolboxCalculator
			'areaTarget' => function(\PropertyDescriber $d) use($eSeries) {
				$d->group = ($eSeries['use'] === Series::BLOCK) ? [] : ['class' => 'hide'];
				$d->attributes['oninput'] = 'Series.updateArea(this)';
			},
			'lengthTarget' => function(\PropertyDescriber $d) use($eSeries) {
				$d->group = ($eSeries['use'] === Series::BED) ? [] : ['class' => 'hide'];
				$d->attributes['oninput'] = 'Series.updateArea(this)';
			},
			// Sous le libellé « Planche », chaque largeur garde ce qui la distingue de l'autre
			'bedWidth' => function(\PropertyDescriber $d) {
				$d->label = s("Largeur travaillée");
				$d->attributes['oninput'] = 'Series.updateArea(this)';
			},
			'alleyWidth' => function(\PropertyDescriber $d) {
				$d->label = s("Passe-pied");
				$d->labelAfter = NULL;
				$d->attributes['oninput'] = 'Series.updateArea(this)';
			},
		]);

	}

	// Ce que perd la série si son utilisation du sol change, affiché quand on la change
	protected function getUseWarning(Series $eSeries): string {

		$infos = [];

		if($eSeries['cPlace']->notEmpty()) {
			$infos[] = s("l'assolement de la série sera remis à zéro");
		}

		$reset = $eSeries['cCultivation']->reduce(fn($eCultivation, $n) => (
			(
				($eSeries['use'] === Series::BED and $eCultivation['rows'] !== NULL) or
				($eSeries['use'] === Series::BLOCK and $eCultivation['rowSpacing'] !== NULL)
			)
				? 1 : 0) + $n, 0);

		if($reset) {
			$infos[] = p("les informations concernant la densité de la culture seront réinitialisées et vous devrez les saisir à nouveau", "les informations concernant la densité des cultures seront réinitialisées et vous devrez les saisir à nouveau", $eSeries['plants']);
		}

		if($infos === []) {
			return '';
		}

		return \util\FormUi::info(s("Avec cette nouvelle utilisation du sol, {value}.", implode(', ', $infos)), 'series-update-use-warning hide');

	}

	public function updateComment(Series $eSeries): \Panel {

		$form = new \util\FormUi();

		$h = '';

		$h .= $form->openAjax('/series/series:doUpdateComment');

			$h .= $form->hidden('structure', $eSeries['structure']);
			$h .= $form->hidden('id', $eSeries['id']);
			$h .= $form->dynamicField($eSeries, 'comment');
			$h .= \main\DesignUi::getActionBar(
				$form->submit(s("Enregistrer")),
				($eSeries['comment'] !== NULL) ? '<a data-ajax="/series/series:doUpdateComment" post-structure="'.$eSeries['structure']['id'].'" post-id="'.$eSeries['id'].'" post-comment="" data-confirm="'.s("Supprimer le commentaire ?").'" class="btn btn-outline-primary">'.s("Supprimer").'</a>' : '',
				'mt-1'
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-series-update',
			title: s("Commentaire de la série"),
			body: $h,
		);

	}

	public function updateSeason(\structure\Structure $eStructure, \Collection $cSeries): \Panel {

		$form = new \util\FormUi();

		$eSeriesFirst = $cSeries->first();
		$eSeriesFirst['structure'] = $eStructure; // Pour avoir la première et la dernière saison de la ferme

		$h = \main\DesignUi::getWeigh(
			'info',
			'calendar-range',
			p("Modifier la saison de la série", "Modifier la saison des {value} séries", $cSeries->count()),
			NULL,
			[
				['icon' => 'arrow-left-right', 'text' => p("<b>La série</b> sera déplacée sur la nouvelle saison, sans être dupliquée.", "<b>Les {value} séries</b> seront déplacées sur la nouvelle saison, sans être dupliquées.", $cSeries->count())]
			],
			[s("Les dates des interventions ne changent pas, et se décalent à la main si besoin.")],
			TRUE
		);

		$h .= $form->hidden('structure', $eStructure);
		$h .= $this->getSeriesField($form, $cSeries);
		$h .= $form->dynamicGroup($eSeriesFirst, 'season', function($d) {
			$d->label = s("Nouvelle saison");
		});

		return new \Panel(
			id: 'panel-series-update',
			title: s("Déplacer les séries sur une autre saison"),
			dialogOpen: $form->openAjax('/series/series:doUpdateSeasonCollection', ['class' => 'panel-dialog']),
			dialogClose: $form->close(),
			body: $h,
			footer: $form->submit(s("Modifier la saison"), ['data-waiter' => s("Modification en cours...")])
		);

	}

	public function closeCollection(\structure\Structure $eStructure, \Collection $cSeries): \Panel {

		$form = new \util\FormUi();

		$h = $form->hidden('structure', $eStructure);
		$h .= ($cSeries->count() === 1) ?
			$this->closeOne($form, $eStructure, $cSeries->first()) :
			$this->closeLot($form, $eStructure, $cSeries);

		return new \Panel(
			id: 'panel-series-close',
			title: p("Clôturer la série", "Clôturer {value} séries", $cSeries->count()),
			dialogOpen: $form->openAjax('/series/series:doCloseCollection', ['class' => 'panel-dialog']),
			dialogClose: $form->close(),
			body: $h,
			footer: $form->submit(p("Clôturer la série", "Clôturer les {value} séries", $cSeries->count()), ['data-waiter' => s("Clôture en cours...")])
		);

	}

	public function numberCollection(\structure\Structure $eStructure, \Collection $cSeries, array $numbering): \Panel {

		\Asset::lib('util', 'Sortable-1.11.0.js');

		$form = new \util\FormUi();

		$h = $form->hidden('structure', $eStructure);
		$h .= '<table class="tbody-even series-number" onrender="Series.initNumber(this)">';

			$h .= '<thead><tr>';
				$h .= '<th class="td-min-content"></th>';
				$h .= '<th class="td-min-content">'.s("Semaine").'</th>';
				$h .= '<th class="hide-xs-down">'.s("Nom actuel").'</th>';
				$h .= '<th>'.s("Nouveau nom").'</th>';
			$h .= '</tr></thead>';

			foreach($numbering as $bareName => $cSeriesGroup) {

				$h .= '<tbody class="tbody-group tbody-group-head">';
					$h .= '<tr class="tr-title"><td colspan="4">'.encode($bareName).' '.\main\DesignUi::getCounter($cSeriesGroup->count()).'</td></tr>';
				$h .= '</tbody>';

				$h .= '<tbody class="tbody-group-sub" data-number-group>';

					$rank = 0;

					foreach($cSeriesGroup as $eSeries) {

						$rank++;

						$eCultivationFirst = $eSeries['eCultivationFirst'];

						$h .= '<tr class="tr-sub">';
							$h .= '<td class="td-min-content">'.$form->hidden('ids[]', $eSeries).\main\DesignUi::getDragHandle().'</td>';
							$h .= '<td class="td-min-content util-annotation">'.($eCultivationFirst->empty() ? s("Sans semaine") : s("s{value}", week_number($eCultivationFirst->getStartWeek($eSeries['season'])))).'</td>';
							$h .= '<td class="hide-xs-down">'.encode($eSeries['name']).'</td>';
							$h .= '<td data-wrapper="name['.$eSeries['id'].']">'.$form->text('name['.$eSeries['id'].']', $bareName.' '.$rank, ['data-bare' => $bareName]).'</td>';
						$h .= '</tr>';

					}

				$h .= '</tbody>';

			}

		$h .= '</table>';

		$footer = $form->submit(s("Numéroter ces {value} séries", $cSeries->count()), [
			'data-waiter' => s("Enregistrement en cours..."),
			'data-label-number' => s("Numéroter ces {value} séries", $cSeries->count()),
			'data-label-rename' => s("Renommer ces {value} séries", $cSeries->count()),
		]);

		$footer .= ' '.$form->button(s("Enlever la numérotation"), [
			'class' => 'btn btn-outline-primary',
			'data-action' => 'series-number-toggle',
			'data-label-remove' => s("Enlever la numérotation"),
			'data-label-restore' => s("Remettre la numérotation"),
		]);

		return new \Panel(
			id: 'panel-series-number',
			title: s("Numéroter {value} séries", $cSeries->count()),
			dialogOpen: $form->openAjax('/series/series:doNumberCollection', ['class' => 'panel-dialog']),
			dialogClose: $form->close(),
			body: $h,
			footer: $footer
		);

	}

	protected function closeOne(\util\FormUi $form, \structure\Structure $eStructure, Series $eSeries): string {

		$harvested = array_filter($eSeries['cCultivation']->makeArray(fn($eCultivation) => new CultivationUi()->getHarvestedByUnits($eCultivation)));

		$h = $form->hidden('ids[]', $eSeries);

		$title = self::link($eSeries, newTab: TRUE);
		foreach($eSeries['cCultivation'] as $eCultivation) {
			$title .= ' '.\sequence\CropUi::start($eCultivation, \work\WorkSetting::getMainActions($eStructure));
		}

		$h .= \main\DesignUi::getTitle('h3', $title);

		if($harvested) {
			$h .= $form->group(s("Récolté"), implode('<br/>', $harvested));
		}

		$h .= $form->group(
			s("Comment s'est passée la série ?"),
			'<div class="series-close-outcome util-filter-options-field">'.$this->getOutcomeRadios($form, $eSeries).'</div>',
			['data-wrapper' => 'outcome['.$eSeries['id'].']']
		);

		$h .= $form->dynamicGroup($eSeries, 'comment['.$eSeries['id'].']', function(\PropertyDescriber $d) {
			$d->label = s("Commentaire sur la série");
			$d->placeholder = s("Ce qui a marché, ce qui a manqué");
		});

		return $h;

	}

	protected function getOutcomeRadios(\util\FormUi $form, Series $eSeries): string {

		$outcomes = [];

		foreach(self::p('outcome')->values as $outcome => $label) {
			$outcomes[$outcome] = '<span class="series-close-choice">'.self::getOutcomeIcon($outcome).'<small>'.$label.'</small></span>';
		}

		return $form->radios('outcome['.$eSeries['id'].']', $outcomes, NULL, [
			'placeholder' => '<span class="series-close-choice">'.\Asset::icon('dash-lg').'<small>'.s("Sans avis").'</small></span>',
		]);

	}

	protected function closeLot(\util\FormUi $form, \structure\Structure $eStructure, \Collection $cSeries): string {

		$filled = 0;
		$harvested = [];

		foreach($cSeries as $eSeries) {
			$harvested[$eSeries['id']] = [];
			foreach($eSeries['cCultivation'] as $eCultivation) {
				$harvested[$eSeries['id']][] = new CultivationUi()->getHarvestedByUnits($eCultivation, $filled);
			}
			$harvested[$eSeries['id']] = array_filter($harvested[$eSeries['id']]);
		}

		$h = '<div class="util-table util-table-bordered series-close-lot'.($filled > 0 ? ' series-close-lot-harvested' : '').'">';

			$h .= '<div class="util-table-head">';
				$h .= '<div>'.s("Série").'</div>';
				$h .= '<div></div>';
				if($filled > 0) {
					$h .= '<div class="text-end">'.s("Récolté").'</div>';
				}
				$h .= '<div class="text-center series-close-lot-outcome">'.self::p('outcome')->label.'</div>';
			$h .= '</div>';

			foreach($cSeries as $eSeries) {

				$h .= '<div class="util-table-row">';
					$h .= '<div>';
						$h .= $form->hidden('ids[]', $eSeries);
						$h .= self::link($eSeries, newTab: TRUE);
						foreach($eSeries['cCultivation'] as $eCultivation) {
							$h .= ' '.\sequence\CropUi::start($eCultivation, \work\WorkSetting::getMainActions($eStructure));
						}
					$h .= '</div>';
					$h .= '<div class="series-close-lot-note">';
						$h .= '<button type="button" class="btn btn-sm btn-outline-primary" data-action="series-close-note">'.\Asset::icon('pencil').' '.s("Ajouter une note").'</button>';
					$h .= '</div>';
					if($filled > 0) {
						$h .= '<div class="text-end">'.implode('<br/>', $harvested[$eSeries['id']]).'</div>';
					}
					$h .= '<div class="series-close-lot-outcome series-close-outcome util-filter-options-field" data-wrapper="outcome['.$eSeries['id'].']">';
						$h .= $this->getOutcomeRadios($form, $eSeries);
					$h .= '</div>';
					$h .= '<div class="series-close-lot-comment hide">';
						// Sous la ligne d'une série, l'éditeur n'a pas à se présenter : la ligne et son bouton disent déjà ce qu'on y écrit
						$h .= $form->dynamicField($eSeries, 'comment['.$eSeries['id'].']', function(\PropertyDescriber $d) {
							$d->placeholder = s("Commentaire sur la série");
							$d->options = ['intro' => FALSE];
						});
					$h .= '</div>';
				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	public function createSequence(Series $eSeries, \Collection $cCultivation, \Collection $cTaskMetadata): \Panel {

		$form = new \util\FormUi();

		$eSequence = new \sequence\Sequence([
			'name' => $eSeries['name']
		]);

		$h = '<div class="util-block-info">';
			$h .= '<p>'.s("Vous vous apprêtez à créer un itinéraire technique à partir de la série {name}.", ['name' => '<b>'.encode($eSeries['name']).'</b>']).'</p>';
		$h .= '</div>';

		$h .= $form->openAjax('/series/series:doCreateSequence');
			$h .= $form->hidden('structure', $eSeries['structure']);
			$h .= $form->hidden('id', $eSeries['id']);
			$h .= $form->dynamicGroup($eSequence, 'name');
			
			$cultivations = '';

			foreach($cCultivation as $eCultivation) {

				$ePlant = $eCultivation['plant'];

				$cultivations .= '<div class="crop-item mb-1">';
					$cultivations .= '<div class="crop-item-header">';

						$cultivations .= '<div class="crop-item-title">';
							$cultivations .= \plant\PlantUi::getVignette($ePlant, '3rem').' ';
							$cultivations .= '<h2>';
								$cultivations .= \plant\PlantUi::link($ePlant);
								$cultivations .= \sequence\CropUi::start($eCultivation, \work\WorkSetting::getMainActions($eSeries['structure']), fontSize: '0.7em');
							$cultivations .= '</h2>';
						$cultivations .= '</div>';

						$cultivations .= new \sequence\CropUi()->getVarieties($eCultivation, $eCultivation['cSlice']);

					$cultivations .= '</div>';

					$cultivations .= '<div class="crop-item-presentation">';
						$cultivations .= new CultivationUi()->getPresentation($eSeries, $eCultivation, withYields: FALSE);
					$cultivations .= '</div>';

				$cultivations .= '</div>';

			}

			$h .= $form->group(
				p("Production", "Productions", $cCultivation->count()),
				$cultivations
			);

			if($cTaskMetadata->notEmpty()) {

				$cAction = $cTaskMetadata
					->getColumnCollection('action')
					->sort('name');

				$h .= $form->group(
					s("Interventions à conserver dans l'itinéraire technique").\util\FormUi::info(s("Les interventions de semis, plantation et récolte sont toujours conservées.")),
					$form->checkboxes('actions[]', $cAction, $cAction)
				);

			}

			$h .= $form->group(
				content: $form->submit(s("Créer un itinéraire technique"), ['data-waiter' => s("Création en cours"), 'data-confirm' => s("Vous allez créer un itinéraire technique à partir d'une série, voulez-vous continuer ?")])
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-series-create-sequence',
			title: s("Créer un itinéraire technique à partir d'une série"),
			body: $h,
		);

	}

	/**
	 * Dupliquer une ou plusieurs séries. Sous l'axe des semaines, chaque copie montre la frise du plan de culture de sa
	 * série, une par culture, décalée du nombre de semaines de son champ, après le nom ; la croix à droite la retire
	 * (seriesDuplicate.js). Une série prend jusqu'à SeriesSetting::DUPLICATE_LIMIT copies, chacune avec son décalage, borné
	 * par SeriesSetting::DUPLICATE_INTERVAL : au-delà, on change plutôt de saison. Plusieurs séries se copient une fois
	 * chacune, sans décalage (décidé le 2026-12-10) : la grille perd alors la colonne du décalage et celle de la croix. Le
	 * nom et le décalage de la copie n partent en `name[série][n]` et `taskInterval[série][n]`, numérotés sans trou. Une
	 * phrase au-dessus du bouton redit ce qui part, le nombre de séries ou de copies et la saison.
	 *
	 * @param \Collection $ccCultivation Les cultures de chaque série, par série (CultivationLib::getForDuplicate())
	 * @param array $weekMonths L'axe, semaine => mois (SeriesLib::getDuplicateWeekMonths())
	 * @param array $weekWindow La part de l'axe montrée à l'ouverture (SeriesLib::getDuplicateWindow())
	 * @param int $copiesMax Les copies qu'on peut demander pour chaque série (SeriesLib::getDuplicateCopiesMax())
	 * @param ?int $season La saison choisie à l'ouverture, celle des séries sans elle
	 */
	public function duplicate(\structure\Structure $eStructure, \Collection $cSeries, \Collection $cTaskMetadata, bool $hasPlaces, \Collection $ccCultivation, array $weekMonths, array $weekWindow, int $copiesMax, ?int $season = NULL): \Panel {

		\Asset::js('series', 'seriesDuplicate.js');
		\Asset::css('series', 'seriesWrite.css');
		\Asset::css('series', 'seriesPlan.css');
		\Asset::css('series', 'cultivation.css');

		$form = new \util\FormUi();

		$eSeriesFirst = $cSeries->first();
		$eSeriesFirst['structure'] = $eStructure; // Pour avoir la première et la dernière saison de la ferme
		$eSeriesSeason = new Series(['structure' => $eStructure, 'season' => $season ?? $eSeriesFirst['season']]);

		$many = ($cSeries->count() > 1);

		$h = '';

		if($cSeries->count() > 5) {
			$h = \main\DesignUi::getCallout('info', s("Vous allez agir sur un grand nombre de séries simultanément, soyez vigilant avant de valider votre modification !"));
		}

		$texts = [
			'week' => s("s{value}", ['value' => '{value}']),
			'weekYear' => s("s{week}, {year}", ['week' => '{week}', 'year' => '{year}']),
			'year' => s("1 an"),
			'years' => s("{value} ans", ['value' => '{value}']),
			'weekOne' => s("1 semaine"),
			'weeks' => s("{value} semaines", ['value' => '{value}']),
			'after' => s("{years} après l'original", ['years' => '{years}']),
			'afterPlus' => s("{years} et {weeks} après l'original", ['years' => '{years}', 'weeks' => '{weeks}']),
			'afterMinus' => s("{years} après l'original, moins {weeks}", ['years' => '{years}', 'weeks' => '{weeks}']),
			'before' => s("{years} avant l'original", ['years' => '{years}']),
			'beforeMinus' => s("{years} et {weeks} avant l'original", ['years' => '{years}', 'weeks' => '{weeks}']),
			'beforePlus' => s("{years} avant l'original, plus {weeks}", ['years' => '{years}', 'weeks' => '{weeks}']),
			'summary' => $many ?
				p("Vous dupliquez {value} série dans la saison {season}.", "Vous dupliquez {value} séries dans la saison {season}.", $cSeries->count(), ['season' => '{season}']) :
				s("Vous dupliquez cette série dans la saison {season}.", ['season' => '{season}']),
			'summaryCopies' => s("Vous dupliquez cette série en {value} copies dans la saison {season}.", ['value' => '{value}', 'season' => '{season}']),
		];

		$h .= $form->openAjax('/series/series:doDuplicate', [
			'id' => 'series-duplicate',
			'data-series-duplicate' => TRUE,
			'onrender' => 'SeriesDuplicate.start(this)',
			'data-interval' => json_encode(SeriesSetting::DUPLICATE_INTERVAL),
			'data-copies' => $copiesMax,
			'data-many' => $many ? '1' : '0',
			'data-weeks' => count($weekMonths),
			'data-window' => json_encode($weekWindow),
			'style' => '--series-duplicate-weeks: '.count($weekMonths).'; --series-duplicate-from: '.$weekWindow['from'].'; --series-duplicate-visible: '.($weekWindow['to'] - $weekWindow['from'] + 1),
			'data-season' => $eSeriesFirst['season'],
			'data-texts' => json_encode($texts),
		]);

			// Depuis le plan de culture, la duplication y rend la main : le plan se
			// recharge en ajax au lieu d'ouvrir la nouvelle série. L'origine vient du
			// lien qui a ouvert le panneau, jamais du Referer.
			$h .= $form->hidden('origin', GET('origin'));
			$h .= $form->hidden('structure', $eStructure);

			$h .= $form->dynamicGroup($eSeriesSeason, 'season', function(\PropertyDescriber $d) {
				$d->label = s("Dupliquer pour la saison");
				$d->attributes['data-series-duplicate-season'] = TRUE;
				$d->after = \util\FormUi::info(s("Lorsque vous dupliquez une série sur une saison différente, les interventions <i>Fait</i> sont replacées en <i>À faire</i>."), class: 'series-duplicate-season hide');
			});

			$h .= '<div class="series-duplicate-grid">';

				$h .= '<div class="series-duplicate-row series-duplicate-axis">';
					$h .= '<div></div>';
					if($many === FALSE) {
						$h .= '<div class="series-duplicate-shift-cell series-duplicate-shift-title">';
							$h .= '<div class="util-table-header hide-sm-down">'.s("Décaler la copie").'</div>';
						$h .= '</div>';
					}
					$h .= '<div class="series-duplicate-frises"><div class="series-duplicate-cultivation"><div></div><div class="cultivation-frise series-duplicate-window"><div class="series-duplicate-track">'.new CultivationUi()->getListSeason(new \map\Configuration(), $eSeriesFirst['season'], hasWeeks: TRUE, weekMonths: $weekMonths).'</div></div></div></div>';
					if($many === FALSE) {
						$h .= '<div></div>';
					}
				$h .= '</div>';

				foreach($cSeries as $eSeries) {
					$h .= $form->hidden('ids[]', $eSeries['id']);
				}

				// Les rangées qui portent des frises, sur le quadrillage du plan de culture, comme les lignes du plan sur le sien
				$h .= '<div class="series-duplicate-body">';

				$h .= '<div class="series-duplicate-lines series-duplicate-window"><div class="series-duplicate-track">'.new CultivationUi()->getListGrid(new \map\Configuration(), $eSeriesFirst['season'], hasWeeks: TRUE, weekMonths: $weekMonths).'</div></div>';

				if($many === FALSE) {

					$eSeries = $cSeries->first();
					$cCultivation = $ccCultivation[$eSeries['id']];

					$h .= '<div class="series-duplicate-row series-duplicate-original">';
						$h .= '<div class="series-duplicate-name"><span class="util-annotation">'.s("Original").'</span><br>'.SeriesUi::link($eSeries).'</div>';
						$h .= '<div></div>';
						$h .= $this->getDuplicateWeeks($eSeries, $cCultivation);
						$h .= $this->getDuplicateFrises($eSeries, $cCultivation, $weekMonths, FALSE, FALSE, tasks: FALSE);
						$h .= '<div></div>';
					$h .= '</div>';

				}

				$h .= '<div class="series-duplicate-copy" data-copy="0">';

					foreach($cSeries as $eSeries) {

						$cCultivation = $ccCultivation[$eSeries['id']];
						$name = $this->getDuplicateName($eSeries, 1);

						$h .= '<div class="series-duplicate-row series-duplicate-series" data-series="'.$eSeries['id'].'" data-season="'.$eSeries['season'].'" data-name="'.encode($eSeries['name']).'" data-field-name="name['.$eSeries['id'].']" data-field-interval="taskInterval['.$eSeries['id'].']" data-field-wrapper="series-'.$eSeries['id'].'">';

							$h .= '<div class="series-duplicate-name" data-wrapper="series-'.$eSeries['id'].'-0-name">';
								// Plusieurs séries : le nom de chaque copie se change aussi, sous la série qu'elle copie (décidé le 2026-12-16)
								if($many) {
									// Le décalage caché passe avant le libellé : Lime.Alert, qui n'écrit dans un form-control-label
									// que s'il ouvre le wrapper, met alors le refus du nom sous le champ, sans rien à aligner à côté
									$h .= $form->hidden('taskInterval['.$eSeries['id'].'][0]', 0, ['data-series-duplicate-field' => 'interval']);
									$h .= $this->getDuplicateNameField($form, 'name['.$eSeries['id'].'][0]', $name, Series::model()->getPropertyRange('name')[1], s("<prefix>Copie de</prefix> {value}", ['prefix' => '<span class="color-muted">', 'value' => SeriesUi::link($eSeries)]));
								} else {
									$h .= $this->getDuplicateNameField($form, 'name['.$eSeries['id'].'][0]', $name, Series::model()->getPropertyRange('name')[1]);
								}
							$h .= '</div>';

							if($many === FALSE) {
								$h .= $this->getDuplicateShift($form, 'taskInterval['.$eSeries['id'].'][0]', 'series-'.$eSeries['id'].'-0');
							}

							$h .= $this->getDuplicateWeeks($eSeries, $cCultivation, TRUE);

							$h .= $this->getDuplicateFrises($eSeries, $cCultivation, $weekMonths, TRUE, $many, tasks: FALSE);

							if($many === FALSE) {
								$h .= $this->getDuplicateRemove();
							}

						$h .= '</div>';

					}

				$h .= '</div>';

				$h .= '</div>';

				// L'année de production vaut pour toutes les copies d'une pérenne : elle se règle sous elles
				foreach($cSeries as $eSeries) {
					if($eSeries['cycle'] === Series::PERENNIAL) {
						$h .= '<div class="series-duplicate-row">';
							$h .= '<div class="series-duplicate-perennial-field">'.(($many) ? '<div>'.encode($eSeries['name']).'</div>' : '').$this->getPerennialSeasonField($form, $eSeries).'</div>';
						$h .= '</div>';
					}
				}

				if($many === FALSE and $copiesMax > 1) {
					$h .= '<div class="series-duplicate-row">';
						$h .= '<div class="series-duplicate-add"><a class="btn btn-sm btn-outline-primary" data-series-duplicate-add>'.\Asset::icon('plus-circle').' '.s("Ajouter une copie").'</a></div>';
					$h .= '</div>';
				}

			$h .= '</div>';

			// Une série sans intervention ni assolement n'a rien d'autre à copier que ses cultures : pas de cadre vide
			if($cTaskMetadata->notEmpty() or $hasPlaces) {

				$h .= $form->group(content: '<h3>'.s("Contenu").'</h3>');

				if($cTaskMetadata->notEmpty()) {

					// L'implantation se copie toujours (SeriesLib::getDuplicateActions())
					$h .= $this->getDuplicateActionsField($form, $cTaskMetadata->getColumnCollection('action'), [ACTION_SEMIS_PEPINIERE, ACTION_SEMIS_DIRECT, ACTION_PLANTATION]);

				}

				if($hasPlaces) {

					$h .= $form->group(
						s("Dupliquer l'assolement"),
						$form->yesNo('copyPlaces', FALSE)
					);

				}

			}

			if($hasPlaces === FALSE) {
				$h .= $form->hidden('copyPlaces', FALSE);
			}

			// La phrase part de $texts, que seriesDuplicate.js reprend quand la saison ou le nombre de copies change
			$h .= $form->group(content: '<div class="util-block-info" data-series-duplicate-summary>'.str_replace('{season}', $eSeriesSeason['season'], $texts['summary']).'</div>');

			$h .= $form->group(
				content: $form->submit(s("Dupliquer"), ['data-waiter' => s("Duplication en cours..."), 'data-confirm' => p("Vous allez dupliquer une série, voulez-vous continuer ?", "Vous allez dupliquer {value} séries, assurez-vous d'avoir bien vérifié votre formulaire. En dupliquant un grand nombre de séries par erreur, vous risquez de perdre le fil de votre plan de culture. Lancer la duplication ?", $cSeries->count())])
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-series-duplicate',
			title: $cSeries->count() === 1 ? s("Dupliquer une série") : s("Dupliquer des séries"),
			body: $h,
		);

	}

	/**
	 * Les interventions à copier : celles de `$locked`, des fqn d'actions toujours copiées, cochées, verrouillées et en
	 * tête dans cet ordre, celui de la frise, avant les cases libres rangées par nom. Le rond de chaque intervention est
	 * celui de sa pastille sur les frises. Une case verrouillée n'est pas postée : le Lib ajoute ces actions lui-même.
	 */
	public function getDuplicateActionsField(\util\FormUi $form, \Collection $cAction, array $locked): string {

		$rank = fn(\work\Action $eAction) => [
			in_array($eAction['fqn'], $locked, TRUE) ? array_search($eAction['fqn'], $locked, TRUE) : count($locked),
			$eAction['name'],
		];

		$cAction->sort(fn(\work\Action $eAction1, \work\Action $eAction2) => $rank($eAction1) <=> $rank($eAction2));

		return $form->group(
			s("Dupliquer les interventions"),
			$form->checkboxes('copyActions[]', $cAction, $cAction, [
				'columns' => 3,
				'callbackCheckboxContent' => fn($eAction) => '<span class="series-duplicate-action">'.\work\ActionUi::getCircle($eAction).encode($eAction['name']).'</span>',
				'callbackCheckboxAttributes' => fn($eAction) => in_array($eAction['fqn'], $locked, TRUE) ? ['disabled' => 'disabled'] : ['data-series-duplicate-action' => $eAction['id']]
			])
		);

	}

	/**
	 * Le nom proposé pour la copie de rang `$copy`, que seriesDuplicate.js écrit aussi pour chaque copie ajoutée : celui
	 * de la série, sans suffixe, quels que soient la saison et le nombre de copies. Un nom qui porte @copy y reçoit le
	 * rang de la copie.
	 */
	protected function getDuplicateName(Series $eSeries, int $copy): string {
		return str_replace('@copy', $copy, $eSeries['name']);
	}

	/**
	 * Le rang d'une copie et son nom. Un textarea, pour qu'un nom long passe à la ligne. Lime.Alert écrit le refus du nom
	 * dans le rang, son form-control-label : le champ reste sur la ligne du compteur. `$label`, quand il est donné,
	 * remplace le rang : à plusieurs séries, la série que la copie reprend (décidé le 2026-12-16).
	 */
	public function getDuplicateNameField(\util\FormUi $form, string $name, string $value, int $length, ?string $label = NULL): string {

		if($label === NULL) {
			$h = '<span class="util-annotation form-control-label">'.s("Copie {value}", '<span data-series-duplicate-rank>1</span>').'</span>';
		} else {
			$h = '<span class="form-control-label">'.$label.'</span>';
		}

		$h .= $form->textarea($name, $value, ['class' => 'series-duplicate-name-field', 'rows' => 1, 'maxlength' => $length, 'data-series-duplicate-field' => 'name']);

		return $h;

	}

	/**
	 * Le décalage d'une copie, en semaines, que le moins et le plus changent d'une semaine, posté sous `$name`
	 * (seriesDuplicate.js). Sur une autre saison, l'axe prend l'année de la copie et l'original s'y dessine aux mêmes
	 * semaines : la ligne sous le compteur dit alors l'écart entier, en années et en semaines. `$limit` invite à changer
	 * de saison aux bornes du décalage ; un itinéraire, sans saison, s'en passe. `$wrapper` reçoit le refus du décalage,
	 * que Lime.Alert écrit dans le form-control-label et que series.css montre sous la rangée.
	 */
	public function getDuplicateShift(\util\FormUi $form, string $name, ?string $wrapper = NULL, bool $limit = TRUE): string {

		$attributes = ['inputmode' => 'numeric', 'data-series-duplicate-field' => 'interval'];

		$h = '<div class="series-duplicate-shift-cell">';
			$h .= $form->inputGroup(
				'<button type="button" class="btn btn-secondary-light btn-only-icon" data-series-duplicate-step="-1">'.\Asset::icon('dash-lg').'</button>'.
				$form->number($name, 0, $attributes).
				$form->unit(s("sem.")).
				'<button type="button" class="btn btn-secondary-light btn-only-icon" data-series-duplicate-step="1">'.\Asset::icon('plus-lg').'</button>',
				['class' => 'input-group-count']
			);
			$h .= '<div class="util-annotation series-duplicate-distance hide" data-series-duplicate-distance></div>';
			if($limit) {
				$h .= \util\FormUi::info(s("Au-delà, changez de saison."), class: 'series-duplicate-limit hide');
			}
		$h .= '</div>';

		if($wrapper !== NULL) {
			$h = '<div class="series-duplicate-shift" data-wrapper="'.$wrapper.'">'.$h.'<div class="series-duplicate-refusal"><div class="form-control-label"></div></div></div>';
		}

		return $h;

	}

	public function getDuplicateRemove(): string {
		return '<div class="series-duplicate-remove"><a class="btn btn-sm btn-only-icon btn-outline-danger" data-series-duplicate-remove>'.\Asset::icon('x-lg').'</a></div>';
	}

	/**
	 * Les frises d'une série, une par culture avec la vignette de son espèce. Celle d'une copie est la frise d'une série
	 * à faire, décalée par seriesDuplicate.js : la récolte faite n'y est plus, ses interventions passent à faire, et les
	 * autres interventions de la culture s'y ajoutent en pastilles, celles d'une même semaine empilées, que le Contenu
	 * allume ou éteint. Sans `$tasks`, la frise s'en tient au semis, à la plantation et à la récolte, comme dans Dupliquer
	 * des séries (décidé le 2026-12-10). Plusieurs séries montrent l'original en gris sous leur copie.
	 */
	public function getDuplicateFrises(Series $eSeries, \Collection $cCultivation, array $weekMonths, bool $copy, bool $ghost, array $yearLabels = [], bool $tasks = TRUE): string {

		$uiCultivation = new CultivationUi();
		$weeks = array_flip(array_keys($weekMonths));
		// L'axe couvre chaque semaine d'intervention et de récolte des séries (SeriesLib::getDuplicateWeekMonths())
		$at = fn(string $week) => round(($weeks[$week] + 0.5) / count($weeks) * 100, 4).'%';

		$h = '<div class="series-duplicate-frises">';

			foreach($cCultivation as $eCultivation) {

				$timeline = fn(Cultivation $e, \Collection $cTask) => $uiCultivation->getTimeline($eSeries['structure'], $eSeries['season'], $eSeries, $e, $cTask, plan: TRUE, writable: FALSE, weekMonths: $weekMonths);

				$content = function(bool $moved) use ($copy, $tasks, $eCultivation, $timeline, $at): string {

					if($copy) {

						$eCultivationCopy = clone $eCultivation;
						$eCultivationCopy['harvestWeeks'] = NULL;

						$cTaskCopy = new \Collection();

						foreach($eCultivation['cTask'] as $eTask) {
							$eTaskCopy = clone $eTask;
							$eTaskCopy['plannedWeek'] = $this->getDuplicateTaskWeek($eTask, $moved);
							$eTaskCopy['doneWeek'] = NULL;
							$eTaskCopy['status'] = Task::TODO;
							$cTaskCopy[] = $eTaskCopy;
						}

						$content = $timeline($eCultivationCopy, $cTaskCopy);

					} else {
						$content = $timeline($eCultivation, $eCultivation['cTask']);
					}

					if($tasks === FALSE) {
						return $content;
					}

					// Les pastilles d'une même semaine s'empilent autour de la piste
					$byWeek = [];

					foreach($eCultivation['cTaskDuplicate'] as $eTask) {
						$byWeek[$this->getDuplicateTaskWeek($eTask, $moved)][] = $eTask;
					}

					$events = '';

					foreach($byWeek as $week => $list) {
						foreach($list as $position => $eTask) {
							$state = ($copy or $eTask['status'] === Task::TODO) ? ' series-plan-todo' : ' series-item-timeline-event-done';
							$events .= '<div class="series-item-timeline-event series-plan-step series-duplicate-task'.$state.'" data-series-duplicate-task="'.$eTask['action']['id'].'" style="--series-write-color: '.$eTask['action']['color'].'; --series-duplicate-stack: '.($position - (count($list) - 1) / 2).'; left: '.$at($week).'"></div>';
						}
					}

					// Les pastilles se rangent dans le dernier bloc de la frise, celui qui glisse avec la copie
					return preg_replace('/<\/div>$/', $events.'</div>', $content);

				};

				$h .= '<div class="series-duplicate-cultivation">';
					$h .= \plant\PlantUi::getVignette($eCultivation['plant'], '1.5rem');
					$h .= '<div class="cultivation-frise series-duplicate-frise series-duplicate-window">';
						$h .= '<div class="series-duplicate-track">';
							if($ghost) {
								$h .= '<div class="series-duplicate-ghost">'.$timeline($eCultivation, $eCultivation['cTask']).'</div>';
							}
							if($copy) {
								$h .= '<div class="series-duplicate-gap" data-start="'.(($eCultivation['cTask']->notEmpty()) ? $weeks[$eCultivation['cTask']->first()['doneWeek'] ?? $eCultivation['cTask']->first()['plannedWeek']] : 0).'"></div>';
							}
							foreach($this->getDuplicateVariants($eCultivation, $copy) as $moved) {
								$h .= '<div class="series-duplicate-move'.($moved ? ' hide' : '').'"'.($copy ? ' data-series-duplicate-move' : '').$this->getDuplicateVariantAttribute($eCultivation, $copy, $moved).'>';
									$h .= $content($moved);
									$h .= '<div class="series-marks series-duplicate-marks">'.$this->getDuplicateMarks($eSeries, $eCultivation, $at, $moved, $yearLabels).'</div>';
								$h .= '</div>';
							}
						$h .= '</div>';
					$h .= '</div>';
				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le numéro de semaine des semis et de la plantation d'une culture, précédé du rond de leur intervention.
	 * seriesDuplicate.js les récrit selon le décalage et la saison de la copie.
	 */
	protected function getDuplicateMarks(Series $eSeries, Cultivation $eCultivation, ?\Closure $at, bool $moved = FALSE, array $yearLabels = []): string {

		$h = '';
		$last = NULL;

		foreach($eCultivation['cTask'] as $eTask) {

			$week = $this->getDuplicateTaskWeek($eTask, $moved);

			// Deux étapes de la même semaine n'écrivent qu'un numéro ; sur la frise, deux numéros à moins de trois semaines
			// se recouvriraient : le second s'efface aussi
			$gap = ($at === NULL) ? 1 : 3;

			if($last !== NULL and strtotime($week) - strtotime($last) < $gap * 7 * 86400) {
				continue;
			}

			$last = $week;

			$h .= '<span class="series-marks-mark series-duplicate-mark"'.($at === NULL ? '' : ' style="left: '.$at($week).'"').'>';
				$h .= \work\ActionUi::getCircle($eTask['action']);
				$h .= '<span data-series-duplicate-week="'.$week.'">'.$this->getDuplicateWeekLabel($week, $eSeries['season'], $yearLabels).'</span>';
			$h .= '</span>';

		}

		return $h;

	}

	/**
	 * Au téléphone, les numéros de semaine ne tiennent pas sous la frise : ils s'écrivent sous le nom de la série, une
	 * ligne par culture dans l'ordre des frises qui suivent, qui portent la vignette de l'espèce. Une culture sans semis
	 * ni plantation n'a pas de ligne.
	 */
	public function getDuplicateWeeks(Series $eSeries, \Collection $cCultivation, bool $copy = FALSE, array $yearLabels = []): string {

		$h = '';

		foreach($cCultivation as $eCultivation) {
			foreach($this->getDuplicateVariants($eCultivation, $copy) as $moved) {

				$marks = $this->getDuplicateMarks($eSeries, $eCultivation, NULL, $moved, $yearLabels);

				if($marks !== '') {
					$h .= '<div class="series-duplicate-weeks'.($moved ? ' hide' : '').'"'.$this->getDuplicateVariantAttribute($eCultivation, $copy, $moved).'>'.$marks.'</div>';
				}

			}
		}

		return $h;

	}

	/**
	 * La semaine d'une étape dans la copie. Une copie déplacée, d'une saison ou d'un décalage, repart de la semaine
	 * prévue de chaque étape ; une copie laissée sur place garde la semaine où l'étape a été faite
	 * (SeriesLib::duplicateCollection()). Une étape sans semaine n'arrive pas jusqu'ici, ni d'une série
	 * (CultivationLib::getForDuplicate()) ni d'un itinéraire (CultivationLib::getForSequenceDuplicate()).
	 */
	protected function getDuplicateTaskWeek(Task $eTask, bool $moved): string {

		if($moved) {
			return $eTask['plannedWeek'] ?? $eTask['doneWeek'];
		} else {
			return $eTask['doneWeek'] ?? $eTask['plannedWeek'];
		}

	}

	/**
	 * Les copies d'une culture que l'aperçu dessine : sur place, puis déplacée quand une étape faite n'est pas à sa
	 * semaine prévue, seriesDuplicate.js montrant celle que le décalage désigne.
	 *
	 * @return bool[]
	 */
	protected function getDuplicateVariants(Cultivation $eCultivation, bool $copy): array {

		if($copy) {
			foreach([$eCultivation['cTask'], $eCultivation['cTaskDuplicate']] as $cTask) {
				foreach($cTask as $eTask) {
					if($this->getDuplicateTaskWeek($eTask, TRUE) !== $this->getDuplicateTaskWeek($eTask, FALSE)) {
						return [FALSE, TRUE];
					}
				}
			}
		}

		return [FALSE];

	}

	protected function getDuplicateVariantAttribute(Cultivation $eCultivation, bool $copy, bool $moved): string {

		if(count($this->getDuplicateVariants($eCultivation, $copy)) === 1) {
			return '';
		} else {
			return ' data-series-duplicate-moved="'.($moved ? '1' : '0').'"';
		}

	}

	// `$yearLabels` nomme les années d'un axe qui n'en porte pas de réelles, année => texte, comme celui d'un itinéraire
	protected function getDuplicateWeekLabel(string $week, int $season, array $yearLabels = []): string {

		[$year, $number] = array_map(intval(...), explode('-W', $week));

		if($year === $season) {
			return s("s{value}", $number);
		} else {
			return s("s{week}, {year}", ['week' => $number, 'year' => $yearLabels[$year] ?? $year]);
		}

	}

	// L'année de la culture où commence la copie, celle de la série dupliquée par défaut.
	protected function getPerennialSeasonField(\util\FormUi $form, Series $eSeries): string {

		$attributes = ['min' => 1];
		$append = '';

		if($eSeries['perennialLifetime'] !== NULL) {
			$attributes['max'] = $eSeries['perennialLifetime'];
			$append = $form->unit(p("sur {value} an", "sur {value} ans", $eSeries['perennialLifetime']));
		}

		$h = '<div data-wrapper="perennialSeason['.$eSeries['id'].']">';
			$h .= $form->inputGroup(
				$form->addon(s("Année de production de la copie")).
				$form->number('perennialSeason['.$eSeries['id'].']', $eSeries['perennialSeason'], $attributes).
				$append
			);
		$h .= '</div>';

		return $h;

	}

	protected function getSeriesField(\util\FormUi $form, \Collection $cSeries): string {

		if($cSeries->count() === 1) {

			$eSeries = $cSeries->first();

			$group = $form->hidden('ids[]', $eSeries['id']);
			$group .= SeriesUi::link($eSeries);

		} else {

			$group = '<ul>';

			foreach($cSeries as $eSeries) {

				$group .= '<li>';
					$group .= $form->hidden('ids[]', $eSeries['id']);
					$group .= SeriesUi::link($eSeries);
				$group .= '</li>';

			}

			$group .= '</ul>';

		}

		return $form->group(
			$cSeries->count() === 1 ? s("Série") : s("Séries"),
			$group
		);

	}

	/**
	 * Le nom et la saison, dans la rangée de layout() qui les pose côte à côte. Le nom suit les espèces de la série tant
	 * qu'on ne le tape pas ; celui d'une série existante a déjà été choisi. Chaque semaine du formulaire porte son
	 * année : changer de saison ne déplace aucune date. Tant qu'on ne la choisit pas, la frise la recalcule sur le
	 * premier début de récolte, à défaut sur l'implantation (SeriesWrite.updateSeason()). En modification, la saison est celle de la série : elle ne
	 * suit pas la frise, et aucun avertissement de saison passée ne s'affiche (getCreateSeasonWarnings()).
	 */
	protected function getNameSeasonCallbacks(\structure\Structure $eStructure, Series $eSeries, bool $create = TRUE): array {

		if($create) {
			$eSeries->expects(['nameAuto', 'nameDefault']);
		}

		$eConfiguration = $eStructure->conf(\map\Configuration::class);
		$seasons = $eConfiguration->getSeasons();

		// À la création, la saison que demande la frise au-delà de la dernière entre dans le sélecteur, et la phrase sous
		// la frise dit qu'elle s'ajoute (SeriesWrite.renderSeasonAdded())
		$add = ($create and $eSeries->canAddSeason());
		$texts = $add ? json_encode($this->getSeasonAddedTexts()) : NULL;

		return [
			'name' => function(\PropertyDescriber $d) use($create) {
				$d->attributes['data-auto'] = $create ? 'true' : 'false';
				$d->attributes['oninput'] = 'Series.changeNameAuto(this)';
			},
			'season' => function(\PropertyDescriber $d) use($seasons, $create, $add, $texts, $eConfiguration) {
				$d->field = fn(\util\FormUi $form, Series $e) => $form->select('season', array_combine($seasons, $seasons), $e['season'], [
					'required' => TRUE,
					'data-season-auto' => $create ? 'true' : 'false',
					...($create ? ['data-season-opened' => $e['season']] : []),
					...($add ? [
						'data-season-last' => $eConfiguration['seasonLast'],
						'data-season-max' => \map\Configuration::getSeasonMax(),
						'data-season-texts' => $texts,
					] : []),
					'onchange' => 'SeriesWrite.chooseSeason(this); Series.refreshCreateSeasonWarning(this)',
				]);
			},
		];

	}

	/**
	 * Les phrases sous la frise quand la série demande des saisons que la structure n'a pas : à une saison de la dernière,
	 * une ligne ; à deux ou plus, une alerte, qui dit d'où vient la saison. L'écart s'écrit en lettres jusqu'à dix.
	 */
	protected function getSeasonAddedTexts(): array {

		return [
			'added' => s("Nous ajoutons {seasons} à votre plan de culture en créant la série.", ['seasons' => '{seasons}']),
			'alertHarvest' => s("La récolte tombe en {season}, {gap} saisons après la dernière de votre plan de culture. Si vous la gardez là, nous ajoutons {seasons} en créant la série.", ['season' => '{season}', 'gap' => '{gap}', 'seasons' => '{seasons}']),
			'alertStart' => s("Avec cette implantation, la série tombe en {season}, {gap} saisons après la dernière de votre plan de culture. Si vous la gardez là, nous ajoutons {seasons} en créant la série.", ['season' => '{season}', 'gap' => '{gap}', 'seasons' => '{seasons}']),
			'seasonOne' => s("la saison {season}", ['season' => '{season}']),
			'seasonsMany' => s("les saisons {list} et {last}", ['list' => '{list}', 'last' => '{last}']),
			'gaps' => [2 => s("deux"), 3 => s("trois"), 4 => s("quatre"), 5 => s("cinq"), 6 => s("six"), 7 => s("sept"), 8 => s("huit"), 9 => s("neuf"), 10 => s("dix")],
		];

	}

	public function deleteSeason(\structure\Structure $eStructure, int $season): string {

		$eStructure->expects(['createdAt']);

		if($eStructure->canManage() === FALSE) {
			return '';
		}

		if($eStructure->conf(\map\Configuration::class)['seasonFirst'] === $eStructure->conf(\map\Configuration::class)['seasonLast']) {
			return '';
		}

		// Il n'est possible de supprimer que la première ou la dernière saison
		if($eStructure->conf(\map\Configuration::class)['seasonFirst'] === $season) {
			$link = 'data-ajax="/map/configuration:doSeasonFirst" post-structure="'.$eStructure['id'].'" post-id="'.$eStructure->conf(\map\Configuration::class)['id'].'" post-increment="1"';
		} else if($eStructure->conf(\map\Configuration::class)['seasonLast'] === $season) {
			$link = 'data-ajax="/map/configuration:doSeasonLast" post-structure="'.$eStructure['id'].'" post-id="'.$eStructure->conf(\map\Configuration::class)['id'].'" post-increment="-1"';
		} else {
			return '';
		}

		$h = '<div class="util-block">';

			$h .= '<h4>'.s("Supprimer cette saison").'</h4>';

			$h .= '<p>'.s("Si vous ne comptez pas travailler sur la saison {value} pour le moment, vous pouvez la supprimer et la recréer plus tard.", $season).'</p>';
			$h .= '<a '.$link.' class="btn btn-outline-primary">'.s("Supprimer la saison {value}", $season).'</a>';

		$h .= '</div>';

		return $h;

	}

	/*
	 * Les blocs de la page d'une série qu'un geste sur ses interventions redessine (`series/series:doSheet`). Chacun
	 * garde son nœud même vide, pour que la première intervention ou la première note trouve où se poser.
	 */
	public function getSheetCultivation(Series $eSeries): string {
		return '<div id="series-sheet-cultivation">'.new CultivationUi()->getList($eSeries, $eSeries['cCultivation'], $eSeries['cTask'], $eSeries['cPlace'], $eSeries['cActionMain']).'</div>';
	}

	public function getSheetNote(\structure\Structure $eStructure, Series $eSeries): string {
		return '<div id="series-sheet-note">'.new \note\NoteUi()->getLinked($eStructure, $eSeries['cNoteLinked'], withTargets: TRUE).'</div>';
	}

	public function getSheetTask(\structure\Structure $eStructure, Series $eSeries): string {
		return '<div id="series-sheet-task">'.new TaskUi()->getTimeline($eStructure, $eSeries, $eSeries['cCultivation'], $eSeries['cTask']).'</div>';
	}

	public function getSheetWorkingTime(\structure\Structure $eStructure, Series $eSeries): string {

		$h = '<div id="series-sheet-time">';

			if($eStructure->conf(\structure\Feature::class)['time']) {
				$h .= $this->getWorkingTime($eSeries, $eSeries['cCultivation'], $eSeries['ccTask'], $eSeries['ccTaskHarvested']);
			}

		$h .= '</div>';

		return $h;

	}

	public function getWorkingTime(Series $eSeries, \Collection $cCultivation, \Collection $ccTask, \Collection $ccTaskHarvested): string {

		if($ccTask->empty()) {
			return '';
		}

		$seriesTime = 0;

		$h = '<div id="series-timesheet-wrapper">';

			$h .= '<h3>'.s("Temps de travail").'</h3>';

			$h .= '<div class="series-timesheet">';

			foreach($ccTask as $cultivation => $cTask) {

				if($cultivation) {
					$eCultivation = $cCultivation[$cultivation];
				} else {
					$eCultivation = new Cultivation();
				}

				$cTaskHarvested = $ccTaskHarvested[$cultivation] ?? new \Collection();

				$cultivationTime = $cTask->sum('totalTime');
				$seriesTime += $cultivationTime;

				$h .= '<div class="series-timesheet-image">';
					if($cultivation) {
						$h .= \plant\PlantUi::getVignette($eCultivation['plant'], '3rem').' ';
					}
				$h .= '</div>';

				$h .= '<div class="series-timesheet-cultivation">';
					if($cultivation) {
						$ePlant = $eCultivation['plant'];
						$h .= '<h4>';
							$h .= encode($ePlant['name']);
						$h .= '</h4>';
					} else {
						$h .= '<h4>'.s("Partagé").'</h4>';
					}
				$h .= '</div>';

				$h .= '<div class="series-timesheet-total">';
					$h .= TaskUi::convertTime($cultivationTime);
				$h .= '</div>';

				$h .= '<div class="series-timesheet-content">';

					foreach($cTask as $eTask) {

						$eAction = $eTask['action'];

						$h .= $this->getWorkingTimeBox($eSeries, $eCultivation, $eAction, $eTask['totalTime'], $cTaskHarvested);

					}

				$h .= '</div>';

			}

			if($ccTask->count() > 1) {

				$h .= '<div class="series-timesheet-sum" style="grid-column: span 2">';
					$h .= TaskUi::convertTime($seriesTime);
				$h .= '</div>';

				$h .= '<div>';
				$h .= '</div>';

			}

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	public function getWorkingTimeBox(Series $eSeries, Cultivation $eCultivation, \work\Action $eAction, float $time, \Collection $cTaskHarvested): string {

		$h = '<div class="series-item-working-time-task">';
			$h .= '<div class="series-item-working-time-task-content" style="background-color: '.$eAction['color'].'">';
				$h .= '<h5>'.encode($eAction['name']).'</h5>';
				$h .= '<span class="series-item-working-time-task-value">'.TaskUi::convertTime($time).'</span>';
			$h .= '</div>';

			if($eAction['pace'] and $time > 0) {

				$h .= '<div class="series-item-working-time-task-pace color-action" style="--action-color: '.$eAction['color'].'">';
					$h .= $this->getPace($eSeries['area'], $eCultivation->empty() ? NULL : $eCultivation['density'] * $eSeries['area'], $eAction, $time, $cTaskHarvested);
				$h .= '</div>';

			}
		$h .= '</div>';

		return $h;

	}

	public function getPace(?int $area, ?float $plants, \work\Action $eAction, float $time, \Collection $cTaskHarvested): string {

		if($area === NULL) {
			return '';
		}

		$pace = '';

		switch($eAction['pace']) {

			case \work\Action::BY_HARVEST :
				foreach($cTaskHarvested as $eTaskHarvested) {
					if($eTaskHarvested['totalTime'] > 0 and $eTaskHarvested['totalHarvested'] > 0) {
						$pace .= s("{value} / h", \product\UnitUi::getValue(round($eTaskHarvested['totalHarvested'] / $eTaskHarvested['totalTime'], 1), $eTaskHarvested['harvestUnit'], short: TRUE)).'<br/>';
					}
				}
				break;

			case \work\Action::BY_AREA :
				$pace .= s("{value} m² / h", round($area / $time));
				break;

			case \work\Action::BY_PLANT :
				$pace .= s("{value} plants / h", round($plants / $time));
				break;

		}

		return $pace;

	}

	public function getPhotos(Series $eSeries, \Collection $cPhoto): string {

		$h = '';

		$add = '';

		if($eSeries->canWrite()) {
			$add .= '<div data-media="gallery" post-structure="'.$eSeries['structure']['id'].'" post-series="'.$eSeries['id'].'">';
				$add .= new \media\GalleryUi()->getDropdownLinks(
					\Asset::icon('plus-circle').' <span>'.s("Ajouter une photo").'</span>',
					'btn-outline-primary',
					uploadInputAttributes: ['multiple' => 'multiple']
				);
			$add .= '</div>';
		}

		$h .= \main\DesignUi::getTitle(NULL, '<h3 id="scroll-photos">'.s("Photos").'</h3>', $add);

		if($cPhoto->notEmpty()) {
			$h .= new \gallery\PhotoUi()->getList($cPhoto, NULL, 4);
		}

		return $h;

	}

	// Le mode de culture en segmenté : chaque valeur précédée de l'icône que le produit lui donne ailleurs (name()), et le
	// soleil pour le plein champ, qui n'en a pas ailleurs
	// Lu aussi par Modifier l'itinéraire (\sequence\SequenceUi::update()), dont les modes sont ceux d'une série
	public static function getModeSegments(\PropertyDescriber $d): void {

		$icons = [
			Series::GREENHOUSE => 'greenhouse',
			Series::OPEN_FIELD => 'sun',
			Series::MIX => 'mix',
		];

		$d->field = 'segments';

		foreach($d->values as $mode => $label) {
			$d->values[$mode] = \Asset::icon($icons[$mode]).' '.$label;
		}

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Series::model()->describer($property, [
			'season' => s("Saison"),
			'sequence' => s("Itinéraire technique"),
			'name' => s("Nom de la série"),
			'use' => s("Utilisation du sol"),
			'mode' => s("Mode de culture"),
			'cycle' => s("Cycle de culture"),
			'perennialLifetime' => s("Durée de vie de la culture"),
			'areaTarget' => s("Objectif de surface"),
			'lengthTarget' => s("Objectif de surface"),
			'bedWidth' => s("Largeur travaillée de planche"),
			'alleyWidth' => s("Largeur de passe-pieds"),
			'outcome' => s("Dénouement"),
		]);

		switch($property) {

			case 'season' :
				$d->field = function(\util\FormUi $form, Series $e, string $property, \PropertyDescriber $d) {

					return $form->rangeSelect('season', $e['structure']->conf(\map\Configuration::class)['seasonLast'], $e['structure']->conf(\map\Configuration::class)['seasonFirst'], -1, $e['season'], ['required' => TRUE] + $d->attributes);

				};
				break;

			case 'use' :
				$d->values = [
					Series::BED => s("Culture sur planches"),
					Series::BLOCK => s("Culture sur surface libre"),
				];
				$d->attributes = [
					'columns' => 2,
					'onchange' => 'Series.updateArea(this)'
				];
				$d->required = TRUE;
				break;

			case 'mode' :
				$d->values = [
					Series::GREENHOUSE => s("Sous abri"),
					Series::OPEN_FIELD => s("Plein champ"),
					Series::MIX => s("Mixte"),
				];
				$d->attributes = [
					'columns' => 3,
				];
				$d->required = TRUE;
				break;

			case 'cycle' :
				$d->values = [
					Series::ANNUAL => s("Culture annuelle"),
					Series::PERENNIAL => s("Culture pérenne"),
				];
				$d->attributes = [
					'data-action' => 'series-cycle-change',
					'columns' => 2,
				];
				$d->required = TRUE;
				break;

			case 'perennialLifetime' :
				$d->unit = s("saison(s)");
				$d->after = '<small>'.s("Vous pouvez laisser vide si la durée de vie n'est pas connue à ce jour.").'</small>';
				$d->group = function(Series $e) {

					$e->expects(['cycle']);

					return [
						'id' => 'series-write-perennial-lifetime',
						'style' => ($e['cycle'] === \sequence\Sequence::PERENNIAL) ? '' : 'display: none'
					];

				};
				break;

			case 'lengthTarget' :
				$d->unit = s("mL de planches");
				$d->quickTitle = fn(Series $e) => $e['name'];
				break;

			case 'bedWidth' :
				$d->unit = s("cm");
				break;

			case 'alleyWidth' :
				$d->labelAfter = \structure\StructureUi::getAlleyWarning();
				$d->unit = s("cm");
				break;

			case 'areaTarget' :
				$d->unit = s("m²");
				$d->quickTitle = fn(Series $e) => $e['name'];
				break;

			case 'outcome' :
				$d->values = [
					Series::SUCCESS => s("Réussie"),
					Series::MIXED => s("Mitigée"),
					Series::FAILURE => s("Ratée"),
					Series::CANCELED => s("Annulée"),
				];
				break;
		}

		return $d;

	}

}
?>
