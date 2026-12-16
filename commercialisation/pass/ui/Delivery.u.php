<?php
namespace pass;

class DeliveryUi {

	public function __construct() {

		\Asset::css('pass', 'pass.css');
		// Le résumé de la liste de préparation, `item-day-summary`, est celui de la préparation des ventes du jour
		\Asset::css('selling', 'item.css');
		\Asset::js('pass', 'pass.js');

	}

	public static function urlDate(\structure\Structure $eStructure, string $date): string {
		return '/pass/delivery:date?structure='.$eStructure['id'].'&date='.$date;
	}

	// Les rangées Abonnement et Règlement de la page d'une vente d'abonnement (`SaleUi::getPresentation()`).
	public static function getSalePresentation(Delivery $eDelivery): string {

		$ePass = $eDelivery['pass'];

		$h = '<dt>'.s("Abonnement").'</dt>';
		$h .= '<dd>';
			$h .= '<a href="'.PassUi::url($ePass).'">'.encode($ePass['offer']['name']).'</a>';
			// Une livraison annulée n'a pas de rang, les autres se comptant sans elle (`DeliveryLib::getForSale()`)
			if($eDelivery['rank'] !== NULL) {
				$h .= '<div class="util-annotation">'.s("{rank} sur {total}", ['rank' => PassUi::getRank($eDelivery['rank']), 'total' => $eDelivery['ranksTotal']]).'</div>';
			}
		$h .= '</dd>';

		$h .= '<dt>'.s("Règlement").'</dt>';
		$h .= '<dd>'.self::getPaymentText($ePass).'</dd>';

		return $h;

	}

	// La rangée Abonnement de la commande d'une livraison, chez son client : son rang parmi les livraisons non annulées,
	// comme sur la carte de son espace client, aucun pour une livraison annulée, puis ce qui reste à livrer s'il en reste
	public static function getCustomerPresentation(Delivery $eDelivery): string {

		$left = $eDelivery['pass']['left'];

		if($eDelivery['rank'] === NULL) {
			$annotation = ($left > 0) ? p("Il vous reste {value} livraison", "Il vous reste {value} livraisons", $left) : '';
		} else {

			$annotation = s("{rank} sur {total}", ['rank' => PassUi::getRank($eDelivery['rank']), 'total' => $eDelivery['ranksTotal']]);

			if($left > 0) {
				$annotation .= ' · '.s("il vous en reste {value}", $left);
			}

		}

		return PassUi::getCustomerOfferLine($eDelivery['pass'], $annotation);

	}

	// Le règlement d'une vente de livraison dans la liste des ventes, qui est celui de la vente de souscription
	public static function getSalePayment(Pass $ePass): string {
		return '<div class="util-annotation">'.self::getPaymentText($ePass).'</div>';
	}

	// Ce que l'abonnement doit encore (`PaymentLib::fillSettledByPasses()`) : la vente d'un abonnement résilié et soldé
	// reste « Payée partiellement »
	private static function getPaymentText(Pass $ePass): string {

		return $ePass['isSettled'] ?
			s("Payé avec la vente {value}", \selling\SaleUi::link($ePass['sale'])) :
			s("À régler avec la vente {value}", \selling\SaleUi::link($ePass['sale']));

	}

	/**
	 * La liste de préparation d'une date, dans la forme de la page d'une facture (`\selling\InvoiceUi::view()`) : ce qu'il
	 * faut préparer en tout, puis une ligne par abonné, et à droite les gestes de la date. Une date du jour ou passée
	 * laisse marquer chaque livraison, ou toutes. Une offre qui a fermé la date le dit en tête, avec le geste qui la
	 * rouvre. `$owed` compte les abonnés du jour qui ont un reste dû.
	 */
	public function getDate(\structure\Structure $eStructure, string $date, bool $due, \Collection $cDelivery, array $products, int $creatable, bool $closable, \Collection $cOfferClosed, string $search, int $owed): \Panel {

		$closed = '';

		foreach($cOfferClosed as $eOffer) {
			$closed .= self::getClosedBlock($eStructure, $eOffer, $date, $cDelivery->find(fn(Delivery $e) => $e['pass']['offer']->is($eOffer))->count());
		}

		if($cDelivery->empty() and $cOfferClosed->notEmpty()) {

			return new \Panel(
				id: 'panel-pass-date',
				title: s("Livraisons du {value}", PassUi::getDate($date)),
				body: $closed
			);

		}

		// Au stand, la liste vient d'abord, et le résumé des produits, lu en préparant, la suit. Chaque titre s'écarte du
		// bloc qui le précède par mt-1 : sous 992 px, la colonne fondue ne sépare ses blocs que de son écart, trop court
		// avant un titre, et au-dessus la marge du bloc précédent recouvre la sienne.
		$content = '<div class="pass-search-scope" style="order: var(--util-layout-aside-rank-head)">';

			$content .= \main\DesignUi::getTitle('h3', s("Abonnés").($cDelivery->notEmpty() ? ' '.\main\DesignUi::getCounter($cDelivery->count()) : ''));

			$content .= self::getSearch($search);
			$content .= self::getList($date, $due, $cDelivery);

		$content .= '</div>';

		$content .= '<div style="order: var(--util-layout-aside-rank-content)">';

			if($products !== []) {
				$content .= \main\DesignUi::getTitle('h3', s("Produits"), class: 'mt-1');
				$content .= self::getSummary($products);
			}

			if($closed !== '') {
				$content .= '<div class="mt-1">'.$closed.'</div>';
			}

		$content .= '</div>';

		// Sans geste, la colonne reste sans aucun nœud et disparait (util-layout-aside-optional)
		$h = \main\DesignUi::getLayoutAside($content, self::getActions($eStructure, $date, $due, $cDelivery, $creatable, $closable, $owed), 'md', optional: TRUE);

		return new \Panel(
			id: 'panel-pass-date',
			title: s("Livraisons du {value}", PassUi::getDate($date)),
			body: $h
		);

	}

	/**
	 * Le champ qui retrouve un abonné par son nom, comme celui du sélecteur de structure (`\structure\SelectorUi`) :
	 * `PassSearch` (`pass.js`) filtre la liste sur place et garde la saisie dans l'adresse du calque, que « Marquer
	 * livrée » relit, d'où `$search` rendu dans le champ et appliqué à l'affichage.
	 */
	public static function getSearch(string $search): string {

		// La console l'appelle sans `DeliveryUi`, dont le constructeur charge pass.js
		\Asset::js('pass', 'pass.js');

		$h = '<div class="pass-search mb-1" onrender="PassSearch.filter(this.qs(\'input\'))">';
			$h .= new \util\FormUi()->text('search', $search, ['placeholder' => s("Chercher un abonné"), 'clearable' => TRUE, 'autocomplete' => 'off']);
		$h .= '</div>';

		$h .= '<div class="util-empty pass-search-empty hide"><p>'.s("Aucun abonné ne porte ce nom.").'</p></div>';

		return $h;

	}

