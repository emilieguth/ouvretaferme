<?php
namespace selling;

class InvoiceUi {

	/** Les chiffres d'exemple de l'ardoise des factures, montrés quand le mois écoulé n'a aucune vente à facturer. */
	const SLATE_EXAMPLE = [
		'sales' => 24,
		'customers' => 9,
		'amount' => 1380.0,
	];

	public function __construct() {

		\Asset::css('selling', 'sale.css');
		\Asset::css('selling', 'invoice.css');

		\Asset::js('selling', 'sale.js');
		\Asset::js('selling', 'invoice.js');

	}

	public static function link(Invoice $eInvoice, bool $newTab = FALSE): string {
		return '<a href="'.self::url($eInvoice).'" class="btn btn-sm btn-outline-number" '.($newTab ? 'target="_blank"' : '').'>'.self::getNumber($eInvoice).'</a>';
	}

	public static function url(Invoice $e): string {

		return '/facture/'.$e['id'];

	}

	public static function downloadUrl(Invoice $eInvoice): string {

		return '/facture/'.$eInvoice['id'].'/telecharger';

	}

	public static function customerDownloadUrl(Invoice $eInvoice): string {

		return '/factures/'.$eInvoice['id'].'/telecharger';

	}

	/** Le .zip des PDF d'une sélection de factures, daté du jour du téléchargement : ses factures ont chacune leur date */
	public function getZipFilename(): string {

		return 'factures-'.str_replace('-', '', \Clock::date()).'.zip';

	}

	public static function getNumber(Invoice $e): string {

		$e->expects(['number']);

		return encode($e['number'] ?? 'PROFORMA');

	}

	public static function getName(Invoice $e): string {

		$e->expects(['number', 'profile', 'priceIncludingVat']);

		$number = self::getNumber($e);

		return match($e['profile']) {
			Invoice::FINAL => ($e['priceIncludingVat'] > 0) ? s("Facture {value}", $number) : s("Facture d'avoir {value}", $number),
			Invoice::DEPOSIT => ($e['priceIncludingVat'] > 0) ? s("Facture d'acompte {value}", $number) : s("Facture d'avoir d'acompte {value}", $number),
		};

	}
	
	public function getSuccessActions(Invoice $eInvoice): string {

		if($eInvoice->acceptDownload() === FALSE) {
			return '';
		}
			
		$h = '<div class="mt-1">';
			$h .= '<a href="'.\selling\InvoiceUi::url($eInvoice).'" data-ajax-navigation="never" class="btn btn-transparent">'.s("Télécharger").'</a>';
		$h .= '</div>';

		return $h;
			
	}

	public function getHeader(Invoice $eInvoice, string $origin): string {

		$back = match($origin) {
			'invoicing' => \structure\StructureUi::urlInvoicingSell($eInvoice['structure']),
			default => \structure\StructureUi::urlSellingInvoices($eInvoice['structure']),
		};

		// Pas de roue : chaque geste de la facture est posé là où il sert, dans ses disques ou dans une rangée de sa fiche.
		// Pas de marque d'état à côté du titre : la fiche le dit dans sa rangée Statut (`getRecordStatus()`).
		return \main\DesignUi::getPageHeader(
			InvoiceUi::getName($eInvoice),
			back: $back
		);

	}

	/**
	 * La page d'une facture : sa fiche et ses ventes, ses gestes et ce qui s'est passé à côté. Sous 992 px,
	 * les deux colonnes se fondent en une seule, où chaque bloc prend son rang par `order` : la fiche, ce qui
	 * alerte sur son règlement, ses gestes, le commentaire, les ventes, ce que la facture électronique ajoute
	 * (notes et statuts qui n'ont pas abouti) et l'historique. Le suivi de la plateforme se déplie dans la rangée « Facture
	 * électronique » de la fiche, et ses articles ne sont pas repris, les ventes les disant déjà.
	 */
	public function view(Invoice $eInvoice, \Collection $cHistory): string {

		$eInvoicing = $eInvoice['invoicing'];

		$content = $this->getRecord($eInvoice);

		if($eInvoice['cSale']->notEmpty()) {
			$content .= '<div style="order: var(--util-layout-aside-rank-content)">'.($eInvoice->isDeposit() ? $this->getDepositItems($eInvoice) : $this->getSalesItems($eInvoice['cSale'])).'</div>';
		}

		if($eInvoicing->notEmpty()) {

			// Les opérations bancaires que la facture électronique a rapprochées, posées par la page de la facture électronique
			$content .= new \invoicing\InvoicingUi()->getReconciliation($eInvoicing);

			// Pas la liste des événements : la rangée « Facture électronique » de la fiche en déplie les étapes
			$content .= '<div style="order: var(--util-layout-aside-rank-next)">';
				$content .= new \invoicing\InvoicingUi()->getNotes($eInvoicing);
				$content .= new \invoicing\EventUi()->getAbandonedWarning($eInvoicing);
			$content .= '</div>';

		}

		$alerts = \payment\OnlineRefundUi::getCardsByInvoice($eInvoice);

		if($eInvoicing->notEmpty()) {
			$alerts .= new \invoicing\InvoicingUi()->getAccountingWarning($eInvoicing);
		}

		$side = ($alerts !== '') ? '<div style="order: var(--util-layout-aside-rank-alert)">'.$alerts.'</div>' : '';
		$side .= $this->getActions($eInvoice);

		$links = \payment\LinkUi::getList($eInvoice);

		if($links !== '') {
			$side .= '<div style="order: var(--util-layout-aside-rank-actions)">'.$links.'</div>';
		}

		if($eInvoice['comment']) {
			$side .= '<div class="util-note text-center mt-3 mb-3" style="order: var(--util-layout-aside-rank-note)">';
				$side .= '<span class="util-note-pin">'.\Asset::icon('pin-angle-fill').'</span>';
				$side .= '<h4>'.s("Commentaire interne").'</h4>';
				$side .= \util\TextUi::multiline($eInvoice['comment']);
			$side .= '</div>';
		}

		if($eInvoicing->notEmpty() and $eInvoicing['comment']) {
			$side .= '<div class="util-note text-center mt-3 mb-3" style="order: var(--util-layout-aside-rank-note)">';
				$side .= '<span class="util-note-pin">'.\Asset::icon('pin-angle-fill').'</span>';
				$side .= '<h4>'.s("Commentaire de la facture électronique").'</h4>';
				$side .= \util\TextUi::multiline($eInvoicing['comment']);
			$side .= '</div>';
		}

		if($cHistory->notEmpty()) {
			$side .= '<div class="util-block bg-secondary-tint" style="order: var(--util-layout-aside-rank-history)">';
				$side .= '<h3>'.s("Historique").'</h3>';
				$side .= new \selling\HistoryUi()->getRows($cHistory, $eInvoice);
			$side .= '</div>';
		}

		return \main\DesignUi::getLayoutAside($content, $side, 'md');

	}

	/**
	 * La fiche d'une facture : ce qu'elle demande, son client, ses dates, son règlement et ses envois. Un brouillon
	 * s'ouvre sur sa rangée Proforma, qui le valide. La rangée du montant dit « Payée » ou « À régler »
	 * quand la facture attend un règlement ou l'a reçu, et « Montant » sinon, pour un brouillon, une facture annulée,
	 * qui ne sera pas payée ou un avoir.
	 *
	 * Le panneau de la facture électronique (`$forInvoicing`) reprend la fiche sans ses envois, puisqu'il est l'envoi
	 * sur la plateforme, lui ajoute le numéro, que la page dit dans son titre, et ne fait que lire le règlement :
	 * l'enregistrer rechargerait la page sous le panneau et le fermerait avant l'envoi.
	 */
	public function getRecord(Invoice $eInvoice, bool $forInvoicing = FALSE): string {

		// Le déjà réglé et le net à payer du PDF et du Factur-X (`\invoicing\UblBuilderLib::getPaymentAmounts()`, posé par
		// la page), lus ici sur l'état de paiement du moment quand le PDF garde celui de sa génération. Une facture payée
		// le dit par son montant, et une finale que ses avoirs couvrent par son règlement : ni l'une ni l'autre n'affiche
		// de net à payer. Le déjà réglé reste là où la facture a des acomptes, qu'il liste.
		[$prepaid, $payable] = $eInvoice['paymentAmounts'];

		$withPayable = (
			$prepaid !== NULL and
			$prepaid !== 0.0 and
			$payable !== 0.0 and
			$this->isCovered($eInvoice) === FALSE
		);

		$withPrepaid = ($withPayable or $eInvoice['cInvoiceDeposit']->notEmpty());

		$h = '<ul class="util-record-list">';

			// La fiche ouvre sur ce qui dit où en est la facture : la rangée d'un brouillon, ou son montant. Le numéro du
			// panneau de la facture électronique vient après. Le premier nœud ne grossit que si le montant porte le lead,
			// qu'une facture en retard ou réglée en partie laisse au retard et au net à payer.
			if($forInvoicing === FALSE) {
				$h .= $this->getRecordDraft($eInvoice);
				$h .= $this->getRecordStatus($eInvoice);
			}

			$h .= $this->getRecordAmount($eInvoice, $withPayable);

			if($forInvoicing) {
				$h .= \main\DesignUi::getRecordItem(s("Numéro"), encode($eInvoice['number']));
			}

			if($withPrepaid) {

				$deposits = '';

				foreach($eInvoice['cInvoiceDeposit'] as $eInvoiceDeposit) {

					$ePayment = $eInvoiceDeposit['cPayment']->first();

					$deposits .= '<div class="util-annotation">';
						$deposits .= '<a href="'.InvoiceUi::url($eInvoiceDeposit).'">'.encode($eInvoiceDeposit['number']).'</a> ';
						$deposits .= s("{method} de {amount} payé le {date}", ['method' => encode($ePayment['methodName']), 'amount' => \util\TextUi::money($ePayment['amountIncludingVat']), 'date' => \util\DateUi::numeric($ePayment['paidAt'])]);
					$deposits .= '</div>';

				}

				$h .= \main\DesignUi::getRecordItem(s("Déjà réglé"), \util\TextUi::money($prepaid).$deposits);

			}

			if($withPayable) {
				$h .= \main\DesignUi::getRecordItem(s("Net à payer"), '<span class="util-record-lead">'.\util\TextUi::money($payable).'</span>');
			}

			$h .= \main\DesignUi::getRecordItem(s("Client"), CustomerUi::link($eInvoice['customer']));

			if(
				$forInvoicing === FALSE and
				$eInvoice->isCreditNote()
			) {
				$h .= \main\DesignUi::getRecordItem(s("Facture corrigée"), $eInvoice['cInvoiceCorrected']->empty() ?
					s("Aucune") :
					$this->getCorrectedLinks($eInvoice['cInvoiceCorrected']));
			}

			$h .= \main\DesignUi::getRecordItem(s("Date de facture"), \util\DateUi::numeric($eInvoice['date'], \util\DateUi::DATE));
			$h .= \main\DesignUi::getRecordItem(s("Échéance"), $this->getRecordDue($eInvoice));
			$h .= \main\DesignUi::getRecordItem(s("Règlement"), $forInvoicing ?
				$this->getRecordPaymentRead($eInvoice) :
				$this->getRecordPayment($eInvoice));

			if($forInvoicing === FALSE) {

				// Le choix du trop-perçu (`\payment\OverpaidLib::fill()`), la facture électronique ne le porte pas
				$overpaid = \payment\OverpaidUi::getSummary($eInvoice);

				if($overpaid !== '') {
					$h .= \main\DesignUi::getRecordItem(s("Trop-perçu"), $overpaid);
				}

				// Après la plateforme agréée, la rangée ne revient qu'une fois l'e-mail parti : c'est la plateforme qui a transmis
				if(
					$eInvoice['status'] === Invoice::GENERATED and
					($eInvoice['invoicing']->empty() or $eInvoice->isEmailed())
				) {
					// La même forme que l'état de la rangée « Facture électronique » (`\invoicing\InvoicingUi::getPlatformStatus()`)
					$h .= \main\DesignUi::getRecordItem(s("Envoi"), $eInvoice->isEmailed() ?
						'<span class="badge badge-info badge-dot">'.s("Envoyée").'</span> <span class="util-annotation">'.s("Par e-mail le {value}", \util\DateUi::numeric($eInvoice['emailedAt'], \util\DateUi::DATE)).'</span>' :
						self::getNotSentBadge());
				}

				$h .= $this->getInvoicing($eInvoice);

			}

		$h .= '</ul>';

		// Dans le panneau, les branches se posent à même son corps, sans carte, au-dessus du formulaire
		return \main\DesignUi::getRecord($h, layout: $forInvoicing ? 'plain' : 'branches', fit: 'wide', class: $forInvoicing ? 'mb-2' : '');

	}

	/**
	 * Les ventes de la facture et leurs articles. Une vente seule se nomme dans le titre ; plusieurs se replient
	 * chacune sous sa tête, toutes dépliées à l'ouverture, avec ses en-têtes de colonnes, qu'une vente repliée
	 * n'a pas. Le taux de TVA a sa colonne quand une vente de la facture est soumise à la TVA, les colis la leur
	 * quand un de ses articles en a, et l'image du produit la sienne quand un produit de la facture en a une : les
	 * ventes d'une facture partagent un seul tableau, donc les mêmes colonnes.
	 *
	 * Au téléphone, chaque article se lit en carte, ses valeurs à parts égales sous une seule tête posée au-dessus de
	 * la première carte (util-table-stack-equal-head), comme les espèces du prévisionnel : une même valeur se retrouve
	 * à la même place d'un article à l'autre.
	 */
	protected function getSalesItems(\Collection $cSale): string {

		\Asset::css('selling', 'item.css');

		$withVat = $cSale->contains(fn(Sale $eSale) => $eSale['hasVat']);
		$withPackaging = $cSale->contains(fn(Sale $eSale) => $eSale['cItem']->contains(fn(Item $eItem) => $eItem['packaging'] !== NULL));
		$withVignette = $cSale->contains(fn(Sale $eSale) => $eSale['cItem']->contains(fn(Item $eItem) => $this->hasSalesItemVignette($eItem)));

		$header = function(Sale $eSale, string $class) use($withVat, $withPackaging, $withVignette): string {

			$h = '<tr'.($class === '' ? '' : ' class="'.$class.'"').'>';
				if($withVignette) {
					$h .= '<th></th>';
				}
				$h .= '<th>'.s("Article").'</th>';
				if($withPackaging) {
					$h .= '<th>'.s("Colis").'</th>';
				}
				$h .= '<th class="text-end">'.s("Quantité").'</th>';
				$h .= '<th class="text-end">'.s("Prix unitaire").' <span class="util-annotation">'.$eSale->getTaxes().'</span></th>';
				if($withVat) {
					$h .= '<th class="text-end">'.s("TVA").'</th>';
				}
				$h .= '<th class="text-end">'.s("Montant").' <span class="util-annotation">'.$eSale->getTaxes().'</span></th>';
			$h .= '</tr>';

			return $h;

		};

		// La tête des cartes du téléphone, une cellule par valeur nommée de la carte, dans le même ordre
		$headCards = function(Sale $eSale) use($withVat): string {

			$h = '<tr class="util-table-stack-head util-table-stack-card-only">';
				$h .= '<th>'.s("Quantité").'</th>';
				$h .= '<th>'.s("Prix unitaire").' <span class="util-annotation">'.$eSale->getTaxes().'</span></th>';
				if($withVat) {
					$h .= '<th>'.s("TVA").'</th>';
				}
				$h .= '<th>'.s("Montant").' <span class="util-annotation">'.$eSale->getTaxes().'</span></th>';
			$h .= '</tr>';

			return $h;

		};

		$class = 'util-table-stack util-table-stack-equal util-table-stack-equal-head util-list-cards util-list-cards-plain td-vertical-align-middle';

		if($cSale->count() === 1) {

			$eSale = $cSale->first();

			$h = '<h3>'.s("Vente {number} du {date}", ['number' => SaleUi::link($eSale), 'date' => \util\DateUi::numeric($eSale['deliveredAt'], \util\DateUi::DATE)]).'</h3>';
			$h .= '<table class="tr-bordered '.$class.'">';
				$h .= '<thead class="thead-sticky">'.$headCards($eSale).$header($eSale, '').'</thead>';
				$h .= '<tbody>'.$this->getSalesItemsRows($eSale, '', $withVat, $withPackaging, $withVignette).'</tbody>';
			$h .= '</table>';

			return $h;

		}

		$h = '<h3>'.s("Ventes").' '.\main\DesignUi::getCounter($cSale->count()).'</h3>';
		$h .= '<table class="tr-even '.$class.'">';

			// Une facture ne réunit que des ventes de même régime de taxes (`sales.taxes`, `Invoice::properties()`) : la tête des cartes le lit sur la première
			$h .= '<thead class="thead-sticky">'.$headCards($cSale->first()).'</thead>';

			foreach($cSale as $eSale) {

				$h .= '<tbody class="tbody-group tbody-group-head tbody-group-fold tbody-group-open">';
					$h .= '<tr class="tr-title">';
						$h .= '<td colspan="'.(4 + (int)$withVat + (int)$withPackaging + (int)$withVignette).'">';
							$h .= '<div class="flex-justify-space-between flex-align-center">';
								$h .= '<div>';
									$h .= SaleUi::link($eSale).' ';
									$h .= '<a class="tbody-group-toggle" onclick="this.closest(\'tbody\').classList.toggle(\'tbody-group-open\')">';
										$h .= \util\DateUi::numeric($eSale['deliveredAt'], \util\DateUi::DATE).' ';
										$h .= '<span class="util-annotation">'.p("{value} article", "{value} articles", $eSale['cItem']->count()).'</span>';
										$h .= \main\DesignUi::getFoldChevron();
									$h .= '</a>';
								$h .= '</div>';
								// Le montant de la vente suit son régime de taxes, comme ses articles et la tête de colonne
								$h .= '<div class="text-end"><b>'.\util\TextUi::money($eSale->getPriceByTaxes()).'</b>'.(($eSale->getTaxes() === '') ? '' : ' <span class="util-annotation">'.$eSale->getTaxes().'</span>').'</div>';
							$h .= '</div>';
						$h .= '</td>';
					$h .= '</tr>';
				$h .= '</tbody>';

				// Au téléphone, la tête des cartes, en haut du tableau, remplace les en-têtes de chaque vente
				$h .= '<tbody class="tbody-group-sub">';
					$h .= $header($eSale, 'tr-sub hide-sm-down');
					$h .= $this->getSalesItemsRows($eSale, 'tr-sub', $withVat, $withPackaging, $withVignette);
				$h .= '</tbody>';

			}

		$h .= '</table>';

		return $h;

	}

	/**
	 * Une facture d'acompte et son avoir ne facturent pas les articles de la vente dont ils sont l'acompte : ils
	 * portent un montant par taux de TVA (`vatByRate`, dans le régime de taxes de la facture), désigné comme sur leur
	 * PDF (`PdfUi::getInvoiceFromDeposit()`). La vente garde son titre et son lien, et le tableau la forme de celui des
	 * articles (`getSalesItems()`), tête des cartes du téléphone comprise.
	 */
	protected function getDepositItems(Invoice $eInvoice): string {

		$eSale = $eInvoice['cSale']->first();

		if($eInvoice['cInvoiceCorrected']->notEmpty()) {
			$eInvoiceCorrected = $eInvoice['cInvoiceCorrected']->first();
			$designation = s("Avoir de la facture d'acompte {number} du {date}", ['number' => encode($eInvoiceCorrected['number']), 'date' => \util\DateUi::numeric($eInvoiceCorrected['date'])]);
		} else {
			$designation = s("Acompte");
		}

		$amount = s("Montant").' <span class="util-annotation">'.$eInvoice->getTaxes().'</span>';

		$h = '<h3>'.s("Vente {number} du {date}", ['number' => SaleUi::link($eSale), 'date' => \util\DateUi::numeric($eSale['deliveredAt'], \util\DateUi::DATE)]).'</h3>';
		$h .= '<table class="util-table-stack util-table-stack-equal util-table-stack-equal-head util-list-cards util-list-cards-plain td-vertical-align-middle">';
			$h .= '<thead class="thead-sticky">';
				$h .= '<tr class="util-table-stack-head util-table-stack-card-only">';
					if($eInvoice['hasVat']) {
						$h .= '<th>'.s("TVA").'</th>';
					}
					$h .= '<th>'.$amount.'</th>';
				$h .= '</tr>';
				$h .= '<tr>';
					$h .= '<th>'.s("Désignation").'</th>';
					if($eInvoice['hasVat']) {
						$h .= '<th class="text-end">'.s("TVA").'</th>';
					}
					$h .= '<th class="text-end">'.$amount.'</th>';
				$h .= '</tr>';
			$h .= '</thead>';
			$h .= '<tbody>';
				foreach($eInvoice['vatByRate'] as ['vatRate' => $vatRate, 'amount' => $value]) {
					$h .= '<tr>';
						$h .= '<td class="util-list-subject">'.$designation.'</td>';
						if($eInvoice['hasVat']) {
							$h .= '<td class="text-end" data-label="'.s("TVA").'">'.\util\TextUi::pc($vatRate, 1).'</td>';
						}
						$h .= '<td class="text-end" data-label="'.s("Montant").'"><b>'.\util\TextUi::money($value).'</b></td>';
					$h .= '</tr>';
				}
			$h .= '</tbody>';
		$h .= '</table>';

		return $h;

	}

