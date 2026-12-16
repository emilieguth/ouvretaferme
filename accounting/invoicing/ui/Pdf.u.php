<?php
namespace invoicing;

class PdfUi {

	public function __construct() {

		\Asset::css('invoicing', 'pdf.css');

	}

	public function get(Invoicing $eInvoicing): string {

		$h = \main\PdfUi::getPage();

		$h .= '<div class="pdf-document-wrapper">';

			$dateDocument = '<div class="pdf-document-detail-label">'.s("Date de facturation").'</div>';
			$dateDocument .= '<div>'.\util\DateUi::numeric($eInvoicing['date']).'</div>';

			if($eInvoicing['paymentDueDate'] !== NULL) {
				$dateDocument .= '<div class="pdf-document-detail-label">'.s("Date d'échéance").'</div>';
				$dateDocument .= '<div>'.\util\DateUi::numeric($eInvoicing['paymentDueDate']).'</div>';
			}


			$h .= $this->getDocumentTop($eInvoicing, $dateDocument);


			$h .= '<div class="pdf-document-body">';

				$h .= $this->getLines($eInvoicing);

				$h .= $this->getDocumentBottom($eInvoicing);

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	public function getLines(Invoicing $eInvoicing): string {

		$cLine = $eInvoicing['cLine'];

		$h = '<table class="table-unstyled pdf-document-items">';

			$h .= '<thead>';
				$h .= $this->getItemTitle($eInvoicing);
			$h .= '</thead>';
			$h .= '<tbody>';

				$position = 0;

				foreach($cLine as $eLine) {

					$position++;

					$h .= $this->getLineRows($eInvoicing, $eLine, $position === $cLine->count());

				}

				$h .= $this->getTotal($eInvoicing);

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	protected function getTotal(Invoicing $eInvoicing): string {

		$goods = $eInvoicing['cLine']->find(fn($e) => $e['nature'] === Line::GOOD)->count();
		$services = $eInvoicing['cLine']->find(fn($e) => $e['nature'] === Line::SERVICE)->count();

		$h = '<tr class="pdf-document-item-total">';
			$h .= '<td class="pdf-document-item-quality" colspan="2">';

				$h .= '<div class="pdf-document-nature">';
					if($goods > 0 and $services > 0) {
						$h .= s("Cette facture est constituée de livraison de biens et de prestations de services.");
					} else if($goods > 0) {
						$h .= s("Cette facture est constituée de livraison de biens.");
					} else if($services > 0) {
						$h .= s("Cette facture est constituée de prestations de services.");
					}

				$h .= '</div>';

				$h .= $this->getVatDistribution($eInvoicing);

			$h .= '</td>';
			$h .= '<td colspan="3">';

				$h .= '<div class="pdf-document-total">';

					if($eInvoicing['hasVat']) {
						$h .= $this->getVatCycleTotal($eInvoicing);
					} else {
						$h .= $this->getNoVatTotal($eInvoicing);
					}

				$h .= '</div>';

			$h .= '</td>';
		$h .= '</tr>';

		return $h;

	}

	protected function getVatDistribution(Invoicing $eInvoicing): string {

		if(
			$eInvoicing['hasVat'] and
			$eInvoicing['vatByRate']
		) {

			$h = '<div class="pdf-document-vat-rates">';
				$h .= '<div>'.s("Taux TVA").'</div>';
				$h .= '<div>'.s("Total HT").'</div>';
				$h .= '<div>'.s("TVA").'</div>';
				foreach($eInvoicing['vatByRate'] as ['vat' => $vat, 'vatRate' => $vatRate, 'amount' => $amount]) {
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

	/**
	 * Remises (document_level_allowances, BG-20) et frais (charges, BG-21)
	 * au niveau document : sous-total des articles puis détail remise (−) / frais (+),
	 * affiché au-dessus des totaux. Vide s'il n'y en a pas.
	 */
	protected function getAllowancesChargesTotal(Invoicing $eInvoicing): string {

		$allowances = $eInvoicing->getAllowances();
		$charges = $eInvoicing->getCharges();

		if($allowances === [] and $charges === []) {
			return '';
		}

		$h = '<div class="pdf-document-total-label">';
			$h .= s("Montant des articles").' '.($eInvoicing['hasVat'] ? s("HT") : s("TTC"));
		$h .= '</div>';
		$h .= '<div class="pdf-document-total-value">';
			$h .= \util\TextUi::money($eInvoicing->getLinesAmount());
		$h .= '</div>';

		foreach($allowances as $allowance) {
			$h .= '<div class="pdf-document-total-label">';
				$h .= encode($allowance['reason'] ?? s("Remise"));
			$h .= '</div>';
			$h .= '<div class="pdf-document-total-value">';
				$h .= '- '.\util\TextUi::money($allowance['amount']);
			$h .= '</div>';
		}

		foreach($charges as $charge) {
			$h .= '<div class="pdf-document-total-label">';
				$h .= encode($charge['reason'] ?? s("Frais"));
			$h .= '</div>';
			$h .= '<div class="pdf-document-total-value">';
				$h .= '+ '.\util\TextUi::money($charge['amount']);
			$h .= '</div>';
		}

		return $h;

	}

	protected function getVatCycleTotal(Invoicing $eInvoicing): string {

		$h = $this->getAllowancesChargesTotal($eInvoicing);

		$h .= '<div class="pdf-document-total-label">';
			$h .= s("Total HT");
		$h .= '</div>';
		$h .= '<div class="pdf-document-total-value">';
			$h .= \util\TextUi::money($eInvoicing['priceExcludingVat'] ?? 0);
		$h .= '</div>';
		$h .= '<div class="pdf-document-total-label">';
			$h .= s("Total TVA");
		$h .= '</div>';
		$h .= '<div class="pdf-document-total-value">';
			$h .= \util\TextUi::money($eInvoicing['vat'] ?? 0);
		$h .= '</div>';
		$h .= '<div class="pdf-document-total-label">';
			$h .= s("Total TTC");
		$h .= '</div>';
		$h .= '<div class="pdf-document-total-value">';
			$h .= \util\TextUi::money($eInvoicing['priceIncludingVat'] ?? 0);
		$h .= '</div>';

		return $h;

	}

	protected function getNoVatTotal(Invoicing $e): string {

		$h = $this->getAllowancesChargesTotal($e);

		$h .= '<div class="pdf-document-total-label">';
			$h .= s("Total");
		$h .= '</div>';
		$h .= '<div class="pdf-document-total-value">';
			$h .= \util\TextUi::money($e['priceIncludingVat'] ?? 0);
		$h .= '</div>';

		return $h;

	}

	protected function getThirdPartyData(Invoicing $eInvoicing, string $type): array {

		$buyer = $eInvoicing['raw']['buyer'];
		$seller = $eInvoicing['raw']['seller'];

		if(
			($type === 'buyer' and $eInvoicing->isBuyer()) or
			($type === 'seller' and $eInvoicing->isSeller())
		) {

			$eStructure = \structure\Structure::getConnected();
			$logo = new \media\StructureLogoUi()->getUrlByElement($eStructure, 'm');

		} else {

			$logo = NULL;

		}

		$sellerData = [
			$logo, $seller['trading_name'] ?? $seller['name'], $this->getHtmlAddress($seller['postal_address']),
			$this->getSiren($seller),
			$seller['vat_identifier'] ?? NULL,
			$this->getElectronicAddress($seller),
		];

		$buyerData = [
			$logo, $buyer['trading_name'] ?? $buyer['name'], $this->getHtmlAddress($buyer['postal_address']),
			$this->getSiren($buyer),
			$buyer['vat_identifier'] ?? NULL,
			$this->getElectronicAddress($buyer),
		];

		return match($type) {
			'seller' => $sellerData,
			'buyer' => $buyerData,
		};

	}

	protected function getElectronicAddress(array $thirdParty): ?string {

		if(empty($thirdParty['electronic_address']['scheme'])) {
			return $thirdParty['electronic_address']['value'];
		}

		return $thirdParty['electronic_address']['scheme'].':'.$thirdParty['electronic_address']['value'];

	}

	protected function getSiren(array $thirdParty): ?string {

		return $thirdParty['legal_registration_identifier']['value'];

	}

	protected function getHtmlAddress(array $address): string {

		$addressString = ($address['address_line1'] ?? '')."\n";
		if(isset($address['address_line2'])) {
			$addressString .= $address['address_line2']."\n";
		}
		$addressString .= ($address['post_code'] ?? '').' '.($address['city'] ?? '');

		if(empty($address['country_code']) === FALSE) {
			$addressString .= "\n".\user\CountryLib::getByCode($address['country_code'])['name'];
		}

		return \util\TextUi::multiline($addressString);
	}

	protected function getDocumentTop(Invoicing $eInvoicing, string $dateDocument): string {

		[$logo, $legalName, $legalAddress, $siren, $vatNumber, $electronicAddress] = $this->getThirdPartyData($eInvoicing, 'seller');

		$h = '<div class="pdf-document-header">';

			$h .= '<div class="pdf-document-vendor '.($logo !== NULL ? 'pdf-document-vendor-with-logo' : '').'">';
				if($logo !== NULL) {
					$h .= '<div class="pdf-document-vendor-logo" style="background-image: url('.$logo.')"></div>';
				}
				$h .= '<div class="pdf-document-vendor-name">';
					$h .= encode($legalName).'<br/>';
				$h .= '</div>';
				$h .= '<div class="pdf-document-vendor-address">';
					$h .= $legalAddress;
				$h .= '</div>';
				if($siren) {
					$h .= '<div class="pdf-document-vendor-registration">';
						$h .= s("SIREN <u>{value}</u>", encode($siren));
					$h .= '</div>';

				}
				if($vatNumber) {
					$h .= '<div class="pdf-document-vendor-registration">';
						$h .= s("TVA intracommunautaire<br/><u>{value}</u>", encode($vatNumber));
					$h .= '</div>';
				}
				if($electronicAddress) {
					$h .= '<div class="pdf-document-vendor-registration">';
						$h .= s("Adresse de facturation électronique<br/><u>{value}</u>", encode($electronicAddress));
					$h .= '</div>';
				}
			$h .= '</div>';

			$h .= '<div class="pdf-document-top">';

				$h .= '<div class="pdf-document-structure">';

					$h .= '<h2 class="pdf-document-title">'.s("Facture").'</h2>';
					$h .= '<h3 class="pdf-document-title">'.s("Duplicata").'</h3>';
					$h .= '<div class="pdf-document-details mb-1">';
						$h .= '<div class="pdf-document-detail-label">'.s("Numéro").'</div>';
						$h .= '<div><b>'.encode($eInvoicing['number']).'</b></div>';
						$h .= $dateDocument;
					$h .= '</div>';

				$h .= '</div>';

				[, $legalName, $legalAddress, $siren, $vatNumber, $electronicAddress] = $this->getThirdPartyData($eInvoicing, 'buyer');
				$h .= '<div class="pdf-document-customer">';

					$h .= '<div class="pdf-document-customer-name">';
						$h .= encode($legalName).'<br/>';
					$h .= '</div>';

					$h .= '<div class="pdf-document-customer-address">';
						$h .= $legalAddress;
					$h .= '</div>';

					if($siren !== NULL or $vatNumber !== NULL) {
						$h .= '<br/>';
					}

					if($siren !== NULL) {
						$h .= '<div class="pdf-document-customer-registration">';
							$h .= s("SIREN <u>{value}</u>", encode($siren));
						$h .= '</div>';
					}
					if($vatNumber !== NULL) {
						$h .= '<div class="pdf-document-customer-registration">';
							$h .= s("TVA intracommunautaire <u>{value}</u>", encode($vatNumber));
						$h .= '</div>';
					}
					if($electronicAddress) {
						$h .= '<div class="pdf-document-customer-registration">';
							$h .= s("Adresse de facturation électronique<br/><u>{value}</u>", encode($electronicAddress));
						$h .= '</div>';
					}

				$h .= '</div>';
			$h .= '</div>';

		$h .= '</div>';
		$h .= '<div class="mt-1 mb-2" style="font-style: italic;">';
			$h .= s("Ce document est un duplicata de la facture électronique numéro {number} reçue le {date}.", [
				'number' => '<b>'.encode($eInvoicing['number']).'</b>',
				'date' => '<b>'.\util\DateUi::numeric($eInvoicing['date']).'</b>',
			]);
		$h .= '</div>';

		return $h;

	}

	/**
	 * TODO :
	 * - gérer la TVA d'après les débits
	 */
	protected function getDocumentBottom(Invoicing $eInvoicing): string {

		$h = '';

		$h .= '<div class="pdf-document-mentions">';
			foreach($eInvoicing['notes'] as $note) {

				preg_match('/#([A-Z]{3})# (.+)/', $note, $matches);

				if(isset($matches[2])) {

					$label = TranslationUi::notes($matches[1]);
					$message = ($matches[1] === 'BAR') ? TranslationUi::noteProcessing($matches[2]) : $matches[2];

					$h .= ($label === '' ? '' : '<b>'.encode($label).' :</b> ').$message.'<br />';

				}

			}
		$h .= '</div>';
		return $h;

	}

	protected function getItemTitle(Invoicing $e): string {

		if($e['hasVat']) {
			$taxes = '<br/>('.s("HT").')';
		} else {
			$taxes = '';
		}

		$h = '<tr>';
			$h .= '<td class="pdf-document-item-header">'.s("Désignation").'</td>';
			$h .= '<td class="pdf-document-item-header pdf-document-number">'.s("Quantité").'</td>';
			$h .= '<td class="pdf-document-item-header pdf-document-unit-price">';
				$h .= s("Prix unitaire");
				$h .= $taxes;
			$h .= '</td>';
			$h .= '<td class="pdf-document-item-header pdf-document-price">';
				$h .= s("Montant");
				$h .= $taxes;
			$h .= '</td>';
			if($e['hasVat']) {
				$h .= '<td class="pdf-document-item-header pdf-document-vat">';
					$h .= s("TVA");
				$h .= '</td>';
			}
		$h .= '</tr>';

		return $h;

	}

	public function getLineDetails(Line $eLine): array {

		$more = [];

		// C'est dans ces attributs qu'on devrait retrouver les mentions bio des articles (textuelles)
		foreach($eLine['attributes'] as $attribute) {
			$more[] = '<span><u>'.s("{name} {value}", ['name' => $attribute['name'], 'value' => encode($attribute['value'])]).'</u></span>';
		}

		return $more;

	}
	protected function getLineRows(Invoicing $eInvoicing, Line $eLine, bool $isLast): string {

		$last = ($isLast ? 'pdf-document-item-last' : '');

		$details = $this->getLineDetails($eLine);
		if($eLine['packaging'] and $eLine['packaging'] > 1) {
			$details[] = s("Colis de {value}", $eLine['packaging'].' '.new UnitUi()->getTextByCode($eLine['numberCode'], $eLine['packaging']));
		}

		$h = '<tr class="pdf-document-item '.$last.'">';
			$h .= '<td class=" pdf-document-product">';
				$h .= LineUi::getName($eInvoicing, $eLine);
				if($details) {
					$h .= '<div class="pdf-document-product-details">';
						$h .= implode(' | ', $details);
					$h .= '</div>';
				}
			$h .= '</td>';
			$h .= '<td class="pdf-document-number">';
				$h .= $eLine['number'];
			$h .= '</td>';
			$h .= '<td class="pdf-document-unit-price">';
				$h .= LineUi::getUnitPrice($eLine);
			$h .= '</td>';
			$h .= '<td class="pdf-document-price">';
				$h .= ($eLine['netPriceExcludingVat'] === NULL ? '' : \util\TextUi::money($eLine['netPriceExcludingVat']));
			$h .= '</td>';
			if($eInvoicing['hasVat']) {
				$h .= '<td class="pdf-document-vat">';
					$h .= s('{value} %', $eLine['vatRate']);
				$h .= '</td>';
			}
		$h .= '</tr>';

		return $h;

	}

	public function getFilename(Invoicing $eInvoicing): string {

		$thirdParty = InvoicingUi::getThirdPartyCounterpart($eInvoicing)->getName();

		return $eInvoicing['number'].'-'.str_replace('-', '', $eInvoicing['date'] ?? '').'-'.$thirdParty.'.pdf';

	}

}
?>
