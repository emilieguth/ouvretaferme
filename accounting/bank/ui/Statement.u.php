<?php
namespace bank;

/**
 * Le relevé bancaire : le bouton de la liste des opérations, le panneau qui choisit sa période, et le
 * document.
 *
 * Il suit la bascule « Inclure les annotations » du panneau (planche 3 du 2026-09-26, planche 5 du
 * 2026-09-28) : avec elles, « Relevé bancaire annoté » ; sans elles, « Relevé bancaire ». La mention de tête reste
 * dans les deux cas, parce que le document n'a ni les soldes ni la valeur du relevé de la banque.
 */
class StatementUi {

	public function __construct() {
		\Asset::css('bank', 'statement.css');
		\Asset::js('bank', 'annotation.js');
	}

	public function getTitle(bool $hasAnnotations): string {

		return $hasAnnotations ? s("Relevé bancaire annoté") : s("Relevé bancaire");

	}

	public function getFilename(BankAccount $eBankAccount, string $from, string $to, bool $hasAnnotations): string {

		$arguments = [
			'account' => $this->getAccount($eBankAccount),
			'from' => date('d-m-Y', strtotime($from)),
			'to' => date('d-m-Y', strtotime($to)),
		];

		$name = $hasAnnotations
			? s("Relevé bancaire annoté {account} du {from} au {to}", $arguments)
			: s("Relevé bancaire {account} du {from} au {to}", $arguments);

		return $name.'.pdf';

	}

	/**
	 * Le numéro du compte au plan comptable, ou son nom quand il n'en a pas encore.
	 */
	private function getAccount(BankAccount $eBankAccount): string {

		return $eBankAccount['accountNumber'] ?? new BankAccountUi()->getName($eBankAccount);

	}

	/**
	 * Le nom du compte porte déjà « Compte bancaire » quand il n'a ni numéro ni description
	 * (`BankAccountUi::getName()`) : la mention ne précède que le numéro.
	 */
	private function getAccountMeta(BankAccount $eBankAccount): string {

		if($eBankAccount['accountNumber'] !== NULL) {
			return s("Compte bancaire {value}", encode($eBankAccount['accountNumber']));
		}

		return encode(new BankAccountUi()->getName($eBankAccount));

	}

	/**
	 * Le bouton ouvre le panneau qui choisit la période (planche 5) : il ne porte rien de l'écran.
	 */
	public function getButton(\structure\Structure $eStructure, BankAccount $eBankAccount, string $class = ''): string {

		$h = '<a href="'.$this->getUrl($eStructure, $eBankAccount).'" class="btn btn-outline-secondary'.($class === '' ? '' : ' '.$class).'">';
			$h .= \main\DesignUi::getGestureLabel('file-pdf', s("PDF"));
		$h .= '</a>';

		return $h;

	}

	/** Le panneau qui télécharge le relevé du compte, que le bouton de la tête et la roue du téléphone ouvrent. */
	public function getUrl(\structure\Structure $eStructure, BankAccount $eBankAccount): string {
		return \structure\StructureUi::urlConnected('/bank/statement:panel', $eStructure).'&id='.$eBankAccount['id'];
	}

	/**
	 * Un raccourci remplit les deux dates sur place, sans recharger le panneau (tranché le
	 * 2026-09-28) ; les dates disent la période, aucun raccourci ne reste sélectionné.
	 *
	 * « Inclure les annotations » s'ouvre sur l'affichage de l'écran, que seul le navigateur connaît :
	 * `BankAnnotation.restoreSwitch()` la bascule sur Non quand la liste les masque. Posé sur le groupe
	 * et non sur le formulaire, parce que le cadre du panneau n'est pas rendu par `Lime.Panel` et qu'un
	 * `onrender` n'y serait jamais lu.
	 *
	 * Le formulaire télécharge par `BankStatement`, qui ferme le panneau une fois le fichier reçu ; un
	 * refus répond par ses instructions et le laisse ouvert.
	 */
	public function getPanel(\structure\Structure $eStructure, BankAccount $eBankAccount, string $periodStart, string $periodEnd, array $shortcuts): \Panel {

		$form = new \util\FormUi();

		$dialogOpen = $form->openAjax(\structure\StructureUi::urlConnected('/bank/statement:download', $eStructure), [
			'method' => 'get',
			'class' => 'panel-dialog',
			'data-ajax-download' => '',
			'data-ajax-class' => 'BankStatement',
		]);

			$dialogOpen .= $form->hidden('id', $eBankAccount);

		$period = $form->inputGroup(
			$form->addon(s("Du")).
			$form->date('periodStart', $periodStart).
			$form->addon(s("au")).
			$form->date('periodEnd', $periodEnd)
		);

		$period .= '<fieldset class="mt-1">';
			$period .= '<legend>'.s("Utiliser un raccourci").'</legend>';

			foreach($shortcuts as $shortcut) {

				$period .= '<a class="btn btn-sm btn-outline-primary" data-period-start="'.$shortcut['periodStart'].'" data-period-end="'.$shortcut['periodEnd'].'" onclick="BankStatement.fill(this)">';
					$period .= $this->getShortcut($shortcut);
				$period .= '</a> ';

			}

		$period .= '</fieldset>';

		$h = $form->group(s("Période"), $period, ['data-wrapper' => 'periodStart periodEnd']);

		$h .= $form->group(
			s("Inclure les annotations"),
			$form->switch('annotations', 1, ['labelOn' => s("Oui"), 'labelOff' => s("Non"), 'valueOn' => 1, 'valueOff' => 0]),
			['onrender' => 'BankAnnotation.restoreSwitch(this)']
		);

		$h .= $form->group(content: $form->submit(s("Télécharger le PDF"), ['data-waiter' => s("Génération en cours...")]));

		return new \Panel(
			id: 'panel-bank-statement',
			title: s("Télécharger un relevé bancaire"),
			subTitle: $this->getAccountMeta($eBankAccount),
			dialogOpen: $dialogOpen,
			dialogClose: $form->close(),
			body: $h,
		);

	}

