<?php
new AdaptativeView('/@/cahier-de-caisse', function($data, StructureTemplate $t) {

	$t->title = s("Cahiers de caisse de {value}", $data->eStructure['name']);
	$t->canonical = \structure\StructureUi::urlCash();

	$t->nav = 'cash';

	// Sans cahier, la page porte déjà son geste, le formulaire de création sous l'affiche ou, faute de mode
	// de règlement actif, l'appel à en activer un dans l'affiche : l'en-tête ne le double pas. Sans
	// informations légales, aucun cahier ne peut se créer.
	if(
		$data->eStructure->isLegalInfo() and
		$data->canCreateRegister and
		$data->ccRegister->notEmpty()
	) {
		$create = \main\DesignUi::getCreateButton(\structure\StructureUi::urlConnected('/cash/register:create'), s("Nouveau cahier"));
	} else {
		$create = '';
	}

	$t->mainTitle = \main\DesignUi::getPageHeader(s("Cahiers de caisse"), create: $create);

	if($data->ccRegister->empty()) {
		echo new \cash\RegisterUi()->getStart($data->isWithoutMethod, $data->canActivateMethod);
	}

	if($data->eStructure->isLegalInfo() === FALSE) {

		echo '<h3>'.s("Informations requises sur votre structure").'</h3>';
		echo new \structure\StructureUi()->getLegalForm($data->eStructure);

	} else {

		if($data->ccRegister->empty()) {

			// Sans mode de règlement actif, le geste qui en active un est dans l'affiche.
			if($data->eRegisterCreate['cPaymentMethod']->notEmpty()) {
				echo '<h3>'.s("Configurer mon cahier de caisse").'</h3>';
				echo new \cash\RegisterUi()->create($data->eRegisterCreate, start: TRUE)->body;
			}

		} else {

			echo new \cash\RegisterUi()->getList($data->ccRegister);

			if(\structure\Structure::getConnected()->canManageAccounting()) {

				echo \main\DesignUi::getDeckEntry(
					\structure\StructureUi::urlConnected('/cash/archives'),
					'archive',
					'accounting',
					s("Archivage des données"),
					s("La fonction d'archivage vise à assurer la conformité fiscale vis-à-vis de l'article 286 du code général des impôts.")
				);

			}

		}

	}

});

new AdaptativeView('get', function($data, StructureTemplate $t) {

	$t->title = strip_tags(\cash\RegisterUi::getName($data->eRegisterCurrent));
	$t->canonical = \structure\StructureUi::urlCash();

	$t->nav = 'cash';

	if($data->eRegisterCurrent['operations'] > 0) {
		$search = new \cash\CashOmniboxUi()->get($data->eRegisterCurrent, $data->search, $data->ccCash->getFound());
	} else {
		$search = '';
	}

	$t->mainTitle = new \cash\HeaderUi()->getHeader($data->eRegisterCurrent, $search, $data->eProofOrigin);

	if($data->openLink) {
		echo new \cash\HeaderUi()->getLinkOpen($data->eRegisterCurrent);
	}

	echo new \cash\HeaderUi()->getPartnerStart($data->eRegisterCurrent);

	// Un cahier désactivé, verrouillé ou dont le brouillard est plein le dit avant tout le reste
	if($data->eRegisterCurrent['operations'] > 0) {
		echo new \cash\CashUi()->getChoice($data->eRegisterCurrent);
	}

	// Le mois montré, où ramène un panneau ouvert d'ici quand un geste le vide
	$month = ($data->eRegisterCurrent['operations'] === 0 or $data->flow) ? NULL : $data->selectedMonth;

	echo new \cash\HeaderUi()->getRecord($data->eRegisterCurrent, $month);

	if($data->eRegisterCurrent['operations'] > 0) {

		$closing = \cash\CashUi::getClosingState($data->eRegisterCurrent, $data->ccCash, $data->monthData, $data->search);

		echo new \cash\HeaderUi()->getBlocking($data->eRegisterCurrent, $closing, $month, $data->hasVatGate);

		// Un geste parti d'un panneau recharge parfois la page entière : le panneau se rouvre de lui-même
		if($data->panel !== NULL) {
			echo new \cash\HeaderUi()->getPanelOpen($data->eRegisterCurrent, $data->panel, $month, $data->bound);
		}

		if($data->flow === FALSE) {
			echo new \cash\HeaderUi()->getTimeline($data->eRegisterCurrent, $data->monthsByYear, $data->selectedMonth, $data->yearBefore, $data->yearAfter);
		}

		echo new \cash\CashUi()->getRegularization($data->eRegisterCurrent);
		echo new \cash\CashUi()->getCashAccountGap($data->eRegisterCurrent);
		echo new \cash\HeaderUi()->getPartnerUnlinked($data->eRegisterCurrent);

		if($data->flow) {
			echo new \cash\CashUi()->getFlowList($data->eRegisterCurrent, $data->ccCash, $data->ccCashDay, $data->search, page: $data->page);
		} else {
			echo new \cash\CashUi()->getMonthlyList($data->eRegisterCurrent, $data->ccCash, $data->ccCashDay, $data->selectedMonth, $closing);
		}

	} else {

		// Un cahier relié sans opération dont le compte retire l'accès ne recevra rien avant la reconnexion
		$tile = \cash\HeaderUi::getTileReconnect($data->eRegisterCurrent);

		if($tile !== '') {
			echo \main\DesignUi::getFigures([$tile], 'mb-2', 'overflow');
		}

		echo new \cash\CashUi()->start($data->eRegisterCurrent);

	}

});

