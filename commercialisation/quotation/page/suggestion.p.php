<?php
new \structure\StructurePage()
	->read('/ferme/{id}/releves-de-prix', function($data) {

		\structure\StructureLib::load($data, parameterName: 'id');

		// L'entrée de menu ne protège rien : l'URL se tape. load() ne vérifie que
		// canRead, les relevés de prix sont réservés aux gestionnaires comme leur entrée de
		// menu et ses actions. Elle ne cote que du végétal, une structure qui n'en
		// déclare pas n'a rien à y lire.
		$data->eStructure->validate('canManage', 'acceptQuotation');

		// Les relevés de prix sont un échange : on ne sert les prix des autres qu'à qui
		// accepte de partager les siens. Sans consentement, la page n'a donc rien à
		// préparer et ne pose que la question.
		// Le pays se vérifie avant tout le reste : hors zone couverte, il n'y a ni
		// consentement à demander ni prix à saisir.
		$data->covered = \quotation\SuggestionLib::isCovered($data->eStructure);
		$data->sectors = NULL;
		$data->identity = [];
		$data->cSector = new \Collection();
		$data->followed = [];
		$data->eConfiguration = new \quotation\Configuration();
		// La filière qu'un réseau a ajoutée depuis que la ferme a répondu sur les siennes.
		// Vide le reste du temps, et vide pour qui n'a jamais répondu.
		$data->eSectorAdded = new \quotation\Sector();
		$data->cQuotation = new \Collection();
		// Le formulaire de saisie, et avec lui le bouton « Confirmer mes prix » vers lequel la
		// carte d'un groupe renvoie, n'existe que pour une ferme qui a des cotations.
		$data->confirmable = FALSE;
		$data->status = [];
		// Vue restreinte aux cotations qu'un clic ferait basculer en automatique.
		// Un paramètre et non une route : c'est un état du formulaire de saisie, avec
		// les mêmes lignes et les mêmes actions, pas un autre écran.
		$data->automatic = get_exists('automatic');
		$data->cSubmission = new \Collection();
		$data->cAffiliation = new \Collection();
		$data->attached = [];
		$data->first = FALSE;
		// Les prix saisis avant l'inscription sont déjà en base : ils y sont entrés avec
		// la ferme, à la création du compte. Ne reste ici qu'à l'annoncer, une fois.
		$data->contributed = \quotation\ContributeLib::takeApplied($data->eStructure);

		$data->regions = \quotation\QuotationSetting::hasRegionComparison($data->eUserOnline);

		if($data->covered and $data->eStructure['consentData']) {

			// Tant que la structure n'a pas dit quels référentiels elle renseigne, on lui
			// pose la question au lieu de lui servir un formulaire qu'elle n'a pas choisi.
			// L'identité se confirme avant les référentiels : elle décide de la zone
			// et du segment auxquels les prix seront rattachés.
			$data->identity = \quotation\SuggestionLib::getIdentity($data->eStructure);
			$data->sectors = \quotation\SuggestionLib::getSectors($data->eStructure);
			$data->cSector = \quotation\SectorLib::getByStructure($data->eStructure);
			$data->followed = array_keys(\quotation\FollowLib::getByStructure($data->eStructure));
			$data->eConfiguration = \quotation\SuggestionLib::getConfiguration($data->eStructure);
			$data->eSectorAdded = \quotation\SectorLib::getAddedSince($data->cSector, $data->eConfiguration);

			if($data->identity === [] and $data->sectors !== NULL and $data->eSectorAdded->empty()) {

				// Le rattachement se rejoue à chaque arrivée : un produit créé ce matin doit
				// compter ce matin. Avant getByStructure(), sans quoi les lignes posées ici
				// ne seraient lues qu'à la visite suivante.
				$data->attached = \quotation\QuotationLib::attachStructure($data->eStructure);

				// La collection porte les cotations de saison que la structure pratique, et
				// chacune ses deux prix. Tout est préparé ici : l'UI ne fait que rendre.
				$data->cQuotation = \quotation\SuggestionLib::getByStructure($data->eStructure);
				\quotation\TrackingLib::addTracked($data->cQuotation, $data->eStructure);
				$data->status = \quotation\SuggestionLib::getStatus($data->cQuotation, $data->eStructure);
				$data->confirmable = $data->cQuotation->notEmpty();

				// Le filtre s'applique APRÈS getStatus() : la carte annonce ce que la
				// structure a en tout — « 13 peuvent s'actualiser, 51 attendent un
				// produit » — et ces comptes ne doivent pas se mettre à décrire la vue
				// filtrée, sans quoi le bouton dirait toujours « toutes ».
				if($data->automatic) {
					$data->cQuotation = \quotation\TrackingLib::findEligible($data->cQuotation);
				}

				$data->cSubmission = \quotation\SubmissionLib::getHistory($data->eStructure, 6);

				// Les groupes de la structure et l'état de sa contribution : le réglage
				// vit sur l'écran de saisie parce que c'est là qu'on décide à qui son
				// prix va, au moment où on le saisit.
				$data->cAffiliation = \structure\AffiliationLib::getCommunityStates($data->eStructure);

				\quotation\CollectLib::fillAwaited($data->eStructure, $data->cAffiliation);

				// Jamais confirmé : c'est donc la première saisie, et le seul moment où
				// l'on demande si la structure veut être relancée.
				$data->first = $data->cSubmission->empty();

			}

		}

		// L'accroche ne sort que sur les questions d'entrée (suggestion.v.php), jamais au-dessus du formulaire de saisie :
		// son ardoise relit un an de relevés, elle ne se calcule que pour elles.
		$start = (
			$data->eStructure->isVerifiedCountry() === FALSE or
			$data->eStructure['consentData'] !== TRUE or
			$data->identity !== [] or
			$data->sectors === NULL
		);

		$data->reference = ($data->covered and $start) ? \quotation\ResultLib::getLastReference($data->eStructure) : [];

		throw new \ViewAction($data);

	});

