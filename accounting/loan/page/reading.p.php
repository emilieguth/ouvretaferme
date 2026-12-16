<?php
/**
 * Le document de la banque déposé à la saisie d'un emprunt ou à son recalage, aux conditions des pages des
 * emprunts (`index.p.php`) : l'abonnement Gestion, le drapeau du prévisionnel et le droit de lire les
 * emprunts, vérifiés ici pour toutes les routes. L'emprunt qu'on recale voyage par `loan`, que la lecture ne
 * porte qu'une fois rattachée.
 */
new \loan\ReadingPage(function($data) {

	\structure\StructureLib::load($data);

	if(\loan\LoanSetting::isActive($data->eStructure) === FALSE) {
		throw new NotExistsAction();
	}

	if(\structure\StructureSetting::hasSubscriptionPackage()) {
		\structure\StructureLib::validateSoftware($data, 'accounting');
	}

	if(new \loan\Loan()->canRead() === FALSE) {
		throw new NotAllowedAction();
	}

	$data->eLoan = \loan\LoanLib::getById(INPUT('loan', '?int'));

	if($data->eLoan->notEmpty()) {
		$data->eLoan->validate('canRead');
	}

})
	/**
	 * Le fichier arrive par `$_FILES`, que `doCreate()` du cadriciel ne lit pas. Un nouveau dépôt depuis un
	 * document illisible remplace sa lecture (`replace`). Le panneau repart sur la lecture, qu'il relit
	 * jusqu'à la fin de celle-ci. Avec `loan`, le document est le nouveau tableau d'un emprunt à recaler.
	 */
	->post('doCreate', function($data) {

		if($data->eLoan->empty()) {
			$purpose = \loan\Reading::CREATE;
		} else {
			$data->eLoan->validate('canWrite', 'acceptRealign');
			$purpose = \loan\Reading::REALIGN;
		}

		new \loan\Reading(['purpose' => $purpose])->validate('canCreate');

		$replace = POST('replace', '?int');

		$eReadingReplaced = ($replace === NULL) ? new \loan\Reading() : \loan\ReadingLib::getById($replace);

		if($eReadingReplaced->notEmpty()) {
			$eReadingReplaced->validate('canWrite', 'acceptCancel');
		}

		$fw = new FailWatch();

		$data->e = \loan\ReadingLib::deposit($data->eStructure, 'document', $purpose, $eReadingReplaced);

		$fw->validate();

		// Le document part à la lecture, ce que la zone de dépôt annonçait
		\user\TosLib::acceptOnFeature(\user\ConnectionLib::getOnline(), \user\Tos::LOAN);

		throw new ViewAction($data);

	})
	/**
	 * La saisie d'un emprunt depuis un justificatif du dossier Emprunts, que la lecture cite sans le copier. Le
	 * panneau s'ouvre sur la lecture, comme après un dépôt. Un justificatif d'où un emprunt a déjà été créé
	 * mène à cet emprunt, pas à un second (`ReadingLib::depositFromProof()`).
	 */
	->post('doCreateFromProof', function($data) {

		if(\loan\LoanSetting::acceptProof($data->eStructure) === FALSE) {
			throw new NotExpectedAction('Proofs are not open');
		}

		new \loan\Reading(['purpose' => \loan\Reading::CREATE])->validate('canCreate');

		$eProof = \proof\ProofLib::getById(POST('proof', '?int'), ['id', 'fileName', 'type', 'files', 'folder', 'status', 'erasedAt']);

		$eProof->validate('canRead', 'acceptCreateLoan');

		$fw = new FailWatch();

		$data->e = \loan\ReadingLib::depositFromProof($data->eStructure, $eProof);

		$fw->validate();

		// Le dossier Emprunts n'est pas lu au dépôt : c'est ici que le document part à la lecture, ce que la fiche annonçait
		\user\TosLib::acceptOnFeature(\user\ConnectionLib::getOnline(), \user\Tos::LOAN);

		throw new ViewAction($data);

	})
	/**
	 * Relu toutes les 5 secondes pendant la lecture : le panneau ne se recharge qu'à la fin de celle-ci. Une
	 * lecture effacée ou rattachée depuis un autre onglet arrête la relecture (vue `check`), au lieu d'une
	 * erreur à chaque passage.
	 */
	->read('check', function($data) {

		$accept = match($data->e['purpose']) {
			\loan\Reading::CREATE => $data->e->acceptCreateLoan(),
			\loan\Reading::REALIGN => $data->e->acceptRealign(),
		};

		if($accept === FALSE) {
			throw new ViewAction($data);
		}

		if($data->e->isProcessing()) {
			throw new VoidAction();
		}

		throw new ReloadLayerAction();

	}, onEmpty: fn($data) => throw new ViewAction($data))
	->write('doCancel', function($data) {

		\loan\ReadingLib::cancel($data->e);

		throw new ViewAction($data);

	}, validate: ['canWrite', 'acceptCancel'])
	// Le document se rend tel qu'il a été déposé : sans `nosniff`, un navigateur pourrait l'interpréter autrement qu'en PDF
	->read('pdf', function($data) {

		$content = \loan\ReadingLib::getContent($data->e) ?? throw new NotExistsAction('Loan document');

		header('X-Content-Type-Options: nosniff');

		throw new DataAction($content, 'application/pdf', $data->e['filename']);

	});
?>
