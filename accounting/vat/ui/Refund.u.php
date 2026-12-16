<?php
namespace vat;

/**
 * La demande de remboursement de crédit de TVA : le 3517DDR qui accompagne le 3517-S et le 3517-AGR, le 3519
 * qui accompagne la CA3.
 *
 * La demande se remplit dans un panneau ouvert sous la case du montant demandé. Le montant se reprend dans le
 * panneau, qui porte tous les refus, et se recopie dans la case à l'enregistrement de la demande : il
 * s'enregistre ensuite avec le formulaire, et c'est la seule donnée de la demande qui vive dans data.
 */
class RefundUi {

	public function getTitle(): string {
		return s("Demande de remboursement de crédit de TVA");
	}

	/**
	 * Le nom du formulaire de la demande, qui dépend de la déclaration qu'elle accompagne.
	 */
	public function getFormName(Declaration $eDeclaration): string {

		return match($eDeclaration['cerfa']) {
			Declaration::CA12, Declaration::CA12A => s("3517DDR"),
			Declaration::CA3 => s("3519"),
		};

	}

	/**
	 * La déclaration que la demande accompagne, nommée par son formulaire et sa période, les annuelles comprises.
	 */
	public function getDeclarationName(Declaration $eDeclaration): string {

		return s("{cerfa} du {from} au {to}", [
			'cerfa' => DeclarationUi::p('cerfa')->values[$eDeclaration['cerfa']],
			'from' => \util\DateUi::numeric($eDeclaration['from']),
			'to' => \util\DateUi::numeric($eDeclaration['to']),
		]);

	}

	public function getFilename(Declaration $eDeclaration): string {

		return s("demande-remboursement-tva-{from}-{to}", ['from' => $eDeclaration['from'], 'to' => $eDeclaration['to']]).'.pdf';

	}

	/**
	 * Ce que la demande fera du remboursement, au futur : elle n'est pas encore déposée.
	 */
	public function getMethod(Declaration $eDeclaration): string {

		return match($eDeclaration['refundMethod']) {
			Declaration::BANK => $eDeclaration['refundBankAccount']->notEmpty()
				? s("Versement sur {value}", encode($eDeclaration['refundBankAccount']['description']))
				: s("Versement sur le compte bancaire"),
			Declaration::IMPUTATION => s("Imputation sur une échéance future"),
		};

	}

	/**
	 * La carte sous la case du montant demandé : une étape à faire tant que la demande n'est pas complète,
	 * puis ce que la demande porte.
	 *
	 * Elle n'existe que sur une déclaration enregistrée dont le crédit est remboursable : le panneau
	 * enregistre la demande sur la déclaration, et contrôle le montant contre le crédit enregistré.
	 */
	public function getAction(\structure\Structure $eStructure, Declaration $eDeclaration, string $requestedField): string {

		if($eDeclaration->exists() === FALSE or $eDeclaration->getRefundMaximum() <= 0) {
			return '';
		}

		\Asset::js('vat', 'refund.js');

		$isComplete = $eDeclaration->isRefundComplete();

		// Un remboursement arrivé sans la demande d'Ouvretaferme a été demandé ailleurs : plus rien à compléter
		if($isComplete === FALSE and ($eDeclaration->acceptRefund() === FALSE or $eDeclaration['refundReceived'] === TRUE)) {
			return '';
		}

		$h = '';

		if($isComplete) {

			$title = s("Demande de remboursement complète");
			$h .= '<p>'.encode($eDeclaration['refundApplicant']).' · '.$this->getMethod($eDeclaration).'</p>';

		} else {

			$title = s("Demande de remboursement à compléter");
			$h .= '<p>'.s("Le remboursement se demande sur le formulaire {form}, à joindre à la télédéclaration.", ['form' => $this->getFormName($eDeclaration)]).'</p>';

		}

		$h .= '<div class="flex-buttons">';

			if($eDeclaration->acceptRefund()) {

				$h .= '<a class="btn btn-outline-primary" data-url="'.\structure\StructureUi::urlConnected('/vat/declaration:updateRefund', $eStructure).'&id='.$eDeclaration['id'].'" data-field="'.$requestedField.'" onclick="VatRefund.open(this)">';
					$h .= $isComplete ? s("Modifier la demande") : s("Compléter la demande");
				$h .= '</a>';

			}

			if($eDeclaration->acceptDownloadRefund()) {
				$h .= $this->getDownload($eStructure, $eDeclaration, s("PDF"), 'btn btn-outline-primary');
			}

		$h .= '</div>';

		// L'id va sur une enveloppe et non sur la carte : declaration.v.php remplace #vat-refund-action par outerHtml,
		// et un id sur la carte nicherait la grille du helper dans la précédente à chaque enregistrement
		return '<div id="vat-refund-action">'.\main\DesignUi::getAccentCard($isComplete ? 'success' : 'todo', NULL, $title, $h, margin: 'mt-1 mb-2').'</div>';

	}

