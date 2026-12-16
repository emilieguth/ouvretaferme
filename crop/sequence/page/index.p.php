<?php
new Page(function($data) {

		\structure\StructureLib::load($data, parameterName: 'id');

		// La recherche de la liste, lue à l'identique par la page (GET) et par sa route de suggestions (POST), qui en
		// reçoit les critères et l'onglet dans son corps. Un id d'une autre structure y retombe vide.
		$data->search = new Search([
			'plant' => \plant\PlantLib::getByStructure($data->eStructure, id: INPUT('plant')),
			'name' => INPUT('name'),
			'use' => INPUT('use', [\sequence\Sequence::BED, \sequence\Sequence::BLOCK]),
			'status' => INPUT('status', [\sequence\Sequence::ACTIVE, \sequence\Sequence::CLOSED], \sequence\Sequence::ACTIVE),
			'tool' => \work\ToolLib::getByStructure($data->eStructure, id: INPUT('tool')),
		]);

	})
	->get(['/ferme/{id}/itineraires', '/ferme/{id}/itineraires/{status}'], function($data) {

		$data->sequences = \sequence\SequenceLib::countByStructure($data->eStructure);

		if(
			get_exists('status') and
			$data->sequences[\sequence\Sequence::CLOSED] === 0
		) {
			throw new RedirectAction(\structure\StructureUi::urlCultivationSequences($data->eStructure));
		}

		$data->emptySearch = $data->search->empty(['status']);

		$data->cActionMain = \work\ActionLib::getMainByStructure($data->eStructure);
		$data->ccCrop = \sequence\CropLib::getByStructure($data->eStructure, $data->cActionMain, TRUE, search: $data->search);
		$data->count = count(array_unique($data->ccCrop->getColumnCollection('sequence')->getIds()));

		throw new ViewAction($data, ':sequence');

	})
	->post('query', function($data) {

		$data->query = POST('query');

		// Les catalogues d'espèces et de matériel restent fermés à qui lit la structure sans y écrire, comme
		// l'autocomplétion qui les servait avant ; le matériel est celui que la page retient, sans les produits.
		if($data->eStructure->canWrite()) {

			$data->searchPlant = fn(string $query) => \plant\PlantLib::getFromQuery($query, $data->eStructure, properties: ['id', 'name'])->makeArray(function(\plant\Plant $ePlant, &$key) {
				$key = $ePlant['id'];
				return $ePlant['name'];
			});

			$data->searchTool = fn(string $query) => \work\ToolLib::getByStructure($data->eStructure, search: new \Search(['name' => $query]))->makeArray(function(\work\Tool $eTool, &$key) {
				$key = $eTool['id'];
				return $eTool['name'];
			});

		} else {
			$data->searchPlant = fn(string $query) => [];
			$data->searchTool = fn(string $query) => [];
		}

		throw new ViewAction($data);

	});

?>
