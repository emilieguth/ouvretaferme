<?php
namespace financialYear;

/**
 * Le bilan d'entrée à l'ouverture d'un exercice en compta complète après un micro-BA dont il ne reprend pas les
 * comptes (EntryBalanceLib::isEntryBalance()) : un tableau, une tête repliable par rubrique, sur le modèle du point
 * des créances et dettes de la clôture (ClosingAccrualUi::getGroup()). Les stocks, et au passage au réel les
 * créances dont l'origine se prouve, portent leur valeur retenue en champ (EntryBalanceLib::isFirstReal()).
 *
 * Une case sans objet ne se lit qu'en colonne (hide-sm-down) : sur la carte du téléphone, elle n'aurait pas
 * de libellé pour dire de quoi elle est vide.
 */
class EntryBalanceUi {

	/**
	 * `$totals` reste à NULL tant que le compte de l'exploitant n'est pas connu : une valeur manque ou serait
	 * refusée (EntryBalanceLib::getBookScreen()).
	 */
	public function getTable(\util\FormUi $form, FinancialYear $eFinancialYear, FinancialYear $eFinancialYearPrevious, array $groups, ?array $totals, float $result, bool $isFirstReal): string {

		$isBook = $eFinancialYearPrevious->isCashReceipts();

		// Après un livre, l'écran se recompte à chaque valeur saisie, choisie ou effacée : ce qui manque, la TVA dans
		// son sens, puis le compte de l'exploitant et les totaux (FinancialYear.countEntryBalance()).
		$recount = $isBook ? ' '.attr('data-entry-balance-recount', \structure\StructureUi::urlConnected('/financialYear/:doEntryBalanceMissing')) : '';

		$h = '<table class="tbody-even financialYear-item-table util-table-stack util-list-cards"'.$recount.'>';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Compte").'</th>';
					$h .= '<th>'.s("Libellé ou tiers").'</th>';
					$h .= '<th>'.s("Pièce").'</th>';
					$h .= '<th>'.s("Date").'</th>';
					$h .= '<th class="text-end">'.s("Débit (€)").'</th>';
					$h .= '<th class="text-end">'.s("Crédit (€)").'</th>';
					$h .= '<th class="text-end">'.$this->getRetainedLabel($eFinancialYear).'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			foreach($groups as $rule => $group) {

				$isStockAdd = ($isBook and $rule === EntryBalanceLib::RULE_STOCK);

				// Une rubrique vide ne s'affiche pas, comme un groupe vide du point de clôture. Après un livre, elle
				// se masque seulement : le recompte de l'écran la montre quand la TVA y passe (vues
				// doEntryBalanceMissing et doEntryBalanceDuration).
				if($isBook) {
					$hide = $this->isGroupHidden($rule, $group) ? ' hide' : '';
				} else if($group['cOperation']->empty()) {
					continue;
				} else {
					$hide = '';
				}

				$h .= '<tbody class="tbody-group tbody-group-head tbody-group-fold'.($group['isOpen'] ? ' tbody-group-open' : '').$hide.'" id="'.$this->getGroupId($rule).'-head">';
					$h .= $this->getGroupHead($rule, $group, $eFinancialYearPrevious, $result);
				$h .= '</tbody>';

				$h .= '<tbody class="tbody-group-sub'.$hide.'" id="'.$this->getGroupId($rule).'-rows">';
					$h .= $this->getGroupRows($form, $group['cOperation'], $eFinancialYear, $eFinancialYearPrevious, $isFirstReal);
					if($isStockAdd) {
						$h .= $this->getStockAddRow($form, $eFinancialYear, $group['stockNew']);
					}
				$h .= '</tbody>';

			}

			$h .= '<tbody id="entry-balance-totals">';
				if($totals !== NULL) {
					$h .= $this->getTotals($totals);
				}
			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	public function getGroupId(string $rule): string {
		return 'entry-balance-group-'.$rule;
	}

