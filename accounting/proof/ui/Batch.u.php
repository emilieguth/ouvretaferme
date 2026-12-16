<?php
namespace proof;

/**
 * Les panneaux des actions de masse de la liste « Nouveaux » : créer les écritures, corriger le tiers ou le type,
 * mettre à la corbeille. Chacun pose ses champs, puis pèse le geste (`DesignUi::getWeigh()`) et détaille les
 * justificatifs en deux tables, les ignorés d'abord avec leur raison. Le bouton du geste reste au pied du panneau,
 * qu'une longue sélection fait défiler.
 *
 * Un champ changé renvoie le formulaire à la route du panneau, qui le rouvre vérifié (`ProofBatch.refresh()`) ; le
 * bouton du pied l'envoie à la route qui écrit.
 */
class BatchUi {

	public function writing(array $ids, \Collection $cProof, array $reference, \Collection $cPattern, \journal\Pattern $ePattern, array $payers, ?string $payer, \thirdParty\ThirdParty $eThirdPartyPayer, ?array $checked): \Panel {

		$form = new \util\FormUi(['columns' => 1]);

		$h = $form->openAjax(\structure\StructureUi::urlConnected('/proof/batch:writing'), ['method' => 'get', 'id' => 'proof-batch-writing', 'data-proof-batch' => '']);

			$h .= $this->getIds($form, $ids);

			// Plusieurs tiers : celui qu'on garde, le plus nombreux d'office, et les pièces des autres sont ignorées
			if(count($reference['thirdParties']) > 1) {

				$values = [];

				foreach($reference['thirdParties'] as $thirdPartyId => $thirdParty) {
					$values[$thirdPartyId] = s("{name} ({value})", ['name' => $thirdParty['eThirdParty']['name'], 'value' => p("{value} justificatif", "{value} justificatifs", $thirdParty['count'])]);
				}

				$h .= $form->group(s("Tiers"), $form->select('thirdParty', $values, $reference['eThirdParty'], ['required' => TRUE, 'data-batch-refresh' => '']));

			}

			$h .= $form->group(
				s("Trame"),
				$form->select('pattern', $cPattern->makeArray(fn(\journal\Pattern $e) => ['value' => $e['id'], 'label' => $e['name']]), $ePattern, ['placeholder' => s("Choisir une trame"), 'data-batch-refresh' => '']),
				['data-wrapper' => 'pattern'],
			);

			// Un lot n'écrit que des achats (`WritingBatchLib::NOT_PURCHASE`) : jamais « Remboursé à »
			$h .= $form->group(s("Payé par"), $form->radios('paidBy', ProofUi::getPayerValues($payers['cAccountPayer'], FALSE, $payers['withAssociate'], $payers['hasAssociate']), $payer, ['required' => TRUE, 'data-batch-refresh' => '']), ['data-wrapper' => 'paidBy']);

			if($payer === WritingLib::ASSOCIATE or $payer === WritingLib::EMPLOYEE_CLASS) {
				$h .= $this->getPayerThirdPartyField($form, $payer, $eThirdPartyPayer);
			}

			// Un lot n'écrit que des achats, jamais un avoir remboursé
			if($checked !== NULL and $checked['paidAt'] !== []) {
				$h .= $form->group(content: \util\FormUi::info(ProofUi::getPaidAtInfo(FALSE)));
			}

			// Le salarié ou l'associé encore vide : son champ, juste au-dessus, dit seul ce qui manque
			if($checked !== NULL and $checked['refusal'] !== WritingBatchLib::BATCH_PAYER_THIRD_PARTY) {
				$h .= $form->group(content: $this->getWritingCheck($cProof, $checked));
			}

		$h .= $form->close();

		$count = ($checked === NULL or $checked['refusal'] !== NULL) ? 0 : count($checked['treated']);

		return new \Panel(
			id: 'panel-proof-batch-writing',
			title: s("Créer les écritures"),
			body: $h,
			footer: ($count === 0) ? '' : $this->getSubmit('/proof/batch:doWriting', 'proof-batch-writing', p("Créer les écritures de {value} justificatif", "Créer les écritures de {value} justificatifs", $count), s("Création des écritures en cours...")),
		);

	}

