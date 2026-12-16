<?php
namespace series;

class HeaderUi {

	public static function getSeries(\structure\Structure $eStructure, int $selectedSeason, string $selectedView, ?int $nSeries = NULL, ?bool $firstSeries = NULL, \structure\Structure $eStructureCommunityExport = new \structure\Structure()): string {

		$tools = '';
		$create = '';

		if($selectedView === \structure\Member::AREA) {

			// Une saison qui a des séries pose « Nouvelle série » en tête de sa ligne de gestes (`CultivationUi::displayByArea()`),
			// qu'une saison vide n'a pas
			if(
				new Series(['structure' => $eStructure])->canCreate() and
				$firstSeries === FALSE and
				$nSeries === 0
			) {
				$create = self::getSeriesCreate($eStructure, $selectedSeason);
			}

			// ⚠️ Un lien et jamais un bouton de formulaire : `data-ajax-download` ne
			// sait servir un fichier que sur un lien (`ajax.js:1644`), et sur un
			// formulaire `form.js:21` appelle `download()` sur la classe puis lève. Le
			// CSV ne peut donc pas descendre dans la barre de sélection, qui est un
			// formulaire : il porte la saison entière, la barre porte la sélection.
			//
			// ⚠️ Et **seulement sur une ferme qu'on n'administre pas**. Le rôle `admin`
			// porte `productionExport`, donc `canExportProduction()` seul laisserait ce
			// bouton chez soi, où l'export du plan existe déjà sous un autre nom
			// (`csv:exportCultivations`, `Structure.u.php:1454`). Deux chemins pour le
			// même fichier se contrediraient le jour où l'un des deux change.
			if(
				$nSeries >= 1 and
				$eStructure->canManage() === FALSE and
				$eStructureCommunityExport->notEmpty() and
				$eStructureCommunityExport->grantsCommunityRight('shareProductionExport') and
				$eStructure->canExportProduction()
			) {
				$tools .= '<a href="'.CopyUi::urlCsv($eStructure, $eStructureCommunityExport, $selectedSeason).'" data-ajax-download data-waiter class="btn btn-outline-secondary">'.\main\DesignUi::getGestureLabel('filetype-csv', s("CSV")).'</a>';
			}

		}

		// La 3D n'est pas une vue mémorisée du plan de culture : sans sa propre adresse, la pastille ramènerait aux séries
		if($selectedView === \map\PlanUi::VIEW_SCENE) {
			$url = fn(int $season) => \structure\StructureUi::urlCultivationScene($eStructure, $season);
		} else {
			$url = fn(int $season) => \structure\StructureUi::urlCultivationSeries($eStructure, season: $season);
		}

		return \main\DesignUi::getPageHeader(
			s("Plan de culture"),
			season: new \structure\StructureUi()->getSeason($eStructure, $url, $selectedSeason),
			tools: $tools,
			create: $create
		);

	}

	public static function getSeriesCreate(\structure\Structure $eStructure, int $season): string {
		return \main\DesignUi::getCreateButton('/series/series:createFrom?structure='.$eStructure['id'].'&season='.$season, s("Nouvelle série"), attributes: ['data-ajax-class' => 'Ajax.Query']);
	}

	/**
	 * « Ajouter une ligne » n'est pas dans la tête de page : il suit le titre « Par espèce » du tableau
	 * (`\plant\ForecastUi::display()`, décidé le 2026-12-01).
	 */
	public static function getForecast(\structure\Structure $eStructure, int $selectedSeason, bool $download = FALSE, ?\Closure $url = NULL): string {

		// `$url` mène chaque saison du sélecteur sur l'onglet ouvert, comme dans `getSeedling()`
		$url ??= fn(int $season) => \structure\StructureUi::urlCultivationForecast($eStructure, season: $season);

		return \main\DesignUi::getPageHeader(
			s("Prévisionnel financier"),
			tools: $download ? \plant\ForecastUi::getDownload($eStructure, $selectedSeason) : '',
			season: new \structure\StructureUi()->getSeason($eStructure, $url, $selectedSeason)
		);

	}

	/**
	 * Les deux onglets du prévisionnel financier : la saisie des objectifs, et le réalisé, que seul voit qui peut aussi
	 * analyser les ventes. Sans ce droit, la page n'a qu'une vue, et pas d'onglet. Rendus comme ceux de l'assolement
	 * (`getSoilViews()`) : la vue les pose en premier dans son contenu, d'où ils montent dans la tête de l'écran.
	 */
	public static function getForecastViews(\structure\Structure $eStructure, int $selectedSeason, string $selectedView): string {

		if($eStructure->canAnalyzeCommercialisation() === FALSE) {
			return '';
		}

		$tabs = '';

		foreach([
			'input' => [s("Saisie"), \structure\StructureUi::urlCultivationForecast($eStructure, $selectedSeason)],
			'sold' => [s("Réalisé"), \structure\StructureUi::urlCultivationForecastSold($eStructure, $selectedSeason)],
		] as $viewKey => [$viewLabel, $viewUrl]) {
			$tabs .= '<a href="'.$viewUrl.'" class="tab-item '.($viewKey === $selectedView ? 'selected' : '').'">'.$viewLabel.'</a>';
		}

		return \main\DesignUi::getPageTabs($tabs);

	}

	/**
	 * `$url` mène chaque saison du sélecteur sur l'onglet ouvert : sans elle, la Pépinière changerait de saison en
	 * retombant sur l'onglet Approvisionnement.
	 */
	public static function getSeedling(\structure\Structure $eStructure, int $selectedSeason, ?\Closure $url = NULL): string {

		$url ??= fn(int $season) => \structure\StructureUi::urlCultivationSeedling($eStructure, season: $season);

		return \main\DesignUi::getPageHeader(
			s("Semences et plants"),
			season: new \structure\StructureUi()->getSeason($eStructure, $url, $selectedSeason)
		);

	}

