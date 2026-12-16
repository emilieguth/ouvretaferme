<?php
namespace cash;

class TransactionUi {

	public function __construct() {

		\Asset::css('cash', 'transaction.css');

	}

	/**
	 * Libellé d'une transaction que le partenaire ne décrit pas lui-même : versements, transferts et
	 * remboursements n'ont pas de description côté API, elle est portée ici et non stockée en base.
	 */
	public static function getText(Transaction $eTransaction): string {

		if($eTransaction->isPaidByAccount()) {
			return s("Remboursement payé par le Compte pro");
		} else if($eTransaction->isPayout()) {
			return match($eTransaction['partner']) {
				Transaction::STRIPE => s("Versement Stripe"),
				Transaction::SUMUP => s("Versement SumUp"),
			};
		} else if($eTransaction->isTransfer()) {
			return match($eTransaction['type']) {
				Transaction::DEBIT => s("Transfert Stripe"),
				Transaction::CREDIT => s("Reprise de transfert Stripe"),
			};
		} else if($eTransaction->isRefund()) {
			return match($eTransaction['partner']) {
				Transaction::STRIPE => s("Remboursement Stripe"),
				Transaction::SUMUP => s("Remboursement SumUp"),
			};
		} else {
			return match($eTransaction['partner']) {
				Transaction::STRIPE => s("Transaction Stripe"),
				Transaction::SUMUP => s("Transaction SumUp"),
			};
		}

	}

	public static function getPartnerLabel(string $partner): string {

		return self::getPartnerIcon($partner).' '.self::getPartnerName($partner);

	}

	public static function getPartnerName(string $partner): string {

		return match($partner) {
			Transaction::STRIPE => s("Stripe"),
			Transaction::SUMUP => s("SumUp"),
		};

	}

	public static function getPartnerIcon(string $partner, ?string $class = NULL): string {

		return match($partner) {
			Transaction::STRIPE => \Asset::icon('stripe', $class === NULL ? [] : ['class' => $class]),
			Transaction::SUMUP => PartnerUi::getLogo(Import::SUMUP, $class),
		};

	}

	/**
	 * Le versement SumUp se nomme par le jour de sa ligne au cahier, celle que les frais accompagnent : SumUp peut dater
	 * un versement du lendemain du virement que la banque a reçu (446,15 € reçus le 07/12/2026, datés du 08/12 par
	 * SumUp), et deux versements prendraient alors le même nom.
	 */
	public static function getFeeText(Transaction $eTransaction, ?string $description, string $date): string {

		return match($eTransaction['partner']) {
			Transaction::STRIPE => $description !== NULL ? s("Frais Stripe {value}", $description) : s("Frais Stripe"),
			Transaction::SUMUP => s("Frais SumUp · versement du {value}", \util\DateUi::numeric($date)),
		};

	}

	public static function getCardFeeText(string $date): string {

		return s("Commission de la remise carte du {value}", \util\DateUi::numeric($date));

	}

	public static function getGapText(?string $description): string {

		return ($description !== NULL) ?
			s("Écart de règlement · {value}", $description) :
			s("Écart de règlement");

	}

	public static function getLedgerFeeText(Transaction $eTransaction): string {

		return ($eTransaction['description'] !== NULL) ?
			s("Frais Stripe · {value}", $eTransaction['description']) :
			s("Frais Stripe");

	}

	public static function getDisputeText(Transaction $eTransaction, \selling\Sale $eSale): string {

		if($eSale->empty()) {
			return match($eTransaction['type']) {
				Transaction::DEBIT => s("Fonds retenus par Stripe pour un litige"),
				Transaction::CREDIT => s("Fonds rendus par Stripe après un litige"),
			};
		}

		$sale = lcfirst(\selling\SaleUi::getName($eSale));

		return match($eTransaction['type']) {
			Transaction::DEBIT => s("Fonds retenus par Stripe pour un litige sur la {sale}", ['sale' => $sale]),
			Transaction::CREDIT => s("Fonds rendus par Stripe après un litige sur la {sale}", ['sale' => $sale]),
		};

	}

	public static function getDisputeBadge(Transaction $eTransaction): string {

		$status = match($eTransaction['type']) {
			Transaction::DEBIT => $eTransaction['disputeStatus'],
			Transaction::CREDIT => Transaction::WON,
		};

		$class = match($status) {
			Transaction::OPEN => 'badge-info',
			Transaction::WON => 'badge-success',
			Transaction::LOST => 'badge-neutral',
		};

		return '<span class="badge '.$class.' ml-1">'.self::p('disputeStatus')->values[$status].'</span>';

	}

	public static function getDisputeFeeText(Transaction $eTransaction, \selling\Sale $eSale): string {

		if($eSale->empty()) {
			return ($eTransaction['fee'] > 0) ? s("Frais de litige Stripe") : s("Frais de litige Stripe rendus");
		}

		$sale = lcfirst(\selling\SaleUi::getName($eSale));

		return ($eTransaction['fee'] > 0) ?
			s("Frais de litige Stripe, {sale}", ['sale' => $sale]) :
			s("Frais de litige Stripe rendus, {sale}", ['sale' => $sale]);

	}