	/**
	 * La rangée de la demande dans la fiche de la déclaration : son montant, puis le PDF quand elle est complète, un renvoi
	 * au formulaire tant que le remboursement n'est pas arrivé.
	 */
	public function getRecordItem(\structure\Structure $eStructure, Declaration $eDeclaration, string $cerfaUrl): string {

		if($eDeclaration->exists() === FALSE or $eDeclaration->getRefundRequested() <= 0) {
			return '';
		}

		$amount = \util\TextUi::money($eDeclaration->getRefundRequested(), precision: 0);

		$value = '<b>'.s("{amount} demandés", ['amount' => $amount]).'</b>';

		if($eDeclaration['refundReceived'] === TRUE) {
			$value .= '<div class="util-annotation">'.s("Le remboursement de {amount} est arrivé.", ['amount' => $amount]).'</div>';
		}

		if($eDeclaration->acceptDownloadRefund()) {
			$action = $this->getDownload($eStructure, $eDeclaration, s("PDF de la demande"), 'btn btn-sm btn-outline-primary');
		} else if($eDeclaration['refundReceived'] === TRUE) {
			// Un remboursement arrivé sans la demande d'Ouvretaferme a été demandé ailleurs : plus rien à compléter
			$action = '';
		} else {
			$action = '<a href="'.$cerfaUrl.'">'.s("Compléter la demande").'</a>';
		}

		return \main\DesignUi::getRecordItem(s("Remboursement"), $value, $action, 'util-record-item-action-below');

	}

	private function getDownload(\structure\Structure $eStructure, Declaration $eDeclaration, string $label, string $class): string {

		return '<a href="'.\structure\StructureUi::urlConnected('/vat/declaration:downloadRefund', $eStructure).'&id='.$eDeclaration['id'].'" data-ajax-download data-waiter class="'.$class.'">'.\Asset::icon('download').' '.$label.'</a>';

	}

