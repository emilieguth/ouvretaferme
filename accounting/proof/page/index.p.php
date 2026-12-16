<?php
new Page(function($data) {

	\structure\StructureLib::load($data);

	// La présentation des justificatifs ne s'ouvre que sur la page elle-même : une route ajoutée à ce constructeur
	// reste fermée à une structure sans module de gestion tant qu'elle ne l'ouvre pas ici (décidé le 2026-12-12).
	$data->presentation = (
		$data->__page['name'] === '/@/justificatifs' and
		\proof\PreviewLib::assertPresentation($data->eStructure)
	);

	if($data->presentation) {
		$data->presentationPage = \structure\StructureLib::getClosedPage($data->eStructure, 'proof');
		return;
	}

	\structure\StructureLib::validateAccounting($data, software: FALSE);

	$data->eStructure->validate('canProof');

})
	->get('/@/justificatifs', function($data) {

		if($data->presentation) {
			throw new ViewAction($data);
		}

		$data->tab = GET('tab', \proof\ProofLib::VIEWS, 'todo');
		$data->page = GET('page', 'int');
		$search = \proof\ProofLib::getSearch(GET('search'), \proof\Proof::GET('nature', 'nature'), GET('sort'), $data->tab, GET('deposit', '?string'), GET('document', '?string'));
		$data->search = $search;

		$data->cFolder = \proof\FolderLib::getAll();
		$folder = GET('customFolder', 'int');
		$data->eFolder = ($data->tab === 'customFolder' and $data->cFolder->offsetExists($folder)) ? $data->cFolder[$folder] : new \proof\Folder();

		$data->counts = \proof\ProofLib::countByTab($search);
		$data->folderCounts = \proof\ProofLib::countByFolder($data->cFolder, $search);

		// La suppression d'un dossier dit combien il en contient, quelle que soit la recherche (DL-6)
		$folderProofs = $search->empty() ? $data->folderCounts : \proof\ProofLib::countByFolder($data->cFolder, \proof\ProofLib::getSearch(''));

		foreach($data->cFolder as $eFolder) {
			$eFolder['proofs'] = $folderProofs[$eFolder['id']];
		}

		$purchaseInvoicings = \proof\ProofLib::countPurchaseInvoicings($search);
		$tabInvoicings = \proof\ProofLib::getTabInvoicings($search, $purchaseInvoicings);

		$data->found = \proof\ProofLib::countFound($search) + $tabInvoicings;
		$data->isProofEmpty = ($data->found === 0 and $search->empty());

		// La page s'ouvre sans l'offre qui ouvre le dépôt, pour la promouvoir (décidé le 2026-11-16) : sans aucun
		// justificatif, la présentation des justificatifs tient tout l'écran, la même que sans module de gestion
		// (décidé le 2026-12-12) ; sinon l'affiche se pose au-dessus de la liste, qui reste lisible.
		$data->subscriptionClosed = ($data->eStructure->acceptSoftware(\structure\Structure::SOFTWARE_MANAGEMENT) === FALSE);

		if($data->subscriptionClosed and $data->isProofEmpty) {

			// `canWrite()` dit « est membre » : qui observe la structure depuis un groupe n'apprend pas qu'elle n'a pas l'offre.
			$data->eStructure->validate('canWrite');

			$data->presentation = TRUE;
			$data->presentationPage = \structure\StructureLib::getClosedPage($data->eStructure, 'proof');
			throw new ViewAction($data);

		}

		$data->subscriptionPage = $data->subscriptionClosed ? \structure\StructureLib::getClosedPage($data->eStructure, 'proof') : [];

		$data->tabs = \proof\ProofLib::getTabsShown($data->counts, $data->tab, array_sum($data->folderCounts), $tabInvoicings);

		if(
			array_key_exists(\proof\ProofLib::getTabShown($data->tab), $data->tabs) === FALSE or
			($data->tab === 'customFolder' and $data->eFolder->empty())
		) {
			$data->tab = 'todo';
			$search->sort(\proof\ProofLib::getSearch('', NULL, GET('sort'), 'todo')->getSort());
		}

		$data->tabShown = \proof\ProofLib::getTabShown($data->tab);

		$data->acceptCreate = new \proof\Proof()->acceptCreate();
		$data->acceptStorage = \proof\ProofLib::acceptStorage($data->eStructure);
		$data->readOpen = ($data->eStructure->acceptRealService() and $data->eStructure->acceptRealAccounting());
		$data->isFolder = \proof\ProofLib::isFolder($data->tab);

		// Le bouton et les marques des lignes suivent la page des rapprochements, que seul ouvre canManageAccounting()
		$waitingProof = $data->eStructure->canManageAccounting() ? \preaccounting\ReconciliateLib::getWaitingIds($data->eStructure)['proof'] : [];
		$data->nProofReconciliate = count($waitingProof);

		if($data->tab === 'folders') {

			$data->ccProof = \proof\ProofLib::getByFolders($search);
			$data->ccProofCustom = \proof\ProofLib::getByCustomFolders($data->cFolder, $search);
			$data->cProof = new Collection();
			$data->nPage = 0;

			$data->purchases = \proof\ProofLib::getPurchases($search, 0, \proof\ProofSetting::FOLDER_PREVIEW);
			$data->purchasesCount = \proof\ProofLib::countPurchaseProofs($search) + $purchaseInvoicings;

			$data->assets = \proof\AssetLib::countAssets();
			$proofsByAsset = ($data->assets > 0) ? \proof\AssetLib::getProofsByAsset($search) : [];
			$data->assetsDocumented = count($proofsByAsset);
			$data->assetProofs = \proof\AssetLib::countProofs($proofsByAsset);
			$data->cAsset = \proof\AssetLib::getPreview($proofsByAsset);

		} else if($data->tab === 'purchases') {

			$data->purchases = \proof\ProofLib::getPurchases($search, $data->page, \proof\ProofSetting::PROOFS_PER_PAGE);
			$data->purchasesCount = \proof\ProofLib::countPurchaseProofs($search) + $purchaseInvoicings;
			$data->cProof = \proof\ProofLib::getPurchaseProofs($data->purchases);
			\proof\ProofLib::fillList($data->cProof, $search, $data->cFolder, $waitingProof);
			$data->nPage = $data->purchasesCount / \proof\ProofSetting::PROOFS_PER_PAGE;
			// Une page de la vue peut ne porter que des factures : le droit ne se lit pas sur un justificatif
			$data->canWrite = new \proof\Proof()->canWrite();

		} else if($data->tab === 'assets') {

			$proofsByAsset = \proof\AssetLib::getProofsByAsset($search);
			$data->assetProofs = \proof\AssetLib::countProofs($proofsByAsset);
			$data->cAsset = \proof\AssetLib::getByPage($proofsByAsset, $data->page, $search, $data->cFolder, $waitingProof);
			$data->cProof = new Collection();
			$data->nPage = \proof\AssetLib::countLinks($proofsByAsset) / \proof\ProofSetting::PROOFS_PER_PAGE;

		} else {
			$data->cProof = \proof\ProofLib::getByTab($data->tab, $data->page, $search, $data->eFolder);
			\proof\ProofLib::fillList($data->cProof, $search, $data->cFolder, $waitingProof);
			$data->nPage = $data->cProof->getFound() / \proof\ProofSetting::PROOFS_PER_PAGE;
		}

		// La colonne Dossier se montre sur « Nouveaux » et « Rattachés » dès qu'un rang de la page est rangé : un
		// rang non rangé n'y porte rien, « Ranger dans » de la barre ou de la fiche le range
		$data->hasFolder = (
			in_array($data->tab, ['todo', 'attached'], TRUE) and
			$data->cProof->find(fn(\proof\Proof $eProof) => ($eProof['folder'] !== NULL or $eProof['customFolder']->notEmpty()))->notEmpty()
		);

		$data->isDepositInline = (
			($data->tab === 'todo' or $data->isFolder) and
			$data->cProof->empty() and
			($data->tab !== 'purchases' or $data->purchases === []) and
			$search->empty() and
			$data->acceptCreate
		);
		$data->readLocked = ($data->eStructure->acceptFeature(\structure\Structure::FEATURE_PROOF_READ) === FALSE);
		// Les CGU que le dépôt annonce nomment la lecture : un dépôt qui ne part pas à la lecture ne les montre pas
		$data->tosFeature = ($data->readLocked === FALSE and \user\TosLib::isPendingForFeature(\user\ConnectionLib::getOnline()));
		// La bande de présentation n'accueille qu'une structure qui n'a encore rien déposé : des Nouveaux
		// retombés à zéro n'ont plus rien à présenter (R-58)
		$data->hasStart = ($data->isDepositInline and $data->isFolder === FALSE and $data->isProofEmpty);
		// Une vente se dépose par erreur avec les achats, jamais dans un dossier. Sur la page vide, le renvoi
		// à l'import prolonge la présentation, qui dit déjà où sont les factures de vente : le dépôt ne le redit pas
		$hasSalesImport = (
			$data->isDepositInline and
			in_array($data->tab, ['todo', 'purchases'], TRUE) and
			\proof\ProofLib::hasSalesImport($data->eStructure)
		);
		$data->startSalesImport = ($hasSalesImport and $data->hasStart);
		$data->salesImport = ($hasSalesImport and $data->hasStart === FALSE);
		// Un écran n'a qu'une forme du dépôt. Celui de la fiche dépose dans « Nouveaux » : il s'efface devant
		// une zone de dépôt, et dans un dossier ouvert, qui dépose dans le sien. Il reste sur l'onglet
		// Dossiers, dont les cartes déposent chacune dans leur dossier, pour le justificatif qui n'en a pas (R-58)
		$data->hasFolderDeposit = ($data->isFolder and $data->acceptCreate and $data->isDepositInline === FALSE);
		$data->record = \proof\ProofLib::getRecord($data->eStructure, ($data->acceptCreate and $data->isDepositInline === FALSE and $data->isFolder === FALSE));

		throw new ViewAction($data);

	})
	->post('query', function($data) {

		$data->tab = POST('tab', \proof\ProofLib::VIEWS, 'todo');
		$data->search = \proof\ProofLib::getSearch(POST('search'), \proof\Proof::POST('nature', 'nature'), POST('sort'), $data->tab, POST('deposit', '?string'), POST('document', '?string'));
		$data->eFolder = \proof\FolderLib::getListed($data->tab, POST('customFolder', 'int'));
		$data->query = \proof\ProofLib::getSearch(POST('query'))->get('text');
		$data->cProof = \proof\ProofLib::getByName($data->query);
		$data->depositMonths = \proof\ProofLib::getDepositMonths();
		$data->documentMonths = \proof\ProofLib::getDocumentMonths();
		$data->cFolder = \proof\FolderLib::getAll();
		$data->hasAssets = (\proof\AssetLib::countAssets() > 0);

		throw new ViewAction($data);

	})
	->get('/@/justificatifs:archive', function($data) {

		$data->cFinancialYear = \proof\ExportLib::getFinancialYears();

		throw new ViewAction($data);

	})
	->get('/@/justificatifs:zip', function($data) {

		$eFinancialYear = \financialYear\FinancialYearLib::getById(GET('financialYear', 'int'));

		if($eFinancialYear->empty()) {
			throw new NotExistsAction();
		}

		$cProof = \proof\ExportLib::getByFinancialYear($eFinancialYear, new \proof\ProofUi()->getZipFolders());
		$file = \proof\ExportLib::build($cProof, \util\CsvLib::toCsv(new \proof\ProofUi()->getCsv($cProof)));

		try {

			// HttpRoute ouvre un tampon de sortie sans borne : readfile() y accumulerait toute l'archive.
			while(ob_get_level() > 0) {
				ob_end_clean();
			}

			header('Content-Type: application/zip');
			header('Content-Length: '.filesize($file));
			header('Content-Disposition: '.Action::getContentDisposition(new \proof\ProofUi()->getZipName($eFinancialYear)));

			readfile($file);

		} finally {
			unlink($file);
		}

		throw new VoidAction();

	});

