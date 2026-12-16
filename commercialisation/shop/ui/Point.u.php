<?php
namespace shop;

class PointUi {

	public function __construct() {

		\Asset::css('shop', 'point.css');

	}

	public function createFirst(Shop $eShop): string {

		$h = '<div class="util-block-info">';
			$h .= '<h4>'.s("Bienvenue sur la nouvelle boutique de votre ferme !").'</h4>';
			$h .= '<p>'.s("Vous avez créé avec succès la boutique qui vous permettra de vendre votre production en ligne.").'<br/>'.s("Avant de créer votre première vente, choisissez la façon dont vous souhaitez livrer vos clients, à domicile ou en point de retrait.").'</p>';
			$h .= '<p class="mb-2"><a href="/shop/point:manage?structure='.$eShop['structure']['id'].'" class="btn btn-secondary">'.s("Configurer les modes de livraison").'</a></p>';
			$h .= '<p>'.s("Vous pouvez également <link>désactiver le choix du mode de livraison</link> pour vos clients lorsqu'ils commandent sur la boutique, ce sera à vous de les informer de la façon dont ils peuvent retirer leurs commandes.", ['link' => '<a data-ajax="/shop/:doUpdatePoint" post-id="'.$eShop['id'].'" post-has-point="0" data-confirm="'.s("Souhaitez-vous réellement réactiver le choix du mode de livraison sur votre boutique ?").'">']).'</p>';
		$h .= '</div>';

		return $h;

	}

	public function getList(\structure\Structure $eStructure, \Collection $cc, array $pointsUsed = []): string {

		if($eStructure->isAmap()) {
			return $this->getListAmap($eStructure, $cc);
		}

		$h = '';

		$h .= '<div class="util-split util-split-equal">';

			$h .= '<div>';
				$h .= '<h3>'.s("Livraison en point de retrait").'</h3>';
				$h .= '<div class="util-block stick-xs">';

					if($cc->offsetExists(Point::PLACE)) {
						$h .= $this->getPoints('write', $eStructure, new Shop(), $cc[Point::PLACE], pointsUsed: $pointsUsed);
					} else {

						$h .= '<div class="util-empty">';
							if($eStructure->canManage()) {
								$h .= s("La livraison en point de retrait collectif n'est pas activée sur votre ferme. Pour l'activer, ajoutez un premier point de retrait !");
							} else {
								$h .= s("La livraison en point de retrait collectif n'est pas activée sur la ferme.");
							}
						$h .= '</div>';

					}

					if($eStructure->canManage()) {
						$h .= '<a href="/shop/point:create?structure='.$eStructure['id'].'&type='.Point::PLACE.'" class="btn btn-outline-primary">'.\Asset::icon('house-fill').' '.s("Ajouter un point de retrait").'</a>';
					}

				$h .= '</div>';
			$h .= '</div>';
			$h .= '<div>';
				$h .= '<h3>'.s("Livraison à domicile").'</h3>';
				$h .= '<div class="util-block stick-xs">';

					if($cc->offsetExists(Point::HOME)) {
						$h .= $this->getPoints('write', $eStructure, new Shop(), $cc[Point::HOME], pointsUsed: $pointsUsed);
					} else {

						$h .= '<div class="util-empty">';
							if($eStructure->canManage()) {
								$h .= s("La livraison à domicile n'est pas activée sur votre ferme. Pour l'activer, créez une première tournée avec les zones géographiques dans lesquelles vous acceptez de livrer vos clients !");
							} else {
								$h .= s("La livraison à domicile n'est pas activée sur la ferme.");
							}
						$h .= '</div>';

					}

					if($eStructure->canManage()) {
						$h .= '<div style="margin-bottom: 0.5rem"><a href="/shop/point:create?structure='.$eStructure['id'].'&type='.Point::HOME.'&mode='.Point::TOUR.'" class="btn btn-outline-primary">'.\Asset::icon('geo-alt-fill').' '.s("Ajouter une tournée de livraison").'</a></div>';
						$h .= '<div><a href="/shop/point:create?structure='.$eStructure['id'].'&type='.Point::HOME.'&mode='.Point::SHIPPING.'" class="btn btn-outline-primary">'.\Asset::icon('box-seam').' '.s("Ajouter une expédition par transporteur").'</a></div>';
					}

				$h .= '</div>';
			$h .= '</div>';


		$h .= '</div>';

		$h .= '<br/>';

		return $h;

	}

