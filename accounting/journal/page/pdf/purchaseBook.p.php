<?php
/**
 * Le PDF du registre des achats, rendu par Puppeteer depuis `overview\PdfLib::generateDocument()`.
 * L'année voyage dans le type du document (`purchase-book-2025`), et la porte de l'édition se lit sur
 * la structure que la route connecte, comme au livre-journal des recettes.
 */
new Page(function($data) {
	\structure\StructureLib::load($data);
})
	->remote('index', 'accounting', function($data) {

		$data->eStructure = \structure\StructureLib::getById(GET('structure'));

		$year = \financialYear\Document::getYear(GET('type'));

		if(
			$year === NULL or
			in_array($year, \journal\PurchaseBookLib::getYears(), TRUE) === FALSE
		) {
			throw new NotExistsAction();
		}

		$data->year = $year;
		$data->book = \journal\PurchaseBookLib::getBook($year);

		// L'en-tête nomme la personne de l'exercice qui contient le 31 décembre de l'année
		$data->eStructureDeclarant = \financialYear\FinancialYearLib::getDeclarantForDate($data->eStructure, \financialYear\FinancialYearLib::getAll(), $year.'-12-31');

		throw new ViewAction($data);

	});
?>
