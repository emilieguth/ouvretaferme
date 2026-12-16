<?php
namespace selling;

/**
 * Ce que les blocs et les contributions de la vente montrent sur l'accueil d'une structure.
 *
 * L'intérieur d'une carte ou d'une ligne de la file, et rien d'autre : le cadre, le titre, l'icône de l'univers et le geste de
 * pied sont au socle (`base/dashboard/ui/Dashboard.u.php`), ce qui permet de déplacer un bloc sans le
 * réécrire. Aucune présentation existante du produit n'est réemployée ici, `SaleUi::getNextSales()`
 * comme `StructureUi::getStarted()` ayant été écrites pour un autre écran, et la seconde ayant coûté
 * son incrément au lot 1 : un bloc lit les Lib et rend sa propre présentation.
 *
 * Tout ce qui suit se compose de `util-*` du système de design, ce qui garantit qu'un bloc porté
 * demain dans une vignette du poste du haut n'emportera pas avec lui le dessin d'une carte. La seule
 * feuille, `dashboard.css`, ne fait que tenir le montant d'une livraison en face de son client.
 */
class DashboardUi {

	public function getTitle(string $name, ?array $values = NULL): string {

		return match($name) {
			'selling-deliveries' => s("Prochaines livraisons"),
			'selling-unpaid' => s("Factures non réglées"),
			'selling-drafts' => s("Ventes en brouillon"),
			'selling-bilan' => s("Ventes de l'année"),
			'selling-top' => $this->getTopTitle(($values === NULL) ? SellingSetting::DASHBOARD_TOP_PRODUCT : $values['view']),
			'selling-preparing-today', 'selling-preparing' => s("Commandes à préparer"),
			'selling-late' => s("Commandes en retard de livraison")
		};

	}

	/**
	 * Les mots du bouton que le socle pose en pied de carte, là où l'adresse vient de
	 * `DashboardLib::getUrl()` : un `.l.php` n'a pas le droit d'appeler `s()`, et c'est ce qui range le
	 * libellé ici et l'adresse là-bas.
	 */
	public function getUrlLabel(string $name): string {

		return match($name) {
			'selling-deliveries', 'selling-drafts' => s("Voir les ventes"),
			'selling-unpaid' => s("Voir les factures"),
			// Les mots suivent l'adresse de `DashboardLib::getUrl()`, qui ne mène à l'analyse qu'avec son droit.
			'selling-bilan' => \structure\Structure::getConnected()->canAnalyzeCommercialisation() ? s("Analyser les ventes") : s("Voir les ventes"),
			// Sous le bilan, son pied suit le sien : il dit l'analyse où il mène, par produit.
			'selling-top' => \structure\Structure::getConnected()->canAnalyzeCommercialisation() ? s("Voir la liste complète") : s("Voir les ventes"),
			// La ligne ouvre la liste des commandes de son jour, où elles se préparent (L115, L153).
			'selling-preparing-today', 'selling-preparing' => s("Voir"),
			// Le bouton ouvre la liste des ventes en retard, il ne livre rien (L78).
			'selling-late' => s("Consulter")
		};

	}

	public function render(string $name, \structure\Structure $eStructure, array $values): string {

		return match($name) {
			'selling-deliveries' => $this->getDeliveries($eStructure, $values),
			'selling-unpaid' => $this->getUnpaid($eStructure, $values),
			'selling-drafts' => $this->getDrafts($values),
			'selling-bilan' => $this->getBilan($values),
			'selling-top' => $this->getTop($eStructure, $values),
			'selling-preparing-today', 'selling-preparing' => $this->getPreparing($values),
			'selling-late' => $this->getLate($values),
			'selling-shortcut-preparing' => s("À préparer aujourd'hui"),
			'selling-shortcut-sales' => s("Ventes")
		};

	}