	private function getShortcut(array $shortcut): string {

		if($shortcut['eFinancialYear']->notEmpty()) {
			return s("Exercice {value}", \financialYear\FinancialYearUi::getYear($shortcut['eFinancialYear']));
		}

		if($shortcut['current']) {
			return s("Mois en cours");
		}

		return ucfirst(\util\DateUi::textual($shortcut['periodStart'], \util\DateUi::MONTH_YEAR));

	}

	public function getPdf(\structure\Structure $eStructure, BankAccount $eBankAccount, string $from, string $to, string $date, \Collection $cCashflow, array $totals, bool $hasAnnotations, bool $hasAccounting, bool $isCashReceipts): string {

		$meta = [
			$this->getAccountMeta($eBankAccount),
		];

		if($eBankAccount['iban'] !== NULL) {
			$meta[] = encode(BankAccountUi::getIban($eBankAccount['iban']));
		}

		$meta[] = s("du {from} au {to}", ['from' => \util\DateUi::numeric($from, \util\DateUi::DATE), 'to' => \util\DateUi::numeric($to, \util\DateUi::DATE)]);
		$meta[] = s("édité le {value}", \util\DateUi::numeric($date, \util\DateUi::DATE));

		$h = '<div class="bank-statement">';

			$h .= \main\PdfUi::getHeader();
			$h .= \main\PdfUi::getStructure($eStructure, $this->getTitle($hasAnnotations), implode(' · ', $meta));

			$h .= '<div class="pdf-note bank-statement-mention">';
				$h .= $hasAnnotations
					? s("Ce document ne remplace pas le relevé de votre banque. Il reprend les opérations importées dans Ouvretaferme et leurs annotations.")
					: s("Ce document ne remplace pas le relevé de votre banque. Il reprend les opérations importées dans Ouvretaferme.");
			$h .= '</div>';

			$h .= $this->getTable($cCashflow, $totals, $hasAnnotations, $hasAccounting, $isCashReceipts);

			$h .= '<div class="pdf-note">'.$this->getCount($cCashflow->count(), $totals['annotated'], $hasAnnotations).'</div>';

		$h .= '</div>';

		return $h;

	}

	private function getTable(\Collection $cCashflow, array $totals, bool $hasAnnotations, bool $hasAccounting, bool $isCashReceipts): string {

		$columns = 4 + (int)$hasAccounting;

		$h = '<table class="pdf-table-bordered">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Date").'</th>';
					$h .= '<th>'.s("Libellé").'</th>';
					if($hasAccounting) {
						$h .= '<th>'.($isCashReceipts ? s("Livre des recettes") : s("Comptabilité")).'</th>';
					}
					$h .= '<th class="text-end">'.($isCashReceipts ? s("Sortie") : s("Débit")).'</th>';
					$h .= '<th class="text-end">'.($isCashReceipts ? s("Entrée") : s("Crédit")).'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				if($cCashflow->empty()) {

					$h .= '<tr><td colspan="'.$columns.'">'.s("Aucune opération bancaire sur cette période.").'</td></tr>';

				}

				$month = NULL;

				foreach($cCashflow as $eCashflow) {

					if(substr($eCashflow['date'], 0, 7) !== $month) {

						$month = substr($eCashflow['date'], 0, 7);

						$h .= '<tr class="overview_group-total tr-bold">';
							$h .= '<td colspan="'.$columns.'">'.ucfirst(\util\DateUi::textual($eCashflow['date'], \util\DateUi::MONTH_YEAR)).'</td>';
						$h .= '</tr>';

					}

					$h .= '<tr class="pdf-tr-ml-1">';
						$h .= '<td>'.\util\DateUi::numeric($eCashflow['date'], \util\DateUi::DATE).'</td>';
						$h .= '<td>';
							$h .= encode($eCashflow['memo']);
							if($hasAnnotations) {
								foreach($eCashflow['cAnnotation'] as $eAnnotation) {
									$h .= $this->getAnnotation($eAnnotation);
								}
							}
						$h .= '</td>';
						if($hasAccounting) {
							$h .= '<td><div class="bank-statement-accounting">'.$this->getAccounting($eCashflow).'</div></td>';
						}
						$h .= '<td class="text-end">'.($eCashflow['amount'] < 0 ? \util\TextUi::money(abs($eCashflow['amount'])) : '').'</td>';
						$h .= '<td class="text-end">'.($eCashflow['amount'] >= 0 ? \util\TextUi::money($eCashflow['amount']) : '').'</td>';
					$h .= '</tr>';

				}

