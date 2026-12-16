<?php
new \external\FilePage(function($data) {

	\structure\StructureLib::load($data);

	$data->eStructure->validate('canSelling');

	// Une structure sans l'offre lit l'écran fermé de l'abonnement, comme sur la fiche du document (`document.p.php`)
	\structure\StructureLib::validateSoftware($data, 'external');

	$data->eStructure->validate(fn(\structure\Structure $eStructure) => \external\ExternalSetting::acceptStructure($eStructure));

})
	// Le contenu se lit à part par `FileLib::getContent()` : la sélection ne charge que ce qui décide de l'accès
	->getElement(fn($data) => \external\FileLib::getById(GET('id'), ['id', 'type', 'hash', 'document' => ['status', 'type']]))
	/**
	 * La photo, montrée dans le navigateur. Le type vient de la photo, et `nosniff` interdit au
	 * navigateur d'en deviner un autre sur le contenu : un PDF fabriqué pour ressembler à du HTML ne
	 * s'exécuterait pas sous l'adresse du site. Le cadriciel n'a pas d'API d'en-têtes, d'où `header()`.
	 */
	->read('content', function($data) {

		$content = \external\FileLib::getContent($data->e) ?? throw new NotExistsAction('File content');

		header('X-Content-Type-Options: nosniff');

		throw new DataAction($content, \external\FileLib::getMime($data->e));

	}, validate: ['canRead', 'acceptContent']);
?>
