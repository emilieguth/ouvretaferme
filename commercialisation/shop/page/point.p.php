<?php
new Page()
	->get('manage', function($data) {

		$data->eStructure = \structure\StructureLib::getById(GET('structure'))->validate('canManage');

		$data->ccPoint = \shop\PointLib::getByStructure($data->eStructure);
		// Les distributions d'une AMAP passent par une boutique que le bureau ne voit jamais : compter les
		// boutiques qui emploient un point n'y a pas de sens.
		$data->pointsUsed = $data->eStructure->isAmap() ? [] : \shop\PointLib::getUsedByStructure($data->eStructure);

		// Le compte se pose ici, jamais depuis l'UI : un appel de Lib dans un `.u.php` est une requête
		// déguisée. Les points d'une structure se comptent sur les doigts, un par AMAP en pratique.
		$isAmap = $data->eStructure->isAmap();

		// Le point par défaut d'une AMAP, et celui qui le remplacerait s'il était supprimé : le premier
		// créé des autres (`ConfigurationLib::getPointDefault()`), que la confirmation nomme.
		$ePointDefault = new \shop\Point();
		$ePointDefaultNext = new \shop\Point();

		if($isAmap and $data->ccPoint->offsetExists(\shop\Point::PLACE)) {

			$eConfiguration = \amap\ConfigurationLib::readByStructure($data->eStructure);
			$cPointPlace = $data->ccPoint[\shop\Point::PLACE];

			$ePointDefault = \amap\ConfigurationLib::getPointDefault($eConfiguration, $cPointPlace);
			$ePointDefaultNext = \amap\ConfigurationLib::getPointDefault($eConfiguration, $cPointPlace->find(fn(\shop\Point $ePoint) => $ePoint->is($ePointDefault) === FALSE));

		}

		$data->ccPoint->map(function(\shop\Point $ePoint) use ($isAmap, $ePointDefault, $ePointDefaultNext) {
			$ePoint['upcomingDistributions'] = $isAmap ? \amap\DistributionLib::countUpcomingByPoint($ePoint) : 0;
			$ePoint['isDefault'] = $ePoint->is($ePointDefault);
			$ePoint['ePointDefaultNext'] = $ePoint['isDefault'] ? $ePointDefaultNext : new \shop\Point();
		}, depth: 2);

		throw new DynamicAction($data);

	});

new shop\PointPage()
	->getCreateElement(function($data) {

		$data->eStructure = \structure\StructureLib::getById(INPUT('structure'))->validate();

		// Le droit se juge sur l'élément rendu, après : seul qui lit la structure en déclenche la migration
		\structure\StructureLib::connectDatabase($data->eStructure, migrate: $data->eStructure->canRead());

		$type = \shop\Point::INPUT('type', 'type', fn() => throw new NotExpectedAction());
		$mode = \shop\Point::INPUT('mode', '?mode', fn() => throw new NotExpectedAction());

		return new \shop\Point([
			'structure' => $data->eStructure,
			'type' => $type,
			'mode' => $mode,
			'slotStart' => NULL,
			'slotEnd' => NULL
		]);

	})
	->create()
	->doCreate(function($data) {

		if($data->e['structure']->isAmap()) {
			throw new ReloadAction('shop', 'Point::'.$data->e['type'].'.createdAmap');
		}

		throw new ReloadAction('shop', 'Point::'.$data->e['type'].'.created');

	});

new shop\PointPage(fn($data) => \structure\StructureLib::connectByIds(\shop\Point::model(), [INPUT('id')]))
	->applyElement(function($data, \shop\Point $e) {
		$e['structure'] = \structure\StructureLib::getById($e['structure']['id']);
		$e['hasCardPartner'] = \shop\ShopLib::hasCardPartner($e['structure']);
	})
	->update()
	->doUpdate(function($data) {
		throw new ReloadAction('shop', 'Point::'.$data->e['type'].'.updated');
	})
	->doDelete(function($data) {
		throw new ReloadAction('shop', 'Point::'.$data->e['type'].'.deleted');
	});
?>
