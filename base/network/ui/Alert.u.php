<?php
namespace network;

class AlertUi {

	public static function getError(string $fqn, array $options = []): mixed {

		return match($fqn) {

			'Person::empty' => s("Indiquez au moins un nom ou une adresse e-mail."),
			'Person::firstName.check' => s("Indiquez un prénom plus court."),
			'Person::lastName.check' => s("Indiquez un nom plus court."),
			'Person::email.check' => s("Cette adresse e-mail n'est pas valide."),
			'Person::email.duplicate' => s("Cette adresse e-mail est déjà celle d'une autre personne du réseau."),
			'Person::producer.network' => s("Choisissez une ferme du réseau dans la liste, ou créez-la."),
			'Person::status.inactive', 'Person::status.check' => s("Cette personne ne peut que quitter le réseau."),

			'Producer::name.check' => s("Indiquez le nom de la ferme."),
			'Producer::postcode.check' => s("Indiquez un code postal plus court."),
			'Producer::country.check' => s("Choisissez un pays dans la liste."),
			'Producer::status.inactive', 'Producer::status.check' => s("Cette ferme ne peut que quitter le réseau."),

			'ProducerPerson::producer.check', 'ProducerPerson::producer.community' => s("Choisissez une ferme du réseau dans la liste."),
			'ProducerPerson::producer.duplicate' => s("Cette ferme est déjà celle de cette personne."),

			default => NULL

		};

	}

	public static function getSuccess(string $fqn, array $options = []): ?string {

		return match($fqn) {

			'Person::created' => s("La personne a bien été ajoutée au réseau."),
			'Person::restored' => s("{name} fait de nouveau partie du réseau.", ['name' => encode($options['name'])]),
			'Person::updated' => s("La fiche de la personne a bien été enregistrée."),
			'Person::retired' => s("Cette personne ne fait plus partie du réseau."),

			'Producer::created' => s("La ferme a bien été ajoutée au réseau."),
			'Producer::restored' => s("{name} fait de nouveau partie des fermes du réseau.", ['name' => encode($options['name'])]),
			'Producer::updated' => s("La fiche de la ferme a bien été enregistrée."),
			'Producer::retired' => s("Cette ferme ne fait plus partie des fermes du réseau."),

			'ProducerPerson::created' => s("La ferme a bien été ajoutée à la personne."),

			default => NULL

		};

	}

}
?>