new \structure\StructurePage()
	->write('doUpdatePrices', function($data) {

		// Le consentement se vérifie côté serveur : le formulaire ne s'affiche pas
		// sans lui, mais un POST se rejoue.
		if($data->e['consentData'] !== TRUE) {
			throw new \FailAction('quotation\Suggestion::consentRequired');
		}

		\quotation\SuggestionLib::updateFromInput($data->e, $_POST);

		// Le champ est toujours dans le formulaire de saisie, et « ne pas recevoir »
		// est une de ses valeurs : sa présence dans le POST suffit à décider.
		if(post_exists('quotationAlert')) {
			\quotation\AlertLib::updateSubscription($data->e, $_POST);
		}

		// Relu après l'écriture : c'est cette collection qui sert au journal comme à
		// l'état affiché en retour, et elle doit porter ce qui vient d'être transmis.
		$data->cQuotation = \quotation\SuggestionLib::getByStructure($data->e);

		// Confirmer vaut participation, même sans correction : c'est ce que le
		// journal enregistre, et ce que Suggestion.origin ne sait pas dire.
		\quotation\SubmissionLib::confirm($data->e, $data->cQuotation);

		// La carte qui surmonte le formulaire compte les prix publiés : la confirmation
		// vient de changer ces comptes, et la laisser telle quelle afficherait l'état
		// d'avant juste au-dessus du message qui annonce le contraire.
		\quotation\TrackingLib::addTracked($data->cQuotation, $data->e);

		$data->status = \quotation\SuggestionLib::getStatus($data->cQuotation, $data->e);

		throw new \ViewAction($data);

	}, validate: ['canManage', 'acceptQuotation']);

/**
 * Le rattachement des produits se règle depuis la ligne de la cotation, dans le
 * formulaire de saisie : c'est là qu'on constate qu'un prix ne ressemble à rien,
 * donc là qu'on doit pouvoir corriger ce qui l'alimente.
 */
