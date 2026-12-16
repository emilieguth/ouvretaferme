<?php
namespace api;

class DevObserverUi {

	public static function apiLabels(): array {

		return [
			'api' => [
				'title' => s('Webhooks'),
				'description' => s("Les abonnements aux événements de votre structure et les messages envoyés à leur adresse. Seule une clé personnelle en tient, et chacune ne voit que les siens. Une structure demande au plus {value} vérifications d'adresse, messages d'essai et renvois par heure, toutes clés confondues, création et réactivation d'un abonnement comprises, chacune demandant une vérification d'adresse : au-delà, la demande est refusée en 400.", ApiSetting::WEBHOOK_CHALLENGE_LIMIT_HOUR)
			],
			'api\Webhook' => [
				'title' => s('Abonnements aux webhooks'),
				'plural' => s('abonnements'),
				'singular' => s('abonnement'),
				'gender' => 'm',
				'description' => s("Les abonnements aux webhooks de la clé qui appelle, avec l'adresse qui reçoit les messages, les événements suivis et leur état. Une clé ne voit que les siens, et seule une clé personnelle en tient. Le secret de signature ne sort qu'à la création et au changement de secret.")
			],
			'api\WebhookDelivery' => [
				'title' => s('Envois de webhooks'),
				'plural' => s('envois'),
				'singular' => s('envoi'),
				'gender' => 'm',
				'description' => s("Les messages partis vers les abonnements de la clé qui appelle : événements, vérifications d'adresse et messages d'essai, avec leur état et la réponse de l'adresse. Un envoi d'événement en échec peut être renvoyé.")
			]
		];

	}

	public static function apiRoutes(): array {

		// La création et la rotation rendent l'abonnement et, cette seule fois, le secret qui signe ses messages
		$withSecret = fn(string $description) => [
			'description' => $description,
			'schema' => [
				'allOf' => [['$ref' => '#/components/schemas/Webhook']],
				'type' => 'object',
				'required' => ['secret'],
				'properties' => [
					'secret' => [
						'type' => 'string',
						'description' => s("Secret qui signe les messages de l'abonnement, « {prefix} » suivi de {size} octets en base64. Il n'est rendu qu'à la création et au changement de secret : aucune lecture ne le rend, et le journal des appels le masque. Gardez-le sur votre serveur, comme un mot de passe.", ['prefix' => WebhookSignatureLib::SECRET_PREFIX, 'size' => WebhookSignatureLib::SECRET_SIZE]),
					],
				],
			],
		];

		return [
			'GET webhook/{id}/deliveryList' => [
				'resource' => 'api\WebhookDelivery',
				'label' => s("Lister les envois d'un abonnement"),
			],
			'POST webhook' => [
				'body' => [
					'type' => 'object',
					'description' => s("L'abonnement porte la clé qui appelle, qui doit avoir le droit de lire ce que chaque événement porte. Une structure tient au plus {value} abonnements, tous états confondus. La création envoie aussitôt la vérification de l'adresse, et l'abonnement reste en attente (pending) jusqu'à sa réponse.", ApiSetting::WEBHOOK_LIMIT),
					'required' => ['url', 'types'],
					'properties' => [
						'url' => [
							'type' => 'string',
							'description' => s("Adresse de votre serveur qui reçoit les messages, en https, sans numéro de port et joignable depuis Internet."),
							'example' => 'https://www.exemple.fr/webhook',
						],
						'types' => [
							'type' => 'array',
							'minItems' => 1,
							'uniqueItems' => TRUE,
							'items' => ['type' => 'string'],
							'description' => s("Les événements à recevoir, chacun par son nom."),
							'example' => ['shop.sale.received'],
						],
					],
				],
				'response' => $withSecret(s("Abonnement créé, avec son secret.")),
			],
			'PATCH webhook/{id}/rotate' => [
				'label' => s("Changer le secret de signature d'un abonnement"),
				'body' => FALSE,
				'response' => $withSecret(s("Abonnement, avec son nouveau secret. Pendant {value} heures, chaque message porte aussi la signature de l'ancien. L'API refuse en 400 un abonnement qui n'est pas actif, avec l'erreur Webhook::notActive, et un secret changé depuis moins de {value} heures, avec l'erreur Webhook::rotation.", ApiSetting::WEBHOOK_ROTATION_HOURS)),
			],
			'PATCH webhook/{id}/pause' => [
				'label' => s("Suspendre un abonnement"),
				'body' => FALSE,
				'response' => [
					'description' => s("Abonnement suspendu. L'API refuse en 400 un abonnement qui n'est pas actif, avec l'erreur Webhook::notActive."),
					'schema' => ['$ref' => '#/components/schemas/Webhook'],
				],
			],
			'PATCH webhook/{id}/resume' => [
				'label' => s("Reprendre un abonnement suspendu"),
				'body' => FALSE,
				'response' => [
					'description' => s("Abonnement repris. L'API refuse en 400 un abonnement qui n'est pas suspendu, avec l'erreur Webhook::notPaused."),
					'schema' => ['$ref' => '#/components/schemas/Webhook'],
				],
			],
			'PATCH webhook/{id}/verify' => [
				'label' => s("Relancer la vérification de l'adresse d'un abonnement"),
				'body' => FALSE,
				'response' => [
					'description' => s("Abonnement en attente de la vérification relancée. L'API refuse en 400 un abonnement qui n'attend pas la vérification de son adresse, avec l'erreur Webhook::notPending, et une vérification encore en cours, avec l'erreur Webhook::challengePending."),
					'schema' => ['$ref' => '#/components/schemas/Webhook'],
				],
			],
			'PATCH webhook/{id}/test' => [
				'label' => s("Envoyer un message d'essai"),
				'body' => FALSE,
				'response' => [
					'description' => s("Abonnement inchangé, et le message d'essai part dans la file des envois. L'API refuse en 400 un abonnement qui n'est pas actif, avec l'erreur Webhook::notActive."),
					'schema' => ['$ref' => '#/components/schemas/Webhook'],
				],
			],
			'PATCH webhook/{id}/enable' => [
				'label' => s("Réactiver un abonnement coupé"),
				'body' => FALSE,
				'response' => [
					'description' => s("Abonnement réactivé, en attente de la vérification de son adresse. L'API refuse en 400 un abonnement qui n'est pas coupé, avec l'erreur Webhook::notDisabled, et un abonnement coupé pour sa clé, avec l'erreur Webhook::enableWithToken. Celui-ci ne repart qu'avec une autre clé, depuis la page des clés."),
					'schema' => ['$ref' => '#/components/schemas/Webhook'],
				],
			],
			'PATCH webhookDelivery/{id}/resend' => [
				'label' => s("Renvoyer un envoi d'événement en échec"),
				'body' => FALSE,
				'response' => [
					'description' => s("Envoi reparti. L'API refuse en 400 l'envoi d'un abonnement qui n'est pas actif, avec l'erreur Webhook::notActive, un envoi en échec ou en attente, reparti dans l'heure, avec l'erreur WebhookDelivery::resentRecently, et un envoi qui n'est pas un événement en échec ou qui a {value} jours ou plus, avec l'erreur WebhookDelivery::notResendable.", WebhookDelivery::getRetainedDays()),
					'schema' => ['$ref' => '#/components/schemas/WebhookDelivery'],
				],
			],
		];

	}

