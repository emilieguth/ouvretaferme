<?php
/**
 * L'adresse de dépôt par e-mail tant que la personne n'a pas accepté les dernières CGU et CGV : un e-mail qui y
 * arrive part à la lecture sans passer par aucun écran, le « J'accepte » qui précède la copie de l'adresse en
 * tient lieu (`company\ProofAddressUi::accept()`). La page se borne à ceux qui voient l'adresse, la page des
 * justificatifs (`canProof()`) ou « Mes justificatifs » (`canDepositProof()`).
 */
new Page(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	if(
		$data->eStructure->canProof() === FALSE and
		$data->eStructure->canDepositProof() === FALSE
	) {
		throw new NotAllowedAction();
	}

	if(\company\ProofAddressLib::acceptStructure($data->eStructure) === FALSE) {
		throw new NotExistsAction();
	}

	$data->eProofAddress = \company\ProofAddressLib::getCurrent($data->eStructure);

	if($data->eProofAddress->empty()) {
		throw new NotExistsAction();
	}

})
	->get('accept', function($data) {

		throw new ViewAction($data);

	})
	/**
	 * L'adresse est déjà copiée au clic : l'action accepte, puis remplace les entrées qui ouvraient le panneau
	 * par celles qui copient, l'acceptation n'ayant plus à précéder la copie.
	 */
	->post('doAccept', function($data) {

		\user\TosLib::acceptOnFeature(\user\ConnectionLib::getOnline(), \user\Tos::PROOF_EMAIL);

		\company\ProofAddressLib::fillTosFeature($data->eStructure, $data->eProofAddress);

		throw new ViewAction($data);

	});
?>
