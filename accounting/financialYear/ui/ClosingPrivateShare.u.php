<?php
namespace financialYear;

/**
 * Le point « privateShare » de l'onglet Écritures de la clôture : la part privée des charges mixtes,
 * un pourcentage par charge et par contrepartie, et les écritures qui la sortent (planche validée le
 * 13/10/2026, direction C).
 *
 * Le bloc, le bouton et le tableau d'écriture sont ceux de `ClosingSelectionUi` : ce qui est affiché
 * est ce que le serveur écrira, et chaque pourcentage saisi redemande l'écriture. Elle va au journal
 * des opérations diverses, qui ne s'extourne pas, d'où `entryForClosing()` réécrit ici, comme pour la
 * ventilation des ventes.
 *
 * Les pourcentages voyagent sous `rate[<charge>][<contrepartie>]`, marqués `data-private-share` pour
 * que `FinancialYearReconciliation.collectSelection()` les ramasse.
 */
class ClosingPrivateShareUi extends ClosingSelectionUi {

	public function getBlockId(): string {
		return 'financial-year-private-share';
	}

	protected function getPreviewAction(): string {
		return 'privateShareEntry';
	}

	protected function getManualComplete(): array {
		return [];
	}

	protected function getNewCandidatesNotice(int $newCandidates): string {
		return '';
	}

	public function getTotalCells(FinancialYear $eFinancialYear, array $check): string {
		return '';
	}

