<?php
new AdaptativeView('/@/import/ventes:regulariser', function($data, StructureTemplate $t) {

	new \preaccounting\PreaccountingUi()->setImportMeta(
		$t,
		$data->eStructure,
		\main\DesignUi::getPageHeader(s("Règlements sans trace"), back: \structure\StructureUi::urlBase($data->eStructure).'/import/ventes:synthese')
	);

	echo new \preaccounting\PreaccountingUi()->pending($data->eStructure, $data->summary, $data->month, $data->cPayment, $data->cSale, $data->cRegister, $data->cPaymentBySale);

});

new AdaptativeView('/@/import/ventes:synthese', function($data, StructureTemplate $t) {

	new \preaccounting\PreaccountingUi()->setImportMeta($t, $data->eStructure, \main\DesignUi::getPageHeader(\preaccounting\PreaccountingUi::getImportTitle($data->eStructure)));

	if($data->summary['total'] === 0) {

		echo new \preaccounting\PreaccountingUi()->getEmpty($data->eStructure, $data->emptyReason);

		return;

	}

	if($data->hasVatGate) {
		echo new \financialYear\HasVatUi()->getGate($data->eStructure, $data->eFinancialYearHasVat, $data->eConfiguration, $data->gesture, $data->isHasVatWritable);
	}

	// En tête et sans interrompre : l'écran reste consultable, un compte peut déjà avoir été posé
	// article par article. L'affiche dit ce qui manque, elle ne prend pas la place de ce qui marche.
	// Le livre des recettes range toute vente au compte 70 (`selling\Item::getAccountNumber()`) : il
	// n'a rien à paramétrer.
	if($data->hasSaleAccount === FALSE and $data->hasSaleToImport and $data->eStructure['eFinancialYear']->isCashReceipts() === FALSE) {
		echo '<div id="preaccounting-import-profile">'.new \preaccounting\PreaccountingUi()->getMissingProfileAccounts($data->eStructure, $data->productsActive).'</div>';
	}

	if($data->hasSelfConsumption) {
		echo new \preaccounting\PreaccountingUi()->getSelfConsumptionInfo($data->eStructure);
	}

	echo new \preaccounting\PreaccountingUi()->check($data->eStructure, $data->summary, $data->canImportMonth, $data->imported);

});

// La page du mois reste en place sur ce qui reste à importer, avec l'alerte de la source qui a échoué
new JsonView('doImportMonth', function($data, AjaxTemplate $t) {

	$t->qs('#preaccounting-import-month')->outerHtml(new \preaccounting\ImportUi()->getContent($data->eStructure, $data->month, $data->sources, $data->count));

	$t->js()->errors($data->fw);

});

