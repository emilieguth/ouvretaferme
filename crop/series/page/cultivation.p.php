<?php
new \series\CultivationPage(fn($data) => \structure\StructureLib::load($data))
	->getElement(fn($data) => \series\CultivationLib::getById(INPUT('id', 'int'))->validateProperty('structure', $data->eStructure))
	->applyElement(function($data, \series\Cultivation $e) {

		$e->validate('canWrite');

	})
	->quick(['yieldExpected', 'seedlingSeeds'], action: function($data) {

		// Saisi dans le panneau des séries du prévisionnel, le rendement change aussi la ligne de l'espèce et la tête de
		// l'écran derrière le panneau, que seul qui lit le prévisionnel reçoit
		if(POST('origin') === 'forecast' and $data->eStructure->canAnalyzeProduction()) {

			$data->season = $data->e['season'];
			$data->cPlant = new Collection([$data->e['plant']['id'] => $data->e['plant']]);
			[$data->ccForecast, $data->month, $data->monthTotals] = \plant\ForecastLib::getRefresh($data->eStructure, $data->season);

			throw new ViewAction($data, 'plant/forecast:doQuick');

		}

		// Saisi dans le mode « Modifier » de Séries, le rendement redessine sur place la ligne de la culture
		if(POST('origin') === 'plan' and $data->eStructure->canProduction()) {

			$data->cCultivation = \series\CultivationLib::getForAreaRows($data->eStructure, $data->e['series']);

			// Les barres de la ligne se redessinent sur l'axe de trente-six mois de Séries
			\series\PlaceUi::setContinuous(TRUE);

			throw new ViewAction($data, 'series/index:planQuick');

		}

		throw new ReloadLayerAction();

	})
	->write('doUpdateHarvestPeriod', function($data) {

		$fw = new FailWatch();

		\series\CultivationLib::updateHarvestPeriodExpected($data->e, POST('first', 'int'), POST('last', 'int'));

		$fw->validate();

		throw new ReloadAction();

	})
	->read('harvest', function($data) {

		$data->cTask = \series\TaskLib::getHarvestedByCultivation($data->e);
		\series\CultivationLib::fillSliceStats($data->e);

		throw new ViewAction($data);

	});
?>
