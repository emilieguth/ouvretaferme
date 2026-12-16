<?php
namespace taxReturn;

/**
 * Le 2139-Bis de la liasse fiscale (incrément 2), selon la planche validée le 25/09/2026 :
 * le cadre D aux huit colonnes du papier (2A), les cessions à classer sur une cellule fusionnée (4B),
 * la compensation dans le tableau (5A), le détail d'un classement posé comme une opération (6B).
 */
class FixedAssetUi {

	public static function urlDetailFixedAsset(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $accountLabel): string {
		return TaxReturnUi::url($eStructure, $eFinancialYear).':detailFixedAsset?account='.$accountLabel;
	}

	public static function urlDetailDisposal(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $disposal): string {
		return TaxReturnUi::url($eStructure, $eFinancialYear).':detailDisposal?type='.$disposal['type'].'&id='.$disposal[$disposal['type']];
	}

	/**
	 * Le lien d'une ligne du cadre E : le détail de son classement, ou la fiche du titre pour une ligne de provision,
	 * qui ne se classe pas.
	 */
	public static function urlDisposal(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $disposal): string {

		return match($disposal['type']) {
			'provision' => \structure\StructureUi::urlConnected('/immobilisation/'.$disposal['asset'], $eStructure),
			'asset', 'operation', 'title' => self::urlDetailDisposal($eStructure, $eFinancialYear, $disposal),
		};

	}

	/**
	 * Le registre ouvert sur l'onglet qui montre la fiche d'un bien cédé, une fois créée.
	 */
	public static function urlRegister(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): string {
		return \structure\StructureUi::urlFinancialYear($eFinancialYear, $eStructure).'/immobilisations?tab=asset';
	}

	/**
	 * Le cadre D (R31 à R34). Les colonnes 2, 4 et 6 restent vides, et une seule des colonnes 3 et 5
	 * est remplie : la note sous le titre dit laquelle.
	 */
	public function getFixedAssets(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $fixedAssets, array $descriptions): string {

		$uiTaxReturn = new TaxReturnUi();

		$header = '<h3>'.s("Cadre D · Immobilisations et amortissements").'</h3>';

		if($fixedAssets['rows'] === []) {
			return '<div id="tax-return-fixed-assets">'.$uiTaxReturn->getForm($header.$this->getEmpty(s("Pas d'immobilisation à la fin de l'exercice"))).'</div>';
		}

		$header .= \main\DesignUi::getCallout('info', match($fixedAssets['column']) {
			5 => s("La structure est redevable de la TVA au {value}, la valeur hors TVA est donc en colonne 5 et la colonne 3 reste vide.", \util\DateUi::numeric($eFinancialYear['startDate'], \util\DateUi::DATE)),
			3 => s("La structure n'est pas redevable de la TVA au {value}, le prix TVA comprise est donc en colonne 3 et la colonne 5 reste vide.", \util\DateUi::numeric($eFinancialYear['startDate'], \util\DateUi::DATE)),
		});

		$h = '<table class="vat-cerfa tax-return-amounts">';

			$h .= '<thead>';
				$h .= '<tr>';
					foreach([
						s("Nature des immobilisations"),
						s("Date d'acquisition ou de mise en service"),
						s("Prix total payé TVA comprise (€)"),
						s("Montant de la TVA déductible (€)"),
						s("Valeur hors TVA déductible (€)"),
						s("Taux d'amortissement"),
					] as $label) {
						$h .= '<th rowspan="2" class="vat-cerfa-title text-center">'.$label.'</th>';
					}
					$h .= '<th colspan="2" class="vat-cerfa-title text-center">'.s("Montant des amortissements").'</th>';
				$h .= '</tr>';
				$h .= '<tr>';
					$h .= '<th class="vat-cerfa-title text-center">'.s("Antérieurs (€)").'</th>';
					$h .= '<th class="vat-cerfa-title text-center">'.s("De l'exercice (€)").'</th>';
				$h .= '</tr>';
				$h .= $this->getColumns(1, 8);
			$h .= '</thead>';

			foreach($fixedAssets['rows'] as $accountLabel => $row) {

				$accountLabel = (string)$accountLabel;

				$h .= '<tr>';
					$label = $accountLabel.' '.encode($descriptions[$accountLabel]);
					$h .= '<td class="tax-return-nature">'.(TaxReturnUi::isPhoto($eFinancialYear) ? $label : '<a href="'.self::urlDetailFixedAsset($eStructure, $eFinancialYear, $accountLabel).'">'.$label.'</a>').'</td>';
					$h .= $this->getFixedAssetCells($eFinancialYear, $accountLabel, $fixedAssets['column'], $row['cases']);
				$h .= '</tr>';

			}

			// Le total ne porte que les colonnes 5 à 8, et son libellé tient la colonne de la nature comme au cadre E,
			// là où l'imprimé l'écrit dans la case de la colonne 4 (e11, revu par l'arbitrage du 15/10/2026)
			$h .= '<tr class="tr-bold" id="tax-return-fixed-assets-total">';
				$h .= '<td class="tax-return-nature">'.s("Total").'</td>';
				$h .= '<td class="vat-cerfa-input"></td>';
				$h .= '<td class="vat-cerfa-input"></td>';
				$h .= '<td class="vat-cerfa-input"></td>';
				$h .= $this->getFixedAssetCells($eFinancialYear, 'total', $fixedAssets['column'], $fixedAssets['cases'], from: 5);
			$h .= '</tr>';

		$h .= '</table>';

		return '<div id="tax-return-fixed-assets">'.$uiTaxReturn->getForm($header, $h).'</div>';

	}

	/**
	 * La rangée des numéros de colonne, sous les titres comme sur le formulaire de l'État : le premier
	 * s'aligne sur la nature, les autres se centrent sur leur colonne.
	 */
	protected function getColumns(int $first, int $last): string {

		$h = '<tr class="tax-return-columns">';
			foreach(range($first, $last) as $column) {
				$h .= '<th class="vat-cerfa-title'.($column === $first ? '' : ' text-center').'"><span class="color-muted">'.$column.'</span></th>';
			}
		$h .= '</tr>';

		return $h;

	}

