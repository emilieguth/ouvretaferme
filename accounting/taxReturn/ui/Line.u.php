<?php
namespace taxReturn;

/**
 * Les lignes de détail de FP, de FR et du cadre C du 2139-E (incrément 3 de la liasse fiscale, R58 à
 * R62), selon la planche validée le 26/09/2026 (sections 4 et 5, scènes l1 à l3 et e1) :
 * - FP, FR et HK s'ouvrent sur un panneau qui liste les lignes du groupe, les pré-calculées d'abord,
 *   avec leur origine, puis les lignes libres ;
 * - une ligne libre s'ajoute par le bouton à droite du titre, se corrige et se retire par sa roue ;
 * - une ligne pré-calculée se saisit manuellement dans sa cellule, comme une case de la section B
 *   (R66), et garde son calcul barré devant la valeur saisie. C'est un écart assumé de la planche,
 *   qui ne dessinait pas ce geste (accepté par le maquetteur le 26/09).
 *
 * Chaque geste renvoie les lignes du groupe et les cases qu'elles font varier
 * (ResultLib::getLineDependents()), sans recharger la page ni le panneau.
 *
 * La 2151 de la 2143 reprend ces groupes sous ses propres codes (Form2143_2026Lib::RESULT_GROUPS), mais
 * répartit leurs lignes entre plusieurs cases : son panneau sert une case, dont il porte le titre, les seules lignes
 * et le total.
 */
class LineUi {

	public static function urlLines(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $group): string {
		return TaxReturnUi::url($eStructure, $eFinancialYear).':lines?group='.$group;
	}

	public static function urlCaseLines(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $case): string {
		return TaxReturnUi::url($eStructure, $eFinancialYear).':lines?case='.$case;
	}

	public static function urlCreate(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $group): string {
		return TaxReturnUi::url($eStructure, $eFinancialYear).':createLine?code='.$group;
	}

	public static function urlUpdate(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, int $id): string {
		return TaxReturnUi::url($eStructure, $eFinancialYear).':updateLine?id='.$id;
	}

	public static function urlDo(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $action): string {
		return TaxReturnUi::url($eStructure, $eFinancialYear).':'.$action;
	}

	public static function urlDetail(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $key): string {
		return TaxReturnUi::url($eStructure, $eFinancialYear).':detailLine?key='.$key;
	}

	/**
	 * Le panneau des lignes d'un groupe (scènes l1 et l2), ou d'une case de la 2151.
	 */
	public function getPanel(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $group, array $result, bool $isWritable, ?string $case = NULL): \Panel {

		$h = '<p>';
			$h .= match($group) {
				'2143-FP', '2143-FR' => self::getCaseBadge($case).(self::isFreeCase($case) ?
					s("2151, exercice {year} · à détailler sur feuillet séparé", ['year' => $eFinancialYear->getLabel()]) :
					s("2151, exercice {year}", ['year' => $eFinancialYear->getLabel()])),
				ResultLib::PROVISIONS => '<span class="badge badge-reference">HK</span> '.s("2139-E, cadre C, exercice {year} · reporté ligne HK de la 2139-B", ['year' => $eFinancialYear->getLabel()]),
				ResultLib::SOCIAL_ADDITIONS => '<span class="badge badge-reference">HM</span> '.s("2139-B, exercice {year} · déductions fiscales que le revenu brut social n'admet pas", ['year' => $eFinancialYear->getLabel()]),
				default => '<span class="badge badge-reference">'.$group.'</span> '.s("2139-B, exercice {year} · à détailler sur feuillet séparé", ['year' => $eFinancialYear->getLabel()]),
			};
		$h .= '</p>';

		$h .= $this->getLines($eStructure, $eFinancialYear, $group, $result, $isWritable, $case);

		return new \Panel(
			id: 'panel-tax-return-lines',
			title: ($case === NULL) ? $this->getTitle($group) : $this->getCaseTitle($case),
			body: $h
		);

	}

	/**
	 * Les lignes qui comptent dans une case : une ligne fixe restée vide n'en est pas une (décision du
	 * 27/09/2026 sur la DEP). Le compteur de l'écran et le feuillet séparé du PDF lisent la même règle.
	 */
	public static function getShownLines(array $lines): array {

		return array_filter($lines, fn($line) => (
			in_array($line['key'], ResultLib::ENTERED_LINES, TRUE) === FALSE or
			$line['value'] !== NULL
		));

	}

	/**
	 * Les lignes d'un groupe, ou d'une case de la 2151, sous leur titre : c'est ce que remplace chaque geste. Seule la
	 * case qui reçoit les lignes libres de son groupe en ajoute.
	 */
	public function getLines(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $group, array $result, bool $isWritable, ?string $case = NULL): string {

		$lines = $result['lines'][$case ?? $group];

		$count = count(self::getShownLines($lines));

		$h = '<div id="'.self::getLinesId($group, $case).'">';

			$h .= \main\DesignUi::getTitle(
				'h3',
				s("Lignes renseignées").' '.\main\DesignUi::getCounter($count),
				($isWritable and ($case === NULL or self::isFreeCase($case))) ?
					'<div>'.$this->getCreateButton($eStructure, $eFinancialYear, $group, s("Ajouter une ligne")).'</div>' :
					'',
				'mt-2'
			);

			if($lines === []) {

				$h .= '<p class="util-empty">'.s("Aucune ligne.").'</p>';

			} else {

				$h .= '<table class="tr-even">';

					$h .= '<thead>';
						$h .= '<tr>';
							$h .= '<th>'.s("Ligne").'</th>';
							$h .= '<th class="text-end">'.s("Montant").'</th>';
							$h .= '<th></th>';
						$h .= '</tr>';
					$h .= '</thead>';

					$h .= '<tbody>';

						foreach($lines as $line) {

							if($line['key'] === NULL) {
								$h .= $this->getFreeRow($eStructure, $eFinancialYear, $line, $isWritable);
							} else if(in_array($line['key'], ResultLib::ENTERED_LINES, TRUE)) {
								$h .= $this->getEnteredRow($eStructure, $eFinancialYear, $group, $line, $isWritable);
							} else {
								$h .= $this->getPrecomputedRow($eStructure, $eFinancialYear, $group, $line, $result, $isWritable);
							}

						}

						if($case === Form2143_2026Lib::RESULT_LONG_GAIN) {
							$h .= $this->getLongGainParts($result);
						}

						$h .= '<tr class="tr-bold">';
							$h .= '<td>'.match($group) {
								ResultLib::PROVISIONS => s("Total, reporté ligne HK"),
								'2143-FP', '2143-FR' => s("Case {value}", $case),
								default => s("Case {value}", $group),
							}.'</td>';
							$h .= '<td class="text-end">'.\util\TextUi::number(($case === NULL) ? $this->sum($lines) : (int)$result['cases'][$case]['value'], 0).'</td>';
							$h .= '<td></td>';
						$h .= '</tr>';

					$h .= '</tbody>';

				$h .= '</table>';

			}

		$h .= '</div>';

		return $h;

	}

