<?php
namespace amap;

/**
 * L'onglet Règlements d'une AMAP côté producteur, un tableau par mode de règlement, et la page
 * Cagnottes du bureau, qui en reprend le tableau Cagnotte (`WalletUi::getModeTable()`). Ce qui est
 * dû au producteur, hors la cagnotte, ne se lit que chez lui.
 */
class SubscriptionPaymentUi {

	/** Le nombre d'adhérents dont les rangs restent ouverts dans « Chèques à remettre », les autres se repliant. */
	private const CHECKS_OPEN = 3;

	public function __construct() {
		\Asset::css('amap', 'subscription.css');
		\Asset::js('amap', 'subscriptionPayment.js');
	}

	/** L'onglet Règlements, ouvert sur un mode (`SubscriptionPaymentLib::DUE_MODES`), ou sans mode là où `SubscriptionPaymentLib::getModeFilter()` l'ouvre. */
	public static function url(\structure\Structure $eStructureProducer, Producer $eProducer, ?string $mode = NULL): string {
		return ListUi::urlAmap($eStructureProducer, $eProducer).'/reglements'.($mode === NULL ? '' : '?mode='.$mode);
	}

	/** La page d'une échéance du rattachement, à sa date. */
	public static function urlDate(\structure\Structure $eStructureProducer, Producer $eProducer, string $date): string {
		return self::url($eStructureProducer, $eProducer).'/echeances/'.$date;
	}

	public static function urlAmap(\structure\Structure $eStructureAmap, bool $retired = FALSE): string {
		return \structure\StructureUi::urlAmapWallets($eStructureAmap).($retired ? '?retired=1' : '');
	}

	protected static function getUnpay(SubscriptionPayment $eSubscriptionPayment): string {
		return \main\DesignUi::getGear(self::getUnpayItem($eSubscriptionPayment), s("Échéance du {value}", ContractWaitingUi::getDay($eSubscriptionPayment['dueAt'])), 'btn-sm');
	}

	/**
	 * « Annuler le règlement » d'une échéance réglée, dans une roue. `$origin` est le tableau qui ne
	 * redessine que le rang (`scheduled`), `NULL` ailleurs, où la page se recharge.
	 */
	protected static function getUnpayItem(SubscriptionPayment $eSubscriptionPayment, ?string $origin = NULL): string {
		return '<a data-ajax="/amap/subscriptionPayment:doUnpay" post-id="'.$eSubscriptionPayment['id'].'"'.($origin === NULL ? '' : ' post-origin="'.$origin.'"').' data-confirm="'.s("Annuler le règlement de cette échéance ? Elle sera de nouveau à régler.").'" class="dropdown-item">'.s("Annuler le règlement").'</a>';
	}

