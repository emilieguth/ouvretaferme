<?php
namespace selling;

/**
 * Affichage d'une page de navigation
 */
class MarketTemplate extends \RootTemplate {

	public string $template = 'market';

	public ?string $selected = NULL;

	// La marque du poste de caisse de cet appareil, que chaque vue de la caisse sur appareil pose
	public string $marketDevice = '';

	// La coquille de la caisse, que le service worker garde pour rouvrir la caisse sans réseau : elle sert à tous les
	// comptes de l'appareil, donc le gabarit n'y lit ni la vente, ni l'utilisateur, et rend la vue telle quelle
	public bool $shell = FALSE;

	// Le nœud qui monte l'écran de la caisse sur appareil, posé par la vue. L'écran rendu attend alors dans un
	// <template> que ce nœud le monte, pour que le chargement en ligne passe par le même montage que la coquille
	public string $snapshot = '';

	public function __construct() {

		parent::__construct();

		self::buildAssets();

		\Asset::css('media', 'media.css');

		\Asset::css('selling', 'market.css');
		\Asset::js('selling', 'market.js');
		// SellingMarketNetwork juge une absence de réponse comme la caisse sur appareil
		\Asset::js('selling', 'marketDeviceQueue.js');

		$this->base = \Lime::getProtocol().'://'.SERVER('HTTP_HOST');

	}

	protected function getTos(): string {
		return '';
	}

	protected function buildHtml(string $stream): string {

		$this->buildTitle();

		$h = '<!DOCTYPE html>';
		$h .= '<html lang="'.$this->lang.'">';

		$h .= '<head>';
			$h .= $this->getHead();
			$h .= \Asset::importHtml();
		$h .= '</head>';

		$h .= '<body data-template="'.$this->getTemplate().'" data-touch="no">';

			$h .= '<nav id="root-nav"></nav>';
			$h .= '<header></header>';
			$h .= '<main>'.$this->getMain($stream).'</main>';
			$h .= '<footer></footer>';

		$h .= '</body>';

		$h .= '</html>';

		return $h;

	}

	// Une navigation d'un écran de la caisse à l'autre réécrit aussi le titre de l'onglet (RootTemplate::buildAjax())
	protected function buildAjax(string $stream): \AjaxTemplate {

		$this->buildTitle();

		return parent::buildAjax($stream);

	}

	// Un écran de la caisse qui a son titre le pose dans sa vue ; à défaut, la coquille porte « Caisse » et les autres
	// écrans la date de la vente
	private function buildTitle(): void {
		$this->title ??= $this->shell ? s("Caisse") : s("Vente du {date}", ['date' => \util\DateUi::textual($this->data->e['deliveredAt'])]);
	}

	protected function getMain(string $stream): string {

		if($this->shell) {
			return $stream;
		}

		$h = '<div class="market-top-wrapper">';
			$h .= '<div class="market-top">';
				$h .= $this->getTop();
			$h .= '</div>';
		$h .= '</div>';
		// market-content-device borne les règles de market.css propres à la caisse sur appareil, sans toucher à l'ancienne
		$classes = [
			$this->data->menu ? 'market-content-menu' : '',
			$this->data->e->acceptMarketDeviceSession() ? 'market-content-device' : '',
		];

		// Ce que la caisse en ligne dit d'un geste resté sans réponse et d'une connexion coupée (SellingMarketNetwork)
		$network = $this->data->e->acceptMarketDeviceSession() ? '' : ' data-market-unanswered="'.encode(AlertUi::getError('Market::unanswered', [])).'" data-market-offline="'.encode(AlertUi::getError('Market::offline', [])).'"';

		$h .= '<div id="market-content" class="'.implode(' ', array_filter($classes)).'"'.$network.($this->data->pointAfterPaid ? ' onrender="Market.pointAfterPaid('.$this->data->e['id'].')"' : '').'>';
			$h .= '<div class="market-sales">';
				$h .= new MarketUi()->getSales($this->data->e, $this->data->ccSale, $this->data->eSaleSelected, $this->data->salesFound, $this->data->menu, $this->data->eUserOnline);
			$h .= '</div>';
			$h .= '<div id="shop-menu-container" class="market-main" data-shop-menu-nav-property="--market-nav-main">';
				$h .= '<div class="market-main-open">';
					$h .= '<a onclick="Market.toggleMenu()" class="btn btn-lg btn-secondary">';
						$h .= '<span class="market-main-open-show">'.\Asset::icon('list').'  '.s("Liste des ventes").'  '.new MarketUi()->getSalesCount($this->data->e, $this->data->nSale).'</span>';
						$h .= '<span class="market-main-open-hide">'.\Asset::icon('x-lg').'  '.s("Cacher les ventes").'</span>';
					$h .= '</a>';
					if($this->data->e->isMarketSelling()) {
						// Sur l'appareil, une vente ne se crée qu'une fois la caisse chargée sur l'appareil
						$h .= '<a data-ajax="/selling/market:doCreateSale" post-menu="'.$this->data->menu.'" post-id="'.$this->data->e['id'].'" class="ml-1 btn btn-lg btn-secondary market-main-open-show'.($this->data->e->acceptMarketDeviceSession() ? ' hide" '.MarketDeviceUi::getShown('open') : '"').'> ';
							$h .= \Asset::icon('plus-circle').'  '.s("Nouvelle vente");
						$h .= '</a>';
						if($this->data->e->acceptMarketDeviceSession()) {
							$h .= '<a href="'.SaleUi::urlMarketDevice($this->data->e).'" data-ajax-navigation="never" class="ml-1 btn btn-lg btn-secondary market-main-open-show hide" '.MarketDeviceUi::getShown('away').'>'.s("Ouvrir un poste de caisse").'</a>';
						}
					}
				$h .= '</div>';
				$h .= '<div class="market-main-content">';
					$h .= $stream;
				$h .= '</div>';
			$h .= '</div>';
		$h .= '</div>';

		if($this->snapshot !== '') {
			return '<template data-market-device-snapshot>'.$h.'</template>'.$this->snapshot;
		}

		return $h;

	}