	/**
	 * Le jour regardé ouvre la carte avec sa liste entière, puis les autres jours de la fenêtre en
	 * rangs (L202, décidé le 2026-11-16). La bande de tuiles qui la précédait ne tenait pas dans une
	 * colonne de l'accueil, et le jour choisi ne s'y lisait que par le fond de sa tuile.
	 */
	private function getDeliveries(\structure\Structure $eStructure, array $values): string {

		\Asset::css('selling', 'dashboard.css');

		$day = $values['day'];

		$h = \main\DesignUi::getTitle(NULL, '<div>'.self::getDeliveryDayLabel($day['date'], $values['today'], $values['tomorrow']).'</div>', '<div>'.self::getDeliveryDayFigures($day).'</div>');

		if($day['prepared'] > 0) {
			$h .= '<p class="util-annotation">'.s("{prepared} sur {sales} déjà préparées", ['prepared' => $day['prepared'], 'sales' => $day['sales']]).'</p>';
		}

		$h .= $this->getDeliverySales($values['markets'], $values['sales'], $values['others'], $values['othersTurnover']);
		$h .= $this->getDeliveryDays($eStructure, $values['days'], $day['date'], $values['today'], $values['tomorrow']);

		return $h;

	}

	/**
	 * Les autres jours de la fenêtre, un rang chacun avec ce que sa tête porterait. Un rang touché
	 * rappelle le bloc sur son jour, par la route qui ne rend que le nœud du bloc (`urlBlock()`), et ce
	 * jour passe en tête. Un seul jour dans la fenêtre ne laisse rien à choisir, et la liste ne s'ouvre pas.
	 */
	private function getDeliveryDays(\structure\Structure $eStructure, array $days, string $selected, string $today, string $tomorrow): string {

		$rows = '';

		foreach($days as $day) {

			if($day['date'] === $selected) {
				continue;
			}

			$cells = '<div>'.self::getDeliveryDayLabel($day['date'], $today, $tomorrow).'</div>';
			$cells .= '<div>'.self::getDeliveryDayFigures($day).'</div>';

			$rows .= \main\DesignUi::getRow('a', $cells, attributes: [
				'data-ajax' => \dashboard\DashboardUi::urlBlock($eStructure, 'selling-deliveries', $day['date']),
				'data-ajax-method' => 'get',
			]);

		}

		if($rows === '') {
			return '';
		}

		return \main\DesignUi::getRows('<div class="util-label">'.s("Les autres jours").'</div>'.$rows, 'flush', 'selling-dashboard-deliveries');

	}

	/**
	 * Le jour en tête s'écrit comme ses rangs, à la taille du texte : un intertitre pèserait plus
	 * que le titre de la carte. Le nom du jour suit le socle (`DashboardUi::getDate()`), comme la
	 * carte des distributions du même accueil. Il s'écrit sans gras, en tête comme en rang : la carte
	 * ne marque que ses montants.
	 */
	private static function getDeliveryDayLabel(string $date, string $today, string $tomorrow): string {
		return mb_ucfirst(\dashboard\DashboardUi::getDate($date, $today, $tomorrow));
	}

	/**
	 * Le nombre de livraisons du jour, marchés compris, puis leur montant hors taxes à l'euro. Un jour à
	 * 0 € ne dit pas de montant : un marché n'a de prix qu'une fois sa caisse tenue, et « 0 € » s'y
	 * lirait comme un chiffre arrêté.
	 */
	private static function getDeliveryDayFigures(array $day): string {

		$sales = $day['sales'] + $day['markets'];

		$h = p("{value} vente", "{value} ventes", $sales, ['value' => $sales]);

		if(round($day['turnover']) > 0) {
			$h .= ' · <b>'.s("{value} HT", \util\TextUi::money($day['turnover'], precision: 0)).'</b>';
		}

		return $h;

	}

