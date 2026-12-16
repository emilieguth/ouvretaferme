<?php
/**
 * Le tableau de bord du bureau, adresse d'arrivée d'une AMAP (`StructureUi::url()`).
 *
 * Réservé au bureau (`canManage()`) : C6 l'ouvrira au référent, avec ce que le référent y lit.
 * Ses blocs sont ceux que l'AMAP déclare (`DashboardLib::getBlocks()`), lus par le moteur du tableau
 * de bord : une AMAP n'a pas l'accueil des producteurs, qui les montrerait sinon. Tant qu'elle n'est
 * pas faite, la mise en route en est le premier bloc (`amap-start`).
 */
new \structure\StructurePage()
	->applyElement(fn($data, \structure\Structure $e) => \structure\StructureLib::connectDatabase($e, migrate: $e->canRead()))
	->read('/ferme/{id}/tableau-de-bord', function($data) {

		$data->eStructure = $data->e;
		$data->help = \amap\StartLib::hasHelp($data->eStructure);

		$data->blocks = \dashboard\DashboardLib::loadSection($data->eStructure, 'amap');

		// L'étape des adhérents de la mise en route porte « Ajouter depuis mes clients ».
		if(array_key_exists('amap-start', $data->blocks)) {
			\amap\CustomerLinkLib::fillAddable($data->eStructure, \user\ConnectionLib::getOnline());
		}

		// Une AMAP fermée garde son tableau de bord, qui sert ce qui court : la tête dit la fermeture.
		$data->closed = ($data->eStructure->active() === FALSE);

		if($data->closed) {
			\amap\CloseLib::fillServing($data->eStructure);
		}

		// La bande paraît tant qu'une distribution tenue est à venir : une distribution annulée n'aura pas
		// lieu. Sans elle, le bureau n'a plus rien à suivre ici, et l'AMAP retrouve la tête ordinaire.
		$data->hero = (\amap\DistributionLib::getSummary(\amap\DistributionLib::getByAmap($data->eStructure))['upcoming'] > 0);

		if($data->hero) {
			$data->figures = \amap\DashboardLib::getFigures($data->eStructure, \Clock::date());
		}

		throw new AmapAction($data);

	}, validate: ['canManage', 'isAmap']);

/**
 * « Plus tard » sur une étape de la mise en route. Le droit est celui d'écrire les réglages de l'AMAP
 * (`Configuration::canUpdate()`), jamais celui de l'écran ni du bloc, qui peuvent s'ouvrir à d'autres
 * rôles.
 *
 * La réponse rend le bloc de la mise en route sans repasser par la route d'un bloc, que le socle ferme
 * à toute AMAP (`DashboardSetting::isEnabled()`) : la donnée est celle que `load()` lit, sans cache
 * déclaré, donc celle d'un rechargement.
 */
new \amap\ConfigurationPage()
	->getElement(function($data) {

		$data->eStructure = \structure\StructureLib::getById(INPUT('amap'));

		\amap\DistributionLib::connectAmap($data->eStructure);

		return \amap\ConfigurationLib::readByStructure($data->eStructure);

	})
	// `acceptStart()` juge l'AMAP sur son statut : la ligne porte la structure que la page a lue.
	->applyElement(function($data, \amap\Configuration $eConfiguration) {
		$eConfiguration['amap'] = $data->eStructure;
	})
	->write('doPostponeStart', function($data, \amap\Configuration $eConfiguration) {

		$fw = new FailWatch();

		\amap\ConfigurationLib::postponeStart($eConfiguration, $_POST);

		$fw->validate();

		$data->start = \amap\StartLib::getByAmap($data->eStructure);

		\amap\CustomerLinkLib::fillAddable($data->eStructure, \user\ConnectionLib::getOnline());

		throw new ViewAction($data);

	}, validate: ['canUpdate', 'acceptStart']);
?>