	/**
	 * Le menu « Voir une échéance » : l'onglet Règlements sur ses échéances, quel que soit le mode où il
	 * s'ouvrirait, puis chaque date d'échéance du rattachement avec ce qui y est réglé
	 * (`SubscriptionPaymentLib::getDatesByProducer()`). `$selected` est la date de la page ouverte,
	 * `NULL` sur l'onglet. Rien sans échéance.
	 */
	public function getDatesMenu(\structure\Structure $eStructureProducer, Producer $eProducer, array $dates, ?string $selected = NULL): string {

		if($dates === []) {
			return '';
		}

		$h = '<a data-dropdown="bottom-start" class="btn btn-outline-primary dropdown-toggle">'.s("Voir une échéance").'</a>';
		$h .= '<div class="dropdown-list">';
			$h .= '<div class="dropdown-title">'.s("Échéances").'</div>';
			$h .= '<a href="'.self::url($eStructureProducer, $eProducer, 'scheduled').'" class="dropdown-item">'.s("Tous les règlements").'</a>';

			foreach($dates as $date => ['count' => $count, 'paid' => $paid, 'withYear' => $withYear]) {

				$state = ($paid === 0)
					? s("aucune réglée sur {count}", ['count' => $count])
					: p("{value} réglée sur {count}", "{value} réglées sur {count}", $paid, ['count' => $count]);

				$h .= '<a href="'.self::urlDate($eStructureProducer, $eProducer, $date).'" class="dropdown-item'.($date === $selected ? ' selected' : '').'">';
					$h .= s("{day}, {state}", ['day' => DistributionUi::getDayTitle($date, $withYear), 'state' => $state]);
				$h .= '</a>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * La page d'une échéance : ce qui reste à régler à sa date et ce qui l'est, puis un rang par
	 * échéance, celles à régler d'abord, aux cases du tableau Échéances de l'onglet
	 * (`getScheduledCells()`) : l'interrupteur, l'état du chèque, la roue. Une échéance à régler se coche
	 * pour « Marquer réglées », qui ouvre le panneau de la date de réception (`payCollection()`). Une date
	 * échue dit ses jours de retard une fois, dans le chiffre de tête : ils sont les mêmes pour toutes les
	 * échéances de la date.
	 *
	 * Le filtre garde les échéances d'un moyen (`$eMethod`, parmi `$cMethod`, `$count` sous « Toutes ») :
	 * sous le chèque, les chiffres disent les chèques reçus et ceux à remettre, que le producteur remet
	 * ensemble à sa banque. Une échéance reportée depuis cette date reste à sa place, sans compter, et sa
	 * roue annule le report.
	 */
	public function getDate(\structure\Structure $eStructureProducer, Producer $eProducer, string $date, \Collection $cSubscriptionPayment, array $figures, array $dates, \Collection $cMethod, \payment\Method $eMethod, int $count): string {

		$h = \main\DesignUi::getTitle(
			'h2',
			s("Échéance du {value}", DistributionUi::getDayInSentence($date, $dates[$date]['withYear'])),
			'<div>'.$this->getDatesMenu($eStructureProducer, $eProducer, $dates, $date).' <a href="'.PdfUi::urlPointage($eProducer, $date, $eMethod).'" data-ajax-download data-waiter class="btn btn-outline-secondary">'.\main\DesignUi::getActionLabel('file-pdf', s("Imprimer le pointage")).'</a></div>'
		);

		if($cMethod->count() > 1) {

			$url = self::urlDate($eStructureProducer, $eProducer, $date);

			$options = \main\DesignUi::getFilterOption(s("Toutes"), ['href' => $url], $eMethod->empty(), (string)$count);

			foreach($cMethod as $eMethodFilter) {
				$options .= \main\DesignUi::getFilterOption(\payment\MethodUi::getName($eMethodFilter), ['href' => $url.'?method='.$eMethodFilter['id']], $eMethodFilter->is($eMethod), (string)$eMethodFilter['count']);
			}

			$h .= \main\DesignUi::getFilterOptions($options, 'mb-2');

		}

		$h .= \main\DesignUi::getFiguresLine(
			($eMethod->notEmpty() and $eMethod['fqn'] === \payment\MethodLib::CHECK) ? self::getDateCheckFigures($figures) : self::getDateFigures($figures),
			'mb-2'
		);

		$selectable = FALSE;

		foreach($cSubscriptionPayment as $eSubscriptionPayment) {
			$selectable = ($selectable or ($eSubscriptionPayment['dueAt'] === $date and $eSubscriptionPayment->assertPay()));
		}

		$h .= '<div class="util-table amap-payment-remise amap-payment-schedule util-table-stack util-table-stack-compact util-list-cards"'.($selectable ? ' data-batch="#batch-amap-payment"' : '').'>';

			$h .= '<div class="util-table-head">';
				$h .= '<div>';
					if($selectable) {
						$h .= self::getBatchAll('amap-payment-date-batch-all');
					}
				$h .= '</div>';
				$h .= '<div>'.s("Adhérent").'</div>';
				$h .= '<div class="hide-sm-down">'.s("Règlement").'</div>';
				$h .= '<div class="text-end">'.s("Montant").'</div>';
				$h .= '<div></div>';
			$h .= '</div>';

			// Le contrat ne distingue les rangs que quand la date en porte plusieurs.
			$group = ['withContract' => $figures['contracts'] > 1];

			foreach($cSubscriptionPayment as $eSubscriptionPayment) {

				$h .= '<div class="util-table-row">';
					$h .= ($eSubscriptionPayment['dueAt'] === $date)
						? $this->getScheduledCells($eStructureProducer, $eProducer, $group, $eSubscriptionPayment, NULL)
						: $this->getPostponedCells($eStructureProducer, $eProducer, $group, $eSubscriptionPayment);
				$h .= '</div>';

			}

		$h .= '</div>';

		if($selectable) {

			$menu = '<a data-ajax="/amap/subscriptionPayment:payCollection?dueAt='.$date.'" data-ajax-method="get" data-batch-test="accept-pay" data-batch-contains="get" data-batch-not-contains="hide" class="batch-item">';
				$menu .= \Asset::icon('check-lg');
				$menu .= '<span>'.s("Marquer réglées").'</span>';
			$menu .= '</a>';

			$h .= \util\BatchUi::group('batch-amap-payment', $menu, title: s("Pour les échéances sélectionnées"), hide: 'AmapSubscriptionPayment.hideSelection()');

		}

		return $h;

	}

	/** Les chiffres de la page d'une échéance sous « Toutes » ou un autre moyen que le chèque (`SubscriptionPaymentLib::getDateFigures()`). */
	private static function getDateFigures(array $figures): array {

		$items = [];

		if($figures['dueCount'] > 0) {

			$label = p("{value} échéance à régler", "{value} échéances à régler", $figures['dueCount']);

			if($figures['late'] > 0) {
				$label .= ' · <b class="util-text-state util-deck-accent-warning">'.p("{value} jour de retard", "{value} jours de retard", $figures['late']).'</b>';
			}

			$items[] = \main\DesignUi::getFiguresLineItem(\util\TextUi::money($figures['due']), $label);

		}

		if($figures['paidCount'] > 0) {
			$items[] = \main\DesignUi::getFiguresLineItem(\util\TextUi::money($figures['paid']), p("{value} échéance réglée", "{value} échéances réglées", $figures['paidCount']));
		}

		if($figures['postponedCount'] > 0) {
			$label = ($figures['postponedAt'] === NULL)
				? p("{value} échéance reportée", "{value} échéances reportées", $figures['postponedCount'])
				: p("{value} échéance reportée au {date}", "{value} échéances reportées au {date}", $figures['postponedCount'], ['date' => self::getShortDay($figures['postponedAt'])]);

			$items[] = \main\DesignUi::getFiguresLineItem(\util\TextUi::money($figures['postponed']), $label);
		}

		return $items;

	}

	/**
	 * Les chiffres sous le chèque : les chèques reçus, ceux qui restent à remettre, en teinte du retard
	 * quand la date est passée, puis ceux reportés et ceux réglés.
	 */
	private static function getDateCheckFigures(array $figures): array {

		$items = [];

		if($figures['receivedCount'] > 0) {
			$items[] = \main\DesignUi::getFiguresLineItem(\util\TextUi::money($figures['received']), p("{value} chèque reçu", "{value} chèques reçus", $figures['receivedCount']));
		}

		if($figures['remainingCount'] > 0) {

			$label = p("{value} chèque à remettre", "{value} chèques à remettre", $figures['remainingCount']);

			if($figures['late'] > 0) {
				$label .= ' · <b class="util-text-state util-deck-accent-warning">'.p("{value} jour de retard", "{value} jours de retard", $figures['late']).'</b>';
			}

			$items[] = \main\DesignUi::getFiguresLineItem(\util\TextUi::money($figures['remaining']), $label, tone: ($figures['late'] > 0) ? 'warning' : 'todo');

		}

		if($figures['postponedCount'] > 0) {
			$label = ($figures['postponedAt'] === NULL)
				? p("{value} chèque reporté", "{value} chèques reportés", $figures['postponedCount'])
				: p("{value} chèque reporté au {date}", "{value} chèques reportés au {date}", $figures['postponedCount'], ['date' => self::getShortDay($figures['postponedAt'])]);

			$items[] = \main\DesignUi::getFiguresLineItem(\util\TextUi::money($figures['postponed']), $label);
		}

		if($figures['paidCount'] > 0) {
			$items[] = \main\DesignUi::getFiguresLineItem(\util\TextUi::money($figures['paid']), p("{value} chèque réglé", "{value} chèques réglés", $figures['paidCount']));
		}

		return $items;

	}

	/** « 01/04 », la date d'un report, sur un rang ou dans une roue. */
	private static function getShortDay(string $date): string {
		return \util\DateUi::numeric($date, \util\DateUi::DAY_MONTH);
	}

	/**
	 * Le rang d'une échéance reportée depuis la date de la page : sans case ni interrupteur, elle se dit
	 * « Reportée au » en encre atténuée, et sa roue annule le report ou mène à l'historique.
	 */
	protected function getPostponedCells(\structure\Structure $eStructureProducer, Producer $eProducer, array $group, SubscriptionPayment $eSubscriptionPayment): string {

		$h = '<div></div>';

		$h .= $this->getMember($eStructureProducer, $eSubscriptionPayment['subscription'], $group['withContract']);

		$h .= '<div class="color-muted" data-label="'.s("Règlement").'">'.s("Reporté au {value}", self::getShortDay($eSubscriptionPayment['dueAt'])).'</div>';

		$h .= '<div class="text-end util-table-stack-action color-muted">'.\util\TextUi::money($eSubscriptionPayment['amount']).'</div>';

		$h .= '<div class="text-end util-table-stack-action">';

			$items = '';

			if($eSubscriptionPayment->assertUnpostpone()) {
				$items .= self::getUnpostponeItem($eSubscriptionPayment);
				$items .= '<div class="dropdown-divider"></div>';
			}

			$items .= self::getHistoryItem($eProducer, $eSubscriptionPayment['subscription']['customerProducer'], FALSE);

			$h .= \main\DesignUi::getGear($items, s("Échéance du {value}", ContractWaitingUi::getDay($eSubscriptionPayment['postponedFrom'])), 'btn-sm');

		$h .= '</div>';

		return $h;

	}

	private static function getUnpostponeItem(SubscriptionPayment $eSubscriptionPayment): string {
		return '<a data-ajax="/amap/subscriptionPayment:doUnpostpone" post-id="'.$eSubscriptionPayment['id'].'" class="dropdown-item">'.s("Annuler le report").'</a>';
	}

	/**
	 * L'état du chèque d'une échéance à régler, après son interrupteur : reçu, avec qui l'a reçu et quand,
	 * ou à remettre quand l'échéance attend un chèque (`SubscriptionPaymentLib::fillChecks()`), en teinte
	 * du retard une fois sa date passée. Rien pour une échéance qui n'attend pas de chèque. Une échéance
	 * reportée dit d'où elle vient, sous son état.
	 */
	public static function getCheckState(SubscriptionPayment $eSubscriptionPayment): string {

		$h = '';

		if($eSubscriptionPayment['checkReceivedAt'] !== NULL) {

			$day = \util\DateUi::numeric($eSubscriptionPayment['checkReceivedAt'], \util\DateUi::DATE);

			$h .= s("Chèque reçu").' <span class="color-muted">'.($eSubscriptionPayment['checkReceivedByReferent']
				? s("par le référent le {value}", $day)
				: s("par le producteur le {value}", $day)).'</span>';

		} else if($eSubscriptionPayment['checkExpected']) {

			$accent = ($eSubscriptionPayment['dueAt'] < \Clock::date()) ? 'warning' : 'todo';

			$h .= '<span class="util-text-state util-deck-accent-'.$accent.'">'.s("Chèque à remettre").'</span>';

		}

		if($eSubscriptionPayment['postponedFrom'] !== NULL) {
			$h .= '<div class="util-annotation">'.s("Reporté du {value}", self::getShortDay($eSubscriptionPayment['postponedFrom'])).'</div>';
		}

		return $h;

	}

	/**
	 * L'état d'une échéance dans Mon espace : réglée, chèque reçu, en teinte de succès puisque l'adhérent
	 * n'a plus rien à faire, chèque à remettre, en teinte du retard une fois sa date passée, ou à régler.
	 * Une échéance reportée dit d'où elle vient.
	 */
	private static function getSpaceState(SubscriptionPayment $eSubscriptionPayment): string {

		if($eSubscriptionPayment['paidAt'] !== NULL) {
			$h = '<span class="util-text-state util-deck-accent-success">'.\Asset::icon('check-lg').' '.s("Réglée le {value}", \util\DateUi::numeric($eSubscriptionPayment['paidAt'], \util\DateUi::DATE)).'</span>';
		} else if($eSubscriptionPayment['checkReceivedAt'] !== NULL) {

			$day = \util\DateUi::numeric($eSubscriptionPayment['checkReceivedAt'], \util\DateUi::DATE);

			$h = '<span class="util-text-state util-deck-accent-success">'.($eSubscriptionPayment['checkReceivedByReferent']
				? s("Chèque reçu par le référent le {value}", $day)
				: s("Chèque reçu par le producteur le {value}", $day)).'</span>';

		} else if($eSubscriptionPayment['checkExpected']) {
			$accent = ($eSubscriptionPayment['dueAt'] < \Clock::date()) ? 'warning' : 'todo';
			$h = '<span class="util-text-state util-deck-accent-'.$accent.'">'.s("Chèque à remettre").'</span>';
		} else {
			$h = s("À régler");
		}

		if($eSubscriptionPayment['postponedFrom'] !== NULL and $eSubscriptionPayment['paidAt'] === NULL) {
			$h .= '<div class="util-annotation">'.s("Reporté du {value}", self::getShortDay($eSubscriptionPayment['postponedFrom'])).'</div>';
		}

		return $h;

	}

	/**
	 * La case qui coche toutes les échéances d'un tableau, dans « À encaisser » comme sur la page d'une
	 * échéance. Le libellé n'a pas de jumeau : au téléphone, la tête ne garde que la case
	 * (`util-table-stack-compact`), et le CSS ne sait pas écrire un texte que le balisage ne porte pas.
	 * Il se pose à côté de la zone de la case, pour qu'elle reste au-dessus de celles des cartes, comme
	 * dans `CustomerUi::getList()`.
	 */
	protected static function getBatchAll(string $id): string {

		$h = \main\DesignUi::getCheckbox('label', new \util\FormUi()->inputCheckbox(NULL, '1', [
			'id' => $id,
			'class' => 'batch-all',
			'oninput' => 'AmapSubscriptionPayment.toggleSelection(this)'
		]));
		$h .= '<label for="'.$id.'" class="hide-md-up">'.s("Tout sélectionner").'</label>';

		return $h;

	}

	/**
	 * Comment une échéance a été réglée : le moyen et la date de réception que porte le règlement de sa
	 * ligne de cagnotte, ou le seul jour du geste pour une échéance réglée avant que la note crédite la
	 * cagnotte, qui n'a pas de ligne. L'onglet le pose après son interrupteur, la page d'une échéance et
	 * le pointage imprimé tels quels. Sous `$redate`, la date de réception se corrige sur place quand le
	 * producteur le peut (`SubscriptionPayment::assertRedate()`), et la feuille poste `$origin`, comme les
	 * gestes du rang (`getScheduledCells()`).
	 */
	public static function getPaid(SubscriptionPayment $eSubscriptionPayment, bool $redate = FALSE, ?string $origin = NULL): string {

		if($eSubscriptionPayment['wallet']->notEmpty()) {
			$method = encode($eSubscriptionPayment['wallet']['payment']['methodName']).' ';
			$day = \util\DateUi::numeric($eSubscriptionPayment['wallet']['payment']['paidAt'], \util\DateUi::DATE);
		} else {
			$method = '';
			$day = \util\DateUi::numeric($eSubscriptionPayment['paidAt'], \util\DateUi::DATE);
		}

		if($redate) {

			// Les attributs postés par une modification rapide sont communs à toutes celles de la page : l'origine
			// se retire aussitôt posée, pour ne partir avec aucune autre
			$eSubscriptionPayment->setQuickAttribute('origin', $origin);
			$day = $eSubscriptionPayment->quick('receivedAt', $day, validate: ['assertRedate']);
			$eSubscriptionPayment->setQuickAttribute('origin', NULL);

		}

		return $method.'<span class="color-muted">'.s("le {value}", $day).'</span>';

	}

	/**
	 * Le panneau de « Marquer réglées », depuis la page d'une échéance ou le titre de sa date dans
	 * l'onglet : le moyen reçu, parmi ceux que toutes les échéances acceptent, coché d'avance sur
	 * `$eMethodDefault` (`SubscriptionPaymentLib::getMethodDefaultByPayCollection()`), et la date de
	 * réception. `$paidAt` la préremplit, comme la page d'une échéance l'a toujours fait ; sans elle, la
	 * date se choisit par les boutons des règlements de ventes
	 * (`\payment\PaymentTransactionUi::updatePaymentStatusCollection()`) : aujourd'hui, le jour de
	 * l'échéance quand il est passé, ou un autre jour. Le jour de l'échéance à venir serait refusé, et le
	 * jour même doublerait « Aujourd'hui ».
	 */
	public function payCollection(string $date, bool $withYear, \Collection $cSubscriptionPayment, \Collection $cMethod, \payment\Method $eMethodDefault, float $amount, ?string $paidAt): \Panel {

		\Asset::js('payment', 'payment.js');

		$form = new \util\FormUi();

		$h = $form->openAjax('/amap/subscriptionPayment:doPayCollection');

			foreach($cSubscriptionPayment as $eSubscriptionPayment) {
				$h .= $form->hidden('ids[]', $eSubscriptionPayment);
			}

			$h .= $form->hidden('dueAt', $date);

			if($cMethod->empty()) {

				$h .= '<div class="util-block-info">'.s("Les échéances sélectionnées n'acceptent aucun moyen de règlement en commun. Notez-les en plusieurs fois, par contrat.").'</div>';

			} else {

				$methods = [];

				foreach($cMethod as $eMethod) {
					$methods[$eMethod['id']] = \payment\MethodUi::getName($eMethod);
				}

				$h .= $form->group(
					s("Moyen de règlement reçu"),
					$form->radios('method', $methods, $eMethodDefault->empty() ? NULL : $eMethodDefault['id'], ['required' => TRUE]),
					['data-wrapper' => 'method']
				);

				$today = \Clock::date();

				if($paidAt !== NULL) {

					$field = $form->date('paidAt', $paidAt, ['max' => $today, 'required' => TRUE]);

				} else {

					$buttons = $form->button(s("Aujourd'hui").' '.\util\DateUi::numeric($today), ['class' => 'btn btn-outline-primary', 'onclick' => 'Payment.setPaidAt(this, "'.$today.'")']);

					if($date < $today) {
						$buttons .= $form->button(s("Le jour de l'échéance").' '.\util\DateUi::numeric($date), ['class' => 'btn btn-outline-primary', 'onclick' => 'Payment.setPaidAt(this, "'.$date.'")']);
					}

					$buttons .= $form->button(s("Un autre jour"), ['class' => 'btn btn-outline-primary', 'onclick' => 'Payment.setPaidAt(this, "")']);

					$field = '<div class="payment-field-paid-at">'.
						'<div class="payment-field-paid-at-input">'.$form->date('paidAt', NULL, ['max' => $today]).'</div>'.
						'<div class="payment-field-paid-at-selector flex-buttons">'.$buttons.'</div>'.
					'</div>';

				}

				$h .= $form->group(
					s("Date de réception"),
					$field,
					['data-wrapper' => 'paidAt']
				);

				$h .= $form->group(
					content: $form->submit(s("Marquer réglées"))
				);

			}

		$h .= $form->close();

		return new \Panel(
			id: 'panel-amap-subscription-payment-pay-collection',
			title: s("Marquer réglées"),
			subTitle: p("{value} échéance du {day}, {amount}", "{value} échéances du {day}, {amount}", $cSubscriptionPayment->count(), ['day' => DistributionUi::getDayInSentence($date, $withYear), 'amount' => \util\TextUi::money($amount)]),
			body: $h
		);

	}

	/**
	 * L'onglet Règlements du producteur : le rail des modes de règlement du rattachement, chacun avec
	 * le nombre de ses rangs en retard, puis le tableau du mode choisi (`$mode`,
	 * `SubscriptionPaymentLib::getModeFilter()`). Un seul mode n'a pas de rail. Les échéances ouvrent
	 * le menu « Voir une échéance » sur leurs dates (`$dates`, `getDatesMenu()`), et le pointage imprimé
	 * de la date `$pdfDate` (`SubscriptionPaymentLib::getPdfDate()`).
	 */
	public function getForProducer(\structure\Structure $eStructureProducer, Producer $eProducer, array $modes, ?string $mode, array $dates = [], ?string $pdfDate = NULL): string {

		if($mode === NULL) {

			return \main\DesignUi::getBlockEmpty(
				s("Aucun règlement pour l'instant"),
				s("Les règlements des adhérents paraissent ici dès la publication d'un contrat.")
			);

		}

		$h = '';

		if(count($modes) > 1) {

			$options = '';

			foreach($modes as $name => ['late' => $late]) {
				$options .= \main\DesignUi::getFilterOption(self::getModeName($name), ['href' => self::url($eStructureProducer, $eProducer, $name)], $name === $mode, $late > 0 ? (string)$late : NULL, 'warning');
			}

			$h .= \main\DesignUi::getFilterOptions($options, 'mb-2');

		}

		$h .= match($mode) {
			'scheduled' => $this->getScheduled($eStructureProducer, $eProducer, $modes[$mode]['groups'], $modes[$mode]['checks'], $dates, $pdfDate),
			'invoice' => $this->getInvoice($eStructureProducer, $eProducer, $modes[$mode]['groups']),
			'wallet' => $this->getWallet($eProducer, $modes[$mode]['groups']),
			'sale' => $this->getSale($eStructureProducer, $eProducer, $modes[$mode]['groups'])
		};

		return $h;

	}

	/** Le nom d'un mode de règlement, dans le rail. */
	public static function getModeName(string $mode): string {

		return match($mode) {
			'scheduled' => s("Échéances"),
			'invoice' => s("Sur facture"),
			'wallet' => s("Cagnotte"),
			'sale' => s("À chaque distribution")
		};

	}

	/**
	 * Le mode Cagnotte du producteur : la phrase qui dit que le bureau voit ses règlements, « Créditer
	 * des cagnottes », puis le tableau, le même qu'au bureau (`WalletUi::getModeTable()`).
	 */
	protected function getWallet(Producer $eProducer, array $groups): string {

		$h = '<div class="util-block-info mb-2">'.s("Le bureau de {amap} voit ces règlements et peut créditer une cagnotte.", ['amap' => encode($eProducer['amap']['name'])]).'</div>';

		if($groups === []) {
			return $h.\main\DesignUi::getBlockEmpty(s("Aucune cagnotte d'adhérent pour l'instant"));
		}

		$uiWallet = new WalletUi();

		$h .= '<div class="flex-justify-space-between flex-align-center flex-wrap mb-1"><div></div><div>'.$uiWallet->getCreditCollection($eProducer).'</div></div>';
		$h .= $uiWallet->getModeTable($eProducer, $groups, FALSE);

		return $h;

	}

	/**
	 * Le titre d'un groupe : son nom, le contrat de tous ses rangs quand le mode en a plusieurs, ce qui
	 * reste à recevoir, les jours de retard d'un groupe daté, et le geste du groupe (`$action`). Un groupe en retard qui n'est pas daté
	 * porte l'alerte sur son nom ; un groupe à venir recule à l'encre atténuée. `$id` nomme le titre qu'un geste redessine.
	 */
	public static function getGroupTitle(array $group, string $title, string $action = '', ?string $id = NULL): string {

		if($group['alert'] and $group['lateDays'] === 0) {
			$class = 'util-text-state util-deck-accent-warning';
		} else if($group['quiet']) {
			$class = 'amap-payment-remise-name amap-payment-remise-quiet';
		} else {
			$class = 'amap-payment-remise-name';
		}

		$icon = ($group['alert'] and $group['lateDays'] === 0) ? \Asset::icon('exclamation-circle').' ' : '';

		$h = '<div'.($id === NULL ? '' : ' id="'.$id.'"').' class="util-table-title amap-payment-remise-title">';
			$h .= '<div>';
				$h .= '<h3 class="'.$class.'">'.$icon.$title.'</h3>';
				if($group['contract'] !== NULL) {
					$h .= '<span class="color-muted">'.encode($group['contract']).'</span>';
				}
				if($group['total'] !== NULL) {
					$h .= '<span class="amap-payment-remise-total">'.\util\TextUi::money($group['total']).'</span>';
				}
				if($group['lateDays'] > 0) {
					$h .= '<span class="util-text-state util-deck-accent-warning amap-payment-remise-late">'.\Asset::icon('exclamation-circle').' '.p("{value} jour de retard", "{value} jours de retard", $group['lateDays']).'</span>';
				}
				$h .= $action;
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le groupe « Chèques à remettre », en tête du tableau Échéances : un rang par souscription qui attend
	 * encore des chèques, dates passées et à venir réunies (`SubscriptionPaymentLib::getChecks()`).
	 * « Chèques reçus » les note tous reçus d'un geste, et « Relancer » écrit à chaque adhérent du groupe.
	 * Rien quand aucun chèque ne manque.
	 */
	protected function getChecks(\structure\Structure $eStructureProducer, Producer $eProducer, array $checks): string {
		return implode('', $this->getChecksNodes($eStructureProducer, $eProducer, $checks));
	}

	/**
	 * Le groupe en nœuds de la grille, son titre puis ses rangs, que le redessin d'un rang pose un à un
	 * sous la tête du tableau (`renderAdjacentHTML()` ne prend qu'un nœud à la fois).
	 *
	 * @return list<string>
	 */
	public function getChecksNodes(\structure\Structure $eStructureProducer, Producer $eProducer, array $checks): array {

		if($checks['rows'] === []) {
			return [];
		}

		$action = '<a data-ajax="/amap/subscriptionPayment:doRemindChecks" post-producer="'.$eProducer['id'].'" data-confirm="'.p("Envoyer un e-mail de relance à l'adhérent ?", "Envoyer un e-mail de relance aux {value} adhérents ?", $checks['customers']).'" class="btn btn-outline-primary">';
			$action .= \main\DesignUi::getActionLabel('envelope', p("Relancer l'adhérent", "Relancer les {value} adhérents", $checks['customers']));
		$action .= '</a>';

		$group = ['alert' => FALSE, 'lateDays' => 0, 'quiet' => FALSE, 'contract' => NULL, 'total' => $checks['total']];

		$nodes = [self::getGroupTitle($group, s("Chèques à remettre"), $action, 'amap-payment-checks')];

		$contracts = array_unique(array_map(fn(array $row) => $row['eSubscription']['contract']['id'], $checks['rows']));

		// Les premiers adhérents restent ouverts, les autres se replient sous un lien qui les compte, comme
		// les échéances réglées d'un groupe. Le repli se fait par adhérent, pour que ses contrats restent ensemble.
		$customers = array_values(array_unique(array_map(fn(array $row) => $row['eSubscription']['customer']['id'], $checks['rows'])));
		$customersOpen = (count($customers) > self::CHECKS_OPEN + 1) ? array_slice($customers, 0, self::CHECKS_OPEN) : $customers;

		$folded = FALSE;

		foreach($checks['rows'] as ['eSubscription' => $eSubscription, 'remaining' => $remaining, 'received' => $received, 'amount' => $amount]) {

			$fold = in_array($eSubscription['customer']['id'], $customersOpen, TRUE) === FALSE;

			if($fold and $folded === FALSE) {
				$nodes[] = self::getFoldToggle('checks', p("{value} autre adhérent", "{value} autres adhérents", count($customers) - count($customersOpen)));
				$folded = TRUE;
			}

			$h = '<div class="util-table-row'.($fold ? ' amap-payment-remise-fold' : '').'" data-checks'.($fold ? ' data-fold="checks"' : '').'>';

				$h .= '<div></div>';

				$h .= $this->getMember($eStructureProducer, $eSubscription, count($contracts) > 1);

				$h .= '<div data-label="'.s("Règlement").'">';
					$h .= ($received === 0)
						? p("{value} chèque à remettre", "{value} chèques à remettre", $remaining)
						: s("{remaining}, {received}", [
							'remaining' => p("{value} chèque à remettre", "{value} chèques à remettre", $remaining),
							'received' => p("{value} reçu", "{value} reçus", $received)
						]);
				$h .= '</div>';

				$h .= '<div class="text-end util-table-stack-action"><b>'.\util\TextUi::money($amount).'</b></div>';

				$h .= '<div class="text-end util-table-stack-action">';
					$h .= '<a data-ajax="/amap/subscriptionPayment:doReceiveChecks" post-subscription="'.$eSubscription['id'].'" data-confirm="'.p("Noter le chèque reçu aujourd'hui ?", "Noter les {value} chèques reçus aujourd'hui ?", $remaining).'" class="btn btn-sm btn-outline-primary">'.\main\DesignUi::getActionLabel('check-lg', p("Chèque reçu", "Chèques reçus", $remaining)).'</a>';
				$h .= '</div>';

			$h .= '</div>';

			$nodes[] = $h;

		}

		return $nodes;

	}

	/**
	 * Le lien qui déplie les rangs repliés d'un groupe (`$fold`, leur marque commune), et qui dit ce
	 * qu'ils sont. Les rangs suivent dans la grille, sous lui (`AmapSubscriptionPayment.toggleFold()`).
	 */
	public static function getFoldToggle(string $fold, string $label): string {

		$h = '<div class="amap-payment-remise-more" data-fold="'.$fold.'">';
			$h .= '<a class="amap-payment-remise-toggle" onclick="AmapSubscriptionPayment.toggleFold(this)">'.$label.' '.\Asset::icon('chevron-down').\Asset::icon('chevron-up').'</a>';
		$h .= '</div>';

		return $h;

	}

	/** Ce que replie le groupe des factures closes, par sorte, en ne nommant que les sortes présentes (`getInvoiceMode()`). */
	private static function getInvoiceFolded(array $folded): string {

		$kinds = [];

		if($folded['paid'] > 0) {
			$kinds[] = p("{value} payée", "{value} payées", $folded['paid']);
		}

		if($folded['canceled'] > 0) {
			$kinds[] = p("{value} annulée", "{value} annulées", $folded['canceled']);
		}

		if($folded['creditNote'] > 0) {
			$kinds[] = p("{value} avoir", "{value} avoirs", $folded['creditNote']);
		}

		return implode(', ', $kinds);

	}

	/** « Historique des règlements » de l'adhérent, dans la roue d'un rang. */
	public static function getHistoryItem(Producer $eProducer, \selling\Customer $eCustomer, bool $forCollective): string {
		return '<a href="'.PaymentHistoryUi::url($eProducer, $eCustomer, $forCollective).'" class="dropdown-item">'.s("Historique des règlements").'</a>';
	}

	/**
	 * Les échéances, par date (`SubscriptionPaymentLib::getModesByProducer()`). Une échéance arrivée se
	 * note seule par son interrupteur, au moyen par défaut de son contrat, ou par sa roue à un autre
	 * moyen ; celles d'une date se notent ensemble par « Marquer réglées » de son titre, qui demande le
	 * moyen et la date, ou se cochent pour la barre, au moyen choisi dans son menu. Une échéance de la
	 * prochaine date se note par sa roue, l'action groupée n'en prenant aucune à venir. Une case ne
	 * paraît que sur une échéance arrivée que l'action accepte, et la case de tête et la barre seulement
	 * s'il y en a une. Un moyen ne s'offre que si chaque échéance cochée l'accepte (`methods`), le
	 * contrat bornant les siens.
	 */
	protected function getScheduled(\structure\Structure $eStructureProducer, Producer $eProducer, array $groups, array $checks, array $dates, ?string $pdfDate): string {

		$h = '';

		if($dates !== []) {

			$h .= '<div class="flex-justify-space-between flex-align-center flex-wrap mb-1"><div></div><div>';
				$h .= $this->getDatesMenu($eStructureProducer, $eProducer, $dates);
				// Un lien et non un bouton : le pointage imprimé pèse moins que « Marquer réglée ».
				if($pdfDate !== NULL) {
					// L'onglet liste plusieurs dates : le lien nomme celle qu'il imprime.
					$day = \util\DateUi::numeric($pdfDate, $dates[$pdfDate]['withYear'] ? \util\DateUi::DATE : \util\DateUi::DAY_MONTH);
					$h .= ' <a href="'.PdfUi::urlPointage($eProducer, $pdfDate).'" data-ajax-download data-waiter>'.\main\DesignUi::getActionLabel('file-pdf', s("Imprimer le pointage du {value}", $day)).'</a>';
				}
			$h .= '</div></div>';

		}

		if($groups === []) {
			return $h.\main\DesignUi::getBlockEmpty(s("Aucune échéance à régler"));
		}

		$selectable = FALSE;

		foreach($groups as $group) {
			foreach($group['rows'] as $eSubscriptionPayment) {
				$selectable = ($selectable or $eSubscriptionPayment->assertPay());
			}
		}

		$h .= '<div class="util-table util-table-even amap-payment-remise amap-payment-schedule util-table-stack util-table-stack-compact util-list-cards"'.($selectable ? ' data-batch="#batch-amap-payment"' : '').'>';

			$h .= '<div id="amap-payment-schedule-head" class="util-table-head">';
				$h .= '<div>';
					if($selectable) {
						$h .= self::getBatchAll('amap-payment-schedule-batch-all');
					}
				$h .= '</div>';
				$h .= '<div>'.s("Adhérent").'</div>';
				$h .= '<div class="hide-sm-down">'.s("Règlement").'</div>';
				$h .= '<div class="text-end">'.s("Montant").'</div>';
				$h .= '<div></div>';
			$h .= '</div>';

			$h .= $this->getChecks($eStructureProducer, $eProducer, $checks);

			foreach($groups as $key => $group) {

				$h .= $this->getScheduledTitle($eStructureProducer, $eProducer, $group, $dates);

				foreach($group['rows'] as $eSubscriptionPayment) {
					$h .= $this->getScheduledRow($eStructureProducer, $eProducer, $group, $eSubscriptionPayment, NULL);
				}

				if($group['fold'] === []) {
					continue;
				}

				$fold = 'scheduled-'.$key;

				$h .= self::getFoldToggle($fold, $group['quiet']
					? p("{value} échéance", "{value} échéances", count($group['fold']))
					: p("{value} réglée", "{value} réglées", $group['paid']));

				if($group['paid'] > 0) {
					$h .= '<div class="util-table-head amap-payment-remise-fold" data-fold="'.$fold.'">';
						$h .= '<div></div>';
						$h .= '<div>'.s("Adhérent").'</div>';
						$h .= '<div>'.s("Règlement").'</div>';
						$h .= '<div class="text-end">'.s("Montant").'</div>';
						$h .= '<div></div>';
					$h .= '</div>';
				}

				foreach($group['fold'] as $eSubscriptionPayment) {
					$h .= $this->getScheduledRow($eStructureProducer, $eProducer, $group, $eSubscriptionPayment, $fold);
				}

			}

		$h .= '</div>';

		if($selectable) {

			$menu = '<a data-dropdown="top-start" data-batch-test="accept-pay" data-batch-not-contains="hide" class="batch-item">';
				$menu .= \Asset::icon('check-lg');
				$menu .= '<span>'.s("Marquer réglées").'</span>';
			$menu .= '</a>';

			// Un moyen qu'une des échéances cochées n'accepte pas se cache : le geste les noterait toutes,
			// ou aucune. La question compte la sélection : `AmapSubscriptionPayment.changeSelection()`
			// choisit la forme.
			$menu .= '<div class="dropdown-list">';
				$menu .= '<div class="dropdown-title">'.s("Moyen de règlement reçu").'</div>';
				foreach($eProducer['cPaymentMethodPay'] as $ePaymentMethod) {
					$menu .= '<a data-ajax="/amap/subscriptionPayment:doPayCollection" data-batch-test="accept-pay-method-'.$ePaymentMethod['id'].'" data-batch-contains="post" data-batch-not-only="hide" post-method="'.$ePaymentMethod['id'].'" data-confirm="" data-confirm-one="'.s("Noter l'échéance sélectionnée réglée aujourd'hui ?").'" data-confirm-many="'.s("Noter les {count} échéances sélectionnées réglées aujourd'hui ?", ['count' => '{count}']).'" class="dropdown-item">'.\payment\MethodUi::getName($ePaymentMethod).'</a>';
				}
			$menu .= '</div>';

			$h .= \util\BatchUi::group('batch-amap-payment', $menu, title: s("Pour les échéances sélectionnées"), hide: 'AmapSubscriptionPayment.hideSelection()');

		}

		return $h;

	}

	/**
	 * Le titre d'une date du tableau Échéances, que l'interrupteur d'un de ses rangs redessine
	 * (`getScheduledTitleId()`). Le jour mène à la page de l'échéance quand elle existe (`$dates`), et
	 * une date arrivée qui garde une échéance à régler ouvre « Marquer réglées » sur toutes celles de
	 * sa date, que la page relit (`payCollection`).
	 */
	public function getScheduledTitle(\structure\Structure $eStructureProducer, Producer $eProducer, array $group, array $dates): string {

		$day = DistributionUi::getDayTitle($group['date'], $group['withYear']);

		if(array_key_exists($group['date'], $dates)) {
			$day = '<a href="'.self::urlDate($eStructureProducer, $eProducer, $group['date']).'">'.$day.'</a>';
		}

		$action = '';

		if(
			$group['quiet'] === FALSE and
			array_any($group['rows'], fn(SubscriptionPayment $eSubscriptionPayment) => $eSubscriptionPayment->assertPay())
		) {
			$action = '<a data-ajax="/amap/subscriptionPayment:payCollection?producer='.$eProducer['id'].'&dueAt='.$group['date'].'" data-ajax-method="get" class="btn btn-outline-primary">'.\main\DesignUi::getActionLabel('check-lg', s("Marquer réglées")).'</a>';
		}

		return self::getGroupTitle($group, $day, $action, self::getScheduledTitleId($group['date']));

	}

	public static function getScheduledTitleId(string $date): string {
		return 'amap-payment-date-'.$date;
	}

	public static function getScheduledRowId(SubscriptionPayment $eSubscriptionPayment): string {
		return 'amap-payment-row-'.$eSubscriptionPayment['id'];
	}

	/**
	 * Un rang d'échéance, que `$fold` replie sous son groupe. Le rang garde son identifiant quand
	 * l'interrupteur le redessine (`getScheduledCells()`), et donc sa place et son dépli.
	 */
	protected function getScheduledRow(\structure\Structure $eStructureProducer, Producer $eProducer, array $group, SubscriptionPayment $eSubscriptionPayment, ?string $fold): string {

		$h = '<div id="'.self::getScheduledRowId($eSubscriptionPayment).'" class="util-table-row'.($fold === NULL ? '' : ' amap-payment-remise-fold').'"'.($fold === NULL ? '' : ' data-fold="'.$fold.'"').'>';
			$h .= $this->getScheduledCells($eStructureProducer, $eProducer, $group, $eSubscriptionPayment);
		$h .= '</div>';

		return $h;

	}

	/**
	 * Les cases d'un rang d'échéance. L'interrupteur dit si elle est réglée, sur une échéance arrivée
	 * ou réglée, et la note au moyen par défaut de son contrat, aujourd'hui, ou l'annule ; une échéance
	 * à venir n'en a pas, et se note par sa roue. Il est verrouillé quand le geste est fermé : un
	 * règlement que la banque, la comptabilité ou un autre a repris (`SubscriptionPayment::acceptUnpay()`),
	 * ou un compte qui ne note pas les règlements. Une échéance à régler dit après lui l'état de son
	 * chèque (`getCheckState()`). La roue note le chèque reçu, reporte l'échéance sur la suivante de la
	 * souscription (`postponeAt`), note à un autre moyen que le défaut, annule et mène à l'historique.
	 * Une échéance arrivée à régler se coche pour la barre de sélection.
	 *
	 * `$origin` est le tableau qui ne redessine que le rang (`scheduled`, l'onglet) ; la page d'une
	 * échéance, `NULL`, se recharge, et y coche aussi une échéance à venir, dont le chèque reçu
	 * d'avance se note avec les autres de sa date.
	 */
	public function getScheduledCells(\structure\Structure $eStructureProducer, Producer $eProducer, array $group, SubscriptionPayment $eSubscriptionPayment, ?string $origin = 'scheduled'): string {

		$paid = ($eSubscriptionPayment['paidAt'] !== NULL);
		$arrived = ($eSubscriptionPayment['dueAt'] <= \Clock::date() or $origin === NULL);
		$pay = ($paid === FALSE and $eSubscriptionPayment->assertPay());

		$methods = $pay
			? $eProducer['cPaymentMethodPay']->find(fn(\payment\Method $eMethod) => in_array($eMethod['id'], $eSubscriptionPayment['methods'], TRUE))
			: new \Collection();

		$postOrigin = ($origin === NULL) ? [] : ['post-origin' => $origin];

		$h = '<div>';
			if($pay and $arrived) {
				$h .= \main\DesignUi::getCheckbox('label', new \util\FormUi()->inputCheckbox('batch[]', $eSubscriptionPayment['id'], [
					'oninput' => 'AmapSubscriptionPayment.changeSelection()',
					'data-batch' => implode(' ', ['accept-pay', ...array_map(fn(int $method) => 'accept-pay-method-'.$method, $eSubscriptionPayment['methods'])])
				]));
			}
		$h .= '</div>';

		$h .= $this->getMember($eStructureProducer, $eSubscriptionPayment['subscription'], $group['withContract']);

		if($paid) {

			$switch = $eSubscriptionPayment->assertUnpay()
				? ['data-ajax' => '/amap/subscriptionPayment:doUnpay', 'post-id' => $eSubscriptionPayment['id'], 'data-confirm' => s("Annuler le règlement de cette échéance ?")] + $postOrigin
				: ['disabled' => TRUE];

			$h .= '<div data-label="'.s("Règlement").'">';
				$h .= self::getSwitch($switch, TRUE).' '.self::getPaid($eSubscriptionPayment, redate: TRUE, origin: $origin);
			$h .= '</div>';

		} else {

			$state = self::getCheckState($eSubscriptionPayment);

			if($arrived and $eSubscriptionPayment['methods'] !== []) {

				$switch = $methods->notEmpty()
					? ['data-ajax' => '/amap/subscriptionPayment:doPay', 'post-id' => $eSubscriptionPayment['id']] + $postOrigin
					: ['disabled' => TRUE];

				$h .= '<div data-label="'.s("Règlement").'">';
					$h .= self::getSwitch($switch, FALSE).' '.$state;
				$h .= '</div>';

			} else if($state !== '') {
				$h .= '<div data-label="'.s("Règlement").'">'.$state.'</div>';
			} else {
				$h .= '<div class="hide-sm-down"></div>';
			}

		}

		$h .= '<div class="text-end util-table-stack-action">';
			$h .= \util\TextUi::money($eSubscriptionPayment['amount']);
		$h .= '</div>';

		$h .= '<div class="text-end util-table-stack-action">';

			$items = '';

			if($paid === FALSE) {

				$itemsCheck = '';

				if($eSubscriptionPayment['checkExpected'] and $eSubscriptionPayment->assertReceiveCheck()) {
					$itemsCheck .= '<a data-ajax="/amap/subscriptionPayment:doReceiveCheck" post-id="'.$eSubscriptionPayment['id'].'" class="dropdown-item">'.s("Chèque reçu").'</a>';
				}

				if($eSubscriptionPayment->assertUnreceiveCheck()) {
					$itemsCheck .= '<a data-ajax="/amap/subscriptionPayment:doUnreceiveCheck" post-id="'.$eSubscriptionPayment['id'].'" class="dropdown-item">'.s("Chèque non reçu").'</a>';
				}

				if($eSubscriptionPayment['postponeAt'] !== NULL and $eSubscriptionPayment->assertPostpone()) {
					$itemsCheck .= '<a data-ajax="/amap/subscriptionPayment:doPostpone" post-id="'.$eSubscriptionPayment['id'].'" class="dropdown-item">'.s("Reporter au {value}", self::getShortDay($eSubscriptionPayment['postponeAt'])).'</a>';
				}

				if($eSubscriptionPayment->assertUnpostpone()) {
					$itemsCheck .= self::getUnpostponeItem($eSubscriptionPayment);
				}

				if($itemsCheck !== '') {
					$items .= $itemsCheck.'<div class="dropdown-divider"></div>';
				}

			}

			if($methods->notEmpty()) {

				$items .= '<div class="dropdown-subtitle">'.s("Marquer réglée").'</div>';

				foreach($methods as $eMethod) {
					$items .= '<a data-ajax="/amap/subscriptionPayment:doPay" post-id="'.$eSubscriptionPayment['id'].'" post-method="'.$eMethod['id'].'"'.($origin === NULL ? '' : ' post-origin="'.$origin.'"').' data-confirm="'.s("Noter l'échéance réglée aujourd'hui ?").'" class="dropdown-item">'.\payment\MethodUi::getName($eMethod).'</a>';
				}

				$items .= '<div class="dropdown-divider"></div>';

			}

			if($paid and $eSubscriptionPayment->assertUnpay()) {
				$items .= self::getUnpayItem($eSubscriptionPayment, $origin);
			}

			$items .= self::getHistoryItem($eProducer, $eSubscriptionPayment['subscription']['customerProducer'], FALSE);

			$h .= \main\DesignUi::getGear($items, s("Échéance du {value}", ContractWaitingUi::getDay($eSubscriptionPayment['dueAt'])), 'btn-sm');

		$h .= '</div>';

		return $h;

	}

	/** L'interrupteur « Réglée » ou « À régler » d'une échéance, dans l'onglet. */
	private static function getSwitch(array $attributes, bool $paid): string {
		return \util\TextUi::switch(['class' => 'field-switch-sm'] + $attributes, $paid, s("Réglée"), s("À régler"));
	}

	/**
	 * Sur facture : les livraisons de chaque mois par adhérent et par facture, sous « En retard »,
	 * « À facturer », « À venir », puis les factures closes repliées. « À facturer » mène à l'écran de
	 * facturation de chaque période de ses adhérents, et une facture se marque payée par le panneau des
	 * factures (`updatePaymentStatusCollection`), en contour quand elle est en retard, dans la roue
	 * sinon. La facture se suit comme toute facture du produit : son numéro l'ouvre, et une facture
	 * close dit son état de paiement, ou « annulée ».
	 */
	protected function getInvoice(\structure\Structure $eStructureProducer, Producer $eProducer, array $groups): string {

		if($groups === []) {
			return \main\DesignUi::getBlockEmpty(s("Aucune livraison sur facture pour l'instant"));
		}

		$h = '<div class="util-table util-table-even amap-payment-remise amap-payment-invoiced util-table-stack util-table-stack-compact util-list-cards">';

			$h .= '<div class="util-table-head">';
				$h .= '<div>'.s("Adhérent").'</div>';
				$h .= '<div>'.s("Livraisons").'</div>';
				$h .= '<div>'.s("Facture").'</div>';
				$h .= '<div>'.s("Échéance").'</div>';
				$h .= '<div class="text-end">'.s("Montant").'</div>';
				$h .= '<div></div>';
			$h .= '</div>';

			foreach($groups as $key => $group) {

				if($group['type'] === 'closed') {

					$fold = 'invoice-'.$key;

					$h .= self::getFoldToggle($fold, self::getInvoiceFolded($group['folded']));

					foreach($group['fold'] as $row) {
						$h .= $this->getInvoiceRow($eStructureProducer, $eProducer, $group, $row, $fold);
					}

					continue;

				}

				$title = match($group['type']) {
					'late' => s("En retard"),
					'toInvoice' => s("À facturer"),
					'upcoming' => s("À venir")
				};

				$action = ($group['type'] === 'toInvoice' and $group['periods'] !== []) ? self::getInvoiceButton($group['periods']) : '';

				$h .= self::getGroupTitle($group, $title, $action);

				foreach($group['rows'] as $row) {
					$h .= $this->getInvoiceRow($eStructureProducer, $eProducer, $group, $row, NULL);
				}

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * « Facturer » les périodes d'un groupe : un menu qui nomme chaque période et mène à son écran de
	 * facturation, même pour une seule, le contrat nommé quand elles sont de plusieurs contrats.
	 */
	protected static function getInvoiceButton(array $periods): string {

		$withContract = (count(array_unique(array_map(fn(array $period) => $period['eContract']['id'], $periods))) > 1);

		$h = '<a data-dropdown="bottom-start" class="btn btn-outline-primary dropdown-toggle">'.\Asset::icon('receipt').' '.s("Facturer").'</a>';
		$h .= '<div class="dropdown-list">';
			foreach($periods as $period) {
				$h .= '<a href="'.ContractUi::urlInvoice($period['eContract'], $period['period']).'" class="dropdown-item">';
					$h .= ContractUi::getInvoicePeriod($period);
					if($withContract) {
						$h .= '<div class="dropdown-info">'.encode($period['eContract']['name']).'</div>';
					}
				$h .= '</a>';
			}
		$h .= '</div>';

		return $h;

	}

	/** Un rang de livraisons sur facture, nommé par la fiche facturée (`customerProducer`), celle de la facture. */
	protected function getInvoiceRow(\structure\Structure $eStructureProducer, Producer $eProducer, array $group, array $row, ?string $fold): string {

		$eSubscription = $row['eSubscription'];
		$eInvoice = $row['eInvoice'];
		$issued = ($eInvoice->notEmpty() and $eInvoice['status'] !== \selling\Invoice::DRAFT);

		$h = '<div class="util-table-row'.($fold === NULL ? '' : ' amap-payment-remise-fold').'"'.($fold === NULL ? '' : ' data-fold="'.$fold.'"').'>';

			$h .= '<div>';
				$h .= '<a href="'.SubscriptionUi::url($eStructureProducer, $eSubscription).'" class="util-list-subject">'.encode($eSubscription['customerProducer']->getName()).'</a>';
				if($group['withContract']) {
					$h .= '<div class="util-annotation">'.encode($eSubscription['contract']['name']).'</div>';
				}
			$h .= '</div>';

			$h .= '<div data-label="'.s("Livraisons").'">'.mb_ucfirst(\util\DateUi::textual($row['month'].'-01', \util\DateUi::MONTH_YEAR)).' '.\main\DesignUi::getCounter($row['baskets']).'</div>';

			$h .= '<div>';
				// Un brouillon reste à facturer, et s'ouvre depuis sa ligne pour être émis.
				if($eInvoice->notEmpty()) {
					$h .= '<a href="'.\selling\InvoiceUi::url($eInvoice).'">'.\selling\InvoiceUi::getNumber($eInvoice).'</a>';
					if($issued === FALSE) {
						$h .= ' <span class="color-muted">'.s("brouillon").'</span>';
					} else if($group['type'] === 'closed') {
						$h .= ' '.(($eInvoice['status'] === \selling\Invoice::CANCELED)
							? '<span class="color-muted">'.s("annulée").'</span>'
							: \payment\PaymentTransactionUi::getPaymentStatusBadge($eInvoice, withOverpaid: TRUE));
					}
				}
			$h .= '</div>';

			$h .= '<div'.($issued ? ' data-label="'.s("Échéance").'"' : '').'>';
				if($issued and $eInvoice['dueDate'] !== NULL) {
					$h .= \util\DateUi::numeric($eInvoice['dueDate']);
				}
			$h .= '</div>';

			$h .= '<div class="text-end util-table-stack-action">';
				$h .= \util\TextUi::money($row['amount']);
			$h .= '</div>';

			$h .= '<div class="text-end util-table-stack-action">';

				$items = '';
				$pay = '/selling/invoice:updatePaymentStatusCollection?ids[]='.($issued ? $eInvoice['id'] : '');

				if($row['pay']) {
					if($group['type'] === 'late') {
						$h .= '<a data-ajax="'.$pay.'" data-ajax-method="get" class="btn btn-sm btn-outline-primary">'.\main\DesignUi::getGestureLabel('check-lg', s("Marquer réglée")).'</a> ';
					} else {
						$items .= '<a data-ajax="'.$pay.'" data-ajax-method="get" class="dropdown-item">'.s("Marquer réglée").'</a>';
					}
				}

				$items .= self::getHistoryItem($eProducer, $eSubscription['customerProducer'], FALSE);

				$h .= \main\DesignUi::getGear($items, encode($eSubscription['customerProducer']->getName()), 'btn-sm');

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * À chaque distribution : un groupe par distribution, celles déjà livrées qui gardent une vente à
	 * régler, puis la prochaine, repliée. Le titre d'une distribution livrée mène à sa feuille, où
	 * « Réglé » règle ses ventes ensemble ; une vente se marque aussi payée seule par le panneau des
	 * ventes (`updatePaymentStatusCollection`), en contour quand elle est en retard, dans la roue sinon.
	 */
	protected function getSale(\structure\Structure $eStructureProducer, Producer $eProducer, array $groups): string {

		if($groups === []) {
			return \main\DesignUi::getBlockEmpty(s("Aucune vente à régler"));
		}

		$h = '<div class="util-table util-table-even amap-payment-remise amap-payment-sale util-table-stack util-table-stack-compact util-list-cards">';

			$h .= '<div class="util-table-head">';
				$h .= '<div>'.s("Adhérent").'</div>';
				$h .= '<div></div>';
				$h .= '<div class="text-end">'.s("Montant").'</div>';
				$h .= '<div></div>';
			$h .= '</div>';

			foreach($groups as $key => $group) {

				$day = DistributionUi::getDayTitle($group['date'], $group['withYear']);
				$sheet = $group['eDistribution']->empty() ? NULL : SheetUi::url($group['eDistribution'], $eProducer);

				$h .= self::getGroupTitle($group, ($sheet === NULL or $group['quiet']) ? $day : '<a href="'.$sheet.'">'.$day.'</a>');

				$fold = NULL;

				if($group['fold'] !== []) {
					$fold = 'sale-'.$key;
					$h .= self::getFoldToggle($fold, p("{value} vente", "{value} ventes", count($group['fold'])));
				}

				foreach([...$group['rows'], ...$group['fold']] as $row) {

					$h .= '<div class="util-table-row'.($fold === NULL ? '' : ' amap-payment-remise-fold').'"'.($fold === NULL ? '' : ' data-fold="'.$fold.'"').'>';

						$h .= $this->getMember($eStructureProducer, $row['eSubscription'], $group['withContract']);
						$h .= '<div class="hide-sm-down"></div>';
						$h .= '<div class="text-end util-table-stack-action">'.\util\TextUi::money($row['amount']).'</div>';

						$h .= '<div class="text-end util-table-stack-action">';

							$items = '';
							$pay = '/selling/sale:updatePaymentStatusCollection?ids[]='.$row['eSale']['id'];

							if($row['pay']) {
								if($group['alert'] or $group['quiet'] === FALSE) {
									$h .= '<a data-ajax="'.$pay.'" data-ajax-method="get" class="btn btn-sm btn-outline-primary">'.\main\DesignUi::getGestureLabel('check-lg', s("Marquer réglée")).'</a> ';
								} else {
									$items .= '<a data-ajax="'.$pay.'" data-ajax-method="get" class="dropdown-item">'.s("Marquer réglée").'</a>';
								}
							}

							if($sheet !== NULL) {
								$items .= '<a href="'.$sheet.'" class="dropdown-item">'.s("Ouvrir la feuille").'</a>';
							}

							$items .= self::getHistoryItem($eProducer, $row['eCustomer'], FALSE);

							$h .= \main\DesignUi::getGear($items, encode($row['eCustomer']->getName()), 'btn-sm');

						$h .= '</div>';

					$h .= '</div>';

				}

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * La page Cagnottes du bureau : les cagnottes de ses adhérents chez chaque producteur, sous son nom
	 * et « Créditer des cagnottes », dans le tableau Cagnotte de l'onglet Règlements
	 * (`WalletUi::getModeTable()`), sous le filtre des retirés
	 * (`getAmapFilters()`), qui ne montre que les cagnottes dont le solde reste à rendre ou à recouvrer.
	 *
	 * @param array{active: int, retired: int} $counts
	 */
	public function getForAmap(\structure\Structure $eStructureAmap, \Collection $cProducer, array $counts, bool $retired): string {

		if($counts['active'] === 0 and $counts['retired'] === 0) {

			return \main\DesignUi::getBlockEmpty(
				s("Aucune cagnotte d'adhérent pour l'instant"),
				s("Les cagnottes des adhérents paraissent ici dès qu'ils souscrivent à un contrat réglé par la cagnotte.")
			);

		}

		$h = $this->getAmapFilters($eStructureAmap, $counts, $retired);

		if($cProducer->empty()) {

			$empty = $retired
				? s("Aucun ancien adhérent n'a de solde dans une cagnotte.")
				: s("Il ne reste que des cagnottes d'anciens adhérents.");

			return $h.'<div class="util-empty">'.$empty.'</div>';

		}

		$uiWallet = new WalletUi();
		$first = TRUE;

		foreach($cProducer as $eProducer) {

			$h .= \main\DesignUi::getTitle('h2', encode($eProducer['producer']['name']), '<div>'.$uiWallet->getCreditCollection($eProducer).'</div>', $first ? '' : 'mt-2');

			$h .= $uiWallet->getModeTable($eProducer, $eProducer['modes']['wallet']['groups'], TRUE);

			$first = FALSE;

		}

		return $h;

	}

	/**
	 * Le filtre des retirés, en tête du corps de la page, qui ne paraît qu'avec une cagnotte à montrer,
	 * ou sur sa propre adresse. Une AMAP qui n'a aucune cagnotte n'en a pas : `getForAmap()` lui dit
	 * qu'il n'y en a pas encore. Le même rail que les modes de l'onglet Règlements (`getForProducer()`).
	 *
	 * @param array{active: int, retired: int} $counts
	 */
	public function getAmapFilters(\structure\Structure $eStructureAmap, array $counts, bool $retired): string {

		if($counts['active'] === 0 and $counts['retired'] === 0) {
			return '';
		}

		if($counts['retired'] === 0 and $retired === FALSE) {
			return '';
		}

		$h = \main\DesignUi::getFilterOption(s("Adhérents"), ['href' => self::urlAmap($eStructureAmap)], $retired === FALSE, (string)$counts['active']);
		$h .= \main\DesignUi::getFilterOption(s("Anciens adhérents"), ['href' => self::urlAmap($eStructureAmap, TRUE)], $retired, (string)$counts['retired']);

		return \main\DesignUi::getFilterOptions($h, 'mb-2');

	}

	/**
	 * L'adhérent, qui mène à sa fiche, et son contrat sous son nom : un adhérent de deux contrats a
	 * deux rangs, que le contrat distingue.
	 */
	protected function getMember(\structure\Structure $eStructureProducer, Subscription $eSubscription, bool $withContract = TRUE): string {

		$h = '<div>';
			$h .= '<a href="'.SubscriptionUi::url($eStructureProducer, $eSubscription).'" class="util-list-subject">'.encode($eSubscription['customer']->getName()).'</a>';
			if($withContract) {
				$h .= '<div class="util-annotation">'.encode($eSubscription['contract']['name']).'</div>';
			}
		$h .= '</div>';

		return $h;

	}

	/** « a, b et c », ou « a, b ou c » pour un choix. */
	public static function getList(array $values, bool $choice = FALSE): string {

		if(count($values) === 1) {
			return $values[0];
		}

		$valuesShown = ['last' => array_pop($values), 'list' => implode(', ', $values)];

		return $choice
			? s("{list} ou {last}", $valuesShown)
			: s("{list} et {last}", $valuesShown);

	}

	/**
	 * L'onglet Règlements de Mon espace : les échéances de tous les contrats, dans l'ordre des dates, pour savoir
	 * ce qui se règle quand sans ouvrir chaque contrat, puis les cagnottes que la prochaine distribution ne met
	 * pas en défaut (les autres restent en tête du tableau de bord, `HomeUi::get()`). Une échéance que le
	 * producteur a notée réglée reste dans la liste et le dit dans sa colonne, comme l'échéancier de la fiche du
	 * contrat. Comment chacun se règle reste sur la fiche, qui le dit avec ses moyens et l'ordre du chèque
	 * (`SubscriptionUi::getPayment()`).
	 *
	 * L'ancien montant ne se barre que sur la fiche : Mon espace dit ce qui est à régler, et l'histoire d'un
	 * montant qui a baissé appartient au contrat.
	 *
	 * Statique : le constructeur charge le script des gestes du producteur, que l'adhérent n'a pas.
	 * Sans échéance, l'onglet le dit en une ligne, comme toute liste vide du package.
	 */
	public static function getSpace(\structure\Structure $eStructureAmap, \Collection $cSubscriptionPayment, \Collection $cCustomerWallet): string {

		$h = '';

		if($cSubscriptionPayment->empty()) {
			$h .= \main\DesignUi::getBlockEmpty(s("Aucune échéance"));
		} else {

			\Asset::css('amap', 'subscription.css');

			$h .= \main\DesignUi::getTitle('h2', s("Le règlement"));

			$h .= '<div class="util-table amap-home-payments mb-2">';

				$h .= '<div class="util-table-head">';
					$h .= '<div>'.s("Échéance").'</div>';
					$h .= '<div>'.s("Contrat").'</div>';
					$h .= '<div class="text-end">'.s("Montant").'</div>';
					$h .= '<div>'.s("Règlement").'</div>';
				$h .= '</div>';

				// Une échéance reportée a deux rangs (`SubscriptionPaymentLib::getSpaceRows()`) : celui de sa date
				// d'origine, atténué, qui dit où elle est partie, et celui de sa nouvelle date, qui dit d'où elle vient.
				foreach($cSubscriptionPayment as $eSubscriptionPayment) {

					$postponed = ($eSubscriptionPayment['postponedTo'] !== NULL);

					$h .= '<div class="util-table-row">';
						$h .= '<div>'.\util\DateUi::numeric($postponed ? $eSubscriptionPayment['postponedFrom'] : $eSubscriptionPayment['dueAt'], \util\DateUi::DATE).'</div>';
						$h .= '<div>'.encode($eSubscriptionPayment['subscription']['contract']['name']).'</div>';
						$h .= $postponed
							? '<div class="text-end color-muted">'.\util\TextUi::money($eSubscriptionPayment['amount']).'</div>'
							: '<div class="text-end"><b>'.\util\TextUi::money($eSubscriptionPayment['amount']).'</b></div>';
						$h .= '<div>'.($postponed ? '<span class="color-muted">'.s("Reporté au {value}", self::getShortDay($eSubscriptionPayment['postponedTo'])).'</span>' : self::getSpaceState($eSubscriptionPayment)).'</div>';
					$h .= '</div>';

				}

			$h .= '</div>';

		}

		// La recharge revient sur cet onglet, où la cagnotte se relit créditée.
		foreach($cCustomerWallet as $eCustomerWallet) {
			if($eCustomerWallet['due'] === FALSE) {
				$h .= new WalletUi()->getHome($eCustomerWallet, HomeUi::urlSpace($eStructureAmap, 'payment'));
			}
		}

		return $h;

	}

	public static function p(string $property): \PropertyDescriber {

		$d = SubscriptionPayment::model()->describer($property, [
			'receivedAt' => s("Date de réception"),
		]);

		switch($property) {

			// La date de réception n'est pas une colonne de l'échéance : elle se lit et s'écrit sur le règlement de
			// sa ligne de cagnotte (`SubscriptionPaymentLib::redate()`), au plus aujourd'hui comme lui.
			case 'receivedAt' :
				$d->field = fn(\util\FormUi $form, SubscriptionPayment $e) => $form->date('receivedAt', $e['receivedAt'], ['max' => \Clock::date(), 'required' => TRUE]);
				break;

		}

		return $d;

	}

}
?>