	/**
	 * Les abonnés de la date. Sur une date venue, ceux à marquer, puis les livrées, repliées sur leur nombre : au
	 * téléphone, le groupe replié s'écarte de la règle des groupes ouverts (skill `ui`, « Une liste et sa fiche au
	 * téléphone », règle 3), décision du 07/12, pour que la liste ne garde sous le doigt que ce qui reste à faire.
	 */
	protected static function getList(string $date, bool $due, \Collection $cDelivery): string {

		$h = '<table class="tr-bordered util-table-stack util-list-cards">';
			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Client").'</th>';
					$h .= '<th class="hide-sm-down">'.s("Contenu").'</th>';
					$h .= '<th>'.s("Vente").'</th>';
					$h .= '<th></th>';
				$h .= '</tr>';
			$h .= '</thead>';

			if($due) {

				$cDeliveryPlanned = $cDelivery->find(fn(Delivery $e) => $e['status'] !== Delivery::DONE);
				$cDeliveryDone = $cDelivery->find(fn(Delivery $e) => $e['status'] === Delivery::DONE);

				$h .= self::getListGroup(s("À marquer"), $date, $due, $cDeliveryPlanned, TRUE);
				$h .= self::getListGroup(s("Livrées"), $date, $due, $cDeliveryDone, FALSE);

			} else {

				$h .= '<tbody>';
					foreach($cDelivery as $eDelivery) {
						$h .= self::getListRow($date, $due, $eDelivery);
					}
				$h .= '</tbody>';

			}

		$h .= '</table>';

		return $h;

	}

	// Un groupe vide ne s'écrit pas ; `PassSearch` remplace son nombre par celui des rangs visibles pendant une recherche
	protected static function getListGroup(string $title, string $date, bool $due, \Collection $cDelivery, bool $open): string {

		if($cDelivery->empty()) {
			return '';
		}

		$h = '<tbody class="tbody-group tbody-group-head tbody-group-fold'.($open ? ' tbody-group-open' : '').'" data-open="'.($open ? '1' : '0').'">';
			$h .= '<tr class="tr-title">';
				$h .= '<td colspan="4">';
					$h .= '<a class="tbody-group-toggle" '.attr('onclick', 'this.closest("tbody").classList.toggle("tbody-group-open")').'>';
						$h .= $title.' '.\main\DesignUi::getCounter($cDelivery->count(), attributes: ['data-total' => $cDelivery->count()]);
						$h .= \main\DesignUi::getFoldChevron();
					$h .= '</a>';
				$h .= '</td>';
			$h .= '</tr>';
		$h .= '</tbody>';

		$h .= '<tbody class="tbody-group-sub">';
			foreach($cDelivery as $eDelivery) {
				$h .= self::getListRow($date, $due, $eDelivery);
			}
		$h .= '</tbody>';

		return $h;

	}

	/**
	 * Le rang se lit comme sur la commande du client (`DeliveryLib::getByDate()`). Le contenu, le même pour toute
	 * l'offre, ne se redit pas sur chaque ligne au téléphone : « Produits » le totalise sous la liste. Une livrée se
	 * remet à livrer d'ici quand le geste est ouvert (`Delivery::acceptUndo()`), le panneau `undo` disant ce qu'il rend.
	 */
	protected static function getListRow(string $date, bool $due, Delivery $eDelivery): string {

		$ePass = $eDelivery['pass'];

		$h = '<tr>';
			$h .= '<td class="util-list-subject">';
				// La fiche ouverte d'ici y ramène (`PassUi::getTitle()`)
				$h .= '<a href="'.PassUi::url($ePass).'?origin=delivery&date='.$date.'">'.encode($ePass['customer']->getName()).'</a>';
				// La pastille de la console, sur la première livraison du jour de l'abonné
				if($eDelivery['owedShown']) {
					$h .= ' <span class="badge badge-warning badge-dot">'.s("Reste dû").'</span>';
				}
				$h .= '<div class="util-annotation">'.s("{rank} sur {total}", ['rank' => PassUi::getRank($eDelivery['rank']), 'total' => $eDelivery['ranksTotal']]).', '.encode($ePass['offer']['name']).'</div>';
			$h .= '</td>';
			$h .= '<td data-label="'.s("Contenu").'" class="hide-sm-down">'.self::getContent($ePass['cPassProduct']).'</td>';
			// Une livraison n'a de vente qu'une fois livrée ou par « Créer les ventes » : sans vente, la cellule reste vide, et sur la
			// ligne courte « Vente » suivi de rien n'apprend rien : elle ne s'y écrit pas.
			if($eDelivery['sale']->empty()) {
				$h .= '<td data-label="'.s("Vente").'" class="hide-sm-down"></td>';
			} else {
				$h .= '<td data-label="'.s("Vente").'">'.\selling\SaleUi::link($eDelivery['sale']).'</td>';
			}
			$h .= '<td class="text-end util-table-stack-action">';
				if($eDelivery['status'] === Delivery::DONE) {
					if($eDelivery->acceptUndo()) {
						$h .= '<a href="/pass/delivery:undo?id='.$eDelivery['id'].'" class="btn btn-sm btn-outline-primary">'.s("Remettre à livrer").'</a>';
					}
				} else if($due) {
					$h .= '<a data-ajax="/pass/delivery:doDone" post-id="'.$eDelivery['id'].'" class="btn btn-outline-primary">'.s("Marquer livrée").'</a>';
				}
			$h .= '</td>';
		$h .= '</tr>';

		return $h;

	}

