<?php
class StructureTemplate extends RootTemplate implements DynamicTemplate {

	use MastheadTemplate;
	use StructureNavTemplate;

	public string $template = 'structure ';

	public ?string $mainTitle = NULL;

	public ?string $nav = NULL;
	public ?string $subNav = NULL;
	public ?string $subNavTarget = NULL;

	/**
	 * L'entrée « Les nouveautés » du groupe Bureau paraît-elle ? Seuls les écrans qui ont lu les nouvelles
	 * le posent (`dashboard.v.php`, `preference.v.php`). Ailleurs, le groupe les demande au premier
	 * passage sur l'univers (`dashboard\PilotageUi`).
	 */
	public ?bool $news = NULL;

	/**
	 * La météo du groupe Bureau (L52), telle que `DashboardLib::loadHome()` la rend. Même régime que
	 * `$news` : seuls l'accueil et son réglage la lisent, et ailleurs le groupe la demande au premier
	 * passage sur l'univers, la prévision coûtant des requêtes que tous les écrans paieraient.
	 */
	public ?array $home = NULL;

	/**
	 * L'entrée choisie dans le groupe Bureau par un écran qui y vit, `dashboard` pour l'accueil et son
	 * réglage, `note` (L47) ou `news` (L50) : le groupe reste affiché et l'entrée choisie. Elle se nomme
	 * comme `$nav` et `$subNav`, le groupe étant la section `home` du gabarit.
	 */
	public ?string $homeNav = NULL;

	private ?array $gestures = NULL;

	public function __construct() {

		parent::__construct();

		\Asset::css('main', 'template-structure.css');

		self::buildAssets();

	}

	/** La tête de l'écran est le titre de la page : le menu de la ferme n'en porte aucun. */
	public function getTitleLevel(): int {
		return 1;
	}

	public function build(Closure $callback): mixed {

		// Une AMAP, un réseau et un groupe de formation ont leur gabarit (`AmapTemplate`, `NetworkTemplate`),
		// et un autre groupe le sien, qui hérite de celui-ci (`CommunityTemplate`) : une route qui les
		// rendrait ici leur montrerait les menus d'une ferme. Le groupe ne passe que sous son gabarit, que
		// seul `CommunityAction` donne à une vue d'un autre type ; une `ViewAction` simple instancie le type
		// que la vue déclare (`View::getTemplate()`), donc une vue typée `StructureTemplate` ouverte sur un
		// groupe lève ici.
		switch($this->data->eStructure['type']) {

			case \structure\Structure::COMMUNITY :
				if($this->servesGroup() === FALSE) {
					throw new NotExpectedAction('Unexpected community');
				}
				break;

			case \structure\Structure::AMAP :
				throw new NotExpectedAction('Unexpected AMAP');

		}

		return parent::build($callback);

	}

	protected function buildAjax(string $stream): AjaxTemplate {

		$this->buildSections();

		$t = parent::buildAjax($stream);
		$t->qs('body')->removeAttribute('data-section');

		// Le `<body>` n'est pas remplacé en navigation ajax : un panneau laissé ouvert survivrait à la
		// navigation et s'afficherait par dessus l'écran d'arrivée.
		$t->qs('body')->removeAttribute('data-panel');

		// `#structure-nav` n'est pas remplacé non plus tant que la structure reste la même (`updateHeader`,
		// `main/static/js/instruction.js`), le groupe Bureau pas davantage : ce qu'il a lu vaut jusqu'au
		// rechargement, et seule l'entrée choisie suit l'écran.
		if($this->hasHome()) {

			// Un écran qui a lu les nouvelles confirme l'entrée qu'un écran hors du groupe Bureau a laissée avec
			// son adresse, ou la retire. Le sélecteur ne vise que l'entrée encore à confirmer, l'entrée déjà
			// confirmée restant.
			if($this->news !== NULL) {

				$node = $t->qs('#'.\dashboard\PilotageUi::getNewsId().'[data-url]');

				$news = new \dashboard\PilotageUi()->getNews($this->data->eStructure, NULL, news: $this->news);

				if($news !== '') {
					$node->outerHtml($news);
				} else {
					$node->remove();
				}

			}

			// La météo, au même régime : l'emplacement seul est visé, et ce que le groupe porte déjà reste
			// jusqu'au rechargement.
			if($this->home !== NULL) {
				$t->qs('#'.\dashboard\PilotageUi::getHomeId().'[data-url]')->outerHtml(new \dashboard\PilotageUi()->getHome($this->data->eStructure, $this->home));
			}

			$t->qsa('#structure-pilotage [data-home-nav].selected')->removeClass('selected');

			if($this->homeNav !== NULL) {
				$t->qs('#structure-pilotage [data-home-nav="'.$this->homeNav.'"]')->addClass('selected');
			}

		}

		return $t;

	}

