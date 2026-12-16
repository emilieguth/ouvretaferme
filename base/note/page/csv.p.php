<?php
/**
 * L'export des notes de la structure (L170). Il reste ouvert hors de l'offre qui porte les notes
 * (`NoteLib::isOpen()`) : une structure qui ne la prend pas garde ce qu'elle a écrit. Comme tout export,
 * il revient à qui administre la structure, et celui-là lit toutes ses notes.
 */
new \structure\StructurePage()
	->read('export', function($data) {

		$data->eStructure = $data->e;

		\structure\StructureLib::connectDatabase($data->eStructure);

		if(\dashboard\DashboardSetting::isEnabled($data->eStructure) === FALSE) {
			throw new NotExpectedAction('Notes are closed for this structure');
		}

		$data->e->validate('canManage');

		$cNote = \note\NoteLib::getForExport($data->eStructure);

		throw new CsvAction(new \note\NoteUi()->getExport($cNote), 'notes.csv');

	});
?>
