<?php
namespace financialYear;

/**
 * Le point « deferral » de l'onglet Écritures de la clôture : les charges et les produits constatés
 * d'avance que la clôture propose (bout 41 de l'étude de l'engagement), le choix de l'utilisateur,
 * l'écriture qu'elle en tire et passe d'un clic dans le journal EXT (bout 42). Le pendant du point
 * des FNP et FAE, `ClosingAccrualUi`, dans l'autre sens du temps, et sur le même bloc, la même
 * écriture et le même bouton, ceux de `ClosingSelectionUi`.
 *
 * Le tableau montre ce que `ClosingDeferralLib::getCandidates()` a trouvé, sous `candidates`,
 * ce que `getCandidatesFromWritten()` a relu des reports de l'exercice sous `manualCandidates`, et
 * sans case les souscriptions dont le report tombe à zéro, sous `excluded`. Un
 * report est hors taxe : pas de colonne de TVA, le HT de la pièce et la part reportée se lisent côte
 * à côte. Une ligne saisie choisit une écriture de charge ou de produit de l'exercice et dit la
 * période qu'elle couvre : le serveur pose le début à la date de l'écriture et la part au prorata
 * des jours d'après la clôture, l'utilisateur corrige l'un et l'autre, la part sous le HT.
 *
 * Chaque pièce mène à son écran : la facture électronique ou la vente. Un report de la clôture
 * précédente et une ligne saisie n'ont que leur écriture, la pièce se lit sans lien. En lecture,
 * sous 768 px, le tableau garde le tiers, la pièce et la part, la période passant en annotation
 * sous le tiers. En saisie, sous 992 px, chaque ligne se lit en carte (util-table-stack) : la case,
 * le tiers ou l'écriture et la part sur la première rangée, puis le reste.
 */
class ClosingDeferralUi extends ClosingSelectionUi {

	public function getBlockId(): string {
		return 'financial-year-deferral';
	}

	protected function getPreviewAction(): string {
		return 'deferralEntry';
	}

	protected function getManualComplete(): array {
		return ['operation'];
	}

	/**
	 * Rien sous l'écriture : l'en-tête du point dit déjà que les reports reviennent à l'ouverture de
	 * l'exercice suivant, et le tableau nomme le journal.
	 */
	protected function getReversalPromise(array $check): string {
		return '';
	}

	protected function getNewCandidatesNotice(int $newCandidates): string {
		return p("Une pièce est apparue depuis l'enregistrement, cochez-la si elle doit être reportée puis cliquez sur « Reprendre les écritures » pour mettre à jour vos écritures.", "{value} pièces sont apparues depuis l'enregistrement, cochez celles qui doivent être reportées puis cliquez sur « Reprendre les écritures » pour mettre à jour vos écritures.", $newCandidates);
	}

	/**
	 * Une ligne se saisit à la main tant que l'exercice s'édite, sauf en trésorerie, où l'étape ne reporte que les
	 * souscriptions d'abonnement entrées en produit, sans charge ni ligne saisie (`ClosingDeferralLib::getManualRows()`).
	 */
	private function acceptManual(FinancialYear $eFinancialYear): bool {
		return ($eFinancialYear->acceptCheck() and $eFinancialYear->isCashAccounting() === FALSE);
	}

	/** L'identifiant de la ligne d'ajout d'une famille, devant laquelle `FinancialYearReconciliation.insertManual()` pose la ligne saisie. */
	public function getAddId(string $family): string {
		return $this->getBlockId().'-add-'.$family;
	}