	/** L'associé ou le salarié qui a payé, le même pour toutes les pièces. */
	protected function getPayerThirdPartyField(\util\FormUi $form, string $payer, \thirdParty\ThirdParty $eThirdParty): string {

		return $form->dynamicGroup(new \account\Account(['thirdParty' => $eThirdParty]), 'thirdParty', function(\PropertyDescriber $d) use($payer) {
			$d->name = 'payerThirdParty';
			[$d->label, $d->labelAfter, $d->autocompleteBody] = match($payer) {
				WritingLib::ASSOCIATE => [s("Associé"), \util\FormUi::info(s("Son compte courant est créé avec les écritures s'il n'en a pas encore.")), ['associate' => 1]],
				WritingLib::EMPLOYEE_CLASS => [s("Salarié"), '', []],
			};
			$d->autocompleteDispatch = '#proof-batch-writing';
		});

	}

	protected function getWritingCheck(\Collection $cProof, array $checked): string {

		if($checked['refusal'] !== NULL) {
			return \main\DesignUi::getCallout('danger', $this->getWritingRefusal($checked['refusal']), 'mb-0');
		}

		$treated = count($checked['treated']);
		$ignored = count($checked['ignored']);

		$cProofTreated = $cProof->find(fn(Proof $eProof) => array_key_exists($eProof['id'], $checked['treated']));
		$amount = array_sum($cProofTreated->makeArray(fn(Proof $eProof) => abs((float)$eProof['amount'])));

		$consequences = [];

		if($treated > 0) {
			$consequences[] = ['icon' => 'journal-text', 'text' => p("<b>{value} justificatif</b> recevra ses écritures, pour {amount}.", "<b>{value} justificatifs</b> recevront leurs écritures, pour {amount}.", $treated, ['amount' => \util\TextUi::money($amount)])];
		}

		if($ignored > 0) {
			$consequences[] = ['icon' => 'slash-circle', 'alert' => TRUE, 'text' => p("<b>{value} justificatif</b> sera ignoré et restera dans Nouveaux.", "<b>{value} justificatifs</b> seront ignorés et resteront dans Nouveaux.", $ignored)];
		}

		$title = p("Créer les écritures de {value} justificatif", "Créer les écritures de {value} justificatifs", $treated + $ignored);

		$h = \main\DesignUi::getWeigh('info', 'journal-text', $title, NULL, $consequences, [], NULL);

		$h .= $this->getIgnoredTable($cProof, array_map(fn(array $ignored) => $this->getWritingReason($ignored['reason']), $checked['ignored']));
		$h .= $this->getWritingTreated($cProofTreated, $checked['paidAt']);

		return $h;

	}

	protected function getWritingRefusal(string $refusal): string {

		return match($refusal) {
			WritingBatchLib::BATCH_EMPTY => s("Aucun justificatif n'est sélectionné."),
			WritingBatchLib::BATCH_LIMIT => s("Sélectionnez {value} justificatifs au plus.", WritingBatchLib::LIMIT),
			WritingBatchLib::BATCH_PATTERN => s("Cette trame ne peut pas créer d'écritures. Choisissez-en une autre."),
			WritingBatchLib::BATCH_PAYER => s("Choisissez qui a payé."),
			WritingBatchLib::BATCH_PAYER_THIRD_PARTY => s("Choisissez qui a payé parmi les salariés ou les associés."),
		};

	}

	protected function getWritingReason(string $reason): string {

		return match($reason) {
			WritingBatchLib::WRITTEN => s("Déjà des écritures"),
			WritingBatchLib::ATTACHED => s("Rapproché"),
			WritingBatchLib::THIRD_PARTY_MISSING => s("Tiers non reconnu"),
			WritingBatchLib::THIRD_PARTY => s("Autre tiers"),
			WritingBatchLib::DIRECTION => s("Autre sens"),
			WritingBatchLib::NATURE => s("Autre type"),
			WritingBatchLib::CLOSED => s("Exercice clos"),
			WritingBatchLib::CASH_RECEIPTS => s("Livre des recettes"),
			WritingBatchLib::NOT_PURCHASE => s("Pas un achat"),
			WritingBatchLib::READING => s("Lecture incomplète"),
			WritingBatchLib::VAT_BILLED => s("TVA facturée"),
			WritingBatchLib::PATTERN => s("Trame refusée"),
			WritingBatchLib::VAT_GAP => s("Écart de TVA"),
			WritingBatchLib::PAYER => s("Payeur refusé"),
			WritingBatchLib::REFUSED => s("Saisie refusée"),
		};

	}

