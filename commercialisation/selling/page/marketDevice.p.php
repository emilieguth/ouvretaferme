<?php
/**
 * Le marché d'un geste de poste de caisse, avec le choix de sa caisse, que lisent les gardes de ces routes et la marque
 * de l'écran qu'elles renvoient (`MarketLib::applyDeviceChoice()`). Sa structure s'ouvre avant qu'il se lise, ces
 * routes n'en portant aucune dans leur adresse.
 */
function sellingMarketDeviceMarket(mixed $id): \selling\Sale {

	\structure\StructureLib::connectByIds(\selling\Sale::model(), [$id]);

	$eSaleMarket = \selling\SaleLib::getById($id);

	\selling\MarketLib::applyDeviceChoice(new Collection([$eSaleMarket]));

	return $eSaleMarket;

}

/**
 * Les gestes de la section « Postes de caisse » des Réglages d'une caisse, qui ne porte que les postes et les ventes de
 * ce marché : chaque geste porte sur un élément chargé par son id, dont la structure porte le droit, et renvoie les
 * blocs du marché de cet élément, celui de l'écran où il est affiché.
 */
new Page()
	->get('ended', function($data) {

		$data->eSaleMarket = sellingMarketDeviceMarket(GET('market'))->validate('canWrite', 'isMarket');

		$data->cMarketDeviceEnded = \selling\MarketDeviceLib::getEndedByMarket($data->eSaleMarket);

		throw new ViewAction($data);

	});

/**
 * Les prix que la grille d'un client donne aux articles du marché, par article qui en a une, dans la forme que
 * l'appareil garde avec la vente en cours (MarketDeviceUi::getGrid()). Une vente de l'appareil est toujours au
 * particulier (MarketDeviceLib::getSaleTemplate()).
 */
$getGridItems = function(\selling\Sale $eSaleMarket, \selling\Customer $eCustomer): Collection {

	$cItemMarket = \selling\ItemLib::getBySaleForMarketDisplay($eSaleMarket);
	\selling\GridLib::applyMarketItemsByCustomer($cItemMarket, $eCustomer, \selling\Customer::PRIVATE);

	$cItemMarketGrid = $cItemMarket->find(fn(\selling\Item $eItemMarket) => $eItemMarket['grid']->notEmpty());

	foreach($cItemMarketGrid as $eItemMarket) {
		$eItemMarket['screenGrid'] = \selling\MarketDeviceLib::getScreenGrid($eItemMarket);
	}

	return $cItemMarketGrid;

};

/**
 * Les routes que la caisse lit ou poste d'elle-même, sans geste du vendeur, répondent à une session perdue par un
 * refus et non par la page de connexion : la redirection du 403 deviendrait en ajax une navigation qui quitterait
 * l'écran de la caisse. Le refus se pose avant toute lecture.
 */
$acceptLogged = function(): bool {

	if(\user\ConnectionLib::isLogged()) {
		return TRUE;
	}

	\selling\MarketDevice::fail('disconnected');

	return FALSE;

};

/**
 * Un rôle retiré pendant que le poste est ouvert se dit à l'appareil comme la session perdue, par un refus qu'il lit
 * (`denied`) et non par le 403 de `validate('canWrite')`, que la chaîne ajax rend en 200 sans rien que l'appareil
 * distingue d'un refus passager : la vente scellée reste en file sans qu'il sache pourquoi, et il continue d'encaisser.
 */
$acceptWrite = function(\selling\Sale $eSaleMarket): bool {

	if($eSaleMarket->canWrite()) {
		return TRUE;
	}

	\selling\MarketDevice::fail('denied');

	return FALSE;

};

/**
 * La zone d'annulation de l'écran de la caisse et le nombre de postes ouverts de l'onglet Postes, relus par l'appareil
 * après la prise ou le rendu de son poste, qui les changent. doTake et doReturn ne les renvoient pas : leur réponse est
 * le service, que l'appareil garde. Ils se lisent sur les mêmes données que l'écran de la caisse.
 */
new Page()
	->get('marketCancel', function($data) use($acceptLogged) {

		$fw = new FailWatch();

		$acceptLogged();

		$fw->validate();

		$data->eSaleMarket = sellingMarketDeviceMarket(GET('market'))->validate('canWrite', 'isMarket');

		$data->ccSale = \selling\SaleLib::getByParent($data->eSaleMarket);
		$data->cMarketDevice = \selling\MarketDeviceLib::getOpenByMarket($data->eSaleMarket);
		$data->cUserMarketDevice = \selling\MarketDeviceLib::nameSellers($data->cMarketDevice);
		$data->eSaleMarket['marketDevicesOpen'] = \selling\MarketDeviceLib::countOpenNotLostByMarket($data->eSaleMarket);

		throw new ViewAction($data);

	});

