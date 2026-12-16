<?php
/**
 * Le relevé bancaire rendu pour Puppeteer (`StatementLib::generatePdf()`).
 *
 * node l'appelle sans la session du membre : tout ce que la page de téléchargement a résolu, compte,
 * période, annotations et comptabilité, se lit dans l'adresse signée, et rien ne se décide ici.
 */
new Page()
	->remote('index', 'accounting', function($data) {

		$data->eStructure = \structure\StructureLib::getById(GET('structure'));
		\structure\StructureLib::connectDatabase($data->eStructure);

		$data->eBankAccount = \bank\BankAccountLib::getById(GET('bankAccount'))->validate();

		$data->from = GET('periodStart');
		$data->to = GET('periodEnd');

		$data->hasAnnotations = GET('annotations', 'bool');
		$data->hasAccounting = GET('accounting', 'bool');
		$data->isCashReceipts = GET('cashReceipts', 'bool');

		$search = \bank\StatementLib::getSearch($data->eBankAccount, $data->from, $data->to);

		$data->cCashflow = \bank\StatementLib::getCashflows($search, $data->hasAnnotations, $data->hasAccounting);
		$data->totals = \bank\StatementLib::getTotals($data->cCashflow, $data->hasAnnotations);

		$data->date = \Clock::date();

		// L'en-tête nomme la personne de l'exercice qui contient la fin du relevé
		$data->eStructureDeclarant = \financialYear\FinancialYearLib::getDeclarantForDate($data->eStructure, \financialYear\FinancialYearLib::getAll(), $data->to);

		throw new ViewAction($data);

	});
?>
