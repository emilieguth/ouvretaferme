<?php
/**
 * Les postes de permanence du collectif (lot F1) : le planning en grille, une ligne par date, et les postes corrigés
 * date par date (R-52). La liste du collectif et son report sur les dates à venir (R-53) se règlent
 * sur `/ferme/{id}/configuration/permanences` (`page/configuration.p.php`).
 *
 * Un poste n'existe que sur une distribution : l'écran ne sert donc que les dates à venir, et la
 * fonctionnalité `duties` le ferme partout ailleurs.
 */
new \structure\StructurePage()
	->applyElement(fn($data, \structure\Structure $e) => \structure\StructureLib::connectDatabase($e, migrate: $e->canRead()))
	->read('/ferme/{id}/permanences', function($data) {

		$data->eStructure = $data->e;
		$data->help = \amap\StartLib::hasHelp($data->e);
		$data->eConfiguration = \amap\ConfigurationLib::readByStructure($data->e);

		if($data->eConfiguration->hasFeature('duties') === FALSE) {
			throw new NotExistsAction('amap\Duty');
		}

		// Le verdict se lit sans condition : réservé à l'écran sans date à venir, son `NULL` dirait à la
		// fois « rien ne manque » et « pas calculé ».
		$data->seasonMissing = \amap\DistributionLib::getCollectionMissing(\amap\DistributionLib::getCollectionPoints($data->e), $data->eConfiguration);

		// Ce que l'écran vide dit d'un fait manquant se règle sur l'histoire de l'AMAP, et non sur les
		// dates servies ci-dessous, qui ne sont que celles à venir : une AMAP dont toutes les dates sont
		// annulées en a bien déjà eu. Lu sans condition, pour la même raison que le verdict au-dessus.
		$data->hasDistribution = (\amap\DistributionLib::countByAmap($data->e) > 0);
		$data->seasonCreate = $data->eStructure->acceptAmapDates();

		$data->cDistribution = \amap\DutyLib::getPlanning(\amap\DistributionLib::getByAmap($data->e));
		$data->summary = \amap\DutyLib::getSummary($data->cDistribution);
		$data->columns = \amap\DutyLib::getColumns($data->cDistribution);
		$data->filter = \amap\DutyLib::getFilter(GET('filter'), $data->summary);

		// « Envoyer le planning » ouvre la campagne aux adhérents (`DutyUi::urlSendPlanning()`), que la
		// page de création ne remplit que d'une date à venir qui porte un poste.
		$data->planningSend = (
			\amap\DutyLib::getToSend($data->cDistribution)->notEmpty() and
			$data->e->canCommunication()
		);

		throw new AmapAction($data);

	}, validate: ['canManage', 'isAmap']);

/**
 * Ce que les trois gestes renvoient : la grille, ligne de chiffres comprise, et rien d'autre. Un poste
 * ajouté, renommé ou retiré peut ouvrir ou fermer une colonne, et toutes les lignes en dépendent.
 *
 * `ReloadAction` rejouerait la page entière en ajax (`ReloadAction::run()`, `framework/core/Action.php`),
 * en-tête et onglets compris. La granularité se décide ici, en PHP, et le client l'applique telle
 * quelle. Le filtre de la ligne de chiffres voyage comme l'origine, du lien qui ouvre le panneau
 * jusqu'au POST (`DutyUi::urlCreate()`), et la grille revient filtrée comme elle était partie.
 * Les panneaux le lisent contre l'énumération seule (`GET('filter', Duty::STAFFINGS)`) : ils ne
 * rendent pas la grille et ne font que le porter jusqu'au geste, qui le relit contre les comptes
 * (`DutyLib::getFilter()`), comme l'écran, pour ne jamais filtrer sur un état sans date.
 *
 * Deux états sortent pourtant de cette réponse, et retombent sur un rechargement complet parce que la
 * ligne touchée n'existe plus ou que la grille ne se lit plus : la date n'est plus à venir, et l'écran
 * qui bascule sur son bloc vide.
 *
 * Le premier cas n'est pas celui d'un panneau resté ouvert trop longtemps — `Duty::acceptWrite()`
 * refuse une date passée une porte plus tôt, par `NotExpectedAction`. Ce qu'il protège, c'est le
 * passage de minuit entre l'écriture et la relecture. Une date annulée par une autre main entre les
 * deux reste dans la liste, et sa ligne revient annulée.
 */