/**
 * Le poste de caisse pris par la session de l'appareil, sans clé d'API (chantier caisse, lot L3b). L'appareil tire
 * sa clé et son secret, les garde, et ne lit que le service qu'il a pris. Chaque route passe par le Lib que l'API
 * appelle aussi, et rend le service par MarketDeviceLib::SESSION_PROPERTIES, qui ne porte jamais le secret.
 *
 * La prise, la grille et les encaissements se gardent par le choix de la caisse (Sale::acceptMarketDeviceSession()).
 * La lecture du poste, l'envoi de sa file et son rendu ne le sont pas : un poste pris reste lisible et rendable après
 * une coupure de la caisse sur appareil, pour qu'aucune vente gardée par l'appareil ne se perde (lot L3f). Ces routes jugent le poste,
 * qu'elles chargent par sa clé, son marché et son preneur.
 */
new Page()
	->get('load', function($data) {

		$data->eSaleMarket = sellingMarketDeviceMarket(GET('market'))->validate('canWrite', 'acceptMarketDeviceSession', 'isMarketSelling');

		throw new ViewAction($data);

	})
	// Une session perdue répond `disconnected`, que l'appareil garde jusqu'à la reconnexion et que sa marque montre,
	// sans erreur : la lecture revient à chaque geste, et un bandeau reviendrait avec elle
	->get('service', function($data) use($acceptLogged, $acceptWrite) {

		$fw = new FailWatch();

		$acceptLogged();

		$fw->validate(onKo: fn() => throw new ViewAction($data));

		$data->eSaleMarket = sellingMarketDeviceMarket(GET('market'))->validate();

		if($acceptWrite($data->eSaleMarket) === FALSE) {
			throw new JsonAction(['denied' => TRUE]);
		}

		$eMarketDevice = \selling\MarketDeviceLib::getByKey($data->eSaleMarket, GET('key'), \user\ConnectionLib::getOnline());

		// Sans le choix de la caisse sur appareil, le marché ne vend plus pour l'appareil, qui rend alors son poste après avoir envoyé sa file
		throw new JsonAction([
			'service' => $eMarketDevice->empty() ? NULL : $eMarketDevice->extracts(\selling\MarketDeviceLib::SESSION_PROPERTIES),
			'selling' => ($data->eSaleMarket->isMarketSelling() and $data->eSaleMarket->acceptMarketDeviceSession()),
			'resumed' => $eMarketDevice->empty() ? [] : \selling\MarketDeviceSetAsideLib::getResumedByMarketDevice($eMarketDevice),
		]);

	})
	/**
	 * La grille du client choisi sur l'écran de l'appareil, lue au choix et gardée avec la vente en cours, pour qu'elle
	 * se calcule ensuite sans réseau. En ligne, la grille d'un client n'est lisible que par qui gère la structure
	 * (Grid::canRead()) : la route l'ouvre au vendeur, pour tout client particulier actif de la structure du marché
	 * désigné par son id. C'est accepté parce que la vente de caisse en ligne à ce client montre déjà ces prix au même
	 * rôle (page/market.p.php). La réponse ne porte que prix, prix barré, paliers et leurs textes, par article du
	 * marché : ni produit, ni groupe, ni autre donnée du client, sinon le fait qu'il a une adresse e-mail, pour que le
	 * ticket lui soit proposé sans réseau (lot ticket-differe) : l'adresse elle-même ne quitte pas le serveur. Elle
	 * porte aussi le solde de sa cagnotte, ou rien sans cagnotte, que la case Cagnotte affiche et contre lequel le
	 * vendeur choisit le montant : l'appareil le garde en mémoire le temps de la vente et jamais avec elle, ni dans sa
	 * base ni dans le partage des ventes en cours. Elle porte enfin son nom, que la recherche a déjà donné au vendeur :
	 * la vente en cours le reprend quand la fiche vient d'être modifiée depuis la caisse.
	 */
	->get('grid', function($data) use($acceptLogged, $getGridItems) {

		$fw = new FailWatch();

		$acceptLogged();

		$fw->validate();

		$data->eSaleMarket = sellingMarketDeviceMarket(GET('market'))->validate('canWrite', 'acceptMarketDeviceSession', 'isMarketSelling');

		$eCustomer = \selling\CustomerLib::getForMarketDevice($data->eSaleMarket, GET('customer', 'selling\Customer'));

		if($eCustomer->empty()) {
			\selling\Sale::fail('customer.check');
		}

		$fw->validate();

		$data->cItemMarket = $getGridItems($data->eSaleMarket, $eCustomer);
		$data->customerName = $eCustomer['name'];
		$data->customerEmail = ($eCustomer['email'] !== NULL);
		$data->customerWallet = $eCustomer->acceptWallet() ? $eCustomer['wallet'] : NULL;

		throw new ViewAction($data);

	})
	/**
	 * Les ventes en cours que le poste partage, la liste entière, après chaque geste et à chaque reprise (lots R17 et
	 * R18). La réponse dit au poste ce que le serveur a pris, les ventes qu'il a données et qui ne sont plus à lui,
	 * celles qu'il reçoit, ce que les autres postes partagent et ce que les ventes du marché sont devenues, à comparer à
	 * sa liste, et les postes auxquels il peut transférer une vente. Le partage part sans geste du vendeur : une session perdue répond comme la lecture du
	 * service, et un poste que le serveur ne tient plus pour ouvert ne montre rien, la reprise du poste le constatant.
	 */
	->post('doShareDrafts', function($data) use($acceptLogged, $acceptWrite, $getGridItems) {

		$fw = new FailWatch();

		$acceptLogged();

		$fw->validate(onKo: fn() => throw new ViewAction($data, ':service'));

		$data->eSaleMarket = sellingMarketDeviceMarket(POST('market'))->validate();

		if($acceptWrite($data->eSaleMarket) === FALSE) {
			throw new JsonAction(['denied' => TRUE]);
		}

		$data->eSaleMarket->validate('acceptMarketDeviceSession');

		$data->eMarketDevice = \selling\MarketDeviceLib::getByKey($data->eSaleMarket, POST('key'), \user\ConnectionLib::getOnline());

		if($data->eMarketDevice->empty()) {
			throw new VoidAction();
		}

		$data->eMarketDevice['market'] = $data->eSaleMarket;

		$data->shared = [];

		\selling\MarketDeviceLib::writeOrFail(fn() => $data->shared = \selling\MarketDeviceDraftLib::share($data->eMarketDevice, POST('drafts', 'json')));

		if($fw->has('MarketDevice::service.required')) {
			throw new VoidAction();
		}

		$fw->validate();

		foreach($data->shared['cMarketDeviceDraftReceived'] as $eMarketDeviceDraft) {
			$eMarketDeviceDraft['deviceDraft'] = \selling\MarketDeviceDraftLib::getDeviceDraft($eMarketDeviceDraft);
			$eMarketDeviceDraft['cItemMarketGrid'] = $eMarketDeviceDraft['customer']->empty() ? new Collection() : $getGridItems($data->eSaleMarket, $eMarketDeviceDraft['customer']);
		}

		$data->others = \selling\MarketDeviceDraftLib::getSignature(\selling\MarketDeviceDraftLib::getSharedByMarket($data->eSaleMarket), $data->eMarketDevice);
		$data->sales = \selling\MarketLib::getSalesSignature($data->eSaleMarket);
		$data->cMarketDeviceTarget = \selling\MarketDeviceDraftLib::getTargets($data->eSaleMarket, $data->eMarketDevice);

		throw new ViewAction($data);

	})
	/**
	 * Le transfert d'une vente en cours à un autre poste de caisse du marché (lot R18), envoyée telle que le poste la
	 * garde. Le serveur arbitre sous le verrou des deux postes, et chaque refus suit la chaîne d'erreur : le vendeur
	 * attend la réponse à son geste.
	 */
	->post('doTransferDraft', function($data) use($acceptLogged) {

		$fw = new FailWatch();

		$acceptLogged();

		$fw->validate();

		$data->eSaleMarket = sellingMarketDeviceMarket(POST('market'))->validate('canWrite', 'acceptMarketDeviceSession', 'isMarketSelling');

		$eMarketDevice = \selling\MarketDeviceLib::getByKey($data->eSaleMarket, POST('key'), \user\ConnectionLib::getOnline());

		if($eMarketDevice->empty()) {
			\selling\MarketDevice::fail('service.required');
		}

		$fw->validate();

		$eMarketDevice['market'] = $data->eSaleMarket;

		$data->eMarketDeviceTarget = \selling\MarketDeviceDraftLib::getTarget($data->eSaleMarket, POST('target', '?int'));
		$data->eMarketDeviceDraft = new \selling\MarketDeviceDraft();

		\selling\MarketDeviceLib::writeOrFail(fn() => $data->eMarketDeviceDraft = \selling\MarketDeviceDraftLib::transfer($eMarketDevice, $data->eMarketDeviceTarget, POST('draft', 'json')));

		$fw->validate();

		throw new ViewAction($data);

	})
	/**
	 * Le transfert d'une vente en cours vers le poste de l'appareil qui le demande, depuis la lecture d'une vente restée
	 * sur un poste de caisse qui se tait (lot cloture-recuperer). L'appareil ne nomme que la ligne et la révision qu'il
	 * a lue : le serveur arbitre sous le verrou des deux postes, et chaque refus suit la chaîne d'erreur. La vente part
	 * dans la réponse comme une vente reçue du partage, et une réponse perdue la laisse au partage suivant. `closing`
	 * dit que la vente a été ouverte depuis le panneau de clôture, où elle se prend aussi à un poste qui répond.
	 */
	->post('doPullDraft', function($data) use($acceptLogged, $getGridItems) {

		$fw = new FailWatch();

		$acceptLogged();

		$fw->validate();

		$data->eSaleMarket = sellingMarketDeviceMarket(POST('market'))->validate('canWrite', 'acceptMarketDeviceSession', 'isMarketSelling');

		$eMarketDevice = \selling\MarketDeviceLib::getByKey($data->eSaleMarket, POST('key'), \user\ConnectionLib::getOnline());

		if($eMarketDevice->empty()) {
			\selling\MarketDevice::fail('service.required');
		}

		$fw->validate();

		$eMarketDevice['market'] = $data->eSaleMarket;

		$data->eMarketDeviceDraft = new \selling\MarketDeviceDraft();

		\selling\MarketDeviceLib::writeOrFail(fn() => $data->eMarketDeviceDraft = \selling\MarketDeviceDraftLib::pull($eMarketDevice, new \selling\MarketDeviceDraft([
			'id' => POST('draft', '?int'),
			'revision' => POST('revision', '?int'),
		]), POST('closing', 'bool')));

		$fw->validate();

		// Une vente que l'appareil a déjà prise à un partage n'est plus à recevoir : la demande renvoyée la confirme seulement
		$data->received = $data->eMarketDeviceDraft->isTransferred();

		if($data->received) {
			$data->eMarketDeviceDraft['deviceDraft'] = \selling\MarketDeviceDraftLib::getDeviceDraft($data->eMarketDeviceDraft);
			$data->eMarketDeviceDraft['cItemMarketGrid'] = $data->eMarketDeviceDraft['customer']->empty() ? new Collection() : $getGridItems($data->eSaleMarket, $data->eMarketDeviceDraft['customer']);
		}

		throw new ViewAction($data);

	})
	// Ce que les postes de caisse partagent, pour un écran de la caisse qui n'en tient pas : il le compare à sa liste,
	// et la relit quand ils diffèrent. Une session perdue et un rôle de vente retiré répondent comme la lecture du service
	->get('shared', function($data) use($acceptLogged, $acceptWrite) {

		$fw = new FailWatch();

		$acceptLogged();

		$fw->validate(onKo: fn() => throw new ViewAction($data, ':service'));

		$data->eSaleMarket = sellingMarketDeviceMarket(GET('market'))->validate();

		if($acceptWrite($data->eSaleMarket) === FALSE) {
			throw new JsonAction(['denied' => TRUE]);
		}

		$data->eSaleMarket->validate('acceptMarketDeviceSession');

		// Un écran sans poste ouvert ne lit que cette route : elle lui dit la caisse clôturée, comme la lecture du service
		// le dit à un poste (SellingMarketDevice.leaveSelling())
		throw new JsonAction([
			'others' => \selling\MarketDeviceDraftLib::getSignature(\selling\MarketDeviceDraftLib::getSharedByMarket($data->eSaleMarket)),
			'sales' => \selling\MarketLib::getSalesSignature($data->eSaleMarket),
			'selling' => $data->eSaleMarket->isMarketSelling(),
		]);

	})
	->post('doTake', function($data) {

		$data->eSaleMarket = sellingMarketDeviceMarket(POST('market'))->validate('canWrite', 'acceptMarketDeviceSession');

		$fw = new FailWatch();

		$eMarketDevice = new \selling\MarketDevice([
			'structure' => $data->eSaleMarket['structure'],
			'market' => $data->eSaleMarket,
			'user' => \user\ConnectionLib::getOnline(),
		]);

		$eMarketDevice->build(\selling\MarketDeviceLib::getPropertiesCreate(), $_POST, new \PropertyList('create'));

		if($fw->ok()) {
			\selling\MarketDeviceLib::writeOrFail(fn() => \selling\MarketDeviceLib::create($eMarketDevice));
		}

		$fw->validate();

		throw new JsonAction([
			'service' => $eMarketDevice->extracts(\selling\MarketDeviceLib::SESSION_PROPERTIES),
		]);

	})
	// La vente que l'appareil envoie entière, en un seul champ json : un envoi de formulaire rendrait chaque nombre en
	// chaîne, que la forme scellée refuse. La réponse porte toujours le verdict que l'appareil applique à sa file et
	// `disconnected`, vrai quand la session est à rétablir : la vente se garde alors comme les autres `keep`, mais la
	// file ne se renvoie plus d'elle-même avant la reconnexion. Les erreurs ne s'y ajoutent que quand la vente ne se
	// renvoie pas telle quelle, ou que la session est à rétablir. `denied`, vrai quand le compte n'a plus le rôle de
	// vente, garde la vente comme `disconnected` et ne montre rien : la vente repart à chaque essai, et la marque de
	// l'appareil le dit à la place d'un bandeau qui reviendrait avec elle. `chargeWaiting` dit que la vente gardée
	// attend SumUp et non le réseau, ce que le panneau du poste dit au vendeur. `returning` vient de la fermeture du poste. `selling`
	// dit, comme la lecture du service, si le marché vend encore pour l'appareil : clôturé ailleurs, la caisse se relit
	->post('doSend', function($data) use($acceptLogged, $acceptWrite) {

		$fw = new FailWatch();

		$data->eSale = new \selling\Sale();
		$data->eMarketDevice = new \selling\MarketDevice();
		$data->selling = NULL;

		if($acceptLogged()) {

			$data->eSaleMarket = sellingMarketDeviceMarket(POST('market'))->validate();

			if($acceptWrite($data->eSaleMarket)) {

				\selling\MarketDeviceLib::writeOrFail(fn() => $data->eSale = \selling\MarketLib::sendFromMarketDevice($data->eSaleMarket, POST('sale', 'json'), \user\ConnectionLib::getOnline(), $data->eMarketDevice, POST('returning', 'bool')));

				$data->selling = ($data->eSaleMarket->isMarketSelling() and $data->eSaleMarket->acceptMarketDeviceSession());

			}

		}

		$data->verdict = \selling\MarketDeviceLib::getSendVerdict($fw, $data->eSale);
		// L'acte joint ne s'applique qu'une fois le verdict rendu, pour qu'il ne puisse pas le changer
		$data->ticket = \selling\MarketLib::ticketFromMarketDeviceSent($data->eSale, $data->verdict, $data->eMarketDevice, POST('sale', 'json'));
		$data->disconnected = $fw->has('MarketDevice::disconnected');
		$data->denied = $fw->has('MarketDevice::denied');
		$data->chargeWaiting = $fw->has('MarketDevice::chargeWaiting');
		$data->point = ($data->verdict === 'received' and \payment\TerminalLib::isPointableAfterPaid($data->eSale));
		$data->fw = NULL;

		$fw->validate(onKo: function(FailWatch $fw) use($data) {

			if(
				$data->verdict === 'show' or
				$data->disconnected
			) {
				$data->fw = $fw;
			}

			throw new ViewAction($data);

		});

		throw new ViewAction($data);

	})
	// Le pointage demandé par un poste de caisse dont la file vient de se vider, sur l'indication `point` de doSend
	// que MarketDeviceLib::pointAfterPaid() rejuge. Il ne rend que le rôle de vente retiré, que la marque dit : le gérant
	// lit le pointage sur la caisse en ligne
	->post('doPointAfterPaid', function($data) use($acceptLogged, $acceptWrite) {

		$fw = new FailWatch();

		$acceptLogged();

		$fw->validate();

		$data->eSaleMarket = sellingMarketDeviceMarket(POST('market'))->validate();

		if($acceptWrite($data->eSaleMarket) === FALSE) {
			throw new JsonAction(['denied' => TRUE]);
		}

		$data->eSaleMarket->validate('isMarketSelling');

		$eMarketDevice = \selling\MarketDeviceLib::getByKey($data->eSaleMarket, POST('key'), \user\ConnectionLib::getOnline());

		if(
			$eMarketDevice->empty() or
			$eMarketDevice->isOpen() === FALSE
		) {
			\selling\MarketDevice::fail('service.required');
		}

		$fw->validate();

		\selling\MarketDeviceLib::pointAfterPaid($data->eSaleMarket);

		throw new VoidAction();

	})
	// La mise de côté, par son vendeur, d'une vente refusée que l'appareil garde : le corps de l'envoi refusé, tel quel,
	// sous les gardes de `doSend` et avec ses verdicts. Les erreurs suivent le geste et non la file : celles d'une vente
	// gardée (`keep`) se lisent, puisque le vendeur attend une réponse à son geste, et une vente qui ne se met pas de
	// côté (`show`) le dit dans son propre écran, sans bandeau
	->post('doSetAsideRefused', function($data) use($acceptLogged, $acceptWrite) {

		$fw = new FailWatch();

		$data->eSale = new \selling\Sale();
		$data->eMarketDevice = new \selling\MarketDevice();
		$data->selling = NULL;

		if($acceptLogged()) {

			$data->eSaleMarket = sellingMarketDeviceMarket(POST('market'))->validate();

			if($acceptWrite($data->eSaleMarket)) {

				\selling\MarketDeviceLib::writeOrFail(fn() => $data->eSale = \selling\MarketLib::setAsideRefusedFromMarketDevice($data->eSaleMarket, POST('sale', 'json'), \user\ConnectionLib::getOnline(), $data->eMarketDevice));

				$data->selling = ($data->eSaleMarket->isMarketSelling() and $data->eSaleMarket->acceptMarketDeviceSession());

			}

		}

		$data->verdict = \selling\MarketDeviceLib::getSendVerdict($fw, $data->eSale);
		// L'acte joint ne s'applique qu'une fois le verdict rendu, pour qu'il ne puisse pas le changer
		$data->ticket = \selling\MarketLib::ticketFromMarketDeviceSent($data->eSale, $data->verdict, $data->eMarketDevice, POST('sale', 'json'));
		$data->disconnected = $fw->has('MarketDevice::disconnected');
		$data->denied = $fw->has('MarketDevice::denied');
		// La mise de côté ne relit aucune carte chez SumUp
		$data->chargeWaiting = FALSE;
		$data->point = ($data->verdict === 'received' and \payment\TerminalLib::isPointableAfterPaid($data->eSale));
		$data->fw = NULL;

		$fw->validate(onKo: function(FailWatch $fw) use($data) {

			if(
				$data->verdict === 'keep' or
				$data->disconnected
			) {
				$data->fw = $fw;
			}

			throw new ViewAction($data);

		});

		throw new ViewAction($data);

	})
	// Le ticket que l'appareil a imprimé pour une vente déjà envoyée, reçue ou mise de côté, et dont l'acte n'a pas
	// voyagé avec elle. Ni le marché clos ni le poste rendu ne le refusent : l'acte ne fait que fermer. L'acte part
	// sans geste du vendeur, qui n'a rien à corriger : aucun refus ne se montre, la réponse dit seulement à l'appareil
	// s'il garde l'acte, le tient pour pris ou le tient pour refusé, et si la session est tombée ou le rôle de vente retiré
	->post('doTicket', function($data) use($acceptLogged, $acceptWrite) {

		$fw = new FailWatch();

		$data->ticket = FALSE;

		if($acceptLogged()) {

			$data->eSaleMarket = sellingMarketDeviceMarket(POST('market'))->validate();

			if($acceptWrite($data->eSaleMarket)) {
				\selling\MarketDeviceLib::writeOrFail(fn() => $data->ticket = \selling\MarketLib::ticketFromMarketDevice($data->eSaleMarket, $_POST, \user\ConnectionLib::getOnline()));
			}

		}

		$data->verdict = \selling\MarketDeviceLib::getTicketVerdict($fw, $data->ticket);
		$data->disconnected = $fw->has('MarketDevice::disconnected');
		$data->denied = $fw->has('MarketDevice::denied');

		if($data->verdict === 'refused') {
			\selling\MarketDeviceLib::logTicketRefused($data->eSaleMarket, POST('key'), POST('sequence', 'int'), $fw);
		}

		$fw->validate(onKo: fn() => throw new ViewAction($data));

		throw new ViewAction($data);

	})
	// Le ticket qu'un poste de caisse demande par e-mail, sans réseau peut-être, et qui part une fois la vente reçue. Comme
	// doTicket, la demande part sans geste du vendeur : la réponse dit à l'appareil s'il la garde, la tient pour envoyée
	// ou pour refusée, et, refusée, si c'est l'adresse (`reason`), qu'il propose alors de corriger. Aucun refus ne se
	// journalise, à la différence de doTicket : la demande n'est pas scellée, et ne témoigne d'aucun ticket sorti
	->post('doTicketEmail', function($data) use($acceptLogged, $acceptWrite) {

		$fw = new FailWatch();

		$data->sent = FALSE;

		if($acceptLogged()) {

			$data->eSaleMarket = sellingMarketDeviceMarket(POST('market'))->validate();

			if($acceptWrite($data->eSaleMarket)) {
				\selling\MarketDeviceLib::writeOrFail(fn() => $data->sent = \selling\MarketLib::ticketEmailFromMarketDevice($data->eSaleMarket, $_POST, \user\ConnectionLib::getOnline()));
			}

		}

		$data->verdict = \selling\MarketDeviceLib::getTicketEmailVerdict($fw, $data->sent);
		$data->reason = ($data->verdict === 'refused' and $fw->has('Sale::ticket.email')) ? 'email' : NULL;
		$data->disconnected = $fw->has('MarketDevice::disconnected');
		$data->denied = $fw->has('MarketDevice::denied');

		$fw->validate(onKo: fn() => throw new ViewAction($data));

		throw new ViewAction($data);

	})
	// Le mode d'un règlement qu'un poste de caisse remplace sur une vente déjà envoyée, scellé comme le ticket : la
	// réponse porte le verdict que l'appareil applique à l'acte qu'il garde (MarketDeviceLib::getReplaceVerdict())
	->post('doReplacePayment', function($data) use($acceptLogged, $acceptWrite) {

		$fw = new FailWatch();

		$data->replaced = FALSE;
		$data->eSale = new \selling\Sale();

		if($acceptLogged()) {

			$data->eSaleMarket = sellingMarketDeviceMarket(POST('market'))->validate();

			if($acceptWrite($data->eSaleMarket)) {
				\selling\MarketDeviceLib::writeOrFail(fn() => $data->replaced = \selling\MarketLib::replaceFromMarketDevice($data->eSaleMarket, $_POST, \user\ConnectionLib::getOnline(), $data->eSale));
			}

		}

		$data->verdict = \selling\MarketDeviceLib::getReplaceVerdict($fw, $data->replaced);
		$data->disconnected = $fw->has('MarketDevice::disconnected');
		$data->denied = $fw->has('MarketDevice::denied');

		// Un refus sur une vente retrouvée rend au poste les règlements du serveur, que l'écran montre à la place des siens
		$data->payments = ($data->verdict === 'refused' and $data->eSale->notEmpty()) ?
			\selling\MarketDeviceLib::getReplacePayments($data->eSale, new \payment\Method(['id' => POST('from', 'int')])) :
			NULL;

		// Le solde qui ne couvre pas la cagnotte se dit au vendeur, que le refus commun du poste ne nomme pas : la vue
		// le traduit
		$failWallet = array_find($fw->get(), fn(array $fail): bool => $fail[1] === 'Payment::method.replaceWalletBalance');
		$data->walletBalance = ($failWallet === NULL) ? NULL : $failWallet[2][0];

		$fw->validate(onKo: fn() => throw new ViewAction($data));

		throw new ViewAction($data);

	})
	// La vente que le vendeur met en paiement différé, envoyée sur le moment et hors de la file : un refus suit la
	// chaîne d'erreur, et l'appareil garde la vente ouverte, que le vendeur encaisse autrement ou renvoie
	->post('doSendNotPaid', function($data) use($acceptLogged) {

		$fw = new FailWatch();

		if($acceptLogged()) {

			$data->eSaleMarket = sellingMarketDeviceMarket(POST('market'))->validate('canWrite', 'acceptMarketDeviceSession');

			\selling\MarketDeviceLib::writeOrFail(fn() => $data->eSale = \selling\MarketLib::createNotPaidFromMarketDevice($data->eSaleMarket, POST('sale', 'json'), \user\ConnectionLib::getOnline()));

		}

		$fw->validate();

		throw new ViewAction($data);

	});

