<?php
// La forme de la page hors démo (`main/main/view/demo.v.php`) : une impasse où rien n'est cassé. L'adresse canonique
// est posée sans la requête, qui porte le code d'autorisation.
new AdaptativeView('/caisse-mobile/oauth', function($data, BaseTemplate $t) {

	$t->title = s("Caisse mobile");
	$t->canonical = \Lime::getUrl().'/caisse-mobile/oauth';
	$t->metaNoindex = TRUE;

	$h = '<div class="text-center mt-3 mb-3">';
		$h .= \main\DesignUi::getErrorTitle(s("L'application Caisse mobile n'est pas installée sur ce téléphone"));
		$h .= '<div class="util-buttons util-buttons-center mt-2">';
			$h .= '<a href="'.\Lime::getUrl().'" class="btn btn-primary">'.s("Revenir à l'accueil").'</a>';
		$h .= '</div>';
		$h .= '<div class="util-signature-mascot">'.\Asset::svg('main', 'friends/abeille.svg').'</div>';
	$h .= '</div>';

	$t->header = $h;

});
?>
