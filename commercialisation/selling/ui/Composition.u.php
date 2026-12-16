<?php
namespace selling;

/**
 * Les repères d'une composition de panier (chantier paniers, lot L1) : la jauge de valeur dans le pied
 * du panneau de composition, d'où elle repart dans sa tête, la même jauge dans l'onglet
 * Composition du produit, et l'ardoise du jour : le panneau qui choisit ses paniers, puis le PDF.
 *
 * Planche validée en version 7. Reprise, poids et frise retirée : maquette navigable du chantier
 * panier, écrans compo-simple, compo-simple-an, compo-simple-vide et compo-familial.
 *
 * Tout ce qui s'affiche ici est préparé par la page (`CompositionLib`) : la jauge arrive calculée
 * dans `$eSale['compositionGauge']`.
 */
class CompositionUi {

	public function __construct() {

		\Asset::css('selling', 'composition.css');
		\Asset::js('selling', 'composition.js');

	}

	/** Le panneau de composition du panier, ouvert depuis le catalogue `$eCatalog`, dont la recherche porte le jeton. */
	public static function urlCreate(\product\Product $eProductBasket, \catalog\Catalog $eCatalog): string {
		return '/selling/sale:create?structure='.$eProductBasket['structure']['id'].'&compositionOf='.$eProductBasket['id'].'&catalog='.$eCatalog['id'];
	}

	/** Le choix du panier à composer depuis le catalogue `$eCatalog` (`createByCatalog()`). */
	public static function urlCreateByCatalog(\catalog\Catalog $eCatalog): string {
		return '/selling/sale:createComposition?structure='.$eCatalog['structure']['id'].'&catalog='.$eCatalog['id'];
	}

	/**
	 * La première étape de « Composer un panier » depuis un catalogue, quand la structure a plusieurs paniers de son
	 * type : une carte par panier, qui ouvre sa composition dans le même panneau (`panel-sale-create`), comme la
	 * création d'une structure demande d'abord son profil (`StructureProducerUi::create()`).
	 */
	public function createByCatalog(\catalog\Catalog $eCatalog, \Collection $cProductBasket): \Panel {

		$h = '<div class="util-cards util-cards-1">';

			foreach($cProductBasket as $eProductBasket) {

				$h .= '<a href="'.self::urlCreate($eProductBasket, $eCatalog).'" class="util-deck">';
					$h .= \main\DesignUi::getDeckHeadVisual(
						\product\ProductUi::getVignette($eProductBasket, '2.5rem'),
						encode($eProductBasket['name']),
						more: BasketUi::getAdditional($eProductBasket),
						arrow: 'chevron-right',
						aside: $this->getBasketPrice($eProductBasket, $eCatalog['type'])
					);
				$h .= '</a>';

			}

		$h .= '</div>';

		return new \Panel(
			id: 'panel-sale-create',
			width: \Panel::SHORT,
			title: s("Composer un panier"),
			subTitle: s("Catalogue {value}", encode($eCatalog['name'])),
			body: $h
		);

	}

	/** Le prix auquel le panier se vend au type du catalogue, dans les taxes où il se saisit. */
	protected function getBasketPrice(\product\Product $eProductBasket, string $type): ?string {

		$price = $eProductBasket[$type.'Price'];

		if($price === NULL) {
			return NULL;
		}

		return match($type) {
			Sale::PRIVATE => '<span class="util-unit">'.\util\TextUi::money($price).'</span>'.($eProductBasket['structure']->conf()['hasVat'] ? ' '.\product\ProductUi::getTaxes('private') : ''),
			Sale::PRO => \product\ProductUi::getProPriceValue($eProductBasket, $price, ' '.\product\ProductUi::getProTaxes($eProductBasket))
		};

	}

