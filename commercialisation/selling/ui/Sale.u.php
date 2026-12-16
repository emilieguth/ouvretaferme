<?php
namespace selling;

class SaleUi {

	public function __construct() {

		\Asset::css('selling', 'sale.css');
		\Asset::js('selling', 'sale.js');

	}

	public static function url(Sale $eSale): string {

		$eSale->expects(['id']);

		return '/vente/'.$eSale['id'];

	}

	public static function link(Sale $eSale, bool $newTab = FALSE, string $content = 'id', string $size = 'btn-sm'): string {

		$h = '<a href="'.self::url($eSale).'" class="btn '.$size.' btn-outline-number" '.($newTab ? 'target="_blank"' : '').'>';
			$h .= match($content) {
				'id' => $eSale['document'],
				'name' => self::getName($eSale)
			};
		$h .= '</a>';

		return $h;

	}

	public static function urlMarket(Sale $eSale): string {

		$eSale->expects(['id']);

		return self::url($eSale).'/marche';

	}

	/** L'écran de la caisse sur l'appareil, à l'adresse que le service worker de la caisse rouvre sans réseau. */
	public static function urlMarketDevice(Sale $eSale): string {

		$eSale->expects(['id']);

		return '/caisse/'.$eSale['id'].'/';

	}

	/**
	 * Une page de la caisse, à l'adresse de la caisse que tient le marché : sur l'appareil, sous `/caisse/{id}/`, la portée du service
	 * worker qui la rouvre sans réseau, sinon sous l'écran de la vente. `$page` vide nomme l'accueil de la caisse.
	 */
	public static function urlMarketPage(Sale $eSale, string $page = ''): string {

		if($eSale->acceptMarketDeviceSession()) {
			return self::urlMarketDevice($eSale).$page;
		}

		return self::urlMarket($eSale).(($page === '') ? '' : '/'.$page);

	}

	public static function getName(Sale $eSale): string {

		$eSale->expects(['id', 'profile', 'priceExcludingVat', 'preparationStatus', 'compositionEndAt']);

		if($eSale->isComposition()) {
			return s("Composition du {value}", \util\DateUi::numeric($eSale['deliveredAt']));
		} else if($eSale->isPurchase()) {
			if($eSale['priceExcludingVat'] < 0) {
				return s("Avoir sur achat n°{value}", $eSale['document']);
			} else {
				return s("Achat n°{value}", $eSale['document']);
			}
		} else {
			if($eSale['priceExcludingVat'] < 0) {
				return s("Avoir sur vente n°{value}", $eSale['document']);
			} else {
				return s("Vente n°{value}", $eSale['document']);
			}
		}

	}

	public static function getTaxes(string $taxes): string {

		return match($taxes) {
			Sale::INCLUDING => s("TTC"),
			Sale::EXCLUDING => s("HT"),
		};

	}

	// Avec `$absolute`, le montant s'écrit sans son signe, pour l'en-tête d'un avoir, qui le nomme déjà
	public static function getTotal(Sale|Invoice $eSale, bool $displayIncludingTaxes = TRUE, bool $absolute = FALSE): string {

		if($eSale['taxes'] === Sale::INCLUDING) {
			$taxes = $displayIncludingTaxes ? ' <span class="util-annotation">'.$eSale->getTaxes().'</span>' : '';
		} else {
			$taxes = ' <span class="util-annotation">'.$eSale->getTaxes().'</span>';
		}

		$price = match($eSale['taxes']) {
			Sale::EXCLUDING => $eSale['priceExcludingVat'],
			Sale::INCLUDING => $eSale['priceIncludingVat']
		};

		if($price === NULL) {
			return '';
		}

		return \util\TextUi::money($absolute ? abs($price) : $price).$taxes;

	}

	public static function getAverage(Sale $eSale, bool $displayIncludingTaxes = TRUE): string {

		if($eSale['marketSales'] > 0) {

			if($eSale['taxes'] === Sale::INCLUDING) {
				$taxes = $displayIncludingTaxes ? ' <span class="util-annotation">'.$eSale->getTaxes().'</span>' : '';
			} else {
				$taxes = ' <span class="util-annotation">'.$eSale->getTaxes().'</span>';
			}

			return match($eSale['taxes']) {
				Sale::EXCLUDING => $eSale['priceExcludingVat'] ? \util\TextUi::money($eSale['priceExcludingVat'] / $eSale['marketSales'], precision: 0).$taxes : '',
				Sale::INCLUDING => $eSale['priceIncludingVat'] ? \util\TextUi::money($eSale['priceIncludingVat'] / $eSale['marketSales'], precision: 0).$taxes : ''
			};

		} else {
			return '';
		}

	}

	public static function getIncludingTaxesTotal(Sale|Invoice|\invoicing\Invoicing $eSale): string {

		return $eSale['priceIncludingVat'] ? \util\TextUi::money($eSale['priceIncludingVat']).' <span class="util-annotation">'.SaleUi::p('taxes')->values[Sale::INCLUDING].'</span>' : '-';

	}

	public static function getPanelHeader(Sale $eSale): string {

		return self::getName($eSale);

	}

	/**
	 * La recherche de la liste des ventes, dans sa tête. Ses critères sont les paramètres que les liens de l'accueil
	 * posent aussi (`coming`, `delivered`, `deliveredAt`), relus tels quels.
	 */
	public function getSalesOmnibox(\structure\Structure $eStructure, \Search $search, \Collection $cPaymentMethod, bool $hasContracts, string $url, int $count): string {

		return \main\OmniboxUi::getFromSearch(
			$search,
			self::getSalesSearchFields($eStructure, $search, $cPaymentMethod, $hasContracts),
			$url,
			placeholder: s("Numéro, client, état, date..."),
			count: p("{value} vente", "{value} ventes", $count)
		);

	}

