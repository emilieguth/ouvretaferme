<?php
namespace selling;

class PdfUi {

	public function __construct() {

		\Asset::css('selling', 'pdf.css');

	}

	public static function url(Pdf $e): string {

		$e->expects(['type', 'sale']);

		return '/pdf/'.$e['id'];

	}

	public function getLabels(\structure\Structure $eStructure, \Collection $cSale): string {

		$eConfiguration = $eStructure->conf(Configuration::class);

		$items = [];

		foreach($cSale as $eSale) {

			if($eSale['ccItem']->empty()) {
				continue;
			}

			$ccItem = $eSale['ccItem'];

			foreach($ccItem[''] as $eItem) {

				if(
					$eItem['product']->empty() or
					$eItem['product']['profile'] !== \product\Product::PLANT
				) {
					continue;
				}

				if($eItem['packaging'] !== NULL) {
					$labels = $eItem['number'];
				} else {
					$labels = 1;
				}

				for($position = 0; $position < ceil($labels); $position++) {

					if($eItem['packaging'] !== NULL) {
						// Gérer les colis en nombre entier
						$quantity = round($eItem['packaging'] * min(1, $eItem['number'] - $position), 2);
					} else {
						$quantity = $eItem['number'];
					}

					$items[] = $this->getLabel($eStructure, $eSale['customer'], $eItem['product'], $eItem['name'], $eItem['additional'], $quantity, $eItem['unit']);


				}

			}

		}

		$itemsPerPage = 12;

		if(count($items) === 0) {
			$modulo = 0;
			$complete = TRUE;
		} else {

			$modulo = count($items) % $itemsPerPage;
			$complete = ($modulo > 0);

		}

		if($complete) {

			for($i = $modulo; $i < $itemsPerPage; $i++) {
				$items[] = $this->getLabel($eStructure, new Customer(), $eStructure);
			}

		}

		if($eConfiguration['pdfNaturalOrder']) {

			$pages = count($items) / $itemsPerPage;

			$itemsOrdered = [];

			foreach($items as $key => $item) {
				$newKey = ($key % $pages) * $itemsPerPage + (int)($key / $pages);
				$itemsOrdered[$newKey] = $item;
			}

			ksort($itemsOrdered);

		} else {
			$itemsOrdered = $items;
		}

		$itemsChunk = array_chunk($itemsOrdered, $itemsPerPage);

		if($itemsChunk === []) {
			$itemsChunk[] = [];
		}

		$h = \main\PdfUi::getPage('0.75cm');

		$h .= '<div class="pdf-label-page">';

			foreach($itemsChunk as $itemsByN) {

				$h .= '<div class="pdf-label-wrapper">';

					$h .= implode('', $itemsByN);

				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	public function getLabel(\structure\Structure $eStructure, Customer $eCustomer, \structure\Structure|\product\Product|Item $e, ?string $name = NULL, ?string $additional = NULL, ?float $quantity = NULL, \product\Unit $unit = new \product\Unit()): string {

		$logo = new \media\StructureLogoUi()->getUrlByElement($eStructure, 'm');
		$colorCustomer = ($eCustomer->notEmpty() and $eCustomer['color']);

		$color = $colorCustomer ? 'color: '.$eCustomer['color'] : '';
		$borderColor = $colorCustomer ? 'border-right-color: '.$eCustomer['color'] : '';

		$h = '<div class="pdf-label-item '.($colorCustomer ? 'pdf-label-color' : '').'" style="'.$borderColor.'">';

			if($eCustomer->notEmpty()) {
				$h .= '<div class="pdf-label-customer" style="'.$color.'"><span>'.encode($eCustomer['name']).'</span></div>';
			}

			$h .= '<div class="pdf-label-vendor">';
				$h .= '<div class="pdf-label-structure">'.s("Producteur").'</div>';
				if($logo !== NULL) {
					$h .= '<div class="pdf-label-logo" style="background-image: url('.$logo.')"></div>';
				}
				$h .= '<div class="pdf-label-address">';
					$h .= encode($eStructure['legalName']).'<br/>';
					$h .= $eStructure->getLegalAddress('html');
				$h .= '</div>';
			$h .= '</div>';

			$h .= '<div class="pdf-label-content">';
				$h .= '<div>';

					$signs = [];
					$certified = FALSE;

					switch($e['organic']) {

						case \structure\Structure::YES :
							$certified = TRUE;
							$signs[] = '<div>'.\Asset::image('structure', 'organic.png', ['style' => 'height: 0.75cm']).'</div>';
							break;

						case \structure\Structure::CONVERSION :
							$certified = TRUE;
							$signs[] = '<div style="font-size: 0.7rem">'.s("En conversion<br/>vers l'agriculture<br/>biologique").'</div>';
							break;

						default :
							break;

					}

					if($signs) {

						$h .= '<div class="pdf-label-quality">';
							$h .= implode('', $signs);
							$h .= '<div>';
								if($certified and $eStructure->conf()['organicCertifier']) {
									$h .= '<div>'.$eStructure->conf()['organicCertifier'].'</div>';
								}
								$h .= '<div>'.s("Agriculture France").'</div>';
							$h .= '</div>';
						$h .= '</div>';

					} else {
						$h .= '<h4>'.s("Agriculture").'</h4>';
						$h .= '<div class="pdf-label-value">'.s("France").'</div>';
					}

				$h .= '</div>';
				$h .= '<div>';
					$h .= '<h4>'.s("Produit").'</h4>';
					$h .= '<div class="pdf-label-value">';
					if($name or $additional) {
						if($name) {
							$h .= '<div>'.encode($name).'</div>';
						}
						if($additional) {
							$h .= '<div style="font-weight: normal">'.encode($additional).'</div>';
						}
					} else {
						$h .= ' ';
					}
					$h .= '</div>';
				$h .= '</div>';
				$h .= '<div>';
					$h .= '<h4>'.s("Nombre ou masse nette").'</h4>';
					$h .= '<div class="pdf-label-value">';
					if($quantity !== NULL and $unit !== NULL) {
						$h .= \product\UnitUi::getValue($quantity, $unit);
					} else {
						$h .= ' ';
					}
					$h .= '</div>';
				$h .= '</div>';
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Statique : le ticket que l'appareil imprime sans réseau le pose depuis l'écran de la caisse, où le constructeur
	 * chargerait la feuille des documents (MarketUi::getTicketTemplate()).
	 *
	 * `$cutOff` ne sert qu'aux tickets qui s'impriment sans le générateur de PDF, celui de l'appareil et celui que le
	 * navigateur imprime en ligne, sur une instance coupée : le générateur pose lui-même « SANS VALEUR LÉGALE » sur
	 * chaque page de tous les autres documents.
	 */
	public static function getWatermark(\structure\Structure $eStructure = new \structure\Structure(), bool $cutOff = FALSE): string {

		if($cutOff) {
			return '<div class="pdf-document-watermark pdf-document-watermark-worthless">'.s("SANS VALEUR LÉGALE").'</div>';
		}

		if($eStructure->notEmpty() and $eStructure->isInstalled() === FALSE) {
			return '<div class="pdf-document-watermark pdf-document-watermark-worthless">'.s("Document sans valeur").'</div>';
		}

		return '';

	}

	public function getOrderForm(Sale $eSale, ?string $number, \structure\Structure $eStructure, \Collection $cItem): string {

		$h = \main\PdfUi::getPage();

		$h .= $this->getWatermark($eStructure);

		$h .= '<div class="pdf-document-wrapper">';

			$dateDocument = '<div class="pdf-document-detail-label">'.s("Date d'émission").'</div>';
			$dateDocument .= '<div>'.\util\DateUi::numeric(\Clock::date()).'</div>';

			if($eSale['orderFormValidUntil'] !== NULL) {
				$dateDocument .= '<div class="pdf-document-detail-label">'.s("Date d'échéance").'</div>';
				$dateDocument .= '<div>'.\util\DateUi::numeric($eSale['orderFormValidUntil']).'</div>';
			}

			$h .= $this->getDocumentTop(Pdf::ORDER_FORM, $eSale, $eStructure, $number, $dateDocument, $eSale['orderFormHeader']);

			$h .= '<div class="pdf-document-body">';

				$h .= $this->getItems($eSale, new Invoice(), Pdf::ORDER_FORM, $cItem);

				$h .= $this->getDocumentBottom(Pdf::ORDER_FORM, $eSale, $eStructure, $eSale['orderFormPaymentCondition'], $eSale['orderFormFooter']);

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	public function getDeliveryNote(Sale $eSale, ?string $number, \structure\Structure $eStructure, \Collection $cItem): string {

		$h = \main\PdfUi::getPage();

		$h .= $this->getWatermark($eStructure);

		$h .= '<div class="pdf-document-wrapper">';

			$dateDocument = '<div class="pdf-document-detail-label">'.s("Date de livraison").'</div>';
			$dateDocument .= '<div>'.\util\DateUi::numeric($eSale['deliveryNoteDate']).'</div>';

			$h .= $this->getDocumentTop(Pdf::DELIVERY_NOTE, $eSale, $eStructure, $number, $dateDocument, $eSale['deliveryNoteHeader']);

			$h .= '<div class="pdf-document-body">';

				$h .= $this->getItems($eSale, new Invoice(), Pdf::DELIVERY_NOTE, $cItem);

				$h .= $this->getDocumentBottom(Pdf::DELIVERY_NOTE, $eSale, $eStructure, NULL, $eSale['deliveryNoteFooter']);

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	public function getInvoice(Invoice $eInvoice, \structure\Structure $eStructure): string {

		switch($eInvoice['profile']) {

			case Invoice::FINAL :

				if(count($eInvoice['sales']) > 1) {

					return $this->getInvoiceFromSales($eInvoice, $eStructure, $eInvoice['cSale']);

				} else {

					$eSale = $eInvoice['cSale']->first();
					return $this->getInvoiceFromSale($eInvoice, $eSale, $eStructure, $eSale['cItem']);

				}

			case Invoice::DEPOSIT :

				return $this->getInvoiceFromDeposit($eInvoice, $eInvoice['depositSale'], $eStructure);

		}

	}

	public function getInvoiceFromDeposit(Invoice $eInvoice, Sale $eSale, \structure\Structure $eStructure): string {

		$h = \main\PdfUi::getPage();

		$h .= $this->getWatermark($eStructure);

		$h .= '<div class="pdf-document-wrapper">';

			$dateDocument = '<div class="pdf-document-detail-label">'.s("Date de facturation").'</div>';
			$dateDocument .= '<div>'.\util\DateUi::numeric($eInvoice['date']).'</div>';

			if($eInvoice['dueDate'] !== NULL) {
				$dateDocument .= '<div class="pdf-document-detail-label">'.s("Date d'échéance").'</div>';
				$dateDocument .= '<div>'.\util\DateUi::numeric($eInvoice['dueDate']).'</div>';
			}


			$h .= $this->getDocumentTop(Pdf::INVOICE, $eInvoice, $eStructure, $eInvoice['number'], $dateDocument, $eInvoice['header']);

			$h .= $this->getCallback($eInvoice, $eSale['ccPdf']->notEmpty() ? $this->getReferences($eSale) : '');

			$h .= '<div class="pdf-document-body">';

				if(($eInvoice['passContent'] ?? NULL) !== NULL) {
					$h .= $this->getPassItems($eInvoice, new Sale());
				} else {
					$h .= $this->getDepositItems($eInvoice);
				}

				$h .= $this->getDocumentBottom(Pdf::INVOICE, $eInvoice, $eStructure, NULL, $eInvoice['footer']);

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	protected function getDepositItems(Invoice $eInvoice): string {

		$h = '<table class="table-unstyled pdf-document-items">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<td class="pdf-document-item-header" colspan="6">'.s("Désignation").'</td>';
				$h .= '</tr>';
			$h .= '</thead>';
			$h .= '<tbody>';
				$h .= '<tr>';
					$h .= '<td colspan="6">';
						if($eInvoice['creditNoteOf']->notEmpty()) {
							$h .= '<div>'.$this->getDepositCorrected($eInvoice).'</div>';
						}
						foreach($eInvoice['cPayment'] as $ePayment) {
							$h .= '<div>';
								// Le règlement négatif d'un avoir d'acompte ne dit pas si de l'argent a été rendu, d'où « Réglé »
								// et non « Remboursé »
								if($ePayment['amountIncludingVat'] < 0.0) {
									$h .= s("Réglé {method} de {amount} le {date}", ['method' => encode($ePayment['methodName']), 'amount' => \util\TextUi::money($ePayment['amountIncludingVat']), 'date' => \util\DateUi::numeric($ePayment['paidAt'])]);
								} else {
									$h .= s("Reçu {method} de {amount} le {date}", ['method' => encode($ePayment['methodName']), 'amount' => \util\TextUi::money($ePayment['amountIncludingVat']), 'date' => \util\DateUi::numeric($ePayment['paidAt'])]);
								}
							$h .= '</div>';
						}
					$h .= '</td>';
				$h .= '</tr>';

				$h .= $this->getInvoiceTotal($eInvoice, new Sale(), 3, 2, TRUE);

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	/**
	 * Les produits d'un abonnement à la place des articles de sa vente, sur sa facture d'acompte et son avoir, sa facture
	 * finale et l'avoir de ses livraisons annulées (`\pass\InvoiceUi`), puis les totaux de la pièce, qui ne changent pas.
	 */
	protected function getPassItems(Invoice $eInvoice, Sale $eSale): string {

		$content = $eInvoice['passContent'];
		$isDeposit = ($eInvoice['profile'] === Invoice::DEPOSIT);

		$h = '<table class="table-unstyled pdf-document-items">';

			$h .= \pass\InvoiceUi::getContentHeader($eInvoice['hasVat']);
			$h .= '<tbody>';

				if(isset($content['cDeliveryCanceled'])) {
					$h .= \pass\InvoiceUi::getContentCanceled($content, $eInvoice['hasVat'] ? 6 : 5);
				} else {
					$h .= \pass\InvoiceUi::getContentOffer($content, $eInvoice['profile'], $eInvoice['hasVat'] ? 6 : 5, $isDeposit and $eInvoice['creditNoteOf']->notEmpty());
				}

				$h .= \pass\InvoiceUi::getContentProducts($content, $isDeposit, $eInvoice['hasVat']);

				if($isDeposit) {
					$h .= \pass\InvoiceUi::getContentDeposit($eInvoice, $content);
				}

				$h .= $this->getInvoiceTotal($eInvoice, $eSale, 3, 2, $eInvoice['hasVat']);

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	public function getInvoiceFromSale(Invoice $eInvoice, Sale $eSale, \structure\Structure $eStructure, \Collection $cItem): string {

		$h = \main\PdfUi::getPage();

		$h .= $this->getWatermark($eStructure);

		$h .= '<div class="pdf-document-wrapper">';

			$dateDocument = '<div class="pdf-document-detail-label">'.s("Date de facturation").'</div>';
			$dateDocument .= '<div>'.\util\DateUi::numeric($eInvoice['date']).'</div>';

			if($eInvoice['dueDate'] !== NULL) {
				$dateDocument .= '<div class="pdf-document-detail-label">'.s("Date d'échéance").'</div>';
				$dateDocument .= '<div>'.\util\DateUi::numeric($eInvoice['dueDate']).'</div>';
			}


			$h .= $this->getDocumentTop(Pdf::INVOICE, $eInvoice, $eStructure, $eInvoice['number'], $dateDocument, $eInvoice['header']);

			$h .= $this->getCallback($eInvoice, $eSale['ccPdf']->notEmpty() ? $this->getReferences($eSale) : '');

			$h .= '<div class="pdf-document-body">';

				if(($eInvoice['passContent'] ?? NULL) !== NULL) {
					$h .= $this->getPassItems($eInvoice, $eSale);
				} else {
					$h .= $this->getItems($eSale, $eInvoice, Pdf::INVOICE, $cItem);
				}

				$h .= $this->getDocumentBottom(Pdf::INVOICE, $eInvoice, $eStructure, $eInvoice['paymentCondition'], $eInvoice['footer']);

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	public function getInvoiceFromSales(Invoice $eInvoice, \structure\Structure $eStructure, \Collection $cSale): string {

		$h = \main\PdfUi::getPage();

		$h .= $this->getWatermark($eStructure);

		$h .= '<div class="pdf-document-wrapper">';

			$dateDocument = '<div class="pdf-document-detail-label">'.s("Date de facturation").'</div>';
			$dateDocument .= '<div>'.\util\DateUi::numeric($eInvoice['date']).'</div>';

			if($eInvoice['dueDate'] !== NULL) {
				$dateDocument .= '<div class="pdf-document-detail-label">'.s("Date d'échéance").'</div>';
				$dateDocument .= '<div>'.\util\DateUi::numeric($eInvoice['dueDate']).'</div>';
			}

			$h .= $this->getDocumentTop(Pdf::INVOICE, $eInvoice, $eStructure, $eInvoice['number'], $dateDocument, $eInvoice['header']);

			$h .= $this->getCallback($eInvoice, '');

			$h .= '<div class="pdf-document-body">';

				$h .= '<table class="table-unstyled pdf-document-items">';

					$h .= '<thead>';
						$h .= '<tr>';
							$h .= '<td class="pdf-document-item-header" colspan="3">'.s("Désignation").'</td>';
							$h .= '<td class="pdf-document-item-header"></td>';
							if($eInvoice['hasVat']) {
								$h .= '<td class="pdf-document-item-header pdf-document-price">';
									$h .= s("Montant {value}", $eInvoice->getTaxes());
								$h .= '</td>';
								$h .= '<td class="pdf-document-item-header pdf-document-vat">';
									$h .= s("TVA");
								$h .= '</td>';
							} else {
								$h .= '<td class="pdf-document-item-header pdf-document-price">';
									$h .= s("Montant HT");
								$h .= '</td>';
							}
						$h .= '</tr>';
					$h .= '</thead>';
					$h .= '<tbody>';

						foreach($cSale as $eSale) {

							$references = $this->getReferences($eSale);

							$h .= '<tr class="pdf-document-item pdf-document-item-main">';
								$h .= '<td colspan="'.($eInvoice['hasVat'] ? 6 : 5).'">';
									$h .= '<div class="pdf-document-product-header">';
										$h .= $references;
									$h .= '</div>';
								$h .= '</td>';
							$h .= '</tr>';

							foreach($eSale['vatByRate'] as $key => ['vat' => $vat, 'vatRate' => $vatRate, 'amount' => $amount]) {

								$vatRate = (float)$vatRate;

								foreach($eSale['cItem'] as $eItem) {

									if($eItem['vatRate'] !== $vatRate) {
										continue;
									}

									$h .= $this->getDetailTableItem($eSale, $eItem);

								}

							}

							if($eSale['discountPercent'] > 0 or $eSale['discountValue'] > 0 or $eSale->hasCreditNoteDiscount()) {


								$h .= '<tr class="pdf-document-item pdf-document-item-subtotal">';
									$h .= '<td class="pdf-document-product" colspan="4">';
										$h .= s("Total de la livraison avant remise");
									$h .= '</td>';
									$h .= '<td class="pdf-document-price">';
										$h .= \util\TextUi::money($eSale['priceInitial']);
									$h .= '</td>';
									if($eInvoice['hasVat']) {
										$h .= '<td></td>';
									}
								$h .= '</tr>';

								if($eSale->hasCreditNoteDiscount()) {

									$h .= '<tr class="pdf-document-item pdf-document-item-subtotal">';
										$h .= '<td class="pdf-document-product" colspan="4">';
											$h .= s("Remise");
										$h .= '</td>';
										$h .= '<td class="pdf-document-price">';
											$h .= \util\TextUi::money(-1 * $eSale->getDiscountPercentValue());
										$h .= '</td>';
										if($eInvoice['hasVat']) {
											$h .= '<td></td>';
										}
									$h .= '</tr>';

								} else if($eSale['discountPercent'] > 0) {

									$discountAmount = -1 * $eSale->getDiscountPercentValue();
									$h .= '<tr class="pdf-document-item pdf-document-item-subtotal">';
										$h .= '<td class="pdf-document-product" colspan="4">';
											$h .= s("Remise <i>- {value} %</i>", $eSale['discountPercent']);
										$h .= '</td>';
										$h .= '<td class="pdf-document-price">';
											$h .= \util\TextUi::money($discountAmount);
										$h .= '</td>';
										if($eInvoice['hasVat']) {
											$h .= '<td></td>';
										}
									$h .= '</tr>';
								}

								if($eSale['discountValue'] > 0) {

									$h .= '<tr class="pdf-document-item pdf-document-item-subtotal">';
										$h .= '<td class="pdf-document-product" colspan="4">';
											$h .= s("Remise");
										$h .= '</td>';
										$h .= '<td class="pdf-document-price">';
											$h .= \util\TextUi::money(-1 * $eSale['discountValue']);
										$h .= '</td>';
										if($eInvoice['hasVat']) {
											$h .= '<td></td>';
										}
									$h .= '</tr>';

								}

							}

							$h .= '<tr class="pdf-document-item pdf-document-item-subtotal">';
								$h .= '<td class="pdf-document-product" colspan="4">';
									$h .= s("Total de la livraison");
								$h .= '</td>';
								$h .= '<td class="pdf-document-price">';
									$h .= \util\TextUi::money($eSale['price']);
								$h .= '</td>';
								if($eInvoice['hasVat']) {
									$h .= '<td></td>';
								}
							$h .= '</tr>';

						}


						$h .= $this->getInvoiceTotal($eInvoice, new Sale(), $eInvoice['hasVat'] ? 4 : 3, $eInvoice['hasVat'] ? 3 : 2, FALSE);

					$h .= '</tbody>';

				$h .= '</table>';

				$h .= $this->getDocumentBottom(Pdf::INVOICE, $eInvoice, $eStructure, $eInvoice['paymentCondition'], $eInvoice['footer']);

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	public function getItems(Sale $eSale, Invoice $eInvoice, string $type, \Collection $cItem): string {

		$withPackaging = $cItem->reduce(fn($eItem, $n) => $n + (int)($eItem['packaging'] !== NULL), 0);

		$h = '<table class="table-unstyled pdf-document-items '.($withPackaging ? 'pdf-document-items-with-packaging' : '').'">';

			$h .= '<thead>';
				$h .= $this->getItemTitle($eSale, $type, $withPackaging);
			$h .= '</thead>';
			$h .= '<tbody>';

				$position = 0;

				foreach($cItem as $eItem) {

					$position++;

					$h .= $this->getItemRow($eSale, $type, $withPackaging, $eItem, $position === $cItem->count());

				}

				$h .= match($type) {
					Pdf::DELIVERY_NOTE => $this->getDeliveryNoteTotal($eSale, $withPackaging ? 4 : 3, 2, $type === Pdf::INVOICE),
					Pdf::ORDER_FORM => $this->getOrderFormTotal($eSale, $withPackaging ? 4 : 3, 2, $type === Pdf::INVOICE),
					Pdf::INVOICE => $this->getInvoiceTotal($eInvoice, $eSale, $withPackaging ? 4 : 3, 2, $type === Pdf::INVOICE)
				};

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	protected function getDeliveryDate(Sale $eSale): string {
		if($eSale['nature'] === Sale::SERVICE) {
			return '';
		} else {
			return s("Livraison du {value}", \util\DateUi::numeric($eSale['deliveryNoteDate'] ?? $eSale['deliveredAt']));
		}
	}

	/**
	 * Le bloc entre l'en-tête et les lignes : une phrase par facture que l'avoir corrige, puis les références de la vente.
	 * La facture d'exemple de la configuration n'est pas passée par `SaleLib::fillForInvoice()`, qui charge ces factures.
	 * L'avoir de l'acompte d'un abonnement y cite la facture d'acompte, au-dessus de la commande ; hors abonnement, la
	 * phrase reste dans le tableau (`getDepositItems()`).
	 */
	protected function getCallback(Invoice $eInvoice, string $references): string {

		$content = '';

		if(
			$eInvoice['profile'] === Invoice::DEPOSIT and
			$eInvoice['creditNoteOf']->notEmpty() and
			($eInvoice['passContent'] ?? NULL) !== NULL
		) {
			$content .= '<div>'.$this->getDepositCorrected($eInvoice).'</div>';
		}

		foreach($eInvoice['cInvoiceCorrected'] ?? new \Collection() as $eInvoiceCorrected) {
			$content .= '<div>';
				$content .= s("Avoir de la facture {number} du {date}", ['number' => encode($eInvoiceCorrected['number']), 'date' => \util\DateUi::numeric($eInvoiceCorrected['date'])]);
			$content .= '</div>';
		}

		$content .= $references;

		if($content === '') {
			return '';
		}

		return '<div class="pdf-document-callback">'.$content.'</div>';

	}

	// La facture d'acompte que l'avoir corrige, désignée par son numéro et sa date
	protected function getDepositCorrected(Invoice $eInvoice): string {
		return s("Avoir de la facture d'acompte {number} du {date}", ['number' => encode($eInvoice['creditNoteOf']['number']), 'date' => \util\DateUi::numeric($eInvoice['creditNoteOf']['date'])]);
	}

	protected function getReferences(Sale $eSale): string {

		$references = [];

		// La souscription d'un abonnement est Livré du jour où elle est créée, sans aucun panier remis ce jour-là
		if(
			$eSale['preparationStatus'] === Sale::DELIVERED and
			$eSale->isPassSubscription() === FALSE
		) {
			$references[] = $this->getDeliveryDate($eSale);
		}

		if(
			$eSale['ccPdf']->offsetExists(Pdf::ORDER_FORM) and
			$eSale['ccPdf'][Pdf::ORDER_FORM]->first()['crc32'] === $eSale['crc32']
		) {
			$references[] = s("Devis {value}", '<u>'.$eSale['ccPdf'][Pdf::ORDER_FORM]->first()['name'].'</u>');
		}

		if(
			$eSale['ccPdf']->offsetExists(Pdf::DELIVERY_NOTE) and
			$eSale['ccPdf'][Pdf::DELIVERY_NOTE]->first()['crc32'] === $eSale['crc32']
		) {
			$references[] = s("Bon de livraison {value}", '<u>'.$eSale['ccPdf'][Pdf::DELIVERY_NOTE]->first()['name'].'</u>');
		}

		if($references === []) {
			$references[] = s("Commande {value}", '<u>'.$eSale['document'].'</u>');
		}

		if($references) {
			return implode('  /  ', $references);
		} else {
			return '';
		}

	}

	protected function getDetailTableItem(Sale $eSale, Item $eItem): string {

		$h = '<tr class="pdf-document-item pdf-document-item-detail">';
			$h .= '<td>';
				$h .= \Asset::icon('chevron-right').' ';
				$h .= encode($eItem['name']);
				if($eItem['product']->notEmpty()) {
					if($eItem['product']['frozen']) {
						$h .= ' '.\product\ProductUi::getFrozenIcon();
					}
					if($eItem['additional']) {
						$h .= '<small> / '.encode($eItem['additional']).'</small>';
					}
				}
			$h .= '</td>';
			$h .= '<td class="td-min-content">';
				$h .= \product\ProductUi::getOrganicLogo($eItem['organic'], '0.375cm');
			$h .= '</td>';
			$h .= '<td class="pdf-document-number">';
				if($eItem['number'] !== NULL) {
					$h .= \product\UnitUi::getValue($eItem['number'] * ($eItem['packaging'] ?? 1), $eItem['unit'], TRUE);
				}
			$h .= '</td>';
			$h .= '<td class="pdf-document-unit-price">';
				$unit = \product\UnitUi::getBy($eItem['unit'], short: TRUE);
				if($eItem['unitPrice'] !== NULL) {
					if($eItem['unitPriceInitial'] !== NULL) {
						$h .= new \product\PriceUi()->priceWithoutDiscount($eItem['unitPriceInitial'], $unit);
					}
					$h .= \util\TextUi::money($eItem['unitPrice']);
				}
				$h .= $unit;
			$h .= '</td>';

			$h .= '<td class="pdf-document-price">';
				$h .= \util\TextUi::money($eItem['price']);
			$h .= '</td>';

			if($eSale['hasVat']) {
				$h .= '<td class="pdf-document-vat">';
					$h .= s('{value} %', $eItem['vatRate']);
				$h .= '</td>';
			}
		$h .= '</tr>';

		return $h;

	}

	protected function getDeliveryNoteTotal(Sale $eSale, int $colspan1, int $colspan2, bool $lastColumn): string {

		$h = '<tr class="pdf-document-item-total">';
			$h .= '<td class="pdf-document-item-quality" colspan="'.$colspan1.'">';
				$h .= $this->getQuality($eSale);
			$h .= '</td>';
			$h .= '<td colspan="'.$colspan2.'">';

				$h .= '<div class="pdf-document-total">';

					$h .= $this->getDiscountTotal($eSale);

					if($eSale['hasVat']) {
						$h .= $this->getVatTotal($eSale);
					} else {
						$h .= $this->getNoVatTotal($eSale);
					}

				$h .= '</div>';

			$h .= '</td>';
			if($lastColumn) {
				$h .= '<td></td>';
			}
		$h .= '</tr>';

		return $h;
		
	}

	protected function getOrderFormTotal(Sale $eSale, int $colspan1, int $colspan2, bool $lastColumn): string {

		$h = '<tr class="pdf-document-item-total">';
			$h .= '<td class="pdf-document-item-quality" colspan="'.$colspan1.'">';
				$h .= $this->getVatDistribution($eSale);
				$h .= $this->getQuality($eSale);
			$h .= '</td>';
			$h .= '<td colspan="'.$colspan2.'">';

				$h .= '<div class="pdf-document-total">';

					$h .= $this->getDiscountTotal($eSale);

					if($eSale['hasVat']) {
						$h .= $this->getVatCycleTotal($eSale);
					} else {
						$h .= $this->getNoVatTotal($eSale);
					}

				$h .= '</div>';

			$h .= '</td>';
			if($lastColumn) {
				$h .= '<td></td>';
			}
		$h .= '</tr>';

		return $h;

	}

	/**
	 * Ce que la cagnotte du client a réglé de la facture, sous le nom que le produit donne au moyen (décidé le
	 * 2026-12-16) : la facture électronique n'en dit rien, la cagnotte n'ayant pas de code de moyen de paiement
	 * (`\invoicing\UblBuilderLib::getPaymentMeansCode()`). La finale d'un abonnement dit déjà ses règlements
	 * (`\pass\InvoiceUi::getPaymentsReceived()`).
	 */
	protected function getWalletPaymentsReceived(Invoice $eInvoice): string {

		$eInvoice->expects(['cPayment']);

		if($eInvoice->isPassFinal()) {
			return '';
		}

		$cPayment = $eInvoice['cPayment']->find(fn(\payment\Payment $ePayment) => (
			$ePayment['method']['fqn'] === \payment\MethodLib::WALLET and
			$ePayment['status'] === \payment\Payment::PAID and
			$ePayment['amountIncludingVat'] > 0.0
		));

		if($cPayment->empty()) {
			return '';
		}

		$h = '<div class="pdf-document-deposits">';

			foreach($cPayment as $ePayment) {
				$h .= '<div class="pdf-document-deposit">';
					$h .= s("Reçu {method} de {amount} le {date}", ['method' => encode($ePayment['methodName']), 'amount' => \util\TextUi::money($ePayment['amountIncludingVat']), 'date' => \util\DateUi::numeric($ePayment['paidAt'])]);
				$h .= '</div>';
			}

		$h .= '</div>';

		return $h;

	}

	protected function getInvoiceTotal(Invoice $eInvoice, Sale $eSale, int $colspan1, int $colspan2, bool $lastColumn): string {

		$h = '<tr class="pdf-document-item-total">';
			$h .= '<td class="pdf-document-item-quality" colspan="'.$colspan1.'">';

				if($eInvoice['nature'] !== NULL) {

					$h .= '<div class="pdf-document-nature">';
						$h .= match($eInvoice['nature']) {
							Invoice::GOOD => s("Cette facture est constituée de livraison de biens."),
							Invoice::SERVICE => s("Cette facture est constituée de prestations de services."),
							Invoice::MIXED => s("Cette facture est constituée de livraison de biens et de prestations de services.")
						};
					$h .= '</div>';

				}

				$h .= $this->getVatDistribution($eInvoice);

				if($eInvoice['deposits']) {

					$h .= '<div class="pdf-document-deposits">';
						$h .= '<div>'.p("Acompte versé", "Acomptes versés", count($eInvoice['deposits'])).'</div>';

						foreach($eInvoice['cInvoiceDeposit'] as $eInvoiceDeposit) {

							$ePayment = $eInvoiceDeposit['cPayment']->first();

							$h .= '<div class="pdf-document-deposit">';
								$h .= '<b>'.$eInvoiceDeposit['number'].'</b> ';
								$h .= s("{method} de {amount} payé le {date}", ['method' => encode($ePayment['methodName']), 'amount' => \util\TextUi::money($ePayment['amountIncludingVat']), 'date' => \util\DateUi::numeric($ePayment['paidAt'])]);
							$h .= '</div>';

						}

					$h .= '</div>';

				}

				$h .= \pass\InvoiceUi::getPaymentsReceived($eInvoice);
				$h .= $this->getWalletPaymentsReceived($eInvoice);

				$h .= $this->getQuality($eInvoice);

			$h .= '</td>';
			$h .= '<td colspan="'.$colspan2.'">';

				$h .= '<div class="pdf-document-total">';

					if($eSale->notEmpty()) {
						$h .= $this->getDiscountTotal($eSale);
					}

					if($eInvoice['hasVat']) {
						$h .= $this->getVatCycleTotal($eInvoice);
					} else {
						$h .= $this->getNoVatTotal($eInvoice);
					}

					// Le déjà réglé et le net à payer que le Factur-X déclare (BT-113, BT-115), acomptes et règlements reçus compris :
					// le document et son XML ne disent pas deux montants dus (`SaleLib::fillForInvoice()`)
					[$prepaidAmount, $payableAmount] = $eInvoice['paymentAmounts'];

					if($prepaidAmount !== NULL and $prepaidAmount !== 0.0) {

						$h .= '<div class="pdf-document-total-label">';
							$h .= s("Déjà réglé");
						$h .= '</div>';
						$h .= '<div class="pdf-document-total-value">';
							$h .= \util\TextUi::money(-1 * $prepaidAmount);
						$h .= '</div>';

						$h .= '<div class="pdf-document-total-label">';
							$h .= s("Net à payer");
						$h .= '</div>';
						$h .= '<div class="pdf-document-total-value">';
							$h .= \util\TextUi::money($payableAmount);
						$h .= '</div>';

					}

				$h .= '</div>';

			$h .= '</td>';
			if($lastColumn) {
				$h .= '<td></td>';
			}
		$h .= '</tr>';

		return $h;

	}

	protected function getQuality(Sale|Invoice $e): string {

		$eStructure = $e['structure'];

		$h = '';

		if($e['conversion']) {

			$h .= '<div class="pdf-document-quality">';
				$h .= '<div>'.s("Produits en conversion vers l’agriculture biologique certifiés par {value}", '<span style="white-space: nowrap">'.$eStructure->conf()['organicCertifier'].'</span>').'</div>';
			$h .= '</div>';

		}

		if($e['organic']) {

			$h .= '<div class="pdf-document-quality">';
				$h .= '<div>'.s("Produits issus de l’agriculture biologique certifiés par {value}", '<span style="white-space: nowrap">'.$eStructure->conf()['organicCertifier'].'</span>').'</div>';
				$h .= \Asset::image('structure', 'organic.png', ['style' => 'width: 1.5cm; margin-top: 0.1cm']);
			$h .= '</div>';

		}

		return $h;

	}

	protected function getVatDistribution(Sale|Invoice $e): string {

		if(($e['passContent'] ?? NULL) !== NULL) {
			return \pass\InvoiceUi::getVatDistribution($e);
		}

		if(
			$e['hasVat'] and
			$e['vatByRate']
		) {

			$h = '<div class="pdf-document-vat-rates">';
				$h .= '<div>'.s("Taux TVA").'</div>';
				$h .= '<div>'.s("Total {taxes}", ['taxes' => $e->getTaxes()]).'</div>';
				$h .= '<div>'.s("TVA").'</div>';
				foreach($e['vatByRate'] as ['vat' => $vat, 'vatRate' => $vatRate, 'amount' => $amount]) {
					$h .= '<div>'.\util\TextUi::pc($vatRate, 2).'</div>';
					$h .= '<div>'.\util\TextUi::money($amount).'</div>';
					$h .= '<div>'.\util\TextUi::money($vat).'</div>';
				}
			$h .= '</div>';

			return $h;

		} else {
			return '';
		}


	}

	protected function getVatCycleTotal(Sale|Invoice $e): string {

		$h = '<div class="pdf-document-total-label">';
			$h .= s("Total HT");
		$h .= '</div>';
		$h .= '<div class="pdf-document-total-value">';
			$h .= \util\TextUi::money($e['priceExcludingVat']);
		$h .= '</div>';
		$h .= '<div class="pdf-document-total-label">';
			$h .= s("Total TVA");
		$h .= '</div>';
		$h .= '<div class="pdf-document-total-value">';
			$h .= \util\TextUi::money($e['vat']);
		$h .= '</div>';
		$h .= '<div class="pdf-document-total-label">';
			$h .= s("Total TTC");
		$h .= '</div>';
		$h .= '<div class="pdf-document-total-value">';
			$h .= \util\TextUi::money($e['priceIncludingVat']);
		$h .= '</div>';

		return $h;

	}

	protected function getVatTotal(Sale|Invoice $e): string {

		$taxes = $e->getTaxes();

		$h = '<div class="pdf-document-total-label">';
			$h .= s("Total {value}", $taxes);
		$h .= '</div>';
		$h .= '<div class="pdf-document-total-value">';
			$h .= \util\TextUi::money($e['price']);
		$h .= '</div>';

		return $h;

	}

	protected function getNoVatTotal(Sale|Invoice $e): string {

		$h = '<div class="pdf-document-total-label">';
			$h .= s("Total HT");
		$h .= '</div>';
		$h .= '<div class="pdf-document-total-value">';
			$h .= \util\TextUi::money($e['priceIncludingVat']);
		$h .= '</div>';

		return $h;

	}

	protected function getDiscountTotal(Sale $eSale): string {

		if($eSale['discountPercent'] === 0 and $eSale['discountValue'] === 0.0 and $eSale->hasCreditNoteDiscount() === FALSE) {
			return '';
		}

		$taxes = $eSale->getTaxes();

		$h = '<div class="pdf-document-total-label">';
			$h .= s("Total {taxes}<br/>avant remise", ['taxes' => $taxes]);
		$h .= '</div>';
		$h .= '<div class="pdf-document-total-value">';
			$h .= \util\TextUi::money($eSale['priceInitial']);
		$h .= '</div>';

		if($eSale->hasCreditNoteDiscount()) {
			$h .= '<div class="pdf-document-total-label">';
				$h .= s("Remise");
			$h .= '</div>';
			$h .= '<div class="pdf-document-total-value">';
				$h .= \util\TextUi::money(-1 * $eSale->getDiscountPercentValue());
			$h .= '</div>';
		} else if($eSale['discountPercent'] > 0) {
			$h .= '<div class="pdf-document-total-label">';
				$h .= s("Remise").' <i>- '.\util\TextUi::pc($eSale['discountPercent']).'</i>';
			$h .= '</div>';
			$discountAmount = -1 * $eSale->getDiscountPercentValue();
			$h .= '<div class="pdf-document-total-value">';
				$h .= \util\TextUi::money($discountAmount);
			$h .= '</div>';
		}

		if($eSale['discountValue'] > 0) {
			$h .= '<div class="pdf-document-total-label">';
				$h .= s("Remise");
			$h .= '</div>';
			$discountAmount = -1 * $eSale['discountValue'];
			$h .= '<div class="pdf-document-total-value">';
				$h .= \util\TextUi::money($discountAmount);
			$h .= '</div>';
		}

		return $h;

	}

	/**
	 * Le vendeur en bandeau sur toute la largeur, puis le titre et ses dates face au client. Le
	 * récapitulatif du marché garde l'en-tête en colonnes de `getVendor()`.
	 */
	protected function getDocumentTop(string $type, Sale|Invoice $e, \structure\Structure $eStructure, ?string $number, string $dateDocument, ?string $top): string {

		$eCustomer = $e['customer'];
		$hasAddresses = ($type === Pdf::INVOICE and $eCustomer->hasDistinctDeliveryAddress());
		$electronicAddress = ($type === Pdf::INVOICE) ? $e->getDocumentCustomerElectronicAddress() : NULL;

		$h = '<div class="pdf-document-header pdf-document-header-band">';

			$h .= $this->getVendorBand($eStructure, $e);

			$h .= '<div class="pdf-document-top">';

				$h .= '<div class="pdf-document-structure">';

					$h .= '<h2 class="pdf-document-title">'.self::getName($type, $e).'</h2>';
					$h .= '<div class="pdf-document-details">';
						if($number !== NULL) {
							$h .= '<div class="pdf-document-detail-label">'.s("Numéro").'</div>';
							$h .= '<div><b>'.$number.'</b></div>';
						}
						$h .= $dateDocument;
					$h .= '</div>';

				$h .= '</div>';

				$h .= '<div class="pdf-document-customer pdf-document-customer-compact">';

					$h .= '<div class="pdf-document-customer-name">';
						$h .= encode($eCustomer->getLegalName());
					$h .= '</div>';

					if($hasAddresses) {

						$h .= '<div class="pdf-document-customer-addresses">';
							$h .= '<div class="pdf-document-customer-address">';
								$h .= '<div class="pdf-document-customer-label">'.s("Adresse de facturation").'</div>';
								$h .= $eCustomer->getInvoiceAddress('html');
							$h .= '</div>';
							$h .= '<div class="pdf-document-customer-address">';
								$h .= '<div class="pdf-document-customer-label">'.s("Adresse de livraison").'</div>';
								$h .= $eCustomer->getDeliveryAddress('html');
							$h .= '</div>';
						$h .= '</div>';

					} else {

						$address = match($type) {
							Pdf::DELIVERY_NOTE => $eCustomer->getDeliveryAddress(),
							Pdf::ORDER_FORM, Pdf::INVOICE => $eCustomer->getBestInvoiceAddress()
						};

						if($address !== NULL) {
							$h .= '<div class="pdf-document-customer-address">';
								$h .= encode(str_replace("\n", ', ', $address));
							$h .= '</div>';
						}

					}

					$email = $eCustomer['email'] ?? $eCustomer['user']['email'] ?? NULL;

					if($email) {
						$h .= '<div class="pdf-document-customer-email">';
							$h .= encode($email);
						$h .= '</div>';
					}

					if($eCustomer['siret'] !== NULL) {
						$h .= '<div class="pdf-document-customer-registration">';
							$h .= s("SIRET <u>{value}</u>", encode($eCustomer['siret']));
						$h .= '</div>';
					}
					if($eCustomer['vatNumber'] !== NULL) {
						$h .= '<div class="pdf-document-customer-registration">';
							$h .= s("TVA intracommunautaire <u>{value}</u>", encode($eCustomer['vatNumber']));
						$h .= '</div>';
					}
					if($electronicAddress !== NULL) {
						$h .= '<div class="pdf-document-customer-registration">';
							$h .= s("Adresse de facturation électronique <u>{value}</u>", encode($electronicAddress));
						$h .= '</div>';
					}

				$h .= '</div>';
			$h .= '</div>';

		$h .= '</div>';

		if($top !== NULL) {
			$h .= '<div class="pdf-document-custom-top">'. new \editor\EditorUi()->value($top).'</div>';
		}

		return $h;

	}

	/**
	 * Un avoir n'imprime pas ce qui demande un paiement (décidé le 2026-12-10) : ni les modes de règlement, ni, pour un
	 * particulier, l'indemnité, les pénalités et l'escompte. Un professionnel garde ces trois mentions, que le XML de son
	 * avoir porte aussi (BR-FR-05). Son type est celui du client, que lit l'envoi à la plateforme, et non celui de la vente.
	 */
	protected function getDocumentBottom(string $type, Sale|Invoice $e, \structure\Structure $eStructure, ?string $paymentCondition, ?string $footer): string {

		$h = '';
		// Une facture porte la décision prise à son émission, les autres documents l'option déclarée
		$mentionDebitsOption = match($type) {
			Pdf::INVOICE => $e['mentionDebitsOption'],
			Pdf::ORDER_FORM, Pdf::DELIVERY_NOTE => $eStructure->conf()['vatDebitsOption'],
		};
		$debitsOption = s("Option pour le paiement de la TVA d’après les débits.");

		$isCreditNote = ($type === Pdf::INVOICE and $e->isCreditNote());

		if($footer !== NULL) {
			$h .= '<div class="pdf-document-custom-bottom">'.new \editor\EditorUi()->value($footer).'</div>';
		}

		$invoiceMentionCollection = $eStructure->conf(Configuration::class)['invoiceCollection'];
		$invoiceMentionLateFees = $eStructure->conf(Configuration::class)['invoiceLateFees'];
		$invoiceMentionDiscount = $eStructure->conf(Configuration::class)['invoiceDiscount'];

		if($type === Pdf::INVOICE) {

			$mentions = '';

			if($e['mentionArticle293']) {
				$mentions .= s("TVA non applicable, art. 293 B du CGI.").'<br/>';
			}

			if($e['mentionArticle262']) {
				$mentions .= s("Exonération de TVA, art. 262 I du CGI.").'<br/>';
			}

			if($e['mentionArticle259']) {
				$mentions .= s("TVA non applicable, art. 259-1 du CGI.").'<br/>';
			}

			if($e['mentionAutoliquidation']) {
				$mentions .= s("Autoliquidation.").'<br/>';
			}

			if($e['mentionCashChargeability']) {
				$mentions .= \invoicing\TranslationUi::cashChargeability().'<br/>';
			}

			if($isCreditNote and $mentionDebitsOption) {
				$mentions .= $debitsOption.'<br/>';
			}

			if($isCreditNote === FALSE or $e['customer']->isPro()) {
				$mentions .= $invoiceMentionCollection ? encode($invoiceMentionCollection).'<br/>' : '';
				$mentions .= $invoiceMentionLateFees ? encode($invoiceMentionLateFees).'<br/>' : '';
				$mentions .= $invoiceMentionDiscount ? encode($invoiceMentionDiscount) : '';
			}

			// Sans aucune mention, le filet du bloc resterait seul au bas de l'avoir
			if($isCreditNote === FALSE or $mentions !== '') {
				$h .= '<div class="pdf-document-mentions">'.$mentions.'</div>';
			}

		}

		// Sur un avoir, l'option est avec les mentions de TVA
		$isDebitsOptionInPayment = ($mentionDebitsOption and $isCreditNote === FALSE);

		if($paymentCondition or $isDebitsOptionInPayment) {

			$h .= '<div class="pdf-document-payment">';
				$h .= '<h4>'.s("Conditions de paiement").'</h4>';
				if($paymentCondition) {
					$h .= new \editor\EditorUi()->value($paymentCondition);
					$h .= '<br />';
				}
				if($isDebitsOptionInPayment) {
					$h .= '<div><i>'.$debitsOption.'</i></div>';
				}
			$h .= '</div>';

		}

		$paymentMode = match($type) {
			Pdf::ORDER_FORM => $eStructure->conf(Configuration::class)['paymentMode'],
			Pdf::INVOICE => $isCreditNote ? NULL : $eStructure->conf(Configuration::class)['paymentMode'],
			Pdf::DELIVERY_NOTE => NULL
		};

		if($paymentMode) {

			$h .= '<div class="pdf-document-payment">';
				$h .= '<h4>'.s("Modes de règlement").'</h4>';
				$h .= new \editor\EditorUi()->value($paymentMode);
			$h .= '</div>';

		}

		return $h;

	}

	protected function getItemTitle(Sale|Invoice $e, string $type, bool $withPackaging): string {

		if($e['hasVat']) {
			$taxes = '<br/>('.$e->getTaxes().')';
		} else {
			$taxes = '<br/>('.s("HT").')';
		}

		$h = '<tr>';
			$h .= '<td class="pdf-document-item-header">'.s("Désignation").'</td>';
			$h .= '<td class="pdf-document-item-header"></td>';
			if($withPackaging) {
				$h .= '<td class="pdf-document-item-header pdf-document-packaging">'.($type === Pdf::DELIVERY_NOTE ? s("Colis<br/>livrés") : s("Colis")).'</td>';
			}
			$h .= '<td class="pdf-document-item-header pdf-document-number">'.($type === Pdf::DELIVERY_NOTE ? s("Quantité<br/>livrée") : s("Quantité")).'</td>';
			$h .= '<td class="pdf-document-item-header pdf-document-unit-price">';
				$h .= s("Prix unitaire");
				$h .= $taxes;
			$h .= '</td>';
			$h .= '<td class="pdf-document-item-header pdf-document-price">';
				$h .= s("Montant");
				$h .= $taxes;
			$h .= '</td>';
			if($e['hasVat'] and $type !== Pdf::DELIVERY_NOTE) {
				$h .= '<td class="pdf-document-item-header pdf-document-vat">';
					$h .= s("TVA");
				$h .= '</td>';
			}
		$h .= '</tr>';

		return $h;

	}

	protected function getItemRow(Sale|Invoice $e, string $type, bool $withPackaging, Item $eItem, bool $isLast): string {

		$last = ($isLast ? 'pdf-document-item-last' : '');

		// Le réglage est celui du document, pas celui de l'article : l'exemple du paramétrage imprime les articles
		// d'une autre structure sous l'en-tête de celle qui règle
		$documentItemDetails = $e['structure']->conf(Configuration::class)['documentItemDetails'];

		$details = ItemUi::getDetails($eItem, $documentItemDetails->value(Configuration::ADDITIONAL), $documentItemDetails->value(Configuration::REFERENCE));

		if($documentItemDetails->value(Configuration::PACKAGING) and $eItem['packaging']) {
			$details[] = s("Colis de {value}", \product\UnitUi::getValue($eItem['packaging'], $eItem['unit'], TRUE));
		}

		$h = '<tr class="pdf-document-item '.$last.'">';
			$h .= '<td class=" pdf-document-product">';
				$h .= encode($eItem['name']);
				if(
					$documentItemDetails->value(Configuration::FROZEN) and
					$eItem['product']->notEmpty() and
					$eItem['product']['frozen']
				) {
					$h .= ' '.\product\ProductUi::getFrozenIcon();
				}
				if($details) {
					$h .= '<div class="pdf-document-product-details">';
						$h .= implode(' | ', $details);
					$h .= '</div>';
				}
			$h .= '</td>';
			$h .= '<td>';
				$h .= \product\ProductUi::getOrganicLogo($eItem['organic'], '0.5cm');
			$h .= '</td>';
			if($withPackaging) {
				$h .= '<td class="pdf-document-packaging">';
					if($eItem['packaging']) {
						$h .= $eItem['number'];
					} else {
						$h .= \util\TextUi::none();
					}
				$h .= '</td>';
			}
			$unit = \product\UnitUi::getBy($eItem['unit'], short: TRUE);
			$h .= '<td class="pdf-document-number">';
				if(
					$eItem['product']->empty() or
					$eItem['product']['profile'] !== \product\Product::SHIPPING
				) {
					$h .= \product\UnitUi::getValue($eItem['number'] * ($eItem['packaging'] ?? 1), $eItem['unit'], TRUE);
				}
			$h .= '</td>';
			$h .= '<td class="pdf-document-unit-price">';
				if(
					$eItem['product']->empty() or
					$eItem['product']['profile'] !== \product\Product::SHIPPING
				) {
					if($eItem['unitPriceInitial'] !== NULL) {
						$h .= new \product\PriceUi()->priceWithoutDiscount($eItem['unitPriceInitial'], unit: $unit);
					}
					$h .= \util\TextUi::money($eItem['unitPrice']);
					$h .= $unit;
				}
			$h .= '</td>';
			$h .= '<td class="pdf-document-price">';
				$h .= \util\TextUi::money($eItem['price']);
			$h .= '</td>';
			if($e['hasVat'] and $type !== Pdf::DELIVERY_NOTE) {
				$h .= '<td class="pdf-document-vat">';
					$h .= s('{value} %', $eItem['vatRate']);
				$h .= '</td>';
			}
		$h .= '</tr>';

		return $h;

	}

	public function createOrderForm(Sale $eSale): \Panel {

		$form = new \util\FormUi();

		$h = '';

		$h .= $form->openAjax('/selling/sale:doGenerateDocument');

			$h .= $form->hidden('id', $eSale);
			$h .= $form->hidden('type', Pdf::ORDER_FORM);

			$h .= $form->group(
				s("Vente"),
				'<a href="/vente/'.$eSale['id'].'" class="btn btn-sm btn-outline-primary" target="_blank">'.$eSale['document'].'</a> '.CustomerUi::link($eSale['customer'], newTab: TRUE)
			);

			$h .= $form->dynamicGroups($eSale, ['orderFormValidUntil']);

			$h .= '<div id="sale-customize" class="hide">';
				$h .= $form->dynamicGroups($eSale, ['orderFormPaymentCondition', 'orderFormHeader', 'orderFormFooter']);
			$h .= '</div>';


			$submit = '<div class="flex-justify-space-between">';
				$submit .= $form->submit(s("Générer le devis"), ['data-waiter' => s("Création en cours")]);
				$submit .= '<a onclick="Sale.customize(this)" class="btn btn-outline-primary">'.s("Personnaliser avant de générer").'</a>';
			$submit .= '</div>';

			$h .= $form->group(
				content: $submit
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-pdf-create-order-form',
			title: s("Générer un devis"),
			body: $h
		);

	}

	public function createDeliveryNote(Sale $eSale): \Panel {

		$form = new \util\FormUi();

		$h = '';

		$h .= $form->openAjax('/selling/sale:doGenerateDocument');

			$h .= $form->hidden('id', $eSale);
			$h .= $form->hidden('type', Pdf::DELIVERY_NOTE);

			$h .= $form->group(
				s("Vente"),
				'<a href="/vente/'.$eSale['id'].'" class="btn btn-sm btn-outline-primary" target="_blank">'.$eSale['document'].'</a> '.CustomerUi::link($eSale['customer'], newTab: TRUE)
			);

			$h .= $form->dynamicGroups($eSale, ['deliveryNoteDate']);

			$h .= '<div id="sale-customize" class="hide">';
				$h .= $form->dynamicGroups($eSale, ['deliveryNoteHeader', 'deliveryNoteFooter']);
			$h .= '</div>';


			$submit = '<div class="flex-justify-space-between">';
				$submit .= $form->submit(s("Générer le bon de livraison"), ['data-waiter' => s("Création en cours")]);
				$submit .= '<a onclick="Sale.customize(this)" class="btn btn-outline-primary">'.s("Personnaliser avant de générer").'</a>';
			$submit .= '</div>';

			$h .= $form->group(
				content: $submit
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-pdf-create-delivery-note',
			title: s("Générer un bon de livraison"),
			body: $h
		);

	}

	public function getOrderFormMail(\structure\Structure $eStructure, Sale $eSale, string $type, ?string $template): array {

		$template ??= \mail\CustomizeUi::getDefaultTemplate($type, $eSale);
		$variables = \mail\CustomizeUi::getSaleVariables($type, $eStructure, $eSale);

		$title = s("Devis {value}", $eSale->getOrderForm($eStructure).' - '.$eSale['customer']->getLegalName());
		return \main\MailStructureUi::formatTemplate($eStructure, $title, $template, $variables);

	}

	public function getDeliveryNoteMail(\structure\Structure $eStructure, Sale $eSale, string $type, ?string $template): array {

		$template ??= \mail\CustomizeUi::getDefaultTemplate($type, $eSale);
		$variables = \mail\CustomizeUi::getSaleVariables($type, $eStructure, $eSale);

		$title = s("Bon de livraison {value}", $eSale->getDeliveryNote($eStructure).' - '.$eSale['customer']->getLegalName());
		return \main\MailStructureUi::formatTemplate($eStructure, $title, $template, $variables);

	}

	public function getInvoiceMail(\structure\Structure $eStructure, Invoice $eInvoice, \Collection $cSale, string $type, ?string $template): array {

		$template ??= \mail\CustomizeUi::getDefaultTemplate($type);
		$variables = \mail\CustomizeUi::getSaleVariables($type, $eStructure, $eInvoice, $cSale);

		$eCustomer = $eInvoice['customer'];

		$title = s("Facture {value}", $eInvoice['number'].' - '.($eCustomer->getLegalName()));
		$blocks = \mail\CustomizeUi::getSaleBlocks($type, $eStructure, $eInvoice, $cSale);

		return \main\MailStructureUi::formatTemplate($eStructure, $title, $template, $variables, $blocks);

	}

	public function getReminderMail(\structure\Structure $eStructure, Invoice $eInvoice, \Collection $cSale, string $type, ?string $template): array {

		$template ??= \mail\CustomizeUi::getDefaultTemplate($type);
		$variables = \mail\CustomizeUi::getSaleVariables($type, $eStructure, $eInvoice, $cSale);

		$eCustomer = $eInvoice['customer'];

		$title = match($type) {
			\mail\Customize::SALE_REMINDER_PRIVATE, \mail\Customize::SALE_REMINDER_PRO => s("Relance de paiement pour la facture {value}", $eInvoice['number'].' - '.($eCustomer->getLegalName())),
			\mail\Customize::SALE_REMINDER_SECOND_PRIVATE, \mail\Customize::SALE_REMINDER_SECOND_PRO => s("Deuxième relance pour la facture {value}", $eInvoice['number'].' - '.($eCustomer->getLegalName()))
		};
		$blocks = \mail\CustomizeUi::getSaleBlocks($type, $eStructure, $eInvoice, $cSale);

		return \main\MailStructureUi::formatTemplate($eStructure, $title, $template, $variables, $blocks);

	}

	public static function getName(string $type, Sale|Invoice $e): string {

		switch($type) {

			case Pdf::DELIVERY_NOTE :
				return s("Bon de livraison");

			case Pdf::ORDER_FORM :
				return s("Devis");

			case Pdf::INVOICE :

				switch($e['profile']) {

					case Invoice::FINAL :

						return $e->isCreditNote() ?
							($e['number'] === NULL ? s("Facture d'avoir proforma") : s("Facture d'avoir")) :
							($e['number'] === NULL ? s("Facture proforma") : s("Facture"));

					case Invoice::DEPOSIT :

						return $e->isCreditNote() ? s("Facture d'avoir d'acompte") : s("Facture d'acompte");

				}

		}

	}

	public function getSalesByDate(\shop\Date $eDate, \Collection $cSale, \Collection $cItem, string $template, \structure\Structure $eStructure = new \structure\Structure()): string {

		$h = $this->getSalesFormat($template);

		$h .= $this->getWatermark();

		$h .= \main\PdfUi::getHeader();

		if($eDate['eDistribution']->notEmpty()) {
			$h .= $this->getSalesByDistributionStructure($eDate, $cSale, $eStructure);
		} else {
			$h .= \main\PdfUi::getStructure(
				$eDate['structure'],
				$eDate['shop']['name'],
				s("Livraison du {value}", \util\DateUi::numeric($eDate['deliveryDate'])).' · '.p("{value} commande", "{value} commandes", $cSale->count())
			);
		}

		$h .= '<div class="pdf-sales-template-'.$template.'">';

			$h .= '<div class="pdf-sales-summary-wrapper">';

				$h .= $this->getSalesSummary($cItem, $eDate['shop']['shared']);

				// Les étiquettes qui suivent occupent chacune une page entière (`page-break-after`) :
				// un pied posé après elles serait seul sur la dernière page.
				if($eDate['eDistribution']->notEmpty()) {
					$h .= \main\PdfUi::getFooter(
						$eStructure->empty() ? $eDate['eDistribution']['amap'] : $eStructure,
						s("{amap}, distribution du {date}", [
							'amap' => encode($eDate['eDistribution']['amap']['name']),
							'date' => \util\DateUi::textual($eDate['deliveryDate'], \util\DateUi::DATE)
						])
					);
				}

			$h .= '</div>';

			// Grille et tri de la structure qui exporte, celle de la date à défaut (`shop/page/date.p.php`).
			$h .= $this->getSalesContent($eStructure->empty() ? $eDate['structure'] : $eStructure, $cSale, $template, $eDate['shop']['shared'], $eDate['shop']['sharedExport'] === \shop\Shop::CUSTOMER);

		$h .= '</div>';

		return $h;

	}

	protected function getSalesByDistributionStructure(\shop\Date $eDate, \Collection $cSale, \structure\Structure $eStructure): string {

		$eDistribution = $eDate['eDistribution'];
		$eStructureAmap = $eDistribution['amap'];

		$meta = [];

		if($eStructure->notEmpty() and $eStructure->is($eStructureAmap) === FALSE) {
			$meta[] = encode($eStructureAmap['name']);
		}

		if($eDistribution['cPoint']->notEmpty()) {
			$meta[] = implode(', ', $eDistribution['cPoint']->makeArray(fn(\shop\Point $ePoint) => encode($ePoint['name'])));
		}

		$slot = \amap\DistributionUi::getSlotSharedValue($eDistribution);

		if($slot !== NULL) {
			$meta[] = $slot;
		}

		$meta[] = p("{value} commande", "{value} commandes", $cSale->count());

		return \main\PdfUi::getStructure(
			$eStructure->empty() ? $eStructureAmap : $eStructure,
			s("Distribution du {value}", lcfirst(\util\DateUi::getDayName((int)date('N', strtotime($eDate['deliveryDate'])))).' '.\util\DateUi::textual($eDate['deliveryDate'], \util\DateUi::DATE)),
			implode(' · ', $meta)
		);

	}

	public function getSales(\structure\Structure $eStructure, \Collection $cSale, \Collection $cItem, string $template): string {

		$h = $this->getSalesFormat($template);

		$h .= $this->getWatermark();

		// Un récapitulatif interne : il appartient à la ferme et porte donc le bloc
		// complet, contrairement aux documents qui partent chez un client.
		$h .= \main\PdfUi::getHeader();
		$h .= \main\PdfUi::getStructure($eStructure, $this->getSalesTitle($cSale));

		$h .= '<div class="pdf-sales-template-'.$template.'">';

			$h .= '<div class="pdf-sales-summary-wrapper">';

				$h .= $this->getSalesSummary($cItem, FALSE);

			$h .= '</div>';

			$h .= $this->getSalesContent($eStructure, $cSale, $template, FALSE);

		$h .= '</div>';

		return $h;

	}

	public function getSalesTitle(\Collection $cSale): string {
		return p("{value} vente", "{value} ventes", $cSale->count());
	}

	public function getSalesByDateTitle(\shop\Date $eDate): string {
		return $eDate['shop']['name'].' · '.s("Livraison du {value}", \util\DateUi::numeric($eDate['deliveryDate']));
	}

	protected function getSalesFormat(string $template): string {

		return \main\PdfUi::getPage('0.5cm', landscape: match($template) {
			'grid' => TRUE,
			'line' => FALSE,
		});

	}

	protected function getSalesContent(\structure\Structure $eStructure, \Collection $cSale, string $template, bool $shared, bool $groupByCustomer = FALSE): string {

		$items = [];

		foreach($cSale as $eSale) {

			$items = array_merge(
				$items,
				$this->getSaleLabel(
					$eStructure,
					$eSale, $shared, $groupByCustomer,
					match($template) {
						'grid' => TRUE,
						'line' => FALSE
					}
				)
			);

		}

		switch($template) {

			case 'grid' :
				$itemsChunk = $this->getSalesGridChunk($eStructure, $items);
				$class = 'pdf-sales-label-'.$eStructure->conf(Configuration::class)['pdfGrid'];
				break;

			case 'line' :
				$itemsChunk = [$items];
				$class = '';
				break;

		}

		$h = '';

		foreach($itemsChunk as $itemsByN) {

			$h .= '<div class="pdf-sales-label-wrapper '.$class.'">';
				$h .= implode('', $itemsByN);
			$h .= '</div>';

		}


		return $h;

	}

	protected function getSalesGridChunk(\structure\Structure $eStructure, array $items): array {

		$eConfiguration = $eStructure->conf(Configuration::class);

		$itemsPerPage = match($eConfiguration['pdfGrid']) {
			Configuration::GRID_2X2 => 4,
			Configuration::GRID_3X2 => 6,
			Configuration::GRID_3X3 => 9
		};

		if($eConfiguration['pdfNaturalOrder']) {

			$modulo = count($items) % $itemsPerPage;

			if($modulo > 0) {

				for($i = $modulo; $i < $itemsPerPage; $i++) {
					$items[] = '<div></div>';
				}

			}

			$pages = count($items) / $itemsPerPage;

			$itemsOrdered = [];

			foreach($items as $key => $item) {
				$newKey = ($key % $pages) * $itemsPerPage + (int)($key / $pages);
				$itemsOrdered[$newKey] = $item;
			}

			ksort($itemsOrdered);

		} else {
			$itemsOrdered = $items;
		}

		$itemsChunk = array_chunk($itemsOrdered, $itemsPerPage);

		if($itemsChunk === []) {
			$itemsChunk[] = [];
		}

		return $itemsChunk;

	}

	protected function getSalesSummary(\Collection $cItem, bool $shared): string {

		$h = '<table class="table-unstyled pdf-sales-summary tr-even">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th colspan="2">'.s("Produit").'</th>';
					$h .= '<th class="text-end" colspan="2">'.s("Quantité").'</th>';
					$h .= '<th class="text-end">'.s("Montant").'</th>';
					$h .= '<th class="pdf-sales-summary-comment">'.s("Commandes").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				$familyId = NULL;

				foreach($cItem as $eItem) {

					if(
						$eItem['familyCount'] > 1 and
						$familyId !== $eItem['familyId']
					) {
						$h .= '<tr class="tr-title">';
							$h .= '<td colspan="6">'.encode($eItem['familyName']).'</td>';
						$h .= '</tr>';
					}

					$familyId = $eItem['familyId'];

					$h .= '<tr class="util-print-break-inside-avoid'.($eItem['familyCount'] > 1 ? ' tr-sub' : '').'">';
						$h .= '<td>';
							if(
								$shared and
								$eItem['product']->notEmpty()
							) {
								$h .= '<div class="util-annotation">'.encode($eItem['product']['structure']['name']).'</div>';
							}
							if(
								$eItem['product']->notEmpty() and
								$eItem['product']->isComposed()
							) {
								$h .= \Asset::icon('puzzle-fill').'  ';
							}
							$h .= encode($eItem['name']);
							$h .= $this->getItemComposition($eItem);
						$h .= '</th>';
						$h .= '<td>';
							$h .= \product\ProductUi::getOrganicLogo($eItem['organic'], '0.4cm');
						$h .= '</th>';
						$h .= '<td class="pdf-sales-summary-quantity text-end">'.($eItem['quantity'] === NULL ? '?' : round($eItem['quantity'], 4)).'</td>';
						$h .= '<td class="td-min-content">'.\product\UnitUi::getSingular($eItem['unit'], short: TRUE).'</td>';
						$h .= '<td class="text-end">';
							if($eItem['price'] !== NULL) {
								$h .= \util\TextUi::money($eItem['price']);
							}
						$h.= '</td>';
						$h .= '<td>';
							$h .= $this->getItemDistribution($eItem);
						$h .= '</td>';
					$h .= '</tr>';
				}
			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	protected function getItemDistribution(Item $eItem): string {

		$counter = 0;
		$limit = 12;

		$h = '<div class="pdf-sales-summary-distribution">';

			arsort($eItem['distribution']['packaging']);

			foreach($eItem['distribution']['packaging'] as $quantity => $number) {

				if($counter++ >= $limit) {
					break;
				}

				$h .= '<span class="util-annotation">';
					$h .= p("{value} colis de {quantity}", "{value} colis de {quantity}", $number, ['quantity' => \product\UnitUi::getValue($quantity / 100, $eItem['unit'], short: TRUE)]);
				$h .= '</span>';

			}

			arsort($eItem['distribution']['direct']);

			foreach($eItem['distribution']['direct'] as $quantity => $number) {

				if($counter++ >= $limit) {
					break;
				}

				$h .= '<span class="util-annotation">';
					$h .= s("{value} x {quantity}", ['value' => $number, 'quantity' => \product\UnitUi::getValue($quantity / 100, $eItem['unit'], short: TRUE)]);
				$h .= '</span>';

			}

			if($counter >= $limit) {
				$h .= '<span class="util-annotation">';
					$h .= '...';
				$h .= '</span>';
			}

		$h .= '</div>';

		return $h;

	}

	protected function getItemComposition(Item $eItem): string {

		$h = '';

		if(
			$eItem['composition']->notEmpty() and
			$eItem['cItemIngredient']->notEmpty()
		) {

			$h .= '<div class="pdf-sales-summary-composition">';

				$h .= '<ul>';

					foreach($eItem['cItemIngredient'] as $eItemIngredient) {

						$quantity = $eItemIngredient['number'] * ($eItemIngredient['packaging'] ?? 1);

						$h .= '<li>';
								$h .= \product\ProductUi::getVignette($eItemIngredient['product'], '1.5rem').' '.encode($eItemIngredient['name']);
								$h .= '  <small><b>'.\product\UnitUi::getValue($quantity, $eItemIngredient['unit'], TRUE).'</b></small>';
						$h .= '</li>';

					}

				$h .= '</ul>';

			$h .= '</div>';

			$h .= $this->getItemCustomized($eItem);

		}

		return $h;

	}

	/**
	 * Sous la composition commune, chaque panier personnalisé de la ligne avec son client, sa vente et son contenu pour un
	 * panier, comme la composition commune.
	 */
	public function getItemCustomized(Item $eItem): string {

		if($eItem->offsetExists('cItemCustomized') === FALSE or $eItem['cItemCustomized']->empty()) {
			return '';
		}

		$h = '<div class="pdf-sales-summary-composition">';

			$h .= '<b>'.p("dont {value} personnalisé", "dont {value} personnalisés", $eItem['cItemCustomized']->count()).'</b>';

			$h .= '<ul>';

				foreach($eItem['cItemCustomized'] as $eItemCustomized) {

					$baskets = $eItemCustomized['number'] * ($eItemCustomized['packaging'] ?? 1);

					$h .= '<li>';
						$h .= encode($eItemCustomized['sale']['customer']->getName());
						$h .= ' <span class="util-annotation">'.s("vente {value}", $eItemCustomized['sale']['document']).'</span>';
						$h .= '<ul>';
							$h .= $this->getItemCustomizedContent($eItemCustomized, $baskets);
						$h .= '</ul>';
					$h .= '</li>';

				}

			$h .= '</ul>';

		$h .= '</div>';

		return $h;

	}

	/** Le contenu d'un panier personnalisé, pour un panier comme la composition commune. */
	protected function getItemCustomizedContent(Item $eItem, float $baskets): string {

		$h = '';

		foreach($eItem['cItemIngredient'] as $eItemIngredient) {

			$quantity = $eItemIngredient['number'] * ($eItemIngredient['packaging'] ?? 1);

			if($baskets != 0.0) {
				$quantity /= $baskets;
			}

			$h .= '<li>'.encode($eItemIngredient['name']).'  <small><b>'.\product\UnitUi::getValue($quantity, $eItemIngredient['unit'], TRUE).'</b></small></li>';

		}

		return $h;

	}

	public function getSaleLabel(\structure\Structure $eStructure, \selling\Sale $eSale, bool $shared, bool $groupByCustomer, bool $split): array {

		if($eSale['ccItem']->empty()) {
			return [];
		}

		$eCustomer = $eSale['customer'];

		$itemsList = [];

		$cItemFormated = new \Collection();
		$nItem = 0;

		foreach($eSale['ccItem'][''] as $eItem) {

			$cItemFormated[] = $eItem;

			if(
				$eItem['composition']->notEmpty() and
				$eSale['ccItem']->offsetExists($eItem['id'])
			) {

				$cItemIngredient = $eSale['ccItem'][$eItem['id']];
				$cItemFormated->mergeCollection($cItemIngredient);
				$nItem += $cItemIngredient->count();

			} else {
				$nItem++;
			}

		}

		$eStructurePrevious = new \structure\Structure();

		foreach($cItemFormated as $eItem) {

			$eStructureCurrent = $eItem['structure'];

			if(
				$shared and
				$eStructurePrevious->is($eStructureCurrent) === FALSE
			) {
				$itemsList['structure-'.$eStructureCurrent['id']] = '<div class="pdf-sales-label-content-structure">'.encode($eStructureCurrent['name']).'</div>';
				$eStructurePrevious = $eStructureCurrent;
			}

			if($eItem['packaging'] !== NULL) {
				// Gérer les colis en nombre entier
				$quantity = $eItem['packaging'] * $eItem['number'];
			} else {
				$quantity = $eItem['number'];
			}

			$item = $eItem['composition']->notEmpty() ? \Asset::icon('puzzle-fill', ['class' => 'font-lg']) : \Asset::icon('circle', ['class' => 'font-lg']);
			$item .= '<div class="pdf-sales-label-content-item '.(mb_strlen($eItem['name']) > 50 ? 'pdf-sales-label-content-shrink-strong' : (mb_strlen($eItem['name']) > 40 ? 'pdf-sales-label-content-shrink' : '')).'">';
				$item .= '<div class="pdf-sales-label-content-value">';

					if($eItem['ingredientOf']->notEmpty()) {
						$item .= ' '.\Asset::icon('arrow-return-right').'  ';
					}

					if(mb_strlen($eItem['name']) >= 60) {
						$item .= encode(mb_substr($eItem['name'], 0, 55)).'...';
					} else {
						$item .= encode($eItem['name'] ?? '');
					}
					if($eItem['additional'] !== NULL) {
						$item .= '<span class="pdf-sales-label-content-size">'.encode($eItem['additional']).'</span>';
					}
				$item .= '</div>';
				if($quantity !== NULL) {
					$item .= '<div class="pdf-sales-label-content-border"></div>';
				}
			$item .= '</div>';
			$item .= '<div class="pdf-sales-label-content-quantity">';
				if($quantity !== NULL) {
					$item .= \product\UnitUi::getValue($quantity, $eItem['unit'], short: TRUE);
				}
			$item .= '</div>';
			$item .= '<div class="pdf-sales-label-content-price">';
				if($eItem['price'] !== NULL) {
					$item .= \util\TextUi::money($eItem['price']);
				}
			$item .= '</div>';

			$itemsList['item-'.$eItem['id']] = $item;

		}

		if($split) {

			$chunkSize = match($eStructure->conf(Configuration::class)['pdfGrid']) {
				Configuration::GRID_2X2, Configuration::GRID_3X2 => 15,
				Configuration::GRID_3X3 => 12
			};

			$itemsChunk = self::getSaleItemsChunk($itemsList, $chunkSize);

		} else {
			$itemsChunk = [$itemsList];
		}

		$pages = count($itemsChunk);

		$entries = [];

		foreach($itemsChunk as $position => $items) {

			$showComment = ($eSale['shopComment'] !== NULL and $position === 0);

			$name = ($shared and $eCustomer['user']->notEmpty()) ?
				$eCustomer['user']->getName() :
				$eCustomer->getName();

			$entry = '<div class="pdf-sales-label-item">';

				$entry .= '<div class="pdf-sales-label-customer">';
					$entry .= '<div '.(mb_strlen($name) > 50 ? 'pdf-sales-label-customer-large' : '').'>'.encode($name).'</div>';
					if($showComment) {
						$entry .= '<div class="pdf-sales-label-comment">&laquo; '.encode($eSale['shopComment']).' &raquo;</div>';
					}
				$entry.= '</div>';

				$entry .= '<div class="pdf-sales-label-details '.($position > 0 ? 'pdf-sales-label-details-next' : '').'">';

					if(count($itemsChunk) > 1) {
						$entry .= '<div class="pdf-sales-label-detail">';
							$entry .= '<div class="pdf-sales-label-detail-title">'.s("Page").'</div>';
							$entry .= '<div class="pdf-sales-label-detail-value"><span class="pdf-sales-label-page">'.($position + 1).' / '.$pages.'</span></div>';
						$entry .= '</div>';
					}

					if($groupByCustomer === FALSE) {
						$entry .= '<div class="pdf-sales-label-detail">';
							$entry .= '<div class="pdf-sales-label-detail-title">'.s("Commande").'</div>';
							$entry .= '<div class="pdf-sales-label-detail-value"><span class="pdf-sales-label-detail-document">'.$eSale['document'].'</span></div>';
						$entry .= '</div>';
					}

					$entry .= '<div class="pdf-sales-label-detail">';
						$entry .= '<div class="pdf-sales-label-detail-title">'.s("Articles").'</div>';
						$entry .= '<div class="pdf-sales-label-detail-value">'.$nItem.'</div>';
					$entry .= '</div>';

					if($groupByCustomer === FALSE) {

						if(in_array($eSale['preparationStatus'], [Sale::DRAFT, Sale::CANCELED, Sale::BASKET])) {

							$entry .= '<div class="pdf-sales-label-detail">';
								$entry .= '<div class="pdf-sales-label-detail-title">'.s("État").'</div>';
								$entry .= '<div class="pdf-sales-label-detail-value">';
									$entry .= '<span class="badge badge-'.$eSale['preparationStatus'].'">'.SaleUi::p('preparationStatus')->values[$eSale['preparationStatus']].'</span>';
								$entry .= '</div>';
							$entry .= '</div>';

						}

					}

					$entry .= '<div class="pdf-sales-label-detail pdf-sales-label-detail-date">';
						$entry .= '<div class="pdf-sales-label-detail-title">'.s("Date de retrait").'</div>';
						$entry .= '<div class="pdf-sales-label-detail-value">'.\util\DateUi::numeric($eSale['deliveredAt']).'</div>';
					$entry .= '</div>';
					$entry .= '<div class="pdf-sales-label-detail">';
						$entry .= '<div class="pdf-sales-label-detail-title">';
							$entry .= s("Total");
						$entry .= '</div>';
						$entry .= '<div class="pdf-sales-label-detail-value">';

							$entry .= \util\TextUi::money(
								$groupByCustomer ?
									$eSale['cSale']->sum('priceIncludingVat') :
									$eSale['priceIncludingVat']
							);

							if($groupByCustomer === FALSE and $eSale['discountPercent']) {
								$entry .= '<br/><small style="font-weight: normal">'.s("(avec remise de {value} %)", $eSale['discountPercent']).'</small>';
							}

						$entry .= '</div>';
					$entry .= '</div>';

					if($groupByCustomer === FALSE and $eSale['cPayment']->notEmpty()) {
						$entry .= '<div class="pdf-sales-label-detail">';
							$entry .= '<div class="pdf-sales-label-detail-title">'.s("Paiement").'</div>';
							$entry .= '<div class="pdf-sales-label-detail-value">';
								$entry .= \payment\PaymentTransactionUi::getPaymentMethodName($eSale);
								if($eSale->isPaymentOnline()) {
									$entry .= '  '.\selling\SaleUi::getPaymentStatusForCustomer($eSale, withColors: TRUE);
								}
							$entry .= '</div>';
						$entry .= '</div>';
					}

					if($eSale['shopPoint']->notEmpty()) {
						$entry .= '<div class="pdf-sales-label-detail">';
							$entry .= '<div class="pdf-sales-label-detail-title">'.\shop\PointUi::p('type')->values[$eSale['shopPoint']['type']].'</div>';
							$entry .= '<div class="pdf-sales-label-detail-value">';
								$entry .= match($eSale['shopPoint']['type']) {
									\shop\Point::HOME => '<div class="pdf-sales-label-address">'.$eSale->getDeliveryAddress('html', $eSale['structure']).'</div>',
									\shop\Point::PLACE => encode($eSale['shopPoint']['name'])
								};
							$entry .= '</div>';
						$entry .= '</div>';
					}

				$entry .= '</div>';

				$entry .= '<div class="pdf-sales-label-content pdf-sales-label-content-'.count($items).'">';
					$entry .= implode('', $items);
				$entry .= '</div>';

			$entry .= '</div>';

			$entries[] = $entry;

		}

		return $entries;

	}

	protected function getSaleItemsChunk(array $itemsList, int $chunkSize): array {

		$itemsChunk = [
			0 => []
		];

		$currentChunk = 0;
		$currentPosition = 0;
		$currentStructure = NULL;


		foreach($itemsList as $key => $item) {

			if($currentPosition === 0) {

				$itemsChunk[$currentChunk] = [];

				if($currentStructure !== NULL) {

					if(str_starts_with($key, 'structure') === FALSE) {
						$itemsChunk[$currentChunk][] = $currentStructure;
					}

					$currentStructure = NULL;

				}

			}

			if(str_starts_with($key, 'structure')) {
				$currentStructure = $item;
			}

			if($currentPosition < $chunkSize) {

				$itemsChunk[$currentChunk][] = $item;
				$currentPosition++;

			} else {

				if(str_starts_with($key, 'structure') === FALSE) {
					$itemsChunk[$currentChunk][] = $item;
				}

				$currentChunk++;
				$currentPosition = 0;

			}

		}

		return $itemsChunk;

	}

	public function getFilename(string $type, \structure\Structure $eStructure, \Element $e): string {

		switch($type) {
			case \selling\Pdf::ORDER_FORM:
				return $e->getOrderForm($eStructure).'-'.str_replace('-', '', $e['deliveredAt']).'-'.$e['customer']->getName().'.pdf';

			case \selling\Pdf::DELIVERY_NOTE:
				return $e->getDeliveryNote($eStructure).'-'.str_replace('-', '', $e['deliveredAt']).'-'.$e['customer']->getName().'.pdf';

			case \selling\Pdf::INVOICE:
				return ($e['number'] ?? 'Proforma').'-'.str_replace('-', '', $e['date']).'-'.$e['customer']->getName().'.pdf';

			default:
				return '';
		}
	}

	public function getProof(Sale $eSale, \Collection $cItem, \Collection $ccSaleMarket, \Collection $cPaymentMethod): string {

		$eStructure = $eSale['structure'];

		$h = \main\PdfUi::getPage();

		$h .= $this->getWatermark($eStructure);

		$h .= '<div class="pdf-document-wrapper">';

			$h .= '<div class="pdf-document-header">';

				$h .= $this->getVendor($eStructure, $eSale);

				$h .= '<div class="pdf-document-top">';

					$h .= '<div class="pdf-document-structure">';

						$h .= '<h2 class="pdf-document-title">'.s("Récapitulatif du marché").'</h2>';
						$h .= '<h3>'.encode($eSale['customer']->getName()).'</h3>';
						$h .= '<div class="pdf-document-details">';
							$h .= '<div class="pdf-document-detail-label">'.s("Date de vente").'</div>';
							$h .= '<div>'.\util\DateUi::numeric($eSale['deliveredAt']).'</div>';
							$h .= '<div class="pdf-document-detail-label">'.s("Nombre de transactions").'</div>';
							$h .= '<div>'.$eSale['marketSales'].'</div>';
						$h .= '</div>';

					$h .= '</div>';

				$h .= '</div>';
			$h .= '</div>';

			$h .= '<div class="pdf-document-custom-top">';
				// Sans mention de l'éditeur : ce justificatif part chez un client de la
				// ferme, et il ne doit porter que l'identité de la ferme.
				$h .= s("Ce document a été édité le {date}.", ['date' => \util\DateUi::numeric(\Clock::datetime(), \util\DateUi::DATE_HOUR_MINUTE)]);
			$h .= '</div>';

			$h .= '<div class="pdf-document-body">';

				$h .= '<br/>';

				$h .= '<h3>'.s("Total des ventes").'</h3>';
				$h .= new SaleUi()->getSaleSummary($eSale);

				$h .= '<br/>';

				if(
					$ccSaleMarket->notEmpty() and
					$ccSaleMarket[Sale::DELIVERED]->notEmpty()
				) {

					$h .= new SaleUi()->getMarketSummary($eSale, ['register']);

					$h .= '<h3>'.s("Liste des transactions").'</h3>';
					$h .= new SaleUi()->getListSales($eStructure, $ccSaleMarket[Sale::DELIVERED], hide: ['document', 'customer', 'batch', 'deliveredAt', 'preparationStatus', 'actions', 'documents', 'stripeCharge'], show: ['createdAt', 'vat'], cPaymentMethod: $cPaymentMethod);

					$h .= '<br/>';
					$h .= '<h3>'.s("Liste des articles vendus").'</h3>';
					$h .= new ItemUi()->getItemsTable($eSale, $cItem, hide: ['actions']);

				}


		$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	public function getProofFilename(Sale $e): string {

		return s("Recapitulatif").'-'.str_replace('-', '', $e['deliveredAt']).'-'.toFqn($e['customer']->getName()).'.pdf';

	}

	/**
	 * Le vendeur sur toute la largeur : son nom, son adresse, une ligne pour les coordonnées qu'il a
	 * choisi d'imprimer, puis ses mentions légales, chacune sous son libellé.
	 */
	protected function getVendorBand(\structure\Structure $eStructure, Invoice|Sale $e): string {

		$logo = new \media\StructureLogoUi()->getUrlByElement($eStructure, 'm');

		$documentContacts = $eStructure->conf(Configuration::class)['documentContacts'];

		$contacts = [];

		foreach(ConfigurationUi::getDocumentContacts($eStructure) as $contact => $value) {
			if($documentContacts->value($contact)) {
				$contacts[] = encode($value);
			}
		}

		$registrations = $this->getVendorRegistrations($eStructure, $e);

		$h = '<div class="pdf-document-vendor pdf-document-vendor-band">';
			if($logo !== NULL) {
				$h .= '<div class="pdf-document-vendor-logo" style="background-image: url('.$logo.')"></div>';
			}
			$h .= '<div class="pdf-document-vendor-stack">';
				$h .= '<div class="pdf-document-vendor-name">'.encode($eStructure['legalName'] ?? '').'</div>';
				if($eStructure->hasLegalAddress()) {
					$h .= '<div>'.encode(str_replace("\n", ', ', $eStructure->getLegalAddress())).'</div>';
				}
				$h .= $this->getVendorLine($contacts);
				if($registrations !== []) {
					$h .= '<div class="pdf-document-vendor-registrations">';
						foreach($registrations as $registration => $value) {
							$h .= '<div>';
								$h .= '<div class="pdf-document-customer-label">';
									$h .= match($registration) {
										'siret' => s("SIRET"),
										'vatNumber' => s("TVA intracommunautaire"),
										'electronicAddress' => s("Facturation électronique")
									};
								$h .= '</div>';
								$h .= encode($value);
							$h .= '</div>';
						}
					$h .= '</div>';
				}
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Des morceaux de HTML sur une ligne, chacun insécable, séparés par un point médian que pdf.css pose
	 * devant le morceau qu'il annonce : il part à la ligne avec lui.
	 */
	protected function getVendorLine(array $parts): string {

		if($parts === []) {
			return '';
		}

		return '<div class="pdf-document-vendor-line"><span>'.implode('</span> <span>', $parts).'</span></div>';

	}

	/**
	 * Les mentions légales du vendeur, leurs valeurs indexées par mention, que chaque appelant libelle :
	 * le bandeau des documents sous un libellé court, le récapitulatif du marché dans une phrase.
	 */
	protected function getVendorRegistrations(\structure\Structure $eStructure, Invoice|Sale $e): array {

		$registrations = [];

		if($eStructure['siret']) {
			$registrations['siret'] = $eStructure['siret'];
		}

		// Le numéro du vendeur assujetti s'imprime aussi sur un document sans TVA : une facture en autoliquidation le doit (CGI, ann. II, art. 242 nonies A, I-4°).
		if($eStructure->conf()['hasVat'] and $eStructure->conf()['vatNumber']) {
			$registrations['vatNumber'] = $eStructure->conf()['vatNumber'];
		}

		$electronicAddress = ($e instanceof Invoice) ? $e->getDocumentStructureElectronicAddress() : NULL;

		if($electronicAddress !== NULL) {
			$registrations['electronicAddress'] = $electronicAddress;
		}

		return $registrations;

	}

	protected function getVendor(\structure\Structure $eStructure, Sale $eSale): string {

		$logo = new \media\StructureLogoUi()->getUrlByElement($eStructure, 'm');

		$h = '<div class="pdf-document-vendor '.($logo !== NULL ? 'pdf-document-vendor-with-logo' : '').'">';
			if($logo !== NULL) {
				$h .= '<div class="pdf-document-vendor-logo" style="background-image: url('.$logo.')"></div>';
			}
			$h .= '<div class="pdf-document-vendor-name">';
				$h .= encode($eStructure['legalName'] ?? '').'<br/>';
			$h .= '</div>';
			$h .= '<div class="pdf-document-vendor-address">';
				$h .= $eStructure->getLegalAddress('html');
			$h .= '</div>';
			foreach($this->getVendorRegistrations($eStructure, $eSale) as $registration => $value) {
				$h .= '<div class="pdf-document-vendor-registration">';
					$h .= match($registration) {
						'siret' => s("SIRET <u>{value}</u>", encode($value)),
						'vatNumber' => s("TVA intracommunautaire <u>{value}</u>", encode($value)),
						'electronicAddress' => s("Adresse de facturation électronique <u>{value}</u>", encode($value))
					};
				$h .= '</div>';
			}
		$h .= '</div>';

		return $h;

	}

}
?>