	/**
	 * La forme de rang de l'accueil, celle que portent aussi les interventions de la semaine et les
	 * livraisons en ligne : des rangs sans châssis, séparés par un filet plein. `util-table` posait ici
	 * une ombre, un fond blanc et un rayon, donc une carte dans une carte.
	 *
	 * Le jour porte souvent plus de commandes que la carte n'en montre : celles qui restent ferment la
	 * liste sur un dernier rang, dont la somme avec les précédents fait le montant du jour. C'est la
	 * liste qui dit alors qu'elle est partielle, et non une légende sous elle.
	 *
	 * La ligne déjà préparée porte la marque du produit, celle que la liste des ventes pose sur la même
	 * commande : le libellé vient du describer, jamais d'un `match` écrit ici.
	 *
	 * Les marchés ouvrent la liste sous leur propre intertitre, hors du classement par prix qui ne
	 * les concerne pas. Ce qu'ils sont ne se lit pas sur leur ligne : 211 des 315 ventes de marché
	 * ouvertes du parc portent un nom de client qui ne dit pas « marché » (mesuré le 2026-09-30 :
	 * `MARVEJOLS`, `paniers`, `vente directe`, `Ferme d'isé`). Le second intertitre n'est pas une
	 * symétrie, il ferme le premier, sans quoi la première commande se lirait sous « Marché » ; et les
	 * deux s'effacent avec les marchés, donc un jour ordinaire rend la liste d'avant, sans un nœud de
	 * plus.
	 *
	 * Aucune marque d'état sur une ligne de marché : aucun des 8 046 marchés du parc n'est jamais
	 * `prepared`, et l'annonce « x sur y » au-dessus ne les compte pas.
	 */
	private function getDeliverySales(array $markets, array $sales, int $others, float $othersTurnover): string {

		$rows = '';

		if($markets !== []) {

			$rows .= '<div class="util-label">'.p("Caisse enregistreuse", "Caisses enregistreuses", count($markets)).'</div>';

			foreach($markets as $market) {

				$cells = '<div>'.self::getSaleCustomer($market).'</div>';
				$cells .= '<div><b>'.self::getTurnover($market['turnover']).'</b></div>';

				$rows .= \main\DesignUi::getRow('div', $cells);

			}

			if($sales !== []) {
				$rows .= '<div class="util-label">'.s("Commandes").'</div>';
			}

		}

		foreach($sales as $sale) {

			$cells = '<div>';

				$cells .= self::getSaleCustomer($sale);

				if($sale['preparationStatus'] === Sale::PREPARED) {
					$cells .= ' <span class="badge badge-prepared">'.SaleUi::p('preparationStatus')->values[Sale::PREPARED].'</span>';
				}

			$cells .= '</div>';

			$cells .= '<div><b>'.self::getTurnover($sale['turnover']).'</b></div>';

			$rows .= \main\DesignUi::getRow('div', $cells);

		}

		if($others > 0) {

			$cells = '<div>'.p("{value} autre commande", "{value} autres commandes", $others, ['value' => $others]).'</div>';
			$cells .= '<div><b>'.self::getTurnover($othersTurnover).'</b></div>';

			$rows .= \main\DesignUi::getRow('div', $cells);

		}

		return \main\DesignUi::getRows($rows, class: 'selling-dashboard-deliveries');

	}

	/**
	 * Une quantité à la virgule, au centième, comme celles du bloc des récoltes voisin. Les espaces sont
	 * insécables comme dans `UnitUi::getValue()`, une unité courte pouvant en porter (« x 250 g ») : la
	 * quantité ne se coupe pas en fin de ligne.
	 */
	private static function getItemQuantity(array $item): string {

		$quantity = \util\TextUi::number(round($item['quantity'], 2), NULL);

		if($item['unit'] === NULL) {
			return $quantity;
		}

		return $quantity."\u{00A0}".\util\TextUi::nonBreaking(encode($item['unit']['short']));

	}

	/**
	 * Un montant nul ne s'annonce pas, ni dans une cellule du tableau ni dans le titre du jour, le produit
	 * distinguant partout la valeur absente de la valeur sans objet. Un marché commencé le matin vaut zéro
	 * en base jusqu'à ce que la caisse tourne, et « 0,00 € » se lisait comme un chiffre arrêté.
	 *
	 * Le titre du jour arrondit à l'euro, comme les montants de « À faire » (L67), et chaque ligne garde
	 * ses centimes et dit HT, comme le titre (L152).
	 */
	private static function getTurnover(float $turnover): string {
		return ($turnover === 0.0) ? '' : s("{value} HT", \util\TextUi::money($turnover));
	}

