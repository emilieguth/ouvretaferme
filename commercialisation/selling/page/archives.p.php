<?php
// Le contrôle d'intégrité ouvre la base de la structure, ce qui lit la structure entière : l'élément la charge avec lui
new \selling\ArchivePage()
	->getElement(function($data) {

		$select = \selling\Archive::getSelection();
		$select['structure'] = \structure\StructureElement::getSelection();

		return \selling\Archive::model()
			->select($select)
			->whereId(INPUT('id', '?int'))
			->get();

	})
	->getCreateElement(function($data) {

		return new \selling\Archive([
			'structure' => \structure\StructureLib::getById(INPUT('structure')),
		]);

	})
	->create()
	->doCreate(fn($data) => throw new RedirectAction(\structure\StructureUi::urlSellingSales($data->e['structure'], \structure\Member::ARCHIVES).'?success=selling\\Archive::created'))
	->read('get', function($data) {

		$integrity = \selling\ArchiveLib::getIntegrity($data->e);

		// Une archive non signée date d'avant la signature des archives et n'est plus restituée
		if($integrity === \securing\Signature::UNSIGNED) {
			throw new NotExistsAction();
		}

		\selling\ArchiveLib::logIntegrity($data->e, $integrity);

		$file = \selling\ArchiveLib::buildZip($data->e, new \selling\ArchiveUi()->getNotice($data->e, $integrity));

		// HttpRoute ouvre un tampon de sortie sans borne : readfile() y accumulerait toute l'archive.
		while(ob_get_level() > 0) {
			ob_end_clean();
		}

		header('Content-Type: application/zip');
		header('Content-Length: '.filesize($file));
		header('Content-Disposition: '.Action::getContentDisposition(new \selling\ArchiveUi()->getArchiveName($data->e)));

		readfile($file);

		throw new VoidAction();

	});
?>