	/**
	 * Les deux onglets de « Semences et plants » : l'approvisionnement en semences et plants, et la pépinière semaine par semaine.
	 * `$tools` est la ligne de gestes de l'onglet ouvert (`getSeedlingGestures()`), posée dans la rangée des onglets.
	 */
	public static function getSeedlingViews(\structure\Structure $eStructure, int $selectedSeason, string $selectedView, string $tools = ''): string {

		$tabs = '';

		foreach([
			'seedling' => [s("Approvisionnement"), \structure\StructureUi::urlCultivationSeedling($eStructure, $selectedSeason)],
			'nursery' => [s("Pépinière"), \structure\StructureUi::urlCultivationNursery($eStructure, $selectedSeason)],
		] as $viewKey => [$viewLabel, $viewUrl]) {
			$tabs .= '<a href="'.$viewUrl.'" class="tab-item '.($viewKey === $selectedView ? 'selected' : '').'">'.$viewLabel.'</a>';
		}

		return \main\DesignUi::getPageTabs($tabs, tools: $tools);

	}

	/**
	 * La ligne de gestes de l'Approvisionnement, celle du Plan de culture : les jetons Affichage et Tri, la recherche
	 * par espèce, variété, fournisseur et semaine affichée en champ, puis le menu Télécharger. Chaque choix est une
	 * adresse, jamais un champ de formulaire : l'état vit dans la requête, le lien se partage et le bouton retour du
	 * navigateur retrouve la recherche précédente.
	 */
	public static function getSeedlingGestures(\structure\Structure $eStructure, int $season, \Search $search, \Collection $cSupplier, array $weeks): string {

		$url = fn(string $argument, ?string $value) => ($value === NULL) ?
			\util\HttpUi::removeArgument(LIME_REQUEST, $argument) :
			\util\HttpUi::setArgument(LIME_REQUEST, $argument, $value);

		$labels = self::getSeedlingLabels();
		$seedling = $search->get('seedling');

		$all = s("Tout");

		$options = [[$url('seedling', NULL), $all, $seedling === NULL]];

		foreach($labels as $value => $label) {
			$options[] = [$url('seedling', $value), $label, $seedling === $value];
		}

		// Le jeton dit le choix en cours, « Tout » compris, comme celui du tri : son menu garde donc « Tout » au lieu d'une croix
		$display = \main\DesignUi::getChipDropdown(\Asset::icon('layout-three-columns').' '.s("Affichage · {value}", $seedling ? $labels[$seedling] : $all), $options, $seedling !== NULL);

		$before = $display.self::getSeedlingSort($search, $url);

		return \main\DesignUi::getGesturesBar($before, self::getSeedlingOmnibox($search, $cSupplier, $weeks), self::getSeedlingDownload($eStructure, $season, $search));

	}

	/**
	 * Le jeton du tri, celui du Plan de culture (`getSeriesSort()`) : il reste au repos dans tous les tris, aucun n'est
	 * un filtre qu'on aurait posé. Par espèce, le tri sans argument, se range sous la clé vide.
	 */
	protected static function getSeedlingSort(\Search $search, \Closure $url): string {

		$sorts = [
			'' => s("Tri par espèce"),
			'week' => s("Tri par semaine"),
			'supplier' => s("Tri par fournisseur"),
		];

		$options = [];

		foreach($sorts as $value => $label) {
			$group = ($value === '') ? NULL : $value;
			$options[] = [\util\HttpUi::removeArgument($url('group', $group), 'groupWeek'), $label, $search->get('group') === $group];
		}

		return \main\DesignUi::getChipDropdown(\Asset::icon('sort-down').' '.$sorts[$search->get('group') ?? ''], $options);

	}

	/**
	 * La recherche de l'Approvisionnement : l'espèce et la variété par leur nom tapé, le fournisseur parmi ceux de la
	 * structure, ou « Sans fournisseur » (`-1`), comme « Sans mode de règlement » des ventes, et la semaine parmi celles
	 * de la saison (`$weeks`). Elle garde dans chaque lien
	 * ce que les jetons ont choisi.
	 */
	protected static function getSeedlingOmnibox(\Search $search, \Collection $cSupplier, array $weeks): string {

		$fields = [
			['name' => 'plant', 'group' => s("Espèce"), 'text' => s("Espèces nommées {value}", '{value}')],
			['name' => 'variety', 'group' => s("Variété"), 'text' => s("Variétés nommées {value}", '{value}')],
		];

		$suppliers = $cSupplier->makeArray(function(\work\Supplier $eSupplier, &$key) {
			$key = $eSupplier['id'];
			return $eSupplier['name'];
		});
		$suppliers[-1] = s("Sans fournisseur");

		$fields[] = [
			'name' => 'supplier',
			'group' => s("Fournisseur"),
			'values' => $suppliers,
			'chips' => TRUE,
		];

		$fields[] = self::getSeedlingWeekField($weeks, $search->get('week'));

		$query = new \Search([
			'plant' => $search->get('plant'),
			'variety' => $search->get('variety'),
			'supplier' => self::getSeedlingValues($search)['supplier'],
			'week' => $search->get('week'),
		]);

		$url = LIME_REQUEST;

		foreach(['plant', 'variety', 'supplier', 'week'] as $argument) {
			$url = \util\HttpUi::removeArgument($url, $argument);
		}

		return \main\OmniboxUi::getFromSearch(
			$query,
			$fields,
			$url,
			placeholder: s("Espèce, variété, fournisseur..."),
			folded: FALSE,
			class: 'util-omnibox-lg'
		);

	}

	/**
	 * La semaine en famille de la recherche, en pastilles de calendrier, comme la date de règlement des ventes
	 * (`selling\SaleUi::getSearchMonthField()`, `chips`, `calendar`) : les semaines où commence une culture de la
	 * saison (`CultivationLib::getSeedlingWeeks()`), les seules qui donnent des lignes, et la semaine retenue.
	 */
	protected static function getSeedlingWeekField(array $weeks, ?string $selected): array {

		if($selected !== NULL and in_array($selected, $weeks, TRUE) === FALSE) {
			$weeks[] = $selected;
			rsort($weeks);
		}

		return [
			'name' => 'week',
			'group' => s("Semaine"),
			'values' => array_combine($weeks, array_map(self::getSeedlingWeekLabel(...), $weeks)),
			'calendar' => array_combine($weeks, array_map(fn(string $week) => [s("s{value}", week_number($week)), (string)week_year($week)], $weeks)),
			'chips' => TRUE,
		];

	}