/**
 * Un geste sur la sélection de la liste. La liste envoie ce qu'elle montre (onglet, dossier ouvert, page,
 * recherche, tri) : sur une seule page, la réponse retire les lignes qui en sortent et les intertitres
 * vidés, comme la corbeille (`proof.p.php`), et remplace celles que le geste a changées sans les faire
 * sortir. `$write` fait le geste et rend les ids qu'il a changés, `$success` le message.
 *
 * La répartition des rapprochements se lit avant et après le geste : un rattachement retire un
 * justificatif de la page des rapprochements et peut libérer l'opération qu'il occupait pour un autre
 * document, et la réponse redessine les marques et le bouton que cet écart touche
 * (`ReconciliateUi::getRefresh()`).
 */
$batch = function(\stdClass $data, \Closure $write, \Closure $success): void {

	$data->tab = POST('tab', \proof\ProofLib::VIEWS, 'todo');
	$data->tabShown = \proof\ProofLib::getTabShown($data->tab);
	$data->search = \proof\ProofLib::getSearch(POST('search'), \proof\Proof::POST('nature', 'nature'), POST('sort'), $data->tab, POST('deposit', '?string'), POST('document', '?string'));
	$eFolder = \proof\FolderLib::getListed($data->tab, POST('customFolder', 'int'));

	$isOnePage = (POST('page', 'int') === 0 and $data->tabShown !== 'folders');
	$cProofBefore = $isOnePage ? \proof\ProofLib::getByTab($data->tab, 0, $data->search, $eFolder) : new Collection();

	// Sans le droit d'ouvrir la page des rapprochements, ni marque ni bouton ne s'y rapportent
	$readWaiting = fn() => $data->eStructure->canManageAccounting() ? \preaccounting\ReconciliateLib::getWaitingIds($data->eStructure) : \preaccounting\ReconciliateLib::WAITING_NONE;
	$data->waitingBefore = $readWaiting();

	$proofIdsChanged = $write();

	if($cProofBefore->empty() or $cProofBefore->getFound() > \proof\ProofSetting::PROOFS_PER_PAGE) {
		throw new ReloadAction('proof', ...$success());
	}

	$cProof = \proof\ProofLib::getByTab($data->tab, 0, $data->search, $eFolder);
	$sort = $data->search->getSort();

	$data->emptied = $cProof->empty();
	$data->cProofRemoved = $cProofBefore->find(fn(\proof\Proof $eProof) => $cProof->offsetExists($eProof['id']) === FALSE);
	$data->cProofChanged = $cProof->find(fn(\proof\Proof $eProof) => in_array($eProof['id'], $proofIdsChanged, TRUE));
	$data->waitingAfter = $readWaiting();

	\proof\ProofLib::fillList($data->cProofChanged, $data->search, \proof\FolderLib::getAll(), $data->waitingAfter['proof']);
	$data->periodsEmptied = array_values(array_diff(
		array_filter(array_unique($cProofBefore->makeArray(fn(\proof\Proof $eProof) => $eProof->getPeriod($sort, FALSE))), fn(?string $period) => $period !== NULL),
		$cProof->makeArray(fn(\proof\Proof $eProof) => $eProof->getPeriod($sort, FALSE))
	));
	$data->tabs = \proof\ProofLib::getTabs($data->search, $data->tab);
	[$data->fqn, $data->fqnOptions] = $success();

	throw new ViewAction($data, ':doBatch');

};