	public function correct(array $ids, \Collection $cProof, string $property, ?string $value, \thirdParty\ThirdParty $eThirdParty, ?array $checked): \Panel {

		$form = new \util\FormUi(['columns' => 1]);

		$h = $form->openAjax(\structure\StructureUi::urlConnected('/proof/batch:correct'), ['method' => 'get', 'id' => 'proof-batch-correct', 'data-proof-batch' => '']);

			$h .= $this->getIds($form, $ids);
			$h .= $form->hidden('property', $property);

			if($property === 'thirdParty') {

				$h .= $form->dynamicGroup(new Proof(['thirdParty' => $eThirdParty]), 'thirdParty', function(\PropertyDescriber $d) {
					$d->name = 'value';
					$d->label = s("Tiers");
					// Sans justificatif seul à proposer ni à qui écrire la création : celle-ci revient au champ (origine `panel`)
					$d->autocompleteBody = [];
					$d->autocompleteDispatch = '#proof-batch-correct';
				});

			} else {

				$h .= $form->group(s("Type"), $form->select('value', ProofUi::p('nature')->values, $value, ['placeholder' => s("Choisir un type"), 'data-batch-refresh' => '']));

			}

			if($checked !== NULL) {
				$h .= $form->group(content: $this->getCorrectCheck($cProof, $property, $value, $eThirdParty, $checked));
			}

		$h .= $form->close();

		$count = ($checked === NULL or $checked['refusal'] !== NULL) ? 0 : count($checked['treated']);

		$submit = match($property) {
			'thirdParty' => p("Corriger le tiers de {value} justificatif", "Corriger le tiers de {value} justificatifs", $count),
			'nature' => p("Corriger le type de {value} justificatif", "Corriger le type de {value} justificatifs", $count),
		};

		return new \Panel(
			id: 'panel-proof-batch-correct',
			title: ($property === 'thirdParty') ? s("Corriger le tiers") : s("Corriger le type"),
			body: $h,
			footer: ($count === 0) ? '' : $this->getSubmit('/proof/batch:doCorrect', 'proof-batch-correct', $submit, s("Correction en cours...")),
		);

	}

	protected function getCorrectCheck(\Collection $cProof, string $property, string $value, \thirdParty\ThirdParty $eThirdParty, array $checked): string {

		if($checked['refusal'] !== NULL) {
			return \main\DesignUi::getCallout('danger', match($checked['refusal']) {
				CorrectBatchLib::BATCH_EMPTY => s("Aucun justificatif n'est sélectionné."),
				CorrectBatchLib::BATCH_LIMIT => s("Sélectionnez {value} justificatifs au plus.", CorrectBatchLib::LIMIT),
				CorrectBatchLib::BATCH_VALUE => ($property === 'thirdParty') ? s("Choisissez un tiers.") : s("Choisissez un type."),
			}, 'mb-0');
		}

		$natures = ProofUi::p('nature')->values;

		// La valeur que porte la pièce : un tiers, chargé avec son nom par `Proof::getSelection()`, ou une nature
		$label = fn(mixed $before): string => match($property) {
			'thirdParty' => $before->empty() ? s("Non reconnu") : encode($before['name']),
			'nature' => ($before === NULL) ? s("Non reconnu") : $natures[$before],
		};

		$treated = count($checked['treated']);
		$ignored = count($checked['ignored']);

		$after = '<b>'.(($property === 'thirdParty') ? encode($eThirdParty['name']) : $natures[$value]).'</b>';

		$consequences = [];

		if($treated > 0) {
			$consequences[] = ['icon' => ($property === 'thirdParty') ? 'person-vcard' : 'file-earmark-text', 'text' => ($property === 'thirdParty')
				? p("<b>{value} justificatif</b> prendra le tiers {after}.", "<b>{value} justificatifs</b> prendront le tiers {after}.", $treated, ['after' => $after])
				: p("<b>{value} justificatif</b> prendra le type {after}.", "<b>{value} justificatifs</b> prendront le type {after}.", $treated, ['after' => $after])];
		}

		if($ignored > 0) {
			$consequences[] = ['icon' => 'slash-circle', 'alert' => TRUE, 'text' => p("<b>{value} justificatif</b> gardera le sien.", "<b>{value} justificatifs</b> garderont le leur.", $ignored)];
		}

		$title = ($property === 'thirdParty')
			? p("Corriger le tiers de {value} justificatif", "Corriger le tiers de {value} justificatifs", $treated + $ignored)
			: p("Corriger le type de {value} justificatif", "Corriger le type de {value} justificatifs", $treated + $ignored);

		$h = \main\DesignUi::getWeigh('info', ($property === 'thirdParty') ? 'person-vcard' : 'file-earmark-text', $title, NULL, $consequences, [], TRUE);

		$h .= $this->getIgnoredTable($cProof, array_map(fn(array $ignored) => match($ignored['reason']) {
			CorrectBatchLib::WRITTEN => s("Déjà des écritures"),
			CorrectBatchLib::LOCKED => s("Correction fermée"),
			CorrectBatchLib::UNCHANGED => s("Déjà cette valeur"),
			CorrectBatchLib::DIRECTION => s("Type contraire au sens"),
			CorrectBatchLib::REFUSED => s("Correction refusée"),
		}, $checked['ignored']));

		$cProofTreated = $cProof->find(fn(Proof $eProof) => array_key_exists($eProof['id'], $checked['treated']));

		$h .= $this->getTreatedTable(s("Corrigés"), $cProofTreated, fn(Proof $eProof) => '<s class="color-muted">'.$label($checked['treated'][$eProof['id']]['before']).'</s> '.$after);

		return $h;

	}

