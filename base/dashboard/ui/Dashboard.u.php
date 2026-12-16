<?php
namespace dashboard;

/**
 * L'accueil d'une structure : l'en-tête qui dit où et quand on est, puis les blocs en trois colonnes,
 * ce qui demande un geste, ce qui se surveille et le bilan de la semaine passée.
 *
 * Ce fichier tient **le cadre** et rien d'autre : la tête, les colonnes, la cellule d'un bloc,
 * son titre, la teinte de son univers et le geste de pied qui mène à sa liste, et au groupe Bureau
 * du menu, la météo (L52). L'intérieur d'un bloc est rendu par le
 * `DashboardUi` de son package, que la convention résout depuis le préfixe de son nom. C'est ce
 * partage qui permet de déplacer un bloc sans le réécrire, et de porter demain le même contenu dans
 * une vignette du poste plutôt que dans une carte.
 *
 * Il ne nomme donc aucun bloc, et un package qui en ajoute un n'a aucune raison d'ouvrir ce fichier.
 */
class DashboardUi {

	public function __construct() {
		\Asset::css('dashboard', 'dashboard.css');
	}

	/**
	 * Une date telle que l'accueil l'écrit, dans tous les blocs qui en nomment une : le jour, et les deux
	 * seuls que le nom nomme mieux que la date. Ce sont eux que vient chercher quelqu'un qui ouvre cet
	 * écran chaque matin.
	 *
	 * « demain » garde sa date, les autres lignes d'une colonne en portant une : sans elle, la seule
	 * ligne qui n'en avait pas obligeait à la calculer depuis la date du jour, écrite en tête d'écran.
	 * « aujourd'hui » s'en passe, cette date-là étant justement celle que l'en-tête donne.
	 *
	 * `$today` et `$tomorrow` viennent du `load()` du bloc : l'heure est une donnée, et une UI qui lit
	 * l'horloge se met à décider ce qu'elle rend. Statique, parce que le constructeur charge la feuille
	 * du socle, qu'un bloc n'a pas à demander.
	 *
	 * `$withYear` vient aussi du bloc : lui seul sait à quelle période la date appartient, et si son
	 * année doit se dire. « aujourd'hui » s'en passe, pour la même raison que plus haut.
	 */
	public static function getDate(string $date, string $today, string $tomorrow, bool $withYear = FALSE): string {

		if($date === $today) {
			return s("aujourd'hui");
		}

		$format = $withYear ? \util\DateUi::DATE : \util\DateUi::DAY_MONTH;

		if($date === $tomorrow) {
			return s("demain {value}", \util\DateUi::textual($date, $format));
		}

		return lcfirst(\util\DateUi::getDayName((int)date('N', strtotime($date)))).' '.\util\DateUi::textual($date, $format);

	}

	public static function url(\structure\Structure $eStructure): string {
		return '/ferme/'.$eStructure['id'].'/accueil';
	}

	public static function urlPreference(\structure\Structure $eStructure): string {
		return self::url($eStructure).'/personnaliser';
	}

	/**
	 * Le lien « N autres … » d'un bloc qui sait montrer toute sa liste : il redemande le bloc avec
	 * `DashboardSetting::ALL`, et la route remplace le bloc seul, sans quitter l'accueil (L115).
	 * `getOthers()` en fait la dernière ligne de la liste, `getOthersLink()` le pose dans une phrase.
	 */
	public static function getOthers(\structure\Structure $eStructure, string $block, string $label): string {
		return \main\DesignUi::getRow('div', self::getOthersLink($eStructure, $block, $label));
	}

	public static function getOthersLink(\structure\Structure $eStructure, string $block, string $label): string {
		return '<a data-ajax="'.self::urlBlock($eStructure, $block, DashboardSetting::ALL).'" data-ajax-method="get">'.$label.'</a>';
	}

	/**
	 * L'adresse qui rend un bloc seul : celle que l'emplacement d'un bloc en décalé appelle pour se
	 * remplir, et celle qu'un geste du bloc rappelle pour se redessiner.
	 *
	 * `$focus` est une chaîne que le socle **transporte sans l'interpréter**, du lien que le bloc écrit
	 * jusqu'à son `load()` : c'est le bloc qui dit ce qu'elle veut dire, une date pour la carte des
	 * prochaines livraisons. Le moteur qui la nommerait « jour » rouvrirait la
	 * table de ce que les blocs montrent, que le cadre a retirée.
	 */
	public static function urlBlock(\structure\Structure $eStructure, string $block, ?string $focus = NULL, bool $setting = FALSE): string {

		$query = [];

		if($focus !== NULL) {
			$query['focus'] = $focus;
		}

		if($setting) {
			$query['setting'] = 1;
		}

		$url = self::url($eStructure).'/bloc/'.$block;

		return ($query === []) ? $url : $url.'?'.http_build_query($query);

	}

	/** Les emplacements d'un même rendu, que `blocks.js` demande ensemble en y ajoutant leurs noms. */
	public static function urlBlocks(\structure\Structure $eStructure, bool $setting = FALSE): string {
		return self::url($eStructure).'/blocs'.($setting ? '?setting=1' : '');
	}

	/** La page des nouvelles, que l'entrée « Les nouveautés » du groupe Bureau ouvre. */
	public static function urlNews(\structure\Structure $eStructure): string {
		return self::url($eStructure).'/nouveau';
	}

	/** Le panneau du « Choisir » d'un bloc, que seul un bloc qui déclare `choose` porte. */
	public static function urlChoice(\structure\Structure $eStructure, string $block): string {
		return self::url($eStructure).'/choisir/'.$block;
	}

	/**
	 * L'ouverture à toutes les structures, en haut de l'accueil et des notes (L168) : une règle que l'écran ne
	 * peut pas montrer. Elle ne se dit que tant qu'aucune offre ne se prend (`DashboardLib::isOpening()`) :
	 * ensuite, la structure qui voit encore l'écran le tient de son offre, et « pour l'instant » serait faux.
	 */
	public static function getOpening(string $screen, bool $isOpening): string {

		if($isOpening === FALSE) {
			return '';
		}

		$arguments = ['offer' => \structure\FeatureUi::getOfferFriend('pilotage')];

		$text = match($screen) {
			'dashboard' => s("Le tableau de bord est ouvert à toutes les structures pour l'instant. Il sera ensuite réservé à l'offre {offer}.", $arguments),
			'note' => s("Les notes sont ouvertes à toutes les structures pour l'instant. Elles seront ensuite réservées à l'offre {offer}.", $arguments)
		};

		return '<div class="util-block-info">'.$text.'</div>';

	}

	public static function getBlockId(string $block): string {
		return 'dashboard-block-'.$block;
	}