new \structure\StructurePage()
	->read('updateProducts', function($data) {

		$data->eQuotation = \quotation\SuggestionLib::getProposedById($data->e, GET('quotation', 'int'));

		if($data->eQuotation->empty()) {
			throw new NotExpectedAction('Cotation introuvable');
		}

		$data->cProduct = \quotation\QuotationLib::getProductsForQuotation($data->e, $data->eQuotation);
		$data->cUnit = \quotation\SuggestionLib::getConvertibleUnits($data->e, $data->eQuotation);
		$data->cPlant = \quotation\SuggestionLib::getAttachablePlants($data->e, $data->eQuotation);

		throw new \ViewAction($data);

	}, validate: ['canManage', 'acceptQuotation'])
	->write('doUpdateProducts', function($data) {

		if($data->e['consentData'] !== TRUE) {
			throw new \FailAction('quotation\Suggestion::consentRequired');
		}

		$eQuotation = \quotation\SuggestionLib::getProposedById($data->e, POST('quotation', 'int'));

		if($eQuotation->empty()) {
			throw new NotExpectedAction('Cotation introuvable');
		}

		\quotation\QuotationLib::updateQuotationProducts($data->e, $eQuotation, $_POST);

		\quotation\SuggestionLib::applyTracking($data->e, $eQuotation);

		$data->eQuotation = \quotation\SuggestionLib::getRefreshed($data->e, $eQuotation);

		throw new ViewAction($data);

	}, validate: ['canManage', 'acceptQuotation']);

/**
 * La désinscription du rappel, depuis le lien de l'e-mail.
 *
 * Publique et sans connexion : quelqu'un qui veut arrêter un e-mail ne doit pas
 * avoir à s'authentifier pour y parvenir. L'empreinte de la structure tient lieu
 * de preuve, comme pour l'opt-in des campagnes.
 *
 * La page n'écrit rien, seul son bouton poste : une messagerie qui ouvre d'avance
 * les liens d'un e-mail ne désinscrit personne.
 */
new Page(function($data) {

		$data->eStructure = \structure\StructureLib::getById(REQUEST('structure'))->validate();
		$data->checksum = REQUEST('checksum');

		if($data->eStructure->checkChecksum($data->checksum) === FALSE) {
			throw new NotExpectedAction();
		}

	})
	->get('/releves-de-prix/rappel/{structure}/{checksum}', function($data) {

		$data->subscribed = ($data->eStructure->conf(\quotation\Configuration::class)['quotationAlert'] !== NULL);

		throw new ViewAction($data);

	})
	->post('doUnsubscribe', function($data) {

		\quotation\AlertLib::unsubscribe($data->eStructure);

		throw new ViewAction($data);

	});

/**
 * L'explication qui précède l'allumage du suivi automatique.
 *
 * La cotation est relue avec ses propositions par SuggestionLib::getByStructure()
 * — c'est lui qui pose proposalDetail — plutôt que par une requête à part : le
 * panneau doit dire exactement ce que la nuit calculera.
 */
new \structure\StructurePage()
	->read('confirmTracking', function($data) {

		$cQuotation = \quotation\SuggestionLib::getByStructure($data->e);

		$data->eQuotation = $cQuotation[GET('quotation', 'int')] ?? new \quotation\Quotation();

		if($data->eQuotation->empty()) {
			throw new NotExpectedAction('Cotation introuvable');
		}

		throw new \ViewAction($data);

	}, validate: ['canManage', 'acceptQuotation']);

