<?php
namespace financialYear;

/**
 * Ce que partagent les deux points de la clôture qui proposent, montrent l'écriture et la passent
 * d'un clic : les FNP et FAE (`ClosingAccrualUi`) et les CCA et PCA (`ClosingDeferralUi`).
 *
 * Le point porte des candidates cochées et des lignes saisies, sous `candidates` et
 * `manualCandidates`, et l'écriture que la sélection donne, sous `entry`. Chaque geste redemande au
 * serveur l'écriture, la ligne de total et la marge du point : ce qui est affiché est exactement ce
 * qui sera écrit, le navigateur ne calcule rien qui aille au journal. Le bloc, son écriture, sa
 * ligne de total et son bouton sont ici ; le tableau et ses lignes, propres à chaque point, dans
 * la classe qui le rend.
 *
 * L'extourne n'est pas automatique : l'ouverture de l'exercice suivant propose les journaux
 * extournables, cochés par défaut depuis le bout 39d, et c'est là que les écritures sont
 * contrepassées. Le point le dit ainsi (`getReversalPromise()`), sauf quand son en-tête le dit
 * déjà, et signale le journal que la structure aurait rendu non extournable entre-temps, ce qui
 * n'est possible que sur un journal EXT qu'elle a créé elle-même : celui que
 * `JournalCodeLib::askReversable()` crée n'est pas personnalisé, sa nature ne se règle pas.
 */
abstract class ClosingSelectionUi {

	/** L'identifiant du bloc, dont dérivent ceux de la ligne de total et de l'écriture, et le sélecteur que l'autocomplétion des lignes saisies prévient. */
	abstract public function getBlockId(): string;

	/** L'action de la page qui rend l'aperçu de la sélection. */
	abstract protected function getPreviewAction(): string;

	/** Les champs d'une ligne saisie sans lesquels elle n'a rien à montrer en aperçu, lus par `FinancialYearReconciliation.isManualComplete()`. */
	abstract protected function getManualComplete(): array;

	/** Les cellules de la ligne de total, sans la ligne : l'aperçu en remplace le contenu, une ligne de tableau ne se remplaçant pas entière par une instruction ajax (voir `index.v.php`). */
	abstract public function getTotalCells(FinancialYear $eFinancialYear, array $check): string;

	/** Ce que le cadre orange dit d'une pièce apparue depuis le groupe passé. */
	abstract protected function getNewCandidatesNotice(int $newCandidates): string;

	/** L'ouverture du bloc, avec ce que le JS du package lit dessus pour poster et pour l'aperçu. */
	protected function getBlockOpening(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $check): string {

		\Asset::js('financialYear', 'reconciliation.js');

		$h = '<div class="financial-year-reconciliation-form" id="'.$this->getBlockId().'"';
			$h .= ' data-url="'.\structure\StructureUi::urlConnected('/financialYear/:doWriteReconciliationEntry', $eStructure).'"';
			$h .= ' data-preview-url="'.\structure\StructureUi::urlConnected('/financialYear/:'.$this->getPreviewAction(), $eStructure).'"';
			$h .= ' data-financial-year="'.$eFinancialYear['id'].'"';
			$h .= ' data-check-key="'.$check['key'].'"';
			$h .= ' data-manual-complete="'.implode(' ', $this->getManualComplete()).'"';
			$h .= ' onrender="FinancialYearReconciliation.reopen(this); FinancialYearReconciliation.watchSelection(this); FinancialYearReconciliation.updateGroups(this);"';
		$h .= '>';

		return $h;

	}

	public function getTotalRow(FinancialYear $eFinancialYear, array $check): string {

		return '<tr class="tr-bold" id="'.$this->getBlockId().'-total">'.$this->getTotalCells($eFinancialYear, $check).'</tr>';

	}

	protected function isAllChecked(array $check): bool {

		foreach($check['candidates'] as $candidate) {
			if($candidate['isChecked'] === FALSE) {
				return FALSE;
			}
		}

		return TRUE;

	}

	/** Le tableau porte une ligne qu'une case coche : une candidate ou une ligne saisie. */
	protected function isCheckable(array $check): bool {

		return ($check['candidates'] !== [] or $check['manualCandidates'] !== []);

	}