	public function getCreateButton(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $group, string $label): string {
		return '<a href="'.self::urlCreate($eStructure, $eFinancialYear, $group).'" class="btn btn-outline-primary">'.\Asset::icon('plus-circle').' '.$label.'</a>';
	}

	/**
	 * Une ligne libre : son libellé, son montant, et la roue qui la corrige ou la retire.
	 */
	public function getFreeRow(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $line, bool $isWritable, string $class = ''): string {

		$h = '<tr>';
			$h .= '<td>'.encode($line['label']).'</td>';
			$h .= '<td class="text-end'.($class === '' ? '' : ' '.$class).'">'.\util\TextUi::number($line['value'], 0).'</td>';
			$h .= '<td class="td-min-content">';
				if($isWritable) {
					$h .= $this->getAction($eStructure, $eFinancialYear, $line);
				}
			$h .= '</td>';
		$h .= '</tr>';

		return $h;

	}

	protected function getAction(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $line): string {

		$items = '<a href="'.self::urlUpdate($eStructure, $eFinancialYear, $line['id']).'" class="dropdown-item">'.s("Modifier la ligne").'</a>';
		$items .= '<div class="dropdown-divider"></div>';
		$items .= '<a data-ajax="'.self::urlDo($eStructure, $eFinancialYear, 'doDeleteLine').'" post-id="'.$line['id'].'" data-confirm="'.s("Supprimer cette ligne ?").'" class="dropdown-item">'.s("Supprimer la ligne").'</a>';

		return \main\DesignUi::getGear($items, encode($line['label']));

	}

	/**
	 * Une ligne pré-calculée : son libellé et son origine, qui ouvre ce qui la compose (R77), et son
	 * montant, qui se saisit manuellement dans sa cellule (R66). `$place` distingue ses identifiants de saisie
	 * quand elle s'affiche deux fois, comme une ligne fixe du cadre C (getEnteredRow()).
	 */
	public function getPrecomputedRow(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $group, array $line, array $result, bool $isWritable, string $class = '', string $place = 'line'): string {

		$id = 'tax-return-'.$place.'-'.$group.'-'.$line['key'];
		$value = \util\TextUi::number($line['value'], 0);

		if($line['isManual']) {

			$view = '<span class="util-strikethrough color-muted">'.\util\TextUi::number((int)$line['computed'], 0).'</span> ';
			$view .= $isWritable ? \main\QuickInlineUi::open($value) : $value;

		} else {
			$view = $isWritable ? \main\QuickInlineUi::open($value) : $value;
		}

		$text = $this->getLabel($line['key']);
		$text .= '<br><span class="font-sm">'.$this->getOrigin($eStructure, $eFinancialYear, $group, $line, $result).'</span>';

		if($isWritable) {

			if($line['isManual']) {
				$text .= \main\QuickInlineUi::linked(
					$id,
					s("Calcul {value}", ['value' => \util\TextUi::number((int)$line['computed'], 0)]).' · <a data-ajax="'.self::urlDo($eStructure, $eFinancialYear, 'doUpdatePrecomputedLine').'" post-code="'.$group.'" post-key="'.$line['key'].'" post-value="">'.s("Revenir au calcul").'</a>',
					'div',
					'font-sm'
				);
			}

			$cell = \main\QuickInlineUi::get(
				$id,
				$view,
				self::urlDo($eStructure, $eFinancialYear, 'doUpdatePrecomputedLine'),
				['code' => $group, 'key' => $line['key']],
				new ResultUi()->getField($group, $line['value'])
			);

		} else {
			$cell = $view;
		}

		if($line['isManual']) {
			$cell .= TaxReturnUi::getManualEntry($line['entry']);
		}

		$h = '<tr>';
			$h .= '<td>'.$text.'</td>';
			$h .= '<td class="text-end'.($class === '' ? '' : ' '.$class).($line['isManual'] ? ' tax-return-manual' : '').'">'.$cell.'</td>';
			$h .= '<td class="td-min-content"></td>';
		$h .= '</tr>';

		if($line['key'] === ResultLib::REINTEGRATED_DEDUCTED) {
			$h .= $this->getDisposalDeductions($eStructure, $result);
		}

		return $h;

	}

	/**
	 * La part de la ligne de FR que la sortie des biens déduit, fiche par fiche et au centime, sous la ligne qui la
	 * compte déjà : le réintégré non déduit que le cadre E retranche de la valeur nette fiscale
	 * (`FixedAssetLib::getExcessReintegration()`).
	 */
	protected function getDisposalDeductions(\structure\Structure $eStructure, array $result): string {

		$assets = array_filter($result['excessReintegration']['assets'], fn($asset) => $asset['deductedOnDisposal'] > 0.0);

		if($assets === []) {
			return '';
		}

		$h = '';

		foreach($assets as $asset) {

			$h .= '<tr class="util-annotation">';
				$h .= '<td class="pl-2">'.s("Excédent réintégré déduit à la sortie de {asset}", ['asset' => '<a href="'.\structure\StructureUi::urlConnected('/immobilisation/'.$asset['id'], $eStructure).'">'.encode($asset['description']).'</a>']).'</td>';
				$h .= '<td class="text-end">'.\util\TextUi::money($asset['deductedOnDisposal']).'</td>';
				$h .= '<td class="td-min-content"></td>';
			$h .= '</tr>';

		}

		$h .= '<tr class="font-sm">';
			$h .= '<td class="pl-2">'.s("Dont déduit à la sortie des biens").'</td>';
			$h .= '<td class="text-end">'.\util\TextUi::money(array_sum(array_column($assets, 'deductedOnDisposal'))).'</td>';
			$h .= '<td class="td-min-content"></td>';
		$h .= '</tr>';

		return $h;

	}

