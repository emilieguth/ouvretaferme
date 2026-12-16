<?php
namespace api;

/**
 * Les envois de webhooks des abonnements de la clé qui appelle, et le renvoi d'un envoi d'événement en échec que
 * propose le journal de l'écran (`doWebhookResend`, `base/structure/page/apiKey.p.php`). Un envoi se lit par le
 * journal de son abonnement (`webhook/{id}/deliveryList`, `Webhook_0_1beta.a.php`). Celui d'un abonnement d'une
 * autre clé, de la même structure ou d'une autre, répond comme un envoi qui n'existe pas : la clé borne les
 * abonnements, et chaque envoi appartient à un abonnement. Le renvoi se pose en `validate: []`, comme les écritures
 * de l'abonnement.
 */
class WebhookDelivery_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'general';
	public string $scopeUsage = 'webhooks';

	public function __construct() {

		$this->requestPatch('webhookDelivery/{id}/resend', [], function(\ApiData $data) {

			$fw = new \FailWatch();

			// Les deux jugements du bouton du journal de l'écran (`structure\WebhookUi`) : l'abonnement actif, puis l'envoi
			if($data->e['webhook']->acceptResend() === FALSE) {
				Webhook::fail('notActive');
				throw new \ResourceApiException($fw);
			}

			$refusal = $data->e->getResendRefusal();

			if($refusal !== NULL) {
				WebhookDelivery::fail($refusal);
				throw new \ResourceApiException($fw);
			}

			WebhookDeliveryLib::resend($data->e);

			$fw->validate(onKo: fn(\FailWatch $fw) => throw new \ResourceApiException($fw));

			$data->pushObject(NULL, $this->getById($data));

		}, validate: []);

		// Ce que montre une ligne du journal de l'écran (`base/structure/ui/Webhook.u.php`), ni le corps envoyé ni
		// la réponse lue. `type` est le nom de l'événement, vide pour une vérification ou un essai, que `kind`
		// distingue.
		$this->element(
			'api\WebhookDelivery',
			fn() => [
				'id', 'kind', 'type', 'status', 'code', 'error', 'tries', 'time', 'resentAt', 'createdAt'
			],
			[
				'type' => fn(\ApiData $data, WebhookDelivery $e) => $e['event']->empty() ? NULL : $e['event']['type']
			]
		);

	}

	#[\Override]
	public function getNewModel(\ApiData $data): WebhookDeliveryModel {

		Webhook_0_1betaApi::validateToken($data);

		return new WebhookDeliveryModel()
			->whereWebhook('IN', new WebhookModel()->select('id')->whereToken($data->eAccessToken)->getSql());

	}

	/**
	 * Aucune route ne crée d'envoi : ils naissent des événements, des défis et des essais.
	 */
	#[\Override]
	public function getNewElement(\ApiData $data): WebhookDelivery {

		Webhook_0_1betaApi::validateToken($data);

		return new WebhookDelivery();

	}

	#[\Override]
	public function getSelection(\ModuleModel $m): array {

		// L'état de l'abonnement, que juge le renvoi : `webhook` est déjà une entrée simple de la sélection de l'écran,
		// retirée avant d'être déclarée en sous-sélection pour que les deux ne coexistent pas
		$select = WebhookDelivery::getSelectionScreen();
		unset($select[array_search('webhook', $select, TRUE)]);
		$select['webhook'] = ['status'];

		return $select;

	}

}
?>
