<?php
/**
 * La page des ventes à importer (planche 7bis, décidée le 2026-11-16) : les documents déposés qui attendent leur import,
 * et, pour une structure sans l'offre qui ouvre l'import, la même page verrouillée sous l'affiche de l'offre.
 */
new Page(function($data) {

	\structure\StructureLib::load($data);

	$data->eStructure->validate('canSelling', fn(\structure\Structure $eStructure) => \external\ExternalSetting::isEnabled($eStructure));

})
	->get('/@/ventes-a-importer', function($data) {

		$data->locked = (\external\ExternalSetting::acceptStructure($data->eStructure) === FALSE);

		$data->depositedFrom = NULL;

		if($data->locked) {
			$data->cDocument = new Collection();
			$data->preview = \external\PreviewLib::get($data->eStructure);
			$data->page = \structure\StructureLib::getClosedPage($data->eStructure, 'external');
		} else {
			$data->cDocument = \external\DocumentLib::getWaiting($data->eStructure);
			$data->depositedFrom = $data->cDocument->empty() ? NULL : min($data->cDocument->getColumn('createdAt'));
		}

		throw new ViewAction($data);

	});
?>