new Page(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canProof');

	new \proof\Proof(['eStructure' => $data->eStructure])->validate('canWrite', 'acceptCreate');

})
	/**
	 * `attachBatch()` ouvre son propre `FailWatch` par lien : appelée sous un autre, un seul refus la
	 * rendrait KO et ferait échouer le geste alors que les autres sont déjà rattachés.
	 */
	->post('/@/justificatifs:doAttachBatch', function($data) use($batch) {

		$ids = array_values(array_unique(array_map(intval(...), POST('ids', 'array'))));

		$batch($data, function() use($data, $ids) {
			$data->result = \proof\SuggestionLib::attachBatch($ids);
			return $data->result['attached'];
		}, fn() => ['Proof::attachedBatch', [
			'count' => count($data->result['attached']),
			'refused' => $data->result['refused'],
		]]);

	})
	/** `updateFolderBatch()` ouvre aussi son `FailWatch` par justificatif. */
	->post('/@/justificatifs:doUpdateFolderBatch', function($data) use($batch) {

		$cProof = \proof\ProofLib::getByIds(array_values(array_unique(array_map(intval(...), POST('ids', 'array')))));

		$batch($data, function() use($data, $cProof) {
			$data->updated = \proof\ProofLib::updateFolderBatch($cProof, $_POST);
			return $data->updated;
		}, fn() => ['Proof::folderUpdatedBatch', ['count' => count($data->updated)]]);

	});

