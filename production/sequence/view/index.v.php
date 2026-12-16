<?php
new AdaptativeView('sequence', function($data, StructureTemplate $t) {

	$t->canonical = \structure\StructureUi::urlCultivationSequences($data->eStructure);
	$t->title = s("Itinéraires techniques de {value}", $data->eStructure['name']);

	$t->nav = 'cultivation';
	$t->subNav = 'sequence';

	$search = '';
	$create = '';

	// ⚠️ La loupe se cache quand il n'y a **rien à chercher**, et non quand on n'a pas le
	// droit d'écrire : chercher n'est pas écrire, et un lecteur a le droit de chercher dans ce
	// qu'il peut lire. La condition est donc celle du contenu, la même que le bloc principal
	// plus bas : sur une ferme sans aucun itinéraire, elle ouvrait une recherche sur rien.
	if($data->ccCrop->notEmpty() or $data->emptySearch === FALSE) {

		$search = new \sequence\SequenceUi()->getOmnibox($data->eStructure, $data->search, $data->count);

		// Sur une liste vide, la création est le geste de l'état vide, plus bas, et l'en-tête ne la double pas
		if($data->eStructure->canManage()) {
			$create = \main\DesignUi::getCreateButton('/sequence/sequence:create?structure='.$data->eStructure['id'], s("Nouvel itinéraire"));
		}

	}

	$t->mainTitle = \main\DesignUi::getPageHeader(
		s("Itinéraires techniques"),
		create: $create,
		search: $search
	);

	if($data->ccCrop->notEmpty() or $data->emptySearch === FALSE) {

		echo new \sequence\SequenceUi()->getTabs($data->eStructure, $data->search, $data->sequences);
		echo new \sequence\SequenceUi()->getListByPlants($data->eStructure, $data->ccCrop, $data->cActionMain, $data->search);

	} else {

		// ⚠️ Le titre et le texte n'étaient pas gardés, seul le bouton l'était : un lecteur sans
		// droit lisait « Créez les itinéraires techniques de votre ferme » sans aucun moyen de les
		// créer, sur une ferme qui n'est pas la sienne. Garder le bouton et laisser la phrase est
		// le pire des deux états — l'écran demande un geste et le retire.
		if($data->eStructure->canManage()) {

			$start = '<p>'.s("Un itinéraire technique contient la liste des interventions à réaliser pour une culture, de la préparation à la récolte.").'</p>';
			$start .= '<p><b>'.s("Si vous débutez avec {siteName}, il est recommandé de ne pas utiliser cette fonctionnalité tout de suite.").'</b></p>';

			echo \main\DesignUi::getStartPoster(
				title: s("Créez les itinéraires techniques de votre ferme"),
				word: s("itinéraires techniques"),
				content: $start,
				buttons: '<a href="/sequence/sequence:create?structure='.$data->eStructure['id'].'" class="btn btn-primary btn-xl">'.s("Créer un itinéraire technique").'</a>',
				friend: 'mille-pattes',
				friendAbove: TRUE
			);

		} else {

			echo \main\DesignUi::getEmptyRead(
				$data->eStructure,
				s("Aucun itinéraire technique n'a encore été créé, et seul un responsable de la structure peut en créer."),
				s("Cette ferme n'a pas encore créé d'itinéraire technique.")
			);

		}

	}

});

new JsonView('query', function($data, AjaxTemplate $t) {

	$t->push('results', \main\OmniboxUi::getSearchResults(
		\sequence\SequenceUi::getSearchQuery($data->search),
		\sequence\SequenceUi::getSearchFields($data->search, $data->searchPlant, $data->searchTool),
		\sequence\SequenceUi::urlSearch($data->eStructure, $data->search->get('status')),
		$data->query
	));

});
?>