	protected function buildHtml(string $stream): string {

		$this->buildSections();

		return parent::buildHtml($stream);

	}

	protected function buildAjaxHeader(AjaxTemplate $t): void {

		$t->package('main')->updateHeader(
			$this->nav,
			$this->subNav,
			$this->subNavTarget,
			$this->getStructureSections(),
			// Le pied fait partie de l'en-tête : quand il est réécrit en entier, il le reçoit comme `getHeader()`.
			$this->getStructureNav().$this->getNavFoot(),
			new \structure\MenuUi()->getBreadcrumbs($this->data->eStructure, $this->nav, $this->subNav),
			$this->data->eStructure['id'],
		);

	}

	/** Le gabarit est-il celui d'un groupe ? Seul `CommunityTemplate` le dit, et `build()` le lit. */
	protected function servesGroup(): bool {
		return FALSE;
	}

	/**
	 * L'onglet Bureau n'est posé que là où l'accueil est le point d'arrivée : une AMAP ou une structure
	 * sans Pilotage a la navigation sans lui.
	 */
	protected function hasHome(): bool {
		return \dashboard\DashboardSetting::isEnabled($this->data->eStructure);
	}

	/**
	 * Les univers ouverts à cette structure pour ce membre, sortis du rendu : les onglets et la barre
	 * du téléphone les lisent tous deux ici. Deux listes construites séparément divergeraient.
	 */
	protected function getSections(): array {

		$eStructure = $this->data->eStructure;

		$sections = [];

		if($eStructure->assertProduction()) {
			$sections['production'] = [\Asset::icon('leaf'), s("Production")];
		}

		if($eStructure->assertCommercialisation()) {
			$sections['commercialisation'] = [\Asset::icon('basket3'), s("Vente")];
		}

		if($eStructure->assertAccounting()) {
			$sections['accounting'] = [\Asset::icon('piggy-bank'), s("Gestion")];
		}

		if($eStructure->canManage() or $eStructure->canManageAccounting()) {
			$sections['settings'] = [\Asset::icon('sliders'), s("Paramètres")];
		}

		return $sections;

	}

	/**
	 * Les univers que portent les jetons de la colonne. Paramètres n'en est pas un : il se pose au pied
	 * de la colonne, sans jeton (`getNavSettings()`), et reste dans `getSections()`, qui nomme aussi ses
	 * onglets et son icône dans la rangée de la tablette et la barre du téléphone.
	 */
	protected function getUniverseSections(): array {
		return array_diff_key($this->getSections(), ['settings' => TRUE]);
	}

	/**
	 * Le nombre d'icônes que la liste des univers porte. Bureau en ajoute une au
	 * rendu sans entrer dans `getSections()` : le compte vit donc ici et non chez chaque appelant, sinon la classe
	 * de la liste désigne une autre largeur que celle de son contenu. Paramètres n'y entre pas : la classe ne
	 * règle que la grille de la colonne, qui le masque.
	 */
	protected function getSectionsCount(): int {

		$nSections = count($this->getUniverseSections());

		if($this->hasHome()) {
			$nSections++;
		}

		return $nSections;

	}

