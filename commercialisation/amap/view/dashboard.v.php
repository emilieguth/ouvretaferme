<?php
new AdaptativeView('/ferme/{id}/tableau-de-bord', function($data, AmapTemplate $t) {

	$t->title = s("Le tableau de bord de {value}", $data->e['name']);

	$t->nav = 'amap-dashboard';

	$t->mainContainer = FALSE;

	if($data->hero === FALSE) {

		// Une tête de rang 2 descend sous le nom de l'AMAP et l'onglet maison actif, qui nomment déjà l'écran.
		if($t->getTitleLevel() === 1) {
			$t->mainTitle = \main\DesignUi::getPageHeader(s("Tableau de bord"), tools: \amap\HelpUi::getButton('dashboard', $data->help));
		} else {
			$t->mainTitle = '';
		}

		if($data->closed) {
			echo '<div class="container">'.\structure\StructureAmapUi::getClosedLine($data->eStructure).'</div>';
		}

	} else {

		// Le jeton borne la feuille à cet écran : la navigation ajax ne retire pas la `<link>` du
		// package, et ses règles visent le mobilier du gabarit, commun à toutes les pages de l'AMAP.
		$t->template .= ' amap-dashboard ';
		$t->mainTitle = '';

		\Asset::css('amap', 'dashboard.css');

		// Sur le gabarit et non en `echo` : un hôte qui garde le nom de l'AMAP dans sa tête y pose les
		// chiffres à la place de la bande.
		$uiDashboard = new \amap\DashboardUi();

		$t->mainHero = $uiDashboard->getHero($data->figures, $data->help);
		$t->mainFigures = $uiDashboard->getFigures($data->figures);

		// Sous la bande et non au-dessus, pour ne pas la séparer du bandeau qu'elle prolonge.
		if($data->closed) {
			echo '<div class="container mt-2">'.\structure\StructureAmapUi::getClosedLine($data->eStructure).'</div>';
		}

	}

	// Sans tête d'écran, le premier titre du contenu suit directement le `h1` de la bande.
	echo new \dashboard\DashboardUi()->getUnivers($data->eStructure, $data->blocks, underHero: ($t->mainTitle === ''));

});

new JsonView('doPostponeStart', function($data, AjaxTemplate $t) {

	$block = '#'.\dashboard\DashboardUi::getBlockId('amap-start');

	// Seul le corps change : le titre de la cellule dépend de la tête de l'écran, que la réponse ne
	// connaît pas, et son pied mène toujours au même endroit. Une mise en route faite emporte la cellule,
	// et le rang large qu'elle était seule à occuper : son filet resterait sans rien au-dessus, ce que
	// `getUnivers()` ne rend pas au rechargement.
	if($data->start === NULL) {
		$t->qs('.dashboard-univers-wide:has(> '.$block.':only-child)')->remove();
		$t->qs($block)->remove();
	} else {
		$t->qs($block.' > .util-board-column-body')->innerHtml(new \amap\StartUi()->getProcedure($data->eStructure, $data->start));
	}

});
?>
