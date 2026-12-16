<?php
namespace pass;

class OfferUi {

	public function __construct() {

		\Asset::css('pass', 'pass.css');

	}

	public static function urlCreate(\structure\Structure $eStructure): string {
		return '/pass/offer:create?structure='.$eStructure['id'];
	}

	public static function urlUpdate(Offer $eOffer): string {
		return '/pass/offer:update?id='.$eOffer['id'];
	}

	// La console sous le filtre « Reste dû »
	public static function urlOwed(\structure\Structure $eStructure): string {
		return \structure\StructureUi::urlSellingPasses($eStructure).'?filter=owed';
	}

	public static function getConsoleTitle(\structure\Structure $eStructure, bool $canCreate): string {

		$create = $canCreate ?
			'<a href="'.self::urlCreate($eStructure).'" class="btn btn-secondary">'.\Asset::icon('plus-circle').' '.s("Nouvel abonnement").'</a>' :
			'';

		return \main\DesignUi::getPageHeader(s("Abonnements"), create: $create);

	}

	/**
	 * La console : les tuiles des dates passées qui ont encore une livraison à marquer ou à annuler, puis celles des prochaines
	 * dates, qui ouvrent la liste de préparation, puis une section par offre, les archivées qui ont des abonnés en
	 * cours après les actives, et le pli des autres archivées. Sous le filtre « Reste dû » (`$owedOnly`), le total en
	 * tête, puis les terminés et résiliés qui doivent `$cPassEnded`, puis les offres avec leurs seuls abonnés qui
	 * doivent (`PassLib::getOwed()`).
	 *
	 * @param array<string, array{open: int, closed: int}> $lateDates Par date passée, les livraisons à marquer et celles à annuler
	 * @param array<string, array{open: int, done: int, closed: int}> $nextDates Par date à venir, les livraisons à faire, les livrées et celles à annuler
	 */
	public function getConsole(\structure\Structure $eStructure, \Collection $cOffer, \Collection $ccPass, \Collection $cOfferArchived, array $lateDates, array $nextDates, bool $canCreate, string $search, bool $owedOnly, \Collection $cPassEnded, float $owed): string {

		$h = '<div class="pass-console pass-search-scope">';

		if($lateDates !== []) {

			$h .= '<h3 class="util-text-state util-deck-accent-warning">'.s("En retard").'</h3>';

			$h .= self::getLateFigures($eStructure, $lateDates);

		}

		if($nextDates !== []) {

			$h .= '<h3>'.s("Prochaines livraisons").'</h3>';

			$h .= self::getNextFigures($eStructure, $nextDates);

		}

		if($owedOnly or $cOffer->notEmpty()) {
			$h .= self::getFilter($eStructure, $owedOnly);
		}

		if($owedOnly) {

			$passes = $cPassEnded->count() + $ccPass->sum(fn(\Collection $cPass) => $cPass->count());

			if($passes > 0) {
				$h .= \main\DesignUi::getFigures([
					\main\DesignUi::getFigure(\util\TextUi::money($owed), s("Reste dû"), labelTop: TRUE, sublabel: p("{value} abonnement", "{value} abonnements", $passes)),
				], 'mb-2');
			} else {
				$h .= '<div class="util-empty"><p>'.s("Aucun abonné n'a de reste dû.").'</p></div>';
			}

		} else if($cOffer->empty()) {

			$h .= new \main\DesignUi()->getStart(
				\Asset::icon('basket'),
				s("Les abonnements"),
				'<p>'.s("Proposez un premier abonnement pour vendre à l'avance des livraisons à vos clients.").'</p>'.
				\main\DesignUi::getStartGains([
					['calendar-week', s("Les prochaines livraisons"), s("avec le nombre d'abonnés à livrer à chaque date")],
					['list-check', s("La liste de préparation"), s("ce qu'il faut préparer en tout, puis pour chaque abonné")],
					['receipt', s("Le suivi des règlements"), s("payés ou à régler, avec la facture de chaque règlement")],
				]),
				image: \Asset::image('main', 'friends/panier.svg'),
				buttons: $canCreate ? '<a href="'.self::urlCreate($eStructure).'" class="btn btn-primary btn-xl">'.s("Nouvel abonnement").'</a>' : NULL
			);

		}

		// Au stand, un carnet n'a pas de date : son abonné se retrouve ici par son nom, avant d'ouvrir sa fiche
		if($ccPass->notEmpty() or $cPassEnded->notEmpty()) {
			$h .= DeliveryUi::getSearch($search);
		}

		if($cPassEnded->notEmpty()) {
			$h .= '<div class="pass-search-offer">'.$this->getEnded($cPassEnded).'</div>';
		}

		foreach($cOffer as $eOffer) {
			$h .= '<div class="pass-search-offer">'.$this->getOffer($eOffer, $ccPass[$eOffer['id']] ?? new \Collection(), $owedOnly).'</div>';
		}

		if($cOfferArchived->notEmpty()) {
			$h .= $this->getArchived($cOfferArchived);
		}

		$h .= '</div>';

		return $h;

	}

	// Une tuile par date passée (`DeliveryLib::getLateDates()`) : le jour en tête, ce qui reste à marquer, puis les
	// livraisons à annuler, que la tuile compte quand plus rien n'est à marquer
	protected static function getLateFigures(\structure\Structure $eStructure, array $dates): string {

		$figures = [];

		foreach($dates as $date => $deliveries) {

			$marked = ($deliveries['open'] === 0);

			$figures[] = \main\DesignUi::getFigure(
				(string)($marked ? $deliveries['closed'] : $deliveries['open']),
				PassUi::getShortDate($date),
				DeliveryUi::urlDate($eStructure, $date),
				tone: 'todo',
				annotation: ($marked === FALSE and $deliveries['closed'] > 0) ? s("{value} à annuler", $deliveries['closed']) : '',
				labelTop: TRUE,
				sublabel: $marked ? s("à annuler") : s("à marquer")
			);

		}

		return \main\DesignUi::getFigures($figures, 'mb-2', layout: 'overflow');

	}

