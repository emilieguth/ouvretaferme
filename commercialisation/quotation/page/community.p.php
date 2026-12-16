<?php
/**
 * Les relevés de prix d'un groupe : leur lecture et leur administration.
 *
 * Deux droits à la même adresse. **Un membre y lit les collectes de son réseau**, ce que
 * chacune attend de ses fermes et, une fois terminée, ses prix. **Un administrateur y entre par
 * les répondants**, le tableau de bord de ses collectes, et trouve les cotations, les filières
 * et les réglages dans des onglets voisins. Rien n'est ouvert hors d'un groupe de
 * producteurs : des relevés de prix n'ont de sens qu'entre gens qui vendent.
 *
 * Les onglets sont des routes et non des panneaux : le tableau des prix pèse 152 Ko sur un réseau
 * de 65 fermes, et ne se prépare pas pour qui ouvre les répondants. Chaque onglet ne prépare que
 * ce qu'il affiche, et les collectes n'appartiennent qu'aux répondants, où la liste les porte.
 */
$prepareManage = function($data, string $tab): void {

	$data->eStructure->validate('canManage');

	$data->tab = $tab;
	$data->manage = TRUE;

	if($data->quotationEnabled === FALSE) {
		throw new CommunityAction($data);
	}

};

$prepareContributor = function($data): void {

	// Le détail des prix se rend contre les siens : un adhérent n'y a droit que si
	// une des fermes qu'il a rattachées au groupe alimente les relevés.
	// L'administrateur n'y passe pas : il publie la mercuriale du groupe et en lit
	// le détail.
	$data->contributor = FALSE;

	foreach(\structure\AffiliationLib::getByUser(\user\ConnectionLib::getOnline(), $data->eStructure) as $eAffiliation) {

		if(
			$eAffiliation['contributesQuotation'] and
			\quotation\SubmissionLib::isContributor($eAffiliation['structureProducer'])
		) {
			$data->contributor = TRUE;
			break;
		}

	}

};

$prepareCollect = function($data): void {

	if($data->quotationEnabled === FALSE) {
		throw new NotExpectedAction('Les relevés de prix de ce groupe sont désactivés');
	}

	$data->eCollect = \quotation\CollectLib::getByIdForCommunity($data->eStructure, GET('collect', 'int'));

	if($data->eCollect->empty()) {
		throw new NotExistsAction('Collect not in community');
	}

};

$prepareCollectManage = function($data): void {

	$data->eStructure->validate('canManage');

	$data->manage = TRUE;

	$data->eCollect['remindable'] = \quotation\CommunityLib::countRemindable($data->eStructure, new \Collection([$data->eCollect['id'] => $data->eCollect]))[$data->eCollect['id']] ?? 0;

	[$cMember, $cResponse, $cInvitationPending] = \quotation\CollectLib::getPopulations($data->eStructure, $data->eCollect);

	// Les trois populations avant toute réduction : le périmètre d'une collecte peut n'en
	// retenir aucune, et l'écran ne dit pas la même chose d'un réseau sans ferme que d'un
	// périmètre qui n'en vise pas.
	$data->eCollect['respondentsTotal'] = $cMember->count() + $cResponse->count() + $cInvitationPending->count();

	\quotation\CollectLib::fillAnswers($data->eStructure, new \Collection([$data->eCollect['id'] => $data->eCollect]));

	// Lus ici et non dans `applyScope()` : le gabarit du groupe lit les mêmes rattachements et
	// reprend `$data->cAffiliation` sans les relire, une lecture par réponse.
	$data->cAffiliation = \structure\AffiliationLib::getByCommunity($data->eStructure);

	[$data->cMember, $data->cResponse, $data->cInvitationPending] = \quotation\CollectLib::applyScope($data->eCollect, $cMember, $cResponse, $cInvitationPending, $data->cAffiliation);

	\quotation\CollectLib::addAnswers($data->eCollect, $data->cMember, $data->cResponse);

	// Ce qui décrit la collecte se pose sur elle, comme `remindable` ci-dessus :
	// la composition de la page (`CollectUi::getPage()`) n'a alors à recevoir que les trois
	// populations, qui ne lui appartiennent pas.
	$data->eCollect['counts'] = \quotation\CommunityLib::getRespondentCounts($data->eStructure, $data->eCollect, $data->cMember, $data->cResponse, $data->cInvitationPending);

	// Une invitation portée par une autre rangée est cette rangée (`getRespondentCounts()`) : elle
	// ne se montre pas une seconde fois, et le titre compte alors des fermes, comme la fiche.
	$data->cInvitationPending = $data->cInvitationPending->find(fn(\quotation\Invitation $eInvitation) => $eInvitation['sameEmailAs'] === NULL);

	$data->eCollect['respondentsScoped'] = $data->cMember->count() + $data->cResponse->count() + $data->cInvitationPending->count();

	// Les cases de la section Fermes, posées sur les rangées qu'elle montre, et ce qu'elles comptent.
	$data->eCollect['messageTargets'] = \quotation\CommunityLib::fillMessageTargets($data->cMember, $data->cResponse, $data->cInvitationPending);

	// L'envoi déjà fait et ce qui peut partir disent les gestes de la tête et son état, sur la
	// collecte comme sur ses Régions.
	$data->eCollect['report'] = \quotation\CommunityLib::getReport($data->eStructure, $data->eCollect);

	// Les cases d'exclusion, que l'envoi du relevé ferme : elles se posent après lui.
	$data->eCollect['excludeTargets'] = \quotation\CommunityLib::fillExcludeTargets($data->eCollect, $data->cMember, $data->cResponse, $data->cInvitationPending);

	// Les raccourcis cochent toute rangée qui a une case, pour un message comme pour une exclusion.
	$data->eCollect['selectAnswers'] = \quotation\CommunityLib::fillSelectAnswers($data->cMember, $data->cResponse, $data->cInvitationPending);

	\quotation\CollectLib::fillPublished($data->eCollect);

};

/**
 * Les fermes cochées à qui le réseau écrit, relues sur les rangées de la section Fermes
 * (`$prepareCollectManage`) : le panneau et l'envoi ne proposent que ce que l'écran propose, et une
 * case postée hors de ces rangées ne compte pas. Aucun état de la collecte ne ferme le geste : un
 * réseau écrit aussi aux fermes d'une collecte terminée.
 */
$prepareMessage = function($data, ?int $collect) use($prepareCollectManage): void {

	$data->eStructure->validate('canManage');

	if($data->quotationEnabled === FALSE) {
		throw new NotExpectedAction('Les relevés de prix de ce groupe sont désactivés');
	}

	$data->eCollect = \quotation\CollectLib::getByIdForCommunity($data->eStructure, $collect);

	if($data->eCollect->empty()) {
		throw new NotExpectedAction('Collect not in community');
	}

	$prepareCollectManage($data);

	$data->recipients = \quotation\CommunityLib::getMessageRecipients($data->cMember, $data->cResponse, INPUT('ids', 'array'));

	if($data->recipients === []) {
		throw new NotExpectedAction('No recipient');
	}

};

/**
 * Les Régions d'une collecte terminée, lues sur ses prix figés. La France et ses
 * régions n'existent que dans l'arrêté, lu à la dernière date calculée au plus tard le jour de la
 * collecte.
 */
$prepareCollectReading = function($data, string $reading) use($prepareCollect, $prepareCollectManage): void {

	$prepareCollect($data);
	$prepareCollectManage($data);

	if(
		$reading === 'regions' and
		$data->regions === FALSE
	) {
		throw new NotExpectedAction('regions');
	}

	$data->eCollect->validate('acceptPrices');

	$data->reading = $reading;

	$data->eCollect['grid'] = \quotation\CollectPriceLib::getGridByCollect($data->eCollect);

	$data->eCollect['respondents'] = $data->eCollect['answers']['answered'];

	$data->eCollect['aggregated'] = \quotation\Reference::model()->exists();

	$data->date = \quotation\ReferenceLib::getLastDate($data->eCollect->getValuationDate());
	$data->filters = \quotation\ResultLib::getFilters($_GET);
	$data->minimum = $data->eCollect->getMinimum($data->eCommunity);

};

