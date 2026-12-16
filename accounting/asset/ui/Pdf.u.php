<?php
namespace asset;

class PdfUi {

	/**
	 * L'en-tête et le bloc de la structure, tels que la charte les pose.
	 */
	private static function getChrome(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $type, ?string $title = NULL, ?string $period = NULL): string {

		$libPdf = new \financialYear\PdfUi();

		$h = \main\PdfUi::getHeader();

		$h .= \main\PdfUi::getStructure(
			$eStructure,
			$title ?? $libPdf->getTitle($type, $eFinancialYear->isClosed() === FALSE),
			$period ?? $libPdf->getPeriod($eStructure, $eFinancialYear)
		);

		return $h;

	}

	/**
	 * Sans pagination : le `footerTemplate` de Puppeteer la pose déjà sur chaque page.
	 */
	private static function getFooter(\structure\Structure $eStructure): string {

		return \main\PdfUi::getFooter(
			$eStructure,
			note: s("Document établi le {date}, non attesté par un expert-comptable.", ['date' => \util\DateUi::numeric(\Clock::date(), \util\DateUi::DATE)])
		);

	}

	public function getAcquisitions(
		\structure\Structure $eStructure,
		\Collection $cAsset,
		\Collection $cAssetGrant,
	): string {

		$eFinancialYear = $eStructure['eFinancialYear'];

		$h = self::getChrome($eStructure, $eFinancialYear, \financialYear\DocumentLib::ASSET_ACQUISITION);

		// Le nom du bloc se pose au-dessus du tableau, comme sur le document des
		// amortissements : dans le `<thead>`, il se répétait en haut de chaque page,
		// serré sur neuf colonnes et centré, sans ressembler à aucun autre titre.
		if($cAsset->notEmpty()) {

			$h .= '<div class="pdf-facing-side">'.s("Immobilisations").'</div>';

			$h .= '<table class="pdf-table-bordered">';

				$h .= '<thead>';
					$h .= new RegisterUi()->getTHead(TRUE);
				$h .= '</thead>';

				$h .= '<tbody>';
					$h .= new RegisterUi()->getPdfTBody($eStructure, $cAsset, 'asset');
				$h .= '</tbody>';

			$h .= '</table>';

		}

		if($cAssetGrant->notEmpty()) {

			$h .= '<div class="pdf-facing-side">'.s("Subventions").'</div>';

			$h .= '<table class="pdf-table-bordered">';

				$h .= '<thead>';
					$h .= new RegisterUi()->getTHead(TRUE);
				$h .= '</thead>';

				$h .= '<tbody>';
					$h .= new RegisterUi()->getPdfTBody($eStructure, $cAssetGrant, 'grant');
				$h .= '</tbody>';

			$h .= '</table>';

		}

		$h .= self::getFooter($eStructure);

		return $h;

	}

