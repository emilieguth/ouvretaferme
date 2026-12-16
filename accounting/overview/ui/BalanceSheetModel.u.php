<?php
namespace overview;

/**
 * Le bilan présenté selon les postes d'un modèle (BalanceSheetModelLib) : l'écran, l'actif puis le
 * passif à toutes les largeurs, la vue détaillée qui liste les comptes sous chaque poste, les lignes
 * d'anomalie, le panneau d'un poste et le PDF, qui garde l'actif et le passif en regard.
 *
 * Le markup reprend celui de la planche validée le 07/10/2026 (tour 3).
 */
class BalanceSheetModelUi {

	/**
	 * Les blocs du PDF qui se font face : à l'actif, ils se ferment sur ces totaux, au passif sur ceux-là.
	 * Les autres fonds propres n'ont pas de masse en regard à l'actif : leur bloc rejoint celui des
	 * capitaux propres (getBlocks()), et les provisions restent avec les dettes.
	 */
	const FACING_TOTALS = [
		BalanceSheetModelLib::ASSETS => ['fixedAssets', 'currentAssets', 'assets'],
		BalanceSheetModelLib::LIABILITIES => ['equity', 'otherEquity', 'debts', 'liabilities'],
	];

	/**
	 * Les masses qui ont leur propre total, et donc une ligne à leur nom au-dessus de leurs postes, comme
	 * dans les liasses. Le capital souscrit non appelé, les frais d'établissement, les provisions et les
	 * comptes de régularisation sont chacun un poste numéroté, qui se nomme lui-même.
	 */
	const MASSES_TITLED = ['fixedAssets', 'currentAssets', 'equity', 'otherEquity', 'debts'];

	/**
	 * Les totaux qui ferment un côté du bilan.
	 */
	const TOTALS_GENERAL = ['assets', 'liabilities'];

	const DEBT_BEYOND_BOX = 'overview-sheet-debt-box';

	public function __construct() {
		\Asset::css('overview', 'balance.css');
	}

	public function getTable(
		\structure\Structure $eStructure,
		\financialYear\FinancialYear $eFinancialYear,
		\financialYear\FinancialYear $eFinancialYearComparison,
		string $model,
		array $sheet,
		\Collection $cAccount,
		string $type,
		bool $hasDetail,
		bool $netOnly,
		bool $isOpening,
		?array $debtTermCurrent,
		bool $isDebtBeyondOneYearEditable,
	): string {

		$options = [
			'model' => $model,
			'isIndividual' => $eFinancialYear->isIndividual(),
			'hasComparison' => $eFinancialYearComparison->notEmpty(),
			'hasDetail' => $hasDetail,
			'netOnly' => $netOnly,
			'url' => $this->url($eStructure, $eFinancialYear, $eFinancialYearComparison, $type, $hasDetail, $netOnly),
			'debtTerm' => $sheet['debtTerm'],
			'debtTermCurrent' => $debtTermCurrent,
			'isDebtBeyondOneYearEditable' => $isDebtBeyondOneYearEditable,
		];

		$h = '';

		foreach([BalanceSheetModelLib::ASSETS, BalanceSheetModelLib::LIABILITIES] as $side) {

			// Sans conteneur de défilement : sous 576 px, l'actif ne garde que ses colonnes nettes et tient seul à 360 px.
			$h .= '<div class="stick-xs'.($side === BalanceSheetModelLib::ASSETS ? ' mb-2' : '').'">';
				$h .= $this->getSide($eStructure, $eFinancialYear, $eFinancialYearComparison, $side, $sheet[$side], $cAccount, $options);
			$h .= '</div>';

		}

		$h .= $this->getAnomalies($eStructure, $eFinancialYear, $sheet['anomalies'], $isOpening ? $eFinancialYear['startDate'] : $eFinancialYear->getBalanceDate());

		return $h;

	}

	private function url(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, \financialYear\FinancialYear $eFinancialYearComparison, string $type, bool $hasDetail, bool $netOnly): string {

		return \structure\StructureUi::urlOverview($eStructure, 'bilan', $eFinancialYear).':poste?'.http_build_query([
			'balanceType' => $type,
			'type' => $hasDetail ? BalanceSheetLib::VIEW_DETAILED : BalanceSheetLib::VIEW_BASIC,
			'financialYearComparison' => $eFinancialYearComparison->empty() ? 0 : $eFinancialYearComparison['id'],
		]);

	}

