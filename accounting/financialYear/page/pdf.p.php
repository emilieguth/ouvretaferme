<?php
namespace financialYear;

new \financialYear\FinancialYearPage(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE, summary: TRUE);

	$data->eStructure->validate('canAnalyzeAccounting');

	if($data->eStructure->usesAccounting() === FALSE) {
		throw new \RedirectAction('/comptabilite/parametrer?structure='.$data->eStructure['id']);
	}

})
	->post('check', function($data) {

		if(DocumentLib::countWaiting($data->eStructure['eFinancialYear']) === 0) {
			throw new \ReloadAction();
		} else {
			throw new \VoidAction();
		}

	})
	->read('download', function($data) {

		$type = GET('type');
		if($data->e->empty() or Document::isType($type) === FALSE) {
			throw new \NotExistsAction();
		}

		if(
			DocumentLib::acceptType($data->e, $type) === FALSE or
			DocumentLib::hasContent($data->e, $type) === FALSE
		) {
			throw new \NotExistsAction();
		}

		if(in_array($type, [DocumentLib::OPENING, DocumentLib::OPENING_DETAILED])) {

			$data->eFinancialYearPrevious = \financialYear\FinancialYearLib::getPreviousFinancialYear($data->e);
			$hasPrevious = $data->eFinancialYearPrevious->notEmpty();
			$eDocument = DocumentLib::getDocument($data->e, $type);
			$hasContent = ($hasPrevious and $data->e->hasOpeningBalance() and in_array($type, [DocumentLib::OPENING, DocumentLib::OPENING_DETAILED]) and $eDocument->notEmpty() and $eDocument['generation'] === Document::SUCCESS);

		} else {

			$hasContent = FALSE;

		}

		$content = NULL;

		if($data->e->isClosed() and $hasContent) {
			$content = DocumentLib::getContent($data->e, $type);
		}

		// Génération du document à la volée, y compris quand le fichier enregistré manque sur le disque
		$content ??= \overview\PdfLib::generateDocument($data->eStructure, $data->e, $type);

		if($content === NULL) {
			throw new \VoidAction();
		}

		$filename = new \financialYear\PdfUi()->getFilename($data->e, $type);

		throw new \PdfAction($content, $filename);

	})
;
new \Page(function($data) {
	\structure\StructureLib::load($data, accounting: TRUE, summary: TRUE);
})
	->remote('attestation', 'accounting', function($data) {

		// `FecUi::getAttestation()` ne rend alors rien : la route refuse, plutôt que de laisser imprimer une page blanche.
		if(FinancialYearSetting::hasFecAttestation() === FALSE) {
			throw new \NotExistsAction();
		}

		$data->eStructureIdentity = FinancialYearLib::getIdentity($data->eStructure, $data->eStructure['eFinancialYear']);

		throw new \ViewAction($data);

	})
;

