<?php
namespace main;

class AlertUi {

	public static function getError(string $fqn, array $options = []): mixed {

		return match($fqn) {

			'csvSize' => s("Le fichier ne peut pas excéder 1 Mo, merci de réduire la taille de votre fichier."),
			'csvSource' => s("Le fichier que vous avez envoyé n'est pas reconnu, vérifiez qu'il respecte bien le format demandé."),

			'Pdf::fileLocked' => s("Ce fichier est déjà en cours de génération, réactualisez la page d'ici quelques instants !"),
			'Pdf::busy' => s("La démo produit déjà des PDF pour d'autres visiteurs, réessayez dans une minute."),
			'Pdf::quota' => s("Vous avez déjà produit beaucoup de PDF sur la démo, réessayez dans une heure."),

			'DiscordAccess::failed' => s("La connexion avec Discord a échoué, veuillez réessayer."),
			'DiscordAccess::invalidLink' => s("Ce lien n'est plus valide."),
			'WebinaireSubscription::email.duplicate' => s("Vous avez déjà inscrit cette adresse e-mail à une session"),

			'Mail::closed' => s("Aucun e-mail ne part de la copie d'hier."),

			'Placeholder::columns' => s("La balise {value} s'écrit seule dans un paragraphe du texte, sans forme neutre, avec la clé d'une liste de colonnes que l'éditeur propose.", encode($options['placeholder'])),

			default => null

		};

	}

	public static function getSuccess(string $fqn): ?string {

		return match($fqn) {

			'DiscordAccess::connected' => s("Vous avez bien rejoint le serveur Discord !"),

			'WebinaireSubscription::created' => s("Vous êtes bien inscrit·e au webinaire !"),
			'WebinaireSubscription::deleted' => s("Votre inscription au webinaire a bien été annulée."),

			default => NULL

		};


	}

}
?>