	/**
	 * Une ligne fixe saisie, la DEP et l'étalement de plus-value de FR et FP, ou la CSG non déductible et
	 * les congés à payer du cadre C : son libellé seul, sans origine ni calcul, et son montant qui se saisit dans sa cellule.
	 * Vide, elle ne montre que « Saisir » ; elle ne se renomme ni ne se retire,
	 * donc pas de roue.
	 *
	 * Le cadre C s'affiche deux fois, dans le panneau de HK et dans l'onglet du 2139-E : `$place` distingue
	 * les identifiants de saisie des deux rangs, qu'un même document peut porter ensemble.
	 */
	public function getEnteredRow(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $group, array $line, bool $isWritable, string $class = '', string $place = 'line'): string {

		$id = 'tax-return-'.$place.'-'.$group.'-'.$line['key'];
		$class = 'text-end'.($class === '' ? '' : ' '.$class);

		if($line['value'] === NULL) {
			$value = '';
		} else {
			$value = \util\TextUi::number($line['value'], 0);
		}

		if($isWritable) {
			$cell = \main\QuickInlineUi::get(
				$id,
				($value === '') ? \main\QuickInlineUi::action(s("Saisir")) : \main\QuickInlineUi::open($value),
				self::urlDo($eStructure, $eFinancialYear, 'doUpdatePrecomputedLine'),
				['code' => $group, 'key' => $line['key']],
				new ResultUi()->getField($group, $line['value'])
			);
		} else {
			$cell = $value;
		}

		$h = '<tr>';
			$h .= '<td>'.$this->getLabel($line['key']).'</td>';
			$h .= '<td class="'.$class.'">'.$cell.'</td>';
			$h .= '<td class="td-min-content"></td>';
		$h .= '</tr>';

		return $h;

	}

	/**
	 * D'où vient une ligne pré-calculée, en lien vers ce qui la compose : les cessions classées du
	 * 2139-Bis pour les plus-values et moins-values à long terme, qui ne comptent pas les cessions sans
	 * fiche (R62), les cessions qui portent des amortissements différés, le cadre C pour les provisions
	 * non déductibles, le calcul sur le compte de l'exploitant pour ses charges financières.
	 */
	protected function getOrigin(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $group, array $line, array $result): string {

		if(array_key_exists($group, Form2143_2026Lib::RESULT_GROUPS)) {
			return $this->getOrigin2143($eStructure, $eFinancialYear, $line, $result);
		}

		if($line['key'] === ResultLib::NOT_DEDUCTIBLE) {
			return '<a href="'.self::urlLines($eStructure, $eFinancialYear, ResultLib::PROVISIONS).'">'.s("Cadre C du 2139-E").'</a>';
		}

		if($line['key'] === ResultLib::SHORT_EXEMPT) {
			return s("Ligne 7 de la page 1");
		}

		if($line['key'] === ResultLib::REINTEGRATED_DEDUCTED) {
			return s("Plans d'amortissement du registre");
		}

		if(in_array($line['key'], [ResultLib::DEPRECIATION_NOT_DEDUCTIBLE, ResultLib::DEPRECIATION_RECOVERED], TRUE)) {
			return s("Dépréciations des immobilisations du registre");
		}

		if($line['key'] === ResultLib::EXCEPTIONAL_DEDUCTION) {
			return s("Case HL de la 2139-B");
		}

		if($line['key'] === ResultLib::DEDUCTIBLE_CONTRIBUTIONS) {
			return s("Solde du compte {value}, compté dans les charges en EV", ResultLib::DEDUCTIBLE_CONTRIBUTIONS_ACCOUNT);
		}

		$label = match($line['key']) {
			ResultLib::LONG_LOSS => s("Moins-value nette à long terme du 2139-Bis"),
			ResultLib::DISPOSAL_DEFERRED => s("Amortissements différés saisis sur les cessions du 2139-Bis"),
			ResultLib::LOSS_REINTEGRATED, ResultLib::LOSS_DEDUCTED => s("Biens sinistrés du 2139-Bis"),
			ResultLib::LONG_GAIN => s("Plus-value nette à long terme du 2139-Bis"),
			ResultLib::OPERATOR_DEBIT => s("Calcul sur le compte de l'exploitant"),
			ResultLib::ENTRY_RECEIVABLES => s("Créances du bilan d'entrée"),
			ResultLib::MICRO_GRANTS => s("Subventions attribuées sous le micro-BA"),
			ResultLib::GRANTS_LEFT => $result['grantsLeft']['isEmpty'] ? s("Comptes 13 sans fiche de subvention") : s("Fiches de subvention du registre"),
		};

		if(
			in_array($line['key'], [ResultLib::ENTRY_RECEIVABLES, ResultLib::MICRO_GRANTS, ResultLib::GRANTS_LEFT], TRUE) and
			$result[$line['key']]['hasDetail'] === FALSE
		) {
			return $label;
		}

		$h = '<a href="'.self::urlDetail($eStructure, $eFinancialYear, $line['key']).'">'.$label.'</a>';

		if($line['isIncomplete']) {
			$h .= ', '.s("sans les cessions à classer");
		}

		if(
			$line['key'] === ResultLib::OPERATOR_DEBIT and
			$result['operatorDebit']['isOpeningUnknown']
		) {
			if($result['operatorDebit']['firstYear'] === NULL) {
				$h .= ', '.s("prélèvements comptés sans le solde d'ouverture");
			} else {
				$h .= ', '.s("prélèvements comptés sans le solde d'ouverture de {year}", ['year' => $result['operatorDebit']['firstYear']]);
			}
		}

		if(
			$line['key'] === ResultLib::ENTRY_RECEIVABLES and
			$result['entryReceivables']['isUnknown']
		) {
			$h .= ', '.s("dont des créances comptées TTC");
		}

		if($line['key'] === ResultLib::GRANTS_LEFT) {

			if(
				$result['grantsLeft']['hasGap'] and
				$result['grantsLeft']['isEmpty'] === FALSE
			) {
				$h .= ', '.s("qui diffèrent des comptes 13");
			}

			if($result['grantsLeft']['isUnknown']) {
				$h .= ', '.s("sans la reprise d'entrée datée après l'exercice");
			}

		}

		return $h;

	}

	/**
	 * D'où vient une ligne pré-calculée de la 2151 : le 2152 pour les cessions, que l'exercice ne détaille pas ailleurs,
	 * le calcul sur le compte de l'exploitant pour ses charges financières.
	 */
	protected function getOrigin2143(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $line, array $result): string {

		if(in_array($line['key'], [ResultLib::OPERATOR_DEBIT, ResultLib::ENTRY_RECEIVABLES, ResultLib::MICRO_GRANTS, ResultLib::GRANTS_LEFT, ResultLib::REINTEGRATED_DEDUCTED], TRUE)) {
			return $this->getOrigin($eStructure, $eFinancialYear, ResultLib::REINTEGRATIONS, $line, $result);
		}

		$h = '<a '.TaxReturnUi::getSheetLink($eStructure, $eFinancialYear, 'v', '#tax-return-disposals2152').'>'.match($line['key']) {
			ResultLib::LONG_LOSS, ResultLib::LONG_GAIN => s("Ligne 22 du 2152"),
			ResultLib::SHORT_EXEMPT => s("Cessions du 2152, exonération de l'article 151 septies du CGI"),
			ResultLib::DISPOSAL_DEFERRED, ResultLib::LOSS_REINTEGRATED, ResultLib::LOSS_DEDUCTED => s("Cessions du 2152"),
		}.'</a>';

		if($line['isIncomplete']) {
			$h .= ', '.s("sans les cessions à classer");
		}

		return $h;

	}