	/**
	 * Une tuile par date à venir (`DeliveryLib::getNextDates()`) : le jour en tête, le nombre d'abonnés encore attendus,
	 * puis ceux qui sont déjà livrés et les livraisons à annuler, restées sur une date que leur offre a fermée. Quand
	 * plus personne n'est attendu, la tuile compte ce qui reste à annuler, à la teinte de ce qui est à faire.
	 */
	protected static function getNextFigures(\structure\Structure $eStructure, array $dates): string {

		$figures = [];

		foreach($dates as $date => $deliveries) {

			$todo = ($deliveries['open'] === 0);

			$more = [];

			if($deliveries['done'] > 0) {
				$more[] = p("{value} livré", "{value} livrés", $deliveries['done']);
			}

			if($todo === FALSE and $deliveries['closed'] > 0) {
				$more[] = s("{value} à annuler", $deliveries['closed']);
			}

			$figures[] = \main\DesignUi::getFigure(
				(string)($todo ? $deliveries['closed'] : $deliveries['open']),
				PassUi::getShortDate($date),
				DeliveryUi::urlDate($eStructure, $date),
				tone: $todo ? 'todo' : '',
				annotation: implode(', ', $more),
				labelTop: TRUE,
				sublabel: $todo ? s("à annuler") : p("attendu", "attendus", $deliveries['open'])
			);

		}

		return \main\DesignUi::getFigures($figures, 'mb-2', layout: 'overflow');

	}

	// « En cours », la console de toujours, ou « Reste dû », le filtre de ceux qui doivent ; sans nombre, que seul le filtre lit
	protected static function getFilter(\structure\Structure $eStructure, bool $owedOnly): string {

		$h = \main\DesignUi::getFilterOption(s("En cours"), ['href' => \structure\StructureUi::urlSellingPasses($eStructure)], $owedOnly === FALSE);
		$h .= \main\DesignUi::getFilterOption(s("Reste dû"), ['href' => self::urlOwed($eStructure)], $owedOnly);

		return \main\DesignUi::getFilterOptions($h, 'mb-1');

	}

	// Sous le filtre « Reste dû », les abonnements terminés ou résiliés qui doivent, chacun avec son offre et son état
	protected function getEnded(\Collection $cPass): string {

		$h = \main\DesignUi::getTitle(NULL, '<div><h3>'.s("Terminés ou résiliés").' '.\main\DesignUi::getCounter('<span class="pass-search-count" data-total="'.$cPass->count().'">'.$cPass->count().'</span>').'</h3></div>', class: 'mt-2');

		$h .= '<table class="util-table-stack util-list-cards">';
			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Client").'</th>';
					$h .= '<th class="text-end">'.s("Reste dû").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';
			$h .= '<tbody>';

				foreach($cPass as $ePass) {

					$h .= '<tr>';
						$h .= '<td class="util-list-subject">';
							$h .= '<a href="'.PassUi::url($ePass).'">'.encode($ePass['customer']->getName()).'</a> '.PassUi::getStatus($ePass);
							$h .= '<div class="util-annotation">'.encode($ePass['offer']['name']).'</div>';
							$h .= self::getPaymentLate($ePass);
						$h .= '</td>';
						$h .= '<td class="text-end" data-label="'.s("Reste dû").'"><b>'.\util\TextUi::money($ePass['owed']).'</b></td>';
					$h .= '</tr>';

				}

			$h .= '</tbody>';
		$h .= '</table>';

		return $h;

	}

	// Une échéance passée non réglée, à l'encre d'alerte comme la prochaine livraison en retard
	protected static function getPaymentLate(Pass $ePass): string {

		if($ePass['paymentLate'] === NULL) {
			return '';
		}

		return '<div class="util-annotation"><b class="util-text-state util-deck-accent-warning">'.s("Échéance du {value} en retard", \util\DateUi::numeric($ePass['paymentLate'], \util\DateUi::DAY_MONTH)).'</b></div>';

	}

