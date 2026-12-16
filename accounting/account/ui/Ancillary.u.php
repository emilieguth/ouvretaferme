<?php
namespace account;

/**
 * Les pages du déplacement vers un sous-compte de l'activité annexe (4B de la planche du bout 1) et de son
 * annulation. Tout ce qui se compte ou se somme arrive préparé par la page (`ancillary.p.php`).
 */
class AncillaryUi {

	public function __construct() {

		\Asset::js('account', 'account.js');

	}

	/**
	 * Le cachet muet de l'activité annexe, au bout du titre d'un écran ou du libellé qui en parle. Tous les cachets de
	 * l'annexe passent par ici, pour tomber ensemble à son ouverture. `$margin` est faux dans un titre en flex, dont
	 * l'écart sépare déjà le cachet.
	 */
	public static function getBetaStamp(bool $margin = TRUE): string {

		if(AccountSetting::IS_ANCILLARY_ACTIVE) {
			return '';
		}

		return '<span class="util-stamp'.($margin ? ' ml-1' : '').'">'.s("Bêta").'</span>';

	}

	public function getMoveTitle(Account $eAccount, array $movable): string {

		$arguments = ['parent' => encode($movable['eAccountParent']['class']), 'class' => encode($eAccount['class'])];

		if($movable['isSwitch']) {
			return s("Basculer les produits du {parent} vers le {class}", $arguments);
		}

		if($movable['nOperationMovable'] === 0) {
			return s("Déplacer les ventes du {parent} vers le {class}", $arguments);
		}

		return s("Déplacer les écritures du {parent} vers le {class}", $arguments);

	}

