<?php
/**
 * Structure commune pour OTF
 */
class RootTemplate extends SmartTemplate {

	use \Notifiable;

	/**
	 * Lang
	 */
	public string $lang = 'fr';

	/**
	 * Template
	 */
	public string $template = 'default';

	/**
	 * Page title
	 */
	public ?string $title = NULL;

	/**
	 * Text for the description meta tag
	 */
	public ?string $metaDescription = NULL;

	/**
	 * Enable noindex meta tag
	 */
	public bool $metaNoindex = FALSE;

	/**
	 * Canonical URL
	 */
	public ?string $canonical = NULL;

	/**
	 * OpenGraph data
	 */
	public array $og = [];

	/**
	 * Base URL
	 */
	public ?string $base = NULL;

	/**
	 * Header content
	 */
	public ?string $header = NULL;

	/**
	 * Main content
	 */
	public ?string $main = NULL;

	/**
	 * Main container ?
	 */
	public bool $mainContainer = TRUE;

	/**
	 * Display something in the footer
	 */
	public ?string $footer = NULL;

	/**
	 * Admin page
	 */
	public ?string $admin = NULL;

	/**
	 * Favicon
	 */
	public string $favicon;

	public ?string $section = NULL;

	/**
	 * La navigation peut poser deux menus du compte, sous la barre du haut et au pied de la colonne : la garde de
	 * déconnexion des postes de caisse, qui porte un id, ne part qu'avec le premier
	 */
	private bool $hasLogoutGuard = FALSE;

