<?php
/**
 * Le PDF du résultat de l'activité annexe, rendu par Puppeteer depuis `overview\PdfLib::generateDocument()`.
 * La route relit les deux questions de la page, la population et le rangement, sur l'exercice que la clé
 * distante connecte : sans elles, aucun document n'existe.
 */
new Page(function($data) {
	\structure\StructureLib::load($data);
})
	->remote('index', 'accounting', function($data) {

		$data->eFinancialYear = $data->eStructure['eFinancialYear'];

		// L'en-tête du PDF lit la raison sociale, le SIRET et le logo, comme au livre-journal des recettes
		$data->eStructure = \structure\StructureLib::getById(GET('structure'));

		if($data->eFinancialYear->acceptAncillaryResult() === FALSE) {
			throw new NotExistsAction();
		}

		$data->result = \overview\AncillaryResultLib::getResult($data->eFinancialYear);

		if($data->result['hasContent'] === FALSE) {
			throw new NotExistsAction();
		}

		$data->eStructureIdentity = \financialYear\FinancialYearLib::getIdentity($data->eStructure, $data->eFinancialYear);

		throw new ViewAction($data);

	});
?>