	/**
	 * La case de la 2151 que sert un panneau, devant la référence du formulaire.
	 */
	private static function getCaseBadge(string $case): string {
		return '<span class="badge badge-reference">'.$case.'</span> ';
	}

	/**
	 * Une case de la 2151 qui reçoit les lignes libres de son groupe, à détailler sur feuillet séparé.
	 */
	private static function isFreeCase(?string $case): bool {
		return in_array($case, Form2143_2026Lib::RESULT_FREE_LINES, TRUE);
	}

	public static function getLinesId(string $group, ?string $case): string {
		return 'tax-return-lines-'.$group.(($case === NULL) ? '' : '-'.$case);
	}

	/**
	 * WT est la part de la plus-value nette à long terme qui reste taxée : son panneau retire de la ligne les trois
	 * autres parts saisies, pour que son total soit la case.
	 */
	protected function getLongGainParts(array $result): string {

		$uiForm = new Form2143Ui();
		$h = '';

		foreach(Form2143_2026Lib::RESULT_LONG_GAIN_PARTS as $code) {

			if($result['cases'][$code]['value'] === NULL) {
				continue;
			}

			$h .= '<tr>';
				$h .= '<td>'.self::getCaseBadge($code).$uiForm->getFiscalLabel($code).'</td>';
				$h .= '<td class="text-end">'.\util\TextUi::number(-(int)$result['cases'][$code]['value'], 0).'</td>';
				$h .= '<td class="td-min-content"></td>';
			$h .= '</tr>';

		}

		return $h;

	}

	public function getLabel(string $key): string {

		return match($key) {
			ResultLib::LONG_LOSS => s("Moins-values nettes à long terme"),
			ResultLib::DISPOSAL_DEFERRED => s("Amortissements différés des biens cédés (art. 39 duodecies du CGI)"),
			ResultLib::LOSS_REINTEGRATED => s("Valeur nette des biens sinistrés indemnisés après l'exercice"),
			ResultLib::LOSS_DEDUCTED => s("Valeur nette des biens sinistrés réintégrée dans l'exercice du sinistre"),
			ResultLib::REINTEGRATED_DEDUCTED => s("Amortissements excédentaires réintégrés, déduits sur la durée d'usage restante ou à la cession ou à la mise au rebut du bien"),
			ResultLib::NOT_DEDUCTIBLE => s("Provisions et charges à payer non déductibles"),
			ResultLib::DEPRECIATION_NOT_DEDUCTIBLE => s("Part non déductible des dépréciations d'immobilisations"),
			ResultLib::DEPRECIATION_RECOVERED => s("Reprises de dépréciations d'immobilisations non déductibles, réintégrées l'exercice de leur dotation"),
			ResultLib::LONG_GAIN => s("Plus-values nettes à long terme, taxées, exonérées ou différées"),
			ResultLib::SHORT_EXEMPT => s("Plus-values à court terme exonérées"),
			ResultLib::DEP => s("Déduction pour épargne de précaution"),
			ResultLib::SHORT_DEFERRED => s("Part différée d'une plus-value à court terme étalée"),
			ResultLib::SHORT_REPORTED => s("Fractions de plus-value à court terme étalée rapportées"),
			ResultLib::DEP_REPORTED => s("Réintégrations de déductions pour épargne de précaution, pour investissement et pour aléas"),
			ResultLib::OPERATOR_DEBIT => s("Charges financières non déductibles, compte de l'exploitant débiteur"),
			ResultLib::ENTRY_RECEIVABLES => s("Créances du bilan d'entrée après abattement de {rate} % (art. 72 E bis du CGI)", ['rate' => 100 - TaxSystemChangeLib::RECEIVABLES_RATE]),
			ResultLib::MICRO_GRANTS => s("Subventions d'équipement attribuées sous le micro-BA, reprises de l'exercice"),
			ResultLib::GRANTS_LEFT => s("Part des subventions d'équipement pas encore imposée (art. 38 sexdecies OD de l'annexe III du CGI)"),
			ResultLib::SOCIAL_CONTRIBUTIONS => s("CSG non déductible et CRDS"),
			ResultLib::PAID_LEAVE => s("Indemnités pour congés à payer, charges sociales et fiscales correspondantes"),
			ResultLib::EXCEPTIONAL_DEDUCTION => s("Déduction exceptionnelle (art. 39 decies du CGI)"),
			ResultLib::DEDUCTIBLE_CONTRIBUTIONS => s("CSG déductible"),
		};

	}

	public function getCaseTitle(string $case): string {

		// WO, WZ et XP ont un titre court, sans la parenthèse de leur libellé à la 2151, et « Divers » seul ne dirait pas que WZ déduit
		return match($case) {
			'WM', 'WN', 'WT', 'WX' => new Form2143Ui()->getFiscalLabel($case),
			'WO' => s("Réintégrations diverses"),
			'WZ' => s("Déductions diverses"),
			'XP' => s("Déduction pour épargne de précaution"),
		};

	}

	public function getTitle(string $group): string {

		return match(Form2143_2026Lib::RESULT_GROUPS[$group] ?? $group) {
			ResultLib::REINTEGRATIONS => s("Réintégrations diverses"),
			ResultLib::DEDUCTIONS => s("Déductions diverses"),
			ResultLib::PROVISIONS => s("Dotations aux provisions et charges à payer non déductibles"),
			ResultLib::SOCIAL_ADDITIONS => s("Sommes à réintégrer au revenu brut social"),
		};

	}

	/**
	 * Ajouter une ligne libre (scène l3).
	 */
	public function create(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, Entry $eEntry): \Panel {

		return $this->getForm(
			$eStructure,
			$eFinancialYear,
			$eEntry,
			'doCreateLine',
			match($eEntry['code']) {
				ResultLib::PROVISIONS, Result2033Lib::PROVISIONS => s("Ajouter une ligne au cadre C"),
				'2143-FP', '2143-FR' => s("Ajouter une ligne en {value}", Form2143_2026Lib::RESULT_FREE_LINES[Form2143_2026Lib::RESULT_GROUPS[$eEntry['code']]]),
				default => s("Ajouter une ligne en {value}", $eEntry['code']),
			},
			s("Ajouter")
		);

	}

	public function update(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, Entry $eEntry): \Panel {

		return $this->getForm($eStructure, $eFinancialYear, $eEntry, 'doUpdateLine', s("Modifier la ligne"), s("Enregistrer"));

	}

