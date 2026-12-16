<?php
/**
 * « Mes justificatifs » : un membre de l'équipe qui ne voit pas la comptabilité y dépose ses
 * justificatifs et suit ce qu'ils deviennent (DM-1, DM-2). Chaque route se borne aux dépôts de qui la
 * demande, par `Proof::canReadDeposit()`, et non par le droit de la comptabilité : celui qui la voit
 * passe par la page des justificatifs, où ces pages le renvoient.
 *
 * Un rôle qui perd le dépôt garde la page et ses dépôts passés : il n'y dépose plus, ne les complète
 * plus et n'en relance plus la lecture (`Proof::canWriteDeposit()`), mais retire encore ce que la
 * comptabilité n'a pas traité.
 *
 * `StructureLib::load(accounting: TRUE)` renvoie une structure sans comptabilité vers sa découverte,
 * comme la page des justificatifs, et `acceptProof()` ferme ce que l'offre ne porte pas.
 */
$load = function(\stdClass $data): void {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canReadDepositProof', 'acceptProof');

};

$createElement = fn($data) => new \proof\Proof([
	'eStructure' => $data->eStructure,
]);

/** Un dépôt, avec ce que lisent sa ligne, sa fiche et sa suppression. */
$getMine = function(mixed $id): \proof\Proof {

	$eProof = \proof\ProofLib::getById($id, \proof\Proof::getDepositSelection());

	if($eProof->notEmpty()) {
		\proof\ProofLib::fillDocumented(new Collection([$eProof]));
	}

	return $eProof;

};

/**
 * Le justificatif d'une page qu'on ajoute ou retire pendant le dépôt : `File::acceptDelete()` lit ses
 * rattachements, comme dans la page de la comptabilité.
 */
$getFileProof = function(mixed $id): \proof\Proof {

	$eProof = \proof\ProofLib::getById($id, \proof\Proof::getSelection() + ['isAttached' => \proof\ProofLib::getAttachedOrAssetSql()]);

	if($eProof->empty()) {
		throw new NotExistsAction('Proof');
	}

	\proof\ProofLib::fillLinks(new Collection([$eProof]));
	\proof\ProofLib::fillDocumented(new Collection([$eProof]));

	return $eProof;

};

new Page($load)
	->get('/@/mes-justificatifs', function($data) {

		if($data->eStructure->canProof()) {
			throw new RedirectAction(\structure\StructureUi::urlProofs());
		}

		$data->page = GET('page', 'int');
		$data->cProof = \proof\DepositLib::getByDepositor(\user\ConnectionLib::getOnline(), $data->page);
		$data->nPage = $data->cProof->getFound() / \proof\ProofSetting::PROOFS_PER_PAGE;
		$data->acceptStorage = \proof\ProofLib::acceptStorage($data->eStructure);
		$data->canDeposit = $data->eStructure->canDepositProof();
		$data->eProofAddress = \company\ProofAddressLib::getCurrent($data->eStructure);
		\company\ProofAddressLib::fillTosFeature($data->eStructure, $data->eProofAddress);

		throw new ViewAction($data);

	})
	/**
	 * La liste qui montre des dépôts en lecture demande toutes les 5 secondes lesquels sont lus, et ne
	 * remplace que leurs lignes.
	 */
	->get('checkReadingList', function($data) {

		$ids = array_values(array_unique(array_map(intval(...), GET('ids', 'array'))));

		if($ids === []) {
			throw new VoidAction();
		}

		$data->cProof = \proof\DepositLib::getByDepositor(\user\ConnectionLib::getOnline(), ids: $ids)
			->find(fn(\proof\Proof $eProof) => $eProof->isReading() === FALSE);

		if($data->cProof->empty()) {
			throw new VoidAction();
		}

		$data->acceptStorage = \proof\ProofLib::acceptStorage($data->eStructure);

		throw new ViewAction($data);

	});