	/**
	 * Après un livre, les stocks portent leur ligne d'ajout et le compte de l'exploitant se remplit au recompte :
	 * eux seuls s'affichent vides.
	 */
	public function isGroupHidden(string $rule, array $group): bool {

		return (
			$group['cOperation']->empty() and
			in_array($rule, [EntryBalanceLib::RULE_STOCK, EntryBalanceLib::RULE_OWNER], TRUE) === FALSE
		);

	}

	public function getGroupRows(\util\FormUi $form, \Collection $cOperation, FinancialYear $eFinancialYear, FinancialYear $eFinancialYearPrevious, bool $isFirstReal): string {

		$h = '';

		foreach($cOperation as $eOperation) {
			$h .= $this->getRow($form, $eOperation, $eFinancialYear, $eFinancialYearPrevious, $isFirstReal);
		}

		return $h;

	}

	public function getTotals(array $totals): string {

		$h = '<tr class="tr-bold row-highlight">';
			$h .= '<td colspan="4">'.s("Totaux").'</td>';
			$h .= '<td class="text-end" data-label="'.s("Débit (€)").'">'.\util\TextUi::number($totals['debit'], 2).'</td>';
			$h .= '<td class="text-end" data-label="'.s("Crédit (€)").'">'.\util\TextUi::number($totals['credit'], 2).'</td>';
			$h .= '<td></td>';
		$h .= '</tr>';

		return $h;

	}

	private function getRetainedLabel(FinancialYear $eFinancialYear): string {
		return s("Retenu au {date} (€)", ['date' => \util\DateUi::numeric($eFinancialYear['startDate'], \util\DateUi::DATE)]);
	}

	/**
	 * La tête porte les totaux de la rubrique : ceux de la clôture, ou après un livre la somme des cases de ses
	 * lignes, que le recompte de l'écran remplace. Elle ne porte pas celui des valeurs retenues, qui ne s'écrivent
	 * pas telles quelles. Sur le téléphone, la tête passe en bloc, où une case ne porte
	 * pas de libellé qui dise le débit du crédit : seule la ligne des totaux du tableau, qui en porte, s'y lit.
	 */
	public function getGroupHead(string $rule, array $group, FinancialYear $eFinancialYearPrevious, float $result): string {

		$h = '<tr class="tr-title">';
			$h .= '<td colspan="4">';
				$h .= '<a class="tbody-group-toggle" '.attr('onclick', 'this.closest("tbody").classList.toggle("tbody-group-open")').'>';
					$h .= $this->getGroupTitle($rule, $eFinancialYearPrevious, $result);
					if($group['cOperation']->notEmpty()) {
						$h .= ' '.\main\DesignUi::getCounter($group['cOperation']->count());
					}
					$h .= \main\DesignUi::getFoldChevron();
				$h .= '</a>';
			$h .= '</td>';
			$h .= '<td class="text-end hide-sm-down">'.\util\TextUi::number($group['debit'], 2).'</td>';
			$h .= '<td class="text-end hide-sm-down">'.\util\TextUi::number($group['credit'], 2).'</td>';
			$h .= '<td class="hide-sm-down"></td>';
		$h .= '</tr>';

		return $h;

	}

	private function getGroupTitle(string $rule, FinancialYear $eFinancialYearPrevious, float $result): string {

		$year = FinancialYearUi::getYear($eFinancialYearPrevious);

		return match($rule) {
			EntryBalanceLib::RULE_ASSET => s("Immobilisations"),
			EntryBalanceLib::RULE_STOCK => s("Stocks"),
			EntryBalanceLib::RULE_RECEIVABLE => s("Créances"),
			EntryBalanceLib::RULE_DEBT => s("Dettes"),
			EntryBalanceLib::RULE_TREASURY => s("Trésorerie"),
			EntryBalanceLib::RULE_OTHER => s("Autres comptes reportés"),
			EntryBalanceLib::RULE_OWNER => s("Compte de l'exploitant"),
			EntryBalanceLib::RULE_RESULT => ($result >= 0.0)
				? s("Bénéfice de l'exercice {year}", ['year' => $year])
				: s("Perte de l'exercice {year}", ['year' => $year]),
		};

	}

