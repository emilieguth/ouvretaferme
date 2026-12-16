<?php
new AdaptativeView('/@/previsionnel-financier', function($data, StructureTemplate $t) {

	$t->nav = 'projection';

	$t->title = s("Le prévisionnel financier de {value}", $data->eStructure['name']);
	$t->canonical = \projection\ProjectionUi::url($data->eStructure);

	$t->mainTitle = new \projection\ProjectionUi()->getTitle($data->eProjection, $data->periods, $data->hasDashboard);

	echo new \projection\ProjectionUi()->get($data->eStructure, $data->eProjection);

});

new AdaptativeView('hasVat', function($data, StructureTemplate $t) {

	$t->nav = 'projection';

	$t->title = s("Le prévisionnel financier de {value}", $data->eStructure['name']);
	$t->canonical = \projection\ProjectionUi::url($data->eStructure);

	$t->mainTitle = new \projection\ProjectionUi()->getTitle($data->eProjection, $data->periods, $data->hasDashboard);

	// La redevabilité ne s'enregistre qu'une fois le pays vérifié, comme tout le paramétrage de la TVA
	if($data->eStructure->isVerifiedCountry() === FALSE) {
		echo new \structure\StructureUi()->getLegalForm($data->eStructure, onlyCountry: TRUE);
	} else {
		echo new \projection\ProjectionUi()->getHasVat($data->eStructure, $data->eProjection, $data->eConfiguration, $data->hasVatConfigured);
	}

});

/*
 * Une saisie, un choix de source ou un retour au calcul ne changent que la ligne, son poste, et les
 * totaux qu'elle nourrit : la réponse ne remplace que ces nœuds. Les autres lignes ne dépendent que de
 * leurs propres sources, si bien que leur rendu ne bouge pas. Toute ligne change les soldes de chaque
 * mois, donc la trésorerie ; une ligne de trésorerie ne fait ni le résultat ni la cascade.
 */
new JsonView('doUpdateLine', function($data, AjaxTemplate $t) {

	$ui = new \projection\ProjectionUi();

	$eProjectionLine = $data->eProjectionLine;

	// L'écran de départ ne vit qu'avant les onglets d'un prévisionnel vide : il se retire, puis revient s'il le faut
	$t->qs('#projection-start')->remove();

	if($data->eProjection['isEmpty']) {
		$t->qs('#projection')->insertAdjacentHtml('beforebegin', $ui->getStart($data->eProjection));
	}

	$t->qs('#projection-counter')->outerHtml($ui->getCounter($data->eProjection));
	$t->qs('#projection-line-'.$eProjectionLine['line'])->outerHtml($ui->getLine($data->eStructure, $data->eProjection, $eProjectionLine));
	$t->qs('#projection-group-'.$eProjectionLine['group'])->outerHtml($ui->getGroupHead($data->eStructure, $data->eProjection, $eProjectionLine['group']));

	// Le compteur du menu peut apparaître ou disparaître avec la saisie : il se retire, puis revient s'il le faut
	$t->qs('#projection-menu-'.$eProjectionLine['group'])->remove();

	if(\projection\ProjectionUi::hasGroupMenuValue($data->eProjection, $eProjectionLine['group'])) {
		$t->qs('#projection-option-'.$eProjectionLine['group'])->insertAdjacentHtml('beforeend', $ui->getGroupMenuValue($data->eProjection, $eProjectionLine['group']));
	}

	$t->qs('#projection-treasury')->outerHtml(new \projection\TreasuryUi()->getTreasury($data->eStructure, $data->eProjection));

	// Seule une ligne du résultat fait le résultat et la cascade, et son taux de TVA ne change que la trésorerie
	if(in_array($eProjectionLine['group'], \projection\ProjectionSetting::GROUPS) and $data->isResultChanged) {
		$t->qs('#projection-settings-figures')->outerHtml($ui->getSettingsFigures($data->eProjection));
		$t->qs('#projection-result')->outerHtml($ui->getResult($data->eStructure, $data->eProjection));
		$t->qs('#projection-cascade')->outerHtml($ui->getCascade($data->eProjection));
	}

});
/*
 * Une hypothèse de TVA ne change que le poste TVA, dont la ligne d'avant la période paraît ou disparaît avec
 * la fréquence, son entrée de menu et la trésorerie : le résultat et la cascade restent hors taxes. Quand le
 * prévisionnel passe d'une déclaration calculée à une CA12, ou l'inverse, le taux de TVA paraît ou disparaît sur chaque
 * ligne en banque du résultat, qui se redessine seule, et sur chaque investissement, dont le poste se redessine entier.
 * La trésorerie reste un bloc : la ligne TVA déplace le solde de chaque mois, et par lui tous les rangs qui en dépendent.
 */
new JsonView('doResetVat', function($data, AjaxTemplate $t) {

	$ui = new \projection\ProjectionUi();

	$groups = [\projection\ProjectionSetting::VAT];

	if($data->isVatComputedChanged) {
		$groups = [\projection\ProjectionSetting::INVESTMENT, ...$groups];
	}

	foreach($data->cProjectionLineVatRate as $eProjectionLine) {
		$t->qs('#projection-line-'.$eProjectionLine['line'])->outerHtml($ui->getLine($data->eStructure, $data->eProjection, $eProjectionLine));
	}

	$t->qs('#projection-counter')->outerHtml($ui->getCounter($data->eProjection));

	foreach($groups as $group) {

		$t->qs('#projection-deck-'.$group)->outerHtml($ui->getGroup($data->eStructure, $data->eProjection, $group));

		$t->qs('#projection-menu-'.$group)->remove();

		if(\projection\ProjectionUi::hasGroupMenuValue($data->eProjection, $group)) {
			$t->qs('#projection-option-'.$group)->insertAdjacentHtml('beforeend', $ui->getGroupMenuValue($data->eProjection, $group));
		}

	}

	$t->qs('#projection-treasury')->outerHtml(new \projection\TreasuryUi()->getTreasury($data->eStructure, $data->eProjection));

});
?>