	/**
	 * Le message en tête du panneau rouvert juste après un changement de catégorie (F3 de la recette 2,
	 * décision du 06/10/2026). Il porte le seul lien vers le déplacement de cette ouverture : le lien
	 * du champ « Activité annexe » s'efface pendant ce temps, pour ne pas montrer deux fois le même libellé.
	 */
	public function getMoveNotice(Account $eAccount, array $movable): string {

		$arguments = ['parent' => encode($movable['eAccountParent']['class'])];

		if($movable['isSwitch']) {
			$help = s("Si vous souhaitez basculer vers ce compte les produits vendus sur le {parent} qui relèvent de l'activité annexe, faites-le sur la page du déplacement.", $arguments);
		} else if($movable['nOperationMovable'] === 0) {
			$help = s("Si vous souhaitez déplacer sur ce compte les ventes du {parent} qui concernent l'activité annexe, faites-le sur la page du déplacement.", $arguments);
		} else {
			$help = s("Si vous souhaitez déplacer sur ce compte les écritures du {parent} qui concernent l'activité annexe, faites-le sur la page du déplacement.", $arguments);
		}

		$h = '<div class="util-block-info">';
			$h .= '<div class="util-block-info-text">';
				$h .= '<div class="util-block-info-title">'.s("Vous avez modifié le {value}.", encode($eAccount['class'])).self::getBetaStamp().'</div>';
				$h .= '<div class="util-block-info-help">'.$help.'</div>';
			$h .= '</div>';
			$h .= '<div class="util-block-info-actions">';
				$h .= '<a href="'.\structure\StructureUi::urlConnected('/account/ancillary:move').'&id='.$eAccount['id'].'" class="btn btn-outline-primary">'.$this->getMoveTitle($eAccount, $movable).'</a>';
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	public function move(Account $eAccount, array $movable): string {

		$eAccountParent = $movable['eAccountParent'];
		$main = AccountUi::getMainActivity($eAccount['financialYear']);

		$arguments = [
			'parent' => encode($eAccountParent['class']),
			'class' => encode($eAccount['class']),
		];

		$nOperationLocked = $movable['nOperationLocked'];
		$nCashLocked = $movable['nCashLocked'];
		$nProduct = $movable['nProductMovable'];
		$nProductLocked = $movable['nProductLocked'];

		$consequences = [];

		if($movable['nOperationMovable'] > 0) {
			$consequences[] = [
				'icon' => 'journal-text',
				'text' => $this->getWeighLine(
					'operation',
					fn(int $number, array $values) => p(
						"<b>{value} écriture {years}</b> passera du {parent} vers le {class}, pour {money}.",
						"<b>{value} écritures {years}</b> passeront du {parent} vers le {class}, pour {money}.",
						$number,
						$arguments + $values
					),
					s("Aucune écriture ne passera du {parent} vers le {class}.", $arguments),
					$movable['nOperationMovable'],
					['years' => $this->getFinancialYears($movable['cFinancialYearOperation']), 'money' => \util\TextUi::money($movable['amountOperation'])],
					$movable['cFinancialYear']
				),
			];
		}

		if($movable['nCashMovable'] > 0) {
			$consequences[] = [
				'icon' => 'journal-text',
				'text' => $this->getWeighLine(
					'cash',
					fn(int $number, array $values) => p(
						"<b>{value} ligne du cahier de caisse {years}</b> passera du {parent} vers le {class}, pour {money}.",
						"<b>{value} lignes du cahier de caisse {years}</b> passeront du {parent} vers le {class}, pour {money}.",
						$number,
						$arguments + $values
					),
					s("Aucune ligne du cahier de caisse ne passera du {parent} vers le {class}.", $arguments),
					$movable['nCashMovable'],
					['years' => $this->getFinancialYears($movable['cFinancialYearCash']), 'money' => \util\TextUi::money($movable['amountCash'])],
					$movable['cFinancialYear']
				),
			];
		}

		if($nProduct > 0) {
			$consequences[] = [
				'icon' => 'basket',
				'text' => $this->getWeighLine(
					'product',
					fn(int $number, array $values) => p("<b>{value} produit</b> sera vendu sur le {class}.", "<b>{value} produits</b> seront vendus sur le {class}.", $number, $arguments + $values),
					s("Aucun produit ne sera vendu sur le {class}.", $arguments),
					$nProduct
				),
			];
		}

		if($nOperationLocked > 0) {
			$consequences[] = [
				'icon' => 'lock-fill',
				'alert' => TRUE,
				'text' => p(
					"<b>{value} écriture</b> reste sur le {parent}, dans l'{main}{reason}",
					"<b>{value} écritures</b> restent sur le {parent}, dans l'{main}{reason}",
					$nOperationLocked,
					$arguments + ['main' => $main, 'reason' => $this->getRefusalReason($movable['refusal'], $nOperationLocked)]
				),
			];
		}

		if($nCashLocked > 0) {
			$consequences[] = [
				'icon' => 'lock-fill',
				'alert' => TRUE,
				'text' => p(
					"<b>{value} ligne du cahier de caisse</b> reste sur le {parent}, avec ses écritures.",
					"<b>{value} lignes du cahier de caisse</b> restent sur le {parent}, avec leurs écritures.",
					$nCashLocked,
					$arguments
				),
			];
		}

		if($nProductLocked > 0) {
			$consequences[] = [
				'icon' => 'lock-fill',
				'alert' => TRUE,
				'text' => p(
					"<b>{value} produit</b> reste vendu sur le {parent}, car au réel le plan comptable agricole n'admet les ventes de produits finis que sur les comptes de 7011 à 7014, pas sur le {class}.",
					"<b>{value} produits</b> restent vendus sur le {parent}, car au réel le plan comptable agricole n'admet les ventes de produits finis que sur les comptes de 7011 à 7014, pas sur le {class}.",
					$nProductLocked,
					$arguments
				),
			];
		}

		$undo = $this->getUndo($eAccount, $movable);

		if($movable['nOperationMovable'] > 0) {
			$undo .= ' '.s("Une écriture validée, changée de compte ou d'un exercice clos d'ici là ne reviendra pas sur le {parent}.", $arguments);
		}

		if($movable['nCashMovable'] > 0) {
			$undo .= ' '.s("Une ligne du cahier de caisse passée en comptabilité, changée de compte ou d'un exercice clos d'ici là ne reviendra pas sur le {parent}.", $arguments);
		}

		$consequences[] = [
			'icon' => 'arrow-counterclockwise',
			'text' => $undo,
		];

		$rest = [];

		if($movable['nOperationMovable'] > 0) {
			$rest[] = s("Montant, date, TVA, tiers, pièce et rapprochement bancaire ne changent pas.");
		} else if($movable['nCashMovable'] > 0) {
			$rest[] = s("Montant, date et TVA ne changent pas.");
		}

		if($nProduct > 0) {
			$rest[] = s("Les ventes déjà faites gardent leur compte.");
		}

		$form = new \util\FormUi();

		$h = $form->openAjax(\structure\StructureUi::urlConnected('/account/ancillary:doMove'), ['data-ancillary-move' => '']);

			$h .= $form->hidden('id', $eAccount);

			$h .= \main\DesignUi::getWeigh(
				'info',
				'arrow-left-right',
				NULL,
				s("Le {class} {description} est dans l'activité annexe, {category}.", $arguments + [
					'description' => '<b>'.encode($eAccount['description']).'</b>',
					'category' => mb_strtolower(AccountUi::p('incomeCategory')->values[$eAccount['incomeCategory']]),
				]),
				$consequences,
				$rest,
				TRUE
			);

			// Le bouton suit la pesée, qui résume tout : sous une centaine de lignes, il finirait loin du titre
			$h .= '<div class="mb-2">'.$form->submit($this->getMoveButton($movable), $this->getMoveButtonTexts($movable)).'</div>';

			if($movable['cProduct']->notEmpty()) {
				$h .= '<h3 class="mt-2">'.s("Produits").' '.\main\DesignUi::getCounter($movable['cProduct']->count()).'</h3>';
				$h .= $this->getProducts($movable['cProduct'], $movable['nProductMovable']);
			}

			if($movable['cOperation']->notEmpty()) {

				$h .= '<h3 class="mt-2">'.s("Écritures du {parent}", $arguments).' '.\main\DesignUi::getCounter($movable['cOperation']->count()).'</h3>';

				if($movable['nOperationMovable'] > 0) {
					$h .= $this->getOperationGroups($movable['operationGroups'], $movable['refusal'] === NULL);
				} else {
					$h .= $this->getOperationsFixed($movable['cOperation'], 'refusal', $movable['refusal'] === NULL);
				}

			}

			if($movable['cCash']->notEmpty()) {
				$h .= '<h3 class="mt-2">'.s("Lignes du cahier de caisse").' '.\main\DesignUi::getCounter($movable['cCash']->count()).'</h3>';
				$h .= $this->getCashGroups($movable['cashGroups'], $eAccountParent);
			}

		$h .= $form->close();

		return $h;

	}

	private function getMoveButton(array $movable): string {

		$nProduct = $movable['nProductMovable'];

		$parts = [];

		if($movable['nOperationMovable'] > 0) {
			$parts[] = p("{value} écriture", "{value} écritures", $movable['nOperationMovable']);
		}

		if($movable['nCashMovable'] > 0) {
			$parts[] = p("{value} ligne du cahier de caisse", "{value} lignes du cahier de caisse", $movable['nCashMovable']);
		}

		if($nProduct > 0) {
			$parts[] = p("{value} produit", "{value} produits", $nProduct);
		}

		$list = $this->enumerate($parts);

		if($movable['isSwitch']) {
			return s("Basculer {list}", ['list' => $list]);
		}

		return s("Déplacer {list}", ['list' => $list]);

	}

	/**
	 * L'annulation ne s'offre que par la carte du plan comptable de l'exercice du sous-compte, tant qu'il est ouvert :
	 * c'est cet exercice que la promesse nomme, et non ceux de ce qui part.
	 */
	private function getUndo(Account $eAccount, array $movable): string {

		$year = \financialYear\FinancialYearUi::getYear($eAccount['financialYear']);

		if($movable['isSwitch']) {
			return s("Vous pourrez annuler cette bascule depuis le plan comptable de l'exercice {value}, tant qu'il est ouvert.", $year);
		}

		return s("Vous pourrez annuler ce déplacement depuis le plan comptable de l'exercice {value}, tant qu'il est ouvert.", $year);

	}

	/**
	 * Les morceaux du libellé du bouton, que `Account.updateMoveButton()` recompose quand la sélection change :
	 * le serveur ne rend le libellé que pour tout ce qui est coché à l'ouverture. Le verbe est celui de la page,
	 * fixé au chargement par `isSwitch` comme le titre et la promesse : décocher les écritures d'un déplacement
	 * n'en fait pas une bascule, et sans rien de coché le bouton se désactive en gardant ce verbe.
	 */
	private function getMoveButtonTexts(array $movable): array {

		if($movable['isSwitch']) {
			$empty = s("Basculer");
			$verb = s("Basculer {list}", ['list' => '{list}']);
		} else {
			$empty = s("Déplacer");
			$verb = s("Déplacer {list}", ['list' => '{list}']);
		}

		return [
			'data-move-button' => '',
			'data-verb' => $verb,
			'data-empty' => $empty,
			'data-and' => s("{list} et {last}", ['list' => '{list}', 'last' => '{last}']),
			'data-operation-singular' => s("{value} écriture", ['value' => '{value}']),
			'data-operation-plural' => s("{value} écritures", ['value' => '{value}']),
			'data-cash-singular' => s("{value} ligne du cahier de caisse", ['value' => '{value}']),
			'data-cash-plural' => s("{value} lignes du cahier de caisse", ['value' => '{value}']),
			'data-product-singular' => s("{value} produit", ['value' => '{value}']),
			'data-product-plural' => s("{value} produits", ['value' => '{value}']),
		];

	}

	private function enumerate(array $parts): string {

		$last = array_pop($parts);

		if($parts === []) {
			return $last;
		}

		return s("{list} et {last}", ['list' => implode(', ', $parts), 'last' => $last]);

	}

	/**
	 * Une ligne de la pesée que `Account.updateMoveWeigh()` recompose quand la sélection change, sur les mêmes
	 * phrases qu'au chargement : `$text` rend la phrase pour un nombre, et rend aussi les gabarits quand on lui
	 * passe un nombre qui choisit le singulier ou le pluriel avec des valeurs en accolades. Les exercices se
	 * nomment dans l'ordre de `$cFinancialYear`, celui de la phrase rendue au chargement. Sans rien de coché, la
	 * ligne reste en place et dit `$zero`, au registre neutre `util-weigh-same` qui ne change que des couleurs :
	 * la pesée garde sa hauteur et la case ne bouge pas sous le pointeur.
	 */
	private function getWeighLine(string $type, \Closure $text, string $zero, int $number, array $values = [], \Collection $cFinancialYear = new \Collection()): string {

		$placeholders = ['value' => '{value}'];

		if($values !== []) {
			$placeholders += ['years' => '{years}', 'money' => '{money}'];
		}

		$h = '<span '.attr('data-move-weigh', $type).' '.attr('data-singular', $text(1, $placeholders)).' '.attr('data-plural', $text(2, $placeholders)).' '.attr('data-zero', $zero);

		if($values !== []) {
			$h .= ' '.attr('data-years', json_encode($cFinancialYear->makeArray(fn($eFinancialYear) => \financialYear\FinancialYearUi::getYear($eFinancialYear))));
			$h .= ' '.attr('data-year-singular', s("de l'exercice {value}", ['value' => '{value}']));
			$h .= ' '.attr('data-year-plural', s("des exercices {value}", ['value' => '{value}']));
		}

		$h .= '>'.$text($number, $values).'</span>';

		return $h;

	}

	/**
	 * La fin de la phrase des écritures qui restent, qui dit leur raison quand elles la partagent toutes.
	 */
	private function getRefusalReason(?string $refusal, int $number): string {

		return match($refusal) {
			NULL => '.',
			'validated' => p(", car elle est validée.", ", car elles sont validées.", $number),
			'closing' => p(", car elle a été écrite par la clôture.", ", car elles ont été écrites par la clôture.", $number),
			'asset' => p(", car elle est liée à une immobilisation.", ", car elles sont liées à une immobilisation.", $number),
			'lettered' => p(", car elle est lettrée.", ", car elles sont lettrées.", $number),
			'cash' => p(", car une autre écriture de sa ligne du cahier de caisse est verrouillée.", ", car une autre écriture de leur ligne du cahier de caisse est verrouillée.", $number),
		};

	}

	private function getGapReason(?string $gap, ?string $refusal, \Collection $cFinancialYearClosed, int $number): string {

		return match($gap) {
			NULL => '.',
			AncillaryMoveLib::GAP_CLOSED => $this->getClosedReason($cFinancialYearClosed, $number),
			AncillaryMoveLib::GAP_CHANGED => p(", car elle a changé de compte depuis le déplacement.", ", car elles ont changé de compte depuis le déplacement.", $number),
			AncillaryMoveLib::GAP_LOCKED => $this->getRefusalReason($refusal, $number),
		};

	}

	private function getClosedReason(\Collection $cFinancialYearClosed, int $number): string {

		$years = $this->getFinancialYears($cFinancialYearClosed);

		if($cFinancialYearClosed->count() === 1) {
			return p(", car elle est {years}, qui est clos.", ", car elles sont {years}, qui est clos.", $number, ['years' => $years]);
		}

		return s(", car elles sont {years}, qui sont clos.", ['years' => $years]);

	}

	private function getFinancialYears(\Collection $cFinancialYear): string {

		$years = $cFinancialYear->makeArray(fn($eFinancialYear) => \financialYear\FinancialYearUi::getYear($eFinancialYear));

		if(count($years) === 1) {
			return s("de l'exercice {value}", $years[0]);
		}

		return s("des exercices {value}", $this->enumerate($years));

	}

	private function getProducts(\Collection $cProduct, int $nProductMovable): string {

		$form = new \util\FormUi();

		// Les produits listés sont tous sur le compte parent : une colonne de compte répéterait le même numéro
		$h = '<table class="tr-even">';
			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th class="td-checkbox">';
						if($nProductMovable > 0) {
							$h .= '<label>'.$form->inputCheckbox(NULL, '1', ['checked' => TRUE, 'oninput' => 'Account.toggleAll(this)']).'</label>';
						}
					$h .= '</th>';
					$h .= '<th>'.s("Produit").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';
			$h .= '<tbody>';

				foreach($cProduct as $eProduct) {

					$h .= '<tr'.($eProduct['refusal'] !== NULL ? ' class="tr-disabled"' : '').'>';
						$h .= '<td class="td-checkbox">';
							if($eProduct['refusal'] === NULL) {
								$h .= '<label>'.$form->inputCheckbox('products[]', $eProduct, ['checked' => TRUE]).'</label>';
							}
						$h .= '</td>';
						$h .= '<td>';
							$h .= encode($eProduct['name']);
							if($eProduct['refusal'] !== NULL) {
								$h .= '<div class="util-annotation">'.\Asset::icon('lock-fill').' '.s("au réel, les ventes de produits finis ne vont que sur les comptes de 7011 à 7014").'</div>';
							} else if($eProduct['status'] === \product\Product::INACTIVE) {
								$h .= '<div class="util-annotation">'.s("Produit désactivé").'</div>';
							}
						$h .= '</td>';
					$h .= '</tr>';

				}

			$h .= '</tbody>';
		$h .= '</table>';

		return $h;

	}

	private function getOperationGroups(array $groups, bool $annotate): string {

		$form = new \util\FormUi();

		$h = '<table class="tbody-even">';

			$h .= '<thead class="thead-sticky">';
				$h .= '<tr>';
					$h .= '<th class="td-checkbox"><label>'.$form->inputCheckbox(NULL, '1', ['checked' => TRUE, 'oninput' => 'Account.toggleAll(this)']).'</label></th>';
					$h .= '<th>'.s("Date").'</th>';
					$h .= '<th>'.s("Pièce").'</th>';
					$h .= '<th class="text-end">'.s("Montant").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			foreach($groups as $month => $group) {

				$isLocked = ($group['nMovable'] === 0);

				$h .= '<tbody class="tbody-group tbody-group-head">';
					$h .= '<tr class="tr-title">';
						$h .= '<td class="td-checkbox"><label>'.$this->getGroupCheckbox($form, $isLocked, 'operations[]').'</label></td>';
						$h .= '<td colspan="2">'.ucfirst(\util\DateUi::getMonthName((int)mb_substr($month, 5, 2))).' '.mb_substr($month, 0, 4).' '.\main\DesignUi::getCounter($group['cOperation']->count()).'</td>';
						$h .= '<td class="text-end">'.\util\TextUi::money($group['amount']).'</td>';
					$h .= '</tr>';
				$h .= '</tbody>';

				$h .= '<tbody class="tbody-group-sub">';

					foreach($group['cOperation'] as $eOperation) {

						$h .= '<tr class="tr-sub'.($eOperation['refusal'] !== NULL ? ' tr-disabled' : '').'">';
							$h .= '<td class="td-checkbox"><label>'.$form->inputCheckbox('operations[]', $eOperation, $this->getItemAttributes($eOperation['amountAccount'], $eOperation['financialYear']) + ['data-hash' => $eOperation['hash']] + $this->getItemState($eOperation['refusal'])).'</label></td>';
							$h .= '<td class="td-min-content">'.\util\DateUi::numeric($eOperation['date'], \util\DateUi::DATE).'</td>';
							$h .= '<td>';
								$h .= $this->getOperationDocument($eOperation);
								if($annotate and $eOperation['refusal'] !== NULL) {
									$h .= '<div class="util-annotation">'.\Asset::icon('lock-fill').' '.$this->getRefusal($eOperation).'</div>';
								}
							$h .= '</td>';
							$h .= '<td class="text-end">'.\util\TextUi::money($eOperation['amount']).'</td>';
						$h .= '</tr>';

					}

				$h .= '</tbody>';

			}

		$h .= '</table>';

		return $h;

	}

	/**
	 * Des écritures qu'on ne choisit pas : du texte, sans case, une valeur figée n'étant jamais un contrôle désactivé.
	 */
	private function getOperationsFixed(\Collection $cOperation, string $reasonProperty, bool $annotate): string {

		$h = '<table class="tr-even">';
			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Date").'</th>';
					$h .= '<th>'.s("Pièce").'</th>';
					$h .= '<th class="text-end">'.s("Montant").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';
			$h .= '<tbody>';

				foreach($cOperation as $eOperation) {

					$reason = ($reasonProperty === 'refusal') ? $this->getRefusal($eOperation) : $this->getGap($eOperation);

					$h .= '<tr>';
						$h .= '<td class="td-min-content">'.\util\DateUi::numeric($eOperation['date'], \util\DateUi::DATE).'</td>';
						$h .= '<td>';
							$h .= $this->getOperationDocument($eOperation);
							if($annotate and $reason !== NULL) {
								$h .= '<div class="util-annotation">'.\Asset::icon('lock-fill').' '.$reason.'</div>';
							}
						$h .= '</td>';
						$h .= '<td class="text-end">'.\util\TextUi::money($eOperation['amount']).'</td>';
					$h .= '</tr>';

				}

			$h .= '</tbody>';
		$h .= '</table>';

		return $h;

	}

	private function getOperationDocument(\journal\Operation $eOperation): string {
		return encode($eOperation['document'] ?? $eOperation['description']);
	}

	private function getRefusal(\journal\Operation $eOperation): ?string {

		return match($eOperation['refusal']) {
			'validated' => s("écriture validée, n°{value}", $eOperation['number']),
			'closing' => s("écrite par la clôture"),
			'asset' => s("liée à une immobilisation"),
			'lettered' => s("écriture lettrée"),
			'cash' => s("une autre écriture de sa ligne du cahier de caisse est verrouillée"),
			NULL => NULL,
		};

	}

	private function getGap(\journal\Operation $eOperation): string {

		return match($eOperation['gap']) {
			AncillaryMoveLib::GAP_CLOSED => s("exercice {value} clos", \financialYear\FinancialYearUi::getYear($eOperation['financialYear'])),
			AncillaryMoveLib::GAP_LOCKED => $this->getRefusal($eOperation),
			AncillaryMoveLib::GAP_CHANGED => s("écriture changée de compte depuis le déplacement"),
		};

	}

	/**
	 * Ce que `Account.updateMoveWeigh()` somme et nomme pour une écriture ou une ligne cochée.
	 */
	private function getItemAttributes(float $amount, \financialYear\FinancialYear $eFinancialYear): array {

		return [
			'data-amount' => $amount,
			'data-financial-year' => \financialYear\FinancialYearUi::getYear($eFinancialYear),
		];

	}

	private function getItemState(?string $refusal): array {

		return ($refusal === NULL) ? ['checked' => TRUE] : ['disabled' => TRUE];

	}

	private function getGroupCheckbox(\util\FormUi $form, bool $isLocked, string $name): string {

		return $form->inputCheckbox(NULL, '1', [
			'checked' => ($isLocked === FALSE),
			'disabled' => $isLocked ? TRUE : NULL,
			'oninput' => 'Account.toggleGroup(this, "'.$name.'")',
		]);

	}

	private function getCashGroups(array $groups, Account $eAccountParent): string {

		$form = new \util\FormUi();

		$h = '<div class="stick-xs util-overflow-xs">';

			$h .= '<table class="tbody-even">';

				$h .= '<thead class="thead-sticky">';
					$h .= '<tr>';
						$h .= '<th class="td-checkbox"><label>'.$form->inputCheckbox(NULL, '1', ['checked' => TRUE, 'oninput' => 'Account.toggleAll(this)']).'</label></th>';
						$h .= '<th>'.s("Date").'</th>';
						$h .= '<th>'.s("Libellé").'</th>';
						$h .= '<th>'.s("Référence").'</th>';
						$h .= '<th class="text-end">'.s("Montant").'</th>';
					$h .= '</tr>';
				$h .= '</thead>';

				foreach($groups as $group) {

					$isLocked = ($group['nMovable'] === 0);

					$h .= '<tbody class="tbody-group tbody-group-head">';
						$h .= '<tr class="tr-title">';
							$h .= '<td class="td-checkbox"><label>'.$this->getGroupCheckbox($form, $isLocked, 'cashes[]').'</label></td>';
							$h .= '<td colspan="3">'.s("Exercice {value}", \financialYear\FinancialYearUi::getYear($group['eFinancialYear'])).' '.\main\DesignUi::getCounter($group['cCash']->count()).'</td>';
							$h .= '<td class="text-end">'.\util\TextUi::money($group['amount']).'</td>';
						$h .= '</tr>';
					$h .= '</tbody>';

					$h .= '<tbody class="tbody-group-sub">';

						foreach($group['cCash'] as $eCash) {

							$h .= '<tr class="tr-sub'.($eCash['refusal'] !== NULL ? ' tr-disabled' : '').'" '.($eCash['followsOperations'] ? attrs(['data-follows-hash' => $eCash['accountingHash']] + $this->getItemAttributes($eCash['amountAccount'], $group['eFinancialYear'])) : '').'>';
								$h .= '<td class="td-checkbox">';
									if($eCash['followsOperations'] === FALSE) {
										$h .= '<label>'.$form->inputCheckbox('cashes[]', $eCash, $this->getItemAttributes($eCash['amountAccount'], $group['eFinancialYear']) + $this->getItemState($eCash['refusal'])).'</label>';
									}
								$h .= '</td>';
								$h .= '<td>'.\util\DateUi::numeric($eCash['date'], \util\DateUi::DATE).'</td>';
								$h .= '<td>'.($eCash['description'] ? encode($eCash['description']) : \cash\CashUi::getText($eCash['source'], $eCash['type'], date: $eCash['date'])).'</td>';
								$h .= '<td>';
									$h .= '<a class="btn btn-outline-primary btn-xs" href="'.\cash\CashUi::getUrl($eCash).'">'.s("Opération n°{value}", $eCash['position']).'</a>';
									if($eCash['refusal'] !== NULL) {
										$h .= '<div class="util-annotation">'.\Asset::icon('lock-fill').' '.s("une de ses écritures reste sur le {value}", encode($eAccountParent['class'])).'</div>';
									} else if($eCash['followsOperations']) {
										$h .= '<div class="util-annotation">'.s("Déjà en comptabilité, elle part avec ses écritures. Si l'une d'elles est décochée, la ligne et toutes ses écritures restent sur le {value}.", encode($eAccountParent['class'])).'</div>';
									}
								$h .= '</td>';
								$h .= '<td class="text-end">'.\util\TextUi::money($eCash['amountAccount']).'</td>';
							$h .= '</tr>';

						}

					$h .= '</tbody>';

				}

			$h .= '</table>';

		$h .= '</div>';

		return $h;

	}

	public function getCancelTitle(AncillaryMove $eAncillaryMove): string {

		return s("Annuler le déplacement du {parent} vers le {class}", [
			'parent' => encode($eAncillaryMove['parentClass']),
			'class' => encode($eAncillaryMove['account']['class']),
		]);

	}

	public function cancel(AncillaryMove $eAncillaryMove, array $cancellable): string {

		$arguments = [
			'parent' => encode($eAncillaryMove['parentClass']),
			'class' => encode($eAncillaryMove['account']['class']),
		];

		$nOperation = $cancellable['cOperation']->count();
		$nCash = $cancellable['cCash']->count();
		$nProduct = $cancellable['cProduct']->count();
		$nOperationStaying = $cancellable['cOperationStaying']->count();

		$consequences = [];

		if($nOperation > 0) {
			$consequences[] = [
				'icon' => 'journal-text',
				'text' => p("<b>{value} écriture</b> reviendra sur le {parent}, pour {money}.", "<b>{value} écritures</b> reviendront sur le {parent}, pour {money}.", $nOperation, $arguments + ['money' => \util\TextUi::money($cancellable['amountOperation'])]),
			];
		}

		if($nCash > 0) {
			$consequences[] = [
				'icon' => 'journal-text',
				'text' => p("<b>{value} ligne du cahier de caisse</b> reviendra sur le {parent}.", "<b>{value} lignes du cahier de caisse</b> reviendront sur le {parent}.", $nCash, $arguments),
			];
		}

		if($nProduct > 0) {
			$consequences[] = [
				'icon' => 'basket',
				'text' => p("<b>{value} produit</b> sera de nouveau vendu sur le {parent}.", "<b>{value} produits</b> seront de nouveau vendus sur le {parent}.", $nProduct, $arguments),
			];
		}

		if($nOperationStaying > 0) {
			$consequences[] = [
				'icon' => 'lock-fill',
				'alert' => TRUE,
				'text' => p(
					"<b>{value} écriture</b> ne revient pas sur le {parent}{reason}",
					"<b>{value} écritures</b> ne reviennent pas sur le {parent}{reason}",
					$nOperationStaying,
					$arguments + ['reason' => $this->getGapReason($cancellable['gap'], $cancellable['refusal'], $cancellable['cFinancialYearClosed'], $nOperationStaying)]
				),
			];
		}

		if($cancellable['nCashStaying'] > 0) {
			$consequences[] = [
				'icon' => 'lock-fill',
				'alert' => TRUE,
				'text' => p("<b>{value} ligne du cahier de caisse</b> ne revient pas sur le {parent}.", "<b>{value} lignes du cahier de caisse</b> ne reviennent pas sur le {parent}.", $cancellable['nCashStaying'], $arguments),
			];
		}

		if($cancellable['nProductStaying'] > 0) {
			$consequences[] = [
				'icon' => 'lock-fill',
				'alert' => TRUE,
				'text' => p("<b>{value} produit</b> ne revient pas sur le {parent}, car il a changé depuis le déplacement.", "<b>{value} produits</b> ne reviennent pas sur le {parent}, car ils ont changé depuis le déplacement.", $cancellable['nProductStaying'], $arguments),
			];
		}

		if($cancellable['nProductRefused'] > 0) {
			$consequences[] = [
				'icon' => 'lock-fill',
				'alert' => TRUE,
				'text' => p("<b>{value} produit</b> reste vendu sur le {class}, car au réel le plan comptable agricole n'admet les ventes de produits finis que sur les comptes de 7011 à 7014, pas sur le {parent}.", "<b>{value} produits</b> restent vendus sur le {class}, car au réel le plan comptable agricole n'admet les ventes de produits finis que sur les comptes de 7011 à 7014, pas sur le {parent}.", $cancellable['nProductRefused'], $arguments),
			];
		}

		if($cancellable['nProductCashReceipts'] > 0) {
			$consequences[] = [
				'icon' => 'lock-fill',
				'alert' => TRUE,
				'text' => p("<b>{value} produit</b> reste vendu sur le {class}, car au livre des recettes un produit ne porte pas de numéro de compte.", "<b>{value} produits</b> restent vendus sur le {class}, car au livre des recettes un produit ne porte pas de numéro de compte.", $cancellable['nProductCashReceipts'], $arguments),
			];
		}

		if($cancellable['nOperationDeleted'] > 0) {
			$consequences[] = [
				'icon' => 'lock-fill',
				'alert' => TRUE,
				'text' => p("<b>{value} écriture</b> a été supprimée depuis le déplacement.", "<b>{value} écritures</b> ont été supprimées depuis le déplacement.", $cancellable['nOperationDeleted']),
			];
		}

		$form = new \util\FormUi();

		$h = $form->openAjax(\structure\StructureUi::urlConnected('/account/ancillary:doCancel'));

			$h .= $form->hidden('id', $eAncillaryMove);

			$h .= \main\DesignUi::getWeigh(
				'info',
				'arrow-counterclockwise',
				NULL,
				s("Le {date}, {list} sont passés du {parent} vers le {class}.", $arguments + [
					'date' => \util\DateUi::numeric($eAncillaryMove['createdAt'], \util\DateUi::DATE),
					'list' => $this->getMovedList($eAncillaryMove),
				]),
				$consequences,
				[
					s("Le {class} reste dans l'activité annexe.", $arguments),
					s("Montant, date, TVA, tiers, pièce et rapprochement bancaire ne changent pas."),
				],
				NULL
			);

			$h .= '<div class="mb-2">'.$form->submit($this->getCancelButton($nOperation, $nCash, $nProduct)).'</div>';

			if($nOperationStaying > 0) {
				$h .= '<h3 class="mt-2">'.s("Écritures qui ne reviennent pas sur le {parent}", $arguments).' '.\main\DesignUi::getCounter($nOperationStaying).'</h3>';
				$h .= $this->getOperationsFixed($cancellable['cOperationStaying'], 'gap', $cancellable['gap'] === NULL);
			}

		$h .= $form->close();

		return $h;

	}

	private function getMovedList(AncillaryMove $eAncillaryMove): string {

		$parts = [];

		if($eAncillaryMove['operations'] !== []) {
			$parts[] = p("{value} écriture", "{value} écritures", count($eAncillaryMove['operations']));
		}

		if($eAncillaryMove['cashes'] !== []) {
			$parts[] = p("{value} ligne du cahier de caisse", "{value} lignes du cahier de caisse", count($eAncillaryMove['cashes']));
		}

		if($eAncillaryMove['products'] !== []) {
			$parts[] = p("{value} produit", "{value} produits", count($eAncillaryMove['products']));
		}

		return $this->enumerate($parts);

	}

	private function getCancelButton(int $nOperation, int $nCash, int $nProduct): string {

		$parts = [];

		if($nOperation > 0) {
			$parts[] = p("{value} écriture", "{value} écritures", $nOperation);
		}

		if($nCash > 0) {
			$parts[] = p("{value} ligne du cahier de caisse", "{value} lignes du cahier de caisse", $nCash);
		}

		if($nProduct > 0) {
			$parts[] = p("{value} produit", "{value} produits", $nProduct);
		}

		if($parts === []) {
			return s("Annuler le déplacement");
		}

		return s("Annuler le déplacement de {list}", ['list' => $this->enumerate($parts)]);

	}

	/**
	 * La carte au-dessus du plan comptable, une par déplacement qu'on peut encore annuler (x5 de la planche).
	 */
	public function getMoves(\Collection $cAncillaryMove): string {

		if($cAncillaryMove->empty()) {
			return '';
		}

		$h = '<div class="util-cards mb-2">';

			foreach($cAncillaryMove as $eAncillaryMove) {

				$title = s("{list} déplacés du {parent} vers le {class}", [
					'list' => $this->getMovedList($eAncillaryMove),
					'parent' => encode($eAncillaryMove['parentClass']),
					'class' => encode($eAncillaryMove['account']['class']),
				]);

				$content = '<p>'.s("Vous avez fait ce déplacement le {date} et pouvez l'annuler tant que l'exercice {year} est ouvert.", [
					'date' => \util\DateUi::numeric($eAncillaryMove['createdAt'], \util\DateUi::DATE),
					'year' => \financialYear\FinancialYearUi::getYear($eAncillaryMove['account']['financialYear']),
				]).'</p>';
				$content .= '<a href="'.\structure\StructureUi::urlConnected('/account/ancillary:cancel').'&id='.$eAncillaryMove['id'].'" class="btn btn-outline-primary">'.\Asset::icon('arrow-counterclockwise').' '.s("Annuler le déplacement").'</a>';

				$h .= \main\DesignUi::getAccentCard('success', NULL, $title, $content, grid: FALSE, aside: self::getBetaStamp());

			}

		$h .= '</div>';

		return $h;

	}

}
?>
