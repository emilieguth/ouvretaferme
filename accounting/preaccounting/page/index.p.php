<?php
new Page(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE, closed: 'preaccounting');

		\structure\Structure::validateConnected('canManageAccounting');

		if(GET('from', '?string') === NULL and GET('to', '?string') === NULL) {
			[$from, $to] = \preaccounting\PreaccountingLib::determineDefaultMonth($data->eStructure['eFinancialYear']);
		} else {
			[$from, $to] = \preaccounting\PreaccountingLib::determineFromTo($data->eStructure['eFinancialYear'], GET('from', '?string'), GET('to', '?string'));
		}

		$data->search = new Search([
			'from' => $from,
			'to' => $to,
		]);

	})
	->get('index', function($data) {

		$eFinancialYear = $data->eStructure['eFinancialYear'];

		// Au livre des recettes, les ventes s'importent depuis le livre : la précomptabilité et son FEC
		// relèvent de la comptabilité complète.
		if($eFinancialYear->isCashReceipts()) {
			throw new RedirectAction(\structure\StructureUi::urlBase($data->eStructure).'/import/ventes:synthese');
		}

		$data->dates = \preaccounting\PreaccountingLib::extractMonths($data->search->get('from'), $data->search->get('to'));

		if($data->eStructure->conf(\structure\Feature::class)['hasSales']) {
			$data->tip = \structure\TipLib::pickOne($data->eUserOnline, 'accounting-pre-accounting-fec');
		}

		if($data->eStructure->conf(\structure\Feature::class)['hasAccounting']) {
			$data->hasCash = \cash\Cash::model()->whereSource('NOT IN', \cash\CashSetting::SOURCES_OUTSIDE_ACCOUNTING)->count() > 0;
		} else {
			$data->hasCash = FALSE;
		}

		$data->hasPaymentCheck = \preaccounting\PreaccountingLib::hasPaymentCheck($eFinancialYear);

		if($data->hasPaymentCheck) {
			$data->nInvoiceForPaymentToCheck = \preaccounting\InvoiceLib::countForPaymentAccountingCheck($data->eStructure, $data->search);
			$data->nSaleForPaymentToCheck = \preaccounting\SaleLib::countForPaymentAccountingCheck($data->eStructure, $data->search);
		} else {
			$data->nInvoiceForPaymentToCheck = 0;
			$data->nSaleForPaymentToCheck = 0;
		}

		$data->nProductToCheck = \preaccounting\ProductLib::countForAccountingCheck($data->eStructure, $data->search);
		$data->nItemToCheck = \preaccounting\ItemLib::countForAccountingCheck($data->eStructure, $data->search);

		if($data->eStructure->conf(\structure\Feature::class)['hasAccounting']) {
			$data->cRegister = \cash\RegisterLib::getActive();
			$data->cRegisterMissing = $data->cRegister->find(fn($e) => $e['accountNumber'] === NULL);
		} else {
			$data->cRegister = new Collection();
			$data->cRegisterMissing = new Collection();
		}

		if($data->eStructure->conf(\structure\Feature::class)['hasSales'] === FALSE and $data->hasCash === FALSE) {
			throw new ViewAction($data, ':noPreaccounting');
		}

		$data->months = \preaccounting\PreaccountingLib::getMonthSummary($data->eStructure, $eFinancialYear, $data->search, $data->hasCash);

		$data->tab = \preaccounting\PreaccountingLib::determineTab(
			'fec',
			GET('tab', '?string'),
			$data->nProductToCheck + $data->nItemToCheck,
			$data->nInvoiceForPaymentToCheck + $data->nSaleForPaymentToCheck);

		switch($data->tab) {

			case 'product':

				$data->search->set('profile', GET('profile'));
				$data->search->set('name', GET('name'));
				$data->search->set('plant', GET('plant'));
				[$data->cProduct, $data->cCategories, $data->products] = \preaccounting\ProductLib::getForAccountingCheck($data->eStructure, $data->search, $data->nItemToCheck);
				$data->cItem = \preaccounting\ItemLib::getForAccountingCheck($data->eStructure, $data->search, 'invoice');
				break;

			case 'payment':
				$eCustomer = \selling\CustomerLib::getById(GET('customer'));

				// Le nom du client est rendu dans le champ de recherche
				if($eCustomer->notEmpty()) {
					$eCustomer->validateProperty('structure', $data->eStructure);
				}

				$data->search->set('customer', $eCustomer);
				$data->cInvoiceForPayment = \preaccounting\InvoiceLib::getForAccountingCheck($data->eStructure, $data->search);
				$data->cSaleForPayment = \preaccounting\SaleLib::getForAccountingCheck($data->eStructure, $data->search);
				$data->cPaymentMethod = \payment\MethodLib::getByStructure($data->eStructure, NULL);
				break;

			case 'export':

				$data->search->set('counterpart', GET('counterpart'));
				$data->search->set('accountNumber', GET('accountNumber'));
				$eCustomer = \selling\CustomerLib::getById(GET('customer'));

				// Le nom du client est rendu dans le champ de recherche
				if($eCustomer->notEmpty()) {
					$eCustomer->validateProperty('structure', $data->eStructure);
				}

				$data->search->set('customer', $eCustomer);
				$data->search->set('filter', GET('filter', '?string'));

				$fec = \preaccounting\FecLib::getExport($data->eStructure, $data->search, GET('method', '?int'), GET('filter', 'int'));

				$data->operations = $fec['operations'];
				$data->nCash = $fec['counts']['cash'];
				$data->nSale = $fec['counts']['sale'];
				$data->nInvoice = $fec['counts']['invoice'];
				$data->nInvoicing = $fec['counts']['invoicing'];
				$data->nWallet = $fec['counts']['wallet'];
				$data->cWallet = $fec['cWallet'];
				$data->cCashMissingAccount = $fec['cCashMissingAccount'];

				// Pour avoir le lien vers la facture
				$data->cInvoice = $fec['documents'] ?
					\selling\Invoice::model()
						->select(['document', 'number', 'customer' => ['name']])
						->whereStructure($data->eStructure)
						->whereNumber('IN', $fec['documents'])
						->getCollection(NULL, NULL, 'number') :
					new Collection();

				break;

		}

		throw new ViewAction($data);

	})
	->get('fec', function($data) {

		// Ces filtres arrivent de la page d'export, qui les a mis dans l'URL du bouton de
		// téléchargement : ils se lisent donc exactement comme elle les a écrits.
		$data->search->set('counterpart', GET('counterpart'));
		$data->search->set('accountNumber', GET('accountNumber'));
		$eCustomer = \selling\CustomerLib::getById(GET('customer'));

		if($eCustomer->notEmpty()) {
			$eCustomer->validateProperty('structure', $data->eStructure);
		}

		$data->search->set('customer', $eCustomer);
		$data->search->set('filter', GET('filter', '?string'));

		$operations = \preaccounting\FecLib::getExport($data->eStructure, $data->search, GET('method', '?int'), GET('filter', 'int'))['operations'];

		// Traitement commun aux exports CSV et FEC .txt : formatage des montants (virgule décimale),
		// des pièces justificatives, puis retrait des colonnes internes de travail.
		foreach($operations as &$lineFec) {

			// Formattage des nombres
			foreach([\preaccounting\FecLib::FEC_COLUMN_DEBIT, \preaccounting\FecLib::FEC_COLUMN_CREDIT, \preaccounting\FecLib::FEC_COLUMN_DEVISE_AMOUNT] as $column) {
				$lineFec[$column] = \util\TextUi::csvNumber($lineFec[$column]);
			}

			// Formattage des PJ de cagnotte
			if($lineFec[\preaccounting\FecLib::EXTRA_FEC_COLUMN_ORIGIN] === 'wallet') {
				$lineFec[\preaccounting\FecLib::FEC_COLUMN_DOCUMENT] = $lineFec[\preaccounting\FecLib::FEC_COLUMN_DESCRIPTION];
			}

			\preaccounting\FecLib::unsetExtraColumns($lineFec);

		}

		$fecData = array_merge([\financialYear\FecLib::getHeader()], $operations);

		if((GET('format') ?? 'csv') === 'csv') {

			throw new CsvAction($fecData, 'pre-comptabilite-ventes-'.$data->search->get('from').'-'.$data->search->get('to').'.csv');

		}

		$fecDataString = join("\n", array_map(fn($operation) => join('|', $operation), $fecData));

		$filename = \financialYear\FecLib::getFilename($data->eStructure, new \financialYear\FinancialYear());

		throw new DataAction($fecDataString, 'text/plain', $filename.'.txt');

	})
;

?>
