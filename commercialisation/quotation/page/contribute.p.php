<?php
/**
 * La contribution aux relevés de prix sans compte.
 *
 * Page publique, quatre étapes, aucun accès à la base en écriture : ce qui est
 * saisi ici n'appartient à personne tant qu'aucun compte n'existe. L'état vit en
 * session sous une clé unique, que la première visite connectée relira pour
 * enregistrer les prix pour de bon.
 *
 * ⚠️ Les prix ne sont pas écrits en base à la fin du tunnel — c'est délibéré. Une
 * structure sans compte n'a ni zone, ni segment, ni consentement au partage :
 * trois choses sans lesquelles un prix ne peut pas entrer dans un arrêté. Ils
 * attendent donc la création du compte.
 */

new Page()
	->get('/releves-de-prix/contribuer', function($data) {

		// Le tunnel n'a de sens que sans compte : il fabrique une ferme et un compte que
		// la personne connectée a déjà.
		if(\user\ConnectionLib::isLogged()) {

			// L'inscription repasse par ici : c'est l'URL que porte le formulaire, qui ne
			// pouvait pas nommer une ferme qui n'existait pas encore. Elle existe
			// maintenant, avec ses prix — direction son écran de saisie.
			$structureId = \quotation\ContributeLib::getSignUpStructureId();

			if($structureId !== NULL) {

				$eStructure = \structure\Structure::model()
					->select(['id'])
					->whereId($structureId)
					->get();

				if($eStructure->notEmpty()) {

					// L'interstitiel est demandé par l'URL d'arrivée : quelqu'un qui est venu
					// pour un prix ne sait pas encore que le reste du logiciel existe, et c'est
					// le seul moment où le lui dire ne coupe rien.
					throw new RedirectAction(
						\quotation\QuotationUi::url($eStructure).
						'?'.\structure\InterstitialLib::PARAMETER.'='.\structure\InterstitialLib::SIGNUP_QUOTATION
					);

				}

			}

			throw new RedirectAction('/');

		}

		$data->contribution = \quotation\ContributeLib::get();

		// L'étape demandée dans l'URL n'est servie que si elle a déjà été franchie :
		// c'est ce qui rend le fil d'étapes cliquable en arrière sans ouvrir une porte
		// vers l'avant.
		$data->step = \quotation\ContributeLib::getStep($data->contribution, GET('step', '?string'));
		$data->reachable = \quotation\ContributeLib::getReachable($data->contribution);
		$data->cSector = \quotation\SectorLib::getByCommunity();
		$data->cQuotation = new \Collection();

		// L'élément que le formulaire de l'étape 3 décrit : les champs se rendent par
		// leur describer, et la session n'en garde que les valeurs.
		$data->eStructure = \quotation\ContributeLib::getStructure($data->contribution);

		if($data->step === 'prices') {
			$data->cQuotation = \quotation\ContributeLib::getQuotations($data->contribution['sectors'] ?? []);
		}

		// L'inscription est servie dans l'étape 4 plutôt que derrière un lien : le
		// compte est la dernière chose qui manque, et sortir du tunnel pour aller la
		// chercher ailleurs est le moment où l'on perd les gens. Le formulaire est
		// celui de /inscription/producteur, avec le rôle déjà posé — c'est la même
		// route qui reçoit le POST, donc les mêmes règles de création de compte.
		$data->eUser = \user\UserLib::getNew();
		$data->eUser['roleProducer'] = TRUE;
		$data->eInvite = new \structure\Invite();

		throw new ViewAction($data);

	})
	->post('doSector', function($data) {

		$fw = new \FailWatch();

		$sectors = \quotation\ContributeLib::checkSectors((array)($_POST['sector'] ?? []));

		$fw->validate();

		\quotation\ContributeLib::update(['sectors' => $sectors]);

		// ⚠️ La redirection nomme l'étape suivante, et ne rejoue surtout pas
		// `REQUEST_URI` comme le ferait un ReloadAction : celui-ci reconduisait le
		// `?step=` d'un retour en arrière, et l'écran se réaffichait à l'identique
		// après validation, sans erreur ni indice.
		//
		// Nommer l'étape plutôt que laisser l'URL nue déduire la plus avancée : qui
		// revient corriger ses filières veut relire ses prix ensuite, pas être renvoyé
		// à l'écran d'inscription qu'il avait déjà atteint.
		//
		// Sans message de succès : passer d'une étape à la suivante n'est pas un
		// enregistrement, et un bandeau vert à chacun des quatre écrans finit par ne
		// plus rien vouloir dire. L'étape qui s'affiche est la confirmation.
		throw new RedirectAction(\quotation\ContributeUi::url('prices'));

	})
	->post('doPrices', function($data) {

		$fw = new \FailWatch();

		$sectors = \quotation\ContributeLib::checkSectors((array)($_POST['sector'] ?? []));
		$prices = \quotation\ContributeLib::checkPrices($_POST['price'] ?? [], $sectors);

		$fw->validate();

		\quotation\ContributeLib::update(['sectors' => $sectors, 'prices' => $prices]);

		throw new RedirectAction(\quotation\ContributeUi::url('structure'));

	})
	->post('doStructure', function($data) {

		$fw = new \FailWatch();

		$structure = \quotation\ContributeLib::checkStructure($_POST);

		if(POST('consent', 'bool') === FALSE) {
			\Fail::log('quotation\\Contribute::consent.accepted');
		}

		$fw->validate();

		\quotation\ContributeLib::update(['structure' => $structure]);

		throw new RedirectAction(\quotation\ContributeUi::url('account'));

	});
?>
