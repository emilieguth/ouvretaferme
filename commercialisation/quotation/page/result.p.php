<?php
new \structure\StructurePage()
	->read('/ferme/{id}/releves-de-prix/resultats', function($data) {

		\structure\StructureLib::load($data, parameterName: 'id');

		// L'entrée de menu ne protège rien : l'URL se tape. load() ne vérifie que
		// canRead, les relevés de prix sont réservés aux gestionnaires comme leur entrée de
		// menu et ses actions. Elle ne cote que du végétal, une structure qui n'en
		// déclare pas n'a rien à y lire.
		$data->eStructure->validate('canManage', 'acceptQuotation');

		// Après le contrôle d'accès, jamais avant : mémoriser la vue d'une structure
		// qu'on n'a pas le droit de lire l'inscrirait quand même. Elle vivait dans la
		// vue, qui écrivait donc en base — un des deux seuls setView() du dépôt à le
		// faire depuis un .v.php.
		\structure\MemberLib::setView('viewQuotation', $data->eStructure, \structure\Member::ALL);

		$data->dates = [];
		$data->date = \quotation\ReferenceLib::getCurrentDate();
		$data->cQuotation = new \Collection();
		$data->respondents = 0;
		$data->contributor = FALSE;
		$data->listed = 0;
		$data->norm = NULL;
		$data->plants = [];
		$data->identity = [];
		$data->counts = ['all' => 0, 'mine' => 0];
		$data->offSeason = 0;
		$data->summary = ['comparables' => 0, 'average' => NULL, 'above' => 0, 'below' => 0];
		$data->podiums = ['expensive' => new \Collection(), 'cheap' => new \Collection()];
		$data->positions = NULL;
		$data->baseRespondents = 0;

		// Les deux zones de la ferme : son pays porte la colonne de prix principale, sa
		// région la seconde. Elles ne se choisissent plus — un prix de Bretagne ne dit
		// rien à qui vend en Auvergne — et le paramètre `area` de l'URL n'a plus cours.
		$data->areas = \quotation\ResultLib::getStructureAreas($data->eStructure);

		// La zone est imposée sur la liste — deux colonnes, pays et région, il n'y a
		// rien à choisir — mais libre sur la fiche d'une cotation, où la courbe et la
		// dispersion portent sur une seule zone et où le jeton la choisit.
		$data->filters = \quotation\ResultLib::getFilters(
			$_GET,
			\quotation\ResultLib::getStructureOrganic($data->eStructure),
			get_exists('quotation') ? NULL : $data->areas['country']
		) + ['contributor' => TRUE];

		// La colonne régionale s'ouvre sur la région de la ferme, mais se change : un
		// producteur qui livre à cheval sur deux régions, ou qui se demande ce qui se
		// pratique à côté, n'a pas à changer d'écran pour le voir. Une valeur inconnue
		// retombe sur sa région plutôt que de vider la colonne.
		// La région paramétrée passe avant celle du code postal, et l'URL avant les deux :
		// toutes trois traversent la même validation, une valeur inconnue retombant sur
		// la région déduite plutôt que de vider la colonne.
		$data->filters['region'] = \quotation\ResultLib::getRegion(
			GET('region', '?string') ?? $data->eStructure->getView('viewQuotationRegion'),
			$data->areas['region']
		);

		// Le chevron de la colonne régionale règle la même chose que le panneau de
		// paramétrage : ce qu'il choisit se retient, sinon le producteur reprend le
		// menu à chaque visite pour retrouver la région qu'il vient de désigner.
		if(get_exists('region')) {
			\structure\MemberLib::setView('viewQuotationRegion', $data->eStructure, $data->filters['region']);
		}

		$data->filters['level'] = GET('level', [\structure\Member::COUNTRY, \structure\Member::REGION], $data->eStructure->getView('viewQuotationLevel'));

		if($data->filters['region'] === NULL) {
			$data->filters['level'] = \structure\Member::COUNTRY;
		}

		// Le tri passe par Search : paramètre d'URL validé, sans JS, et linkSort()
		// conserve les filtres en place puisqu'il repart de la requête courante.
		$data->search = new \Search([], GET('sort', 'string', ''));

		$data->regions = \quotation\QuotationSetting::hasRegionComparison($data->eUserOnline);

		// Les référentiels suivis par la structure. Le filtre ne propose qu'eux : les
		// autres n'ont aucune ligne à rendre, et les offrir promet une page vide.
		$data->sectors = \quotation\SuggestionLib::getSectors($data->eStructure);
		$data->cSector = \quotation\SectorLib::getByCommunity();

		// Même barrière qu'à la saisie : sans consentement au partage, rien à lire.
		if(\quotation\SuggestionLib::isCovered($data->eStructure) and $data->eStructure['consentData']) {

			// ⚠️ L'arrêté **réellement posé**, et non getCurrentDate() qui rend une date
			// théorique — aujourd'hui moins le délai — qui n'existe pas si un cron a
			// manqué. Tant que les dates étaient lues en base, le repli plus bas
			// corrigeait cet écart ; maintenant qu'elles sont calculées, la date
			// théorique passerait le contrôle et la page lirait un jour vide.
			$data->date = \quotation\ReferenceLib::getLastDate();

			$data->contributor = \quotation\SubmissionLib::isContributor($data->eStructure);
			$data->identity = \quotation\SuggestionLib::getIdentity($data->eStructure);

			// Le détail par région fait partie de ce que la réciprocité rend : qui ne
			// transmet pas ses prix lit la médiane nationale, ouverte à tous, et rien de
			// plus. La colonne disparaît d'elle-même quand la région est NULL.
			if($data->contributor === FALSE) {
				$data->filters['region'] = NULL;
			}

			$data->cQuotation = \quotation\ResultLib::getByDate(
				$data->date,
				$data->filters,
				$data->contributor ? \quotation\ResultLib::getOwnQuotations($data->eStructure, \Clock::date()) : []
			);

			if($data->contributor) {
				\quotation\ResultLib::addOwnPrices($data->cQuotation, $data->eStructure, \Clock::date());
			}

			// Le prix de la région, seconde colonne du tableau : il se lit à côté de celui
			// du pays, jamais à sa place.
			\quotation\ResultLib::addRegionPrices($data->cQuotation, $data->filters['region'], $data->date, $data->filters);

			if(
				$data->filters['level'] === \structure\Member::REGION and
				\quotation\ResultLib::hasPublishedRegion($data->cQuotation, ($data->filters['type'] === \quotation\Reference::PRO) ? 'Pro' : 'Private') === FALSE
			) {
				$data->filters['level'] = \structure\Member::COUNTRY;
			}

			if(get_exists('level')) {
				\structure\MemberLib::setView('viewQuotationLevel', $data->eStructure, GET('level', [\structure\Member::COUNTRY, \structure\Member::REGION], \structure\Member::COUNTRY));
			}

			\quotation\ResultLib::addDeviations($data->cQuotation, $data->filters);

			\quotation\ResultLib::addEvolution($data->cQuotation, $data->date, $data->filters, $data->filters['days']);
			\quotation\ResultLib::addTableData($data->cQuotation, $data->date);

			$data->offSeason = \quotation\SynthesisLib::countOffSeason($data->cQuotation->count());

			$data->counts = \quotation\SynthesisLib::getPerimeterCounts($data->cQuotation, $data->filters);

			if($data->filters['mine'] and $data->contributor) {

				$data->summary = \quotation\SynthesisLib::getResponseSummary($data->cQuotation);
				$data->podiums = \quotation\SynthesisLib::getPodiums($data->cQuotation, 5);
				$channel = ($data->filters['type'] === \quotation\Reference::PRO) ? 'Pro' : 'Private';

				$published = [];

				foreach($data->cQuotation as $eQuotation) {

					if(($eQuotation['result'.$channel] ?? NULL) !== NULL) {
						$published[] = $eQuotation['id'];
					}

				}

				$data->positions = \quotation\SynthesisLib::getPositions($data->eStructure, $data->date, $data->filters, $published);
				// L'effectif de la base à laquelle le bloc se compare, sans la liste des
				// cotations affichées : ce n'est pas « combien de fermes derrière ce tableau »
				// mais « combien de fermes derrière cette zone », qui est ce qui décide si la
				// comparaison tient. Une recherche à deux lignes ne doit pas déclencher
				// l'alerte d'échantillon réduit.
				$data->baseRespondents = \quotation\ResultLib::getRespondents($data->date, [
					'area' => ($data->filters['level'] === \structure\Member::REGION) ? $data->filters['region'] : $data->filters['area'],
					'organic' => $data->filters['organic'],
					'type' => $data->filters['type'],
				]);

			}

			// Toujours cherché : les replis s'ouvrent dans le navigateur, sans revenir ici.
			\quotation\ResultLib::addLastPublished($data->cQuotation, $data->filters, $data->date);

			$data->filters['contributor'] = $data->contributor;
			$data->norm = \quotation\ResultLib::getConfidenceNorm($data->cQuotation, $data->filters['type']);
			$data->cQuotation = \quotation\ResultLib::sortQuotations($data->cQuotation, $data->search, $data->filters['type']);

			// « Mes cotations » n'a de sens qu'après addOwnPrices(), et n'en a aucun pour
			// qui ne déclare pas : le filtre est neutralisé plutôt que de rendre une page
			// vide qu'on ne saurait pas expliquer.
			$data->filters['mine'] = ($data->filters['mine'] and $data->contributor);

			$data->listed = $data->cQuotation->count();

			// Les espèces proposées par l'omnibox, relevées **avant** la recherche :
			// après, taper « au » ne proposerait plus que ce que « au » a déjà retenu.
			// Le fqn suit le nom : c'est lui qui désigne la vignette de l'espèce dans le
			// sprite, et une espèce propre à une structure n'en a pas.
			$plants = [];

			foreach($data->cQuotation as $eQuotation) {
				if($eQuotation['plant']->notEmpty()) {
					$plants[$eQuotation['plant']['name']] = $eQuotation['plant']['fqn'];
				}
			}

			ksort($plants);

			$data->plants = $plants;

			// La recherche n'est pas offerte à qui ne transmet pas ses prix : le champ
			// disparaît de la barre, et le paramètre est ignoré ici — il se tape et se
			// partage.
			$data->cQuotation = \quotation\ResultLib::searchQuotations(
				$data->cQuotation,
				$data->contributor ? $data->filters['search'] : '',
				$data->filters['mine'],
				$data->filters['type']
			);

			// Compté sur les cotations qui restent, et donc après la recherche : le
			// nombre de producteurs répond de ce que la page montre. Calculé avant, il
			// annonçait le panel entier sous un tableau filtré à deux lignes.
			$data->respondents = \quotation\ResultLib::getRespondents(
				$data->date,
				$data->filters,
				$data->cQuotation->getIds()
			);

		}

		// Une cotation demandée : on sert sa fiche plutôt que la liste.
		$data->eQuotation = new \quotation\Quotation();

		// La fiche d'une cotation fait partie de ce que la réciprocité rend : le lien
		// disparaît de la liste pour qui ne transmet pas ses prix, et le paramètre est
		// ignoré ici — une URL se tape, se met en favori et se partage.
		if(get_exists('quotation') and $data->contributor) {

			// Recherchée dans la collection plutôt que lue à sa clé : la cotation
			// demandée doit être publiée sur la zone et le mode affichés, et c'est
			// cette collection-là qui en fait foi.
			$data->eQuotation = $data->cQuotation->find(
				fn(\quotation\Quotation $eQuotation) => $eQuotation['id'] === GET('quotation', 'int')
			)->first() ?? new \quotation\Quotation();

		}

		// La fiche se sert sur l'élément : chaque graphique y dépose ce qu'il lui faut,
		// l'UI n'a plus qu'à rendre.
		if($data->eQuotation->exists()) {

			$eQuotation = $data->eQuotation;
			$year = (int)mb_substr($data->date, 0, 4);

			$eQuotation['previous'] = (GET('previous', 'string', '1') !== '0');
			$eQuotation['years'] = \quotation\ChartLib::getYears($eQuotation, $data->date, $data->filters);

			$eQuotation['months'] = [
				'current' => \quotation\ChartLib::getMonths($eQuotation, $year, $data->date, $data->filters, $data->date),
				'previous' => \quotation\ChartLib::getMonths($eQuotation, $year - 1, ($year - 1).'-12-31', $data->filters, $data->date),
				'year' => $year,
			];

			// La dispersion demande les déclarations une à une : elles ne sont gardées
			// que quelques jours, et sur une semaine passée il ne reste que l'agrégat.
			$eQuotation['withinRetention'] = \quotation\ReferenceLib::isWithinRetention($data->date);
			$eQuotation['bins'] = NULL;

			if($eQuotation['withinRetention']) {

				[$shareLow, $shareHigh] = \quotation\ReferenceLib::getTrimmingByArea($data->filters['area']);

				$eQuotation['bins'] = \quotation\ChartLib::getBins(
					\quotation\ReferenceLib::getDistribution(
						$eQuotation,
						$data->date,
						$data->filters['area'],
						$data->filters['type'],
						$data->filters['organic']
					),
					$shareLow,
					$shareHigh
				);

			}

			$eQuotation['modes'] = \quotation\ChartLib::getOrganic($eQuotation, $data->date, $data->filters);

			$eQuotation['regions'] = [];
			$eQuotation['country'] = NULL;

			// Le découpage régional n'existe qu'en France : servir les régions
			// françaises sous un prix belge donnerait une comparaison sans objet.
			if(\quotation\QuotationSetting::hasRegions($data->filters['area'])) {

				$eQuotation['regions'] = \quotation\ChartLib::getRegions($eQuotation, $data->date, $data->filters);
				$eQuotation['country'] = \quotation\ChartLib::getCountry($eQuotation, $data->date, $data->filters);

			}

			// L'échelle se décide ici et non au rendu : elle écarte des séries, et
			// écarter une série est une décision sur les données.
			$eQuotation['scale'] = \quotation\ChartLib::getScale(
				$eQuotation['years'],
				$eQuotation['previous']
			);

		}

		// L'accroche ne sort ici que sur la question du pays (result.v.php), et son ardoise relit un an de relevés.
		$data->reference = ($data->eStructure->isVerifiedCountry() === FALSE) ? \quotation\ResultLib::getLastReference($data->eStructure) : [];

		throw new \ViewAction($data);

	})
	/*
	 * Les suggestions de l'omnibox, cherchées au fil de la frappe.
	 *
	 * Elles sortent du même constructeur que celles de la page — `ResultUi::getSuggestions()` —
	 * et non d'une requête taillée pour l'occasion : une liste cherchée qui ne serait
	 * pas la liste affichée proposerait des cotations absentes du tableau, et personne
	 * ne saurait dire laquelle des deux a raison.
	 *
	 * D'où l'appel à `getByDate()` : la saison écarte des cotations, et cette règle-là
	 * ne se recopie pas. Ce qui suit dans la page — prix propres, région, évolution,
	 * données de tableau — n'a rien à voir avec un nom d'espèce et reste dehors.
	 */
	->post('query', function($data) {

		$data->eStructure = \structure\StructureLib::getById(POST('structure'))->validate('canManage', 'acceptQuotation');

		$data->contributor = \quotation\SubmissionLib::isContributor($data->eStructure);
		$data->sectors = \quotation\SuggestionLib::getSectors($data->eStructure);
		$data->cSector = \quotation\SectorLib::getByCommunity();

		$data->areas = \quotation\ResultLib::getStructureAreas($data->eStructure);

		$data->filters = \quotation\ResultLib::getFilters(
			$_POST,
			\quotation\ResultLib::getStructureOrganic($data->eStructure),
			$data->areas['country']
		) + ['contributor' => $data->contributor];

		$data->filters['region'] = \quotation\ResultLib::getRegion(
			POST('region', '?string') ?? $data->eStructure->getView('viewQuotationRegion'),
			$data->areas['region']
		);

		$data->filters['level'] = POST('level', [\structure\Member::COUNTRY, \structure\Member::REGION], $data->eStructure->getView('viewQuotationLevel'));

		if($data->filters['region'] === NULL) {
			$data->filters['level'] = \structure\Member::COUNTRY;
		}

		// Le dernier arrêté réellement posé, comme sur la page : la date ne vient
		// jamais du client.
		$data->date = \quotation\ReferenceLib::getLastDate();

		$data->plants = [];

		$quotationsOwned = $data->contributor ? \quotation\ResultLib::getOwnQuotations($data->eStructure, \Clock::date()) : [];

		foreach(\quotation\ResultLib::getByDate($data->date, $data->filters, $quotationsOwned) as $eQuotation) {
			if($eQuotation['plant']->notEmpty()) {
				$data->plants[$eQuotation['plant']['name']] = $eQuotation['plant']['fqn'];
			}
		}

		ksort($data->plants);

		$data->query = POST('query', '?string') ?? '';

		throw new \ViewAction($data);

	});
?>