	/**
	 * L'écran entier, en un seul fragment : la page de structure le rend, et `/` le rendra tel quel
	 * sous son propre gabarit (lot 3).
	 *
	 * Un tableau sans bloc ni file ne rend que la tête. Rien ne vient dire qu'il est vide :
	 * ce serait une phrase sur l'interface elle-même, et l'écran d'un membre qui n'a encore rien n'est
	 * pas le lieu pour l'expliquer.
	 *
	 * `$setting` rend l'accueil en réglage (L43) : chaque titre prend sa poignée et son interrupteur,
	 * les pièces éteintes gardent leur place, et une barre ferme le réglage. Les pièces arrivent déjà
	 * chargées pour lui (`DashboardLib::load()`, `setting`), ce rendu ne décide rien de ce qu'il montre.
	 *
	 * Le réglage rend la même tête et les mêmes colonnes que l'accueil, par les mêmes méthodes
	 * (L45, lots e et f) : ce qu'on règle est ce qu'on verra. Les univers ne s'y règlent plus : ils
	 * gardent l'ordre de `DashboardSetting::SECTIONS` (retours du 01/11/2026), et chaque bloc garde
	 * son interrupteur.
	 *
	 * `$team` est l'équipe en 3D de la tête (`DashboardLib::getTeam()`), vide quand
	 * elle n'est pas montrée. Le réglage ne la reçoit pas non plus : on y range des blocs, pas des personnes.
	 *
	 * `$shortcuts` sont tous les raccourcis que le membre peut choisir, éteints compris
	 * (`DashboardLib::loadShortcuts()`, `setting`), que le réglage range sous la rangée de la tête. La
	 * rangée ne montre que ceux qu'il a gardés, qui arrivent dans `$contributions`.
	 *
	 * `$titles` sont les noms que le membre a donnés à ses colonnes (`PreferenceColumnLib::getByMember()`).
	 *
	 * `$queue` est la place de la file (`DashboardLib::getQueue()`), `NULL` quand le réglage n'en a pas.
	 */
	public function getBoard(\structure\Structure $eStructure, array $blocks, array $contributions, ?array $queue, array $today, bool $setting = FALSE, array $team = [], array $shortcuts = [], bool $welcome = FALSE, array $titles = [], bool $isOpening = FALSE): string {

		$h = '<div id="dashboard"'.($setting ? ' class="dashboard-setting"' : '').'>';

			// Au-dessus de la tête, dont la date, la roue et l'équipe se placent ensemble.
			$opening = $setting ? '' : self::getOpening('dashboard', $isOpening);

			if($opening !== '') {
				$h .= '<div class="container dashboard-opening">'.$opening.'</div>';
			}

			$h .= $this->getHead($eStructure, $today, $contributions[DashboardSetting::SHORTCUT] ?? [], $setting, $team, $shortcuts);

			$h .= $this->getColumns($eStructure, $blocks, $contributions, $queue, $setting, $welcome, $titles);

			if($setting) {
				$h .= new PreferenceUi()->getBar($eStructure);
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * L'accueil d'une structure qui n'a pas l'offre qui l'ouvre (L170, décidé le 2026-11-12 ; affiche depuis L198, le
	 * 2026-11-16) : la tête reste, sans la roue, le tampon de la bêta, l'équipe ni son filet, et l'affiche de l'accueil, avec le pied de
	 * l'offre, se pose sur la forme de ses colonnes (`getLockedColumns()`).
	 */
	public function getLockedBoard(\structure\Structure $eStructure, array $today, array $contributions, array $featureOffer): string {

		// Le pied ne porte pas de titre, comme aux notes : la phrase nomme déjà l'offre.
		$offer = \structure\StructureUi::getObserverEntries(
			'getFeaturePosterOffers',
			$eStructure,
			\structure\Structure::FEATURE_DASHBOARD,
			$featureOffer,
			'',
			self::getLockedOffer(...),
			FALSE,
			s("Découvrir")
		)[0];

		$poster = \main\DesignUi::getStartPoster(
			title: s("Le tableau de bord"),
			word: s("tableau de bord"),
			content: '<p>'.s("Votre semaine d'un coup d'œil en arrivant sur {siteName}.").'</p>',
			friend: 'liege',
			companion: 'grillon',
			// Une pastille mène à l'écran qu'elle nomme quand il en a un ; un écran fermé à la structure y montre son affiche.
			pills: [
				['calendar-week', s("Planning"), '', 'production', \planning\TaskWeekUi::url($eStructure)],
				['basket', s("Récoltes"), '', 'production'],
				['cloud-sun', s("Météo"), '', 'production'],
				['truck', s("Livraisons"), '', 'commercialisation'],
				['bar-chart', s("Ventes"), '', 'commercialisation', \structure\StructureUi::urlSelling($eStructure, 'sale')],
				['shop', s("Boutiques"), '', 'commercialisation', \structure\StructureUi::urlSelling($eStructure, 'shop')],
				['receipt', s("Factures"), '', 'accounting', \structure\StructureUi::urlSelling($eStructure, 'invoice')],
				['bank', s("Banque"), '', 'accounting', \structure\StructureUi::urlBankOperations($eStructure)],
			],
			pillsArrow: FALSE,
			tools: [
				['sliders', s("Personnalisable"), s("Vous gardez ce qui vous sert et le rangez dans l'ordre qui vous convient."), 'production'],
				['layout-three-columns', s("Toute la semaine sur une page"), s("La production, les ventes et la gestion réunies au même endroit."), 'commercialisation'],
			],
			toolsLayout: 'cards',
			offer: $offer,
			offerLast: TRUE,
			offerFriendBesideName: TRUE,
			friendAbove: TRUE
		);

		$h = '<div id="dashboard" class="dashboard-locked">';
			$h .= $this->getHead($eStructure, $today, $contributions[DashboardSetting::SHORTCUT] ?? [], FALSE, [], [], locked: TRUE);
			$h .= '<div class="container dashboard-board">';
				$h .= \main\DesignUi::getLockedPoster($this->getLockedColumns(), $poster);
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * La phrase du pied de l'offre sur l'accueil fermé.
	 */
	public static function getLockedOffer(string $offer): string {
		return s("Le tableau de bord est inclus dans l'offre {offer}.", ['offer' => $offer]);
	}

	/**
	 * La forme des colonnes sur laquelle se pose l'affiche : un titre, puis des tuiles d'un chiffre et de quelques
	 * lignes. Quatre fois les mêmes colonnes : le fond doit descendre au-delà du point où le fondu s'éteint, à toute
	 * largeur.
	 */
	private function getLockedColumns(): string {

		$h = '';

		foreach(array_merge(...array_fill(0, 4, [[[10, 8], [12, 9, 7]], [[11, 6], [9, 10]], [[8, 10, 6], [12]]])) as $tiles) {

			$h .= '<div class="dashboard-locked-column">';
				$h .= \main\DesignUi::getLockedTitle(5);

				foreach($tiles as $lines) {

					$h .= '<div class="dashboard-locked-tile">';
						$h .= \main\DesignUi::getLockedBar(7);
						$h .= \main\DesignUi::getLockedBar(4, 'dashboard-locked-value');

						foreach($lines as $width) {
							$h .= \main\DesignUi::getLockedBar($width);
						}

					$h .= '</div>';

				}

			$h .= '</div>';

		}

		return $h;

	}

	/**
	 * Les trois colonnes de l'accueil (L45, direction retenue le 2026-10-14 ; trois depuis
	 * L69, demandé le 2026-10-19). Les blocs arrivent rangés par `DashboardLib::load()` et se
	 * répartissent ici sans être retriés : chaque colonne garde donc l'ordre que le membre a réglé,
	 * univers par univers.
	 *
	 * Les emplacements n'ont pas de colonne à déclarer, le socle les pose : la file ouvre « À faire », ce qu'on
	 * vient de faire puis ce qui attend depuis le plus longtemps. Les nouvelles n'y sont pas, le groupe Bureau
	 * les ouvre sur leur page (`getNews()`, L50).
	 *
	 * Hors du réglage, une colonne sans cellule n'est pas rendue : son titre resterait seul au-dessus de rien. Sa place
	 * reste vide, les colonnes gardant leur largeur (`dashboard.css`), sauf quand une seule colonne est
	 * remplie : elle prend alors toute la largeur (L112).
	 *
	 * Chaque colonne range ses tuiles en une seule piste (`util-tiles-1`), que le membre lit de haut en
	 * bas, et la colonne seule les range par trois (`util-tiles-3`).
	 *
	 * Les blocs de forme `OPEN` suivent les trois colonnes, sur toute la largeur et sous leur propre
	 * titre (L55, sous les colonnes depuis L69), mais dans la même racine : le réglage compte les blocs de chaque univers
	 * sous `.dashboard-columns` (`preference.js`).
	 *
	 * En réglage, chaque bloc prend sa poignée et son interrupteur, et passe d'une colonne à l'autre : le
	 * membre range ses blocs où il veut les lire, et nomme ses colonnes (retours du 01/11/2026).
	 * `$titles` sont ces noms (`PreferenceColumnLib::getByMember()`), une colonne qu'il n'a pas nommée
	 * gardant le sien.
	 */
	public function getColumns(\structure\Structure $eStructure, array $blocks, array $contributions, ?array $queue, bool $setting = FALSE, bool $welcome = FALSE, array $titles = []): string {

		$cells = $this->getCells($eStructure, $blocks, $contributions, $queue, $setting);

		$opens = '';

		foreach($blocks as $block => $entry) {
			if($entry['declaration']['shape'] === DashboardSetting::OPEN) {
				$opens .= $this->getBlock($eStructure, $block, $entry, $setting ? $entry['declaration']['section'] : NULL, $entry['column']);
			}
		}

		$grid = $this->getColumnsGrid($eStructure, $cells, $setting, $titles);

		if($grid === '' and $opens === '') {
			return '';
		}

		if($welcome and $opens !== '') {
			$opens = $this->getWelcome().$opens;
		}

		return '<div class="container dashboard-board dashboard-columns">'.
			$grid.
			$opens.
		'</div>';

	}

	/**
	 * La grille des colonnes, sans le cadre de l'accueil, que l'accueil d'un réseau pose aussi
	 * (`learning\NetworkHomeUi`). Rend une chaîne vide quand aucune colonne n'a de contenu.
	 *
	 * @param array $cells [colonne => html], dans l'ordre de `DashboardSetting::COLUMNS`
	 */
	public function getColumnsGrid(\structure\Structure $eStructure, array $cells, bool $setting = FALSE, array $titles = []): string {

		// Le réglage garde ses trois colonnes, vides comprises : une colonne vide est celle où l'on
		// dépose un bloc (retours du 01/11/2026).
		if($setting === FALSE) {
			$cells = array_filter($cells, fn(string $columnCells) => $columnCells !== '');
		}

		// Une seule colonne remplie, celle d'un rôle à qui seuls quelques blocs parlent, prend la largeur, et
		// ses tuiles se rangent côte à côte à la largeur d'une colonne (L112). Le réglage garde ses
		// colonnes, où chaque bloc se range dans la sienne.
		$single = (count($cells) === 1 and $setting === FALSE);

		// Sous 992px, les colonnes passent en onglets plutôt que de s'empiler (L129), « À faire » ouvert,
		// ou la première remplie. Une colonne seule n'a rien à choisir, et le réglage garde ses colonnes
		// empilées : `doUpdatePositions` en rend deux à neuf, qui reviendraient au premier onglet à chaque
		// geste. Aucun id sur la rangée, donc aucun onglet retenu d'une visite à l'autre.
		$tabs = (count($cells) > 1 and $setting === FALSE);
		$selected = array_key_first($cells);

		$items = '';
		$h = '';

		foreach($cells as $column => $columnCells) {

			if($tabs) {
				$items .= \main\DesignUi::getTabItem($column, $this->getColumnName($column, $titles), $column === $selected);
			}

			$h .= $this->getColumn($eStructure, $column, $columnCells, $setting, $titles, $single, $tabs ? ($column === $selected) : NULL);

		}

		if($h === '') {
			return '';
		}

		return '<div class="dashboard-columns-grid'.($single ? ' dashboard-columns-single' : '').($tabs ? ' tabs tabs-h tabs-lg tabs-columns' : '').'">'.($tabs ? '<div class="tabs-item">'.$items.'</div>' : '').$h.'</div>';

	}

	/**
	 * Le contenu de chaque colonne, blocs à découvert exceptés, qui suivent les colonnes. Chaque bloc se
	 * pose dans la colonne que le membre lui a donnée, ou que sa déclaration nomme (`column`,
	 * `DashboardLib::getBlockEntry()`), dans l'ordre que `DashboardLib::load()` a rendu, « Bilan » comme
	 * les deux autres depuis que le bilan de l'année est un bloc (L161). La file ouvre la colonne où le
	 * membre l'a posée (L161b) ; en réglage, elle y paraît même muette ou éteinte.
	 *
	 * @return array [colonne => html], les trois colonnes, vides comprises
	 */
	public function getCells(\structure\Structure $eStructure, array $blocks, array $contributions, ?array $queue, bool $setting = FALSE): array {

		$cells = array_fill_keys(DashboardSetting::COLUMNS, '');

		$lines = $contributions[DashboardSetting::QUEUE] ?? [];

		if($queue !== NULL and $setting) {
			$cells[$queue['column']] .= $this->getQueueSetting($eStructure, $lines, $queue['chosen']);
		} else if($queue !== NULL and $lines !== []) {
			$cells[$queue['column']] .= $this->getQueue($eStructure, $lines);
		}

		foreach($blocks as $block => $entry) {

			if($entry['declaration']['shape'] === DashboardSetting::OPEN) {
				continue;
			}

			$cells[$entry['column']] .= $this->getBlock($eStructure, $block, $entry, $setting ? $entry['declaration']['section'] : NULL, $entry['column']);

		}

		return $cells;

	}

	/**
	 * Une colonne de l'accueil, que `doUpdatePositions` rend aussi seule, à la source et à la cible d'un
	 * bloc déplacé.
	 *
	 * `$selected` dit si la colonne est l'onglet ouvert, et vaut `NULL` hors des onglets. En réglage,
	 * chaque colonne se range, « Bilan » compris, et son titre devient le champ qui la renomme.
	 */
	public function getColumn(\structure\Structure $eStructure, string $column, string $columnCells, bool $setting, array $titles = [], bool $single = FALSE, ?bool $selected = NULL): string {

		$tab = ($selected !== NULL);

		$h = '<div class="dashboard-column'.($tab ? ' tab-panel'.($selected ? ' selected' : '') : '').'" id="'.self::getColumnId($column).'"'.($tab ? ' '.attr('data-tab', $column) : '').'>';

			if($columnCells !== '' or $setting) {
				$h .= '<div class="dashboard-section">';
					// En onglets, sous 992 px, l'onglet porte déjà le titre de la colonne
					$h .= '<h2 class="util-board-title util-board-title-lg'.($tab ? ' hide-md-down' : '').'">'.($setting ? new PreferenceUi()->getColumnTitle($eStructure, $column, $titles) : $this->getColumnName($column, $titles)).'</h2>';
					$h .= \main\DesignUi::getTiles($columnCells, [$single ? '3' : '1'], attributes: $setting ? new PreferenceUi()->getColumnSort($eStructure, $column) : []);
				$h .= '</div>';
			}

		$h .= '</div>';

		return $h;

	}

	public static function getColumnId(string $column): string {
		return 'dashboard-column-'.$column;
	}

	/**
	 * La bienvenue d'une structure qui n'utilise encore rien, au-dessus des blocs à découvert, dont les
	 * cartes lui proposent par quoi commencer. Sans bouton : chaque carte en est un (retours du
	 * 31/10/2026 et du 01/11/2026).
	 */
	private function getWelcome(): string {

		return \main\DesignUi::getStartPoster(
			title: s("Bienvenue sur {siteName} !"),
			word: s("Bienvenue"),
			content: '<p>'.s("{siteName} réunit le plan de culture, la vente, la facturation et la comptabilité au même endroit.").'<br/>'.s("Commencez par ce dont vous avez besoin aujourd'hui, vous ajouterez le reste quand vous le voudrez.").'</p>'
		);

	}

	/**
	 * Les raccourcis du membre, sous la rangée de la tête (L113, G2 décidée le 2026-10-27) : on les
	 * choisit et on les range ici, et nulle part sur l'accueil. Le choix se replie sous le geste posé au
	 * bout de la rangée (retours du 01/11/2026, piste A) : la rangée montre déjà ceux qu'on a choisis, et
	 * le réglage sert d'abord aux blocs. Une ligne par raccourci, éteints compris : ce qu'on éteint garde
	 * sa place pour qu'on le rallume.
	 */
	private function getShortcutList(\structure\Structure $eStructure, array $shortcuts): string {

		$rows = '';

		foreach($shortcuts as $name => $entry) {
			$rows .= $this->getShortcutRow($eStructure, $name, $entry);
		}

		// getShortcutSort() rend des attributs déjà écrits, précédés d'une espace : attrs() pose tel quel ce qui vient sous une clé numérique.
		return \main\DesignUi::getRows($rows, attributes: [ltrim(new PreferenceUi()->getShortcutSort($eStructure))]);

	}

	/**
	 * La ligne d'un raccourci : sa poignée, son nom précédé de l'icône teintée de l'univers qu'il
	 * déclare, son interrupteur. Elle se rend seule quand son interrupteur bascule (`doUpdateHidden`).
	 */
	public function getShortcutRow(\structure\Structure $eStructure, string $name, array $entry): string {

		$section = $entry['declaration']['section'];

		$handle = \main\DesignUi::getDragHandle();

		$label = '<span class="util-icon util-icon-sm util-icon-'.$section.'">'.\Asset::icon($entry['icon']).'</span>';
		$label .= $this->getPackageUi($name)->render($entry['contribution'], $eStructure, $entry['data']);

		$cells = \main\DesignUi::getVignette('div', $handle, '<span class="dashboard-setting-name">'.$label.'</span>');
		$cells .= '<div>'.new PreferenceUi()->getBlockSwitch($eStructure, DashboardSetting::SHORTCUT, $name, $entry['chosen']).'</div>';

		return \main\DesignUi::getRow('div', $cells, $entry['chosen'] ? '' : 'is-off', [
			'id' => PreferenceUi::getShortcutId($name),
			'data-sort-id' => $name,
		]);

	}

	/**
	 * La rangée des raccourcis de la tête (L113, P3 et F1 décidées le 2026-10-27) : un jeton par
	 * raccourci, qui reste un lien et n'ouvre aucun menu, d'où `is-link`, sans chevron.
	 *
	 * Sans raccourci, le nœud reste, caché : le réglage y repose la rangée quand on en rallume un
	 * (`doUpdateHidden`).
	 *
	 * En réglage, la rangée finit sur le geste qui la règle, et reste donc visible vide. Le pli qu'il
	 * ouvre est hors du nœud (`getHead()`), qu'une réponse rend à neuf sans refermer le pli.
	 */
	public function getShortcuts(\structure\Structure $eStructure, array $shortcuts, bool $setting = FALSE): string {

		$choose = '';

		if($setting) {
			$choose = \main\DesignUi::getFoldHead('<span class="color-muted">'.s("Choisir mes raccourcis").'</span>');
		}

		$h = '<div id="dashboard-head-shortcuts" class="dashboard-head-shortcuts"'.(($shortcuts === [] and $setting === FALSE) ? ' hidden' : '').'>';
			$h .= $this->getShortcutChips($eStructure, $shortcuts, after: $choose, large: TRUE);
		$h .= '</div>';

		return $h;

	}

	/**
	 * La rangée des raccourcis, en tête de l'accueil de la structure comme sur la tuile de la structure de
	 * l'accueil du compte. `$before` et `$after` portent ce que l'appelant range devant et à leur suite.
	 * `$large` agrandit les jetons de la tête, la tuile du compte gardant les siens à la taille ordinaire.
	 */
	public function getShortcutChips(\structure\Structure $eStructure, array $shortcuts, string $before = '', string $after = '', bool $large = FALSE): string {

		$h = $before;

		foreach($shortcuts as $name => $entry) {
			$h .= \main\DesignUi::getChip('a', \Asset::icon($entry['icon']).' '.$this->getShortcutLabel($eStructure, $name, $entry), states: ['link'], attributes: ['href' => $entry['url']]);
		}

		$h .= $after;

		return \main\DesignUi::getChips($h, $large ? 'lg' : '');

	}

	/** Le libellé d'un raccourci, en pastille ou en entrée de menu. */
	public function getShortcutLabel(\structure\Structure $eStructure, string $name, array $entry): string {
		return $this->getPackageUi($name)->render($entry['contribution'], $eStructure, $entry['data']);
	}

	/**
	 * Le but d'un raccourci de démarrage (`DashboardSetting::HOME_START`), que sa case porte dans la grille de l'accueil
	 * du compte, comme ses voisines (« Faire ma comptabilité ») : le titre de sa pièce (`getTitle()`).
	 */
	public function getShortcutGoal(string $name, array $entry): string {
		return $this->getPackageUi($name)->getTitle($entry['contribution']);
	}

	/** Les mêmes raccourcis, en entrées d'un menu déroulant. */
	public function getShortcutItems(\structure\Structure $eStructure, array $shortcuts): string {

		$h = '';

		foreach($shortcuts as $name => $entry) {
			$h .= '<a href="'.encode($entry['url']).'" class="dropdown-item">'.\Asset::icon($entry['icon']).' '.$this->getShortcutLabel($eStructure, $name, $entry).'</a>';
		}

		return $h;

	}


	/**
	 * La bande d'un univers sans la tête de l'accueil, pour le tableau de bord d'une AMAP
	 * (`DashboardLib::loadSection()`). Le nœud `#dashboard` est gardé : `dashboard.css` borne ses
	 * sélecteurs par lui, sa feuille s'accumulant en navigation ajax.
	 *
	 * `$underHero` dit que la page s'ouvre sur une bande d'accueil et non sur la tête ordinaire : le titre
	 * d'un bloc `WIDE` peut alors prendre le rang d'un `h2` sans dépasser le titre de la page (`getCell()`).
	 */
	public function getUnivers(\structure\Structure $eStructure, array $blocks, bool $underHero = FALSE): string {

		if($blocks === []) {
			return '';
		}

		$h = '<div id="dashboard">';
			$h .= '<div class="dashboard-board">';
				$h .= $this->getSections($eStructure, $blocks, $underHero);
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * La date en titre, la semaine au-dessus et la roue du réglage. La météo est au groupe Bureau du
	 * menu depuis L52 (`getHomeWeather()`), et ce qui attend un geste ouvre la colonne de gauche
	 * (`getColumns()`) : la tête dit où et quand on est.
	 *
	 * À la tablette, le groupe Bureau n'a pas de panneau : la météo revient sous la date (arbitré
	 * le 2026-10-17). La tête n'en porte que la place, où `pilotage.js` déplace le nœud du groupe
	 * plutôt que d'en rendre un second.
	 *
	 * `$today` porte `date`, `week` et les deux bornes `weekFrom`/`weekTo` de cette semaine, que la page
	 * a calculées.
	 *
	 * En réglage, la tête est celle de l'accueil sans la roue, l'écran étant déjà celui qu'elle ouvre.
	 *
	 * Les raccourcis du membre (`$shortcuts`) la closent, sous la date (L113, P3).
	 *
	 * L'équipe (`getTeam()`) la ferme : en pied sur le filet du bas, à droite de la date dès 992 px, sous les
	 * raccourcis plus étroit.
	 */
	private function getHead(\structure\Structure $eStructure, array $today, array $shortcuts, bool $setting, array $team, array $shortcutsAll, bool $locked = FALSE): string {

		$aside = '';

		// À côté de la roue et non sous la liste des absences, qu'il ferait monter jusqu'à elle (arbitrage 26)
		if($team !== [] and $team['invite']) {
			$aside .= '<a href="/user/avatar" class="btn btn-outline-primary dashboard-head-type-invite">'.\Asset::icon('person-bounding-box').' '.s("Créer mon avatar").'</a>';
		}

		// Hors de l'offre, rien ne se règle ni ne se quitte d'un accueil fermé (L170)
		if($setting === FALSE and $locked === FALSE) {
			$aside .= $this->getSettings($eStructure);
		}

		$h = '<div class="container dashboard-head-type">';

			$h .= self::getHeadDate($today, $aside, $locked ? '' : \structure\FeatureUi::getBetaStampMenu($eStructure, 'betaDashboard'));

			\Asset::js('dashboard', 'pilotage.js');

			$h .= '<div id="'.PilotageUi::getHomePlaceId().'" data-structure="'.$eStructure['id'].'" onrender="DashboardPilotage.place()"></div>';

			// En réglage, le choix des raccourcis s'ouvre sous leur rangée et au-dessus du filet de la tête :
			// rien ne sépare la liste du geste qui la règle (retours du 01/11/2026).
			if($setting and $shortcutsAll !== []) {
				$h .= \main\DesignUi::getFold($this->getShortcuts($eStructure, $shortcuts, TRUE), $this->getShortcutList($eStructure, $shortcutsAll), contentClass: 'mt-1');
			} else {
				$h .= $this->getShortcuts($eStructure, $shortcuts);
			}

			if($team !== []) {
				$h .= $this->getTeam($eStructure, $today['week'], $team);
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * La date en titre et la semaine au-dessus, que l'accueil d'un réseau pose aussi en tête
	 * (`learning\NetworkHomeUi`). `$aside` se range à droite de la semaine, `$stamp` à la suite de la date.
	 */
	public static function getHeadDate(array $today, string $aside = '', string $stamp = ''): string {

		$title = \util\DateUi::getDayName((int)date('N', strtotime($today['date']))).' '.\util\DateUi::textual($today['date'], \util\DateUi::DAY_MONTH);
		$context = s("Semaine {value}", (int)substr($today['week'], 6)).', '.self::getWeekDays($today['weekFrom'], $today['weekTo']);

		$h = '<div class="dashboard-head-type-top">';
			$h .= '<p class="dashboard-head-type-kicker">'.$context.'</p>';
			$h .= $aside;
		$h .= '</div>';

		$h .= '<h1 class="dashboard-head-type-date">'.$title.$stamp.'</h1>';

		return $h;

	}

	/**
	 * L'équipe vivante de la tête (A8 de 3d-avatars, planche v3, direction C) : les membres au planning en 3D, qui font
	 * ce que fait une équipe à ce moment de la journée. `DashboardTeam` (team.js) monte la scène dans le conteneur de
	 * `SceneUi`, et c'est lui qui choisit le moment, à l'heure de l'appareil, et combien de membres la largeur tient.
	 * Qui est absent toute la journée se tient derrière le rang, pâli et immobile (planche v6).
	 *
	 * À côté du rang, la liste des absences de la semaine qui ne sont pas finies (`getAbsences()`). La personne
	 * connectée qui n'a pas d'avatar n'est pas dans le rang : de quoi en faire un se tient à côté de la roue
	 * (`getHead()`).
	 */
	private function getTeam(\structure\Structure $eStructure, string $week, array $team): string {

		\Asset::js('dashboard', 'team.js');

		$members = [];

		foreach($team['cUser'] as $eUser) {

			// Le prénom brut et non `getFirstName()`, qui l'encode : il part en JSON dans un attribut encodé une fois,
			// puis la page le pose en `textContent`, où un second encodage s'afficherait tel quel
			$name = $eUser['firstName'] ?? $eUser['lastName'];

			$members[] = [
				'name' => $eUser['me'] ? s("{value} (vous)", $name) : $name,
				'me' => $eUser['me'],
				'fiche' => $eUser['fiche'],
				'away' => $eUser['away'],
				'absent' => $eUser['absent'],
				'upload' => $eUser['eUserAvatarUpload']->notEmpty() ? [
					'url' => \user\UserAvatarUploadUi::url($eUser['eUserAvatarUpload'], $eStructure),
					'index' => $eUser['eUserAvatarUpload']['bakedIndex']
				] : NULL
			];

		}

		$h = '<div id="dashboard-head-team" class="dashboard-head-team" data-team="'.encode(json_encode(['members' => $members, 'silhouette' => $team['silhouette']], JSON_UNESCAPED_UNICODE)).'" onrender="DashboardTeam.start(this)">';

			if($members !== []) {
				$h .= new \scene\SceneUi()->getContainer('dashboard-head-team-scene', []);
			}

			if($team['cUserAbsentListed']->notEmpty()) {

				$h .= '<div class="dashboard-head-team-aside">';
					$h .= $this->getAbsences($eStructure, $week, $team['cUserAbsentListed'], $team['absentOthers'], $team['absentOthersLink']);
				$h .= '</div>';

			}

			$h .= '<span class="dashboard-head-team-name" hidden></span>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Une ligne par personne, son prénom puis ses jours en mots, sans deux-points entre les deux (planche v6) :
	 * « toute la semaine » quand l'absence prend tous les jours de son contrat, sinon les jours qui restent, aujourd'hui
	 * compris mais jamais nommé ainsi, la date étant en tête de l'accueil. Une demi-journée ou une plage d'heures ne se
	 * coupe pas d'une ligne à l'autre. Au-delà de quatre, une dernière ligne compte les autres et mène à l'onglet
	 * Absences du planning de la semaine (arbitrage 26), ou se dit en texte quand l'onglet refuserait la semaine.
	 */
	private function getAbsences(\structure\Structure $eStructure, string $week, \Collection $cUserAbsent, int $others, bool $othersLink): string {

		$h = '<div class="dashboard-head-team-absences">';

			$h .= '<h4 class="dashboard-head-team-absences-title">'.s("Absences").'</h4>';

			$h .= '<dl class="dashboard-head-team-absences-list">';

				foreach($cUserAbsent as $eUser) {

					$h .= '<div>';
						$h .= '<dt class="dashboard-head-team-absences-name">'.$eUser->getFirstName().'</dt> ';
						$h .= '<dd class="dashboard-head-team-absences-days">'.($eUser['absenceWeek'] ? $this->getAbsencePieces([s("toute la semaine")]) : $this->getAbsenceDays($eUser['absenceDays'], $eUser['absenceHours'])).'</dd>';
					$h .= '</div>';

				}

			$h .= '</dl>';

			if($others > 0) {

				$label = p("et {value} autre", "et {value} autres", $others);

				if($othersLink) {
					$h .= '<a href="'.\planning\AbsenceUi::url($eStructure, $week).'" class="dashboard-head-team-absences-more">'.$label.'</a>';
				} else {
					$h .= '<span class="dashboard-head-team-absences-more">'.$label.'</span>';
				}

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les jours d'une absence en morceaux qui ne se coupent pas (planche v6, arbitrage 30) : les jours et leurs
	 * demi-journées d'un seul tenant, puis chaque plage d'heures, seule à pouvoir se détacher de son jour à la ligne
	 * (« vendredi » puis « de 14 h à 16 h »). Le mot qui lie deux absences reste dans le morceau qui le précède, pour
	 * qu'une ligne ne commence pas par « et ».
	 */
	private function getAbsenceDays(array $days, array $hours): string {

		$pieces = [];
		$last = count($days) - 1;

		foreach(array_keys($days) as $position => $date) {

			$day = lcfirst(\util\DateUi::getDayName((int)date('N', strtotime($date))));

			$absence = match($days[$date]) {
				DashboardSetting::ABSENCE_DAY => [$day],
				// Le jour seul quand une demi-journée s'ajoute aux heures (`DashboardLib::getAbsenceHours()`)
				DashboardSetting::ABSENCE_HOURS => ($hours[$date] === []) ? [$day] : [$day, $this->getAbsenceHours($hours[$date])],
				DashboardSetting::ABSENCE_MORNING => [s("{value} matin", $day)],
				DashboardSetting::ABSENCE_AFTERNOON => [s("{value} après-midi", $day)]
			};

			if($pieces !== []) {

				$previous = array_pop($pieces);
				$first = array_shift($absence);

				$pieces[] = ($position === $last) ? s("{list} et {last}", ['list' => $previous, 'last' => $first]) : $previous.', '.$first;

			}

			array_push($pieces, ...$absence);

		}

		return $this->getAbsencePieces($pieces);

	}

	private function getAbsencePieces(array $pieces): string {
		return implode(' ', array_map(fn(string $piece) => '<span>'.$piece.'</span>', $pieces));
	}

	/**
	 * Les plages d'un jour, dans la forme de `\hr\AbsenceUi::getDates()` : « de 14 h à 16 h ». Le jour les précède
	 * dans un morceau à part (`getAbsenceDays()`).
	 */
	private function getAbsenceHours(array $ranges): string {

		$labels = array_map(fn(array $range) => s("de {from} à {to}", [
			'from' => \hr\AbsenceUi::getHour($range['from']),
			'to' => \hr\AbsenceUi::getHour($range['to'])
		]), $ranges);

		$last = array_pop($labels);

		return ($labels === []) ? $last : s("{list} et {last}", ['list' => implode(', ', $labels), 'last' => $last]);

	}

	private function getSettings(\structure\Structure $eStructure): string {

		return \main\DesignUi::getGear('<a href="'.self::urlPreference($eStructure).'" class="dropdown-item">'.s("Personnaliser mon tableau de bord").'</a>');

	}

	/**
	 * La météo du groupe Bureau, sous ses entrées (L52). Le bloc cite lui-même sa source, au bas du menu
	 * de son modèle (L82) : le socle n'y ajoute pas de pied.
	 */
	public function getHomeWeather(\structure\Structure $eStructure, array $entries): string {

		$h = '';

		foreach($entries as $name => $entry) {

			$ui = $this->getPackageUi($name);

			$h .= '<div id="'.self::getBlockId($name).'" class="dashboard-weather">';
				$h .= $ui->render($name, $eStructure, $entry['data']);
			$h .= '</div>';

		}

		return $h;

	}

	/**
	 * La file de ce qui attend un geste, en tuile sur tout le rang, en tête de la colonne « À faire » ou de celle où le membre l'a posée (L46,
	 * L161b). Elle n'a pas de titre à elle, celui de la colonne disant déjà ce qu'elle porte (retour du 14/10). Elle mêle les univers : chaque suite de lignes d'un même univers porte au-dessus d'elle le
	 * titre de son univers, une fois, et non sur chaque ligne (L106), au style du titre d'une tuile (L147).
	 * Les lignes se rangent par échéance et jamais par univers, donc un univers peut revenir plus bas avec
	 * son titre.
	 *
	 * Une saisie faite sur l'accueil la redessine entière (`entry/view/entry.v.php`) : l'ordre de ses lignes
	 * suit leur échéance, qu'une écriture peut changer.
	 */
	public function getQueue(\structure\Structure $eStructure, array $entries): string {

		return '<div id="'.self::getBlockId(DashboardSetting::QUEUE).'" class="util-tile util-tile-wide dashboard-queue">'.$this->getQueueLines($eStructure, $entries).'</div>';

	}

	/**
	 * Le contenu du titre d'une tuile du réglage qui se replie, bloc ou file : un clic l'ouvre ou la referme. La tuile
	 * n'est pas un pli util-fold, dont le contenu irait dans util-fold-content : son corps et son pied restent
	 * ses enfants directs, comme sur l'accueil. Elle porte util-fold-open une fois ouverte, que `dashboard.css` lit
	 * pour les montrer et le socle pour tourner le chevron de la tête, posée dans son util-title.
	 */
	private function getSettingFoldHead(string $content): string {
		return \main\DesignUi::getFoldHead($content, 'this.closest(".dashboard-setting-fold").classList.toggle("util-fold-open")');
	}

	/**
	 * La file en réglage, comme un bloc (L161b) : sa poignée tant qu'elle est allumée, un titre, puisque
	 * celui de sa colonne ne dit plus ce qu'elle porte une fois déplacée, et son interrupteur. Elle se
	 * replie sur ce titre comme un bloc, et n'est qu'un cadre éteinte ou sans ligne.
	 *
	 * `data-section` vaut son emplacement : elle ne vit dans aucun univers, donc `preference.js` ne la
	 * range parmi aucun bloc et ne la pose que dans une autre colonne, qu'elle ouvre.
	 */
	public function getQueueSetting(\structure\Structure $eStructure, array $entries, bool $chosen): string {

		$fold = ($chosen and $entries !== []);

		$classes = 'util-tile util-tile-wide dashboard-queue'.($chosen ? '' : ' dashboard-block-off').($fold ? ' dashboard-setting-fold' : '');
		$heading = '<h3 class="util-tile-title">'.($fold ? $this->getSettingFoldHead(s("Priorités")) : s("Priorités")).'</h3>';

		$h = '<div id="'.self::getBlockId(DashboardSetting::QUEUE).'" class="'.$classes.'" data-section="'.DashboardSetting::QUEUE.'"'.($chosen ? ' data-sort-id="'.DashboardSetting::QUEUE.'"' : '').'>';

			$h .= \main\DesignUi::getTitle(NULL, ($chosen ? \main\DesignUi::getDragHandle() : '').$heading, new PreferenceUi()->getBlockSwitch($eStructure, DashboardSetting::QUEUE, DashboardSetting::QUEUE, $chosen), 'dashboard-setting-title');

			if($fold) {
				$h .= '<div class="util-board-column-body">'.$this->getQueueLines($eStructure, $entries).'</div>';
			}

		$h .= '</div>';

		return $h;

	}

	private function getQueueLines(\structure\Structure $eStructure, array $entries): string {

		$h = '';

		$section = NULL;
		$items = [];

		foreach($entries as $name => $entry) {

			if($entry['declaration']['section'] !== $section) {

				if($section !== NULL) {
					$h .= $this->getQueueGroup($this->getTileTitle($section, $this->getSectionName($section)), $items);
				}

				$section = $entry['declaration']['section'];
				$items = [];

			}

			$ui = $this->getPackageUi($name);

			$items[self::getBlockId($name)] = $ui->render($name, $eStructure, $entry['data']).'<a href="'.$entry['url'].'" class="btn btn-outline-secondary">'.$ui->getUrlLabel($name).'</a>';

		}

		$h .= $this->getQueueGroup($this->getTileTitle($section, $this->getSectionName($section)), $items);

		return $h;

	}

	/**
	 * Une suite de lignes de la file sous son titre, que l'accueil d'un réseau pose aussi
	 * (`learning\NetworkHomeUi`). Chaque ligne arrive rendue, son bouton compris : `getQueueLine()`
	 * suivi d'un lien, ou d'un geste en `data-ajax` quand il écrit. La clé d'une ligne est l'identifiant
	 * de son nœud, un entier la laissant sans identifiant.
	 *
	 * @param array $items [identifiant ou rang => html de la ligne]
	 */
	public function getQueueGroup(string $title, array $items): string {

		$h = $title;
		$h .= '<ul class="dashboard-queue-list">';

			foreach($items as $id => $item) {
				$h .= '<li'.(is_string($id) ? ' id="'.$id.'"' : '').' class="dashboard-queue-item">'.$item.'</li>';
			}

		$h .= '</ul>';

		return $h;

	}

	/**
	 * L'écart d'un chiffre de cellule, posé sous `getValue()` : rien quand
	 * `DashboardLib::getVariation()` n'a rien trouvé, la période comparée n'ayant alors plus de sujet.
	 * Une baisse est neutre et non rouge : l'accueil n'accuse personne, et le rouge y est la couleur
	 * d'une facture échue. Seule une hausse prend la teinte de succès.
	 */
	public function getComparison(?int $variation, string $compared): string {

		if($variation === NULL) {
			return '';
		}

		return \main\DesignUi::getFigureVariation(self::getPercent($variation), ($variation > 0) ? 'good' : '', $compared);

	}

	private static function getPercent(int $variation): string {
		return (($variation > 0) ? '+' : '-').abs($variation).'&nbsp;%';
	}

	/**
	 * Le chiffre d'une cellule, en grand et en couleur d'univers, puis ce qu'il compte. Le package dit
	 * quoi, le socle dit comment, comme pour `getChart()` : les blocs se lisent pareil d'une bande à
	 * l'autre parce qu'aucun ne dessine son propre chiffre.
	 *
	 * Les trois arguments arrivent formatés et traduits. `$unit` est le complément en petit collé au
	 * chiffre (« TTC », « kg »), `$label` la ligne dessous, qui peut manquer quand le complément dit déjà
	 * tout. Deux chiffres d'une même cellule se posent côte à côte dans un `dashboard-univers-pair`.
	 *
	 * Le chiffre et son complément sont insécables, sans quoi « 45 108 € TTC » laisse « TTC » seul sur
	 * la ligne suivante dès que la tuile se resserre. Sans complément, il n'y a rien à tenir ensemble, et
	 * la valeur garde ses coupures : la date d'une distribution AMAP en tient lieu.
	 */
	public static function getValue(string $value, ?string $label = NULL, ?string $unit = NULL): string {

		$h = '<div class="util-tile-figure">';

			$h .= '<div class="util-figure-value">'.(($unit === NULL) ? $value : '<span class="util-unit">'.$value.' <small>'.$unit.'</small></span>').'</div>';

			if($label !== NULL) {
				$h .= '<div class="util-figure-label">'.$label.'</div>';
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le menu d'un bloc qui se montre sur plusieurs périodes (L147) : la
	 * marque nomme le choix lu, et chaque entrée rappelle le bloc sur le sien. C'est la marque « Un état
	 * qu'on peut changer » du design system, celle du modèle de la météo.
	 *
	 * `$choices` porte la chaîne que chaque entrée rejoue en `?focus=` et son libellé déjà traduit ; le
	 * socle la transporte sans l'interpréter et c'est le `load()` du bloc qui la reconnaît. Le geste est
	 * le même `data-ajax` en GET sur la route de `urlBlock()`, qui ne rend que le nœud du bloc.
	 */
	public static function getFocusMenu(\structure\Structure $eStructure, string $block, string $title, array $choices, string $selected): string {

		$h = '<a class="btn btn-badge btn-xs badge badge-neutral dropdown-toggle" data-dropdown="bottom-start">'.$choices[$selected].'</a>';
		$h .= '<div class="dropdown-list">';
			$h .= '<div class="dropdown-title">'.$title.'</div>';

			foreach($choices as $focus => $label) {
				$h .= '<a data-ajax="'.self::urlBlock($eStructure, $block, (string)$focus).'" data-ajax-method="get" class="dropdown-item'.(((string)$focus === $selected) ? ' selected' : '').'">'.$label.'</a>';
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le titre d'un bloc qui se montre de plusieurs façons (`views` de sa déclaration) : il nomme la vue
	 * lue, et s'ouvre sur les autres, chacune nommée par son propre titre. Le choix s'écrit en
	 * préférence (L151), et l'action rend le bloc lu sur la vue choisie.
	 */
	private static function getViewMenu(\structure\Structure $eStructure, string $block, array $views, string $selected): string {

		$h = '<a class="dropdown-toggle" data-dropdown="bottom-start">'.$views[$selected].'</a>';
		$h .= '<div class="dropdown-list">';

			foreach($views as $view => $label) {
				$h .= '<a data-ajax="'.PreferenceUi::ACTION_VIEW.'" post-id="'.$eStructure['id'].'" post-name="'.$block.'" post-view="'.encode($view).'" class="dropdown-item'.(((string)$view === $selected) ? ' selected' : '').'">'.$label.'</a>';
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Une liste repliée sous son compte, que le clic déplie. `$open` la rend dépliée, pour le cas où le
	 * geste qui a recomposé le bloc visait justement ce qu'elle contient.
	 *
	 * `<details>` et non un bouton : le pli tient sans une ligne de JS. Une réponse qui remplace le bloc
	 * le rend replié, d'où `$open`, que seul le package sait poser.
	 */
	public static function getFold(string $summary, string $content, bool $open = FALSE): string {

		$h = '<details class="dashboard-fold"'.($open ? ' open' : '').'>';
			$h .= '<summary class="dashboard-fold-summary">'.\Asset::icon('chevron-right').' '.$summary.'</summary>';
			$h .= $content;
		$h .= '</details>';

		return $h;

	}

	/**
	 * Une ligne de ce qui attend un geste, que le `render()` d'une contribution appelle : un nombre, ce
	 * que c'est et pourquoi ça attend. Le repère de l'univers et le bouton sont au socle (`getQueue()`),
	 * qui pose l'adresse et les mots du package.
	 *
	 * `$waitingDays` est la clé de rangement que le package a déjà rendue : une ligne qui attend depuis
	 * plus longtemps que son échéance porte son nombre dans un `badge-danger`, et la règle s'écrit ici
	 * une fois pour toute la file.
	 */
	public function getQueueLine(int $count, string $what, string $why, ?int $waitingDays): string {

		$late = ($waitingDays !== NULL and $waitingDays > 0);

		$h = '<span class="dashboard-queue-what">';
			$h .= ($late ? '<span class="badge badge-danger util-circled">'.$count.'</span>' : '<b class="dashboard-queue-count util-circled">'.$count.'</b>').' '.$what;
			$h .= '<small>'.$why.'</small>';
		$h .= '</span>';

		return $h;

	}

	/**
	 * La semaine en toutes lettres, « du 21 au 27 septembre » quand elle tient dans un mois et « du 28
	 * septembre au 4 octobre » sinon. `DateUi::weekToDays()` rend les deux mêmes jours séparés d'un
	 * tiret ; la maquette arrêtée le 2026-09-28 écrit une phrase, et la phrase est ce que l'en-tête lit
	 * à voix haute.
	 */
	private static function getWeekDays(string $weekFrom, string $weekTo): string {

		if(substr($weekFrom, 5, 2) === substr($weekTo, 5, 2)) {
			return s("du {from} au {to}", ['from' => (int)substr($weekFrom, 8, 2), 'to' => \util\DateUi::textual($weekTo, \util\DateUi::DAY_MONTH)]);
		} else {
			return s("du {from} au {to}", ['from' => \util\DateUi::textual($weekFrom, \util\DateUi::DAY_MONTH), 'to' => \util\DateUi::textual($weekTo, \util\DateUi::DAY_MONTH)]);
		}

	}

	/**
	 * Une bande par univers, dans l'ordre où le moteur les a rangés, de toute la largeur de l'écran, son
	 * contenu dans le conteneur : la forme du tableau de bord d'une AMAP (`getUnivers()`), l'accueil et
	 * son réglage rangeant en colonnes (`getColumns()`). L'univers se lit au titre de sa bande et à la
	 * couleur des intitulés et des chiffres de ses cellules.
	 *
	 * Une seule bande prend un fond, la première de Vente ou de Gestion, avec le coup de pinceau du
	 * produit en haut et en bas (arbitré le 2026-10-05, planche
	 * `dashboard-l10-h2-une-bande-planche`, lecture 1). Les autres restent sur le fond de la page : une
	 * teinte par univers faisait autant de bandes que d'univers, et plus aucune ne ressortait. La règle
	 * se décide ici et non dans la feuille, `:first-of-type` ne sachant pas sauter une bande de
	 * Production ou d'AMAP placée avant.
	 *
	 * Les cellules sont une grille `auto-fit` : un univers à une cellule prend toute la largeur, et une
	 * cellule lourde qui retire son nœud après le rendu rend sa piste aux autres sans que la page ait à
	 * le savoir.
	 */
	private function getSections(\structure\Structure $eStructure, array $blocks, bool $underHero): string {

		$sections = [];

		foreach($blocks as $block => $entry) {
			$sections[$entry['declaration']['section']][$block] = $entry;
		}

		$colored = $this->getColoredSection(array_keys($sections));

		$h = '';

		foreach($sections as $section => $sectionBlocks) {
			$h .= $this->getSection($eStructure, $section, $sectionBlocks, ($section === $colored), $underHero);
		}

		return $h;

	}

	private function getSection(\structure\Structure $eStructure, string $section, array $blocks, bool $colored, bool $underHero): string {

		$h = '';

		if($this->hasSectionTitle($section)) {

			$h .= '<div class="util-board-title">';
				$h .= '<span class="util-icon util-icon-sm util-icon-'.$section.'">'.$this->getSectionIcon($section).'</span>';
				$h .= $this->getSectionName($section);
			$h .= '</div>';

		}

		// Un bloc sur tout le rang (`WIDE`) passe avant la grille, sous le même titre d'univers : dans la
		// grille, `auto-fit` lui donnerait une piste comme aux autres.
		$blocksWide = array_filter($blocks, fn(array $entry) => $entry['declaration']['shape'] === DashboardSetting::WIDE);

		if($blocksWide !== []) {

			$h .= '<div class="dashboard-univers-wide">';

				foreach($blocksWide as $block => $entry) {
					$h .= $this->getBlock($eStructure, $block, $entry, underHero: $underHero);
				}

			$h .= '</div>';

		}

		$blocksGrid = array_diff_key($blocks, $blocksWide);

		if($blocksGrid !== []) {

			$h .= '<div class="util-board-columns">';

				foreach($blocksGrid as $block => $entry) {
					$h .= $this->getBlock($eStructure, $block, $entry);
				}

			$h .= '</div>';

		}

		if($colored) {
			return \main\DesignUi::getBrushedBand($h, 'dashboard-univers util-domain-'.$section.' is-colored', container: 'container util-board');
		}

		return '<section class="dashboard-univers util-domain-'.$section.'"><div class="container util-board">'.$h.'</div></section>';

	}

	/**
	 * Le geste de chaque occupant, dans l'en-tête de la page, y compris quand il n'a rien à dire : la page
	 * vide ne coupe pas le chemin vers la source. Hors du produit (le blog), il s'ouvre dans un nouvel onglet sous
	 * l'icône d'une page externe ; vers le produit (le salon des nouveautés de la communauté), dans l'onglet, sous la
	 * flèche des autres gestes de la page (`isExternal()`).
	 */
	public function getNewsLinks(array $urls): string {

		$h = '';

		foreach($urls as $name => $url) {
			$h .= '<a href="'.$url.'" class="btn btn-outline-secondary"'.self::getTarget($url).'>'.\Asset::icon(self::isExternal($url) ? 'box-arrow-up-right' : 'arrow-right-short').' '.$this->getPackageUi($name)->getUrlLabel($name).'</a>';
		}

		return $h;

	}

	/**
	 * Le corps de la page « Les nouveautés » (L50) : chaque occupant de l'emplacement des nouvelles rendu par
	 * sa paire. La page porte le nom de l'entrée qui l'ouvre ; un occupant ne pose son titre en tête de
	 * sa part que s'ils sont plusieurs, seul il redirait celui de la page.
	 *
	 * La page s'ouvre depuis n'importe quel écran de la structure : `#dashboard-news` borne la feuille du
	 * socle, que la navigation ajax laisse en place après elle.
	 */
	public function getNews(\structure\Structure $eStructure, array $entries): string {

		if($entries === []) {
			return \main\DesignUi::getBlockEmpty(s("Rien de neuf pour l'instant"));
		}

		$h = '<div id="dashboard-news">';

			foreach($entries as $name => $entry) {

				$ui = $this->getPackageUi($name);

				if(count($entries) > 1) {
					$h .= '<h3'.($name === array_key_first($entries) ? '' : ' class="mt-2"').'>'.$ui->getTitle($name, $entry['data']).'</h3>';
				}

				$h .= $ui->render($name, $eStructure, $entry['data']);

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le graphique du bilan, que le `render()` de son occupant appelle : ses semaines en barres, la plus
	 * récente pleine et les autres atténuées, l'échelle au-dessus et les semaines dessous. Le package dit
	 * quoi (`$bars`, `$labels`, et `$scale` qui écrit le maximum dans son unité), le socle dit comment,
	 * comme pour `getValue()`.
	 *
	 * `dashboard-bilan-max` et `dashboard-bilan-axis` accompagnent les classes du système de design pour
	 * en relever la taille de texte à cette hauteur de barres (`dashboard.css`).
	 */
	public function getChart(array $bars, array $labels, \Closure $scale): string {

		// L'échelle des barres, et non une donnée : le maximum n'existe que parce que les hauteurs s'y
		// rapportent, et aucun Lib ne peut le rendre sans décider du dessin à la place du socle.
		$max = max($bars);

		$h = '<div class="dashboard-bilan-chart">';

			$h .= '<div class="util-bars-max dashboard-bilan-max">'.$scale($max).'</div>';

			$h .= '<div class="util-bars" style="--bars: '.count($bars).'">';
				foreach($bars as $bar) {
					$h .= '<span style="--bar: '.round(($max > 0) ? $bar / $max : 0, 3).'"></span>';
				}
			$h .= '</div>';

			$h .= '<div class="util-bars-axis dashboard-bilan-axis" style="--bars: '.count($labels).'">';
				foreach($labels as $label) {
					$h .= '<span>'.$label.'</span>';
				}
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/** Publique pour que le test la lise sans rendre l'écran entier. `NULL` quand aucune bande ne se colore. */
	public function getColoredSection(array $sections): ?string {

		foreach($sections as $section) {

			if(in_array($section, ['commercialisation', 'accounting'], TRUE)) {
				return $section;
			}

		}

		return NULL;

	}

	/**
	 * Un bloc de l'accueil : son intitulé en couleur d'univers, son intérieur rendu par son package, et
	 * ses gestes en pied.
	 *
	 * Il porte lui-même la teinte de son univers (`util-domain-<section>`), et non ce qui l'entoure : une
	 * colonne de l'accueil mêle les univers, et cette méthode rend aussi un bloc seul, quand sa route le
	 * remplit ou qu'un de ses gestes le redessine.
	 *
	 * `$column` est la colonne de l'accueil qui le reçoit, et en fait une tuile (L46), au filet sous la
	 * tête de son univers (L71, variante C6 du design system). Chaque appelant la nomme, parce que c'est
	 * celle du membre quand il a déplacé le bloc (`DashboardLib::getColumn()`) et non celle de la
	 * déclaration. Sans colonne, le bloc est une cellule des bandes d'univers d'une AMAP (`getCell()`). La `shape` de la déclaration étend la tuile sur le
	 * rang, ou en fait la feuille épinglée du planning, que le socle pose avec sa punaise.
	 *
	 * Sans donnée, le bloc est en décalé et son contenu arrive par sa propre route, qui remplace ce nœud ou
	 * le retire quand le bloc n'a finalement rien à dire. L'emplacement ne montre donc rien, ni titre ni
	 * pied : posés d'avance, ils paraissaient puis disparaissaient chez qui n'avait rien à voir (L38,
	 * « Ventes à venir et récoltes » d'une structure). N'étant ni une tuile ni une colonne, il ne prend aucune
	 * piste, et une colonne qui n'a que lui reste cachée.
	 * L'appel est écrit en attribut plutôt qu'en JS : rien d'autre à charger, et la requête part dès
	 * que le nœud est rendu, y compris après une navigation ajax.
	 *
	 * `$scope` met le bloc en réglage (L43) : c'est l'univers que son interrupteur poste. Le titre prend
	 * alors sa poignée et son interrupteur, et le « Choisir » se retire : il règle ce que le bloc montre,
	 * et le réglage règle l'accueil.
	 */
	public function getBlock(\structure\Structure $eStructure, string $block, array $entry, ?string $scope = NULL, ?string $column = NULL, bool $underHero = FALSE): string {

		$setting = ($scope !== NULL);

		// Un bloc ne se range que parmi ceux de son univers : `data-section` est ce que `preference.js`
		// compare pendant le geste, sur la cible comme sur ce qui s'estompe. Un bloc éteint n'a pas de rang
		// à prendre, `doUpdatePositions` ne range que les allumés. Un bloc à découvert, sans poignée, reste
		// compté : `preference.js` envoie l'univers entier, que la route refuse incomplet.
		$sortable = ($setting and $entry['chosen']);

		$attributes = ($setting ? ' data-section="'.encode($scope).'"' : '').($sortable ? ' data-sort-id="'.encode($block).'"' : '');

		if($entry['data'] === NULL and ($setting === FALSE or $entry['frame'] === FALSE)) {

			\Asset::js('dashboard', 'blocks.js');

			return '<div id="'.self::getBlockId($block).'" class="dashboard-block-pending"'.$attributes.' data-block="'.encode($block).'" data-url="'.self::urlBlocks($eStructure, $setting).'" data-url-block="'.self::urlBlock($eStructure, $block, setting: $setting).'" onrender="DashboardBlocks.request()"></div>';

		}

		if($column === NULL) {
			return $this->getCell($eStructure, $block, $entry, $underHero);
		}

		$ui = $this->getPackageUi($block);

		$title = $ui->getTitle($block, $entry['data']);

		// En réglage, le titre replie le bloc et ne peut pas ouvrir aussi un menu.
		if($entry['declaration']['views'] !== [] and $setting === FALSE) {

			$views = [];

			foreach($entry['declaration']['views'] as $view) {
				$views[$view] = $ui->getTitle($block, ['view' => $view]);
			}

			$title = self::getViewMenu($eStructure, $block, $views, $entry['data']['view']);

		}

		$shape = $entry['declaration']['shape'];

		$classes = match($shape) {
			DashboardSetting::TILE => 'util-tile',
			DashboardSetting::WIDE => 'util-tile util-tile-wide',
			DashboardSetting::NOTE => 'util-note util-note-wide',
			DashboardSetting::OPEN => 'dashboard-open'
		};

		// Une tuile et une feuille prennent la pastille de leur univers devant leur titre, la feuille sur
		// son papier (L147), et le bloc à découvert est titré comme une colonne, étant une section de la
		// page et non une tuile. En réglage, le titre passe à la rangée qui le porte avec sa poignée et
		// son interrupteur.
		$open = ($shape === DashboardSetting::OPEN);

		// En réglage, un bloc qui a un contenu se replie sur son titre, pour que la colonne se lise d'un
		// coup d'œil et qu'un bloc se glisse sans faire défiler les autres (retours du 01/11/2026). Le
		// titre le déplie, un bloc à la fois. Un bloc éteint n'est qu'un cadre et n'a rien à déplier.
		$fold = ($setting and $entry['frame'] === FALSE);

		if($open) {
			$heading = '<h2 class="util-board-title util-board-title-lg">'.($fold ? $this->getSettingFoldHead($title) : $title).'</h2>';
		} else {
			$heading = $this->getTileTitle($entry['declaration']['section'], $title, $fold);
		}

		if($setting and $entry['chosen'] === FALSE) {
			$classes .= ' dashboard-block-off';
		}

		if($fold) {
			$classes .= ' dashboard-setting-fold';
		}

		$h = '<div id="'.self::getBlockId($block).'" class="'.$classes.' util-domain-'.$entry['declaration']['section'].'"'.$attributes.'>';

			// La punaise ouvre la feuille, au-dessus de son intitulé, comme sur la Semaine du planning.
			if($shape === DashboardSetting::NOTE) {
				$h .= '<span class="util-note-pin">'.\Asset::icon('pin-angle-fill').'</span>';
			}

			if($setting) {

				// Hors de la grille, le bloc à découvert n'a pas de voisin parmi lesquels se glisser.
				$h .= \main\DesignUi::getTitle(
					NULL,
					(($sortable and $open === FALSE) ? \main\DesignUi::getDragHandle() : '').$heading,
					($entry['declaration']['until'] === NULL) ? new PreferenceUi()->getBlockSwitch($eStructure, $scope, $block, $entry['chosen']) : '',
					'dashboard-setting-title'
				);

				// Un cadre n'a ni contenu ni pied : il n'a rien lu, et un pied mènerait à une liste dont
				// l'accueil ne montre rien.
				if($entry['frame']) {
					return $h.'</div>';
				}

			} else {
				$h .= $heading;
			}

			// Dans une tuile ou une feuille, quelle que soit sa colonne, une carte que le package pose ferait une
			// boîte dans une boîte : `util-flat` les rend à plat. Sur le fond de la page, le bloc à découvert
			// garde les siennes, celles que le design system dessine hors de toute tuile.
			$h .= '<div class="util-board-column-body'.($open ? '' : ' util-flat').'">'.$ui->render($block, $eStructure, $entry['data']).'</div>';

			// Le « Choisir » ouvre un panneau par-dessus l'accueil, le lien suivant mène à l'écran qui porte
			// la liste : deux liens d'un même pied, en texte, là où un bouton pâle par bloc en posait sept au
			// même poids sur l'accueil (L46).
			// Un bloc dont aucun écran ne porte la liste rend une adresse vide, et n'a pas de lien suivant.
			$mores = ($entry['declaration']['choose'] and $setting === FALSE) ? '<a href="'.self::urlChoice($eStructure, $block).'" class="util-more">'.s("Choisir").'</a>' : '';
			$mores .= ($entry['url'] === '') ? '' : '<a href="'.$entry['url'].'" class="util-more"'.self::getTarget($entry['url']).\user\PassageUi::getNavigationOf($entry['url']).'>'.$ui->getUrlLabel($block).'</a>';

			if($mores !== '') {
				$h .= '<div class="util-mores">'.$mores.'</div>';
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * La cellule d'un bloc dans une bande d'univers d'une AMAP (`getSections()`) : ni fond ni bordure, le
	 * tableau du socle la séparant de ses voisines par un filet. Les bandes n'ont pas de réglage.
	 *
	 * Un bloc `WIDE` passe avant la grille et ouvre la bande : il est titré comme une section d'une page du
	 * produit, un rang au-dessus des titres de colonne qu'il précède ; les autres sont titrés comme une
	 * colonne. Il ne doit jamais se lire comme le titre de la page : sous la tête ordinaire, celle de
	 * toutes les pages du produit, c'est un `h3`, le titre de section ordinaire ; sous une bande
	 * d'accueil, dont le titre domine la page, c'est un `h2` nu.
	 */
	private function getCell(\structure\Structure $eStructure, string $block, array $entry, bool $underHero): string {

		$ui = $this->getPackageUi($block);

		$title = $ui->getTitle($block, $entry['data']);

		$section = $entry['declaration']['section'];

		$heading = match($entry['declaration']['shape']) {
			DashboardSetting::WIDE => $underHero ? '<h2>'.$title.'</h2>' : '<h3>'.$title.'</h3>',
			DashboardSetting::TILE, DashboardSetting::NOTE, DashboardSetting::OPEN => '<h2 class="util-board-column-title">'.$title.'</h2>'
		};

		$h = '<div id="'.self::getBlockId($block).'" class="util-board-column util-domain-'.$section.'">';

			if($entry['declaration']['choose']) {

				// Le réglage de ce que le bloc montre se pose à droite de son titre, et non en pied : le
				// pied mène à un autre écran, ce bouton-ci ouvre un panneau par-dessus celui-ci.
				$h .= \main\DesignUi::getTitle(NULL, $heading, '<a href="'.self::urlChoice($eStructure, $block).'" class="btn btn-sm '.$this->getSectionButton($section).'">'.\Asset::icon('sliders').' '.s("Choisir").'</a>', nowrap: TRUE);

			} else {
				$h .= $heading;
			}

			$h .= '<div class="util-board-column-body">'.$ui->render($block, $eStructure, $entry['data']).'</div>';

			// Le geste vers l'écran qui porte la liste est en pied, et non en haut à droite du titre : un
			// bouton posé là ferait quatre poids voisins sur les quatre premières lignes de la cellule, et
			// le titre cesserait de se lire comme un titre.
			$h .= '<div class="util-board-column-foot">';
				$h .= $this->getFootLink($entry['url'], $section, $ui->getUrlLabel($block));
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le geste de pied d'une cellule d'AMAP, vers l'écran qui porte sa liste.
	 */
	private function getFootLink(string $url, string $section, string $label): string {
		return '<a href="'.$url.'" class="btn '.$this->getSectionButton($section).'"'.self::getTarget($url).\user\PassageUi::getNavigationOf($url).'>'.\Asset::icon('arrow-right-short').' '.$label.'</a>';
	}

	// Une adresse externe s'ouvre dans un nouvel onglet, comme tout lien externe du produit.
	private static function getTarget(string $url): string {
		return self::isExternal($url) ? ' target="_blank"' : '';
	}

	/**
	 * Une adresse qui porte un schéma est celle d'un tiers, les écrans du produit étant rendus en chemin, sauf
	 * quand elle mène au site lui-même : la communauté rend les siennes entières (`\main\ForumUi::url()`).
	 */
	public static function isExternal(string $url): bool {

		return (
			str_contains($url, '://') and
			str_starts_with($url, \Lime::getUrl().'/') === FALSE
		);

	}

	/**
	 * Le panneau du « Choisir » d'un bloc : son titre est celui du bloc, son contenu celui que le package
	 * rend. Fermer ne recharge rien, chaque geste du panneau redessinant le bloc derrière lui.
	 */
	public function getChoice(\structure\Structure $eStructure, string $block, array $choice): \Panel {

		$ui = $this->getPackageUi($block);

		return new \Panel(
			id: 'panel-dashboard-choice',
			title: $ui->getTitle($block),
			body: $ui->getChoice($block, $eStructure, $choice)
		);

	}

	/**
	 * Le `DashboardUi` d'un package, résolu par le préfixe du nom du bloc.
	 *
	 * Rendu `object` et non un type nommé : ces classes n'ont ni ancêtre ni interface commune, c'est
	 * leur nom que la convention résout. Leur inventaire de méthodes est tenu par
	 * `test/DashboardBlockSentinel.t.php`, pas par le typage.
	 */
	private function getPackageUi(string $block): object {

		$class = '\\'.DashboardSetting::getPackage($block).'\\DashboardUi';

		return new $class();

	}

	/** Publique pour que la sentinelle vérifie qu'aucune colonne de `DashboardSetting::COLUMNS` n'est sans titre. */
	public function getColumnName(string $column, array $titles = []): string {

		if(array_key_exists($column, $titles)) {
			return encode($titles[$column]);
		}

		return match($column) {
			DashboardSetting::TODO => s("À faire"),
			DashboardSetting::FOLLOW => s("À suivre"),
			DashboardSetting::REVIEW => s("Bilan")
		};

	}

	/**
	 * Publique : le panneau de personnalisation nomme les mêmes univers avec les mêmes mots, et les
	 * recopier les ferait diverger le jour où l'un change.
	 */
	public function getSectionName(string $section): string {

		return match($section) {
			'production' => s("Production"),
			'amap' => s("AMAP"),
			'commercialisation' => s("Vente"),
			'accounting' => s("Gestion"),
			'settings' => s("Paramètres")
		};

	}

	/**
	 * Le titre d'une tuile de l'accueil : la pastille de son univers, puis le titre en phrase
	 * (`util-tile-title`, L108, arbitré le 2026-10-27).
	 */
	public function getTileTitle(string $section, string $title, bool $fold = FALSE): string {

		$content = '<span class="util-icon util-icon-sm util-icon-round util-icon-'.$section.'">'.$this->getSectionIcon($section).'</span>'.$title;

		return '<h3 class="util-tile-title">'.($fold ? $this->getSettingFoldHead($content) : $content).'</h3>';

	}

	/** Publique pour la même raison que `getSectionName()` : le panneau pose la même icône. */
	public function getSectionIcon(string $section): string {

		return match($section) {
			'production' => \Asset::icon('leaf'),
			'amap' => \Asset::icon('people'),
			'commercialisation' => \Asset::icon('basket3'),
			'accounting' => \Asset::icon('piggy-bank'),
			'settings' => \Asset::icon('sliders')
		};

	}

	/**
	 * La bande des paramètres ne se titre pas : ce qu'elle range en pied d'accueil, ce sont des
	 * fonctionnalités à essayer, et « Paramètres » au-dessus dirait le contraire (condition du
	 * 2026-10-05, L12). Le nom reste celui du menu, que la sentinelle compare, et le
	 * panneau de personnalisation continue de nommer la section.
	 *
	 * La bande de l'AMAP non plus : elle est seule sur le tableau de bord de l'AMAP
	 * (`DashboardLib::loadSection()`), et « AMAP » au-dessus redirait le nom de la page (retour
	 * du 2026-10-21).
	 */
	private function hasSectionTitle(string $section): bool {

		return match($section) {
			'production', 'commercialisation', 'accounting' => TRUE,
			'amap', 'settings' => FALSE
		};

	}

	/**
	 * La teinte du geste de pied, celle de l'univers du bloc.
	 *
	 * ⚠️ `settings` prend `btn-light`, la variante neutre que `component.css` documente, parce que
	 * `btn-settings-light` n'y est pas écrite : les quatre autres univers ont leur `.btn-*-light`,
	 * celui-là non. Le jour où elle y entre, cette branche rejoint les autres.
	 */
	private function getSectionButton(string $section): string {

		return match($section) {
			'production' => 'btn-production-light',
			'amap' => 'btn-amap-light',
			'commercialisation' => 'btn-commercialisation-light',
			'accounting' => 'btn-accounting-light',
			'settings' => 'btn-light'
		};

	}

}
?>
