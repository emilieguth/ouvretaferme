<?php
new \thirdParty\ThirdPartyPage(function($data) {

	\structure\StructureLib::load($data);

	$data->eStructure->validate('canManageAccounting');

	if($data->eStructure->conf(\structure\Feature::class)['hasPdp'] === FALSE) {
		\structure\StructureLib::validateAccounting($data);
	}

})
	->get('importThirdParties', function($data) {

		if(get_exists('reset')) {
			\thirdParty\CsvLib::resetThirdParties($data->eStructure);
		}

		$data->data = \thirdParty\CsvLib::getThirdParties($data->eStructure);
		$data->created = GET('created', '?int');

		throw new ViewAction($data, $data->data ? ':importThirdPartyFile' : NULL);

	})
	->post('doImportThirdParties', function($data) {

		$fw = new FailWatch();

		\thirdParty\CsvLib::uploadThirdParties($data->eStructure);

		if($fw->ok()) {
			throw new RedirectAction(\structure\StructureUi::urlConnected('/thirdParty/csv:importThirdParties', $data->eStructure));
		} else {
			throw new RedirectAction(\structure\StructureUi::urlConnected('/thirdParty/csv:importThirdParties', $data->eStructure).'&error='.$fw->getLast());
		}

	})
	->post('doCreateThirdParties', function($data) {

		$data->data = \thirdParty\CsvLib::getThirdParties($data->eStructure);

		if(
			$data->data === NULL or
			$data->data['counts']['create'] === 0
		) {
			throw new RedirectAction(\structure\StructureUi::urlConnected('/thirdParty/csv:importThirdParties', $data->eStructure));
		}

		$created = \thirdParty\CsvLib::importThirdParties($data->eStructure, $data->data['import']);

		// Un second envoi du même clic ne crée rien : il retombe sur l'écran d'import sans annoncer zéro création
		if($created === 0) {
			throw new RedirectAction(\structure\StructureUi::urlConnected('/thirdParty/csv:importThirdParties', $data->eStructure));
		}

		throw new RedirectAction(\structure\StructureUi::urlConnected('/thirdParty/csv:importThirdParties', $data->eStructure).'&created='.$created);

	});
?>
