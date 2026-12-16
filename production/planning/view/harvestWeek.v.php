<?php
new AdaptativeView('harvestWeek', function($data, StructureTemplate $t) {

	$t->title = s("Récoltes de {value}", $data->eStructure['name']);
	$t->nav = 'planning';
	$t->canonical = \planning\HarvestWeekUi::url($data->eStructure, $data->week);

	$uiHarvestWeek = new \planning\HarvestWeekUi($data->time);

	$t->mainTitle = $uiHarvestWeek->getCalendar($data->eStructure, $data->week);

	echo '<div id="planning-board">';
		if($data->entry === \structure\Member::PLANT) {
			echo new \planning\HarvestPlantUi($data->time)->getList($data->eStructure, $data->week, $data->days, $data->rows, $data->eMember, $data->canHarvest, $data->canCreate, $data->canSales, $data->sales, $data->sold);
		} else {
			echo $uiHarvestWeek->get($data->eStructure, $data->week, $data->days, $data->cCultivation, $data->eMember, $data->canHarvest, $data->canCreate, $data->quick, $data->canSales, $data->sales, $data->outside, $data->sold);
		}
		if($data->canCreate) {
			echo $uiHarvestWeek->getBatch($data->eStructure, $data->week, $data->days);
		}
	echo '</div>';

	// Le pavé des « + », hors de la liste que les réponses remplacent : une seule feuille pour la page
	if($data->canHarvest) {
		echo new \planning\HarvestKeypadUi()->getSheet($data->eUserOnline);
	}

});

/**
 * La saisie détaillée du pavé (`HarvestKeypadUi`), qui remplace le tiroir et la feuille depuis le 2026-12-08, chargée
 * à l'ouverture, carte de la Semaine comprise, son pli fermé (`PlanningHarvestKeypad.load()`).
 */
new JsonView('open', function($data, AjaxTemplate $t) {

	$t->qs('#planning-harvest-keypad [data-keypad-detail]')->innerHtml(new \planning\HarvestEntryUi()->getKeypadDetail($data->eStructure, $data->eCultivation, $data->date, $data->days, $data->part, $data->units, $data->cUserTime, $data->eTaskStock, $data->eTaskMethods, $data->mode, $data->week, $data->eTaskChosen, $data->timeKept, $data->others, $data->deletable));

});

/**
 * La saisie détaillée du pavé de la ligne hors série (M-HorsSerie-2b), comme celle d'une série (`open`), ou d'une
 * espèce de l'écran par espèce.
 */
new JsonView('openOutside', function($data, AjaxTemplate $t) {

	$detail = $data->detail;

	if($data->species) {
		$t->qs('#planning-harvest-keypad [data-keypad-detail]')->innerHtml(new \planning\HarvestEntryUi()->getSpeciesKeypadDetail($data->eStructure, $data->date, $data->days, $detail['cUserTime'], $detail['eTaskStock'], $detail['eTaskMethods'], $data->distributions, $data->cCultivationReceiving));
		return;
	}

	$t->qs('#planning-harvest-keypad [data-keypad-detail]')->innerHtml(new \planning\HarvestEntryUi()->getOutsideKeypadDetail($data->eStructure, $data->date, $data->days, $detail['cUserTime'], $detail['eTaskStock'], $detail['eTaskMethods'], $data->mode, $data->week, $data->ePlant, $data->eTaskChosen, $detail['quantities'], $detail['timeKept'], $detail['deletable']));

});

/**
 * Le couple choisi dans « Récolter » (HM2), dans la saisie détaillée du pavé : les parts, le stock et l'unité suivent le
 * couple, la répartition seulement quand ce qu'elle offre change (`batchHarvestChoice`), et la saisie reste en place.
 * Une autre unité devient celle du pavé (`PlanningHarvestKeypad.changeUnits()`). Une seule série n'a ni parts ni
 * répartition à montrer.
 */
