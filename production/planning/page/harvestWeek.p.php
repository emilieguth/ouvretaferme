<?php
/**
 * Les récoltes d'une semaine, premier écran du nouveau planning : on y lit la semaine, et on y saisit
 * une récolte en un geste. La ligne s'ouvre sur un jour (`open`), et le pavé s'ouvre aussi hors d'une ligne
 * (`opener`, `query`), sur une culture ou une espèce que la liste ne montre pas, depuis tous les écrans.
 *
 * La saisie se fait par série ou par espèce (`viewPlanningHarvestEntry`), une préférence du membre écrite par
 * `structure/member:doUpdatePlanningHarvestEntry`. Par série, le « + » du jour ouvert ouvre le pavé (`HarvestKeypadUi`),
 * qui poste `doHarvest` ; par espèce, la saisie du jour se répartit entre les séries de l'espèce (`HarvestPlantLib`),
 * par `doHarvestSpecies`, `doHarvestSeries` pour une seule série, `doHarvestRelease` qui rend le jour à la
 * répartition automatique, et `doAssociate`, et `day` liste les récoltes du jour d'une espèce.
 * Les ventes à venir et le stock (`viewPlanningSales` et `viewPlanningStock`, V47, séparés le 2026-12-08) en sont
 * deux autres, écrites par `structure/member:doUpdatePlanningSales` et `doUpdatePlanningStock`. Chaque requête de
 * l'écran relit ces préférences sur le membre, et la réponse redessine les lignes dans cette forme.
 *
 * Toutes les saisies passent par `doHarvest`, qui écrit par `\series\TaskLib::writeHarvestForWeek()` et
 * répond par les seules lignes que l'écriture change (`HarvestWeekLib::getChange()`), jamais par la
 * page entière.
 *
 * Le pavé s'ouvre aussi depuis une carte de la Semaine (`origin=semaine`, retour 203) : la saisie poste alors sur
 * `taskWeek:doHarvest`, qui répond par la carte.
 */

/**
 * La carte de la Semaine d'où s'ouvre la saisie (`origin=semaine`) : une récolte de la culture saisie,
 * sans quoi rien ne s'ouvre. Pose sur `$data` ce que le formulaire réémet pour que la Semaine réponde par
 * l'écran que l'on regarde (`taskWeek`, vide hors de cette origine), et rend le jour que la carte propose
 * (`HarvestWeekLib::getTaskDate()`), `NULL` hors de cette origine.
 */
function planningHarvestWeekOrigin(\stdClass $data, \series\Cultivation $eCultivation): ?string {

	$data->taskWeek = [];
	$data->eTaskCard = new \series\Task();

	if(GET('origin') !== 'semaine') {
		return NULL;
	}

	$eTask = \planning\HarvestWeekLib::getTaskCard($data->eStructure, $eCultivation, GET('task', 'int'));

	if($eTask->empty()) {
		throw new NotExpectedAction('Not a harvest of this cultivation');
	}

	$data->eTaskCard = $eTask;

	$data->taskWeek = [
		'task' => $eTask['id'],
		'unplanned' => GET('unplanned'),
		'folded' => GET('folded'),
	];

	return \planning\HarvestWeekLib::getTaskDate($eTask, $data->days);

}

/**
 * L'espèce dont la saisie vient de poster le poids d'une caisse, relue : la réponse le reporte sur tous ses « + » de
 * l'écran, ceux des lignes qu'elle ne redessine pas compris (`planningHarvestWeekCrate()` de `harvestWeek.v.php`). Vide sans poids posté.
 */
function planningHarvestWeekCratePosted(\plant\Plant $ePlant): \plant\Plant {

	if(POST('crate', 'bool') === FALSE or POST('crateWeight') === '') {
		return new \plant\Plant();
	}

	return \plant\PlantLib::getById($ePlant['id']);

}

/**
 * « Nouvelle récolte » sur une espèce hors série (M-HorsSerie-2a), par `doHarvest` : le pavé de « Nouvelle
 * récolte » (`opener`) poste une série comme une espèce à la même adresse. La saisie rejoint la récolte hors série de l'espèce dans la semaine, ou en crée
 * une (`HarvestWeekLib::writeOutside()`). Le pavé d'un jour de la ligne (M-HorsSerie-2b) y écrit aussi, et
 * `doHarvestDelete` y vide un jour (`$delete`). Une ligne déjà à l'écran se redessine seule, avec le stock de son
 * intertitre ; une ligne qui naît ou qui part se place par la liste entière, comme toute ligne hors série que la
 * réponse ne sait pas placer (`planningHarvestWeekOutside()`).
 */
function planningHarvestWeekWriteOutside(\stdClass $data, bool $delete = FALSE): never {

	if($data->canHarvest === FALSE) {
		throw new NotAllowedAction();
	}

	$ePlant = \plant\PlantLib::getById(POST('plant', 'int'))
		->validate('canRead')
		->validateProperty('structure', $data->eStructure);

	// Le pavé d'un jour de la ligne désigne la récolte de sa case (M-HorsSerie-2b, écart o), et la suppression toujours.
	$eTaskChosen = ($delete or POST('outsideTask') !== '') ?
		\planning\HarvestWeekLib::getOutsideTaskChosen($data->eStructure, $ePlant, POST('outsideTask', 'int'), POST('date')) :
		new \series\Task();

	$cPlant = new \Collection([$ePlant['id'] => $ePlant]);

	$data->outsideShown = \planning\HarvestWeekLib::getOutside($data->eStructure, $data->week, cPlant: $cPlant)->notEmpty();

	if($delete) {
		\planning\HarvestWeekLib::deleteOutside($data->eStructure, $ePlant, $data->week, $data->days, $_POST, $eTaskChosen);
	} else {

		$fw = new FailWatch();

		$input = \planning\HarvestWeekLib::getKeypadInput($_POST);

		$fw->validate();

		\planning\HarvestWeekLib::writeOutside($data->eStructure, $ePlant, $data->days, $input, $eTaskChosen);

		$data->ePlantCrate = planningHarvestWeekCratePosted($ePlant);

	}

	$data->origin = POST('origin', ['recoltes', 'menu', 'cultures'], '');
	$data->screen = POST('screen', fn($value) => Filter::check('week', $value));
	$data->keypad = POST('keypad', 'bool');

	$cPlantOutsideAfter = \planning\HarvestWeekLib::getOutside($data->eStructure, $data->week, $data->salesDays, $cPlant);

	// Une suppression ou un remplacement par 0 peut vider la semaine de l'espèce : sa ligne part, et son
	// intertitre avec elle quand l'espèce n'a pas de série, ce que seule la liste entière sait rendre.
	$data->outsideShown = ($data->outsideShown and $cPlantOutsideAfter->notEmpty());

	if($data->outsideShown) {

		$data->ePlantOutside = $cPlantOutsideAfter->first();

	} else {

		$data->change = ['list' => TRUE];
		$data->cCultivation = \planning\HarvestWeekLib::get($data->eStructure, $data->week, $data->salesDays, previous: TRUE);
		$data->cPlantOutside = \planning\HarvestWeekLib::getOutside($data->eStructure, $data->week, $data->salesDays);
		$data->outside = \planning\HarvestWeekLib::prepareOutside($data->cCultivation, $data->cPlantOutside);

		planningHarvestWeekSold($data, planningHarvestWeekPlants($data->cCultivation, $data->cPlantOutside));

	}

	throw new ViewAction($data, ':doHarvestOutside');

}

/**
 * La saisie détaillée du pavé d'un jour de la ligne hors série (M-HorsSerie-2b), par `open` comme celle d'une
 * série : en ajout sur l'espèce, en remplacement sur la récolte que la case désigne (`outsideTask`). La ligne se lit
 * comme la grille la montre (`HarvestWeekLib::getOutside()`), pour le temps que la saisie ne remplace pas.
 */