	protected function getStructureSections(): string {

		// La structure que l'en-tête porte, que `updateHeader` compare à celle de l'écran d'arrivée.
		$hasEntry = $this->hasEntry();

		// Quand le « + » est dans la tête de la colonne (`getNavEntry()`), la colonne masque celui de la rangée, qui
		// se range comme sans lui.
		$entryInRow = ($hasEntry and $this->hasDashboardNav() === FALSE);

		$h = '<div id="structure-nav-sections" class="structure-nav-sections-'.$this->getSectionsCount().($entryInRow ? ' structure-nav-sections-entry' : '').'" data-structure="'.$this->data->eStructure['id'].'">';

			if($this->hasHome()) {
				$h .= $this->getHome();
			}

			// Paramètres ferme la rangée, en jeton comme les univers à la tablette. Au bureau, la colonne le
			// porte à son pied, et le téléphone retire la rangée pour sa barre du bas (`template-structure.css`).
			foreach($this->getSections() as $name => [$icon, $label]) {

				$h .= '<a '.$this->getSectionGestures().' data-section="'.$name.'" class="structure-nav-section structure-nav-section-'.$name.'">';
					$h .= '<span class="structure-nav-section-icon">';
						$h .= $icon;
					$h .= '</span>';
					$h .= '<span class="structure-nav-section-label">'.$label.'</span>';
				$h .= '</a>';

			}

			// Le « + » ferme la rangée, après les univers. Au téléphone, qui retire la rangée, c'est la case de la
			// barre du bas qui ouvre son éventail (`EntryUi::getCreateBar()`).
			if($hasEntry) {
				$h .= $this->getEntryCreate();
			}

		$h .= '</div>';
		
		return $h;
		
	}

	/**
	 * Les onglets de la structure, qui sont aussi le panneau du téléphone : la barre d'univers en bas de
	 * l'écran, et le panneau qui s'ouvre en feuille quand on touche un univers. C'est la largeur de
	 * l'écran qui choisit (`template-structure.css`).
	 */
	protected function getStructureNav(): string {

		$gestures = $this->hasEntry() ? [] : $this->getGestures();

		$titles = [];
		$creates = [];

		foreach($this->getSections() as $section => [, $label]) {

			$titles[$section] = $label;
			$creates[$section] = array_key_exists($section, $gestures) ? $this->getTabsCreate([$section => $gestures[$section]]) : '';

		}

		if($this->hasHome()) {

			$titles = ['home' => s("Bureau")] + $titles;
			$creates['home'] = '';

			$home = new \dashboard\PilotageUi()->get($this->data->eStructure, $this->news, $this->home, $this->homeNav);

		} else {
			$home = NULL;
		}

		return new \structure\MenuUi()->getMainTabs($this->data->eStructure, $this->nav, $this->subNav, $titles, $creates, $home);

	}

	protected function getHeader(): string {

		$h = $this->getStructureSections();
		$h .= $this->getStructureNav();
		$h .= $this->getNavFoot();

		return $h;

	}

	protected function getFooterUsageLinks(): array {

		$links = parent::getFooterUsageLinks();
		return array_merge($links, self::getSitePageLinks(s("Données des producteurs"), 'data'));

	}

	protected function getFooter() {

		$h = '';

		if($this->footer === NULL) {
			$h .= $this->getDefaultFooter();
		} else {
			$h .= $this->footer;
		}

		$h .= parent::getFooter();

		return $h;

	}

	protected function getMain(string $stream):string {

		if($this->main) {

			$h = $this->getMainTitle();
			$h .= $this->main;
			$h .= $this->getInterstitial();

			return $this->getMastheadScreen($h);

		} else {

			$h = $this->getMainTitle();

			// L'astuce ouvre le contenu, dans le container qui lui donne ses marges.
			$tip = $this->data->tip ? new \structure\TipUi()->getTip($this->data->eStructure, $this->data->tip) : '';

			if($this->mainContainer) {
				$h .= '<div class="container structure-template-main-container"'.$this->getMastheadStyle().'>'.$this->getVatZoneChange().$this->getHasVatEnabled().$tip.$this->getContent($stream).'</div>';
			} else {
				$h .= $tip.$this->getContent($stream);
			}

			$h .= $this->getInterstitial();

			return $this->getMastheadScreen($h);

		}

	}

