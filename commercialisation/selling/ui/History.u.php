<?php
namespace selling;

class HistoryUi {

	public function getCircles(Sale $eSale, \Collection $cHistory): string {

		$cHistoryShow = $cHistory
			->find(fn($eHistory) => in_array($eHistory['event']['fqn'], [
				'sale-created',
				'sale-draft',
				'sale-confirmed',
				'sale-prepared',
				'sale-delivered',
				'sale-basket',
				'sale-expired',
				'sale-canceled'
			]), preserveKeys: FALSE);

		$circles = [];

		foreach($cHistoryShow as $position => $eHistory) {

			if(
				$eHistory['event']['fqn'] === 'sale-basket' and
				$position > 0
			) {
				continue;
			}

			$circle = '<div class="sale-circle sale-preparation-status-'.substr($eHistory['event']['fqn'], strlen('sale-')).'">';
				$circle .= $this->getSaleEventName($eSale, $eHistory) ?? $eHistory['event']['name'];
				$circle .= '<br/>'.\util\DateUi::numeric($eHistory['date'], \util\DateUi::DAY_MONTH);
			$circle .= '</div>';

			$circles[] = $circle;

		}

		$circles = array_reverse($circles);

		$h = '<div class="sale-circles mb-2">';
			$h .= implode(' '.\Asset::icon('arrow-right-short').' ', $circles);
		$h .= '</div>';

		return $h;

	}

	/**
	 * L'entrée dans Livré d'une vente qui ne livre rien se nomme comme son état (`SaleUi::getDeliveredName()`). NULL
	 * laisse le nom de l'événement.
	 */
	private function getSaleEventName(Sale $eSale, History $eHistory): ?string {

		if($eHistory['event']['fqn'] === 'sale-delivered') {
			return SaleUi::getDeliveredName($eSale);
		}

		return NULL;

	}

	/**
	 * L'historique en frise, pour une colonne étroite, du plus récent au plus ancien : un point teinté par
	 * événement, puis sa date et son heure suivies de l'auteur, et le commentaire en précision.
	 */
	public function getRows(\Collection $cHistory, Invoice $eInvoice = new Invoice()): string {

		$stepItems = '';

		foreach($cHistory as $eHistory) {

			$details = [\util\DateUi::numeric($eHistory['date'], \util\DateUi::DATE_HOUR_MINUTE)];

			if($eHistory['user']->notEmpty()) {
				$details[] = s("par {value}", $eHistory['user']->getName());
			}

			$tint = $this->getTint($eHistory);

			$stepContent = '<div>'.$this->getEventName($eHistory, $eInvoice).'</div>';
			$stepContent .= '<div class="util-annotation">'.implode(' · ', $details).'</div>';
			if($eHistory['comment']) {
				$stepContent .= '<div class="util-annotation">'.encode($eHistory['comment']).'</div>';
			}
			$stepItems .= \main\DesignUi::getProcedureStep($stepContent, tint: $tint);

		}

		$h = \main\DesignUi::getProcedure($stepItems, 'dots', class: 'mb-0');

		return $h;

	}

	/**
	 * Le libellé d'un événement. La création d'un avoir dit son montant et mène à la vente d'avoir, quand la ligne
	 * vient avec la vente qu'elle désigne (`HistoryLib::getByInvoice()`). Une vente effacée sans passer par
	 * `SaleLib::delete()` revient avec son seul identifiant, sans montant : la ligne garde alors le nom de l'événement.
	 * Un rapprochement ou un passage en comptabilité mène à son opération, à sa ligne de caisse ou à ses écritures
	 * (`getEventUrl()`).
	 */
	protected function getEventName(History $eHistory, Invoice $eInvoice = new Invoice()): string {

		if(
			$eHistory['event']['fqn'] === 'invoice-credit-note-created' and
			$eHistory['sale']->notEmpty() and
			$eHistory['sale']->offsetExists('priceIncludingVat') and
			$eHistory['sale']['priceIncludingVat'] !== NULL
		) {
			$name = s("Création d'un avoir de {value}", \util\TextUi::money(abs($eHistory['sale']['priceIncludingVat'])));

			// La facture s'ouvre aussi au rôle comptabilité, que la page d'une vente refuse
			if(\structure\Structure::getConnected()->canSelling()) {
				return '<a href="'.SaleUi::url($eHistory['sale']).'">'.$name.'</a>';
			} else {
				return $name;
			}
		}

		$url = $this->getEventUrl($eHistory, $eInvoice);

		if($url !== NULL) {
			return '<a href="'.$url.'">'.$eHistory['event']['name'].'</a>';
		}

		return $eHistory['event']['name'];

	}

