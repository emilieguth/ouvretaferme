<?php
/**
 * Les réglages du calendrier d'une AMAP : le jour de distribution et la fenêtre de commande par défaut
 * (lot E1, planche `e1-reglages`).
 *
 * La ligne se retrouve par l'AMAP et non par son id : la mise en route ne connaît que la structure.
 * Une structure qui n'est pas une AMAP n'a pas de ligne, et `validate()` rend alors 404. Le droit est
 * `canUpdate()` → `canRead()` : administrer l'AMAP.
 */

// Ce que les rangées de Paramètres lisent et que la ligne ne porte pas. La page entière et la carte
// qu'un interrupteur renvoie le préparent ici, pour que la réponse ciblée rende la carte à
// l'identique de la page.
$prepareSettings = function(\amap\Configuration $eConfiguration): void {

	$eConfiguration['orderStartWeekday'] = $eConfiguration->getOrderWeekday('orderStart');
	$eConfiguration['orderEndWeekday'] = $eConfiguration->getOrderWeekday('orderEnd');
	$eConfiguration['settings'] = \amap\StartLib::getSettings($eConfiguration);
	$eConfiguration['cMethodAccepted'] = $eConfiguration->hasFeature('membership') ? \amap\ConfigurationLib::getMembershipMethods($eConfiguration) : new \Collection();
	$eConfiguration['eShop'] = $eConfiguration->hasFeature('shop') ? \shop\ShopLib::getByAmap($eConfiguration['amap']) : new \shop\Shop();

	// La carte dit l'adresse de la boutique, qui se compose sous le nom de la structure là où il en faut un.
	if($eConfiguration['eShop']->notEmpty()) {
		\shop\ShopLib::loadUrls(new \Collection([$eConfiguration['eShop']]));
	}

};