	/**
	 * Une ligne du tableau. Celle qui porte une clé se désigne par un identifiant : le panneau de la durée
	 * d'un bien en remplace le libellé et la valeur retenue.
	 */
	public function getRow(\util\FormUi $form, \journal\Operation $eOperation, FinancialYear $eFinancialYear, FinancialYear $eFinancialYearPrevious, bool $isFirstReal): string {

		$rule = $eOperation['entryRule'];
		$isThirdParty = in_array($rule, [EntryBalanceLib::RULE_RECEIVABLE, EntryBalanceLib::RULE_DEBT], TRUE);
		$isBook = $eFinancialYearPrevious->isCashReceipts();

		$id = ($eOperation['entryKey'] === NULL) ? NULL : $this->getRowId($eOperation['entryKey']);

		$h = '<tr'.($id === NULL ? '' : ' id="'.$id.'-row"').'>';

			$h .= '<td'.($id === NULL ? '' : ' id="'.$id.'-account"').'>'.$this->getAccount($eOperation).'</td>';

			$h .= '<td class="util-list-subject"'.($id === NULL ? '' : ' id="'.$id.'-subject"').'>';
				$h .= $this->getSubject($eOperation, $eFinancialYear, $isFirstReal);
			$h .= '</td>';

			// Seule une créance ou une dette porte la pièce et la date de sa facture, un bien garde la date de son acquisition : sur les autres lignes ces cases n'ont pas d'objet et restent vides
			if($isThirdParty) {
				$h .= '<td class="td-min-content" data-label="'.s("Pièce").'">'.$this->getDocument($eOperation).'</td>';
				$h .= '<td data-label="'.s("Date").'">'.\util\DateUi::numeric($eOperation['documentDate'], \util\DateUi::DATE).'</td>';
			} else if($rule === EntryBalanceLib::RULE_ASSET and $eOperation['eAsset']->notEmpty()) {
				$h .= '<td class="hide-sm-down"></td>';
				$h .= '<td data-label="'.s("Date").'">'.\util\DateUi::numeric($eOperation['documentDate'], \util\DateUi::DATE).'</td>';
			} else {
				$h .= '<td class="hide-sm-down"></td>';
				$h .= '<td class="hide-sm-down"></td>';
			}

			$h .= '<td class="text-end t-highlight" data-label="'.s("Débit (€)").'"'.($id === NULL ? '' : ' id="'.$id.'-debit"').'>';
				$h .= $isBook ? $this->getWritten($eOperation, \journal\Operation::DEBIT) : $this->getAmount($eOperation, \journal\Operation::DEBIT);
			$h .= '</td>';

			$h .= '<td class="text-end t-highlight" data-label="'.s("Crédit (€)").'"'.($id === NULL ? '' : ' id="'.$id.'-credit"').'>';
				$h .= $isBook ? $this->getWritten($eOperation, \journal\Operation::CREDIT) : $this->getAmount($eOperation, \journal\Operation::CREDIT);
			$h .= '</td>';

			$h .= $this->getRetainedCell($form, $eOperation, $eFinancialYear, $id, $isFirstReal);

		$h .= '</tr>';

		return $h;

	}

	public function getAccount(\journal\Operation $eOperation): string {
		return '<span class="badge badge-reference">'.encode($eOperation['accountLabel']).'</span>';
	}

	/**
	 * Le montant d'une ligne dans la colonne de son sens.
	 */
	public function getAmount(\journal\Operation $eOperation, string $type): string {

		if($eOperation['type'] !== $type) {
			return '';
		}

		return \util\TextUi::number($eOperation['amount'], 2);

	}

