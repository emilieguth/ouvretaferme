<?php
/**
 * Les fiches de ferme qu'un réseau tient, depuis l'onglet « Fermes » et la fiche d'une personne : l'équipe du réseau,
 * qui l'administre ou le conseille, les ajoute, les corrige et les retire du réseau (`Producer::canRead()`). Une ferme
 * rattachée au réseau se nomme sur Ouvretaferme, ne s'écrit pas ici et n'en sort qu'en se détachant
 * (`Producer::acceptUpdate()`).
 *
 * Créée depuis la fiche d'une personne (`person`), la ferme lui est liée dans la même transaction.
 */
$getCreateElement = function($data) {

	$eStructure = \structure\StructureLib::getById(INPUT('community', 'int'))->validate();

	// Relue dans le réseau de la ferme : un identifiant d'un autre réseau ne lie rien.
	$ePerson = \network\PersonLib::getByIdForCommunity($eStructure, INPUT('person', '?int'));

	if($ePerson->notEmpty()) {
		$ePerson->validate('canWrite', 'acceptWrite');
	}

	return new \network\Producer([
		'id' => NULL,
		'community' => $eStructure,
		'country' => new \user\Country(['id' => \user\UserSetting::FR]),
		'ePerson' => $ePerson,
		'eProducerDuplicate' => new \network\Producer()
	]);

};

new \network\ProducerPage()
	->getCreateElement($getCreateElement)
	->create(function($data) {

		// Le nom tapé dans le champ « Ferme » de la personne, que « Créer « … » » apporte.
		$data->e['name'] = GET('name', '?string');

		throw new ViewAction($data);

	})
	/**
	 * Une ferme du même nom et du même code postal se signale sans refuser la création : le panneau se redessine
	 * avec elle, et « Créer quand même » repasse par ici avec `force`. Les étapes sont celles de
	 * `ModulePage::doCreate()`, la recherche des homonymes se glissant entre `build()` et l'écriture.
	 */
	->post('doCreate', function($data) use($getCreateElement) {

		$e = $getCreateElement($data);
		$e->validate('canCreate', 'acceptCreate');

		$fw = new \FailWatch();

		$e->build(\network\ProducerLib::getPropertiesCreate(), $_POST, new \PropertyList('create'));

		$fw->validate();

		if(POST('force', 'bool') === FALSE) {

			$e['eProducerDuplicate'] = \network\ProducerLib::getDuplicate($e);

			if($e['eProducerDuplicate']->notEmpty()) {
				$data->e = $e;
				throw new ViewAction($data, ':doCreateDuplicate');
			}

		}

		\network\ProducerLib::create($e);

		$fw->validate();

		$url = $e['ePerson']->empty() ? \network\ProducerUi::url($e) : \network\PersonUi::url($e['ePerson']);

		throw new RedirectAction($url.'?success=network\\Producer::created');

	})
	->update()
	->doUpdate(fn() => throw new ReloadAction('network', 'Producer::updated'))
	->doUpdateProperties('doUpdateStatus', ['status'], function($data) {

		throw new RedirectAction(\network\ProducerUi::urlList($data->e['community']).'?success=network\\Producer::retired');

	}, validate: ['canUpdate', 'acceptUpdateStatus'])
	// « Choisir » une ancienne ferme au formulaire d'une ferme neuve : hors de `doUpdate()`, qui n'écrit qu'une ferme
	// active (consigne R5 de la relecture de la mise en ligne 2).
	->write('doRestore', function($data) {

		$ePerson = \network\PersonLib::getByIdForCommunity($data->e['community'], POST('person', '?int'));

		if($ePerson->notEmpty()) {
			$ePerson->validate('canWrite', 'acceptWrite');
		}

		\network\ProducerLib::restore($data->e, $ePerson);

		$data->url = $ePerson->empty() ? \network\ProducerUi::url($data->e) : \network\PersonUi::url($ePerson);

		throw new ViewAction($data);

	}, validate: ['canWrite', 'acceptRestore'])
	->post('query', function($data) {

		$eStructure = \structure\StructureLib::getById(POST('community', 'int'))->validate();

		// Le droit de lire une fiche de ce réseau, sur une fiche neuve : l'équipe du réseau seule.
		new \network\Producer(['community' => $eStructure])->validate('canRead');

		$data->query = trim(POST('query'));

		// Depuis la fiche d'une personne, relue dans le même réseau : ses fermes ne se proposent plus.
		$ePerson = \network\PersonLib::getByIdForCommunity($eStructure, POST('person', '?int'));

		[
			'cProducer' => $data->cProducer,
			'others' => $data->others,
			'exact' => $data->exact
		] = \network\ProducerLib::getForAutocomplete($eStructure, $data->query, $ePerson);

		throw new ViewAction($data);

	});
?>
