<?php
namespace taxReturn;

/**
 * Le cadre F de la 2139-Ter en montants (incrément 4 de la liasse fiscale, R97 à R99, R108), selon la
 * planche validée le 26/09/2026 (direction C, scènes fc1, v1, e1, e2) :
 * - une ligne par associé, dans l'ordre de la liste, et une ligne de total ;
 * - chaque part se saisit manuellement dans sa cellule, comme une case de la 2139-B (R66), avec son
 *   calcul et le retour au calcul sous le champ ;
 * - hors saisie, une part pré-calculée ouvre son calcul (R108) ;
 * - le total du résultat qui ne vaut pas g ou h passe en couleur d'alerte (scène e1).
 *
 * Le tableau entier se rend à chaque geste qui peut faire varier toutes les parts : une part dépend des
 * associés, de la page 1 (g ou h, 2 a, le net de la ligne 7) et de FM. Une part saisie ne rend que ses
 * cellules et la ligne de total, le calcul d'une part ne lisant que les saisies de son associé
 * (ShareLib::compute()) : rendre le tableau refermerait la cellule qu'on a pu ouvrir pendant l'envoi.
 */
class ShareUi {

	public static function urlUpdate(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): string {
		return TaxReturnUi::url($eStructure, $eFinancialYear).':doUpdateShare';
	}

	public static function urlDetail(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, Associate $eAssociate, string $code): string {
		return TaxReturnUi::url($eStructure, $eFinancialYear).':detailShare?associate='.$eAssociate['id'].'&code='.$code;
	}

	/**
	 * Le cadre F de la 2139-Ter, ou la répartition du cadre C du 2143-SD, qui demande les mêmes parts, ou son bloc vide
	 * quand la structure n'a encore aucun associé : la liste au-dessus porte alors l'appel à ajouter le premier
	 * (scène v1).
	 */
	public function getShares(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $form, \Collection $cAssociate, array $shares, bool $isWritable): string {

		$h = '<div id="tax-return-shares">';

		if($cAssociate->notEmpty()) {

			$h .= new TaxReturnUi()->getForm(
				'<h3>'.match($form) {
					TaxReturnLib::FORM_2139 => s("Cadre F · Répartition entre les associés"),
					TaxReturnLib::FORM_2143 => s("Cadre C · Répartition entre les associés"),
				}.'</h3>',
				$this->getTable($eStructure, $eFinancialYear, $cAssociate, $shares, $isWritable)
			);

		}

		$h .= '</div>';

		return $h;

	}

