<?php
namespace website;

class AlertUi {

	public static function getError(string $fqn): mixed {

		return match($fqn) {

			'Contact::from.check' => s("Merci d'indiquer votre adresse e-mail pour être recontacté(e)."),
			'Contact::title.check' => s("Indiquez la raison pour laquelle vous envoyez ce message."),
			'Contact::content.check' => s("Vous n'avez pas écrit de message."),
			'Contact::throttled' => s("Trop de messages ont été envoyés récemment depuis votre connexion. Veuillez réessayer dans une heure."),

			'Website::name.check' => s("Merci d'indiquer un titre de {value} caractères au plus.", Website::model()->getPropertyRange('name')[1]),
			'Website::customWidth.check' => s("La valeur minimale est de {value} pixels.", Website::model()->getPropertyRange('customWidth')[0]),
			'Website::customFont.check', 'Website::customTitleFont.check' => s("Cette police n'est pas disponible."),
			'Website::structure.duplicate' => s("Vous avez déjà créé un site internet pour votre structure."),

			'Webpage::url.check' => s("L'adresse de la page ne peut pas dépasser {value} caractères.", Webpage::model()->getPropertyRange('url')[1]),
			'Webpage::url.format' => s("L'adresse de la page ne peut contenir que des chiffres, des lettres sans accent et des tirets."),
			'Webpage::url.duplicate' => s("Cette adresse est déjà utilisée par une autre de vos pages."),

			'Menu::label.check' => s("Indiquez le texte de l'entrée, en {value} caractères au plus.", Menu::model()->getPropertyRange('label')[1]),
			'Menu::webpage.duplicate' => s("Vous avez déjà ajouté cette page au menu."),

			'News::publishedAt.check' => s("Indiquez la date et l'heure de publication."),

			default => NULL

		};

	}

	public static function getSuccess(string $fqn): ?string {

		return match($fqn) {

			'Contact::created' => s("Votre message a bien été envoyé !"),
			'Contact::createdNewsletter' => s("Votre inscription à la lettre d'information a bien été prise en compte !"),

			'Website::created' => s("Votre site internet a bien été créé et peut désormais être configuré !"),
			'Website::updated' => s("Le site internet a bien été mis à jour."),
			'Website::deleted' => s("Le site internet a bien été supprimé et n'est plus accessible."),
			'Website::customized' => s("Le style de votre site a bien été enregistré."),
			'Website::domainRetry' => s("{siteName} réessaiera de se connecter à votre nom de domaine dans quelques minutes !"),

			'Webpage::created' => s("La page a bien été créée et peut désormais être enrichie en textes et images !"),
			'Webpage::updated' => s("La page a bien été mise à jour."),
			'Webpage::contentUpdate' => s("Le nouveau contenu a bien été enregistré."),
			'Webpage::deleted' => s("La page a bien été supprimée et n'existe plus sur le site."),

			'Menu::created' => s("Le menu a bien été mis à jour."),
			'Menu::updated' => s("Le menu a bien été mis à jour."),
			'Menu::deleted' => s("La page a bien été supprimée du menu."),

			'News::created' => s("L'actualité a bien été ajoutée au statut de brouillon."),
			'News::updated' => s("L'actualité a bien été mise à jour."),
			'News::deleted' => s("L'actualité a bien été supprimée."),

			default => NULL

		};

	}

}
?>
