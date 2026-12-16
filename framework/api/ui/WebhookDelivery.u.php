<?php
namespace api;

/**
 * Ce que l'écran des envois d'un abonnement et l'admin du site disent d'un envoi : son état, son message,
 * la cause d'un échec sans réponse, et ce qu'un défi ou un message d'essai sont, qui ne portent aucun
 * événement.
 */
class WebhookDeliveryUi {

	/**
	 * Le code HTTP reçu tient lieu d'état quand il y en a un : un échec sans réponse n'en a pas.
	 */
	public static function getStatus(WebhookDelivery $eWebhookDelivery): string {

		$label = self::p('status')->values[$eWebhookDelivery['status']];

		if($eWebhookDelivery['code'] !== NULL and $eWebhookDelivery['status'] !== WebhookDelivery::PENDING) {
			$label = $eWebhookDelivery['code'];
		} else if($eWebhookDelivery['status'] === WebhookDelivery::PENDING and $eWebhookDelivery['tries'] > 0 and $eWebhookDelivery['nextTryAt'] !== NULL) {
			$label = s("Nouvelle tentative à {value}", \util\DateUi::numeric($eWebhookDelivery['nextTryAt'], \util\DateUi::TIME_HOUR_MINUTE));
		}

		$color = match($eWebhookDelivery['status']) {
			WebhookDelivery::SUCCESS => 'badge-success',
			WebhookDelivery::FAILED => 'badge-danger',
			WebhookDelivery::PENDING, WebhookDelivery::SKIPPED => 'badge-neutral',
		};

		return '<span class="badge '.$color.'">'.$label.'</span>';

	}

	/**
	 * Un envoi dit le nom de son événement, et sans événement ce qu'il est : une vérification, un essai.
	 */
	public static function getMessage(WebhookDelivery $eWebhookDelivery): string {

		if($eWebhookDelivery['kind'] === WebhookDelivery::EVENT and $eWebhookDelivery['event']->notEmpty()) {
			return WebhookUi::getTypeLabel($eWebhookDelivery['event']['type']);
		}

		return self::p('kind')->values[$eWebhookDelivery['kind']];

	}

	/**
	 * Ce que l'état ne dit pas : la cause d'un échec, la réponse reçue par un envoi qui attend son essai
	 * suivant, et la date d'un renvoi.
	 *
	 * @return string[]
	 */
	public static function getDetails(WebhookDelivery $eWebhookDelivery): array {

		$details = [];

		if($eWebhookDelivery['error'] !== NULL) {
			$details[] = self::p('error')->values[$eWebhookDelivery['error']];
		} else if($eWebhookDelivery['status'] === WebhookDelivery::PENDING and $eWebhookDelivery['code'] !== NULL) {
			$details[] = s("Réponse {value}", $eWebhookDelivery['code']);
		}

		if($eWebhookDelivery['resentAt'] !== NULL) {
			$details[] = s("Renvoyé le {value}", WebhookUi::getDateTime($eWebhookDelivery['resentAt']));
		}

		return $details;

	}

	public static function p(string $property): \PropertyDescriber {

		$d = WebhookDelivery::model()->describer($property, [
			'kind' => s("Message"),
			'error' => s("Cause de l'échec"),
		]);

		switch($property) {

			case 'status' :
				$d->values = [
					WebhookDelivery::PENDING => s("En attente"),
					WebhookDelivery::SUCCESS => s("Reçu"),
					WebhookDelivery::FAILED => s("Échec"),
					WebhookDelivery::SKIPPED => s("Non envoyé"),
				];
				break;

			case 'kind' :
				$d->values = [
					WebhookDelivery::EVENT => s("Événement"),
					WebhookDelivery::VERIFY => s("Vérification de l'adresse"),
					WebhookDelivery::TEST => s("Message d'essai"),
				];
				break;

			case 'error' :
				$d->values = [
					WebhookDelivery::ADDRESS => s("Adresse refusée"),
					WebhookDelivery::DNS => s("Adresse introuvable"),
					WebhookDelivery::CONNECT => s("Connexion refusée"),
					WebhookDelivery::TLS => s("Certificat refusé"),
					WebhookDelivery::TIMEOUT => s("Délai de réponse dépassé"),
					WebhookDelivery::ACCESS => s("Clé sans accès à la ressource"),
					WebhookDelivery::STRUCTURE => s("Non envoyé, erreur de Ouvretaferme"),
					WebhookDelivery::SECRET => s("Non envoyé, la signature n'a pas pu être calculée"),
					WebhookDelivery::CHALLENGE => s("Réponse sans le jeton de vérification"),
					WebhookDelivery::SUBSCRIPTION => s("L'abonnement a changé depuis l'événement"),
				];
				break;

		}

		return $d;

	}

}
?>