	/**
	 * `$hasContracts` dit que la structure tient des abonnements : la recherche propose alors Soldée, la souscription que
	 * ses avoirs soldent (`SaleLib::SEARCH_SETTLED`), juste après Payé comme dans la liste des factures.
	 */
	public static function getSalesSearchFields(\structure\Structure $eStructure, \Search $search, \Collection $cPaymentMethod, bool $hasContracts): array {

		$statuses = SaleUi::p('preparationStatus')->values;
		unset($statuses[Sale::BASKET], $statuses[Sale::SELLING]);

		$paymentMethods = $cPaymentMethod->makeArray(function($ePaymentMethod, &$key) {
			$key = $ePaymentMethod['id'];
			return $ePaymentMethod['name'];
		});
		$paymentMethods[-1] = s("Sans mode de règlement");

		$paymentMethodIcons = $cPaymentMethod->makeArray(function($ePaymentMethod, &$key) {
			$key = $ePaymentMethod['id'];
			return \payment\MethodUi::getIcon($ePaymentMethod);
		});
		$paymentMethodIcons[-1] = 'slash-circle';

		// Le règlement se choisit en six réponses, sept avec Soldée. À payer réunit ce qui attend encore un règlement, commencé ou
		// échoué compris (`SaleLib::SEARCH_TO_PAY`), et Remboursé et À rembourser lui répondent pour les avoirs, du mot
		// que la colonne Règlement leur donne. Les trois valeurs qu'À payer réunit restent lisibles dans une adresse
		// gardée, qui garde son résultat, mais ne se proposent plus.
		$paymentStatusLabels = self::p('paymentStatus')->values;

		$paymentStatuses = [
			Sale::PAID => $paymentStatusLabels[Sale::PAID],
		];

		if($hasContracts) {
			$paymentStatuses[SaleLib::SEARCH_SETTLED] = \payment\PaymentTransactionUi::getPaymentStatusLabel(Sale::SETTLED, isRefund: FALSE);
		}

		$paymentStatuses += [
			SaleLib::SEARCH_TO_PAY => s("À payer"),
			SaleLib::SEARCH_REFUNDED => \payment\PaymentTransactionUi::getPaymentStatusLabel(Sale::PAID, isRefund: TRUE),
			SaleLib::SEARCH_TO_REFUND => \payment\PaymentTransactionUi::getPaymentStatusLabel(Sale::NOT_PAID, isRefund: TRUE),
			Sale::OVERPAID => $paymentStatusLabels[Sale::OVERPAID],
			Sale::NEVER_PAID => $paymentStatusLabels[Sale::NEVER_PAID],
		];

		// Les fenêtres des ventes à venir de l'accueil, dont le pied ouvre cette liste (L152), et celle de
		// l'adresse quand elle n'en est pas : elle garde son libellé au lieu de la phrase neutre.
		$comingDays = \planning\PlanningSetting::SALES_DAYS;

		if($search->get('coming') !== NULL and in_array($search->get('coming'), $comingDays, TRUE) === FALSE) {
			$comingDays[] = $search->get('coming');
			sort($comingDays);
		}

		// Même règle pour la fenêtre des brouillons de l'accueil (L156), dont les 30 jours sont ceux que
		// l'accueil compte, entre une semaine et un trimestre.
		$deliveredDays = [7, 30, 90];

		if($search->get('delivered') !== NULL and in_array($search->get('delivered'), $deliveredDays, TRUE) === FALSE) {
			$deliveredDays[] = $search->get('delivered');
			sort($deliveredDays);
		}

		return [
			// Le numéro d'abord : un nombre tapé cherche une vente plus souvent qu'un client, et Entrée prend la première ligne.
			['name' => 'document', 'group' => s("Numéro"), 'text' => s("Vente n° {value}", '{value}'), 'pattern' => '^[0-9]+$'],
			['name' => 'customerName', 'group' => s("Client"), 'text' => s("Clients nommés {value}", '{value}')],
			[
				'name' => 'preparationStatus',
				'group' => s("État"),
				'values' => $statuses,
				'tints' => array_combine(array_keys($statuses), array_map(self::getStatusTint(...), array_keys($statuses))),
				'chips' => TRUE,
			],
			[
				'name' => 'paymentStatus',
				'group' => s("Règlement"),
				'values' => $paymentStatuses,
				'tints' => [
					Sale::PAID => \payment\PaymentTransactionUi::getPaymentStatusTint(Sale::PAID),
					SaleLib::SEARCH_SETTLED => \payment\PaymentTransactionUi::getPaymentStatusTint(Sale::SETTLED),
					SaleLib::SEARCH_TO_PAY => \payment\PaymentTransactionUi::getPaymentStatusTint(Sale::NOT_PAID),
					SaleLib::SEARCH_REFUNDED => \payment\PaymentTransactionUi::getPaymentStatusTint(Sale::PAID),
					SaleLib::SEARCH_TO_REFUND => \payment\PaymentTransactionUi::getPaymentStatusTint(Sale::NOT_PAID),
					Sale::OVERPAID => \payment\PaymentTransactionUi::getPaymentStatusTint(Sale::OVERPAID),
					Sale::NEVER_PAID => \payment\PaymentTransactionUi::getPaymentStatusTint(Sale::NEVER_PAID),
				],
				// Soldée gardée dans une adresse filtre encore là où la recherche ne la propose pas : son jeton la nomme
				'format' => fn(string $value) => match($value) {
					Sale::NOT_PAID, Sale::PARTIAL_PAID, Sale::FAILED => $paymentStatusLabels[$value],
					SaleLib::SEARCH_SETTLED => \payment\PaymentTransactionUi::getPaymentStatusLabel(Sale::SETTLED, isRefund: FALSE),
					default => NULL
				},
				'chips' => TRUE,
			],
			['name' => 'paymentMethod', 'group' => s("Mode de règlement"), 'values' => $paymentMethods, 'icons' => $paymentMethodIcons, 'chips' => TRUE],
			// Le mois d'un règlement, et non celui de la livraison : une vente réglée sur deux mois sort dans chacun.
			self::getSearchMonthField($eStructure, fn(string $month) => s("Payées en {value}", $month), 'paidAt', s("Date de règlement")),
			// L'accueil filtre aussi sur un jour, qu'aucun mois ne nomme : `format` le dit.
			self::getSearchMonthField($eStructure, fn(string $month) => s("Livrées en {value}", $month)) + [
				'format' => fn(string $value) => (preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/', $value, $match) === 1 and checkdate((int)$match[2], (int)$match[3], (int)$match[1])) ? s("Livrées le {value}", \util\DateUi::numeric($value, \util\DateUi::DATE)) : NULL,
			],
			[
				'name' => 'delivered',
				'group' => s("Livraison depuis"),
				'values' => array_combine($deliveredDays, array_map(fn(int $days) => p("{value} jour", "{value} jours", $days), $deliveredDays)),
				'tokens' => array_combine($deliveredDays, array_map(fn(int $days) => p("Livrées depuis {value} jour", "Livrées depuis {value} jours", $days), $deliveredDays)),
				'chips' => TRUE,
				'rail' => TRUE,
			],
			[
				'name' => 'late',
				'group' => s("Retard de livraison"),
				'values' => [1 => p("Hier", "{value} derniers jours", SellingSetting::LATE_DELIVERY_DAYS)],
				'tokens' => [1 => s("En retard de livraison")],
				'chips' => TRUE,
			],
			[
				'name' => 'coming',
				'group' => s("À livrer d'ici"),
				'values' => array_combine($comingDays, array_map(\planning\TaskWeekUi::getSalesDaysLabel(...), $comingDays)),
				'tokens' => array_combine($comingDays, array_map(fn(int $days) => ($days === 0) ? s("À livrer aujourd'hui") : p("À livrer d'ici {value} jour", "À livrer d'ici {value} jours", $days), $comingDays)),
				'chips' => TRUE,
				'rail' => TRUE,
			],
		];

	}

	/**
	 * Un critère en mois d'une liste de ventes, `deliveredAt` par défaut : le mois suivant, le mois courant et les trois précédents
	 * en pastilles de calendrier, les autres par le sélecteur de mois (`monthsShown`) ou par leur nom tapé. `$token`
	 * nomme le jeton d'un mois, que son libellé seul ne rattache pas à la liste. `$name` et `$group` nomment un autre
	 * critère, comme le mois de règlement.
	 */
	protected static function getSearchMonthField(\structure\Structure $eStructure, \Closure $token, string $name = 'deliveredAt', ?string $group = NULL): array {

		[$months, $calendar, $shown] = self::getSearchMonths($eStructure);

		return [
			'name' => $name,
			'group' => $group ?? s("Date"),
			'values' => $months,
			'tokens' => array_map($token, $months),
			'calendar' => $calendar,
			'chips' => TRUE,
			'monthsShown' => $shown,
		];

	}

	/**
	 * Les mois qu'une recherche par date sait nommer, de janvier de l'année où la structure a commencé à trois mois
	 * devant, les plus proches d'abord : `[mois => libellé]`, puis `[mois => [mois court, année]]` pour la pastille de
	 * calendrier, puis les cinq qu'elle montre en pastilles, du mois suivant aux trois mois qui précèdent le mois courant.
	 * Tirés de la date de création seule, sans lire la base : la liste des ventes et celle des factures en proposent
	 * autant, qu'un mois ait des lignes ou non.
	 */
	public static function getSearchMonths(\structure\Structure $eStructure): array {

		$months = [];
		// Compté depuis le premier du mois : un 30 novembre plus trois mois tomberait le 2 mars, un mois de trop.
		$current = substr(\Clock::date(), 0, 7).'-01';
		$last = date('Y-m', strtotime($current.' +3 months'));

		for($month = substr($eStructure['createdAt'], 0, 4).'-01'; $month <= $last; $month = date('Y-m', strtotime($month.'-01 +1 month'))) {
			$months[$month] = \util\DateUi::textual($month.'-01', \util\DateUi::MONTH_YEAR);
		}

		$months = array_reverse($months, TRUE);

		$calendar = [];

		foreach(array_keys($months) as $month) {
			$calendar[$month] = [\util\DateUi::getMonthName((int)substr($month, 5, 2), type: 'short'), substr($month, 0, 4)];
		}

		$shown = [];

		foreach([1, 0, -1, -2, -3] as $shift) {

			$month = date('Y-m', strtotime($current.' '.sprintf('%+d', $shift).' months'));

			if(isset($months[$month])) {
				$shown[] = $month;
			}

		}

		return [$months, $calendar, $shown];

	}

	/**
	 * La recherche de la liste des achats, dans sa tête, sous les noms que la page lit et que des adresses gardées
	 * portent encore.
	 */
	public function getPurchasesOmnibox(\structure\Structure $eStructure, \Search $search, string $url, int $count): string {

		return \main\OmniboxUi::getFromSearch(
			$search,
			self::getPurchasesSearchFields($eStructure),
			$url,
			placeholder: s("Numéro, client, date..."),
			count: p("{value} achat", "{value} achats", $count)
		);

	}

	public static function getPurchasesSearchFields(\structure\Structure $eStructure): array {

		return [
			['name' => 'document', 'group' => s("Numéro"), 'text' => s("Achat n° {value}", '{value}'), 'pattern' => '^[0-9]+$'],
			['name' => 'customerName', 'group' => s("Client"), 'text' => s("Clients nommés {value}", '{value}')],
			self::getSearchMonthField($eStructure, fn(string $month) => s("Achats en {value}", $month)),
		];

	}

	/**
	 * La recherche des marchés de la caisse, dans sa tête, sous les noms que la page lit et que des adresses gardées
	 * portent encore.
	 */
	public function getMarketOmnibox(\structure\Structure $eStructure, \Search $search, string $url, int $count): string {

		return \main\OmniboxUi::getFromSearch(
			$search,
			self::getMarketSearchFields($eStructure),
			$url,
			placeholder: s("Point de vente, date..."),
			count: p("{value} marché", "{value} marchés", $count)
		);

	}

	public static function getMarketSearchFields(\structure\Structure $eStructure): array {

		return [
			['name' => 'customerName', 'group' => s("Point de vente"), 'text' => s("Points de vente nommés {value}", '{value}')],
			self::getSearchMonthField($eStructure, fn(string $month) => s("Marchés en {value}", $month)),
		];

	}

	/**
	 * Les chiffres clés des jours de vente, en tête de la feuille de la liste : une tuile par jour, le
	 * jour au-dessus du chiffre d'affaires, qui mène à la préparation de ce jour. Un jour passé recule
	 * derrière les jours à venir.
	 */
	public function getNextSales(\structure\Structure $eStructure, ?string $type, array $nextSales): string {

		if($nextSales === []) {
			return '';
		}

		$figures = [];

		foreach($nextSales as ['deliveredAt' => $date, 'turnover' => $turnover, 'past' => $past]) {

			$figures[] = \main\DesignUi::getFigure(
				($turnover > 0) ? \util\TextUi::money($turnover, precision: 0) : '?',
				\util\DateUi::getDayNameShort((int)date('N', strtotime($date))).' '.\util\DateUi::dayMonthShort($date),
				'/selling/item:summary?structure='.$eStructure['id'].'&date='.$date.($type ? '&type='.$type : ''),
				$past ? 'muted' : '',
				labelTop: TRUE
			);

		}

		return \main\DesignUi::getFigures($figures, 'mb-2', layout: 'overflow', id: 'sale-next');

	}

	public function getListPurchases(\structure\Structure $eStructure, \Collection $cSale, ?\Search $search = NULL, ?int $page = NULL, ?string $group = 'date'): string {

		return $this->getListSales(
			$eStructure, $cSale, $search,
			hide: ['batch', 'items', 'paymentMethod', 'documents'],
			page: $page,
			group: $group
		);

	}

	/**
	 * `$origin` nomme l'écran qui porte la liste, `list` ou `customer` pour la fiche client : l'encaissement au TPE y
	 * revient, et la zone de règlement de la ligne y suit l'envoi.
	 */
	public function getListSales(\structure\Structure $eStructure, \Collection $cSale, ?\Search $search = NULL, array $hide = [], array $show = [], ?int $page = NULL, ?string $group = 'date', ?\Collection $cPaymentMethod = NULL, array $salesFound = [], string $origin = 'list', array $salesCorrected = []): string {

		if($cSale->empty()) {
			return '';
		}

		$layout = $this->getListSalesLayout($eStructure, $cSale, $search, $hide, $show, $page, $group, $salesFound, $origin, $salesCorrected);

		[
			'hasGroup' => $hasGroup,
			'hasVat' => $hasVat,
			'hasBatch' => $hasBatch,
			'hasAverage' => $hasAverage,
			'hasDocuments' => $hasDocuments,
			'isMarket' => $isMarket,
			'hasFloor' => $hasFloor,
			'columns' => $columns,
		] = $layout;

		$h = '<div class="util-overflow '.($hasFloor ? 'util-overflow-lg ' : '').'stick-xs" data-layout="'.self::getListSalesSignature($layout).'">';

		$h .= '<table class="tr-even" data-batch="#batch-sale">';

			$h .= '<thead>';

				$h .= '<tr>';

					if($hasBatch) {

						$h .= '<th class="td-checkbox td-min-content">';
							if($hasGroup === FALSE) {
								$h .= '<label>';
									$h .= '<input type="checkbox" class="batch-all" onclick="Sale.toggleSelection(this)"/>';
								$h .= '</label>';
							}
						$h .= '</th>';

					}

					if(in_array('document', $hide) === FALSE) {
						$label = s("Numéro");
						$h .= '<th class="text-center td-min-content">'.($search ? $search->linkSort('id', $label, SORT_DESC) : $label).'</th>';
					}

					if(in_array('customer', $hide) === FALSE) {
						$h .= '<th>';
							if($isMarket) {
								$label = s("Point de vente");
								$h .= ($search ? $search->linkSort('name', $label) : $label);
							} else {
								$label = s("Prénom");
								$h .= ($search ? $search->linkSort('firstName', $label) : $label).' / ';
								$label = s("Nom");
								$h .= ($search ? $search->linkSort('lastName', $label) : $label);
							}
						$h .= '</th>';
					}
					if(in_array('preparationStatus', $hide) === FALSE) {
						$label = s("État");
						$h .= '<th>'.($search ? $search->linkSort('preparationStatus', $label) : $label).'</th>';
					}
					if(in_array('deliveredAt', $hide) === FALSE) {
						$label = s("Date");
						$h .= '<th>'.($search ? $search->linkSort('deliveredAt', $label, SORT_DESC) : $label).'</th>';
					}
					if(in_array('createdAt', $show)) {
						$label = s("Transaction");
						$h .= '<th>'.($search ? $search->linkSort('createdAt', $label, SORT_DESC) : $label).'</th>';
					}
					if(in_array('items', $hide) === FALSE) {
						$label = s("Articles");
						$h .= '<th class="text-end hide-sm-down">'.($search ? $search->linkSort('items', $label, SORT_DESC) : $label).'</th>';
					}
					$label = s("Montant");
					$h .= '<th class="text-end">'.($search ? $search->linkSort('priceExcludingVat', $label, SORT_DESC) : $label).'</th>';
					if($hasVat) {
						$h .= '<th>'.s("TVA").'</th>';
					}
					if($hasAverage) {
						$h .= '<th class="text-end">'.s("Panier moyen").'</th>';
					}
					if($hasDocuments and in_array('documents', $hide) === FALSE) {
						$h .= '<th class="text-center"  colspan="3">'.s("Documents").'</th>';
					}
					if(in_array('point', $show)) {
						$h .= '<th>'.s("Mode de livraison").'</th>';
					}
					if($hasDocuments and in_array('paymentMethod', $hide) === FALSE) {
						$h .= '<th>'.s("Règlement").'</th>';
					}
					if(in_array('actions', $hide) === FALSE) {
						$h .= '<th></th>';
					}
				$h .= '</tr>';

			$h .= '</thead>';
			$h .= '<tbody'.($hasGroup ? ' class="tbody-group-head"' : '').'>';

				$previousGroup = -1;

				foreach($cSale as $eSale) {

					if($hasGroup) {

						$currentGroup = self::getListSalesGroup($eSale, $group);


						if($currentGroup !== $previousGroup) {

							if($previousGroup !== -1) {
								$h .= '</tbody>';
								$h .= '<tbody class="tbody-group-head">';
							}

									$h .= '<tr class="tr-title">';
										if($hasBatch) {
											$h .= '<td class="td-checkbox">';
												$h .= '<label>';
													$h .= '<input type="checkbox" class="batch-all batch-all-group" onclick="Sale.toggleGroupSelection(this)"/>';
												$h .= '</label>';
											$h .= '</td>';
										}
										$h .= '<td colspan="'.$columns.'">';

											switch($group) {

												case 'date' :

													$h .= match($currentGroup) {
														Sale::DRAFT => s("Brouillon"),
														\Clock::date() => s("Aujourd'hui"),
														default => \util\DateUi::textual($currentGroup)
													};
													break;

												case 'month' :

													$h .= mb_ucfirst(\util\DateUi::textual($eSale['deliveredAt'], \util\DateUi::MONTH_YEAR));
													break;

											}

										$h .= '</td>';
									$h .= '</tr>';
								$h .= '</tbody>';
								$h .= '<tbody>';

							$previousGroup = $currentGroup;

						}

					}

					$h .= $this->getListSalesRow($eSale, $layout);

				}

			$h .= '</tbody>';
		$h .= '</table>';

		$h .= '</div>';

		if($cSale->getFound() !== NULL and $page !== NULL) {
			$h .= \util\TextUi::pagination($page, $cSale->getFound() / 100);
		}

		if($hasBatch) {
			$h .= $this->getBatch($eStructure, $cPaymentMethod);
		}

		return $h;

	}

	/**
	 * Ce que la liste des ventes affiche, d'après les ventes qu'elle porte : le regroupement, les colonnes
	 * facultatives, leur nombre pour les intertitres, et le nombre de pages. `getListSalesSignature()` en
	 * fait l'empreinte que le bloc porte, pour qu'une réponse ciblée sache si une ligne s'y insère telle
	 * quelle (`SaleUi::getListSalesRow()`).
	 */
	public function getListSalesLayout(\structure\Structure $eStructure, \Collection $cSale, ?\Search $search = NULL, array $hide = [], array $show = [], ?int $page = NULL, ?string $group = 'date', array $salesFound = [], string $origin = 'list', array $salesCorrected = []): array {

		if($group === 'date') {
			$hasGroup = (
				$cSale->count() > 10 and
				($search !== NULL and str_starts_with($search->getSort(), 'preparationStatus'))
			);
		} else {
			$hasGroup = ($group !== NULL);
		}

		$hasVat = (
			in_array('vat', $show) and
			$cSale->contains(fn($eSale) => $eSale['hasVat'])
		);

		$hasDocuments = (
			$eStructure->acceptWrite() and
			$cSale->contains(fn($eSale) => $eSale->isMarket() === FALSE)
		);

		$columns = 5;
		$columns += (in_array('customer', $hide) === FALSE) ? 1 : 0;
		$columns += (in_array('preparationStatus', $hide) === FALSE) ? 1 : 0;
		$columns += (in_array('deliveredAt', $hide) === FALSE) ? 1 : 0;
		$columns += in_array('createdAt', $show) ? 1 : 0;
		$columns += (in_array('items', $hide) === FALSE) ? 1 : 0;
		$columns += $hasVat ? 1 : 0;
		$columns += ($hasDocuments and in_array('documents', $hide) === FALSE) ? 1 : 0;
		$columns += in_array('point', $show) ? 1 : 0;
		$columns += ($hasDocuments and in_array('paymentMethod', $hide) === FALSE) ? 1 : 0;

		return [
			'group' => $group,
			'hasGroup' => $hasGroup,
			'hasVat' => $hasVat,
			'hasBatch' => (in_array('batch', $hide) === FALSE),
			'hasAverage' => (in_array('average', $show) and $cSale->contains(fn($eSale) => $eSale->isMarket())),
			'hasDocuments' => $hasDocuments,
			'isMarket' => in_array('market', $show),
			// Le client et le règlement passent sur plusieurs lignes dès que la place manque, ce qui double la hauteur
			// des lignes : avec l'une d'elles, la liste défile au-dessus d'une largeur plancher, sans elles elle tient dans l'écran
			'hasFloor' => (
				in_array('customer', $hide) === FALSE or
				($hasDocuments and in_array('paymentMethod', $hide) === FALSE)
			),
			// La page a posé sur ses ventes de quoi les encaisser au TPE (`TerminalLib::applyToElements()`)
			'hasReaderCheckout' => in_array('readerCheckout', $show),
			// `stripeCharge` est le nom que le PDF du marché donne au masquage, et il couvre les badges de remboursement des deux prestataires de carte
			'hasRefundBadges' => (in_array('stripeCharge', $hide) === FALSE),
			'columns' => $columns,
			'pages' => ($cSale->getFound() !== NULL and $page !== NULL) ? (int)ceil($cSale->getFound() / 100) : NULL,
			'hide' => $hide,
			'show' => $show,
			'salesFound' => $salesFound,
			'salesCorrected' => $salesCorrected,
			'origin' => $origin,
		];

	}

	/**
	 * L'intertitre sous lequel la vente se range quand la liste se regroupe.
	 */
	public static function getListSalesGroup(Sale $eSale, string $group): string {

		return match($group) {
			'date' => ($eSale['preparationStatus'] === Sale::DRAFT) ? Sale::DRAFT : $eSale['deliveredAt'],
			'month' => substr($eSale['deliveredAt'], 1, 7),
		};

	}

	/**
	 * La liste de `/ferme/{id}/ventes`, dans le bloc que la réponse ciblée d'une saisie par le champ retrouve
	 * (`SellingSaleEntry`, sale.js) : la structure et le type de la page, et la disposition affichée.
	 */
	public function getSalesPageList(\structure\Structure $eStructure, \Collection $cSale, \Search $search, int $page, ?string $type, \Collection $cPaymentMethod): string {

		$h = '<div id="sale-list" data-structure="'.$eStructure['id'].'" data-type="'.encode($type ?? '').'">';
			$h .= $this->getListSales($eStructure, $cSale, $search, ...self::getSalesPageOptions(), page: $page, cPaymentMethod: $cPaymentMethod);
		$h .= '</div>';

		return $h;

	}

	public function getSalesPageLayout(\structure\Structure $eStructure, \Collection $cSale, \Search $search, int $page): array {
		return $this->getListSalesLayout($eStructure, $cSale, $search, ...self::getSalesPageOptions(), page: $page);
	}

	private static function getSalesPageOptions(): array {
		return ['hide' => ['items'], 'show' => ['readerCheckout']];
	}

	public static function getListSalesSignature(array $layout): string {

		return implode('-', [
			(int)$layout['hasGroup'],
			(int)$layout['hasVat'],
			(int)$layout['hasAverage'],
			(int)$layout['hasDocuments'],
			$layout['columns'],
			$layout['pages'] ?? 0,
		]);

	}

	/**
	 * Une ligne de la liste des ventes, dans la disposition de `getListSalesLayout()`.
	 */
	public function getListSalesRow(Sale $eSale, array $layout): string {

		[
			'hasBatch' => $hasBatch,
			'hasVat' => $hasVat,
			'hasAverage' => $hasAverage,
			'hasDocuments' => $hasDocuments,
			'isMarket' => $isMarket,
			'hasReaderCheckout' => $hasReaderCheckout,
			'hasRefundBadges' => $hasRefundBadges,
			'hide' => $hide,
			'show' => $show,
			'salesFound' => $salesFound,
			'salesCorrected' => $salesCorrected,
			'origin' => $origin,
		] = $layout;

		$h = '<tr data-sale="'.$eSale['id'].'"'.($layout['hasGroup'] ? ' data-group="'.encode(self::getListSalesGroup($eSale, $layout['group'])).'"' : '');
			if(in_array($eSale['id'], $salesCorrected, TRUE)) {
				$h .= ' class="market-sale-correct-pair"';
			}
			if(in_array($eSale['preparationStatus'], [Sale::CANCELED, Sale::EXPIRED])) {
				$h .= ' style="opacity: 0.5"';
			}
		$h .= '>';

			if($hasBatch) {
				$h .= $this->getBatchList($eSale);
			}

			if(in_array('document', $hide) === FALSE) {
				$h .= '<td class="td-min-content text-center">';
					if($eSale->canRead() === FALSE) {
						$h .= '<span class="btn btn-sm disabled">'.$eSale['document'].'</span>';
					} else {
						$h .= '<a href="/vente/'.$eSale['id'].'" class="btn btn-sm '.($eSale['deliveredAt'] === \Clock::date() ? 'btn-number' : 'btn-outline-number').'">'.$eSale['document'].'</a>';
					}
				$h .= '</td>';
			}

			if(in_array('customer', $hide) === FALSE) {
				$h .= '<td class="sale-item-name">';
					if($eSale->canRead()) {
						$h .= CustomerUi::link($eSale['customer']);
					} else {
						$h .= encode($eSale['customer']->getName());
					}

					if($isMarket === FALSE) {

						if($eSale->isMarket()) {
							$h .= ' <span class="badge badge-info">'.\Asset::icon('cash-register').'</span>';
						}

						if($eSale->isImported()) {
							$h .= ' '.\external\DocumentUi::getSaleBadge($eSale['eDocument'] ?? new \external\Document());
						}

						if($eSale['customer']->notEmpty()) {
							$h .= '<div class="util-annotation">';
								$h .= CustomerUi::getCategory($eSale['customer']);
							$h .= '</div>';
						}

					}

				$h .= '</td>';
			}

			if(in_array('preparationStatus', $hide) === FALSE) {

				$h .= '<td class="sale-item-status">';
					$h .= $this->getPreparationStatusForUpdate($eSale);
				$h .= '</td>';

			}

			if(in_array('deliveredAt', $hide) === FALSE) {

				$h .= '<td class="sale-item-delivery">';
					$h .= '<div>';
						if($eSale->acceptUpdateDeliveredAt() === FALSE) {
							$h .= $eSale['deliveredAt'] ? \util\DateUi::numeric($eSale['deliveredAt']) : s("Non planifiée");
						} else {
							if($eSale['deliveredAt'] !== NULL) {
								$h .= $eSale->quick('deliveredAt', \util\DateUi::numeric($eSale['deliveredAt']));
							} else {
								$h .= $eSale->quick('deliveredAt', s("Non planifiée"));
							}
						}
					$h .= '</div>';
					$h .= '<div class="sale-item-delivery-source util-annotation">';
						$h .= $this->getDeliverySource($eSale);
					$h .= '</div>';
				$h .= '</td>';

			}

			if(in_array('createdAt', $show)) {

				$h .= '<td class="sale-item-created-at">';
					$h .= \util\DateUi::numeric($eSale->getSoldAt(), \util\DateUi::DATE_HOUR_MINUTE);
				$h .= '</td>';

			}

			if(in_array('items', $hide) === FALSE) {
				$h .= '<td class="text-end hide-sm-down">';
					$h .= $eSale['items'];
				$h .= '</td>';
			}

			$h .= '<td class="sale-item-price text-end">';
				$h .= SaleUi::getTotal($eSale);
			$h .= '</td>';

			if($hasVat) {
				$h .= '<td class="sale-item-vat">';
					if($eSale['hasVat']) {

						foreach($eSale['vatByRate'] as $rate) {

							$h .= '<div>';
								$h .= s("{rate} % → {value}", ['rate' => $rate['vatRate'], 'value' => \util\TextUi::money($rate['vat'])]);
							$h .= '</div>';

						}

					}
				$h .= '</td>';
			}

			if($hasAverage) {
				$h .= '<td class="sale-item-price text-end">';
					$h .= SaleUi::getAverage($eSale);
				$h .= '</td>';
			}

			if($hasDocuments and in_array('documents', $hide) === FALSE) {

				if($eSale['preparationStatus'] === Sale::BASKET) {

					$h .= '<td class="sale-item-basket" colspan="3">';
						if($eSale->isBasketOpen()) {
							$h .= s("Commande à l'état de panier et non confirmée par le client.");
						} else {
							$h .= s("Commande restée à l'état de panier et non confirmée par le client.");
						}
					$h .= '</td>';

				} else if($eSale['preparationStatus'] === Sale::EXPIRED) {

					$h .= '<td class="sale-item-basket" colspan="3">';
						$h .= s("Commande non confirmée par le client dont le panier a expiré.");
					$h .= '</td>';

				} else {
					$h .= $this->getDocuments($eSale, $eSale['ccPdf'] ?? new \Collection(), 'list');
				}

			}

			if(in_array('point', $show)) {
				$h .= $this->getPointList($eSale);
			}

			if($hasDocuments and in_array('paymentMethod', $hide) === FALSE) {

				$h .= '<td class="sale-item-payment-type">';
					// Une vente de livraison d'abonnement est réglée avec la vente de sa souscription
					if(
						$eSale->offsetExists('ePassSource') and
						$eSale->isPass() and
						$eSale['ePassSource']->notEmpty()
					) {

						$h .= \pass\DeliveryUi::getSalePayment($eSale['ePassSource']);

					} else if(
						$eSale['invoice']->empty() and
						$hasReaderCheckout
					) {

						$h .= $this->getPayment($eSale, $origin);

					} else if($eSale['invoice']->empty()) {

						$afterStatus = in_array($eSale['id'], $salesFound, TRUE) ? ' '.\payment\TerminalUi::getFound() : '';

						if($hasRefundBadges) {
							$afterStatus .= \payment\OnlineRefundUi::getBadge($eSale);
							$afterStatus .= \payment\TerminalUi::getBadge($eSale);
						}

						$paymentStatusShown = $eSale['paymentStatusShown'] ?? NULL;

						$h .= \payment\PaymentTransactionUi::getPaymentBoxShown($eSale, $paymentStatusShown, \payment\PaymentTransactionUi::getPaymentBox($eSale, afterStatus: $afterStatus, paymentStatus: $paymentStatusShown, manual: $eSale->acceptManualPayment(), methodAwaited: $eSale['eMethodAwaited'] ?? new \payment\Method()));

					} else if($eSale['invoice']['invoicing']->notEmpty()) {

						$eSale['invoice']['structure'] = $eSale['structure']; // Pour vérifier les migrations
						$eSale['invoice']['invoicing?']($eSale['invoice']); // On charge la facture électronique

						$eInvoicing = $eSale['invoice']['invoicing'];

						// La facture électronique d'une finale soldée dit l'état et le détail de sa facture, sans ouvrir le
						// panneau qu'elle refuse (`\invoicing\Invoicing::acceptUpdatePaymentUnsettled()`). Sans règlement,
						// la zone n'a pas de marque, et Soldée s'y ajoute, comme sous `getPaymentBoxShown()`
						$isSettled = (($eSale['paymentStatusShown'] ?? NULL) === Sale::SETTLED);

						$h .= \payment\PaymentTransactionUi::getPaymentBox($eInvoicing, paymentStatus: $isSettled ? Sale::SETTLED : NULL);

						if($isSettled) {

							if($eInvoicing['cPayment']->empty()) {
								$h .= '<div class="btn-lines-state">'.\payment\PaymentTransactionUi::getPaymentStatusBadge($eInvoicing, paymentStatus: Sale::SETTLED).'</div>';
							}

							$h .= '<div class="util-annotation">'.\payment\PaymentTransactionUi::getSettledDetail($eSale['settledShown']).'</div>';

						}

					} else if($eSale['invoice']->notEmpty()) {

						$afterStatus = '';

						if($hasRefundBadges) {
							$afterStatus .= \payment\OnlineRefundUi::getBadge($eSale['invoice']);
							$afterStatus .= \payment\TerminalUi::getBadge($eSale['invoice']);
						}

						$paymentStatusShown = $eSale['paymentStatusShown'] ?? NULL;

						$h .= \payment\PaymentTransactionUi::getPaymentBoxShown($eSale['invoice'], $paymentStatusShown, \payment\PaymentTransactionUi::getPaymentBox($eSale['invoice'], afterStatus: $afterStatus, isGrouped: count($eSale['invoice']['sales']) > 1, paymentStatus: $paymentStatusShown));

					}
					$h .= $this->getDepositDocument($eSale);
				$h .= '</td>';

			}

			$h .= $this->getEndList($eSale, $hide, $hasReaderCheckout ? $origin : NULL);

		$h .= '</tr>';

		return $h;

	}

	public function getDeliverySource(Sale $eSale): string {

		$h = '';

		// L'abonnement d'une vente de liste (`\pass\PassLib::fillBySales()`), que la vente le souscrive ou le livre
		if(
			$eSale->offsetExists('ePassSource') and
			$eSale['ePassSource']->notEmpty()
		) {
			return '<a href="'.\pass\PassUi::url($eSale['ePassSource']).'">'.encode($eSale['ePassSource']['offer']['name']).'</a>';
		}

		if($eSale['shop']->notEmpty()) {
			// La souscription d'un abonnement en boutique n'a pas de date de boutique (`\pass\PassLib::createBasket()`)
			$url = $eSale['shopDate']->notEmpty() ?
				\shop\ShopUi::adminDateUrl($eSale['structure'], $eSale['shopDate']) :
				\shop\ShopUi::adminUrl($eSale['structure'], $eSale['shop']);
			$h .= '<a href="'.$url.'">'.encode($eSale['shop']['name']).'</a>';
			if($eSale['shopShared']) {
				$h .= '  <span class="badge badge-info">'.\Asset::icon('people-fill').'</span>';
			}
		} else if($eSale->isMarketSale()) {
			$h .= '<a href="'.SaleUi::url($eSale['marketParent']).'">'.encode($eSale['marketParent']['customer']->getName()).'</a>';;
		} else if($eSale->isMarket()) {
			if($eSale['marketSales'] > 0) {
				$h .= \Asset::icon('cart4').' '.p("{value} vente", "{value} ventes", $eSale['marketSales']);
			}
		} else if($eSale->isPass()) {
			$h .= \Asset::icon('basket').' '.s("Abonnement");
		}

		return $h;

	}

	public function getShopList(\shop\Shop $eShop, \shop\Date $eDate, \Collection $cxSale, \Collection $cPaymentMethod, string $sort, ?int $page, string $url): string {

		$eDate->expects([
			'nSale',
			'groupBy'
		]);

		$h = '<div class="util-overflow-md util-deck-bleed">';

		$columns = 7;

		$h .= '<table class="tr-even" data-batch="#batch-sale">';

			$h .= '<thead>';

				$h .= '<tr>';

					$h .= '<th class="td-checkbox">';
						$h .= '<label>';
							$h .= '<input type="checkbox" class="batch-all" onclick="Sale.toggleSelection(this)"/>';
						$h .= '</label>';
					$h .= '</th>';

					$h .= '<th class="text-center td-min-content">'.s("Vente").'</th>';

					// Une boutique collective range ses ventes sous le client qui les a passées : chaque ligne
					// est la part d'un producteur, et seul son numéro de client chez celui-ci reste à dire.
					$h .= '<th>'.($eShop->isShared() ? s("Producteur") : s("Client")).'</th>';

					$h .= '<th>'.s("État").'</th>';
					if($eDate['deliveryDate'] === NULL) {
						$h .= '<th>'.s("Date").'</th>';
						$columns++;
					}
					$h .= '<th class="text-end">'.s("Montant").'</th>';
					if($eDate['points']) {

						$h .= '<th>'.s("Mode de livraison").'</th>';

						$columns++;

					}

					$h .= '<th>'.s("Règlement").'</th>';

					$h .= '<th></th>';

				$h .= '</tr>';

			$h .= '</thead>';
			$h .= '<tbody'.(($eDate['groupBy'] !== [] and $cxSale->notEmpty()) ? ' class="tbody-group-head"' : '').' data-level="1">';

				$h .= $this->getGroupForList($eShop, $eDate, $cxSale, $eDate['groupBy'], $columns);

			$h .= '</tbody>';
		$h .= '</table>';

		$h .= '</div>';

		if($eDate['nSale'] !== NULL and $page !== NULL) {
			$h .= \util\TextUi::pagination($page, $eDate['nSale'] / $eDate['number'], $url, 'DateManage.Open');
		}

		$h .= $this->getBatch($eShop['structure'], $cPaymentMethod);

		return $h;

	}

	protected function getGroupForList(\shop\Shop $eShop, \shop\Date $eDate, \Collection $cxSale, array $groupBy, int $columns, int $level = 1): string {

		if($groupBy === []) {
			return $this->getSalesForList($eShop, $eDate, $cxSale);
		}

		$group = array_shift($groupBy);
		$previous = NULL;

		$h = '';

		foreach($cxSale as $current => $cSale) {

			if($current !== $previous) {

				if($previous !== NULL) {
					$h .= '</tbody>';
					$h .= '<tbody class="tbody-group-head" data-level="'.$level.'">';
				}

					$h .= '<tr class="tr-title '.($level === 1 ? 'util-stick-main' : '').'">';
						$h .= '<td class="td-checkbox">';
							$h .= '<label>';
								$h .= '<input type="checkbox" class="batch-all batch-all-group" onclick="Sale.toggleLevelSelection(this, '.$level.')"/>';
							$h .= '</label>';
						$h .= '</td>';
						$h .= '<td colspan="'.$columns.'">';

							switch($group) {

								case 'point' :

									$eSaleFirst = $cSale->find(fn() => TRUE, limit: 1, depth: $cSale->getDepth());

									if($eSaleFirst['shopPoint']->empty()) {
										$h .= '<h4>'.s("Aucun mode de livraison").'</h4>';
									} else if($eSaleFirst['shopPoint']['type'] === \shop\Point::HOME) {
										$h .= '<h4>'.s("Livraison à domicile").'</h4>';
									} else if($eSaleFirst['shopPoint']['type'] === \shop\Point::PLACE) {
										$h .= '<h4>'.encode($eSaleFirst['shopPoint']['name']).'</h4>';
									}
									break;

								case 'date' :
									$h .= match($current) {
										\Clock::date() => s("Aujourd'hui"),
										default => \util\DateUi::textual($current)
									};
									break;

								case 'customer' :
									if($current === NULL) {
										$h .= s("Client sans compte client");
									} else {

										$eSaleFirst = $cSale->find(fn() => TRUE, limit: 1, depth: $cSale->getDepth());


										if($eSaleFirst['sharedCustomer']->notEmpty()) {
											$h .= $eSaleFirst['sharedCustomer']->getName();
											$h .= '<span class="util-annotation"> / 	'.CustomerUi::getCategory($eSaleFirst['sharedCustomer']).'</span>';
										} else {
											$h .= \Asset::icon('exclamation-circle').'  '.s("Non client sur la boutique collective");
										}

									}
									break;

							}

						$h .= '</td>';
					$h .= '</tr>';
				$h .= '</tbody>';
				$h .= '<tbody'.($groupBy === [] ? '' : ' class="tbody-group-head"').' data-level="'.($level + 1).'">';

				$previous = $current;

			}

			if($groupBy) {
				$h .= $this->getGroupForList($eShop, $eDate, $cSale, $groupBy, $columns, $level + 1);
			} else {
				$h .= $this->getSalesForList($eShop, $eDate, $cSale);
			}

		}

		return $h;

	}

	protected function getSalesForList(\shop\Shop $eShop, \shop\Date $eDate, \Collection $cSale): string {

		$h = '';

		foreach($cSale as $eSale) {

			$h .= '<tr';
				if(in_array($eSale['preparationStatus'], [Sale::CANCELED, Sale::EXPIRED])) {
					$h .= ' style="opacity: 0.5"';
				}
			$h .= '>';

				$h .= $this->getBatchList($eSale);

				$h .= '<td class="td-min-content text-center">';
					if($eSale->canRead() === FALSE) {
						$h .= '<span class="btn btn-sm btn-outline-number disabled">'.$eSale['document'].'</span>';
					} else {
						$h .= '<a href="'.self::url($eSale).'" class="btn btn-sm '.($eSale['deliveredAt'] === \Clock::date() ? 'btn-number' : 'btn-outline-number').'">'.$eSale['document'].'</a>';
					}
				$h .= '</td>';

				if($eShop->isShared()) {
					$h .= '<td>';
						$h .= encode($eSale['structure']['name']);

						if($eSale['sharedCustomer']->empty()) {
							$h .= '<span class="util-annotation ml-1">'.encode($eSale['customer']->getName()).'</span>';
						} else {
							if($eSale['customer']->canRead()) {
								$h .= '<a href="'.CustomerUi::url($eSale['customer']).'" class="util-annotation ml-1">'.encode($eSale['customer']['number']).'</a>';
							}
						}

					$h .= '</td>';
				} else {
					$h .= '<td class="sale-item-name">';
						if($eSale->canRead()) {
							$h .= CustomerUi::link($eSale['customer']);
						} else {
							$h .= encode($eSale['customer']->getName());
						}
						if($eSale['customer']->notEmpty()) {
							$h .= '<div class="util-annotation">';
								$h .= CustomerUi::getCategory($eSale['customer']);
							$h .= '</div>';
						}
					$h .= '</td>';
				}

				$h .= '<td class="sale-item-status">';
					$h .= $this->getPreparationStatusForUpdate($eSale);
				$h .= '</td>';

				if($eDate['deliveryDate'] === NULL) {

					$h .= '<td class="sale-item-delivery">';
						$h .= '<div>';
							if($eSale->acceptUpdateDeliveredAt() === FALSE) {
								$h .= $eSale['deliveredAt'] ? \util\DateUi::numeric($eSale['deliveredAt']) : s("Non planifiée");
							} else {
								if($eSale['deliveredAt'] !== NULL) {
									$h .= $eSale->quick('deliveredAt', \util\DateUi::numeric($eSale['deliveredAt']));
								} else {
									$h .= $eSale->quick('deliveredAt', s("Non planifiée"));
								}
							}
						$h .= '</div>';
					$h .= '</td>';

				}

				$h .= '<td class="sale-item-price text-end">';
					$h .= SaleUi::getTotal($eSale);
				$h .= '</td>';

				if($eDate['points']) {
					$h .= $this->getPointList($eSale);
				}

				$h .= '<td class="sale-item-payment-type">';
					if($eSale['invoice']->empty()) {
						$h .= \payment\PaymentTransactionUi::getPaymentBox($eSale, afterStatus: \payment\OnlineRefundUi::getBadge($eSale), manual: $eSale->acceptManualPayment());
					} else {
						$h .= \payment\PaymentTransactionUi::getPaymentBox($eSale['invoice'], afterStatus: \payment\OnlineRefundUi::getBadge($eSale['invoice']), isGrouped: count($eSale['invoice']['sales']) > 1);
					}
				$h .= '</td>';

				$h .= $this->getEndList($eSale);

			$h .= '</tr>';

		}

		return $h;

	}

	protected function getBatchList(Sale $eSale): string {

		$batch = [];

		if(
			$eSale->assertWrite() === FALSE or
			$eSale->acceptStatusPrepared() === FALSE
		) {
			$batch[] = 'not-prepare';
		}

		if($eSale->assertWrite()) {

			if($eSale->acceptStatusConfirmed()) {
				$batch[] = 'accept-confirmed';
			}

			if($eSale->acceptStatusCanceled()) {
				$batch[] = 'accept-canceled';
			}

			if($eSale->acceptStatusDelivered()) {
				$batch[] = 'accept-delivered';
			}

			if($eSale->acceptStatusPrepared()) {
				$batch[] = 'accept-prepared';
			}

			if(
				$eSale->acceptStatusConfirmed() or
				$eSale->acceptStatusCanceled() or
				$eSale->acceptStatusDelivered() or
				$eSale->acceptStatusPrepared()
			) {
				$batch[] = 'accept-status';
			}

			if($eSale->acceptDelete()) {
				$batch[] = 'accept-delete';
			}

			if($eSale->acceptReplacePayment()) {
				$batch[] = 'accept-replace-payment';
			}

			if($eSale->acceptPayPayment()) {
				$batch[] = 'accept-pay-payment';
			}

		}

		$batch[] = 'accept-export';

		$h = '<td class="td-checkbox">';
			if($eSale->canRead()) {
				$h .= '<label>';
					$h .= '<input type="checkbox" name="batch[]" value="'.$eSale['id'].'" oninput="Sale.changeSelection()" data-batch-amount-excluding="'.($eSale['priceExcludingVat'] ?? 0.0).'" data-batch-amount-including="'.($eSale['priceIncludingVat'] ?? 0.0).'" data-batch-taxes="'.($eSale['hasVat'] ? $eSale['taxes'] : '').'" data-batch="'.implode(' ', $batch).'"/>';
				$h .= '</label>';
			}
		$h .= '</td>';

		return $h;

	}

	protected function getPointList(Sale $eSale): string {

		$h = '<td class="sale-item-point">';

			if($eSale['shopPoint']->notEmpty()) {

				$eSale['shopPoint']->expects(['type', 'name']);

				$h .= [
					\shop\Point::HOME => s("Domicile"),
					\shop\Point::PLACE => s("Point de retrait")
				][$eSale['shopPoint']['type']];
				$h .= '<div class="util-annotation">';
					$h .= match($eSale['shopPoint']['type']) {
						\shop\Point::HOME => '<a href="'.$eSale->getDeliveryAddressLink().'" target="_blank" class="color-muted">'.$eSale->getDeliveryAddress('html', $eSale['structure']).'</a>',
						\shop\Point::PLACE => encode($eSale['shopPoint']['name'])
					};
				$h .= '</div>';

			}
		$h .= '</td>';

		return $h;

	}

	protected function getEndList(Sale $eSale, array $hide = [], ?string $origin = NULL): string {

		$h = '';

		if(in_array('actions', $hide) === FALSE) {

			$h .= '<td class="sale-item-actions">';
				$h .= $this->getUpdate($eSale, 'btn-sm btn-color-primary', $origin);
			$h .= '</td>';

		}

		return $h;

	}

	public function getExportDropdownList(string $pdfGrid, string $urlPdf, string $urlCsv, bool $csv, bool $batch, string $fileName): string {

		$grid = match($pdfGrid) {
			Configuration::GRID_2X2 => \Asset::icon('grid'),
			Configuration::GRID_3X2 => \Asset::icon('grid-3x2'),
			Configuration::GRID_3X3 => \Asset::icon('grid-3x3')
		};

		$urlPdf .= 'data-ajax-download="'.$fileName.'.pdf" data-waiter="'.s("Export en cours").'"';
		$urlCsv .= 'data-ajax-download="'.$fileName.'.csv"';

		$post = $batch ? 'data-batch-test="accept-export" data-batch-contains="post"' : '';

		$h = '<div class="dropdown-list">';
			$h .= '<div class="dropdown-subtitle">'.s("PDF").'</div>';
			$h .= '<a '.str_replace('@template', 'grid', $urlPdf).' '.$post.' class="dropdown-item">'.$grid.'  '.s("Affichage en grille").'</a>';
			$h .= '<a '.str_replace('@template', 'line', $urlPdf).' '.$post.' class="dropdown-item">'.\Asset::icon('layout-three-columns', ['class' => 'asset-icon-rotate-90']).'  '.s("Affichage en ligne").'</a>';
			if($csv) {
				$h .= '<div class="dropdown-subtitle">'.s("CSV").'</div>';
				$h .= '<a '.$urlCsv.' '.$post.' class="dropdown-item">'.\Asset::icon('list').'  '.s("Liste des articles vendus").'</a>';
			}
		$h .= '</div>';

		return $h;

	}

	public function getBatch(\structure\Structure $eStructure, \Collection $cPaymentMethod): string {

		$menu = '<a data-url="/selling/item:summary?structure='.$eStructure['id'].'" class="batch-amount batch-item">';
			$menu .= '<span>';
				$menu .= '<span class="batch-item-number"></span>';
				$menu .= ' <span class="batch-item-taxes" data-excluding="'.s("HT").'" data-including="'.s("TTC").'"></span>';
			$menu .= '</span>';
			$menu .= '<span>'.s("Synthèse").'</span>';
		$menu .= '</a>';

		$actions = [Sale::CONFIRMED, Sale::PREPARED, Sale::DELIVERED, Sale::CANCELED];

		$menu .= '<a data-dropdown="top-start" class="batch-preparation-status batch-item" data-batch-test="accept-status" data-batch-not-contains="hide">';
			$menu .= '<div class="batch-preparation-status-list">';
				foreach($actions as $action) {
					$menu .= '<span class="batch-'.$action.' sale-preparation-status-'.$action.'-button" data-batch-test="accept-'.$action.'" data-batch-not-contains="not-visible"></span>';
				}
			$menu .= '</div>';
			$menu .= '<span>'.s("État").'</span>';
		$menu .= '</a>';

		$menu .= '<div class="dropdown-list">';
			$menu .= '<div class="dropdown-title">'.s("Changer d'état").'</div>';

			foreach($actions as $action) {

				$menu .= '<div data-batch-test="accept-'.$action.'" data-batch-not-contains="hide">';

					if($action === Sale::CANCELED) {
						$menu .= '<div class="dropdown-divider"></div>';
					}

					$confirm = match($action) {
						Sale::CONFIRMED => s("Marquer ces ventes comme confirmées ?"),
						Sale::PREPARED => s("Marquer ces ventes comme préparées ?"),
						Sale::DELIVERED => s("Marquer ces ventes comme livrées ?"),
						Sale::CANCELED => s("Marquer ces ventes comme annulées ?"),
					};

					// Comme sur une vente seule (getPreparationStatusForUpdate()), livrer sans informations légales ouvre le formulaire qui les demande
					if($action === Sale::DELIVERED and $eStructure->isLegalInfo() === FALSE) {
						$menu .= '<a href="/structure/structure:updateLegal?id='.$eStructure['id'].'" data-batch-test="accept-'.$action.'" class="dropdown-item batch-'.$action.'">';
					} else {
						$menu .= '<a data-ajax="/selling/sale:doUpdate'.ucfirst($action).'Collection" data-batch-test="accept-'.$action.'" data-batch-contains="post" data-confirm="'.$confirm.'" class="dropdown-item batch-'.$action.'">';
					}
						$menu .= '<span class="badge badge-'.$action.'">'.self::p('preparationStatus')->values[$action].'</span>';
						$menu .= '  '.\main\DesignUi::getCounter('', attributes: ['data-batch-test' => 'accept-'.$action, 'data-batch-contains' => 'count', 'data-batch-not-contains' => 'hide', 'data-batch-only' => 'hide']).'</span>';
					$menu .= '</a>';

				$menu .= '</div>';

			}

		$menu .= '</div>';

		$menu .= '<a data-dropdown="top-start" data-batch-test="accept-replace-payment" data-batch-not-contains="hide" class="batch-item">';
			$menu .= \Asset::icon('cash-coin');
			$menu .= '<span>'.s("Règlement").'</span>';
		$menu .= '</a>';

		$menu .= '<div class="dropdown-list dropdown-list-2">';
			$menu .= '<div class="dropdown-title">'.s("Changer de mode de règlement").' '.\main\DesignUi::getCounter('', class: 'batch-item-count', attributes: ['data-batch-test' => 'accept-replace-payment', 'data-batch-contains' => 'count', 'data-batch-only' => 'hide']).'</div>';
			foreach($cPaymentMethod as $ePaymentMethod) {
				if($ePaymentMethod->acceptManualUpdate()) {
					$menu .= '<a data-ajax="/selling/sale:doUpdatePaymentNotPaidCollection" data-batch-test="accept-replace-payment" data-batch-contains="post" post-payment-method="'.$ePaymentMethod['id'].'" class="dropdown-item">'.\payment\MethodUi::getName($ePaymentMethod).'</a>';
				}
			}
			$menu .= '<a data-ajax="/selling/sale:doUpdatePaymentNotPaidCollection" data-batch-test="accept-replace-payment" data-batch-contains="post" post-payment-method="" class="dropdown-item" style="grid-column: span 2"><i>'.s("Pas de mode de règlement").'</i></a>';
			$menu .= '<div class="dropdown-subtitle">'.s("Changer l'état du paiement").' '.\main\DesignUi::getCounter('', class: 'batch-item-count', attributes: ['data-batch-test' => 'accept-pay-payment', 'data-batch-always' => 'count', 'data-batch-only' => 'hide']).'</div>';
			$menu .= '<a data-ajax="/selling/sale:updatePaymentStatusCollection" data-ajax-method="get" data-batch-test="accept-pay-payment" data-batch-contains="get" data-batch-not-contains="hide" class="dropdown-item">'.\payment\PaymentTransactionUi::getPaymentStatusBadge(new Sale(['paymentStatus' => Sale::PAID, 'paidAt' => NULL])).'</a>';
		$menu .= '</div>';

		$menu .= '<a data-dropdown="top-start" data-ajax-navigation="never" class="batch-item">';
			$menu .= \Asset::icon('download');
			$menu .= '<span>'.s("Exporter").'</span>';
		$menu .= '</a>';
		$menu .= new \selling\SaleUi()->getExportDropdownList(
			$eStructure->conf(Configuration::class)['pdfGrid'],
			'data-ajax="/selling/sale:downloadPdfCollection?template=@template"',
			'data-ajax="/selling/sale:downloadCsvCollection"',
			$eStructure->canManage(),
			TRUE,
			s("ventes")
		);

		$menu .= '<a data-url="/vente/" data-confirm="'.s("Vous allez entrer dans le mode de préparation de commandes. Voulez-vous continuer ?").'" class="batch-prepare batch-item">';
			$menu .= \Asset::icon('person-workspace');
			$menu .= '<span style="letter-spacing: -0.2px">'.s("Préparer<br/>les commandes").'</span>';
		$menu .= '</a>';

		$danger = '<a data-ajax-submit="/selling/sale:doDeleteCollection" data-confirm="'.s("Confirmer la suppression de ces ventes ?").'" data-batch-test="accept-delete" data-batch-not-only="hide" class="batch-item">';
			$danger .= \Asset::icon('trash');
			$danger .= '<span>'.s("Supprimer").'</span>';
		$danger .= '</a>';

		return \util\BatchUi::group('batch-sale', $menu, $danger, title: s("Pour les ventes sélectionnées"));

	}

	protected function getDocuments(Sale $eSale, \Collection $ccPdf, string $origin): string {

		if($eSale['items'] > 0) {

			$list = [
				$this->getOrderFormDocuments($eSale, $ccPdf[Pdf::ORDER_FORM] ?? new \Collection(), $origin),
				$this->getDeliveryNoteDocument($eSale, $ccPdf->offsetExists(Pdf::DELIVERY_NOTE) ? $ccPdf[Pdf::DELIVERY_NOTE]->first() : new Pdf(), $origin),
				$this->getInvoiceDocument($eSale, $origin)
			];

		} else {
			$list = [NULL, NULL, NULL];
		}

		if($origin === 'list') {

			$h = '';

			foreach($list as $position => $document) {
				$h .= '<td class="text-center td-min-content sale-document-cell sale-document-cell-'.$position.'">'.($document ?? '').'</td>';
			}

		} else {

			if(array_filter($list)) {
				$h = '<div class="sale-documents sale-documents-'.$origin.'">';
					$h .= implode('', $list);
				$h .= '</div>';
			} else {
				$h = '';
			}

		}

		return $h;

	}

	protected function getInvoiceDocument(Sale $eSale, string $origin): ?string {

		\Asset::css('selling', 'invoice.css');

		if($eSale->acceptInvoice() === FALSE) {
			return NULL;
		}

		if($eSale['invoice']->empty()) {

			if(
				$eSale->canDocument(Pdf::INVOICE) and
				$eSale->acceptGenerateInvoice()
			) {

				$document = '<a href="/selling/invoice:create?customer='.$eSale['customer']['id'].'&sale='.$eSale['id'].'&origin=sales" class="btn sale-document sale-document-new">';
					$document .= '<div class="sale-document-name">'.\selling\SellingSetting::INVOICE.'</div>';
					$document .= '<div class="sale-document-status">';
						$document .= \Asset::icon('plus');
					$document .= '</div>';
				$document .= '</a> ';

				return $document;

			} else {
				return NULL;
			}

		} else {

			$eInvoice = $eSale['invoice'];

			$label = PdfUi::getName(Pdf::INVOICE, $eInvoice);
			if($eInvoice['number'] !== NULL) {
				$label .= ' '.encode($eInvoice['number']);
			}

			$dropdown = match($origin) {
				'list' => 'bottom-end',
				'element' => 'bottom-start',
			};

			$document = '<a class="btn sale-document" data-dropdown="'.$dropdown.'">';
				$document .= '<div class="sale-document-name">';
					$document .= \selling\SellingSetting::INVOICE;
				$document .= '</div>';
				$document .= '<div class="sale-document-status">';

					if($eSale['invoice']['emailedAt']) {
						$document .= \Asset::icon('check-all');
					} else {
						$document .= \Asset::icon('check');
					}

				$document .= '</div>';
				$document .= '<div class="sale-document-count">';
					$document .= count($eInvoice['sales']);
				$document .= '</div>';
			$document .= '</a> ';

			$document .= '<div class="dropdown-list">';
				$document .= '<div class="dropdown-title">';
					$document .= $label;
					$document .= '  '.InvoiceUi::getStatusBadge($eInvoice);
					$document .= '<div class="font-sm">';
						$document .= \util\DateUi::numeric($eInvoice['date']).'  ';
					$document .= '</div>';
				$document .= '</div>';

				$document .= '<a href="/facture/'.($eSale['invoice']['id']).'" class="dropdown-item">'.s("Consulter la facture").'</a>';

				if($eInvoice->acceptDownload()) {
					$document .= '<a href="'.InvoiceUi::downloadUrl($eSale['invoice']).'" data-ajax-download data-waiter class="dropdown-item">'.s("Télécharger le PDF").'</a>';
				}

			$document .= '</div>';

			return $document;

		}

	}

	protected function getDepositDocument(Sale $eSale): ?string {

		\Asset::css('selling', 'invoice.css');

		$eSale->expects(['cPayment']);

		if(
			$eSale->canDocument(Pdf::INVOICE) === FALSE or
			$eSale->acceptGenerateDepositInvoice() === FALSE
		) {
			return NULL;
		}

		$cPaymentDepositCreate = $eSale['cPayment']->find(fn($ePayment) => $ePayment->acceptDeposit());

		if($cPaymentDepositCreate->empty()) {
			return NULL;
		}

		$document = '<div style="margin-top: 0.5rem">';
			$document .= '<a href="/selling/invoice:create?customer='.$eSale['customer']['id'].'&sale='.$eSale['id'].'&origin=sales" data-dropdown="bottom-center" class="btn btn-sm btn-outline-primary dropdown-toggle">';
				$document .= \Asset::icon('plus-circle').' '.s("Facturer un acompte");
			$document .= '</a>';
			$document .= '<div class="dropdown-list">';
				$document .= '<div class="dropdown-title">'.s("Créer une facture d'acompte pour un paiement").'</div>';
				foreach($cPaymentDepositCreate as $ePayment) {
					$document .= '<a href="/selling/invoice:createDeposit?payment='.$ePayment['id'].'" class="dropdown-item">'.s("{method} de {amount} payé le {date}", ['method' => encode($ePayment['methodName']), 'amount' => \util\TextUi::money($ePayment['amountIncludingVat']), 'date' => \util\DateUi::numeric($ePayment['paidAt'])]).'</a>';
				}
			$document .= '</div>';
		$document .= '</div> ';

		return $document;

	}

	protected function getOrderFormDocuments(Sale $eSale, \Collection $cPdf, string $origin): ?string {

		if($eSale->acceptOrderForm() === FALSE) {
			return NULL;
		}

		if($cPdf->empty()) {

			if(
				$eSale->acceptGenerateOrderForm() and
				$eSale->canDocument(Pdf::ORDER_FORM)
			) {

				$h = '<a href="/selling/sale:generateOrderForm?id='.$eSale['id'].'" class="btn sale-document sale-document-new">';
					$h .= '<div class="sale-document-name">'.SellingSetting::ORDER_FORM.'</div>';
					$h .= '<div class="sale-document-status">';
						$h .= \Asset::icon('plus');
					$h .= '</div>';
				$h .= '</a> ';

			} else {
				$h = '';
			}

		} else {

			$ePdfLast = $cPdf->first();

			$consistency = (
				$eSale['preparationStatus'] !== Sale::DRAFT or
				$eSale['crc32'] === NULL or  // Historique
				$ePdfLast['crc32'] === NULL or // Historique
				$eSale['crc32'] === $ePdfLast['crc32']
			);

			$dropdown = match($origin) {
				'list' => 'bottom-end',
				'element' => 'bottom-start',
			};

			$h = '<a class="btn sale-document '.($consistency ? '' : 'sale-document-inconsistency').'" data-dropdown="'.$dropdown.'">';
				$h .= '<div class="sale-document-name">'.SellingSetting::ORDER_FORM.'</div>';
				$h .= '<div class="sale-document-status">';

					if($ePdfLast['emailedAt']) {
						$h .= \Asset::icon('check-all');
					} else {
						$h .= \Asset::icon('check');
					}

				$h .= '</div>';
			$h .= '</a> ';

			$h .= '<div class="dropdown-list">';
				$h .= '<div class="dropdown-title">';
					$h .= s("Devis");
					if($ePdfLast['emailedAt']) {
						$h .= ' <span class="badge badge-success">'.s("Envoyé").'</span>';
					}
					$h .= '<div class="font-sm">';
						$h .= \util\DateUi::numeric($eSale['createdAt'], \util\DateUi::DATE);
						if($ePdfLast['version'] > 1) {
							$h .= ' '.s("| Version {value}", $ePdfLast['version']);
						}
					$h .= '</div>';
					if($consistency === FALSE) {
						$h .= '<div class="util-block-danger mt-1" style="max-width: 20rem">'.s("La vente a été modifiée et le devis n'est plus à jour. Vous devriez en générer une nouvelle version.").'</div>';
					}
				$h .= '</div>';

				$h .= $this->getDownloadDocument($eSale, $ePdfLast);

				if($eSale->acceptGenerateOrderForm()) {
					$h .= '<a href="/selling/sale:generateOrderForm?id='.$eSale['id'].'" class="dropdown-item">'.s("Générer une nouvelle version").'</a>';
				}

				$cPdfOther = $cPdf->slice(1);

				if($cPdfOther->notEmpty()) {
					$h .= '<div class="dropdown-divider"></div>';
					$h .= '<div class="dropdown-subtitle">'.s("Anciennes versions").'</div>';
				}

				foreach($cPdfOther as $ePdf) {

					$label = s("Version {value}", $ePdf['version']);

					if($ePdf['content']->notEmpty()) {
						$h .= '<a href="'.PdfUi::url($ePdf).'" data-ajax-download data-waiter class="dropdown-item">'.$label.'</a>';
					} else {
						$h .= '<span class="dropdown-item">';
							$h .= '<span class="sale-document-forbidden">'.$label.'</span>';
							$h .= ' <span class="sale-document-expired">'.s("Document expiré").'</span>';
						$h .= '</span>';
					}

				}

			$h .= '</div>';

		}

		return $h;

	}

	protected function getDeliveryNoteDocument(Sale $eSale, Pdf $ePdf, string $origin): ?string {

		if($eSale->acceptDeliveryNote() === FALSE) {
			return NULL;
		}

		if($ePdf->empty()) {

			if(
				$eSale->acceptGenerateDeliveryNote() and
				$eSale->canDocument(Pdf::DELIVERY_NOTE)
			) {

				$h = '<a href="/selling/sale:generateDeliveryNote?id='.$eSale['id'].'" class="btn sale-document sale-document-new">';
					$h .= '<div class="sale-document-name">'.s("BL").'</div>';
					$h .= '<div class="sale-document-status">';
						$h .= \Asset::icon('plus');
					$h .= '</div>';
				$h .= '</a> ';

			} else {
				$h = '';
			}

		} else {

			$dropdown = match($origin) {
				'list' => 'bottom-end',
				'element' => 'bottom-start',
			};

			$consistency = (
				$eSale['crc32'] === NULL or  // Historique
				$ePdf['crc32'] === NULL or // Historique
				$eSale['crc32'] === $ePdf['crc32']
			);

			$h = '<a class="btn sale-document '.($consistency ? '' : 'sale-document-inconsistency').'" data-dropdown="'.$dropdown.'">';
				$h .= '<div class="sale-document-name">'.SellingSetting::DELIVERY_NOTE.'</div>';
				$h .= '<div class="sale-document-status">';

					if($ePdf['emailedAt']) {
						$h .= \Asset::icon('check-all');
					} else {
						$h .= \Asset::icon('check');
					}

				$h .= '</div>';
			$h .= '</a> ';

			$h .= '<div class="dropdown-list">';
				$h .= '<div class="dropdown-title">';
					$h .= s("Bon de livraison");
					if($ePdf['emailedAt']) {
						$h .= ' <span class="badge badge-success">'.s("Envoyé").'</span>';
					}
					if($eSale['deliveryNoteDate'] !== NULL) {
						$h .= '<div class="font-sm">'.\util\DateUi::numeric($eSale['deliveryNoteDate']).'</div>';
					}
					if($consistency === FALSE) {
						$h .= '<div class="util-block-danger mt-1" style="max-width: 20rem">'.s("La vente a été modifiée et le bon de livraison n'est plus à jour. Vous devriez en générer une nouvelle version.").'</div>';
					}
				$h .= '</div>';

				$h .= $this->getDownloadDocument($eSale, $ePdf);

				if($eSale->canDocument(Pdf::DELIVERY_NOTE)) {

					if($eSale->acceptGenerateDeliveryNote()) {
						$h .= '<a href="/selling/sale:generateDeliveryNote?id='.$eSale['id'].'" class="dropdown-item">'.s("Générer une nouvelle version").'</a>';
					}

					if($eSale->canManage()) {

						$h .= '<div class="dropdown-divider"></div>';
						$h .= ' <a data-ajax="/selling/sale:doDeleteDocument" post-id="'.$ePdf['id'].'" data-confirm="'.s("Voulez-vous vraiment supprimer ce bon de livraison ?").'" class="dropdown-item">'.s("Supprimer").'</a>';

					}

				$h .= '</div>';

			}

		}

		return $h;

	}

	public function getDownloadDocument(Sale $eSale, Pdf $ePdf): string {

		$h = '';

		if($ePdf->acceptSend()) {

			$confirm = match($ePdf['type']) {
				Pdf::ORDER_FORM => s("Confirmer l'envoi du devis au client par e-mail ?"),
				Pdf::DELIVERY_NOTE => s("Confirmer l'envoi du bon de livraison au client par e-mail ?"),
			};

			$h .= '<a data-ajax="/selling/sale:doSendDocument" post-id="'.$eSale['id'].'" post-type="'.$ePdf['type'].'" data-confirm="'.$confirm.'" class="dropdown-item">'.s("Envoyer au client par e-mail").'</a>';

		}

		if($ePdf['content']->notEmpty()) {
			$h .= '<a href="'.PdfUi::url($ePdf).'" data-ajax-download data-waiter class="dropdown-item">'.s("Télécharger").'</a>';
		} else {
			$h .= '<span class="dropdown-item">';
				$h .= '<span class="sale-document-forbidden">'.s("Télécharger").'</span>';
				$h .= ' <span class="sale-document-expired">'.s("Document expiré").'</span>';
			$h .= '</span>';
		}

		return $h;

	}

	/**
	 * L'état d'une vente porte la teinte et le poids d'une marque dans la géométrie d'un bouton :
	 * ce qu'on peut changer s'ouvre au clic et en a la hauteur, ce qu'on ne peut que lire porte le
	 * point, ce qui ne peut plus changer porte le cadenas.
	 */
	public function getPreparationStatusForUpdate(Sale $eSale): string {

		$label = self::getPreparationStatusLabel($eSale);
		$badge = 'btn btn-badge btn-sm badge badge-'.$eSale['preparationStatus'];

		if(
			$eSale->assertWrite() === FALSE or
			$eSale->isMarketSale()
		) {
			return '<span class="'.$badge.' btn-readonly badge-dot">'.$label.'</span>';
		}

		if($eSale['closed']) {
			return '<span class="btn btn-badge btn-sm btn-readonly badge badge-primary">'.s("Clôturé").'  '.\Asset::icon('lock-fill').'</span>';
		}

		if($eSale->acceptUpdatePreparationStatus() === FALSE) {
			return '<span class="'.$badge.' btn-readonly">'.$label.'  '.\Asset::icon('lock-fill').'</span>';
		}

		$button = function(string $preparationStatus, ?string $confirm = NULL) use ($eSale) {

			// Livrer est refusé tant que la structure n'a pas ses informations légales (SaleLib::updatePreparationStatusCollection()) :
			// le geste mène au formulaire qui les demande plutôt qu'à ce refus
			if($preparationStatus === Sale::DELIVERED and $eSale['structure']->isLegalInfo() === FALSE) {
				$h = '<a href="/structure/structure:updateLegal?id='.$eSale['structure']['id'].'" class="dropdown-item">';
			} else {
				$h = '<a data-ajax="/selling/sale:doUpdate'.ucfirst($preparationStatus).'Collection" post-ids="'.$eSale['id'].'" class="dropdown-item" '.($confirm ? attr('data-confirm', $confirm) : '').'>';
			}
				$h .= \Asset::icon('arrow-right').'  <span class="badge badge-'.$preparationStatus.'">'.self::p('preparationStatus')->values[$preparationStatus].'</span>';
			$h .= '</a>';

			return $h;

		};

		$link = function(string $to) use ($eSale, $badge, $label) {

			if($to) {

				$h = '<a data-dropdown="bottom-start" data-dropdown-id="sale-dropdown-'.$eSale['id'].'" data-dropdown-hover="true" class="'.$badge.' dropdown-toggle">'.$label.'</a>';
				$h .= '<div data-dropdown-id="sale-dropdown-'.$eSale['id'].'-list" class="dropdown-list">';
					$h .= $to;
				$h .= '</div>';

			} else {

				$h = '<span class="'.$badge.' btn-readonly badge-dot">'.$label.'</span>';

			}

			return $h;

		};

		$h = '';

		if($eSale->isMarket()) {

			switch($eSale['preparationStatus']) {

				case Sale::CANCELED :
					$h = $link(
						$button(Sale::CONFIRMED)
					);
					break;

				case Sale::DRAFT :
					$h = $link(
						$button(Sale::CONFIRMED)
					);
					break;

				case Sale::CONFIRMED :
					$to = '';
					if($eSale->acceptStatusSelling()) {
						$to .= $button(Sale::SELLING, s("Vous allez commencer votre vente avec la caisse enregistreuse ! Les quantités des produits que vous avez saisies pour préparer cette vente seront remises à zéro et vous pourrez commencer à enregistrer les commandes des clients. C'est parti ?"));
					}
					if($eSale->acceptStatusSelling() and $eSale->acceptStatusCanceled()) {
						$to .= '<div class="dropdown-divider"></div>';
					}
					if($eSale->acceptStatusCanceled()) {
						$to .= $button(Sale::CANCELED);
					}
					$h = $link($to);
					break;

				case Sale::SELLING :
					$h = '<a href="'.SaleUi::urlMarketPage($eSale).'" class="'.$badge.'">'.s("En vente").'  '.\Asset::icon('cash-register').'</a>';
					break;

			};

		} else if($eSale->isPass()) {

			// La vente d'une livraison d'abonnement entre dans Livré et en sort par sa livraison (`pass\DeliveryLib`). La
			// page de la vente l'attache et le menu lit si son exercice est clos et si sa date est venue ; les listes ne la
			// chargent pas, et la livraison refuse alors le geste en le disant. Une livraison sans date, d'une offre à la
			// demande, reçoit celle du jour au geste.
			$to = '';
			$ePassDelivery = $eSale->offsetExists('ePassDelivery') ? $eSale['ePassDelivery'] : new \pass\Delivery();

			if(
				in_array($eSale['preparationStatus'], [Sale::CONFIRMED, Sale::PREPARED]) and
				(
					$ePassDelivery->empty() or
					($ePassDelivery->acceptDone() and ($ePassDelivery['date'] === NULL or $ePassDelivery->isDue()))
				)
			) {
				$to .= '<a data-ajax="/pass/delivery:doDoneSale" post-sale="'.$eSale['id'].'" class="dropdown-item">'.\Asset::icon('arrow-right').'  <span class="badge badge-'.Sale::DELIVERED.'">'.self::p('preparationStatus')->values[Sale::DELIVERED].'</span></a>';
			}

			if(
				$eSale['preparationStatus'] === Sale::DELIVERED and
				($ePassDelivery->empty() or $ePassDelivery->acceptUndo())
			) {
				$to .= '<a href="/pass/delivery:undoSale?sale='.$eSale['id'].'" class="dropdown-item">'.\Asset::icon('arrow-right').'  <span class="badge badge-'.Sale::CONFIRMED.'">'.self::p('preparationStatus')->values[Sale::CONFIRMED].'</span></a>';
			}

			if($eSale->acceptStatusConfirmed()) {
				$to .= $button(Sale::CONFIRMED);
			}

			if($eSale->acceptStatusPrepared()) {
				$to .= $button(Sale::PREPARED);
			}

			$h .= $link($to);

		} else {

			$to = '';

			if($eSale->acceptStatusDelivered()) {
				$to .= $button(Sale::DELIVERED);
			}

			if($eSale->acceptStatusConfirmed()) {
				$to .= $button(Sale::CONFIRMED);
			}

			if($eSale->acceptStatusPrepared()) {
				$to .= $button(Sale::PREPARED);
			}

			if($eSale->acceptStatusDraft()) {
				$to .= $button(Sale::DRAFT);
			}

			if($eSale->acceptStatusCanceled()) {
				$to .= '<div class="dropdown-divider"></div>';
				$to .= $button(Sale::CANCELED);
			}

			if($eSale->acceptDelete()) {
				$to .= '<div class="dropdown-divider"></div>';
				$to .= '<a data-ajax="/selling/sale:doDelete" post-id="'.$eSale['id'].'" class="dropdown-item" data-confirm="'.s("Confirmer la suppression de la vente ?").'">'.s("Supprimer la vente").'</a>';
			}

			$h .= $link($to);

		}

		return $h;

	}

	public static function getStatusBadge(Sale $eSale): string {

		return '<span class="badge '.self::getStatusTint($eSale['preparationStatus']).'">'.self::getPreparationStatusLabel($eSale).'</span>';

	}

	public static function getPreparationStatusLabel(Sale $eSale): string {

		if($eSale['preparationStatus'] === Sale::DELIVERED) {
			return self::getDeliveredName($eSale) ?? self::p('preparationStatus')->values[Sale::DELIVERED];
		}

		return self::p('preparationStatus')->values[$eSale['preparationStatus']];

	}

	/**
	 * Le nom de l'état Livré d'une vente qui ne livre rien, que l'état garde en base parce que sa facture, sa
	 * comptabilité et la clôture de l'exercice le lisent, ou NULL pour le nom du describer. La souscription d'un
	 * abonnement est Livré dès sa création, sans aucun panier remis ce jour-là. La place d'une formation passe à Livré
	 * quand elle est payée (`DateEnrollmentSaleLib::postPaymentSucceed()`), et se dit Payée comme une vente de caisse
	 * (`MarketUi::getSaleState()`), pour le réseau sur sa fiche comme pour l'inscrit dans ses commandes, dont les pages
	 * posent la ligne de la place (`DateEnrollmentSaleLib::fillBySales()`).
	 */
	public static function getDeliveredName(Sale $eSale): ?string {

		if($eSale->isPassSubscription()) {
			return s("Souscrit");
		}

		if(($eSale['eDateEnrollmentSale'] ?? new \payment\DateEnrollmentSale())->notEmpty()) {
			return s("Payée");
		}

		return NULL;

	}

	// La teinte d'un état, celle de sa marque dans la liste et de sa puce dans la recherche.
	public static function getStatusTint(string $preparationStatus): string {

		return match($preparationStatus) {
			Sale::DRAFT => 'badge-draft',
			Sale::BASKET => 'badge-basket',
			Sale::CONFIRMED => 'badge-confirmed',
			Sale::SELLING => 'badge-selling',
			Sale::PREPARED => 'badge-prepared',
			Sale::DELIVERED => 'badge-delivered',
			Sale::CANCELED => 'badge-canceled',
			Sale::EXPIRED => 'badge-expired',
		};

	}

	/**
	 * La pastille de l'état d'une commande, vue par son client, dans la forme de celle d'un abonnement (`PassUi::getStatus()`),
	 * qui partage avec elle la colonne de « Toutes mes commandes ». Une commande livrée ou annulée prend le ton de l'abonnement actif
	 * ou terminé. Le client ne suit pas la préparation : toute autre commande passée se dit Confirmé, dans la teinte de cet
	 * état, et un panier garde la sienne, l'orange de badge-warning disant une alerte. Il se dit Non confirmée, le mot du client,
	 * là où le describer, écrit pour le producteur, dit Panier.
	 */
	public static function getPreparationStatusForCustomer(Sale $eSale): string {

		// Un avoir ne se livre pas : « Avoir » dit ce qu'est la vente, pas un état, d'où la pastille sans point. Annulé,
		// il le dit, comme toute vente annulée
		if(
			$eSale->isCreditNote() and
			$eSale['preparationStatus'] !== Sale::CANCELED
		) {
			return '<span class="badge badge-neutral">'.s("Avoir").'</span>';
		}

		[$color, $label] = match($eSale['preparationStatus']) {
			Sale::DELIVERED => ['badge-success', self::getPreparationStatusLabel($eSale)],
			Sale::CANCELED => ['badge-neutral', self::getPreparationStatusLabel($eSale)],
			Sale::BASKET => ['badge-basket', s("Non confirmée")],
			default => ['badge-confirmed', self::p('preparationStatus')->values[Sale::CONFIRMED]],
		};

		return '<span class="badge '.$color.' badge-dot">'.$label.'</span>';

	}

	public static function getPaymentStatusForCustomer(Sale $eSale, bool $withColors = FALSE): string {

		switch($eSale['paymentStatus']) {

			case Sale::PARTIAL_PAID :
			case Sale::NOT_PAID :
				$class = 'color-text';
				$text = s("Non payé");
				break;

			case Sale::PAID :
			case Sale::OVERPAID :
				$class = 'color-success';
				$text = \Asset::icon('check').' '.s("Payé");
				break;

		};

		if($withColors) {
			return '<span class="'.$class.'">'.$text.'</span>';
		} else {
			return $text;
		}

	}

	public function getLabels(\structure\Structure $eStructure, \Collection $cSale): string {

		$h = '<h3>'.s("Générer les étiquettes des ventes aux professionnels en cours").'</h3>';

		if($cSale->empty()) {
			$h .= '<div class="util-empty">'.s("Il n'y a aucune vente confirmée ou préparée.").'</div>';
		} else {

			$h .= \main\DesignUi::getCallout('info', s("Les étiquettes de colisage incluent uniquement les produits d'origine végétale pour remplir vos obligations légales en matière d'étiquetage."));

			$form = new \util\FormUi();

			$h .= $form->open(NULL, ['action' => '/selling/sale:downloadLabels']);

				$h .= $form->hidden('id', $eStructure['id']);
				$h .= $form->hidden('checkSales', TRUE);

				$h .= '<div class="util-overflow-xs">';
					$h .= '<table class="tr-even">';
						$h .= '<thead>';
							$h .= '<tr>';
								$h .= '<th></th>';
								$h .= '<th class="text-center">'.s("Vente").'</th>';
								$h .= '<th>'.s("Client").'</th>';
								$h .= '<th class="text-center">'.s("Date").'</th>';
								$h .= '<th class="text-end">'.s("Montant").'</th>';
								$h .= '<th class="text-end hide-sm-down">'.s("Articles").'</th>';
							$h .= '</tr>';
						$h .= '</thead>';

						$h .= '<tbody>';

							foreach($cSale as $eSale) {

								$h .= '<tr>';
									$h .= '<td class="td-min-content selling-label-checkbox">'.$form->inputCheckbox('sales[]', $eSale['id']).'</td>';
									$h .= '<td class="td-min-content">'.SaleUi::link($eSale).'</td>';
									$h .= '<td>';
										$h .= CustomerUi::getCircle($eSale['customer']).' '.CustomerUi::link($eSale['customer']);
									$h .= '</td>';
									$h .= '<td class="text-center">'.\util\DateUi::numeric($eSale['deliveredAt']).'</td>';
									$h .= '<td class="text-end">';
										if($eSale['priceExcludingVat'] !== NULL) {
											$h .= \util\TextUi::money($eSale['priceExcludingVat']).' '.$eSale->getTaxes();
										}
									$h .= '</td>';
									$h .= '<td class="text-end hide-sm-down">'.$eSale['items'].'</td>';
								$h .= '</tr>';

							}

					$h .= '</tbody>';

				$h .= '</table>';
			$h .= '</div>';

			$h .= $form->submit(s("Générer les étiquettes"));

			$h .= $form->close();

			$h .= '<br/>';

		}

		$h .= '<h3>'.s("Modèle des étiquettes").'</h3>';

		$h .= '<div class="selling-label-example">';
			$h .= new PdfUi()->getLabel($eStructure, new Customer(), $eStructure);
		$h .= '</div>';

		$form = new \util\FormUi();

		$h .= $form->open(NULL, ['action' => '/selling/sale:downloadLabels']);

			$h .= $form->hidden('id', $eStructure['id']);
			$h .= $form->hidden('checkSales', FALSE);

			$h .= $form->submit(s("Générer des étiquettes vides"));

		$h .= $form->close();

		return $h;

	}

	public function getHeader(Sale $eSale): string {

		if($eSale->isComposition()) {
			return \main\DesignUi::getPageHeader(
				encode($eSale['compositionOf']['name']),
				// Le complément départage deux paniers du même nom, comme le sous-titre du panneau de composition (retour du 2026-12-06)
				context: BasketUi::hasAdditional($eSale['compositionOf']) ? encode($eSale['compositionOf']['additional']) : ''
			);
		}

		return \main\DesignUi::getPageHeader(
			SaleUi::getName($eSale),
			state: $this->getPreparationStatusForUpdate($eSale),
			settings: $this->getUpdate($eSale, 'btn-color-primary', $eSale->isSale() ? 'sale' : NULL)
		);

	}

	public function getContent(Sale $eSale, \Collection $cPdf, \Collection $cHistory): string {

		if($eSale->isComposition()) {
			return '';
		}

		$h = $this->getPresentation($eSale, $cPdf);
		$h .= \payment\OnlineRefundUi::getCardsBySale($eSale);

		$h .= $this->getStats($eSale);

		if(
			(
				($eSale->isMarket() and $eSale->isMarketPreparing() === FALSE) or
				($eSale->isMarket() === FALSE and $eSale['items'] > 0)
			)
		) {
			$h .= $this->getSummary($eSale);
		}

		$h .= $this->getCatalogs($eSale);

		return $h;

	}

	public function getPresentation(Sale $eSale, \Collection $cPdf): string {

		$h = '<div class="sale-presentation util-block stick-xs">';
			$h .= '<dl class="util-presentation util-presentation-2">';
				$h .= '<dt>'.s("Client").'</dt>';
				$h .= '<dd>'.CustomerUi::link($eSale['customer']).'</dd>';


				$h .= '<dt>'.s("Date de vente").'</dt>';
				$h .= '<dd>';

				$update = fn($content) => $eSale->acceptUpdateDeliveredAt() ? $eSale->quick('deliveredAt', $content) : $content;

				$h .= $update($eSale['deliveredAt'] ? \util\DateUi::numeric($eSale['deliveredAt'], \util\DateUi::DATE) : s("Non planifié"));
				$h .= '</dd>';

				if(
					$eSale->isSale() or
					$eSale->isMarketSale()
				) {

					$paymentStatusShown = $eSale['paymentStatusShown'] ?? NULL;

					if(
						$eSale['invoice']->empty() and
						$eSale->isSale()
					) {
						$payment = $this->getPayment($eSale, 'sale');
					} else if($eSale['invoice']->empty()) {

						$ePaymentRefundable = $eSale['ePaymentRefundable'];

						$payment = \payment\PaymentTransactionUi::getPaymentBoxShown($eSale, $paymentStatusShown, \payment\PaymentTransactionUi::getPaymentBox(
							$eSale,
							optimize: TRUE,
							afterStatus: \payment\OnlineRefundUi::getBadge($eSale).\payment\OnlineRefundUi::getReconnect($ePaymentRefundable),
							buttons: \payment\OnlineRefundUi::getButton($eSale, $ePaymentRefundable),
							paymentStatus: $paymentStatusShown,
							manual: $eSale->acceptManualPayment()
						));

					} else {
						$payment = \payment\PaymentTransactionUi::getPaymentBoxShown($eSale['invoice'], $paymentStatusShown, \payment\PaymentTransactionUi::getPaymentBox($eSale['invoice'], optimize: TRUE, afterStatus: \payment\OnlineRefundUi::getBadge($eSale['invoice']), isGrouped: count($eSale['invoice']['sales']) > 1, paymentStatus: $paymentStatusShown));
					}

					$payment .= $this->getDepositDocument($eSale);

					// Une vente annulée sans règlement, ou que le lecteur ne règle pas, n'a rien à dire sous ce libellé
					if($payment !== '') {
						$h .= '<dt>'.s("Mode de règlement").'</dt>';
						$h .= '<dd>'.$payment.'</dd>';
					}

				}

				if($eSale['shop']->notEmpty()) {

					$h .= '<dt>'.s("Boutique").'</dt>';
					$h .= '<dd>';
						if($eSale['shopDate']->notEmpty()) {
							$h .= '<a href="'.\shop\ShopUi::adminDateUrl($eSale['structure'], $eSale['shopDate']).'">'.encode($eSale['shop']['name']).'</a>';
						} else {
							$h .= '<a href="'.\shop\ShopUi::adminUrl($eSale['structure'], $eSale['shop']).'">'.encode($eSale['shop']['name']).'</a>';
						}
					$h .= '</dd>';

				}

				if($eSale['eDocument']->notEmpty()) {
					$h .= '<dt>'.\external\DocumentUi::getSaleLabel($eSale['eDocument']).'</dt>';
					$h .= '<dd>'.\external\DocumentUi::getIdentification($eSale['eDocument']).'</dd>';
					if($eSale['eDocument']['cDocumentDeducted']->notEmpty()) {
						$h .= '<dt>'.s("Déjà importé").'</dt>';
						$h .= '<dd>'.\external\DocumentUi::getSaleDeducted($eSale['eDocument']['cDocumentDeducted']).'</dd>';
					}
				}

				// La vente d'une livraison d'abonnement, réglée avec la vente de sa souscription
				if($eSale['ePassDelivery']->notEmpty()) {
					$h .= \pass\DeliveryUi::getSalePresentation($eSale['ePassDelivery']);
				}

				// L'avoir d'un abonnement, sans rang ni règlement : un avoir de résiliation couvre plusieurs livraisons
				if($eSale['ePassCredited']->notEmpty()) {
					$h .= \pass\PassUi::getCreditNotePresentation($eSale['ePassCredited']);
				}

				if($eSale['eDistribution']->notEmpty()) {
					$h .= '<dt>'.s("Distribution").'</dt>';
					$h .= '<dd>'.\amap\DistributionUi::getDayTitle($eSale['shopDate']['deliveryDate']).'</dd>';
				}

				if(
					$eSale['shop']->notEmpty() or
					$eSale->hasDeliveryAddress()
				) {

					$h .= '<dt>'.s("Mode de livraison").'</dt>';
					$h .= '<dd>';
						if($eSale['shopPoint']->notEmpty()) {
							$h .= \shop\PointUi::p('type')->values[$eSale['shopPoint']['type']];
							$h .= '<div class="sale-display-address">';
								$h .= match($eSale['shopPoint']['type']) {
									\shop\Point::HOME => '<a href="'.$eSale->getDeliveryAddressLink().'" target="_blank" class="color-muted">'.$eSale->getDeliveryAddress('html', $eSale['structure']).'</a>',
									\shop\Point::PLACE => encode($eSale['shopPoint']['name'])
								};
							$h .= '</div>';
						} else if($eSale->hasDeliveryAddress()) {
							$h .= '<a href="'.$eSale->getDeliveryAddressLink().'" target="_blank" class="color-muted">'.$eSale->getDeliveryAddress('html', $eSale['structure']).'</a>';
						}
					$h .= '</dd>';

				}

				if($eSale->acceptAnyDocument()) {

					$h .= '<dt>'.s("Documents").'</dt>';
					$h .= '<dd>';
						$h .= $this->getDocuments($eSale, $cPdf, 'element');
					$h .= '</dd>';

				}

				if($eSale->isMarket()) {

					$h .= '<dt>'.s("Caisse enregistreuse").'</dt>';
					$h .= '<dd>';
						$h .=  \util\TextUi::switch([
							'disabled' => TRUE,
						], TRUE, s("Activé"));
					$h .= '</dd>';
			}

			$h .= '</dl>';

		$h .= '</div>';

		return $h;

	}

	public function getStats(Sale $eSale): string {

		$h = '';

		if($eSale->isMarket()) {

			if($eSale['preparationStatus'] === Sale::CONFIRMED) {

				if($eSale['deliveredAt'] > \Clock::date()) {

					$h .= '<div class="util-block color-white bg-selling mb-2">';
						$h .= '<h4>'.s("Votre vente aura lieu le {value}", \util\DateUi::numeric($eSale['deliveredAt'])).'</h4>';
						$h .= '<p>'.s("Vous pourrez accéder au logiciel de caisse à partir de ce jour là, mais vous pouvez toujours paraméter les produits disponibles dans la caisse.").'</p>';
					$h .= '</div>';

				} else {

					$h .= $this->getMarketStart(
						$eSale,
						s("Votre marché commence aujourd'hui"),
						s("Choisissez la caisse avec laquelle vous encaissez ce marché. Les quantités des produits que vous avez saisies pour préparer cette vente seront remises à zéro.")
					);

				}

				$h .= \payment\TerminalUi::getPreparation($eSale);
				$h .= $this->getTerminalPromotion($eSale);

			} else if($eSale['preparationStatus'] === Sale::SELLING) {
				$lead = p("{amount} encaissés en {value} vente.", "{amount} encaissés en {value} ventes.", $eSale['marketSales'], ['amount' => \util\TextUi::money($eSale['priceIncludingVat'])]);

				if($eSale['marketSaleOnline'] or $eSale['marketDeviceEngaged']) {
					$lead .= ' '.s("Reprenez la caisse avec laquelle vous encaissez ce marché.");
				} else {
					$lead .= ' '.s("Choisissez la caisse avec laquelle vous encaissez ce marché.");
				}

				$h .= $this->getMarketStart($eSale, s("Le marché est ouvert"), $lead);
				$h .= $this->getTerminalPromotion($eSale);
			} else if($eSale['closed']) {
				$h .= '<div class="sale-closed">';
					$h .= \Asset::icon('lock-fill').' ';
					$h .= s("Cette vente est clôturée et n'est plus modifiable, mais vous pouvez toujours <link>consulter la caisse enregistreuse</link> en lecture seule.", ['link' => '<a href="'.SaleUi::urlMarketPage($eSale).'">']);
				$h .= '</div>';
			} else {

			}
		} else {

			if($eSale['closed']) {
				$h .= '<div class="sale-closed">';
					$h .= \Asset::icon('lock-fill').' ';
					$h .= s("Cette vente est clôturée, elle n'est plus modifiable.");
				$h .= '</div>';
			}

		}

		return $h;

	}

	/**
	 * Les deux caisses d'un marché, côte à côte : celle qu'on ouvre est celle du marché, qu'une vente en ligne, un poste
	 * de caisse en service ou une vente d'appareil engagent ensuite (`MarketLib::applyDeviceChoice()`). Tant que le
	 * marché n'est pas ouvert, le bouton l'ouvre d'abord, puis mène à la caisse choisie. Une carte ne garde son bouton
	 * que si le droit de sa caisse l'accorde, pour qu'un bouton offert mène où il dit.
	 */
	protected function getMarketStart(Sale $eSale, string $title, string $lead): string {

		\Asset::css('selling', 'sale.css');

		$selling = ($eSale['preparationStatus'] === Sale::SELLING);

		$device = $selling ?
			'href="'.SaleUi::urlMarketDevice($eSale).'" data-ajax-navigation="never"' :
			'data-ajax="/selling/sale:doUpdateSellingCollection" post-ids="'.$eSale['id'].'" post-device="1" data-confirm="'.s("C'est parti ?").'"';

		$online = $selling ?
			'href="'.SaleUi::urlMarket($eSale).'"' :
			'data-ajax="/selling/sale:doUpdateSellingCollection" post-ids="'.$eSale['id'].'" post-device="0" data-confirm="'.s("C'est parti ?").'"';

		// Une caisse fermée pour ce marché ne propose plus son bouton, et dit ce qui la rouvre
		if($eSale->acceptMarketDeviceSession()) {
			$deviceFoot = '<a '.$device.' class="btn btn-xl btn-secondary sale-market-choice-open">'.\Asset::icon('cash-register').' '.s("Ouvrir la nouvelle version").'</a>';
		} else {
			$deviceFoot = '<p class="sale-market-choice-reason">'.s("Ce marché a une vente créée avec l'ancienne caisse, il s'encaisse avec elle jusqu'à sa clôture.").'</p>';
		}

		if($eSale->acceptCreateMarketSaleOnline()) {
			$onlineFoot = '<a '.$online.' class="btn btn-xl btn-outline-primary sale-market-choice-open">'.s("Ouvrir l'ancienne caisse").'</a>';
		} else if($eSale['marketDeviceSold']) {
			$onlineFoot = '<p class="sale-market-choice-reason">'.s("Ce marché a une vente encaissée avec la nouvelle version, il s'encaisse avec elle jusqu'à sa clôture.").'</p>';
		} else {
			$onlineFoot = '<p class="sale-market-choice-reason">'.s("Un poste de caisse est en service sur ce marché. Rendez-le pour rouvrir l'ancienne caisse.").'</p>';
		}

		$h = '<div class="sale-market-start">';
			$h .= '<h2 class="mb-1">'.$title.'</h2>';
			$h .= '<p class="color-muted">'.$lead.'</p>';
			$h .= '<div class="util-cards util-cards-2">';
				$h .= '<div class="util-card util-card-gap sale-market-choice '.($eSale->acceptMarketDeviceSession() ? '' : 'sale-market-choice-closed').'">';
					$h .= '<h3 class="util-card-title">'.s("Nouvelle version").' '.\structure\FeatureUi::getBetaStamp().'</h3>';
					$h .= '<ul class="sale-market-choice-list">';
						$h .= '<li class="sale-market-choice-item">'.\Asset::icon('phone').' <span>'.s("Un poste par vendeur").'</span></li>';
						$h .= '<li class="sale-market-choice-item">'.\Asset::icon('wifi').' <span>'.s("Sans réseau, la caisse continue à fonctionner avec l'offre Gestion ou Pilotage").'</span></li>';
					$h .= '</ul>';
					$h .= '<div class="util-card-foot">'.$deviceFoot.'</div>';
				$h .= '</div>';
				$h .= '<div class="util-card util-card-gap sale-market-choice '.($eSale->acceptCreateMarketSaleOnline() ? '' : 'sale-market-choice-closed').'">';
					$h .= '<h3 class="util-card-title">'.s("Ancienne caisse").'</h3>';
					$h .= '<ul class="sale-market-choice-list">';
						$h .= '<li class="sale-market-choice-item">'.\Asset::icon('hourglass-split').' <span>'.s("Chaque vente attend le réseau pour s'enregistrer").'</span></li>';
						$h .= '<li class="sale-market-choice-item">'.\Asset::icon('wifi-off').' <span>'.s("Sans réseau, la caisse s'arrête").'</span></li>';
					$h .= '</ul>';
					$h .= '<div class="util-card-foot">'.$onlineFoot.'</div>';
				$h .= '</div>';
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	protected function getTerminalPromotion(Sale $eSale): string {

		if($eSale['terminalPromotion'] === NULL) {
			return '';
		}

		return \payment\TerminalUi::getPromotion($eSale['structure'], $eSale['terminalPromotion'], 'market');

	}

	public function getCatalogs(Sale $eSale): string {

		// Une composition garde le catalogue qui lui donne ses prix, sans que ses articles en soient construits
		if(
			$eSale['catalogs'] === NULL or
			$eSale->isComposition()
		) {
			return '';
		}

		$h = '<h3>'.p("Catalogue", "Catalogues", count($eSale['catalogs'])).'</h3>';

		$h .= '<p class="util-annotation">'.p("Cette vente a été initialisée à partir d'un catalogue en date du {date}.", "Cette vente a été initialisée à partir de plusieurs catalogues en date du {date}.", count($eSale['catalogs']), ['date' => \util\DateUi::numeric($eSale['createdAt'], \util\DateUi::DATE)]).'</p>';

		$catalogs = [];

		foreach($eSale['cCatalog?']() as $eCatalog) {

			if($eCatalog['status'] === \catalog\Catalog::DELETED) {
				$catalogs[] = '<span class="btn btn-lg btn-outline-primary disabled" style="margin: 0.125rem 0">'.s("Catalogue supprimé").'</span>';
			} else {
				$catalogs[] = '<a href="'.\structure\StructureUi::urlSellingCatalog($eSale['structure']).'?catalog='.$eCatalog['id'].'" class="btn btn-lg btn-outline-primary" style="margin: 0.125rem 0">'.encode($eCatalog['name']).'</a>';
			}

		}

		$h .= '<div class="mb-2">'.implode(', ', $catalogs).'</div>';


		return $h;

	}

	public function getSummary(Sale $eSale): string {

		// La fiche seule pose le trop-perçu (`\payment\OverpaidLib::fill()`), celle d'une vente de marché ne le choisit pas
		if($eSale->offsetExists('overpaidAccept')) {
			$h = $this->getSaleSummary($eSale, \payment\OverpaidUi::getSummaryRows($eSale));
			$h .= \payment\OverpaidUi::getSummaryWarning($eSale);
		} else {
			$h = $this->getSaleSummary($eSale);
		}

		if($eSale['vatApplication'] !== Sale::NORMAL) {

			$h .= \main\DesignUi::getCallout(
				'info',
				\Asset::icon('exclamation-circle').'  '.match($eSale['vatApplication']) {
					Sale::INTRACOM => s("Il n'y a pas de mention de TVA sur cette vente, car votre client est sous le régime de l'<b>autoliquidation intra-communautaire</b>."),
					Sale::EXTRACOM => s("Il n'y a pas de mention de TVA sur cette vente, car votre client est sous le régime des <b>exportations extra-communautaires</b>."),
				}
			);

		}

		if(
			$eSale->isMarket() and
			$eSale['closed']
		) {
			$h .= $this->getMarketSummary($eSale);
		}

		return $h;

	}

	/**
	 * Les règlements du marché par mode, chacun avec le nombre de ventes qui le portent (`sales`), que la page pose par
	 * `\payment\PaymentMarketLib::applySales()`.
	 */
	public function getMarketSummary(Sale $eSale, array $hide = []): string {

		if($eSale['cPayment']->empty()) {
			return '';
		}

		$hasAccounting = (
			in_array('register', $hide) === FALSE and
			(
				$eSale['cRegister']->notEmpty() or
				array_any($eSale['methodSummary'], fn($summary) => ($summary['isBank'] or $summary['handled'] or $summary['imported'] > 0 or $summary['reconciled'] > 0 or $summary['ignored'] > 0 or $summary['accounted'] > 0))
			)
		);

		$h = '<h3>'.s("Modes de règlement").'</h3>';

		$h .= '<div class="'.($hasAccounting ? 'util-overflow-sm' : '').' stick-xs">';
			$h .= '<table class="tr-even mb-2">';
				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th></th>';
						$h .= '<th class="text-end">'.s("Ventes").'</th>';
						$h .= '<th class="text-end">'.s("Montant encaissé").'</th>';
						if($hasAccounting) {
							$h .= '<th>'.s("Comptabilité").'</th>';
						}
					$h .= '</tr>';
				$h .= '</thead>';

				$h .= '<tbody>';

					foreach($eSale['cPayment'] as $ePayment) {

						$eMethod = $ePayment['method'];

						$h .= '<tr>';

							$h .= '<td>'.encode($eMethod['name']).'</td>';
							$h .= '<td class="text-end">'.$ePayment['sales'].'</td>';
							$h .= '<td class="text-end">'.\util\TextUi::money($ePayment['amountIncludingVat']).'</td>';

							if($hasAccounting) {
								$h .= '<td>'.$this->getMarketMethodCell($eSale['methodSummary'][$ePayment['id']], $eSale['cRegister'], $eSale['structure']).'</td>';
							}

						$h .= '</tr>';

					}

				$h .= '</tbody>';

			$h .= '</table>';
		$h .= '</div>';

		return $h;

	}

	protected function getMarketMethodCell(array $summary, \Collection $cRegister, \structure\Structure $eStructure): string {

		$ePaymentGroup = $summary['ePaymentGroup'];

		$cRegisterMethod = $cRegister->find(fn($eRegister) => $eRegister['paymentMethod']->is($ePaymentGroup['method']));
		// \cash\ vit dans accounting/, absent de la version publique : NULL y tient lieu d'élément vide, l'argument `default` étant évalué à l'appel
		$eRegisterLinked = $cRegister->empty() ? NULL : $cRegisterMethod->find(fn($eRegister) => $eRegister->isSumupLinked(), limit: 1, default: new \cash\Register());

		$register = fn(\cash\Register $eRegister) => '<a href="'.\structure\StructureUi::urlCash($eRegister).'" class="btn btn-xs btn-outline-primary">'.\cash\RegisterUi::getName($eRegister).'</a>';
		$done = fn(string $text, string $icon = 'check-circle') => '<span class="color-success">'.\Asset::icon($icon).' '.$text.'</span>';

		if($summary['handled']) {

			return match($summary['handledBy']) {
				\payment\PaymentMarketLib::HANDLED_CASH => ($summary['eRegister']->notEmpty() ? $register($summary['eRegister']).' ' : '').$done(s("Importé")),
				\payment\PaymentMarketLib::HANDLED_BANK => $done(s("Rapproché en banque")),
				\payment\PaymentMarketLib::HANDLED_IGNORED => '<span class="color-muted">'.s("Ignoré").'</span>'.(
					// Un groupé parti en comptabilité pendant qu'il était ignoré le reste (`\cash\SuggestionLib::cancelIgnore()`)
					($ePaymentGroup['accountingHash'] === NULL) ?
						' <a data-ajax="'.\structure\StructureUi::urlConnected('/cash/suggestion:doCancelIgnore').'" post-source="'.\cash\Cash::SELL_SALE.'" post-reference="'.$ePaymentGroup['id'].'" class="btn btn-xs btn-outline-primary">'.s("Annuler").'</a>' :
						''
				),
				\payment\PaymentMarketLib::HANDLED_ACCOUNTING => $done(s("En comptabilité"), 'journal-bookmark'),
			};

		}

		$parts = [];

		if($summary['imported'] > 0) {

			if($summary['reconciledRegister'] > 0) {
				$imported = ($summary['waiting'] === 0 and $summary['ignored'] === 0) ?
					p("{value} rapprochée", "{value} rapprochées", $summary['reconciledRegister']) :
					p("{value} rapprochée, {amount} importés", "{value} rapprochées, {amount} importés", $summary['reconciledRegister'], ['amount' => \util\TextUi::money($summary['importedAmount'])]);
			} else {
				$imported = p("{value} importée, {amount}", "{value} importées, {amount}", $summary['imported'], ['amount' => \util\TextUi::money($summary['importedAmount'])]);
			}

			$parts[] = $done($imported);

		}

		if($summary['reconciled'] > 0) {
			$parts[] = $done(
				($summary['waiting'] === 0 and $summary['imported'] === 0 and $summary['accounted'] === 0) ?
					s("Rapproché en banque") :
					p("{value} rapprochée en banque, {amount}", "{value} rapprochées en banque, {amount}", $summary['reconciled'], ['amount' => \util\TextUi::money($summary['reconciledAmount'])])
			);
		}

		if($summary['accounted'] > 0) {
			$parts[] = $done(p("{value} en comptabilité, {amount}", "{value} en comptabilité, {amount}", $summary['accounted'], ['amount' => \util\TextUi::money($summary['accountedAmount'])]), 'journal-bookmark');
		}

		if($summary['ignored'] > 0) {
			$parts[] = '<span class="color-muted">'.p("{value} ignorée", "{value} ignorées", $summary['ignored']).'</span>';
		}

		if($summary['waiting'] > 0) {

			if($summary['isBank']) {

				$parts[] = '<a href="'.\structure\StructureUi::urlBankOperations($eStructure).'">'.(
					($summary['reconciled'] > 0) ?
						p("{value} à rapprocher en banque, {amount}", "{value} à rapprocher en banque, {amount}", $summary['waiting'], ['amount' => \util\TextUi::money($summary['waitingAmount'])]) :
						p("{value} à rapprocher en banque", "{value} à rapprocher en banque", $summary['waiting'])
				).'</a>';

			} else if($eRegisterLinked !== NULL and $eRegisterLinked->notEmpty()) {

				if($summary['refresh']) {
					$link = 'data-ajax="'.\structure\StructureUi::urlConnected('/cash/transaction:doRefresh', $eStructure).'" post-id="'.$eRegisterLinked['id'].'" data-waiter="'.s("Actualisation en cours...").'"';
				} else {
					$link = 'href="'.\structure\StructureUi::urlCash($eRegisterLinked).'"';
				}

				$parts[] = ($parts === []) ?
					'<a '.$link.' class="btn btn-xs btn-outline-primary">'.s("Rapprocher dans le cahier de caisse").'</a>' :
					'<a '.$link.'>'.p("{value} à rapprocher, {amount}", "{value} à rapprocher, {amount}", $summary['waiting'], ['amount' => \util\TextUi::money($summary['waitingAmount'])]).'</a>';

			} else if($cRegisterMethod->notEmpty()) {

				$import = '';

				foreach($cRegisterMethod as $eRegister) {
					$import .= ' <a data-ajax="'.\structure\StructureUi::urlConnected('/cash/suggestion:doImport').'" post-id="'.$eRegister['id'].'" post-source="'.\cash\Cash::SELL_SALE.'" post-reference="'.$ePaymentGroup['id'].'" class="btn btn-xs btn-outline-primary" data-confirm="'.p("Confirmez l'import de la vente de caisse ({amount}) dans ce cahier de caisse ?", "Confirmez l'import des {value} ventes de caisse ({amount}) dans ce cahier de caisse ?", $summary['waiting'], ['amount' => \util\TextUi::money($summary['waitingAmount'])]).'">'.\cash\RegisterUi::getName($eRegister).'</a>';
				}

				$parts[] = $summary['split'] ?
					p("{value} vente, {amount} à importer dans", "{value} ventes, {amount} à importer dans", $summary['waiting'], ['amount' => \util\TextUi::money($summary['waitingAmount'])]).$import :
					s("Importer dans").$import;

			}

		}

		if($parts === []) {
			return ($summary['isBank'] or $cRegisterMethod->notEmpty()) ? '' : '-';
		}

		if(
			$summary['imported'] > 0 and
			$summary['eRegister']->notEmpty() and
			($summary['waiting'] === 0 or ($eRegisterLinked !== NULL and $eRegisterLinked->notEmpty()))
		) {
			$parts[0] = $register($summary['eRegister']).' '.$parts[0];
		}

		return implode(' · ', $parts);

	}

	/** `$rows` porte les lignes qui suivent les montants, celles du trop-perçu sur la fiche. */
	public function getSaleSummary(Sale $eSale, string $rows = ''): string {

		$h = '<table class="table-unstyled tr-bordered sale-summary">';

			$taxes = $eSale->getTaxes();

			if($eSale['discountPercent'] > 0 or $eSale['discountValue'] > 0 or $eSale->hasCreditNoteDiscount()) {

				$h .= '<tr>';
					$h .= '<td>'.s("Montant total avant remise {taxes}", ['taxes' => $taxes]).'</td>';
					$h .= '<td class="sale-summary-value sale-summary-value-highlight">'.\util\TextUi::money($eSale['priceInitial'] ?? 0).'</td>';
				$h .= '</tr>';

				if($eSale->hasCreditNoteDiscount()) {

					$h .= '<tr>';
						$h .= '<td>'.s("Remise").'</td>';
						$h .= '<td class="sale-summary-value">'.\util\TextUi::money(-1 * $eSale->getDiscountPercentValue()).'</td>';
					$h .= '</tr>';

				} else if($eSale['discountPercent'] > 0) {

					$discountAmount = -1 * $eSale->getDiscountPercentValue();

					$h .= '<tr>';
						$h .= '<td>'.s("Remise <i>- {value} %</i>", $eSale['discountPercent']).'</td>';
						$h .= '<td class="sale-summary-value">'.\util\TextUi::money($discountAmount).'</td>';
					$h .= '</tr>';

				}

				if($eSale['discountValue'] > 0) {

					$discountAmount = -1 * $eSale['discountValue'];

					$h .= '<tr>';
						$h .= '<td>'.s("Remise").'</td>';
						$h .= '<td class="sale-summary-value">'.\util\TextUi::money($discountAmount).'</td>';
					$h .= '</tr>';

				}

			}



			if($eSale['hasVat']) {

				switch($eSale['taxes']) {

					case Sale::INCLUDING :

						$h .= '<tr>';
							$h .= '<td>'.s("Montant total TTC").'</td>';
							$h .= '<td class="sale-summary-value sale-summary-value-highlight">'.\util\TextUi::money($eSale['priceIncludingVat'] ?? 0).'</td>';
						$h .= '</tr>';

						foreach($eSale['vatByRate'] as $rate) {

							$h .= '<tr class="color-muted">';
								$h .= '<td class="pl-2">'.s("Dont TVA {value} %", $rate['vatRate']).'</td>';
								$h .= '<td class="sale-summary-value">'.\util\TextUi::money($rate['vat'] ?? 0).'</td>';
							$h .= '</tr>';

						}

						$h .= '<tr class="color-muted">';
							$h .= '<td class="pl-2">'.s("Dont montant HT").'</td>';
							$h .= '<td class="sale-summary-value">'.\util\TextUi::money($eSale['priceExcludingVat'] ?? 0).'</td>';
						$h .= '</tr>';

						break;

					case Sale::EXCLUDING :

						$h .= '<tr>';
							$h .= '<td>'.s("Montant total HT").'</td>';
							$h .= '<td class="sale-summary-value sale-summary-value-highlight">'.\util\TextUi::money($eSale['priceExcludingVat'] ?? 0).'</td>';
						$h .= '</tr>';

						foreach($eSale['vatByRate'] as $rate) {

							$h .= '<tr class="color-muted">';
								$h .= '<td class="pl-2">'.s("TVA {value} %", $rate['vatRate']).'</td>';
								$h .= '<td class="sale-summary-value">'.\util\TextUi::money($rate['vat'] ?? 0).'</td>';
							$h .= '</tr>';

						}

						$h .= '<tr>';
							$h .= '<td>'.s("Montant total TTC").'</td>';
							$h .= '<td class="sale-summary-value">'.\util\TextUi::money($eSale['priceIncludingVat'] ?? 0).'</td>';
						$h .= '</tr>';

						break;

				}

			} else {

				$h .= '<tr>';
					$h .= '<td>'.s("Montant total").'</td>';
					$h .= '<td class="sale-summary-value sale-summary-value-highlight">'.\util\TextUi::money($eSale['priceIncludingVat'] ?? 0).'</td>';
				$h .= '</tr>';

			}

			$h .= $rows;

		$h .= '</table>';

		return $h;

	}

	/**
	 * La zone de règlement d'une vente et le suivi de son envoi au TPE, que la réponse d'un geste au TPE remplace
	 * seule (`#payment-box-sale-<id>`). La page a posé sur la vente de quoi l'encaisser au TPE
	 * (`TerminalLib::applyToElements()`). Sans rien à dire ni à faire sur le règlement, la zone n'est pas posée : une
	 * vente qui part au TPE se règle à la main (`acceptTerminalCheckout()`), donc sa zone propose toujours un geste.
	 */
	public function getPayment(Sale $eSale, string $origin): string {

		// L'état que la page a pu décider à la place de celui de la vente (`SaleLib::fillPaymentStatusShown()`)
		$paymentStatusShown = $eSale['paymentStatusShown'] ?? NULL;
		$methodAwaited = $eSale['eMethodAwaited'] ?? new \payment\Method();

		// Pendant qu'un envoi attend au TPE, la zone ne propose pas de changer le règlement, comme le menu (`getUpdateList()`) :
		// la carte paierait ce que le règlement était au moment de l'envoi
		$manual = (
			$eSale->acceptManualPayment() and
			$eSale['isReaderSent'] === FALSE
		);

		$payment = \payment\PaymentTransactionUi::getPaymentBoxShown($eSale, $paymentStatusShown, match($origin) {
			'list', 'customer' => \payment\PaymentTransactionUi::getPaymentBox(
				$eSale,
				afterStatus: \payment\OnlineRefundUi::getBadge($eSale).\payment\TerminalUi::getBadge($eSale),
				paymentStatus: $paymentStatusShown,
				manual: $manual,
				methodAwaited: $methodAwaited
			),
			'sale' => \payment\PaymentTransactionUi::getPaymentBox(
				$eSale,
				optimize: TRUE,
				afterStatus: \payment\OnlineRefundUi::getBadge($eSale).\payment\TerminalUi::getBadge($eSale).\payment\OnlineRefundUi::getReconnect($eSale['ePaymentRefundable']),
				buttons: \payment\OnlineRefundUi::getButton($eSale, $eSale['ePaymentRefundable']),
				paymentStatus: $paymentStatusShown,
				manual: $manual,
				methodAwaited: $methodAwaited
			),
		});

		$payment .= \payment\TerminalUi::getReader($eSale, $origin);

		// La fiche seule pose le trop-perçu (`\payment\OverpaidLib::fill()`), celle d'une vente de marché ne le choisit pas
		if(
			$origin === 'sale' and
			$eSale->offsetExists('overpaidAccept')
		) {
			$payment .= \payment\OverpaidUi::getButton($eSale);
		}

		// Rien à dire ni à faire sur le règlement : la fiche ne pose pas sa rangée (`getPresentation()`)
		if($payment === '') {
			return '';
		}

		return '<div id="payment-box-sale-'.$eSale['id'].'">'.$payment.'</div>';

	}

	/**
	 * `$origin` nomme l'écran dont la zone de règlement suit l'envoi au TPE, et dont la page a posé l'envoi sur ses
	 * ventes (`TerminalLib::applyToElements()`). Sans lui, le menu n'envoie rien au TPE, faute de pouvoir
	 * montrer l'attente, et ne la connaît pas : le serveur refuse alors seul ce qu'elle fige.
	 */
	public function getUpdate(Sale $eSale, string $btn, ?string $origin = NULL): string {

		if($eSale->assertUpdate() === FALSE) {
			return '';
		}

		$list = $this->getUpdateList($eSale, $origin);

		if($list === '') {
			return '';
		}

		// La roue s'écrit sans \main\DesignUi::getGear() : la réponse d'un encaissement par TPE retrouve
		// la liste par son identifiant pour en remplacer les entrées (sumup/view/readerCheckout.v.php).
		$h = '<a data-dropdown="bottom-end" class="dropdown-toggle btn '.$btn.'">'.\Asset::icon('gear-fill').'</a>';
		$h .= '<div class="dropdown-list" id="sale-update-'.$eSale['id'].'">';
			$h .= $list;
		$h .= '</div>';

		return $h;

	}

	/**
	 * Pendant qu'un envoi attend au TPE, le menu ne propose rien qui change le règlement, les articles ni le statut de
	 * la vente, comme la caisse : la carte paierait ce que le règlement était au moment de l'envoi. Le menu se rend
	 * donc de nouveau avec la zone de règlement, à chaque geste au TPE, et porte son titre pour se rendre entier.
	 */
	public function getUpdateList(Sale $eSale, ?string $origin): string {

		// Seule une vente dont le règlement se change part au TPE (`acceptTerminalPayment()`)
		$isReaderSent = (
			$origin !== NULL and
			$eSale->acceptTerminalPayment() and
			$eSale['isReaderSent']
		);

		$primaryList = '';

		if($isReaderSent === FALSE) {
			$primaryList .= '<a href="/selling/sale:update?id='.$eSale['id'].'" class="dropdown-item">';
				$primaryList .= match($eSale['profile']) {
					Sale::COMPOSITION => s("Modifier la composition"),
					Sale::PURCHASE => s("Modifier l'achat"),
					default => ($eSale['closed'] or $eSale->isOnlineRefundSent()) ? s("Commenter la vente") : s("Modifier la vente"),
				};
			$primaryList .= '</a>';
		}

		if(
			$eSale->acceptUpdatePayment() and
			$eSale->acceptManualPayment() and
			$isReaderSent === FALSE
		) {
			$primaryList .= '<a href="/selling/sale:updatePayment?id='.$eSale['id'].'" class="dropdown-item">';
				$primaryList .= $eSale['cPayment']->empty() ? s("Choisir le règlement") : s("Changer le règlement");
			$primaryList .= '</a>';
		}

		if(($eSale['eDocument'] ?? new \external\Document())->notEmpty()) {

			if($eSale['eDocument']['open']) {
				$primaryList .= '<a href="'.\external\DocumentUi::url($eSale['eDocument']).'" class="dropdown-item">';
					$primaryList .= match($eSale['eDocument']['type']) {
						\external\Document::INVOICE => s("Voir la facture importée"),
						\external\Document::BALANCE, \external\Document::RECEIPT => s("Voir le ticket"),
						\external\Document::ORDER => s("Voir la commande importée"),
						\external\Document::OTHER => s("Voir le document importé"),
					};
				$primaryList .= '</a>';
			}

			// La facture d'origine est une pièce de la vente, pas un écran de l'import : elle se télécharge même import éteint (`pdf.p.php`)
			if($eSale['eDocument']['eFileOriginal']->notEmpty()) {
				$primaryList .= '<a href="'.\external\DocumentUi::urlOriginal($eSale['eDocument']).'" data-ajax-download class="dropdown-item">';
					$primaryList .= s("Télécharger la facture d'origine");
				$primaryList .= '</a>';
			}

		}

		if($eSale->acceptProof()) {
			$primaryList .= '<a href="/vente/'.$eSale['id'].'/justificatif" data-ajax-download data-waiter="'.s("Création en cours").'" data-waiter-timeout="8" class="dropdown-item">';
				$primaryList .= s("Télécharger le récapitulatif du marché");
			$primaryList .= '</a>';
		}

		if($eSale->acceptSlate()) {
			$primaryList .= CompositionUi::getSlateLink($eSale);
		}

		if(
			$eSale->acceptDisplayPaymentLink() and
			$isReaderSent === FALSE
		) {
			$primaryList .= '<a href="/payment/link:create?sale='.$eSale['id'].'" class="dropdown-item">';
				$primaryList .= s("Créer un lien de paiement");
			$primaryList .= '</a>';
		}

		if(
			$origin !== NULL and
			$eSale->acceptTerminalCheckout()
		) {
			$primaryList .= \payment\TerminalUi::getSendItems($eSale, $origin);
		}

		$secondaryList = '';

		if($eSale->acceptAssociateShop()) {
			$secondaryList .= '<a href="/selling/sale:updateShop?id='.$eSale['id'].'" class="dropdown-item">'.s("Associer la vente à une boutique").'</a>';
		}

		if($eSale->acceptDissociateShop()) {
			$secondaryList .= '<a data-ajax="/selling/sale:doDissociateShop" post-id="'.$eSale['id'].'" class="dropdown-item">'.s("Dissocier la vente de la boutique").'</a>';
		}

		if(
			$eSale->acceptDelete() and
			$eSale->assertDelete() and
			$isReaderSent === FALSE
		) {

			$confirm = match($eSale['profile']) {
				Sale::COMPOSITION => s("Confirmer la suppression de la composition ? Les éventuelles ventes qui utilisent cette composition ne seront pas modifiées."),
				Sale::PURCHASE => s("Confirmer la suppression de l'achat' ?"),
				default => s("Confirmer la suppression de la vente ?"),
			};

			$secondaryList .= '<a data-ajax="/selling/sale:doDelete" post-id="'.$eSale['id'].'" class="dropdown-item" data-confirm="'.$confirm.'">';
				$secondaryList .= match($eSale['profile']) {
					Sale::COMPOSITION => s("Supprimer la composition"),
					Sale::PURCHASE => s("Supprimer l'achat"),
					default => s("Supprimer la vente"),
				};
			$secondaryList .= '</a>';
		}

		$acceptRefund = ($isReaderSent === FALSE and $eSale->acceptRefund());

		if($acceptRefund) {
			$primaryList .= \payment\OnlineRefundUi::getMenuItem($eSale);
		}

		// Le panneau « Rembourser » propose aussi l'avoir sans remboursement Stripe, sauf quand un avoir de la vente attend encore son remboursement : une seconde entrée y mènerait au même geste
		if(
			$eSale->acceptCreditNote() and
			$acceptRefund === FALSE
		) {
			$primaryList .= '<a href="/selling/sale:creditNote?id='.$eSale['id'].'" class="dropdown-item">'.s("Créer un avoir").'</a>';
		}

		if($eSale->acceptDuplicate()) {
			$primaryList .= '<a href="/selling/sale:duplicate?id='.$eSale['id'].'" class="dropdown-item">'.s("Dupliquer la vente").'</a>';
		}

		if(
			$eSale->acceptUpdateCustomer() and
			$isReaderSent === FALSE
		) {
			$primaryList .= '<a href="/selling/sale:updateCustomer?id='.$eSale['id'].'" class="dropdown-item">'.s("Transférer à un autre client ").'</a>';
		}

		$h = $primaryList;

		if($secondaryList) {

			$h .= '<div class="dropdown-divider"></div>';
			$h .= $secondaryList;

		}

		if($h === '') {
			return '';
		}

		return '<div class="dropdown-title">'.self::getName($eSale).'</div>'.$h;

	}

	public function getMarket(\structure\Structure $eStructure, \Collection $ccSale, \Collection $cPaymentMethod) {

		if($ccSale->empty()) {
			return '';
		}

		$h = '';

		foreach($ccSale as $cSale) {

			if($cSale->empty()) {
				continue;
			}

			$preparationStatus = $cSale->first()['preparationStatus'];

			$h .= '<h3>';
				$h .= match($preparationStatus) {
					\selling\Sale::DELIVERED => s("Ventes terminées"),
					\selling\Sale::DRAFT => s("Ventes en cours"),
					\selling\Sale::CANCELED => s("Ventes annulées")
				};
				$h .= '  '.\main\DesignUi::getCounter($cSale->count());
			$h .= '</h3>';

			$h .= $this->getListSales($eStructure, $cSale, hide: ['deliveredAt', 'actions', 'documents'], show: ['createdAt'], cPaymentMethod: $cPaymentMethod);

		}

		$h .= '<br/>';

		return $h;

	}

	public function create(Sale $eSale): \Panel {

		if($eSale['profile'] === Sale::COMPOSITION) {
			return $this->createComposition($eSale);
		} else {
			return $this->createCustomer($eSale);
		}

	}

	public function createComposition(Sale $eSale): \Panel {

		$eSale->expects(['structure', 'eCatalog']);

		$form = new \util\FormUi();

		$h = '';

		$h .= $form->asteriskInfo();

		if($eSale->exists()) {
			$h .= $form->hidden('id', $eSale);
		} else {
			$h .= $form->hidden('structure', $eSale['structure']['id']);
			$h .= $form->hidden('compositionOf', $eSale['compositionOf']['id']);
			// La composition garde le catalogue d'où elle part, et la date changée refait « Repartir de », dont les liens
			// le reportent (`SellingComposition.refreshDate()`)
			// Sans catalogue, le champ attend un jeton posé dans la recherche (`SellingStall.search()`, relecture du 2026-12-06)
			if($eSale['eCatalog']->notEmpty()) {
				$h .= $form->hidden('catalogs[]', $eSale['eCatalog']['id']);
			} else {
				$h .= $form->hidden('catalogs[]', '', ['disabled' => 'disabled']);
			}
		}

		$h .= $form->dynamicGroup($eSale, 'deliveredAt');

		if($eSale->exists()) {
			$h .= $form->dynamicGroup($eSale, 'comment');
		}

		$arguments = ['product' => '<u>'.encode($eSale['compositionOf']['name']).'</u>', 'price' => '<b>'.\util\TextUi::money($eSale['compositionOf'][$eSale['type'].'Price']).'</b>'];

		if($eSale['cProduct']->notEmpty()) {

			$h .= new CompositionUi()->getRestart($eSale);

			$h .= \main\DesignUi::getCallout(
				'info',
				s("Les prix unitaires et les montants des produits sont indiqués à titre informatif pour vous aider à composer votre {product} qui sera toujours vendu à {price}.", $arguments).' '.match($eSale['compositionOf']['compositionVisibility']) {
					\product\Product::PUBLIC => s("Seules les quantités sont communiquées à vos clients."),
					\product\Product::PRIVATE => s("Aucune information sur la composition n'est communiquée à vos clients.")
				}
			);

			$h .= $form->dynamicField($eSale, 'productsList');

			$footer = new CompositionUi()->getSubmit($eSale, $form, $eSale->exists() ? s("Enregistrer") : s("Valider la composition"));

		} else {

			$h .= '<div class="util-block-info mt-1">';
				$h .= '<p>';
					$h .= match($eSale['type']) {
						Sale::PRIVATE => s("Aucun produit vendu aux particuliers n'est disponible pour composer votre {product} d'une valeur de {price}.", $arguments),
						Sale::PRO => s("Aucun produit vendu aux professionnels n'est disponible pour composer votre {product} d'une valeur de {price}.", $arguments)
					};
				$h .= '</p>';
				$h .= '<a href="/product/product:create?structure='.$eSale['structure']['id'].'" class="btn btn-secondary">'.s("Ajouter un produit").'</a>';
			$h .= '</div>';

			$footer = NULL;
		}

		if($eSale->exists()) {
			$id = 'panel-sale-update';
			$dialogOpen = $form->openAjax('/selling/sale:doUpdate', ['class' => 'panel-dialog']);
		} else {
			$id = 'panel-sale-create';
			$dialogOpen = $form->openAjax('/selling/sale:doCreate', ['id' => 'sale-create', 'class' => 'panel-dialog']);
		}

		return new \Panel(
			id: $id,
			back: ($eSale->exists() === FALSE and $eSale['catalogChoice']) ? CompositionUi::urlCreateByCatalog($eSale['eCatalog']) : NULL,
			title: encode($eSale['compositionOf']['name']),
			// Le complément départage deux paniers du même nom, un par point de distribution (retour du 2026-12-06)
			subTitle: BasketUi::hasAdditional($eSale['compositionOf']) ? encode($eSale['compositionOf']['additional']) : NULL,
			dialogOpen: $dialogOpen,
			dialogClose: $form->close(),
			body: $h,
			footer: $footer,
			width: StallUi::getPanelWidth($eSale)
		);

	}

	public function createCustomer(Sale $eSale): \Panel {

		$eSale->expects([
			'structure',
			'shopDate', 'nGrid'
		]);

		// Un marché ne se crée pas sans produit (`Sale::source.check`) : le geste qui manque prend la place du
		// formulaire. Les produits ne se lisent qu'une fois le point de vente choisi, d'où la condition sur le client
		if(
			$eSale->isMarket() and
			$eSale['customer']->notEmpty() and
			$eSale['cProduct']->empty()
		) {

			$h = '<div class="util-block-info">';
				$h .= '<p>'.s("Vous devez d'abord renseigner les produits que vous souhaitez proposer à la vente !").'</p>';
				$h .= '<a href="'.\structure\StructureUi::urlSellingProducts($eSale['structure']).'" class="btn btn-secondary">'.s("Ajouter un premier produit").'</a>';
			$h .= '</div>';

			return new \Panel(
				id: 'panel-sale-create',
				title: s("Nouvelle vente avec la caisse enregistreuse"),
				body: $h
			);

		}

		$form = new \util\FormUi();

		$h = '';

		if($eSale['profile'] === Sale::PURCHASE) {

			$h .= '<div class="util-block-info">';
				$h .= \Asset::icon('info-circle-fill', ['class' => 'util-block-icon']);
				$h .= '<h3>'.s("Saisie des achats").'</h3>';
				$h .= '<p>'.s("La saisie des achats est destinée uniquement à tracer les achats de produits que vous réalisez en vue de les revendre, et de calculer plus facilement votre marge commerciale dans les analyses de vente. Pour retrouver les factures de vos fournisseurs, il faut encore patienter quelques mois le temps de l'arrivée de la facture électronique !").'</p>';
			$h .= '</div>';

		}

		$h .= $form->asteriskInfo();

		$h .= $form->hidden('structure', $eSale['structure']['id']);

		if($eSale['shopDate']->notEmpty()) {
			$h .= $form->hidden('shopDate', $eSale['shopDate']['id']);
		}

		$h .= $form->dynamicGroup($eSale, 'customer*', function($d) use($form, $eSale) {

			$d->autocompleteDispatch = '#sale-create';
			$d->attributes['data-number'] = 'one';

			if($eSale['shopDate']->notEmpty()) {

				$d->autocompleteBody = [
					'type' => $eSale['shopDate']['type']
				] + ($d->autocompleteBody)($form, $eSale);

			}

		});

		if(
			$eSale['customer']->notEmpty() and
			$eSale['customer']['destination'] === Customer::COLLECTIVE
		) {
			$h .= $form->hidden('market', $eSale->isMarket());
		}

		if($eSale['customer']->acceptPurchase()) {
			$h .= $form->hidden('purchase', $eSale->isPurchase());
		}

		if($eSale['customer']->notEmpty()) {

			if($eSale['shopDate']->empty()) {
				$h .= $form->dynamicGroup($eSale, 'deliveredAt');
			} else {
				$h .= $form->group(
					(self::p('deliveredAt')->label)($eSale),
					$form->fake(\util\DateUi::numeric($eSale['shopDate']['deliveryDate'] ?? \Clock::date()))
				);
			}

			$h .= $this->getPreparationStatusField($form, $eSale);

			if($eSale['cProduct']->notEmpty()) {
				
				$products = '<h3 class="mt-2">'.self::p('productsList')->label.'</h3>';
				if($eSale['nGrid'] > 0) {
					$products .= \main\DesignUi::getCallout('info', s("Les prix indiqués tiennent compte des prix personnalisés qui ont été trouvés pour ce client"));
				}

				if(
					$eSale['offers'] and
					$eSale['cProduct']->contains(fn($eProduct) => $eProduct['offer']['available'] !== NULL)
				) {
					$products .= \main\DesignUi::getCallout('info', s("La création de cette vente n'imputera pas les quantités disponibles à la vente des produits proposés en quantités limitées."));
				}

				$products .= $form->dynamicField($eSale, 'productsList');

				if(
					$eSale->acceptCatalog() and
					$eSale['cCatalog']->notEmpty()
				) {
					$h .= $form->dynamicGroup($eSale, 'source*');
					$h .= '<div data-ref="sale-catalog">';
						$h .= $form->dynamicGroup($eSale, 'catalogs*');
					$h .= '</div>';
					$h .= '<div data-ref="sale-direct">'.$products.'</div>';
				} else {
					$h .= $form->hidden('source', 'sale-direct');
					$h .= $products;
				}



				$submitText = match($eSale['profile']) {
					Sale::PURCHASE => s("Créer l'achat"),
					default => s("Créer la vente")
				};

				$footer = StallUi::getSubmit($eSale, $form, $submitText, s("Création en cours"));

			} else {

				$footer = $form->submit(
					match($eSale['profile']) {
						Sale::PURCHASE => s("Ajouter l'achat"),
						default => s("Ajouter la vente")
					},
					['class' => 'btn btn-primary btn-lg']
				);
			}

		} else {

			$footer = NULL;

		}

		if($eSale['structure']->conf(\structure\Feature::class)['hasSales'] === FALSE) {
			$h .= $this->getWarning();
		}

		return new \Panel(
			id: 'panel-sale-create',
			title: match($eSale['profile']) {
				Sale::MARKET => s("Nouvelle vente avec la caisse enregistreuse"),
				Sale::PURCHASE => s("Nouvel achat"),
				default => s("Nouvelle vente")
			},
			dialogOpen: $form->openAjax('/selling/sale:doCreate', ['id' => 'sale-create', 'class' => 'panel-dialog']),
			dialogClose: $form->close(),
			body: $h,
			footer: $footer,
			width: StallUi::getPanelWidth($eSale)
		);

	}

	public function getWarning(bool $temporary = FALSE): string {

		$h = '<div class="util-block-side mt-2">';
			$h .= '<h3>'.s("Vous souhaitez créer des ventes pour tester {siteName} ?").'</h3>';
			$h .= '<p>'.s("N'utilisez pas votre compte principal, car vous ne pouvez pas librement supprimer les ventes que vous renseignez dans le logiciel en raison de contraintes réglementaires. Si vous souhaitez tester les fonctionnalités de commercialisation de {siteName}, nous vous suggérons de :").'</p>';
			$h .= '<ul>';
				$h .= '<li>'.s("Créer une ferme fictive sur votre compte").'</li>';
				$h .= '<li>'.s("Utiliser la ferme de démonstration").'</li>';
			$h .= '</ul>';
			$h .= '<p>';
				$h .= '<a href="/demarrer/ferme" target="_blank" class="btn btn-secondary">'.s("Créer une autre ferme").'</a> ';
				$h .= '<a href="'.\structure\Structure::DEMO_URL.'/ventes" target="_blank" class="btn btn-secondary">'.s("Utiliser la démo").'</a>';
			$h .= '</p>';
			if($temporary) {
				$h .= '<div>'.s("Cet écran d'alerte disparaitra lorsque vous aurez réalisé votre 5<sup>ème</sup> vente sur {siteName} !").'</div>';
			}
		$h .= '</div>';

		return $h;

	}

	public function createCollection(Sale $eSale, \Collection $cCustomerGroup): \Panel {

		$eSale->expects(['structure']);

		$form = new \util\FormUi();

		if($eSale['customer']->empty()) {
			$eSale['customers'] = new \Collection();
		} else {
			$eSale['customers'] = new \Collection([$eSale['customer']]);
		}

		$h = '';

		if(GET('register')) {
			$h .= '<p class="util-block-optional">'.s("Vous allez créer une nouvelle vente à importer dans votre cahier de caisse. Pour pouvoir l'importer dans le cahier de caisse, n'oubliez pas d'indiquer qu'elle a bien été <b>livrée</b> et <b>payée</b>.").'</p>';
		}

		$h .= $form->asteriskInfo();

		$h .= $form->hidden('structure', $eSale['structure']['id']);

		if(GET('register')) {
			$h .= $form->hidden('register', GET('register'));
		}

		if($eSale['shopDate']->notEmpty()) {
			$h .= $form->hidden('shopDate', $eSale['shopDate']['id']);
		}

		if($eSale['basket']->notEmpty()) {
			$h .= $form->hidden('basket', $eSale['basket']);
		}

		if($eSale['cCustomer']->notEmpty()) {

			$h .= $form->dynamicGroup($eSale, 'customers*', function($d) use($eSale) {

				$d->autocompleteDispatch = '#sale-create';
				$d->attributes['data-number'] = 'collection';
				self::keepBasketSale($d, $eSale);

			});

			$h .= $form->dynamicGroup($eSale, 'deliveredAt');
			$h .= $this->getPreparationStatusField($form, $eSale);
			$h .= $this->getCreateOptions($form, $eSale);

			if($eSale['cProduct']->notEmpty()) {

				$h .= '<h3 class="mt-2 mb-2">'.($eSale['basket']->notEmpty() ? s("Produit") : s("Ajouter des produits")).'</h3>';

				if($eSale['nGrid'] > 0) {

					$h .= \main\DesignUi::getCallout(
						'info',
						match($eSale['gridSource']) {
							'customer' => s("Les prix indiqués tiennent compte des prix personnalisés qui ont été trouvés pour {value}.", '<b>'.encode($eSale['gridValue']->getName()).'</b>'),
							'group' => s("Les prix indiqués tiennent compte des prix personnalisés qui ont été trouvés pour {value}.", CustomerGroupUi::link($eSale['gridValue']))
						}
					);

				}

				$h .= $form->dynamicField($eSale, 'productsList');

				$footer = StallUi::getSubmit($eSale, $form, s("Créer la vente"), s("Création en cours"));

			} else {
				$footer = $form->submit(s("Créer la vente"), ['data-waiter' => s("Création en cours"), 'class' => 'btn btn-primary btn-lg']);
			}

		} else {

			$h .= $form->dynamicGroup($eSale, 'customer*', function($d) use($eSale) {

				$d->autocompleteDispatch = '#sale-create';
				$d->attributes['data-number'] = 'one';
				self::keepBasketSale($d, $eSale);

			});

			if($cCustomerGroup->notEmpty()) {
				$h .= $this->getCreateGroupDropdown($cCustomerGroup);
			}

			$footer = NULL;
		}

		return new \Panel(
			id: 'panel-sale-create',
			title: s("Nouvelle vente"),
			dialogOpen: $form->openAjax('/selling/sale:doCreateCollection', ['id' => 'sale-create', 'class' => 'panel-dialog']),
			dialogClose: $form->close(),
			body: $h,
			footer: $footer,
			width: StallUi::getPanelWidth($eSale)
		);

	}

	/**
	 * Comme à la caisse, le client ajouté depuis la vente d'un panier revient dans le champ qui l'a cherché, et la vente
	 * reste ouverte (retour du 2026-12-06). Le panneau du client crée un particulier : seul un panier vendu aux
	 * particuliers le prend. Le panier en décide, pas la vente, qui n'a pas de type tant qu'aucun client n'est choisi.
	 */
	protected static function keepBasketSale(\PropertyDescriber $d, Sale $eSale): void {

		if($eSale['basket']->empty() or $eSale['basket']['private'] === FALSE) {
			return;
		}

		$body = $d->autocompleteBody;

		$d->autocompleteBody = fn(\util\FormUi $form, Sale $e) => $body($form, $e) + [
			'origin' => 'field'
		];

	}

	/**
	 * La vente d'un panier peut recevoir les articles de sa composition à la place de la ligne du panier. Case cochée, la
	 * ligne qui suit dit ce que vaudra la vente après la remise du client, que `SellingStall.updateReplacement()` reprend
	 * au nombre de paniers, ou une fourchette quand les clients n'ont pas la même remise, et que le pied du bon reprend
	 * (retour du 2026-12-06). Sans composition à la date de la vente, elle le dit à la place du montant.
	 */
	public function getBasketReplacement(\util\FormUi $form, ?array $replacement, string $date, int $customers, bool $checked = FALSE): string {

		if($replacement === NULL) {
			$label = s("Ce panier n'a pas de composition le {value}, nous ne pouvons donc pas le remplacer par ses articles.", \util\DateUi::numeric($date));
			$attributes = '';
		} else {

			$articles = $replacement['articles'];

			if($customers === 1) {
				$label = p("La vente créée aura une valeur de {value} et contiendra {count} article.", "La vente créée aura une valeur de {value} et contiendra {count} articles.", $articles, ['count' => $articles, 'value' => '{value}']);
			} else if($replacement['discountMin'] === $replacement['discountMax']) {
				$label = p("Chaque vente créée aura une valeur de {value} et contiendra {count} article.", "Chaque vente créée aura une valeur de {value} et contiendra {count} articles.", $articles, ['count' => $articles, 'value' => '{value}']);
			} else {
				$label = p("Les ventes créées auront une valeur de {min} à {max} et contiendront {count} article.", "Les ventes créées auront une valeur de {min} à {max} et contiendront {count} articles.", $articles, ['count' => $articles, 'min' => '{min}', 'max' => '{max}']);
			}

			$attributes = ' data-articles="'.$articles.'" data-value="'.$replacement['value'].'" data-value-discountable="'.$replacement['valueDiscountable'].'" data-discount-min="'.$replacement['discountMin'].'" data-discount-max="'.$replacement['discountMax'].'"';

		}

		$h = '<div id="sale-basket-replacement"'.$attributes.' data-label="'.encode($label).'" onrender="SellingStall.updateReplacement()">';
			$h .= $form->group(
				content: $form->checkbox('basketReplace', 1, [
					'checked' => $checked,
					'onchange' => 'SellingStall.refresh()',
					'callbackLabel' => fn($input) => $input.' '.s("Remplacer le panier par la liste de ses articles dans la vente")
				]).
				'<p class="sale-basket-replacement-value util-annotation hide"></p>'
			);
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le mode de règlement, puis « Autres options » replié : le remplacement d'un panier par ses articles (retour du
	 * 2026-12-06), la boutique et le commentaire interne. Une vente du cahier de caisse n'a pas de mode à choisir, et
	 * celle née d'une date de boutique pas de boutique (`cPaymentMethod` et `cShop` vides, préparés par la page).
	 */
	protected function getCreateOptions(\util\FormUi $form, Sale $eSale): string {

		$eSale->expects(['cPaymentMethod', 'cShop', 'basket', 'cProduct', 'cCustomer']);

		$h = '';

		if($eSale['cPaymentMethod']->notEmpty()) {
			$h .= $form->group(
				s("Mode de règlement"),
				$form->select('paymentMethod', \payment\MethodUi::getValuesByCustomer($eSale['cPaymentMethod'], $eSale['customer']), attributes: ['placeholder' => '...'])
			);
		}

		$options = '';

		if(
			$eSale['basket']->notEmpty() and
			$eSale['cProduct']->notEmpty()
		) {
			$options .= $this->getBasketReplacement($form, $eSale['basketReplacement'], $eSale['basketReplacementDate'], $eSale['cCustomer']->count());
		}

		$shopDates = $this->getCreateShopDates($eSale['cShop']);

		if($shopDates !== []) {
			$options .= $form->dynamicGroup($eSale, 'shopDate', function(\PropertyDescriber $d) use($shopDates) {
				$d->label = s("Associer à une boutique");
				$d->field = fn(\util\FormUi $form) => $form->select('shopDate', $shopDates, attributes: ['group' => TRUE, 'placeholder' => s("Aucune")]);
			});
		}

		$options .= $form->dynamicGroup($eSale, 'comment');

		$h .= \main\DesignUi::getFold($form->group(content: \main\DesignUi::getFoldHead('<b>'.s("Autres options").'</b>')), $options);

		return $h;

	}

	/**
	 * Les dates à venir de chaque boutique, groupées par boutique, pour `FormUi::select()`.
	 */
	protected function getCreateShopDates(\Collection $cShop): array {

		$groups = [];

		foreach($cShop as $eShop) {

			$values = [];

			foreach($eShop['cDate'] as $eDate) {
				$values[$eDate['id']] = ($eDate['deliveryDate'] === NULL) ?
					s("En continu") :
					s("Livraison du {value}", \util\DateUi::numeric($eDate['deliveryDate']));
			}

			if($values !== []) {
				$groups[] = [
					'label' => $eShop['name'],
					'values' => $values
				];
			}

		}

		return $groups;

	}

	protected function getCreateGroupDropdown(\Collection $cCustomerGroup): string {

		$h = '<div class="text-end">';
			$h .= '<a class="dropdown-toggle" data-dropdown="bottom-end">'.s("Nouvelle vente pour un groupe de clients").'</a>';
			$h .= '<div class="dropdown-list">';
			foreach($cCustomerGroup as $eCustomerGroup) {
				$h .= '<a href="/selling/sale:createCollection'.\util\HttpUi::setArgument(LIME_REQUEST_ARGS, 'group', $eCustomerGroup['id']).'" class="dropdown-item">';
					$h .= '<span class="badge" style="'.\util\ColorUi::getBadgeStyle($eCustomerGroup['color']).'">'.encode($eCustomerGroup['name']).'</span>';
				$h .= '</a>';
			}
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	protected function getPreparationStatusField(\util\FormUi $form, Sale $eSale): string {

		$values = [];

		if($eSale->isPurchase()) {
			$statuses = [Sale::DRAFT, Sale::CONFIRMED, Sale::DELIVERED];
		} else if($eSale->isMarket()) {
			$statuses = [Sale::DRAFT, Sale::CONFIRMED];
		} else {
			$statuses = [Sale::DRAFT, Sale::CONFIRMED, Sale::PREPARED, Sale::DELIVERED];
		}

		foreach($statuses as $status) {
			$values[] = [
				'value' => $status,
				'label' => '⬤  '.self::p('preparationStatus')->values[$status],
				'attributes' => ['class' => 'sale-preparation-status-'.$status]
			];
		}

		$h = $form->group(
			s("État"),
			$form->select('preparationStatus', $values, Sale::CONFIRMED, attributes: ['class' => 'sale-field-preparation-status', 'required' => TRUE])
		);

		return $h;

	}

	public function duplicate(Sale $eSale): \Panel {

		$form = new \util\FormUi();

		$eSale['deliveredAt'] = \Clock::date();

		$h = '';

		$consequences = [];

		if($eSale->isMarket() === FALSE) {

			if($eSale['cPayment']->notEmpty()) {
				$consequences[] = ['icon' => 'credit-card', 'text' => s("<b>Les modes de règlement</b> ne seront pas copiés, et la nouvelle vente prendra celui du client par défaut s'il en a un.")];
			}

			if($eSale['shop']->notEmpty()) {
				$consequences[] = ['icon' => 'shop', 'text' => s("<b>La nouvelle vente</b> ne sera pas rattachée à la boutique {value}.", '<b>'.encode($eSale['shop']['name']).'</b>')];
			}

			// La copie repart des compositions du jour choisi : un panier personnalisé y perd ses changements (glaçon toxique du 2026-12-05)
			if($eSale['hasCustomized']) {
				$consequences[] = ['icon' => 'basket2', 'text' => s("<b>Les paniers personnalisés</b> repartent de leur composition.")];
			}

			if($eSale['shipping'] !== NULL) {
				$consequences[] = ['icon' => 'truck', 'text' => s("<b>Les frais de livraison de {value}</b> seront copiés, et resteront supprimables ensuite.", \util\TextUi::money($eSale['shipping']))];
			}

		}

		$h .= $form->hidden('id', $eSale['id']);

		$h .= $form->group(
			s("Vente d'origine"),
			SaleUi::link($eSale, newTab: TRUE).'  '.CustomerUi::link($eSale['customer'])
		);

		$fields = $form->group(
			s("Date de la nouvelle vente"),
			$form->dynamicField($eSale, 'deliveredAt')
		);

		if(
			$eSale->isSale() or
			$eSale->isMarket()
		) {
			$fields .= $this->getPreparationStatusField($form, $eSale);
		}

		if($eSale['catalogs']) {

			$h .= $form->hidden('source', 'sale-catalog');
			$fields .= $form->dynamicGroup($eSale, 'catalogs*');

		} else {

			$h .= $form->hidden('source', 'sale-direct');

			if($eSale['cItem']->notEmpty()) {
				$fields .= '<h3 class="mt-2">'.self::p('itemsList')->label.'</h3>';
				$fields .= $form->dynamicField($eSale, 'itemsList');
			}

		}

		$submit = $form->submit(
			$eSale->isMarket() ?
				s("Créer la vente à partir de celle-ci") :
				s("Dupliquer"),
		);

		if($consequences !== []) {

			$h .= '<div class="mt-2">';
				$h .= \main\DesignUi::getWeigh('info', 'copy', s("Dupliquer la vente"), NULL, $consequences, [s("La vente d'origine ne change pas.")], TRUE);
			$h .= '</div>';

		}

		$h .= $fields;

		return new \Panel(
			id: 'panel-sale-duplicate',
			title: $eSale->isMarket() ?
				s("Nouvelle vente") :
				s("Dupliquer une vente"),
			dialogOpen: $form->openAjax('/selling/sale:doDuplicate', ['class' => 'panel-dialog']),
			dialogClose: $form->close(),
			body: $h,
			footer: $submit
		);

	}

	// Le menu d'une vente qui se rembourse ne porte que « Rembourser » : son panneau garde l'avoir simple, pour le client remboursé autrement, sauf quand un avoir de la vente attend encore son remboursement
	public function getCreditNoteWithoutRefund(Sale $eSale): string {
		return '<a href="/selling/sale:creditNote?id='.$eSale['id'].'" class="btn btn-outline-primary">'.s("Créer un avoir sans remboursement Stripe").'</a>';
	}

	// \cash\ vit dans accounting/, absent de la version publique : NULL y tient lieu d'élément vide, un défaut `new \cash\…` étant évalué à l'appel
	/**
	 * `$ePaymentRefund` est le règlement par carte qu'on rembourse en créant l'avoir (`OnlineRefundUi`), avec le jeton
	 * du panneau (`token`) et le dernier avoir de la vente à son ouverture (`lastCreditNote`). `$refundForm` porte alors
	 * les adresses de l'envoi (`action`) et du calcul du montant (`amount`), servies par le prestataire du remboursement.
	 * La vente dit si un avoir a déjà rendu ses frais de livraison (`shippingCredited`).
	 */
	public function creditNote(Sale $eSale, ?\cash\Transaction $eTransaction, \payment\Payment $ePaymentStripe = new \payment\Payment(), \payment\Payment $ePaymentRefund = new \payment\Payment(), array $refundForm = []): \Panel {

		$isRefund = $ePaymentRefund->notEmpty();
		$hasShipping = ($eSale['shipping'] > 0.0);

		if(
			$eSale['cItem']->empty() and
			$hasShipping === FALSE
		) {

			$h = '<div class="util-block-info">';
				$h .= '<p>'.s("Cette vente n'a aucun article à reprendre dans un avoir.").'</p>';
			$h .= '</div>';

			$h .= '<div class="flex-buttons">';
				$h .= '<a onclick="Lime.Panel.closeLast()" class="btn btn-outline-primary">'.s("Fermer").'</a>';
			$h .= '</div>';

			return new \Panel(
				id: $isRefund ? 'panel-sale-refund' : 'panel-sale-credit-note',
				title: $isRefund ? s("Rembourser") : s("Créer un avoir"),
				body: $h
			);

		}

		$form = new \util\FormUi();

		$eSale['deliveredAt'] = \Clock::date();
		$eSale['fromTransaction'] = (($eTransaction !== NULL and $eTransaction->notEmpty()) or $ePaymentStripe->notEmpty());

		$h = $form->hidden('id', $eSale['id']);

		if($isRefund) {
			$h .= $form->hidden('token', $ePaymentRefund['token']);
			$h .= $form->hidden('lastCreditNote', $ePaymentRefund['lastCreditNote']);
			$h .= $form->hidden('amount', '');
		}

		if($eTransaction !== NULL and $eTransaction->notEmpty()) {

			$h .= $form->hidden('transaction', $eTransaction);

			// Un cahier de caisse importe les remboursements de Stripe comme ceux de SumUp
			$partner = match($eTransaction['partner']) {
				\cash\Transaction::STRIPE => \Asset::icon('stripe').' Stripe',
				\cash\Transaction::SUMUP => \payment\PartnerUi::getLogo(\payment\Link::SUMUP).' SumUp',
			};

			$title = s("Créer un avoir suite à un remboursement émis via {partner}", ['partner' => $partner]);
			$content = s("Un remboursement de {amount} a été émis depuis votre compte {partner} et nécessite la création de l'avoir correspondant.", ['partner' => $partner, 'amount' => '<b>'.\util\TextUi::money($eTransaction['amount']).'</b>']);
			$h .= \main\DesignUi::getAccentCard('info', NULL, $title, $content);

			$eSale['deliveredAt'] = date('Y-m-d', strtotime($eTransaction['date']));
		} else if($ePaymentStripe->notEmpty()) {

			$h .= $form->hidden('stripe', $ePaymentStripe);
			$h .= \payment\OnlineRefundUi::getCreditNoteInformation($ePaymentStripe);

			$eSale['deliveredAt'] = $ePaymentStripe->getOnlineCreditNoteDate();

		}

		$h .= $form->group(
			s("Vente d'origine"),
			SaleUi::link($eSale, newTab: TRUE).'  '.CustomerUi::link($eSale['customer'])
		);

		$fields = $form->group(
			$isRefund ? s("Date du remboursement") : s("Date de l'avoir"),
			$form->dynamicField($eSale, 'deliveredAt')
		);

		// Stripe ne rembourse qu'un avoir livré (`Sale::acceptOnlineRefund()`)
		if($isRefund) {
			$fields .= $form->group(
				s("État"),
				'<span class="sale-preparation-status-'.Sale::DELIVERED.'">⬤  '.self::p('preparationStatus')->values[Sale::DELIVERED].'</span>'
			);
		} else if($eSale->isSale()) {
			$fields .= $this->getPreparationStatusField($form, $eSale);
		}

		if($eSale['cItem']->notEmpty()) {
			$fields .= '<h3 class="mt-2">'.s("Articles à inclure dans l'avoir").'</h3>';
			$fields .= '<div class="mb-1">';
				$fields .= $form->dynamicField($eSale, 'itemsList');
			$fields .= '</div>';
			if($isRefund) {
				$fields .= '<div data-wrapper="creditNote productsList"></div>';
			}
		}

		if($hasShipping and $eSale->isSale()) {
			$fields .= $form->group(
				s("Livraison"),
				$form->checkbox('creditShipping', 1, [
					'checked' => ($eSale['shippingCredited'] === FALSE),
					'callbackLabel' => fn($input) => $input.' '.($isRefund ?
						s("Rembourser les frais de livraison de {value}", \util\TextUi::money($eSale['shipping'])) :
						s("Reprendre les frais de livraison de {value}", \util\TextUi::money($eSale['shipping']))),
				])
			);
		}

		// Un refus du total (`Sale::creditNote.*`) ou d'un avoir sans article (`Sale::productsList.creditNoteEmpty`)
		// s'affiche près du bouton, que le pied du panneau garde à l'écran sous une longue liste d'articles. « Rembourser »
		// le montre sous la liste, hors de ses champs : son calcul a le corps du panneau pour contexte
		// (`SellingSaleRefund.Calculate`, sale.js), qui ne voit pas le pied.
		if($isRefund) {
			$submit = '<div class="flex-buttons">';
				$submit .= $form->submit(s("Rembourser"), ['data-confirm' => '', 'data-waiter' => s("Envoi..."), 'disabled' => TRUE, 'data-refund-submit' => '']);
				$submit .= $this->getCreditNoteWithoutRefund($eSale);
			$submit .= '</div>';
		} else {
			$submit = '<div data-wrapper="creditNote productsList">'.$form->submit(s("Créer un avoir à partir de cette vente")).'</div>';
		}

		$consequences = [];

		if($eSale['cItem']->notEmpty()) {
			$consequences[] = ['icon' => 'dash-circle', 'text' => s("<b>Les quantités des articles sélectionnés</b> passeront en négatif dans l'avoir, à leur prix unitaire de la vente.")];
		}

		if($isRefund) {

			$consequences[] = ['icon' => 'credit-card', 'text' => s("<b>Un avoir livré</b> sera créé, et son montant remboursé à {customer} sur la carte de son paiement.", ['customer' => encode($eSale['customer']->getName())])];

			$h .= '<div class="mt-2">';
				$h .= \main\DesignUi::getWeigh('warning', 'credit-card', s("Rembourser votre client"), NULL, $consequences, [s("La vente d'origine ne change pas."), s("La demande de remboursement sera envoyée sur Stripe.")], FALSE);
			$h .= '</div>';

		} else {

			$h .= '<div class="mt-2">';
				$h .= \main\DesignUi::getWeigh('info', 'receipt-cutoff', s("Créer un avoir à partir de la vente"), NULL, $consequences, [s("La vente d'origine ne change pas.")], TRUE);
			$h .= '</div>';

		}

		$h .= $fields;

		return new \Panel(
			id: $isRefund ? 'panel-sale-refund' : 'panel-sale-credit-note',
			title: $isRefund ? s("Rembourser") : s("Créer un avoir"),
			dialogOpen: $isRefund ?
				$form->openAjax($refundForm['action'], ['class' => 'panel-dialog', 'data-refund-amount' => $refundForm['amount']]) :
				$form->openAjax('/selling/sale:doCreditNote', ['class' => 'panel-dialog']),
			dialogClose: $form->close(),
			body: $h,
			footer: $submit
		);

	}

	public function getDiscountForm(Sale $eSale, \util\FormUi $form): string {

		$percentAttributes = ['class' => 'first-child', 'min' => 0, 'max' => 100];
		$valueAttributes = ['class' => 'first-child', 'min' => 0, 'step' => 0.01];

		// Le vendeur reprend sa propre remise : l'arrondi de caisse se refait à part
		$discountValue = $eSale->getDiscountValueSeller();

		if($eSale['discountPercent'] > 0 and $discountValue > 0) {
			$valueAttributes['class'] .= ' hide';
			$select = 'percent';
		} else if($eSale['discountPercent'] > 0) {
			$valueAttributes['class'] .= ' hide';
			$select = 'percent';
		} else if($discountValue > 0) {
			$percentAttributes['class'] .= ' hide';
			$select = 'value';
		} else {
			$valueAttributes['class'] .= ' hide';
			$select = 'percent';
		}

		$h = $form->group(
			s("Remise commerciale"),
			$form->inputGroup(
				$form->number('discountPercent', $eSale['discountPercent'], $percentAttributes).
				// Sans remise en valeur, le champ masqué porte 0 comme après Sale.toggleDiscountType() : une valeur hors de son
				// minimum, qu'il ne peut pas montrer, bloquerait l'envoi du formulaire sans un mot
				$form->number('discountValue', $discountValue > 0 ? $discountValue : 0, $valueAttributes).
				$form->select(
					'discountType',
					['percent' => s('%'), 'value' => s("€")],
					$select,
					attributes: ['required' => TRUE, 'style' => 'max-width: 4rem;', 'onchange' => 'Sale.toggleDiscountType();']
				)
			).
			\util\FormUi::info(
				'<div class="hint-discount-percent">'.s("Une remise commerciale en pourcentage porte sur les articles remisables de la vente, sans les frais de livraison ni les consignes.").'</div>'.
				'<div class="hint-discount-value">'.s("Le montant remisé ne dépasse jamais celui des articles remisables de la vente.").'</div>'
			),
			attributes: ['data-wrapper' => 'discountType discountValue discountPercent']
		);

		return $h;
	}

	public function update(Sale $eSale): \Panel {

		if(
			$eSale->isComposition() and
			$eSale->isLocked() === FALSE
		) {
			return $this->createComposition($eSale);
		}

		$form = new \util\FormUi();

		$h = '';

		$h .= $form->openAjax('/selling/sale:doUpdate', ['class' => 'sale-update-form']);

			$h .= $form->hidden('id', $eSale['id']);

			if($eSale->isLocked() === FALSE) {

				if($eSale->isPass() === FALSE) {
					$h .= $form->dynamicGroup($eSale, 'deliveredAt');
				}

				if($eSale->acceptDiscount()) {
					$h .= $this->getDiscountForm($eSale, $form);
				}

			}

			$h .= $form->dynamicGroup($eSale, 'comment');

			if(
				$eSale->acceptUpdateDelivery() or
				$eSale->acceptUpdateShopPoint()
			) {

				$h .= '<div class="util-block">';

					$h .= $form->group(content: '<h3>'.s("Livraison").'</h3>');

					if($eSale->acceptUpdateShopPoint()) {
						$h .= $form->dynamicGroup($eSale, 'shopPointPermissive');
					}

					if($eSale->acceptUpdateDeliveryAddress()) {
						$h .= $form->addressGroup(s("Adresse de livraison"), 'delivery', $eSale);
					}

					if($eSale->acceptDelivery()) {

						$h .= $form->dynamicGroup($eSale, 'shipping');

						if($eSale['hasVat']) {
							$h .= $form->dynamicGroup($eSale, 'shippingVatRate');
						}

					}



				$h .= '</div>';

			}

			$h .= $form->group(
				content: $form->submit(s("Enregistrer"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-sale-update',
			title: match($eSale['profile']) {
				Sale::COMPOSITION => s("Modifier une composition"),
				Sale::PURCHASE => s("Modifier un achat"),
				default => s("Modifier une vente"),
			},
			body: $h
		);

	}

	public function updatePayment(Sale $eSale, \Collection $cInvoiceDeposit, ?float $paymentNext, array $paymentSteps, bool $paymentNew = FALSE, \pass\Payment $ePassPayment = new \pass\Payment()): \Panel {

		// Un collectif ne vend que les places des formations d'un réseau, dont l'article n'a pas de produit qu'un avoir
		// reprendrait (`DateEnrollmentSaleLib::createSale()`) : il ne se voit pas demander l'avoir d'un remboursement.
		$h = $eSale['structure']->isCommunity() ? '' : \payment\OnlineRefundUi::getCreditNoteCards($eSale);

		if($eSale->acceptPaymentLink()) {
			$h .= new \payment\LinkUi()->showExistingPaymentLinksBlock($eSale['cLink']);
		}

		if($eSale->isPaymentOnline(\payment\Payment::FAILED)) {
			$h .= new \payment\PaymentTransactionUi()->getOnlinePayment($eSale);
		} else {
			$h .= new \payment\PaymentTransactionUi()->getPaymentForm($eSale, $cInvoiceDeposit, $paymentNext, $paymentSteps, $paymentNew, $ePassPayment);
		}

		return new \Panel(
			id: 'panel-sale-update',
			title: $eSale['cPayment']->empty() ?
				s("Choisir le règlement") :
				s("Changer le règlement"),
			body: $h
		);

	}

	public function updateShop(Sale $eSale): \Panel {

		$eSale->expects(['cShop']);

		$form = new \util\FormUi();

		$h = '';

		$h .= $form->openAjax('/selling/sale:doAssociateShop');

			$h .= $form->hidden('id', $eSale['id']);

			$h .= $form->group(
				s("Vente"),
				SaleUi::link($eSale, newTab: TRUE)
			);

			$h .= $form->dynamicGroup($eSale, 'shopDate');

			$h .= $form->group(
				content: $form->submit(s("Enregistrer"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-sale-associate',
			title: s("Associer une vente à une boutique"),
			body: $h
		);

	}

	public function updateCustomer(Sale $eSale): \Panel {

		$form = new \util\FormUi();

		$h = '';

		$h .= $form->openAjax('/selling/sale:doUpdateCustomer');

			$h .= $form->hidden('id', $eSale['id']);

			$h .= $form->dynamicGroup($eSale, 'customer');

			$h .= $form->group(
				content: $form->submit(s("Enregistrer"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-sale-customer',
			title: $eSale['customer']->empty() ? s("Choisir un client") : s("Transférer à un autre client"),
			body: $h
		);

	}

	public function updateDiscount(Sale $eSale): \Panel {

		$form = new \util\FormUi();

		$h = '';

		$h .= $form->openAjax('/selling/sale:doUpdateDiscount');

			$h .= $form->hidden('id', $eSale['id']);

			$h .= $this->getDiscountForm($eSale, $form);

			$h .= $form->group(
				content: $form->submit(s("Enregistrer"))
			);

		$h .= $form->close();

		if($eSale['discountPercent'] > 0 or $eSale['discountValue'] > 0) {
			$title = s("Modifier la remise");
		} else {
			$title = s("Ajouter une remise");
		}

		return new \Panel(
			id: 'panel-sale-discount',
			title: $title,
			body: $h
		);

	}

	/**
	 * Le panneau de remise de la vente en cours de l'appareil, en gabarit : le formulaire d'`updateDiscount()`, sans
	 * id, que la caisse de l'appareil ouvre sous l'un des deux titres et dont elle intercepte l'envoi.
	 */
	public function getDiscountTemplate(Sale $eSale): string {

		$form = new \util\FormUi();

		$h = '<template data-market-device-template="discount" '.attr('data-market-device-add', s("Ajouter une remise")).' '.attr('data-market-device-update', s("Modifier la remise")).'>';

			$h .= $form->openAjax('/selling/sale:doUpdateDiscount');

				$h .= $this->getDiscountForm($eSale, $form);

				$h .= $form->group(
					content: $form->submit(s("Enregistrer"))
				);

			$h .= $form->close();

		$h .= '</template>';

		return $h;

	}

	/**
	 * Le panneau du client de la vente en cours de l'appareil, en gabarit : le champ d'`updateCustomer()`, sans id,
	 * que la caisse de l'appareil ouvre et dont elle intercepte l'envoi. La recherche propose d'ajouter un client, que
	 * la création rend au champ (`customer:doCreate`). Quand elle échoue, la caisse le dit dans la liste avec le texte
	 * du champ, sous l'entrée d'ajout grisée.
	 */
	public function getCustomerTemplate(Sale $eSale): string {

		$form = new \util\FormUi();

		$h = '<template data-market-device-template="customer" '.attr('data-market-device-title', s("Transférer à un autre client")).' '.attr('data-market-device-title-none', s("Choisir un client")).'>';

			$h .= $form->openAjax('/selling/sale:doUpdateCustomer');

				$h .= $form->dynamicGroup($eSale, 'customer', function(\PropertyDescriber $d) {

					$body = $d->autocompleteBody;

					$d->autocompleteBody = function(\util\FormUi $form, Sale $e) use($body) {

						return $body->call($form, $form, $e) + [
							'origin' => 'field'
						];

					};

					$d->attributes['data-market-device-offline'] = s("Pas de réseau pour chercher ou ajouter un client. Vous pouvez continuer la vente sans client.");
					$d->attributes['data-market-device-create'] = CustomerUi::getAutocompleteCreateItem();

				});

				$h .= $form->group(
					content: $form->submit(s("Enregistrer"))
				);

			$h .= $form->close();

		$h .= '</template>';

		return $h;

	}

	public static function getCompositionSwitch(\structure\Structure $eStructure, string $btn): string {

		\Asset::css('selling', 'sale.css');

		$eMember = $eStructure->getMember();

		// ⚠️ Le commutateur enregistre une préférence **sur l'adhésion** : sans adhésion il n'a
		// rien où écrire, et son propre rendu lit `$eMember['id']` et
		// `$eMember['viewAnalyzeComposition']` sur un élément vide. Mesuré le 2026-09-05 en
		// posant un article composé sur la ferme école : deux notices `Undefined array key` et un
		// `post-id=""` dans le menu. Une ferme école n'a aucune adhésion, et c'est la copie de
		// n'importe quelle ferme réelle qui vend un produit composé.
		if($eMember->empty()) {
			return '';
		}

		$action = fn($to) => attrs([
			'data-ajax' => \util\FormUi::getQuickUrl($eMember),
			'post-id' => $eMember['id'],
			'post-property' => 'viewAnalyzeComposition',
			'post-view-analyze-composition' => $to,
		]);

		$composition = \Asset::icon('puzzle-fill');
		$ingredient = \Asset::icon('puzzle-fill').' '.\Asset::icon('arrow-right').' '.\Asset::icon('boxes');

		$h = '<a data-dropdown="bottom-start" class="btn '.$btn.' dropdown-toggle">'.($eMember['viewAnalyzeComposition'] === \structure\Member::COMPOSITION ? $composition : $ingredient).'</a>';
		$h .= '<div class="dropdown-list">';

			if($eMember['viewAnalyzeComposition'] === \structure\Member::COMPOSITION) {
				$h .= '<a '.$action(\structure\Member::INGREDIENT).' data-confirm="'.s("Remplacer les produits composés par leur composition dans l'affichage ?").'" class="dropdown-item">'.$ingredient.'</a>';
			} else {
				$h .= '<a '.$action(\structure\Member::COMPOSITION).' data-confirm="'.s("Ne plus remplacer les produits composés par leur composition ?").'" class="dropdown-item">'.$composition.'</a>';
			}

		$h .= '</div>';

		return $h;

	}

	public static function getVatRates(\structure\Structure $eStructure, bool $short = FALSE): array {

		$vat = \product\ProductUi::getVat($eStructure, $short);
		$vatRates = [];

		foreach($vat as $key => $text) {
			$vatRates[(string)\product\ProductSetting::getVatRate($eStructure, $key)] = $text;
		}

		return $vatRates;

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Sale::model()->describer($property, [
			'customers' => s("Clients"),
			'customer' => s("Client"),
			'deliveredAt' => fn($e) => match($e['profile']) {
				Sale::COMPOSITION => s("Pour les livraisons à partir du"),
				Sale::PURCHASE => s("Date d'achat"),
				default => s("Date de vente")
			},
			'paidAt' => s("Date de paiement"),
			'preparationStatus' => s("Statut de préparation"),
			'paymentStatus' => s("État du paiement"),
			'orderFormValidUntil' => s("Date d'échéance du devis"),
			'orderFormPaymentCondition' => s("Conditions de paiement"),
			'orderFormHeader' => s("Texte personnalisé affiché en haut du devis"),
			'orderFormFooter' => s("Texte personnalisé affiché en bas du devis"),
			'deliveryNoteDate' => s("Date de livraison"),
			'deliveryNoteHeader' => s("Texte personnalisé affiché en haut du bon de livraison"),
			'deliveryNoteFooter' => s("Texte personnalisé affiché en bas du bon de livraison"),
			'discountPercent' => s("Remise commerciale (en %)"),
			'discountValue' => s("Remise commerciale (en €)"),
			'shipping' => \product\ProductUi::getShippingName(),
			'shippingVatRate' => s("Taux de TVA sur les frais de livraison"),
			'shop' => s("Boutique"),
			'shopDate' => s("Associer à"),
			'shopPointPermissive' => s("Mode de livraison"),
			'comment' => s("Commentaire interne"),
			'source' => s("Gamme de produits proposée à la vente"),
			'catalogs' => s("Choisir les catalogues proposés à la vente"),
			'productsList' => s("Choisir les produits proposés à la vente"),
			'itemsList' => s("Choisir les articles proposés à la vente"),
		]);

		switch($property) {

			case 'customer' :
				$d->autocompleteBody = function(\util\FormUi $form, Sale $e) {

					$e->expects(['structure']);

					$body = [
						'structure' => $e['structure']['id'],
						'new' => TRUE
					];

					if($e['profile'] === Sale::PURCHASE) {
						$body['type'] = Customer::PRO;
					}

					if($e['type'] !== NULL) {
						$body['type'] = $e['type'];
					}

					$body['destination'] = match($e['profile']) {
						Sale::MARKET => Customer::COLLECTIVE,
						Sale::SALE_MARKET => Customer::INDIVIDUAL,
						default => NULL
					};

					return $body;
				};
				new CustomerUi()->query($d);
				break;

			case 'customers' :
				$d->autocompleteDefault = fn(Sale $e) => $e['cCustomer'] ?? new \Collection();
				$d->autocompleteBody = function(\util\FormUi $form, Sale $e) {
					$e->expects(['structure']);
					return [
						'structure' => $e['structure']['id'],
						'type' => $e['type'],
						'new' => TRUE
					];
				};
				new CustomerUi()->query($d, multiple: TRUE);
				break;

			case 'shopDate' :
				$d->field = function(\util\FormUi $form, Sale $e) {

					$e->expects(['cShop']);

					$cShop = $e['cShop']->find(fn($eShop) => $eShop['cDate']->notEmpty());

					$list = '';

					foreach($cShop as $eShop) {

						$cDate = $eShop['cDate']->find(fn($eDate) => $eDate['deliveryDate'] !== NULL);
						$eDateContinuous = $eShop['cDate']->find(fn($eDate) => $eDate['deliveryDate'] === NULL, limit: 1);

						$list .= '<fieldset class="form-fieldset form-fieldset-notched form-fieldset-name">';
							$list .= '<legend>'.encode($eShop['name']).'</legend>';

							$cDateShop = new \Collection();

							if($eDateContinuous->notEmpty()) {
								$cDateShop[$eDateContinuous['id']] = $eDateContinuous;
							}

							$cDateShop->appendCollection($cDate);

							// `required` retire l'option « Aucun » : rien ne détache ici une vente de sa boutique
							$list .= $form->radios('shopDate', $cDateShop, $e['shopDate'] ?? new \shop\Date(), attributes: [
								'callbackRadioContent' => fn($eDate) => ($eDate['deliveryDate'] === NULL) ?
									s("En continu") :
									s("Livraison du {value}", \util\DateUi::numeric($eDate['deliveryDate'])),
								'required' => TRUE,
							]);

						$list .= '</fieldset>';

					}

					if($list) {
						return $list;
					} else {

						$message = match($e['type']) {
							Sale::PRIVATE => s("Nous n'avons pas trouvé de boutique pour clients particuliers à associer à cette vente."),
							Sale::PRO => s("Nous n'avons pas trouvé de boutique pour clients professionnels à associer à cette vente."),
						};

						return \main\DesignUi::getCallout('info', $message);

					}

				};
				$d->group = function(Sale $e) {

					$e->expects(['shop']);

					$hide = $e['shop']->empty() ? '' : 'hide';

					return [
						'id' => 'sale-write-date',
						'class' => $hide
					];

				};
				break;

			case 'shopPointPermissive' :
				$d->field = 'select';
				$d->values = fn(Sale $e) => $e['cPoint']->makeArray(function($ePoint) {
					return [
						'value' => $ePoint['id'],
						'label' => $ePoint['name'].' / '.\shop\PointUi::p('type')->values[$ePoint['type']]
					];
				}) ?? $e->expects(['cPoint']);
				$d->default = fn(Sale $e) => $e['shopPoint'];
				$d->placeholder = s("Non défini");
				break;

			case 'discountPercent' :
				$d->unit = s("%");
				$d->after = \util\FormUi::info(s("La remise commerciale porte sur les articles remisables de la vente, sans les frais de livraison ni les consignes."));
				break;

			case 'discountValue' :
				$d->unit = s("€");
				break;

			case 'deliveryCountry' :
				$d->values = fn(Sale $e) => \user\Country::form();
				$d->attributes = fn(\util\FormUi $form, Sale $e) => [
					'group' => is_array(\user\Country::form()),
				];
				$d->required = TRUE;
				break;

			case 'deliveredAt' :
				$d->default = fn(Sale $e) => ($e['deliveredAt'] ?? \Clock::date());
				$d->labelAfter = function(Sale $e) {

					// Une composition réécrit les paniers déjà vendus sur sa période (`SaleLib::recalculateComposition()`), à sa
					// création comme à chaque modification (retour du 2026-12-06)
					if($e->isComposition()) {
						return \util\FormUi::info(
							s("Chaque {product} déjà vendu à partir de cette date, et jusqu'à la composition suivante, prend ce contenu. Un panier que vous avez personnalisé ou déjà facturé ne change pas.", ['product' => '<u>'.encode($e['compositionOf']['name']).'</u>'])
						);
					}

				};
				$d->group = function(Sale $e) {

					$e->expects(['shop']);

					// Une vente de la boutique sans date, la souscription d'un abonnement en ligne, garde sa date de livraison. La
					// modification rapide, qui n'ouvre que cette date, la montre toujours (`\main\QuickSheetUi`).
					$hide = ($e->isQuick() or $e['shop']->empty() or $e['shopDate']->empty() or $e['shopDate']['deliveryDate'] === NULL) ? '' : 'hide';

					return [
						'id' => 'sale-write-delivered-at',
						'class' => $hide
					];

				};
				break;

			case 'shopComment' :
				$d->field = 'textarea';
				$d->attributes = ['data-limit' => Sale::model()->getPropertyRange('shopComment')[1]];
				break;

			case 'taxes' :
				$d->values = [
					Sale::INCLUDING => s("TTC"),
					Sale::EXCLUDING => s("HT"),
				];
				break;

			case 'shipping' :
				$d->unit = fn(\util\FormUi $form, Sale $e) => s("€ {taxes}", ['taxes' => $e->getTaxes()]);
				break;

			case 'shippingVatRate' :
				$d->field = function(\util\FormUi $form, Sale $e) {

					$values = [];

					foreach(\product\ProductUi::getVat($e['structure']) as $position => $text) {
						$rate = \product\ProductSetting::getVatRate($e['structure'], $position);
						$values[(string)$rate] = s("Personnalisé - {value}", $text);
					}

					$defaultVat = $e['structure']->conf(Configuration::class)['defaultVatShipping'];
					$defaultVatRate = ($defaultVat !== NULL) ? \product\ProductSetting::getVatRate($e['structure'], $defaultVat) : NULL;

					return $form->select('shippingVatRate', $values, $e['shippingVatRate'], [
						'placeholder' => ($defaultVat !== NULL) ? s("Par défaut - {value} %", $defaultVatRate) : \selling\ConfigurationUi::p('defaultVatShipping')->placeholder
					]);

				};
				break;

			case 'preparationStatus' :
				$d->values = [
					Sale::DRAFT => s("Brouillon"),
					Sale::BASKET => s("Panier"),
					Sale::EXPIRED => s("Expiré"),
					Sale::CONFIRMED => s("Confirmé"),
					Sale::SELLING => \Asset::icon('cash-register').' '.s("Caisse"),
					Sale::PREPARED => s("Préparé"),
					Sale::DELIVERED => s("Livré"),
					Sale::CANCELED => s("Annulé"),
				];
				break;

			case 'paymentStatus' :
				$d->values = [
					Sale::PAID => s("Payé"),
					Sale::NOT_PAID => s("Non payé"),
					Sale::PARTIAL_PAID => s("Payé partiellement"),
					Sale::OVERPAID => s("Trop-perçu"),
					Sale::FAILED => s("Paiement en échec"),
					Sale::NEVER_PAID => s("Ne sera pas payé"),
				];
				break;

			case 'overpaidAllocation' :
				$d->values = [
					Sale::TIP => s("Pourboire"),
					Sale::WALLET => s("Cagnotte du client"),
					Sale::REFUND => s("Rembourser le client"),
					Sale::GAP => s("Écart géré automatiquement en comptabilité"),
				];
				break;

			case 'orderFormPaymentCondition' :
				$d->placeholder = s("Ex. : Acompte de 20 % à la signature du devis, et solde à la livraison.");
				$d->after = \util\FormUi::info(s("Facultatif, indiquez ici les conditions de paiement après acceptation du devis."));
				break;

			case 'source' :
				$d->field = 'radio';
				$d->values = [
					'sale-catalog' => s("Passer par les catalogues"),
					'sale-direct' => s("Choisir mes produits"),
				];
				$d->required = TRUE;
				break;

			case 'catalogs' :
				$d->labelAfter = \util\FormUi::info(s("les modifications réalisées sur les catalogues sélectionnés postérieurement à la création de la vente ne seront pas répercutées dans la caisse enregistreuse."));
				$d->field = fn(\util\FormUi $form, Sale $eSale) => new \catalog\CatalogUi()->getField($form, $eSale);
				break;

			case 'productsList' :
				$d->field = function(\util\FormUi $form, Sale $e) {

					if($e['cProduct']->empty()) {
						return '<div class="util-empty">'.s("Aucun produit n'est disponible à la vente.").'</div>';
					}

					if(StallUi::accept($e)) {
						return new StallUi()->get($form, $e);
					}

					return new ItemUi()->getCreateByProductField(
						'sale',
						$e['cProduct'], $e['cCategory'], $e['cCatalogSearch'],
						fn($cProduct) => new ItemUi()->getCreateByCategoryField($form, $e, $cProduct)
					);
				};
				$d->wrapper = 'productsList';
				$d->group = [
					'for' => FALSE
				];
				break;

			case 'itemsList' :
				$d->field = function(\util\FormUi $form, Sale $e) {

					if($e['cItem']->empty()) {
						return '<div class="util-empty">'.s("Aucun article n'est disponible à la vente.").'</div>';
					}

					return new ItemUi()->getCreateByItemField(
						$e,
						$e['cItem'],
						($e['fromTransaction'] ?? FALSE) === FALSE
					);
				};
				$d->wrapper = 'itemsList';
				$d->group = [
					'for' => FALSE
				];
				break;

		}

		return $d;

	}

}
?>