	protected function getListAmap(\structure\Structure $eStructure, \Collection $ccPoint): string {

		$urlCreate = '/shop/point:create?structure='.$eStructure['id'].'&type='.Point::PLACE;

		if($ccPoint->offsetExists(Point::PLACE) === FALSE) {

			return \main\DesignUi::getBlockEmpty(
				s("L'AMAP n'a pas encore de point de retrait"),
				s("Ajoutez le lieu où les adhérents retirent leurs produits, avec son créneau."),
				'<a href="'.$urlCreate.'" class="btn btn-primary">'.s("Ajouter un point de retrait").'</a>'
			);

		}

		$h = '<div class="util-block stick-xs">';

			$h .= $this->getPoints('write', $eStructure, new Shop(), $ccPoint[Point::PLACE]);

			$h .= '<a href="'.$urlCreate.'" class="btn btn-outline-primary">'.\Asset::icon('house-fill').' '.s("Ajouter un point de retrait").'</a>';

		$h .= '</div>';

		return $h;

	}

	public function getField(Shop $eShop, \Collection $cc, Point $ePointSelected = new Point()): string {

		$hasHome = $cc->offsetExists(Point::HOME);
		$hasPlace = $cc->offsetExists(Point::PLACE);

		if($hasHome and $hasPlace) {
			return $this->getFieldBoth($eShop, $cc, $ePointSelected);
		} else if($hasHome) {
			return $this->getFieldHome($eShop, $cc[Point::HOME], $ePointSelected);
		} else if($hasPlace) {
			return $this->getFieldPlace($eShop, $cc[Point::PLACE], $ePointSelected);
		} else {
			throw new \Exception('No point');
		}

	}

	public function getFieldBoth(Shop $eShop, \Collection $cc, Point $ePointSelected) {

		$h = \main\DesignUi::getTitle('h2', s("Mode de livraison"));

		$h .= '<div class="util-split util-split-equal">';

			$h .= '<div>';
				$h .= '<h3>'.s("Livraison en point de retrait").'</h3>';
				$h .= '<div class="shop-block point-place-wrapper">';
					$h .= $this->getPoints('update', $eShop['structure'], $eShop, $cc[Point::PLACE], ePointSelected: $ePointSelected);
				$h .= '</div>';
			$h .= '</div>';
			$h .= '<div>';

				$cPointTour = $cc[Point::HOME]->find(fn($e) => $e['mode'] === Point::TOUR);
				$cPointShipping = $cc[Point::HOME]->find(fn($e) => $e['mode'] === Point::SHIPPING);

				if($cPointTour->notEmpty()) {

					$h .= '<h3>'.s("Livraison à domicile").'</h3>';
					$h .= '<div class="shop-block point-home-wrapper">';

						$h .= '<p>'.s("Vous pouvez choisir la livraison à domicile si vous habitez :").'</p>';

						$h .= $this->getPoints('update', $eShop['structure'], $eShop, $cPointTour, ePointSelected: $ePointSelected);

						$h .= '<p>'.s("<b>Attention !</b> Si votre adresse ne correspond pas à l'une de ces zones, votre commande pourra être annulée.").'</p>';

					$h .= '</div>';

				}

				if($cPointShipping->notEmpty()) {

					$h .= '<h3>'.s("Livraison par transporteur").'</h3>';
					$h .= '<div class="shop-block point-home-wrapper">';

						$h .= $this->getPoints('update', $eShop['structure'], $eShop, $cPointShipping, ePointSelected: $ePointSelected);

					$h .= '</div>';

				}

			$h .= '</div>';


		$h .= '</div>';

		$h .= '<br/>';

		return $h;

	}