new \selling\MarketDevicePage()
	->getElement(function($data) {

		\structure\StructureLib::connectByIds(\selling\MarketDevice::model(), [POST('id', '?int')]);

		return \selling\MarketDeviceLib::getByIdForWrite(POST('id', '?int'));

	})
	->write('doDeclareLost', function($data) {

		$fw = new FailWatch();

		\selling\MarketDeviceLib::declareLost($data->e, \user\ConnectionLib::getOnline());

		$fw->validate();

		$data->eSaleMarket = $data->e['market'];
		$data->eSaleMarket['structure'] = $data->e['structure'];
		\selling\MarketLib::applyDeviceChoice(new Collection([$data->eSaleMarket]));

		$data->cMarketDeviceOpen = \selling\MarketDeviceLib::getOpenNotLostByMarket($data->eSaleMarket);
		\payment\TerminalLib::applyToMarket($data->eSaleMarket, $data->cMarketDeviceOpen);
		$data->ended = \selling\MarketDeviceLib::countEndedByMarket($data->eSaleMarket);
		$data->cMarketDeviceEnded = \selling\MarketDeviceLib::getEndedByMarket($data->eSaleMarket, \selling\SellingSetting::MARKET_DEVICE_ENDED_FIRST);

		throw new ViewAction($data);

	}, validate: ['canDeclareLost', 'acceptDeclareLost'])
	// Le rendu par l'appareil qui tient le service, scellé sous son secret. Un service déjà rendu se rend tel quel
	// (replayed) : un rendu dont la réponse s'est perdue se renvoie sans être refusé, d'où l'absence d'acceptReturn().
	// L'appareil le poste de lui-même à la reprise : une session perdue répond par `disconnected` avant toute lecture,
	// et le rendu attend la reconnexion, alors qu'un refus du rendu suit la chaîne d'erreur. Le refus a sa propre clé,
	// une fermeture ne partant qu'une fois la file vide : il n'y a plus de vente à garder
	->post('doReturn', function($data) {

		$fw = new FailWatch();

		$data->disconnected = (\user\ConnectionLib::isLogged() === FALSE);
		$data->denied = FALSE;

		if($data->disconnected) {

			\selling\MarketDevice::fail('returnDisconnected');

			$data->fw = $fw;

		} else {

			$data->e = \selling\MarketDeviceLib::getByIdForWrite(POST('id', '?int'))->validate();

			// Un refus du droit se lit, comme la session perdue : un onFail de validate() le rendrait aussi pour un id
			// inconnu, qui reste introuvable
			$data->denied = ($data->e->canReturn() === FALSE);

			if($data->denied) {

				\selling\MarketDevice::fail('returnDenied');

				$data->fw = $fw;

			} else {

				\selling\MarketDeviceLib::writeOrFail(fn() => \selling\MarketDeviceLib::returnServiceSealed($data->e, $_POST, POST('seal'), \user\ConnectionLib::getOnline()));

				$fw->validate();

			}

		}

		throw new ViewAction($data);

	})
	// Le rendu sans l'appareil, depuis un autre écran : la file déclarée vide est celle que l'écran a affichée, et
	// une vente reçue depuis fait refuser le rendu
	->write('doDeclareReturned', function($data) {

		$fw = new FailWatch();

		\selling\MarketDeviceLib::writeOrFail(fn() => \selling\MarketDeviceLib::returnService($data->e, ['sequence' => POST('sequence'), 'pending' => 0], \user\ConnectionLib::getOnline()));

		$fw->validate();

		$data->origin = POST('origin');

		$data->eSaleMarket = $data->e['market'];
		$data->eSaleMarket['structure'] = $data->e['structure'];
		\selling\MarketLib::applyDeviceChoice(new Collection([$data->eSaleMarket]));

		$data->cMarketDeviceOpen = \selling\MarketDeviceLib::getOpenNotLostByMarket($data->eSaleMarket);
		\payment\TerminalLib::applyToMarket($data->eSaleMarket, $data->cMarketDeviceOpen);
		$data->ended = \selling\MarketDeviceLib::countEndedByMarket($data->eSaleMarket);
		$data->cMarketDeviceEnded = \selling\MarketDeviceLib::getEndedByMarket($data->eSaleMarket, \selling\SellingSetting::MARKET_DEVICE_ENDED_FIRST);

		throw new ViewAction($data);

	}, validate: ['canReturn', 'acceptReturn']);