	/**
	 * Après un livre, ce que l'ouverture écrira de la ligne dans cette colonne : la valeur retenue dans son sens, un
	 * bien à sa valeur d'origine et son amortissement, une créance et sa dépréciation. Rien tant que la valeur de la
	 * ligne manque ou serait refusée (EntryBalanceLib::getBookScreen()).
	 */
	public function getWritten(\journal\Operation $eOperation, string $type): string {

		if($eOperation['entryWritten'] === NULL) {
			return '';
		}

		$amount = match($type) {
			\journal\Operation::DEBIT => $eOperation['entryWritten']['debit'],
			\journal\Operation::CREDIT => $eOperation['entryWritten']['credit'],
		};

		return ($amount > 0.0) ? \util\TextUi::number($amount, 2) : '';

	}

	public function getStockNew(?float $stockNew): string {
		return ($stockNew === NULL or $stockNew === 0.0) ? '' : \util\TextUi::number($stockNew, 2);
	}

	public function getRowId(string $entryKey): string {
		return 'entry-balance-'.$entryKey;
	}

	public function getSubject(\journal\Operation $eOperation, FinancialYear $eFinancialYear, bool $isFirstReal): string {

		$rule = $eOperation['entryRule'];

		if(in_array($rule, [EntryBalanceLib::RULE_RECEIVABLE, EntryBalanceLib::RULE_DEBT], TRUE)) {
			return $eOperation['thirdParty']->notEmpty() ? encode($eOperation['thirdParty']['name']) : \util\TextUi::none();
		}

		if($eOperation['eAsset']->notEmpty()) {

			$h = encode($eOperation['eAsset']['description']);

			// La durée se relit et, saisie, se rouvre depuis le libellé : à côté du champ, elle l'écrasait au téléphone.
			if($eOperation['entryDuration'] !== NULL) {

				$duration = $isFirstReal
					? p("{value} mois restant", "{value} mois restants", $eOperation['entryDuration'])
					: p("{value} mois d'usage", "{value} mois d'usage", $eOperation['entryDuration']);

				$h .= '<div class="util-annotation">';
					if($eOperation['entryDurationFromAsset']) {
						$h .= $duration;
					} else {
						$h .= '<a href="'.$this->getDurationUrl($eFinancialYear, $eOperation['eAsset'], $eOperation['entryDuration']).'">'.$duration.'</a>';
					}
				$h .= '</div>';

			}

			return $h;

		}

		if($eOperation['eBankAccount']->notEmpty()) {
			return encode(new \bank\BankAccountUi()->getName($eOperation['eBankAccount']));
		}

		if($eOperation['eRegister']->notEmpty()) {
			return \cash\RegisterUi::getName($eOperation['eRegister']);
		}

		// Le sens se choisit sur la ligne : le libellé ne le préjuge pas.
		if($rule === EntryBalanceLib::RULE_VAT) {
			return s("Solde de TVA");
		}

		if($eOperation['accountNumber'] === NULL) {
			return \util\TextUi::none();
		}

		return encode(\account\Account::askByClass($eOperation['accountNumber'])['description']);

	}

	private function getDurationUrl(FinancialYear $eFinancialYear, \asset\Asset $eAsset, ?int $duration): string {

		return \structure\StructureUi::urlConnected('/financialYear/:entryBalanceDuration').'&id='.$eFinancialYear['id'].'&asset='.$eAsset['id'].($duration === NULL ? '' : '&duration='.$duration);

	}

	/**
	 * Le numéro de pièce d'une créance importée mène à ce qui la prouve, dans l'ordre du solde des tiers
	 * (\journal\ThirdPartyBalanceUi::getActions()) ; celui d'une constatation de clôture ou d'une saisie à la
	 * main n'a rien où mener. Le lien s'ouvre à côté : l'écran est un formulaire, dont la saisie ne se perd
	 * pas en allant voir une pièce.
	 */
	private function getDocument(\journal\Operation $eOperation): string {

		$document = encode($eOperation['document']);

		if($eOperation['eInvoice']->notEmpty()) {
			return '<a href="'.\selling\InvoiceUi::url($eOperation['eInvoice']).'" target="_blank">'.$document.'</a>';
		} else if($eOperation['eSale']->notEmpty()) {
			return '<a href="'.\selling\SaleUi::url($eOperation['eSale']).'" target="_blank">'.$document.'</a>';
		} else if($eOperation['eInvoicing']->notEmpty()) {
			return '<a href="'.\invoicing\InvoicingUi::url($eOperation['eInvoicing']).'" target="_blank">'.$document.'</a>';
		} else {
			return $document;
		}

	}