	/** Le contenu de l'écran, sous sa tête : le flux de la vue, qu'un gabarit qui hérite de celui-ci peut précéder. */
	protected function getContent(string $stream): string {
		return $stream;
	}

	/**
	 * La structure vient de devenir redevable de la TVA, ou de programmer son passage, et ses ventes prennent le taux
	 * de chaque produit. Lu ici pour la même raison que le changement d'adresse ci-dessous.
	 */
	protected function getHasVatEnabled(): string {

		$message = \structure\ConfigurationLib::pullHasVatEnabled($this->data->eStructure);

		if($message === []) {
			return '';
		}

		return new \structure\ConfigurationUi()->getHasVatEnabled($this->data->eStructure, $message['products'], $message['effectiveAt']);

	}

	/**
	 * Ce que le dernier changement d'adresse a fait de la TVA des produits. Le message
	 * ne se lit qu'ici, où il a sa place en tête du contenu : une page sans ce
	 * container le laisse en session à la suivante, au lieu de le consommer sans
	 * l'avoir montré.
	 */
	protected function getVatZoneChange(): string {

		$vatZoneChange = \structure\StructureLib::pullVatZoneChange($this->data->eStructure);

		if($vatZoneChange === []) {
			return '';
		}

		return new \product\VatZoneUi()->getChange($this->data->eStructure, $vatZoneChange);

	}

	/**
	 * L'interstitiel demandé par l'URL, s'il y en a un.
	 *
	 * Ici plutôt que dans chaque écran : n'importe quelle page de ferme peut en
	 * porter un, il suffit que le lien qui y mène le demande. Le contenu arrive par
	 * une seconde requête, pour que la page s'affiche d'abord et la modale par
	 * dessus.
	 */
	protected function getInterstitial(): string {

		$name = \structure\InterstitialLib::getRequested($this->data->eStructure);

		if($name === NULL) {
			return '';
		}

		$url = \structure\StructureUi::urlInterstitial($this->data->eStructure, $name);

		// Le paramètre disparaît de la barre d'adresse avant même le chargement : il a
		// été consommé, et le laisser rejouerait l'interstitiel au moindre
		// rafraîchissement ou au retour arrière depuis la modale. `replaceState` plutôt
		// qu'une redirection : la page est déjà là, et la recharger pour une histoire
		// d'URL se verrait.
		$request = \util\HttpUi::removeArgument(LIME_REQUEST, \structure\InterstitialLib::PARAMETER);

		$h = '<div onrender="';
			$h .= 'history.replaceState(history.state, \'\', \''.$request.'\'); ';
			$h .= 'new Ajax.Navigation(this).url(\''.$url.'\').fetch()';
		$h .= '"></div>';

		return $h;

	}

	/**
	 * La tête de l'écran (`util-masthead`), à la teinte de l'univers ouvert, sans vignette. Son nœud est
	 * celui que la tête collante, le jour du planning (`planning.js`) et les onglets qui montent dans la
	 * tête (`component.css`) visent par sa classe ; il porte la teinte, le filet et le `.container` du
	 * contenu, et l'étage où montent les onglets est son pied.
	 */
	protected function getMainTitle(): string {

		if($this->mainTitle) {
			return $this->getMastheadElement($this->mainTitle, 'structure-template-main-title '.$this->getMastheadClass(), $this->getMastheadStyle());
		} else {
			return '';
		}

	}

	/**
	 * La tête d'un écran de structure garde ses gestes, sur la ligne du titre et en boutons séparés, comme
	 * avant la bande (décidé le 2026-10-31) : la barre reste au groupe, au réseau et à l'AMAP.
	 */
	protected function hasMastheadGestures(): bool {
		return FALSE;
	}