	/** Le contenu du point, sous son titre et sa marge : la phrase, le tableau, l'écriture, ou à défaut la marche à suivre au livre journal. */
	public function closeCheckDetail(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $check): string {

		$isEditable = $eFinancialYear->acceptCheck();
		$canAdd = $this->acceptManual($eFinancialYear);
		$hasLines = ($check['candidates'] !== [] or $check['manualCandidates'] !== []);

		$h = $this->getBlockOpening($eStructure, $eFinancialYear, $check);

			if($hasLines or $check['excluded'] !== [] or $isEditable) {

				$h .= '<p>';
					if($hasLines) {
						$h .= s("Voici les pièces dont une part revient à l'exercice qui suit le {date}.", ['date' => \util\DateUi::numeric($eFinancialYear['endDate'], \util\DateUi::DATE)]);
					} else {
						$h .= s("Aucune part de pièce ne revient à l'exercice qui suit le {date}.", ['date' => \util\DateUi::numeric($eFinancialYear['endDate'], \util\DateUi::DATE)]);
					}
					if($isEditable and $hasLines and $canAdd === FALSE) {
						$h .= ' '.s("Décochez ce qui ne doit pas être reporté.");
					} else if($isEditable and $hasLines) {
						$h .= ' '.s("Décochez ce qui ne doit pas être reporté, ajoutez ce qui manque.");
					} else if($isEditable and $canAdd) {
						$h .= ' '.s("Ajoutez ce qui manque.");
					}
				$h .= '</p>';

				$h .= '<div class="util-overflow">'.$this->listForClosing($eFinancialYear, $check).'</div>';

			}

			if($check['isWritten'] or $check['entry'] !== [] or $isEditable) {

				$h .= $this->entryForClosing($eStructure, $eFinancialYear, $check);

			// Une simulation n'a rien à saisir : l'exercice en cours, ces écritures se passeront à sa clôture
			} else if($eFinancialYear->isClosingSimulation() === FALSE) {

				$h .= '<p>'.s("Saisissez-les sur l'exercice à clôturer, en utilisant les comptes suivants :").'</p>';

				$h .= '<ul class="financial-year-check-list">';
					$h .= '<li>'.s("Le compte <b>{account}</b> (au débit) contre le compte de la charge (au crédit) pour une charge constatée d'avance", ['account' => \account\AccountSetting::PREPAID_EXPENSE_CLASS]).'</li>';
					$h .= '<li>'.s("Le compte <b>{account}</b> (au crédit) contre le compte du produit (au débit) pour un produit constaté d'avance", ['account' => \account\AccountSetting::ACCRUED_EXPENSE_CLASS]).'</li>';
				$h .= '</ul>';

				$h .= '<p>'.s("En les ajoutant dans un journal dit « extournable », leur contrepassation vous sera proposée à l'ouverture de l'exercice suivant.").'</p>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le tableau des candidates et des lignes saisies, par famille. En saisie, les deux familles se
	 * montrent toujours, chacune avec son bouton d'ajout : c'est le cas le plus courant du parc, où
	 * les reports viendront de factures papier. En lecture, et en trésorerie où rien ne se saisit, une
	 * famille n'existe que si quelque chose l'habite.
	 */
	public function listForClosing(FinancialYear $eFinancialYear, array $check): string {

		$form = new \util\FormUi();
		$isEditable = $eFinancialYear->acceptCheck();
		$canAdd = $this->acceptManual($eFinancialYear);

		$families = [
			ClosingDeferralLib::FAMILY_CHARGE => [s("Charges constatées d'avance"), s("Ajouter une charge constatée d'avance")],
			ClosingDeferralLib::FAMILY_PRODUCT => [s("Produits constatés d'avance"), s("Ajouter un produit constaté d'avance")],
		];

		$columns = $isEditable ? 7 : 6;
		$hideSmall = $isEditable ? '' : ' hide-sm-down';
		$periodClass = $this->getPeriodClass($isEditable);
		// Une souscription écartée n'a pas de case : sans autre ligne, il n'y a rien à cocher
		$hasSelection = ($check['candidates'] !== [] or $check['manualCandidates'] !== [] or $canAdd);

		$h = '<div class="mt-1">';

			$h .= '<table class="tr-even tr-hover'.($isEditable ? ' util-table-stack util-table-stack-md-down financial-year-deferral-table' : '').'">';

				$h .= '<thead>';
					$h .= '<tr>';
						if($isEditable and $hasSelection) {
							$h .= '<th class="td-checkbox"><label>'.$this->getSelectionAllBox($form, $check).'</label></th>';
						} else if($isEditable) {
							$h .= '<th class="td-checkbox"></th>';
						}
						// Sans candidate lue, le tableau ne porte que des lignes de saisie, qui tiennent une écriture
						// sur les deux cellules du tiers et de la pièce : l'entête dit ce que la colonne montre.
						if($check['candidates'] === [] and $check['excluded'] === []) {
							$h .= '<th colspan="2">'.s("Écriture").'</th>';
						} else {
							$h .= '<th>'.s("Tiers").'</th>';
							$h .= '<th>'.s("Pièce").'</th>';
						}
						$h .= '<th class="'.$periodClass.'">'.s("Période ou livraison").'</th>';
						$h .= '<th class="text-end'.$hideSmall.'">'.s("HT").'</th>';
						$h .= '<th class="text-end">'.s("Part reportée").'</th>';
						$h .= '<th class="'.trim($hideSmall).'">'.s("Compte").'</th>';
					$h .= '</tr>';
				$h .= '</thead>';

				$h .= '<tbody>';

				// La tête du tableau ne se lit pas en carte : la case qui coche tout y prend sa propre ligne.
				if($isEditable and $hasSelection) {
					$h .= '<tr class="util-table-stack-card-only">';
						$h .= '<td><label>'.$this->getSelectionAllBox($form, $check).' '.s("Tout cocher").'</label></td>';
					$h .= '</tr>';
				}

				foreach($families as $family => [$title, $add]) {

					$candidates = array_filter($check['candidates'], fn($candidate) => $candidate['family'] === $family);
					$manualCandidates = array_filter($check['manualCandidates'], fn($candidate) => $candidate['family'] === $family);
					$excluded = array_filter($check['excluded'], fn($candidate) => $candidate['family'] === $family);

					if($candidates === [] and $manualCandidates === [] and $excluded === [] and $canAdd === FALSE) {
						continue;
					}

					$h .= '<tr class="tr-title">';
						$h .= '<td colspan="'.$columns.'">'.$title.'</td>';
					$h .= '</tr>';

					foreach($candidates as $candidate) {
						$h .= $this->getCandidateRow($form, $candidate, $isEditable, $eFinancialYear);
					}

					foreach($excluded as $candidate) {
						$h .= $this->getCandidateRow($form, $candidate, $isEditable, $eFinancialYear, isExcluded: TRUE);
					}

					foreach($manualCandidates as $candidate) {
						if($isEditable) {
							$h .= $this->getManualRow($eFinancialYear, $candidate['id'], $family, [
								'eOperation' => $candidate['eOperation'],
								'startDate' => $candidate['periodStartDate'],
								'endDate' => $candidate['periodEndDate'],
								'amount' => abs($candidate['amountExcludingVat']),
							]);
						} else {
							$h .= $this->getCandidateRow($form, $candidate, FALSE, $eFinancialYear);
						}
					}

					if($canAdd) {
						$h .= '<tr id="'.$this->getAddId($family).'">';
							$h .= '<td></td>';
							$h .= '<td colspan="'.($columns - 1).'">';
								$h .= $form->button($add, ['class' => 'btn btn-outline-primary btn-xs', 'data-family' => $family, 'onclick' => 'FinancialYearReconciliation.addManual(this)']);
							$h .= '</td>';
						$h .= '</tr>';
					}

				}

				$h .= '</tbody>';

				$h .= $this->getTotalRow($eFinancialYear, $check);

			$h .= '</table>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Une candidate, cochée ou non : sa pièce, sa période et ses montants ne se touchent pas, ils
	 * viennent de la comptabilité. L'annotation sous le tiers dit d'où elle vient quand ce n'est pas
	 * d'une pièce de l'exercice : de la clôture précédente, ou du groupe déjà passé quand le journal
	 * ne la propose plus.
	 *
	 * Une souscription écartée (`ClosingDeferralLib::getCandidatesWithExcluded()`) se lit de même, sans case : sa part
	 * reportée est nulle, et l'annotation dit le montant écarté, laissé au résultat d'une clôture passée, ou entré avant
	 * l'exercice quand l'exercice précédent, encore ouvert, peut encore reporter ce qu'il a reçu.
	 */
	protected function getCandidateRow(\util\FormUi $form, array $candidate, bool $isEditable, FinancialYear $eFinancialYear, bool $isExcluded = FALSE): string {

		$hideSmall = $isEditable ? '' : ' hide-sm-down';

		$h = '<tr>';
			if($isEditable and $isExcluded) {
				$h .= '<td class="td-checkbox financial-year-deferral-check"></td>';
			} else if($isEditable) {
				$h .= '<td class="td-checkbox financial-year-deferral-check"><label>'.$form->inputCheckbox('candidate[]', $candidate['key'], ['checked' => $candidate['isChecked'], 'onchange' => 'FinancialYearReconciliation.previewSelection(this)']).'</label></td>';
			}
			$h .= '<td class="util-list-subject">';
				$h .= encode($candidate['name']);
				if($isExcluded === FALSE and $candidate['isNew']) {
					$h .= '<div><span class="badge badge-info">'.s("Nouvelle depuis les écritures").'</span></div>';
				}
				if($candidate['eDeferral']->notEmpty()) {
					if($candidate['eDeferral']['financialYear']['id'] === $eFinancialYear['id']) {
						$h .= '<div class="util-annotation">'.s("Lue dans les écritures passées").'</div>';
					} else {
						$h .= '<div class="util-annotation">'.s("Reportée de la clôture {year}", ['year' => FinancialYearUi::getYear($candidate['eDeferral']['financialYear'])]).'</div>';
					}
				}
				if($candidate['source'] === ClosingDeferralLib::SOURCE_PASS and $candidate['amountNotDeferred'] > 0.0) {
					if($candidate['isPreviousOpen']) {
						$h .= '<div class="util-annotation">'.s("{value} de livraisons à venir sont entrés dans les produits avant cet exercice. L'exercice précédent n'est pas clôturé, et sa clôture peut encore reporter ce qu'il a reçu.", ['value' => \util\TextUi::money($candidate['amountNotDeferred'])]).'</div>';
					} else {
						$h .= '<div class="util-annotation">'.s("Une clôture précédente n'a pas reporté {value} de livraisons à venir, qui restent dans le résultat de son exercice.", ['value' => \util\TextUi::money($candidate['amountNotDeferred'])]).'</div>';
					}
				}
				if($isEditable === FALSE) {
					$h .= '<div class="util-annotation hide-md-up">'.$this->getWhenShort($candidate, $eFinancialYear).'</div>';
				}
			$h .= '</td>';
			$h .= '<td>'.$this->getDocument($candidate).'</td>';
			$h .= '<td class="'.$this->getPeriodClass($isEditable).'">'.$this->getWhen($candidate, $eFinancialYear).'</td>';
			$h .= '<td class="text-end'.$hideSmall.'" data-label="'.s("HT").'">'.\util\TextUi::money($candidate['amountTotal']).'</td>';
			$h .= '<td class="text-end financial-year-deferral-share">'.\util\TextUi::money($candidate['amountExcludingVat']).'</td>';
			$h .= '<td class="'.trim($hideSmall).'" data-label="'.s("Compte").'">'.encode(implode(', ', array_keys($candidate['accounts']))).'</td>';
		$h .= '</tr>';

		return $h;

	}

	/**
	 * Une ligne saisie : l'écriture se choisit, la période et la part se remplissent. Vide, elle vient
	 * d'un bouton d'ajout et n'a que son champ d'écriture, les autres attendent qu'elle soit choisie ;
	 * remplie, elle est relue d'un report ou complétée par le serveur, qui l'a rendue avec son HT, son
	 * compte, le début de sa période et sa part. Chaque cellule porte le wrapper de son champ, c'est
	 * là que le refus du serveur s'accroche.
	 *
	 * Les champs sont ceux de `journal\Deferral`, indexés comme `buildIndex()` les lit, et l'écriture
	 * passe par son describer : le formulaire de la ligne est celui du module.
	 *
	 * @param array $row `eOperation`, `startDate`, `endDate`, `amount`, `amountComputed`, `isChecked`, tels que `ClosingDeferralLib::getManualRows()` les rend
	 */
	public function getManualRow(FinancialYear $eFinancialYear, int $index, string $family, array $row = []): string {

		$form = new \util\FormUi();

		$row += [
			'eOperation' => new \journal\Operation(),
			'startDate' => NULL,
			'endDate' => NULL,
			'amount' => NULL,
			'amountComputed' => NULL,
			'isChecked' => TRUE,
		];

		$eOperation = $row['eOperation'];

		$eDeferral = new \journal\Deferral([
			'financialYear' => $eFinancialYear,
			'operation' => $eOperation,
			'type' => match($family) {
				ClosingDeferralLib::FAMILY_CHARGE => \journal\Deferral::CHARGE,
				ClosingDeferralLib::FAMILY_PRODUCT => \journal\Deferral::PRODUCT,
			},
		]);

		$preview = 'FinancialYearReconciliation.previewSelection(this)';
		// Sans écriture, la période et la part n'ont pas de sens : les champs attendent qu'elle soit
		// choisie, ce qui les fait rendre de nouveau par le serveur.
		$waiting = $eOperation->empty() ? ['disabled' => 'disabled'] : [];
		// Une période qui finit avant le lendemain de la clôture n'a rien à reporter.
		$minEndDate = date('Y-m-d', strtotime($eFinancialYear['endDate'].' +1 day'));

		$h = '<tr data-manual="'.$index.'">';
			$h .= '<td class="td-checkbox financial-year-deferral-check"><label>'.$form->inputCheckbox('manual['.$index.']', 1, ['checked' => $row['isChecked'], 'onchange' => $preview]).'</label></td>';
			$h .= '<td colspan="2" class="util-list-subject financial-year-deferral-field" data-wrapper="operation['.$index.']">';
				$h .= $form->hidden('family['.$index.']', $family);
				$h .= $form->hidden('operationCompleted['.$index.']', $eOperation->empty() ? '' : $eOperation['id']);
				// Sans l'icône du describer, qui prendrait trop de place dans la cellule : dynamicField() garde le
				// groupe qui aligne la croix d'effacement à sa droite.
				$h .= $form->dynamicField($eDeferral, 'operation['.$index.']', function(\PropertyDescriber $d) {
					$d->prepend = NULL;
					$d->autocompleteDispatch = '#'.$this->getBlockId();
					$d->placeholder = s("Écriture de l'exercice...");
				});
			$h .= '</td>';
			// Les deux dates l'une sous l'autre : côte à côte, la colonne faisait défiler le tableau.
			$h .= '<td class="util-table-stack-block financial-year-deferral-period" data-wrapper="startDate['.$index.'] endDate['.$index.']">';
				$h .= $form->inputGroup(
					$form->addon(s("du")).
					$form->date('startDate['.$index.']', $row['startDate'], ['onchange' => $preview] + $waiting),
					['class' => 'financial-year-deferral-period-date']
				);
				$h .= $form->inputGroup(
					$form->addon(s("au")).
					$form->date('endDate['.$index.']', $row['endDate'], ['min' => $minEndDate, 'onchange' => $preview] + $waiting),
					['class' => 'financial-year-deferral-period-date']
				);
			$h .= '</td>';
			$h .= '<td class="text-end" data-label="'.s("HT").'">'.($eOperation->empty() ? '' : \util\TextUi::money($eOperation['amount'])).'</td>';
			$h .= '<td class="text-end financial-year-deferral-number" data-wrapper="amount['.$index.']">';
				$h .= $form->hidden('amountComputed['.$index.']', $row['amountComputed']);
				$h .= $form->inputGroup(
					$form->number('amount['.$index.']', $row['amount'], ['step' => 0.01, 'min' => 0, 'max' => $eOperation->empty() ? NULL : $eOperation['amount'], 'placeholder' => s("Part HT"), 'onchange' => $preview] + $waiting).
					$form->unit(s("€"))
				);
			$h .= '</td>';
			$h .= '<td data-label="'.s("Compte").'">'.($eOperation->empty() ? '' : encode($eOperation['accountLabel'])).'</td>';
		$h .= '</tr>';

		return $h;

	}

	/**
	 * Une charge et un produit reportés vont sur deux comptes de sens contraire, 486 et 487 : leur somme
	 * ne dit rien. Le total se donne donc par famille, une ligne chacune, dans un corps de tableau qui
	 * porte l'identifiant que l'aperçu remplit, ses lignes ne se remplaçant pas une à une.
	 */
	public function getTotalRow(FinancialYear $eFinancialYear, array $check): string {

		return '<tbody id="'.$this->getBlockId().'-total">'.$this->getTotalCells($eFinancialYear, $check).'</tbody>';

	}

	/**
	 * Le contenu du corps des totaux : une ligne par famille, que `ClosingDeferralLib::getFamilyTotals()`
	 * a totalisée, sans la famille que la lecture ne montre pas.
	 */
	public function getTotalCells(FinancialYear $eFinancialYear, array $check): string {

		$isEditable = $eFinancialYear->acceptCheck();
		$hideSmall = $isEditable ? '' : ' hide-sm-down';

		$families = [
			ClosingDeferralLib::FAMILY_CHARGE => $isEditable ? s("Total des charges cochées") : s("Total des charges"),
			ClosingDeferralLib::FAMILY_PRODUCT => $isEditable ? s("Total des produits cochés") : s("Total des produits"),
		];

		$h = '';

		foreach($families as $family => $label) {

			$amount = $check['familyTotals'][$family];

			if($amount === NULL and $this->acceptManual($eFinancialYear) === FALSE) {
				continue;
			}

			$h .= '<tr class="tr-bold">';
				if($isEditable) {
					$h .= '<td></td>';
				}
				$h .= '<td colspan="2" class="util-list-subject">'.$label.'</td>';
				$h .= '<td class="'.$this->getPeriodClass($isEditable).'"></td>';
				$h .= '<td class="text-end'.$hideSmall.'"></td>';
				$h .= '<td class="text-end financial-year-deferral-share">'.\util\TextUi::money($amount ?? 0.0).'</td>';
				$h .= '<td class="'.trim($hideSmall).'"></td>';
			$h .= '</tr>';

		}

		return $h;

	}

	/**
	 * La colonne de la période se serre sur sa ligne la plus longue, qui ne passe pas à la ligne : sans
	 * cela le tiers prend la place, et la période et ses jours se lisent sur quatre lignes. En saisie,
	 * la cellule porte des champs de date qui ont leur largeur.
	 */
	protected function getPeriodClass(bool $isEditable): string {

		return $isEditable ? '' : 'td-min-content hide-sm-down';

	}

	/**
	 * Le libellé d'une écriture, tel que `ClosingDeferralLib::getEntryLines()` le demande pour une
	 * candidate : la pièce et ce qui en est reporté. Assez court pour une colonne du livre journal,
	 * assez dit pour qu'on sache d'où vient la ligne sans ouvrir la pièce.
	 */
	public static function getEntryDescription(array $candidate, FinancialYear $eFinancialYear): string {

		$year = FinancialYearUi::getYear($eFinancialYear);

		if($candidate['source'] === ClosingDeferralLib::SOURCE_PASS) {
			return p("PCA {document}, {value} livraison sur {total} après {year}", "PCA {document}, {value} livraisons sur {total} après {year}", $candidate['deliveriesRemaining'], ['document' => $candidate['document'], 'total' => $candidate['deliveriesTotal'], 'year' => $year]);
		}

		if($candidate['deliveredAt'] !== NULL) {
			return s("PCA {document}, livraison le {date}", ['document' => $candidate['document'], 'date' => \util\DateUi::numeric($candidate['deliveredAt'], \util\DateUi::DATE)]);
		}

		return match($candidate['family']) {
			ClosingDeferralLib::FAMILY_CHARGE => s("CCA {document}, part après {year}", ['document' => $candidate['document'], 'year' => $year]),
			ClosingDeferralLib::FAMILY_PRODUCT => s("PCA {document}, part après {year}", ['document' => $candidate['document'], 'year' => $year]),
		};

	}

	/** La pièce d'une écriture : le numéro de la facture ou de la vente, ou celui que porte l'écriture d'origine. C'est par elle que le groupe passé se relit. */
	public static function getEntryDocument(array $candidate): string {

		return $candidate['document'];

	}

	/** La pièce, liée à son écran quand elle en a un : la facture électronique ou la vente. Un report ou une écriture choisie n'ont que leur numéro et sa date. */
	protected function getDocument(array $candidate): string {

		$document = encode($candidate['document']);

		if($candidate['eInvoicing']->notEmpty()) {
			$document = '<a href="'.\invoicing\InvoicingUi::url($candidate['eInvoicing']).'">'.$document.'</a>';
		} else if($candidate['eSale']->notEmpty()) {
			$document = '<a href="'.\selling\SaleUi::url($candidate['eSale']).'">'.$document.'</a>';
		}

		if($candidate['documentDate'] === NULL) {
			return $document;
		}

		return s("{document} du&nbsp;{date}", [
			'document' => $document,
			'date' => \util\DateUi::numeric($candidate['documentDate'], \util\DateUi::DATE),
		]);

	}

	/** Ce qui rattache la pièce à l'exercice suivant : la livraison d'une vente, les livraisons d'une souscription qui restent à faire, ou la période et ce qu'il en reste après la clôture. */
	protected function getWhen(array $candidate, FinancialYear $eFinancialYear): string {

		if($candidate['source'] === ClosingDeferralLib::SOURCE_PASS) {
			return p("{value} livraison sur {total} après le {date}", "{value} livraisons sur {total} après le {date}", $candidate['deliveriesRemaining'], ['total' => $candidate['deliveriesTotal'], 'date' => \util\DateUi::numeric($eFinancialYear['endDate'], \util\DateUi::DATE)]);
		}

		if($candidate['deliveredAt'] !== NULL) {
			return s("Livrée le {date}", ['date' => \util\DateUi::numeric($candidate['deliveredAt'], \util\DateUi::DATE)]);
		}

		$h = s("{start} au {end}", [
			'start' => \util\DateUi::numeric($candidate['periodStartDate'], \util\DateUi::DATE),
			'end' => \util\DateUi::numeric($candidate['periodEndDate'], \util\DateUi::DATE),
		]);

		if($candidate['daysTotal'] !== NULL) {
			$h .= '<div class="util-annotation">'.$this->getDaysAfter($candidate, $eFinancialYear).'</div>';
		}

		return $h;

	}

	/** La même chose en annotation sous le tiers, quand les colonnes manquent : ce qui est reporté suffit. */
	protected function getWhenShort(array $candidate, FinancialYear $eFinancialYear): string {

		if($candidate['deliveredAt'] === NULL and $candidate['daysTotal'] !== NULL) {
			return $this->getDaysAfter($candidate, $eFinancialYear);
		}

		return $this->getWhen($candidate, $eFinancialYear);

	}

	protected function getDaysAfter(array $candidate, FinancialYear $eFinancialYear): string {

		$date = \util\DateUi::numeric($eFinancialYear['endDate'], \util\DateUi::DATE);

		if($candidate['daysDeferred'] < $candidate['daysTotal']) {
			return p("{value} jour sur {total} après le {date}", "{value} jours sur {total} après le {date}", $candidate['daysDeferred'], ['total' => $candidate['daysTotal'], 'date' => $date]);
		}

		return s("entière après le {date}", ['date' => $date]);

	}

}
?>