	private static function getSaleCustomer(array $sale): string {

		if($sale['customer'] === NULL) {
			return '<span class="util-empty">'.s("Sans client").'</span>';
		}

		return '<a href="/vente/'.$sale['id'].'">'.encode($sale['customer']).'</a>';

	}

	/**
	 * Le restant dû en chiffre, puis une rangée par geste qu'il demande, comme les autres tuiles de la
	 * colonne : ce qui attend et combien de factures à gauche, ce qu'elles pèsent et depuis quand à droite.
	 * La rangée mène à la liste que son geste demande, les factures à relancer ou celles qu'aucune relance
	 * ne prend, et le pied reste le seul bouton de la tuile (retours du 01/11/2026).
	 *
	 * Le chiffre est le reste dû des factures émises sur la période, et non le montant facturé, à
	 * l'euro comme tout montant en titre, et la période se lit et se change dans son libellé (L147) :
	 * une structure qui connaît son retard lirait sinon un total faux, les factures plus anciennes n'y
	 * étant pas.
	 */
	private function getUnpaid(\structure\Structure $eStructure, array $values): string {

		\Asset::css('selling', 'dashboard.css');

		$periods = [];

		foreach($values['periods'] as $months) {
			$periods[$months] = s("{value} derniers mois", $months);
		}

		$h = \dashboard\DashboardUi::getValue(
			\util\TextUi::money($values['amount'], precision: 0),
			p("restant dû sur {value} facture des", "restant dû sur {value} factures des", $values['invoices']).' '.\dashboard\DashboardUi::getFocusMenu($eStructure, 'selling-unpaid', s("Factures émises depuis"), $periods, (string)$values['months']),
			s("TTC")
		);

		$rows = '';

		foreach($values['lines'] as $reminder => $line) {

			if($line === NULL) {
				continue;
			}

			$rows .= match($reminder) {
				Invoice::REMINDER_NONE => $this->getUnpaidRow($line, s("Factures en retard"), $line['secondReminded'] > 0),
				Invoice::REMINDER_SECOND => $this->getUnpaidRow($line, s("À relancer une 2<sup>e</sup> fois"), TRUE),
				Invoice::REMINDER_FIRST => $this->getUnpaidRow($line, s("À relancer une 1<sup>re</sup> fois"), FALSE)
			};

		}

		if($rows !== '') {
			$h .= \main\DesignUi::getRows($rows, class: 'selling-dashboard-unpaid');
		}

		return $h;

	}

	/**
	 * Le montant est la somme des factures de la rangée, seul à droite, et le retard celui de la plus
	 * ancienne, d'où « jusqu'à » dès qu'il y en a deux. Il suit le compte sur la ligne sous le libellé. L'échéance
	 * dépassée, il prend l'encre d'alerte, sans fond, et son nombre le gras, comme le retard des interventions de la
	 * semaine (skill `ui`, « un retard prend l'encre d'alerte, en gras, sans fond ni badge ») ; à plusieurs, « de
	 * retard » tombe pour tenir la ligne à 286 px, l'encre et le libellé le disant. L'encre est celle que la liste des
	 * factures donne au même retard (`InvoiceUi::getLateTone()`) : le danger quand la rangée attend la deuxième relance
	 * ou porte une facture qui l'a reçue (`$lasting`), l'alerte sinon.
	 *
	 * Le montant est un détail, donc il garde ses centimes comme toute ligne de l'accueil (L152). Il porte le gras du
	 * rang tant que rien n'est en retard ; en retard, le gras passe au nombre de jours, la valeur qu'on vient lire, et
	 * le montant reste au corps du texte (skill `ui`, « Le gras marque un seul niveau »).
	 */
	private function getUnpaidRow(array $line, string $label, bool $lasting): string {

		$late = ($line['waitingDays'] !== NULL and $line['waitingDays'] > 0);
		$days = p("{value} jour", "{value} jours", $line['waitingDays'], ['value' => $late ? '<b>'.$line['waitingDays'].'</b>' : $line['waitingDays']]);

		$cells = '<div>';
			$cells .= $label;
			$cells .= '<div class="util-annotation">';
				$cells .= p("{value} facture", "{value} factures", $line['invoices']);
				$cells .= ' · <span'.($late ? ' class="util-text-state util-deck-accent-'.($lasting ? 'danger' : 'warning').'"' : '').'>'.p("{days} de retard", "jusqu'à {days}", $line['invoices'], ['days' => $days]).'</span>';
			$cells .= '</div>';
		$cells .= '</div>';

		$amount = s("{value} TTC", \util\TextUi::money($line['amount']));
		$cells .= $late ? '<span>'.$amount.'</span>' : '<b>'.$amount.'</b>';

		return \main\DesignUi::getRow('a', $cells, attributes: ['href' => $line['url']]);

	}