	/**
	 * @param array $inProgressAmortizations Les immobilisations en cours. Elles ne s'amortissent pas,
	 *        mais elles figurent au bilan en 23x : un état qui les tait ne se rapproche plus de
	 *        l'actif. Le tableau du cabinet les porte, groupées par compte comme les autres.
	 */
	public function getAmortizations(
		\structure\Structure $eStructure,
		array $assetAmortizations,
		array $grantAmortizations,
		array $inProgressAmortizations = [],
	): string {

		$eFinancialYear = $eStructure['eFinancialYear'];

		$h = self::getChrome($eStructure, $eFinancialYear, \financialYear\DocumentLib::ASSET_AMORTIZATION);

		// Les colonnes se décident sur les deux tableaux à la fois : deux en-têtes
		// différents dans un même document se lisent comme deux documents.
		$columns = AmortizationUi::getPdfColumns(array_merge($assetAmortizations, $grantAmortizations, $inProgressAmortizations));

		// Les en-cours entrent dans les chiffres de tête : ils sont à l'actif au même titre, et la
		// valeur nette annoncée doit être celle du bilan, sinon elle ne sert à rien. Leurs colonnes
		// d'amortissement valant zéro, seule la valeur nette bouge. Les subventions restent dehors :
		// elles vivent au passif, en 13x.
		if(count($assetAmortizations) > 0 or count($inProgressAmortizations) > 0) {

			$h .= \main\PdfUi::getFigures(AmortizationUi::getPdfFigures(array_merge($assetAmortizations, $inProgressAmortizations)));

		}

		if(count($assetAmortizations) > 0) {

			$h .= '<div class="pdf-facing-side">'.s("Immobilisations").'</div>';

			$h .= self::getAmortizationTable($assetAmortizations, $columns);

		}

		if(count($grantAmortizations) > 0) {

			$h .= '<div class="pdf-facing-side">'.s("Subventions").'</div>';

			$h .= self::getAmortizationTable($grantAmortizations, $columns);

		}

		// Un bloc à part plutôt qu'une section du premier tableau : le total des immobilisations se
		// rapproche des comptes 2xx hors 23x, et y verser les en-cours changerait le nombre auquel on
		// compare. Le tableau du cabinet les fond dans un total unique ; OTF les tient séparés à
		// l'écran comme au document.
		if(count($inProgressAmortizations) > 0) {

			$h .= '<div class="pdf-facing-side">'.s("Immobilisations en cours").'</div>';

			$h .= self::getAmortizationTable($inProgressAmortizations, $columns);

		}

		// La colonne des sorties n'existe que sur les documents qui en portent : sans
		// cette phrase, une valeur brute et des amortissements cumulés tombés à zéro
		// sur une ligne qui affiche pourtant une dotation se lisent comme une erreur.
		if(AmortizationUi::hasDisposal($assetAmortizations) or AmortizationUi::hasDisposal($grantAmortizations)) {

			$h .= '<div class="pdf-note">'.s("Un bien sorti pendant l'exercice figure pour mémoire : sa valeur brute et ses amortissements quittent le bilan à la sortie, seule la dotation de l'exercice reste en charge.").'</div>';

		}

		// Le pied manquait : le document sortait sans mention d'édition ni nom de structure.
		$h .= self::getFooter($eStructure);

		return $h;

	}

	/**
	 * Le registre au livre des recettes (`AmortizationLib::getCashReceiptsRegister()`), qui se nomme d'après l'année
	 * comme le livre lui-même : le type de document sert aussi aux exercices, et son titre parle d'amortissements.
	 */
	public function getCashReceiptsRegister(\structure\Structure $eStructure, array $register): string {

		$eFinancialYear = $eStructure['eFinancialYear'];

		$title = $eFinancialYear->isClosed()
			? s("Registre des immobilisations {value}", $eFinancialYear->getLabel())
			: s("Registre provisoire des immobilisations {value}", $eFinancialYear->getLabel());

		$period = implode(' · ', [
			s("Année {value}", $eFinancialYear->getLabel()),
			s("du {from} au {to}", ['from' => \util\DateUi::numeric($eFinancialYear['startDate'], \util\DateUi::DATE), 'to' => \util\DateUi::numeric($eFinancialYear['endDate'], \util\DateUi::DATE)]),
		]);

		$h = self::getChrome($eStructure, $eFinancialYear, \financialYear\DocumentLib::ASSET_AMORTIZATION, $title, $period);

		$h .= \main\PdfUi::getFigures([
			[\util\TextUi::money($register['total'], precision: 0), s("Valeur d'acquisition des immobilisations")],
		]);

		$h .= '<table class="pdf-table-bordered pdf-table-compact">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Immobilisation").'</th>';
					$h .= '<th class="text-center">'.s("Date d'acquisition").'</th>';
					$h .= '<th class="text-center">'.s("Date de mise en service").'</th>';
					$h .= '<th class="text-end">'.s("Durée fiscale (en mois)").'</th>';
					$h .= '<th class="text-end">'.s("Valeur d'acquisition").'</th>';
					if($register['hasDisposal']) {
						$h .= '<th>'.s("Sortie").'</th>';
					}
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				foreach($register['accounts'] as $account) {

					$h .= self::getCashReceiptsTotalLine($account['accountLabel'].' · '.$account['accountDescription'], $account['total'], $register['hasDisposal']);

					foreach($account['lines'] as $line) {

						$eAsset = $line['eAsset'];

						$h .= '<tr class="pdf-tr-ml-1">';
							$h .= '<td>'.encode($eAsset['description']).'</td>';
							$h .= '<td class="text-center">'.($eAsset['acquisitionDate'] !== NULL ? \util\DateUi::numeric($eAsset['acquisitionDate'], \util\DateUi::DATE) : \util\TextUi::none()).'</td>';
							// Seul le linéaire part de la mise en service (le dégressif part du mois d'acquisition) : ailleurs son absence n'est pas un manque
							$h .= '<td class="text-center">'.($eAsset['startDate'] !== NULL ? \util\DateUi::numeric($eAsset['startDate'], \util\DateUi::DATE) : ($eAsset['economicMode'] === Asset::LINEAR ? \util\TextUi::none() : '')).'</td>';
							$h .= '<td class="text-end">'.($eAsset['fiscalDuration'] !== NULL ? encode($eAsset['fiscalDuration']) : ($eAsset['fiscalMode'] === Asset::WITHOUT ? '' : \util\TextUi::none())).'</td>';
							$h .= '<td class="text-end">'.\util\TextUi::money($line['value']).'</td>';
							if($register['hasDisposal']) {
								$h .= '<td>'.($line['isDisposed'] ? new AmortizationUi()->getCashReceiptsDisposal($eAsset) : '').'</td>';
							}
						$h .= '</tr>';

					}

				}

				$h .= self::getCashReceiptsTotalLine(s("Totaux"), $register['total'], $register['hasDisposal']);

			$h .= '</tbody>';

		$h .= '</table>';

		$h .= self::getFooter($eStructure);

		return $h;

	}

