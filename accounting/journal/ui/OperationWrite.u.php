<?php
namespace journal;

class OperationWriteUi {

	public function __construct() {
		\Asset::css('company', 'company.css');
		\Asset::css('journal', 'journal.css');
	}

	/**
	 * Les bornes des champs de date d'une écriture.
	 *
	 * Au livre des recettes, une date postérieure à l'exercice y ouvre l'exercice suivant
	 * (`OperationLib::prepareOperations()`) : la borne haute refuserait le formulaire dans le
	 * navigateur, avant même que la requête ne parte.
	 *
	 * Les trois champs de date la partagent, date d'écriture comme date de règlement. Ne la lever que
	 * sur la première ne débloque rien : l'écran recopie la date de l'écriture dans le règlement
	 * (`journal/static/js/operation.js`), et c'est alors ce second champ qui invalide le formulaire.
	 */
	private static function getDateBounds(\financialYear\FinancialYear $eFinancialYear): array {

		$bounds = ['min' => $eFinancialYear['startDate']];

		if($eFinancialYear->isCashReceipts() === FALSE) {
			$bounds['max'] = $eFinancialYear['endDate'];
		}

		return $bounds;

	}

	/**
	 * Panneau de modification en masse : un champ, et les groupes d'écritures qu'il va toucher.
	 *
	 * Le récapitulatif n'est pas décoratif. La sélection se fait sur une ligne par groupe, la
	 * modification porte sur le groupe entier : c'est ici que l'utilisateur voit les écritures
	 * qu'il n'a pas cochées et qui vont changer avec les autres.
	 */
	public function updatePropertyCollection(\structure\Structure $eStructure, array $properties, \Collection $cOperation, \Collection $cJournalCode, Operation $eOperationCommon): \Panel {

		$form = new \util\FormUi();

		$dialogOpen = $form->openAjax(
			\structure\StructureUi::urlConnected('/journal/operation:doUpdateProperty', $eStructure),
			[
				'id' => 'journal-operation-property',
				'class' => 'panel-dialog',
			],
		);

		$property = first($properties);

		$h = '';

		if($property === 'document') {
			$h .= \main\DesignUi::getCallout('info', $eStructure['eFinancialYear']->isCashReceipts() ?
				s("Le numéro de la facture ou du ticket relie vos écritures à leur justificatif.") :
				s("La pièce comptable est l'identifiant de la pièce justificative de vos écritures. Cette identification vous permet de faire plus facilement le lien entre vos écritures comptables et le justificatif."));
		}

		// La sélection ne désigne qu'une écriture par groupe, la modification porte sur le groupe
		// entier : c'est ce que l'avertissement dit, et il vaut pour les quatre propriétés. Sur une
		// écriture seule il n'y a rien à écraser, et il n'aurait rien à dire.
		if($cOperation->count() > 1) {

			$h .= '<div class="util-block-warning">';
				$h .= match($property) {
					'journalCode' => s("Attention, le nouveau journal s'appliquera aux {value} écritures ci-dessous. Si vous souhaitez modifier une seule écriture, rendez-vous sur sa fiche pour le modifier.", $cOperation->count()),
					'document' => s("Attention, la nouvelle pièce comptable s'appliquera aux {value} écritures ci-dessous. Si vous souhaitez modifier une seule écriture, rendez-vous sur sa fiche pour la modifier.", $cOperation->count()),
					'thirdParty' => s("Attention, le nouveau tiers s'appliquera aux {value} écritures ci-dessous. Si vous souhaitez modifier une seule écriture, rendez-vous sur sa fiche pour le modifier.", $cOperation->count()),
					'description' => s("Attention, le nouveau libellé s'appliquera aux {value} écritures ci-dessous. Si vous souhaitez modifier une seule écriture, rendez-vous sur sa fiche pour le modifier.", $cOperation->count()),
				};
			$h .= '</div>';

		}

		$h .= '<h3>'.s("Récapitulatif des écritures concernées").'</h3>';

		$h .= new JournalUi()->list($eStructure, NULL, $cOperation, eFinancialYearSelected: $eStructure['eFinancialYear'], readonly: TRUE, columnsSelected: ($property === 'document' ? ['document'] : []));

		$h .= '<h3>'.match($property) {
			'journalCode' => s("Nouveau journal"),
			'document' => $eStructure['eFinancialYear']->isCashReceipts() ? s("Nouveau n° de facture ou de ticket") : s("Nouvelle pièce comptable"),
			'thirdParty' => s("Nouveau tiers"),
			'description' => s("Nouveau libellé"),
		}.'</h3>';

		foreach($properties as $propertyField) {

			$h .= $form->dynamicGroup($eOperationCommon, $propertyField, match($propertyField) {
				'journalCode' => function($d) use($cJournalCode) {
					$d->values = $cJournalCode;
				},
				default => NULL,
			});

			$h .= $form->hidden('property[]', $propertyField);

		}

		foreach($cOperation as $eOperationSelected) {
			$h .= $form->hidden('ids[]', $eOperationSelected['id']);
		}

		$dialogClose = $form->close();
		$footer = $form->submit(s("Enregistrer"));

		return new \Panel(
			id: 'panel-journal-operations-property',
			title: match($property) {
				'journalCode' => s("Modifier le journal"),
				'document' => $eStructure['eFinancialYear']->isCashReceipts() ? s("Modifier le n° de facture ou de ticket") : s("Modifier la pièce comptable"),
				'thirdParty' => s("Modifier le tiers"),
				'description' => s("Modifier le libellé"),
			},
			dialogOpen: $dialogOpen,
			dialogClose: $dialogClose,
			body: $h,
			footer: $footer,
		);
	}

	/**
	 * $assetAcquisitions dit ce qui retient le groupe (OperationLib::getAssetAcquisitions()) : le panneau
	 * dit alors pourquoi il ne peut pas supprimer, plutôt que d'offrir un geste que le serveur refuserait
	 * (un refus se dit avant le geste, DesignUi::getDeletePanel()).
	 */
	public function getDelete(\structure\Structure $eStructure, \Collection $cOperation, Operation $eOperation, array $assetAcquisitions): \Panel {

		\Asset::css('bank', 'cashflow.css');

		// Au livre, la saisie entière, TVA comprise, est une écriture : aucun libellé du panneau ne compte les lignes du groupe
		$isCashReceipts = $eStructure['eFinancialYear']->isCashReceipts();

		$title = $isCashReceipts ?
			s("Supprimer une écriture") :
			p("Supprimer une écriture comptable", "Supprimer un groupe d'écritures comptables", $cOperation->count());

		if($assetAcquisitions !== []) {
			$refusal = OperationUi::getAssetAcquisitionRefusal($assetAcquisitions['assets'], $assetAcquisitions['acceptUnattach']);
			return \main\DesignUi::getDeletePanel('panel-operation-delete', $title, '', [], [], '', '', $refusal);
		}

		$form = new \util\FormUi();

		$dialogOpen = $form->openAjax(
			\structure\StructureUi::urlConnected('/journal/operation:doDelete'),
			[
				'id' => 'operation-delete','class' => 'panel-dialog',]
		);

		$h = $form->hidden('structure', $eStructure['id']);
		$h .= $form->hidden('id', $eOperation['id']);
		$h .= $form->hidden('origin', GET('origin'));

		$h .= '<div class="bg-background">';
			$h .= new \journal\JournalUi()->list($eStructure, NULL, $cOperation, $eStructure['eFinancialYear'], readonly: TRUE);
		$h .= '</div>';

		$consequences = [
			['icon' => 'trash', 'text' => $isCashReceipts ?
				s("<b>L'écriture ci-dessus</b> sera supprimée.") :
				p("<b>L'écriture comptable ci-dessus</b> sera supprimée.", "<b>Les {value} écritures comptables ci-dessus</b> seront supprimées.", $cOperation->count())]
		];

		if($eOperation['cash']->notEmpty()) {
			$consequences[] = ['icon' => 'cash-coin', 'text' => $isCashReceipts ?
				s("<b>L'opération du cahier de caisse</b> à l'origine de cette écriture sortira du livre des recettes, et devra être réimportée.") :
				p("<b>L'opération du cahier de caisse</b> à l'origine de cette écriture sortira de la comptabilité, et devra être réimportée.", "<b>L'opération du cahier de caisse</b> à l'origine de ces écritures sortira de la comptabilité, et devra être réimportée.", $cOperation->count())];
		}

		$h .= \main\DesignUi::getWeigh(
			'danger',
			'trash',
			$isCashReceipts ?
				s("Supprimer l'écriture") :
				p("Supprimer l'écriture comptable", "Supprimer les {value} écritures comptables", $cOperation->count()),
			NULL,
			$consequences,
			[],
			FALSE
		);

		return new \Panel(
			id         : 'panel-operation-delete',
			title      : $title,
			dialogOpen : $dialogOpen,
			dialogClose: $form->close(),
			body       : $h,
			header     : '<h1>'.$title.'</h1>',
			footer     : $form->submit(
				$isCashReceipts ?
					s("Supprimer l'écriture") :
					p("Supprimer l'écriture comptable", "Supprimer les {value} écritures comptables", $cOperation->count()),
				[
					'id' => 'submit-delete-operation',
					'class' => 'btn btn-danger',
					'data-waiter' => s("Suppression en cours..."),
				],
			),
		);
	}

	public function formatOperationForUpdate(\bank\Cashflow $eCashflow, \Collection $cOperation): \Collection {

		// Formattage des opérations (association de la TVA avec son écriture d'origine + ne pas mettre l'opération de banque)
		$cOperationFormatted = new \Collection();
		$linkedOperationIds = [];

		//Cas particulier des comptes en 409x : ne pas afficher l'écriture en 4458 et remettre l'écriture originale en HT
		$cOperationRegulVat = $cOperation->find(fn($e) => (
			// L'opération courante doit être une écriture en 4458
			\account\AccountLabelLib::isFromClass($e['accountLabel'], \account\AccountSetting::VAT_TO_REGULATE_CLASS) and
			$e['operation']->notEmpty() and
			// L'opération parente doit être une 409 ou une 419
			\account\AccountLabelLib::isDeposit($cOperation[$e['operation']['id']]['accountLabel'] ?? '')
		));

		if($cOperationRegulVat->notEmpty()) {
			foreach($cOperationRegulVat as $eOperationRegulVat) {
				$cOperation->offsetUnset($eOperationRegulVat['id']); // Ne pas afficher
				$cOperation[$eOperationRegulVat['operation']['id']]['amount'] -= $eOperationRegulVat['amount']; // Remettre le montant HT

			}
		}

		// Les écritures de TVA, relevées avant le parcours : chacune est portée par son écriture d'origine,
		// qu'elle la précède ou la suive dans le groupe. Une saisie la crée après, mais une reprise peut
		// l'avoir insérée avant. Affichée comme une ligne, elle postait son identifiant et la modification
		// réécrivait sur elle l'écriture d'origine, qui gardait alors un lien vers une ligne effacée.
		// L'autoliquidation en pose deux (TVA déductible intracommunautaire + TVA due) : les deux sont
		// absorbées par leur écriture d'origine, sinon la contrepartie s'afficherait comme une écriture à saisir.
		$cOperationVatLinked = $cOperation->find(fn($e) => (
			$e['operation']->notEmpty() and
			$cOperation->offsetExists($e['operation']['id']) and
			\account\AccountLabelLib::isFromClass($e['accountLabel'], \account\AccountSetting::VAT_CLASS)
		));

		$linkedOperationIds = array_merge($linkedOperationIds, $cOperationVatLinked->getIds());

		foreach($cOperation as $eOperation) {

			if(in_array($eOperation['id'], $linkedOperationIds)) {
				continue;
			}

			// L'opération de banque est automatiquement gérée
			if(
				$eCashflow->notEmpty() and
				abs($eOperation['amount']) === abs($eCashflow['amount']) and
				$eOperation['accountNumber'] === $eCashflow['account']['accountNumber']
			) {
				$linkedOperationIds[] = $eOperation['id'];
				continue;
			}

			$cOperationVAT = $cOperationVatLinked->find(fn($e) => $e['operation']['id'] === $eOperation['id']);

			if($cOperationVAT->notEmpty()) {

				$eOperationVAT = $cOperationVAT->first();
				$eOperation['vatAmount'] = $eOperationVAT['amount'];
				$eOperation['vatOperation'] = $eOperationVAT;
			}

			$cOperationFormatted->append($eOperation);

		}

		return $cOperationFormatted;
	}