	public static function getCancelReconciliationConfirm(Transaction $eTransaction, Cash $eCash): string {

		$document = $eCash['sale']->notEmpty() ?
			\selling\SaleUi::getName($eCash['sale']) :
			\selling\InvoiceUi::getName($eCash['invoice']);

		if($eTransaction['reconciliation'] === Transaction::GROUP) {

			return s("Vous allez annuler le rapprochement de la {sale} avec toutes les transactions {partner} du {date} qui paient ensemble son règlement. Elles redeviennent à rapprocher. Continuer ?", [
				'sale' => lcfirst($document),
				'partner' => self::getPartnerName($eTransaction['partner']),
				'date' => \util\DateUi::numeric($eTransaction['date'], \util\DateUi::DATE)
			]);

		}

		if($eTransaction['reconciliation'] === Transaction::SUM) {

			return s("Vous allez annuler le rapprochement de la {sale} avec toutes les transactions {partner} du {date} entre lesquelles son règlement a été découpé. La vente retrouvera un seul règlement. Continuer ?", [
				'sale' => lcfirst($document),
				'partner' => self::getPartnerName($eTransaction['partner']),
				'date' => \util\DateUi::numeric($eTransaction['date'], \util\DateUi::DATE)
			]);

		}

		return s("Vous allez annuler le rapprochement de la {sale} avec la transaction {partner} de {time}. Continuer ?", [
			'sale' => lcfirst($document),
			'partner' => self::getPartnerName($eTransaction['partner']),
			'time' => \util\DateUi::numeric($eTransaction['date'], \util\DateUi::TIME_HOUR_MINUTE)
		]);

	}

	public static function getProposedConfirm(Transaction $eTransaction, \payment\Payment $ePayment, bool $isCashReceipts): string {

		$values = [
			'partner' => self::getPartnerName($eTransaction['partner']),
			'date' => \util\DateUi::numeric($eTransaction['date'], \util\DateUi::DATE_HOUR_MINUTE),
			'sale' => lcfirst(\selling\SaleUi::getName($ePayment['sale'])),
			'gap' => \util\TextUi::money(abs($ePayment['gap'])),
		];

		$confirm = ($ePayment['gap'] === 0.0)
			? s("Vous allez rapprocher la transaction {partner} du {date} de la {sale}. Continuer ?", $values)
			: s("Vous allez rapprocher la transaction {partner} du {date} de la {sale}, avec un écart de {gap}. Continuer ?", $values);

		if($ePayment['gapBeyond'] === FALSE) {
			return $confirm;
		}

		// Au livre des recettes, l'écart est une recette ou une dépense quel que soit son montant (`AccountLib::getGapAccountNumber()`)
		if($isCashReceipts) {
			return $confirm."\n\n".(($ePayment['gap'] > 0) ?
				s("L'écart sera porté en recette.") :
				s("L'écart sera porté en dépense."));
		}

		return $confirm."\n\n".s("L'écart dépasse l'écart maximum réglé pour votre structure : il sera porté sur le compte d'attente 471, à régulariser dans votre comptabilité.");

	}

