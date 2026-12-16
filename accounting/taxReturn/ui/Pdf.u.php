<?php
namespace taxReturn;

/**
 * Le PDF de la liasse (planche de l'incrément 5, scènes pb1, pa2, pa3 et p4) : chaque feuillet de l'écran sur
 * sa page, les lignes de détail de FP et FR que le Cerfa fait détailler sur feuillet séparé, puis les
 * contrôles restants (R129). Les feuillets se lisent depuis une photo (PdfLib::getDraft()), donc
 * sans lien, sans case à renseigner ni geste.
 */
class PdfUi {

	public function getPdf(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, Deposit $eDepositShown): string {

		$url = TaxReturnUi::url($eStructure, $eFinancialYear).':pdf';

		if($eDepositShown->notEmpty()) {
			$url .= '?deposit='.$eDepositShown['id'];
		}

		return '<a href="'.$url.'" data-ajax-download data-waiter class="btn btn-outline-secondary">'.\main\DesignUi::getGestureLabel('file-pdf', s("PDF")).'</a>';

	}

	public function getTitle(\financialYear\FinancialYear $eFinancialYear, string $form): string {
		return s("Liasse {form} de l'exercice {value}", ['form' => $this->getFormNumber($form), 'value' => $eFinancialYear->getLabel()]);
	}

	public function getFilename(\financialYear\FinancialYear $eFinancialYear, string $form, Deposit $eDepositShown): string {
		// Comme les autres PDF de l'exercice (financialYear\PdfUi::getName()), et un dépôt remplacé ne porte pas le nom de celui qui le remplace
		$name = s("liasse-{form}-{startDate}-{endDate}", ['form' => $this->getFormNumber($form), 'startDate' => $eFinancialYear['startDate'], 'endDate' => $eFinancialYear['endDate']]);

		if($eDepositShown->empty()) {
			return $name.'-'.s("brouillon").'.pdf';
		}

		return $name.'-'.s("depot-{value}", $eDepositShown['depositedOn']).'.pdf';
	}