	/**
	 * $hasCommon ajoute la date, la pièce et le tiers communs à toutes les écritures, que le JS
	 * recopie sur chacune (Operation.spreadCommon()) ; $isCommon dit si le formulaire s'ouvre ainsi,
	 * ce que seule la page sait, les valeurs pouvant déjà diverger d'une écriture à l'autre.
	 *
	 * $additional (la trame) part en tête, hors du bloc : il remplit les écritures, il n'en est pas
	 * une propriété. Le paiement vient de l'opération bancaire : connu, il se lit en une ligne qui
	 * l'ouvre à la demande, et ses champs restent dans le formulaire, repliés, pour être postés.
	 * $isPaymentDateFixed dit que le serveur pose lui-même la date de paiement (un groupe d'opérations
	 * bancaires prend celle de la dernière) : elle se lit, elle ne se saisit pas.
	 */
	public function getOperationGeneral(\financialYear\FinancialYear $eFinancialYear, \Collection $cPaymentMethod, \Collection $cJournalCode, array $defaultValues, \util\FormUi $form, string $for, bool $isFromCashflow, ?int $nextDocument = NULL, string $additional = '', bool $hasCommon = FALSE, bool $isCommon = TRUE, bool $isPaymentDateFixed = FALSE, ?string $dateFixed = NULL): string {

		if($isFromCashflow === FALSE and $eFinancialYear->isCashReceipts()) {
			return $additional;
		}

		$ePaymentMethod = $defaultValues['paymentMethod'] ?? new \payment\Method();
		$hasPaymentMethod = ($ePaymentMethod->notEmpty() and $cPaymentMethod->offsetExists($ePaymentMethod['id']));

		$h = $additional;

		$h .= '<fieldset class="form-fieldset form-fieldset-notched operation-general"'.(($hasCommon and $isCommon) ? ' data-common' : '').(($isFromCashflow and $hasPaymentMethod) ? ' data-payment-folded' : '').'>';
		$h .= '<legend>'.($hasCommon ? ($eFinancialYear->isCashReceipts() ? s("Pour toutes les lignes") : s("Pour toutes les écritures")) : s("Informations générales")).'</legend>';

		$h .= '<div class="operation-general-fields operation-general-main'.($hasCommon ? ' operation-general-main-common' : '').'">';

			if($hasCommon) {
				$h .= $this->getOperationCommon($eFinancialYear, $form, $dateFixed);
			}

			if($eFinancialYear->isCashReceipts() === FALSE) {

				$eJournalCode = $cJournalCode[$defaultValues['journalCode'] ?? ''] ?? new JournalCode();

				// Un journal présélectionné remplit la pièce comme un journal choisi. À la création, il vient de
				// l'écriture préremplie et non de l'utilisateur : le choix d'une trame peut le remplacer.
				$updateDocument = 'Operation.updateDocument('.($nextDocument ?? 'null').')';

				$attributes = ['onchange' => $updateDocument, 'onrender' => $updateDocument];

				if($for === 'create' and $eJournalCode->notEmpty()) {
					$attributes['data-descended'] = $eJournalCode['id'];
				}

				$h .= '<fieldset>';
					$h .= '<legend>'.\journal\OperationUi::p('journalCode').'</legend>';
					$h .= $form->select(
						'journalCode',
						$cJournalCode,
							$eJournalCode,
						$attributes,
					);
					$h .= $form->hidden('journal-auto', join(',', $cJournalCode->find(fn($e) => $e['documentNumberAuto'])->getIds()));
				$h .= '</fieldset>';
			}

		$h .= '</div>';

		if($isFromCashflow) {
			$h .= $this->getOperationPayment($eFinancialYear, $cPaymentMethod, $defaultValues, $form, $for, $hasPaymentMethod, ($for === 'update' or $isPaymentDateFixed));
		}

		if($hasCommon) {
			$h .= '<div class="operation-general-toggle">';
				$h .= $form->checkbox(NULL, '1', [
					'checked' => $isCommon,
					'data-common-toggle' => TRUE,
					'data-confirm-text' => $eFinancialYear->isCashReceipts() ?
						s("Les lignes n'ont pas toutes la même date, le même n° ou le même tiers : ceux de la ligne 1 s'appliqueront à toutes. Continuer ?") :
						s("Les écritures n'ont pas toutes la même date, la même pièce ou le même tiers : celles de l'écriture #1 s'appliqueront à toutes. Continuer ?"),
					'callbackLabel' => fn($input) => $input.' '.($eFinancialYear->isCashReceipts() ? s("Même date, même n° et même tiers pour toutes les lignes") : s("Même date, même pièce et même tiers pour toutes les écritures")),
				]);
			$h .= '</div>';
		}

		$h .= '</fieldset>';

		return $h;
	}

