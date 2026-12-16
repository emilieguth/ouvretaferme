<?php
new Page()
	->remote('getLabels', 'selling', function($data) {

		// La structure doit exister avant d'ouvrir sa base. Personne n'est en ligne sous la clé remote, et la base s'ouvre sans migrer,
		// comme connectByIds() l'ouvre pour les autres routes de ce fichier
		$data->eStructure = \structure\StructureLib::getById(GET('id'))->validate();
		\structure\StructureLib::connectDatabase($data->eStructure, migrate: FALSE);

		$sales = GET('sales', 'array');

		if($sales) {
			$data->cSale = \selling\SaleLib::getForLabelsByIds($data->eStructure, $sales, selectItems: TRUE);
		} else {
			$data->cSale = new Collection();
		}

		throw new ViewAction($data);

	})
	->remote('getDocument', 'selling',  function($data) {

		$data->type = GET('type', [\selling\Pdf::DELIVERY_NOTE, \selling\Pdf::ORDER_FORM], fn() => throw new NotExpectedAction());

		\structure\StructureLib::connectByIds(\selling\Pdf::model(), [GET('id')]);

		$data->ePdf = \selling\PdfLib::getById(GET('id'))->validate();

		$data->e = \selling\SaleLib::getById($data->ePdf['sale']);
		$data->e['customer']['user'] = \user\UserLib::getById($data->e['customer']['user']); // Récupération de l'e-mail

		$data->eStructure = \structure\StructureLib::getById($data->e['structure']);
		$data->eStructure->validateLegalInfo();

		$data->cItem = \selling\ItemLib::getBySaleForDocument($data->e, $data->type);

		throw new ViewAction($data);

	});

new \selling\InvoicePage(fn($data) => \structure\StructureLib::connectByIds(\selling\Invoice::model(), [INPUT('id')]))
	->remote('getInvoice', 'selling', function($data) {

		$data->eStructure = \structure\StructureLib::getById($data->e['structure']);

		$data->e['customer']['user'] = \user\UserLib::getById($data->e['customer']['user']); // Récupération de l'e-mail

		\selling\SaleLib::fillForInvoice($data->e);

		throw new ViewAction($data);

	});

new \selling\SalePage(fn($data) => \structure\StructureLib::connectByIds(\selling\Sale::model(), [INPUT('id')]))
	->read('/vente/{id}/justificatif', function($data) {

		$filename = new \selling\PdfUi()->getProofFilename($data->e);
		$content = \selling\PdfLib::build('/selling/pdf:getProof?id='.$data->e['id'], $filename);

		if($content === NULL) {
			throw new NotExistsAction();
		}


		throw new PdfAction($content, $filename);


	}, addValidate: ['acceptProof'])
	->read('/vente/{id}/facture-origine', function($data) {

		if($data->e->isImported() === FALSE) {
			throw new NotExistsAction('Sale not imported');
		}

		$eDocument = \external\DocumentLib::getBySale($data->e);

		if($eDocument->empty() or $eDocument['eFileOriginal']->empty()) {
			throw new NotExistsAction('Original invoice');
		}

		$content = \external\FileLib::getContent($eDocument['eFileOriginal']) ?? throw new NotExistsAction('Original invoice content');

		$filename = ($eDocument['number'] === NULL) ? 'facture.pdf' : 'facture-'.$eDocument['number'].'.pdf';

		throw new PdfAction($content, $filename);

	})
	->remote('getProof', 'selling', function($data) {

		$data->ccSaleMarket = \selling\SaleLib::getByParent($data->e);
		\payment\PaymentMarketLib::applySales($data->e['cPayment'], $data->ccSaleMarket);
		$data->cItem = \selling\ItemLib::getBySale($data->e, withIngredients: TRUE);
		$data->cPaymentMethod = \payment\MethodLib::getByStructure($data->e['structure'], NULL);

		throw new ViewAction($data);


	});

new \selling\PdfPage(fn($data) => \structure\StructureLib::connectByIds(\selling\Pdf::model(), [INPUT('id')]))
	->read('/pdf/{id}', function($data) {

		if(in_array($data->e['type'], [\selling\Pdf::ORDER_FORM, \selling\Pdf::DELIVERY_NOTE]) === FALSE) {
			throw new NotExpectedAction();
		}

		$content = \selling\PdfLib::getContent($data->e);

		if($content === NULL) {
			throw new NotExistsAction();
		}

		$eSale = \selling\SaleLib::getById($data->e['sale']);

		$filename = new \selling\PdfUi()->getFilename($data->e['type'], $data->e['structure'], $eSale);

		throw new PdfAction($content, $filename);


	});
?>
