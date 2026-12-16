<?php
new Page(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canObserveAccounting');

	if($data->eStructure->usesAccounting() === FALSE) {
		throw new RedirectAction('/comptabilite/parametrer?structure='.$data->eStructure['id']);
	}

})
	// Les opérations bancaires d'un mois, second niveau de la synthèse comme l'écran d'une source de vente
	->get('/@/import/banque', function($data) {

		$month = \preaccounting\PurchaseLib::getMonthInFinancialYear($data->eStructure['eFinancialYear'], GET('from', '?string'));

		if($month === NULL) {
			throw new NotExistsAction();
		}

		[$data->from, $to] = $month;

		$data->hasVatGate = \financialYear\HasVatLib::prepare($data, $data->eStructure['eFinancialYear'], 'bankImport');

		$cCashflowCandidate = \preaccounting\BankLib::getCandidates($data->eStructure, $data->from, $to, \preaccounting\BankLib::getHistory());

		$data->cCashflow = \preaccounting\BankLib::getListed($cCashflowCandidate);
		$data->unproposedIds = \preaccounting\BankLib::getUnproposedIds($cCashflowCandidate);
		$data->nReady = $data->cCashflow->find(fn($eCashflow) => $eCashflow['reason'] === NULL)->count();

		\preaccounting\BankLib::prepareList($data->eStructure, $data->cCashflow, TRUE);

		throw new ViewAction($data);

	})
	->post('doImport', function($data) {

		$data->eStructure->validate('canManageAccounting');

		if($data->eStructure['eFinancialYear']->acceptAccountingWrite() === FALSE) {
			throw new NotExpectedAction('Financial year is closed');
		}

		$month = \preaccounting\PurchaseLib::getMonthInFinancialYear($data->eStructure['eFinancialYear'], POST('from', '?string'));

		if($month === NULL) {
			throw new NotExistsAction();
		}

		[$from, $to] = $month;

		$fw = new FailWatch();

		\financialYear\HasVatLib::check($data->eStructure, $data->eStructure['eFinancialYear']);

		$fw->validate();

		\preaccounting\BankLib::import($data->eStructure, $from, $to);

		$fw->validate();

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_PREACCOUNTING_IMPORT, $from);

		throw new RedirectAction(\preaccounting\BankUi::url($data->eStructure, mb_substr($from, 0, 7)).'&success=preaccounting\\Preaccounting::imported');

	})
	// Décochée, l'opération reste dans son mois et compte à attribuer ; recochée, l'import la reprend
	->post('doDecline', function($data) {

		$data->eStructure->validate('canManageAccounting');

		if($data->eStructure['eFinancialYear']->acceptAccountingWrite() === FALSE) {
			throw new NotExpectedAction('Financial year is closed');
		}

		$month = \preaccounting\PurchaseLib::getMonthInFinancialYear($data->eStructure['eFinancialYear'], POST('from', '?string'));

		if($month === NULL) {
			throw new NotExistsAction();
		}

		[$data->from, $to] = $month;

		// Seule une opération que la liste montre se décoche : une opération attribuée, rapprochée ou suggérée n'a rien
		// à importer, et une opération que l'import ne propose pas n'a pas d'écriture à retenir
		$cCashflow = \preaccounting\BankLib::getListed(\preaccounting\BankLib::getCandidates($data->eStructure, $data->from, $to, \preaccounting\BankLib::getHistory()));

		if($cCashflow->offsetExists(POST('id', 'int')) === FALSE) {
			throw new NotExpectedAction('Unknown cashflow');
		}

		$data->eCashflow = $cCashflow[POST('id', 'int')];

		$data->eCashflow->validate('canWrite');

		$fw = new FailWatch();

		$data->eCashflow->build(['declined'], $_POST);

		$fw->validate();

		\bank\CashflowLib::update($data->eCashflow, ['declined']);

		// La ligne se repeint avec sa proposition, que la liste relit comme au chargement
		$data->cCashflow = \preaccounting\BankLib::getListed(\preaccounting\BankLib::getCandidates($data->eStructure, $data->from, $to, \preaccounting\BankLib::getHistory()));
		$data->nReady = $data->cCashflow->find(fn($eCashflow) => $eCashflow['reason'] === NULL)->count();

		if($data->cCashflow->offsetExists($data->eCashflow['id']) === FALSE) {
			throw new ReloadAction();
		}

		$data->eCashflow = $data->cCashflow[$data->eCashflow['id']];

		// La ligne repeinte se prépare comme celle de la liste, dont elle prend la place
		\preaccounting\BankLib::prepareList($data->eStructure, new Collection([$data->eCashflow['id'] => $data->eCashflow]), TRUE);

		throw new ViewAction($data);

	});
?>
