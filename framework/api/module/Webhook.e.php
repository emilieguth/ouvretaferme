<?php
namespace api;

class Webhook extends WebhookElement {

	#[\Override]
	public function canRead(): bool {
		return TRUE;
	}

	/**
	 * Ce que l'écran d'une structure lit d'un abonnement : ni secret ni défi.
	 */
	public static function getSelectionScreen(): array {

		return [
			'id', 'reference', 'url', 'types', 'version',
			'token' => ['name', 'expiryDateTime', 'revoked'],
			'status', 'statusAt', 'disabledReason', 'failingSince', 'lastSuccessAt', 'secretPreviousUntil',
			'createdAt'
		];

	}

	/**
	 * Un abonnement actif dont les messages échouent depuis `WEBHOOK_FAILING_NOTICE_DAYS` jours, seuil
	 * auquel l'e-mail part aussi (`WebhookLib::mailFailing()`).
	 */
	public function isFailing(): bool {

		$this->expects(['status', 'failingSince']);

		return (
			$this['status'] === Webhook::ACTIVE and
			$this['failingSince'] !== NULL and
			$this['failingSince'] <= self::getFailingBefore()
		);

	}

	/**
	 * La date avant laquelle une série d'échecs ouverte dit l'abonnement en échec, lue aussi par la
	 * recherche de l'admin (`WebhookLib::getForAdmin()`).
	 */
	public static function getFailingBefore(): string {
		return date('Y-m-d H:i:s', \Clock::shift('-'.ApiSetting::WEBHOOK_FAILING_NOTICE_DAYS.' days'));
	}

	/**
	 * La date à partir de laquelle un abonnement en échec peut être coupé, au premier envoi qui échoue
	 * encore (`WebhookDeliveryLib::record()`).
	 */
	public function getFailureDate(): string {

		$this->expects(['failingSince']);

		return date('Y-m-d H:i:s', strtotime($this['failingSince'].' + '.ApiSetting::WEBHOOK_FAILURE_DAYS.' days'));

	}

	/**
	 * Un message d'essai ne part que vers une adresse qui a répondu à son défi.
	 */
	public function acceptTest(): bool {
		return ($this['status'] === Webhook::ACTIVE);
	}

	/**
	 * Un envoi ne se renvoie que par un abonnement actif : suspendu, coupé ou en attente de son défi, il
	 * ne reçoit aucun événement.
	 */
	public function acceptResend(): bool {
		return ($this['status'] === Webhook::ACTIVE);
	}

	/**
	 * Une vérification se relance sur un abonnement en attente dont le dernier défi n'attend plus d'essai.
	 * `eWebhookDeliveryVerify` est ce dernier défi, vide quand la purge l'a retiré.
	 */
	public function acceptVerify(): bool {
		return ($this->getVerifyRefusal() === NULL);
	}

	/**
	 * Le refus d'une vérification relancée, qui nomme l'état où l'abonnement se trouve, ou NULL si elle part.
	 */
	public function getVerifyRefusal(): ?string {

		$this->expects(['status', 'eWebhookDeliveryVerify']);

		if($this['status'] !== Webhook::PENDING) {
			return 'notPending';
		}

		if(
			$this['eWebhookDeliveryVerify']->notEmpty() and
			$this['eWebhookDeliveryVerify']['status'] === WebhookDelivery::PENDING
		) {
			return 'challengePending';
		}

		return NULL;

	}

	public function acceptPause(): bool {
		return ($this['status'] === Webhook::ACTIVE);
	}

	public function acceptResume(): bool {
		return ($this['status'] === Webhook::PAUSED);
	}

	/**
	 * Un abonnement coupé se réactive sous sa clé tant qu'elle est valable. Coupé pour sa clé, ou coupé pour
	 * une autre raison sous une clé qui a expiré ou été révoquée depuis, il ne repart qu'avec une autre
	 * (`acceptEnableWithToken()`). `WebhookLib::enable()` rejuge la clé dans sa transaction.
	 */
	public function acceptEnable(): bool {
		return ($this->getEnableRefusal() === NULL);
	}

	public function acceptEnableWithToken(): bool {
		return ($this->getEnableRefusal() === 'enableWithToken');
	}

	/**
	 * Le refus d'une réactivation sous la clé de l'abonnement, ou NULL si elle part.
	 */
	public function getEnableRefusal(): ?string {

		$this->expects(['status', 'disabledReason']);

		if($this['status'] !== Webhook::DISABLED) {
			return 'notDisabled';
		}

		if($this['disabledReason'] === Webhook::TOKEN or $this->hasTokenValid() === FALSE) {
			return 'enableWithToken';
		}

		return NULL;

	}

	/**
	 * La clé d'un abonnement est personnelle, jugée par `AccessToken::acceptWebhook()` à sa pose : seuls sa
	 * révocation et son expiration changent depuis.
	 */
	protected function hasTokenValid(): bool {

		$this->expects(['token' => ['revoked', 'expiryDateTime']]);

		return ($this['token']['revoked'] === FALSE and $this['token']['expiryDateTime'] > \Clock::datetime());

	}

	/**
	 * Un second changement de secret attend que l'ancien ne signe plus : il lui retirerait son délai.
	 */
	public function acceptRotate(): bool {
		return ($this->getRotateRefusal() === NULL);
	}