	protected function getFixedAssetCells(\financialYear\FinancialYear $eFinancialYear, string $row, int $column, array $cases, int $from = 2): string {

		$uiTaxReturn = new TaxReturnUi();

		$cells = [
			2 => '',
			3 => ($column === 3 and $cases['gross'] !== NULL) ? $uiTaxReturn->getCase($cases['gross']) : '',
			4 => '',
			5 => ($column === 5 and $cases['gross'] !== NULL) ? $uiTaxReturn->getCase($cases['gross']) : '',
			6 => '',
			7 => ($cases['previous'] === NULL) ? '' : $uiTaxReturn->getCase($cases['previous']),
			8 => ($cases['dotation'] === NULL) ? '' : $uiTaxReturn->getCase($cases['dotation']),
		];

		$h = '';

		foreach(array_filter($cells, fn($cell) => $cell >= $from, ARRAY_FILTER_USE_KEY) as $cell => $value) {
			$h .= '<td class="vat-cerfa-input text-end">'.$value.$this->getToday($eFinancialYear, 'fixedAssets', $row, $cell).'</td>';
		}

		return $h;

	}

	protected function getToday(\financialYear\FinancialYear $eFinancialYear, string $section, string $row, int $column): string {
		return TaxReturnUi::getTodayRow($eFinancialYear, $section, $row, (string)$column, fn(int $value) => new TaxReturnUi()->getCaseOrZero($value));
	}

	/**
	 * Le cadre E (R37 à R43) : une ligne par cession, dans l'ordre des dates. Une cession que la
	 * liasse ne sait pas classer porte « À classer » sur les colonnes 12 à 15, et sa raison.
	 */
	public function getDisposals(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $disposals, array $totals): string {

		$uiTaxReturn = new TaxReturnUi();

		// Une photo ne se saisit plus : ni lien, ni marque à renseigner, ni pastille, la raison s'écrit en texte
		$isPhoto = TaxReturnUi::isPhoto($eFinancialYear);

		$header = '<h3 class="mt-2">'.s("Cadre E · Plus-values et moins-values").'</h3>';

		if($disposals === []) {
			return '<div id="tax-return-disposals">'.$uiTaxReturn->getForm($header.$this->getEmpty(s("Pas de cession dans l'exercice"))).'</div>';
		}

		$h = '<table class="vat-cerfa tax-return-amounts">';

			$h .= '<thead>';
				$h .= '<tr>';
					foreach([
						s("Nature des immobilisations"),
						s("Date de cession"),
						s("Prix de cession (€)"),
						s("Plus-values à court terme (€)"),
						s("Plus-values à long terme (€)"),
						s("Moins-values à court terme (€)"),
						s("Moins-values à long terme (€)"),
					] as $label) {
						$h .= '<th class="vat-cerfa-title text-center">'.$label.'</th>';
					}
				$h .= '</tr>';
				$h .= $this->getColumns(9, 15);
			$h .= '</thead>';

			foreach($disposals as $disposal) {

				$nature = match($disposal['type']) {
					'asset', 'provision' => $disposal['accountLabel'].' '.encode($disposal['description']),
					'operation', 'title' => encode($disposal['description']),
				};

				if(
					$disposal['type'] === 'asset' and
					$disposal['lossDate'] !== NULL
				) {
					$nature .= '<br><span class="util-annotation">'.s("Indemnité du sinistre du {value}", \util\DateUi::numeric($disposal['lossDate'], \util\DateUi::DATE)).'</span>';
				} else if(
					$disposal['type'] === 'asset' and
					$disposal['isIndemnityAfter']
				) {
					$nature .= '<br><span class="util-annotation">'.s("Sinistre indemnisé après l'exercice").'</span>';
				} else if($disposal['type'] === 'provision') {
					$nature .= '<br><span class="util-annotation">'.$this->getProvisionLabel($disposal).'</span>';
				}

				$h .= '<tr>';
					$h .= '<td class="tax-return-nature">'.($isPhoto ? $nature : '<a href="'.self::urlDisposal($eStructure, $eFinancialYear, $disposal).'">'.$nature.'</a>').'</td>';
					$h .= '<td class="vat-cerfa-input">'.\util\DateUi::numeric($disposal['date'], \util\DateUi::DATE).'</td>';

					$row = $disposal['type'].'-'.$disposal[$disposal['type']];

					// Une provision n'a pas de prix : rien à renseigner en colonne 11
					if($disposal['type'] === 'provision') {
						$h .= '<td class="vat-cerfa-input"></td>';
					} else if($disposal['price'] === NULL) {
						$h .= '<td class="vat-cerfa-input text-end">'.($isPhoto ? '' : '<span class="util-not-auto">11</span>').$this->getToday($eFinancialYear, 'disposals', $row, 11).'</td>';
					} else {
						$h .= '<td class="vat-cerfa-input text-end">'.$uiTaxReturn->getCase((int)round($disposal['price'])).$this->getToday($eFinancialYear, 'disposals', $row, 11).'</td>';
					}

					if($disposal['isClassified']) {
						foreach($disposal['cases'] as $key => $case) {
							$h .= '<td class="vat-cerfa-input text-end">'.$uiTaxReturn->getCase($case).$this->getToday($eFinancialYear, 'disposals', $row, FixedAssetLib::COLUMNS[$key]).'</td>';
						}
					} else {
						$h .= '<td colspan="4" class="vat-cerfa-input">';
							$reason = $this->getReason($disposal);

							if($isPhoto) {
								$h .= s("À classer, {reason}", ['reason' => $reason]);
							} else {
								$h .= '<div class="flex-buttons">';
									$h .= '<span class="util-not-auto">'.s("À classer").'</span>';
									$h .= '<span class="color-muted">'.$reason.'</span>';
								$h .= '</div>';
							}
						$h .= '</td>';
					}
				$h .= '</tr>';

			}

			$h .= '<tr class="tr-bold">';
				$h .= '<td class="tax-return-nature">'.s("Total").'</td>';
				$h .= '<td class="vat-cerfa-input"></td>';
				$h .= '<td class="vat-cerfa-input text-end">'.$uiTaxReturn->getCase($totals['price']).$this->getToday($eFinancialYear, 'disposals', 'total', 11).'</td>';
				foreach($totals['cases'] as $key => $case) {
					$h .= '<td class="vat-cerfa-input text-end">'.$uiTaxReturn->getCase($case).$this->getToday($eFinancialYear, 'disposals', 'total', FixedAssetLib::COLUMNS[$key]).'</td>';
				}
			$h .= '</tr>';

			if($totals['classified'] > 0) {
				$h .= $this->getCompensation($totals);
			}

		$h .= '</table>';

		$footer = '';

		if(
			$totals['classified'] > 0 and
			$totals['toClassify'] > 0
		) {
			$footer .= \main\DesignUi::getCallout('info', p("Sans la cession à classer.", "Sans les {value} cessions à classer.", $totals['toClassify']), 'mt-1');
		}

		return '<div id="tax-return-disposals">'.$uiTaxReturn->getForm($header, $h, $footer).'</div>';

	}