function planningHarvestWeekOpenOutside(\stdClass $data): never {

	$data->ePlant = \plant\PlantLib::getById(GET('plant', 'int'))
		->validateProperty('structure', $data->eStructure)
		->validate('canRead');

	$data->date = GET('date', fn($value) => (Filter::check('date', $value) and isset($data->days[$value]) and $data->days[$value]['future'] === FALSE));

	if($data->date === NULL) {
		throw new NotExpectedAction('Invalid date');
	}

	$data->mode = GET('mode', ['add', 'replace'], 'add');

	// La saisie détaillée du « + » d'une espèce (`HarvestPlantUi`), en ajout : le temps des personnes et les méthodes
	$data->species = ($data->mode === 'add' and GET('species', 'bool'));

	// Ses clés de « Répartition » et ses séries qui reçoivent (`HarvestPlantLib::getSpeciesOffered()`), dans l'unité que
	// son pavé dit
	[
		'distributions' => $data->distributions,
		'cCultivation' => $data->cCultivationReceiving,
	] = ($data->species and GET('harvestUnit') !== '') ?
		\planning\HarvestPlantLib::getSpeciesOffered($data->eStructure, $data->week, $data->days, $data->ePlant, \series\Task::filter(GET('harvestUnit'), 'harvestUnit', fn() => throw new NotExpectedAction('Invalid unit'))) :
		['distributions' => [], 'cCultivation' => new \Collection()];

	$data->eTaskChosen = ($data->mode === 'replace') ?
		\planning\HarvestWeekLib::getOutsideTaskChosen($data->eStructure, $data->ePlant, GET('outsideTask', 'int'), $data->date) :
		new \series\Task();

	$cPlantOutside = \planning\HarvestWeekLib::getOutside($data->eStructure, $data->week, cPlant: new \Collection([$data->ePlant['id'] => $data->ePlant]));
	$ePlantOutside = $cPlantOutside->offsetExists($data->ePlant['id']) ? $cPlantOutside[$data->ePlant['id']] : new \plant\Plant();

	$data->detail = \planning\HarvestWeekLib::getOutsideDetail($data->eStructure, $data->ePlant, $ePlantOutside, $data->week, $data->days, $data->date, $data->mode, $data->eTaskChosen);

	throw new ViewAction($data, ':openOutside');

}

/**
 * Les lignes cochées de « Récolter » (DG-2), une série ou l'une de ses parts (FD, retour 405), dans l'ordre de
 * l'écran : des couples de cultures que la liste de la semaine montre, comme le pavé (`open`), chacune écrite
 * au droit de la culture. Les cases ne s'affichent que pour qui récolte une semaine qui
 * a un jour où récolter (`canCreate`). La liste est relue sur les seules espèces que la récolte peut changer
 * (`HarvestWeekLib::getPlantsAround()`) : la récolte n'ajoute une quantité qu'à des lignes déjà listées, et
 * cette liste sert de liste d'avant.
 *
 * Les couples se lisent ici, et le couple choisi aux Récoltes (HM2) s'applique entre cette lecture et celle des
 * interventions (`planningHarvestWeekBatchTasks()`).
 *
 * @return array [les cultures, les sondes des couples, les espèces, la liste de la semaine sur ces espèces]
 */
function planningHarvestWeekBatch(\stdClass $data, array $values): array {

	if($data->canHarvest === FALSE) {
		throw new NotAllowedAction();
	}

	if($data->canCreate === FALSE) {
		throw new NotExpectedAction('No harvest in a future week');
	}

	$couples = \planning\HarvestWeekLib::getBatchCouples($values);
	$ids = array_values(array_unique(array_column($couples, 'cultivation')));

	$cPlant = \planning\HarvestWeekLib::getPlantsAround($data->eStructure, $ids);

	// Aucune culture postée n'est de la structure, et des espèces vides liraient toute la semaine.
	if($cPlant->empty()) {
		throw new FailAction('series\Cultivation::cultivations.listed');
	}

	// La liste de la semaine borne les séries, comme pour le pavé : une série cochée peut en sortir avant
	// l'envoi, après une saisie faite sur un autre écran.
	$cCultivationListed = \planning\HarvestWeekLib::get($data->eStructure, $data->week, $data->salesDays, previous: TRUE, cPlant: $cPlant);

	$cCultivation = new \Collection();

	foreach($ids as $id) {

		if($cCultivationListed->offsetExists($id) === FALSE) {
			throw new FailAction('series\Cultivation::cultivations.listed');
		}

		$cCultivation[$id] = $cCultivationListed[$id];

	}

	$cCultivation->validate('canWrite');

	$cTaskCouple = \planning\HarvestWeekLib::getBatchProbes($data->eStructure, $cCultivation, $couples);

	return [$cCultivation, $cTaskCouple, $cPlant, $cCultivationListed];

}

/**
 * L'intervention que reçoit chaque couple (`HarvestWeekLib::getTasksForBatch()`), indexée par couple, et l'unité
 * commune de leurs lignes.
 *
 * @return array [les interventions indexées par couple, l'unité]
 */
function planningHarvestWeekBatchTasks(\stdClass $data, \Collection $cTaskCouple): array {

	$cTask = \planning\HarvestWeekLib::getTasksForBatch($data->eStructure, $cTaskCouple, $data->week, $data->createDate);

	\planning\TaskBatchLib::validateHarvestsCouples($cTask);

	return [$cTask, \planning\HarvestWeekLib::getBatchUnit($cTaskCouple, $cTask)];

}

/**
 * La liste d'avant une saisie de la culture, relue sur les seules espèces que la saisie peut changer
 * (`HarvestWeekLib::getPlantsAround()`), et ces espèces, que la liste d'après reprend. Une espèce absente de
 * l'écran y entre avec son intertitre, que seule la semaine entière sait placer : la saisie relit alors toute
 * la semaine, et les espèces sont vides.
 *
 * @return array [les espèces, la liste d'avant]
 */
function planningHarvestWeekBefore(\stdClass $data, \series\Cultivation $eCultivation): array {

	$cPlant = \planning\HarvestWeekLib::getPlantsAround($data->eStructure, [$eCultivation['id']]);
	$cCultivationBefore = \planning\HarvestWeekLib::get($data->eStructure, $data->week, $data->salesDays, previous: TRUE, cPlant: $cPlant);

	if(\planning\HarvestWeekLib::hasPlant($cCultivationBefore, $eCultivation['plant']) === FALSE) {
		$cPlant = new \Collection();
		$cCultivationBefore = \planning\HarvestWeekLib::get($data->eStructure, $data->week, $data->salesDays, previous: TRUE);
	}

	return [$cPlant, $cCultivationBefore];

}

/**
 * La liste d'après une saisie, sur les espèces de la liste d'avant, et les lignes que l'écriture change.
 */
function planningHarvestWeekAfter(\stdClass $data, \series\Cultivation $eCultivation, \Collection $cPlant, \Collection $cCultivationBefore): void {

	$data->cCultivation = \planning\HarvestWeekLib::get($data->eStructure, $data->week, $data->salesDays, previous: TRUE, cPlant: $cPlant);
	$data->change = \planning\HarvestWeekLib::getChangeAround($data->eStructure, $data->week, $cCultivationBefore, $data->cCultivation, $eCultivation, $cPlant);

	planningHarvestWeekOutside($data);

}

/**
 * Les lignes hors série de la semaine (`HarvestWeekLib::getOutside()`), que seule la liste entière place : chacune
 * suit les séries de son espèce, ou se pose sous son propre intertitre (`HarvestWeekLib::prepareOutside()`). Une
 * réponse ciblée (`getChange()`) ne sait pas où tombent ces lignes, qu'elle ne relit pas : quand elle les déplace,
 * la semaine se rend entière (`HarvestWeekLib::hasChangeOutside()`). Les lignes changées en place restent ciblées.
 */
function planningHarvestWeekOutside(\stdClass $data): void {

	$data->cPlantOutside = \planning\HarvestWeekLib::getOutside($data->eStructure, $data->week, $data->salesDays);

	// Le bloc du bas énumère les espèces vendues sans ligne : une espèce qui entre à l'écran ou en sort le change, et
	// seule la liste entière le redessine. Un intertitre retiré puis reposé (`getChangePlants()`) ne déplace rien.
	$sectionsMoved = FALSE;

	if($data->change['list'] === FALSE and $data->canSales) {

		$plantsInserted = [];

		foreach($data->change['inserted'] as $cultivation => $inserted) {
			if($inserted['section']) {
				$plantsInserted[] = $data->cCultivation[$cultivation]['plant']['id'];
			}
		}

		$plantsRemoved = $data->change['sections']['removed'];

		$sectionsMoved = (
			array_diff($plantsInserted, $plantsRemoved) !== [] or
			array_diff($plantsRemoved, $plantsInserted) !== []
		);

	}

	if(
		$data->change['list'] === FALSE and (
			$sectionsMoved or
			\planning\HarvestWeekLib::hasChangeOutside($data->change, $data->cCultivation, $data->cPlantOutside)
		)
	) {
		$data->change['list'] = TRUE;
		$data->cCultivation = \planning\HarvestWeekLib::get($data->eStructure, $data->week, $data->salesDays, previous: TRUE);
	}

	$data->outside = $data->change['list'] ?
		\planning\HarvestWeekLib::prepareOutside($data->cCultivation, $data->cPlantOutside) :
		[];

	if($data->change['list']) {
		planningHarvestWeekSold($data, planningHarvestWeekPlants($data->cCultivation, $data->cPlantOutside));
	}

}

