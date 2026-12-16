<?php
namespace api;

class AlertUi {

	public static function getError(string $fqn, array $options): mixed {

		return match($fqn) {

			'ApiKey::scopes.empty' => s("Veuillez choisir au moins un accès"),
			'ApiKey::internal' => s("Une erreur est survenue"),

			'Client::name.check' => s("Veuillez indiquer le nom de l'application"),
			'Client::redirectUris.check', 'Client::redirectUris.empty' => s("Veuillez indiquer au moins une adresse de retour"),
			'Client::redirectUris.url' => s("Une adresse de retour commence par https://, ou par http://localhost pour le poste de développement, et ne porte pas de #"),
			'Client::cScope.check', 'Client::cScope.cast' => s("Un accès choisi n'existe pas"),
			'Client::cScope.empty' => s("Veuillez choisir au moins un accès"),
			'Client::cScope.renamed' => s("Un accès choisi porte un ancien nom, choisissez son nom actuel"),
			'AccessToken::name.check' => s("Ce nom est trop long"),
			'AccessToken::name.empty' => s("Donnez un nom à cette clé pour la retrouver dans la liste"),

			'Webhook::url.check' => s("Indiquez une adresse qui commence par https://, sans numéro de port"),
			'Webhook::url.outside' => s("Indiquez une adresse en https, sans numéro de port, joignable depuis Internet"),
			'Webhook::types.cast', 'Webhook::types.check', 'Webhook::types.empty' => s("Choisissez au moins un type d'événement"),
			'Webhook::types.unknown' => s("Un type d'événement choisi n'existe pas"),
			'Webhook::types.duplicate' => s("Un type d'événement est choisi deux fois"),
			'Webhook::token.check' => s("Choisissez une clé d'API personnelle de la structure, encore valable"),
			'Webhook::token.scope' => s("Cette clé n'a pas le droit de lire les {right}, demandé par «&nbsp;{types}&nbsp;»", [
				'right' => WebhookUi::getScopeSubject($options['scope']),
				'types' => implode('&nbsp;» '.s("et").' «&nbsp;', array_map(WebhookUi::getTypeLabel(...), $options['types']))
			]),
			'Webhook::tokenMissing' => self::getWebhookTokenMissing(),
			'Webhook::limit' => s("La structure a déjà {value} abonnements, le maximum. Supprimez-en un pour en ajouter un autre.", ApiSetting::WEBHOOK_LIMIT),
			'Webhook::challengeLimit' => s("La structure a déjà demandé {value} vérifications d'adresse, messages d'essai ou renvois depuis une heure. Réessayez plus tard.", ApiSetting::WEBHOOK_CHALLENGE_LIMIT_HOUR),
			'Webhook::sealed' => s("Cette installation n'envoie aucun message vers l'extérieur"),
			'Webhook::changed' => s("L'abonnement a changé entre-temps, relisez-le avant de recommencer"),
			'Webhook::rotation' => s("L'ancien secret de signature signe encore les messages. Le secret pourra être changé de nouveau quand il ne les signera plus."),
			'Webhook::notActive' => s("Cet abonnement n'est pas actif. Reprenez-le, réactivez-le ou attendez la vérification de son adresse avant de recommencer."),
			'Webhook::notPaused' => s("Cet abonnement n'est pas suspendu. Seul un abonnement suspendu peut reprendre."),
			'Webhook::notDisabled' => s("Cet abonnement n'est pas coupé. Seul un abonnement coupé a besoin d'une réactivation."),
			'Webhook::enableWithToken' => s("Cet abonnement est coupé à cause de sa clé. Réactivez-le sous une autre clé, depuis la page des clés d'API."),
			'Webhook::notPending' => s("Cet abonnement n'attend pas la vérification de son adresse."),
			'Webhook::challengePending' => s("La dernière vérification de l'adresse est encore en cours. Relancez-la quand elle a abouti ou échoué."),
			'WebhookDelivery::resentRecently' => s("Cet envoi vient d'être renvoyé, un nouveau renvoi sera possible dans une heure"),
			'WebhookDelivery::notResendable' => s("Cet envoi ne repart pas. Seul un événement en échec de moins de {value} jours repart.", WebhookDelivery::getRetainedDays()),

			'ClientRequest::organization.check' => s("Le nom de l'organisation est trop long"),
			'ClientRequest::appName.check' => s("Indiquez le nom de l'application"),
			'ClientRequest::description.check' => s("Dites ce que fait l'application"),
			'ClientRequest::website.check' => s("Indiquez l'adresse complète du site web, par exemple https://www.exemple.fr"),
			'ClientRequest::privacyUrl.check' => s("Indiquez l'adresse complète de la politique de confidentialité, par exemple https://www.exemple.fr/confidentialite"),
			'ClientRequest::redirectUris.check', 'ClientRequest::redirectUris.empty' => s("Indiquez au moins une adresse de retour"),
			'ClientRequest::redirectUris.url' => s("Une adresse de retour commence par https://, ou par http://127.0.0.1 pour le poste de développement, et ne porte pas de #"),
			'ClientRequest::redirectUris.localhost' => s("Pour le poste de développement, écrivez http://127.0.0.1 suivi du port, par exemple http://127.0.0.1:3000/, au lieu de localhost"),
			'ClientRequest::cClientRequestScope.cast' => s("Un droit coché n'existe pas"),
			'ClientRequest::cClientRequestScope.empty' => s("Cochez au moins un droit"),
			'ClientRequest::cClientRequestScope.admin' => s("Les formations ne s'ouvrent pas encore aux applications"),
			'ClientRequest::throttled' => s("Vous avez déjà envoyé plusieurs demandes aujourd'hui, réessayez demain"),
			'ClientRequestScope::reason.check' => s("Dites pourquoi l'application a besoin de ce droit"),
			'ClientRequest::website.scheme' => s("L'adresse du site web commence par https:// ou http://"),
			'ClientRequest::privacyUrl.scheme' => s("L'adresse de la politique de confidentialité commence par https:// ou http://"),
			'ClientRequest::decision.check' => s("Choisissez d'accorder ou de refuser la demande"),
			'ClientRequest::clientPrevious.check' => s("Cette application ne peut pas être remplacée par la nouvelle"),
			'ClientRequest::decided' => s("La demande vient d'être décidée par un autre membre de l'équipe, rechargez la page"),
			'Client::cScope.requested' => s("Un droit coché n'a pas été demandé"),
			'ClientRequestMessage::content.check' => s("Écrivez votre message"),
			'ClientRequestMessage::throttled' => s("Vous avez déjà envoyé beaucoup de messages aujourd'hui, réessayez demain"),

			'Api::missing_api_version', 'Api::internal_error' => s("Une erreur interne est survenue"),
			'Api::missing_argument' => s("L'argument {value} manque dans la requête", $options['argument']),
			'Api::invalid_api_version' => s("Cette version de l'API n'existe pas"),
			'Api::bad_request' => s("La requête n'est pas valide"),
			'Api::missing_route' => s("La requête n'indique aucune route"),
			'Api::unknown_route' => s("La route {value} n'existe pas", $options['route']),
			'Api::method_not_allowed' => s("La route {route} ne s'appelle pas en {method}", $options),
			'Api::invalid_server_keys' => s("Les clés de l'API sont absentes ou invalides sur le serveur"),
			'Api::invalid_token' => s("Le jeton d'accès n'est pas valide"),
			'Api::scope_not_allowed' => s("Cette route demande l'accès {value}", $options['scope']),
			'Api::scope_not_open' => s("L'accès {value} n'est pas encore ouvert", $options['scope']),
			'Api::route_not_allowed' => s("La route {value} est réservée", $options['route']),
			'Api::token_not_allowed' => s("Seule une clé d'API personnelle gère des abonnements aux webhooks"),
			'Api::syntax_error' => s("Le corps de la requête n'est pas un JSON valide"),
			'Api::body_not_object' => s("Le corps de la requête doit être un objet JSON"),
			'Api::accept_create' => s("Cet élément ne peut pas être créé"),
			'Api::accept_update' => s("Cet élément ne peut pas être modifié"),
			'Api::accept_delete' => s("Cet élément ne peut pas être supprimé"),
			'Api::not_found' => s("Cet élément n'existe pas"),
			'Api::duplicate' => s("Un élément identique existe déjà, rien n'a été écrit"),
			'Api::key_conflict' => s("Cette clé d'envoi a déjà servi à un autre envoi, rien n'a été écrit"),
			'Api::unexpected_data' => s("Une donnée envoyée n'est pas attendue"),
			'Api::properties_empty' => s("La liste des propriétés à modifier est vide"),
			'Api::properties_not_list' => s("La clé properties attend une liste de noms de propriétés, par exemple [\"name\"]"),
			'Api::property_unknown' => s("La propriété {value} n'existe pas", $options['property']),
			'Api::property_not_allowed' => $options['standalone'] ?
				s("La propriété {value} ne peut pas être modifiée seule", $options['property']) :
				s("La propriété {value} ne peut pas être modifiée", $options['property']),
			'Api::property_not_written' => $options['update'] ?
				s("Cette route n'écrit pas la propriété {value}, retirez-la ou envoyez la valeur que l'élément porte déjà", $options['property']) :
				s("La création n'écrit pas la propriété {value}, retirez-la du corps", $options['property']),
			'Api::property_together' => s("Les propriétés {value} se modifient ensemble", $options['properties']),
			'Api::expected_not_supported' => s("Cette route n'accepte pas la clé expected, envoyez la modification sans elle"),
			'Api::expected_not_object' => s("La clé expected attend un objet de propriétés et de valeurs, par exemple {\"name\": \"Carottes\"}"),
			'Api::expected_unknown_property' => s("Vous ne pouvez pas nommer la propriété {value} dans expected, retirez-la", $options['property']),
			'Api::expected_mismatch' => s("Cet élément a changé depuis sa lecture, relisez-le avant de recommencer"),
			'Api::rate_limit_second' => s("Vous avez dépassé la limite de {value} appels par seconde", $options['limit']),
			'Api::rate_limit_minute' => s("Vous avez dépassé la limite de {value} appels par minute", $options['limit']),
			'Api::rate_limit_day' => s("Vous avez dépassé la limite de {value} appels par jour, remise à zéro à minuit", $options['limit']),
			'Api::rate_limit_authentication' => s("Trop d'appels ont été refusés à l'authentification depuis cette adresse, réessayez dans quelques minutes"),

			'Api::property.missing' => s("La propriété {value} manque dans le corps de la requête", $options['property']),
			'Api::property.html' => s("La propriété {value} attend du HTML, par exemple <p>Votre texte</p>", $options['property']),
			'Api::property.check' => s("La valeur envoyée pour la propriété {value} n'est pas acceptée", $options['property']),
			'Api::argument.check' => s("La valeur de l'argument {value} n'est pas valide", $options['argument']),
			'Api::argument.max' => s("L'argument {argument} accepte au plus {max} valeurs", $options),
			'Api::argument.after' => s("Choisissez pour {to} une valeur égale ou postérieure à celle de {from}", $options),

			default => null

		};

	}

