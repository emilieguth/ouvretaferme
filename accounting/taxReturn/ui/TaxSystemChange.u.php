<?php
namespace taxReturn;

/**
 * Les créances du dernier exercice au réel à retirer des recettes de la première année au micro-BA
 * (TaxSystemChangeLib::getFirstMicroReceivables()), selon la planche validée le 2026-11-13 (direction C, état 2) :
 * une carte à faire en tête de la
 * synthèse de l'exercice, un bloc à faire au-dessus de la section agricole du livre-journal des recettes, et le détail
 * des créances en panneau. Un montant nul se tait, même incertain : il n'y a rien à retirer à vérifier. Aucune case de
 * la 2042-C-PRO ne porte la diminution, l'écran n'en nomme pas.
 */
class TaxSystemChangeUi {

	public static function urlFirstMicroReceivables(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): string {
		return \structure\StructureUi::urlOverview($eStructure, 'exercice:creances', $eFinancialYear);
	}

	public function getFirstMicroReminder(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, ?array $receivables): string {

		if($receivables === NULL or $receivables['amount'] === 0) {
			return '';
		}

		$h = '<p>'.$this->getWhy($eFinancialYear, $receivables, \util\TextUi::money($receivables['amount'], precision: 0)).'</p>';

		if($receivables['isUnknown']) {
			$h .= '<p>'.s("Vérifiez ce montant.").'</p>';
		}

		$group = $this->getGroup($eFinancialYear);

		if($group !== NULL) {
			$h .= '<p>'.$group.'</p>';
		}

		$h .= '<div class="util-buttons mt-1">';
			$h .= '<a href="'.self::urlFirstMicroReceivables($eStructure, $eFinancialYear).'" class="btn btn-primary">'.s("Voir les créances").'</a>';
		$h .= '</div>';

		return \main\DesignUi::getAccentCard('todo', NULL, s("Retirez de vos recettes {first} les créances de {last}", ['first' => $eFinancialYear->getLabel(), 'last' => $receivables['yearLast']]), $h);

	}

