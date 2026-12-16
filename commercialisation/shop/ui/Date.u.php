<?php
namespace shop;

class DateUi {

	// Ce qui empêche de changer une case de calendrier, chaque cause sous son icône (`getDateIcon()`)
	const DATE_CANCELED = 'canceled';
	const DATE_LOCKED = 'locked';
	const DATE_CLOSED = 'closed';

	public function __construct() {

		\Asset::css('shop', 'date.css');

		\Asset::css('shop', 'manage.css');
		\Asset::js('shop', 'manage.js');
		\Asset::js('main', 'deckTabs.js');

	}

	public static function name(Date $e): string {

		if($e['deliveryDate'] === NULL) {
			return s("En continu");
		}

		return s("Livraison du {value}", lcfirst(\util\DateUi::getDayName(date('N', strtotime($e['deliveryDate'])))).' '.\util\DateUi::textual($e['deliveryDate']));

	}

	public static function getUpdateTitle(Date $e): string {
		return s("Paramétrer la livraison");
	}

	public static function getUpdateLinks(Shop $eShop, Date $eDate, \selling\Sale $eSaleReference): string {
		$h = '<a href="'.ShopUi::dateModifyUrl($eShop, $eDate, $eSaleReference).'&edit" class="btn btn-secondary">'.s("Modifier ma commande").'</a> ';
		if(
			$eSaleReference->acceptCancelByCustomer() and
			$eSaleReference->canWriteFromShop($eShop)
		) {
			$h .= '<a data-ajax="'.ShopUi::dateModifyUrl($eShop, $eDate, $eSaleReference, ':doCancelCustomer').'" data-confirm="'.s("Êtes-vous sûr de vouloir annuler cette commande ?").'" class="btn btn-outline-secondary">'.s("Annuler ma commande").'</a>';
		}
		return $h;
	}

	public function togglePoint(Date $eDate, Point $ePoint, bool $selected) {

		return \util\TextUi::switch([
			'id' => 'point-switch-'.$ePoint['id'],
			'disabled' => $eDate->assertWrite() === FALSE,
			'data-ajax' => $eDate->assertWrite() ? '/shop/date:doUpdatePoint' : NULL,
			'post-id' => $eDate['id'],
			'post-point' => $ePoint['id'],
			'post-status' => $selected ? 0 : 1
		], $selected, s("Proposé"), s("Non proposé"));

	}

	public function getDeliveryPeriods(Shop $eShop, \Collection $cDateVisible, \Collection $cDateDelivery, Date $eDateSelected, int $nDateHidden): string {

		$h = \main\DesignUi::getTitle(
			'h3',
			\Asset::icon('calendar3').'&nbsp;&nbsp;'.s("Prochaines ventes"),
			$cDateDelivery->notEmpty() ? '<a '.attrs([
				'id' => 'shop-date-all',
				'class' => 'btn btn-outline-secondary'.($nDateHidden === 0 ? ' hide' : ''),
				'data-fit' => ($nDateHidden === 0) ? '1' : NULL,
				'data-url' => ShopUi::url($eShop).':dates?date='.$eDateSelected['id'].(Shop::isEmbed() ? '&embed' : ''),
				'onclick' => 'Shop.openDates(this)'
			]).'>'.s("Toutes les dates").' '.\main\DesignUi::getCounter($cDateDelivery->count()).'</a>' : ''
		);

		$h .= '<div class="shop-header-date-days">';

			foreach($cDateVisible as $eDate) {

				$h .= '<a href="'.ShopUi::dateUrl($eShop, $eDate).(Shop::isEmbed() ? '?embed' : '').'" class="'.($eDate->is($eDateSelected) ? 'selected' : '').'"'.(($eDate->is($eDateSelected) or $eDate['deliveryDate'] === NULL) ? ' data-keep' : '').'>';

					if($eDate['deliveryDate'] === NULL) {
						$h .= '<div class="shop-header-date-day-value">'.s("En continu").'</div>';
					} else {

						$h .= '<div class="shop-header-date-day-name">'.\util\DateUi::getDayName(date('N', strtotime($eDate['deliveryDate']))).'</div>';
						$h .= '<div class="shop-header-date-day-value">'.\util\DateUi::textual($eDate['deliveryDate'], \util\DateUi::DAY_MONTH).'</div>';

						if($eDate['isSoonOpen']) {

							$startAt = strtotime($eDate['orderStartAt']);

							if(date('Y-m-d', strtotime('+1 month', $startAt)) <= $eDate['deliveryDate']) {
								$day = \util\DateUi::textual($eDate['orderStartAt'], \util\DateUi::DAY_MONTH);
							} else {
								$day = (date('j', $startAt) === '1') ? s("1er") : date('j', $startAt);
							}

							$h .= '<div class="shop-header-date-day-opening">'.\Asset::icon('clock').' '.s("dès {value}", lcfirst(\util\DateUi::getDayName(date('N', $startAt))).' '.$day).'</div>';

						}

					}

				$h .= '</a>';

			}

		$h .= '</div>';

		// Le navigateur peut peindre la bande avant DOMContentLoaded, donc avant navigation.wakeup : la mesure part dès que la bande est lue
		$h .= '<script>Shop.observeDates();</script>';

		if($cDateDelivery->notEmpty()) {
			$h .= $this->getDeliverySheet();
		}

		return $h;

	}