	/**
	 * La valeur retenue n'a de sens que pour un stock et une créance au débit, et après un livre pour un bien
	 * repris, un compte de trésorerie et la TVA. Une créance dont l'origine ne se prouve pas se reprend à son
	 * montant, sans champ. Une cellule que la saisie réécrit, montant ou durée d'un bien, prend sa rangée au bas
	 * de la carte du téléphone (util-table-stack-block) ; une valeur que rien ne réécrit reste sur la rangée du
	 * compte.
	 */
	private function getRetainedCell(\util\FormUi $form, \journal\Operation $eOperation, FinancialYear $eFinancialYear, ?string $id, bool $isFirstReal): string {

		$label = $this->getRetainedLabel($eFinancialYear);
		$rule = $eOperation['entryRule'];
		$idAttribute = ($id === NULL) ? '' : ' id="'.$id.'-retained"';

		$isRetained = match($rule) {
			EntryBalanceLib::RULE_STOCK, EntryBalanceLib::RULE_RECEIVABLE => ($eOperation['type'] === \journal\Operation::DEBIT),
			EntryBalanceLib::RULE_ASSET => $eOperation['eAsset']->notEmpty(),
			EntryBalanceLib::RULE_TREASURY, EntryBalanceLib::RULE_VAT => TRUE,
			EntryBalanceLib::RULE_DEBT, EntryBalanceLib::RULE_OTHER, EntryBalanceLib::RULE_OWNER, EntryBalanceLib::RULE_RESULT => FALSE,
		};

		if($isRetained === FALSE) {
			return '<td class="text-end hide-sm-down"></td>';
		}

		if($eOperation['entryKey'] === NULL) {
			return '<td class="text-end" data-label="'.$label.'">'.\util\TextUi::number($eOperation['entryProposed'], 2).'</td>';
		}

		$h = '<td class="text-end util-table-stack-block financial-year-retained" data-label="'.$label.'"'.$idAttribute.'>';
			$h .= $this->getRetainedContent($form, $eOperation, $eFinancialYear, $isFirstReal);
		$h .= '</td>';

		return $h;

	}