new \structure\StructurePage()
	->write('doUpdatePause', function($data) {

		if($data->e['consentData'] !== TRUE) {
			throw new \FailAction('quotation\Suggestion::consentRequired');
		}

		$ePause = new \quotation\Pause(['structure' => $data->e]);

		$fw = new \FailWatch();

		$ePause->build(['quotation'], $_POST);

		$fw->validate();

		\quotation\PauseLib::setPaused($data->e, $ePause['quotation'], POST('paused', 'bool'));

		$data->eQuotation = \quotation\SuggestionLib::getRefreshed($data->e, $ePause['quotation']);

		$data->cQuotation = \quotation\SuggestionLib::getByStructure($data->e);

		\quotation\TrackingLib::addTracked($data->cQuotation, $data->e);

		$data->status = \quotation\SuggestionLib::getStatus($data->cQuotation, $data->e);

		$data->automatic = post_exists('automatic');

		throw new ViewAction($data);

	}, validate: ['canManage', 'acceptQuotation'])
	->write('doUpdateTracking', function($data) {

		if($data->e['consentData'] !== TRUE) {
			throw new \FailAction('quotation\Suggestion::consentRequired');
		}

		// La cotation est relue et hydratée par build(), qui y charge l'unité dont la
		// coupure du suivi a besoin. `tracked` n'est pas une propriété du modèle —
		// la table dit le suivi par la présence d'une ligne — c'est le verbe de
		// l'action, il reste lu tel quel.
		$eTracking = new \quotation\Tracking(['structure' => $data->e]);

		$fw = new \FailWatch();

		$eTracking->build(['quotation'], $_POST);

		$fw->validate();

		$tracked = POST('tracked', 'bool');

		\quotation\TrackingLib::setTracked($data->e, $eTracking['quotation'], $tracked);

		// Allumer le suivi le met en oeuvre tout de suite : sans ça, l'écran annonce
		// le suivi automatique au-dessus d'un prix saisi à la main jusqu'au passage
		// du cron, et rien ne dit lequel des deux fait foi.
		if($tracked !== FALSE) {
			\quotation\SuggestionLib::applyTracking($data->e, $eTracking['quotation']);
		}

		// Depuis le panneau d'explication : la structure a compris la règle et ne
		// veut plus la relire.
		if(post_exists('quotationConfirmTrackingStop')) {
			\quotation\TrackingLib::stopConfirming($data->e);
		}

		$data->eQuotation = \quotation\SuggestionLib::getRefreshed($data->e, $eTracking['quotation']);

		throw new ViewAction($data);

	}, validate: ['canManage', 'acceptQuotation']);

/**
 * Bascule d'un coup toutes les cotations qui peuvent l'être.
 *
 * Le geste que la carte d'automatisation propose : sans lui, l'offre demanderait
 * de basculer vingt interrupteurs un par un, ce qui la rendrait moins attirante
 * que de ne rien faire.
 *
 * N'active que ce qui est **rattachable** : une cotation sans produit n'a rien à
 * suivre, et l'activer poserait un suivi qui ne produirait jamais de prix.
 */
new \structure\StructurePage()
	->write('doTrackAll', function($data) {

		if($data->e['consentData'] !== TRUE) {
			throw new \FailAction('quotation\Suggestion::consentRequired');
		}

		$cQuotation = \quotation\SuggestionLib::getByStructure($data->e);
		\quotation\TrackingLib::addTracked($cQuotation, $data->e);

		// Le même prédicat que le bouton « Voir » : ce que la vue filtrée montre est
		// exactement ce que ce bouton bascule.
		foreach(\quotation\TrackingLib::findEligible($cQuotation) as $eQuotation) {
			\quotation\TrackingLib::setTracked($data->e, $eQuotation, TRUE);
		}

		throw new ReloadAction();

	}, validate: ['canManage', 'acceptQuotation']);

/**
 * Réponse à une suggestion de rattachement : ajouter ou écarter.
 *
 * Écarter écrit REFUSED plutôt que de supprimer la ligne — c'est ce qui empêche
 * la proposition de revenir à la visite suivante, et c'est tout l'intérêt d'avoir
 * gardé la trace.
 */
new \structure\StructurePage()
	->write('doAnswerSuggestion', function($data) {

		if($data->e['consentData'] !== TRUE) {
			throw new \FailAction('quotation\Suggestion::consentRequired');
		}

		// Tout est construit par build() : le produit et la cotation y sont relus et
		// hydratés, le statut y est filtré. La page ne fait plus que porter la
		// structure, qui vient de la session et non de l'entrée.
		$eQuotationProduct = new \quotation\Product(['structure' => $data->e]);

		$fw = new \FailWatch();

		$eQuotationProduct->build(['product', 'quotation', 'status'], $_POST);

		$fw->validate();

		// `Product::quotation.active` accepte aussi une cotation que l'écran ne propose pas, pour le rattachement
		// automatique : la réponse, qui redessine sa ligne, ne vise que ce que l'écran montre
		if(\quotation\SuggestionLib::getProposedById($data->e, $eQuotationProduct['quotation']['id'])->empty()) {
			throw new NotExpectedAction('Cotation introuvable');
		}

		\quotation\QuotationLib::setProductStatus(
			$data->e,
			$eQuotationProduct['product'],
			$eQuotationProduct['quotation'],
			$eQuotationProduct['status']
		);

		// La matière du prix vient de changer : sous suivi automatique, il est refait
		// dans la foulée. Sans ça, l'écran montrerait l'ancien prix au-dessus de la
		// nouvelle liste de produits, et rien ne dirait lequel des deux a raison.
		\quotation\SuggestionLib::applyTracking($data->e, $eQuotationProduct['quotation']);

		$data->eQuotation = \quotation\SuggestionLib::getRefreshed($data->e, $eQuotationProduct['quotation']);

		throw new ViewAction($data);

	}, validate: ['canManage', 'acceptQuotation']);

