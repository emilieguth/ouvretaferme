<?php
namespace financialYear;

/**
 * Le point « sale701 » de l'onglet Écritures de la clôture : les ventes de produits finis passées en
 * 701 que la liasse ne range pas, leur répartition entre 7011 et 7014, et l'écriture de reclassement
 * (correctif 701, planche arbitrée le 24/09/2026, scène 6).
 *
 * Le bloc, le bouton et le tableau d'écriture sont ceux de `ClosingSelectionUi`, partagés avec les
 * FNP et FAE : ce qui est affiché est ce que le serveur écrira, et chaque montant saisi redemande
 * l'écriture. L'écriture proposée n'est pas celle des FNP : elle va au journal des opérations
 * diverses, qui ne s'extourne pas, d'où `entryForClosing()` réécrit ici sans la mention de l'extourne.
 *
 * Les montants saisis voyagent sous `amount[<compte>]`, marqués `data-sale-breakdown` pour que
 * `FinancialYearReconciliation.collectSelection()` les ramasse sans ramasser ceux du rapprochement
 * des cotisations ou des emprunts, qui portent le même nom sur leurs propres cartes.
 */
class ClosingSaleBreakdownUi extends ClosingSelectionUi {

	public function getBlockId(): string {
		return 'financial-year-sale-breakdown';
	}

	protected function getPreviewAction(): string {
		return 'saleBreakdownEntry';
	}

	protected function getManualComplete(): array {
		return [];
	}

	protected function getNewCandidatesNotice(int $newCandidates): string {
		return '';
	}

	public function closeCheckDetail(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $check): string {

		$isEditable = $eFinancialYear->acceptCheck();

		$h = $this->getBlockOpening($eStructure, $eFinancialYear, $check);

			$h .= '<p>'.s("La liasse fiscale ne prend en compte que les comptes de 7011 à 7014 pour les ventes. Vos enregistrements en compte 701 n'y seront pas reportés : vous devez contrepasser vos écritures.").'</p>';

			if($check['saleBalances'] !== []) {
				$h .= '<div class="util-overflow">'.$this->getBalanceTable($eFinancialYear, $check).'</div>';
			}

			if($isEditable and $check['saleBalances'] !== []) {

				if($check['saleTargets'] === []) {

					$h .= '<div class="util-block-info mt-1">';
						$h .= '<p>'.s("Votre plan comptable ne porte aucun des comptes de 7011 à 7014. Créez ceux dont vous avez besoin pour y répartir vos ventes.").'</p>';
						$h .= '<a href="'.\structure\StructureUi::urlConnected('/account/', $eStructure).'&classPrefix='.\account\AccountSetting::PRODUCT_FINISHED_ACCOUNT_CLASS.'" class="btn btn-outline-primary btn-sm">'.s("Voir le plan comptable").'</a>';
					$h .= '</div>';

				} else {

					$h .= '<div class="util-overflow mt-1">'.$this->getDistributionTable($eFinancialYear, $check).'</div>';
					$h .= $this->getRemainingNotice($check);

				}

			}

			$h .= $this->entryForClosing($eStructure, $eFinancialYear, $check);

		$h .= '</div>';

		return $h;

	}

