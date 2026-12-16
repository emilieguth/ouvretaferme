<?php
namespace overview;

Class CommonUi {

	/**
	 * Le choix de l'exercice auquel se comparer, posé dans la zone d'action de l'en-tête, là où
	 * les autres pages mettent leur loupe. C'est le seul réglage de ces écrans : le cacher
	 * derrière un formulaire dépliant coûtait un clic pour rien.
	 *
	 * $url reçoit l'exercice à comparer (vide pour retirer la comparaison) et rend l'URL cible.
	 */
	public function getComparison(\Collection $cFinancialYear, \financialYear\FinancialYear $eFinancialYear, \financialYear\FinancialYear $eFinancialYearComparison, \Closure $url): string {

		$cFinancialYearOther = $cFinancialYear->find(fn($e) => $e->is($eFinancialYear) === FALSE);

		if($cFinancialYearOther->empty()) {
			return '';
		}

		$hasComparison = $eFinancialYearComparison->notEmpty();

		$h = '<a data-dropdown="bottom-end" class="btn btn-outline-secondary dropdown-toggle">';
			$h .= $hasComparison ? s("Comparé à {value}", $eFinancialYearComparison->getLabel()) : s("Comparer à un exercice");
		$h .= '</a>';

		$h .= '<div class="dropdown-list">';

			$h .= '<div class="dropdown-title">'.s("Comparer avec un autre exercice").'</div>';

			foreach($cFinancialYearOther as $eFinancialYearItem) {
				$h .= '<a href="'.$url($eFinancialYearItem).'" class="dropdown-item '.($eFinancialYearItem->is($eFinancialYearComparison) ? 'selected' : '').'">'.s("Exercice {value}", $eFinancialYearItem->getLabel()).'</a>';
			}

		$h .= '</div>';

		if($hasComparison === FALSE) {
			// ne pas créer un groupe quand il n'y a que 1 élément
			return $h;
		}

		$h .= '<a href="'.$url(new \financialYear\FinancialYear()).'" class="btn btn-only-icon btn-outline-secondary">'.\Asset::icon('x-lg').'</a>';

		return '<div class="btn-group">'.$h.'</div>';

	}

	public function getDropdownClass(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $class, ?string $subtitle = NULL, ?string $label = NULL, ?string $withoutProofLabel = NULL): string {

		$label ??= $class;

		$h = '<a class="dropdown-toggle btn btn-outline-number" data-dropdown="bottom" style="border: none;">';
			$h .= $label;
		$h .= '</a>';
		$h .= '<div class="dropdown-list">';
			$h .= '<div class="dropdown-title">';
				$h .= s("Exercice {financialYear} - Compte {class}", ['class' => encode($label), 'financialYear' => \financialYear\FinancialYearUi::getYear($eFinancialYear)]);
				if($subtitle) {
					$h .= '<br /><span class="color-muted font-xs">'.encode($subtitle).'</span>';
				}
			$h .= '</div>';
			$h .= '<a href="'.\structure\StructureUi::urlJournal($eStructure, $eFinancialYear).'/livre-journal?accountLabel='.encode($class).'" class="dropdown-item">'.s("Voir les écritures au journal").'</a>';
			// Le livre des recettes n'a ni grand-livre ni balance, leurs pages le refusent (journal/page/book.p.php)
			if($eFinancialYear->isCashReceipts() === FALSE) {
				$h .= '<a href="'.\structure\StructureUi::urlJournal($eStructure, $eFinancialYear).'/grand-livre?accountLabel='.encode($class).'" class="dropdown-item">'.s("Voir les enregistrements au grand-livre").'</a>';
				$h .= '<a href="'.\structure\StructureUi::urlJournal($eStructure, $eFinancialYear).'/balance?accountLabel='.encode($class).'" class="dropdown-item">'.s("Voir la balance").'</a>';
			}
			// Le menu sert une quinzaine d'écrans : seul celui dont la page prépare les emprunts (`LoanLib::getByAccounts()`) y mène
			$cLoan = $eStructure['loans'][$class] ?? new \Collection();
			if($cLoan->notEmpty()) {
				$h .= '<div class="dropdown-divider"></div>';
				foreach($cLoan as $eLoan) {
					$h .= '<a href="'.\loan\LoanUi::url($eLoan, $eStructure).'" class="dropdown-item">'.\Asset::icon('bank').' '.s("Voir l'emprunt {value}", encode($eLoan['name'])).'</a>';
				}
			}
			// Le libellé de la ligne et non le compte raccourci : « 600 » raccourci en « 6 » lirait toutes les
			// charges, et le livre journal doit montrer exactement ce que compte la colonne
			if($withoutProofLabel !== NULL) {
				$h .= '<div class="dropdown-divider"></div>';
				$h .= '<a href="'.\structure\StructureUi::urlJournal($eStructure, $eFinancialYear).'/livre-journal?accountLabel='.encode($withoutProofLabel).'&withoutProof=1" class="dropdown-item">'.s("Voir les écritures sans justificatif").'</a>';
			}
		$h .= '</div>';

		return $h;

	}
}
