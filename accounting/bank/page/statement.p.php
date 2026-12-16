<?php
/**
 * Le relevé bancaire : le panneau qui choisit sa période, ouvert par le bouton « PDF » de la liste des
 * opérations, puis son téléchargement.
 *
 * Tout ce qui dépend de la session se résout ici : node appelle la page du PDF sans elle
 * (`page/pdf/statement.p.php`), qui ne lit donc que l'adresse signée. La période, l'affichage des
 * annotations et celui de la comptabilité y sont écrits en clair, et rien ne s'y ajoute après la
 * signature (`overview\PdfLib::build()`).
 *
 * `id` est le compte bancaire, celui de `BankAccountPage`.
 */
new \bank\BankAccountPage(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canObserveAccounting');

})
	->read('panel', function($data) {

		$data->shortcuts = \bank\StatementLib::getShortcuts($data->eStructure['cFinancialYear']);

		// Le mois en cours à l'ouverture (D2, tranché le 2026-09-28), qui est le premier raccourci
		$data->periodStart = $data->shortcuts[0]['periodStart'];
		$data->periodEnd = $data->shortcuts[0]['periodEnd'];

		throw new ViewAction($data);

	})
	->read('download', function($data) {

		$periodStart = GET('periodStart');
		$periodEnd = GET('periodEnd');

		$fw = new FailWatch();

		\bank\StatementLib::checkPeriod($periodStart, $periodEnd);

		$fw->validate();

		$search = \bank\StatementLib::getSearch($data->e, $periodStart, $periodEnd);

		// Compté avant de lancer node, et non dans la page qu'il rend : un refus levé là s'imprimerait
		// dans le PDF. Le plafond borne le temps de rendu (CL-06) ; 1 421 opérations est le plus gros
		// compte sur un an en dev, le 2026-09-26.
		if(\bank\StatementLib::count($search) > \bank\BankSetting::STATEMENT_MAX) {
			throw new FailAction('bank\Statement::periodEnd.tooMany');
		}

		$hasAnnotations = GET('annotations', 'bool', TRUE);

		$arguments = [
			'periodStart' => $periodStart,
			'periodEnd' => $periodEnd,
			'bankAccount' => $data->e['id'],
			'annotations' => (int)$hasAnnotations,
			// L'accès limité ne voit pas la colonne « Comptabilité » (planche 2, a1). Une structure sans
			// exercice la garde pour ses documents rapprochés, qu'aucun compte n'accompagne (CL-35).
			'accounting' => (int)$data->eStructure->canManageAccounting(),
			'cashReceipts' => (int)$data->eStructure['eFinancialYear']->isCashReceipts(),
		];

		$content = \bank\StatementLib::generatePdf($data->eStructure, $arguments, new \bank\StatementUi()->getTitle($hasAnnotations));

		throw new PdfAction($content, new \bank\StatementUi()->getFilename($data->e, $periodStart, $periodEnd, $hasAnnotations));

	});
?>