	public function closeCheckDetail(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $check): string {

		$h = $this->getBlockOpening($eStructure, $eFinancialYear, $check);

			if($check['partners'] === []) {
				$h .= '<p>'.($eFinancialYear->isIndividual()
					? s("Pour sortir la part privée de vos charges, ajoutez d'abord à votre plan comptable le compte de l'exploitant, compte n°108.")
					: s("Pour sortir la part privée de vos charges, ajoutez d'abord à votre plan comptable le compte courant de chaque associé, sous le compte n°4551.")).'</p>';
			} else {
				$h .= '<div class="util-overflow">'.$this->getRateTable($eFinancialYear, $check).'</div>';
				$h .= $this->getOverNotice($check);
				$h .= $this->entryForClosing($eStructure, $eFinancialYear, $check);
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Une ligne par charge, et seulement de quoi saisir : le compte, son solde dessous, un pourcentage
	 * par contrepartie. Le montant de la part et sa TVA se lisent dans l'écriture proposée, ce qui garde
	 * le champ à portée à 360 px.
	 */
	protected function getRateTable(FinancialYear $eFinancialYear, array $check): string {

		$form = new \util\FormUi();
		$isEditable = $eFinancialYear->acceptCheck();
		$endDate = \util\DateUi::numeric($eFinancialYear['endDate'], \util\DateUi::DATE);

		$h = '<table class="tr-even">';

			$h .= '<thead><tr>';
				$h .= '<th>'.s("Compte").'</th>';
				foreach($check['partners'] as $partner) {
					$h .= '<th class="text-end">'.($eFinancialYear->isIndividual() ? s("Part privée") : encode($partner['name'])).'</th>';
				}
			$h .= '</tr></thead>';

			$h .= '<tbody>';

				foreach($check['privateShares'] as $accountLabel => $balance) {

					$h .= '<tr>';

						$h .= '<td>';
							$h .= '<span class="financial-year-reconciliation-account">'.encode($accountLabel).'</span> '.encode($balance['description']);
							$h .= '<div class="util-annotation">'.s("{value} au {date}", ['value' => \util\TextUi::money($balance['total']), 'date' => $endDate]).'</div>';
							if($balance['accountLabel'] === $check['insuranceLine']) {
								$h .= '<div class="util-annotation">'.($eFinancialYear->isIndividual()
									? s("Une cotisation de retraite Madelin de l'exploitant va au compte n°646, et ne se déduit que dans une limite fixée chaque année.")
									: s("Une cotisation de retraite Madelin d'un associé payée par la société va au compte n°646, et se reporte sur la part de résultat de cet associé.")).'</div>';
							}
						$h .= '</td>';

						foreach($check['partners'] as $partnerLabel => $partner) {

							$rate = $check['rates'][$accountLabel][$partnerLabel] ?? NULL;

							$h .= '<td class="text-end">';

								if($isEditable) {
									$h .= '<div class="financial-year-amount">';
										$h .= $form->inputGroup(
											$form->number('rate['.$accountLabel.']['.$partnerLabel.']', $rate, [
												'step' => 0.01,
												'min' => 0,
												'max' => 100,
												'class' => 'text-end',
												'data-private-share' => '1',
												'onchange' => 'FinancialYearReconciliation.previewSelection(this)',
											]).
											$form->unit(s("%"))
										);
									$h .= '</div>';
								} else if($rate !== NULL) {
									$h .= \util\TextUi::pc($rate, 2, fixed: TRUE);
								}

							$h .= '</td>';

						}

					$h .= '</tr>';

				}

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	/** Les charges dont la part dépasse 100 % : l'enregistrement les refuse toutes tant qu'une seule dépasse. */
	public function getOverNotice(array $check): string {

		$h = '<div id="'.$this->getBlockId().'-over">';

			foreach($check['ratesOver'] as $accountLabel) {
				$h .= \main\DesignUi::getCallout('warning', s("La part privée du compte {account} dépasse 100 %. Ramenez-la à 100 % au plus pour enregistrer les écritures.", ['account' => encode($accountLabel)]), 'mt-1');
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les écritures passées, ou celles que les pourcentages donnent. Réécrite plutôt qu'héritée : celle
	 * des FNP annonce le journal extournable et sa contrepassation à l'ouverture, ce qui serait faux ici.
	 *
	 * Les groupes passés se retrouvent au livre journal par leur libellé : un groupe par charge, ils ne
	 * tiennent pas dans un seul hash.
	 */
	public function entryForClosing(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $check, bool $showWritten = TRUE): string {

		$form = new \util\FormUi();
		$description = FinancialYearUi::getReconciliationDescription(ReconciliationLib::CHECK_PRIVATE_SHARE, $eFinancialYear);

		$h = '<div class="financial-year-reconciliation-entry mt-1" id="'.$this->getBlockId().'-entry">';

		if($check['isWritten'] and $showWritten) {

			$eOperationFirst = $check['cOperationWritten']->first();

			$h .= \main\DesignUi::getTitle('h4', s("Écritures passées"));
			$h .= '<p>'.p("{value} écriture passée le {date} dans le journal {journal}, datée du {endDate}.", "{value} écritures passées le {date} dans le journal {journal}, datées du {endDate}.", $check['cOperationWritten']->count(), [
				'date' => \util\DateUi::numeric($eOperationFirst['createdAt'], \util\DateUi::DATE),
				'journal' => encode($eOperationFirst['journalCode']['code']),
				'endDate' => \util\DateUi::numeric($eOperationFirst['date'], \util\DateUi::DATE),
			]).'</p>';

			$h .= $this->getEntryTable($check['writtenLines']);

			$h .= '<div class="util-card-buttons mt-1">';
				$h .= '<a href="'.\structure\StructureUi::urlJournal($eStructure, $eFinancialYear).'/livre-journal?description='.urlencode($description).'" class="btn btn-outline-primary btn-sm">'.s("Voir au livre journal").'</a>';
				if($eFinancialYear->acceptCheck()) {
					$h .= $this->getSaveButton($form, $check, 'btn btn-outline-primary btn-sm');
				}
			$h .= '</div>';

			$h .= $this->getChangeNotice($check);

		} else if($check['entry'] !== []) {

			$lines = array_map(fn($line) => [
				'date' => $eFinancialYear['endDate'],
				'journal' => \journal\JournalSetting::JOURNAL_CODE_OD,
				'accountLabel' => $line['accountLabel'],
				'name' => $line['name'],
				'description' => $description,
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

			if($check['ratesOver'] === [] and $eFinancialYear->acceptCheck()) {
				$h .= '<div class="util-card-buttons mt-1">'.$this->getSaveButton($form, $check, 'btn btn-primary').'</div>';
			}

		} else if($check['isWritten'] and $check['ratesOver'] === [] and $eFinancialYear->acceptCheck()) {

			// Plus aucun pourcentage : l'enregistrement retire les groupes passés.
			$h .= '<div class="util-card-buttons mt-1">'.$this->getSaveButton($form, $check, 'btn btn-primary').'</div>';

		}

		$h .= '</div>';

		return $h;

	}

}
?>
