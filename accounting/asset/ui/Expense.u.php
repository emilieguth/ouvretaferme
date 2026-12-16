<?php
namespace asset;

class ExpenseUi {

	public function __construct() {
		\Asset::css('asset', 'asset.css');
	}

	public function getCreateMenuEntry(Asset $eAsset): string {

		return '<a href="'.\structure\StructureUi::urlConnected('/asset/expense:create').'&asset='.$eAsset['id'].'" class="dropdown-item">'.s("Imputer un frais").'</a>';

	}

	/** Le coût de l'exercice consulté, dans le résumé de la fiche, sous la valeur nette (Q2 = B, F-10). */
	public function getCostPresentation(array $cost, \financialYear\FinancialYear $eFinancialYear): string {

		$h = '<dt>'.s("Coût de l'exercice {value}", \financialYear\FinancialYearUi::getYear($eFinancialYear)).'</dt>';
		$h .= '<dd>';
			$h .= '<b>'.\util\TextUi::money($cost['total']).'</b>';
			$h .= '<div class="util-annotation">'.s("dont {expenses} de frais et {amortization} de dotation", [
				'expenses' => \util\TextUi::money($cost['expenses']),
				'amortization' => \util\TextUi::money($cost['amortization']),
			]).'</div>';
		$h .= '</dd>';

		return $h;

	}

	/** Ce que la ligne d'un frais porte sur d'autres biens, sans le reste (planche 23, décidé le 18/10). */
	public static function getShared(\Collection $cExpense, string $class): string {

		$h = '';

		foreach($cExpense as $eExpense) {
			$h .= '<div class="'.$class.'">'.s("{value} imputés à {asset}", ['value' => \util\TextUi::money($eExpense['amount']), 'asset' => encode($eExpense['asset']['description'])]).'</div>';
		}

		return $h;

	}

	/**
	 * L'onglet « Frais » : par exercice, un groupe repliable par compte qui porte son total, puis le total des
	 * frais. Le coût n'y est pas, il est dans le résumé (Q2 = B).
	 */
	public function getList(Asset $eAsset, array $exercises): string {

		$h = '';

		foreach($exercises as $exercise) {

			$eFinancialYear = $exercise['eFinancialYear'];

			$h .= \main\DesignUi::getTitle('h3', s("Exercice {value}", \financialYear\FinancialYearUi::getYear($eFinancialYear)).($eFinancialYear->isClosed() ? ' '.\Asset::icon('lock-fill') : ''), class: 'mt-2');

			$h .= '<div class="stick-xs">';
				$h .= '<table class="tbody-even asset-expense-table">';

					$h .= '<colgroup>';
						$h .= '<col class="asset-expense-date">';
						$h .= '<col>';
						$h .= '<col class="asset-expense-third hide-sm-down">';
						$h .= '<col class="asset-expense-proof hide-md-down">';
						$h .= '<col class="asset-expense-amount">';
						$h .= '<col class="asset-expense-actions">';
					$h .= '</colgroup>';

					$h .= '<thead>';
						$h .= '<tr>';
							$h .= '<th>'.s("Date").'</th>';
							$h .= '<th>'.s("Libellé").'</th>';
							$h .= '<th class="hide-sm-down">'.s("Tiers").'</th>';
							$h .= '<th class="hide-md-down">'.s("Justificatif").'</th>';
							$h .= '<th class="text-end">'.s("Montant").'</th>';
							$h .= '<th></th>';
						$h .= '</tr>';
					$h .= '</thead>';

					foreach($exercise['accounts'] as $account) {

						$h .= '<tbody class="tbody-group tbody-group-head tbody-group-fold'.($account['isOpen'] ? ' tbody-group-open' : '').'">';
							$h .= '<tr class="tr-title">';
								$h .= '<td colspan="2">';
									$h .= '<a class="tbody-group-toggle" '.attr('onclick', 'this.closest("tbody").classList.toggle("tbody-group-open")').'>';
										$h .= encode($account['accountLabel'].' '.$account['eAccount']['description']);
										$h .= ' '.\main\DesignUi::getCounter($account['cExpense']->count());
										$h .= \main\DesignUi::getFoldChevron();
									$h .= '</a>';
								$h .= '</td>';
								$h .= self::getHiddenCells();
								$h .= '<td class="text-end">'.\util\TextUi::money($account['total']).'</td>';
								$h .= '<td></td>';
							$h .= '</tr>';
						$h .= '</tbody>';

						$h .= '<tbody class="tbody-group-sub">';
							foreach($account['cExpense'] as $eExpense) {
								$h .= $this->getLine($eAsset, $eExpense);
							}
						$h .= '</tbody>';

					}

					$h .= '<tbody>';
						$h .= '<tr class="tr-bold">';
							$h .= '<td colspan="2">'.s("Total frais exercice {value}", \financialYear\FinancialYearUi::getYear($eFinancialYear)).'</td>';
							$h .= self::getHiddenCells();
							$h .= '<td class="text-end">'.\util\TextUi::money($exercise['total']).'</td>';
							$h .= '<td></td>';
						$h .= '</tr>';
					$h .= '</tbody>';

				$h .= '</table>';
			$h .= '</div>';

		}

		return $h;

	}