	/**
	 * Les gestes de la date en disques légendés, comme ceux d'une facture (`\selling\InvoiceUi::getActions()`) : sur une
	 * date échue, les livraisons qui restent à marquer, en tête comme la relance qu'une facture attend, puis les ventes,
	 * la feuille de distribution, la liste des livraisons, et la fermeture de la date, en dernier. Les exports reprennent
	 * le menu d'une date de boutique (`\selling\SaleUi::getExportDropdownList()`) : la liste des livraisons porte le
	 * contact des clients, elle n'est offerte qu'à qui la route `csv` l'ouvre. Sous la feuille, qui compte les abonnés
	 * du jour à régler, les `$owed` qui ont un reste dû mènent au filtre de la console qui les montre tous.
	 */
	protected static function getActions(\structure\Structure $eStructure, string $date, bool $due, \Collection $cDelivery, int $creatable, bool $closable, int $owed): string {

		$actions = '';

		// Le filtre de `doDoneCollection`, pour que la confirmation annonce ce que la route marquera
		$deliveries = $cDelivery->find(fn(Delivery $e) => $e->acceptDone())->count();

		// Un seul toucher marque toute la date, et chaque livraison ne se remet à livrer qu'une par une
		if($due and $deliveries > 0) {
			$actions .= \main\DesignUi::getDiscLink(s("Tout marquer livré"), 'check2-all', [
				'data-ajax' => '/pass/delivery:doDoneCollection',
				'post-structure' => $eStructure['id'],
				'post-date' => $date,
				'data-confirm' => p("Marquer livrée la livraison du {date} ?", "Marquer livrées les {value} livraisons du {date} ?", $deliveries, ['date' => PassUi::getDate($date)])
			]);
		}

		if($creatable > 0) {
			$actions .= \main\DesignUi::getDiscLink(p("Créer la vente", "Créer les ventes", $creatable), 'cart3', ['href' => '/pass/delivery:createSales?structure='.$eStructure['id'].'&date='.$date]);
		}

		if($cDelivery->notEmpty()) {

			$actions .= \main\DesignUi::getDiscLink(s("Télécharger la feuille de distribution"), 'file-pdf', ['href' => '/pass/delivery:pdf?structure='.$eStructure['id'].'&date='.$date, 'data-ajax-download' => '', 'data-waiter' => s("Export en cours")]);

			if($owed > 0) {
				$actions .= \main\DesignUi::getDiscLink(p("{value} abonnement avec un reste dû", "{value} abonnements avec un reste dû", $owed), 'receipt', ['href' => OfferUi::urlOwed($eStructure)]);
			}

			if($eStructure->canPersonalData()) {
				$actions .= \main\DesignUi::getDiscLink(s("Exporter les livraisons en CSV"), 'filetype-csv', ['href' => '/pass/delivery:csv?structure='.$eStructure['id'].'&date='.$date, 'data-ajax-download' => '']);
			}

		}

		if($closable) {
			$actions .= \main\DesignUi::getDiscLink(s("Fermer la date"), 'calendar-x', ['href' => '/pass/delivery:closeDate?structure='.$eStructure['id'].'&date='.$date]);
		}

		if($actions === '') {
			return '';
		}

		// Sous 992 px, les gestes suivent la liste et les produits
		return '<div class="util-record-actions util-discs" style="order: var(--util-layout-aside-rank-next)">'.$actions.'</div>';

	}

	/**
	 * Une date fermée par une offre, sur le modèle d'une distribution d'AMAP annulée (`\amap\DistributionUi::getCanceledBlock()`).
	 * « Rouvrir » dit où sont les livraisons qu'il ramène, et se fait sans confirmation quand il n'en ramène aucune.
	 * `$remaining` compte les livraisons de l'offre que la fermeture a laissées à la date : livrées, ou d'un abonnement
	 * résilié (`DeliveryLib::closeDate()`).
	 */
	protected static function getClosedBlock(\structure\Structure $eStructure, Offer $eOffer, string $date, int $remaining): string {

		// Sans le nom du jour, que le nom d'une offre porte souvent (« Panier du jeudi »), ici comme dans la confirmation
		$getDay = fn(string $date) => \util\DateUi::textual($date, PassUi::getDateFormat($date));
		$day = $getDay($date);

		$dates = array_unique($eOffer['reopenDates']);
		$number = count($eOffer['reopenDates']);

		if($number === 0) {
			$confirm = '';
		} else if(count($dates) === 1) {
			$confirm = p("La livraison reportée au {from} revient au {to}.", "Les {value} livraisons reportées au {from} reviennent au {to}.", $number, ['from' => $getDay($dates[array_key_first($dates)]), 'to' => $day]);
		} else {
			$confirm = s("Les {value} livraisons reportées reviennent au {to}.", ['value' => $number, 'to' => $day]);
		}

		$h = '<div class="util-block-info mb-2">';
			$h .= \Asset::icon('x-circle', ['class' => 'util-block-icon']);
			$h .= '<div class="util-block-info-text">';
				$h .= '<div class="util-block-info-title">'.(($remaining === 0) ?
					s("Pas de livraison {offer} le {date}.", ['offer' => \entry\IntentionUi::of(encode($eOffer['name']), lower: FALSE), 'date' => $day]) :
					p("Le {date} est fermé pour {offer}, sauf {value} livraison qui reste à cette date.", "Le {date} est fermé pour {offer}, sauf {value} livraisons qui restent à cette date.", $remaining, ['offer' => encode($eOffer['name']), 'date' => $day])).'</div>';
			$h .= '</div>';
			if($eOffer->canCloseDate()) {
				$h .= '<div class="util-block-info-actions">';
					$h .= '<a data-ajax="/pass/delivery:doReopenDate" post-structure="'.$eStructure['id'].'" post-offer="'.$eOffer['id'].'" post-date="'.$date.'"'.($confirm === '' ? '' : ' data-confirm="'.encode($confirm).'"').' class="btn btn-outline-primary">'.s("Rouvrir").'</a>';
				$h .= '</div>';
			}
		$h .= '</div>';

		return $h;

	}