	public static function apiFields(): array {

		return [
			'api\Webhook' => [
				'types' => [
					'type' => 'array',
					'items' => ['type' => 'string'],
					'description' => s("Les événements reçus, chacun par son nom."),
					'example' => ['shop.sale.received'],
				],
				'disabledReason' => [
					'type' => 'string',
					'enum' => [Webhook::FAILURE, Webhook::GONE, Webhook::TOKEN, Webhook::FEATURE],
					'nullable' => TRUE,
					'description' => s("Raison de la coupure, null pour un abonnement qui n'est pas coupé. `{failure}` quand aucun message n'a été reçu par l'adresse depuis {days} jours, `{gone}` quand l'adresse a répondu 410, `{token}` quand la clé est révoquée ou expirée ou que son porteur n'a plus accès à la structure, `{feature}` quand la structure n'a plus accès à l'API.", ['failure' => Webhook::FAILURE, 'gone' => Webhook::GONE, 'token' => Webhook::TOKEN, 'feature' => Webhook::FEATURE, 'days' => ApiSetting::WEBHOOK_FAILURE_DAYS]),
				],
				'url' => [
					'type' => 'string',
					'nullable' => TRUE,
					'description' => s("Adresse qui reçoit les messages, réduite à son domaine et à son chemin, sans identifiants, sans paramètres ni fragment. null pour une adresse illisible"),
				],
			],
			'api\WebhookDelivery' => [
				'code' => [
					'type' => 'integer',
					'nullable' => TRUE,
					'description' => s("Code HTTP de la dernière réponse de l'adresse, null tant qu'elle n'a pas répondu"),
				],
				'tries' => [
					'type' => 'integer',
					'description' => s("Nombre d'essais déjà faits, au plus {event} pour un événement et {verify} pour une vérification ou un message d'essai", ['event' => WebhookDeliveryLib::TRIES, 'verify' => WebhookDeliveryLib::VERIFY_TRIES]),
				],
				'time' => [
					'type' => 'number',
					'nullable' => TRUE,
					'description' => s("Durée du dernier essai, en secondes, adresse refusée comprise. null tant que tries vaut 0, et pour un essai qui n'a pas pu signer le message"),
				],
				'type' => [
					'type' => 'string',
					'nullable' => TRUE,
					'description' => s("Nom de l'événement envoyé, null pour une vérification ou un message d'essai, que kind distingue"),
				],
			],
		];

	}

}
?>