new \structure\StructurePage(function($data) {

		\user\ConnectionLib::checkLogged();

		// L'identifiant arrive en GET à la lecture et en POST à l'écriture : le lire
		// d'un seul côté laissait les actions sans structure, et le contrôle de type
		// tombait sur un élément vide.
		$data->eStructure = \structure\StructureLib::getById(get_exists('id') ? GET('id') : POST('id'));

		// ⚠️ Le **type** et non le statut : un groupe de formation n'a pas d'écran de relevés
		// éteint, il n'en a pas du tout, et sa route est une vraie 404. Un réseau garde ses pages
		// même éteintes : la règle vit dans `acceptGroupQuotationSetting()`.
		if($data->eStructure->acceptGroupQuotationSetting() === FALSE) {
			throw new NotExpectedAction();
		}

		$data->eCommunity = \structure\CommunityLib::getByStructure($data->eStructure);

		// ⚠️ Éteints, les deux écrans se rendent quand même : celui qui arrive par un favori est
		// un membre légitime, et « la page n'existe pas » décrirait une panne là où il n'y a qu'un
		// réglage. Rien ne se prépare, la vue dit l'état.
		$data->quotationEnabled = $data->eStructure->acceptGroupQuotation();

		$data->regions = \quotation\QuotationSetting::hasRegionComparison(\user\ConnectionLib::getOnline());

	})
	->read('/groupe/{id}/releves-de-prix', function($data) use($prepareManage) {

		$data->eStructure->validate('canRead');

		if($data->eStructure->canManage()) {

			$prepareManage($data, 'respondents');

			$data->cCollect = \quotation\CollectLib::getFilledByCommunity($data->eStructure, TRUE, \user\ConnectionLib::getOnline());

			$data->cCollectOpen = \quotation\CollectLib::getOpens($data->cCollect);
			$data->cCollectClosed = \quotation\CollectLib::getCloseds($data->cCollect);

			throw new CommunityAction($data);

		}

		$data->tab = 'collects';
		$data->manage = FALSE;

		if($data->quotationEnabled === FALSE) {
			throw new CommunityAction($data);
		}

		$cCollect = \quotation\CollectLib::getFilledByCommunity($data->eStructure, FALSE, \user\ConnectionLib::getOnline());

		$data->cCollectOpen = \quotation\CollectLib::getOpens($cCollect);
		$data->cCollectClosed = \quotation\CollectLib::getCloseds($cCollect);

		throw new CommunityAction($data);

	})
	->read('/groupe/{id}/releves-de-prix/collecte/{collect}', function($data) use($prepareCollect, $prepareContributor, $prepareCollectManage) {

		$data->eStructure->validate('canRead');

		$prepareCollect($data);

		$cCollect = new \Collection([$data->eCollect['id'] => $data->eCollect]);

		if($data->eStructure->canManage() === FALSE) {

			$data->manage = FALSE;

			\quotation\CollectLib::fillAnswersUser($cCollect, \quotation\CollectLib::getStructuresUser($data->eStructure, \user\ConnectionLib::getOnline(), $cCollect));

			if(\quotation\CollectLib::getVisibles($cCollect, FALSE)->empty()) {
				throw new NotExistsAction('Collect not visible');
			}

			$prepareContributor($data);

			if($data->eCollect->isOpen()) {
				throw new CommunityAction($data);
			}

			$data->eCollect['aggregated'] = \quotation\Reference::model()->exists();

			\quotation\CollectLib::fillAnswers($data->eStructure, $cCollect);

			$cQuotation = \quotation\CollectPriceLib::getByCollect($data->eCollect);

			$data->eCollect['circuits'] = \quotation\PdfLib::getCollectCircuits($cQuotation);

			$types = $data->eCollect['circuits'][\quotation\PdfLib::COMMUNITY] ?? [];
			$data->eCollect['type'] = in_array(GET('type'), $types, TRUE) ? GET('type') : ($types[0] ?? \quotation\Reference::PRIVATE);

			$data->eCollect['cQuotationPublished'] = \quotation\PdfLib::getPublished($cQuotation, $data->eCollect['type']);

			$data->eCollect['eStructureOwn'] = \quotation\CollectLib::getStructureOwn($data->eCollect);
			$data->eCollect['eStructureInput'] = \quotation\CollectLib::getStructureInput($data->eCollect);

			if($data->eCollect['eStructureOwn']->notEmpty()) {
				\quotation\ResultLib::addOwnPricesByCollect($data->eCollect['cQuotationPublished'], $data->eCollect['eStructureOwn'], $data->eCollect);
			}

			\quotation\ResultLib::addDeviations($data->eCollect['cQuotationPublished'], ['type' => $data->eCollect['type']]);

			if($data->contributor === FALSE) {
				\quotation\CollectPriceLib::removeRanges($data->eCollect['cQuotationPublished']);
			}

			throw new CommunityAction($data);

		}

		$prepareCollectManage($data);

		// Une collecte en cours n'a qu'un écran, sans onglets ; terminée, son adresse ouvre ses
		// Résultats, et ses fermes passent dans l'onglet Collecte (`/participants`).
		if($data->eCollect->acceptPrices() === FALSE) {

			$data->reading = 'collect';

			throw new CommunityAction($data);

		}

		$data->reading = 'results';

		// Les prix se lisent gelés, et seul le gel écrit (`CollectLib::freezeCollect()`). Les
		// extrêmes sans écrêtage ne se lisent qu'ici et dans le tableur, pour l'administrateur.
		$cQuotation = \quotation\CollectPriceLib::getByCollect($data->eCollect, TRUE);

		$data->eCollect['settings'] = \quotation\CollectLib::getSettings($data->eCollect, $data->eCommunity);

		// Un tableau vide se dit autrement selon qu'une agrégation a déjà produit des prix
		// quelque part ou qu'elle n'a jamais tourné : dans le second cas, annoncer un calcul
		// à une date serait faux. Un test d'existence, sans filtre de niveau ni de réseau :
		// la question est « l'agrégation produit-elle des prix », pas « ce réseau en a-t-il ».
		$data->eCollect['aggregated'] = \quotation\Reference::model()->exists();

		$data->eCollect['circuits'] = \quotation\PdfLib::getCollectCircuits($cQuotation);

		$types = $data->eCollect['circuits'][\quotation\PdfLib::COMMUNITY] ?? [];
		$data->eCollect['type'] = in_array(GET('type'), $types, TRUE) ? GET('type') : ($types[0] ?? \quotation\Reference::PRIVATE);

		$data->eCollect['cQuotationPublished'] = \quotation\PdfLib::getPublished($cQuotation, $data->eCollect['type']);

		$data->eCollect['zones'] = \quotation\PdfLib::getCollectResultZones($data->eCollect, $data->eCollect['type']);
		$data->eCollect['zone'] = \quotation\PdfLib::getCollectResultZone($data->eCollect, $data->eCollect['cQuotationPublished'], $data->eCollect['zones'], GET('area'), $data->eCollect['type']);

		throw new CommunityAction($data);

	})
	->read('/groupe/{id}/releves-de-prix/collecte/{collect}/participants', function($data) use($prepareCollect, $prepareCollectManage) {

		$prepareCollect($data);
		$prepareCollectManage($data);

		$data->eCollect->validate('acceptPrices');

		$data->reading = 'participants';

		throw new CommunityAction($data);

	})
	->read('/groupe/{id}/releves-de-prix/collecte/{collect}/tableur', function($data) use($prepareCollect) {

		// La garde de `$prepareCollectManage`, sans les populations ni les prix qu'il prépare pour
		// l'écran : le tableur ne lit que les prix, une fois.
		$prepareCollect($data);
		$data->eStructure->validate('canManage');

		$data->eCollect->validate('acceptPrices');

		$sheets = \quotation\PdfLib::getCollectSheets($data->eCollect);

		if($sheets === []) {
			throw new NotExistsAction('Nothing published');
		}

		$ui = new \quotation\CollectUi();

		throw new XlsxAction($ui->getXlsx($data->eStructure, $sheets), \quotation\PdfLib::getCommunityFilename($data->eCommunity, $data->eCollect->getValuationDate(), \quotation\PdfLib::COMMUNITY, 'xlsx'));

	})
	->read('/groupe/{id}/releves-de-prix/collecte/{collect}/fermes/tableur', function($data) use($prepareCollect, $prepareCollectManage) {

		// Les populations de la section Fermes se préparent par la garde de l'écran, et par elle
		// seule : le tableur en reprend les rangées et leur ordre, une préparation à part s'en
		// écarterait au premier changement de l'une des deux. Le droit est posé ici avant elle,
		// qui le pose aussi : un export porte sa garde sur sa route (ImportExportGuardSentinel).
		$prepareCollect($data);
		$data->eStructure->validate('canManage');
		$prepareCollectManage($data);

		$ui = new \quotation\CommunityUi();

		throw new XlsxAction($ui->getRespondentsXlsx($data->eCollect, $data->cMember, $data->cResponse, $data->cInvitationPending), \quotation\PdfLib::getFilename($data->eCollect->getValuationDate(), $data->eCommunity['fqn'].'-fermes', 'xlsx'));

	})
	->read('/groupe/{id}/releves-de-prix/collecte/{collect}/regions', function($data) use($prepareCollectReading) {

		$prepareCollectReading($data, 'regions');

		$data->cSector = \quotation\SectorLib::getByCommunity();
		$data->comparison = \quotation\RegionLib::getComparison($data->date, $data->filters['type'], $data->filters['organic'], $data->filters['sector'], $data->eCollect, $data->eCommunity['quotationRegion']);
		$data->view = GET('view', ['ranking', 'matrix'], 'ranking');

		throw new CommunityAction($data);

	})
	->read('/groupe/{id}/releves-de-prix/collecte/{collect}/regions/{area}', function($data) use($prepareCollectReading) {

		$prepareCollectReading($data, 'regions');

		$data->cSector = \quotation\SectorLib::getByCommunity();
		$data->comparison = \quotation\RegionLib::getComparison($data->date, $data->filters['type'], $data->filters['organic'], $data->filters['sector'], $data->eCollect, $data->eCommunity['quotationRegion']);

		$data->second = GET('area');

		if(
			$data->second !== \quotation\QuotationSetting::COUNTRY_SPLIT and
			array_key_exists($data->second, $data->comparison['areas']) === FALSE
		) {
			throw new NotExpectedAction('area');
		}

		$data->view = 'duel';
		$data->area = $data->comparison['community']['area'];
		$data->duel = \quotation\RegionLib::getDuel($data->comparison, $data->area, $data->second);

		throw new CommunityAction($data);

	})
	// L'onglet Départements a quitté la page d'une collecte le 2026-11-06 : son adresse, gardée
	// dans des favoris et des messages, mène à la page.
	->read('/groupe/{id}/releves-de-prix/collecte/{collect}/departements', function($data) use($prepareCollect) {

		$prepareCollect($data);

		throw new PermanentRedirectAction(\quotation\CollectUi::url($data->eStructure, $data->eCollect));

	})
	->read('/groupe/{id}/releves-de-prix/cotations', function($data) use($prepareManage) {

		$prepareManage($data, 'quotations');

		$data->cSectorEnabled = \quotation\SectorLib::getByCommunity($data->eStructure);

		// Sans filière active, aucune cotation ne se range nulle part : l'écran se réduit à son
		// état vide, et rien n'est à lire.
		if($data->cSectorEnabled->empty()) {

			$data->eSector = new \quotation\Sector();
			$data->cQuotation = new \Collection();
			$data->sectorQuotationsActive = [];

			throw new CommunityAction($data);

		}

		// Une filière à la fois. Par défaut la première active, donc Légumes quand le groupe ne l'a
		// pas désactivée. Une adresse qui
		// nomme une filière inconnue ou désactivée depuis retombe sur ce défaut.
		$sector = GET('sector', 'int');

		$data->eSector = $data->cSectorEnabled->offsetExists($sector) ?
			$data->cSectorEnabled[$sector] :
			$data->cSectorEnabled->first();

		$data->cQuotation = \quotation\CommunityLib::getCatalog($data->eStructure, eSector: $data->eSector);
		$data->sectorQuotationsActive = \quotation\SectorLib::countActiveQuotations($data->eStructure, $data->cSectorEnabled);

		throw new CommunityAction($data);

	})
	// Les filières ont rejoint les réglages le 2026-11-30 : leur ancienne adresse y mène.
	->read('/groupe/{id}/releves-de-prix/filieres', function($data) {

		throw new RedirectAction(\quotation\CommunityUi::urlTab($data->eStructure, 'sectors'));

	})
	->read('/groupe/{id}/releves-de-prix/reglages/filieres', function($data) use($prepareManage) {

		$prepareManage($data, 'sectors');

		// L'onglet montre aussi les filières que le groupe a désactivées, barrées : sans elles,
		// plus rien ne se réactive.
		$data->cSector = \quotation\SectorLib::getByCommunity($data->eStructure, withDisabled: TRUE);
		$data->sectorQuotations = \quotation\SectorLib::countQuotations($data->eStructure, $data->cSector);

		throw new CommunityAction($data);

	})
	->read('/groupe/{id}/releves-de-prix/reglages', function($data) use($prepareManage) {

		$prepareManage($data, 'settings');

		// L'aperçu à l'ouverture montre ce que les réglages **enregistrés** écartent : il
		// part donc du groupe tel qu'il est en base, et non d'une entrée.
		$data->date = \quotation\ReferenceLib::getLastDate();
		$data->withinRetention = \quotation\ReferenceLib::isWithinRetention($data->date);

		$data->preview = $data->withinRetention
			? \quotation\ReferenceLib::simulateCommunity($data->eStructure, $data->eCommunity, $data->date)
			: [];

		throw new CommunityAction($data);

	})
	// Les cinq e-mails du réseau, montrés sur la collecte d'où ils partiraient aujourd'hui.
	->read('/groupe/{id}/releves-de-prix/e-mails', function($data) use($prepareManage) {

		$prepareManage($data, 'mails');

		$data->eCollect = \quotation\CommunityMailLib::getCustomizeExample($data->eStructure, $data->eCommunity, new \quotation\Collect());
		$data->cCustomize = \mail\CustomizeLib::getByStructure($data->eStructure);

		throw new CommunityAction($data);

	})
	// L'ancienne page du paramétrage : ses onglets sont devenus ceux de l'entrée, et son adresse
	// vit encore dans des favoris. `collect` y désignait la collecte dont l'onglet Répondants
	// montrait les fermes, et qui a depuis sa propre page.
	->read('/groupe/{id}/releves-de-prix/parametres', function($data) {

		$eCollect = \quotation\CollectLib::getByIdForCommunity($data->eStructure, GET('collect', '?int'));

		throw new RedirectAction(
			$eCollect->empty() ?
				\quotation\CommunityUi::url($data->eStructure) :
				\quotation\CollectUi::url($data->eStructure, $eCollect)
		);

	})
	->read('previewSettings', function($data) {

		$data->eStructure->validate('canManage');

		// L'aperçu se refuse comme l'écriture qu'il prépare : sur un groupe éteint, il
		// montrerait l'effet d'un réglage que `doUpdateSettings` refuse ensuite.
		if($data->quotationEnabled === FALSE) {
			throw new NotExpectedAction('Les relevés de prix de ce groupe sont désactivés');
		}

		$data->date = \quotation\ReferenceLib::getLastDate();
		$data->withinRetention = \quotation\ReferenceLib::isWithinRetention($data->date);

		$data->preview = $data->withinRetention
			? \quotation\CommunityLib::getPreviewSettings($data->eStructure, $data->eCommunity, $data->date, $_GET)
			: [];

		throw new \ViewAction($data);

	})
	->read('/groupe/{id}/releves-de-prix/export', function($data) {

		$data->eStructure->validate('canManage');

		if($data->quotationEnabled === FALSE) {
			throw new NotExpectedAction('Les relevés de prix de ce groupe sont désactivés');
		}

		$scope = GET('scope');
		$type = \quotation\PdfLib::getRequestedType(get_exists('both'), GET('type'));

		// Le relevé d'une collecte se date de sa valorisation et porte les prix de son périmètre ;
		// sans collecte, c'est le relevé du réseau au dernier arrêté.
		$eCollect = \quotation\CollectLib::getByIdForCommunity($data->eStructure, GET('collect', '?int'));

		if(get_exists('collect') and $eCollect->empty()) {
			throw new NotExpectedAction('Collect not in community');
		}

		// Le dernier arrêté porte les réponses d'une collecte ouverte, et bouge avec elles.
		if($eCollect->notEmpty()) {
			$eCollect->validate('acceptPrices');
		} else if(\quotation\CollectLib::getOpens(\quotation\CollectLib::getByCommunity($data->eStructure))->notEmpty()) {
			throw new NotExpectedAction('Collect still open');
		}

		$date = $eCollect->notEmpty() ? $eCollect->getValuationDate() : \quotation\ReferenceLib::getLastDate();

		if(
			in_array($scope, [\quotation\PdfLib::COMMUNITY, \quotation\PdfLib::REGION], TRUE) === FALSE or
			($scope === \quotation\PdfLib::REGION and $data->eCommunity['quotationRegion'] === NULL)
		) {
			throw new NotExpectedAction('Scope not available');
		}

		$areas = \quotation\PdfLib::getRequestedAreas($eCollect, GET('areas', 'array', []), $type, $scope);
		$range = \quotation\PdfLib::getRequestedRange(get_exists('range'), $areas);

		$content = \quotation\PdfLib::buildCommunity($data->eStructure, $date, $scope, $type, $eCollect, $areas, $range);

		if($content === NULL) {

			if($eCollect->empty()) {
				throw new NotExistsAction('Nothing published');
			}

			// Une zone et un circuit choisis dans le panneau peuvent ne rien publier ensemble.
			$fw = new \FailWatch();

			\quotation\Collect::fail('downloadEmpty');

			$fw->validate();

		}

		throw new PdfAction($content, \quotation\PdfLib::getCommunityFilename($data->eCommunity, $date, $scope, areas: $areas));

	})
	->read('downloadCollect', function($data) {

		$data->eStructure->validate('canManage');

		if($data->quotationEnabled === FALSE) {
			throw new NotExpectedAction('Les relevés de prix de ce groupe sont désactivés');
		}

		$data->eCollect = \quotation\CollectLib::getByIdForCommunity($data->eStructure, GET('collect', 'int'));

		if($data->eCollect->empty()) {
			throw new NotExpectedAction('Collect not in community');
		}

		$data->eCollect->validate('acceptPrices');

		$data->circuits = \quotation\PdfLib::getCollectCircuits(\quotation\CollectPriceLib::getByCollect($data->eCollect))[\quotation\PdfLib::COMMUNITY] ?? [];

		// Le lien du panneau n'existe pas sans circuit : une page restée ouverte pendant une
		// reconstruction qui a vidé les prix peut encore y mener.
		if($data->circuits === []) {
			throw new NotExpectedAction('No circuit published');
		}

		$data->panelZones = \quotation\PdfLib::getCollectPanelZones($data->eCollect);

		throw new \ViewAction($data);

	})
	->read('previewCollect', function($data) {

		$data->eStructure->validate('canManage');

		if($data->quotationEnabled === FALSE) {
			throw new NotExpectedAction('Les relevés de prix de ce groupe sont désactivés');
		}

		$data->eCollect = \quotation\CollectLib::getByIdForCommunity($data->eStructure, GET('collect', 'int'));

		if($data->eCollect->empty()) {
			throw new NotExpectedAction('Collect not in community');
		}

		$data->eCollect->validate('acceptPrices');

		// Ni la portée ni la date ne se lisent dans l'adresse : l'aperçu montre ce que téléchargera
		// le panneau, et rien d'autre.
		$data->scope = \quotation\PdfLib::COMMUNITY;
		$data->date = $data->eCollect->getValuationDate();
		$data->type = \quotation\PdfLib::getRequestedType(get_exists('both'), GET('type'));

		$areas = \quotation\PdfLib::getRequestedAreas($data->eCollect, GET('areas', 'array', []), $data->type, $data->scope);
		$data->range = \quotation\PdfLib::getRequestedRange(get_exists('range'), $areas);

		$data->cSector = \quotation\SectorLib::getByCommunity($data->eStructure);
		$data->zones = \quotation\PdfLib::getCollectZones($data->eCollect, $areas, $data->type);
		$data->cQuotationPublished = \quotation\PdfLib::getZonesQuotations($data->zones);

		throw new ViewAction($data);

	})
	->read('rebuildCollect', function($data) {

		$data->eStructure->validate('canManage');

		if($data->quotationEnabled === FALSE) {
			throw new NotExpectedAction('Les relevés de prix de ce groupe sont désactivés');
		}

		$data->eCollect = \quotation\CollectLib::getByIdForCommunity($data->eStructure, GET('collect', 'int'));

		if($data->eCollect->empty()) {
			throw new NotExpectedAction('Collect not in community');
		}

		$data->eCollect['report'] = \quotation\CommunityLib::getReport($data->eStructure, $data->eCollect);

		$data->eCollect->validate('acceptRebuild');

		// Le panneau part des réglages du réseau tant que la collecte n'a pas les siens, ce que seule
		// une collecte pas encore gelée peut ne pas avoir ici (`Collect::isRebuildable()`).
		if($data->eCollect['minimum'] === NULL) {
			\quotation\CollectLib::applyCommunitySettings($data->eCollect, $data->eCommunity);
		}

		// Avant le gel, il n'y a pas de réponses conservées sur lesquelles calculer l'aperçu.
		if($data->eCollect->isFrozen()) {
			$data->eCollect['preview'] = \quotation\CollectLib::getPreview($data->eCollect);
		}

		throw new \ViewAction($data);

	})
	->read('previewRebuildCollect', function($data) {

		$data->eStructure->validate('canManage');

		if($data->quotationEnabled === FALSE) {
			throw new NotExpectedAction('Les relevés de prix de ce groupe sont désactivés');
		}

		$data->eCollect = \quotation\CollectLib::getByIdForCommunity($data->eStructure, GET('collect', 'int'));

		if($data->eCollect->empty()) {
			throw new NotExpectedAction('Collect not in community');
		}

		$data->eCollect['report'] = \quotation\CommunityLib::getReport($data->eStructure, $data->eCollect);

		// L'aperçu se refuse comme la reconstruction qu'il prépare : un relevé parti ne se recalcule plus.
		$data->eCollect->validate('acceptRebuild', 'isFrozen');

		$data->eCollect['preview'] = \quotation\CollectLib::getPreviewSettings($data->eCollect, $_GET);

		throw new \ViewAction($data);

	})
	->write('doRebuildCollect', function($data) {

		$data->eStructure->validate('canManage');

		if($data->quotationEnabled === FALSE) {
			throw new NotExpectedAction('Les relevés de prix de ce groupe sont désactivés');
		}

		$eCollect = \quotation\CollectLib::getByIdForCommunity($data->eStructure, POST('collect', 'int'));

		if($eCollect->empty()) {
			throw new NotExpectedAction('Collect not in community');
		}

		$eCollect['report'] = \quotation\CommunityLib::getReport($data->eStructure, $eCollect);

		// Un envoi parti depuis l'ouverture du panneau : un refus qu'on explique, comme celui que
		// la reconstruction relit sous verrou, puisque deux personnes du réseau peuvent agir en
		// même temps.
		$fw = new FailWatch();

		if($eCollect->isReportStarted()) {
			\quotation\Collect::fail('rebuildSent');
		}

		$fw->validate();

		$eCollect->validate('acceptRebuild');

		$rebuilt = \quotation\CollectLib::rebuild($eCollect, $_POST);

		throw new ReloadAction('quotation', $rebuilt ? 'Collect::rebuilt' : 'Collect::settingsUpdated');

	})
	->read('updateWord', function($data) {

		$data->eStructure->validate('canManage');

		if($data->quotationEnabled === FALSE) {
			throw new NotExpectedAction('Les relevés de prix de ce groupe sont désactivés');
		}

		$data->eCollect = \quotation\CollectLib::getByIdForCommunity($data->eStructure, GET('collect', 'int'));

		if($data->eCollect->empty()) {
			throw new NotExpectedAction('Collect not in community');
		}

		\quotation\CollectLib::fillPublished($data->eCollect);

		$data->eCollect->validate('acceptWord');

		throw new \ViewAction($data);

	})
	->write('doUpdateWord', function($data) {

		$data->eStructure->validate('canManage');

		if($data->quotationEnabled === FALSE) {
			throw new NotExpectedAction('Les relevés de prix de ce groupe sont désactivés');
		}

		$eCollect = \quotation\CollectLib::getByIdForCommunity($data->eStructure, POST('collect', 'int'));

		if($eCollect->empty()) {
			throw new NotExpectedAction('Collect not in community');
		}

		\quotation\CollectLib::fillPublished($eCollect);

		$eCollect->validate('acceptWord');

		\quotation\CollectLib::updateWord($eCollect, $_POST);

		throw new ReloadAction('quotation', 'Collect::wordUpdated');

	})
	->read('requestCollect', function($data) {

		$data->eStructure->validate('canManage');

		if($data->quotationEnabled === FALSE) {
			throw new NotExpectedAction('Les relevés de prix de ce groupe sont désactivés');
		}

		$data->eCollect = \quotation\CollectLib::getByIdForCommunity($data->eStructure, GET('collect', 'int'));

		if($data->eCollect->empty()) {
			throw new NotExpectedAction('Collect not in community');
		}

		$data->eCollect->validate('acceptRequest');

		// Le chiffre de la modale est celui du bouton qui l'ouvre, et c'est le nombre de messages
		// qui partiront : ni la population du réseau, ni celle du périmètre, dont une ferme sans
		// adresse ou qui ne contribue pas ne reçoit rien. Les populations sont celles que lit
		// l'envoi (`CollectLib::request()`), invitations comprises.
		[$cMember, $cResponse, $cInvitationPending] = \quotation\CollectLib::applyScope(
			$data->eCollect,
			...\quotation\CollectLib::getPopulations($data->eStructure)
		);

		\quotation\CollectLib::addAnswers($data->eCollect, $cMember, $cResponse);

		$data->targets = \quotation\CommunityLib::getRespondentCounts($data->eStructure, $data->eCollect, $cMember, $cResponse, $cInvitationPending)['requests'];

		if($data->targets === 0) {
			throw new NotExpectedAction('No farm to request');
		}

		// L'e-mail que le panneau montre sous ses boutons, rendu sur la collecte même.
		$data->eCollect['eStructureCommunity'] = $data->eStructure;
		$data->eCollect['eCommunity'] = $data->eCommunity;
		$data->eCustomize = \mail\CustomizeLib::getByType($data->eStructure, \quotation\CommunityMail::CUSTOMIZE_REQUEST);

		throw new \ViewAction($data);

	})
	->read('remindCollect', function($data) {

		$data->eStructure->validate('canManage');

		if($data->quotationEnabled === FALSE) {
			throw new NotExpectedAction('Les relevés de prix de ce groupe sont désactivés');
		}

		$data->eCollect = \quotation\CollectLib::getByIdForCommunity($data->eStructure, GET('collect', 'int'));

		if($data->eCollect->empty()) {
			throw new NotExpectedAction('Collect not in community');
		}

		$data->eCollect->validate('acceptRemind');

		// Le chiffre de la modale est celui du bouton qui l'ouvre : les fermes du périmètre qui
		// n'ont pas répondu et qu'aucun message n'a touchées depuis le délai de relance.
		$data->remindable = \quotation\CommunityLib::countRemindable($data->eStructure, new \Collection([$data->eCollect['id'] => $data->eCollect]))[$data->eCollect['id']] ?? 0;

		// L'e-mail que le panneau montre sous ses boutons, rendu sur la collecte même.
		$data->eCollect['eStructureCommunity'] = $data->eStructure;
		$data->eCollect['eCommunity'] = $data->eCommunity;
		$data->eCustomize = \mail\CustomizeLib::getByType($data->eStructure, \quotation\CommunityMail::CUSTOMIZE_REMINDER);

		throw new \ViewAction($data);

	})
	->read('inviteCollect', function($data) {

		$data->eStructure->validate('canManage');

		if($data->quotationEnabled === FALSE) {
			throw new NotExpectedAction('Les relevés de prix de ce groupe sont désactivés');
		}

		$data->eCollect = \quotation\CollectLib::getByIdForCommunity($data->eStructure, GET('collect', 'int'));

		if($data->eCollect->empty()) {
			throw new NotExpectedAction('Collect not in community');
		}

		$data->eCollect->validate('acceptInvite');

		// L'e-mail que le panneau montre sous ses boutons, rendu sur la collecte même.
		$data->eCollect['eStructureCommunity'] = $data->eStructure;
		$data->eCollect['eCommunity'] = $data->eCommunity;
		$data->eCustomize = \mail\CustomizeLib::getByType($data->eStructure, \quotation\CommunityMail::CUSTOMIZE_INVITATION);

		throw new \ViewAction($data);

	})
	->read('writeCollect', function($data) use($prepareMessage) {

		$prepareMessage($data, GET('collect', 'int'));

		$data->eCustomize = \quotation\CommunityMailLib::getMessageCustomize($data->eStructure);

		throw new ViewAction($data);

	})
	// L'aperçu suit la saisie sans rien écrire, comme celui de l'onglet E-mails (`mail/customize:doPreview`).
	->read('doWritePreview', function($data) {

		$data->eStructure->validate('canManage');

		if($data->quotationEnabled === FALSE) {
			throw new NotExpectedAction('Les relevés de prix de ce groupe sont désactivés');
		}

		$fw = new FailWatch();

		$data->eCustomize = \quotation\CommunityMailLib::getMessageCustomize($data->eStructure);
		$data->eCustomize->build(\mail\CustomizeLib::getPropertiesCreate(), $_POST, new \PropertyList('create'));

		$fw->validate();

		throw new ViewAction($data);

	}, method: 'post')
	->read('closeCollect', function($data) {

		$data->eStructure->validate('canManage');

		if($data->quotationEnabled === FALSE) {
			throw new NotExpectedAction('Les relevés de prix de ce groupe sont désactivés');
		}

		$data->eCollect = \quotation\CollectLib::getByIdForCommunity($data->eStructure, GET('collect', 'int'));

		if($data->eCollect->empty()) {
			throw new NotExpectedAction('Collect not in community');
		}

		$data->eCollect->validate('acceptClose');

		// Le décompte que la modale annonce est celui de la collecte, borné par son périmètre,
		// et non le nombre de fermes du réseau : c'est sur lui que la clôture va se figer.
		[$cMember, $cResponse, $cInvitationPending] = \quotation\CollectLib::applyScope(
			$data->eCollect,
			\quotation\CommunityLib::getMembers($data->eStructure),
			\quotation\ResponseLib::getByCommunity($data->eStructure),
			new \Collection()
		);

		\quotation\CollectLib::addAnswers($data->eCollect, $cMember, $cResponse);

		$data->answers = \quotation\CommunityLib::getRespondentCounts($data->eStructure, $data->eCollect, $cMember, $cResponse, $cInvitationPending);

		throw new \ViewAction($data);

	})
	->read('sendReport', function($data) {

		$data->eStructure->validate('canManage');

		if($data->quotationEnabled === FALSE) {
			throw new NotExpectedAction('Les relevés de prix de ce groupe sont désactivés');
		}

		$data->eCollect = \quotation\CollectLib::getByIdForCommunity($data->eStructure, GET('collect', 'int'));

		if($data->eCollect->empty()) {
			throw new NotExpectedAction('Collect not in community');
		}

		\quotation\CollectLib::fillPublished($data->eCollect);

		$data->eCollect->validate('acceptSendReport');

		$data->recipients = \quotation\CommunityLib::countReportRecipients($data->eStructure, $data->eCollect);

		$fw = new \FailWatch();

		if($data->recipients === 0) {
			\quotation\CommunityMail::fail('reportSent');
		}

		$fw->validate();

		// L'e-mail que le panneau montre sous ses boutons, rendu sur la collecte même.
		$data->eCollect['eStructureCommunity'] = $data->eStructure;
		$data->eCollect['eCommunity'] = $data->eCommunity;
		$data->eCustomize = \mail\CustomizeLib::getByType($data->eStructure, \quotation\CommunityMail::CUSTOMIZE_REPORT);

		throw new \ViewAction($data);

	})
	->write('doSendReport', function($data) {

		$data->eStructure->validate('canManage');

		if($data->quotationEnabled === FALSE) {
			throw new NotExpectedAction('Les relevés de prix de ce groupe sont désactivés');
		}

		$eCollect = \quotation\CollectLib::getByIdForCommunity($data->eStructure, POST('collect', 'int'));

		if($eCollect->empty()) {
			throw new NotExpectedAction('Collect not in community');
		}

		\quotation\CollectLib::fillPublished($eCollect);

		$eCollect->validate('acceptSendReport');

		\quotation\CommunityLib::sendReport($data->eStructure, $eCollect);

		throw new ReloadAction('quotation', 'Collect::reportSent');

	})
	->write('doUpdateSettings', function($data) {

		$data->eStructure->validate('canManage');

		if($data->quotationEnabled === FALSE) {
			throw new NotExpectedAction('Les relevés de prix de ce groupe sont désactivés');
		}

		\quotation\CommunityLib::updateSettings($data->eStructure, $_POST);

		throw new ReloadAction('quotation', 'Community::updated');

	})
	->write('doCreateQuotation', function($data) {

		$data->eStructure->validate('canManage');

		if($data->quotationEnabled === FALSE) {
			throw new NotExpectedAction('Les relevés de prix de ce groupe sont désactivés');
		}

		\quotation\CommunityLib::createQuotation($data->eStructure, $_POST);

		throw new ReloadAction('quotation', 'Community::quotationCreated');

	})
	->write('doDeleteQuotation', function($data) {

		$data->eStructure->validate('canManage');

		if($data->quotationEnabled === FALSE) {
			throw new NotExpectedAction('Les relevés de prix de ce groupe sont désactivés');
		}

		$eQuotation = \quotation\Quotation::model()
			->select(['id', 'community'])
			->whereId(POST('quotation', 'int'))
			->get();

		if($eQuotation->empty()) {
			throw new NotExpectedAction('Cotation introuvable');
		}

		\quotation\CommunityLib::deleteQuotation($data->eStructure, $eQuotation);

		throw new ReloadAction('quotation', 'Community::quotationDeleted');

	})
	->write('doCreateSector', function($data) {

		$data->eStructure->validate('canManage');

		if($data->quotationEnabled === FALSE) {
			throw new NotExpectedAction('Les relevés de prix de ce groupe sont désactivés');
		}

		\quotation\SectorLib::createByCommunity($data->eStructure, $_POST);

		throw new ReloadAction('quotation', 'Sector::created');

	})
	->write('doDeleteSector', function($data) {

		$data->eStructure->validate('canManage');

		if($data->quotationEnabled === FALSE) {
			throw new NotExpectedAction('Les relevés de prix de ce groupe sont désactivés');
		}

		$eSector = \quotation\SectorLib::getById(POST('sector', 'int'));

		if($eSector->empty()) {
			throw new NotExpectedAction('Filière introuvable');
		}

		\quotation\SectorLib::deleteByCommunity($data->eStructure, $eSector);

		throw new ReloadAction('quotation', 'Sector::deleted');

	})
	->write('doDisableSector', function($data) {

		$data->eStructure->validate('canManage');

		if($data->quotationEnabled === FALSE) {
			throw new NotExpectedAction('Les relevés de prix de ce groupe sont désactivés');
		}

		$eSector = \quotation\SectorLib::getById(POST('sector', 'int'));

		if($eSector->empty()) {
			throw new NotExpectedAction('Filière introuvable');
		}

		\quotation\SectorLib::disable($data->eStructure, $eSector);

		throw new ReloadAction('quotation', 'Sector::disabled');

	})
	->write('doEnableSector', function($data) {

		$data->eStructure->validate('canManage');

		if($data->quotationEnabled === FALSE) {
			throw new NotExpectedAction('Les relevés de prix de ce groupe sont désactivés');
		}

		$eSector = \quotation\SectorLib::getById(POST('sector', 'int'));

		if($eSector->empty()) {
			throw new NotExpectedAction('Filière introuvable');
		}

		\quotation\SectorLib::enable($data->eStructure, $eSector);

		throw new ReloadAction('quotation', 'Sector::enabled');

	})
	->write('doRemind', function($data) {

		$data->eStructure->validate('canManage');

		if($data->quotationEnabled === FALSE) {
			throw new NotExpectedAction('Les relevés de prix de ce groupe sont désactivés');
		}

		$eCollect = \quotation\CollectLib::getByIdForCommunity($data->eStructure, POST('collect', 'int'));

		if($eCollect->empty()) {
			throw new NotExpectedAction('Collect not in community');
		}

		$eCollect->validate('acceptRemind');

		\quotation\CommunityLib::remindQuotation($data->eStructure, $eCollect);

		throw new ReloadAction('quotation', 'Community::reminded');

	})
	->write('doInvite', function($data) {

		$data->eStructure->validate('canManage');

		if($data->quotationEnabled === FALSE) {
			throw new NotExpectedAction('Les relevés de prix de ce groupe sont désactivés');
		}

		$eCollect = \quotation\CollectLib::getByIdForCommunity($data->eStructure, POST('collect', 'int'));

		if($eCollect->empty()) {
			throw new NotExpectedAction('Collect not in community');
		}

		$eCollect->validate('acceptInvite');

		$cInvitation = \quotation\InvitationLib::inviteCommunity($data->eStructure, POST('emails', 'string', ''), $eCollect);

		throw new ReloadAction('quotation', 'Invitation::sentCommunity', ['count' => $cInvitation->count()]);

	})
	->write('doWrite', function($data) use($prepareMessage) {

		$prepareMessage($data, POST('collect', 'int'));

		$fw = new FailWatch();

		$eCustomize = \quotation\CommunityMailLib::getMessageCustomize($data->eStructure);
		$eCustomize->build(\mail\CustomizeLib::getPropertiesCreate(), $_POST, new \PropertyList('create'));

		$fw->validate();

		\quotation\CommunityMailLib::sendMessage($data->eStructure, $data->eCollect, $eCustomize, $data->recipients);

		throw new ReloadAction('quotation', 'CommunityMail::messageSent', ['count' => count($data->recipients)]);

	})
	// L'e-mail de test part à qui le demande, jamais à une adresse postée.
	->write('doTestMail', function($data) {

		$data->eStructure->validate('canManage');

		if($data->quotationEnabled === FALSE) {
			throw new NotExpectedAction('Les relevés de prix de ce groupe sont désactivés');
		}

		$type = POST('type');

		if(in_array($type, \quotation\CommunityMail::CUSTOMIZE_TYPES, TRUE) === FALSE) {
			throw new NotExpectedAction('Invalid type');
		}

		// Sans collecte, depuis l'onglet E-mails, le test part sur la collecte d'exemple de l'onglet.
		if(post_exists('collect')) {

			$eCollect = \quotation\CollectLib::getByIdForCommunity($data->eStructure, POST('collect', 'int'));

			if($eCollect->empty()) {
				throw new NotExpectedAction('Collect not in community');
			}

		} else {
			$eCollect = new \quotation\Collect();
		}

		$eCollect = \quotation\CommunityMailLib::getCustomizeExample($data->eStructure, $data->eCommunity, $eCollect);

		$data->email = \user\ConnectionLib::getOnline()['email'];

		\quotation\CommunityMailLib::sendTest($eCollect, $type, $data->email);

		throw new ViewAction($data);

	})
	->write('doDeleteResponse', function($data) {

		$data->eStructure->validate('canManage');

		if($data->quotationEnabled === FALSE) {
			throw new NotExpectedAction('Les relevés de prix de ce groupe sont désactivés');
		}

		$eResponse = \quotation\ResponseLib::getById(POST('response', 'int'), ['id', 'community', 'status']);

		// La réponse est relue et son groupe confronté à celui de la route : l'identifiant
		// vient du POST, et rien n'empêcherait sinon un administrateur d'écarter la
		// réponse d'un autre réseau.
		if($eResponse->empty() or $eResponse['community']['id'] !== $data->eStructure['id']) {
			throw new NotExpectedAction('Réponse étrangère au groupe');
		}

		\quotation\ResponseLib::delete($eResponse);

		throw new ReloadAction('quotation', 'Community::responseDeleted');

	})
	// Les cases se relisent sur les rangées de la section Fermes, comme pour le message
	// (`$prepareMessage`) : seules les fermes et les réponses de cette collecte de ce réseau s'excluent.
	->write('doExcludeCollect', function($data) use($prepareCollectManage) {

		$data->eStructure->validate('canManage');

		if($data->quotationEnabled === FALSE) {
			throw new NotExpectedAction('Les relevés de prix de ce groupe sont désactivés');
		}

		$data->eCollect = \quotation\CollectLib::getByIdForCommunity($data->eStructure, POST('collect', 'int'));

		if($data->eCollect->empty()) {
			throw new NotExpectedAction('Collect not in community');
		}

		$prepareCollectManage($data);

		$fw = new FailWatch();

		if($data->eCollect->isReportStarted()) {
			\quotation\Collect::fail('excludeSent');
		}

		$fw->validate();

		$data->eCollect->validate('acceptExclude');

		$keys = POST('ids', 'array');

		[$cStructure, $cResponse] = \quotation\CommunityLib::getSelected($data->cMember, $data->cResponse, $keys);

		if($cStructure->empty() and $cResponse->empty()) {

			// Une page ouverte avant l'exclusion les coche encore.
			if(\quotation\CommunityLib::isExcludedAlready($data->eCollect, $keys)) {
				\quotation\Collect::fail('excludedAlready');
				$fw->validate();
			}

			throw new NotExpectedAction('No farm');

		}

		\quotation\CollectLib::exclude($data->eCollect, $cStructure, $cResponse);

		throw new ReloadAction('quotation', 'Collect::excluded');

	})
	->read('createQuotation', function($data) {

		$data->eStructure->validate('canManage');

		if($data->quotationEnabled === FALSE) {
			throw new NotExpectedAction('Les relevés de prix de ce groupe sont désactivés');
		}

		$data->cUnit = \quotation\CommunityLib::getUnits();
		$data->cSectorEnabled = \quotation\SectorLib::getByCommunity($data->eStructure);

		if($data->cSectorEnabled->empty()) {
			throw new NotExpectedAction('No enabled sector');
		}

		// La filière que l'onglet affiche, posée d'avance dans le formulaire, avec le même repli
		// que l'onglet.
		$sector = GET('sector', 'int');

		$data->eSector = $data->cSectorEnabled->offsetExists($sector) ?
			$data->cSectorEnabled[$sector] :
			$data->cSectorEnabled->first();

		throw new \ViewAction($data);

	})
	// Les espèces que proposent le champ Espèce du panneau d'ajout et celui du panneau de modification.
	->post('queryPlant', function($data) {

		$data->eStructure->validate('canManage');

		if($data->quotationEnabled === FALSE) {
			throw new NotExpectedAction('Les relevés de prix de ce groupe sont désactivés');
		}

		$data->cPlant = \plant\PlantLib::getReferenceFromQuery(POST('query'));

		throw new \ViewAction($data);

	})
	->read('createSector', function($data) {

		$data->eStructure->validate('canManage');

		if($data->quotationEnabled === FALSE) {
			throw new NotExpectedAction('Les relevés de prix de ce groupe sont désactivés');
		}

		throw new \ViewAction($data);

	})
	->write('doUpdateExclusion', function($data) {

		$data->eStructure->validate('canManage');

		if($data->quotationEnabled === FALSE) {
			throw new NotExpectedAction('Les relevés de prix de ce groupe sont désactivés');
		}

		$eQuotation = \quotation\CommunityLib::updateExclusion($data->eStructure, $_POST, POST('active', 'bool'));

		$data->eQuotation = \quotation\CommunityLib::getCatalog($data->eStructure, $eQuotation)->first() ?? throw new NotExpectedAction('Quotation not in catalog');

		$eSector = $data->eQuotation['sector'];

		$data->sectorQuotationsActive = \quotation\SectorLib::countActiveQuotations($data->eStructure, new \Collection([$eSector['id'] => $eSector]));

		throw new \ViewAction($data);

	})
	// Le panneau « Modifier la cotation » d'une cotation de la mercuriale générale : le réseau n'y règle que
	// sa saison, enregistrée pour lui seul (`CommunityLib::updateSeason()`). Celui d'une cotation du réseau
	// est `quotation:update`, qui écrit la cotation elle-même.
	->read('updateSeason', function($data) {

		$data->eStructure->validate('canManage');

		if($data->quotationEnabled === FALSE) {
			throw new NotExpectedAction('Les relevés de prix de ce groupe sont désactivés');
		}

		$eQuotation = \quotation\CommunityQuotation::GET('quotation', 'quotation', fn() => throw new NotExpectedAction('Missing quotation'));

		$data->eQuotation = \quotation\CommunityLib::getCatalog($data->eStructure, $eQuotation)->first() ?? throw new NotExpectedAction('Quotation not in catalog');

		if($data->eQuotation['community']->notEmpty()) {
			throw new NotExpectedAction('Quotation of the community');
		}

		throw new \ViewAction($data);

	})
	->write('doUpdateSeason', function($data) {

		$data->eStructure->validate('canManage');

		if($data->quotationEnabled === FALSE) {
			throw new NotExpectedAction('Les relevés de prix de ce groupe sont désactivés');
		}

		\quotation\CommunityLib::updateSeason($data->eStructure, $_POST);

		throw new ReloadAction('quotation', 'CommunityQuotation::seasonUpdated');

	})
	// Les gestes de la barre de l'onglet Cotations, sous le droit de leurs gestes d'une ligne. Les cases se
	// relisent dans le catalogue du réseau (`CommunityLib::getCatalogSelection()`).
	->read('updateSeasonCollection', function($data) {

		$data->eStructure->validate('canManage');

		if($data->quotationEnabled === FALSE) {
			throw new NotExpectedAction('Les relevés de prix de ce groupe sont désactivés');
		}

		$data->cQuotation = \quotation\CommunityLib::getCatalogSelection($data->eStructure, GET('ids', 'array'));
		$data->seasonMonths = \quotation\CommunityLib::getSeasonShared($data->cQuotation);

		throw new \ViewAction($data);

	})
	->write('doUpdateSeasonCollection', function($data) {

		$data->eStructure->validate('canManage');

		if($data->quotationEnabled === FALSE) {
			throw new NotExpectedAction('Les relevés de prix de ce groupe sont désactivés');
		}

		$cQuotation = \quotation\CommunityLib::getCatalogSelection($data->eStructure, POST('ids', 'array'));

		\quotation\CommunityLib::updateSeasonCollection($data->eStructure, $cQuotation, $_POST);

		throw new ReloadAction('quotation', 'CommunityQuotation::seasonUpdatedCollection');

	})
	->write('doDeleteQuotationCollection', function($data) {

		$data->eStructure->validate('canManage');

		if($data->quotationEnabled === FALSE) {
			throw new NotExpectedAction('Les relevés de prix de ce groupe sont désactivés');
		}

		$cQuotation = \quotation\CommunityLib::getCatalogSelection($data->eStructure, POST('ids', 'array'));

		$deleted = \quotation\CommunityLib::deleteQuotationCollection($data->eStructure, $cQuotation);

		throw new ReloadAction('quotation', 'Community::quotationDeletedCollection', ['count' => $deleted]);

	})
	->read('openCollect', function($data) {

		$data->eStructure->validate('canManage');

		if($data->quotationEnabled === FALSE) {
			throw new NotExpectedAction('Les relevés de prix de ce groupe sont désactivés');
		}

		// La collecte qu'on reprend, quand la roue d'une ligne terminée ouvre ce panneau.
		$data->eCollectFrom = \quotation\CollectLib::getByIdForCommunity($data->eStructure, GET('from', '?int'));

		$data->cSection = \structure\SectionLib::getByStructure($data->eStructure);
		$data->departments = \quotation\CollectLib::getScopeDepartments($data->eCommunity, $data->eCollectFrom);
		$data->cSector = \quotation\SectorLib::getByCommunity($data->eStructure);

		$data->restricted = ($data->eCollectFrom->notEmpty() and ($data->eCollectFrom['cSection']->notEmpty() or $data->eCollectFrom['departments'] !== []));

		throw new \ViewAction($data);

	})
	->read('updateCollect', function($data) {

		$data->eStructure->validate('canManage');

		if($data->quotationEnabled === FALSE) {
			throw new NotExpectedAction('Les relevés de prix de ce groupe sont désactivés');
		}

		$data->eCollect = \quotation\CollectLib::getByIdForCommunity($data->eStructure, GET('collect', 'int'));

		if($data->eCollect->empty()) {
			throw new NotExpectedAction('Collect not in community');
		}

		$data->eCollect->validate('acceptUpdate');

		throw new \ViewAction($data);

	})
	->write('doUpdateCollect', function($data) {

		$data->eStructure->validate('canManage');

		if($data->quotationEnabled === FALSE) {
			throw new NotExpectedAction('Les relevés de prix de ce groupe sont désactivés');
		}

		$eCollect = \quotation\CollectLib::getByIdForCommunity($data->eStructure, POST('collect', 'int'));

		if($eCollect->empty()) {
			throw new NotExpectedAction('Collect not in community');
		}

		$eCollect->validate('acceptUpdate');

		$fw = new FailWatch();

		$eCollect->build(\quotation\CollectLib::getPropertiesUpdate(), $_POST);

		$fw->validate();

		\quotation\CollectLib::update($eCollect, \quotation\CollectLib::getPropertiesUpdate());

		throw new ReloadAction('quotation', 'Collect::updated');

	})
	->write('doCloseCollect', function($data) {

		$data->eStructure->validate('canManage');

		if($data->quotationEnabled === FALSE) {
			throw new NotExpectedAction('Les relevés de prix de ce groupe sont désactivés');
		}

		$eCollect = \quotation\CollectLib::getByIdForCommunity($data->eStructure, POST('collect', 'int'));

		if($eCollect->empty()) {
			throw new NotExpectedAction('Collect not in community');
		}

		$eCollect->validate('acceptClose');

		\quotation\CollectLib::close($eCollect);

		throw new ReloadAction('quotation', 'Collect::closed');

	})
	->read('deleteCollect', function($data) {

		$data->eStructure->validate('canManage');

		if($data->quotationEnabled === FALSE) {
			throw new NotExpectedAction('Les relevés de prix de ce groupe sont désactivés');
		}

		$data->eCollect = \quotation\CollectLib::getByIdForCommunity($data->eStructure, GET('collect', 'int'));

		if($data->eCollect->empty()) {
			throw new NotExpectedAction('Collect not in community');
		}

		$data->eCollect->validate('acceptDelete');

		throw new \ViewAction($data);

	})
	->write('doDeleteCollect', function($data) {

		$data->eStructure->validate('canManage');

		if($data->quotationEnabled === FALSE) {
			throw new NotExpectedAction('Les relevés de prix de ce groupe sont désactivés');
		}

		$eCollect = \quotation\CollectLib::getByIdForCommunity($data->eStructure, POST('collect', 'int'));

		if($eCollect->empty()) {
			throw new NotExpectedAction('Collect not in community');
		}

		$eCollect->validate('acceptDelete');

		\quotation\CollectLib::delete($eCollect);

		throw new RedirectAction(\quotation\CommunityUi::url($data->eStructure).'?success=quotation\\Collect::deleted');

	})
	->write('doOpenCollect', function($data) {

		$data->eStructure->validate('canManage');

		if($data->quotationEnabled === FALSE) {
			throw new NotExpectedAction('Les relevés de prix de ce groupe sont désactivés');
		}

		\quotation\CollectLib::open($data->eStructure, $_POST);

		throw new ReloadAction('quotation', 'Collect::opened');

	})
	->write('doRequestCollect', function($data) {

		$data->eStructure->validate('canManage');

		if($data->quotationEnabled === FALSE) {
			throw new NotExpectedAction('Les relevés de prix de ce groupe sont désactivés');
		}

		$eCollect = \quotation\CollectLib::getByIdForCommunity($data->eStructure, POST('collect', 'int'));

		if($eCollect->empty()) {
			throw new NotExpectedAction('Collect not in community');
		}

		$eCollect->validate('acceptRequest');

		\quotation\CollectLib::request($data->eStructure, $eCollect);

		throw new ReloadAction('quotation', 'Collect::requested');

	});
?>
