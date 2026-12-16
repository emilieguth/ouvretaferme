<?php
/**
 * La réponse à la porte de l'assujettissement (`\financialYear\HasVatUi`), quel que soit l'écran
 * qui l'a posée. Elle vaut pour l'exercice, et ne devient celle de la structure que si cet exercice
 * est en cours et qu'elle n'avait jamais répondu, comme à la porte de la liasse.
 *
 * Recharger le calque rend l'écran que la porte protégeait : le panneau s'il y en a un, la page sinon.
 * La porte n'a donc pas à savoir d'où elle vient.
 */
new \financialYear\FinancialYearPage(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canManageAccounting');

})
	->write('doUpdate', function($data) {

		if(\financialYear\FinancialYearLib::isHasVatMissing($data->eStructure, $data->e) === FALSE) {
			throw new ReloadLayerAction();
		}

		$eConfiguration = $data->eStructure->conf();
		$eConfiguration->validate('canUpdate', 'acceptUpdateVat');

		$fw = new FailWatch();

		$eConfiguration->build(['hasVat'], $_POST);

		$fw->validate();

		\structure\ConfigurationLib::updateHasVatForPeriod($eConfiguration, $data->e['startDate'], $data->e['endDate']);

		throw new ReloadLayerAction();

	});
?>