new AdaptativeView('/@/import/ventes', function($data, StructureTemplate $t) {

	$month = \util\DateUi::getMonthName(mb_substr($data->from, 5, 2));
	$year = mb_substr($data->from, 0, 4);

	$needsWalletData = ($data->type === 'wallet' and ($data->eSellingConfiguration['walletCustomerAccountNumber'] === NULL or $data->eSellingConfiguration['walletGiftVoucherAccountNumber'] === NULL));

	new \preaccounting\PreaccountingUi()->setImportMeta($t, $data->eStructure, new \preaccounting\PreaccountingUi()->getMonthHeader($data->eStructure));

	if($data->eStructure->conf(\structure\Feature::class)['hasSales'] === FALSE and $data->cOperation->empty() and $data->cDocument->empty()) {

		$start = '<p>'.($data->eStructure['eFinancialYear']->isCashReceipts() ?
			s("Vos ventes passent par cette page avant d'entrer dans votre livre des recettes. Après vos premières ventes, vous pourrez les y importer.") :
			s("La précomptabilité est l'opération préparatoire de vos ventes avant l'intégration dans votre comptabilité. Après avoir réalisé vos premières ventes, vous pourrez les importer en comptabilité.")
		).'</p>';
		$start .= '<p>'.s("À ce jour, vous n'avez pas encore utilisé le module de vente, l'import n'est donc pas encore disponible.").'</p>';

		echo \main\DesignUi::getStartPoster(
			title: s("Bienvenue sur la page d'import de vos opérations"),
			word: s("import de vos opérations"),
			content: $start,
			buttons: '<a href="'.\structure\StructureUi::urlSellingSales($data->eStructure).'" class="btn btn-primary">'.s("Créer une première vente").'</a>'
		);

		return;

	}

	if($data->cOperation->empty() and $data->cDocument->empty()) {

		echo '<div class="util-empty">';
			echo s("Il n'y a aucune donnée à importer pour ce mois !");
		echo '</div>';

		return;

	}

	if($data->hasVatGate) {
		echo new \financialYear\HasVatUi()->getGate($data->eStructure, $data->eFinancialYearHasVat, $data->eConfiguration, $data->gesture, $data->isHasVatWritable);
		return;
	}

	// Seulement s'il manque un compte à un article vendu : le mois peut n'en manquer d'aucun, et le livre
	// des recettes jamais, puisque tout y va au compte 70
	if($data->hasSaleAccount === FALSE and $data->hasInternalItems) {
		echo new \preaccounting\PreaccountingUi()->getMissingProfileAccounts($data->eStructure, $data->productsActive, $data->type, $data->from);
	}

	// Au téléphone, le mois passe sous la pastille : le séparateur et le mois ont chacun leur classe (invoicing.css)
	echo '<h2 class="mb-2">';

		switch($data->type) {

			case 'sale':
				echo '<span class="badge badge-accounting">'.s("Ventes sans facture").'</span>';
				break;

			case 'invoice':
				echo '<span class="badge badge-accounting">'.s("Factures émises").'</span>';
				break;

			case 'wallet':
				echo '<span class="badge badge-accounting">'.s("Cagnottes").'</span>';
				break;

			case 'cash':

				echo \cash\RegisterUi::getName($data->eRegister);
				break;

		}

		echo '<span class="preaccounting-import-title-separator"> | </span><span class="preaccounting-import-title-month">'.s("{month} {year}", ['month' => $month, 'year' => $year]).'</span>';
	echo '</h2>';

	if($data->eStructure['eFinancialYear']['status'] === \financialYear\FinancialYear::CLOSE) {

		echo '<div class="util-block-info">';
		echo '<h4>'.s("Attention").'</h4>';
			echo $data->eStructure['eFinancialYear']->isCashReceipts() ?
				s("Les opérations sont consultables en lecture seulement car l'année {year} est clôturée.", ['year' => \financialYear\FinancialYearUi::getYear($data->eStructure['eFinancialYear'])]) :
				s("Les opérations sont consultables en lecture seulement car l'exercice {year} est clos.", ['year' => \financialYear\FinancialYearUi::getYear($data->eStructure['eFinancialYear'])]);
		echo '</div>';
	}

	$step = 1;

	if($data->cItemMissingAccount->notEmpty()) {

		echo '<h3>'.Asset::icon($step.'-circle-fill').' '.s("Paramétrer les numéros de compte manquants").'</h3>';
		$content = $data->eStructure['eFinancialYear']->isCashReceipts() ?
			s("Paramétrez les numéros de compte des articles vendus pour pouvoir réaliser l'import dans le livre.") :
			s("Paramétrez les numéros de compte des articles vendus pour pouvoir réaliser l'import en comptabilité.");

		// Tue quand l'affiche de tête porte déjà le même lien : elle le dit en grand et sans « vous
		// pouvez également », dix lignes plus haut. Deux invitations au même écran se lisent comme
		// deux destinations.
		if($data->hasInternalItems and $data->hasSaleAccount) {

			$content .= '<br />';
			$content .= s("Vous pouvez également <link>configurer des numéros de compte par défaut</link> pour les différentes catégories des produits que vous vendez.", ['link' => '<a href="/company/configuration:updatePreaccounting?id='.$data->eStructure['id'].\preaccounting\PreaccountingUi::getOriginArguments($data->type, $data->from).'">']);

		}

		echo \main\DesignUi::getCallout('info', $content);


		echo '<div class="mb-2">';
			if($data->type === 'invoice') {
				echo new \preaccounting\SaleAccountUi()->getMissingAccounts($data->eStructure, $data->cItemMissingAccount, $data->from);
			} else {
				echo new \preaccounting\PreaccountingUi()->items($data->eStructure, $data->cItemMissingAccount, $data->type, $data->eRegister, $data->from, withReferents: TRUE);
			}
		echo '</div>';

		$step++;

	}

	if($data->needsCashData) {

		echo '<h3>'.Asset::icon($step.'-circle-fill').' '.s("Paramétrer les numéros de compte du cahier de caisse").'</h3>';

		echo \main\DesignUi::getCallout('info', s("Les numéros de compte de votre cahier de caisse doivent être paramétrés pour pouvoir réaliser l'import en comptabilité."));

		echo '<div class="mb-2">';
			$form = new \util\FormUi();

			echo $form->openAjax(\structure\StructureUi::urlConnected('/cash/register:doUpdateAccounts'));

				echo $form->hidden('id', $data->eRegister['id']);

				echo $form->hidden('hasAccounts', TRUE);
				echo $form->dynamicGroups($data->eRegister, $data->eRegister->hasInitialTransfer() ? ['accountNumber', 'transferInitial', 'bankAccountNumber'] : ['accountNumber', 'bankAccountNumber']);

				echo $form->group(
					content: $form->submit(s("Enregistrer"))
				);

			echo $form->close();
		echo '</div>';

		$step++;

	}

	if($needsWalletData) {

		echo '<h3>'.Asset::icon($step.'-circle-fill').' '.s("Paramétrer les numéros de compte de la cagnotte").'</h3>';

		echo \main\DesignUi::getCallout('info', $data->eStructure['eFinancialYear']->isCashReceipts() ?
			s("Les numéros de compte de vos cagnottes doivent être paramétrés pour pouvoir réaliser l'import dans le livre.") :
			s("Les numéros de compte de vos cagnottes doivent être paramétrés pour pouvoir réaliser l'import en comptabilité."));

		$eConfiguration = $data->eSellingConfiguration;

		echo '<div class="mb-2">';
			$form = new \util\FormUi();

			echo $form->openAjax('/selling/configuration:doUpdateWallet', ['id' => 'configuration-update-wallet', 'autocomplete' => 'off']);

				echo $form->hidden('id', $eConfiguration['id']);
				echo $form->hidden('walletShopPaymentStatus', $eConfiguration['walletShopPaymentStatus']);
				echo $form->hidden('walletOnlineMin', $eConfiguration['walletOnlineMin']);
				echo $form->hidden('walletOnlineMax', $eConfiguration['walletOnlineMax']);
				echo $form->hidden('walletOnlineDefault', $eConfiguration['walletOnlineDefault']);
					echo $form->dynamicGroups($eConfiguration, ['walletCustomerAccountNumber', 'walletGiftVoucherAccountNumber']);
				echo $form->group(
					content: $form->submit(s("Enregistrer"))
				);

			echo $form->close();
		echo '</div>';

		$step++;

	}

	echo new \preaccounting\SaleUi()->getImport($data->eStructure, $data->cOperation, $data->cDocument, $data->from, $data->type, $step, $data->nImportable, $data->sections, $data->eRegister);

});

