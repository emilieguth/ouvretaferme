<?php

new AdaptativeView('/@/import/achats', function($data, StructureTemplate $t) {

	// Le geste n'a rien à écrire tant que la porte de TVA prend la place de la liste
	if($data->hasVatGate) {
		$generate = '';
	} else {
		// Dans son contenant, que la répartition d'une ligne de frais repeint (`doShareLine`)
		$generate = '<span id="purchase-import-generate" class="preaccounting-import-generate">'.new \preaccounting\SaleUi()->getGenerate($data->eStructure, $data->from, 'invoicing', $data->nImportable, '/preaccounting/purchase:doImport').'</span>';
	}

	$uiPurchase = new \preaccounting\PurchaseUi();

	$uiPurchase->setPurchaseMeta($t, $data->eStructure, $data->from, $generate);

	if($data->hasVatGate) {
		echo new \financialYear\HasVatUi()->getGate($data->eStructure, $data->eFinancialYearHasVat, $data->eConfiguration, $data->gesture, $data->isHasVatWritable);
		return;
	}

	echo $uiPurchase->getMonthTitle($data->from);

	$step = 1;

	// Poser des comptes est la première action, importer la seconde : quand la première n'a plus rien à
	// faire, elle cesse d'être une étape. L'import perd alors sa numérotation, le garde-fou ci-dessous
	// s'en charge. Un compte déjà retenu se change encore depuis la ligne de la facture.
	if($data->hasMissingAccount) {

		if($data->isNature) {
			echo $uiPurchase->getNatureHeader($step);
			echo $uiPurchase->getNatureBlocks($data->eStructure, $data->blocks, $data->accountLabels, $data->from);
		} else {
			echo $uiPurchase->getMissingAccountsHeader($data->eStructure, $data->cItemMissingAccount, $data->from, $step, $data->filtered);
			echo $uiPurchase->getMissingAccounts($data->eStructure, $data->cItemMissingAccount, $data->accountLabels, $data->from, $data->filtered);
		}

		$step++;

	}

	// Le garde-fou des ventes : une étape seule n'est pas une séquence, et rien à numéroter quand il n'y
	// a rien avant. Avec des documents, la liste numérote elle-même ses deux temps.
	if($step > 1 and $data->cDocument->empty()) {
		echo '<h3 class="mt-2">'.Asset::icon($step.'-circle-fill').' '.s("Importer les opérations").'</h3>';
	}

	echo new \preaccounting\SaleUi()->list($data->eStructure, $data->cOperation, $data->from, 'invoicing', $data->nImportable, $data->sections, '/preaccounting/purchase:doImport', \invoicing\Invoicing::IN, cDocument: $data->cDocument, step: $step);

	echo $uiPurchase->getAssets($data->eStructure, $data->cOperationWithoutAsset, $data->accountLabels, $data->hasVat);

});

// Après un geste, seules la cellule du compte, celle des gestes et la tête du tableau changent : la
// ligne resterait sinon dans la liste sans sa marque, ou en disparaîtrait alors qu'on vient d'agir
// dessus. Elle ne sort de la liste que par le filtre, qui est un geste de lecture explicite. L'aperçu de
// l'import suit le compte posé (`preaccountingPurchaseRepaintImport()`).
new AdaptativeView(['doAcceptAccount', 'doChooseAccount'], function($data, AjaxTemplate $t) {

	$ui = new \preaccounting\PurchaseUi();

	// La ligne touchée reste à sa place jusqu'au rechargement, avec ce qu'on vient d'y retenir. Seul le
	// contenu des cellules se repeint : la classe et la place du rang, une ligne sortie de son groupe
	// comprise, restent celles que l'écran leur a données.
	if($data->isNature) {

		$inSet = (POST('set') === '1');

		$t->qs('#purchase-account-'.$data->eLine['id'])->innerHtml(
			$ui->getNatureContent($data->eStructure, $data->eLine, $data->accountLabels, $data->from, $inSet, $data->isFold)
		);

		$t->qs('#purchase-actions-'.$data->eLine['id'])->innerHtml(
			$ui->getNatureActions($data->eStructure, $data->eLine, $data->from, $inSet, $data->isFold)
		);

		$t->qs('#purchase-accounts-title-decide')->innerHtml($ui->getNatureDecideTitle($data->eStructure, $data->blocks, $data->from));

		$id = '#'.\preaccounting\PurchaseUi::getNatureRowId($data->eLine);

		if($inSet) {
			$t->js()->eval('Preaccounting.offerPurchaseRejoinRow('.json_encode($id).')');
		}

		$t->js()->eval('Preaccounting.flashPurchase('.json_encode([$id]).')');

		preaccountingPurchaseRepaintImport($t, $data->eStructure, $data->from, $data->import);

		return;

	}

	$t->qs('#purchase-account-'.$data->eLine['id'])->innerHtml(
		$ui->getAccountContent($data->eStructure, $data->eLine, $data->accountLabels, $data->from, $data->filtered)
	);

	$t->qs('#purchase-actions-'.$data->eLine['id'])->innerHtml(
		$ui->getActions($data->eStructure, $data->eLine, $data->from, $data->filtered)
	);

	$t->qs('#purchase-accounts-toolbar')->innerHtml(
		$ui->getMissingAccountsToolbar($data->eStructure, $data->cItemMissingAccount, $data->from, $data->filtered)
	);

	preaccountingPurchaseRepaintImport($t, $data->eStructure, $data->from, $data->import);

});

