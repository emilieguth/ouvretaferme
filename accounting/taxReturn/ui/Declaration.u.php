<?php
namespace taxReturn;

/**
 * La page 1 de la 2139 (incrément 4 de la liasse fiscale), selon la planche validée le 26/09/2026
 * (scènes p1 à p3) : le cadre A, le cadre B en deux colonnes comme le papier puis ses lignes 7 à 10,
 * et le cadre C.
 *
 * Une case se saisit comme une case de la section B (ResultUi) : util-quick-inline, calcul
 * barré devant une valeur saisie manuellement, retour au calcul sous le libellé pendant la saisie.
 * Une case à cocher du formulaire est un interrupteur Oui / Non qui s'enregistre au clic, comme tout
 * réglage binaire appliqué immédiatement (page design system, « Interrupteur »).
 *
 * Chaque rang est un `<tbody>` qui porte le code de sa première case : les lignes 1, 4 et 5 ont une case
 * dans chaque colonne, et l'enregistrement de l'une renvoie le rang entier.
 */
class DeclarationUi {

	/**
	 * Les rangs dont la seconde colonne porte une case : ils se rafraîchissent sous le code de la première.
	 */
	const PAIRS = [
		DeclarationLib::RESULT_LOSS => DeclarationLib::RESULT_PROFIT,
		DeclarationLib::TOTAL_LOSS => DeclarationLib::TOTAL_PROFIT,
		DeclarationLib::LOSS => DeclarationLib::PROFIT,
	];

	/**
	 * Les cases de la page 1 affichées sur la 2139-Ter : les cadres G, H et I.
	 */
	const TER = [DeclarationLib::GIFTS, DeclarationLib::RECEPTIONS, DeclarationLib::MEMBER_NAME, DeclarationLib::MEMBER_FORM, DeclarationLib::MEMBER_ADDRESS, DeclarationLib::FOREIGN_ACCOUNTS];

	/**
	 * Les cases de la ligne 7 rangées sous un intertitre, dont le rang seul (« Montant », « Net imposable »)
	 * ne se comprend pas hors du tableau.
	 */
	const TITLED = [
		DeclarationLib::LONG_GAIN, DeclarationLib::LONG_DEDUCTION, DeclarationLib::LONG_NET,
		DeclarationLib::INDIVIDUAL_GAIN, DeclarationLib::INDIVIDUAL_DEDUCTION, DeclarationLib::INDIVIDUAL_NET,
		...DeclarationLib::CONTACTS,
	];

	/**
	 * Le code du `<tbody>` qui porte une case.
	 */
	public static function getBodyCode(string $code): string {
		return static::PAIRS[$code] ?? $code;
	}

	/**
	 * Les `<tbody>` à renvoyer pour ces cases, chacun une fois.
	 */
	public static function getBodyCodes(array $codes): array {
		return array_values(array_unique(array_map(fn($code) => static::getBodyCode($code), $codes)));
	}

	/**
	 * @param bool $isPdf Le PDF imprime les dates d'un exercice de création ou de cessation en « Période du … au … » (Y18)
	 */
	public function getPanel(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $declaration, bool $isWritable, bool $isPdf = FALSE): string {

		$uiTaxReturn = new TaxReturnUi();

		[$identification, $summary, $gains, $accounting] = $this->getTables(
			$isPdf and
			(int)$declaration['cases'][DeclarationLib::PERIOD]['value'] === 1
		);

		$h = $uiTaxReturn->getForm(
			'<h3>'.s("Cadre A · Identification").'</h3>',
			$this->getTable($eStructure, $eFinancialYear, $identification, $declaration, $isWritable, 'tax-return-identification')
		);

		$h .= $uiTaxReturn->getForm(
			'<h3>'.s("Cadre B · Récapitulation des éléments d'imposition").'</h3>',
			$this->getTable($eStructure, $eFinancialYear, $summary, $declaration, $isWritable, 'tax-return-amounts').
			$this->getTable($eStructure, $eFinancialYear, $gains, $declaration, $isWritable, 'mt-2 tax-return-amounts')
		);

		$h .= $uiTaxReturn->getForm(
			'<h3>'.s("Cadre C · Option et comptabilité").'</h3>',
			$this->getTable($eStructure, $eFinancialYear, $accounting, $declaration, $isWritable)
		);

		return $h;

	}

