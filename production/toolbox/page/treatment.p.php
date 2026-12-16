<?php
new Page(function($data) {

		\structure\StructureLib::load($data, parameterName: 'id');

		$data->eStructure->validate('canWrite');

		$data->eAction = \toolbox\TreatmentLib::getAction($data->eStructure);

		// L'état du carnet voyage dans l'adresse, et le panneau « + Produit » le réémet pour rendre le carnet tel qu'il était.
		$data->year = INPUT('year', 'int', \Clock::year());

		$ePlant = \plant\PlantLib::getById(INPUT('plant'));
		$eTool = \work\ToolLib::getById(INPUT('tool'));

		if($ePlant->notEmpty()) {
			$ePlant->validateProperty('structure', $data->eStructure);
		}

		if($eTool->notEmpty()) {
			$eTool->validateProperty('structure', $data->eStructure);
		}

		$data->search = new Search([
			'plant' => $ePlant,
			'tool' => $eTool,
			'without' => INPUT('without', 'bool'),
		]);

	})
	->get('/ferme/{id}/outils/traitement', function($data) {

		$data->toolsFavorite = \toolbox\ToolLib::getFavorites($data->eStructure);
		$data->years = \toolbox\TreatmentLib::getYears($data->eStructure, $data->eAction);

		[
			'cTask' => $data->cTask,
			'tasksByMonth' => $data->tasksByMonth,
			'cTaskWithout' => $data->cTaskWithout
		] = \toolbox\TreatmentLib::getBook($data->eStructure, $data->eAction, $data->year, $data->search);

		// La carte de reprise mène à la modification d'un matériel, que seul `work\Tool::canWrite()` ouvre.
		$data->eToolReprise = $data->eStructure->canManage() ? \toolbox\TreatmentLib::getToolReprise($data->eStructure, $data->eAction, $data->cTaskWithout) : new \work\Tool();

		// Sans produit, l'accueil présente le carnet, à moins qu'un matériel noté sur des traitements
		// puisse en devenir un : le carnet s'ouvre alors sur la carte qui le propose. Tous les liens du
		// carnet portent l'année, son bouton compris : une fois ouvert, il le reste, même vide.
		$data->start = (
			get_exists('year') === FALSE and
			\toolbox\TreatmentLib::hasProducts($data->eStructure) === FALSE and
			$data->eToolReprise->empty()
		);

		throw new ViewAction($data);

	})
	/**
	 * Le panneau « Nouvelle intervention » ouvert par « Saisir un traitement » (`origin=registre`). La structure
	 * n'y est validée qu'en membre : le droit du planning se garde ici. Une intervention neuve peut ouvrir une année
	 * comme compléter le carnet, donc le registre se recharge en entier.
	 */
	->post('doCreate', function($data) {

		if(new \series\Task(['structure' => $data->eStructure])->canCreate() === FALSE) {
			throw new NotAllowedAction();
		}

		$when = POST('when', fn($value) => Filter::check('week', $value)) ?? throw new NotExpectedAction('Invalid week');

		\planning\TaskCreateLib::createCollection($data->eStructure, $when, $_POST);

		throw new ReloadAction();

	})
	->get('updateProduct', function($data) {

		$data->cTaskSelected = \toolbox\TreatmentLib::getTasksByIds($data->eStructure, $data->eAction, GET('ids', 'array'));

		if($data->cTaskSelected->empty()) {
			throw new NotExpectedAction('No task');
		}

		$data->cTaskSelected->validate('canWrite');

		$data->eTask = \toolbox\TreatmentLib::getProductTask($data->eStructure, $data->eAction, $data->cTaskSelected);

		throw new ViewAction($data);

	})
	->post('doUpdateProduct', function($data) {

		$data->cTaskSelected = \toolbox\TreatmentLib::getTasksByIds($data->eStructure, $data->eAction, POST('ids', 'array'));

		if($data->cTaskSelected->empty()) {
			throw new NotExpectedAction('No task');
		}

		$data->cTaskSelected->validate('canWrite');

		$fw = new FailWatch();

		// Un produit pris dans le catalogue ou créé depuis la recherche devient un matériel à la
		// première écriture : les suivantes reçoivent ce matériel, sans quoi un produit créé le serait
		// une fois par traitement, et refusé en doublon dès le deuxième.
		$input = $_POST;

		$many = ($data->cTaskSelected->count() > 1);

		foreach($data->cTaskSelected as $eTask) {

			// Chaque traitement reçoit son propre complément, et seul le produit passe au suivant.
			$inputTask = $many ? \toolbox\TreatmentLib::getTreatmentInput($eTask, $input) : $input;

			$eTask['structure'] = $data->eStructure;
			$eTask->build(['products', 'treatment'], $inputTask);

			$fw->validate();

			// Le panneau sert à choisir un produit : il ne retire jamais celui d'un traitement. La question
			// se pose après le contrôle de build(), dont un refus laisse les produits sans valeur.
			if($eTask['products'] === [] and $eTask['eToolNew']->empty() and $eTask['ePhytoNew']->empty()) {
				\series\Task::fail('products.required', wrapper: 'products');
				$fw->validate();
			}

			\series\TaskLib::update($eTask, ['products', 'treatment']);

			$input['products'] = $eTask['products'];

		}

		[
			'cTask' => $data->cTask,
			'tasksByMonth' => $data->tasksByMonth,
			'cTaskWithout' => $data->cTaskWithout
		] = \toolbox\TreatmentLib::getBook($data->eStructure, $data->eAction, $data->year, $data->search);

		throw new ViewAction($data);

	})
	->get('downloadPdf', function($data) {

		$filename = \toolbox\TreatmentPdfUi::getFilename($data->year);
		$content = \main\PdfLib::build('/toolbox/treatment:getPdf?'.http_build_query(['id' => $data->eStructure['id']] + \toolbox\TreatmentUi::getState($data->year, $data->search)), $filename, footer: \main\PdfUi::getPagingFooter());

		if($content === NULL) {
			throw new NotExistsAction();
		}

		throw new PdfAction($content, $filename);

	})
	->get('exportCsv', function($data) {

		$data->eStructure->validate('canManage');

		['cTask' => $cTask] = \toolbox\TreatmentLib::getBook($data->eStructure, $data->eAction, $data->year, $data->search);

		\toolbox\TreatmentLib::fillExport($data->eStructure, $cTask);

		$export = new \toolbox\TreatmentUi()->getExport($data->eStructure, $cTask);
		array_unshift($export, new \toolbox\TreatmentUi()->getExportHeader());

		throw new CsvAction($export, 'registre-phytosanitaire-'.$data->year.'.csv');

	});

