<?php
new \financialYear\FinancialYearPage(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canObserveAccounting');

})
	->read('index', function($data) {

		$data->eFinancialYearPrevious = \financialYear\FinancialYearLib::getPreviousFinancialYear($data->e);

		$data->result = \financialYear\ResultAllocationLib::getResult($data->e, $data->eFinancialYearPrevious);

		$data->cResultAllocation = \financialYear\ResultAllocationLib::getByFinancialYear($data->e);
		$data->remaining = \financialYear\ResultAllocationLib::getRemaining($data->e, $data->result, $data->cResultAllocation);

		// La réserve légale se rappelle là où l'assemblée répartit le bénéfice. Le plan agricole n'a
		// pas de 1061 : l'écran propose alors de le créer plutôt que de citer le 106, où toutes les
		// réserves se mêlent.
		$data->legalReserve = \financialYear\ResultAllocationLib::getLegalReserve($data->e, $data->result);

		if($data->legalReserve !== []) {
			$data->legalReserve['url'] = \law\ReferenceLib::getUrl('CCOM L232-10', \law\ReferenceLib::getVersion('CCOM L232-10'));
			$data->legalReserve['hasAccount'] = \account\AccountLib::deferred($data->eStructure, $data->e)->offsetExists(\account\AccountSetting::LEGAL_RESERVE_CLASS);
		}

		// Ce que le compte de résultat porte encore : c'est lui que le contrôle de clôture regarde,
		// et c'est donc lui qu'il faut montrer, pas la somme de nos lignes.
		$data->unallocatedResult = \journal\OperationLib::getUnallocatedResultValues($data->e);

		// Et, une fois qu'il ne porte plus rien, la répartition qui l'a soldé. Lue aux écritures et
		// non à nos lignes : l'affectation d'une comptabilité reprise par FEC n'en a aucune, et
		// l'écran n'aurait alors rien à montrer de ce qu'il annonce pourtant comme fait.
		//
		// hasResult sépare le compte de résultat soldé de celui qui n'a jamais rien reçu : les deux
		// rendent une liste vide, et seul le premier autorise à dire que l'affectation a eu lieu.
		$data->hasResult = \journal\OperationLib::hasResultOperations($data->e);

		$data->allocatedResult = ($data->unallocatedResult === [] and $data->hasResult)
			? \journal\OperationLib::getAllocatedResultValues($data->e, $data->result)
			: [];

		// Le compte du plan, pour que l'écran affiche l'intitulé sous le numéro. Les lignes se
		// reconstruisent au lieu de s'enrichir en place : Collection::getArrayCopy() convertit chaque
		// élément en tableau (framework/core/Data.php:219), et poser une propriété sur un tableau
		// obtenu par un foreach ne modifie qu'une copie, sans erreur ni trace.
		if($data->allocatedResult !== []) {

			$cAccount = \account\AccountLib::deferred($data->eStructure, $data->e);

			$data->allocatedResult = array_map(
				fn(array $allocated) => $allocated + ['eAccount' => \account\AccountLib::findByAccountNumber($cAccount, (string)$allocated['accountLabel'])],
				$data->allocatedResult
			);

		}

		$data->e['eFile'] = \financialYear\FileLib::getByType($data->e, \financialYear\FileLib::TYPE_ALLOCATION);

		$data->e['eProofOperation'] = \financialYear\ResultAllocationLib::isProofStored($data->eStructure)
			? \financialYear\ResultAllocationLib::getProofOperation($data->e)
			: new \proof\Operation();

		// Rangé dans les justificatifs, le procès-verbal suit leurs règles : un rattachement d'exercice
		// clos ne se défait plus, et seul qui peut supprimer le justificatif le remplace
		$data->e['allocationFileChangeable'] = (
			$data->e['eProofOperation']->empty() or
			($data->e['eProofOperation']->acceptDelete() and $data->e['eProofOperation']['proof']->canDelete())
		);

		// Le mode d'emploi ne s'adresse qu'à qui découvre le parcours : au-delà de deux clôtures
		// menées dans le logiciel, il occupe le haut de l'écran pour rien.
		$data->closingCount = \financialYear\FinancialYearLib::countClosings();

		throw new ViewAction($data);

	}, addValidate: ['acceptAllocation'])
	->write('doUpdateCollection', function($data) {

		$fw = new FailWatch();

		$eFinancialYearPrevious = \financialYear\FinancialYearLib::getPreviousFinancialYear($data->e);

		$result = \financialYear\ResultAllocationLib::getResult($data->e, $eFinancialYearPrevious);

		$cResultAllocationExisting = \financialYear\ResultAllocationLib::getByFinancialYear($data->e);
		$cResultAllocation = new Collection();

		// Avant la date du procès-verbal : une affectation validée ne se remplace plus, aucune de ses données ne bouge
		if(\journal\OperationLib::isValidated($cResultAllocationExisting->getColumn('hash'))) {
			\Fail::log('ResultAllocation::entryValidated');
		}

		// La date du procès-verbal se pose sur l'exercice avant tout le reste : c'est elle qui datera
		// les écritures, et build() sur l'exercice applique les contraintes du schéma sur une date.
		//
		// Exigée ici, alors que la colonne reste nullable : un exercice sans affectation n'a pas de
		// date, mais une affectation sans date en aurait une quand même — celle du premier jour de
		// l'exercice, par défaut silencieux. Or c'est la décision de l'assemblée qu'on enregistre,
		// et elle a eu lieu un jour précis.
		// Rien à exiger en entreprise individuelle : l'écran n'y montre pas de date, faute
		// d'assemblée, et getOperationDate() pose l'écriture au premier jour de l'exercice.
		if($data->e->isIndividual()) {

			// Rien à faire.

		} else if((string)POST('allocationDate') === '') {

			\Fail::log('ResultAllocation::allocationDate', wrapper: 'allocationDate');

		} else {

			// L'état d'avant, que FinancialYearLib::update() compare pour journaliser le changement.
			// Aucune page ne le pose toute seule : c'est à l'appelant de le faire (voir
			// financialYear/index.p.php), et son absence produit un warning puis une réponse HTML là
			// où l'appelant attend du JSON.
			$eFinancialYearOld = clone $data->e;

			$data->e->build(['allocationDate'], $_POST);

			$data->e['eOld'] = $eFinancialYearOld;

			if($fw->ok()) {

				// FinancialYearLib::update() lit nOperation pour décider s'il peut encore toucher aux
				// bornes de l'exercice. La sélection de la page ne le porte pas, et son absence
				// produisait un warning puis une réponse HTML là où l'appelant attend du JSON.
				$data->e['nOperation'] = \journal\OperationLib::countByFinancialYear($data->e);

				// Une liste de noms de propriétés, pas extracts() : Crud::update() fait
				// ->select($properties)->update($e), donc une carte y ferait passer les valeurs pour
				// des noms de colonnes.
				\financialYear\FinancialYearLib::update($data->e, ['allocationDate']);

			}

		}

		foreach((is_array($_POST['amount'] ?? NULL) ? $_POST['amount'] : []) as $accountLabel => $amount) {

			$accountLabel = \account\AccountLabelLib::pad((string)$accountLabel);

			// Un champ vidé retire la ligne. Un montant de zéro serait refusé par build(), et c'est
			// voulu : ce n'est pas une part, c'est une ligne dont on n'a pas voulu.
			if((string)$amount === '') {
				continue;
			}

			$eResultAllocation = $cResultAllocationExisting->offsetExists($accountLabel)
				? $cResultAllocationExisting[$accountLabel]
				: new \financialYear\ResultAllocation([
					'financialYear' => $data->e,
					'accountLabel' => $accountLabel,
				]);

			// buildIndex nomme ses erreurs amount[<compte>], ce qui les rattache à la bonne ligne du
			// tableau. Les contraintes — destination autorisée, part strictement positive — vivent
			// dans les callbacks du module, pas ici.
			$eResultAllocation->buildIndex(['amount'], $_POST, $accountLabel);

			$cResultAllocation[$accountLabel] = $eResultAllocation;

		}

		// La ligne restée en cours de saisie, celle que l'utilisateur n'a pas figée avant de valider.
		$newAccountLabel = POST('accountLabel') === '' ? '' : \account\AccountLabelLib::pad(POST('accountLabel'));

		if($newAccountLabel !== '' and (string)POST('newAmount') !== '') {

			$eResultAllocation = new \financialYear\ResultAllocation([
				'financialYear' => $data->e,
				'accountLabel' => $newAccountLabel,
			]);

			$eResultAllocation->build(['amount'], ['amount' => POST('newAmount')]);

			$cResultAllocation[$newAccountLabel] = $eResultAllocation;

		}

		// La somme doit égaler le résultat : une affectation partielle laisserait le compte de
		// résultat non soldé, donc le contrôle de clôture rouge, sans que rien ne l'ait annoncé au
		// moment de la saisie. Gardé derrière $fw->ok() pour ne pas doubler l'erreur d'une ligne qui
		// porte déjà la sienne.
		if($fw->ok()) {

			$remaining = \financialYear\ResultAllocationLib::getRemaining($data->e, $result, $cResultAllocation);

			if($cResultAllocation->empty() or round($remaining, 2) !== 0.0) {
				\Fail::log('ResultAllocation::remaining');
			}

		}

		$fw->validate();

		\financialYear\ResultAllocationLib::record($data->e, $eFinancialYearPrevious, $result, $cResultAllocation);

		throw new ReloadAction('financialYear', 'ResultAllocation::recorded');

	}, addValidate: ['acceptAllocationUpdate'])
	->write('doFile', function($data) {

		$fw = new FailWatch();

		if(\financialYear\ResultAllocationLib::isProofStored($data->eStructure)) {

			// Déposé sur un procès-verbal rattaché, le fichier le remplace : il le détache, et le met à la corbeille s'il n'est cité nulle part ailleurs
			$eProofOperation = \financialYear\ResultAllocationLib::getProofOperation($data->e);

			if($eProofOperation->notEmpty()) {
				$eProofOperation->validate('acceptDelete');
				$eProofOperation['proof']->validate('canDelete');
			}

			$content = \proof\FileLib::getUploaded('allocationFile');

			$eProofFile = \financialYear\ResultAllocationLib::prepareProofFile($content);

			$fw->validate();

			\financialYear\ResultAllocationLib::storeProof($data->e, $eProofOperation, $eProofFile, $content, basename($_FILES['allocationFile']['name']));

		} else {
			\financialYear\FileLib::store($data->e, \financialYear\FileLib::TYPE_ALLOCATION, $_FILES['allocationFile'] ?? []);
		}

		$fw->validate();

		throw new ReloadAction('financialYear', 'ResultAllocation::fileStored');

	}, addValidate: ['acceptAllocation'])
	->write('doDeleteFile', function($data) {

		// Avant l'enregistrement de l'affectation, le procès-verbal attend dans les pièces de l'exercice,
		// même chez une structure qui tient les justificatifs
		$eProofOperation = \financialYear\ResultAllocationLib::isProofStored($data->eStructure)
			? \financialYear\ResultAllocationLib::getProofOperation($data->e)
			: new \proof\Operation();

		if($eProofOperation->notEmpty()) {

			$eProofOperation->validate('acceptDelete');
			$eProofOperation['proof']->validate('canDelete');

			$fw = new FailWatch();

			\financialYear\ResultAllocationLib::deleteProof($eProofOperation);

			$fw->validate();

		} else {
			\financialYear\FileLib::deleteByType($data->e, \financialYear\FileLib::TYPE_ALLOCATION);
		}

		throw new ReloadAction('financialYear', 'ResultAllocation::fileDeleted');

	}, addValidate: ['acceptAllocation'])
	->read('downloadFile', function($data) {

		$eFile = \financialYear\FileLib::getByType($data->e, \financialYear\FileLib::TYPE_ALLOCATION);

		$content = \financialYear\FileLib::getContent($eFile);

		if($content === NULL) {
			throw new NotExistsAction();
		}

		throw new DataAction($content, 'application/octet-stream', $eFile['name'] ?? 'proces-verbal');

	})
;

?>