// Les lignes du groupe et sa tête se repeignent à leur place, le compte cliqué marqué en tête
new AdaptativeView('doChooseSet', function($data, AjaxTemplate $t) {

	$ui = new \preaccounting\PurchaseUi();

	$selectors = [];

	foreach($data->cLineSet as $eItemMissing) {

		$t->qs('#purchase-account-'.$eItemMissing['id'])->innerHtml(
			$ui->getNatureContent($data->eStructure, $eItemMissing, $data->accountLabels, $data->from, inSet: TRUE)
		);

		$t->qs('#purchase-actions-'.$eItemMissing['id'])->innerHtml(
			$ui->getNatureActions($data->eStructure, $eItemMissing, $data->from, inSet: TRUE)
		);

		$selectors[] = '#'.\preaccounting\PurchaseUi::getNatureRowId($eItemMissing);

	}

	$t->qs('#'.\preaccounting\PurchaseUi::getNatureSetId($data->set['key']))->innerHtml($ui->getNatureSetContent($data->eStructure, $data->set, $data->accountLabels));

	$t->qs('#purchase-accounts-title-decide')->innerHtml($ui->getNatureDecideTitle($data->eStructure, $data->blocks, $data->from));

	preaccountingPurchaseRepaintImport($t, $data->eStructure, $data->from, $data->import);

	$t->js()->eval('Preaccounting.flashPurchase('.json_encode($selectors).')');

});

// Les lignes rendues par le groupe se repeignent sur leur propre proposition, à la place que l'écran leur a
// donnée
new AdaptativeView('doLeaveSet', function($data, AjaxTemplate $t) {

	$ui = new \preaccounting\PurchaseUi();

	$selectors = [];

	foreach($data->cLineLeft as $eItemMissing) {

		$t->qs('#purchase-account-'.$eItemMissing['id'])->innerHtml(
			$ui->getNatureContent($data->eStructure, $eItemMissing, $data->accountLabels, $data->from, inSet: TRUE)
		);

		$t->qs('#purchase-actions-'.$eItemMissing['id'])->innerHtml(
			$ui->getNatureActions($data->eStructure, $eItemMissing, $data->from, inSet: TRUE)
		);

		$selectors[] = '#'.\preaccounting\PurchaseUi::getNatureRowId($eItemMissing);

	}

	$t->qs('#purchase-accounts-title-decide')->innerHtml($ui->getNatureDecideTitle($data->eStructure, $data->blocks, $data->from));

	preaccountingPurchaseRepaintImport($t, $data->eStructure, $data->from, $data->import);

	if($selectors !== []) {
		$t->js()->eval('Preaccounting.offerPurchaseRejoinRow('.json_encode($selectors[0]).')');
	}

});

