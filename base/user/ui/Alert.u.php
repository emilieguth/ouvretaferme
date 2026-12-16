<?php
namespace user;

class AlertUi {

	public static function getError(string $fqn): mixed {

		return match($fqn) {


			'User::demo.write' => s("Vous ne pouvez pas faire de telles bêtises sur le site de démo !"),
			'User::sandbox.closed' => s("On entre sur ce site par un lien ouvert depuis son compte Ouvretaferme. L'inscription et la connexion par mot de passe y sont fermées."),
			'User::sandbox.upload' => s("Aucun fichier ne se dépose sur ce site d'essai."),
			'User::sandbox.email' => s("L'adresse de courriel de ce compte ne se change pas sur ce site d'essai."),
			'User::loginExternal.inactive' => s("Ce compte est fermé ou suspendu, vous ne pouvez pas vous y connecter."),
			'User::loginExternal.back' => s("Vous avez quitté le compte emprunté, et votre propre compte demande une nouvelle connexion."),
			'User::account.closed' => s("Vous ne pouvez pas modifier les informations de ce compte sur ce site."),
			'User::session.notFound' => s("Cette session ou cet appareil a déjà été fermé."),
			'User::session.current' => s("Pour fermer la session de cet appareil, déconnectez-vous."),
			'User::connectionBanned' => fn($eBan) => new BanUi()->getConnectionBanned($eBan),
			'User::signUpBanned' => fn($eBan) => new BanUi()->getSignUpBanned($eBan),
			'User::tos.accepted' => s("Veuillez accepter les conditions générales d'utilisation."),
			'User::connectionInvalid' => fn(?string $login = NULL, bool $forgotten = FALSE) => $forgotten ?
				s("Impossible de se connecter, car vous avez sans doute saisi un mauvais identifiant ou mot de passe. <link>Vous avez oublié votre mot de passe ?</link>", ['link' => '<a href="'.UserUi::urlForgottenPassword($login).'">']) :
				s("Impossible de se connecter, car vous avez sans doute saisi un mauvais identifiant ou mot de passe."),
			'User::connectionThrottled' => fn(?string $login = NULL) => s("Trop de tentatives de connexion ont échoué. Veuillez réessayer dans un quart d'heure, ou <link>choisir un nouveau mot de passe</link>.", ['link' => '<a href="'.UserUi::urlForgottenPassword($login).'">']),
			'User::connectionChallenge' => s("Ce compte se connecte avec le code envoyé après le mot de passe."),
			'User::closePlanning' => fn(\Collection $cStructure) => new DropUi()->getClosePlanning($cStructure),
			'User::closeRequested' => s("Vous avez déjà demandé la suppression de votre compte."),
			'User::closeNotRequested' => s("Aucune suppression de votre compte n'est en cours."),
			'User::closeExternal' => s("Vous ne pouvez pas supprimer le compte que vous empruntez, ni annuler sa suppression."),
			'User::tabToken' => s("Le choix du compte a expiré ou a déjà servi. Choisissez-le de nouveau."),
			'User::tabHost' => s("Sur ce site, un onglet ne prend qu'un compte d'essai. Choisissez-en un parmi les comptes du décor."),
			'User::browserToken' => s("Cette adresse a expiré ou a déjà servi. Demandez-en une nouvelle."),
			'User::forgottenThrottled' => s("Trop de demandes ont été faites pour cette adresse e-mail. Veuillez réessayer dans une heure."),
			'User::signUpThrottled' => s("Trop de comptes ont été créés récemment depuis votre connexion. Veuillez réessayer dans une heure."),
			'User::phone.empty' => s("Veuillez indiquer un numéro de téléphone"),
			'User::phone.administrator' => s("Vous ne pouvez pas changer depuis le site le numéro de téléphone d'un compte administrateur."),
			'User::birthDate.check' => s("La date de naissance n'est pas correcte"),
			'User::birthDate.past' => s("La date de naissance doit être passée"),
			'User::sex.check' => s("Choisissez parmi les valeurs proposées"),
			'User::firstName.empty' => s("Veuillez indiquer votre prénom"),
			'User::firstName.required', 'User::firstName.check' => s("Veuillez indiquer votre prénom"),
			'User::lastName.check' => s("Veuillez indiquer votre nom"),
			'User::country.check' => s("Veuillez indiquer votre pays"),
			'User::gender.check' => s("Votre sexe n'existe pas"),
			'User::legalName.check', 'User::legalName.required' => s("Veuillez indiquer le nom de la société"),
			'User::hashConnectedWrongAccount'=> s("Veuillez vous déconnecter de ce compte pour pouvoir confirmer votre adresse e-mail."),
			'User::email.check' => s("L'adresse e-mail n'est pas correcte"),
			'User::email.auth' => s("Vous ne pouvez pas changer d'adresse e-mail car vous n'êtes pas en authentification standard."),
			'User::email.empty' => s("Veuillez indiquer votre adresse e-mail"),
			// Ce refus se rend par ajax, hors du gabarit de l'hôte qui affiche le formulaire : il y prend la marque de
			// l'hôte, quel que soit son lecteur, ce que rend un compte vide.
			'User::email.duplicate' => s("Vous ne pouvez pas utiliser cette adresse e-mail, car elle a déjà été utilisée pour s'inscrire sur {siteName} (<link><u>me connecter maintenant ?</u></link>).", ['link' => '<a href="'.UserUi::getAccountUrl('login').'">'] + UserUi::getBrandVariables(UserUi::getAccountBrand(new User()))),
			'User::invoiceAddress.empty' => s("Vous devez saisir au moins la première ligne de l'adresse, un code postal et une ville pour que votre adresse soit complète !"),
			'User::deliveryAddress.empty' => s("Vous devez saisir au moins la première ligne de l'adresse, un code postal et une ville pour que votre adresse soit complète !"),
			'User::deliveryAddressMandatory.check' => s("Merci de saisir votre adresse !"),
			'User::invalidHash' => s("Désolé, ce code de confirmation n'est pas valide."),
			'User::internal' => s("Une erreur interne est survenue."),
			'User::role.check' => s("Vous devez conserver un rôle lié à la production étant donné que vous êtes intégré à l'équipe d'une ferme ou d'un groupe"),

			'Challenge::code.invalid' => fn($remaining) => p("Ce n'est pas le bon code. Il vous reste {value} essai.", "Ce n'est pas le bon code. Il vous reste {value} essais.", $remaining),
			'Challenge::exceeded' => s("Trop de codes refusés. Recommencez avec votre mot de passe."),
			'Challenge::expired' => s("Ce code n'est plus valable."),
			'Challenge::mailThrottled' => s("Trop de codes ont été envoyés. Veuillez réessayer dans une heure."),
			'Challenge::smsFailed' => s("Le SMS qui porte votre code n'a pas pu partir. Réessayez dans quelques minutes."),
			'Challenge::linkElsewhere' => s("Ce lien ne s'ouvre que dans le navigateur où vous avez saisi votre mot de passe."),
			'Challenge::linkExpired' => s("Ce lien n'est plus valable."),

			'MailCode::code.invalid' => fn($remaining) => p("Ce n'est pas le bon code. Il vous reste {value} essai.", "Ce n'est pas le bon code. Il vous reste {value} essais.", $remaining),
			'MailCode::exceeded' => s("Vous avez saisi trop de codes faux. Demandez un nouveau code."),
			'MailCode::expired' => s("Ce code n'est plus valable. Demandez un nouveau code."),
			'MailCode::mailThrottled' => s("Vous avez demandé trop de codes. Réessayez dans une heure."),

			'Ban::type.empty' => s("Veuillez choisir l'étendue du bannissement."),
			'Ban::reason.empty' => s("Veuillez indiquer le motif du bannissement."),

			'UserAuth::password.match' => s("Vous avez entré deux mots de passe différents"),
			'UserAuth::password.check', 'UserAuth::password.length' => p("Votre mot de passe doit contenir au minimum {value} caractère", "Votre mot de passe doit contenir au minimum {value} caractères", UserSetting::PASSWORD_SIZE_MIN),
			'UserAuth::passwordOld.invalid' => s("Votre mot de passe actuel n'est pas correct"),

			'UserAvatar::composition.check' => s("Cet avatar ne se compose pas avec le catalogue de l'éditeur."),
			'UserAvatar::composition.tint' => s("Une couleur de cet avatar n'est pas reconnue. Choisissez-en une autre."),
			'UserAvatar::composition.excluded' => s("Certaines pièces de cet avatar ne se portent pas ensemble. Changez l'une d'elles."),
			'UserAvatar::image' => s("L'image de votre avatar n'a pas pu être enregistrée. Réessayez."),

			'UserAvatarUpload::file.check' => s("Choisissez le fichier .glb de votre modèle."),
			// Le nombre s'écrit en lettres : UserAvatarUpload::testThrottle() casse si ThrottleLib::LIMIT_AVATAR_UPLOAD change
			'UserAvatarUpload::file.throttled' => s("Vous ne pouvez pas envoyer plus de cinquante fichiers en 24 heures, en comptant chaque vérification et chaque mise en place. Ce fichier n'a pas été envoyé."),
			'UserAvatarUpload::file.unavailable' => s("L'import est indisponible pour le moment, réessayez plus tard."),
			'UserAvatarUpload::file.conformity' => fn(string $refusal, array $values) => AlertUi::getAvatarUploadRefusal($refusal, $values),
			'UserAvatarUpload::commitment.check' => s("Cochez l'engagement pour envoyer votre modèle."),
			'UserAvatarUpload::reason.check', 'UserAvatarUpload::reason.empty' => s("Choisissez le motif du retrait."),
			'UserAvatarUpload::reasonText.empty' => s("Écrivez la précision que l'auteur lira dans l'e-mail."),
			'UserAvatarUpload::reasonText.check' => s("La précision tient en {value} caractères au plus.", UserAvatarUpload::model()->getPropertyRange('reasonText')[1]),
			'UserAvatarUpload::stale' => s("Ce modèle a été remplacé ou retiré entre-temps."),
			'UserAvatarUpload::keepAllNone' => s("Aucun des modèles affichés n'est encore à examiner. Rechargez la page pour revoir la file."),


			default => NULL

		};


	}

