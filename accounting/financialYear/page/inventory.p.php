<?php
new \financialYear\FinancialYearPage(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canObserveAccounting');

})
	->read('index', function($data) {

		$data->lines = \financialYear\InventoryLib::getLines($data->eStructure, $data->e);
		$data->addableAccounts = \financialYear\InventoryLib::getAddableAccounts($data->eStructure, $data->e, $data->lines);

		$data->eFinancialYearPrevious = \financialYear\FinancialYearLib::getPreviousFinancialYear($data->e);

		$data->e['eFile'] = \financialYear\InventoryLib::getFile($data->e);
		$data->eFinancialYearPrevious['eFile'] = \financialYear\InventoryLib::getFile($data->eFinancialYearPrevious);

		throw new ViewAction($data);

	}, addValidate: ['acceptInventory'])
	->write('doUpdateCollection', function($data) {

		$fw = new FailWatch();

		$lines = \financialYear\InventoryLib::getLines($data->eStructure, $data->e);
		$cInventory = new Collection();

		foreach($lines as $accountLabel => $line) {

			// Un champ laissé vide n'est pas un stock nul : c'est un compte que l'utilisateur n'a
			// pas encore inventorié. Le construire écrirait une annulation qu'il n'a pas demandée.
			if((string)($_POST['value'][$accountLabel] ?? '') === '') {

				// Sauf s'il a changé la contrepartie de cette ligne : le geste montre qu'il voulait
				// l'inventorier, et l'écarter en silence lui ferait croire que son choix est
				// enregistré alors qu'il est perdu.
				$posted = (string)($_POST['variationAccountLabel'][$accountLabel] ?? '');

				if($posted !== '' and \account\AccountLabelLib::pad($posted) !== $line['variationAccountLabel']) {
					\Fail::log('Inventory::valueMissing', wrapper: 'value['.$accountLabel.']');
				}

				continue;

			}

			$eInventory = $line['eInventory']->notEmpty() ? $line['eInventory'] : new \financialYear\Inventory([
				'financialYear' => $data->e,
				'accountLabel' => $accountLabel,
			]);

			// buildIndex applique les contraintes du schéma et les callbacks du module — dont la mise
			// au format du compte et la famille de contrepartie autorisée — et nomme ses erreurs
			// value[<compte>], ce qui les rattache au bon champ du tableau.
			$eInventory->buildIndex(['value', 'variationAccountLabel'], $_POST, $accountLabel);

			$cInventory[$accountLabel] = $eInventory;

		}

		// Les comptes ajoutés à l'écran arrivent avec les mêmes noms de champs que les lignes du
		// tableau, mais aucune ligne ne les porte encore. Leur légitimité au regard du plan de la
		// structure est ce que build() ne peut pas savoir : lui vérifie la classe du compte, pas son
		// existence.
		$addableAccounts = \financialYear\InventoryLib::getAddableAccounts($data->eStructure, $data->e, $lines);

		foreach((is_array($_POST['value'] ?? NULL) ? $_POST['value'] : []) as $accountLabel => $value) {

			$accountLabel = \account\AccountLabelLib::pad((string)$accountLabel);

			if(array_key_exists($accountLabel, $lines)) {
				continue;
			}

			if(array_key_exists($accountLabel, $addableAccounts) === FALSE) {
				\Fail::log('Inventory::newAccountLabel.check');
				continue;
			}

			// Une ligne ajoutée l'a été par un geste délibéré, contrairement aux lignes du tableau
			// qu'on peut légitimement laisser vides : l'écarter en silence ferait disparaître de
			// l'écran un compte que l'utilisateur venait d'y mettre. Message distinct : ici rien
			// n'est perdu qu'un choix de contrepartie, c'est la ligne entière qui n'existera pas.
			if((string)$value === '') {
				\Fail::log('Inventory::addedValueMissing', wrapper: 'value['.$accountLabel.']');
				continue;
			}

			$eInventory = new \financialYear\Inventory([
				'financialYear' => $data->e,
				'accountLabel' => $accountLabel,
			]);

			$eInventory->buildIndex(['value', 'variationAccountLabel'], $_POST, $accountLabel);

			$cInventory[$accountLabel] = $eInventory;

		}

		// La ligne restée en cours de saisie, celle que l'utilisateur n'a pas figée avant de valider.
		$newAccountLabel = POST('accountLabel') === '' ? '' : \account\AccountLabelLib::pad(POST('accountLabel'));

		if($newAccountLabel !== '' and (string)POST('newValue') !== '') {

			if(array_key_exists($newAccountLabel, $addableAccounts) === FALSE) {

				\Fail::log('Inventory::newAccountLabel.check');

			} else {

				$eInventory = new \financialYear\Inventory([
					'financialYear' => $data->e,
					'accountLabel' => $newAccountLabel,
				]);

				// Contrepartie laissée vide : elle reste vide, et c'est la racine 603 ou 713 que
				// getLine() appliquera, comme l'annonçait le placeholder. La poser ici ferait diverger
				// cette ligne de celles qu'on a figées, qui postent vide elles aussi.
				$eInventory->build(['value', 'variationAccountLabel'], [
					'value' => POST('newValue'),
					'variationAccountLabel' => (string)($_POST['variationAccountLabel']['new'] ?? ''),
				]);

				$cInventory[$newAccountLabel] = $eInventory;

			}

		}

		// Un formulaire validé sans rien saisir n'écrit aucune écriture : annoncer que l'inventaire
		// est enregistré ferait croire à un travail fait, et l'utilisateur repartirait avec un
		// bilan qui porte toujours le stock de l'an dernier.
		//
		// Sauf si une ligne a déjà été refusée : elle porte alors son propre message, à l'endroit
		// exact où il faut agir, et ce bandeau-ci ne ferait que le répéter en moins précis.
		if($cInventory->empty() and $fw->ok()) {
			\Fail::log('Inventory::nothingToRecord');
		}

		$fw->validate();

		\financialYear\InventoryLib::record($data->eStructure, $data->e, $cInventory);

		throw new ReloadAction('financialYear', 'Inventory::recorded');

	}, addValidate: ['acceptInventory'])
	->write('doFile', function($data) {

		// Envoi classique et non ajax, comme l'import OFX : la réponse est une redirection vers
		// l'écran, pas des instructions ajax que personne n'interpréterait.
		$fw = new FailWatch();

		$url = \structure\StructureUi::urlConnected('/financialYear/inventory', $data->eStructure).'&id='.$data->e['id'];

		\financialYear\InventoryLib::storeFile($data->e, $_FILES['inventoryFile'] ?? []);

		if($fw->ko()) {
			throw new RedirectAction($url.'&error='.$fw->getLast());
		}

		throw new RedirectAction($url.'&success=financialYear\\Inventory::fileStored');

	}, addValidate: ['acceptInventory'])
	->write('doDeleteFile', function($data) {

		\financialYear\InventoryLib::deleteFile($data->e);

		throw new ReloadAction('financialYear', 'Inventory::fileDeleted');

	}, addValidate: ['acceptInventory'])
	->read('downloadFile', function($data) {

		$eFile = \financialYear\InventoryLib::getFile($data->e);

		$content = \financialYear\FileLib::getContent($eFile);

		if($content === NULL) {
			throw new NotExistsAction();
		}

		// Type générique : le fichier n'est pas destiné à s'afficher dans le navigateur mais à être
		// récupéré, et c'est son extension d'origine qui dira au système avec quoi l'ouvrir.
		throw new DataAction($content, 'application/octet-stream', $eFile['name'] ?? 'inventaire');

	})
;

new \financialYear\InventoryPage(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canManageAccounting');

})
	// C'est l'exercice qui décide si l'inventaire peut encore s'écrire, et il lui faut ses propres
	// propriétés pour le dire : la sélection par défaut d'une ligne ne rend de sa délégation que
	// l'id, et acceptAdd() y cherche un statut qui n'a pas été chargé.
	->getElement(fn($data) => \financialYear\InventoryLib::getById(POST('id'), [
		'id', 'accountLabel', 'hash',
		'financialYear' => \financialYear\FinancialYear::getSelection(),
	]))
	->doDelete(fn($data) => throw new ReloadAction('financialYear', 'Inventory::deleted'))
;
?>