	/**
	 * La classe qui pose la teinte de la tête, celle de l'univers ouvert, et son filet
	 * (`util-masthead-bordered`). Le Bureau et tout écran hors des quatre univers prennent celle du
	 * Bureau.
	 */
	protected function getMastheadClass(): string {

		return match($this->section) {
			'production' => 'util-masthead-production',
			'commercialisation' => 'util-masthead-commercialisation',
			'accounting' => 'util-masthead-accounting',
			'settings' => 'util-masthead-settings',
			default => 'util-masthead-home',
		}.' util-masthead-bordered';

	}

	/**
	 * L'attribut `style` qu'un gabarit qui hérite de celui-ci pose sur la tête et sur le corps de l'écran, ou la
	 * chaîne vide : une ferme prend la teinte de son univers par sa classe (`getMastheadClass()`).
	 */
	protected function getMastheadStyle(): string {
		return '';
	}

	/**
	 * `structure-phone` dit que la barre du téléphone et sa feuille sont celles de ce gabarit
	 * (`template-structure.css`), que le réseau et l'AMAP posent aussi sans être des structures
	 * (`GroupTemplate::hasPhoneFrame()`). Le mot s'ajoute ici et non dans `$template`, qu'un écran réécrit.
	 */
	protected function getTemplate(): string {
		return parent::getTemplate().' structure-phone';
	}

	protected function getNav(): string {

		$h = $this->getNavTop();

		$h .= $this->getBar();

		if($this->hasSelector()) {
			$h .= $this->getSelector();
		}

		return $h;

	}

	/**
	 * La navigation d'une structure dont le tableau de bord est ouvert (décidé le 2026-10-31) : le « + » de saisie
	 * se pose dans la tête de la colonne, à droite de la cloche (`getNavEntry()`). Ailleurs, la navigation reste
	 * celle d'avant.
	 */
	protected function hasDashboardNav(): bool {
		return ($this->data->isLogged and \dashboard\DashboardSetting::isEnabled($this->data->eStructure));
	}

	// Les écrans d'une ferme ne s'ouvrent qu'à qui a le droit de la lire (`Structure::canRead()`) : sa barre
	// montre à tous ses lecteurs sa marque et la liste de leurs structures.
	protected function isNavMember(): bool {
		return TRUE;
	}

	/** Le pied de la colonne : Paramètres, puis le compte calé à droite. */
	protected function getNavFoot(): string {

		$h = '<div class="structure-nav-foot">';
			$h .= $this->getNavSettings();
			$h .= $this->getNavAccount('top');
		$h .= '</div>';

		return $h;

	}

	/**
	 * Paramètres au pied de la colonne, écrit à côté de son icône : sans jeton, il doit se lire seul. Le
	 * geste est celui d'un univers, qui ouvre ses onglets sans quitter l'écran, au-dessus de lui.
	 */
	protected function getNavSettings(): string {

		$sections = $this->getSections();

		if(array_key_exists('settings', $sections) === FALSE) {
			return '';
		}

		[$icon, $label] = $sections['settings'];

		$h = '<a '.$this->getSectionGestures().' data-section="settings" class="structure-nav-settings">';
			$h .= $icon;
			$h .= '<span>'.$label.'</span>';
			$h .= \Asset::icon('chevron-up');
		$h .= '</a>';

		return $h;

	}