	/**
	 * « Fermer une date », pesé avant le geste comme « Créer les ventes » : chaque livraison à faire de la date passe à
	 * la première date libre de son abonné après elle, les livrées restent. Ouvert depuis la console, le panneau fait
	 * choisir la date et se repeint à chaque choix, sous le même id ; ouvert depuis la liste de préparation, il ferme sa
	 * date pour toutes les offres qui la livrent et le peuvent, l'inventaire rangé par offre. Une offre du jour qui ne
	 * le peut pas, `$cOfferRefused`, prend sa place parmi les autres, avec la raison du refus.
	 */
	public function closeDate(\structure\Structure $eStructure, Offer $eOffer, ?string $date, bool $late, array $closableDates, \Collection $cDelivery, \Collection $cOfferRefused): \Panel {

		if($date === NULL) {

			return new \Panel(
				id: 'panel-pass-close-date',
				title: s("Fermer une date"),
				subTitle: encode($eOffer['name']),
				body: '<div class="util-empty"><p>'.s("Aucune date de cet abonnement ne peut être fermée.").'</p></div>'
			);

		}

		$h = '';

		if($eOffer->notEmpty()) {

			$form = new \util\FormUi();

			$values = [];

			foreach($closableDates as $closableDate => $passes) {
				$values[$closableDate] = mb_ucfirst(PassUi::getDate($closableDate)).($passes > 0 ? ', '.p("{value} abonné", "{value} abonnés", $passes) : '');
			}

			$h .= $form->openAjax('/pass/delivery:closeDate', ['method' => 'get', 'class' => 'form-columns form-columns-33 form-columns-xs mb-1']);
				$h .= $form->hidden('structure', $eStructure);
				$h .= $form->hidden('offer', $eOffer);
				$h .= $form->group(s("Date"), $form->select('date', $values, $date, ['required' => TRUE, 'onchange' => 'this.form.requestSubmit()']), ['data-wrapper' => 'date']);
			$h .= $form->close();

		}

		$day = PassUi::getDate($date);

		// Seules les livraisons qui se décalent sont reportées : celle d'un abonnement résilié reste, comme une livrée
		$cDeliveryPlanned = $cDelivery->find(fn(Delivery $e) => $e->acceptMove());
		$done = $cDelivery->find(fn(Delivery $e) => $e['status'] === Delivery::DONE)->count();
		$cDeliveryLeft = $cDelivery->find(fn(Delivery $e) => $e['status'] === Delivery::PLANNED and $e->acceptMove() === FALSE);
		$passes = count(array_unique($cDeliveryPlanned->getColumnCollection('pass')->getIds()));
		$targets = array_unique($cDeliveryPlanned->getColumn('dateTarget'));
		$sales = $cDeliveryPlanned->find(fn(Delivery $e) => $e['sale']->notEmpty())->count();

		$intro = ($passes === 0) ?
			s("Vous fermez le {value}.", $day) :
			p("Vous fermez le {day} pour <b>{value} abonné</b>.", "Vous fermez le {day} pour <b>{value} abonnés</b>.", $passes, ['day' => $day]);

		$consequences = [];

		if($cDeliveryPlanned->notEmpty()) {

			$number = $cDeliveryPlanned->count();

			if(count($targets) === 1) {

				$target = PassUi::getDate($targets[array_key_first($targets)]);

				$text = $late ?
					p("<b>{value} livraison</b> en retard est reportée au <b>{target}</b>, la première date libre de l'abonné.", "<b>{value} livraisons</b> en retard sont reportées au <b>{target}</b>, la première date libre de chaque abonné.", $number, ['target' => $target]) :
					p("<b>{value} livraison</b> est reportée au <b>{target}</b>, la première date libre de l'abonné.", "<b>{value} livraisons</b> sont reportées au <b>{target}</b>, la première date libre de chaque abonné.", $number, ['target' => $target]);

			} else {

				$text = $late ?
					p("<b>{value} livraison</b> en retard est reportée à la première date libre de l'abonné.", "<b>{value} livraisons</b> en retard sont reportées à la première date libre de chaque abonné.", $number) :
					p("<b>{value} livraison</b> est reportée à la première date libre de l'abonné.", "<b>{value} livraisons</b> sont reportées à la première date libre de chaque abonné.", $number);

			}

			$consequences[] = ['icon' => 'calendar-week', 'text' => $text];

		}

		if($sales > 0) {
			$consequences[] = ['icon' => 'cart3', 'text' => p("<b>{value} vente</b> déjà créée est reportée avec sa livraison.", "<b>{value} ventes</b> déjà créées sont reportées avec leur livraison.", $sales)];
		}

		// La livraison d'un abonnement résilié ne se décale pas, elle s'annule (`Delivery::acceptCancel()`)
		if($cDeliveryLeft->notEmpty()) {

			$line = p("<b>{value} livraison</b> d'un abonnement résilié reste au {day}.", "<b>{value} livraisons</b> d'abonnements résiliés restent au {day}.", $cDeliveryLeft->count(), ['day' => $day]);

			foreach($cDeliveryLeft as $eDelivery) {

				if($eDelivery->assertCancel()) {
					$line .= '<br/><a href="/pass/delivery:cancel?id='.$eDelivery['id'].'">'.s("Annuler la livraison {value}", \entry\IntentionUi::of(encode($eDelivery['pass']['customer']->getName()), lower: FALSE)).'</a>';
				}

			}

			$consequences[] = ['icon' => 'calendar-x', 'text' => $line];

		}

		if($late === FALSE) {
			$consequences[] = ['icon' => 'person-plus', 'text' => s("Les prochains abonnés ne sont pas livrés ce jour-là.")];
		}

		$rest = [];

		if($done > 0) {
			$rest[] = p("<b>{value} livraison</b> déjà livrée reste au {day}, avec sa vente.", "<b>{value} livraisons</b> déjà livrées restent au {day}, avec leur vente.", $done, ['day' => $day]);
		}

		$rest[] = s("Le nombre de livraisons de chaque abonné ne change pas.");
		$rest[] = s("Les abonnés ne sont pas prévenus, aucun e-mail ne part.");

		// « Rouvrir », dans la liste de préparation de la date, ramène chaque livraison reportée
		$h .= \main\DesignUi::getWeigh('info', 'calendar-x', NULL, $intro, $consequences, $rest, TRUE);

		if(
			$cDeliveryPlanned->notEmpty() or
			$cOfferRefused->notEmpty()
		) {

			$h .= '<div class="util-table util-table-even pass-sales mt-2">';

				$h .= '<div class="util-table-head">';
					$h .= '<div>'.s("Abonné").'</div>';
					$h .= '<div>'.s("Livraison").'</div>';
					$h .= '<div class="text-end">'.s("Passe au").'</div>';
				$h .= '</div>';

				$eOfferCurrent = new Offer();
				$offersRefused = [];

				foreach($cOfferRefused as $eOfferRefused) {
					$offersRefused[] = $eOfferRefused;
				}

				foreach($cDeliveryPlanned as $eDelivery) {

					$ePass = $eDelivery['pass'];

					// Ouvert depuis l'offre, le panneau la nomme en sous-titre
					if($eOffer->empty() and $ePass['offer']->is($eOfferCurrent) === FALSE) {

						// Les offres refusées viennent à leur rang dans l'ordre des noms, celui de `getCloseReport()`
						while(
							$offersRefused !== [] and
							$offersRefused[0]['name'] < $ePass['offer']['name']
						) {
							$h .= self::getRefusedOffer(array_shift($offersRefused), $date);
						}

						$eOfferCurrent = $ePass['offer'];
						$h .= '<div class="util-table-title">'.encode($ePass['offer']['name']).'</div>';

					}

					$h .= '<div class="util-table-row">';
						$h .= '<div>';
							$h .= encode($ePass['customer']->getName());
							if($eDelivery['sale']->notEmpty()) {
								$h .= '<div class="util-annotation">'.\selling\SaleUi::link($eDelivery['sale']).'</div>';
							}
						$h .= '</div>';
						$h .= '<div data-label="'.s("Livraison").'">'.s("{rank} sur {total}", ['rank' => PassUi::getRank($eDelivery['rank']), 'total' => $eDelivery['ranksTotal']]).'</div>';
						$h .= '<div class="text-end">';
							$h .= mb_ucfirst(PassUi::getDate($eDelivery['dateTarget']));
							if($eDelivery['taken']) {
								$h .= '<div class="util-annotation">'.s("déjà une livraison").'</div>';
							}
						$h .= '</div>';
					$h .= '</div>';

				}

				foreach($offersRefused as $eOfferRefused) {
					$h .= self::getRefusedOffer($eOfferRefused, $date);
				}

			$h .= '</div>';

		}

		$footer = '<div class="flex-buttons">';
			$footer .= '<a data-ajax="/pass/delivery:doCloseDate" post-structure="'.$eStructure['id'].'"'.($eOffer->notEmpty() ? ' post-offer="'.$eOffer['id'].'"' : '').' post-date="'.$date.'" class="btn btn-primary">'.\Asset::icon('calendar-x').' '.s("Fermer le {value}", $day).'</a>';
			$footer .= '<a onclick="Lime.Panel.closeLast()" class="btn btn-outline-primary">'.s("Annuler").'</a>';
		$footer .= '</div>';

		return new \Panel(
			id: 'panel-pass-close-date',
			title: $eOffer->notEmpty() ? s("Fermer une date") : s("Fermer le {value}", $day),
			subTitle: $eOffer->notEmpty() ? encode($eOffer['name']) : NULL,
			body: $h,
			footer: $footer
		);

	}

