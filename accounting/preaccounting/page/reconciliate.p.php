<?php

new Page(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canManageAccounting');

	if(
		get_exists('from') === FALSE and
		get_exists('to') === FALSE and
		$data->eStructure->usesAccounting()
	) {

		$from = $data->eStructure['eFinancialYear']['startDate'];
		$to = $data->eStructure['eFinancialYear']['endDate'];

	} else if($data->eStructure->usesAccounting()) {

		$from = GET('from', default: $data->eStructure['eFinancialYear']['startDate']);
		$to = GET('to', default: $data->eStructure['eFinancialYear']['endDate']);

	} else {

		$from = \Clock::format('Y-01-01');
		$to = \Clock::format('Y-12-31');

	}

	if(mb_strlen($from) !== 10 or \util\DateLib::isValid($from) === FALSE) {
		$from = $data->eStructure['eFinancialYear']['startDate'];
	}

	if(mb_strlen($to) !== 10 or \util\DateLib::isValid($to) === FALSE) {
		$to = $data->eStructure['eFinancialYear']['endDate'];
	}

	if($from > $to) {
		$fromOld = $from;
		$from = $to;
		$to = $fromOld;
	}

	$data->search = new Search([
		'from' => $from,
		'to' => $to,
	]);

})
	->get('index', function($data) {

		$data->origin = GET('origin', \preaccounting\ReconciliateLib::ORIGINS, '');
		$data->eRegister = ($data->origin === 'cash') ? \cash\RegisterLib::getById(GET('register', '?int'), ['id']) : new \cash\Register();

		$data->tip = \structure\TipLib::pickOne($data->eUserOnline, 'accounting-invoice-cashflow');

		// Les justificatifs n'ont pas d'onglet sans eux : la page reste alors celle des seules ventes (PU-7).
		// Elle s'ouvre sur les justificatifs, sauf depuis les ventes (arbitrage du 2026-11-08).
		if($data->eStructure->canProof()) {
			$data->source = GET('source', \preaccounting\ReconciliateLib::SOURCES, ($data->origin === 'invoice') ? 'sale' : 'proof');
		} else {
			$data->source = 'all';
		}

		// Les comptes que liste la trésorerie, qui retient le même compte que cette page : un compte
		// inactif reste retenu s'il a été choisi, mais n'est jamais proposé d'office
		$cBankAccount = \bank\BankAccountLib::getList();

		// La tuile d'un onglet de la banque borne la page à son compte (`CashflowUi::getReconciliateTile()`)
		$bankAccountFiltered = GET('bankAccount', '?int');
		$data->eBankAccountFiltered = ($bankAccountFiltered !== NULL and $cBankAccount->offsetExists($bankAccountFiltered)) ? $cBankAccount[$bankAccountFiltered] : new \bank\BankAccount();

		$waiting = \preaccounting\ReconciliateLib::getWaiting($data->eStructure, $data->source, $data->eBankAccountFiltered);

		$data->counts = $waiting['counts'];
		$data->cCashflow = $waiting['cCashflow'];
		$data->cCash = $waiting['cCash'];

		\preaccounting\ReconciliateLib::prepare($data->eStructure, $data->cCashflow, $data->cCash);

		// Les factures dont le rapprochement prévient la plateforme agréée
		$data->nInvoicing = 0;

		if($data->eStructure->conf(\structure\Feature::class)['hasPdp']) {

			foreach($data->cCashflow as $eCashflow) {

				$data->nInvoicing += $eCashflow['cSuggestionPreaccounting']->find(fn($eSuggestion) => (
					$eSuggestion['source'] === \preaccounting\Suggestion::INVOICING and
					$eSuggestion['invoicing']->acceptCashed()
				))->count();

			}

		}

		$data->eImportLast = \bank\ImportLib::getLastImport();

		$bankAccountViewed = \structure\MemberLib::getViewCached($data->eStructure, 'viewAccountingBankAccount');

		if($data->eBankAccountFiltered->notEmpty()) {
			$data->eBankAccount = $data->eBankAccountFiltered;
		} else if(
			$bankAccountViewed !== NULL and
			$cBankAccount->offsetExists($bankAccountViewed)
		) {
			$data->eBankAccount = $cBankAccount[$bankAccountViewed];
		} else if(
			$cBankAccount->notEmpty() and
			$cBankAccount->first()['status'] === \bank\BankAccount::ACTIVE
		) {
			$data->eBankAccount = $cBankAccount->first();
			\structure\MemberLib::setViewCached('viewAccountingBankAccount', $data->eStructure, $data->eBankAccount);
		} else {
			$data->eBankAccount = new \bank\BankAccount();
		}

		throw new ViewAction($data);

	})
;
