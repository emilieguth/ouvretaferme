<?php
namespace bank;

class ReconciliationUi {

	public function __construct() {
		\Asset::js('bank', 'reconciliation.js');
	}

	private function getCounterpartField(\util\FormUi $form, \structure\Structure $eStructure, string $label): string {

		['query' => $query, 'results' => $results] = $form->autocomplete(
			'customerOrThirdparty',
			\structure\StructureUi::urlConnected('/bank/reconciliation:query', $eStructure),
			[],
			NULL,
			[],
			FALSE,
			FALSE,
			[
				'placeholder' => s("Tapez un nom de client ou de tiers"),
			],
		);

		return $form->group(
			$label,
			$form->inputGroup(
				$form->addon(\Asset::icon('person-bounding-box')).
				$query
			).$results
		);

	}

	public static function getAutocompleteCustomer(\selling\Customer $eCustomer): array {

		\Asset::css('bank', 'reconciliation.css');

		$item = '<div class="reconciliation-autocomplete-item">';
			$item .= '<span class="badge badge-reference">'.encode($eCustomer['number'] ?? '').'</span>';
			$item .= '<div>';
				$item .= encode($eCustomer->getName());
				$item .= '<br/><small class="color-muted">'.$eCustomer->getTextCategory(short: TRUE).'</small>';
			$item .= '</div>';
		$item .= '</div>';

		return [
			'value' => 'customer-'.$eCustomer['id'],
			'itemHtml' => $item,
			'itemText' => $eCustomer->getName(),
		];

	}

	public static function getAutocompleteThirdParty(\thirdParty\ThirdParty $eThirdParty): array {

		\Asset::css('bank', 'reconciliation.css');

		$item = '<div class="reconciliation-autocomplete-item">';
			$item .= '<span class="badge badge-reference">'.$eThirdParty['id'].'</span>';
			$item .= '<div>';
				$item .= encode($eThirdParty['name']);
				$item .= '<br/><small class="color-muted">'.s("Tiers").'</small>';
			$item .= '</div>';
		$item .= '</div>';

		return [
			'value' => 'thirdParty-'.$eThirdParty['id'],
			'itemHtml' => $item,
			'itemText' => $eThirdParty['name'],
		];

	}