/**
 * La question que la liste pose toutes les 5 secondes s'ouvre comme la liste, sans la porte de l'offre
 * (`summary`) : fermée, elle rendrait l'écran de l'offre à la place de la liste qu'une structure sans offre lit.
 */
new Page(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE, summary: TRUE);

	$data->eStructure->validate('canProof');

})
	/**
	 * La liste qui montre des justificatifs en lecture demande toutes les 5 secondes lesquels sont
	 * lus, et ne remplace que leurs lignes, rendues pour la liste qui les montre (`tab`).
	 */
	->get('checkReading', function($data) {

		$ids = array_values(array_unique(array_map(intval(...), GET('ids', 'array'))));
		$data->tab = GET('tab', \proof\ProofLib::VIEWS);

		if($ids === []) {
			throw new VoidAction();
		}

		$data->cProof = \proof\DepositLib::getReadByIds($ids);

		if($data->cProof->empty()) {
			throw new VoidAction();
		}

		// La répartition des rapprochements ne se lit qu'une fois une lecture finie, pas à chaque question
		$waitingProof = $data->eStructure->canManageAccounting() ? \preaccounting\ReconciliateLib::getWaitingIds($data->eStructure)['proof'] : [];
		\proof\ProofLib::fillList($data->cProof, \proof\ProofLib::getSearch(''), \proof\FolderLib::getAll(), $waitingProof);

		throw new ViewAction($data);

	});
?>