	protected function getForm(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, Entry $eEntry, string $action, string $title, string $submit): \Panel {

		$form = new \util\FormUi();

		$dialogOpen = $form->openAjax(self::urlDo($eStructure, $eFinancialYear, $action), ['class' => 'form-columns form-columns-33 form-columns-xs']);

		if($eEntry->offsetExists('id')) {
			$h = $form->hidden('id', $eEntry);
		} else {
			$h = $form->hidden('code', $eEntry['code']);
		}

		$h .= $form->dynamicGroup($eEntry, 'label', function(\PropertyDescriber $d) use($eEntry, $eFinancialYear) {
			$d->after = \util\FormUi::info(match($eEntry['code']) {
				ResultLib::REINTEGRATIONS => $eFinancialYear->isIndividual() ? s("Étalement du revenu exceptionnel…") : s("Étalement du revenu exceptionnel, intérêts de comptes courants d'associés au-delà du taux admis…"),
				ResultLib::DEDUCTIONS => s("Plus-value exonérée, indemnités journalières…"),
				ResultLib::PROVISIONS, Result2033Lib::PROVISIONS => s("Provision non déductible, charge à payer non déductible…"),
				'2143-FP' => s("Impôts et taxes non déductibles, étalement du revenu exceptionnel…"),
				'2143-FR' => s("Plus-value exonérée, indemnités journalières, déduction exceptionnelle…"),
				ResultLib::SOCIAL_ADDITIONS => s("Écart entre la valeur d'inventaire des stocks de produits ou d'animaux et leur valeur bloquée à la clôture de l'exercice qui précède l'option (art. 72 B bis du CGI)…"),
			});
		});

		$h .= $form->dynamicGroup($eEntry, 'value');
		$h .= $form->group(content: $form->submit($submit));

		return new \Panel(
			id: 'panel-tax-return-line',
			title: $title,
			dialogOpen: $dialogOpen,
			dialogClose: $form->close(),
			body: $h
		);

	}

	/**
	 * Les cessions classées qui composent la plus-value ou la moins-value nette à long terme (R77), et
	 * leur compensation, comme le cadre E du 2139-Bis.
	 */
	public function getDetail(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $key, array $disposals, array $totals): \Panel {

		$h = '<p>';
			$h .= s("2139-Bis, cadre E, exercice {year}", ['year' => $eFinancialYear->getLabel()]);
		$h .= '</p>';

		if($totals['toClassify'] > 0) {
			$h .= '<div class="util-block-todo">';
				$h .= p(
					"{value} cession de l'exercice n'est pas classée, et n'est donc pas comptée.",
					"{value} cessions de l'exercice ne sont pas classées, et ne sont donc pas comptées.",
					$totals['toClassify']
				);
				// Le tableau qui suit écarte les cessions non classées : ce lien est le seul chemin vers elles
				$disposalToClassify = array_find($disposals, fn($disposal) => $disposal['isClassified'] === FALSE);
				$h .= '<div class="mt-1"><a href="'.FixedAssetUi::urlDisposal($eStructure, $eFinancialYear, $disposalToClassify).'" class="btn">'.p("Classer la cession", "Classer la première cession", $totals['toClassify']).'</a></div>';
			$h .= '</div>';
		}

		$h .= '<table class="tr-even">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Cession").'</th>';
					$h .= '<th class="text-end">'.s("Plus-value à long terme").'</th>';
					$h .= '<th class="text-end">'.s("Moins-value à long terme").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				foreach($disposals as $disposal) {

					if(
						$disposal['isClassified'] === FALSE or
						($disposal['cases'][FixedAssetLib::LONG_GAIN] === 0 and $disposal['cases'][FixedAssetLib::LONG_LOSS] === 0)
					) {
						continue;
					}

					$label = $disposal['accountLabel'].' '.encode($disposal['description']);

					if($disposal['type'] === 'provision') {
						$label .= '<br><span class="util-annotation">'.new FixedAssetUi()->getProvisionLabel($disposal).'</span>';
					}

					$h .= '<tr>';
						$h .= '<td><a href="'.FixedAssetUi::urlDisposal($eStructure, $eFinancialYear, $disposal).'">'.$label.'</a></td>';
						$h .= '<td class="text-end">'.new TaxReturnUi()->getCase($disposal['cases'][FixedAssetLib::LONG_GAIN]).'</td>';
						$h .= '<td class="text-end">'.new TaxReturnUi()->getCase($disposal['cases'][FixedAssetLib::LONG_LOSS]).'</td>';
					$h .= '</tr>';

				}

				$h .= '<tr class="tr-bold">';
					$h .= '<td>'.s("Total").'</td>';
					$h .= '<td class="text-end">'.new TaxReturnUi()->getCase($totals['cases'][FixedAssetLib::LONG_GAIN]).'</td>';
					$h .= '<td class="text-end">'.new TaxReturnUi()->getCase($totals['cases'][FixedAssetLib::LONG_LOSS]).'</td>';
				$h .= '</tr>';

				$h .= '<tr class="tr-bold">';
					$h .= '<td>'.$this->getLabel($key).'</td>';
					$h .= '<td colspan="2" class="text-end">'.\util\TextUi::number(abs($totals['long']), 0).'</td>';
				$h .= '</tr>';

			$h .= '</tbody>';

		$h .= '</table>';

		return new \Panel(
			id: 'panel-tax-return-detail',
			title: $this->getLabel($key),
			body: $h
		);

	}

	/**
	 * Les cessions de l'exercice qui portent des amortissements différés, classées ou non : l'écart entre
	 * leur valeur nette fiscale et leur valeur comptable ne dépend pas du prix.
	 */
	public function getDeferredDetail(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $totals): \Panel {

		return new \Panel(
			id: 'panel-tax-return-detail',
			title: $this->getLabel(ResultLib::DISPOSAL_DEFERRED),
			body: $this->getDisposalAmounts($eStructure, $eFinancialYear, s("Amortissements différés"), $totals['deferredDisposals'], $totals['deferred'])
		);

	}

	public function getLossDetail(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $key, array $totals): \Panel {

		[$rows, $total] = match($key) {
			ResultLib::LOSS_REINTEGRATED => [$totals['lossReintegratedDisposals'], $totals['lossReintegrated']],
			ResultLib::LOSS_DEDUCTED => [$totals['lossDeductedDisposals'], $totals['lossDeducted']],
		};

		return new \Panel(
			id: 'panel-tax-return-detail',
			title: $this->getLabel($key),
			body: $this->getDisposalAmounts($eStructure, $eFinancialYear, s("Valeur nette comptable"), $rows, $total)
		);

	}

