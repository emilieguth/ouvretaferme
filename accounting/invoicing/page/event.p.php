<?php
new \invoicing\EventPage(function($data) {

	\structure\StructureLib::load($data);

	$data->eStructure->validate('canObserveAccounting');

})
	->read('downloadAttachment', function($data) {

		$content = \invoicing\EventLib::getAttachmentContent($data->e);

		if($content === NULL) {
			throw new NotExistsAction();
		}

		throw new DataAction($content, \media\MediaUi::getMimeType($data->e['attachmentHash']), $data->e['attachmentFilename'] ?? 'attachment');

	}, addValidate: ['acceptDownloadAttachment']);