/**
 * La fenêtre des ventes à venir du membre, et son dernier jour, d'aujourd'hui inclus, que l'en-tête de la
 * colonne écrit avec celui de chaque fenêtre de son menu, et le bloc du bas avec ses espèces vendues : une UI ne
 * calcule pas de date. Les colonnes éteintes, les lignes ne lisent pas les ventes (`salesDays` vide), et le bloc du
 * bas garde la fenêtre que le membre a choisie la dernière fois.
 */
function planningHarvestWeekSalesWindow(\stdClass $data): void {

	$data->salesDays = $data->sales ? $data->eMember['viewPlanningSalesDays'] : NULL;

	// Le menu de l'en-tête dit le dernier jour de chacune des fenêtres qu'il propose.
	$data->eMember['salesDates'] = [];

	foreach(\planning\PlanningSetting::SALES_DAYS as $salesDays) {
		$data->eMember['salesDates'][$salesDays] = date('Y-m-d', \Clock::shift('+'.$salesDays.' days'));
	}

	$data->eMember['salesDate'] = $data->eMember['salesDates'][$data->eMember['viewPlanningSalesDays']];

}

/**
 * Les espèces vendues que la liste entière ne montre pas (`$plantsListed`), que le bloc du bas énumère sous elle
 * (`HarvestWeekLib::getSoldAbsent()`), sur la fenêtre du membre ; `NULL` pour qui la structure n'ouvre pas la vente.
 * La fenêtre part d'aujourd'hui : seule la semaine en cours les énumère, une autre semaine n'en a aucune (décidé le
 * 2026-12-08).
 */
function planningHarvestWeekSold(\stdClass $data, array $plantsListed): void {

	if($data->canSales === FALSE) {
		$data->sold = NULL;
	} else if($data->week !== \Clock::week()) {
		$data->sold = [];
	} else {
		$data->sold = \planning\HarvestWeekLib::getSoldAbsent($data->eStructure, $data->eMember['viewPlanningSalesDays'], $plantsListed);
	}

}

/**
 * Les espèces de la liste entière de l'écran par série, ses séries et ses lignes hors série.
 */
function planningHarvestWeekPlants(\Collection $cCultivation, \Collection $cPlantOutside): array {

	return array_values(array_unique([
		...$cCultivation->getColumnCollection('plant')->getIds(),
		...$cPlantOutside->getIds(),
	]));

}

/**
 * L'écran par espèce (`HarvestPlantLib`) : ses lignes. `$cPlant` borne la lecture aux lignes d'une espèce, celle
 * qu'une saisie change ; vide, l'écran entier. Les espèces vendues sans série n'y ont plus de section, et « Associer »
 * passe dans la feuille du jour (`harvestWeek:day`, décidé le 2026-12-08).
 */
function planningHarvestPlant(\stdClass $data, \Collection $cPlant = new \Collection(), array $unitsAsked = []): void {

	$cCultivation = \planning\HarvestWeekLib::get($data->eStructure, $data->week, $data->salesDays, previous: TRUE, cPlant: $cPlant);
	$cPlantOutside = \planning\HarvestWeekLib::getOutside($data->eStructure, $data->week, $data->salesDays, $cPlant);
	$cCultivationNext = \planning\HarvestPlantLib::getNext($data->eStructure, $data->week, $cCultivation, $cPlantOutside);

	$data->rows = \planning\HarvestPlantLib::get($data->eStructure, $data->week, $data->days, $cCultivation, $cCultivationNext, $cPlantOutside, $unitsAsked);

	if($data->sales) {

		$sales = [];

		foreach($cCultivation as $eCultivation) {
			$sales[$eCultivation['plant']['id']] = $eCultivation['sales'];
		}

		foreach($cPlantOutside as $ePlant) {
			$sales[$ePlant['id']] = $ePlant['sales'];
		}

		\planning\HarvestPlantLib::prepareSales($data->rows, $sales);

	}

	// La liste entière porte le bloc du bas
	if($cPlant->empty()) {
		planningHarvestWeekSold($data, array_values(array_unique(array_map(fn($row) => $row['ePlant']['id'], $data->rows))));
	}

}

/**
 * Ce que désigne une saisie de l'écran par espèce (`HarvestPlantLib::getInput()`) : l'espèce, l'unité de sa ligne et le
 * jour, de la semaine et passé. Le jour est aussi le jour ouvert, sur lequel les lignes se calculent.
 *
 * @return array [l'espèce, l'unité, le jour]
 */
function planningHarvestPlantInput(\stdClass $data): array {

	[$ePlant, $unit, $date, $data->days] = \planning\HarvestPlantLib::getInput($data->eStructure, $data->week, $_POST);

	return [$ePlant, $unit, $date];

}

/**
 * Après une saisie de l'écran par espèce : les lignes de l'espèce, relues, remplacent les siennes quand elles restent
 * les mêmes, et la liste entière se rend sinon, une ligne née ou partie ne sachant où se poser. `detail` est l'espèce
 * dont le détail était ouvert, qui le reste.
 */
function planningHarvestPlantAfter(\stdClass $data, \plant\Plant $ePlant, array $rowsBefore): void {

	$cPlant = new \Collection([$ePlant['id'] => $ePlant]);

	planningHarvestPlant($data, $cPlant);

	$data->detail = POST('detail', 'int');
	$data->list = (
		$rowsBefore === [] or
		array_keys($rowsBefore) !== array_keys($data->rows) or
		array_any($rowsBefore, fn($row) => $row['receiving'] === []) !== array_any($data->rows, fn($row) => $row['receiving'] === [])
	);

	if($data->list) {
		planningHarvestPlant($data);
	}

}

/**
 * La ligne d'une série du détail, désignée par sa culture : une série qui reçoit sur la ligne de l'espèce dans
 * l'unité postée. `[la ligne avant l'écriture, la culture]`.
 */
function planningHarvestPlantSeries(\stdClass $data, \plant\Plant $ePlant, string $unit): array {

	planningHarvestPlant($data, new \Collection([$ePlant['id'] => $ePlant]));

	$row = $data->rows[$ePlant['id'].'-'.$unit] ?? throw new NotExpectedAction('Row not listed');

	$cultivation = POST('cultivation', 'int');

	if(array_key_exists($cultivation, $row['receiving']) === FALSE) {
		throw new NotExpectedAction('Cultivation not receiving');
	}

	return [$row, $cultivation];

}

/**
 * Où poste le pavé que rend `opener`, et ce qu'il réémet, tirés de l'écran d'où il s'ouvre et jamais de la requête
 * (S1) : les Récoltes, leur bloc du bas compris, le menu et les Cultures postent sur les routes de l'écran (une espèce sur
 * `doHarvestSpecies` par espèce, hors série par série), une carte de la Semaine sur `taskWeek:doHarvest`, la fiche
 * d'assolement sur `series/place:doHarvest`, et « + Récolté » sur le `doHarvestCreate` de sa page, qui reçoit la
 * semaine du pavé en `when` et garde la sienne en `week`.
 */