	/**
	 * Le rattrapage d'un rapprochement que l'import n'a pas su faire : un règlement en ligne sans
	 * identifiant Stripe enregistré, ou un document du montant exact sur lequel aucun règlement n'a
	 * encore été posé. Le cahier n'y mène que s'il y a au moins un candidat.
	 *
	 * L'écriture manuelle n'est pas reprise ici : elle est déjà offerte par le cahier, dans le même
	 * menu que ce panneau.
	 */
	public function reconciliate(Transaction $eTransaction, \Collection $cPayment, \Collection $cElement, bool $partial, float $gapMax, bool $isCashReceipts, \payment\Payment $ePaymentSelected = new \payment\Payment(), ?string $origin = NULL, bool $groupable = FALSE): \Panel {

		$h = '';

		if($eTransaction->acceptPartial()) {

			// Formulaire à part : il ne peut pas être imbriqué dans celui du rapprochement
			$formPartial = new \util\FormUi();

			$h .= $formPartial->openAjax(\structure\StructureUi::urlConnected('/cash/transaction:reconciliate'), ['method' => 'get']);

				$h .= $formPartial->hidden('id', $eTransaction['id']);

				if($origin !== NULL) {
					$h .= $formPartial->hidden('origin', $origin);
				}

				$h .= $formPartial->group('',
					$formPartial->checkbox('partial', 1, [
					'checked' => $partial,
					'callbackLabel' => fn($input) => $input.' '.s("C'est un paiement partiel"),
					'onclick' => 'this.form.dispatchEvent(new CustomEvent("submit"));',
				]));
			if($partial) {
				$h .= $formPartial->group('', \util\FormUi::info(s("Seuls les documents dont il reste au moins {value} à régler sont proposés.", \util\TextUi::money($eTransaction['amount']))));
			}

			$h .= $formPartial->close();

		}


		$form = new \util\FormUi();

		$h .= $form->openAjax(\structure\StructureUi::urlConnected('/cash/transaction:doReconciliateManually'));

			$h .= $form->hidden('id', $eTransaction['id']);
			$h .= $form->hidden('partial', $partial ? 1 : 0);
			$h .= $form->hidden('source', '');

			if($origin !== NULL) {
				$h .= $form->hidden('origin', $origin);
			}

			if($cPayment->empty() and $cElement->empty()) {

				$info = '<div class="util-block-info">';
					$info .= match(TRUE) {
						$partial => s("Aucun document avec un solde suffisant n'a été trouvé sur les {value} mois entourant cette transaction.", CashSetting::PARTNER_DELAY_RECONCILIATION),
						$eTransaction->isRefund() => s("Aucun avoir du même montant n'a été trouvé sur les {value} mois entourant ce remboursement.", CashSetting::PARTNER_DELAY_RECONCILIATION),
						default => s("Aucun règlement ni vente ou facture du même montant n'a été trouvé sur les {value} mois entourant cette transaction.", CashSetting::PARTNER_DELAY_RECONCILIATION),
					};
				$info .= '</div>';

				$h .= $form->group('', $info);

			} else {

				$warning = $ePaymentSelected->notEmpty() ? self::getGapWarning($ePaymentSelected['gap'], $ePaymentSelected['gapBeyond'], $gapMax, $isCashReceipts) : '';

				$h .= $form->group(
					s("Rapprocher avec ..."),
					$this->getReconciliateTable($form, $eTransaction, $cPayment, $cElement, $gapMax, $isCashReceipts, $ePaymentSelected).
					'<div class="'.self::getGapWarningClass($isCashReceipts).' transaction-gap-warning mt-1"'.($warning === '' ? ' hidden' : '').'>'.$warning.'</div>'
				);

				$confirm = s("Confirmez-vous ce rapprochement ?");

				$h .= $form->group(
					content: $form->submit(s("Rapprocher"), [
						'data-confirm' => $confirm,
						'data-confirm-alone' => $confirm,
						'data-waiter' => s("Rapprochement en cours..."),
					])
				);

			}

		$h .= $form->close();

		if($groupable) {
			$h .= '<a href="'.self::urlReconciliateGroup($eTransaction, $origin).'" class="btn btn-outline-primary">'.self::getReconciliateGroupLabel().'</a>';
		}

		return new \Panel(
			id: 'panel-transaction-reconciliate',
			title: self::getReconciliateTitle($eTransaction),
			body: $h,
			header: $this->getReconciliateHeader($eTransaction),
		);

	}

	private function getReconciliateTable(\util\FormUi $form, Transaction $eTransaction, \Collection $cPayment, \Collection $cElement, float $gapMax, bool $isCashReceipts, \payment\Payment $ePaymentSelected): string {

		\Asset::css('payment', 'payment.css');

		$withGap = ($eTransaction['partner'] === Transaction::SUMUP);

		$showWarning = 'var w = this.form.querySelector(\'.transaction-gap-warning\'); w.textContent = this.dataset.gapWarning || \'\'; w.hidden = (w.textContent === \'\');';
		$showConfirm = 'var s = this.form.querySelector(\'[data-confirm]\'); s.dataset.confirm = s.dataset.confirmAlone + (this.dataset.confirmDead ? \' \' + this.dataset.confirmDead : \'\');';

		$h = '<div class="util-overflow-sm">';

		$h .= '<table class="tr-even">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th></th>';
					$h .= '<th>'.s("Document").'</th>';
					$h .= '<th>'.s("Contrepartie").'</th>';
					$h .= '<th>'.s("Date").'</th>';
					$h .= '<th class="text-end">'.s("Montant").'</th>';
					if($withGap) {
						$h .= '<th>'.s("Écart").'</th>';
					}
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				foreach($cPayment as $ePayment) {

					$eSale = $ePayment['sale'];

					$h .= $this->getReconciliateRow(
						$form->inputRadio('payment', $ePayment['id'], selectedValue: $ePaymentSelected->empty() ? NULL : $ePaymentSelected['id'], attributes: ['data-gap-warning' => self::getGapWarning($ePayment['gap'], $ePayment['gapBeyond'], $gapMax, $isCashReceipts), 'onclick' => $showWarning.' '.$showConfirm]),
						$eSale->notEmpty() ? \selling\SaleUi::link($eSale, newTab: TRUE, content: 'name', size: 'btn-xs') : '',
						$eSale->notEmpty() ? encode(self::getSaleCustomer($eSale)->getName()) : '',
						self::getPaymentDate($eTransaction, $ePayment),
						$ePayment['amountIncludingVat'],
						$this->getReconciliateNote($eTransaction['register'], $ePayment),
						$withGap ? (($ePayment['gap'] === 0.0) ? '' : \bank\ReconciliationUi::getAccountingGap(\structure\Structure::getConnected(), $ePayment['gap'], $gapMax)) : NULL
					);

				}

				foreach($cElement as $eElement) {

					[$source, $link, $counterparty, $date] = match(TRUE) {

						$eElement instanceof \selling\Sale => [
							Cash::SELL_SALE,
							\selling\SaleUi::link($eElement, newTab: TRUE, content: 'name', size: 'btn-xs'),
							encode(self::getSaleCustomer($eElement)->getName()),
							\util\DateUi::numeric($eElement['deliveredAt']),
						],

						$eElement instanceof \selling\Invoice => [
							Cash::SELL_INVOICE,
							\selling\InvoiceUi::link($eElement, newTab: TRUE),
							encode($eElement['customer']->getName()),
							\util\DateUi::numeric($eElement['date']),
						],

						$eElement instanceof \invoicing\Invoicing => [
							Cash::INVOICING,
							\invoicing\InvoicingUi::link($eElement, newTab: TRUE, icon: TRUE),
							encode(\invoicing\InvoicingUi::getThirdPartyCounterpart($eElement)['name'] ?? ''),
							\util\DateUi::numeric($eElement['date']),
						],

					};

					$eInvoicingDead = ($eElement instanceof \invoicing\Invoicing and $eElement->isDead()) ? $eElement : new \invoicing\Invoicing();

					if($eInvoicingDead->notEmpty()) {
						$link .= '<div class="mt-1">'.new \invoicing\InvoicingUi()->getStatusUpdate($eInvoicingDead, readonly: TRUE).'</div>';
					}

					$h .= $this->getReconciliateRow(
						$form->inputRadio('element', $eElement['id'], attributes: [
							'data-confirm-dead' => $eInvoicingDead->notEmpty() ? new \invoicing\InvoicingUi()->getDeadReconciliationText($eInvoicingDead) : NULL,
							'onclick' => 'this.form.querySelector(\'[name=source]\').value = "'.$source.'"; '.$showWarning.' '.$showConfirm,
						]),
						$link,
						$counterparty,
						$date,
						$eElement['priceIncludingVat'],
						s("Aucun règlement enregistré"),
						$withGap ? '' : NULL
					);

				}

			$h .= '</tbody>';

		$h .= '</table>';

		$h .= '</div>';

		return $h;

	}