	private function getDrafts(array $values): string {

		if($values['turnover'] > 0) {
			$h = \dashboard\DashboardUi::getValue(\util\TextUi::money($values['turnover'], precision: 0), p("{value} vente en brouillon", "{value} ventes en brouillon", $values['sales']), s("HT"));
		} else {
			$h = \dashboard\DashboardUi::getValue(\util\TextUi::number($values['sales']), p("vente en brouillon", "ventes en brouillon", $values['sales']));
		}

		$h .= '<p class="util-annotation">';

			if($values['waitingDays'] > 0) {
				$h .= s("La plus ancienne devait être livrée le {date}, il y a {days}.", ['date' => \util\DateUi::numeric($values['oldest'], \util\DateUi::DATE), 'days' => p("{value} jour", "{value} jours", $values['waitingDays'], ['value' => $values['waitingDays']])]);
			} else {
				$h .= s("La première est à livrer le {date}.", ['date' => \util\DateUi::numeric($values['oldest'], \util\DateUi::DATE)]);
			}

		$h .= '</p>';

		return $h;

	}

	/**
	 * Le montant livré depuis le 1er janvier et son écart à la même période de l'an dernier, puis ses
	 * barres, une par mois : le grand chiffre est la somme du graphique.
	 */
	private function getBilan(array $values): string {

		$ui = new \dashboard\DashboardUi();

		$h = \dashboard\DashboardUi::getValue(\util\TextUi::money($values['turnover']['now'], precision: 0), s("livrés en {year}", ['year' => $values['year']]), s("HT"));
		$h .= $ui->getComparison($values['turnover']['variation'], s("sur la même période de {year}", ['year' => $values['year'] - 1]));

		$h .= $ui->getChart(
			$values['turnover']['bars'],
			array_map(fn(int $month): string => mb_strtoupper(mb_substr(\util\DateUi::getMonthName($month), 0, 1)), $values['months']),
			fn(float $max): string => s("{value} HT", \util\TextUi::money($max, precision: 0))
		);

		return $h;

	}

	/**
	 * Le titre du palmarès dit sa vue : c'est lui que le socle pose en menu pour passer de l'une à
	 * l'autre (`views` de la déclaration).
	 */
	private function getTopTitle(string $view): string {

		return match($view) {
			SellingSetting::DASHBOARD_TOP_PRODUCT => s("Produits les plus vendus"),
			SellingSetting::DASHBOARD_TOP_PLANT => s("Espèces les plus vendues")
		};

	}

	/**
	 * Deux diapositives, l'année puis le mois en cours, l'année d'abord : c'est elle que « Ventes de
	 * l'année » vient de chiffrer au-dessus. Un rang par produit, sa vignette et son nom, le montant hors
	 * taxes en face et la quantité dessous, puis combien d'autres produits la période a vendus.
	 */
	private function getTop(\structure\Structure $eStructure, array $values): string {

		\Asset::css('selling', 'dashboard.css');

		$slides = [];

		foreach([
			s("Cette année") => $values['periods']['year'],
			mb_ucfirst(\util\DateUi::getMonthName($values['month'])) => $values['periods']['month']
		] as $label => $period) {

			$slides[] = [
				'content' => ($period['products'] === []) ?
					'<p class="util-empty">'.$this->getTopEmpty($values['view']).'</p>' :
					$this->getTopProducts($period),
				'label' => $label,
				'current' => ($slides === [])
			];

		}

		return \main\DesignUi::getCarousel($slides, nav: TRUE);

	}

