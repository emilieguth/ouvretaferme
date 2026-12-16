<?php
new AdaptativeView('/amap/{id@int}/permanences', function($data, AmapTemplate $t) {

	$t->title = s("{tab} · {amap}", ['tab' => \amap\HomeUi::getSpaceLabel('duty'), 'amap' => $data->eStructure['name']]);
	$t->nav = 'amap-space';
	$t->subNav = 'duty';

	$t->mainTitle = \amap\HomeUi::getTitle();
	$t->spaceTab = TRUE;
	$t->mainTabs = \amap\HomeUi::getTabs($data->eStructure, $data->amapMenus['amap-space'], 'duty');

	echo new \amap\VolunteerUi()->get($data->eStructure, $data->eConfiguration, $data->eCustomer, $data->eVolunteerNext, $data->cVolunteer, $data->cVolunteerAfter, $data->counts, $data->dutiesRequired, $data->period, $data->cDutyOpen, $data->cDistributionOpen, $data->cPointOpen, $data->distributionsLater);

});

new AdaptativeView('create', function($data, PanelTemplate $t) {
	return new \amap\VolunteerUi()->create($data->e, $data->cCustomer, $data->dutiesRequired, $data->filter);
});

/**
 * Ni l'un ni l'autre geste ne renvoie la page : chacun ne renvoie que ce qu'il change.
 *
 * <b>Du côté du bureau</b>, les deux rendent la même réponse et ne diffèrent que par leur annonce : les
 * cases et l'état de la date touchée, dans sa ligne restée en place (`DutyUi::getDateCells()`), et la
 * ligne de chiffres, qui compte les dates par état. Un inscrit ne change aucun nom de poste, donc
 * aucune colonne.
 *
 * <b>Du côté de l'adhérent</b>, l'éclairage du poste touché tient lieu d'annonce : un message ne
 * dirait que ce que l'écran montre.
 *
 * Une inscription : le poste pris quitte « Où il manque du monde » et arrive dans ce que l'adhérent
 * tient, où il s'éclaire, sur la carte s'il devient la prochaine permanence, sur sa ligne sinon, dans la
 * période ou dans le bloc qui la suit. Ce que l'adhérent tient revient d'un bloc, rien n'y partant.
 * Dans la liste à prendre, la ligne prise s'efface à sa place pendant que les suivantes remontent : la
 * table reste dans la page pour porter sa copie, et ne reçoit que ses lignes. Une liste qui se vide part
 * entière, titre compris.
 *
 * Une désinscription : le poste quitté s'efface de la période et revient dans « Où il manque du monde »,
 * sans s'y éclairer, une place rendue au collectif n'étant pas un geste qu'on salue : le compteur de la
 * période qui baisse suffit à le dire. La table de la période reste dans la page pour porter la copie de
 * la ligne qui part, donc la carte, le titre avec son bilan et les lignes se remplacent un à un. Une
 * période qui se vide part entière, et la carte qui la remplace dit ce que demande la charte quand elle
 * fixe une part. La liste à prendre revient d'un bloc, rien n'y partant.
 *
 * Le bloc d'après la période revient entier à chaque désinscription, sans mouvement : la carte qui part
 * peut y être prise, et la ligne qui la reprend y perd alors son bouton. Un poste quitté après la
 * période ne touche pas à la période, la carte de tête ne pouvant pas y passer.
 *
 * `$render()` rend la vue d'un geste, et `AdaptativeView` reçoit `$data` du cadriciel plutôt que de
 * se le faire passer de vue en vue.
 */