	public function reconciliateTransaction(Register $eRegister, \payment\Payment $eSuggestion, \Collection $cTransaction, float $gapMax, ?string $origin = NULL): \Panel {

		$partner = $eRegister->getPartner();

		$form = new \util\FormUi();

		$h = $form->openAjax(\structure\StructureUi::urlConnected('/cash/transaction:doReconciliateManually'));

			if($origin !== NULL) {
				$h .= $form->hidden('origin', $origin);
			}

			if($cTransaction->empty()) {

				$h .= $form->group('', '<div class="util-block-info">'.s("Aucune transaction {partner} en attente ne correspond à cette vente.", ['partner' => self::getPartnerName($partner)]).'</div>');

			} else {

				$h .= $form->hidden('payment', $eSuggestion['reference']);

				// Chaque transaction porte le régime de sa propre date : le bloc partagé prend la classe de celle qu'on coche
				$showWarning = 'var w = this.form.querySelector(\'.transaction-gap-warning\'); w.classList.remove(\'util-info\', \'util-warning\'); w.classList.add(this.dataset.gapWarningClass); w.textContent = this.dataset.gapWarning || \'\'; w.hidden = (w.textContent === \'\');';

				$withGap = ($partner === Transaction::SUMUP);

				$table = '<div class="util-overflow-sm">';

				$table .= '<table class="tr-even">';

					$table .= '<thead>';
						$table .= '<tr>';
							$table .= '<th></th>';
							$table .= '<th>'.s("Transaction").'</th>';
							$table .= '<th>'.s("Date").'</th>';
							$table .= '<th class="text-end">'.s("Montant").'</th>';
							if($withGap) {
								$table .= '<th>'.s("Écart").'</th>';
							}
						$table .= '</tr>';
					$table .= '</thead>';

					$table .= '<tbody>';

						foreach($cTransaction as $eTransaction) {

							if($withGap === FALSE) {
								$gap = NULL;
							} else if($eTransaction['gap'] === 0.0) {
								$gap = '';
							} else {
								$gap = \bank\ReconciliationUi::getAccountingGap(\structure\Structure::getConnected(), $eTransaction['gap'], $gapMax);
							}

							$table .= $this->getReconciliateRow(
								$form->inputRadio('id', $eTransaction['id'], attributes: ['required' => TRUE, 'data-gap-warning' => self::getGapWarning($eTransaction['gap'], $eTransaction['gapBeyond'], $gapMax, $eTransaction['isCashReceipts']), 'data-gap-warning-class' => self::getGapWarningClass($eTransaction['isCashReceipts']), 'onclick' => $showWarning]),
								$eTransaction->isRefund() ? s("Remboursement") : s("Paiement"),
								NULL,
								self::getDate($eTransaction),
								$eTransaction->getSignedAmount(),
								gap: $gap
							);

						}

					$table .= '</tbody>';

				$table .= '</table>';

				$table .= '</div>';

				$h .= $form->group(
					s("Rapprocher avec ..."),
					$table.'<div class="transaction-gap-warning mt-1" hidden></div>'
				);

				$h .= $form->group(
					content: $form->submit(s("Rapprocher"), [
						'data-confirm' => s("Confirmez-vous ce rapprochement ?"),
						'data-waiter' => s("Rapprochement en cours..."),
					])
				);

			}

		$h .= $form->close();

		$title = match($partner) {
			Transaction::STRIPE => s("Choisir la transaction {icon} Stripe", ['icon' => self::getPartnerIcon(Transaction::STRIPE)]),
			Transaction::SUMUP => s("Choisir la transaction {icon} SumUp", ['icon' => self::getPartnerIcon(Transaction::SUMUP)]),
		};

		$header = '<h1>'.$title.'</h1>';

		if($eSuggestion->notEmpty()) {
			$header .= '<div>'.s("{sale}, {amount} le {date}", [
				'sale' => \selling\SaleUi::getName($eSuggestion['sale']),
				'amount' => \util\TextUi::money($eSuggestion['amountIncludingVat']),
				'date' => \util\DateUi::numeric(substr($eSuggestion['date'], 0, 10)),
			]).'</div>';
		}

		return new \Panel(
			id: 'panel-transaction-reconciliate-transaction',
			title: $title,
			body: $h,
			header: $header,
		);

	}