	/**
	 * Le refus d'un ajout d'abonnement sans clé valable, que l'onglet des abonnements dit aussi à la place du bouton
	 * (`\structure\WebhookUi`).
	 */
	public static function getWebhookTokenMissing(): string {
		return s("Un abonnement utilise une clé d'API personnelle encore valable. Générez d'abord une clé.");
	}

	public static function getSuccess(string $fqn): ?string {

		return match($fqn) {

			'ApiKey::created' => s("La clé d'API a bien été créée avec les droits sélectionnés. Copiez-la immédiatement car elle ne sera pas affichée une prochaine fois."),
			'ApiKey::revoked' => s("La clé d'API sélectionnée a bien été révoquée"),
			'ApiKey::applicationRevoked' => s("L'application n'a plus accès à l'API"),

			'Client::created' => s("L'application est créée, transmettez son identifiant au développeur"),
			'Client::disabled' => s("L'application est désactivée et tous ses accès sont révoqués"),
			'Client::updated' => s("Les accès de l'application sont enregistrés"),
			'Client::enabled' => s("L'application est réactivée, les structures devront de nouveau l'autoriser"),

			'Webhook::tested' => s("Le message d'essai est parti, son résultat apparait dans les envois"),
			'Webhook::verified' => s("La vérification de l'adresse est relancée"),
			'Webhook::enabled' => s("L'abonnement est réactivé, la vérification de son adresse est en cours"),
			'Webhook::paused' => s("L'abonnement est suspendu"),
			'Webhook::resumed' => s("L'abonnement a repris"),
			'Webhook::deleted' => s("L'abonnement est supprimé"),
			'WebhookDelivery::resent' => s("L'envoi est reparti"),

			'ClientRequest::accepted' => s("La demande est accordée, le demandeur reçoit son client_id par e-mail"),
			'ClientRequest::refused' => s("La demande est refusée, le demandeur reçoit votre motif par e-mail"),
			'ClientRequest::created' => s("Votre demande est partie à l'équipe de Ouvretaferme.<br/>L'équipe vous répond sur cette page, vous êtes prévenu par e-mail."),

			default => null

		};


	}

}
?>