new \amap\ConfigurationPage()
	->getElement(function($data) {

		$eStructure = \structure\StructureLib::getById(INPUT('amap'));

		\amap\DistributionLib::connectAmap($eStructure);

		return \amap\ConfigurationLib::readByStructure($eStructure);

	})
	->applyElement(function($data, \amap\Configuration $eConfiguration) {

		$eConfiguration['orderStartWeekday'] = $eConfiguration->getOrderWeekday('orderStart');
		$eConfiguration['orderEndWeekday'] = $eConfiguration->getOrderWeekday('orderEnd');

		// Lu par la porte de la fenêtre (`acceptUpdateWindow()`), que `validate()` juge avant l'action,
		// et par la carte du calendrier que l'interrupteur de la boutique renvoie.
		\amap\ConfigurationLib::fillOrdersByDate($eConfiguration);

	})
	->update()
	->update(page: 'updateWindow', addValidate: ['acceptUpdateWindow'])
	// Les trois « Enregistrer » de la page des permanences répondent par `ViewAction`, jamais par
	// `ReloadAction`, qui rejoue la page entière en ajax (`framework/core/Action.php:553-561`) :
	// enregistrer un formulaire effacerait alors la saisie non enregistrée des deux autres, et le
	// bandeau vert ferait croire que rien n'a été perdu. Chacun ne rend donc que ce qui change chez lui.
	->doUpdate(fn($data) => throw new ReloadAction('amap', 'Configuration::updated'))
	// Le point de retrait par défaut, choisi depuis la page des points. `write()` et non
	// `doUpdateProperties`, qui construit sans laisser poser avant la liste que l'étape `owned`
	// de `Configuration::properties()` relit, et que seul le Lib peut lire.
	->write('doUpdatePointDefault', function($data, \amap\Configuration $eConfiguration) {

		$eConfiguration['cPoint'] = \amap\DistributionLib::getCollectionPoints($eConfiguration['amap']);

		$fw = new FailWatch();

		$eConfiguration->build(['pointDefault'], $_POST);

		$fw->validate();

		\amap\ConfigurationLib::update($eConfiguration, ['pointDefault']);

		throw new ReloadAction('amap', 'Configuration::pointDefaultUpdated');

	}, validate: ['canUpdate', 'acceptUpdate'])
	->write('doUpdateMembership', function($data, \amap\Configuration $eConfiguration) {

		// `write()` et non `doUpdateProperties`, qui écrit la ligne avant d'appeler son action : les
		// tarifs seraient alors un second commit, hors de la transaction de `updateMembership()`.
		$fw = new FailWatch();

		\amap\ConfigurationLib::prepareMembership($eConfiguration);

		// Les tarifs avant les réglages : sans tarif, les réglages du règlement sont repliés et
		// n'exigent rien (`Configuration::asksMembershipTransfer()`).
		$cMembershipPrice = \amap\MembershipPriceLib::prepareByInput($eConfiguration['amap'], POST('name', 'array'), POST('amount', 'array'));

		$eConfiguration['cMembershipPrice'] = $cMembershipPrice;

		$eConfiguration->build(\amap\ConfigurationLib::getPropertiesMembership(), $_POST);

		$fw->validate();

		\amap\ConfigurationLib::updateMembership($eConfiguration, $cMembershipPrice);

		throw new ReloadAction('amap', 'Configuration::membershipUpdated');

	}, validate: ['canUpdate', 'acceptUpdate'])
	->write('doUpdateDuties', function($data, \amap\Configuration $eConfiguration) {

		// `write()` et non `doUpdateProperties`, qui écrit la ligne **avant** d'appeler son action
		// (`framework/core/Module.php:5569`) : le report serait alors un second commit, hors de la
		// transaction que `ConfigurationLib::updateDuties()` ouvre. La forme est celle de toute action
		// qui écrit deux tables d'un seul geste, pas une particularité de ce bouton.
		$fw = new FailWatch();

		$cPoint = \amap\DutyLib::getPoints($eConfiguration['amap']);

		// `POST(…, 'array')` et non `$_POST` : les quatre champs sont indexés, et un POST forgé qui les
		// poste en scalaire ferait lever `array_keys()` au lieu de refuser. Le cast du cadriciel rend
		// toujours un tableau, que `build()` juge ensuite ligne par ligne.
		$lines = \amap\DutyLib::prepareTemplate([
			'name' => POST('name', 'array'),
			'places' => POST('places', 'array'),
			'point' => POST('point', 'array'),
			'previous' => POST('previous', 'array')
		], $cPoint);

		$cDistribution = \amap\DutyLib::getStaffable(
			\amap\DistributionLib::getByAmap($eConfiguration['amap']),
			\Clock::date()
		);

		$fw->validate();

		// La case ne se rend pas quand aucune date n'est à venir, mais un POST se forge : sans ce second
		// membre, le message de succès annoncerait un report qui n'a rien aligné.
		$report = (POST('report', 'bool') and $cDistribution->notEmpty());

		\amap\ConfigurationLib::updateDuties($eConfiguration, $lines, POST('fingerprint'), $cPoint, $cDistribution, $report);

		// Second passage : la liste d'avant ne se lit que sous le verrou de `updateDuties()`, et c'est là
		// qu'un formulaire ouvert sur une autre liste est refusé.
		$fw->validate();

		// Recompté après le commit, et c'est le seul moment où le compte est juste : la case ne se
		// propose cochée que lorsqu'elle ne remplacerait rien, donc lue avant l'écriture elle ignorerait
		// les postes que le report vient de poser et se rendrait cochée sur une saison qu'elle écraserait.
		$data->cDistribution = $cDistribution;
		$data->duties = $lines;
		$data->cPointDuty = \amap\DutyLib::groupTemplate($lines, $cPoint);
		// L'empreinte de la liste écrite, que `updateDuties()` pose sur l'élément, et non celle des lignes
		// postées : le formulaire rendu doit porter ce que le prochain envoi relira sous verrou.
		$data->fingerprint = \amap\DutyLib::getFingerprint($eConfiguration, $cPoint);
		$data->upcomingDuties = \amap\DutyLib::countByDistributions($cDistribution);
		$data->fqn = $report ? 'Configuration::dutyListReported' : 'Configuration::dutyListUpdated';

		throw new ViewAction($data);

	}, validate: ['canUpdate', 'acceptUpdate'], addValidate: ['acceptUpdateDuty'])
	->write('doUpdateWindow', function($data, \amap\Configuration $eConfiguration) {

		// `write()` et non `doUpdateProperties`, qui écrit ce qu'il construit : boutique éteinte, le
		// panneau ne poste que la fin, et l'ouverture qui la suit s'écrit avec elle.
		$fw = new FailWatch();

		$properties = \amap\ConfigurationLib::getPropertiesWindowPanel($eConfiguration);

		$eConfiguration->build($properties, $_POST, new \PropertyList('update'));

		$fw->validate();

		\amap\ConfigurationLib::update($eConfiguration, \amap\ConfigurationLib::prepareOrderStart($eConfiguration, $properties));

		throw new ReloadAction('amap', 'Configuration::updated');

	}, validate: ['canUpdate', 'acceptUpdate'], addValidate: ['acceptUpdateWindow'])
	// `acceptUpdateDuty` sur les trois boutons de la page : la paire par défaut passe sur une AMAP dont
	// les permanences sont éteintes, et dupliquer l'action duplique l'endroit où on peut l'oublier.
	// Les permanences exigées ne se construisent que charte allumée, où le formulaire les montre, pour
	// la même raison que les délais des rappels plus bas.
	->doUpdateProperties('doUpdateDutySettings', function(\amap\Configuration $eConfiguration) {

		if($eConfiguration->hasFeature('charter')) {
			return ['dutyMode', 'dutySignupDays', 'dutiesRequired'];
		} else {
			return ['dutyMode', 'dutySignupDays'];
		}

	}, fn($data) => throw new ViewAction($data), addValidate: ['acceptUpdateDuty'])
	->doUpdateProperties('doUpdateDutyEmails', ['dutyAlertDays'], fn($data) => throw new ViewAction($data), addValidate: ['acceptUpdateDuty'])
	// Un délai ne se construit que si le formulaire le montre : construit sans être posté, il
	// s'écrirait vide et éteindrait le rappel d'une AMAP qui rallumera ses permanences ou ses rappels.
	->doUpdateProperties('doUpdateRemind', function(\amap\Configuration $eConfiguration) {

		return [
			...($eConfiguration->hasFeature('duties') ? ['dutyRemindDays'] : []),
			...($eConfiguration->hasFeature('remind') ? ['remindDistributionDays', 'remindPaymentDays'] : []),
		];

	}, function($data) {

		// Allumer ou éteindre un rappel montre ou retire son e-mail sous le formulaire.
		$eStructure = \structure\StructureLib::getById($data->e['amap']['id']);

		$data->cCustomize = \mail\CustomizeLib::getByStructure($eStructure);
		$data->remindExamples = \amap\RemindLib::getExamples($data->e, $eStructure);
		$data->cProducerLate = $data->e->hasFeature('remind') ? \amap\ProducerLib::getByAmapAnnouncingAfter($eStructure, $data->e['remindDistributionDays']) : new \Collection();

		throw new ViewAction($data);

	}, addValidate: ['acceptUpdateRemind'])
	->write('doUpdateFormField', function($data, \amap\Configuration $eConfiguration) {

		// `write()` et non `doUpdateProperties` : le Lib relit la liste sous verrou avant de construire,
		// ce que `doUpdateProperties` ne permet pas, la construction y précédant tout appel au Lib.
		$fw = new FailWatch();

		\amap\ConfigurationLib::updateFormField($eConfiguration, $_POST);

		$fw->validate();

		$data->field = POST('field');
		$enabled = in_array($data->field, $eConfiguration['formFields'], TRUE);
		$data->fqn = match($data->field) {
			\amap\MembershipRequest::FIELD_ADDRESS => $enabled ? 'Configuration::formAddressEnabled' : 'Configuration::formAddressDisabled',
			\amap\MembershipRequest::FIELD_HOUSEHOLD => $enabled ? 'Configuration::formHouseholdEnabled' : 'Configuration::formHouseholdDisabled',
			\amap\MembershipRequest::FIELD_CHARTER => $enabled ? 'Configuration::formCharterEnabled' : 'Configuration::formCharterDisabled',
		};

		throw new ViewAction($data);

	}, validate: ['canUpdate', 'acceptUpdate'], addValidate: ['acceptUpdateForm'])
	->doUpdateProperties('doUpdateFormEmail', ['emailForm'], function($data) {

		$data->fqn = $data->e['emailForm'] ? 'Configuration::formEmailEnabled' : 'Configuration::formEmailDisabled';

		throw new ViewAction($data);

	}, addValidate: ['acceptUpdateForm'])
	->doUpdateProperties('doUpdateFormCapacity', ['formCapacity'], fn($data) => throw new ViewAction($data), addValidate: ['acceptUpdateForm'])
	->doUpdateProperties('doUpdateFormConfirmDays', ['formConfirmDays'], fn($data) => throw new ViewAction($data), addValidate: ['acceptUpdateForm'])
	->doUpdateProperties('doUpdateFormWelcome', ['formWelcome'], fn($data) => throw new ViewAction($data), addValidate: ['acceptUpdateForm'])
	// La charte se rédige formulaire éteint : la signature d'une souscription la propose aussi
	// (`Subscription.l.php`). Ses trois actions suivent la charte, sans `acceptUpdateForm`.
	->doUpdateProperties('doUpdateCharter', ['charter'], fn($data) => throw new ViewAction($data), addValidate: ['acceptUpdateCharter'])
	// Un fichier par requête, posté par `AmapConfiguration.uploadCharterFile()` dès qu'il est choisi :
	// le texte de la charte garde son propre « Enregistrer », et un PDF choisi n'attend pas qu'on y
	// pense.
	->write('doUploadCharterFile', function($data, \amap\Configuration $eConfiguration) {

		$file = $_FILES['file'] ?? ['error' => UPLOAD_ERR_NO_FILE];

		$fw = new FailWatch();

		if(in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], TRUE)) {
			Fail::log('media\\attachmentSize');
		} else if($file['error'] === UPLOAD_ERR_NO_FILE) {
			\amap\Configuration::fail('charterFile.missing');
		} else if(
			$file['error'] !== UPLOAD_ERR_OK or
			is_uploaded_file($file['tmp_name']) === FALSE
		) {
			\amap\Configuration::fail('charterFile.received');
		}

		$fw->validate();

		\amap\ConfigurationLib::uploadCharterFile($eConfiguration, file_get_contents($file['tmp_name']));

		$fw->validate();

		$data->eStructure = \structure\StructureLib::getById($eConfiguration['amap']['id']);
		$data->fqn = 'Configuration::charterFileUploaded';

		throw new ViewAction($data, ':doUpdateCharterFile');

	}, validate: ['canUpdate', 'acceptUpdate'], addValidate: ['acceptUpdateCharter'])
	->write('doDeleteCharterFile', function($data, \amap\Configuration $eConfiguration) {

		$fw = new FailWatch();

		\amap\ConfigurationLib::deleteCharterFile($eConfiguration);

		$fw->validate();

		$data->eStructure = \structure\StructureLib::getById($eConfiguration['amap']['id']);
		$data->fqn = 'Configuration::charterFileDeleted';

		throw new ViewAction($data, ':doUpdateCharterFile');

	}, validate: ['canUpdate', 'acceptUpdate'], addValidate: ['acceptUpdateCharter'])
	->doUpdateProperties('doUpdateFeatures', ['features'], function($data) use ($prepareSettings) {

		// Réponse ciblée : la carte basculée, celle de la charte quand ce sont les permanences, qui
		// y ajoutent ou y retirent les permanences exigées, celle du formulaire allumé quand c'est la
		// charte, qui y ajoute ou y retire sa case, celle du calendrier quand c'est la boutique,
		// dont la rangée « La prise des commandes » passe d'une carte à l'autre sous une commande par
		// date (`ConfigurationUi::getCalendarCard()`), la rangée du bandeau, et sous 768 px la barre
		// du bas avec le panneau de ses feuilles, puisqu'une fonctionnalité peut donner une page à un
		// onglet ou la lui retirer. La rangée et la barre repartent à chaque geste, quelle que soit la
		// fonctionnalité : décider ici laquelle ajoute une page, et à quel onglet, recopierait
		// `getAmapGroupMenus()`. Le type et les droits de la structure décident de chaque page d'un
		// menu : elle se relit entière ici, une vue ne requêtant pas.
		$prepareSettings($data->e);

		$data->eStructure = \structure\StructureLib::getById($data->e['amap']['id']);
		$data->amapMenus = \structure\MenuLib::getAmapGroupMenus($data->eStructure);

		$data->feature = POST('feature');
		$data->charter = ($data->feature === 'duties');
		$data->form = ($data->feature === 'charter' and $data->e->hasFeature('form'));
		$data->calendar = ($data->feature === 'shop' and $data->e['ordersByDate']);
		$data->fqn = $data->e->hasFeature($data->feature) ? 'Configuration::featureEnabled' : 'Configuration::featureDisabled';

		throw new ViewAction($data, ':doUpdateFeatures');

	});