	protected function getDeliverySheet(): string {

		$h = '<div class="util-sheet shop-date-sheet'.(Shop::isEmbed() ? ' util-sheet-inline' : '').'" id="shop-date-sheet" hidden>';

			$h .= '<div class="util-sheet-scrim" onclick="Shop.closeDates()"></div>';

			$h .= '<div class="util-sheet-panel">';

				$h .= '<div class="util-sheet-grab"></div>';

				$h .= '<div class="util-sheet-head">';
					$h .= '<h4>'.s("Toutes les dates de vente").'</h4>';
					$h .= '<a class="util-sheet-close" onclick="Shop.closeDates()">'.\Asset::icon('x-lg').'</a>';
				$h .= '</div>';

				$h .= '<div class="util-sheet-body"></div>';

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	public function getDeliverySheetBody(Shop $eShop, \Collection $ccDateDelivery, Date $eDateSelected): string {

		$h = '';

		foreach($ccDateDelivery as $state => $cDate) {

			if($cDate->empty()) {
				continue;
			}

			$title = match($state) {
				'orderable' => s("Ouvertes"),
				'soon' => s("Pas encore ouvertes"),
				'closed' => s("Fermées")
			};

			$h .= '<h5 class="shop-date-sheet-group">'.$title.' '.\main\DesignUi::getCounter($cDate->count()).'</h5>';

			$month = NULL;

			foreach($cDate as $eDate) {

				if(substr($eDate['deliveryDate'], 0, 7) !== $month) {
					$month = substr($eDate['deliveryDate'], 0, 7);
					$h .= '<div class="util-label shop-date-sheet-month">'.\util\DateUi::textual($month.'-01', \util\DateUi::MONTH_YEAR).'</div>';
				}

				$status = $this->getOrderStatus($state, $eDate);

				$h .= '<a href="'.ShopUi::dateUrl($eShop, $eDate).(Shop::isEmbed() ? '?embed' : '').'" class="shop-date-sheet-item'.($eDate->is($eDateSelected) ? ' selected' : '').'">';
					$h .= '<span class="shop-date-sheet-item-day">'.\util\DateUi::getDayName(date('N', strtotime($eDate['deliveryDate']))).' '.\util\DateUi::textual($eDate['deliveryDate'], \util\DateUi::DAY_MONTH).'</span>';
					if($status !== '') {
						$h .= '<span class="shop-date-sheet-item-status">'.$status.'</span>';
					}
				$h .= '</a>';

			}

		}

		return $h;

	}

	protected function getOrderStatus(string $state, Date $eDate): string {

		$format = fn(string $datetime) => lcfirst(\util\DateUi::getDayName(date('N', strtotime($datetime)))).' '.\util\DateUi::textual($datetime, \util\DateUi::DAY_MONTH | \util\DateUi::TIME_HOUR_MINUTE);

		return match($state) {
			'orderable' => ($eDate['orderEndAt'] === NULL) ? '' : s("Jusqu'au {value}", $format($eDate['orderEndAt'])),
			'soon' => s("Ouvre le {value}", $format($eDate['orderStartAt'])),
			'closed' => ''
		};

	}

	public function getDeliveryPeriod(Date $eDate, string $for = 'next', string $cssPrefix = 'shop'): string {

		$h = '';

		if($eDate->notEmpty()) {

			if($for === 'next') {

				if($eDate['deliveryDate'] >= \Clock::date()) {
					$title = s("Prochaine vente");
				} else {
					$title = s("Dernière vente");
				}

			} else {
				$title = s("Date de retrait");
			}

			$calendar = match($cssPrefix) {
				'shop' => \Asset::icon('calendar3'),
				'website-widget' => '📅'
			};

			$h .= '<h4>'.$calendar.'&nbsp;&nbsp;'.$title.'</h4>';
			$h .= '<div class="'.$cssPrefix.'-header-date-day">';
				$h .= \util\DateUi::getDayName(date('N', strtotime($eDate['deliveryDate']))).' '.\util\DateUi::textual($eDate['deliveryDate']).'<br/>';
			$h .= '</div>';

		} else {
			$h .= $this->getEmptyPeriod();
		}

		return $h;

	}

	protected function getEmptyPeriod(string $cssPrefix = 'shop'): string {

		$h = '<h4>'.\Asset::icon('calendar3').'&nbsp;&nbsp;'.s("Prochaine vente").'</h4>';

		$h .= '<div class="'.$cssPrefix.'-header-date-content">';
			$h .= s("Date à venir bientôt !");
		$h .= '</div>';

		return $h;

	}

	public function getOrderPeriod(Date $eDate): string {

		$orderEndAt = $eDate->getOrderEndShown();

		$h = '';

		if($eDate->acceptOrderShown()) {
			if($orderEndAt !== NULL) {
				$h .= s("Commande possible jusqu'au {date}", ['date' => lcfirst(\util\DateUi::getDayName(date('N', strtotime($orderEndAt)))).' '.\util\DateUi::textual($orderEndAt, \util\DateUi::DATE_HOUR_MINUTE)]);
			} else {
				if($eDate['deliveryDate'] !== NULL) {
					$h .= s("La prise de commandes sont ouvertes !");
				}
			}
		} else if($eDate->acceptOrderSoon()) {

			$from = lcfirst(\util\DateUi::getDayName(date('N', strtotime($eDate['orderStartAt'])))).' '.\util\DateUi::textual($eDate['orderStartAt'], \util\DateUi::DAY_MONTH | \util\DateUi::TIME_HOUR_MINUTE);

			if($orderEndAt !== NULL) {
				$h .= s("Prise de commandes ouverte du {from} jusqu'au {to}", ['from' => $from, 'to' => lcfirst(\util\DateUi::getDayName(date('N', strtotime($orderEndAt)))).' '.\util\DateUi::textual($orderEndAt, \util\DateUi::DAY_MONTH | \util\DateUi::TIME_HOUR_MINUTE)]);
			} else {
				$h .= s("Prise de commandes ouverte depuis le {from}", ['from' => $from]);
			}

		} else if($eDate->isExpiredShown()) {
			$h .= s("La vente est terminée, et il n'y a pas encore d'autre vente ouverte");
		}

		if($eDate->isOrderSoonExpiredShown()) {
			$h .= '<br/>'.\Asset::icon('exclamation-circle').'  '.s("Attention, il ne reste plus que quelques minutes pour finaliser votre commande, ne tardez pas !");
		}

		return $h;

	}

	public function getOrderLimits(Shop $eShop, \Collection $ccPoint): string {

		$points = $ccPoint->reduce(fn($c, $n) => $n + $c->count(), 0);

		$h = '';

		$orderMin = $ccPoint->getColumn('orderMin');
		if(count($orderMin) !== $points) { // Pas de valeur pour tous les points, on ajoute la valeur par défaut
			$orderMin[] = $eShop['orderMin'];
		}

		$orderMin = array_unique(array_merge([$eShop['orderMin']], $ccPoint->getColumn('orderMin')));

		if(count($orderMin) === 1) {

			$value = $orderMin[0];

			if($value > 0) {
				$h .= s("Minimum de commande de {value}", \util\TextUi::money($value));
			}

		} else {

			$min = min($orderMin);
			$max = max($orderMin);

			if($max > 0) {

				if($min > 0) {
					$h .= s("Minimum de commande compris entre {min} et {max} selon le mode de retrait", ['min' => \util\TextUi::money($min), 'max' => \util\TextUi::money($max)]);
				}

			}

		}

		return $h;

	}

	public function program(Shop $eShop): \Panel {

		$eShop->expects(['hasContinuous']);

		$choices = [
			['calendar-event', s("Une seule date"), s("Une livraison et sa période de commande"), '/shop/date:create?shop='.$eShop['id'].'&continuous=0'],
			['calendar-week', s("Plusieurs dates"), s("Les livraisons d'une période, au rythme choisi"), '/shop/date:createCollection?shop='.$eShop['id']],
		];

		if($eShop['hasContinuous'] === FALSE) {
			$choices[] = ['infinity', s("Toujours ouverte"), s("Les clients commandent quand ils veulent, sans jour de livraison"), '/shop/date:create?shop='.$eShop['id'].'&continuous=1'];
		}

		return new \Panel(
			id: 'panel-date-program',
			title: s("Programmer des livraisons"),
			body: $this->getDeckChoices($choices)
		);

	}

	protected function getDeckChoices(array $choices): string {

		$h = '<div class="util-cards util-cards-1">';

			foreach($choices as [$icon, $title, $text, $url]) {

				$h .= '<a href="'.$url.'" class="util-deck">';
					$h .= \main\DesignUi::getDeckHead($icon, 'commercialisation', $title, $text, 'chevron-right', large: TRUE);
				$h .= '</a>';

			}

		$h .= '</div>';

		return $h;

	}

	public function create(Date $e, \Collection $cProduct, Date $eDateBase = new Date()): \Panel {

		$form = new \util\FormUi([
			'columnBreak' => 'md',
			'firstColumnSize' => 25
		]);

		if($e['cCatalog']->empty()) {
			$e['source'] = 'date-direct';
		} else {
			$e['source'] = NULL;
		}

		// $eDateBase est la date de référence sur laquelle baser la nouvelle date à créer.
		if($eDateBase->notEmpty()) {

			// Setter les produits sélectionnés et leur prix s'ils sont toujours disponibles
			foreach($eDateBase['cOffer'] as $eOffer) {

				if(
					$eOffer->notEmpty() and
					$cProduct->offsetExists($eOffer['product']['id'])
				) {

					$cProduct[$eOffer['product']['id']]['checked'] = TRUE;

					if($eOffer['price'] !== NULL) {
						$cProduct[$eOffer['product']['id']]['privatePrice'] = $eOffer['price'];
					}

				}

			}

			$e['points'] = $eDateBase['points'];
			$e['source'] ??= $eDateBase->isCatalog() ? 'date-catalog' : 'date-direct';

		} else {
			$e['points'] = [];
		}

		$e['cProduct'] = $cProduct;

		$h = '';

		$h .= $form->openAjax('/shop/date:doCreate', ['id' => 'shop-date-create']);

			$h .= $form->asteriskInfo();

			$h .= $form->hidden('shop', $e['shop']);
			$h .= $form->hidden('structure', $e['structure']);
			$h .= $form->hidden('copied', $eDateBase->notEmpty());
			$h .= $form->hidden('continuous', $e['continuous']);

			if($e['continuous'] === FALSE) {
				$h .= $this->getOrderField('create', $form, $e);
				$h .= $form->dynamicGroup($e, 'deliveryDate*');
			}

			if($e['shop']['hasPoint']) {
				$h .= $form->dynamicGroup($e, 'points*');
			}

			$grid = match($e['shop']['type']) {
				Shop::PRO => s("Professionnels"),
				Shop::PRIVATE => s("Particuliers")
			};

			$h .= $form->group(
				s("Grille tarifaire"),
				$form->fake($grid)
			);

			$canSubmit = TRUE;

			if($e['shop']['shared'] === FALSE) {

				$products = '<h3 class="mt-2">'.self::p('productsList')->label.'</h3>';

				if($e['cProduct']->empty()) {

					$canSubmit = FALSE;

					$products .= new \product\ProductUi()->getWarning($e['structure']);

				} else {
					$products .= $form->dynamicField($e, 'productsList');
				}

				if($e['cCatalog']->notEmpty()) {
					
					$h .= $form->dynamicGroup($e, 'source*');
					$h .= '<div data-ref="date-catalog">';
						$h .= $form->dynamicGroup($e, 'catalogs*');
					$h .= '</div>';

					$h .= '<div data-ref="date-direct">';
						$h .= $products;
					$h .= '</div>';
					
				} else {
					$h .= $form->hidden('source', 'date-direct');
					$h .= $products;
				}

			} else {

				if($e['continuous'] === FALSE) {

					if($e['cCatalog']->empty()) {

						$canSubmit = FALSE;

						$h .= $form->group(
							self::p('catalogs')->label,
							'<div class="util-block-info">'.s("Vos producteurs n'ont pas encore connecté de catalogue à cette boutique. Vous devez d'abord battre le rappel des troupes avant de créer une première livraison !").'</div>'
						);

					} else {
						$h .= $form->hidden('source', 'date-catalog');
						$h .= $form->dynamicGroup($e, 'catalogs*');
					}

				}

			}

			$h .= '<br/>';

			if($canSubmit) {

				$h .= $form->group(
					content: \main\DesignUi::getCallout('danger', s("Veuillez corriger les erreurs en rouge pour continuer.")).
					$form->submit($e['continuous'] ? s("Ouvrir les ventes") : s("Ajouter la livraison"))
				);

			}

		$h .= $form->close();

		return new \Panel(
			id: 'panel-date-program',
			back: $eDateBase->empty() ? '/shop/date:program?shop='.$e['shop']['id'] : NULL,
			title: $e['continuous'] ? s("Ouvrir les ventes") : s("Nouvelle livraison"),
			body: $h
		);

	}

	protected function getOrderField(string $action, \util\FormUi $form, Date $eDate): string {

		$h = $form->inputGroup(
			$form->addon(s("Du")).
			$form->dynamicField($eDate, 'orderStartAt').
			$form->addon(s("au")).
			$form->dynamicField($eDate, 'orderEndAt')
		);

		$asterisk = ($action === 'create') ? $form->asterisk() : '';

		return $form->group(s("Période de prise des commandes en ligne").$asterisk, $h);
	}

	public function createCollection(Date $e, array $windows, array $calendar, array $points): \Panel {

		$e->expects(['structure', 'shop', 'cCatalog', 'ccPoint']);

		if($e['cCatalog']->empty() and $e['shop']['shared'] === FALSE) {

			return new \Panel(
				id: 'panel-date-program',
				back: '/shop/date:program?shop='.$e['shop']['id'],
				title: s("Programmer des dates de livraison"),
				body: $this->getCollectionWithoutCatalog($e)
			);

		}

		$form = new \util\FormUi([
			'columnBreak' => 'md',
			'firstColumnSize' => 25
		]);

		$weekdays = $this->getWeekdays();

		$h = $form->openAjax('/shop/date:doCreateCollection', [
			'id' => 'shop-date-create-collection',
			'data-weekdays' => json_encode($weekdays)
		]);

			$h .= $form->hidden('shop', $e['shop']);

			$period = $form->inputGroup(
				$form->addon(s("Du")).
				$form->date('periodStart', $calendar['periodStart']).
				$form->addon(s("au")).
				$form->date('periodEnd', $calendar['periodEnd'])
			);

			$h .= $form->group(s("Période").$form->asterisk(), $period);

			$rhythm = $form->select('frequency', \series\RepeatUi::p('frequency')->values, $calendar['frequency'], ['required' => TRUE]);
			$rhythm .= '<div class="util-filter-options-field mt-1">';
				$rhythm .= $form->checkboxes('days[]', array_combine(range(1, 7), array_map(fn(int $day) => \util\DateUi::getDayNameShort($day), range(1, 7))), $calendar['days'], ['all' => FALSE]);
			$rhythm .= '</div>';
			$rhythm .= '<div id="shop-date-collection-calendar" data-wrapper="dates">';
				$rhythm .= $this->getCollectionCalendar($calendar);
			$rhythm .= '</div>';

			$h .= $form->group(s("Rythme"), $rhythm);

			$h .= '<div id="shop-date-collection-rest"'.(count($calendar['dates']) === 0 ? ' class="hide"' : '').'>';

			$window = '';

			foreach($windows as $weekday => $values) {
				$window .= $this->getCollectionWindow($form, $weekdays, $weekday, $values, $values['recent']);
			}

			$h .= $form->group(s("Prise des commandes en ligne").$form->asterisk(), $window, ['data-wrapper' => 'orderWindow']);

			if($e['shop']['hasPoint']) {
				$h .= $form->dynamicGroup($e, 'points*', function(\PropertyDescriber $d) use($calendar, $points) {
					$d->field = fn(\util\FormUi $form, Date $e) => new DateUi()->getCollectionPoints($form, $e, $calendar['days'], $points);
					$d->wrapper = 'points';
				});
			}

			if($e['cCatalog']->empty()) {

				$h .= $form->group(
					self::p('catalogs')->label,
					'<div class="util-block-info">'.s("Vos producteurs n'ont pas encore connecté de catalogue à cette boutique. Vous devez d'abord battre le rappel des troupes avant de créer une première livraison !").'</div>'
				);

			} else {
				$h .= $form->dynamicGroup($e, 'catalogs*');
			}

			// Sans date cochée, ou au-delà de ce qu'un envoi crée, le bouton se grise : le script le tient à
			// jour à chaque case (`DateManage.updateCollectionCount()`).
			$checked = count($calendar['datesChecked']);

			$h .= $form->group(
				content: $form->submit(
					($checked === 0) ? s("Créer les dates de livraison") : p("Créer {value} date de livraison", "Créer {value} dates de livraison", $checked),
					[
						'disabled' => ($checked === 0 or $checked > DateLib::COLLECTION_MAX) ? TRUE : NULL,
						'data-label-none' => s("Créer les dates de livraison"),
						'data-label-singular' => s("Créer {value} date de livraison", ['value' => '{value}']),
						'data-label-plural' => s("Créer {value} dates de livraison", ['value' => '{value}'])
					]
				)
			);

			$h .= '</div>';

		$h .= $form->close();

		return new \Panel(
			id: 'panel-date-program',
			back: '/shop/date:program?shop='.$e['shop']['id'],
			title: s("Programmer des dates de livraison"),
			body: $h
		);

	}

	protected function getCollectionWithoutCatalog(Date $e): string {

		// Les deux chemins sont dans les cartes qui suivent : le bloc dit le vide sans porter de geste
		$h = \main\DesignUi::getBlockEmpty(s("Vous n'avez pas encore de catalogue"));

		$h .= $this->getDeckChoices([
			['card-checklist', s("Créer un catalogue"), s("Vous y posez vos produits et vos prix une fois, puis vous programmez autant de dates que vous voulez."), \structure\StructureUi::urlSellingCatalog($e['structure'])],
			['calendar-event', s("Programmer une seule date"), s("Vous choisissez les produits et les prix sur la date elle-même, sans passer par un catalogue."), '/shop/date:create?shop='.$e['shop']['id'].'&continuous=0']
		]);

		return $h;

	}

	protected function getWeekdays(): array {

		$weekdays = [];

		for($day = 1; $day <= 7; $day++) {
			$weekdays[$day] = lcfirst(\util\DateUi::getDayName($day));
		}

		return $weekdays;

	}

	protected function getCollectionWindow(\util\FormUi $form, array $weekdays, int $weekday, array $values, bool $visible): string {

		$h = '<div '.($visible ? '' : 'class="hide" ').'data-window="'.$weekday.'" data-wrapper="orderStartHour['.$weekday.'] orderEndHour['.$weekday.']">';
			$h .= '<div class="util-label mb-1">'.\util\DateUi::getDayName($weekday).'</div>';
			$h .= $form->inputGroup(
				$form->addon(s("Ouverture")).
				$form->number('orderStartDays['.$weekday.']', $values['orderStartDays'], ['min' => 0]).
				$this->getCollectionWeekday($form, $weekdays, $values['orderStartWeekday']).
				$form->time('orderStartHour['.$weekday.']', $values['orderStartHour']),
				['class' => 'mb-1']
			);
			$h .= $form->inputGroup(
				$form->addon(s("Fermeture")).
				$form->number('orderEndDays['.$weekday.']', $values['orderEndDays'], ['min' => 0]).
				$this->getCollectionWeekday($form, $weekdays, $values['orderEndWeekday']).
				$form->time('orderEndHour['.$weekday.']', $values['orderEndHour']),
				['class' => 'mb-2']
			);
		$h .= '</div>';

		return $h;

	}

	protected function getCollectionWeekday(\util\FormUi $form, array $weekdays, ?int $weekday): string {

		return $form->addon(s("jours avant, le {day} à", [
			'day' => '<b data-weekday>'.($weekday === NULL ? '' : $weekdays[$weekday]).'</b>'
		]));

	}

	public function updateOrderCollection(\Collection $cDate, array $windows): \Panel {

		$form = new \util\FormUi([
			'columnBreak' => 'md',
			'firstColumnSize' => 25
		]);

		$weekdays = $this->getWeekdays();

		$h = $form->openAjax('/shop/date:doUpdateOrderCollection', [
			'id' => 'shop-date-update-order-collection',
			'data-weekdays' => json_encode($weekdays)
		]);

			$h .= $this->getCollectionDates($form, $cDate);

			$window = '';

			foreach($windows as $weekday => $values) {
				$window .= $this->getCollectionWindow($form, $weekdays, $weekday, $values, TRUE);
			}

			$h .= $form->group(s("Prise des commandes en ligne").$form->asterisk(), $window, ['data-wrapper' => 'orderWindow']);

			$h .= $form->group(
				content: $form->submit(p("Modifier {value} livraison", "Modifier {value} livraisons", $cDate->count()))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-date-update-order-collection',
			title: s("Prise des commandes"),
			body: $h
		);

	}

	public function updateCatalogs(Date $eDate): \Panel {

		if($eDate['cCatalog']->empty()) {

			$h = \main\DesignUi::getBlockEmpty(
				s("Vous n'avez encore créé aucun catalogue"),
				buttons: '<a href="/catalog/catalog:create?structure='.$eDate['structure']['id'].'" class="btn btn-primary">'.\Asset::icon('plus-circle').' '.s("Nouveau catalogue").'</a>'
			);

		} else {

			$form = new \util\FormUi([
				'columnBreak' => 'md',
				'firstColumnSize' => 25
			]);

			$h = $form->openAjax('/shop/date:doUpdateCatalogs');

				$h .= $form->hidden('id', $eDate);
				$h .= $form->dynamicGroup($eDate, 'catalogs');

				$h .= $form->group(
					content: $form->submit(s("Enregistrer"))
				);

			$h .= $form->close();

		}

		return new \Panel(
			id: 'panel-date-update-catalogs',
			title: s("Catalogues"),
			body: $h
		);

	}

	public function updateCatalogsCollection(\Collection $cDate, Date $e): \Panel {

		$form = new \util\FormUi([
			'columnBreak' => 'md',
			'firstColumnSize' => 25
		]);

		$h = $form->openAjax('/shop/date:doUpdateCatalogsCollection');

			$h .= $this->getCollectionDates($form, $cDate);

			$h .= $form->dynamicGroup($e, 'catalogs');

			$h .= $form->group(
				content: $form->submit(p("Modifier {value} livraison", "Modifier {value} livraisons", $cDate->count()))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-date-update-catalogs-collection',
			title: s("Catalogues"),
			body: $h
		);

	}

	protected function getCollectionDates(\util\FormUi $form, \Collection $cDate): string {

		$h = '';

		foreach($cDate as $eDate) {
			$h .= $form->hidden('ids[]', $eDate);
		}

		$h .= $form->group(
			p("{value} livraison", "{value} livraisons", $cDate->count()),
			$cDate->makeString(fn(Date $eDate) => $this->getDayMonth($eDate).'<br/>')
		);

		return $h;

	}

	/**
	 * `$checkAll` pose à droite du titre les liens qui cochent ou décochent toutes les dates modifiables
	 * (`getCalendarCheckAll()`). Seul l'appelant sait si ce geste a un sens sur son calendrier : là où une
	 * date décochée en annule une déjà posée, « Tout décocher » les annulerait toutes.
	 *
	 * `$amap` dit les dates d'une AMAP, qui sont des distributions et non des dates « créées ».
	 *
	 * Une période refusée l'est par le message de sa cause (`DateLib::getPeriodFailure()`), le même que
	 * l'envoi. Au-delà de `DateLib::COLLECTION_MAX` dates cochées, le refus de l'envoi est dit sous le
	 * titre avant le clic, avec le nombre de dates à décocher que le script tient à jour.
	 */
	public function getCollectionCalendar(array $calendar, bool $checkAll = FALSE, bool $amap = FALSE): string {

		$form = new \util\FormUi();

		if($calendar['periodFailure'] !== NULL) {

			$message = AlertUi::getError('Date::'.$calendar['periodFailure']);

			return \main\DesignUi::getCallout('danger', ($message instanceof \Closure) ? $message($calendar['periodEndMax']) : $message);

		}

		if($calendar['days'] === []) {
			return \main\DesignUi::getBlockEmpty(s("Choisissez les jours de livraison"), attributes: ['class' => 'mt-1']);
		}

		if($calendar['dates'] === []) {
			return \main\DesignUi::getBlockEmpty(s("Aucune date de livraison dans cette période"), s("Allongez la période ou choisissez d'autres jours de livraison."), attributes: ['class' => 'mt-1']);
		}

		// Le titre compte ce que le bouton créera, les dates cochées : le script réécrit l'un et l'autre
		// à chaque case, sans quoi la même liste se lirait sous deux nombres.
		$checked = count($calendar['datesChecked']);

		$title = '<h4'.($checkAll ? '' : ' class="mt-2"').' id="shop-date-calendar-count" data-label-none="'.s("Aucune date de livraison cochée dans cette période").'" data-label-singular="'.s("{value} date de livraison dans cette période", ['value' => '{value}']).'" data-label-plural="'.s("{value} dates de livraison dans cette période", ['value' => '{value}']).'">';
			$title .= ($checked === 0) ? s("Aucune date de livraison cochée dans cette période") : p("{value} date de livraison dans cette période", "{value} dates de livraison dans cette période", $checked);
		$title .= '</h4>';

		if($checkAll) {
			$h = \main\DesignUi::getTitle(NULL, $title, self::hasCheckAll(count($calendar['datesOpen'])) ? self::getCalendarCheckAll('dates[]') : '', 'mt-2');
		} else {
			$h = $title;
		}

		$excess = $checked - DateLib::COLLECTION_MAX;

		$h .= \main\DesignUi::getCallout(
			'danger',
			($excess > 0) ? AlertUi::getError('Date::dates.max')($excess) : '',
			($excess > 0) ? '' : 'hide',
			[
				'id' => 'shop-date-calendar-max',
				'data-max' => DateLib::COLLECTION_MAX,
				'data-label' => AlertUi::getError('Date::dates.max')('{value}')
			]
		);

		$aside = [];

		if($calendar['datesClosed'] !== []) {
			$aside[] = p("Le {dates} n'est pas proposé, ses commandes sont déjà fermées.", "Les {dates} ne sont pas proposés, leurs commandes sont déjà fermées.", count($calendar['datesClosed']), ['dates' => self::getDayList($calendar['datesClosed'])]);
		}

		$occupied = count($calendar['datesOccupied']);

		if($occupied > 3) {
			$aside[] = $amap ? s("{value} distributions de cette période existent déjà.", $occupied) : s("{value} dates de cette période sont déjà créées.", $occupied);
		} else if($occupied > 0) {
			$aside[] = $amap ?
				p("Une distribution existe déjà le {dates}.", "Des distributions existent déjà les {dates}.", $occupied, ['dates' => self::getDayList($calendar['datesOccupied'])]) :
				p("Le {dates} est déjà créé.", "Les {dates} sont déjà créés.", $occupied, ['dates' => self::getDayList($calendar['datesOccupied'])]);
		}

		if($aside !== []) {
			$h .= '<p class="util-annotation">'.implode(' ', $aside).'</p>';
		}

		$h .= '<div class="util-dates">';

			foreach($calendar['months'] as $month => $dates) {

				$h .= '<div class="util-dates-month">';
					$h .= '<div class="util-label mb-1">'.\util\DateUi::textual($month.'-01', \util\DateUi::MONTH_YEAR).'</div>';
					$h .= '<div class="util-dates-grid">';

						foreach($dates as $date => ['weekday' => $weekday, 'day' => $day, 'isOccupied' => $isOccupied, 'isClosed' => $isClosed, 'isUnchecked' => $isUnchecked, 'isEditable' => $isEditable, 'isCanceled' => $isCanceled]) {

							if($isCanceled) {
								$cause = self::DATE_CANCELED;
							} else if($isOccupied and $isEditable === FALSE) {
								$cause = self::DATE_LOCKED;
							} else if($isClosed) {
								$cause = self::DATE_CLOSED;
							} else {
								$cause = NULL;
							}

							$icon = self::getDateIcon($cause);

							if($isEditable) {
								$checked = ($isUnchecked === FALSE);
							} else if($isOccupied) {
								$checked = ($isCanceled === FALSE);
							} else {
								$checked = ($isClosed === FALSE and $isUnchecked === FALSE);
							}

							// L'état que la page a montré voyage avec la case : l'envoi sait ainsi ce que le geste
							// change, même si la date a changé d'état depuis.
							if($isEditable) {
								$h .= $form->hidden($isCanceled ? 'datesCanceled[]' : 'datesActive[]', $date);
							}

							$label = \main\DesignUi::getDateLabel($weekday, $day, $icon);

							$h .= $form->checkbox('dates[]', $date, [
								'checked' => $checked,
								'disabled' => (($isOccupied and $isEditable === FALSE) or $isClosed) ? TRUE : NULL,
								'data-unchecked' => ($isClosed and $isUnchecked) ? '1' : NULL,
								'callbackFieldAttributes' => [
									'class' => 'util-date'
								],
								'callbackLabel' => fn($input) => $input.$label
							]);

						}

					$h .= '</div>';
				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * L'icône d'une case de calendrier qui ne se change pas, une par cause : une date annulée, une date
	 * verrouillée (déjà posée, reportée, ou tenue pour un adhérent), une date dont les commandes sont
	 * fermées. Le calendrier de la boutique et celui d'un producteur dans une AMAP
	 * (`\amap\DistributionUi::getHolderCalendar()`) la lisent ici. NULL pour une case libre.
	 */
	public static function getDateIcon(?string $cause): ?string {

		return match($cause) {
			self::DATE_CANCELED => 'calendar-x',
			self::DATE_LOCKED => 'lock-fill',
			self::DATE_CLOSED => 'clock',
			NULL => NULL
		};

	}

	/**
	 * Un calendrier propose de tout cocher à partir de deux dates modifiables : une seule se coche déjà
	 * d'un clic. Le même seuil vaut pour le calendrier des dates d'un producteur dans une AMAP
	 * (`\amap\DistributionUi::getHolderCalendar()`).
	 */
	public static function hasCheckAll(int $open): bool {
		return ($open >= 2);
	}

	/**
	 * Les liens « Tout cocher / Tout décocher » de `\util\FormUi::checkboxes()`, pour un calendrier dont
	 * chaque date est une case. `checkboxes()` les pose avec ses propres cases, que le calendrier n'emploie
	 * pas, et avec un `onclick` qui laisse le titre du calendrier à son ancien compte, `CheckboxField.check()`
	 * n'émettant pas `change`. Le script de l'écran écoute donc `data-check-all`, qui porte le nom des
	 * cases, et `data-checked`, qui dit le geste.
	 */
	public static function getCalendarCheckAll(string $name): string {

		$h = '<div>';
			$h .= '<a data-check-all="'.encode($name).'" data-checked="1">'.s("Tout cocher").'</a>';
			$h .= ' / ';
			$h .= '<a data-check-all="'.encode($name).'" data-checked="0">'.s("Tout décocher").'</a>';
		$h .= '</div>';

		return $h;

	}

	protected static function getDayList(array $dates): string {

		$days = array_map(fn(string $date) => \util\DateUi::textual($date, \util\DateUi::DAY_MONTH), $dates);

		if(count($days) === 1) {
			return $days[0];
		}

		return s("{list} et {last}", ['list' => implode(', ', array_slice($days, 0, -1)), 'last' => end($days)]);

	}

	public function update(Date $eDate): \Panel {

		$form = new \util\FormUi([
			'columnBreak' => 'sm'
		]);

		$h = '';

		$h .= $form->openAjax('/shop/date:doUpdate', ['id' => 'shop-date-update']);

		$h .= $form->hidden('id', $eDate['id']);

		$points = (
			$eDate['shop']['hasPoint'] and
			$eDate->isExpired() === FALSE
		) ? $form->dynamicGroup($eDate, 'points') : '';

		if($eDate['deliveryDate'] !== NULL) {

			$h .= $this->getOrderField('update', $form, $eDate);
			$h .= $form->dynamicGroup($eDate, 'deliveryDate', function(\PropertyDescriber $d) use($form, $eDate) {
				if($eDate->acceptUpdateDeliveryDate() === FALSE) {
					// Un champ désactivé n'est pas posté, et la livraison reste requise à l'envoi
					$d->attributes['disabled'] = 'disabled';
					$d->after = $form->hidden('deliveryDate', $eDate['deliveryDate']).\util\FormUi::info(s("Des paniers de l'AMAP sont prévus ce jour-là. Le jour de la livraison change avec celui de la distribution."));
				}
			});
			$h .= $points;
			$h .= $form->dynamicGroup($eDate, 'description');

		} else {

			$h .= $form->dynamicGroups($eDate, ['orderStartAt', 'orderEndAt']);
			$h .= $points;

		}

		if(
			$eDate['shop']->isPersonal() and
			$eDate['cCatalog']->notEmpty()
		) {
			$h .= $form->dynamicGroup($eDate, 'catalogs');
		}

		$h .= $form->group(
			content: $form->submit(s("Enregistrer"))
		);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-date-update',
			title: self::getUpdateTitle($eDate),
			body: $h
		);
	}

	public function getPoints(\util\FormUi $form, Date $eDate): string {

		$eDate->expects(['structure', 'ccPoint']);

		$eShop = $eDate['shop'];
		$ccPoint = $eDate['ccPoint'];

		if($ccPoint->empty()) {
			return $this->getPointsEmpty($eDate);
		}

		$h = '<div class="field-radio-group">';

			foreach($ccPoint as $type => $cPoint) {

				$h .= '<div class="date-points-title">';
					$h .= PointUi::p('type')->values[$type];
				$h .= '</div>';

				foreach($cPoint as $ePoint) {

					$checked = in_array($ePoint['id'], $eDate['points']);

					$attributes = [
						'id' => 'checkbox-'.$ePoint['id'],
						'checked' => $checked
					];

					$h .= '<div class="date-points-item '.($checked ? 'selected' : '').'">';

						$h .= '<label class="field-checkbox-label">';
							$h .= $form->inputCheckbox('points[]', $ePoint['id'], $attributes);
						$h .= '</label>';
						$h .= '<label class="date-points-label" for="'.$attributes['id'].'">';
							$h .= encode($ePoint['name']);
							$h .= match($type) {
								Point::HOME => '<div class="util-annotation">'.\util\TextUi::breakable($ePoint['zone']).'</div>',
								Point::PLACE => '<div class="util-annotation">'.encode($ePoint['address']).' '.encode($ePoint['place']).'</div>'
							};
						$h .= '</label>';

					$h .= '</div>';

				}

			}

		$h .= '</div>';

		return $h;

	}

	protected function getPointsEmpty(Date $eDate): string {

		$h = '<div class="util-block-info">';
			$h .= '<p>'.s("Avant d'enregistrer une nouvelle date, vous devez renseigner les modes de livraison disponibles pour vos clients !").'</p>';
			$h .= '<a href="/shop/point:manage?structure='.$eDate['structure']['id'].'" class="btn btn-secondary">'.s("Renseigner mes modes de livraison").'</a>';
		$h .= '</div>';

		return $h;

	}

	public function getCollectionPoints(\util\FormUi $form, Date $eDate, array $days, array $points): string {

		$eDate->expects(['structure', 'ccPoint']);

		if($eDate['ccPoint']->empty()) {
			return $this->getPointsEmpty($eDate);
		}

		$class = 'util-table util-table-bordered date-points-days';

		if(count($days) === 1) {
			$class .= ' date-points-days-single';
		} else if($days === []) {
			$class .= ' hide';
		}

		$h = '<div class="'.$class.'" style="--date-points-days: '.max(count($days), 1).'" onrender="DateManage.updateCollectionPoints(this)">';

			$h .= '<div class="util-table-head">';
				$h .= '<div class="date-points-days-row"></div>';
				$h .= '<div class="date-points-days-name">'.s("Mode de livraison").'</div>';

				for($day = 1; $day <= 7; $day++) {

					$label = '<label>';
						$label .= \util\DateUi::getDayNameShort($day);
						$label .= $form->inputCheckbox(NULL, '1', [
							'onclick' => 'CheckboxField.all(this.firstParent(\'.util-table\'), this.checked, \'[name="points['.$day.'][]"]\')'
						]);
					$label .= '</label>';

					$h .= \main\DesignUi::getCheckbox('div', $label, in_array($day, $days) ? '' : 'hide', ['data-points-day' => $day]);

				}

			$h .= '</div>';

			foreach($eDate['ccPoint'] as $type => $cPoint) {

				$h .= '<div class="util-table-title">'.PointUi::p('type')->values[$type].'</div>';

				foreach($cPoint as $ePoint) {

					$h .= '<div class="util-table-row">';

						$h .= \main\DesignUi::getCheckbox('div', '<label>'.$form->inputCheckbox(NULL, '1', [
							'onclick' => 'CheckboxField.all(this.firstParent(\'.util-table-row\'), this.checked, \'[name^="points["]\')'
						]).'</label>', 'date-points-days-row');

						$h .= '<div class="date-points-days-name">';
							$h .= encode($ePoint['name']);
							$h .= match($type) {
								Point::HOME => '<div class="util-annotation">'.\util\TextUi::breakable($ePoint['zone']).'</div>',
								Point::PLACE => '<div class="util-annotation">'.encode($ePoint['address']).' '.encode($ePoint['place']).'</div>'
							};
						$h .= '</div>';

						for($day = 1; $day <= 7; $day++) {

							$label = '<label>';
								$label .= $form->inputCheckbox('points['.$day.'][]', $ePoint['id'], [
									'checked' => in_array($ePoint['id'], $points[$day]),
									'disabled' => in_array($day, $days) ? NULL : TRUE
								]);
							$label .= '</label>';

							$h .= \main\DesignUi::getCheckbox('div', $label, in_array($day, $days) ? '' : 'hide', ['data-points-day' => $day]);

						}

					$h .= '</div>';

				}

			}

		$h .= '</div>';

		return $h;

	}

	public function getDecks(\structure\Structure $eStructure, Shop $eShop): string {

		$eShop->expects(['cDateContinuous', 'cDateNext', 'eDatePresent', 'eDateUnfolded', 'months', 'ccDatePast', 'datesSelect', 'announces']);

		$select = $eShop['datesSelect'];

		$h = '<div id="shop-dates-decks"'.($select ? ' data-batch="#batch-date"' : '').'>';

			foreach($eShop['cDateContinuous'] as $eDate) {
				$h .= $this->getDeck($eStructure, $eShop, $eDate);
			}

			if($eShop['cDateNext']->notEmpty()) {
				$h .= $this->getDeckNext($eStructure, $eShop, $eShop['cDateNext']);
			}

			if($eShop['eDatePresent']->notEmpty()) {
				$h .= $this->getDeck($eStructure, $eShop, $eShop['eDatePresent']);
			}

			if($select === FALSE) {
				foreach($eShop['months'] as $month => $figures) {
					$h .= $this->getDeckMonth($eStructure, $eShop, $month, $figures, $eShop['ccDatePast'][$month] ?? NULL);
				}
			}

		$h .= '</div>';

		if($select) {
			$h .= $this->getBatch($eShop);
		}

		return $h;

	}

	protected function getDeck(\structure\Structure $eStructure, Shop $eShop, Date $eDate): string {

		$unfolded = $eDate->is($eShop['eDateUnfolded']);

		if($unfolded) {
			$eDate = $eShop['eDateUnfolded'];
		}

		$h = '<div id="date-'.$eDate['id'].'" class="util-deck util-deck-top'.$this->getDeckAccent($eShop, $eDate).($unfolded ? ' util-deck-open' : '').' mb-2"'.($unfolded ? ' data-unfolded="'.$eDate['id'].'"' : '').'>';

			if($eShop['datesSelect']) {
				$h .= $this->getDeckHeadSelect($eStructure, $eShop, $eDate);
			} else {
				$h .= $this->getDeckHead($eStructure, $eShop, $eDate, $unfolded);
			}

			$h .= $this->getDeckStages($eStructure, $eShop, $eDate, $unfolded);

		$h .= '</div>';

		return $h;

	}

	protected function getDeckAccent(Shop $eShop, Date $eDate): string {

		if(
			$eShop->isClosedToCustomers() or
			$eDate['status'] === Date::INACTIVE
		) {
			return '';
		}

		return match($this->getStatusAccent($eShop, $eDate)) {
			'order' => ' util-deck-accent-order',
			'success' => ' util-deck-accent-success',
			'info' => ' util-deck-accent-info',
			'' => '',
		};

	}

	protected function getDeckStages(\structure\Structure $eStructure, Shop $eShop, Date $eDate, bool $unfolded): string {

		$h = '';

		if($eShop->isClosedToCustomers()) {
			$h .= '<div class="util-deck-band util-deck-band-state">'.s("Boutique fermée").'</div>';
		}

		if(
			$eShop['datesSelect'] === FALSE and
			$unfolded
		) {
			$h .= $this->getTabs($eStructure, $eShop, $eDate);
			$h .= $this->getPanels($eStructure, $eShop, $eDate);
		}

		return $h;

	}

	protected function getDeckHead(\structure\Structure $eStructure, Shop $eShop, Date $eDate, bool $unfolded): string {

		if($unfolded === FALSE) {
			$opener = $this->getOpener($eStructure, $eDate);
		} else if($this->isSlotDeck($eShop, $eDate)) {
			$opener = \main\DesignUi::getDeckToggle();
		} else {
			$opener = self::getTargetedLink(ShopUi::adminUrl($eStructure, $eShop).'?date=0');
		}

		$menu = $this->getMenu($eStructure, $eShop, $eDate, $eDate['sales']['count'], $eDate['hasDistribution']);

		return \main\DesignUi::getDeckHeadVisual(
			'',
			NULL,
			more: $this->getDeckTitle($eStructure, $eShop, $eDate, $unfolded === FALSE),
			aside: $menu ?: NULL,
			fold: $opener,
			attributes: ['class' => $unfolded ? 'date-fold-head' : '']
		);

	}

	protected function getDeckHeadSelect(\structure\Structure $eStructure, Shop $eShop, Date $eDate): string {

		$batch = ($eDate['deliveryDate'] === NULL) ? [] : $this->getBatchAccepted($eDate);

		$mark = $this->getDeckRowMark($eShop, $eDate);

		return \main\DesignUi::getDeckHeadVisual(
			'',
			$this->getDeckDay($eDate, $mark),
			$this->getDeckLine($eDate),
			aside: ($batch === []) ? NULL : \main\DesignUi::getCheckbox('label', $this->getBatchCheckbox($eDate, $batch)),
			more: $this->getDeckMore($eStructure, $eDate, $mark, TRUE)
		);

	}

	protected function getDeckTitle(\structure\Structure $eStructure, Shop $eShop, Date $eDate, bool $figures): string {

		$mark = $this->getDeckRowMark($eShop, $eDate);

		$h = '<div class="util-deck-title">'.$this->getDeckDay($eDate, $mark).'</div>';
		$h .= '<p>'.$this->getDeckLine($eDate).'</p>';
		$h .= $this->getDeckMore($eStructure, $eDate, $mark, $figures);

		return $h;

	}

	protected function getDeckDay(Date $eDate, string $mark): string {
		return (($eDate['deliveryDate'] === NULL) ? s("En continu") : $this->getDayMonth($eDate)).'<span class="hide-xs-down">'.$mark.'</span>';
	}

	/**
	 * Ce qui suit la ligne d'une date : sa marque, qui passe sous la ligne au téléphone, puis ses ventes avec `$figures`.
	 */
	protected function getDeckMore(\structure\Structure $eStructure, Date $eDate, string $mark, bool $figures): string {

		$hasVat = $eStructure->hasVat();

		$h = '<div class="date-deck-mark hide-sm-up">'.$mark.'</div>';

		if($figures and $eDate['sales']['countValid'] > 0) {

			$h .= '<div class="util-deck-figures">';
				$h .= \main\DesignUi::getDeckFigure(s("Ventes"), (string)$eDate['sales']['countValid']);
				$h .= \main\DesignUi::getDeckFigure(s("Montant"), \util\TextUi::money($eDate->getAmountValid($hasVat)).($hasVat ? ' '.$eDate->getTaxes() : ''));
			$h .= '</div>';

		}

		return $h;

	}

	protected function getDeckLine(Date $eDate): string {

		return s("Grille {value}", ShopUi::p('type')->values[$eDate['type']]);

	}

	protected function getBatchCheckbox(Date $eDate, array $batch): string {

		return new \util\FormUi()->inputCheckbox('batch[]', $eDate['id'], [
			'oninput' => 'DateManage.changeSelection()',
			'data-batch' => implode(' ', $batch)
		]);

	}

	protected function getTabs(\structure\Structure $eStructure, Shop $eShop, Date $eDate): string {

		$eDate->expects(['panels']);

		$tabs = [Date::PANEL_PRODUCTS, Date::PANEL_STRUCTURES, Date::PANEL_SALES, Date::PANEL_POINTS, Date::PANEL_SUMMARY];

		if($eShop['shared'] === FALSE) {
			array_delete($tabs, Date::PANEL_STRUCTURES);
		}

		if($eDate['deliveryDate'] === NULL) {
			array_delete($tabs, Date::PANEL_SUMMARY);
		}

		$h = '<div class="util-deck-tabs util-deck-tabs-folder util-scroll-fade">';

			foreach($tabs as $panel) {

				$id = 'date-'.$eDate['id'].'-tab-'.$panel;

				if(in_array($panel, $eDate['panels'], TRUE) === FALSE) {
					$h .= '<span id="'.$id.'" class="util-deck-tab"></span>';
					continue;
				}

				[$name, $counter, $amount, $detail] = match($panel) {
					Date::PANEL_PRODUCTS => [s("Produits"), $eDate['nProduct'], NULL, NULL],
					Date::PANEL_STRUCTURES => [s("Producteurs"), $eShop['cShare']->count(), NULL, NULL],
					Date::PANEL_SALES => [s("Ventes"), $eDate['sales']['countValid'], $this->getTabSalesAmount($eStructure, $eDate), NULL],
					Date::PANEL_POINTS => $eShop['hasPoint'] ? [s("Modes de livraison"), $eDate['nPoint'], NULL, NULL] : [s("Modes de livraison"), NULL, NULL, s("choix désactivé")],
					Date::PANEL_SUMMARY => [s("Bilan"), NULL, NULL, NULL],
				};

				$h .= '<a id="'.$id.'" onclick="DateManage.selectPanel(this)" data-panel="'.$panel.'" class="util-deck-tab'.($panel === $eDate['panel'] ? ' is-selected' : '').'">';
					$h .= '<span class="util-deck-tab-name">'.$name;
						if($counter !== NULL) {
							$h .= \main\DesignUi::getCounter($counter);
						}
						if($amount !== NULL) {
							$h .= '  ·  '.$amount;
						}
					$h .= '</span>';
					if($detail !== NULL) {
						$h .= '<small>'.$detail.'</small>';
					}
				$h .= '</a>';

			}

		$h .= '</div>';

		return $h;

	}

	protected function getTabSalesAmount(\structure\Structure $eStructure, Date $eDate): ?string {

		if($eDate['sales']['countValid'] === 0) {
			return NULL;
		}

		return \util\TextUi::money($eDate->getAmountValid($eStructure->hasVat()), precision: 0);

	}

	protected function getPanels(\structure\Structure $eStructure, Shop $eShop, Date $eDate): string {

		$eDate->expects(['panels', 'panel', 'nProduct', 'ccPoint', 'cxSale']);

		$h = '';

		foreach($eDate['panels'] as $panel) {

			$content = match($panel) {
				Date::PANEL_PRODUCTS => $this->getPanelProducts($eStructure, $eShop, $eDate),
				Date::PANEL_STRUCTURES => '<div class="util-deck-content">'.$this->getStructures($eStructure, $eShop, $eDate, $eShop['cDepartment'], $eShop['ccRange']).'</div>',
				Date::PANEL_SALES => '<div class="util-deck-content">'.$this->getFoldSales($eStructure, $eShop, $eDate).'</div>',
				Date::PANEL_POINTS => '<div class="util-deck-content">'.($eShop['hasPoint'] ? new PointUi()->getByDate($eShop, $eDate, $eDate['ccPoint']) : $this->getPanelPointsInactive($eShop)).'</div>',
				Date::PANEL_SUMMARY => $this->getPanelSummary($eStructure, $eDate),
			};

			$h .= '<div id="date-'.$eDate['id'].'-'.$panel.'" data-panel="'.$panel.'" class="util-deck-fold'.($panel === $eDate['panel'] ? ' is-selected' : '').'">'.$content.'</div>';

		}

		return $h;

	}

	protected function getPanelProducts(\structure\Structure $eStructure, Shop $eShop, Date $eDate): string {

		$h = '<div class="util-deck-content">';

			if($eDate['description'] !== NULL) {
				$h .= '<div class="util-block">'.new \editor\EditorUi()->value($eDate['description']).'</div>';
			}

			$h .= $this->getProducts($eStructure, $eShop, $eDate);

		$h .= '</div>';

		return $h;

	}

	protected function getPanelSummary(\structure\Structure $eStructure, Date $eDate): string {

		$eDate->expects(['eDatePrevious', 'cDateHistory', 'variations', 'customers', 'customersReturning', 'customersNew', 'cItemSummary', 'cItemSummaryTop', 'itemsOther']);

		$hasVat = $eStructure->hasVat();
		$taxes = $hasVat ? ' '.$eDate->getTaxes() : '';
		$variations = $eDate['variations'];

		$h = '<div class="util-deck-content">';

			$h .= \main\DesignUi::getTitle(
				NULL,
				'<div></div>',
				'<div>'.(
					(
						$eDate['cxSale']->notEmpty() and
						$eDate->acceptDownload() and
						$eDate->canDownload($eDate['eStructureSelected'])
					) ? $this->getExportDropdown($eDate['eStructureSelected'], $eDate, 'btn btn-outline-primary', s("Exporter")) : ''
				).'</div>'
			);

			$url = ShopUi::adminDateUrl($eStructure, $eDate).'&panel='.Date::PANEL_SALES;

			$figures = [];

			$figures[] = \main\DesignUi::getFigure(
				(string)$eDate['sales']['countValid'],
				p("vente", "ventes", $eDate['sales']['countValid']),
				$url,
				more: ($variations === NULL) ? '' : '<div class="date-summary-var">'.
					$this->getSummaryVariation($variations['sales'], (string)abs($variations['sales']), FALSE).
					' <span class="util-annotation">'.s("depuis le {value}", \util\DateUi::numeric($eDate['eDatePrevious']['deliveryDate'], \util\DateUi::DAY_MONTH)).'</span>'.
				'</div>',
				attributes: self::getTargetedAttributes($url)
			);

			$figures[] = \main\DesignUi::getFigure(
				\util\TextUi::money($eDate->getAmountValid($hasVat)),
				s("chiffre d'affaires").$taxes,
				more: ($variations === NULL or $variations['amount'] === NULL) ? '' : '<div class="date-summary-var">'.$this->getSummaryVariation($variations['amount'], \util\TextUi::pc(abs($variations['amount']), 1), FALSE).'</div>'
			);

			$figures[] = \main\DesignUi::getFigure(
				\util\TextUi::money($eDate->getAverageBasket($hasVat), precision: 2),
				s("panier moyen").$taxes,
				more: ($variations === NULL or $variations['basket'] === NULL) ? '' : '<div class="date-summary-var">'.$this->getSummaryVariation($variations['basket'], \util\TextUi::pc(abs($variations['basket']), 1), TRUE).'</div>'
			);

			$figures[] = \main\DesignUi::getFigure(
				s("{value} <small>sur {total}</small>", ['value' => $eDate['customersReturning'], 'total' => $eDate['customers']]),
				p("client déjà venu", "clients déjà venus", $eDate['customersReturning']),
				// Pas util-annotation : son interligne de 1,2 remonterait ce texte au-dessus de la ligne
				// de base des variations des cartes voisines, la rangée étant centrée.
				more: '<div class="date-summary-var"><span class="color-muted font-sm">'.p("{value} nouveau client", "{value} nouveaux clients", $eDate['customersNew']).'</span></div>'
			);

			$h .= \main\DesignUi::getFigures($figures);

		$h .= '</div>';

		if($eDate['cDateHistory']->count() > 1) {

			$h .= '<div class="util-deck-content">';

				\Asset::lib('main', 'chart-4.5.1.umd.min.js');

				$amounts = [];
				$sales = [];
				$labels = [];

				foreach($eDate['cDateHistory'] as $eDateHistory) {
					$amounts[] = $eDateHistory['amountValid'];
					$sales[] = $eDateHistory['sales']['countValid'];
					$labels[] = \util\DateUi::numeric($eDateHistory['deliveryDate'], \util\DateUi::DAY_MONTH);
				}

				$h .= '<h4>'.p("La dernière livraison", "Les {value} dernières livraisons", $eDate['cDateHistory']->count()).'</h4>';
				$h .= '<div class="analyze-bar">';
					$h .= '<canvas '.attr('onrender', 'UtilChart.createBarLine(this, "'.s("Chiffre d'affaires").$taxes.'", '.json_encode($amounts).', "'.s("Ventes").'", '.json_encode($sales).', '.json_encode($labels).')').'</canvas>';
				$h .= '</div>';

			$h .= '</div>';

		}

		if($eDate['cItemSummary']->notEmpty()) {

			$h .= '<div class="util-deck-content">';

				$h .= \main\DesignUi::getTitle(
					'h4',
					s("Les produits vendus"),
					'<div>'.($eDate['cItemSummary']->contains(fn($eItem) => $eItem['containsComposition'] or $eItem['containsIngredient']) ? \selling\SaleUi::getCompositionSwitch($eStructure, 'btn-outline-primary') : '').'</div>'
				);

				$h .= '<div class="analyze-chart-table">';
					$h .= $this->getSummaryProducts($eDate['cItemSummaryTop'], $eDate['itemsOther']);
					$h .= new \main\ChartUi()->buildPie(s("Part du chiffre d'affaires"), $eDate['cItemSummary'], 'price', fn($eItem) => $eItem['name']);
				$h .= '</div>';
			$h .= '</div>';

		}

		return $h;

	}

	// Le signe et la valeur dans un seul <span> : la pastille est en flex, et un signe en texte nu serait séparé du span de pc() par son gap
	protected function getSummaryVariation(int|float $variation, string $value, bool $neutralDown): string {

		if((float)$variation === 0.0) {
			return \main\DesignUi::getVariation('=');
		}

		if($variation > 0) {
			return \main\DesignUi::getVariation(\Asset::icon('arrow-up').' <span>'.s("+{value}", $value).'</span>', 'good');
		}

		return \main\DesignUi::getVariation(\Asset::icon('arrow-down').' <span>'.s("-{value}", $value).'</span>', $neutralDown ? 'neutral' : 'bad');

	}

	protected function getSummaryProducts(\Collection $cItem, ?array $itemsOther): string {

		$h = '<div class="analyze-values">';
			$h .= '<table class="tr-even">';
				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th>'.s("Produit").'</th>';
						$h .= '<th class="text-end">'.s("Vendu").'</th>';
						$h .= '<th class="text-end">'.s("Montant").'</th>';
					$h .= '</tr>';
				$h .= '</thead>';
				$h .= '<tbody>';

					foreach($cItem as $eItem) {
						$h .= '<tr>';
							$h .= '<td>'.encode($eItem['name']).'</td>';
							$h .= '<td class="text-end">'.\product\UnitUi::getValue($eItem['quantity'], $eItem['unit'], short: TRUE).'</td>';
							$h .= '<td class="text-end">'.\util\TextUi::money($eItem['price']).'</td>';
						$h .= '</tr>';
					}

					if($itemsOther !== NULL) {
						$h .= '<tr>';
							$h .= '<td class="color-muted">'.p("{value} autre produit", "{value} autres produits", $itemsOther['count']).'</td>';
							$h .= '<td></td>';
							$h .= '<td class="text-end">'.\util\TextUi::money($itemsOther['price']).'</td>';
						$h .= '</tr>';
					}

				$h .= '</tbody>';
			$h .= '</table>';
		$h .= '</div>';

		return $h;

	}

	protected function getDeckNext(\structure\Structure $eStructure, Shop $eShop, \Collection $cDate): string {

		$select = $eShop['datesSelect'];

		$rows = '';
		$checkable = FALSE;

		foreach($cDate as $eDate) {
			$rows .= $this->getDeckRow($eStructure, $eShop, $eDate);
			$checkable = ($checkable or ($select and $this->getBatchAccepted($eDate) !== []));
		}

		$summary = $this->getDeckNextSummary($cDate);

		$open = (
			($select and $checkable) or (
				$eShop['eDateUnfolded']->notEmpty() and
				$cDate->offsetExists($eShop['eDateUnfolded']['id'])
			)
		);

		return $this->getDeckGroup(
			'dates-next',
			p("{value} livraison à venir", "{value} livraisons à venir", $cDate->count()),
			$summary,
			$cDate->count(),
			$rows,
			$open,
			NULL,
			$select,
			$checkable
		);

	}

	/**
	 * Les livraisons à venir courent souvent sur plus d'un an : l'année s'écrit dès que les deux bouts n'ont pas la même,
	 * sans quoi la fin semblerait précéder le début.
	 */
	protected function getDeckNextSummary(\Collection $cDate): string {

		$eDateFirst = $cDate->first();

		if($cDate->count() === 1) {
			return $this->getDayMonth($eDateFirst);
		}

		$eDateLast = $cDate->last();

		$format = (substr($eDateFirst['deliveryDate'], 0, 4) === substr($eDateLast['deliveryDate'], 0, 4)) ? \util\DateUi::DAY_MONTH : \util\DateUi::DATE;

		return s("Du {from} au {to}", [
			'from' => mb_strtolower($this->getDayMonth($eDateFirst, $format)),
			'to' => mb_strtolower($this->getDayMonth($eDateLast, $format))
		]);

	}

	public function getSlot(\structure\Structure $eStructure, Shop $eShop, Date $eDate): string {

		if($this->isSlotDeck($eShop, $eDate)) {
			return $this->getDeck($eStructure, $eShop, $eDate);
		} else {
			return $this->getDeckRow($eStructure, $eShop, $eDate);
		}

	}

	public function getSlotId(Shop $eShop, Date $eDate): string {
		return ($this->isSlotDeck($eShop, $eDate) ? 'date-' : 'date-row-').$eDate['id'];
	}

	protected function isSlotDeck(Shop $eShop, Date $eDate): bool {

		$eShop->expects(['cDateContinuous', 'eDatePresent']);

		return (
			$eShop['cDateContinuous']->offsetExists($eDate['id']) or
			$eDate->is($eShop['eDatePresent'])
		);

	}

	protected function getOpener(\structure\Structure $eStructure, Date $eDate): string {
		return self::getTargetedLink(ShopUi::adminDateUrl($eStructure, $eDate));
	}

	// Une réponse ciblée a pour LIME_REQUEST l'adresse de sa requête, qui porte folded : les liens qu'elle rend partent de l'adresse de l'écran
	// Le pli, lui, se choisit sans requête : un lien qui le porterait ramènerait celui du rendu, DateManage.Open prend celui de la page
	protected static function getScreenUrl(string $request = LIME_REQUEST): string {
		return \util\HttpUi::removeArgument(\util\HttpUi::removeArgument($request, 'folded'), 'panel');
	}

	// Le lien garde son adresse pour un nouvel onglet ; data-ajax passe avant la navigation, dont le délégué ramènerait la page en haut
	protected static function getTargetedLink(string $url): string {
		return 'href="'.$url.'" data-ajax="'.$url.'" data-ajax-method="get" data-ajax-class="DateManage.Open"';
	}

	// Les attributs de getTargetedLink(), pour un lien que le socle des chiffres écrit lui-même
	protected static function getTargetedAttributes(string $url): array {
		return ['data-ajax' => $url, 'data-ajax-method' => 'get', 'data-ajax-class' => 'DateManage.Open'];
	}

	public function getMonth(\structure\Structure $eStructure, Shop $eShop, string $month, \Collection $cDate): string {

		$eShop->expects(['months', 'eDateUnfolded', 'datesSelect', 'announces']);

		return $this->getDeckMonth($eStructure, $eShop, $month, $eShop['months'][$month], $cDate);

	}

	protected function getDeckMonth(\structure\Structure $eStructure, Shop $eShop, string $month, array $figures, ?\Collection $cDate): string {

		$hasVat = $eStructure->hasVat();

		$rows = '';

		if($cDate !== NULL) {
			foreach($cDate as $eDate) {
				$rows .= $this->getDeckRow($eStructure, $eShop, $eDate);
			}
		}

		$summary = p("{value} livraison", "{value} livraisons", $figures['dates']);

		if($figures['countValid'] > 0) {
			$summary .= ' · '.p("{value} vente", "{value} ventes", $figures['countValid']);
			$summary .= ' · '.\util\TextUi::money($figures['amountValid']).(($hasVat and $figures['type'] !== NULL) ? ' '.\selling\CustomerUi::getTaxes($figures['type']) : '');
		}

		$click = ($cDate === NULL) ?
			'DateManage.openMonth(this, '.$eStructure['id'].', '.$eShop['id'].', \''.$month.'\')' :
			NULL;

		return $this->getDeckGroup(
			'dates-'.$month,
			ucfirst(\util\DateUi::textual($month.'-01', \util\DateUi::MONTH_YEAR)),
			$summary,
			$figures['dates'],
			$rows,
			$cDate !== NULL,
			$click,
			FALSE,
			FALSE,
			icon: '<div class="util-icon util-icon-commercialisation">'.\Asset::icon('calendar3').'</div>'
		);

	}

	protected function getDeckGroup(string $id, string $title, string $summary, int $count, string $rows, bool $open, ?string $click, bool $select, bool $checkable, ?string $icon = NULL): string {

		$layers = match(min($count, 4)) {
			1 => '',
			2 => ' util-deck-1',
			3 => ' util-deck-2',
			4 => ' util-deck-3',
		};

		$h = '<div id="'.$id.'" class="util-deck'.$layers.($open ? ' util-deck-open' : '').' mb-2">';

			if($select) {

				if($checkable) {
					$title = new \util\FormUi()->checkbox(NULL, attributes: [
						'class' => 'batch-all batch-all-group',
						'onclick' => 'DateManage.toggleGroupSelection(this)',
						'callbackLabel' => fn(string $input) => $input.' '.$title
					]);
				}

				$h .= \main\DesignUi::getDeckHeadVisual($icon ?? '', $title, $summary);

			} else {

				$h .= \main\DesignUi::getDeckHeadVisual($icon ?? '', $title, $summary, toggle: ($click === NULL) ? \main\DesignUi::getDeckToggle() : attr('onclick', $click));

			}

			if($rows !== '') {
				$h .= '<div class="util-deck-fold">'.$rows.'</div>';
			}

		$h .= '</div>';

		return $h;

	}

	protected function getDeckRow(\structure\Structure $eStructure, Shop $eShop, Date $eDate): string {

		if($eDate->is($eShop['eDateUnfolded'])) {
			$eDate = $eShop['eDateUnfolded'];

			$h = '<div id="date-row-'.$eDate['id'].'" class="util-deck-slot'.$this->getDeckAccent($eShop, $eDate).' util-deck-open" data-unfolded="'.$eDate['id'].'">';
				$h .= $this->getDeckHead($eStructure, $eShop, $eDate, TRUE);
				$h .= $this->getDeckStages($eStructure, $eShop, $eDate, TRUE);
			$h .= '</div>';

			return $h;
		}

		$hasVat = $eStructure->hasVat();

		$mark = $this->getDeckRowMark($eShop, $eDate);

		$name = '<span class="util-deck-row-name">'.$this->getDayMonth($eDate).' '.$mark.'</span>';

		$summary = '<span>';
			if($eDate['sales']['countValid'] > 0) {
				$summary .= p("{value} vente", "{value} ventes", $eDate['sales']['countValid']).' · '.\util\TextUi::money($eDate->getAmountValid($hasVat)).($hasVat ? ' '.$eDate->getTaxes() : '');
			} else if(array_key_exists($eDate['id'], $eShop['announces'])) {
				$summary .= OpenUi::getAnnounceSummary($eShop['announces'][$eDate['id']]);
			}
		$summary .= '</span>';

		if($eShop['datesSelect']) {

			$batch = $this->getBatchAccepted($eDate);

			$h = '<div id="date-row-'.$eDate['id'].'" class="util-deck-row">';
				if($batch !== []) {
					$h .= \main\DesignUi::getCheckbox('label', $this->getBatchCheckbox($eDate, $batch));
				}
				$h .= $name;
				$h .= $summary;
			$h .= '</div>';

		} else {

			$h = '<a id="date-row-'.$eDate['id'].'" '.$this->getOpener($eStructure, $eDate).' class="util-deck-row">';
				$h .= $name;
				$h .= $summary;
				$h .= '<span class="util-deck-chevron">'.\Asset::icon('chevron-down').'</span>';
			$h .= '</a>';

		}

		return $h;

	}

	protected function getDeckRowMark(Shop $eShop, Date $eDate): string {

		$orderEndAt = $eDate->getOrderEndShown();

		if($eDate['status'] === Date::INACTIVE) {
			return '<span class="badge badge-neutral badge-dot">'.s("Hors ligne").'</span>';
		}

		if($eDate->isPast()) {
			return '<span class="badge badge-delivered badge-dot">'.s("Terminé").'</span>';
		}

		$textual = fn(string $datetime) => \util\DateUi::textual(substr($datetime, 0, 10), \util\DateUi::DAY_MONTH);

		if(
			$eDate['status'] === Date::CLOSED or
			($orderEndAt !== NULL and $orderEndAt < \Clock::datetime())
		) {

			$closedAt = $eDate->getClosedAt();

			$label = ($closedAt === NULL) ?
				s("Fermées") :
				s("Fermées depuis le {value}", $textual($closedAt));

			$badge = 'badge-info';

		} else if($eShop->isClosedToCustomers()) {

			// Une boutique qui ne sert pas ses clients ne prend aucune commande, quelles que soient les bornes de la
			// livraison : la marque ne dit pas ouvert ce que la tête de la boutique dit fermé (`HeaderUi::getShop()`).
			$label = s("Fermées");
			$badge = 'badge-neutral';

		} else if($eDate->acceptOrderShown()) {

			$label = ($orderEndAt === NULL) ?
				s("Commandes ouvertes") :
				s("Commandes ouvertes jusqu'au {value}", $textual($orderEndAt));

			$badge = 'badge-confirmed';

		} else {

			$label = s("Ventes ouvertes le {value}", $textual($eDate['orderStartAt']));
			$badge = 'badge-info';

		}

		if($eShop->isClosedToCustomers()) {
			$badge = 'badge-neutral';
		}

		return '<span class="badge '.$badge.' badge-dot">'.$label.'</span>';

	}

	protected function getFoldSales(\structure\Structure $eStructure, Shop $eShop, Date $eDate): string {

		$eDate->expects(['page', 'cxSale', 'eStructureSelected']);

		$cxSale = $eDate['cxSale'];

		$h = '';

		if(
			$eDate['deliveryDate'] === NULL and
			$eDate['salesAll']['countValid'] > 0
		) {
			$h .= $this->getContinuousSummary($eDate, $eStructure->hasVat());
		}

		$h .= '<div class="data-actions">';

			$h .= '<div class="data-actions-filter">';
				if($cxSale->notEmpty()) {
					$h .= '<h3 class="mb-0">'.s("Ventes").'</h3>';
					$h .= self::getSearchSort($eStructure, $eShop, $eDate);
				}
			$h .= '</div>';

			$h .= '<div class="data-actions-filter">';

				if($eShop->canSelectStructure($eStructure)) {
					$h .= self::getSearchStructure($eStructure, $eShop, $eDate);
				}

				if(
					(
						$eShop['shared'] === FALSE or
						$eDate['eStructureSelected']->is($eStructure)
					) and
					$eDate->acceptOrder() === FALSE
				) {

					$cSaleConfirmed = $cxSale->find(fn($eSale) => $eSale['preparationStatus'] === \selling\Sale::CONFIRMED, depth: $cxSale->getDepth());

					if($cSaleConfirmed->notEmpty()) {
						$h .= '<a href="'.\selling\SaleUi::url($cSaleConfirmed->first()).'?prepare='.implode(',', $cSaleConfirmed->getIds()).'" data-ajax-navigation="never" class="btn sale-preparation-status-prepared-button" data-confirm="'.p("Il y a {value} commande confirmée à préparer. Démarrer la préparation de la commande ?", "Il y a {value} commandes confirmées à préparer. Démarrer la préparation des commandes ?", $cSaleConfirmed->count()).'">'.\Asset::icon('person-workspace').' '.s("Préparer les commandes").'</a> ';
					}

				}

				if($cxSale->notEmpty()) {
					$h .= $this->getCreateSale($eStructure, $eDate, 'btn-primary').' ';
				}

				if(
					$eDate->acceptDownload() and
					$eDate->canDownload($eDate['eStructureSelected']) and
					$cxSale->notEmpty()
				) {
					$h .= $this->getExportDropdown($eDate['eStructureSelected'], $eDate, 'btn btn-outline-primary');
				}

			$h .= '</div>';

		$h .= '</div>';

		$h .= $this->getSalesPeriod($eShop, $eDate);

		if(array_key_exists($eDate['id'], $eShop['announces'])) {
			$h .= OpenUi::getAnnounceInfo($eShop['announces'][$eDate['id']]);
		}

		if($cxSale->notEmpty()) {

			$h .= new \selling\SaleUi()->getShopList(
				$eShop,
				$eDate,
				$cxSale,
				$eShop['cPaymentMethod'],
				$eStructure->getView('viewShopSort'),
				$eDate['page'],
				self::getScreenUrl(),
			);

		} else {

			$eStructureSelected = $eDate['eStructureSelected'];

			$empty = match($eDate['salesFilter']) {
				Date::SALES_WEEK => $eStructureSelected->empty() ? s("Aucune vente ces 7 derniers jours") : s("Aucune vente ces 7 derniers jours pour {value}", encode($eStructureSelected['name'])),
				Date::SALES_TO_DELIVER => $eStructureSelected->empty() ? s("Aucune vente à livrer") : s("Aucune vente à livrer pour {value}", encode($eStructureSelected['name'])),
				Date::SALES_ALL, NULL => $eStructureSelected->empty() ? s("Aucune vente n'a encore été enregistrée") : s("Aucune vente pour {value}", encode($eStructureSelected['name'])),
			};

			if(
				$eDate['nProduct'] === 0 and
				$eShop['welcome'] !== Shop::WELCOME_PRODUCTS and
				in_array($eDate['salesFilter'], [Date::SALES_ALL, NULL], TRUE) and
				$eStructureSelected->empty() and
				($eDate->acceptOrder() or $eDate->acceptOrderSoon()) and
				in_array(Date::PANEL_PRODUCTS, $eDate['panels'], TRUE)
			) {

				$h .= \main\DesignUi::getBlockEmpty(
					s("Aucun produit n'est encore proposé à cette livraison"),
					s("Vos clients pourront commander dès que vous aurez ajouté des produits."),
					'<a onclick="DateManage.selectPanel(this)" data-panel="'.Date::PANEL_PRODUCTS.'" class="btn btn-primary">'.s("Ajouter des produits").'</a>'.
					$this->getCreateSale($eStructure, $eDate, 'btn-outline-primary')
				);

				return $h;

			}

			$createSale = $this->getCreateSale($eStructure, $eDate, 'btn-primary');

			$h .= \main\DesignUi::getBlockEmpty($empty, buttons: $createSale);

		}

		return $h;

	}

	protected function getSalesPeriod(Shop $eShop, Date $eDate): string {

		if(
			$eDate['deliveryDate'] === NULL or
			$eDate['orderStartAt'] === NULL or
			$eDate['orderEndAt'] === NULL
		) {
			return '';
		}

		$format = fn(string $datetime) => lcfirst(\util\DateUi::getDayName(date('N', strtotime($datetime)))).' '.\util\DateUi::textual($datetime, \util\DateUi::DAY_MONTH | \util\DateUi::TIME_HOUR_MINUTE);

		$period = ['from' => $format($eDate['orderStartAt']), 'to' => $format($eDate['orderEndAt'])];

		// Les bornes restent celles de la livraison, mais une boutique qui ne sert pas ses clients ne prend aucune commande :
		// la phrase ne dit pas ouvert ce que la marque et la bande de la livraison disent fermé (`getDeckRowMark()`).
		$text = $eShop->isClosedToCustomers() ?
			s("Prise de commandes du {from} au {to}", $period) :
			s("Prise de commandes ouvertes du {from} au {to}", $period);

		return \main\DesignUi::getCallout('info', $text);

	}

	protected function getBatchAccepted(Date $eDate): array {

		$eDate->expects(['shop', 'hasSales', 'hasDistribution']);

		$batch = [];

		if($eDate->assertWrite()) {

			if($eDate->acceptUpdateOrderCollection()) {
				$batch[] = 'accept-order';
			}

			if($eDate->acceptUpdateCatalogs()) {
				$batch[] = 'accept-catalogs';
			}

		}

		if(
			$eDate->assertDelete() and
			$eDate->acceptDeleteEmpty() and
			$eDate->acceptDeleteNoDistribution()
		) {
			$batch[] = 'accept-delete';
		}

		return $batch;

	}

	public function getBatch(Shop $eShop): string {

		$count = fn(string $test) => ' '.\main\DesignUi::getCounter('', class: 'batch-item-count', attributes: ['data-batch-test' => $test, 'data-batch-contains' => 'count', 'data-batch-only' => 'hide']);

		$menu = '<a data-ajax="/shop/date:updateOrderCollection" data-ajax-method="get" data-batch-test="accept-order" data-batch-contains="get" data-batch-not-contains="hide" class="batch-item">';
			$menu .= \Asset::icon('clock');
			$menu .= '<span>'.s("Prise des commandes").$count('accept-order').'</span>';
		$menu .= '</a>';

		if($eShop->isPersonal()) {
			$menu .= '<a data-ajax="/shop/date:updateCatalogsCollection" data-ajax-method="get" data-batch-test="accept-catalogs" data-batch-contains="get" data-batch-not-contains="hide" class="batch-item">';
				$menu .= \Asset::icon('journal-bookmark');
				$menu .= '<span>'.s("Catalogues").$count('accept-catalogs').'</span>';
			$menu .= '</a>';
		}

		$danger = '<a data-ajax="/shop/date:doDeleteCollection" data-batch-test="accept-delete" data-batch-contains="post" data-batch-not-contains="hide" data-confirm="'.s("Confirmer la suppression de ces livraisons ?").'" class="batch-item">';
			$danger .= \Asset::icon('trash');
			$danger .= '<span>'.s("Supprimer").$count('accept-delete').'</span>';
		$danger .= '</a>';

		return \util\BatchUi::group('batch-date', $menu, $danger, title: s("Pour les livraisons sélectionnées"), hide: 'DateManage.hideSelection()');

	}

	protected function getContinuousSummary(Date $eDate, bool $hasVat): string {

		$filters = [
			Date::SALES_TO_DELIVER => [s("À livrer"), 'salesToDeliver'],
			Date::SALES_ALL => [s("Toutes les ventes"), 'salesAll'],
			Date::SALES_WEEK => [s("7 derniers jours"), 'salesWeek'],
		];

		$h = '<div class="util-cards util-cards-3 mb-2">';

			foreach($filters as $sales => [$title, $property]) {

				$url = \util\HttpUi::setArgument(\util\HttpUi::removeArgument(self::getScreenUrl(), 'page'), 'sales', $sales);
				$selected = ($eDate['salesFilter'] === $sales);

				$figures = \main\DesignUi::getDeckFigure(s("Ventes"), (string)$eDate[$property]['countValid']);

				if(
					$sales !== Date::SALES_TO_DELIVER and
					$eDate[$property]['countValid'] > 0
				) {
					$figures .= \main\DesignUi::getDeckFigure(s("Montant"), \util\TextUi::money($eDate->getAmountValid($hasVat, $property)).($hasVat ? ' '.$eDate->getTaxes() : ''));
				}

				$h .= '<a '.self::getTargetedLink($url).' class="util-deck'.($selected ? ' util-deck-selected' : '').'">';
					$h .= \main\DesignUi::getDeckHeadVisual('', ($selected ? \Asset::icon('check-circle-fill') : '').$title, more: '<div class="util-deck-figures">'.$figures.'</div>');
				$h .= '</a>';

			}

		$h .= '</div>';

		return $h;

	}

	protected function getDayMonth(Date $eDate, int $format = \util\DateUi::DAY_MONTH): string {
		return \util\DateUi::getDayName((int)date('N', strtotime($eDate['deliveryDate']))).' '.\util\DateUi::textual($eDate['deliveryDate'], $format);
	}

	protected function getPanelPointsInactive(Shop $eShop): string {

		return \main\DesignUi::getBlockEmpty(
			s("Vos clients ne choisissent pas de mode de livraison"),
			s("Le choix est désactivé sur la boutique : c'est à vous de leur dire comment retirer leurs commandes."),
			'<a data-ajax="/shop/:doUpdatePoint" post-id="'.$eShop['id'].'" post-has-point="1" data-confirm="'.s("Souhaitez-vous réellement réactiver le choix du mode de livraison sur votre boutique ?").'" class="btn btn-primary">'.s("Réactiver le choix").'</a>',
			cta: TRUE
		);

	}

	protected function getCreateSale(\structure\Structure $eStructure, Date $eDate, string $btn): string {

		if(
			$eDate->acceptCreateSale() === FALSE or
			$eDate->canCreateSale($eDate['eStructureSelected']) === FALSE
		) {
			return '';
		}

		$eStructureSale = $eDate['eStructureSelected']->empty() ? $eStructure : $eDate['eStructureSelected'];

		return '<a href="/selling/sale:createCollection?structure='.$eStructureSale['id'].'&shopDate='.$eDate['id'].'"  class="btn '.$btn.'">'.\Asset::icon('plus-circle').' '.s("Saisir une vente").'</a>';

	}

	public function getMenu(\structure\Structure $eStructure, Shop $eShop, Date $eDate, int $sales, bool $hasDistribution = FALSE): string {

		$eDate->expects(['structure']);

		$items = '';

		if($eDate->assertWrite()) {

			$items .= '<a href="/shop/date:update?id='.$eDate['id'].'" class="dropdown-item">'.self::getUpdateTitle($eDate).'</a>';

			if(
				$eShop->isShared() === FALSE and
				$eDate->acceptAddOffer()
			) {
				$items .= '<a href="/catalog/offer:createCollection?date='.$eDate['id'].'" class="dropdown-item">'.($eDate['deliveryDate'] === NULL ? s("Ajouter des produits aux ventes en continu") : s("Ajouter des produits à la livraison")).'</a>';
			}

		}

		if($eShop->assertWrite()) {
			$items .= match($eDate['deliveryDate']) {
				NULL => '<a href="/shop/date:program?shop='.$eShop['id'].'" class="dropdown-item">'.s("Ajouter une livraison datée").'</a>',
				default => '<a href="/shop/date:create?shop='.$eShop['id'].'&continuous=0&date='.$eDate['id'].'" class="dropdown-item">'.s("Nouvelle livraison à partir de celle-ci").'</a>'
			};
		}

		if(
			$eShop['emailOpen'] === FALSE and
			$eDate->assertWrite() and (
				$eDate->acceptOrderSoon() or
				$eDate->acceptOrder()
			)
		) {

			$items .= '<div class="dropdown-subtitle">';
				$items .= s("Programmer une campagne d'e-mailing");
				$items .= '<br/>';
					if($eDate->acceptOrderSoon()) {
						$items .= s("à l'ouverture des ventes");
					}
			$items .= '</div>';


			if($eDate->acceptOrder()) {

				$items .= '<a href="/selling/campaign:create?structure='.$eStructure['id'].'&source=shop&sourceShop='.$eShop['id'].'" class="dropdown-item">'.s("Maintenant").'</a>';


				$minFavoriteScheduledAt = new \selling\Campaign()->getMinFavoriteScheduledAt($eStructure);

				if(
					$eDate['orderEndAt'] > $minFavoriteScheduledAt and
					$minFavoriteScheduledAt > $eDate['orderStartAt']
				) {

					if(str_starts_with($minFavoriteScheduledAt, \Clock::date())) {
						$label = s("Aujourd'hui à {date}", ['date' => \util\DateUi::numeric($minFavoriteScheduledAt, \util\DateUi::TIME_HOUR_MINUTE)]);
					} else {
						$label = s("Demain à {date}", ['date' => \util\DateUi::numeric($minFavoriteScheduledAt, \util\DateUi::TIME_HOUR_MINUTE)]);
					}

					$items .= '<a href="/selling/campaign:create?structure='.$eStructure['id'].'&source=shop&sourceShop='.$eShop['id'].'&scheduledAt='.$minFavoriteScheduledAt.'" class="dropdown-item">'.$label.'</a>';

				}

			} else {

				$minStartAt = new \selling\Campaign()->getMinScheduledAt();

				$startAt = $eDate['orderStartAt'];
				if($startAt < $minStartAt) {
					$startAt = $minStartAt;
				}

				$items .= '<a href="/selling/campaign:create?structure='.$eStructure['id'].'&source=shop&sourceShop='.$eShop['id'].'&scheduledAt='.$startAt.'" class="dropdown-item">'.\util\DateUi::getDayName(date('N', strtotime($startAt))).' '.\util\DateUi::numeric($startAt, \util\DateUi::DATE_HOUR_MINUTE).'</a>';

				if($eStructure->conf(\selling\Configuration::class)['emailDefaultTime'] !== NULL) {

					$defaultAt = substr($startAt, 0, 10).' '.$eStructure->conf(\selling\Configuration::class)['emailDefaultTime'];

					if($defaultAt < $minStartAt) {
						$defaultAt = $minStartAt;
					}

					if($defaultAt < $eDate['orderStartAt']) {
						$defaultAt = date('Y-m-d H:i:00', strtotime($defaultAt.' + 1 DAY'));
					}

					if($defaultAt < $eDate['orderEndAt']) {
						$items .= '<a href="/selling/campaign:create?structure='.$eStructure['id'].'&source=shop&sourceShop='.$eShop['id'].'&scheduledAt='.$defaultAt.'" class="dropdown-item">'.\util\DateUi::getDayName(date('N', strtotime($defaultAt))).' '.\util\DateUi::numeric($defaultAt, \util\DateUi::DATE_HOUR_MINUTE).'</a>';
					}

					if($eStructure->conf(\selling\Configuration::class)['emailDefaultTime'] !== NULL) {

						$nextAt = date('Y-m-d H:i:00', strtotime($defaultAt.' + 1 DAY'));

						if($nextAt < $eDate['orderEndAt']) {
							$items .= '<a href="/selling/campaign:create?structure='.$eStructure['id'].'&source=shop&sourceShop='.$eShop['id'].'&scheduledAt='.$nextAt.'" class="dropdown-item">'.\util\DateUi::getDayName(date('N', strtotime($nextAt))).' '.\util\DateUi::numeric($nextAt, \util\DateUi::DATE_HOUR_MINUTE).'</a>';
						}

					}

				}

			}

		}

		$itemsEnd = '';

		if($eDate->assertWrite()) {
			$itemsEnd .= match($eDate['status']) {
				Date::ACTIVE => '<a data-ajax="/shop/date:doUpdateStatus" post-id="'.$eDate['id'].'" post-status="'.Date::INACTIVE.'" class="dropdown-item">'.s("Mettre hors ligne la livraison").'</a>',
				Date::INACTIVE => '<a data-ajax="/shop/date:doUpdateStatus" post-id="'.$eDate['id'].'" post-status="'.Date::ACTIVE.'" class="dropdown-item">'.s("Remettre en ligne la livraison").'</a>'
			};
		}

		if($eDate->assertDelete() and $sales === 0) {

			if($hasDistribution) {
				$itemsEnd .= '<a class="dropdown-item disabled">';
					$itemsEnd .= '<div class="util-item-label">'.s("Supprimer la livraison").'</div>';
					$itemsEnd .= '<div class="util-item-more">'.s("Une distribution de l'AMAP s'y tient").'</div>';
				$itemsEnd .= '</a>';
			} else {
				$itemsEnd .= '<a data-ajax="/shop/date:doDelete" post-id="'.$eDate['id'].'" post-structure="'.$eDate['structure']['id'].'" post-shop="'.$eShop['id'].'" class="dropdown-item" data-confirm="'.s("Êtes-vous sûr de vouloir supprimer cette livraison ?").'">'.s("Supprimer la livraison").'</a>';
			}

		}

		if($itemsEnd !== '') {
			$items .= '<div class="dropdown-divider"></div>'.$itemsEnd;
		}

		if($items === '') {
			return '';
		}

		return \main\DesignUi::getGear($items, self::name($eDate));

	}

	public function getStatus(Shop $eShop, Date $eDate, bool $withColor = TRUE): string {

		if($eShop->isClosedToCustomers()) {
			$h = '<div class="color-muted">'.s("Boutique fermée").'</div>';
			return $withColor ? $h : strip_tags($h);
		}

		return $this->getDateStatus($eDate, $withColor);

	}

	/**
	 * Le rôle de couleur qui accompagne getStatus(), pour un composant qui teinte un fond plutôt
	 * qu'un texte. Il suit les mêmes branches, et rend une chaîne vide là où l'état ne dit rien
	 * qui mérite une couleur : une boutique fermée l'est volontairement, ce n'est pas une alerte.
	 */
	public function getStatusAccent(Shop $eShop, Date $eDate): string {

		if($eShop->isClosedToCustomers() or $eDate->empty()) {
			return '';
		}

		$orderEndAt = $eDate->getOrderEndShown();

		if($eDate['status'] === Date::CLOSED) {
			return ($eDate['deliveryDate'] === NULL) ? '' : 'success';
		}

		if($eDate->acceptOrderShown()) {
			return 'order';
		}

		if($orderEndAt < \Clock::datetime()) {

			if($eDate['deliveryDate'] !== NULL and \Clock::date() <= $eDate['deliveryDate']) {
				return 'info';
			}

			return ($eDate['deliveryDate'] === NULL) ? '' : 'success';

		}

		return 'info';

	}

	public function getDateStatus(Date $eDate, bool $withColor = TRUE): string {

		$orderEndAt = $eDate->getOrderEndShown();

		$h = '';
		$now = \Clock::datetime();

		$textDelivered = ($eDate['deliveryDate'] === NULL) ?
			s("Prises de commande fermées") :
			'<div class="color-success">'.\Asset::icon('check-lg').' '.s("Terminé").'</div>';

		if($eDate['status'] === Date::CLOSED) {
			$h .= $textDelivered;
		} else {

			if($eDate->acceptOrderShown()) {
				$h .= '<span class="color-order">';
					if($orderEndAt === NULL) {
						$h .= s("Prises de commande ouvertes");
					} else {
						$h .= s("Prises de commande ouvertes encore {value}", \util\DateUi::secondToDuration(strtotime($orderEndAt) - \Clock::timestamp(), \util\DateUi::AGO, maxNumber: 1));
					}
				$h .= '</span>';
			} else if($orderEndAt < $now) {
				if(\Clock::date() === $eDate['deliveryDate']) {
					$h .= s("Livraison aujourd'hui");
				} else if(\Clock::date() < $eDate['deliveryDate']) {
					$h .= s("En attente de livraison le {value}", \util\DateUi::numeric($eDate['deliveryDate']));
				} else {
					$h .= $textDelivered;
				}
			} else {
				$h .= s("Ouverture des ventes dans {value}", \util\DateUi::secondToDuration(strtotime($eDate['orderStartAt']) - \Clock::timestamp(), \util\DateUi::AGO, maxNumber: 1));
			}

		}

		return $withColor ? $h : strip_tags($h);

	}
	
	protected function getExportDropdown(\structure\Structure $eStructure, Date $eDate, string $btn, string $label = ''): string {
		
		$urlPdf = 'href="/shop/date:downloadPdf?id='.$eDate['id'].($eStructure->empty() ? '' : '&structure='.$eStructure['id']).'&template=@template"';
		$urlCsv = 'href="/shop/date:downloadCsv?id='.$eDate['id'].($eStructure->empty() ? '' : '&structure='.$eStructure['id']).'"';

		$eStructureConf = $eStructure->empty() ? $eDate['structure'] : $eStructure;

		$h = '<a data-dropdown="bottom-end" class="'.$btn.' dropdown-toggle">'.($label === '' ? s("Exporter les ventes") : $label).'</a>';

		$h .= new \selling\SaleUi()->getExportDropdownList(
			$eStructureConf->conf(\selling\Configuration::class)['pdfGrid'],
			$urlPdf,
			$urlCsv,
			$eDate->canDownloadCsv($eStructure),
			FALSE,
			s("ventes-".$eDate['deliveryDate'])
		);

		return $h;
		
	}

	public function getStructures(\structure\Structure $eStructure, Shop $eShop, Date $eDate, \Collection $cDepartment, \Collection $ccRange): string {

		$h = '';

		if($eShop['cShare']->notEmpty()) {

			$h .= '<table class="tr-even">';

				$h .= '<thead>';

					$h .= '<tr>';
						$h .= '<th class="hide-xs-down"></th>';
						$h .= '<th>'.s("Producteur").'</th>';
						$h .= '<th class="date-structure-catalogs">'.s("Catalogues sur cette livraison").'</th>';
						if($cDepartment->notEmpty()) {
							$h .= '<th class="hide-sm-down">'.s("Rayon").'</th>';
						}
						$h .= '<th></th>';
						$h .= '<th></th>';
					$h .= '</tr>';

				$h .= '</thead>';

				$h .= '<tbody>';

					foreach($eShop['cShare'] as $eShare) {
						$cRange = $eDate->getRanges($eShare, $ccRange[$eShare['structure']['id']] ?? new \Collection());
						$h .= $this->getStructure($eStructure, $eShop, $eDate, $eShare, $cRange, $cDepartment);
					}

				$h .= '</tbody>';

			$h .= '</table>';

		}

		return $h;

	}

	protected function getStructure(\structure\Structure $eStructure, Shop $eShop, Date $eDate, Share $eShare, \Collection $cRange, \Collection $cDepartment): string {

		$eStructureShare = $eShare['structure'];
		$isStructureSelected = ($eStructure->is($eStructureShare));

		$h = '<tr>';

			$h .= '<td class="td-min-content hide-xs-down">'.\structure\StructureUi::getLogo($eStructureShare, '2.25rem').'</td>';
			$h .= '<td>';
				$h .= '<b>'.encode($eStructureShare['name']).'</b>';
				if($isStructureSelected) {
					$h .= ' <span class="badge badge-primary">'.s("Votre structure").'</span>';
				}
				if($eStructureShare['legalCity'] !== NULL) {
					$h .= '<div class="util-annotation">'.encode($eStructureShare['legalCity']).'</div>';
				}
			$h .= '</td>';

			if($cRange->empty()) {

				$h .= '<td class="td-border t-highlight date-structure-catalogs">';
					$h .= '<span class="badge badge-info">'.s("Aucun catalogue associé").'</span>';
					if($isStructureSelected) {
						if($eStructure->canManage()) {
							$h .= '<div class="font-sm"><a href="/shop/range:create?structure='.$eStructure['id'].'&shop='.$eShop['id'].'">'.s("Associer un catalogue à cette boutique").'</a></div>';
						}
					} else {
						$h .= '<div class="util-annotation">'.s("Il associe ses catalogues lui-même, depuis sa propre boutique.").'</div>';
					}
				$h .= '</td>';

				if($cDepartment->notEmpty()) {
					$h .= '<td class="td-border t-highlight hide-sm-down"></td>';
				}

				$h .= '<td class="td-border t-highlight"></td>';

			} else {

				$h .= '<td class="td-border t-highlight date-structure-catalogs">';
					$h .= '<div class="date-structure-lines">';
						foreach($cRange as $eRange) {
							$h .= '<div>';
								$h .= '<a href="/catalog/catalog:show?id='.$eRange['catalog']['id'].'">'.encode($eRange['catalog']['name']).'</a>';
								$h .= '<small class="color-muted hide-xs-down">'.p("{value} produit", "{value} produits", $eRange['catalog']['offers']).'</small>';
							$h .= '</div>';
						}
					$h .= '</div>';
				$h .= '</td>';

				if($cDepartment->notEmpty()) {
					$h .= '<td class="td-border t-highlight hide-sm-down">';
						$h .= '<div class="date-structure-lines">';
							foreach($cRange as $eRange) {
								if($eRange['department']->empty()) {
									$h .= '<div>'.\util\TextUi::none().'</div>';
								} else {
									$eDepartment = $cDepartment[$eRange['department']['id']];
									$h .= '<div>'.\product\CategoryUi::getVignette($eDepartment, '1.75rem').encode($eDepartment['name']).'</div>';
								}
							}
						$h .= '</div>';
					$h .= '</td>';
				}

				$canUpdateRange = (
					$eDate->assertWrite() or
					($isStructureSelected and $eStructure->canWriteSelling())
				);

				$h .= '<td class="td-border t-highlight">';
					$h .= '<div class="date-structure-lines">';
						foreach($cRange as $eRange) {

							$isRangeSelected = in_array($eRange['catalog']['id'], $eDate['catalogs']);

							$h .= '<div>';
								$h .= \util\TextUi::switch([
									'id' => 'catalog-switch-'.$eRange['catalog']['id'],
									'disabled' => $canUpdateRange === FALSE,
									'data-ajax' => $canUpdateRange ? '/shop/date:doUpdateCatalog' : NULL,
									'post-date' => $eDate['id'],
									'post-catalog' => $eRange['catalog']['id'],
									'post-structure' => $eStructure['id'],
									'post-status' => $isRangeSelected ? 0 : 1
								], $isRangeSelected, s("Activé"), s("Désactivé"));
							$h .= '</div>';

						}
					$h .= '</div>';
				$h .= '</td>';

			}

			$h .= '<td class="td-border t-highlight text-end td-min-content">'.$this->getStructureActions($eStructure, $eShop, $eShare, $cDepartment).'</td>';

		$h .= '</tr>';

		return $h;

	}

	protected function getStructureActions(\structure\Structure $eStructure, Shop $eShop, Share $eShare, \Collection $cDepartment): string {

		$isStructureSelected = ($eStructure->is($eShare['structure']));
		$canRemove = ($eShop->assertWrite() and $isStructureSelected === FALSE);

		if($eShop->assertWrite() === FALSE and $isStructureSelected === FALSE) {
			return '';
		}

		$items = '<a href="'.ShopUi::producersUrl($eStructure, $eShop).'" class="dropdown-item">'.s("Voir ses catalogues").'</a>';
		if($cDepartment->notEmpty()) {
			$items .= '<a href="'.ShopUi::producersUrl($eStructure, $eShop).'" class="dropdown-item">'.s("Changer son rayon").'</a>';
		}
		if($canRemove) {
			$items .= '<div class="dropdown-divider"></div>';
			$items .= '<div class="dropdown-subtitle">'.\Asset::icon('exclamation-circle').'  '.s("Zone de danger").'  '.\Asset::icon('exclamation-circle').'</div>';
			$items .= '<a data-ajax="/shop/share:doDelete" post-id="'.$eShare['id'].'" data-confirm="'.s("Le producteur n'aura plus accès à la boutique et les clients ne pourront plus commander ses produits. Voulez-vous continuer ?").'" class="dropdown-item">'.s("Retirer de la boutique").'</a>';
		}

		return \main\DesignUi::getGear($items, encode($eShare['structure']['name']));

	}

	public function getProducts(\structure\Structure $eStructure, Shop $eShop, Date $eDate): string {

		$h = '';

		if($eShop->canSelectStructure($eStructure)) {

			$h .= \main\DesignUi::getTitle(NULL, '<div></div>', '<div>'.self::getSearchStructure($eStructure, $eShop, $eDate).'</div>');

		}

		if($eDate->isPast()) {
			$h .= $this->getDeliveredProducts($eStructure, $eShop, $eDate);
		} else {
			$h .= $this->getPendingProducts($eStructure, $eShop, $eDate);
		}

		return $h;

	}

	private static function getSearchStructure(\structure\Structure $eStructure, Shop $eShop, Date $eDate): string {

		$eShop->expects(['cShare']);
		$eDate->expects(['eStructureSelected']);

		$cShare = $eShop['cShare'];

		$id = 'search-'.microtime(TRUE);
		$url = \util\HttpUi::removeArgument(self::getScreenUrl(), 'page');

		// Pas de valeur vide : DateManage.Open retire un filtre vide de l'adresse, et sans filtre le producteur retombe sur sa propre structure
		$urlAll = \util\HttpUi::setArgument($url, 'structure', 0);

		$search = '<a data-dropdown="bottom-start" data-dropdown-id="'.$id.'" class="btn btn-outline-primary dropdown-toggle">';
			$search .= \Asset::icon('search').'  ';
			$search .= $eDate['eStructureSelected']->empty() ? s("Producteur") : encode($eDate['eStructureSelected']['name']);
		$search .= '</a>';

		if($eDate['eStructureSelected']->notEmpty()) {
			$search .= '<a '.self::getTargetedLink($urlAll).' class="btn btn-only-icon btn-outline-primary">'.\Asset::icon('x-lg').'</a>';
		}

		$h = new \util\FormUi()->inputGroup($search);
		$h .= '<div class="dropdown-list" data-dropdown-id="'.$id.'-list">';
			$h .= '<a '.self::getTargetedLink($urlAll).' class="dropdown-item '.($eDate['eStructureSelected']->empty() ? 'selected' : '').'">'.s("Tous les producteurs").'</a>';
			$h .= '<div class="dropdown-divider"></div>';
			foreach($cShare as $eShare) {
				$h .= '<a '.self::getTargetedLink(\util\HttpUi::setArgument($url, 'structure', $eShare['structure']['id'])).' class="dropdown-item '.($eShare['structure']->is($eDate['eStructureSelected']) ? 'selected' : '').'">'.encode($eShare['structure']['name']).'</a>';
			}
		$h .= '</div>';

		return $h;

	}

	private static function getSearchSort(\structure\Structure $eStructure, Shop $eShop, Date $eDate): string {

		if(
			$eDate->acceptSearchPoints() === FALSE
		) {
			return '';
		}

		$actions = [
			\structure\Member::CUSTOMER => s("Grouper par client"),
			\structure\Member::POINT => s("Grouper par mode de livraison"),
		];

		$h = '<a data-dropdown="bottom-start" class="btn btn-outline-primary dropdown-toggle">';
			$h .= \Asset::icon('funnel').'  ';
			$h .= $actions[$eStructure->getView('viewShopSort')];
		$h .= '</a>';
		$h .= '<div class="dropdown-list">';

			foreach([\structure\Member::CUSTOMER, \structure\Member::POINT] as $sort) {

				$h .= '<a '.self::getTargetedLink(\util\HttpUi::setArgument(self::getScreenUrl(), 'sort', $sort)).' class="dropdown-item '.($eStructure->getView('viewShopSort') === $sort ? 'selected' : '').'">';
					$h .= $actions[$sort];
				$h .= '</a>';

			}

		$h .= '</div>';

		return $h;

	}

	public function getDeliveredProducts(\structure\Structure $eStructure, Shop $eShop, Date $eDate): string {

		$h = '';

		if($eDate['nProduct'] === 0) {
			$h .= '<div class="util-empty">'.s("Cette vente est terminée et aucun produit n'a été vendu.").'</div>';
		} else {
			$h .= \main\DesignUi::getCallout('info', s("Cette vente est terminée et seule la liste des produits qui ont été vendus est consultable."));
		}

		$h .= new \catalog\OfferUi()->getUpdateDate($eStructure, $eShop, $eDate, TRUE);

		return $h;

	}

	public function getPendingProducts(\structure\Structure $eStructure, Shop $eShop, Date $eDate): string {

		$cCatalog = $eDate['cCatalog'];

		$empty = ($eDate['nProduct'] === 0);
		$buttons = $eDate->acceptNotShared() ? $this->getProductsButtons($eDate) : '';

		$h = '';

		if($eDate->acceptNotShared() and ($cCatalog->notEmpty() or $empty === FALSE)) {

			if($cCatalog->notEmpty()) {

				$catalogs = [];

				foreach($cCatalog as $eCatalog) {

					if($eCatalog['status'] === \catalog\Catalog::DELETED) {
						$catalogs[] = '<span class="btn btn-outline-primary disabled" style="margin: 0.125rem 0">'.s("Catalogue supprimé").'</span>';
					} else {
						$catalogs[] = '<a href="'.\structure\StructureUi::urlSellingCatalog($eStructure).'?catalog='.$eCatalog['id'].'" class="btn btn-outline-primary" style="margin: 0.125rem 0">'.\Asset::icon('pencil-fill', ['class' => 'asset-icon-flip-h']).'  '.encode($eCatalog['name']).'</a>';
					}
				}

				$catalogTitle = p("Catalogue {value}", "Catalogues {value}", count($catalogs), ['value' => implode(' ', $catalogs)]);

			} else {
				$catalogTitle = s("Produits");
			}

			$h .= \main\DesignUi::getTitle('h3', $catalogTitle, '<div>'.($empty ? '' : $buttons).'</div>');

		}

		$cCatalogDeleted = $cCatalog->find(fn($eCatalog) => $eCatalog['status'] === \catalog\Catalog::DELETED);

		if($cCatalogDeleted->notEmpty()) {
			$h .= \main\DesignUi::getCallout('info', p("{value} catalogue a été supprimé.", "{value} catalogues ont été supprimés.", $cCatalogDeleted->count()));
		}

		if($empty) {

			$text = '';

			if($cCatalog->notEmpty()) {
				$title = p("Il n'y a aucun produit dans le catalogue", "Il n'y a aucun produit dans les catalogues", $cCatalog->count());
			} else {

				$title = s("Il n'y a aucun produit disponible à la vente");

				if($eShop['shared']) {
					$text = s("Les produits de cette livraison viennent des catalogues que les producteurs de la boutique y associent.");
					$buttons .= '<a href="'.ShopUi::adminDateUrl($eStructure, $eDate, Date::PANEL_STRUCTURES).'" class="btn btn-primary">'.s("Voir les producteurs").'</a>';
				}

			}

			$h .= \main\DesignUi::getBlockEmpty($title, $text, $buttons);

		} else {
			$h .= new \catalog\OfferUi()->getUpdateDate($eStructure, $eShop, $eDate, FALSE);
		}

		return $h;

	}

	protected function getProductsButtons(Date $eDate): string {

		// Un catalogue ferme l'ajout de produits à la main (acceptAddOffer()) : offertes ensemble, les deux voies s'excluent sans que l'une précède l'autre, et restent en contour. Une voie offerte seule est l'action de l'état vide et prend le plein ; à droite d'une liste garnie, elle l'accompagne en contour
		$hasCatalogButton = ($eDate['deliveryDate'] === NULL);
		$hasOfferButton = $eDate->acceptAddOffer();

		$btn = ($eDate['nProduct'] === 0 and $hasCatalogButton !== $hasOfferButton) ? 'btn-primary' : 'btn-outline-primary';

		$h = '';

		if($hasCatalogButton) {

			$h .= '<a href="/shop/date:updateCatalogs?id='.$eDate['id'].'" class="btn '.$btn.'">';
				if($eDate['catalogs']) {
					$h .= \Asset::icon('gear-fill').' '.s("Changer de catalogue");
				} else {
					$h .= \Asset::icon('plus-circle').' '.s("Ajouter un catalogue");
				}
			$h .= '</a> ';

		}

		if($hasOfferButton) {

			$h .= '<a href="/catalog/offer:createCollection?date='.$eDate['id'].'" class="btn '.$btn.'">';
				$h .= \Asset::icon('plus-circle').' ';
				if($eDate['nProduct'] === 0) {
					$h .= s("Ajouter des produits à la vente");
				} else {
					$h .= s("Ajouter des produits");
				}
			$h .= '</a>';

		}

		return $h;

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Date::model()->describer($property, [
			'orderStartAt' => s("Ouverture des commandes"),
			'orderEndAt' => s("Fin des commandes"),
			'deliveryDate' => s("Livraison des commandes"),
			'source' => s("Gamme de produits proposée à la vente"),
			'catalogs' => s("Choisir les catalogues proposés à la vente"),
			'description' => s("Complément d'information"),
			'productsList' => s("Choisir les produits proposés à la vente"),
			'status' => s("Statut"),
			'points' => s("Modes de livraison activés"),
		]);

		switch($property) {

			case 'status' :
				$d->field = 'switch';
				$d->attributes = [
					'labelOn' => s("En ligne - visible pour tous"),
					'labelOff' => s("Hors ligne - visible seulement de vous"),
				];
				break;

			case 'source' :
				$d->field = 'radio';
				$d->values = [
					'date-catalog' => s("Passer par les catalogues"),
					'date-direct' => s("Choisir mes produits"),
				];
				$d->required = TRUE;
				break;

			case 'description' :
				$d->labelAfter = \util\FormUi::info(s("Utilisez cet espace pour donner à vos clients des informations valables uniquement pour cette livraison, comme par exemple <i>Dernière vente avant nos congés annuels !</i>"));
				break;

			case 'orderStartAt' :
				$d->labelAfter = fn($e) => ($e->exists() and $e['deliveryDate'] === NULL) ? \util\FormUi::info(s("Vous pouvez laisser ce champ vide si vous souhaitez vendre immédiatement.")) : NULL;
				break;

			case 'orderEndAt' :
				$d->labelAfter = fn($e) => ($e->exists() and $e['deliveryDate'] === NULL) ? \util\FormUi::info(s("Vous pouvez laisser ce champ vide si vous les prises de commande sont ouvertes sans limitation de durée.")) : NULL;
				break;

			case 'deliveryDate' :
				$d->prepend = s("Le");
				break;

			case 'catalogs' :
				$d->field = fn(\util\FormUi $form, Date $eDate) => new \catalog\CatalogUi()->getField($form, $eDate, $eDate['shop']['shared']);
				break;

			case 'productsList' :
				$d->field = function(\util\FormUi $form, Date $e) {
					return new \selling\ItemUi()->getCreateByProductField(
						'date',
						$e['cProduct'], $e['cCategory'], $e['cCatalog'],
						fn($cProduct) => \catalog\OfferUi::getCreateByCategory($form, $e['structure'], new \catalog\Catalog(), $e['type'], $cProduct)
					);
				};
				$d->wrapper = 'productsList';
				$d->group = [
					'for' => FALSE
				];
				break;

			case 'points':
				$d->field = function(\util\FormUi $form, Date $e) {
					return new DateUi()->getPoints($form, $e);
				};
				$d->labelAfter = fn(Date $e) => \util\FormUi::info(s("Vous pouvez <link>désactiver le choix du mode de livraison</link> par vos clients dans les paramètres de la boutique.", ['link' => '<a href="/shop/configuration:update?id='.$e['shop']['id'].'">']));
				break;

		}

		return $d;

	}
}
