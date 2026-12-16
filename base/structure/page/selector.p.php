<?php
/**
 * La liste du sélecteur de structure, chargée à l'ouverture plutôt que rendue avec chaque page :
 * un compte de cent structures pesait sur toutes les pages qu'il ouvrait, pour une liste ouverte rarement.
 *
 * Tout ce qu'elle montre est déjà en mémoire : `Page.l.php` charge les structures du compte, et
 * `MemberLib::getOnline()` ses adhésions, avec le favori et la date de la dernière visite. Aucune requête de plus, et
 * aucune base de structure ouverte, d'où une page simple plutôt que `StructurePage`, dont `load()` lirait
 * la structure une seconde fois.
 */
new Page(function($data) {

		\user\ConnectionLib::checkLogged();

	})
	->get('index', function($data) {

		$structureId = GET('structure', 'int');

		$data->eStructure = new \structure\Structure();

		// La structure ouverte se cherche parmi celles du compte, sur les deux niveaux de la collection
		// (type, puis id) : un identifiant posté hors du compte ne désigne rien ici.
		foreach($data->ccStructureUser as $cStructure) {

			if($cStructure->offsetExists($structureId)) {
				$data->eStructure = $cStructure[$structureId];
			}

		}

		if($data->eStructure->empty()) {
			throw new NotExpectedAction('Structure '.$structureId.' outside the account');
		}

		// Les univers que le gabarit peut tenir pour courants, et eux seuls : la section choisit l'adresse
		// de chaque entrée.
		$section = GET('section');

		if($section === '') {
			$section = NULL;
		} else if(in_array($section, \dashboard\DashboardSetting::SECTIONS, TRUE) === FALSE) {
			throw new NotExpectedAction('Section '.$section);
		}

		// Une structure sans univers ouvert à ce compte n'a pas d'adresse : elle ne s'affiche pas, et ne
		// compte pas dans les nombres des replis.
		$data->cStructureOwn = new \Collection();
		$data->cStructureCommunity = new \Collection();

		// Les mêmes, rangées par type comme `ccStructureUser`, d'où les favorites se prennent dans l'ordre
		// de l'accueil.
		$ccStructureMenu = new \Collection()->setDepth(2);

		foreach($data->ccStructureUser as $type => $cStructure) {

			foreach($cStructure as $eStructure) {

				$url = \structure\StructureUi::getMenuUrl($eStructure, $section);

				if($url === NULL) {
					continue;
				}

				$eStructure['menuUrl'] = $url;

				if($ccStructureMenu->offsetExists($type) === FALSE) {
					$ccStructureMenu[$type] = new \Collection();
				}

				$ccStructureMenu[$type][$eStructure['id']] = $eStructure;

				if($eStructure->isCommunity()) {
					$data->cStructureCommunity[$eStructure['id']] = $eStructure;
				} else {
					$data->cStructureOwn[$eStructure['id']] = $eStructure;
				}

			}

		}

		// Le lien vers l'accueil du compte ne s'offre qu'à qui a plusieurs structures (décidé le
		// 2026-10-15), comptées comme les replis : une structure sans adresse ne compte pas.
		$data->home = ($data->cStructureOwn->count() + $data->cStructureCommunity->count() > 1);
		$data->community = \main\ForumLib::isOpen(\user\ConnectionLib::getOnline());
		// Ouverte depuis la communauté, la liste y marque la communauté (`SelectorUi::get()`).
		$data->fromCommunity = ($data->community and GET('communaute') === '1');

		$data->search = ($data->nStructureUser > \structure\SelectorUi::SEARCH);

		if($data->search) {

			// Les favorites d'abord, puis les récentes dans ce qu'il reste de place.
			$data->cStructureFavorite = \structure\MemberLib::getFavorite($data->eStructure, $ccStructureMenu, \structure\SelectorUi::TOP);
			$data->cStructureRecent = \structure\MemberLib::getRecent($data->eStructure, $ccStructureMenu, \structure\SelectorUi::TOP - $data->cStructureFavorite->count());

		} else {
			$data->cStructureFavorite = new \Collection();
			$data->cStructureRecent = new \Collection();
		}

		throw new ViewAction($data);

	});
?>