$refresh = function($data, string $fqn) {

	$data->eStructure = $data->e['distribution']['amap'];
	$data->cDistribution = \amap\DutyLib::getPlanning(\amap\DistributionLib::getByAmap($data->eStructure));
	$data->summary = \amap\DutyLib::getSummary($data->cDistribution);
	$data->columns = \amap\DutyLib::getColumns($data->cDistribution);
	$data->filter = \amap\DutyLib::getFilter(POST('filter'), $data->summary);

	$distributionId = $data->e['distribution']['id'];

	$data->eDistribution = $data->cDistribution->offsetExists($distributionId)
		? $data->cDistribution[$distributionId]
		: new \amap\Distribution();

	if(
		$data->eDistribution->empty() or
		(
			$data->summary['upcomingDuties'] === 0 and
			\amap\ConfigurationLib::readByStructure($data->eStructure)['duties'] === []
		)
	) {
		throw new ReloadAction('amap', $fqn);
	}

	throw new ViewAction($data);

};

new \amap\DutyPage()
	->getElement(fn($data) => \amap\DistributionLib::readByElement('amap\\Duty', INPUT('id', '?int')))
	->getCreateElement(function($data) {

		// La distribution est chargée avec sa sélection complète, donc avec son état et sa date de
		// boutique : `Duty::acceptWrite()` les lit, et un poste neuf qui ne les porterait pas lèverait
		// sur `expects()` au lieu de refuser proprement.
		//
		// `INPUT()` et non `GET()` : le même rappel sert le panneau, ouvert en GET, et sa création,
		// postée en POST.
		$eDistribution = \amap\DistributionLib::readByElement('amap\\Distribution', INPUT('distribution', '?int'))->validate();

		$eDuty = \amap\DutyLib::getNew($eDistribution);

		\amap\DutyLib::preparePoints($eDuty);

		return $eDuty;

	})
	->create(function($data) {

		$data->e['distribution']['withYear'] = \amap\DistributionLib::isOutsideYear($data->e['distribution']['shopDate']['deliveryDate'], \Clock::date());

		// Le point du bouton, s'il est l'un de ceux de la date : un lien se forge, et le poste se
		// rangerait sinon sous une bande qui n'existe pas. Une date d'un seul point n'a pas de bande par
		// point, son bouton n'en porte pas, et le poste s'y tient au seul point qu'elle sert.
		$point = GET('point', 'int');

		$data->e['point'] = ($data->e['cPoint']->count() > 1 and $data->e['cPoint']->offsetExists($point))
			? $data->e['cPoint'][$point]
			: new \shop\Point();

		$data->filter = GET('filter', \amap\Duty::STAFFINGS);

		throw new ViewAction($data);

	})
	->doCreate(fn($data) => $refresh($data, 'Duty::created'))
	// Le panneau du poste est le seul endroit d'où l'on désinscrit : il charge donc ses inscrits, et la
	// question du retrait, que `Duty::acceptDelete()` relit. Les deux ne sont pas dans `applyElement()`,
	// qui les ferait payer aussi aux trois gestes, dont aucun ne les lit.
	->update(function($data) {

		$data->e['cVolunteer'] = \amap\VolunteerLib::getByDuty($data->e);
		$data->e['assertDelete'] = $data->e->assertDelete();

		$data->e['distribution']['withYear'] = \amap\DistributionLib::isOutsideYear($data->e['distribution']['shopDate']['deliveryDate'], \Clock::date());

		$data->filter = GET('filter', \amap\Duty::STAFFINGS);

		throw new ViewAction($data);

	})
	->doUpdate(fn($data) => $refresh($data, 'Duty::updated'))
	->doDelete(fn($data) => $refresh($data, 'Duty::deleted'));
?>