	// Le filtre ne nomme pas le mode d'implantation mais la colonne qu'il laisse à
	// l'écran : c'est ce que l'utilisateur vient chercher, et ce que les sections du
	// PDF portent déjà. Les libellés du describer disent autre chose, et servent
	// ailleurs à décrire une culture.
	protected static function getSeedlingLabels(): array {

		return [
			\series\Cultivation::SOWING => s("Semences à acheter"),
			\series\Cultivation::YOUNG_PLANT => s("Plants à produire"),
			\series\Cultivation::YOUNG_PLANT_BOUGHT => s("Plants à acheter")
		];

	}

	// Un export filtré ne se distingue d'un export complet que par ce rappel :
	// sans lui, deux PDF du même jour sont impossibles à départager.
	public static function getSeedlingCriteria(\Search $search): string {

		$criteria = [];

		if($search->get('seedling')) {
			$criteria[] = self::getSeedlingLabels()[$search->get('seedling')];
		}

		if($search->get('supplier')->notEmpty()) {
			$criteria[] = s("Fournisseur {value}", encode($search->get('supplier')['name']));
		}

		if($search->get('noSupplier')) {
			$criteria[] = s("Sans fournisseur");
		}

		if($search->get('week') !== NULL) {
			$criteria[] = self::getSeedlingWeekLabel($search->get('week'));
		}

		if($search->get('plant') !== NULL) {
			$criteria[] = s("Espèces nommées {value}", encode($search->get('plant')));
		}

		if($search->get('variety') !== NULL) {
			$criteria[] = s("Variétés nommées {value}", encode($search->get('variety')));
		}

		return implode(' &middot; ', $criteria);

	}

	// Les filtres composent aussi bien l'URL de la page que celle des exports :
	// une seule écriture, pour qu'ils ne divergent pas.
	public static function getSeedlingArguments(\Search $search, array $changes = []): string {

		$arguments = [];

		foreach(self::getSeedlingValues($search, $changes) as $name => $value) {
			if($value !== NULL) {
				$arguments[] = urlencode($name).'='.urlencode($value);
			}
		}

		return implode('&', $arguments);

	}

	protected static function getSeedlingValues(\Search $search, array $changes = []): array {

		if($search->get('noSupplier')) {
			$supplier = -1;
		} else {
			$supplier = $search->get('supplier')->empty() ? NULL : $search->get('supplier')['id'];
		}

		return array_merge([
			'seedling' => $search->get('seedling'),
			'supplier' => $supplier,
			'week' => $search->get('week'),
			'group' => $search->get('group'),
			'plant' => $search->get('plant'),
			'variety' => $search->get('variety'),
		], $changes);

	}

