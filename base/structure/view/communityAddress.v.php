<?php
/**
 * La page d'un réseau sur son adresse publique, quand il propose des formations : le bandeau, les
 * dates à venir, puis l'accès aux relevés de prix s'il a une collecte ouverte au public et à ses
 * questions fréquentes s'il en a publié. Le gabarit public des relevés, dans le conteneur des pages
 * publiques du réseau (`learning\DatePublicUi::getPublic()`).
 */
new AdaptativeView('/reseau/{fqn}', function($data, BaseTemplate $t) {

	$t->mainContainer = FALSE;
	$t->header = '';
	$t->template .= ' presentation learning-public';

	$t->title = $data->eStructure['name'];

	$ui = new \learning\DatePublicUi($data->eStructure, $data->eCommunity, embed: FALSE);

	$h = $ui->getBanner(\learning\DatePublicUi::getBannerSubtitle($data->withQuotation));

	$h .= '<div class="container mt-2">';

		$h .= $ui->getList($data->cCourseDated, $data->cCourse);

		if($data->withQuotation) {
			$h .= \quotation\ResponseUi::getCommunityAccess($data->eCommunity, $data->eStructure['eCollectPublic']);
		}

		$h .= $ui->getFaqAccess($data->faqs);

	$h .= '</div>';

	echo \learning\DatePublicUi::getPublic($h);

});
?>
