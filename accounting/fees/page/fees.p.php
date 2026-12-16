<?php
/**
 * Le relevé des honoraires d'une année civile, lu par qui observe la comptabilité, et ses gestes, réservés à qui la
 * tient : les choix de la structure, la déclaration et le rattrapage par l'annuaire. La règle d'état (une déclaration
 * déposée ne change plus avant d'être rouverte) est relue sous verrou par `\fees\DeclarationLib`.
 */
new Page(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canObserveAccounting');

})
	->get('/declaration-des-honoraires', function($data) {

		if($data->eStructure->usesAccounting() === FALSE) {
			throw new RedirectAction('/comptabilite/parametrer?structure='.$data->eStructure['id']);
		}

		// Une année que le relevé ne couvre pas, venue d'un favori ou d'une adresse tapée, retombe sur l'année à déclarer
		$data->years = \fees\DeclarationLib::getYears();
		$data->year = GET('year', 'int');

		if(in_array($data->year, $data->years, TRUE) === FALSE) {
			$data->year = \fees\DeclarationLib::getDefaultYear();
		}

		$data->tab = GET('tab');
		if(in_array($data->tab, ['check', 'history'], TRUE) === FALSE) {
			$data->tab = NULL;
		}

		$data->eDeclaration = \fees\DeclarationLib::getByYear($data->year);
		$data->report = \fees\BeneficiaryLib::getByYear($data->year);

		switch($data->tab) {

			case NULL:
				$data->isDeclared = ($data->eDeclaration->notEmpty() and $data->eDeclaration->isDeclared());
				if($data->isDeclared) {
					$data->snapshot = \fees\DeclarationLib::getSnapshot($data->eDeclaration);
					$data->eHistory = \fees\HistoryLib::getByDeclaration($data->eDeclaration)->find(fn(\fees\History $eHistory) => $eHistory['action'] === \fees\History::DECLARE)->first() ?? new \fees\History();
				}
				break;

			case 'check':
				$data->updatable = \fees\BeneficiaryLib::getUpdatable(array_map(fn(array $operation) => $operation['eOperation']['id'], $data->report['withoutThirdParty']['operations']));
				$data->balanceLinks = array_map(
					fn(array $balance) => \journal\ThirdPartyBalanceUi::urlFiltered($data->eStructure, \journal\ThirdPartyBalanceLib::SUPPLIER, \journal\ThirdPartyBalanceLib::VIEW_BALANCE, ['thirdParty' => $balance['key']], $balance['eFinancialYear']),
					\fees\BeneficiaryLib::getUnpaidBalances($data->report['unpaid'])
				);
				$data->cThirdParty = \fees\BeneficiaryLib::getOtherThirdParties($data->report);
				break;

			case 'history':
				$data->cHistory = \fees\HistoryLib::getByDeclaration($data->eDeclaration);
				$data->historyTotals = \fees\HistoryLib::getTotals($data->cHistory);
				break;

		}

		throw new ViewAction($data);

	})
	->get('/fees/assign', function($data) {

		\structure\Structure::validateConnected('canManageAccounting');

		$data->year = GET('year', 'int');

		if(in_array($data->year, \fees\DeclarationLib::getYears(), TRUE) === FALSE) {
			throw new NotExpectedAction('Unknown fees declaration year');
		}

		$data->eOperation = \journal\OperationLib::getById(GET('operation', '?int'))->validate('canRead');

		$fw = new FailWatch();

		$data->assignable = \fees\DeclarationLib::getAssignable($data->year, $data->eOperation);

		$fw->validate();

		throw new ViewAction($data);

	});

/**
 * Un geste fait dans la ligne d'un bénéficiaire ne renvoie que ce qu'il change : la ligne, gardée ouverte, l'état de la
 * tête, le compteur du Contrôle et le geste du dépôt.
 */