	private static function getCashReceiptsTotalLine(string $label, float $total, bool $hasDisposal): string {

		$h = '<tr class="overview_group-total tr-bold">';
			$h .= '<td colspan="4">'.encode($label).'</td>';
			$h .= '<td class="text-end">'.\util\TextUi::money($total).'</td>';
			if($hasDisposal) {
				$h .= '<td></td>';
			}
		$h .= '</tr>';

		return $h;

	}

	/**
	 * La simulation remise à un tiers : le titre daté et les hypothèses l'accompagnent, et le
	 * tableau se lit déplié, compte puis fiches.
	 */
	public function getProjection(\structure\Structure $eStructure, array $projection): string {

		$eFinancialYear = $eStructure['eFinancialYear'];

		$h = self::getChrome($eStructure, $eFinancialYear, \financialYear\DocumentLib::ASSET_PROJECTION);

		$h .= '<div class="pdf-facing-side">'.AmortizationUi::getProjectionTitle($projection).'</div>';

		$h .= '<table class="pdf-table-bordered pdf-table-compact">';

			$h .= '<thead>';
				$h .= AmortizationUi::getProjectionHead($projection, isPdf: TRUE);
			$h .= '</thead>';

			$h .= '<tbody>';

				foreach($projection['accounts'] as $account) {

					$h .= '<tr class="tr-bold">';
						$h .= '<td>'.encode($account['accountLabel'].' '.$account['accountDescription']).'</td>';
						$h .= AmortizationUi::getProjectionCells($account['amounts'], isPdf: TRUE);
					$h .= '</tr>';

					foreach($account['cAsset'] as $eAsset) {

						$h .= '<tr class="pdf-tr-ml-1">';
							$h .= '<td>'.encode($eAsset['description']).AmortizationUi::getProjectionAssetContext($eAsset, $eFinancialYear).'</td>';
							$h .= AmortizationUi::getProjectionCells($eAsset['projection'], isPdf: TRUE);
						$h .= '</tr>';

					}

				}

				$h .= '<tr class="overview_line tr-bold pdf-tr-title text-upper">';
					$h .= '<td>'.s("= Total des dotations").'</td>';
					$h .= AmortizationUi::getProjectionCells($projection['totals'], isPdf: TRUE);
				$h .= '</tr>';

			$h .= '</tbody>';

		$h .= '</table>';

		foreach(AmortizationUi::getProjectionHypotheses($projection) as $sentence) {
			$h .= '<div class="pdf-note">'.$sentence.'</div>';
		}

		$h .= self::getFooter($eStructure);

		return $h;

	}

	private static function getAmortizationTable(array $amortizations, array $columns): string {

		$h = '<table class="pdf-table-bordered pdf-table-compact">';

			$h .= '<thead>';
				$h .= AmortizationUi::getPdfTHead($columns);
			$h .= '</thead>';

			$h .= '<tbody>';
				$h .= AmortizationUi::getPdfTBody($amortizations, $columns);
			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

}