	private function getSide(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, \financialYear\FinancialYear $eFinancialYearComparison, string $side, array $rows, \Collection $cAccount, array $options): string {

		$columns = $this->countColumns($side, $options);

		$h = '<table class="tr-bordered overview-sheet">';

			$h .= $this->getHead($eFinancialYear, $eFinancialYearComparison, $side, $options);

			$h .= '<tbody>';

				$mass = NULL;

				foreach($rows as $index => $row) {

					// Un intertitre est toujours suivi du poste qu'il coiffe : la masse s'annonce au-dessus des deux.
					$rowMass = match($row['type']) {
						'title' => $rows[$index + 1]['mass'],
						'post' => $row['mass'],
						'total' => $mass,
					};

					if($rowMass !== $mass) {

						$mass = $rowMass;

						if(in_array($mass, self::MASSES_TITLED, TRUE)) {
							$h .= '<tr class="tr-title tr-upper"><td colspan="'.$columns.'">'.$this->getMassLabel($mass).'</td></tr>';
						}

					}

					$h .= match($row['type']) {
						'title' => '<tr><td class="td-bold" colspan="'.$columns.'">'.$this->getTitleLabel($row['key']).'</td></tr>',
						'post' => $this->getPostRows($eStructure, $eFinancialYear, $side, $row, $cAccount, $options),
						'total' => $this->getTotalRow($side, $row, $options),
					};

					if(
						$row['type'] === 'total' and
						$row['key'] === 'debts' and
						$options['debtTerm'] !== NULL and
						$options['debtTerm']['isShown']
					) {
						$h .= $this->getDebtTermRows($eStructure, $eFinancialYear, $options);
					}

				}

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	private function getHead(\financialYear\FinancialYear $eFinancialYear, \financialYear\FinancialYear $eFinancialYearComparison, string $side, array $options): string {

		$isAssets = ($side === BalanceSheetModelLib::ASSETS);
		$hasBrut = ($isAssets and $options['netOnly'] === FALSE);
		$year = s("Exercice {value}", $eFinancialYear->getLabel());

		$h = '<thead class="thead-sticky">';

			$h .= '<tr>';

				$h .= '<th rowspan="2">'.($isAssets ? s("Actif") : s("Passif")).'</th>';

				if($hasBrut) {
					$h .= '<th class="text-center hide-xs-down" colspan="3">'.$year.'</th>';
					$h .= '<th class="text-center hide-sm-up">'.$year.'</th>';
				} else {
					$h .= '<th class="text-center">'.$year.'</th>';
				}

				if($options['hasComparison']) {
					$h .= '<th class="text-center">'.s("Exercice {value}", $eFinancialYearComparison->getLabel()).'</th>';
				}

			$h .= '</tr>';

			$h .= '<tr>';

				if($hasBrut) {
					$h .= '<th class="text-end hide-xs-down">'.s("Brut").'</th>';
					$h .= '<th class="text-end hide-xs-down">'.s("Amort. et dépr.").'</th>';
				}

				$h .= '<th class="text-end">'.s("Net").'</th>';

				if($options['hasComparison']) {
					$h .= '<th class="text-end">'.s("Net").'</th>';
				}

			$h .= '</tr>';

		$h .= '</thead>';

		return $h;

	}

	private function countColumns(string $side, array $options): int {

		$amounts = ($side === BalanceSheetModelLib::ASSETS and $options['netOnly'] === FALSE) ? 3 : 1;

		return 1 + $amounts + ($options['hasComparison'] ? 1 : 0);

	}

	/**
	 * Un poste, et ses comptes en vue détaillée. Hors vue détaillée, son libellé ouvre le panneau du poste.
	 */
	private function getPostRows(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $side, array $row, \Collection $cAccount, array $options): string {

		$indent = $row['hasTitle'] ? 'overview-sheet-indent' : '';
		$label = $this->getPostLabel($options['model'], $row['key'], $options['isIndividual']);

		if($options['hasDetail'] === FALSE) {
			$label = '<a href="'.$options['url'].'&'.http_build_query(['side' => $side, 'post' => $row['key']]).'">'.$label.'</a>';
		}

		$h = '<tr class="'.$indent.'">';
			$h .= '<td><span class="overview-sheet-label">'.$label.'</span></td>';
			$h .= $this->getAmounts($side, $row, $options);
		$h .= '</tr>';

		if($options['hasDetail']) {

			foreach($row['accounts'] as $account) {

				$h .= '<tr class="tr-sub util-annotation '.$indent.'">';
					$h .= '<td>'.$this->getAccountLabel($eStructure, $eFinancialYear, $account, $cAccount).'</td>';
					$h .= $this->getAmounts($side, $account, $options);
				$h .= '</tr>';

			}

		}

		return $h;

	}

	private function getTotalRow(string $side, array $row, array $options): string {

		$class = in_array($row['key'], self::TOTALS_GENERAL, TRUE) ? 'tr-bold tr-upper overview-sheet-total-general' : 'tr-bold overview-sheet-total';

		$h = '<tr class="'.$class.'">';
			$h .= '<td>'.$this->getTotalLabel($options['model'], $row['key']).'</td>';
			$h .= $this->getAmounts($side, $row, $options);
		$h .= '</tr>';

		return $h;

	}

	/**
	 * « Dont à plus d'un an » et « Dont à moins d'un an », sous le Total des dettes. La colonne de l'exercice
	 * présenté se saisit tant que l'exercice est ouvert, celle de l'exercice comparé ne fait que montrer ce
	 * qu'il a reçu.
	 */
	private function getDebtTermRows(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $options): string {

		$comparison = $options['debtTerm']['comparison'];

		$h = '<tr class="overview-sheet-indent">';
			$h .= '<td id="overview-sheet-debt-label">'.$this->getDebtBeyondLabel($eStructure, $options['debtTermCurrent']).'</td>';
			$h .= '<td class="text-end" id="overview-sheet-debt-beyond">'.$this->getDebtBeyondCell($eStructure, $eFinancialYear, $options['debtTermCurrent'], $options['isDebtBeyondOneYearEditable']).'</td>';
			if($comparison !== NULL) {
				$h .= '<td class="text-end">'.$this->moneyIfSet($comparison['beyond']).'</td>';
			}
		$h .= '</tr>';

		$h .= '<tr class="overview-sheet-indent">';
			$h .= '<td><span class="overview-sheet-label">'.$this->getDebtTermLabel('below').'</span></td>';
			$h .= '<td class="text-end" id="overview-sheet-debt-below">'.$this->getDebtBelowCell($options['debtTermCurrent']).'</td>';
			if($comparison !== NULL) {
				$h .= '<td class="text-end">'.$this->moneyIfSet($comparison['below']).'</td>';
			}
		$h .= '</tr>';

		return $h;

	}

	/**
	 * Le libellé, et pendant la saisie d'une case préremplie, d'où vient le montant proposé.
	 */
	public function getDebtBeyondLabel(\structure\Structure $eStructure, array $debtTermCurrent): string {

		$h = '<span class="overview-sheet-label">'.$this->getDebtTermLabel('beyond').'</span>';

		if($debtTermCurrent['prefill'] !== NULL) {

			$eFinancialYearNext = $debtTermCurrent['eFinancialYearNext'];
			$url = \structure\StructureUi::urlConnected('/financialYear/:close', $eStructure).'&id='.$eFinancialYearNext['id'];

			$h .= \main\QuickInlineUi::linked(self::DEBT_BEYOND_BOX, s("<muted>Prérempli d'après le</muted> <link>point de clôture {year}</link>", [
				'year' => $eFinancialYearNext->getLabel(),
				'muted' => '<span class="color-muted">',
				'link' => '<a href="'.$url.'">',
			]), 'span', 'overview-sheet-label font-sm');

		}

		// Le chiffre des échéanciers en regard de la case, qu'il ne remplit pas : la part à plus d'un an se saisit
		if($debtTermCurrent['loans'] !== []) {

			$h .= '<span class="overview-sheet-label font-sm">'.p("<muted>{value} selon l'échéancier de</muted> <link>votre emprunt</link>", "<muted>{value} selon les échéanciers de</muted> <link>vos emprunts</link>", $debtTermCurrent['loans']['cLoan']->count(), [
				'value' => \util\TextUi::money($debtTermCurrent['loans']['remaining']),
				// L'icône dans le même morceau que le chiffre : le libellé passe à la ligne entre ses morceaux
				'muted' => '<span class="color-muted">'.\Asset::icon('bank').' ',
				'link' => '<a href="'.\loan\LoanUi::urlList($eStructure).'">',
			]).'</span>';

		}

		return $h;

	}

	public function getDebtBeyondCell(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $debtTermCurrent, bool $isEditable): string {

		$beyond = $debtTermCurrent['beyond'];

		if($isEditable === FALSE) {
			return $this->moneyIfSet($beyond);
		}

		$view = ($beyond === NULL) ? '<span class="util-not-auto">'.s("à renseigner").'</span>' : $this->money($beyond);

		$form = new \util\FormUi();

		$field = $form->inputGroup(
			$form->number('debtBeyondOneYear', $beyond ?? $debtTermCurrent['prefill'], ['step' => 0.01, 'min' => 0]).$form->unit('€'),
			['class' => 'overview-sheet-amount']
		);

		return \main\QuickInlineUi::get(
			self::DEBT_BEYOND_BOX,
			\main\QuickInlineUi::open($view),
			\structure\StructureUi::urlConnected('/financialYear/:doUpdateDebtBeyondOneYear', $eStructure),
			['id' => $eFinancialYear],
			$field,
			class: 'util-quick-inline-wrap'
		);

	}

	public function getDebtBelowCell(array $debtTermCurrent): string {
		return $this->moneyIfSet($debtTermCurrent['below']);
	}

	/**
	 * Le numéro d'un compte, qui ouvre ses liens vers le journal, le grand livre et la balance, suivi de son libellé.
	 */
	private function getAccountLabel(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $account, \Collection $cAccount): string {

		$description = $this->getAccountDescription($account, $cAccount);

		$h = '<span class="overview-sheet-label">';
			$h .= new CommonUi()->getDropdownClass($eStructure, $eFinancialYear, $account['class'], $description, $this->getClassLabel($account['class']));
			$h .= '<span>'.encode($description).'</span>';
		$h .= '</span>';

		return $h;

	}

	/**
	 * Les blocs du PDF, coupés sur leur total pour aligner les totaux des deux côtés. Le passif qui porte
	 * des autres fonds propres a un bloc de plus que l'actif : il rejoint le premier.
	 */
	private function getBlocks(array $rows, array $totals): array {

		$blocks = [];
		$block = [];

		foreach($rows as $row) {

			$block[] = $row;

			if($row['type'] === 'total' and in_array($row['key'], $totals, TRUE)) {
				$blocks[] = $block;
				$block = [];
			}

		}

		if($block !== []) {
			$blocks[] = $block;
		}

		if(count($blocks) > 3) {
			array_splice($blocks, 0, 2, [array_merge($blocks[0], $blocks[1])]);
		}

		return $blocks;

	}

	/**
	 * Les lignes du PDF : en version détaillée, chaque poste est suivi de ses comptes.
	 */
	private function expand(array $rows, bool $hasDetail): array {

		$lines = [];

		foreach($rows as $row) {

			$lines[] = ['row' => $row, 'account' => NULL];

			if($hasDetail and $row['type'] === 'post') {
				foreach($row['accounts'] as $account) {
					$lines[] = ['row' => $row, 'account' => $account];
				}
			}

		}

		return $lines;

	}

	private function getAmounts(string $side, array $values, array $options): string {

		$h = '';

		if($side === BalanceSheetModelLib::ASSETS and $options['netOnly'] === FALSE) {
			$h .= '<td class="text-end hide-xs-down">'.$this->money($values['currentBrut']).'</td>';
			$h .= '<td class="text-end hide-xs-down">'.$this->money($values['currentDepreciation']).'</td>';
		}

		$h .= '<td class="text-end">'.$this->money($values['currentNet']).'</td>';

		if($options['hasComparison']) {
			$h .= '<td class="text-end">'.$this->money($values['comparisonNet']).'</td>';
		}

		return $h;

	}

	/**
	 * Un solde négatif au bilan est une information (perte, report à nouveau débiteur, caisse
	 * créditrice) : il se repère en rouge à l'écran. Le PDF reste en noir.
	 */
	private function money(float $amount): string {

		$money = \util\TextUi::money($amount, precision: 0);

		return ($amount < 0) ? '<span class="color-danger">'.$money.'</span>' : $money;

	}

	/**
	 * Une part des dettes que personne n'a saisie, celle à plus d'un an ou celle à moins d'un an qui s'en déduit, porte
	 * le tiret.
	 */
	private function moneyIfSet(?float $amount): string {
		return ($amount === NULL) ? \util\TextUi::none() : $this->money($amount);
	}

	/**
	 * Le numéro tel qu'il se lit sur un bilan, sans les zéros qui complètent une ligne d'écriture à
	 * huit chiffres (10150000 se lit 1015), mais jamais sous les trois chiffres d'un compte du plan :
	 * 12000000 se lit 120, pas 12. Les liens vers le journal, le grand livre et la balance gardent le
	 * numéro complet, que leur filtre attend.
	 */
	public function getClassLabel(string $class): string {
		return str_pad(rtrim($class, '0'), 3, '0');
	}

	/**
	 * Le libellé d'un compte : celui du plan de la structure, à défaut celui que porte la ligne (compte
	 * bancaire, tiers), à défaut celui du compte à deux chiffres.
	 */
	public function getAccountDescription(array $account, \Collection $cAccount): string {

		$class = (int)trim($account['class'], '0');

		if($cAccount->offsetExists($class)) {
			return $cAccount[$class]['description'];
		}

		if($account['description'] !== NULL) {
			return ucfirst(mb_strtolower($account['description'], 'UTF-8'));
		}

		$parent = (int)mb_substr($account['class'], 0, 2);

		return $cAccount->offsetExists($parent) ? $cAccount[$parent]['description'] : '';

	}

	private function getAnomalies(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $anomalies, string $date): string {

		$h = '';

		foreach($anomalies as $anomaly) {

			$values = [
				'class' => encode($this->getClassLabel($anomaly['class'])),
				'amount' => \util\TextUi::money(abs($anomaly['amount']), precision: 0),
				'date' => \util\DateUi::numeric($date),
			];

			$text = match($anomaly['type']) {
				BalanceSheetModelLib::ANOMALY_CASH_CREDIT => s("La caisse ({class}) a un solde créditeur de {amount} au {date}. Une caisse ne peut pas être négative, il manque une écriture ou l'une d'elles est en trop.", $values),
				BalanceSheetModelLib::ANOMALY_OPERATOR_DEBIT => s("Le compte de l'exploitant ({class}) a un solde débiteur de {amount} au {date}. Une société n'utilise pas ce compte, le bilan le présente dans les autres créances en attendant qu'il soit corrigé.", $values),
				BalanceSheetModelLib::ANOMALY_LOAN_DEBIT => s("Sur vos emprunts (n°{class}), vous avez enregistré {amount} de remboursements de plus que la somme empruntée au {date}, et le bilan affiche donc une dette en dessous de zéro.", $values),
				BalanceSheetModelLib::ANOMALY_INDIVIDUAL_EQUITY => ($anomaly['amount'] < 0) ?
					s("Le compte {class} a un solde débiteur de {amount} au {date}. Une entreprise individuelle n'a ni réserves ni report à nouveau, le bilan l'ajoute au capital individuel. Le résultat d'un exercice clos se vire au compte de l'exploitant.", $values) :
					s("Le compte {class} a un solde créditeur de {amount} au {date}. Une entreprise individuelle n'a ni réserves ni report à nouveau, le bilan l'ajoute au capital individuel. Le résultat d'un exercice clos se vire au compte de l'exploitant.", $values),
			};

			// Rien ne se corrige plus dans un exercice clos, et l'écran de clôture refuse un exercice sans ses à-nouveaux.
			if($anomaly['type'] === BalanceSheetModelLib::ANOMALY_LOAN_DEBIT and $eFinancialYear->isClosed() === FALSE and $eFinancialYear['acceptCloseView']) {
				$text .= ' <a href="'.\structure\StructureUi::urlConnected('/financialYear/:close', $eStructure).'&id='.$eFinancialYear['id'].'&tab='.\financialYear\ClosingLib::PHASE_RECONCILIATION.'">'.s("Voir sur la simulation de clôture").'</a>';
			}

			$h .= \main\DesignUi::getCallout('warning', '<p>'.$text.'</p>', 'mt-1');

		}

		return $h;

	}

	/**
	 * Le panneau d'un poste : ses comptes, avec la colonne des amortissements seulement si l'un d'eux
	 * en porte.
	 */
	public function getPost(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, \financialYear\FinancialYear $eFinancialYearComparison, string $model, string $side, array $post, \Collection $cAccount): \Panel {

		$isAssets = ($side === BalanceSheetModelLib::ASSETS);
		$hasDepreciation = ($isAssets and $post['hasDepreciation']);
		$hasComparison = $eFinancialYearComparison->notEmpty();

		if($hasComparison) {
			$context = s("exercice {year} comparé à {comparison}", ['year' => $eFinancialYear->getLabel(), 'comparison' => $eFinancialYearComparison->getLabel()]);
		} else {
			$context = s("exercice {value}", $eFinancialYear->getLabel());
		}

		$h = '<p class="color-muted">'.$this->getMassLabel($post['mass']).' · '.$context.'</p>';

		// Sans conteneur de défilement : brut et amortissements se masquent sous 576 px, le panneau tient à 360 px.
		$h .= '<table class="tr-bordered overview-sheet">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Compte").'</th>';
					if($isAssets) {
						$h .= '<th class="text-end hide-xs-down">'.s("Brut").'</th>';
					}
					if($hasDepreciation) {
						$h .= '<th class="text-end hide-xs-down">'.s("Amort. et dépr.").'</th>';
					}
					$h .= '<th class="text-end">'.s("Net {value}", $eFinancialYear->getLabel()).'</th>';
					if($hasComparison) {
						$h .= '<th class="text-end">'.s("Net {value}", $eFinancialYearComparison->getLabel()).'</th>';
					}
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				foreach(array_merge($post['accounts'], [NULL]) as $account) {

					$values = $account ?? $post;

					if($account === NULL) {
						$h .= '<tr class="tr-bold overview-sheet-total">';
							$h .= '<td>'.s("Total du poste").'</td>';
					} else {
						$h .= '<tr>';
							$h .= '<td>'.$this->getAccountLabel($eStructure, $eFinancialYear, $account, $cAccount).'</td>';
					}

						if($isAssets) {
							$h .= '<td class="text-end hide-xs-down">'.$this->money($values['currentBrut']).'</td>';
						}
						if($hasDepreciation) {
							$h .= '<td class="text-end hide-xs-down">'.$this->money($values['currentDepreciation']).'</td>';
						}
						$h .= '<td class="text-end">'.$this->money($values['currentNet']).'</td>';
						if($hasComparison) {
							$h .= '<td class="text-end">'.$this->money($values['comparisonNet']).'</td>';
						}

					$h .= '</tr>';

				}

			$h .= '</tbody>';

		$h .= '</table>';

		return new \Panel(
			id: 'panel-balance-sheet-post',
			title: $this->getPostLabel($model, $post['key'], $eFinancialYear->isIndividual()),
			body: $h
		);

	}

	/**
	 * Le bilan du PDF, toujours en regard : les postes, et leurs comptes dans la version détaillée.
	 */
	public function getPdf(\financialYear\FinancialYear $eFinancialYear, \financialYear\FinancialYear $eFinancialYearComparison, string $model, array $sheet, \Collection $cAccount, bool $hasDetail): string {

		$hasComparison = $eFinancialYearComparison->notEmpty();

		$widths = $hasComparison ? ['22%', '8.5%', '8.5%', '8.5%', '8.5%', '24%', '10%', '10%'] : ['26%', '10%', '10%', '10%', '26%', '18%'];

		$h = '<table class="pdf-table-bordered pdf-facing-table">';

			$h .= '<colgroup>';
				foreach($widths as $width) {
					$h .= '<col style="width: '.$width.'" />';
				}
			$h .= '</colgroup>';

			$h .= '<thead>';

				$h .= '<tr class="pdf-facing-heading">';
					$h .= '<th colspan="'.($hasComparison ? 5 : 4).'">'.s("Actif").'</th>';
					$h .= '<th colspan="'.($hasComparison ? 3 : 2).'" class="pdf-facing-split">'.s("Passif").'</th>';
				$h .= '</tr>';

				$h .= '<tr>';
					$h .= '<th rowspan="2">'.s("Poste").'</th>';
					$h .= '<th colspan="3" class="text-center">'.s("Exercice {value}", $eFinancialYear->getLabel()).'</th>';
					if($hasComparison) {
						$h .= '<th class="text-end">'.s("Exercice {value}", $eFinancialYearComparison->getLabel()).'</th>';
					}
					$h .= '<th rowspan="2" class="pdf-facing-split">'.s("Poste").'</th>';
					$h .= '<th class="text-end">'.s("Exercice {value}", $eFinancialYear->getLabel()).'</th>';
					if($hasComparison) {
						$h .= '<th class="text-end">'.s("Exercice {value}", $eFinancialYearComparison->getLabel()).'</th>';
					}
				$h .= '</tr>';

				$h .= '<tr>';
					$h .= '<th class="text-end">'.s("Brut").'</th>';
					$h .= '<th class="text-end">'.s("Amort. et dépr.").'</th>';
					$h .= str_repeat('<th class="text-end">'.s("Net").'</th>', $hasComparison ? 4 : 2);
				$h .= '</tr>';

			$h .= '</thead>';

			$h .= '<tbody>';

				$options = ['model' => $model, 'isIndividual' => $eFinancialYear->isIndividual(), 'hasComparison' => $hasComparison, 'hasDetail' => $hasDetail];

				$blocksAssets = $this->getBlocks($sheet[BalanceSheetModelLib::ASSETS], self::FACING_TOTALS[BalanceSheetModelLib::ASSETS]);
				$blocksLiabilities = $this->getBlocks($sheet[BalanceSheetModelLib::LIABILITIES], self::FACING_TOTALS[BalanceSheetModelLib::LIABILITIES]);

				// Le Total des dettes ferme son bloc : ses deux lignes « Dont » ouvrent le suivant.
				$indexDebtTerm = NULL;

				if($sheet['debtTerm'] !== NULL and $sheet['debtTerm']['isShown']) {
					foreach($blocksLiabilities as $index => $blockLiabilities) {
						if(end($blockLiabilities)['key'] === 'debts') {
							$indexDebtTerm = $index + 1;
						}
					}
				}

				foreach($blocksAssets as $index => $blockAssets) {

					$linesAssets = $this->expand($blockAssets, $hasDetail);
					$linesLiabilities = $this->expand($blocksLiabilities[$index] ?? [], $hasDetail);

					if($index === $indexDebtTerm) {
						array_unshift($linesLiabilities, ...$this->getPdfDebtTermLines($sheet['debtTerm']));
					}

					$lines = max(count($linesAssets), count($linesLiabilities));

					$totalAssets = array_pop($linesAssets);
					$totalLiabilities = array_pop($linesLiabilities);

					for($line = 0; $line < $lines - 1; $line++) {
						$h .= '<tr>';
							$h .= $this->getPdfCells(BalanceSheetModelLib::ASSETS, $linesAssets[$line] ?? NULL, $cAccount, $options);
							$h .= $this->getPdfCells(BalanceSheetModelLib::LIABILITIES, $linesLiabilities[$line] ?? NULL, $cAccount, $options);
						$h .= '</tr>';
					}

					$h .= '<tr>';
						$h .= $this->getPdfCells(BalanceSheetModelLib::ASSETS, $totalAssets, $cAccount, $options);
						$h .= $this->getPdfCells(BalanceSheetModelLib::LIABILITIES, $totalLiabilities, $cAccount, $options);
					$h .= '</tr>';

				}

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	private function getPdfCells(string $side, ?array $line, \Collection $cAccount, array $options): string {

		$isAssets = ($side === BalanceSheetModelLib::ASSETS);
		$count = ($isAssets ? 4 : 2) + ($options['hasComparison'] ? 1 : 0);
		$split = $isAssets ? '' : ' pdf-facing-split';

		if($line === NULL) {
			return '<td class="'.trim($split).'"></td>'.str_repeat('<td></td>', $count - 1);
		}

		$row = $line['row'];

		if($row['type'] === 'debtTerm') {

			$h = '<td class="'.trim($split).'">'.$this->getDebtTermLabel($row['key']).'</td>';
			$h .= '<td class="text-end">'.$this->moneyPdfIfSet($row['current']).'</td>';

			if($options['hasComparison']) {
				$h .= '<td class="text-end">'.$this->moneyPdfIfSet($row['comparison']).'</td>';
			}

			return $h;

		}

		if($line['account'] !== NULL) {
			$values = $line['account'];
			$label = encode($this->getClassLabel($values['class']).' '.$this->getAccountDescription($values, $cAccount));
			$class = '';
		} else if($row['type'] === 'title') {
			return '<td colspan="'.$count.'" class="color-muted'.$split.'">'.$this->getTitleLabel($row['key']).'</td>';
		} else {
			$values = $row;
			$label = ($row['type'] === 'total') ? $this->getTotalLabel($options['model'], $row['key']) : $this->getPostLabel($options['model'], $row['key'], $options['isIndividual']);
			$class = ($row['type'] === 'total' or $options['hasDetail']) ? ' td-bold' : '';
		}

		$h = '<td class="'.trim($class.$split).'">'.$label.'</td>';

		if($isAssets) {
			$h .= '<td class="text-end'.$class.'">'.\util\TextUi::money($values['currentBrut'], precision: 0).'</td>';
			$h .= '<td class="text-end'.$class.'">'.\util\TextUi::money($values['currentDepreciation'], precision: 0).'</td>';
		}

		$h .= '<td class="text-end'.$class.'">'.\util\TextUi::money($values['currentNet'], precision: 0).'</td>';

		if($options['hasComparison']) {
			$h .= '<td class="text-end'.$class.'">'.\util\TextUi::money($values['comparisonNet'], precision: 0).'</td>';
		}

		return $h;

	}

	private function getPdfDebtTermLines(array $debtTerm): array {

		$lines = [];

		foreach(['beyond', 'below'] as $key) {
			$lines[] = [
				'row' => [
					'type' => 'debtTerm',
					'key' => $key,
					'current' => $debtTerm['current'][$key],
					'comparison' => ($debtTerm['comparison'] === NULL) ? NULL : $debtTerm['comparison'][$key],
				],
				'account' => NULL,
			];
		}

		return $lines;

	}

	private function moneyPdfIfSet(?float $amount): string {
		return ($amount === NULL) ? \util\TextUi::none() : \util\TextUi::money($amount, precision: 0);
	}

	/**
	 * Les trois chiffres qui ouvrent le PDF : le total de l'actif, celui des capitaux propres et le
	 * poste des disponibilités (BalanceSheetModelLib::distribute()).
	 */
	public function getPdfFigures(array $sheet): array {

		return [
			[\util\TextUi::money($sheet['figures']['total'], precision: 0), s("Total du bilan")],
			[\util\TextUi::money($sheet['figures']['equity'], precision: 0), s("Capitaux propres")],
			[\util\TextUi::money($sheet['figures']['cash'], precision: 0), s("Trésorerie")],
		];

	}

	/**
	 * La mention du modèle, en pied du PDF.
	 */
	public static function getModelMention(string $model): string {

		return match($model) {
			BalanceSheetModelLib::AGRICULTURAL => s("Modèle du règlement ANC n° 2020-04, art. 121-2."),
			BalanceSheetModelLib::ABRIDGED => s("Modèle du système abrégé du plan comptable général, art. 822-1."),
		};

	}

	public function getPostLabel(string $model, string $key, bool $isIndividual): string {

		if($key === 'capital') {
			return $isIndividual ? s("Capital individuel") : match($model) {
				BalanceSheetModelLib::AGRICULTURAL => s("Capital social"),
				BalanceSheetModelLib::ABRIDGED => s("Capital"),
			};
		}

		if($model === BalanceSheetModelLib::ABRIDGED) {

			$label = match($key) {
				'tangible' => s("Immobilisations corporelles"),
				'financial' => s("Immobilisations financières"),
				'stocks' => s("Stocks et en-cours"),
				'otherReceivables' => s("Autres créances"),
				'assetsAccruals', 'liabilitiesAccruals' => s("Comptes de régularisation (V)"),
				'revaluation' => s("Écarts de réévaluation et d'équivalence"),
				'otherEquity' => s("Autres fonds propres (II)"),
				'provisions' => s("Provisions (III)"),
				'loans' => s("Emprunts et dettes assimilées"),
				'advancesReceived' => s("Avances et acomptes reçus sur commandes en cours"),
				'suppliers' => s("Fournisseurs et comptes rattachés"),
				default => NULL,
			};

			if($label !== NULL) {
				return $label;
			}

		}

		return match($key) {
			'subscribedCapital' => s("Capital souscrit non appelé (I)"),
			'establishmentCosts' => s("Frais d'établissement (II)"),
			'intangible' => s("Immobilisations incorporelles"),
			'land' => s("Terrains"),
			'landDevelopment' => s("Aménagements fonciers"),
			'soilImprovement' => s("Améliorations des sols et des milieux"),
			'buildings' => s("Constructions"),
			'equipment' => s("Installations techniques, matériel et outillage"),
			'otherTangible', 'otherFinancial', 'otherReceivables', 'otherFinancialDebts' => s("Autres"),
			'breedingAnimals' => s("Animaux reproducteurs"),
			'serviceAnimals' => s("Animaux de service"),
			'perennialPlantations' => s("Plantations pérennes"),
			'otherPlants' => s("Autres végétaux immobilisés"),
			'tangibleInProgress' => s("Immobilisations corporelles en cours"),
			'fixedAssetAdvances' => s("Avances et acomptes"),
			'participations' => s("Participations"),
			'participationReceivables' => s("Créances rattachées à des participations"),
			'longAnimals', 'shortAnimals' => s("Animaux"),
			'longCropAdvances', 'shortCropAdvances' => s("Avances aux cultures"),
			'longOtherPlants', 'shortOtherPlants' => s("Autres végétaux"),
			'longWines' => s("Vins et alcools"),
			'longInProgress' => s("Autres en-cours (biens et services)"),
			'shortInProgress' => s("En-cours (biens et services)"),
			'supplies' => s("Approvisionnements et marchandises"),
			'products' => s("Produits"),
			'advancesPaid' => s("Avances et acomptes versés sur commandes"),
			'customers' => s("Créances clients et comptes rattachés"),
			'otherCustomers' => s("Créances autres clients et comptes rattachés"),
			'prepaidExpenses' => s("Charges constatées d'avance"),
			'securities' => s("Valeurs mobilières de placement"),
			'cash' => s("Disponibilités"),
			'issueCosts' => s("Frais d'émission d'emprunt à étaler (V)"),
			'conversionAssets' => s("Écarts de conversion et différences d'évaluation actif"),
			'premiums' => s("Primes d'émission, de fusion, d'apport"),
			'revaluation' => $isIndividual ? s("Écart de réévaluation") : s("Écarts de réévaluation"),
			'reserves' => s("Réserves"),
			'retainedEarnings' => s("Report à nouveau"),
			'result' => s("Résultat de l'exercice (bénéfice ou perte)"),
			'investmentGrants' => s("Subventions d'investissement"),
			'regulatedProvisions' => s("Provisions réglementées"),
			'nonRepayableFunds' => s("Fonds non remboursables"),
			'conditionalAdvances' => s("Avances conditionnées"),
			'grantorRights' => s("Droits du concédant"),
			'riskProvisions' => $isIndividual ? s("Provisions pour risques et charges (II)") : s("Provisions pour risques et charges (III)"),
			'bankLoans' => s("Emprunts et dettes auprès des établissements de crédit"),
			'bankOverdrafts' => s("Concours bancaires courants et découverts bancaires"),
			'advancesReceived' => s("Avances et acomptes reçus sur commandes"),
			'suppliers' => s("Dettes fournisseurs et comptes rattachés"),
			'otherSuppliers' => s("Dettes autres fournisseurs et comptes rattachés"),
			'taxSocial' => s("Dettes fiscales et sociales"),
			'fixedAssetSuppliers' => s("Dettes sur immobilisations et comptes rattachés"),
			'otherDebts' => s("Autres dettes"),
			'deferredIncome' => s("Produits constatés d'avance"),
			'conversionLiabilities' => s("Écarts de conversion et différences d'évaluation passif"),
		};

	}

	private function getTitleLabel(string $key): string {

		return match($key) {
			'tangible' => s("Immobilisations corporelles (hors biens vivants)"),
			'living' => s("Immobilisations corporelles (biens vivants)"),
			'financial' => s("Immobilisations financières"),
			'longCycle' => s("Biens vivants et en-cours (cycle long)"),
			'shortCycle' => s("Biens vivants et en-cours (cycle court)"),
			'stocks' => s("Stocks"),
			'receivables' => s("Créances"),
			'financialDebts' => s("Dettes financières"),
			'otherDebtsTitle' => s("Autres dettes"),
		};

	}

	public function getDebtTermLabel(string $key): string {

		return match($key) {
			'beyond' => s("Dont à plus d'un an"),
			'below' => s("Dont à moins d'un an"),
		};

	}

	public function getTotalLabel(string $model, string $key): string {

		return match($key) {
			'fixedAssets' => s("Total de l'actif immobilisé (III)"),
			'currentAssets' => s("Total de l'actif circulant (IV)"),
			'assets' => s("Total général de l'actif"),
			'equity' => s("Total des capitaux propres (I)"),
			'otherEquity' => s("Total des autres fonds propres (II)"),
			'debts' => match($model) {
				BalanceSheetModelLib::AGRICULTURAL => s("Total des dettes"),
				BalanceSheetModelLib::ABRIDGED => s("Total des dettes (IV)"),
			},
			'liabilities' => s("Total général du passif"),
		};

	}

	private function getMassLabel(string $mass): string {

		return match($mass) {
			'unpaidCapital' => s("Capital souscrit non appelé"),
			'establishment' => s("Frais d'établissement"),
			'fixedAssets' => s("Actif immobilisé"),
			'currentAssets' => s("Actif circulant"),
			'assetsRegularisation', 'liabilitiesRegularisation' => s("Comptes de régularisation"),
			'equity' => s("Capitaux propres"),
			'otherEquity' => s("Autres fonds propres"),
			'provisions' => s("Provisions"),
			'debts' => s("Dettes"),
		};

	}

}
?>