	public function getFieldHome(Shop $eShop, \Collection $c, Point $ePointSelected) {

		$cPointTour = $c->find(fn($e) => $e['mode'] === Point::TOUR);
		$cPointShipping = $c->find(fn($e) => $e['mode'] === Point::SHIPPING);

		$h = \main\DesignUi::getTitle('h2', s("Mode de livraison"));

			if($cPointTour->notEmpty()) {

				$h .= '<div class="shop-block point-home-wrapper">';
					if($cPointShipping->notEmpty()) {
						$h .= '<h3>'.s("Livraison à domicile").'</h3>';
						$h .= '<p class="mb-1">'.s("Vous êtes éligible à la livraison à domicile si vous habitez dans l'une des zones suivantes :").'</p>';
					} else {
						$h .= '<h3>'.s("Livraison uniquement à domicile").'</h3>';
						$h .= '<p class="mb-1">'.s("Vous êtes éligible à la livraison à domicile si vous habitez dans l'une des zones suivantes :").'</p>';
					}

					$h .= $this->getPoints('update', $eShop['structure'], $eShop, $cPointTour, ePointSelected: $ePointSelected);
					$h .= \main\DesignUi::getCallout('info', s("<b>Attention !</b><br/>Si votre adresse ne correspond pas à l'une de ces zones, votre commande sera annulée."));
				$h .= '</div>';
			}

			if($cPointShipping->notEmpty()) {

				$h .= '<div class="shop-block point-home-wrapper">';
				if($cPointTour->notEmpty()) {
					$h .= '<h3>'.s("Livraison par transporteur").'</h3>';
				}
				$h .= $this->getPoints('update', $eShop['structure'], $eShop, $cPointShipping, ePointSelected: $ePointSelected);
				$h .= '</div>';
			}


		$h .= '<br/>';

		return $h;

	}

	public function getFieldPlace(Shop $eShop, \Collection $c, Point $ePointSelected) {

		if($c->count() === 1) {
			$ePointSelected = $c->first();
		}

		if($c->count() > 1) {
			$h = \main\DesignUi::getTitle('h2', s("Choisissez un point de livraison"));
		} else {
			$h = \main\DesignUi::getTitle('h2', s("Point de livraison"));
		}

		$h .= '<div class="shop-block point-place-wrapper">';
			$h .= $this->getPoints('update', $eShop['structure'], $eShop, $c, ePointSelected: $ePointSelected);
		$h .= '</div>';

		$h .= '<br/>';

		return $h;

	}

	public function getByDate(Shop $eShop, Date $eDate, \Collection $cc): string {

		$h = '';

		if(
			$eShop['shared'] and
			$eShop['ccPoint']->contains(fn($ePoint) => $ePoint['shipping'] > 0, depth: 2)
		) {
			$h .= \main\DesignUi::getCallout('info', s("Les frais de livraison ne se sont pas pris en compte sur les boutiques collectives."));
		}

		$h .= \main\DesignUi::getTitle('h3', s("Modes de livraison"), $eShop['structure']->canManage() ? '<a href="/shop/point:manage?structure='.$eShop['structure']['id'].'" class="btn btn-outline-primary">'.s("Configurer de nouveaux modes de livraison").'</a>' : '');

		$h .= '<div class="util-deck-bleed">';
			$h .= '<table class="tr-even">';
				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th>'.s("Mode de livraison").'</th>';
						$h .= '<th class="text-end">'.s("Pour cette livraison").'</th>';
					$h .= '</tr>';
				$h .= '</thead>';
				$h .= '<tbody>';

					foreach([Point::PLACE => s("Points de retrait"), Point::HOME => s("Livraison à domicile")] as $type => $title) {

						$h .= '<tr class="tr-title">';
							$h .= '<th colspan="2">'.$title.'</th>';
						$h .= '</tr>';

						$cPoint = $eShop['ccPoint'][$type] ?? new \Collection();

						if($cPoint->empty()) {

							$h .= '<tr>';
								$h .= '<td colspan="2" class="color-muted">'.match($type) {
									Point::PLACE => s("Aucun point de retrait sur la boutique"),
									Point::HOME => s("Aucune livraison à domicile sur la boutique"),
								}.'</td>';
							$h .= '</tr>';

							continue;

						}

						$pointsSelected = ($cc[$type] ?? new \Collection())->getIds();

						$selected = fn(Point $ePoint) => in_array($ePoint['id'], $pointsSelected);

						foreach([...$cPoint->find($selected), ...$cPoint->find(fn(Point $ePoint) => $selected($ePoint) === FALSE)] as $ePoint) {

							$h .= '<tr>';
								$h .= '<td>'.$this->getPointForDate($eShop, $ePoint).'</td>';
								$h .= '<td class="text-end">'.new DateUi()->togglePoint($eDate, $ePoint, $selected($ePoint)).'</td>';
							$h .= '</tr>';

						}

					}

				$h .= '</tbody>';
			$h .= '</table>';
		$h .= '</div>';

		return $h;

	}

