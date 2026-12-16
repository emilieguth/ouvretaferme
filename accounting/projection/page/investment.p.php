<?php
/**
 * L'élément porte les réglages de son prévisionnel, qu'il soit neuf ou enregistré : les taux de la zone, la TVA
 * et les mois de la période y sont lus par la liste des propriétés, la vérification du taux et le panneau, qui
 * ne lisent rien d'autre. Chaque action les prépare donc avant de construire (`ProjectionLib::prepareSettings()`).
 *
 * Un investissement n'est ni un réglage ni une source : une action répond sur les réglages qu'elle a préparés
 * avant d'écrire, et il ne reste qu'à lire les sources et à calculer. La ligne des dotations rappelle qu'aucun
 * investissement n'en ajoute : sa note paraît avec le premier et part avec le dernier, et la réponse ne la
 * redessine qu'alors (`eProjectionLineDepreciation`, vide sinon, comme quand le plan n'a pas de dotations).
 */
new \projection\ProjectionInvestmentPage(function($data) {

	\projection\ProjectionLib::load($data);

	$data->eStructure->validate('canManage');

})
	->getCreateElement(function($data) {

		$startDate = \projection\ProjectionLib::findPeriodStart($data->periods, INPUT('start')) ?? throw new NotExpectedAction('Unknown period');

		$data->eProjection = \projection\ProjectionLib::getByStartDate($startDate);
		\projection\ProjectionLib::prepareSettings($data->eStructure, $data->eProjection);

		return \projection\ProjectionInvestmentLib::getNew($data->eProjection);

	})
	->applyElement(function($data, \projection\ProjectionInvestment $e) {

		$e['projection'] = \projection\ProjectionLib::getById($e['projection']['id']);
		\projection\ProjectionLib::prepareSettings($data->eStructure, $e['projection']);

	})
	->create(function($data) {

		$data->e['projection']['monthly'] = GET('monthly', ['result', 'treasury']);

		throw new ViewAction($data);

	})
	->doCreate(function($data) {

		// `create()` pose sur l'investissement le prévisionnel relu sous verrou, né s'il le fallait
		\projection\ProjectionLib::prepareFrom($data->e['projection'], $data->eProjection);

		$data->eProjection = $data->e['projection'];
		\projection\ProjectionLib::prepareSources($data->eStructure, $data->eProjection);
		\projection\ProjectionLib::prepareCalculation($data->eProjection);
		$data->eProjection['canUpdate'] = $data->eProjection->assertUpdate();
		$data->eProjection['selectedGroup'] = \projection\ProjectionSetting::INVESTMENT;
		$data->eProjection['monthly'] = POST('monthly', ['result', 'treasury']);
		$data->eProjectionLineDepreciation = ($data->eProjection['cProjectionInvestment']->count() === 1) ? \projection\ProjectionLib::getProjectionLine($data->eProjection, \projection\ProjectionLine::DEPRECIATION) : new \projection\ProjectionLine();
		$data->success = 'ProjectionInvestment::created';

		throw new ViewAction($data);

	})
	->update(function($data) {

		$data->e['projection']['monthly'] = GET('monthly', ['result', 'treasury']);

		throw new ViewAction($data);

	})
	->doUpdate(function($data) {

		$data->eProjection = $data->e['projection'];
		\projection\ProjectionLib::prepareSources($data->eStructure, $data->eProjection);
		\projection\ProjectionLib::prepareCalculation($data->eProjection);
		$data->eProjection['canUpdate'] = $data->eProjection->assertUpdate();
		$data->eProjection['selectedGroup'] = \projection\ProjectionSetting::INVESTMENT;
		$data->eProjection['monthly'] = POST('monthly', ['result', 'treasury']);
		$data->eProjectionLineDepreciation = new \projection\ProjectionLine();
		$data->success = 'ProjectionInvestment::updated';

		throw new ViewAction($data, ':doCreate');

	})
	->doDelete(function($data) {

		$data->eProjection = $data->e['projection'];
		\projection\ProjectionLib::prepareSources($data->eStructure, $data->eProjection);
		\projection\ProjectionLib::prepareCalculation($data->eProjection);
		$data->eProjection['canUpdate'] = $data->eProjection->assertUpdate();
		$data->eProjection['selectedGroup'] = \projection\ProjectionSetting::INVESTMENT;
		$data->eProjection['monthly'] = POST('monthly', ['result', 'treasury']);
		$data->eProjectionLineDepreciation = $data->eProjection['cProjectionInvestment']->empty() ? \projection\ProjectionLib::getProjectionLine($data->eProjection, \projection\ProjectionLine::DEPRECIATION) : new \projection\ProjectionLine();
		$data->success = 'ProjectionInvestment::deleted';

		throw new ViewAction($data, ':doCreate');

	});
?>
