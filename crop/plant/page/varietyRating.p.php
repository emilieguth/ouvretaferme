<?php
/**
 * Ce que le tiroir d'une variété demande, qu'on vienne de l'ouvrir ou d'y écrire.
 *
 * Six requêtes par variété — les notes, les critères, ceux de la communauté, les
 * tags, et deux pour le relevé d'usage. La liste porte plusieurs centaines de
 * lignes : les préparer toutes reviendrait à en payer un millier pour la seule
 * variété qu'on ouvre.
 */
$prepareDrawer = function(\stdClass $data): void {

	$eVariety = $data->e;

	$eVariety['usage'] = \plant\VarietyLib::getUsageByVariety($data->eStructure, $eVariety);
	$eVariety['cVarietyRating'] = \plant\VarietyRatingLib::getByVariety($data->eStructure, $eVariety);

	$data->cPlantCriterion = \reference\PlantCriterionLib::getByPlant($eVariety['plant']);

	// Les critères de la communauté complètent les siens sans les remplacer : ils
	// sont le seul socle partagé entre deux structures, donc la seule matière que
	// la page de résultats pourra moyenner.
	$data->cPlantCriterionCompletion = \reference\PlantCriterionLib::getCompletion(
		$eVariety['plant'],
		$data->cPlantCriterion,
		\plant\PlantSetting::PLANT_CRITERIA_RATING_MAX
	);

	// Les tags proposés sont ceux que la plante accepte : le vocabulaire est commun,
	// mais toutes ses entrées ne décrivent pas toutes les plantes.
	$data->cPlantTag = \reference\PlantTagLib::getByPlant($eVariety['plant']);

	\plant\VarietyRatingLib::applyDefaultTags($eVariety, $data->cPlantTag);

};

/*
 * Deux adresses pour un seul écran : la notation est ce qu'on vient faire ici, et
 * c'est donc elle que sert la racine de la section, celle que porte le menu.
 * /voter reste l'adresse explicite, celle que la frise donne à l'étape.
 */
new \structure\StructurePage()
	->applyElement(fn($data, \structure\Structure $e) => \structure\StructureLib::connectDatabase($e, migrate: $e->canRead()))
	->read(['/ferme/{id}/varietes', '/ferme/{id}/varietes/voter'], function($data) {

		\user\ConnectionLib::checkLogged();

		$data->eStructure = $data->e->validate('assertIntelligenceVegetable');

		$data->votes = \plant\VarietyLib::countVotes();

		// Noter, c'est partager : sans consentement, l'écran n'a que le formulaire de
		// consentement à montrer, et la liste n'a pas lieu d'être interrogée.
		$data->cPlant = new \Collection();

		// Filtrer sur une espèce ne fait que réduire la liste : tout le reste de
		// l'écran, tiroir compris, fonctionne à l'identique.
		$data->ePlantSelected = new \plant\Plant();

		if($data->eStructure['consentData']) {

			$data->cPlant = \plant\VarietyRatingLib::getByStructure($data->e);

			if(get_exists('plant')) {

				$plantId = GET('plant', 'int');

				if($data->cPlant->offsetExists($plantId)) {
					$data->ePlantSelected = $data->cPlant[$plantId];
				}

			}

		}

		throw new \ViewAction($data);

	});

new \plant\VarietyPage(fn($data) => \structure\StructureLib::load($data))
	->read('drawer', function($data) use($prepareDrawer) {

		$prepareDrawer($data);

		throw new \ViewAction($data);

	})

	/*
	 * Retirer son avis : la note globale, le commentaire et les notes par critère.
	 *
	 * Les mots-clés et le poids de mille graines restent : ils décrivent la variété,
	 * ils ne disent pas ce qu'on en pense.
	 *
	 * Le lien poste les trois champs vides plutôt que de les remettre à NULL ici :
	 * la remise à zéro emprunte ainsi le même build() que l'enregistrement, et les
	 * deux chemins ne peuvent pas diverger.
	 *
	 * Il reste hors de la garde des écritures : une structure qui ne cultive plus de
	 * légumes garde le droit de sortir son avis des moyennes.
	 */
	->doUpdateProperties('doDeleteRating', ['ratingOverall', 'ratingComment', 'ratingList'], function($data) {

		\plant\VarietyLib::updateRatingStatus($data->e, \plant\Variety::WAITING);

		throw new \ViewAction($data);

	});

/*
 * Une note entre dans les moyennes de la communauté, qui ne parlent que de légumes :
 * la garde de l'écran vaut aussi pour l'adresse de ce qui en ajoute. Elle lit le type
 * et les productions de la structure, chargée en entier à l'ouverture de sa base.
 */
