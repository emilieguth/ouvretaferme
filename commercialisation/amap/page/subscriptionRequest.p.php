<?php
/**
 * La demande de l'adhérent titulaire sur sa souscription signée, depuis sa fiche
 * (`/amap/{id}/souscriptions/{subscription}`), la réponse du producteur depuis son accueil AMAP
 * (`/ferme/{id}/amap/{amap}`, bloc « À traiter »).
 */

/**
 * L'écran du producteur d'où part le refus en page entière, faute d'un écran dessous à recharger : son
 * accueil AMAP ou sa fiche de la souscription. Une origine inconnue mène à la seconde, dont l'adresse
 * garde sa propre porte.
 */
$getUrlByOrigin = function(string $origin, \amap\SubscriptionRequest $eSubscriptionRequest, string $success = ''): string {

	$eProducer = $eSubscriptionRequest['subscription']['contract']['producer'];

	return match($origin) {
		'amap' => \amap\ListUi::urlAmap($eProducer['producer'], $eProducer, $success),
		default => \amap\SubscriptionUi::url($eProducer['producer'], $eSubscriptionRequest['subscription'], $success)
	};

};

new \amap\SubscriptionRequestPage()
	->getElement(fn($data) => \amap\ProducerLib::readByElement('amap\\SubscriptionRequest', INPUT('id', '?int')))
	->getCreateElement(function($data) {

		// La souscription vient du formulaire, la demande se déduit d'elle : la distribution, les parts
		// et les formules proposées ne se postent pas (`SubscriptionRequestLib::prepareChange()`).
		$eSubscription = \amap\ProducerLib::readByElement('amap\\Subscription', INPUT('subscription', '?int'))->validate('canFollow');

		// L'adresse dit laquelle des deux demandes de l'adhérent s'ouvre. La distribution d'un arrêt y
		// voyage aussi, pour que le panneau redise ses chiffres à chaque date choisie ; celle qui
		// s'écrit vient du `build()`.
		return match(INPUT('type')) {
			\amap\SubscriptionRequest::STOP => \amap\SubscriptionRequestLib::getNewStop($eSubscription, GET('distribution', '?int')),
			default => \amap\SubscriptionRequestLib::getNewChange($eSubscription)
		};

	})
	->create()
	->doCreate(
		// Vers la fiche et non un rechargement : ouvert par son adresse, le panneau est la page même, et
		// la recharger rouvrirait la création sur une demande qui attend, que la porte refuse.
		fn($data) => throw new RedirectAction(\amap\SubscriptionUi::urlSubscription($data->e['subscription']['contract']['producer']['amap'], $data->e['subscription'], success: 'amap\SubscriptionRequest::created')),
		propertiesCreate: fn(\amap\SubscriptionRequest $e) => match($e['type']) {
			\amap\SubscriptionRequest::CHANGE => \amap\SubscriptionRequestLib::getPropertiesCreate(),
			\amap\SubscriptionRequest::STOP => \amap\SubscriptionRequestLib::getPropertiesStop()
		}
	)
	->write('doWithdraw', function($data) {

		\amap\SubscriptionRequestLib::withdraw($data->e);

		throw new ReloadAction('amap', 'SubscriptionRequest::withdrawn');

	}, validate: ['canWrite', 'acceptWithdraw'])
	// La porte de l'état se pose dans le corps : rouvert sur une demande refusée, par le rechargement qui
	// suit le refus en page entière ou par son adresse, le panneau mène à l'écran d'origine. Tout autre
	// état fermé garde son refus.
	->read('refuse', function($data) use ($getUrlByOrigin) {

		if($data->e['status'] === \amap\SubscriptionRequest::REFUSED) {
			throw new RedirectAction($getUrlByOrigin(GET('origin'), $data->e), httpStatus: 'HTTP/1.1 302 Found');
		}

		// Une page restée ouverte sur une demande acceptée depuis : l'alerte du refus (`lockForAnswer()`), et non
		// une erreur.
		$data->e->validate('acceptAnswer', onFail: fn() => throw new FailAction('amap\SubscriptionRequest::answered'));

		// Un arrêt sans effet ne se refuse pas : la porte se lit sur la demande préparée.
		\amap\SubscriptionRequestLib::prepareChange($data->e);

		$data->e->validate('acceptWait');

		// La requête dit si un écran est dessous : le panneau le recharge après le refus, la page entière
		// n'en a pas, et c'est elle seule qui poste l'origine.
		if(Route::getRequestedWith() === 'ajax') {
			$data->e['origin'] = NULL;
		} else {
			$data->e['origin'] = match(GET('origin')) {
				'amap' => 'amap',
				default => 'subscription'
			};
		}

		throw new ViewAction($data);

	}, validate: ['canAnswer'])
	->write('doAccept', function($data) {

		// La distribution d'où part la nouvelle formule, l'annulation ou l'arrêt, les formules proposées et
		// l'argent se relisent au jour de l'accord : la demande a pu glisser depuis qu'elle est posée.
		$fw = new \FailWatch();

		\amap\SubscriptionRequestLib::prepareChange($data->e);
		\amap\SubscriptionRequestLib::accept($data->e);

		// Un accord qui perd la course sous les verrous refuse sans rien écrire : il ne se dit pas fait.
		$fw->validate();

		throw new ReloadAction('amap', match($data->e['type']) {
			\amap\SubscriptionRequest::CHANGE => 'SubscriptionRequest::accepted',
			\amap\SubscriptionRequest::CANCEL => 'SubscriptionRequest::cancelAccepted',
			\amap\SubscriptionRequest::STOP => 'SubscriptionRequest::stopAccepted'
		});

	}, validate: ['canAnswer', 'acceptAccept'])
	// Le refus ne valide que le droit : `acceptAnswer()` se relit sous le verrou de la demande
	// (`SubscriptionRequestLib::lockForAnswer()`), qui répond `answered`. Validé ici, il lèverait
	// `NotExpectedAction` sur une page restée ouverte, et non l'alerte.
	->write('doRefuse', function($data) use ($getUrlByOrigin) {

		$fw = new \FailWatch();

		\amap\SubscriptionRequestLib::prepareChange($data->e);
		\amap\SubscriptionRequestLib::refuse($data->e, $_POST);

		$fw->validate();

		$success = match($data->e['type']) {
			\amap\SubscriptionRequest::CHANGE => 'SubscriptionRequest::refused',
			\amap\SubscriptionRequest::CANCEL => 'SubscriptionRequest::cancelRefused',
			\amap\SubscriptionRequest::STOP => 'SubscriptionRequest::stopRefused'
		};

		// Sans origine postée, le panneau se recharge sur l'écran qu'il recouvre. La page entière en poste
		// une : recharger son adresse rouvrirait le refus fermé.
		if(POST('origin') === '') {
			throw new ReloadAction('amap', $success);
		}

		throw new RedirectAction($getUrlByOrigin(POST('origin'), $data->e, 'amap\\'.$success), httpStatus: 'HTTP/1.1 302 Found');

	}, validate: ['canAnswer']);
?>