	public function getFirstMicroBookBlock(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $receivables): string {

		if($receivables['amount'] === 0) {
			return '';
		}

		$h = '<div class="util-block-todo">';
			$h .= s("Retirez de ce total {amount}, les créances de {last} déjà imposées au réel.", ['amount' => \util\TextUi::money($receivables['amount'], precision: 0), 'last' => $receivables['yearLast']]);
			if($receivables['isUnknown']) {
				$h .= ' '.s("Vérifiez ce montant.");
			}
			$h .= ' <a href="'.self::urlFirstMicroReceivables($eStructure, $eFinancialYear).'">'.s("Voir les créances").'</a>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le détail, sur le modèle de celui des créances du bilan d'entrée (LineUi::getEntryReceivablesDetail()) : une rangée
	 * par créance, au centime, la part déjà sortie des recettes à côté, et le total à l'euro.
	 *
	 * @param array $descriptions Le libellé de chaque compte, qui nomme une créance sans tiers
	 */
	public function getFirstMicroDetail(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $receivables, array $descriptions): \Panel {

		$h = '';

		if($receivables['amount'] > 0) {
			$h .= '<p>'.$this->getWhy($eFinancialYear, $receivables).'</p>';
		}

		if($receivables['isUnknown']) {

			if($receivables['receivables'] === []) {
				$h .= '<div class="util-block-todo">'.s("Ce montant peut être incorrect.").'</div>';
			} else {
				$h .= '<div class="util-block-todo">'.s("Ce montant peut être incorrect. Vérifiez chaque créance dans le tableau ci-dessous.").'</div>';
			}

		}

		$group = $this->getGroup($eFinancialYear);

		if($group !== NULL) {
			$h .= '<p>'.$group.'</p>';
		}

		if($receivables['receivables'] === []) {

			$h .= '<div class="util-empty">'.s("Aucune créance au bilan {last}.", ['last' => $receivables['yearLast']]).'</div>';

		} else {

			$h .= '<table class="tr-even">';

				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th>'.s("Créance").'</th>';
						$h .= '<th class="text-end hide-sm-down">'.s("Hors taxes (€)").'</th>';
						$h .= '<th class="text-end hide-sm-down">'.s("Déjà hors des recettes (€)").'</th>';
						$h .= '<th class="text-end">'.s("À retirer (€)").'</th>';
					$h .= '</tr>';
				$h .= '</thead>';

				$h .= '<tbody>';

					foreach($receivables['receivables'] as $receivable) {

						$annotations = array_filter([
							($receivable['document'] === NULL or $receivable['document'] === '') ? NULL : encode($receivable['document']),
							$receivable['settledAt'] === NULL ? NULL : s("encaissée le {date}", ['date' => \util\DateUi::numeric($receivable['settledAt'], \util\DateUi::DATE)]),
							$receivable['isUnknown'] ? match($receivable['kind']) {
								TaxSystemChangeLib::RECEIVABLE_GRANT => s("nature à vérifier"),
								TaxSystemChangeLib::RECEIVABLE_CLIENT, TaxSystemChangeLib::RECEIVABLE_DOUBTFUL, TaxSystemChangeLib::RECEIVABLE_OTHER => s("comptée TTC"),
							} : NULL,
						]);

						$h .= '<tr>';
							$h .= '<td>';
								$h .= new LineUi()->getReceivableName($eStructure, $eFinancialYear, $receivable, $descriptions);
								if($annotations !== []) {
									$h .= '<div class="util-annotation">'.implode(', ', $annotations).'</div>';
								}
							$h .= '</td>';
							$h .= '<td class="text-end hide-sm-down">'.\util\TextUi::number($receivable['ht'], 2).'</td>';
							$h .= '<td class="text-end hide-sm-down">'.\util\TextUi::number($receivable['out'], 2).'</td>';
							$h .= '<td class="text-end">'.\util\TextUi::number($receivable['left'], 2).'</td>';
						$h .= '</tr>';

					}

					foreach($receivables['depreciations'] as $depreciation) {

						$h .= '<tr>';
							$h .= '<td>';
								$h .= s("Dépréciation").' '.new LineUi()->getReceivableName($eStructure, $eFinancialYear, $depreciation, $descriptions);
								if($depreciation['document'] !== NULL) {
									$h .= '<div class="util-annotation">'.encode($depreciation['document']).'</div>';
								}
							$h .= '</td>';
							$h .= '<td class="text-end hide-sm-down">'.\util\TextUi::none().'</td>';
							$h .= '<td class="text-end hide-sm-down">'.\util\TextUi::none().'</td>';
							$h .= '<td class="text-end">'.\util\TextUi::number(-$depreciation['applied'], 2).'</td>';
						$h .= '</tr>';

					}

					$h .= '<tr class="tr-bold">';
						$h .= '<td>'.$this->getTitle($receivables).'</td>';
						$h .= '<td class="text-end hide-sm-down">'.\util\TextUi::number($receivables['ht'], 2).'</td>';
						$h .= '<td class="text-end hide-sm-down">'.\util\TextUi::number($receivables['out'], 2).'</td>';
						$h .= '<td class="text-end">'.\util\TextUi::number($receivables['amount'], 0).'</td>';
					$h .= '</tr>';

				$h .= '</tbody>';

			$h .= '</table>';

		}

		return new \Panel(
			id: 'panel-tax-system-change-first-micro',
			title: $this->getTitle($receivables),
			body: $h
		);

	}

	private function getTitle(array $receivables): string {
		return s("Créances de {last} à retirer", ['last' => $receivables['yearLast']]);
	}

	private function getWhy(\financialYear\FinancialYear $eFinancialYear, array $receivables, ?string $amount = NULL): string {

		$h = s("L'exercice {last} était au réel, et les sommes encore dues à sa clôture y ont été imposées.", ['last' => $receivables['yearLast']]).' ';

		if($amount === NULL) {
			$h .= s("Les recettes {first} que vous déclarez s'en trouvent diminuées.", ['first' => $eFinancialYear->getLabel()]);
		} else {
			$h .= s("Les recettes {first} que vous déclarez s'en trouvent diminuées de {amount}.", ['first' => $eFinancialYear->getLabel(), 'amount' => $amount]);
		}

		return $h;

	}

	/**
	 * Une EARL au micro-BA n'a qu'un associé, personne physique (CGI, art. 69 D) ; les associés d'un GAEC portent chacun
	 * leur quote-part des recettes de la société (BOI-BA-REG-10-30 § 310, lecture déduite pour cette diminution).
	 */
	private function getGroup(\financialYear\FinancialYear $eFinancialYear): ?string {

		if($eFinancialYear->isGaec()) {
			return s("Ce montant vaut pour tout le GAEC. Chaque associé en retire sa part de ses recettes.");
		}

		if($eFinancialYear->isEarl()) {
			return s("Ce montant vaut pour toute l'EARL. L'associé le retire de ses recettes.");
		}

		return NULL;

	}

}
?>
