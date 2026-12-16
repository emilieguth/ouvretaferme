<?php
namespace journal;

Class BalanceUi {

	public function __construct() {
	}

	public function getEmpty(bool $canCreate): string {

		$buttons = '';

		if($canCreate) {
			$buttons .= '<a href="'.\structure\StructureUi::urlConnected('/journal/operation:create').'" class="btn btn-primary">'.s("Enregistrer une écriture").'</a>';
		}

		return \main\DesignUi::getBlockEmpty(
			s("Il n'y a aucune écriture comptable sur cet exercice"),
			s("La balance se calcule automatiquement à partir des écritures comptables."),
			$buttons
		);

	}

	public static function url(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $filters): string {
		return \structure\StructureUi::urlJournal($eStructure, $eFinancialYear).'/balance'.($filters === [] ? '' : '?'.http_build_query($filters));
	}

	public function getTitle(\structure\Structure $eStructure, \financialYear\Document $eDocument, string $type, int $precision, string $search = ''): string {

		if($eStructure['eFinancialYear']->isAccrualEnabled()) {
			$pages = new \main\DesignUi()->getPages(ThirdPartyBalanceUi::getPages($eStructure, ThirdPartyBalanceUi::PAGE_BALANCE));
		} else {
			$pages = '';
		}

		return \main\DesignUi::getPageHeader(
			s("La balance"),
			context: \structure\StructureUi::getSelectedFinancialYear($eStructure),
			tools: new \financialYear\DocumentUi()->getPdfLink($eStructure, $eDocument, $type.'&precision='.$precision),
			pages: $pages,
			search: $search
		);

	}

	/** Les familles de critères, dans l'ordre où les jetons se lisent. La clé est le paramètre de l'adresse. */
	public static function getOmniboxGroups(): array {

		return [
			'accountLabel' => s("Compte"),
			'period' => s("Période"),
			'startDate' => s("Début"),
			'endDate' => s("Fin"),
			'precision' => s("Précision"),
			'summary' => s("Synthèse"),
			'proof' => s("Justificatifs"),
		];

	}

	/**
	 * Les deux bornes de période n'en font qu'une quand elles couvrent un mois entier, qui est ce que
	 * le déroulant propose, comme au livre journal : deux jetons pour un geste unique se retirent mal.
	 */
	public function getOmnibox(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $filters, bool $hasProof): string {

		$groups = self::getOmniboxGroups();

		$startDate = $filters['startDate'] ?? NULL;
		$endDate = $filters['endDate'] ?? NULL;
		$isMonth = (
			$startDate !== NULL and
			$endDate !== NULL and
			$startDate === date('Y-m-01', strtotime($startDate)) and
			$endDate === date('Y-m-t', strtotime($startDate))
		);

		$tokens = [];

		foreach(array_intersect_key($groups, $filters) as $criterion => $group) {

			$value = $filters[$criterion];
			$removed = [$criterion => NULL];

			if($isMonth and $criterion === 'endDate') {
				continue;
			}

			if($isMonth and $criterion === 'startDate') {
				$group = $groups['period'];
				$label = \util\DateUi::textual($value, \util\DateUi::MONTH_YEAR);
				$removed['endDate'] = NULL;
			} else {
				$label = match($criterion) {
					'accountLabel' => (mb_strlen($value) >= 8) ? $value : s("Comptes {value}", $value),
					'startDate' => s("À partir du {value}", \util\DateUi::numeric($value, \util\DateUi::DATE)),
					'endDate' => s("Jusqu'au {value}", \util\DateUi::numeric($value, \util\DateUi::DATE)),
					'precision' => self::getPrecisionLabel((int)$value),
					'summary' => s("Avec la synthèse par compte"),
					'proof' => s("Visualiser la part d'écritures justifiées"),
				};
			}

			$tokens[] = [
				'group' => $group,
				'value' => $criterion.':'.$value,
				'label' => $label,
				'url' => self::url($eStructure, $eFinancialYear, array_diff_key($filters, $removed)),
			];

		}

		$chips = [$groups['period'], $groups['precision'], $groups['summary']];

		if($hasProof) {
			$chips[] = $groups['proof'];
		}

		return \main\OmniboxUi::get(
			suggestionsUrl: '/journal/balance:query',
			// L'exercice voyage d'ordinaire dans le chemin, que la source de suggestions n'a pas : sans
			// lui elle retomberait sur le dernier exercice que le membre a ouvert.
			suggestionsBody: ['structure' => $eStructure['id'], 'financialYear' => $eFinancialYear['id']] + $filters,
			tokens: $tokens,
			placeholder: s("Compte, période, précision..."),
			clear: ($filters === []) ? NULL : self::url($eStructure, $eFinancialYear, []),
			folded: TRUE,
			chips: $chips,
			familyAside: TRUE
		);

	}

	/**
	 * Ce que la recherche propose pour ce qui est tapé. Les mois, la précision, la synthèse et les
	 * justificatifs passent quand rien n'est tapé : ils ne se devinent pas, alors qu'un compte se
	 * trouve en tapant son numéro ou son nom.
	 */
	public function getOmniboxSuggestions(
		\structure\Structure $eStructure,
		\financialYear\FinancialYear $eFinancialYear,
		array $filters,
		array $accountLabels,
		string $query,
		bool $hasProof
	): array {

		$groups = self::getOmniboxGroups();

		$needle = toFqn($query);
		$matches = fn(string $label) => ($needle === '' or str_contains(toFqn($label), $needle));

		$suggestions = [];

		$add = function(string $group, array $changes, string $label) use (&$suggestions, $groups, $eStructure, $eFinancialYear, $filters) {

			if(array_intersect_assoc($changes, $filters) === $changes) {
				return;
			}

			$suggestions[] = [
				'group' => $groups[$group],
				'value' => $group.':'.implode(':', $changes),
				'label' => $label,
				'url' => self::url($eStructure, $eFinancialYear, array_merge($filters, $changes)),
			];

		};

		// Le préfixe avant les comptes eux-mêmes, comme sur le livre journal : c'est la seule façon de
		// chercher une classe entière, et le déroulant ne montre que les premières entrées par famille.
		if(ctype_digit($query) and mb_strlen($query) < 8) {
			$add('accountLabel', ['accountLabel' => $query], s("Tous les comptes {value}", $query));
		}

		foreach($accountLabels as $accountLabel => $accountDescription) {

			if(
				str_starts_with((string)$accountLabel, $query) or
				($accountDescription !== NULL and str_contains(toFqn($accountDescription), $needle))
			) {
				$add('accountLabel', ['accountLabel' => (string)$accountLabel], trim($accountLabel.' '.$accountDescription));
			}

		}

		// Les mois de l'exercice sur une rangée de pastilles de calendrier, comme au livre journal, puis « Autre mois ».
		$monthUrls = [];
		$selectedMonth = NULL;

		foreach(array_reverse(JournalUi::getOmniboxMonths($eFinancialYear)) as $month) {

			$changes = ['startDate' => $month, 'endDate' => date('Y-m-t', strtotime($month))];
			$isSelected = (array_intersect_assoc($changes, $filters) === $changes);

			if($isSelected) {
				$selectedMonth = substr($month, 0, 7);
			}

			$monthUrls[substr($month, 0, 7)] = self::url($eStructure, $eFinancialYear, $isSelected ? array_diff_key($filters, $changes) : array_merge($filters, $changes));

		}

		array_push($suggestions, ...\main\OmniboxUi::getMonthSuggestions(
			$groups['period'],
			$monthUrls,
			$selectedMonth,
			JournalUi::getOmniboxMonthsShown(array_keys($monthUrls)),
			self::url($eStructure, $eFinancialYear, $filters),
			$query,
			fn(string $month) => 'period:'.$month.'-01:'.date('Y-m-t', strtotime($month.'-01'))
		));

		$date = JournalUi::readOmniboxDate($query);

		if($date !== NULL) {
			$add('startDate', ['startDate' => $date], \util\DateUi::numeric($date, \util\DateUi::DATE));
			$add('endDate', ['endDate' => $date], \util\DateUi::numeric($date, \util\DateUi::DATE));
		}

		// Trois chiffres sont la précision de la balance sans critère : la proposer n'y changerait rien. Au-delà
		// de 8, seuls les numéros propres des tiers se distinguent encore, et leur longueur maximale les montre entiers.
		foreach([...range(3, \account\AccountLabelLib::ACCOUNT_LABEL_SIZE), \thirdParty\ThirdParty::model()->getPropertyRange('customerAccountNumber')[1]] as $precision) {

			$label = self::getPrecisionLabel($precision);

			if(($precision !== 3 or isset($filters['precision'])) and $matches($label)) {
				$add('precision', ['precision' => (string)$precision], $label);
			}

		}

		$label = s("Avec la synthèse par compte");

		if($matches($label)) {
			$add('summary', ['summary' => '1'], $label);
		}

		$label = s("Visualiser la part d'écritures justifiées");

		if($hasProof and $matches($label)) {
			$add('proof', ['proof' => '1'], $label);
		}

		// Sans frappe, la période passe sous les autres familles, comme la date dans la recherche des ventes : les états qui
		// disent le travail à faire se lisent d'abord, et « Autre mois » s'ouvre sans repousser les familles. Devant du
		// texte, elle garde sa place, pour qu'un mois tapé reste ce que la touche Entrée retient.
		if($query === '') {
			$isPeriod = fn(array $suggestion) => in_array($suggestion['group'], [$groups['period']], TRUE);
			$suggestions = [...array_values(array_filter($suggestions, fn(array $suggestion) => $isPeriod($suggestion) === FALSE)), ...array_values(array_filter($suggestions, $isPeriod))];
		}

		return $suggestions;

	}

	/**
	 * La précision détaillée ne se nomme pas par sa longueur : un numéro de tiers peut mêler chiffres et
	 * lettres, et elle rend chaque numéro tel qu'il est écrit, quelle que soit sa longueur.
	 */
	private static function getPrecisionLabel(int $precision): string {

		if($precision > \account\AccountLabelLib::ACCOUNT_LABEL_SIZE) {
			return s("Comptes en entier");
		} else {
			return s("Comptes à {value} chiffres", $precision);
		}

	}

	/**
	 * Une seule ligne d'en-tête, quatre colonnes.
	 *
	 * Le document tenait sur deux niveaux d'en-tête et neuf colonnes, dont deux
	 * pour chaque solde selon son sens. Un solde signé dit la même chose en une
	 * colonne.
	 *
	 * Pas de colonne d'écart : elle se lisait contre le solde de l'exercice
	 * précédent, qui n'est écrit nulle part sur le document. Un « + 4 583 € » sans
	 * le montant dont il part ne se vérifie pas, et la balance est justement le
	 * document qu'on lit pour vérifier.
	 */
	public function getPdfTHead(\financialYear\FinancialYear $eFinancialYear): string {

		$h = '<tr>';
			$h .= '<th>'.s("Compte").'</th>';
			$h .= '<th class="text-end">'.s("Débit").'</th>';
			$h .= '<th class="text-end">'.s("Crédit").'</th>';
			$h .= '<th class="text-end">'.s("Solde {value}", $eFinancialYear->getLabel()).'</th>';
		$h .= '</tr>';

		return $h;

	}

	public function getTBody(\financialYear\FinancialYear $eFinancialYear, \financialYear\FinancialYear $eFinancialYearPrevious, array $balance, array $balancePrevious, \Search $search, string $for, bool $hasProof = FALSE, bool $showProof = FALSE, float $nonJustified = 0.0): string {

		$hasPrevious = $eFinancialYearPrevious->notEmpty();
		$classes = array_unique(array_merge(array_keys($balance), array_keys($balancePrevious)));
		asort($classes, SORT_STRING);

		$hasSummary = (bool)$search->get('summary');

		$totalDebitCurrent = 0;
		$totalCreditCurrent = 0;
		$totalDebitPrevious = 0;
		$totalCreditPrevious = 0;

		$lastClass = NULL;

		$h = '';

		foreach($classes as $class) {

			$lineCurrent = $balance[$class] ?? ['debit' => 0.0, 'credit' => 0.0, 'isControlled' => FALSE, 'isAboveThreshold' => FALSE];
			$linePrevious = $balancePrevious[$class] ?? ['debit' => 0.0, 'credit' => 0.0];

			if($hasSummary) {

				if($lastClass !== NULL and $lastClass !== (int)mb_substr($class, 0, 1)) {
					$h .= $this->displaySummary($this->getSumByClass($lastClass, $balance, $balancePrevious), $hasPrevious, $showProof);
				}
			}

			if(isset($lineCurrent['account'])) {
				$account = $lineCurrent['account'];
			} else {
				$account = $linePrevious['account'];
			}
			$urlAccountDetail = \structure\StructureUi::urlFinancialYear($eFinancialYearPrevious).'/journal/livre-journal?accountLabel='.encode($lineCurrent['accountDetail'] ?? $linePrevious['accountDetail'] ?? '');
			$h .= '<tr>';
				$h .= '<td class="text-end">';
					if(isset($lineCurrent['account'])) {
						$h .= new \overview\CommonUi()->getDropdownClass(\structure\Structure::getConnected(), $eFinancialYear, $account, withoutProofLabel: ($hasProof and $lineCurrent['isControlled']) ? (string)$class : NULL);
					} else {
						$h .= new \overview\CommonUi()->getDropdownClass(\structure\Structure::getConnected(), $eFinancialYearPrevious, $account);
					}
				$h .= '</td>';
				$h .= '<td class="text-center">';
					$h .= '<span class="color-muted font-xs"><a href="'.$urlAccountDetail.'">'.encode($lineCurrent['accountDetail'] ?? $linePrevious['accountDetail'] ?? '').'</a></span>';
				$h .= '</td>';
				$h .= '<td>';
					$h .= encode($lineCurrent['accountLabel'] ?? $linePrevious['accountLabel']);
					if($showProof and $lineCurrent['isAboveThreshold']) {
						$h .= '<div class="mt-1">'.$this->getAboveThreshold().'</div>';
					}
				$h .= '</td>';

				$h .= '<td class="text-end t-highlight hide-xs-down">'.\util\TextUi::money($lineCurrent['debit']).'</td>';
				$h .= '<td class="text-end t-highlight hide-xs-down">'.\util\TextUi::money($lineCurrent['credit']).'</td>';

				$h .= $this->getBalanceColumns($lineCurrent['debit'], $lineCurrent['credit']);
				$h .= $this->getBalanceCell($lineCurrent['debit'], $lineCurrent['credit']);

				if($showProof) {
					if($lineCurrent['isControlled']) {
						$h .= '<td class="text-end t-highlight hide-xs-down">'.\util\TextUi::money($lineCurrent['nonJustified']).'</td>';
						$h .= '<td class="text-end td-min-content hide-xs-down">'.\util\TextUi::pc($lineCurrent['share'], 1, fixed: TRUE).'</td>';
					} else {
						$h .= '<td class="t-highlight hide-xs-down"></td>';
						$h .= '<td class="hide-xs-down"></td>';
					}
				}

				if($hasPrevious) {
					$h .= $this->getBalanceColumns($linePrevious['debit'], $linePrevious['credit']);
				}
			$h .= '</tr>';

			$totalDebitCurrent += $lineCurrent['debit'];
			$totalCreditCurrent += $lineCurrent['credit'];

			$totalDebitPrevious += $linePrevious['debit'];
			$totalCreditPrevious += $linePrevious['credit'];

			if($hasSummary) {
				$lastClass = (int)mb_substr($class, 0, 1);
			}

		}

		if($hasSummary) {
			$h .= $this->displaySummary($this->getSumByClass($lastClass, $balance, $balancePrevious), $hasPrevious, $showProof);
		}

		$h .= '<tr class="tr-bold">';
			$h .= '<td></td>';
			$h .= '<td></td>';
			$h .= '<td class="text-end">'.s("Totaux").'</td>';
			$h .= '<td class="text-end t-highlight hide-xs-down">'.\util\TextUi::money($totalDebitCurrent).'</td>';
			$h .= '<td class="text-end t-highlight hide-xs-down">'.\util\TextUi::money($totalCreditCurrent).'</td>';
			$h .= $this->getBalanceColumns($totalDebitCurrent, $totalCreditCurrent);
			$h .= $this->getBalanceCell($totalDebitCurrent, $totalCreditCurrent);
			if($showProof) {
				$h .= '<td class="text-end t-highlight hide-xs-down">'.\util\TextUi::money($nonJustified).'</td>';
				$h .= '<td class="hide-xs-down"></td>';
			}
			if($hasPrevious) {
				$h .= $this->getBalanceColumns($totalDebitPrevious, $totalCreditPrevious);
			}
		$h .= '</tr>';

		return $h;
	}

	private function getSumByClass(int $class, array $balance, array $balancePrevious = []): array {

		$total = [
			'totalDebit' => 0,
			'totalCredit' => 0,
			'totalDebitPrevious' => 0,
			'totalCreditPrevious' => 0,
		];

		foreach($balance as $currentClass => $values) {
			if((int)mb_substr($currentClass, 0, 1) !== $class) {
				continue;
			}
			$total['totalDebit'] += $values['debit'] ?? 0;
			$total['totalCredit'] += $values['credit'] ?? 0;
		}

		foreach($balancePrevious as $currentClass => $values) {
			if((int)mb_substr($currentClass, 0, 1) !== $class) {
				continue;
			}
			$total['totalDebitPrevious'] += $values['debit'] ?? 0;
			$total['totalCreditPrevious'] += $values['credit'] ?? 0;
		}

		return [
			'class' => $class,
			'totalDebit' => $total['totalDebit'],
			'totalCredit' => $total['totalCredit'],
			'balanceDebit' => $total['totalDebit'] > $total['totalCredit'] ? $total['totalDebit'] - $total['totalCredit'] : 0,
			'balanceCredit' => $total['totalCredit'] > $total['totalDebit'] ? $total['totalCredit'] - $total['totalDebit'] : 0,
			'balanceDebitPrevious' => $total['totalDebitPrevious'] > $total['totalCreditPrevious'] ? $total['totalDebitPrevious'] - $total['totalCreditPrevious'] : 0,
			'balanceCreditPrevious' => $total['totalCreditPrevious'] > $total['totalDebitPrevious'] ? $total['totalCreditPrevious'] - $total['totalDebitPrevious'] : 0,
		];
	}

	public function getPdfTBody(array $balance): string {

		$classes = array_keys($balance);
		asort($classes, SORT_STRING);

		$h = '';
		$lastClass = NULL;

		foreach($classes as $class) {

			$lineCurrent = $balance[$class];

			// La classe ouvre son bloc au lieu de le fermer : sur une balance de deux
			// cents lignes, savoir dans quelle classe on est demande sinon de remonter
			// jusqu'au titre suivant.
			$currentClass = (int)mb_substr((string)$class, 0, 1);

			if($currentClass !== $lastClass) {
				$h .= $this->getPdfClassLine($this->getSumByClass($currentClass, $balance));
				$lastClass = $currentClass;
			}

			// Le numéro du groupe dès que la précision descend sous le compte du plan, le compte
			// lui-même sinon. Le choix se fait ligne à ligne et non par type de document : à cinq
			// chiffres, plusieurs groupes remontent au même compte du plan, et le document
			// répéterait le même numéro sur des lignes qui portent des montants différents.
			$label = ($lineCurrent['accountDetail'] !== '') ? $lineCurrent['accountDetail'] : $lineCurrent['account'];

			$h .= '<tr class="pdf-tr-ml-1">';

				$h .= '<td>'.encode($label.' '.$lineCurrent['accountLabel']).'</td>';
				$h .= '<td class="text-end">'.\util\TextUi::money($lineCurrent['debit'], precision: 0).'</td>';
				$h .= '<td class="text-end">'.\util\TextUi::money($lineCurrent['credit'], precision: 0).'</td>';
				$h .= '<td class="text-end">'.\util\TextUi::money($this->getBalance($lineCurrent['debit'], $lineCurrent['credit']), precision: 0).'</td>';

			$h .= '</tr>';

		}

		$h .= $this->getPdfSummary($balance);

		return $h;

	}

	/**
	 * Le récapitulatif de bas de document.
	 *
	 * Le total de la balance est le pied du tableau des comptes ; les deux lignes qui
	 * le précèdent le décomposent entre les comptes de bilan (classes 1 à 5) et les
	 * comptes de gestion (classes 6 et 7), dont l'écart donne le résultat.
	 */
	private function getPdfSummary(array $balance): string {

		$debitBalanceSheet = 0.0;
		$creditBalanceSheet = 0.0;
		$debitIncome = 0.0;
		$creditIncome = 0.0;

		$incomeClasses = [\account\AccountSetting::CHARGE_ACCOUNT_CLASS, \account\AccountSetting::PRODUCT_ACCOUNT_CLASS];

		foreach($balance as $class => $line) {

			if(in_array((int)mb_substr((string)$class, 0, 1), $incomeClasses, TRUE)) {
				$debitIncome += $line['debit'];
				$creditIncome += $line['credit'];
			} else {
				$debitBalanceSheet += $line['debit'];
				$creditBalanceSheet += $line['credit'];
			}

		}

		$h = $this->getPdfSummaryLine(s("Totaux des comptes de bilan"), $debitBalanceSheet, $creditBalanceSheet, 'overview_group-total tr-bold pdf-tr-summary');
		$h .= $this->getPdfSummaryLine(s("Totaux des comptes de gestion"), $debitIncome, $creditIncome, 'overview_group-total tr-bold');
		$h .= $this->getPdfSummaryLine(s("Total de la balance"), $debitBalanceSheet + $debitIncome, $creditBalanceSheet + $creditIncome, 'overview_line tr-bold pdf-tr-title text-upper');

		// Le résultat se lit sur les comptes de gestion, produits moins charges. Le libellé
		// porte son sens pour qu'aucun signe n'ait à être interprété.
		$result = round($creditIncome - $debitIncome, 2);

		if($result > 0) {
			$label = s("Résultat de l'exercice · bénéfice");
		} else if($result < 0) {
			$label = s("Résultat de l'exercice · perte");
		} else {
			$label = s("Résultat de l'exercice");
		}

		$h .= '<tr class="tr-bold">';
			$h .= '<td>'.$label.'</td>';
			$h .= '<td></td>';
			$h .= '<td></td>';
			$h .= '<td class="text-end">'.\util\TextUi::money(abs($result), precision: 0).'</td>';
		$h .= '</tr>';

		return $h;

	}

	private function getPdfSummaryLine(string $label, float $debit, float $credit, string $class): string {

		$h = '<tr class="'.$class.'">';
			$h .= '<td>'.$label.'</td>';
			$h .= '<td class="text-end">'.\util\TextUi::money($debit, precision: 0).'</td>';
			$h .= '<td class="text-end">'.\util\TextUi::money($credit, precision: 0).'</td>';
			$h .= '<td class="text-end">'.\util\TextUi::money(round($debit - $credit, 2), precision: 0).'</td>';
		$h .= '</tr>';

		return $h;

	}

	/**
	 * L'intertitre d'une classe, avec ses cumuls.
	 */
	private function getPdfClassLine(array $sum): string {

		$label = match($sum['class']) {
			1 => s("Comptes de capitaux"),
			2 => s("Comptes d'immobilisation"),
			3 => s("Comptes de stocks et encours"),
			4 => s("Comptes de tiers"),
			5 => s("Comptes financiers"),
			6 => s("Comptes de charges"),
			7 => s("Comptes de produits"),
			default => s("Classe {value}", $sum['class']),
		};

		$h = '<tr class="overview_group-total tr-bold">';
			$h .= '<td>'.s("Classe {class} · {label}", ['class' => $sum['class'], 'label' => $label]).'</td>';
			$h .= '<td class="text-end">'.\util\TextUi::money($sum['totalDebit'], precision: 0).'</td>';
			$h .= '<td class="text-end">'.\util\TextUi::money($sum['totalCredit'], precision: 0).'</td>';
			$h .= '<td class="text-end">'.\util\TextUi::money($sum['balanceDebit'] - $sum['balanceCredit'], precision: 0).'</td>';
		$h .= '</tr>';

		return $h;

	}

	/**
	 * Le solde d'un compte : débit moins crédit, positif s'il est débiteur.
	 *
	 * Une seule convention pour toutes les classes, à l'écran comme dans le document. Le
	 * document en appliquait une par classe — `AccountSetting::ASSET_CLASSES` ne contient
	 * que la classe 2, donc tout le reste sortait avec le signe inverse : un compte en
	 * banque de 16 987 € au crédit de la ferme s'imprimait « -16 987 € » alors que l'écran
	 * le met en colonne débit et que le bilan le compte en trésorerie positive. L'écart de
	 * l'exercice, calculé sur ce solde, héritait de l'inversion.
	 */
	private function getBalance(float $debit, float $credit): float {

		// Un cumul qui solde exactement un compte laisse un epsilon, que le zéro ne reconnaîtrait pas. Un zéro
		// négatif de l'arrondi (-0.0) s'écrit « 0,00 € » : TextUi::money() le ramène à zéro.
		return round($debit - $credit, 2);

	}

	/**
	 * Au téléphone, le solde remplace les colonnes débit et crédit, signé comme le
	 * « Montant » du grand livre.
	 */
	private function getBalanceCell(float $debit, float $credit): string {

		return '<td class="text-end t-highlight hide-sm-up">'.\util\TextUi::money($this->getBalance($debit, $credit)).'</td>';

	}

	/**
	 * Au bureau, le solde s'écrit en deux colonnes, débiteur puis créditeur. Un seul sens porte le montant, la colonne de l'autre
	 * sens reste vide. Un solde nul n'a pas de sens : il s'écrit 0 une seule fois, au débit. Le sens se juge sur le solde arrondi
	 * au centime (getBalance()), non sur la comparaison brute de deux cumuls qui laisserait un résidu de calcul choisir sa colonne.
	 */
	private function getBalanceColumns(float $debit, float $credit): string {

		$balance = $this->getBalance($debit, $credit);

		$h = '<td class="text-end t-highlight hide-xs-down">'.($balance >= 0.0 ? \util\TextUi::money($balance) : '').'</td>';
		$h .= '<td class="text-end t-highlight hide-xs-down">'.($balance < 0.0 ? \util\TextUi::money(-$balance) : '').'</td>';

		return $h;

	}

	public function list(\financialYear\FinancialYear $eFinancialYear, \financialYear\FinancialYear $eFinancialYearPrevious, array $balance, array $balancePrevious, \Search $search, array $searches, bool $hasProof = FALSE, bool $showProof = FALSE, float $nonJustified = 0.0): string {

		$h = '';

		$period = '';
		if($searches['current']->get('startDate') !== '' and $searches['current']->get('endDate') !== '' ) {
			$period = '<br /><small>'.s("(du {startDate} au {endDate})", ['startDate' => \util\DateUi::numeric($searches['current']->get('startDate')), 'endDate' => \util\DateUi::numeric($searches['current']->get('endDate'))]).'</small>';
		}

		$h .= '<div class="stick-sm">';

			$h .= '<table class="tr-even tr-hover">';

				$h .= '<thead class="thead-sticky">';
				$h .= '<tr>';
					$h .= '<th rowspan="2" colspan="2" class="td-vertical-align-middle td-min-content hide-xs-down">'.s("Numéro de compte").'</th>';
					$h .= '<th rowspan="2" colspan="2" class="td-vertical-align-middle td-min-content hide-sm-up">'.s("Compte").'</th>';
					$h .= '<th rowspan="2" class="td-vertical-align-middle">'.s("Libellé").'</th>';
					$h .= '<th colspan="2" class="text-center hide-xs-down">'.s("Totaux").'</th>';
					$h .= '<th colspan="2" class="text-center hide-xs-down">'.s("Soldes exercice {value}", $eFinancialYear->getLabel()).$period.'</th>';
					$h .= '<th rowspan="2" class="text-end td-vertical-align-middle hide-sm-up">'.s("Solde {value}", $eFinancialYear->getLabel()).$period.'</th>';
					if($showProof) {
						$h .= '<th colspan="2" class="text-center hide-xs-down">'.s("Justificatifs").'</th>';
					}
					if($eFinancialYearPrevious->notEmpty()) {
						$h .= '<th colspan="2" class="text-center hide-xs-down">';
						$h .= s("Soldes exercice {value}", $eFinancialYearPrevious->getLabel());
						if(array_key_exists('previous', $searches) and $searches['previous']->get('startDate') !== '' and $searches['previous']->get('endDate') !== '' ) {
							$h .= '<br /><small>'.s("(du {startDate} au {endDate})", ['startDate' => \util\DateUi::numeric($searches['previous']->get('startDate')), 'endDate' => \util\DateUi::numeric($searches['previous']->get('endDate'))]).'</small>';
						}
						$h .= '</th>';
					}
				$h .= '</tr>';
				$h .= '<tr>';
					$h .= '<th class="text-end hide-xs-down">'.s("Débit").'</th>';
					$h .= '<th class="text-end hide-xs-down">'.s("Crédit").'</th>';
					$h .= '<th class="text-end hide-xs-down">'.s("Débit").'</th>';
					$h .= '<th class="text-end hide-xs-down">'.s("Crédit").'</th>';
					if($showProof) {
						$h .= '<th class="text-end hide-xs-down">'.s("Non justifié").'</th>';
						$h .= '<th class="text-end td-min-content hide-xs-down">'.s("Part").'</th>';
					}
					if($eFinancialYearPrevious->notEmpty()) {
						$h .= '<th class="text-end hide-xs-down">'.s("Débit").'</th>';
						$h .= '<th class="text-end hide-xs-down">'.s("Crédit").'</th>';
					}
				$h .= '</tr>';
				$h .= '</thead>';

				$h .= '<tbody>';

					$h .= $this->getTBody($eFinancialYear, $eFinancialYearPrevious, $balance, $balancePrevious, $search, 'web', $hasProof, $showProof, $nonJustified);

				$h .= '</tbody>';

			$h .= '</table>';

		$h .= '</div>';

		return $h;

	}

	private function getAboveThreshold(): string {

		return '<span class="badge badge-warning">'.s("Au-delà du seuil").'</span>';

	}

	private function displaySummary(array $classes, bool $hasPrevious, bool $showProof): string {

		$h = '<tr class="tr-bold">';

		$h .= '<td class="text-end">'.encode($classes['class']).'</td>';
		$h .= '<td class="text-start" colspan="2">';
		$h .= match($classes['class']) {
			1 => s("Comptes de capitaux"),
			2 => s("Comptes d'immobilisation"),
			3 => s("Comptes de stocks et encours"),
			4 => s("Comptes de tiers"),
			5 => s("Comptes financiers"),
			6 => s("Comptes de charges"),
			7 => s("Comptes de produits"),
		};
		$h .= '</td>';
		$h .= '<td class="text-end t-highlight hide-xs-down">'.\util\TextUi::money($classes['totalDebit']).'</td>';
		$h .= '<td class="text-end t-highlight hide-xs-down">'.\util\TextUi::money($classes['totalCredit']).'</td>';
		$h .= $this->getBalanceColumns($classes['balanceDebit'], $classes['balanceCredit']);
		$h .= $this->getBalanceCell($classes['balanceDebit'], $classes['balanceCredit']);
		if($showProof) {
			$h .= '<td class="t-highlight hide-xs-down"></td>';
			$h .= '<td class="hide-xs-down"></td>';
		}
		if($hasPrevious) {
			$h .= $this->getBalanceColumns($classes['balanceDebitPrevious'], $classes['balanceCreditPrevious']);
		}
		$h .= '</tr>';

		return $h;

	}



}
