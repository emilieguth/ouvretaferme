<?php
namespace vat;

/**
 * La déduction avant le règlement dans l'onglet Factures d'achat de la déclaration, en trésorerie assujettie
 * (`DeclarationPurchaseLib::getForCheck()`), et la ligne de l'onglet Contrôle qui y renvoie.
 */
class DeclarationPurchaseUi {

	public static function isEmpty(array $purchaseCheck): bool {

		return (
			$purchaseCheck['rows'] === [] and
			$purchaseCheck['similar'] === [] and
			$purchaseCheck['twice'] === [] and
			$purchaseCheck['charged'] === []
		);

	}

	/**
	 * L'onglet Factures d'achat n'est proposé que s'il a quelque chose à montrer : une facture que la période donne à
	 * contrôler, un signal (une taxe qui risque de compter deux fois, déduite deux fois, ou restée dans la charge d'une
	 * saisie), ou un fournisseur à la TVA sur les encaissements, dont la liste ne dépend pas de la période. La règle vit
	 * ici, à côté d'isEmpty() qui décide de la phrase de la liste vide, pour que la barre des onglets et le contenu de
	 * l'onglet ne puissent pas se contredire.
	 */
	public static function hasTab(array $purchaseCheck, \Collection $cThirdParty): bool {

		return (
			self::isEmpty($purchaseCheck) === FALSE or
			$cThirdParty->notEmpty()
		);

	}

	/**
	 * Le contenu de l'onglet Factures d'achat, sous la période : la déduction avant le règlement de la période, ou la phrase
	 * qui dit qu'il n'y en a pas, puis les fournisseurs à la TVA sur les encaissements, qui ne dépendent pas de la période.
	 * La phrase n'est lue que devant ces fournisseurs : sans eux ni facture, l'onglet n'est pas proposé (hasTab()).
	 */
	public function getTab(\structure\Structure $eStructure, array $purchaseCheck, \Collection $cThirdParty, array $vatParameters, ?string $cerfaType, bool $isCashReceipts): string {

		if(self::isEmpty($purchaseCheck)) {
			$h = '<div class="util-empty">'.s("Aucune facture reçue du {from} au {to} n'est à contrôler. Cet onglet liste les factures dont la TVA est déduite avant leur règlement, celles dont la TVA attend leur règlement, et celles dont la TVA n'est plus déductible.", ['from' => \util\DateUi::numeric($vatParameters['from']), 'to' => \util\DateUi::numeric($vatParameters['to'])]).'</div>';
		} else {
			$h = $this->getCheck($eStructure, $purchaseCheck, $vatParameters, $cerfaType, $isCashReceipts);
		}

		$h .= $this->getSuppliers($eStructure, $cThirdParty);

		return $h;

	}

	/**
	 * La ligne de l'onglet Contrôle qui renvoie à l'onglet Factures d'achat (`DeclarationPurchaseLib::getCheckSummary()`) :
	 * la TVA déduite avant le règlement, puis ce qui demande un geste, la TVA perdue et les signaux, qui la passent en
	 * orange. Rien quand il n'y a rien à dire.
	 */
	public function getCheckSummary(\structure\Structure $eStructure, array $summary, array $vatParameters): string {

		if($summary === []) {
			return '';
		}

		$tab = '<a href="'.\structure\StructureUi::urlConnected('/declaration-de-tva', $eStructure).'&from='.$vatParameters['from'].'&tab=deduction">'.s("Factures d'achat").'</a>';

		$sentences = [];

		if($summary['deducted'] !== NULL) {
			$sentences[] = p(
				"Cette déclaration déduit {amount} de TVA d'une facture reçue qui n'a pas encore été réglée. Le détail est dans l'onglet {tab}.",
				"Cette déclaration déduit {amount} de TVA de {count} factures reçues qui n'ont pas encore été réglées. Le détail de chaque facture est dans l'onglet {tab}.",
				$summary['deducted']['count'],
				['amount' => \util\TextUi::money($summary['deducted']['vat']), 'count' => $summary['deducted']['count'], 'tab' => $tab]
			);
		}

		if($summary['lost'] !== NULL) {
			$sentences[] = p(
				"La TVA de {count} facture, {amount} au total, ne peut plus être déduite. Le détail est dans l'onglet {tab}.",
				"La TVA de {count} factures, {amount} au total, ne peut plus être déduite. Le détail est dans l'onglet {tab}.",
				$summary['lost']['count'],
				['amount' => \util\TextUi::money($summary['lost']['vat']), 'count' => $summary['lost']['count'], 'tab' => $tab]
			);
		}

		if($summary['signals'] > 0) {
			$sentences[] = p(
				"La TVA d'un achat est peut-être comptée deux fois. Vérifiez-la dans l'onglet {tab} avant d'enregistrer la déclaration.",
				"La TVA de {count} achats est peut-être comptée deux fois. Vérifiez-les dans l'onglet {tab} avant d'enregistrer la déclaration.",
				$summary['signals'],
				['count' => $summary['signals'], 'tab' => $tab]
			);
		}

		$class = ($summary['lost'] !== NULL or $summary['signals'] > 0) ? 'util-warning' : 'util-block-info';

		return '<div class="'.$class.' vat-width-100"><p>'.implode(' ', $sentences).'</p></div>';

	}

