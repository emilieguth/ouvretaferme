<?php
new AdaptativeView('/commande/{id}/carte', function($data, BaseTemplate $t) {

	$t->title = s("Carte de votre abonnement");

	$back = '<a href="'.\selling\OrderUi::url($data->ePass['sale']).'" class="btn btn-outline-primary">'.\Asset::icon('chevron-left').' '.s("Revenir à la commande").'</a>';

	$t->header = new \selling\OrderUi()->getStructureHeader($data->ePass['structure'], $data->ePass['customer'], $back);

	echo new \pass\SubscribeUi()->getCard($data->ePass);

});
?>
