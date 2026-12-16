<?php
namespace selling;

class MarketUi {

	/**
	 * Les colonnes du rendu de monnaie : les billets de 5, 10, 20 et 50 € au-dessus du total, et le total porté aux
	 * 5, 10 et 20 € suivants (getSummary()).
	 */
	const MONEY_COLUMNS = 7;

	public function __construct() {

		\Asset::css('selling', 'market.css');
		\Asset::js('selling', 'market.js');
		\Asset::js('selling', 'marketFamily.js');
		\Asset::js('payment', 'payment.js');

	}

	/**
	 * L'affiche de la caisse sans réseau, sous les ventes de la liste des caisses, pour une structure qui n'en tient pas
	 * l'offre et qui a clôturé un marché (planche « caisse-onboarding », décidée le 2026-11-16). `$featureOffer` est l'offre
	 * que la page a lue (`StructureLib::getFeatureOffer()`), dont le pied de l'affiche est le seul geste.
	 */
	public function getOfflineOffer(\structure\Structure $eStructure, array $featureOffer): string {

		$offer = \structure\StructureUi::getObserverEntries(
			'getFeaturePosterOffers',
			$eStructure,
			\structure\Structure::FEATURE_MARKET_OFFLINE,
			$featureOffer,
			'',
			fn(string $offer) => s("La caisse sans réseau est incluse dans l'offre {offer}.", ['offer' => $offer])
		)[0];

		return \main\DesignUi::getStartPoster(
			title: s("Encaissez même quand le réseau coupe"),
			word: s("même quand le réseau coupe"),
			content: '<p>'.s("Avec l'offre Gestion ou Pilotage, les ventes continuent sur l'appareil quand le réseau coupe, et chaque marché clôturé passe dans vos cahiers de caisse.").'</p>',
			buttons: '',
			friend: 'abeille',
			companion: 'luciole-classique',
			tools: [
				['wifi-off', s("Caisse sans réseau"), s("Les ventes se créent et s'encaissent sur l'appareil quand le réseau coupe."), 'commercialisation'],
			],
			toolsLayout: 'cards',
			offer: $offer,
			offerLast: TRUE,
			offerFriendBesideName: TRUE,
			friendAbove: TRUE
		);

	}

	public function getNew(\structure\Structure $eStructure, \Collection $cSale, \Collection $cCustomer): string {

		if($cCustomer->notEmpty()) {

			// Une case par point de vente, de même largeur jusque sur la dernière rangée : celle d'un point de vente qui a
			// déjà vendu ouvre le choix entre une vente de zéro et la reprise d'une vente précédente
			$h = '<h3>'.s("Démarrer une vente").'</h3>';

			$tiles = '';

			foreach($cCustomer as $eCustomer) {

				$urlCreate = '/selling/sale:create?structure='.$eStructure['id'].'&customer='.$eCustomer['id'].'&market=1';
				if($eCustomer['cSale']->empty()) {
					$tiles .= \main\DesignUi::getTileLink('a', \Asset::icon('shop').encode($eCustomer->getName()), 'market-new-tile', ['href' => $urlCreate]);
					continue;
				}

				$label = \Asset::icon('shop').'<div>'.encode($eCustomer->getName()).'</div>';

				// La première vente lue avant la boucle des reprises, qui tient le curseur de la collection
				$last = s("Dernière vente le {value}", \util\DateUi::numeric($eCustomer['cSale']->first()['deliveredAt'], \util\DateUi::DAY_MONTH));

				$tiles .= \main\DesignUi::getTileLink('a', $label.'<span>'.$last.'</span>', 'market-new-tile', ['data-dropdown' => 'bottom-start']);

				$tiles .= '<div class="dropdown-list">';
					$tiles .= '<a href="'.$urlCreate.'" class="dropdown-item">'.s("Créer une vente de zéro").'</a> ';
					$tiles .= '<div class="dropdown-divider"></div>';
					$tiles .= '<div class="dropdown-subtitle">'.s("Créer à partir d'une vente précédente").'</div>';

					$position = 0;

					foreach($eCustomer['cSale'] as $eSale) {

						$tiles .= '<a href="/selling/sale:duplicate?id='.$eSale['id'].'" class="dropdown-item">'.s("Vente du {value}", \util\DateUi::numeric($eSale['deliveredAt'])).'</a>';

						if(++$position === 3) {
							break;
						}

					}

				$tiles .= '</div>';

			}

			$h .= \main\DesignUi::getTiles($tiles, ['touch', 'touch-equal', 'touch-large'], 'mb-2');

		} else {

			if($cSale->notEmpty()) {
				return '';
			}

			$h = new CustomerUi()->createCollective(new Customer([
				'structure' => $eStructure,
				'invoiceStreet1' => NULL,
				'invoiceCity' => NULL
			]))->body;

		}

		return $h;

	}

	/** La page de la caisse d'un membre que son rôle tient hors des ventes. */
	public function getRefused(\structure\Structure $eStructure): string {

		$h = '<div class="util-block-info">';
			$h .= \Asset::icon('lock-fill', ['class' => 'util-block-icon']);
			$h .= '<h3>'.s("Votre rôle ne donne pas accès aux ventes de {value}", encode($eStructure['name'])).'</h3>';
			$h .= '<p>'.s("Un administrateur de la structure peut changer votre rôle dans l'équipe.").'</p>';
		$h .= '</div>';

		return $h;

	}

	public function getStats(Sale $eSaleCurrent, array $cSaleLast): string {

		[$cSaleAfter, $cSaleBefore] = $cSaleLast;

		if(
			$cSaleAfter->empty() and
			$cSaleBefore->empty() and
			$eSaleCurrent['priceIncludingVat'] === NULL
		) {
			return '';
		}

		$h = '<h2>'.s("Chiffre d'affaires").'</h2>';

		$h .= '<ul class="util-summarize util-summarize-overflow">';

		foreach($cSaleAfter as $eSale) {
			$h .= $this->getStatsSale($eSale, FALSE);
		}

		if($eSaleCurrent['priceIncludingVat'] !== NULL) {
			$h .= $this->getStatsSale($eSaleCurrent, TRUE);
		}

		foreach($cSaleBefore as $eSale) {
			$h .= $this->getStatsSale($eSale, FALSE);
		}

		$h .= '</ul>';

		$h .= '<br/>';

		return $h;

	}

	protected function getStatsSale(Sale $eSale, bool $selected): string {

		if($eSale->getTaxes()) {
			$taxes = '<small class="color-muted"> '.$eSale->getTaxes().'</small>';
		} else {
			$taxes = '';
		}

		$h = '<li '.($selected ? 'class="selected"' : '').'>';
			$h .= '<a href="'.\selling\SaleUi::urlMarketPage($eSale, 'ventes').'">';
				$h .= '<h5>'.\util\DateUi::numeric($eSale['deliveredAt']).'</h5>';
				$h .= '<div>'.\util\TextUi::money($eSale['priceIncludingVat']).$taxes.'</div>';
				$h .= '<div class="util-summarize-muted">'.p("{value} vente", "{value} ventes", $eSale['marketSales']).'</div>';
			$h .= '</a>';
		$h .= '</li>';

		return $h;

	}

	public function getHours(array $hours): string {

		if($hours === []) {
			return '';
		}

		$h = '<h3>'.s("Répartition des ventes").'</h3>';

		\Asset::lib('main', 'chart-4.5.1.umd.min.js');
		\Asset::js('main', 'chart.js');

		$turnovers = array_column($hours, 'turnover');
		$sales = array_column($hours, 'sales');

		$labels = [];
		foreach($hours as $hour) {
			$labels[] = $hour['hour'].':00';
		}

		$h .= '<div class="market-hours">';
			$h .= '<div style="width: '.(100 + count($labels) * 50).'px; height: 250px">';
				$h .= '<canvas '.attr('onrender', 'UtilChart.createBarLine(this, "'.s("Ventes").'", '.json_encode($turnovers).', "'.s("Clients").'", '.json_encode($sales).', '.json_encode($labels).')').'</canvas>';
			$h .= '</div>';
		$h .= '</div>';

		$h .= '<br/>';

		return $h;

	}

	public function getBestProducts(\structure\Structure $eStructure, \Collection $cSale, \Collection $cItemProduct, \Collection $cItemStats): string {

		if($cItemProduct->empty()) {
			return '';
		}

		$sales = $cSale->count();

		$h = \main\DesignUi::getTitle(
			'h3',
			s("Meilleures ventes"),
			'<div>'.($cItemProduct->contains(fn($eItemProduct) => $eItemProduct['containsComposition'] or $eItemProduct['containsIngredient']) ? SaleUi::getCompositionSwitch($eStructure, 'btn-outline-primary').' ' : '').'</div>'
		);

		$h .= '<div class="analyze-chart-table">';
			$h .= new AnalyzeUi()->getBestProductsPie($cItemProduct);
			$h .= new AnalyzeUi()->getBestProductsTable(
				$cItemProduct,
				zoom: FALSE, expand: FALSE, hide: ['average'], exact: TRUE,
				moreTh: '<th class="text-end">'.s("Fréquence<br/>de vente").'</th><th class="text-end">'.s("Dernière<br/>vente").'</th>',
				moreTd: function(Item $eItemProduct) use($cItemStats, $sales) {

					if($cItemStats->offsetExists($eItemProduct['product']['id']) === FALSE) {
						return str_repeat('<td class="text-end">'.\util\TextUi::none().'</td>', 2);
					} else {

						$eItemStats = $cItemStats[$eItemProduct['product']['id']];

						$h = '<td class="text-end">'.\util\TextUi::pc($eItemStats['sales'] / $sales * 100).'</td>';
						$h .= '<td class="text-end">'.substr($eItemStats['last'], 11, 5).'</td>';

						return $h;

					}


				}
			);
		$h .= '</div>';
		$h .= '<br/>';

		return $h;

	}

	/**
	 * La colonne des ventes du marché : en cours, payées, annulées. Sous drapeau, les trois listes sont toujours
	 * rendues, vides comprises, avec leur compteur : la caisse de l'appareil y ajoute ses propres ventes, que le
	 * serveur ne connait pas encore, et le compteur rendu reste celui des ventes du serveur (`data-count`).
	 */
	public function getSales(Sale $eSaleMarket, \Collection $ccSale, Sale $eSaleSelected, array $salesFound, bool $menu, \user\User $eUser): string {

		$device = $eSaleMarket->acceptMarketDeviceSession();

		// Ce que la caisse compare à chaque partage pour relire la liste (MarketLib::getSalesSignature())
		$h = '<div id="market-sales-'.$eSaleMarket['id'].'" class="market-sales-container" data-keep-scroll-top '.attr('data-market-device-sales', $device ? $eSaleMarket['salesSignature'] : NULL).'>';

			if($ccSale->empty() and $device === FALSE) {

				if($eSaleMarket->isMarketSelling()) {

					$h .= '<div class="market-sales-list">';
						$h .= '<a data-ajax="/selling/market:doCreateSale" post-menu="'.$menu.'" post-id="'.$eSaleMarket['id'].'" class="market-sales-item market-sales-item-new">';
							$h .= \Asset::icon('plus-circle');
							$h .= '<div>'.s("Créer une première vente").'</div>';
						$h .= '</a>';
					$h .= '</div>';

				}

			} else {

				$cSaleDraft = $ccSale->empty() ? new \Collection() : $ccSale[Sale::DRAFT];
				$cSaleDelivered = $ccSale->empty() ? new \Collection() : $ccSale[Sale::DELIVERED];
				$cSaleCanceled = $ccSale->empty() ? new \Collection() : $ccSale[Sale::CANCELED];

				if($eSaleMarket->isMarketSelling()) {

					$h .= '<h3>'.s("Ventes en cours").' '.$this->getSalesCounter($cSaleDraft, $device ? 'draft' : NULL).'</h3>';
					$h .= '<div class="market-sales-list"'.($device ? ' data-market-device-list="draft"' : '').'>';
						$h .= $device ? $this->getListDraft($eSaleMarket, $eSaleSelected) : $this->getList($eSaleMarket, $cSaleDraft, $eSaleSelected);
						// Sous drapeau, une vente ne se crée qu'une fois la caisse chargée sur l'appareil. Dans tout autre état, la
						// ligne grisée tient sa place, dès le premier rendu et avant que l'appareil ne connaisse le sien : la liste
						// ne descend jamais quand « Nouvelle vente » s'active (R15c)
						$h .= '<a data-ajax="/selling/market:doCreateSale" post-menu="'.$menu.'" post-id="'.$eSaleMarket['id'].'" class="market-sales-item market-sales-item-new'.($device ? ' hide" '.MarketDeviceUi::getShown('open') : '"').'>';
							$h .= '<div class="market-sales-svg">'.\Asset::icon('plus-circle').'</div>';
							$h .= '<div>';
								$h .= s("Nouvelle vente");
							$h .= '</div>';
						$h .= '</a>';
						if($device) {
							$h .= '<a class="market-sales-item market-sales-item-new market-sales-item-off" '.MarketDeviceUi::getShown('load pending ended unsupported').'>';
								$h .= '<div class="market-sales-svg">'.\Asset::icon('plus-circle').'</div>';
								$h .= '<div>'.s("Nouvelle vente").'</div>';
							$h .= '</a>';
							$h .= '<p class="market-sales-new-intro hide" '.MarketDeviceUi::getShown('load ended').'><span>'.s("Ouvrez d'abord un poste de caisse pour saisir des ventes.").'</span></p>';
							$h .= '<div class="market-sales-new-intro market-sales-new-load hide" '.MarketDeviceUi::getShown('load').'><div><a href="'.MarketDeviceUi::urlLoad($eSaleMarket).'" class="btn btn-sm btn-secondary">'.\Asset::icon('cash-register').' '.s("Ouvrir un poste de caisse").'</a></div></div>';
							$h .= '<a href="'.SaleUi::urlMarketDevice($eSaleMarket).'" data-ajax-navigation="never" class="market-sales-new-intro hide" '.MarketDeviceUi::getShown('away').'><span>'.\Asset::icon('cash-register').' '.s("Ouvrir un poste de caisse").'</span></a>';
						}
					$h .= '</div>';

				} else if($device and $eSaleMarket->isMarketClosed()) {

					// Une vente restée ouverte sur le poste après la clôture ne se termine qu'en la vidant puis en la
					// supprimant : la liste reste là pour l'atteindre, et l'appareil la montre tant qu'il en garde une
					$h .= '<div class="hide" data-market-device-drafts>';
						$h .= '<h3>'.s("Ventes en cours").' '.$this->getSalesCounter($cSaleDraft, 'draft').'</h3>';
						$h .= '<div class="market-sales-list" data-market-device-list="draft">';
							$h .= $this->getListDraft($eSaleMarket, $eSaleSelected);
						$h .= '</div>';
					$h .= '</div>';

				}

				// Les ventes que l'appareil garde se clonent sur cette ligne, rendue avec la liste qui les reçoit
				if($device) {
					$h .= '<template data-market-device-template="list">'.$this->getListItemTemplate($eUser).'</template>';
				}

				$h .= '<h3>'.s("Ventes payées").' '.$this->getSalesCounter($cSaleDelivered, $device ? 'paid' : NULL).'</h3>';

				if($cSaleDelivered->notEmpty() or $device) {
					$h .= '<div class="market-sales-list"'.($device ? ' data-market-device-list="paid"' : '').'>';
						$h .= $this->getList($eSaleMarket, $cSaleDelivered, $eSaleSelected, $salesFound);
					$h .= '</div>';
				}

				if($cSaleCanceled->notEmpty() or $device) {
					$h .= '<h3>'.s("Ventes annulées").' '.$this->getSalesCounter($cSaleCanceled, $device ? 'canceled' : NULL).'</h3>';
					$h .= '<div class="market-sales-list"'.($device ? ' data-market-device-list="canceled"' : '').'>';
						$h .= $this->getList($eSaleMarket, $cSaleCanceled, $eSaleSelected);
					$h .= '</div>';
				}

			}

		$h .= '</div>';

		return $h;

	}

	protected function getSalesCounter(\Collection $cSale, ?string $list): string {

		if($list === NULL) {
			return \main\DesignUi::getCounter($cSale->count());
		}

		return \main\DesignUi::getCounter($cSale->count(), attributes: ['data-market-device-count' => $list, 'data-count' => $cSale->count()]);

	}

	/**
	 * Le nombre de ventes en cours et payées, sur le bouton « Liste des ventes » : la caisse de l'appareil y ajoute les
	 * siennes, d'où le compte du serveur gardé à part (`data-count`).
	 */
	public function getSalesCount(Sale $eSaleMarket, int $nSale): string {
		return \main\DesignUi::getCounter($nSale, class: 'bg-white color-secondary', attributes: ['id' => 'market-sales-count-'.$eSaleMarket['id'], 'data-count' => $nSale]);
	}

	public function getList(Sale $eSaleParent, \Collection $cSale, Sale $eSaleSelected = new Sale(), array $salesFound = []): string {

		$h = '';

		foreach($cSale as $eSale) {
			$h .= $this->getListItem($eSaleParent, $eSale, $eSaleSelected, in_array($eSale['id'], $salesFound, TRUE));
		}

		return $h;

	}

	/**
	 * Les ventes en cours du marché et celles que les postes de caisse partagent (lot R17), mêlées par la page à l'heure
	 * qui les nomme (MarketDeviceDraftLib::getListed()).
	 */
	protected function getListDraft(Sale $eSaleMarket, Sale $eSaleSelected): string {

		$h = '';

		foreach($eSaleMarket['listed'] as $e) {

			$h .= ($e instanceof Sale) ?
				$this->getListItem($eSaleMarket, $e, $eSaleSelected, FALSE) :
				new MarketDeviceDraftUi()->getListItem($eSaleMarket, $e, $e->is($eSaleMarket['eMarketDeviceDraftSelected']));

		}

		return $h;

	}

	protected function getListUrl(Sale $eSaleParent, Sale $eSale): string {
		return \selling\SaleUi::urlMarketPage($eSaleParent, 'vente/'.$eSale['id']).'?menu';
	}

	protected function getListLabel(Sale $eSale): string {

		if($eSale->isMarketDeviceCorrection()) {
			return s("Avoir de {time}", ['time' => \util\DateUi::numeric($eSale['createdAt'], \util\DateUi::TIME)]);
		} else if($eSale['customer']->empty()) {
			return s("Vente de {time}", ['time' => \util\DateUi::numeric($eSale['createdAt'], \util\DateUi::TIME)]);
		} else {
			return s("{user} à {time}", ['user' => encode($eSale['customer']->getName()), 'time' => \util\DateUi::numeric($eSale['createdAt'], \util\DateUi::TIME)]);
		}

	}

	protected function getListItem(Sale $eSaleParent, Sale $eSale, Sale $eSaleSelected, bool $isFound): string {

		// La caisse de l'appareil range ses propres lignes parmi celles-ci, à l'heure qui les nomme (data-market-device-at).
		// Une vente payée ou annulée s'ouvre à côté de son écran, qui en lit la page seule (data-market-device-received) ;
		// une vente en cours du serveur garde sa page, dont les gestes réécrivent toute la colonne de droite (doUpdateSale)
		$received = in_array($eSale['preparationStatus'], [Sale::DELIVERED, Sale::CANCELED], TRUE) ? ' '.attr('data-market-device-received', '/selling/market:sale?id='.$eSaleParent['id'].'&subId='.$eSale['id']) : '';

		$h = '<a href="'.$this->getListUrl($eSaleParent, $eSale).'" id="market-sale-'.$eSale['id'].'" class="market-sales-item market-sales-item-'.$eSale['preparationStatus'].($eSale['marketCorrectPair'] ? ' market-sales-item-correct-pair' : '').' '.($eSaleSelected->is($eSale) ? 'selected' : '').'" data-market-device-at="'.$eSale['createdAt'].'"'.$received.'>';

			$h .= $this->getListOwner($eSale['createdBy']);
			$h .= '<div>';
				$h .= '<div class="market-sales-customer">'.$this->getListLabel($eSale).'</div>';

				$h .= $this->getListPrice($eSale, $isFound);

			$h .= '</div>';

		$h .= '</a>';

		return $h;

	}

	protected function getListOwner(\user\User $eUser): string {

		$h = '<div class="market-sales-owner">';
			$h .= \user\UserUi::getVignette($eUser, '2.5rem');
		$h .= '</div>';

		return $h;

	}