	public function trash(array $ids, \Collection $cProof, array $checked): \Panel {

		$form = new \util\FormUi(['columns' => 1]);

		$h = $form->openAjax(\structure\StructureUi::urlConnected('/proof/batch:trash'), ['method' => 'get', 'id' => 'proof-batch-trash']);

			$h .= $this->getIds($form, $ids);

			if($checked['refusal'] !== NULL) {

				$h .= \main\DesignUi::getCallout('danger', match($checked['refusal']) {
					TrashBatchLib::BATCH_EMPTY => s("Aucun justificatif n'est sélectionné."),
					TrashBatchLib::BATCH_LIMIT => s("Sélectionnez {value} justificatifs au plus.", TrashBatchLib::LIMIT),
				}, 'mb-0');

			} else {

				$treated = count($checked['treated']);
				$ignored = count($checked['ignored']);

				$consequences = [];

				if($treated > 0) {
					$consequences[] = ['icon' => 'trash', 'text' => p("<b>{value} justificatif</b> ira à la corbeille.", "<b>{value} justificatifs</b> iront à la corbeille.", $treated)];
				}

				if($ignored > 0) {
					$consequences[] = ['icon' => 'slash-circle', 'alert' => TRUE, 'text' => p("<b>{value} justificatif</b> restera dans Nouveaux.", "<b>{value} justificatifs</b> resteront dans Nouveaux.", $ignored)];
				}

				$h .= \main\DesignUi::getWeigh('warning', 'trash', p("Mettre {value} justificatif à la corbeille", "Mettre {value} justificatifs à la corbeille", $treated + $ignored), NULL, $consequences, [], TRUE);

				$h .= $this->getIgnoredTable($cProof, array_map(fn(string $reason) => match($reason) {
					TrashBatchLib::WRITTEN => s("Une écriture repose sur lui"),
					TrashBatchLib::ATTACHED => s("Rapproché"),
					TrashBatchLib::DECLARED => s("Cité par une demande de remboursement de TVA"),
					TrashBatchLib::LOCKED => s("Corbeille fermée"),
					TrashBatchLib::REFUSED => s("Mise à la corbeille refusée"),
				}, $checked['ignored']));

				$cProofTreated = $cProof->find(fn(Proof $eProof) => in_array($eProof['id'], $checked['treated'], TRUE));

				$h .= $this->getTreatedTable(s("À la corbeille"), $cProofTreated, fn(Proof $eProof) => ($eProof['amount'] === NULL) ? \util\TextUi::none() : \util\TextUi::money(abs((float)$eProof['amount'])));

			}

		$h .= $form->close();

		$count = ($checked['refusal'] !== NULL) ? 0 : count($checked['treated']);

		return new \Panel(
			id: 'panel-proof-batch-trash',
			title: s("Mettre à la corbeille"),
			body: $h,
			footer: ($count === 0) ? '' : $this->getSubmit('/proof/batch:doTrash', 'proof-batch-trash', p("Mettre {value} justificatif à la corbeille", "Mettre {value} justificatifs à la corbeille", $count), s("Mise à la corbeille en cours...")),
		);

	}

