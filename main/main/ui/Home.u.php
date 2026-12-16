<?php
namespace main;

class HomeUi {

	use \Notifiable;

	public function __construct() {

		\Asset::css('main', 'home.css');

	}

	/**
	 * Les cartes de l'espace client, préparées par `CustomerSpaceLib::load()` : les demandes d'adhésion en tête, puis
	 * les cartes AMAP des adhérents, puis les producteurs, boutiques, commandes et factures. Elles viennent de la
	 * commercialisation, que la version publique n'installe pas.
	 */
	public function getCustomerSpace(array $customerSpace): string {

		if(\structure\StructureSetting::hasCommercialisationApp() === FALSE) {
			return '';
		}

		$h = new \amap\HomeUi()->getRequests($customerSpace['cMembershipRequest']);
		$h .= new \amap\HomeUi()->getList($customerSpace['cCustomerAmap']);
		$h .= new \pass\SubscribeUi()->getHome($customerSpace['cPass'], $customerSpace['cSaleBasket']);
		$h .= new \selling\CustomerUi()->getHome($customerSpace['cCustomerPrivate'], $customerSpace['cCustomerPro'], $customerSpace['cShop'], $customerSpace['cSale'], $customerSpace['cInvoice'], $customerSpace['sellerTypesSale'], $customerSpace['sellerTypesInvoice']);

		return $h;

	}

	public function getCustomerSpaceEmpty(array $customerSpace): string {

		if(
			\structure\StructureSetting::hasCommercialisationApp() === FALSE or
			$customerSpace['cCustomerPrivate']->notEmpty() or
			$customerSpace['cCustomerPro']->notEmpty()
		) {
			return '';
		}

		return DesignUi::getWelcome(
			s("Vous n'avez encore commandé chez aucun producteur"),
			'<p>'.s("Vos commandes, vos factures et vos contrats AMAP apparaîtront ici dès votre première commande.").'</p>',
			\Asset::svg('main', 'friends/panier.svg')
		);

	}

	/**
	 * Les invitations en attente, celles des structures et, dans la même tuile, les invitations à
	 * s'abonner d'une AMAP que `CustomerSpaceLib::load()` a préparées.
	 */
	public function getInvites(\Collection $cInvite, array $customerSpace): string {

		$items = new \amap\SubscriptionInvitationUi()->getPending($customerSpace['cSubscriptionInvitation']);

		if($cInvite->empty() and $items === '') {
			return '';
		}

		return new \structure\InviteUi()->getPending($cInvite, $items);

	}