	public function reconciliate(
		\structure\Structure $eStructure, Reconciliation $eReconciliation,
		\selling\Customer $eCustomer, \thirdParty\ThirdParty $eThirdParty,
		\Collection $cElement, \Collection $cElementCreditNote,
		bool $customerAutoDetected, bool $thirdPartyAutoDetected,
		\Collection $cPaymentMethod,
		bool $isByAmount, float $amountMissing, float $gapMax, float $paymentMax,
		array $checked, \payment\Method $eMethodFilter, \payment\Payment $ePaymentPending, bool $isReopened,
		\selling\Sale|\selling\Invoice|\invoicing\Invoicing|\payment\Payment $eElementChecked = new \payment\Payment(),
		?string $origin = NULL, ?string $month = NULL
	): \Panel {

		$form = new \util\FormUi();
		$eCashflow = $eReconciliation['cashflow'];
		$footer = NULL;

		// Changer de contrepartie rouvre le panneau : l'origine repart avec, sinon le rapprochement ne
		// saurait plus où rendre l'utilisateur.
		$url = \structure\StructureUi::urlConnected('/bank/reconciliation:create').'&cashflow='.$eCashflow['id'];

		if($origin !== NULL) {
			$url .= '&'.http_build_query(['origin' => $origin, 'month' => $month]);
		}

		$change = $url.'&customer=0';

		// Choisir un moyen recharge le panneau sur la même contrepartie. Celle que la page a trouvée
		// seule, par le libellé ou par un rapprochement précédent de l'opération, ne voyage pas : la page
		// la retrouve de la même façon, et la mention qui le dit reste juste.
		if($ePaymentPending->notEmpty()) {
			$reload = $url.'&payment='.$ePaymentPending['id'];
		} else if($customerAutoDetected or $thirdPartyAutoDetected or $isReopened) {
			$reload = $url;
		} else if($eCustomer->notEmpty()) {
			$reload = $url.'&customer='.$eCustomer['id'];
		} else if($eThirdParty->notEmpty()) {
			$reload = $url.'&thirdParty='.$eThirdParty['id'];
		} else {
			$reload = $change;
		}

		// Le bouton loge dans le pied du panneau, hors du formulaire : la recherche par client est un
		// second formulaire du corps, que le premier ne peut pas contenir
		$h = $form->openAjax('/bank/reconciliation:doCreate', ['id' => 'reconciliation-create']);

			$h .= $form->hidden('structure', $eStructure['id']);
			$h .= $form->hidden('cashflow', $eCashflow['id']);
			$h .= $form->hidden('origin', $origin);
			$h .= $form->hidden('month', $month);

			if($eCustomer->notEmpty()) {

				$h .= $form->hidden('customer', $eCustomer['id']);
				$client = encode($eCustomer->getName());

				$client .= '<a href="'.$change.'" class="btn btn-sm btn-outline-primary ml-1 form-info-ancestor">';
					$client .= s("Changer");
				$client .= '</a>';

				if($customerAutoDetected) {
					$client .= \util\FormUi::info(s("Le client a été détecté automatiquement."));
				}

				$h .= $form->group(
					s("Client"),
					$client,
				);

			}

			if($eThirdParty->notEmpty()) {

				$h .= $form->hidden('thirdParty', $eThirdParty['id']);
				$thirdParty = encode($eThirdParty->getName());

				$thirdParty .= '<a href="'.$change.'" class="btn btn-sm btn-outline-primary ml-1 form-info-ancestor">';
					$thirdParty .= s("Changer");
				$thirdParty .= '</a>';

				if($thirdPartyAutoDetected) {
					$thirdParty .= \util\FormUi::info(s("Le tiers a été détecté automatiquement."));
				}

				$h .= $form->group(
					s("Tiers"),
					$thirdParty,
				);

			}

			// Le champ reste quand le moyen choisi ne laisse rien : c'est par lui qu'on revient à « Tous »
			if($cElement->notEmpty() or $eReconciliation['paymentMethod']->notEmpty()) {

				$h .= $form->dynamicGroup($eReconciliation, 'paymentMethod', function(\PropertyDescriber $d) use($cPaymentMethod, $reload) {
					$d->values = $cPaymentMethod->makeArray(fn($e) => ['value' => $e['id'], 'label' => $e['name']]);
					$d->placeholder = s("Tous");
					$d->attributes['data-url'] = $reload;
					$d->attributes['onchange'] = 'Reconciliation.filterMethod(this)';
				});

			}

			if($cElement->empty()) {

				$h .= '<div class="util-block-info mt-1">';

					// Sous un moyen choisi, la liste vide ne dit rien des règlements par un autre moyen
					if($eMethodFilter->notEmpty()) {

						$values = ['method' => encode($eMethodFilter['name'])];

						if($isByAmount) {
							$h .= s("Il n'y a pas de règlement par {method} ni de vente, de facture ou de facture électronique sans règlement de ce montant disponible pour un rapprochement bancaire.", $values);
						} else if($eCashflow['type'] === Cashflow::DEBIT and $eCustomer->notEmpty()) {
							$h .= s("Il n'y a pas de règlement par {method} ni d'avoir émis ou de facture électronique reçue sans règlement disponible pour un rapprochement bancaire pour ce client.", $values);
						} else if($eCashflow['type'] === Cashflow::DEBIT) {
							$h .= s("Il n'y a pas de règlement par {method} ni d'avoir émis ou de facture électronique reçue sans règlement disponible pour un rapprochement bancaire pour ce tiers.", $values);
						} else if($eCustomer->notEmpty()) {
							$h .= s("Il n'y a pas de règlement par {method} ni de vente, de facture ou de facture électronique sans règlement disponible pour un rapprochement bancaire pour ce client.", $values);
						} else {
							$h .= s("Il n'y a pas de règlement par {method} ni de vente, de facture ou de facture électronique sans règlement disponible pour un rapprochement bancaire pour ce tiers.", $values);
						}

					} else if($isByAmount) {

						if($gapMax > 0) {
							$h .= s("Aucun règlement, vente, facture ni facture électronique de {amount} à {gap} près n'a été trouvé sur les {months} mois entourant cette opération bancaire.", ['amount' => \util\TextUi::money($amountMissing), 'gap' => \util\TextUi::money($gapMax), 'months' => \cash\CashSetting::PARTNER_DELAY_RECONCILIATION]);
						} else {
							$h .= s("Aucun règlement, vente, facture ni facture électronique de {amount} n'a été trouvé sur les {months} mois entourant cette opération bancaire.", ['amount' => \util\TextUi::money($amountMissing), 'months' => \cash\CashSetting::PARTNER_DELAY_RECONCILIATION]);
						}

					} else if($eCashflow['type'] === Cashflow::DEBIT) {

						if(
							str_starts_with(GET('customerOrThirdparty'), 'thirdParty') or
							$eCustomer->notEmpty()
						) {

							$h .= s("Il n'y a pas d'avoir émis ni de facture électronique reçue disponible pour un rapprochement bancaire pour ce tiers.");

						} else if(
							str_starts_with(GET('customerOrThirdparty'), 'customer') or
							$eThirdParty->notEmpty()
						) {

							$h .= s("Il n'y a pas d'avoir émis ni de facture électronique reçue disponible pour un rapprochement bancaire pour ce client.");

						} else {

							$h .= s("Il n'y a pas d'avoir émis ni de facture électronique reçue disponible pour un rapprochement bancaire.");

						}


					} else {

						if(
							str_starts_with(GET('customerOrThirdparty'), 'thirdParty') or
							$eCustomer->notEmpty()
						) {

							$h .= s("Il n'y a pas de vente, de facture ni de facture électronique émise disponible pour un rapprochement bancaire pour ce tiers.");

						} else if(
							str_starts_with(GET('customerOrThirdparty'), 'customer') or
							$eThirdParty->notEmpty()
						) {

							$h .= s("Il n'y a pas de vente, de facture ni de facture électronique émise disponible pour un rapprochement bancaire pour ce client.");

						} else {

							$h .= s("Il n'y a pas de vente, de facture ni de facture électronique émise disponible pour un rapprochement bancaire.");

						}

					}

				$h .= '</div>';

			} else {

				$rows = '';

				foreach($cElement as $eElement) {
					$rows .= $this->getDocumentRow($form, $eCashflow, $eElement, $cElement, $checked, $eElementChecked, FALSE, $isByAmount ? $amountMissing : NULL);
				}

				$table = $this->getDocumentTable($rows);

				if($isByAmount and $cElement->count() >= BankSetting::RECONCILIATION_BY_AMOUNT_MAX) {
					$table .= '<div class="util-annotation">'.s("Seules les {value} propositions les plus proches du montant et de la date de l'opération bancaire sont affichées, cherchez par client ou par tiers pour trouver les autres.", BankSetting::RECONCILIATION_BY_AMOUNT_MAX).'</div>';
				}

				// Les tables sortent de la colonne des champs, qui laisserait sous les libellés une bande vide de toute leur hauteur
				$h .= '<h4 class="mt-2">'.s("Rapprocher avec").'</h4>';
				$h .= $table;

				if($cElementCreditNote->notEmpty()) {

					$rows = '';

					foreach($cElementCreditNote as $eElement) {
						$rows .= $this->getDocumentRow($form, $eCashflow, $eElement, $cElementCreditNote, [], $eElementChecked, TRUE, NULL);
					}

					$foot = '<tfoot class="hide">';
						$foot .= '<tr>';
							$foot .= '<td></td>';
							$foot .= '<td colspan="2">'.s("Total à déduire").'</td>';
							$foot .= '<td class="hide-md-down" colspan="2"></td>';
							$foot .= '<td class="text-end reconciliation-documents-total"></td>';
						$foot .= '</tr>';
					$foot .= '</tfoot>';

					$h .= '<div data-wrapper="creditNotes" data-reason-higher="'.encode(s("Supérieur à {value}", ['value' => '{value}'])).'" data-reason-equal="'.encode(s("Égal à {value}", ['value' => '{value}'])).'">';
						$h .= '<h4 class="mt-2">'.s("Avoirs à déduire").'</h4>';
						$h .= $this->getDocumentTable($rows, $foot);
					$h .= '</div>';

				}

				$h .= $form->dynamicGroup($eReconciliation, 'amount', function(\PropertyDescriber $d) use($eCashflow, $amountMissing, $gapMax, $paymentMax) {
					$d->default = $amountMissing;
					$d->attributes['min'] = 0;
					$d->attributes['max'] = $amountMissing;
					$d->attributes['step'] = 0.01;
					$d->attributes['data-cashflow-missing'] = $eCashflow->getReconciliationMissing();
					$d->attributes['data-cashflow-type'] = $eCashflow['type'];
					$d->attributes['data-gap-max'] = $gapMax;
					$d->attributes['data-payment-max'] = $paymentMax;
					$d->attributes['data-commission'] = $eCashflow->getCommission();
					$d->attributes['oninput'] = 'Reconciliation.updateBreakdown()';
				});

				$footer = '<div class="reconciliation-breakdown hide mb-1"'.
					' data-settled="'.encode(s("{number} soldée pour {total} : {amount} de cette opération et {deducted} d'avoir.", ['number' => '{number}', 'total' => '{total}', 'amount' => '{amount}', 'deducted' => '{deducted}'])).'"'.
					' data-partial="'.encode(s("{number} rapprochée pour {total} : {amount} de cette opération et {deducted} d'avoir. Il restera {left} à rapprocher.", ['number' => '{number}', 'total' => '{total}', 'amount' => '{amount}', 'deducted' => '{deducted}', 'left' => '<b>{left}</b>'])).'"'.
					' data-exact="'.encode(s("{number} rapprochée pour {amount}. L'opération bancaire est soldée.", ['number' => '{number}', 'amount' => '{amount}'])).'"'.
					' data-gap-automatic="'.encode(s("{number} rapprochée pour {amount}. Les {left} restants de l'opération bancaire seront gérés automatiquement, avec une écriture en {account}.", ['number' => '{number}', 'amount' => '{amount}', 'left' => '<b>{left}</b>', 'account' => $eCashflow['gapAccounts']['left']])).'"'.
					' data-gap-manual="'.encode(s("{number} rapprochée pour {amount}. Il restera {left} à rapprocher sur cette opération bancaire.", ['number' => '{number}', 'amount' => '{amount}', 'left' => '<b>{left}</b>'])).'"'.
					' data-commission="'.encode(s("{number} est soldée par {amount} de cette opération et {commission} de commission retenue sur le virement.", ['number' => '{number}', 'amount' => '{amount}', 'commission' => '{commission}'])).'"'.
					' data-commission-left="'.encode(s("{number} rapprochée pour {amount}. L'opération bancaire est soldée. Il restera {left} à rapprocher sur la vente. Le justificatif de sa commission le soldera, une fois rattaché à cette opération.", ['number' => '{number}', 'amount' => '{amount}', 'left' => '<b>{left}</b>'])).'"'.
					' data-overpaid="'.encode(s("{number} rapprochée pour {amount}. L'opération bancaire est soldée et il reste un trop-perçu de {left} que vous pourrez traiter depuis la fiche de la {link}.", ['number' => '{number}', 'amount' => '{amount}', 'left' => '<b>{left}</b>', 'link' => '{link}'])).'"'.
					' data-refund-sale="'.encode(s("{number} rapprochée pour {amount}. L'opération bancaire est soldée et le récapitulatif de la vente affichera « Rendu au client ».", ['number' => '{number}', 'amount' => '{amount}'])).'"'.
					' data-refund-invoice="'.encode(s("{number} rapprochée pour {amount}. L'opération bancaire est soldée et le récapitulatif de la facture affichera « Rendu au client ».", ['number' => '{number}', 'amount' => '{amount}'])).'"'.
					' data-refund-partial="'.encode(s("{number} rapprochée pour {amount}. L'opération bancaire est soldée et il restera {left} à rembourser au client.", ['number' => '{number}', 'amount' => '{amount}', 'left' => '<b>{left}</b>'])).'"'.
					' data-gap-over="'.encode(s("{number} rapprochée pour {amount}. L'opération bancaire est soldée, et les {left} d'écart avec le règlement seront gérés automatiquement, avec une écriture en {account}.", ['number' => '{number}', 'amount' => '{amount}', 'left' => '<b>{left}</b>', 'account' => $eCashflow['gapAccounts']['over']])).'"'.
				'></div>';

				// Le pied se peint après le corps : c'est lui qui lance le premier calcul, ses phrases n'existant pas avant
				$footer .= '<div class="reconciliation-documents-summary hide mb-1" onrender="Reconciliation.updateDocuments()"'.
					' data-exact="'.encode(s("{count} lignes rapprochées pour {total}. L'opération bancaire est soldée.", ['count' => '{count}', 'total' => '{total}'])).'"'.
					' data-gap-automatic="'.encode(s("{count} lignes rapprochées pour {total}. Les {left} restants de l'opération bancaire seront gérés automatiquement, avec une écriture en {account}.", ['count' => '{count}', 'total' => '{total}', 'left' => '<b>{left}</b>', 'account' => $eCashflow['gapAccounts']['left']])).'"'.
					' data-gap-manual="'.encode(s("{count} lignes rapprochées pour {total}. Il restera {left} à rapprocher sur cette opération bancaire.", ['count' => '{count}', 'total' => '{total}', 'left' => '<b>{left}</b>'])).'"'.
				'></div>';

				$confirm = s("Confirmez-vous ce rapprochement bancaire ?");

				$footer .= $form->submit(s("Rapprocher"), [
					'form' => 'reconciliation-create',
					'data-confirm' => $confirm,
					'data-confirm-alone' => $confirm,
					'data-confirm-one' => s("Confirmez-vous ce rapprochement bancaire ? Avoir soldé en même temps : {numbers}.", ['numbers' => '{numbers}']),
					'data-confirm-many' => s("Confirmez-vous ce rapprochement bancaire ? Avoirs soldés en même temps : {numbers}.", ['numbers' => '{numbers}']),
					'data-waiter' => s("Rapprochement en cours..."),
				]);

			}

		$h .= $form->close();

		$search = '';

		if($isByAmount) {

			$formSearch = new \util\FormUi();

			$search .= $formSearch->openAjax(\structure\StructureUi::urlConnected('/bank/reconciliation:create'), ['method' => 'get']);

				$search .= $formSearch->hidden('cashflow', $eCashflow);

				if($origin !== NULL) {
					$search .= $formSearch->hidden('origin', $origin);
					$search .= $formSearch->hidden('month', $month);
				}

				$search .= $this->getCounterpartField($formSearch, $eStructure, s("Client ou tiers"));

			$search .= $formSearch->close();

		}

		$body = new \bank\CashflowUi()->getCashflowHeader($eCashflow);

		if($isByAmount and $cElement->notEmpty()) {
			$body .= $form->cards([
				['title' => s("Rapprochements suggérés"), 'content' => $h],
				['title' => s("Rapprocher manuellement"), 'content' => $search],
			]);
		} else {
			$body .= $h.$search;
		}

		$title = s("Rapprocher une opération bancaire");

		if($eCashflow['reconciliationStatus'] === Cashflow::PARTIAL) {
			$title .= s(" avec {value} restant à rapprocher", \util\TextUi::money($amountMissing));
		}

		return new \Panel(
			id: 'panel-bank-reconciliation',
			title: $title,
			body: $body,
			footer: $footer,
			header: '<h1>'.$title.'</h1>',
		);

	}

