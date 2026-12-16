<?php
/**
 * La marque « justificatif manquant » d'un groupe d'écritures saisi à la main (lot 6, L6f) : posée
 * depuis la roue du livre journal, changée ou retirée depuis son badge.
 */
new \proof\OperationMissingPage(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canProof');

})
	->getCreateElement(fn($data) => new \proof\OperationMissing([
		'hash' => REQUEST('hash'),
		'reason' => NULL,
		'reasonText' => NULL,
	]))
	->create(function($data) {

		\proof\OperationMissingLib::fillGroup($data->e);

		throw new ViewAction($data);

	})
	->doCreate(fn($data) => throw new ReloadAction('proof', 'OperationMissing::created'))
	->update(function($data) {

		\proof\OperationMissingLib::fillGroup($data->e);

		throw new ViewAction($data);

	})
	->doUpdate(fn($data) => throw new ReloadAction('proof', 'OperationMissing::updated'))
	->doDelete(fn($data) => throw new ReloadAction('proof', 'OperationMissing::deleted'));
?>