	/**
	 * Les articles d'une vente. La quantité d'un article en colis est celle de tous ses colis, dans l'unité de son prix
	 * unitaire. Quantité et montant sont en gras, le nom garde le corps et la graisse du texte. Au téléphone, l'image du
	 * produit et le nom tiennent la première rangée de la carte, chaque valeur la seconde, dans sa part : le libellé de
	 * chaque cellule (data-label) n'y sert qu'à la ranger, la tête des cartes le portant. L'image a la taille de la place
	 * que la carte lui réserve (--util-table-stack-lead), pour qu'un nom sans image s'aligne sur ceux qui en ont une.
	 */
	protected function getSalesItemsRows(Sale $eSale, string $class, bool $withVat, bool $withPackaging, bool $withVignette): string {

		$h = '';

		foreach($eSale['cItem'] as $eItem) {

			$classes = array_filter([$withVignette ? 'util-table-stack-lead' : '', $class]);

			$h .= '<tr'.($classes === [] ? '' : ' class="'.implode(' ', $classes).'"').'>';
				if($withVignette) {
					// Vide sans image : le nom reste aligné sur ceux des articles qui en ont une
					$h .= '<td class="td-min-content">';
						if($this->hasSalesItemVignette($eItem)) {
							$h .= \product\ProductUi::getVignette($eItem['product'], '2.5rem');
						}
					$h .= '</td>';
				}
				$h .= '<td class="util-list-subject">'.encode($eItem['name']).'</td>';
				$packaging = $eItem['packaging'] ?
					'<b>'.\product\UnitUi::getValue($eItem['number'], NULL).'</b><span class="item-item-packaging-size"> x '.\product\UnitUi::getValue($eItem['packaging'], $eItem['unit'], TRUE).'</span>' :
					'';
				if($withPackaging) {
					$h .= '<td class="item-item-packaging util-table-stack-table-only">'.$packaging.'</td>';
				}
				$h .= '<td class="text-end" data-label="'.s("Quantité").'">';
					$h .= '<b>'.\product\UnitUi::getValue($eItem['number'] * ($eItem['packaging'] ?? 1), $eItem['unit'], TRUE).'</b>';
					// Au téléphone, les colis passent sous la quantité : une part à eux seuls serait vide sur la plupart des cartes
					if($packaging !== '') {
						$h .= '<div class="util-table-stack-card-only">'.$packaging.'</div>';
					}
				$h .= '</td>';
				$h .= '<td class="text-end" data-label="'.s("Prix unitaire").'">'.\util\TextUi::money($eItem['unitPrice']).'<span class="util-annotation">'.\product\UnitUi::getBy($eItem['unit'], short: TRUE).'</span></td>';
				if($withVat) {
					$h .= '<td class="text-end" data-label="'.s("TVA").'">'.($eSale['hasVat'] ? \util\TextUi::pc($eItem['vatRate'], 1) : '').'</td>';
				}
				$h .= '<td class="text-end" data-label="'.s("Montant").'"><b>'.\util\TextUi::money($eItem['price']).'</b></td>';
			$h .= '</tr>';

		}

		return $h;

	}

	/**
	 * Un produit sans image n'en montre pas : la boîte par défaut de `\product\ProductUi::getVignette()` ne dirait rien de l'article.
	 */
	protected function hasSalesItemVignette(Item $eItem): bool {
		return (
			$eItem['product']->notEmpty() and
			$eItem['product']['vignette'] !== NULL
		);
	}

	/**
	 * L'état d'une facture que son titre ne dit pas : en cours de création, confirmée ou annulée. Le titre dit déjà
	 * un brouillon (PROFORMA), que sa rangée Proforma suit, et une facture créée (son numéro).
	 */
	protected function getRecordStatus(Invoice $eInvoice): string {

		$value = match($eInvoice['status']) {
			Invoice::DRAFT, Invoice::GENERATED => NULL,
			Invoice::CONFIRMED => $this->isGenerating($eInvoice) ?
				'<span class="badge '.self::getStatusTint(Invoice::CONFIRMED).' badge-dot">'.s("Création en cours").'</span>' :
				self::getStatusBadge($eInvoice),
			Invoice::CANCELED => self::getStatusBadge($eInvoice),
		};

		if($value === NULL) {
			return '';
		}

		return \main\DesignUi::getRecordItem(s("Statut"), $value);

	}

	/**
	 * La première rangée de la fiche, le montant TTC en grand, le HT et la TVA en précision. Quand la facture a déjà
	 * reçu une part de son montant, ce qui reste à payer se lit dans la rangée « Net à payer » (`$withPayable`), qui
	 * prend le montant en grand.
	 * Tant que la facture attend son règlement, en tout ou partie, la rangée est surlignée de la teinte des
	 * rangées à faire ; une fois l'échéance passée, le retard le dit à l'encre d'alerte de la liste (`getLateTone()`),
	 * sans changer ce fond.
	 */
	protected function getRecordAmount(Invoice $eInvoice, bool $withPayable): string {

		// Une facture d'avoir est remboursée au client, et son montant se lit sans signe sous ce libellé. L'avoir d'une
		// facture d'acompte (`creditNoteOf`) l'annule, qu'il rende l'argent à la résiliation ou non quand le règlement est
		// annulé (`\pass\PassLib::cancelPayment()`) : il garde son montant signé, sous « Montant »
		$isDepositCreditNote = $eInvoice['creditNoteOf']->notEmpty();
		$isPaid = in_array($eInvoice['paymentStatus'], [Invoice::PAID, Invoice::OVERPAID], TRUE);

		$isRefunded = (
			$isDepositCreditNote === FALSE and
			$isPaid and
			$eInvoice['priceIncludingVat'] < 0.0
		);

		if($isRefunded) {
			$label = s("Remboursée");
		} else if($isDepositCreditNote === FALSE and $isPaid) {
			$label = s("Payée");
		} else if(
			$withPayable === FALSE and
			$eInvoice['status'] === Invoice::GENERATED and
			$eInvoice['paymentStatus'] !== Invoice::NEVER_PAID and
			$eInvoice['priceIncludingVat'] > 0 and
			$this->isCovered($eInvoice) === FALSE
		) {
			$label = s("À régler");
		} else {
			$label = s("Montant");
		}

		// Seule une facture qui attend encore son règlement est surlignée et peut être en retard
		$isAwaiting = $this->isAwaitingPaymentShown($eInvoice);
		$lateDays = $this->getLateDaysShown($eInvoice);

		$amount = \util\TextUi::money($isRefunded ? abs($eInvoice['priceIncludingVat']) : $eInvoice['priceIncludingVat']);

		// Sur un rang en retard, le chiffre du retard est la valeur qu'on vient lire et porte le seul gras
		$value = ($withPayable or $lateDays !== NULL) ? $amount : '<span class="util-record-lead">'.$amount.'</span>';

		if($lateDays !== NULL) {
			$value .= ' <b class="util-text-state util-deck-accent-'.$this->getLateTone([$eInvoice]).'">'.p("{value} jour de retard", "{value} jours de retard", $lateDays).'</b>';
		}

		$value .= '<div class="util-annotation">';
			$value .= $eInvoice['hasVat'] ?
				s("{amount} HT, TVA {vat}", ['amount' => \util\TextUi::money($isRefunded ? abs($eInvoice['priceExcludingVat']) : $eInvoice['priceExcludingVat']), 'vat' => \util\TextUi::money($isRefunded ? abs($eInvoice['vat']) : $eInvoice['vat'])]) :
				s("TVA non applicable");
		$value .= '</div>';

		return \main\DesignUi::getRecordItem($label, $value, class: $isAwaiting ? 'util-record-item-todo' : '');

	}

	/**
	 * L'échéance, et les relances d'une facture qui attend encore son règlement.
	 */
	protected function getRecordDue(Invoice $eInvoice): string {

		if($eInvoice['dueDate'] === NULL) {
			return s("Aucune");
		}

		$h = \util\DateUi::numeric($eInvoice['dueDate'], \util\DateUi::DATE);

		if(
			$eInvoice['remindedAt'] !== NULL and
			in_array($eInvoice['paymentStatus'], [NULL, Invoice::NOT_PAID], TRUE)
		) {

			$h .= '<div class="util-annotation">';
				$h .= ($eInvoice['secondRemindedAt'] === NULL) ?
					s("Relancée le {value}", \util\DateUi::numeric($eInvoice['remindedAt'])) :
					s("Relancée le {first} et le {second}", ['first' => \util\DateUi::numeric($eInvoice['remindedAt']), 'second' => \util\DateUi::numeric($eInvoice['secondRemindedAt'])]);
			$h .= '</div>';

		}

		return $h;

	}

	/**
	 * La finale d'un abonnement que ses avoirs soldent (`InvoiceLib::fillPaymentStatusShown()`, `Sale::SETTLED`). Elle
	 * garde en base l'état de ses règlements, Payé partiellement ou Non payé, et n'attend pourtant plus rien : ni retard,
	 * ni relance, ni encaissement.
	 */
	protected function isSettled(Invoice $eInvoice): bool {
		return (($eInvoice['paymentStatusShown'] ?? NULL) === Sale::SETTLED);
	}

	/**
	 * La finale d'un abonnement que ses avoirs couvrent, soldée (`isSettled()`) ou à trop-perçu
	 * (`InvoiceLib::fillPaymentStatusShown()`) : rien n'y reste à encaisser, quel que soit l'état de ses règlements en base.
	 * Une autre facture à trop-perçu le dit par son propre état, et ne passe pas par là.
	 */
	protected function isCovered(Invoice $eInvoice): bool {
		return in_array($eInvoice['paymentStatusShown'] ?? NULL, [Sale::SETTLED, Sale::OVERPAID], TRUE);
	}

	/** Sous l'état d'une finale soldée, ce qui est réglé et ce que ses avoirs déduisent ; rien pour une autre facture. */
	protected function getSettledDetail(Invoice $eInvoice): string {
		return $this->isSettled($eInvoice) ? '<div class="util-annotation">'.\payment\PaymentTransactionUi::getSettledDetail($eInvoice['settledShown']).'</div>' : '';
	}

	/** `Invoice::isAwaitingPayment()`, sauf pour une finale couverte (`isCovered()`). */
	protected function isAwaitingPaymentShown(Invoice $eInvoice): bool {
		return ($this->isCovered($eInvoice) === FALSE and $eInvoice->isAwaitingPayment());
	}

	/** `Invoice::getLateDays()`, sauf pour une finale couverte (`isCovered()`). */
	protected function getLateDaysShown(Invoice $eInvoice): ?int {
		return $this->isCovered($eInvoice) ? NULL : $eInvoice->getLateDays();
	}

	/** `Invoice::getPendingReminder()`, sauf pour une finale couverte (`isCovered()`). */
	protected function getPendingReminderShown(Invoice $eInvoice): ?string {
		return $this->isCovered($eInvoice) ? NULL : $eInvoice->getPendingReminder();
	}

	/**
	 * Le règlement de la fiche quand il ne se change pas : ses moyens de paiement et leur état, ou « Aucun ». Sous
	 * Soldée, ce qui est réglé et ce que les avoirs déduisent suit (`getSettledDetail()`).
	 */
	protected function getRecordPaymentRead(Invoice $eInvoice): string {

		$method = \payment\PaymentTransactionUi::getPaymentMethodName($eInvoice);
		$badge = \payment\PaymentTransactionUi::getPaymentStatusBadge($eInvoice, withOverpaid: TRUE, paymentStatus: $eInvoice['paymentStatusShown'] ?? NULL);

		if($method === '' and $badge === '') {
			return '<span class="util-empty">'.s("Aucun").'</span>';
		}

		return $method.' '.$badge.$this->getSettledDetail($eInvoice);

	}

	/**
	 * Le règlement : la zone qui ouvre son changement, celle de la facture électronique une fois envoyée, et
	 * en précision les liens de paiement, que la colonne de côté détaille.
	 */
	protected function getRecordPayment(Invoice $eInvoice): string {

		$ePaymentElement = $eInvoice['invoicing']->notEmpty() ? $eInvoice['invoicing'] : $eInvoice;

		// La facture électronique d'une finale soldée dit l'état et le détail de sa facture (`isSettled()`)
		$h = ($ePaymentElement instanceof \invoicing\Invoicing) ?
			\payment\PaymentTransactionUi::getPaymentBox($ePaymentElement, optimize: TRUE, primary: ($eInvoice['priceIncludingVat'] > 0), paymentStatus: $this->isSettled($eInvoice) ? Sale::SETTLED : NULL).$this->getSettledDetail($eInvoice) :
			$this->getPayment($eInvoice, 'invoice');

		if(
			$ePaymentElement['cPayment']->empty() and
			$ePaymentElement['paymentStatus'] !== Invoice::NEVER_PAID and
			($ePaymentElement instanceof \invoicing\Invoicing or ($eInvoice['paymentStatusShown'] ?? NULL) === NULL) and
			($ePaymentElement->canUpdatePayment() and $ePaymentElement->acceptUpdatePayment()) === FALSE
		) {
			$h .= '<span class="util-empty">'.s("Aucun").'</span>';
		}

		if($eInvoice['cLink']->notEmpty()) {

			$h .= '<div class="util-annotation">';
				$h .= ($eInvoice['cLink']->count() === 1) ?
					s("Lien de paiement du {value}", \util\DateUi::numeric($eInvoice['cLink']->first()['createdAt'], \util\DateUi::DATE)) :
					p("{value} lien de paiement", "{value} liens de paiement", $eInvoice['cLink']->count());
			$h .= '</div>';

		}

		return $h;

	}

	/**
	 * Les gestes de la facture, à même la colonne de côté, en disques légendés : la relance qu'elle attend, l'envoi
	 * par e-mail, la modification, le PDF et l'UBL, l'encaissement par un lien de paiement ou au TPE, les gestes d'un
	 * envoi refusé, l'avoir et le commentaire, puis l'annulation ou la suppression d'un brouillon, en dernier. Le
	 * règlement se change depuis sa rangée de la fiche, la facturation électronique depuis la sienne, et un brouillon
	 * se valide depuis sa rangée Proforma.
	 *
	 * Pendant qu'un envoi attend au TPE, aucun de ces gestes ne change le règlement ni n'annule la facture : la carte
	 * paierait ce que le règlement était au moment de l'envoi. La fiche se recharge quand l'envoi se termine.
	 */
	public function getActions(Invoice $eInvoice): string {

		$reminder = $eInvoice->canWrite() ? $this->getPendingReminderShown($eInvoice) : NULL;

		$isUpdatable = $this->isUpdatable($eInvoice);

		// Une finale couverte par ses avoirs n'a plus rien à encaisser : ni relance, ni lien de paiement, ni TPE
		$isCovered = $this->isCovered($eInvoice);

		$actions = '';

		if($reminder !== NULL) {

			[$route, , $confirm] = $this->getReminder($reminder);

			$actions .= \main\DesignUi::getDiscLink(s("Relancer"), 'bell', ['data-ajax' => '/selling/invoice:'.$route, 'post-ids' => $eInvoice['id'], 'data-confirm' => $confirm]);

		}

		if($eInvoice->acceptSendEmail()) {
			$actions .= \main\DesignUi::getDiscLink(s("Envoyer par e-mail"), 'envelope', ['data-ajax' => '/selling/invoice:doSendEmailCollection', 'post-ids' => $eInvoice['id'], 'data-confirm' => $this->getSendEmailConfirm($eInvoice)]);
		}

		if(
			$isUpdatable and
			$eInvoice->acceptRegenerate()
		) {
			$actions .= \main\DesignUi::getDiscLink(s("Modifier la facture"), 'pencil', ['href' => '/selling/invoice:regenerate?id='.$eInvoice['id']]);
		}

		if($eInvoice->acceptDownload()) {
			$actions .= \main\DesignUi::getDiscLink(s("Télécharger le PDF"), 'file-pdf', ['href' => InvoiceUi::downloadUrl($eInvoice), 'data-ajax-download' => '', 'data-waiter' => '']);
		} else if($eInvoice['status'] === Invoice::DRAFT) {
			$actions .= \main\DesignUi::getDiscLink(s("Télécharger un proforma"), 'file-pdf', ['href' => InvoiceUi::downloadUrl($eInvoice), 'data-ajax-download' => '', 'data-waiter' => '']);
		}

		$isUblDownloadable = ($isUpdatable and $eInvoice->acceptDownloadInvoicing());

		if($isUpdatable) {

			if($isUblDownloadable) {
				$actions .= \main\DesignUi::getDiscLink(s("Télécharger l'UBL"), 'filetype-xml', ['href' => '/selling/invoice:downloadInvoicing?id='.$eInvoice['id'], 'data-ajax-download' => '', 'data-waiter' => '']);
			}

			if(
				$isCovered === FALSE and
				$eInvoice->acceptDisplayPaymentLink() and
				$eInvoice['isReaderSent'] === FALSE
			) {
				$actions .= \main\DesignUi::getDiscLink(s("Créer un lien de paiement"), 'credit-card', ['href' => '/payment/link:create?invoice='.$eInvoice['id']]);
			}

			if(
				$isCovered === FALSE and
				$eInvoice->acceptTerminalCheckout()
			) {
				$actions .= \payment\TerminalUi::getSendDisc($eInvoice, 'invoice');
			}

		}

		// Une facture portée par une facture électronique en reprend l'UBL que la plateforme a reçu, quand le disque de la
		// vente, qui le sert aussi (`downloadInvoicing`), n'est pas rendu, et le commentaire, distinct du commentaire interne.
		if($eInvoice['invoicing']->notEmpty()) {

			$document = new \invoicing\InvoicingUi()->getGestures($eInvoice['structure'], $eInvoice['invoicing'])['document'];

			if($isUblDownloadable === FALSE and isset($document['ubl'])) {
				$actions .= \main\DesignUi::getDiscLink($document['ubl']['label'], $document['ubl']['icon'], $document['ubl']['attributes']);
			}

			if(isset($document['comment'])) {
				$actions .= \main\DesignUi::getDiscLink(($eInvoice['invoicing']['comment'] === NULL) ? s("Commenter la facture électronique") : s("Modifier le commentaire de la facture électronique"), $document['comment']['icon'], $document['comment']['attributes']);
			}

		}

		foreach($this->getRefusedGestures($eInvoice) as $gesture) {
			$actions .= \main\DesignUi::getDiscLink($gesture['label'], $gesture['icon'], $gesture['attributes']);
		}

		$actions .= $this->getCreditNoteAction($eInvoice);

		if($isUpdatable) {

			$actions .= \main\DesignUi::getDiscLink($eInvoice['comment'] === NULL ? s("Ajouter un commentaire") : s("Modifier le commentaire"), 'chat-left-text', ['href' => '/selling/invoice:updateComment?id='.$eInvoice['id']]);

			if(
				$eInvoice->acceptStatusCanceled() and
				$eInvoice['isReaderSent'] === FALSE
			) {
				$actions .= \main\DesignUi::getDiscLink(s("Annuler la facture"), 'x-lg', ['data-ajax' => '/selling/invoice:doUpdateCanceledCollection', 'post-ids' => $eInvoice['id'], 'data-confirm' => $this->getCanceledConfirm($eInvoice)]);
			}

		}

		if($this->acceptDeleteDraft($eInvoice)) {
			$actions .= \main\DesignUi::getDiscLink(s("Supprimer le proforma"), 'trash', ['data-ajax' => '/selling/invoice:doDelete', 'post-id' => $eInvoice['id'], 'data-confirm' => $this->getDeleteConfirm()]);
		}

		if($actions === '') {
			return '';
		}

		return '<div class="util-record-actions util-discs">'.$actions.'</div>';

	}

	/**
	 * Une facture validée dont le PDF n'est pas encore généré (`CONFIRMED`) n'offre aucun geste qui la modifie : la génération fige son
	 * document, ses adresses électroniques et son PDF (`InvoiceLib::generate()`), et un geste passé entre-temps
	 * porterait sur ce qu'elle va remplacer.
	 */
	protected function isUpdatable(Invoice $eInvoice): bool {

		return (
			$eInvoice->canUpdate() and
			$eInvoice['status'] !== Invoice::CONFIRMED
		);

	}

	/**
	 * L'annulation défait aussi le rapprochement bancaire d'un règlement de la facture.
	 */
	protected function getCanceledConfirm(Invoice $eInvoice): string {

		$isReconciliated = $eInvoice['cPayment']->find(fn($e) => $e['cashflow']->notEmpty())->notEmpty();

		return $isReconciliated ?
			s("Le rapprochement bancaire sera supprimé. L'annulation de la facture est définitive. Voulez-vous continuer ?") :
			s("L'annulation d'une facture est définitive. Voulez-vous continuer ?");

	}

