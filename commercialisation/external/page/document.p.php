<?php
/**
 * Prépare la fiche d'un ticket (B), ses écrans de refus (r1 à r4) et sa consultation une fois importé : le client relu en base, qui peut
 * avoir été supprimé ou fusionné depuis le dépôt, puis, sur un ticket lu, les lignes rangées par ce
 * qui leur reste à faire, le contrôle des totaux, le doublon et le partage des règlements proposé.
 * Une action déclarée par `->read()` n'est pas liée à la page : la préparation se partage par variable.
 */
$fill = function(\stdClass $data): void {

	$eDocument = $data->e;

	$eDocument['customer'] = \selling\CustomerLib::getById($eDocument['customer']);
	$eDocument['cFile'] = \external\FileLib::getByDocument($eDocument);
	$eDocument['photos'] = $eDocument['cFile']->find(fn(\external\File $eFile) => $eFile->isPhoto())->count();

	// Un document importé se consulte : la vente qu'il a faite, et ses lignes avec le produit choisi pour chacune
	if($eDocument['status'] === \external\Document::IMPORTED) {
		$eDocument['sale'] = \selling\SaleLib::getById($eDocument['sale']);
		$eDocument['cLine'] = \external\LineLib::getByDocument($eDocument);
		$eDocument['cDocumentDeducted'] = ($eDocument['type'] === \external\Document::BALANCE) ? \external\DocumentLib::getDeducted($eDocument) : new Collection();
		\external\LineLib::fillExcludingVat($eDocument['cLine']);

		// Une feuille AmapJ importée par adhérent liste la vente de chacun, lue en une requête
		if($eDocument->isSheet()) {
			$eDocument['cMember'] = \external\SheetLib::getMembers($eDocument, \external\Document::IMPORTED);
			$cSale = \selling\SaleLib::getByIds($eDocument['cMember']->getColumnCollection('sale')->getIds(), ['id', 'document', 'customer' => ['name', 'type', 'firstName', 'lastName', 'legalName', 'commercialName']], index: 'id');
			foreach($eDocument['cMember'] as $eMember) {
				$eMember['sale'] = $cSale[$eMember['sale']['id']] ?? new \selling\Sale();
			}
		}

		return;
	}

	if($eDocument['status'] === \external\Document::REFUSED) {
		\external\DocumentLib::fillTyped($data->eStructure, new Collection([$eDocument]));
		return;
	}

	if($eDocument['status'] !== \external\Document::READ) {
		return;
	}

	$cLine = \external\LineLib::getByDocument($eDocument);

	\external\DocumentLib::fillRead($eDocument, $data->eStructure, $cLine, \external\LineLib::getPricesUsualByDocument($eDocument, $cLine));

	$control = $eDocument['control'];

	$eDocument['hasVat'] = $data->eStructure->hasVat();
	$eDocument['states']['kept'] = \external\MappingLib::countKept($cLine);
	$eDocument['numberJump'] = \external\DocumentLib::getNumberJump($cLine);

	// La carte dit comment le client a été reconnu : le SIREN imprimé est la preuve la plus sûre (R-47)
	$eDocument['customerProposedBySiren'] = (
		$eDocument['eCustomerProposed']->notEmpty() and
		$eDocument['buyer'] !== NULL and
		$eDocument['buyer']['siren'] !== NULL and
		$eDocument['eCustomerProposed']['siret'] !== NULL and
		str_starts_with($eDocument['eCustomerProposed']['siret'], $eDocument['buyer']['siren'])
	);

	if($eDocument['eDocumentDuplicate']->notEmpty()) {
		$eDocument['eDocumentDuplicate']['sale'] = \selling\SaleLib::getById($eDocument['eDocumentDuplicate']['sale']);
	}

	if($control['reportImported']->notEmpty()) {
		$control['reportImported']['sale'] = \selling\SaleLib::getById($control['reportImported']['sale']);
	}

	$eDocument['duplicateConfirmed'] = GET('duplicate', 'bool');

	if($eDocument->isOrder()) {

		$eDocument['cMethod'] = new Collection();
		$eDocument['payments'] = [];
		$eDocument['cashRegister'] = FALSE;

	} else if($eDocument['customer']->notEmpty()) {

		$cMethod = \payment\MethodLib::getForManualPayment($data->eStructure, $eDocument['customer']);

		$eDocument['cMethod'] = $cMethod;
		$eDocument['payments'] = \external\ImportLib::getPaymentsProposed($cMethod, $eDocument['customer'], $control['deduction']);
		$eDocument['cashRegister'] = \external\ImportLib::hasCashRegister($data->eStructure, $cMethod);

	} else {
		$eDocument['cMethod'] = new Collection();
		$eDocument['payments'] = [];
		$eDocument['cashRegister'] = FALSE;
	}

	$eDocument['paymentsSum'] = round(array_sum($eDocument['payments']), 2);

	if($eDocument->isSheetMember()) {
		\external\SheetLib::fillMembers($eDocument, $data->eStructure);
		\external\SheetLib::fillChanged($eDocument, $eDocument['cLine']);
	}

};

