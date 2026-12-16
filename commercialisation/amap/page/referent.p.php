<?php
/**
 * Les référents d'un producteur : le bureau de l'AMAP désigne et retire, un geste par personne
 * (direction A, arbitrée le 16/09).
 *
 * Le panneau d'un producteur et sa complétion servent la roue du producteur, sur sa fiche et sur sa
 * ligne de la liste des producteurs. La page des référents liste les producteurs que personne ne
 * suit puis une ligne par personne (R4, lecture A retenue le 10/10), et ouvre de sa tête le panneau
 * à plusieurs producteurs, en fin de fichier.
 */
new \structure\StructurePage()
	->applyElement(fn($data, \structure\Structure $e) => \structure\StructureLib::connectDatabase($e, migrate: $e->canRead()))
	->read('/ferme/{id}/referents', function($data) {

		$data->eStructure = $data->e;
		$data->help = \amap\StartLib::hasHelp($data->eStructure);

		$data->cProducer = \amap\ProducerLib::getByAmap($data->eStructure);

		\amap\ReferentLib::fillProducers($data->eStructure, $data->cProducer);

		$data->cUserReferent = \amap\ReferentLib::groupByUser($data->cProducer);
		$data->cProducerOrphan = $data->cProducer->find(fn(\amap\Producer $eProducer) => $eProducer['cReferent']->empty());

		\amap\ContractLib::fillUnfinishedByProducers($data->cProducerOrphan);

		// Le rôle ne sert qu'au geste de l'écran vide, qui invite le premier producteur.
		$data->eRoleProducer = $data->cProducer->empty() ? \structure\RoleLib::getOne($data->eStructure, 'producer') : new \structure\Role();

		throw new AmapAction($data);

	// Le bureau seul, comme la liste des adhérents : un référent qui n'en est pas ne voit que ses
	// producteurs, et la page nomme tous les autres. `isAmap` d'abord, pour la même raison que sur
	// la liste des producteurs (`page/producer.p.php`).
	}, validate: ['isAmap', 'canManage']);

new \amap\ReferentPage()
	->getElement(fn($data) => \amap\ProducerLib::readByElement('amap\\Referent', INPUT('id', '?int')))
	->getCreateElement(function($data) {

		// La désignation appartient au producteur, jamais au formulaire : l'AMAP, le droit d'écrire et
		// la liste des désignables se déduisent tous de lui.
		$eProducer = \amap\ProducerLib::readByElement('amap\\Producer', INPUT('producer', '?int'));

		if($eProducer->empty()) {
			throw new NotExistsAction('amap\Producer #'.INPUT('producer'));
		}

		$eReferent = new \amap\Referent([
			'producer' => $eProducer
		]);

		\amap\ReferentLib::prepareCreate($eReferent);

		return $eReferent;

	})
	->create()
	->doCreate(function($data) {

		// Posé sur la page et non sur l'élément, comme au panneau à plusieurs producteurs, où un seul e-mail
		// couvre plusieurs désignations.
		$data->mailsNotified = \amap\ReferentLib::notifyCreated(new Collection([$data->e]));

		throw new ReloadAction('amap', 'Referent::created');

	})
	->doDelete(fn($data) => throw new ReloadAction('amap', 'Referent::deleted'))
	// « Tous ses producteurs », dans la roue d'une personne sur la page des référents : chaque ligne
	// passe par les droits du retrait à l'unité, et le lot ne porte qu'une personne d'une AMAP.
	->writeCollection('doDeleteCollection', function($data) {

		\amap\ReferentLib::validateCollection($data->c);

		\amap\ReferentLib::deleteCollection($data->c);

		throw new ReloadAction('amap', 'Referent::deletedCollection');

	}, validate: ['canDelete', 'acceptDelete'])
	->post('query', function($data) {

		$data->eProducer = \amap\ProducerLib::getById(POST('producer'))->validate('canWrite');

		$data->cCustomer = \amap\ReferentLib::getDesignablesByProducer($data->eProducer, POST('query'));

		throw new ViewAction($data);

	});

/**
 * Une personne chez plusieurs producteurs d'un coup, depuis la tête de la page des référents. La
 * désignation part de l'AMAP et non d'un producteur : la liste des producteurs, la complétion et le
 * droit d'écrire se lisent sur elle, puis chaque producteur posté repasse par les droits du panneau
 * d'un seul producteur.
 */
new Page(function($data) {

		$data->eStructure = \structure\StructureLib::getById(INPUT('amap'))->validate('isAmap', 'canManage');

	})
	->get('createCollection', function($data) {

		$data->cProducer = \amap\ProducerLib::getByAmap($data->eStructure);

		\amap\ReferentLib::fillProducers($data->eStructure, $data->cProducer);

		throw new ViewAction($data);

	})
	->post('queryCollection', function($data) {

		$data->cCustomer = \amap\ReferentLib::getDesignablesByAmap($data->eStructure, POST('query'));

		throw new ViewAction($data);

	})
	->post('doCreateCollection', function($data) {

		$fw = new FailWatch();

		$producers = POST('producers', 'array');

		// Une AMAP n'a pas plus de producteurs actifs que sa boutique n'en reçoit (`ProducerLib::isFull()`).
		if(count($producers) > \shop\ShopSetting::PRODUCERS_MAX) {
			throw new NotExpectedAction('Too many producers');
		}

		// `Producer` n'a pas de `structure` : la borne d'AMAP s'écrit ici, et c'est la seule qui refuse le
		// producteur d'une autre AMAP à un compte du bureau des deux.
		$cProducer = \amap\ProducerLib::getByIds($producers)->validateProperty('amap', $data->eStructure);

		$cReferent = new Collection();

		foreach($cProducer as $eProducer) {
			$cReferent[] = new \amap\Referent(['producer' => $eProducer])->validate('canCreate', 'acceptCreate');
		}

		$cReferentCreate = \amap\ReferentLib::prepareCreateCollection($data->eStructure, $cReferent, POST('user', 'int', 0));

		if($cReferentCreate->empty()) {
			\amap\Referent::fail('producers.check');
		} else {
			$cReferentCreate->first()->build(['user'], $_POST);
		}

		$fw->validate();

		\amap\ReferentLib::createCollection($cReferentCreate);

		// Posé sur la page et non sur un élément : l'e-mail couvre toutes les désignations de l'envoi.
		$data->mailsNotified = \amap\ReferentLib::notifyCreated($cReferentCreate);

		$highlight = $cReferentCreate->makeArray(fn(\amap\Referent $eReferent) => '#amap-referent-'.$eReferent['id']);

		throw new ReloadAction('amap', ($cReferentCreate->count() === 1) ? 'Referent::created' : 'Referent::createdCollection', highlight: $highlight);

	});
?>