// Le PDF se rend par une seconde requête, celle du navigateur sans tête de `main\PdfLib::build()`,
// qui n'est connecté sous aucun compte : sa page est une adresse signée (`remote()`), hors du `Page`
// de l'écran dont la garde demande un membre. L'espèce et le produit de la recherche se bornent
// donc ici à la structure, sans compter sur le contrôle que `downloadPdf` a fait avant de réémettre.
new \structure\StructurePage()
	->remote('getPdf', 'selling', function($data) {

		\structure\StructureLib::connectDatabase($data->e);

		$data->eAction = \toolbox\TreatmentLib::getAction($data->e);
		$data->year = GET('year', 'int');

		$ePlant = \plant\PlantLib::getById(GET('plant'));
		$eTool = \work\ToolLib::getById(GET('tool'));

		if($ePlant->notEmpty()) {
			$ePlant->validateProperty('structure', $data->e);
		}

		if($eTool->notEmpty()) {
			$eTool->validateProperty('structure', $data->e);
		}

		[
			'cTask' => $data->cTask,
			'cTaskWithout' => $data->cTaskWithout
		] = \toolbox\TreatmentLib::getBook($data->e, $data->eAction, $data->year, new Search([
			'plant' => $ePlant,
			'tool' => $eTool,
		]));

		$data->tasksByMonth = \toolbox\TreatmentLib::getRegister($data->cTask);

		throw new ViewAction($data);

	});
?>