	/** Les comptes non ventilés et ce qu'ils portaient avant le reclassement. */
	protected function getBalanceTable(FinancialYear $eFinancialYear, array $check): string {

		$h = '<table class="tr-even">';

			$h .= '<thead><tr>';
				$h .= '<th>'.s("Compte non ventilé").'</th>';
				$h .= '<th class="text-end">'.s("Solde au {date}", ['date' => \util\DateUi::numeric($eFinancialYear['endDate'], \util\DateUi::DATE)]).'</th>';
			$h .= '</tr></thead>';

			$h .= '<tbody>';

				foreach($check['saleBalances'] as $balance) {
					$h .= '<tr>';
						$h .= '<td><span class="financial-year-reconciliation-account">'.encode($balance['accountLabel']).'</span> '.encode($balance['description'] ?? '').'</td>';
						$h .= '<td class="text-end">'.\util\TextUi::money($balance['amount']).'</td>';
					$h .= '</tr>';
				}

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	/** Un champ par compte de destination, et ce qui reste à répartir. */
	protected function getDistributionTable(FinancialYear $eFinancialYear, array $check): string {

		$form = new \util\FormUi();

		$h = '<table class="tr-even">';

			$h .= '<thead><tr>';
				$h .= '<th>'.s("Compte").'</th>';
				$h .= '<th class="text-end">'.s("Montant").'</th>';
			$h .= '</tr></thead>';

			$h .= '<tbody>';

				foreach($check['saleTargets'] as $accountLabel => $target) {

					$h .= '<tr>';
						$h .= '<td><span class="financial-year-reconciliation-account">'.encode($target['eAccount']['class']).'</span> '.encode($target['description']).'</td>';
						$h .= '<td class="text-end">';
							$h .= '<div class="financial-year-amount" data-wrapper="amount['.$accountLabel.']">';
								$h .= $form->inputGroup(
									$form->number('amount['.$accountLabel.']', $check['amounts'][$accountLabel] ?? NULL, [
										'step' => 0.01,
										'class' => 'text-end',
										'data-sale-breakdown' => '1',
										'onchange' => 'FinancialYearReconciliation.previewSelection(this)',
									]).
									$form->unit(s("€"))
								);
							$h .= '</div>';
						$h .= '</td>';
					$h .= '</tr>';

				}

				$h .= $this->getTotalRow($eFinancialYear, $check);

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	public function getTotalCells(FinancialYear $eFinancialYear, array $check): string {

		$h = '<td>'.s("Reste à répartir").'</td>';
		$h .= '<td class="text-end'.($this->isExceeded($check) ? ' color-danger' : '').'">'.\util\TextUi::money($check['remaining']).'</td>';

		return $h;

	}

	/**
	 * Un reste du signe du total est la répartition en cours, pas une erreur. Seul un reste de signe
	 * opposé, une répartition qui dépasse le total à ventiler, s'alerte, et le 701 peut être débiteur.
	 */
	protected function isExceeded(array $check): bool {
		return ($check['remaining'] * $check['total'] < 0.0);
	}

	/**
	 * Où en est l'arbitrage : une répartition commencée qui ne couvre pas tout, ou qui dépasse le total.
	 * Rien tant que rien n'est saisi, la ligne « Reste à répartir » suffisant alors.
	 */
	public function getRemainingNotice(array $check): string {

		$h = '<div id="'.$this->getBlockId().'-remaining">';

			if($check['amounts'] !== [] and $check['remaining'] !== 0.0) {
				$distributed = \util\TextUi::money(round($check['total'] - $check['remaining'], 2));
				$total = \util\TextUi::money($check['total']);

				if($this->isExceeded($check)) {
					$h .= \main\DesignUi::getCallout('warning', s("Vous avez réparti {distributed}, soit {excess} de plus que les {total} à ventiler.", [
						'distributed' => $distributed,
						'excess' => \util\TextUi::money(abs(round($check['remaining'], 2))),
						'total' => $total,
					]), 'mt-1');
				} else {
					$h .= \main\DesignUi::getCallout('todo', s("Vous avez réparti {distributed} sur les {total} à ventiler. L'écriture sera proposée quand la totalité sera répartie.", [
						'distributed' => $distributed,
						'total' => $total,
					]), 'mt-1');
				}
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * L'écriture passée, ou celle que la répartition donne. Réécrite plutôt qu'héritée : celle des FNP
	 * annonce le journal extournable et sa contrepassation à l'ouverture, ce qui serait faux ici, et
	 * ses libellés parlent de cases cochées.
	 */
	public function entryForClosing(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $check, bool $showWritten = TRUE): string {

		$form = new \util\FormUi();
		$description = FinancialYearUi::getReconciliationDescription(ReconciliationLib::CHECK_SALE_BREAKDOWN, $eFinancialYear);

		$h = '<div class="financial-year-reconciliation-entry mt-1" id="'.$this->getBlockId().'-entry">';

		if($check['isWritten'] and $showWritten) {

			$eOperationFirst = $check['cOperationWritten']->first();

			$h .= \main\DesignUi::getTitle('h4', s("Écritures passées"));
			$h .= '<p>'.p("{value} écriture passée le {date} dans le journal {journal}, datée du {endDate}.", "{value} écritures passées le {date} dans le journal {journal}, datées du {endDate}.", $check['cOperationWritten']->count(), [
				'date' => \util\DateUi::numeric($eOperationFirst['createdAt'], \util\DateUi::DATE),
				'journal' => encode($eOperationFirst['journalCode']['code']),
				'endDate' => \util\DateUi::numeric($eOperationFirst['date'], \util\DateUi::DATE),
			]).'</p>';

			$lines = [];

			foreach($check['cOperationWritten'] as $eOperation) {
				$lines[] = [
					'date' => $eOperation['date'],
					'journal' => $eOperation['journalCode']['code'],
					'accountLabel' => $eOperation['accountLabel'],
					'name' => '',
					'description' => $eOperation['description'],
					'type' => $eOperation['type'],
					'amount' => $eOperation['amount'],
				];
			}

			$h .= $this->getEntryTable($lines);

			$h .= '<div class="util-card-buttons mt-1">';
				$h .= '<a href="'.\structure\StructureUi::urlJournal($eStructure, $eFinancialYear).'/livre-journal?hash='.encode($check['writtenHash']).'" class="btn btn-outline-primary btn-sm">'.s("Voir au livre journal").'</a>';
				if($eFinancialYear->acceptCheck() and $check['entry'] !== []) {
					$h .= $this->getSaveButton($form, $check, 'btn btn-outline-primary btn-sm');
				}
			$h .= '</div>';

			$h .= $this->getChangeNotice($check);

		} else if($check['entry'] !== []) {

			$lines = array_map(fn($line) => [
				'date' => $eFinancialYear['endDate'],
				'journal' => \journal\JournalSetting::JOURNAL_CODE_OD,
				'accountLabel' => $line['accountLabel'],
				'name' => '',
				'description' => $line['description'] ?? $description,
				'type' => $line['type'],
				'amount' => $line['amount'],
			], $check['entry']);

			$h .= \main\DesignUi::getTitle('h4', s("Écritures proposées"));
			$h .= '<p class="hide-md-up">'.p("{value} ligne au {date}, journal {journal}, {total} au débit et au crédit.", "{value} lignes au {date}, journal {journal}, {total} au débit et au crédit.", count($lines), [
				'date' => \util\DateUi::numeric($eFinancialYear['endDate'], \util\DateUi::DATE),
				'journal' => \journal\JournalSetting::JOURNAL_CODE_OD,
				'total' => \util\TextUi::money($this->sumEntry($lines, \journal\Operation::DEBIT)),
			]).'</p>';

			$h .= $this->getEntryTable($lines);

			$h .= $this->getChangeNotice($check);

			if($eFinancialYear->acceptCheck()) {
				$h .= '<div class="util-card-buttons mt-1">'.$this->getSaveButton($form, $check, 'btn btn-primary').'</div>';
			}

		}

		$h .= '</div>';

		return $h;

	}

}
?>
