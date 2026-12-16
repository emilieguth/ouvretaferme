<?php
new \structure\StructurePage()
	->read('/ferme/{id}/releves-de-prix/regions', function($data) {

		\structure\StructureLib::load($data, parameterName: 'id');

		$data->eStructure->validate('canManage', 'acceptQuotation');

		// L'écran n'est ouvert qu'à ceux qui l'ont demandé : son emplacement dans la
		// barre d'onglets n'est pas tranché, et une troisième entrée visible de tous
		// poserait la question avant qu'on ait la réponse.
		if(\quotation\QuotationSetting::hasRegionComparison($data->eUserOnline) === FALSE) {
			throw new \NotExpectedAction('regions');
		}

		$data->regions = TRUE;
		$data->cSector = \quotation\SectorLib::getByCommunity();
		$data->filters = \quotation\ResultLib::getFilters($_GET);

		// ⚠️ L'arrêté réellement posé, jamais getCurrentDate() qui rend une date
		// théorique inexistante si un cron a manqué. Même précaution qu'à `result`.
		$data->date = \quotation\ReferenceLib::getLastDate();

		$data->comparison = \quotation\RegionLib::getComparison(
			$data->date,
			$data->filters['type'],
			$data->filters['organic'],
			$data->filters['sector']
		);

		$data->view = GET('view', ['ranking', 'matrix'], 'ranking');

		throw new \ViewAction($data);

	})
	->read('/ferme/{id}/releves-de-prix/regions/{area}', function($data) {

		\structure\StructureLib::load($data, parameterName: 'id');

		$data->eStructure->validate('canManage', 'acceptQuotation');

		if(\quotation\QuotationSetting::hasRegionComparison($data->eUserOnline) === FALSE) {
			throw new \NotExpectedAction('regions');
		}

		$data->regions = TRUE;
		$data->cSector = \quotation\SectorLib::getByCommunity();
		$data->filters = \quotation\ResultLib::getFilters($_GET);
		$data->date = \quotation\ReferenceLib::getLastDate();

		$data->comparison = \quotation\RegionLib::getComparison(
			$data->date,
			$data->filters['type'],
			$data->filters['organic'],
			$data->filters['sector']
		);

		$data->area = GET('area');

		// ⚠️ Une région qui n'est pas comparée n'a pas de page : son écart n'existe pas,
		// et la page rendrait un tableau vide sans dire pourquoi. Le classement ne pose
		// le lien que sur les régions comparées ; c'est l'URL forgée qu'on garde ici.
		if(array_key_exists($data->area, $data->comparison['areas']) === FALSE) {
			throw new \NotExpectedAction('area');
		}

		// La zone comparée par défaut est la France : c'est la référence que la page
		// vient expliquer. Elle ne peut pas être la région elle-même.
		$data->second = GET('second', '?string') ?? \quotation\QuotationSetting::COUNTRY_SPLIT;

		if($data->second === $data->area) {
			$data->second = \quotation\QuotationSetting::COUNTRY_SPLIT;
		}

		$data->duel = \quotation\RegionLib::getDuel($data->comparison, $data->area, $data->second);

		throw new \ViewAction($data);

	});
?>