	/**
	 * `$payment` choisit la vente de caisse à l'ouverture, depuis la ligne de cette vente dans la file « À traiter ».
	 */
	public static function urlReconciliateGroup(Transaction $eTransaction, ?string $origin = NULL, ?int $payment = NULL): string {
		return \structure\StructureUi::urlConnected('/cash/transaction:reconciliateGroup').'&id='.$eTransaction['id'].($payment === NULL ? '' : '&payment='.$payment).($origin === NULL ? '' : '&origin='.$origin);
	}

	public static function getReconciliateGroupLabel(): string {
		return s("Rapprocher plusieurs transactions d'une vente de caisse");
	}

	/**
	 * Plusieurs transactions du même jour qui paient ensemble une vente de caisse d'un marché clos : le terminal a passé
	 * une transaction par client, la caisse a saisi une vente pour tout le marché. Chaque case cochée et le choix de la
	 * vente rechargent le panneau, qui dit le total coché et l'écart avant le rapprochement. La transaction du panneau
	 * reste cochée.
	 */
	public function reconciliateGroup(Transaction $eTransaction, \Collection $cPayment, \Collection $cTransaction, \payment\Payment $ePaymentSelected, array $group, float $gapMax, bool $isCashReceipts, ?string $origin = NULL): \Panel {

		\Asset::css('payment', 'payment.css');

		$partner = self::getPartnerName($eTransaction['partner']);
		$day = \util\DateUi::numeric(substr($eTransaction['date'], 0, 10));

		if($cPayment->empty()) {

			$h = \main\DesignUi::getCallout('info', s("Aucune vente de caisse d'un marché clos du {date} ne couvre cette transaction et une autre transaction {partner} en attente du même jour.", ['date' => $day, 'partner' => $partner]));

		} else {

			$submit = 'this.form.dispatchEvent(new CustomEvent("submit"));';

			$formChoice = new \util\FormUi();

			$h = $formChoice->openAjax(\structure\StructureUi::urlConnected('/cash/transaction:reconciliateGroup'), ['method' => 'get']);

				$h .= $formChoice->hidden('id', $eTransaction);

				if($origin !== NULL) {
					$h .= $formChoice->hidden('origin', $origin);
				}

				// Les ventes candidates sont du jour des transactions, que le titre du second tableau donne : sans colonne de
				// date, le tableau tient sur un téléphone sans défiler
				$table = '<table class="tr-even">';
					$table .= '<thead>';
						$table .= '<tr>';
							$table .= '<th></th>';
							$table .= '<th>'.s("Vente").'</th>';
							$table .= '<th>'.s("Contrepartie").'</th>';
							$table .= '<th class="text-end">'.s("Montant").'</th>';
						$table .= '</tr>';
					$table .= '</thead>';
					$table .= '<tbody>';

						foreach($cPayment as $ePayment) {

							$note = $this->getReconciliateNote($eTransaction['register'], $ePayment);

							$table .= '<tr>';
								$table .= '<td class="td-min-content">'.$formChoice->inputRadio('payment', $ePayment['id'], selectedValue: $ePaymentSelected->empty() ? NULL : $ePaymentSelected['id'], attributes: ['onclick' => $submit]).'</td>';
								$table .= '<td class="td-min-content">'.\selling\SaleUi::link($ePayment['sale'], newTab: TRUE, content: 'name', size: 'btn-xs').'</td>';
								$table .= '<td>';
									$table .= encode(self::getSaleCustomer($ePayment['sale'])->getName());
									if($note !== NULL) {
										$table .= '<br/><small class="color-muted">'.$note.'</small>';
									}
								$table .= '</td>';
								$table .= '<td class="text-end">'.\util\TextUi::money($ePayment['amountIncludingVat']).'</td>';
							$table .= '</tr>';

						}

					$table .= '</tbody>';
				$table .= '</table>';

				$h .= $formChoice->group(s("Vente de caisse"), $table);

				$table = '<table class="tr-even">';
					$table .= '<thead>';
						$table .= '<tr>';
							$table .= '<th></th>';
							$table .= '<th>'.s("Transaction").'</th>';
							$table .= '<th class="text-end">'.s("Montant").'</th>';
						$table .= '</tr>';
					$table .= '</thead>';
					$table .= '<tbody>';

						foreach($cTransaction as $eTransactionGroup) {

							// La transaction du panneau reste cochée : une case désactivée ne se poste pas, le champ caché la porte
							$input = $eTransactionGroup->is($eTransaction) ?
								$formChoice->inputCheckbox(NULL, $eTransactionGroup['id'], ['checked' => TRUE, 'disabled' => TRUE]).$formChoice->hidden('transactions[]', $eTransactionGroup) :
								$formChoice->inputCheckbox('transactions[]', $eTransactionGroup['id'], ['checked' => $eTransactionGroup['checked'], 'onclick' => $submit]);

							$table .= '<tr>';
								$table .= '<td class="td-min-content">'.$input.'</td>';
								$table .= '<td>'.self::getDate($eTransactionGroup).'</td>';
								$table .= '<td class="text-end">'.\util\TextUi::money($eTransactionGroup['amount']).'</td>';
							$table .= '</tr>';

						}

					$table .= '</tbody>';
					$table .= '<tfoot>';
						$table .= '<tr>';
							$table .= '<td></td>';
							$table .= '<td>'.p("{value} transaction cochée", "{value} transactions cochées", $group['count']).'</td>';
							$table .= '<td class="text-end">'.\util\TextUi::money($group['sum']).'</td>';
						$table .= '</tr>';
					$table .= '</tfoot>';
				$table .= '</table>';

				$h .= $formChoice->group(s("Transactions {partner} du {date}", ['partner' => $partner, 'date' => $day]), $table);

			$h .= $formChoice->close();

			$h .= $this->getReconciliateGroupSubmit($eTransaction, $cTransaction, $ePaymentSelected, $group, $gapMax, $isCashReceipts, $origin);

		}

		$title = s("Rapprocher plusieurs transactions {icon} {partner}", ['icon' => self::getPartnerIcon($eTransaction['partner']), 'partner' => $partner]);

		return new \Panel(
			id: 'panel-transaction-reconciliate-group',
			title: $title,
			body: $h,
			header: $this->getReconciliateHeader($eTransaction, $title),
		);

	}

