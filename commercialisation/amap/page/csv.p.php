<?php
/**
 * Les exports de données d'une AMAP. La garde est celle de tous les exports CSV du dépôt,
 * `canPersonalData`, et `isAmap` ferme la route aux structures productrices, qui gardent l'export des
 * clients de `selling`.
 */
new \structure\StructurePage()
	->applyElement(fn($data, \structure\Structure $e) => \structure\StructureLib::connectDatabase($e, migrate: $e->canRead()))
	->read('exportCustomers', function($data) {

		$eConfiguration = $data->e->conf(\amap\Configuration::class);

		$membership = $eConfiguration->hasFeature('membership');
		$fields = \amap\CsvLib::getExportCustomersFields($eConfiguration);

		$cCustomer = \amap\CsvLib::getExportCustomers($data->e, $membership, $fields);
		$columns = \amap\CsvLib::getExportCustomersColumns($membership, $fields);

		throw new CsvAction(new \amap\CsvUi()->getExportCustomers($cCustomer, $columns), 'adherents.csv');

	}, validate: ['canPersonalData', 'isAmap'])
	->read('exportBalance', function($data) {

		$membership = $data->e->conf(\amap\Configuration::class)->hasFeature('membership');

		$cCustomer = \amap\CsvLib::getExportBalance($data->e, $membership);

		throw new CsvAction(new \amap\CsvUi()->getExportBalance($cCustomer, $membership), 'bilan-adherents.csv');

	}, validate: ['canPersonalData', 'isAmap'])
	->read('exportDeliveries', function($data) {

		$month = GET('month', fn($value) => \Filter::check('month', $value), \Clock::month());

		$cDistribution = \amap\CsvLib::getExportDeliveries($data->e, $month);

		throw new CsvAction(new \amap\CsvUi()->getExportDeliveries($cDistribution), 'livraisons-'.$month.'.csv');

	}, validate: ['canPersonalData', 'isAmap'])
	// Le panneau propose l'année du bilan (`BalanceLib::getPeriodDefault()`), que le bureau change à sa
	// guise : le bilan se demande sur une période libre.
	->read('period', function($data) {

		[$data->startAt, $data->endAt] = \amap\BalanceLib::getPeriodDefault();

		throw new ViewAction($data);

	}, validate: ['canPersonalData', 'isAmap'])
	->read('exportPeriod', function($data) {

		if(get_exists('startAt') or get_exists('endAt')) {
			$startAt = GET('startAt');
			$endAt = GET('endAt');
		} else {
			[$startAt, $endAt] = \amap\BalanceLib::getPeriodDefault();
		}

		$fw = new FailWatch();

		\amap\BalanceLib::checkPeriod($startAt, $endAt);

		$fw->validate();

		throw new CsvAction(new \amap\CsvUi()->getExportPeriod(\amap\BalanceLib::getByPeriod($data->e, $startAt, $endAt)), 'bilan-'.$startAt.'-'.$endAt.'.csv');

	}, validate: ['canPersonalData', 'isAmap']);
?>