	protected function getOffer(Offer $eOffer, \Collection $cPass, bool $owedOnly): string {

		$detail = self::getDetail($eOffer);

		$period = self::getStartsPeriod($eOffer);

		if($period !== NULL) {
			$detail .= '<br/>'.$period;
		}

		if($eOffer['nextCommon'] !== NULL) {
			$detail .= '<br/>'.s("Prochaine livraison le {value}", PassUi::getDate($eOffer['nextCommon']));
		}

		$closedDates = $eOffer->getClosedDatesNext();

		if($closedDates !== []) {

			$links = array_map(fn(string $date) => s("le {value}", '<a href="'.DeliveryUi::urlDate($eOffer['structure'], $date).'">'.PassUi::getDate($date).'</a>'), $closedDates);
			$last = array_pop($links);

			$detail .= '<br/>'.s("Pas de livraison {value}", ($links === []) ? $last : s("{list} et {last}", ['list' => implode(', ', $links), 'last' => $last]));

		}

		$closed = ($eOffer->isOpen() === FALSE);

		$archived = ($eOffer['status'] === Offer::ARCHIVED);

		// Les gestes de l'offre en disques légendés à droite de son titre, comme les gestes d'une fiche, et non dans une
		// colonne : l'offre garde la largeur de son tableau. « Modifier » vient en dernier, « Archiver » est au pied de
		// son panneau. Une offre archivée n'a que « Réactiver ».
		$actions = '';

		if($eOffer->assertSubscribe()) {
			$actions .= \main\DesignUi::getDiscLink(s("Ajouter un abonné"), 'plus-circle', ['href' => PassUi::urlCreate($eOffer)]);
		}

		if($eOffer->assertCloseDate()) {
			$actions .= \main\DesignUi::getDiscLink(s("Fermer une date"), 'calendar-x', ['href' => '/pass/delivery:closeDate?structure='.$eOffer['structure']['id'].'&offer='.$eOffer['id']]);
		}

		if($eOffer->assertUpdate()) {
			$actions .= \main\DesignUi::getDiscLink(s("Modifier"), 'pencil', ['href' => self::urlUpdate($eOffer)]);
		}

		if($eOffer->assertReactivate()) {
			$actions .= \main\DesignUi::getDiscLink(s("Réactiver"), 'arrow-clockwise', self::getReactivateAttributes($eOffer));
		}

		$count = '<span class="pass-search-count" data-total="'.$cPass->count().'">'.$cPass->count().'</span>';

		$h = \main\DesignUi::getTitle(
			NULL,
			'<div>'.
				'<h3>'.encode($eOffer['name']).($cPass->notEmpty() ? ' '.\main\DesignUi::getCounter($count) : '').
					($archived ? ' <span class="badge badge-expired badge-dot">'.s("Archivé").'</span>' : ($closed ? ' <span class="badge badge-expired badge-dot">'.s("Fermé aux nouveaux abonnés").'</span>' : '')).
				'</h3>'.
				'<div class="util-annotation">'.$detail.'</div>'.
			'</div>',
			$actions !== '' ? '<div class="util-record-actions util-discs">'.$actions.'</div>' : '',
			'mt-2'
		);

		if($cPass->empty()) {
			$h .= '<div class="util-empty"><p>'.s("Aucun abonné.").'</p></div>';
			return $h;
		}

		$column = ($eOffer['nextCommon'] === NULL);

		$h .= '<table class="tr-bordered util-table-stack util-list-cards">';
			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Client").'</th>';
					$h .= '<th class="text-end pass-console-remaining">'.s("À venir").'</th>';
					if($owedOnly) {
						$h .= '<th class="text-end pass-console-remaining">'.s("Reste dû").'</th>';
					}
					if($column) {
						$h .= '<th class="pass-console-next">'.s("Prochaine livraison").'</th>';
					}
				$h .= '</tr>';
			$h .= '</thead>';
			$h .= '<tbody>';

				foreach($cPass as $ePass) {

					$h .= '<tr>';
						$h .= '<td class="util-list-subject">';
							$h .= '<a href="'.PassUi::url($ePass).'">'.encode($ePass['customer']->getName()).'</a>';
							// Le règlement que dit la fiche (`PaymentLib::fillSettled()`), et non l'état de la vente ; sous le filtre
							// « Reste dû », la colonne chiffre le reste dû à la place de la pastille
							if($ePass['settledStatus'] === \selling\Sale::OVERPAID) {
								$h .= ' <span class="badge badge-warning badge-dot">'.s("Trop-perçu").'</span>';
							} else if(
								$owedOnly === FALSE and
								$ePass->isUnsettled()
							) {
								$h .= ' <span class="badge badge-warning badge-dot">'.s("Reste dû").'</span>';
							}
							$h .= self::getPaymentLate($ePass);
							// Une livraison restée sur une date fermée (`PassLib::fillNextClosed()`), que la fiche annule
							if($ePass['nextClosed'] !== NULL) {
								$h .= '<div class="util-annotation"><b class="util-text-state util-deck-accent-warning"><a href="'.PassUi::url($ePass).'">'.s("Livraison du {value} à annuler, la date est fermée", \util\DateUi::textual($ePass['nextClosed'], PassUi::getDateFormat($ePass['nextClosed']))).'</a></b></div>';
							}
						$h .= '</td>';
						$h .= '<td class="text-end" data-label="'.s("À venir").'">'.$ePass['planned'].'</td>';
						if($owedOnly) {
							$h .= '<td class="text-end" data-label="'.s("Reste dû").'"><b>'.\util\TextUi::money($ePass['owed']).'</b></td>';
						}
						if($column) {
							// Sans autre livraison que celle de la date fermée, la colonne n'a rien à dire : « À la demande » est le rythme d'une offre COUNT
							$h .= '<td data-label="'.s("Prochaine livraison").'">'.(($ePass['next'] === NULL and $ePass['nextClosed'] !== NULL) ? '' : $this->getNext($ePass)).'</td>';
						}
					$h .= '</tr>';

				}

			$h .= '</tbody>';
		$h .= '</table>';

		return $h;

	}

	// Le pli des offres archivées sans abonné en cours, comme « Contrats archivés » d'une AMAP
	protected function getArchived(\Collection $cOffer): string {

		$rows = '';

		foreach($cOffer as $eOffer) {

			$rows .= '<div class="util-deck-row">';
				$rows .= '<div class="util-deck-row-name">'.encode($eOffer['name']).'<div class="util-annotation">'.self::getDetail($eOffer).'</div></div>';
				if($eOffer->assertReactivate()) {
					$rows .= '<div class="util-deck-gestures"><a '.attrs(self::getReactivateAttributes($eOffer)).' class="btn btn-sm btn-outline-primary">'.s("Réactiver").'</a></div>';
				}
			$rows .= '</div>';

		}

		return '<div class="mt-3">'.\amap\DistributionUi::getDeckGroup(s("Abonnements archivés"), p("{value} abonnement", "{value} abonnements", $cOffer->count()), $cOffer->count(), $rows, FALSE).'</div>';

	}

	protected static function getReactivateAttributes(Offer $eOffer): array {

		return [
			'data-ajax' => '/pass/offer:doUpdateStatus',
			'post-id' => $eOffer['id'],
			'post-status' => Offer::ACTIVE,
		];

	}

