<?php
new Page(function($data) {

	\projection\ProjectionLib::load($data);

	$data->eStructure->validate('canManage');

})
	->get('/@/previsionnel-financier', function($data) {

		$data->hasDashboard = \dashboard\DashboardSetting::isEnabled($data->eStructure);

		$startDate = \projection\ProjectionLib::getPeriodStart($data->periods, GET('start'));

		$data->eProjection = \projection\ProjectionLib::getByStartDate($startDate);
		$data->eProjection->validate('canRead');

		\projection\ProjectionLib::prepareSettings($data->eStructure, $data->eProjection);

		// Sans réponse, rien ne se calcule : la question vient seule, avant le prévisionnel
		if($data->eProjection['hasVat'] === NULL) {

			$data->eConfiguration = $data->eStructure->conf();
			$data->hasVatConfigured = ($data->eConfiguration['hasVat'] !== NULL);

			throw new ViewAction($data, ':hasVat');

		}

		\projection\ProjectionLib::prepareSources($data->eStructure, $data->eProjection);
		\projection\ProjectionLib::prepareCalculation($data->eProjection);
		$data->eProjection['canUpdate'] = $data->eProjection->assertUpdate();
		$data->eProjection['selectedGroup'] = \projection\ProjectionLib::getSelectedGroup($data->eProjection, GET('group', \projection\ProjectionSetting::SETTINGS_GROUPS));
		$data->eProjection['monthly'] = GET('monthly', ['result', 'treasury']);

		throw new ViewAction($data);

	})
	->post('doUpdateLine', function($data) {

		$startDate = \projection\ProjectionLib::findPeriodStart($data->periods, POST('start')) ?? throw new NotExpectedAction('Unknown period');

		$data->eProjection = \projection\ProjectionLib::getByStartDate($startDate);
		$data->eProjection->validate('canWrite', 'acceptUpdate');

		\projection\ProjectionLib::prepare($data->eStructure, $data->eProjection);

		$line = POST('line', array_keys(\projection\ProjectionSetting::LINES + \projection\ProjectionSetting::TREASURY_LINES));

		$eProjectionLine = \projection\ProjectionLib::getProjectionLine($data->eProjection, $line);

		if($eProjectionLine->empty()) {
			throw new NotExpectedAction('Line not shown');
		}

		// Les douze mois partent ensemble avec la note, chacun construit sur sa ligne de mois (R10)
		if(POST('mode') === 'months') {

			// Un solde se lit à une date, l'écran ne lui propose pas de mois
			if($eProjectionLine['split']['type'] === 'stock') {
				throw new NotExpectedAction('Balance has no months');
			}

			$fw = new FailWatch();

			$eProjectionLine->build(['comment'], $_POST);

			$cProjectionLineMonth = new Collection();

			foreach(array_keys($data->eProjection['months']) as $position) {

				$month = $position + 1;

				$eProjectionLineMonth = new \projection\ProjectionLine(['month' => $month]);
				$eProjectionLineMonth->buildIndex(['amount'], $_POST, $month);

				$cProjectionLineMonth[$month] = $eProjectionLineMonth;

			}

			$fw->validate();

			\projection\ProjectionLineLib::saveMonths($eProjectionLine, $cProjectionLineMonth);

			$isResultChanged = TRUE;

		} else {

			// Un changement de source, de découpage ou de taux ne poste que lui, une saisie son montant ou son évolution
			// avec sa note. Sur une ligne calculée, une case sans montant ni évolution n'enregistre que la note :
			// une note écrite, ou la note effacée d'une ligne qui en portait une. Sur une ligne saisie, la même
			// case se refuse : on en sort par « Revenir au calcul », qui garde la note
			if(post_exists('source')) {
				$properties = ['source'];
			} else if(post_exists('isSplitEqual')) {
				$properties = ['isSplitEqual'];
			} else if(post_exists('vatRate')) {

				// Un taux ne joue que sur une ligne en banque d'une CA3 ou d'une CA12A calculée, les seules où l'écran le propose
				if($eProjectionLine['vatRateComputed'] === NULL) {
					throw new NotExpectedAction('Rate not shown');
				}

				$properties = ['vatRate'];

			} else if($eProjectionLine['isEntered'] === FALSE and POST('amount') === '' and POST('variationPercent') === '' and (POST('comment') !== '' or $eProjectionLine['comment'] !== NULL)) {
				$properties = ['comment'];
			} else {
				$properties = ['amount', 'variationPercent', 'comment'];
			}

			$fw = new FailWatch();

			$eProjectionLine->build($properties, $_POST);

			$fw->validate();

			\projection\ProjectionLib::prepareLine($data->eProjection, $eProjectionLine, $eProjectionLine['sources']);
			\projection\ProjectionLineLib::save($eProjectionLine, $properties);

			// Le taux ne change que la TVA, donc la trésorerie : le résultat reste hors taxes
			$isResultChanged = ($properties !== ['vatRate']);

		}

		// `save()` et `saveMonths()` posent sur la ligne le prévisionnel relu sous verrou, né s'il le fallait, ou lui laissent celui qu'on a préparé quand elles n'écrivent rien
		\projection\ProjectionLib::prepareFrom($eProjectionLine['projection'], $data->eProjection);
		\projection\ProjectionLib::prepareCalculation($eProjectionLine['projection']);

		$data->eProjection = $eProjectionLine['projection'];
		$data->eProjectionLine = \projection\ProjectionLib::getProjectionLine($data->eProjection, $eProjectionLine['line']);
		$data->eProjection['canUpdate'] = $data->eProjection->assertUpdate();
		// Le poste de la ligne est celui que Paramétrage montre : l'icône du mois y ramène
		$data->eProjection['selectedGroup'] = $eProjectionLine['group'];
		$data->eProjection['monthly'] = POST('monthly', ['result', 'treasury']);
		$data->isResultChanged = $isResultChanged;

		throw new ViewAction($data);

	})
	->post('doResetLine', function($data) {

		$startDate = \projection\ProjectionLib::findPeriodStart($data->periods, POST('start')) ?? throw new NotExpectedAction('Unknown period');

		$data->eProjection = \projection\ProjectionLib::getByStartDate($startDate);
		$data->eProjection->validate('canWrite', 'acceptUpdate');

		\projection\ProjectionLib::prepare($data->eStructure, $data->eProjection);

		$line = POST('line', array_keys(\projection\ProjectionSetting::LINES + \projection\ProjectionSetting::TREASURY_LINES));

		$eProjectionLine = \projection\ProjectionLib::getProjectionLine($data->eProjection, $line);

		// La réponse redessine la ligne : une ligne enregistrée que la période n'affiche plus ne se rétablit pas
		if($eProjectionLine->exists() === FALSE) {
			throw new NotExpectedAction('Line not entered');
		}

		\projection\ProjectionLineLib::reset($eProjectionLine);

		// Le retour au calcul n'écrit que la ligne et ses mois, qui ne sont ni un réglage ni une source, dans un prévisionnel qui existe déjà
		\projection\ProjectionLib::prepareCalculation($data->eProjection);

		$data->eProjectionLine = \projection\ProjectionLib::getProjectionLine($data->eProjection, $eProjectionLine['line']);
		$data->eProjection['canUpdate'] = $data->eProjection->assertUpdate();
		// Le poste de la ligne est celui que Paramétrage montre : l'icône du mois y ramène
		$data->eProjection['selectedGroup'] = $eProjectionLine['group'];
		$data->eProjection['monthly'] = POST('monthly', ['result', 'treasury']);

		$data->isResultChanged = TRUE;

		throw new ViewAction($data, ':doUpdateLine');

	})
	->post('doUpdateVat', function($data) {

		$properties = \projection\ProjectionLib::getPropertiesUpdate(POST('panel', \projection\ProjectionSetting::VAT_PANELS) ?? throw new NotExpectedAction('Unknown panel'));

		$eProjection = \projection\ProjectionLib::getByStartDate(\projection\ProjectionLib::findPeriodStart($data->periods, POST('start')) ?? throw new NotExpectedAction('Unknown period'));
		$eProjection->validate('canWrite', 'acceptUpdate');

		// La garde, la vérification du régime et `updateVat()` ne lisent que les hypothèses de TVA, l'acompte calculé excepté
		\projection\ProjectionLib::prepareSettings($data->eStructure, $eProjection);

		if($eProjection['vat']['isShown'] === FALSE) {
			throw new NotExpectedAction('Vat not shown');
		}

		if(POST('panel') === 'deposit') {

			if($eProjection['vat']['cerfa'] !== \vat\Declaration::CA12A) {
				throw new NotExpectedAction('Deposit without CA12A');
			}

			// L'acompte calculé, auquel `updateVat()` compare la saisie, se tire de la TVA de la référence
			\projection\ProjectionLib::prepareSources($data->eStructure, $eProjection);

		}

		$fw = new FailWatch();

		$eProjection->build($properties, $_POST);

		$fw->validate();

		\projection\ProjectionLib::updateVat($eProjection, $properties);

		$isComputed = $eProjection['vat']['isComputed'];

		$data->eProjection = \projection\ProjectionLib::getByStartDate($eProjection['startDate']);

		if(POST('panel') === 'deposit') {
			\projection\ProjectionLib::prepareAfterDeposit($data->eStructure, $data->eProjection, $eProjection);
		} else {
			\projection\ProjectionLib::prepare($data->eStructure, $data->eProjection);
		}

		$data->eProjection['canUpdate'] = $data->eProjection->assertUpdate();
		$data->eProjection['selectedGroup'] = \projection\ProjectionSetting::VAT;
		$data->eProjection['monthly'] = POST('monthly', ['result', 'treasury']);
		// Une déclaration calculée qui devient une CA12, ou l'inverse, montre ou retire le taux de chaque ligne en banque du résultat
		$data->isVatComputedChanged = ($data->eProjection['vat']['isComputed'] !== $isComputed);
		// Le reste du résultat est hors taxes : la bascule ne redessine que les lignes où le taux paraît ou disparaît
		$data->cProjectionLineVatRate = $data->isVatComputedChanged ? \projection\ProjectionLib::getProjectionLinesWithVatRate($data->eProjection) : new Collection();

		throw new ViewAction($data, ':doResetVat');

	})
	->post('doResetVat', function($data) {

		$properties = \projection\ProjectionLib::getPropertiesUpdate(POST('panel', \projection\ProjectionSetting::VAT_PANELS) ?? throw new NotExpectedAction('Unknown panel'));

		$eProjection = \projection\ProjectionLib::getByStartDate(\projection\ProjectionLib::findPeriodStart($data->periods, POST('start')) ?? throw new NotExpectedAction('Unknown period'));
		$eProjection->validate('canWrite', 'acceptUpdate');

		// La garde ne lit que les hypothèses de TVA
		\projection\ProjectionLib::prepareSettings($data->eStructure, $eProjection);

		if($eProjection['vat']['isShown'] === FALSE) {
			throw new NotExpectedAction('Vat not shown');
		}

		if(POST('panel') === 'deposit' and $eProjection['vat']['cerfa'] !== \vat\Declaration::CA12A) {
			throw new NotExpectedAction('Deposit without CA12A');
		}

		\projection\ProjectionLib::resetVat($eProjection, $properties);

		$isComputed = $eProjection['vat']['isComputed'];

		$data->eProjection = \projection\ProjectionLib::getByStartDate($eProjection['startDate']);
		\projection\ProjectionLib::prepare($data->eStructure, $data->eProjection);
		$data->eProjection['canUpdate'] = $data->eProjection->assertUpdate();
		$data->eProjection['selectedGroup'] = \projection\ProjectionSetting::VAT;
		$data->eProjection['monthly'] = POST('monthly', ['result', 'treasury']);
		// Une déclaration calculée qui devient une CA12, ou l'inverse, montre ou retire le taux de chaque ligne en banque du résultat
		$data->isVatComputedChanged = ($data->eProjection['vat']['isComputed'] !== $isComputed);
		// Le reste du résultat est hors taxes : la bascule ne redessine que les lignes où le taux paraît ou disparaît
		$data->cProjectionLineVatRate = $data->isVatComputedChanged ? \projection\ProjectionLib::getProjectionLinesWithVatRate($data->eProjection) : new Collection();

		throw new ViewAction($data);

	});
?>