new \proof\ProofPage($load)
	->getElement(fn($data) => $getMine(INPUT('id')))
	->getCreateElement($createElement)
	->create(function($data) {

		$data->acceptStorage = \proof\ProofLib::acceptStorage($data->eStructure);
		// Les CGU que le dépôt annonce nomment la lecture : un dépôt qui ne part pas à la lecture ne les montre pas
		$data->tosFeature = (
			$data->eStructure->acceptFeature(\structure\Structure::FEATURE_PROOF_READ) and
			\user\TosLib::isPendingForFeature(\user\ConnectionLib::getOnline())
		);
		$data->salesImport = \proof\ProofLib::hasSalesImport($data->eStructure);

		throw new ViewAction($data);

	})
	/**
	 * Un fichier par requête, comme le dépôt de la comptabilité (`proof.p.php`), sans dossier ni
	 * rapprochement : le déposant ne range rien (R-32), et la copie effacée d'un fichier déjà déposé
	 * est refusée comme un doublon (`File::properties()`, origine `deposit`).
	 */
	->post('doCreate', function($data) use($createElement, $getFileProof) {

		$data->row = POST('row', 'int');
		$data->page = POST('page', 'int');

		$eProof = $createElement($data);
		$eProof->validate('canCreate', 'acceptCreate');

		$content = \proof\FileLib::getUploaded('content');

		$data->converted = \proof\FileLib::isHeif($content);

		$data->name = \proof\ProofLib::createDeposit($eProof, $content, $_POST, origin: 'deposit', readDelay: POST('capture', 'bool') ? \proof\ProofSetting::READ_DELAY : 0);

		// Le dépôt part à la lecture et accepte la dernière version des CGU, que la zone annonçait, comme celui
		// de la comptabilité (`proof.p.php`) ; sans l'offre qui la donne, il est gardé sans être lu
		if($data->eStructure->acceptFeature(\structure\Structure::FEATURE_PROOF_READ)) {
			\user\TosLib::acceptOnFeature(\user\ConnectionLib::getOnline(), \user\Tos::PROOF);
		}

		if($data->page > 0) {
			$eProof->merge($getFileProof($eProof['id']));
			\proof\ProofLib::fillFiles(new Collection([$eProof]));
		}

		$data->e = $eProof;

		throw new ViewAction($data);

	})
	->write('doRead', function($data) {

		\proof\ReadLib::request($data->e);

		// La relance part à la lecture comme le dépôt, sous la zone qui annonçait les CGU ; sans l'offre qui la
		// donne, elle n'envoie rien
		if($data->eStructure->acceptFeature(\structure\Structure::FEATURE_PROOF_READ)) {
			\user\TosLib::acceptOnFeature(\user\ConnectionLib::getOnline(), \user\Tos::PROOF);
		}

		throw new VoidAction();

	}, validate: ['canWriteDeposit', 'acceptReading', 'acceptDeposit'])
	/** La fiche d'un dépôt en lecture se recharge quand la lecture est finie, comme celle de la comptabilité. */
	->read('checkReading', function($data) {

		if($data->e->isReading()) {
			throw new VoidAction();
		}

		throw new ViewAction($data);

	}, validate: ['canReadDeposit', 'acceptReadDeposit'])
	->read('index', function($data) {

		if($data->e->canRead()) {
			throw new RedirectAction(\proof\ProofUi::url($data->e));
		}

		\proof\ProofLib::fillFiles(new Collection([$data->e]));

		$data->acceptStorage = \proof\ProofLib::acceptStorage($data->eStructure);

		throw new ViewAction($data);

	}, validate: ['canReadDeposit', 'acceptReadDeposit'])
	/**
	 * Le déposant retire un dépôt dont la comptabilité n'a encore rien fait (DM-4). Il quitte sa liste
	 * (DM-10), que la comptabilité le garde dans sa corbeille ou non : la réponse dit donc toujours qu'il
	 * est supprimé.
	 */
	->write('doDelete', function($data) {

		$fw = new FailWatch();

		\proof\ProofLib::delete($data->e, deposit: TRUE);

		$fw->validate();

		if(POST('origin') === 'read') {
			throw new RedirectAction(\proof\ProofUi::urlMine().'?success=proof\\Proof::deleted');
		}

		$eUser = \user\ConnectionLib::getOnline();

		$data->emptied = (\proof\DepositLib::countByDepositor($eUser) === 0);
		$data->canDeposit = $data->eStructure->canDepositProof();
		$data->period = $data->e->getDepositMonth();
		$data->periodEmptied = (\proof\DepositLib::countByDepositor($eUser, $data->period) === 0);

		throw new ViewAction($data);

	}, validate: ['canReadDeposit', 'acceptDeleteDeposit'])
	/**
	 * La première page, montrée dans le navigateur, sous les mêmes règles que dans la page de la
	 * comptabilité (`proof.p.php`), le droit en moins.
	 */
	->read('content', function($data) {

		$eFile = \proof\FileLib::getByProof($data->e)->first() ?? throw new NotExistsAction('Proof file');
		$content = \proof\FileLib::getContent($eFile) ?? throw new NotExistsAction('Proof content');

		header('X-Content-Type-Options: nosniff');

		throw new DataAction($content, $eFile->getMimeType());

	}, validate: ['canReadDeposit', 'acceptReadDeposit'])
	/** Le justificatif entier, comme dans la page de la comptabilité (`proof.p.php`), qui dit pourquoi par le disque. */
	->read('download', function($data) {

		$data->e['cFile'] = \proof\FileLib::getByProof($data->e);

		$file = tempnam(sys_get_temp_dir(), 'proof');

		try {

			if(\proof\FileLib::write($data->e, $file) === FALSE) {
				throw new NotExistsAction('Proof content');
			}

			while(ob_get_level() > 0) {
				ob_end_clean();
			}

			header('X-Content-Type-Options: nosniff');
			header('Content-Type: '.$data->e->getMimeType());
			header('Content-Length: '.filesize($file));
			header('Content-Disposition: '.Action::getContentDisposition($data->e->getDownloadName()));

			readfile($file);

		} finally {
			unlink($file);
		}

		throw new VoidAction();

	}, validate: ['canReadDeposit', 'acceptReadDeposit']);