new JsonView('batchHarvestChoice', function($data, AjaxTemplate $t) {

	$form = new \util\FormUi(['columns' => 1]);
	$uiTaskBatch = new \planning\TaskBatchUi();
	$detail = '#planning-harvest-keypad [data-keypad-detail] ';

	$t->qs($detail.'[data-planning-batch-harvest]')->setAttribute('data-unit', $data->unit);
	$t->qs($detail.'[data-planning-harvest-stock="planning-batch-harvest-stock"]')->outerHtml(new \planning\HarvestEntryUi()->getStock($form, 'planning-batch-harvest-stock', $data->eTaskStock));

	if($data->quantityChanged) {
		$t->js()->eval('PlanningHarvestKeypad.changeUnits('.json_encode([$data->unit => \planning\HarvestEntryUi::getUnitField($data->unit)]).')');
	}

	if($data->linesShown) {

		if($data->distributionChanged) {
			$t->qs($detail.'[data-planning-batch-harvest-distribution]')->outerHtml($uiTaskBatch->getHarvestDistribution($form, FALSE, $data->distributions, $data->distribution));
		}

		$t->qs($detail.'.planning-batch-time-lines')->outerHtml($uiTaskBatch->getHarvestLines($form, $data->cTaskBatch, $data->distributions, $data->distribution, $data->unit, $data->timeShare, FALSE));

	}

});

new JsonView('stock', function($data, AjaxTemplate $t) {

	$t->qs('[data-planning-harvest-stock="'.$data->stockId.'"]')->outerHtml(new \planning\HarvestEntryUi()->getStock(new \util\FormUi(), $data->stockId, $data->eTaskStock));

});

new JsonView('query', function($data, AjaxTemplate $t) {

	$t->push('results', \planning\TaskQueryUi::getResults($data->query));

});

/**
 * Les lignes et les intertitres d'espèce que `HarvestWeekLib::getChange()` a retenus, dans l'ordre où ils
 * s'appliquent : les sorties, les intertitres et les lignes changés, puis les entrées dans l'ordre de la
 * liste, chacune après ce qui la précède et qui existe déjà à ce moment. Une liste qui naît ou se vide se
 * rend entière.
 *
 * `$list` ne vise que la liste de la semaine et de la forme de la réponse (`data-quick`, `data-sales`) : « Nouvelle récolte »
 * s'ouvre aussi du menu, sur n'importe quel écran, et laisse intacte la liste d'une autre semaine. La forme suit
 * la préférence du membre, qu'un autre onglet ou un autre appareil a pu changer depuis le rendu : la liste de la
 * semaine restée dans l'autre forme se recharge (`PlanningHarvest.align()`), sans quoi la saisie qu'on vient d'y
 * faire, écrite en base, ne s'y verrait pas.
 */