new \structure\StructurePage()
	->write('doUpdateContribution', function($data) {

		if($data->e['consentData'] !== TRUE) {
			throw new \FailAction('quotation\Suggestion::consentRequired');
		}

		$eCommunity = \structure\StructureLib::getById(POST('community', 'int'));

		if($eCommunity->empty()) {
			throw new NotExpectedAction('Groupe introuvable');
		}

		\structure\AffiliationLib::setContribution($data->e, $eCommunity, POST('contributes', 'bool'));

		throw new ReloadAction('quotation', 'Suggestion::contributionUpdated');

	}, validate: ['canManage', 'acceptQuotation']);

new \structure\StructurePage()
	->write('doUpdateIdentity', function($data) {

		if($data->e['consentData'] !== TRUE) {
			throw new \FailAction('quotation\Suggestion::consentRequired');
		}

		\quotation\SuggestionLib::updateIdentity($data->e, $_POST);

		throw new ReloadAction('quotation', 'Suggestion::identityUpdated');

	}, validate: ['canManage', 'acceptQuotation']);

new \structure\StructurePage()
	->write('doUpdateSectors', function($data) {

		if($data->e['consentData'] !== TRUE) {
			throw new \FailAction('quotation\Suggestion::consentRequired');
		}

		\quotation\SuggestionLib::updateSectors($data->e, $_POST);

		throw new ReloadAction('quotation', 'Suggestion::sectorsUpdated');

	}, validate: ['canManage', 'acceptQuotation']);

// Le paramétrage des relevés de prix d'une structure, ouvert depuis le menu de ses relevés (`SuggestionUi::getActions()`).
new \structure\StructurePage()
	->update(function($data) {

		// Le droit de la structure dit « est membre » : le formulaire demande celui de son écriture.
		$data->e->validate('canManage');

		$data->eStructure = $data->e;

		// Les filières proposées à la ferme : celles de Ouvretaferme et celles des
		// groupes qu'elle alimente, avec ce qu'elle suit déjà.
		$data->cSector = \quotation\SectorLib::getByStructure($data->eStructure);
		$data->followed = array_keys(\quotation\FollowLib::getByStructure($data->eStructure));

		throw new ViewAction($data);

	}, page: 'updateSettings');

new \quotation\ConfigurationPage()
	->applyElement(function($data, \quotation\Configuration $eConfiguration) {

		$eConfiguration['structure'] = \structure\StructureLib::getById($eConfiguration['structure'])->validateVerified();

	})
	// Tout est recevable avant la première écriture, puis les filières avant la date :
	// celle-ci dit « a répondu », et l'avancer sur une réponse refusée ferait taire la
	// question pour une ferme qui ne suit toujours rien. `doUpdateProperties` écrit dès
	// qu'il a construit, il ne peut donc pas tenir cet ordre.
	->write('doUpdateSettings', function($data) {

		$fw = new FailWatch();

		$properties = ['quotationSectorsAt', 'quotationAlert'];

		$data->e->build($properties, $_POST);

		$fw->validate();

		\quotation\FollowLib::updateByStructure($data->e['structure'], $_POST);

		\quotation\ConfigurationLib::update($data->e, $properties);

		\structure\MemberLib::setView(
			'viewQuotationRegion',
			$data->e['structure'],
			\quotation\ResultLib::getRegion(POST('viewQuotationRegion', '?string'), NULL)
		);

		throw new ReloadAction('structure', 'Configuration::updated');

	});
?>
