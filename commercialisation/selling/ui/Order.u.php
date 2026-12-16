<?php
namespace selling;

class OrderUi {

	public function __construct() {

		\Asset::css('selling', 'order.css');
		\Asset::css('selling', 'sale.css');

	}

	public static function url(Sale $eSale): string {

		$eSale->expects(['id']);

		return '/commande/'.$eSale['id'];

	}

	public function getStructureHeader(\structure\Structure $eStructure, Customer $eCustomer, string $back = ''): string {

		$content = '<h1>'.encode($eStructure['name']).'</h1>';

		$content .= '<dl class="util-presentation util-presentation-1">';

			$content .= '<dt>'.s("Numéro de client").'</dt>';
			$content .= '<dd>'.$eCustomer['id'].'</dd>';

			$content .= '<dt>'.s("Compte client").'</dt>';
			$content .= '<dd>'.encode($eCustomer->getName()).'</dd>';

		$content .= '</dl>';
		$content .= '<br/>';
		$content .= $back;

		return \main\DesignUi::getVignette('div', \structure\StructureUi::getRealLogo($eStructure, '10rem'), '<div>'.$content.'</div>');

	}

	public function getPro(\Collection $cCustomer): string {

		$h = '<div class="order-pro-grid">';

		foreach($cCustomer as $eCustomer) {

			$h .= '<a href="/commandes/professionnels/'.$eCustomer['structure']['id'].'" class="order-pro-item">';

				$h .= '<div class="order-pro-item-vignette">';
					$h .= \structure\StructureUi::getRealLogo($eCustomer['structure'], '6rem');
				$h .= '</div>';
				$h .= '<div class="order-pro-item-content">';
					$h .= '<h5>';
						$h .= encode($eCustomer->getName());
					$h .= '</h5>';
					$h .= '<h4>';
						$h .= encode($eCustomer['structure']['name']);
					$h .= '</h4>';
					$h .= '<div class="order-pro-item-infos">';

						if($eCustomer['nSale'] > 0) {
							$h .= p("{value} commande", "{value} commandes", $eCustomer['nSale']);
						}

					$h .= '</div>';

				$h .= '</div>';

			$h .= '</a>';

		}

		$h .= '</div>';

		return $h;

	}

	public function getSales(\Collection $cSale, string $type, array $sellerTypes): string {

		$h = '<div class="stick-xs util-overflow-xs">';

			$h .= '<table class="tr-even">';

				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th>'.s("Numéro").'</th>';
						if($type === Customer::PRIVATE) {
							$h .= '<th>'.self::getSellerHeader($sellerTypes).'</th>';
						}
						$h .= '<th>'.s("Livraison").'</th>';
						$h .= '<th>'.s("Statut").'</th>';
						$h .= '<th class="text-center hide-xs-down">'.s("Produits").'</th>';
						$h .= '<th class="text-end">'.s("Montant").'</th>';
					$h .= '</tr>';
				$h .= '</thead>';

				$h .= '<tbody>';

					foreach($cSale as $eSale) {

						$h .= '<tr class="';
							if($eSale['preparationStatus'] === Sale::CANCELED) {
								$h .= 'color-muted ';
							}
						$h .= '">';

							$h .= '<td class="td-min-content text-center">';
								$h .= '<a href="/commande/'.$eSale['id'].'" class="btn btn-sm '.($eSale['deliveredAt'] === \Clock::date() ? 'btn-number' : 'btn-outline-number').'">'.($eSale['isAmapMembership'] ? s("Cotisation") : $eSale['document']).'</a>';
							$h .= '</td>';

							if($type === Customer::PRIVATE) {
								$h .= '<td>';
									$h .= '<span class="hide-xs-down">'.\structure\StructureUi::getRealLogo($eSale['structure'], '2rem').'&nbsp;&nbsp;</span>';
									$h .= \structure\StructureUi::websiteLink($eSale['structure']);
								$h .= '</td>';
							}

							$h .= '<td class="sale-item-delivery">';
								$h .= '<div>'.self::getDeliveredAt($eSale).'</div>';
							$h .= '</td>';

							$h .= '<td class="sale-item-status">';
								$h .= self::getStatus($eSale);
							$h .= '</td>';

							$h .= '<td class="text-center hide-xs-down">';
								$h .= $eSale['items'];
							$h .= '</td>';

							$h .= '<td class="sale-item-price text-end">';
								$h .= self::getTotal($eSale);
							$h .= '</td>';

						$h .= '</tr>';

					}

				$h .= '</tbody>';

			$h .= '</table>';

		$h .= '</div>';

		return $h;

	}