	public function update(\structure\Structure $eStructure, Declaration $eDeclaration): \Panel {

		$form = new \util\FormUi();

		$eBankAccount = $eDeclaration['refundBankAccount'];

		$isBank = ($eDeclaration['refundMethod'] !== Declaration::IMPUTATION);

		$dialogOpen = $form->openAjax(\structure\StructureUi::urlConnected('/vat/declaration:doUpdateRefund', $eStructure), [
			'id' => 'vat-refund',
			'class' => 'panel-dialog',
			'data-check-url' => \structure\StructureUi::urlConnected('/vat/declaration:doCheckRefund', $eStructure),
		]);

			$dialogOpen .= $form->hidden('id', $eDeclaration['id']);

		$h = $form->group(
			s("Remboursement demandé"),
			$form->inputGroup($form->number('refundAmount', $eDeclaration['refundAmount'], ['min' => 0, 'step' => 1]).$form->unit('€'))
				.\util\FormUi::info(s("Crédit remboursable : {value}", \util\TextUi::money($eDeclaration->getRefundMaximum(), precision: 0))),
			// Le cadre du panneau n'est pas rendu par Lime.Panel : un onrender n'y serait jamais lu
			['data-wrapper' => 'refundAmount', 'onrender' => 'VatRefund.init(this.closest("form"))']
		);

		$h .= $form->dynamicGroups($eDeclaration, ['refundEvent', 'refundApplicant', 'refundQuality', 'refundMethod']);

		$h .= '<div data-refund="bank" class="'.($isBank ? '' : 'hide').'">';

			$h .= $form->dynamicGroup($eDeclaration, 'refundBankAccount', function(\PropertyDescriber $d) use($eBankAccount) {
				$hasIban = ($eBankAccount->notEmpty() and $eBankAccount['iban'] !== NULL);
				$d->after = \util\FormUi::info(
					$hasIban ? s("IBAN {value}", \bank\BankAccountUi::getIban($eBankAccount['iban'])) : '',
					$hasIban ? '' : 'hide',
					'vat-refund-iban-known'
				);
			});

			$h .= '<div data-refund="iban" class="'.(($eBankAccount->notEmpty() and $eBankAccount['iban'] === NULL) ? '' : 'hide').'">';
				$h .= $form->dynamicGroup($eBankAccount->empty() ? new \bank\BankAccount(['iban' => NULL]) : $eBankAccount, 'iban');
			$h .= '</div>';

		$h .= '</div>';

		$h .= $form->dynamicGroup($eDeclaration, 'refundPlace');

		return new \Panel(
			id: 'panel-vat-refund',
			title: s("Demande de remboursement"),
			subTitle: s("{form} · {declaration}", [
				'form' => $this->getFormName($eDeclaration),
				'declaration' => $this->getDeclarationName($eDeclaration),
			]),
			dialogOpen: $dialogOpen,
			dialogClose: $form->close(),
			body: $h,
			footer: $form->submit(s("Enregistrer la demande")),
		);

	}

	/**
	 * Le corps du document, à la charte des documents comptables. Les libellés reprennent ceux du formulaire
	 * officiel, qui ne sont pas ceux de l'écran : le document se recopie case par case sur impots.gouv.fr.
	 *
	 * @param \structure\Structure $eStructure La personne qui demande le remboursement (FinancialYearLib::getDeclarant())
	 */
	public function getPdf(\structure\Structure $eStructure, Declaration $eDeclaration): string {

		$money = fn(float $value) => \util\TextUi::money($value, precision: 0);
		$yesNo = fn(bool $value) => $value ? s("Oui") : s("Non");

		$h = \main\PdfUi::getHeader();

		$h .= \main\PdfUi::getStructure(
			$eStructure,
			$this->getTitle(),
			s("{form} · déclaration {declaration}", [
				'form' => $this->getFormName($eDeclaration),
				'declaration' => $this->getDeclarationName($eDeclaration),
			]).($eStructure['siret'] === NULL ? '' : ' · '.s("SIRET {value}", encode($eStructure['siret'])))
		);

		$h .= '<table class="pdf-table-bordered">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Demande de remboursement").'</th>';
					$h .= '<th class="text-end">'.s("Montant").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				foreach($this->getPdfAmounts($eDeclaration) as [$label, $value, $strong]) {
					$h .= '<tr'.($strong ? ' class="tr-bold"' : '').'>';
						$h .= '<td>'.$label.'</td>';
						$h .= '<td class="text-end">'.$money($value).'</td>';
					$h .= '</tr>';
				}

			$h .= '</tbody>';

		$h .= '</table>';

		$event = ($eDeclaration['refundEvent'] === NULL)
			? s("Aucun")
			: s("{event} le {date}", ['event' => DeclarationUi::p('refundEvent')->values[$eDeclaration['refundEvent']], 'date' => \util\DateUi::numeric($eDeclaration['refundEventDate'])]);

		$iban = ($eDeclaration['refundIban'] === NULL) ? '' : \bank\BankAccountUi::getIban($eDeclaration['refundIban']);

		$place = ($eDeclaration['refundPlace'] === NULL)
			? s("Le {date}", \util\DateUi::numeric($eDeclaration['refundAt'], \util\DateUi::DATE))
			: s("{place}, le {date}", ['place' => encode($eDeclaration['refundPlace']), 'date' => \util\DateUi::numeric($eDeclaration['refundAt'], \util\DateUi::DATE)]);

		$h .= '<table class="pdf-table-bordered">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th colspan="2">'.s("Le soussigné").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';
				$h .= '<tr><td>'.s("Nom et prénom du demandeur").'</td><td>'.encode($eDeclaration['refundApplicant']).'</td></tr>';
				$h .= '<tr><td>'.s("Qualité du demandeur").'</td><td>'.encode($eDeclaration['refundQuality']).'</td></tr>';
				$h .= '<tr class="tr-bold"><td>'.s("Demande le remboursement de la somme de").'</td><td>'.$money($eDeclaration->getRefundRequested()).'</td></tr>';
				$h .= '<tr><td>'.s("À créditer au compte désigné").'</td><td>'.$yesNo($eDeclaration['refundMethod'] === Declaration::BANK).'</td></tr>';
				$h .= '<tr><td>'.s("À imputer sur une échéance future (formulaire 3516)").'</td><td>'.$yesNo($eDeclaration['refundMethod'] === Declaration::IMPUTATION).'</td></tr>';
				$h .= '<tr><td>'.s("Référence du compte, en cas de première demande ou de nouveau compte").'</td><td>'.$iban.'</td></tr>';
				$h .= '<tr><td>'.s("Cession, cessation, décès, entrée dans un groupe TVA").'</td><td>'.$event.'</td></tr>';
				$h .= '<tr><td>'.s("Fait à").'</td><td>'.$place.'</td></tr>';
			$h .= '</tbody>';

		$h .= '</table>';

		$h .= \main\PdfUi::getFooter(
			$eStructure,
			note: s("Document établi le {date}, à télédéclarer avec la déclaration {cerfa} sur impots.gouv.fr.", [
				'date' => \util\DateUi::numeric(\Clock::date(), \util\DateUi::DATE),
				'cerfa' => DeclarationUi::p('cerfa')->values[$eDeclaration['cerfa']],
			])
		);

		return $h;

	}

