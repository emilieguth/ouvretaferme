<?php
/**
 * Les écrans des notes vivent sous Bureau, sans univers : aucun `$t->nav`, comme l'accueil. C'est
 * `$t->homeNav` qui garde le groupe Bureau ouvert et y choisit l'entrée « Notes ».
 */
new AdaptativeView('/ferme/{id}/notes', function($data, StructureTemplate $t) {

	$t->title = s("Notes de {value}", $data->eStructure['name']);
	$t->canonical = \note\NoteUi::urlStructure($data->eStructure);
	$t->homeNav = 'note';

	$noteUi = new \note\NoteUi();

	if($data->featureOffer !== []) {
		$t->mainTitle = \main\DesignUi::getPageHeader(s("Notes"), tools: \note\NoteUi::getExportLink($data->eStructure, $data->hasExport));
		echo $noteUi->getLocked($data->eStructure, $data->featureOffer);
		return;
	}

	$t->mainTitle = \main\DesignUi::getPageHeader(s("Notes"));

	echo \dashboard\DashboardUi::getOpening('note', $data->isOpening);
	echo $noteUi->getTabs($data->eStructure, $data->cNotebook, $data->counts, $data->search, $data->listed, $data->isTabEmpty, $data->page, $data->eNoteCreate, $data->eNotebookCreate);
	echo $noteUi->getList($data->eStructure, $data->cNote, $data->cNotebook, $data->counts, $data->search, $data->isTabEmpty, $data->page, $data->nPage, $data->eNoteCreate);

	if($data->eNoteOpened->notEmpty()) {
		echo $noteUi->getOpened($data->eNoteOpened, $data->search, $data->page);
	}

});

new AdaptativeView('panel', function($data, PanelTemplate $t) {
	return new \note\NoteUi()->getPanel($data->eStructure, $data->e, $data->list);
});

new JsonView('queryFilter', function($data, AjaxTemplate $t) {
	$t->push('results', \note\NoteUi::getFilterSuggestions($data->eStructure, $data->cTarget, $data->notebook));
});

new JsonView('queryTarget', function($data, AjaxTemplate $t) {
	$t->push('results', \note\NoteUi::getTargetSuggestions($data->cTarget));
});

new AdaptativeView('updateTargets', function($data, PanelTemplate $t) {
	return new \note\NoteUi()->updateTargets($data->e, $data->list);
});

new AdaptativeView('create', function($data, PanelTemplate $t) {
	return new \note\NoteUi()->create($data->e, $data->list, $data->origin);
});

new JsonView('doCreateTarget', function($data, AjaxTemplate $t) {

	$t->ajaxRedirect($data->url, purgeLayers: TRUE);
	$t->js()->success('note', 'Note::created');

});

/**
 * La note créée depuis la liste y brille à son arrivée, dans l'onglet que la page a choisi.
 */
new JsonView('doCreate', function($data, AjaxTemplate $t) {

	$t->ajaxRedirect(\note\NoteUi::urlList($data->eStructure, $data->listCreated), purgeLayers: TRUE);
	$t->js()->success('note', 'Note::created');
	$t->js()->highlight(['#'.\note\NoteUi::getCardId($data->e)]);

});

/**
 * Une note modifiée ou supprimée depuis son panneau, ou ses rattachements changés dans le leur, avec ce
 * que le geste change de la liste restée dessous, dans la granularité que la page a choisie
 * (`$prepareListChange`, note.p.php).
 *
 * Modifiée dans son panneau, la note s'y redessine sur place, et l'onglet du navigateur prend son
 * titre : la rouvrir par `pushPanel()` l'empilerait une seconde fois dans l'historique, et le retour
 * arrière ne la fermerait plus. Supprimée, son panneau se referme. Ses rattachements enregistrés, leur
 * panneau se ferme, et le panneau de la note dessous ne reprend que leur branche : ce qu'on y a changé
 * sans l'enregistrer reste.
 *
 * Ouverte hors de la liste, d'une carte liée, du menu d'une planche ou de l'accueil, la note n'a dessous
 * qu'un écran dont la réponse ne sait rien : il se recharge à la fermeture du panneau
 * (`Lime.Panel.internalClose()`), pour montrer la carte telle que le geste l'a laissée.
 */
