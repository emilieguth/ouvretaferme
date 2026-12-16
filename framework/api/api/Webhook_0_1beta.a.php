<?php
namespace api;

/**
 * Les abonnements aux webhooks de la clé qui appelle, ceux que l'onglet Webhooks de la page des clés montre à un
 * administrateur (`base/structure/page/apiKey.p.php`, `WebhookLib::getByReference()`). L'écran les montre tous,
 * quelle que soit la clé qui les porte : une clé ne voit que les siens (`whereToken()`), et un abonnement d'une
 * autre clé de la même structure lui répond comme un abonnement qui n'existe pas.
 *
 * Seule une clé personnelle en tient (`AccessToken::acceptWebhook()`) : le jeton d'une application est refusé
 * avant toute lecture, comme à la pose d'un abonnement (`Webhook::properties()`, étape `token.check`). Aucune
 * personne n'est donc à juger sur l'abonnement, d'où `validate: []` sur chaque écriture.
 *
 * L'adresse sort sans ses identifiants, sa requête ni son fragment, comme la carte de l'écran l'écrit
 * (`base/structure/ui/Webhook.u.php`) : elle peut porter un jeton de l'intégrateur. Ni le secret, ni le défi,
 * ni la clé ne sortent : `element()` ne rend que ses champs, la liste chargeant la sélection entière du module
 * (`ModuleApi::list()`), la fiche celle de l'écran (`getSelection()`).
 *
 * Chaque écriture appelle ce que la page des clés appelle (`doWebhookCreate`, `doWebhookRotate`, `doWebhookPause`…).
 * Le secret de signature ne sort qu'à la création et à la rotation, par `pushSecret()`, que le journal des appels
 * masque : ce journal est lu par tout administrateur de la structure.
 *
 * La réactivation sous une autre clé, que l'écran propose à un abonnement coupé pour sa clé, n'a pas de route :
 * une route agit sous la clé qui appelle, qui ne voit pas l'abonnement d'une autre.
 *
 * Les jetons du package `api` ne s'exposent pas, et l'abonnement n'en est pas un.
 */