	/**
	 * Le menu Télécharger, celui du Prévisionnel (`plant\ForecastUi::getDownload()`), chaque fichier avec les filtres de
	 * la page : le PDF est un document de travail, sous le droit de la page, le CSV un fichier de données, réservé à qui
	 * gère la structure.
	 */
	protected static function getSeedlingDownload(\structure\Structure $eStructure, int $season, \Search $search): string {

		// Sans droit sur le CSV, le PDF reste seul : un bouton direct plutôt qu'un menu d'un seul choix
		if($eStructure->canManage() === FALSE) {
			return self::getSeedlingPdf($eStructure, $season, $search);
		}

		$h = '<a class="btn btn-outline-secondary dropdown-toggle" data-dropdown="bottom-end">'.\main\DesignUi::getGestureLabel('download', s("Télécharger")).'</a>';
		$h .= '<div class="dropdown-list">';
			$h .= self::getSeedlingPdf($eStructure, $season, $search, class: 'dropdown-item', label: \Asset::icon('file-pdf').' '.s("PDF"));
			$h .= '<a href="/series/csv:exportSeedling?'.self::getSeedlingExportArguments($eStructure, $season, $search).'" class="dropdown-item" data-ajax-download data-waiter>'.\Asset::icon('filetype-csv').' '.s("CSV").'</a>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le PDF de la page, ou d'un de ses groupes quand `$changes` y pose un fournisseur.
	 */
	public static function getSeedlingPdf(\structure\Structure $eStructure, int $season, \Search $search, array $changes = [], string $class = 'btn btn-outline-secondary', ?string $label = NULL): string {

		$label ??= \main\DesignUi::getGestureLabel('file-pdf', s("PDF"));

		return '<a href="/series/series:downloadSeedling?'.self::getSeedlingExportArguments($eStructure, $season, $search, $changes).'" data-ajax-download="'.encode(self::getSeedlingPdfFilename($season)).'" data-waiter="'.s("Création en cours").'" data-waiter-timeout="8" class="'.$class.'">'.$label.'</a>';

	}

	protected static function getSeedlingExportArguments(\structure\Structure $eStructure, int $season, \Search $search, array $changes = []): string {

		$arguments = 'id='.$eStructure['id'].'&season='.$season;
		$filters = self::getSeedlingArguments($search, $changes);

		if($filters !== '') {
			$arguments .= '&'.$filters;
		}

		return $arguments;

	}

	/**
	 * Le jeton Affichage du Plan et de la Liste. Chaque réglage, enregistré sur l'adhésion, est un choix entre deux
	 * valeurs, sous son intitulé, chacune avec ce qu'elle rendra : la couleur des blocs, que place.js peint à
	 * l'ouverture de la liste (util-soil-menu) d'après les espèces de la page, et les pictogrammes de Large et Dense, de
	 * Superposer et Dissocier. La densité ne change que le Plan, et la Liste ne la propose pas ; les chevauchements et
	 * les semaines des interventions, un seul réglage pour les deux vues, valent pour l'une et l'autre.
	 */
	public static function getSoilDisplay(\structure\Member $eMember, bool $garden): string {

		$h = self::getSoilColorChoice($eMember);

		if($garden) {
			$h .= self::getSoilDensityChoice($eMember);
		}

		$h .= self::getSoilOverlayChoice($eMember);
		$h .= self::getSoilTaskWeeksChoice($eMember);

		return \main\DesignUi::getChipPanel(\Asset::icon('layout-three-columns').' '.s("Affichage"), $h, placement: 'bottom-end', listAttributes: ['class' => 'util-soil-menu']);

	}

	// Un réglage du menu Affichage : son intitulé, puis ses deux valeurs côte à côte, l'image au-dessus du nom
	protected static function getSoilChoice(string $title, string $name, array $values, int|string $selected, array $radioAttributes = []): string {

		$h = '<div class="dropdown-subtitle">'.$title.'</div>';
		$h .= '<div class="dropdown-block">';
			$h .= new \util\FormUi()->segments($name, $values, $selected, [
				'class' => 'util-segments-fill',
				'callbackRadioAttributes' => fn() => $radioAttributes,
			]);
		$h .= '</div>';

		return $h;

	}

	/**
	 * SeriesSoilMenu.choose() poste le choix avec les séries de la page, que la réponse permet de repeindre.
	 */
	protected static function getSoilColorChoice(\structure\Member $eMember): string {

		$preview = '<span class="util-soil-preview"></span>';

		return self::getSoilChoice(s("Couleur"), 'soilColor', [
			\structure\Member::PLANT => $preview.s("Espèce"),
			\structure\Member::FAMILY => $preview.s("Famille"),
		], PlaceUi::toSoilColor($eMember['viewSoilColor']));

	}

	/**
	 * Large ou Dense, la largeur des planches et la hauteur des mois du Plan. La toile (SeriesGardenCanvas.setDensity())
	 * change de mode sans recharger la page.
	 */
	protected static function getSoilDensityChoice(\structure\Member $eMember): string {

		return self::getSoilChoice(s("Densité"), 'soilDensity', [
			\structure\Member::LARGE => self::getSoilPicto(\structure\Member::LARGE).s("Large"),
			\structure\Member::DENSE => self::getSoilPicto(\structure\Member::DENSE).s("Dense"),
		], $eMember['viewSoilDensity'], ['data-member' => $eMember['id']]);

	}

	/**
	 * Superposer ou dissocier les séries qui se chevauchent dans le temps sur une planche, au Plan comme à la Liste. Les
	 * voies se calculent au rendu (PlaceGardenUi::putGardenLanes(), PlaceUi::getTimelineSizes()), d'où le rechargement
	 * de la page.
	 */
	protected static function getSoilOverlayChoice(\structure\Member $eMember): string {

		return self::getSoilChoice(s("Chevauchements"), 'soilOverlay', [
			1 => self::getSoilPicto('overlay').s("Superposer"),
			0 => self::getSoilPicto('apart').s("Dissocier"),
		], (int)$eMember['viewSoilOverlay'], ['data-member' => $eMember['id']]);

	}

	/**
	 * Les traits des semaines des interventions, en pied des blocs de la Liste, au bord droit de ceux du Plan. Ils se posent
	 * au rendu (PlaceUi::getSoilActions()), d'où le rechargement de la page.
	 */
	protected static function getSoilTaskWeeksChoice(\structure\Member $eMember): string {

		return self::getSoilChoice(s("Semaines des interventions"), 'soilTaskWeeks', [
			1 => self::getSoilPicto('weeks').s("Afficher"),
			0 => self::getSoilPicto('noWeeks').s("Masquer"),
		], (int)$eMember['viewSoilTaskWeeks'], ['data-member' => $eMember['id']]);

	}

	/**
	 * Un jardin vu de haut, le temps en hauteur comme sur le Plan : trois planches larges ou cinq serrées, deux séries
	 * qui se recouvrent sur une planche ou qui s'écartent sur deux voies. La première série, plus claire, laisse voir
	 * où la seconde la recouvre. Un bloc avec ou sans les traits des semaines des interventions à son pied.
	 */
	protected static function getSoilPicto(string $kind): string {

		$rects = match($kind) {
			\structure\Member::LARGE => [[2, 2, 7, 16, 1], [11, 2, 7, 16, 1], [20, 2, 7, 16, 1]],
			\structure\Member::DENSE => [[2, 2, 3.8, 16, 1], [6.8, 2, 3.8, 16, 1], [11.6, 2, 3.8, 16, 1], [16.4, 2, 3.8, 16, 1], [21.2, 2, 3.8, 16, 1]],
			'overlay' => [[6, 1, 13, 11, 0.55], [10, 7, 13, 12, 1]],
			'apart' => [[4, 1, 9, 11, 0.55], [16, 7, 9, 12, 1]],
			'weeks' => [[2, 3, 25, 14, 0.55], [4, 13.5, 4, 2.5, 1], [12, 13.5, 7, 2.5, 1], [21, 13.5, 4, 2.5, 1]],
			'noWeeks' => [[2, 3, 25, 14, 0.55]],
		};

		$h = '<svg viewBox="0 0 29 20" width="36" height="25" fill="currentColor">';

			foreach($rects as [$x, $y, $width, $height, $opacity]) {
				$h .= '<rect x="'.$x.'" y="'.$y.'" width="'.$width.'" height="'.$height.'" rx="1.5" fill-opacity="'.$opacity.'"/>';
			}

		$h .= '</svg>';

		return $h;

	}

	// Une saison déborde l'année civile : le numéro seul ne situe pas la semaine.
	protected static function getSeedlingWeekLabel(string $week): string {
		return s("Semaine {number}, {year}", ['number' => week_number($week), 'year' => week_year($week)]);
	}

	public static function getSeedlingPdfFilename(int $season): string {

		return s("Semences et plants {value}", $season).'.pdf';

	}

	public static function getSoilPdfFilename(string $view, int $season): string {

		return match($view) {
			\structure\Member::GARDEN => s("Plan d'assolement {value}", $season),
			\structure\Member::PLAN => s("Liste d'assolement {value}", $season),
		}.'.pdf';

	}

	/**
	 * Les gestes de la vue (PDF, Assoler, réglages) et sa recherche sont dans une ligne de gestes comme celle des Séries,
	 * sous les onglets quand elle porte Assoler ou la recherche des Rotations, à leur droite sinon : la tête de page ne
	 * porte que le titre et la saison.
	 * `$filter` est la recherche du Plan et de la Liste (`getSoilFilter()`). `$search`, `$seasons` et `$found` sont ceux de
	 * la recherche par famille des Rotations (`getRotationSearch()`).
	 */
	public static function getSoilViews(\structure\Structure $eStructure, int $selectedSeason, string $selectedView, \Collection $cZone, string $filter = '', \Search $search = new \Search(), array $seasons = [], ?int $found = NULL): string {

		$tabs = '';

		foreach([
			\structure\Member::GARDEN => s("Plan"),
			\structure\Member::PLAN => s("Liste"),
			\structure\Member::ROTATION => s("Rotations"),
		] as $viewKey => $viewLabel) {
			$tabs .= '<a href="'.self::getSoilViewUrl($eStructure, $viewKey, $selectedSeason).'" class="tab-item '.($viewKey === $selectedView ? 'selected' : '').'">'.$viewLabel.'</a>';
		}

		return \main\DesignUi::getPageTabs(
			$tabs,
			tools: self::getSoilGestures($eStructure, $selectedSeason, $selectedView, $cZone, $filter, $search, $seasons, $found),
			attributes: ['class' => 'soil-views']
		);

	}

	public static function getSoilTitle(\structure\Structure $eStructure, int $selectedSeason): string {

		return \main\DesignUi::getPageHeader(
			self::getSoilName(),
			season: new \structure\StructureUi()->getSeason($eStructure, fn(int $season) => \structure\StructureUi::urlCultivationSoil($eStructure, season: $season), $selectedSeason)
		);

	}

	protected static function getSoilGestures(\structure\Structure $eStructure, int $selectedSeason, string $selectedView, \Collection $cZone, string $filter, \Search $search, array $seasons, ?int $found): string {

		$create = '';
		$arrangeButton = '';
		$display = '';
		$tools = '';

		if($cZone->notEmpty()) {

			switch($selectedView) {

				case \structure\Member::PLAN :
				case \structure\Member::GARDEN :

					$eMember = $eStructure->getMember();

					// Assoler écrit les séries : le geste suit ce que l'action exige.
					if(new Series(['structure' => $eStructure])->canWrite()) {
						$labelStart = '<span class="hide-xs-down">'.s("Assoler mes séries").'</span><span class="hide-sm-up">'.s("Assoler").'</span>';
						$create = '<a onclick="SeriesPlace.toggleEditing()" id="series-selector-button" class="btn btn-secondary" data-label-start="'.encode($labelStart).'" data-label-stop="'.encode(s("Terminer")).'">';
							$create .= \Asset::icon('bounding-box').' <span>'.$labelStart.'</span>';
						$create .= '</a>';
						// Le bac fermé dans le mode, quand « Assoler » de la fiche d'une série l'a ouvert sans lui : ce bouton
						// le rouvre, « Terminer » restant à un clic (SeriesPlace.paintButton()).
						$create = '<a onclick="SeriesPlace.openSelector()" id="series-selector-show" class="btn btn-outline-secondary hide">'.\Asset::icon('layout-sidebar').' '.s("Séries").'</a> '.$create;
					}

					$arrange = ($selectedView === \structure\Member::GARDEN and $eStructure->canManage());

					// « Organiser l'espace » ouvre le mode, que « Terminer » referme à un clic, comme Assoler. gardenCanvas.js
					// ne montre le premier que là où la toile se dispose (SeriesGardenCanvas.paintControls()). Son libellé se
					// montre dès 992 px, où le groupe de la recherche s'élargit de sa place (zone.css). « Remettre dans l'ordre »
					// garde le sien à toute largeur, sans icône : la flèche tournée dit « annuler » ailleurs, et celle du tri est
					// déjà celle de « Tri par », sur la page des séries (getSeriesSort()).
					if($arrange) {
						$arrangeButton = '<a class="btn btn-outline-secondary hide" data-garden-arrange data-garden-lock>'.\Asset::icon('arrows-move').'<span class="hide-md-down"> '.s("Organiser l'espace").'</span></a>';
						$create .= ' <a class="btn btn-secondary hide" data-garden-lock data-garden-arranging>'.\Asset::icon('check-lg').' '.s("Terminer").'</a>';
						$create .= ' <a class="btn btn-outline-secondary hide" data-garden-reset data-confirm="'.s("Les jardins reviendront dans l'ordre de la liste, pour tous les membres de la structure. Continuer ?").'">'.s("Remettre dans l'ordre").'</a>';
					}

					$tools = '<a href="/series/series:downloadSoil?id='.$eStructure['id'].'&season='.$selectedSeason.'&view='.$selectedView.'" data-ajax-download="'.encode(self::getSoilPdfFilename($selectedView, $selectedSeason)).'" data-waiter="'.s("Création en cours").'" class="btn btn-outline-secondary">'.\main\DesignUi::getGestureLabel('file-pdf', s("PDF")).'</a>';

					// Les couleurs enregistrent une préférence **sur l'adhésion** : sans adhésion,
					// elles n'ont rien où écrire. Le plan se peint quand même, avec les
					// préférences par défaut du schéma que getMemberDisplay() rend.
					if($eMember->notEmpty()) {
						$display = self::getSoilDisplay($eMember, $selectedView === \structure\Member::GARDEN);
					}

					break;

				case \structure\Member::ROTATION :

					// Le formulaire de la recherche enveloppe la ligne : ses critères s'ouvrent dessous, sur leur rangée
					return self::getRotationSearch($search, $seasons, $found, self::getRotationYears($eStructure));

			}

		}

		if($create.$filter.$display.$tools === '') {
			return '';
		}

		// Assoler, le geste que la ligne met en avant, se cale au bord gauche, la recherche le suit, et les autres gestes
		// la prolongent au bord droit, « Organiser l'espace » devant Affichage.
		return \main\DesignUi::getGesturesBar('', $filter, $arrangeButton.$display.$tools, start: $create);

	}

	/**
	 * Le délai entre deux familles, que la grille des Rotations dessine : qui gère la structure le change dans le menu
	 * du jeton, la page se rechargeant sur le nouveau délai, et y trouve les autres réglages des rotations.
	 */
	protected static function getRotationYears(\structure\Structure $eStructure): string {

		$eConfiguration = $eStructure->conf(\map\Configuration::class);
		$label = s("{value} ans entre deux familles", $eConfiguration['rotationYears']);

		if($eStructure->canManage() === FALSE) {
			return '<span class="util-annotation">'.$label.'</span>';
		}

		[$min, $max] = \map\Configuration::model()->getPropertyRange('rotationYears');

		$options = [];

		for($years = $min; $years <= $max; $years++) {
			$options[] = ['/map/configuration:doUpdateRotationYears', p("{value} an", "{value} ans", $years), $years === $eConfiguration['rotationYears'], [
				'structure' => $eStructure['id'],
				'id' => $eConfiguration['id'],
				'rotationYears' => $years,
			]];
		}

		return \main\DesignUi::getChipDropdown($label, $options, more: [
			['/map/configuration:updateCrop?structure='.$eStructure['id'].'&id='.$eConfiguration['id'], s("Autres réglages des rotations")],
		]);

	}

	public static function getSoilName(): string {
		return s("Plan d'assolement");
	}

	/**
	 * Les onglets du plan de culture, rendus comme ceux de l'assolement (`getSoilViews()`) : la vue les pose en premier dans
	 * son contenu, d'où ils montent dans la tête de l'écran.
	 * `series-tab` les désigne au report du filtre dans leurs liens (`series.js`).
	 */
	public static function getSeriesTabs(\structure\Structure $eStructure, int $season, string $selectedView): string {

		$hidden = \structure\Member::filterSeriesHidden($eStructure->getView('viewSeriesHidden'));

		$tabs = '';

		// Une vue de Ouvretaferme masquée reste dans la rangée tant qu'on la regarde
		foreach(self::getSeriesCategories($eStructure) as $key => $value) {

			$selected = ($key === $selectedView);

			if(in_array($key, $hidden) and $selected === FALSE) {
				continue;
			}

			$tabs .= '<a href="'.\structure\StructureUi::urlCultivationSeries($eStructure, $key, season: $season).'" class="tab-item series-tab '.($selected ? 'selected' : '').'">'.$value.'</a>';

		}

		return \main\DesignUi::getPageTabs($tabs);

	}

	/**
	 * La ligne de gestes d'une vue du plan de culture, en tête de son contenu, sous les onglets de la tête : le filtre des séries.
	 * `$sort` pose devant lui le jeton du tri, que seul l'onglet Séries propose : les Récoltes et le Temps de travail restent rangés par espèce.
	 * `$start` cale ses gestes au bord gauche de la ligne, alignés sur le titre, comme « Nouvelle série » du plan.
	 * `$before` pose ses gestes devant le tri, comme « Modifier » du plan.
	 * `$after` pose ses gestes derrière le filtre, comme le PDF du plan (`getCultivationPdf()`).
	 */
	public static function getSeriesTools(\structure\Structure $eStructure, int $season, ?string $sort = NULL, string $display = '', string $after = '', string $start = '', string $before = ''): string {

		return '<div class="series-tools">'.self::getPlanFilter($before.(($sort === NULL) ? '' : self::getSeriesSort($eStructure, $season, $sort)).$display, $after, $start).'</div>';

	}

	/**
	 * Le jeton reste au repos dans tous les tris : un tri range toujours le plan, aucun n'est un filtre
	 * qu'on aurait posé.
	 */
	protected static function getSeriesSort(\structure\Structure $eStructure, int $season, string $sort): string {

		$url = \structure\StructureUi::urlCultivationSeries($eStructure, \structure\Member::AREA, $season);

		$sorts = self::getSeriesSorts();
		$options = [];

		foreach($sorts as $key => [, $label]) {
			$options[] = [$url.'&sort='.$key, $label, $key === $sort];
		}

		return \main\DesignUi::getChipDropdown(\Asset::icon('sort-down').' '.$sorts[$sort][0], $options);

	}

	/**
	 * Par tri, le libellé du jeton puis celui de la liste : le jeton abrège pour laisser sa largeur à la
	 * recherche, la liste dit le tri en entier.
	 */
	public static function getSeriesSorts(): array {

		$plant = s("Tri par espèce");

		return [
			\structure\Member::PLANT => [$plant, $plant],
			\structure\Member::START => [s("Tri par implantation"), s("Tri par date d'implantation")],
			\structure\Member::HARVEST => [s("Tri par récolte"), s("Tri par date de début de récolte")],
		];

	}

	// Le filtre de la page : l'omnibox du design system, en mode local. Elle ne
	// recharge rien, elle masque les lignes qui ne portent pas les critères posés.
	//
	// Aucune suggestion n'est rendue ici : ce que le plan propose (espèces, variétés,
	// matériel) est exactement ce que ses lignes portent, et Series le relève dessus
	// quand le composant le demande.
	//
	// $cPlant : les espèces du plan (`CultivationLib::getSearchPlants()`), dont la vignette est posée sur l'enveloppe par
	// libellé, que le JS lit comme la recherche du planning (`TabUi::getSearchVignettes()`).
	public static function getSoilFilter(\Collection $cPlant = new \Collection()): string {

		$vignettes = [];

		foreach($cPlant as $ePlant) {
			$vignettes[$ePlant['name']] = \planning\TaskCardUi::getSearchVignette($ePlant);
		}

		$h = '<div class="soil-filter"'.(($vignettes === []) ? '' : ' data-vignettes="'.encode(json_encode(['plant' => $vignettes], JSON_UNESCAPED_UNICODE)).'"').'>';

			$h .= \main\OmniboxUi::get(
				placeholder: s("Espèce, variété, matériel..."),
				countLabel: s("séries"),
				id: 'place-filter',
				class: 'place-filter util-omnibox-lg',
				singleByGroup: TRUE
			);

			$h .= '<div class="place-filter-empty hide">'.s("Aucune série ne correspond à cette recherche.").'</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le PDF du plan de culture de la saison, que l'onglet Séries pose à droite de son filtre.
	 */
	public static function getCultivationPdf(\structure\Structure $eStructure, int $season): string {
		return '<a href="/series/series:downloadCultivation?id='.$eStructure['id'].'&season='.$season.'" data-ajax-download="'.s("Plan de culture {value}", $season).'.pdf" data-waiter="'.s("Création en cours").'" data-waiter-timeout="8" class="btn btn-outline-secondary">'.\main\DesignUi::getGestureLabel('file-pdf', s("PDF")).'</a>';
	}

	/**
	 * `$tool` est un geste rendu, posé devant la recherche dans la ligne de gestes du socle
	 * (`\main\DesignUi::getGesturesBar()`).
	 * `$after` est posé derrière elle, dans la même ligne.
	 * `$start` est calé au bord gauche de la ligne (`$start` de `getGesturesBar()`).
	 */
	public static function getPlanFilter(string $tool = '', string $after = '', string $start = ''): string {

		$filter = \main\OmniboxUi::get(
			placeholder: s("Espèce, variété, matériel..."),
			countLabel: s("séries"),
			id: 'series-filter',
			class: 'series-filter util-omnibox-lg'
		);

		$h = ($tool === '' and $after === '' and $start === '') ? $filter : \main\DesignUi::getGesturesBar($tool, $filter, $after, $start);

		$h .= '<div class="series-filter-empty hide">'.s("Aucune série ne correspond à cette recherche.").'</div>';

		// Le menu qu'ouvre un clic sur la graduation, vide : son contenu dépend de la
		// semaine visée, il est donc bâti au clic. Une seule liste pour les soixante
		// semaines, retrouvée par data-dropdown-id — le déroulant du framework sait la
		// chercher ailleurs que dans le frère immédiat du bouton.
		// data-dropdown-keep : le menu est un choix multiple, il ne doit pas se refermer
		// à la première case cochée. Le framework prévoit l'attribut, il n'y a pas de
		// raison de réécrire une fermeture.
		$h .= '<div class="dropdown-list series-week-list" data-dropdown-id="series-week-list" data-dropdown-keep></div>';

		$h .= '<script type="text/javascript">Series.weekLabels = '.json_encode([
			'family' => s("Semaines"),
			'title' => s("Semaine"),
			'titlePlural' => s("Semaines"),
			'to' => s("à"),
			'all' => s("Toutes"),
			'empty' => s("Rien cette semaine-là"),
			'months' => [s("janvier"), s("février"), s("mars"), s("avril"), s("mai"), s("juin"), s("juillet"), s("août"), s("septembre"), s("octobre"), s("novembre"), s("décembre")],
		]).';</script>';

		return $h;

	}

	public static function getSeriesCategories(\structure\Structure $eStructure): array {

		$categories = [
			\structure\Member::AREA => s("Séries"),
			\structure\Member::HARVESTING => s("Récoltes"),
			\structure\Member::WORKING_TIME => s("Temps de travail"),
		];

		if($eStructure->conf(\structure\Feature::class)['time'] === FALSE) {
			unset($categories[\structure\Member::WORKING_TIME]);
		}

		return $categories;

	}

	protected static function getSoilViewUrl(\structure\Structure $eStructure, string $view, ?int $season = NULL): string {

		return match($view) {
			\structure\Member::PLAN => \structure\StructureUi::urlSoil($eStructure, $season).'?view='.\structure\Member::PLAN,
			\structure\Member::GARDEN => \structure\StructureUi::urlSoil($eStructure, $season).'?view='.\structure\Member::GARDEN,
			\structure\Member::ROTATION => \structure\StructureUi::urlHistory($eStructure, $season),
		};

	}

	/**
	 * La recherche de l'onglet Rotations, dans la ligne de gestes sous les onglets : une omnibox en mode navigation, comme
	 * celle du Plan et de la Liste, dont chaque critère est un paramètre de l'adresse. Elle propose la famille, puis,
	 * une famille choisie, son retour sur les saisons de la grille, et les seules planches permanentes. $found, NULL sans
	 * recherche, compte les planches trouvées. $after porte les gestes qui suivent la recherche.
	 */
	protected static function getRotationSearch(\Search $search, array $seasons, ?int $found, string $after): string {

		$seen = [];
		$firstSeason = first($seasons);
		$lastSeason = last($seasons);

		foreach($seasons as $season) {

			if($season !== $firstSeason) {
				$seen[$season] = s("jamais entre {start} et {stop}", ['start' => $season, 'stop' => $firstSeason]);
			} else {
				$seen[$season] = s("jamais en {value}", $season);
			}

		}

		for($i = 1; $i <= count($seasons); $i++) {
			$seen[$i] = p("exactement {value} fois entre {start} et {stop}", "exactement {value} fois entre {start} et {stop}", $i, ['start' => $lastSeason, 'stop' => $firstSeason]);
		}

		// La ligne « Pas vu sur la période » de l'analyse des rotations (`AnalyzeUi`) mène ici avec `seen=0`, qui compte
		// les arrivées : une pérenne posée avant la grille et restée en place n'en a aucune, sans être « jamais vue »
		if($search->get('seen') === 0) {
			$seen[0] = s("jamais arrivée entre {start} et {stop}", ['start' => $lastSeason, 'stop' => $firstSeason]);
		}

		$ePlantFamily = $search->get('family');
		$last = $search->get('last');

		// Les titres de la liste, que `chips` et les jetons reprennent
		$groupFamily = s("Famille");
		$groupSeen = s("Cultivée");
		$groupBed = s("Planches");

		$fields = [];

		// Le retour ne se cherche qu'une famille choisie, et passe alors en tête de liste, devant les familles
		if($ePlantFamily->notEmpty()) {

			// `last` vient d'un lien qui cherche la dernière saison où la famille a été vue : un `seen` choisi le remplace
			if($last !== NULL) {
				$fields[] = [
					'name' => 'last',
					'group' => $groupSeen,
					'values' => [$last => s("pour la dernière fois en {value}", $last)],
				];
			}

			$fields[] = [
				'name' => 'seen',
				'group' => $groupSeen,
				'values' => $seen,
			];

		}

		$fields[] = [
			'name' => 'bed',
			'group' => $groupBed,
			'values' => [1 => s("Uniquement les planches permanentes")],
			'tokens' => [1 => s("Planches permanentes")],
			'chips' => TRUE,
		];

		$fields[] = [
			'name' => 'family',
			'group' => $groupFamily,
			'values' => $search->get('cPlantFamily')->makeArray(function($e, &$key) {
				$key = $e['id'];
				return $e['name'];
			}),
			'chips' => TRUE,
		];

		$searchUrl = new \Search([
			'family' => $ePlantFamily->empty() ? NULL : $ePlantFamily['id'],
			'last' => $last,
			'seen' => ($last === NULL) ? $search->get('seen') : NULL,
			'bed' => $search->get('bed'),
		]);

		$url = LIME_REQUEST_PATH;
		$suggestions = \main\OmniboxUi::getSearchSuggestions($searchUrl, $fields, $url);

		// Retirer la famille retire aussi son retour, que rien ne montre plus sans elle
		$withoutFamily = $url.($search->get('bed') ? '?bed=1' : '');

		foreach($suggestions as $key => $suggestion) {
			if($suggestion['group'] === $groupFamily and ($suggestion['selected'] ?? FALSE)) {
				$suggestions[$key]['url'] = $withoutFamily;
			}
		}

		// Les jetons se lisent comme une phrase, la famille en premier. Le retour par défaut, jamais vue sur les saisons
		// de la grille, que la page pose sans lui (`/ferme/{id}/rotation`), n'a pas de jeton : le retirer ne mènerait à
		// rien d'autre. La liste le montre retenu.
		$tokens = [];

		foreach(\main\OmniboxUi::getSearchTokens($searchUrl, [last($fields), ...array_slice($fields, 0, -1)], $url) as $token) {

			if($token['group'] === $groupFamily) {
				$token['url'] = $withoutFamily;
			} else if($token['group'] === $groupSeen and $token['value'] === (string)$lastSeason) {
				continue;
			}

			$tokens[] = $token;

		}

		$omnibox = \main\OmniboxUi::get(
			suggestions: $suggestions,
			tokens: $tokens,
			placeholder: s("Famille..."),
			count: ($found === NULL) ? NULL : p("{value} planche", "{value} planches", $found),
			clear: ($tokens === []) ? NULL : $url,
			class: 'util-omnibox-lg',
			singleByGroup: TRUE,
			chips: [$groupFamily, $groupBed],
			scroll: TRUE
		);

		// L'enveloppe porte la largeur de la recherche, la même vide ou pleine (`zone-rotation-search`)
		return '<div class="zone-rotation-search">'.\main\DesignUi::getGesturesBar('', $omnibox, $after).'</div>';

	}

	public static function getAnalyzeWorkingTime(\structure\Structure $eStructure, array $years, int $selectedYear, ?int $selectedMonth, ?string $selectedWeek, string $selectedView): string {

		$tools = '';

		if($selectedView === \structure\Member::TIME or $selectedView === \structure\Member::TEAM) {

			$tools .= '<a class="dropdown-toggle btn btn-outline-secondary" data-dropdown="bottom-end">'.\Asset::icon('calendar3').'</a>';
			$tools .= '<div class="dropdown-list dropdown-list-minimalist">';
				$tools .= \util\FormUi::weekSelector(
					$selectedYear,
					\util\HttpUi::setArgument(LIME_REQUEST, 'week', '__CURRENT__'),
					\util\HttpUi::setArgument(LIME_REQUEST, 'month', '__CURRENT__'),
					defaultWeek: $selectedWeek,
					showYear: FALSE
				);
			$tools .= '</div>';

		}

		$categories = self::getAnalyzeWorkingTimeCategories();

		return \main\DesignUi::getPageHeader(
			$categories[$selectedView],
			context: new \work\AnalyzeUi()->getYear($years, $selectedYear, $selectedMonth, $selectedWeek, fn($year) => \structure\StructureUi::urlAnalyzeWorkingTime($eStructure, $year, $selectedView)),
			tools: $tools,
			pages: new \main\DesignUi()->getPagesFromCategories($categories, fn(string $view) => \structure\StructureUi::urlAnalyzeWorkingTime($eStructure, $selectedYear, $view), $selectedView)
		);

	}

	protected static function getAnalyzeWorkingTimeCategories(): array {
		return [
			\structure\Member::TIME => s("Temps de travail à la ferme"),
			\structure\Member::TEAM => s("Temps de travail de l'équipe"),
			\structure\Member::PACE => s("Productivité à la ferme"),
			\structure\Member::PERIOD => s("Saisonnalité du travail"),
		];
	}

	public static function getAnalyzeCultivation(\structure\Structure $eStructure, array $seasons, int $selectedSeason, string $selectedView): string {

		$tools = match($selectedView) {
			\structure\Member::PLANT => '<a '.attr('onclick', 'Lime.Search.toggle("#analyze-plant-search")').' class="btn btn-only-icon btn-outline-secondary">'.\Asset::icon('search').'</a>',
			\structure\Member::FAMILY => '<a '.attr('onclick', 'Lime.Search.toggle("#analyze-family-search")').' class="btn btn-only-icon btn-outline-secondary">'.\Asset::icon('search').'</a>',
			\structure\Member::AREA, \structure\Member::ROTATION => ''
		};

		$settings = match($selectedView) {
			\structure\Member::ROTATION => '<a href="/map/configuration:updateCrop?structure='.$eStructure['id'].'&id='.$eStructure->conf(\map\Configuration::class)['id'].'" class="btn btn-only-icon btn-color-primary">'.\Asset::icon('gear-fill').'</a>',
			\structure\Member::AREA, \structure\Member::PLANT, \structure\Member::FAMILY => ''
		};

		$season = match($selectedView) {
			\structure\Member::AREA => '',
			\structure\Member::PLANT, \structure\Member::FAMILY, \structure\Member::ROTATION => new \plant\AnalyzeUi()->getSeason($seasons, $selectedSeason, fn(int $season) => \structure\StructureUi::urlAnalyzeCultivation($eStructure, $season, $selectedView))
		};

		$categories = self::getAnalyzeCultivationCategories();

		return \main\DesignUi::getPageHeader(
			$categories[$selectedView],
			tools: $tools,
			pages: new \main\DesignUi()->getPagesFromCategories($categories, fn(string $view) => \structure\StructureUi::urlAnalyzeCultivation($eStructure, $selectedSeason, $view), $selectedView),
			settings: $settings,
			season: $season
		);

	}

	protected static function getAnalyzeCultivationCategories(): array {
		return [
			\structure\Member::AREA => s("Surfaces cultivées"),
			\structure\Member::PLANT => s("Espèces cultivées"),
			\structure\Member::FAMILY => s("Familles cultivées"),
			\structure\Member::ROTATION => s("Rotations"),
		];
	}

}
?>