	/**
	 * Le pied du panneau de composition. Il remplace `StallUi::getSubmit()` pour ce seul panneau :
	 * la valeur prend sa barre.
	 *
	 * `SellingStall.refresh()` écrit le total du bon dans `#items-submit-price`, et appelle
	 * `SellingComposition.update()` pour la barre.
	 */
	public function getSubmit(Sale $eSale, \util\FormUi $form, string $submitText): string {

		$eSale->expects(['profile', 'hasVat', 'taxes', 'compositionGauge']);

		$gauge = $eSale['compositionGauge'];

		// Une composition qu'on modifie ou qu'on reprend arrive avec son bon : le pied se calcule dès le rendu, comme après un geste
		$h = '<div class="items-submit items-submit-composition" onrender="SellingStall.refresh()"';
			$h .= ' '.attr('data-price', ($gauge['price'] === NULL) ? NULL : (string)$gauge['price']);
			$h .= ' '.attr('data-scale', (string)SellingSetting::COMPOSITION_GAUGE_SCALE);
		$h .= '>';
			$h .= '<div class="stall-submit">';
				$h .= $form->submit($submitText, ['data-waiter' => s("Création en cours"), 'class' => 'btn btn-primary btn-lg']);
				$h .= StallUi::getTicketOpener($eSale, FALSE);
			$h .= '</div>';
			$h .= $this->getGauge($gauge, $eSale->getTaxes(), 'items-submit-price');
		$h .= '</div>';

		return $h;

	}

	/**
	 * La tête de la composition, neuve ou posée : d'où elle part, et « Repartir de » pour repartir
	 * d'ailleurs (retour du 2026-12-06). Le menu range par groupe les compositions que
	 * `CompositionLib::fillRestarts()` propose, celles du panier cette année, l'année précédente, puis
	 * celles des autres paniers, sans celle d'où le bon part ; un groupe vide ne se montre pas. Viennent
	 * ensuite Paniers de l'année, puis une composition vide, qui se propose toujours (écran
	 * compo-simple-vide).
	 */
	public function getRestart(Sale $eSale): string {

		$h = \main\DesignUi::getTitle(
			NULL,
			'<div>'.
				'<h3 class="mb-0">'.s("Composition du produit").'</h3>'.
				match($eSale['compositionFrom']) {
					'sale' => '<div class="util-annotation">'.$this->getRestartAnnotation($eSale).'</div>',
					'plan' => '<div class="util-annotation">'.s("Paniers de l'année, semaine {week}, {tariff}", ['week' => $eSale['compositionWeek'], 'tariff' => $this->getRestartTariff($eSale)]).'</div>',
					'empty' => ''
				}.
			'</div>',
			'<div>'.
				'<a data-dropdown="bottom-end" class="btn btn-sm btn-outline-primary dropdown-toggle">'.\Asset::icon('arrow-repeat').' '.s("Repartir de").'</a>'.
				'<div class="dropdown-list" data-composition-restart>'.$this->getRestartList($eSale).'</div>'.
			'</div>',
			'mt-2'
		);

		return $h;

	}

	/**
	 * Les départs de « Repartir de », que le panneau refait quand la date de la composition change
	 * (`SellingComposition.refreshDate()`).
	 */
	public function getRestartList(Sale $eSale): string {

		$eSale->expects(['structure', 'compositionOf', 'deliveredAt', 'compositionFrom', 'eSaleFrom', 'cSaleThisYear', 'cSaleLastYear', 'cSaleOther', 'eCompositionWeekPlan', 'eCatalog']);

		// Une composition posée se recharge dans son formulaire de modification ; les deux gardent la date du champ, que
		// `composition.js` réécrit quand elle change
		$url = $eSale->exists() ?
			'/selling/sale:update?id='.$eSale['id'].'&deliveredAt='.$eSale['deliveredAt'] :
			'/selling/sale:create?structure='.$eSale['structure']['id'].'&compositionOf='.$eSale['compositionOf']['id'].'&deliveredAt='.$eSale['deliveredAt'];

		$groups = [
			s("Ce panier") => $eSale['cSaleThisYear'],
			s("Ce panier l'année précédente") => $eSale['cSaleLastYear'],
			s("Les autres paniers") => $eSale['cSaleOther']
		];

		// Ouverte depuis un catalogue, une composition neuve le garde sur ses liens (retour du 2026-12-06)
		if(
			$eSale->exists() === FALSE and
			$eSale['eCatalog']->notEmpty()
		) {
			$url .= '&catalog='.$eSale['eCatalog']['id'];
		}

		$list = '';

		foreach($groups as $title => $cSaleRestart) {

			$items = '';

			foreach($cSaleRestart as $eSaleRestart) {

				if($eSaleRestart->is($eSale['eSaleFrom']) === FALSE) {
					$items .= '<a href="'.$url.'&from=sale&sale='.$eSaleRestart['id'].'" class="dropdown-item">'.$this->getRestartName($eSale, $eSaleRestart).'</a>';
				}

			}

			if($items !== '') {
				$list .= '<div class="dropdown-subtitle">'.$title.'</div>'.$items;
			}

		}

		if($eSale['eCompositionWeekPlan']->notEmpty() and $eSale['compositionFrom'] !== 'plan') {

			if($list !== '') {
				$list .= '<div class="dropdown-divider"></div>';
			}

			$list .= '<a href="'.$url.'&from=plan" class="dropdown-item">'.s("Paniers de l'année").'</a>';

		}

		if($list !== '') {
			$list .= '<div class="dropdown-divider"></div>';
		}

		// Sur un bon déjà vide, elle efface ce qui vient d'être saisi
		$list .= '<a href="'.$url.'&from=empty" class="dropdown-item">'.s("Composition vide").'</a>';

		return $list;

	}