	/** Les colonnes que le petit écran cache restent des cellules à part, pour que les montants tombent sous leur en-tête à toute largeur. */
	private static function getHiddenCells(): string {
		return '<td class="hide-sm-down"></td><td class="hide-md-down"></td>';
	}

	private function getLine(Asset $eAsset, Expense $eExpense): string {

		$eOperation = $eExpense['operation'];

		$eExpense->setQuickAttribute('structure', \structure\Structure::getConnected()['id']);
		$eExpense->setQuickAttribute('property', 'amount');

		$h = '<tr class="tr-sub">';
			$h .= '<td>'.\util\DateUi::numeric($eOperation['date']).'</td>';
			$h .= '<td>';
				$h .= encode($eOperation['description']);
				$h .= self::getShared($eExpense['cExpenseOther'], 'color-muted');
			$h .= '</td>';
			$h .= '<td class="hide-sm-down">'.($eOperation['thirdParty']->empty() ? \util\TextUi::none() : encode($eOperation['thirdParty']['name'])).'</td>';
			$h .= '<td class="hide-md-down">'.($eAsset['canProof'] ? new \proof\ProofUi()->getOperationTags($eOperation, FALSE) : '').'</td>';
			$h .= '<td class="text-end">'.$eExpense->quick('amount', \util\TextUi::money($eExpense['amount'])).'</td>';
			$h .= '<td class="td-min-content">'.$this->getActions($eExpense).'</td>';
		$h .= '</tr>';

		return $h;

	}

	private function getActions(Expense $eExpense): string {

		$items = '<a href="'.\journal\OperationUi::url($eExpense['operation']).'" class="dropdown-item">'.s("Voir l'écriture").'</a>';
		if($eExpense->assertDelete()) {
			$items .= '<a data-ajax="'.\structure\StructureUi::urlConnected('/asset/expense:doDelete').'" post-id="'.$eExpense['id'].'" data-confirm="'.s("Retirer ce frais du bien ? L'écriture reste.").'" class="dropdown-item">'.s("Retirer").'</a>';
		}

		return \main\DesignUi::getGear($items);

	}

