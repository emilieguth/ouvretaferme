<?php
namespace financialYear;

/**
 * L'écran d'affectation du résultat de l'exercice précédent.
 *
 * Reprend la forme de l'inventaire des stocks : un tableau d'une ligne par destination, une ligne
 * d'ajout, et une pièce jointe pour l'exercice. Ce qui diffère tient à la nature de la décision —
 * elle est datée d'un procès-verbal, et la somme des parts doit tomber juste.
 */
class ResultAllocationUi {

	/**
	 * L'affectation s'ouvre en panneau, par-dessus la clôture d'où elle vient.
	 *
	 * Une page pleine faisait quitter l'écran de clôture pour y revenir par une flèche : le geste est
	 * une étape de la clôture, pas une destination. Le panneau garde la liste des points derrière lui
	 * et la croix rend la main là où on était.
	 *
	 * Un accès direct par URL reste possible et affiche le panneau en pleine page : c'est
	 * `SmartPanelTemplate` qui s'en charge, et c'est ce que reçoit le dépôt du procès-verbal, dont la
	 * redirection ne peut pas être ajax.
	 */
	public function panel(
		\structure\Structure $eStructure,
		FinancialYear $eFinancialYear,
		FinancialYear $eFinancialYearPrevious,
		float $result,
		\Collection $cResultAllocation,
		float $remaining,
		array $unallocatedResult,
		array $allocatedResult,
		bool $hasResult,
		int $closingCount = 0,
		array $legalReserve = []
	): \Panel {

		return new \Panel(
			id   : 'panel-financial-year-allocation',
			// Un premier exercice n'a pas son précédent dans le logiciel, donc pas d'année à nommer.
			title: $eFinancialYearPrevious->empty()
				? s("Affectation du résultat")
				: s("Affectation du résultat {year}", ['year' => FinancialYearUi::getYear($eFinancialYearPrevious)]),
			body : $this->index($eStructure, $eFinancialYear, $eFinancialYearPrevious, $result, $cResultAllocation, $remaining, $unallocatedResult, $allocatedResult, $hasResult, $closingCount, $legalReserve),
		);

	}

