<?php
new AdaptativeView('/@/import/importer', function($data, StructureTemplate $t) {

	new \preaccounting\PreaccountingUi()->setImportMeta($t, $data->eStructure, new \preaccounting\ImportUi()->getHeader($data->eStructure, $data->month));

	echo new \preaccounting\ImportUi()->getContent($data->eStructure, $data->month, $data->sources, $data->count);

});
?>