	// Une prochaine livraison passée est en retard, à l'encre d'alerte comme sur la fiche de l'abonné
	protected function getNext(Pass $ePass): string {

		if($ePass['next'] === NULL) {
			return s("À la demande");
		}

		$date = PassUi::getShortDate($ePass['next']);

		// En retard, elle mène à la liste de préparation de sa date, où elle se marque livrée
		return $ePass->isNextLate() ? '<a href="'.DeliveryUi::urlDate($ePass['structure'], $ePass['next']).'"><b class="util-text-state util-deck-accent-warning">'.s("{value} en retard", $date).'</b></a>' : $date;

	}

	// La période où peut tomber la première livraison d'un abonné, sur une offre à rythme qui en a une.
	public static function getStartsPeriod(Offer $eOffer): ?string {

		if($eOffer->isRhythm() === FALSE) {
			return NULL;
		}

		$start = ($eOffer['startsStartAt'] === NULL) ? NULL : \util\DateUi::textual($eOffer['startsStartAt'], PassUi::getDateFormat($eOffer['startsStartAt']));
		$end = ($eOffer['startsEndAt'] === NULL) ? NULL : \util\DateUi::textual($eOffer['startsEndAt'], PassUi::getDateFormat($eOffer['startsEndAt']));

		if($start !== NULL and $end !== NULL) {
			return s("Démarrage possible du {start} au {end}", ['start' => $start, 'end' => $end]);
		} else if($start !== NULL) {
			return s("Démarrage possible à partir du {start}", ['start' => $start]);
		} else if($end !== NULL) {
			return s("Démarrage possible jusqu'au {end}", ['end' => $end]);
		} else {
			return NULL;
		}

	}

	// Les livraisons de l'offre, avec son prix, ou sans lui pour les livraisons figées du panneau « Modifier ».
	public static function getDetail(Offer $eOffer, bool $withPrice = TRUE): string {

		$price = $withPrice ?
			p("{value} livraison pour {price}", "{value} livraisons pour {price}", $eOffer['deliveries'], ['price' => \util\TextUi::money($eOffer['price'])]) :
			p("{value} livraison", "{value} livraisons", $eOffer['deliveries']);

		if($eOffer->isCount()) {
			return s("{price}, à la demande", ['price' => $price]);
		}

		if($eOffer->isList()) {

			if(count($eOffer['dates']) === 1) {
				return s("{price}, le {date}", ['price' => $price, 'date' => PassUi::getDate($eOffer['dates'][0])]);
			}

			return s("{price}, du {start} au {end}", [
				'price' => $price,
				'start' => \util\DateUi::textual($eOffer['dates'][0], PassUi::getDateFormat($eOffer['dates'][0])),
				'end' => \util\DateUi::textual($eOffer['dates'][count($eOffer['dates']) - 1], PassUi::getDateFormat($eOffer['dates'][count($eOffer['dates']) - 1])),
			]);

		}

		$day = mb_strtolower(\util\DateUi::getDayName($eOffer['weekday']));

		return match($eOffer['frequency']) {
			Offer::W1 => s("{price}, chaque {day}", ['price' => $price, 'day' => $day]),
			Offer::W2, Offer::W3, Offer::W4 => s("{price}, un {day} toutes les {weeks} semaines", ['price' => $price, 'day' => $day, 'weeks' => substr($eOffer['frequency'], 1)]),
			Offer::M1 => s("{price}, chaque mois, un {day}", ['price' => $price, 'day' => $day]),
		};

	}