	/**
	 * Les structures du compte : ses favorites en grand, puis le lanceur, une icône par structure et une
	 * rangée par type. Une favorite sort du lanceur, et l'ordre des favorites est celui du lanceur. Sans
	 * favoris (`$hasFavorites`), toutes celles qui peuvent l'être sont en grand, sans étoile. Les copies de
	 * formation que le bac à sable range par série viennent en dernière rangée (`$ccStructureCopy`), et celles de la
	 * production ont leur page, où mène un lien qui les compte (`getCopiesMore()`). Une copie d'une série mise en
	 * favori est en grand après les favorites (`$cStructureFavoriteCopy`), toujours avec l'étoile qui la rend à sa
	 * série. Un compte qui ouvre tous les groupes trouve sous la rangée des siens le lien vers les autres
	 * (`getVisitableMore()`), et à la fin de l'accueil quand cette rangée n'est pas là.
	 * Planche « dashboard-169-cartes-structures » (validée le 13/11/2026).
	 */
	public function getStructures(\user\User $eUser, \Collection $ccStructure, \structure\Structure $eStructureCreate, \Collection $cStructureFavorite, \Collection $cStructureFavoriteCopy, bool $hasFavorites, \Collection $ccStructureLauncher, bool $hasStructureDemo, \Collection $cRequestCopy, \Collection $ccStructureCopy, \Collection $ccStructureCopyRow, int $nStructureVisitable): string {

		if($ccStructure->empty() and $ccStructureCopy->empty()) {

			if($eStructureCreate->assertCreate()) {
				return new \structure\MemberUi()->getNoStructures($eUser, $eStructureCreate).$this->getCopiesAlone($cRequestCopy, $nStructureVisitable);
			} else {
				return $this->getCopiesAlone($cRequestCopy, $nStructureVisitable);
			}

		}

		$h = '<div id="home-structures">';

			$hasFavoritesShown = ($cStructureFavorite->notEmpty() or $cStructureFavoriteCopy->notEmpty());

			if($hasFavoritesShown) {

				$h .= '<div class="home-favorites">';
					foreach($cStructureFavorite as $eStructure) {
						$h .= $this->getFavorite($eStructure, $hasFavorites);
					}
					// Une copie n'est en grand que par son favori : elle garde l'étoile qui l'en retire.
					foreach($cStructureFavoriteCopy as $eStructure) {
						$h .= $this->getFavorite($eStructure, TRUE);
					}
				$h .= '</div>';

			}

			foreach($ccStructureLauncher as $type => $cStructure) {

				$title = ($type === \structure\Structure::PRODUCER and $hasFavoritesShown) ?
					s("Mes autres structures") :
					\structure\StructureUi::getText($cStructure->first(), 'my', $cStructure->count());

				$h .= '<h2>'.$title.'</h2>';

				$h .= '<div class="home-launcher">';

					foreach($cStructure as $eStructure) {
						$h .= $this->getApp($eStructure, $hasFavorites);
					}

					if($type === \structure\Structure::PRODUCER and $hasStructureDemo) {
						$h .= $this->getDemoApp();
					}

				$h .= '</div>';

				// La rangée suivante s'ouvre sur son titre, qui ne se colle pas au lien.
				if($type === \structure\Structure::COMMUNITY and $nStructureVisitable > 0) {
					$h .= '<div class="util-mores mb-2">'.$this->getVisitableMore($nStructureVisitable).'</div>';
				}

			}

			// Des groupes tous en favoris, ou aucun : le lien n'a plus de rangée sous laquelle se poser.
			$hasVisitableMore = (
				$nStructureVisitable > 0 and
				$ccStructureLauncher->offsetExists(\structure\Structure::COMMUNITY) === FALSE
			);

			$h .= $this->getCopySeries($ccStructureCopy, $ccStructureCopyRow);

			// Toutes les fermes du compte sont en grand : la démonstration n'a plus de rangée où se ranger.
			$hasDemoMore = (
				$hasStructureDemo and
				$ccStructureLauncher->offsetExists(\structure\Structure::PRODUCER) === FALSE
			);

			if($hasDemoMore or $hasVisitableMore or $cRequestCopy->notEmpty()) {
				$h .= '<div class="util-mores">';
					if($hasVisitableMore) {
						$h .= $this->getVisitableMore($nStructureVisitable);
					}
					$h .= $this->getCopiesMore($cRequestCopy);
					if($hasDemoMore) {
						$h .= '<a href="'.\structure\Structure::DEMO_URL.'/series?view=area" class="util-more">'.s("Explorer la ferme de démonstration").'</a>';
					}
				$h .= '</div>';
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Une favorite en grand, dans une carte coiffée d'une bande grise : son logo à cheval dessus, avec
	 * l'étoile qui la retire des favoris, son nom, l'entrée du tableau de bord quand il lui est ouvert, et
	 * ses raccourcis. Une AMAP ou un groupe n'a que la porte de son icône.
	 * Planche « dashboard-169-favorite » (piste « Une couverture », validée le 14/11/2026).
	 */
	private function getFavorite(\structure\Structure $eStructure, bool $hasFavorites): string {

		$h = '<div class="home-favorite util-card util-card-gap">';

			$h .= '<div class="home-favorite-cover util-card-bleed"></div>';

			$h .= '<div class="home-app-logo">';
				$h .= self::getAppLink($eStructure, \structure\StructureUi::getLogo($eStructure, '100%'));
				if($hasFavorites) {
					$h .= '<a data-ajax="/main/index:doUpdateFavorite" post-id="'.$eStructure['eMember']['id'].'" post-favorite="0" class="home-app-star">'.\Asset::icon('star-fill').'</a>';
				}
			$h .= '</div>';

			$h .= '<h2 class="mb-0">'.encode($eStructure['name']).'</h2>';

			$url = self::getAppUrl($eStructure);

			if($eStructure['hasDashboard']) {
				$h .= '<a href="'.$eStructure->getUrl('dashboard').'" class="btn btn-primary">'.\Asset::icon('grid-1x2').' '.s("Tableau de bord").'</a>';
			} else if(
				$eStructure->isProducer() === FALSE and
				$url !== NULL
			) {
				$h .= '<a href="'.$url.'" class="btn btn-primary">'.s("Ouvrir {the}", ['the' => \structure\StructureUi::getText($eStructure, 'the')]).'</a>';
			}

			// Les entrées de la structure qui ne sont pas un raccourci réglable se rangent parmi eux, comme
			// sur l'accueil d'une structure seule.
			$doors = '';

			foreach(\structure\StructureUi::getOtherDoors($eStructure) as $door) {
				$doors .= \main\DesignUi::getChip('a', $door['content'], states: ['link'], attributes: ['href' => $door['url']]);
			}

			$shortcuts = $this->getChips($eStructure['shortcuts'], $doors, FALSE);

			if($shortcuts !== [] or $doors !== '') {
				$h .= new \dashboard\DashboardUi()->getShortcutChips($eStructure, $shortcuts, after: $doors);
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les raccourcis que la carte d'une structure range en pastilles. Ceux de la grille de démarrage
	 * (`DashboardSetting::HOME_START`) y prennent leur case quand elle paraît (`$inStart`), et ne se montrent jamais
	 * seuls : sans autre pastille ni autre entrée, ils n'ont pas de rangée (décidé le 2026-12-13).
	 */
	private function getChips(array $shortcuts, string $doors, bool $inStart): array {

		$shortcutsStart = $this->getShortcutsStart($shortcuts);

		if(
			$inStart or
			(count($shortcutsStart) === count($shortcuts) and $doors === '')
		) {
			return array_diff_key($shortcuts, $shortcutsStart);
		}

		return $shortcuts;

	}

	private function getShortcutsStart(array $shortcuts): array {
		return array_filter($shortcuts, fn(array $entry): bool => $entry['declaration']['home'] === \dashboard\DashboardSetting::HOME_START);
	}

	/**
	 * Une icône du lanceur, qui mène droit à sa structure. Quand l'accueil trie par favori, celle d'une
	 * structure qui peut l'être porte une étoile vide qui la met en grand.
	 */
	private function getApp(\structure\Structure $eStructure, bool $hasFavorites): string {

		$h = '<div class="home-app">';

			$h .= self::getAppLink(
				$eStructure,
				'<span class="home-app-logo">'.\structure\StructureUi::getLogo($eStructure, '100%').'</span>'.
				'<span class="home-app-name">'.encode($eStructure['name']).'</span>',
				'home-app-link'
			);

			if(
				$hasFavorites and
				$eStructure->acceptFavorite()
			) {
				$h .= '<a data-ajax="/main/index:doUpdateFavorite" post-id="'.$eStructure['eMember']['id'].'" post-favorite="1" class="home-app-star">'.\Asset::icon('star').'</a>';
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Où mène l'icône : un groupe à sa page, une AMAP à son écran, une ferme où mène le menu du compte.
	 * Une AMAP que le compte ne gère pas et qu'aucune de ses fermes ne livre n'a pas d'écran qui lui soit
	 * ouvert : l'icône ne mène nulle part plutôt qu'à un refus.
	 */
	public static function getAppUrl(\structure\Structure $eStructure): ?string {

		if($eStructure->isAmap()) {

			if($eStructure->canManage()) {
				return $eStructure->getAmapUrl();
			}

			// L'écran AMAP de la ferme qui la livre, que `HomeLib::load()` pose sur chaque AMAP du compte.
			if($eStructure['urlAmap'] !== NULL) {
				return $eStructure['urlAmap'];
			}

			return NULL;

		}

		return \structure\StructureUi::getMenuUrl($eStructure, NULL) ?? \structure\StructureUi::url($eStructure);

	}

	/** Le lien de l'icône, ou son contenu seul quand elle ne mène nulle part. */
	private static function getAppLink(\structure\Structure $eStructure, string $content, string $class = ''): string {

		$url = self::getAppUrl($eStructure);
		$classAttribute = ($class !== '') ? ' class="'.$class.'"' : '';

		if($url === NULL) {
			return '<span'.$classAttribute.'>'.$content.'</span>';
		}

		return '<a href="'.$url.'"'.$classAttribute.'>'.$content.'</a>';

	}

	/**
	 * Le lien de l'accueil vers les réseaux et groupes de formation actifs dont le compte n'est pas membre, avec leur
	 * nombre, que seul un compte qui les ouvre tous reçoit (`MemberLib::isVisitorOnline()`).
	 * Planche « groupe-g193-tous-les-reseaux » (1B, arbitrée le 07/12/2026).
	 */
	private function getVisitableMore(int $nStructureVisitable): string {
		return '<a href="/autres-groupes" class="util-more">'.s("Autres groupes").' '.DesignUi::getCounter($nStructureVisitable).'</a>';
	}

	/**
	 * La page des réseaux et groupes de formation dont le compte n'est pas membre, une rangée du lanceur par nature,
	 * chacune par nom. Chaque icône ouvre la page du groupe.
	 * Planche « groupe-g193-tous-les-reseaux » (2a et 3a, arbitrées le 07/12/2026).
	 */
	public function getVisitable(\Collection $ccStructure): string {

		$h = DesignUi::getPageHeader(s("Groupes dont vous n'êtes pas membre"));

		if($ccStructure->empty()) {
			return $h.DesignUi::getBlockEmpty(s("Vous êtes membre de tous les groupes"));
		}

		$h .= '<div id="home-structures">';

			foreach([\structure\Structure::NETWORK, \structure\Structure::EDUCATION] as $communityType) {

				if($ccStructure->offsetExists($communityType) === FALSE) {
					continue;
				}

				$cStructure = $ccStructure[$communityType];

				$h .= '<h2>'.\structure\StructureUi::getText($cStructure->first(), 'kind', $cStructure->count()).'</h2>';

				$h .= '<div class="home-launcher">';
					foreach($cStructure as $eStructure) {
						$h .= $this->getApp($eStructure, FALSE);
					}
				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le lien de l'accueil vers les copies de structures de formation que le compte a reçues, avec leur nombre. Il ne
	 * parait que si le compte en a une, et vient du package qui les fait recevoir (`getHomeCopiesMore`).
	 * Planche « sandbox-p35-production » (emplacement E2, validé le 24/11/2026).
	 */
	private function getCopiesMore(\Collection $cRequestCopy): string {

		if($cRequestCopy->empty()) {
			return '';
		}

		return self::notify('getHomeCopiesMore', $cRequestCopy)[0];

	}

	/**
	 * Les copies de structures de formation que le compte a reçues, une série par jour de réception, la plus récente
	 * ouverte et les autres repliées. La tête d'une série et le geste qui la supprime viennent du package qui les fait
	 * recevoir (`getHomeCopySeriesHead`, `getHomeCopySeriesClose`) : le formateur reçoit une série par session, sous
	 * les mêmes noms, et la retire d'un seul geste quand la session est passée. Chaque icône porte l'étoile du lanceur,
	 * et une copie mise en favori quitte sa rangée pour la tête de l'accueil (décidé le 2026-11-24) : la rangée est celle de
	 * `$ccStructureCopyRow`, et une série toute favorite ne garde que sa tête.
	 * Planche « sandbox-p35-a » (piste A, validée le 24/11/2026).
	 */
	private function getCopySeries(\Collection $ccStructureCopy, \Collection $ccStructureCopyRow): string {

		if($ccStructureCopy->empty()) {
			return '';
		}

		$h = '<h2>'.s("Mes copies de formation").'</h2>';

		$isOpen = TRUE;

		foreach($ccStructureCopy as $day => $cStructure) {

			$cStructureRow = $ccStructureCopyRow[$day];

			$head = self::notify('getHomeCopySeriesHead', $day, $cStructure)[0];

			// Une série dont toutes les copies sont en grand n'a rien à déplier. La tête est un lien : elle porte le
			// titre de la série, un bloc qu'un bouton ne contient pas.
			$title = DesignUi::getTitle(
				NULL,
				$cStructureRow->empty() ? $head : DesignUi::getFoldHead($head, tag: 'a'),
				self::notify('getHomeCopySeriesClose', $day, $cStructure)[0]
			);

			$launcher = '';

			if($cStructureRow->notEmpty()) {
				$launcher .= '<div class="home-launcher">';
					foreach($cStructureRow as $eStructure) {
						$launcher .= $this->getApp($eStructure, TRUE);
					}
				$launcher .= '</div>';
			}

			$h .= DesignUi::getFold($title, $launcher, $isOpen);

			$isOpen = FALSE;

		}

		return $h;

	}

	/** Les liens vers les copies et vers les autres groupes d'un compte que l'accueil ne range avec aucune structure. */
	public function getCopiesAlone(\Collection $cRequestCopy, int $nStructureVisitable): string {

		if($cRequestCopy->empty() and $nStructureVisitable === 0) {
			return '';
		}

		$h = '<div id="home-structures"><div class="util-mores">';
			if($nStructureVisitable > 0) {
				$h .= $this->getVisitableMore($nStructureVisitable);
			}
			$h .= $this->getCopiesMore($cRequestCopy);
		$h .= '</div></div>';

		return $h;

	}

	private function getDemoApp(): string {

		$h = '<div class="home-app">';
			$h .= '<a href="'.\structure\Structure::DEMO_URL.'/series?view=area" class="home-app-link">';
				$h .= '<span class="home-app-logo home-app-demo">'.\Asset::image('main', 'favicon.png').'</span>';
				$h .= '<span class="home-app-name">'.s("Ferme de démonstration").'</span>';
			$h .= '</a>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * La ferme d'un compte qui n'en a qu'une, en tête de son accueil, dans une carte comme une favorite,
	 * sans la bande qui la distingue de ses voisines : son logo, son nom, l'entrée du tableau de bord
	 * quand il lui est ouvert et ses raccourcis, puis, dans la même carte, ce qu'elle peut encore essayer. Tout se range sur
	 * l'axe gauche du titre, comme l'accueil d'un compte à plusieurs structures (décidé le 2026-11-14).
	 * Pas d'étoile : seule, elle n'a rien à mettre en favori. Aucun chiffre, ils sont au tableau de bord.
	 * Planche « dashboard-169-arrivee » (piste « Une carte qui avance », temps 4, retenue le 14/11/2026),
	 * la carte ajoutée le 14/11/2026.
	 */
	public function getStructure(\structure\Structure $eStructure, \Collection $cRequestCopy, bool $hasExtras, int $nStructureVisitable): string {

		$h = '<div id="home-structures">';

			$h .= '<div class="home-favorite util-card util-card-gap">';

				$h .= '<div class="home-app-logo">';
					$h .= self::getAppLink($eStructure, \structure\StructureUi::getLogo($eStructure, '100%'));
				$h .= '</div>';

				$h .= '<h2 class="mb-0">'.encode($eStructure['name']).'</h2>';

				if($eStructure['hasDashboard']) {
					$h .= '<a href="'.$eStructure->getUrl('dashboard').'" class="btn btn-primary">'.\Asset::icon('grid-1x2').' '.s("Tableau de bord").'</a>';
				}

				// Les autres entrées de la structure se rangent parmi ses raccourcis, au même rang qu'eux.
				$doors = '';

				// La facturation électronique pas encore activée a sa case dans la grille du dessous, qui la
				// propose : un raccourci vers la même adresse la doublerait (retours du 01/11/2026).
				if($eStructure['startUsed']['pdp']) {
					foreach(\structure\StructureUi::getOtherDoors($eStructure) as $door) {
						$doors .= \main\DesignUi::getChip('a', $door['content'], states: ['link'], attributes: ['href' => $door['url']]);
					}
				}

				$start = $this->getStructureStart($eStructure, $this->getShortcutsStart($eStructure['shortcuts']));
				$shortcuts = $this->getChips($eStructure['shortcuts'], $doors, $start !== '');

				if($shortcuts !== [] or $doors !== '') {
					$h .= new \dashboard\DashboardUi()->getShortcutChips($eStructure, $shortcuts, after: $doors);
				}

				$h .= $start;

			$h .= '</div>';

			// Sur le bac à sable, l'accueil s'arrête aux structures (`MainSetting::$homeExtrasOpen`).
			if($hasExtras or $nStructureVisitable > 0 or $cRequestCopy->notEmpty()) {
				$h .= '<div class="util-mores">';
					if($nStructureVisitable > 0) {
						$h .= $this->getVisitableMore($nStructureVisitable);
					}
					$h .= $this->getCopiesMore($cRequestCopy);
					if($hasExtras) {
						$h .= '<a href="'.\structure\Structure::DEMO_URL.'/series?view=area" class="util-more">'.s("Explorer la ferme de démonstration").'</a>';
					}
				$h .= '</div>';
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le catalogue du bloc « À essayer » du tableau de bord, nommé par ce que la structure veut faire.
	 * Seul ce qui lui reste à essayer y a sa case, comme au bloc : ce qu'elle utilise quitte la grille,
	 * et ses raccourcis l'ouvrent au-dessus (décidé le 2026-11-14) ; une entrée qu'elle ne peut pas
	 * ouvrir n'a pas de case non plus. Rien ne se montre quand plus rien ne reste à essayer. Le plan de culture ouvre la grille, où qu'il soit dans le
	 * catalogue : c'est par lui qu'une ferme commence (retours du 31/10/2026), et l'ordre du catalogue
	 * reste celui de la page d'arrivée. Les cases gardent la même largeur jusque sur la dernière rangée
	 * (`util-tiles-touch-equal`).
	 * Les raccourcis de démarrage (`$shortcutsStart`) y prennent leur case après la comptabilité, sans faire paraître
	 * à eux seuls une grille que le catalogue ne remplit pas (décidé le 2026-12-13).
	 * Planche « dashboard-136-tuile-demarrage » (piste G, retenue le 31/10/2026).
	 */
	private function getStructureStart(\structure\Structure $eStructure, array $shortcutsStart): string {

		if($eStructure['startRemaining'] === []) {
			return '';
		}

		$tiles = '';
		$hasFeature = FALSE;

		$tilesStart = '';

		foreach($shortcutsStart as $name => $entry) {
			$tilesStart .= \main\DesignUi::getTileLink('a', \Asset::icon($entry['icon']).new \dashboard\DashboardUi()->getShortcutGoal($name, $entry), attributes: ['href' => $entry['url']]);
		}

		foreach(new \structure\StructureUi()->getStartedFeatures($eStructure) as $feature) {

			if(
				($feature['display'] ?? TRUE) and
				$eStructure['startOpenable'][$feature['name']] and
				in_array($feature['name'], $eStructure['startRemaining'], TRUE)
			) {

				$tile = \main\DesignUi::getTileLink('a', ($feature['image'] ?? \Asset::icon($feature['icon'])).$feature['goal'], attributes: ['href' => $feature['url']]);
				$tiles = ($feature['name'] === 'planning') ? $tile.$tiles : $tiles.$tile;
				$hasFeature = TRUE;

			}

			if($feature['name'] === 'accounting') {
				$tiles .= $tilesStart;
				$tilesStart = '';
			}

		}

		if($hasFeature === FALSE) {
			return '';
		}

		$tiles .= $tilesStart;

		$h = '<div class="home-favorite-start">';
			$h .= '<h3>'.(in_array(TRUE, $eStructure['startUsed'], TRUE) ? s("Ce que vous pouvez aussi faire") : s("Ce que vous pouvez faire")).'</h3>';
			$h .= \main\DesignUi::getTiles($tiles, ['touch', 'touch-equal']);
		$h .= '</div>';

		return $h;

	}

	/**
	 * Les blocs de l'accueil : ce qui prend toute la largeur, les invitations puis les structures, et
	 * les tuiles dessous. Jusqu'à trois tuiles, une par colonne et autant de colonnes que de tuiles : des
	 * colonnes équilibrées en hauteur en empileraient deux sous la plus haute et en laisseraient une vide.
	 * Quatre tuiles se rangent par quatre, puis deux et deux. Chacune est une offre qui se compare à sa
	 * voisine : une rangée garde la même hauteur, et ses boutons, la même ligne. Au-delà, elles se lisent
	 * de haut en bas, sans trou sous les plus courtes. `$below` reprend toute la largeur sous les tuiles.
	 * `$margin` à FALSE quand la rangée finit un conteneur qui porte son propre écart, comme une bande.
	 */
	public function getTiles(string $wide, array $tiles, string $below = '', bool $margin = TRUE): string {

		$tiles = array_filter($tiles, fn(string $tile) => $tile !== '');

		if($wide === '' and $tiles === [] and $below === '') {
			return '';
		}

		$layout = match(count($tiles)) {
			0, 1 => ['1'],
			2 => ['2', 'even'],
			3 => ['3', 'even'],
			4 => ['4', 'even'],
			default => ['columns']
		};

		return \main\DesignUi::getTiles($wide.implode('', $tiles).$below, $layout, $margin ? 'mb-2' : '');

	}

	/** Un bloc qui n'est pas une tuile, comme les cartes des structures, sur toute la largeur. */
	public function getWide(string $content): string {

		if($content === '') {
			return '';
		}

		return '<div class="util-tile-wide">'.$content.'</div>';

	}

	public function getTraining(bool $hide = FALSE): string {

		if(\Clock::date() > MainSetting::LIMIT_TRAINING) {
			return '';
		}

		if(\user\ConnectionLib::isLogged() and $hide) {

			$eUser = \user\ConnectionLib::getOnline();

			$key = 'pub-2025001-'.$eUser['id'];
			$expires = strtotime(MainSetting::LIMIT_TRAINING.' + 7 DAYS');

			if(get_exists('training')) {
				\Cache::redis()->set($key, 5);
				return '';
			}

			if(\Cache::redis()->add($key, 0, $expires) === FALSE) {

				$newValue = \Cache::redis()->get($key) + 1;

				if($newValue > 3) {
					return '';
				}

				\Cache::redis()->set($key, $newValue, $expires);

			}

		}

		$h = '<div class="home-blog bg-training util-block stick-xs">';
			$h .= '<div>';
				$h .= \Asset::image('main', 'favicon.png').'';
			$h .= '</div>';
			$h .= '<div>';
				$h .= '<h4 class="mb-0 color-secondary">'.s("29 janvier 2025 dans le Puy-de-Dôme (63)").'</h4>';
				$h .= '<h2>';
					$h .= s("Formation sur {siteName} !");
				$h .= '</h2>';
				$h .= '<div>';
					$h .= '<p>'.s("Une formation à la journée finançable VIVEA est organisée pour {siteName}. Une occasion idéale pour prendre en main ou se perfectionner sur {siteName}, discuter des évolutions possibles sur le logiciel et échanger sur vos problématiques !").'</p>';
					$urlTrainings = SiteUi::getSitePage('trainings');
					if($urlTrainings !== NULL) {
						$h .= '<a href="'.$urlTrainings.'" target="_blank" class="btn btn-secondary" style="margin-bottom: 0.25rem">'.\Asset::icon('chevron-right').' '.s("En savoir plus").'</a>';
					}
					if(\user\ConnectionLib::isLogged() and $hide) {
						$h .= ' <a href="'.\util\HttpUi::setArgument(LIME_REQUEST, 'training', 1).'" class="btn btn-secondary" style="margin-bottom: 0.25rem">'.\Asset::icon('x-lg').' '.s("Ok, cacher ce message").'</a>';
					}
				$h .= '</div>';
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Les prochaines formations de la FRAB AuRA, sur l'accueil des producteurs : sur le fond de la page,
	 * le logo, le titre et l'offre à l'encre de l'application, puis les cartes du catalogue
	 * (`\learning\DateUpcomingUi::getHighlightCourse()`), le visuel à côté du titre. `$viveaFree` dit
	 * que toutes les dates affichées sont gratuites pour le public financé (`TrainingLib::isViveaFree()`).
	 * Planche « groupe-g123-accueil-formations » (piste B1, retenue le 12/11/2026).
	 */
	public function getTrainingCourses(\structure\Community $eCommunity, \Collection $cCourse, bool $viveaFree): string {

		$h = '<div class="home-training-plain">';

			$h .= '<div class="home-training-header">';
				$h .= '<div class="home-training-logo">'.\Asset::svg('main', 'logo-frab-aura.svg').'</div>';
				$h .= '<div>';
					$h .= '<h2>'.s("Se former à {siteName}").'</h2>';
					$h .= '<p>'.$this->getTrainingOffer($viveaFree).'</p>';
				$h .= '</div>';
			$h .= '</div>';

			// Une colonne par formation, quatre au plus (TrainingLib::HOME_COURSES).
			$columns = match($cCourse->count()) {
				1 => 'util-cards-1',
				2 => 'util-cards-2',
				3 => 'util-cards-3',
				4 => 'util-cards-4'
			};

			$ui = new \learning\DateUpcomingUi();

			$h .= '<div class="util-cards '.$columns.'">';
				foreach($cCourse as $eCourse) {
					$h .= $ui->getHighlightCourse($eCommunity, $eCourse);
				}
			$h .= '</div>';

			$urlTrainings = SiteUi::getSitePage('trainings');

			if($urlTrainings !== NULL) {
				$h .= '<a href="'.$urlTrainings.'" class="home-training-all">'.s("Toutes les formations").' '.\Asset::icon('chevron-right').'</a>';
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les mêmes formations sur l'accueil communautaire, dans une tuile à côté de la ferme : un rang par date
	 * (`TrainingLib::getHomeDates()`), le nom de la formation menant à l'inscription, sous la forme de la tuile des
	 * nouveautés, l'offre sous le titre, comme sur les cartes, et le catalogue au pied. Planche « communaute-l-accueil-communaute » (tour 4, F2, retenue le 09/12/2026).
	 */
	public function getTrainingRows(\structure\Community $eCommunity, \Collection $cDate, bool $viveaFree): string {

		$h = '<div class="util-tile">';

			$h .= '<h2 class="util-tile-title"><span class="util-icon util-icon-sm util-icon-round util-icon-brand">'.\Asset::icon('mortarboard').'</span>'.s("Se former à {siteName}").'</h2>';
			$h .= '<p class="util-annotation">'.$this->getTrainingOffer($viveaFree).'</p>';

			$rows = '';
			foreach($cDate as $eDate) {
				$cells = TrainingUi::getEnrollNamed($eCommunity, $eDate);
				$cells .= '<span class="util-annotation">'.\util\DateUi::textual(substr($eDate['startAt'], 0, 10), \util\DateUi::DAY_MONTH).' · '.TrainingUi::getHours(substr($eDate['startAt'], 11, 5), substr($eDate['endAt'], 11, 5)).'</span>';
				$rows .= DesignUi::getRow('div', $cells);
			}
			$h .= DesignUi::getRows($rows);

			$urlTrainings = SiteUi::getSitePage('trainings');

			if($urlTrainings !== NULL) {
				$h .= '<div class="util-mores">';
					$h .= '<a href="'.$urlTrainings.'" class="util-more">'.s("Toutes les formations").'</a>';
				$h .= '</div>';
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les formations que ses réseaux proposent au compte (`\learning\ShareLib::getHomeByUser()`), sous la forme de
	 * « Se former » en rangs, avec l'icône d'un groupe pour l'en distinguer : le nom menant à l'inscription, la date
	 * sans l'année, ou « En ligne », puis sous le nom ce qu'il faut pour s'inscrire, et le réseau quand ils sont
	 * plusieurs (`$networks`). Sur toute la largeur (`$wide`) là où l'accueil n'a pas de colonnes, c'est-à-dire sans la
	 * communauté. Maquette « groupe-g202-decouverte » (A, validée le 10/12/2026).
	 */
	public function getNetworkCourses(\Collection $cCourse, int $networks, bool $wide = FALSE): string {

		$title = ($networks > 1)
			? s("Formations de vos réseaux")
			: s("Formations de {value}", encode($cCourse->first()['community']['name']));

		$h = '<div class="util-tile'.($wide ? ' util-tile-wide' : '').'">';

			$h .= '<h2 class="util-tile-title"><span class="util-icon util-icon-sm util-icon-round util-icon-brand">'.\Asset::icon('people-fill').'</span>'.$title.'</h2>';

			$rows = '';
			foreach($cCourse as $eCourse) {

				$notes = [];

				if($networks > 1) {
					$notes[] = encode($eCourse['community']['name']);
				}

				$condition = \learning\CourseUi::getEnrollCondition($eCourse);

				if($condition !== NULL) {
					$notes[] = $condition;
				}

				if($eCourse->isDated()) {
					$eDate = $eCourse['cDate']->first();
					$link = TrainingUi::getEnrollNamed($eCourse['eCommunity'], $eDate);
					$when = \util\DateUi::textual(substr($eDate['startAt'], 0, 10), \util\DateUi::DAY_MONTH).' · '.TrainingUi::getHours(substr($eDate['startAt'], 11, 5), substr($eDate['endAt'], 11, 5));
				} else {
					$link = '<a href="'.\learning\CourseUi::urlProposed($eCourse).'">'.encode($eCourse['name']).'</a>';
					$when = s("En ligne");
				}

				if($notes === []) {
					$cells = $link;
				} else {
					$cells = '<div>'.$link.'<div class="util-annotation">'.implode(' · ', $notes).'</div></div>';
				}
				$cells .= '<span class="util-annotation">'.$when.'</span>';

				$rows .= DesignUi::getRow('div', $cells);

			}
			$h .= DesignUi::getRows($rows);

			$h .= '<div class="util-mores">';
				$h .= '<a href="/mes-formations" class="util-more">'.s("Mes formations").'</a>';
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	private function getTrainingOffer(bool $viveaFree = FALSE): string {

		if($viveaFree) {
			return s("Avec la FRAB AuRA du réseau bio · 2 h en visio, en petit groupe · <b>gratuit avec VIVEA</b>");
		}

		return s("Avec la FRAB AuRA du réseau bio · 2 h en visio, en petit groupe · <b>prise en charge VIVEA</b>");

	}

	/**
	 * La prochaine date ouverte du réseau, en une feuille de calendrier. Son lien est celui de l'inscription,
	 * chez l'organisme quand la date en donne l'adresse.
	 * Planche « communication-4-accueil-formation-aides » (piste C, retenue le 03/11/2026).
	 */
	public function getTrainingDate(\structure\Structure $eStructure, \learning\Date $eDate): string {

		if($eDate->empty()) {
			return '';
		}

		$h = '<h2 class="util-tile-title"><span class="util-icon util-icon-sm util-icon-round util-icon-brand">'.\Asset::icon('mortarboard').'</span>'.encode($eDate['course']['name']).'</h2>';
		$h .= '<p class="mb-1">'.TrainingUi::getDateSchedule($eDate).'</p>';
		$h .= '<p class="util-annotation mb-1">'.$this->getTrainingOffer().'</p>';
		$h .= TrainingUi::getEnroll($eStructure['community'], $eDate, 'btn btn-outline-primary');

		return DesignUi::getTileCalendar(s("Formation"), substr($eDate['startAt'], 0, 10), $h, more: '<span class="util-tile-calendar-logo">'.\Asset::svg('main', 'logo-frab-aura.svg').'</span>');

	}

	// Le bloc des aides vit dans aid, que la version publique n'installe pas : la page ne le demande que si
	// elle lui a trouvé une ferme.
	public function getAids(\structure\Structure $eStructure, int $aids, int $organizations, string $training = ''): string {
		return implode('', self::notify('getAids', $eStructure, $aids, $organizations, $training));
	}

	// Le formulaire et son action vivent avec la newsletter dans base/mail, la page ne le demande que
	// si PageLib::hasNewsletterForm() l'a ouvert.
	public function getNewsletter(\user\User $eUser): string {
		return implode('', self::notify('getNewsletter', $eUser));
	}

	public function getBlog(\Collection $cNews): string {

		if($cNews->empty()) {

			$h = '<p>'.s("Suivez le blog de {siteName} pour retrouver les annonces de nouvelles fonctionnalités, la feuille de route avec les priorités de développement pour les mois à venir et des ressources pour faciliter la prise en main du site !").'</p>';

			$h .= '<div class="util-mores">';
				$h .= '<a href="https://blog.ouvretaferme.org/" target="_blank" class="util-more">'.s("Découvrir le blog").'</a>';
			$h .= '</div>';

			return $this->getNewsTile($h);

		}

		$news = [];

		foreach($cNews as $eNews) {
			$news[] = [
				'title' => $eNews['title'],
				'url' => 'https://blog.ouvretaferme.org/#news-'.$eNews['id'],
				'publishedAt' => $eNews['publishedAt']
			];
		}

		return $this->getNewsTile($this->getNewsRows($news, 'https://blog.ouvretaferme.org/', ' target="_blank"'));

	}

	/**
	 * Les annonces du salon des nouveautés de la communauté (`ForumLib::getNews()`), à la place du blog et sous sa forme.
	 * Elles s'ouvrent dans l'onglet, comme la tuile de la communauté.
	 */
	public function getForumNews(array $forumNews): string {
		return $this->getNewsTile($this->getNewsRows($forumNews['news'], $forumNews['url'], ''));
	}

	private function getNewsTile(string $content): string {

		$h = '<div class="util-tile util-tile-wide">';
			$h .= '<h2 class="util-tile-title"><span class="util-icon util-icon-sm util-icon-round util-icon-brand">'.\Asset::svg('main', 'svg/logo-otf.svg').'</span>'.s("Du nouveau sur {siteName}").'</h2>';
			$h .= $content;
		$h .= '</div>';

		return $h;

	}

	private function getNewsRows(array $news, string $url, string $target): string {

		$rows = '';

		foreach($news as $item) {
			$cells = '<a href="'.encode($item['url']).'"'.$target.'>'.encode($item['title']).'</a>';
			$cells .= '<span class="util-annotation">'.\util\DateUi::textual($item['publishedAt'], \util\DateUi::DATE).'</span>';
			$rows .= DesignUi::getRow('div', $cells);
		}

		$h = DesignUi::getRows($rows);

		$h .= '<div class="util-mores">';
			$h .= '<a href="'.encode($url).'"'.$target.' class="util-more">'.s("Toutes les actualités").'</a>';
		$h .= '</div>';

		return $h;

	}

	public function getCustomer(\user\User $eUser, \structure\Invite $eInvite): string {

		$class = ($eUser['roleCustomer'] ? 'selected' : '');

		$h = '<a href="'.encode($this->getSignUpUrl('/inscription/client', $eInvite)).'" class="home-user-type home-user-type-'.$class.'">';
			$h .= '<div class="home-user-type-icon">👨‍🍳</div>';
			$h .= '<div class="home-user-type-label">'.s("Je suis client / cliente").'</div>';
		$h .= '</a>';

		return $h;

	}

	public function getProducer(\user\User $eUser, \structure\Invite $eInvite): string {

		$class = ($eUser['roleProducer'] ? 'selected' : '');

		$h = '<a href="'.encode($this->getSignUpUrl('/inscription/producteur', $eInvite)).'" class="home-user-type home-user-type-'.$class.'">';
			$h .= '<div class="home-user-type-icon">'.\user\UserSetting::EMOJI['producer'].'</div>';
			$h .= '<div class="home-user-type-label">'.s("Je suis producteur / productrice").'</div>';
		$h .= '</a>';

		return $h;

	}

	public function getTeacher(\user\User $eUser, \structure\Invite $eInvite): string {

		$class = ($eUser['roleTeacher'] ? 'selected' : '');

		$h = '<a href="/inscription/formation'.$this->getInviteKey($eInvite).'" class="home-user-type home-user-type-'.$class.'">';
			$h .= '<div class="home-user-type-icon">'.\user\UserSetting::EMOJI['teacher'].'</div>';
			$h .= '<div class="home-user-type-label">'.s("Je suis un organisme de formation").'</div>';
		$h .= '</a>';

		return $h;

	}

	public function getConsultant(\user\User $eUser, \structure\Invite $eInvite): string {

		$class = ($eUser['roleConsultant'] ? 'selected' : '');

		$h = '<a href="/inscription/accompagnement'.$this->getInviteKey($eInvite).'" class="home-user-type home-user-type-'.$class.'">';
			$h .= '<div class="home-user-type-icon">'.\user\UserSetting::EMOJI['consultant'].'</div>';
			$h .= '<div class="home-user-type-label" style="font-size: 1rem">'.s("Je suis une structure qui accompagne les producteurs").'</div>';
		$h .= '</a>';

		return $h;

	}

	public function getInviteKey(\structure\Invite $eInvite): string {
		return $eInvite->notEmpty() ? '?invite='.$eInvite['key'] : '';
	}

	/**
	 * Le choix du rôle et la connexion gardent la redirection de l'inscription, que `signUp.p.php` et
	 * `ConnectionLib::getDefaultRedirect()` bornent au site.
	 */
	private function getSignUpUrl(string $url, \structure\Invite $eInvite): string {
		return $this->addRedirect($url.$this->getInviteKey($eInvite));
	}

	public function getLogInUrl(): string {
		return $this->addRedirect('/user/log:form');
	}

	private function addRedirect(string $url): string {

		$redirect = REQUEST('redirect', '?string');

		if($redirect !== NULL) {
			$url = \util\HttpUi::setArgument($url, 'redirect', $redirect);
		}

		return $url;

	}

}
?>
