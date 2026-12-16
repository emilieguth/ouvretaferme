<?php
// La forme des pages 403 et 404 (error.v.php), plus le geste qui ramène à l'accueil : le visiteur est dans une
// impasse comme sur elles, mais rien n'y est cassé, d'où l'absence de `data-error-page`.
new AdaptativeView('/hors-demo', function($data, BaseTemplate $t) {

	$t->title = s("Page non disponible dans la démo");
	$t->metaNoindex = TRUE;

	$h = '<div class="text-center mt-3 mb-3">';
		$h .= \main\DesignUi::getErrorTitle(s("Cette page n'est pas disponible dans la démo"));
		$h .= '<h2>'.s("Les boutiques en ligne, les sites internet, les pages des réseaux et l'API ne s'ouvrent pas dans la démo.").'</h2>';
		$h .= '<div class="util-buttons util-buttons-center mt-2">';
			$h .= '<a href="'.\Lime::getUrl().'" class="btn btn-primary">'.s("Revenir à l'accueil").'</a>';
		$h .= '</div>';
		$h .= '<div class="util-signature-mascot">'.\Asset::svg('main', 'friends/abeille.svg').'</div>';
	$h .= '</div>';

	$t->header = $h;

});
?>