	protected function getIds(\util\FormUi $form, array $ids): string {

		$h = '';

		foreach($ids as $id) {
			$h .= $form->hidden('ids[]', $id);
		}

		return $h;

	}

	protected function getSubmit(string $url, string $form, string $label, string $waiter): string {
		return '<a data-ajax-submit="'.\structure\StructureUi::urlConnected($url).'" data-ajax-target="#'.$form.'" data-ajax-method="post" class="btn btn-primary" data-waiter="'.$waiter.'">'.$label.'</a>';
	}

	/**
	 * Les ignorés sous la pesée, la raison de chacun dans sa colonne (décidé le 2026-12-14). Rien quand aucun n'est
	 * ignoré.
	 *
	 * @param array<int, string> $reasons La raison de chaque ignoré, par identifiant
	 */
	protected function getIgnoredTable(\Collection $cProof, array $reasons): string {

		if($reasons === []) {
			return '';
		}

		$rows = '<div class="util-label">'.s("Ignorés").' '.\main\DesignUi::getCounter((string)count($reasons)).'</div>';
		$rows .= \main\DesignUi::getRow('div', '<div class="util-table-header">'.s("Justificatif").'</div><div class="util-table-header">'.s("Raison").'</div>');

		foreach($cProof as $eProof) {

			if(array_key_exists($eProof['id'], $reasons) === FALSE) {
				continue;
			}

			$rows .= $this->getRow($eProof, $reasons[$eProof['id']]);

		}

		return \main\DesignUi::getRows($rows);

	}

	/**
	 * Les pièces qui recevront leurs écritures, avec leur montant et, quand leur paiement s'enregistre à part de la
	 * facture, sa date (`WritingBatchLib::check()`, `paidAt`). Sans aucun paiement à part, la colonne n'a rien à dire.
	 */
	protected function getWritingTreated(\Collection $cProof, array $paidAt): string {

		if($paidAt === []) {
			return $this->getTreatedTable(s("Traités"), $cProof, fn(Proof $eProof) => \util\TextUi::money(abs((float)$eProof['amount'])));
		}

		$rows = '<div class="util-label">'.s("Traités").' '.\main\DesignUi::getCounter((string)$cProof->count()).'</div>';
		$rows .= \main\DesignUi::getRow('div', '<div class="util-table-header">'.s("Justificatif").'</div><div class="util-table-header">'.s("Payé le").'</div><div class="util-table-header">'.s("Montant").'</div>');

		foreach($cProof as $eProof) {

			$date = array_key_exists($eProof['id'], $paidAt) ? \util\DateUi::numeric($paidAt[$eProof['id']], \util\DateUi::DATE) : '';

			$rows .= \main\DesignUi::getRow('div', '<span class="util-text-ellipsis">'.encode(ProofUi::getName($eProof)).'</span><span>'.$date.'</span><span>'.\util\TextUi::money(abs((float)$eProof['amount'])).'</span>');

		}

		return \main\DesignUi::getRows($rows, 'columns');

	}

	/** Ce que le geste traite, et ce qu'il en dit en face de chacun : le montant, ou la valeur avant et après. */
	protected function getTreatedTable(string $title, \Collection $cProof, \Closure $value): string {

		if($cProof->empty()) {
			return '';
		}

		$rows = '<div class="util-label">'.$title.' '.\main\DesignUi::getCounter((string)$cProof->count()).'</div>';

		foreach($cProof as $eProof) {
			$rows .= $this->getRow($eProof, $value($eProof));
		}

		return \main\DesignUi::getRows($rows);

	}

	protected function getRow(Proof $eProof, string $value): string {

		return \main\DesignUi::getRow('div', '<span class="util-text-ellipsis">'.encode(ProofUi::getName($eProof)).'</span><span>'.$value.'</span>');

	}

}
?>
