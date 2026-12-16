<?php
/**
 * Le document de la demande de remboursement de crédit de TVA, rendu pour Puppeteer (RefundLib::generatePdf()).
 */
new Page()
	->remote('refund', 'accounting', function($data) {

		$data->eStructure = \structure\StructureLib::getById(GET('structure'));
		\structure\StructureLib::connectDatabase($data->eStructure);

		$data->eDeclaration = \vat\DeclarationLib::getById(GET('id'));

		if($data->eDeclaration->acceptDownloadRefund() === FALSE) {
			throw new NotExistsAction();
		}

		// La demande se fait sous l'identité de la personne qui a constitué le crédit, celle de l'exercice de la déclaration
		$data->eStructureDeclarant = \financialYear\FinancialYearLib::getDeclarant($data->eStructure, $data->eDeclaration['financialYear']);

		throw new ViewAction($data);

	})
;
?>