	/** Le mouvement d'une ligne de provision, sous la fiche du titre. */
	public function getProvisionLabel(array $disposal): string {

		return match($disposal['way']) {
			FixedAssetLib::PROVISION_DOTATION => s("Dotation à la provision"),
			FixedAssetLib::PROVISION_RECOVERY, FixedAssetLib::PROVISION_DISPOSAL => s("Reprise de provision"),
		};

	}

	/**
	 * Ce qui manque à la fiche d'une cession à classer. Une fiche peut manquer de plusieurs choses à la fois : la
	 * ligne nomme la première dans l'ordre du détail (getDetailClassification()), pour que les deux disent la même.
	 */
	/**
	 * Ce qui manque à une cession pour se classer, en minuscule, à la suite de « À classer ».
	 */
	public function getReason(array $disposal): string {

		return match($disposal['type']) {
			'asset' => $this->getReasonAsset($disposal),
			'operation' => s("aucune fiche au registre"),
			'title' => match($disposal['reason']) {
				FixedAssetLib::TITLE_ENTRY_MISSING => s("date d'acquisition à saisir"),
				FixedAssetLib::TITLE_NET_VALUE_MISSING => s("aucune valeur comptable en 6671 ce jour-là"),
				FixedAssetLib::TITLE_AMBIGUOUS => s("plusieurs cessions de titres le même jour"),
				FixedAssetLib::TITLE_PRODUCT_UNREAD => s("prix de cession à chercher au compte 767"),
			},
		};

	}

	protected function getReasonAsset(array $disposal): string {

		if($disposal['isLossChargeMissing']) {
			return s("valeur nette absente de l'écriture de sortie");
		} else if($disposal['isReputedDurationMissing']) {
			return s("durée fiscale absente de la fiche");
		} else if($disposal['price'] === NULL) {
			return s("prix de cession absent de la fiche");
		} else {
			return s("date d'acquisition et date de mise en service absentes de la fiche");
		}

	}

	/**
	 * La compensation que demande la notice sous le total (R42), pour information : la liasse ne la
	 * reporte nulle part, c'est l'incrément 3. Chaque nette se place sous la colonne de son sens.
	 */
	protected function getCompensation(array $totals): string {

		$uiTaxReturn = new TaxReturnUi();

		$h = '';

		foreach([
			'short' => [FixedAssetLib::SHORT_GAIN, FixedAssetLib::SHORT_LOSS],
			'long' => [FixedAssetLib::LONG_GAIN, FixedAssetLib::LONG_LOSS],
		] as $term => [$gain, $loss]) {

			$net = $totals[$term];

			if($net === 0) {
				continue;
			}

			$column = ($net > 0) ? $gain : $loss;

			[$label, $destination] = match($column) {
				FixedAssetLib::SHORT_GAIN => [s("Plus-value nette à court terme, pour information"), s("Au bénéfice, ou en FR si elle est étalée sur trois ans")],
				FixedAssetLib::SHORT_LOSS => [s("Moins-value nette à court terme, pour information"), s("À la ligne FH de la 2139-B")],
				FixedAssetLib::LONG_GAIN => [s("Plus-value nette à long terme, pour information"), s("Au cadre B § 7 de la 2139")],
				FixedAssetLib::LONG_LOSS => [s("Moins-value nette à long terme, pour information"), s("Déductible des plus-values nettes à long terme des dix exercices suivants")],
			};

			$h .= '<tr>';
				$h .= '<td colspan="3" class="tax-return-nature">'.$label.'<br><span class="util-annotation">'.$destination.'</span></td>';
				foreach(array_keys(FixedAssetLib::COLUMNS) as $key) {
					$h .= '<td class="vat-cerfa-input'.($key === $column ? ' text-end' : '').'">'.($key === $column ? $uiTaxReturn->getCase(abs($net)) : '').'</td>';
				}
			$h .= '</tr>';

		}

		return $h;

	}

	// e11 : le 2139-Bis n'a pas de case « Néant », un cadre vide se laisse vide
	protected function getEmpty(string $title): string {

		return \main\DesignUi::getBlockEmpty($title);

	}

