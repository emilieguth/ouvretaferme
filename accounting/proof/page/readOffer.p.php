<?php
// Le panneau qu'ouvre le cachet d'un justificatif non lu quand l'offre ne donne pas la lecture (AP-5, offre-verrou) : ce que la lecture aurait rempli, sur un exemple, puis l'offre. Il ne lit le justificatif de personne, ce serait l'appel facturé que la porte ferme.
new Page(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canProof');

})
	->get('index', function($data) {

		// L'offre prise entre-temps, le cachet n'a plus rien à ouvrir
		if($data->eStructure->acceptFeature(\structure\Structure::FEATURE_PROOF_READ)) {
			throw new RedirectAction(\structure\StructureUi::urlProofs());
		}

		$data->page = \structure\StructureLib::getClosedPage($data->eStructure, 'proofRead');

		throw new ViewAction($data);

	});
?>