	private function getRestartAnnotation(Sale $eSale): string {

		$date = \util\DateUi::numeric($eSale['eSaleFrom']['deliveredAt']);

		if($eSale['eSaleFrom']['compositionOf']->is($eSale['compositionOf'])) {
			return s("Reprise de la composition du {date}, {tariff}", ['date' => $date, 'tariff' => $this->getRestartTariff($eSale)]);
		}

		// Le complément départage deux paniers du même nom (retour du 2026-12-06)
		$eProduct = $eSale['eSaleFrom']['compositionOf'];
		$product = encode($eProduct['name']).(BasketUi::hasAdditional($eProduct) ? ' '.encode($eProduct['additional']) : '');

		return s("Reprise de {product} du {date}, {tariff}", ['product' => $product, 'date' => $date, 'tariff' => $this->getRestartTariff($eSale)]);

	}

	// Une composition qui porte un catalogue en reprend les prix (`CompositionLib::applyCatalog()`)
	private function getRestartTariff(Sale $eSale): string {

		if($eSale['eCatalog']->empty()) {
			return s("au tarif du jour");
		}

		return s("au tarif du catalogue {value}", encode($eSale['eCatalog']['name']));

	}

	/** « Composition du 25/10/2026 » pour le panier lui-même, « Panier Simple du 25/10/2026 » et son complément pour un autre. */
	protected function getRestartName(Sale $eSale, Sale $eSaleRestart): string {

		$date = \util\DateUi::numeric($eSaleRestart['deliveredAt']);

		if($eSaleRestart['compositionOf']->is($eSale['compositionOf'])) {
			return s("Composition du {value}", $date);
		}

		// Deux paniers du même nom se départagent par leur complément (retour du 2026-12-06)
		return s("{product} du {date}", ['product' => encode($eSaleRestart['compositionOf']['name']), 'date' => $date]).BasketUi::getAdditional($eSaleRestart['compositionOf'], 'composition-restart-additional');

	}

