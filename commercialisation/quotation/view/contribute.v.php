<?php
new AdaptativeView('/releves-de-prix/contribuer', function($data, BaseTemplate $t) {

	// Le gabarit des pages publiques : ni menu de structure, ni conteneur d'écran
	// produit. Quelqu'un qui arrive ici n'a pas de compte.
	$t->mainContainer = FALSE;
	$t->header = '';
	$t->template .= ' presentation';

	$t->title = s("Renseigner mes prix");
	$t->metaDescription = s("Partagez vos prix de vente et rejoignez les relevés de prix des producteurs et productrices.");

	$ui = new \quotation\ContributeUi();

	echo '<section class="quotation-contribute">';
		echo '<div class="container">';

			echo match($data->step) {
				'sector' => $ui->getSector($data->cSector, $data->contribution['sectors'] ?? []),
				'prices' => $ui->getPrices($data->cQuotation, $data->contribution['prices'] ?? [], $data->contribution['sectors'] ?? [], $data->reachable),
				'structure' => $ui->getStructure($data->eStructure, count($data->contribution['prices'] ?? []), $data->reachable),
				'account' => $ui->getAccount($data->contribution['structure'] ?? [], count($data->contribution['prices'] ?? []), $data->eUser, $data->eInvite, $data->reachable),
			};

		echo '</div>';
	echo '</section>';

});
?>