	/**
	 * « Nouvel abonnement », deux marches d'un même formulaire (`PassOfferTunnel`, `offer.js`) : les livraisons, puis le
	 * contenu et le prix. La grille des dates de « Personnaliser » et la valeur du contenu se calculent dans la page, à
	 * partir des champs, sans aller-retour.
	 */
	public function create(Offer $eOffer, \Collection $cProduct, int $products): string {

		$eStructure = $eOffer['structure'];

		// Les marches se chargent après `onboarding.js`, dont elles héritent.
		\Asset::css('main', 'onboarding.css');
		\Asset::js('main', 'onboarding.js');
		\Asset::js('pass', 'offer.js');

		$form = new \util\FormUi();

		$h = '<div class="onboarding pass-tunnel" data-step="1" onrender="PassOfferTunnel.start(this)">';
			$h .= '<div class="onboarding-bound text-end text-sm"><a href="'.\structure\StructureUi::urlSellingPasses($eStructure).'" class="onboarding-header-skip">'.s("Annuler").'</a></div>';
			$h .= '<div class="onboarding-panel onboarding-panel-plain">';
				$h .= '<div class="onboarding-steps">';

					$h .= self::getProgress([1 => s("Les livraisons"), 2 => s("Le contenu")]);

					$h .= $form->openAjax('/pass/offer:doCreate', ['id' => 'pass-offer-create']);

						$h .= $form->hidden('structure', $eStructure);

						$h .= '<div class="onboarding-step is-current" data-step="1">';
							$h .= '<h2>'.s("Quelles livraisons ?").'</h2>';
							$h .= $this->getDeliveriesFields($form, $eOffer);
							$h .= '<div class="onboarding-footer">';
								$h .= '<div class="onboarding-footer-main"><a class="btn btn-primary" data-onboarding-next>'.s("Continuer").' '.\Asset::icon('arrow-right').'</a></div>';
							$h .= '</div>';
						$h .= '</div>';

						$h .= '<div class="onboarding-step" data-step="2">';
							$h .= '<h2>'.s("Que contient chaque livraison ?").'</h2>';
							$h .= $this->getContentFields($form, $eOffer, $cProduct, $products);
							$h .= '<div class="onboarding-footer">';
								$h .= '<div class="onboarding-footer-main">'.$form->submit(s("Créer l'abonnement")).'</div>';
							$h .= '</div>';
						$h .= '</div>';

					$h .= $form->close();

				$h .= '</div>';
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	protected static function getProgress(array $steps): string {

		$h = '<div class="onboarding-progress">';

			$h .= '<div class="onboarding-stepper">';
				foreach($steps as $step => $name) {
					$h .= '<span data-step="'.$step.'"'.($step === 1 ? ' class="is-current"' : '').'></span>';
				}
			$h .= '</div>';

			$h .= '<div class="onboarding-progress-label onboarding-progress-names">';
				foreach($steps as $step => $name) {
					$h .= '<span data-onboarding-name="'.$step.'"'.($step === 1 ? ' class="is-current"' : '').'>'.$name.'</span>';
				}
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les livraisons de la création, reprises par le panneau « Modifier » d'une offre jamais souscrite (`$panel`), qui
	 * pose le nom en tête et range la forme dans la colonne des libellés comme ses autres champs. `$period` ouvre
	 * « Personnaliser » sur les dates d'une liste, et vaut aujourd'hui et les six semaines qui suivent sinon.
	 */
	protected function getDeliveriesFields(\util\FormUi $form, Offer $eOffer, ?array $period = NULL, bool $panel = FALSE): string {

		$period ??= [
			'start' => \Clock::date(),
			'end' => date('Y-m-d', strtotime(\Clock::date().' + 41 days')),
			'weekdays' => [$eOffer['weekday']],
		];

		// Les deux formes en tuiles, comme la première question du tunnel « Ouvrir un contrat » de l'AMAP
		// (`ContractUi::getProfileField()`) : `nested` les soustrait aux deux colonnes, elles tiennent la largeur.
		// `required` évite l'option « Aucun » que `radios()` ajoute d'office. Chaque option porte sa clé pour libellé :
		// `callbackRadioContent` ne reçoit que le libellé, et c'est la clé qui désigne la tuile.
		$cards = '<div class="onboarding-tiles">';
			$cards .= $form->radios('type', [Offer::DATES => Offer::DATES, Offer::COUNT => Offer::COUNT], $eOffer['type'], [
				'required' => TRUE,
				'callbackRadioContent' => fn(string $type) => \main\DesignUi::getOnboardingTile(self::p('type')->values[$type], match($type) {
					Offer::DATES => s("Les livraisons suivent un rythme ou des dates choisies."),
					Offer::COUNT => s("Sans date fixée, chaque livraison est décomptée quand elle est faite."),
				})
			]);
		$cards .= '</div>';

		if($panel) {
			$h = $form->group(self::p('type')->label, $cards, ['data-wrapper' => 'type']);
		} else {
			$h = $form->group(content: $cards, attributes: ['data-wrapper' => 'type'], nested: TRUE);
			// `required` arrête « Continuer » sur un nom vide (`PassOfferTunnel.next()`), que l'envoi refuserait une marche plus loin
			$h .= $form->dynamicGroup($eOffer, 'name', function(\PropertyDescriber $d) {
				$d->attributes = ['required' => TRUE];
			});
		}

		$h .= $form->dynamicGroup($eOffer, 'deliveries');

		$h .= '<div class="pass-tunnel-dates">';

			$h .= $form->group(
				self::p('frequency')->label,
				$form->select('frequency', self::p('frequency')->values, $eOffer['frequency'] ?? '', ['required' => TRUE]).
				'<div class="pass-tunnel-weekday"><div class="util-filter-options-field mt-1">'.$form->radios('weekday', self::getWeekdays(), $eOffer['weekday'], ['required' => TRUE]).'</div></div>',
				['data-wrapper' => 'frequency weekday']
			);

			$h .= '<div class="pass-tunnel-starts">'.self::getStartsField($form, $eOffer).'</div>';

			$h .= '<div class="pass-tunnel-custom">';

				$h .= $form->group(
					s("Période"),
					$form->inputGroup(
						$form->addon(s("Du")).
						$form->date('periodStart', $period['start']).
						$form->addon(s("au")).
						$form->date('periodEnd', $period['end'])
					).
					'<div class="util-filter-options-field mt-1">'.$form->checkboxes('periodWeekdays[]', self::getWeekdays(), $period['weekdays'], ['all' => FALSE]).'</div>'
				);

				$h .= '<div data-wrapper="dates">';
					$h .= \main\DesignUi::getTitle(NULL, '<h4 class="pass-tunnel-dates-count" data-format-one="'.encode(s("{value} date choisie sur {total}", ['value' => '{value}', 'total' => '{total}'])).'" data-format-many="'.encode(s("{value} dates choisies sur {total}", ['value' => '{value}', 'total' => '{total}'])).'"></h4>', class: 'mt-2');
					$h .= '<div class="util-dates pass-tunnel-dates-grid" data-checked="'.encode(json_encode($eOffer['dates'] ?? [])).'"></div>';
				$h .= '</div>';

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	// Les jours de la semaine, du lundi au dimanche
	protected static function getWeekdays(): array {

		$weekdays = [];

		for($weekday = 1; $weekday <= 7; $weekday++) {
			$weekdays[$weekday] = \util\DateUi::getDayNameShort($weekday);
		}

		return $weekdays;

	}

	protected function getContentFields(\util\FormUi $form, Offer $eOffer, \Collection $cProduct, int $products): string {

		if($products === 0) {
			return '<div class="util-empty"><p>'.s("Aucun produit ne peut entrer dans un abonnement : il faut un produit actif, vendu aux particuliers à un prix.").'</p></div>';
		}

		$h = $this->getContentTable($form, $eOffer, new \Collection(), $cProduct, $products);

		$h .= '<div class="mt-2">';
			$h .= self::getPriceField($form, NULL);
			$h .= self::getPaymentModeFields($form, $eOffer);
			$h .= self::getShopsField($form, $eOffer);
		$h .= '</div>';

		return $h;

	}

	protected static function getPriceField(\util\FormUi $form, ?float $price): string {

		return $form->group(
			self::p('price')->label,
			$form->inputGroup($form->number('price', $price, ['step' => 0.01, 'min' => 0.01]).$form->unit('€')).
			'<div class="form-info pass-tunnel-value" data-format="'.encode(s("Le contenu vaut {value} pour les {deliveries} livraisons.", ['value' => '{value}', 'deliveries' => '{deliveries}'])).'"></div>',
			['data-wrapper' => 'price']
		);

	}

	/**
	 * Le mode de règlement en tuiles, comme la forme, puis la recharge de la cagnotte, montrée sous la cagnotte seule
	 * (`PassOfferForm.render()`), dans les mots de l'AMAP (`\amap\ContractUi::getPaymentWalletOnline()`). Le lien n'est
	 * montré qu'à qui gère la structure, le réglage des cagnottes étant le sien.
	 */
	protected static function getPaymentModeFields(\util\FormUi $form, Offer $eOffer): string {

		$eOffer->expects(['paymentMode', 'structure']);

		$eStructure = $eOffer['structure'];

		$cards = '<div class="onboarding-tiles">';
			$cards .= $form->radios('paymentMode', [Offer::SUBSCRIPTION => Offer::SUBSCRIPTION, Offer::WALLET => Offer::WALLET], $eOffer['paymentMode'], [
				'required' => TRUE,
				'callbackRadioContent' => fn(string $mode) => \main\DesignUi::getOnboardingTile(self::p('paymentMode')->values[$mode], match($mode) {
					Offer::SUBSCRIPTION => s("Le client règle l'abonnement en une ou plusieurs échéances."),
					Offer::WALLET => s("Chaque livraison faite débite sa part de la cagnotte."),
				})
			]);
		$cards .= '</div>';

		$h = $form->group(self::p('paymentMode')->label, $cards, ['data-wrapper' => 'paymentMode']);

		$walletOnline = $eStructure->conf(\selling\Configuration::class)['walletOnline'];

		$online = '<p class="mb-0">';

			$online .= $walletOnline ?
				s("Vos clients rechargent leur cagnotte par carte.") :
				s("Vos clients rechargent leur cagnotte au retrait, la recharge par carte n'est pas ouverte.");

			if($eStructure->canManage()) {
				$online .= ' <a href="/selling/configuration:updateWallet?id='.$eStructure['id'].'">'.($walletOnline ? s("Paramétrer la recharge par carte") : s("Ouvrir la recharge par carte")).'</a>';
			}

		$online .= '</p>';

		$h .= $form->group(s("Recharge de la cagnotte"), $online, [
			'data-wrapper' => 'walletOnline',
			'for' => FALSE,
			'class' => $eOffer->isWallet() ? '' : 'hide'
		]);

		return $h;

	}

	// Le contenu de l'offre, coché avec ses quantités, puis les autres produits qui peuvent y entrer
	protected function getContentTable(\util\FormUi $form, Offer $eOffer, \Collection $cOfferProduct, \Collection $cProduct, int $products): string {

		// Le tableau des produits de la marche d'un contrat d'AMAP (`ContractProductUi::createTunnel()`), sa quantité
		// dite par livraison. Trop nombreux, les produits ne s'y listent pas : la recherche ajoute chaque produit choisi
		// (`getContentSearch()`), dont le rang est rendu par le serveur.
		$h = '<div data-wrapper="products">';

			$h .= '<div class="util-table util-table-even pass-tunnel-products util-table-stack util-table-stack-compact util-list-cards">';

				$h .= '<div class="util-table-head">';
					$h .= '<div></div>';
					$h .= '<div>'.s("Produit").'</div>';
					$h .= '<div class="text-end">'.s("Prix").'</div>';
					$h .= '<div>'.s("Quantité par livraison").'</div>';
					$h .= '<div></div>';
				$h .= '</div>';

				foreach($cOfferProduct as $eOfferProduct) {
					$h .= $this->getContentProduct($form, $eOfferProduct['product'], TRUE, $eOfferProduct['number']);
				}

				foreach($cProduct as $eProduct) {
					$h .= $this->getContentProduct($form, $eProduct, FALSE);
				}

				if($products > Offer::PRODUCTS_LISTED) {
					$h .= $this->getContentSearch($form, $eOffer);
				}

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	// Le rang d'un produit du contenu, coché quand la recherche vient de le choisir (`offer:addProduct`) ou qu'il est déjà dans l'offre, avec sa quantité.
	// Un produit de l'offre sorti du catalogue peut ne plus avoir de prix particulier : il ne compte pas dans la valeur du contenu.
	public function getContentProduct(\util\FormUi $form, \product\Product $eProduct, bool $checked, ?float $number = NULL): string {

		$unit = \product\UnitUi::getSingular($eProduct['unit'], short: TRUE);

		$h = '<div class="util-table-row pass-tunnel-product" data-product="'.$eProduct['id'].'">';
			$h .= \main\DesignUi::getCheckbox('div', '<label>'.$form->inputCheckbox('products[]', $eProduct['id'], ['checked' => $checked]).'</label>');
			$h .= '<div>';
				$h .= '<div class="pass-tunnel-product-name">';
					$h .= \product\ProductUi::getProfileIcon($eProduct['profile'], '1.5rem');
					$h .= '<b>'.encode($eProduct->getName()).'</b>';
				$h .= '</div>';
				// Un produit sorti du catalogue reste au contenu jusqu'à ce que le producteur le décoche, et dit pourquoi,
				// comme la composition de l'étal : un abonnement se vend aux particuliers
				$h .= \selling\ItemUi::getProductState(new \selling\Sale(['type' => \selling\Customer::PRIVATE]), $eProduct);
			$h .= '</div>';
			$h .= '<div class="text-end util-table-stack-block" data-label="'.s("Prix").'">'.(($eProduct['privatePrice'] === NULL) ? '' : \util\TextUi::money($eProduct['privatePrice']).\product\UnitUi::getBy($eProduct['unit'])).'</div>';
			$h .= '<div class="pass-tunnel-quantity" data-label="'.s("Quantité par livraison").'">';
				$h .= $form->group(
					content: $form->inputGroup(
						$form->number('number['.$eProduct['id'].']', $number, [
							'class' => 'form-number-short',
							'step' => 0.01,
							'min' => 0.01,
							'disabled' => ($checked === FALSE),
							'data-price' => $eProduct['privatePrice'],
						]).
						($unit === '' ? '' : $form->unit(encode($unit)))
					),
					attributes: ['data-wrapper' => 'number['.$eProduct['id'].']'],
					nested: TRUE
				);
			$h .= '</div>';
			$h .= '<div></div>';
		$h .= '</div>';

		return $h;

	}

	// La recherche qui ajoute un produit au contenu, sous ses rangs, comme celle d'un contrat d'AMAP (`ContractProductUi::getTunnelSearch()`).
	protected function getContentSearch(\util\FormUi $form, Offer $eOffer): string {

		[
			'query' => $query,
			'results' => $results
		] = $form->autocomplete('productAdded', '/pass/offer:queryProduct', [
			'structure' => $eOffer['structure']['id'],
		] + ($eOffer->exists() ? ['id' => $eOffer['id']] : []), NULL, [], FALSE, FALSE, [
			'id' => 'pass-tunnel-product',
			'placeholder' => s("Tapez un nom de produit")
		]);

		$h = '<div class="util-table-row util-table-add-entry" id="pass-tunnel-search">';
			$h .= '<div></div>';
			$h .= '<div class="pass-tunnel-add">'.$form->inputGroup($form->addon(\Asset::icon('box')).$query).$results.'</div>';
			$h .= str_repeat('<div></div>', 3);
		$h .= '</div>';

		return $h;

	}

	/**
	 * La période où peut tomber la première livraison et le délai qui la sépare de l'ajout de l'abonné, sous un seul
	 * libellé : les deux lignes bornent la même date, celle que le panneau d'ajout appelle « Première livraison ».
	 */
	protected static function getStartsField(\util\FormUi $form, Offer $eOffer): string {

		return $form->group(
			s("Démarrage possible"),
			$form->inputGroup(
				$form->addon(s("Du")).
				$form->date('startsStartAt', $eOffer['startsStartAt']).
				$form->addon(s("au")).
				$form->date('startsEndAt', $eOffer['startsEndAt'])
			).
			$form->inputGroup(
				$form->number('startsDelay', $eOffer['startsDelay'], ['class' => 'form-number-short', 'step' => 1, 'min' => 0]).
				$form->addon(s("jours au plus tôt après l'ajout de l'abonné")),
				['class' => 'mt-1']
			).
			'<div class="form-info">'.s("Facultatif").'</div>',
			['data-wrapper' => 'startsStartAt startsEndAt startsDelay']
		);

	}

	/**
	 * Les boutiques pour particuliers de la structure, où le client souscrit et paie par carte. Une boutique qui ne peut
	 * pas vendre l'offre reste dans la liste avec sa raison et le lien vers ses paramètres, sa case éteinte, sauf si
	 * l'offre la porte déjà : elle la garde, se décoche encore, et l'offre y revient avec la carte. Un règlement par la
	 * cagnotte, figé dès le premier abonné (`$wallet`), ne laisse que sa raison, sans case : la carte ne le paie pas.
	 */
	protected static function getShopsField(\util\FormUi $form, Offer $eOffer, bool $wallet = FALSE): string {

		$eOffer->expects(['structure', 'shops', 'cShop']);

		// Une offre en cagnotte ne se vend dans aucune boutique : la rangée le dit, sans case, et poste une liste vide
		if($wallet) {

			$content = $form->hidden('shops[]', '');
			$content .= '<p class="mb-0">'.s("Non, la boutique encaisse par carte et jamais par la cagnotte.").'</p>';

			return $form->group(self::p('shops')->label, $content, ['data-wrapper' => 'shops', 'for' => FALSE]);

		}

		$cShop = $eOffer['cShop'];

		if($cShop->empty()) {

			$content = '<p class="mb-0">'.s("Vous n'avez pas de boutique pour particuliers.").' <a href="/shop/:create?structure='.$eOffer['structure']['id'].'">'.s("Nouvelle boutique").'</a></p>';

			return $form->group(self::p('shops')->label, $content, ['for' => FALSE]);

		}

		$content = $form->checkboxes('shops[]', $cShop, $eOffer['shops'], [
			'all' => FALSE,
			'postEmpty' => TRUE,
			'callbackCheckboxContent' => function(\shop\Shop $eShop) use($eOffer): string {

				if(in_array($eShop['id'], $eOffer['shops'], TRUE)) {
					$reason = match($eShop['passRefused']) {
						NULL => '',
						Offer::REFUSED_CARD => s("N'accepte plus la carte bancaire et ne propose plus cet abonnement"),
						Offer::REFUSED_PARTNER => s("Encaisse la carte par SumUp et ne propose plus cet abonnement"),
					};
				} else {
					$reason = match($eShop['passRefused']) {
						NULL => '',
						Offer::REFUSED_CARD => s("N'accepte pas la carte bancaire"),
						Offer::REFUSED_PARTNER => s("Encaisse la carte par SumUp, que l'abonnement ne propose pas"),
					};
				}

				if($reason !== '') {
					$reason .= ' · <a href="/shop/configuration:update?id='.$eShop['id'].'">'.s("Paramétrer la boutique").'</a>';
				}

				return \util\FormUi::radioOption(encode($eShop['name']), $reason);

			},
			'callbackCheckboxAttributes' => fn(\shop\Shop $eShop) => (
				$eShop['passRefused'] === NULL or
				in_array($eShop['id'], $eOffer['shops'], TRUE)
			) ? [] : ['disabled' => 'disabled'],
		]);

		return $form->group(self::p('shops')->label, $content, ['data-wrapper' => 'shops', 'for' => FALSE]);

	}

	/**
	 * « Modifier l'abonnement » : les champs de la création, préremplis. Les livraisons ne se modifient que sur une
	 * offre jamais souscrite, et sont dites en texte sinon ; le démarrage n'existe que sur un rythme. « Archiver » est
	 * au pied, sa confirmation dit combien d'abonnés restent livrés.
	 */
	public function update(Offer $eOffer, \Collection $cProduct, int $products, ?array $period): \Panel {

		$eOffer->expects(['subscribed', 'passesActive', 'cOfferProduct']);

		$deliveries = $eOffer->acceptUpdateDeliveries();

		\Asset::css('main', 'onboarding.css');
		\Asset::js('main', 'onboarding.js');
		\Asset::js('pass', 'offer.js');

		$form = new \util\FormUi();

		$h = $form->openAjax('/pass/offer:doUpdate', [
			'class' => 'pass-offer-update',
			'data-deliveries' => $eOffer['deliveries'],
			'onrender' => 'PassOfferForm.render(this, false)',
		]);

			$h .= $form->hidden('id', $eOffer);
			$h .= $form->hidden('structure', $eOffer['structure']);

			$h .= $form->dynamicGroup($eOffer, 'name');

			if($deliveries) {
				$h .= $this->getDeliveriesFields($form, $eOffer, $period, TRUE);
			} else {

				$h .= $form->group(s("Livraisons"), self::getDetail($eOffer, FALSE));

				if($eOffer->isRhythm()) {
					$h .= self::getStartsField($form, $eOffer);
				}

			}

			$h .= $form->group(s("Contenu de chaque livraison"), $this->getContentTable($form, $eOffer, $eOffer['cOfferProduct'], $cProduct, $products));
			$h .= self::getPriceField($form, $eOffer['price']);

			// Comme les livraisons, le mode de règlement se lit en texte dès le premier abonné
			if($eOffer->acceptUpdatePaymentMode()) {
				$h .= self::getPaymentModeFields($form, $eOffer);
			} else {
				$h .= $form->group(self::p('paymentMode')->label, self::p('paymentMode')->values[$eOffer['paymentMode']]);
			}

			$h .= self::getShopsField($form, $eOffer, wallet: ($eOffer['paymentMode'] === Offer::WALLET and $eOffer->acceptUpdatePaymentMode() === FALSE));

			$rule = ($eOffer['passesActive'] > 0) ?
				'<div class="util-block-info mt-1 mb-1">'.p("L'abonné en cours garde son prix et son contenu. Le changement vaut pour les prochains abonnés et les renouvellements.", "Les {value} abonnés en cours gardent leur prix et leur contenu. Le changement vaut pour les prochains abonnés et les renouvellements.", $eOffer['passesActive']).'</div>' :
				'';

			$confirm = ($eOffer['passesActive'] > 0) ?
				p("Plus personne ne pourra s'abonner ni renouveler. L'abonné en cours est livré jusqu'à sa dernière livraison. Archiver ?", "Plus personne ne pourra s'abonner ni renouveler. Les {value} abonnés en cours sont livrés jusqu'à leur dernière livraison. Archiver ?", $eOffer['passesActive']) :
				s("Plus personne ne pourra s'abonner ni renouveler. Archiver ?");

			$h .= $form->group(
				content: $rule.\main\DesignUi::getActionBar($form->submit(s("Enregistrer")), '<a data-ajax="/pass/offer:doUpdateStatus" post-id="'.$eOffer['id'].'" post-status="'.Offer::ARCHIVED.'" class="btn btn-outline-primary" data-confirm="'.encode($confirm).'">'.s("Archiver").'</a>')
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-pass-offer-update',
			title: s("Modifier l'abonnement"),
			body: $h
		);

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Offer::model()->describer($property, [
			'name' => s("Nom de l'abonnement"),
			'type' => s("Forme"),
			'deliveries' => s("Nombre de livraisons"),
			'frequency' => s("Rythme"),
			'weekday' => s("Jour"),
			'dates' => s("Dates"),
			'price' => s("Prix de l'abonnement"),
			'paymentMode' => s("Règlement"),
			'shops' => s("En vente en ligne"),
		]);

		switch($property) {

			case 'type' :
				$d->values = [
					Offer::DATES => s("À dates fixes"),
					Offer::COUNT => s("Un nombre de livraisons"),
				];
				break;

			case 'paymentMode' :
				$d->values = [
					Offer::SUBSCRIPTION => s("À la souscription"),
					Offer::WALLET => s("Par la cagnotte du client"),
				];
				break;

			case 'frequency' :
				$d->values = [
					Offer::W1 => s("Chaque semaine"),
					Offer::W2 => s("Toutes les 2 semaines"),
					Offer::W3 => s("Toutes les 3 semaines"),
					Offer::W4 => s("Toutes les 4 semaines"),
					Offer::M1 => s("Chaque mois"),
					'' => s("Personnaliser"),
				];
				break;

		}

		return $d;

	}

}
?>
