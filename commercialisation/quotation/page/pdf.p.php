<?php
/**
 * Le document des relevés de prix, sur l'arrêté que l'écran affiche.
 *
 * Le dernier arrêté **réellement posé** et non le mois clos, depuis le 25/08/2026.
 * Deux raisons, et la seconde est un incident : le bouton est rangé dans la carte
 * qui annonce la date du relevé, donc il doit livrer celle-là ; et le mois clos
 * n'a d'arrêté que si le cron a tourné ce mois-là, sans quoi le repli rend la fin
 * de mois telle quelle et le document sort vide. C'est arrivé.
 *
 * getLastDate() est la même source que l'écran des résultats : ce qu'on télécharge
 * ne peut donc pas différer de ce qu'on lit.
 *
 * L'envoi mensuel, lui, reste sur le mois clos — il a sa propre date, qu'il passe
 * en paramètre (`PdfLib::buildNational()`).
 */
new \structure\StructurePage()
	->read('/ferme/{id}/releves-de-prix/export', function($data) {

		\structure\StructureLib::load($data, parameterName: 'id');

		// Même accès que les relevés de prix eux-mêmes : load() ne vérifie que canRead.
		$data->eStructure->validate('canManage', 'acceptQuotation');

		if($data->eStructure['consentData'] !== TRUE) {
			throw new NotExpectedAction();
		}

		if(\quotation\SubmissionLib::isContributor($data->eStructure) === FALSE) {
			throw new NotExpectedAction();
		}

		$filters = \quotation\ResultLib::getFilters($_GET);
		$date = \quotation\ReferenceLib::getLastDate();

		// ⚠️ Un drapeau à part et non une troisième valeur de `type` : `getFilters()`
		// normalise le circuit à un seul, et le commentaire qui le fait le justifie pour
		// les écrans — « un prix TTC et un prix HT côte à côte se comparent malgré eux ».
		// Le document, lui, les met en deux colonnes distinctes, ce qui lève l'objection.
		$query = $filters + ['date' => $date];

		if(get_exists('both')) {
			$query['both'] = 1;
		}

		$content = \selling\PdfLib::build('/quotation/pdf?'.http_build_query($query));

		if($content === NULL) {
			throw new NotExistsAction();
		}

		throw new PdfAction($content, \quotation\PdfLib::getFilename($date));

	});

/**
 * Le rendu que le navigateur sans tête vient chercher.
 *
 * Clé distante `selling` : c'est celle que `PdfLib::build()` pose, et le package
 * qui la porte est celui qui a monté la chaîne — la réutiliser vaut mieux que
 * d'ouvrir une seconde porte pour le même besoin.
 *
 * Aucune ferme en entrée : le document ne dit rien d'elle, il ne tient qu'à la
 * zone, au circuit et à la date. C'est ce qui permet à l'envoi mensuel de le
 * construire une fois pour tous ses destinataires.
 */
new Page()
	->remote('index', 'selling', function($data) {

		$data->filters = \quotation\ResultLib::getFilters($_GET);
		$data->date = GET('date');

		$data->both = get_exists('both');

		$data->cSector = \quotation\SectorLib::getByCommunity();
		$data->cQuotation = \quotation\ResultLib::getByDate($data->date, $data->filters);

		// Compté ici et non dans l'UI : c'est une requête, et le document n'en fait
		// aucune. Le chiffre qualifie l'échantillon derrière les prix affichés.
		$data->respondents = \quotation\ResultLib::getRespondents($data->date, $data->filters);

		throw new ViewAction($data);

	})
	->remote('community', 'selling', function($data) {

		$data->eStructure = \structure\StructureLib::getById(GET('id'));

		if(
			$data->eStructure->empty() or
			$data->eStructure->acceptGroupQuotationSetting() === FALSE
		) {
			throw new NotExpectedAction('Not a community');
		}

		$data->eCommunity = \structure\CommunityLib::getByStructure($data->eStructure);
		$data->eCollect = \quotation\CollectLib::getByIdForCommunity($data->eStructure, GET('collect', '?int'));

		// Le dernier arrêté porte les réponses d'une collecte ouverte, et bouge avec elles.
		if($data->eCollect->notEmpty()) {
			$data->eCollect->validate('acceptPrices');
		} else if(\quotation\CollectLib::getOpens(\quotation\CollectLib::getByCommunity($data->eStructure))->notEmpty()) {
			throw new NotExpectedAction('Collect still open');
		}

		$data->scope = GET('scope');
		$data->date = GET('date');
		$data->type = \quotation\PdfLib::getRequestedType(get_exists('both'), GET('type'));

		$areas = \quotation\PdfLib::getRequestedAreas($data->eCollect, GET('areas', 'array', []), $data->type, $data->scope);
		$data->range = \quotation\PdfLib::getRequestedRange(get_exists('range'), $areas);

		$data->cSector = \quotation\SectorLib::getByCommunity($data->eStructure);

		if($data->eCollect->notEmpty() and $data->scope === \quotation\PdfLib::COMMUNITY) {

			$data->zones = \quotation\PdfLib::getCollectZones($data->eCollect, $areas, $data->type);
			$data->cQuotationPublished = \quotation\PdfLib::getZonesQuotations($data->zones);

		} else {

			$data->cQuotationPublished = \quotation\PdfLib::getPublished(\quotation\PdfLib::getCommunityQuotations($data->eStructure, $data->eCommunity, $data->date, $data->scope, $data->eCollect), $data->type);

			$data->zones = [[
				'area' => NULL,
				'cQuotation' => $data->cQuotationPublished,
				'respondents' => match($data->scope) {
					\quotation\PdfLib::COMMUNITY => \quotation\PdfLib::getCommunityRespondents($data->eStructure, $data->date, $data->type, \quotation\Reference::ALL),
					\quotation\PdfLib::REGION => \quotation\ResultLib::getRespondents($data->date, ['area' => $data->eCommunity['quotationRegion'], 'organic' => \quotation\Reference::ALL, 'type' => $data->type]),
				},
			]];

		}

		throw new ViewAction($data);

	});
?>