function feesUpdateBeneficiary(\stdClass $data, \thirdParty\ThirdParty $eThirdParty): void {

	$data->eDeclaration = \fees\DeclarationLib::getByYear($data->year);
	$data->report = \fees\BeneficiaryLib::getByYear($data->year);
	$data->retained = array_filter($data->report['beneficiaries'], fn(array $beneficiary) => $beneficiary['isRetained']);

	// Seul un bénéficiaire retenu a une ligne qui porte ces gestes
	if(array_key_exists($eThirdParty['id'], $data->retained) === FALSE) {
		throw new ReloadAction();
	}

	$data->beneficiary = $data->retained[$eThirdParty['id']];

	throw new ViewAction($data, ':updateBeneficiary');

}

new Page(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canObserveAccounting');

	\structure\Structure::validateConnected('canManageAccounting');

	$data->year = POST('year', 'int');

	if(in_array($data->year, \fees\DeclarationLib::getYears(), TRUE) === FALSE) {
		throw new NotExpectedAction('Unknown fees declaration year');
	}

})
	->post('/fees/doUpdateDsn', function($data) {

		$eThirdParty = \thirdParty\ThirdPartyLib::getById(POST('thirdParty', '?int'))->validate('canWrite');

		$fw = new FailWatch();

		\fees\DeclarationLib::updateDsn($data->year, $eThirdParty, POST('dsn', 'bool'));

		$fw->validate();

		feesUpdateBeneficiary($data, $eThirdParty);

	})
	->post('/fees/doUpdateAmount', function($data) {

		$eThirdParty = \thirdParty\ThirdPartyLib::getById(POST('thirdParty', '?int'))->validate('canWrite');

		$fw = new FailWatch();

		// Chaque bulle de la ligne n'écrit que sa propriété : la nature ou le montant déclaré
		$property = POST('property');
		if(in_array($property, ['nature', 'amountDeclared'], TRUE) === FALSE) {
			throw new NotExpectedAction('Unknown fees amount property');
		}

		$eAmount = new \fees\Amount();
		$eAmount->build(['computedGroup', $property], $_POST);

		$fw->validate();

		\fees\DeclarationLib::updateAmount($data->year, $eThirdParty, $eAmount, $property);

		$fw->validate();

		// Au Contrôle, la nature choisie retire sa ligne d'un groupe : la page se recharge
		if(POST('origin') === 'check') {
			throw new ReloadAction();
		}

		feesUpdateBeneficiary($data, $eThirdParty);

	})
	->post('/fees/doAssign', function($data) {

		$fw = new FailWatch();

		$eAssignment = new \fees\Assignment();
		$eAssignment->build(['operation', 'thirdParty'], $_POST);

		$fw->validate();

		\fees\DeclarationLib::assign($data->year, $eAssignment);

		$fw->validate();

		// L'écriture quitte un groupe du Contrôle et rejoint son bénéficiaire : la page se recharge
		throw new ReloadAction('fees', 'Assignment::created');

	})
	->post('/fees/doUnassign', function($data) {

		$eOperation = \journal\OperationLib::getById(POST('operation', '?int'))->validate('canRead');

		$fw = new FailWatch();

		\fees\DeclarationLib::unassign($data->year, $eOperation);

		$fw->validate();

		throw new ReloadAction('fees', 'Assignment::deleted');

	})
	->post('/fees/doDeclare', function($data) {

		$fw = new FailWatch();

		\fees\DeclarationLib::declare($data->year);

		$fw->validate();

		throw new ReloadAction('fees', 'Declaration::declared');

	})
	->post('/fees/doReopen', function($data) {

		$fw = new FailWatch();

		\fees\DeclarationLib::reopen($data->year);

		$fw->validate();

		throw new ReloadAction('fees', 'Declaration::reopened');

	})
	->post('/fees/doCompleteFromDirectory', function($data) {

		$fw = new FailWatch();

		$completed = \fees\DeclarationLib::completeFromDirectory($data->year);

		$fw->validate();

		throw new ReloadAction('fees', 'Declaration::directoryCompleted', ['count' => $completed]);

	});
?>
