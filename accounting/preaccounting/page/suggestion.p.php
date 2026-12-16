<?php

new \Page(function($data) {
	\structure\StructureLib::load($data, accounting: TRUE);
	$data->eStructure->validate('canManageAccounting');
})
	->get('/@/preaccounting/suggestion:reconciliate', function($data) {

		$data->cSuggestion = \preaccounting\SuggestionLib::getByIds(GET('ids', 'array'));
		$data->cSuggestionProof = \proof\SuggestionLib::getProposedByIds(GET('proofs', 'array'));

		if($data->cSuggestion->empty() and $data->cSuggestionProof->empty()) {
			throw new FailAction('preaccounting\Suggestion::suggestions.check');
		}

		if($data->cSuggestionProof->notEmpty()) {
			$data->eStructure->validate('canProof');
		}

		throw new ViewAction($data);

	})
	/**
	 * La barre de sélection de la page des rapprochements coche des factures (`ids[]`) et des
	 * justificatifs (`proofs[]`) : chaque geste les prend ensemble, la répartition de la page donnant un
	 * seul document par opération et chaque document à une seule opération.
	 */
	->post('doReconciliateCollection', function($data) {

		$cSuggestion = \preaccounting\SuggestionLib::getByIds(POST('ids', 'array'));
		$cSuggestionProof = \proof\SuggestionLib::getProposedByIds(POST('proofs', 'array'));

		if($cSuggestion->empty() and $cSuggestionProof->empty()) {
			throw new FailAction('preaccounting\Suggestion::suggestions.check');
		}

		if($cSuggestion->notEmpty()) {

			\preaccounting\SuggestionLib::preparePaymentRecorded($cSuggestion);

			foreach($cSuggestion as $eSuggestion) {

				if($eSuggestion->acceptPurchaseMethod() === FALSE) {
					throw new FailAction('preaccounting\Suggestion::paymentMethod.purchase');
				}

			}

			$cSuggestion->validate('acceptReconciliate');

		}

		if($cSuggestionProof->notEmpty()) {
			$data->eStructure->validate('canProof');
			$cSuggestionProof->getColumnCollection('proof')->validate('acceptAttach');
		}

		$fw = new FailWatch();

		[$cProofCashflow, $cProofCash, $cProofOperation] = \proof\SuggestionLib::buildLinks($cSuggestionProof);

		$fw->validate();

		// Le rattachement passe d'abord : il peut se refuser, un rapprochement de facture non.
		\proof\ProofLib::attach($cProofCashflow, $cProofCash, $cProofOperation);

		$fw->validate();

		if($cSuggestion->notEmpty()) {
			\preaccounting\SuggestionLib::reconciliateCollection($cSuggestion);
		}

		throw new ReloadAction('preaccounting', 'Reconciliation::reconciliateSeveral');

	})
	->post('doIgnoreCollection', function($data) {

		$cSuggestion = \preaccounting\SuggestionLib::getByIds(POST('ids', 'array'));
		$cSuggestionProof = \proof\SuggestionLib::getProposedByIds(POST('proofs', 'array'));

		if($cSuggestion->empty() and $cSuggestionProof->empty()) {
			throw new FailAction('preaccounting\Suggestion::suggestions.check');
		}

		if($cSuggestion->notEmpty()) {
			$cSuggestion->validate('acceptIgnore');
		}

		if($cSuggestionProof->notEmpty()) {
			$data->eStructure->validate('canProof');
			$cSuggestionProof->getColumnCollection('proof')->validate('acceptAttach');
		}

		if($cSuggestion->notEmpty()) {
			\preaccounting\SuggestionLib::ignoreCollection($cSuggestion);
		}

		\proof\SuggestionLib::rejectCollection($cSuggestionProof);

		throw new ReloadAction('preaccounting', 'Reconciliation::ignoredSeveral');

	})
;

new \preaccounting\SuggestionPage(function($data) {
	\structure\StructureLib::load($data, accounting: TRUE);
	$data->eStructure->validate('canManageAccounting');
})
	->doUpdateProperties('doUpdatePaymentMethod', ['paymentMethod'], function($data) {

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_PREACCOUNTING_SUGGESTION_METHOD, [
			'cashflow' => $data->e['cashflow'],
			'method' => $data->e['paymentMethod'],
		]);

		throw new ReloadAction('preaccounting', 'Suggestion::paymentMethod.updated');

	})
	->write('doIgnore', function($data) {

		$data->e->validate('acceptIgnore');

		preaccounting\SuggestionLib::ignore($data->e);

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_PREACCOUNTING_SUGGESTION_IGNORE, [
			'cashflow' => $data->e['cashflow'],
		]);

		throw new ReloadAction('preaccounting', 'Reconciliation::ignored');

	})
	->write('doReconciliate', function($data) {

		\preaccounting\SuggestionLib::preparePaymentRecorded(new \Collection([$data->e]));

		if($data->e->acceptPurchaseMethod() === FALSE) {
			throw new FailAction('preaccounting\Suggestion::paymentMethod.purchase');
		}

		$data->e->validate('acceptReconciliate');

		// Relue sous verrou, la proposition a pu être rapprochée ou changer de mode depuis la lecture de la page
		if(\preaccounting\SuggestionLib::reconciliate($data->e) === FALSE) {
			throw new ReloadAction();
		}

		throw new ReloadAction('preaccounting', 'Reconciliation::reconciliate');

	});