new \plant\VarietyPage(fn($data) => \structure\StructureLib::load($data))
	->applyElement(function($data, \plant\Variety $e) {
		$data->eStructure->validate('assertIntelligenceVegetable');
	})

	/*
	 * La note globale donnée depuis la ligne repliée.
	 *
	 * Au pointeur, elle ouvre le tiroir dans la foulée, la valeur déjà posée : c'est
	 * le même champ que celui du tiroir, atteint par un geste plus court. Au clavier,
	 * la flèche passe d'une note à l'autre et la note s'écrit seule : le tiroir
	 * ouvert prendrait la place des étoiles, et le focus avec elles.
	 */
	->doUpdateProperties('doRateOverall', ['ratingOverall'], function($data) use($prepareDrawer) {

		\plant\VarietyLib::updateRatingStatus($data->e, \plant\Variety::RATED);

		// Rien à rendre au clavier : le radio coché affiche déjà la note.
		if(POST('withDrawer', 'bool', FALSE) === FALSE) {
			throw new \VoidAction();
		}

		$prepareDrawer($data);

		throw new \ViewAction($data);

	})

	/*
	 * Le drapeau se pose ici et non par build() : il n'est pas une saisie mais la
	 * conséquence de l'enregistrement, et le client n'a pas à décider qu'il s'est
	 * prononcé.
	 */
	->doUpdateProperties('doRate', ['tags', 'ratingOverall', 'ratingComment', 'ratingList', 'weightSeed1000'], function($data) {

		\plant\VarietyLib::updateRatingStatus($data->e, \plant\Variety::RATED);

		throw new \ViewAction($data);

	})

	/*
	 * Ignorer une variété : elle sort de la liste et n'y revient pas.
	 *
	 * Le statut est posté plutôt qu'écrit ici, comme la remise à zéro d'un avis :
	 * build() le valide contre l'énumération du schéma, et l'API empruntera le même
	 * chemin le jour où elle ouvrira cette action.
	 */
	->doUpdateProperties('doSkip', ['ratingStatus'], fn($data) => throw new \ViewAction($data));

/*
 * L'évaluation qui suit la clôture d'une série : une note globale par variété, et ses critères quand on les a
 * ouverts, postés d'un coup. Une variété sans étoile n'écrit rien, elle reviendra à la prochaine clôture qui la porte.
 *
 * Sans accord au partage, l'interrupteur du panneau le donne avec les notes, par le même build() et le même Lib que
 * les paramètres : il ne le retire jamais, ce geste reste aux paramètres. L'accord vit dans la base commune et les
 * notes dans celle de la structure, qu'aucune transaction ne couvre ensemble : tout se valide avant la première
 * écriture.
 */
new Page(fn($data) => \structure\StructureLib::load($data))
	->post('doRateCollection', function($data) {

		$data->eStructure->validate('assertIntelligenceVegetable');

		$cVariety = \plant\VarietyLib::getByIds(POST('ids', 'array'))
			->validate('canWrite')
			->validateProperty('structure', $data->eStructure);

		$fw = new \FailWatch();

		$consent = ($data->eStructure['consentData'] !== TRUE and POST('consentData', 'bool'));

		if($consent) {
			$data->eStructure->validate('canUpdate', 'acceptUpdate');
			$data->eStructure->build(['consentData'], $_POST, new \PropertyList('legal'));
		}

		// Une étoile non posée n'est pas une note : la ligne ne passe pas par build(), qui refuserait la valeur vide
		$ratings = POST('ratingOverall', 'array', []);

		$cVarietyRated = $cVariety->find(fn(\plant\Variety $eVariety) => ($ratings[$eVariety['id']] ?? '') !== '');

		// Les critères ne partent que d'une variété ouverte (`ratingList[<variété>]`) : ils remplacent alors les siens,
		// comme à l'enregistrement du tiroir, et une variété qu'on ne fait que noter garde ceux qu'elle avait
		$opened = POST('ratingList', 'array', []);
		$propertiesByVariety = [];

		foreach($cVarietyRated as $eVariety) {

			$eVariety['plant']->validate('acceptRating');

			$propertiesByVariety[$eVariety['id']] = array_key_exists($eVariety['id'], $opened) ? ['ratingOverall', 'ratingList'] : ['ratingOverall'];
			$eVariety->buildIndex($propertiesByVariety[$eVariety['id']], $_POST, $eVariety['id']);

		}

		$fw->validate();

		// Une note rejoint les moyennes de la communauté : sans accord, le serveur la refuse, le grisé du panneau ne
		// protégeant que l'écran
		if($cVarietyRated->notEmpty() and $data->eStructure['consentData'] !== TRUE) {
			throw new \NotAllowedAction('Rating without consent');
		}

		if($consent) {
			\structure\StructureLib::update($data->eStructure, ['consentData']);
		}

		\plant\Variety::model()->beginTransaction();

			foreach($cVarietyRated as $eVariety) {
				\plant\VarietyLib::update($eVariety, $propertiesByVariety[$eVariety['id']]);
				\plant\VarietyLib::updateRatingStatus($eVariety, \plant\Variety::RATED);
			}

		\plant\Variety::model()->commit();

		if($cVarietyRated->empty()) {
			throw new \ReloadAction();
		}

		throw new \ReloadAction('plant', 'Variety::ratedCollection');

	});
?>
