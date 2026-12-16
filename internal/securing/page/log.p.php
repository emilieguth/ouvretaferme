<?php
new Page(function($data) {

	if(\structure\StructureSetting::hasAccountingApp() === FALSE) {
		throw new NotExistsAction();
	}

	\structure\StructureLib::load($data);

	// Le journal nomme chaque membre et ce qu'il a fait, jusque dans la comptabilité : c'est un écran de
	// gestion, comme le paramétrage de la structure qui seul y mène.
	$data->eStructure->validate('canManage');

})
->get('/historique', function($data) {

	\structure\StructureLib::connectDatabase($data->eStructure);

	$data->page = REQUEST('page', 'int', 0);

	[$data->cLog, $data->nLog] = \securing\LogLib::get($data->page);

	throw new DynamicAction($data);

});

?>