/**
 * Ce que redessine une vente mise de côté reprise : elle compte parmi les ventes reçues de son poste, et les trois
 * blocs changent.
 */
$prepareResumed = function($data): void {

	$data->eSaleMarket = $data->e['market'];
	$data->eSaleMarket['structure'] = $data->e['structure'];
	\selling\MarketLib::applyDeviceChoice(new Collection([$data->eSaleMarket]));

	// Une vente reprise compte parmi les ventes reçues de son poste
	$data->cMarketDeviceOpen = \selling\MarketDeviceLib::getOpenNotLostByMarket($data->eSaleMarket);
	\payment\TerminalLib::applyToMarket($data->eSaleMarket, $data->cMarketDeviceOpen);
	$data->cMarketDeviceSetAside = \selling\MarketDeviceSetAsideLib::getWaitingByMarket($data->eSaleMarket);
	$data->ended = \selling\MarketDeviceLib::countEndedByMarket($data->eSaleMarket);
	$data->cMarketDeviceEnded = \selling\MarketDeviceLib::getEndedByMarket($data->eSaleMarket, \selling\SellingSetting::MARKET_DEVICE_ENDED_FIRST);

	// Les cartes à vérifier citent le montant et le vendeur d'une vente mise de côté, qui ne se lisent que gérant
	$data->cardsToVerify = $data->eSaleMarket['structure']->canManage()
		? \selling\MarketDeviceLib::getCardsToVerify($data->eSaleMarket, $data->cMarketDeviceSetAside)
		: \selling\MarketDeviceLib::getCardsNone();

};