/**
 * Le panneau d'un geste de la page : le titre du mois, une tuile ou « Plus d'actions ». Il se prépare comme la page
 * (`$prepare` de `index.p.php`) ; vidé par les gestes qu'on y fait, il ramène au cahier (`panelEmpty`).
 * Tant que l'exercice d'une facture reçue ne dit pas si la structure est redevable de la TVA, l'import pose la
 * question en tête (`HasVatUi`), que la tuile « À paramétrer » ouvre : les ventes s'importent sans l'attendre.
 */
new AdaptativeView('panel', function($data, PanelTemplate $t) {

	$body = match($data->panel) {
		'import' => ($data->hasVatGate ? new \financialYear\HasVatUi()->getGate($data->eStructure, $data->eFinancialYearHasVat, $data->eConfiguration, $data->gesture, $data->isHasVatWritable) : '').new \cash\CashUi()->getImport($data->eRegisterCurrent, $data->cCashflow, $data->cInvoice, $data->cSale, $data->cWallet, $data->cInvoicing),
		'todo' => new \cash\TodoUi()->get($data->eRegisterCurrent, $data->cTodo, $data->nTodo, $data->nTodoPage, $data->todoPage, $data->cSaleIgnored, $data->todoUntil),
		'validate' => new \cash\CashUi()->getClosing($data->eRegisterCurrent, $data->ccCash, $data->monthData, $data->search),
	};

	return new \cash\HeaderUi()->getPanel($data->eRegisterCurrent, $data->panel, $body);

});

new JsonView('panelEmpty', function($data, AjaxTemplate $t) {

	$t->ajaxRedirect($data->url, purgeLayers: TRUE);

});

// Changer de page dans « À traiter » ne rend que la file, et pose la page dans l'adresse du panneau : un geste
// sur une de ses lignes recharge le panneau sur cette page
new JsonView('todoList', function($data, AjaxTemplate $t) {

	$todo = new \cash\TodoUi()->get($data->eRegisterCurrent, $data->cTodo, $data->nTodo, $data->nTodoPage, $data->todoPage, $data->cSaleIgnored, $data->todoUntil);

	// Une file vidée entre-temps par un import ne disparaît pas du panneau : elle dit qu'elle est vide, comme le
	// panneau ouvert sur une file vide
	if($todo === '') {
		$todo = '<div id="cash-todo">'.\cash\HeaderUi::getPanelEmpty('todo').'</div>';
	}

	$t->qs('#cash-todo')->outerHtml($todo);

	$t->js()->updateHistory('todo', (string)$data->todoPage);

});
?>