/**
 * La carte « La mise en route » de Paramètres ramène les étapes remises à plus tard, puis mène au
 * tableau de bord, où le bloc les montre avec ce qui reste. Même droit et même état que « Plus tard »
 * (`amap/dashboard:doPostponeStart`).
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
	->write('doResumeStart', function($data, \amap\Configuration $eConfiguration) {

		\amap\ConfigurationLib::resumeStart($eConfiguration);

		throw new RedirectAction(\structure\StructureUi::urlAmapDashboard($data->eStructure));

	}, validate: ['canUpdate', 'acceptStart']);

/**
 * La charte d'une AMAP, servie sans connexion : le foyer la lit avant d'adhérer, depuis le formulaire
 * public, et l'adhérent avant de signer. Elle suit la charte et non le formulaire, la signature d'une
 * souscription la proposant aussi. Éteinte, ou sans texte ni PDF, la page n'existe pas.
 */
$startCharter = function($data) {

	$data->eStructure = \structure\StructureLib::getById(GET('id'))->validate('isAmap');
	\amap\CustomerLib::validateSpace($data->eStructure, $data->eUserOnline);

	// La page se lit sans connexion : l'AMAP de l'adresse s'ouvre sans migrer, et la page n'y lit que ce qu'elle publie.
	\structure\StructureLib::connectDatabase($data->eStructure, migrate: FALSE);

	$data->eConfiguration = \amap\ConfigurationLib::readByStructure($data->eStructure);

	if($data->eConfiguration->hasCharter() === FALSE) {
		throw new NotExistsAction('amap\Configuration charter');
	}

};