	/**
	 * La valeur d'une composition enregistrée, sur la fiche du produit, sur la page Paniers et sur la
	 * vente : le prix des produits qu'il contient avec son écart au prix du panier, puis leur nombre, en
	 * rangées d'une fiche (retours de recette du 2026-12-05). `$actions`, ses gestes (`getActions()`), se
	 * posent à droite des rangées par util-record-side. Les livraisons à venir de la composition
	 * (`BasketLib::fillUpcomingDeliveries()`), quand elles sont lues, ferment la fiche dans son pied.
	 *
	 * Une composition sans produit n'a que sa rangée Nombre de produits.
	 */
	public function getValue(Sale $eSale, int $products, string $actions = ''): string {

		$eSale->expects(['hasVat', 'taxes', 'compositionGauge']);

		$gauge = $eSale['compositionGauge'];

		// Une vente sans TVA n'a ni HT ni TTC : `getTaxes()` rend alors une chaîne vide
		$taxes = $eSale->getTaxes();
		$taxes = ($taxes === '') ? '' : ' '.$taxes;

		$content = '<ul class="util-record-list">';
			if($products > 0) {
				$content .= \main\DesignUi::getRecordItem(s("Prix des produits"), '<b>'.\util\TextUi::money($gauge['value']).'</b>'.$taxes.$this->getVariation($gauge));
			}
			$content .= \main\DesignUi::getRecordItem(s("Nombre de produits"), $products);
		$content .= '</ul>';

		$deliveries = $eSale->offsetExists('compositionDeliveries') ? $eSale['compositionDeliveries'] : [];

		if($deliveries !== []) {

			$dates = [];

			// Chaque date mène aux ventes qui portent ses paniers (retour du 2026-12-05)
			foreach($deliveries as $date => ['number' => $number, 'sales' => $sales]) {
				$dates[] = '<a href="'.\structure\StructureUi::urlSellingSales($eSale['structure'], \structure\Member::SALE).'?ids='.$sales.'">'.p("{value} panier le {date}", "{value} paniers le {date}", $number, ['date' => \util\DateUi::numeric($date)]).'</a>';
			}

			// Une ligne par livraison (retour du 2026-12-05)
			$content .= '<div class="util-record-foot">';
				$content .= '<span class="util-record-label">'.s("Prochaines livraisons").'</span>';
				$content .= '<div class="util-annotation">'.implode('', array_map(fn(string $date) => '<div>'.$date.'</div>', $dates)).'</div>';
			$content .= '</div>';

		}

		$record = \main\DesignUi::getRecord($content, fit: 'wide');

		if($actions === '') {
			return '<div class="mb-2">'.$record.'</div>';
		}

		// Les gestes à droite de la fiche, sur la ligne de ses rangées, et dessous avant 992 px (retour du 2026-12-05)
		$h = '<div class="util-record-side mb-2">';
			$h .= $record;
			$h .= $actions;
		$h .= '</div>';

		return $h;

	}