	/**
	 * La ligne d'une vente de l'appareil, que la caisse clone pour chaque vente qu'elle garde : sans adresse ni id,
	 * elle ne mène nulle part tant que la caisse ne l'a pas prise en main. La caisse écrit l'heure, et le client quand
	 * la vente en a un, dans le libellé de `getListLabel()`, le montant par `textContent`, et montre le signe de la
	 * vente qui attend son envoi, qu'on a refusée ou mise de côté.
	 */
	public function getListItemTemplate(\user\User $eUser): string {

		$h = '<a class="market-sales-item" data-market-device-action="open">';

			$h .= $this->getListOwner($eUser);
			$h .= '<div>';
				$h .= '<div class="market-sales-customer" data-market-device-text="label" '.attr('data-market-device-label-correction', s("Avoir de {time}", ['time' => '{time}'])).' '.attr('data-market-device-label', s("Vente de {time}", ['time' => '{time}'])).' '.attr('data-market-device-label-customer', s("{user} à {time}", ['user' => '{user}', 'time' => '{time}'])).'></div>';
				$h .= '<div class="market-sales-sign">';
					$h .= '<small data-market-device-text="price"></small>';
					$h .= '<span class="color-todo hide" data-market-device-sign="queued">'.\Asset::icon('cloud-arrow-up').' <small>'.s("à envoyer").'</small></span>';
					$h .= '<span class="color-danger hide" data-market-device-sign="refused">'.\Asset::icon('x-circle-fill').'</span>';
					$h .= '<span class="color-danger hide" data-market-device-sign="setAside">'.\Asset::icon('exclamation-triangle-fill').'</span>';
					$h .= '<span class="color-todo hide" data-market-device-sign="charging">'.\Asset::icon('hourglass-split').'</span>';
				$h .= '</div>';
			$h .= '</div>';

		$h .= '</a>';

		return $h;

	}

	public function getListPrice(Sale $eSale, bool $isFound): string {

		$price = '<small id="market-sale-'.$eSale['id'].'-price">'.\util\TextUi::money($eSale['priceIncludingVat'] ?? 0).'</small>';

		if($isFound) {
			return '<div class="market-sales-sign">'.$price.\payment\TerminalUi::getFound().'</div>';
		} else {
			return $price;
		}

	}

	public function displayItems(Sale $eSale, \Collection $cItemMarket): string {

		$form = new \util\FormUi();

		$h = $form->openAjax('/selling/market:doUpdatePrices', ['id' => 'market-item-form']);

			$h .= $form->hidden('id', $eSale['id']);
			// L'adresse d'où part le formulaire, où l'action ramène (sellingMarketOpened())
			$h .= $form->hidden('device', $eSale->acceptMarketDeviceSession());

			$h .= \main\DesignUi::getTitle(
				'h2',
				s("Articles proposés à la vente"),
				$eSale->acceptCreateItems() ? '<div><a href="/selling/item:select?sale='.$eSale['id'].'" class="btn btn-outline-primary">'.\Asset::icon('plus-circle').' '.s("Ajouter un article").'</a></div>' : ''
			);

			if($cItemMarket->empty()) {

				$h .= '<div class="util-empty">';
					$h .= s("Vous ne proposez pas encore d'article à la vente.");
				$h .= '</div>';

			} else {

				$h .= '<div id="market-item-list">';
					$h .= $this->getByGroup($eSale, $cItemMarket, fn($cItem) => $this->getItemsMarket($eSale, $cItem, $form));
				$h .= '</div>';

				$h .= $this->getItemBanner($form);

			}

		$h .= '</form>';

		return $h;

	}

	public function getItemsMarket(Sale $eSaleMarket, \Collection $cItemMarket, \util\FormUi $form): string {

		$h = '<div class="market-item-wrapper">';

		foreach($cItemMarket as $eItemMarket) {
			$h .= $this->getItemMarket($eSaleMarket, $eItemMarket, $form);
		}

		$h .= '</div>';

		return $h;

	}