	public function getRetainedContent(\util\FormUi $form, \journal\Operation $eOperation, FinancialYear $eFinancialYear, bool $isFirstReal): string {

		$rule = $eOperation['entryRule'];
		$key = $eOperation['entryKey'];

		if($rule === EntryBalanceLib::RULE_ASSET and $eOperation['entryDuration'] === NULL) {
			return '<div class="financial-year-amount" data-wrapper="duration['.$key.']">'.
				'<a href="'.$this->getDurationUrl($eFinancialYear, $eOperation['eAsset'], NULL).'" class="btn btn-sm btn-outline-primary">'.($isFirstReal ? s("Saisir la durée restante") : s("Saisir la durée d'usage")).'</a>'.
			'</div>';
		}

		// Resté au micro-BA, un bien vaut ce que l'amortissement linéaire de sa durée d'usage lui laisse : seule la
		// durée se saisit, quand la fiche n'en porte pas (EntryBalanceLib::buildBookAsset()).
		if($rule === EntryBalanceLib::RULE_ASSET and $isFirstReal === FALSE) {
			return \util\TextUi::number($eOperation['entryProposed'], 2).$this->getDurationHidden($form, $eOperation);
		}

		$attributes = [
			'step' => '0.01',
			'min' => 0,
			'class' => 'text-end',
		];

		// Une créance ne se retient pas au-delà de ce que le client doit, ni un bien au-delà de sa valeur au
		// prorata de sa durée restante (EntryBalanceLib::buildCorrections()).
		if(in_array($rule, [EntryBalanceLib::RULE_RECEIVABLE, EntryBalanceLib::RULE_ASSET], TRUE)) {
			$attributes['max'] = $eOperation['entryProposed'];
		}

		if($eOperation['entryRequired'] and $eOperation['entryProposed'] === NULL) {
			$attributes['placeholder'] = s("À saisir");
		}

		$name = 'amount['.$key.']';

		// Un compte bancaire et la TVA portent leur sens : un découvert, un crédit de TVA.
		$isTyped = (in_array($rule, [EntryBalanceLib::RULE_TREASURY, EntryBalanceLib::RULE_VAT], TRUE) and $eOperation['eRegister']->empty());

		$h = $isTyped ? '<div class="financial-year-amount-typed">' : '';

		// Le sens se choisit au-dessus du montant, comme dans la saisie d'une écriture (OperationWriteUi). Les deux sens
		// de la TVA, plus longs, se lisent l'un sous l'autre.
		if($isTyped) {
			$h .= '<div class="financial-year-amount-type" data-wrapper="type['.$key.']">';
				$h .= $form->radios('type['.$key.']', $this->getTypeValues($rule), $eOperation['entryType'], [
					'columns' => ($rule === EntryBalanceLib::RULE_VAT) ? 1 : 2,
					'required' => TRUE,
				]);
			$h .= '</div>';
		}

		$h .= '<div class="financial-year-amount" data-wrapper="'.$name.'">';
			$h .= $form->inputGroup(
				$form->number($name, $eOperation['entryProposed'], $attributes).
				$form->unit(s("€"))
			);
		$h .= '</div>';

		$h .= $isTyped ? '</div>' : '';

		if($rule === EntryBalanceLib::RULE_ASSET) {
			$h .= $this->getDurationHidden($form, $eOperation);
		}

		return $h;

	}

	/**
	 * Le sens d'un compte bancaire et de la TVA dit qui doit à qui : les colonnes « Débit » et « Crédit » du tableau
	 * gardent le vocabulaire comptable, et montrent où va le montant (décidé le 2026-11-27). Les libellés suivent la
	 * ligne et non le sens seul : le describer garde « Débit » et « Crédit », comme \journal\OperationUi::getTypeValues()
	 * garde « Sortie » et « Entrée » pour le livre des recettes.
	 */
	private function getTypeValues(string $rule): array {

		return match($rule) {
			EntryBalanceLib::RULE_TREASURY => [
				\journal\Operation::DEBIT => s("Solde positif"),
				\journal\Operation::CREDIT => s("Découvert"),
			],
			EntryBalanceLib::RULE_VAT => [
				\journal\Operation::DEBIT => s("L'État vous doit de la TVA"),
				\journal\Operation::CREDIT => s("Vous devez de la TVA"),
			],
		};

	}

	// Une durée que la fiche porte ne se poste pas : aucune saisie ne la remplace (EntryBalanceLib::buildBookAsset()).
	private function getDurationHidden(\util\FormUi $form, \journal\Operation $eOperation): string {

		if($eOperation['entryDurationFromAsset']) {
			return '';
		}

		return $form->hidden('duration['.$eOperation['entryKey'].']', $eOperation['entryDuration']);

	}