	/**
	 * Les montants du cadre de remboursement, avec les numéros de ligne du formulaire qui les porte.
	 *
	 * @return array<array{string, float, bool}>
	 */
	private function getPdfAmounts(Declaration $eDeclaration): array {

		$data = $eDeclaration['data'];
		$requested = $eDeclaration->getRefundRequested();

		return match($eDeclaration['cerfa']) {
			Declaration::CA12 => [
				[s("a · Crédit remboursable dégagé à la clôture de l'année ou de l'exercice (ligne 29)"), (float)$data['reimburse-a'], FALSE],
				[s("b · Excédent de versement dégagé (ligne 34)"), (float)$data['reimburse-b'], FALSE],
				[s("c · Maximum remboursable (a + b)"), (float)$data['reimburse-c'], FALSE],
				[s("d · Remboursement demandé"), $requested, TRUE],
				[s("e · Crédit reportable (c - d)"), (float)$data['reimburse-e'], FALSE],
			],
			Declaration::CA12A => [
				[s("Ligne 42 · Crédit remboursable dégagé à la clôture de l'année ou de l'exercice (ligne 24)"), (float)$data['reimburse-a'], FALSE],
				[s("Ligne 43 · Excédent de versement dégagé (ligne 29)"), (float)$data['reimburse-b'], FALSE],
				[s("Ligne 44 · Maximum remboursable (lignes 42 + 43)"), (float)$data['reimburse-c'], FALSE],
				[s("Ligne 45 · Remboursement demandé"), $requested, TRUE],
				[s("Ligne 46 · Crédit reportable (lignes 44 - 45)"), (float)$data['reimburse-e'], FALSE],
			],
			Declaration::CA3 => [
				[s("Crédit de TVA de la déclaration (ligne 25)"), (float)$data['0705'], FALSE],
				[s("Montant du remboursement demandé (ligne 26)"), $requested, TRUE],
				[s("Crédit à reporter sur la prochaine déclaration (ligne 27)"), (float)$data['8003'], FALSE],
			],
		};

	}

}
?>