	/**
	 * L'écart et le bouton, sous le choix : le formulaire qui poste ne reprend que ce que le panneau affiche.
	 */
	private function getReconciliateGroupSubmit(Transaction $eTransaction, \Collection $cTransaction, \payment\Payment $ePaymentSelected, array $group, float $gapMax, bool $isCashReceipts, ?string $origin): string {

		if($ePaymentSelected->empty()) {
			return \main\DesignUi::getCallout('info', s("Choisissez la vente de caisse que ces transactions paient."));
		}

		$h = '';

		if($group['count'] < 2) {
			$h .= \main\DesignUi::getCallout('info', s("Cochez les autres transactions qui paient cette vente."));
		} else if($group['gapRefused']) {
			$h .= \main\DesignUi::getCallout('danger', s("L'écart de {gap} dépasse l'écart maximum de {max} réglé pour votre structure. Cochez les autres transactions qui paient cette vente.", ['gap' => \util\TextUi::money(abs($group['gap'])), 'max' => \util\TextUi::money($gapMax)]));
		} else if($group['accepted'] === FALSE) {
			$h .= \main\DesignUi::getCallout('danger', s("Les transactions cochées dépassent la vente de plus de {value}.", \util\TextUi::money(CashSetting::PARTNER_MANUAL_GAP_MAX)));
		} else if($group['gap'] !== 0.0) {

			$h .= '<div class="mb-1">'.\bank\ReconciliationUi::getAccountingGap(\structure\Structure::getConnected(), $group['gap'], $gapMax).'</div>';

			$warning = self::getGapWarning($group['gap'], $group['gapBeyond'], $gapMax, $isCashReceipts);

			if($warning !== '') {
				$h .= '<div class="'.self::getGapWarningClass($isCashReceipts).' mb-1">'.$warning.'</div>';
			}

		}

		$form = new \util\FormUi();

		$h .= $form->openAjax(\structure\StructureUi::urlConnected('/cash/transaction:doReconciliateGroup'));

			$h .= $form->hidden('id', $eTransaction);
			$h .= $form->hidden('payment', $ePaymentSelected);

			foreach($cTransaction as $eTransactionGroup) {
				if($eTransactionGroup['checked']) {
					$h .= $form->hidden('transactions[]', $eTransactionGroup);
				}
			}

			if($origin !== NULL) {
				$h .= $form->hidden('origin', $origin);
			}

			$confirm = ($group['gap'] === 0.0) ?
				p("Vous allez rapprocher {value} transaction de la {sale}. Continuer ?", "Vous allez rapprocher {value} transactions de la {sale}. Continuer ?", $group['count'], ['sale' => lcfirst(\selling\SaleUi::getName($ePaymentSelected['sale']))]) :
				p("Vous allez rapprocher {value} transaction de la {sale}, avec un écart de {gap}. Continuer ?", "Vous allez rapprocher {value} transactions de la {sale}, avec un écart de {gap}. Continuer ?", $group['count'], ['sale' => lcfirst(\selling\SaleUi::getName($ePaymentSelected['sale'])), 'gap' => \util\TextUi::money(abs($group['gap']))]);

			$attributes = [
				'data-confirm' => $confirm,
				'data-waiter' => s("Rapprochement en cours..."),
			];

			if($group['accepted'] === FALSE) {
				$attributes['disabled'] = TRUE;
			}

			$h .= $form->submit(s("Rapprocher"), $attributes);

		$h .= $form->close();

		return $h;

	}