function planningHarvestWeekChange(AjaxTemplate $t, string $list, array $change, \structure\Structure $eStructure, string $week, array $days, \Collection $cCultivation, \structure\Member $eMember, bool $canHarvest, bool $canCreate, bool $quick, bool $canSales, bool $sales, array $outside, bool $time, ?array $sold): void {

	$t->js()->eval('PlanningHarvest.align("'.$week.'", '.($quick ? 1 : 0).', '.($sales ? 1 : 0).', "series", '.($time ? 1 : 0).')');

	$uiHarvestWeek = new \planning\HarvestWeekUi($time);

	if($change['list']) {
		$t->qs($list)->outerHtml($uiHarvestWeek->get($eStructure, $week, $days, $cCultivation, $eMember, $canHarvest, $canCreate, $quick, $canSales, $sales, $outside, $sold));
		return;
	}

	foreach($change['removed'] as $cultivation) {
		$t->qs($list.' #planning-harvest-'.$cultivation)->remove();
	}

	foreach($change['sections']['removed'] as $plant) {
		$t->qs($list.' #planning-harvest-plant-'.$plant)->remove();
	}

	foreach($change['sections']['updated'] as $plant => $cultivation) {
		$t->qs($list.' #planning-harvest-plant-'.$plant)->outerHtml($uiHarvestWeek->getSection($cCultivation[$cultivation]['plant'], $days, $canCreate, $sales, $cCultivation[$cultivation]['sales']));
	}

	foreach($change['updated'] as $cultivation) {
		$t->qs($list.' #planning-harvest-'.$cultivation)->outerHtml($uiHarvestWeek->getRow($eStructure, $week, $days, $cCultivation[$cultivation], $canHarvest, $quick, $canCreate, $sales));
	}

	foreach($change['inserted'] as $cultivation => ['after' => $after, 'section' => $section]) {

		$eCultivation = $cCultivation[$cultivation];
		$selectorPlant = $list.' #planning-harvest-plant-'.$eCultivation['plant']['id'];

		if($section) {
			$t->qs(($after === NULL) ? $list.' .util-table-head' : $list.' #planning-harvest-'.$after)->insertAdjacentHtml('afterend', $uiHarvestWeek->getSection($eCultivation['plant'], $days, $canCreate, $sales, $eCultivation['sales']));
		}

		$t->qs(($section or $after === NULL) ? $selectorPlant : $list.' #planning-harvest-'.$after)->insertAdjacentHtml('afterend', $uiHarvestWeek->getRow($eStructure, $week, $days, $eCultivation, $canHarvest, $quick, $canCreate, $sales));

	}

}

/**
 * Le poids d'une caisse que la saisie vient d'écrire, reporté sur chaque « + » de son espèce, même sur une ligne que la
 * réponse ne redessine pas : sinon un « + » annoncerait l'ancien poids, et le serveur écrirait avec le nouveau.
 */
function planningHarvestWeekCrate(AjaxTemplate $t, \plant\Plant $ePlantCrate): void {

	if($ePlantCrate->empty()) {
		return;
	}

	$t->qsa('#planning-harvest-list [data-keypad-crate-plant="'.$ePlantCrate['id'].'"]')
		->setAttribute('data-keypad-crate', \planning\HarvestEntryUi::getCrateUnit($ePlantCrate))
		->setAttribute('data-keypad-crate-weight', $ePlantCrate['crateWeight'] ?? '');

}

/**
 * La liste à laquelle s'adresse une réponse : celle de la semaine, dans la forme où la page l'a rendue.
 */
function planningHarvestWeekList(string $week, bool $quick, bool $sales, bool $time): string {
	return '#planning-harvest-list[data-week="'.$week.'"][data-quick="'.($quick ? 1 : 0).'"][data-entry="series"][data-sales="'.($sales ? 1 : 0).'"][data-time="'.($time ? 1 : 0).'"]';
}

/**
 * La fenêtre des ventes à venir choisie dans l'en-tête : l'en-tête, puis la case des ventes de l'intertitre de
 * chaque espèce de la semaine. Comme pour une saisie (`planningHarvestWeekChange()`), la liste restée dans une
 * autre forme que la préférence du membre se recharge, sans quoi la fenêtre écrite ne s'y verrait pas.
 */
