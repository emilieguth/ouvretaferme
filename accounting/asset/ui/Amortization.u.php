<?php
namespace asset;

Class AmortizationUi {

	public function __construct() {
		\Asset::js('asset', 'asset.js');
		\Asset::css('asset', 'asset.css');
		\Asset::css('company', 'company.css');
		\Asset::js('main', 'stickyColumn.js');
	}

	/**
	 * Le bloc des dépréciations ne s'affiche que s'il en existe : une structure qui n'en a jamais
	 * constaté ne doit pas voir quatre colonnes vides sur un tableau déjà large. Le témoin se calcule
	 * ici, l'en-tête et le corps devant s'accorder sur le même nombre de colonnes.
	 */
	public static function showDepreciationColumns(array $amortizations): bool {

		return array_find(
			$amortizations,
			fn($amortization) => $amortization['depreciation']['endFinancialYearValue'] != 0 or $amortization['depreciation']['currentFinancialYearRecovery'] > 0
		) !== NULL;

	}

	private static function getAmortizationLine(\structure\Structure $eStructure, array $amortization, bool $showExcessColumns, bool $showFiscalNetColumn, bool $showGrossValueDiminutionColumn, bool $showDepreciationColumns = FALSE): string {

		$isTotalLine = match($amortization['economicMode']) {
			AssetElement::DEGRESSIVE, AssetElement::LINEAR, AssetElement::WITHOUT => FALSE,
			default => TRUE,
		};

		if($isTotalLine === TRUE) {

			$class = '';
			$default = NULL;

		} else {

			$class = '';
			$default = '';

		}

		if(GET('id', 'int') === $amortization['id']) {
			$class .= 'row-highlight';
		}

		if($amortization['id'] !== NULL and $amortization['id'] !== '') {

			$link = \structure\StructureUi::urlConnected('/immobilisation/'.$amortization['id'], $eStructure);
			$description = '<a href="'.$link.'">'.encode($amortization['description']).'</a>';

		} else {

			$description = encode($amortization['description']);

		}

		$h = '<tr name="asset-'.$amortization['id'].'" class="'.$class.'">';
			$h .= '<td>'.$description.'</td>';
			$h .= '<td class="text-center">';
				if($amortization['acquisitionDate'] !== NULL) {
					$h .= \util\DateUi::numeric($amortization['acquisitionDate'], \util\DateUi::DATE);
				} else if($isTotalLine === FALSE) {
					$h .= \util\TextUi::none();
				}
			$h .= '</td>';
			$h .= '<td class="text-center">';
				if($isTotalLine === FALSE) {
					// Seul le linéaire part de la mise en service (le dégressif part du mois d'acquisition) : ailleurs son absence n'est pas un manque
					$h .= ($amortization['startDate'] !== NULL) ? \util\DateUi::numeric($amortization['startDate'], \util\DateUi::DATE) : ($amortization['economicMode'] === Asset::LINEAR ? \util\TextUi::none() : '');
				}
			$h .= '</td>';

			$h .= '<td class="td-min-content">';
				if($amortization['economicMode'] and $amortization['fiscalMode']) {

					$h .= match($amortization['economicMode']) {
						Asset::LINEAR => 'L',
						Asset::DEGRESSIVE => 'D',
						Asset::WITHOUT => 'S',
						default => '',
					};
					$h .= '/';
					$h .= match($amortization['fiscalMode']) {
						Asset::LINEAR => 'L',
						Asset::DEGRESSIVE => 'D',
						Asset::WITHOUT => 'S',
						default => '',
					};
				}
			$h .= '</td>';
			$h .= '<td class="text-end">'.($amortization['economicMode'] === Asset::WITHOUT ? '' : encode($amortization['duration'])).'</td>';

			$h .= '<td class="util-unit text-end">';
				if($isTotalLine) {
					$h .= new RegisterUi()->number($amortization['valueStart'], $default, 2);
				} else if($amortization['startDate'] < $eStructure['eFinancialYear']['startDate']) {
					$h .= new RegisterUi()->number($amortization['acquisitionValue'], $default, 2);
				}
			$h .= '</td>';
			$h .= '<td class="util-unit text-end">';
				if($isTotalLine) {
					$h .= new RegisterUi()->number($amortization['valueAcquisition'], $default, 2) ;
				} else if($amortization['startDate'] >= $eStructure['eFinancialYear']['startDate']) {
					$h .= new RegisterUi()->number($amortization['acquisitionValue'], $default, 2);
				}
			$h .= '</td>';

			$h .= '<td class="util-unit text-end">';
				if(round($amortization['economic']['startFinancialYearValue'], 2) > 0) {
					$h .= new RegisterUi()->number($amortization['economic']['startFinancialYearValue'], $default, 2);
				}
			$h .= '</td>';
			$h .= '<td class="util-unit text-end">';
				if(round($amortization['economic']['currentFinancialYearAmortization'], 2) > 0) {
					$h .= new RegisterUi()->number($amortization['economic']['currentFinancialYearAmortization'], $default, 2);
				}
			$h .= '</td>';
			$h .= '<td class="util-unit text-end">';
				if(round($amortization['economic']['endFinancialYearValue'], 2) > 0) {
					$h .= new RegisterUi()->number($amortization['economic']['endFinancialYearValue'], $default, 2);
				}
			$h .= '</td>';

			if($showGrossValueDiminutionColumn) {
				$h .= '<td class="util-unit text-end">'.new RegisterUi()->number($amortization['grossValueDiminution'], $default, 2).'</td>';
			}
			if($showDepreciationColumns) {
				$h .= '<td class="util-unit text-end">'.new RegisterUi()->number($amortization['depreciation']['startFinancialYearValue'], $default, 2).'</td>';
				$h .= '<td class="util-unit text-end">'.new RegisterUi()->number($amortization['depreciation']['currentFinancialYearDepreciation'], $default, 2).'</td>';
				$h .= '<td class="util-unit text-end">'.new RegisterUi()->number($amortization['depreciation']['currentFinancialYearRecovery'], $default, 2).'</td>';
				$h .= '<td class="util-unit text-end">'.new RegisterUi()->number($amortization['depreciation']['endFinancialYearValue'], $default, 2).'</td>';
			}

			$h .= '<td class="util-unit text-end">'.(round($amortization['netFinancialValue'], 2) > 0 ? new RegisterUi()->number($amortization['netFinancialValue'], NULL, 2) : '').'</td>';

			if($showExcessColumns) {
				$h .= '<td class="util-unit text-end">'.new RegisterUi()->number($amortization['excess']['startFinancialYearValue'], $default, 2).'</td>';
				$h .= '<td class="util-unit text-end">'.new RegisterUi()->number($amortization['excess']['currentFinancialYearAmortization'], $default, 2).'</td>';
				$h .= '<td class="util-unit text-end">'.new RegisterUi()->number($amortization['excess']['currentFinancialYearRecovery'] ?? 0, $default, 2).'</td>';
				$h .= '<td class="util-unit text-end">'.new RegisterUi()->number($amortization['excess']['endFinancialYearValue'], $default, 2).'</td>';
			}

			if($showFiscalNetColumn) {
				$h .= '<td class="util-unit text-end">'.(round($amortization['fiscalNetValue'], 2) > 0 ? new RegisterUi()->number($amortization['fiscalNetValue'], NULL, 2) : '').'</td>';
			}


		$h .= '</tr>';

		return $h;
	}

	public static function addTotalLine(array &$total, array $line, \financialYear\FinancialYear $eFinancialYear): void {

		$isTotalLine = match($line['economicMode']) {
			AssetElement::LINEAR, AssetElement::WITHOUT => FALSE,
			default => TRUE,
		};

		if($isTotalLine) {
			$total['valueAcquisition'] += $line['valueAcquisition'] ?? 0;
			$total['valueStart'] += $line['valueStart'] ?? 0;
		} else if($line['startDate'] >= $eFinancialYear['startDate']) {
			$total['valueAcquisition'] += $line['acquisitionValue'];
		} else if($line['startDate'] < $eFinancialYear['startDate']) {
			$total['valueStart'] += $line['acquisitionValue'];
		}

		$total['economic']['startFinancialYearValue'] += $line['economic']['startFinancialYearValue'];
		$total['economic']['currentFinancialYearAmortization'] += $line['economic']['currentFinancialYearAmortization'];
		$total['economic']['endFinancialYearValue'] += $line['economic']['endFinancialYearValue'];
		$total['grossValueDiminution'] += $line['grossValueDiminution'];
		$total['depreciation']['startFinancialYearValue'] += $line['depreciation']['startFinancialYearValue'];
		$total['depreciation']['currentFinancialYearDepreciation'] += $line['depreciation']['currentFinancialYearDepreciation'];
		$total['depreciation']['currentFinancialYearRecovery'] += $line['depreciation']['currentFinancialYearRecovery'];
		$total['depreciation']['endFinancialYearValue'] += $line['depreciation']['endFinancialYearValue'];
		$total['netFinancialValue'] += $line['netFinancialValue'];
		$total['excess']['startFinancialYearValue'] += $line['excess']['startFinancialYearValue'];
		$total['excess']['currentFinancialYearAmortization'] += $line['excess']['currentFinancialYearAmortization'];
		$total['excess']['endFinancialYearValue'] += $line['excess']['endFinancialYearValue'];
		$total['fiscalNetValue'] += $line['fiscalNetValue'];

	}

	/**
	 * Les colonnes du document imprimé, dans l'ordre où elles s'enchaînent.
	 *
	 * Le tableau de l'écran en compte jusqu'à vingt, dont trois blocs entiers qui ne
	 * s'affichent que si la structure a des dépréciations ou des amortissements
	 * dérogatoires. Sur le papier il ne reste que ce qui relie la valeur d'origine à
	 * la valeur nette : sans les amortissements cumulés, le document imprimait
	 * 188 016 € de valeur et 96 424 € de valeur nette sans que rien n'explique
	 * l'écart, la dotation de l'exercice (38 553 €) n'en étant qu'une part.
	 * Les caractéristiques (mode, durée, dates) sont portées par le document des
	 * acquisitions, où elles sont à leur place.
	 *
	 * Sorties, dépréciations et dérogatoire ne s'ouvrent que si la structure en a :
	 * des colonnes vides sur toute la hauteur d'un document ne se lisent pas, elles
	 * se comptent. Le dérogatoire, lui, ne se résume pas à une colonne : la clôture
	 * écrit sa dotation et sa reprise au journal (68725, 78725 et 145), et un document qui les
	 * tait ne se réconcilie plus avec la balance — il porte donc son bloc entier,
	 * jusqu'à la valeur nette fiscale, comme à l'écran et dans le CSV d'archive.
	 *
	 * Quand ce bloc reste fermé, la valeur nette porte un titre double tant que les deux
	 * nets se confondent : un dossier qui réclame le net fiscal le trouve sous un titre
	 * qui le nomme. Dès qu'une ligne les sépare sans dérogatoire, comme le bien dont la
	 * durée fiscale dépasse la durée comptable ou le bien déprécié, la colonne de la
	 * valeur nette fiscale paraît seule à côté de la valeur nette comptable.
	 */
	public static function getPdfColumns(array $amortizations): array {

		$hasExcess = self::hasExcess($amortizations);
		$hasDistinctFiscalNetValue = self::hasDistinctFiscalNetValue($amortizations);

		$columns = ['value' => s("Valeur brute")];

		if(self::hasDisposal($amortizations)) {
			$columns['disposal'] = s("Sorties");
		}

		$columns['amortizationStart'] = s("Amort. antérieurs");
		$columns['amortization'] = s("Dotation de l'exercice");

		if(self::hasDisposal($amortizations)) {
			$columns['amortizationDisposal'] = s("Amort. sortis");
		}

		$columns['amortizationEnd'] = s("Amort. cumulés");

		if(self::showDepreciationColumns($amortizations)) {
			$columns['depreciation'] = s("Dépréciations");
		}

		if($hasExcess) {
			$columns['net'] = s("Valeur nette");
		} else if($hasDistinctFiscalNetValue) {
			$columns['net'] = s("Valeur nette comptable");
		} else {
			$columns['net'] = s("Valeur nette comptable et fiscale");
		}

		if($hasExcess) {
			$columns['excessStart'] = s("Dérog. antérieurs");
			$columns['excessAmortization'] = s("Dotation dérog.");
			$columns['excessRecovery'] = s("Reprise dérog.");
			$columns['excessEnd'] = s("Dérog. cumulés");
		}

		if($hasExcess or $hasDistinctFiscalNetValue) {
			$columns['fiscalNet'] = s("Valeur nette fiscale");
		}

		return $columns;

	}

	public static function hasDistinctFiscalNetValue(array $amortizations): bool {

		return array_find($amortizations, fn($amortization) => round($amortization['fiscalNetValue'], 2) !== round($amortization['netFinancialValue'], 2)) !== NULL;

	}

	public static function hasDisposal(array $amortizations): bool {

		return array_find($amortizations, fn($amortization) => $amortization['grossValueDiminution'] > 0) !== NULL;

	}

	/**
	 * Un solde de 145 sans mouvement dans l'exercice ouvre aussi le bloc : il figure
	 * au bilan, le document doit dire d'où il vient.
	 */
	public static function hasExcess(array $amortizations): bool {

		return array_find(
			$amortizations,
			fn($amortization) => $amortization['excess']['startFinancialYearValue'] != 0
				or $amortization['excess']['currentFinancialYearAmortization'] != 0
				or $amortization['excess']['currentFinancialYearRecovery'] != 0
				or $amortization['excess']['endFinancialYearValue'] != 0
		) !== NULL;

	}

	public static function getPdfTHead(array $columns): string {

		$h = '<tr>';
			$h .= '<th>'.s("Immobilisation").'</th>';
			foreach($columns as $label) {
				$h .= '<th class="text-end">'.$label.'</th>';
			}
		$h .= '</tr>';

		return $h;

	}

	/**
	 * Les immobilisations groupées par compte.
	 *
	 * Deux immobilisations qui portent le même nom dans le même compte tiennent sur
	 * une ligne, avec leur nombre : le document en imprimait six « Etude DJA » à la
	 * suite, sur des montants différents, sans que rien ne les distingue.
	 *
	 * ⚠️ Un bien sorti pendant l'exercice ne pèse plus rien au 31/12 : sa valeur
	 * brute et ses amortissements quittent le bilan avec lui, seule sa dernière
	 * dotation reste en charge. Les compter comme les autres faisait mentir le total
	 * de la valeur brute, dont on ne pouvait plus déduire la valeur nette. Les deux
	 * colonnes de sortie portent ce qui est parti, de sorte que les deux lectures du
	 * tableau restent exactes : antérieurs + dotation − amortissements sortis =
	 * cumulés, et valeur brute − cumulés − dépréciations = valeur nette.
	 */
	public static function getPdfTBody(array $amortizations, array $columns): string {

		$h = '';
		$grouped = [];

		foreach($amortizations as $amortization) {

			$account = $amortization['accountLabel'].' · '.$amortization['accountDescription'];
			$description = $amortization['description'];
			$isDisposed = ($amortization['grossValueDiminution'] > 0);

			if(isset($grouped[$account][$description]) === FALSE) {
				$grouped[$account][$description] = ['count' => 0] + self::getPdfEmptyLine();
			}

			$grouped[$account][$description]['count']++;
			$grouped[$account][$description]['value'] += $isDisposed ? 0.0 : $amortization['acquisitionValue'];
			$grouped[$account][$description]['disposal'] += $amortization['grossValueDiminution'];
			$grouped[$account][$description]['amortizationStart'] += $amortization['economic']['startFinancialYearValue'];
			$grouped[$account][$description]['amortization'] += $amortization['economic']['currentFinancialYearAmortization'];
			$grouped[$account][$description]['amortizationDisposal'] += $isDisposed ? $amortization['economic']['endFinancialYearValue'] : 0.0;
			$grouped[$account][$description]['amortizationEnd'] += $isDisposed ? 0.0 : $amortization['economic']['endFinancialYearValue'];
			$grouped[$account][$description]['depreciation'] += $amortization['depreciation']['endFinancialYearValue'];
			$grouped[$account][$description]['net'] += $amortization['netFinancialValue'];
			$grouped[$account][$description]['excessStart'] += $amortization['excess']['startFinancialYearValue'];
			$grouped[$account][$description]['excessAmortization'] += $amortization['excess']['currentFinancialYearAmortization'];
			$grouped[$account][$description]['excessRecovery'] += $amortization['excess']['currentFinancialYearRecovery'];
			$grouped[$account][$description]['excessEnd'] += $amortization['excess']['endFinancialYearValue'];
			$grouped[$account][$description]['fiscalNet'] += $amortization['fiscalNetValue'];

		}

		$total = self::getPdfEmptyLine();

		foreach($grouped as $account => $lines) {

			$accountTotal = self::getPdfEmptyLine();

			foreach($lines as $line) {
				foreach($accountTotal as $key => $value) {
					$accountTotal[$key] = $value + $line[$key];
				}
			}

			$h .= '<tr class="overview_group-total tr-bold">';
				$h .= '<td>'.encode($account).'</td>';
				$h .= self::getPdfCells($accountTotal, $columns);
			$h .= '</tr>';

			foreach($lines as $description => $line) {

				$h .= '<tr class="pdf-tr-ml-1">';
					$h .= '<td>'.encode($description).($line['count'] > 1 ? ' <span class="color-muted">'.s("({count} lignes)", ['count' => $line['count']]).'</span>' : '').'</td>';
					$h .= self::getPdfCells($line, $columns);
				$h .= '</tr>';

			}

			foreach($total as $key => $value) {
				$total[$key] = $value + $accountTotal[$key];
			}

		}

		$h .= '<tr class="overview_line tr-bold pdf-tr-title text-upper">';
			$h .= '<td>'.s("Totaux").'</td>';
			$h .= self::getPdfCells($total, $columns);
		$h .= '</tr>';

		return $h;

	}

	private static function getPdfEmptyLine(): array {

		return [
			'value' => 0.0,
			'disposal' => 0.0,
			'amortizationStart' => 0.0,
			'amortization' => 0.0,
			'amortizationDisposal' => 0.0,
			'amortizationEnd' => 0.0,
			'depreciation' => 0.0,
			'net' => 0.0,
			'excessStart' => 0.0,
			'excessAmortization' => 0.0,
			'excessRecovery' => 0.0,
			'excessEnd' => 0.0,
			'fiscalNet' => 0.0,
		];

	}

	private static function getPdfCells(array $line, array $columns): string {

		$h = '';

		foreach(array_keys($columns) as $key) {
			$h .= '<td class="text-end">'.\util\TextUi::money($line[$key], precision: 0).'</td>';
		}

		return $h;

	}

	/**
	 * Les trois chiffres qui ouvrent le document.
	 *
	 * Le cumul ignore les biens sortis pendant l'exercice, comme le tableau : c'est
	 * le même chiffre que celui de la ligne des totaux, et il doit l'être.
	 */
	public static function getPdfFigures(array $amortizations): array {

		$endValue = 0.0;
		$currentAmortization = 0.0;
		$netValue = 0.0;

		foreach($amortizations as $amortization) {
			$endValue += ($amortization['grossValueDiminution'] > 0) ? 0.0 : $amortization['economic']['endFinancialYearValue'];
			$currentAmortization += $amortization['economic']['currentFinancialYearAmortization'];
			$netValue += $amortization['netFinancialValue'];
		}

		return [
			[\util\TextUi::money($endValue, precision: 0), s("Amortissements cumulés")],
			[\util\TextUi::money($currentAmortization, precision: 0), s("Dotation de l'exercice")],
			[\util\TextUi::money($netValue, precision: 0), s("Valeur nette comptable")],
		];

	}

	public function getTBody(\structure\Structure $eStructure, array $amortizations, bool $showExcessColumns, bool $showFiscalNetColumn, bool $showDepreciationColumns = FALSE): string {

		$showGrossValueDiminutionColumn = array_find($amortizations, fn($amortization) => $amortization['grossValueDiminution'] > 0) !== NULL;

		$emptyLine = [
			'description' => '',
			'id' => '',
			'acquisitionDate' => NULL,
			'economicMode' => '',
			'fiscalMode' => '',
			'duration' => '',
			'acquisitionValue' => 0,
			// Décomposition de acquisitionValue en : valeur au début de l'exercice et valeur d'acquisition en cours d'exercice
			'valueAcquisition' => 0,
			'valueStart' => 0,
			'economic' => [
				'startFinancialYearValue' => 0,
				'currentFinancialYearAmortization' => 0,
				'endFinancialYearValue' => 0,
			],
			'grossValueDiminution' => 0,
			'depreciation' => [
				'startFinancialYearValue' => 0,
				'currentFinancialYearDepreciation' => 0,
				'currentFinancialYearRecovery' => 0,
				'endFinancialYearValue' => 0,
			],
			'netFinancialValue' => 0,
			'excess' => [
				'startFinancialYearValue' => 0,
				'currentFinancialYearAmortization' => 0,
				'endFinancialYearValue' => 0,
			],
			'fiscalNetValue' => 0,
		];
		$total = $emptyLine;
		$generalTotal = $emptyLine;
		$generalTotal['description'] = s("Totaux");

		$currentAccountLabel = NULL;

		$h = '';

		foreach($amortizations as $amortization) {

			if($currentAccountLabel !== NULL and $amortization['accountLabel'] !== $currentAccountLabel) {

				$h .= self::getAmortizationLine($eStructure, $total, $showExcessColumns, $showFiscalNetColumn, $showGrossValueDiminutionColumn, $showDepreciationColumns);
				self::addTotalLine($generalTotal, $total, $eStructure['eFinancialYear']);
				$total = $emptyLine;

			}
			$currentAccountLabel = $amortization['accountLabel'];
			$total['description'] = $amortization['accountLabel'].' '.$amortization['accountDescription'];

			$h .= self::getAmortizationLine($eStructure, $amortization, $showExcessColumns, $showFiscalNetColumn, $showGrossValueDiminutionColumn, $showDepreciationColumns);
			self::addTotalLine($total, $amortization, $eStructure['eFinancialYear']);

		}

		self::addTotalLine($generalTotal, $total, $eStructure['eFinancialYear']);
		$h .= self::getAmortizationLine($eStructure, $total, $showExcessColumns, $showFiscalNetColumn, $showGrossValueDiminutionColumn, $showDepreciationColumns);
		$h .= self::getAmortizationLine($eStructure, $generalTotal, $showExcessColumns, $showFiscalNetColumn, $showGrossValueDiminutionColumn, $showDepreciationColumns);

		return $h;
	}

	/**
	 * Les immobilisations en cours, groupées par compte comme le registre.
	 *
	 * Elles ne s'amortissent pas, mais elles figurent au bilan en 23x : ce tableau est ce à quoi le
	 * solde de ces comptes se compare. D'où les sous-totaux par compte et le total général, qu'une
	 * simple liste ne donnait pas — il fallait additionner à la main pour se rapprocher de la balance.
	 */
	public function getInProgressTable(\structure\Structure $eStructure, array $amortizations): string {

		$total = 0.0;
		$subtotal = 0.0;
		$currentAccountLabel = NULL;
		$currentAccountDescription = '';

		$subtotalLine = fn(string $accountLabel, string $accountDescription, float $amount) =>
			'<tr class="tr-bold">'
				.'<td>'.encode($accountLabel).'</td>'
				.'<td>'.encode($accountDescription).'</td>'
				.'<td></td>'
				.'<td class="text-end">'.\util\TextUi::money($amount).'</td>'
				.'<td></td>'
			.'</tr>';

		$h = '<div class="stick-sm util-overflow-sm">';

			$h .= '<table class="tr-even tr-hover">';
				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th>'.s("Numéro de compte").'</th>';
						$h .= '<th>'.s("Libellé").'</th>';
						$h .= '<th class="text-center">'.s("Date d'acquisition").'</th>';
						$h .= '<th class="text-end">'.s("Valeur brute").'</th>';
						$h .= '<th></th>';
					$h .= '</tr>';
				$h .= '</thead>';

				$h .= '<tbody>';

					foreach($amortizations as $amortization) {

						if($currentAccountLabel !== NULL and $amortization['accountLabel'] !== $currentAccountLabel) {

							$h .= $subtotalLine($currentAccountLabel, $currentAccountDescription, $subtotal);
							$subtotal = 0.0;

						}

						$currentAccountLabel = $amortization['accountLabel'];
						$currentAccountDescription = $amortization['accountDescription'];

						$subtotal += (float)$amortization['acquisitionValue'];
						$total += (float)$amortization['acquisitionValue'];

						$h .= '<tr>';
							$h .= '<td>'.encode($amortization['accountLabel']).'</td>';
							$h .= '<td>';
								$link = \structure\StructureUi::urlConnected('/immobilisation/'.$amortization['id'], $eStructure);
								$h .= '<a href="'.$link.'">'.encode($amortization['description']).'</a>';
							$h .= '</td>';
							$h .= '<td class="text-center">';
								if($amortization['acquisitionDate'] !== NULL) {
									$h .= \util\DateUi::numeric($amortization['acquisitionDate'], \util\DateUi::DATE);
								}
							$h .= '</td>';
							$h .= '<td class="text-end">'.\util\TextUi::money($amortization['acquisitionValue']).'</td>';
							$h .= '<td>';

								$items = '<a href="'.\structure\StructureUi::urlConnected('/asset/:create', $eStructure).'&assetInProgress='.$amortization['id'].'" class="dropdown-item">';
									$items .= s("Mettre en service");
								$items .= '</a>';

								if($amortization['asset']['canDelete']) {

									$items .= '<div class="dropdown-divider"></div>';
									$items .= '<a data-ajax="'.\structure\StructureUi::urlConnected('/asset/:doDelete', $eStructure).'" post-id="'.$amortization['id'].'" data-confirm="'.new AssetUi()->getDeleteConfirm($amortization['asset']).'" class="dropdown-item">';
										$items .= s("Supprimer");
									$items .= '</a>';

								}

								$h .= \main\DesignUi::getGear($items, encode($amortization['description']));

							$h .= '</td>';
						$h .= '</tr>';

					}

					if($currentAccountLabel !== NULL) {
						$h .= $subtotalLine($currentAccountLabel, $currentAccountDescription, $subtotal);
					}

					$h .= '<tr class="tr-bold">';
						$h .= '<td></td>';
						$h .= '<td>'.s("Totaux").'</td>';
						$h .= '<td></td>';
						$h .= '<td class="text-end">'.\util\TextUi::money($total).'</td>';
						$h .= '<td></td>';
					$h .= '</tr>';

				$h .= '</tbody>';

			$h .= '</table>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * La recherche du registre : un champ unique où l'on pose un compte, un mode ou un état.
	 *
	 * Mode navigation et non local, parce que le tableau porte ses sous-totaux par compte et son
	 * total général : masquer des lignes en JS laisserait des totaux qui ne correspondent plus à ce
	 * qu'on voit. Le filtre vit donc dans l'adresse, la page recalcule, et le lien partagé comme le
	 * bouton retour restent justes.
	 */
	public function getRegisterOmnibox(
		\structure\Structure $eStructure,
		string $tab,
		array $criteria,
		array $filters,
		int $count
	): string {

		return \main\OmniboxUi::getFromSearch(
			new \Search($filters),
			self::getRegisterSearchFields($criteria),
			\structure\StructureUi::urlAssets($eStructure).'?'.http_build_query(['tab' => $tab]),
			placeholder: self::getRegisterPlaceholder($criteria),
			count: p("{value} fiche", "{value} fiches", $count)
		);

	}

	/**
	 * Un critère remplace celui de sa famille, il ne s'y ajoute pas : deux comptes à la fois ne laisseraient
	 * aucune ligne.
	 *
	 * Deux libellés pour un compte : celui du déroulant, où l'intitulé est ce qui permet de choisir, et celui
	 * du jeton, où le numéro suffit à se rappeler ce qu'on a posé. Un intitulé de compte va jusqu'à
	 * quatre-vingts caractères, et le jeton ne le tronque pas : il débordait de la boîte, passait sous les
	 * boutons voisins, et sa croix de retrait sortait du cadre avec lui.
	 */
	public static function getRegisterSearchFields(array $criteria): array {

		$label = fn(string $criterion, string $value) => match($criterion) {
			'mode' => match($value) {
				Asset::LINEAR => s("Linéaire"),
				Asset::DEGRESSIVE => s("Dégressif"),
				Asset::WITHOUT => s("Sans amortissement"),
				default => $value,
			},
			'state' => match($value) {
				AmortizationLib::REGISTER_STATE_DISPOSED => s("Sortie dans l'exercice"),
				AmortizationLib::REGISTER_STATE_EXCESS => s("Avec amortissement dérogatoire"),
				AmortizationLib::REGISTER_STATE_DEPRECIATED => s("Dépréciée"),
				default => $value,
			},
			'acquired' => str_starts_with($value, AmortizationLib::REGISTER_ACQUIRED_BEFORE)
				? s("Avant {value}", mb_substr($value, mb_strlen(AmortizationLib::REGISTER_ACQUIRED_BEFORE)))
				: s("En {value}", mb_substr($value, mb_strlen(AmortizationLib::REGISTER_ACQUIRED_IN))),
		};

		$fields = [];

		foreach(self::getRegisterGroups() as $criterion => $group) {

			$values = [];
			$tokens = [];

			if($criterion === 'account') {

				foreach($criteria['account'] as $value => $description) {
					$values[(string)$value] = $value.' '.$description;
					$tokens[(string)$value] = (string)$value;
				}

			} else {

				foreach($criteria[$criterion] ?? [] as $value) {
					$values[$value] = $label($criterion, $value);
				}

			}

			$fields[] = [
				'name' => $criterion,
				'group' => $group,
				'values' => $values,
				'tokens' => $tokens,
				'chips' => in_array($criterion, ['mode', 'acquired'], TRUE),
			];

		}

		return $fields;

	}

	public static function getRegisterGroups(): array {

		return [
			'account' => s("Compte"),
			'mode' => s("Mode"),
			'state' => s("État"),
			'acquired' => s("Acquisition"),
		];

	}

	/**
	 * Le repère du champ annonce les familles que le déroulant offre vraiment, et non les trois par
	 * principe : une famille sans matière ne s'affiche pas, et promettre « état » à une structure qui
	 * n'a ni sortie, ni dérogatoire, ni dépréciation fait chercher ce qui n'existe pas.
	 *
	 * Construit sur les critères et non sur les suggestions restantes, pour que poser un jeton ne
	 * fasse pas disparaître sa famille du repère.
	 */
	public static function getRegisterPlaceholder(array $criteria): ?string {

		$available = [];

		foreach(self::getRegisterGroups() as $criterion => $group) {
			if(($criteria[$criterion] ?? []) !== []) {
				$available[] = ($available === []) ? $group : mb_strtolower($group);
			}
		}

		return ($available === []) ? NULL : implode(', ', $available).'...';

	}

	/**
	 * Ce qui remplace le tableau quand la recherche ne laisse rien.
	 *
	 * Le message ordinaire — « il n'y a aucun amortissement à afficher » — est faux dans ce cas : il
	 * y en a, ce sont les critères qui les écartent. Et sans porte de sortie, l'écran est une impasse
	 * dès que deux critères se contredisent, ce qui arrive au premier essai.
	 */
	public function getRegisterNoResult(\structure\Structure $eStructure, string $tab): string {

		$h = '<div class="util-empty">';
			$h .= s("Aucune immobilisation ne répond à cette recherche.");
			$h .= '<a href="'.\structure\StructureUi::urlAssets($eStructure).'?'.http_build_query(['tab' => $tab]).'" class="btn btn-xs btn-outline-primary ml-1">'.s("Effacer la recherche").'</a>';
		$h .= '</div>';

		return $h;

	}

	public function getRegisterEmpty(\structure\Structure $eStructure, bool $canCreate, bool $canImport): string {

		$buttons = '';

		if($canCreate) {
			$buttons .= '<a href="'.\structure\StructureUi::urlConnected('/asset/:create', $eStructure).'" class="btn btn-primary">'.s("Créer une fiche d'immobilisation").'</a>';
		}

		if($canImport) {
			$buttons .= '<a href="'.\structure\StructureUi::urlConnected('/asset/csv', $eStructure).'" class="btn btn-outline-primary">'.\Asset::icon('upload').' '.s("Importer un fichier CSV").'</a>';
		}

		$buttons .= \learning\HelpUi::getButton(\learning\HelpUi::url('immo-definition'));

		return \main\DesignUi::getBlockEmpty(
			s("Il n'y a aucune fiche d'immobilisation"),
			// Au livre des recettes, aucune dotation ne s'enregistre à la clôture
			$eStructure['eFinancialYear']->isCashReceipts() ?
				'' :
				s("Les amortissements sont calculés automatiquement à partir des fiches d'immobilisation lors de la clôture de l'exercice comptable."),
			$buttons
		);

	}

	/**
	 * Le titre de la simulation des amortissements, daté du terme de son premier exercice. L'écran et
	 * le PDF le portent tous deux : le PDF quitte l'écran et doit dire seul ce qu'il simule.
	 */
	public static function getProjectionTitle(array $projection): string {

		return s("Dotations aux amortissements pour les immobilisations en place au {date}", [
			'date' => \util\DateUi::numeric($projection['periods'][0]['endDate'], \util\DateUi::DATE)
		]);

	}

	/**
	 * Ce sur quoi la simulation repose, à l'écran comme au PDF : sans ces phrases, un tableau de
	 * dotations à venir se lit comme un engagement.
	 */
	public static function getProjectionHypotheses(array $projection): array {

		$eFinancialYearFirst = $projection['periods'][0];
		$eFinancialYearLast = $projection['periods'][array_key_last($projection['periods'])];

		$sentences = [
			s("Chaque dotation suit le plan d'amortissement de la fiche, à partir des amortissements déjà enregistrés. La simulation suppose que jusqu'en {year} aucune immobilisation n'entre ni ne sort de l'actif, qu'aucune n'est dépréciée, que les durées et les modes d'amortissement ne changent pas, que la structure ne passe pas au livre des recettes et que les exercices à venir durent douze mois.", ['year' => substr($eFinancialYearLast['endDate'], 0, 4)]),
		];

		if($eFinancialYearFirst->isClosed()) {
			$sentences[] = s("La dotation de l'exercice {value} est celle qui a été enregistrée.", $eFinancialYearFirst->getLabel());
		}

		if($projection['hasExcess']) {
			$sentences[] = s("Les amortissements dérogatoires n'y figurent pas.");
		}

		return $sentences;

	}

	/**
	 * La tête du tableau, à l'écran comme au PDF. À l'écran, seul le premier exercice dit son état,
	 * par le cadenas du sélecteur d'exercice du menu : les suivants sont tous à venir. Le PDF ne
	 * porte pas d'état.
	 */
	public static function getProjectionHead(array $projection, bool $isPdf): string {

		$h = '<tr class="tr-title">';
			$h .= '<th>'.s("Compte").'</th>';

			foreach($projection['periods'] as $index => $eFinancialYear) {

				$h .= '<th '.self::getProjectionCellAttributes($index, $isPdf).'>';
					if($isPdf === FALSE and $index === 0 and $eFinancialYear->isClosed()) {
						$h .= \Asset::icon('lock-fill').'  ';
					}
					$h .= s("Exercice {value}", $eFinancialYear->getLabel());
				$h .= '</th>';

			}

		$h .= '</tr>';

		return $h;

	}

	/**
	 * Une ligne de montants ; une dotation nulle laisse sa cellule vide, comme au registre.
	 */
	public static function getProjectionCells(array $amounts, bool $isPdf): string {

		$h = '';

		foreach($amounts as $index => $amount) {
			$h .= '<td '.self::getProjectionCellAttributes($index, $isPdf).'>'.(round($amount, 2) !== 0.0 ? \util\TextUi::money($amount) : '').'</td>';
		}

		return $h;

	}

	/**
	 * À l'écran, chaque cellule d'un exercice porte le data-tab de son onglet, que Lime.Tab sélectionne
	 * avec lui : sous 992 px, seule la colonne sélectionnée s'affiche (asset.css).
	 */
	private static function getProjectionCellAttributes(int $index, bool $isPdf): string {

		if($isPdf) {
			return 'class="text-end td-min-content"';
		}

		return 'class="text-end td-min-content'.($index === 0 ? ' selected' : '').'" data-tab="'.$index.'"';

	}

	/**
	 * Sous le nom de la fiche, ce qui explique ses montants : une sortie pendant le premier exercice,
	 * qui laisse sa dotation partielle puis plus rien, ou une mise en service après lui.
	 */
	public static function getProjectionAssetContext(Asset $eAsset, \financialYear\FinancialYear $eFinancialYearFirst): string {

		if($eAsset['endedDate'] !== NULL and $eAsset['endedDate'] <= $eFinancialYearFirst['endDate'] and $eAsset['disposalReason'] !== NULL) {
			$context = s("{reason} le {date}", ['reason' => AssetUi::getDisposalReasonLabel($eAsset, $eAsset['disposalReason']), 'date' => \util\DateUi::numeric($eAsset['endedDate'], \util\DateUi::DATE)]);
		} else if($eAsset['startDate'] > $eFinancialYearFirst['endDate']) {
			$context = s("Mise en service le {date}", ['date' => \util\DateUi::numeric($eAsset['startDate'], \util\DateUi::DATE)]);
		} else {
			return '';
		}

		return '<div class="util-annotation">'.$context.'</div>';

	}

	public function getProjection(\structure\Structure $eStructure, array $projection): string {

		$eFinancialYearFirst = $projection['periods'][0];

		$h = '<h3 class="mt-2">'.self::getProjectionTitle($projection).'</h3>';

		$h .= \main\DesignUi::getCallout('info', implode('<br/>', self::getProjectionHypotheses($projection)));

		$table = '<div class="stick-xs">';

			$table .= '<table class="tr-hover td-sticky-first">';

				$table .= '<thead class="thead-sticky">';
					$table .= self::getProjectionHead($projection, isPdf: FALSE);
				$table .= '</thead>';

				foreach($projection['accounts'] as $account) {

					$table .= '<tbody class="tbody-group tbody-group-head tbody-group-fold'.($account['isOpen'] ? ' tbody-group-open' : '').'">';
						$table .= '<tr class="tr-title">';
							$table .= '<td>';
								$table .= '<a class="tbody-group-toggle" '.attr('onclick', 'this.closest("tbody").classList.toggle("tbody-group-open")').'>';
									$table .= encode($account['accountLabel'].' '.$account['accountDescription']);
									$table .= ' '.\main\DesignUi::getCounter($account['cAsset']->count());
									$table .= \main\DesignUi::getFoldChevron();
								$table .= '</a>';
							$table .= '</td>';
							$table .= self::getProjectionCells($account['amounts'], isPdf: FALSE);
						$table .= '</tr>';
					$table .= '</tbody>';

					$table .= '<tbody class="tbody-group-sub">';

						foreach($account['cAsset'] as $eAsset) {

							$table .= '<tr class="tr-sub">';
								$table .= '<td>';
									$table .= '<a href="'.\structure\StructureUi::urlConnected('/immobilisation/'.$eAsset['id'], $eStructure).'&tab='.AssetUi::TAB_PLAN.'">'.encode($eAsset['description']).'</a>';
									$table .= self::getProjectionAssetContext($eAsset, $eFinancialYearFirst);
								$table .= '</td>';
								$table .= self::getProjectionCells($eAsset['projection'], isPdf: FALSE);
							$table .= '</tr>';

						}

					$table .= '</tbody>';

				}

				$table .= '<tbody>';
					$table .= '<tr class="tr-bold">';
						$table .= '<td>'.s("= Total des dotations").'</td>';
						$table .= self::getProjectionCells($projection['totals'], isPdf: FALSE);
					$table .= '</tr>';
				$table .= '</tbody>';

			$table .= '</table>';

		$table .= '</div>';

		$h .= self::getProjectionTabs($projection, $table);

		return $h;

	}

	/**
	 * Un onglet par exercice, qui ne paraît que sous 992 px, où le tableau ne montre qu'un exercice à la
	 * fois à côté des comptes (asset.css). Le conteneur .tabs ne porte pas d'identifiant : le rang d'un
	 * onglet compte depuis l'exercice choisi au menu, et Lime.Tab qui le retiendrait montrerait une autre
	 * année après un changement d'exercice.
	 */
	private static function getProjectionTabs(array $projection, string $table): string {

		$tabs = '';

		foreach($projection['periods'] as $index => $eFinancialYear) {
			$tabs .= \main\DesignUi::getTabItem($index, encode($eFinancialYear->getLabel()), $index === 0);
		}

		return \main\DesignUi::getPageTabs(
			$tabs,
			panels: $table,
			attributes: ['class' => 'asset-projection-tabs'],
			fold: TRUE,
		);

	}

	/**
	 * Un exercice antérieur à la reprise des fiches : le cumul repris est un bloc sans répartition
	 * par exercice, la dotation de cet exercice n'est pas dans les fiches. Un PDF garde la phrase et le titre,
	 * sans le geste qui mène à la simulation.
	 */
	public function getProjectionBeforeResume(\structure\Structure $eStructure, string $resumeDate, \financialYear\FinancialYear $eFinancialYearResume, bool $isPdf = FALSE): string {

		if($eFinancialYearResume->notEmpty()) {
			$title = s("Simulation à partir de l'exercice {value}", $eFinancialYearResume->getLabel());
		} else {
			$title = s("Simulation à partir de l'exercice qui suit la reprise");
		}

		$buttons = '';

		if($eFinancialYearResume->notEmpty() and $isPdf === FALSE) {
			$buttons = '<a href="'.\structure\StructureUi::urlFinancialYear($eFinancialYearResume, $eStructure).'/immobilisations/simulation" class="btn btn-outline-primary">'.s("Voir l'exercice {value}", $eFinancialYearResume->getLabel()).'</a>';
		}

		return \main\DesignUi::getBlockEmpty(
			$title,
			s("Vos immobilisations ont été reprises dans {siteName} au {date}. Les dotations antérieures à cette date sont dans vos écritures, mais pas dans les fiches.", ['date' => \util\DateUi::numeric($resumeDate, \util\DateUi::DATE)]),
			$buttons
		);

	}

	public function getAcquisitionEmpty(\structure\Structure $eStructure): string {

		return \main\DesignUi::getBlockEmpty($eStructure['eFinancialYear']->isCashReceipts() ? s("Aucune fiche d'immobilisation sur cette année") : s("Aucune acquisition sur cet exercice"));

	}

	public function getOperationMissingAsset(\structure\Structure $eStructure, int $nOperationMissingAsset): string {

		$values = ['number' => '<b>'.$nOperationMissingAsset.'</b>'];

		// Au livre des recettes, un achat d'investissement se lit dans l'onglet du livre qui les range, pas au livre-journal
		$h = '<div class="util-block-todo">';
			if($eStructure['eFinancialYear']->isCashReceipts()) {
				$h .= '<p>'.p("{number} achat d'investissement n'a pas encore de fiche d'immobilisation.", "{number} achats d'investissement n'ont pas encore de fiche d'immobilisation.", $nOperationMissingAsset, $values).'</p>';
				$h .= '<a href="'.\journal\CashReceiptsBookUi::url($eStructure, \journal\CashReceiptsBookLib::ASSETS).'" class="btn btn-outline-primary">'.s("Voir les achats d'investissement").'</a>';
			} else {
				$h .= '<p>'.p("{number} écriture d'immobilisation n'a pas encore de fiche d'immobilisation.", "{number} écritures d'immobilisations n'ont pas encore de fiche d'immobilisation.", $nOperationMissingAsset, $values).'</p>';
				$h .= '<a href="'.\structure\StructureUi::urlConnected('/journal/livre-journal', $eStructure).'&needsAsset=1" class="btn btn-outline-primary">';
					$h .= p("Voir l'écriture sans fiche d'immobilisation", "Voir les écritures sans fiche d'immobilisation", $nOperationMissingAsset);
				$h .= '</a>';
			}
		$h .= '</div>';

		return $h;

	}

	public function getDepreciationTable(\structure\Structure $eStructure, array $amortizations): string {

		$highlightedAssetId = GET('id', 'int');
		$dotationLabel = $eStructure['eFinancialYear']->isCashReceipts() ? s("Dotation de l'année") : s("Dotation exercice");

		$showExcessColumns = array_find($amortizations, fn($amortization) => $amortization['excess']['currentFinancialYearRecovery'] > 0 or $amortization['excess']['currentFinancialYearAmortization'] > 0) !== NULL;
		// La valeur nette fiscale paraît dès qu'une ligne la sépare de la comptable, dérogatoire ou non, comme au document
		// imprimé (`getPdfColumns()`) : sinon les deux valeurs se confondent et une seule colonne les nomme ensemble.
		$showFiscalNetColumn = ($showExcessColumns or self::hasDistinctFiscalNetValue($amortizations));
		$showDepreciationColumns = self::showDepreciationColumns($amortizations);
		$showDimValBrut = array_find($amortizations, fn($amortization) => $amortization['grossValueDiminution'] > 0) !== NULL;

		$h = '<div class="stick-sm util-overflow-frame">';

			$h .= '<table id="asset-list" class="tr-even tr-hover table-bordered td-sticky-first" '.((int)$highlightedAssetId !== 0 ? ' onrender="DepreciationList.scrollTo('.$highlightedAssetId.');"' : '').'>';

			$h .= '<thead class="thead-sticky">';
				$h .= '<tr class="tr-bold">';
					$h .= '<th colspan="5" class="text-center">'.s("Caractéristiques").'</th>';
					$h .= '<th colspan="2" class="text-center">'.s("Valeur acquisition (€)").'</th>';
					$h .= '<th colspan="3" class="text-center">'.s("Amortissements économiques (€)").'</th>';
					if($showDimValBrut) {
						$h .= '<th rowspan="2" class="text-end">'.s("Dimin. de val. brut. (€)").'</th>';
					}
					if($showDepreciationColumns) {
						$h .= '<th colspan="4" class="text-center">'.s("Dépréciations (€)").'</th>';
					}
					$h .= '<th rowspan="2" class="text-end">'.($showFiscalNetColumn ? s("VNC fin (€)") : s("VNC et VNF fin (€)")).'</th>';
					if($showExcessColumns) {
						$h .= '<th colspan="4" class="text-center">'.s("Amortissements dérogatoires (€)").'</th>';
					}
					if($showFiscalNetColumn) {
						$h .= '<th rowspan="2" class="text-end">'.s("VNF fin (€)").'</th>';
					}
				$h .= '</tr>';
				$h .= '<tr>';
					$h .= '<th class="text-center">'.s("Libellé").'</th>';
					$h .= '<th class="text-center">'.s("Date Acquisition").'</th>';
					$h .= '<th class="text-center">'.s("Date mise en service").'</th>';
					$h .= '<th class="text-center border-bottom">'.s("Mode E/F").'</th>';
					$h .= '<th class="text-end border-bottom">'.s("Durée (en mois)").'</th>';
					$h .= '<th class="text-end">'.s("Début").'</th>';
					$h .= '<th class="text-end">'.s("Acquisition<br />ou apport").'</th>';
					$h .= '<th class="text-end">'.s("Cumul antérieur").'</th>';
					$h .= '<th class="text-end">'.$dotationLabel.'</th>';
					$h .= '<th class="text-end">'.s("Cumul fin").'</th>';
					if($showDepreciationColumns) {
						$h .= '<th class="text-end">'.s("Cumul antérieur").'</th>';
						$h .= '<th class="text-end">'.$dotationLabel.'</th>';
						$h .= '<th class="text-end">'.s("Reprise exercice").'</th>';
						$h .= '<th class="text-end">'.s("Cumul fin").'</th>';
					}
					if($showExcessColumns) {
						$h .= '<th class="text-end">'.s("Cumul antérieur").'</th>';
						$h .= '<th class="text-end">'.$dotationLabel.'</th>';
						$h .= '<th class="text-end">'.s("Reprise exercice").'</th>';
						$h .= '<th class="text-end">'.s("Cumul fin").'</th>';
					}
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				$h .= $this->getTBody($eStructure, $amortizations, $showExcessColumns, $showFiscalNetColumn, $showDepreciationColumns);

			$h .= '</tbody>';

			$h .= '</table>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le registre au livre des recettes (`AmortizationLib::getCashReceiptsRegister()`) : par compte, son intertitre et
	 * son total, puis une fiche par bien, côte à côte au bureau et l'une sous l'autre au téléphone.
	 */
	public function getCashReceiptsRegister(\structure\Structure $eStructure, array $register): string {

		$highlightedAssetId = GET('id', 'int');

		$h = '<div id="asset-list"'.((int)$highlightedAssetId !== 0 ? ' onrender="DepreciationList.scrollTo('.$highlightedAssetId.');"' : '').'>';

			foreach($register['accounts'] as $account) {

				$h .= $this->getCashReceiptsTotal($account['accountLabel'].' '.$account['accountDescription'], $account['total']);

				$h .= '<div class="util-cards util-cards-2 util-cards-start mb-2">';

					foreach($account['lines'] as $line) {
						$h .= $this->getCashReceiptsRecord($eStructure, $line);
					}

				$h .= '</div>';

			}

			$h .= $this->getCashReceiptsTotal(s("Totaux"), $register['total']);

		$h .= '</div>';

		return $h;

	}

	private function getCashReceiptsRecord(\structure\Structure $eStructure, array $line): string {

		$eAsset = $line['eAsset'];

		$date = fn(?string $date) => ($date !== NULL) ? \util\DateUi::numeric($date, \util\DateUi::DATE) : \util\TextUi::none();

		$h = '<div class="util-record-main">';
			$h .= '<div class="util-record-head">';
				$h .= '<div class="util-record-identity">';
					$h .= '<h4 class="util-record-title"><a href="'.\structure\StructureUi::urlConnected('/immobilisation/'.$eAsset['id'], $eStructure).'">'.encode($eAsset['description']).'</a></h4>';
				$h .= '</div>';
			$h .= '</div>';
		$h .= '</div>';

		$h .= '<ul class="util-record-list">';
			$h .= \main\DesignUi::getRecordItem(s("Acquisition"), $date($eAsset['acquisitionDate']));
			// Seul le linéaire part de la mise en service (le dégressif part du mois d'acquisition) : absente hors linéaire, la ligne n'a pas d'objet
			if($eAsset['startDate'] !== NULL or $eAsset['economicMode'] === Asset::LINEAR) {
				$h .= \main\DesignUi::getRecordItem(s("Mise en service"), $date($eAsset['startDate']));
			}
			// Un bien sans amortissement n'a pas de durée fiscale : la ligne n'a pas d'objet
			if($eAsset['fiscalDuration'] !== NULL or $eAsset['fiscalMode'] !== Asset::WITHOUT) {
				$h .= \main\DesignUi::getRecordItem(s("Durée fiscale"), ($eAsset['fiscalDuration'] !== NULL) ? p("{value} mois", "{value} mois", $eAsset['fiscalDuration']) : \util\TextUi::none());
			}
			$h .= \main\DesignUi::getRecordItem(s("Valeur"), '<span class="util-unit">'.\util\TextUi::money($line['value']).'</span>');
			if($line['isDisposed']) {
				$h .= \main\DesignUi::getRecordItem(s("Sortie"), $this->getCashReceiptsDisposal($eAsset));
			}
		$h .= '</ul>';

		// Le nom porte la cible du défilement vers le bien que l'adresse désigne (`DepreciationList.scrollTo()`)
		return \main\DesignUi::getRecord($h, attributes: ['name' => 'asset-'.$eAsset['id']]);

	}

	/** La sortie d'un bien, comme la fiche la dit : son motif, ou son statut pour une fiche sortie avant le motif, et sa date. */
	public function getCashReceiptsDisposal(Asset $eAsset): string {

		$h = $eAsset['disposalReason'] !== NULL
			? AssetUi::getDisposalReasonLabel($eAsset, $eAsset['disposalReason'])
			: AssetUi::p('status')->values[$eAsset['status']];

		$h .= ' '.s("le {value}", \util\DateUi::numeric($eAsset['endedDate']));

		return $h;

	}

	private function getCashReceiptsTotal(string $label, float $total): string {
		return \main\DesignUi::getTitle('h3', encode($label), '<b class="util-unit">'.\util\TextUi::money($total).'</b>');
	}

	public static function p(string $property): \PropertyDescriber {

		$d = \journal\Operation::model()->describer($property, [
			'asset' => s("Immobilisation"),
			'amount' => s("Montant HT"),
			'type' => s("Type d'amortissement"),
			'date' => s("Date"),
			'financialYear' => s("Exercice comptable"),
		]);

		switch($property) {

			case 'type':
				$d->values = [
					Amortization::EXCESS => s("Dérogatoire"),
					Amortization::ECONOMIC => s("Économique"),
				];
				break;

		}

		return $d;

	}
}

?>