	/**
	 * Le cadre G de la 2139-Ter d'une entreprise individuelle (R100, scènes g1 et g2) : ses deux cases
	 * dès que l'une dépasse son seuil, et sinon la phrase « Néant » avec les deux montants, qui dit
	 * pourquoi rien n'est à remplir. Une liasse modifiable garde ses deux cases tant que l'une est saisie,
	 * pour revenir au calcul, sans que le cadre en devienne dû. Il se rend entier à chaque saisie de l'une
	 * de ses cases, qui peut le faire passer de l'un à l'autre.
	 */
	public function getGeneralExpenses(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $declaration, bool $isWritable): string {

		$uiTaxReturn = new TaxReturnUi();

		[$title, $table] = $this->getGeneralExpensesFrame();

		$header = '<h3>'.$title.'</h3>';

		$h = '<div id="tax-return-general-expenses">';

			if(
				$declaration['isGeneralExpensesDue'] or
				($isWritable and $declaration['isGeneralExpensesEntered'])
			) {
				$h .= $uiTaxReturn->getForm($header, $this->getTable($eStructure, $eFinancialYear, $table, $declaration, $isWritable, 'tax-return-amounts'));
			} else {

				$h .= $uiTaxReturn->getForm($header.'<p class="util-empty">'.s("Néant, les cadeaux ({gifts}) et les frais de réception ({receptions}) restent sous les seuils de {giftsThreshold} et de {receptionsThreshold}.", [
					'gifts' => \util\TextUi::money((int)$declaration['cases'][DeclarationLib::GIFTS]['value'], precision: 0),
					'receptions' => \util\TextUi::money((int)$declaration['cases'][DeclarationLib::RECEPTIONS]['value'], precision: 0),
					'giftsThreshold' => \util\TextUi::money($declaration['generalExpensesThresholds'][DeclarationLib::GIFTS], precision: 0),
					'receptionsThreshold' => \util\TextUi::money($declaration['generalExpensesThresholds'][DeclarationLib::RECEPTIONS], precision: 0),
				]).'</p>');

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le titre et le tableau du relevé des frais généraux, que chaque formulaire range dans son propre cadre.
	 */
	protected function getGeneralExpensesFrame(): array {
		return [s("Cadre G · Relevé de certains frais généraux"), $this->getTables()[5]];
	}

	/**
	 * Le cadre H de la 2139-Ter, pour toute structure (R101) : trois cases facultatives, qui ne se
	 * remplissent que pour qui est membre d'une autre société ou d'un groupement.
	 */
	public function getMember(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $declaration, bool $isWritable): string {

		return new TaxReturnUi()->getForm(
			'<h3>'.s("Cadre H · Membre d'une société ou d'un groupement agricole").'</h3>',
			$this->getTable($eStructure, $eFinancialYear, $this->getTables()[6], $declaration, $isWritable, 'tax-return-identification')
		);

	}

	/**
	 * Le cadre I de la 2139-Ter (R102), qui se saisit comme une case de la page 1.
	 */
	public function getForeignAccounts(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $declaration, bool $isWritable): string {

		$foreignAccounts = $this->getTables()[4];

		return new TaxReturnUi()->getForm(
			'<h3>'.s("Cadre I · Comptes bancaires à l'étranger").'</h3>',
			$this->getTable($eStructure, $eFinancialYear, $foreignAccounts, $declaration, $isWritable)
		);

	}

	/**
	 * Les rangs du `<tbody>` d'une case, tels que les renvoie son enregistrement.
	 */
	public function getBodyRows(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $code, array $declaration, bool $isWritable): string {

		foreach($this->getTables() as $table) {

			foreach($table['rows'] as $row) {

				if($row['code'] === $code) {
					return $this->getRow($eStructure, $eFinancialYear, $row, $declaration, $isWritable);
				}

			}

		}

		throw new \Exception('Unknown declaration case '.$code);

	}

	protected function getTable(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $table, array $declaration, bool $isWritable, string $class = ''): string {

		$h = '<table class="vat-cerfa '.$class.'">';

			if($table['columns'] !== []) {
				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th class="vat-cerfa-title"></th>';
						$h .= '<th class="vat-cerfa-title"></th>';
						foreach($table['columns'] as $column) {
							$h .= '<th class="vat-cerfa-title text-center">'.$column.'</th>';
						}
					$h .= '</tr>';
				$h .= '</thead>';
			}

			$colspan = max(1, count($table['columns'])) + 2;

			foreach($table['rows'] as $row) {

				if($row['code'] === NULL) {
					$h .= '<tbody>';
						$h .= '<tr><th class="'.($row['isChapter'] ? 'vat-cerfa-chapter-title' : 'vat-cerfa-title').'" colspan="'.$colspan.'">'.$row['label'].'</th></tr>';
					$h .= '</tbody>';
				} else {
					$h .= ResultUi::getBody($row['code'], $this->getRow($eStructure, $eFinancialYear, $row, $declaration, $isWritable));
				}

			}

		$h .= '</table>';

		return $h;

	}

	/**
	 * Un rang : le libellé et sa note, la lettre du formulaire, puis une cellule par colonne. Une colonne
	 * sans case reste vide, comme les cases grisées du papier.
	 */
	protected function getRow(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $row, array $declaration, bool $isWritable): string {

		// Un rang masqué garde son <tbody> vide, que l'enregistrement de la case qui le montre remplit (Y18)
		if(in_array($row['code'], $declaration['hidden'], TRUE)) {
			return '';
		}

		if($row['isPeriod']) {
			return $this->getPeriodRow($row, $declaration);
		}

		$text = $row['label'];

		$note = $this->getNote($row['code'], $declaration);

		if($note !== NULL) {
			$text .= '<br><span class="util-annotation">'.$note.'</span>';
		}

		// R94 : le résultat d'une société se répartit entre ses associés, au cadre F de la 2139-Ter
		if(
			$row['code'] === DeclarationLib::PROFIT and
			$declaration['isCompany']
		) {
			$text .= '<br><span class="font-sm"><a data-tab="t" onclick="TaxReturnAssociate.showShares(this)">'.s("Voir la répartition entre les associés").'</a></span>';
		}

		if(
			$row['code'] === DeclarationLib::LONG_EXEMPT and
			$declaration['exemption'] !== [] and
			TaxReturnUi::isPhoto($eFinancialYear) === FALSE
		) {
			$text .= '<br><span class="font-sm"><a href="'.ExemptionUi::urlDetail($eStructure, $eFinancialYear).'">'.s("Voir le calcul de l'exonération").'</a></span>';
		}

		$cells = '';
		$links = '';

		foreach($row['cells'] as $code) {

			if($code === NULL) {
				$cells .= '<td class="vat-cerfa-input"></td>';
				continue;
			}

			[$cell, $class, $link] = $this->getCell($eStructure, $eFinancialYear, $code, $declaration['cases'][$code], $isWritable);

			$cells .= '<td class="'.$class.'">'.$cell.TaxReturnUi::getToday($eFinancialYear, $code, fn(int $value) => $this->getValue($code, $value, '0')).'</td>';
			$links .= $link;

		}

		$h = '<tr'.($row['isTotal'] ? ' class="tr-bold"' : '').'>';
			$h .= '<td>'.$text.$links.'</td>';
			$h .= '<td class="vat-cerfa-identifier">'.$row['letter'].'</td>';
			$h .= $cells;
		$h .= '</tr>';

		return $h;

	}

	/**
	 * Les deux dates de l'exercice sur un seul rang, comme le formulaire les demande pour un exercice de
	 * création ou de cessation en cours d'année (Y18). Un PDF est en lecture seule : rien ne s'y saisit.
	 */
	protected function getPeriodRow(array $row, array $declaration): string {

		[$start, $end] = array_map(fn(string $code) => $this->getValue($code, $declaration['cases'][$code]['value']), $row['cells']);

		$h = '<tr>';
			$h .= '<td>'.$row['label'].'</td>';
			$h .= '<td class="vat-cerfa-identifier"></td>';
			$h .= '<td class="vat-cerfa-input text-end">'.s("du {start} au {end}", ['start' => $start, 'end' => $end]).'</td>';
		$h .= '</tr>';

		return $h;

	}

	/**
	 * La cellule d'une case, sa classe, et ce qui s'ouvre sous le libellé pendant la saisie.
	 *
	 * Une case saisie vide reste marquée à renseigner (R70, `isToFill`), sauf celles auxquelles toute structure
	 * au réel n'a pas à répondre (DeclarationLib::OPTIONAL, R114) : vides, elles ne montrent que
	 * « Saisir ». Le motif de la cessation, vide, dit « Aucune ». Les deux montants
	 * exonérés de la ligne 7 sont calculés, mais se saisissent ainsi quand le calcul ne propose rien (L9c).
	 *
	 * L'activité vide du cadre A, à la 2139 comme à la 2143, propose aussi « Saisir », comme les autres cases vides du
	 * cadre : le contrôle `toFill` la réclame toujours en tête de la liasse (audit du 08/12/2026, n° 5).
	 */
	protected function getCell(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $code, array $case, bool $isWritable): array {

		if(in_array($code, [DeclarationLib::ACTIVITY, Form2143_2026Lib::DECLARATION_ACTIVITY], TRUE)) {
			$case['isToFill'] = FALSE;
		}

		$kind = $this->getKind($code);
		$class = 'vat-cerfa-input text-end';

		// Un oui recopié de l'exercice se lit comme une case recopiée : il n'y a rien à basculer
		if(
			in_array($kind, [DeclarationLib::CHECK, DeclarationLib::YES_NO], TRUE) and
			$case['nature'] !== ResultLib::COPIED
		) {
			return [$this->getSwitch($eStructure, $eFinancialYear, $code, $case, $isWritable), $class, ''];
		}

		$value = $this->getValue($code, $case['value']);

		$isInline = (
			$isWritable and
			$case['nature'] !== ResultLib::COPIED
		);

		if($case['isManual']) {

			$class .= ' tax-return-manual';

			$view = '<span class="util-strikethrough color-muted">'.$this->getValue($code, $case['computed'], '0').'</span> ';
			$view .= $isInline ? \main\QuickInlineUi::open($value) : $value;

		} else if(
			$case['value'] === NULL and
			($case['nature'] === ResultLib::ENTRY or in_array($code, DeclarationLib::EXEMPTS, TRUE))
		) {

			if($case['isToFill']) {
				$mark = '<span class="util-not-auto">'.s("à renseigner").'</span>';
				$view = $isInline ? \main\QuickInlineUi::open($mark) : $mark;
			} else if(
				$code === DeclarationLib::CESSATION and
				$isInline
			) {
				// Y18 : la case ne s'affiche que sous Oui, où un lien vide ne dirait pas qu'un choix s'ouvre ; le PDF et
				// une photo laissent vide le motif d'une création, comme le Cerfa
				$view = \main\QuickInlineUi::open('<span class="color-muted">'.s("Aucune").'</span>');
			} else {
				$view = $isInline ? \main\QuickInlineUi::action(s("Saisir")) : '';
			}

		} else if($isInline and $value !== '') {
			$view = \main\QuickInlineUi::open($value);
		} else {

			$link = TaxReturnUi::isPhoto($eFinancialYear) ? NULL : $this->getOriginLink($eStructure, $eFinancialYear, $code);

			$view = ($link === NULL or $value === '') ? $value : '<a '.$link.'>'.$value.'</a>';

		}

		$entry = $case['isManual'] ? TaxReturnUi::getManualEntry($case['entry']) : '';

		if($isInline === FALSE) {
			return [$view.$entry, $class, ''];
		}

		$id = 'tax-return-box-'.$code;

		$links = '';

		if($case['isManual']) {
			$links = \main\QuickInlineUi::linked($id, implode(' · ', [
				s("Calcul {value}", ['value' => $this->getValue($code, $case['computed'], '0')]),
				'<a data-ajax="'.ResultUi::urlUpdateCase($eStructure, $eFinancialYear).'" post-code="'.$code.'" post-value="">'.s("Revenir au calcul").'</a>',
			]), 'div', 'font-sm');
		}

		return [
			\main\QuickInlineUi::get($id, $view, ResultUi::urlUpdateCase($eStructure, $eFinancialYear), ['code' => $code], $this->getField($code, $case['value'])).$entry,
			$class,
			$links,
		];

	}

	/**
	 * Ce qu'ouvre une case recopiée d'ailleurs (R77) : la ligne 1 le calcul de FS ou de FT, la ligne l les
	 * lignes de FR où la DEP se saisit. c, k et le net de la ligne 7 se calculent
	 * depuis des cases de la page elle-même, affichées juste au-dessus : ils n'ont rien d'autre à ouvrir.
	 */
	protected function getOriginLink(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $code): ?string {

		return match($code) {
			DeclarationLib::RESULT_PROFIT => 'href="'.ResultUi::urlDetail($eStructure, $eFinancialYear, 'FS').'"',
			DeclarationLib::RESULT_LOSS => 'href="'.ResultUi::urlDetail($eStructure, $eFinancialYear, 'FT').'"',
			DeclarationLib::DEP => 'href="'.LineUi::urlLines($eStructure, $eFinancialYear, ResultLib::DEDUCTIONS).'"',
			default => NULL,
		};

	}

	/**
	 * Une case à cocher, ou le oui / non de la comptabilité informatisée : l'interrupteur envoie la valeur
	 * inverse. Sans le droit d'écrire ou sur une liasse déposée, la valeur figée est du texte, comme une case.
	 */
	protected function getSwitch(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $code, array $case, bool $isWritable): string {

		$isOn = ((int)$case['value'] === 1);

		if($isWritable === FALSE) {
			return $isOn ? s("Oui") : s("Non");
		}

		$attributes = [
			'data-ajax' => ResultUi::urlUpdateCase($eStructure, $eFinancialYear),
			'post-code' => $code,
			'post-value' => $isOn ? 0 : 1,
		];

		return \util\TextUi::switch($attributes, $isOn, s("Oui"), s("Non"));

	}

	/**
	 * La sorte d'une case, que chaque formulaire déclare dans sa propre table.
	 */
	protected function getKind(string $code): string {
		return DeclarationLib::CASES[$code][1];
	}

	public function getField(string $code, int|string|null $value): string {

		$form = new \util\FormUi();

		return match($this->getKind($code)) {
			DeclarationLib::TEXT => $form->text('text', $value, ['class' => 'tax-return-text']),
			DeclarationLib::DATE => $form->date('text', $value, ['class' => 'tax-return-date']),
			DeclarationLib::AMOUNT => $form->inputGroup(
				$form->number('value', $value, ['min' => 0]).
				$form->unit('€'),
				['class' => 'tax-return-amount']
			),
			DeclarationLib::PERCENT => $form->inputGroup(
				$form->number('value', $value, ['min' => 0, 'max' => 100]).
				$form->unit('%'),
				['class' => 'tax-return-amount']
			),
			DeclarationLib::ANSWER => $form->select('value', [1 => s("Oui"), 0 => s("Non")], $value, ['class' => 'tax-return-answer']),
			DeclarationLib::CHOICE => $form->select('value', $this->getChoices($code), $value, ['class' => 'tax-return-answer']),
		};

	}

	/**
	 * Une valeur telle qu'elle s'affiche : un texte tel quel, une date au format du pays, un montant en
	 * euros entiers, un pourcentage en points entiers, une case à cocher en oui ou non.
	 *
	 * @param string $empty Ce qu'affiche une valeur absente : rien pour une case, zéro pour un calcul
	 */
	public function getValue(string $code, int|string|null $value, string $empty = ''): string {

		if($value === NULL) {
			return match($this->getKind($code)) {
				DeclarationLib::AMOUNT => $empty,
				DeclarationLib::TEXT, DeclarationLib::DATE, DeclarationLib::PERCENT, DeclarationLib::ANSWER, DeclarationLib::CHOICE => '',
				DeclarationLib::CHECK, DeclarationLib::YES_NO => s("Non"),
			};
		}

		return match($this->getKind($code)) {
			DeclarationLib::TEXT => encode($value),
			DeclarationLib::DATE => \util\DateUi::numeric($value, \util\DateUi::DATE),
			DeclarationLib::AMOUNT => \util\TextUi::number($value, 0),
			DeclarationLib::PERCENT => s("{value} %", \util\TextUi::number($value, 0)),
			DeclarationLib::CHECK, DeclarationLib::YES_NO, DeclarationLib::ANSWER => ((int)$value === 1) ? s("Oui") : s("Non"),
			DeclarationLib::CHOICE => $this->getChoices($code)[(int)$value],
		};

	}

	/**
	 * Les libellés des valeurs d'une case CHOICE, dans l'ordre de DeclarationLib::CHOICES.
	 */
	public function getChoices(string $code): array {

		return match($code) {
			DeclarationLib::CESSATION => [
				DeclarationLib::CESSATION_ACTIVITY => s("Cessation d'activité"),
				DeclarationLib::CESSATION_DEATH => s("Décès"),
			],
		};

	}

	/**
	 * Le libellé d'une case de la page 1 que nomment les contrôles, avec sa colonne quand son rang en
	 * porte deux, et son intertitre quand le rang seul ne se comprend pas (TITLED).
	 */
	public function getCaseLabel(string $code): string {

		foreach($this->getTables() as $table) {

			$title = '';

			foreach($table['rows'] as $row) {

				if($row['code'] === NULL) {
					$title = $row['label'];
				}

				$column = array_search($code, $row['cells'], TRUE);

				if($column !== FALSE) {

					$label = in_array($code, static::TITLED, TRUE) ?
						s("{parent}, {label}", ['parent' => $title, 'label' => mb_lcfirst(strip_tags($row['label']))]) :
						strip_tags($row['label']);

					if(count(array_filter($row['cells'])) > 1) {
						$label .= ', '.s("colonne {value}", $column + 1);
					}

					return $label;

				}

			}

		}

		throw new \Exception('Unknown declaration case '.$code);

	}

	/**
	 * Le feuillet et le cadre d'une case de la page 1, que chaque tableau de getTables() déclare.
	 */
	public function getCaseWhere(string $code): string {

		foreach($this->getTables() as $table) {
			foreach($table['rows'] as $row) {
				if(in_array($code, $row['cells'], TRUE)) {
					return $table['frame'];
				}
			}
		}

		throw new \Exception('Case '.$code.' absente de la page 1');

	}

	protected function getNote(string $code, array $declaration): ?string {

		$unclassified = $declaration['unclassifiedDisposals'];

		$isUntaxed = (
			$declaration['cases'][DeclarationLib::LONG_EXEMPT]['value'] !== NULL or
			$declaration['cases'][DeclarationLib::LONG_DEFERRED]['value'] !== NULL
		);

		if(
			$code === DeclarationLib::LONG_GAIN and
			$unclassified === 0 and
			$isUntaxed
		) {
			return s("Plus-value nette à long terme du 2139-Bis, moins ce qui est exonéré ou différé");
		}

		return match($code) {
			DeclarationLib::YOUNG_FARMER => $declaration['isCompany'] ? s("Somme des abattements saisis sur les fiches des associés") : NULL,
			DeclarationLib::DEP => s("Déjà déduite en FR de la 2139-B, elle ne compte pas dans le total de la colonne 2"),
			DeclarationLib::LONG_EXEMPT => ($declaration['exemption'] === []) ? s("Retirée de la plus-value imposable.").' '.new ExemptionUi()->getConditions() : new ExemptionUi()->getNote($declaration['exemption']),
			DeclarationLib::SHORT_EXEMPT => ($declaration['exemption'] === []) ? s("Déduite en FR de la 2139-B") : s("Au même taux, déduite en FR de la 2139-B"),
			DeclarationLib::FOREIGN_ACCOUNTS => s("Ils se déclarent sur l'imprimé 3916, joint à la liasse"),
			DeclarationLib::GIFTS, DeclarationLib::RECEPTIONS => $this->getGeneralExpensesNote($code, $declaration['generalExpenses'][$code], $declaration['generalExpensesThresholds'][$code]),
			DeclarationLib::SHORT_GAIN => ($unclassified > 0) ? p("Incomplet, sans la cession à classer", "Incomplet, sans les {value} cessions à classer", $unclassified) : NULL,
			DeclarationLib::LONG_GAIN => ($unclassified > 0) ?
				p("Plus-value nette à long terme du 2139-Bis, incomplète, sans la cession à classer", "Plus-value nette à long terme du 2139-Bis, incomplète, sans les {value} cessions à classer", $unclassified) :
				s("Plus-value nette à long terme du 2139-Bis"),
			default => NULL,
		};

	}

	protected function getGeneralExpensesNote(string $code, float $amount, int $threshold): string {

		$arguments = [
			'account' => DeclarationLib::GENERAL_EXPENSES[$code],
			'threshold' => \util\TextUi::money($threshold, precision: 0),
		];

		if($amount > $threshold) {
			return s("Compte {account}, au-delà du seuil de {threshold}", $arguments);
		} else {
			return s("Compte {account}, sous le seuil de {threshold}", $arguments);
		}

	}

	/**
	 * Les quatre tableaux de la page 1, chacun avec ses colonnes et ses rangs : le cadre A, les lignes 1 à 6
	 * du cadre B en deux colonnes (bénéfice en colonne 1, déficit en colonne 2), ses lignes 7 à 10 hors
	 * colonnes comme sur le papier, et le cadre C. Les trois suivants sont les cadres I, G et H de la 2139-Ter,
	 * qui se saisissent comme une case de la page 1 (getForeignAccounts(), getGeneralExpenses(), getMember()).
	 */
	/**
	 * @param bool $isPeriod Les dates de l'exercice sur un seul rang « Période » (getPeriodRow()), pour le PDF d'un exercice de création ou de cessation en cours d'année
	 */
	protected function getTables(bool $isPeriod = FALSE): array {

		return [
			[
				'frame' => s("2139, cadre A"),
				'columns' => [],
				'rows' => [
					$this->row(s("Dénomination"), [DeclarationLib::NAME]),
					$this->row(s("Adresse"), [DeclarationLib::ADDRESS]),
					$this->row(s("Adresse de l'exploitation principale, si elle est différente"), [DeclarationLib::SITE]),
					$this->row(s("Activité exercée"), [DeclarationLib::ACTIVITY]),
					$this->row(s("Numéro SIRET"), [DeclarationLib::SIRET]),
					...($isPeriod ? [$this->period()] : [
						$this->row(s("Exercice ouvert le"), [DeclarationLib::START]),
						$this->row(s("Clos le"), [DeclarationLib::END]),
					]),
					$this->row(s("Création ou cessation en cours d'année"), [DeclarationLib::PERIOD]),
					$this->row(s("Cessation"), [DeclarationLib::CESSATION]),
					$this->row(s("Date de la cessation"), [DeclarationLib::CESSATION_DATE]),
					$this->row(s("Option pour la dispense de régularisation en fin d'exercice des frais généraux payés à échéances régulières"), [DeclarationLib::DISPENSATION]),
				],
			],
			[
				'frame' => s("2139, cadre B"),
				'columns' => [s("Col. 1"), s("Col. 2")],
				'rows' => [
					$this->row(s("1 · Résultat fiscal, report de FS ou de FT de la 2139-B"), [DeclarationLib::RESULT_PROFIT, DeclarationLib::RESULT_LOSS]),
					$this->title(s("2 · Revenus de valeurs et de capitaux mobiliers compris dans le résultat")),
					$this->row('<i>'.s("Revenus exonérés, bruts").'</i>', [DeclarationLib::INCOME_GROSS, NULL], 'a'),
					$this->row('<i>'.s("Quote-part des frais et charges correspondants").'</i>', [DeclarationLib::INCOME_COSTS, NULL], 'b'),
					$this->row(s("Revenus nets exonérés (a − b)"), [NULL, DeclarationLib::INCOME_NET], 'c'),
					$this->row(s("Revenus imposés à l'impôt sur le revenu"), [NULL, DeclarationLib::INCOME_TAXED], 'd'),
					$this->title(s("3 · Abattements et autres déductions")),
					$this->row(s("Abattement en faveur des jeunes agriculteurs"), [NULL, DeclarationLib::YOUNG_FARMER], 'e'),
					$this->row(s("Déduction pour épargne de précaution"), [NULL, DeclarationLib::DEP], 'l'),
					$this->row(s("4 · Totaux"), [DeclarationLib::TOTAL_PROFIT, DeclarationLib::TOTAL_LOSS], isTotal: TRUE),
					$this->row(s("5 · Bénéfice g ou déficit h (col. 1 − col. 2)"), [DeclarationLib::PROFIT, DeclarationLib::LOSS], isTotal: TRUE),
					$this->title(s("5 bis · Revenus exclus de l'assiette de l'acompte du prélèvement à la source (art. 204 du CGI)")),
					$this->row(s("Plus-value à court terme, subventions d'équipement, indemnités d'assurance compensant la perte d'un élément d'actif"), [DeclarationLib::SHORT_GAIN, NULL], 'm'),
					$this->row(s("Moins-value à court terme"), [DeclarationLib::SHORT_LOSS, NULL], 'n'),
					$this->title(s("6 · À détailler en vue du report sur la déclaration de revenus 2042")),
					$this->row(s("Déficit éventuellement déductible des autres revenus"), [NULL, DeclarationLib::DEFICIT], 'k'),
				],
			],
			[
				'frame' => s("2139, cadre B"),
				'columns' => [s("Montant (€)")],
				'rows' => [
					$this->title(s("7 · Plus-values nettes"), TRUE),
					$this->row(s("À long terme exonérées"), [DeclarationLib::LONG_EXEMPT]),
					$this->row('<i>'.s("dont art. 151 septies A").'</i>', [DeclarationLib::LONG_EXEMPT_151]),
					$this->row(s("À court terme exonérées (art. 151 septies, 151 septies A et 238 quindecies)"), [DeclarationLib::SHORT_EXEMPT]),
					$this->row(s("À long terme dont l'imposition est différée (art. 39 quindecies I.1)"), [DeclarationLib::LONG_DEFERRED]),
					$this->title(s("À long terme imposables au taux de 12,80 %")),
					$this->row(s("Montant"), [DeclarationLib::LONG_GAIN]),
					$this->row(s("Déduction des art. 72 D et 72 D bis"), [DeclarationLib::LONG_DEDUCTION]),
					$this->row(s("Net imposable"), [DeclarationLib::LONG_NET], isTotal: TRUE),
					$this->title(s("Taxées selon les règles prévues pour les particuliers")),
					$this->row(s("Montant"), [DeclarationLib::INDIVIDUAL_GAIN]),
					$this->row(s("Déduction"), [DeclarationLib::INDIVIDUAL_DEDUCTION]),
					$this->row(s("Net imposable"), [DeclarationLib::INDIVIDUAL_NET], isTotal: TRUE),
					$this->row(s("Résultat net de cession de brevets et actifs incorporels assimilés, à 10 %"), [DeclarationLib::PATENTS], '7 bis'),
					$this->row(s("Exonération des plus-values à long terme imposables au taux de 12,80 %"), [DeclarationLib::OVERSEAS_GAIN], '8'),
					$this->row(s("Exonération du bénéfice"), [DeclarationLib::OVERSEAS_PROFIT], '8'),
					$this->row(s("Option pour le crédit d'impôt outre-mer dans le secteur productif (art. 244 quater W)"), [DeclarationLib::OVERSEAS_CREDIT], '9'),
					$this->row(s("Revenus imposables au taux marginal"), [DeclarationLib::MARGINAL_RATE], '10'),
				],
			],
			[
				'frame' => s("2139, cadre C"),
				'columns' => [],
				'rows' => [
					$this->row(s("Option pour le régime réel normal à partir de l'exercice suivant (art. 69 du CGI)"), [DeclarationLib::REAL_NORMAL]),
					$this->row(s("Comptabilité informatisée"), [DeclarationLib::COMPUTERIZED]),
					$this->row(s("Logiciel utilisé"), [DeclarationLib::SOFTWARE]),
					$this->title(s("Prestataire")),
					...$this->getContactRows(DeclarationLib::PROVIDER, DeclarationLib::PROVIDER_ADDRESS, DeclarationLib::PROVIDER_PHONE, DeclarationLib::PROVIDER_EMAIL),
					$this->title(s("Professionnel de l'expertise comptable")),
					...$this->getContactRows(DeclarationLib::ACCOUNTANT, DeclarationLib::ACCOUNTANT_ADDRESS, DeclarationLib::ACCOUNTANT_PHONE, DeclarationLib::ACCOUNTANT_EMAIL),
					$this->title(s("Conseil")),
					...$this->getContactRows(DeclarationLib::ADVISER, DeclarationLib::ADVISER_ADDRESS, DeclarationLib::ADVISER_PHONE, DeclarationLib::ADVISER_EMAIL),
					$this->row(s("Examen de conformité fiscale (ECF)"), [DeclarationLib::ECF]),
				],
			],
			[
				'frame' => s("2139-Ter, cadre I"),
				'columns' => [],
				'rows' => [
					$this->row(s("Comptes bancaires détenus à l'étranger"), [DeclarationLib::FOREIGN_ACCOUNTS]),
				],
			],
			[
				'frame' => s("2139-Ter, cadre G"),
				'columns' => [s("Montant (€)")],
				'rows' => [
					$this->row(s("Cadeaux de toute nature, sauf objets publicitaires de 73 € au plus par bénéficiaire"), [DeclarationLib::GIFTS]),
					$this->row(s("Frais de réception, y compris de restaurant et de spectacle"), [DeclarationLib::RECEPTIONS]),
				],
			],
			[
				'frame' => s("2139-Ter, cadre H"),
				'columns' => [],
				'rows' => [
					$this->row(s("Dénomination"), [DeclarationLib::MEMBER_NAME]),
					$this->row(s("Forme"), [DeclarationLib::MEMBER_FORM]),
					$this->row(s("Adresse"), [DeclarationLib::MEMBER_ADDRESS]),
				],
			],
		];

	}

	/**
	 * Un rang de cases, une par colonne, NULL pour une colonne grisée ; son `<tbody>` porte le code de sa
	 * première case.
	 */
	protected function row(string $label, array $cells, string $letter = '', bool $isTotal = FALSE): array {

		return [
			'code' => first(array_filter($cells)),
			'label' => $label,
			'cells' => $cells,
			'letter' => $letter,
			'isTotal' => $isTotal,
			'isChapter' => FALSE,
			'isPeriod' => FALSE,
		];

	}

	/**
	 * Le rang « Période » du PDF (getPeriodRow()), sous le code de la date d'ouverture.
	 */
	protected function period(): array {

		return [
			'isPeriod' => TRUE,
			'label' => s("Période"),
			'cells' => [DeclarationLib::START, DeclarationLib::END],
		] + $this->row('', [DeclarationLib::START]);

	}

	/**
	 * Les quatre rangs d'un intervenant du cadre C (e5), sous son intertitre.
	 */
	protected function getContactRows(string $name, string $address, string $phone, string $email): array {

		return [
			$this->row(s("Nom"), [$name]),
			$this->row(s("Adresse"), [$address]),
			$this->row(s("Téléphone"), [$phone]),
			$this->row(s("E-mail"), [$email]),
		];

	}

	/**
	 * Un intertitre du formulaire, sans case.
	 */
	protected function title(string $label, bool $isChapter = FALSE): array {

		return [
			'code' => NULL,
			'label' => $label,
			'cells' => [],
			'letter' => '',
			'isTotal' => FALSE,
			'isChapter' => $isChapter,
			'isPeriod' => FALSE,
		];

	}

}
?>