	/** Au livre des recettes, l'écart ne laisse rien à régulariser : il s'annonce comme une information, pas comme un risque. */
	private static function getGapWarningClass(bool $isCashReceipts): string {
		return $isCashReceipts ? 'util-info' : 'util-warning';
	}

	private static function getGapWarning(float $gap, bool $gapBeyond, float $gapMax, bool $isCashReceipts): string {

		if($gapBeyond === FALSE) {
			return '';
		}

		// Au livre des recettes, le maximum ne change pas où va l'écart (`AccountLib::getGapAccountNumber()`) : le texte ne le cite pas
		if($isCashReceipts) {
			return ($gap > 0) ?
				s("L'écart de {value} sera porté en recette.", \util\TextUi::money(abs($gap))) :
				s("L'écart de {value} sera porté en dépense.", \util\TextUi::money(abs($gap)));
		}

		$values = ['amount' => \util\TextUi::money(abs($gap)), 'max' => \util\TextUi::money($gapMax)];

		return s("L'écart de {amount} dépasse l'écart maximum de {max} réglé pour votre structure : il sera porté sur le compte d'attente 471, à régulariser dans votre comptabilité.", $values);

	}

	/**
	 * Une vente de caisse n'a pas de client : c'est le marché qui la porte qui la nomme.
	 */
	private static function getSaleCustomer(\selling\Sale $eSale): \selling\Customer {

		if($eSale->isMarketSale()) {
			return $eSale['marketParent']['customer'];
		} else {
			return $eSale['customer'];
		}

	}

	/**
	 * Un paiement SumUp ne porte aucune référence à sa vente : deux ventes du même montant le même jour
	 * ne se départagent qu'à l'heure. `paidAt` n'en a pas, l'heure est celle de la saisie du règlement
	 * quand elle a eu lieu le jour même, ce qui est le cas d'une vente de caisse réglée au terminal.
	 */
	private static function getPaymentDate(Transaction $eTransaction, \payment\Payment $ePayment): ?string {

		$date = self::getPaymentDay($ePayment);

		if(self::hasPaymentTime($eTransaction, $ePayment)) {
			return \util\DateUi::numeric($ePayment['createdAt'], \util\DateUi::DATE_HOUR_MINUTE);
		}

		return ($date === NULL) ? NULL : \util\DateUi::numeric($date);

	}

	public static function getPaymentDay(\payment\Payment $ePayment): ?string {

		return $ePayment['paidAt'] ?? ($ePayment['sale']->notEmpty() ? $ePayment['sale']['deliveredAt'] : NULL);

	}

	public static function hasPaymentTime(Transaction $eTransaction, \payment\Payment $ePayment): bool {

		$date = self::getPaymentDay($ePayment);

		return (
			$eTransaction['partner'] === Transaction::SUMUP and
			$date !== NULL and
			substr($ePayment['createdAt'], 0, 10) === $date
		);

	}

	private function getReconciliateNote(Register $eRegister, \payment\Payment $ePayment): ?string {

		$notes = [];

		if($eRegister->isCardFallback($ePayment)) {
			$notes[] = \payment\MethodUi::getName($ePayment['method']);
		}

		if($ePayment['status'] === \payment\Payment::NOT_PAID) {
			$notes[] = s("Règlement non payé");
		}

		return ($notes === []) ? NULL : implode(' · ', $notes);

	}

	private function getReconciliateRow(string $input, string $link, ?string $counterparty, ?string $date, ?float $amount, ?string $note = NULL, ?string $gap = NULL): string {

		$h = '<tr>';

			$h .= '<td class="td-min-content">'.$input.'</td>';
			$h .= '<td class="td-min-content">'.$link.'</td>';

			if($counterparty !== NULL) {
				$h .= '<td>'.$counterparty.'</td>';
			}

			$h .= '<td>';
				$h .= $date ?? '';
				if($note !== NULL) {
					$h .= '<br/><small class="color-muted">'.$note.'</small>';
				}
			$h .= '</td>';

			$h .= '<td class="text-end">'.\util\TextUi::money($amount).'</td>';

			if($gap !== NULL) {
				$h .= '<td>'.$gap.'</td>';
			}

		$h .= '</tr>';

		return $h;

	}

