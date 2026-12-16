<?php
namespace mail;

class AlertUi {

	public static function getError(string $fqn, array $options): mixed {

		return match($fqn) {

			'Attachment::name.check' => s("Le nom du fichier ne peut pas dépasser {value} caractères. Renommez-le, puis ajoutez-le.", Attachment::model()->getPropertyRange('name')[1]),

			'Contact::email.duplicate' => s("Il y a déjà un contact avec cette adresse e-mail"),
			'Contact::email.check' => fn() => s("L'adresse e-mail {value} est invalide", '<b>'.encode($options[1]).'</b>'),
			'Contact::email.empty' => s("Vous n'avez indiqué aucun contact"),

			'Customize::subject.check' => s("Le titre de l'e-mail ne peut pas dépasser {value} caractères.", Customize::model()->getPropertyRange('subject')[1]),

			'Customize::subject.supported' => s("Le titre de cet e-mail ne se personnalise pas."),

			default => NULL

		};

	}

	public static function getSuccess(string $fqn): ?string {

		return match($fqn) {

			'Contact::created' => s("Le contact a bien été ajouté !"),
			'Contact::createdCollection' => s("Les contacts ont bien été ajoutés !"),
			'Contact::createdNewsletter' => s("C'est fait, vous recevrez la prochaine infolettre par e-mail."),

			'Customize::created' => s("Le contenu de l'e-mail a bien été enregistré !"),
			'Customize::deleted' => s("Le contenu de l'e-mail a bien été réinitialisé !"),

			default => NULL

		};

	}

}
?>
