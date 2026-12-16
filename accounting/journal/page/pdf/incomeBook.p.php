<?php
/**
 * Le PDF du livre-journal des recettes, rendu par Puppeteer depuis `overview\PdfLib::generateDocument()`.
 * L'année voyage dans le type du document (`income-book-2025`), qui est la clé du document de
 * l'exercice. La route connecte la structure avant sa closure (`StructureLib::load()`), et la porte
 * de l'édition la lit donc comme à l'écran.
 */
new Page(function($data) {
	\structure\StructureLib::load($data);
})
	->remote('index', 'accounting', function($data) {

		$data->eStructure = \structure\StructureLib::getById(GET('structure'));

		$year = \financialYear\Document::getYear(GET('type'));

		if(
			$year === NULL or
			in_array($year, \journal\IncomeBookLib::getYears(), TRUE) === FALSE
		) {
			throw new NotExistsAction();
		}

		$data->year = $year;
		$data->book = \journal\IncomeBookLib::getBook($year);

		// L'en-tête nomme la personne de l'exercice qui contient le 31 décembre de l'année
		$data->eStructureDeclarant = \financialYear\FinancialYearLib::getDeclarantForDate($data->eStructure, \financialYear\FinancialYearLib::getAll(), $year.'-12-31');

		throw new ViewAction($data);

	});
?>