	/**
	 * Le détail d'une ligne du cadre D (R51) : les comptes de la ligne comme le détail d'une case,
	 * puis les colonnes qu'ils remplissent, puis les fiches du registre sur ses comptes d'actif. Une
	 * ligne de classe (e12) en porte plusieurs, celle d'un 281 nu aucun.
	 */
	public function getDetailFixedAsset(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $accountLabel, array $row, int $column, array $balances, array $descriptions, \Collection $cAsset): \Panel {

		$uiTaxReturn = new TaxReturnUi();

		$h = '<p>';
			$h .= '<span class="badge badge-reference">'.$accountLabel.'</span> ';
			$h .= s("2139-Bis, cadre D, exercice {value}", $eFinancialYear->getLabel()).' · '.p("{value} compte", "{value} comptes", count($balances));
		$h .= '</p>';

		$h .= '<table class="tr-even">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th rowspan="2" class="td-vertical-align-middle td-min-content">'.s("Compte").'</th>';
					$h .= '<th rowspan="2" class="td-vertical-align-middle">'.s("Libellé").'</th>';
					$h .= '<th colspan="2" class="text-center">'.s("Solde").'</th>';
				$h .= '</tr>';
				$h .= '<tr>';
					$h .= '<th class="text-end">'.s("Débit").'</th>';
					$h .= '<th class="text-end">'.s("Crédit").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				foreach($balances as $label => $balance) {

					$label = (string)$label;

					$h .= '<tr>';
						$h .= '<td class="td-min-content">'.new \overview\CommonUi()->getDropdownClass($eStructure, $eFinancialYear, $label, $descriptions[$label]).'</td>';
						$h .= '<td>'.encode($descriptions[$label]).'</td>';
						$h .= '<td class="text-end t-highlight">'.(($balance > 0) ? \util\TextUi::money($balance) : '').'</td>';
						$h .= '<td class="text-end t-highlight">'.(($balance < 0) ? \util\TextUi::money(abs($balance)) : '').'</td>';
					$h .= '</tr>';

				}

				if($row['cases']['gross'] !== NULL) {

					$h .= '<tr class="tr-bold">';
						$h .= '<td></td>';
						$h .= '<td>'.s("Colonne {value}, arrondie à l'euro", $column).'</td>';
						$h .= '<td class="text-end t-highlight">'.$uiTaxReturn->getCase($row['cases']['gross']).'</td>';
						$h .= '<td class="text-end t-highlight"></td>';
					$h .= '</tr>';

				}

				if($row['amortizations'] !== []) {

					$dotations = [];

					foreach($row['amortizations'] as $amortizationLabel => $amortization) {
						$dotations[] = s("{account} ({amount})", ['account' => $amortizationLabel, 'amount' => \util\TextUi::money($amortization['dotation'])]);
					}

					$h .= '<tr class="tr-bold">';
						$h .= '<td></td>';
						$h .= '<td>'.s("Colonne 7, amortissements à l'ouverture de l'exercice").'</td>';
						$h .= '<td class="text-end t-highlight"></td>';
						$h .= '<td class="text-end t-highlight">'.$uiTaxReturn->getCase($row['cases']['previous']).'</td>';
					$h .= '</tr>';

					$h .= '<tr class="tr-bold">';
						$h .= '<td></td>';
						$h .= '<td>'.s("Colonne 8, dotations de l'exercice au {value}", implode(', ', $dotations)).'</td>';
						$h .= '<td class="text-end t-highlight"></td>';
						$h .= '<td class="text-end t-highlight">'.$uiTaxReturn->getCase($row['cases']['dotation']).'</td>';
					$h .= '</tr>';

					if($row['reversal'] > 0) {
						$h .= '<tr>';
							$h .= '<td></td>';
							$h .= '<td>'.s("Amortissements des biens sortis dans l'exercice, qui ne figurent pas au cadre D").'</td>';
							$h .= '<td class="text-end t-highlight">'.\util\TextUi::money($row['reversal']).'</td>';
							$h .= '<td class="text-end t-highlight"></td>';
						$h .= '</tr>';
					}

				}

			$h .= '</tbody>';

		$h .= '</table>';

		$h .= '<h4 class="mt-2">'.p("Fiches du registre sur ce compte", "Fiches du registre sur ces comptes", max(1, count($row['assets']))).'</h4>';

		if($cAsset->empty()) {
			$h .= '<p class="util-empty">'.s("Aucune fiche au registre sur la ligne {value}.", $accountLabel).'</p>';
		} else {

			$h .= '<table class="tr-even">';

				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th>'.s("Bien").'</th>';
						$h .= '<th>'.s("Acquisition").'</th>';
						$h .= '<th class="text-end">'.s("Valeur brute").'</th>';
					$h .= '</tr>';
				$h .= '</thead>';

				$h .= '<tbody>';
					foreach($cAsset as $eAsset) {
						$h .= '<tr>';
							$h .= '<td><a href="'.\structure\StructureUi::urlConnected('/immobilisation/'.$eAsset['id'], $eStructure).'">'.encode($eAsset['description']).'</a></td>';
							$h .= '<td>'.\util\DateUi::numeric($eAsset['acquisitionDate'] ?? $eAsset['startDate'], \util\DateUi::DATE).'</td>';
							$h .= '<td class="text-end">'.\util\TextUi::money($eAsset['value']).'</td>';
						$h .= '</tr>';
					}
				$h .= '</tbody>';

			$h .= '</table>';

		}

		return new \Panel(
			id: 'panel-tax-return-detail',
			title: encode($descriptions[$accountLabel]),
			body: $h
		);

	}

	/**
	 * Le détail d'une ligne du cadre E (R51) ou du 2152 : le calcul du classement pas à pas pour une cession du
	 * registre, l'écriture et ce qui manque pour une cession sans fiche. Les deux feuillets classent les cessions de
	 * la même façon : seuls changent le feuillet nommé, le numéro des colonnes et la ligne 15 du 2152.
	 */
	public function getDetailDisposal(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $disposal, bool $isWritable, bool $isForm2143): \Panel {

		$h = match($disposal['type']) {
			'asset' => $this->getDetailClassification($eStructure, $eFinancialYear, $disposal, $isWritable, $isForm2143),
			'operation' => $this->getDetailOperation($eStructure, $eFinancialYear, $disposal, $isForm2143),
			'title' => $this->getDetailTitle($eStructure, $eFinancialYear, $disposal, $isWritable, $isForm2143),
		};

		return new \Panel(
			id: 'panel-tax-return-detail',
			title: encode($disposal['description']),
			body: $h
		);

	}

	protected function getDetailForm(\financialYear\FinancialYear $eFinancialYear, bool $isForm2143): string {

		return $isForm2143 ?
			s("2152, exercice {value}", $eFinancialYear->getLabel()) :
			s("2139-Bis, cadre E, exercice {value}", $eFinancialYear->getLabel());

	}