	protected function getGauge(array $gauge, string $taxes, string $id): string {

		$h = '<div class="composition-value">';

			$h .= '<div class="composition-value-amount">';
				$h .= '<span id="'.$id.'">'.\util\TextUi::money($gauge['value']).'</span>';
				if($taxes !== '') {
					$h .= ' '.$taxes;
				}
				$h .= $this->getVariation($gauge);
			$h .= '</div>';

			if($gauge['price'] === NULL) {
				$h .= '<span class="util-annotation">'.s("sans prix de vente").'</span>';
			} else {
				$h .= $this->getBar($gauge);
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * L'écart au prix est neutre dans les deux sens : un panier au-dessus de son prix n'est pas
	 * une alerte, et un sur dix est composé sous 95 % de son prix. L'écart nul prend « = » sur le châssis nu, comme
	 * partout. Sans montant, la pastille cachée attend que `composition.js` la remplisse au premier produit compté.
	 */
	protected function getVariation(array $gauge): string {

		$variation = $gauge['variation'];

		if($variation === NULL) {
			return ' '.\main\DesignUi::getVariation('', 'neutral', ['class' => 'hide', 'data-composition-variation' => '']);
		}

		if($variation === 0) {
			return ' '.\main\DesignUi::getVariation('=', attributes: ['data-composition-variation' => '']);
		}

		$text = ($variation > 0) ? '+'.$variation."\u{00A0}%" : '-'.abs($variation)."\u{00A0}%";

		return ' '.\main\DesignUi::getVariation($text, 'neutral', ['data-composition-variation' => '']);

	}

	/**
	 * `util-progress` coupe ce qui dépasse de sa piste : le repère du prix est donc posé à côté
	 * d'elle, sur la même boîte, et non à l'intérieur.
	 */
	protected function getBar(array $gauge): string {

		$h = '<div class="composition-gauge">';
			$h .= '<div class="util-progress util-progress-strong">';
				$h .= '<div class="util-progress-part bg-secondary" data-composition-gauge-inside style="width: '.$gauge['inside'].'%"></div>';
				$h .= '<div class="util-progress-part composition-gauge-over" style="width: '.$gauge['over'].'%"></div>';
			$h .= '</div>';
			$h .= '<span class="composition-gauge-price" style="left: '.$gauge['mark'].'%">';
				$h .= '<span>'.\util\TextUi::money($gauge['price']).'</span>';
			$h .= '</span>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Où l'on revient après avoir créé ou supprimé une composition, suivi de quoi poser un paramètre : un panier sur sa
	 * page Paniers, d'où il se compose, un autre produit composé sur sa fiche (glaçon du 2026-12-05).
	 */
	public static function urlOf(Sale $eSale, \product\Product $eProduct): string {

		$eSale->expects(['structure']);

		if($eProduct->isBasket()) {
			return BasketUi::url($eSale['structure'], $eProduct).'&';
		}

		return \product\ProductUi::url($eProduct).'?';

	}

	public static function getSlateLink(Sale $eSale): string {

		$h = '<a href="/vente/'.$eSale['id'].'/ardoise" class="dropdown-item">';
			$h .= s("Télécharger l'ardoise");
		$h .= '</a>';

		return $h;

	}

	/**
	 * Le choix des paniers de l'ardoise. Seule la composition d'où part la roue est cochée : les
	 * autres paniers du jour s'ajoutent d'un geste (décision du 2026-09-17).
	 *
	 * Le lien de téléchargement porte l'adresse de la sélection initiale, et
	 * `SellingCompositionSlate.update()` la réécrit à chaque case.
	 */
	public function getSlatePanel(Sale $eSale, \Collection $cSale): \Panel {

		$eSale->expects(['deliveredAt']);

		$form = new \util\FormUi();

		$h = '<div class="util-table util-table-bordered composition-slate">';

			$h .= '<div class="util-table-head">';
				$h .= \main\DesignUi::getCheckbox('div', '<label>'.$form->inputCheckbox(NULL, '1', [
					'onclick' => 'CheckboxField.all(this.firstParent(\'#panel-composition-slate\'), this.checked, \'[name="sales[]"]\', SellingCompositionSlate.update)'
				]).'</label>');
				$h .= '<div>'.s("Panier").'</div>';
				$h .= '<div>'.s("Composition").'</div>';
			$h .= '</div>';

			foreach($cSale as $eSaleComposition) {

				$h .= '<div class="util-table-row">';
					$h .= \main\DesignUi::getCheckbox('div', '<label>'.$form->inputCheckbox('sales[]', $eSaleComposition['id'], ['checked' => ($eSaleComposition->is($eSale))]).'</label>');
					$h .= '<div>';
						$h .= encode($eSaleComposition['compositionOf']['name']);
						$h .= BasketUi::getAdditional($eSaleComposition['compositionOf']);
					$h .= '</div>';
					$h .= '<div>';
						if($eSaleComposition['slatePeriodEnd'] === NULL) {
							$h .= s("du {value}", \util\DateUi::numeric($eSaleComposition['deliveredAt']));
						} else {
							$h .= s("du {from} au {to}", ['from' => \util\DateUi::numeric($eSaleComposition['deliveredAt']), 'to' => \util\DateUi::numeric($eSaleComposition['slatePeriodEnd'])]);
						}
					$h .= '</div>';
				$h .= '</div>';

			}

		$h .= '</div>';

		// La case de tête se déduit des lignes cochées, par le même calcul à l'ouverture et à chaque geste.
		// Il est posé sur le lien : le panneau peint son corps avant son pied, et le calcul lit les deux
		$footer = '<a href="/vente/'.$eSale['id'].'/ardoise:pdf?sales[]='.$eSale['id'].'" onrender="SellingCompositionSlate.update()" data-ajax-download data-waiter="'.s("Création en cours").'" data-waiter-timeout="8" class="btn btn-primary btn-lg">';
			$footer .= \Asset::icon('download').' '.s("Télécharger l'ardoise");
		$footer .= '</a>';

		return new \Panel(
			id: 'panel-composition-slate',
			title: s("Télécharger l'ardoise"),
			subTitle: s("Livraison du {value}", \util\DateUi::numeric($eSale['deliveredAt'])),
			body: $h,
			footer: $footer
		);

	}

	/**
	 * Les gestes de la carte de valeur, en disques légendés comme ceux de la fiche client (`CustomerUi::getActions()`) :
	 * la modification, le total à récolter de la prochaine livraison (`$harvest`, sa date), l'ardoise, puis la
	 * suppression, seule action de plus, en disque direct (retours du 2026-12-05).
	 */
	public function getActions(Sale $eSale, ?string $harvest = NULL): string {

		$h = '';

		if(
			$eSale->acceptUpdateComposition() and
			$eSale->assertUpdate()
		) {
			$h .= \main\DesignUi::getDiscLink(s("Modifier la composition"), 'pencil', ['href' => '/selling/sale:update?id='.$eSale['id']]);
		}

		if($harvest !== NULL) {
			$h .= \main\DesignUi::getDiscLink(s("Total à récolter"), 'boxes', ['href' => '/selling/item:summary?structure='.$eSale['structure']['id'].'&date='.$harvest.'&composition='.\structure\Member::INGREDIENT]);
		}

		if($eSale->acceptSlate()) {
			$h .= \main\DesignUi::getDiscLink(s("Télécharger l'ardoise"), 'file-pdf', ['href' => '/vente/'.$eSale['id'].'/ardoise']);
		}

		if(
			$eSale->acceptDelete() and
			$eSale->assertDelete()
		) {
			// Un disque direct, seul geste qu'un menu aurait porté (retour du 2026-12-05)
			$h .= \main\DesignUi::getDiscLink(s("Supprimer la composition"), 'trash', ['data-ajax' => '/selling/sale:doDelete', 'post-id' => $eSale['id'], 'data-confirm' => s("Confirmer la suppression de la composition ? Les éventuelles ventes qui utilisent cette composition ne seront pas modifiées.")]);
		}

		return ($h === '') ? '' : '<div class="util-record-actions util-discs">'.$h.'</div>';

	}

	public function getSlateFilename(Sale $eSale): string {

		$eSale->expects(['deliveredAt']);

		return s("ardoise-{value}", $eSale['deliveredAt']).'.pdf';

	}

	/**
	 * L'ardoise du jour : une page A4 à l'italienne, les paniers en colonnes, les produits en lignes.
	 *
	 * Le format de page se pose ici, dans le document, comme pour le justificatif : Puppeteer suit la
	 * taille de page demandée par la feuille (`preferCSSPageSize`), et une règle `@page` ne peut pas
	 * se borner à un écran, alors que `composition.css` est aussi chargée dans le panneau.
	 */
	public function getSlate(\structure\Structure $eStructure, Sale $eSale, \Collection $cSale, array $lines): string {

		$eSale->expects(['deliveredAt']);

		$h = \main\PdfUi::getPage(landscape: TRUE);

		$h .= \main\PdfUi::getHeader();
		$h .= \main\PdfUi::getStructure(
			$eStructure,
			s("Composition des paniers"),
			s("Livraison du {value}", \util\DateUi::numeric($eSale['deliveredAt']))
		);

		$h .= '<table class="table-unstyled tr-even pdf-composition">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th></th>';
					foreach($cSale as $eSaleComposition) {
						$h .= '<th class="text-end">';
							$h .= encode($eSaleComposition['compositionOf']['name']);
							// Le jour où deux paniers du même nom partent, l'ardoise les départage par leur complément (retour du 2026-12-06)
							$h .= BasketUi::getAdditional($eSaleComposition['compositionOf']);
						$h .= '</th>';
					}
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				foreach($lines as $line) {

					$h .= '<tr class="util-print-break-inside-avoid">';

						$h .= '<td>';
							$h .= '<div class="pdf-composition-name">';
								if($line['plant']->notEmpty()) {
									$h .= \plant\PlantUi::getVignette($line['plant'], '0.9cm');
								} else {
									$h .= '<span class="pdf-composition-blank"></span>';
								}
								$h .= encode($line['name']);
							$h .= '</div>';
						$h .= '</td>';

						foreach($cSale as $eSaleComposition) {

							$h .= '<td class="text-end pdf-composition-quantity">';
								if(array_key_exists($eSaleComposition['id'], $line['quantities'])) {
									$h .= \product\UnitUi::getValue($line['quantities'][$eSaleComposition['id']], $line['unit']);
								} else {
									$h .= '-';
								}
							$h .= '</td>';

						}

					$h .= '</tr>';

				}

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

}
?>