class Webhook_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'general';
	public string $scopeUsage = 'webhooks';

	public function __construct() {

		$this->list('webhookList');
		$this->read('webhook/{id}');

		$this->requestPost('webhook', [], function(\ApiData $data) {

			$this->validateCreateReadOnly($data);

			// `token` est la clé qui appelle, posée par-dessus le corps et jamais lue de lui : une clé de la structure
			// qui en posterait une plus large y ferait porter son abonnement, ce que l'étape `token.check` admet
			$input = $data->body;
			$input['token'] = $data->eAccessToken['id'];

			$fw = new \FailWatch();

			$data->e->build(WebhookLib::getPropertiesCreate(), $input, new \PropertyList('create', 'api'));

			$fw->validate(onKo: fn(\FailWatch $fw) => throw new \ResourceApiException($fw));

			$secret = WebhookLib::issue($data->e);

			$fw->validate(onKo: fn(\FailWatch $fw) => throw new \ResourceApiException($fw));

			$this->pushCreated($data);
			$data->pushSecret('secret', $secret);

		}, validate: []);

		$this->requestPatch('webhook/{id}/rotate', [], function(\ApiData $data) {

			$fw = new \FailWatch();

			$refusal = $data->e->getRotateRefusal();

			if($refusal !== NULL) {
				Webhook::fail($refusal);
				throw new \ResourceApiException($fw);
			}

			$secret = WebhookLib::rotate($data->e);

			$fw->validate(onKo: fn(\FailWatch $fw) => throw new \ResourceApiException($fw));

			$data->pushObject(NULL, $this->getById($data));
			$data->pushSecret('secret', $secret);

		}, validate: []);

		$this->delete('webhook/{id}', validate: []);

		// Les gestes des boutons de la carte de l'écran (`apiKey.p.php`) : l'état que juge leur `accept*`, puis le Lib du
		// bouton, qui rejuge l'état sous verrou et lève `changed`. Sous la clé qui appelle, celle de l'abonnement, `enable`
		// ne prend que `acceptEnable()` : coupé pour elle, il ne repart qu'avec une autre (`acceptEnableWithToken()`), et
		// la route refuse. Chaque geste rend le refus qui nomme l'état où l'abonnement se trouve, ou NULL s'il passe :
		// celui de `enable` vient du module, qui en connaît deux, les autres n'ont que le statut pour refuser.
		foreach([
			'pause' => fn(Webhook $eWebhook) => $eWebhook->acceptPause() ? NULL : 'notActive',
			'resume' => fn(Webhook $eWebhook) => $eWebhook->acceptResume() ? NULL : 'notPaused',
			'test' => fn(Webhook $eWebhook) => $eWebhook->acceptTest() ? NULL : 'notActive',
			'enable' => fn(Webhook $eWebhook) => $eWebhook->getEnableRefusal(),
		] as $action => $refuse) {

			$this->requestPatch('webhook/{id}/'.$action, [], function(\ApiData $data) use ($action, $refuse) {

				$fw = new \FailWatch();

				$refusal = $refuse($data->e);

				if($refusal !== NULL) {
					Webhook::fail($refusal);
					throw new \ResourceApiException($fw);
				}

				match($action) {
					'pause' => WebhookLib::pause($data->e),
					'resume' => WebhookLib::resume($data->e),
					'test' => WebhookDeliveryLib::createTest($data->e),
					'enable' => WebhookLib::enable($data->e)
				};

				$fw->validate(onKo: fn(\FailWatch $fw) => throw new \ResourceApiException($fw));

				$data->pushObject(NULL, $this->getById($data));

			}, validate: []);

		}

		// À part, comme l'écran : `getVerifyRefusal()` lit le dernier défi de l'abonnement
		$this->requestPatch('webhook/{id}/verify', [], function(\ApiData $data) {

			WebhookDeliveryLib::fillLastVerify(new \Collection([$data->e['id'] => $data->e]));

			$fw = new \FailWatch();

			$refusal = $data->e->getVerifyRefusal();

			if($refusal !== NULL) {
				Webhook::fail($refusal);
				throw new \ResourceApiException($fw);
			}

			WebhookLib::verify($data->e);

			$fw->validate(onKo: fn(\FailWatch $fw) => throw new \ResourceApiException($fw));

			$data->pushObject(NULL, $this->getById($data));

		}, validate: []);

		// Le journal d'un abonnement, ici et non dans une ressource des envois : `listBy()` charge `{id}` par
		// `getNewModel()`, donc l'abonnement d'une autre clé répond comme un abonnement inconnu. Le filtre
		// `failed` est celui du journal de l'écran (`WebhookDeliveryLib::getByWebhook()`).
		$this->listBy(
			'webhook/{id}/deliveryList',
			fn(\ApiData $data) => new WebhookDeliveryModel()
				->select(['event' => ['type']])
				->whereWebhook($data->e)
				->whereStatus(WebhookDelivery::FAILED, if: $data->get('?failed', FALSE)),
			[
				'?failed' => new \FilterValidator('bool')
			]
		);

		$this->element(
			'api\Webhook',
			fn() => [
				'id', 'url', 'types', 'status', 'disabledReason', 'statusAt', 'lastSuccessAt'
			],
			[
				'url' => fn(\ApiData $data, Webhook $e) => self::getAddress($e)
			]
		);

	}

	/**
	 * Une clé ne lit que ses abonnements : la clé n'appartient qu'à une structure, et l'étape `token.check`
	 * borne chaque abonnement à la structure de sa clé.
	 */
	#[\Override]
	public function getNewModel(\ApiData $data): WebhookModel {

		self::validateToken($data);

		return new WebhookModel()
			->whereToken($data->eAccessToken);

	}

	#[\Override]
	public function getNewElement(\ApiData $data): Webhook {

		self::validateToken($data);

		// La référence de la clé, celle de tout abonnement qu'elle porte (étape `token.check`) : une clé
		// personnelle en a toujours une, et `validateToken()` refuse les autres
		return new Webhook([
			'reference' => $data->eAccessToken['reference']
		]);

	}

	#[\Override]
	public function getSelection(\ModuleModel $m): array {

		return Webhook::getSelectionScreen();

	}

	/**
	 * Seule une clé personnelle tient des abonnements (`AccessToken::acceptWebhook()`) : la garde de cette ressource
	 * et de celle des envois (`WebhookDelivery_0_1beta.a.php`). Un abonnement s'accroche à une clé en base, et le
	 * jeton de dev d'un poste, sans identifiant, n'en désigne aucune. Le jugement n'est pas dans `acceptWebhook()` :
	 * le Lib y relit des clés en base sans leur identifiant dans la sélection.
	 */
	public static function validateToken(\ApiData $data): void {

		if($data->eAccessToken->exists() === FALSE or $data->eAccessToken->acceptWebhook() === FALSE) {
			throw new \ApiException('Only a personal key manages webhooks', 'token_not_allowed', 403, []);
		}

	}

	/**
	 * NULL pour une adresse qui ne se lit plus, que l'écran dit illisible.
	 */
	private static function getAddress(Webhook $e): ?string {

		$address = \util\CrawlLib::getHostAndPath($e['url']);

		return ($address === NULL) ? NULL : 'https://'.$address['host'].$address['path'];

	}

}
?>
