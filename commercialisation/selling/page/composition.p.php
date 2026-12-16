<?php
/**
 * L'ardoise du jour (chantier paniers, lot L1, P-47) : les paniers composés en cours le jour d'une
 * composition, en une page A4 à l'italienne.
 *
 * La roue ouvre un panneau où l'on choisit les paniers (planche validée), puis le PDF se fabrique
 * comme le justificatif (`pdf.p.php`) : la route publique fait lire à Puppeteer la route distante,
 * qui rend le HTML.
 */
new \selling\SalePage(fn($data) => \structure\StructureLib::connectByIds(\selling\Sale::model(), [INPUT('id')]))
	// Une composition sans article n'a pas d'ardoise : elle est refusée comme une vente qui n'est pas
	// une composition, plutôt que d'ouvrir un panneau où rien ne se coche
	->applyElement(fn($data, \selling\Sale $e) => \selling\CompositionLib::fillSlate(new Collection([$e])))
	->read('/vente/{id}/ardoise', function($data) {

		$data->cSale = \selling\CompositionLib::getSlateSales($data->e);

		throw new ViewAction($data);

	}, addValidate: ['acceptSlate'])
	->read('/vente/{id}/ardoise:pdf', function($data) {

		$cSale = \selling\CompositionLib::getSlateSales($data->e, GET('sales', 'array'));

		// Refusé avant Puppeteer : une sélection vide ou étrangère ne fabrique rien
		if($cSale->empty()) {
			throw new NotExistsAction();
		}

		$filename = new \selling\CompositionUi()->getSlateFilename($data->e);
		$content = \selling\PdfLib::build(\selling\CompositionLib::getSlateUrl($data->e, $cSale), $filename, footer: \main\PdfUi::getPagingFooter());

		if($content === NULL) {
			throw new NotExistsAction();
		}

		throw new PdfAction($content, $filename);

	}, addValidate: ['acceptSlate'])
	->remote('getSlate', 'selling', function($data) {

		$data->eStructure = \structure\StructureLib::getById($data->e['structure']);
		$data->slate = \selling\CompositionLib::getSlate($data->e, GET('sales', 'array'));

		if($data->slate['cSale']->empty()) {
			throw new NotExistsAction();
		}

		throw new ViewAction($data);

	});
?>