	/**
	 * Les fournisseurs à la TVA sur les encaissements, chacun avec son retrait. Le retrait passe par la case de la fiche du
	 * tiers (`ThirdPartyLib::update()`, qui laisse au règlement ses factures non réglées) et en reprend la question.
	 */
	private function getSuppliers(\structure\Structure $eStructure, \Collection $cThirdParty): string {

		if($cThirdParty->empty()) {
			return '';
		}

		$confirm = \thirdParty\ThirdPartyUi::p('hasSupplierVatOnPayment')->quickConfirm;

		$h = \main\DesignUi::getTitle('h3', s("Fournisseurs à la TVA sur les encaissements").' '.\main\DesignUi::getCounter($cThirdParty->count()), class: 'mt-2');

		$h .= '<div class="stick-sm">';
			$h .= '<table class="tr-even tr-hover vat-width-100">';

				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th class="td-min-content">#</th>';
						$h .= '<th>'.s("Fournisseur").'</th>';
						$h .= '<th></th>';
					$h .= '</tr>';
				$h .= '</thead>';

				$h .= '<tbody>';

					foreach($cThirdParty as $eThirdParty) {

						$url = \thirdParty\ThirdPartyUi::viewUrl($eStructure, $eThirdParty);

						$h .= '<tr>';
							$h .= '<td class="td-min-content"><a href="'.$url.'" class="btn btn-outline-number">'.$eThirdParty['id'].'</a></td>';
							$h .= '<td><a href="'.$url.'">'.encode($eThirdParty['name']).'</a></td>';
							$h .= '<td class="td-min-content text-end">';
								if($eStructure->canManageAccounting()) {
									$h .= '<a data-ajax="'.\util\FormUi::getQuickUrl($eThirdParty).'" post-structure="'.$eStructure['id'].'" post-id="'.$eThirdParty['id'].'" post-property="hasSupplierVatOnPayment" post-has-supplier-vat-on-payment="0" class="btn btn-sm btn-outline-primary" '.attr('data-confirm', $confirm($eThirdParty)).'>'.s("Retirer").'</a>';
								}
							$h .= '</td>';
						$h .= '</tr>';

					}

				$h .= '</tbody>';

			$h .= '</table>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * La déduction avant le règlement de la période, en trésorerie assujettie (`DeclarationPurchaseLib::getForCheck()`) :
	 * la règle, les signaux à traiter, puis les factures groupées par ligne du formulaire. Rien quand aucune facture
	 * n'est concernée.
	 */
	public function getCheck(\structure\Structure $eStructure, array $purchaseCheck, array $vatParameters, ?string $cerfaType, bool $isCashReceipts): string {

		if($purchaseCheck === [] or self::isEmpty($purchaseCheck)) {
			return '';
		}

		$h = '<div class="util-block-info vat-width-100">';
			$h .= '<p>'.s("La TVA d'un achat de biens est déduite sur la période de leur livraison, même si la facture n'est pas encore réglée. La TVA d'une prestation est déduite à son règlement, sauf si le fournisseur a opté pour les débits.").'</p>';
			$h .= '<p>'.$this->getRuleWorks().'</p>';
			$h .= '<p>'.$this->getRuleSupplier().'</p>';
		$h .= '</div>';

		if($purchaseCheck['declared']) {
			$h .= '<p class="util-annotation">'.\Asset::icon('lock-fill').' '.s("La déclaration a été déposée le {date}, ces déductions ne changent plus.", ['date' => \util\DateUi::numeric(mb_substr($purchaseCheck['declaredAt'], 0, 10))]).'</p>';
		}

		foreach($purchaseCheck['similar'] as $similar) {
			$h .= $this->getSimilar($eStructure, $similar, $vatParameters);
		}

		foreach($purchaseCheck['twice'] as $twice) {
			$h .= $this->getTwice($twice, $cerfaType, $isCashReceipts);
		}

		foreach($purchaseCheck['charged'] as $charged) {
			$h .= $this->getCharged($charged);
		}

		if($purchaseCheck['rows'] !== []) {
			$h .= $this->getTable($eStructure, $purchaseCheck, $vatParameters, $cerfaType);
		}

		return $h;

	}

	/** La phrase des travaux, que la règle ne reconnaît pas sur la facture. */
	private function getRuleWorks(): string {

		return s("La TVA de travaux sur un bâtiment est déduite au règlement de la facture, et celle d'un immeuble à construire à chaque règlement. Pour une facture de cette liste qui porte sur l'un ou l'autre, choisissez « Déduire au règlement » dans le menu de la roue, au bout de sa ligne. Ne changez rien pour une facture de travaux qui indique que le fournisseur a opté pour les débits.");

	}

	/** La phrase du fournisseur à la TVA sur les encaissements, que la règle ne reconnaît que par la marque du tiers (`DeclarationPurchaseLib::getRightByRule()`). */
	private function getRuleSupplier(): string {

		return s("La TVA d'un achat de biens à un fournisseur soumis à la TVA sur les encaissements, comme un exploitant agricole ou un négociant en bestiaux, est déduite au règlement de la facture. Pour un tel fournisseur, choisissez « Toujours déduire au règlement pour ce fournisseur » dans le menu de la roue, au bout de la ligne d'une de ses factures. Ne changez rien si la facture indique que ce fournisseur a opté pour les débits.");

	}

	private function getTable(\structure\Structure $eStructure, array $purchaseCheck, array $vatParameters, ?string $cerfaType): string {

		$rowsByGroup = ['0703' => [], '0702' => [], '0059' => [], 'payment' => [], 'drafted' => [], 'lost' => []];

		foreach($purchaseCheck['rows'] as $row) {
			$rowsByGroup[$row['group']][] = $row;
		}

		$h = '<div class="stick-sm">';
			$h .= '<table class="tr-even tr-hover vat-width-100 util-table-stack util-list-cards">';

				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th>'.s("Fournisseur").'</th>';
						$h .= '<th>'.s("Date du droit à déduction").'</th>';
						$h .= '<th>'.s("Pourquoi cette date").'</th>';
						$h .= '<th class="text-end">'.s("HT (€)").'</th>';
						$h .= '<th class="text-end">'.s("TVA (€)").'</th>';
						$h .= '<th></th>';
					$h .= '</tr>';
				$h .= '</thead>';

				foreach($rowsByGroup as $group => $rows) {

					if($rows === []) {
						continue;
					}

					$vat = array_sum(array_column($rows, 'vat'));

					$lead = match($group) {
						'0059' => s("Cette déclaration rattrape {amount} de TVA qui n'a pas été déduite sur une période déjà déposée.", ['amount' => \util\TextUi::money($vat)]),
						'lost' => s("La TVA de {count} factures, {amount} au total, ne peut plus être déduite, le délai de déduction a pris fin le {date}.", ['count' => count($rows), 'amount' => \util\TextUi::money($vat), 'date' => \util\DateUi::numeric($purchaseCheck['lostDeadline'])]),
						default => NULL,
					};

					$hasTotal = in_array($group, ['0703', '0702', '0059'], TRUE);

					$h .= '<tbody class="tbody-group tbody-group-head tbody-group-fold'.($group === 'lost' ? '' : ' tbody-group-open').'">';
						$h .= '<tr class="tr-title">';
							$h .= '<td colspan="4">';
								$h .= '<a class="tbody-group-toggle" '.attr('onclick', 'this.closest("tbody").classList.toggle("tbody-group-open")').'>';
									$h .= encode($this->getGroupTitle($group, $cerfaType)).' '.\main\DesignUi::getCounter(count($rows));
									$h .= \main\DesignUi::getFoldChevron();
								$h .= '</a>';
								if($lead !== NULL) {
									$h .= '<div class="util-annotation">'.$lead.'</div>';
								}
							$h .= '</td>';
							$h .= '<td class="text-end">'.($hasTotal ? \util\TextUi::number($vat, 2) : '').'</td>';
							$h .= '<td></td>';
						$h .= '</tr>';
					$h .= '</tbody>';

					$h .= '<tbody class="tbody-group-sub">';
						foreach($rows as $row) {
							$h .= $this->getRow($eStructure, $row, $vatParameters);
						}
					$h .= '</tbody>';

				}

			$h .= '</table>';
		$h .= '</div>';

		return $h;

	}

	/** Le titre du groupe, repris du formulaire de la période : la CA3, ou la CA12 et la CA12A, dont les numéros de ligne diffèrent. */
	private function getGroupTitle(string $group, ?string $cerfaType): string {

		$isCa3 = ($cerfaType === NULL or $cerfaType === Declaration::CA3);

		return match($group) {
			'0703' => $isCa3 ? s("Ligne 19 · Biens constituant des immobilisations") : s("Ligne 17 · Biens constituant des immobilisations"),
			'0702' => $isCa3 ? s("Ligne 20 · Autres biens et services") : s("Ligne 18 · Autres biens et services"),
			'0059' => $isCa3 ? s("Ligne 21 · Autre TVA à déduire") : s("Ligne 20 · Omissions ou compléments de déductions"),
			'payment' => s("Reportées au règlement"),
			'drafted' => s("Comptées par une autre déclaration"),
			'lost' => s("Ne sont plus déductibles"),
		};

	}

	private function getRow(\structure\Structure $eStructure, array $row, array $vatParameters): string {

		$eInvoicing = $row['eInvoicing'];
		$isCreditNote = $eInvoicing->isIncomingFlow();

		$document = $isCreditNote
			? s("Avoir {number} du {date}", ['number' => $this->getInvoicingLink($eInvoicing), 'date' => \util\DateUi::numeric($eInvoicing['date'])])
			: s("Facture {number} du {date}", ['number' => $this->getInvoicingLink($eInvoicing), 'date' => \util\DateUi::numeric($eInvoicing['date'])]);

		$h = '<tr class="tr-sub">';

			$h .= '<td class="util-list-subject">';
				$h .= encode($eInvoicing['seller']['name']);
				$h .= '<div class="util-annotation">'.$document.'</div>';
				if($row['group'] === '0059' and $row['eDeclarationOmitted']->notEmpty()) {
					$h .= '<div class="util-annotation">'.s("Non déduite sur la période du {from} au {to}", ['from' => \util\DateUi::numeric($row['eDeclarationOmitted']['from']), 'to' => \util\DateUi::numeric($row['eDeclarationOmitted']['to'])]).'</div>';
				}
				if($row['group'] === 'drafted') {
					$h .= '<div class="util-annotation">'.$this->getDrafted($row, $vatParameters).'</div>';
				}
				if(($row['creditNoteLimit'] ?? NULL) !== NULL) {
					$h .= '<div class="util-annotation">'.$this->getCreditNoteLimit($row).'</div>';
				}
			$h .= '</td>';

			$h .= '<td data-label="'.s("Date du droit à déduction").'">'.($row['group'] === 'payment' ? s("Au règlement") : \util\DateUi::numeric($row['rightDate'])).'</td>';
			$h .= '<td data-label="'.s("Pourquoi cette date").'">'.(($row['reason'] === DeclarationPurchaseLib::POSTPONED_RIGHT_FROM) ? s("Droit à déduction né avant 2026") : self::p('rightOrigin')->values[$row['rightOrigin']]).'</td>';
			$h .= '<td class="text-end" data-label="'.s("HT (€)").'">'.\util\TextUi::number($row['amountExcludingVat'], 2).'</td>';
			$h .= '<td class="text-end t-highlight" data-label="'.s("TVA (€)").'">'.\util\TextUi::number($row['vat'], 2).'</td>';

			$h .= '<td class="td-min-content text-end util-table-stack-action">';
				if($row['editable']) {
					$h .= $this->getGear($eStructure, $eInvoicing, $vatParameters, $row['supplierMarkable']);
				}
			$h .= '</td>';

		$h .= '</tr>';

		return $h;

	}

	/**
	 * La déclaration qui compte la facture : un brouillon d'une période précédente, à marquer déposé s'il l'est ; un
	 * brouillon d'une période suivante, enregistré le premier ; une déclaration suivante déposée, qui l'a rattrapée.
	 */
	private function getDrafted(array $row, array $vatParameters): string {

		$eDeclaration = $row['eDeclarationDrafted'];
		$period = ['from' => \util\DateUi::numeric($eDeclaration['from']), 'to' => \util\DateUi::numeric($eDeclaration['to'])];

		if($row['reason'] === DeclarationPurchaseLib::COUNTED_BY_DEPOSIT) {
			return s("La TVA de cette facture a déjà été déduite par la déclaration du {from} au {to}.", $period);
		}

		if($eDeclaration['from'] < $vatParameters['from']) {
			return s("La TVA de cette facture est comptée par la déclaration du {from} au {to}, qui n'est pas marquée comme déposée. Si vous l'avez déposée, indiquez-le sur cette déclaration par « J'ai déclaré sur le site des impôts ». Pour déduire cette TVA ici, réinitialisez cette autre déclaration, puis enregistrez celle que vous consultez.", $period);
		}

		return s("La TVA de cette facture est déjà comptée par la déclaration du {from} au {to}. Pour la déduire ici, réinitialisez cette autre déclaration, puis enregistrez celle que vous consultez.", $period);

	}

	/** Ce que la limite écarte de la taxe d'un avoir, et ce qui la fixe (`DeclarationPurchaseLib::getCreditNoteLimit()`). */
	private function getCreditNoteLimit(array $row): string {

		$limit = $row['creditNoteLimit'];
		$beyond = abs($row['vatBeyondDeduction']);

		$values = [
			'number' => encode($limit['eInvoicingCited']['number']),
			'creditNote' => \util\TextUi::money(round(abs($row['vat']) + $beyond, 2)),
			'withdrawn' => \util\TextUi::money(abs($row['vat'])),
			'deducted' => \util\TextUi::money($limit['deducted']),
			'others' => \util\TextUi::money($limit['withdrawn']),
			'beyond' => \util\TextUi::money($beyond),
		];

		$h = s("Cet avoir porte {creditNote} de TVA. La déclaration en retire {withdrawn} de votre TVA déductible.", $values).' ';

		$h .= ($limit['withdrawn'] === 0.0)
			? s("La facture {number} qu'il rectifie ne vous a fait déduire que {deducted} avant son règlement.", $values)
			: s("La facture {number} qu'il rectifie vous a fait déduire {deducted} avant son règlement, et ses autres avoirs en ont déjà retiré {others}.", $values);

		$h .= ' '.s("Les {beyond} restants seront retirés quand le fournisseur vous remboursera cet avoir.", $values);

		if($limit['beyond']) {
			$h .= ' '.s("Le total de la TVA des avoirs reçus pour cette facture est supérieur au montant de TVA de la facture. Vérifiez que le même avoir n'est pas enregistré deux fois et que la facture indiquée sur cet avoir est la bonne.");
		}

		return $h;

	}

	private function getInvoicingLink(\invoicing\Invoicing $eInvoicing): string {

		return '<a href="'.\invoicing\InvoicingUi::url($eInvoicing).'">'.encode($eInvoicing['number']).'</a>';

	}

	/**
	 * La roue d'une facture : la période, le règlement, et le retour à la règle quand un choix est posé. Pour une facture
	 * de biens d'un fournisseur pas encore marqué, la marque de la TVA sur les encaissements, qui ne se retire que sur la
	 * fiche du tiers (`DeclarationPurchaseLib::isSupplierMarkable()`).
	 */
	private function getGear(\structure\Structure $eStructure, \invoicing\Invoicing $eInvoicing, array $vatParameters, bool $supplierMarkable): string {

		$choices = [
			\invoicing\Invoicing::PERIOD => s("Déduire sur cette période"),
			\invoicing\Invoicing::PAYMENT => s("Déduire au règlement"),
		];

		if($eInvoicing['vatDeductionChoice'] !== NULL) {
			$choices[''] = s("Annuler ce choix");
		}

		$items = '';

		foreach($choices as $choice => $label) {
			$items .= $this->getChoiceLink($eStructure, $eInvoicing, $vatParameters, (string)$choice, 'dropdown-item'.($choice === $eInvoicing['vatDeductionChoice'] ? ' selected' : ''), $label);
		}

		if($supplierMarkable) {
			$items .= '<div class="dropdown-divider"></div>';
			$items .= '<a data-ajax="'.\structure\StructureUi::urlConnected('/thirdParty/:doUpdateSupplierVatOnPayment', $eStructure).'" post-id="'.$eInvoicing['seller']['id'].'" post-has-supplier-vat-on-payment="1" class="dropdown-item" '.attr('data-confirm', s("La TVA des factures de biens de {supplier} sera déduite à leur règlement, sauf si une facture indique une autre date. Voulez-vous continuer ?", ['supplier' => $eInvoicing['seller']['name']])).'>'.s("Toujours déduire au règlement pour ce fournisseur").'</a>';
		}

		return \main\DesignUi::getGear($items, s("Facture {number}", ['number' => encode($eInvoicing['number'])]), 'btn-sm');

	}

	private function getChoiceLink(\structure\Structure $eStructure, \invoicing\Invoicing $eInvoicing, array $vatParameters, string $choice, string $class, string $label): string {

		return '<a data-ajax="'.\structure\StructureUi::urlConnected('/vat/doUpdateDeductionChoice', $eStructure).'" post-from="'.$vatParameters['from'].'" post-to="'.$vatParameters['to'].'" post-invoicing="'.$eInvoicing['id'].'" post-vat-deduction-choice="'.$choice.'" class="'.$class.'">'.$label.'</a>';

	}

	/** Écran 4 : une opération écrite à la main qui ressemble à une facture déduite sur la période. */
	private function getSimilar(\structure\Structure $eStructure, array $similar, array $vatParameters): string {

		$h = '<div class="util-block-todo vat-width-100">';
			$h .= '<h4>'.s("Un achat saisi à la main ressemble à une facture déduite").'</h4>';
			$h .= '<p>'.s("Si la saisie du {date} et la facture {number}, de même fournisseur et de même montant TTC, sont le même achat, sa TVA est comptée deux fois sur cette période.", ['date' => \util\DateUi::numeric($similar['date']), 'number' => encode($similar['eInvoicing']['number'])]).'</p>';
			$h .= '<div>';
				if($similar['attachable']) {
					$h .= '<a href="'.\structure\StructureUi::urlConnected('/bank/reconciliation:accounted', $eStructure).'&cashflow='.$similar['eCashflow']['id'].'" class="btn btn-todo">'.s("Rattacher la saisie à la facture").'</a> ';
				}
				$h .= $this->getChoiceLink($eStructure, $similar['eInvoicing'], $vatParameters, \invoicing\Invoicing::PAYMENT, 'btn btn-outline-todo', s("Déduire la facture au règlement"));
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/** Écran 5 : une taxe déduite avant le règlement, puis comptée de nouveau par la saisie du règlement. */
	private function getTwice(array $twice, ?string $cerfaType, bool $isCashReceipts): string {

		$eInvoicing = $twice['eInvoicing'];
		$amount = \util\TextUi::money($twice['amount']);

		$periods = [
			'from' => \util\DateUi::numeric($twice['eDeclarationDeducting']['from']),
			'to' => \util\DateUi::numeric($twice['eDeclarationDeducting']['to']),
			'from2' => \util\DateUi::numeric($twice['eDeclarationCounting']['from']),
			'to2' => \util\DateUi::numeric($twice['eDeclarationCounting']['to']),
		];

		$comment = s("Facture {number} de {supplier}, TVA de {amount} déduite sur la déclaration du {from} au {to}, puis une seconde fois sur la déclaration du {from2} au {to2}, par la saisie de son règlement. Reversement de la seconde déduction, {amount}, soit {rate} de {ht} HT.", $periods + [
			'number' => $eInvoicing['number'],
			'supplier' => $eInvoicing['seller']['name'],
			'amount' => $amount,
			'rate' => \util\TextUi::pc($twice['vatRate']),
			'ht' => \util\TextUi::money(($twice['vatRate'] > 0.0) ? $twice['amount'] * 100 / $twice['vatRate'] : 0.0),
		]);

		$h = '<div class="util-block-todo vat-width-100">';
			$h .= '<h4>'.s("TVA peut-être déduite deux fois").'</h4>';
			$h .= '<p>'.s("La TVA de la facture {number}, {amount}, a été déduite sur la déclaration du {from} au {to}, avant son règlement. Le règlement saisi le {date}, rattaché à la facture le {attached}, a aussi une ligne de TVA de {amount}, sur la période du {from2} au {to2}, dont la déclaration est déjà déposée.", $periods + [
				'number' => encode($eInvoicing['number']),
				'amount' => $amount,
				'date' => \util\DateUi::numeric($twice['paymentDate']),
				'attached' => \util\DateUi::numeric($twice['attached']),
			]).'</p>';
			$h .= '<p>'.($isCashReceipts
				? s("Si la TVA déductible de la déclaration du {from2} au {to2} comprend ce montant, la TVA de la facture a été déduite deux fois. Reversez ce montant sur la déclaration en cours, à la ligne ci-dessous.", $periods)
				: s("Si la TVA déductible de la déclaration du {from2} au {to2} comprend ce montant, la TVA de la facture a été déduite deux fois. Reversez ce montant sur la déclaration en cours, à la ligne ci-dessous, puis enregistrez l'écriture suivante.", $periods)).'</p>';

			$h .= '<table class="tr-even vat-width-100 util-table-stack util-list-cards">';
				$h .= '<thead><tr><th>'.s("Ligne de la déclaration").'</th><th class="text-end">'.s("Montant (€)").'</th><th>'.s("Commentaire à recopier").'</th></tr></thead>';
				$h .= '<tbody><tr>';
					$h .= '<td class="util-list-subject">'.(($cerfaType === NULL or $cerfaType === Declaration::CA3) ? s("Ligne 15 · TVA antérieurement déduite à reverser") : s("TVA antérieurement déduite à reverser")).'</td>';
					$h .= '<td class="text-end" data-label="'.s("Montant (€)").'">'.\util\TextUi::number($twice['amount'], 2).'</td>';
					$h .= '<td data-label="'.s("Commentaire à recopier").'">'.encode($comment).'</td>';
				$h .= '</tr></tbody>';
			$h .= '</table>';

			if($isCashReceipts === FALSE) {

				$label = ($twice['closedYear'] === NULL)
					? s("TVA de la facture {number} déduite deux fois, règlement rattaché le {attached}", ['number' => $eInvoicing['number'], 'attached' => \util\DateUi::numeric($twice['attached'])])
					: s("TVA de la facture {number} déduite deux fois, règlement rattaché le {attached}, exercice {year}", ['number' => $eInvoicing['number'], 'attached' => \util\DateUi::numeric($twice['attached']), 'year' => $twice['closedYear']]);

				$h .= $this->getEntry($twice['entryDate'], $label, $twice['amount'], [
					[\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS, VatUi::getTranslations(\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS), TRUE],
					[\account\AccountSetting::VAT_DEDUCTED_TO_REVERSE_CLASS, VatUi::getTranslations(\account\AccountSetting::VAT_DEDUCTED_TO_REVERSE_CLASS), FALSE],
				]);

			}

		$h .= '</div>';

		return $h;

	}

	/** Écran 6 : la taxe déjà déduite que la saisie du règlement a mise en charge. */
	private function getCharged(array $charged): string {

		$eInvoicing = $charged['eInvoicing'];
		$eOperationCharge = $charged['eOperationCharge'];

		$label = ($charged['closedYear'] === NULL)
			? s("TVA de la facture {number} réglée le {date}", ['number' => $eInvoicing['number'], 'date' => \util\DateUi::numeric($charged['paymentDate'])])
			: s("TVA de la facture {number} réglée le {date}, exercice {year}", ['number' => $eInvoicing['number'], 'date' => \util\DateUi::numeric($charged['paymentDate']), 'year' => $charged['closedYear']]);

		$h = '<div class="util-block-todo vat-width-100">';
			$h .= '<h4>'.s("TVA comptée en charge sur une facture déjà déduite").'</h4>';
			$h .= '<p>'.s("La saisie du {date}, rattachée à la facture {number}, met en charge {amount} de TVA déjà déduite sur la période du {from} au {to}, à retirer de la charge par l'écriture suivante.", [
				'date' => \util\DateUi::numeric($charged['paymentDate']),
				'number' => encode($eInvoicing['number']),
				'amount' => \util\TextUi::money($charged['amount']),
				'from' => \util\DateUi::numeric($charged['eDeclarationDeducting']['from']),
				'to' => \util\DateUi::numeric($charged['eDeclarationDeducting']['to']),
			]).'</p>';

			$h .= $this->getEntry($charged['entryDate'], $label, $charged['amount'], [
				[\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS, VatUi::getTranslations(\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS), TRUE],
				[trim($eOperationCharge['accountLabel'], '0'), $eOperationCharge['account']['description'], FALSE],
			]);

		$h .= '</div>';

		return $h;

	}

	/**
	 * L'écriture qu'un signal propose, que la structure passe elle-même : une ligne au débit, une au crédit, du même montant.
	 *
	 * @param list<array{0: string, 1: string, 2: bool}> $lines Le compte, son nom, et s'il est au débit
	 */
	private function getEntry(string $date, string $label, float $amount, array $lines): string {

		$h = '<table class="tr-even vat-width-100 util-table-stack util-list-cards">';
			$h .= '<thead><tr>';
				$h .= '<th>'.s("Date").'</th>';
				$h .= '<th>'.s("Compte").'</th>';
				$h .= '<th>'.s("Libellé").'</th>';
				$h .= '<th class="text-end">'.s("Débit (€)").'</th>';
				$h .= '<th class="text-end">'.s("Crédit (€)").'</th>';
			$h .= '</tr></thead>';
			$h .= '<tbody>';
				foreach($lines as [$account, $name, $isDebit]) {
					$h .= '<tr>';
						$h .= '<td data-label="'.s("Date").'">'.\util\DateUi::numeric($date).'</td>';
						$h .= '<td class="util-list-subject"><span class="badge badge-reference">'.encode($account).'</span> '.encode($name).'</td>';
						$h .= '<td data-label="'.s("Libellé").'">'.encode($label).'</td>';
						$h .= '<td class="text-end" data-label="'.s("Débit (€)").'">'.($isDebit ? \util\TextUi::number($amount, 2) : '').'</td>';
						$h .= '<td class="text-end" data-label="'.s("Crédit (€)").'">'.($isDebit ? '' : \util\TextUi::number($amount, 2)).'</td>';
					$h .= '</tr>';
				}
			$h .= '</tbody>';
		$h .= '</table>';

		return $h;

	}

	public static function p(string $property): \PropertyDescriber {

		$d = DeclarationPurchase::model()->describer($property, [
			'rightOrigin' => s("Pourquoi cette date"),
			'rightDate' => s("Date du droit à déduction"),
		]);

		switch($property) {

			case 'rightOrigin':
				$d->values = [
					DeclarationPurchase::VAT_DUE_DATE => s("Date de TVA indiquée sur la facture"),
					DeclarationPurchase::VAT_DUE_DATE_CODE => s("Livraison indiquée sur la facture"),
					DeclarationPurchase::BUSINESS_PROCESS => s("Cadre de facturation indiqué sur la facture"),
					DeclarationPurchase::LINE_NATURE => s("Ni date ni cadre de facturation sur la facture"),
					DeclarationPurchase::USER => s("Votre choix"),
					// Une origine que la règle rend sans jamais la tracer (DeclarationPurchaseLib::SUPPLIER_ON_PAYMENT)
					DeclarationPurchaseLib::SUPPLIER_ON_PAYMENT => s("Fournisseur à la TVA sur les encaissements"),
				];
				break;

		}

		return $d;

	}

}
?>