/**
 * Les pages du justificatif en cours de dépôt (`ProofDeposit`) : le déposant en ajoute ou en retire
 * tant que la comptabilité n'a ni rapproché ni rangé son dépôt (`Proof::acceptDeposit()`).
 */
new \proof\FilePage($load)
	->applyElement(function($data, \proof\File $e) use($getFileProof) {
		$e['proof'] = $getFileProof($e['proof']['id']);
	})
	->post('doCreateFile', function($data) use($getFileProof) {

		$data->row = POST('row', 'int');
		$data->page = POST('page', 'int');

		$data->e = new \proof\File([
			'proof' => $getFileProof(INPUT('proof')),
		]);
		$data->e->validate('canWriteDeposit', 'acceptCreate', 'acceptDeposit');

		$content = \proof\FileLib::getUploaded('content');

		$data->converted = \proof\FileLib::isHeif($content);

		$fw = new FailWatch();

		$data->e->build(['content'], ['content' => $content], new \PropertyList('create', 'page'));

		$fw->validate();

		\proof\FileLib::create($data->e, deposit: TRUE);

		\proof\FileLib::acceptTosByPage($data->e['proof']);

		$eProof = $getFileProof($data->e['proof']['id']);
		\proof\ProofLib::fillFiles(new Collection([$eProof]));

		$data->e = $eProof['cFile'][$data->e['id']];

		throw new ViewAction($data);

	})
	->write('doDeleteFile', function($data) use($getFileProof) {

		$fw = new FailWatch();

		\proof\FileLib::delete($data->e, cancel: TRUE, deposit: TRUE);

		$fw->validate();

		if($data->e['proof']['files'] === 1) {
			$data->eProof = new \proof\Proof();
		} else {
			$data->eProof = $getFileProof($data->e['proof']['id']);
			\proof\ProofLib::fillFiles(new Collection([$data->eProof]));
		}

		throw new ViewAction($data);

	}, validate: ['canWriteDeposit', 'acceptDelete', 'acceptDeposit']);

new \proof\FilePage($load)
	/** Une page seule, montrée ou téléchargée telle qu'elle a été déposée (T2), à son seul déposant. */
	->applyElement(function($data, \proof\File $e) {
		$e['proof'] = \proof\ProofLib::getById($e['proof']['id'], ['fileName', 'type', 'files', 'status', 'createdBy']);
	})
	->read('contentFile', function($data) {

		$content = \proof\FileLib::getContent($data->e) ?? throw new NotExistsAction('Proof content');

		header('X-Content-Type-Options: nosniff');

		throw new DataAction($content, $data->e->getMimeType());

	}, validate: ['canReadDeposit', 'acceptReadDeposit'])
	->read('downloadFile', function($data) {

		$content = \proof\FileLib::getContent($data->e) ?? throw new NotExistsAction('Proof content');

		header('X-Content-Type-Options: nosniff');

		throw new DataAction($content, $data->e->getMimeType(), new \proof\ProofUi()->getFileName($data->e));

	}, validate: ['canReadDeposit', 'acceptReadDeposit']);
?>