	public function index(
		\structure\Structure $eStructure,
		FinancialYear $eFinancialYear,
		FinancialYear $eFinancialYearPrevious,
		float $result,
		\Collection $cResultAllocation,
		float $remaining,
		array $unallocatedResult,
		array $allocatedResult,
		bool $hasResult,
		int $closingCount = 0,
		array $legalReserve = []
	): string {

		if(round($result, 2) === 0.0) {
			return $this->getEmpty($eFinancialYearPrevious);
		}

		// Le résultat de l'exercice précédent n'a jamais été porté au compte de résultat : il n'y a
		// rien à y affecter, et écrire l'affectation quand même laisserait le compte 12 débiteur d'un
		// montant que rien n'y a mis. Le bilan d'ouverture est encore à faire, ou il a porté le
		// résultat directement à sa destination.
		if($hasResult === FALSE) {
			return $this->getWithoutResult($eStructure, $eFinancialYear, $eFinancialYearPrevious);
		}

		// Le compte de résultat est soldé : l'affectation a eu lieu, et l'écran n'a plus qu'à la
		// montrer. Même mesure que le contrôle de clôture, qui annonçait « résultat affecté » pendant
		// que cet écran invitait encore à le répartir.
		if($unallocatedResult === []) {
			return $this->getRecorded($eStructure, $eFinancialYear, $eFinancialYearPrevious, $result, $allocatedResult);
		}

		$form = new \util\FormUi();

		// Le JS sert à la ligne d'ajout, que tout le monde a. Il était chargé depuis le formulaire de
		// dépôt du procès-verbal, qui n'existe pas en entreprise individuelle : le bouton « Ajouter un
		// compte » y était donc inerte.
		\Asset::js('financialYear', 'allocation.js');

		$isIndividual = $eFinancialYear->isIndividual();

		// Les règles en tête, et seulement pour qui n'a pas encore mené deux clôtures : au-delà, elles
		// occupent le haut de l'écran sans rien apprendre à personne. Ce que la réserve légale demande
		// de cet exercice-ci reste affiché, lui, puisqu'il change d'une année à l'autre.
		$explanation = ($closingCount < 2) ? $this->getExplanation($eFinancialYearPrevious, $isIndividual) : '';
		$legalReserveNotice = $this->getLegalReserveNotice($eStructure, $eFinancialYear, $legalReserve);

		$h = ($explanation !== '' or $legalReserveNotice !== '')
			? '<div class="util-block-info">'.$legalReserveNotice.$explanation.'</div>'
			: '';

		// Le formulaire s'ouvre avant l'en-tête : la date du procès-verbal s'y trouve, et c'est lui
		// qui l'enregistre en même temps que la répartition.
		$h .= $form->openAjax(\structure\StructureUi::urlConnected('/financialYear/allocation:doUpdateCollection', $eStructure), ['id' => 'account-allocation', 'autocomplete' => 'off']);

			$h .= $form->hidden('structure', $eStructure['id']);
			$h .= $form->hidden('id', $eFinancialYear['id']);

			// Ce qu'il reste à répartir d'un côté, ce qui l'a décidé de l'autre : les deux moitiés de
			// la même question, et rien ne justifie de les empiler.
			//
			// Pas d'assemblée en entreprise individuelle, donc ni date de procès-verbal ni pièce à
			// joindre : le résultat revient à l'exploitant, et l'écriture se pose au premier jour
			// écrivable de l'exercice. Demander un procès-verbal qui n'existe pas serait une impasse.
			if($isIndividual) {

				$h .= $this->getCounter($eFinancialYearPrevious, $result, $remaining);

			} else {

				$h .= '<div class="financial-year-allocation-header">';
					$h .= $this->getCounter($eFinancialYearPrevious, $result, $remaining, $legalReserve);
					$h .= $this->getDecision($form, $eStructure, $eFinancialYear, $eFinancialYearPrevious);
				$h .= '</div>';

			}

			$h .= '<div class="stick-sm">';

				$h .= '<table class="tr-even tr-hover">';

					$h .= '<thead>';
						$h .= '<tr>';
							$h .= '<th>'.s("Compte").'</th>';
							$h .= '<th class="text-end td-min-content">'.s("Part affectée").'</th>';
							$h .= '<th class="td-min-content"></th>';
						$h .= '</tr>';
					$h .= '</thead>';

					foreach($cResultAllocation as $accountLabel => $eResultAllocation) {
						$h .= $this->getLine($eStructure, $eFinancialYear, $form, (string)$accountLabel, $eResultAllocation);
					}

					// Une fois l'affectation enregistrée, la ligne vierge est repliée derrière le bouton :
					// un tableau qui porte déjà des destinations n'a pas à traîner une ligne vide, qui
					// se lit comme une saisie oubliée. Tant que rien n'est enregistré, elle reste
					// ouverte — sinon le premier geste serait un clic pour rien.
					$h .= $this->getAddLine($form, $remaining, $cResultAllocation->notEmpty());

				$h .= '</table>';

			$h .= '</div>';

			$h .= $this->getRowTemplate($form);

			$h .= '<div class="mt-2 financial-year-actions">';
				$h .= $form->submit(s("Enregistrer l'affectation et créer les écritures"), ['class' => 'btn btn-primary btn-lg']);
				// Le bouton ouvre la ligne vierge quand elle est repliée, et la fige quand elle porte
				// déjà une destination. Un seul libellé pour un seul geste : ajouter une destination.
				// Masqué quand la ligne est ouverte et vide, où il n'aurait rien à faire.
				$h .= '<a class="btn btn-outline-primary'.($cResultAllocation->notEmpty() ? '' : ' hide').'" data-allocation-add onclick="FinancialYearAllocation.addRow()">'.s("Ajouter un compte").'</a>';
			$h .= '</div>';

		$h .= $form->close();

		// Le formulaire de dépôt, vide : ses champs vivent dans la carte ci-dessus et le désignent
		// par l'attribut form. Deux formulaires ne s'imbriquent pas, et celui-ci ne peut pas être
		// ajax — c'est un envoi de fichier qui recharge la page, comme l'import OFX.
		if($isIndividual === FALSE) {
			$h .= $this->getFileForm($eStructure, $eFinancialYear);
		}

		return $h;

	}