	// Une offre du jour que « Fermer la date » laisse livrer : une offre archivée garde ses livraisons, une autre n'a plus de date où les reporter
	protected static function getRefusedOffer(Offer $eOffer, string $date): string {

		$h = '<div class="util-table-title">'.encode($eOffer['name']).'</div>';
		$h .= '<div class="util-table-row">';
			$h .= '<div class="util-table-full color-muted">';
				$h .= match($eOffer['status']) {
					Offer::ARCHIVED => s("Cette offre est archivée, ses livraisons ne sont pas reportées."),
					Offer::ACTIVE => AlertUi::getError('Offer::closedDates.next', ['date' => $date])
				};
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * L'adresse que lit Puppeteer pour la feuille de distribution. La signature couvre `phone`, lu ici sur le droit de
	 * qui demande la feuille : la route distante, sans personne de connecté, n'a que lui pour savoir si le téléphone
	 * des clients s'imprime.
	 */
	public static function getPdfUrl(\structure\Structure $eStructure, string $date): string {
		return '/pass/delivery:getPdf?structure='.$eStructure['id'].'&date='.$date.'&phone='.($eStructure->canPersonalData() ? 1 : 0);
	}

	public static function getPdfFilename(string $date): string {
		return s("feuille-distribution-{value}", $date).'.pdf';
	}

	/**
	 * La feuille de distribution d'une date, à la charte des documents (`\main\PdfUi`) comme celle d'une AMAP : ce
	 * qu'il faut préparer, puis une ligne par client, rangés par nom, avec ce qu'il emporte, où il en est de ses
	 * livraisons, ce qu'il doit encore et une case à cocher quand il est passé. Le pied se répète sur chaque page,
	 * la feuille se tenant à la main pendant la distribution.
	 *
	 * @param \Collection $ccDelivery Les livraisons par client, de `DeliveryLib::groupByCustomer()`
	 */
	public function getPdf(\structure\Structure $eStructure, string $date, \Collection $ccDelivery, int $deliveries, int $unpaid, array $products, \Collection $cOfferClosed, bool $phone): string {

		\Asset::css('pass', 'pdf.css');

		$day = \util\DateUi::getDayName((int)date('N', strtotime($date))).' '.\util\DateUi::textual($date, \util\DateUi::DATE);

		$figures = [
			[$ccDelivery->count(), p("client", "clients", $ccDelivery->count())],
			[$deliveries, p("livraison", "livraisons", $deliveries)],
		];

		if($unpaid > 0) {
			$figures[] = [$unpaid, p("abonnement à régler", "abonnements à régler", $unpaid)];
		}

		$h = \main\PdfUi::getHeader();
		$h .= \main\PdfUi::getStructure($eStructure, s("Feuille de distribution"), $day);
		$h .= \main\PdfUi::getFigures($figures);

		if($products !== []) {

			$totals = [];

			foreach($products as ['ePassProduct' => $ePassProduct, 'total' => $total]) {
				$totals[] = encode($ePassProduct['name']).' '.\product\UnitUi::getValue($total, $ePassProduct['product']['unit'], TRUE);
			}

			$h .= '<h3>'.s("À préparer").'</h3>';
			$h .= '<p>'.implode(' · ', $totals).'</p>';

		}

		// Sous ce qu'il faut préparer, que l'offre fermée ne compte pas
		foreach($cOfferClosed as $eOffer) {
			$h .= '<p class="util-annotation">'.s("Pas de livraison {offer} ce jour-là.", ['offer' => \entry\IntentionUi::of(encode($eOffer['name']), lower: FALSE)]).'</p>';
		}

		if($ccDelivery->notEmpty()) {

			$h .= '<h3>'.s("Abonnés").'</h3>';

			$h .= '<table class="tbody-even td-vertical-align-top">';
				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th>'.s("Client").'</th>';
						$h .= '<th>'.s("Contenu").'</th>';
						$h .= '<th>'.s("Livraison").'</th>';
						$h .= '<th>'.s("Règlement").'</th>';
						$h .= '<th class="pass-sheet-pdf-check">'.s("Livré").'</th>';
					$h .= '</tr>';
				$h .= '</thead>';

				foreach($ccDelivery as $cDelivery) {

					// Le nom et la case une fois par client, sur la ligne de son premier abonnement du jour
					$first = TRUE;

					$h .= '<tbody class="pass-sheet-pdf-client">';

						foreach($cDelivery as $eDelivery) {

							$ePass = $eDelivery['pass'];

							$h .= '<tr>';
								$h .= '<td>';
									if($first) {
										$h .= '<b>'.encode($ePass['customer']->getName()).'</b>';
										if($phone and $ePass['customer']['phone'] !== NULL) {
											$h .= '<div class="util-annotation">'.encode($ePass['customer']['phone']).'</div>';
										}
									}
								$h .= '</td>';
								$h .= '<td>';
									$h .= '<div class="util-annotation">'.encode($ePass['offer']['name']).'</div>';
									$h .= self::getContent($ePass['cPassProduct']);
								$h .= '</td>';
								$h .= '<td>'.self::getRankShort($eDelivery).'</td>';
								$h .= '<td>'.($ePass['isSettled'] ? s("Payé") : s("À régler {value}", \util\TextUi::money($ePass->getSettledRemaining()))).'</td>';
								$h .= '<td class="pass-sheet-pdf-check">'.($first ? '<span class="pass-sheet-pdf-box"></span>' : '').'</td>';
							$h .= '</tr>';

							$first = FALSE;

						}

					$h .= '</tbody>';

				}

			$h .= '</table>';

		}

		return \main\PdfUi::getPage().\main\PdfUi::getPinned($h, \main\PdfUi::getFooter($eStructure, s("Feuille de distribution · {value}", $day)));

	}

	// Le rang d'une livraison sous l'intitulé Livraison de la feuille et de l'export, plus court que `PassUi::getRank()` :
	// « 5e sur 6 », ou « Dernière livraison » quand aucune livraison non annulée ne la suit (`DeliveryLib::fillRanks()`)
	protected static function getRankShort(Delivery $eDelivery): string {

		if($eDelivery['isLast']) {
			return s("Dernière livraison");
		}

		$total = $eDelivery['ranksTotal'];

		return ($eDelivery['rank'] === 1) ?
			s("1re sur {total}", ['total' => $total]) :
			s("{value}e sur {total}", ['value' => $eDelivery['rank'], 'total' => $total]);

	}

	/**
	 * La liste des livraisons d'une date, intitulés compris, comme les exports d'AMAP (`\amap\CsvUi`) : une ligne par
	 * client, abonnement et produit, les clients rangés comme sur la feuille. Le reste à régler d'un abonnement ne
	 * s'écrit que sur sa première ligne, pour qu'une somme de la colonne compte chaque abonnement une fois.
	 *
	 * @param \Collection $ccDelivery Les livraisons par client, de `DeliveryLib::groupByCustomer()`
	 */
	public function getExport(\Collection $ccDelivery, string $date): array {

		$export = [[s("Date"), s("Nom"), s("Prénom"), s("Téléphone"), s("E-mail"), s("Offre"), s("Produit"), s("Quantité"), s("Unité"), s("N° de livraison"), s("Règlement"), s("Reste à régler"), s("N° de vente")]];

		foreach($ccDelivery as $cDelivery) {

			foreach($cDelivery as $eDelivery) {

				$ePass = $eDelivery['pass'];
				$eCustomer = $ePass['customer'];
				$paid = $ePass['isSettled'];
				$first = TRUE;

				foreach($ePass['cPassProduct'] as $ePassProduct) {

					$export[] = [
						$date,
						// Un particulier peut n'avoir qu'un nom, sans nom de famille ni prénom
						$eCustomer['lastName'] ?? $eCustomer['name'],
						$eCustomer['firstName'],
						$eCustomer['phone'],
						$eCustomer['email'],
						$ePass['offer']['name'],
						$ePassProduct['name'],
						\util\TextUi::csvNumber($ePassProduct['number']),
						\product\UnitUi::getSingular($ePassProduct['product']['unit'], TRUE, FALSE),
						self::getRankShort($eDelivery),
						$paid ? s("Payé") : s("À régler"),
						($paid === FALSE and $first) ? \util\TextUi::csvNumber($ePass->getSettledRemaining()) : NULL,
						$eDelivery['sale']->empty() ? NULL : $eDelivery['sale']['document']
					];

					$first = FALSE;

				}

			}

		}

		return $export;

	}

	/**
	 * Le contenu d'une livraison avec ses quantités, à l'unité du produit comme ce qu'il faut préparer : « Poireau 1 kg,
	 * Ail frais 1 p. », sur la liste de préparation, la feuille de distribution et la fiche de l'abonnement.
	 */
	public static function getContent(\Collection $cPassProduct): string {

		$names = [];

		foreach($cPassProduct as $ePassProduct) {
			$names[] = encode($ePassProduct['name']).' '.self::getQuantity($ePassProduct);
		}

		return implode(', ', $names);

	}

	public static function getQuantity(PassProduct $ePassProduct): string {
		return \product\UnitUi::getValue($ePassProduct['number'], $ePassProduct['product']['unit'], TRUE);
	}

	// Ce qu'il faut préparer pour la date, produit par produit, sur deux colonnes comme le récapitulatif d'un jour de ventes (`ItemUi::getItemsBySummary()`).
	protected static function getSummary(array $products): string {

		$chunks = array_chunk($products, max(1, (int)ceil(count($products) / 2)));

		$h = '<div class="item-day-summary">';

			foreach($chunks as $chunk) {

				$h .= '<table><tbody>';

					foreach($chunk as ['ePassProduct' => $ePassProduct, 'total' => $total]) {
						$h .= '<tr>';
							$h .= '<td class="td-min-content">'.\product\ProductUi::getVignette($ePassProduct['product'], '3rem').'</td>';
							$h .= '<td class="item-day-product-name">'.encode($ePassProduct['name']).'</td>';
							$h .= '<td class="text-end pass-summary-number">&nbsp;<span class="annotation color-order">'.\product\UnitUi::getValue($total, $ePassProduct['product']['unit'], TRUE).'</span></td>';
						$h .= '</tr>';
					}

				$h .= '</tbody></table>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * « Créer les ventes du <date> », pesé avant le geste comme celui d'une distribution d'AMAP
	 * (`\amap\DistributionUi::createSales()`) : une vente confirmée par livraison qui n'en a pas, sans e-mail ni
	 * facture, le prix venant de la souscription, puis l'inventaire par offre, fermé par son total. Les autres livraisons
	 * attendues ce jour-là, `$cDeliveryOther`, se replient sous leur motif, pour que l'intro compte les lignes de la liste
	 * de préparation. Les boutons vont au pied du panneau, que l'inventaire fait défiler.
	 */
	public function createSales(\structure\Structure $eStructure, string $date, \Collection $cDelivery, \Collection $cDeliveryOther): \Panel {

		$day = PassUi::getDate($date);
		$title = p("Créer la vente du {value}", "Créer les ventes du {value}", max(1, $cDelivery->count()), ['value' => $day]);

		if($cDelivery->empty()) {

			return new \Panel(
				id: 'panel-pass-sales',
				title: $title,
				body: '<div class="util-block-info"><p>'.s("Aucune vente n'est à créer sur cette date.").'</p></div>'
			);

		}

		$amount = round($cDelivery->sum('amount'), 2);
		$expected = $cDelivery->count() + $cDeliveryOther->count();

		$intro = p("Vous attendez <b>{value} abonné</b> le {day}.", "Vous attendez <b>{value} abonnés</b> le {day}.", $expected, ['day' => $day]);

		$consequences = [
			[
				'icon' => 'cart3',
				'text' => p("<b>{value} vente</b> sera créée, pour <b>{amount}</b>.", "<b>{value} ventes</b> seront créées, une par livraison, pour <b>{amount}</b>.", $cDelivery->count(), ['amount' => \util\TextUi::money($amount)]),
			],
		];

		$rest = [
			s("Les abonnés ne sont pas prévenus, aucun e-mail ne part."),
			s("Aucune facture n'est créée, et ces ventes restent hors de la comptabilité."),
		];

		// Une vente qui naît prend un numéro de document que rien ne rend
		$h = \main\DesignUi::getWeigh('info', 'cart3', NULL, $intro, $consequences, $rest, FALSE);

		$h .= '<div class="util-table util-table-even pass-sales mt-2">';

			$h .= '<div class="util-table-head">';
				$h .= '<div>'.s("Abonné").'</div>';
				$h .= '<div>'.s("Livraison").'</div>';
				$h .= '<div class="text-end">'.s("Montant").'</div>';
			$h .= '</div>';

			$eOfferCurrent = new Offer();

			foreach($cDelivery as $eDelivery) {

				$ePass = $eDelivery['pass'];

				if($ePass['offer']->is($eOfferCurrent) === FALSE) {
					$eOfferCurrent = $ePass['offer'];
					$h .= '<div class="util-table-title">'.encode($ePass['offer']['name']).'</div>';
				}

				$h .= '<div class="util-table-row">';
					$h .= '<div>'.encode($ePass['customer']->getName()).'</div>';
					$h .= '<div data-label="'.s("Livraison").'">'.s("{rank} sur {total}", ['rank' => PassUi::getRank($eDelivery['rank']), 'total' => $eDelivery['ranksTotal']]).'</div>';
					$h .= '<div class="text-end">'.\util\TextUi::money($eDelivery['amount']).'</div>';
				$h .= '</div>';

			}

			$h .= '<div class="util-table-row">';
				$h .= '<div><b>'.s("Total").'</b></div>';
				$h .= '<div></div>';
				$h .= '<div class="text-end"><b>'.\util\TextUi::money($amount).'</b></div>';
			$h .= '</div>';

		$h .= '</div>';

		$h .= self::getSalesFold(s("Déjà livrées, avec leur vente"), $cDeliveryOther->find(fn(Delivery $e) => $e['status'] === Delivery::DONE));
		$h .= self::getSalesFold(s("Ventes déjà créées"), $cDeliveryOther->find(fn(Delivery $e) => $e['status'] === Delivery::PLANNED));

		$footer = '<div class="flex-buttons">';
			$footer .= '<a data-ajax="/pass/delivery:doCreateSales" post-structure="'.$eStructure['id'].'" post-date="'.$date.'" class="btn btn-primary">'.\Asset::icon('cart3').' '.p("Créer la vente", "Créer les {value} ventes", $cDelivery->count()).'</a>';
			$footer .= '<a onclick="Lime.Panel.closeLast()" class="btn btn-outline-primary">'.s("Annuler").'</a>';
		$footer .= '</div>';

		return new \Panel(
			id: 'panel-pass-sales',
			title: $title,
			body: $h,
			footer: $footer
		);

	}

	// Un motif des livraisons que « Créer les ventes » laisse, replié sous l'inventaire, avec la vente de chacune
	protected static function getSalesFold(string $title, \Collection $cDelivery): string {

		if($cDelivery->empty()) {
			return '';
		}

		$h = '<div class="util-table util-table-even pass-sales mt-2">';

			$h .= \main\DesignUi::getStackGroup($title, $cDelivery->count(), open: FALSE, layout: 'title');

			foreach($cDelivery as $eDelivery) {

				$h .= '<div class="util-table-row util-table-group-sub hide">';
					$h .= '<div>'.encode($eDelivery['pass']['customer']->getName()).'</div>';
					$h .= '<div></div>';
					$h .= '<div class="text-end">'.($eDelivery['sale']->empty() ? '' : \selling\SaleUi::link($eDelivery['sale'])).'</div>';
				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	public function undo(Delivery $eDelivery): \Panel {

		$form = new \util\FormUi();

		$replaced = ($eDelivery['dateInitial'] !== NULL and $eDelivery['dateInitial'] !== $eDelivery['date']) ? '<div class="form-info">'.s("à la place du {value}", PassUi::getDate($eDelivery['dateInitial'])).'</div>' : '';

		$h = $form->openAjax('/pass/delivery:doUndo');

			$h .= $form->hidden('id', $eDelivery);

			$h .= $form->group(s("Livraison"), '<b>'.mb_ucfirst(PassUi::getDate($eDelivery['date'])).'</b>'.$replaced);

			if($eDelivery['pass']['status'] === Pass::CANCELED) {
				$h .= $form->group(s("Abonnement"), s("L'abonnement reprend jusqu'à cette livraison."));
			}

			if($eDelivery['sale']->notEmpty()) {
				$h .= $form->group(s("Vente"), \selling\SaleUi::link($eDelivery['sale']).'<div class="form-info">'.s("Elle revient à l'état Confirmé.").'</div>');
			}

			if($eDelivery['pass']['offer']->isWallet() and $eDelivery['pass']['walletRefunded'] > 0.0) {
				$h .= $form->group(s("Cagnotte"), s("La cagnotte du client récupère <b>{value}</b>.", \util\TextUi::money($eDelivery['pass']['walletRefunded'])));
			}

			$h .= $form->group(content: $form->submit(s("Remettre à livrer")));

		$h .= $form->close();

		return new \Panel(
			id: 'panel-pass-undo',
			title: mb_ucfirst(PassUi::getDate($eDelivery['date'])),
			subTitle: s("{value}, livrée", encode($eDelivery['pass']['customer']->getName())),
			body: $h
		);

	}

	/**
	 * « Annuler une livraison » : la livraison choisie parmi celles à faire, comme « Décaler une livraison », puis ce
	 * que son annulation change, un bloc par livraison dont pass.js montre celui de la livraison choisie. L'avoir de sa
	 * part est émis du jour (`DeliveryLib::cancel()`).
	 */
	public function cancel(Delivery $eDelivery, \Collection $cDelivery, int $planned, int $done, string $origin = ''): \Panel {

		$form = new \util\FormUi();

		$values = [];

		foreach($cDelivery as $eDeliveryCancel) {
			$values[$eDeliveryCancel['id']] = mb_ucfirst(PassUi::getDeliveryLabel($eDeliveryCancel));
		}

		$isWallet = $eDelivery['pass']['offer']->isWallet();

		$h = $form->openAjax('/pass/delivery:doCancel', ['class' => 'pass-delivery-cancel']);

			if($origin !== '') {
				$h .= $form->hidden('origin', $origin);
			}

			$h .= $form->group(s("Livraison"), $form->select('id', $values, $eDelivery['id'], ['required' => TRUE]));

			foreach($cDelivery as $eDeliveryCancel) {

				$title = ($eDeliveryCancel['date'] === NULL) ?
					s("La {value} ne sera pas faite", PassUi::getRank($eDeliveryCancel['rank'])) :
					s("La livraison du {value} ne sera pas faite", PassUi::getDate($eDeliveryCancel['date']));

				// Réglée par la cagnotte, la livraison n'est débitée qu'une fois faite : son annulation ne rend que ce que la
				// cagnotte a réglé au-delà des livraisons faites (`PassLib::refundWallet()`)
				if($isWallet) {

					$consequences = [
						($eDelivery['pass']['walletRefunded'] > 0.0) ?
							['icon' => 'piggy-bank', 'text' => s("La cagnotte du client récupère <b>{value}</b>, déjà réglés avant la remise à livrer.", \util\TextUi::money($eDelivery['pass']['walletRefunded']))] :
							['icon' => 'piggy-bank', 'text' => s("La cagnotte du client ne réglera pas cette livraison.")],
					];

					// La dernière à faire, sans livraison faite : rien n'est vendu (`DeliveryLib::cancel()`)
					if($planned === 1 and $done === 0) {
						$consequences[] = ['icon' => 'x-circle', 'text' => s("Cette annulation résilie l'abonnement et annule sa vente.")];
					}

				} else {

					// La dernière à faire, sans livraison faite : l'abonnement est résilié, sa vente reste (`DeliveryLib::cancel()`)
					if($planned === 1 and $done === 0) {
						$consequences = [
							['icon' => 'x-circle', 'text' => s("Cette annulation résilie l'abonnement.")],
						];
					} else {
						$consequences = [
							['icon' => 'calendar-x', 'text' => s("Elle sort du décompte, <b>{value}</b> au lieu de {planned}.", ['value' => p("{value} livraison à venir", "{value} livraisons à venir", $planned - 1), 'planned' => $planned])],
						];
					}

					// Rien à rendre quand un avoir ancien a déjà rendu sa part (`PassLib::refund()`)
					if($eDeliveryCancel['amount'] > 0.0) {
						$consequences[] = ['icon' => 'dash-circle', 'text' => s("<b>Un avoir de {value}</b>, le prix de cette livraison, est créé sur la vente de l'abonnement, à rendre au client.", \util\TextUi::money($eDeliveryCancel['amount']))];
					}

				}

				if($eDeliveryCancel['sale']->notEmpty()) {
					$consequences[] = ['icon' => 'x-circle', 'text' => s("La vente {value}, déjà préparée pour cette livraison, est annulée.", \selling\SaleUi::link($eDeliveryCancel['sale']))];
				}

				if($isWallet) {
					$footer = [];
				} else {
					$footer = [($done > 0) ? s("La vente de l'abonnement, sa facture et les livraisons faites ne changent pas.") : s("La vente de l'abonnement et sa facture ne changent pas.")];
				}

				$h .= '<div data-delivery="'.$eDeliveryCancel['id'].'"'.($eDeliveryCancel->is($eDelivery) ? '' : ' class="hide"').'>';
					$h .= \main\DesignUi::getWeigh('info', 'calendar-x', $title, NULL, $consequences, $footer, NULL);
				$h .= '</div>';

			}

			$h .= $form->group(content: $form->submit(s("Annuler la livraison")));

		$h .= $form->close();

		return new \Panel(
			id: 'panel-pass-delivery-cancel',
			title: s("Annuler une livraison"),
			subTitle: encode($eDelivery['pass']['customer']->getName()),
			body: $h
		);

	}

	/**
	 * « Décaler une livraison » : la livraison choisie est celle qui part, et seule la liste de ses dates est
	 * active (le délégué de `form.pass-move`, `pass.js`).
	 */
	public function move(Delivery $eDelivery, \Collection $cDelivery, array $takenDates): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax('/pass/delivery:doMove', ['class' => 'pass-move']);

			$values = [];

			foreach($cDelivery as $eDeliveryMove) {
				$replaced = ($eDeliveryMove['dateInitial'] !== $eDeliveryMove['date']) ? ', '.s("à la place du {value}", PassUi::getDate($eDeliveryMove['dateInitial'])) : '';
				$values[$eDeliveryMove['id']] = mb_ucfirst(PassUi::getDate($eDeliveryMove['date'])).$replaced;
			}

			$h .= $form->group(s("Livraison"), $form->select('id', $values, $eDelivery['id'], ['required' => TRUE]));

			$dates = '';

			foreach($cDelivery as $eDeliveryMove) {

				$options = [];

				foreach($eDeliveryMove['moveDates'] as $date) {
					$options[$date] = mb_ucfirst(PassUi::getDate($date)).(in_array($date, $takenDates, TRUE) ? ', '.s("déjà une livraison") : '');
				}

				$selected = $eDeliveryMove->is($eDelivery);

				$dates .= '<div data-delivery="'.$eDeliveryMove['id'].'"'.($selected ? '' : ' class="hide"').'>';
					// `disabled` se pose ou s'omet : rendu à FALSE, l'attribut resterait vide et désactiverait la liste
					$dates .= $form->select('date', $options, NULL, $selected ? ['required' => TRUE] : ['required' => TRUE, 'disabled' => TRUE]);
					if($eDeliveryMove['sale']->notEmpty()) {
						$dates .= '<div class="form-info">'.s("La vente n°{value} passe à cette date.", $eDeliveryMove['sale']['document']).'</div>';
					}
				$dates .= '</div>';

			}

			$h .= $form->group(s("Nouvelle date"), $dates, ['data-wrapper' => 'date']);

			$h .= $form->group(content: $form->submit(s("Décaler la livraison")));

		$h .= $form->close();

		return new \Panel(
			id: 'panel-pass-move',
			title: s("Décaler une livraison"),
			subTitle: encode($eDelivery['pass']['customer']->getName()),
			body: $h
		);

	}

}
?>
