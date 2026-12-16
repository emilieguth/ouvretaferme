<?php
// Appelée par ViewAction depuis la page du geste, qui a posé gesture, eFinancialYearHasVat,
// eConfiguration et isHasVatWritable, plus eRegister pour un geste de caisse
new AdaptativeView('panel', function($data, PanelTemplate $t) {

	return new \financialYear\HasVatUi()->getPanel($data->eStructure, $data->eFinancialYearHasVat, $data->eConfiguration, $data->gesture, $data->isHasVatWritable, $data->eRegister ?? new \cash\Register());

});
?>