	/**
	 * Le panneau d'une opération retourné : le règlement en tête, les opérations bancaires à cocher en
	 * dessous, chacune recevant sa part du règlement.
	 */
	public function reconciliatePayment(\structure\Structure $eStructure, \payment\Payment $ePayment, \Collection $cCashflow, float $gapMax, ?string $origin, ?string $month): \Panel {

		$form = new \util\FormUi();
		$footer = NULL;

		$h = $form->openAjax('/bank/reconciliation:doCreateForPayment', ['id' => 'reconciliation-create-payment']);

			$h .= $form->hidden('structure', $eStructure);
			$h .= $form->hidden('payment', $ePayment);
			$h .= $form->hidden('origin', $origin);
			$h .= $form->hidden('month', $month);

			if($cCashflow->empty()) {

				$h .= '<div class="util-block-info mt-1">';
					$h .= s("Aucune opération bancaire créditrice de {amount} ou moins n'a été trouvée sur les trente jours entourant ce règlement.", ['amount' => \util\TextUi::money($ePayment['amountIncludingVat'] + $gapMax)]);
				$h .= '</div>';

			} else {

				$rows = '';

				foreach($cCashflow as $eCashflow) {

					$rows .= '<tr>';

						$rows .= '<td class="td-min-content">';
							$rows .= \main\DesignUi::getCheckbox('label', $form->inputCheckbox('cashflow['.$eCashflow['id'].']', $eCashflow['id'], [
								'data-amount-left' => $eCashflow->getReconciliationMissing(),
								'data-payment-max' => $eCashflow->getReconciliationPaymentMax(),
								'onclick' => 'Reconciliation.updateCashflows();',
							]));
						$rows .= '</td>';
						$rows .= '<td>'.encode($eCashflow->getMemo()).'</td>';
						$rows .= '<td>'.\util\DateUi::numeric($eCashflow['date'], \util\DateUi::DATE).'</td>';
						$rows .= '<td class="text-end hide-md-down">'.\util\TextUi::money($eCashflow['amount']).'</td>';
						$rows .= '<td class="text-end">'.\util\TextUi::money($eCashflow->getReconciliationMissing()).'</td>';

					$rows .= '</tr>';

				}

				\Asset::css('bank', 'reconciliation.css');

				$table = '<table class="tr-even reconciliation-documents">';

					$table .= '<colgroup>';
						$table .= '<col class="reconciliation-documents-control"/>';
						$table .= '<col/>';
						$table .= '<col class="reconciliation-documents-date"/>';
						$table .= '<col class="reconciliation-documents-amount hide-md-down"/>';
						$table .= '<col class="reconciliation-documents-amount"/>';
					$table .= '</colgroup>';

					$table .= '<thead>';
						$table .= '<tr>';
							$table .= '<th></th>';
							$table .= '<th>'.s("Libellé").'</th>';
							$table .= '<th>'.s("Date").'</th>';
							$table .= '<th class="text-end hide-md-down">'.s("Montant total").'</th>';
							$table .= '<th class="text-end">'.s("Montant restant à rapprocher").'</th>';
						$table .= '</tr>';
					$table .= '</thead>';

					$table .= '<tbody>';
						$table .= $rows;
					$table .= '</tbody>';

				$table .= '</table>';

				$h .= $form->group(
					s("Rapprocher avec ..."),
					$table,
					['data-wrapper' => 'cashflow']
				);

				// Le pied se peint après le corps : c'est lui qui lance le premier calcul, ses phrases n'existant pas avant
				$footer = '<div class="reconciliation-documents-summary hide mb-1" onrender="Reconciliation.updateCashflows()"'.
					' data-payment="'.$ePayment['amountIncludingVat'].'"'.
					' data-gap-max="'.$gapMax.'"'.
					' data-count-one="'.encode(s("{value} opération rapprochée", ['value' => '{value}'])).'"'.
					' data-count-many="'.encode(s("{value} opérations rapprochées", ['value' => '{value}'])).'"'.
					' data-exact="'.encode(s("{count} pour {total}. Le règlement est soldé.", ['count' => '{count}', 'total' => '{total}'])).'"'.
					' data-gap-automatic="'.encode(s("{count} pour {total}. Le règlement est soldé, et les {left} restants de la dernière opération bancaire seront gérés automatiquement, avec une écriture en {account}.", ['count' => '{count}', 'total' => '{total}', 'left' => '{left}', 'account' => $ePayment['gapAccounts']['left']])).'"'.
					' data-gap-over="'.encode(s("{count} pour {total}. Le règlement est soldé, et les {left} d'écart avec les opérations bancaires seront gérés automatiquement, avec une écriture en {account}.", ['count' => '{count}', 'total' => '{total}', 'left' => '{left}', 'account' => $ePayment['gapAccounts']['over']])).'"'.
					' data-gap-manual="'.encode(s("{count} pour {total}. Il restera {left} à rapprocher sur ce règlement.", ['count' => '{count}', 'total' => '{total}', 'left' => '{left}'])).'"'.
					' data-refused="'.encode(s("Les opérations bancaires plus anciennes soldent déjà le règlement, décochez la plus récente.")).'"'.
				'></div>';

				$footer .= $form->submit(s("Rapprocher"), [
					'form' => 'reconciliation-create-payment',
					'data-confirm' => s("Confirmez-vous ce rapprochement bancaire ?"),
					'data-waiter' => s("Rapprochement en cours..."),
				]);

			}

		$h .= $form->close();

		$eSale = $ePayment['sale'];

		$header = '<div class="util-block stick-xs">';
			$header .= '<dl class="util-presentation util-presentation-2">';
				$header .= '<dt>'.s("Vente").'</dt>';
				$header .= '<dd>'.\selling\SaleUi::link($eSale, newTab: TRUE, content: 'name', size: 'btn-xs').'</dd>';
				$header .= '<dt>'.s("Date").'</dt>';
				$header .= '<dd>'.\util\DateUi::numeric($ePayment['paidAt'], \util\DateUi::DATE).'</dd>';
				if($eSale['customer']->notEmpty()) {
					$header .= '<dt>'.s("Client").'</dt>';
					$header .= '<dd>'.encode($eSale['customer']->getName()).'</dd>';
				}
				$header .= '<dt>'.s("Moyen de paiement").'</dt>';
				$header .= '<dd>'.encode($ePayment['methodName']).'</dd>';
				$header .= '<dt>'.s("Montant").'</dt>';
				$header .= '<dd>'.\util\TextUi::money($ePayment['amountIncludingVat']).'</dd>';
			$header .= '</dl>';
		$header .= '</div>';

		return new \Panel(
			id: 'panel-bank-reconciliation-payment',
			title: s("Rapprocher un règlement"),
			body: $header.$h,
			footer: $footer,
		);

	}