	// L'état d'une commande dans la liste, qui est pour une souscription celui de son abonnement (`\pass\PassLib::fillStatusBySales()`)
	private static function getStatus(Sale $eSale): string {

		if($eSale['isAmapMembership']) {
			return self::getMembershipPayment($eSale);
		}

		if($eSale['ePassStatus']->notEmpty()) {
			return \pass\PassUi::getStatus($eSale['ePassStatus']);
		}

		return SaleUi::getPreparationStatusForCustomer($eSale);

	}

	/**
	 * La souscription d'un abonnement est livrée le jour où elle est prise, date que lisent sa facture et sa
	 * comptabilité, alors qu'aucun panier n'est remis ce jour-là : le client n'y lit aucune date de livraison.
	 */
	public static function getDeliveredAt(Sale $eSale): string {

		// Un avoir ne se livre pas : sa date se lirait comme celle d'une livraison
		if($eSale->isPassSubscription() or $eSale->isCreditNote()) {
			return '';
		}

		if($eSale['preparationStatus'] === Sale::DELIVERED) {
			return \util\DateUi::numeric($eSale['deliveredAt']);
		} else if($eSale['deliveredAt'] !== NULL) {
			return \util\DateUi::numeric($eSale['deliveredAt']);
		} else {
			return s("Non planifiée");
		}

	}

	public function getInvoices(\Collection $cInvoice, string $type, array $sellerTypes): string {

		$h = '<div class="stick-xs util-overflow-xs">';

			$h .= '<table class="tr-even">';

				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th>'.s("Numéro").'</th>';
						if($type === Customer::PRIVATE) {
							$h .= '<th>'.self::getSellerHeader($sellerTypes).'</th>';
						}
						$h .= '<th>'.s("Date").'</th>';
						$h .= '<th class="text-end">'.s("Montant").'</th>';
						$h .= '<th></th>';
					$h .= '</tr>';
				$h .= '</thead>';

				$h .= '<tbody>';

					foreach($cInvoice as $eInvoice) {

						$h .= '<tr>';

							$h .= '<td class="td-min-content">';
								$h .= '<span class="badge badge-reference">'.InvoiceUi::getNumber($eInvoice).'</span>';
							$h .= '</td>';

							if($type === Customer::PRIVATE) {
								$h .= '<td>';
									$h .= '<span class="hide-xs-down">'.\structure\StructureUi::getRealLogo($eInvoice['structure'], '2rem').'&nbsp;&nbsp;</span>';
									$h .= \structure\StructureUi::websiteLink($eInvoice['structure']);
								$h .= '</td>';
							}

							$h .= '<td>';
								$h .= \util\DateUi::numeric($eInvoice['date']);
							$h .= '</td>';

							$h .= '<td class="text-end td-min-content">';
								$h .= SaleUi::getTotal($eInvoice);
							$h .= '</td>';

							$h .= '<td class="text-end">';

								if($eInvoice->acceptDownload()) {
									$h .= '<a href="'.InvoiceUi::customerDownloadUrl($eInvoice).'" data-ajax-download data-waiter class="btn btn-outline-primary">'.\Asset::icon('download').' '.s("Télécharger").'</a> ';
								}
							$h .= '</td>';

						$h .= '</tr>';

					}

				$h .= '</tbody>';

			$h .= '</table>';

		$h .= '</div>';

		return $h;

	}