	public function getItemMarket(Sale $eSaleMarket, Item $eItemMarket, \util\FormUi $form): string {

		$h = '<div class="market-item">';

			$h .= $this->getItemProduct($eItemMarket);

			$h .= '<div class="market-item-text">';

				if($eSaleMarket->isMarketSelling()) {
					$h .= '<div style="margin-bottom: 0.25rem">'.s("Prix unitaire").'</div>';
					$h .= '<div style="margin-bottom: 0.5rem">';
					$h .= $form->inputGroup(
						$form->number('unitPrice['.$eItemMarket['id'].']', attributes: ['placeholder' => $eItemMarket['unitPrice'], 'step' => 0.0001, 'class' => 'text-end']).
						$form->unit('€ '.\product\UnitUi::getBy($eItemMarket['unit'], short: TRUE)),
						['data-wrapper' => 'unitPrice['.$eItemMarket['id'].']']
					);
					$h .= '</div>';
				}

				$h .= '<div class="market-item-fields">';
					if($eSaleMarket->isMarketSelling() === FALSE) {
						$h .= '<div>'.s("Prix unitaire").'</div>';
						$h .= '<div>';
							$h .= \util\TextUi::money($eItemMarket['unitPrice']);
						$h .= '</div>';
					}
					$h .= '<div>'.s("Vendu").'</div>';
					$h .= '<div>';
						$h .= \product\UnitUi::getValue($eItemMarket['number'], $eItemMarket['unit'], short: TRUE);
					$h .= '</div>';
					$h .= '<div>'.s("Montant").'</div>';
					$h .= '<div>';
						$h .= \util\TextUi::money($eItemMarket['price']);
					$h .= '</div>';
				$h .= '</div>';

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	public function getItemBanner(\util\FormUi $form): string {

		$h = '<div class="market-banner hide" id="market-item-banner" onrender="Market.itemListUpdate()">';
			$h .= '<div>';
				$h .= '<div class="market-banner-icon">'.\Asset::icon('pencil').'</div>';
				$h .= '<span id="market-item-banner-one">'.s("1 prix modifié").'</span>';
				$h .= '<span id="market-item-banner-more">'.s("{value} prix modifiés", '<span id="market-item-banner-items"></span>').'</span>';
			$h .= '</div>';
			$h .= '<div style="display: flex;">';
				$h .= $form->submit(s("Enregistrer"), ['class' => 'btn btn-transparent']);
				$h .= '&nbsp;';
				$h .= '<a onclick="Market.itemEmpty()" class="btn btn-danger">';
					$h .= s("Annuler");
				$h .= '</a>';
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * La vente de caisse, en ligne ou en gabarit pour la vente en cours de l'appareil (`Sale::isMarketDeviceTemplate()`).
	 * Chaque bloc est rendu par une seule méthode, qui sait les deux formes. En gabarit, SellingMarketDeviceSale clone la
	 * vente et la remplit depuis la vente gardée sur l'appareil, en cours ou déjà scellée : chaque élément qu'elle peut
	 * montrer est rendu une fois, caché, et la caisse montre ceux de son état (`data-market-device-show`). Aucun lien ne
	 * vise le serveur, chaque geste porte `data-market-device-action`, et un geste que la caisse n'intercepterait pas ne
	 * ferait rien du tout. L'annulation, l'avoir et la duplication restent à l'écran en ligne.
	 *
	 * Une vente payée ou annulée d'une structure en bêta de la caisse prend la carte de la vente en cours, puis la table
	 * de ses seuls articles (planche caisse/vente-fermee, F2 et G2) : elle se relit, elle ne se saisit plus.
	 */
	public function displaySale(Sale $eSale, \Collection $cItemSale, Sale $eSaleMarket, \Collection $cItemMarket, \Collection $cMethod, array $salesFound = []): string {

		$eSaleMarket->expects(['preparationStatus', 'closed']);

		$closed = $this->isCheckoutClosed($eSale, $eSaleMarket);

		if($eSale->isMarketDeviceTemplate() or $closed) {
			$h = $this->getSaleCheckout($eSale, $cItemSale, $eSaleMarket, $cMethod, $salesFound);
		} else {

			$h = '<div class="market-customer">';
				$buttons = $this->getSaleButtons($eSale, $cItemSale, $eSaleMarket);

				$h .= \main\DesignUi::getTitle(NULL, $this->getSaleTitle($eSale, checkout: FALSE), count($buttons) > 0 ? '<div>'.implode(' ', $buttons).'</div>' : '');

				$h .= '<div class="util-block">';
					$h .= '<dl class="market-customer-details util-presentation util-presentation-2">';
						$h .= '<dt>'.s("Client").'</dt>';
						$h .= '<dd>';
							$h .= $this->getSaleCustomer($eSale);
							$h .= $this->getSaleWalletBalance($eSale);
						$h .= '</dd>';
						$h .= '<dt>';
							$h .= '<span class="hide-xs-down">'.s("Mode de règlement").'</span>';
							$h .= '<span class="hide-sm-up">'.s("Paiement").'</span>';
						$h .= '</dt>';
						$h .= '<dd>';
							$h .= '<div class="payment-methods">';
								$h .= $this->getSalePayments($eSale, $eSaleMarket, $cMethod, $salesFound);
							$h .= '</div>';
						$h .= '</dd>';
						$h .= $this->getSaleDiscount($eSale);
					$h .= '</dl>';
				$h .= '</div>';

				$h .= $this->getSaleWalletLow($eSale);

			$h .= '</div>';

		}

		if($eSale->isMarketDeviceTemplate()) {

			$h .= '<div class="util-block-danger hide" data-market-device-show="refused">';
				$h .= '<h4>'.s("Cette vente n'a pas été enregistrée dans le marché").'</h4>';
				$h .= '<p class="hide" data-market-device-show="refused-open">'.s("Elle reste sur cet appareil, hors des totaux du marché.").'</p>';
				$h .= '<p class="hide" data-market-device-show="refused-kept">'.s("Elle ne peut pas être mise de côté et reste sur cet appareil, hors des totaux du marché. Pour qu'elle compte, refaites-la dans une nouvelle vente, sans faire payer le client une seconde fois.").'</p>';
				$h .= '<p class="hide" data-market-device-show="refused-kept-card">'.s("La carte a bien été encaissée au TPE, ne faites pas payer le client une seconde fois. Un administrateur enregistrera la vente depuis la page Postes de caisse.").'</p>';
				$h .= '<a class="btn btn-outline-primary hide" data-market-device-show="refused-open" data-market-device-action="setAsideRefused" '.attr('data-market-device-confirm', s("Mettre de côté la vente de {time} ({amount}) ? Elle ne compte pas dans le marché tant qu'un administrateur ne l'y ajoute pas depuis la page Postes de caisse.", ['time' => '{time}', 'amount' => '{amount}'])).'>'.s("Mettre de côté").'</a>';
			$h .= '</div>';

			$h .= '<div class="util-block-danger hide" data-market-device-show="set-aside">';
				$h .= '<h4>'.s("Cette vente n'est pas entrée dans le marché").'</h4>';
				// Un marché clôturé ne reçoit plus aucune vente mise de côté, quel que soit le motif
				$h .= '<p>'.($eSaleMarket['closed'] ?
					s("Le marché a été clôturé avant qu'elle y entre. Elle attend dans la page Postes de caisse, où un administrateur la laisse hors du marché.") :
					s("Un administrateur l'ajoute au marché ou la laisse hors du marché depuis la page Postes de caisse.")).'</p>';
			$h .= '</div>';

			$h .= '<div class="util-block-warning hide" data-market-device-show="lost">';
				$h .= '<h4>'.s("Le réseau n'a pas répondu").'</h4>';
				$h .= '<p>'.s("La vente est peut-être déjà enregistrée en paiement différé. La renvoyer ou l'encaisser autrement peut alors la mettre en double dans vos ventes.").'</p>';
				$h .= '<a class="btn btn-outline-primary" data-market-device-action="notPaid" '.attr('data-market-device-confirm', $this->getNotPaidConfirm()).'>'.s("Renvoyer").'</a> ';
				$h .= '<a class="btn btn-outline-primary" data-market-device-action="payOtherwise">'.s("Encaisser autrement").'</a>';
			$h .= '</div>';

			$h .= $this->getChargeBlocks();
			$h .= $this->getWalletBlocks();

			$h .= new MarketDeviceDraftUi()->getTransferWait();

		} else if(
			$eSale['closed'] and
			$eSaleMarket['closed'] === FALSE and
			// « Corriger la vente » et « Annuler la vente » du menu disent déjà ce qui reste possible
			$eSale['marketCorrect'] === NULL
		) {
			$h .= '<div class="util-block-info">';
				$h .= '<h3>'.s("Cette vente est clôturée").'</h3>';
				$h .= '<p>';
					$h .= s("Elle ne peut plus être modifiée ni supprimée.");
					if($eSale->acceptCreditNote()) {
						$h .= '<br/>'.s("Pour apporter une correction, ouvrez une nouvelle vente ou <link>créez un avoir de cette vente</link>.", ['link' => '<a href="/selling/sale:creditNote?id='.$eSale['id'].'">']);
					}
				$h .= '</p>';
			$h .= '</div>';
		}

		if($closed) {

			if($cItemSale->notEmpty()) {
				$h .= new ItemUi()->getItemsTable($eSale, $cItemSale, hide: ['actions']);
			}

			return $h;

		}

		if($eSale->isMarketDeviceTemplate() === FALSE) {
			$h .= $this->getSummary($eSale);
		}

		$h .= $this->getByGroup($eSaleMarket, $cItemMarket, fn($cItemMarketByCategory) => $this->displaySaleItems($eSale, $cItemSale, $cItemMarketByCategory), $eSale->isMarketDeviceTemplate());

		return $h;

	}

	/**
	 * La vente payée ou annulée d'une structure en bêta de la caisse, rouverte depuis la liste. La bêta se lit sur le
	 * marché : `acceptMarketDeviceSession()` ne répond que pour lui. « Revenir en cours » la rend à la grille.
	 */
	protected function isCheckoutClosed(Sale $eSale, Sale $eSaleMarket): bool {

		return (
			$eSale->isMarketDeviceTemplate() === FALSE and
			in_array($eSale['preparationStatus'], [Sale::DELIVERED, Sale::CANCELED], TRUE) and
			$eSaleMarket->acceptMarketDeviceSession()
		);

	}

	/**
	 * La tête de la vente de l'appareil : le titre et le menu de la vente sur une ligne, puis la carte de caisse à deux
	 * rangs (planche caisse/tete-vente, P3). Le premier rapproche ce qui est dû du bouton qui l'encaisse, « Encaisser »
	 * ou « Vente payée », toujours à la même place, et le second les règlements, sous un filet. Sous 576 px, le bouton
	 * descend au pied de la carte (market.css).
	 *
	 * La vente fermée en ligne (isCheckoutClosed()) garde la carte et y met le geste qui suit à la place du bouton qui
	 * encaisse : Ticket pour une vente payée, « Revenir en cours » pour une vente annulée (planche caisse/vente-fermee,
	 * F2). Une vente annulée n'a plus de règlement à montrer.
	 */
	protected function getSaleCheckout(Sale $eSale, \Collection $cItemSale, Sale $eSaleMarket, \Collection $cMethod, array $salesFound): string {

		$template = $eSale->isMarketDeviceTemplate();

		if($template) {
			$button = '<div class="market-checkout-button" data-market-device-buttons>'.$this->getSaleChargeButton($eSale, $cMethod).$this->getSalePaidButton($eSale).$this->getSaleTicketRow($eSale).'</div>';
			$tools = '<span class="hide" data-market-device-show="payment-add payment-none">'.$this->getSalePaymentNone($eSale, $cMethod, \Asset::icon('plus-circle').' '.s("Mode de règlement"), 'dropdown-toggle btn btn-primary-light').'</span>';
			$tools .= '<a onclick="Market.toggleMoney(\'device\')" class="btn btn-primary-light hide" data-market-device-show="money">'.\Asset::icon('cash-coin').' '.s("Rendu de monnaie").'</a>';
			$tools .= '<a class="btn btn-primary-light hide" data-market-device-show="round" data-market-device-action="round" data-market-device-text="round" '.attr('data-market-device-label', s("Arrondir à {value}", '{value}')).'></a>';
		} else {
			$button = '<div class="market-checkout-button">'.$this->getSaleClosedNext($eSale, $eSaleMarket).'</div>';
			$tools = $this->hasMoney($eSale) ? '<a '.attr('onclick', 'Market.toggleMoney('.$eSale['id'].')').' class="btn btn-primary-light">'.\Asset::icon('cash-coin').' '.s("Rendu de monnaie").'</a>' : '';
		}

		$buttons = $this->getSaleButtons($eSale, $cItemSale, $eSaleMarket, checkout: TRUE);

		$h = '<div class="market-customer"'.($template ? '' : ' id="market-sale-checkout"').'>';

			$h .= \main\DesignUi::getTitle(
				NULL,
				'<div class="market-checkout-title-main">'.$this->getSaleTitle($eSale, checkout: TRUE).'</div>',
				$buttons !== [] ? '<div>'.implode(' ', $buttons).'</div>' : '',
				'market-checkout-title',
				nowrap: TRUE
			);

			if($template) {
				$h .= \main\DesignUi::getCallout('info', '', 'hide', ['data-market-device-show' => 'corrected-draft', 'data-market-device-text' => 'corrected-draft', 'data-market-device-label' => s("Cette vente corrige la vente de {time}.", ['time' => '{time}'])]);
			}

			$h .= '<div class="util-block market-checkout">';

				$h .= '<div class="market-checkout-head">';
					$h .= $this->getSaleCheckoutTotal($eSale);
					$h .= $button;
				$h .= '</div>';

				if($template) {
					$h .= $this->getSalePaidReasons();
				}

				if($template or $eSale['preparationStatus'] !== Sale::CANCELED) {

					$h .= '<div class="market-checkout-payments">';
						$h .= '<div class="market-customer-details">';
							$h .= '<div class="payment-methods">';
								$h .= $this->getSalePayments($eSale, $eSaleMarket, $cMethod, $salesFound);
							$h .= '</div>';
						$h .= '</div>';
						$h .= '<div class="market-checkout-tools">'.$tools.'</div>';
					$h .= '</div>';

				}

			$h .= '</div>';

			if($template or $tools !== '') {
				$h .= $this->getSummaryMoney($eSale);
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le geste qui suit une vente fermée, à la place du bouton qui l'a encaissée : son ticket, ou « Revenir en cours »
	 * pour une vente annulée. Comme hors bêta, aucun après la fermeture du marché.
	 */
	protected function getSaleClosedNext(Sale $eSale, Sale $eSaleMarket): string {

		if($eSaleMarket->isMarketSelling() === FALSE) {
			return '';
		}

		return match($eSale['preparationStatus']) {
			Sale::DELIVERED => ($eSale->acceptSendTicket() and $eSale['marketCreditNote'] === FALSE) ? $this->getSaleTicket($eSale) : '',
			Sale::CANCELED => $this->getSaleDraftBack($eSale, 'btn btn-lg btn-outline-primary')
		};

	}

	/**
	 * Le montant de la vente de l'appareil, et dessous le nombre d'articles et le client, puis sa remise. La caisse écrit
	 * les valeurs de son calcul et ne montre que ce que la vente porte. Le montant de la caisse est toujours celui que le
	 * client paie, taxes comprises : il ne le dit pas.
	 */
	protected function getSaleCheckoutTotal(Sale $eSale): string {

		if($eSale->isMarketDeviceTemplate() === FALSE) {
			return $this->getSaleCheckoutTotalClosed($eSale);
		}

		$discount = '<span class="hide" data-market-device-show="discount-percent" data-market-device-text="discount-percent" '.attr('data-market-device-label', s("{value} %", '{value}')).'></span>';
		$discount .= '<span class="hide" data-market-device-show="discount-both"> + </span>';
		$discount .= '<span class="hide" data-market-device-show="discount-value" data-market-device-text="discount-value"></span>';

		$h = '<div class="market-checkout-total">';
			$h .= '<div class="util-figure-value"><div class="market-checkout-figure"><span data-market-device-text="total"></span>'.$this->getSaleState($eSale).'</div></div>';
			$h .= '<div class="util-annotation">';
				$h .= '<span data-market-device-text="items" '.attr('data-market-device-label', s("{value} article", '{value}')).' '.attr('data-market-device-label-plural', s("{value} articles", '{value}')).'></span>';
				$h .= '<span class="hide" data-market-device-show="draft locked sealed sending frozen"> · '.$this->getSaleCustomer($eSale).'</span>';
			$h .= '</div>';
			$h .= '<div class="util-annotation hide" data-market-device-show="discount">'.s("Remise de {discount} sur {price}", ['discount' => $discount, 'price' => '<span data-market-device-text="discount-base"></span>']).'</div>';
			// Le solde lu en ligne au choix du client, que la caisse écrit par `textContent` (planche caisse-cagnotte-solde-client, B)
			$h .= '<div class="util-annotation hide" data-market-device-show="wallet-balance" data-market-device-text="wallet-balance" '.attr('data-market-device-label', s("Cagnotte à {value}", '{value}')).' '.attr('data-market-device-negative', s("Cagnotte débitrice de {value}", '{value}')).'></div>';
		$h .= '</div>';

		return $h;

	}

	/** Le montant de la vente fermée en ligne, dans la forme de celui de l'appareil : ses valeurs sont celles du serveur. */
	protected function getSaleCheckoutTotalClosed(Sale $eSale): string {

		$discounts = [];

		if($eSale['discountPercent'] > 0) {
			$discounts[] = \util\TextUi::pc($eSale['discountPercent']);
		}

		if($eSale['discountValue'] > 0) {
			$discounts[] = \util\TextUi::money($eSale['discountValue']);
		}

		$h = '<div class="market-checkout-total">';
			$h .= '<div class="util-figure-value"><div class="market-checkout-figure"><span>'.\util\TextUi::money($eSale['priceIncludingVat'] ?? 0).'</span>'.$this->getSaleState($eSale).'</div></div>';
			$h .= '<div class="util-annotation">'.p("{value} article", "{value} articles", $eSale['items']).' · '.$this->getSaleCustomer($eSale).'</div>';
			if($discounts !== []) {
				$h .= '<div class="util-annotation">'.s("Remise de {discount} sur {price}", ['discount' => implode(' + ', $discounts), 'price' => \util\TextUi::money($eSale['discountBase'])]).'</div>';
			}
		$h .= '</div>';

		return $h;

	}

	/**
	 * La marque de l'état d'une vente fermée, contre son montant (planche caisse/vente-fermee, F2). Une vente mise de côté
	 * sur l'appareil reste payée, sa marque « Mise de côté » vivant dans le titre.
	 */
	protected function getSaleState(Sale $eSale): string {

		$paid = '<span class="badge badge-success">'.\Asset::icon('check-lg').' '.s("Payée").'</span>';
		$canceled = '<span class="badge badge-canceled">'.\Asset::icon('x-lg').' '.s("Annulée").'</span>';

		$corrected = ' <span class="badge badge-neutral">'.s("Vente annulée").'</span>';

		if($eSale->isMarketDeviceTemplate()) {
			return '<span class="hide" data-market-device-show="delivered set-aside">'.$paid.'</span><span class="hide" data-market-device-show="canceled">'.$canceled.'</span><span class="hide" data-market-device-show="corrected">'.$corrected.'</span>';
		}

		// L'avoir que le poste a scellé pour une vente qu'il peut encore annuler l'annule pour l'appareil avant de partir :
		// la marque attend, cachée, qu'il la montre (SellingMarketDeviceSale.drawCorrectedSale())
		$waiting = ($eSale['marketCorrect'] === NULL) ? '' : '<span class="hide" data-market-device-corrected-waiting="1">'.$corrected.'</span>';

		return match($eSale['preparationStatus']) {
			Sale::DELIVERED => $paid.($eSale['marketCorrected'] ? $corrected : $waiting),
			Sale::CANCELED => $canceled
		};

	}

	/**
	 * Les blocs de la carte envoyée au TPE depuis l'appareil, sous la tête de la vente : un seul se montre, celui de
	 * l'état de la carte (`SellingMarketDeviceCharge.getShown()`). Les montants et les heures s'écrivent à la place de
	 * `{amount}` et `{time}`.
	 */
	protected function getChargeBlocks(): string {

		// La teinte suit ce que l'état dit au vendeur : à faire quand un geste suffit, un risque quand le client peut
		// payer deux fois, une faute quand la carte est refusée ou déjà comptée par une autre vente.
		$block = function(string $tone, string $show, string $title, string $text, array $buttons): string {

			$h = '<div class="util-block-'.$tone.' hide" data-market-device-show="'.$show.'">';
				$h .= '<h4>'.$title.'</h4>';
				$h .= '<p data-market-device-charge-text>'.$text.'</p>';
				$h .= implode(' ', $buttons);
			$h .= '</div>';

			return $h;

		};

		$retry = '<a class="btn btn-outline-primary" data-market-device-action="chargeRetry">'.s("Réessayer").'</a>';
		$otherwise = '<a class="btn btn-outline-primary" data-market-device-action="chargeOtherwise">'.s("Autre moyen").'</a>';

		$h = $block('todo', 'charge-unreached', s("Le TPE n'a pas pu être joint"), s("Le TPE est hors ligne. Allumez-le ou vérifiez sa connexion, puis renvoyez le montant."), [$retry, $otherwise]);

		// Le TPE affiche peut-être le montant : choisir un autre moyen sans l'annuler sur le TPE ferait payer deux fois
		$h .= $block('warning', 'charge-silent', s("Le TPE n'a pas répondu à l'envoi"), s("Le montant est peut-être déjà affiché sur le TPE. Regardez son écran avant de réessayer."), [
			$retry,
			'<a class="btn btn-outline-primary" data-market-device-action="chargeOtherwise" '.attr('data-market-device-confirm', s("Si le TPE affiche {amount}, annulez-le sur le TPE avant de choisir un autre moyen.", ['amount' => '{amount}'])).'>'.s("Autre moyen").'</a>'
		]);

		// Ni « Réessayer » ni « Autre moyen » : la carte a pu passer, et seul l'écran du TPE le dit au vendeur
		$terminal = [
			'<a class="btn btn-outline-primary" data-market-device-action="chargeAccepted">'.s("Le TPE a accepté").'</a>',
			'<a class="btn btn-outline-primary" data-market-device-action="chargeRefused">'.s("Le TPE a refusé").'</a>'
		];

		$h .= $block('warning', 'charge-lost', s("Le résultat du TPE n'arrive pas"), s("Une fois le paiement terminé sur le TPE, indiquez ce qu'il affiche."), $terminal);
		$h .= $block('warning', 'charge-terminal-silent', s("{provider} ne répond pas", ['provider' => \payment\TerminalUi::getName()]), s("Regardez l'écran du TPE, puis indiquez ce qu'il affiche."), $terminal);

		$h .= $block('danger', 'charge-failed', s("La carte n'est pas passée"), s("Le TPE n'a rien encaissé. Renvoyez le montant ou choisissez un autre moyen."), [$retry, $otherwise]);

		$h .= $block('todo', 'charge-found', s("Une carte est passée sur le TPE"), s("Une carte de {amount} est passée sur le TPE à {time}. Est-ce celle de cette vente ?", ['amount' => '{amount}', 'time' => '{time}']), [
			'<a class="btn btn-outline-primary" data-market-device-action="chargeFound">'.s("Oui, c'est cette vente").'</a>',
			'<a class="btn btn-outline-primary" data-market-device-action="chargeNotFound">'.s("Non").'</a>'
		]);

		$h .= $block('danger', 'charge-attached', s("Cette carte est déjà comptée"), AlertUi::getError('MarketDevice::chargeAttached', []), [
			'<a class="btn btn-outline-primary" data-market-device-action="delete" '.attr('data-market-device-confirm', s("Voulez-vous réellement supprimer cette vente ?")).'>'.s("Supprimer la vente").'</a>'
		]);

		return $h;

	}

	/**
	 * Le solde que la ligne de la cagnotte dépasse, dans la forme des blocs du TPE (getChargeBlocks()). Le bloc énonce
	 * le solde et celui où la vente le laisse, sans geste à lui : payer fait passer la cagnotte sous zéro, ou plus bas
	 * quand elle y est déjà, comme le permettait la caisse en ligne, et le moyen se change par le menu du règlement.
	 * La caisse écrit le nom du client et les soldes par `textContent`, les montants sans signe : « créditée » et
	 * « débitrice » le portent. Une cagnotte à zéro a sa phrase, « créditée de 0,00 € » ne se lisant pas.
	 */
	protected function getWalletBlocks(): string {

		$arguments = ['customer' => '{customer}', 'balance' => '{balance}', 'left' => '{left}'];

		$h = '<div class="util-block-danger hide" data-market-device-show="wallet-low">';
			$h .= '<h4>'.s("Le solde ne suffit pas").'</h4>';
			$h .= '<p data-market-device-wallet-text '.attr('data-market-device-label', s("La cagnotte de {customer} est créditée de {balance}. Après cette vente, elle sera débitrice de {left}.", $arguments)).' '.attr('data-market-device-empty', s("La cagnotte de {customer} est vide. Après cette vente, elle sera débitrice de {left}.", $arguments)).' '.attr('data-market-device-negative', s("La cagnotte de {customer} est déjà débitrice de {balance}. Après cette vente, elle sera débitrice de {left}.", $arguments)).'></p>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le solde de la cagnotte du client d'une vente en cours de la caisse en ligne, sous son nom, comme la caisse sur
	 * appareil le montre sous le total (getSaleCheckoutTotal()).
	 */
	protected function getSaleWalletBalance(Sale $eSale): string {

		if(
			$eSale['preparationStatus'] !== Sale::DRAFT or
			$eSale['customer']->empty() or
			$eSale['customer']['wallet'] === NULL
		) {
			return '';
		}

		if($eSale['customer']['wallet'] < 0.0) {
			$balance = s("Cagnotte débitrice de {value}", \util\TextUi::money(abs($eSale['customer']['wallet'])));
		} else {
			$balance = s("Cagnotte à {value}", \util\TextUi::money($eSale['customer']['wallet']));
		}

		return '<div class="util-annotation">'.$balance.'</div>';

	}

	/**
	 * Le bloc de la caisse sur appareil (getWalletBlocks()) quand le règlement par la cagnotte de la vente en cours de
	 * la caisse en ligne la laisse débitrice (`walletLeft`, MarketLib::applyWallet()). Il n'empêche pas de payer.
	 */
	protected function getSaleWalletLow(Sale $eSale): string {

		if(($eSale['walletLeft'] ?? NULL) === NULL or $eSale['walletLeft'] >= 0.0) {
			return '';
		}

		$arguments = [
			'customer' => encode($eSale['customer']->getName()),
			'balance' => \util\TextUi::money(abs($eSale['customer']['wallet'])),
			'left' => \util\TextUi::money(abs($eSale['walletLeft']))
		];

		if($eSale['customer']['wallet'] > 0.0) {
			$text = s("La cagnotte de {customer} est créditée de {balance}. Après cette vente, elle sera débitrice de {left}.", $arguments);
		} else if($eSale['customer']['wallet'] < 0.0) {
			$text = s("La cagnotte de {customer} est déjà débitrice de {balance}. Après cette vente, elle sera débitrice de {left}.", $arguments);
		} else {
			$text = s("La cagnotte de {customer} est vide. Après cette vente, elle sera débitrice de {left}.", $arguments);
		}

		$h = '<div class="util-block-danger">';
			$h .= '<h4>'.s("Le solde ne suffit pas").'</h4>';
			$h .= '<p>'.$text.'</p>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le poste d'une vente reçue d'un appareil et son numéro sur ce poste. Une vente reprise d'une mise de côté n'a pas
	 * de numéro (MarketLib::resumeFromMarket()) : le ticket que l'appareil a remis au client porte celui que garde la mise
	 * de côté reprise, `$eMarketDeviceSetAside`, et le duplicata doit porter le même. Sans elle, la vente reprise ne
	 * porte que son poste.
	 */
	protected function getDeviceNumber(Sale $eSale, MarketDeviceSetAside $eMarketDeviceSetAside): string {

		if($eSale['marketSequence'] !== NULL) {
			$sequence = $eSale['marketSequence'];
		} else if($eMarketDeviceSetAside->notEmpty()) {
			$sequence = $eMarketDeviceSetAside['sequence'];
		} else {
			return s("Caisse {poste}", ['poste' => $eSale['marketDevice']['id']]);
		}

		return s("Caisse {poste} · n°{sequence}", ['poste' => $eSale['marketDevice']['id'], 'sequence' => $sequence]);

	}

	/**
	 * Le titre de la vente. Le numéro du ticket, du poste et de la vente sur ce poste reste au ticket (getTicketContent()),
	 * qui en a l'obligation : l'écran ne le répète pas. Sur l'appareil, le cadenas dit que le ticket est sorti : la vente
	 * que le serveur recevra est fermée, comme une vente de l'écran en ligne après sa première impression.
	 * Le client n'y figure pas : l'écran en ligne le porte dans sa carte (displaySale()), l'appareil sous le montant
	 * (getSaleCheckoutTotal()).
	 *
	 * Sur l'appareil, le titre s'efface devant le montant qu'il surmonte (planche caisse/tete-vente, P3), et une vente en
	 * cours n'a pas de pastille : c'est l'état de toute vente ouverte à cet endroit. Seules celles qui n'y sont plus, payée,
	 * mise de côté ou annulée, en gardent une. La vente fermée en ligne, dans la même carte, a le même titre.
	 */
	protected function getSaleTitle(Sale $eSale, bool $checkout): string {

		if($eSale->isMarketDeviceTemplate()) {
			$circle = '<span class="hide" data-market-device-show="delivered">'.$this->getCircleIcon(Sale::DELIVERED).'  </span>';
			// Une vente mise de côté n'est pas dans le marché : la pastille éteinte est celle d'une vente qui n'y compte pas,
			// comme une vente annulée
			$circle .= '<span class="hide" data-market-device-show="set-aside canceled">'.$this->getCircleIcon(Sale::CANCELED).'  </span>';
			$date = '<span data-market-device-text="time"></span>';
			$lock = '<span class="hide" data-market-device-show="ticket-printed"> '.\Asset::icon('lock-fill').'</span>';
		} else {
			$circle = $this->getCircle($eSale).'  ';
			$date = \util\DateUi::numeric($eSale['createdAt'], \util\DateUi::TIME);
			$lock = $eSale['closed'] ? ' '.\Asset::icon('lock-fill') : '';
		}

		if(OTF_DEMO) {
			$title = $circle.s("Vente de démonstration de {date}", ['date' => $date]).$lock;
		} else {
			$title = $circle.$this->getSaleLabel($eSale, $date).$lock;
		}

		if($checkout) {
			return '<h4 class="market-sale-title mb-0 color-muted">'.$title.'</h4>';
		} else {
			return '<h2 class="market-sale-title" style="margin-bottom: 0.25rem">'.$title.'</h2>';
		}

	}

	protected function getSaleLabel(Sale $eSale, string $date): string {

		if($eSale->isMarketDeviceTemplate()) {
			return '<span class="hide" data-market-device-show="title-sale">'.s("Vente de {date}", ['date' => $date]).'</span>'.
				'<span class="hide" data-market-device-show="title-correction">'.s("Avoir de {date}", ['date' => $date]).'</span>';
		} else if($eSale->isMarketDeviceCorrection()) {
			return s("Avoir de {date}", ['date' => $date]);
		} else {
			return s("Vente de {date}", ['date' => $date]);
		}

	}

	/**
	 * Les boutons de la vente. Le gabarit porte ceux d'une vente en cours, vide ou non, les mêmes désactivés pendant
	 * l'envoi d'un paiement différé, puis l'état d'une vente scellée, à envoyer, refusée ou mise de côté, que la caisse
	 * montre selon la vente, comme sa ligne dans la liste. Son bouton d'encaissement vit dans la carte de caisse (getSaleCheckout()).
	 *
	 * Dans la carte, une vente fermée ne garde à droite du titre que son menu : son état se marque contre le montant
	 * (getSaleState()) et son ticket prend la place du bouton qui l'a encaissée (planche caisse/vente-fermee, F2).
	 */
	protected function getSaleButtons(Sale $eSale, \Collection $cItemSale, Sale $eSaleMarket, bool $checkout = FALSE): array {

		if($eSale->isMarketDeviceTemplate()) {

			return [
				$this->getSaleDeleteButton($eSale),
				'<span class="hide" data-market-device-show="items sending frozen locked" data-market-device-buttons>'.$this->getSaleDraftMore($eSale).'</span>',
				'<span class="hide" data-market-device-show="sealed-more">'.$this->getSaleSealedMore().'</span>',
				'<span class="badge badge-danger hide" data-market-device-show="refused">'.\Asset::icon('x-circle-fill').' '.s("Refusée").'</span>',
				'<span class="badge badge-danger hide" data-market-device-show="set-aside">'.s("Mise de côté").'</span>'
			];

		}

		if($checkout) {
			return ($eSaleMarket->isMarketSelling() and $eSale['preparationStatus'] === Sale::DELIVERED) ? [$this->getSaleClosedMore($eSale)] : [];
		}

		$buttons = [];

		if($eSaleMarket->isMarketSelling()) {

			switch($eSale['preparationStatus']) {

				case Sale::DRAFT :

					if($cItemSale->empty()) {
						if($eSale->acceptDelete()) {
							$buttons[] = $this->getSaleDeleteButton($eSale);
						} else if($eSale['hasPaymentCollected'] === FALSE and $eSale->acceptStatusCanceled()) {
							$buttons[] = '<a data-ajax="/selling/sale:doUpdateCanceledCollection" post-ids="'.$eSale['id'].'" data-confirm="'.s("L'annulation d'une vente est définitive. Voulez-vous continuer ?").'" class="btn btn-lg btn-outline-primary">'.s("Annuler la vente").'</a>';
						}
					} else {
						$buttons[] = $this->getSalePaidButton($eSale);
						$buttons[] = $this->getSaleDraftMore($eSale);
					}

					break;

				case Sale::CANCELED :
					$buttons[] = '<span class="color-muted">'.\Asset::icon('x-lg').' '.s("Annulée").'</span>  ';

					$back = $this->getSaleDraftBack($eSale, 'btn btn-outline-primary');

					if($back !== '') {
						$buttons[] = $back;
					}

					break;

				case Sale::DELIVERED :
					$buttons[] = $this->getSalePaidLabel();

					if($eSale->acceptSendTicket() and $eSale['marketCreditNote'] === FALSE) {
						$buttons[] = $this->getSaleTicket($eSale);
					}

					$buttons[] = $this->getSaleClosedMore($eSale);
					break;

			}

		}

		return $buttons;

	}

	/** « Revenir en cours » d'une vente annulée, quand rien de ce qu'elle a encaissé ne l'en empêche. */
	protected function getSaleDraftBack(Sale $eSale, string $class): string {

		if(
			$eSale['hasPaymentCollected'] or
			$eSale->acceptStatusDraft() === FALSE
		) {
			return '';
		}

		return '<a data-ajax="/selling/sale:doUpdateDraftCollection" post-ids="'.$eSale['id'].'" class="'.$class.'" data-confirm="'.s("Voulez-vous réellement remettre cette vente en cours ?").'">'.s("Revenir en cours").'</a> ';

	}

	/**
	 * « Corriger la vente » et « Annuler la vente », grisés quand elle ne peut pas l'être, sans dire pourquoi : le vendeur
	 * n'y peut rien.
	 */
	protected function getSaleCorrectClosed(string $attributes): string {

		$h = '<a class="dropdown-item disabled hide" '.$attributes.'><div class="util-item-label">'.s("Corriger la vente").'</div><div class="util-item-more">'.AlertUi::getError('MarketDevice::correctRefused', []).'</div></a>';
		$h .= '<a class="dropdown-item disabled hide" '.$attributes.'><div class="util-item-label">'.s("Annuler la vente").'</div><div class="util-item-more">'.AlertUi::getError('MarketDevice::reverseRefused', []).'</div></a>';

		return $h;

	}

	/**
	 * Le menu d'une vente de l'appareil une fois payée : la corriger ou l'annuler, et les deux gestes qui demandent
	 * qu'elle soit reçue, dont le serveur juge le droit à leur ouverture. L'adresse s'écrit sur l'id que la vente a reçu.
	 */
	protected function getSaleSealedMore(): string {

		$h = '<a class="btn btn-lg btn-outline-primary dropdown-toggle" data-dropdown="bottom-end">'.\Asset::icon('list').'</a>';
		$h .= '<div class="dropdown-list">';
			$h .= '<a class="dropdown-item hide" data-market-device-show="correct" data-market-device-action="correct">'.s("Corriger la vente").'</a>';
			$h .= '<a class="dropdown-item hide" data-market-device-show="correct" data-market-device-action="reverse">'.s("Annuler la vente").'</a>';
			$h .= $this->getSaleCorrectClosed('data-market-device-show="correct-closed"');
			$h .= '<div class="dropdown-divider"></div>';
			$h .= '<a class="dropdown-item hide" data-market-device-show="sealed-links" data-market-device-link="/selling/sale:creditNote?id=">'.s("Créer un avoir").'</a>';
			$h .= '<a class="dropdown-item hide" data-market-device-show="sealed-links" data-market-device-link="/selling/sale:duplicate?id=">'.s("Dupliquer la vente").'</a>';
			$h .= '<a class="dropdown-item disabled hide" data-market-device-show="sealed-links-closed">'.s("Créer un avoir").'</a>';
			$h .= '<a class="dropdown-item disabled hide" data-market-device-show="sealed-links-closed">'.s("Dupliquer la vente").'</a>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Les confirmations de « Corriger la vente » et de « Annuler la vente », dans l'écran de la caisse, pour se montrer
	 * sans le serveur. L'appareil y écrit l'heure et le montant, et retire le renvoi vers le mode de règlement quand
	 * aucun mode de la vente ne se remplace. L'annulation est la première moitié de la correction : le même avoir, sans
	 * vente neuve, et la vente reste avec lui dans les ventes payées.
	 */
	public function getCorrectTemplate(): string {

		$credit = ['icon' => 'x-lg', 'text' => s("<b>Un avoir de {amount}</b> sera créé pour annuler cette vente.", ['amount' => '{amount}'])];
		$same = ['icon' => 'arrow-left-right', 'text' => s("Pour modifier seulement le mode de règlement, vous n'avez pas besoin d'annuler cette vente. Touchez le nom du mode sur la vente, « Modifier le mode de règlement » s'ouvre."), 'attributes' => ['class' => 'util-weigh-same', 'data-market-device-correct-same' => '1']];
		$keep = '<a class="btn btn-outline-primary" onclick="Lime.Panel.closeLast()">'.s("Garder cette vente").'</a>';

		$h = '<template data-market-device-template="correct" '.attr('data-market-device-title', s("Corriger la vente de {time}", ['time' => '{time}'])).'>';
			$h .= \main\DesignUi::getWeigh('warning', 'arrow-repeat', NULL, NULL, [
				$credit,
				['icon' => 'plus-circle', 'text' => s("<b>Une nouvelle vente du même montant</b> sera recréée, ce qui vous permettra d'apporter les corrections nécessaires.")],
				$same,
			], [], FALSE, '<a class="btn btn-warning" data-market-device-correct-go="1">'.s("Annuler et recréer la vente").'</a>'.$keep);
		$h .= '</template>';

		$h .= '<template data-market-device-template="reverse" '.attr('data-market-device-title', s("Annuler la vente de {time}", ['time' => '{time}'])).'>';
			$h .= \main\DesignUi::getWeigh('warning', 'x-circle', NULL, NULL, [
				$credit,
				$same,
			], [], FALSE, '<a class="btn btn-warning" data-market-device-correct-go="1">'.s("Annuler la vente").'</a>'.$keep);
		$h .= '</template>';

		return $h;

	}

	/** Le menu d'une vente payée : la corriger ou l'annuler depuis un poste, la remettre en cours, en faire un avoir ou la dupliquer. */
	protected function getSaleClosedMore(Sale $eSale): string {

		$h = '<a class="btn btn-lg btn-outline-primary dropdown-toggle" data-dropdown="bottom-end">'.\Asset::icon('list').'</a>';

		// Ce que la vente a scellé et l'écran de la caisse, une fois pour les deux entrées qui s'en servent
		if($eSale['marketCorrectShown'] and $eSale['marketCorrect'] !== NULL) {
			$h .= '<div class="dropdown-list" data-market-device-correct-id="'.$eSale['id'].'" '.attr('data-market-device-correct-sale', json_encode($eSale['marketCorrect'])).' '.attr('data-market-device-correct-screen', json_encode($eSale['marketCorrectScreen'])).' '.attr('data-market-device-correct-messages', json_encode(new MarketDeviceUi()->getCorrectMessages())).'>';
		} else {
			$h .= '<div class="dropdown-list">';
		}
			if($eSale['marketCorrectShown']) {

				if($eSale['marketCorrect'] === NULL) {
					$h .= $this->getSaleCorrectClosed(MarketDeviceUi::getShown('held'));
				} else {
					// Tout poste ouvert du marché la corrige, celui qui l'a encaissée ou un autre (lot G2i). Une vente que le
					// poste vient d'annuler (`corrected`, SellingMarketDevice.showScreen()) garde la raison commune
					$h .= '<a class="dropdown-item hide" '.MarketDeviceUi::getShown('held').' data-market-device-correct="correct">'.s("Corriger la vente").'</a>';
					$h .= '<a class="dropdown-item hide" '.MarketDeviceUi::getShown('held').' data-market-device-correct="reverse">'.s("Annuler la vente").'</a>';
					$h .= '<a class="dropdown-item disabled hide" '.MarketDeviceUi::getShown('unheld').'><div class="util-item-label">'.s("Corriger la vente").'</div><div class="util-item-more">'.s("Ouvrez d'abord un poste de caisse sur cet appareil pour corriger la vente.").'</div></a>';
					$h .= '<a class="dropdown-item disabled hide" '.MarketDeviceUi::getShown('unheld').'><div class="util-item-label">'.s("Annuler la vente").'</div><div class="util-item-more">'.s("Ouvrez d'abord un poste de caisse sur cet appareil pour annuler la vente.").'</div></a>';
					$h .= $this->getSaleCorrectClosed(MarketDeviceUi::getShown('corrected'));

				}

				$h .= '<div class="dropdown-divider"></div>';

			}
			if($eSale['closed'] === FALSE and $eSale['hasPaymentCollected']) {
				$h .= '<a class="dropdown-item disabled"><div class="util-item-label">'.s("Revenir en cours").'</div><div class="util-item-more">'.s("Un règlement de cette vente est déjà encaissé. Pour un article oublié, créez une nouvelle vente.").'</div></a>';
				$h .= '<div class="dropdown-divider"></div>';
			} else if($eSale['hasPaymentCollected'] === FALSE and $eSale->acceptStatusDraft()) {
				$h .= '<a data-ajax="/selling/sale:doUpdateDraftCollection" post-ids="'.$eSale['id'].'" class="dropdown-item" data-confirm="'.s("Voulez-vous réellement remettre cette vente en cours ?").'">'.s("Revenir en cours").'</a> ';
				$h .= '<div class="dropdown-divider"></div>';
			}
			if($eSale->acceptCreditNote()) {
				$h .= '<a href="/selling/sale:creditNote?id='.$eSale['id'].'" class="dropdown-item">'.s("Créer un avoir").'</a>';
			}
			if($eSale->acceptDuplicate()) {
				$h .= '<a href="/selling/sale:duplicate?id='.$eSale['id'].'" class="dropdown-item">'.s("Dupliquer la vente").'</a>';
			}
		$h .= '</div>';

		if($eSale['marketCorrect'] !== NULL) {
			$h .= $this->getCorrectTemplate();
		}

		return $h;

	}

	/**
	 * Le menu du ticket, le même en ligne et sur l'appareil. Sur l'appareil, « Imprimer » sort le ticket sans réseau
	 * (SellingMarketDeviceTicket), et l'envoi par e-mail se demande sans réseau aussi : il part du serveur une fois la
	 * vente reçue (lot ticket-differe). Seule une vente mise de côté, qu'aucun marché ne porte, le grise.
	 */
	protected function getSaleTicket(Sale $eSale): string {

		$h = '<a class="btn btn-lg btn-outline-primary dropdown-toggle" data-dropdown="bottom-end">'.s("Ticket").'</a>';
		$h .= '<div class="dropdown-list">';

			if($eSale->isMarketDeviceTemplate()) {

				$disabled = fn(string $show, string $reason) => '<a class="dropdown-item disabled hide" data-market-device-show="'.$show.'"><div class="util-item-label">'.s("Envoyer par e-mail").'</div><div class="util-item-more">'.$reason.'</div></a>';

				$h .= '<a class="dropdown-item hide" data-market-device-show="ticket-email" data-market-device-action="ticketEmail">'.s("Envoyer par e-mail").'</a>';
				$h .= $disabled('ticket-email-aside', s("Cette vente n'est pas entrée dans le marché").'.');
				$h .= '<a class="dropdown-item" data-market-device-action="ticket">'.s("Imprimer").'</a>';

			} else {
				$h .= '<a href="/selling/market:sendTicket?id='.$eSale['id'].'" class="dropdown-item" >'.s("Envoyer par e-mail").'</a> ';
				$h .= '<a data-ajax="/selling/market:doCloseTicket" post-id="'.$eSale['id'].'" class="dropdown-item">'.s("Imprimer").'</a>';
			}

		$h .= '</div>';

		if($eSale->isMarketDeviceTemplate()) {
			return '<span class="hide" data-market-device-show="ticket">'.$h.'</span>';
		}

		return $h;

	}

	/**
	 * Le rang du ticket de la vente payée sur l'appareil : « Annuler » sans contour tant qu'elle n'a pas son numéro
	 * (SellingMarketDeviceSale.schedulePay()), la barre dessous décomptant le délai, puis « À envoyer » tant qu'elle
	 * attend le réseau, à gauche du ticket. Le ticket est là dès le paiement : le demander donne son numéro à la vente
	 * sans attendre la fin du délai.
	 */
	protected function getSaleTicketRow(Sale $eSale): string {

		return '<div class="market-checkout-ticket">'.
			'<a class="color-todo market-checkout-undo hide" data-market-device-show="pay-undo" data-market-device-action="payUndo">'.s("Annuler").'<span class="market-checkout-undo-timer" data-market-device-pay-timer></span></a>'.
			'<span class="color-todo market-checkout-queued hide" data-market-device-show="send-queued">'.\Asset::icon('cloud-arrow-up').' '.s("À envoyer").'</span>'.
			$this->getSaleTicket($eSale).
		'</div>';

	}

	protected function getSaleDeleteButton(Sale $eSale): string {

		$confirm = s("Voulez-vous réellement supprimer cette vente ?");

		if($eSale->isMarketDeviceTemplate()) {
			return '<a class="btn btn-lg btn-danger hide" data-market-device-show="empty correction-refused" data-market-device-action="delete" '.attr('data-market-device-confirm', $confirm).'><span class="hide-sm-up">'.\Asset::icon('trash').'</span><span class="hide-xs-down">'.s("Supprimer la vente").'</span></a>';
		} else {
			return '<a onclick="Market.doDeleteSale('.$eSale['id'].')" class="btn btn-lg btn-danger" data-confirm="'.$confirm.'">'.s("Supprimer la vente").'</a>';
		}

	}

	protected function getSalePaidButton(Sale $eSale): string {

		// L'appareil n'encaisse que des règlements qui font le total : « Vente payée » se grise sinon, et ce qui manque
		// s'écrit dessous (getSalePaidReasons()), comme la raison de l'appareil qui refuserait de payer, sans réseau ou sans
		// session (planche R13b). Une vente sans règlement propose « Encaisser » à sa place (getSaleChargeButton()).
		// La vente payée montre son ticket aussitôt, et « Annuler » à sa gauche tant qu'elle n'a pas son numéro
		// (getSaleTicketRow()).
		if($eSale->isMarketDeviceTemplate()) {
			return '<a class="btn btn-lg btn-success hide" data-market-device-show="pay-equal" data-market-device-action="pay">'.s("Vente payée").'</a>'.
				'<a class="btn btn-lg btn-success disabled hide" data-market-device-show="pay-off pay-under pay-over pay-card">'.s("Vente payée").'</a>';
		} else if($eSale['isReaderSent']) {
			// Un montant parti au TPE attend sa réponse : la vente ne se termine pas sous lui
			return '<a class="btn btn-lg btn-success disabled">'.s("Vente payée").'</a>';
		} else {
			// Le total affiché part avec le geste : la vente ne se paie qu'à lui (MarketLib::doPaidMarketSale()). Sans réponse
			// au délai d'envoi de la caisse, le bouton se rend et la caisse dit Market::unanswered, comme pour toute requête
			// restée sans réponse (SellingMarketNetwork) ; l'appui suivant sur une vente déjà payée la montre payée
			return '<a data-ajax="/selling/market:doPaidMarketSale" post-id="'.$eSale['id'].'" post-total="'.(int)round(($eSale['priceIncludingVat'] ?? 0.0) * 100).'" data-ajax-timeout="'.(MarketDeviceLib::SEND_TIMEOUT * 1000).'" class="btn btn-lg btn-success">'.s("Vente payée").'</a>';
		}

	}

	/**
	 * Ce qui grise « Vente payée » sur l'appareil, sous le rang du montant et du bouton plutôt que dans la colonne du
	 * bouton : une phrase longue y prenait la largeur de la colonne et écrasait le montant et le client. Les boutons de
	 * ces raisons se désactivent avec ceux de la vente pendant un envoi.
	 */
	protected function getSalePaidReasons(): string {

		return '<div class="market-checkout-reasons" data-market-device-buttons>'.
				'<div class="market-customer-paid-reason hide" data-market-device-show="pay-over"><a class="btn btn-sm btn-outline-primary" data-market-device-action="paymentExcess" data-market-device-text="pay-over" '.attr('data-market-device-label', s("Corriger le trop-perçu de {value}", ['value' => '{value}'])).'></a></div>'.
				'<div class="market-customer-paid-reason hide" data-market-device-show="pay-under">'.\util\FormUi::info('<span data-market-device-text="pay-under" '.attr('data-market-device-label', s("Il reste {value} à régler.", ['value' => '{value}'])).'></span>').'</div>'.
				$this->getSalePaidReason('pay-card', 'MarketDevice::payCard').
				'<div class="market-customer-paid-reason hide" data-market-device-show="pay-wallet-unread">'.\util\FormUi::info(AlertUi::getError('MarketDevice::walletUnread', [])).' <a class="btn btn-sm btn-outline-primary" data-market-device-action="walletRead">'.s("Relire le solde").'</a></div>'.
				$this->getSalePaidReason('pay-wallet-offline', 'MarketDevice::walletOffline').
				$this->getSalePaidReason('pay-closed', 'MarketDevice::payClosed').
				$this->getSalePaidReason('pay-offline', 'MarketDevice::payOffline').
				$this->getSalePaidReason('pay-disconnected', 'MarketDevice::payDisconnected').
				$this->getSalePaidReason('pay-denied', 'MarketDevice::payDenied').
				$this->getSalePaidReason('pay-correction', 'MarketDevice::payCorrectionRefused').
			'</div>';

	}

	/**
	 * « Encaisser » d'une vente de l'appareil sans règlement, qui prend le total par un moyen, à la place de « Vente
	 * payée ». Il se désactive avec les boutons de la vente pendant un envoi.
	 */
	protected function getSaleChargeButton(Sale $eSale, \Collection $cMethod): string {

		$h = '<span class="hide" data-market-device-show="pay-none" data-market-device-buttons>';
			$h .= '<a class="btn btn-lg btn-success dropdown-toggle" data-dropdown="bottom-end">'.s("Encaisser").'</a>';
			$h .= $this->getPaymentMethodDropdown($eSale, $cMethod, 'charge');
		$h .= '</span>';
		$h .= '<a class="btn btn-lg btn-success disabled hide" data-market-device-show="pay-none-off">'.s("Encaisser").'</a>';
		// La place du bouton, gardée sur une vente vide (market.css) : la même forme, flèche comprise, que rien n'ouvre
		// puisqu'elle ne reçoit aucun clic
		$h .= '<a class="btn btn-lg btn-success dropdown-toggle market-checkout-reserve hide" data-dropdown="bottom-end" data-market-device-show="pay-empty">'.s("Encaisser").'</a>';

		return $h;

	}

	/** La raison qui grise « Vente payée » sur l'appareil, le même texte que le refus du geste qui paie (SellingMarketDeviceSale.schedulePay()). */
	protected function getSalePaidReason(string $state, string $fqn): string {
		return '<div class="market-customer-paid-reason hide" data-market-device-show="'.$state.'">'.\util\FormUi::info(AlertUi::getError($fqn, [])).'</div>';
	}

	protected function getSalePaidLabel(): string {

		return '<span class="color-success">'.\Asset::icon('check-lg').' '.s("Payée").'</span>  ';

	}

	/**
	 * Le menu d'une vente en cours qui a des articles. Le gabarit n'en garde que la remise, le paiement différé, dont
	 * la caisse montre la forme d'une vente avec ou sans client, et l'annulation.
	 */
	protected function getSaleDraftMore(Sale $eSale): string {

		$h = '<a class="btn btn-lg btn-outline-primary dropdown-toggle" data-dropdown="bottom-end">'.\Asset::icon('list').'</a>';

		$h .= '<div class="dropdown-list">';

			if($eSale->isMarketDeviceTemplate()) {

				// Une carte envoyée ou payée au TPE fige la remise, qui changerait son montant
				$h .= '<a class="dropdown-item hide" data-market-device-show="discount-edit" data-market-device-action="discount">';
					$h .= '<span data-market-device-show="discount-none">'.s("Ajouter une remise").'</span>';
					$h .= '<span class="hide" data-market-device-show="discount">'.s("Modifier la remise").'</span>';
				$h .= '</a>';
				$h .= '<div class="dropdown-divider hide" data-market-device-show="discount-edit"></div>';

				$h .= new MarketDeviceDraftUi()->getTransferMenu();

				// Le différé part au serveur sur le moment : sans réseau, il se grise avec sa raison (planche L3, Q5 A)
				$h .= '<a data-alert="'.$this->getNotPaidCustomerAlert().'" class="dropdown-item hide" data-market-device-show="not-paid-customer-none">'.s("Vente en paiement différé").'</a>';
				$h .= '<a class="dropdown-item hide" data-market-device-show="not-paid" data-market-device-action="notPaid" data-market-device-confirm="'.$this->getNotPaidConfirm().'">'.s("Vente en paiement différé").'</a>';
				$h .= '<a class="dropdown-item disabled hide" data-market-device-show="not-paid-offline"><div class="util-item-label">'.s("Vente en paiement différé").'</div><div class="util-item-more">'.s("Le paiement différé a besoin du réseau.").'</div></a>';
				$h .= '<a class="dropdown-item disabled hide" data-market-device-show="not-paid-charge"><div class="util-item-label">'.s("Vente en paiement différé").'</div><div class="util-item-more">'.AlertUi::getError('MarketDevice::chargeNotPaid', []).'</div></a>';
				$h .= '<a class="dropdown-item disabled hide" data-market-device-show="not-paid-wallet"><div class="util-item-label">'.s("Vente en paiement différé").'</div><div class="util-item-more">'.AlertUi::getError('MarketDevice::walletNotPaid', []).'</div></a>';

				// Sans règlement, la vente s'efface ; avec, elle part annulée et le gérant la retrouve dans les ventes annulées
				$h .= '<div class="dropdown-divider hide" data-market-device-show="cancel"></div>';
				$h .= '<a class="dropdown-item hide" data-market-device-show="cancel" data-market-device-action="cancel" '.attr('data-market-device-confirm', s("Voulez-vous réellement annuler cette vente ?")).'>'.s("Vente annulée").'</a>';

				$h .= '</div>';

				return $h;

			}

			if($eSale->acceptMarketDiscount()) {

					if($eSale['discountPercent'] > 0 or $eSale['discountValue'] > 0) {
						$button = s("Modifier la remise");
					} else {
						$button = s("Ajouter une remise");
					}
				$h .= '<a href="/selling/sale:updateDiscount?id='.$eSale['id'].'" class="dropdown-item">'.$button.'</a>';
				$h .= '<div class="dropdown-divider"></div>';
			}

			if($eSale['isReaderSent']) {
				$h .= '<a class="dropdown-item disabled"><div class="util-item-label">'.s("Vente en paiement différé").'</div><div class="util-item-more">'.s("Un paiement est en cours sur le TPE.").'</div></a>';
			} else if($eSale['hasPaymentCollected']) {
				$h .= '<a class="dropdown-item disabled"><div class="util-item-label">'.s("Vente en paiement différé").'</div><div class="util-item-more">'.s("Un règlement de cette vente est déjà encaissé.").'</div></a>';
			} else if($eSale['customer']->empty()) {
				$h .= '<a data-alert="'.$this->getNotPaidCustomerAlert().'" class="dropdown-item">'.s("Vente en paiement différé").'</a>';
			} else {
				$h .= '<a data-ajax="/selling/market:doNotPaidMarketSale" post-id="'.$eSale['id'].'" data-confirm="'.$this->getNotPaidConfirm().'" class="dropdown-item">'.s("Vente en paiement différé").'</a>';
			}
			if($eSale['isReaderSent']) {
				$h .= '<a class="dropdown-item disabled"><div class="util-item-label">'.s("Vente annulée").'</div><div class="util-item-more">'.s("Un paiement est en cours sur le TPE.").'</div></a>';
			} else if($eSale['hasPaymentCollected']) {
				$h .= '<a class="dropdown-item disabled"><div class="util-item-label">'.s("Vente annulée").'</div><div class="util-item-more">'.s("Un règlement de cette vente est déjà encaissé. Terminez-la avec « Vente payée », puis créez un avoir pour la rembourser.").'</div></a>';
			} else if($eSale->acceptStatusCanceled()) {
				$h .= '<a data-ajax="/selling/sale:doUpdateCanceledCollection" post-ids="'.$eSale['id'].'" data-confirm="'.s("L'annulation d'une vente est définitive. Voulez-vous continuer ?").'" class="dropdown-item">'.s("Vente annulée").'</a>';
			}

		$h .= '</div>';

		return $h;

	}

	protected function getNotPaidCustomerAlert(): string {
		return s("Vous devez affecter cette vente à un client pour la mettre à payer plus tard.");
	}

	protected function getNotPaidConfirm(): string {
		return s("Cette vente sera sortie de la caisse enregistreuse et vous pourrez la gérer directement depuis la page de vos ventes. Voulez-vous continuer ?");
	}

	/**
	 * Le client de la vente. Le gabarit nomme le client anonyme : un lien qui ouvre le panneau du client sur une vente
	 * en cours, le nom seul sur une vente payée ou figée par son envoi. Le client choisi a son menu, comme en ligne, où
	 * la caisse écrit son id dans les adresses du bureau (`data-market-device-customer-link`), qui demandent le réseau
	 * et se grisent sans lui. « Changer de client » se grise tant que la vente porte un règlement par la cagnotte, que
	 * seule la cagnotte de ce client peut payer. La cagnotte s'y active aux mêmes conditions que dans le menu de la fiche
	 * du client (CustomerUi), la caisse ne proposant que des clients particuliers (`Customer::acceptSaleMarket()`). Le
	 * crédit et l'activation se font dans le panneau du bureau, et la caisse relit le solde à sa fermeture
	 * (`data-market-device-wallet-refresh`). Depuis la caisse, la cagnotte s'active sans solde initial (décidé le
	 * 2026-11-13) : l'origine le dit au panneau.
	 */
	protected function getSaleCustomer(Sale $eSale): string {

		if($eSale->isMarketDeviceTemplate()) {

			$name = s("Client anonyme");

			$link = fn(string $show, string $href, string $label, string $reason, string $attributes = '') => '<a class="dropdown-item hide" data-market-device-show="'.$show.'" data-market-device-customer-link="'.$href.'" '.$attributes.'>'.$label.'</a>'.
				'<a class="dropdown-item disabled hide" data-market-device-show="'.$show.'-offline"><div class="util-item-label">'.$label.'</div><div class="util-item-more">'.$reason.'</div></a>';

			$h = '<a class="hide" data-market-device-show="customer-none-edit" data-market-device-action="customer">'.$name.'</a>';
			$h .= '<span class="hide" data-market-device-show="customer-none-closed">'.$name.'</span>';

			$h .= '<span class="hide" data-market-device-show="customer-menu">';
				$h .= '<a class="dropdown-toggle" data-dropdown="bottom-start" data-market-device-text="customer"></a>';
				$h .= '<div class="dropdown-list">';
					$h .= '<a class="dropdown-item hide" data-market-device-show="customer-change" data-market-device-action="customer">'.s("Changer de client").'</a>';
					$h .= '<a class="dropdown-item disabled hide" data-market-device-show="customer-change-wallet"><div class="util-item-label">'.s("Changer de client").'</div><div class="util-item-more">'.AlertUi::getError('MarketDevice::walletCustomer', []).'</div></a>';
					$h .= $link('customer-view', '/client/', s("Voir le client"), s("La fiche du client a besoin du réseau."));
					$h .= $link('customer-update', '/selling/customer:update?id=', s("Modifier le client"), s("La fiche du client a besoin du réseau."));

					$h .= $link('customer-wallet-credit', '/payment/wallet:create?source='.\payment\Wallet::IN_PAYMENT.'&customer=', s("Créditer la cagnotte"), s("La cagnotte a besoin du réseau."), 'data-market-device-wallet-refresh');

					if(
						$eSale['structure']->canManage() and
						$eSale['structure']['isLegal']
					) {
						$h .= $link('customer-wallet-enable', '/payment/wallet:enable?structure='.$eSale['structure']['id'].'&origin=marketDevice&customer=', s("Activer la cagnotte"), s("La cagnotte a besoin du réseau."), 'data-market-device-wallet-refresh');
					}

				$h .= '</div>';
			$h .= '</span>';

			return $h;

		}

		if($eSale->acceptUpdateCustomer() === FALSE) {
			return encode($eSale['customer']->getName());
		}

		if($eSale['customer']->empty()) {
			return '<a href="/selling/sale:updateCustomer?id='.$eSale['id'].'">'.s("Client anonyme").'</a>';
		}

		$h = '<a data-dropdown="bottom-end" class="dropdown-toggle">'.encode($eSale['customer']->getName()).'</a>';
		$h .= '<div class="dropdown-list">';
			$h .= '<a href="'.CustomerUi::url($eSale['customer']).'" class="dropdown-item">'.s("Voir le client").'</a>';
			$h .= '<a href="/selling/sale:updateCustomer?id='.$eSale['id'].'" class="dropdown-item">'.s("Changer de client").'</a>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Les règlements de la vente. En ligne, une vente montre ses règlements et l'ajout d'un moyen, le menu des moyens
	 * quand elle n'en a aucun, ou rien quand elle ne se règle plus. Le gabarit porte la place de ses règlements, que la
	 * caisse remplit depuis `getPaymentTemplate()`, et leur ajout vit sous eux dans la carte de caisse (getSaleCheckout()).
	 */
	protected function getSalePayments(Sale $eSale, Sale $eSaleMarket, \Collection $cMethod, array $salesFound): string {

		if($eSale->isMarketDeviceTemplate()) {

			\Asset::css('payment', 'payment.css');

			// La rangée de l'envoi en premier, seule montrée pendant l'envoi : la feuille de la caisse lui retire alors les
			// marges qui la séparent des lignes voisines
			$h = '<div class="payment-method-reader hide" data-market-device-show="sending"><span>'.\Asset::icon('hourglass-split').' '.s("Enregistrement en paiement différé").'</span></div>';
			$h .= '<div data-market-device-payments></div>';
			$h .= '<span class="hide" data-market-device-show="payment-sealed-none">/</span>';

			return $h;

		}

		$hasAtLeastOnePaymentMethod = ($eSale['cPayment']->count() > 0 and $eSale['cPayment']->first()['method']->notEmpty());
		$canUpdatePayments = (
			in_array($eSale['preparationStatus'], [Sale::DRAFT]) and
			$eSale['isReaderSent'] === FALSE
		);

		if($hasAtLeastOnePaymentMethod) {

			$magicIsNeeded = ($eSale['cPayment']->reduce(fn($e, $n) => $e['amountIncludingVat'] + $n, 0) !== ($eSale['priceIncludingVat'] ?? 0.0));

			// Le client d'une vente que la cagnotte peut régler, dont l'appareil oublie le solde quand elle la règle
			$replace = $eSale['marketReplace'] ?
				' '.attr('data-market-device-replace-sale', $eSale['id']).' '.attr('data-market-device-messages', json_encode(new MarketDeviceUi()->getReplaceMessages())).($eSale['marketReplaceWallet'] ? ' '.attr('data-market-device-replace-customer', $eSale['customer']['id']) : '') :
				'';

			$h = '<div'.$replace.'>';

				foreach($eSale['cPayment'] as $ePayment) {

					$h .= '<div class="payment-method">';

						if($canUpdatePayments and $ePayment->acceptMarketRewrite()) {

							$h .= '<a data-dropdown="bottom-start" class="dropdown-toggle btn-sm">';
								$h .= '<span style="font-weight: normal">'.\payment\MethodUi::getNameWithPhone($ePayment['method']).'</span>';
							$h .= '</a>';
							$h .= $this->getPaymentMethodDropdown($eSale, $cMethod, 'update', $ePayment);

						} else if($ePayment['marketReplace']) {

							$h .= $this->getSalePaymentReplace($eSale, $cMethod, $ePayment);

						} else if($canUpdatePayments and $ePayment->acceptUpdate()) {

							// Le recrédit de la cagnotte ne change ni de mode ni de montant (`acceptMarketRewrite()`), mais il se
							// retire, seul geste que proposent les refus de « Vente payée » sur la cagnotte
							$h .= '<a data-dropdown="bottom-start" class="dropdown-toggle btn-sm">';
								$h .= '<span style="font-weight: normal">'.\payment\MethodUi::getNameWithPhone($ePayment['method']).'</span>';
							$h .= '</a>';
							$h .= '<div class="dropdown-list">';
								$h .= '<a data-ajax="/selling/market:doUpdatePaymentMethod" post-id="'.$eSale['id'].'" post-payment="'.$ePayment['id'].'" post-action="remove" class="dropdown-item">';
									$h .= \Asset::icon('trash').'  '.s("Retirer ce mode de règlement");
								$h .= '</a>';
							$h .= '</div>';

						} else {

							$h .= '<div id="market-payment-'.$ePayment['id'].'-method">';
								$h .= $this->getPaymentMethod($ePayment, in_array($eSale['id'], $salesFound, TRUE));
							$h .= '</div>';

						}

						if($ePayment['amountIncludingVat'] !== NULL) {
							if($ePayment['amountIncludingVat'] === 0.0) {
								$amount = '-,-- €';
							} else {
								$amount = \util\TextUi::money($ePayment['amountIncludingVat']);
							}
						} else {
							$amount = s("Non calculé");
						}

						if($canUpdatePayments and $ePayment->acceptMarketRewrite()) {

							$h .= $ePayment->quick('amountIncludingVat', $amount);

							$h .= '<a data-ajax="/selling/market:doFillPaymentMethod" post-id="'.$eSale['id'].'" post-payment-method="'.$ePayment['method']['id'].'" class="'.($magicIsNeeded ? '' : 'not-visible').' btn btn-only-icon btn-sm btn-outline-primary payment-method-complete">'.\Asset::icon('magic').'</a>';

						} else {

							$h .= '<span>'.$amount.'</span>';

						}

					$h .= '</div>';

					if($eSale['cHistoryReplaced']->offsetExists($ePayment['id'])) {
						$h .= $this->getSalePaymentReplaced($eSale['cHistoryReplaced'][$ePayment['id']]);
					}

					$h .= \payment\TerminalUi::getPaymentReader($eSale, $ePayment, 'market', $eSaleMarket['closed']);

					// La rangée de la caisse sur appareil (getWalletRows()), que le bloc de getSaleWalletLow() remplace quand
					// la cagnotte devient débitrice
					if(
						$ePayment['method']['fqn'] === \payment\MethodLib::WALLET and
						($eSale['walletLeft'] ?? NULL) !== NULL and
						$eSale['walletLeft'] >= 0.0
					) {
						\Asset::css('payment', 'payment.css');
						$h .= '<div class="payment-method-reader"><span>'.s("Il restera {value} sur la cagnotte", ['value' => \util\TextUi::money($eSale['walletLeft'])]).'</span></div>';
					}

				}

				if($eSale['eHistoryTicketSent']->notEmpty()) {
					$h .= '<div class="util-annotation">'.\Asset::icon('envelope').' '.s("Ticket envoyé par e-mail à {time}", ['time' => \util\DateUi::numeric($eSale['eHistoryTicketSent']['date'], \util\DateUi::TIME_HOUR_MINUTE)]).'</div>';
				}

			$h .= '</div>';

			$h .= '<div>';

				if($canUpdatePayments and $eSale['cPayment']->count() < $cMethod->count()) {
					$h .= $this->getSalePaymentAdd($eSale, $cMethod);
				}

			$h .= '</div>';

			return $h;

		} else if($canUpdatePayments) {

			if($eSale['cPayment']->count() > 0 and $eSale['cPayment']->first()['method']->notEmpty()) {
				$label = \payment\MethodUi::getNameWithPhone($eSale['cPayment']->first()['method']);
			} else {
				$label = '<span style="font-weight: normal">...</span>';
			}

			return $this->getSalePaymentNone($eSale, $cMethod, $label);

		} else {

			return '/';

		}

	}

	/**
	 * Le mode d'un règlement d'une vente payée que le poste de caisse de l'appareil remplace sans avoir la vente en
	 * mémoire (lot R19b), par le même menu que sur sa propre vente : le menu tant que l'appareil tient son poste ouvert,
	 * que son écran soit gardé ou non (SellingMarketDevice.getScreenShown()). Sans poste, le même menu dit de l'ouvrir
	 * plutôt que de laisser le nom seul (lot G2i). Le geste part de SellingMarketDeviceSale.clickReplaceSale().
	 */
	protected function getSalePaymentReplace(Sale $eSale, \Collection $cMethod, \payment\Payment $ePayment): string {

		$h = '<span '.MarketDeviceUi::getShown('unheld').'>';
			$h .= '<a data-dropdown="bottom-start" class="dropdown-toggle btn-sm">';
				$h .= '<span style="font-weight: normal">'.\payment\MethodUi::getNameWithPhone($ePayment['method']).'</span>';
			$h .= '</a>';
			$h .= '<div class="dropdown-list market-payment-list market-payment-tiles">';
				$h .= '<div class="dropdown-title">'.s("Modifier le mode de règlement").'</div>';
				$h .= '<div class="dropdown-text">'.s("Ouvrez d'abord un poste de caisse sur cet appareil pour modifier le mode de règlement.").'</div>';
			$h .= '</div>';
		$h .= '</span>';
		$h .= '<span class="hide" '.MarketDeviceUi::getShown('held').' '.attr('data-market-device-replace-from', $ePayment['method']['id']).'>';
			$h .= '<a data-dropdown="bottom-start" class="dropdown-toggle btn-sm">';
				$h .= '<span style="font-weight: normal">'.\payment\MethodUi::getNameWithPhone($ePayment['method']).'</span>';
			$h .= '</a>';
			$h .= $this->getPaymentMethodDropdown($eSale, $cMethod, 'replace', $ePayment);
		$h .= '</span>';

		return $h;

	}

	/** Sous un règlement dont le mode a été remplacé, le mode d'avant barré et l'heure du geste, comme sur l'appareil. */
	protected function getSalePaymentReplaced(History $eHistory): string {

		$h = '<div class="util-annotation">';
			$h .= '<del>'.encode($eHistory['comment']).'</del>';
			$h .= s(", remplacé à {time}", ['time' => \util\DateUi::numeric($eHistory['date'], \util\DateUi::TIME)]);
		$h .= '</div>';

		return $h;

	}

	protected function getSalePaymentAdd(Sale $eSale, \Collection $cMethod): string {

		$h = '<a data-dropdown="bottom-end" class="dropdown-toggle btn btn-outline-primary btn-sm">';
			$h .= \Asset::icon('plus-circle').' <span style="font-weight: normal">'.s("Mode de règlement").'</span>';
		$h .= '</a>';
		$h .= $this->getPaymentMethodDropdown($eSale, $cMethod, 'complete');

		return $h;

	}

	protected function getSalePaymentNone(Sale $eSale, \Collection $cMethod, string $label, string $class = 'dropdown-toggle'): string {

		$h = '<a data-dropdown="bottom-start" class="'.$class.'">';
			$h .= $label;
		$h .= '</a>';
		$h .= $this->getPaymentMethodDropdown($eSale, $cMethod, 'complete');

		return $h;

	}

	/**
	 * La remise de la vente, qui ne se montre qu'en présence d'une remise : le pourcentage, le montant saisi par le
	 * vendeur ou les deux, puis l'arrondi de caisse à part.
	 */
	protected function getSaleDiscount(Sale $eSale): string {

		$discountValue = $eSale->getDiscountValueSeller();

		if(
			$eSale['discountPercent'] <= 0 and
			$discountValue <= 0 and
			$eSale['discountRound'] <= 0
		) {
			return '';
		}

		$list = [];

		if($eSale['discountPercent'] > 0) {
			$list[] = \util\TextUi::pc($eSale['discountPercent']);
		}

		if($discountValue > 0) {
			$list[] = \util\TextUi::money($discountValue);
		}

		$link = $eSale->acceptMarketDiscount();

		$h = '';

		if($list !== []) {

			$h .= '<dt>'.s("Remise").'</dt>';
			$h .= '<dd>';
				if($link) {
					$h .= '<a href="/selling/sale:updateDiscount?id='.$eSale['id'].'" class="util-summarize-unstyled">';
				}
					$h .= implode(' + ', $list);
				if($link) {
					$h .= '</a>';
				}
			$h .= '</dd>';

		}

		if($eSale['discountRound'] > 0) {
			$h .= '<dt>'.s("Arrondi").'</dt>';
			$h .= '<dd>'.\util\TextUi::money($eSale['discountRound']).'</dd>';
		}

		return $h;

	}

	/**
	 * La ligne d'un règlement de la vente en cours de l'appareil, que la caisse clone pour chacun : le moyen, son
	 * montant, et les gestes qui les changent tant que la vente n'est pas scellée. Elle remplace la ligne que
	 * `getSalePayments()` rend en ligne, dont le moyen, le montant et la complétion passent par le serveur.
	 *
	 * Payée, la vente garde sur la ligne le changement de mode jusqu'à son ticket (lot R19), et sous la ligne la trace
	 * de l'ancien mode, que la caisse clone à part, comme la raison qui ferme la vente une fois le ticket sorti.
	 */
	public function getPaymentTemplate(Sale $eSaleTemplate, \Collection $cMethod): string {

		$form = new \util\FormUi();

		$h = '<div class="payment-method" data-market-device-payment>';

			$h .= '<span data-market-device-show="draft">';
				$h .= '<a data-dropdown="bottom-start" class="dropdown-toggle btn-sm">';
					$h .= '<span style="font-weight: normal" data-market-device-text="method"></span>';
				$h .= '</a>';
				$h .= $this->getPaymentMethodDropdown($eSaleTemplate, $cMethod, 'update');
			$h .= '</span>';
			$h .= '<span class="hide" data-market-device-show="replace">';
				$h .= '<a data-dropdown="bottom-start" class="dropdown-toggle btn-sm">';
					$h .= '<span style="font-weight: normal" data-market-device-text="method"></span>';
				$h .= '</a>';
				$h .= $this->getPaymentMethodDropdown($eSaleTemplate, $cMethod, 'replace');
			$h .= '</span>';
			$h .= '<span class="hide" data-market-device-show="sealed frozen" data-market-device-text="method"></span>';

			$h .= '<span data-market-device-show="draft">';
				$h .= $form->inputGroup(
					$form->number(attributes: ['step' => 0.01, 'data-market-device-field' => 'amount']).
					$form->unit('€')
				);
			$h .= '</span>';
			$h .= '<a class="not-visible btn btn-only-icon btn-sm btn-outline-primary payment-method-complete" data-market-device-show="draft" data-market-device-action="paymentFill">'.\Asset::icon('magic').'</a>';
			$h .= '<span class="hide" data-market-device-show="sealed frozen replace" data-market-device-text="amount"></span>';

		$h .= '</div>';

		$h .= '<div class="util-annotation" data-market-device-payment-replaced>';
			$h .= '<del data-market-device-text="replaced"></del>';
			$h .= '<span '.attr('data-market-device-label', s(", remplacé à {time}", ['time' => '{time}'])).'></span>';
			$h .= '<span data-market-device-replaced-waiting>, <span class="color-todo">'.\Asset::icon('cloud-arrow-up').' '.s("à envoyer").'</span></span>';
		$h .= '</div>';

		$h .= '<div class="util-annotation color-danger" data-market-device-payment-replace-refused '.attr('data-market-device-label', s("Remplacement par {method} refusé à {time}", ['method' => '{method}', 'time' => '{time}'])).'></div>';

		$h .= '<div class="util-annotation" data-market-device-payment-closed>'.s("Le ticket est imprimé, la vente ne se modifie plus.").'</div>';

		// Le ticket demandé par e-mail, dans la forme d'un remplacement qui attend le réseau (lot ticket-differe)
		$waiting = '<span class="color-todo">'.\Asset::icon('cloud-arrow-up').' '.s("à envoyer").'</span>';

		$h .= '<div class="util-annotation" data-market-device-ticket-email="waiting">'.\Asset::icon('envelope').' '.s("Ticket pour {value}, {waiting}", ['value' => '<span data-market-device-text="ticketEmailTo"></span>', 'waiting' => $waiting]).'</div>';
		$h .= '<div class="util-annotation" data-market-device-ticket-email="sent">'.\Asset::icon('envelope').' '.s("Ticket envoyé par e-mail à {time}", ['time' => '<span data-market-device-text="ticketEmailAt"></span>']).'</div>';
		$h .= '<div class="util-annotation" data-market-device-ticket-email="sentCustomer">'.\Asset::icon('envelope').' '.s("Ticket envoyé à {customer} par e-mail à {time}", ['customer' => '<span data-market-device-text="ticketEmailTo"></span>', 'time' => '<span data-market-device-text="ticketEmailAt"></span>']).'</div>';
		$h .= '<div data-market-device-ticket-email="refused">';
			$h .= '<div class="util-annotation color-danger">'.s("L'adresse {value} a été refusée à {time}, le ticket n'est pas parti.", ['value' => '<span data-market-device-text="ticketEmailTo"></span>', 'time' => '<span data-market-device-text="ticketEmailAt"></span>']).'</div>';
			$h .= '<a class="btn btn-sm btn-outline-primary mt-1" data-market-device-action="ticketEmail">'.s("Corriger l'adresse").'</a>';
		$h .= '</div>';
		$h .= '<div data-market-device-ticket-email="refusedCustomer">';
			$h .= '<div class="util-annotation color-danger">'.s("L'adresse de {customer} a été refusée à {time}, le ticket n'est pas parti.", ['customer' => '<span data-market-device-text="ticketEmailTo"></span>', 'time' => '<span data-market-device-text="ticketEmailAt"></span>']).'</div>';
			$h .= '<a class="btn btn-sm btn-outline-primary mt-1" data-market-device-action="ticketEmail">'.s("Corriger l'adresse").'</a>';
		$h .= '</div>';
		$h .= '<div class="util-annotation" data-market-device-ticket-email="lost">'.s("Le ticket n'est pas parti.").'</div>';

		$h .= $this->getChargeRows();
		$h .= $this->getWalletRows();

		// Le menu d'une ligne nomme les moyens qui peuvent la remplacer, et la cagnotte y a sa case plutôt que son nom
		// (getPaymentMethodDropdown()) : sa ligne lit son nom ici (SellingMarketDeviceSale.getMethodName())
		foreach($cMethod as $eMethod) {

			if($eMethod['fqn'] === \payment\MethodLib::WALLET) {
				$h .= '<span class="hide" data-method="'.$eMethod['id'].'">'.encode($eMethod['name']).'</span>';
			}

		}

		return $h;

	}

	/**
	 * Les rangées de la carte sous le règlement par SumUp, sur le modèle de la caisse en ligne
	 * (`\payment\TerminalUi::getPaymentReader()`) : l'envoi au TPE, avec un bouton pour un seul TPE et un choix pour
	 * plusieurs, sans réseau ce qui reste à faire à sa place, l'attente de la carte, et la carte payée, avec l'envoi au
	 * même TPE de ce qui reste à régler. La caisse n'en garde qu'une par règlement, et écrit les TPE, le décompte, le nom
	 * du TPE et le reste par `textContent`.
	 */
	protected function getChargeRows(): string {

		$h = '<div class="payment-method-reader hide" data-market-device-charge="send-one">';
			$h .= '<a class="btn btn-sm btn-outline-primary" data-market-device-action="chargeSend">'.\Asset::icon('phone').' '.s("Envoyer au TPE").'</a>';
		$h .= '</div>';

		$h .= '<div class="payment-method-reader hide" data-market-device-charge="send-many">';
			$h .= '<a data-dropdown="bottom-start" class="btn btn-sm btn-outline-primary dropdown-toggle">'.\Asset::icon('phone').' '.s("Envoyer au TPE").'</a>';
			$h .= '<div class="dropdown-list">';
				$h .= '<div class="dropdown-title" '.attr('data-market-device-label', s("Envoyer {amount} au TPE", ['amount' => '{amount}'])).'></div>';
				$h .= '<a class="dropdown-item" data-market-device-action="chargeSend" data-market-device-reader></a>';
			$h .= '</div>';
		$h .= '</div>';

		// Le bloc prend la place de l'envoi sur le modèle de « Le TPE n'a pas pu être joint » (getChargeBlocks()), dont il
		// garde la teinte : un geste suffit, choisir un autre moyen ou attendre le réseau
		$h .= '<div class="util-block-todo payment-method-reader-lost hide" data-market-device-charge="offline">';
			$h .= '<h4>'.s("Le TPE ne peut pas être joint").'</h4>';
			$h .= '<p>'.s("Le TPE a besoin du réseau. Choisissez un autre moyen, ou envoyez le montant quand le réseau revient.").'</p>';
			$h .= '<a class="btn btn-outline-primary" data-market-device-action="chargeOtherwise">'.s("Autre moyen").'</a>';
		$h .= '</div>';

		$h .= '<div class="payment-method-reader hide" data-market-device-charge="wait">';
			$h .= '<span>'.\Asset::icon('hourglass-split').' '.s("En attente de la carte").'<span data-market-device-charge-remaining '.attr('data-market-device-label', s(", {value} s", ['value' => '{value}'])).'></span></span>';
			$h .= '<a class="btn btn-sm btn-outline-primary" data-market-device-action="chargeCancel">'.s("Annuler l'envoi").'</a>';
		$h .= '</div>';

		$h .= '<div class="payment-method-reader hide" data-market-device-charge="paid">';
			$h .= '<span><span class="color-success">'.\Asset::icon('check-lg').' <span data-market-device-charge-paid '.attr('data-market-device-label', s("Payé au TPE « {value} »", ['value' => '{value}'])).'>'.s("Payé au TPE").'</span></span></span>';
			$h .= '<a class="btn btn-sm btn-outline-primary hide" data-market-device-action="chargeRemainder">'.\Asset::icon('phone').' <span '.attr('data-market-device-label', s("Envoyer le reste de {amount} au TPE", ['amount' => '{amount}'])).'></span></a>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * La rangée de la cagnotte sous son règlement, sur le modèle de celles de la carte (getChargeRows()) : ce que la
	 * vente laisse au solde lu au choix du client.
	 */
	protected function getWalletRows(): string {

		$h = '<div class="payment-method-reader hide" data-market-device-wallet="left">';
			$h .= '<span data-market-device-wallet-left '.attr('data-market-device-label', s("Il restera {value} sur la cagnotte", ['value' => '{value}'])).'></span>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le résumé de la vente en ligne, avec l'arrondi quand il change le total et le rendu de monnaie quand la vente peut
	 * se régler en espèces. L'appareil les porte dans sa carte de caisse (getSaleCheckout()).
	 */
	protected function getSummary(Sale $eSale): string {

		$money = $this->hasMoney($eSale);

		$h = '<ul class="market-summary util-summarize">';

			$h .= '<li>';
				$h .= '<h5>'.s("Articles").'</h5>';
				$h .= $eSale['items'];
			$h .= '</li>';

			if($eSale['discountPercentCalculated'] > 0) {

				$priceInitial = \util\TextUi::money($eSale['priceInitial'] ?? 0);

				if($eSale['hasVat']) {
					$h .= '<li class="color-muted">';
						$h .= '<h5>'.s("Montant avant remise TTC").'</h5>';
						$h .= $priceInitial;
					$h .= '</li>';
				} else {
					$h .= '<li>';
						$h .= '<h5>'.s("Montant avant remise").'</h5>';
						$h .= $priceInitial;
					$h .= '</li>';
				}
			}

			$h .= '<li id="market-summary-total">';
				$h .= '<h5>'.($eSale['hasVat'] ? s("Montant TTC") : s("Montant")).'</h5>';
				$h .= \util\TextUi::money($eSale['priceIncludingVat'] ?? 0);
			$h .= '</li>';

			$h .= '<li>';

				$h .= '<div class="market-summary-buttons">';

					if(
						$eSale['structure']->conf(Configuration::class)['marketRound'] === TRUE and
						// L'arrondi automatique se fait à chaque geste (`SaleLib::acceptRoundAuto()`)
						$eSale['structure']->conf(Configuration::class)['marketRoundAuto'] === FALSE and
						$eSale['priceIncludingVat'] > 0 and
						$eSale['priceIncludingVat'] !== round(floor($eSale['priceIncludingVat'] * 10) / 10, 1) and
						$eSale->isOpen() and
						// L'arrondi est une remise faite pour la monnaie : la cagnotte se débite au centime
						$eSale['cPayment']->find(fn($ePayment) => $ePayment['method']['fqn'] === \payment\MethodLib::WALLET)->empty()
					) {
						$h .= '<a data-ajax="/selling/sale:doRound" post-id="'.$eSale['id'].'" class="btn btn-outline-primary">'.s("Arrondir à {value}", \util\TextUi::money($eSale['priceRounded'])).'</a>';
					}

					if($money) {
						$h .= '<a '.attr('onclick', 'Market.toggleMoney('.$eSale['id'].')').' class="btn btn-outline-primary">'.\Asset::icon('cash-coin').' '.s("Rendu de monnaie").'</a>';
					}
				$h .= '</div>';
			$h .= '</li>';

		$h .= '</ul>';

		if($money) {
			$h .= $this->getSummaryMoney($eSale);
		}

		return $h;

	}

	/** Une vente en ligne propose le rendu de monnaie quand elle a des articles, un total à payer et peut se régler en espèces. */
	protected function hasMoney(Sale $eSale): bool {

		return (
			$eSale['items'] > 0 and
			$eSale['marketCorrected'] === FALSE and
			$eSale['priceIncludingVat'] > 0.0 and
			$eSale['preparationStatus'] !== Sale::CANCELED and
			($eSale['cPayment']->count() === 0 or $eSale['cPayment']->find(fn($ePayment) => $ePayment['method']['fqn'] === \payment\MethodLib::CASH)->notEmpty())
		);

	}

	/** Le rendu de monnaie : les billets au-dessus du total, et ce qu'il reste à rendre pour chacun. */
	protected function getSummaryMoney(Sale $eSale): string {

		$form = new \util\FormUi();

		if($eSale->isMarketDeviceTemplate()) {

			$id = 'device';
			$given = array_fill(0, self::MONEY_COLUMNS, '');
			$change = $given;
			$cell = fn(string $name): string => ' data-market-device-money="'.$name.'"';
			$field = ['data-market-device-field' => 'money', 'oninput' => "Market.updateCustomerMoney('device', parseFloat(this.dataset.marketDeviceTotal), this)"];

		} else {

			$values = [];

			foreach([5, 10, 20, 50] as $value) {
				if($eSale['priceIncludingVat'] < $value) {
					$values[] = $value;
				}
			}

			$values[] = floor($eSale['priceIncludingVat'] / 5) * 5 + 5;
			$values[] = floor($eSale['priceIncludingVat'] / 10) * 10 + 10;
			$values[] = floor($eSale['priceIncludingVat'] / 20) * 20 + 20;

			$values = array_unique($values);
			sort($values);

			$id = $eSale['id'];
			$given = array_map(fn($value) => \util\TextUi::money($value, precision: 0), $values);
			$change = array_map(fn($value) => \util\TextUi::money($value - $eSale['priceIncludingVat']), $values);
			$cell = fn(string $name): string => '';
			$field = ['oninput' => 'Market.updateCustomerMoney('.$eSale['id'].', '.$eSale['priceIncludingVat'].', this)'];

		}

		$h = '<div id="sale-money-'.$id.'" class="hide util-overflow-sm">';
			$h .= '<table>';
				$h .= '<tr>';
					$h .= '<td><h3 class="mb-0">'.s("Donné").'</h3></td>';
					foreach($given as $value) {
						$h .= '<td style="font-size: 1.2rem"'.$cell('given').'>'.$value.'</td>';
					}
					$h .= '<td>';
						$h .= $form->inputGroup(
							$form->number(attributes: ['placeholder' => s("Autre"), 'id' => 'sale-money-'.$id.'-field'] + $field).
							$form->unit('€')
						);
					$h .= '</td>';
				$h .= '</tr>';
				$h .= '<tr>';
					$h .= '<td><h3 class="mb-0">'.s("À rendre").'</h3></td>';
					foreach($change as $value) {
						$h .= '<td style="font-size: 1.2rem"'.$cell('change').'>'.$value.'</td>';
					}
					$h .= '<td style="font-size: 1.2rem" id="sale-money-'.$id.'-custom"></td>';
				$h .= '</tr>';
			$h .= '</table>';
		$h .= '</div>';

		return $h;

	}

	public function getPaymentMethod(\payment\Payment $ePayment, bool $isFound): string {

		$h = \payment\MethodUi::getNameWithPhone($ePayment['method']);

		if($ePayment['method']['fqn'] === \payment\MethodLib::SUMUP_CARD and $isFound) {
			$h .= ' '.\payment\TerminalUi::getFound();
		}

		if($ePayment->acceptUpdate() === FALSE) {
			$h .= ' '.\Asset::icon('lock-fill');
		}

		return $h;

	}

	/**
	 * Les moyens de la caisse, pour ajouter un règlement (`complete`) ou changer celui de `$ePayment` (`update`). En
	 * ligne, un moyen que la vente porte déjà ne se propose pas. Le gabarit les porte tous, la caisse cache ceux de la
	 * vente, et le retrait vaut pour chaque règlement qu'elle clone.
	 *
	 * Sur l'écran d'encaissement de l'appareil, chaque moyen est une case au doigt (util-tiles-touch, R21), son icône
	 * au-dessus de son nom, sur le fond du menu. Une case grisée dit dessous pourquoi.
	 */
	protected function getPaymentMethodDropdown(Sale $eSale, \Collection $cMethod, string $for, \payment\Payment $ePayment = new \payment\Payment()): string {

		$isTemplate = $eSale->isMarketDeviceTemplate();

		// Le remplacement d'un mode sur une vente payée garde les cases de l'appareil, même sur l'écran d'une vente reçue
		$isTiles = ($isTemplate or $for === 'replace');

		$h = '<div class="dropdown-list market-payment-list'.($isTiles ? ' market-payment-tiles' : '').'">';

			if($for === 'charge') {
				$h .= '<div class="dropdown-title" data-market-device-text="pay-charge" '.attr('data-market-device-label', s("Payer {value}", ['value' => '{value}'])).'></div>';
			} else {
				$h .= '<div class="dropdown-title">';
				$h .= match($for) {
					'complete' => s("Ajouter un mode de règlement"),
					'update', 'replace' => s("Modifier le mode de règlement"),
				};
				$h .= '</div>';
			}

			$entries = '';

			$wallet = '';

			foreach($cMethod as $eMethod) {

				// Sur l'appareil, le montant de la cagnotte se juge contre le solde lu au choix du client
				// (`SellingMarketDeviceWallet`) : elle a ses propres cases, à l'ajout d'un règlement ou à la place
				// d'un règlement de la vente en cours, et sa case du remplacement sur une vente reçue, que le serveur
				// juge sur le solde. La caisse en ligne la liste comme les autres moyens, quand la page l'a gardée
				// pour la vente (`MethodLib::getForMarketSale()`)
				if(
					$eMethod['fqn'] === \payment\MethodLib::WALLET and
					$isTiles
				) {

					if($isTemplate and in_array($for, ['complete', 'charge', 'update'], TRUE)) {
						$wallet = $this->getWalletTiles($eMethod, $for);
					}

					// Au remplacement, elle se propose pour un client qui en a une (lot G2i), et ne se pose qu'en ligne : la
					// vente reçue le sait du serveur (`marketReplaceWallet`), la caisse le juge sur sa vente et la grise
					// avec sa raison quand l'acte ne partirait pas sur le moment (SellingMarketDeviceSale.getReplaceWallet())
					if(
						$for === 'replace' and
						($isTemplate or $eSale['marketReplaceWallet'])
					) {

						$icon = \Asset::icon(\payment\MethodUi::getIcon($eMethod));

						$entries .= \main\DesignUi::getTileLink('a', $icon.encode($eMethod['name']), $isTemplate ? 'hide' : '', [
							'data-market-device-action' => 'paymentReplace',
							'data-method' => $eMethod['id'],
							'data-market-device-replace-wallet'
						]);

						if($isTemplate) {
							$entries .= \main\DesignUi::getTileLink('a', $icon.encode($eMethod['name']).'<span>'.s("La cagnotte se pose avec le réseau, une fois la vente reçue.").'</span>', 'hide', ['data-market-device-replace-wallet-offline'], disabled: TRUE);
						}

					}

					continue;

				}

				if($isTiles) {

					$action = match($for) {
						'complete' => 'paymentAdd',
						'update' => 'paymentUpdate',
						'charge' => 'charge',
						'replace' => 'paymentReplace',
					};

					$icon = \Asset::icon(\payment\MethodUi::getIcon($eMethod));

					// Avec un TPE apparié, l'argent d'une carte par SumUp passe par le TPE : un autre mode ne devient pas une
					// carte après coup (lot R19, arbitrage Z), et la carte reste dans le menu, grisée avec cette raison, plutôt
					// que d'en disparaitre (décidé le 2026-11-17). Sans TPE, la carte se déclare payée comme un autre moyen et
					// se propose (`marketReplaceTerminal`), sur la vente reçue au seul règlement que rien n'a encore emporté. Le
					// mode du règlement se grise avec sa raison, que la caisse garde à sa place
					if($for === 'replace') {

						if($eMethod['fqn'] === \payment\MethodLib::SUMUP_CARD) {

							if($eSale['marketReplaceTerminal'] === FALSE) {

								// Comme un mode proposé, la carte grisée part quand la vente la porte déjà : la caisse la retire
								// du gabarit, le serveur ne la rend pas sur la vente reçue
								if(
									$isTemplate or
									(clone $eSale['cPayment'])->contains(fn($ePaymentSale) => $ePaymentSale['method']->is($eMethod)) === FALSE
								) {
									$entries .= \main\DesignUi::getTileLink('a', $icon.encode($eMethod['name']).'<span>'.s("Une carte passe par le TPE.").'</span>', attributes: ['data-market-device-replace-reader' => $eMethod['id']], disabled: TRUE);
								}

								continue;

							}

							if($isTemplate === FALSE and $ePayment['marketReplaceTerminal'] === FALSE) {
								continue;
							}

						}

						$current = \main\DesignUi::getTileLink('a', $icon.\payment\MethodUi::getNameWithPhone($eMethod).'<span>'.s("Le mode actuel").'</span>', $isTemplate ? 'hide' : '', ['data-market-device-replace-current' => $eMethod['id']], disabled: TRUE);

						// Sur la vente reçue, le serveur sait déjà quels modes elle porte : le mode du règlement se grise, et
						// ceux des autres règlements ne se proposent pas
						if($isTemplate === FALSE) {

							if($ePayment['method']->is($eMethod)) {
								$entries .= $current;
							}

							// Un clone, la boucle des règlements de getSalePayments() tenant le curseur de la collection
							if((clone $eSale['cPayment'])->contains(fn($ePaymentSale) => $ePaymentSale['method']->is($eMethod))) {
								continue;
							}

						} else {
							$entries .= $current;
						}

					}

					// La carte par SumUp se grise quand le TPE ne peut pas la recevoir : la caisse garde l'entrée ou l'une des raisons
					if($eMethod['fqn'] === \payment\MethodLib::SUMUP_CARD) {
						$entries .= \main\DesignUi::getTileLink('a', $icon.encode($eMethod['name']).'<span>'.s("Le TPE a besoin du réseau.").'</span>', 'hide', ['data-market-device-card-reason' => 'offline'], disabled: TRUE);
						$entries .= \main\DesignUi::getTileLink('a', $icon.encode($eMethod['name']).'<span '.attr('data-market-device-label', s("Le TPE attend la carte de la vente de {time}.", ['time' => '{time}'])).'></span>', 'hide', ['data-market-device-card-reason' => 'charging'], disabled: TRUE);

						// « Encaisser » envoie la carte au TPE choisi : la caisse clone cette entrée pour chacun
						if($for === 'charge') {
							$entries .= \main\DesignUi::getTileLink('a', $icon, attributes: [
								'data-market-device-action' => 'charge',
								'data-method' => $eMethod['id'],
								'data-market-device-reader' => '',
								'data-market-device-label' => s("{method} sur « {reader} »", ['method' => $eMethod['name'], 'reader' => '{reader}'])
							]);
						}

					}

					// Sur l'appareil, la ligne du règlement lit ce texte (SellingMarketDeviceSale.getMethodName()) : le numéro
					// reste sur la même ligne que le nom
					$entries .= \main\DesignUi::getTileLink('a', $icon.\payment\MethodUi::getNameWithPhone($eMethod), attributes: [
						'data-market-device-action' => $action,
						'data-method' => $eMethod['id']
					]);

				} else {

					$has = (clone $eSale['cPayment'])->contains(fn($ePayment) => $ePayment['method']->is($eMethod));
					if($has) {
						continue;
					}

					$entries .= '<a data-ajax="/selling/market:doUpdatePaymentMethod" post-id="'.$eSale['id'].'" '.($ePayment->notEmpty() ? 'post-payment="'.$ePayment['id'] : '').'" post-payment-method="'.$eMethod['id'].'" class="dropdown-item" post-action="'.$for.'">';
						$entries .= \payment\MethodUi::getNameWithPhone($eMethod);
					$entries .= '</a>';

				}

			}

			// La cagnotte n'est pas un moyen de la structure comme les autres : elle ferme la liste
			$entries .= $wallet;

			$h .= $isTiles ? \main\DesignUi::getTiles($entries, ['touch']) : '<div>'.$entries.'</div>';

			// Le solde se lit sous les cases et non dans la sienne : une case porte une icône et un nom comme ses voisines,
			// et un solde dont la longueur suit le montant y ajouterait des lignes qui grandissent toute sa rangée
			if($wallet !== '') {
				$h .= '<div class="dropdown-text market-payment-balance hide" data-market-device-wallet-balance '.attr('data-market-device-label', s("Cagnotte à {value}", ['value' => '{value}'])).' '.attr('data-market-device-negative', s("Cagnotte débitrice de {value}", ['value' => '{value}'])).'></div>';
			}

			if($for === 'update' and ($isTemplate or $ePayment->notEmpty())) {

				if($isTemplate or $eSale['cPayment']->count() < $cMethod->count()) {
					$h .= '<div class="dropdown-divider"></div>';
				}

				$h .= '<div class="market-payment-method">';

					if($isTemplate) {
						$h .= '<a class="dropdown-item" data-market-device-action="paymentRemove">';
					} else {
						$h .= '<a data-ajax="/selling/market:doUpdatePaymentMethod" post-id="'.$eSale['id'].'" post-payment="'.$ePayment['id'].'" post-payment-method="'.$ePayment['method']['id'].'" class="dropdown-item" post-action="remove">';
					}

						$h .= \Asset::icon('trash').'  '.s("Retirer ce mode de règlement");

					$h .= '</a>';
				$h .= '</div>';
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * La case de la cagnotte, que la caisse montre quand le client de la vente en a une. Le solde vient du serveur au
	 * choix du client et ne se garde qu'en mémoire : choisi sans réseau, le client a une case grisée. Dans le menu d'un
	 * règlement (`update`), la cagnotte prend sa place. Elle se grise aussi quand il ne lui reste rien à régler : elle
	 * ne pose jamais de ligne à zéro, qui ne débiterait rien. Son solde se lit sous les cases (`getPaymentMethodDropdown()`).
	 */
	protected function getWalletTiles(\payment\Method $eMethod, string $for): string {

		$icon = \Asset::icon(\payment\MethodUi::getIcon($eMethod));

		$action = match($for) {
			'complete' => 'wallet',
			'charge' => 'walletCharge',
			'update' => 'walletUpdate',
		};

		$h = \main\DesignUi::getTileLink('a', $icon.encode($eMethod['name']).'<span>'.s("La cagnotte a besoin du réseau.").'</span>', 'hide', ['data-market-device-wallet-reason' => 'offline'], disabled: TRUE);
		$h .= \main\DesignUi::getTileLink('a', $icon.encode($eMethod['name']).'<span>'.s("Il ne reste rien à régler.").'</span>', 'hide', ['data-market-device-wallet-reason' => 'settled'], disabled: TRUE);
		$h .= \main\DesignUi::getTileLink('a', $icon.encode($eMethod['name']), 'hide', [
			'data-market-device-action' => $action,
			'data-method' => $eMethod['id']
		]);

		return $h;

	}

	protected function displaySaleItems(Sale $eSale, \Collection $cItemSale, \Collection $cItemMarket): string {

		$h = '<div id="market-item-sale" class="market-item-wrapper market-item-'.$eSale['preparationStatus'].'">';

			$familiesDisplayed = [];

			foreach($cItemMarket as $eItemMarket) {

				// L2 arbitrage D : une famille dont une seule variante est vendable aujourd'hui
				// reste une tuile ordinaire, comme au récapitulatif PDF (arbitrage C) — se
				// déplier sur une seule variante serait un geste pour rien.
				if($eItemMarket['familyCount'] > 1) {

					if(in_array($eItemMarket['familyId'], $familiesDisplayed, TRUE)) {
						continue;
					}

					$familiesDisplayed[] = $eItemMarket['familyId'];

					$h .= $this->getFamilyTile($eSale, $eItemMarket, $cItemSale);

					continue;

				}

				$h .= $this->getSaleItemWithMerchant($eSale, $eItemMarket, $cItemSale);

			}

		$h .= '</div>';

		return $h;

	}

	private function getSaleItemWithMerchant(Sale $eSale, Item $eItemMarket, \Collection $cItemSale, bool $familyOpenByDefault = FALSE): string {

		$eItemSale = $eItemMarket->getSoldIn($cItemSale);

		// La ligne vendue n'existe pas encore tant que rien n'a été saisi : la caisse en rend une à
		// la volée, et le barème est alors celui de l'article du marché, que la page a posé sur les
		// deux collections.
		$eItemMerchant = $eItemSale->empty() ? new Item([
			'id' => $eItemMarket['id'],
			'name' => $eItemMarket['name'],
			'unit' => $eItemMarket['unit'],
			'unitPrice' => $eItemMarket['unitPrice'],
			'unitPriceInitial' => $eItemMarket['unitPriceInitial'],
			'number' => NULL,
			'price' => NULL,
			'packaging' => NULL,
			'locked' => '',
			'priceSteps' => ItemUi::getPriceSteps($eItemMarket),
			'priceStepApplied' => FALSE,
		]) : $eItemSale;

		$h = $this->getSaleItem($eSale, $eItemMarket, $eItemSale, $familyOpenByDefault);
		$h .= new MerchantUi()->get('/selling/market:doUpdateSale', $eSale, $eItemMerchant, priceSteps: ItemUi::getPriceSteps($eItemMerchant));

		return $h;

	}

	/**
	 * Repliée, la tuile ne porte aucun prix quand les variantes n'en ont pas un commun : un prix
	 * qui ne serait celui d'aucune ligne vendable mentirait. En `priceMode` `SHARED`, le prix est
	 * réellement commun aux variantes, celui de la première rencontrée convient donc.
	 *
	 * `$hasSoldMember` décide l'état ouvert rendu par le serveur et porte `data-family-open-by-
	 * default`, que `SellingMarketFamily.restore()` ne lit qu'une fois par famille : semer l'état
	 * ouvert ne doit jamais reprendre la main sur une fermeture manuelle, ni sur un `doUpdateSale`
	 * suivant qui rendrait la même donnée à chaque fois.
	 */
	protected function getFamilyTile(Sale $eSale, Item $eItemMarket, \Collection $cItemSale): string {

		$eProductPrincipal = $eItemMarket['product']['variantOf'];

		$hasSoldMember = FALSE;

		foreach($eItemMarket['familyMembers'] as $eItemMarketVariant) {

			if(($cItemSale[$eItemMarketVariant['product']['id']] ?? new Item())->notEmpty()) {
				$hasSoldMember = TRUE;
				break;
			}

		}

		// Couleur dérivée du hash de la vignette de la mère, pas recopiée à la main : NULL si la
		// mère n'a pas de vignette, la classe accent est alors omise et le fond retombe sur le
		// repli CSS (`color-mix(in srgb, var(--primary) 80%, white)`).
		//
		// Deux proportions différentes pour la même variable CSS : une couleur de vignette
		// (sombre, proche du primaire) et le blanc du repli (loin du primaire) ne donnent pas le
		// même écart à pourcentage égal — la branche accent mélange à 60% de primaire, le repli
		// reste à 80%.
		$accent = new \media\ProductVignetteUi()->getColorByElement($eProductPrincipal);
		$class = 'market-item market-item-family'.($hasSoldMember ? ' market-item-family-open' : '').($accent !== NULL ? ' market-item-family-accent' : '');
		$style = ($accent !== NULL) ? ' style="--market-family-accent: '.$accent.'"' : '';
		$openByDefault = $hasSoldMember ? ' data-family-open-by-default="1"' : '';

		$h = '<div class="'.$class.'"'.$style.' data-family="'.$eItemMarket['familyId'].'"'.$openByDefault.' onclick="SellingMarketFamily.toggle(this)" onrender="SellingMarketFamily.restore(this)">';

			$h .= '<div class="market-item-product">';

				$h .= '<div>';

					$h .= '<h4 class="text-break">'.encode($eProductPrincipal['name']).'</h4>';

					$h .= '<div class="market-item-product-more">';
						if($eProductPrincipal['priceMode'] === \product\Product::SHARED) {
							$h .= \util\TextUi::money($eItemMarket['unitPrice']).' <span>'.\product\UnitUi::getBy($eItemMarket['unit'], short: TRUE).'</span>';
						} else {
							$h .= p("{value} variante", "{value} variantes", $eItemMarket['familyCount']);
						}
					$h .= '</div>';

				$h .= '</div>';

				if($eItemMarket['product']['vignette'] !== NULL) {
					$h .= \product\ProductUi::getVignette($eItemMarket['product'], '3rem');
				}

			$h .= '</div>';

			$h .= '<div class="market-item-family-chevron">'.\Asset::icon('chevron-right').'</div>';

		$h .= '</div>';

		foreach($eItemMarket['familyMembers'] as $eItemMarketVariant) {
			$h .= $this->getSaleItemWithMerchant($eSale, $eItemMarketVariant, $cItemSale, $hasSoldMember);
		}

		return $h;

	}

	public function getSaleItem(Sale $eSale, Item $eItemMarket, Item $eItemSale, bool $familyOpenByDefault = FALSE): string {

		$eItemReference = $eItemSale->empty() ? $eItemMarket : $eItemSale;

		// La tuile de l'appareil n'a jamais de ligne vendue : elle rend une fois ce que la ligne montrera, et ses gestes
		// sont ceux de la caisse de l'appareil
		$template = $eSale->isMarketDeviceTemplate();

		$locked = $eItemSale->empty() ? '' : $eItemSale['locked'];
		$onclick = ($eSale['preparationStatus'] === Sale::DRAFT) ? 'onclick="Merchant.show(this)"' : '';

		$crement = (
			$eSale['preparationStatus'] === Sale::DRAFT and
			$eItemMarket['locked'] !== Item::NUMBER and
			$eItemMarket['unit']->notEmpty() and
			$eItemMarket['unit']['approximate'] === FALSE
		);

		// « +1 » et « -1 » postent le pas et non la quantité visée : un autre écran a pu changer la ligne depuis, et le
		// serveur part de la quantité en base, prix et barème compris (MarketLib::stepSaleItem())
		$step = fn(int $value): string => '<a data-ajax="/selling/market:doStepSale" post-id="'.$eSale['id'].'" post-item="'.$eItemMarket['id'].'" post-step="'.$value.'" class="btn market-item-action" data-waiter="'.encode(\Asset::icon('hourglass')).'"><span>'.($value > 0 ? '+' : '-').'</span>1</a>';

		// Même couleur que la mère (cf. getFamilyTile()) : SellingMarketFamily.apply() bascule
		// mère et filles ensemble sur la même classe, elles doivent donc porter la même variable.
		$isFamilyChild = ($eItemMarket['familyCount'] > 1);
		$style = '';
		$accentClass = '';

		if($isFamilyChild) {

			$accent = new \media\ProductVignetteUi()->getColorByElement($eItemMarket['product']['variantOf']);

			if($accent !== NULL) {
				$style = ' style="--market-family-accent: '.$accent.'"';
				$accentClass = ' market-item-family-accent';
			}

		}

		$class = 'market-item '.($eItemSale->empty() ? '' : 'market-item-highlight').$accentClass;
		$familyChild = $isFamilyChild ? ' data-family-child="'.$eItemMarket['familyId'].'"'.($familyOpenByDefault ? '' : ' hidden') : '';

		$h = '<div class="'.$class.'"'.$style.' '.$onclick.' data-locked="'.$locked.'" data-item="'.$eItemReference['id'].'"'.$familyChild.'>';

			$more = \util\TextUi::money($eItemReference['unitPrice']).' <span>'.\product\UnitUi::getBy($eItemReference['unit'], short: TRUE).'</span>';
			if($eItemReference['unitPriceInitial'] !== NULL) {
				$more = '<span class="util-strikethrough font-sm">'.\util\TextUi::money($eItemReference['unitPriceInitial']).'</span> '.$more;
			}

			// La tuile de l'appareil porte les deux prix, celui de l'article, que la grille du client peut changer, et celui
			// de la ligne vendue, que la caisse écrit selon la vente en cours
			if($template) {
				$more = '<span data-market-device-tile-show="unsold">';
					$more .= '<span class="util-strikethrough font-sm" data-market-device-tile-show="article-discount" data-market-device-tile-text="article-unit-price-initial"></span> ';
					$more .= '<span data-market-device-tile-text="article-unit-price"></span> <span>'.\product\UnitUi::getBy($eItemReference['unit'], short: TRUE).'</span>';
				$more .= '</span>';
				$more .= '<span data-market-device-tile-show="sold">';
					$more .= '<span class="util-strikethrough font-sm" data-market-device-tile-show="discount" data-market-device-tile-text="unit-price-initial"></span> ';
					$more .= '<span data-market-device-tile-text="unit-price"></span> <span>'.\product\UnitUi::getBy($eItemReference['unit'], short: TRUE).'</span>';
				$more .= '</span>';
			}

			$h .= $this->getItemProduct($eItemMarket, $more);

			$h .= '<div class="market-item-text">';

				$h .= '<div class="market-item-actions">';
					$h .= '<div>';
						if($template) {
							if($crement) {
								$h .= '<a class="btn market-item-action" data-market-device-show="draft" data-market-device-tile-show="sold" data-market-device-action="step" data-delta="-1"><span>-</span>1</a>';
							}
						} else if(
							$crement and
							$eItemSale->notEmpty() and
							$eItemSale['number'] > 0
						) {

							$h .= $step(-1);

						}
					$h .= '</div>';
					if($template or $eItemSale->notEmpty()) {
						$h .= '<div class="market-item-sold"'.($template ? ' data-market-device-tile-show="sold"' : '').'>';
								$h .= '<div class="market-item-sold-number">';
									if($template) {
										$h .= '<span data-market-device-tile-text="number"></span>'.($eItemMarket['unit']->empty() ? '' : ' '.encode($eItemMarket['unit']['short']));
									} else {
										$h .= \product\UnitUi::getValue($eItemSale['number'], $eItemSale['unit'], TRUE);
									}
								$h .= '</div>';
								$h .= '<div class="market-item-sold-price">';
									$h .= '<div class="market-item-sold-icon">'.\Asset::icon('person-fill').'</div>';
									$h .= $template ? '<div data-market-device-tile-text="price"></div>' : '<div>'.\util\TextUi::money($eItemSale['price']).'</div>';
								$h .= '</div>';
						$h .= '</div>';
					}
					$h .= '<div>';
						if($crement and $template) {
							$h .= '<a class="btn market-item-action" data-market-device-show="draft" data-market-device-action="step" data-delta="1"><span>+</span>1</a>';
						} else if($crement) {
							$h .= $step(1);
						}
					$h .= '</div>';
				$h .= '</div>';

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	protected function getItemProduct(Item $eItem, string $more = ''): string {

		$eProduct = $eItem['product'];

		$h = '<div class="market-item-product">';

			$h .= '<div>';

				$h .= '<h4 class="text-break">';
					$h .= encode($eItem['name']);
				$h .= '</h4>';

				$h .= '<div class="market-item-product-more">'.$more.'</div>';

			$h .= '</div>';

			if($eProduct->notEmpty() and $eProduct['vignette'] !== NULL) {
				$h .= \product\ProductUi::getVignette($eProduct, '3rem');
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le panneau poste la liste des postes ouverts qu'il montre : la clôture constate ceux-là, et refuse s'il s'en est
	 * ouvert un autre entre l'affichage et le clic (Market::deviceOpen).
	 *
	 * Une vente en cours sans paiement restée sur un autre poste que celui de l'appareil retient la clôture
	 * (`$cMarketDeviceDraftHeld`, Market::draftsHeld) : l'appareil la prend d'abord. Le serveur ne sait pas quel
	 * appareil lit le panneau, qui rend donc ces ventes, la pesée et le bouton une fois par poste, et une fois pour
	 * l'appareil sans poste (MarketDeviceUi::getCloseFor()).
	 */
	public function close(Sale $eSale, \Collection $cSaleUnfinished, float $priceIncludingVat, int $marketSales, ?float $averageBasket, string $pointing, string $integration, \Collection $cMarketDevice, \Collection $cUserMarketDevice, array $cardsToVerify, bool $hasCorrectionRefused, int $setAsideUnreadable, \Collection $cMarketDeviceDraftSilent, \Collection $cMarketDeviceDraftHeld): \Panel {

		$h = '';

		$session = ($cMarketDevice->notEmpty() and $eSale->acceptMarketDeviceSession());

		// La clôture passe, mais ces ventes ne pourront plus entrer dans le marché : c'est une conséquence du geste, que
		// la pesée pose en tête des autres
		$alerts = [];

		if($setAsideUnreadable > 0) {
			$alerts[] = ['icon' => 'hourglass-split', 'alert' => TRUE, 'text' => p("<b>{value} vente sans réponse de SumUp</b> ne pourra plus être ajoutée au marché. Sa carte restera aux cartes à vérifier.", "<b>{value} ventes sans réponse de SumUp</b> ne pourront plus être ajoutées au marché. Leurs cartes resteront aux cartes à vérifier.", $setAsideUnreadable).' <a href="'.SaleUi::urlMarketPage($eSale, 'postes').'">'.s("Les traiter dans la page Postes de caisse").'</a>'];
		}

		if($hasCorrectionRefused) {
			$h .= \main\DesignUi::getCallout('info', s("Une correction refusée reste ouverte dans les ventes mises de côté. Regardez-la depuis les Postes de caisse avant de clôturer."));
		}

		// La clôture ne les arrête pas, mais c'est le dernier écran où les vendeurs sont encore là pour s'en souvenir
		if($cardsToVerify['count'] > 0) {
			$h .= new MarketDeviceUi()->getCards($cardsToVerify, FALSE);
		}

		if($cSaleUnfinished->notEmpty()) {
			$h .= $this->getCloseUnfinished($eSale, $cSaleUnfinished);
		}

		if($session and $cMarketDeviceDraftHeld->notEmpty()) {

			$h .= new MarketDeviceUi()->getCloseFor(new MarketDevice(), new MarketDeviceUi()->getCloseDrafts($eSale, $cMarketDeviceDraftHeld, $cMarketDeviceDraftSilent, FALSE));

			foreach($cMarketDevice as $eMarketDevice) {
				$h .= new MarketDeviceUi()->getCloseFor($eMarketDevice, new MarketDeviceUi()->getCloseDrafts($eSale, $eMarketDevice['cMarketDeviceDraftOther'], $cMarketDeviceDraftSilent, TRUE));
			}

		} else {
			$h .= new MarketDeviceUi()->getCloseDrafts($eSale, $cMarketDeviceDraftHeld, $cMarketDeviceDraftSilent, FALSE);
		}

		// Le poste de cet appareil se ferme avec la clôture, que ses ventes en cours retiennent
		if($session) {
			$h .= new MarketDeviceUi()->getDrafts(s("La caisse se clôture une fois ces ventes payées ou supprimées."));
		}

		$h .= '<h3>'.s("Récapitulatif").'</h3>';

		$h .= '<dl class="util-presentation util-presentation-2">';
			$h .= '<dt>'.s("Chiffre d'affaires").'</dt>';
			$h .= '<dd>'.\util\TextUi::money($priceIncludingVat).'</dd>';
			$h .= '<dt>'.s("Nombre de ventes").'</dt>';
			$h .= '<dd>'.$marketSales.'</dd>';
			if($averageBasket !== NULL) {
				$h .= '<dt>'.s("Panier moyen").'</dt>';
				$h .= '<dd>'.\util\TextUi::money($averageBasket, precision: 2).'</dd>';
			}
		$h .= '</dl>';

		if($cMarketDevice->notEmpty()) {
			$h .= new MarketDeviceUi()->getClose($eSale, $cMarketDevice, $cUserMarketDevice, $cMarketDeviceDraftHeld);
		}

		$h .= $this->getCloseSummary($eSale);
		$h .= $pointing;

		// L'appareil montre les blocs de son poste dès l'ouverture, depuis le pied du panneau, rendu après son corps
		// (Lime.Panel.paint()) : c'est le seul élément que chaque variante garde
		$footer = '<a onclick="Lime.Panel.closeLast()" class="btn btn-outline-primary"'.($session ? ' onrender="SellingMarketDevice.showClose(SellingMarketDevice.id)"' : '').'>'.s("Clôturer plus tard").'</a>';

		$form = new \util\FormUi();

		$waiter = ['data-waiter' => s("Clôture en cours...")];
		$submit = '';

		// Des ventes à terminer feraient refuser la clôture à tous : la liste du haut dit quoi faire d'abord
		$finished = $cSaleUnfinished->empty();

		if($finished and $session) {

			// Le poste de l'appareil qui clôture se ferme avec la clôture, après avoir envoyé ses ventes
			// (SellingMarketDevice.submitClose()) : chaque poste a sa pesée et son bouton, qui ne portent que sur les
			// autres, et l'appareil montre ceux du sien. Celui que les ventes d'un autre poste retiennent n'a ni l'une ni
			// l'autre
			if($cMarketDeviceDraftHeld->empty()) {
				$h .= new MarketDeviceUi()->getCloseFor(new MarketDevice(), new MarketDeviceUi()->getCloseWeigh($cMarketDevice->count(), $cUserMarketDevice, FALSE, $cMarketDeviceDraftSilent, $alerts));
				$submit .= $this->getCloseSubmit($form, new MarketDevice(), new MarketDeviceUi()->getCloseWithout($cMarketDevice->count(), $cUserMarketDevice, FALSE), $waiter);
			}

			foreach($cMarketDevice as $eMarketDevice) {

				if($eMarketDevice['cMarketDeviceDraftOther']->notEmpty()) {
					continue;
				}

				if($eMarketDevice['othersOpen'] === 0) {
					$h .= new MarketDeviceUi()->getCloseFor($eMarketDevice, $this->getCloseWeigh($integration, $alerts));
					$submit .= $this->getCloseSubmit($form, $eMarketDevice, s("Clôturer la caisse maintenant"), $waiter);
				} else {
					$h .= new MarketDeviceUi()->getCloseFor($eMarketDevice, new MarketDeviceUi()->getCloseWeigh($eMarketDevice['othersOpen'], $eMarketDevice['cUserOther'], TRUE, $cMarketDeviceDraftSilent, $alerts));
					$submit .= $this->getCloseSubmit($form, $eMarketDevice, new MarketDeviceUi()->getCloseWithout($eMarketDevice['othersOpen'], $eMarketDevice['cUserOther'], TRUE), $waiter);
				}

			}

		} else if($finished and $cMarketDeviceDraftHeld->empty()) {

			if($cMarketDevice->empty()) {
				$h .= $this->getCloseWeigh($integration, $alerts);
				$submit = $form->submit(s("Clôturer la caisse maintenant"), $waiter);
			} else {
				$h .= new MarketDeviceUi()->getCloseWeigh($cMarketDevice->count(), $cUserMarketDevice, FALSE, $cMarketDeviceDraftSilent, $alerts);
				$submit = $form->submit(new MarketDeviceUi()->getCloseWithout($cMarketDevice->count(), $cUserMarketDevice, FALSE), $waiter);
			}

		}

		// Aucun appareil ne pourrait clôturer : le panneau n'est pas un formulaire
		if($submit === '') {

			return new \Panel(
				id: 'panel-market-close',
				title: s("Clôturer la caisse"),
				body: $h,
				footer: $footer
			);

		}

		$hidden = $form->hidden('id', $eSale);
		// L'adresse d'où le panneau s'est ouvert, où la clôture ramène (sellingMarketOpened())
		$hidden .= $form->hidden('device', $eSale->acceptMarketDeviceSession());

		foreach($cMarketDevice as $eMarketDevice) {
			$hidden .= $form->hidden('marketDevices[]', $eMarketDevice);
		}

		return new \Panel(
			id: 'panel-market-close',
			title: s("Clôturer la caisse"),
			dialogOpen: $form->openAjax('/selling/market:doClose', ['class' => 'panel-dialog']),
			dialogClose: $form->close(),
			body: $hidden.$h,
			footer: $submit.' '.$footer
		);

	}

	/** La pesée d'une clôture qui ne laisse aucun poste ouvert, ouverte par les lignes d'alerte `$alerts`. */
	protected function getCloseWeigh(string $integration, array $alerts): string {

		return \main\DesignUi::getWeigh(
			'info',
			'lock',
			s("Clôturer la caisse"),
			match($integration) {
				\payment\TerminalLib::INTEGRATION_NONE => s("Vérifiez votre caisse, la clôture fige les données des transactions."),
				\payment\TerminalLib::INTEGRATION_REGISTER => s("Vérifiez votre caisse, la clôture fige les données des transactions pour les intégrer à votre cahier de caisse."),
				\payment\TerminalLib::INTEGRATION_ACCOUNTING => s("Vérifiez votre caisse, la clôture fige les données des transactions pour les intégrer à votre comptabilité."),
			},
			[
				...$alerts,
				['icon' => 'basket', 'text' => s("<b>Les ventes</b> de la caisse ne pourront plus être modifiées.")],
				['icon' => 'credit-card', 'text' => s("<b>Les moyens de paiement</b> des ventes ne pourront plus être modifiés.")]
			],
			[],
			FALSE
		);

	}

	/** Le bouton de la clôture pour l'appareil qui tient `$eMarketDevice` (MarketDeviceUi::getCloseFor()). */
	protected function getCloseSubmit(\util\FormUi $form, MarketDevice $eMarketDevice, string $label, array $attributes): string {

		return $form->submit($label, new MarketDeviceUi()->getCloseForAttributes($eMarketDevice, 'btn btn-primary') + $attributes);

	}

	protected function getCloseUnfinished(Sale $eSale, \Collection $cSaleUnfinished): string {

		$h = '<h3>'.s("Ventes à terminer").' '.\main\DesignUi::getCounter($cSaleUnfinished->count()).'</h3>';
		$h .= \main\DesignUi::getCallout('info', s("La caisse se clôture une fois ces ventes payées ou annulées."));

		$h .= '<div class="stick-xs">';
			$h .= '<table class="tr-even mb-2">';
				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th>'.s("Vendeur").'</th>';
						$h .= '<th>'.s("Vente").'</th>';
						$h .= '<th class="text-end">'.s("Montant").'</th>';
					$h .= '</tr>';
				$h .= '</thead>';
				$h .= '<tbody>';

					foreach($cSaleUnfinished as $eSaleUnfinished) {

						$h .= '<tr>';
							$h .= '<td>';
								$h .= '<div class="flex-align-center">';
									$h .= \user\UserUi::getVignette($eSaleUnfinished['createdBy'], '1.5rem');
									$h .= '<span>'.$eSaleUnfinished['createdBy']->getName().'</span>';
								$h .= '</div>';
							$h .= '</td>';
							$h .= '<td><a href="'.$this->getListUrl($eSale, $eSaleUnfinished).'">'.$this->getListLabel($eSaleUnfinished).'</a></td>';
							$h .= '<td class="text-end">'.\util\TextUi::money($eSaleUnfinished['priceIncludingVat']).'</td>';
						$h .= '</tr>';

					}

				$h .= '</tbody>';
			$h .= '</table>';
		$h .= '</div>';

		return $h;

	}

	public function getCloseSummary(Sale $eSale): string {

		$h = '<div id="market-close-summary">';
			$h .= new \selling\SaleUi()->getMarketSummary($eSale, ['register']);
		$h .= '</div>';

		return $h;

	}

	public function ticketFilename(Sale $eSaleMarket): string {

		return s("ticket-de-caisse-vente-{value}", $eSaleMarket['document'] ?? $eSaleMarket['id']);

	}

	public function getTicketForm(Sale $eSaleMarket): \Panel {

		$form = new \util\FormUi();

		$h = $form->hidden('id', $eSaleMarket['id']);

		$h .= $this->getTicketWeigh();

		$h .= $form->group(
			label: s("E-mail du client"),
			content: $form->email('email', $eSaleMarket['customer']->empty() ? '' : ($eSaleMarket['customer']['email'] ?? '')),
		);

		return new \Panel(
			id: 'panel-sale-send-ticket',
			title: s("Envoyer le ticket de caisse par e-mail"),
			dialogOpen: $form->openAjax('/selling/market:doSendTicket', ['class' => 'panel-dialog']),
			dialogClose: $form->close(),
			body: $h,
			footer: $form->submit(s("Envoyer"), ['data-waiter' => s("Envoi en cours...")])
		);
	}

	private function getTicketWeigh(): string {

		return \main\DesignUi::getWeigh(
			'info',
			'envelope',
			s("Envoyer le ticket de caisse au client"),
			NULL,
			[
				['icon' => 'lock', 'text' => s("<b>La vente</b> sera clôturée et ne pourra plus être modifiée.")]
			],
			[],
			FALSE
		);

	}

	/**
	 * Le panneau d'envoi du ticket par e-mail, en gabarit, que le poste de caisse ouvre sans réseau (lot ticket-differe)
	 * et dont il intercepte l'envoi : la demande se garde sur l'appareil et part quand la vente est reçue. Quand le
	 * client de la vente a une adresse, le panneau propose de lui envoyer, sans l'adresse, que l'appareil n'a pas.
	 */
	public function getTicketEmailTemplate(): string {

		$form = new \util\FormUi();

		$h = '<template data-market-device-template="ticket-email" '.attr('data-market-device-title', s("Envoyer le ticket de caisse par e-mail")).' '.attr('data-market-device-dialog-open', $form->openAjax('/selling/market:doSendTicket', ['class' => 'panel-dialog'])).' '.attr('data-market-device-dialog-close', $form->close()).' '.attr('data-market-device-footer', $form->submit(s("Envoyer"))).'>';

			$h .= $this->getTicketWeigh();

			$h .= '<div data-market-device-ticket-email-customer>';
				$h .= $form->group(
					label: s("Envoyer à"),
					content: '<b data-market-device-text="customerName"></b><a class="btn btn-sm btn-outline-primary ml-1" data-market-device-action="ticketEmailOther">'.s("Autre adresse").'</a>'
				);
			$h .= '</div>';

			$h .= '<div data-market-device-ticket-email-address>';
				$h .= $form->group(
					label: s("E-mail du client"),
					content: $form->email('email')
				);
			$h .= '</div>';

		$h .= '</template>';

		return $h;

	}

	public function getTicketPrint(Sale $eSale, string $size, bool $isDuplicate): string {

		$h = $this->getTicketContent($eSale, $size, $isDuplicate);

		$h .= '<script>window.addEventListener("load", function() { window.print(); });</script>';

		return $h;

	}

	/**
	 * Le ticket d'une vente, rendu pour l'impression en ligne, le PDF de l'e-mail et `remote('pdf')`. « Ticket n° » ne
	 * nomme que le numéro du document. Une vente de l'appareil porte aussi le numéro de son poste et celui que l'appareil
	 * lui a donné, écrits comme sur le ticket qu'il imprime sans réseau, et l'heure de son paiement sur l'appareil : tous
	 * les tickets d'une même vente se ressemblent ainsi, de l'original au duplicata. Celui d'une vente reprise reprend le
	 * numéro de sa mise de côté, que la page pose sur la vente (`eMarketDeviceSetAside`).
	 */
	public function getTicketContent(Sale $eSale, string $size, bool $isDuplicate): string {

		\Asset::css('selling', 'pdf.css');

		$eStructure = $eSale['structure'];

		$h = \main\PdfUi::getPage(NULL, size: 'portrait');
		$h .= '<div class="pdf-ticket pdf-ticket-'.encode($size).'">';

			// Le verrou n'est posé sur la vente que par l'impression en ligne, que le navigateur imprime lui-même ; le PDF
			// reçoit sa marque du générateur, et la porterait deux fois.
			$h .= PdfUi::getWatermark($eStructure, $eSale['cutOff'] ?? FALSE);

			$h .= $this->getTicketHeader($eStructure, $eSale['hasVat']);

			if($isDuplicate) {
				$h .= '<div class="pdf-ticket-duplicate">'.s("Duplicata").'</div>';
			}

			$h .= '<div class="pdf-ticket-separator"></div>';

			if($eSale['marketDevice']->notEmpty()) {

				$h .= '<div class="pdf-ticket-meta">';
					$h .= '<span>'.s("Ticket n°{value}", $eSale['document'] ?? $eSale['id']).'</span>';
					$h .= '<span>'.\util\DateUi::numeric($eSale['marketSoldAt'], \util\DateUi::DATE_HOUR_MINUTE).'</span>';
				$h .= '</div>';
				$h .= '<div class="pdf-ticket-meta">';
					$h .= '<span>'.$this->getDeviceNumber($eSale, $eSale['eMarketDeviceSetAside']).'</span>';
				$h .= '</div>';

			} else {

				$h .= '<div class="pdf-ticket-meta">';
					$h .= '<span>'.s("Ticket n°{value}", $eSale['document'] ?? $eSale['id']).'</span>';
					$h .= '<span>'.\util\DateUi::numeric($eSale['statusAt'] ?? $eSale['createdAt'], \util\DateUi::DATE_HOUR_MINUTE).'</span>';
				$h .= '</div>';

			}

			$h .= '<div class="pdf-ticket-separator"></div>';

			$h .= '<div class="pdf-ticket-items">';

				foreach($eSale['cItem'] as $eItem) {
					$h .= $this->getTicketItem(
						encode($eItem['name']),
						\product\UnitUi::getValue($eItem['number'], $eItem['unit'], TRUE).' × '.\util\TextUi::money($eItem['unitPrice']),
						\util\TextUi::money($eItem['price'])
					);
				}

			$h .= '</div>';

			$h .= '<div class="pdf-ticket-separator"></div>';

			$h .= '<div class="pdf-ticket-totals">';

				if($eSale['hasVat']) {

					$h .= $this->getTicketTotal(s("Total HT"), \util\TextUi::money($eSale['priceExcludingVat']));

					foreach($eSale['vatByRate'] as $vatByRate) {
						$h .= $this->getTicketVat($vatByRate['vatRate'], \util\TextUi::money($vatByRate['vat']));
					}

				}

				$h .= $this->getTicketTotal(s("Total TTC"), \util\TextUi::money($eSale['priceIncludingVat']), 'pdf-ticket-total-main');

			$h .= '</div>';

			$h .= $this->getTicketFooter();

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le ticket que l'appareil imprime sans réseau (SellingMarketDeviceTicket), rendu une fois sur l'écran de la caisse :
	 * le même que getTicketContent(), avec l'en-tête de la structure, la largeur du rouleau et les libellés, mais dont
	 * chaque valeur de la vente est un champ vide (`data-market-device-ticket`) que l'appareil remplit en texte. Les lignes
	 * d'articles et de TVA sont des gabarits à cloner, et le nom et l'unité de chaque article du marché sont posés à part,
	 * l'appareil ne sachant pas formater une unité. Ce ticket ne porte jamais « Ticket n° », réservé au numéro du
	 * document que seul le serveur donne.
	 */
	public function getTicketTemplate(Sale $eSaleTemplate, \Collection $cItemMarket): string {

		$eStructure = $eSaleTemplate['structure'];
		$size = $eStructure->conf(Configuration::class)['marketReceiptRollSize'];

		$field = fn(string $name, string $tag = 'span', string $class = '') => '<'.$tag.($class === '' ? '' : ' class="'.$class.'"').' data-market-device-ticket="'.$name.'"></'.$tag.'>';

		// La forme de la date que getTicketContent() écrit, dans la langue de la page, où l'appareil remplace chaque marque
		$soldAtFormat = strtr(\util\DateUi::numeric('2001-02-03 04:05', \util\DateUi::DATE_HOUR_MINUTE), [
			'2001' => '{Y}',
			'02' => '{m}',
			'03' => '{d}',
			'04' => '{H}',
			'05' => '{i}',
		]);

		$h = '<template data-market-device-template="ticket" '.attr('data-market-device-ticket-css', \Asset::getCssPath('selling', 'pdf.css')).'>';

			$h .= '<div class="pdf-ticket pdf-ticket-'.encode($size).'">';

				$h .= PdfUi::getWatermark($eStructure, $eSaleTemplate['cutOff'] ?? FALSE);

				$h .= $this->getTicketHeader($eStructure, $eSaleTemplate['hasVat']);

				// `hidden` et non `.hide` : l'impression ne charge que la feuille des tickets
				$h .= '<div class="pdf-ticket-duplicate" data-market-device-ticket="duplicate" hidden>'.s("Duplicata").'</div>';

				$h .= '<div class="pdf-ticket-separator"></div>';

				$h .= '<div class="pdf-ticket-meta">';
					$h .= '<span>'.s("Caisse {poste} · n°{sequence}", ['poste' => $field('poste'), 'sequence' => $field('sequence')]).'</span>';
					$h .= '<span data-market-device-ticket="soldAt" '.attr('data-market-device-ticket-format', $soldAtFormat).'></span>';
				$h .= '</div>';

				$h .= '<div class="pdf-ticket-separator"></div>';

				$h .= $field('items', 'div', 'pdf-ticket-items');
				$h .= '<template data-market-device-ticket-item>'.$this->getTicketItem($field('name'), $field('quantity'), $field('price')).'</template>';

				foreach($cItemMarket as $eItemMarket) {
					$h .= '<span hidden data-market-device-ticket-article="'.$eItemMarket['id'].'" '.attr('data-name', $eItemMarket['name']).' '.attr('data-unit', \product\UnitUi::getSingular($eItemMarket['unit'], TRUE, FALSE)).'></span>';
				}

				$h .= '<div class="pdf-ticket-separator"></div>';

				$h .= '<div class="pdf-ticket-totals">';

					if($eSaleTemplate['hasVat']) {
						$h .= $this->getTicketTotal(s("Total HT"), $field('excludingVat'));
						$h .= $field('vat', 'div');
						$h .= '<template data-market-device-ticket-vat>'.$this->getTicketVat($field('rate'), $field('amount')).'</template>';
					}

					$h .= $this->getTicketTotal(s("Total TTC"), $field('includingVat'), 'pdf-ticket-total-main');

				$h .= '</div>';

				$h .= $this->getTicketFooter();

			$h .= '</div>';

		$h .= '</template>';

		return $h;

	}

	protected function getTicketHeader(\structure\Structure $eStructure, bool $hasVat): string {

		$h = '<div class="pdf-ticket-header">';
			$h .= '<div class="pdf-ticket-structure-name">'.encode($eStructure['legalName'] ?: $eStructure['name']).'</div>';
			if($eStructure->hasLegalAddress()) {
				$h .= '<div class="pdf-ticket-address">'.$eStructure->getLegalAddress('html').'</div>';
			}
			if($eStructure['siret']) {
				$h .= '<div class="pdf-ticket-siret">'.s("SIRET : {value}", encode($eStructure['siret'])).'</div>';
			}
			if($hasVat and $eStructure->conf()['vatNumber']) {
				$h .= '<div class="pdf-ticket-vat-number">'.s("TVA : {value}", encode($eStructure->conf()['vatNumber'])).'</div>';
			}
		$h .= '</div>';

		return $h;

	}

	protected function getTicketItem(string $name, string $quantity, string $price): string {

		$h = '<div class="pdf-ticket-item">';
			$h .= '<div class="pdf-ticket-item-name">'.$name.'</div>';
			$h .= '<div class="pdf-ticket-item-detail">';
				$h .= '<span class="pdf-ticket-item-quantity">'.$quantity.'</span>';
				$h .= '<span class="pdf-ticket-item-price">'.$price.'</span>';
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	protected function getTicketTotal(string $label, string $value, string $class = ''): string {
		return '<div class="pdf-ticket-total-line'.($class === '' ? '' : ' '.$class).'"><span>'.$label.'</span><span>'.$value.'</span></div>';
	}

	protected function getTicketVat(string $vatRate, string $vat): string {
		return '<div class="pdf-ticket-total-line pdf-ticket-total-detail"><span>'.s("dont TVA à {vatRate}%", ['vatRate' => $vatRate]).'</span><span>'.$vat.'</span></div>';
	}

	protected function getTicketFooter(): string {

		$h = '<div class="pdf-ticket-separator"></div>';
		$h .= '<div class="pdf-ticket-footer">'.s("Merci de votre visite !").'</div>';

		return $h;

	}

	protected function getByGroup(Sale $eSaleMarket, \Collection $cItemMarket, \Closure $closure, bool $isTemplate = FALSE): string {

		$eStructure = $eSaleMarket['structure'];

		switch($eStructure->conf(Configuration::class)['marketSaleGroup']) {

			case Configuration::CATEGORY :

				$eSaleMarket->expects(['cCategory']);

				$cCategory = $eSaleMarket['cCategory'];
				$ccItem = $cItemMarket->reindex(function($eItem) {

					if($eItem['product']->empty()) {
						return NULL;
					} else {
						return $eItem['product']['category']->empty() ?
							NULL :
							$eItem['product']['category']['id'];
					}

				});

				$ccItem->uksort(function($category1, $category2) use ($cCategory) {

					$position1 = $category1 ? $cCategory[$category1]['position'] : 0;
					$position2 = $category2 ? $cCategory[$category2]['position'] : 0;

					return ($position1 <=> $position2);

				});

				if($ccItem->count() === 1) {
					return $closure($cItemMarket);
				} else {

					// Sur l'appareil, les catégories se rangent sur plusieurs rangs (planche R16, K2) : au-delà de huit, la barre
					// prendrait trop de hauteur pour rester collée dépliée au-dessus des articles, elle ne s'y colle que repliée
					// sur son bouton. Le témoin qui la précède dit quand elle se colle (SellingMarketCategoryFold.watch()).
					if($isTemplate) {

						$wrap = ($ccItem->count() > 8);

						$h = '<div class="market-item-group-wrapper'.($wrap ? ' market-categories-wrap' : '').'" onrender="SellingMarketCategoryFold.observe(this)">';
						$h .= $wrap ? '<div class="market-categories-sentinel"></div>' : '';
						$h .= new \catalog\OfferUi()->getMenuByCategories($cCategory, $ccItem, showUncategorized: TRUE, size: '1.75rem');

					} else {
						$h = '<div class="market-item-group-wrapper" onrender="SellingMarketCategoryFold.observe(this)">';
						$h .= new \catalog\OfferUi()->getMenuByCategories($cCategory, $ccItem, showUncategorized: TRUE);
					}

						foreach($ccItem as $category => $cItem) {

							$h .= '<div class="market-item-group shop-menu-element" data-menu="category-'.$category.'">';

								if($category !== '') {

									$eCategory = $cCategory[$category];

									$h .= '<h3>';
										$h .= \product\CategoryUi::getVignette($eCategory, '1.5rem').' '.encode($eCategory['name']);
									$h .= '</h3>';

								}

								$h .= $closure($cItem);

							$h .= '</div>';

						}

					$h .= '</div>';

				}

				return $h;

			case NULL :
				return $closure($cItemMarket);

		}

	}

	protected function getCircle(Sale $eSale): string {
		return $this->getCircleIcon($eSale['preparationStatus']);
	}

	protected function getCircleIcon(string $preparationStatus): string {

		return match($preparationStatus) {
			\selling\Sale::DRAFT => \Asset::icon('circle-fill', ['class' => 'color-todo']),
			\selling\Sale::DELIVERED => \Asset::icon('circle-fill', ['class' => 'color-success']),
			\selling\Sale::CANCELED => \Asset::icon('circle-fill', ['class' => 'color-muted'])
		};

	}

	protected function getStatus(Sale $eSale): string {

		return match($eSale['preparationStatus']) {
			\selling\Sale::DRAFT => s("En cours"),
			\selling\Sale::DELIVERED => s("Terminée"),
			\selling\Sale::CANCELED => s("Annulée")
		};

	}

}
?>
