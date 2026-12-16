<?php
new AdaptativeView('/releves-de-prix', function($data, BaseTemplate $t) {

	// Même gabarit que /fonctionnalite/{feature} : c'est une page de présentation,
	// pas un écran du produit. Le conteneur est retiré et le titre passe par
	// \main\PublicUi::getHeader(), qui pose le bandeau, l'illustration et le fond.
	$t->mainContainer = FALSE;
	$t->header = '';
	$t->template .= ' presentation';

	$t->title = s("Relevés de prix des producteurs");
	$t->metaDescription = s("Les prix de vente pratiqués par les producteurs, par espèce. Prix moyens relevés chaque semaine, agrégés et anonymes.");

	$uiPublic = new \main\PublicUi();
	$ui = new \quotation\PublicUi($data->isLogged, $data->eStructureContribute);

	echo $uiPublic->getHeader(s("À quel prix vendre <balise>vos légumes</balise>&nbsp;?", ['balise' => '<span class="color-encre-accent">']));

	echo $ui->getSample($data->respondents, $data->date, $data->cQuotation);
	echo $ui->getCta();
	echo $ui->getPrices($data->respondents, $data->date, $data->cQuotation, $data->cSector);

});
?>