	private function getTopEmpty(string $view): string {

		return match($view) {
			SellingSetting::DASHBOARD_TOP_PRODUCT => s("Aucun produit livré sur la période."),
			SellingSetting::DASHBOARD_TOP_PLANT => s("Aucune espèce livrée sur la période.")
		};

	}

	/**
	 * Un produit, ou une espèce, par rangée de `util-share`, sa barre à l'échelle du premier de la
	 * période (retours du 01/11/2026) : l'œil compare les montants avant de les lire.
	 */
	private function getTopProducts(array $period): string {

		// Le premier produit est le plus gros montant : un montant négatif, un avoir, ne passe jamais devant.
		$max = max($period['products'][0]['turnover'], 0.01);

		$h = '';

		foreach($period['products'] as $product) {

			$h .= \main\DesignUi::getShareRow(
				encode(($product['product'] === NULL) ? $product['plant']['name'] : $product['product']['name']),
				s("{value} HT", \util\TextUi::money($product['turnover'])),
				parts: [[$product['turnover'], 'commercialisation']],
				total: $max,
				// Arrondie à l'unité comme sur l'analyse des ventes : à l'échelle d'une année, les décimales d'un poids
				// ne se lisent pas.
				valueDetail: self::getItemQuantity(['quantity' => round($product['quantity'])] + $product),
				lead: self::getTopVignette($product)
			);

		}

		if($period['others'] > 0) {
			$h .= \main\DesignUi::getShareRest(($period['products'][0]['product'] === NULL) ?
				p("{value} autre espèce", "{value} autres espèces", $period['others']) :
				p("{value} autre produit", "{value} autres produits", $period['others']), 'muted');
		}

		return \main\DesignUi::getShare($h, thin: TRUE);

	}

	/**
	 * La vignette du produit dans la vue par produit, celle de l'espèce dans la vue par espèce (L147), à
	 * la hauteur des deux lignes de la rangée, le nom et le détail de sa quantité.
	 */
	private static function getTopVignette(array $product): string {

		if($product['product'] === NULL) {
			return \plant\PlantUi::getVignette(new \plant\Plant($product['plant']), '2.5rem');
		} else {
			return \product\ProductUi::getVignette(new \product\Product($product['product']), '2.5rem');
		}

	}

	private function getPreparing(array $values): string {

		// Le jour monte dans la phrase principale, seul mot qui sépare deux lignes l'une sous l'autre
		// (L153), et la date reste dessous pour qui ne compte pas les jours. Le montant ne se sépare pas
		// de « HT » en fin de ligne, la colonne étroite coupant la phrase.
		$day = match($values['day']) {
			$values['today'] => s("aujourd'hui"),
			$values['tomorrow'] => s("demain"),
			default => lcfirst(\util\DateUi::getDayName((int)date('N', strtotime($values['day']))))
		};

		return new \dashboard\DashboardUi()->getQueueLine(
			$values['sales'],
			p("commande à préparer {day}", "commandes à préparer {day}", $values['sales'], ['day' => $day]),
			s("{date}, {amount}&nbsp;HT", ['date' => \util\DateUi::textual($values['day'], \util\DateUi::DAY_MONTH), 'amount' => \util\TextUi::money($values['turnover'], precision: 0)]),
			$values['waitingDays']
		);

	}

	/**
	 * Le montant contre le nombre annoncé, puis la fenêtre que la ligne compte, parce qu'au-delà de
	 * `SellingSetting::LATE_DELIVERY_DAYS` une commande jamais livrée n'y est plus comptée.
	 */
	private function getLate(array $values): string {

		$window = p("hier", "ces {value} derniers jours", SellingSetting::LATE_DELIVERY_DAYS);

		return new \dashboard\DashboardUi()->getQueueLine(
			$values['sales'],
			p("commande en retard de livraison", "commandes en retard de livraison", $values['sales']),
			p("{amount} HT, prévue {window}", "{amount} HT, prévues {window}", $values['sales'], ['amount' => \util\TextUi::money($values['turnover'], precision: 0), 'window' => $window]),
			$values['waitingDays']
		);

	}

}
?>