new JsonView('doSalesDays', function($data, AjaxTemplate $t) {

	// Ouvert, le menu est déplacé dans `<body>` (`lime.js`) : remplacer l'en-tête sans le fermer l'y laisserait.
	$t->js()->closeDropdowns();

	$t->js()->eval('PlanningHarvest.align("'.$data->week.'", '.($data->quick ? 1 : 0).', '.($data->sales ? 1 : 0).', "series", '.($data->time ? 1 : 0).')');

	$list = planningHarvestWeekList($data->week, $data->quick, $data->sales, $data->time);

	$uiHarvestWeek = new \planning\HarvestWeekUi($data->time);

	// Le bloc du bas, sur la fenêtre neuve, que la semaine ait des lignes ou non
	if($data->sold !== NULL) {
		$empty = ($data->cCultivationListed->empty() and $data->cPlantOutsideListed->empty());
		$t->qs($list.' #planning-harvest-sold')->outerHtml($uiHarvestWeek->getSold($data->eStructure, $data->week, $data->eMember, $data->sold, $data->canCreate, \structure\Member::SERIES, $empty));
	}

	if($data->sales === FALSE) {
		return;
	}

	$t->qs($list.' .util-table-head > .planning-harvest-sales')->outerHtml($uiHarvestWeek->getSalesHead($data->eStructure, $data->week, $data->eMember));

	foreach($data->soldByPlant as $plant => $sold) {
		$t->qs($list.' #planning-harvest-plant-'.$plant.' > .planning-harvest-sales')->outerHtml($uiHarvestWeek->getSalesCell($sold));
	}

});

/**
 * Le pavé ouvert hors d'une ligne : la recherche partie, le « + » caché que la réponse pose sur la page l'ouvre, avec
 * la feuille du pavé qu'une page sans elle reçoit (`PlanningHarvestKeypad.adopt()`). Le temps de la personne connectée
 * se saisit partout où la structure le suit.
 */
new JsonView('opener', function($data, AjaxTemplate $t) {

	$uiHarvestKeypad = new \planning\HarvestKeypadUi();

	$opener = \planning\HarvestKeypadUi::getOpenerFor(
		$data->eStructure, $data->week, $data->days, $data->date, $data->eCultivation, $data->ePlantCrate, $data->unit, $data->url, $data->post,
		$data->pick,
		\planning\HarvestKeypadUi::urlOpener($data->eStructure, $data->origin, $data->reload),
		$data->eStructure->hasTime(),
		$data->taskWeek
	);

	$t->qsa('#planning-harvest-search, #planning-harvest-opener')->remove();
	$t->qs('body')->insertAdjacentHtml('beforeend', $uiHarvestKeypad->getOpenerContainer($data->eUserOnline, $opener));
	$t->js()->eval('PlanningHarvestKeypad.adopt(qs("#planning-harvest-opener"))');

});

/**
 * La recherche de « Nouvelle récolte », dans sa feuille, la précédente retirée.
 */
new JsonView('openerSearch', function($data, AjaxTemplate $t) {

	$url = \planning\HarvestKeypadUi::urlOpener($data->eStructure, $data->origin, array_filter(['screen' => $data->screen, 'week' => $data->week], fn($value) => $value !== NULL));

	$t->qsa('#planning-harvest-search')->remove();
	$t->qs('body')->insertAdjacentHtml('beforeend', new \planning\HarvestKeypadUi()->getSearch($data->eStructure, $data->week, $data->query, $url));
	$t->js()->eval('document.body.classList.add("util-sheet-open")');

});

/**
 * Ce qu'une saisie du pavé ouvert hors d'une ligne (`opener`) ajoute à sa réponse : le menu et les Cultures disent la
 * récolte prise (`Task::harvested`), et « Nouvelle récolte » des Récoltes, écrite dans une autre semaine que celle de
 * l'écran (`$screen`), y emmène, ce jour ouvert. Les lignes que la réponse redessine ne visent que la liste de sa semaine.
 */
function planningHarvestWeekAnswer(AjaxTemplate $t, \structure\Structure $eStructure, string $origin, ?string $screen, string $week, array $days): void {

	if(in_array($origin, ['menu', 'cultures'], TRUE)) {
		$t->js()->success('planning', 'Task::harvested');
	}

	if($origin === 'recoltes' and $screen !== NULL and $screen !== $week) {
		$t->redirect(\planning\HarvestWeekUi::url($eStructure, $week, array_find_key($days, fn($day) => $day['open'])));
	}

}

/**
 * La réponse d'une saisie : les lignes qu'elle change (`planningHarvestWeekChange()`), puis la case qu'elle
 * éclaire et le curseur.
 */
