<?php
namespace overview;

Class SigUi {

	private bool $hasNotSignificant = FALSE;

	public function __construct() {
		\Asset::css('overview', 'sig.css');
	}

	public function getEmpty(): string {

		return \main\DesignUi::getBlockEmpty(
			s("Il n'y a aucune écriture comptable sur cet exercice"),
			s("Les soldes intermédiaires de gestion s'afficheront dès que vous aurez enregistré vos premières écritures comptables.")
		);

	}

	public function getTHead(\financialYear\FinancialYear $eFinancialYear, \financialYear\FinancialYear $eFinancialYearComparison, string $for): string {

		$hasComparison = $eFinancialYearComparison->notEmpty();

		// Le document ne garde qu'une colonne par exercice et une variation. La
		// répartition en pourcentage reste à l'écran : elle est vide sur toutes les
		// lignes qui précèdent la production de l'exercice, qui lui sert de base, et
		// sur le papier une colonne à moitié vide se paie en largeur des autres.
		if($for === 'pdf') {

			$h = '<tr class="pdf-tr-title">';
				$h .= '<th>'.s("Solde").'</th>';
				$h .= '<th class="text-end">'.s("Exercice {value}", $eFinancialYear->getLabel()).'</th>';
				if($hasComparison) {
					$h .= '<th class="text-end">'.s("Exercice {value}", $eFinancialYearComparison->getLabel()).'</th>';
					$h .= '<th class="text-end">'.s("Variation").'</th>';
				}
			$h .= '</tr>';

			return $h;

		}

		// Au téléphone, un exercice n'a plus que son montant : son titre couvre une colonne au lieu de deux,
		// et la répartition comme la comparaison restent au-delà.
		$h = '<tr class="tr-title">';
			$h .= '<th rowspan="2"></th>';
			$h .= '<th colspan="2" class="text-center hide-xs-down">'.s("Exercice {value}", $eFinancialYear->getLabel()).'</th>';
			$h .= '<th class="text-center hide-sm-up">'.s("Exercice {value}", $eFinancialYear->getLabel()).'</th>';
			if($hasComparison) {
				$h .= '<th colspan="2" class="text-center hide-xs-down">'.s("Exercice {value}", $eFinancialYearComparison->getLabel()).'</th>';
				$h .= '<th class="text-center hide-sm-up">'.s("Exercice {value}", $eFinancialYearComparison->getLabel()).'</th>';
				$h .= '<th colspan="2" class="text-center hide-xs-down">'.s("Comparaison").'</th>';
			}
		$h .= '</tr>';
		$h .= '<tr class="tr-title">';
			$h .= '<th class="text-end no-border-left">'.s("Montant (€)").'</th>';
			$h .= '<th class="text-center hide-xs-down">'.s("Répartition (%)").'</th>';
			if($hasComparison) {
				$h .= '<th class="text-end">'.s("Montant (€)").'</th>';
				$h .= '<th class="text-center hide-xs-down">'.s("Répartition (%)").'</th>';
				$h .= '<th class="text-end hide-xs-down">'.s("Variation (€)").'</th>';
				$h .= '<th class="text-center hide-xs-down">'.s("Variation (%)").'</th>';
			}
		$h .= '</tr>';

		return $h;

	}

	public function getTBody(\financialYear\FinancialYear $eFinancialYear, \financialYear\FinancialYear $eFinancialYearComparison, array $values, string $for): string {

		$hasComparison = $eFinancialYearComparison->notEmpty();
		$valuesCurrent = $values[$eFinancialYear['id']] ?? [];

		if($hasComparison) {

			$isComparisonBefore = $eFinancialYearComparison['startDate'] < $eFinancialYear['startDate'];
			$valuesComparison = $values[$eFinancialYearComparison['id']] ?? [];

		}

		$isPdf = ($for === 'pdf');
		$highlight = $isPdf ? '' : 't-highlight';

		$h = '';

		foreach(SigLib::ACCOUNTS_ORDER as $account) {

			$isCategory = in_array($account, SigLib::ACCOUNTS_TITLES);
			$isPercentedCategory = ($isCategory and array_search($account, SigLib::ACCOUNTS_ORDER) >= array_search(SigLib::PRODUCTION_EXERCICE_NET_ACHAT_ANIMAUX, SigLib::ACCOUNTS_ORDER));

			$classes = $isCategory ? ['sig-title'] : ['sig-content'];

			// Sur le web, les lignes nulles partout sont masquables d'un clic
			if($isPdf === FALSE and $this->isEmptyRow($account, $valuesCurrent, $hasComparison ? $valuesComparison : NULL)) {
				$classes[] = 'sig-empty';
			}

			$h .= '<tr class="'.join(' ', $classes).'">';

				$amountCurrent = (float)($valuesCurrent[$account] ?? 0);
				$amountComparison = $hasComparison ? (float)($valuesComparison[$account] ?? 0) : 0.0;

				$h .= '<td class="sig-category-name">'.$this->name($account, '=').'</td>';
				$h .= $this->getAmountCell($amountCurrent, $highlight, $isPdf);

				if($isPdf === FALSE) {
					$h .= '<td class="text-center '.$highlight.' hide-xs-down">'.$this->getPercent($valuesCurrent, $account, $isPercentedCategory).'</td>';
				}

				if($hasComparison) {

					[$value, $percent] = $this->getComparison($amountCurrent, $amountComparison, $isComparisonBefore);

					$h .= $this->getAmountCell($amountComparison, $highlight, $isPdf);

					if($isPdf) {
						$h .= '<td class="text-end">'.$this->getVariation($percent).'</td>';
					} else {
						$h .= '<td class="text-center '.$highlight.' hide-xs-down">'.$this->getPercent($valuesComparison, $account, $isPercentedCategory).'</td>';
						$h .= $this->getVariationCell($value, $account, $highlight, $isPdf);
						$h .= '<td class="text-center '.$highlight.' hide-xs-down">'.$this->formatPercent($percent).'</td>';
					}

				}

			$h .= '</tr>';

			// Report du solde en tête du bloc suivant : convention du tableau papier, mais à l'écran
			// la ligne se lit comme un doublon de celle qui précède
			if($isPdf and in_array($account, [SigLib::VALEUR_AJOUTEE, SigLib::EBE, SigLib::RESULTAT_EXPLOITATION, SigLib::RCAI])) {

				$h .= '<tr class="sig-content">';
					$h .= '<td class="sig-category-name">'.$this->name($account, '+').'</td>';
					$h .= '<td class="text-end">'.\util\TextUi::money($amountCurrent, precision: 0).'</td>';
					if($hasComparison) {
						[, $percent] = $this->getComparison($amountCurrent, $amountComparison, $isComparisonBefore);
						$h .= '<td class="text-end">'.\util\TextUi::money($amountComparison, precision: 0).'</td>';
						$h .= '<td class="text-end">'.$this->getVariation($percent).'</td>';
					}
				$h .= '</tr>';

			}

		}

		return $h;
	}

	// Attention : les sommes viennent de SQL sous forme de chaînes, et empty("0.00") vaut FALSE.
	// Tout test de nullité doit passer par un cast explicite.
	private function isZero(array $values, string $account): bool {

		return (round((float)($values[$account] ?? 0), 2) == 0);

	}

	private function isEmptyRow(string $account, array $valuesCurrent, ?array $valuesComparison): bool {

		if($this->isZero($valuesCurrent, $account) === FALSE) {
			return FALSE;
		}

		return ($valuesComparison === NULL or $this->isZero($valuesComparison, $account));

	}

	private function getAmountCell(float $amount, string $highlight, bool $isPdf): string {

		$class = ($isPdf === FALSE and $amount < 0) ? ' sig-negative' : '';

		return '<td class="text-end '.$highlight.$class.'">'.\util\TextUi::money($amount, precision: 0).'</td>';

	}

	/**
	 * Une hausse de charges est défavorable, une hausse de produits favorable : la couleur suit
	 * le sens métier et non le signe arithmétique.
	 */
	private function getVariationCell(float $value, string $account, string $highlight, bool $isPdf): string {

		$class = $isPdf ? '' : ' hide-xs-down';

		if($isPdf === FALSE and $value != 0) {

			$isFavourable = in_array($account, SigLib::ACCOUNTS_NEGATIVE, TRUE) ? ($value < 0) : ($value > 0);
			$class .= $isFavourable ? ' sig-favourable' : ' sig-unfavourable';

		}

		return '<td class="text-end '.$highlight.$class.'">'.\util\TextUi::money($value, precision: 0).'</td>';

	}

	/**
	 * Une seule colonne de variation, en pourcentage et rien d'autre.
	 *
	 * `getComparison()` rend un pourcentage vide dès que la base est nulle ou de signe
	 * contraire, et « n.s. » quand il dépasse 999 % : la cellule reste alors vide. Le
	 * document écrivait dans ces cas-là l'écart en euros, ce qui mettait « 6 % » et
	 * « -7 599 € » à deux lignes d'écart dans la même colonne, sans que rien ne dise
	 * laquelle des deux unités on lisait.
	 */
	private function getVariation(string|int|float $percent): string {

		if($percent === 'n.s.') {
			return '';
		}

		return $this->formatPercent($percent);

	}

	private function formatPercent(string|int|float $percent): string {

		if(mb_strlen((string)$percent) === 0) {
			return '';
		}

		if($percent === 'n.s.') {

			// La légende sous le tableau n'apparaît que si au moins une cellule l'a utilisé
			$this->hasNotSignificant = TRUE;

			return '<span class="color-muted">'.s("n.s.").'</span>';

		}

		return \util\TextUi::pc($percent);

	}

	private function getPercent(array $values, string $account, bool $isPercentedCategory): string {

		// Le dénominateur doit être celui de l'exercice affiché, pas celui de l'autre colonne
		if(
			$isPercentedCategory === FALSE or
			$this->isZero($values, SigLib::PRODUCTION_EXERCICE_NET_ACHAT_ANIMAUX) or
			$this->isZero($values, $account)
		) {
			return '';
		}

		$base = (float)$values[SigLib::PRODUCTION_EXERCICE_NET_ACHAT_ANIMAUX];

		return \util\TextUi::pc(((float)$values[$account] / $base) * 100);

	}

	public function display(\structure\Structure $eStructure, array $values, \financialYear\FinancialYear $eFinancialYear, \financialYear\FinancialYear $eFinancialYearComparison): string {

		$hasComparison = $eFinancialYearComparison->notEmpty();

		if($hasComparison) {

			if($eFinancialYear['endDate'] > $eFinancialYearComparison['endDate']) {
				if($eFinancialYear['endDate'] > \Clock::date()) {
					$date = \Clock::date();
				} else {
					$date = $eFinancialYear['endDate'];
				}
			} else {
				if($eFinancialYearComparison['endDate'] > \Clock::date()) {
					$date = \Clock::date();
				} else {
					$date = $eFinancialYearComparison['endDate'];
				}
			}

		} else {
			if($eFinancialYear['endDate'] > \Clock::date()) {
				$date = \Clock::date();
			} else {
				$date = $eFinancialYear['endDate'];
			}
		}

		$h = '<div class="sig-panel">';

			$h .= '<div class="sig-panel-head">';

				$h .= '<a class="btn btn-sm btn-outline-primary sig-toggle-empty" '.attr('onclick', 'this.closest(".sig-panel").classList.toggle("sig-hide-empty")').'>';
					$h .= \Asset::icon('eye-slash').' '.s("Masquer les lignes à zéro");
				$h .= '</a>';

			$h .= '</div>';

			// Le tableau défile avec la page, et non dans un cadre, où rien ne dit qu'il continue plus bas.
			// Avec un exercice comparé, ses colonnes ne tiennent plus sous 768 px : il y défile en largeur.
			$h .= '<div class="'.($hasComparison ? 'util-overflow-md ' : '').'stick-xs">';

				$h .= '<table class="overview tr-hover'.($hasComparison ? ' sig_has_previous' : '').'">';

					$h .= '<thead class="thead-sticky">';

						$h .= $this->getTHead($eFinancialYear, $eFinancialYearComparison, 'web');

					$h .= '</thead>';

					$h .= '<tbody>';

						$h .= $this->getTBody($eFinancialYear, $eFinancialYearComparison, $values, 'web');

					$h .= '</tbody>';

				$h .= '</table>';

			$h .= '</div>';

			$h .= $this->getLegend();

		$h .= '</div>';

		return $h;

	}

	/**
	 * À appeler après getTBody(), qui pose le drapeau, et sur la même instance :
	 * PdfUi::getSig() en instanciait une par appel, la légende n'y sortait donc jamais.
	 *
	 * En PDF la légende doit rester dans le tableau : celui-ci porte un page-break-after: always,
	 * un paragraphe posé après lui partirait seul sur la page suivante.
	 */
	public function getLegend(string $for = 'web', int $colspan = 1): string {

		if($this->hasNotSignificant === FALSE) {
			return '';
		}

		$legend = s("n.s. : variation non significative");

		if($for === 'pdf') {
			return '<tfoot><tr class="sig-legend-row"><td colspan="'.$colspan.'">'.$legend.'</td></tr></tfoot>';
		}

		return '<p class="sig-legend">'.$legend.'</p>';

	}

	public function getChart(array $balances, array $balancesComparison, \financialYear\FinancialYear $eFinancialYear, \financialYear\FinancialYear $eFinancialYearComparison): string {

		if(empty($balances)) {
			return '';
		}

		\Asset::lib('main', 'chart-4.5.1.umd.min.js');
		\Asset::js('main', 'chart.js');
		\Asset::js('overview', 'analyze.js');

		$labels = array_map(fn($account) => $this->shortName($account), array_keys($balances));

		$hasComparison = ($eFinancialYearComparison->notEmpty() and $balancesComparison);

		$arguments = [
			json_encode($labels),
			json_encode(s("Exercice {value}", $eFinancialYear->getLabel())),
			json_encode(array_values($balances)),
			json_encode($hasComparison ? s("Exercice {value}", $eFinancialYearComparison->getLabel()) : NULL),
			json_encode($hasComparison ? array_values($balancesComparison) : NULL),
		];

		$h = '<div class="util-card sig-chart">';

			$h .= '<div class="util-card-title">'.s("Les grands soldes de l'exercice").'</div>';

			$h .= '<div class="sig-chart-canvas">';
				$h .= '<canvas '.attr('onrender', 'AccountingAnalyze.createBalances(this, '.join(', ', $arguments).')').'></canvas>';
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	public function shortName(string $account): string {

		return match($account) {
			SigLib::CHIFFRE_AFFAIRES => s("Chiffre d'affaires"),
			SigLib::PRODUCTION_EXERCICE => s("Production"),
			SigLib::MARGE_BRUTE_PRODUCTION => s("Marge brute"),
			SigLib::VALEUR_AJOUTEE => s("Valeur ajoutée"),
			SigLib::EBE => s("EBE"),
			SigLib::RESULTAT_EXPLOITATION => s("Résultat d'exploitation"),
			SigLib::RESULTAT_NET => s("Résultat net"),
			default => $this->name($account, '='),
		};

	}

	private function getComparison(float $valueCurrent, float $valueComparison, bool $isComparisonBefore) {

		if($isComparisonBefore) {
			$value = $valueCurrent - $valueComparison;
			// Le test de signe porte sur les deux soldes, jamais sur leur écart : écrit
			// sur l'écart, il vidait le pourcentage de toute baisse d'un solde positif —
			// un chiffre d'affaires de 20 428 € tombé à 16 645 € sortait sans son -19 %.
			if($valueComparison === 0.0 or ($valueCurrent > 0 and $valueComparison < 0) or ($valueCurrent < 0 and $valueComparison > 0)) {
				$percent = '';
			} else {
				$percent = round(($valueCurrent - $valueComparison) / abs($valueComparison), 2) * 100;
			}
		} else {
			$value = $valueComparison - $valueCurrent;
			if($valueCurrent === 0.0 or ($valueCurrent > 0 and $valueComparison < 0) or ($valueCurrent < 0 and $valueComparison > 0)) {
				$percent = '';
			} else {
				$percent = round(($valueComparison - $valueCurrent) / abs($valueCurrent), 2) * 100;
			}
		}

		// Une variation partant d'une base quasi nulle donne des pourcentages à quatre chiffres
		// qui n'apprennent rien : notation comptable usuelle « n.s. » (non significatif)
		if(mb_strlen((string)$percent) > 0 and abs((float)$percent) > 999) {
			$percent = 'n.s.';
		}

		return [$value, $percent];
	}
	
	public function name(string $account, string $categorySymbol): string {
		
		return match($account) {
			SigLib::CHIFFRE_AFFAIRES => s("Chiffre d'affaires"),
			SigLib::VENTE_MARCHANDISES => s("+ Vente de marchandises"),
			SigLib::COUT_ACHAT_MARCHANDISES => s("- Coût d'achat des marchandises"),
			SigLib::MARGE_COMMERCIALE => s("{value} Marge commerciale (MC)", $categorySymbol),
			SigLib::PRODUCTION_VENDUE => s("+ Production vendue"),
			SigLib::PRODUCTION_STOCKEE => s("+ Production stockée ou destockage"),
			SigLib::PRODUCTION_IMMOBILISEE => s("+ Production immobilisée ou autoconsommée"),
			SigLib::PRODUCTION_EXERCICE => s("{value} Production de l'exercice", $categorySymbol),
			SigLib::ACHAT_ANIMAUX => s("- Achats d'animaux"),
			SigLib::PRODUCTION_EXERCICE_NET_ACHAT_ANIMAUX => s("{value} Production de l'exercice nette d'achats d'animaux", $categorySymbol),
			SigLib::MP_APPROVISIONNEMENTS_CONSOMMES => s("- Matières premières et approvisionnements consommés"),
			SigLib::SOUS_TRAITANCE_DIRECTE => s("- Sous-traitance directe"),
			SigLib::MARGE_BRUTE_PRODUCTION => s("{value} Marge brute de production (MB)", $categorySymbol),
			SigLib::MARGE_TOTALE => s("{value} Marge totale (MC + MB)", $categorySymbol),
			SigLib::AUTRES_ACHATS => s("- Autres achats"),
			SigLib::CHARGES_EXTERNES => s("- Charges externes"),
			SigLib::VALEUR_AJOUTEE => s("{value} Valeur ajoutée", $categorySymbol),
			SigLib::SUBVENTIONS_EXPLOITATION => s("+ Subventions et indemnités d'exploitation"),
			SigLib::IMPOTS_TAXES_VERSEMENTS => s("- Impôts, taxes et versements assimilés"),
			SigLib::REMUNERATIONS => s("- Traitements et salaires"),
			SigLib::EBE => s("{value} Excédent brut d'exploitation", $categorySymbol),
			SigLib::AUTRES_PRODUITS_EXPLOITATION => s("+ Autres produits d'exploitation"),
			SigLib::REPRISE_AMORTISSEMENTS_PROVISIONS_TRANSFERTS => s("+ Reprise des amortissements, provisions et transferts d'exploitation"),
			SigLib::DOTATIONS_AMORTISSEMENTS_PROVISIONS => s("- Dotation aux amortissements, provisions"),
			SigLib::AUTRES_CHARGES_GESTION_COURANTE => s("- Autres charges de gestion courante"),
			SigLib::RESULTAT_EXPLOITATION => s("{value} Résultat d'exploitation", $categorySymbol),
			SigLib::QP_RESULTAT_POSITIF => s("+ QP de résultat positif sur opérations en commun"),
			SigLib::PRODUITS_FINANCIERS => s("+ Produits financiers"),
			SigLib::QP_RESULTAT_NEGATIF => s("- QP de résultat négatif sur opérations en commun"),
			SigLib::CHARGES_FINANCIERES => s("- Charges financières"),
			SigLib::RCAI => s("{value} Résultat courant avant impôt", $categorySymbol),
			SigLib::PRODUITS_EXCEPTIONNELS => s("+ Produits exceptionnels"),
			SigLib::CHARGES_EXCEPTIONNELLES => s("- Charges exceptionnelles"),
			SigLib::RESULTAT_EXCEPTIONNEL => s("{value} Résultat exceptionnel", $categorySymbol),
			SigLib::PARTICIPATION_SALARIES => s("- Participations des salariés"),
			SigLib::IMPOTS_BENEFICES => s("- Impôts sur les bénéfices"),
			SigLib::RESULTAT_NET => s("{value} Résultat net", $categorySymbol),
		};
		
	}

}

?>
