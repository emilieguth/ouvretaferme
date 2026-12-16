<?php
/**
 * « Ajouter une ferme » depuis la fiche d'une personne : une ferme active de son réseau lui est liée. Une ferme neuve
 * passe par le panneau « Nouvelle ferme » (`producer.p.php`), que « Créer « … » » ouvre.
 *
 * La personne est relue par son identifiant et valide son droit et son état : c'est elle qui borne le réseau, et la
 * ferme postée doit en être (`ProducerPerson::producer.community`).
 */
new \network\ProducerPersonPage()
	->getCreateElement(function($data) {

		$ePerson = \network\PersonLib::getById(INPUT('person', 'int'), \network\Person::getSelection());

		if($ePerson->empty()) {
			throw new NotExistsAction('Person');
		}

		return new \network\ProducerPerson([
			'person' => $ePerson
		]);

	})
	->create()
	->doCreate(fn($data) => throw new RedirectAction(\network\PersonUi::url($data->e['person']).'?success=network\\ProducerPerson::created'));
?>