new JsonView('doHarvest', function($data, AjaxTemplate $t) {

	$list = planningHarvestWeekList($data->week, $data->quick, $data->sales, $data->time);

	planningHarvestWeekChange($t, $list, $data->change, $data->eStructure, $data->week, $data->days, $data->cCultivation, $data->eMember, $data->canHarvest, $data->canCreate, $data->quick, $data->canSales, $data->sales, $data->outside, $data->time, $data->sold);

	// Après les lignes : la case éclairée est celle que la réponse vient de poser.
	if($data->written !== []) {
		$t->js()->highlight(array_map(fn(string $selector) => $list.' '.$selector, \planning\HarvestWeekUi::getWrittenSelectors($data->written)));
	}

	// En saisie rapide, la ligne ne prend pas le curseur : la saisie s'y fait case par case, dans le champ de chacune.
	if($data->quick === FALSE and $data->eCultivationNext->notEmpty()) {
		$t->qs($list.' #planning-harvest-'.$data->eCultivationNext['id'])->focus();
	}

	planningHarvestWeekAnswer($t, $data->eStructure, $data->origin, $data->screen, $data->week, $data->days);

	planningHarvestWeekCrate($t, $data->ePlantCrate);

	if($data->keypad) {
		$t->js()->eval('PlanningHarvestKeypad.close()');
	}

});

/**
 * La réponse d'une saisie hors série : sa ligne et le stock de son espèce, ou la liste entière quand la ligne naît.
 */
new JsonView('doHarvestOutside', function($data, AjaxTemplate $t) {

	$list = planningHarvestWeekList($data->week, $data->quick, $data->sales, $data->time);

	if($data->outsideShown) {

		$t->js()->eval('PlanningHarvest.align("'.$data->week.'", '.($data->quick ? 1 : 0).', '.($data->sales ? 1 : 0).', "series", '.($data->time ? 1 : 0).')');

		$uiHarvestWeek = new \planning\HarvestWeekUi($data->time);

		$t->qs($list.' #planning-harvest-outside-'.$data->ePlantOutside['id'])->outerHtml($uiHarvestWeek->getOutsideRow($data->eStructure, $data->week, $data->days, $data->ePlantOutside, $data->canHarvest, $data->canCreate, $data->sales));

		if($data->sales) {
			$t->qs($list.' #planning-harvest-plant-'.$data->ePlantOutside['id'].' > .planning-harvest-stock')->outerHtml($uiHarvestWeek->getStockCell($data->ePlantOutside['sales']['stock']));
		}

	} else {
		planningHarvestWeekChange($t, $list, $data->change, $data->eStructure, $data->week, $data->days, $data->cCultivation, $data->eMember, $data->canHarvest, $data->canCreate, $data->quick, $data->canSales, $data->sales, $data->outside, $data->time, $data->sold);
	}

	planningHarvestWeekAnswer($t, $data->eStructure, $data->origin, $data->screen, $data->week, $data->days);

	planningHarvestWeekCrate($t, $data->ePlantCrate);

	if($data->keypad) {
		$t->js()->eval('PlanningHarvestKeypad.close()');
	}

});

/**
 * La réponse à une saisie du champ du menu (`PlanningHarvestEntry`) : les lignes des espèces reposées
 * (`HarvestWeekLib::getChangePlants()`) partent avec leurs intertitres, puis reviennent à leur place. Leurs
 * sous-lignes sont dans la ligne et partent avec elle.
 */
new JsonView('entry', function($data, AjaxTemplate $t) {

	$list = planningHarvestWeekList($data->week, $data->quick, $data->sales, $data->time);

	if($data->change['list'] === FALSE) {
		foreach($data->change['sections']['removed'] as $plant) {
			$t->qsa($list.' .util-table-row[data-plant="'.$plant.'"]')->remove();
		}
	}

	planningHarvestWeekChange($t, $list, $data->change, $data->eStructure, $data->week, $data->days, $data->cCultivation, $data->eMember, $data->canHarvest, $data->canCreate, $data->quick, $data->canSales, $data->sales, $data->outside, $data->time, $data->sold);

});

