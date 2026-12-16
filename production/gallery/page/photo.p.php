<?php
new \gallery\PhotoPage(fn($data) => \structure\StructureLib::load($data))
	->getElement(fn($data) => \gallery\PhotoLib::getById(INPUT('id', 'int'))->validateProperty('structure', $data->eStructure))
	->update(fn($data) => throw new ViewAction($data))
	->doUpdate(function($data) {
		throw new BackAction();
	})
	->doDelete(fn($data) => throw new ViewAction($data));


new \gallery\PhotoPage(function($data) {

		// L'envoi entre par la structure qu'il désigne ; un itinéraire se lit dans sa base
		\structure\StructureLib::load($data);

		$data->hash = INPUT('hash');

		if(\gallery\PhotoLib::canCreate($data->hash) === FALSE) {
			throw new NotExpectedAction('Hash '.$data->hash);
		}

	})
	->getCreateElement(function($data) {
		return new \gallery\Photo([
			'hash' => $data->hash
		]);
	})
	->doCreate(function($data) {
		throw new ViewAction($data);
	});
?>