	public function accounted(\structure\Structure $eStructure, Reconciliation $eReconciliation, \Collection $cInvoicing, \Collection $cPaymentMethod): \Panel {

		$form = new \util\FormUi();
		$eCashflow = $eReconciliation['cashflow'];

		$h = $form->openAjax('/bank/reconciliation:doAccounted', ['id' => 'reconciliation-accounted']);

			$h .= $form->hidden('structure', $eStructure);
			$h .= $form->hidden('cashflow', $eCashflow);

			if($cInvoicing->empty()) {

				$h .= '<div class="util-block-info">';
					$h .= s("Aucune facture électronique reçue de {amount} n'a été trouvée sur les {months} mois entourant cette opération bancaire.", ['amount' => \util\TextUi::money(abs($eCashflow['amount'])), 'months' => \cash\CashSetting::PARTNER_DELAY_RECONCILIATION]);
				$h .= '</div>';

			} else {

				$rows = '';
				$eInvoicingFirst = $cInvoicing->first();

				foreach($cInvoicing as $eInvoicing) {

					$rows .= '<tr>';
						$rows .= '<td class="td-min-content">';
							$rows .= $form->inputRadio('invoicing', $eInvoicing['id'], selectedValue: $eInvoicingFirst['id']);
						$rows .= '</td>';
						$rows .= '<td>'.\invoicing\InvoicingUi::link($eInvoicing, newTab: TRUE, icon: TRUE).'</td>';
						$rows .= '<td>'.\util\DateUi::numeric($eInvoicing['date'], \util\DateUi::DATE).'</td>';
						$rows .= '<td>'.($eInvoicing['seller']->empty() ? \util\TextUi::none() : encode($eInvoicing['seller']['name'])).'</td>';
						$rows .= '<td class="text-end">'.\util\TextUi::money($eInvoicing['netPriceIncludingVat']).'</td>';
					$rows .= '</tr>';

				}

				$h .= $form->group(s("Facture électronique"), '<table class="tr-even">'.$rows.'</table>', ['data-wrapper' => 'invoicing']);

				$h .= $form->dynamicGroup($eReconciliation, 'paymentMethod', function(\PropertyDescriber $d) use($cPaymentMethod) {
					$d->values = $cPaymentMethod->makeArray(fn($e) => ['value' => $e['id'], 'label' => $e['name']]);
				});

				// L'écriture saisie reste celle de l'opération, et le rapprochement la tient ensuite comme
				// une écriture importée : ni l'un ni l'autre ne se défait plus depuis la banque
				$confirm = s("La facture justifiera l'opération bancaire et l'écriture déjà saisie restera telle quelle. Ce rapprochement ne pourra plus être annulé, ni l'écriture supprimée depuis la banque. Confirmez-vous ?");

				$h .= $form->group(content: $form->submit(s("Rapprocher"), [
					'data-confirm' => $confirm,
					'data-waiter' => s("Rapprochement en cours..."),
				]));

			}

		$h .= $form->close();

		return new \Panel(
			id: 'panel-bank-reconciliation-accounted',
			title: s("Rapprocher une facture électronique"),
			body: \bank\CashflowUi::getCashflowHeader($eCashflow).$h,
		);

	}