	/**
	 * La case qui coche tout le tableau, dans sa tête et dans la rangée qui la remplace en cartes. Sans ligne à cocher,
	 * le tableau n'a que ses boutons d'ajout : elle s'y grise sans se cocher, comme le fait
	 * `FinancialYearReconciliation.updateBox()` après chaque geste.
	 */
	protected function getSelectionAllBox(\util\FormUi $form, array $check): string {

		$isCheckable = $this->isCheckable($check);

		return $form->inputCheckbox(NULL, 1, ['checked' => ($isCheckable and $this->isAllChecked($check)), 'disabled' => $isCheckable ? NULL : 'disabled', 'data-selection-all' => '', 'onchange' => 'FinancialYearReconciliation.toggleSelection(this)']);

	}

	/**
	 * Les écritures que la clôture propose pour la sélection, ou celles qu'elle a passées, sous le
	 * tableau des candidates.
	 *
	 * Le tableau montre chaque ligne telle qu'elle ira au journal, date et journal compris : c'est
	 * ce que l'utilisateur relira au livre journal, et il doit pouvoir le comparer trait pour trait.
	 * Sous 992 px, une phrase résume ce que le tableau, qui défile, ne montre plus d'un coup d'œil.
	 *
	 * Une fois passées, les écritures se relisent depuis le journal et non depuis les candidates :
	 * c'est ce qui a été écrit qui compte, les candidates ayant pu bouger depuis. Le cadre orange dit
	 * quand elles ont bougé, une pièce née après le groupe ou une sélection qui ne le redonne plus, et
	 * « Reprendre » remplace alors le groupe par la sélection. Dès que l'utilisateur touche une case
	 * ou une ligne, la réponse du serveur remontre la proposition et non plus le groupe, sans
	 * `$showWritten` : c'est ce que « Reprendre » va écrire qu'il faut lire à ce moment-là.
	 */
	public function entryForClosing(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $check, bool $showWritten = TRUE): string {

		$form = new \util\FormUi();

		$journalCode = $check['eJournalCode']->empty() ? \journal\JournalSetting::JOURNAL_CODE_REVERSABLE : $check['eJournalCode']['code'];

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
					'name' => $eOperation['thirdParty']->empty() ? '' : $eOperation['thirdParty']['name'],
					'description' => $eOperation['description'],
					'type' => $eOperation['type'],
					'amount' => $eOperation['amount'],
				];
			}

			$h .= $this->getEntryTable($lines);

			$h .= '<div class="util-card-buttons mt-1">';
				// Filtré sur le groupe : la date seule ramènerait toutes les écritures du 31 décembre,
				// et l'utilisateur devrait retrouver les siennes au milieu.
				$h .= '<a href="'.\structure\StructureUi::urlJournal($eStructure, $eFinancialYear).'/livre-journal?hash='.encode($check['writtenHash']).'" class="btn btn-outline-primary btn-sm">'.s("Voir au livre journal").'</a>';
				if($eFinancialYear->acceptCheck()) {
					$h .= $this->getSaveButton($form, $check, 'btn btn-outline-primary btn-sm');
				}
			$h .= '</div>';

			$h .= $this->getChangeNotice($check);
			$h .= $this->getReversalNotice($eStructure, $check);

		} else if($check['entry'] === []) {

			// Un groupe passé dont plus rien n'est coché : reprendre le retire, et c'est tout ce qu'il
			// y a à dire. Sans groupe, il n'y a rien à montrer, la ligne de total dit déjà zéro, sauf
			// au point qui pèse aussi le geste de ne rien constater.
			if($check['isWritten']) {
				$h .= \main\DesignUi::getTitle('h4', s("Écritures proposées"));
				if($this->hasManualPartials($check) === FALSE) {
					$h .= '<p>'.s("Plus rien n'est coché. Reprendre retire les écritures passées.").'</p>';
				}
				$h .= '<div class="util-card-buttons mt-1">'.$this->getSaveButton($form, $check, 'btn btn-primary').'</div>';
			} else {

				$h .= $this->getEntryWeigh($eFinancialYear, $check);

				// Une ligne incomplète compte au total sans rien écrire : c'est l'enregistrement qui
				// dit, sur son champ, ce qui lui manque (G4-4).
				if($this->hasManualPartials($check) and $eFinancialYear->acceptCheck()) {
					$h .= '<div class="util-card-buttons mt-1">'.$this->getSaveButton($form, $check, 'btn btn-primary').'</div>';
				}

			}

		} else {

			$lines = array_map(fn($line) => [
				'date' => $eFinancialYear['endDate'],
				'journal' => $journalCode,
				'accountLabel' => $line['accountLabel'],
				'name' => $line['name'],
				'description' => $line['description'],
				'type' => $line['type'],
				'amount' => $line['amount'],
			], $check['entry']);

			$h .= \main\DesignUi::getTitle('h4', s("Écritures proposées"));
			$h .= '<p class="hide-md-up">'.p("{value} ligne au {date}, journal {journal}, {total} au débit et au crédit.", "{value} lignes au {date}, journal {journal}, {total} au débit et au crédit.", count($lines), [
				'date' => \util\DateUi::numeric($eFinancialYear['endDate'], \util\DateUi::DATE),
				'journal' => encode($journalCode),
				'total' => \util\TextUi::money($this->sumEntry($lines, \journal\Operation::DEBIT)),
			]).'</p>';

			$h .= $this->getEntryTable($lines);

			$weigh = $this->getEntryWeigh($eFinancialYear, $check);

			// Le point rendu par groupes ne promet pas la contrepassation de tout le groupe : en
			// trésorerie, une pièce constatée au compte de son tiers y reste quand l'exercice suivant
			// passe à l'engagement (`OpeningLib::getReversableData()`). Sa pesée prend la place de la
			// promesse, et le journal devenu non extournable se signale toujours.
			if($this->isGrouped($check)) {
				$h .= $weigh;
				$h .= $this->getReversalNotice($eStructure, $check);
			} else if($check['eJournalCode']->empty() or $check['eJournalCode']['isReversable']) {
				$h .= $this->getReversalPromise($check);
			} else {
				$h .= $this->getReversalNotice($eStructure, $check);
			}

			$h .= $this->getChangeNotice($check);

			if($eFinancialYear->acceptCheck()) {
				$h .= '<div class="util-card-buttons mt-1">'.$this->getSaveButton($form, $check, 'btn btn-primary').'</div>';
			}

		}

		$h .= '</div>';

		return $h;

	}

	/** Le point rendu par groupes : aucun par défaut, celui qui range ses lignes ainsi le dit. */
	protected function isGrouped(array $check): bool {

		return FALSE;

	}

	/** Des lignes saisies incomplètes comptées au total d'aperçu : aucune par défaut, le point qui les compte le dit. */
	protected function hasManualPartials(array $check): bool {

		return FALSE;

	}

	/**
	 * La pesée du geste, sous l'écriture proposée, ou seule quand rien n'est coché : aucune par
	 * défaut, le point qui pèse son geste la rend.
	 */
	protected function getEntryWeigh(FinancialYear $eFinancialYear, array $check): string {

		return '';

	}

	/** Le bouton qui poste la sélection : « Passer » la première fois, « Reprendre » quand un groupe existe déjà et sera remplacé, « Retirer » quand plus rien ne le remplacera. */
	protected function getSaveButton(\util\FormUi $form, array $check, string $class): string {

		if($check['isWritten'] === FALSE) {
			$label = s("Passer les écritures");
		} else if($check['entry'] === []) {
			$label = s("Retirer les écritures");
		} else {
			$label = s("Reprendre les écritures");
		}

		return $form->button($label, ['class' => $class, 'onclick' => 'FinancialYearReconciliation.saveSelection(this)']);

	}

	/**
	 * Ce qui a bougé depuis le groupe passé : une pièce née après lui, que la liste montre décochée,
	 * ou une sélection qui ne redonne plus ses lignes, une pièce ayant changé de montant. Rien à dire
	 * tant que ce qui est coché vaut ce qui est passé.
	 */
	protected function getChangeNotice(array $check): string {

		if($check['newCandidates'] > 0) {
			$message = $this->getNewCandidatesNotice($check['newCandidates']);
		} else if($check['isDiverging']) {
			$message = s("Le total ne correspond plus à ce qui a déjà été enregistré, cliquez sur « Reprendre les écritures » pour mettre à jour vos écritures.");
		} else {
			return '';
		}

		return \main\DesignUi::getCallout('todo', $message, 'mt-1');

	}

	/**
	 * Ce qui arrivera aux écritures proposées dans le journal extournable, que la structure ne lit pas
	 * ailleurs sur le point.
	 */
	protected function getReversalPromise(array $check): string {

		$journalCode = $check['eJournalCode']->empty() ? \journal\JournalSetting::JOURNAL_CODE_REVERSABLE : $check['eJournalCode']['code'];

		$h = '<p class="mt-1">';
			if($check['eJournalCode']->empty()) {
				$h .= s("Le journal {code} « {name} » est créé au premier enregistrement s'il n'existe pas.", ['code' => \journal\JournalSetting::JOURNAL_CODE_REVERSABLE, 'name' => \journal\JournalCodeUi::getReversableName()]).' ';
			}
			$h .= s("Le journal {code} sera proposé à l'extourne à l'ouverture de l'exercice suivant, et ces écritures y seront contrepassées.", ['code' => encode($journalCode)]);
		$h .= '</p>';

		return $h;

	}

	/**
	 * Le journal que la structure a rendu non extournable après coup : les écritures y sont ou y
	 * seraient passées, mais l'ouverture ne les proposerait plus. Rien à dire tant qu'il est
	 * extournable, ou pas encore créé.
	 */
	protected function getReversalNotice(\structure\Structure $eStructure, array $check): string {

		if($check['eJournalCode']->empty() or $check['eJournalCode']['isReversable']) {
			return '';
		}

		$content = s("Le journal {code} « {name} » n'est plus extournable, ces écritures ne seront pas contrepassées à l'ouverture de l'exercice suivant.", ['code' => encode($check['eJournalCode']['code']), 'name' => encode($check['eJournalCode']['name'])]);
		$content .= ' <a href="'.\structure\StructureUi::urlJournal($eStructure).'/journalCode">'.s("Voir les journaux").'</a>';

		$h = \main\DesignUi::getCallout('warning', $content, 'mt-1');

		return $h;

	}

	/**
	 * Les lignes telles qu'elles vont ou sont allées au journal, et leur total. Sous 768 px, chaque ligne
	 * se lit en deux rangées, le compte et son montant puis la date, le journal, le tiers et le libellé :
	 * sept colonnes ne tiennent pas, et Débit et Crédit sortaient du cadre. La liste reste dans la carte
	 * du point, d'où l'absence de util-list-cards (une carte ne contient pas de cartes).
	 */
	protected function getEntryTable(array $lines): string {

		$h = '<div class="util-overflow">';

			$h .= '<table class="tr-even util-table-stack financial-year-reconciliation-operations">';

				$h .= '<thead><tr>';
					$h .= '<th>'.s("Date").'</th>';
					$h .= '<th>'.s("Journal").'</th>';
					$h .= '<th>'.s("Compte").'</th>';
					$h .= '<th>'.s("Tiers").'</th>';
					$h .= '<th>'.s("Libellé").'</th>';
					$h .= '<th class="text-end">'.s("Débit").'</th>';
					$h .= '<th class="text-end">'.s("Crédit").'</th>';
				$h .= '</tr></thead>';

				$h .= '<tbody>';

					foreach($lines as $line) {

						$h .= '<tr>';
							$h .= '<td>'.\util\DateUi::numeric($line['date'], \util\DateUi::DATE).'</td>';
							$h .= '<td>'.encode($line['journal']).'</td>';
							$h .= '<td class="util-list-subject financial-year-reconciliation-account">'.encode($line['accountLabel']).'</td>';
							$h .= '<td>'.encode($line['name']).'</td>';
							$h .= '<td>'.encode($line['description']).'</td>';
							$h .= '<td class="text-end financial-year-reconciliation-amount" data-label="'.s("Débit").'">'.($line['type'] === \journal\Operation::DEBIT ? \util\TextUi::money($line['amount']) : '').'</td>';
							$h .= '<td class="text-end financial-year-reconciliation-amount" data-label="'.s("Crédit").'">'.($line['type'] === \journal\Operation::CREDIT ? \util\TextUi::money($line['amount']) : '').'</td>';
						$h .= '</tr>';

					}

					$h .= '<tr class="tr-bold">';
						$h .= '<td colspan="5" class="util-list-subject">'.s("Total").'</td>';
						$h .= '<td class="text-end financial-year-reconciliation-amount" data-label="'.s("Débit").'">'.\util\TextUi::money($this->sumEntry($lines, \journal\Operation::DEBIT)).'</td>';
						$h .= '<td class="text-end financial-year-reconciliation-amount" data-label="'.s("Crédit").'">'.\util\TextUi::money($this->sumEntry($lines, \journal\Operation::CREDIT)).'</td>';
					$h .= '</tr>';

				$h .= '</tbody>';

			$h .= '</table>';

		$h .= '</div>';

		return $h;

	}

	protected function sumEntry(array $lines, string $type): float {

		$sum = 0.0;

		foreach($lines as $line) {
			if($line['type'] === $type) {
				$sum = round($sum + $line['amount'], 2);
			}
		}

		return $sum;

	}

}
?>