new \external\DocumentPage(function($data) {

	\structure\StructureLib::load($data);

	$data->eStructure->validate('canSelling');

	// Une structure sans l'offre lit l'écran fermé de l'abonnement à l'adresse demandée, ce qui laisse ouvert le lien vers un document importé avant
	\structure\StructureLib::validateSoftware($data, 'external');

	$data->eStructure->validate(fn(\structure\Structure $eStructure) => \external\ExternalSetting::acceptStructure($eStructure));

})
	/**
	 * Le dépôt (DA). Déposé de nouveau (E-c, b3), un ticket reprend les photos du document remplacé,
	 * que l'on peut retirer avant de le lire. Un PDF ne se reprend pas, puisque c'est un autre PDF
	 * qu'on attend, ni les photos d'une facture (r2), qui doit revenir en PDF, ni celles d'un document
	 * qu'on reprend en entier (`retake`), un rapport non clôturé que remplace le rapport de clôture.
	 */
	->create(function($data) {

		$replace = GET('replace', '?int');

		$data->eDocumentReplaced = ($replace === NULL) ? new \external\Document() : \external\DocumentLib::getById($replace);

		if($data->eDocumentReplaced->notEmpty()) {

			$data->eDocumentReplaced->validate('canWrite', 'acceptAbandon');

			$data->eDocumentReplaced['cFile'] = ($data->eDocumentReplaced['refusal'] === \external\Document::PHOTO_INVOICE or GET('retake', 'bool')) ?
				new Collection() :
				\external\FileLib::getByDocument($data->eDocumentReplaced)->find(fn(\external\File $eFile) => $eFile->isPhoto());

		}

		$data->tosFeature = \user\TosLib::isPendingForFeature(\user\ConnectionLib::getOnline());

		throw new ViewAction($data);

	})
	/**
	 * Les fichiers arrivent par `$_FILES`, que `doCreate()` du cadriciel ne lit pas : ils se construisent
	 * ici. Le client ne se demande plus au dépôt, la lecture le propose (R-47). Lu en tâche de fond, le
	 * document ouvre sa fiche, qui se recharge à la fin de la lecture.
	 */
	->post('doCreate', function($data) {

		$eDocument = new \external\Document([
			'status' => \external\Document::READING,
		]);

		$eDocument->validate('canCreate', 'acceptCreate');

		$fw = new FailWatch();

		$eDocument->build(\external\DocumentLib::getPropertiesCreate(), $_POST, new \PropertyList('create'));

		$cFile = \external\FileLib::getUploaded('files');

		$replace = POST('replace', '?int');

		$eDocumentReplaced = ($replace === NULL) ? new \external\Document() : \external\DocumentLib::getById($replace);

		if($eDocumentReplaced->notEmpty()) {
			$eDocumentReplaced->validate('canWrite');
		}

		$fw->validate();

		\external\DocumentLib::create($eDocument, $cFile, $eDocumentReplaced, array_map(intval(...), POST('keep', 'array')));

		$fw->validate();

		// Les fichiers partent à la lecture, ce que la zone de dépôt annonçait
		\user\TosLib::acceptOnFeature(\user\ConnectionLib::getOnline(), \user\Tos::SALES_IMPORT);

		throw new RedirectAction(\external\DocumentUi::url($eDocument));

	})
	/**
	 * « Créer la vente » de la fiche d'un justificatif lu comme une vente : le document se crée avec une copie de ses
	 * fichiers et ouvre sa fiche, en lecture. Le justificatif se lit dans la base de la structure connectée, et
	 * `createFromProof()` pose `proof` depuis l'élément validé ici, jamais par `build()`. Un second envoi mène au document du premier
	 * (`DocumentLib::createFromProof()`).
	 */
	->post('doCreateFromProof', function($data) {

		new \external\Document([
			'status' => \external\Document::READING,
		])->validate('canCreate', 'acceptCreate');

		$eProof = \proof\ProofLib::getById(POST('proof', '?int'), ['id', 'status', 'reading', 'direction', 'nature', 'type', 'files', 'erasedAt']);

		$eProof->validate('canRead', 'acceptCreateSale');

		$fw = new FailWatch();

		$eDocument = \external\DocumentLib::createFromProof($eProof);

		$fw->validate();

		// Les fichiers partent à la lecture, ce que la fiche du justificatif annonçait
		\user\TosLib::acceptOnFeature(\user\ConnectionLib::getOnline(), \user\Tos::SALES_IMPORT);

		throw new RedirectAction(\external\DocumentUi::url($eDocument));

	})
	// Le ticket ne porte que l'id de son client, et le champ du changement rapide l'affiche comme un client entier
	->quick(['customer', 'date'], [
		'customer' => fn($data) => $data->e['customer'] = \selling\CustomerLib::getById($data->e['customer']),
	])
	->read('/@/vente-externe/{id}', function($data) use($fill) {

		if($data->e['status'] === \external\Document::ABANDONED) {
			throw new NotExistsAction('Document #'.$data->e['id']);
		}

		// La vente d'un adhérent se vérifie et se consulte sur sa feuille
		if($data->e['sheet']->notEmpty()) {
			throw new RedirectAction(\external\DocumentUi::url($data->e['sheet']));
		}

		$fill($data);

		\external\DocumentLib::fillProof($data->e);

		throw new ViewAction($data);

	})
	->read('files', function($data) {

		$data->e['cFile'] = \external\FileLib::getByDocument($data->e);

		\external\DocumentLib::fillTyped($data->eStructure, new Collection([$data->e]));

		throw new ViewAction($data);

	}, validate: ['canRead', 'acceptFiles'])
	->get('checkWaiting', function($data) {

		$ids = array_values(array_unique(array_map(intval(...), GET('ids', 'array'))));

		if($ids === []) {
			throw new VoidAction();
		}

		$cDocumentStatus = \external\DocumentLib::getStatusByIds($ids);
		$cDocumentReading = $cDocumentStatus->find(fn(\external\Document $eDocument) => $eDocument['status'] === \external\Document::READING);

		if($cDocumentReading->count() === count($ids)) {
			throw new VoidAction();
		}

		$cDocument = \external\DocumentLib::getWaiting($data->eStructure);

		// Le tableau ne se vide pas ligne à ligne : la page vidée se recharge sur son écran vide
		if($cDocument->empty()) {
			throw new ReloadAction();
		}

		$data->cDocumentDone = $cDocument->find(fn(\external\Document $eDocument) => in_array($eDocument['id'], $ids, TRUE) and $eDocument['status'] !== \external\Document::READING);
		$data->idsGone = array_values(array_diff($ids, $cDocument->getIds()));

		throw new ViewAction($data);

	})
	->read('check', function($data) {

		if($data->e['status'] === \external\Document::READING) {
			throw new VoidAction();
		}

		throw new ReloadAction();

	})
	/**
	 * La pesée (S7, W2), ouverte par « Importer le ticket » avec la saisie de l'écran en GET : elle
	 * rejoue tout ce que l'import vérifie, sans rien écrire, et ne s'ouvre que sur un ticket qui
	 * s'importerait. La TVA calculée par les taux n'est rendue qu'à cette condition (R6 ter).
	 */
	->read('import', function($data) {

		$prepared = \external\ImportLib::prepare($data->e, $_GET);

		if($data->e->isOrder()) {

			$data->e['customer'] = $prepared['eCustomer'];
			$data->e['eSaleOrder'] = $prepared['eSaleOrder'];

			throw new ViewAction($data);

		}

		$eSale = $prepared['eSale'];
		$eCustomer = $prepared['eCustomer'];

		$cMethod = \payment\MethodLib::getForManualPayment($data->eStructure, $eCustomer);

		$data->e['customer'] = $eCustomer;
		$data->e['cLine'] = $prepared['cLine'];
		$data->e['control'] = $prepared['control'];
		$data->e['payments'] = $prepared['payments'];
		$data->e['cMethod'] = $cMethod;
		$data->e['cashRegistered'] = \external\ImportLib::getCashRegistered($data->eStructure, $cMethod, $prepared['payments']);
		$data->e['vatComputed'] = $eSale['hasVat'] ? \external\ImportLib::getVatComputed($data->eStructure, $eCustomer, $prepared['control']['deduction']['cLine'], $prepared['control']['rates']) : NULL;
		$data->e['vatSale'] = round($prepared['control']['deduction']['cLine']->sum('vatAmount'), 2);
		$data->e['duplicateConfirmed'] = GET('duplicate', 'bool');

		throw new ViewAction($data);

	}, validate: ['canWrite', 'acceptImportAlone'])
	->write('doImport', function($data) {

		$eSale = \external\ImportLib::import($data->e, $_POST);

		throw new RedirectAction(\selling\SaleUi::url($eSale).'?success=external\\Document::imported');

	}, validate: ['canWrite', 'acceptImportAlone'])
	/**
	 * La pesée de l'import d'une feuille AmapJ par adhérent : elle rejoue ce que l'import vérifie sur les
	 * lignes de la feuille, sans rien écrire. La vente de chaque adhérent se prépare à l'import, dans sa
	 * transaction, une fois son client posé.
	 */
	->read('importSheet', function($data) use($fill) {

		$fill($data);

		if($data->e->isSheetMember() === FALSE) {
			throw new NotExpectedAction('Sheet #'.$data->e['id'].' not imported by member');
		}

		\external\ImportLib::checkSheet($data->e, $data->eStructure);

		throw new ViewAction($data);

	}, validate: ['canWrite', 'acceptUpdateSheet'])
	->write('doImportSheet', function($data) {

		\external\ImportLib::importSheet($data->e);

		throw new RedirectAction(\external\DocumentUi::url($data->e).'?success=external\\Document::importedSheet');

	}, validate: ['canWrite', 'acceptUpdateSheet'])
	// Le choix entre une vente par adhérent et une vente pour la feuille, retenu pour l'AMAP de la feuille
	->write('doUpdateSheet', function($data) {

		$fw = new FailWatch();

		\external\SheetLib::updateMode($data->e, POST('sales'));

		$fw->validate();

		throw new ReloadAction();

	}, validate: ['canWrite', 'acceptUpdateSheet'])
	->write('doConfirmSeller', function($data) {

		\external\DocumentLib::confirmSeller($data->e);

		throw new ReloadAction();

	}, validate: ['canWrite', 'acceptSeller'])
	->write('doConfirmDate', function($data) {

		\external\DocumentLib::confirmDate($data->e);

		throw new ReloadAction();

	}, validate: ['canWrite', 'acceptConfirmDate'])
	->write('doRefuseSeller', function($data) {

		\external\DocumentLib::refuseSeller($data->e);

		throw new ReloadAction();

	}, validate: ['canWrite', 'acceptSeller'])
	->write('doRereadAsSingle', function($data) {

		\external\DocumentLib::rereadAsSingle($data->e);

		throw new ReloadAction();

	}, validate: ['canWrite', 'acceptRereadAsSingle'])
	// « Oui, c'est ce client » (v0) et le champ « Choisir un autre client » de la carte : le même `build()` que le changement rapide
	->doUpdateProperties('doUpdateCustomer', ['customer'], function($data) {

		throw new ReloadAction();

	})
	->doUpdateProperties('doUpdateDate', ['date'], function($data) {

		throw new ReloadAction();

	})
	// La base de prix d'une commande lue : le choix change le prix de toutes les lignes et le total de la vente
	->doUpdateProperties('doUpdatePricing', ['pricing'], function($data) {

		throw new ReloadAction();

	}, validate: ['canUpdate', 'acceptUpdatePricing'])
	->write('doAbandon', function($data) {

		\external\DocumentLib::abandon($data->e);

		// La page des ventes à importer retire la ligne et recompte sa tête ; vidée, elle se recharge sur son écran vide
		if(POST('origin') === 'waiting') {

			$data->cDocument = \external\DocumentLib::getWaiting($data->eStructure);

			if($data->cDocument->empty()) {
				throw new ReloadAction();
			}

			$data->depositedFrom = min($data->cDocument->getColumn('createdAt'));

			throw new ViewAction($data);

		}

		throw new RedirectAction(\structure\StructureUi::urlSelling($data->eStructure, 'sale').'?success=external\\Document::abandoned');

	}, validate: ['canWrite', 'acceptAbandon']);
?>