	public function __construct() {

		\Asset::css('util', 'lime.css');

		\Asset::css('main', 'reboot.css');
		\Asset::css('main', 'component.css');
		\Asset::css('main', 'juiciness.css');

		parent::__construct();

		\Asset::js('main', 'juiciness.js');
		\Asset::js('main', 'tableRow.js');

		$this->base = \Lime::getProtocol().'://'.SERVER('HTTP_HOST');
		$this->favicon = $this->getFavicon(LIME_ENV === ENV_DEV);

		$script = '';

		$success = GET('success');

		if($success) {
			$script .= 'Lime.Alert.showStaticSuccess("'.addcslashes(util\TextUi::success($success), '"').'");';
		}

		$error = GET('error', '?string');

		if($error) {

			$options = $this->data->errorOptions ?? [];
			$script .= 'Lime.Alert.showStaticError("'.addcslashes(util\TextUi::error($error, $options), '"').'");';

		}

		if($script) {
			\Asset::jsContent('<script>
				document.addEventListener("DOMContentLoaded", () => {
					'.$script.'
				})
			</script>');
		}

	}

	/**
	 * L'icône d'onglet, qui sert aussi d'icône d'écran d'accueil : en dev, la même en orange, pour qu'un onglet de la
	 * dev ne se confonde pas avec un onglet de la production.
	 *
	 * Un gabarit qui a sa propre icône et sa variante de dev surcharge cette méthode plutôt que de poser `$favicon`
	 * dans son constructeur : l'environnement ne se lit ainsi qu'une fois, ici, et un test joue le côté production
	 * en passant FALSE. Une icône sans variante de dev, comme celle d'un hôte, se pose toujours dans `$favicon`.
	 */
	protected function getFavicon(bool $dev): string {
		return \Asset::getPath('main', $dev ? 'favicon-dev.png' : 'favicon.png', 'image');
	}

	protected function buildAssets(): void {

		\Asset::css('main', 'root.css');

		\Asset::css('util', 'font-open-sans.css');
		\Asset::css('util', 'font-roboto-mono.css');
		\Asset::css('main', 'font-bricolage-grotesque.css');
		\Asset::css('main',  'font-dm-sans.css');

	}

	protected function getTemplate(): string {
		return $this->template;
	}

	protected function buildHtml(string $stream): string {

		\main\OutsideLib::close();

		$nav = $this->getNav();
		$header = $this->getHeader();
		$main = $this->getMain($stream);
		$footer = $this->getFooter();
		$observerBand = $this->getObserverBand();

		$h = '<!DOCTYPE html>';
		$h .= '<html lang="'.$this->lang.'">';

		$h .= '<head>';
			$h .= $this->getHead();
			$h .= Asset::importHtml();
		$h .= '</head>';

		$h .= '<body data-template="'.$this->getTemplate().'" '.(OTF_DEMO ? 'data-demo' : '').' '.(($this->hasSandboxBand() or $observerBand !== '' or $this->hasDemoBand()) ? 'data-sandbox' : '').' '.($this->admin !== NULL ? 'data-admin' : '').' '.($this->data->eUserOnline->notEmpty() ? 'data-nav="'.$this->data->eUserOnline['nav'].'"' : '').'>';

			$h .= $this->getSandboxBand();
			$h .= $observerBand;
			$h .= $this->getDemoBand();

			$h .= '<nav id="root-nav">';
				$h .= $nav;
			$h .= '</nav>';

			$h .= '<header>';
				$h .= $header;
			$h .= '</header>';
			$h .= '<main>';
			 	$h .= $main;
			$h .= '</main>';
			$h .= '<footer>';
				$h .= $footer;
			$h .= '</footer>';

		$h .= '</body>';

		$h .= '</html>';

		return $h;

	}

	protected function buildAjax(string $stream): AjaxTemplate {

		[$ogSiteName, $ogDescription, $ogTitle, $ogType, $ogUrl, $ogImg] = $this->getOg();

		$t = new AjaxTemplate();
		$t->copyInstructions($this);
		
		$t->qs('body')->setAttribute('data-template', $this->getTemplate());
		$t->qs('title')->innerHtml(encode($this->title));
		$t->qs('meta[name="description"]')->setAttribute('content', $this->metaDescription);
		$t->qs('meta[property="og:title"]')->setAttribute('content', $ogTitle);
		$t->qs('meta[property="og:description"]')->setAttribute('content', $ogDescription);
		$t->qs('meta[property="og:url"]')->setAttribute('content', $ogUrl);
		$t->qs('meta[property="og:img"]')->setAttribute('content', $ogImg);
		$t->qs('meta[property="og:site_name"]')->setAttribute('content', $ogSiteName);
		$t->qs('meta[property="og:type"]')->setAttribute('content', $ogType);
		$t->qs('link[rel="icon"]')->setAttribute('href', $this->favicon);
		$t->qs('link[rel="apple-touch-icon-precomposed"]')->setAttribute('href', $this->favicon);
		$t->qs('nav')->innerHtml($this->getNav());
		$t->qs('main')->innerHtml($this->getMain($stream));
		$t->qs('footer')->innerHtml($this->getFooter());

		$this->buildAjaxHeader($t);
		$this->buildAjaxScroll($t);

		return $t;

	}

	protected function buildAjaxScroll(AjaxTemplate $t): void {

		if(server_exists('HTTP_X_REQUESTED_HISTORY') === FALSE) {
			$t->package('main')->resetScroll();
		}

	}

	protected function buildAjaxHeader(AjaxTemplate $t): void {
		$t->qs('header')->innerHtml($this->getHeader());
	}

	/**
	 * Build metadata for HTML document
	 * Must not be called within AJAX navigation query
	 *
	 * @param stdClass $data
	 * @return string
	 */
	protected function getHead(): string {

		[$ogSiteName, $ogDescription, $ogTitle, $ogType, $ogUrl, $ogImg] = $this->getOg();

		$this->canonical ??= LIME_REQUEST_PATH;

		$h = '';
		if($this->base !== NULL) {
			$h .= '<base href="'.$this->base.'">';
		}
		$h .= '<link rel="canonical" href="'.encode($this->canonical).'"/>';
		$h .= '<title>'.encode($this->title ?? '').'</title>';
		$h .= '<meta http-equiv="Content-Type" content="text/html; charset=utf-8">';

		if($this->metaDescription !== NULL) {
			$h .= '<meta name="description" content="'.encode($this->metaDescription).'" />';
		}

		$h .= '<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1" />';

		if($this->favicon !== NULL) {
			$h .= '<link rel="icon" href="'.$this->favicon.'"/>';
			$h .= '<link rel="apple-touch-icon-precomposed" type="image/png" href="'.$this->favicon.'"/>';
		}


		// La démo et le bac à sable copient des pages de la production : aucune ne s'indexe
		if($this->metaNoindex or \main\MainSetting::$indexed === FALSE) {
			$h .= '<meta name="robots" content="noindex"/>';
		}

		// Open graph data
		$h .= '<meta property="og:title" content="'.encode($ogTitle).'"/>';
		$h .= '<meta property="og:site_name" content="'.encode($ogSiteName).'"/>';
		$h .= '<meta property="og:url" content="'.encode($ogUrl).'"/>';
		$h .= '<meta property="og:image" content="'.$ogImg.'"/>';
		$h .= '<meta property="og:type" content="'.$ogType.'"/>';
		$h .= '<meta property="og:description" content="'.encode($ogDescription).'"/>';
		$h .= '<meta property="og:locale" content="'.L::getLang().'"/>';

		return $h;

	}

	protected function getOg(): array {

		$ogUrl = Lime::getUrl().LIME_REQUEST_PATH;
		$ogSiteName = $this->og['siteName'] ?? \Lime::getName();
		$ogImg = $this->og['image'] ?? NULL;

		$ogType = $this->og['type'] ?? 'website';
		$ogDescription = $this->og['description'] ?? $this->metaDescription;
		$ogTitle = $this->og['title'] ?? $this->title;

		return [$ogSiteName, $ogDescription, $ogTitle, $ogType, $ogUrl, $ogImg];

	}

	/**
	 * La bande du bac à sable (`MainSetting::$sandboxBand`) ne se pose que sur une page vue connecté, la seule où la
	 * planche la montre (décidé le 2026-11-21) : un visiteur sans session n'y voit que le refus, qui dit déjà où il
	 * est.
	 */
	protected function hasSandboxBand(): bool {
		return (\main\MainSetting::$sandboxBand and $this->data->eUserOnline->notEmpty());
	}

	protected function getSandboxBand(): string {

		if($this->hasSandboxBand() === FALSE) {
			return '';
		}

		return $this->getInstanceBand('root-sandbox-band', s("Vous êtes sur le bac à sable"), s("Bac à sable"), \main\MainSetting::$productionOrigin, s("Quitter le bac à sable"));

	}

	/**
	 * La bande de la démo (`MainSetting::$demoBand`), sous la règle de celle du bac à sable : sur une page vue connecté
	 * seule. La démo connecte d'office chaque visiteur, donc toute page du logiciel la porte.
	 */
	protected function hasDemoBand(): bool {
		return (\main\MainSetting::$demoBand and $this->data->eUserOnline->notEmpty());
	}

	protected function getDemoBand(): string {

		if($this->hasDemoBand() === FALSE) {
			return '';
		}

		return $this->getInstanceBand('root-sandbox-band root-demo-band', s("Vous êtes sur la démo"), s("Démo"), \main\MainSetting::DEMO_EXIT, s("Quitter la démo"));

	}

	/**
	 * Une bande fixée en tête de la page hors de ce qu'une navigation ajax réécrit : où l'on est, en une phrase au
	 * bureau et en un mot au téléphone, et le bouton qui en sort.
	 */
	protected function getInstanceBand(string $class, string $place, string $placeShort, string $exitUrl, string $exitLabel): string {

		$h = '<div class="'.$class.'">';
			$h .= '<span class="hide-xs-down">'.$place.'</span>';
			// Le CSS ne remplace pas un texte par un autre, et la phrase pousserait le bouton hors d'un téléphone
			$h .= '<span class="hide-sm-up">'.$placeShort.'</span>';
			$h .= '<a href="'.$exitUrl.'" class="btn btn-xs btn-primary">'.Asset::icon('escape').' '.$exitLabel.'</a>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * La bande d'une installation qu'un package fermé à la publication tient, sous la règle de celle du bac à sable :
	 * sur une page vue connecté seule, un visiteur sans session n'y voyant que le refus.
	 */
	protected function getObserverBand(): string {

		if($this->data->eUserOnline->empty()) {
			return '';
		}

		$team = $this->data->instanceTeam;

		return implode('', self::notify('main\\getInstanceBand', $this->data->eUserOnline, $team));

	}

	protected function getNav(): string {
		return '';
	}

	protected function getHeader(): string {
		return '';
	}

	protected function getMain(string $stream): string {
		return '';
	}

	protected function getFooter() {

		$h = '';

		if(
			$this->data->eUserOnline->notEmpty() and
			$this->data->logInExternal !== NULL
		) {
			$h .= new user\UserUi()->logOutExternal($this->data->logInExternal[0]);
		}

		if($this->data->isTab) {
			$h .= new user\TabUi()->badge($this->data->eUserOnline);
		}

		if($this->data->browserObsolete) {
			$h .= '<div class="util-block-warning ml-1 mr-1">'.$this->getWarningObsoleteBrowser().'</div>';
		}

		$h .= $this->getTos();

		return $h;

	}

	protected function getTos(): string {

		if($this->data->tos === NULL) {
			return '';
		}

		return new \user\TosUi()->getTrigger();

	}

	protected function getFooterUsageLinks(): array {

		$links = [
			['title' => s("Qui sommes-nous ?"), 'href' => \main\MainSetting::URL_ASSOCIATION],
			...self::getSitePageLinks(s("Mentions légales"), 'legal'),
			['title' => s("Nous contacter"), 'href' => \main\MainSetting::URL_ASSOCIATION.'/nous-contacter'],
		];

		$links = array_merge($links, ...self::notify('main\\getFooterUsageLinks', $this->data->ccStructureUser));

		return array_merge(
			$links,
			(\user\UserSetting::TOS_URL === NULL) ? [] : [['title' => s("Conditions d'utilisation"), 'href' => self::getSiteUrl(\user\UserSetting::TOS_URL)]],
			self::getSitePageLinks(s("Conformité légale"), 'compliance'),
		);

	}

	// Le lien vers une page de la communauté, dans une liste de liens du pied : aucun sans elle.
	protected static function getForumPageLinks(string $title, string $page): array {

		$url = \main\ForumUi::url($page);

		if($url === NULL) {
			return [];
		}

		return [
			['title' => $title, 'href' => $url],
		];

	}

	// Le lien vers une page du site de présentation, dans une liste de liens du pied : aucun sans lui.
	protected static function getSitePageLinks(string $title, string $page): array {

		$url = \main\SiteUi::getSitePage($page);

		if($url === NULL) {
			return [];
		}

		return [
			['title' => $title, 'href' => self::getSiteUrl($url)],
		];

	}

	protected function getDefaultFooter() {

		$h = '';

		if($this->footer === NULL) {
			$h .= '<div class="util-footer font-sm">';

				$h .= \main\DesignUi::getBrushSeparator('top');

				$h .= '<div class="container">';

					$h .= '<div class="footer-content">';

						$h .= '<div class="footer-content-text">';
							$h .= $this->getLogo();
						$h .= '</div>';

						$h .= '<div class="footer-content-links">';

							$h .= '<div>';

								$h .= $this->getFooterBlocLinks(s("Ressources"), [
									...self::getForumPageLinks(s("Développeurs"), 'buildContribute'),
									['title' => s("Aide"), 'href' => \learning\HelpUi::urlHome(self::getSiteUrl(''))],
									['title' => s("Aide à la comptabilité"), 'href' => self::getSiteUrl('/articles/')],
									...self::getSitePageLinks(s("Questions fréquentes"), 'faq'),
									['title' => s("Explorer la ferme démo"), 'href' => \structure\Structure::DEMO_URL.'/series?view=area'],
								]);

							$h .= '</div>';

							$h .= '<div>';

								$linksNewsletter = self::getSitePageLinks(s("S'inscrire à l'infolettre"), 'newsletter');

								if($linksNewsletter !== []) {
									$h .= $this->getFooterBlocLinks(s("Infolettre"), $linksNewsletter);
								}

								$h .= $this->getFooterBlocLinks(s("Discord"), [
									['title' => s("Salon de discussion"), 'href' => \main\MainSetting::URL_DISCORD_CHANNEL, 'target' => '_blank'],
									['title' => s("Recevoir une invitation"), 'href' => \main\MainSetting::URL_DISCORD_INVITE, 'target' => '_blank'],
								]);

							$h .= '</div>';

							$h .= '<div>';

								$h .= $this->getFooterBlocLinks(s("Utilisation"), $this->getFooterUsageLinks());

								$h .= '</div>';

						$h .= '</div>';

					$h .= '</div>';

				$h .= '</div>';
			$h .= '</div>';

		} else {
			$h .= $this->footer;
		}

		return $h;

	}

	public static function getSiteUrl(string $path, ?string $host = LIME_HOST): string {
		return \main\SiteUi::url($path, $host);
	}

	protected function getLogo(): string {

		$h = '<a class="footer-logo" href="'.Lime::getUrl().'">';
			$h .= \Asset::svg('main', 'svg/logo-otf.svg');
			$h .= s('{siteName}');
		$h .= '</a>';

		return $h;

	}

	/**
	 * Le rond du compte, qui ouvre son menu au survol, vers le haut au pied de la colonne d'une structure et vers
	 * le bas partout ailleurs.
	 */
	protected function getUserButton(string $position): string {

		$h = '<a class="nav-user nav-item" data-dropdown="'.$position.'" data-dropdown-hover="true">';
			$h .= \user\UserUi::getVignette($this->data->eUserOnline, '1.75rem').'  ';
			$h .= Asset::icon(match($position) {
				'top' => 'chevron-up',
				'bottom' => 'chevron-down',
			});
		$h .= '</a>';

		return $h;

	}

	/**
	 * Les liens du menu du compte, entre son nom et la déconnexion. Un gabarit qui sert un autre site que celui du
	 * compte les remplace par les siens.
	 */
	protected function getUserMenuLinks($data): string {

		$h = '<a href="'.Lime::getUrl().'" class="dropdown-item">'.Asset::icon('house-fill').'  '.s("Accueil").'</a>';

		if(\user\UserSetting::$accountOpen) {

			if(Lime::getHost() === LIME_HOST) {
				$h .= '<a href="'.self::getSiteUrl('/main/account').'" class="dropdown-item">'.Asset::icon('person-fill').'  '.s("Mon compte").'</a>';
			} else {
				$h .= '<a href="'.self::getSiteUrl('/main/account').'" class="dropdown-item" target="_blank">'.Asset::icon('person-fill').'  '.s("Mon compte").'</a>';
			}

		}

		$h .= $this->getUserMenuOrders($data);
		$h .= $this->getUserMenuLearning($data);

		return $h;

	}

	/**
	 * Mes commandes, sous l'accueil communautaire qui lui laisse l'espace client. Sur le domaine des boutiques, le menu du
	 * compte reste celui de la boutique et ne l'annonce pas (décidé le 2026-12-08). Ce domaine appartient au package shop,
	 * que l'export public retire.
	 */
	protected function getUserMenuOrders($data, ?string $host = LIME_HOST): string {

		if(
			$data->hasCommunityHome === FALSE or
			(
				\structure\StructureSetting::hasCommercialisationApp() and
				\shop\ShopSetting::$domain === $host
			)
		) {
			return '';
		}

		return '<a href="'.self::getSiteUrl('/mes-commandes', $host).'" class="dropdown-item">'.Asset::icon('basket-fill').'  '.s("Mes commandes").'</a>';

	}

	protected function getUserMenuLearning($data): string {

		if($data->hasLearning === FALSE) {
			return '';
		}

		return '<a href="'.self::getSiteUrl('/mes-formations').'" class="dropdown-item">'.Asset::icon('mortarboard-fill').'  '.s("Mes formations").'</a>';

	}

	protected function getUserMenu($data): string {

		// Le menu ne porte aucune structure : on en change par le nom de la structure ouverte, ou par l'accueil.
		$h = '<div class="dropdown-list">';

			$h .= '<div class="dropdown-title">'.$data->eUserOnline->getName().'</div>';

			$h .= $this->getUserMenuLinks($data);

			if(OTF_DEMO === FALSE) {

				$h .= '<div class="dropdown-divider"></div>';

				$h .= '<form method="post" action="'.Lime::getUrl().'/user/log:out">';
					$h .= '<button type="submit" class="dropdown-item">'.Asset::icon('escape').'  '.s("Me déconnecter").'</button>';

					if(Lime::getHost() === LIME_HOST) {
						$redirect = Lime::getProtocol().'://'.SERVER('HTTP_HOST');
					} else if(
						// Le domaine des boutiques appartient au package shop, que l'export public retire. Sur ce domaine, la
						// déconnexion ramène à la boutique où l'on était
						\structure\StructureSetting::hasCommercialisationApp() and
						isset($data->eShop) /* 404 */ and
						\shop\ShopSetting::$domain === LIME_HOST and
						$data->eShop->notEmpty()
					) {
						$redirect = \shop\ShopUi::url($data->eShop);
					} else {
						$redirect = Lime::getUrl();
					}

					$h .= '<input type="hidden" name="redirect" value="'.$redirect.'"/>';
				$h .='</form>';

				// Les postes de caisse que cet appareil tient se rendent avant la déconnexion. La caisse appartient au
				// package selling, que l'export public retire
				if(
					\structure\StructureSetting::hasCommercialisationApp() and
					$this->hasLogoutGuard === FALSE
				) {
					$h .= \selling\MarketDeviceUi::getLogoutGuard($data->eUserOnline, $data->ccStructureUser);
					$this->hasLogoutGuard = TRUE;
				}

				if(\user\ConnectionLib::isSuper()) {
					$h .= '<div class="dropdown-divider"></div>';
					$h .= '<a href="'.Lime::getUrl().'/user/admin/" class="dropdown-item">'.\Asset::icon('server').' '.s("Administrer").'</a>';
				}

			}

		$h .= '</div>';

			return $h;

	}

	protected function getWarningObsoleteBrowser(): string {

		$alert = '<div>';
			$alert .= s("Attention, vous utilisez un vieux navigateur qui n'est pas compatible avec ce site. Merci d'utiliser un navigateur plus récent : <linkChrome>Google Chrome 111+</linkChrome>, <linkFirefox>Firefox 113+</linkFirefox> ou <linkEdge>Edge 111+</linkEdge>. Sur iPhone et iPad, c'est la version d'iOS qui compte : iOS 16 au minimum.",
			['linkChrome' => '<a href="https://www.google.com/chrome/">', 'linkFirefox' => '<a href="https://www.getfirefox.com/">', 'linkEdge' => '<a href="https://www.microsoft.com/edge">']);
		$alert .= '</div>';

		return $alert;

	}

	protected function getFooterBlocLinks(string $titre, array $links): string {

		$h = '<div class="footer-block-links">';

			$h .= '<h3>'.$titre.'</h3>';

			$h .= '<ul>';

			foreach($links as $link) {
				$h .= '<li><a '.(isset($link['target'])?'target="'.$link['target'].'"':'').'href="'.$link['href'].'">'.$link['title'].'</a></li>';
			}

			$h .= '</ul>';

		$h .= '</div>';

		return $h;

	}

}

?>