	/**
	 * La barre d'univers du téléphone, en bas de l'écran : Bureau, les univers et Paramètres, dont
	 * un toucher ouvre le panneau en feuille. Ni le nom de la structure, ni la cloche, ni le compte : la
	 * barre du haut les porte déjà (`getNavActions()`).
	 * Paramètres y reste une icône parmi les univers, et la barre du haut le masque à cette largeur.
	 */
	protected function getBar(): string {

		$h = '<div class="structure-bar">';

			if($this->hasHome()) {
				$h .= $this->getHome();
			}

			foreach($this->getSections() as $name => [$icon, $label]) {
				$h .= '<a '.$this->getSectionGestures().' data-section="'.$name.'" class="structure-nav-section structure-nav-section-'.$name.'">';
					$h .= '<span class="structure-nav-section-icon">'.$icon.'</span>';
					$h .= '<span class="structure-nav-section-label">'.$label.'</span>';
				$h .= '</a>';
			}

			if($this->hasEntry()) {
				$h .= new \entry\EntryUi()->getCreateBar();
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le jeton ouvre le groupe Bureau comme les autres univers (« Pilotage » jusqu'à L52, renommé par
	 * le 2026-10-17), et ne mène nulle part de lui-même : le tableau de bord se rejoint par son
	 * entrée dans le groupe, comme les notes et « Les nouveautés » (« Supprime le clic direct sur le menu
	 * Bureau », 2026-10-19, qui revient sur L52).
	 */
	protected function getHome(): string {

		$h = '<a '.$this->getSectionGestures().' data-section="home" class="structure-nav-section structure-nav-section-home">';
			$h .= '<span class="structure-nav-section-icon">'.\Asset::icon('cup-hot').'</span>';
			$h .= '<span class="structure-nav-section-label">'.s("Bureau").'</span>';
		$h .= '</a>';

		return $h;

	}

	/**
	 * Le « + » du champ de saisie, devant la cloche, et la sixième case de la barre du téléphone
	 * (`EntryUi::getCreate()`), pour les membres qui peuvent écrire au moins une de ses intentions, le droit de sa
	 * page (`entry.p.php`). Sans lui, les gestes restent dans le « + » des titres d'univers (`getTabsCreate()`).
	 */
	protected function hasEntry(): bool {
		return (\entry\EntryLib::getAllowed($this->data->eStructure) !== []);
	}

	/**
	 * Le « + » et son éventail : les vignettes rangées pour l'univers de l'écran, et le champ. Il vit dans la
	 * rangée des univers, que la navigation ne réécrit pas au sein d'une même structure : `updateHeader`
	 * (`instruction.js`) le reprend à chaque écran.
	 */
	protected function getEntryCreate(): string {

		[$gestures, $allowed, $order] = $this->getEntryVignettesSource();

		return new \entry\EntryUi()->getCreate($gestures, $allowed, $order, new \entry\EntryUi()->getMenu($this->data->eStructure));

	}

	private function getEntryVignettesSource(): array {

		$gestures = $this->getGestures();
		$allowed = array_keys(\entry\EntryLib::getAllowed($this->data->eStructure));

		// Une vignette porte le nom de son intention, qu'un verbe voisin peut ouvrir sans elle : l'intervention ouvre
		// l'intervention faite (`EntryUi::getVignettes()`). L'ordre range donc toutes les intentions, et les gestes.
		$order = \entry\EntryLib::sortCreate(array_merge(array_keys(\entry\EntryLib::getIntentions()), ...array_map(array_keys(...), array_values($gestures))), $this->section);

		return [$gestures, $allowed, $order];

	}

	protected function getTabsCreate(array $gestures): string {

		$h = '<a class="structure-tabs-create" data-dropdown="bottom-start">'.\Asset::icon('plus-lg').'</a>';

		$h .= '<div class="dropdown-list">';
			$h .= $this->getCreateList($gestures);
		$h .= '</div>';

		return $h;

	}

	protected function getCreateList(array $gestures): string {

		$sections = $this->getSections();

		$h = '<div class="dropdown-title">'.s("Saisir").'</div>';

		foreach($gestures as $section => $entries) {

			if(count($gestures) > 1) {
				$h .= '<div class="dropdown-subtitle">'.$sections[$section][1].'</div>';
			}

			foreach($entries as $gesture) {

				[$icon, $label, $url] = $gesture;

				$link = array_key_exists('query', $gesture) ? 'data-ajax="'.$url.'" data-ajax-method="get"' : 'href="'.$url.'"';

				$h .= '<a '.$link.' class="dropdown-item dropdown-item-icon">'.\Asset::icon($icon).'<span>'.$label.'</span></a>';

			}

		}

		return $h;

	}

	/**
	 * Les gestes de création, par univers puis par clé : `[icône, libellé, adresse]`, puis l'intention du champ
	 * de saisie qui fait le geste, `vignette` pour un geste qui est aussi une vignette du « + » du champ
	 * (`EntryUi::getCreate()`), et `query` pour une adresse qui répond sur la page au lieu d'y mener.
	 */
	protected function getGestures(): array {

		if($this->gestures !== NULL) {
			return $this->gestures;
		}

		$eStructure = $this->data->eStructure;
		$sections = $this->getSections();

		$gestures = [];

		if(
			array_key_exists('production', $sections) and
			new \series\Task(['structure' => $eStructure])->assertCreate()
		) {

			// Le quatrième élément nomme l'intention du champ de saisie qui fait le geste : le champ la pose au
			// lieu d'ouvrir l'adresse (`EntryUi::getMenu()`), que le « + » garde.
			$gestures['production'] = [
				'intervention' => ['calendar-plus', s("Une intervention"), \planning\TaskCreateUi::url($eStructure, 'taskWeek', \Clock::week(), status: \series\Task::TODO), 'intervention'],
			];

			if(\planning\HarvestWeekLib::canHarvest($eStructure)) {
				// La recherche puis le pavé, sur la page où l'on est (`harvestWeek:opener`) : une requête, pas une navigation
				$gestures['production']['harvest'] = ['basket2', s("Une récolte"), \planning\HarvestKeypadUi::urlOpener($eStructure, 'menu'), 'harvest', 'query' => TRUE];
			}

		}

		// L'univers de la commercialisation n'existe que sous `acceptCommercialisation()`, qui porte la garde de
		// l'application. Chaque geste est gardé par le droit et l'état de ce qu'il crée, et la vente nomme
		// l'intention du champ de saisie qui la fait (`EntryObserverUi::getIntentions()`).
		if(array_key_exists('commercialisation', $sections)) {

			$gesturesSection = [];

			if(new \selling\Sale(['structure' => $eStructure])->assertCreate()) {
				$gesturesSection['sale'] = ['basket3', s("Une vente"), '/selling/sale:createCollection?structure='.$eStructure['id'], 'sale'];
			}

			if(new \selling\Customer(['structure' => $eStructure])->assertCreate()) {
				$gesturesSection['customer'] = ['person', s("Un client"), '/selling/customer:create?structure='.$eStructure['id']];
			}

			if($gesturesSection !== []) {
				$gestures['commercialisation'] = $gesturesSection;
			}

		}

		// La comptabilité porte le droit de chacun de ses gestes : le justificatif se dépose sans le droit
		// d'écrire, que l'écriture demande.
		if(array_key_exists('accounting', $sections)) {

			$gesturesSection = self::getAccountingGestures($eStructure);

			if($gesturesSection !== []) {
				$gestures['accounting'] = $gesturesSection;
			}

		}

		$this->gestures = $gestures;

		return $gestures;

	}

	/**
	 * Les gestes de la gestion. Le justificatif suit les gardes de son écran de dépôt, qu'il y ait
	 * un exercice ou non : il ne s'écrit dans aucun (décidé le 2026-11-02). `cFinancialYear?()` ouvre la
	 * base de la structure, où `Proof::canCreate()` lit le droit de dépôt.
	 *
	 * Sans l'offre qui ouvre le dépôt (`Proof::acceptCreate()`), le geste reste proposé à qui a le droit de
	 * déposer et mène à la page des justificatifs, qui porte l'affiche de l'offre (décidé le 2026-11-16). Une
	 * structure qui n'a ni l'offre ni le module de gestion y trouve la présentation des justificatifs (décidé le
	 * 2026-12-12), sans que rien ne lise sa base.
	 *
	 * L'écriture part dans l'exercice regardé, que le formulaire prend : il doit être ouvert (décidé le
	 * 2026-10-17). Elle n'est proposée qu'avec le justificatif, et sous l'offre qui ouvre son formulaire : la
	 * promotion décidée le 2026-11-16 porte sur le justificatif seul.
	 *
	 * Le justificatif est aussi une vignette du « + » du champ de saisie (`vignette`), qui prend l'adresse du geste
	 * (décidé le 2026-11-16).
	 *
	 * Statique, ne lisant rien du gabarit : `ProofGesture.t.php` l'appelle sans en monter un.
	 */
	protected static function getAccountingGestures(\structure\Structure $eStructure): array {

		$gestureProof = [
			'cloud-upload', s("Un justificatif"),
			\structure\StructureUi::urlProofs($eStructure),
			'vignette' => ['label' => s("Justificatif"), 'icon' => 'paperclip'],
		];

		if(\proof\PreviewLib::assertPresentation($eStructure)) {
			return ['proof' => $gestureProof];
		}

		if($eStructure->canProof() === FALSE) {
			return [];
		}

		$eStructure['cFinancialYear?']();

		$eProof = new \proof\Proof();

		if($eProof->canCreate() === FALSE) {
			return [];
		}

		$acceptDeposit = $eProof->acceptCreate();

		if($acceptDeposit) {
			$gestureProof[2] = \structure\StructureUi::urlConnected('/proof/proof:create', $eStructure);
		}

		$gestures = [
			'proof' => $gestureProof,
		];

		// Un exercice vide quand la structure n'en tient aucun
		$eFinancialYear = \financialYear\FinancialYearLib::loadFinancialYear($eStructure, FALSE);

		if(
			$acceptDeposit and
			$eStructure->canManageAccounting() and
			$eFinancialYear->notEmpty() and
			$eFinancialYear['status'] === \financialYear\FinancialYear::OPEN
		) {
			$gestures['operation'] = ['journal-plus', s("Une écriture"), \structure\StructureUi::urlConnected('/journal/operation:create', $eStructure)];
		}

		return $gestures;

	}

	/**
	 * ⚠️ Les jetons du gabarit se posent ici et non dans une méthode de rendu : `RootTemplate::buildAjax()`
	 * lit `getTemplate()` avant d'appeler `getNav()`, quand `buildHtml()` fait l'inverse. Un jeton posé
	 * au rendu serait donc présent au rechargement et absent après une navigation ajax.
	 */
	protected function buildSections(): void {

		// Le « + » de la rangée et de la barre du bas règle leur place (`template-structure.css`). Il ne change qu'avec
		// la structure, qui réécrit `#structure-nav`.
		if($this->hasEntry()) {
			$this->template .= ' structure-entry ';
		}

		// Le « + » dans la tête de la colonne (`hasDashboardNav()`), qui ne change aussi
		// qu'avec la structure.
		if($this->hasDashboardNav()) {
			$this->template .= ' structure-dashboard-nav ';
		}

		// Seul le jeton : `$this->section` choisit l'écran du sélecteur de structure, que l'accueil atteint
		// déjà sans section.
		if($this->homeNav !== NULL) {
			$this->template .= ' structure-home ';
			return;
		}

		switch($this->nav) {

			case 'planning' :
			case 'cultivation' :
			case 'toolbox' :
			case 'analyze-production' :
				$this->section = 'production';
				$this->template .= ' structure-production ';
				break;

			case 'selling' :
			case 'communications' :
			case 'analyze-commercialisation' :
				$this->section = 'commercialisation';
				$this->template .= ' structure-commercialisation ';
				break;

			case 'proof' :
			case 'bank' :
			case 'preaccounting' :
			case 'cash' :
			case 'invoicing' :
			case 'accounting' :
			case 'projection' :
			case 'loan' :
				$this->section = 'accounting';
				$this->template .= ' structure-accounting ';
				break;

			case 'structure' :
			case 'feature' :
			case 'data' :
			case 'ai' :
				$this->section = 'settings';
				$this->template .= ' structure-settings ';
				break;

		}

	}

}
?>