	/**
	 * Le refus d'un modèle 3D téléversé, par son code (`refusals` de `base/scene/upload/avatar.json`) : chaque code a sa
	 * branche, et un code sans branche lève une erreur plutôt qu'un message vide (`UserAvatarUpload.t.php`).
	 */
	public static function getAvatarUploadRefusal(string $refusal, array $values): string {

		if($refusal === 'weight') {
			// Le poids s'arrondit au dixième supérieur : arrondi au plus près, un fichier à peine trop lourd pèserait le plafond
			return self::getAvatarUploadWeight(\util\TextUi::size(\util\TextUi::number(ceil($values['size'] / 104857.6) / 10, NULL)), \util\TextUi::size($values['max']));
		}

		$reason = match($refusal) {
			'format' => s("Il ne se lit pas comme un fichier .glb. Exportez votre modèle au format .glb."),
			'external' => s("Il demande des fichiers ou des extensions qu'il ne contient pas. Exportez-le en un seul fichier .glb, sans extension."),
			'texture' => s("Une texture est posée sur une pièce. Chaque pièce prend une seule couleur."),
			'rig' => s("Il porte une armature, une animation ou des formes animées. Exportez des pièces fixes, chacune nommée d'après l'os qui la porte."),
			'nodes' => s("Il a trop de pièces ou trop d'objets imbriqués."),
			'bone' => s("La pièce « {name} » n'est rattachée à aucun os du corps. Nommez-la d'après l'os qui la porte, parmi {bones}.", ['name' => encode($values['name']), 'bones' => $values['bones']]),
			'missing' => s("Aucune pièce n'est rattachée à l'os « {value} ». Chaque os du corps porte au moins une pièce.", $values['bone']),
			'triangles' => s("Il compte {count} triangles, pour {max} au plus.", ['count' => \util\TextUi::number($values['count']), 'max' => \util\TextUi::number($values['max'])]),
			'bounds' => s("Il est plus grand qu'une personne. Vérifiez son échelle : un mètre de votre logiciel vaut un mètre ici."),
			'ground' => s("Ses pieds ne sont pas posés au sol. Placez le bas des pieds à la hauteur 0."),
			'skull' => s("Le dessus de la tête est ouvert, on voit au travers vu d'en haut. Gardez la calotte du crâne sous les cheveux, ou fermez le dessus de la tête."),
			'reach' => s("Ses bras ne tiennent pas une caisse contre la poitrine. Gardez les bras le long du corps, les mains assez basses, et rien qui avance loin devant le buste."),
		};

		return '<b>'.s("Ce fichier ne peut pas devenir votre avatar.").'</b><br/>'.$reason.'<br/>'.s("Donnez ce message à Claude, il corrigera le modèle.");

	}

