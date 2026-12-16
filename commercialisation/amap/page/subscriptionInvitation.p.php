<?php
/**
 * L'invitation du second adhérent : le titulaire l'envoie et la retire depuis sa fiche
 * (`/amap/{id}/souscriptions/{subscription}`), l'invité y répond par le lien de l'e-mail.
 */
new \amap\SubscriptionInvitationPage()
	->getElement(fn($data) => \amap\ProducerLib::readByElement('amap\\SubscriptionInvitation', INPUT('id', '?int')))
	->getCreateElement(function($data) {

		$eSubscription = \amap\ProducerLib::readByElement('amap\\Subscription', INPUT('subscription', '?int'))->validate('canFollow');

		return \amap\SubscriptionInvitationLib::getNew($eSubscription);

	})
	->create()
	// Vers la fiche et non un rechargement : ouvert par son adresse, le panneau est la page même, et la
	// recharger rouvrirait la création sur une invitation qui court, que la porte refuse.
	->doCreate(fn($data) => throw new RedirectAction(\amap\SubscriptionUi::urlSubscription($data->e['subscription']['contract']['producer']['amap'], $data->e['subscription'], success: 'amap\SubscriptionInvitation::created')))
	->write('doCancel', function($data) {

		$fw = new FailWatch();

		\amap\SubscriptionInvitationLib::cancel($data->e);

		$fw->validate();

		throw new ReloadAction('amap', 'SubscriptionInvitation::canceled');

	}, validate: ['canWrite', 'acceptCancel']);

/**
 * Le lien de l'e-mail, suivi sans connexion : celui qui n'est pas connecté, ou qui l'est sous une
 * autre adresse, apprend avec quelle adresse répondre au lieu d'un refus nu. Un jeton inconnu, échu
 * ou déjà suivi rend la même page.
 *
 * ⚠️ Pas de `checkLogged()` sur la lecture : la connexion et la création de compte ramènent ici, et
 * c'est la page qui le leur demande. Les deux réponses, elles, l'exigent.
 *
 * Pas de porte d'état sur le collectif : l'invité n'a souvent aucune souscription à lui, et la porte
 * des écrans de l'adhérent lui rendrait une page introuvable. C'est l'invitation qui se ferme avec le
 * collectif, le producteur ou la souscription (`SubscriptionInvitation::acceptAnswer()`), et la page
 * en dit la raison.
 */
$start = function($data) {

	$data->eStructure = \structure\StructureLib::getById(GET('id'))->validate('isAmap');

	// La page se lit sans connexion : l'AMAP de l'adresse s'ouvre sans migrer, et l'invitation ne s'y lit que par son jeton.
	\structure\StructureLib::connectDatabase($data->eStructure, migrate: FALSE);

};

$read = function($data) {

	$data->e = \amap\SubscriptionInvitationLib::getByToken($data->eStructure, INPUT('token'));

	// Un lien encore valide que la souscription ne peut plus suivre dit pourquoi
	// (`SubscriptionInvitation::getShareRefusal()`) : l'invité n'y a rien manqué, contrairement à une
	// réponse déjà donnée ou à un délai passé.
	$data->eSubscriptionInvitationRefused = new \amap\SubscriptionInvitation();

	if($data->e->notEmpty() and $data->e->isSent()) {

		$data->e['shareRefusal'] = $data->e->getShareRefusal();

		if($data->e['shareRefusal'] !== NULL) {
			$data->eSubscriptionInvitationRefused = $data->e;
		}

	}

	if($data->e->notEmpty() and $data->e->acceptAnswer() === FALSE) {
		$data->e = new \amap\SubscriptionInvitation();
	}

};

new Page($start)
	->get('/amap/{id@int}/partager', function($data) use ($read) {

		$read($data);

		$data->eConfiguration = $data->eStructure->conf(\amap\Configuration::class);
		$data->url = \Lime::getUrl().\amap\SubscriptionInvitationUi::urlAnswer($data->eStructure).'?token='.urlencode(GET('token'));
		$data->logged = $data->eUserOnline->notEmpty();

		$data->answerable = ($data->e->notEmpty() and $data->e->canAnswer($data->eUserOnline));

		if($data->answerable) {

			\amap\SubscriptionInvitationLib::prepareAnswer($data->e, $data->eUserOnline);

			// La formule se nomme comme sur la fiche de la souscription, par sa ligne du contrat.
			\amap\SubscriptionLib::fillContractProducts(new Collection([$data->e['subscription']]));

			$data->dateFirst = \amap\SubscriptionDistributionLib::getFirstDateFrom($data->e['subscription'], \Clock::date());

			$data->eMembershipRequest = $data->e['membershipAskable'] ?
				\amap\SubscriptionInvitationLib::getNewMembershipRequest($data->e, $data->eUserOnline, $data->eStructure) :
				new \amap\MembershipRequest();

		}

		throw new AmapAction($data);

	});

// Une réponse sur un lien qui ne sert plus, depuis une page restée ouverte, reçoit la raison et non
// une page introuvable.
$checkRunning = function(\stdClass $data) {

	$fw = new FailWatch();

	if($data->eSubscriptionInvitationRefused->notEmpty()) {
		\amap\SubscriptionInvitation::fail($data->eSubscriptionInvitationRefused['shareRefusal'], ['producer' => $data->eSubscriptionInvitationRefused['subscription']['contract']['producer']['producer']['name']]);
	} else if($data->e->empty()) {
		\amap\SubscriptionInvitation::fail('status.answered');
	}

	$fw->validate();

};

new Page(function($data) use ($start) {

		\user\ConnectionLib::checkLogged();

		$start($data);

	})
	->post('/amap/{id@int}/partager/:doAccept', function($data) use ($read, $checkRunning) {

		$read($data);
		$checkRunning($data);

		$fw = new FailWatch();

		\amap\SubscriptionInvitationLib::accept($data->e, $data->eUserOnline, $data->eStructure);

		$fw->validate();

		throw new RedirectAction(\amap\SubscriptionUi::urlSubscription($data->eStructure, $data->e['subscription'], success: 'amap\SubscriptionInvitation::accepted'));

	})
	->post('/amap/{id@int}/partager/:doAsk', function($data) use ($read, $checkRunning) {

		$read($data);
		$checkRunning($data);

		$fw = new FailWatch();

		$eMembershipRequest = \amap\SubscriptionInvitationLib::getNewMembershipRequest($data->e, $data->eUserOnline, $data->eStructure);
		$eMembershipRequest->build(\amap\MembershipRequestLib::getPropertiesCreate('invitation')($eMembershipRequest), $_POST);

		$fw->validate();

		\amap\SubscriptionInvitationLib::ask($data->e, $eMembershipRequest, $data->eUserOnline);

		$fw->validate();

		throw new ViewAction($data, ':doAsk');

	})
	// Ni `$read` ni `$checkRunning` : refuser ne dépend pas de ce que la souscription peut encore
	// partager (`SubscriptionInvitation::acceptDecline()`).
	->post('/amap/{id@int}/partager/:doDecline', function($data) {

		$data->e = \amap\SubscriptionInvitationLib::getByToken($data->eStructure, INPUT('token'));

		$fw = new FailWatch();

		if($data->e->empty() or $data->e->acceptDecline() === FALSE) {
			\amap\SubscriptionInvitation::fail('status.answered');
		} else {
			\amap\SubscriptionInvitationLib::decline($data->e, $data->eUserOnline);
		}

		$fw->validate();

		throw new ReloadAction('amap', 'SubscriptionInvitation::declined');

	});
?>
