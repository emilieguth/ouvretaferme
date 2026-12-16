<?php
/**
 * Le point Autoconsommation de la clôture, sur sa propre page : la clôture du livre des recettes et la
 * déclaration annuelle de TVA y mènent (CL-64), et l'écran de clôture du réel y poste. Le point est relu à
 * chaque action, jamais reçu du navigateur : les lignes, leurs clients, taux et périodes viennent de lui.
 */
new \financialYear\FinancialYearPage(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canObserveAccounting');

	if($data->eStructure->usesAccounting() === FALSE) {
		throw new RedirectAction('/comptabilite/parametrer?structure='.$data->eStructure['id']);
	}

})
	->applyElement(function($data, \financialYear\FinancialYear $e) {

		$data->selfConsumption = \financialYear\ClosingSelfConsumptionLib::getData($data->eStructure, $e);

		if($data->selfConsumption === NULL) {
			throw new NotExistsAction();
		}

	})
	->read('index', function($data) {

		throw new ViewAction($data);

	})
	->read('preview', function($data) {

		$data->part = POST('part', ['value', 'reversal'], 'value');

		if($data->part === 'value') {

			$values = \financialYear\ClosingSelfConsumptionLib::getPostedValues($data->selfConsumption['rows'], POST('value', 'array'));
			$data->entry = \financialYear\ClosingSelfConsumptionLib::getEntry($data->e, $data->selfConsumption, $values);

		} else {

			$eAccountDebit = ($data->e->isIndividual() and POST('account') !== '')
				? \financialYear\SelfConsumptionReversalLib::getAccountDebit($data->selfConsumption['cAccount'], POST('account'))
				: new \account\Account();

			$data->lines = \financialYear\ClosingSelfConsumptionLib::getReversalEntry($data->e, $data->selfConsumption, POST('amount', 'float'), $eAccountDebit);

		}

		throw new ViewAction($data);

	}, method: 'post')
	->write('doSave', function($data) {

		$fw = new FailWatch();

		$cSelfConsumption = \financialYear\ClosingSelfConsumptionLib::prepareSave($data->e, $data->selfConsumption, $_POST);

		$fw->validate();

		\financialYear\ClosingSelfConsumptionLib::save($data->e, $data->selfConsumption, $_POST, $cSelfConsumption);

		$fw->validate();

		throw new ReloadAction('financialYear', 'SelfConsumption::saved');

	}, addValidate: ['acceptAccountingWrite'])
	->write('doReversal', function($data) {

		$fw = new FailWatch();

		$eSelfConsumptionReversal = \financialYear\ClosingSelfConsumptionLib::prepareReversal($data->e, $data->selfConsumption, $_POST);

		$fw->validate();

		\financialYear\ClosingSelfConsumptionLib::saveReversal($eSelfConsumptionReversal);

		$fw->validate();

		throw new ReloadAction('financialYear', 'SelfConsumptionReversal::saved');

	}, addValidate: ['acceptAccountingWrite'])
	->write('doDeleteReversal', function($data) {

		$fw = new FailWatch();

		$eSelfConsumptionReversal = $data->selfConsumption['reversal']['eSelfConsumptionReversal'];

		if($eSelfConsumptionReversal->notEmpty()) {
			\financialYear\SelfConsumptionReversalLib::delete($eSelfConsumptionReversal);
		}

		$fw->validate();

		throw new ReloadAction('financialYear', 'SelfConsumptionReversal::deleted');

	}, addValidate: ['acceptAccountingWrite'])
	->write('doRecognizeManual', function($data) {

		\financialYear\ClosingSelfConsumptionLib::recognizeManual($data->e, $data->selfConsumption['manual'], TRUE);

		throw new ReloadAction('financialYear', 'SelfConsumption::manualRecognized');

	}, addValidate: ['acceptCheck', 'acceptAccountingWrite'])
	->write('doUnrecognizeManual', function($data) {

		\financialYear\ClosingSelfConsumptionLib::recognizeManual($data->e, $data->selfConsumption['manual'], FALSE);

		throw new ReloadAction('financialYear', 'SelfConsumption::manualUnrecognized');

	}, addValidate: ['acceptCheck', 'acceptAccountingWrite']);
?>