	/**
	 * Le panneau « Imputer un frais » (§ 4) : les lignes se choisissent par une autocomplétion à choix multiples,
	 * chacune arrive avec le montant entier de sa ligne, que l'on réduit pour partager (F-03).
	 */
	public function create(Expense $eExpense): \Panel {

		\Asset::js('asset', 'asset.js');
		\Asset::css('journal', 'operation.css');

		$eAsset = $eExpense['asset'];

		$form = new \util\FormUi();

		$dialogOpen = $form->openAjax(
			\structure\StructureUi::urlConnected('/asset/expense:doCreateCollection'),
			['id' => 'panel-asset-expense', 'class' => 'panel-dialog asset-expense-create']
		);

		$h = $form->hidden('asset', $eAsset);

		$h .= $form->dynamicGroup($eExpense, 'operation', function(\PropertyDescriber $d) {
			$d->label = s("Lignes de charge");
		});

		$footer = '<div class="operation-attach-validate">';

			$footer .= '<div class="operation-attach-amounts">';
				$footer .= '<div>';
					$footer .= '<div class="util-annotation">'.s("Sélectionné").'</div>';
					$footer .= '<div class="operation-attach-amount" data-asset-expense-total>'.\util\TextUi::money(0).'</div>';
				$footer .= '</div>';
			$footer .= '</div>';

			$footer .= $form->submit(s("Imputer le frais"), [
				'data-asset-expense-submit' => '',
				'data-label-one' => s("Imputer le frais"),
				'data-label-several' => s("Imputer {count} frais", ['count' => '{count}']),
			]);

		$footer .= '</div>';

		return new \Panel(
			id: 'panel-asset-expense',
			title: s("Imputer un frais"),
			subTitle: encode($eAsset['description']),
			body: $h,
			footer: $footer,
			dialogOpen: $dialogOpen,
			dialogClose: $form->close(),
		);

	}

	/**
	 * Une ligne de charge proposée au panneau. Son champ « Imputé » voyage avec elle, désactivé tant qu'elle est
	 * dans la liste des résultats, qui vit dans le formulaire : `AssetExpense` l'active quand la ligne est choisie.
	 */
	public static function getOperationAutocomplete(\journal\Operation $eOperation): array {

		$eFinancialYear = $eOperation['financialYear'];

		$label = ($eOperation['thirdParty']->empty() ? '' : $eOperation['thirdParty']['name'].' · ').$eOperation['description'];

		$itemHtml = '<div class="asset-expense-operation">';
			$itemHtml .= '<div>'.encode($label).'</div>';
			$itemHtml .= '<div class="util-annotation color-muted">'.\util\DateUi::numeric($eOperation['date']).' · '.encode($eOperation['accountLabel']).' · '.\util\TextUi::money($eOperation->getExpenseAmount()).'</div>';
			if($eFinancialYear->isClosed()) {
				$itemHtml .= '<div class="util-annotation color-muted">'.s("Exercice {value}, clôturé", \financialYear\FinancialYearUi::getYear($eFinancialYear)).'</div>';
			}
			$itemHtml .= self::getShared($eOperation['cExpense'], 'util-annotation color-muted');
		$itemHtml .= '</div>';

		$form = new \util\FormUi();

		$itemHtml .= '<div class="asset-expense-imputed" data-wrapper="amount['.$eOperation['id'].']">';
			$itemHtml .= $form->dynamicField(new Expense(['amount' => $eOperation['expenseRemaining']]), 'amount', function(\PropertyDescriber $d) use($eOperation) {
				$d->name = 'amount['.$eOperation['id'].']';
				$d->attributes['disabled'] = 'disabled';
				$d->attributes['data-asset-expense-amount'] = '';
			});
		$itemHtml .= '</div>';

		return [
			'value' => $eOperation['id'],
			'itemHtml' => $itemHtml,
			'itemText' => $label,
		];

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Expense::model()->describer($property, [
			'asset' => s("Immobilisation"),
			'operation' => s("Écriture"),
			'amount' => s("Imputé"),
		]);

		switch($property) {

			case 'asset' :
				$d->placeholder = s("Commencez à saisir l'immobilisation...");
				new AssetUi()->query($d, \structure\Structure::getConnected(), action: 'expense');
				break;

			case 'operation' :
				$d->field = 'autocomplete';
				$d->multiple = TRUE;
				$d->prepend = \Asset::icon('search');
				$d->placeholder = s("Libellé, tiers, compte, date ou montant");
				$d->autocompleteUrl = \structure\StructureUi::urlConnected('/asset/expense:query');
				$d->autocompleteBody = fn(\util\FormUi $form, Expense $e) => ['asset' => $e['asset']['id']];
				$d->autocompleteKeepQuery = TRUE;
				$d->autocompleteResults = fn(\journal\Operation $e) => self::getOperationAutocomplete($e);
				$d->attributes['data-asset-expense'] = '';
				break;

			case 'amount' :
				$d->unit = s("€");
				break;

		}

		return $d;

	}

}
?>
