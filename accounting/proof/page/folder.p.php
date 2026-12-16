<?php
/**
 * Les dossiers libres (DL-1) : créés depuis la carte « Nouveau dossier », le disque « Nouveau dossier » de la fiche
 * de la page ou l'onglet « + » de ses onglets,
 * renommés et supprimés depuis la roue de leur carte ou du titre du dossier ouvert.
 */
new \proof\FolderPage(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canProof');

})
	// Créé depuis le choix du dossier d'une ligne ou de la sélection, il range aussitôt ce qu'on rangeait
	->create(function($data) {

		$data->ids = array_values(array_unique(array_map(intval(...), GET('ids', 'array'))));

		throw new ViewAction($data);

	})
	->doCreate(function($data) {

		$cProof = \proof\ProofLib::getByIds(array_values(array_unique(array_map(intval(...), POST('ids', 'array')))));
		$updated = \proof\ProofLib::updateFolderBatch($cProof, ['folder' => $data->e['id']]);

		throw new ReloadAction('proof', 'Folder::created', ['count' => count($updated)]);

	})
	->update()
	->doUpdate(fn($data) => throw new ReloadAction('proof', 'Folder::updated'))
	// Un dossier supprimé depuis sa propre page n'a plus d'écran où revenir, d'où le retour aux cartes
	->doDelete(fn($data) => throw new RedirectAction(\structure\StructureUi::urlProofs().'?tab=folders&success=proof\\Folder::deleted'));
?>