	private function getDocumentTable(string $rows, string $foot = ''): string {

		\Asset::css('bank', 'reconciliation.css');

		$h = '<table class="tr-even td-vertical-align-middle reconciliation-documents">';

			$h .= '<colgroup>';
				$h .= '<col class="reconciliation-documents-control"/>';
				$h .= '<col class="reconciliation-documents-number"/>';
				$h .= '<col class="reconciliation-documents-date"/>';
				$h .= '<col class="hide-md-down"/>';
				$h .= '<col class="reconciliation-documents-amount hide-md-down"/>';
				$h .= '<col class="reconciliation-documents-amount reconciliation-documents-left"/>';
			$h .= '</colgroup>';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th></th>';
					$h .= '<th></th>';
					$h .= '<th>'.s("Date").'</th>';
					$h .= '<th class="hide-md-down">'.s("Règlement").'</th>';
					$h .= '<th class="text-end hide-md-down">'.s("Total TTC (€)").'</th>';
					$h .= '<th class="text-end">'.s("Reste (€)").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';
				$h .= $rows;
			$h .= '</tbody>';

			$h .= $foot;

		$h .= '</table>';

		return $h;

	}

	private function getDocumentRow(
		\util\FormUi $form, Cashflow $eCashflow,
		\selling\Sale|\selling\Invoice|\invoicing\Invoicing|\payment\Payment $eElement,
		\Collection $cElement, array $checked, \selling\Sale|\selling\Invoice|\invoicing\Invoicing|\payment\Payment $eElementChecked, bool $isCreditNote, ?float $amountMissing
	): string {

		if($eElement instanceof \payment\Payment and $eElement['source'] === \payment\Payment::WALLET) {

			// Un crédit ou un débit de cagnotte saisi depuis la fiche du client : il n'a pas de document, la ligne mène
			// à la cagnotte du client
			$source = $eElement['source'];
			$link = '<a href="'.\selling\CustomerUi::url($eElement['wallet']['customer']).'?tab=wallet" target="_blank" class="btn btn-xs btn-outline-primary">'.\Asset::icon('wallet2').' '.s("Cagnotte").'</a>';
			$payment = encode($eElement['method']['name']);

			$amount = $eElement['amountIncludingVat'];
			$amountLeft = $eElement['amountIncludingVat'];
			$e = $eElement;
			$eInvoicingDead = new \invoicing\Invoicing();

		} else if($eElement instanceof \payment\Payment) {

			$source = $eElement['source'];
			$link = match($eElement['source']) {
				\payment\Payment::SALE => \selling\SaleUi::link($eElement['sale'], newTab: TRUE, content: 'name', size: 'btn-xs'),
				\payment\Payment::INVOICE => \selling\InvoiceUi::link($eElement['invoice'], newTab: TRUE),
				\payment\Payment::INVOICING => \invoicing\InvoicingUi::link($eElement['invoicing'], newTab: TRUE, icon: TRUE),
			};

			$e = match($eElement['source']) {
				\payment\Payment::SALE => $eElement['sale'],
				\payment\Payment::INVOICE => $eElement['invoice'],
				\payment\Payment::INVOICING => $eElement['invoicing'],
			};
			// La ligne est celle d'un seul règlement : son montant ne s'écrit que s'il ne couvre pas tout le document
			$payment = \payment\PaymentTransactionUi::getSinglePaymentMethodName($eElement, new \Collection([$eElement]), $e);

			$amount = $e['priceIncludingVat'];
			$amountLeft = $eElement['amountIncludingVat'];
			$eInvoicingDead = ($eElement['invoicing']->notEmpty() and $eElement['invoicing']->isDead()) ? $eElement['invoicing'] : new \invoicing\Invoicing();

		} else {

			if($eElement instanceof \selling\Sale) {

				$source = Reconciliation::SALE;
				$link = \selling\SaleUi::link($eElement, newTab: TRUE, content: 'name', size: 'btn-xs');

			} else if($eElement instanceof \selling\Invoice) {

				$source = Reconciliation::INVOICE;
				$link = \selling\InvoiceUi::link($eElement, newTab: TRUE);

			} else {

				$source = Reconciliation::INVOICING;
				$link = \invoicing\InvoicingUi::link($eElement, newTab: TRUE, icon: TRUE);

			}

			if($eElement['cPayment']->notEmpty()) {
				$payment = \payment\PaymentTransactionUi::getPaymentMethodName($eElement).' '.\payment\PaymentTransactionUi::getPaymentStatusBadge($eElement, withOverpaid: TRUE);
			} else {
				$payment = \util\TextUi::none();
			}

			$amount = $eElement['priceIncludingVat'];
			$e = $eElement;
			$eInvoicingDead = ($eElement instanceof \invoicing\Invoicing and $eElement->isDead()) ? $eElement : new \invoicing\Invoicing();

			// Au débit, ce qui reste à une pièce dont la structure a choisi de rendre le trop-perçu est ce qu'il reste à
			// lui rendre, négatif comme le reste d'un remboursement
			if($isCreditNote === FALSE and $eElement['reconciliationRefundLeft'] > 0.0) {
				$amountLeft = -1 * $eElement['reconciliationRefundLeft'];
			} else {
				$amountLeft = Reconciliation::getAmountLeft($eElement);
			}

		}

		$isOverpaid = ($isCreditNote === FALSE and $eElement['reconciliationOverpaid']);

		// La fiche où se traite le trop-perçu, que la phrase du pied cite en lien (`data-overpaid` du pied)
		$overpaidUrl = NULL;
		$overpaidName = NULL;

		if($isOverpaid) {

			if($e instanceof \selling\Sale) {
				$overpaidUrl = \selling\SaleUi::url($e);
				$overpaidName = s("vente n°{value}", $e['document']);
			} else if($e instanceof \selling\Invoice) {
				$overpaidUrl = \selling\InvoiceUi::url($e);
				$overpaidName = s("facture {value}", $e['number']);
			}

		}

		$isRefund = ($isCreditNote === FALSE and $eElement['reconciliationRefundLeft'] > 0.0);

		$date = Reconciliation::getDocumentDate($eElement);

		$isChecked = in_array(Reconciliation::getCheckboxValue($eElement), $checked, TRUE);

		$h = '<tr'.($isChecked ? ' class="util-tr-group-selected"' : '').'>';

			$h .= '<td class="td-min-content">';

				if($isCreditNote) {

					$h .= \main\DesignUi::getCheckbox('label', $form->inputCheckbox('creditNotes[]', $source.'-'.$eElement['id'], [
						'data-amount-left' => abs($amountLeft),
						'disabled' => $eElementChecked->notEmpty() ? 'disabled' : NULL,
						'onclick' => 'Reconciliation.updateCreditNotes();',
					]));

				} else {

					$h .= \main\DesignUi::getCheckbox('label', $form->inputCheckbox('documents[]', Reconciliation::getCheckboxValue($eElement), [
						'checked' => $isChecked,
						'data-amount-left' => abs($amountLeft),
						'data-commission-left' => ($amountMissing !== NULL and $eElement['commissionLeft'] > 0.0) ? $eElement['commissionLeft'] : NULL,
						'data-overpaid' => $isOverpaid ? '1' : NULL,
						'data-overpaid-url' => $overpaidUrl,
						'data-overpaid-name' => $overpaidName,
						'data-refund' => $isRefund ? '1' : NULL,
						'data-confirm-dead' => $eInvoicingDead->notEmpty() ? new \invoicing\InvoicingUi()->getDeadReconciliationText($eInvoicingDead) : NULL,
						'onclick' => 'Reconciliation.updateDocuments();',
					]));

				}

			$h .= '</td>';
			$h .= '<td>';
				if($eInvoicingDead->notEmpty()) {
					$h .= '<div class="reconciliation-documents-dead">';
						$h .= $link;
						$h .= '<div class="mt-1">'.new \invoicing\InvoicingUi()->getStatusUpdate($eInvoicingDead, readonly: TRUE).'</div>';
					$h .= '</div>';
				} else {
					$h .= $link;
				}
				// Le client d'un crédit de cagnotte est celui que le panneau a choisi
				if($amountMissing !== NULL and ($e instanceof \payment\Payment) === FALSE) {
					$h .= $this->getCounterpart($e);
				}
			$h .= '</td>';
			$h .= '<td>';
				$h .= $date ? \util\DateUi::numeric($date) : \util\TextUi::none();
				// Le règlement de la colonne que le téléphone masque : une même vente y paraît une fois par moyen, et
				// rien d'autre ne distingue ses lignes. Il passe d'une cellule du tableau à une autre, ce que le CSS ne sait pas faire.
				$h .= '<div class="util-annotation hide-md-up">'.$payment.'</div>';
				if($isCreditNote) {
					$h .= '<div class="util-annotation reconciliation-documents-reason hide"></div>';
				}
			$h .= '</td>';
			$h .= '<td class="hide-md-down">';
				$h .= $payment;
			$h .= '</td>';
			$h .= '<td class="text-end hide-md-down">';
				$h .= ($amount !== NULL) ? \util\TextUi::number($amount, 2) : \util\TextUi::none();
			$h .= '</td>';
			$h .= '<td class="text-end">';
				$h .= \util\TextUi::number($amountLeft, 2);
				if($isRefund) {
					$h .= '<div class="util-annotation">'.s("À rembourser au client").'</div>';
				} else if($isOverpaid and $amountMissing !== NULL and $eElement['gap'] > 0.0) {
					$h .= '<div class="util-annotation">'.s("Trop-perçu de {amount}", ['amount' => \util\TextUi::money($eElement['gap'])]).'</div>';
				} else if($amountMissing !== NULL) {

					$icon = \Asset::icon('plus-slash-minus');
					$commission = \util\TextUi::money($eElement['commission']);
					$gap = \util\TextUi::money($eElement['gap']);

					// Une seule ligne sous le montant : la commission et l'écart se disent ensemble
					if($eElement['commission'] > 0.0 and $eElement['gap'] > 0.0) {
						$h .= '<div class="util-annotation">'.s("{icon} Commission de {commission}, écart de {gap}", ['icon' => $icon, 'commission' => $commission, 'gap' => $gap]).'</div>';
					} else if($eElement['commission'] > 0.0) {
						$h .= '<div class="util-annotation">'.s("Commission de {commission}", ['commission' => $commission]).'</div>';
					} else if($eElement['gap'] > 0.0) {
						$h .= '<div class="util-annotation">'.s("{icon} Écart de {amount}", ['icon' => $icon, 'amount' => $gap]).'</div>';
					}

				}
			$h .= '</td>';
		$h .= '</tr>';

		return $h;

	}