				$h .= '<tr class="overview_line tr-bold pdf-tr-title text-upper">';
					$h .= '<td colspan="'.($columns - 2).'">'.s("Totaux").'</td>';
					$h .= '<td class="text-end">'.\util\TextUi::money($totals['debit']).'</td>';
					$h .= '<td class="text-end">'.\util\TextUi::money($totals['credit']).'</td>';
				$h .= '</tr>';

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	/**
	 * Une ligne par source, dans l'ordre de la planche 2 (r1, r3) : les documents rapprochés, un par
	 * ligne, les comptes des écritures, puis le lettrage à l'engagement. Une opération sans rien laisse
	 * la case vide.
	 */
	private function getAccounting(Cashflow $eCashflow): string {

		$lines = [];

		foreach($eCashflow['cReconciliation'] as $eReconciliation) {
			$lines[] = $this->getDocument($eReconciliation);
		}

		if($eCashflow['accounts'] !== []) {
			$lines[] = encode(implode(', ', $eCashflow['accounts']));
		}

		if($eCashflow['letterings'] !== [] and $eCashflow['letteringsPartial'] !== []) {
			$lines[] = s("Lettrage {value}, lettrage partiel {partial}", [
				'value' => encode(implode(', ', $eCashflow['letterings'])),
				'partial' => encode(implode(', ', $eCashflow['letteringsPartial'])),
			]);
		} else if($eCashflow['letterings'] !== []) {
			$lines[] = s("Lettrage {value}", encode(implode(', ', $eCashflow['letterings'])));
		} else if($eCashflow['letteringsPartial'] !== []) {
			$lines[] = s("Lettrage partiel {value}", encode(implode(', ', $eCashflow['letteringsPartial'])));
		}

		if($eCashflow['unletteredAmount'] > 0) {
			$lines[] = s("{value} non lettrés", \util\TextUi::money($eCashflow['unletteredAmount']));
		}

		return implode('<br/>', $lines);

	}

	/**
	 * Le nom du document tel que l'écran le donne (`ReconciliationUi::getName()`), sauf pour une
	 * opération importée dans un cahier de caisse : l'écran dit « Importé dans » suivi du cahier et de
	 * son moyen de paiement en badge, le relevé ne garde que le nom du cahier (planche 2, r1, recette
	 * du maquetteur du 26/09).
	 */
	private function getDocument(Reconciliation $eReconciliation): string {

		if(
			$eReconciliation['source'] === Reconciliation::CASH and
			$eReconciliation['cash']['position'] === NULL
		) {
			return s("Cahier n°{value}", $eReconciliation['cash']['register']['id']);
		}

		return ReconciliationUi::getName($eReconciliation);

	}

	/**
	 * Toutes les annotations, jamais repliées (R7), signées et datées avec l'année : un relevé se
	 * relit longtemps après.
	 */
	private function getAnnotation(Annotation $eAnnotation): string {

		$date = s("le {value}", \util\DateUi::numeric($eAnnotation['createdAt'], \util\DateUi::DATE));

		if($eAnnotation['updatedAt'] !== NULL) {
			$date .= ', '.s("modifiée le {date} à {time}", [
				'date' => \util\DateUi::numeric($eAnnotation['updatedAt'], \util\DateUi::DATE),
				'time' => \util\DateUi::numeric($eAnnotation['updatedAt'], \util\DateUi::TIME_HOUR_MINUTE),
			]);
		}

		$h = '<div class="bank-statement-annotation">';
			$h .= '<b>'.\user\UserUi::name($eAnnotation['createdBy']).'</b> ';
			$h .= '<span class="color-muted">'.$date.'</span><br/>';
			$h .= \util\TextUi::multiline($eAnnotation['text']);
		$h .= '</div>';

		return $h;

	}

	private function getCount(int $nCashflow, int $nAnnotated, bool $hasAnnotations): string {

		if($nCashflow === 0) {
			return s("Aucune opération.");
		}

		$operations = p("{value} opération", "{value} opérations", $nCashflow, ['value' => \util\TextUi::number($nCashflow)]);

		if($hasAnnotations === FALSE) {
			return s("{operations}.", ['operations' => $operations]);
		}

		if($nAnnotated === 0) {
			return s("{operations}, aucune annotée.", ['operations' => $operations]);
		}

		return s("{operations}, {annotated}.", [
			'operations' => $operations,
			'annotated' => p("dont {value} annotée", "dont {value} annotées", $nAnnotated, ['value' => \util\TextUi::number($nAnnotated)]),
		]);

	}

}
?>
