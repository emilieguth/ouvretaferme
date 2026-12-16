<?php
// Les widgets qu'une AMAP pose sur son site internet, ouverts depuis le menu de gestion du site.
new \website\WebsitePage(fn($data) => \structure\StructureLib::load($data))
	->read('producers', function($data) {

		$data->widget = \amap\WidgetLib::getProducers($data->e, limit: \amap\WidgetLib::PREVIEW);

		throw new ViewAction($data);

	}, validate: ['canWrite'])
	->read('distributions', function($data) {

		$data->widget = \amap\WidgetLib::getDistributions($data->e, limit: \amap\WidgetLib::PREVIEW);

		throw new ViewAction($data);

	}, validate: ['canWrite'])
	->read('membership', function($data) {

		$data->membership = \amap\WidgetLib::hasMembership($data->e);
		$data->widget = \amap\WidgetLib::getMembership($data->e);

		throw new ViewAction($data);

	}, validate: ['canWrite']);
?>