	private function getCounterpart(\selling\Sale|\selling\Invoice|\invoicing\Invoicing $e): string {

		if($e instanceof \selling\Sale) {

			$eCustomer = $e->getAccountingCustomer();
			$name = $eCustomer->empty() ? '' : $eCustomer->getName();
			$market = ($e->isMarketSale() and $e['customer']->empty()) ? s("Marché « Vente n°{document} » du {date}", ['document' => $e['marketParent']['document'], 'date' => \util\DateUi::numeric($e['marketParent']['deliveredAt'])]) : '';

		} else if($e instanceof \selling\Invoice) {

			$name = $e['customer']->getName();
			$market = '';

		} else {

			$eThirdParty = match($e['direction']) {
				\invoicing\Invoicing::IN => $e['seller'],
				default => $e['buyer'],
			};
			$name = $eThirdParty->empty() ? '' : $eThirdParty->getName();
			$market = '';

		}

		$h = '';

		if($name !== '') {
			$h .= '<div class="mt-1">'.encode($name).'</div>';
		}

		if($market !== '') {
			$h .= '<div class="util-annotation">'.encode($market).'</div>';
		}

		return $h;

	}

	public static function getName(Reconciliation $eReconciliation): string {

		return match($eReconciliation['source']) {
			Reconciliation::INVOICE => \selling\InvoiceUi::getName($eReconciliation['invoice']),
			Reconciliation::INVOICING => \invoicing\InvoicingUi::getName($eReconciliation['invoicing']),
			Reconciliation::SALE => s("Vente {value}", encode($eReconciliation['sale']['document'])),
			Reconciliation::WALLET => s("Cagnotte de {value}", encode($eReconciliation['wallet']['customer']->getName())),
			Reconciliation::CASH => ($eReconciliation['cash']['position'] === NULL)
				? s("Importé dans {value}", \cash\RegisterUi::getName($eReconciliation['cash']['register']))
				: \cash\CashUi::getName($eReconciliation['cash']),
		};

	}