new \selling\MarketDeviceSetAsidePage()
	->getElement(function($data) {

		\structure\StructureLib::connectByIds(\selling\MarketDeviceSetAside::model(), [POST('id', '?int')]);

		// Ce que acceptResume() et acceptResumeWithCheckouts() jugent, colonne par colonne, et la structure entière
		return \selling\MarketDeviceSetAside::model()
			->select([
				'id', 'reason', 'status', 'content',
				'structure' => \structure\StructureElement::getSelection(),
				'market' => ['profile', 'preparationStatus']
			])
			->whereId(POST('id', '?int'))
			->get();

	})
	->write('doResume', function($data) use ($prepareResumed) {

		$fw = new FailWatch();

		\selling\MarketLib::resumeFromMarket($data->e, \user\ConnectionLib::getOnline());

		$fw->validate();

		$prepareResumed($data);

		throw new ViewAction($data);

	}, validate: ['canWrite', 'acceptResume'])
	->write('doResumeWithCheckout', function($data) use ($prepareResumed) {

		$fw = new FailWatch();

		\selling\MarketLib::resumeFromMarketWithCheckout($data->e, POST('checkout', 'int'), \user\ConnectionLib::getOnline());

		$fw->validate();

		$prepareResumed($data);

		throw new ViewAction($data);

	}, validate: ['canWrite', 'acceptResumeWithCheckouts'])
	->write('doDismiss', function($data) {

		$fw = new FailWatch();

		\selling\MarketDeviceSetAsideLib::dismiss($data->e, \user\ConnectionLib::getOnline());

		$fw->validate();

		$data->eSaleMarket = $data->e['market'];
		$data->eSaleMarket['structure'] = $data->e['structure'];
		\selling\MarketLib::applyDeviceChoice(new Collection([$data->eSaleMarket]));

		$data->cMarketDeviceSetAside = \selling\MarketDeviceSetAsideLib::getWaitingByMarket($data->eSaleMarket);

		// Les cartes à vérifier citent le montant et le vendeur d'une vente mise de côté, qui ne se lisent que gérant
		$data->cardsToVerify = $data->eSaleMarket['structure']->canManage()
			? \selling\MarketDeviceLib::getCardsToVerify($data->eSaleMarket, $data->cMarketDeviceSetAside)
			: \selling\MarketDeviceLib::getCardsNone();

		throw new ViewAction($data);

	}, validate: ['canWrite', 'acceptDismiss']);
?>