	protected function getDetailClassification(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $disposal, bool $isWritable, bool $isForm2143): string {

		$h = '<p>';
			$h .= '<span class="badge badge-reference">'.$disposal['accountLabel'].'</span> ';
			$h .= $this->getDetailForm($eFinancialYear, $isForm2143);
		$h .= '</p>';

		$urlAsset = \structure\StructureUi::urlConnected('/immobilisation/'.$disposal['asset'], $eStructure);

		if($disposal['isClassified'] === FALSE) {

			$h .= '<div class="util-block-info">';
				if($disposal['isLossChargeMissing']) {
					$h .= s("Aucune écriture de sortie n'est rattachée à la fiche de ce bien sinistré. Sa valeur nette comptable, passée en charge à la sortie, se réintègre dans l'exercice du sinistre et se déduit dans l'exercice de l'accord de l'assureur. Sans cette écriture, la cession ne se calcule pas.");
				} else if($disposal['isReputedDurationMissing']) {
					$h .= s("Ce bien a été détenu pendant un exercice au micro ou au livre des recettes. Ses amortissements y sont des amortissements linéaires sur sa durée fiscale. Aucune durée fiscale n'est saisie sur sa fiche, et sa plus-value ou sa moins-value ne se calcule pas sans elle. Choisissez le mode fiscal « Linéaire » et une durée fiscale sur la fiche.");
				} else if($disposal['price'] === NULL) {
					$h .= s("Aucun prix de cession n'a été enregistré à la sortie de ce bien, et sa plus-value ou sa moins-value ne se calcule pas sans lui.");
				} else {
					$h .= s("Ni la date d'acquisition ni la date de mise en service de ce bien ne sont saisies sur sa fiche. Sa durée de détention, qui décide du court ou du long terme, ne se calcule pas sans elles.");
				}
				$h .= ' <a href="'.$urlAsset.'">'.s("Voir la fiche").'</a>';
			$h .= '</div>';

			return $h;

		}

		if($disposal['isIndemnityAfter']) {

			$arguments = [
				'date' => \util\DateUi::numeric($disposal['date'], \util\DateUi::DATE),
				'charge' => \util\TextUi::money($disposal['lossReintegrated']),
			];

			$h .= '<p>'.($isForm2143 ?
				s("Ce bien est sorti le {date} à la suite d'un sinistre, et l'assureur a accordé son indemnité après la fin de l'exercice. Cet exercice ne porte ni prix, ni plus-value, ni moins-value, car la cession se constate en entier dans l'exercice de l'accord (BOI-BIC-PVMV-20-30-10, § 380). Sa valeur nette comptable de {charge}, passée en charge à la sortie, se réintègre en WO de la 2151.", $arguments) :
				s("Ce bien est sorti le {date} à la suite d'un sinistre, et l'assureur a accordé son indemnité après la fin de l'exercice. Cet exercice ne porte ni prix, ni plus-value, ni moins-value, car la cession se constate en entier dans l'exercice de l'accord (BOI-BIC-PVMV-20-30-10, § 380). Sa valeur nette comptable de {charge}, passée en charge à la sortie, se réintègre en FP.", $arguments)
			).'</p>';

			return $h;

		}

		if($disposal['lossDate'] !== NULL) {

			$arguments = [
				'date' => \util\DateUi::numeric($disposal['date'], \util\DateUi::DATE),
				'price' => \util\TextUi::money($disposal['price']),
				'lossDate' => \util\DateUi::numeric($disposal['lossDate'], \util\DateUi::DATE),
				'charge' => \util\TextUi::money($disposal['lossDeducted']),
			];

			$h .= '<p>'.($isForm2143 ?
				s("L'assureur a accordé le {date} une indemnité de {price} pour le sinistre du {lossDate}. La cession se constate en entier dans cet exercice (BOI-BIC-PVMV-20-30-10, § 380), et la valeur nette comptable de {charge}, réintégrée dans l'exercice du sinistre, se déduit en WZ de la 2151.", $arguments) :
				s("L'assureur a accordé le {date} une indemnité de {price} pour le sinistre du {lossDate}. La cession se constate en entier dans cet exercice (BOI-BIC-PVMV-20-30-10, § 380), et la valeur nette comptable de {charge}, réintégrée dans l'exercice du sinistre, se déduit en FR.", $arguments)
			).'</p>';

		}

		$h .= '<p>'.$this->getHeld($disposal).' '.$this->getAmortizable($disposal).'</p>';

		$h .= '<table class="tr-even">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Calcul").'</th>';
					$h .= '<th class="text-end">'.s("Montant").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';
				$h .= '<tr><td>'.s("Valeur brute").'</td><td class="text-end">'.\util\TextUi::money($disposal['gross']).'</td></tr>';
				if($disposal['reputedFrom'] !== NULL) {
					$h .= '<tr><td>'.s("Amortissements déduits fiscalement avant le {date}", ['date' => \util\DateUi::numeric($disposal['reputedFrom'], \util\DateUi::DATE)]).'</td><td class="text-end">'.\util\TextUi::money(-$disposal['fiscalBefore']).'</td></tr>';
				}
				if($disposal['reputed'] > 0) {
					$h .= '<tr><td>'.s("Amortissements linéaires réputés des exercices au micro ou au livre des recettes").'</td><td class="text-end">'.\util\TextUi::money(-$disposal['reputed']).'</td></tr>';
				}
				// Le dérogatoire déduit est en deux termes (`FixedAssetLib::classifyAsset()`) : le dérogatoire du registre,
				// moins l'excédent comptable réintégré, chacun sur sa ligne.
				if($disposal['reintegrated'] > 0.0) {
					$h .= '<tr><td>'.s("Amortissements économiques").'</td><td class="text-end">'.\util\TextUi::money(-$disposal['economic']).'</td></tr>';
					$h .= '<tr><td>'.s("Amortissements économiques réintégrés").'</td><td class="text-end">+'.\util\TextUi::money($disposal['reintegrated']).'</td></tr>';
				} else {
					$h .= '<tr><td>'.s("Amortissements économiques déduits").'</td><td class="text-end">'.\util\TextUi::money(-$disposal['economic']).'</td></tr>';
				}
				$h .= '<tr><td>'.s("Amortissements dérogatoires non repris").'</td><td class="text-end">'.\util\TextUi::money(-$disposal['excessRemaining']).'</td></tr>';
				$h .= $this->getDeferredRow($eStructure, $eFinancialYear, $disposal, $isWritable);
				$h .= '<tr class="tr-bold"><td>'.s("Valeur nette fiscale").'</td><td class="text-end">'.\util\TextUi::money($disposal['netValue']).'</td></tr>';
				$h .= '<tr><td>'.s("Prix de cession").'</td><td class="text-end">'.\util\TextUi::money($disposal['price']).'</td></tr>';
				$h .= '<tr class="tr-bold">';
					$h .= '<td>'.(($disposal['result'] > 0) ? s("Plus-value, prix moins valeur nette fiscale") : s("Moins-value, prix moins valeur nette fiscale")).'</td>';
					$h .= '<td class="text-end">'.\util\TextUi::money(abs($disposal['result'])).'</td>';
				$h .= '</tr>';
			$h .= '</tbody>';

		$h .= '</table>';

		$h .= $this->getClassification($disposal, $isForm2143);

		return $h;

	}

