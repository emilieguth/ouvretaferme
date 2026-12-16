<?php
/**
 * Les actions de masse de la liste « Nouveaux » (chantier pieces-justificatives, lot ecritures-par-lot) : créer les
 * écritures, corriger le tiers ou le type, mettre à la corbeille. Chaque panneau se rouvre sur ses champs à chaque
 * changement et montre ce que le geste fera, pièce par pièce ; rien ne s'écrit avant le bouton du pied.
 *
 * Les `write()` des Lib s'appellent hors de toute transaction et sans `FailWatch` autour : chaque pièce a sa
 * transaction, et ses refus reviennent en données (`ignored`). Un `$fw->validate()` après eux lèverait sur la
 * première pièce ignorée, après avoir écrit les autres.
 *
 * Les panneaux s'ouvrent et se rouvrent en GET, comme toute navigation de panneau ; les actions qui écrivent sont
 * en POST. Les deux lisent les mêmes champs (`INPUT()`), et relisent la sélection, la trame et le tiers dans la base
 * de la structure, jamais du client.
 */
$readIds = fn(): array => array_values(array_unique(INPUT('ids', 'int[]', [])));

/**
 * Les choix du panneau « Créer les écritures », relus et bornés à ce que le panneau propose. Le panneau ne s'ouvre
 * que là où la barre le propose (`Proof::acceptBatchWriting()`) : sans exercice ouvert, la structure n'a ni pièce à
 * écrire ni plan où lire les payeurs.
 */
$readWriting = function(\stdClass $data) use($readIds): void {

	if(\proof\Proof::acceptBatchWriting($data->eStructure) === FALSE) {
		throw new NotExpectedAction('No open financial year');
	}

	$data->ids = $readIds();
	$data->cProof = \proof\WritingBatchLib::getByIds($data->ids);

	$data->payers = \proof\WritingBatchLib::getPayers($data->eStructure);

	$payer = INPUT('paidBy', '?string');
	$data->payer = input_exists('paidBy') ? $payer : $data->payers['default'];

	if($data->payer !== NULL and \proof\WritingBatchLib::isPayer($data->payers, $data->payer) === FALSE) {
		throw new NotExpectedAction('Payer');
	}

	$data->eThirdPartyPayer = \thirdParty\ThirdPartyLib::getById(INPUT('payerThirdParty', '?int'));
	$data->eThirdPartyReference = \thirdParty\ThirdPartyLib::getById(INPUT('thirdParty', '?int'));

	$data->ePattern = \journal\PatternLib::getById(INPUT('pattern', '?int'));

};

new Page(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canProof');

})
	->get('writing', function($data) use($readWriting) {

		$data->eStructure->validate('canManageAccounting');

		$readWriting($data);

		$data->reference = \proof\WritingBatchLib::getReference($data->cProof, $data->eThirdPartyReference);

		$search = new Search([
			'thirdParty' => $data->reference['eThirdParty'],
		]);

		$data->cPattern = \journal\PatternLib::getAll($search, onlyActive: TRUE);

		$data->checked = $data->ePattern->empty() ?
			NULL :
			\proof\WritingBatchLib::check($data->eStructure, $data->cProof, $data->ePattern, $data->payer, $data->eThirdPartyPayer, $data->reference['eThirdParty']);

		throw new ViewAction($data);

	})
	->post('doWriting', function($data) use($readWriting) {

		$data->eStructure->validate('canManageAccounting');

		$readWriting($data);

		$data->written = \proof\WritingBatchLib::write($data->eStructure, $data->ids, $data->ePattern, $data->payer, $data->eThirdPartyPayer, $data->eThirdPartyReference);

		if($data->written['refusal'] !== NULL) {
			throw new NotExpectedAction('Batch refused: '.$data->written['refusal']);
		}

		throw new ReloadAction('proof', 'Proof::writtenBatch', [
			'count' => count($data->written['written']),
			'ignored' => count($data->written['ignored']),
			'hashes' => \journal\OperationLib::joinHashes($data->written['hashes']),
		]);

	})
	->get('correct', function($data) use($readIds) {

		$data->property = INPUT('property', ['thirdParty', 'nature'], fn() => throw new NotExpectedAction('Property'));
		$data->ids = $readIds();
		$data->cProof = \proof\CorrectBatchLib::getByIds($data->ids);

		$data->value = INPUT('value', '?string');
		$data->checked = ($data->value === NULL or $data->value === '') ? NULL : \proof\CorrectBatchLib::check($data->eStructure, $data->cProof, $data->property, $data->value);

		$data->eThirdParty = ($data->property === 'thirdParty') ? \thirdParty\ThirdPartyLib::getById(var_filter($data->value, '?int')) : new \thirdParty\ThirdParty();

		throw new ViewAction($data);

	})
	->post('doCorrect', function($data) use($readIds) {

		$property = INPUT('property', ['thirdParty', 'nature'], fn() => throw new NotExpectedAction('Property'));

		$corrected = \proof\CorrectBatchLib::write($data->eStructure, $readIds(), $property, INPUT('value'));

		if($corrected['refusal'] !== NULL) {
			throw new NotExpectedAction('Batch refused: '.$corrected['refusal']);
		}

		throw new ReloadAction('proof', 'Proof::correctedBatch', [
			'property' => $property,
			'count' => count($corrected['corrected']),
			'ignored' => count($corrected['ignored']),
		]);

	})
	->get('trash', function($data) use($readIds) {

		$data->ids = $readIds();
		$data->cProof = \proof\TrashBatchLib::getByIds($data->ids);
		$data->checked = \proof\TrashBatchLib::check($data->eStructure, $data->cProof);

		throw new ViewAction($data);

	})
	->post('doTrash', function($data) use($readIds) {

		$trashed = \proof\TrashBatchLib::write($data->eStructure, $readIds());

		if($trashed['refusal'] !== NULL) {
			throw new NotExpectedAction('Batch refused: '.$trashed['refusal']);
		}

		throw new ReloadAction('proof', 'Proof::trashedBatch', [
			'count' => count($trashed['trashed']),
			'ignored' => count($trashed['ignored']),
		]);

	});
?>