	/**
	 * L'adresse où mène la ligne d'un rapprochement bancaire ou en caisse, ou d'un passage en comptabilité de
	 * `$eInvoice`, ou NULL : l'opération bancaire ou la ligne du cahier de caisse que le règlement de la ligne porte, ou
	 * le jeu d'écritures du règlement ou de la facture. Côté vente, l'historique est le seul endroit où la facture
	 * mène à sa comptabilité. La ligne ne mène qu'à ce que la facture et ses
	 * règlements portent encore : un rapprochement défait, des écritures retirées ou un règlement passé à une autre
	 * pièce laissent un libellé seul, comme leur ligne de retrait. Et seulement pour qui
	 * consulte la comptabilité de la structure, que les deux écrans demandent.
	 */
	public function getEventUrl(History $eHistory, Invoice $eInvoice): ?string {

		if(
			$eInvoice->empty() or
			in_array($eHistory['event']['fqn'], ['invoice-bank-reconciled', 'invoice-cash-reconciled', 'invoice-payment-accounted', 'invoice-accounted'], TRUE) === FALSE or
			$eInvoice['structure']->canAccounting() === FALSE
		) {
			return NULL;
		}

		if($eHistory['event']['fqn'] === 'invoice-accounted') {
			return ($eInvoice['accountingHash'] === NULL) ? NULL : self::getHashUrl($eInvoice['structure'], $eInvoice['accountingHash']);
		}

		if($eHistory['payment']->empty()) {
			return NULL;
		}

		$cPayment = $eInvoice['cPayment']->find(fn(\payment\Payment $ePayment) => $ePayment->is($eHistory['payment']));

		if($cPayment->empty()) {
			return NULL;
		}

		$ePayment = $cPayment->first();

		return match($eHistory['event']['fqn']) {
			'invoice-bank-reconciled' => $ePayment['cashflow']->empty() ? NULL : \structure\StructureUi::urlBankOperations($eInvoice['structure']).'?id='.$ePayment['cashflow']['id'],
			'invoice-cash-reconciled' => ($ePayment['cash']->empty() or $ePayment['cashStatus'] !== \payment\Payment::VALID) ? NULL : \structure\StructureUi::urlCash($ePayment['register'], $eInvoice['structure']).'&id='.$ePayment['cash']['id'].'#cash-'.$ePayment['cash']['id'],
			'invoice-payment-accounted' => ($ePayment['accountingHash'] === NULL) ? NULL : self::getHashUrl($eInvoice['structure'], $ePayment['accountingHash']),
		};

	}

	private static function getHashUrl(\structure\Structure $eStructure, string $hash): string {
		return \structure\StructureUi::urlConnected('/journal/livre-journal', $eStructure).'&hash='.$hash.'&financialYearReset';
	}

	/**
	 * La teinte du point d'un événement, reprise d'une teinte de badge : celle de badge-info pour une création,
	 * de badge-success pour un envoi ou un paiement, de badge-canceled pour une annulation ou un geste comptable
	 * défait, et celle de la comptabilité pour un rapprochement ou un passage en comptabilité. Un événement sans
	 * teinte garde celle de util-procedure-dots.
	 */
	protected function getTint(History $eHistory): ?string {

		return match($eHistory['event']['fqn']) {
			'invoice-created', 'sale-created' => 'var(--secondary-on-white, var(--secondary))',
			'invoice-delivered', 'shop-payment-link-succeeded' => 'var(--success)',
			'invoice-bank-reconciled', 'invoice-cash-reconciled', 'invoice-accounted', 'invoice-payment-accounted' => 'var(--accounting)',
			'invoice-canceled', 'invoice-bank-unreconciled', 'invoice-cash-unreconciled', 'invoice-unaccounted', 'invoice-payment-unaccounted' => 'var(--muted)',
			default => NULL
		};

	}

	public function getList(Sale|Invoice $eElement, \Collection $cHistory) {

		if(
			($eElement instanceof Sale and $eElement->isComposition()) or
			$cHistory->empty()
		) {
			return '';
		}

		$h = '<h3>'.s("Historique").'</h3>';

		if($eElement instanceof Sale) {
			$h .= $this->getCircles($eElement, $cHistory);
		}

		$h .= '<div class="util-overflow-sm stick-xs">';

			$h .= '<table class="table-unstyled tr-bordered">';

				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th>'.s("Date").'</th>';
						$h .= '<th>'.s("Événement").'</th>';
						$h .= '<th>'.s("Par").'</th>';
					$h .= '</tr>';
				$h .= '</thead>';
				$h .= '<tbody>';

					foreach($cHistory as $eHistory) {

						$h .= '<tr>';

							$h .= '<td class="td-min-content">';
								$h .= \util\DateUi::numeric($eHistory['date']);
							$h .= '</td>';

							$h .= '<td>';
								$h .= ($eElement instanceof Sale ? $this->getSaleEventName($eElement, $eHistory) : NULL) ?? $this->getEventName($eHistory);
								if($eHistory['comment']) {
									$h .= '<div class="util-annotation color-muted">';
										$h .= encode($eHistory['comment']);
									$h .= '</div>';
								}
							$h .= '</td>';

							$h .= '<td>';
								$h .= $eHistory['user']->empty() ? '-' : $eHistory['user']->getName();
							$h .= '</td>';

						$h .= '</tr>';

					}

				$h .= '</tbody>';

			$h .= '</table>';

		$h .= '</div>';

		return $h;

	}

}
