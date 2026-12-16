<?php
/**
 * Les téléchargements du livre des recettes, ouverts par le menu « Télécharger » de ses onglets au livre
 * journal et sous le même droit que l'écran : le livre depuis les onglets du livre, les écritures avec leurs
 * comptes depuis l'onglet Général.
 *
 * Tout ce qui dépend de la session se résout ici : node appelle la page du PDF sans elle
 * (`page/pdf/cashReceiptsBook.p.php`), qui ne lit donc que l'adresse signée. L'exercice et les critères de
 * la recherche y sont écrits en clair, clé par clé, et rien ne s'y ajoute après la signature.
 */
new Page(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canAccounting');

	if($data->eStructure['eFinancialYear']->isCashReceipts() === FALSE) {
		throw new NotExistsAction();
	}

})
	->get('downloadPdf', function($data) {

		if(GET('general', 'bool')) {
			cashReceiptsBookDownloadGeneralPdf($data);
		}

		$eFinancialYear = $data->eStructure['eFinancialYear'];

		[, $filters] = \journal\JournalUi::readOmniboxQuery($_GET);

		// Les seuls critères que le livre applique (`CashReceiptsBookLib::buildSearch()`) : une clé de plus
		// serait signée avec les autres, et la page du PDF la lirait.
		$arguments = [
			'financialYear' => $eFinancialYear['id'],
			'description' => $filters['description'] ?? NULL,
			'thirdParty' => $filters['thirdParty'] ?? NULL,
			'periodStart' => $filters['periodStart'] ?? NULL,
			'periodEnd' => $filters['periodEnd'] ?? NULL,
			'amount' => $filters['amount'] ?? NULL,
			'margin' => GET('margin', 'float', 1),
			'rate' => $filters['rate'] ?? NULL,
		];

		$ui = new \journal\CashReceiptsBookUi();

		$content = \journal\CashReceiptsBookLib::generatePdf(
			$data->eStructure,
			$arguments,
			$ui->getPdfTitle()
		);

		$filename = $ui->getFilename(
			$filters['periodStart'] ?? $eFinancialYear['startDate'],
			$filters['periodEnd'] ?? $eFinancialYear['endDate'],
			'pdf'
		);

		throw new PdfAction($content, $filename);

	})
	->get('downloadXlsx', function($data) {

		$eFinancialYear = $data->eStructure['eFinancialYear'];

		[, $filters] = \journal\JournalUi::readOmniboxQuery($_GET);

		$search = \journal\CashReceiptsBookLib::buildSearch($eFinancialYear, $filters, GET('margin', 'float', 1));

		$book = \journal\CashReceiptsBookLib::getBookByFinancialYear($eFinancialYear, $search);
		$hasVat = \financialYear\FinancialYearLib::getHasVatByFinancialYear($data->eStructure, $eFinancialYear);

		$ui = new \journal\CashReceiptsBookUi();

		$filename = $ui->getFilename(
			$filters['periodStart'] ?? $eFinancialYear['startDate'],
			$filters['periodEnd'] ?? $eFinancialYear['endDate'],
			'xlsx'
		);

		throw new XlsxAction($ui->getXlsx($book, $hasVat, $filters !== []), $filename);

	})
	->get('downloadGeneralXlsx', function($data) {

		$eFinancialYear = $data->eStructure['eFinancialYear'];

		$filters = cashReceiptsBookReadGeneralFilters($data->eStructure);

		$search = \journal\CashReceiptsBookLib::buildGeneralSearch($eFinancialYear, $filters, GET('margin', 'float', 1));

		$cOperation = \journal\CashReceiptsBookLib::getGeneral($eFinancialYear, $search);
		$accounts = \journal\CashReceiptsBookLib::getGeneralAccounts($data->eStructure, $eFinancialYear, $cOperation);

		$ui = new \journal\CashReceiptsBookUi();

		$filename = $ui->getGeneralFilename(
			$filters['periodStart'] ?? $eFinancialYear['startDate'],
			$filters['periodEnd'] ?? $eFinancialYear['endDate'],
			'xlsx'
		);

		// La feuille dit la recherche comme le PDF : les bornes du montant, marge comprise, et non le montant tapé
		$amountRange = $search->has('amountMin') ? [$search->get('amountMin'), $search->get('amountMax')] : [];
		$cPaymentMethod = \payment\MethodLib::getByStructure($data->eStructure, NULL, FALSE);

		throw new XlsxAction($ui->getGeneralXlsx($cOperation, $accounts, $filters, $search->get('thirdParty'), $search->get('cashflow'), $cPaymentMethod, $amountRange), $filename);

	});

/**
 * Le PDF des écritures de l'onglet Général, servi par `downloadPdf` sous `general=1` : une route de plus se jugerait
 * comme `downloadPdf`, que le banc d'attaque ne mène pas jusqu'au navigateur sans tête, et sous la même garde.
 */
function cashReceiptsBookDownloadGeneralPdf(\stdClass $data): never {

	$eFinancialYear = $data->eStructure['eFinancialYear'];

	$filters = cashReceiptsBookReadGeneralFilters($data->eStructure);

	// Les critères de l'onglet Général, normalisés par l'omnibox (`buildGeneralSearch()`) : la page du PDF les lit
	// tels quels, et rien ne s'ajoute après la signature
	$arguments = ['financialYear' => $eFinancialYear['id']] + $filters + ['margin' => GET('margin', 'float', 1)];

	$ui = new \journal\CashReceiptsBookUi();

	$content = \journal\CashReceiptsBookLib::generatePdf(
		$data->eStructure,
		$arguments,
		$ui->getGeneralTitle(),
		'/journal/pdf/cashReceiptsBook:general'
	);

	$filename = $ui->getGeneralFilename(
		$filters['periodStart'] ?? $eFinancialYear['startDate'],
		$filters['periodEnd'] ?? $eFinancialYear['endDate'],
		'pdf'
	);

	throw new PdfAction($content, $filename);

}

/**
 * Les critères de l'onglet Général tels que l'écran les applique : ceux que l'omnibox lit, moins ce que l'onglet
 * n'applique pas, et moins le justificatif pour qui ne voit pas les justificatifs (`page/operations.p.php`). Le
 * filtre des écritures déséquilibrées n'ouvre pas le menu (`CashReceiptsBookLib::acceptGeneral()`).
 */
function cashReceiptsBookReadGeneralFilters(\structure\Structure $eStructure): array {

	[, $filters] = \journal\JournalUi::readOmniboxQuery($_GET);

	if(\journal\CashReceiptsBookLib::acceptGeneral($eStructure['eFinancialYear'], isset($filters['unbalanced']))) {

		if($eStructure->canProof() === FALSE) {
			unset($filters['withoutProof']);
		}

		return array_diff_key($filters, array_flip(\journal\CashReceiptsBookLib::SEARCH_ONLY));

	}

	throw new NotExistsAction();

}
?>