	/**
	 * « Créer un avoir » mène à la page d'avoir d'une vente : celle de la vente quand la facture n'en a qu'une, et sinon
	 * un menu de ses ventes. Une vente fermée à l'avoir par ce qui tient à elle seule y reste, désactivée avec sa raison
	 * (`creditNoteRefusal`, `SaleLib::fillItemsForInvoice()`), et un avoir rangé dans la facture n'y figure pas. Sans
	 * aucune vente ouverte à l'avoir, le geste n'est pas proposé.
	 */
	protected function getCreditNoteAction(Invoice $eInvoice): string {

		$cSale = $eInvoice['cSale']->find(fn(Sale $eSale) => in_array($eSale['creditNoteRefusal'], ['refused', 'creditNote'], TRUE) === FALSE);

		if($cSale->contains(fn(Sale $eSale) => $eSale['creditNoteRefusal'] === NULL) === FALSE) {
			return '';
		}

		if($cSale->count() === 1) {
			return \main\DesignUi::getDiscLink(s("Créer un avoir"), 'file-earmark-minus', ['href' => '/selling/sale:creditNote?id='.$cSale->first()['id']]);
		}

		$h = \main\DesignUi::getDiscLink(s("Créer un avoir"), 'file-earmark-minus', ['data-dropdown' => 'bottom-start']);

		$h .= '<div class="dropdown-list">';
			$h .= '<div class="dropdown-title">'.s("Créer un avoir de la vente").'</div>';

			foreach($cSale as $eSale) {

				$label = '<div class="util-item-label">'.s("Vente {number} du {date}", ['number' => encode($eSale['document']), 'date' => \util\DateUi::numeric($eSale['deliveredAt'], \util\DateUi::DATE)]).'</div>';

				if($eSale['creditNoteRefusal'] === NULL) {

					$amount = \util\TextUi::money($eSale->getPriceByTaxes()).(($eSale->getTaxes() === '') ? '' : ' '.$eSale->getTaxes());

					$h .= '<a href="/selling/sale:creditNote?id='.$eSale['id'].'" class="dropdown-item">'.$label.'<div class="util-item-more">'.$amount.'</div></a>';

				} else {

					$reason = match($eSale['creditNoteRefusal']) {
						'covered' => s("Ses avoirs couvrent déjà tout son montant."),
						'empty' => s("Cette vente n'a aucun montant à couvrir."),
						'market' => s("Cette vente de caisse a déjà son avoir."),
					};

					$h .= '<a class="dropdown-item disabled">'.$label.'<div class="util-item-more">'.$reason.'</div></a>';

				}

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * L'envoi par e-mail ne rend plus une facture annulable : elle ne l'est déjà plus quand la plateforme agréée l'a fermée.
	 */
	protected function getSendEmailConfirm(Invoice $eInvoice): string {

		return $eInvoice['closed'] ?
			s("Envoyer la facture au client par e-mail ?") :
			s("Confirmer l'envoi de la facture au client par e-mail ? Une facture envoyée par e-mail n'est plus annulable.");

	}

	/**
	 * Ce que la facturation électronique attend d'une facture qui n'y est pas encore partie : `due` pour une
	 * facture finale sans échéance, `credit-note` pour un avoir lié à aucune facture, `addresses` quand une
	 * adresse électronique manque, `send` quand elle peut partir sur la plateforme agréée, `connect` quand la
	 * structure n'y a pas de compte, `NULL` quand elle ne s'y envoie pas.
	 */
	protected function getInvoicingCase(Invoice $eInvoice): ?string {

		if(
			$eInvoice['invoicing']->notEmpty() or
			$eInvoice->canWrite() === FALSE
		) {
			return NULL;
		}

		if($eInvoice->isInvoicingWithoutDueDate()) {
			return 'due';
		}

		if($eInvoice->acceptInvoicing() === FALSE) {
			return NULL;
		}

		if($eInvoice->isCreditNote() and $eInvoice->hasCorrectedInvoice() === FALSE) {
			return 'credit-note';
		} else if($eInvoice->acceptDownloadInvoicing() === FALSE) {
			return 'addresses';
		} else if($eInvoice['structure']->conf(\structure\Feature::class)['hasPdp']) {
			return 'send';
		} else {
			return 'connect';
		}

	}

	/**
	 * La rangée « Facture électronique » de la fiche : où en est l'envoi sur la plateforme agréée, la rangée entière
	 * dépliant sur place les étapes de son suivi, fermées à l'ouverture ; ou ce qu'il attend, en rangée à faire avec
	 * son geste dessous (`getInvoicingAction()`).
	 */
	public function getInvoicing(Invoice $eInvoice): string {

		$eInvoicing = $eInvoice['invoicing'];

		if($eInvoicing->notEmpty()) {

			$help = $eInvoicing->isRefusedOrRejected() ? \learning\HelpUi::getLinkOpening(\learning\HelpUi::url('fe-refus'), blank: TRUE).s("voir l'aide").'</a>' : '';

			$value = \invoicing\InvoicingUi::getPlatformStatus($eInvoicing, $help);

			// Le geste de la rangée est son chevron, qui la couvre : un autre geste, « Compléter », se pose dans la valeur, au-dessus de la couverture
			$action = $this->getInvoicingSentAction($eInvoice);

			if($action !== '') {
				$value .= '<div class="mt-1">'.$action.'</div>';
			}

			return new \invoicing\InvoicingUi()->getStatusItem($eInvoicing, $value);

		}

		$case = $this->getInvoicingCase($eInvoice);

		if($case === NULL) {
			return '';
		}

		$value = match($case) {
			'due' => s("Date d'échéance manquante"),
			'credit-note' => s("Non transmissible").'<div class="util-annotation">'.s("Un avoir doit être lié à la facture qu'il corrige pour être envoyé sur une plateforme agréée, et celui-ci n'est lié à aucune facture. Pour qu'un avoir soit transmissible, créez-le depuis la vente d'origine avec « Créer un avoir », et facturez cette vente avant de générer l'avoir.").'</div>',
			'addresses' => $this->getInvoicingMissing($eInvoice),
			'send' => self::getNotSentBadge().'<div class="util-annotation">'.s("Par {value}", \invoicing\PlatformUi::name()).'</div>',
			'connect' => s("Aucun compte de plateforme agréée"),
		};

		// Ce qui manque à l'envoi prend le bleu d'un règlement attendu, et son geste passe sous le texte
		$class = ($case === 'credit-note') ? '' : 'util-record-item-todo util-record-item-action-below';

		return \main\DesignUi::getRecordItem(s("Facture électronique"), $value, $this->getInvoicingAction($eInvoice, $case), $class);

	}

	/**
	 * Le geste qu'attend une facture partie sur la plateforme agréée : compléter une facture que le client a suspendue.
	 * Le règlement reçu se déclare en choisissant le règlement depuis sa rangée, qui l'envoie à la plateforme
	 * (`invoicing\PaymentObserverLib::paymentReplaced()`), et les autres gestes du cycle de vie ne valent que pour une
	 * facture reçue.
	 */
	protected function getInvoicingSentAction(Invoice $eInvoice): string {

		if(
			$this->isUpdatable($eInvoice) === FALSE or
			$eInvoice['invoicing']->acceptComplete() === FALSE
		) {
			return '';
		}

		return '<a href="'.\structure\StructureUi::urlConnected('/invoicing/invoicing:changeStatus', $eInvoice['structure']).'&id='.$eInvoice['invoicing']['id'].'&status='.urlencode(\invoicing\InvoicingSetting::STATUS_COMPLETED).'" class="btn btn-sm btn-outline-primary">'.s("Compléter").'</a>';

	}

	/**
	 * Les adresses de facturation électronique qui manquent pour envoyer la facture.
	 */
	protected function getInvoicingMissing(Invoice $eInvoice): string {

		return match($this->getInvoicingMissingCase($eInvoice)) {
			'both' => s("Adresses du client et de votre structure manquantes"),
			'customer' => s("Adresse de facturation électronique manquante"),
			'structure' => s("Adresse de votre structure manquante"),
			'other' => s("À configurer"),
		};

	}

	/**
	 * Le geste qui ajoute ce que `getInvoicingMissing()` dit manquer.
	 */
	protected function getInvoicingMissingAction(Invoice $eInvoice): string {

		return match($this->getInvoicingMissingCase($eInvoice)) {
			'both' => s("Ajouter les adresses"),
			'customer' => s("Ajouter l'adresse du client"),
			'structure' => s("Ajouter votre adresse"),
			'other' => s("Configurer maintenant"),
		};

	}

	protected function getInvoicingMissingCase(Invoice $eInvoice): string {

		$hasClientAddress = (
			$eInvoice['customerElectronicAddress'] !== NULL or
			$eInvoice['customer']['electronicAddress'] !== NULL or
			$eInvoice->getCustomerElectronicAddressFromThirdParty() !== NULL
		);
		$hasStructureAddress = (
			$eInvoice['structureElectronicAddress'] !== NULL or
			$eInvoice['structure']->conf(Configuration::class)['defaultElectronicAddress'] !== NULL or
			($eInvoice['structure']->conf(\structure\Feature::class)['hasPdp'] and $eInvoice['hasPdpDefaultAddress'])
		);

		if($hasClientAddress === FALSE and $hasStructureAddress === FALSE) {
			return 'both';
		} else if($hasClientAddress === FALSE) {
			return 'customer';
		} else if($hasStructureAddress === FALSE) {
			return 'structure';
		} else {
			return 'other';
		}

	}

	/**
	 * Le geste de la rangée « Facture électronique » de la fiche, quand l'envoi attend quelque chose, en contour : le plein
	 * de la fiche reste au choix du règlement (`getRecordPayment()`), tant que la facture l'attend ; une facture
	 * réglée n'a plus de bouton plein. Une facture fermée par son envoi au client ne se modifie plus : son échéance ne
	 * s'ajoute pas.
	 */
	protected function getInvoicingAction(Invoice $eInvoice, string $case): string {

		return match($case) {
			'credit-note' => '',
			'due' => $eInvoice->acceptRegenerate() ?
				'<a href="/selling/invoice:regenerate?id='.$eInvoice['id'].'" class="btn btn-sm btn-outline-primary">'.s("Ajouter l'échéance").'</a>' :
				'',
			'addresses' => '<a href="/selling/invoice:configureElectronicAddresses?id='.$eInvoice['id'].'" class="btn btn-sm btn-outline-primary">'.$this->getInvoicingMissingAction($eInvoice).'</a>',
			// L'envoi passe par le panneau des adresses, où elles se corrigent avant de partir
			'send' => '<a href="'.$this->getSendInvoicingUrl($eInvoice).'" class="btn btn-sm btn-outline-primary">'.s("Envoyer sur la plateforme agréée").'</a>',
			'connect' => '<a href="'.\structure\StructureUi::urlSettingsInvoicing($eInvoice['structure']).'" class="btn btn-sm btn-outline-primary">'.s("Connecter mon compte {value}", \invoicing\PlatformUi::name()).'</a>',
		};

	}

	public function getSendEmailButton(Invoice $eInvoice, string $text, string $class = ''): string {

		$label = \Asset::icon('at');
		$label .= match($text) {
			'long' => '  '.s("Envoyer par e-mail"),
			'short' => '  '.s("E-mail"),
			'icon' => '',
		};

		$h = '';

		if($eInvoice->isEmailed()) {

			// En liste, l'envoi fait garde la forme du bouton qui l'a fait, sans geste : la colonne se lit d'un bouton à l'autre.
			$h .= match($text) {
				'long' => '<span class="badge badge-success">'.s("Envoyée par e-mail").'</span>',
				'short', 'icon' => '<span class="btn '.$class.' btn-outline-muted btn-readonly"><span class="btn-status-fill bg-success">'.\Asset::icon('check').'</span>'.$label.'</span>',
			};

		} else if($eInvoice->acceptSendEmail()) {

			$h .= ' <a data-ajax="/selling/invoice:doSendEmailCollection" post-ids="'.$eInvoice['id'].'" class="btn '.$class.' btn-outline-muted" '.attr('data-confirm', $this->getSendEmailConfirm($eInvoice)).'>';
				$h .= '<span class="btn-status">'.\Asset::icon('plus').'</span>';
				$h .= $label;
			$h .= '</a>';

		}

		return $h;

	}

	/**
	 * La pastille d'une facture partie sur la plateforme, posée sur le coin de sa marque : l'attente ne demande rien,
	 * l'erreur se reprend sur la facture électronique.
	 */
	protected function getSendInvoicingStatus(Invoice $eInvoice): string {

		$eInvoicing = $eInvoice['invoicing?']($eInvoice);

		if($eInvoicing->isError()) {
			return '<span class="btn-status-fill bg-danger">'.\Asset::icon('exclamation-triangle-fill').'</span>';
		} else if($eInvoicing['status'] === \invoicing\Invoicing::WAITING) {
			return '<span class="btn-status-fill bg-muted">'.\Asset::icon('hourglass').'</span>';
		} else {
			return '<span class="btn-status-fill bg-success">'.\Asset::icon('check').'</span>';
		}

	}

	/**
	 * Les gestes d'une facture dont l'envoi a été refusé ou rejeté : l'annuler, puis la recréer une fois
	 * ses ventes corrigées s'il le faut.
	 *
	 * @return list<array{label: string, icon: string, attributes: array<string, mixed>}>
	 */
	protected function getRefusedGestures(Invoice $eInvoice): array {

		$gestures = [];

		if($eInvoice->assertCancelRefused()) {
			$gestures[] = [
				'label' => s("Annuler la facture"),
				'icon' => 'x-lg',
				'attributes' => [
					'data-ajax' => '/selling/invoice:doCancelRefused',
					'post-id' => $eInvoice['id'],
					'data-confirm' => s("La facture {value} sera annulée et vous pourrez la recréer après avoir corrigé ce qui pose problème. Voulez-vous continuer ?", $eInvoice['number']),
				],
			];
		}

		if($eInvoice->assertRecreateRefused()) {
			$gestures[] = [
				'label' => s("Recréer la facture"),
				'icon' => 'arrow-repeat',
				'attributes' => ['href' => '/selling/invoice:createCollection?customer='.$eInvoice['customer']['id'].'&invoice='.$eInvoice['id']],
			];
		}

		return $gestures;

	}

	/**
	 * `$iconOnly` ne garde que le logo, pour la liste où le bouton se réduit à son pictogramme et à sa pastille.
	 */
	public function getSendInvoicingButton(Invoice $eInvoice, string $class = '', bool $iconOnly = FALSE): string {

		// Le logo prend la taille d'une icône, pour que le bouton ait la hauteur du bouton e-mail.
		$label = \Asset::image('main', 'facturation-electronique-logo.png', ['class' => 'asset-icon']);

		if($iconOnly === FALSE) {
			$label .= '  '.s("Plateforme");
		}

		$h = '';
		$href = $this->getSendInvoicingHref($eInvoice);

		if($eInvoice->isInvoicingSent()) {

			$h = '<a href="'.$href.'" class="btn btn-outline-muted '.$class.'">';
				$h .= $this->getSendInvoicingStatus($eInvoice);
				$h .= $label;
			$h .= '</a>';

		} else if($eInvoice->canWrite()) {

			if($eInvoice['structure']->conf(\structure\Feature::class)['hasPdp'] === FALSE) {

				$h = '<a href="'.$href.'" class="btn '.$class.' btn-outline-muted">';
					$h .= '<span class="btn-status">';
						$h .= \Asset::icon('gear-fill');
					$h .= '</span>';
					$h .= $label;
				$h .= '</a>';

			} else if($eInvoice->acceptSendInvoicing()) {

				$h .= '<a href="'.$href.'" class="btn '.$class.' btn-outline-muted">';
					$h .= '<span class="btn-status">'.\Asset::icon('plus').'</span>';
					$h .= $label;
				$h .= '</a>';

			} else if($eInvoice->acceptDownloadInvoicing() === FALSE) {

				$h .= '<a href="'.$href.'" post-id="'.$eInvoice['id'].'" class="btn '.$class.' btn-outline-muted">';
					$h .= '<span class="btn-status">'.\Asset::icon('gear-fill').'</span>';
					$h .= $label;
				$h .= '</a>';

			}

		}

		return $h;

	}

	/**
	 * Le panneau qui prépare l'envoi sur la plateforme agréée, ou d'abord celui du numéro de TVA de la structure quand
	 * il manque, pour qu'il s'ouvre par-dessus l'écran au lieu d'y être redirigé par `configureElectronicAddresses`.
	 */
	protected function getSendInvoicingUrl(Invoice $eInvoice): string {

		if($eInvoice['structure']->conf()->isVatNumberMissing()) {
			return '/structure/configuration:updateVatNumber?id='.$eInvoice['structure']['id'];
		}

		return '/selling/invoice:configureElectronicAddresses?id='.$eInvoice['id'].'&for=send';

	}

	/**
	 * Où mène le geste Plateforme d'une facture, celui de la ligne comme celui du plateau de sa carte : son envoi une
	 * fois parti, sinon ce qui le prépare. NULL quand il n'y a rien à faire.
	 */
	protected function getSendInvoicingHref(Invoice $eInvoice): ?string {

		if($eInvoice->isInvoicingSent()) {
			return \invoicing\InvoicingUi::url($eInvoice['invoicing?']($eInvoice));
		}

		if($eInvoice->canWrite() === FALSE) {
			return NULL;
		}

		if($eInvoice['structure']->conf(\structure\Feature::class)['hasPdp'] === FALSE) {
			return \structure\StructureUi::urlInvoicingOnboarding($eInvoice['structure']);
		}

		if($eInvoice->acceptSendInvoicing()) {
			// Le même panneau que la fiche : les adresses se relisent avant un envoi irrévocable
			return $this->getSendInvoicingUrl($eInvoice);
		}

		if($eInvoice->acceptDownloadInvoicing() === FALSE) {
			return '/selling/invoice:configureElectronicAddresses?id='.$eInvoice['id'];
		}

		return NULL;

	}

	/**
	 * La rangée d'un brouillon, en tête de sa fiche : ce qui en fait une facture. Sa suppression est parmi les gestes de la
	 * fiche (`getActions()`). Une facture validée n'en a pas.
	 */
	protected function getRecordDraft(Invoice $eInvoice): string {

		if($eInvoice->acceptStatusConfirmed() === FALSE) {
			return '';
		}

		if($eInvoice->canWrite() === FALSE) {
			return '';
		}

		// Le geste est la valeur de la rangée, calé sur les montants qui suivent ; plein, puisqu'il est la seule suite d'un brouillon
		return \main\DesignUi::getRecordItem(s("Proforma"), $this->getConfirmButton($eInvoice, 'btn-primary'), class: 'util-record-item-todo');

	}

	/**
	 * Valider et Supprimer un brouillon sur sa ligne de liste, en contour comme tout geste répété sur chaque ligne, la
	 * suppression en vue avec sa confirmation plutôt qu'en rouge.
	 */
	protected function getDraftButtons(Invoice $eInvoice): string {

		if($eInvoice->canWrite() === FALSE) {
			return '';
		}

		$h = $this->getConfirmButton($eInvoice, 'btn-outline-primary');

		if($this->acceptDeleteDraft($eInvoice)) {
			$h .= ' <a data-ajax="/selling/invoice:doDelete" post-id="'.$eInvoice['id'].'" class="btn btn-only-icon btn-sm btn-outline-primary" data-confirm="'.$this->getDeleteConfirm().'">'.\Asset::icon('trash').'</a>';
		}

		return $h;

	}

	protected function getConfirmButton(Invoice $eInvoice, string $class): string {
		return '<a data-ajax="/selling/invoice:doUpdateConfirmedCollection" post-ids="'.$eInvoice['id'].'" class="btn btn-sm '.$class.'" data-confirm="'.s("Valider définitivement la facture ? Cette opération n'est pas annulable.").'">'.s("Valider la facture").'</a>';
	}

	protected function acceptDeleteDraft(Invoice $eInvoice): bool {

		return (
			$this->isUpdatable($eInvoice) and
			$eInvoice->acceptDelete() and
			$eInvoice->canDelete()
		);

	}

	protected function getDeleteConfirm(): string {
		return s("La suppression d'une facture est définitive. Voulez-vous continuer ?");
	}

	/**
	 * La carte qui propose de démarrer la facturation électronique, au-dessus des tuiles. Les ventes à
	 * facturer et les relances ont leurs tuiles (`getFigures()`).
	 */
	public function getActionCards(\structure\Structure $eStructure, bool $invoicingPromo): string {

		if($invoicingPromo === FALSE) {
			return '';
		}

		return '<div class="util-cards util-cards-fit mb-2">'.\invoicing\InvoicingUi::getPromoCard($eStructure).'</div>';

	}

	/**
	 * Le titre de la liste quand une ligne de la file de l'accueil y mène : la phrase de la ligne, pour
	 * qu'on retrouve ce qu'on a cliqué. `REMINDER_ANY` est l'adresse d'avant les deux files.
	 */
	public static function getReminderTitle(string $reminder): string {

		return match($reminder) {
			Invoice::REMINDER_FIRST => s("Factures pour une 1<sup>re</sup> relance"),
			Invoice::REMINDER_SECOND => s("Factures pour une 2<sup>e</sup> relance"),
			Invoice::REMINDER_ANY => s("Factures à relancer"),
			Invoice::REMINDER_NONE => s("Factures en retard, déjà relancées ou payées en partie")
		};

	}

	/**
	 * Le bouton « Facturer » et son menu, dans la tête de la feuille des factures et dans son affiche de départ.
	 * `$class` et `$placement` sont ceux du bouton : sa couleur et sa taille, et le côté où le menu s'ouvre.
	 */
	public static function getCreateMenu(\structure\Structure $eStructure, string $class, string $placement): string {

		$h = '<a class="btn '.$class.' dropdown-toggle" data-dropdown="'.$placement.'">'.\main\DesignUi::getActionLabel('plus-circle', s("Facturer")).'</a>';
		$h .= '<div class="dropdown-list">';
			$h .= '<div class="dropdown-title">'.s("Créer une facture").'</div>';
			$h .= '<a href="/selling/invoice:createCollection?structure='.$eStructure['id'].'" class="dropdown-item">'.s("Facturer un client").'</a>';
			$h .= '<a href="/selling/invoice:createMonthly?structure='.$eStructure['id'].'" class="dropdown-item">'.s("Facturation mensuelle des clients").'</a>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Les chiffres de la feuille en tuiles, chacune menant à la liste qu'elle compte : la tuile ouverte se
	 * reconnaît à ses filtres, tous présents dans la recherche, et ramène à la recherche sans eux. Une tuile à zéro
	 * n'est pas posée, sauf ouverte, pour qu'on puisse la quitter ; sans aucune tuile, rien ne s'écrit.
	 *
	 * En tête, À rapprocher compte les paiements qui attendent leur rapprochement et mène au rapprochement des
	 * factures, puis À facturer compte les ventes de `$transferMonth` à régler par virement et pas encore
	 * facturées, et mène à leur facturation. Ni l'une ni l'autre n'est un filtre de la liste.
	 *
	 * Chaque tuile de factures dit leur nombre, puis leur reste à régler sous la valeur, comme le mois sous les ventes
	 * à facturer.
	 *
	 * @param array{awaiting: int, due: float, first: int, firstDue: float, second: int, secondDue: float, from: string} $figures
	 */
	public function getFigures(\structure\Structure $eStructure, array $figures, int $transfer, string $transferMonth, int $nSuggestion, array $filters): string {

		$tiles = [
			[s("Attente de règlement"), $figures['awaiting'], $figures['due'], ['awaiting' => '1', 'from' => $figures['from']]],
			[s("1<sup>re</sup> relance"), $figures[Invoice::REMINDER_FIRST], $figures[Invoice::REMINDER_FIRST.'Due'], ['reminder' => Invoice::REMINDER_FIRST]],
			[s("2<sup>e</sup> relance"), $figures[Invoice::REMINDER_SECOND], $figures[Invoice::REMINDER_SECOND.'Due'], ['reminder' => Invoice::REMINDER_SECOND]],
		];

		$rendered = [];

		// Les deux tuiles qui attendent un geste prennent order et non todo, qui dit pourtant « ce qui reste à faire » :
		// dans l'univers Commercialisation, todo prend la teinte de l'univers et la tuile se perdrait parmi ses voisines.
		// warning est l'encre du retard sur cette page.
		if($nSuggestion > 0) {
			$rendered[] = \main\DesignUi::getFigure(
				p("{value} paiement", "{value} paiements", $nSuggestion),
				\Asset::icon('fire').' '.s("À rapprocher"), // l'icône du bouton de la tête de page que la tuile remplace, qui signale un geste en attente
				\preaccounting\ReconciliateUi::url('invoice', eStructure: $eStructure),
				'order',
				labelTop: TRUE
			);
		}

		if($transfer > 0) {
			$rendered[] = \main\DesignUi::getFigure(
				p("{value} vente", "{value} ventes", $transfer),
				s("À facturer"),
				'/selling/invoice:createMonthly?structure='.$eStructure['id'].'&month='.$transferMonth.'&type='.\payment\MethodLib::TRANSFER,
				'order',
				\util\DateUi::textual($transferMonth, \util\DateUi::MONTH_YEAR),
				labelTop: TRUE
			);
		}

		foreach($tiles as [$label, $number, $due, $tileFilters]) {

			$selected = (array_intersect_assoc($filters, $tileFilters) == $tileFilters);

			if($number === 0 and $selected === FALSE) {
				continue;
			}

			$url = self::getOmniboxUrl($eStructure, $selected ? array_diff_key($filters, $tileFilters) : $tileFilters);

			$rendered[] = \main\DesignUi::getFigure(
				p("{value} facture", "{value} factures", $number),
				$label,
				$url,
				$selected ? 'selected' : '',
				($number > 0) ? \util\TextUi::money($due, precision: 0) : '',
				labelTop: TRUE
			);

		}

		if($rendered === []) {
			return '';
		}

		return \main\DesignUi::getFigures($rendered, 'mb-2', layout: 'overflow').$this->getFiguresReminder($eStructure, $figures, $filters);

	}

	/**
	 * Sous la tuile d'une relance choisie, l'envoi de cette relance à toutes les factures qui l'attendent, celles des
	 * pages suivantes comprises : le serveur les retrouve par le filtre de la tuile (`InvoiceLib::getForReminder()`).
	 * Une recherche qui ajoute un critère à la tuile n'a pas cet envoi, qui partirait aussi vers les factures qu'elle
	 * écarte : la barre de sélection relance celles qu'elle montre.
	 * La question posée avant l'envoi est celle de la barre de sélection, ou celle d'une facture seule.
	 */
	protected function getFiguresReminder(\structure\Structure $eStructure, array $figures, array $filters): string {

		$reminder = $filters['reminder'] ?? NULL;

		if(
			count($filters) !== 1 or
			in_array($reminder, [Invoice::REMINDER_FIRST, Invoice::REMINDER_SECOND], TRUE) === FALSE or
			$figures[$reminder] === 0 or
			$eStructure->canManage() === FALSE
		) {
			return '';
		}

		$number = $figures[$reminder];

		[$route, $label, $confirm] = match($reminder) {
			Invoice::REMINDER_FIRST => [
				'doReminderFirstAll',
				p("Envoyer une 1<sup>re</sup> relance pour la facture", "Envoyer une 1<sup>re</sup> relance pour les {value} factures", $number),
				($number === 1) ?
					s("Envoyer une première relance par e-mail au client pour lui demander de régler cette facture ?") :
					s("Envoyer une première relance par e-mail aux clients pour leur demander de régler ces factures ?")
			],
			Invoice::REMINDER_SECOND => [
				'doReminderSecondAll',
				p("Envoyer une 2<sup>e</sup> relance pour la facture", "Envoyer une 2<sup>e</sup> relance pour les {value} factures", $number),
				($number === 1) ?
					s("Envoyer une deuxième relance par e-mail au client pour lui demander de régler cette facture ?") :
					s("Envoyer une deuxième relance par e-mail aux clients pour leur demander de régler ces factures ?")
			],
		};

		return '<div class="mb-2"><a data-ajax="/selling/invoice:'.$route.'" post-structure="'.$eStructure['id'].'" data-confirm="'.$confirm.'" class="btn btn-primary">'.\Asset::icon('bell').' <span>'.$label.'</span></a></div>'; // le libellé en un bloc, sans quoi le bouton écarte son exposant comme une pièce de plus

	}

	/**
	 * Les critères de la recherche, dans l'ordre de leurs jetons. Une liste et non tout `$_GET`, qui porte
	 * aussi les segments du chemin décodés par le routage. `page` en est absent : un filtre change le
	 * nombre de pages.
	 */
	public static function getOmniboxCriteria(): array {
		return ['toSend', 'awaiting', 'overdue', 'reminder', 'paymentStatus', 'status', 'name', 'customer', 'amount', 'amountMin', 'amountMax', 'date', 'from', 'to', 'invoice', 'ids'];
	}

	/**
	 * La requête lue comme la recherche l'applique, par la page comme par la source de suggestions : sans
	 * une seule lecture, le jeton affiché et le filtre appliqué divergent. Une valeur qui ne se lit pas
	 * est écartée, et ne s'affiche donc pas en jeton.
	 *
	 * Statique parce que la page l'appelle avant toute vue.
	 */
	public static function readOmniboxQuery(array $input): array {

		$input = array_filter($input, fn($value) => is_scalar($value));

		$filters = [];

		foreach(self::getOmniboxCriteria() as $criterion) {

			if(array_key_exists($criterion, $input) === FALSE) {
				continue;
			}

			$value = self::readOmniboxCriterion($criterion, (string)$input[$criterion]);

			if($value !== NULL) {
				$filters[$criterion] = $value;
			}

		}

		return $filters;

	}

	/**
	 * Les états de règlement que la recherche propose, et pour les factures d'avoir, que Payé, Non payé et Payé
	 * partiellement ne retiennent pas (`InvoiceLib::getByStructure()`), Remboursé, À rembourser et Déduit après Payé : les
	 * mots que la colonne Règlement leur donne. Soldée, juste après Payé, retient la finale d'abonnement que ses avoirs
	 * soldent, que Non payé et Payé partiellement ne retiennent plus.
	 */
	private static function getOmniboxPaymentStatuses(): array {

		$paymentStatuses = [];

		foreach(self::p('paymentStatus')->values as $value => $label) {

			$paymentStatuses[$value] = $label;

			if($value === Invoice::PAID) {
				$paymentStatuses[SaleLib::SEARCH_SETTLED] = \payment\PaymentTransactionUi::getPaymentStatusLabel(Sale::SETTLED, isRefund: FALSE);
				$paymentStatuses[SaleLib::SEARCH_REFUNDED] = \payment\PaymentTransactionUi::getPaymentStatusLabel(Invoice::PAID, isRefund: TRUE);
				$paymentStatuses[SaleLib::SEARCH_TO_REFUND] = \payment\PaymentTransactionUi::getPaymentStatusLabel(Invoice::NOT_PAID, isRefund: TRUE);
				$paymentStatuses[SaleLib::SEARCH_DEDUCTED] = \payment\PaymentTransactionUi::getPaymentStatusLabel(Sale::DEDUCTED, isRefund: TRUE);
			}

		}

		return $paymentStatuses;

	}

	private static function readOmniboxCriterion(string $criterion, string $value): string|float|null {

		$value = trim($value);

		return match($criterion) {
			// La présence suffit : les liens de l'accueil écrivent `?awaiting` sans valeur.
			'toSend', 'awaiting', 'overdue' => '1',
			// `?reminder` sans valeur, l'adresse d'avant les deux files, les réunit.
			'reminder' => in_array($value, Invoice::REMINDERS, TRUE) ? $value : Invoice::REMINDER_ANY,
			'status' => array_key_exists($value, self::getOmniboxStatuses()) ? $value : NULL,
			'paymentStatus' => in_array($value, [SaleLib::SEARCH_REFUNDED, SaleLib::SEARCH_TO_REFUND, SaleLib::SEARCH_DEDUCTED, SaleLib::SEARCH_SETTLED], TRUE) ? $value : Invoice::filter($value, 'paymentStatus'),
			'name', 'customer' => ($value === '') ? NULL : $value,
			'date' => self::readOmniboxDateCriterion($value),
			'amount', 'amountMin' => self::readOmniboxNumber($value),
			// Le montant se cherche sans son signe : aucune facture ne fait moins de 0 €.
			'amountMax' => ((self::readOmniboxNumber($value) ?? 0.0) > 0) ? self::readOmniboxNumber($value) : NULL,
			'from', 'to' => \Filter::check('date', $value) ? $value : NULL,
			'invoice' => ctype_digit($value) ? $value : NULL,
			'ids' => (preg_match('/^[0-9]+(,[0-9]+)*$/', $value) === 1) ? $value : NULL,
		};

	}

	/**
	 * La date de facturation se cherche par morceau (`getOmniboxDateLabel()`) : un jour ou un mois qui n'existe pas
	 * (`2026-13`, `2026-02-31`) ne se lit pas, quand un morceau plus libre garde la recherche par inclusion.
	 */
	private static function readOmniboxDateCriterion(string $value): ?string {

		if($value === '') {
			return NULL;
		}

		if(preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/', $value) === 1) {
			return \Filter::check('date', $value) ? $value : NULL;
		}

		if(preg_match('/^[0-9]{4}-[0-9]{2}$/', $value) === 1) {
			return \Filter::check('month', $value) ? $value : NULL;
		}

		return $value;

	}

	/** Un montant tapé à la française ou non, toujours positif : la recherche porte sur la somme, pas sur son signe. */
	private static function readOmniboxNumber(string $value): ?float {

		// Le cadriciel lit l'écriture française, séparateurs de milliers compris ; le symbole euro reste à retirer.
		$value = trim(str_replace('€', '', $value));
		\Filter::normalize('float', $value);

		// Un nombre que le flottant ne tient pas (`1e400`) n'est pas un montant.
		return (is_numeric($value) and is_finite((float)$value)) ? abs((float)$value) : NULL;

	}

	/**
	 * Les états que la recherche propose et lit. Pas « Confirmé » : une facture confirmée se montre « Création en cours »
	 * le temps que son PDF se génère, et un état de passage ne se cherche pas. Une adresse gardée qui le porte rend la
	 * liste entière, comme tout critère qui ne se lit pas.
	 */
	protected static function getOmniboxStatuses(): array {
		return array_diff_key(self::p('status')->values, [Invoice::CONFIRMED => TRUE]);
	}

	/** Le groupe de chaque critère, que le jeton porte et sous lequel la suggestion se range. */
	protected static function getOmniboxGroups(): array {

		return [
			'toSend' => s("Envoi"),
			'awaiting' => s("Règlement"),
			'overdue' => s("Règlement"),
			'paymentStatus' => s("Règlement"),
			'reminder' => s("Relance"),
			'status' => s("État"),
			'name' => s("Numéro"),
			'customer' => s("Client"),
			'amount' => s("Montant"),
			'amountMin' => s("Montant"),
			'amountMax' => s("Montant"),
			'date' => s("Date de facturation"),
			'from' => s("Date de facturation"),
			'to' => s("Date de facturation"),
			'invoice' => s("Factures"),
			'ids' => s("Factures"),
		];

	}

	/**
	 * Le libellé d'un jeton. `invoice` et `ids` ne se nomment pas par la facture qu'ils désignent : la lire
	 * hors de la liste déjà bornée à la structure ouvrirait le numéro d'une facture d'une autre structure.
	 */
	protected static function getOmniboxLabel(string $criterion, string|float $value, Customer $eCustomer): string {

		return match($criterion) {
			'toSend' => s("À envoyer"),
			'awaiting' => s("Attente de règlement"),
			'overdue' => s("En retard"),
			'reminder' => match($value) {
				Invoice::REMINDER_FIRST => s("Pour une première relance"),
				Invoice::REMINDER_SECOND => s("Pour une deuxième relance"),
				Invoice::REMINDER_ANY => s("À relancer"),
				Invoice::REMINDER_NONE => s("En retard, déjà relancées ou payées en partie"),
			},
			'paymentStatus' => self::getOmniboxPaymentStatuses()[$value],
			'status' => self::p('status')->values[$value],
			'name' => s("Numéro contenant {value}", $value),
			'customer' => $eCustomer->notEmpty() ? $eCustomer->getName() : s("Clients nommés {value}", $value),
			'amount' => s("Autour de {value}", \util\TextUi::money($value, precision: 0, dynamic: 2)),
			'amountMin' => s("Plus de {value}", \util\TextUi::money($value, precision: 0, dynamic: 2)),
			'amountMax' => s("Moins de {value}", \util\TextUi::money($value, precision: 0, dynamic: 2)),
			'date' => self::getOmniboxDateLabel($value),
			'from' => s("Facturées depuis le {value}", \util\DateUi::numeric($value)),
			'to' => s("Facturées jusqu'au {value}", \util\DateUi::numeric($value)),
			'invoice' => s("Une facture choisie"),
			'ids' => p("{value} facture choisie", "{value} factures choisies", substr_count($value, ',') + 1),
		};

	}

	/** La date de facturation se cherche par morceau (`LIKE`) : un jour, un mois ou une année entière. */
	protected static function getOmniboxDateLabel(string $value): string {

		if(preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/', $value) === 1) {
			return s("Facturées le {value}", \util\DateUi::numeric($value));
		} else if(preg_match('/^[0-9]{4}-[0-9]{2}$/', $value) === 1) {
			return s("Facturées en {value}", \util\DateUi::textual($value, \util\DateUi::MONTH_YEAR));
		} else if(preg_match('/^[0-9]{4}$/', $value) === 1) {
			return s("Facturées en {value}", $value);
		} else {
			return s("Date de facturation contenant {value}", $value);
		}

	}

	/** Ce qu'un texte tapé désigne comme date de facturation, à la forme que la colonne `date` porte. */
	protected static function readOmniboxDate(string $query): ?string {

		if(preg_match('/^([0-9]{1,2})\/([0-9]{1,2})\/([0-9]{4})$/', $query, $match) === 1 and checkdate((int)$match[2], (int)$match[1], (int)$match[3])) {
			return sprintf('%04d-%02d-%02d', $match[3], $match[2], $match[1]);
		} else if(preg_match('/^([0-9]{1,2})\/([0-9]{4})$/', $query, $match) === 1 and (int)$match[1] >= 1 and (int)$match[1] <= 12) {
			return sprintf('%04d-%02d', $match[2], $match[1]);
		} else if(preg_match('/^(19|20)[0-9]{2}(-[0-9]{2}(-[0-9]{2})?)?$/', $query) === 1) {
			return $query;
		} else {
			return NULL;
		}

	}

	protected static function getOmniboxUrl(\structure\Structure $eStructure, array $filters): string {
		return \structure\StructureUi::urlSellingInvoices($eStructure).($filters === [] ? '' : '?'.http_build_query($filters));
	}

	/**
	 * La recherche repliée de l'en-tête : un jeton par critère posé, chacun menant à la liste sans lui.
	 * `$eCustomer` est le client que `customer` désigne par son numéro (`#id`), vide pour un nom tapé.
	 */
	public function getOmnibox(\structure\Structure $eStructure, array $filters, Customer $eCustomer, int $count): string {

		$groups = self::getOmniboxGroups();

		$tokens = [];

		foreach($filters as $criterion => $value) {

			$tokens[] = [
				'group' => $groups[$criterion],
				'value' => $criterion.':'.$value,
				'label' => self::getOmniboxLabel($criterion, $value, $eCustomer),
				'url' => self::getOmniboxUrl($eStructure, array_diff_key($filters, [$criterion => TRUE])),
			];

		}

		return \main\OmniboxUi::get(
			suggestionsUrl: '/selling/invoice:query',
			suggestionsBody: ['structure' => $eStructure['id']] + $filters,
			tokens: $tokens,
			placeholder: s("Numéro, client, montant, date..."),
			count: p("{value} facture", "{value} factures", $count),
			clear: $filters === [] ? NULL : self::getOmniboxUrl($eStructure, []),
			folded: TRUE,
			chips: [$groups['status'], $groups['paymentStatus'], $groups['date']],
			// Titres de famille à gauche, comme la recherche des ventes d'où viennent les mois : leurs pastilles prennent la largeur.
			familyAside: TRUE
		);

	}

	/**
	 * Ce que la recherche propose pour le texte tapé. Publique parce qu'elle sert la réponse ajax de la boîte :
	 * la liste dépend de ce qui est tapé et n'existe pas au rendu de la page.
	 */
	public function getOmniboxSuggestions(\structure\Structure $eStructure, array $filters, \Collection $cCustomer, string $query): array {

		$groups = self::getOmniboxGroups();

		$needle = toFqn($query);
		$matches = fn(string $label) => ($needle === '' or str_contains(toFqn($label), $needle));

		$suggestions = [];

		// La valeur retenue d'une famille proposée sans rien taper reste à sa place, marquée, et mène à la liste sans elle,
		// comme son jeton. Ce qui se tape et retombe sur le critère posé ne se propose pas : en tête de liste, Entrée le
		// prendrait et retirerait le critère qu'on vient de retaper.
		$add = function(string $criterion, string $value, string $label, array $erases = [], ?string $tint = NULL, ?array $calendar = NULL) use (&$suggestions, $groups, $eStructure, $filters) {

			$selected = ((string)($filters[$criterion] ?? '') === $value);

			if($selected and in_array($criterion, ['status', 'paymentStatus', 'overdue', 'toSend'], TRUE) === FALSE) {
				return;
			}

			$suggestions[] = [
				'group' => $groups[$criterion],
				'value' => $criterion.':'.$value,
				'label' => $label,
				'url' => self::getOmniboxUrl($eStructure, $selected ? array_diff_key($filters, [$criterion => TRUE]) : [$criterion => $value] + array_diff_key($filters, array_flip($erases))),
			] + ($selected ? ['selected' => TRUE] : []) + ($tint === NULL ? [] : ['tint' => $tint]) + ($calendar === NULL ? [] : ['calendar' => $calendar]);

		};

		if($query !== '') {

			$number = self::readOmniboxNumber($query);

			if($number !== NULL) {

				$amount = \util\TextUi::money($number, precision: 0, dynamic: 2);
				$erases = ['amount', 'amountMin', 'amountMax'];

				$add('amount', (string)$number, s("Autour de {value}", $amount), $erases);
				$add('amountMin', (string)$number, s("Plus de {value}", $amount), $erases);

				// Le montant se cherche sans son signe : aucune facture ne fait moins de 0 €.
				if($number > 0) {
					$add('amountMax', (string)$number, s("Moins de {value}", $amount), $erases);
				}

			}

			$add('name', $query, s("Numéro contenant {value}", $query));

			foreach($cCustomer as $eCustomer) {
				$add('customer', '#'.$eCustomer['id'], $eCustomer->getName());
			}

			// Un nom partiel qui désigne plusieurs clients les cherche tous, comme le champ Client d'avant.
			if($cCustomer->count() > 1) {
				$add('customer', $query, s("Clients nommés {value}", $query));
			}

			// Une date se tape aussi en morceau (`11`, `2026-1`), cherchée dans la date de facturation comme avant.
			$date = self::readOmniboxDate($query) ?? ((preg_match('/^[0-9\/-]+$/', $query) === 1) ? $query : NULL);

			if($date !== NULL) {
				$add('date', $date, self::getOmniboxDateLabel($date));
			}

		}

		// Les puces d'état et de règlement prennent la teinte de la marque que la liste montre pour leur valeur.
		foreach(self::getOmniboxStatuses() as $value => $label) {
			if($matches($label)) {
				$add('status', $value, $label, tint: self::getStatusTint($value));
			}
		}

		foreach(self::getOmniboxPaymentStatuses() as $value => $label) {
			if($matches($label)) {
				$add('paymentStatus', $value, $label, tint: \payment\PaymentTransactionUi::getPaymentStatusTint(match($value) {
					SaleLib::SEARCH_REFUNDED => Invoice::PAID,
					SaleLib::SEARCH_TO_REFUND => Invoice::NOT_PAID,
					SaleLib::SEARCH_DEDUCTED => Sale::DEDUCTED,
					SaleLib::SEARCH_SETTLED => Sale::SETTLED,
					default => $value,
				}));
			}
		}

		// L'encre du retard d'un rang tant qu'il n'attend pas de deuxième relance (`getListLate()`).
		if($matches(s("En retard"))) {
			$add('overdue', '1', s("En retard"), tint: 'util-text-state util-deck-accent-warning');
		}

		// Le filtre À envoyer n'a pas de tuile, la recherche est le seul chemin qui y mène.
		if($matches(s("À envoyer"))) {
			$add('toSend', '1', s("À envoyer"));
		}

		// Les mois en pastilles de calendrier, comme sur la liste des ventes : le mois entier de la date de facturation,
		// que `date` cherche par morceau. Ils rejoignent la date tapée plus haut, sous la même famille. Seuls le mois suivant,
		// le mois courant et les trois précédents se montrent sans rien taper, les autres devant leur nom tapé et dans le
		// sélecteur de mois qui suit les pastilles.
		[$months, $calendar, $shown] = SaleUi::getSearchMonths($eStructure);

		// Le mois retenu reste à sa place, cerné, et mène à la liste sans lui : un trou dans le calendrier se lirait comme un mois absent.
		foreach($months as $month => $label) {

			$selected = (($filters['date'] ?? NULL) === $month);

			if($matches($label) === FALSE or ($query === '' and $selected === FALSE and in_array($month, $shown, TRUE) === FALSE)) {
				continue;
			}

			if($selected) {
				$suggestions[] = [
					'group' => $groups['date'],
					'value' => 'date:'.$month,
					'label' => $label,
					'url' => self::getOmniboxUrl($eStructure, array_diff_key($filters, ['date' => TRUE])),
					'calendar' => $calendar[$month],
					'selected' => TRUE,
				];
			} else {
				$add('date', $month, $label, calendar: $calendar[$month]);
			}

		}

		$urls = [];

		foreach(array_keys($months) as $month) {
			$urls[$month] = self::getOmniboxUrl($eStructure, (($filters['date'] ?? NULL) === $month) ? array_diff_key($filters, ['date' => TRUE]) : ['date' => $month] + $filters);
		}

		// La puce du sélecteur suit la frappe par son propre libellé.
		$selector = \main\OmniboxUi::getMonthSelector($groups['date'], self::getOmniboxUrl($eStructure, $filters), $urls, $filters['date'] ?? NULL);

		if($matches($selector['label'])) {
			$suggestions[] = $selector;
		}

		return $suggestions;

	}

	/**
	 * Les factures en rangs groupés par date de facturation, en cartes au téléphone. `$origin` nomme l'écran qui
	 * porte la liste, `list` ou `customer` pour la fiche client : l'encaissement au TPE y revient. Sans colonne
	 * Client (`$hide`), le numéro devient le sujet du rang et porte ce que la colonne Client portait dessous.
	 */
	public function getList(\Collection $cInvoice, \Collection $cPaymentMethod, ?int $nInvoice = NULL, array $hide = [], ?int $page = NULL, string $origin = 'list') {

		if($cInvoice->empty()) {
			return \main\DesignUi::getBlockEmpty(s("Aucune facture ne correspond à cette recherche"));
		}

		$eStructure = $cInvoice->first()['structure'];
		$withCustomer = (in_array('customer', $hide) === FALSE);

		// Les factures qui se suivent à la même date forment un groupe : un tri par client ou par montant
		// garde son ordre, la date revenant à chaque changement.
		$groups = [];

		foreach($cInvoice as $eInvoice) {

			if($groups === [] or $groups[array_key_last($groups)][0] !== $eInvoice['date']) {
				$groups[] = [$eInvoice['date'], []];
			}

			$groups[array_key_last($groups)][1][] = $eInvoice;

		}

		$h = '<table class="tr-even util-table-stack util-list-cards util-list-cards-surface util-list-cards-value-regular invoice-list-table" data-batch="#batch-invoice">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th class="td-min-content"></th>';
					$h .= '<th>'.s("Numéro").'</th>';
					if($withCustomer) {
						$h .= '<th>'.s("Client").'</th>';
					}
					$h .= '<th class="text-end util-unit">'.s("Montant TTC").'</th>';
					$h .= '<th>'.s("Règlement").'</th>';
					$h .= '<th class="text-center t-highlight">'.s("Envoyer").'</th>';
					$h .= '<th class="invoice-list-due hide-xl-down">'.s("Échéance").'</th>';
					$h .= '<th class="text-end">'.s("Télécharger").'</th>';
					$h .= '<th class="td-min-content"></th>';
				$h .= '</tr>';
			$h .= '</thead>';

			foreach($groups as [$date, $invoices]) {

				$open = array_values(array_filter($invoices, fn(Invoice $eInvoice) => $eInvoice['status'] !== Invoice::CANCELED));
				[$common, $commonHtml] = $this->getListCommon($open);

				$rows = '';
				$hasBatch = FALSE;

				foreach($invoices as $eInvoice) {

					$batch = $this->getListBatch($eStructure, $eInvoice);
					$hasBatch = ($hasBatch or $batch !== []);

					$rows .= $this->getListRow($eInvoice, $batch, $withCustomer, $origin, $common);

				}

				$h .= '<tbody class="tbody-group-head">';
					$h .= '<tr class="tr-title">';
						$h .= '<td class="td-checkbox">';
							if($hasBatch) {
								$h .= '<label>';
									$h .= '<input type="checkbox" class="batch-all" onclick="Invoice.toggleDaySelection(this)"/>';
								$h .= '</label>';
							}
						$h .= '</td>';
						$h .= '<td colspan="'.($withCustomer ? 3 : 2).'">';
							$h .= match($date) {
								\Clock::date() => s("Aujourd'hui"),
								default => \util\DateUi::textual($date)
							};
							// Au téléphone, la colonne Règlement part : ce que le groupe a en commun la suit dans la cellule de la date, l'échéance sur sa ligne, le retard dessous.
							if($commonHtml !== '') {
								$tag = match($common) {
									'due' => 'span',
									'late' => 'div'
								};
								$h .= '<'.$tag.' class="hide-md-up">'.$commonHtml.'</'.$tag.'>'; // second rendu de la tête du groupe : la colonne Règlement part au téléphone, et aucune grille ne la ramène dans la cellule de la date
							}
						$h .= '</td>';
						$h .= '<td class="hide-sm-down">'.$commonHtml.'</td>';
						$h .= '<td class="hide-sm-down t-highlight"></td>';
						$h .= '<td class="hide-xl-down"></td>';
						$h .= '<td class="hide-sm-down"></td>';
						$h .= '<td class="hide-sm-down"></td>';
					$h .= '</tr>';
				$h .= '</tbody>';

				$h .= '<tbody class="tbody-group-sub" '.\main\DesignUi::getListPress().'>'.$rows.'</tbody>';

			}

		$h .= '</table>';

		if($nInvoice !== NULL and $page !== NULL) {
			$h .= \util\TextUi::pagination($page, $nInvoice / 100);
		}

		$h .= $this->getBatch($cPaymentMethod);

		return $h;

	}

	/**
	 * Ce que les factures ouvertes d'un groupe de date ont en commun, que la tête du groupe porte à leur place :
	 * le même retard (`late`) ou la même échéance à venir (`due`). Rend ce qui est commun et son rendu. Le retard
	 * commun passe au danger dès qu'une facture du groupe l'est (`getLateTone()`), les rangs ne le redisant pas.
	 *
	 * @param list<Invoice> $open
	 * @return array{0: ?string, 1: string}
	 */
	protected function getListCommon(array $open): array {

		if($open === []) {
			return [NULL, ''];
		}

		$dueDates = array_unique(array_map(fn(Invoice $eInvoice) => (string)$eInvoice['dueDate'], $open));

		if(count($dueDates) > 1 or $open[0]['dueDate'] === NULL) {
			return [NULL, ''];
		}

		$late = array_filter($open, fn(Invoice $eInvoice) => $this->getLateDaysShown($eInvoice) !== NULL);

		if(count($late) === count($open)) {
			return ['late', $this->getListLate($open[0], $this->getLateTone($open))];
		}

		$waiting = array_filter($open, fn(Invoice $eInvoice) => $eInvoice['profile'] === Invoice::FINAL and $this->isAwaitingPaymentShown($eInvoice) and $this->getLateDaysShown($eInvoice) === NULL);

		if(count($waiting) === count($open)) {
			return ['due', '<span class="util-annotation util-annotation-inline-sm-down hide-xxl-up">'.s("Échoit le {value}", \util\DateUi::numeric($open[0]['dueDate'], \util\DateUi::DATE)).'</span>']; // dès 1600 px, la colonne Échéance porte la date sur chaque rang
		}

		return [NULL, ''];

	}

	/** Les gestes de lot qu'une facture accepte, que sa case annonce à la barre de lot. */
	protected function getListBatch(\structure\Structure $eStructure, Invoice $eInvoice): array {

		$batch = [];

		if($eInvoice->acceptSendEmail()) {
			$batch[] = 'accept-send';
		}

		if($eInvoice->acceptDelete()) {
			$batch[] = 'accept-delete';
		}

		if($eInvoice->acceptStatusCanceled()) {
			$batch[] = 'accept-canceled';
		}

		if($eInvoice->acceptStatusConfirmed()) {
			$batch[] = 'accept-confirmed';
		}

		// Une finale couverte par ses avoirs ne reçoit pas de règlement par lot (`isCovered()`)
		if($this->isCovered($eInvoice) === FALSE and $eInvoice->acceptReplacePayment()) {
			$batch[] = 'accept-replace-payment';
		}

		if($this->isCovered($eInvoice) === FALSE and $eInvoice->acceptPayPayment()) {
			$batch[] = 'accept-pay-payment';
		}

		$reminder = $this->getPendingReminderShown($eInvoice);

		if($reminder !== NULL) {
			$batch[] = 'accept-reminder-'.$reminder;
		}

		if($eStructure->acceptInvoicing() and $eInvoice->acceptSendInvoicing()) {
			$batch[] = 'accept-send-ubl';
		}

		if($eInvoice->canRead() and $eInvoice->acceptDownload()) {
			$batch[] = 'accept-download';
		}

		return $batch;

	}

	/**
	 * Un rang qui ouvre la facture : la case, le numéro, le client, le montant, l'état du règlement, l'envoi et le PDF. Un envoi
	 * refusé par la plateforme teinte le rang entier, pour se voir dans une longue liste.
	 */
	protected function getListRow(Invoice $eInvoice, array $batch, bool $withCustomer, string $origin, ?string $common): string {

		$isLate = ($this->getLateDaysShown($eInvoice) !== NULL);

		// Le rang s'ouvre entier sur la facture par le lien du montant, à toutes les largeurs (`util-table-row-open`).
		$class = $eInvoice->canRead() ? 'util-table-row-open' : '';

		if($eInvoice->acceptSend() and $eInvoice->isInvoicingSent() and $eInvoice['invoicing?']($eInvoice)->isError()) {
			$class .= ' util-deck-accent-danger util-table-row-state';
		}

		$h = '<tr class="'.$class.'"'.($eInvoice['status'] === Invoice::CANCELED ? ' style="opacity: 0.5"' : '').'>';

			// Sans geste, la cellule reste vide : le bureau lui garde la place d'une case (invoice.css), et la carte du
			// téléphone retire une cellule vide comme elle cache la case (component.css).
			$h .= '<td class="td-checkbox invoice-list-check">';
				if($batch) {
					$h .= '<label>';
						$h .= '<input type="checkbox" name="batch[]" value="'.$eInvoice['id'].'" oninput="Invoice.changeSelection()" data-batch="'.implode(' ', $batch).'"/>';
					$h .= '</label>';
				}
			$h .= '</td>';

			$annotation = [];

			if($withCustomer) {

				$h .= '<td class="td-min-content hide-sm-down">';
					$h .= $this->getListNumber($eInvoice, FALSE, $origin);
				$h .= '</td>';

				$subject = '<div class="invoice-list-name"><span class="util-text-ellipsis invoice-list-name-text">'.encode($eInvoice['customer']->getName()).'</span>'.$this->getListBell($eInvoice).'</div>';

				// Au téléphone, la colonne Numéro part et le numéro passe sous le client. Une facture en cours de création n'en a
				// pas encore, et le bouton qui en tient la place au bureau n'est pas sur la carte.
				$number = $this->isGenerating($eInvoice) ? '' : $this->getListNumber($eInvoice, TRUE, $origin);

				if($number !== '') {
					$annotation[] = ['value' => $number, 'phone' => TRUE, 'desktop' => FALSE];
				}

				// La catégorie du client reste au bureau, retirée de la carte du téléphone le 2026-12-01.
				$category = CustomerUi::getCategory($eInvoice['customer']);

				if($category !== '') {
					$annotation[] = ['value' => $category, 'phone' => FALSE, 'desktop' => TRUE];
				}

			} else {
				$subject = '<div class="invoice-list-name"><span class="util-text-ellipsis invoice-list-name-text">'.$this->getListNumber($eInvoice, TRUE, $origin).'</span>'.$this->getListBell($eInvoice).$this->getListSent($eInvoice).'</div>';
			}

			// Une vente seule se lit sur la facture, que le rang ouvre déjà.
			if(count($eInvoice['sales']) > 1) {
				$annotation[] = ['value' => p("{value} vente", "{value} ventes", count($eInvoice['sales'])), 'phone' => TRUE, 'desktop' => TRUE];
			}

			// Au bureau, les gestes d'un brouillon prennent le blanc entre le client et le montant, et l'envoi d'une facture
			// émise sa colonne ; au téléphone, les gestes d'un brouillon restent au pied de la carte, et l'envoi passe au
			// plateau du glissé (`getListSwipe()`).
			$send = $this->getListSend($eInvoice);
			$draft = ($eInvoice['status'] !== Invoice::CANCELED and $eInvoice->acceptStatusConfirmed());

			$h .= '<td class="util-list-subject invoice-list-subject">';
				if($draft and $send !== '') {
					$h .= '<div class="invoice-list-with-actions"><div>';
				}
				$h .= $subject;
				// Le point qui précède un morceau ne se lit qu'aux largeurs où un autre morceau se lit déjà avant lui
				$line = '';
				$phone = FALSE;
				$desktop = FALSE;
				foreach($annotation as ['value' => $value, 'phone' => $onPhone, 'desktop' => $onDesktop]) {
					$line .= $this->getListVisible(' · ', ($phone and $onPhone), ($desktop and $onDesktop));
					$line .= $this->getListVisible($value, $onPhone, $onDesktop);
					$phone = ($phone or $onPhone);
					$desktop = ($desktop or $onDesktop);
				}
				$line .= $this->getListCommentHead($eInvoice, $desktop);
				if($withCustomer) {
					$sent = $this->getListSent($eInvoice, separator: $phone);
					$line .= $sent;
					$phone = ($phone or $sent !== '');
				}
				// Vide au téléphone, la ligne quitte la carte, dont l'écart la compterait sinon devant l'état qui la suit.
				$class = 'util-annotation invoice-list-number'.($phone ? '' : ' hide-sm-down');
				// Avec un commentaire, la ligne est le pli qui le déplie sous elle. Le commentaire ne se lit qu'au bureau et
				// les envois qu'au téléphone : poser les envois avant lui ne change la ligne à aucune largeur.
				if($eInvoice['comment'] !== NULL) {
					$h .= \main\DesignUi::getFold($line, $this->getListCommentText($eInvoice), class: $class, contentClass: 'color-text hide-sm-down');
				} else {
					$h .= '<div class="'.$class.'">'.$line.'</div>';
				}
				$h .= $this->getListRemind($eInvoice, $common);
				if($draft and $send !== '') {
					$h .= '</div><div class="invoice-list-actions hide-sm-down">'.$send.'</div></div>';
				}
			$h .= '</td>';

			// Le montant est le seul lien qui ouvre le rang : il en prend l'anneau (component.css).
			$h .= '<td class="text-end util-unit util-table-stack-action util-table-stack-action-text util-table-stack-action-open">';
				// Sur un rang en retard, le retard porte le seul gras. Une facture à 0 € écrit son montant, comme les autres.
				$amount = \util\TextUi::money($eInvoice['priceIncludingVat']);
				$amount = $isLate ? '<span class="font-xl">'.$amount.'</span>' : '<b class="font-xl">'.$amount.'</b>';
				$h .= $this->getListOpen($eInvoice, $amount);
			$h .= '</td>';

			// Au téléphone, l'état continue la ligne du numéro, après les marques d'envoi (invoice.css).
			$h .= '<td class="td-min-content invoice-list-top invoice-list-payment">';
				if($eInvoice['status'] === Invoice::CANCELED) {
					$h .= self::getStatusBadge($eInvoice);
				} else {
					if($eInvoice['invoicing']->notEmpty()) {
						$eInvoice['invoicing?']($eInvoice);
						$eInvoice['invoicing']['invoice'] = $eInvoice;
						$state = \payment\PaymentTransactionUi::getPaymentBox($eInvoice['invoicing'], stateOnlyCard: TRUE, paymentStatus: $this->isSettled($eInvoice) ? Sale::SETTLED : NULL).$this->getSettledDetail($eInvoice).$this->getListDue($eInvoice, $common);
					} else {
						$state = $this->getPayment($eInvoice, $origin, $common);
					}
					if($state !== '') {
						$h .= '<div class="invoice-list-state">'.$state.'</div>';
					}
				}
			$h .= '</td>';

			$h .= '<td class="td-min-content t-highlight invoice-list-send-column hide-sm-down">';
				$h .= $draft ? '' : $send;
			$h .= '</td>';

			// L'échéance de toute facture qui en a une, payée comprise, là où l'écran a la place d'une colonne de plus.
			$h .= '<td class="td-min-content invoice-list-top invoice-list-due hide-xl-down">';
				if($eInvoice['dueDate'] !== NULL) {
					$h .= \util\DateUi::numeric($eInvoice['dueDate'], \util\DateUi::DATE);
				}
			$h .= '</td>';

			$h .= '<td class="td-min-content invoice-list-top hide-md-up">'; // second rendu des gestes d'un brouillon, que le bureau pose dans la cellule du client
				$h .= $this->getListSend($eInvoice, card: TRUE);
			$h .= '</td>';

			$h .= '<td class="text-end td-min-content hide-sm-down">';
				$h .= $this->getListDownload($eInvoice);
			$h .= '</td>';

			$h .= \main\DesignUi::getListSwipe($this->getListSwipe($eInvoice));

			// Le chevron clôt le rang à toutes les largeurs ; la carte du téléphone le remonte à côté du montant (component.css).
			// Il n'est pas un lien : il doublerait celui du montant, qui couvre déjà le rang, d'un second arrêt de Tab.
			$h .= '<td class="td-min-content util-table-stack-action">';
				if($eInvoice->canRead()) {
					$h .= \Asset::icon('chevron-right');
				}
			$h .= '</td>';

		$h .= '</tr>';

		return $h;

	}

	/**
	 * Un morceau de la ligne du numéro, aux seules largeurs où il se lit : au téléphone, sur la carte, au bureau, dans
	 * la cellule du client, ou aux deux. Le numéro n'est sur la ligne qu'au téléphone, où sa colonne part ; la catégorie
	 * qu'au bureau.
	 */
	protected function getListVisible(string $value, bool $phone, bool $desktop): string {

		if($phone and $desktop) {
			return $value;
		} else if($phone) {
			return '<span class="hide-md-up">'.$value.'</span>'; // second rendu du numéro et du point qui ne se lit qu'au téléphone, dont la colonne part : ils passent dans la cellule du client
		} else if($desktop) {
			return '<span class="hide-sm-down">'.$value.'</span>';
		} else {
			return '';
		}

	}

	/**
	 * Le commentaire se lit en dépliant sa tête, à la fin de la ligne secondaire, et se modifie dans son panneau
	 * (`getListCommentText()`). La carte du téléphone ne le porte pas : il se lit sur la facture.
	 */
	protected function getListCommentHead(Invoice $eInvoice, bool $separator): string {

		if($eInvoice['comment'] === NULL) {
			return '';
		}

		return ($separator ? '<span class="hide-sm-down"> · </span>' : '').\main\DesignUi::getFoldHead(\Asset::icon('chat-left-text').' '.s("Commentaire"), class: 'mb-0 hide-sm-down');

	}

	/**
	 * Le commentaire déplié sous la ligne secondaire, et son geste de modification.
	 */
	protected function getListCommentText(Invoice $eInvoice): string {

		$h = encode($eInvoice['comment']);

		if($eInvoice->canWrite()) {
			$h .= ' <a href="/selling/invoice:updateComment?id='.$eInvoice['id'].'">'.s("Modifier").'</a>';
		}

		return $h;

	}

	/**
	 * L'envoi d'une facture émise, un pictogramme par canal portant la pastille de son état ; à partir de 992 px,
	 * les boutons entiers. La carte du téléphone (`$card`) ne le porte pas : ses envois faits se lisent au bout de la
	 * ligne du numéro (`getListSent()`), et ses gestes passent au plateau du glissé (`getListSwipe()`). Un brouillon
	 * porte ses gestes, Valider et Supprimer ; une facture en cours de création, « Création en cours » ; une autre
	 * facture qui n'est pas à envoyer, son état.
	 */
	protected function getListSend(Invoice $eInvoice, bool $card = FALSE): string {

		// Une facture annulée dit son état dans la colonne Règlement.
		if($eInvoice['status'] === Invoice::CANCELED) {
			return '';
		}

		if($eInvoice->acceptStatusConfirmed()) {
			// Sur la carte, les gestes d'un brouillon prennent l'écart de l'envoi des autres factures (invoice.css).
			$draft = $this->getDraftButtons($eInvoice);
			return ($card and $draft !== '') ? '<div class="invoice-list-send">'.$draft.'</div>' : $draft;
		}

		if($this->isGenerating($eInvoice)) {
			return $this->getListGeneration();
		}

		if($eInvoice->acceptSend() === FALSE) {
			return self::getStatusBadge($eInvoice);
		}

		if($card) {
			return '';
		}

		$icons = '';
		$buttons = '';

		if($eInvoice->acceptSendEmail() or $eInvoice->isEmailed()) {
			$icons .= $this->getSendEmailButton($eInvoice, 'icon', 'btn-sm btn-only-icon');
			$buttons .= $this->getSendEmailButton($eInvoice, 'short', 'btn-sm');
		}

		if($eInvoice->acceptInvoicing()) {
			$icons .= $this->getSendInvoicingButton($eInvoice, 'btn-sm btn-only-icon', iconOnly: TRUE);
			$buttons .= $this->getSendInvoicingButton($eInvoice, 'btn-sm');
		}

		if($buttons === '') {
			return '';
		}

		return '<div class="invoice-list-send hide-lg-up">'.$icons.'</div><div class="invoice-list-send hide-md-down">'.$buttons.'</div>'; // en icônes de 768 à 991 px, où la table ne tient pas les libellés, en toutes lettres au-dessus : deux libellés que le CSS ne sait pas écrire

	}

	/**
	 * Au téléphone, au bout de la ligne du numéro, les canaux par lesquels la facture est partie, une marque chacun avec
	 * la pastille de la colonne Envoi du bureau, et rien pour une facture qui n'est partie par aucun. Ce qu'il reste à
	 * envoyer est au plateau du glissé. `$separator` les sépare de ce qui les précède sur la ligne.
	 */
	protected function getListSent(Invoice $eInvoice, bool $separator = FALSE): string {

		if($eInvoice->acceptSend() === FALSE) {
			return '';
		}

		$h = '';

		if($eInvoice->isEmailed()) {
			$h .= '<span class="badge badge-neutral badge-perched"><span class="btn-status-fill bg-success">'.\Asset::icon('check').'</span>'.\Asset::icon('envelope').'</span>';
		}

		if($eInvoice->isInvoicingSent()) {
			$h .= '<span class="badge badge-neutral badge-perched">'.$this->getSendInvoicingStatus($eInvoice).\Asset::image('main', 'facturation-electronique-logo.png', ['class' => 'asset-icon']).'</span>';
		}

		if($h === '') {
			return '';
		}

		return $this->getListVisible(' · ', $separator, FALSE).'<span class="invoice-list-sent hide-md-up">'.$h.'</span>'; // second rendu de l'envoi, que le bureau pose dans sa colonne : la colonne part au téléphone, et une cellule de table ne passe pas dans une autre

	}

	/**
	 * Le plateau que le glissé découvre sous la carte, au téléphone : les gestes des boutons E-mail et Plateforme de la
	 * colonne Envoyer, aux mêmes conditions. Le geste Plateforme mène, comme le bouton, au suivi de l'envoi une fois
	 * parti, et sinon à ce qui le prépare.
	 */
	protected function getListSwipe(Invoice $eInvoice): string {

		if($eInvoice->acceptSend() === FALSE) {
			return '';
		}

		$h = '';

		if($eInvoice->isEmailed() === FALSE and $eInvoice->acceptSendEmail()) {
			$h .= \main\DesignUi::getListSwipeAction('at', s("E-mail"), 'secondary', 'data-ajax="/selling/invoice:doSendEmailCollection" post-ids="'.$eInvoice['id'].'" '.attr('data-confirm', $this->getSendEmailConfirm($eInvoice)));
		}

		if($eInvoice->acceptInvoicing()) {

			$href = $this->getSendInvoicingHref($eInvoice);

			if($href !== NULL) {
				$h .= \main\DesignUi::getListSwipeAction('send', s("Plateforme"), 'secondary', 'href="'.$href.'"');
			}

		}

		return $h;

	}

	/**
	 * La zone de règlement d'une facture sans facturation électronique, en liste (`list`, `customer` sur la fiche
	 * client) comme sur sa page (`invoice`). Un geste du TPE ne rend qu'elle en liste, d'où son identifiant. Pendant
	 * qu'un envoi attend au TPE, elle ne propose pas de changer le règlement : la carte paierait ce qu'il était au
	 * moment de l'envoi.
	 */
	public function getPayment(Invoice $eInvoice, string $origin, ?string $common = NULL): string {

		$afterStatus = \payment\OnlineRefundUi::getBadge($eInvoice);
		$afterStatus .= \payment\TerminalUi::getBadge($eInvoice);

		$h = '<div id="payment-box-invoice-'.$eInvoice['id'].'">';
			// L'état que la page a pu décider à la place de celui de la facture (`InvoiceLib::fillPaymentStatusShown()`)
			$paymentStatusShown = $eInvoice['paymentStatusShown'] ?? NULL;

			$h .= \payment\PaymentTransactionUi::getPaymentBoxShown($eInvoice, $paymentStatusShown, \payment\PaymentTransactionUi::getPaymentBox($eInvoice, optimize: ($origin === 'invoice'), afterStatus: $afterStatus, primary: ($origin === 'invoice' and $eInvoice['priceIncludingVat'] > 0), stateOnlyCard: ($origin !== 'invoice'), paymentStatus: $paymentStatusShown, manual: ($eInvoice['isReaderSent'] === FALSE)));
			// Une finale couverte par ses avoirs n'a rien à encaisser au TPE (`isCovered()`)
			$h .= $this->isCovered($eInvoice) ? '' : \payment\TerminalUi::getReader($eInvoice, $origin);

			if($origin === 'invoice') {
				$h .= \payment\OverpaidUi::getButton($eInvoice);
			}
			$h .= match($origin) {
				'list', 'customer' => $this->getListDue($eInvoice, $common),
				'invoice' => '',
			};
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le numéro d'une facture en liste : en pastille dans sa colonne, en texte sous le client quand la colonne est
	 * masquée, ou en sujet du rang sur la page d'un client (`$inline`), toujours sans lien : le montant ouvre déjà la
	 * facture, et un second lien vers elle ferait un second arrêt de Tab dans le rang. La pastille garde la forme d'un
	 * bouton, et btn-readonly la laisse sous le lien qui couvre le rang, qui reçoit son clic.
	 * Une facture en cours de création n'a pas encore de numéro et porte à sa place le bouton qui relit l'écran
	 * nommé par `$origin`.
	 */
	protected function getListNumber(Invoice $eInvoice, bool $inline, string $origin): string {

		if($eInvoice['status'] === Invoice::CONFIRMED) {

			if($this->isGenerating($eInvoice) === FALSE) {
				return '';
			}

			// Le numéro n'existe pas avant la fin de la génération : sa place porte de quoi relire la page, et l'état dit pourquoi (`getListGeneration()`).
			return $this->getListRefresh($eInvoice, $origin);

		}

		if($eInvoice['generation'] === Invoice::FAIL) {
			return $inline ?
				'<span class="color-danger">'.s("Validation échouée").'</span>' :
				'<div class="invoice-item-generation color-danger">'.s("Validation<br/>échouée").'</div>';
		}

		$name = ($eInvoice['document'] === NULL ? 'PROFORMA' : encode($eInvoice['number']));

		if($eInvoice['profile'] === Invoice::DEPOSIT) {
			$name .= $inline ?
				' · '.s("Acompte") :
				'<div class="invoice-item-deposit">'.s("Acompte").'</div>';
		}

		if($inline) {
			return $name;
		}

		if($eInvoice->canRead() === FALSE) {
			return '<span class="btn btn-sm disabled">'.$name.'</span>';
		}

		return '<span class="btn btn-sm btn-readonly '.($eInvoice['date'] === \Clock::date() ? 'btn-number' : 'btn-outline-number').'">'.$name.'</span>';

	}

	protected function isGenerating(Invoice $eInvoice): bool {

		return (
			$eInvoice['status'] === Invoice::CONFIRMED and
			in_array($eInvoice['generation'], [Invoice::WAITING, Invoice::PROCESSING])
		);

	}

	/**
	 * La génération d'une facture se fait hors de la page, que rien ne prévient de sa fin : la liste se relit à la main,
	 * par le bouton posé à la place du numéro (`getListRefresh()`).
	 */
	protected function getListGeneration(): string {
		return '<div class="text-center"><span class="badge '.self::getStatusTint(Invoice::CONFIRMED).' badge-dot">'.s("Création en cours").'</span></div>';
	}

	/**
	 * La liste des factures repart de son début, comme le menu y mène ; la page d'un client se recharge, pour rester sur son onglet.
	 * Le téléphone ne porte pas le bouton : la carte dit « Création en cours », et la page se relit en la rouvrant.
	 */
	protected function getListRefresh(Invoice $eInvoice, string $origin): string {

		$label = \Asset::icon('hourglass', ['class' => 'util-animate-turn']).' '.s("Actualiser");

		return match($origin) {
			'list' => '<a href="'.\structure\StructureUi::urlSellingInvoices($eInvoice['structure']).'" class="btn btn-sm btn-outline-primary hide-sm-down">'.$label.'</a>',
			'customer' => '<a onclick="location.reload()" class="btn btn-sm btn-outline-primary hide-sm-down">'.$label.'</a>',
		};

	}

	/**
	 * Le lien du rang vers la facture, posé sur le montant parce que `util-table-row-open` couvre le rang depuis le lien
	 * de sa cellule util-table-stack-action, la seule que le bureau montre. Les gestes et les liens du rang passent
	 * au-dessus.
	 */
	protected function getListOpen(Invoice $eInvoice, string $label): string {

		if($eInvoice->canRead() === FALSE) {
			return $label;
		}

		return '<a href="/facture/'.$eInvoice['id'].'">'.$label.'</a>';

	}

	/**
	 * Le PDF de la facture, à même la ligne. Les autres gestes se font depuis la facture, que le rang ouvre, et
	 * le PDF ne se propose en liste qu'à qui peut la modifier.
	 */
	protected function getListDownload(Invoice $eInvoice): string {

		if(
			$this->isUpdatable($eInvoice) === FALSE or
			$eInvoice->acceptDownload() === FALSE
		) {
			return '';
		}

		return '<a href="'.self::downloadUrl($eInvoice).'" data-ajax-download data-waiter class="btn btn-sm btn-outline-muted">'.\Asset::icon('file-pdf').'  '.s("PDF").'</a>';

	}

	/**
	 * Sous le règlement, ce qu'il ne dit pas d'une facture qui l'attend : son retard, ou son échéance. `$common`
	 * (`getListCommon()`) dit ce que la tête de son groupe porte déjà, et le rang ne le redit pas.
	 */
	protected function getListDue(Invoice $eInvoice, ?string $common = NULL): string {

		if($common === 'late') {
			return '';
		}

		$late = $this->getListLate($eInvoice);

		if($late !== '') {
			// Le retard d'une facture qui attend sa relance passe devant le bouton (`getListRemind()`).
			return ($this->getListReminder($eInvoice) !== NULL) ? '' : '<div>'.$late.'</div>';
		}

		if(
			$common !== 'due' and
			$eInvoice['profile'] === Invoice::FINAL and
			$this->isAwaitingPaymentShown($eInvoice)
		) {
			return '<div class="util-annotation hide-xxl-up">'.( // dès 1600 px, la colonne Échéance porte la date
				($eInvoice['dueDate'] === NULL) ?
					s("Sans échéance") :
					s("Échoit le {value}", \util\DateUi::numeric($eInvoice['dueDate'], \util\DateUi::DATE))
			).'</div>';
		}

		return '';

	}

	/**
	 * Le retard d'une facture échue, à l'encre de `$tone`, ou à celle de la facture quand rien ne la donne
	 * (`getLateTone()`).
	 */
	protected function getListLate(Invoice $eInvoice, ?string $tone = NULL): string {

		$days = $this->getLateDaysShown($eInvoice);

		if($days === NULL) {
			return '';
		}

		$tone ??= $this->getLateTone([$eInvoice]);

		return '<b class="util-unit util-text-state util-deck-accent-'.$tone.'">'.p("{value} jour de retard", "{value} jours de retard", $days).'</b>';

	}

	/**
	 * L'accent du retard de factures échues, que le rang de la liste, le titre d'un groupe et la fiche lisent :
	 * `danger` dès que l'une a reçu sa deuxième relance ou l'attend, `warning` sinon. L'étape de relance mesure le
	 * retard qui dure, sans seuil en jours. L'accueil teinte ses lignes de relance de la même façon
	 * (`DashboardUi::getUnpaidRow()`).
	 *
	 * @param list<Invoice> $invoices
	 */
	protected function getLateTone(array $invoices): string {

		foreach($invoices as $eInvoice) {

			if(
				$eInvoice['secondRemindedAt'] !== NULL or
				$this->getPendingReminderShown($eInvoice) === Invoice::REMINDER_SECOND
			) {
				return 'danger';
			}

		}

		return 'warning';

	}

	/**
	 * La relance qu'attend une facture : sa route, son libellé et la question posée avant l'envoi. La fiche
	 * et la liste lancent le même envoi.
	 *
	 * @return array{0: string, 1: string, 2: string}
	 */
	protected function getReminder(string $reminder): array {

		return match($reminder) {
			Invoice::REMINDER_FIRST => ['doReminderFirstCollection', s("1<sup>re</sup> relance"), s("Envoyer une première relance par e-mail au client pour lui demander de régler cette facture ?")],
			Invoice::REMINDER_SECOND => ['doReminderSecondCollection', s("2<sup>e</sup> relance"), s("Envoyer une deuxième relance par e-mail au client pour lui demander de régler cette facture ?")],
		};

	}

	/** La relance qu'attend une facture et que la personne peut envoyer. */
	protected function getListReminder(Invoice $eInvoice): ?string {
		return $eInvoice->canWrite() ? $this->getPendingReminderShown($eInvoice) : NULL;
	}

	/**
	 * Le geste de la relance qu'attend une facture, sous son client, précédé de son retard quand la tête du groupe ne le
	 * porte pas.
	 */
	protected function getListRemind(Invoice $eInvoice, ?string $common): string {

		$reminder = $this->getListReminder($eInvoice);

		if($reminder === NULL) {
			return '';
		}

		[$route, $label, $confirm] = $this->getReminder($reminder);

		$late = ($common === 'late') ? '' : $this->getListLate($eInvoice);

		// La carte du téléphone ne porte pas le bouton, qui se trouve sur la facture : le retard y reste seul, et sans retard
		// la rangée part avec le bouton.
		return '<div class="invoice-list-remind'.($late === '' ? ' hide-sm-down' : '').'">'.$late.'<a data-ajax="/selling/invoice:'.$route.'" post-ids="'.$eInvoice['id'].'" data-confirm="'.$confirm.'" class="btn btn-sm btn-outline-primary hide-sm-down">'.\Asset::icon('bell').' <span>'.$label.'</span></a></div>'; // le libellé en un bloc, sans quoi le bouton écarte son exposant comme une pièce de plus

	}

	/** Le nombre de relances faites, en compteur, la cloche devant lui, à côté du client. */
	protected function getListBell(Invoice $eInvoice): string {

		if($eInvoice['remindedAt'] === NULL) {
			return '';
		}

		return '<span class="invoice-list-bell">'.\Asset::icon('bell-fill').' '.\main\DesignUi::getCounter($eInvoice['secondRemindedAt'] === NULL ? 1 : 2).'</span>';

	}

	public static function getStatusBadge(Invoice $eInvoice): string {
		return '<span class="badge '.self::getStatusTint($eInvoice['status']).' badge-dot">'.self::p('status')->values[$eInvoice['status']].'</span>';
	}

	/**
	 * Un envoi qui n'a pas eu lieu, en gris. Pas en contour comme une étape non atteinte du suivi de la plateforme
	 * (`\invoicing\InvoicingUi::getStepsRows()`) : posé à côté du bouton qui envoie, le contour s'y lirait comme un second bouton.
	 */
	protected static function getNotSentBadge(): string {
		return '<span class="badge badge-neutral badge-dot">'.s("Pas encore envoyée").'</span>';
	}

	/** La teinte de la marque d'un état, que la puce du même état reprend dans la recherche. */
	protected static function getStatusTint(string $status): string {

		return match($status) {
			Invoice::DRAFT => 'badge-draft',
			Invoice::CONFIRMED => 'badge-confirmed',
			Invoice::GENERATED => 'badge-success',
			Invoice::CANCELED => 'badge-canceled',
		};

	}

	public function getBatch(\Collection $cPaymentMethod): string {

		$menu = '<a data-ajax="/selling/invoice:downloadCollection" data-ajax-download data-batch-test="accept-download" data-batch-contains="post" data-batch-not-contains="hide" class="batch-item" data-waiter="'.s("Préparation du fichier...").'">';
			$menu .= \Asset::icon('file-pdf');
			$menu .= '<span>'.s("Télécharger en PDF").' '.\main\DesignUi::getCounter('', class: 'batch-item-count', attributes: ['data-batch-test' => 'accept-download', 'data-batch-contains' => 'count', 'data-batch-only' => 'hide']).'</span>';
		$menu .= '</a>';

		$menu .= '<a data-ajax="/selling/invoice:doSendEmailCollection" data-batch-test="accept-send" data-batch-contains="post" data-batch-not-contains="hide" data-confirm="'.s("Confirmer l'envoi des factures par e-mail aux clients ?").'" class="batch-item">';
			$menu .= \Asset::icon('envelope');
			$menu .= '<span>'.s("Envoyer par e-mail").' '.\main\DesignUi::getCounter('', class: 'batch-item-count', attributes: ['data-batch-test' => 'accept-send', 'data-batch-contains' => 'count', 'data-batch-only' => 'hide']).'</span>';
		$menu .= '</a>';

		$menu .= '<a data-dropdown="top-start" data-batch-test="accept-replace-payment" data-batch-not-contains="hide" class="batch-item">';
			$menu .= \Asset::icon('cash-coin');
			$menu .= '<span>'.s("Règlement").' '.\main\DesignUi::getCounter('', class: 'batch-item-count', attributes: ['data-batch-test' => 'accept-replace-payment', 'data-batch-contains' => 'count', 'data-batch-only' => 'hide']).'</span>';
		$menu .= '</a>';

		$menu .= '<div class="dropdown-list dropdown-list-2">';
			$menu .= '<div class="dropdown-title">'.s("Changer de mode de règlement").'</div>';
			foreach($cPaymentMethod as $ePaymentMethod) {
				if($ePaymentMethod->acceptManualUpdate()) {
					$menu .= '<a data-ajax="/selling/invoice:doUpdatePaymentNotPaidCollection" data-batch-test="accept-replace-payment" data-batch-contains="post" post-payment-method="'.$ePaymentMethod['id'].'" class="dropdown-item">'.\payment\MethodUi::getName($ePaymentMethod).'</a>';
				}
			}
			$menu .= '<a data-ajax="/selling/invoice:doUpdatePaymentNotPaidCollection" data-batch-test="accept-replace-payment" data-batch-contains="post" post-payment-method="" class="dropdown-item" style="grid-column: span 2"><i>'.s("Pas de mode de règlement").'</i></a>';
			$menu .= '<div class="dropdown-subtitle">'.s("Changer l'état du paiement").' '.\main\DesignUi::getCounter('', class: 'batch-item-count', attributes: ['data-batch-test' => 'accept-pay-payment', 'data-batch-always' => 'count', 'data-batch-only' => 'hide']).'</div>';
			$menu .= '<a data-ajax="/selling/invoice:updatePaymentStatusCollection" data-ajax-method="get" data-batch-test="accept-pay-payment" data-batch-contains="get" data-batch-not-contains="hide" class="dropdown-item">'.\payment\PaymentTransactionUi::getPaymentStatusBadge(new Invoice(['paymentStatus' => Invoice::PAID, 'paidAt' => NULL])).'</a>';
		$menu .= '</div>';

		// Un geste par relance, chacun ne postant que les factures qui l'attendent : une sélection mêlée
		// part en deux fois, et le texte du courriel suit le geste. Un `confirm()` natif n'a pas d'exposant.
		foreach([
			Invoice::REMINDER_FIRST => ['doReminderFirstCollection', s("1<sup>re</sup> relance"), s("Envoyer une première relance par e-mail aux clients pour leur demander de régler ces factures ?")],
			Invoice::REMINDER_SECOND => ['doReminderSecondCollection', s("2<sup>e</sup> relance"), s("Envoyer une deuxième relance par e-mail aux clients pour leur demander de régler ces factures ?")]
		] as $reminder => [$route, $label, $confirm]) {

			$test = 'accept-reminder-'.$reminder;

			$menu .= '<a data-ajax="/selling/invoice:'.$route.'" data-batch-test="'.$test.'" data-batch-contains="post" data-batch-not-contains="hide" data-confirm="'.$confirm.'" class="batch-item">';
				$menu .= \Asset::icon('bell');
				$menu .= '<span>'.$label.' '.\main\DesignUi::getCounter('', class: 'batch-item-count', attributes: ['data-batch-test' => $test, 'data-batch-contains' => 'count', 'data-batch-only' => 'hide']).'</span>';
			$menu .= '</a>';

		}

		$menu .= '<a data-ajax-submit="/selling/invoice:doSendInvoicingCollection" data-batch-test="accept-send-ubl" data-batch-contains="post" data-batch-not-contains="hide" data-confirm="'.s("Envoyer sur la plateforme agréée ? Cette action est irréversible").'" class="batch-item">';
			$menu .= \Asset::icon('send');
			$menu .= '<span>'.s("Envoyer sur {pdp}", ['pdp' => \invoicing\PlatformUi::name()]).' '.\main\DesignUi::getCounter('', class: 'batch-item-count', attributes: ['data-batch-test' => 'accept-send-ubl', 'data-batch-contains' => 'count', 'data-batch-only' => 'hide']).'</span>';
		$menu .= '</a>';

		$menu .= '<a data-ajax-submit="/selling/invoice:doUpdateConfirmedCollection" data-batch-test="accept-confirmed" data-batch-contains="post" data-batch-not-contains="hide" data-confirm="'.s("Valider définitivement ces factures ? Cette opération n'est pas annulable.").'" class="batch-item">';
			$menu .= \Asset::icon('check-lg');
			$menu .= '<span>'.s("Valider").' '.\main\DesignUi::getCounter('', class: 'batch-item-count', attributes: ['data-batch-test' => 'accept-confirmed', 'data-batch-contains' => 'count', 'data-batch-only' => 'hide']).'</span>';
		$menu .= '</a>';

		$menu .= '<a data-ajax-submit="/selling/invoice:doUpdateCanceledCollection" data-batch-test="accept-canceled" data-batch-contains="post" data-batch-not-contains="hide" data-confirm="'.s("Annuler ces factures ?").'" class="batch-cancel batch-item">';
			$menu .= \Asset::icon('x');
			$menu .= '<span>'.s("Annuler").' '.\main\DesignUi::getCounter('', class: 'batch-item-count', attributes: ['data-batch-test' => 'accept-canceled', 'data-batch-contains' => 'count', 'data-batch-only' => 'hide']).'</span>';
		$menu .= '</a>';

		$danger = '<a data-ajax-submit="/selling/invoice:doDeleteCollection" data-batch-test="accept-delete" data-batch-only="post" data-batch-not-only="hide" data-confirm="'.s("Confirmer la suppression définitive de ces factures ?").'" class="batch-delete batch-item">';
			$danger .= \Asset::icon('trash');
			$danger .= '<span>'.s("Supprimer").'</span>';
		$danger .= '</a>';

		return \util\BatchUi::group('batch-invoice', $menu, $danger, title: s("Pour les factures sélectionnées"));

	}

	public function createCustomer(\structure\Structure $eStructure): \Panel {

		$form = new \util\FormUi();

		$eInvoice = new Invoice([
			'structure' => $eStructure
		]);

		$h = $form->openAjax('/selling/invoice:createCollection', ['method' => 'get']);

			$h .= $form->group(
				s("Client"),
				$form->dynamicField($eInvoice, 'customer', function($d) {
					$d->attributes = [
						'data-autocomplete-select' => 'submit'
					];
				})
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-invoice-create',
			title: s("Facturer un client"),
			body: $h
		);

	}

	public function create(Invoice $eInvoice, Sale $eSale, \Collection $cInvoiceDeposit): \Panel {

		$eInvoice->expects(['lastDate']);
		
		$body = $this->getGenerateBody(
			$eInvoice,
			'/selling/invoice:doCreate',
			function(\util\FormUi $form) use($eInvoice, $eSale, $cInvoiceDeposit) {

				$sale = \selling\SaleUi::link($eSale);
				if($cInvoiceDeposit->empty()) {
					$sale .= ' <a href="/selling/invoice:createCollection?customer='.$eSale['customer']['id'].'&sale='.$eSale['id'].'" class="ml-1">'.s("Ajouter d'autres ventes").'</a>';
				}

				$h = '';

				if($eSale['isCreditNoteWithoutOrigin'] ?? FALSE) {

					$warning = $eSale['duplicateOf']->notEmpty() ?
						s("La vente que cet avoir corrige n'a pas encore été facturée. Facturez-la d'abord, ou facturez les deux ventes ensemble.") :
						s("Cet avoir n'a pas été créé depuis la vente d'origine avec « Créer un avoir », il ne désigne donc aucune facture.");

					$h .= \main\DesignUi::getAccentCard(
						'warning',
						NULL,
						s("Cet avoir ne pourra pas être envoyé sur une plateforme agréée"),
						$warning
					);

				}

				$h .= $form->group(
					s("Vente"),
					$sale
				);

				if($eSale['cInvoiceCorrected']->notEmpty()) {
					$h .= $form->group(
						s("Facture corrigée"),
						$this->getCorrectedLinks($eSale['cInvoiceCorrected'])
					);
				}

				$h .= $form->group(
					s("Montant de la vente"),
					\util\TextUi::money($eSale['priceIncludingVat']).' '.($eSale['hasVat'] ? ' '.\selling\SaleUi::getTaxes(Sale::INCLUDING) : '')
				);

				if($cInvoiceDeposit->notEmpty()) {

					$h .= $form->group(
						s("Acomptes"),
						$this->getDepositsBlock($cInvoiceDeposit)
					);

					$h .= $form->group(
						s("Montant net à facturer"),
						\util\TextUi::money($eSale['priceIncludingVat'] - $eSale['paymentDepositAmount']).' '.($eSale['hasVat'] ? ' '.\selling\SaleUi::getTaxes(Sale::INCLUDING) : '')
					);

				}

				$h .= '<div class="hide">'.$form->inputCheckbox('sales[]', $eSale['id'], ['checked' => TRUE]).'</div>';


				return $h;

			},
			updateCustomer: FALSE,
			creditNote: $eSale->isCreditNote(),
			eElementIn: $eSale->isCreditNote() ? $eSale : $eInvoice['customer']
		);

		return new \Panel(
			id: 'panel-invoice-create',
			title: $eSale->isCreditNote() ? s("Créer une facture d'avoir") : s("Créer une facture pour une vente"),
			body: $body
		);

	}

	/** Les factures qu'un avoir corrige, par leur numéro, qui mène à chacune. */
	protected function getCorrectedLinks(\Collection $cInvoice): string {

		return implode(' ', $cInvoice->makeArray(fn(Invoice $eInvoice) => self::link($eInvoice)));

	}

	public function createDeposit(Invoice $eInvoice, Sale $eSale): \Panel {

		$ePayment = $eInvoice['depositPayment'];

		$form = new \util\FormUi();

		$h = $form->openAjax('/selling/invoice:doCreateDeposit');

			$h .= $form->hidden('payment', $eInvoice['depositPayment']);

			$h .= $form->group(
				s("Client"),
				encode($eInvoice['customer']->getName())
			);

			$h .= $form->group(
				s("Vente"),
				\selling\SaleUi::link($eSale)
			);

			$h .= '<br/>';
			$h .= '<h3>'.s("Paiement d'acompte à facturer").'</h3>';

			$h .= '<div class="util-block">';

				$h .= $form->group(
					s("Mode de règlement"),
					encode($ePayment['methodName'])
				);

				$h .= $form->group(
					s("Montant réglé"),
					\util\TextUi::money($ePayment['amountIncludingVat'])
				);

				$h .= $form->group(
					s("Date du paiement"),
					\util\DateUi::numeric($ePayment['paidAt'])
				);

			$h.= '</div>';

			$h .= '<div id="invoice-dates">';

				$h .= $form->dynamicGroup($eInvoice, 'date*');
				$h .= $this->getElectronicAddressesFieldset($form, $eInvoice);

				$h .= $this->getStatusField($form, $eInvoice);

			$h .= '</div>';

			$h .= '<div id="invoice-customize" class="hide">';
				$h .= $this->getCustomizeFields($form, $eInvoice, ['header', 'footer'], $eSale);
			$h .= '</div>';


			$h .= $form->group(
				content: '<div class="flex-justify-space-between">'.$form->submit(s("Générer la facture"), ['data-waiter' => s("Création en cours")]).'<a onclick="Invoice.customize(this)" class="btn btn-outline-primary">'.s("Personnaliser avant de générer").'</a></div>'
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-invoice-create',
			title: s("Créer une facture d'acompte"),
			body: $h
		);

	}

	public function createCollection(Invoice $eInvoice, \Collection $cSaleSelected, \Collection $cSaleMore, int $since): \Panel {

		$eInvoice->expects(['lastDate']);

		$body = $this->getGenerateBody(
			$eInvoice,
			'/selling/invoice:doCreate',
			function(\util\FormUi $form) use($cSaleSelected, $cSaleMore, $since) {

				$sales = '<div id="invoice-create-sales" onrender="Invoice.checkSales()">';

				if($cSaleSelected->notEmpty()) {

					$sales .= $form->group(
						s("Ventes de la facture"),
						$this->getSales($form, $cSaleSelected, TRUE)
					);

				} else {

					$content = '<div class="invoice-create-search">';
						$content .= $form->inputGroup(
							$form->addon(s("Ventes de moins de")).
							$form->number('since', $since, ['onkeypress' => 'return event.keyCode != 13;']).
							$form->unit(s("jours")).
							$form->button(\Asset::icon('search'), ['class' => 'btn btn-only-icon btn-primary', 'onclick' => 'Sale.submitInvoiceSearch(this)'])
						);
					$content .= '</div>';

					$sales .= $form->group(
						s("Sélectionner les ventes"),
						$content
					);

				}

				$content = '';
				$labelAfter = '';

				if(
					$cSaleMore->notEmpty() or
					$cSaleSelected->notEmpty()
				) {
					$badge = '<span class="badge '.SaleUi::getStatusTint(Sale::DELIVERED).' badge-dot">';

					// La souscription d'un abonnement est Livré en base et dit Souscrit (`SaleUi::getPreparationStatusLabel()`)
					if($cSaleMore->find(fn(Sale $eSale) => $eSale->isPassSubscription())->notEmpty()) {
						$labelAfter = \util\FormUi::info(s("Vous pouvez intégrer dans une même facture les ventes du même mois avec le même régime de TVA, marquées comme <span>Livré</span> ou <span>Souscrit</span>, ou réglées en entier avant leur livraison.", ['span' => $badge]));
					} else {
						$labelAfter = \util\FormUi::info(s("Vous pouvez intégrer dans une même facture les ventes du même mois avec le même régime de TVA, marquées comme <span>Livré</span> ou réglées en entier avant leur livraison.", ['span' => $badge]));
					}
				}

				if($cSaleMore->notEmpty()) {
					$content .= $this->getSales($form, $cSaleMore, FALSE);
				} else if($cSaleSelected->notEmpty()) {
					$content .= '<div class="util-empty">'.s("Il n'y a aucune autre vente qui puisse être ajouté à cette facture pour ce client.").'</div>';
				} else {
					$content .= '<div class="util-empty">'.s("Ce client n'a aucune vente de moins de {value} jours à facturer. Vous pouvez facturer une vente marquée comme <span>Livré</span>, ou réglée en entier avant sa livraison.", ['value' => $since, 'span' => '<span class="badge '.SaleUi::getStatusTint(Sale::DELIVERED).' badge-dot">']).'</div>';
				}

				$sales .= $form->group(
					($cSaleSelected->notEmpty() ? s("Ajouter d'autres ventes") : s("Ventes à facturer")).$labelAfter,
					$content
				);

				$sales .= '</div>';

				return $sales;

			},
			eElementIn: $eInvoice['eInvoiceCanceled'] ?? $eInvoice['customer']
		);

		return new \Panel(
			id: 'panel-invoice-create',
			title: s("Facturer un client"),
			body: $body
		);

	}

	public function selectMonth(\structure\Structure $eStructure, \Collection $cCustomerGroup): \Panel {

		$form = new \util\FormUi();

		$h = '';

		$h .= $form->openAjax('/selling/invoice:createMonthly', ['method' => 'get']);

			$h .= $form->hidden('structure', $eStructure);

			$h .= $form->group(
				s("Pour les ventes de quel mois voulez-vous générer les factures ?"),
				content: $form->month('month', date('Y-m', \Clock::shift('first day of last month')))
			);

			$h .= $form->group(
				s("Pour quelles ventes ?"),
				content: $form->select('type', $this->getSelectType($cCustomerGroup), attributes: ['placeholder' => s("Toutes les ventes"), 'group' => TRUE])
			);

			$h .= $form->group(
				content: $form->submit(s("Valider"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-invoice-create-collection',
			title: s("Générer les factures d'un mois de ventes"),
			body: $h
		);

	}

	public function createMonthly(\structure\Structure $eStructure, ?string $month, ?string $type, Invoice $eInvoice, \Collection $cSale, \Collection $cCustomerGroup, \amap\Contract $eContract = new \amap\Contract(), array $period = []): \Panel {

		$eInvoice->expects(['lastDate', 'hasCustomerElectronicInvoicing', 'hasCustomerElectronicInvoicingWithoutAddress']);

		$form = new \util\FormUi();

		$h = $this->getHelp($eStructure);

		$h .= $form->openAjax('/selling/invoice:doCreateMonthly');

			$h .= '<div class="util-block-info">';
				if($eContract->empty()) {
					$h .= '<p>'.s("Vous pouvez facturer mensuellement les ventes du mois marquées comme <span>Livré</span> et qui n'ont pas été réglées.<br/>Elles sont regroupées par régime de TVA.", ['span' => '<span class="badge '.SaleUi::getStatusTint(Sale::DELIVERED).' badge-dot">']).'</p>';
				} else {
					$h .= '<p>'.s("Vous pouvez facturer les ventes marquées comme <span>Livré</span> et non réglées des adhérents qui règlent ce contrat par facture.<br/>Elles sont regroupées par régime de TVA.", ['span' => '<span class="badge '.SaleUi::getStatusTint(Sale::DELIVERED).' badge-dot">']).'</p>';
				}
			$h .= '</div>';

			if(
				$eInvoice['hasCustomerElectronicInvoicingWithoutAddress'] or
				($eInvoice['hasCustomerElectronicInvoicing'] and $eInvoice['structureElectronicAddress'] === NULL)
			) {
				$h .= $this->getMonthlyElectronicInvoicing($eStructure, $eInvoice);
			}

			$h .= $form->hidden('structure', $eStructure);

			if($eContract->empty()) {

				$h .= $form->group(
					s("Mois"),
					$form->text(value: mb_ucfirst(\util\DateUi::textual($month, \util\DateUi::MONTH_YEAR)), attributes: ['disabled'])
				);

			} else {

				$h .= $form->group(
					s("Période"),
					\amap\ContractUi::getInvoicePeriod($period)
				);

			}

			if($type !== NULL) {

				$h .= $form->group(
					s("Clients"),
					$form->select(NULL, $this->getSelectType($cCustomerGroup), $type, ['disabled', 'group' => TRUE])
				);

			}

			if($cSale->notEmpty()) {

				$h .= $form->group(
					s("Clients à facturer"),
					self::getCustomers($form, $eStructure, $cSale, $eInvoice)
				);

				$h .= '<div id="invoice-sales-required">';
					$h .= '<div id="invoice-dates">';
						$h .= $form->dynamicGroup($eInvoice, 'date*');
						$h .= $form->dynamicGroup($eInvoice, 'dueDate');
					$h .= '</div>';

					$h .= $this->getStatusField($form, $eInvoice);

					$h .= '<div id="invoice-customize" class="hide">';
						$h .= $this->getCustomizeFields($form, $eInvoice, ['paymentCondition', 'header', 'footer'], $eStructure);
					$h .= '</div>';


					$h .= $form->group(
						content: '<div class="flex-justify-space-between">'.$form->submit(s("Générer les factures")).'<a onclick="Invoice.customize(this)" class="btn btn-outline-primary">'.s("Personnaliser avant de générer").'</a></div>'
					);
				$h .= '</div>';

			} else {

				$h .= $form->group(
					content: '<p class="util-empty">'.($eContract->empty() ? s("Aucune vente n'est éligible à la facturation pour ce mois.") : s("Aucune vente n'est éligible à la facturation pour cette période.")).'</p>'
				);

			}

		$h .= $form->close();

		return new \Panel(
			id: 'panel-invoice-create-collection',
			back: $eContract->empty() ? '/selling/invoice:createMonthly?structure='.$eStructure['id'] : NULL,
			title: $eContract->empty() ? s("Générer les factures d'un mois de ventes") : s("Facturer {value}", encode($eContract['name'])),
			body: $h
		);

	}

	public function getDepositsBlock(\Collection $cInvoiceDeposit): string {

		$h = '<div class="util-block invoice-deposit">';

		foreach($cInvoiceDeposit as $eInvoiceDeposit) {

			$ePayment = $eInvoiceDeposit['cPayment']->first();

			$h .= '<div>';
				$h .= '<a href="'.InvoiceUi::url($eInvoiceDeposit).'" class="btn btn-xs btn-outline-primary mr-1">'.$eInvoiceDeposit['number'].'</a>';
				$h .= s("{method} de {amount} payé le {date}", ['method' => encode($ePayment['methodName']), 'amount' => \util\TextUi::money($ePayment['amountIncludingVat']), 'date' => \util\DateUi::numeric($ePayment['paidAt'])]);
			$h .= '</div>';

		}

		$h .= '</div>';
		
		return $h;
		
	}

	protected function getSelectType(\Collection $cCustomerGroup): array {

		$values = [
			[
				'label' => s("Une partie des ventes"),
				'values' => [
					Customer::PRO => s("Ventes aux clients professionnels"),
					Customer::PRIVATE => s("Ventes aux clients particuliers"),
					\payment\MethodLib::TRANSFER => s("Ventes non payées par virement bancaire"),
				]
			]
		];

		if($cCustomerGroup->notEmpty()) {

			$list = [];
			foreach($cCustomerGroup as $eCustomerGroup) {
				$list[] = [
					'value' => $eCustomerGroup['id'],
					'label' => $eCustomerGroup['name'],
					'attributes' => ['style' => 'color: '.$eCustomerGroup['color']]
				];
			}

			$values[] = [
				'label' => s("Les ventes d'un groupe de clients"),
				'values' => $list
			];

		}

		return $values;

	}

	protected function getMonthlyElectronicInvoicing(\structure\Structure $eStructure, Invoice $eInvoice): string {

		$link = ['link' => '<a href="'.\structure\StructureUi::urlSettingsInvoicing($eStructure).'">'];

		$h = '<div class="util-block-info">';
			$h .= \Asset::image('main', 'facturation-electronique-logo.png', ['class' => 'util-block-icon']);
			$h .= '<h4>'.s("Facturation électronique").'</h4>';
			$h .= '<p>'.s("À partir du 01/09/2027, les factures à destination des professionnels doivent être transmises via votre plateforme agréée : votre adresse de facturation électronique et celle de votre client devront être renseignées à cette date.").'</p>';
			if($eInvoice['structureElectronicAddress'] === NULL) {
				$h .= '<p>'.s("Vous n'avez pas encore d'adresse de facturation électronique (<link>configurer</link>).", $link).'</p>';
			} else {
				$h .= '<p>'.s("Pour rappel, votre adresse de facturation électronique est : {value} (<link>modifier</link>)", $link + ['value' => '<b>'.encode($eInvoice['structureElectronicAddress']).'</b>']).'</p>';
			}
		$h .= '</div>';

		return $h;

	}

	protected function getCustomers(\util\FormUi $form, \structure\Structure $eStructure, \Collection $cSale, Invoice $eInvoice): string {

		$hasElectronicInvoicing = $eInvoice['hasCustomerElectronicInvoicing'];
		$blockElectronicInvoicing = (Invoice::isElectronicAddressMandatory() and $eInvoice['structureElectronicAddress'] === NULL);

		$h = '<table class="tr-bordered">';
			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>';
						$h .= '<input type="checkbox" '.attr('onclick', 'CheckboxField.all(this.firstParent(\'form\'), this.checked, \'[name^="sales"]\')').'"/>';
					$h .= '</th>';
					if($hasElectronicInvoicing) {
						$h .= '<th></th>';
					}
					$h .= '<th>'.s("Client").'</th>';
					$h .= '<th></th>';
					$h .= '<th class="text-end">';
						$h .= s("Montant");
					$h .= '</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

			foreach($cSale as $eSale) {

				$eCustomer = $eSale['customer'];

				$errors = array_merge($eCustomer->getInvoiceErrors(), $eCustomer->getElectronicInvoiceErrors($eStructure));

				if($blockElectronicInvoicing and $eCustomer->isElectronicInvoicing($eStructure)) {
					$errors[] = 'selling\\Invoice::structureElectronicAddress.empty';
				}

				$h .= '<tr>';
					$h .= '<td class="td-min-content">';
						if($errors === []) {
							$h .= $form->inputCheckbox('sales[]', $eSale['list']);
						}
					$h .= '</td>';
					if($hasElectronicInvoicing) {
						$h .= '<td class="td-min-content">';
							if($eCustomer->isElectronicInvoicing($eStructure)) {
								$h .= $this->getCustomerElectronicAddressStatus($eCustomer);
							}
						$h .= '</td>';
					}
					$h .= '<td>';
						$h .= CustomerUi::link($eSale['customer'], newTab: TRUE);
						if($errors) {
							$h .= '<ul>';
								foreach($errors as $error) {
									$h .= '<li>'.\util\TextUi::error($error, [$eCustomer]).'</li>';
								}
							$h .= '</ul>';
						}
					$h .= '</td>';
					$h .= '<td class="text-end">';
						$h .= '<a href="'.\structure\StructureUi::urlSellingSales($eStructure, \structure\Member::SALE).'?ids='.$eSale['list'].'" class="btn btn-sm btn-outline-primary" target="_blank">';
							$h .= match($eSale['profile']) {
								Sale::SALE => p("{value} vente", "{value} ventes", $eSale['number']),
								Sale::PURCHASE => p("{value} achat", "{value} achats", $eSale['number']),
							};
						$h .= '</a>';
					$h .= '</td>';
					$h .= '<td class="text-end">';
					$h .= SaleUi::getTotal($eSale);
					$h .= '</td>';
				$h .= '</tr>';
			}
			$h .= '</tbody>';
		$h .= '</table>';

		return $h;

	}

	protected function getCustomerElectronicAddressStatus(Customer $eCustomer): string {

		$h = '<a href="/selling/customer:update?id='.$eCustomer['id'].'#customer-electronic-address" target="_blank" class="btn btn-sm btn-outline-muted">';
			if($eCustomer['electronicAddress'] === NULL) {
				$h .= '<span class="btn-status">'.\Asset::icon('gear-fill').'</span>';
			} else {
				$h .= '<span class="btn-status">'.\Asset::icon('check-lg', ['class' => 'color-success']).'</span>';
			}
			$h .= \Asset::image('main', 'facturation-electronique-logo.png', ['style' => 'height: 1rem;']);
		$h .= '</a>';

		return $h;

	}

	public function regenerate(Invoice $eInvoice): \Panel {

		$body = $this->getGenerateBody(
			$eInvoice,
			'/selling/invoice:doRegenerate',
			creditNote: $eInvoice->isCreditNote()
		);

		return new \Panel(
			id: 'panel-invoice-regenerate',
			title: s("Modifier une facture"),
			body: $body
		);

	}

	/**
	 * Les champs qui personnalisent une facture : le brouillon d'une facture neuve se range sous ce qui la contient
	 */
	protected function getCustomizeFields(\util\FormUi $form, Invoice $eInvoice, array $properties, \Element $eElementIn): string {

		$draftIn = function(\PropertyDescriber $d) use($eElementIn) {
			$d->options = ['draftIn' => $eElementIn] + ($d->options ?? []);
		};

		return $form->dynamicGroups($eInvoice, $properties, array_fill_keys($properties, $draftIn));

	}

	/**
	 * L'échéance est demandée à la création, où `Invoice::properties()` (étape `dueDate.credit`) la refuse vide dès que
	 * les ventes totalisent un montant positif, et reste facultative sur une facture d'avoir (`$creditNote`), vide tant
	 * qu'on ne la saisit pas.
	 * Le brouillon des conditions de paiement d'une facture neuve se range sous `$eElementIn` : sous le client, il passe
	 * d'une de ses factures à l'autre, et un avoir créé depuis sa vente ou une facture recréée ont le leur.
	 */
	public function getGenerateBody(Invoice $eInvoice, string $page, ?\Closure $sales = NULL, bool $updateCustomer = TRUE, bool $creditNote = FALSE, \Element $eElementIn = new \AnonymousElement()): string {

		$eInvoice->expects(['customer', 'structure']);

		$form = new \util\FormUi();

		$h = $this->getHelp($eInvoice['structure']);

		$h .= $form->openAjax($page);

			$h .= $form->hidden('origin', GET('origin'));
			$h .= $form->hidden('customer', $eInvoice['customer']['id']);

			$content = encode($eInvoice['customer']->getName());

			if(
				$updateCustomer and
				$eInvoice->exists() === FALSE
			) {
				$content .= '<a href="/selling/invoice:createCollection?structure='.$eInvoice['structure']['id'].'" class="btn btn-sm btn-outline-primary ml-1">'.s("Changer").'</a>';
			}

			$h .= $form->group(
				s("Client"),
				$content
			);

			if($eInvoice->exists()) {

				$h .= $form->group(
					s("Facture"),
					self::link($eInvoice, newTab: TRUE)
				);

				$h .= $form->hidden('id', $eInvoice);

			}

			if($sales !== NULL) {

				$h .= $sales($form);

			}

			$h .= '<div id="invoice-sales-required">';

				$h .= '<div id="invoice-dates">';

					if($eInvoice->exists()) {

						$h .= $form->group(
							self::p('date')->label,
							\util\DateUi::numeric($eInvoice['date'])
						);

						// N'est pas pris en compte à l'édition, juste présent pour les routines JS de dueDate
						$h .= $form->hidden('date', $eInvoice['date']);

					} else {
						$h .= $form->dynamicGroup($eInvoice, 'date*');
					}

					if($creditNote) {

						// Une facture d'avoir n'a d'échéance que celle qu'on lui donne, sans le délai de la configuration, et peut
						// rester sans (décidé le 2026-11-30)
						$h .= $form->dynamicGroup($eInvoice, 'dueDate', function(\PropertyDescriber $d) use($eInvoice) {

							$d->required = FALSE;

							if($eInvoice->exists() === FALSE) {
								$d->labelAfter = NULL;
								$d->default = NULL;
								$d->attributes = [];
							}

						});

					} else {

						$h .= $form->dynamicGroup($eInvoice, $eInvoice->exists() ? 'dueDate' : 'dueDate*');

						// Le script passe à 1 quand l'échéance est saisie : une sélection qui fait un avoir ne garde que celle-là
						if($eInvoice->exists() === FALSE) {
							$h .= $form->hidden('dueDateEntered', '0');
						}

					}

					if($eInvoice->exists() === FALSE) {
						$h .= $this->getElectronicAddressesFieldset($form, $eInvoice);
						$h .= $this->getStatusField($form, $eInvoice);
					}

				$h .= '</div>';

				$h .= '<div id="invoice-customize" class="hide">';

					// Le script le passe à 1 quand le vendeur écrit les conditions d'un avoir : une sélection qui fait un avoir ne
					// garde que celles-là. Une facture recréée garde celles de la facture annulée
					if(
						$creditNote === FALSE and
						$eInvoice->exists() === FALSE and
						$eInvoice->offsetExists('eInvoiceCanceled') === FALSE
					) {
						$h .= $form->hidden('paymentConditionEntered', '0');
					}

					$h .= $form->dynamicGroup($eInvoice, 'paymentCondition', function(\PropertyDescriber $d) use($creditNote, $eElementIn) {

						$d->options = ['draftIn' => $eElementIn, 'draftFields' => ['paymentConditionEntered']] + ($d->options ?? []);

						if($creditNote) {
							$d->placeholder = s("Ex. : Remboursement par virement.");
							$d->after = \util\FormUi::info(s("Indiquez ici comment vous remboursez ou déduisez cet avoir."));
						}

					});

					$h .= $this->getCustomizeFields($form, $eInvoice, ['header', 'footer'], $eInvoice['customer']);

				$h .= '</div>';


				$h .= $form->group(
					content: '<div class="flex-justify-space-between">'.$form->submit(s("Générer la facture"), ['data-waiter' => s("Création en cours")]).'<a onclick="Invoice.customize(this)" class="btn btn-outline-primary">'.s("Personnaliser avant de générer").'</a></div>'
				);

			$h .= '</div>';

		$h .= $form->close();

		return $h;

	}

	protected function getElectronicAddressesFieldset(\util\FormUi $form, Invoice $eInvoice): string {

		$properties = $eInvoice->getElectronicAddressProperties();

		if($properties === []) {
			return '';
		}

		if(Invoice::isElectronicAddressMandatory()) {

			$h = $form->dynamicGroups($eInvoice, array_map(fn($property) => $property.'*', $properties), $this->getElectronicAddressesDescriber($eInvoice, '*'));

		} else {

			$h = \util\FormUi::info(s("À partir du 01/09/2027, les factures à destination des professionnels devront obligatoirement être transmises par voie électronique (<link>plus d'informations</link>).", ['link' => '<a href="https://www.economie.gouv.fr/tout-savoir-sur-la-facturation-electronique-pour-les-entreprises" target="_blank">']));
			$h .= $form->dynamicGroups($eInvoice, $properties, $this->getElectronicAddressesDescriber($eInvoice, ''));

		}

		return $form->rubricFieldset(s("Facturation électronique"), $h);

	}

	protected function getElectronicAddressesDescriber(Invoice $eInvoice, string $suffix): array {

		return [
			'customerElectronicAddress'.$suffix => function(\PropertyDescriber $d) use($eInvoice) {

				$d->default = fn() => $eInvoice->getCustomerElectronicAddress();

			},
			'structureElectronicAddress'.$suffix => function(\PropertyDescriber $d) use($eInvoice) {

				$eStructure = $eInvoice['structure'];

				$addressDefault = $eInvoice->getStructureElectronicAddress(FALSE);

				if($eStructure->conf(\structure\Feature::class)['hasPdp']) {

					\invoicing\PlatformUi::query($d);

					$d->wrapper = 'structureElectronicAddress';
					$d->attributes['data-invoice-structure-electronic-address'] = TRUE;

					$d->autocompleteDefault = function() use($addressDefault) {
						return $addressDefault;
					};

					if(
						empty($addressDefault) or
						(is_string($addressDefault) and $addressDefault !== $eInvoice['structureElectronicAddress'])
					) {
						$d->after = \util\FormUi::info(s("La connexion à {pdp} a été perdue. <link>Reconnectez-vous</link> dès maintenant !", ['pdp' => \invoicing\PlatformUi::name(), 'link' => '<a href="'.\structure\StructureUi::urlSettingsInvoicing($eStructure).'">']));
					}

					return;
				}

				$d->field = 'default';
				$d->default = fn() => $addressDefault;

			}
		];

	}

	protected function getHelp(\structure\Structure $eStructure): string {

		$h = '';

		if($eStructure->conf(\structure\Feature::class)['hasInvoices'] === FALSE) {

			$h .= '<div class="util-block-info">';
				$h .= '<p>'.s("Vous voulez tout savoir de la facturation avec {siteName} avant de générer votre première facture ?").'</p>';
				$h .= \learning\HelpUi::getButton(\learning\HelpUi::url('facturation-creer'), blank: TRUE);
			$h .= '</div>';

		}

		return $h;

	}

	protected function getStatusField(\util\FormUi $form, Invoice $eInvoice): string {

		$confirmed = '<span class="btn btn-sm invoice-status-'.Invoice::GENERATED.'-button">'.s("Oui, générer la facture").'</span>';
		$confirmed .= '<ul class="mt-1">';

			switch($eInvoice['profile']) {

				case Invoice::FINAL :
					$confirmed .= '<li>'.s("Un numéro sera attribué à la facture").'</li>';
					$confirmed .= '<li>'.s("La facture ne pourra pas être modifiée ni supprimée").'</li>';
					break;

				case Invoice::DEPOSIT :
					$confirmed .= '<li>'.s("Un numéro sera attribué à la facture d'acompte").'</li>';
					$confirmed .= '<li>'.s("La facture d'acompte ne pourra pas être modifiée ni supprimée").'</li>';
					$confirmed .= '<li>'.s("La facture d'acompte sera déduite de la facture finale pour cette vente").'</li>';
					break;

			}

		$confirmed .= '</ul>';

		$draft = '<span class="btn btn-sm invoice-status-'.Invoice::DRAFT.'-button">'.s("Non, créer un proforma").'</span>';
		$draft .= '<ul class="mt-1">';
			$draft .= '<li>'.s("La facture ne se verra pas attribuer de numéro").'</li>';
			$draft .= '<li>'.s("Elle pourra toujours être modifiée ou supprimée").'</li>';
			$draft .= '<li>'.s("Elle n'aura pas de valeur légale").'</li>';
		$draft .= '</ul>';

		return $form->group(
			s("Générer la facture immédiatement"),
			$form->radios('status', [
				Invoice::CONFIRMED => $confirmed,
				Invoice::DRAFT => $draft,
			], Invoice::CONFIRMED, attributes: ['required' => TRUE])
		);

	}

	/**
	 * Les ventes à cocher, par mois. Au téléphone, chaque vente est une carte : la case en tête, la vente et son montant
	 * sur la première rangée, la date, l'état et le règlement dessous.
	 */
	protected function getSales(\util\FormUi $form, \Collection $cSale, bool $checked): string {

		$h = '<table class="tr-bordered util-table-stack util-list-cards invoice-create-sales-table">';

			$h .=  '<thead>';
				$h .=  '<tr>';

					$h .= '<th></th>';

					$h .= '<th></th>';
					$h .= '<th>'.s("Date").'</th>';
					$h .= '<th>'.s("État").'</th>';
					$h .= '<th>'.s("Règlement").'</th>';
					$h .= '<th class="text-end">'.s("Montant").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';
			$h .=  '<tbody>';

		$selectedMonth = NULL;

		foreach($cSale as $eSale) {

			$currentMonth = substr($eSale['deliveredAt'], 0, 7);

			if($currentMonth !== $selectedMonth) {

				$h .=  '</tbody>';
				$h .=  '<tbody>';

					$h .= '<tr class="tr-title invoice-create-sales-month">';

						$h .= '<th>';
							if($checked === FALSE) {
								$h .= '<input type="checkbox" '.attr('onclick', 'CheckboxField.all(this.firstParent(\'tbody\'), this.checked, \'[data-invoice-checked="0"]\', () => Invoice.checkSales())').'"/>';
							}
						$h .= '</th>';
						$h .= '<td colspan="5">';
							$h .= mb_ucfirst(\util\DateUi::textual($eSale['deliveredAt'], \util\DateUi::MONTH_YEAR));
						$h .= '</td>';
					$h .= '</tr>';

				$selectedMonth = $currentMonth;

			}

			$h .= '<tr class="util-table-stack-lead" data-profile="'.$eSale['profile'].'" data-vat="'.(int)$eSale['hasVat'].'" data-taxes="'.$eSale['taxes'].'" data-month="'.substr($eSale['deliveredAt'], 0, 7).'" data-payment-status="'.$eSale->hasSuccessfulPayment().'" data-preparation-status="'.$eSale['preparationStatus'].'" data-price-excluding-vat="'.$eSale['priceExcludingVat'].'">';

				$h .= '<td class="td-min-content td-checkbox">'.$form->inputCheckbox('sales[]', $eSale['id'], ['checked' => $checked, 'data-invoice-checked' => (int)$checked]).'</td>';
				$h .= '<td class="td-min-content text-center util-list-subject">';
					$h .= SaleUi::link($eSale, newTab: TRUE, content: 'name', size: 'btn-xs');
				$h .= '</td>';
				$h .= '<td>'.\util\DateUi::numeric($eSale['deliveredAt']).'</td>';
				$h .= '<td><span class="badge '.SaleUi::getStatusTint($eSale['preparationStatus']).' badge-dot">'.SaleUi::getPreparationStatusLabel($eSale).'</span></td>';
				$h .= '<td>';
					if($eSale->isPurchase() === FALSE) {
						$h .= \payment\PaymentTransactionUi::getPaymentMethodName($eSale);
						$h .= ' '.\payment\PaymentTransactionUi::getPaymentStatusBadge($eSale, withOverpaid: TRUE);
					}
				$h .= '</td>';
				$h .= '<td class="text-end util-table-stack-action util-table-stack-action-text">';
				$h .= SaleUi::getTotal($eSale);
				$h .= '</td>';
			$h .= '</tr>';
		}

			$h .=  '</tbody>';
		$h .= '</table>';

		return $h;
		
	}

	/**
	 * @param ?float $paymentNext Pour la finale d'une souscription, le montant de l'échéance due (`\pass\PaymentLib::getNext()`).
	 * @param bool $paymentNew Le panneau s'ouvre sur une ligne neuve à Payé (« Noter le règlement » de la fiche d'un abonnement).
	 * @param \pass\Payment $ePassPayment L'échéance que ce geste note, qui donne son titre au panneau.
	 */
	public function updatePayment(Invoice $eInvoice, \Collection $cInvoiceDeposit, ?float $paymentNext = NULL, bool $paymentNew = FALSE, \pass\Payment $ePassPayment = new \pass\Payment()): \Panel {

		$h = \payment\OnlineRefundUi::getCreditNoteCards($eInvoice);

		if($eInvoice->acceptPaymentLink() and $eInvoice['cLink']->count() > 0) {
			$h .= new \payment\LinkUi()->showExistingPaymentLinksBlock($eInvoice['cLink']);
		}

		if($eInvoice['nSuggestion'] > 0) {

			$h .= '<div class="util-block-info mb-2">';
				$h .= \Asset::icon('fire', ['class' => 'util-block-icon']);
				$h .= '<h4>'.s("Un rapprochement bancaire a été trouvé !").'</h4>';
				$h .= '<a class="btn btn-secondary" href="'.\preaccounting\ReconciliateUi::url('invoice', eStructure: $eInvoice['structure']).'">'.s("Voir les suggestions de rapprochement").'</a>';
			$h .= '</div>';

		}

		if($eInvoice->isPaymentOnline(\payment\Payment::FAILED)) {
			$h .= new \payment\PaymentTransactionUi()->getOnlinePayment($eInvoice);
		} else {
			$h .= new \payment\PaymentTransactionUi()->getPaymentForm($eInvoice, $cInvoiceDeposit, $paymentNext, new: $paymentNew, ePassPayment: $ePassPayment);
		}

		return new \Panel(
			id: 'panel-invoice-update',
			title: $eInvoice['cPayment']->empty() ?
				s("Choisir le règlement") :
				s("Changer le règlement"),
			body: $h
		);

	}

	public function updateComment(Invoice $eInvoice): \Panel {

		$form = new \util\FormUi();

		$h = '';

		$h .= $form->openAjax('/selling/invoice:doUpdateComment');

			$h .= $form->hidden('id', $eInvoice['id']);
			$h .= $form->dynamicGroup($eInvoice, 'comment');

			$h .= $form->group(
				content: $form->submit(s("Enregistrer"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-invoice-update',
			title: $eInvoice['comment'] === NULL ?
				s("Ajouter un commentaire interne") :
				s("Modifier le commentaire"),
			body: $h
		);

	}

	/**
	 * Ce que le panneau de la facture électronique montre de la facture avant ses adresses : la fiche de sa page.
	 */
	public function getSummaryForInvoicing(Invoice $eInvoice): string {

		return $this->getRecord($eInvoice, forInvoicing: TRUE);

	}

	/**
	 * Le panneau des adresses de facturation électronique : il prépare celles qui manquent, ou, pour une facture
	 * qui peut partir (`$for` à `send`), les montre toutes deux avant de l'envoyer sur la plateforme agréée.
	 */
	public function electronicAddressesForm(Invoice $eInvoice, string $for): \Panel {

		\Asset::js('thirdParty', 'address.js');

		$withCustomer = in_array('customerElectronicAddress', $eInvoice['electronicAddressesToConfigure']);
		$withStructure = in_array('structureElectronicAddress', $eInvoice['electronicAddressesToConfigure']);

		$h = '';

		if($for === 'download') {

			if($withCustomer and $withStructure) {

				$content = '<p>'.s("Certaines informations sont nécessaires pour la création d'une facture électronique : ");
					$content .= '<ul>';
						$content .= '<li>'.s("L'adresse de facturation électronique de votre client").'</li>';
						$content .= '<li>'.s("Votre adresse de facturation électronique").'</li>';
					$content .= '</ul>';
				$content .= '</p>';

			} else if($withCustomer) {
				$content = '<p>'.s("L'adresse de facturation électronique de votre client est nécessaire pour créer une facture électronique.").'</p>';
			} else {
				$content = '<p>'.s("Votre adresse de facturation électronique est nécessaire pour créer une facture électronique.").'</p>';
			}

			$h .= \main\DesignUi::getCallout('info', $content);

		}

		$h .= $this->getSummaryForInvoicing($eInvoice);

		if(OTF_DEMO) {
			$h .= '<div class="util-block-info">';
				$h .= '<h4>'.s("Ferme de démonstration").'</h4>';
				$h .= '<p>'.s("Pour que vos tests de facturation électronique fonctionnent, ne modifiez pas les valeurs pré-remplies").'</p>';
			$h .= '</div>';
		}

		$form = new \util\FormUi();

		$h .= $form->openAjax(match($for) {
			'send' => '/selling/invoice:doSendInvoicing',
			'download' => '/selling/invoice:doConfigureElectronicAddresses',
		});

			$h .= $form->hidden('id', $eInvoice['id']);

			$describer = $this->getElectronicAddressesDescriber($eInvoice, '*');

			if($withCustomer) {
				$h .= $form->dynamicGroup($eInvoice, 'customerElectronicAddress*', $describer['customerElectronicAddress*']);
			}

			if($withStructure) {

				$h .= $form->dynamicGroup($eInvoice, 'structureElectronicAddress*', $describer['structureElectronicAddress*']);

				if($eInvoice['structure']->conf(\structure\Feature::class)['hasPdp'] === FALSE) {

					$h .= $form->group(
						NULL,
						$form->checkbox('default[structure]', '1', [
							'callbackLabel' => fn($input) => $input.' '.s("Utiliser cette adresse de facturation électronique par défaut pour les prochaines factures"),
						]),
					);

				}

			}

			$h .= $form->group('', match($for) {
				'send' => $form->submit(s("Envoyer sur la plateforme agréée"), ['data-waiter' => s("Envoi en cours..."), 'data-confirm' => s("L'envoi d'une facture sur votre plateforme agréée est irrévocable. Confirmez-vous l'envoi ?")]),
				'download' => $form->submit(s("Enregistrer")),
			});
		$h .= $form->close();

		return new \Panel(
			id: 'panel-invoice-invoicing-prepare',
			title: match($for) {
				'send' => s("Envoyer ma facture électronique"),
				'download' => s("Préparer ma facture électronique"),
			},
			body: $h
		);

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Invoice::model()->describer($property, [
			'status' => s("État"),
			'date' => s("Date de facturation"),
			'dueDate' => s("Date d'échéance"),
			'paidAt' => s("Date de paiement"),
			'paymentCondition' => s("Conditions de paiement"),
			'header' => s("Texte personnalisé affiché en haut de facture"),
			'footer' => s("Texte personnalisé affiché en bas de facture"),
			'paymentStatus' => s("État du paiement"),
			'comment' => s("Commentaire interne"),
			'customerElectronicAddress' => s("Adresse de facturation électronique du client"),
			'structureElectronicAddress' => s("Votre adresse de facturation électronique"),
		]);

		switch($property) {

			case 'overpaidAllocation' :
				// Les mêmes issues que sur une vente, aux mêmes valeurs
				$d->values = SaleUi::p('overpaidAllocation')->values;
				break;

			case 'customer' :
				$d->autocompleteBody = function(\util\FormUi $form, Invoice $e) {
					$e->expects(['structure']);
					return [
						'structure' => $e['structure']['id'],
						'destination' => \selling\Customer::INDIVIDUAL
					];
				};
				new CustomerUi()->query($d);
				break;

			case 'status' :
				$d->values = [
					Invoice::DRAFT => s("Brouillon"),
					Invoice::CONFIRMED => s("Confirmé"),
					Invoice::GENERATED => s("Validé"),
					Invoice::CANCELED => s("Annulé"),
				];
				break;

			case 'date' :
				$d->labelAfter = fn(Invoice $e) => \util\FormUi::info($e['lastDate'] !== NULL ? s("Vous devez respecter la chronologie des dates de facturation dans l'édition de vos factures. Compte tenu des factures déjà générées, vous ne pouvez pas facturer antérieurement au {value}.", \util\DateUi::numeric($e['lastDate'])) : s("Vous devez respecter la chronologie des dates de facturation dans l'édition de vos factures. Dès lors que vous aurez généré une première facture, vous ne pourrez plus générer d'autres factures à une date antérieure."));
				break;

			case 'dueDate' :
				$d->labelAfter = function(Invoice $e) {

					if($e->exists()) {
						return '';
					}

					if($e['structure']->conf(Configuration::class)['invoiceDue'] === FALSE) {
						return \util\FormUi::info(s("Vous pouvez <link>définir une date d'échéance</link> par défaut.", ['link' => '<a href="/selling/configuration:updateDocuments?id='.$e['structure']['id'].'&tab=invoice" target="_blank">']));
					}

					$dueDays = $e['structure']->conf(Configuration::class)['invoiceDueDays'];
					$dueMonth = $e['structure']->conf(Configuration::class)['invoiceDueMonth'];

					$update = ' (<a href="/selling/configuration:updateDocuments?id='.$e['structure']['id'].'&tab=invoice" target="_blank">'.s("modifier").'</a>).';

					if($dueDays !== NULL and $dueMonth) {
						return \util\FormUi::info(p("La date d'échéance est calculée à la date de facturation + {value} jour fin de mois", "La date d'échéance est calculée à la date de facturation + {value} jours fin de mois", $dueDays).$update);
					} else if($dueDays !== NULL) {
						return \util\FormUi::info(p("La date d'échéance est calculée à la date de facturation + {value} jour", "La date d'échéance est calculée à la date de facturation + {value} jours", $dueDays).$update);
					} else if($dueMonth) {
						return \util\FormUi::info(s("La date d'échéance est calculée à la fin du mois de la date de facturation").$update);
					}

				};
				$d->default = function(Invoice $e) {

					if($e->exists()) {
						return $e['dueDate'];
					} else {

						$dueDays = $e['structure']->conf(Configuration::class)['invoiceDueDays'];
						$dueMonth = $e['structure']->conf(Configuration::class)['invoiceDueMonth'];

						if($dueDays === NULL and $dueMonth === NULL) {
							return NULL;
						}

						if($dueDays !== NULL) {
							$calculatedDate = date('Y-m-d', strtotime($e['date'].' + '.$dueDays.' days'));
						} else {
							$calculatedDate = $e['date'];
						}

						if($dueMonth) {
							$calculatedDate = substr($calculatedDate, 0, 8).date('t', strtotime($calculatedDate));
						}

						return $calculatedDate;

					}

				};
				$d->attributes = fn(\util\FormUi $form, Invoice $e) => [
					'data-due-days' => $e['structure']->conf(Configuration::class)['invoiceDueDays'] ?? '',
					'data-due-month' => (int)$e['structure']->conf(Configuration::class)['invoiceDueMonth'],
				];
				$d->required = TRUE;
				break;

			case 'paymentCondition' :
				$d->placeholder = s("Ex. : Paiement à réception de facture.");
				$d->after = \util\FormUi::info(s("Indiquez ici les conditions de paiement pour régler cette facture ou si cette facture est acquittée."));
				break;

			case 'paymentStatus' :
				$d->values = SaleUi::p('paymentStatus')->values;
				break;

			case 'customerElectronicAddress':
			case 'structureElectronicAddress':
				$d->prepend = \Asset::image('main', 'facturation-electronique-logo.png', ['style' => 'height: 1rem;']);
				break;

		}

		return $d;

	}

}
?>