	/**
	 * La ligne d'ajout d'un stock, reprise de celle de l'inventaire (InventoryUi::getAddLine()) : un compte à
	 * la fois, le compte de classe 3 par son autocomplétion, puis sa valeur.
	 */
	private function getStockAddRow(\util\FormUi $form, FinancialYear $eFinancialYear, ?float $stockNew): string {

		$key = EntryBalanceLib::KEY_STOCK_NEW;

		$h = '<tr>';

			$h .= '<td colspan="2" class="util-table-stack-block">';
				$h .= '<div class="financial-year-stock-account" data-wrapper="account['.$key.']">';
					$h .= $form->dynamicField(new Inventory(), 'accountLabel', function($d) use ($key) {
						$d->label = NULL;
						$d->name = 'account['.$key.']';
					});
				$h .= '</div>';
			$h .= '</td>';

			$h .= '<td class="hide-sm-down"></td>';
			$h .= '<td class="hide-sm-down"></td>';
			$h .= '<td class="text-end t-highlight" data-label="'.s("Débit (€)").'" id="'.$this->getRowId($key).'-debit">'.$this->getStockNew($stockNew).'</td>';
			$h .= '<td class="text-end t-highlight hide-sm-down"></td>';

			$h .= '<td class="text-end util-table-stack-block financial-year-retained" data-label="'.$this->getRetainedLabel($eFinancialYear).'">';
				$h .= '<div class="financial-year-amount" data-wrapper="amount['.$key.']">';
					$h .= $form->inputGroup(
						$form->number('amount['.$key.']', NULL, [
							'step' => '0.01',
							'min' => 0,
							'class' => 'text-end',
						]).
						$form->unit(s("€"))
					);
				$h .= '</div>';
			$h .= '</td>';

		$h .= '</tr>';

		return $h;

	}

	/**
	 * La durée d'un bien repris après un livre, dont la valeur proposée se déduit : la durée restante au passage au
	 * réel, la durée d'usage au micro-BA (EntryBalanceLib::getAssetOperation()). Le panneau ne lit ni n'écrit rien en
	 * base : il rend la ligne du bien.
	 */
	public function getDurationPanel(FinancialYear $eFinancialYear, \asset\Asset $eAsset, ?int $duration, bool $isFirstReal): \Panel {

		$form = new \util\FormUi();
		$key = EntryBalanceLib::RULE_ASSET.'-'.$eAsset['id'];
		$name = 'duration['.$key.']';

		$h = '<div class="util-block">';

			$dialogOpen = $form->openAjax(
				\structure\StructureUi::urlConnected('/financialYear/:doEntryBalanceDuration'),
				['id' => 'panel-entry-balance-duration', 'class' => 'panel-dialog']
			);

				$h .= $form->hidden('id', $eFinancialYear);
				$h .= $form->hidden('asset', $eAsset);

				// Les valeurs déjà saisies sur l'écran voyagent avec la durée, pour que la réponse recompte ce qui manque.
				$h .= '<div onrender="FinancialYear.copyEntryBalanceInputs(this, \'financial-year-open\')"></div>';

				$h .= $form->group(
					s("Valeur d'origine"),
					'<b>'.\util\TextUi::money($eAsset['value']).'</b>'
				);

				$label = $isFirstReal
					? s("Durée d'utilisation restante au {date}", ['date' => \util\DateUi::numeric($eFinancialYear['startDate'], \util\DateUi::DATE)])
					: s("Durée d'usage depuis la mise en service");

				$h .= $form->group(
					$label,
					$form->inputGroup(
						$form->number($name, $duration, [
							'step' => 1,
							'min' => 1,
							'placeholder' => s("Durée en mois"),
						]).
						$form->unit(s("mois"))
					),
					['data-wrapper' => $name]
				);

				$h .= $form->group(
					'',
					$form->submit(s("Proposer la valeur"))
				);

			$h .= $form->close();

		$h .= '</div>';

		return new \Panel(
			id         : 'panel-entry-balance-duration',
			title      : $isFirstReal
				? s("Durée restante du bien <b>{value}</b>", encode($eAsset['description']))
				: s("Durée d'usage du bien <b>{value}</b>", encode($eAsset['description'])),
			subTitle   : ($eAsset['acquisitionDate'] === NULL) ? NULL : s("Acquis le {date}", ['date' => \util\DateUi::numeric($eAsset['acquisitionDate'], \util\DateUi::DATE)]),
			dialogOpen : $dialogOpen,
			dialogClose: $form->close(),
			body       : $h,
		);

	}

}
?>