$render = fn(string $fqn) => function($data, AjaxTemplate $t) use($fqn) {

	if($data->origin === 'duty') {

		// Le geste a pu vider l'état filtré : le filtre tombe alors (`DutyLib::getFilter()`), et le planning
		// revient entier, toutes ses dates rendues, chacun de ses liens ayant perdu le filtre qu'un geste
		// suivant aurait reposté. L'adresse garde le sien : la réponse ferme un panneau qui revient en
		// arrière dans l'historique après coup (`Lime.History.popLayer()`). Un rechargement de cette adresse
		// repasse par `DutyLib::getFilter()` : il rend la grille filtrée, chiffre marqué compris, si l'état
		// a de nouveau des dates, et entière sinon.
		if($data->filterDropped) {
			$t->qs('#amap-duty-planning')->outerHtml(\amap\DutyUi::getPlanning($data->eStructure, $data->cDistribution, $data->columns, $data->summary, NULL));
		} else {
			$t->qs('#amap-duty-date-'.$data->eDistribution['id'])
				->innerHtml(\amap\DutyUi::getDateCells($data->eDistribution, $data->columns, $data->filter))
				->setAttribute('data-staffing', $data->eDistribution['staffing']);
			$t->qs('#amap-duty-figures')->outerHtml(\amap\DutyUi::getFigures($data->eStructure, $data->summary, $data->filter));
		}

		$t->js()->closePanel('#panel-amap-duty-update');
		$t->js()->closePanel('#panel-amap-volunteer-create');
		$t->js()->success('amap', $fqn);

		return;

	}

	$ui = new \amap\VolunteerUi();
	$eVolunteer = $data->e;

	if($fqn === 'Volunteer::created') {

		$t->qs('#amap-volunteer-mine')->outerHtml($ui->getMine($data->eStructure, $data->eConfiguration, $data->eVolunteerNext, $data->cVolunteer, $data->cVolunteerAfter, $data->counts, $data->dutiesRequired, $data->period, $data->cDutyOpen));

		if($data->cDistributionOpen->empty()) {
			$t->qs('#amap-volunteer-open-title')->remove(vanish: TRUE);
			$t->qs('#amap-volunteer-open-list')->remove(vanish: TRUE);
			$t->qs('#amap-volunteer-open')->innerHtml('');
		} else {
			$t->qs('#amap-volunteer-open-duty-'.$eVolunteer['duty']['id'])->remove(vanish: TRUE);
			$t->qs('#amap-volunteer-open-list')->innerHtml($ui->getOpenList($data->eCustomer, $data->cDistributionOpen, $data->cPointOpen));
			$t->qs('#amap-volunteer-open-more')->innerHtml($ui->getOpenMore($data->distributionsLater));
		}

		$t->js()->highlight([$eVolunteer->is($data->eVolunteerNext) ? '#amap-volunteer-next .util-deck' : '#amap-volunteer-period-'.$eVolunteer['id']]);

	} else {

		$t->qs('#amap-volunteer-next')->outerHtml($ui->getHead($data->eStructure, $data->eConfiguration, $data->eVolunteerNext, $data->cVolunteer, $data->dutiesRequired, $data->period, $data->cDutyOpen, $data->counts['exempt']));

		if($data->inPeriod) {

			if($data->cVolunteer->empty()) {
				$t->qs('#amap-volunteer-period-title')->remove(vanish: TRUE);
				$t->qs('#amap-volunteer-period-list')->remove(vanish: TRUE);
				$t->qs('#amap-volunteer-period')->innerHtml($ui->getPeriodInside($data->eStructure, $data->eConfiguration, $data->eVolunteerNext, $data->cVolunteer, $data->counts, $data->dutiesRequired, $data->period));
			} else {
				$t->qs('#amap-volunteer-period-'.$eVolunteer['id'])->remove(vanish: TRUE);
				$t->qs('#amap-volunteer-period-title')->outerHtml($ui->getPeriodTitle($data->eStructure, $data->eConfiguration, $data->counts, $data->dutiesRequired, $data->period));
				$t->qs('#amap-volunteer-period-list')->innerHtml($ui->getPeriodList($data->eVolunteerNext, $data->cVolunteer));
			}

		}

		$t->qs('#amap-volunteer-after')->innerHtml($ui->getAfterInside($data->eVolunteerNext, $data->cVolunteerAfter, $data->period));

		$t->qs('#amap-volunteer-open')->innerHtml($ui->getOpenInside($data->eCustomer, $data->cDistributionOpen, $data->cPointOpen, $data->distributionsLater));

	}

};

new AdaptativeView('doCreate', $render('Volunteer::created'));

new AdaptativeView('doDelete', $render('Volunteer::deleted'));

new JsonView('query', function($data, AjaxTemplate $t) {

	$results = [];

	foreach($data->cCustomer as $eCustomer) {
		$results[] = \amap\VolunteerUi::getAutocompleteCustomer($eCustomer, $data->dutiesRequired);
	}

	$t->push('results', $results);

});
?>