	/**
	 * La règle qui range une cession classée, puis le montant de chaque colonne qu'elle remplit.
	 */
	protected function getClassification(array $disposal, bool $isForm2143): string {

		$h = '<div class="util-block-info">';
			$h .= match($disposal['rule']) {
				FixedAssetLib::HELD_SHORT => s("Un bien détenu moins de deux ans donne une plus-value ou une moins-value à court terme (BOI-BA-BASE-20-20-30-10, § 10)."),
				FixedAssetLib::AMORTIZABLE_GAIN => s("Un bien amortissable détenu deux ans ou plus donne une plus-value à court terme à hauteur des amortissements déduits, et à long terme au-delà (BOI-BA-BASE-20-20-30-10, § 10)."),
				FixedAssetLib::AMORTIZABLE_LOSS => s("La moins-value d'un bien amortissable est à court terme, quelle que soit la durée de détention (BOI-BA-BASE-20-20-30-10, § 20)."),
				FixedAssetLib::NOT_AMORTIZABLE => s("Un bien non amortissable détenu deux ans ou plus donne une plus-value ou une moins-value à long terme (BOI-BA-BASE-20-20-30-10)."),
			};
		$h .= '</div>';

		return $h.$this->getAmounts($disposal, $isForm2143);

	}

	/**
	 * Le montant de chaque colonne qu'une cession classée remplit. À la 2143, ce sont ceux du 2152
	 * (FixedAsset2143Lib::getDisposalTerms(), préparés par la page), qui porte les amortissements irrégulièrement
	 * différés à part, ligne 15.
	 */
	protected function getAmounts(array $disposal, bool $isForm2143): string {

		if($isForm2143) {

			$terms = $disposal['terms2152'];

			$rows = [
				[($terms['short'] > 0) ? s("Plus-value à court terme") : s("Moins-value à court terme"), $terms['short'], s("colonne {value}", Form2143_2026Lib::DISPOSAL_COLUMNS['short'])],
				[($terms['long'] > 0) ? s("Plus-value à long terme") : s("Moins-value à long terme"), $terms['long'], s("colonne {value}", Form2143_2026Lib::DISPOSAL_COLUMNS['long'])],
				[s("Amortissements irrégulièrement différés"), $terms['deferred'], s("ligne {value}", Form2143_2026Lib::DISPOSAL_LINE_DEFERRED)],
			];

		} else {

			$rows = [];

			foreach($disposal['amounts'] as $key => $amount) {
				$rows[] = [
					match($key) {
						FixedAssetLib::SHORT_GAIN => s("Plus-value à court terme"),
						FixedAssetLib::LONG_GAIN => s("Plus-value à long terme"),
						FixedAssetLib::SHORT_LOSS => s("Moins-value à court terme"),
						FixedAssetLib::LONG_LOSS => s("Moins-value à long terme"),
					},
					$amount,
					FixedAssetLib::COLUMNS[$key]
				];
			}

		}

		$h = '<table class="tr-even">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Classement").'</th>';
					$h .= '<th class="text-end">'.s("Montant").'</th>';
					$h .= '<th class="text-center">'.($isForm2143 ? s("Report") : s("Colonne")).'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';
				foreach($rows as [$label, $amount, $report]) {

					if(round($amount, 2) === 0.0) {
						continue;
					}

					$h .= '<tr>';
						$h .= '<td>'.$label.'</td>';
						$h .= '<td class="text-end">'.\util\TextUi::money(abs($amount)).'</td>';
						$h .= '<td class="text-center">'.$report.'</td>';
					$h .= '</tr>';

				}
			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	/**
	 * Les amortissements différés, que seule une saisie fait connaître : vides, le rang ne montre que
	 * le champ à qui peut écrire, et rien aux autres.
	 */
	protected function getDeferredRow(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $disposal, bool $isWritable): string {

		$hasDeferred = ($disposal['deferred'] > 0);

		if(
			$isWritable === FALSE and
			$hasDeferred === FALSE
		) {
			return '';
		}

		$value = $hasDeferred ? \util\TextUi::money(-$disposal['deferred']) : '';

		if($isWritable) {

			$form = new \util\FormUi();

			$cell = \main\QuickInlineUi::get(
				'tax-return-deferred-'.$disposal['asset'],
				$hasDeferred ? \main\QuickInlineUi::open($value) : \main\QuickInlineUi::action(s("Saisir")),
				TaxReturnUi::url($eStructure, $eFinancialYear).':doUpdateDeferred',
				['code' => FixedAssetLib::DEFERRED, 'key' => $disposal['asset']],
				$form->inputGroup(
					$form->number('value', $hasDeferred ? (int)$disposal['deferred'] : NULL, ['min' => 0]).
					$form->unit('€'),
					['class' => 'tax-return-amount']
				)
			);

		} else {
			$cell = $value;
		}

		$h = '<tr>';
			$h .= '<td>';
				$h .= s("Amortissements différés");
				$h .= '<br><span class="util-annotation">'.s("Jamais comptabilisés, en contravention à l'article 39 B du CGI").'</span>';
			$h .= '</td>';
			$h .= '<td class="text-end">'.$cell.'</td>';
		$h .= '</tr>';

		return $h;

	}

	/**
	 * La phrase de tête du classement : les deux dates, la durée de détention et ce qu'elle décide.
	 */
	protected function getHeld(array $disposal): string {

		$held = $disposal['held'];

		$parts = [];

		if($held['years'] > 0) {
			$parts[] = p("{value} an", "{value} ans", $held['years']);
		}

		if($held['months'] > 0) {
			$parts[] = p("{value} mois", "{value} mois", $held['months']);
		}

		if($held['days'] > 0 or $parts === []) {
			$parts[] = p("{value} jour", "{value} jours", $held['days']);
		}

		$last = array_pop($parts);
		$duration = ($parts === []) ? $last : s("{list} et {last}", ['list' => implode(', ', $parts), 'last' => $last]);

		$arguments = [
			'entry' => \util\DateUi::numeric($disposal['entryDate'], \util\DateUi::DATE),
			'exit' => \util\DateUi::numeric($disposal['lossDate'] ?? $disposal['date'], \util\DateUi::DATE),
			'duration' => $duration,
			'held' => '<b>'.($disposal['isHeldTwoYears'] ? s("deux ans ou plus") : s("moins de deux ans")).'</b>',
		];

		if($disposal['type'] === 'title') {
			return s("Acquis le {entry} et cédés le {exit}, les titres ont été détenus {duration}, soit {held}.", $arguments);
		}

		$h = match($disposal['disposalReason']) {
			\asset\Asset::SALE => s("Entré à l'actif le {entry} et vendu le {exit}, il a été détenu {duration}, soit {held}.", $arguments),
			\asset\Asset::CONTRIBUTION => s("Entré à l'actif le {entry} et apporté en société le {exit}, il a été détenu {duration}, soit {held}.", $arguments),
			\asset\Asset::WITHDRAWAL => s("Entré à l'actif le {entry} et retiré dans le patrimoine privé le {exit}, il a été détenu {duration}, soit {held}.", $arguments),
			\asset\Asset::SCRAPPING => s("Entré à l'actif le {entry} et mis au rebut le {exit}, il a été détenu {duration}, soit {held}.", $arguments),
			\asset\Asset::LOSS => s("Entré à l'actif le {entry} et sorti après un sinistre ou un vol le {exit}, il a été détenu {duration}, soit {held}.", $arguments),
			NULL => s("Entré à l'actif le {entry} et sorti le {exit}, il a été détenu {duration}, soit {held}.", $arguments),
		};

		// BOI-BA-BASE-20-20-30-10 § 40 : le délai d'un bien inscrit à l'actif après le premier exercice au réel court de
		// son inscription, dont la date manque à la fiche. Moins de deux ans depuis l'acquisition, ce délai n'y change rien
		if(
			$disposal['isEntryFromMicro'] and
			$disposal['isHeldTwoYears']
		) {
			$h .= ' '.s("Acquis pendant un exercice au micro, il compte son délai de deux ans depuis son acquisition s'il figure au bilan d'ouverture du premier exercice au réel. Si vous ne l'avez inscrit à l'actif qu'au cours d'un exercice suivant, son délai court depuis cette inscription, dont la date manque à sa fiche, et sa cession peut alors relever du court terme.");
		} else if($disposal['isEntryFromMicro']) {
			$h .= ' '.s("Acquis pendant un exercice au micro et porté au bilan d'ouverture du premier exercice au réel, son délai de deux ans se compte depuis son acquisition.");
		}

		return $h;

	}

	protected function getAmortizable(array $disposal): string {

		if($disposal['type'] === 'title') {
			return s("Des titres ne sont <b>pas amortissables</b>.");
		}

		// Y16 : le compte décide avant la fiche
		if($disposal['nature'] === FALSE) {
			return s("Un bien du compte {value} n'est <b>pas amortissable</b>, quel que soit le mode de sa fiche.", encode($disposal['accountLabel']));
		}

		if($disposal['isAmortizable'] === FALSE) {
			return s("Sans amortissement fiscal, ce n'est <b>pas un bien amortissable</b>.");
		}

		if(
			$disposal['fiscalMode'] === \asset\Asset::WITHOUT and
			$disposal['deducted'] === 0.0
		) {
			return s("Sa fiche ne porte pas d'amortissement fiscal, mais un bien du compte {value} est <b>amortissable</b> par nature.", encode($disposal['accountLabel']));
		}

		if($disposal['fiscalMode'] === \asset\Asset::WITHOUT) {

			if($disposal['deferred'] > 0) {
				return s("Sa fiche ne porte pas d'amortissement fiscal, mais {value} d'amortissements ont été déduits ou différés, c'est donc un bien <b>amortissable</b>.", \util\TextUi::money($disposal['deducted']));
			}

			return s("Sa fiche ne porte pas d'amortissement fiscal, mais {value} d'amortissements ont été déduits, c'est donc un bien <b>amortissable</b>.", \util\TextUi::money($disposal['deducted']));

		}

		$duration = (int)$disposal['fiscalDuration'];

		$arguments = [
			'duration' => ($duration % 12 === 0) ? p("{value} an", "{value} ans", $duration / 12) : p("{value} mois", "{value} mois", $duration),
		];

		return match($disposal['fiscalMode']) {
			\asset\Asset::LINEAR => s("Amorti en linéaire sur {duration}, c'est un bien <b>amortissable</b>.", $arguments),
			\asset\Asset::DEGRESSIVE => s("Amorti en dégressif sur {duration}, c'est un bien <b>amortissable</b>.", $arguments),
		};

	}

	/**
	 * I11 : le détail d'une cession de titres, sur le motif d'une cession du registre. La date
	 * d'acquisition prend la place des amortissements différés, seule saisie que la ligne demande.
	 */
	protected function getDetailTitle(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $disposal, bool $isWritable, bool $isForm2143): string {

		$h = '<p>';
			$h .= '<span class="badge badge-reference">'.encode($disposal['accountLabel']).'</span> ';
			$h .= $this->getDetailForm($eFinancialYear, $isForm2143);
		$h .= '</p>';

		if($disposal['reason'] === FixedAssetLib::TITLE_AMBIGUOUS) {
			return $h.'<div class="util-block-info">'.s("Plusieurs cessions de titres sont écrites au compte 7671 le même jour, et la valeur comptable du compte 6671 ne se répartit pas entre elles. Sans la valeur comptable de chacune, leur plus-value ou leur moins-value ne se calcule pas.").'</div>';
		}

		if($disposal['reason'] === FixedAssetLib::TITLE_PRODUCT_UNREAD) {
			return $h.'<div class="util-block-info">'.s("Une valeur comptable est écrite au compte 6671 le même jour qu'un produit au compte 767. Si ce produit est le prix de cession des titres, il doit être écrit au compte 7671 pour que la plus-value ou la moins-value se calcule.").'</div>';
		}

		if($disposal['reason'] === FixedAssetLib::TITLE_NET_VALUE_MISSING) {
			return $h.'<div class="util-block-info">'.s("Aucune valeur comptable n'est écrite au compte 6671 le jour de cette cession. Sans elle, la plus-value ou la moins-value des titres ne se calcule pas.").'</div>';
		}

		if($disposal['isClassified']) {
			$h .= '<p>'.$this->getHeld($disposal).' '.$this->getAmortizable($disposal).'</p>';
		}

		$h .= '<table class="tr-even">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Calcul").'</th>';
					$h .= '<th class="text-end">'.s("Montant").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';
				$h .= $this->getTitleEntryRow($eStructure, $eFinancialYear, $disposal, $isWritable);
				$h .= '<tr class="tr-bold"><td>'.s("Valeur comptable des titres cédés").'</td><td class="text-end">'.\util\TextUi::money($disposal['netValue']).'</td></tr>';
				$h .= '<tr><td>'.s("Prix de cession").'</td><td class="text-end">'.\util\TextUi::money($disposal['price']).'</td></tr>';
				if($disposal['isClassified']) {
					$h .= '<tr class="tr-bold">';
						$h .= '<td>'.(($disposal['result'] > 0) ? s("Plus-value, prix moins valeur comptable") : s("Moins-value, prix moins valeur comptable")).'</td>';
						$h .= '<td class="text-end">'.\util\TextUi::money(abs($disposal['result'])).'</td>';
					$h .= '</tr>';
				}
			$h .= '</tbody>';

		$h .= '</table>';

		if($disposal['isClassified'] === FALSE) {
			return $h.'<div class="util-block-info">'.s("Sans la date d'acquisition des titres, la durée de détention ne se calcule pas, et leur plus-value ou leur moins-value reste à classer.").'</div>';
		}

		return $h.$this->getClassification($disposal, $isForm2143);

	}

	/**
	 * I11 : la date d'acquisition des titres, que seule une saisie fait connaître. Vide, le rang ne
	 * montre que le champ à qui peut écrire, et rien aux autres, comme les amortissements différés.
	 */
	protected function getTitleEntryRow(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $disposal, bool $isWritable): string {

		$hasEntry = ($disposal['entryDate'] !== NULL);

		if(
			$isWritable === FALSE and
			$hasEntry === FALSE
		) {
			return '';
		}

		$value = $hasEntry ? \util\DateUi::numeric($disposal['entryDate'], \util\DateUi::DATE) : '';

		if($isWritable) {

			$form = new \util\FormUi();

			$cell = \main\QuickInlineUi::get(
				'tax-return-title-entry-'.$disposal['title'],
				$hasEntry ? \main\QuickInlineUi::open($value) : \main\QuickInlineUi::action(s("Saisir")),
				TaxReturnUi::url($eStructure, $eFinancialYear).':doUpdateTitleEntry',
				['code' => FixedAssetLib::TITLE_ENTRY, 'key' => $disposal['title']],
				$form->date('text', $disposal['entryDate'])
			);

		} else {
			$cell = $value;
		}

		$h = '<tr>';
			$h .= '<td>'.s("Date d'acquisition").'</td>';
			$h .= '<td class="text-end">'.$cell.'</td>';
		$h .= '</tr>';

		return $h;

	}

	protected function getDetailOperation(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $disposal, bool $isForm2143): string {

		$h = '<p>'.$this->getDetailForm($eFinancialYear, $isForm2143).' · '.p("{value} écriture", "{value} écritures", 1).'</p>';

		$h .= '<table class="tr-even">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Date").'</th>';
					$h .= '<th>'.s("Compte").'</th>';
					$h .= '<th>'.s("Libellé").'</th>';
					$h .= '<th class="text-end">'.($disposal['netValue'] === NULL ? s("Crédit") : s("Débit")).'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';
				$h .= '<tr>';
					$h .= '<td class="td-min-content">'.\util\DateUi::numeric($disposal['date'], \util\DateUi::DATE).'</td>';
					$h .= '<td class="td-min-content">'.new \overview\CommonUi()->getDropdownClass($eStructure, $eFinancialYear, $disposal['accountLabel']).'</td>';
					$h .= '<td>'.encode($disposal['description']).'</td>';
					$h .= '<td class="text-end">'.\util\TextUi::money($disposal['netValue'] ?? $disposal['price']).'</td>';
				$h .= '</tr>';
			$h .= '</tbody>';

		$h .= '</table>';

		$h .= '<div class="util-block-info">';
			if($disposal['netValue'] === NULL) {
				$h .= s("Cette écriture de cession ne porte aucun bien du registre. Sans la date d'entrée à l'actif et les amortissements du bien, sa plus-value ou sa moins-value ne se classe pas : créez sa fiche au registre, avec sa sortie, et rattachez-lui l'écriture.");
			} else {
				$h .= s("Cette écriture sort un bien de l'actif sans produit de cession et sans fiche au registre. Une mise au rebut est une cession à prix nul, et sa moins-value ne se classe pas sans la date d'entrée à l'actif et les amortissements du bien. Créez sa fiche au registre, avec sa sortie, et rattachez-lui l'écriture.");
			}
			$h .= ' <a href="'.self::urlRegister($eStructure, $eFinancialYear).'">'.s("Voir le registre").'</a>';
		$h .= '</div>';

		return $h;

	}

}
?>