new Page($startCharter)
	->get('/amap/{id@int}/charte', function($data) {

		// L'adhérent lit la charte dans l'onglet Adhésion de son espace, où cette adresse le mène. Le visiteur,
		// le PDF d'engagement et le retiré gardent cette page.
		if(in_array('membership', \amap\CustomerLib::getSpace($data->eStructure), TRUE)) {
			throw new RedirectAction(\amap\HomeUi::urlSpace($data->eStructure, 'membership'));
		}

		throw new AmapAction($data);

	})
	// Le fichier se sert par l'AMAP et non par l'adresse du stockage, pour se télécharger sous un nom
	// qui dit ce qu'il est, et non sous son hash.
	->get('/amap/{id@int}/charte/pdf', function($data) {

		$hash = $data->eConfiguration['charterFile'];

		if($hash === NULL) {
			throw new NotExistsAction('amap\Configuration charterFile');
		}

		$path = \storage\DriverLib::directory().'/'.new \amap\CharterUi()->getBasenameByHash($hash);

		if(is_file($path) === FALSE) {
			throw new NotExistsAction('amap\Configuration charterFile');
		}

		$content = file_get_contents($path);

		throw new DataAction($content, \media\MediaUi::getMimeType($hash), \amap\ConfigurationUi::getCharterFilename($data->eStructure));

	});