	/**
	 * Où s'ouvre ce qu'un rapprochement relie à l'opération bancaire : la pièce, le client d'une cagnotte, ou la
	 * ligne de caisse, sur le mois de son cahier quand elle n'a été qu'importée.
	 */
	public static function url(Reconciliation $eReconciliation): string {

		switch($eReconciliation['source']) {

			case Reconciliation::INVOICE :
				return \selling\InvoiceUi::url($eReconciliation['invoice']);

			case Reconciliation::INVOICING :
				return \invoicing\InvoicingUi::url($eReconciliation['invoicing']);

			case Reconciliation::SALE :
				return \selling\SaleUi::url($eReconciliation['sale']);

			case Reconciliation::WALLET :
				return \selling\CustomerUi::url($eReconciliation['wallet']['customer']);

			case Reconciliation::CASH :

				if($eReconciliation['cash']['position'] !== NULL) {
					return \cash\CashUi::getUrl($eReconciliation['cash']);
				}

				$url = \structure\StructureUi::urlCash($eReconciliation['cash']['register']).'&month='.substr($eReconciliation['cash']['date'], 0, 7);

				return $url.'&id='.$eReconciliation['cash']['id'].'#cash-'.$eReconciliation['cash']['id'];

		}

	}

	public static function getAccountingGap(\structure\Structure $eStructure, float $gap, float $gapMax): string {

		$amount = \util\TextUi::money(abs($gap));

		if(abs($gap) <= $gapMax) {

			$h = '<a href="/company/configuration:updatePreaccounting?id='.$eStructure['id'].'#reconciliation" class="btn btn-outline-primary btn-xs">';
				$h .= s("{icon} Écart de {amount} géré automatiquement", ['icon' => \Asset::icon('plus-slash-minus'), 'amount' => $amount]);
			$h .= '</a>';

		} else {

			$h = '<a href="/company/configuration:updatePreaccounting?id='.$eStructure['id'].'#reconciliation" class="btn btn-outline-warning btn-xs">';
				$h .= s("{icon} Écart de {amount}", ['icon' => \Asset::icon('plus-slash-minus'), 'amount' => $amount]);
			$h .= '</a>';

		}

		return $h;

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Reconciliation::model()->describer($property, [
			'amount' => s("Montant à rapprocher"),
			'paymentMethod' => s("Moyen de paiement"),
		]);

		switch($property) {

			case 'amount' :
				$d->unit = '€';
				break;

		}

		return $d;

	}

}