	/**
	 * Un versement se rapproche du crédit bancaire correspondant, et non d'un document de vente.
	 * Les mouvements de tous les comptes bancaires sont proposés : Stripe ne permet pas d'identifier
	 * de façon fiable le compte destinataire, c'est donc à l'utilisateur de désigner le bon.
	 *
	 * Sous les mouvements proposés, la saisie manuelle inscrit le versement au cahier quand aucun ne lui
	 * correspond, arrivé sur un compte que la banque ne suit pas : sans elle, le solde du cahier s'écarterait
	 * durablement de celui du compte.
	 */
	public function reconciliateCashflow(Transaction $eTransaction, \Collection $cCashflow, ?string $origin = NULL): \Panel {

		$create = '<a href="'.\structure\StructureUi::urlConnected('/cash/cash:create').'&register='.$eTransaction['register']['id'].'&transaction='.$eTransaction['id'].'" class="btn '.($cCashflow->empty() ? 'btn-primary' : 'btn-outline-primary').'">'.s("Saisir manuellement").'</a>';

		if($cCashflow->empty()) {

			$h = '<p>'.s("Aucune opération bancaire de {amount} depuis le {date}.", [
				'amount' => \util\TextUi::money($eTransaction['amount']),
				'date' => \util\DateUi::numeric($eTransaction->getPayoutBankFrom()),
			]).'</p>';

			$h .= $create;

		} else {

			$form = new \util\FormUi();

			$h = $form->openAjax(\structure\StructureUi::urlConnected('/cash/transaction:doReconciliateCashflow'));

				$h .= $form->hidden('id', $eTransaction['id']);

				if($origin !== NULL) {
					$h .= $form->hidden('origin', $origin);
				}

				$h .= $this->getReconciliateCashflowTable($form, $cCashflow);

				$h .= '<div class="flex-buttons">';
					$h .= $form->submit(s("Rapprocher"), [
						'data-confirm' => s("Confirmez-vous ce rapprochement ?"),
						'data-waiter' => s("Rapprochement en cours..."),
					]);
					$h .= $create;
				$h .= '</div>';

			$h .= $form->close();

		}

		if($eTransaction->isPaidByAccount()) {
			$title = self::getReconciliateTitle($eTransaction);
		} else {
			$title = match($eTransaction['partner']) {
				Transaction::STRIPE => s("Rattacher un versement {icon} Stripe", ['icon' => self::getPartnerIcon(Transaction::STRIPE)]),
				Transaction::SUMUP => s("Rattacher un versement {icon} SumUp", ['icon' => self::getPartnerIcon(Transaction::SUMUP)]),
			};
		}

		return new \Panel(
			id: 'panel-transaction-reconciliate-cashflow',
			title: $title,
			body: $h,
			header: $this->getReconciliateHeader($eTransaction, $title),
		);

	}

	private function getReconciliateCashflowTable(\util\FormUi $form, \Collection $cCashflow): string {

		$h = '<table class="tr-even">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th></th>';
					$h .= '<th>'.s("Compte bancaire").'</th>';
					$h .= '<th>'.s("Libellé").'</th>';
					$h .= '<th>'.s("Date").'</th>';
					$h .= '<th class="text-end">'.s("Montant").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				foreach($cCashflow as $eCashflow) {

					$h .= $this->getReconciliateRow(
						$form->inputRadio('cashflow', $eCashflow['id']),
						encode($eCashflow['account']['description']),
						encode($eCashflow['memo'] ?? $eCashflow['name'] ?? ''),
						\util\DateUi::numeric($eCashflow['date']),
						$eCashflow['amount']
					);

				}

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	private function getReconciliateHeader(Transaction $eTransaction, ?string $title = NULL): string {

		$h = '<h1>'.($title ?? self::getReconciliateTitle($eTransaction)).'</h1>';
		$h .= '<div>'.s("{amount} le {date}", [
			'amount' => \util\TextUi::money($eTransaction->getSignedAmount()),
			'date' => self::getDate($eTransaction),
		]).'</div>';

		return $h;

	}

	private static function getDate(Transaction $eTransaction): string {

		return \util\DateUi::numeric($eTransaction['date'], $eTransaction->isPayout() ? \util\DateUi::DATE : \util\DateUi::DATE_HOUR_MINUTE);

	}

	private static function getReconciliateTitle(Transaction $eTransaction): string {

		if($eTransaction->isPaidByAccount()) {
			return s("Rapprocher un remboursement payé par le Compte pro");
		}

		return match($eTransaction['partner']) {
			Transaction::STRIPE => s("Rapprocher une transaction {icon} Stripe", ['icon' => self::getPartnerIcon(Transaction::STRIPE)]),
			Transaction::SUMUP => s("Rapprocher une transaction {icon} SumUp", ['icon' => self::getPartnerIcon(Transaction::SUMUP)]),
		};

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Transaction::model()->describer($property);

		switch($property) {

			case 'disputeStatus' :
				$d->values = [
					Transaction::OPEN => s("Litige en cours"),
					Transaction::WON => s("Litige gagné"),
					Transaction::LOST => s("Litige perdu"),
				];
				break;

		}

		return $d;

	}

}
?>