	protected function getPointForDate(Shop $eShop, Point $e): string {

		$orderMin = $e['orderMin'] ?? $eShop['orderMin'];
		$shipping = $e['shipping'] ?? $eShop['shipping'];
		$shippingUntil = $e['shippingUntil'] ?? $eShop['shippingUntil'];

		$details = [];

		if($e['description'] !== NULL) {
			$details[] = encode($e['description']);
		}

		if($e['type'] === Point::HOME and $e['mode'] === Point::TOUR) {
			$details[] = \util\TextUi::breakable($e['zone']);
		}

		if($e['type'] === Point::PLACE) {
			$details[] = ($e['address'] ? \util\TextUi::multiline($e['address']).', ' : '').encode($e['place']);
		}

		if($orderMin > 0) {
			$details[] = s("Minimum de commande de {value}", \util\TextUi::money($orderMin));
		}

		if($shipping > 0) {
			$details[] = ($shippingUntil > 0) ?
				s("Frais de livraison de {value}, offerts au-delà de {until} de commande", ['value' => \util\TextUi::money($shipping), 'until' => \util\TextUi::money($shippingUntil)]) :
				s("Frais de livraison de {value}", \util\TextUi::money($shipping));
		}

		foreach($this->getPayments($eShop['structure'], $eShop, $e) as [$label, $enabled]) {
			$details[] = $label;
		}

		$icon = match($e['type']) {
			Point::PLACE => 'house-fill',
			Point::HOME => match($e['mode']) {
				Point::SHIPPING => 'box-seam',
				Point::TOUR => 'geo-alt-fill'
			},
		};

		$h = '<div class="point-date">';
			$h .= \Asset::icon($icon, ['class' => 'point-date-icon']);
			$h .= '<div>';
				$h .= '<b>'.encode($e['name']).'</b>';
				foreach($details as $detail) {
					$h .= '<div class="point-date-detail">'.$detail.'</div>';
				}
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	public function getPoints(string $mode, \structure\Structure $eStructure, Shop $eShop, \Collection $c, Point $ePointSelected = new Point(), \Collection $cPointSelected = new \Collection(), array $pointsUsed = []): string {

		if($ePointSelected->notEmpty()) {
			$cPointSelected[] = $ePointSelected;
		}

		$h = '<div class="point-list point-list-'.$mode.'">';

			foreach($c as $e) {
				$h .= $this->getPoint($mode, $eStructure, $eShop, $e, $cPointSelected, $pointsUsed);
			}

		$h .= '</div>';

		return $h;

	}

	public function getPoint(string $mode, \structure\Structure $eStructure, Shop $eShop, Point $e, \Collection $cPointSelected = new \Collection(), array $pointsUsed = []): string {

		$tag = ($mode === 'update') ? 'label' : 'div';

		$selected = $e->empty() ?
			FALSE :
			$cPointSelected->match(fn($ePoint) => $ePoint->is($e));

		if($mode === 'update') {

			$icon = '<div class="point-update">';
				$icon .= '<input type="radio" name="shopPoint" value="'.$e['id'].'" '.($selected ? 'checked' : '').'/>';
				$icon .= '<div class="point-update-content">';
					$icon .= \Asset::icon('check-lg');
				$icon .= '</div>';
			$icon .= '</div>';

		} else {

			$icon = match($e['type']) {
				Point::PLACE => \Asset::icon('house-fill', ['class' => 'point-icon']),
				Point::HOME => match($e['mode']) {
					Point::SHIPPING => \Asset::icon('box-seam', ['class' => 'point-icon']),
					Point::TOUR => \Asset::icon('geo-alt-fill', ['class' => 'point-icon'])
				},
			};

		}

		$orderMin = $e['orderMin'] ?? ($eShop->empty() ? NULL : $eShop['orderMin']);
		$shipping = $e['shipping'] ?? ($eShop->empty() ? NULL : $eShop['shipping']);
		$shippingUntil = $e['shippingUntil'] ?? ($eShop->empty() ? NULL : $eShop['shippingUntil']);

		$h = '<'.$tag.' class="point-element" data-order-min="'.$orderMin.'" data-shipping="'.$shipping.'" data-shipping-until="'.$shippingUntil.'">';

			$h .= '<div class="point-name">';
				$h .= $icon;
				$h .= '<div class="text-break">';
					$h .= '<h4>'.encode($e['name']);
						if($mode === 'write' and $e['isDefault']) {
							$h .= ' <span class="badge badge-primary">'.s("Par défaut").'</span>';
						}
					$h .= '</h4>';
					if($e['description'] !== NULL) {
						$h .= '<span style="margin-top: 0.25rem">'.encode($e['description']).'</span>';
					}
					if($e['type'] === Point::HOME and $e['mode'] === Point::TOUR) {
						$h .= '<div style="margin-top: 0.25rem">'.\util\TextUi::breakable($e['zone']).'</div>';
					}

					if($e['type'] === Point::PLACE) {
						$h .= '<div class="point-address">';
							if($e['address']) {
								$h .= \util\TextUi::multiline($e['address']).'<br/>';
							}
							$h .= encode($e['place']);
						$h .= '</div>';
					}
				$h .= '</div>';

				if($mode === 'write' and $e->canWrite()) {

					$h .= '<div>';
						if(array_key_exists($e['id'], $pointsUsed)) {
							$h .= '<div class="point-name-used">'.\Asset::icon('check', ['class' => 'hide-md-down']).' '.p("Activé récemment<br/>sur {value} boutique", "Activé récemment<br/>sur {value} boutiques", count($pointsUsed[$e['id']])).'</div>';
						}

						$items = '<a href="/shop/point:update?id='.$e['id'].'" class="dropdown-item">'.s("Modifier").'</a>';

						// Une AMAP donne à chaque distribution neuve son point par défaut (décidé le 2026-11-20).
						if($eStructure->isAmap() and $e['isDefault'] === FALSE) {
							$items .= '<a data-ajax="/amap/configuration:doUpdatePointDefault" post-amap="'.$eStructure['id'].'" post-point-default="'.$e['id'].'" class="dropdown-item">'.s("Choisir comme point par défaut").'</a>';
						}

						$items .= '<div class="dropdown-divider"></div>';

						if($e['upcomingDistributions'] > 0) {
							$items .= '<a class="dropdown-item disabled">';
								$items .= '<div class="util-item-label">'.s("Supprimer").'</div>';
								$items .= '<div class="util-item-more">'.p("{value} distribution à venir s'y retire", "{value} distributions à venir s'y retirent", $e['upcomingDistributions']).'</div>';
							$items .= '</a>';
						} else {
							// Le point par défaut se supprime comme un autre, et le premier créé des autres prend sa
							// place (`ConfigurationLib::getPointDefault()`) : la confirmation le nomme.
							$confirm = $e['ePointDefaultNext']->empty()
								? s("Souhaitez-vous réellement supprimer définitivement ce mode de livraison pour les ventes à venir ?")
								: s("Souhaitez-vous réellement supprimer ce point de retrait ? Les distributions que vous ajouterez recevront le point {value}.", encode($e['ePointDefaultNext']['name']));
							$items .= '<a data-ajax="/shop/point:doDelete" post-id="'.$e['id'].'" data-confirm="'.$confirm.'" class="dropdown-item">'.s("Supprimer").'</a>';
						}

						$h .= \main\DesignUi::getGear($items, encode($e['name']));

					$h .= '</div>';

				} else {
					$h .= '<div></div>';
				}

			$h .= '</div>';

			$badges = '';
			$badgeClass = 'badge badge-long badge-sm bg-background-light';

			if($mode === 'update' or $mode === 'write') {

				// Le minimum n'est atteint ou manqué qu'au regard d'un panier, que `basket.js` compare au
				// choix du client : dans la liste des modes de livraison, il n'est qu'un réglage.
				if($orderMin > 0) {
					$badges .= '<span class="point-order-min '.$badgeClass.' '.match($mode) { 'update' => 'color-danger-on-light', 'write' => 'color-text' }.'">'.s("Minimum de commande de {value}", \util\TextUi::money($orderMin)).'</span>';
				}

				if($shipping > 0) {
					if($shippingUntil > 0) {
						$badges .= ' <span class="point-shipping '.$badgeClass.' color-text">';
							$badges .= s("Frais de livraison de <charged>{value}</charged>, <free>offerts au-delà de {until} de commande</free>", ['value' => \util\TextUi::money($shipping), 'until' => \util\TextUi::money($shippingUntil), 'charged' => ($mode === 'write') ? '<span>' : '<span class="point-shipping-charged">', 'free' => ($mode === 'write') ? '<span>' : '<span class="point-shipping-free">']);
							$badges .= '</span>';
					} else {
						$badges .= ' <span class="point-shipping '.$badgeClass.' color-text">';
							$badges .= s("Frais de livraison de {value}", \util\TextUi::money($shipping));
						$badges .= '</span>';
					}
				}

			}

			if($mode === 'write') {
				foreach($this->getPayments($eStructure, $eShop, $e) as [$label, $enabled]) {
					$badges .= ' <span class="'.$badgeClass.' color-text">'.$label.'</span>';
				}
			}

			if($mode === 'write' and $e['slotStart'] !== NULL) {
				$badges .= ' <span class="'.$badgeClass.' color-text">'.s("Retrait de {start} à {end}", ['start' => substr($e['slotStart'], 0, 5), 'end' => substr($e['slotEnd'], 0, 5)]).'</span>';
			}

			if($badges) {
				$h .= '<div class="point-badge">'.$badges.'</div>';
			}

		$h .= '</'.$tag.'>';

		return $h;

	}

	protected function getPayments(\structure\Structure $eStructure, Shop $eShop, Point $e): array {

		$payments = [
			'paymentCard' => [s("Paiement par carte bancaire activé"), s("Paiement par carte bancaire désactivé")],
			'paymentOffline' => [s("Paiement en direct activé"), s("Paiement en direct désactivé")],
			'paymentTransfer' => [s("Paiement par virement activé"), s("Paiement par virement désactivé")],
		];

		if($eStructure->conf(\structure\Feature::class)['hasWallet']) {
			$payments['paymentWallet'] = [s("Paiement avec cagnotte activé"), s("Paiement avec cagnotte désactivé")];
		}

		$list = [];

		foreach($payments as $property => [$labelOn, $labelOff]) {

			if(
				($eShop->empty() or $eShop[$property]) and
				$e[$property] === FALSE
			) {
				$list[] = [$labelOff, FALSE];
			}

			if(
				($eShop->empty() or $eShop[$property] === FALSE) and
				$e[$property] === TRUE
			) {
				$list[] = [$labelOn, TRUE];
			}

		}

		return $list;

	}

	public function create(Point $e): \Panel {

		$e->expects([
			'structure',
			'type'
		]);

		$h = '';

		if($e['type'] === Point::HOME) {

			$h .= '<div class="util-block-info">';
				$h .= match($e['mode']) {
					Point::TOUR => '<h4>'.s("Une tournée est une livraison qui vous effectuez vous-même pour livrer vos clients à domicile").'</h4><p>'.s("Indiquez les zones géographiques que vous autorisez pour la livraison à domicile des commandes. Cela peut être une liste de villes, de départements ou toute autre localité pertinente pour votre activité. Lorsqu'ils commandent, vos clients s'engagent à donner une adresse qui se situe dans les zones que vous avez ainsi définies.").'</p>',
					Point::SHIPPING => '<h4>'.s("Une expédition par transporteur est une livraison que vous effectuez par l'intermédiaire d'un prestataire").'</h4><p>'.s("C'est à vous d'informer vos clients des délais de livraison et de choisir un prestataire adapté à votre situation.").'</p>',
				};
			$h .= '</div>';


		}

		$h .= $this->getCreateForm($e['structure'], $e['type'], $e['mode'], s("Ajouter"));

		return new \Panel(
			id: 'panel-point-create',
			title: match($e['type']) {
				Point::PLACE => s("Ajouter un point de retrait"),
				Point::HOME => match($e['mode']) {
					Point::TOUR => s("Ajouter une tournée de livraison à domicile"),
					Point::SHIPPING => s("Ajouter une expédition par transporteur"),
				},
			},
			body: $h
		);

	}

	/**
	 * Le formulaire qui ajoute un point, que le panneau et la mise en route de l'AMAP montrent, chacun
	 * avec le libellé de son bouton. La mise en route range le bouton parmi les gestes de son étape
	 * (`$buttons`, vide quand il est seul), comme `\website\ManageUi::getCreateForm()` ; sans eux, il
	 * garde sa place sous les champs. Un point neuf n'a pas de créneau.
	 */
	public function getCreateForm(\structure\Structure $eStructure, string $type, ?string $mode, string $submit, ?string $buttons = NULL): string {

		$e = new Point([
			'structure' => $eStructure,
			'type' => $type,
			'mode' => $mode,
			'slotStart' => NULL,
			'slotEnd' => NULL,
		]);

		$form = new \util\FormUi();

		$h = $form->openAjax('/shop/point:doCreate');

			$h .= $form->hidden('structure', $eStructure);
			$h .= $form->hidden('type', $type);
			$h .= $form->hidden('mode', $mode);

			$h .= match($type) {
				Point::PLACE => $form->dynamicGroups($e, ['name', 'description', 'place', 'address']),
				Point::HOME => match($mode) {
					Point::SHIPPING => $form->dynamicGroups($e, ['name', 'description']),
					Point::TOUR => $form->dynamicGroups($e, ['name', 'zone'])
				}
			};

			if($e->acceptSlot()) {
				$h .= $form->dynamicGroup($e, 'slotStart');
			}

			$h .= ($buttons === NULL)
				? $form->group(content: $form->submit($submit))
				: '<div class="flex-buttons mt-1">'.$form->submit($submit).$buttons.'</div>';

		$h .= $form->close();

		return $h;

	}

	public function update(Point $e): \Panel {

		$form = new \util\FormUi();

		$h = '';

		$h .= $form->openAjax('/shop/point:doUpdate');

			$h .= $form->hidden('id', $e['id']);

			$h .= $form->dynamicGroups($e, match($e['type']) {
				Point::PLACE => ['name', 'description', 'place', 'address'],
				Point::HOME => match($e['mode']) {
					Point::SHIPPING => ['name', 'description'],
					Point::TOUR => ['name', 'zone']
				}
			});

			if($e->acceptSlot()) {
				$h .= $form->dynamicGroup($e, 'slotStart');
			}

			if($e->acceptOptions()) {

				$title = match($e['type']) {
					Point::PLACE => s("Personnalisation du point de retrait"),
					Point::HOME => match($e['mode']) {
						Point::TOUR => s("Personnalisation de la tournée"),
						Point::SHIPPING => s("Personnalisation de l'expédition"),
					}
				};

				$fields = $form->dynamicGroups($e, ['paymentOffline', 'paymentTransfer']);

				if($e['structure']->conf(\structure\Feature::class)['hasWallet']) {
					$fields .= $form->dynamicGroups($e, ['paymentWallet']);
				}

				if($e['hasCardPartner']) {
					$fields .= $form->dynamicGroups($e, ['paymentCard']);
				}

				$fields .= $form->dynamicGroups($e, ['orderMin', 'shipping', 'shippingUntil']);

				$h .= $form->rubricFieldset($title, $fields);

			}

			$h .= $form->group(
				content: $form->submit(s("Enregistrer"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-point-update',
			title: match($e['type']) {
				Point::PLACE => s("Modifier un point de retrait"),
				Point::HOME => match($e['mode']) {
					Point::TOUR => s("Modifier une tournée de livraison à domicile"),
					Point::SHIPPING => s("Modifier une expédition par transporteur"),
				},
			},
			body: $h
		);

	}


	public static function p(string $property): \PropertyDescriber {

		$d = Point::model()->describer($property, [
			'zone' => s("Zones de livraison"),
			'slotStart' => s("Créneau"),
			'name' => s("Nom"),
			'description' => fn(Point $e) => match($e['type']) {
				Point::PLACE => s("Informations sur le point de retrait"),
				Point::HOME => s("Informations sur l'expédition"),
			},
			'place' => s("Ville du point de retrait"),
			'address' => s("Adresse du point de retrait"),
			'orderMin' => s("Montant minimal de commande"),
			'shipping' => s("Frais de livraison par commande"),
			'shippingUntil' => s("Montant minimal de commande au delà duquel les frais de livraison sont offerts"),
			'paymentOffline' => s("Activer le choix du paiement en direct"),
			'paymentTransfer' => s("Activer le choix du paiement par virement bancaire"),
			'paymentWallet' => s("Activer le choix du paiement avec la cagnotte"),
			'paymentCard' => s("Activer le choix du paiement en ligne par carte bancaire"),
		]);

		switch($property) {

			case 'type' :
				$d->values = [
					Point::HOME => s("Livraison à domicile"),
					Point::PLACE => s("Livraison en point de retrait")
				];
				break;

			case 'name' :
				$d->label = fn($e) => match($e['type']) {
					Point::HOME => match($e['mode']) {
						Point::SHIPPING => s("Nom du transporteur"),
						Point::TOUR => s("Nom de la tournée"),
					},
					Point::PLACE => s("Nom du point de retrait")
				};
				$d->placeholder = fn($e) => match($e['type']) {
					Point::HOME => match($e['mode']) {
						Point::SHIPPING => s("Exemple : Expédition par voie postale"),
						Point::TOUR => s("Exemple : Tournée du mardi"),
					},
					Point::PLACE => s("Exemple : Maison des Citoyens")
				};
				break;

			case 'description' :
				$d->placeholder = function(Point $e) {

					if($e->acceptSlot()) {
						return s("Exemple : Entrée par la cour");
					}

					return match($e['type']) {
						Point::HOME => s("Exemple : Livraison sous 72 heures"),
						Point::PLACE => s("Exemple : Retrait des commandes de HH:MM à HH:MM"),
					};

				};
				$d->after = function(\util\FormUi $form, Point $e) {

					if($e->acceptSlot()) {
						return \util\FormUi::info(s("Vous pouvez indiquer ici toute information utile spécifique à ce point de retrait, pour être communiquée à vos adhérents."));
					}

					return \util\FormUi::info(match($e['type']) {
						Point::HOME => s("Vous pouvez indiquer ici toute information utile communiquer sur l'expédition à vos clients."),
						Point::PLACE => s("Vous pouvez indiquer ici toute information utile spécifique à ce point de retrait, pour être communiquée à vos clients."),
					});

				};
				break;

			case 'place' :
				$d->placeholder = s("Ex. : Saint-Alban");
				break;

			case 'address' :
				$d->placeholder = s("Ex. : 12 rue sous les Augustins");
				break;

			// Les deux heures dans un seul groupe, nommé pour les deux : un refus sur l'une ou l'autre se
			// pose sur lui. La colonne rend « 18:00:00 », que Firefox affiche avec ses secondes.
			case 'slotStart' :
				$d->wrapper = 'slotStart slotEnd';
				$d->field = fn(\util\FormUi $form, Point $e, string $property, \PropertyDescriber $d) => $form->inputGroup(
					$form->addon(s("de")).
					$form->time($d->name, ($e['slotStart'] === NULL) ? NULL : substr($e['slotStart'], 0, 5), $d->attributes).
					$form->addon(s("à")).
					$form->time(str_replace('slotStart', 'slotEnd', $d->name), ($e['slotEnd'] === NULL) ? NULL : substr($e['slotEnd'], 0, 5), str_replace('slotStart', 'slotEnd', $d->attributes))
				);
				break;

			case 'zone' :
				$d->placeholder = s("Ex. :\n- Ce village\n- Cet autre village\n- Ce départment\n\nNous assurons la livraison en vélo.");
				$d->after = s("Indiquez une zone géographique par ligne. Vous pouvez également ajouter du texte si vous souhaitez apporter des précisions supplémentaires à vos clients.");
				break;

			case 'paymentOffline' :
			case 'paymentTransfer' :
			case 'paymentWallet' :
			case 'paymentCard' :
				$d->field = 'radio';
				$d->values = fn(Point $e) => [
					1 => s("oui"),
					0 => s("non"),
				];
				$d->placeholder = s("la valeur choisie pour la boutique");
				break;

			case 'orderMin' :
				$d->unit = '€ '.\selling\CustomerUi::getTaxes(\selling\Customer::PRIVATE);
				$d->after = \util\FormUi::info(s("Si ce champ est laissé vide, le montant minimal de commande choisi pour la boutique s'applique."));
				break;

			case 'shipping' :
				$d->unit = '€ '.\selling\CustomerUi::getTaxes(\selling\Customer::PRIVATE);
				$d->after = \util\FormUi::info(s("Si ce champ est laissé vide, les frais de livraison choisis pour la boutique s'appliquent."));
				break;

			case 'shippingUntil' :
				$d->unit = '€ '.\selling\CustomerUi::getTaxes(\selling\Customer::PRIVATE);
				$d->after = \util\FormUi::info(s("Les frais de livraison ne sont pas facturés si la commande des clients excède ce montant. Si ce champ est laissé vide, le montant minimal choisi pour la boutique s'applique."));
				break;

		}

		return $d;

	}
}
?>