	/**
	 * La 2139-C (R103, scènes k1 et k2) : le compte des associés par nature avec leurs parts, puis ceux qui
	 * détiennent au moins 10 % du capital. Sans associé, elle est à renseigner et non néant (R70, CL-114) :
	 * l'appel à ajouter le premier, qui s'ajoute depuis la même fiche que le cadre F.
	 *
	 * La 2153 de la 2143 en a la forme.
	 *
	 * @param array $capital La 2139-C ou la 2153 (ShareLib::getCapital())
	 */
	public function getCapital(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $form, array $capital, bool $isWritable): string {

		$uiTaxReturn = new TaxReturnUi();

		$h = '<div id="tax-return-capital">';

		if($capital['isEmpty']) {

			if($isWritable) {

				$empty = \main\DesignUi::getBlockEmpty(
					s("Aucun associé pour l'exercice {year}", ['year' => $eFinancialYear->getLabel()]),
					match($form) {
						TaxReturnLib::FORM_2139 => s("La 2139-C reprend les associés du cadre F de la 2139-Ter."),
						TaxReturnLib::FORM_2143 => s("La 2153 reprend les associés du cadre C du 2143-SD."),
					},
					'<a href="'.AssociateUi::urlCreate($eStructure, $eFinancialYear).'" class="btn btn-primary">'.\Asset::icon('plus-circle').' '.s("Ajouter un associé").'</a>'
				);

				$h .= $uiTaxReturn->getForm($empty);

			} else {
				$h .= $uiTaxReturn->getForm('<h3>'.s("Composition du capital").'</h3><p class="util-empty">'.s("Aucun associé pour l'exercice {year}", ['year' => $eFinancialYear->getLabel()]).'</p>');
			}

		} else {

			$cAssociateListed = $capital['cAssociateListed'];

			$header = '<h3>'.s("Composition du capital").'</h3>';
			$header .= '<dl class="util-presentation util-presentation-2 mb-2">';
				$header .= '<dt>'.s("Associés personnes physiques").'</dt>';
				$header .= '<dd>'.$this->getCapitalTotal($capital['totals'][Associate::NATURAL]).'</dd>';
				$header .= '<dt>'.s("Associés personnes morales").'</dt>';
				$header .= '<dd>'.$this->getCapitalTotal($capital['totals'][Associate::LEGAL]).'</dd>';
			$header .= '</dl>';

			$header .= '<h3>'.s("Associés détenant au moins 10 % du capital").' '.\main\DesignUi::getCounter($cAssociateListed->count()).'</h3>';

			if($cAssociateListed->empty()) {
				$h .= $uiTaxReturn->getForm($header.'<p class="util-empty">'.s("Aucun associé ne détient 10 % du capital ou plus").'</p>');
			} else {
				$h .= $uiTaxReturn->getForm($header, $this->getCapitalTable($eStructure, $eFinancialYear, $form, $cAssociateListed, $isWritable));
			}

		}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le 2033-F : le nombre d'associés et leurs parts, par nature et au total, puis ceux qui détiennent au moins 10 %
	 * du capital, sans naissance (R4 du lot 2065). Sans associé, la liste au-dessus porte l'appel à ajouter le premier.
	 *
	 * @param array $capital Le 2033-F (ShareLib::getCapital2033())
	 */
	public function getCapital2033(array $capital): string {

		$uiTaxReturn = new TaxReturnUi();

		$h = '<div id="tax-return-capital">';

		if($capital['isEmpty'] === FALSE) {

			$h .= $uiTaxReturn->getForm('<h3>'.s("Composition du capital").'</h3>', $this->getCapitalCases($capital['totals']));

			$cAssociateListed = $capital['cAssociateListed'];

			$header = \main\DesignUi::getTitle('h3', s("Associés détenant au moins 10 % du capital").' '.\main\DesignUi::getCounter($cAssociateListed->count()));

			if($cAssociateListed->empty()) {
				$h .= $uiTaxReturn->getForm($header.'<p class="util-empty">'.s("Aucun associé ne détient 10 % du capital ou plus").'</p>');
			} else {
				$h .= $uiTaxReturn->getForm($header, $this->getCapitalTable2033($cAssociateListed));
			}

		}

		$h .= '</div>';

		return $h;

	}

	protected function getCapitalCases(array $totals): string {

		$h = '<table class="vat-cerfa tax-return-amounts">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th class="vat-cerfa-title"></th>';
					$h .= '<th class="vat-cerfa-title"></th>';
					$h .= '<th class="vat-cerfa-title text-center">'.s("Associés").'</th>';
					$h .= '<th class="vat-cerfa-title"></th>';
					$h .= '<th class="vat-cerfa-title text-center">'.s("Parts").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			foreach(Form2033_2026Lib::CAPITAL as $nature => [$countCode, $sharesCode]) {

				$total = $totals[$nature];

				$h .= '<tbody>';
					$h .= '<tr'.($nature === ShareLib::TOTAL ? ' class="tr-bold"' : '').'>';
						$h .= '<td>'.match($nature) {
							Associate::LEGAL => s("Personnes morales"),
							Associate::NATURAL => s("Personnes physiques"),
							ShareLib::TOTAL => s("Total"),
						}.'</td>';
						$h .= '<td class="vat-cerfa-identifier">'.$countCode.'</td>';
						$h .= '<td class="vat-cerfa-input text-end">'.($total['count'] === 0 ? '' : \util\TextUi::number($total['count'], 0)).'</td>';
						$h .= '<td class="vat-cerfa-identifier">'.$sharesCode.'</td>';
						$h .= '<td class="vat-cerfa-input text-end">'.($total['shares'] === 0 ? '' : \util\TextUi::number($total['shares'], 0)).'</td>';
					$h .= '</tr>';
				$h .= '</tbody>';

			}

		$h .= '</table>';

		return $h;

	}

	protected function getCapitalTable2033(\Collection $cAssociate): string {

		$uiAssociate = new AssociateUi();

		$h = '<table class="vat-cerfa tax-return-amounts tax-return-partners">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th class="vat-cerfa-title">'.s("Associé").'</th>';
					$h .= '<th class="vat-cerfa-title">'.s("Adresse").'</th>';
					$h .= '<th class="vat-cerfa-title text-center">'.s("Détention").'</th>';
					$h .= '<th class="vat-cerfa-title text-center">'.s("Parts").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				foreach($cAssociate as $eAssociate) {

					$h .= '<tr>';
						$h .= '<td class="tax-return-partner">';
							$h .= '<b>'.encode($eAssociate->getName()).'</b>';
							$h .= '<div class="font-sm">'.AssociateUi::p('type')->values[$eAssociate['type']].'</div>';
						$h .= '</td>';
						$h .= '<td>'.encode($uiAssociate->getAddress($eAssociate)).'</td>';
						$h .= '<td class="vat-cerfa-input text-end">'.\util\TextUi::pc($eAssociate['capitalShare'], 2, fixed: TRUE).'</td>';
						$h .= '<td class="vat-cerfa-input text-end">'.\util\TextUi::number($eAssociate['shares'], 0).'</td>';
					$h .= '</tr>';

				}

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	protected function getCapitalTotal(array $total): string {

		if($total['count'] === 0) {
			return s("Aucun");
		}

		return p("{count}, pour {value} part", "{count}, pour {value} parts", $total['shares'], ['count' => $total['count'], 'value' => \util\TextUi::number($total['shares'], 0)]);

	}

	/**
	 * La 2139-C montre la naissance d'un associé personne physique, la 2153 non : à la 2143, sans dépôt EDI, rien ne
	 * transmettrait la naissance, qui ne se saisit donc pas (C1 du lot 2143).
	 */
	protected function getCapitalTable(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $form, \Collection $cAssociate, bool $isWritable): string {

		$uiAssociate = new AssociateUi();
		$hasBirth = ($form === TaxReturnLib::FORM_2139);

		$h = '<table class="vat-cerfa tax-return-amounts tax-return-partners">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th class="vat-cerfa-title">'.s("Associé").'</th>';
					if($hasBirth) {
						$h .= '<th class="vat-cerfa-title">'.s("Naissance").'</th>';
					}
					$h .= '<th class="vat-cerfa-title">'.s("Adresse").'</th>';
					$h .= '<th class="vat-cerfa-title text-center">'.s("Détention").'</th>';
					$h .= '<th class="vat-cerfa-title text-center">'.s("Parts").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				foreach($cAssociate as $eAssociate) {

					$name = encode($eAssociate->getName());
					$name = $isWritable ? '<a href="'.AssociateUi::urlUpdate($eStructure, $eFinancialYear, $eAssociate).'">'.$name.'</a>' : $name;

					$h .= '<tr>';
						$h .= '<td class="tax-return-partner">';
							if($eAssociate->isNatural()) {
								$h .= AssociateUi::p('title')->values[$eAssociate['title']].' '.$name;
							} else {
								$h .= $name;
								if($eAssociate['siren'] !== NULL) {
									$h .= '<div class="font-sm">'.s("SIREN {value}", SubsidiaryUi::getSiren($eAssociate['siren'])).'</div>';
								}
							}
						$h .= '</td>';
						if($hasBirth) {
							$h .= '<td>';
								// Un associé repris d'un exercice à la 2033 n'a pas de naissance, que le contrôle 049 demande
								if(
									$eAssociate->isNatural() and
									$eAssociate['birthDate'] !== NULL
								) {
									$h .= \util\DateUi::numeric($eAssociate['birthDate']);
									$h .= '<br><span class="font-sm">'.$uiAssociate->getBirthPlace($eAssociate).'</span>';
								}
							$h .= '</td>';
						}
						$h .= '<td class="tax-return-partner">'.encode($uiAssociate->getAddress($eAssociate)).'</td>';
						$h .= '<td class="vat-cerfa-input text-end">'.\util\TextUi::pc($eAssociate['capitalShare'], 2, fixed: TRUE).'</td>';
						$h .= '<td class="vat-cerfa-input text-end">'.\util\TextUi::number($eAssociate['shares'], 0).'</td>';
					$h .= '</tr>';

				}

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	protected function getTable(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, \Collection $cAssociate, array $shares, bool $isWritable): string {

		$h = '<table class="vat-cerfa tax-return-amounts tax-return-partners">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th rowspan="2" class="vat-cerfa-title">'.s("Associé").'</th>';
					foreach(array_keys(ShareLib::CODES) as $code) {
						$h .= ($code === ShareLib::RESULT) ?
							'<th colspan="2" class="vat-cerfa-title text-center">'.$this->getLabel($code).'</th>' :
							'<th rowspan="2" class="vat-cerfa-title text-center">'.$this->getLabel($code).'</th>';
					}
				$h .= '</tr>';
				$h .= '<tr>';
					$h .= '<th class="vat-cerfa-title text-center">'.s("Bénéfice").'</th>';
					$h .= '<th class="vat-cerfa-title text-center">'.s("Déficit").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				foreach($cAssociate as $eAssociate) {

					$h .= '<tr>';
						$h .= '<td class="tax-return-partner">';
							$h .= $isWritable ? '<a href="'.AssociateUi::urlUpdate($eStructure, $eFinancialYear, $eAssociate).'">'.encode($eAssociate->getName()).'</a>' : encode($eAssociate->getName());
						$h .= '</td>';
						foreach($shares['associates'][$eAssociate['id']] as $code => $case) {
							foreach(self::getColumns($code) as $column) {
								$h .= $this->getCell($eStructure, $eFinancialYear, $eAssociate, $code, $case, $isWritable, $column);
							}
						}
					$h .= '</tr>';

				}

				$h .= '<tr class="tr-bold" id="tax-return-shares-total">';
					$h .= $this->getTotalCells($eFinancialYear, $shares);
				$h .= '</tr>';

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	/**
	 * Les sous-colonnes d'une part : le résultat s'écrit en bénéfice et en déficit (R97, e7), les autres
	 * parts sur une seule colonne.
	 */
	public static function getColumns(string $code): array {
		return ($code === ShareLib::RESULT) ? [ShareLib::PROFIT, ShareLib::DEFICIT] : [NULL];
	}

	public static function getCellId(Associate $eAssociate, string $code, ?string $column): string {
		return 'tax-return-share-cell-'.$eAssociate['id'].'-'.$code.($column === NULL ? '' : '-'.$column);
	}

	public function getTotalCells(\financialYear\FinancialYear $eFinancialYear, array $shares): string {

		$h = '<td>'.s("Total").'</td>';
		foreach($shares['totals'] as $code => $total) {

			if($code === ShareLib::RESULT) {

				// Un écart se lit dans la sous-colonne du signe de la ligne 5, à 0 quand aucune part n'y est
				foreach($shares['resultColumns']['totals'] as $column => $columnTotal) {

					$isGap = ($column === $shares['resultColumns']['gap']);

					$h .= '<td class="vat-cerfa-input text-end'.($isGap ? ' color-warning' : '').'">';
						$h .= $this->getValue($columnTotal, $isGap ? '0' : '');
						$h .= $this->getTodayTotal($eFinancialYear, $column);
					$h .= '</td>';
				}

			} else {
				$h .= '<td class="vat-cerfa-input text-end">'.$this->getValue($total).$this->getToday($eFinancialYear, 'total', $code).'</td>';
			}

		}

		return $h;

	}

	protected function getCell(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, Associate $eAssociate, string $code, array $case, bool $isWritable, ?string $column = NULL): string {
		return '<td class="'.$this->getCellClass($case, $column).'"'.($isWritable ? ' id="'.self::getCellId($eAssociate, $code, $column).'"' : '').'>'.$this->getCellContent($eStructure, $eFinancialYear, $eAssociate, $code, $case, $isWritable, $column).'</td>';
	}

	/**
	 * La classe d'une cellule et son contenu se rendent à part : une part saisie les remplace dans la cellule,
	 * un <td> isolé ne pouvant pas remplacer le sien (Element.renderOuter(), framework/util/static/js/lime.js).
	 */
	public function getCellClass(array $case, ?string $column): string {
		return 'vat-cerfa-input text-end'.(($case['isManual'] and $this->inColumn($case['value'], $column) !== NULL) ? ' tax-return-manual' : '');
	}

	/**
	 * Une part : le calcul barré devant une saisie manuelle, et « Saisir » seul pour une part sans base
	 * comme pour le crédit d'impôt vide (R114).
	 *
	 * La part du résultat s'écrit sur deux sous-colonnes qui ne parlent chacune que de leur signe, en valeur
	 * absolue, comme les colonnes 1 et 2 de la page 1 (R97, e7). La part saisie, le calcul barré avec son
	 * lien « Calcul … » et la ligne d'aujourd'hui vont chacun dans la sous-colonne de leur propre signe,
	 * « Revenir au calcul » dans celle de la part. Les deux sous-colonnes ouvrent la saisie, et une saisie
	 * dans l'une vide l'autre puisqu'il n'y a qu'une part.
	 */
	public function getCellContent(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, Associate $eAssociate, string $code, array $case, bool $isWritable, ?string $column): string {

		$value = $this->inColumn($case['value'], $column);
		// Une saisie sur une part sans calcul garde un calcul barré, écrit 0 (R67)
		$computed = $case['isManual'] ? $this->inColumn($case['computed'] ?? 0, $column) : NULL;

		$valueText = $this->getValue($value);

		$url = ($case['nature'] === ResultLib::PRECOMPUTED and TaxReturnUi::isPhoto($eFinancialYear) === FALSE) ? self::urlDetail($eStructure, $eFinancialYear, $eAssociate, $code) : NULL;

		$read = function(string $html) use($url): string {

			if($url === NULL or $html === '') {
				return $html;
			}

			return '<a href="'.$url.'">'.$html.'</a>';

		};

		// Le calcul barré peut tomber dans la sous-colonne vide, hors de la teinte d'une case saisie qui l'atténue
		$struck = ($computed === NULL) ? '' : '<span class="util-strikethrough color-muted">'.$this->getValue($computed, '0').'</span>';

		if($case['isManual'] and $value !== NULL) {
			$view = ($struck === '' ? '' : $struck.' ').($isWritable ? \main\QuickInlineUi::open($valueText) : $read($valueText));
		} else if($value === NULL) {
			// Seul dans sa cellule, le calcul barré ouvre la saisie, et sans lui rien ne se lirait à cliquer
			if($isWritable) {
				$view = ($struck === '') ? \main\QuickInlineUi::action(s("Saisir")) : \main\QuickInlineUi::open($struck);
			} else {
				$view = $struck;
			}
		} else {
			$view = $isWritable ? \main\QuickInlineUi::open($valueText) : $read($valueText);
		}

		$entry = ($case['isManual'] and $value !== NULL) ? TaxReturnUi::getManualEntry($case['entry']) : '';

		if($isWritable === FALSE) {
			return $view.$entry.$this->getToday($eFinancialYear, (string)$eAssociate['id'], $code, $column);
		}

		$id = 'tax-return-share-'.$eAssociate['id'].'-'.$code.($column === NULL ? '' : '-'.$column);

		$links = [];

		if($computed !== NULL) {
			$links[] = s("Calcul {value}", ['value' => $this->getValue($computed, '0')]);
		}

		if($case['isManual'] and $value !== NULL) {
			$links[] = '<a data-ajax="'.self::urlUpdate($eStructure, $eFinancialYear).'" post-associate="'.$eAssociate['id'].'" post-code="'.$code.'" post-value="">'.s("Revenir au calcul").'</a>';
		}

		// Sans saisie manuelle, le calcul est la part elle-même
		if(
			$url !== NULL and
			($computed !== NULL or ($case['isManual'] === FALSE and $value !== NULL))
		) {
			$links[] = '<a href="'.$url.'">'.s("Voir le calcul").'</a>';
		}

		$parameters = ['associate' => $eAssociate['id'], 'code' => $code];

		if($column !== NULL) {
			$parameters['column'] = $column;
		}

		$h = \main\QuickInlineUi::get(
			$id,
			$view,
			self::urlUpdate($eStructure, $eFinancialYear),
			$parameters,
			$this->getField($value)
		);
		$h .= $entry;
		if($links !== []) {
			$h .= \main\QuickInlineUi::linked($id, implode(' · ', $links), 'div', 'font-sm');
		}

		return $h;

	}

	/**
	 * Le champ d'une part, toujours positif ou nul : la part du résultat se saisit en valeur absolue dans la
	 * sous-colonne de son signe (R97, e7).
	 */
	protected function getField(?int $value): string {

		$form = new \util\FormUi();

		return $form->inputGroup(
			$form->number('value', $value, ['min' => 0]).
			$form->unit('€'),
			['class' => 'tax-return-share']
		);

	}

	/**
	 * Une part telle que l'imprimé l'écrit : une part négative entre parenthèses (R13).
	 */
	public function getValue(?int $value, string $empty = ''): string {

		if($value === NULL) {
			return $empty;
		}

		$number = \util\TextUi::number(abs($value), 0);

		return ($value < 0) ? '('.$number.')' : $number;

	}

	protected function getToday(\financialYear\FinancialYear $eFinancialYear, string $row, string $code, ?string $column = NULL): string {

		return TaxReturnUi::getTodayRow($eFinancialYear, 'shares', $row, $code, function(int $value) use($column): ?string {

			$value = $this->inColumn($value, $column);

			return ($value === NULL) ? NULL : $this->getValue($value, '0');

		});

	}

	/**
	 * Le total d'aujourd'hui d'une sous-colonne du résultat, comparé sous-colonne par sous-colonne
	 * (TaxReturnLib::getRowValues()) : il est déjà en valeur absolue.
	 */
	protected function getTodayTotal(\financialYear\FinancialYear $eFinancialYear, string $column): string {
		return TaxReturnUi::getTodayRow($eFinancialYear, 'shares', 'total', ShareLib::RESULT_TOTALS[$column], fn(int $value) => $this->getValue($value, '0'));
	}

	/**
	 * Un montant tel que la sous-colonne l'écrit : en valeur absolue dans celle de son signe, rien dans
	 * l'autre. Hors de la part du résultat, le montant reste tel quel.
	 */
	private function inColumn(?int $value, ?string $column): ?int {

		if($column === NULL or $value === NULL) {
			return $value;
		}

		$isDeficit = ($value < 0);

		if($isDeficit !== ($column === ShareLib::DEFICIT)) {
			return NULL;
		}

		return abs($value);

	}

	/**
	 * Un calcul NULL n'est pas un calcul nul : la page 1 ne porte alors ni bénéfice ni déficit, et la phrase
	 * ne compare la saisie à rien (Y8, brief B7).
	 */
	private function getResultEntryText(array $arguments, int $value, ?int $computed): string {

		$arguments['value'] = \util\TextUi::money(abs($value), precision: 0);

		if($computed === NULL) {
			return ($value < 0) ?
				s("{user} a saisi un déficit de {value} le {date}. La page 1 ne porte encore ni bénéfice ni déficit à répartir.", $arguments) :
				s("{user} a saisi un bénéfice de {value} le {date}. La page 1 ne porte encore ni bénéfice ni déficit à répartir.", $arguments);
		}

		$arguments['computed'] = \util\TextUi::money(abs($computed), precision: 0);

		if($value < 0) {
			return ($computed < 0) ?
				s("{user} a saisi un déficit de {value} le {date}, alors que le calcul donne un déficit de {computed}.", $arguments) :
				s("{user} a saisi un déficit de {value} le {date}, alors que le calcul donne un bénéfice de {computed}.", $arguments);
		} else {
			return ($computed < 0) ?
				s("{user} a saisi un bénéfice de {value} le {date}, alors que le calcul donne un déficit de {computed}.", $arguments) :
				s("{user} a saisi un bénéfice de {value} le {date}, alors que le calcul donne un bénéfice de {computed}.", $arguments);
		}

	}

	public function getLabel(string $code): string {

		return match($code) {
			ShareLib::RESULT => s("Part du bénéfice net ou du déficit"),
			ShareLib::RESULT_TOTALS[ShareLib::PROFIT] => s("Part du bénéfice net"),
			ShareLib::RESULT_TOTALS[ShareLib::DEFICIT] => s("Part du déficit"),
			ShareLib::INCOME => s("Part des revenus de capitaux mobiliers"),
			ShareLib::CREDIT => s("Part de l'impôt versé au Trésor (crédit d'impôt)"),
			ShareLib::LONG_GAIN => s("Part de la plus-value nette à long terme"),
		};

	}

	/**
	 * Le calcul d'une part pré-calculée (R108) : ce que l'associé reçoit de la base, et d'où vient la base.
	 * Les parts s'arrondissent sur leur cumul (ShareLib::compute()) : une part peut donc
	 * différer d'un euro du produit des droits par la base, ce que le panneau montre sans l'expliquer.
	 */
	public function getDetail(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $form, Associate $eAssociate, string $code, array $shares): \Panel {

		$case = $shares['associates'][$eAssociate['id']][$code];
		$bases = $shares['bases'];

		$h = '<p>'.match($form) {
			TaxReturnLib::FORM_2139 => s("2139-Ter, cadre F, exercice {year}", ['year' => $eFinancialYear->getLabel()]),
			TaxReturnLib::FORM_2143 => s("2143-SD, cadre C, exercice {year}", ['year' => $eFinancialYear->getLabel()]),
		}.'</p>';

		if($case['isManual']) {

			$arguments = [
				'date' => \util\DateUi::numeric($case['entry']['updatedAt'], \util\DateUi::DATE),
				'user' => \user\UserUi::name($case['entry']['updatedBy']),
			];

			$h .= '<div class="util-block-info">';
				if($code === ShareLib::RESULT) {
					$h .= $this->getResultEntryText($arguments, (int)$case['value'], $case['computed']);
				} else if($case['computed'] === NULL) {
					$h .= s("{user} a saisi {value} le {date}.", $arguments + [
						'value' => \util\TextUi::number((int)$case['value'], 0),
					]);
				} else {
					$h .= s("{user} a saisi {value} le {date}, à la place du calcul {computed}.", $arguments + [
						'value' => \util\TextUi::number((int)$case['value'], 0),
						'computed' => \util\TextUi::number($case['computed'], 0),
					]);
				}
			$h .= '</div>';

		}

		$rows = [];

		switch($code) {

			case ShareLib::RESULT :

				$base = $bases[ShareLib::RESULT];

				$rows[] = [($base !== NULL and $base < 0) ? s("Déficit de la ligne 5 de la page 1") : s("Bénéfice de la ligne 5 de la page 1"), $this->getValue($base, '0')];
				$rows[] = [s("Appointements statutaires des associés"), $this->getValue($bases['compensations'])];
				if($bases['interests'] !== 0) {
					$rows[] = [s("Intérêts statutaires des associés"), $this->getValue($bases['interests'])];
				}
				if($bases['allowances'] !== 0) {
					$rows[] = [s("Abattements jeunes agriculteurs des associés, déduits en ligne e"), $this->getValue($bases['allowances'])];
				}
				$rows[] = [s("Reste à répartir"), ($bases['remainder'] === NULL) ? '' : $this->getValue($bases['remainder'], '0')];
				$rows[] = [s("Droits de {name} dans les bénéfices", ['name' => encode($eAssociate->getName())]), \util\TextUi::pc($eAssociate['profitShare'], 2, fixed: TRUE)];
				$rows[] = [s("Appointements statutaires de {name}", ['name' => encode($eAssociate->getName())]), $this->getValue($eAssociate['compensation'], '0')];
				if($eAssociate['interest']) {
					$rows[] = [s("Intérêts statutaires de {name}", ['name' => encode($eAssociate->getName())]), $this->getValue($eAssociate['interest'])];
				}
				if($eAssociate['youngFarmerAllowance']) {
					$rows[] = [s("Abattement jeunes agriculteurs de {name}", ['name' => encode($eAssociate->getName())]), $this->getValue(-$eAssociate['youngFarmerAllowance'])];
				}
				break;

			case ShareLib::INCOME :
				$rows[] = [s("Revenus de capitaux mobiliers de la ligne 2 a de la page 1"), $this->getValue($bases[ShareLib::INCOME], '0')];
				$rows[] = [s("Droits de {name} dans les bénéfices", ['name' => encode($eAssociate->getName())]), \util\TextUi::pc($eAssociate['profitShare'], 2, fixed: TRUE)];
				break;

			case ShareLib::LONG_GAIN :
				$rows[] = [s("Plus-value nette à long terme imposable de la ligne 7 de la page 1"), $this->getValue($bases[ShareLib::LONG_GAIN], '0')];
				$rows[] = [s("Droits de {name} dans les bénéfices", ['name' => encode($eAssociate->getName())]), \util\TextUi::pc($eAssociate['profitShare'], 2, fixed: TRUE)];
				break;

		}

		$h .= '<table class="tr-even">';

			$h .= '<tbody>';
				foreach($rows as [$label, $value]) {
					$h .= '<tr>';
						$h .= '<td>'.$label.'</td>';
						$h .= '<td class="text-end">'.$value.'</td>';
					$h .= '</tr>';
				}
				$h .= '<tr class="tr-bold">';
					$h .= '<td>'.s("Part calculée").'</td>';
					$h .= '<td class="text-end">'.$this->getValue($case['computed']).'</td>';
				$h .= '</tr>';
			$h .= '</tbody>';

		$h .= '</table>';

		return new \Panel(
			id: 'panel-tax-return-share',
			title: $this->getLabel($code),
			body: $h
		);

	}

}
?>