	protected function getTop(): string {

		$eSale = $this->data->e;

		// Le retour se range dans le bloc du titre pour se centrer sur la ligne du nom du marché, quelle que soit la
		// hauteur que la date et la marque du poste prennent dessous
		$h = '<div class="market-top-title">';
			// Sur l'appareil, la caisse se quitte en document entier : la structure ne se navigue pas dans un document que
			// le service worker de la caisse contrôle
			$h .= '<a href="'.\structure\StructureUi::urlSellingMarket($eSale['structure']).'" class="market-top-back" '.($this->marketDevice !== '' ? 'data-ajax-navigation="never"' : '').'>';
				$h .= \Asset::icon('escape');
			$h .= '</a>';
			$h .= '<h2><span class="market-top-name">'.encode($eSale['customer']->getName()).'</span></h2>';
			// Sur un téléphone, la date perd son année pour que la marque du poste tienne sur sa ligne
			$h .= '<div class="market-top-title-date"><span class="hide-xs-down">'.\util\DateUi::textual($eSale['deliveredAt']).'</span><span class="hide-sm-up">'.\util\DateUi::dayMonthShort($eSale['deliveredAt']).'</span>'.$this->marketDevice.'</div>';
		$h .= '</div>';

		$pages = [
			'items' => s("Articles"),
			'sales' => s("Ventes"),
			'devices' => s("Postes"),
			'settings' => s("Réglages")
		];

		// Sous 768 px, les entrées se replient dans un menu au bout de la barre, qui ne porte que son icône : le nom du
		// marché, la date et la marque du poste y gardent la largeur d'un téléphone (planche R5 du chantier caisse). La page
		// ouverte se lit dans la liste du menu, où elle est marquée
		$h .= '<a class="market-top-item market-top-menu hide-md-up '.(isset($pages[$this->selected ?? '']) ? 'selected' : '').'" data-dropdown="bottom-end">';
			$h .= '<div>'.\Asset::icon('list').'</div>';
		$h .= '</a>';

		$h .= '<div class="dropdown-list">';
			$h .= '<a href="'.SaleUi::urlMarketPage($eSale, 'articles').'" class="dropdown-item '.($this->selected === 'items' ? 'selected' : '').'">'.$pages['items'].' '.\main\DesignUi::getCounter($eSale['items']).'</a>';
			// Le compteur suit les ventes de l'appareil entrées dans le marché par data-market-device-count, comme celui de la
			// barre le fait par son id market-top-sales-<id>
			$h .= '<a href="'.SaleUi::urlMarketPage($eSale, 'ventes').'" class="dropdown-item '.($this->selected === 'sales' ? 'selected' : '').'">'.$pages['sales'].' '.\main\DesignUi::getCounter($eSale['marketSales'], attributes: ['id' => 'market-menu-sales-'.$eSale['id'], 'data-market-device-count' => 'market', 'data-count' => $eSale['marketSales']]).'</a>';
			// Seulement là où la page Postes s'ouvre (sellingMarketAddress())
			if($eSale['marketDevicesPage']) {
				$h .= '<a href="'.SaleUi::urlMarketPage($eSale, 'postes').'" class="dropdown-item '.($this->selected === 'devices' ? 'selected' : '').'">'.$pages['devices'].' '.\main\DesignUi::getCounter($eSale['marketDevicesOpen'], attributes: ['id' => 'market-menu-devices-'.$eSale['id']]).'</a>';
			}
			// L'entrée ne s'affiche qu'à qui peut enregistrer les réglages, comme dans la barre
			if(new Configuration(['structure' => $eSale['structure']])->canUpdate()) {
				$h .= '<a href="'.SaleUi::urlMarketPage($eSale, 'configuration').'" class="dropdown-item '.($this->selected === 'settings' ? 'selected' : '').'">'.\Asset::icon('sliders').' '.$pages['settings'].'</a>';
			}
			$h .= '<div class="dropdown-divider"></div>';
			if($eSale['preparationStatus'] === Sale::CANCELED) {
				$h .= '<a class="dropdown-item disabled">'.\Asset::icon('x-lg').' '.SaleUi::p('preparationStatus')->values[Sale::CANCELED].'</a>';
			} else if($eSale['closed']) {
				$h .= '<a class="dropdown-item disabled">'.\Asset::icon('lock-fill').' '.s("Caisse clôturée").'</a>';
			} else {
				$h .= '<a href="/selling/market:close?id='.$eSale['id'].'&device='.(int)$eSale->acceptMarketDeviceSession().'" class="dropdown-item">'.\Asset::icon('lock-fill').' '.s("Clôturer").'</a>';
			}
		$h .= '</div>';

		$h .= '<a href="'.SaleUi::urlMarketPage($eSale, 'articles').'" class="market-top-item hide-sm-down '.($this->selected === 'items' ? 'selected' : '').'">';
			$h .= '<h4>'.$pages['items'].'</h4>';
			$h .= '<div>'.$eSale['items'].'</div>';
		$h .= '</a>';

		$h .= '<a href="'.SaleUi::urlMarketPage($eSale, 'ventes').'" class="market-top-item hide-sm-down '.($this->selected === 'sales' ? 'selected' : '').'">';
			$h .= '<h4>'.$pages['sales'].'</h4>';
			// La caisse de l'appareil y ajoute ses ventes payées, d'où le compte du serveur gardé à part
			$h .= '<div id="market-top-sales-'.$eSale['id'].'" data-count="'.$eSale['marketSales'].'">'.$eSale['marketSales'].'</div>';
		$h .= '</a>';

		// Les postes de caisse ouverts sur le marché, le nombre que porte aussi la pastille du poste, là où la page Postes
		// s'ouvre (sellingMarketAddress()). L'appareil le relit après la prise ou le rendu de son poste (marketCancel)
		if($eSale['marketDevicesPage']) {
			$h .= '<a href="'.SaleUi::urlMarketPage($eSale, 'postes').'" class="market-top-item hide-sm-down '.($this->selected === 'devices' ? 'selected' : '').'">';
				$h .= '<h4>'.$pages['devices'].'</h4>';
				$h .= '<div id="market-top-devices-'.$eSale['id'].'">'.$eSale['marketDevicesOpen'].'</div>';
			$h .= '</a>';
		}

		// L'entrée ne s'affiche qu'à qui peut enregistrer les réglages
		if(new Configuration(['structure' => $eSale['structure']])->canUpdate()) {
			$h .= '<a href="'.SaleUi::urlMarketPage($eSale, 'configuration').'" class="market-top-item hide-sm-down '.($this->selected === 'settings' ? 'selected' : '').'">';
				$h .= '<h4>'.$pages['settings'].'</h4>';
				$h .= '<div>'.\Asset::icon('sliders').'</div>';
			$h .= '</a>';
		}

		// Un marché annulé ne se clôture pas (Sale::validateMarketSelling())
		if($eSale['preparationStatus'] === Sale::CANCELED) {

			$h .= '<span class="market-top-item market-top-item-close hide-sm-down">';
				$h .= '<h4>'.SaleUi::p('preparationStatus')->values[Sale::CANCELED].'</h4>';
				$h .= '<div>'.\Asset::icon('x-lg').'</div>';
			$h .= '</span>';

		} else if($eSale['closed']) {

			$h .= '<span class="market-top-item market-top-item-close hide-sm-down">';
				$h .= '<h4>'.s("Caisse clôturée").'</h4>';
				$h .= '<div>'.\Asset::icon('lock-fill').'</div>';
			$h .= '</span>';

		} else {

			$h .= '<a href="/selling/market:close?id='.$eSale['id'].'&device='.(int)$eSale->acceptMarketDeviceSession().'" class="market-top-item market-top-item-close hide-sm-down">';
				$h .= '<h4>'.s("Clôturer").'</h4>';
				$h .= '<div>'.\Asset::icon('lock-fill').'</div>';
			$h .= '</a>';

		}

		return $h;

	}

}
?>
