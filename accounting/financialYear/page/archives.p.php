<?php
new Page(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE, summary: TRUE);

	$data->eStructure->validate('canAnalyzeAccounting');

	if($data->eStructure->usesAccounting() === FALSE) {
		throw new RedirectAction('/comptabilite/parametrer?structure='.$data->eStructure['id']);
	}

})
	->get('index', function($data) {

		$data->cArchive = \financialYear\ArchiveLib::getByFinancialYear($data->eStructure['eFinancialYear']);

		throw new ViewAction($data);

	})
;

new \financialYear\ArchivePage(function($data) {
	\structure\StructureLib::load($data, accounting: TRUE);
})
	->create()
	->doCreate(fn($data) => throw new RedirectAction(\structure\StructureUi::urlConnected('/financialYear/archives').'&success=financialYear\\Archive::created'))
;

new \financialYear\ArchiveDocumentPage(function($data) {
	\structure\StructureLib::load($data, accounting: TRUE, summary: TRUE);
	$data->eStructure->validate('canAnalyzeAccounting');
})
	->read('get', function($data) {

		throw new DataAction($data->e['csv'], Action::CSV, 'archive-'.$data->e['type'].'-'.$data->e['archive']['id'].'.csv');

	});