new \structure\StructurePage()
	->applyElement(fn($data, \structure\Structure $e) => \structure\StructureLib::connectDatabase($e, migrate: $e->canRead()))
	->read('/ferme/{id}/configuration/fonctionnalites', function($data) use ($prepareSettings) {

		$data->eStructure = $data->e;
		$data->help = \amap\StartLib::hasHelp($data->e);
		$data->eConfiguration = \amap\ConfigurationLib::readByStructure($data->e);

		// `assertStart()` juge l'AMAP sur son statut : la ligne porte la structure que la page a lue.
		$data->eConfiguration['amap'] = $data->e;

		\amap\ConfigurationLib::fillOrdersByDate($data->eConfiguration);
		$prepareSettings($data->eConfiguration);

		$data->cPoint = \amap\DistributionLib::getCollectionPoints($data->e);

		// Une AMAP fermée dit ce qui la retient encore, à la place de sa fermeture.
		if($data->e->acceptClose() === FALSE) {
			\amap\CloseLib::fillServing($data->e);
		}

		// La carte du bureau et celle de la mise en route lisent les mêmes comptes.
		$counts = \amap\StartLib::getCounts($data->e, $data->eConfiguration);

		$data->admins = $counts['admins'];
		$data->adminInvites = $counts['adminInvites'];
		$data->startDone = \amap\StartLib::getDone($counts);

		// La section « Ma participation » le lit : le corps de la vue ne dépend que de ce que la page prépare.
		$data->eMemberOnline = $data->e->getMember();

		throw new AmapAction($data);

	}, validate: ['canManage', 'isAmap'])
	->read('/ferme/{id}/configuration/charte', function($data) {

		$data->eStructure = $data->e;
		$data->help = \amap\StartLib::hasHelp($data->e);
		$data->eConfiguration = $data->e->conf(\amap\Configuration::class);

		if($data->eConfiguration->acceptUpdateCharter() === FALSE) {
			throw new NotExistsAction('amap\Configuration charter');
		}

		throw new AmapAction($data);

	}, validate: ['canManage', 'isAmap'])
	->read('/ferme/{id}/configuration/cotisation', function($data) {

		$data->eStructure = $data->e;
		$data->eConfiguration = $data->e->conf(\amap\Configuration::class);

		if($data->eConfiguration->hasFeature('membership') === FALSE) {
			throw new NotExistsAction('amap\Configuration');
		}

		\amap\ConfigurationLib::prepareMembership($data->eConfiguration);

		if($data->eConfiguration['emailMembership']) {
			$data->eCustomize = \mail\CustomizeLib::getByType($data->e, \amap\Membership::CUSTOMIZE_RENEW);
			$data->eMembershipExample = \amap\MembershipLib::getRenewExample($data->e);
		}

		throw new AmapAction($data);

	}, validate: ['canManage', 'isAmap'])
	->read('/ferme/{id}/configuration/formulaire', function($data) {

		$data->eStructure = $data->e;
		$data->eConfiguration = $data->e->conf(\amap\Configuration::class);

		if($data->eConfiguration->hasFeature('form') === FALSE) {
			throw new NotExistsAction('amap\MembershipRequest');
		}

		throw new AmapAction($data);

	}, validate: ['canManage', 'isAmap'])
	->read('/ferme/{id}/configuration/rappels', function($data) {

		$data->eStructure = $data->e;
		$data->help = \amap\StartLib::hasHelp($data->e);
		$data->eConfiguration = $data->e->conf(\amap\Configuration::class);

		// Rappels éteints, la page ne règle plus que le rappel d'une permanence, et n'existe pas sans permanences.
		if($data->eConfiguration->acceptUpdateRemind() === FALSE) {
			throw new NotExistsAction('amap\Configuration remind');
		}

		$data->cCustomize = \mail\CustomizeLib::getByStructure($data->e);
		$data->remindExamples = \amap\RemindLib::getExamples($data->eConfiguration, $data->e);
		$data->cProducerLate = $data->eConfiguration->hasFeature('remind') ? \amap\ProducerLib::getByAmapAnnouncingAfter($data->e, $data->eConfiguration['remindDistributionDays']) : new \Collection();

		throw new AmapAction($data);

	}, validate: ['canManage', 'isAmap'])
	->read('/ferme/{id}/configuration/permanences', function($data) {

		$data->eStructure = $data->e;
		$data->eConfiguration = $data->e->conf(\amap\Configuration::class);

		// `hasFeature()` ne peut pas passer par `acceptRead()` : l'élément validé est une
		// `structure\Structure`, qui ne connaît pas la ligne `amapConfiguration` sans la charger.
		if($data->eConfiguration->hasFeature('duties') === FALSE) {
			throw new NotExistsAction('amap\Duty');
		}

		$data->cDistribution = \amap\DutyLib::getStaffable(
			\amap\DistributionLib::getByAmap($data->e),
			\Clock::date()
		);

		$data->upcomingDuties = \amap\DutyLib::countByDistributions($data->cDistribution);

		$cPoint = \amap\DutyLib::getPoints($data->e);

		$data->duties = \amap\DutyLib::getTemplate($data->eConfiguration, $cPoint);
		$data->cPointDuty = \amap\DutyLib::groupTemplate($data->duties, $cPoint);
		$data->fingerprint = \amap\DutyLib::getFingerprint($data->eConfiguration, $cPoint);

		throw new AmapAction($data);

	}, validate: ['canManage', 'isAmap']);
?>
