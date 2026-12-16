<?php
new AdaptativeView('index', function($data, PanelTemplate $t) {

	return new \financialYear\ResultAllocationUi()->panel(
		$data->eStructure,
		$data->e,
		$data->eFinancialYearPrevious,
		$data->result,
		$data->cResultAllocation,
		$data->remaining,
		$data->unallocatedResult,
		$data->allocatedResult,
		$data->hasResult,
		$data->closingCount,
		$data->legalReserve
	);

});
?>