/**
 * La réponse de « Récolter » sur les séries cochées (DG-2) : la sélection se vide avant que les lignes
 * redessinées ne la relisent (`PlanningHarvestSelection.restore()`), puis les lignes que la récolte change.
 */
new JsonView('doBatchHarvest', function($data, AjaxTemplate $t) {

	$t->js()->eval('PlanningHarvestKeypad.close()');
	$t->js()->eval('PlanningHarvestSelection.clear()');

	planningHarvestWeekChange($t, planningHarvestWeekList($data->week, $data->quick, $data->sales, $data->time), $data->change, $data->eStructure, $data->week, $data->days, $data->cCultivation, $data->eMember, $data->canHarvest, $data->canCreate, $data->quick, $data->canSales, $data->sales, $data->outside, $data->time, $data->sold);

});
/**
 * La réponse d'une saisie de l'écran par espèce : le rang de l'espèce, son détail compris, ou la liste entière quand ses
 * lignes changent (`planningHarvestPlantAfter()`). Le détail qui était ouvert le reste. Une liste restée dans l'autre
 * forme se recharge.
 */
new JsonView('doHarvestPlant', function($data, AjaxTemplate $t) {

	$t->js()->closeDropdowns();
	$t->js()->eval('PlanningHarvestKeypad.close()');

	planningHarvestWeekAnswer($t, $data->eStructure, $data->origin, $data->screen, $data->week, $data->days);
	// « Associer » part de la feuille du jour, que la liste redessinée laisse périmée
	$t->js()->eval('PlanningHarvestDay.close()');
	$t->js()->eval('PlanningHarvest.align("'.$data->week.'", 1, '.($data->sales ? 1 : 0).', "plant", '.($data->time ? 1 : 0).')');

	$list = '#planning-harvest-list[data-week="'.$data->week.'"][data-entry="plant"][data-sales="'.($data->sales ? 1 : 0).'"][data-time="'.($data->time ? 1 : 0).'"]';

	$uiHarvestPlant = new \planning\HarvestPlantUi($data->time);

	if($data->list) {
		$t->qs($list)->outerHtml($uiHarvestPlant->getList($data->eStructure, $data->week, $data->days, $data->rows, $data->eMember, $data->canHarvest, $data->canCreate, $data->canSales, $data->sales, $data->sold));
	} else {

		// Le rang d'une espèce porte le détail de ses séries : il se remplace entier
		foreach(\planning\HarvestPlantUi::groupByPlant($data->rows) as $plant => $rowsPlant) {

			$plantSelector = $list.' #planning-harvest-plant-'.$plant;

			$t->qs($plantSelector)->outerHtml($uiHarvestPlant->getPlant($data->eStructure, $data->week, $data->days, $rowsPlant, $data->canHarvest, $data->sales));
			$t->js()->highlight([$plantSelector.' > .util-bellows-open > .util-bellows-panel']);

		}

	}

	if($data->detail !== NULL and array_any($data->rows, fn($row) => $row['ePlant']['id'] === $data->detail)) {
		$t->js()->eval('PlanningHarvestPlant.openDetail('.$data->detail.')');
	}

});

/**
 * Les récoltes du jour d'une espèce, dans une feuille posée sur la page, la précédente retirée.
 */
new JsonView('day', function($data, AjaxTemplate $t) {

	$t->qsa('#planning-harvest-day')->remove();
	$t->qs('body')->insertAdjacentHtml('beforeend', new \planning\HarvestPlantUi($data->time)->getDaySheet($data->eStructure, $data->week, $data->days, $data->date, $data->ePlant, $data->rows, $data->cCultivationAssociate));

});
?>