	/**
	 * En modification, la date et un mode déjà posé sont figés (getUpdate() les poste en champs cachés) :
	 * la ligne les dit sans proposer de les ouvrir. Une date figée se lit en texte à côté du mode.
	 */
	private function getOperationPayment(\financialYear\FinancialYear $eFinancialYear, \Collection $cPaymentMethod, array $defaultValues, \util\FormUi $form, string $for, bool $hasPaymentMethod, bool $isDateFixed): string {

		$h = '';

		if($hasPaymentMethod) {

			$h .= '<div class="operation-general-payment-summary util-annotation">';
				$h .= '<span>'.s("Payé le {date} · {method}", [
					'date' => \util\DateUi::numeric($defaultValues['paymentDate'], \util\DateUi::DATE),
					'method' => encode($cPaymentMethod[$defaultValues['paymentMethod']['id']]['name']),
				]).'</span>';
				if($for === 'create') {
					$h .= '<a data-payment-unfold>'.s("Modifier le paiement").'</a>';
				}
			$h .= '</div>';

			if($for === 'update') {
				return $h;
			}

		}

		$h .= '<div class="operation-general-fields operation-general-payment">';
			$h .= '<fieldset data-wrapper="paymentDate">';
				$h .= '<legend>'.s("Date de paiement").'</legend>';
				if($isDateFixed) {
					$h .= '<div class="operation-general-payment-date">'.\util\DateUi::numeric($defaultValues['paymentDate'], \util\DateUi::DATE).'</div>';
				} else {
					$h .= $form->date('paymentDate', $defaultValues['paymentDate'] ?? '', self::getDateBounds($eFinancialYear));
				}
			$h .= '</fieldset>';
			$h .= '<fieldset data-wrapper="paymentMethod">';
				$h .= '<legend>'.\journal\OperationUi::p('paymentMethod').($for === 'create' ? ' '.\util\FormUi::asterisk() : '').'</legend>';
				$h .= $form->select(
					'paymentMethod',
					$cPaymentMethod,
						$defaultValues['paymentMethod'] ?? '',
				);
			$h .= '</fieldset>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Les champs communs portent leur propre nom : chaque écriture garde ses `date[i]`, `document[i]`
	 * et `thirdParty[i]`, que `buildIndex()` lit en tableau, et un scalaire du même nom les écraserait
	 * selon l'ordre du POST. Le serveur ne lit donc jamais ces champs, il lit ce que le JS a recopié.
	 */
	private function getOperationCommon(\financialYear\FinancialYear $eFinancialYear, \util\FormUi $form, ?string $dateFixed = NULL): string {

		// Le report des champs communs (Operation.spreadCommon(true)) part du pied du panneau, rendu après le corps (Lime.Panel.footer) :
		// il touche #add-operation, qui vit dans ce pied. Celui de create() le fait par Operation.showOrHideDeleteOperation(), celui de
		// CashflowUi::getAllocate() l'appelle lui-même
		$h = '<div class="operation-general-common">';

			$h .= '<fieldset data-common-field>';
				$h .= '<legend>'.OperationUi::getWriteLabel('date', $eFinancialYear).' '.\util\FormUi::asterisk().'</legend>';
				$h .= '<div data-wrapper="commonDate">';
					// Une date que le serveur impose se montre sans se saisir : il la repose sur chaque ligne à l'enregistrement
					$h .= $form->date('commonDate', $dateFixed ?? '', self::getDateBounds($eFinancialYear) + (($dateFixed === NULL) ? [] : ['readonly' => 'readonly']));
				$h .= '</div>';
			$h .= '</fieldset>';

			$h .= '<fieldset data-common-field>';
				$h .= '<legend>'.OperationUi::getWriteLabel('document', $eFinancialYear).'</legend>';
				$h .= '<div data-wrapper="commonDocument">';
					$h .= $form->dynamicField(new Operation(), 'document', function($d) {
						$d->name = 'commonDocument';
						// Operation.updateDocument() remplit la pièce vide quand le journal en numérote
						$d->attributes['data-field'] = 'document';
						$d->attributes['autocomplete'] = 'off';
					});
				$h .= '</div>';
			$h .= '</fieldset>';

			$h .= '<fieldset data-common-field>';
				$h .= '<legend>'.OperationUi::p('thirdParty')->label.'</legend>';
				$h .= '<div data-wrapper="commonThirdParty">';
					$h .= $form->dynamicField(new Operation(), 'thirdParty', function($d) use($form) {
						$d->name = 'commonThirdParty';
						// Les écoutes du tiers d'une écriture valent aussi pour lui (suggestions de la banque, tiers
						// repris par le bouton d'ajout) ; sans index, il reste hors de la recopie d'une écriture à l'autre
						$d->attributes['data-third-party'] = $form->getId();
						$d->attributes['data-common-third-party'] = TRUE;
					});
				$h .= '</div>';
			$h .= '</fieldset>';

		$h .= '</div>';

		return $h;

	}

	public function getUpdate(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, \Collection $cOperation, \Collection $cPaymentMethod, \Collection $cJournalCode, \bank\Cashflow $eCashflow, Operation $eOperationBase, bool $hasVat, bool $restrictsIntracomGoods = FALSE, ?array $withoutProof = NULL, ?string $withoutProofFound = NULL, bool $proofUpload = FALSE, Operation $eOperationBearer = new Operation(), \proof\Operation $eProofOperationRemovable = new \proof\Operation()): \Panel {

		\Asset::css('journal', 'operation.css');
		\Asset::js('journal', 'operation.js');
		\Asset::js('journal', 'amount.js');
		\Asset::js('thirdParty', 'thirdParty.js');

		if($eCashflow->notEmpty()) {
			\Asset::css('bank', 'cashflow.css');
			\Asset::js('bank', 'cashflow.js');
		}

		$cOperationFormatted = $this->formatOperationForUpdate($eCashflow, $cOperation);

		$form = new \util\FormUi();

		$dialogOpen = $form->openAjax(
			\structure\StructureUi::urlConnected('/journal/operation:doUpdate'),
			[
				'id' => 'journal-operation-update',
				'class' => 'panel-dialog',
				'data-has-vat' => (int)$hasVat,
				'data-is-cash-receipts' => (int)$eFinancialYear->isCashReceipts(),
				'data-cashflow' => (int)$eCashflow->notEmpty(),
			],
		);

		$h = '';

		$ePaymentMethod = $cOperation->first()['paymentMethod'] ?? $eCashflow['suggestedMethod'] ?? '';

		$h .= $form->hidden('id', $eOperationBase['id']);
		$h .= $form->hidden('hash', $cOperation->first()['hash']);
		$h .= $form->hidden('structure', $eStructure['id']);
		$h .= $form->hidden('financialYear', $eFinancialYear['id']);
		$h .= $form->hidden('paymentMethod', $ePaymentMethod['id'] ?? '');

		// En modification, la date de règlement se lit sans se saisir, donc aucun champ visible ne la
		// poste : sans ce champ caché, elle repartait à NULL à chaque enregistrement. Or vide, elle
		// ne veut pas dire « inconnue » mais « pas encore réglée », et c'est ce que le FEC transporte
		// dans sa colonne DateRglt. Même remède que pour le mode de paiement, juste au-dessus.
		$h .= $form->hidden('paymentDate', $cOperation->first()['paymentDate'] ?? $eCashflow['date'] ?? '');

		if($eCashflow->notEmpty()) {

			$defaultValues = [
				'paymentDate' => $cOperation->first()['paymentDate'] ?? $eCashflow['date'],
				'paymentMethod' => $ePaymentMethod,
			];

		} else {

			$defaultValues = [];

		}

		$defaultValues['journalCode'] = $cOperation->first()['journalCode']['id'] ?? NULL;

		$h .= new OperationWriteUi()->getOperationGeneral($eFinancialYear,  $cPaymentMethod, $cJournalCode, $defaultValues, $form, 'update', $eCashflow->notEmpty());

		if($withoutProof !== NULL) {

			\Asset::js('proof', 'withoutProof.js');

			$h .= '<div id="proof-without" data-url="'.\structure\StructureUi::urlConnected('/bank/cashflow:selectWithoutProof').'&id='.$eCashflow['id'].'&for=update">';
				$h .= new \proof\ProofUi()->getWithoutProofTreatmentField($form, $eCashflow, $withoutProof, $withoutProof['treatment']);
				$h .= new \proof\ProofUi()->getWithoutProofAccountField($form, $withoutProof, $withoutProof['treatment'] === \proof\WithoutProofLib::NOT_CHARGE, selected: $withoutProof['account']);
			$h .= '</div>';

		} else if($withoutProofFound !== NULL) {
			$h .= new \proof\ProofUi()->getWithoutProofFound($form, $withoutProofFound);
		}

		$h .= self::getUpdateGrid(
			eFinancialYear: $eFinancialYear,
			form: $form,
			cPaymentMethod: $cPaymentMethod,
			cOperation: $cOperationFormatted,
			eCashflow: $eCashflow,
			eOperationRequested: $eOperationBase,
			hasVat: $hasVat,
			for: 'update',
			restrictsIntracomGoods: $restrictsIntracomGoods,
		);

		$attributes = [
			'post-index' => $cOperationFormatted->count(),
			'post-financial-year' => $eFinancialYear['id'],
		];
		if($eCashflow->notEmpty()) {
			$url = \structure\StructureUi::urlConnected('/bank/cashflow:addAllocate');
			$attributes['post-id'] = $eCashflow['id'];
			$attributes['post-third-party'] = $cOperationFormatted->first()['thirdParty']['id'] ?? '';
		} else {
			$url = \structure\StructureUi::urlConnected('/journal/operation:addOperation');
		}
		$addButton = '<a id="add-operation" data-ajax="'.$url.'" '.attrs($attributes).' class="btn btn-outline-primary">';
			$addButton .= \Asset::icon('plus-circle').'&nbsp;'.($eFinancialYear->isCashReceipts() ? s("Ajouter une autre ligne") : s("Ajouter une autre écriture"));
		$addButton .= '</a>';
		$saveButton = $form->submit(
			s("Modifier"),
			[
				'id' => 'submit-save-operation',
				'data-text-singular' => s("Modifier l'écriture"),
				'data-text-plural' => s(("Modifier les écritures")),
				'data-confirm-text-singular' => s("Il y a une incohérence de valeur de TVA, voulez-vous quand même enregistrer ?"),
				'data-confirm-text-plural' => s("Il y a plusieurs incohérences de valeur de TVA, voulez-vous quand même enregistrer ?"),
			],
		);

		$dialogClose = $form->close();

		$footer = '<div class="operation-create-button-add" onrender="Operation.showOrHideDeleteOperation();">'.$saveButton.self::getCreateBalance($eFinancialYear, $eCashflow->notEmpty()).$addButton.'</div>';

		if($proofUpload and $eOperationBearer->notEmpty()) {
			$footer = $this->getProofFieldUpdate($form, $eOperationBearer, $eProofOperationRemovable).$footer;
		}

		if($eCashflow->empty()) {
			$title = $cOperationFormatted->count() > 1 ? s("Modifier les écritures") : s("Modifier une écriture");
			$subTitle = NULL;
		} else {
			$title = new \bank\CashflowUi()->getAllocateTitle($eCashflow);
			$subTitle = new \bank\CashflowUi()->getAllocateSubTitle($eCashflow);
		}

		return new \Panel(
			id: 'panel-journal-operation-update',
			title: $title,
			subTitle: $subTitle,
			dialogOpen: $dialogOpen,
			dialogClose: $dialogClose,
			body: $h,
			footer: $footer,
		);

	}

	public function getLock(\structure\Structure $eStructure, Operation $eOperation, \Collection $cRegister): \Panel {

		$date = \util\DateUi::numeric($eOperation['date'], \util\DateUi::DATE);

		$consequences = [
			['icon' => 'lock', 'text' => s("<b>Les écritures jusqu'au {value}</b> ne pourront plus être modifiées ni supprimées.", $date)]
		];

		if($cRegister->count() === 1) {

			if($cRegister->first()['closedAt'] !== NULL and $cRegister->first()['closedAt'] < $eOperation['date']) {
				$consequences[] = ['icon' => 'cash-coin', 'text' => s("<b>Les opérations du {name} entre le {dateOperation} et le {dateRegister}</b> ne pourront plus être importées en comptabilité.", [
					'name' => \cash\RegisterUi::getName($cRegister->first()),
					'dateOperation' => \util\DateUi::numeric($eOperation['date']),
					'dateRegister' => \util\DateUi::numeric($cRegister->first()['closedAt']),
				])];
			}

		} else if($cRegister->count() > 1) {

			$numberClosedBefore = $cRegister->find(fn($e) => $e['closedAt'] < $eOperation['date'])->count();

			if($numberClosedBefore > 0) {
				$consequences[] = ['icon' => 'cash-coin', 'text' => p(
					"<b>Les opérations du cahier de caisse validé jusqu'à une date antérieure au {date}</b> seront enregistrées au {date} lors de leur import, si elles sont antérieures à cette date.",
					"<b>Les opérations des {number} cahiers de caisse validés jusqu'à une date antérieure au {date}</b> seront enregistrées au {date} lors de leur import, si elles sont antérieures à cette date.",
					$numberClosedBefore,
					['number' => $numberClosedBefore, 'date' => $date]
				)];
			}

		}

		$action = '<a data-ajax="'.\structure\StructureUi::urlConnected('/journal/operation:doLock').'" post-id="'.$eOperation['id'].'" class="btn btn-secondary" data-waiter="'.s("Validation en cours...").'">'.s("Valider les écritures").'</a> ';
		$action .= '<a onclick="Lime.Panel.closeLast()" class="btn btn-outline-primary">'.s("Annuler").'</a>';

		$h = \main\DesignUi::getWeigh(
			'info',
			'lock',
			s("Valider les écritures jusqu'au {value}", $date),
			s("Vérifiez que toutes vos ventes et factures antérieures sont importées dans votre comptabilité avant de valider."),
			$consequences,
			[],
			FALSE
		);

		return new \Panel(
			id: 'panel-operation-lock',
			title: s("Valider les écritures du livre-journal"),
			body: $h,
			footer: $action,
			close: 'passthrough',
		);
	}

	public function create(\structure\Structure $eStructure, Operation $eOperation, \financialYear\FinancialYear $eFinancialYear, \Collection $cPaymentMethod, \Collection $cJournalCode, bool $hasVat, ?int $nextDocument, bool $restrictsIntracomGoods = FALSE, Pattern $ePatternSelected = new Pattern(), \Collection $cPatternOperation = new \Collection(), ?array $proofWriting = NULL, bool $isCommon = TRUE, bool $proofUpload = FALSE, ?array $correction = NULL): \Panel {

		\Asset::css('journal', 'operation.css');
		\Asset::js('journal', 'operation.js');
		\Asset::js('journal', 'amount.js');
		\Asset::js('thirdParty', 'thirdParty.js');
		\Asset::js('journal', 'pattern.js');
		\Asset::css('journal', 'pattern.css');

		$form = new \util\FormUi();

		$dialogOpen = $form->openAjax(
			\structure\StructureUi::urlConnected('/journal/operation:doCreate'),
			[
				'id' => 'journal-operation-create',
				'class' => 'panel-dialog',
				'data-has-vat' => (int)$hasVat,
				'data-is-cash-receipts' => (int)$eFinancialYear->isCashReceipts(),
				'data-cashflow' => 0,
				'data-class-prefixes' => join(',', $eOperation['classPrefixes']),
			],
		);

		$h = '';

		$defaultValues = [
			'journalCode' => $eOperation['journalCode']['id'] ?? NULL,
		];

		if($correction !== NULL) {

			// L'écriture qui corrige l'écart d'un cahier avec son compte (`cash\LedgerGapLib::getCorrection()`) : son origine
			// et ce qu'elle fait en tête, sans trame, à la date que le serveur impose
			$h .= new \cash\LedgerGapUi()->getCorrectionHeader($form, $correction);
			$h .= new OperationWriteUi()->getOperationGeneral($eFinancialYear, $cPaymentMethod, $cJournalCode, $defaultValues, $form, 'create', FALSE, $nextDocument, hasCommon: TRUE, isCommon: $isCommon, dateFixed: $correction['date']);

			$h .= $form->hidden('cashLedger', $correction['eRegister']);
			$h .= $form->hidden('cashLedgerCause', $correction['type']);

			if($correction['otherAccountLabel'] !== NULL) {
				$h .= $form->hidden('cashLedgerAccount', $correction['otherAccountLabel']);
			}

			foreach($cPatternOperation as $eOperationPattern) {
				$eOperationPattern['description'] = \cash\LedgerGapUi::getCorrectionDescription($correction);
			}

		} else if($proofWriting === NULL) {

			$h .= new OperationWriteUi()->getOperationGeneral(
				$eFinancialYear, $cPaymentMethod, $cJournalCode, $defaultValues, $form, 'create', FALSE, $nextDocument,
				hasCommon: TRUE,
				isCommon: $isCommon,
				additional: PatternUi::getChoiceField(
					$form,
					$eStructure,
					\structure\StructureUi::urlConnected('/journal/operation:selectPattern', $eStructure),
					$ePatternSelected,
					new \thirdParty\ThirdParty(),
					// Au livre des recettes chaque ligne est une dépense, il n'y a pas de contrepartie à
					// porter : la trame ventile le montant saisi au lieu de s'ajouter à lui.
					['data-pattern-carry' => ''] + ($eFinancialYear->isCashReceipts() ? ['data-pattern-replace' => ''] : []),
					'patternChoice',
					'pattern-choice-context',
					$eFinancialYear->isCashReceipts()
						? s("Renseignez la date et le montant, puis choisissez une trame : elle les reprend et remplace l'écriture par sa ventilation.")
						: NULL,
					$eOperation['patternOverflow'] ?? NULL,
				)
			);

		} else {

			$h .= new OperationWriteUi()->getOperationGeneral($eFinancialYear, $cPaymentMethod, $cJournalCode, $defaultValues, $form, 'create', FALSE, $nextDocument, hasCommon: TRUE, isCommon: $isCommon);
			$h .= new \proof\ProofUi()->getWritingJournal(
				$form,
				$proofWriting,
				PatternUi::getProofChoiceField(
					$form,
					$eStructure,
					\structure\StructureUi::urlConnected('/journal/operation:selectPattern', $eStructure).'&proof='.$proofWriting['eProof']['id'],
					$proofWriting['eProof']['thirdParty'],
				)
			);

		}

		$h .= self::getLoanWarnings($eStructure);
		$h .= self::getCashRegisterHint($eOperation['eRegisterCash']);

		$h .= '<div style="display: flex;" class="mt-1">';

			$h .= $form->hidden('structure', $eStructure['id']);
			$h .= $form->hidden('financialYear', $eFinancialYear['id']);

			$defaultValues = $eOperation->getArrayCopy();

			if($cPatternOperation->notEmpty()) {

				$h .= self::getUpdateGrid(
					eFinancialYear: $eFinancialYear,
					form: $form,
					cPaymentMethod: $cPaymentMethod,
					cOperation: $cPatternOperation,
					eCashflow: new \bank\Cashflow(),
					eOperationRequested: new Operation(),
					hasVat: $hasVat,
					for: 'create',
					restrictsIntracomGoods: $restrictsIntracomGoods,
				);

				$index = $cPatternOperation->count() - 1;

			} else {

				$index = 0;
				$h .= self::getCreateGrid($eStructure, $eOperation, new \bank\Cashflow(), $eFinancialYear, $index, $form, $defaultValues, $cPaymentMethod, $hasVat, $restrictsIntracomGoods);

			}

		$h .= '</div>';

		$addButton = '<a id="add-operation" data-ajax="'.\structure\StructureUi::urlConnected('/journal/operation:addOperation').'" post-index="'.($index + 1).'" post-financial-year="'.$eFinancialYear['id'].'" class="btn btn-outline-primary">';
			$addButton .= \Asset::icon('plus-circle').'&nbsp;'.($eFinancialYear->isCashReceipts() ? s("Ajouter une autre ligne") : s("Ajouter une autre écriture"));
		$addButton .= '</a>';

		if($eFinancialYear->isCashReceipts()) {
			$saveSingular = s("Enregistrer");
			$savePlural = s("Enregistrer");
		} else {
			$saveSingular = s("Enregistrer l'écriture");
			$savePlural = s("Enregistrer les écritures");
		}

		$saveButton = $form->submit(
			$saveSingular,
			[
				'id' => 'submit-save-operation',
				'data-text-singular' => $saveSingular,
				'data-text-plural' => $savePlural,
				'data-confirm-text-singular' => s("Il y a une incohérence de valeur de TVA, voulez-vous quand même enregistrer ?"),
				'data-confirm-text-plural' => s("Il y a plusieurs incohérences de valeur de TVA, voulez-vous quand même enregistrer ?"),
			],
		);

		$dialogClose = $form->close();

		$footer = '<div class="operation-create-button-add" onrender="Operation.showOrHideDeleteOperation();">'.$saveButton.self::getCreateBalance($eFinancialYear, FALSE).$addButton.'</div>';

		if($proofUpload) {
			$footer = $this->getProofField($form).$footer;
		}

		// Au livre, le titre ne suit pas le nombre de lignes, pas plus que le bouton d'enregistrement.
		$defaultTitle = JournalUi::getCreateLabel($eFinancialYear);
		$pluralTitle = $eFinancialYear->isCashReceipts() ? $defaultTitle : s("Ajouter plusieurs écritures");

		return new \Panel(
			id: 'panel-journal-operation-create',
			title: '<div id="panel-journal-operation-create-title" data-text-singular="'.$defaultTitle.'" data-text-plural="'.$pluralTitle.'">'.$defaultTitle.'</div>',
			dialogOpen: $dialogOpen,
			dialogClose: $dialogClose,
			body: $h,
			footer: $footer,
		);

	}

	/**
	 * La pièce de l'écriture, en tête du pied du panneau, qui est dans le formulaire : le fichier part
	 * avec l'écriture. Son choix passe d'abord par `checkProof`, qui refuse un doublon sans rien écrire.
	 * `$linked` est l'étiquette de la pièce déjà rattachée, que le choix d'un fichier remplace.
	 */
	protected function getProofField(\util\FormUi $form, string $linked = ''): string {

		// L'étiquette du fichier choisi est celle des justificatifs, et le panneau s'ouvre aussi hors du livre journal
		\Asset::css('proof', 'proof.css');

		// Le refus du fichier s'ajoute à la fin de l'élément qui porte le champ, sous la rangée des étiquettes.
		// Cet élément est un enfant de `#journal-operation-proof`, que `checkProof` prend pour contexte : l'erreur
		// ne cherche le champ que dans les descendants du contexte, et marque le contexte, qui n'a pas le bouton d'envoi
		$h = '<div id="journal-operation-proof" class="journal-operation-proof" data-url="'.\structure\StructureUi::urlConnected('/journal/operation:checkProof').'">';
		$h .= '<div data-wrapper="proofFile">';
		$h .= '<div class="badges journal-operation-proof-tags">';

			$h .= '<span data-proof-choose class="'.($linked === '' ? '' : 'hide').'">';
				$h .= $form->fileButton('proofFile', \Asset::icon('paperclip').' '.s("Ajouter un justificatif"), ['id' => 'journal-operation-proof-input', 'data-proof-input' => ''], class: 'btn-sm btn-outline-primary');
			$h .= '</span>';
			$h .= '<span data-proof-chosen></span>';

			if($linked !== '') {
				$h .= '<span data-proof-linked>'.$linked.'</span>';
				$h .= $form->hidden('proofRemove', '');
			}

		$h .= '</div>';
		$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * En modification, la pièce que l'écriture porte déjà : la seule, dont rien d'autre ne dépend, se
	 * retire ou se remplace. Plusieurs pièces, ou celle de son opération bancaire, se montrent sans
	 * geste, et c'est leur fiche qui les détache.
	 */
	protected function getProofFieldUpdate(\util\FormUi $form, Operation $eOperationBearer, \proof\Operation $eProofOperationRemovable): string {

		if($eProofOperationRemovable->notEmpty()) {
			return $this->getProofField($form, new \proof\ProofUi()->getTagRemovable($eProofOperationRemovable, 'journal-operation-proof-input'));
		}

		if(
			$eOperationBearer['cProofOperation']->notEmpty() or
			$eOperationBearer['cProofCashflow']->notEmpty() or
			$eOperationBearer['cProofCash']->notEmpty()
		) {
			return '<div id="journal-operation-proof" class="journal-operation-proof"><div class="badges journal-operation-proof-tags">'.new \proof\ProofUi()->getOperationTags($eOperationBearer, FALSE).'</div></div>';
		}

		if($eOperationBearer['isAttachable']) {
			return $this->getProofField($form);
		}

		return '';

	}

	/**
	 * Le fichier choisi, accepté par `checkProof` : il ne se dépose qu'avec l'écriture, la poubelle
	 * le laisse de côté.
	 */
	public function getProofChosen(string $name): string {

		$h = '<span class="btn btn-badge btn-xs badge badge-proof proof-tag btn-readonly">'.\Asset::icon('paperclip').' <span class="proof-tag-name">'.encode($name).'</span></span>';
		$h .= ' <a class="btn btn-only-icon btn-sm btn-outline-danger" data-proof-remove>'.\Asset::icon('trash').'</a>';

		return $h;

	}

	/* $amountToAllocate : ce que la saisie doit atteindre, quand ce n'est pas le reste de la seule
	 * opération bancaire affichée — une saisie groupée en règle plusieurs d'un coup.
	 */
	private static function getCreateHeader(bool $hasVat, \financialYear\FinancialYear $eFinancialYear, \bank\Cashflow $eCashflow, string $action, \Collection $cOperation = new \Collection(), ?float $amountToAllocate = NULL): string {

		$h = '<div class="operation-create operation-create-headers">';

			$h .= '<h4>&nbsp;</h4>';
			$h .= '<div class="operation-create-header" data-wrapper="date-label">';
				$h .= OperationUi::getWriteLabel('date', $eFinancialYear).' '.\util\FormUi::asterisk();
			$h .= '</div>';
			$h .= '<div class="operation-create-header" data-wrapper="document-label">'.OperationUi::getWriteLabel('document', $eFinancialYear).'</div>';
			$h .= '<div class="operation-create-header" data-wrapper="thirdParty-label">'.OperationUi::p('thirdParty')->label.'</div>';
			$h .= '<div class="operation-create-header" data-wrapper="accountNumber-label">'.OperationUi::p('accountNumber')->label.' '.\util\FormUi::asterisk().'</div>';
			if($eFinancialYear->isCashReceipts() === FALSE) {
				$h .= '<div class="operation-create-header">'.OperationUi::p('accountLabel')->label.' '.\util\FormUi::asterisk().'</div>';
			}
			// La colonne des libellés est partagée par toutes les lignes du groupe, le sien ne peut donc
			// pas suivre le compte d'une ligne : c'est le texte d'aide du champ qui le fait.
			// Masqué avec la ligne quand le conteneur ne porte pas data-asset.
			$h .= '<div class="operation-create-header" data-wrapper="asset-label">'.s("Immobilisation").'</div>';

			$h .= '<div class="operation-create-header">'.OperationUi::p('description')->label.' '.\util\FormUi::asterisk().'</div>';
			if($eCashflow->empty() or $eFinancialYear->isCashReceipts() === FALSE) {
				$h .= '<div class="operation-create-header">'.OperationUi::getWriteLabel('type', $eFinancialYear).' '.\util\FormUi::asterisk().'</div>';
			}

			if($eCashflow->empty()) {

				$h .= '<div class="operation-create-header" data-wrapper="paymentDate-label">'.OperationUi::p('paymentDate')->label.'</div>';
				$h .= '<div class="operation-create-header" data-wrapper="paymentMethod-label">'.OperationUi::p('paymentMethod')->label.'</div>';

			}
			if($hasVat) {
				$h .= '<div class="operation-create-header amount-header"></div>';
			}
			$h .= '<div class="operation-create-header">'.($hasVat ? OperationUi::p('amount')->label : s("Montant")).' '.\util\FormUi::asterisk().'</div>';

			if($hasVat) {
				$h .= '<div class="operation-create-header">'.s("TVA").' '.\util\FormUi::asterisk().'</div>';

				$h .= '<div class="operation-create-header">';
					$h .= s("Montant TTC");
					if($eCashflow->notEmpty()) {
						$h .= '<h5 class="badge badge-primary ml-1">';
							if($action === 'create') {

								$h .= \util\TextUi::money($amountToAllocate ?? abs($eCashflow->getReconciliationMissing()));

							} else {

								$eOperation = $cOperation->find(fn($e) => \account\AccountLabelLib::isFromClass($e['accountLabel'], \account\AccountSetting::BANK_ACCOUNT_CLASS), limit: 1, default: new Operation());

								if($eOperation->notEmpty()) {

									$h .= \util\TextUi::money(abs($eOperation['amount']));

								// Ce fallback n'est pas génial. On doit retrouver le montant de l'opération bancaire affectée à cette écriture
								// mais si on est en compta simplifiée on n'a pas l'écriture de banque correspondante.
								} else {
									$h .= \util\TextUi::money(abs($eCashflow['amount']));
								}
							}
						$h .= '</h5>';
					}
				$h .= '</div>';
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le champ d'immobilisation d'une ligne, ou rien quand le compte ne l'appelle pas.
	 *
	 * Un seul point de production, appelé par le formulaire à l'affichage et par selectAccount quand
	 * l'utilisateur change de compte : deux rendus divergents feraient apparaître un champ que le
	 * serveur ne saurait plus relire.
	 */
	public static function getAssetField(\util\FormUi $form, Operation $eOperation, \financialYear\FinancialYear $eFinancialYear, ?string $suffix, ?int $index, \Collection $cAssetSettleable = new \Collection(), ?string $date = NULL): string {

		if($eOperation->acceptAssetSelection($eFinancialYear, $cAssetSettleable) === FALSE) {
			return $eOperation->acceptExpenseField($eFinancialYear) ? self::getExpenseField($form, $eOperation, $suffix, $index) : '';
		}

		$eStructure = \structure\Structure::getConnected();

		$isSettlement = $eOperation->isAssetSettlement();

		// La vente ne se préremplit que sous l'opération bancaire : c'est la saisie d'un encaissement,
		// dont la TVA est due à ce jour chez une structure aux encaissements. Au livre-journal, l'écriture
		// peut constater la vente à la livraison, au 44588, et le taux de la fiche n'y a pas de sens.
		$isSaleFromCashflow = ($eOperation->isAssetDisposalProduct() and $form->getId() === 'bank-cashflow-allocate');

		if(\asset\AssetLib::isGrant($eOperation['accountLabel'])) {
			$placeholder = s("Commencez à saisir la subvention...");
		} else if($eOperation->isAssetDisposalProduct()) {
			$placeholder = s("Commencez à saisir l'immobilisation vendue...");
		} else if($isSettlement) {
			$placeholder = s("Commencez à saisir la cession réglée...");
		} else {
			$placeholder = s("Commencez à saisir l'immobilisation...");
		}

		// Pas de form->group() : la grille pose le libellé dans sa propre colonne, une cellule qui en
		// porterait un second se retrouverait hors des lignes déclarées et masquée.
		$h = $form->dynamicField(new OperationAsset(), 'asset'.$suffix, function($d) use($form, $index, $eOperation, $eStructure, $placeholder, $isSettlement, $isSaleFromCashflow, $cAssetSettleable, $date) {

			$d->autocompleteDispatch = '[data-asset="'.$form->getId().'"][data-index="'.$index.'"]';
			$d->attributes['data-asset'] = $form->getId();
			$d->attributes['data-index'] = $index;
			$d->label = '';
			$d->placeholder = $placeholder;

			// La fiche déjà rattachée, à la modification : le champ la rappelle au lieu de s'ouvrir
			// vide sur une écriture qui est pourtant liée. Les liens que le produit pose lui-même
			// (dotation, sortie du bilan) n'ont pas de champ, leur compte ne l'appelant pas.
			$eOperationAssetLinked = ($eOperation['cOperationAsset'] ?? new \Collection())
				->find(fn($e) => $e['asset']->notEmpty(), limit: 1);

			if($eOperationAssetLinked->notEmpty()) {
				$d->autocompleteDefault = $eOperationAssetLinked['asset'];
			}

			// Sans eOperation : l'écriture n'est pas encore enregistrée, la passer n'ajouterait qu'un
			// &operation= vide à l'URL de requête et ferait choisir à query() un libellé par défaut.
			// La date de la ligne accompagne la vente préremplie : le taux proposé dépend de la date de cession
			// (`AssetLib::getForDisposalProduct()`), et `http_build_query()` omet une date absente.
			new \asset\AssetUi()->query($d, $eStructure, query: ['accountLabel' => $eOperation['accountLabel']] + ($isSaleFromCashflow ? ['sale' => 1, 'date' => $date] : []), action: 'write');

			// La vente saisie sur ce produit de cession : le choix de la fiche en préremplit la TVA, et la pièce se lit sous la grille
			if($isSaleFromCashflow) {
				$d->attributes['data-sale'] = '1';
			}

			// Une seule cession ouverte pour ce tiers : elle est la cession réglée, et la bascule paraît sans
			// rien demander. La liste et la fiche proposée disent la vente et ce qui reste à régler.
			if($isSettlement) {

				$d->attributes['data-settlement'] = '1';

				if($cAssetSettleable->count() === 1) {
					$d->autocompleteDefault = $cAssetSettleable->first();
				}

				$d->autocompleteResults = fn(\asset\Asset $e) => \asset\AssetUi::getSettlementAutocomplete($eStructure, $e);

			}

		});

		// La date d'accord de l'assureur, que le choix d'une fiche sinistrée montre, préremplie de la date que garde la
		// fiche, sinon de celle de l'écriture (`AssetLib::buildIndemnity()`). Son nom est celui de la propriété indexée,
		// que les refus rattachent au champ.
		if($isSaleFromCashflow) {

			$h .= '<div class="hide mt-1" data-wrapper="indemnityDate'.$suffix.'">';
				$h .= $form->date('indemnityDate'.$suffix, $date);
				$h .= \util\FormUi::info(\asset\AssetUi::p('indemnityDate')->label);
			$h .= '</div>';

		}

		return $h;

	}

	/**
	 * Sur une ligne de charge, le bien qui en reçoit le frais entier (F-03). Le champ ne montre que ce qu'il sait
	 * réécrire : une ligne partagée entre plusieurs biens, ou imputée pour une part, garde ses frais sans champ, et
	 * se corrige depuis la fiche de chaque bien. Son wrapper est le sien, la cellule étant celle de la fiche d'une
	 * classe 2, dont le champ porte un autre nom (`asset[<index>]`).
	 */
	private static function getExpenseField(\util\FormUi $form, Operation $eOperation, ?string $suffix, ?int $index): string {

		// Une ligne qui n'est pas encore écrite n'a aucun frais : seule une ligne enregistrée porte les siens
		$cExpense = $eOperation->exists() ? $eOperation['cExpense'] : new \Collection();

		if($cExpense->notEmpty() and $eOperation->isExpenseWhole($cExpense) === FALSE) {

			return \asset\ExpenseUi::getShared($cExpense, 'util-annotation');

		}

		$h = '<div data-wrapper="expense'.$suffix.'">';
			$h .= $form->dynamicField(new \asset\Expense(), 'asset', function($d) use($form, $index, $suffix, $cExpense) {

				$d->name = 'expense'.$suffix;
				$d->label = '';
				$d->autocompleteDispatch = '[data-expense="'.$form->getId().'"][data-index="'.$index.'"]';
				$d->attributes['data-expense'] = $form->getId();
				$d->attributes['data-index'] = $index;

				if($cExpense->notEmpty()) {
					$d->autocompleteDefault = $cExpense->first()['asset'];
				}

			});
		$h .= '</div>';

		return $h;

	}

	private static function getAmountButtonIcons(string $type, int $index): string {

		$h = '<div class="merchant-write hide">'.\Asset::icon('pencil').'</div>';
		$h .= '<div class="merchant-lock hide">'.\Asset::icon('lock-fill').'</div>';
		$h .= '<div class="merchant-erase ">';
			$h .= '<a '.attr('onclick', "Operation.resetAmount('".$type."', ".$index.")").'>'.\Asset::icon('eraser-fill', ['style' => 'transform: scaleX(-1);']).'</a>';
		$h .= '</div>';

		return $h;
	}

	public static function getFieldsCreateGrid(
		\util\FormUi $form,
		Operation $eOperation,
		\bank\Cashflow $eCashflow,
		\financialYear\FinancialYear $eFinancialYear,
		?string $suffix,
		array $defaultValues,
		array $disabled,
		\Collection $cPaymentMethod,
		bool $hasVat,
		bool $restrictsIntracomGoods = FALSE,
	): string {

		\Asset::js('journal', 'operation.js');
		\Asset::js('journal', 'amount.js');

		$index = ($suffix !== NULL) ? mb_substr($suffix, 1, mb_strlen($suffix) - 2) : NULL;
		$isFromCashflow = $eCashflow->notEmpty();

		$h = '<div class="operation-create'.(($eOperation['isRequested'] ?? FALSE) ? ' operation-update-selected' : '').'" data-index="'.$index.'"'.(($eOperation['fromPattern'] ?? FALSE) ? ' data-pattern' : '').(($eOperation['vatKept'] ?? NULL) === NULL ? '' : ' data-vat-kept="'.$eOperation['vatKept'].'"').' data-tab="'.$index.'" data-waiting-block>';

			if(($eOperation['id'] ?? NULL) !== NULL) {
				$h .= $form->hidden('id['.$index.']', $eOperation['id']);
			}
			if(($eOperation['vatOperation']['id'] ?? NULL) !== NULL) {
				$h .= $form->hidden('vatOperation['.$index.']', $eOperation['vatOperation']['id']);
			}

			$h .= '<div class="operation-create-title">';
				$h .= '<h3>'.self::getLineName($eFinancialYear, $index + 1).'</h3>';

					$h .= '<div class="operation-create-actions">';

					// Retirer une ligne la supprime pour de bon, avec son rattachement d'immobilisation et son
					// report. Le bouton disparaît donc dès qu'elle en porte un, et la page le dit
					// (operation.p.php) : une écriture en création n'a rien de tout cela, d'où le défaut à vrai.
					if($eOperation['acceptRemove'] ?? TRUE) {
						$h .= '<div class="hide" data-index="'.$index.'" data-operation-delete>';
							$h .= '<a onclick="Operation.deleteOperation(this)" class="btn btn-only-icon btn-outline-primary">'.\Asset::icon('trash').'</a>';
						$h .= '</div>';
					}

				$h .= '</div>';
			$h .= '</div>';
			$h .= '<div data-wrapper="date'.$suffix.'">';
				$h .= $form->date('date'.$suffix, $defaultValues['date'] ?? '', self::getDateBounds($eFinancialYear) + [
					'data-date' => $form->getId(),
					'data-index' => $index,
					'data-accounting-type' => $eFinancialYear['accountingType'],
				]);
			$h .='</div>';

			$h .= '<div data-wrapper="document'.$suffix.'">';
				$h .=  $form->dynamicField($eOperation, 'document'.$suffix, function($d) use($index) {
					$d->attributes['data-index'] = $index;
					$d->attributes['data-field'] = 'document';
					$d->attributes['autocomplete'] = 'off';
				});
			$h .='</div>';

			$h .= '<div data-wrapper="thirdParty'.$suffix.'">';

			$h .= $form->dynamicField($eOperation, 'thirdParty'.$suffix, function($d) use($form, $index, $disabled, $suffix) {
				$d->autocompleteDispatch = '[data-third-party="'.$form->getId().'"][data-index="'.$index.'"]';
				$d->attributes['data-index'] = $index;
				if(in_array('thirdParty', $disabled) === TRUE) {
					$d->attributes['disabled'] = TRUE;
				}
				if(in_array('accountNumber', $disabled) === TRUE) {
					$d->attributes['data-associate'] = TRUE;
				}
				$d->attributes['data-third-party'] = $form->getId();
				$d->default = fn($e, $property) => get('thirdParty');
			});

			$h .='</div>';

			$h .= '<div data-wrapper="accountNumber'.$suffix.'">';
				$h .= $form->dynamicField($eOperation, 'accountNumber'.$suffix, function($d) use($form, $eOperation, $eFinancialYear, $index, $disabled, $suffix) {
					$d->autocompleteDispatch = '[data-account-number="'.$form->getId().'"][data-index="'.$index.'"]';
					if($eFinancialYear->isCashReceipts()) {
						$d->placeholder = s("Commencez à saisir un mot ou un numéro de compte...");
					}
					$d->attributes['data-wrapper'] = 'accountNumber'.$suffix;
					$d->attributes['data-index'] = $index;
					if(in_array('accountNumber', $disabled) === TRUE) {
						$d->attributes['disabled'] = TRUE;
						$d->placeholder = $eOperation['accountPlaceholder'];
					}
					$d->attributes['data-accountNumber'] = $form->getId();
					$d->label .=  ' '.\util\FormUi::asterisk();
				});
				if($isFromCashflow) {
					$h .= self::getBankAccountWarning($eOperation, $eCashflow, $eFinancialYear, $index);
				}
				$h .= '<div data-loan-warning data-index="'.$index.'" class="form-info hide" onrender="Operation.refreshLoanWarning('.$index.');"></div>';
			$h .='</div>';

			if($eFinancialYear->isCashReceipts() === FALSE) {

				$h .= '<div data-wrapper="accountLabel'.$suffix.'">';
					$h .= $form->dynamicField($eOperation, 'accountLabel'.$suffix, function($d) use($form, $index, $disabled, $suffix) {
						$d->autocompleteDispatch = '[data-account-label="'.$form->getId().'"][data-index="'.$index.'"]';
						$d->attributes['data-wrapper'] = 'accountLabel'.$suffix;
						$d->attributes['data-index'] = $index;
						if(in_array('accountLabel', $disabled) === TRUE) {
							$d->attributes['disabled'] = TRUE;
							$d->placeholder = '';
						}
						$d->attributes['data-account-label'] = $form->getId();
						$d->label .=  ' '.\util\FormUi::asterisk();
					});
				$h .='</div>';

			}

			$h .= '<div data-wrapper="asset'.$suffix.'">';
				$h .= self::getAssetField($form, $eOperation, $eFinancialYear, $suffix, $index, date: $defaultValues['date'] ?? NULL);
			$h .='</div>';

			$h .= '<div data-wrapper="description'.$suffix.'">';
				if($eOperation->exists() === FALSE) {
					$eOperation['description'] = $defaultValues['description'] ?? '';
				}
				$h .= $form->dynamicField($eOperation, 'description'.$suffix, function($d) use($defaultValues, $form, $index, $suffix, $eOperation) {
					$d->attributes['onfocus'] = 'this.select()';
					$d->attributes['data-description'] = $form->getId();
					$d->attributes['data-index'] = $index;

					if($eOperation['hasOwnDescription'] ?? FALSE) {
						$d->attributes['data-descend-lock'] = '1';
					}
				});
			$h .='</div>';

			// Au livre, une ligne rattachée à une opération bancaire va dans le sens de l'opération : une recette
			// encaisse, une dépense décaisse. Le choix reste dans le formulaire, coché et caché, pour que les
			// montants et les onglets le lisent comme ailleurs.
			$isTypeFromCashflow = ($isFromCashflow and $eFinancialYear->isCashReceipts());

			$h .= '<div data-wrapper="type'.$suffix.'"'.($isTypeFromCashflow ? ' class="hide"' : '').'>';
				$h .= $form->radios('type'.$suffix, OperationUi::getTypeValues($eFinancialYear), $isTypeFromCashflow ? $eCashflow['type'] : ($defaultValues['type'] ?? ''), [
						'data-index' => $index,
						'columns' => 2,
						'data-field' => 'type',
						'required' => TRUE,
					]);
			$h .= '</div>';

			if($eCashflow->empty()) {

				$h .= '<div data-wrapper="paymentDate'.$suffix.'">';
					$h .= $form->date('paymentDate'.$suffix, $defaultValues['paymentDate'] ?? '', self::getDateBounds($eFinancialYear));
				$h .= '</div>';

				$h .= '<div data-wrapper="paymentMethod'.$suffix.'">';
					$h .= $form->select(
						'paymentMethod'.$suffix,
						$cPaymentMethod,
						$defaultValues['paymentMethod'] ?? '',
						['data-index' => $index, 'data-payment-method' => $form->getId()],
					);
					$h .= '<div data-cash-hint data-index="'.$index.'" class="form-info hide" onrender="Operation.refreshCashHint('.$index.');"></div>';
				$h .= '</div>';

			}
			if($hasVat) {

				$h .= '<div data-wrapper="amounts" class="operation-create-title">';

					$h .= '<h4 style="margin: auto 0;">'.s("Montants").'</h4>';

					// La comparaison à l'opération bancaire n'a de sens que pour une écriture qui en part
					$more = $isFromCashflow ? ' '.s("Seule la cohérence de l'ensemble des écritures (HT + TVA) est vérifiée par rapport à l'opération bancaire.") : '';

					$h .= '<div data-index="'.$index.'" class="flex-align-center">';

						$h .= '<a class="btn btn-sm btn-outline-primary hide" data-index="'.$index.'" data-check-amount="0" onclick="Operation.toggleCorrect('.$index.')">';
							$h .= \Asset::icon('x-lg');
							$h .= '<span class="operation-amount-check-legend"> '.s("Mode manuel").'</span>';
						$h .= '</a>';

						$h .= '<a class="btn btn-sm btn-outline-primary" data-index="'.$index.'" data-check-amount="1" onclick="Operation.toggleCorrect('.$index.')">';
							$h .= '<span data-check-amount-icon="ok">'.\Asset::icon('check-lg').'</span>';
							$h .= '<span data-check-amount-icon="ko" class="hide">'.\Asset::icon('exclamation-triangle').'</span>';
							$h .= '<span class="operation-amount-check-legend" data-index="'.$index.'" data-check-amount-legend-ok="'.s("Mode automatique").'" data-check-amount-legend-ko="'.s("Incohérence détectée ").'">';
								$h .= s("Mode automatique");
							$h .= '</span>';
						$h .= '</a>';

						if($isFromCashflow === TRUE) {
							$h .= '<a data-index="'.$index.'" data-magic onclick="Cashflow.recalculate('.$index.')" class="btn btn-only-icon btn-sm btn-outline-primary">'.\Asset::icon('magic').'</a>';
						}
					$h .= '</div>';

					$h .= '<div class="util-annotation hide" data-check-amount-help="0" data-index="'.$index.'">'.s("Les montants ne sont pas vérifiés.").$more.'</div>';

				$h .='</div>';

			}

			$amountField = '<div data-wrapper="amount'.$suffix.'">';
				$amountField .= $form->dynamicField($eOperation, 'amount'.$suffix, function($d) use($defaultValues, $index) {
					$d->default = $defaultValues['amount'] ?? '';
					$d->attributes['min'] = 0;
					$d->attributes['step'] = 0.01;
					$d->attributes['data-field'] = 'amount';
					$d->attributes['data-index'] = $index;
					$d->prepend = OperationWriteUi::getAmountButtonIcons('amount', $index);
				});
			$amountField .='</div>';

			if($hasVat) {

				if(($eOperation['vatAmount'] ?? NULL) !== NULL) {

					$vatAmountDefault = $eOperation['vatAmount'];
					$vatRateDefault = $eOperation['vatRate'];

				} else {

					$vatRateDefault = 0;

					if(isset($eOperation['vatRate'])) { // Cas d'un update ou d'une copie

						$vatRateDefault = $eOperation['vatRate'];

					} else if(
						$eOperation->exists() and
						$eOperation['account?']()->fetch()->exists() === TRUE and
						// Un compte qui ne propose aucune règle laisse la structure choisir le taux, comme la règle
						\account\AccountUi::getVatRuleByAccount($eOperation['account?']()->fetch(), new \financialYear\FinancialYear()) !== NULL
					) { // Tous les autres cas

						$eAccount = $eOperation['account?']()->fetch();
						if($eAccount['vatRate'] !== NULL) {

							$vatRateDefault = $eOperation['account?']()->fetch()['vatRate'];

						} else if($eAccount['vatAccount?']()->fetch()->exists() === TRUE) {

							$vatRateDefault = $eAccount['vatAccount?']()->fetch()['vatRate'];

						}
					}
					$vatAmountDefault = ($vatRateDefault) ? round(($defaultValues['amount'] ?? 0) * $vatRateDefault / 100,2) : '';

				}

				$eOperation['vatRate'.$suffix] = '';

				$vatValueField = '<div data-wrapper="vatValue'.$suffix.'" class="company_form_group-with-tip">';
					$vatValueField .= $form->inputGroup(
						$form->addon(OperationWriteUi::getAmountButtonIcons('vatValue', $index)).
						$form->calculation(
							'vatValue'.$suffix,
							$vatAmountDefault ?? '',
							['data-index' => $index, 'data-field' => 'vatValue', 'after' => $form->unit(s("€"))]
						),
					);
					$vatValueField .= '<div data-vat-value-warning class="hide" data-index="'.$index.'">';
						$vatValueField .= '<a class="btn btn-only-icon btn-outline-warning" data-dropdown="bottom" data-dropdown-hover="true" data-vat-value-link data-index="'.$index.'" onclick="Operation.setVatValue('.$index.');">';
							$vatValueField .= \Asset::icon('exclamation-triangle');
						$vatValueField .= '</a>';
						$vatValueField .= '<div class="dropdown-list dropdown-list-bottom">';
							$vatValueField .= '<span class="dropdown-item">';
								$vatValueField .= s(
									"La valeur indiquée de la TVA, {vatValue}, ne correspond pas au calcul (montant HT * taux de TVA) qui est {vatValueCalculated}.",
									[
										'vatValue' => '<b><span data-vat-value-vat-warning-value data-index="'.$index.'"></span></b>',
										'vatValueCalculated' => '<b><span data-vat-value-vat-warning-calculated-value data-index="'.$index.'"></span></b>',
									]
								);
							$vatValueField .= '</span>';
						$vatValueField .= '</div>';
					$vatValueField .= '</div>';
				$vatValueField .= '</div>';

				$vatRateField = '<fieldset data-wrapper="vatRate'.$suffix.'">';
					$vatRateField .= '<legend>'.s("Taux de TVA").'</legend>';
					$vatRateField .= $form->inputGroup(
						$form->number(
							'vatRate'.$suffix,
							$vatRateDefault,
							['data-index' => $index, 'data-field' => 'vatRate', 'data-vat-rate' => $form->getId(), 'min' => 0, 'step' => 0.01, 'tabindex' => -1],
						).$form->unit(s("%"))
					);

					if($eOperation['patternVatUnknown'] ?? FALSE) {
						$vatRateField .= \util\FormUi::info(s("La trame déduit une part de cette TVA, mais son compte ne donne aucun taux. Indiquez-le pour que la déduction se calcule."));
					}

				$vatRateField .= '</fieldset>';

				$amountIncludingVatField = '<div data-wrapper="amountIncludingVAT'.$suffix.'" class="company_form_group-with-tip">';
					$amountIncludingVatField .= $form->inputGroup($form->addon(self::getAmountButtonIcons('amountIncludingVAT', $index))
						.$form->calculation(
							'amountIncludingVAT'.$suffix,
							$defaultValues['amountIncludingVAT'] ?? '',
							[
								'min' => 0, 'step' => 0.01,
								'data-field' => 'amountIncludingVAT',
								'data-index' => $index,
								'after' => $form->unit(s("€")),
							]
						)
					);
					$amountIncludingVatField .= '<div data-amount-including-vat-warning class="hide" data-index="'.$index.'">';
						$amountIncludingVatField .= '<a class="btn btn-only-icon btn-outline-warning operation-hint" data-dropdown="bottom" data-dropdown-hover="true" data-vat-rate-link data-index="'.$index.'" onclick="Operation.setAmountIncludingVat('.$index.');">';
							$amountIncludingVatField .= \Asset::icon('exclamation-triangle');
						$amountIncludingVatField .= '</a>';
						$amountIncludingVatField .= '<div class="dropdown-list dropdown-list-bottom">';
							$amountIncludingVatField .= '<span class="dropdown-item">';
								$amountIncludingVatField .= s(
									"Le montant de <b>{amountIncludingVat} TTC</b> n'est pas cohérent avec le calcul (HT + TVA) qui est de <b>{amountIncludingVatCalculated}</b>",
									[
										'amountIncludingVat' => '<span data-amount-including-vat-warning-value data-index="'.$index.'"></span>',
										'amountIncludingVatCalculated' => '<span data-amount-including-vat-warning-calculated-value data-index="'.$index.'"></span>',
									]
								);
							$amountIncludingVatField .= '</span>';
						$amountIncludingVatField .= '</div>';
					$amountIncludingVatField .= '</div>';
				$amountIncludingVatField .= '</div>';

				$vatRuleField = '<fieldset>';
					$vatRuleField .= '<legend>'.s('Règle de TVA').' '.\learning\HelpUi::getButton(\learning\HelpUi::url('tva-ecritures'), blank: TRUE, size: 'btn-xs').'</legend>';
					$vatRuleField .= $form->dynamicField($eOperation, 'vatRule'.$suffix, function($d) use($index, $eFinancialYear) {
					$d->attributes['data-field'] = 'vatRule';
					$d->attributes['data-index'] = $index;
					// Au livre, la liste suit le sens de la ligne (`Operation.refreshVatRules()`)
					if($eFinancialYear->isCashReceipts()) {
						$d->attributes['data-rules-credit'] = join(',', CashReceiptsBookLib::VAT_RULES[Operation::CREDIT]);
						$d->attributes['data-rules-debit'] = join(',', CashReceiptsBookLib::VAT_RULES[Operation::DEBIT]);
						$d->attributes['onrender'] = 'Operation.refreshVatRules('.$index.');';
					}
				});
					$vatRuleField .= self::getAutoLiquidationWarning($eOperation, $index, $restrictsIntracomGoods, $eFinancialYear['plan'] ?? \company\CompanySetting::DEFAULT_PLAN);
				$vatRuleField .= '</fieldset>';

			}

			if($hasVat) {

				$h .= '<div class="operation-amounts-container">';
					$h .= '<div>';
						$h .= $amountField;
						$h .= $vatValueField;
						$h .= $amountIncludingVatField;
					$h .= '</div>';
					$h .= '<div>';
						$h .= $vatRateField;
						$h .= $vatRuleField;
					$h .= '</div>';
				$h .= '</div>';

			} else {

				$h .= $amountField;

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Une acquisition intracommunautaire de biens fait sortir du régime simplifié (BOI-TVA-DECLA-10-20,
	 * § 20) : le 3517-S n'a d'ailleurs aucune ligne pour l'accueillir. L'avertissement ne vaut donc que
	 * pour une structure qui déclare sur ce formulaire (CA12), et seulement sur un achat de biens
	 * autoliquidé — un achat de prestations se déclare ligne AC sans changer de régime. Le 3517-AGR
	 * (CA12A) n'est pas concerné : sa ligne 13 accueille ces acquisitions (cf.
	 * VatLib::hasIntracomGoodsIncompatibility()).
	 *
	 * Règle et compte se choisissent dans n'importe quel ordre : le script réévalue les deux à chaque
	 * changement, à partir des classes de comptes portées ici (cf. AccountLabelLib::isService()).
	 */
	private static function getAutoLiquidationWarning(Operation $eOperation, int $index, bool $restrictsIntracomGoods, string $plan): string {

		if($restrictsIntracomGoods === FALSE) {
			return '';
		}

		$serviceClasses = \account\AccountSetting::AUTOLIQUIDATION_SERVICE_CLASSES[$plan]
			?? \account\AccountSetting::AUTOLIQUIDATION_SERVICE_CLASSES[\financialYear\FinancialYear::AGRICULTURAL];

		$goodsClasses = [\account\AccountSetting::CHARGE_ACCOUNT_CLASS, \account\AccountSetting::ASSET_GENERAL_CLASS];

		$accountLabel = (string)($eOperation['accountLabel'] ?? '');

		$isVisible = (
			($eOperation['vatRule'] ?? NULL) === Operation::VAT_AUTO_LIQUIDATION
			and $accountLabel !== ''
			and \account\AccountLabelLib::isFromClasses($accountLabel, $goodsClasses)
			and \account\AccountLabelLib::isService($accountLabel, $plan) === FALSE
		);

		$h = '<div data-vat-rule-warning class="mt-1'.($isVisible ? '' : ' hide').'" data-index="'.$index.'"';
			$h .= ' data-goods-classes="'.join(',', $goodsClasses).'"';
			$h .= ' data-service-classes="'.join(',', $serviceClasses).'">';
			$h .= '<a class="btn btn-warning operation-hint" data-dropdown="bottom" data-dropdown-hover="true">';
				$h .= \Asset::icon('exclamation-triangle').' '.s("Acquisition intracommunautaire");
			$h .= '</a>';
			$h .= '<div class="dropdown-list dropdown-list-bottom operation-vat-rule-warning">';
				$h .= '<span class="dropdown-item">';
					// Le libellé du champ porte déjà un lien vers la documentation : inutile de le répéter ici
					$h .= s("Vous déclarez au régime simplifié sur le formulaire 3517-S : une <b>acquisition intracommunautaire de biens</b> y est incompatible et oblige à passer au réel normal. Un <b>achat de prestation de services</b>, lui, ne change rien.");
				$h .= '</span>';
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Une dépense en espèces s'écrit au cahier de caisse quand la structure en tient un actif : la phrase se
	 * recopie sous le moyen de paiement de la ligne qui choisit Espèces (`Operation.refreshCashHint()`).
	 */
	public static function getCashRegisterHint(\cash\Register $eRegister): string {

		if($eRegister->empty()) {
			return '';
		}

		$h = '<div id="operation-cash-register-hint" class="hide" data-cash-method="'.$eRegister['paymentMethod']['id'].'">';
			$h .= s("Passez par votre <link>cahier de caisse espèces</link> pour saisir cette écriture.", ['link' => '<a href="'.\structure\StructureUi::urlCash($eRegister).'" target="_blank">']);
		$h .= '</div>';

		return $h;

	}

	/**
	 * Les renvois aux emprunts qu'appelle le compte d'une écriture, rendus une fois pour toute la saisie :
	 * le compte se choisit après le rendu, et une écriture ajoutée ensuite ne repasse pas par ici.
	 * `Operation.refreshLoanWarning()` recopie sous le compte de chaque écriture celui qui lui revient. Un lien
	 * s'ouvre dans un autre onglet, pour ne pas perdre la saisie.
	 */
	public static function getLoanWarnings(\structure\Structure $eStructure): string {

		if($eStructure['loansLink'] === FALSE) {
			return '';
		}

		$excludedClasses = array_merge([\account\AccountSetting::BOND_PREMIUM_CLASS], \account\AccountSetting::LOAN_ACCRUED_INTERESTS_CLASSES);

		$h = '<div id="operation-loan-warnings" class="hide"';
			$h .= ' data-loan-classes="'.\account\AccountSetting::LOANS_CLASS.'"';
			$h .= ' data-loan-excluded-classes="'.join(',', $excludedClasses).'"';
			$h .= ' data-loan-interest-classes="'.\account\AccountSetting::CHARGE_BANK_INTERESTS_ACCOUNT_CLASS.'">';

			foreach($eStructure['cLoan'] as $eLoan) {
				$h .= '<div data-loan-account="'.encode($eLoan['accountLabel']).'">';
					$h .= \Asset::icon('bank').' '.s("Compte de l'emprunt {value}.", ['value' => '<a href="'.\loan\LoanUi::url($eLoan, $eStructure).'" target="_blank">'.encode($eLoan['name']).'</a>']);
				$h .= '</div>';
			}

			$h .= '<div data-loan-none>';
				$h .= \Asset::icon('bank').' '.s("Aucun emprunt n'est rattaché à ce compte.");
				if($eStructure['loanCreate']) {
					$h .= ' <a href="'.\structure\StructureUi::urlConnected('/loan/:create', $eStructure).'" target="_blank">'.s("Saisir l'emprunt").'</a>';
				}
			$h .= '</div>';

			if($eStructure['cLoan']->notEmpty()) {
				$h .= '<div data-loan-interest>';
					$h .= \Asset::icon('bank').' <a href="'.\loan\LoanUi::urlList($eStructure).'" target="_blank">'.s("Voir vos emprunts").'</a>';
				$h .= '</div>';
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Au livre, le 512 n'a aucune section : sur une banque qui a sa subdivision, il désigne aussi la banque, et la
	 * saisie le refuse (`OperationLib::validateBankAccount()`).
	 */
	private static function getBankAccountWarning(Operation $eOperation, \bank\Cashflow $eCashflow, \financialYear\FinancialYear $eFinancialYear, int $index): string {

		$accountNumber = $eCashflow['account']['accountNumber'];
		$accountNumbers = [$accountNumber];

		if(
			$eFinancialYear->isCashReceipts() and
			$accountNumber !== NULL and
			$accountNumber !== \account\AccountSetting::BANK_ACCOUNT_CLASS
		) {
			$accountNumbers[] = \account\AccountSetting::BANK_ACCOUNT_CLASS;
		}

		$isVisible = in_array($eOperation['accountNumber'] ?? NULL, $accountNumbers, TRUE);

		$h = '<div data-bank-account-warning="'.encode(implode(' ', $accountNumbers)).'" data-index="'.$index.'" class="color-warning font-sm mt-1'.($isVisible ? '' : ' hide').'">';
			$h .= s("L'écriture en {value} est créée automatiquement avec l'opération bancaire, vous n'avez pas à la saisir.", ['value' => encode($accountNumber)]);
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le compte de la saisie, dans le pied du panneau : débit et crédit au journal, montant affecté depuis
	 * une opération bancaire, et le badge de l'écart. OperationAmount.refreshBalance() le tient à jour.
	 * Rien au livre des recettes hors banque, où une recette ou une dépense ne s'équilibre pas.
	 */
	public static function getCreateBalance(\financialYear\FinancialYear $eFinancialYear, bool $isFromCashflow): string {

		if($isFromCashflow === FALSE and $eFinancialYear->isCashReceipts()) {
			return '';
		}

		$h = '<div id="operation-create-balance" class="operation-create-balance">';

			if($isFromCashflow) {

				$h .= '<span>'.s("Affecté {allocated} sur {total}", ['allocated' => '<b data-balance-value="allocated"></b>', 'total' => '<b data-balance-value="total"></b>']).'</span>';
				$h .= '<span class="badge badge-success hide" data-balance-state="balanced">'.s("Tout est affecté").'</span>';
				$h .= '<span class="badge badge-neutral hide" data-balance-state="missing">'.s("Manque {value}", ['value' => '<span data-balance-value="gap"></span>']).'</span>';
				$h .= '<span class="badge badge-neutral hide" data-balance-state="tooMuch">'.s("{value} en trop", ['value' => '<span data-balance-value="gap"></span>']).'</span>';

			} else {

				$h .= '<span>'.s("Débit {debit} · Crédit {credit}", ['debit' => '<b data-balance-value="debit"></b>', 'credit' => '<b data-balance-value="credit"></b>']).'</span>';
				$h .= '<span class="badge badge-success hide" data-balance-state="balanced">'.s("Équilibré").'</span>';
				$h .= '<span class="badge badge-neutral hide" data-balance-state="gap">'.s("Écart de {value}", ['value' => '<span data-balance-value="gap"></span>']).'</span>';

			}

		$h .= '</div>';

		return $h;

	}

	public static function getCreateGrid(
		\structure\Structure $eStructure,
		Operation $eOperation,
		\bank\Cashflow $eCashflow,
		\financialYear\FinancialYear $eFinancialYear,
		int $index,
		\util\FormUi $form,
		array $defaultValues,
		\Collection $cPaymentMethod,
		bool $hasVat,
		bool $restrictsIntracomGoods = FALSE,
		?float $amountToAllocate = NULL,
	): string {

		$suffix = '['.$index.']';

		// data-asset ouvre la ligne d'immobilisation dans la grille : le CSS la masque sans lui, et les
		// compteurs de lignes de la grille la comptent avec. Posé ici quand le compte de départ l'appelle
		// déjà, et par le JS ensuite à chaque changement de compte.
		$hasAsset = ($eOperation->acceptAssetSelection($eFinancialYear) or $eOperation->acceptExpenseField($eFinancialYear));

		$h = '<div id="operation-create-list" class="operation-create-several-container" data-columns="1" style="--columns-number:1" data-cashflow="'.($eCashflow->notEmpty() ? '1' : '0').'" data-vat="'.($hasVat ? '1' : '0').'"'.($hasAsset ? ' data-asset' : '').' '.attrs(self::getPaymentAttributes($eFinancialYear, $eCashflow, new \Collection([$eOperation]))).'>';

			$h .= self::getCreateHeader($hasVat, $eFinancialYear, $eCashflow, action: 'create', amountToAllocate: $amountToAllocate);
			$h .= self::getFieldsCreateGrid($form, $eOperation, $eCashflow, $eFinancialYear, $suffix, $defaultValues, [], $cPaymentMethod, $hasVat, $restrictsIntracomGoods);


		$h .= '</div>';

		return self::getCreateTabsWrapper($eFinancialYear, 1, 0, $h);

	}

	private static function getLineName(\financialYear\FinancialYear $eFinancialYear, int $number): string {

		return $eFinancialYear->isCashReceipts() ?
			s("Ligne {number}", ['number' => $number]) :
			s("Écriture #{number}", ['number' => $number]);

	}

	/**
	 * Les onglets des écritures, qui ne paraissent qu'au téléphone, où la grille ne montre qu'une écriture
	 * à la fois (operation.css) : chaque colonne porte le data-tab de son onglet. Le conteneur .tabs ne
	 * porte pas d'identifiant, sans quoi Lime.Tab retiendrait l'onglet choisi d'une saisie à l'autre.
	 */
	private static function getCreateTabsWrapper(\financialYear\FinancialYear $eFinancialYear, int $operations, int $selected, string $grid): string {

		return \main\DesignUi::getPageTabs(
			self::getCreateTabs($eFinancialYear, $operations, $selected),
			panels: $grid,
			attributes: ['class' => 'operation-create-tabs', 'onrender' => 'Operation.refreshTabs()'],
		);

	}

	/**
	 * Chaque réponse qui ajoute ou retire des écritures renvoie les onglets entiers ; le sens et le
	 * montant de chacune se remplissent côté client (Operation.refreshTabDetails()), seul à les connaître
	 * pendant la saisie. Le formulaire d'une trame les reprend sans ce détail (PatternUi::getForm()) : il
	 * sert à suivre l'équilibre d'une saisie, et une trame n'en a pas à tenir, ses montants étant des règles
	 * de calcul (amountMode) appliquées au moment de saisir.
	 */
	public static function getCreateTabs(\financialYear\FinancialYear $eFinancialYear, int $operations, int $selected): string {

		$h = '';

		for($index = 0; $index < $operations; $index++) {

			$label = '<div>';
				$label .= '<span class="tab-item-name">'.self::getLineName($eFinancialYear, $index + 1).'</span>';
				$label .= '<span class="operation-create-tab-error">'.\Asset::icon('exclamation-circle-fill').'</span>';
				$label .= '<span class="tab-item-detail"></span>';
			$label .= '</div>';

			$h .= \main\DesignUi::getTabItem($index, $label, $index === $selected);

		}

		return $h;

	}

	// data-payment ouvre les deux lignes de paiement comme data-asset ouvre celle d'immobilisation :
	// posé ici selon les comptes de départ, et par le JS ensuite à chaque changement de compte.
	private static function getPaymentAttributes(\financialYear\FinancialYear $eFinancialYear, \bank\Cashflow $eCashflow, \Collection $cOperation): array {

		if($eCashflow->notEmpty() or $eFinancialYear->isAccrualEnabled() === FALSE) {
			return [];
		}

		$attributes = ['data-payment-rule' => 'financial'];

		if($cOperation->find(fn($e) => $e->isFinancialAccount())->notEmpty()) {
			$attributes['data-payment'] = '';
		}

		return $attributes;

	}

	public static function getUpdateGrid(
		\financialYear\FinancialYear $eFinancialYear,
		\util\FormUi $form,
		\Collection $cPaymentMethod,
		\Collection $cOperation,
		\bank\Cashflow $eCashflow,
		Operation $eOperationRequested,
		bool $hasVat,
		string $for,
		bool $restrictsIntracomGoods = FALSE,
		?float $amountToAllocate = NULL,
	): string {

		$isFromCashflow = $eCashflow->notEmpty();

		$index = 0;

		$h = '';

		if($eCashflow->notEmpty()) {
			$h .= '<span name="cashflow-amount" class="hide">'.$eCashflow['amount'].'</span>';
			$h .= $form->hidden('type', $eCashflow['type']);
			$h .= $form->hidden('cashflow', $eCashflow['id']);
		}

		$attributes = [
			'class' => 'operation-create-several-container',
			'data-columns' => $cOperation->count(),
			'style' => '--columns-number:'.$cOperation->count(),
			'data-cashflow' => $isFromCashflow ? '1' : '0',
			'data-vat' => $hasVat ? '1' : '0',
		];

		// La colonne d'immobilisation s'ouvre dès qu'une ligne l'appelle. Sans cela, le CSS la masquait
		// et le champ d'une écriture de cession restait invisible tant qu'on n'avait pas retapé son
		// compte : à la modification, la fiche rattachée ne se voyait donc nulle part.
		if($cOperation->find(fn($e) => $e->acceptAssetSelection($eFinancialYear) or $e->acceptExpenseField($eFinancialYear))->notEmpty()) {
			$attributes['data-asset'] = '';
		}
		$attributes['id'] = ($for === 'update') ? 'operation-update-list' : 'operation-create-list';
		$attributes += self::getPaymentAttributes($eFinancialYear, $eCashflow, $cOperation);

		if($eCashflow->empty()) {
			$attributes['onrender'] = 'OperationAmount.checkAmounts(0);';
		}

		$columns = '';
		$selected = 0;

		foreach($cOperation as $eOperation) {

			$suffix = '['.$index.']';
			$eOperation['isRequested'] = ($eOperationRequested->notEmpty() and $eOperationRequested['id'] === $eOperation['id']);

			if($eOperation['isRequested']) {
				$selected = $index;
			}

			// En autoliquidation la TVA n'est pas payée au fournisseur : le TTC reste le HT (cf. amount.js)
			$eOperation['amountIncludingVAT'] = (($eOperation['vatRule'] ?? NULL) === Operation::VAT_AUTO_LIQUIDATION)
				? $eOperation['amount']
				: $eOperation['amount'] + ($eOperation['vatAmount'] ?? 0);
			$columns .= self::getFieldsCreateGrid($form, $eOperation, $eCashflow, $eFinancialYear, $suffix, $eOperation->getArrayCopy(), [], $cPaymentMethod, $hasVat, $restrictsIntracomGoods);
			$index++;
		}

		$grid = '<div '.attrs($attributes).'>';
			$grid .= self::getCreateHeader($hasVat, $eFinancialYear, $eCashflow, action: $for, cOperation: $cOperation, amountToAllocate: $amountToAllocate);
			$grid .= $columns;
		$grid .= '</div>';

		$h .= self::getCreateTabsWrapper($eFinancialYear, $cOperation->count(), $selected, $grid);

		return $h;

	}

	public function getAttach(\structure\Structure $eStructure, \Collection $cOperation, \Collection $cOperationHash, \Collection $cCashflow, float $amountLeft, string $query, ?string $tip): \Panel {

		\Asset::css('journal', 'operation.css');
		\Asset::js('journal', 'operation.js');

		$h = '';

		if($tip) {
			$h .= new \structure\TipUi()->getTip($eStructure, $tip);
		}

		$h .= '<h3>';
			$h .= p("Écriture à rattacher", "Groupe d'écritures à rattacher", $cOperationHash->count());
		$h .= '</h3>';

		$h .= '<div class="bg-background">';
			$h .= new JournalUi()->list($eStructure, NULL, $cOperationHash, $eStructure['eFinancialYear'], readonly: TRUE, displayTotal: TRUE);
		$h .= '</div>';

		if($cOperation->contains(fn($e) => \account\AccountLabelLib::isFromClass($e['accountLabel'], \account\AccountSetting::BANK_ACCOUNT_CLASS))) {
			$h .= '<div class="color-warning">';
				$h .= s("Attention, dans les écritures que vous avez sélectionnées, il y a déjà des écritures en compte de banques <b>{bankAccount}</b>.", ['bankAccount' => \account\AccountSetting::BANK_ACCOUNT_CLASS]);
			$h .= '</div>';
		}

		$h .= '<h3 class="mt-1">';
			$h .= s("Rattachement");
		$h .= '</h3>';

		$form = new \util\FormUi();
		$dialogOpen = $form->openAjax(\structure\StructureUi::urlConnected('/journal/operations:doAttach'), ['method' => 'post', 'id' => 'operations-doAttach', 'class' => 'panel-dialog']);

		foreach($cOperation as $eOperation) {
			$h .= $form->hidden('operations[]', $eOperation['id']);
		}

		$eThidParty = $cOperation->first()['thirdParty'];
		$h .= $form->group(
			s("Tiers").\util\FormUi::asterisk(),
			$form->dynamicField(new \journal\Operation(['thirdParty' => $eThidParty]), 'thirdParty', function($d) use($form, $eThidParty) {
				$d->autocompleteDispatch = '[data-third-party="'.$form->getId().'"]';
				$d->attributes['data-third-party'] = $form->getId();
				$d->default = fn($e, $property) => GET('thirdParty');
				$d->label = '';
			}),
			['data-wrapper' => 'third-party']
		);

		$cashflow = '<div id="operation-attach-cashflow" data-url="'.\structure\StructureUi::urlConnected('/journal/operations:queryCashflowForAttach', $eStructure).'" data-amount-left="'.$amountLeft.'">';

			$cashflow .= '<div class="operation-attach-search mb-1">';
				$cashflow .= $form->text('query', $query, [
					'placeholder' => s("Rechercher dans les libellés des opérations bancaires"),
					'onkeydown' => 'if(event.key === "Enter") { event.preventDefault(); JournalOperationAttach.search(); }',
				]);
				$cashflow .= '<a class="btn btn-outline-primary" onclick="JournalOperationAttach.search()">'.s("Rechercher").'</a>';
			$cashflow .= '</div>';

			$cashflow .= '<div data-cashflow-list>';
				$cashflow .= self::getAttachCashflowList($eStructure, $cCashflow, [], $query);
			$cashflow .= '</div>';

		$cashflow .= '</div>';

		$h .= $form->group(
			s("Opérations bancaires").\util\FormUi::asterisk(),
			$cashflow,
			['data-wrapper' => 'cashflow']
		);

		$footer = '<div class="operation-attach-validate" onrender="JournalOperationAttach.updateTotal()">';

			$footer .= '<div class="operation-attach-amounts">';

				$footer .= '<div>';
					$footer .= '<div class="util-annotation">'.s("À rattacher").'</div>';
					$footer .= '<div class="operation-attach-amount">'.\util\TextUi::money(abs($amountLeft)).'</div>';
				$footer .= '</div>';

				$footer .= '<div>';
					$footer .= '<div class="util-annotation">'.s("Sélectionné").'</div>';
					$footer .= '<div class="operation-attach-amount" data-field="cashflowTotal">'.\util\TextUi::money(0).'</div>';
				$footer .= '</div>';

				$footer .= '<div data-field="cashflowRemaining"';
					$footer .= ' data-text-remaining-label="'.s("Solde restant").'"';
					$footer .= ' data-text-over-label="'.s("Dépassement").'"';
					$footer .= ' data-text-balanced="'.s("Intégralement rattachée").'"';
				$footer .= '></div>';

			$footer .= '</div>';

			$footer .= $form->submit(s("Rattacher"), ['class' => 'btn btn-secondary']);

		$footer .= '</div>';

		return new \Panel(
			id: 'panel-operation-attach',
			title: p("Rattacher l'écriture à une opération bancaire", "Rattacher les écritures à une opération bancaire", $cOperation->count()),
			body: $h,
			footer: $footer,
			dialogOpen : $dialogOpen,
			dialogClose: $form->close(),
		);

	}

	public static function getAttachCashflowList(\structure\Structure $eStructure, \Collection $cCashflow, array $selectedIds, string $query): string {

		$form = new \util\FormUi();

		if($cCashflow->empty()) {

			$h = '<div class="util-block-info">';

				if(trim($query) === '') {
					$h .= s("Recherchez une opération bancaire par son libellé pour commencer, par exemple <b>{example}</b>.", ['example' => s("Commission")]);
				} else {
					$h .= s("Aucune opération bancaire en attente d'écritures ne correspond à cette recherche sur cet exercice. Tentez l'action dans l'autre sens en <link>partant des opérations bancaires</link> pour y rattacher vos écritures !", ['link' => '<a href="'.\structure\StructureUi::urlBankOperations($eStructure).'?status=waiting'.'">']);
				}

			$h .= '</div>';

			return $h;

		}

		$h = '<div class="util-overflow-sm">';

		$h .= '<table class="tr-hover tr-even bg-background">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th class="td-checkbox"></th>';
					$h .= '<th>'.s("Date").'</th>';
					$h .= '<th>'.s("Libellé").'</th>';
					$h .= '<th class="text-end td-min-content">'.s("Débit").'</th>';
					$h .= '<th class="text-end td-min-content">'.s("Crédit").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				foreach($cCashflow as $eCashflow) {

					$h .= '<tr>';
						$h .= '<td class="td-checkbox">';
							$h .= $form->checkbox('cashflow[]', $eCashflow['id'], [
								'checked' => in_array($eCashflow['id'], $selectedIds),
								'data-amount' => $eCashflow['amount'],
								'onclick' => 'JournalOperationAttach.updateTotal()',
							]);
						$h .= '</td>';
						$h .= '<td>';
							$h .= \util\DateUi::numeric($eCashflow['date']);
						$h .= '</td>';
						$h .= '<td>';
							$h .= encode($eCashflow->getMemo());
						$h .= '</td>';
						$h .= '<td class="text-end t-highlight td-min-content">';
							if($eCashflow['amount'] < 0) {
								$h .= \util\TextUi::money($eCashflow['amount']);
							}
						$h .= '</td>';
						$h .= '<td class="text-end t-highlight td-min-content">';
							if($eCashflow['amount'] >= 0) {
								$h .= \util\TextUi::money($eCashflow['amount']);
							}
						$h .= '</td>';
					$h .= '</tr>';

				}

			$h .= '</tbody>';
		$h .= '</table>';

		$h .= '</div>';

		$h .= '<div class="util-annotation">';

			if($cCashflow->count() >= \bank\BankSetting::MAX_FOR_ATTACH) {
				$h .= s("Seules les {value} opérations bancaires les plus récentes sont affichées, affinez votre recherche pour trouver les autres.", \bank\BankSetting::MAX_FOR_ATTACH).' ';
			}

			$h .= s("Vous ne trouvez pas l'opération que vous cherchez ? Essayez de la retrouver en <link>consultant toutes les opérations bancaires sans écriture</link>.", ['link' => '<a href="'.\structure\StructureUi::urlBankOperations($eStructure).'?status=waiting'.'">']);

		$h .= '</div>';

		return $h;

	}

	public static function getAutocompleteDescriptions(string $description): array {

		\Asset::css('media', 'media.css');

		return [
			'value' => $description,
			'itemText' => $description,
			'itemHtml' => encode($description),
		];

	}

	/**
	 * Au livre des recettes, une écriture se lit par sa nature et son montant TTC, celui qui s'additionne au total
	 * sélectionné ; le tiers et la référence tiennent sur une seule ligne secondaire.
	 */
	private static function getAutocompleteCashReceipts(Operation $eOperation, float $amount): string {

		$amountText = \util\TextUi::money($amount);

		$h = encode($eOperation['description']).' · ';
		$h .= match($eOperation['cashReceiptsNature']) {
			CashReceiptsBookLib::RECEIPTS => s("Recette de {amount}", ['amount' => $amountText]),
			CashReceiptsBookLib::PURCHASES => s("Dépense de {amount}", ['amount' => $amountText]),
			CashReceiptsBookLib::ASSETS => s("Investissement de {amount}", ['amount' => $amountText]),
			CashReceiptsBookLib::CONTRIBUTIONS, CashReceiptsBookLib::DEPOSITS, CashReceiptsBookLib::LOANS => $amountText,
		};

		$annotations = [];

		if($eOperation['thirdParty']->notEmpty()) {
			$annotations[] = \Asset::icon('person-rolodex').' '.encode($eOperation['thirdParty']['name']);
		}

		if($eOperation['document']) {
			$annotations[] = encode($eOperation['document']);
		}

		if($annotations) {
			$h .= '<div class="util-annotation">'.implode(' · ', $annotations).'</div>';
		}

		return $h;

	}

	public static function getAutocomplete(\bank\Cashflow $eCashflow, Operation $eOperation): array {

		\Asset::css('media', 'media.css');

		if($eOperation['document']) {
			$document = '<br /><small class="color-muted">'.s("Pièce comptable : ").encode($eOperation['document']).'</small>';
		} else {
			$document = '';
		}

		$tableRow = \bank\CashflowUi::getOperationLineForAttachment($eCashflow, $eOperation);

		$amountExcludingVat = 0;
		$amountIncludingVat = 0;

		foreach($eOperation['cOperationHash'] as $eOperationHash) {

			if(\account\AccountLabelLib::isFromClass($eOperationHash['accountLabel'], \account\AccountSetting::BANK_ACCOUNT_CLASS)) {
				continue;
			}

			$amountIncludingVat += $eOperationHash['type'] === \journal\Operation::DEBIT ? $eOperationHash['amount'] : -1 * $eOperationHash['amount'];

			if(\account\AccountLabelLib::isFromClass($eOperationHash['accountLabel'], \account\AccountSetting::VAT_CLASS) === FALSE) {
				if($eOperationHash['type'] === \journal\Operation::DEBIT) {
					$amountExcludingVat += $eOperationHash['amount'];
				} else {
					$amountExcludingVat += (-1 * $eOperationHash['amount']);
				}
			}

		}

		$itemHtml = '<div style="display: flex; gap: 0.5rem;">';
			$itemHtml .= '<div class="text-end">';
				$itemHtml .= \util\DateUi::numeric($eOperation['date']);
			$itemHtml .= '</div>';
			$itemHtml .= '<div>';
				if($eOperation['cashReceiptsNature'] !== NULL) {
					$itemHtml .= self::getAutocompleteCashReceipts($eOperation, $eOperation['cOperationHash']->notEmpty() ? abs($amountIncludingVat) : $eOperation['amount']);
				} else if($eOperation['cOperationHash']->notEmpty()) {
					$itemHtml .= encode($eOperation['description']).' - '.s("Opération de {amount} <small>HT</small> ({amountIncludingVat} <small>TTC</small>)", [
						'amount' => \util\TextUi::money(abs($amountExcludingVat)),
						'amountIncludingVat' => \util\TextUi::money(abs($amountIncludingVat)),
					]);
				} else {
					$itemHtml .= encode($eOperation['description']).' - '.s("{type} de {amount}", [
						'type' => OperationUi::p('type')->values[$eOperation['type']],
						'amount' => \util\TextUi::money($eOperation['amount']),
					]);

				}

				if($eOperation['cashReceiptsNature'] === NULL) {

					if($eOperation['thirdParty']->notEmpty()) {
						$itemHtml .= '<br />';
						$itemHtml .= \Asset::icon('person-rolodex').' '.encode($eOperation['thirdParty']['name']);
					}

					$itemHtml .= $document;

				}
			$itemHtml .= '</div>';
		$itemHtml .= '</div>';

		return [
			'value' => $eOperation['id'],
			'itemText' => $eOperation['description'],
			'itemHtml' => $itemHtml,
			'tableRow' => $tableRow,
		];

	}

	public function query(\PropertyDescriber $d, \structure\Structure $eStructure, \bank\Cashflow $eCashflow, bool $multiple = FALSE) {

		$d->prepend = \Asset::icon('journal-bookmark');
		$d->field = 'autocomplete';

		$d->placeholder ??= s("Écriture...");
		$d->multiple = $multiple;

		$d->autocompleteUrl = \structure\StructureUi::urlConnected('/journal/operation:query', $eStructure);
		$d->autocompleteResults = function(Operation $eOperation) use($eCashflow) {
			return self::getAutocomplete($eCashflow, $eOperation);
		};

	}

	public static function getAutocompleteDeferral(\structure\Structure $eStructure, Operation $eOperation): array {

		\Asset::css('media', 'media.css');

		if($eOperation['document']) {
			$document = '<br /><small class="color-muted">'.s("Pièce comptable : ").encode($eOperation['document']).'</small>';
		} else {
			$document = '';
		}

		$itemHtml = '<div style="display: flex; gap: 0.5rem;">';
			$itemHtml .= '<div class="text-end">';
				$itemHtml .= \util\DateUi::numeric($eOperation['date']);
				$itemHtml .= '<br />'.encode($eOperation['accountLabel']);
			$itemHtml .= '</div>';
			$itemHtml .= '<div>';
				$itemHtml .= encode($eOperation['description']).' - '.s("{type} de {amount}", [
					'type' => \journal\OperationUi::p('type')->values[$eOperation['type']],
					'amount' => \util\TextUi::money($eOperation['amount']),
				]);
				if($eOperation['thirdParty']->notEmpty()) {
					$itemHtml .= '<br />';
					$itemHtml .= \Asset::icon('person-rolodex').' '.encode($eOperation['thirdParty']['name']);
				}

				$itemHtml .= $document;
			$itemHtml .= '</div>';
		$itemHtml .= '</div>';

		return [
			'value' => $eOperation['id'],
			'itemHtml' => $itemHtml,
			'itemText' => $eOperation['description'].' - '.s(
					"{type} de {amount}", [
					'type' => \journal\OperationUi::p('type')->values[$eOperation['type']],
					'amount' => $eOperation['amount'].' €',
				]
			)
		];

	}

	public function queryForDeferral(\PropertyDescriber $d, \structure\Structure $eStructure, bool $multiple = FALSE) {

		$d->prepend = \Asset::icon('journal-bookmark');
		$d->field = 'autocomplete';

		$d->placeholder ??= s("Écriture...");
		$d->multiple = $multiple;

		$d->autocompleteUrl = \structure\StructureUi::urlConnected('/journal/operation:queryForDeferral', $eStructure);
		$d->autocompleteResults = function(Operation $eOperation) use($eStructure) {
			return self::getAutocompleteDeferral($eStructure, $eOperation);
		};

	}

	public function queryDescription(\PropertyDescriber $d, \structure\Structure $eStructure, bool $multiple = FALSE) {

		$d->prepend = \Asset::icon('pencil-fill');
		$d->field = 'autocomplete';

		$d->placeholder ??= s("Libellé...");
		$d->multiple = $multiple;

		$d->autocompleteUrl = \structure\StructureUi::urlConnected('/journal/operation:queryDescription', $eStructure);
		$d->autocompleteResults = function(string $description) {
			return self::getAutocompleteDescriptions($description);
		};

		$d->autocompleteTextual = TRUE;

	}

}

?>