	protected function getDisposalAmounts(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $amountLabel, array $rows, float $total): string {

		$h = '<p>';
			$h .= s("2139-Bis, cadre E, exercice {year}", ['year' => $eFinancialYear->getLabel()]);
		$h .= '</p>';

		$h .= '<table class="tr-even">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Cession").'</th>';
					$h .= '<th class="text-end">'.$amountLabel.'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				foreach($rows as ['disposal' => $disposal, 'amount' => $amount]) {

					$h .= '<tr>';
						$h .= '<td><a href="'.FixedAssetUi::urlDetailDisposal($eStructure, $eFinancialYear, $disposal).'">'.$disposal['accountLabel'].' '.encode($disposal['description']).'</a></td>';
						$h .= '<td class="text-end">'.new TaxReturnUi()->getCase($amount).'</td>';
					$h .= '</tr>';

				}

				$h .= '<tr class="tr-bold">';
					$h .= '<td>'.s("Total").'</td>';
					$h .= '<td class="text-end">'.new TaxReturnUi()->getCase($total).'</td>';
				$h .= '</tr>';

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	/**
	 * Le calcul des charges financières non déductibles (BOI-BIC-CHG-50-40-20120912 § 30) : les charges
	 * retenues compte par compte, les moyennes qui font le rapport, puis une période par mouvement.
	 *
	 * @param array $operatorDebit Le calcul de l'exercice (OperatorDebitLib::getByFinancialYear())
	 * @param array $descriptions Le libellé de chaque compte des charges retenues
	 * @param bool $isForm2143 La ligne se reporte en WO de la 2151, et non en FP de la 2139-B
	 */
	public function getOperatorDebitDetail(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $operatorDebit, array $descriptions, bool $isForm2143): \Panel {

		$isDebit = ($operatorDebit['balance'] < 0);

		$h = '<p>'.($isForm2143 ?
			s("2151, case WO, exercice {year}", ['year' => $eFinancialYear->getLabel()]) :
			s("2139-B, case FP, exercice {year}", ['year' => $eFinancialYear->getLabel()])
		).'</p>';

		if($operatorDebit['isOpeningUnknown']) {
			if($operatorDebit['eFinancialYearFirst']->empty()) {
				$h .= '<div class="util-block-todo">'.s("Cet exercice est le premier tenu dans Ouvretaferme. La part du solde débiteur d'ouverture due à vos prélèvements n'est pas connue, elle est donc comptée à 0 dans les prélèvements nets. Si vous la connaissez, corrigez le montant de la ligne.").'</div>';
			} else {
				$h .= '<div class="util-block-todo">'.s("Votre premier exercice tenu dans Ouvretaferme, celui de {year}, s'est ouvert sur un solde débiteur dont la part due à vos prélèvements n'est pas connue. Cette part a été comptée à 0 dans les prélèvements nets, et l'est encore dans le calcul de cet exercice. Si vous la connaissez, corrigez le montant de la ligne.", ['year' => $operatorDebit['eFinancialYearFirst']->getLabel()]).'</div>';
			}
		}

		$h .= '<table class="tr-even">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Calcul").'</th>';
					$h .= '<th class="text-end">'.s("Montant").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody class="tbody-group tbody-group-head">';
				$h .= '<tr class="tr-title">';
					$h .= '<td>'.s("Charges financières retenues").'</td>';
					$h .= '<td class="text-end">'.self::formatAmount($operatorDebit['charges']).'</td>';
				$h .= '</tr>';
			$h .= '</tbody>';

			$h .= '<tbody class="tbody-group-sub">';

				foreach($operatorDebit['accounts'] as $accountLabel => $account) {

					$accountLabel = (string)$accountLabel;

					$h .= '<tr class="tr-sub">';
						$h .= '<td>';
							$h .= new \overview\CommonUi()->getDropdownClass($eStructure, $eFinancialYear, $accountLabel, $descriptions[$accountLabel]).' '.encode($descriptions[$accountLabel]);
							if($account['hasDiscount']) {
								$h .= '<br><span class="font-sm">'.s("Les frais d'escompte ne sont pas séparés des agios dans ce compte, et sont comptés avec eux alors qu'ils n'ont pas à l'être. S'il y en a, corrigez le montant de la ligne.").'</span>';
							}
						$h .= '</td>';
						$h .= '<td class="text-end">'.self::formatAmount($account['amount']).'</td>';
					$h .= '</tr>';

				}

			$h .= '</tbody>';

			$h .= '<tbody>';

				$h .= '<tr>';
					if($isDebit) {
						$h .= '<td>'.s("Solde débiteur moyen du compte de l'exploitant").'</td>';
						$h .= '<td class="text-end">'.self::formatAmount(-$operatorDebit['balance']).'</td>';
					} else {
						$h .= '<td>'.s("Solde moyen du compte de l'exploitant, créditeur").'</td>';
						$h .= '<td class="text-end">'.self::formatAmount($operatorDebit['balance']).'</td>';
					}
				$h .= '</tr>';

				$h .= '<tr>';
					$h .= '<td>';
						$h .= s("Prélèvements nets moyens");
						if($operatorDebit['openingWithdrawals'] > 0) {
							$h .= '<br><span class="util-annotation">'.s("dont {value} de solde d'ouverture", ['value' => self::formatAmount($operatorDebit['openingWithdrawals'])]).'</span>';
						}
					$h .= '</td>';
					$h .= '<td class="text-end">'.self::formatAmount($operatorDebit['withdrawals']).'</td>';
				$h .= '</tr>';

				if($isDebit) {
					$h .= '<tr>';
						$h .= '<td>'.s("Base retenue").'</td>';
						$h .= '<td class="text-end">'.self::formatAmount($operatorDebit['base']).'</td>';
					$h .= '</tr>';
				}

				$h .= '<tr>';
					$h .= '<td>'.s("Prêts et avances moyens").'</td>';
					$h .= '<td class="text-end">'.self::formatAmount($operatorDebit['loans']).'</td>';
				$h .= '</tr>';

				$h .= '<tr class="tr-bold">';
					$h .= '<td>';
						$h .= $this->getLabel(ResultLib::OPERATOR_DEBIT);
						if($isDebit) {
							$h .= '<br><span class="font-sm">';
								$h .= s("{charges} × {base} ÷ {loans}", [
									'charges' => self::formatAmount($operatorDebit['charges']),
									'base' => self::formatAmount($operatorDebit['base']),
									'loans' => self::formatAmount($operatorDebit['loans']),
								]);
								if($operatorDebit['isCapped']) {
									$h .= ', '.s("plafonné aux charges retenues");
								}
							$h .= '</span>';
						}
					$h .= '</td>';
					$h .= '<td class="text-end">'.self::formatAmount($operatorDebit['amount']).'</td>';
				$h .= '</tr>';

			$h .= '</tbody>';

		$h .= '</table>';

		if($operatorDebit['periods'] !== []) {

			$h .= '<h3 class="mt-2">'.s("Périodes").'</h3>';

			$h .= '<div class="util-overflow-sm">';
				$h .= '<table class="tr-even">';

					$h .= '<thead>';
						$h .= '<tr>';
							$h .= '<th>'.s("Du").'</th>';
							$h .= '<th>'.s("Au").'</th>';
							$h .= '<th class="text-end">'.s("Jours").'</th>';
							$h .= '<th class="text-end">'.s("Solde").'</th>';
							$h .= '<th class="text-end">'.s("Prélèvements nets cumulés").'</th>';
							$h .= '<th class="text-end">'.s("Prêts et avances").'</th>';
						$h .= '</tr>';
					$h .= '</thead>';

					$h .= '<tbody>';

						foreach($operatorDebit['periods'] as $period) {

							$h .= '<tr>';
								$h .= '<td>'.\util\DateUi::numeric($period['from']).'</td>';
								$h .= '<td>'.\util\DateUi::numeric($period['to']).'</td>';
								$h .= '<td class="text-end">'.$period['weight'].'</td>';
								$h .= '<td class="text-end">'.self::formatBalance($period['balance']).'</td>';
								$h .= '<td class="text-end">'.self::formatAmount($period['withdrawals']).'</td>';
								$h .= '<td class="text-end">'.self::formatAmount($period['loans']).'</td>';
							$h .= '</tr>';

						}

					$h .= '</tbody>';

				$h .= '</table>';
			$h .= '</div>';

		}

		return new \Panel(
			id: 'panel-tax-return-detail',
			title: $this->getLabel(ResultLib::OPERATOR_DEBIT),
			body: $h
		);

	}