// Une répartition change la ligne de frais, les biens dont elle a accepté la proposition (CL-I4-08) et les
// écritures que l'import tirera de la facture : les rangs de la facture se repeignent à la place que l'écran
// leur a donnée, et l'aperçu de l'import avec eux, jusqu'au nombre d'opérations que l'import écrira.
new AdaptativeView('doShareLine', function($data, AjaxTemplate $t) {

	$ui = new \preaccounting\PurchaseUi();

	foreach($data->cItemMissingInvoicing as $eItemMissing) {

		['inSet' => $inSet, 'isFold' => $isFold] = $data->places[$eItemMissing['id']];

		$share = $eItemMissing['share'];

		// Un tableau qui le reste ne reprend que ses montants, ceux qu'une part en charge a recalculés : le
		// repeindre retirerait le champ où l'on vient de passer
		if(
			$eItemMissing['id'] === $data->eLine['id'] and
			$data->modeBefore === \preaccounting\PurchaseLib::SHARE_TABLE and
			$share['mode'] === \preaccounting\PurchaseLib::SHARE_TABLE
		) {

			foreach($share['amounts'] + [\invoicing\LineShare::CHARGE => $share['charge']] as $index => $amount) {
				$t->qs('#purchase-account-'.$eItemMissing['id'].' [name="amount['.$index.']"]')->value(\preaccounting\PurchaseUi::getShareValue($amount));
			}

			$t->js()->eval('Preaccounting.refreshPurchaseShare(qs('.json_encode('#purchase-account-'.$eItemMissing['id'].' .purchase-accounts-share input[type="number"]').'))');

		} else {

			$t->qs('#purchase-account-'.$eItemMissing['id'])->innerHtml(
				$ui->getNatureContent($data->eStructure, $eItemMissing, $data->accountLabels, $data->from, $inSet, $isFold)
			);

		}

		$t->qs('#purchase-actions-'.$eItemMissing['id'])->innerHtml(
			$ui->getNatureActions($data->eStructure, $eItemMissing, $data->from, $inSet, $isFold)
		);

	}

	$t->qs('#purchase-accounts-title-decide')->innerHtml($ui->getNatureDecideTitle($data->eStructure, $data->blocks, $data->from));

	preaccountingPurchaseRepaintImport($t, $data->eStructure, $data->from, $data->import);

	$t->js()->eval('Preaccounting.flashPurchase('.json_encode(['#'.\preaccounting\PurchaseUi::getNatureRowId($data->eLine)]).')');

});

/**
 * L'aperçu de l'import après un geste sur des comptes, repeint comme `SaleUi::list()` l'a rendu : la facture
 * sans paiement ni renvoi d'étape, le règlement avec les deux. L'étape des comptes est encore là, sans quoi
 * la route aurait rechargé l'écran, donc les documents sont en 2. Une section qui change d'état se repeint
 * entière (`ImportLib::getSectionsChanged()`), sinon seuls les rangs des factures touchées, quand la section
 * montre sa liste.
 */
function preaccountingPurchaseRepaintImport(AjaxTemplate $t, \structure\Structure $eStructure, string $from, array $import): void {

	$uiSale = new \preaccounting\SaleUi();

	$step = 2;

	if($import['sectionsChanged']['documents']) {
		$t->qs('#preaccounting-import-documents')->innerHtml(
			$uiSale->getDocuments($eStructure, $import['cDocument'], 'invoicing', \invoicing\Invoicing::IN, $step, $import['sections'])
		);
	}

	if($import['sectionsChanged']['operations']) {
		$t->qs('#preaccounting-import-operations')->innerHtml(
			$uiSale->getOperations($eStructure, $import['cOperation'], $import['cDocument'], \invoicing\Invoicing::IN, TRUE, $step, $import['sections'])
		);
	}

	$hasDocumentRows = ($import['sectionsChanged']['documents'] === FALSE and $import['sections']['documents'] === FALSE);
	$hasPaymentRows = ($import['sectionsChanged']['operations'] === FALSE and $import['sections']['operations'] === FALSE and $import['sections']['waiting'] === NULL);

	foreach($import['cOperationInvoicing'] as $eOperation) {

		$isPayment = ($eOperation instanceof \payment\Payment);

		if($isPayment ? $hasPaymentRows : $hasDocumentRows) {
			$t->qs('#'.\preaccounting\SaleUi::getTableRowId($eOperation))->outerHtml(
				$uiSale->getTableRow($eStructure, $eOperation, hasPaymentMethod: $isPayment, documentStep: $isPayment ? \preaccounting\SaleUi::getDocumentStep($step, $import['sections']) : 0)
			);
		}

	}

	$t->qs('#purchase-import-generate')->innerHtml(
		$uiSale->getGenerate($eStructure, $from, 'invoicing', $import['nImportable'], '/preaccounting/purchase:doImport')
	);

	$t->qs('#preaccounting-import-footer')->innerHtml(
		$uiSale->getFooter($eStructure, $from, 'invoicing', $import['nImportable'], $import['sections'], '/preaccounting/purchase:doImport')
	);

}

new JsonView('query', function($data, AjaxTemplate $t) {
	$t->push('results', $data->cAccount->makeArray(fn(\account\Account $eAccount) => \account\AccountUi::getAutocomplete($data->eStructure, $eAccount)));
});
?>