	/**
	 * Le refus du poids, que le navigateur montre aussi avant tout envoi, le poids du fichier à la place de `{size}`
	 * (`UserAvatarUi`).
	 */
	public static function getAvatarUploadWeight(string $size, string $max): string {
		return s("Ce fichier pèse {size}. Un modèle pèse {max} au plus.", ['size' => $size, 'max' => $max]);
	}

	public static function getSuccess(string $fqn): ?string {

		return match($fqn) {

			'Ban::created' => s("Le bannissement a bien été enregistré."),
			'Ban::ended' => s("Le bannissement a pris fin."),
			'Ban::updated' => s("La fin du bannissement a bien été changée."),

			'Session::closed' => s("La session est fermée. Un appareil qui se reconnecte seul en ouvrira une autre tant qu'il n'est pas oublié."),
			'Session::forgotten' => s("L'appareil ne se reconnectera plus seul."),
			'Session::closedElsewhere' => s("Vous êtes déconnecté partout ailleurs."),
			'Session::closedAll' => s("Toutes les sessions du compte sont fermées et ses appareils ne se reconnecteront plus seuls."),

			'Challenge::sent' => s("Un nouveau code vient de vous être envoyé."),
			'MailCode::sent' => s("Nous vous avons envoyé un code."),

			'Tos::accepted' => s("Merci, vous avez accepté les nouvelles conditions générales de {siteName}."),
			'Tos::acceptedApi' => s("Vos clés et vos applications peuvent de nouveau déposer des justificatifs."),

			'UserAvatar::saved' => s("Votre avatar a bien été enregistré."),
			'UserAvatar::deleted' => s("Votre avatar a bien été supprimé."),
			'UserAvatar::photoReleased' => s("Votre photo est de retour. Votre avatar reste enregistré."),
			'UserAvatar::photoReleasedEmpty' => s("Vos initiales sont de retour. Votre avatar reste enregistré."),
			'UserAvatarUpload::created' => s("Votre avatar est en place."),
			'UserAvatarUpload::cleared' => s("Le modèle 3D est supprimé."),
			'UserAvatarUpload::keptAll' => s("Les modèles affichés sont gardés."),
			'UserAvatarUpload::withdrawn' => s("Le modèle est retiré."),

			'User::welcomeCreate'=> s("Bienvenue sur {siteName}, votre compte a bien été créé !"),
			'User::welcome' => s("Vous êtes maintenant connecté·e sur {siteName} !"),
			'User::bye' => s("Vous êtes maintenant déconnecté·e de {siteName}."),
			'User::adminUpdated' => s("L'utilisateur a bien bien été mis à jour."),
			'User::updated' => s("Vos informations personnelles ont bien été mises à jour."),
			'User::emailUpdated' => s("Votre adresse e-mail a bien été mise à jour."),
			'User::passwordUpdated' => s("Votre mot de passe a bien été mis à jour."),
			'User::passwordReset' => s("Votre mot de passe a bien été réinitialisé, vous pouvez maintenant vous connecter avec votre adresse e-mail et ce nouveau mot de passe !"),
			'User::forgottenPasswordSend' => s("Un e-mail avec un lien vient de vous être envoyé."),
			'User::forgottenPasswordRequested' => s("Si un compte est inscrit avec cette adresse, un e-mail avec un lien vient de lui être envoyé."),
			'User::invalidLinkForgot'=> s("Le lien pour réinitialiser le mot de passe n'est plus valide."),
			default => NULL

		};


	}

}
?>