	/**
	 * Le compteur : ce qu'il reste à répartir, et l'ampleur de ce qui l'est déjà.
	 *
	 * util-figure-* et util-progress du design system, sans tuile : la carte donne déjà la surface. La barre ne se lit pas
	 * seule — sa documentation le dit — d'où le décompte chiffré qui l'accompagne toujours.
	 */
	private function getCounter(FinancialYear $eFinancialYearPrevious, float $result, float $remaining, array $legalReserve = []): string {

		$total = abs($result);
		$allocated = round($total - $remaining, 2);
		$remaining = round($remaining, 2);

		// Un reste positif est la répartition en cours, pas une erreur : seul le dépassement du résultat
		// s'alerte, et le compte juste, seul état qui permet d'enregistrer, se voit en vert.
		if($remaining === 0.0) {
			$remainingClass = ' color-success';
		} else if($remaining < 0.0) {
			$remainingClass = ' color-danger';
		} else {
			$remainingClass = '';
		}

		// Le total part en attribut : le compteur se recalcule à la frappe, faute de quoi il ne
		// vaudrait jamais que 0 % ou 100 % — on ne peut enregistrer qu'une répartition complète.
		// onrender plutôt qu'un écouteur de navigation.wakeup : le recalcul ne concerne que cet
		// élément, et un écouteur global tournerait sur toutes les navigations ajax du produit pour
		// un seul écran. Il se déclenche aussi au premier affichage, ce que wakeup ne garantissait
		// pas.
		$h = '<div class="util-card" id="account-allocation-counter" onrender="FinancialYearAllocation.refresh();" '.attr('data-total', $total).'>';

			$h .= '<div class="financial-year-allocation-counter">';

				$h .= '<div>';
					$h .= '<div class="util-figure-value'.$remainingClass.'" data-allocation-remaining>'.\util\TextUi::money($remaining).'</div>';
					$h .= '<div class="util-figure-label">'.s("Reste à affecter").'</div>';
					$h .= '<div class="util-figure-variation">'.s("sur {result} de {previous}", [
						'result' => $result >= 0
							? s("un bénéfice de {value}", \util\TextUi::money($total))
							: s("une perte de {value}", \util\TextUi::money($total)),
						'previous' => FinancialYearUi::getPreviousName($eFinancialYearPrevious),
					]).'</div>';
				$h .= '</div>';

				$h .= '<div class="financial-year-allocation-progress">';

					$h .= \main\DesignUi::getProgress([[$allocated, 'accounting', ['data-allocation-bar']]], $total);

					$h .= '<div class="util-figure-variation">'.s("{value} réparti", '<span data-allocation-allocated>'.\util\TextUi::money($allocated).'</span>').'</div>';

				$h .= '</div>';

				// Le prélèvement de la réserve légale se lit à côté de ce qu'il reste à répartir, puisqu'il
				// en est une part. Une réserve déjà pleine n'en demande aucun, ce que dit le bloc d'information.
				if($legalReserve !== [] and $legalReserve['isFull'] === FALSE) {

					$h .= '<div>';
						$h .= '<div class="util-figure-value">'.\util\TextUi::money($legalReserve['due']).'</div>';
						$h .= '<div class="util-figure-label">'.s("Réserve légale, au compte n°{account}", ['account' => \account\AccountSetting::LEGAL_RESERVE_CLASS]).'</div>';
						$h .= '<div class="util-figure-variation">'.s("au moins, <link>article L232-10 du code de commerce</link>", ['link' => '<a href="'.encode($legalReserve['url']).'" target="_blank">']).'</div>';
					$h .= '</div>';

				}

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Ce que le compteur ne peut pas dire de la réserve légale : qu'elle est déjà pleine, que le
	 * capital manque pour en calculer le plafond, ou que le compte qui doit la recevoir n'existe pas
	 * encore au plan de la structure.
	 */
	private function getLegalReserveNotice(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $legalReserve): string {

		if($legalReserve === []) {
			return '';
		}

		if($legalReserve['isFull']) {
			return '<p>'.s("La réserve légale atteint le dixième du capital social, aucun prélèvement n'est obligatoire.").'</p>';
		}

		$h = '';

		if($legalReserve['hasAccount'] === FALSE) {
			$h .= '<p>'.s("Le compte n°{account} qui reçoit la réserve légale est à créer dans votre <link>plan de comptes</link>.", [
				'account' => \account\AccountSetting::LEGAL_RESERVE_CLASS,
				'link' => '<a href="'.\structure\StructureUi::urlConnected('/account/:create', $eStructure).'&class=106&financialYear='.$eFinancialYear['id'].'">',
			]).'</p>';
		}

		if($legalReserve['capital'] === 0.0) {
			$h .= '<p>'.s("Aucun capital n'est enregistré au compte n°101, le plafond ne peut donc pas se calculer.").'</p>';
		}

		return $h;

	}

	/**
	 * Les règles que l'écran ne montre pas : d'où vient le montant, qui décide, à quelle date s'écrivent
	 * les écritures. Le geste lui-même ne s'explique pas, le compteur de ce qui reste à répartir le porte.
	 */
	private function getExplanation(FinancialYear $eFinancialYearPrevious, bool $isIndividual): string {

		if($isIndividual) {

			$h = '<p>'.s("Le résultat de {previous} est resté à votre compte de résultat, et l'affectation le solde.", [
				'previous' => FinancialYearUi::getPreviousName($eFinancialYearPrevious),
			]).'</p>';

			$h .= '<p>'.s("Les écritures sont passées pour vous au premier jour de l'exercice où vos écritures ne sont pas verrouillées.").'</p>';

			return $h;

		}

		return '<p>'.s("L'affectation du résultat de {previous} doit être décidée lors de votre assemblée générale. En indiquant ces informations, les écritures seront passées pour vous à la date de votre procès-verbal.", [
			'previous' => FinancialYearUi::getPreviousName($eFinancialYearPrevious),
		]).'</p>';

	}

	private function getLine(\structure\Structure $eStructure, FinancialYear $eFinancialYear, \util\FormUi $form, string $accountLabel, ResultAllocation $eResultAllocation): string {

		$urlJournal = \structure\StructureUi::urlJournal($eStructure, $eFinancialYear);

		$h = '<tr>';

			// L'intitulé sous le numéro : un « 11900000 » nu ne se lit pas. L'élément du compte est
			// préparé par le Lib — l'UI ne va pas chercher sa donnée.
			$eAccount = $eResultAllocation['eAccount'] ?? new \account\Account();

			$h .= '<td>';
				$h .= '<a href="'.$urlJournal.'/grand-livre?accountLabel='.$accountLabel.'">'.encode($accountLabel).'</a>';
				if($eAccount->notEmpty()) {
					$h .= '<br /><span class="color-muted">'.encode($eAccount['description']).'</span>';
				}
			$h .= '</td>';

			$h .= '<td class="text-end td-min-content">';
				$h .= '<div class="financial-year-amount" data-wrapper="amount['.$accountLabel.']">';
					$h .= $form->inputGroup(
						$form->number('amount['.$accountLabel.']', $eResultAllocation['amount'], [
							'step' => '0.01',
							'min' => 0,
							'class' => 'text-end',
						]).
						$form->unit(s("€"))
					);
				$h .= '</div>';
			$h .= '</td>';

			// Retrait à l'écran seulement : toutes les lignes partagent un seul groupe d'écritures,
			// celui qui solde le compte de résultat en une fois. Supprimer une ligne côté serveur
			// emporterait le groupe entier — la jambe d'équilibre comprise — et laisserait les autres
			// lignes en base avec un hash qui ne désigne plus rien. L'affectation se réenregistre
			// d'un bloc, et record() retire les destinations absentes.
			$h .= '<td class="text-end td-min-content">';

				$h .= '<a class="btn btn-only-icon btn-outline-danger" onclick="FinancialYearAllocation.removeRow(this)">'.\Asset::icon('x-lg').'</a>';

			$h .= '</td>';

		$h .= '</tr>';

		return $h;

	}

	/**
	 * La ligne d'ajout, pré-remplie du reste à affecter : dans le cas courant — une seule destination
	 * pour tout le résultat — il n'y a plus qu'à valider.
	 */
	private function getAddLine(\util\FormUi $form, float $remaining, bool $folded): string {

		$h = '<tr data-allocation-addline'.($folded ? ' class="hide"' : '').'>';

			$h .= '<td>';
				$h .= '<div data-wrapper="accountLabel">';
					$h .= $form->dynamicField(new ResultAllocation(), 'accountLabel', function($d) {
						$d->label = NULL;
					});
				$h .= '</div>';
			$h .= '</td>';

			$h .= '<td class="text-end td-min-content" data-allocation-new '.attr('data-account-label-size', mb_strlen(\account\AccountLabelLib::pad('1'))).'>';
				$h .= '<div class="financial-year-amount" data-wrapper="newAmount">';
					$h .= $form->inputGroup(
						$form->number('newAmount', $remaining > 0 ? $remaining : NULL, [
							'step' => '0.01',
							'min' => 0,
							'class' => 'text-end',
						]).
						$form->unit(s("€"))
					);
				$h .= '</div>';
			$h .= '</td>';

			$h .= '<td class="td-min-content"></td>';

		$h .= '</tr>';

		return $h;

	}

	/**
	 * Le gabarit d'une ligne ajoutée sans recharger.
	 *
	 * Sans lui, la ligne d'ajout ne sert qu'une fois : on ne pourrait répartir qu'entre une seule
	 * destination par enregistrement, alors que le cas qui motive cet écran est justement le GAEC
	 * qui répartit entre ses associés.
	 */
	private function getRowTemplate(\util\FormUi $form): string {

		$h = '<template id="account-allocation-template">';

			$h .= '<tr data-allocation-row="__account__">';

				$h .= '<td>';
					$h .= '<span>__account__</span>';
					$h .= '<br /><span class="color-muted" data-allocation-description></span>';
				$h .= '</td>';

				$h .= '<td class="text-end td-min-content">';
					$h .= '<div class="financial-year-amount" data-wrapper="amount[__account__]">';
						$h .= $form->inputGroup(
							$form->number('amount[__account__]', NULL, [
								'step' => '0.01',
								'min' => 0,
								'class' => 'text-end',
							]).
							$form->unit(s("€"))
						);
					$h .= '</div>';
				$h .= '</td>';

				$h .= '<td class="text-end td-min-content">';
					$h .= '<a class="btn btn-only-icon btn-outline-danger" onclick="FinancialYearAllocation.removeRow(this)">'.\Asset::icon('x-lg').'</a>';
				$h .= '</td>';

			$h .= '</tr>';

		$h .= '</template>';

		return $h;

	}

	/**
	 * La décision de l'assemblée : sa date, et la pièce qui la prouve, dans une même carte.
	 *
	 * Les deux vont ensemble — la date dit quand l'assemblée a décidé, le procès-verbal l'atteste —
	 * et deux traitements visuels différents les feraient lire comme deux sujets sans rapport. Le
	 * champ de dépôt désigne son formulaire par l'attribut form : celui-ci ne peut pas s'imbriquer
	 * dans le formulaire d'affectation, et sans cet attribut il faudrait choisir entre la bonne
	 * composition et le bon balisage.
	 */
	private function getDecision(\util\FormUi $form, \structure\Structure $eStructure, FinancialYear $eFinancialYear, FinancialYear $eFinancialYearPrevious): string {

		$h = '<div class="util-card">';

			$h .= '<div class="financial-year-allocation-decision">';

				$h .= '<div>';
					$h .= $form->dynamicFieldset($eFinancialYear, 'allocationDate', function($d) {
						$d->label = s("Date du procès-verbal");
						// Rattache l'erreur au champ plutôt qu'au bandeau global : le nom du fail est
						// lu par lime.js pour trouver [data-wrapper~="allocationDate"].
						$d->wrapper = 'allocationDate';
						$d->asterisk = TRUE;
					});
				$h .= '</div>';

				$h .= '<div>';
					$h .= $this->getFileField($form, $eStructure, $eFinancialYear);
				$h .= '</div>';

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le procès-verbal joint, isolé de la carte de décision : il reste déposable après coup.
	 *
	 * Une affectation figée ne se remodifie plus, mais la pièce qui l'atteste s'ajoute encore. Elle
	 * ne touche à aucune écriture, et rien ne justifierait qu'un exercice reste sans son procès-verbal
	 * parce qu'il a été affecté avant d'être scanné.
	 */
	private function getFileField(\util\FormUi $form, \structure\Structure $eStructure, FinancialYear $eFinancialYear): string {

		$eFile = $eFinancialYear['eFile'] ?? new File();
		$eProofOperation = $eFinancialYear['eProofOperation'];

		$hasDocument = ($eProofOperation->notEmpty() or $eFile->notEmpty());

		$h = '<fieldset>';
			$h .= '<legend>'.s("Procès-verbal joint").'</legend>';

			// Le fichier à gauche, ce qu'on peut en faire à droite : getActionBar() pousse les
			// deux groupes aux extrémités. La paire de droite est elle aussi une rangée et non
			// util-card-buttons, qui aligne en start — les deux boutons xs se seraient
			// calés en haut du bouton de téléchargement, plus grand qu'eux.
			$download = '';

			if($eProofOperation->notEmpty()) {

				$download = '<a href="'.\proof\ProofUi::urlDownload($eProofOperation['proof']).'" data-ajax-download data-waiter class="btn btn-outline-primary">'.\Asset::icon('download').' '.encode($eProofOperation['proof']['fileName']).'</a>';

			} else if($eFile->notEmpty()) {

				$url = \structure\StructureUi::urlConnected('/financialYear/allocation:downloadFile', $eStructure).'&id='.$eFinancialYear['id'];

				$download = '<a href="'.$url.'" data-ajax-download data-waiter class="btn btn-outline-primary">'.\Asset::icon('download').' '.encode($eFile['name']).'</a>';

			}

			$change = '';

			if($eFinancialYear['allocationFileChangeable']) {

				$choose = $form->file('allocationFile', [
					'id' => 'account-allocation-file-input',
					'class' => 'hide',
					'form' => 'account-allocation-file',
					'onchange' => 'FinancialYearAllocation.uploadFile(this);',
				]);

				$choose .= '<label id="label-allocation-file" class="btn btn-outline-primary btn-xs" data-waiter="'.s("Envoi en cours...").'" onclick="FinancialYearAllocation.chooseFile();">';
					$choose .= $hasDocument ? s("Remplacer") : s("Choisir un fichier");
				$choose .= '</label>';

				$change = \main\DesignUi::getActionBar(
					$choose,
					$hasDocument ? new \util\FormUi()->button(
						s("Supprimer"),
						[
							'class' => 'btn btn-outline-primary btn-xs',
							'data-ajax' => \structure\StructureUi::urlConnected('/financialYear/allocation:doDeleteFile', $eStructure),
							'post-id' => $eFinancialYear['id'],
							'data-confirm' => s("Voulez-vous supprimer ce procès-verbal ?"),
						]
					) : ''
				);

			}

			$h .= \main\DesignUi::getActionBar($download, $change);

		$h .= '</fieldset>';

		return $h;

	}

	/** Le formulaire de dépôt, réduit à ses champs cachés : le reste vit dans la carte de décision. */
	private function getFileForm(\structure\Structure $eStructure, FinancialYear $eFinancialYear): string {

		$form = new \util\FormUi();

		$h = $form->openAjax(\structure\StructureUi::urlConnected('/financialYear/allocation:doFile', $eStructure), ['id' => 'account-allocation-file', 'binary' => TRUE]);

			$h .= $form->hidden('structure', $eStructure['id']);
			$h .= $form->hidden('id', $eFinancialYear['id']);

		$h .= $form->close();

		return $h;

	}

	/**
	 * L'affectation déjà faite, en lecture seule.
	 *
	 * Le compte de résultat est soldé : la décision a été prise et les écritures sont passées, que
	 * ce soit depuis cet écran, par OpeningLib, par un import FEC ou à la main. L'écran ne la
	 * remodifie pas — le produit ne sait défaire que les écritures qu'il a écrites lui-même, et
	 * réenregistrer par-dessus les autres doublerait le résultat sur les comptes de destination.
	 *
	 * La répartition affichée est donc lue aux écritures et non à nos lignes, qui n'existent que
	 * pour les affectations passées ici : sans cela, l'écran d'une comptabilité reprise par FEC
	 * annoncerait une affectation faite sans rien pouvoir en montrer.
	 */
	private function getRecorded(
		\structure\Structure $eStructure,
		FinancialYear $eFinancialYear,
		FinancialYear $eFinancialYearPrevious,
		float $result,
		array $allocatedResult
	): string {

		$urlJournal = \structure\StructureUi::urlJournal($eStructure, $eFinancialYear);

		$content = '<p>'.s("Votre compte de résultat est soldé : le résultat de {previous} a rejoint ses comptes de destination.", ['previous' => FinancialYearUi::getPreviousName($eFinancialYearPrevious)]).'</p>';

		$content .= '<p>'.s("Cette affectation ne se modifie plus depuis cet écran. Pour la corriger, reprenez les écritures dans <link>votre livre journal</link>.", [
			'link' => '<a href="'.$urlJournal.'">',
		]).'</p>';

		$h = \main\DesignUi::getStartPoster(
			title: s("Le résultat de {previous} est affecté", ['previous' => FinancialYearUi::getPreviousName($eFinancialYearPrevious)]),
			content: $content
		);

		// Un cabinet peut avoir affecté le résultat dans le bilan d'ouverture lui-même, sans jamais
		// mouvementer le compte 12 : il n'y a alors pas de répartition à isoler, et l'affiche
		// ci-dessus dit déjà tout ce qu'on sait.
		if($allocatedResult !== []) {
			$h .= $this->getRecordedTable($urlJournal, $eFinancialYearPrevious, $result, $allocatedResult);
		}

		// Le procès-verbal reste déposable : c'est une pièce, elle ne touche à aucune écriture. Sa
		// date, elle, ne se saisit plus — elle voyageait avec la répartition, dans le formulaire qui
		// vient de fermer.
		if($eFinancialYear->isIndividual() === FALSE) {

			\Asset::js('financialYear', 'allocation.js');

			$h .= '<div class="util-card">';

				$h .= '<div class="financial-year-allocation-decision">';

					// Un fieldset et non une liste de définition : le procès-verbal joint en est un, et
					// deux traitements différents feraient lire la date et sa pièce comme deux sujets
					// sans rapport. C'est aussi ce que rend dynamicFieldset() sur l'écran de saisie.
					$h .= '<div>';
						$h .= '<fieldset>';
							$h .= '<legend>'.s("Date du procès-verbal").'</legend>';
							$h .= ($eFinancialYear['allocationDate'] === NULL)
								? '<span class="color-muted">'.s("Non renseignée").'</span>'
								: \util\DateUi::numeric($eFinancialYear['allocationDate'], \util\DateUi::DATE);
						$h .= '</fieldset>';
					$h .= '</div>';

					$h .= '<div>';
						$h .= $this->getFileField(new \util\FormUi(), $eStructure, $eFinancialYear);
					$h .= '</div>';

				$h .= '</div>';

			$h .= '</div>';

			$h .= $this->getFileForm($eStructure, $eFinancialYear);

		}

		return $h;

	}

	/** La répartition écrite, compte par compte, et son total qui doit retomber sur le résultat. */
	private function getRecordedTable(string $urlJournal, FinancialYear $eFinancialYearPrevious, float $result, array $allocatedResult): string {

		// Un premier exercice n'a pas son précédent dans le logiciel, donc pas d'année à nommer.
		if($result >= 0) {
			$label = $eFinancialYearPrevious->empty()
				? s("Bénéfice affecté")
				: s("Bénéfice {year} affecté", ['year' => FinancialYearUi::getYear($eFinancialYearPrevious)]);
		} else {
			$label = $eFinancialYearPrevious->empty()
				? s("Perte affectée")
				: s("Perte {year} affectée", ['year' => FinancialYearUi::getYear($eFinancialYearPrevious)]);
		}

		$h = '<div class="stick-sm">';

			$h .= '<table class="tr-even tr-hover">';

				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th>'.s("Compte").'</th>';
						$h .= '<th class="text-end td-min-content">'.s("Part affectée").'</th>';
					$h .= '</tr>';
				$h .= '</thead>';

				$h .= '<tbody>';

					foreach($allocatedResult as $accountLabel => $allocated) {

						$eAccount = $allocated['eAccount'];

						$h .= '<tr>';

							$h .= '<td>';
								$h .= '<a href="'.$urlJournal.'/grand-livre?accountLabel='.$accountLabel.'">'.encode($accountLabel).'</a>';
								if($eAccount->notEmpty()) {
									$h .= '<br /><span class="color-muted">'.encode($eAccount['description']).'</span>';
								}
							$h .= '</td>';

							$h .= '<td class="text-end td-min-content">'.\util\TextUi::money($allocated['total']).'</td>';

						$h .= '</tr>';

					}

				$h .= '</tbody>';

				$h .= '<tfoot>';
					$h .= '<tr>';
						// Le résultat de l'exercice, et non la somme des parts : si les deux divergent,
						// c'est le compte 12 qui a été soldé par autre chose qu'une affectation, et
						// c'est cet écart-là qu'il faut voir.
						$h .= '<th>'.$label.'</th>';
						$h .= '<th class="text-end td-min-content">'.\util\TextUi::money(abs($result)).'</th>';
					$h .= '</tr>';
				$h .= '</tfoot>';

			$h .= '</table>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le résultat de l'exercice précédent n'est pas arrivé au compte de résultat.
	 *
	 * L'écran ne peut ni inviter à affecter — l'écriture rendrait le compte 12 débiteur d'un montant
	 * que rien n'y a porté — ni annoncer une affectation faite, puisqu'il ne sait pas si elle l'a
	 * été. Il dit donc ce qu'il mesure, et renvoie au grand livre où cela se vérifie.
	 */
	private function getWithoutResult(\structure\Structure $eStructure, FinancialYear $eFinancialYear, FinancialYear $eFinancialYearPrevious): string {

		$urlJournal = \structure\StructureUi::urlJournal($eStructure, $eFinancialYear);

		return \main\DesignUi::getBlockEmpty(s("Rien à affecter"), [
			s("Votre compte de résultat n'a rien reçu sur cet exercice : le résultat de {previous} n'y a pas été porté.", ['previous' => FinancialYearUi::getPreviousName($eFinancialYearPrevious)]),
			s("Deux explications, et le <link>grand livre</link> les départage : votre bilan d'ouverture reste à faire, ou il a porté le résultat directement à sa destination. Dans les deux cas, il n'y a rien à affecter depuis cet écran.", [
				'link' => '<a href="'.$urlJournal.'/grand-livre">',
			]),
		]);

	}

	/**
	 * Un résultat nul : il n'y a rien à affecter. On le dit plutôt que de montrer un tableau vide,
	 * qui laisserait croire à une panne. Sans exercice précédent dans le logiciel, un résultat nul
	 * veut dire que l'ouverture n'a rien porté au compte 12.
	 */
	private function getEmpty(FinancialYear $eFinancialYearPrevious): string {

		$content = $eFinancialYearPrevious->empty()
			? s("Cet exercice est le premier de votre comptabilité.")
			: s("Le résultat de l'exercice {year} est nul, il n'y a rien à affecter.", ['year' => FinancialYearUi::getYear($eFinancialYearPrevious)]);

		return \main\DesignUi::getBlockEmpty(s("Rien à affecter"), $content);

	}


	/**
	 * Les destinations se cherchent par autocomplétion sur plusieurs racines à la fois : le plan
	 * agricole compte les reports à nouveau, les réserves, le compte de l'exploitant et autant de
	 * comptes courants d'associés que la structure en a créés. Une liste déroulante les mélangerait.
	 */
	public static function p(string $property): \PropertyDescriber {

		$d = ResultAllocation::model()->describer($property, [
			'accountLabel' => s("Compte"),
			'amount' => s("Part affectée"),
		]);

		switch($property) {

			case 'accountLabel':
				$d->autocompleteBody = [
					'classPrefixes' => array_map(strval(...), ResultAllocationLib::DESTINATION_CLASSES),
				];
				new \account\AccountUi()->query($d, \structure\Structure::getConnected());
				$d->placeholder = s("Ajouter un compte…");
				break;

		}

		return $d;

	}

}
?>