// Le rang garde sa place et son champ, pour que le choix se corrige : seuls la cellule du compte et
// l'étape d'import changent. Celle-ci porte le numéro 2, puisque la première étape reste affichée.
new AdaptativeView('doChooseAccount', function($data, AjaxTemplate $t) {

	$t->qs('#sale-account-'.$data->row)->innerHtml(
		new \preaccounting\SaleAccountUi()->getAccountCorrection($data->eStructure, $data->row, $data->targets, $data->accountNumber, $data->eAccount, $data->from)
	);

	$t->qs('#preaccounting-sale-import')->outerHtml(
		new \preaccounting\SaleUi()->getImport($data->eStructure, $data->cOperation, $data->cDocument, $data->from, 'invoice', 2, $data->nImportable, $data->sections)
	);

	$t->js()->success('preaccounting', ($data->accountNumber === NULL) ? 'Sale::accountRemoved' : 'Sale::accountUpdated');

});

new AdaptativeView('updateAccounts', function($data, PanelTemplate $t) {
	return new \preaccounting\SaleAccountUi()->updateAccounts($data->eStructure, $data->cRow, $data->products, $data->invoices, $data->from);
});

new AdaptativeView('updateCashAccounts', function($data, PanelTemplate $t) {
	return new \preaccounting\SaleAccountUi()->updateCashAccounts($data->eStructure, $data->cItem, $data->names, $data->products, $data->eRegister, $data->from);
});

new AdaptativeView('updateWalletAccount', function($data, PanelTemplate $t) {
	return new \preaccounting\SaleAccountUi()->updateWalletAccount($data->eStructure, $data->eWallet);
});