function planningHarvestWeekOpener(\stdClass $data): void {

	$post = [
		'id' => $data->eStructure['id'],
		'date' => $data->date,
		'open' => $data->date,
	];

	if($data->eCultivation->notEmpty()) {
		$post['cultivation'] = $data->eCultivation['id'];
	} else {
		$post['plant'] = $data->ePlant['id'];
	}

	switch($data->origin) {

		case 'recoltes' :
		case 'menu' :
		case 'cultures' :

			$data->url = ($data->ePlant->notEmpty() and $data->entry === \structure\Member::PLANT) ?
				'/planning/harvestWeek:doHarvestSpecies' :
				'/planning/harvestWeek:doHarvest';

			$post['week'] = $data->week;
			$post['mode'] = 'add';
			$post['origin'] = $data->origin;

			if($data->screen !== NULL) {
				$post['screen'] = $data->screen;
			}

			break;

		case 'semaine' :
			$data->url = '/planning/taskWeek:doHarvest';
			$post['week'] = $data->week;
			$post += $data->taskWeek;
			$post['view'] = GET('view');
			break;

		case 'assolement' :
			$data->url = '/series/place:doHarvest';
			$post['week'] = $data->week;
			break;

		case 'taskWeek' :
		case 'taskDay' :
		case 'taskYear' :

			$data->url = '/planning/'.$data->origin.':doHarvestCreate';

			$post['week'] = $data->screen;
			$post['when'] = $data->week;

			if($data->origin === 'taskYear') {
				$post['current'] = $data->screen;
			}

			// La Semaine répond par ce qu'elle montre, que l'ouvreur reçoit d'elle (`PlanningTask.getBody()`), et ses
			// cartes gardées voyagent avec l'envoi (`PlanningTask.KEPT`)
			if($data->origin === 'taskWeek') {
				$post['unplanned'] = GET('unplanned');
				$post['folded'] = GET('folded');
				$post['view'] = GET('view');
			}

			break;

	}

	$data->post = $post;

	// Ce qu'une autre semaine choisie sous la tête relit (`PlanningHarvestKeypad.pickWeek()`) : tout ce qui a ouvert le
	// pavé, sauf sa semaine et son jour
	$data->reload = array_filter([
		'screen' => $data->screen,
		'cultivation' => $data->eCultivation->empty() ? NULL : $data->eCultivation['id'],
		'plant' => $data->ePlant->empty() ? NULL : $data->ePlant['id'],
	] + $data->taskWeek + array_intersect_key($post, array_flip(['unplanned', 'folded', 'view'])), fn($value) => $value !== NULL and $value !== '');

}