	public function getForPro(Customer $eCustomer, \Collection $cSale, \Collection $cInvoice): string {

		$h = '<div class="tabs tabs-h" id="order-pro" onrender="'.encode('Lime.Tab.restore(this, "order")').'">';

			$h .= '<div class="tabs-item">';
				$h .= \main\DesignUi::getTabItem('order', s("Ventes"), TRUE);
				$h .= \main\DesignUi::getTabItem('invoice', s("Factures"));
				$h .= \main\DesignUi::getTabItem('info', s("Coordonnées"));
			$h .= '</div>';

			$h .= '<div class="tab-panel selected" data-tab="order">';
				$h .= $this->getSales($cSale, Customer::PRO, []);
			$h .= '</div>';

			$h .= '<div class="tab-panel" data-tab="invoice">';
				$h .= $this->getInvoices($cInvoice, Customer::PRO, []);
			$h .= '</div>';

			$h .= '<div class="tab-panel" data-tab="info">';
				$h .= $this->getInfosForPro($eCustomer);
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	protected function getInfosForPro(Customer $eCustomer): string {

		$h = \main\DesignUi::getCallout('info', s("Les coordonnées de votre compte client ont été saisies par la ferme {structure}, contactez la ferme si vous souhaitez les mettre à jour.", ['structure' => encode($eCustomer['structure']['name'])]));

		$h .= '<h3>'.s("Facturation").'</h3>';

		$h .= '<div class="util-block stick-xs">';
			$h .= '<dl class="util-presentation util-presentation-1">';

				$h .= '<dt>'.s("Nom").'</dt>';
				$h .= '<dd>'.encode($eCustomer->getLegalName()).'</dd>';

				$h .= '<dt>'.s("Adresse").'</dt>';
				$h .= '<dd>'.($eCustomer->getInvoiceAddress('html') ?? '/').'</dd>';

				$h .= '<dt>'.s("E-mail").'</dt>';
				$h .= '<dd>'.encode($eCustomer['email'] ?? '/').'</dd>';

			$h .= '</dl>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * L'en-tête d'une commande. Celle qui souscrit un abonnement dit l'état de l'abonnement `$ePass`, que la page lit
	 * pour son client, et non celui de la vente, livrée à la souscription. La livraison d'un abonnement
	 * `$ePassDelivery` et l'avoir d'un abonnement `$ePassCredited` mènent à la souscription. Un avoir dit son montant
	 * sans signe, que son titre nomme déjà, et n'a pas d'état, puisqu'il ne se livre pas, sauf annulé. Le remboursement,
	 * qui peut rester à faire, se lit dans son règlement. `$own` dit que c'est le client qui lit, et non un membre de la
	 * structure (`Sale::canAccess()`), à qui l'abonnement ne parle pas comme au client.
	 */
	public function displaySale(Sale $eSale, bool $own, \pass\Pass $ePass = new \pass\Pass(), \pass\Delivery $ePassDelivery = new \pass\Delivery(), \pass\Pass $ePassCredited = new \pass\Pass()): string {

		$creditNote = $eSale->isCreditNote();

		$h = '';

		if($eSale['shop']->notEmpty()) {
			$h .= '<h3 class="mb-1">'.\shop\ShopUi::link($eSale['shop']).'</h3>';
		}

		$order = s("{order} du {date}", ['order' => OrderUi::getName($eSale), 'date' => \util\DateUi::numeric($eSale['createdAt'], \util\DateUi::DATE)]);

		// La souscription d'un abonnement porte le nom de son offre, que le client cherche, et garde son numéro dessous
		if($ePass->notEmpty()) {
			$h .= '<h2 class="mb-0">'.encode(OrderUi::getName($eSale, $ePass)).'</h2>';
			$h .= '<p class="util-annotation">'.$order.'</p>';
		} else {
			$h .= '<h2>'.$order.'</h2>';
		}

		$h .= '<div class="util-block stick-xs">';
			$h .= '<dl class="util-presentation util-presentation-2">';

				$h .= '<dt>'.($creditNote ? s("Montant de l'avoir") : s("Montant")).'</dt>';
				$h .= '<dd>';
					$h .= self::getTotal($eSale, absolute: $creditNote);
				$h .= '</dd>';

				if($eSale['isAmapMembership']) {

					$h .= '<dt>'.s("Règlement").'</dt>';
					$h .= '<dd>';

						if($eSale['cPayment']->notEmpty()) {
							$h .= \payment\PaymentTransactionUi::getPaymentMethodName($eSale).' ';
						}

						$h .= self::getMembershipPayment($eSale);

					$h .= '</dd>';

				} else {

					if($ePass->notEmpty()) {
						$h .= '<dt>'.s("État de l'abonnement").'</dt>';
						$h .= '<dd>'.\pass\PassUi::getStatus($ePass).\pass\PassUi::getCustomerCanceled($ePass, $own).'</dd>';
					} else if(
						$creditNote === FALSE or
						$eSale['preparationStatus'] === Sale::CANCELED
					) {
						$h .= '<dt>'.s("État de la commande").'</dt>';
						$h .= '<dd>'.SaleUi::getPreparationStatusForCustomer($eSale).'</dd>';
					}

					if($ePassDelivery->notEmpty()) {
						$h .= \pass\DeliveryUi::getCustomerPresentation($ePassDelivery);
					} else if($ePassCredited->notEmpty()) {
						$h .= \pass\PassUi::getCustomerOfferLine($ePassCredited);
					}

					// L'état que la page a pu décider à la place de celui de la vente (`SaleLib::fillPaymentStatusShown()`)
					$paymentStatusShown = $eSale['paymentStatusShown'] ?? NULL;

					$eMethodAwaited = $eSale['eMethodAwaited'];

					// L'avoir d'un abonnement déduit de ce que doit la souscription n'a ni règlement ni remboursement : la ligne dit
					// où il est passé, et pour une part déjà rendue, ce que la structure a rendu
					if($paymentStatusShown === Sale::DEDUCTED) {
						$h .= '<dt>'.s("Règlement").'</dt>';
						$h .= '<dd>'.($own ? s("Déduit de votre abonnement") : s("Déduit de l'abonnement du client")).'</dd>';
					} else if(($eSale['refundedShown'] ?? NULL) !== NULL) {
						$h .= '<dt>'.s("Règlement").'</dt>';
						$values = ['structure' => encode($eSale['structure']['name']), 'value' => \util\TextUi::money($eSale['refundedShown'])];
						$h .= '<dd>'.($own ?
							s("{structure} vous a remboursé {value} et a déduit le reste de votre abonnement.", $values) :
							s("{structure} a remboursé {value} au client et a déduit le reste de son abonnement.", $values)
						).'</dd>';
					} else if(
						$ePass->notEmpty() and
						$ePass['offer']->isWallet() and
						$ePass['status'] === \pass\Pass::ACTIVE
					) {
						// La souscription d'un abonnement en cours réglé par la cagnotte dit ce que la cagnotte règle, puis ses
						// règlements notés. Terminé ou résilié, la cagnotte ne règle plus rien : il garde ses seuls règlements
						$h .= \pass\PassUi::getCustomerWallet($ePass, $eSale['cPayment']->notEmpty() ?
							\payment\PaymentTransactionUi::getPaymentMethodName($eSale).' '.\payment\PaymentTransactionUi::getPaymentStatusBadge($eSale, paymentStatus: $paymentStatusShown) :
							'',
							$own
						);
					} else if($eSale['cPayment']->notEmpty() or $paymentStatusShown !== NULL) {
						$h .= '<dt>'.s("Mode de règlement").'</dt>';
						$h .= '<dd>';

							$h .= \payment\PaymentTransactionUi::getPaymentMethodName($eSale);
							$h .= ' '.\payment\PaymentTransactionUi::getPaymentStatusBadge($eSale, paymentStatus: $paymentStatusShown);

							// La souscription d'un abonnement que ses avoirs soldent dit ce que la structure lit sur sa facture :
							// ce que le client a réglé, et ce que les avoirs déduisent
							if($paymentStatusShown === Sale::SETTLED) {
								$h .= '<div class="util-annotation">'.\payment\PaymentTransactionUi::getSettledDetail($eSale['settledShown']).'</div>';
							}

						$h .= '</dd>';
					} else if($eMethodAwaited->notEmpty()) {
						// Sans règlement, seule la zone de règlement sait nommer le moyen attendu, sous la forme d'un règlement noté non payé
						$h .= '<dt>'.s("Mode de règlement").'</dt>';
						$h .= '<dd>'.\payment\PaymentTransactionUi::getPaymentBox($eSale, optimize: TRUE, manual: FALSE, methodAwaited: $eMethodAwaited).'</dd>';
					}

				}

				if($eSale->isPaymentOnline()) {
					$h .= '<dt>'.s("État du paiement").'</dt>';
					$h .= '<dd>'.\selling\SaleUi::getPaymentStatusForCustomer($eSale).'</dd>';
				}

				if(
					$eSale['shopDate']->notEmpty() and
					$eSale['shopDate']['deliveryDate'] !== NULL
				) {
					$h .= '<dt>'.s("Livraison").'</dt>';
					$h .= '<dd>';
						$h .= $eSale['preparationStatus'] === Sale::DELIVERED ?
							\util\DateUi::numeric($eSale['shopDate']['deliveryDate'], \util\DateUi::DATE) :
							 s("Planifiée le {value}", \util\DateUi::numeric($eSale['shopDate']['deliveryDate'], \util\DateUi::DATE));
					$h .= '</dd>';
				}

				if($eSale['eDistribution']->notEmpty()) {
					$h .= '<dt>'.s("Distribution").'</dt>';
					$h .= '<dd>'.\amap\DistributionUi::getDayTitle($eSale['shopDate']['deliveryDate']).'</dd>';
				}

			$h .= '</dl>';
		$h .= '</div>';

		if(
			$eSale['hasVat'] and
			$eSale['items'] > 0 and
			$eSale['type'] === Sale::PRO
		) {

			$h .= '<ul class="util-summarize">';
				$h .= '<li>';
					$h .= '<h5>'.s("Montant HT").'</h5>';
					$h .= \util\TextUi::money($eSale['priceExcludingVat']);
				$h .= '</li>';
				$h .= '<li>';
					$h .= '<h5>'.s("TVA").'</h5>';
					$h .= \util\TextUi::money($eSale['vat']);
				$h .= '</li>';
				$h .= '<li>';
					$h .= '<h5>'.s("Montant TTC").'</h5>';
					$h .= \util\TextUi::money($eSale['priceIncludingVat']);
				$h .= '</li>';
			$h .= '</ul>';

		}

		if(
			$eSale['shop']->notEmpty() and
			$eSale['shopPoint']->notEmpty() and
			// Une souscription, livrée le jour où elle naît, garde son point pour les livraisons de l'abonnement en cours
			($eSale->isLocked() === FALSE or ($ePass->notEmpty() and $ePass['status'] === \pass\Pass::ACTIVE))
		) {
			$h .= $this->getPointBySale($eSale);
			$h .= '<br/>';
		}

		return $h;

	}

	/**
	 * La boutique passe ici sa propre classe de bloc : ses thèmes redéfinissent
	 * shop-block et jamais les composants partagés de l'application, qu'ils
	 * n'ont pas à suivre (cf. l'en-tête de shop.css).
	 */
	public function getPointBySale(Sale $eSale, string $class = 'util-card') {

		$h = '';

		switch($eSale['shopPoint']['type']) {

			case \shop\Point::HOME :
				$h .= '<p>'.s("Vous avez choisi la livraison à domicile à l'adresse suivante :").'</p>';
				$h .= '<div class="'.$class.'" style="max-width: 30rem">';
					$h .= '<dl class="util-presentation util-presentation-1">';
						$h .= '<dt>'.s("Nom").'</dt>';
						$h .= '<dd>'.encode($eSale['customer']->getName()).'</dd>';
						$h .= '<dt>'.s("Adresse").'</dt>';
						$h .= '<dd style="line-height: 1.2">'.$eSale->getDeliveryAddress('html', $eSale['structure']).'</dd>';
						if($eSale['customer']['phone'] !== NULL) {
							$h .= '<dt>'.s("Téléphone").'</dt>';
							$h .= '<dd>'.encode($eSale['customer']['phone']).'</dd>';
						}
					$h .= '</dl>';
				$h .= '</div>';
				break;

			case \shop\Point::PLACE :
				$h .= '<p>'.s("Votre commande sera à retirer au point de retrait suivant :").'</p>';
				$h .= '<div class="'.$class.'" style="max-width: 30rem">';
					$h .= new \shop\PointUi()->getPoint('read', $eSale['structure'], $eSale['shop'], $eSale['shopPoint']);
				$h .= '</div>';
				break;

		}

		return $h;

	}

	public function getItemsBySale(Sale $eSale, \Collection $cItem, bool $withApproximate = FALSE, \Collection $cSubscription = new \Collection()) {

		\Asset::css('selling', 'item.css');

		$withPackaging = $cItem->reduce(fn($eItem, $n) => $n + (int)($eItem['packaging'] !== NULL), 0);
		$columns = 0;

		// Le montant d'une livraison d'abonnement est compris dans la souscription (`getTotal()`) : aucun prix ne le
		// contredit, et les deux colonnes restent, vides, parce que la composition d'un produit s'aligne sur leur nombre
		$withPrice = ($eSale->isPass() === FALSE);

		$h = '<table class="table-unstyled stick-xs tr-bordered">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th></th>';

					$columns++;
					$h .= '<th>'.ItemUi::p('name')->label.'</th>';

					$columns++;
					$h .= '<th></th>';

					if($withPackaging) {
						$columns++;
						$h .= '<th class="text-end">'.s("Colisage").'</th>';
					}

					$columns += 3;
					$h .= '<th class="text-end">'.s("Quantité").'</th>';
					$h .= '<th class="text-end">';
						if($withPrice) {
							$h .= ItemUi::p('unitPrice')->label;
						}
					$h .= '</th>';
					$h .= '<th class="text-end">';
						if($withPrice) {
							$h .= ItemUi::p('price')->label;
						}
					$h .= '</th>';

					if($eSale['hasVat'] and $eSale['type'] === Customer::PRO) {
						$columns++;
						$h .= '<th class="item-item-vat text-center">'.s("TVA").'</th>';
					}
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= $this->getItemsBody($eSale, $cItem, $columns, $withPackaging, $withApproximate, $withPrice, $cSubscription);

			if($withPrice) {

				$h .= '<tbody>';

					if(
						($eSale['discountPercent'] > 0 or
						$eSale['discountValue'] > 0 or
						$eSale->hasCreditNoteDiscount()) and
						$eSale['price'] !== NULL
					) {

						$h .= $this->getItemTotal($eSale, $withPackaging, s("Total avant remise"), \util\TextUi::money($eSale['priceInitial']));

						if($eSale->hasCreditNoteDiscount()) {
							$h .= $this->getItemTotal($eSale, $withPackaging, s("Remise"), \util\TextUi::money(-1 * $eSale->getDiscountPercentValue()));
						} else if($eSale['discountPercent'] > 0) {
							$discountAmount = -1 * $eSale->getDiscountPercentValue();
							$h .= $this->getItemTotal($eSale, $withPackaging, s("Remise <i>- {value} %</i>", $eSale['discountPercent']), \util\TextUi::money($discountAmount));
						}

						if($eSale['discountValue'] > 0) {
							$h .= $this->getItemTotal($eSale, $withPackaging, s("Remise"), \util\TextUi::money(-1 * $eSale['discountValue']));
						}
					}

					$h .= $this->getItemTotal($eSale, $withPackaging, s("Total"), \util\TextUi::money($eSale['price'] ?? 0.0));

				$h .= '</tbody>';

			}

		$h .= '</table>';

		return $h;

	}

	protected function getItemTotal(Sale $eSale, bool $withPackaging, string $label, string $value): string {

		$h = '<tr class="order-summary-total">';

		$h .= '<td></td>';
			$h .= '<td>';
				$h .= '<b>'.$label.'</b>';
			$h .= '</td>';

			if($withPackaging) {
				$h .= '<td></td>';
			}

			$h .= '<td colspan="3"></td>';

			$h .= '<td class="item-item-price text-end">';
				$h .= $value;
			$h .= '</td>';

			if($eSale['hasVat'] and $eSale['type'] === Customer::PRO) {
				$h .= '<td class="item-item-vat text-center"></td>';
			}

		$h .= '</tr>';

		return $h;

	}

	protected function getItemsBody(Sale $eSale, \Collection $cItem, int $columns, bool $withPackaging, bool $withApproximate, bool $withPrice, \Collection $cSubscription): string {

		$h = '';

		foreach($cItem as $position => $eItem) {

			$description = [];

			if($eItem['organic'] !== Item::NO) {
				$description[] = \product\ProductUi::getOrganicLogo($eItem['organic'], '1.5rem');
			}

			$h .= '<tbody>';

				$h .= '<tr>';

					$h .= '<td class="item-item-vignette">';
						if($eItem['product']->notEmpty()) {
							$h .= \product\ProductUi::getVignette($eItem['product'], '2rem', public: TRUE);
						}
					$h .= '</td>';

					$h .= '<td>';
						$h .= encode($eItem['name']);
						// La marque de la vente, sous le nom : à côté, elle élargirait la désignation au téléphone
						if($eItem['customized'] and $eItem['composition']->notEmpty()) {
							$h .= '<div><span class="badge badge-outline">'.s("Personnalisé").'</span></div>';
						}
						if(
							$eItem['subscription']->notEmpty() and
							$cSubscription->offsetExists($eItem['subscription']['id'])
						) {
							$eSubscription = $cSubscription[$eItem['subscription']['id']];
							$url = \amap\SubscriptionUi::urlSubscription($eSubscription['contract']['producer']['amap'], $eSubscription);
							// Sous 576 px, la désignation partage sa rangée avec les montants : la marque, qui ne se coupe
							// pas, élargirait la colonne au-delà de l'écran, le contrat y passe donc en lien qui se coupe.
							$h .= '<span class="hide-xs-down"> '.ItemUi::getSubscription($eSubscription, $url).'</span>';
							$h .= '<div class="hide-sm-up util-annotation"><a href="'.$url.'">'.encode($eSubscription['contract']['name']).'</a></div>';
						}
					$h .= '</td>';
					$h .= '<td>'.implode('  ', $description).'</td>';

					if($withPackaging) {

						$h .= '<td class="text-end">';
							if($eItem['packaging']) {
								$h .= ItemUi::getQuantity($eItem['packaging'], $eItem['unit']);
							}
						$h .= '</td>';

					}

					$h .= '<td class="item-item-number text-end">';

						if(
							$eItem['product']->empty() or
							$eItem['product']['profile'] !== \product\Product::SHIPPING
						) {
							if($eItem['packaging']) {
								$h .= ItemUi::getQuantity($eItem['number'] * $eItem['packaging'], $eItem['unit']);
							} else {
								$h .= ItemUi::getQuantity($eItem['number'], $eItem['unit']);
							}
						}
					$h .= '</td>';

					$h .= '<td class="item-item-unit-price text-end">';

						if(
							$withPrice and
							(
								$eItem['product']->empty() or
								$eItem['product']['profile'] !== \product\Product::SHIPPING
							)
						) {

							if($eItem['unit']) {
								$unit = '<span class="util-annotation">'.\product\UnitUi::getBy($eItem['unit'], short: TRUE).'</span>';
							} else {
								$unit = '';
							}
							if($eSale['hasVat'] and $eSale['type'] === Customer::PRO) {
								$unit = $eSale->getTaxes().' '.$unit;
							}
							if($eItem['unitPriceInitial'] !== NULL) {
								$h .= new \product\PriceUi()->priceWithoutDiscount($eItem['unitPriceInitial'], unit: $unit);
							}
							$h .= \util\TextUi::money($eItem['unitPrice']);
							$h .= ' '.$unit;

						}

					$h .= '</td>';

					$h .= '<td class="item-item-price text-end">';
						if($withPrice) {
							if(
								$withApproximate and
								$eItem['unit']->notEmpty() and
								$eItem['unit']['approximate']
							) {
								$h .= s("environ").' ';
							}
							$h .= \util\TextUi::money($eItem['price']);
							if($eSale['hasVat'] and $eSale['type'] === Customer::PRO) {
								$h .= ' '.$eSale->getTaxes();
							}
						}
					$h .= '</td>';

					if($eSale['hasVat'] and $eSale['type'] === Customer::PRO) {

						$h .= '<td class="item-item-vat text-center">';
							$h .= s('{value} %', $eItem['vatRate']);
						$h .= '</td>';

					}

				$h .= '</tr>';

				$h .= new ItemUi()->getComposition($eSale, $eItem, $columns, 2 + (int)$withPackaging);

			$h .= '</tbody>';

		}

		return $h;

	}

	/**
	 * Le règlement d'une cotisation, qui n'a ni préparation ni livraison à suivre, sauf quand elle est
	 * annulée avec son adhésion. Une vente sans règlement enregistré n'a pas d'état de paiement, et pour
	 * l'adhérent elle reste à payer, comme le bureau la compte (`amap\MembershipLib::whereDue()`).
	 */
	private static function getMembershipPayment(Sale $eSale): string {

		if($eSale['preparationStatus'] === Sale::CANCELED) {
			return SaleUi::getPreparationStatusForCustomer($eSale);
		}

		if($eSale['paymentStatus'] === NULL) {
			return \payment\PaymentTransactionUi::getPaymentStatusBadge(new Sale(['paymentStatus' => Sale::NOT_PAID, 'paidAt' => NULL]));
		}

		return \payment\PaymentTransactionUi::getPaymentStatusBadge($eSale);

	}

	/**
	 * Un particulier qui adhère à une AMAP lit sa cotisation parmi ses commandes et ses factures, vendue
	 * par l'AMAP et non par un producteur : la colonne nomme qui vend selon les types des structures
	 * des lignes, que la page relève. Un professionnel n'achète qu'à des producteurs et n'a pas cette
	 * colonne.
	 */
	public static function getSellerHeader(array $sellerTypes): string {

		if(in_array(\structure\Structure::AMAP, $sellerTypes, TRUE) === FALSE) {
			return s("Ferme");
		}

		return (count($sellerTypes) > 1) ?
			s("Producteur ou AMAP") :
			s("AMAP");

	}

	/**
	 * La vente d'une livraison d'abonnement est réglée par la souscription : son montant seul ferait lire au client une
	 * somme de plus à régler, et additionné à la souscription dans son historique, un abonnement payé deux fois.
	 */
	public static function getTotal(Sale $eSale, bool $absolute = FALSE): string {

		return $eSale->isPass() ?
			s("Compris dans l'abonnement") :
			SaleUi::getTotal($eSale, displayIncludingTaxes: FALSE, absolute: $absolute);

	}

	/**
	 * Le nom d'une commande pour son client, en texte : la page l'encode. `$ePass`, l'abonnement que la commande
	 * souscrit, lui donne le nom de son offre.
	 */
	public static function getName(Sale $eSale, \pass\Pass $ePass = new \pass\Pass()): string {

		$eSale->expects(['id', 'isAmapMembership', 'priceExcludingVat']);

		if($eSale['isAmapMembership']) {
			return s("Cotisation");
		}

		if($ePass->notEmpty()) {
			return s("Abonnement {value}", $ePass['offer']['name']);
		}

		return $eSale->isCreditNote() ?
			s("Avoir #{value}", $eSale['document']) :
			s("Commande #{value}", $eSale['document']);

	}

}
?>