	/**
	 * Le calcul des créances du bilan d'entrée (article 72 E bis du CGI) : chaque créance hors taxes, les
	 * dépréciations d'ouverture qui s'en retranchent, puis la base et l'abattement.
	 *
	 * @param array $receivables Le calcul de l'exercice (TaxSystemChangeLib::getReceivables())
	 * @param array $descriptions Le libellé de chaque compte, qui nomme une créance sans tiers
	 * @param bool $isForm2143 La ligne se reporte en WO de la 2151, et non en FP de la 2139-B
	 */
	public function getEntryReceivablesDetail(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $receivables, array $descriptions, bool $isForm2143): \Panel {

		$h = '<p>'.($isForm2143 ?
			s("2151, case WO, exercice {year}", ['year' => $eFinancialYear->getLabel()]) :
			s("2139-B, case FP, exercice {year}", ['year' => $eFinancialYear->getLabel()])
		).'</p>';

		if($receivables['isUnknown']) {
			$h .= '<div class="util-block-todo">'.s("La TVA de certaines créances n'est pas retrouvée, et elles sont comptées pour leur montant TTC. Si vous connaissez leur montant hors taxes, corrigez le montant de la ligne.").'</div>';
		}

		$h .= '<table class="tr-even">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Créance").'</th>';
					$h .= '<th class="text-end">'.s("TTC").'</th>';
					$h .= '<th class="text-end">'.s("Hors taxes").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				foreach($receivables['receivables'] as $receivable) {

					$h .= '<tr>';
						$h .= '<td>';
							$h .= $this->getReceivableName($eStructure, $eFinancialYear, $receivable, $descriptions);
							$annotations = array_filter([
								($receivable['document'] === NULL) ? NULL : encode($receivable['document']),
								$receivable['isUnknown'] ? s("comptée TTC") : NULL,
							]);
							if($annotations !== []) {
								$h .= '<div class="util-annotation">'.implode(', ', $annotations).'</div>';
							}
						$h .= '</td>';
						$h .= '<td class="text-end">'.\util\TextUi::number($receivable['amount'], 2).'</td>';
						$h .= '<td class="text-end">'.\util\TextUi::number($receivable['ht'], 2).'</td>';
					$h .= '</tr>';

				}

				foreach($receivables['depreciations'] as $depreciation) {

					$h .= '<tr>';
						$h .= '<td>';
							$h .= s("Dépréciation").' '.$this->getReceivableName($eStructure, $eFinancialYear, $depreciation, $descriptions);
							if($depreciation['document'] !== NULL) {
								$h .= '<div class="util-annotation">'.encode($depreciation['document']).'</div>';
							}
						$h .= '</td>';
						$h .= '<td class="text-end">'.\util\TextUi::none().'</td>';
						$h .= '<td class="text-end">'.\util\TextUi::number(-$depreciation['amount'], 2).'</td>';
					$h .= '</tr>';

				}

				$h .= '<tr class="tr-bold">';
					$h .= '<td colspan="2">'.s("Créances retenues hors taxes").'</td>';
					$h .= '<td class="text-end">'.\util\TextUi::number($receivables['base'], 2).'</td>';
				$h .= '</tr>';

				$h .= '<tr class="tr-bold">';
					$h .= '<td colspan="2">';
						$h .= $this->getLabel(ResultLib::ENTRY_RECEIVABLES);
						$h .= '<div class="util-annotation">'.s("{base} × {rate} %", ['base' => \util\TextUi::number($receivables['base'], 2), 'rate' => TaxSystemChangeLib::RECEIVABLES_RATE]).'</div>';
					$h .= '</td>';
					$h .= '<td class="text-end">'.self::formatAmount($receivables['amount']).'</td>';
				$h .= '</tr>';

			$h .= '</tbody>';

		$h .= '</table>';

		return new \Panel(
			id: 'panel-tax-return-detail',
			title: $this->getLabel(ResultLib::ENTRY_RECEIVABLES),
			body: $h
		);

	}

	/**
	 * Une créance se nomme par son tiers, et à défaut par son compte, comme une ligne du compte de l'exploitant.
	 */
	public function getReceivableName(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $receivable, array $descriptions): string {

		if($receivable['thirdParty'] !== NULL) {
			return encode($receivable['thirdParty']);
		}

		$accountLabel = (string)$receivable['accountLabel'];

		return new \overview\CommonUi()->getDropdownClass($eStructure, $eFinancialYear, $accountLabel, $descriptions[$accountLabel]).' '.encode($descriptions[$accountLabel]);

	}