new Page(function($data) {

		\structure\StructureLib::load($data, parameterName: 'id');

		$data->eStructure->validate('canPlanningLimited');

		$data->week = INPUT('week', fn($value) => Filter::check('week', $value), \Clock::week());

		$data->eMember = $data->eStructure->getMember();
		$data->canHarvest = \planning\HarvestWeekLib::canHarvest($data->eStructure);

		// La saisie rapide est la seule de l'écran par série depuis le 2026-11-30 : son interrupteur a laissé la place au
		// choix de la saisie par espèce.
		$data->quick = TRUE;
		$data->entry = $data->eStructure->getView('viewPlanningHarvestEntry');

		// L'espèce dont une saisie écrit le poids d'une caisse (`planningHarvestWeekCratePosted()`)
		$data->ePlantCrate = new \plant\Plant();

		// Les ventes à venir et le stock, deux colonnes de la semaine pour qui la structure ouvre la vente et les a
		// allumés (V47), sur la fenêtre que règlent la roue du planning (`taskWeek:doSalesDays`) et l'en-tête de la
		// colonne (`doSalesDays`, V51).
		$data->canSales = $data->eStructure->canSelling();
		// Ventes et stock s'allument chacun à part (décidé le 2026-12-08) : `sales` dit que leur bloc de colonnes est là
		$data->sales = ($data->canSales and ($data->eStructure->getView('viewPlanningSales') or $data->eStructure->getView('viewPlanningStock')));
		$data->salesDays = NULL;

		if($data->canSales) {
			planningHarvestWeekSalesWindow($data);
		}

		// Le bloc du bas de la liste entière (`planningHarvestWeekSold()`), qu'une réponse ciblée ne redessine pas
		$data->sold = NULL;

		// L'écran d'où s'est ouvert le pavé hors d'une ligne (`opener`), que sa saisie réémet, et la semaine des
		// Récoltes derrière lui : seule une saisie de ce pavé les pose
		$data->origin = '';
		$data->screen = NULL;

		// La colonne Temps des deux écrans, pour qui saisit sur une structure qui suit le temps de travail, réglage de la
		// structure et de rien d'autre (décidé le 2026-12-12) : le jour porte le temps de chaque ligne, et le
		// pavé une case Temps (`HarvestWeekUi`).
		$data->time = ($data->canHarvest and $data->eStructure->hasTime());

		// Le jour ouvert à l'écran, que chaque requête de la semaine renvoie : la réponse redessine ses lignes
		// dans la même colonne. `getDays()` écarte un jour hors de la semaine ou à venir. La saisie rapide ouvre
		// le jour proposé d'une semaine passée sans qu'on l'ait choisi, pour que ses champs se voient sans clic.
		$defaultOpen = ($data->canHarvest and $data->quick);
		$data->days = \planning\HarvestWeekLib::getWeekDays($data->eStructure, $data->week, INPUT('open', fn($value) => Filter::check('date', $value)), $defaultOpen);

		$data->createDate = \planning\HarvestWeekLib::getCreateDate($data->days);
		$data->canCreate = ($data->canHarvest and $data->createDate !== NULL);

	})
	->get(['/ferme/{id}/planning/recoltes', '/ferme/{id}/planning/recoltes/{week@week}'], function($data) {

		if($data->entry === \structure\Member::PLANT) {
			planningHarvestPlant($data);
			throw new ViewAction($data, ':harvestWeek');
		}

		$data->cCultivation = \planning\HarvestWeekLib::get($data->eStructure, $data->week, $data->salesDays, previous: TRUE);
		$data->cPlantOutside = \planning\HarvestWeekLib::getOutside($data->eStructure, $data->week, $data->salesDays);
		$data->outside = \planning\HarvestWeekLib::prepareOutside($data->cCultivation, $data->cPlantOutside);

		planningHarvestWeekSold($data, planningHarvestWeekPlants($data->cCultivation, $data->cPlantOutside));

		throw new ViewAction($data, ':harvestWeek');

	})
	->get('open', function($data) {

		if($data->canHarvest === FALSE) {
			throw new NotAllowedAction();
		}

		if(GET('plant') !== '') {
			planningHarvestWeekOpenOutside($data);
		}

		$cultivation = GET('cultivation', 'int');

		// Une carte de la Semaine, et la saisie détaillée de tout pavé ouvert en ajout, hors d'une ligne compris
		// (`opener`), ouvrent leur culture même hors de la liste de l'écran (une récolte en retard, une série close, une
		// autre semaine) : la liste ne lit que les cultures de la structure, et la carte se valide ensuite
		// (`planningHarvestWeekOrigin()`), sinon rien ne s'ouvre. Un remplacement ne rouvre que les lignes de l'écran,
		// et jamais depuis une carte, que seuls ses trois points ouvrent, en ajout.
		if(GET('origin') === 'semaine' and GET('mode') === 'replace') {
			throw new NotExpectedAction('Card in replace');
		}

		$data->cCultivation = \planning\HarvestWeekLib::get($data->eStructure, $data->week, $data->salesDays, previous: TRUE, cultivationsCard: (GET('origin') === 'semaine' or GET('mode') === 'add') ? [$cultivation] : []);

		if($data->cCultivation->offsetExists($cultivation) === FALSE) {
			throw new NotExpectedAction('Cultivation not listed this week');
		}

		$data->eCultivation = $data->cCultivation[$cultivation];

		\planning\HarvestWeekLib::prepareCrate($data->eCultivation['plant']);

		$data->date = planningHarvestWeekOrigin($data, $data->eCultivation) ?? GET('date', fn($value) => (Filter::check('date', $value) and isset($data->days[$value]) and $data->days[$value]['future'] === FALSE));

		if($data->date === NULL) {
			throw new NotExpectedAction('Invalid date');
		}

		$data->mode = GET('mode', ['add', 'replace'], 'add');

		$fw = new FailWatch();

		// Hors de la Semaine, la case d'un jour récolté dans une autre unité que celle de la semaine désigne
		// son intervention (`HarvestWeekLib::prepareTask()`), que le pavé réémet. Depuis une carte, il réémet
		// celle de la carte (`taskWeek`).
		if($data->taskWeek === []) {
			$data->eTaskChosen = \planning\HarvestWeekLib::getTaskChosen($data->eStructure, $data->eCultivation, $data->week, $_GET);
			$data->eTaskCard = $data->eTaskChosen;
		} else {
			$data->eTaskChosen = new \series\Task();
		}

		$eTaskCouple = \planning\HarvestWeekLib::getCoupleProbe($data->eStructure, $data->eCultivation);
		$eTaskCouple->build(['variety', 'harvestSize', 'harvestUnit'], $_GET);

		$fw->validate();

		// L'intervention qu'écrira la saisie, par la règle de l'écriture (`HarvestWeekLib::writeEntry()`) : une
		// autre unité sans intervention (`harvestUnit`) s'ouvre sur elle, dont la saisie montre alors les durées.
		[$data->unitOther, $eTaskEntry] = \planning\HarvestWeekLib::getTaskForChoice($data->eStructure, $data->eCultivation, $data->date, $eTaskCouple, $data->eTaskCard);

		$fw->validate();

		// La liste lit l'unité de la semaine par la règle de la semaine ; depuis une carte, une case qui désigne
		// son intervention ou une autre unité, la saisie annonce celle de l'intervention qu'elle écrira.
		if($data->unitOther !== NULL) {
			$data->eCultivation['harvestUnitWeek'] = $data->unitOther;
		} else if($data->eTaskCard->notEmpty()) {
			$data->eCultivation['harvestUnitWeek'] = \planning\HarvestWeekLib::getEntryUnit($data->eCultivation, $eTaskEntry);
		}

		$data->units = \planning\HarvestWeekLib::getEntryUnits($data->eStructure, $data->eCultivation, $data->week, $data->eCultivation['harvestUnitWeek']);

		$data->part = (get_exists('variety') or get_exists('harvestSize')) ?
			\planning\HarvestWeekLib::getPart($data->eCultivation, $eTaskCouple['variety'], $eTaskCouple['harvestSize'], $data->units) :
			[];

		$data->cUserTime = \planning\HarvestWeekLib::getTimeUsers($data->eStructure, $data->eCultivation, $data->week, $data->days, $data->mode, $eTaskEntry);

		// Un ajout part de zéro : seul un remplacement montre des durées à rapprocher de la case du jour.
		if($data->mode === 'replace') {
			$data->timeKept = \planning\HarvestWeekLib::getTimeKept($data->eCultivation, $data->part, $data->date, $data->cUserTime);
		} else {
			$data->timeKept = 0.0;
		}

		// Le jour récolté dans plusieurs unités se remplace unité par unité, la quantité ouverte gardant la sienne
		// (HN-B2c). Une saisie ouverte sur une autre unité sans intervention ne remplace qu'elle.
		if($data->mode === 'replace' and $data->unitOther === NULL) {
			$data->others = \planning\HarvestWeekLib::getOthers($data->eCultivation, $data->part, $data->date, ($data->part === []) ? $data->eCultivation['harvestUnitWeek'] : $data->part['unit']);
		} else {
			$data->others = [];
		}

		// « Supprimer » vise l'intervention désignée ou celle de la semaine (`HarvestWeekLib::deleteEntry()`),
		// jamais une unité seule.
		$data->deletable = (
			$data->mode === 'replace' and
			$data->unitOther === NULL and
			\planning\HarvestWeekLib::hasEntry($data->eCultivation, $data->part, $data->date, $data->cUserTime, $data->eTaskChosen->notEmpty())
		);

		// La récolte du stock est celle qu'écrira la saisie (`HarvestWeekLib::writeEntry()`) : l'intervention
		// désignée, sinon le couple choisi, dans l'unité de la case.
		$data->eTaskStock = \planning\HarvestStockLib::fill(\planning\HarvestStockLib::getReference(
			$data->eTaskCard->empty() ? $eTaskCouple : $data->eTaskCard,
			($data->part === []) ? $data->eCultivation['harvestUnitWeek'] : $data->part['unit']
		));

		// Un ajout dit son contenant comme « Nouvelle récolte » (M-Methodes, décidé le 2026-11-06) ; une carte ou
		// une case qui désigne son intervention écrivent dans la sienne, et un remplacement vise le jour.
		$data->eTaskMethods = ($data->mode === 'add' and $data->eTaskCard->empty()) ?
			\planning\HarvestWeekLib::getMethodsProbe($data->eStructure, $data->eCultivation) :
			new \series\Task();

		throw new ViewAction($data);

	})
	/**
	 * Le pavé ouvert hors d'une ligne de l'écran (« Partout, le pavé seul », décidé le 2026-12-08) : « Nouvelle récolte »
	 * des Récoltes et du menu, « Récolte » d'une culture cochée des Cultures, « Récolté » d'une carte de la Semaine,
	 * « Récolter » de la fiche d'assolement, « + Récolté » de la Semaine, du Jour et de l'Année, et une espèce vendue du
	 * bloc du bas. Sans culture ni espèce, la réponse est la recherche (`TaskQueryLib`), dont le choix revient ici.
	 *
	 * L'écran d'où il s'ouvre (`origin`) est l'un de ceux-là, et c'est lui seul qui dit où OK poste et ce que la
	 * route reçoit (`planningHarvestWeekOpener()`) : aucune adresse ne vient de la requête. La feuille du pavé et son
	 * script, absents hors des Récoltes, sont des fichiers fixes que la réponse pose sur la page.
	 *
	 * La semaine est celle du pavé, et sans jour passé il ne s'ouvre pas ; une carte de la Semaine ne choisit que le
	 * jour de la sienne (`pick-day`), une autre entrée la semaine et le jour (`pick`), le jour ouvert de l'écran
	 * proposé aux Récoltes. Rien ne s'écrit.
	 */
	->get('opener', function($data) {

		if($data->canHarvest === FALSE) {
			throw new NotAllowedAction();
		}

		if($data->canCreate === FALSE) {
			throw new NotExpectedAction('No harvest in a future week');
		}

		$data->origin = (GET('origin') === '') ?
			'recoltes' :
			GET('origin', ['recoltes', 'menu', 'cultures', 'semaine', 'assolement', 'taskWeek', 'taskDay', 'taskYear'], fn() => throw new NotExpectedAction('Invalid origin'));

		// La semaine de l'écran des interventions, que « + Récolté » réémet et qui borne sa réponse ; le pavé poste la
		// sienne à part (`when`)
		$data->screen = in_array($data->origin, ['recoltes', 'taskWeek', 'taskDay', 'taskYear'], TRUE) ?
			(GET('screen', fn($value) => Filter::check('week', $value)) ?? throw new NotExpectedAction('Invalid screen')) :
			NULL;

		$data->eCultivation = \series\CultivationLib::getById(GET('cultivation', '?int'), \series\CultivationLib::getHarvestWeekSelection());

		if($data->eCultivation->notEmpty()) {

			$data->eCultivation
				->validate('canWrite')
				->validateProperty('structure', $data->eStructure);

			$data->ePlant = new \plant\Plant();

		} else if(GET('plant') !== '') {

			// La Semaine et la fiche d'assolement n'écrivent que sur une culture
			if(in_array($data->origin, ['semaine', 'assolement'], TRUE)) {
				throw new NotExpectedAction('Plant not expected');
			}

			$data->ePlant = \plant\PlantLib::getById(GET('plant', 'int'))
				->validate('canRead')
				->validateProperty('structure', $data->eStructure);

		} else {

			if(in_array($data->origin, ['semaine', 'assolement'], TRUE)) {
				throw new NotExpectedAction('Nothing to open');
			}

			// La recherche suit la saisie choisie : par espèce, les séries puis les espèces (retours 29 et 86), par série,
			// les séries puis les espèces hors série (R12)
			$data->query = \planning\TaskQueryLib::getField($data->eStructure, match($data->entry) {
				\structure\Member::PLANT => \planning\TaskQueryLib::PLANT,
				\structure\Member::SERIES => \planning\TaskQueryLib::HARVEST,
			}, $data->week);

			throw new ViewAction($data, ':openerSearch');

		}

		// Une carte de la Semaine se valide sur la culture (`planningHarvestWeekOrigin()`), et propose son jour
		$date = planningHarvestWeekOrigin($data, $data->eCultivation);

		$asked = GET('date', fn($value) => (Filter::check('date', $value) and isset($data->days[$value]) and $data->days[$value]['future'] === FALSE));

		// Le jour ouvert à l'écran (`open`, `PlanningHarvest.getOpen()`), sinon aujourd'hui ou le dernier jour d'une semaine
		// passée, comme le premier jour qu'on y saisit (`getCreateDate()`)
		$open = GET('open', fn($value) => (Filter::check('date', $value) and isset($data->days[$value]) and $data->days[$value]['future'] === FALSE));

		$data->date = $asked ?? $date ?? $open ?? $data->createDate;

		$data->pick = ($data->origin === 'semaine') ? 'day' : 'week';

		[
			'unit' => $data->unit,
			'ePlant' => $data->ePlantCrate,
		] = \planning\HarvestWeekLib::getOpener($data->eStructure, $data->week, $data->eCultivation, $data->ePlant, $data->eTaskCard);

		planningHarvestWeekOpener($data);

		throw new ViewAction($data);

	})
	/**
	 * « Ajouter à un stock » d'une saisie de récolte (DG-4), relu quand la variété ou l'unité de la saisie change
	 * (`PlanningHarvestStock`), pour toutes les saisies du nouveau planning : la sonde se bâtit sur la culture ou
	 * l'espèce postée, bornée à la structure (`HarvestStockLib::getProbeForField()`). Rien ne s'écrit.
	 */
	->post('stock', function($data) {

		if($data->canHarvest === FALSE) {
			throw new NotAllowedAction();
		}

		$data->stockId = POST('stockId', fn($value) => (is_string($value) and preg_match('/^[a-z0-9-]+$/', $value) === 1), fn() => throw new NotExpectedAction('Invalid stock field'));
		$unit = \series\Task::POST('harvestUnit', 'harvestUnit', fn() => throw new NotExpectedAction('Invalid unit'));

		$data->eTaskStock = \planning\HarvestStockLib::fill(\planning\HarvestStockLib::getProbeForField(
			$data->eStructure,
			POST('cultivation', '?int'),
			POST('plant', '?int'),
			POST('variety', '?int'),
			$unit
		));

		throw new ViewAction($data);

	})
	->post('query', function($data) {

		$screen = POST('screen', [\planning\TaskQueryLib::HARVEST, \planning\TaskQueryLib::SERIES, \planning\TaskQueryLib::PLANT], fn() => throw new NotExpectedAction('Invalid screen'));

		$data->query = \planning\TaskQueryLib::get(
			$data->eStructure,
			\planning\TaskQueryLib::getField($data->eStructure, $screen, $data->week),
			POST('query'),
			more: POST('more', 'array')
		);

		throw new ViewAction($data);

	})
	->get('entry', function($data) {

		// La saisie a eu lieu ailleurs (le champ du menu ou celui d'une case) : la culture ne sert qu'à choisir ce
		// qui se relit.
		$eCultivation = \series\CultivationLib::getById(GET('cultivation', 'int'))
			->validate('canRead')
			->validateProperty('structure', $data->eStructure);

		// Une saisie dans la case d'une culture (`cell`, HN-B) ne touche que sa ligne, pourvu que la culture soit
		// listée cette semaine : sinon, comme une saisie du menu, les espèces voisines se relisent.
		$cCultivationCell = GET('cell', 'bool') ?
			\planning\HarvestWeekLib::get($data->eStructure, $data->week, $data->salesDays, previous: TRUE, cPlant: new \Collection([$eCultivation['plant']['id'] => $eCultivation['plant']])) :
			new \Collection();

		if($cCultivationCell->offsetExists($eCultivation['id'])) {

			$data->change = \planning\HarvestWeekLib::getChangeCell($cCultivationCell[$eCultivation['id']]);
			$data->cCultivation = $cCultivationCell;

		} else {

			$cPlant = \planning\HarvestWeekLib::getPlantsAround($data->eStructure, [$eCultivation['id']]);

			$data->change = \planning\HarvestWeekLib::getChangePlants($data->eStructure, $data->week, $cPlant);

			$data->cCultivation = $data->change['list'] ?
				\planning\HarvestWeekLib::get($data->eStructure, $data->week, $data->salesDays, previous: TRUE) :
				\planning\HarvestWeekLib::get($data->eStructure, $data->week, $data->salesDays, previous: TRUE, cPlant: $cPlant);

		}

		planningHarvestWeekOutside($data);

		throw new ViewAction($data);

	})
	/**
	 * La fenêtre des ventes à venir, choisie dans l'en-tête de leur colonne (V51) : la préférence qu'écrit aussi
	 * la roue du planning (`taskWeek:doSalesDays`), dont l'écriture se reprend ici, l'accueil compris. La réponse
	 * ne redessine que l'en-tête et la case des ventes de chaque espèce de la semaine, le stock ne dépendant pas
	 * de la fenêtre. Ventes éteintes depuis un autre onglet, la préférence s'écrit sans rien relire, et la
	 * réponse recharge la liste restée dans l'ancienne forme (`PlanningHarvest.align()`).
	 */
	->post('doSalesDays', function($data) {

		if(OTF_DEMO) {
			throw new \FailAction('user\User::demo.write');
		}

		$data->eMember->validate('canSelf');

		$fw = new FailWatch();

		$data->eMember->build(['viewPlanningSalesDays'], $_POST);

		$fw->validate();

		\structure\MemberLib::update($data->eMember, ['viewPlanningSalesDays']);

		\planning\DashboardLib::forgetSales($data->eStructure, \user\ConnectionLib::getOnline());

		$data->soldByPlant = [];

		// Le constructeur a lu la fenêtre avant l'écriture.
		if($data->canSales) {
			planningHarvestWeekSalesWindow($data);
		}

		// L'écran par espèce se recharge (`PlanningHarvest.align()`) : la réponse ne vise que la liste par série
		if($data->canSales and $data->entry === \structure\Member::SERIES) {

			$cCultivation = \planning\HarvestWeekLib::get($data->eStructure, $data->week, $data->salesDays, previous: TRUE);

			// Les séries d'une espèce portent toutes ses ventes (`HarvestWeekLib::prepareSales()`) : la dernière lue
			// vaut pour l'intertitre.
			if($data->sales) {
				foreach($cCultivation as $eCultivation) {
					$data->soldByPlant[$eCultivation['plant']['id']] = $eCultivation['sales']['sold'];
				}
			}

			// Le bloc du bas suit la fenêtre neuve
			$cPlantOutside = \planning\HarvestWeekLib::getOutside($data->eStructure, $data->week, $data->salesDays);

			planningHarvestWeekSold($data, planningHarvestWeekPlants($cCultivation, $cPlantOutside));

			$data->cCultivationListed = $cCultivation;
			$data->cPlantOutsideListed = $cPlantOutside;

		}

		throw new ViewAction($data);

	})
	->post('doHarvest', function($data) {

		if(POST('plant') !== '') {
			planningHarvestWeekWriteOutside($data);
		}

		// La culture n'est que le parent de l'écriture : elle se valide en droit seulement, comme dans
		// `series/page/task.p.php`. L'intervention et le temps, qui s'écrivent, valident leur paire dans `writeEntry()`.
		$eCultivation = \series\CultivationLib::getById(POST('cultivation', 'int'))
			->validate('canWrite')
			->validateProperty('structure', $data->eStructure);

		// La case ou l'unité de « Nouvelle récolte » qui désigne son intervention (`HarvestWeekLib::getTaskChosen()`).
		$fw = new FailWatch();

		$eTaskChosen = \planning\HarvestWeekLib::getTaskChosen($data->eStructure, $eCultivation, $data->week, $_POST);

		$input = \planning\HarvestWeekLib::getKeypadInput($_POST);

		$fw->validate();

		[$cPlant, $cCultivationBefore] = planningHarvestWeekBefore($data, $eCultivation);

		$entry = \planning\HarvestWeekLib::writeEntry($data->eStructure, $eCultivation, $data->days, $input, $eTaskChosen, others: TRUE);

		$data->ePlantCrate = planningHarvestWeekCratePosted($eCultivation['plant']);

		[
			'date' => $date,
			'mode' => $data->mode,
			'eTaskCouple' => $eTaskCouple,
		] = $entry;

		$data->keypad = POST('keypad', 'bool');
		// Seules ces origines changent la réponse (S2) : une autre ne vaut rien
		$data->origin = POST('origin', ['recoltes', 'menu', 'cultures'], '');
		$data->screen = POST('screen', fn($value) => Filter::check('week', $value));

		planningHarvestWeekAfter($data, $eCultivation, $cPlant, $cCultivationBefore);

		$data->eCultivationNext = POST('focusNext', 'bool') ?
			\planning\HarvestWeekLib::getNextAround($data->eStructure, $data->week, $data->cCultivation, $eCultivation, $cPlant) :
			new \series\Cultivation();

		$data->written = \planning\HarvestWeekLib::getWritten($cCultivationBefore, $data->cCultivation, $eCultivation, $date, $eTaskCouple);

		throw new ViewAction($data);

	})
	/**
	 * La suppression du pavé ouvert en remplacement, Récolté vidé puis OK : la quantité du jour et le temps que la
	 * saisie montre ce jour-là. Le lien ne poste que ce qui désigne la case, jamais une quantité ni une durée, et
	 * l'écriture est celle d'un remplacement (`HarvestWeekLib::deleteEntry()`). La réponse est celle d'une saisie :
	 * les lignes que l'écriture change, et le pavé se referme.
	 */
	->post('doHarvestDelete', function($data) {

		if(POST('plant') !== '') {
			planningHarvestWeekWriteOutside($data, delete: TRUE);
		}

		$eCultivation = \series\CultivationLib::getById(POST('cultivation', 'int'))
			->validate('canWrite')
			->validateProperty('structure', $data->eStructure);

		$fw = new FailWatch();

		$eTaskChosen = \planning\HarvestWeekLib::getTaskChosen($data->eStructure, $eCultivation, $data->week, $_POST);

		$fw->validate();

		[$cPlant, $cCultivationBefore] = planningHarvestWeekBefore($data, $eCultivation);

		\planning\HarvestWeekLib::deleteEntry($data->eStructure, $eCultivation, $data->week, $data->days, $_POST, $eTaskChosen);

		$data->keypad = POST('keypad', 'bool');
		$data->origin = '';
		$data->screen = NULL;
		$data->written = [];

		planningHarvestWeekAfter($data, $eCultivation, $cPlant, $cCultivationBefore);

		$data->eCultivationNext = new \series\Cultivation();

		throw new ViewAction($data, ':doHarvest');

	})
	/**
	 * « Récolter » sur les séries cochées (DG-2), au pavé de la Semaine et du Jour du planning
	 * (`planning/taskWeek:batchHarvest`), dans l'unité des lignes, qui ne se choisit pas. Le jour se choisit sous
	 * la tête, proposé sur celui que l'écran a ouvert, à défaut celui d'une ligne (`proposed`, `HarvestWeekLib::getDays()`).
	 */
	->get('batchHarvest', function($data) {

		[, $cTaskCouple] = planningHarvestWeekBatch($data, GET('ids', 'array'));

		$data->eCultivationChoice = \planning\HarvestWeekLib::getBatchChoices($cTaskCouple);

		[$data->cTaskBatch, $unit] = planningHarvestWeekBatchTasks($data, $cTaskCouple);

		// Le jour ouvert et le jour proposé se lisent dans les jours de l'écran, avant que `TaskBatchLib::getHarvestPanel()`
		// ne pose les siens. Une semaine passée peut n'avoir aucun jour ouvert, mais en propose toujours un.
		$open = array_find_key($data->days, fn($day) => $day['open']);
		$proposed = array_find_key($data->days, fn($day) => $day['proposed']);

		[
			'days' => $data->days,
			'distributions' => $data->distributions,
			'distribution' => $data->distribution,
			'unit' => $data->unit,
			'ePlant' => $data->ePlant,
			'tasksByUnit' => $data->tasksByUnit,
			'eTaskStock' => $data->eTaskStock,
		] = \planning\TaskBatchLib::getHarvestPanel($data->cTaskBatch, $data->week, $unit);

		// Les bases se partagent après que `TaskBatchLib::getHarvestPanel()` les a posées (`TaskBatchLib::fillTimes()`), avant le rendu qui les lit.
		\planning\HarvestWeekLib::fillBatchBases($data->cTaskBatch);

		$data->date = $proposed;
		// Le jour se choisit sous la tête. Il ne change que le jour récolté : `open` reste celui de l'écran, sur lequel la
		// réponse redessine les lignes (`PlanningHarvestKeypad.pickDay()`)
		$data->pick = TRUE;
		$data->cUserTime = \planning\TaskCreateLib::getTimeUsers($data->eStructure, $data->week);

		$data->page = 'harvestWeek';
		$data->post = [
			'open' => $open,
		];

		throw new ViewAction($data, 'planning/taskWeek:batchHarvest');

	})
	/**
	 * Le couple choisi dans « Récolter » aux Récoltes (HM2) : ce qui en dépend se redessine, et la saisie reste dans
	 * le pavé. La saisie d'avant se calcule sur les couples cochés, celle d'après sur le couple choisi, et la vue ne
	 * remplace la répartition et l'unité du pavé que si ce qu'elles offrent a changé. La clé choisie se garde si elle
	 * vaut encore.
	 */
	->get('batchHarvestChoice', function($data) {

		[, $cTaskCouple] = planningHarvestWeekBatch($data, GET('ids', 'array'));

		$eCultivationChoice = \planning\HarvestWeekLib::getBatchChoices($cTaskCouple);

		[$cTaskBefore, $unitBefore] = planningHarvestWeekBatchTasks($data, $cTaskCouple);

		\planning\TaskBatchLib::fillTimes($cTaskBefore, $data->week);
		[$distributionsBefore] = \planning\TaskBatchLib::getHarvestDistributions($cTaskBefore);

		\planning\HarvestWeekLib::applyBatchCouple($cTaskCouple, $eCultivationChoice, $_GET);

		[$data->cTaskBatch, $unit] = planningHarvestWeekBatchTasks($data, $cTaskCouple);

		[
			'distributions' => $data->distributions,
			'distribution' => $data->distribution,
			'unit' => $data->unit,
			'ePlant' => $data->ePlant,
			'tasksByUnit' => $data->tasksByUnit,
			'eTaskStock' => $data->eTaskStock,
		] = \planning\TaskBatchLib::getHarvestPanel($data->cTaskBatch, $data->week, $unit);

		\planning\HarvestWeekLib::fillBatchBases($data->cTaskBatch);

		if(in_array(GET('distribution'), $data->distributions, TRUE)) {
			$data->distribution = GET('distribution');
		}

		$data->distributionChanged = ($data->distributions !== $distributionsBefore);
		// Les Récoltes fixent l'unité (`HarvestWeekLib::getBatchUnit()`), qui n'en offre alors pas d'autre : la
		// liste d'unités du champ ne change qu'avec elle.
		$data->quantityChanged = ($data->unit !== $unitBefore);
		$data->timeShare = $data->eStructure->hasTime();
		// Une seule ligne n'a ni parts ni répartition à l'écran (`TaskBatchUi::getHarvestDetail()`).
		$data->linesShown = ($data->cTaskBatch->count() > 1);

		throw new ViewAction($data);

	})
	/**
	 * La récolte s'ajoute à chaque série le jour choisi (`TaskBatchLib::writeHarvests()`), une série sans
	 * intervention de récolte cette semaine en recevant une, comme la saisie d'une case. La réponse est celle
	 * d'une saisie : les lignes que l'écriture change (`HarvestWeekLib::getChange()`), aucune n'étant forcée.
	 */
	->post('doBatchHarvest', function($data) {

		[, $cTaskCouple, $cPlant, $cCultivationBefore] = planningHarvestWeekBatch($data, POST('ids', 'array'));

		\planning\HarvestWeekLib::applyBatchCouple($cTaskCouple, \planning\HarvestWeekLib::getBatchChoices($cTaskCouple), $_POST);

		[$cTask, $unit] = planningHarvestWeekBatchTasks($data, $cTaskCouple);

		$eUser = \user\ConnectionLib::getOnline();

		if($data->eStructure->hasTime()) {
			new \series\Timesheet([
				'structure' => $data->eStructure,
				'user' => $eUser,
			])->validate('canWrite', 'acceptWrite');
		}

		\planning\TaskBatchLib::fillTimes($cTask, $data->week);
		\planning\HarvestWeekLib::fillBatchBases($cTask);

		// Les minutes de la case Temps du pavé, en heures de la personne connectée
		$fw = new FailWatch();

		$input = \planning\HarvestWeekLib::getKeypadInput($_POST);

		$fw->validate();

		$harvest = \planning\TaskBatchLib::prepareHarvests($data->eStructure, $cTask, $data->week, $input, $unit);

		\planning\TaskBatchLib::writeHarvests($harvest);

		$data->cCultivation = \planning\HarvestWeekLib::get($data->eStructure, $data->week, $data->salesDays, previous: TRUE, cPlant: $cPlant);
		$data->change = \planning\HarvestWeekLib::getChange($cCultivationBefore, $data->cCultivation, new \series\Cultivation());

		planningHarvestWeekOutside($data);

		throw new ViewAction($data);

	})
	/**
	 * Les récoltes du jour ouvert d'une espèce, dans une feuille (`HarvestPlantUi::getDaySheet()`) : chacune s'y reprend
	 * par le pavé en remplacement, comme à l'écran par série. Une lecture, que le droit de saisir borne comme la saisie.
	 */
	->get('day', function($data) {

		if($data->canHarvest === FALSE) {
			throw new NotAllowedAction();
		}

		$data->ePlant = \plant\PlantLib::getById(GET('plant', 'int'))
			->validate('canRead')
			->validateProperty('structure', $data->eStructure);

		// Les caisses de l'espèce, que le pavé de chaque récolte du jour propose après les kilos
		\planning\HarvestWeekLib::prepareCrate($data->ePlant);

		$data->date = array_find_key($data->days, fn($day) => $day['open']) ?? throw new NotExpectedAction('No open day');

		planningHarvestPlant($data, new \Collection([$data->ePlant['id'] => $data->ePlant]));

		// « Associer », sous le hors série d'une espèce sans série qui reçoit (`HarvestPlantUi::getDaySheet()`)
		$data->cCultivationAssociate = array_any($data->rows, fn($row) => $row['receiving'] !== []) ?
			NULL :
			(\planning\HarvestPlantLib::getAssociate($data->eStructure, $data->week, new \Collection([$data->ePlant['id'] => $data->ePlant]))[$data->ePlant['id']] ?? new \Collection());

		throw new ViewAction($data);

	})
	/**
	 * La saisie d'une ligne de l'écran par espèce, en ajout : elle se répartit entre les séries qui reçoivent
	 * (`HarvestPlantLib::getSharesAfterMore()`), dans l'unité du pavé quelle que soit la leur, ou part hors série quand
	 * l'espèce n'en a pas. Le temps de la case Temps,
	 * ou celui de chaque personne de la saisie détaillée, s'écrit ensuite sur les récoltes du jour qu'elle laisse
	 * (`HarvestPlantLib::writeTime()`), et ses méthodes s'y ajoutent (`writeMethods()`).
	 */
	->post('doHarvestSpecies', function($data) {

		[$ePlant, , , $data->days, $rowsBefore] = \planning\HarvestPlantLib::writeSpecies($data->eStructure, $data->week, $_POST);

		$data->origin = POST('origin', ['recoltes', 'menu', 'cultures'], '');
		$data->screen = POST('screen', fn($value) => Filter::check('week', $value));

		planningHarvestPlantAfter($data, $ePlant, $rowsBefore);

		throw new ViewAction($data, ':doHarvestPlant');

	})
	/**
	 * Le « + » d'une série du détail : la part de la série prend l'ajout, négatif pour un retrait jusqu'à sa part du
	 * jour, et les autres ne bougent pas. Quand le jour s'écarte alors de la répartition automatique du nouveau total,
	 * le cadenas de chaque série du jour s'ouvre ; un ajout qui retombe sur cette répartition les laisse fermés. Le temps
	 * et les méthodes de la saisie détaillée ne vont qu'aux récoltes du jour de la série.
	 */
	->post('doHarvestSeries', function($data) {

		[$ePlant, $unit, $date] = planningHarvestPlantInput($data);

		[$row, $cultivation] = planningHarvestPlantSeries($data, $ePlant, $unit);
		$rowsBefore = $data->rows;

		$fw = new FailWatch();

		$cTimesheet = \planning\HarvestPlantLib::buildTime($data->eStructure, $date, $_POST['time'] ?? NULL);
		$methods = \planning\HarvestPlantLib::buildMethods($data->eStructure, $_POST['methods'] ?? NULL);

		$eTask = new \series\Task();
		$eTask->build(['harvestMore'], $_POST, new \PropertyList('week'));

		$fw->validate();

		[$ePlantCrate, $more, $input] = \planning\HarvestPlantLib::buildMore($ePlant, $unit, $eTask['harvestMore'], $_POST);

		$fw->validate();

		$shares = \planning\HarvestPlantLib::getSharesAfterSeries($row, $cultivation, $more);

		if($shares === NULL) {
			\series\Task::fail('harvestMore.day');
			$fw->validate();
		}

		\planning\HarvestPlantLib::checkTime($cTimesheet, $row['shares'][$cultivation] + $more);

		$fw->validate();

		\planning\HarvestWeekLib::writeEntries($data->eStructure, $ePlant, $unit, $data->days, $date, $row['cCultivation'], $shares, $row['total'], $input, $ePlantCrate, $more);

		$fw->validate();

		\planning\HarvestPlantLib::writeTime($data->eStructure, $ePlant, $unit, $date, [$cultivation], $cTimesheet);
		\planning\HarvestPlantLib::writeMethods($data->eStructure, $ePlant, $unit, $date, [$cultivation], $methods);

		$fw->validate();

		planningHarvestPlantAfter($data, $ePlant, $rowsBefore);

		throw new ViewAction($data, ':doHarvestPlant');

	})
	/**
	 * Le cadenas ouvert d'une série : le jour entier revient à la répartition automatique. Le jour réglé à la main se
	 * lit à l'écart d'une part au moins à cette répartition (`HarvestPlantLib::getSharesSet()`), sans dire laquelle a
	 * été touchée : le jour ne revient à la règle qu'entier.
	 */
	->post('doHarvestRelease', function($data) {

		[$ePlant, $unit, $date] = planningHarvestPlantInput($data);

		[$row, $cultivation] = planningHarvestPlantSeries($data, $ePlant, $unit);
		$rowsBefore = $data->rows;

		$fw = new FailWatch();

		\planning\HarvestWeekLib::writeEntries($data->eStructure, $ePlant, $unit, $data->days, $date, $row['cCultivation'], $row['auto'], $row['total']);

		$fw->validate();

		planningHarvestPlantAfter($data, $ePlant, $rowsBefore);

		throw new ViewAction($data, ':doHarvestPlant');

	})
	/**
	 * « Associer » : une série de l'espèce, parmi celles que le menu propose, prend la semaine dans sa période de récolte
	 * prévue (décidé le 2026-11-30), et les récoltes hors série de l'espèce de la semaine passent sur elle.
	 */
	->post('doAssociate', function($data) {

		if($data->canHarvest === FALSE) {
			throw new NotAllowedAction();
		}

		$ePlant = \plant\PlantLib::getById(POST('plant', 'int'))
			->validate('canRead')
			->validateProperty('structure', $data->eStructure);

		$associate = \planning\HarvestPlantLib::getAssociate($data->eStructure, $data->week, new \Collection([$ePlant['id'] => $ePlant]));

		$cultivation = POST('cultivation', 'int');

		if(
			isset($associate[$ePlant['id']]) === FALSE or
			$associate[$ePlant['id']]->offsetExists($cultivation) === FALSE
		) {
			throw new NotExpectedAction('Cultivation not proposed');
		}

		$eCultivation = $associate[$ePlant['id']][$cultivation]
			->validate('canWrite', 'acceptUpdate')
			->validateProperty('structure', $data->eStructure);

		// La récolte et la période prévue changent ensemble, ou pas du tout.
		\series\Task::model()->beginTransaction();

			\series\TaskLib::attachOutside($data->eStructure, $ePlant, $data->week, $eCultivation);
			\series\CultivationLib::addHarvestWeekExpected($eCultivation, $data->week);

		\series\Task::model()->commit();

		planningHarvestPlant($data);

		$data->list = TRUE;
		$data->detail = '';

		throw new ViewAction($data, ':doHarvestPlant');

	});
?>