new JsonView(['doUpdate', 'doDelete', 'doUpdateTargets'], function($data, AjaxTemplate $t) {

	$noteUi = new \note\NoteUi();

	// Avant `moveHistory()`, qui ferme le panneau au retour de l'historique.
	if($data->list === []) {
		$t->qs('#panel-note')->setAttribute('data-close', 'reload');
	}

	switch($data->panelChange) {

		case 'replace' :
			$panel = $noteUi->getPanel($data->eStructure, $data->e, $data->list);
			$t->qs('#panel-note')->replacePanel($panel);
			$t->qs('title')->innerHtml($panel->getDocumentTitle());
			break;

		case 'close' :
			$t->js()->moveHistory(-1);
			break;

		case 'targets' :
			$list = '#'.\note\NoteUi::getRecordListId($data->e);
			$t->js()->closePanel('#panel-note-targets');
			$t->qs($list.' > .note-targets')->remove();
			$t->qs($list)->insertAdjacentHtml('afterbegin', $noteUi->getTargetsItem($data->eStructure, $data->e));
			break;

	}

	if($data->list !== []) {

		if($data->listChange === 'all') {

			$t->qs('#note-head')->outerHtml($noteUi->getTabs($data->eStructure, $data->cNotebook, $data->counts, $data->search, $data->listed, $data->isTabEmpty, $data->page, $data->eNoteCreate, $data->eNotebookCreate));
			$t->qs('#note-list')->outerHtml($noteUi->getList($data->eStructure, $data->cNote, $data->cNotebook, $data->counts, $data->search, $data->isTabEmpty, $data->page, $data->nPage, $data->eNoteCreate));

		} else {

			$t->qs('#'.\note\NoteUi::getCardId($data->e))->remove();

			if($data->listChange === 'card') {

				$card = $noteUi->getListCard($data->eStructure, $data->eNoteCard, $data->cNotebook, $data->search, $data->page);

				if($data->eNoteNext->notEmpty()) {
					$t->qs('#'.\note\NoteUi::getCardId($data->eNoteNext))->insertAdjacentHtml('beforebegin', $card);
				} else {
					$t->qs('#note-list .util-cards')->insertAdjacentHtml('beforeend', $card);
				}

			}

			if($data->cNotebook->notEmpty()) {

				foreach(\note\NoteUi::getTabCounts($data->cNotebook, $data->counts) as $key => $count) {
					$t->qsa('[data-note-count="'.$key.'"]')->innerHtml((string)$count);
				}

			}

		}

	}

	$t->js()->success('note', match($data->panelChange) {
		'replace', 'targets' => 'Note::updated',
		'close' => 'Note::deleted',
	});

});

/**
 * L'épingle ne change rien de ce que la note ouverte montre, hormis le disque qui l'a posée.
 * Hors de la liste, l'écran dessous se recharge à la fermeture, comme après une modification.
 */
new JsonView('doUpdatePinned', function($data, AjaxTemplate $t) {

	$noteUi = new \note\NoteUi();

	if($data->list === []) {
		$t->qs('#panel-note')->setAttribute('data-close', 'reload');
	}

	// La liste entière et non la seule carte : l'épingle change les notes d'une page, une note épinglée
	// depuis la page suivante monte dans celle-ci, une note désépinglée peut en sortir.
	if($data->list !== []) {
		$t->qs('#note-list')->outerHtml($noteUi->getList($data->eStructure, $data->cNote, $data->cNotebook, $data->counts, $data->search, $data->isTabEmpty, $data->page, $data->nPage, $data->eNoteCreate));
	}

	$t->qs('#'.\note\NoteUi::getPinId($data->e))->outerHtml($noteUi->getPin($data->e, $data->list));
	$t->js()->closeDropdowns();
	$t->js()->success('note', $data->e['pinned'] ? 'Note::pinned' : 'Note::unpinned');

});
?>
