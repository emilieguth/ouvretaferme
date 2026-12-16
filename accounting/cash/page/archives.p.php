<?php
new Page(function($data) {
		\structure\StructureLib::load($data, accounting: TRUE);
	})
	->get('index', function($data) {

		\structure\Structure::validateConnected('canManageAccounting');

		$data->cArchive = \cash\ArchiveLib::getList();

		throw new ViewAction($data);

	});

new \cash\ArchivePage(function($data) {
		\structure\StructureLib::load($data, accounting: TRUE);
		$data->eStructure->validate('canObserveAccounting');
	})
	->create()
	->doCreate(fn($data) => throw new RedirectAction(\structure\StructureUi::urlConnected('/cash/archives').'&success=cash\\Archive::created'))
	->read('get', function($data) {

		$integrity = \cash\ArchiveLib::getIntegrity($data->e);

		// Une archive non signée date d'avant la signature des archives et n'est plus restituée
		if($integrity === \securing\Signature::UNSIGNED) {
			throw new NotExistsAction();
		}

		\cash\ArchiveLib::logIntegrity($data->e, $integrity);

		$file = \cash\ArchiveLib::buildZip($data->e, new \cash\ArchiveUi()->getNotice($data->e, $integrity));

		// HttpRoute ouvre un tampon de sortie sans borne : readfile() y accumulerait toute l'archive.
		while(ob_get_level() > 0) {
			ob_end_clean();
		}

		header('Content-Type: application/zip');
		header('Content-Length: '.filesize($file));
		header('Content-Disposition: '.Action::getContentDisposition(new \cash\ArchiveUi()->getArchiveName($data->e)));

		readfile($file);

		throw new VoidAction();

	});
?>