	/**
	 * Les subventions d'équipement attribuées sous le micro-BA (BOI-BA-REG-40-10-10 § 460), chacune avec la date de
	 * sa décision d'attribution et sa reprise de l'exercice.
	 *
	 * @param array $grants Le calcul de l'exercice (TaxSystemChangeLib::getGrants())
	 * @param bool $isForm2143 La ligne se reporte en WZ de la 2151, et non en FR de la 2139-B
	 */
	public function getMicroGrantsDetail(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $grants, bool $isForm2143): \Panel {

		$h = '<p>'.($isForm2143 ?
			s("2151, case WZ, exercice {year}", ['year' => $eFinancialYear->getLabel()]) :
			s("2139-B, case FR, exercice {year}", ['year' => $eFinancialYear->getLabel()])
		).'</p>';

		$h .= '<table class="tr-even">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Subvention").'</th>';
					$h .= '<th>'.s("Décision d'attribution").'</th>';
					$h .= '<th class="text-end">'.s("Reprise de l'exercice").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				foreach($grants['grants'] as $grant) {

					$h .= '<tr>';
						$h .= '<td><a href="'.\structure\StructureUi::urlConnected('/immobilisation/'.$grant['asset'], $eStructure).'">'.encode($grant['description']).'</a></td>';
						$h .= '<td>'.\util\DateUi::numeric($grant['date']).'</td>';
						$h .= '<td class="text-end">'.\util\TextUi::number($grant['amount'], 2).'</td>';
					$h .= '</tr>';

				}

				$h .= '<tr class="tr-bold">';
					$h .= '<td colspan="2">'.$this->getLabel(ResultLib::MICRO_GRANTS).'</td>';
					$h .= '<td class="text-end">'.self::formatAmount($grants['amount']).'</td>';
				$h .= '</tr>';

			$h .= '</tbody>';

		$h .= '</table>';

		return new \Panel(
			id: 'panel-tax-return-detail',
			title: $this->getLabel(ResultLib::MICRO_GRANTS),
			body: $h
		);

	}

	/**
	 * Les subventions d'équipement non encore rapportées du dernier exercice au réel (CGI ann. III, art. 38 sexdecies
	 * OD), chacune avec son montant, ce qu'elle a déjà rapporté et son reste, sous l'écart avec les comptes 13 quand il y
	 * en a un.
	 *
	 * @param array $grantsLeft Le calcul de l'exercice (TaxSystemChangeLib::getGrantsLeft())
	 * @param array $gap L'écart des fiches et des comptes 13 (TaxReturnLib, `grantsAccounts`), vide sans écart
	 * @param bool $isForm2143 La ligne se reporte en WO de la 2151, et non en FP de la 2139-B
	 */
	public function getGrantsLeftDetail(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $grantsLeft, array $gap, bool $isForm2143): \Panel {

		$h = '<p>'.($isForm2143 ?
			s("2151, case WO, exercice {year}", ['year' => $eFinancialYear->getLabel()]) :
			s("2139-B, case FP, exercice {year}", ['year' => $eFinancialYear->getLabel()])
		).'</p>';

		if($gap !== []) {

			$register = '<a href="'.\structure\StructureUi::urlFinancialYear($eFinancialYear, $eStructure).'/immobilisations?tab=grant">'.s("registre des immobilisations").'</a>';

			$h .= '<div class="util-block-todo">';
				if($gap['isEmpty']) {
					$h .= s("Vos comptes 13 montrent {value} de subventions d'équipement au {date}, mais aucune fiche de subvention ne les décrit. Créez une fiche par subvention reçue au {register}, ou saisissez vous-même le montant de la ligne.", [
						'value' => \util\TextUi::money($gap['accounts']),
						'date' => \util\DateUi::numeric($gap['date']),
						'register' => $register,
					]);
				} else {
					$h .= s("D'après vos fiches de subvention, {grants} ne sont pas encore imposés, alors que vos comptes 13 montrent {accounts} de subventions au {date}. Vérifiez au {register} qu'il y a une fiche par subvention reçue, avec son bon montant, ou corrigez vous-même le montant de la ligne.", [
						'grants' => \util\TextUi::money($gap['grants']),
						'accounts' => \util\TextUi::money($gap['accounts']),
						'date' => \util\DateUi::numeric($gap['date']),
						'register' => $register,
					]);
				}
			$h .= '</div>';

		}

		if($grantsLeft['hasToAllocate']) {
			$h .= '<div class="util-block-todo">'.s("Seule une subvention qui finance une immobilisation reste à imposer ici. Ouvrez la fiche de chaque subvention qui n'est rattachée à aucune immobilisation pour l'y rattacher, ou corrigez vous-même le montant de la ligne si la subvention n'en finance aucune.").'</div>';
		}

		if($grantsLeft['grants'] !== []) {

			$h .= '<table class="tr-even">';

				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th>'.s("Subvention").'</th>';
						$h .= '<th>'.s("Décision d'attribution").'</th>';
						$h .= '<th class="text-end hide-sm-down">'.s("Montant").'</th>';
						$h .= '<th class="text-end hide-sm-down">'.s("Déjà imposé").'</th>';
						$h .= '<th class="text-end">'.s("Pas encore imposé").'</th>';
					$h .= '</tr>';
				$h .= '</thead>';

				$h .= '<tbody>';

					foreach($grantsLeft['grants'] as $grant) {

						$h .= '<tr>';
							$h .= '<td>';
								$h .= '<a href="'.\structure\StructureUi::urlConnected('/immobilisation/'.$grant['asset'], $eStructure).'">'.encode($grant['description']).'</a>';
								if($grant['toAllocate']) {
									$h .= '<div class="util-annotation">'.s("Aucune immobilisation rattachée").'</div>';
								}
							$h .= '</td>';
							$h .= '<td>'.(($grant['date'] === NULL) ? '' : \util\DateUi::numeric($grant['date'])).'</td>';
							$h .= '<td class="text-end hide-sm-down">'.\util\TextUi::number($grant['value'], 2).'</td>';
							$h .= '<td class="text-end hide-sm-down">'.\util\TextUi::number($grant['reported'], 2).'</td>';
							$h .= '<td class="text-end">'.\util\TextUi::number($grant['left'], 2).'</td>';
						$h .= '</tr>';

					}

					$h .= '<tr class="tr-bold">';
						$h .= '<td colspan="2">'.s("Part pas encore imposée").'</td>';
						$h .= '<td class="hide-sm-down"></td>';
						$h .= '<td class="hide-sm-down"></td>';
						$h .= '<td class="text-end">'.self::formatAmount($grantsLeft['amount']).'</td>';
					$h .= '</tr>';

				$h .= '</tbody>';

			$h .= '</table>';

		}

		return new \Panel(
			id: 'panel-tax-return-detail',
			title: $this->getLabel(ResultLib::GRANTS_LEFT),
			body: $h
		);

	}

	/** Un montant du détail en euros entiers. */
	private static function formatAmount(float $value): string {
		return \util\TextUi::number($value, 0);
	}

	/**
	 * Un solde du compte de l'exploitant en euros entiers, suivi de son sens. Le solde arrive
	 * crédit positif, et un solde qui s'arrondit à zéro n'a pas de sens à dire.
	 */
	private static function formatBalance(float $balance): string {

		$value = (int)round($balance);

		if($value === 0) {
			return '0';
		}

		return \util\TextUi::number(abs($value), 0).' '.(($value < 0) ? s("débiteur") : s("créditeur"));

	}

	protected function sum(array $lines): int {
		return array_sum(array_map(fn($line) => (int)$line['value'], $lines));
	}

}
?>