	/**
	 * Le refus d'un changement de secret, les deux que `WebhookLib::rotate()` rejuge sous verrou, ou NULL s'il passe.
	 */
	public function getRotateRefusal(): ?string {

		$this->expects(['status', 'secretPreviousUntil']);

		if($this['status'] !== Webhook::ACTIVE) {
			return 'notActive';
		}

		if($this['secretPreviousUntil'] !== NULL and $this['secretPreviousUntil'] > \Clock::datetime()) {
			return 'rotation';
		}

		return NULL;

	}

	public static function properties(\PropertyList $l): void {

		// ⚠️ Cette étape n'est pas la protection : l'envoi rejuge l'adresse à chaque essai et épingle la
		// connexion sur l'IP jugée (`\util\CrawlLib::getPostRequest()`), un nom pouvant changer de réponse
		// entre la souscription et l'envoi. Elle évite d'enregistrer une adresse qui ne recevra jamais rien.
		// Elle résout un nom à chaque validation, et refuse toujours dans un processus scellé, qui ne
		// demande rien dehors. L'exception d'un hôte du produit qui ne se résout pas monte telle quelle :
		// c'est un défaut d'installation, pas une adresse refusée.
		$l->property('url')
			->addAfterCheck('outside', fn(string $url): bool => \util\CrawlLib::resolveOutside($url)['ip'] !== NULL);

		// Le cast `json` du cadriciel rend NULL pour ce qui n'est pas un texte : la liste arrive en tableau
		$l->property('types')
			->replaceCast(fn(mixed &$value): bool => (is_array($value) and array_is_list($value)))
			->addAfterCheck('empty', fn(array $types): bool => $types !== [])
			->addAfterCheck('unknown', function(array $types): bool {

				$typesKnown = array_keys(WebhookLib::getTypes());

				foreach($types as $type) {

					// Comparaison stricte aux noms, jamais par clé : `true` vaudrait sinon n'importe quel nom du
					// catalogue, un entier y lirait une clé numérique, et un tableau lèverait
					if(in_array($type, $typesKnown, TRUE) === FALSE) {
						return FALSE;
					}

				}

				return TRUE;

			})
			->addAfterCheck('duplicate', fn(array $types): bool => count(array_unique($types)) === count($types));

		// Couvre ce que le schéma vérifie, l'existence de la clé, et le reste : la clé est celle de la
		// structure de l'abonnement, que l'appelant pose sur l'élément avant `build()`, et c'est une clé
		// personnelle encore valable. Sans cette étape, l'abonnement d'une structure relirait ses ressources
		// sous les droits de la clé d'une autre.
		$l->property('token')
			->replaceCheck(function(AccessToken $eAccessToken): bool {

				$this->expects(['reference']);

				if($eAccessToken->empty()) {
					return FALSE;
				}

				$eAccessToken = AccessTokenLib::getById($eAccessToken['id'], [
					'reference', 'revoked', 'expiryDateTime',
					'client' => ['isPersonal', 'isOfficial']
				]);

				return (
					$eAccessToken->notEmpty() and
					$eAccessToken['reference'] === $this['reference'] and
					$eAccessToken->acceptWebhook()
				);

			})
			// Un confort, pas une garde : l'envoi rejuge le scope à chaque essai (`\ApiRoute::read()`), et un
			// scope retiré ensuite laisse l'abonnement. L'étape évite d'enregistrer un abonnement dont aucun
			// message ne partirait. Elle lit les types de l'élément, construits avant la clé à la création
			// (`WebhookLib::getPropertiesCreate()`) et chargés à la réactivation, qui ne construit que la clé,
			// et la version qu'il porte, ou celle qu'il portera.
			->addAfterCheck('scope', function(AccessToken $eAccessToken, \PropertyList $l, ?string $wrapper): bool {

				// Des types refusés ont déjà leur message, et rien à confronter à la clé
				$l->skipIfInvalid('types');

				// Sans types à confronter, l'étape refuse plutôt que de laisser passer, par le message des types :
				// celui de la clé nomme un droit et les types qui le demandent
				if($this->offsetExists('types') === FALSE) {
					throw new \FailException('api\Webhook::types.empty', [], $wrapper);
				}

				// Un abonnement enregistré se rejuge sous sa version, un abonnement à naitre sous celle qu'il prendra
				if($this->offsetExists('id')) {
					$this->expects(['version']);
					$version = $this['version'];
				} else {
					$version = ApiSetting::getVersionLatest();
				}

				// Un type sorti du catalogue depuis la souscription ne se relit sous aucune clé
				if(array_diff($this['types'], array_keys(WebhookLib::getTypes())) !== []) {
					throw new \FailException('api\Webhook::types.unknown', [], $wrapper);
				}

				$scopes = AccessTokenLib::getById($eAccessToken['id'], ['scopes'])['scopes'];

				$typesUnreadable = WebhookLib::getTypesUnreadable($this['types'], $scopes, $version);

				if($typesUnreadable === []) {
					return TRUE;
				}

				// Un `return FALSE` ne transmet au message que l'élément et la clé postée : le droit qui manque et
				// les types qui le demandent passent par l'exception. Quand plusieurs droits manquent, le message
				// nomme le premier.
				$scope = reset($typesUnreadable);

				throw new \FailException('api\Webhook::token.scope', [
					'scope' => $scope,
					'types' => array_keys($typesUnreadable, $scope, TRUE)
				], $wrapper);

			});

	}

}
?>