	/**
	 * L'en-tête que Puppeteer répète sur chaque page (R127). Un gabarit d'en-tête ne voit aucune feuille de
	 * style de la page et part d'une police minuscule : tout s'y écrit en ligne, tailles comprises.
	 *
	 * @param string $generatedAt L'instant où le PDF est produit, qui sur une liasse déposée s'ajoute à la date du dépôt
	 */
	public function getHeader(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $form, Deposit $eDepositShown, \Collection $cDeposit, string $generatedAt): string {

		if($eDepositShown->notEmpty()) {
			$state = new DepositUi()->getStateBadge($eFinancialYear, $eDepositShown, $cDeposit)[0];
		} else if($eFinancialYear->isClosed() === FALSE) {
			$state = s("Provisoire");
		} else {
			$state = s("Brouillon arrêté");
		}

		$meta = new \financialYear\PdfUi()->getPeriod($eStructure, $eFinancialYear).' · '.s("Liasse {form}, millésime {value}", ['form' => $this->getFormNumber($form), 'value' => TaxReturnLib::FORMS[$form]['year']]);

		$h = '<div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 1cm; width: 100%; margin: 0 1cm; padding-bottom: 2mm; border-bottom: 2px solid #1a1a1a; font-family: \'Open Sans\', sans-serif; font-size: 8px; color: #212529;">';
			$h .= '<div>';
				$h .= '<div style="font-size: 11px; font-weight: 600;">'.encode($eStructure['legalName'] ?? $eStructure['name']).'</div>';
				$h .= '<div style="color: #6c757d;">'.$meta.'</div>';
			$h .= '</div>';
			$h .= '<div style="text-align: right;">';
				$h .= '<div style="font-size: 11px; font-weight: 600;">'.$state.'</div>';
				$h .= '<div style="color: #6c757d;">'.s("Établie avec Ouvretaferme, ne vaut pas dépôt").'</div>';
				$h .= '<div style="color: #6c757d;">'.s("Généré le {value}", \util\DateUi::numeric($generatedAt, \util\DateUi::DATE_HOUR_MINUTE)).'</div>';
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le numéro de la liasse tel que le PDF le nomme : la 2065, que les tableaux de la 2033 accompagnent, ou la 2143,
	 * dont les feuillets 2144 à 2146-bis suivent la première page.
	 */
	protected function getFormNumber(string $form): string {

		return match($form) {
			TaxReturnLib::FORM_2139 => '2139',
			TaxReturnLib::FORM_2065_2033 => '2065',
			TaxReturnLib::FORM_2143 => '2143',
		};

	}

	/**
	 * Un dépôt revenu au brouillon ne vaut plus dépôt, comme un brouillon ; un dépôt remplacé a été déposé,
	 * mais une rectificative dit autre chose que lui.
	 */
	public function getWatermark(string $state): ?string {

		return match($state) {
			PdfLib::DRAFT, PdfLib::WITHDRAWN => s("Brouillon"),
			PdfLib::REPLACED => s("Remplacée"),
			PdfLib::DEPOSITED => NULL,
		};

	}

	/**
	 * @param \structure\Structure $eStructureDeclarant La personne que la liasse déclare, au nom de sa photo, que le pied
	 * nomme (DepositLib::getHeaderStructure())
	 * @param array $associates Ce que la liste des associés montre en plus d'eux (TaxReturnUi::getSheets())
	 * @param string $state L'état de PdfLib::getState(), ou DRAFT sans dépôt
	 */
	public function get(\structure\Structure $eStructure, \structure\Structure $eStructureDeclarant, \financialYear\FinancialYear $eFinancialYear, string $form, array $taxReturnData, array $associates, array $descriptions, string $state): string {

		[$uiTaxReturn, $uiControl] = match($form) {
			TaxReturnLib::FORM_2139 => [new TaxReturnUi(), new ControlUi()],
			TaxReturnLib::FORM_2065_2033 => [new Form2033Ui(), new Form2033ControlUi()],
			TaxReturnLib::FORM_2143 => [new Form2143Ui(), new Form2143ControlUi()],
		};

		$labels = $uiTaxReturn->getSheetLabels($taxReturnData);

		// Les feuillets gardent les règles de l'écran, bornées par #tax-return
		$h = '<div id="tax-return" class="tax-return-pdf">';

			// Chrome répète sur chaque page imprimée un élément en position fixe
			$watermark = $this->getWatermark($state);

			if($watermark !== NULL) {
				$h .= '<div class="tax-return-pdf-watermark">'.$watermark.'</div>';
			}

			foreach($uiTaxReturn->getPanels($eStructure, $eFinancialYear, $taxReturnData, $associates, $descriptions, FALSE, TRUE) as $key => $panel) {

				[$label, $sheet] = $labels[$key];

				$h .= '<section class="tax-return-pdf-sheet">';
					$h .= '<h2 class="tax-return-pdf-title">'.$sheet.' · '.$label.'</h2>';
					$h .= $panel;
				$h .= '</section>';

			}

			// Seule la 2139-B fait détailler des lignes sur feuillet séparé
			if($form === TaxReturnLib::FORM_2139) {
				$h .= $this->getLines($eStructure, $eFinancialYear, $taxReturnData['result']);
			}

			$controls = $uiControl->getPdf($taxReturnData['controls'], $descriptions, $state !== PdfLib::DRAFT);

			if($controls !== '') {
				$h .= '<section class="tax-return-pdf-sheet">';
					$h .= '<h2 class="tax-return-pdf-title">'.(($state === PdfLib::DRAFT) ? s("Contrôles restants") : s("Contrôles au dépôt")).'</h2>';
					$h .= $controls;
				$h .= '</section>';
			}

			$h .= \main\PdfUi::getFooter($eStructureDeclarant);

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les lignes de détail de FP et FR, que la 2139-B fait détailler sur feuillet séparé, et celles de HM,
	 * qui justifient le revenu brut social. Celles du cadre C sont déjà dans le 2139-E. Rien pour un groupe sans ligne, et pas de page si aucun n'en a.
	 */
	protected function getLines(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $result): string {

		$uiLine = new LineUi();
		$h = '';

		foreach([ResultLib::REINTEGRATIONS, ResultLib::DEDUCTIONS, ResultLib::SOCIAL_ADDITIONS] as $group) {

			if(LineUi::getShownLines($result['lines'][$group]) === []) {
				continue;
			}

			$h .= '<h3>'.$group.' · '.$uiLine->getTitle($group).'</h3>';
			$h .= $uiLine->getLines($eStructure, $eFinancialYear, $group, $result, FALSE);

		}

		if($h === '') {
			return '';
		}

		return '<section class="tax-return-pdf-sheet"><h2 class="tax-return-pdf-title">'.s("2139-B · Feuillet séparé").'</h2>'.$h.'</section>';

	}

}
?>
